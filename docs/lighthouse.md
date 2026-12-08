# Lighthouse results

Pages: home, catalog, product detail, login. Mobile emulation (Lighthouse default), median of 3 runs.
Both passes use a production build: `npm run build`, `APP_DEBUG=false`, no `public\hot` file.
All runs are local with php artisan serve. The Apache config in the Docker image adds gzip and long cache headers for /build, and php artisan serve does not, so these numbers are a local baseline and not the numbers of the deployed app.

## How to measure

1. Check the URLs in `lighthouserc.json` against `php artisan route:list --name=home,catalog,products.show,login`. The product detail URL needs a product id that exists in your database.
2. Set `APP_DEBUG=false` in `.env`, then run `php artisan config:clear`.
3. Run `npm run build`. Delete `public\hot` if it exists.
4. Run `php artisan serve` in one terminal.
5. In a second terminal run `npx --yes @lhci/cli autorun --config=lighthouserc.json`.
6. BEFORE: do steps 2 to 5 on the commit before this change. This Before already includes M3-0. AFTER: repeat on this change. Fill in the tables below.

## Before (already includes M3-0)

Measured on the commit before this change. M3-0 is already part of these numbers, so they are not the numbers from before M3-0.

| Page | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Home | 55 | 96 | 75 | 100 | 9.67 s | 0.034 | 38 ms |
| Catalog | 56 | 92 | 75 | 100 | 9.54 s | 0.020 | 21 ms |
| Product detail | 56 | 91 | 75 | 100 | 8.23 s | 0.000 | 20 ms |
| Login | 64 | 95 | 75 | 92 | 6.20 s | 0.000 | 0 ms |

## After

| Page | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Home | 56 | 96 | 75 | 100 | 9.55 s | 0.026 | 28 ms |
| Catalog | 58 | 92 | 75 | 100 | 9.30 s | 0.000 | 0 ms |
| Product detail | 59 | 91 | 75 | 100 | 7.69 s | 0.000 | 2 ms |
| Login | 65 | 95 | 75 | 92 | 5.74 s | 0.000 | 0 ms |

## After Selenium (M3-10)

Filled by M3-10. Same pages and metrics as above.

| Page | Performance | Accessibility | Best Practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Home | | | | | | | |
| Catalog | | | | | | | |
| Product detail | | | | | | | |
| Login | | | | | | | |
