"""cashier logs in at /pos/login only."""
import pytest

from helpers import ACCOUNTS, LOGIN_FAILED, PASSWORD, login_at, open_page, path_of, status_of, wait_text

EMAIL = ACCOUNTS["cashier"]


@pytest.mark.tc("AT-CSH-001")
def test_cashier_login_valid(as_role):
    driver = as_role("cashier")
    assert path_of(driver) == "/pos"
    assert status_of(driver, "/pos/history") == 200


@pytest.mark.parametrize("door,password", [
    pytest.param("/pos/login", "wrong-password", marks=pytest.mark.tc("AT-CSH-002"), id="AT-CSH-002-wrong-password"),
    pytest.param("/admin/login", PASSWORD, marks=pytest.mark.tc("AT-CSH-003"), id="AT-CSH-003-admin-door"),
    pytest.param("/login", PASSWORD, marks=pytest.mark.tc("AT-CSH-004"), id="AT-CSH-004-member-door"),
])
def test_cashier_login_rejected(driver, door, password):
    login_at(driver, door, EMAIL, password)
    assert path_of(driver) == door
    wait_text(driver, LOGIN_FAILED)
    open_page(driver, "/pos")
    assert path_of(driver) == "/pos/login"
