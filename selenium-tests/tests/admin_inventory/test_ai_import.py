"""admin_inventory: import products from CSV (runs synchronously: QUEUE_CONNECTION=sync)."""
import uuid

import pytest

from helpers import by_testid, find, open_page, path_of, stock_of, submit, wait_source_text
from server import query


def counts(driver):
    return {key: int(find(driver, by_testid(f"import-{key}")).get_attribute("textContent").strip())
            for key in ("rows-read", "created", "updated", "unchanged")}


def upload(driver, path):
    open_page(driver, "/admin/products/import")
    find(driver, ("name", "file")).send_keys(str(path))
    submit(driver, by_testid("import-submit"))
    assert path_of(driver).startswith("/admin/products/import/")


@pytest.mark.tc("AT-AI-030")
def test_import_creates_valid_rows_and_lists_bad_ones(as_role, tmp_path):
    good = f"Selenium Import {uuid.uuid4().hex[:8]}"
    csv = tmp_path / "products.csv"
    csv.write_text("product_name,category,price,stock\n"
                   f"{good},Flower Box,99000,5\n"
                   "Selenium Bad Row,No Such Category,1000,1\n", encoding="utf-8")
    driver = as_role("admin_inventory")
    upload(driver, csv)
    assert counts(driver) == {"rows-read": 2, "created": 1, "updated": 0, "unchanged": 0}
    failed = driver.find_elements(*by_testid("import-failed-row"))
    assert len(failed) == 1
    assert 'Category "No Such Category" does not exist or is not active.' in failed[0].text
    [(pid, price)] = query("SELECT id, price FROM products WHERE product_name = %s", (good,))
    assert (price, stock_of(pid)) == (99000, 5)


@pytest.mark.tc("AT-AI-031")
def test_importing_the_same_file_twice_makes_no_duplicate(as_role, tmp_path):
    name = f"Selenium Twice {uuid.uuid4().hex[:8]}"
    csv = tmp_path / "products.csv"
    csv.write_text(f"product_name,category,price,stock\n{name},Gift Hampers,120000,3\n", encoding="utf-8")
    driver = as_role("admin_inventory")
    upload(driver, csv)
    assert counts(driver)["created"] == 1
    upload(driver, csv)
    assert counts(driver) == {"rows-read": 1, "created": 0, "updated": 0, "unchanged": 1}
    [(pid,)] = query("SELECT id FROM products WHERE product_name = %s", (name,))
    assert stock_of(pid) == 3  # stock is only added when a product is created


@pytest.mark.tc("AT-AI-032")
def test_import_without_required_columns_is_refused(as_role, tmp_path):
    csv = tmp_path / "products.csv"
    csv.write_text("name,price\nSomething,1000\n", encoding="utf-8")
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/products/import")
    find(driver, ("name", "file")).send_keys(str(csv))
    submit(driver, by_testid("import-submit"))
    wait_source_text(driver, "Missing required column(s)")


@pytest.mark.tc("AT-AI-033")
def test_import_page_opens_from_the_product_list(as_role):
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/products")
    submit(driver, by_testid("product-import-open"))
    assert path_of(driver) == "/admin/products/import"
    find(driver, by_testid("import-submit"))
