"""cashier: cash sale, receipt, cash short, cancellation."""
import pytest
from selenium.webdriver.common.by import By

from helpers import (
    add_to_pos_cart, by_testid, click, create_product, create_staff, find, flash, live_click, open_page, open_shift,
    select_by_value, sell, stock_of, wait, wait_text,
)
from server import query


def tx(tx_id):
    return query("SELECT t.status, t.transaction_type, t.total, p.payment_method, p.payment_status"
                 " FROM transactions t JOIN payments p ON p.transaction_id = t.id WHERE t.id = %s", (tx_id,))[0]


@pytest.mark.tc("AT-CSH-010")
def test_cash_sale_reduces_stock(as_role):
    pid, name = create_product(price=45000, stock=10)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    tx_id, _ = sell(driver, name, 50000)
    assert tx(tx_id) == ("completed", "pos", 45000, "cash", "settlement")
    assert stock_of(pid) == 9


@pytest.mark.tc("AT-CSH-011")
def test_receipt_of_cash_sale(as_role):
    _, name = create_product(price=45000)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    tx_id, number = sell(driver, name, 50000)
    open_page(driver, f"/pos/receipt/{tx_id}?paid=999999")
    wait_text(driver, number)
    wait_text(driver, name)
    # The cash received comes from the database, not from the address.
    wait_text(driver, "Rp 50.000")


@pytest.mark.tc("AT-CSH-012")
def test_cash_short_blocks_payment(as_role):
    pid, name = create_product(price=45000)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    add_to_pos_cart(driver, name)
    find(driver, by_testid("pos-paid")).send_keys("1000")
    error = find(driver, by_testid("pos-cash-error"))
    wait(driver).until(lambda _: "Cash is short by" in error.text)
    assert not find(driver, by_testid("pos-pay")).is_enabled()
    assert query("SELECT count(*) FROM transaction_details WHERE product_id = %s", (pid,))[0][0] == 0


@pytest.mark.tc("AT-CSH-013")
def test_sales_screen_fits_a_phone(as_role):
    create_product(price=45000)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    driver.execute_cdp_cmd("Emulation.setDeviceMetricsOverride",
                           {"width": 375, "height": 667, "deviceScaleFactor": 1, "mobile": True})
    open_page(driver, "/pos")
    search = find(driver, by_testid("pos-search"))
    wait(driver).until(lambda _: search.is_displayed())
    products_width, page_width = driver.execute_script(
        "return [arguments[0].closest('section').getBoundingClientRect().width,"
        " document.documentElement.scrollWidth]", search)
    assert products_width > 300
    assert page_width <= 375


def open_cancel(driver, number):
    open_page(driver, "/pos/cancel")
    click(driver, by_testid(f"pos-cancel-open-{number}"))
    reason = find(driver, (By.NAME, "reason"))
    wait(driver).until(lambda _: reason.is_displayed())
    return reason


@pytest.mark.tc("AT-CSH-020")
def test_cancel_sale_returns_stock(as_role):
    pid, name = create_product(price=45000, stock=10)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    tx_id, number = sell(driver, name, 50000)
    assert stock_of(pid) == 9
    reason = open_cancel(driver, number)
    select_by_value(driver, "refund_method", "cash")
    reason.send_keys("Customer returned the flowers.")
    live_click(driver, by_testid("pos-cancel-submit"))
    assert flash(driver) == f"Transaction {number} has been cancelled and stock has been returned."
    status, refund, saved_reason = query(
        "SELECT status, refund_method, cancel_reason FROM transactions WHERE id = %s", (tx_id,))[0]
    assert (status, refund, saved_reason) == ("cancelled", "cash", "Customer returned the flowers.")
    assert stock_of(pid) == 10
    open_page(driver, f"/pos/receipt/{tx_id}")
    wait_text(driver, "Receipt Unavailable")


@pytest.mark.tc("AT-CSH-021")
def test_cancel_without_reason_is_rejected(as_role):
    pid, name = create_product(price=45000, stock=10)
    driver = as_role("cashier", create_staff("cashier"))
    open_shift(driver)
    tx_id, number = sell(driver, name, 50000)
    open_cancel(driver, number)
    # Bypass the browser's own "required" check so the server validation is what is tested.
    driver.execute_script("document.querySelector('textarea[name=reason]').removeAttribute('required')")
    live_click(driver, by_testid("pos-cancel-submit"))
    assert "reason" in flash(driver, "errors").lower()
    assert query("SELECT status FROM transactions WHERE id = %s", (tx_id,))[0][0] == "completed"
    assert stock_of(pid) == 9
