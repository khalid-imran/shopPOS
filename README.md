# ShopKeeper POS — v1

Multi-tenant SaaS point of sale for small shops, delivered as an installable, offline-capable PWA.
Laravel 12 API + Vue 3 SPA (Pinia, vue-router, vue-i18n, Tailwind 4, Chart.js).

Modules: **Login · Dashboard · Inventory · POS (with Returns) · Settings**, plus an operator **Admin panel**
and a public **landing page**.

| URL | What |
|---|---|
| `/` | Landing page: features, pricing, live demo, install button, enquiry / book-a-demo form |
| `/shop` | The shop owner app (Vue PWA). Old links such as `/pos` redirect to `/shop/pos`. |
| `/admin` | Operator panel: shops, enquiries, KPIs |

## Quick start (Laragon / local)

```bash
composer install
npm install
cp .env.example .env          # set DB_*, ADMIN_PASSWORD, DEMO_OWNER_PASSWORD
php artisan key:generate
php artisan migrate --seed    # creates the operator admin + demo shop "Rahim General Store"
php artisan storage:link
npm run build                 # or `npm run dev` while developing
```

Open `http://shoppos.test` (Laragon auto virtual host) — or `php artisan serve`.

All seeded logins use the password **`12345678`** (override with `ADMIN_PASSWORD` / `DEMO_OWNER_PASSWORD`).

| Who | Where | Login |
|---|---|---|
| Operator (SaaS admin) | `/admin` | `admin@shopkeeper.test` |
| Rahim General Store (grocery demo, **public demo**) | `/shop` | `grocery@demo.test` or `01711000001` |
| Nabila Beauty Corner (cosmetics demo) | `/shop` | `cosmetics@demo.test` or `01711000002` |
| Jashore Variety Store (general store demo) | `/shop` | `general@demo.test` or `01711000003` |

There is no public sign-up. The operator creates each shop and its owner login in `/admin`, and the owner
then signs in at `/shop/login` with that mobile number or email.

## Landing page, enquiries and the public demo

- **Pricing** comes from `config/shopkeeper.php`: `PRICE_INSTALL_FEE` (default ৳5,000 one-time) and
  `PRICE_MONTHLY_FEE` (default ৳1,000/month). Contact details: `CONTACT_PHONE`, `CONTACT_EMAIL`, `CONTACT_WHATSAPP`.
- **Enquiries.** The form on `/` saves to the `leads` table. It is throttled per IP (3/min, 20/day) and has a
  honeypot field. New enquiries show in **Admin → Enquiries**, with a badge and a banner on the dashboard.
  There the operator can call, WhatsApp, add notes and set the status.
- **Convert to customer** opens *New shop* pre-filled from the enquiry. Saving it creates the shop and owner
  login and marks the enquiry *Converted*, linked to the shop.
- **Public demo.** The landing page shows the demo login and an *Open the demo shop* button (`POST /demo`,
  one-click sign-in). The demo account is `PUBLIC_DEMO_LOGIN` (default `grocery@demo.test`). Its shop is
  flagged `shops.is_demo`, set by the seeder:
  - Changing the account or password is blocked (403).
  - The app shows a "this is the demo" banner.
  - `php artisan demo:reset` rebuilds it from `PUBLIC_DEMO_SEEDER`. It is scheduled daily at 04:00 Dhaka
    time, so run `php artisan schedule:work` or a cron entry for `schedule:run`.
  - `demo:reset` refuses to delete a shop that isn't flagged as the demo.

## Demo data

Three ready-made catalogues of 100 products each (categories, brands, prices, cost, barcodes, and some
low / out-of-stock items) live in `database/seeders/catalogs/`:

| Catalogue | Contents |
|---|---|
| `grocery` | rice, dal, oil, spices, flour, tea, snacks, drinks, dairy, noodles, sauces |
| `cosmetics` | skin care, hair care, makeup, fragrance, bath & body, men's grooming, oral care, baby care |
| `general` | household cleaning, kitchenware, plastic goods, stationery, electrical, batteries, tissue, toys |

Pick whichever fits the customer you are demoing to:

```bash
php artisan db:seed --class=GroceryDemoSeeder        # one demo shop + owner + 30 days of sales
php artisan db:seed --class=CosmeticsDemoSeeder
php artisan db:seed --class=GeneralStoreDemoSeeder
php artisan demo:catalog 01811223344 cosmetics       # add a catalogue to an existing shop (id, email or mobile)
php artisan demo:catalog 4 all --sales=30            # all 300 products, with sample sales
```

In the admin panel, choose **Demo products** when creating a shop, or use **Load demo products** on a shop's
page. Loading is idempotent: products already in the shop are skipped. `DEMO_SALES_DAYS` (default 30) sets
how much sales history the seeders generate.

> PWA install and the service worker need a secure context: `localhost` works, a `.test` domain over plain
> HTTP does not register the service worker in Chrome. Use Laragon's “SSL → Enable” for `https://shoppos.test`
> (or `php artisan serve` on localhost) to test install / offline. Production must be HTTPS.

## Tests

```bash
php artisan test              # feature + unit tests (uses the MySQL database `shoppos_test`)
node tests/js/calc.test.mjs   # browser cart maths == server cart maths (shared fixture)
node tests/js/escpos.test.mjs # ESC/POS encoder
```

Covered: tenant isolation, atomic sale + stock deduction, idempotent offline sync, invoice numbering,
partial / damaged returns and exact refunds, exchange, dashboard KPIs vs raw data for every filter,
product discounts, admin panel, enquiry → convert → owner login, public demo login, protection and reset.

## Architecture notes

- **Tenancy** — every table has `shop_id`. `App\Models\Concerns\BelongsToShop` adds a global scope and stamps
  new rows; `EnsureShopContext` middleware activates the tenant from the signed-in owner *before* route-model
  binding (see `bootstrap/app.php`), so another shop's record 404s even by id.
- **Money** — integers in paisa everywhere (DB, API, JS). Quantities are `DECIMAL(14,3)` (kg / litre).
- **Cart maths** — `app/Services/CartCalculator.php` and `resources/js/utils/calc.js` are line-by-line mirrors
  using integer arithmetic (line discounts, cart discount allocated by largest remainder, per-line VAT), so an
  offline receipt always matches what the server records.
- **Sale** — `SaleService::complete` runs one transaction: invoice number (row-locked, never reused), lines with
  title/price snapshots, payments, stock movements. Idempotent on `client_uuid`.
- **Returns** — always linked to an invoice; partial and repeated up to the sold quantity; refund = price actually
  paid (after line + cart discounts; last unit absorbs rounding). Resellable → `return` movement (+stock);
  not resellable → `damaged` movement (stock unchanged). Exchange = return + new sale in the same transaction.
  Returns reduce net sales on the day of the return.
- **Dashboard** — `daily_summaries` (maintained on every sale/return) serves unfiltered figures; category / brand /
  payment filters are computed from raw lines so they always reconcile. `php artisan summaries:rebuild` repairs it.
- **Offline** — the service worker (`resources/sw/sw.js`, served at `/sw.js` with the build hash baked in) caches
  the app shell and product photos. Products, recent invoices, held carts and the outbox live in IndexedDB
  (`resources/js/db.js`). Offline sales get a temporary number `OFF-<device>-0001`, are queued and synced on
  reconnect / app open / background sync; the server assigns the final invoice number. Concurrent offline sales
  may drive stock negative — shown under Inventory → Stock issues.
- **Backups** — `php artisan backup:database` (scheduled daily 03:00 Dhaka, keeps 30 days; needs the scheduler:
  `php artisan schedule:work` or a cron entry for `schedule:run`).

## Printing

Two ways, chosen per device in **Settings → Printer**:

- **Browser print dialog**: print-optimised CSS for 58 mm / 80 mm rolls and A4 (`resources/css/app.css`,
  `resources/js/utils/print.js`). Works with any printer the device can reach.
- **Bluetooth thermal printer (direct ESC/POS)**: `resources/js/printing/`. Pair once with Web Bluetooth.
  After that, receipts, return slips and reprints go straight to the printer, with no dialog, and it works offline.
  - *Text* mode sends native ESC/POS text, with the QR code and logo as raster images. It is fast and crisp,
    but English only.
  - *Image* mode renders the on-screen receipt to a 1-bit bitmap (GS v 0), so Bangla and ৳ print correctly.
  - *Automatic* picks text when the slip is plain ASCII and the UI is English, and image otherwise.
  - If the printer can't be reached, the app says so and falls back to the browser dialog.

Bluetooth requirements:
- Chrome or Edge on Android, Windows, macOS or ChromeOS, over HTTPS or localhost. iOS doesn't support it.
- A **BLE** (Bluetooth Low Energy) printer. Classic-Bluetooth-only (SPP) printers can't be used from a browser.
- Common printer GATT services are built in (`KNOWN_SERVICES` in `printing/bluetooth.js`). Any other printer's
  service UUID can be added under Settings → Printer → Advanced. Lower "bytes per write" there if receipts come
  out garbled.

`node tests/js/escpos.test.mjs` checks the encoder: layout, ASCII fallback, raster and QR framing.
