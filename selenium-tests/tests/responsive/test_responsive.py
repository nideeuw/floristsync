"""No page may need sideways scrolling at phone, tablet and laptop width."""
import pytest

from helpers import (
    by_testid, create_member, create_staff, find, live_click, member_login, open_page, open_shift, product_id,
)

WIDTHS = (375, 768, 1280)


def check(driver, pages):
    problems = []
    # A classic scrollbar (Windows) takes about 15px of width, an overlay one (macOS) takes none.
    # Hide it so every laptop measures the same page width.
    driver.execute_cdp_cmd("Emulation.setScrollbarsHidden", {"hidden": True})
    for width in WIDTHS:
        driver.execute_cdp_cmd("Emulation.setDeviceMetricsOverride",
                               {"width": width, "height": 800, "deviceScaleFactor": 1, "mobile": width < 768})
        for page in pages:
            open_page(driver, page)
            actual = driver.execute_script("return document.documentElement.scrollWidth")
            if actual > width + 1:
                problems.append(f"{page} at {width}px is {actual}px wide")
    assert not problems, "; ".join(problems)


@pytest.mark.tc("AT-RSP-001")
def test_guest_pages(driver):
    product = product_id("Single Red Rose")
    check(driver, ["/", "/catalog", f"/products/{product}", "/cart", "/login", "/register"])


@pytest.mark.tc("AT-RSP-002")
def test_member_pages(driver):
    product = product_id("Single Red Rose")
    member_login(driver, create_member())
    open_page(driver, f"/products/{product}")
    find(driver, by_testid("product-title"))
    live_click(driver, by_testid("add-to-cart"))
    check(driver, ["/cart", f"/checkout?selected[]={product}", "/track", "/profile"])


@pytest.mark.tc("AT-RSP-003")
def test_admin_order_pages(as_role):
    check(as_role("admin_order"), ["/admin", "/admin/orders", "/admin/order-shipping", "/admin/order-cancellations"])


@pytest.mark.tc("AT-RSP-004")
def test_admin_inventory_pages(as_role):
    check(as_role("admin_inventory"), ["/admin", "/admin/products", "/admin/products/create", "/admin/stock",
                                       "/admin/stock/history"])


@pytest.mark.tc("AT-RSP-005")
def test_owner_pages(as_role):
    check(as_role("owner"), ["/admin", "/admin/reports", "/admin/transactions", "/admin/staff", "/admin/settings"])


@pytest.mark.tc("AT-RSP-006")
def test_cashier_pages(as_role):
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    check(driver, ["/pos", "/pos/history", "/pos/cancel"])
