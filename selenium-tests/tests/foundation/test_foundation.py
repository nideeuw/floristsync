"""Foundation: the login doors and what a guest sees on protected pages. Not owned by one role."""
import pytest

from helpers import by_testid, find, open_page, path_of

# Where bootstrap/app.php (redirectGuestsTo) sends a guest.
GUEST_REDIRECTS = [
    ("AT-FND-001", "/admin", "/admin/login"),
    ("AT-FND-002", "/admin/orders", "/admin/login"),
    ("AT-FND-003", "/admin/products", "/admin/login"),
    ("AT-FND-004", "/admin/reports", "/admin/login"),
    ("AT-FND-005", "/admin/staff", "/admin/login"),
    ("AT-FND-006", "/pos", "/pos/login"),
    ("AT-FND-007", "/pos/history", "/pos/login"),
    ("AT-FND-008", "/pos/cancel", "/pos/login"),
    ("AT-FND-009", "/checkout", "/login"),
    ("AT-FND-010", "/track", "/login"),
    ("AT-FND-011", "/profile", "/login"),
    ("AT-FND-012", "/notifications", "/login"),
]


@pytest.mark.parametrize("page,door", [
    pytest.param(page, door, marks=pytest.mark.tc(tc), id=tc) for tc, page, door in GUEST_REDIRECTS
])
def test_guest_is_sent_to_the_right_login_door(driver, page, door):
    open_page(driver, page)
    assert path_of(driver) == door


@pytest.mark.parametrize("door,title", [
    pytest.param("/login", "Welcome back", marks=pytest.mark.tc("AT-FND-013"), id="AT-FND-013"),
    pytest.param("/admin/login", "Staff sign in", marks=pytest.mark.tc("AT-FND-014"), id="AT-FND-014"),
    pytest.param("/pos/login", "Cashier sign in", marks=pytest.mark.tc("AT-FND-015"), id="AT-FND-015"),
])
def test_login_door_shows_its_form(driver, door, title):
    open_page(driver, door)
    find(driver, by_testid("login-submit"))
    assert driver.find_element("name", "email").is_displayed()
    assert title in driver.find_element("tag name", "h1").get_attribute("textContent")
