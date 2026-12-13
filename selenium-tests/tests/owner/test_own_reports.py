"""owner: reports per tab, exports, bad date range."""
import pytest
from selenium.common.exceptions import NoSuchElementException, StaleElementReferenceException
from selenium.webdriver.common.by import By

from helpers import by_testid, fetch_headers, find, live_click, open_page, wait

TABS = ["sales", "products", "stock", "waste", "cancellations", "shifts"]


@pytest.mark.tc("AT-OWN-010")
def test_sales_report_shows_demo_sales(as_role):
    driver = as_role("owner")
    open_page(driver, "/admin/reports")
    assert find(driver, by_testid("report-tab-sales")).get_attribute("aria-current") == "page"
    # DemoDataSeeder has paid orders in the last 30 days.
    assert driver.find_elements(*by_testid("report-row"))


@pytest.mark.tc("AT-OWN-011")
def test_every_report_tab_opens(as_role):
    driver = as_role("owner")
    open_page(driver, "/admin/reports")
    for tab in TABS:
        live_click(driver, by_testid(f"report-tab-{tab}"))
        assert find(driver, by_testid(f"report-tab-{tab}")).get_attribute("aria-current") == "page"
        assert f"tab={tab}" in driver.current_url


@pytest.mark.parametrize("path,content_type,extension", [
    pytest.param("/admin/reports/export/pdf", "application/pdf", ".pdf",
                 marks=pytest.mark.tc("AT-OWN-012"), id="AT-OWN-012-pdf"),
    pytest.param("/admin/reports/export/excel",
                 "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", ".xlsx",
                 marks=pytest.mark.tc("AT-OWN-013"), id="AT-OWN-013-excel"),
    pytest.param("/admin/reports/export/csv", "text/csv", ".csv",
                 marks=pytest.mark.tc("AT-OWN-014"), id="AT-OWN-014-csv"),
])
def test_report_export(as_role, path, content_type, extension):
    """Checks the response only; no file is saved."""
    driver = as_role("owner")
    open_page(driver, "/admin/reports")
    result = fetch_headers(driver, path)
    assert result["status"] == 200
    assert result["type"].startswith(content_type)
    assert "attachment" in result["disposition"] and extension in result["disposition"]


@pytest.mark.tc("AT-OWN-015")
def test_report_with_end_before_start_is_rejected(as_role):
    driver = as_role("owner")
    open_page(driver, "/admin/reports")
    driver.execute_script(
        "document.querySelector('input[name=from]').value = '2026-12-01';"
        "document.querySelector('input[name=to]').value = '2026-11-01';")
    live_click(driver, by_testid("report-apply"))
    assert "must be a date after or equal to" in find(driver, by_testid("report-error")).text


@pytest.mark.tc("AT-OWN-016")
def test_report_filter_updates_without_reload_and_back_works(as_role):
    driver = as_role("owner")
    open_page(driver, "/admin/reports")
    first_url = driver.current_url
    driver.execute_script(
        "window.__samePage = true;"
        "document.querySelector('input[name=from]').value = '2026-01-01';"
        "document.querySelector('input[name=to]').value = '2026-01-02';")
    live_click(driver, by_testid("report-apply"))
    assert "from=2026-01-01" in driver.current_url and "to=2026-01-02" in driver.current_url
    assert find(driver, (By.NAME, "from")).get_attribute("value") == "2026-01-01"
    driver.back()

    def restored_previous_filter(d):
        try:
            return (
                d.current_url == first_url
                and d.find_element(By.NAME, "from").get_attribute("value") != "2026-01-01"
            )
        except (NoSuchElementException, StaleElementReferenceException):
            return False

    wait(driver).until(restored_previous_filter)
    assert driver.current_url == first_url
    assert driver.execute_script("return window.__samePage === true")
