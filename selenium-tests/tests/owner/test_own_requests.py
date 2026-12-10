"""owner: decide on the cancellation requests of cashiers."""
import pytest

from helpers import (
    by_testid, click, create_pos_sale, create_staff, find, flash, live_click, login_as, open_page, request_as_browser,
    status_of, stock_of, submit, type_into, user_id, wait_text,
)
from server import query

PRODUCT = "Single Red Rose"


def create_request(reason="Customer changed their mind"):
    """A pending request for a sale of a fresh cashier. Returns (request id, sale id, order number, cashier)."""
    email = create_staff("cashier")
    tx_id = create_pos_sale(email, PRODUCT)
    request_id = query(
        "INSERT INTO pos_cancellation_requests (transaction_id, requested_by, reason, refund_method, status,"
        " is_active, created_on, modified_on) VALUES (%s, %s, %s, 'cash', 'pending', true, now(), now())"
        " RETURNING id", (tx_id, user_id(email), reason))[0][0]
    number = query("SELECT order_number FROM transactions WHERE id = %s", (tx_id,))[0][0]
    return request_id, tx_id, number, email


def state(request_id):
    return query("SELECT r.status, r.decision_note, u.email, r.decided_at IS NOT NULL, t.status"
                 " FROM pos_cancellation_requests r JOIN transactions t ON t.id = r.transaction_id"
                 " LEFT JOIN users u ON u.id = r.decided_by WHERE r.id = %s", (request_id,))[0]


def audit(tx_id, action):
    return query("SELECT u.email FROM audit_logs a JOIN users u ON u.id = a.user_id"
                 " WHERE a.entity = 'transaction' AND a.entity_id = %s AND a.action = %s", (tx_id, action))


def pending():
    return query("SELECT count(*) FROM pos_cancellation_requests WHERE status = 'pending'")[0][0]


@pytest.mark.tc("AT-OWN-040")
def test_owner_approves_a_request(as_role):
    request_id, tx_id, number, _ = create_request("Wrong flowers")
    stock = stock_of(PRODUCT)
    driver = as_role("owner")
    open_page(driver, "/admin/cancellation-requests")
    waiting = pending()
    badge = find(driver, by_testid("menu-badge")).get_attribute("textContent")
    assert badge.split()[0] == str(waiting)
    submit(driver, by_testid(f"review-request-{request_id}"))
    for text in (number, PRODUCT, "Wrong flowers", "Selenium cashier"):
        wait_text(driver, text)
    click(driver, by_testid("request-approve"))
    live_click(driver, by_testid("confirm-accept"))
    assert flash(driver) == "Request approved. The transaction was cancelled and the stock returned."
    assert state(request_id) == ("approved", None, "owner@floristsync.test", True, "cancelled")
    assert stock_of(PRODUCT) == stock + 1
    assert audit(tx_id, "pos.cancellation_approved") == [("owner@floristsync.test",)]
    # Decided once: a second approval changes nothing.
    request_as_browser(driver, "PATCH", f"/admin/cancellation-requests/{request_id}/approve", {})
    assert stock_of(PRODUCT) == stock + 1
    assert pending() == waiting - 1


@pytest.mark.tc("AT-OWN-041")
def test_reject_without_note_is_refused(as_role):
    request_id, *_ = create_request()
    driver = as_role("owner")
    open_page(driver, f"/admin/cancellation-requests/{request_id}")
    driver.execute_script("document.querySelector('textarea[name=decision_note]').removeAttribute('required')")
    live_click(driver, by_testid("request-reject"))
    wait_text(driver, "Write a note for the cashier when you reject a request.")
    assert state(request_id) == ("pending", None, None, False, "completed")


@pytest.mark.tc("AT-OWN-042")
def test_rejected_request_shows_the_note_to_the_cashier(as_role, driver):
    request_id, tx_id, number, email = create_request()
    stock = stock_of(PRODUCT)
    as_role("owner")
    open_page(driver, f"/admin/cancellation-requests/{request_id}")
    type_into(driver, "decision_note", "Flowers were already delivered")
    live_click(driver, by_testid("request-reject"))
    assert flash(driver) == "Request rejected. The transaction was not changed."
    assert state(request_id) == ("rejected", "Flowers were already delivered", "owner@floristsync.test", True, "completed")
    assert stock_of(PRODUCT) == stock
    assert audit(tx_id, "pos.cancellation_rejected") == [("owner@floristsync.test",)]
    driver.delete_all_cookies()
    login_as(driver, "cashier", email)
    open_page(driver, "/pos/cancel")
    mine = find(driver, by_testid("my-cancellation-requests")).text
    assert number in mine and "rejected" in mine.lower() and "Flowers were already delivered" in mine


@pytest.mark.tc("AT-OWN-043")
@pytest.mark.parametrize("role", ["cashier", "admin_order", "admin_inventory"])
def test_other_roles_cannot_decide(as_role, role):
    request_id, *_ = create_request()
    driver = as_role(role)
    base = "/admin/cancellation-requests"
    assert [status_of(driver, p) for p in (base, f"{base}/{request_id}")] == [403, 403]
    results = [request_as_browser(driver, "PATCH", f"{base}/{request_id}/{action}", {"decision_note": "x"})["status"]
               for action in ("approve", "reject")]
    assert results == [403, 403]
    assert state(request_id) == ("pending", None, None, False, "completed")
