"""cashier: a shift is opened and closed by hand, not by logging in or out."""
import pytest

from helpers import (
    by_testid, click, close_shift, create_product, create_staff, find, flash, login_as, open_page, open_shift, request_as_browser,
    sell, status_of, submit, type_into, user_id, wait_text,
)
from server import query


def shifts(email):
    """(id, opening, counted, difference, is open) of every shift of this cashier, oldest first."""
    return query("SELECT id, opening_cash, closing_cash_counted, cash_difference, closed_at IS NULL FROM shifts"
                 " WHERE cashier_id = %s ORDER BY id", (user_id(email),))


@pytest.mark.tc("AT-CSH-040")
def test_login_does_not_open_a_shift(as_role):
    email = create_staff("cashier")
    driver = as_role("cashier", email)
    open_page(driver, "/pos")
    find(driver, by_testid("shift-open"))
    assert not driver.find_elements(*by_testid("pos-pay"))
    assert shifts(email) == []
    open_shift(driver, 200000)
    [(_, opening, counted, difference, is_open)] = shifts(email)
    assert (opening, counted, difference, is_open) == (200000, None, None, True)


@pytest.mark.tc("AT-CSH-041")
def test_shift_continues_after_logout_and_login(as_role, driver):
    email = create_staff("cashier")
    as_role("cashier", email)
    open_shift(driver, 150000)
    before = shifts(email)
    request_as_browser(driver, "POST", "/pos/logout")
    open_page(driver, "/pos")
    assert driver.current_url.endswith("/pos/login")
    assert shifts(email) == before
    login_as(driver, "cashier", email)
    open_page(driver, "/pos")
    find(driver, by_testid("pos-search"))
    assert shifts(email) == before


@pytest.mark.tc("AT-CSH-042")
def test_closing_a_shift_computes_the_cash_difference(as_role):
    _, name = create_product(price=45000)
    email = create_staff("cashier")
    driver = as_role("cashier", email)
    open_shift(driver, 200000)
    sell(driver, name, 50000)
    close_shift(driver, 240000)  # expected: 200.000 + 45.000 = 245.000
    wait_text(driver, "Cash Shortage")
    [(_, opening, counted, difference, is_open)] = shifts(email)
    assert (opening, counted, difference, is_open) == (200000, 240000, -5000, False)
    open_page(driver, "/pos")
    find(driver, by_testid("shift-open"))


@pytest.mark.tc("AT-CSH-043")
def test_shift_of_a_previous_day_must_be_closed_first(as_role):
    email = create_staff("cashier")
    query("INSERT INTO shifts (cashier_id, opened_at, opening_cash, is_active, created_on, modified_on)"
          " VALUES (%s, now() - interval '2 days', 100000, true, now(), now())", (user_id(email),))
    driver = as_role("cashier", email)
    open_page(driver, "/pos")
    find(driver, by_testid("shift-stale"))
    assert not driver.find_elements(*by_testid("pos-pay"))
    assert not driver.find_elements(*by_testid("shift-open"))
    submit(driver, by_testid("shift-stale-close"))
    type_into(driver, "closing_cash_counted", "100000")
    submit(driver, by_testid("shift-close-submit"))
    open_shift(driver, 50000)
    old, new = shifts(email)
    assert old[1:] == (100000, 100000, 0, False)
    assert new[1:] == (50000, None, None, True)


@pytest.mark.tc("AT-CSH-044")
def test_closing_a_shift_without_counting_is_rejected(as_role):
    email = create_staff("cashier")
    driver = as_role("cashier", email)
    open_shift(driver, 100000)
    open_page(driver, "/pos/history")
    click(driver, by_testid("shift-close-open"))
    # Bypass the browser's own "required" check so the server validation is what is tested.
    driver.execute_script("document.querySelector('[name=closing_cash_counted]').removeAttribute('required')")
    submit(driver, by_testid("shift-close-submit"))
    assert flash(driver, "errors")
    assert shifts(email)[0][4] is True
    assert status_of(driver, "/pos") == 200
