import json
import os
import re
import socket
import time

import pytest
from selenium import webdriver

import fake_services
import server
from helpers import login_as, member_login

RESULTS = server.HERE / "last-run.json"


@pytest.fixture(scope="session", autouse=True)
def fakes():
    """Fake RajaOngkir and Nominatim on 127.0.0.1 (see fake_services.py)."""
    with socket.socket() as probe:
        if probe.connect_ex(("127.0.0.1", server.FAKE_PORT)) == 0:
            raise RuntimeError(f"Port {server.FAKE_PORT} is busy. Stop that program or change SELENIUM_FAKE_PORT.")
    httpd = fake_services.start(server.FAKE_PORT)
    yield fake_services
    httpd.shutdown()


@pytest.fixture(scope="session", autouse=True)
def app_server(fakes):
    server.guard()
    if os.getenv("KEEP_DB") != "1":
        server.prepare_database()
    process = server.start_server()
    yield
    server.stop_server(process)


@pytest.fixture(autouse=True)
def reset_rate_limits(app_server):
    """Login, register and email limits live in the database cache."""
    server.query("DELETE FROM cache")


# ---- results per test case ID, for TEST_CASES.md ----

def pytest_configure(config):
    config.addinivalue_line("markers", "tc(id): stable test case ID, for example AT-OWN-001")
    config._fs_results = []


@pytest.hookimpl(wrapper=True)
def pytest_runtest_makereport(item, call):
    report = yield
    if report.when == "call" and report.failed and "driver" in item.fixturenames:
        folder = server.HERE / "screenshots"
        folder.mkdir(exist_ok=True)
        name = re.sub(r"[^\w-]", "_", item.name)
        item.funcargs["driver"].save_screenshot(str(folder / f"{name}.png"))
    marker = item.get_closest_marker("tc")
    record = report.when == "call" or (report.when == "setup" and (report.skipped or report.failed))
    if marker and record:
        outcome = "xfail" if hasattr(report, "wasxfail") and report.skipped else report.outcome
        if hasattr(report, "wasxfail") and report.passed:
            outcome = "xpass"
        message = ""
        if report.skipped and isinstance(report.longrepr, tuple):
            message = report.longrepr[2]
        elif report.failed:
            message = str(report.longrepr).splitlines()[-1][:300]
        elif hasattr(report, "wasxfail"):
            message = report.wasxfail
        item.config._fs_results.append({
            "id": marker.args[0], "test": item.nodeid, "outcome": outcome,
            "seconds": round(report.duration, 1), "message": message,
        })
    return report


def pytest_sessionfinish(session):
    results = getattr(session.config, "_fs_results", [])
    if results:
        RESULTS.write_text(json.dumps({"finished": time.strftime("%Y-%m-%d %H:%M:%S"), "results": results},
                                      indent=1), encoding="utf-8")


# ---- browser ----

@pytest.fixture
def driver():
    # Default is Chrome. SELENIUM_BROWSER=edge uses Microsoft Edge.
    edge = os.getenv("SELENIUM_BROWSER", "").lower() == "edge"
    options = webdriver.EdgeOptions() if edge else webdriver.ChromeOptions()
    # Optional: another Chromium browser, for example the full path to brave.exe. Empty = Chrome.
    if not edge and os.getenv("SELENIUM_BROWSER_BINARY"):
        options.binary_location = os.getenv("SELENIUM_BROWSER_BINARY")
    if os.getenv("HEADED", "0") != "1":
        options.add_argument("--headless=new")
    options.add_argument("--window-size=1366,900")
    # Same layout on every laptop: no Windows display scaling and no scrollbar that eats page width.
    options.add_argument("--force-device-scale-factor=1")
    options.add_argument("--hide-scrollbars")
    options.add_argument("--force-prefers-reduced-motion")
    # Chrome's own password bubble (save password / "found in a data breach") swallows mouse
    # input after a login, without any element in the DOM. Turn the password manager off.
    options.add_experimental_option("prefs", {
        "credentials_enable_service": False,
        "profile.password_manager_enabled": False,
        "profile.password_manager_leak_detection": False,
    })
    options.add_argument("--disable-features=PasswordLeakDetection")
    browser = webdriver.Edge(options=options) if edge else webdriver.Chrome(options=options)
    browser.set_script_timeout(30)
    yield browser
    browser.quit()


@pytest.fixture
def as_member(driver):
    def login(email="member@floristsync.test"):
        member_login(driver, email)
        return driver

    return login


@pytest.fixture
def as_role(driver):
    """as_role("owner") logs in through that role's own door and returns the driver."""
    def login(role, email=None):
        return login_as(driver, role, email)

    return login
