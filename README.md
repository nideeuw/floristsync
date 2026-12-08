<h1 align="center">FloristSync</h1>

<p align="center">Online store, back office and point of sale for one florist shop.</p>

<p align="center">
  <img alt="PHP 8.3" src="https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white">
  <img alt="Laravel 13" src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white">
  <img alt="PostgreSQL" src="https://img.shields.io/badge/PostgreSQL-database-4169E1?logo=postgresql&logoColor=white">
  <img alt="Tailwind CSS" src="https://img.shields.io/badge/Tailwind_CSS-UI-06B6D4?logo=tailwindcss&logoColor=white">
  <img alt="Alpine.js" src="https://img.shields.io/badge/Alpine.js-3-8BC0D0?logo=alpinedotjs&logoColor=white">
  <img alt="Midtrans Sandbox" src="https://img.shields.io/badge/Midtrans-Sandbox-7E8C69">
</p>

<p align="center">
  <a href="#features">Features</a> |
  <a href="#roles-and-login">Roles</a> |
  <a href="#quick-start">Quick start</a> |
  <a href="#tests">Tests</a> |
  <a href="#selenium-tests">Selenium</a> |
  <a href="#deploy">Deploy</a> |
  <a href="#api-quick-start">API</a> |
  <a href="#more-docs">Docs</a>
</p>

---

## Features

| Area | For | What you can do |
|---|---|---|
| Online store | Guests and members | Browse the catalog, fill the cart, checkout with Pickup or Delivery, pay online with Midtrans Snap, get the shipping cost from RajaOngkir, track orders, print the invoice, request a cancellation, read notifications |
| Back office | admin_order, admin_inventory, owner | Handle online orders (status and tracking number), review cancellations with refund through the Midtrans API, manage products and stock (import, restock, adjustment, history, low stock alerts), export reports to PDF and Excel, manage staff, audit log and settings |
| POS | cashier | Sell with Cash or QRIS, print receipts, see the shift summary, cancel a sale and return the stock |
| API | Other clients | Public product list and a bearer token API under /api/v1 |

Built with PHP 8.3, Laravel 13, PostgreSQL, Blade, Tailwind CSS, Alpine.js, Chart.js, Leaflet, Vite, Laravel Sanctum, dompdf and Laravel Excel. It is one Laravel monolith with a service layer (app/Services), single tenant, web only.

## Roles and login

There are three login doors. After the Quick start below, every demo account works with the password: password (demo data only, never use it on a real deployment).

| Role | Login URL | Demo account | Main work |
|---|---|---|---|
| Guest | none | none | Browse home, catalog and product pages, fill the cart. Checkout sends to /login |
| member | /login | member@floristsync.test | Checkout and pay, track orders, invoice, cancellation requests, notifications, profile |
| admin_order | /admin/login | admin.order@floristsync.test | Online orders, cancellation requests, order notifications |
| admin_inventory | /admin/login | admin.inventory@floristsync.test | Products, stock, restock, adjustments, stock history, low stock alerts |
| owner | /admin/login | owner@floristsync.test | Dashboard and reports with PDF and Excel export |
| cashier | /pos/login | cashier@floristsync.test | POS sales, receipts, shift summary, sale cancellation |

Access is checked twice: the role middleware guards each area, and menu.perm guards each feature using the menus and menu_permissions tables. Actions that need approval use the approve flag, never a fixed role.

## Quick start

You need PHP 8.3 or newer (with pdo_pgsql, zip, gd and bcmath), Composer 2, Node 20 or newer and PostgreSQL.

### 1. Install

    composer install
    npm install
    copy .env.example .env
    php artisan key:generate

On Linux or macOS use cp instead of copy.

### 2. Configure .env

Create an empty PostgreSQL database named floristsync, then set these lines in .env. The defaults in .env.example may still say MySQL, so change the database lines.

    # Database
    DB_CONNECTION=pgsql
    DB_HOST=127.0.0.1
    DB_PORT=5432
    DB_DATABASE=floristsync
    DB_USERNAME=postgres
    DB_PASSWORD=your-password

    # Midtrans Sandbox (from the Midtrans Sandbox dashboard)
    MIDTRANS_SERVER_KEY=
    MIDTRANS_CLIENT_KEY=
    MIDTRANS_IS_PRODUCTION=false

    # RajaOngkir (from the Komerce dashboard, only needed for Delivery orders)
    RAJAONGKIR_API_KEY=
    RAJAONGKIR_ORIGIN_ID=

Other optional settings: LOW_STOCK_THRESHOLD (default 5), DEFAULT_ITEM_WEIGHT_GRAM and WHATSAPP_NUMBER.

### 3. Create the tables and load the data

    php artisan migrate
    php artisan db:seed --class=RolesMenusSeeder
    php artisan db:seed --class=DemoDataSeeder
    php artisan storage:link

<details>
<summary>Seeder notes</summary>

- RolesMenusSeeder is required. It seeds the roles, menus and menu permissions that the access control reads.
- DemoDataSeeder is optional. It adds demo members and six demo orders, one for each status.
- Do not run a plain php artisan db:seed twice, because DummyDataSeeder creates categories with create. DemoDataSeeder alone is safe to run twice.
- php artisan migrate:fresh --seed also works, but it adds 60 random orders from DummyOrdersSeeder.

</details>

### 4. Run

Use two terminals, then open http://localhost:8000.

    php artisan serve
    npm run dev

## Tests

    composer test

This clears the config cache and runs the suite on in-memory SQLite (phpunit.xml), so it never touches your PostgreSQL data. Run one test class with:

    php artisan test --filter=PaymentReversalRefundTest

Two tests in EmailVerificationTest are skipped on purpose because the app does not use email verification. Manual test steps for every role are in docs/qa-plan.md.

## Selenium tests

<!-- Filled by M3-10. -->

## Deploy

The app ships as a Docker image. The Dockerfile has two stages: Node 20 builds the Vite assets, then php:8.3-apache serves the app with OPcache, gzip and long cache headers for /build. Apache listens on the PORT variable and falls back to 10000 (the port Render uses).

    docker build -t floristsync .

<details>
<summary>Environment variables to set on the host</summary>

Set these on Render, or with docker run -e:

    APP_ENV=production
    APP_DEBUG=false
    APP_KEY=base64:...
    APP_URL=https://your-app.onrender.com
    DB_CONNECTION=pgsql
    DB_HOST=...
    DB_PORT=5432
    DB_DATABASE=...
    DB_USERNAME=...
    DB_PASSWORD=...
    MIDTRANS_SERVER_KEY=...
    MIDTRANS_CLIENT_KEY=...
    MIDTRANS_IS_PRODUCTION=false
    RAJAONGKIR_API_KEY=...
    RAJAONGKIR_ORIGIN_ID=...

Generate APP_KEY with php artisan key:generate --show. Inside the container 127.0.0.1 is the container itself, so DB_HOST must be the real database host. In the Midtrans Sandbox dashboard set the notification URL to your APP_URL followed by /api/midtrans/notification.

</details>

**What the container does on start**

1. Caches config and routes.
2. Runs php artisan migrate --force.
3. Starts the scheduler in the background.
4. Starts Apache.

Seeders do not run automatically. On a new database run RolesMenusSeeder once, and DemoDataSeeder only if you want demo data, from a shell on the instance or from your machine with the deployed DB_* values.

**Scheduler.** routes/console.php schedules queue:work --stop-when-empty --max-time=55 every minute. The container runs php artisan schedule:work in a loop as www-data (restarted after 5 seconds if it exits), so no separate cron or worker service is needed. With the defaults in .env.example the queue, sessions and cache use the database, so the migrations must have run.

> [!WARNING]
> Render free tier: a free web service sleeps when it has no traffic. The scheduler runs inside the same container, so it stops while the service sleeps and queued jobs wait until the next request wakes it. Open the app before a demo or a test run. See docs/schedule-and-risks.md.

## API quick start

All API routes are under /api. List them with:

    php artisan route:list --path=api

**Public, no token**

    curl http://localhost:8000/api/products
    curl http://localhost:8000/api/products/1

**Token API (v1).** Log in with a demo account, copy the token from the response and send it as a bearer token. In PowerShell type curl.exe, because curl is an alias of Invoke-WebRequest.

    curl -X POST http://localhost:8000/api/v1/login -H "Accept: application/json" -H "Content-Type: application/json" -d "{\"email\":\"member@floristsync.test\",\"password\":\"password\"}"
    curl http://localhost:8000/api/v1/me -H "Accept: application/json" -H "Authorization: Bearer YOUR_TOKEN"

<details>
<summary>All v1 endpoints</summary>

| Method and path | Token ability | Result |
|---|---|---|
| POST /api/v1/login | none | Returns a token. Rate limited |
| POST /api/v1/logout | any valid token | Ends the token |
| GET /api/v1/me | any valid token | Current user |
| GET /api/v1/products, /api/v1/products/{id} | catalog:read | Product list and detail |
| GET /api/v1/notifications | notifications:read | Your notifications |
| PATCH /api/v1/notifications/{id}/read | notifications:write | Mark one as read |
| GET /api/v1/my/orders, /api/v1/my/orders/{id} | orders:read-own | Your own orders (member) |
| GET /api/v1/orders, /api/v1/orders/{id} | orders:read | All online orders (admin_order, owner) |
| GET /api/v1/dashboard/summary | reports:read | Dashboard summary |

A request without the needed ability is refused. The other /api routes are internal: they use the web session and CSRF and serve the web pages. The Midtrans webhook is POST /api/midtrans/notification.

</details>

## More docs

| Doc | What it holds |
|---|---|
| docs/qa-plan.md | Demo QA plan for every role |
| docs/lighthouse.md | Lighthouse results and how to measure them |
| docs/schedule-and-risks.md | Schedule, risks and decisions |
