"""admin_order is blocked from the URLs of the other roles (GET pages and POST/PATCH actions)."""
import pytest

from helpers import open_page, request_as_browser, status_of

OTHER_PAGES = [
    # admin_inventory
    "/admin/products", "/admin/products/create", "/admin/products/import", "/admin/categories", "/admin/stock",
    "/admin/stock/restock", "/admin/stock/adjustments", "/admin/stock/history",
    # owner
    "/admin/reports", "/admin/reports/export/csv", "/admin/transactions", "/admin/staff", "/admin/settings",
    "/admin/audit-logs",
    # cashier
    "/pos", "/pos/history", "/pos/cancel",
    # member
    "/checkout", "/track", "/profile", "/notifications",
]

OTHER_ACTIONS = [
    ("POST", "/admin/products", {"product_name": "x", "category_id": "1", "price": "1"}),
    ("POST", "/admin/stock/restock", {"product_id": "1", "quantity": "5"}),
    ("POST", "/admin/stock/adjustments", {"product_id": "1", "change": "-1", "reason": "damaged"}),
    ("POST", "/admin/staff", {"name": "x", "email": "x@floristsync.test", "role_id": "1"}),
    ("PATCH", "/admin/settings", {}),
    ("POST", "/pos/cancel/1", {"reason": "x", "refund_method": "cash"}),
    ("POST", "/checkout", {"fulfillment": "pickup"}),
]


@pytest.mark.tc("AT-AO-020")
def test_admin_order_gets_403_on_other_roles_pages(as_role):
    driver = as_role("admin_order")
    results = {page: status_of(driver, page) for page in OTHER_PAGES}
    assert results == {page: 403 for page in OTHER_PAGES}


@pytest.mark.tc("AT-AO-021")
def test_admin_order_gets_403_on_other_roles_actions(as_role):
    driver = as_role("admin_order")
    open_page(driver, "/admin/orders")  # a page with a CSRF token
    results = {f"{m} {p}": request_as_browser(driver, m, p, data)["status"] for m, p, data in OTHER_ACTIONS}
    assert results == {key: 403 for key in results}
