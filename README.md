# HOARD: Hospital Operations Asset & Resource Database

A web-based supply, requisition and property management system for the **Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center** (Palo, Leyte).

It tracks supplies from the moment they are delivered to the moment they are handed to an office. Offices request items through a public page without an account. Staff approve and release stock through a full ledger, and equipment issued to people is documented on the government's COA property forms (RIS, ICS, PAR), with printable property tags.

> **New to the system?** Click the book icon in the app header, or read the Word copy of the [User Manual](docs/user-manual/User-Manual.docx). It covers every module with screenshots.

---

## Contents

- [Features](#features)
- [Tech stack](#tech-stack)
- [Requirements](#requirements)
- [Getting started](#getting-started)
- [Running the app](#running-the-app)
- [Configuration](#configuration)
- [How stock moves](#how-stock-moves)
- [User manual](#user-manual)
- [Testing and code quality](#testing-and-code-quality)
- [Deployment](#deployment)
- [Project structure](#project-structure)
- [Working with Claude Code](#working-with-claude-code)

---

## Features

**Public requester portal**
- Offices submit supply requests without signing in and get a tracking number.
- Requesters track a request's status, approved and released quantities, and approver remarks.
- Optional e-mail updates when the status changes.

**Inventory**
- Items with units, categories, minimum stock, reorder level, expiry tracking and a property flag.
- Receiving of purchases and donations, with partial deliveries, attachments, and batch and lot numbers.
- Batch-level stock with a remaining-quantity view.
- Append-only adjustments: damage, loss, expiry write-off, count correction and return.
- Suppliers, categories and storage locations.

**Requisitions**
- Requests, then Approvals, then Issuances. Approval commits quantities; only issuance moves stock.
- Automatic batch picking: **FEFO** for items that expire, **FIFO** for the rest. Expired stock is never issued.
- Partial issuances, and all-or-nothing releases when stock is short.
- Printable **Requisition and Issue Slip (RIS, Appendix 63)**, singly or in batches.

**Property management**
- Units are classified as SPLV, SPHV or PPE by unit cost (configurable thresholds).
- **ICS** and **PAR** drafts are created automatically from issuances, then finalized and locked.
- Corrections to finalized documents need a reason. Status changes cover Returned, Transferred, Renewed and Disposed.
- A **property tag** queue with sticker-sheet layouts, calibration, PDF preview and a logged first print or reprint.

**Monitoring**
- Dashboard, Reports, Stock Monitoring (days of cover), Expiration Monitoring (value at risk, write-offs).
- Transaction History (the stock ledger), Stock Reconciliation and Audit Logs.
- PDF and Excel (.xlsx) export on Stock Monitoring, Expiration Monitoring, Transaction History, Stock Reconciliation and Audit Logs.
- E-mail stock alerts when an item drops to Reorder, Critical or Out of stock, plus a daily 06:00 expiry check.
- A weekly expiry e-mail every Monday at 07:00: batches expiring within 30, 60 and 90 days, plus expired stock still to be written off.

**Administration**
- Staff accounts with an admin flag. Only admins manage users.
- A getting started checklist and system walkthrough on demo data.
- Settings for property forms (entity name, thresholds, numbering patterns, paper size) and sticker profiles.

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | [Laravel](https://laravel.com) (PHP), [Livewire](https://livewire.laravel.com) |
| UI | [Flux UI](https://fluxui.dev), Tailwind CSS v4, Alpine.js |
| Auth | Laravel Fortify |
| Build | Vite via `vite-plus` (`vp`) |
| Database | SQLite by default (any Laravel-supported database works) |
| Queue | Database queue |
| PDFs | RIS, ICS, PAR, tag sheets and reconciliation reports |
| Tests | Pest, Laravel Pint, PHPStan (Larastan) |
| Local server | [Laravel Herd](https://herd.laravel.com) |

## Requirements

- PHP **8.3 or newer**, with the standard extensions Laravel needs (including `pdo_sqlite` for the default database)
- Composer 2
- Node.js (current LTS) and npm
- Recommended: **Laravel Herd** (Windows or macOS), which provides PHP, Composer, Node and the `.test` domain

## Getting started

```bash
# 1. Get the code
git clone https://github.com/Zaphkiel14/inventory-system-prototype.git
cd inventory-system-prototype

# 2. Install dependencies, create .env, generate the app key, migrate and build assets
composer setup
```

`composer setup` runs `composer install`, copies `.env.example` to `.env`, generates the key, runs the migrations, and then runs `npm install` and `npm run build`.

Then:

1. **Edit `.env`** (see [Configuration](#configuration)). At least set `APP_URL`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` and `ADMINISTRATIVE_AREAS_API_URL`.
2. **Seed the database** with the admin account and demo data:

   ```bash
   php artisan db:seed
   ```

   This creates storage locations, suppliers, categories, items, deliveries, adjustments, property items and requisitions. Seeding sends no stock-alert e-mails.

3. **Sign in** at `/login` with `ADMIN_EMAIL` and `ADMIN_PASSWORD`. Outside production, a blank `ADMIN_PASSWORD` falls back to `password`. In production a missing admin e-mail or password stops the seed.

To start over with a clean database: `php artisan migrate:fresh --seed`. This **deletes all data**.

## Running the app

**With Herd:** link or park the project folder. The site is served at `http://inventory-system-prototype.test` (the folder name in kebab-case). Run `npm run dev` for hot-reloading assets while you work on the UI.

**Without Herd:**

```bash
composer dev          # runs Laravel's dev processes together
# or, separately:
php artisan serve
npm run dev
```

### Background processes

E-mail notifications are **queued**, and the stock check runs on a **schedule**. Both need a process running:

```bash
php artisan queue:work        # sends stock alerts and requisition e-mails
php artisan schedule:work     # local: runs the daily 06:00 stock check and the Monday 07:00 expiry e-mail
```

In production, keep a queue worker running as a service, and call `php artisan schedule:run` every minute (cron, or Windows Task Scheduler).

### Useful commands

| Command | What it does |
| --- | --- |
| `php artisan inventory:check-stock-status` | Rechecks every item's stock status and e-mails alerts for items that got worse (also runs daily at 06:00). |
| `php artisan inventory:send-expiry-digest` | E-mails users with stock alerts on a list of batches expiring within 90 days (also runs Mondays at 07:00). |
| `php artisan property:draft-pending` | One-off backfill: drafts ICS and PAR documents for property issued without them. Safe to run twice; never moves stock. |

## Configuration

Key `.env` settings beyond the Laravel defaults:

| Variable | Purpose | Default |
| --- | --- | --- |
| `APP_TIMEZONE` | All dates, expiry checks and the 06:00 schedule use this zone. | `Asia/Manila` |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | The admin account created by `db:seed`. | `Inventory System Admin`, `inventory.system.admin@example.com`, blank |
| `ADMINISTRATIVE_AREAS_API_URL` | External API that supplies the hospital's departments and sections (the requesting area and the RIS division and office). Cached for 6 hours. | placeholder |
| `ADMINISTRATIVE_AREAS_SSL_VERIFY` | Set to `false` only if that API uses a self-signed certificate. | `true` |
| `PMSS_URL`, `PMSS_TOKEN` | Address of the preventive maintenance system and a token it issued, so **Get new requests** can ask it to send waiting registration requests. | empty |
| `DB_CONNECTION` | Database driver. | `sqlite` |
| `QUEUE_CONNECTION` | Queue for notifications. | `database` |
| `MAIL_MAILER`, `MAIL_FROM_*` | Outgoing mail. `log` writes e-mails to `storage/logs` instead of sending them. | `log` |
| `MAIL_LOGO_URL` | URL of a hosted logo for e-mail headers. Leave empty to embed the logo inline. | empty |
| `MAIL_LOGO_ENABLED` | Show or hide the logo in e-mails. | `false` |

Settings for the property forms (entity name and address, SPLV and PPE thresholds, ICS tagging, paper size, renewal period, and RIS, ICS and PAR number patterns) are edited in the app under **Configurations → Property Settings**, not in `.env`.

### PMSS integration API

The preventive maintenance system (PMSS) reads ICT equipment from IMS and sends registration requests for equipment that isn't in IMS yet. It authenticates with a Sanctum token. Create one on the server with:

```bash
php artisan ims:issue-api-token pmss --abilities=ict-properties:read,registration-requests:create
```

The token is printed once. Store it in PMSS straight away. Requests from the token's user stop working if that user is deactivated.

| Endpoint | Ability | Returns |
| --- | --- | --- |
| `GET /api/v1/ict-items` | `ict-properties:read` | Items in the **ICT Equipment** category (id, item code, name). |
| `GET /api/v1/ict-properties?updated_since=` | `ict-properties:read` | ICS/PAR lines for ICT items on finalized documents, in any status. `updated_since` is inclusive. |
| `POST /api/v1/property-registration-requests` | `registration-requests:create` | Creates a request. Sending the same `external_ref` again returns the existing one. |
| `GET /api/v1/property-registration-requests/{id}` | `registration-requests:create` | The request's status, plus its ICS/PAR line and property number once the document is finalized. |

Requests are reviewed under **Property Management → Registration Requests**. The page is experimental: only administrators see it until one of them turns on **Show Registration Requests to all staff** in Configurations → Property Settings. PMSS can send requests either way. **Get new requests** there asks PMSS (`POST {PMSS_URL}/api/v1/registration-requests/send`) to send what is waiting instead of waiting for its schedule. Accepting one opens a draft ICS or PAR with the line filled in. The equipment reaches PMSS once that document is finalized.

## How stock moves

```
Receiving ─► batches ─► Approval (commits qty) ─► Issuance (deducts batches) ─► ICS / PAR ─► Property tags
                 ▲
           Adjustments (damage, loss, expiry, recount, return)
```

- Stock lives in **batches**. Every movement writes a row in the **transaction ledger** with the signed quantity, the balance after it, and its source document. Reports, Stock Monitoring, Reconciliation and Transaction History all read the ledger.
- **Only issuance moves stock.** Approval only commits quantities, and one request can be released over several issuances.
- Issuance plans every line first and fails the whole release if any line is short. Batches are locked while they are drawn.
- Adjustments, approvals, the audit log and tag prints are **append-only**: mistakes are fixed with a new record.

## User manual

Staff open the manual from the **book icon** in the app header (`/manual`). It opens on the first guide in `manual.json`, the Overview, beside the list of guides by section, with search and a filter by job. The same text also builds a Word copy.

- `resources/manual/manual.json`: the sections and guides, in order, with each guide's summary, jobs, search keywords, related guides, the page it opens and an optional `gate` that hides it from users who can't use that page.
- `resources/manual/guides/<slug>.md`: the text of each guide. **Edit the manual here.** The app shows changes right away; rebuild the Word file afterwards.
- `docs/user-manual/images/`: the screenshots, used by both.
- `docs/user-manual/User-Manual.docx`: the Word copy, including the administrator guides.
- `docs/user-manual/tools/`: scripts that retake the screenshots and rebuild the Word copy.

Guides use a small part of Markdown: `##` headings, paragraphs, **bold**, bullets, numbered steps, tables, a screenshot on its own line (`![Caption](08-items.png)`), links to other guides (`[text](guide:add-an-item)`) and boxes that start with `> **Note:**`, `> **Tip:**` or `> **Important:**`. Each paragraph, bullet and box stays on one line.

### Regenerating the manual

Requirements: the app running locally with demo data (`php artisan db:seed`), Google Chrome (or Edge), Node.js, and Microsoft Word on Windows (for the table of contents).

```bash
cd docs/user-manual/tools
npm install                 # one time: docx and puppeteer-core (does not download a browser)
```

Close `User-Manual.docx` in Word first, then:

```bash
# Hide any real person's details that appear on screen ("find=>replace" pairs, separated by "|")
export MANUAL_MASK="Real Person=>Staff User|real.person@example.org=>staff.user@example.com"

npm run all       # = shots + build + toc
```

| Step | Command | What it does |
| --- | --- | --- |
| Screenshots | `npm run shots` or `node shots.js [name,name]` | Signs in as the seeded admin (`ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`), captures every page in light mode at 1440 × 900, removes dev overlays (Debugbar, Blaze, Herd) and applies `MANUAL_MASK`. Pass part of a shot name, such as `22-document`, to recapture just that one, or several separated by commas. |
| Document | `npm run build` or `node build-manual.js [output.docx]` | Writes the Word copy from `resources/manual` and the images. |
| Contents | `npm run toc` or `powershell -File word.ps1 [-Pdf out.pdf]` | Opens the file in Word, refreshes the table of contents and page numbers, saves it, and can export a PDF. |

Optional environment variables: `MANUAL_BASE_URL` (defaults to `APP_URL`) and `CHROME_PATH` (defaults to the standard Windows Chrome path).

> Check the new screenshots for personal data before committing them.

## Testing and code quality

Tests run on an in-memory SQLite database (see `phpunit.xml`).

```bash
composer test           # config:clear, Pint style check, then the Pest suite
composer ci:check       # the same, without Composer's process timeout
composer types:check    # PHPStan / Larastan static analysis (run separately)
composer lint           # fix code style with Pint

php artisan test --compact --filter=IssuancesTest   # run a single test file or test
```

Tests for the external administrative-areas API must fake `Http`. Mail tests set their own mail-logo config.

## Deployment

Pushing to **`main`** triggers `.github/workflows/deploy.yml` on a self-hosted Windows runner. It runs:

1. `php artisan down`
2. `git reset --hard origin/main`
3. `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`
4. **`php artisan migrate --force`**
5. `php artisan optimize`, then `php artisan queue:restart`
6. `php artisan up`

The deploy runs only new migrations and never reseeds, so the data on the server is kept between deploys. Seed a new server once by hand (`php artisan db:seed --force`).

In production, Laravel refuses destructive database commands (`DB::prohibitDestructiveCommands()`) and enforces strict password rules. The server also needs a queue worker and the scheduler (see [Background processes](#background-processes)).

## Project structure

```
app/
├── Enums/                 Status and type enums with label() / color() helpers
├── Livewire/              Full-page components, grouped by area
│   ├── Forms/             Livewire Form objects holding the write logic (*Form.php)
│   ├── Inventory/ Requisitions/ PropertyManagement/ Monitoring/ Configurations/ Users/ Portal/ Onboarding/
├── Models/                Eloquent models (plural names, e.g. InventoryItems)
├── Notifications/         Queued e-mails (stock alerts, requisition updates)
├── Services/              BatchAllocator, StockMetrics, StockStatusMonitor, PropertyDocumentDrafter, ...
└── Support/               PropertySettings, Money, Breadcrumbs, MailLogo, ...
resources/views/livewire/  Blade views, one folder per area
routes/web.php             Routes (portal, inventory.*, requisitions.*, property-management.*, monitoring.*, configurations.*, users.*)
routes/console.php         Scheduled tasks
docs/user-manual/          The Word manual, the screenshots and the tools that regenerate them
resources/manual/          The user manual's text, shared by the app and the Word copy
tests/Feature/             Pest feature tests, including Security/
```

## Working with Claude Code

This repository is set up for [Claude Code](https://claude.com/claude-code):

- [`ONBOARDING.md`](ONBOARDING.md) explains the setup and the agent team (orchestrator, planning, coder, designer, tester, quality-assurance, security-engineer and critique), including how to run it. The agent definitions in `.claude/` are kept locally and are not committed.
- `graphify-out/` holds a knowledge graph of the codebase (`graphify query "<question>"`). It is rebuilt with `graphify update .` after code changes, and the large diffs to it are expected.
