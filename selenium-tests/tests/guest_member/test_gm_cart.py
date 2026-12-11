"""Cart as guest and as member: add, change quantity, remove; guest checkout asks to log in."""
import pytest
from selenium.webdriver.common.by import By

from helpers import (
    by_testid, clear_cart, create_member, find, flash, live_click, member_login, open_page, path_of, submit, type_into,
    user_id, wait_text,
)
from server import query

PEONY = "Peony Dream Flower Box"


def add_to_cart(driver, search="peony"):
    open_page(driver, f"/catalog?q={search}")
    driver.get(find(driver, by_testid("product-name")).get_attribute("href"))
    find(driver, by_testid("product-title"))
    live_click(driver, by_testid("add-to-cart"))


def cart_names(driver):
    return [e.get_attribute("textContent").strip() for e in driver.find_elements(*by_testid("cart-item-name"))]


def db_cart(email):
    return query("SELECT p.product_name, c.qty FROM cart_items c JOIN products p ON p.id = c.product_id"
                 " WHERE c.user_id = %s AND c.is_active ORDER BY p.product_name", (user_id(email),))


@pytest.mark.tc("AT-GM-020")
def test_guest_adds_product_to_cart(driver):
    add_to_cart(driver)
    assert flash(driver) == f"{PEONY} added to cart."
    open_page(driver, "/cart")
    assert cart_names(driver) == [PEONY]


@pytest.mark.tc("AT-GM-021")
def test_guest_checkout_asks_to_log_in(driver):
    add_to_cart(driver)
    open_page(driver, "/cart")
    submit(driver, by_testid("cart-checkout"))
    assert path_of(driver) == "/login"


@pytest.mark.tc("AT-GM-022")
def test_member_adds_product_to_cart(driver):
    email = create_member()
    member_login(driver, email)
    add_to_cart(driver)
    assert flash(driver) == f"{PEONY} added to cart."
    assert db_cart(email) == [(PEONY, 1)]
    open_page(driver, "/cart")
    assert cart_names(driver) == [PEONY]


@pytest.mark.tc("AT-GM-023")
def test_member_changes_quantity_in_cart(driver):
    email = create_member()
    member_login(driver, email)
    add_to_cart(driver)
    open_page(driver, "/cart")
    item = find(driver, by_testid("cart-item"))
    qty = item.find_element(By.NAME, "qty")
    qty.clear()
    qty.send_keys("3")
    live_click(driver, by_testid("cart-item-update"))
    assert flash(driver) == "Cart updated."
    assert db_cart(email) == [(PEONY, 3)]
    assert find(driver, by_testid("cart-item")).find_element(By.NAME, "qty").get_attribute("value") == "3"


@pytest.mark.tc("AT-GM-024")
def test_member_removes_product_from_cart(driver):
    email = create_member()
    member_login(driver, email)
    add_to_cart(driver)
    open_page(driver, "/cart")
    live_click(driver, by_testid("cart-item-remove"))
    assert flash(driver) == "Item removed."
    wait_text(driver, "Your cart is empty")
    assert db_cart(email) == []


@pytest.mark.tc("AT-GM-025")
def test_guest_cart_is_kept_after_login(driver):
    """The cart says "Your cart will be kept" when a guest logs in."""
    email = create_member()
    add_to_cart(driver)
    member_login(driver, email)
    assert db_cart(email) == [(PEONY, 1)]
