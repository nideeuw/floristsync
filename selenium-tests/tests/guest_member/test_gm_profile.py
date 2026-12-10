"""Profile: edit name and phone, change email with a code from the log."""
import re
import uuid

import pytest

from helpers import (
    PASSWORD, by_testid, create_member, find, log_offset, log_since, member_login, open_page, path_of, submit,
    type_into, user_id, wait, wait_source_text, wait_text,
)
from server import query


@pytest.mark.tc("AT-GM-050")
def test_member_edits_profile(driver):
    email = create_member()
    member_login(driver, email)
    open_page(driver, "/profile")
    type_into(driver, "name", "Selenium Renamed")
    type_into(driver, "phone", "081298765432")
    submit(driver, by_testid("profile-save"))
    assert path_of(driver) == "/profile"
    wait_source_text(driver, "Saved.")
    assert query("SELECT name, phone FROM users WHERE email = %s", (email,))[0] == (
        "Selenium Renamed", "081298765432")


def start_email_change(driver):
    email = create_member()
    new_email = f"selenium.{uuid.uuid4().hex[:10]}@gmail.com"  # the app checks DNS of the domain
    member_login(driver, email)
    open_page(driver, "/profile")
    type_into(driver, "email", new_email)
    type_into(driver, "current_password", PASSWORD)  # shown once the email differs
    offset = log_offset()
    submit(driver, by_testid("profile-save"))
    assert path_of(driver) == "/profile/email"
    code = wait(driver).until(lambda _: re.search(r"Confirm your new email: (\d{6})", log_since(offset))).group(1)
    return email, new_email, code


@pytest.mark.tc("AT-GM-051")
def test_member_changes_email_with_code(driver):
    old_email, new_email, code = start_email_change(driver)
    uid = user_id(old_email)
    assert query("SELECT email FROM users WHERE id = %s", (uid,))[0][0] == old_email  # not yet
    type_into(driver, "code", code)
    submit(driver, by_testid("email-change-submit"))
    assert path_of(driver) == "/profile"
    wait_source_text(driver, "Your new email is confirmed and saved.")
    assert query("SELECT email FROM users WHERE id = %s", (uid,))[0][0] == new_email


@pytest.mark.tc("AT-GM-052")
def test_wrong_email_code_keeps_old_email(driver):
    old_email, new_email, code = start_email_change(driver)
    type_into(driver, "code", "000000" if code != "000000" else "111111")
    submit(driver, by_testid("email-change-submit"))
    wait_text(driver, "That code is not correct.")
    assert query("SELECT count(*) FROM users WHERE email = %s", (old_email,))[0][0] == 1
    assert query("SELECT count(*) FROM users WHERE email = %s", (new_email,))[0][0] == 0
