# Call Force AI

Local admin panel built with Laravel, React, TypeScript, MySQL, and Stripe test mode.

## Setup

Requirements: PHP 8.4, Composer, MySQL, Node.js 20.19+ (or 22.12+), and npm. Create an empty MySQL database named `callforceai`, then set the database credentials in `.env` after copying the example file.

Run these five commands from the project root:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm --prefix frontend install
```

The seeder creates the local test accounts and sample data.

Start each process in a separate terminal:

```bash
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work
npm --prefix frontend run dev
```

Open <http://localhost:5173>.

## Test logins

All seeded accounts use password `password` (local development only).

| Role | Email |
|---|---|
| Super Admin | `super_admin@callforce.test` |
| Finance | `finance@callforce.test` |
| Support | `support@callforce.test` |

## Tests

Backend feature tests use in-memory SQLite:

```bash
php artisan test
```

Frontend production build:

```bash
npm --prefix frontend run build
```

To test Stripe Checkout locally, configure a Stripe test secret and webhook signing secret in **Packages → Payment settings**. Forward the events in a separate terminal:

```bash
stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded --forward-to localhost:8000/api/webhooks/stripe
```

Use Stripe test card `4242 4242 4242 4242`, any future expiry, and any CVC.

## Decisions

These details are not specified by the PRD:

- **Role grants:** Finance handles packages, payments, and finance reports; Support handles organization, agent, and campaign operations. Super Admin has all permissions.
- **Simulation values:** One credit equals one cent. Each dial attempt uses a simulated cost of 20–200 cents and revenue of 1.4 times cost.
- **Campaign limits:** 5,000 unique contacts per campaign, default concurrency of 3 per organization, and up to 3 attempts for unanswered or failed calls.
- **Skipped:** Production deployment and cookie-based session hardening; no deployment target or production identity setup was provided. The local demo stores its API token in browser `localStorage`.
