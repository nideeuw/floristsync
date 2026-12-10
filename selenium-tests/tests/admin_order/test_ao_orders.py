"""admin_order: order list, status changes, tracking number."""
import pytest
from selenium.webdriver.common.by import By

from helpers import (
    by_testid, create_member, create_online_order, find, flash, live_click, open_page, submit, type_into, wait_text,
)
from server import query


def status(order_id):
    return query("SELECT status FROM transactions WHERE id = %s", (order_id,))[0][0]


@pytest.mark.tc("AT-AO-010")
def test_admin_order_finds_order_in_list(as_role):
    _, number = create_online_order(create_member(), status="processing")
    driver = as_role("admin_order")
    open_page(driver, "/admin/orders")
    type_into(driver, "q", number)
    live_click(driver, by_testid("orders-filter"))
    rows = driver.find_elements(By.CSS_SELECTOR, '[data-testid^="order-row-"]')
    assert [r.get_attribute("data-testid") for r in rows] == [f"order-row-{number}"]
    submit(driver, by_testid(f"order-open-{number}"))
    assert number in driver.title


@pytest.mark.tc("AT-AO-011")
def test_pickup_order_goes_ready_then_completed(as_role):
    order_id, _ = create_online_order(create_member(), status="processing")
    driver = as_role("admin_order")
    open_page(driver, f"/admin/orders/{order_id}")
    submit(driver, by_testid("order-mark-ready"))
    assert flash(driver) == "Order status updated."
    assert status(order_id) == "ready_for_pickup"
    submit(driver, by_testid("order-mark-picked-up"))
    assert flash(driver) == "Order status updated."
    assert status(order_id) == "completed"
    find(driver, by_testid("order-no-actions"))


@pytest.mark.tc("AT-AO-012")
def test_delivery_order_gets_tracking_number_then_completed(as_role):
    order_id, _ = create_online_order(create_member(), status="processing", delivery=True)
    driver = as_role("admin_order")
    open_page(driver, f"/admin/orders/{order_id}")
    type_into(driver, "tracking_number", "JNE-SEL-0001")
    submit(driver, by_testid("tracking-submit"))
    assert flash(driver) == "Tracking number saved. Order marked as shipped."
    assert query("SELECT status, tracking_number FROM transactions WHERE id = %s", (order_id,))[0] == (
        "shipped", "JNE-SEL-0001")
    submit(driver, by_testid("order-mark-delivered"))
    assert flash(driver) == "Order status updated."
    assert status(order_id) == "completed"


@pytest.mark.tc("AT-AO-013")
def test_tracking_number_with_bad_characters_is_rejected(as_role):
    order_id, _ = create_online_order(create_member(), status="processing", delivery=True)
    driver = as_role("admin_order")
    open_page(driver, f"/admin/orders/{order_id}")
    type_into(driver, "tracking_number", "JNE 0001 <b>")
    submit(driver, by_testid("tracking-submit"))
    assert "The tracking number may only contain letters, numbers, and dashes." in flash(driver, "errors")
    assert query("SELECT status, tracking_number FROM transactions WHERE id = %s", (order_id,))[0] == (
        "processing", None)


@pytest.mark.tc("AT-AO-014")
def test_unpaid_order_has_no_status_actions(as_role):
    order_id, _ = create_online_order(create_member(), status="pending_payment")
    driver = as_role("admin_order")
    open_page(driver, f"/admin/orders/{order_id}")
    wait_text(driver, "Waiting for the customer to pay.")
    for testid in ("order-mark-ready", "order-mark-picked-up", "order-mark-delivered", "tracking-submit"):
        assert driver.find_elements(*by_testid(testid)) == []
