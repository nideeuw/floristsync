"""Member checkout up to the payment page: pickup, and delivery with the fake RajaOngkir.

The Midtrans Snap popup is not automated. Placing an order creates a real Snap token in the
Midtrans SANDBOX, so these tests need sandbox keys and are skipped without them.
"""
import os
import re

import pytest
from selenium.webdriver.common.by import By

from helpers import (
    by_testid, click, create_member, find, live_click, member_login, open_page, path_of, stock_of, submit, type_into, wait,
)
from server import query
from fake_services import DESTINATION, requests_to

needs_midtrans = pytest.mark.skipif(not os.getenv("MIDTRANS_SERVER_KEY"),
                                    reason="Needs a Midtrans SANDBOX server key in selenium-tests/.env")
ROSE = "Single Red Rose"


def go_to_checkout(driver, search="red rose"):
    open_page(driver, f"/catalog?q={search}")
    driver.get(find(driver, by_testid("product-name")).get_attribute("href"))
    find(driver, by_testid("product-title"))
    live_click(driver, by_testid("add-to-cart"))
    open_page(driver, "/cart")
    assert find(driver, by_testid("cart-item-select")).is_selected()
    submit(driver, by_testid("cart-checkout"))
    assert path_of(driver) == "/checkout"


def placed_order(driver):
    wait(driver).until(lambda d: re.fullmatch(r"/track/\d+/pay", path_of(d)))
    return int(path_of(driver).split("/")[2])


@needs_midtrans
@pytest.mark.tc("AT-GM-030")
def test_member_pickup_checkout_reaches_payment_page(driver):
    email = create_member()
    member_login(driver, email)
    before = stock_of(ROSE)
    go_to_checkout(driver)
    click(driver, (By.CSS_SELECTOR, 'input[name="fulfillment"][value="pickup"]'))
    submit(driver, by_testid("place-order"))

    order_id = placed_order(driver)
    status, owner, courier, shipping = query(
        "SELECT t.status, u.email, t.courier, t.shipping_cost FROM transactions t JOIN users u ON u.id = t.user_id"
        " WHERE t.id = %s", (order_id,))[0]
    assert (status, owner, courier) == ("pending_payment", email, None)
    assert not shipping
    assert stock_of(ROSE) == before - 1  # stock is reserved when the order is placed


@needs_midtrans
@pytest.mark.tc("AT-GM-031")
def test_member_delivery_checkout_reaches_payment_page(driver):
    email = create_member(address="Jl. Selong Raya No. 7, Jakarta Selatan")
    member_login(driver, email)
    go_to_checkout(driver)
    click(driver, (By.CSS_SELECTOR, 'input[name="fulfillment"][value="delivery"]'))

    type_into(driver, "destination", "kebayoran")
    option = find(driver, by_testid("checkout-destination-option"))
    wait(driver).until(lambda _: option.is_displayed())
    assert option.text == DESTINATION["label"]
    click(driver, by_testid("checkout-destination-option"))
    click(driver, (By.CSS_SELECTOR, '[data-testid="checkout-service"][value="REG"]'))
    wait(driver).until(lambda d: "18.000" in d.find_element(*by_testid("checkout-shipping")).text)

    submit(driver, by_testid("place-order"))
    order_id = placed_order(driver)
    row = query("SELECT status, courier, shipping_service, shipping_cost, destination_id, total,"
                " (SELECT sum(subtotal) FROM transaction_details WHERE transaction_id = t.id)"
                " FROM transactions t WHERE id = %s", (order_id,))[0]
    status, courier, service, cost, destination, total, items = row
    assert (status, courier, service, int(cost), destination) == ("pending_payment", "jne", "REG", 18000,
                                                                  DESTINATION["id"])
    assert total == items + 18000
    # The shipping cost came from the local fake RajaOngkir, for this destination.
    costs = requests_to("/calculate/domestic-cost")
    assert any(r["form"].get("destination") == str(DESTINATION["id"]) for r in costs)
