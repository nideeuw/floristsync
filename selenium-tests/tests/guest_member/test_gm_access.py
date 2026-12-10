"""A member is blocked from the URLs of every other role (GET pages and POST/PATCH actions)."""
import pytest

from helpers import ACCOUNTS, member_login, open_page, request_as_browser, status_of

# GET pages of admin_order, admin_inventory, owner and cashier.
STAFF_PAGES = ["/admin", "/admin/orders", "/admin/order-cancellations", "/admin/products", "/admin/stock",
               "/admin/stock/restock", "/admin/reports", "/admin/staff", "/admin/settings", "/admin/transactions",
               "/pos", "/pos/history", "/pos/cancel"]

# State-changing staff actions, sent with a valid CSRF token from the member's own session.
STAFF_ACTIONS = [
    ("PATCH", "/admin/orders/1/status", {"status": "completed"}),
    ("PATCH", "/admin/orders/1/tracking-number", {"tracking_number": "HACK123"}),
    ("POST", "/admin/stock/restock", {"product_id": "1", "quantity": "5"}),
    ("POST", "/admin/staff", {"name": "x", "email": "x@floristsync.test", "role_id": "1"}),
    ("POST", "/pos/cancel/1", {"reason": "x", "refund_method": "cash"}),
]


@pytest.mark.tc("AT-GM-060")
def test_member_gets_403_on_staff_pages(driver):
    member_login(driver, ACCOUNTS["member"])
    results = {page: status_of(driver, page) for page in STAFF_PAGES}
    assert results == {page: 403 for page in STAFF_PAGES}


@pytest.mark.tc("AT-GM-061")
def test_member_gets_403_on_staff_actions(driver):
    member_login(driver, ACCOUNTS["member"])
    open_page(driver, "/track")  # a page with a CSRF token
    results = {f"{m} {p}": request_as_browser(driver, m, p, data)["status"] for m, p, data in STAFF_ACTIONS}
    assert results == {key: 403 for key in results}
