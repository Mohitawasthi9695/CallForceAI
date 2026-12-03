# Call Force AI: Super-Admin Panel

Admin panel for an AI calling platform: organizations, agents, credit packages, finance reports and outbound campaigns.

**Stack:** Laravel API with Sanctum, MySQL, React with TypeScript (Vite), Stripe Checkout in test mode.

## Requirements

- PHP 8.4 and Composer
- MySQL
- Node.js 20.19+ or 22.12+
- Stripe CLI and a Stripe sandbox

## Backend setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database, then set these in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=call_force_ai
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database

STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
STRIPE_CURRENCY=usd
```

```bash
php artisan migrate --seed
php artisan serve
```

## Frontend setup

```bash
cd frontend
npm install
npm run dev
```

Open http://localhost:5173. The dev server proxies `/api` to http://127.0.0.1:8000.

If `npm install` reports a peer dependency conflict, use `npm install --legacy-peer-deps`.

## Background processes

Run each in its own terminal from the project root.

```bash
php artisan queue:work
stripe listen --forward-to localhost:8000/api/webhooks/stripe
```

Put the `whsec_...` value shown by `stripe listen` in `STRIPE_WEBHOOK_SECRET`, then run `php artisan config:clear`.

Test card: `4242 4242 4242 4242`, any future expiry, any CVC.

## Test logins (local only)

| Role | Email | Password |
|---|---|---|
| Super Admin | super_admin@callforce.test | password |
| Finance | finance@callforce.test | password |
| Support | support@callforce.test | password |

## Permissions

| Area | Super Admin | Finance | Support |
|---|---|---|---|
| Dashboard counts | Yes | Yes | Yes |
| Dashboard money figures | Yes | Yes | No |
| View organizations | Yes | Yes | Yes |
| Manage organizations | Yes | No | Yes |
| Agents and campaigns | Yes | No | Yes |
| Packages, payments, finance | Yes | Yes | No |

Permissions are enforced by the API. The frontend only hides what a user cannot use.

## Tests

```bash
php artisan test
```

Tests use in-memory SQLite (see `phpunit.xml`). Run `php artisan config:clear` first so cached config does not point them at your real database.

They cover role permissions, webhook signature rejection and duplicate webhook delivery.

## Design decisions

- Business logic for the main workflows lives in Action classes.
- Money is stored as integers in the smallest currency unit.
- Profit is calculated from revenue and cost, never stored.
- The Stripe webhook locks the purchase row, so a repeated event cannot credit a wallet twice.
- Agents, organizations and packages support soft deletes to keep financial history.

## Assumptions

- The role permissions above.
- 1 credit pays for 1 cent of call revenue.
- Only completed calls are billed.
- Calls are simulated; there is no telephony provider.

## Known limitations

- The API token is kept in `localStorage`. Cookie-based Sanctum authentication would be safer in production.
- Organization and agent dropdowns load at most 100 records.
- Abandoned checkouts stay `pending`.
- A call job that fails all its retries can leave a campaign `running`.
- Reports group dates in the application timezone (UTC by default).
- PostgreSQL has not been tested.
- Automated tests do not cover campaign billing.

