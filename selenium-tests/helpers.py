"""Explicit-wait helpers. No sleep anywhere."""
from selenium.common.exceptions import (
    ElementClickInterceptedException,
    ElementNotInteractableException,
    StaleElementReferenceException,
)
from selenium.common.exceptions import TimeoutException
from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import WebDriverWait

import uuid
from datetime import datetime

from server import BASE_URL, HERE, LOG_FILE, query

PASSWORD = "password"
TIMEOUT = 40
LOGIN_FAILED = "These credentials do not match our records."

# Seeded by RolesMenusSeeder. Password for all: "password".
ACCOUNTS = {
    "member": "member@floristsync.test",
    "admin_order": "admin.order@floristsync.test",
    "admin_inventory": "admin.inventory@floristsync.test",
    "owner": "owner@floristsync.test",
    "cashier": "cashier@floristsync.test",
}
DOORS = {"member": "/login", "admin_order": "/admin/login", "admin_inventory": "/admin/login",
         "owner": "/admin/login", "cashier": "/pos/login"}


def by_testid(name):
    return (By.CSS_SELECTOR, f'[data-testid="{name}"]')


def wait(driver, timeout=TIMEOUT):
    return WebDriverWait(driver, timeout)


def open_page(driver, path):
    driver.get(BASE_URL + path)


def find(driver, locator):
    return wait(driver).until(EC.presence_of_element_located(locator))


def click(driver, locator):
    def attempt(d):
        element = d.find_element(*locator)
        d.execute_script("arguments[0].scrollIntoView({block: 'center', behavior: 'instant'})", element)
        if not (element.is_displayed() and element.is_enabled()):
            return False
        element.click()
        return True

    WebDriverWait(driver, TIMEOUT, ignored_exceptions=(
        ElementClickInterceptedException, ElementNotInteractableException, StaleElementReferenceException,
    )).until(attempt)


def wait_page_change(driver, old_page):
    try:
        wait(driver).until(EC.staleness_of(old_page))
    except TimeoutException:
        body = driver.find_element(By.TAG_NAME, "body").text[:400].replace("\n", " | ")
        state = driver.execute_script(
            "return JSON.stringify({busy: document.querySelectorAll('[data-fs-busy]').length,"
            " loading: document.querySelectorAll('.is-loading').length, ready: document.readyState})"
        )
        log = HERE / "server.log"
        tail = "\n".join(log.read_text(errors="replace").splitlines()[-15:]) if log.exists() else ""
        raise AssertionError(
            f"Page did not change after click. State={state}. URL={driver.current_url}\nPage text: {body}\nserver.log:\n{tail}"
        ) from None


def submit(driver, locator):
    """Click and wait until the next page has replaced the current one."""
    old_page = driver.find_element(By.TAG_NAME, "html")
    click(driver, locator)
    wait_page_change(driver, old_page)
    wait(driver).until(lambda d: d.execute_script("return document.readyState") == "complete")


def live_click(driver, locator):
    """Click and wait until live.js has replaced the page content without a reload."""
    driver.execute_script(
        "window.__fsLive = false;"
        "document.addEventListener('live:updated', () => { window.__fsLive = true; }, {once: true});")
    click(driver, locator)
    # Strictly true: after a full page load the variable is gone, so a reload fails here.
    wait(driver).until(lambda d: d.execute_script("return window.__fsLive === true"),
                       "The page content was not replaced by live.js")


def type_into(driver, name, value):
    field = wait(driver).until(EC.element_to_be_clickable((By.NAME, name)))
    field.clear()
    field.send_keys(value)


def wait_text(driver, text):
    wait(driver).until(EC.text_to_be_present_in_element((By.TAG_NAME, "body"), text))


def path_of(driver):
    return "/" + driver.current_url.removeprefix(BASE_URL).lstrip("/").split("?")[0].split("#")[0]


def login_at(driver, door, email, password=PASSWORD):
    """Log in through one door: /login, /admin/login or /pos/login."""
    open_page(driver, door)
    type_into(driver, "email", email)
    type_into(driver, "password", password)
    submit(driver, by_testid("login-submit"))


def member_login(driver, email, password=PASSWORD):
    login_at(driver, "/login", email, password)


def login_as(driver, role, email=None):
    login_at(driver, DOORS[role], email or ACCOUNTS[role])
    assert path_of(driver) != DOORS[role], f"{role} login failed: {page_text(driver)[:300]}"
    return driver


def page_text(driver):
    """All text in the page, also text that is hidden (for example a flash that already faded)."""
    return driver.execute_script("return document.body.textContent").replace(chr(160), " ")


def wait_source_text(driver, text):
    """Like wait_text, but also matches text that x-show has hidden."""
    wait(driver).until(lambda d: text in " ".join(page_text(d).split()))


def flash(driver, kind="success"):
    """Text of a flash message: success, error or errors."""
    return find(driver, by_testid(f"flash-{kind}")).get_attribute("textContent").strip()


def confirm(driver):
    """Accept the shared confirm modal and wait for the next page."""
    old_page = driver.find_element(By.TAG_NAME, "html")
    click(driver, by_testid("confirm-accept"))
    wait_page_change(driver, old_page)
    wait(driver).until(lambda d: d.execute_script("return document.readyState") == "complete")


def select_by_text(driver, name, text):
    from selenium.webdriver.support.ui import Select
    Select(wait(driver).until(EC.element_to_be_clickable((By.NAME, name)))).select_by_visible_text(text)


def select_by_value(driver, name, value):
    from selenium.webdriver.support.ui import Select
    Select(wait(driver).until(EC.element_to_be_clickable((By.NAME, name)))).select_by_value(str(value))


def status_of(driver, path):
    """HTTP status for the current browser session (redirects are followed)."""
    return driver.execute_async_script(
        "const done = arguments[arguments.length - 1];"
        "fetch(arguments[0], {credentials: 'same-origin'}).then(r => done(r.status)).catch(e => done(String(e)));",
        BASE_URL + path,
    )


def fetch_headers(driver, path):
    """Status, Content-Type and Content-Disposition of a GET, without saving any file."""
    return driver.execute_async_script(
        "const done = arguments[arguments.length - 1];"
        "fetch(arguments[0], {credentials: 'same-origin'}).then(r => done({status: r.status,"
        " type: r.headers.get('content-type') || '', disposition: r.headers.get('content-disposition') || ''}))"
        ".catch(e => done({status: String(e), type: '', disposition: ''}));",
        BASE_URL + path,
    )


def request_as_browser(driver, method, path, data=None, csrf=True):
    """Send a request with the browser session (cookies), like a form would.

    Returns {status, url, redirected}. With csrf=True the page's token is sent, so it
    must be called on an app page. Redirects are followed.
    """
    return driver.execute_async_script(
        """
        const [url, method, data, csrf, done] = arguments;
        const body = new URLSearchParams(data || {});
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (csrf && token) body.set('_token', token);
        if (!['GET', 'POST'].includes(method)) { body.set('_method', method); }
        const init = {method: method === 'GET' ? 'GET' : 'POST', credentials: 'same-origin',
                      headers: {'Accept': 'text/html'}};
        if (method !== 'GET') init.body = body;
        fetch(url, init)
          .then(r => done({status: r.status, url: r.url, redirected: r.redirected}))
          .catch(e => done({status: String(e), url: '', redirected: false}));
        """,
        BASE_URL + path, method, data, csrf,
    )


def unique(prefix):
    return f"{prefix} {uuid.uuid4().hex[:8]}"


def user_id(email):
    return query("SELECT id FROM users WHERE email = %s", (email,))[0][0]


def create_member(name="Selenium Member", phone="081234567890", address="Jl. Selenium No. 1, Jakarta"):
    """A fresh member account (password "password", copied from the seeded member). Returns the email."""
    email = f"selenium.{uuid.uuid4().hex[:10]}@floristsync.test"
    query(
        "INSERT INTO users (name, email, password, role_id, phone, address, is_active, created_on, modified_on)"
        " SELECT %s, %s, u.password, u.role_id, %s, %s, true, now(), now() FROM users u WHERE u.email = %s",
        (name, email, phone, address, ACCOUNTS["member"]))
    return email


def create_staff(role):
    """A second account with the given role (copies password and role from the seeded account)."""
    email = f"selenium.{role}.{uuid.uuid4().hex[:8]}@floristsync.test"
    query("INSERT INTO users (name, email, password, role_id, is_active, created_on, modified_on)"
          " SELECT %s, %s, password, role_id, true, now(), now() FROM users WHERE email = %s",
          (f"Selenium {role}", email, ACCOUNTS[role]))
    return email


def create_pos_sale(cashier_email, product="Single Red Rose"):
    """A completed cash sale of one item without a shift, owned by the given cashier. Returns the id."""
    pid, price = query("SELECT id, price FROM products WHERE product_name = %s", (product,))[0]
    tx = query("INSERT INTO transactions (cashier_id, transaction_type, status, total, notes, created_on, modified_on)"
               " SELECT id, 'pos', 'completed', %s, 'Selenium fixture', now(), now() FROM users WHERE email = %s"
               " RETURNING id", (price, cashier_email))[0][0]
    query("UPDATE transactions SET order_number = %s WHERE id = %s", (f"POS-{tx:06d}", tx))
    query("INSERT INTO transaction_details (transaction_id, product_id, qty, unit_price, subtotal, created_on)"
          " VALUES (%s, %s, 1, %s, %s, now())", (tx, pid, price, price))
    query("INSERT INTO stocks (product_id, quantity_change, change_type, notes, date, created_on)"
          " VALUES (%s, -1, 'out', 'Selenium fixture', now(), now())", (pid,))
    query("INSERT INTO payments (transaction_id, payment_method, payment_status, amount, payment_date, created_on)"
          " VALUES (%s, 'cash', 'settlement', %s, now(), now())", (tx, price))
    return tx


def open_shift(driver, opening_cash=200000):
    """Open a shift on the POS page. The cashier must be logged in and have no open shift."""
    open_page(driver, "/pos")
    type_into(driver, "opening_cash", str(opening_cash))
    submit(driver, by_testid("shift-open"))
    find(driver, by_testid("pos-search"))


def close_shift(driver, counted):
    open_page(driver, "/pos/history")
    click(driver, by_testid("shift-close-open"))
    type_into(driver, "closing_cash_counted", str(counted))
    submit(driver, by_testid("shift-close-submit"))


def add_to_pos_cart(driver, name):
    open_page(driver, "/pos")
    search = find(driver, by_testid("pos-search"))
    wait(driver).until(lambda d: any(name in e.get_attribute("textContent")
                                     for e in d.find_elements(*by_testid("pos-product"))))
    search.send_keys(name)
    card = (By.XPATH, f'//*[@data-testid="pos-product"][.//*[normalize-space()="{name}"]]')
    click(driver, card)


def pay_cash(driver, amount):
    paid = find(driver, by_testid("pos-paid"))
    paid.clear()
    paid.send_keys(str(amount))
    click(driver, by_testid("pos-pay"))
    success = find(driver, by_testid("pos-success"))
    wait(driver).until(lambda _: success.is_displayed())
    text = find(driver, by_testid("pos-success-order")).get_attribute("textContent")
    return int(text.strip().removeprefix("Order #"))


def sell(driver, name, amount=100000):
    """Sell one unit of a product for cash. Returns (transaction id, order number)."""
    add_to_pos_cart(driver, name)
    tx_id = pay_cash(driver, amount)
    return tx_id, query("SELECT order_number FROM transactions WHERE id = %s", (tx_id,))[0][0]


def create_product(name=None, category="Flower Box", price=150000, stock=10):
    """A fresh product with its own stock movement. Returns (id, name)."""
    name = name or unique("Selenium Bloom")
    pid = query(
        "INSERT INTO products (category_id, product_name, description, price, status, is_active, weight_gram,"
        " created_on, modified_on) SELECT id, %s, 'Selenium fixture', %s, 'available', true, 1000, now(), now()"
        " FROM categories WHERE category_name = %s RETURNING id", (name, price, category))[0][0]
    if stock:
        query("INSERT INTO stocks (product_id, quantity_change, change_type, notes, date, created_on)"
              " VALUES (%s, %s, 'in', 'Selenium fixture', now(), now())", (pid, stock))
    return pid, name


def clear_cart(email):
    query("DELETE FROM cart_items WHERE user_id = %s", (user_id(email),))


def product_id(name):
    return query("SELECT id FROM products WHERE product_name = %s", (name,))[0][0]


def stock_of(product):
    """Current stock (view_stock sums every movement)."""
    pid = product if isinstance(product, int) else product_id(product)
    rows = query("SELECT stock FROM view_stock WHERE product_id = %s", (pid,))
    return int(rows[0][0]) if rows else 0


def create_online_order(email, status="processing", delivery=False, product="Single Red Rose", qty=1):
    """Insert an online order the way DemoDataSeeder does, so a test owns its own order.

    Returns (id, order_number).
    """
    pid, price = query("SELECT id, price FROM products WHERE product_name = %s", (product,))[0]
    shipping = 25000 if delivery else 0
    total = price * qty + shipping
    paid = status not in ("pending_payment", "cancelled")
    uid = user_id(email)
    tx_id = query(
        "INSERT INTO transactions (user_id, transaction_type, status, shipping_address, courier, shipping_service,"
        " shipping_cost, total, notes, created_on, modified_on) VALUES (%s, 'online', %s, %s, %s, %s, %s, %s,"
        " 'Selenium fixture', now(), now()) RETURNING id",
        (uid, status, "Selenium Receiver (081200000000)\nJl. Test No. 1" if delivery else None,
         "jne" if delivery else None, "REG" if delivery else None, shipping, total))[0][0]
    number = f"FS-SEL-{tx_id:06d}"
    query("UPDATE transactions SET order_number = %s WHERE id = %s", (number, tx_id))
    query("INSERT INTO transaction_details (transaction_id, product_id, qty, unit_price, subtotal, created_on)"
          " VALUES (%s, %s, %s, %s, %s, now())", (tx_id, pid, qty, price, price * qty))
    if status != "cancelled":
        query("INSERT INTO stocks (product_id, quantity_change, change_type, notes, date, created_on)"
              " VALUES (%s, %s, 'out', 'Selenium fixture', now(), now())", (pid, -qty))
    query("INSERT INTO payments (transaction_id, midtrans_order_id, payment_method, payment_status, amount,"
          " payment_date, created_on) VALUES (%s, %s, 'qris', %s, %s, %s, now())",
          (tx_id, f"FS-SEL-{uuid.uuid4().hex[:12]}", "settlement" if paid else "pending", total,
           datetime.now() if paid else None))
    return tx_id, number


def log_offset():
    return LOG_FILE.stat().st_size if LOG_FILE.exists() else 0


def log_since(offset):
    if not LOG_FILE.exists():
        return ""
    with open(LOG_FILE, "rb") as handle:
        handle.seek(offset)
        return handle.read().decode("utf-8", "replace")
