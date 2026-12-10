"""admin_inventory logs in at /admin/login only."""
import pytest

from helpers import ACCOUNTS, LOGIN_FAILED, PASSWORD, login_at, open_page, path_of, status_of, wait_text

EMAIL = ACCOUNTS["admin_inventory"]


@pytest.mark.tc("AT-AI-001")
def test_admin_inventory_login_valid(as_role):
    driver = as_role("admin_inventory")
    assert path_of(driver) == "/admin"
    assert status_of(driver, "/admin/products") == 200


@pytest.mark.parametrize("door,password", [
    pytest.param("/admin/login", "wrong-password", marks=pytest.mark.tc("AT-AI-002"), id="AT-AI-002-wrong-password"),
    pytest.param("/pos/login", PASSWORD, marks=pytest.mark.tc("AT-AI-003"), id="AT-AI-003-pos-door"),
])
def test_admin_inventory_login_rejected(driver, door, password):
    login_at(driver, door, EMAIL, password)
    assert path_of(driver) == door
    wait_text(driver, LOGIN_FAILED)
    open_page(driver, "/admin/products")
    assert path_of(driver) == "/admin/login"
