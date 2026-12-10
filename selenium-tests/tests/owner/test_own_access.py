"""owner is blocked from the URLs of the other roles (GET pages and POST/PATCH actions)."""
import pytest

from helpers import open_page, request_as_browser, status_of

OTHER_PAGES = [
    # admin_order (owner may only view payment issues)
    "/admin/orders", "/admin/orders/1", "/admin/order-milestones", "/admin/order-shipping",
    "/admin/order-cancellations",
    # admin_inventory
    "/admin/products", "/admin/products/create", "/admin/products/import", "/admin/categories", "/admin/stock",
    "/admin/stock/restock", "/admin/stock/adjustments", "/admin/stock/history",
    # cashier
    "/pos", "/pos/history", "/pos/cancel",
    # member
    "/checkout", "/track", "/profile", "/notifications",
]

OTHER_ACTIONS = [
    ("PATCH", "/admin/orders/1/status", {"status": "completed"}),
    ("PATCH", "/admin/order-cancellations/1/approve", {}),
    ("POST", "/admin/payment-issues/1/recheck", {}),  # owner has view only
    ("POST", "/admin/products", {"product_name": "x", "category_id": "1", "price": "1"}),
    ("POST", "/admin/stock/restock", {"product_id": "1", "quantity": "5"}),
    ("POST", "/pos/cancel/1", {"reason": "x", "refund_method": "cash"}),
    ("POST", "/checkout", {"fulfillment": "pickup"}),
]


@pytest.mark.tc("AT-OWN-030")
def test_owner_gets_403_on_other_roles_pages(as_role):
    driver = as_role("owner")
    results = {page: status_of(driver, page) for page in OTHER_PAGES}
    assert results == {page: 403 for page in OTHER_PAGES}


@pytest.mark.tc("AT-OWN-031")
def test_owner_gets_403_on_other_roles_actions(as_role):
    driver = as_role("owner")
    open_page(driver, "/admin/reports")  # a page with a CSRF token
    results = {f"{m} {p}": request_as_browser(driver, m, p, data)["status"] for m, p, data in OTHER_ACTIONS}
    assert results == {key: 403 for key in results}
