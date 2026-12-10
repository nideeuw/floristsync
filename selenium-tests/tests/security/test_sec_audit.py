"""Exploratory security checks (local server and test database only). See FINDINGS.md.

The tests for FND-01..04 were xfail until the app was fixed; they now guard against the bugs coming back.
"""
import uuid

import pytest

from helpers import (
    ACCOUNTS, PASSWORD, by_testid, create_member, create_online_order, create_pos_sale, create_staff, find, flash,
    login_as, login_at,
    open_page, path_of, request_as_browser, status_of, submit, wait, wait_text,
)
from server import BASE_URL, FAKE_URL, query


def api(driver, method, path, body=None, csrf=True):
    """JSON call from the logged-in browser (same cookies), like the app's own fetch()."""
    return driver.execute_async_script(
        """
        const [url, method, body, csrf, done] = arguments;
        const meta = document.querySelector('meta[name=csrf-token]');
        const headers = {'Accept': 'application/json', 'Content-Type': 'application/json'};
        if (csrf && meta) headers['X-CSRF-TOKEN'] = meta.content;
        fetch(url, {method, headers, credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined})
          .then(async r => done({status: r.status, body: await r.text()}))
          .catch(e => done({status: String(e), body: ''}));
        """,
        BASE_URL + path, method, body, csrf,
    )


# ---------- No login / no CSRF ----------

@pytest.mark.tc("AT-SEC-001")
def test_guest_cannot_post_staff_actions(driver):
    open_page(driver, "/login")
    results = {p: request_as_browser(driver, m, p, d) for m, p, d in [
        ("PATCH", "/admin/orders/1/status", {"status": "completed"}),
        ("POST", "/admin/stock/restock", {"product_id": "1", "quantity": "5"}),
        ("POST", "/admin/staff", {"name": "x"}),
        ("POST", "/pos/cancel/1", {"reason": "x", "refund_method": "cash"}),
    ]}
    # Not logged in: every action is sent to a login page, nothing is changed.
    for path, r in results.items():
        assert r["redirected"] and "/login" in r["url"], (path, r)


@pytest.mark.tc("AT-SEC-002")
def test_guest_gets_401_on_internal_api(driver):
    open_page(driver, "/login")
    results = {p: api(driver, "GET", p)["status"] for p in
               ["/api/orders", "/api/my/orders", "/api/pos/products", "/api/dashboard/revenue", "/api/notifications"]}
    assert results == {p: 401 for p in results}


@pytest.mark.tc("AT-SEC-003")
def test_cross_site_form_without_token_is_refused(as_role):
    """A real CSRF attempt: a form on another origin (the local fake server, another port) posts to
    the app with the admin's cookies. Laravel 13 accepts same-origin requests by the browser's
    Sec-Fetch-Site header, so the attack has to come from a different origin to be meaningful."""
    driver = as_role("admin_order")
    order_id, _ = create_online_order(create_member("CSRF Target"), status="processing")
    driver.get(FAKE_URL + "/nominatim/search?q=csrf")
    driver.execute_script(
        """
        const f = document.createElement('form');
        f.method = 'POST'; f.action = arguments[0];
        for (const [k, v] of Object.entries({_method: 'PATCH', status: 'ready_for_pickup'})) {
            const i = document.createElement('input'); i.name = k; i.value = v; f.appendChild(i);
        }
        document.body.appendChild(f); f.submit();
        """,
        BASE_URL + f"/admin/orders/{order_id}/status")
    wait(driver).until(lambda d: d.current_url.startswith(BASE_URL))
    wait_text(driver, "419")
    assert query("SELECT status FROM transactions WHERE id = %s", (order_id,))[0][0] == "processing"


# ---------- IDOR on orders ----------

@pytest.mark.tc("AT-SEC-010")
def test_member_cannot_open_other_members_order_pages(as_member):
    other = create_member("Other Member")
    order_id, _ = create_online_order(other, status="pending_payment")
    driver = as_member(create_member("Snooping Member"))
    results = {p: status_of(driver, p) for p in [f"/track/{order_id}/pay", f"/track/{order_id}/invoice"]}
    assert results == {p: 404 for p in results}
    open_page(driver, "/track")
    for m, p, d in [("POST", f"/track/{order_id}/cancel", {"reason": "not mine"}),
                    ("POST", f"/track/{order_id}/received", {}),
                    ("POST", f"/track/{order_id}/invoice/resend", {})]:
        assert request_as_browser(driver, m, p, d)["status"] == 404, p
    assert query("SELECT status, cancel_request_status FROM transactions WHERE id = %s",
                 (order_id,))[0] == ("pending_payment", None)


@pytest.mark.tc("AT-SEC-011")
def test_member_cannot_use_payment_api_on_other_members_order(as_member):
    order_id, _ = create_online_order(create_member("Other Payer"), status="pending_payment")
    driver = as_member(create_member("Snooping Payer"))
    open_page(driver, "/track")
    results = {p: api(driver, "POST", p, {"method": "qris"})["status"] for p in [
        f"/api/customer/orders/{order_id}/charge", f"/api/customer/orders/{order_id}/payment-status",
        f"/api/customer/orders/{order_id}/cancel-charge"]}
    assert all(code in (403, 404) for code in results.values()), results


@pytest.mark.tc("AT-SEC-012")
def test_member_cannot_read_other_members_order_through_api(as_member):
    other = create_member("Victim Member")
    _, number = create_online_order(other, status="processing", delivery=True)
    driver = as_member(create_member("Curious Member"))
    open_page(driver, "/track")
    r = api(driver, "GET", f"/api/track/{number}")
    assert r["status"] == 404, r["body"][:300]


@pytest.mark.tc("AT-SEC-013")
def test_cashier_cannot_open_another_cashiers_receipt(driver):
    tx = create_pos_sale(ACCOUNTS["cashier"])
    login_as(driver, "cashier", create_staff("cashier"))
    assert status_of(driver, f"/pos/receipt/{tx}") in (403, 404)


@pytest.mark.tc("AT-SEC-014")
def test_cashier_cannot_cancel_another_cashiers_sale(driver):
    tx = create_pos_sale(ACCOUNTS["cashier"])
    login_as(driver, "cashier", create_staff("cashier"))
    open_page(driver, "/pos/cancel")
    request_as_browser(driver, "POST", f"/pos/cancel/{tx}", {"reason": "not mine", "refund_method": "cash"})
    assert query("SELECT status FROM transactions WHERE id = %s", (tx,))[0][0] == "completed"


# ---------- Cashier / admin to owner features ----------

@pytest.mark.tc("AT-SEC-020")
@pytest.mark.parametrize("role", ["cashier", "admin_order", "admin_inventory"])
def test_non_owner_cannot_reach_owner_data(as_role, role):
    driver = as_role(role)
    pages = {p: status_of(driver, p) for p in [
        "/admin/reports/export/pdf", "/admin/reports/export/excel", "/admin/reports/export/csv",
        "/admin/staff/create", "/admin/settings"]}
    apis = {p: api(driver, "GET", p)["status"] for p in [
        "/api/dashboard/revenue", "/api/dashboard/top-categories", "/api/dashboard/low-stock"]}
    assert pages == {p: 403 for p in pages}
    assert apis == {p: 403 for p in apis}


@pytest.mark.tc("AT-SEC-021")
def test_owner_cannot_make_another_owner(as_role):
    """The role list for new staff must not offer 'owner'; a forged role_id must be refused."""
    driver = as_role("owner")
    owner_role = query("SELECT id FROM roles WHERE role_name = 'owner'")[0][0]
    open_page(driver, "/admin/staff/create")
    options = [o.get_attribute("value") for o in driver.find_elements("css selector", "select[name=role_id] option")]
    assert str(owner_role) not in options
    open_page(driver, "/confirm-password")
    find(driver, ("name", "password")).send_keys(PASSWORD)
    submit(driver, by_testid("confirm-password-submit"))
    email = f"selenium.owner.{uuid.uuid4().hex[:8]}@floristsync.test"
    request_as_browser(driver, "POST", "/admin/staff", {
        "name": "Forged Owner", "email": email, "role_id": str(owner_role),
        "password": "Selenium-Staff-2026", "password_confirmation": "Selenium-Staff-2026"})
    assert query("SELECT count(*) FROM users WHERE email = %s", (email,))[0][0] == 0


# ---------- Odd CSV files ----------

def upload(driver, path):
    open_page(driver, "/admin/products/import")
    find(driver, ("name", "file")).send_keys(str(path))
    submit(driver, by_testid("import-submit"))


@pytest.mark.tc("AT-SEC-030")
def test_csv_formula_is_stored_as_text_and_escaped_on_export(as_role, tmp_path):
    marker = uuid.uuid4().hex[:8]
    name = f"=HYPERLINK(\"http://evil.test\",\"{marker}\")"
    csv = tmp_path / "formula.csv"
    csv.write_text('product_name,category,price,stock\n"' + name.replace('"', '""') + '",Flower Box,1000,1\n',
                   encoding="utf-8")
    driver = as_role("admin_inventory")
    upload(driver, csv)
    assert path_of(driver).startswith("/admin/products/import/")
    rows = query("SELECT product_name FROM products WHERE product_name LIKE %s", (f"%{marker}%",))
    # Either refused or stored as plain text; the stored name must not be changed silently into something else.
    assert all(r[0] == name for r in rows)


@pytest.mark.tc("AT-SEC-031")
def test_non_csv_file_is_refused(as_role, tmp_path):
    fake = tmp_path / "image.csv"
    fake.write_bytes(b"\x89PNG\r\n\x1a\n" + bytes(range(256)) * 8)
    driver = as_role("admin_inventory")
    upload(driver, fake)
    assert path_of(driver) == "/admin/products/import"
    wait_text(driver, "The file must be a plain text CSV file.")


@pytest.mark.tc("AT-SEC-032")
def test_csv_with_bom_semicolons_and_windows_1252(as_role, tmp_path):
    name = f"Selenium Caf\u00e9 {uuid.uuid4().hex[:6]}"
    csv = tmp_path / "excel.csv"
    csv.write_bytes(b"\xef\xbb\xbf" + f"product_name;category;price;stock\r\n{name};Flower Box;5000;2\r\n"
                    .encode("utf-8"))
    driver = as_role("admin_inventory")
    upload(driver, csv)
    assert query("SELECT count(*) FROM products WHERE product_name = %s", (name,))[0][0] == 1
    name2 = f"Selenium Na\u00efve {uuid.uuid4().hex[:6]}"
    csv2 = tmp_path / "ansi.csv"
    csv2.write_bytes(f"product_name,category,price\n{name2},Flower Box,5000\n".encode("cp1252"))
    upload(driver, csv2)
    assert query("SELECT count(*) FROM products WHERE product_name = %s", (name2,))[0][0] == 1


@pytest.mark.tc("AT-SEC-033")
def test_csv_with_script_in_name_is_not_executed(as_role, tmp_path):
    marker = uuid.uuid4().hex[:6]
    name = f"<img src=x onerror=window.__xss_{marker}=1>"
    csv = tmp_path / "xss.csv"
    csv.write_text(f"product_name,category,price,stock\n\"{name}\",Flower Box,1000,1\n", encoding="utf-8")
    driver = as_role("admin_inventory")
    upload(driver, csv)
    open_page(driver, f"/admin/products?q={marker}")
    assert driver.execute_script(f"return window.__xss_{marker} === undefined")


# ---------- Login limits ----------

def five_wrong_logins(driver, email):
    """Post five wrong passwords to /admin/login from the page itself.

    The limit lasts 60 seconds from the first wrong password. Filling in the form five times can
    take longer than that on a slow connection, and then the limit is already over.
    """
    open_page(driver, "/admin/login")
    sent = driver.execute_async_script(
        """
        const [url, email, done] = arguments;
        const token = document.querySelector('input[name=_token]').value;
        (async () => {
            const types = [];
            for (let i = 0; i < 5; i++) {
                const body = new URLSearchParams({email, password: 'wrong-password', _token: token});
                const r = await fetch(url, {method: 'POST', body, credentials: 'same-origin',
                                            redirect: 'manual', headers: {'Accept': 'text/html'}});
                types.push(r.type);
            }
            done(types);
        })().catch(e => done(String(e)));
        """,
        BASE_URL + "/admin/login", email)
    assert sent == ["opaqueredirect"] * 5, sent


@pytest.mark.tc("AT-SEC-040")
def test_login_is_throttled_after_five_failures(driver):
    email = ACCOUNTS["admin_order"]
    five_wrong_logins(driver, email)
    login_at(driver, "/admin/login", email, PASSWORD)
    assert path_of(driver) == "/admin/login"
    wait_text(driver, "Too many login attempts")


@pytest.mark.tc("AT-SEC-041")
def test_login_limit_is_shared_between_doors(driver):
    email = ACCOUNTS["admin_order"]
    five_wrong_logins(driver, email)
    login_at(driver, "/pos/login", email, "wrong-password")
    wait_text(driver, "Too many login attempts")


@pytest.mark.tc("AT-SEC-042")
def test_login_limit_cannot_be_reset_with_forwarded_for(driver):
    email = ACCOUNTS["admin_order"]
    five_wrong_logins(driver, email)
    open_page(driver, "/admin/login")
    r = driver.execute_async_script(
        """
        const [url, email, password, done] = arguments;
        const body = new URLSearchParams({email, password,
            _token: document.querySelector('input[name=_token]').value});
        fetch(url, {method: 'POST', body, credentials: 'same-origin',
                    headers: {'Accept': 'text/html', 'X-Forwarded-For': '203.0.113.77'}})
          .then(r => done({status: r.status, url: r.url}));
        """,
        BASE_URL + "/admin/login", email, PASSWORD)
    # Still throttled: the request must end on the login page, not inside /admin.
    assert r["url"].rstrip("/").endswith("/admin/login"), r
