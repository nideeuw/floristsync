"""owner logs in at /admin/login only."""
import pytest

from helpers import ACCOUNTS, LOGIN_FAILED, PASSWORD, login_at, open_page, path_of, status_of, wait_text

EMAIL = ACCOUNTS["owner"]


@pytest.mark.tc("AT-OWN-001")
def test_owner_login_valid(as_role):
    driver = as_role("owner")
    assert path_of(driver) == "/admin"
    assert status_of(driver, "/admin/reports") == 200


@pytest.mark.parametrize("door,password", [
    pytest.param("/admin/login", "wrong-password", marks=pytest.mark.tc("AT-OWN-002"), id="AT-OWN-002-wrong-password"),
    pytest.param("/pos/login", PASSWORD, marks=pytest.mark.tc("AT-OWN-003"), id="AT-OWN-003-pos-door"),
    pytest.param("/login", PASSWORD, marks=pytest.mark.tc("AT-OWN-004"), id="AT-OWN-004-member-door"),
])
def test_owner_login_rejected(driver, door, password):
    login_at(driver, door, EMAIL, password)
    assert path_of(driver) == door
    wait_text(driver, LOGIN_FAILED)
    open_page(driver, "/admin/reports")
    assert path_of(driver) == "/admin/login"
