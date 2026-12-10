"""owner: add, edit and deactivate staff accounts."""
import uuid

import pytest
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC

from helpers import (
    LOGIN_FAILED, PASSWORD, by_testid, click, create_staff, find, flash, live_click, login_at, open_page, path_of,
    select_by_text, submit, type_into, user_id, wait, wait_text,
)
from server import query

STAFF_PASSWORD = "Selenium-Staff-2026"


def confirm_own_password(driver):
    """Staff store/update/destroy sit behind Laravel's password.confirm (valid for 3 hours)."""
    open_page(driver, "/confirm-password")
    type_into(driver, "password", PASSWORD)
    submit(driver, by_testid("confirm-password-submit"))
    assert path_of(driver) != "/confirm-password"


def add_cashier(driver):
    confirm_own_password(driver)
    email = f"selenium.cashier.{uuid.uuid4().hex[:8]}@floristsync.test"
    open_page(driver, "/admin/staff/create")
    type_into(driver, "name", "Selenium Cashier")
    type_into(driver, "email", email)
    type_into(driver, "phone", "081200001111")
    select_by_text(driver, "role_id", "Cashier")
    type_into(driver, "password", STAFF_PASSWORD)
    type_into(driver, "password_confirmation", STAFF_PASSWORD)
    submit(driver, by_testid("staff-save"))
    return email


@pytest.mark.tc("AT-OWN-020")
def test_owner_adds_cashier_who_can_log_in_at_pos(as_role, driver):
    as_role("owner")
    email = add_cashier(driver)
    assert path_of(driver) == "/admin/staff"
    assert flash(driver) == "Staff account Selenium Cashier created."
    assert query("SELECT r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = %s",
                 (email,))[0][0] == "cashier"
    driver.delete_all_cookies()
    login_at(driver, "/pos/login", email, STAFF_PASSWORD)
    assert path_of(driver) == "/pos"


@pytest.mark.tc("AT-OWN-021")
def test_owner_edits_staff(as_role, driver):
    as_role("owner")
    email = add_cashier(driver)
    uid = user_id(email)
    open_page(driver, f"/admin/staff/{uid}/edit")
    type_into(driver, "name", "Selenium Cashier Renamed")
    select_by_text(driver, "role_id", "Admin Inventory")
    submit(driver, by_testid("staff-update"))
    assert flash(driver) == "Staff account Selenium Cashier Renamed updated."
    assert query("SELECT u.name, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = %s",
                 (uid,))[0] == ("Selenium Cashier Renamed", "admin_inventory")


@pytest.mark.tc("AT-OWN-022")
def test_deactivated_staff_cannot_log_in(as_role, driver):
    as_role("owner")
    email = add_cashier(driver)
    uid = user_id(email)
    open_page(driver, f"/admin/staff?q={email}")
    click(driver, by_testid(f"staff-deactivate-{uid}"))
    live_click(driver, by_testid("confirm-accept"))
    assert flash(driver) == "Staff account Selenium Cashier deactivated."
    assert query("SELECT is_active FROM users WHERE id = %s", (uid,))[0][0] is False
    driver.delete_all_cookies()
    login_at(driver, "/pos/login", email, STAFF_PASSWORD)
    assert path_of(driver) == "/pos/login"
    wait_text(driver, LOGIN_FAILED)


@pytest.mark.tc("AT-OWN-023")
def test_staff_password_shorter_than_10_is_rejected(as_role, driver):
    as_role("owner")
    confirm_own_password(driver)
    email = f"selenium.short.{uuid.uuid4().hex[:8]}@floristsync.test"
    open_page(driver, "/admin/staff/create")
    type_into(driver, "name", "Selenium Short")
    type_into(driver, "email", email)
    select_by_text(driver, "role_id", "Cashier")
    type_into(driver, "password", "short1")
    type_into(driver, "password_confirmation", "short1")
    submit(driver, by_testid("staff-save"))
    assert "at least 10 characters" in flash(driver, "errors")
    assert query("SELECT count(*) FROM users WHERE email = %s", (email,))[0][0] == 0


def confirm_in_modal(driver, password):
    modal = find(driver, by_testid("password-confirm-modal"))
    wait(driver).until(lambda _: modal.is_displayed())
    field = wait(driver).until(EC.element_to_be_clickable(by_testid("password-confirm-input")))
    field.clear()
    field.send_keys(password)


@pytest.mark.tc("AT-OWN-024")
def test_adding_staff_first_asks_for_owner_password(as_role, driver):
    """Without a recent confirmation a modal asks for the owner's password, then the form is saved at once."""
    as_role("owner")
    email = f"selenium.confirm.{uuid.uuid4().hex[:8]}@floristsync.test"
    open_page(driver, "/admin/staff/create")
    type_into(driver, "name", "Selenium Confirm")
    type_into(driver, "email", email)
    select_by_text(driver, "role_id", "Cashier")
    type_into(driver, "password", STAFF_PASSWORD)
    type_into(driver, "password_confirmation", STAFF_PASSWORD)
    click(driver, by_testid("staff-save"))
    confirm_in_modal(driver, PASSWORD)
    assert query("SELECT count(*) FROM users WHERE email = %s", (email,))[0][0] == 0
    submit(driver, by_testid("password-confirm-accept"))
    assert path_of(driver) == "/admin/staff"
    assert flash(driver) == "Staff account Selenium Confirm created."
    assert query("SELECT count(*) FROM users WHERE email = %s", (email,))[0][0] == 1


@pytest.mark.tc("AT-OWN-025")
def test_editing_staff_keeps_input_when_owner_password_is_wrong(as_role, driver):
    as_role("owner")
    email = create_staff("cashier")
    uid = user_id(email)
    open_page(driver, f"/admin/staff/{uid}/edit")
    type_into(driver, "name", "Selenium Kept Input")
    type_into(driver, "password", STAFF_PASSWORD)
    type_into(driver, "password_confirmation", STAFF_PASSWORD)
    click(driver, by_testid("staff-update"))
    confirm_in_modal(driver, "not-the-owner-password")
    click(driver, by_testid("password-confirm-accept"))
    error = find(driver, by_testid("password-confirm-error"))
    wait(driver).until(lambda _: error.is_displayed() and error.text)
    values = [find(driver, (By.NAME, n)).get_attribute("value") for n in ("name", "password", "password_confirmation")]
    assert values == ["Selenium Kept Input", STAFF_PASSWORD, STAFF_PASSWORD]
    assert query("SELECT name FROM users WHERE id = %s", (uid,))[0][0] == "Selenium cashier"
    confirm_in_modal(driver, PASSWORD)
    submit(driver, by_testid("password-confirm-accept"))
    assert flash(driver) == "Staff account Selenium Kept Input updated."
    # The new password really was saved.
    driver.delete_all_cookies()
    login_at(driver, "/pos/login", email, STAFF_PASSWORD)
    assert path_of(driver) == "/pos"
