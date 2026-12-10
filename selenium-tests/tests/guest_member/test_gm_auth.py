"""Member login (valid, wrong password, wrong door), register with email code, forgot password."""
import re
import uuid

import pytest

from helpers import (
    ACCOUNTS, LOGIN_FAILED, PASSWORD, by_testid, log_offset, log_since, login_at, member_login, open_page,
    path_of, status_of, submit, type_into, wait, wait_text,
)
from server import query

NEW_PASSWORD = "Mawar!Selenium#2026x"


@pytest.mark.tc("AT-GM-010")
def test_member_login_valid(driver):
    member_login(driver, ACCOUNTS["member"])
    assert path_of(driver) != "/login"
    assert status_of(driver, "/track") == 200
    open_page(driver, "/track")
    assert path_of(driver) == "/track"


@pytest.mark.parametrize("door,email,password", [
    pytest.param("/login", ACCOUNTS["member"], "wrong-password", marks=pytest.mark.tc("AT-GM-011"), id="AT-GM-011-wrong-password"),
    pytest.param("/login", ACCOUNTS["admin_order"], PASSWORD, marks=pytest.mark.tc("AT-GM-012"), id="AT-GM-012-staff-at-member-door"),
    pytest.param("/login", ACCOUNTS["cashier"], PASSWORD, marks=pytest.mark.tc("AT-GM-013"), id="AT-GM-013-cashier-at-member-door"),
    pytest.param("/admin/login", ACCOUNTS["member"], PASSWORD, marks=pytest.mark.tc("AT-GM-014"), id="AT-GM-014-member-at-admin-door"),
    pytest.param("/pos/login", ACCOUNTS["member"], PASSWORD, marks=pytest.mark.tc("AT-GM-015"), id="AT-GM-015-member-at-pos-door"),
])
def test_member_login_rejected(driver, door, email, password):
    login_at(driver, door, email, password)
    assert path_of(driver) == door
    wait_text(driver, LOGIN_FAILED)
    open_page(driver, "/track")
    assert path_of(driver) == "/login"


def start_registration(driver):
    # The app checks DNS for the domain, so it must be a real one. Mail only goes to the log.
    email = f"selenium.{uuid.uuid4().hex[:10]}@gmail.com"
    open_page(driver, "/register")
    type_into(driver, "name", "Selenium Member")
    type_into(driver, "email", email)
    type_into(driver, "password", NEW_PASSWORD)
    type_into(driver, "password_confirmation", NEW_PASSWORD)
    offset = log_offset()
    submit(driver, by_testid("register-submit"))
    assert path_of(driver) == "/register/verify"
    match = wait(driver).until(lambda _: re.search(r"verification code:\s+(\d{6})", log_since(offset)))
    return email, match.group(1)


def user_exists(email):
    return query("SELECT count(*) FROM users WHERE email = %s", (email,))[0][0] == 1


@pytest.mark.tc("AT-GM-016")
def test_register_with_email_code(driver):
    email, code = start_registration(driver)
    assert not user_exists(email)
    type_into(driver, "code", code)
    submit(driver, by_testid("verify-submit"))
    assert user_exists(email)
    assert status_of(driver, "/track") == 200


@pytest.mark.tc("AT-GM-017")
def test_register_wrong_code_creates_no_account(driver):
    email, code = start_registration(driver)
    type_into(driver, "code", "000000" if code != "000000" else "111111")
    submit(driver, by_testid("verify-submit"))
    wait_text(driver, "That code is not correct.")
    assert not user_exists(email)


@pytest.mark.tc("AT-GM-018")
def test_forgot_password_sends_link(driver):
    open_page(driver, "/forgot-password")
    type_into(driver, "email", "demo.member4@floristsync.test")
    offset = log_offset()
    submit(driver, by_testid("forgot-submit"))
    wait_text(driver, "We have emailed you a password reset link.")
    wait(driver).until(lambda _: "/reset-password/" in log_since(offset))


@pytest.mark.tc("AT-GM-019")
def test_forgot_password_unknown_email(driver):
    open_page(driver, "/forgot-password")
    type_into(driver, "email", "nobody@floristsync.test")
    submit(driver, by_testid("forgot-submit"))
    wait_text(driver, "We could not find an account with this email address.")
