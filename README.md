# Call Force AI Admin Panel

Call Force AI is a staff panel for an AI calling platform. Organizations manage AI agents, buy credit packages, and receive call service. Staff can manage organizations and agents, review payment and call activity, and run outbound campaigns with a simulated dialer.

## Stack

- PHP 8.3+ (project targets PHP 8.4), Laravel 13, Sanctum, and MySQL
- React 19, TypeScript 6, and Vite 8
- Stripe Checkout in test mode
- Database-backed queue and cache for local campaign processing

## Requirements

- PHP 8.4, Composer, and the PHP extensions required by Laravel; `ZipArchive` and SimpleXML are used for `.xlsx` campaign imports
- MySQL
- Node.js 20.19+ or 22.12+ and npm
- Stripe CLI only if you want to exercise checkout webhooks locally

## Local setup

Create an empty MySQL database (the default name in `.env.example` is `callforceai`). Copy the example environment file and set `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for your local MySQL account. Then run:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm --prefix frontend install
```

The seeder creates local test users plus 60 organizations, 200 agents, at least 20,000 call transactions, packages, purchases, and sample campaigns.

Start each process in its own terminal from the project root:

```bash
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work
npm --prefix frontend run dev
```

Open <http://localhost:5173>. Vite proxies `/api` requests to the Laravel app at `http://localhost:8000`.

## Test logins

The password for each seeded local account is `password`. These credentials are for local development only.

| Role | Email | Password |
|---|---|---|
| Super Admin | `super_admin@callforce.test` | `password` |
| Finance | `finance@callforce.test` | `password` |
| Support | `support@callforce.test` | `password` |

The API enforces permissions. The frontend hides unavailable sections for convenience; it is not the authorization boundary.

| Area | Super Admin | Finance | Support |
|---|---:|---:|---:|
| Dashboard | Yes | Yes | Yes |
| Organization view | Yes | Yes | Yes |
| Organization management | Yes | No | Yes |
| Agents and campaigns | Yes | No | Yes |
| Packages, payments, and finance | Yes | Yes | No |
| Payment gateway settings and audit log | Yes | No | No |

## Features and manual test walkthrough

### Dashboard and access control

- Compare active and inactive organization and agent counts, monthly calls, revenue, cost, profit, and the revenue-versus-cost chart.
- Sign in as Finance or Support to confirm the dashboard hides finance totals when the role does not have finance access.
- Try opening or calling a restricted feature as another role; the API should return `403`.

### Organizations

- Search, paginate, and filter by active status, creation date, SMS, call transfer, caller memory, and profitability (for Finance and Super Admin).
- Create, edit, activate/deactivate, soft-delete, and bulk-manage organizations. Use the detail page to review agents and the wallet and transaction data allowed for your role.
- Export the filtered list as CSV. Spreadsheet-dangerous text is escaped; valid E.164 phone numbers are represented as fixed text so spreadsheet software can display their leading `+` without a visible apostrophe.

### Agents

- Filter by organization, status, inbound/outbound direction, and SIP/web call type.
- Create or edit an agent’s organization, name, phone, voice, languages, direction, call type, and call-transfer configuration. Try moving an agent to another organization while editing.

### Packages and Stripe test checkout

- Create, edit, activate/deactivate, and delete packages. Review paginated purchase history and buy an active package for an organization.
- For Checkout, use a Stripe test secret key. A Super Admin can set the Stripe and webhook secrets from **Packages → Payment settings**; secrets are encrypted at rest and never returned in full. Environment variables `STRIPE_SECRET` and `STRIPE_WEBHOOK_SECRET` are supported as fallbacks.
- In another terminal, forward the checkout events to the local API:

  ```bash
  stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded --forward-to localhost:8000/api/webhooks/stripe
  ```

- Copy the `whsec_...` value printed by the CLI into Payment settings (or `STRIPE_WEBHOOK_SECRET`). Use Stripe’s test card `4242 4242 4242 4242`, any future expiry, and any CVC. Confirm the wallet is credited once and the purchase appears as paid, even if the webhook is delivered again.

### Finance and audit log

- Filter organization totals and the per-call ledger by date, organization, agent, and profitability. Change ledger pages and export totals or call records as CSV.
- As Super Admin, review recorded administrative and payment events in **Audit log**. Finance and Support do not have audit-log access.

### Outbound campaigns

- As Super Admin or Support, choose an active outbound agent and an E.164 outbound number, then upload a CSV or `.xlsx` file with a `phone` column. `name` and `context` are optional; other columns are retained as custom contact fields. Duplicate phone numbers are collapsed, invalid E.164 numbers are rejected, and each campaign is capped at 5,000 unique contacts.
- Start the campaign and keep `php artisan queue:work` running. The fake dialer randomly returns ended, declined, unanswered, or failed outcomes. Review live counts, attempts, durations, and contact details. Pause/resume or stop the campaign and export its CSV report.
- Only one running campaign per agent is allowed. A campaign cannot start if its contacts overlap with another running campaign in the same organization.

## Automated tests

Run the backend feature suite with:

```bash
php artisan test
```

The test configuration uses in-memory SQLite (`phpunit.xml`), so the feature suite does not need the seeded MySQL data. If configuration is cached locally, run `php artisan config:clear` before tests. Coverage includes role permissions, organization management, package purchase authorization, Stripe webhook signature and idempotency, encrypted payment settings, finance totals and exports, campaign import and lifecycle controls, and payment return routes.

Check that the frontend type-checks and bundles:

```bash
npm --prefix frontend run build
```

## Decisions

The stack and core features above follow the PRD. Stripe test mode, a fake queued dialer, the three named roles, and CSV/Excel workflows are PRD requirements. MySQL and Stripe are the selected options from the alternatives the PRD allows.

The PRD does not specify the following implementation details; these are the project choices:

| Unspecified detail | Choice and reason |
|---|---|
| Role-to-permission mapping | Super Admin has all permissions; Finance gets finance, package, and payment access; Support gets organization, agent, and campaign operations. The PRD names roles but does not assign their individual permissions. |
| Credit and call pricing units | One credit represents one cent. Every simulated dial attempt writes a finance transaction and deducts its generated revenue; cost is random from 20–200 cents and revenue is 1.4 times cost. The PRD requires a transaction per call but does not set the rates. |
| Campaign operating limits | The contact cap is 5,000 unique numbers, default concurrency is 3 calls per organization, and failed or unanswered contacts retry up to 3 times. The PRD requires limits and attempts but does not specify these values. |
| Duplicate handling | When an uploaded list repeats a phone number, the first row is kept and later rows are ignored. |
| Credential configuration | Secrets can be entered in the Super Admin settings UI or supplied through environment variables; this keeps local Stripe setup flexible while preserving encrypted database storage. |
| Session storage | The browser stores the API token in `localStorage` to keep the demo setup simple. A production deployment should use a hardened cookie-based session instead. |
| Outside the PRD | Live telephony and production deployment were not added. The brief requires fake data and simulated dialing, and provides no provider or deployment configuration. |

## Known limitations

- The admin API token is stored in browser `localStorage`; use a hardened cookie-based session flow before production deployment.
- Organization and agent pickers request at most 100 records.
- Abandoned Checkout sessions remain pending until a later payment event or manual cleanup.
- Campaign outcomes and pricing are simulated; automated tests do not cover every random billing path.
- The full frontend lint command currently reports a Fast Refresh export warning in `frontend/src/auth.tsx`; the production build succeeds.
