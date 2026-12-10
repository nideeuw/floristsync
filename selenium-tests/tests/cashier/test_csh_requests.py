"""cashier: ask the owner to cancel a sale that can no longer be cancelled directly."""
import pytest
from selenium.webdriver.common.by import By

from helpers import (
    by_testid, click, close_shift, create_pos_sale, create_product, create_staff, find, flash, live_click, login_as, open_page,
    open_shift, request_as_browser, sell, stock_of, submit, type_into, user_id, wait,
)
from server import query


def requests_for(tx_id):
    return query("SELECT status, reason, refund_method, requested_by FROM pos_cancellation_requests"
                 " WHERE transaction_id = %s", (tx_id,))


def number_of(tx_id):
    return query("SELECT order_number FROM transactions WHERE id = %s", (tx_id,))[0][0]


def open_request(driver, number):
    open_page(driver, "/pos/cancel")
    click(driver, by_testid(f"pos-request-open-{number}"))
    reason = find(driver, (By.NAME, "reason"))
    wait(driver).until(lambda _: reason.is_displayed())
    return reason


@pytest.mark.tc("AT-CSH-050")
def test_request_is_sent_once_and_shown_as_pending(as_role):
    email = create_staff("cashier")
    tx_id = create_pos_sale(email)
    number = number_of(tx_id)
    driver = as_role("cashier", email)
    open_page(driver, "/pos/cancel")
    assert not driver.find_elements(*by_testid(f"pos-cancel-open-{number}"))
    open_request(driver, number).send_keys("Customer came back later.")
    live_click(driver, by_testid("pos-cancel-submit"))
    assert flash(driver) == f"Cancellation request for {number} was sent to the owner."
    expected = [("pending", "Customer came back later.", "cash", user_id(email))]
    assert requests_for(tx_id) == expected
    mine = find(driver, by_testid("my-cancellation-requests")).text
    assert number in mine and "pending" in mine.lower()
    # No second request: the button is gone and a forged request changes nothing.
    assert not driver.find_elements(*by_testid(f"pos-request-open-{number}"))
    request_as_browser(driver, "POST", f"/pos/cancel/{tx_id}/request", {"reason": "again", "refund_method": "cash"})
    assert requests_for(tx_id) == expected
    assert query("SELECT status FROM transactions WHERE id = %s", (tx_id,))[0][0] == "completed"


@pytest.mark.tc("AT-CSH-051")
def test_request_without_reason_is_rejected(as_role):
    email = create_staff("cashier")
    tx_id = create_pos_sale(email)
    driver = as_role("cashier", email)
    open_request(driver, number_of(tx_id))
    driver.execute_script("document.querySelector('textarea[name=reason]').removeAttribute('required')")
    live_click(driver, by_testid("pos-cancel-submit"))
    assert "reason" in flash(driver, "errors").lower()
    assert requests_for(tx_id) == []


@pytest.mark.tc("AT-CSH-052")
def test_cashier_only_sees_and_requests_own_sales(as_role, driver):
    other = create_staff("cashier")
    requested, untouched = create_pos_sale(other), create_pos_sale(other)
    query("INSERT INTO pos_cancellation_requests (transaction_id, requested_by, reason, refund_method, status,"
          " is_active, created_on, modified_on) VALUES (%s, %s, 'Not yours', 'cash', 'pending', true, now(), now())",
          (requested, user_id(other)))
    as_role("cashier", create_staff("cashier"))
    open_page(driver, "/pos/cancel")
    assert number_of(requested) not in driver.page_source
    assert number_of(untouched) not in driver.page_source
    result = request_as_browser(driver, "POST", f"/pos/cancel/{untouched}/request",
                                {"reason": "not mine", "refund_method": "cash"})
    assert result["status"] in (403, 404)
    assert requests_for(untouched) == []


@pytest.mark.tc("AT-CSH-053")
def test_approved_refund_is_paid_from_the_open_shift(as_role, driver):
    """Whole flow: sell, close the shift, request, owner approves, the refund lowers the new drawer once."""
    pid, name = create_product(price=45000, stock=10)
    email = create_staff("cashier")
    as_role("cashier", email)
    open_shift(driver, 100000)
    tx_id, number = sell(driver, name, 50000)
    close_shift(driver, 145000)
    open_shift(driver, 200000)
    open_request(driver, number).send_keys("Wrong bouquet.")
    live_click(driver, by_testid("pos-cancel-submit"))
    request_id = query("SELECT id FROM pos_cancellation_requests WHERE transaction_id = %s", (tx_id,))[0][0]

    driver.delete_all_cookies()
    login_as(driver, "owner")
    open_page(driver, f"/admin/cancellation-requests/{request_id}")
    click(driver, by_testid("request-approve"))
    live_click(driver, by_testid("confirm-accept"))
    assert query("SELECT status FROM transactions WHERE id = %s", (tx_id,))[0][0] == "cancelled"
    assert stock_of(pid) == 10

    driver.delete_all_cookies()
    login_as(driver, "cashier", email)
    close_shift(driver, 155000)  # 200.000 opening - 45.000 refund
    rows = query("SELECT closing_cash_counted, cash_difference FROM shifts WHERE cashier_id = %s ORDER BY id",
                 (user_id(email),))
    assert rows == [(145000, 0), (155000, 0)]
