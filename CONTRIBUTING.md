# Contributing to Picsou

Thanks for your interest. Picsou is a small, single-user app maintained by one person, so contributions are welcome
but should stay small and focused. For anything larger than a bug fix, please open an issue first to discuss it.

## Ground rules

- **Keep behaviour intact** unless the change is the point of the pull request, and say so in its description.
- **The user interface stays in French (Canada).** Code, comments, commit messages and documentation are in English.
- **Domain identifiers stay in French** (`comptes`, `enveloppes`, `saisie`, `jumelage`...): they match the database
  schema. See [docs/glossary.md](docs/glossary.md).
- **No new runtime dependency** (no framework, no Composer package, no npm package) without prior discussion.
- **No personal data** in the repository: no real account numbers, balances, names or e-mail addresses, including
  in tests and seed data. Use fictional values and `example.com`.

## Code conventions

- PHP: `declare(strict_types=1);`, 4-space indentation, plain functions grouped by responsibility
  (`calculs.php` is pure and must not touch the database; reads go to `donnees.php`, writes to `ecritures.php`).
- Every SQL query uses prepared statements through `q()`.
- Every HTML output goes through `e()`. No inline script or style attribute (the CSP forbids them).
- Amounts are integers in cents. Never use floats for money.
- No numeric literal in `src/` other than 0, 1 and 100: add a setting (migration) instead, or mark a calendar or
  format fact with a `// technical` comment. `bin/nombres.php` enforces this.
- No en dash or em dash characters anywhere (checked by `bin/verifier.sh`).
- Formatting is described in `.editorconfig`.

## Database changes

- Add a new numbered file in `db/migrations/` (`NNNN-short-name.sql`).
- **Never edit an applied migration**, not even a comment: `bin/migrer.sh` stores a checksum and refuses to run if it
  changed.
- New settings go in the `reglages` table through a migration, with bounds and a description.

## Front-end changes

If `public/app.js` or `public/app.css` changes, bump `APP_VERSION` in `src/changelog.php`, add a changelog entry
(user-facing, in French), and use the same version in `public/sw.js` (`CACHE` and `STATIC`).

## Tests

Run the full suite before opening a pull request (needs a local MariaDB reachable as root through the socket):

```sh
sudo bash bin/essais.sh
```

Add a test for every bug fix or new rule: pure calculations in `tests/run.php`, database behaviour in
`tests/integration.php`, screens in `tests/ecrans.php`.

## Commits and pull requests

- One logical change per commit, with a short imperative subject line in English
  (for example `Fix carry-over when a period has no budget`).
- Describe what changes for the user and how you tested it in the pull request.
- CI must pass.
