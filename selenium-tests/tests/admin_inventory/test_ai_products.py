"""admin_inventory: add, edit and deactivate products."""
import pytest

from helpers import (
    by_testid, click, create_product, flash, live_click, open_page, path_of, select_by_text, status_of, stock_of, submit,
    type_into, unique,
)
from server import query


def product(name):
    return query("SELECT id, price, status, is_active, category_id FROM products WHERE product_name = %s", (name,))


@pytest.mark.tc("AT-AI-010")
def test_add_product_with_initial_stock(as_role):
    name = unique("Selenium Tulip")
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/products/create")
    type_into(driver, "product_name", name)
    select_by_text(driver, "category_id", "Flower Box")
    type_into(driver, "price", "210000")
    type_into(driver, "stock", "7")
    type_into(driver, "description", "Added by Selenium.")
    submit(driver, by_testid("product-save"))
    assert path_of(driver) == "/admin/products"
    assert flash(driver) == "Product created."
    [(pid, price, status, active, _)] = product(name)
    assert (price, status, active) == (210000, "available", True)
    assert stock_of(pid) == 7


@pytest.mark.tc("AT-AI-011")
def test_add_product_without_name_is_rejected(as_role):
    driver = as_role("admin_inventory")
    before = query("SELECT count(*) FROM products")[0][0]
    open_page(driver, "/admin/products/create")
    # Bypass the browser's own "required" check so the server validation is what is tested.
    driver.execute_script("document.querySelectorAll('[required]').forEach(e => e.removeAttribute('required'))")
    select_by_text(driver, "category_id", "Flower Box")
    type_into(driver, "price", "1000")
    submit(driver, by_testid("product-save"))
    assert path_of(driver) == "/admin/products/create"
    assert "product name" in flash(driver, "errors").lower()
    assert query("SELECT count(*) FROM products")[0][0] == before


@pytest.mark.tc("AT-AI-012")
def test_edit_product_price_and_status(as_role):
    pid, name = create_product(price=150000)
    driver = as_role("admin_inventory")
    open_page(driver, f"/admin/products/{pid}/edit")
    type_into(driver, "price", "175000")
    select_by_text(driver, "status", "Unavailable")
    submit(driver, by_testid("product-update"))
    assert flash(driver) == "Product updated."
    [(_, price, status, active, _)] = product(name)
    assert (price, status, active) == (175000, "unavailable", True)


@pytest.mark.tc("AT-AI-013")
def test_deactivate_product_hides_it_from_catalog(as_role):
    pid, name = create_product()
    driver = as_role("admin_inventory")
    open_page(driver, f"/admin/products?q={name.split()[-1]}")
    click(driver, by_testid(f"product-toggle-{pid}"))
    live_click(driver, by_testid("confirm-accept"))
    assert flash(driver) == "Product deactivated."
    assert product(name)[0][3] is False
    assert status_of(driver, f"/products/{pid}") == 404
