# Picsou

[![CI](https://github.com/marc3k18/app-picsou/actions/workflows/ci.yml/badge.svg)](https://github.com/marc3k18/app-picsou/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Picsou is a self-hosted, single-user budgeting web app built around one question: **how much can I spend today?**

It shows the money available today, what goes out and comes in until the next paycheque, envelope budgets
(groceries, gas, and so on), and a clear monthly picture of income and spending. It is an installable web app (PWA)
designed for an Android phone first, with a desktop layout.

The user interface is in **French (Canada)**. The code, comments and documentation are in English.

## Features

- **Available today**: balances of the included accounts, plus manual entries not yet seen at the bank, minus known
  outflows until the next income, minus (optionally) what the envelopes will spend until then.
- **Envelopes** with automatic carry-over, a per-day amount and a pace gauge.
- **Quick entry** from the phone (debit, credit or cash), with double-tap protection and offline drafts.
- **Bank sync** through a strict JSON importer: full validation, per-window counts, balance reconciliation,
  a safeguard against mass disappearances, and exact undo.
- **Matching** of manual entries with bank lines, and **pairing** of transfers between tracked accounts.
- **Month views**: cash flow (Sankey), income, upcoming recurrences, trends, debts, net worth and investments.
- **Security**: passkeys (WebAuthn, no external library), long backup password, CSRF on every change,
  strict CSP with no inline script, optional Cloudflare Access verification.

## Tech stack

| Part | Choice |
|---|---|
| Language | PHP 8.3 or later (runs on 8.6 in production, CI on 8.3), no framework, no Composer |
| Database | MariaDB 10.11 or later (developed on 12.3) |
| Web server | Apache 2.4 with PHP-FPM (see `deploy/`) |
| Front end | Plain JavaScript and CSS, [Apache ECharts](https://echarts.apache.org/) 6.1.0 for charts |
| Dependencies | None besides ECharts (official minified build) and locally served fonts |

## Repository layout

| Path | Role |
|---|---|
| `public/index.php` | Entry point: `/sante` health check, access mode, session, CSRF, then routes |
| `src/bootstrap.php` | `env()`, `db()`, `q()`, `reglage()` (the only settings reader), session, CSRF, headers, Access token, sign-in attempts |
| `src/calculs.php` | Pure calculations with no database access: amounts, calendar, envelopes, projection, recurrences, matching, Sankey, debts |
| `src/donnees.php` | Reads for the screens. Every sum goes through the `lignes_comptees` view |
| `src/ecritures.php` | Writes: manual entries, balances seen at the bank, investment statements, budgets, settings validation |
| `src/import.php` | Importer (validation, fingerprints, quarantine, disappearance safeguard, reconciliation, undo), transfer pairing, matching |
| `src/vues.php`, `src/vues_admin.php` | Layout and HTML components; administration forms |
| `src/webauthn.php` | Passkeys (CBOR, COSE to PEM, signature checks with OpenSSL) |
| `src/routes/*.php` | One file per screen group: sign-in, home, envelopes, entry, transactions, month, administration |
| `src/changelog.php` | In-app changelog (user-facing, in French) and `APP_VERSION` |
| `bin/` | Command-line tools: importer, migrations, daily cron, backups, reclassification, test runner, live checks |
| `db/migrations/` | Ordered SQL migrations, checksummed by `bin/migrer.sh` |
| `db/depart.sql` | Example seed data (fictional), applied once on a fresh database |
| `deploy/` | Reference configuration: Apache vhost, PHP-FPM pool, cron, logrotate, environment file example, MCP tool |
| `tests/` | `run.php` (pure calculations), `integration.php` (importer, matching, restore), `ecrans.php` (screens in action) |
| `docs/` | Security review and other design notes |

### A note on naming

Picsou was written in French, and the domain vocabulary is French throughout the database schema and the
PHP identifiers (`comptes` = accounts, `enveloppes` = envelopes, `saisie` = manual entry, `jumelage` = matching,
`reglage` = setting, `recurrence` = recurring item). Renaming them would require schema migrations on existing
installations, so they are kept as they are. See the [glossary](docs/glossary.md).

## Getting started

Requirements: PHP 8.3+ with `pdo_mysql`, `mbstring`, `openssl` and Argon2id password hashing; MariaDB; Apache with PHP-FPM; `node`
(only to syntax-check the JavaScript in the test suite).

1. Clone the repository to `/var/www/picsou` and create a `picsou` system user and group.
2. Create the database and an application account limited to `SELECT, INSERT, UPDATE, DELETE, LOCK TABLES`.
3. Apply the migrations as root: `bash bin/migrer.sh picsou`.
4. Optionally load the example data once: `mariadb picsou < db/depart.sql`, then adapt it in the app (Réglages).
5. Copy `deploy/picsou.env.example` to `/etc/picsou/picsou.env` (root:picsou, mode 640) and fill it in.
6. Install the reference configuration from `deploy/` (Apache vhost, PHP-FPM pool, cron, logrotate), adapting host names.
7. Create the first passkey with a single-use link: `runuser -u picsou -- php bin/lien-inscription.php`.

Only `storage/` must be writable by the `picsou` user. Everything else is read-only for the app.

## Running the tests

The test suite needs a local MariaDB reachable as root through the socket. It creates and drops throwaway
databases (`picsou_essai`, `picsou_essai_restauration`) and never touches the real `picsou` database.

```sh
sudo bash bin/essais.sh
```

It checks PHP and JavaScript syntax, replays every migration on an empty database, runs the unit, integration
and screen tests, checks version consistency, and verifies that no numeric value is hard-coded in `src/`
(settings live in the database). It ends with `All tests passed.`

After a deployment, `sudo bash bin/verifier.sh` checks the live instance (smoke tests against the local Apache,
headers, CSP, CSRF, pending migrations). It ends with `All good.`

## Calculation rules

- **Available today** = balances of included accounts (chequing), plus manual entries not yet at the bank, minus known
  outflows until the next income, minus (setting) what envelopes will spend until then. Savings are shown alongside.
- **Next income**: the first expected income of at least `entree_horizon_min_cents`. A smaller one stays in the curve
  but does not close the period.
- An **overdue outflow** (not yet seen at the bank) stays deducted for `retard_garde_jours` days.
- **Debit or credit entries** without an account use `saisie_compte_debit` or `saisie_compte_credit`; a debit entry
  lowers the available amount immediately.
- **Transfers and payments**: both legs between tracked accounts are paired (`lien_virement_id`; opposite amounts,
  different accounts, `virement_fenetre_jours`, single candidate both ways). A lone leg older than the window goes to
  "Mouvements à confirmer"; the user's decision is kept and never redone by `bin/reclasser.php`.
- **Cash flow**: a payment to a loan account counts as an outflow ("Remboursement de prêts"). Credit card payments are
  excluded (purchases are counted on the card).
- A positive deposit into a chequing or savings account without an "Income" category from the bank feed is proposed
  as income, to be confirmed.
- Any doubt (unreconciled account, broken bank connection, no balance, no expected income) replaces the figure with
  "non concilié" (not reconciled).
- **Envelope**: available = period budget + carry-over + adjustments and transfers; remaining = available minus spent.
  The carry-over is always recomputed, never stored. The `budget` table is the only source of planned amounts.
- **Per-day amount** = remaining divided by days left (today included), rounded down.
- **Pace states**: "attention" at 10 points ahead of elapsed time, "trop vite" at 25 (settings).
- A transaction counts if it is active and counted (`lignes_comptees` view). Pending, disappeared, quarantined,
  ignored or absorbed by a match: it does not count. Transfers and card payments are neither spending nor income.
- **Matching**: the bank line is authoritative for the amount; the manual entry gives the envelope, the note and the
  purchase date. Automatic only if everything agrees and there is a single candidate both ways. Cash is never matched.

## Bank sync

A single path: an MCP tool (`deploy/mcp-picsou_outils.py`) drops a JSON file in `storage/imports` and runs
`bin/importer.php` as the `picsou` user. The format is documented at the top of `src/import.php`. The file is refused
as a whole (nothing written) if it is invalid, if a window's count does not match what the bank feed announces, or if
more than `import_disparues_max_pct` of known lines would disappear. Importing the same file twice has no effect.
An import can be undone from Administration, Données.

## Making changes

- Never edit an applied migration: `bin/migrer.sh` refuses to run if a checksum changed. Add a new numbered file.
- If `public/app.js` or `public/app.css` changes, bump `APP_VERSION` in `src/changelog.php`, add a changelog entry,
  and use the same version in `public/sw.js` (`CACHE` and `STATIC`). `bin/essais.sh` checks this.
- No numbers in `src/`: add a setting (migration) or mark a calendar or format fact with a `// technical` comment.
- No en or em dashes in the code or docs (checked).

See [CONTRIBUTING.md](CONTRIBUTING.md) for details.

## Security

See [SECURITY.md](SECURITY.md) to report a vulnerability, and [docs/security-review.md](docs/security-review.md)
for the design review.

## License

Picsou is released under the [MIT License](LICENSE).

Third-party components included in this repository keep their own licenses:

| Component | Files | License |
|---|---|---|
| Apache ECharts 6.1.0 | `public/vendor/echarts-6.1.0.min.js` | Apache License 2.0 |
| Inter (font) | `public/polices/inter-*.woff2` | SIL Open Font License 1.1 |
| Space Grotesk (font) | `public/polices/space-grotesk-*.woff2` | SIL Open Font License 1.1 |
| Archivo (font) | `public/polices/archivo-latin.woff2` | SIL Open Font License 1.1 (`public/polices/ARCHIVO-OFL.txt`) |
