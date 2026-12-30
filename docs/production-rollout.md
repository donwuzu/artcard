# Production rollout: storefront and order accounting

These changes are designed to deploy without moving or deleting existing portrait, decor, or sample image files. The database migrations add order accounting fields and add international price entries; they do not alter image paths.

## Before deployment

1. Take a database backup and a separate backup of the current public storage directory.
2. Deploy the code to staging first and check the existing image library on all four catalog pages.
3. Review the KES regular and bulk prices on every catalog item. These are the only product prices admins need to maintain; all supported display prices are converted from KES.
4. Confirm the production `public` disk points to the location your web server exposes at `/storage`. Preserve the existing storage link and files.

## Deployment

After the release is in place and the database backup is verified, run:

```sh
php artisan migrate --force
php artisan optimize:clear
php artisan storage:link
```

Run `storage:link` only if the deployment does not already have a valid public storage link. Do not replace an existing link that serves the production image library.

## Currency detection and cache

Currency is inferred from a Cloudflare `CF-IPCountry` header when present. Otherwise the app makes a country-only IP lookup through `ipwho.is`, caches the result for 24 hours using Laravel’s configured cache store, and falls back to KES if lookup is unavailable. Visitors can select another supported currency in the site header.

Enable PHP’s `intl` extension in production so country codes resolve to the local currency across the wider currency list. If `intl` is unavailable, the application uses its regional mapping and defaults unknown countries to USD.

For Redis-backed GeoIP caching, configure the production environment with `CACHE_STORE=redis` and the correct Redis host, port, password, and client. The current `.env.example` uses database caching so a local installation does not require Redis.

The `ipwho.is` free endpoint documents a 1,000 lookup daily limit and no uptime SLA. For traffic above that limit, use trusted Cloudflare country headers or provision a suitable paid/self-hosted geolocation source. IP geolocation can be approximate; the manual selector remains available.

Exchange rates are fetched in one daily, cached KES-base request from ExchangeRate-API. The storefront shows converted prices; order rows keep the KES-to-display-currency rate, source, and rate date used at checkout. The rate provider requires an attribution link, which is displayed in the storefront footer. If rates cannot be fetched, the application uses configured fallback rates for KES, UGX, TZS, RWF, USD, GBP, and EUR; monitor the cached rate source and replace the fallback values in `app/Support/ExchangeRateService.php` if needed.

## Order accounting

New checkouts save item names, product IDs, quantities, KES base prices, converted unit prices, line totals, exchange rate/date, order currency, checkout reference, subtotal, delivery fee, payment state, fulfilment state, and payment references/notes. These values are recorded before the customer is sent to the receipt page. Each prompt/retry gets a `payment_attempts` ledger row; the order is marked paid only after provider status confirmation.

M-Pesa STK and Airtel Money credentials are server-only values in `.env`. Start in each provider's sandbox and set `MPESA_ENVIRONMENT=sandbox` / `AIRTEL_MONEY_ENVIRONMENT=sandbox`. For M-Pesa, use a Daraja sandbox app, shortcode, and passkey; its signed callback route is supplied with each STK request. For Airtel, register the production or UAT callback URL `https://your-domain.example/payments/airtel/callback` in the Airtel developer portal. Use production credentials only after the business has completed each provider's go-live approval. The payment completion page keeps WhatsApp available as a fallback.

Existing orders retain their IDs, totals, currencies, and customer data. They receive an order number and initial payment/fulfilment states during migration; item-level price snapshots and historical exchange rates cannot be reconstructed for old rows that only stored product IDs and quantities.
