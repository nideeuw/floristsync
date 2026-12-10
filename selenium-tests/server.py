"""Test environment: test-database guard, fresh database, php artisan serve."""
import json
import os
import re
import socket
import subprocess
import uuid
from pathlib import Path
from urllib.parse import quote, urlsplit
from urllib.request import urlopen

import psycopg
from dotenv import dotenv_values, load_dotenv
from selenium.webdriver.support.ui import WebDriverWait

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent
load_dotenv(HERE / ".env")

PORT = int(os.getenv("SELENIUM_PORT", "8001"))
BASE_URL = f"http://127.0.0.1:{PORT}"
# Fake RajaOngkir and Nominatim (fake_services.py). The host is fixed: never a real service.
FAKE_PORT = int(os.getenv("SELENIUM_FAKE_PORT", "8002"))
FAKE_URL = f"http://127.0.0.1:{FAKE_PORT}"
RAJAONGKIR_FAKE = FAKE_URL + "/rajaongkir"
NOMINATIM_FAKE = FAKE_URL + "/nominatim"
LOG_FILE = ROOT / "storage" / "logs" / "laravel.log"
LOCAL_HOSTS = {"127.0.0.1", "localhost"}

DB = {
    "host": os.getenv("SELENIUM_DB_HOST", "127.0.0.1"),
    "port": os.getenv("SELENIUM_DB_PORT", "5432"),
    "dbname": os.getenv("SELENIUM_DB_DATABASE", "floristsync_selenium"),
    "user": os.getenv("SELENIUM_DB_USERNAME", "postgres"),
    "password": os.getenv("SELENIUM_DB_PASSWORD", ""),
}


TEST_REF = os.getenv("SELENIUM_SUPABASE_TEST_REF", "").strip()


def supabase_ref(host, user):
    """Project ref from a Supabase direct host or pooler user, else None."""
    host, user = (host or "").lower(), (user or "").lower()
    direct = re.fullmatch(r"db\.([a-z0-9]+)\.supabase\.co", host)
    if direct:
        return direct.group(1)
    if host.endswith(".pooler.supabase.com") and user.startswith("postgres."):
        return user.split(".", 1)[1]
    return None


def app_ref():
    """Project ref used by the application's own .env, so it can be refused."""
    values = dotenv_values(ROOT / ".env")
    url = urlsplit(values.get("DB_URL") or "")
    return (supabase_ref(url.hostname, url.username)
            or supabase_ref(values.get("DB_HOST"), values.get("DB_USERNAME")))


def check_target():
    """Allowed: a local *_selenium database, or the one declared Supabase TEST project."""
    if DB["host"] in LOCAL_HOSTS:
        if not DB["dbname"].endswith("_selenium"):
            raise RuntimeError("Refusing to run: the local database name must end with _selenium.")
        return
    ref = supabase_ref(DB["host"], DB["user"])
    if not TEST_REF or ref != TEST_REF.lower():
        raise RuntimeError("Refusing to run: set SELENIUM_SUPABASE_TEST_REF to the ref of your TEST project.")
    if ref == app_ref():
        raise RuntimeError("Refusing to run: this is the project in the application .env.")


def claim_database():
    """A remote database must be empty on first use. The marker schema survives migrate:fresh."""
    if DB["host"] in LOCAL_HOSTS:
        return
    marked = query("SELECT count(*) FROM pg_namespace WHERE nspname = 'selenium_guard'")[0][0]
    if marked:
        return
    tables = query("SELECT count(*) FROM pg_tables WHERE schemaname = 'public'")[0][0]
    if tables:
        raise RuntimeError("Refusing to run: this database already has tables. Use a NEW empty test project.")
    query("CREATE SCHEMA selenium_guard")


def app_env():
    """Real environment variables win over the project .env file."""
    env = os.environ.copy()
    env.update({
        "APP_ENV": "local",
        "APP_URL": BASE_URL,
        "DB_CONNECTION": "pgsql",
        "DB_URL": "",
        "DB_HOST": DB["host"],
        "DB_PORT": DB["port"],
        "DB_DATABASE": DB["dbname"],
        "DB_USERNAME": DB["user"],
        "DB_PASSWORD": DB["password"],
        "SESSION_DRIVER": "database",
        "SESSION_SECURE_COOKIE": "false",
        "CACHE_STORE": "database",
        "QUEUE_CONNECTION": "sync",
        "FILESYSTEM_DISK": "public",
        "MAIL_MAILER": "log",
        "LOG_CHANNEL": "single",
        "LOG_LEVEL": "debug",
        "MIDTRANS_IS_PRODUCTION": "false",
        "MIDTRANS_SERVER_KEY": os.getenv("MIDTRANS_SERVER_KEY", ""),
        "MIDTRANS_CLIENT_KEY": os.getenv("MIDTRANS_CLIENT_KEY", ""),
        # Local fakes only (fake_services.py): no test may reach the real services.
        "RAJAONGKIR_BASE_URL": RAJAONGKIR_FAKE,
        "RAJAONGKIR_API_KEY": "fake-key",
        "RAJAONGKIR_ORIGIN_ID": "17473",
        "NOMINATIM_BASE_URL": NOMINATIM_FAKE,
        "NOMINATIM_USER_AGENT": "FloristSync-Selenium/1.0",
    })
    return env


def run(*args):
    result = subprocess.run(args, cwd=ROOT, env=app_env(), capture_output=True, text=True,
                            encoding="utf-8", errors="replace")
    if result.returncode != 0:
        raise RuntimeError(f"{' '.join(args[:4])} failed:\n{result.stdout}\n{result.stderr}")
    return result.stdout


def guard():
    """Stop before anything destructive unless Laravel really points to the test database."""
    check_target()
    if (ROOT / "bootstrap" / "cache" / "config.php").exists():
        raise RuntimeError("Config is cached. Run: php artisan config:clear")
    code = (
        "require 'vendor/autoload.php';"
        "$app = require 'bootstrap/app.php';"
        "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"
        "$name = config('database.default');"
        "$c = config('database.connections.'.$name);"
        "echo json_encode(['driver' => $c['driver'] ?? null, 'host' => $c['host'] ?? null,"
        "'database' => $c['database'] ?? null, 'url' => $c['url'] ?? null,"
        "'split' => isset($c['read']) || isset($c['write']), 'mail' => config('mail.default'),"
        "'rajaongkir' => config('services.rajaongkir.base_url'), 'nominatim' => config('services.nominatim.base_url')]);"
    )
    effective = json.loads(run("php", "-r", code).strip().splitlines()[-1])
    safe = (
        effective["driver"] == "pgsql"
        and effective["host"] == DB["host"]
        and effective["database"] == DB["dbname"]
        and not effective["url"]
        and not effective["split"]
        and effective["mail"] == "log"
        and effective["rajaongkir"] == RAJAONGKIR_FAKE
        and effective["nominatim"] == NOMINATIM_FAKE
    )
    if not safe:
        # Never print the URL: it can hold a password.
        effective["url"] = "set" if effective["url"] else None
        raise RuntimeError(f"Refusing to run, Laravel config is not the test setup: {effective}")
    claim_database()


def prepare_database():
    run("php", "artisan", "migrate:fresh", "--force")
    run("php", "artisan", "db:seed", "--class=RolesMenusSeeder", "--force")
    run("php", "artisan", "db:seed", "--class=DemoDataSeeder", "--force")
    if not (ROOT / "public" / "storage").exists():
        run("php", "artisan", "storage:link")


def query(sql, params=()):
    check_target()
    with psycopg.connect(**DB, autocommit=True) as conn:
        cursor = conn.execute(sql, params)
        return cursor.fetchall() if cursor.description else []


def start_server():
    if not (ROOT / "public" / "build" / "manifest.json").exists() and not (ROOT / "public" / "hot").exists():
        raise RuntimeError("Assets are missing. Run: npm run build")
    with socket.socket() as probe:
        if probe.connect_ex(("127.0.0.1", PORT)) == 0:
            raise RuntimeError(f"Port {PORT} is busy. Stop that server or change SELENIUM_PORT.")
    log = open(HERE / "server.log", "w", encoding="utf-8")
    process = subprocess.Popen(
        ["php", "artisan", "serve", "--host=127.0.0.1", f"--port={PORT}", "--no-reload"],
        cwd=ROOT, env=app_env(), stdout=log, stderr=subprocess.STDOUT,
    )

    def is_up(_):
        with urlopen(BASE_URL + "/login", timeout=10) as response:
            return response.status == 200

    try:
        WebDriverWait(None, 60, ignored_exceptions=(OSError,)).until(is_up)
        check_server_database()
    except BaseException:
        stop_server(process)
        raise
    return process


def check_server_database():
    """The web server (not only the CLI) must read the test database."""
    product_id, name = query("SELECT id, product_name FROM products ORDER BY id LIMIT 1")[0]
    marker = "guard" + uuid.uuid4().hex[:10]
    query("UPDATE products SET product_name = %s WHERE id = %s", (marker, product_id))
    try:
        with urlopen(f"{BASE_URL}/catalog?q={quote(marker)}", timeout=30) as response:
            html = response.read().decode("utf-8", "replace")
        if f"/products/{product_id}" not in html:
            raise RuntimeError("The web server is not using the test database.")
    finally:
        query("UPDATE products SET product_name = %s WHERE id = %s", (name, product_id))


def stop_server(process):
    if os.name == "nt":
        subprocess.run(["taskkill", "/T", "/F", "/PID", str(process.pid)], capture_output=True)
    else:
        process.terminate()
    process.wait(timeout=15)
