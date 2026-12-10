"""admin_inventory is blocked from the URLs of the other roles (GET pages and POST/PATCH actions)."""
import pytest

from helpers import open_page, request_as_browser, status_of

OTHER_PAGES = [
    # admin_order
    "/admin/orders", "/admin/orders/1", "/admin/order-milestones", "/admin/order-shipping",
    "/admin/order-cancellations", "/admin/payment-issues",
    # owner
    "/admin/reports", "/admin/reports/export/csv", "/admin/transactions", "/admin/staff", "/admin/settings",
    "/admin/audit-logs",
    # cashier
    "/pos", "/pos/history", "/pos/cancel",
    # member
    "/checkout", "/track", "/profile", "/notifications",
]

OTHER_ACTIONS = [
    ("PATCH", "/admin/orders/1/status", {"status": "completed"}),
    ("PATCH", "/admin/orders/1/tracking-number", {"tracking_number": "HACK123"}),
    ("PATCH", "/admin/order-cancellations/1/approve", {}),
    ("POST", "/admin/staff", {"name": "x", "email": "x@floristsync.test", "role_id": "1"}),
    ("PATCH", "/admin/settings", {}),
    ("POST", "/pos/cancel/1", {"reason": "x", "refund_method": "cash"}),
    ("POST", "/checkout", {"fulfillment": "pickup"}),
]


@pytest.mark.tc("AT-AI-040")
def test_admin_inventory_gets_403_on_other_roles_pages(as_role):
    driver = as_role("admin_inventory")
    results = {page: status_of(driver, page) for page in OTHER_PAGES}
    assert results == {page: 403 for page in OTHER_PAGES}


@pytest.mark.tc("AT-AI-041")
def test_admin_inventory_gets_403_on_other_roles_actions(as_role):
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/products")  # a page with a CSRF token
    results = {f"{m} {p}": request_as_browser(driver, m, p, data)["status"] for m, p, data in OTHER_ACTIONS}
    assert results == {key: 403 for key in results}
