"""cashier is blocked from the URLs of the other roles (GET pages and POST/PATCH actions)."""
import pytest

from helpers import open_page, request_as_browser, status_of

OTHER_PAGES = [
    "/admin", "/admin/orders", "/admin/order-cancellations", "/admin/payment-issues", "/admin/products",
    "/admin/stock", "/admin/stock/restock", "/admin/reports", "/admin/reports/export/csv", "/admin/staff",
    "/admin/settings", "/admin/transactions", "/admin/audit-logs",
    "/checkout", "/track", "/profile", "/notifications",
]

OTHER_ACTIONS = [
    ("PATCH", "/admin/orders/1/status", {"status": "completed"}),
    ("POST", "/admin/products", {"product_name": "x", "category_id": "1", "price": "1"}),
    ("POST", "/admin/stock/restock", {"product_id": "1", "quantity": "5"}),
    ("POST", "/admin/staff", {"name": "x", "email": "x@floristsync.test", "role_id": "1"}),
    ("PATCH", "/admin/settings", {}),
    ("POST", "/checkout", {"fulfillment": "pickup"}),
]


@pytest.mark.tc("AT-CSH-030")
def test_cashier_gets_403_on_other_roles_pages(as_role):
    driver = as_role("cashier")
    results = {page: status_of(driver, page) for page in OTHER_PAGES}
    assert results == {page: 403 for page in OTHER_PAGES}


@pytest.mark.tc("AT-CSH-031")
def test_cashier_gets_403_on_other_roles_actions(as_role):
    driver = as_role("cashier")
    open_page(driver, "/pos/history")  # a page with a CSRF token
    results = {f"{m} {p}": request_as_browser(driver, m, p, data)["status"] for m, p, data in OTHER_ACTIONS}
    assert results == {key: 403 for key in results}
