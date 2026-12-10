"""Order tracking and cancellation request."""
import pytest
from selenium.webdriver.common.by import By

from helpers import (
    by_testid, click, confirm, create_member, create_online_order, find, flash, member_login, open_page,
    submit, wait, wait_text,
)
from server import query


def order_number(midtrans_order_id):
    """Demo orders are identified by their Midtrans id; the app shows another number."""
    return query(
        "SELECT t.order_number FROM transactions t JOIN payments p ON p.transaction_id = t.id "
        "WHERE p.midtrans_order_id = %s",
        (midtrans_order_id,))[0][0]


@pytest.mark.tc("AT-GM-040")
def test_member_opens_own_order_status(as_member):
    own = order_number("FS-DEMO-COMPLETED-5")  # demo.member1
    driver = as_member("demo.member1@floristsync.test")
    open_page(driver, "/track")
    find(driver, by_testid(f"order-{own}"))
    submit(driver, by_testid(f"order-status-{own}"))
    wait_text(driver, "Hide status")
    assert f"order={own}" in driver.current_url


@pytest.mark.tc("AT-GM-041")
def test_member_cannot_see_another_members_order(as_member):
    other = order_number("FS-DEMO-PROCESSING-2")  # demo.member2
    driver = as_member("demo.member1@floristsync.test")
    open_page(driver, f"/track?order={other}")
    wait_text(driver, "Order not found")
    assert driver.find_elements(*by_testid(f"order-{other}")) == []


@pytest.mark.tc("AT-GM-042")
def test_member_requests_cancellation_of_paid_order(driver):
    email = create_member()
    order_id, number = create_online_order(email, status="processing")
    member_login(driver, email)
    open_page(driver, "/track")
    row = find(driver, by_testid(f"order-{number}"))
    click(driver, by_testid(f"order-cancel-{number}"))
    reason = row.find_element(By.NAME, "reason")
    wait(driver).until(lambda _: reason.is_displayed())
    reason.send_keys("Ordered the wrong flowers.")
    click(driver, by_testid("order-cancel-submit"))
    confirm(driver)

    assert flash(driver) == (f"Your cancellation request for order #{order_id} has been sent. "
                             "We will review it soon.")
    find(driver, by_testid("order-cancel-requested"))
    status, request, saved_reason = query(
        "SELECT status, cancel_request_status, cancel_reason FROM transactions WHERE id = %s", (order_id,))[0]
    assert (status, request, saved_reason) == ("processing", "pending", "Ordered the wrong flowers.")


@pytest.mark.tc("AT-GM-043")
def test_cancellation_is_not_offered_after_pickup_is_ready(driver):
    email = create_member()
    _, number = create_online_order(email, status="ready_for_pickup")
    member_login(driver, email)
    open_page(driver, "/track")
    find(driver, by_testid(f"order-{number}"))
    assert driver.find_elements(*by_testid(f"order-cancel-{number}")) == []
