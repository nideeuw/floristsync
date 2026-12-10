"""admin_order logs in at /admin/login only."""
import pytest

from helpers import ACCOUNTS, LOGIN_FAILED, PASSWORD, login_at, open_page, path_of, status_of, wait_text

EMAIL = ACCOUNTS["admin_order"]


@pytest.mark.tc("AT-AO-001")
def test_admin_order_login_valid(as_role):
    driver = as_role("admin_order")
    assert path_of(driver) == "/admin"
    assert status_of(driver, "/admin/orders") == 200


@pytest.mark.parametrize("door,password", [
    pytest.param("/admin/login", "wrong-password", marks=pytest.mark.tc("AT-AO-002"), id="AT-AO-002-wrong-password"),
    pytest.param("/login", PASSWORD, marks=pytest.mark.tc("AT-AO-003"), id="AT-AO-003-member-door"),
    pytest.param("/pos/login", PASSWORD, marks=pytest.mark.tc("AT-AO-004"), id="AT-AO-004-pos-door"),
])
def test_admin_order_login_rejected(driver, door, password):
    login_at(driver, door, EMAIL, password)
    assert path_of(driver) == door
    wait_text(driver, LOGIN_FAILED)
    open_page(driver, "/admin/orders")
    assert path_of(driver) == "/admin/login"
