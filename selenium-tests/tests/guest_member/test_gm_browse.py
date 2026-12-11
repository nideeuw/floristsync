"""Guest browsing: home, catalog search, product detail."""
import pytest
from selenium.webdriver.common.by import By

from helpers import by_testid, click, find, live_click, open_page, path_of, type_into, wait, wait_text


def names(driver):
    # textContent: cards that have not been revealed by scrolling still count
    return [e.get_attribute("textContent").strip() for e in driver.find_elements(*by_testid("product-name"))]


@pytest.mark.tc("AT-GM-001")
def test_home_loads_and_links_to_catalog(driver):
    open_page(driver, "/")
    find(driver, (By.CSS_SELECTOR, 'a[href$="/catalog"]'))
    assert path_of(driver) == "/"


@pytest.mark.tc("AT-GM-002")
def test_catalog_search_finds_product(driver):
    open_page(driver, "/catalog")
    type_into(driver, "q", "peony")
    live_click(driver, by_testid("catalog-apply"))
    assert names(driver) == ["Peony Dream Flower Box"]


@pytest.mark.tc("AT-GM-003")
def test_catalog_search_without_result(driver):
    open_page(driver, "/catalog")
    type_into(driver, "q", "zzzz-no-such-flower")
    live_click(driver, by_testid("catalog-apply"))
    wait_text(driver, "No flowers found")
    assert names(driver) == []


@pytest.mark.tc("AT-GM-004")
def test_product_detail(driver):
    open_page(driver, "/catalog?q=peony")
    click(driver, by_testid("product-name"))
    title = wait(driver).until(lambda d: d.find_element(*by_testid("product-title")))
    assert title.get_attribute("textContent").strip() == "Peony Dream Flower Box"
    find(driver, by_testid("add-to-cart"))
