# NextPlay E-commerce

NextPlay is a Laravel 13 custom sportswear storefront with customer accounts, categories, catalog administration, checkout, persistent orders, payments, shipments, returns, refunds, invoices, private downloads, content pages, and flexible product customization.

## Admin panel

The protected admin login is available at:

```text
/admin/login
```

The catalog module supports categories, subcategories, featured products, inventory, variable pricing tables, dynamic customization options, sizes, artwork methods, production speeds, descriptions, images, FAQs, and product SEO.

The order operations module supports order review, payment reconciliation, split shipments, cancellation/change requests, returns/exchanges, refunds, credit notes, and private digital files. Order operations are restricted to Super Admin and Admin roles.

Implementation documentation:

- [ORDER_MANAGEMENT_IMPLEMENTATION_NOTES.md](ORDER_MANAGEMENT_IMPLEMENTATION_NOTES.md)
- [ADMIN_CATALOG_IMPLEMENTATION_NOTES.md](ADMIN_CATALOG_IMPLEMENTATION_NOTES.md)
- [CATEGORY_PAGE_IMPLEMENTATION_NOTES.md](CATEGORY_PAGE_IMPLEMENTATION_NOTES.md)
- [HOMEPAGE_SLIDER_AND_AUTH_SEPARATION_UPDATE.md](HOMEPAGE_SLIDER_AND_AUTH_SEPARATION_UPDATE.md)
- [RESPONSIVE_IMPLEMENTATION_NOTES.md](RESPONSIVE_IMPLEMENTATION_NOTES.md)

## Requirements

- PHP 8.3 or newer
- Laravel-required PHP extensions, including DOM, Mbstring, XML, XMLWriter, Fileinfo, OpenSSL, and PDO
- PDO MySQL or PDO PostgreSQL
- Composer
- Node.js and npm
- MySQL or PostgreSQL

## New installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

## Updating an existing installation

Back up the database and uploaded files first, then run:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm install
npm run build
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Set secure admin credentials before production seeding:

```env
ADMIN_NAME="NextPlay Administrator"
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD="use-a-long-unique-password"
```

## Enable storefront checkout

Keep your existing `.env` and set:

```dotenv
STOREFRONT_CHECKOUT_ENABLED=true
```

Run `php artisan config:clear` after saving the file. If your deployment uses
cached configuration, regenerate it with `php artisan config:cache`.
Restart any long-running application processes that retain old configuration.
Changing this flag does not require a database migration or frontend rebuild.

Set it to `false` to pause **new checkout** without disabling browsing, carts,
quotes, or existing order/payment handling. If absent or invalid the setting
fails closed. The existing verified-customer sign-in requirement remains;
this flag is not an anonymous checkout feature. Hosted payment still requires
a separately configured Stripe gateway. Use test credentials for local payment
testing, never production credentials.

## Security notes

- Never trust browser pricing; server services recalculate product tiers and customization surcharges.
- Keep `APP_DEBUG=false` in production.
- Use HTTPS and secure session cookies.
- Keep customer evidence, artwork, invoices, credit notes, and order downloads private.
- Raw card data must be collected only by a PCI-compliant payment provider and is never stored by NextPlay.
- Configure a real payment provider and signature-verified webhooks before accepting live online payments.
- Change all development/fallback administrator credentials before deployment.

## Performance deployment

The project uses Redis for application cache and sessions, direct Nginx delivery for public media, and long-lived browser caching for Vite assets. See [PERFORMANCE_LOADING_UPDATE.md](PERFORMANCE_LOADING_UPDATE.md) and the Nginx files under `deploy/nginx/` before production deployment.

## Storefront typography template (October 2026)

The homepage, shared header and footer now use the centralized **NextPlay Typography v1.1** system (Expose primary, Segoe UI secondary) without changing canonical product-card typography. See [`docs/NEXTPLAY_TYPOGRAPHY_IMPLEMENTATION.md`](docs/NEXTPLAY_TYPOGRAPHY_IMPLEMENTATION.md) for type scale, color palette, and deployment.

**Mandatory once per environment:** install the original font files from the separately supplied archive before using the storefront:

```bash
bash deploy/install-expose-fonts.sh '/path/to/Expose_Complete.zip'
```

All four WOFF2 files must be present in `public/fonts/expose/` on production. To regenerate the deployable CSS from the two central source files without Node/Vite, run `python3 deploy/build-storefront-typography.py`. This patch requires **no migration, database change, or backend adjustment**.
