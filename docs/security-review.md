# Security review

Manual review of the application, based on the OWASP Top 10 and ASVS, backed by the test suite
(`tests/integration.php`, `tests/ecrans.php`) and by the live checks in `bin/verifier.sh`.

## Findings fixed

| Severity | Finding | Fix |
|---|---|---|
| High | The MCP import tool runs as root and followed symbolic links in `storage/` (a folder controlled by the `picsou` user): a root `chown` could target any file | Files are opened without following links (`O_NOFOLLOW`, `dir_fd`), and `chown` is applied to the open descriptor |
| High | `bin/sauvegardes.sh` (root) wrote its status into `storage/`: same risk | Status written to `/etc/picsou` (a root-owned folder) |
| Medium | Password re-confirmation was not included in the increasing delay | Counted together with the other sign-in failures |
| Low | The CSRF token was copied into the change log (categories) | Removed before logging |
| Low | The transaction search put the merchant name in the URL (Apache logs) | Search goes through POST |
| Low | `verifier.sh` wrote the test session as root into the `picsou` session folder | Written by the `picsou` user |

## Verified

- **Access**: "local" mode (internal host name only, nothing coming through the tunnel) until Cloudflare Access is
  configured; the public host name then answers 403. The Access token is verified in PHP (RS256 signature, `aud`,
  `iss`, `exp`, `nbf`, email), tested with a generated key.
- **Sign-in**: passkey (user verification required, single-use 180 s challenge, origin, `rpId`, `crossOrigin`
  refused, signature counter), Argon2id password, increasing delay after 5 failures counted per account, session id
  regenerated on sign-in, registration only through a single-use link stored hashed in the database.
- **Session**: `__Host-picsou` cookie, `Secure`, `HttpOnly`, `SameSite=Lax`, 12 h of inactivity, 7 days at most,
  sessions private to the PHP-FPM pool, `Clear-Site-Data` on sign-out.
- **CSRF** on every POST (form field or `X-CSRF` header) and `Origin` checked; no change through GET (tested).
- **CSP**: strict, no inline script or style (checked on every screen), chart tooltips rendered as text on canvas,
  chart data loaded through `fetch`.
- **SQL**: prepared statements; the only assembled fragments come from closed lists (validated column names,
  allowed table).
- **HTML output**: everything goes through `e()`; a merchant named `<script>` is displayed as text (tested).
  CSV export: formulas neutralized.
- **Database**: the application account has no DDL rights; migrations run as root.
- **Service worker**: closed list of static files, no page cached; `Cache-Control: no-store` on every dynamic response.
- **Data minimization**: no full account number is stored (4 digits at most, enforced by a database constraint),
  and no bank or aggregator credential is kept on the server.
