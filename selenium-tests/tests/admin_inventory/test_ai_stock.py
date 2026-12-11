"""admin_inventory: restock and stock adjustment."""
import pytest

from helpers import (
    by_testid, create_product, flash, open_page, select_by_text, select_by_value, stock_of, submit, type_into,
)
from server import query


def last_movement(pid):
    return query("SELECT quantity_change, change_type, reason, notes FROM stocks WHERE product_id = %s"
                 " ORDER BY id DESC LIMIT 1", (pid,))[0]


@pytest.mark.tc("AT-AI-020")
def test_restock_adds_stock(as_role):
    pid, name = create_product(stock=4)
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/stock/restock")
    select_by_value(driver, "product_id", pid)
    type_into(driver, "quantity", "6")
    type_into(driver, "notes", "Morning delivery")
    submit(driver, by_testid("restock-submit"))
    assert flash(driver) == f"Stock added to {name}."
    assert stock_of(pid) == 10
    assert last_movement(pid)[:2] == (6, "in")


@pytest.mark.tc("AT-AI-021")
def test_negative_adjustment_with_reason(as_role):
    pid, name = create_product(stock=10)
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/stock/adjustments")
    select_by_value(driver, "product_id", pid)
    type_into(driver, "change", "-3")
    select_by_text(driver, "reason", "Wilted")
    type_into(driver, "notes", "Three stems wilted")
    submit(driver, by_testid("adjust-submit"))
    assert flash(driver) == f"Stock adjusted for {name}."
    assert stock_of(pid) == 7
    change, _, reason, notes = last_movement(pid)
    assert (change, notes) == (-3, "Three stems wilted")
    assert reason


@pytest.mark.parametrize("change,message", [
    pytest.param("0", "change", marks=pytest.mark.tc("AT-AI-022"), id="AT-AI-022-zero"),
    pytest.param("-50", "cannot go below zero", marks=pytest.mark.tc("AT-AI-023"), id="AT-AI-023-below-zero"),
])
def test_bad_adjustment_is_rejected(as_role, change, message):
    pid, _ = create_product(stock=5)
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/stock/adjustments")
    select_by_value(driver, "product_id", pid)
    type_into(driver, "change", change)
    select_by_text(driver, "reason", "Damaged")
    type_into(driver, "notes", "Selenium check")
    submit(driver, by_testid("adjust-submit"))
    errors = " ".join(e.get_attribute("textContent") for e in driver.find_elements(
        "css selector", '[data-testid="flash-error"], [data-testid="flash-errors"]'))
    assert message in errors.lower()
    assert stock_of(pid) == 5


@pytest.mark.tc("AT-AI-025")
def test_remove_stock_from_product_page(as_role):
    pid, _ = create_product(stock=5)
    driver = as_role("admin_inventory")
    open_page(driver, f"/admin/products/{pid}/edit")
    type_into(driver, "change", "-2")
    select_by_text(driver, "reason", "Damaged")
    submit(driver, by_testid("product-adjust-submit"))
    assert flash(driver) == "Stock updated."
    assert stock_of(pid) == 3


@pytest.mark.tc("AT-AI-024")
def test_negative_adjustment_needs_reason(as_role):
    pid, _ = create_product(stock=5)
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/stock/adjustments")
    select_by_value(driver, "product_id", pid)
    type_into(driver, "change", "-1")
    type_into(driver, "notes", "No reason given")
    submit(driver, by_testid("adjust-submit"))
    assert "reason" in (" ".join(e.get_attribute("textContent") for e in driver.find_elements(
        "css selector", '[data-testid^="flash-error"]'))).lower()
    assert stock_of(pid) == 5
