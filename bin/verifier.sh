#!/bin/bash
# Post-deployment check of the live Picsou instance. Must end with "All good.". Runs as root (test database and test session).
# 1 syntax, 2 tests (calculations, then integration on a fresh test database), 3 stray copies, 4 versions, 5 hard-coded numbers,
# 6 en and em dashes, 7 smoke test against the local Apache (access, CSRF, headers and CSP on every route, PHP errors).
# Host names come from /etc/picsou/picsou.env (HOTE_LOCAL, HOTE_PUBLIC).
set -u
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
ENVF=/etc/picsou/picsou.env
HOTE_LOCAL=$(grep -oP '^HOTE_LOCAL=\K.*' "$ENVF" || echo picsou.interne)
HOTE_PUBLIC=$(grep -oP '^HOTE_PUBLIC=\K.*' "$ENVF" || echo picsou.example.com)
H="Host: $HOTE_LOCAL"
TMP=$(mktemp -d)
SESS=""
nettoyer() { rm -rf "$TMP"; [ -n "$SESS" ] && runuser -u picsou -- rm -f "/var/lib/php/sessions-picsou/sess_$SESS"; }
trap nettoyer EXIT
ok() { echo "  ok    $*"; }
ko() { echo "  FAIL  $*" >&2; exit 1; }
req() { curl -s -m 20 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$H" "$@"; }

echo "1. Syntax"
n=0
while IFS= read -r -d '' f; do out=$(php -l "$f" 2>&1) || ko "$f : $out"; n=$((n + 1)); done < <(find public src bin tests -name '*.php' -print0)
ok "php -l on $n files"
if command -v node >/dev/null; then for f in public/*.js; do node --check "$f" || ko "$f"; done; ok "node --check"; else echo "  (node missing: JavaScript syntax not checked by a tool)"; fi

echo "2. Tests"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai; CREATE DATABASE picsou_essai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; DROP DATABASE IF EXISTS picsou_essai_restauration; CREATE DATABASE picsou_essai_restauration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || ko "base d'essai"
bin/migrer.sh picsou_essai >/dev/null || ko "migrations replayed on an empty database"
ok "migrations replayed on an empty database"
PICSOU_ESSAI=1 php tests/run.php > "$TMP/t" 2>&1 || ko "tests: $(cat "$TMP/t")"
ok "tests: $(tail -1 "$TMP/t")"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai_restauration"
# Check only: this script never applies a migration to the real database (R-31).
attente=""
for f in db/migrations/[0-9][0-9][0-9][0-9]-*.sql; do
  v=$((10#$(basename "$f" | cut -c1-4)))
  [ -n "$(mariadb -N picsou -e "SELECT version FROM schema_migrations WHERE version=$v")" ] || attente="$attente $(basename "$f")"
done
[ -z "$attente" ] || ko "pending migration:$attente. Run bin/migrer.sh picsou once approved"
ok "picsou database up to date (checked, nothing applied)"

echo "3. No stray copies in the app"
bak=$(find public src bin db tests -name '*.bak*' -o -name '*~' -o -name '*.orig' | head -1)
[ -z "$bak" ] || ko "copy found: $bak (git is the history)"
ok "no copies"

echo "4. Versions"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION not found"
grep -qF "['$ver'," src/changelog.php || ko "the changelog has no entry for $ver"
[ "$(grep -oP "^\s*\['\K[0-9.]+" src/changelog.php | head -1)" = "$ver" ] || ko "the most recent changelog entry is not $ver"
grep -qF "picsou-v$ver'" public/sw.js || ko "the CACHE in public/sw.js is not picsou-v$ver"
grep -qF "/app.css?v=$ver'" public/sw.js && grep -qF "/app.js?v=$ver'" public/sw.js || ko "public/sw.js does not list app.css and app.js at version $ver"
ok "APP_VERSION, changelog and service worker: $ver"

echo "5. No hard-coded values"
php bin/nombres.php > "$TMP/n" || ko "numbers in src/: $(cat "$TMP/n")"
ok "$(cat "$TMP/n")"

echo "6. No en or em dashes"
t=$(grep -rlP '\x{2013}|\x{2014}' --include='*' public src bin db docs tests README.md 2>/dev/null | grep -v vendor | head -3)
[ -z "$t" ] || ko "en or em dash in: $t"
ok "no en or em dashes"

echo "7. Smoke test against the local Apache"
erreurs_avant=$(wc -l < /var/log/php/picsou-error.log)
c=$(req "$BASE/sante"); [ "$c" = 200 ] && [ "$(cat "$TMP/b")" = ok ] || ko "/sante answers $c"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante sends a cookie"
ok "/sante answers ok, without a cookie"
MODE=$(grep -oP '^ACCES_MODE=\K.*' /etc/picsou/picsou.env)
c=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $HOTE_PUBLIC" "$BASE/")
if [ "$MODE" = local ]; then
  [ "$c" = 403 ] || ko "$HOTE_PUBLIC answers $c instead of 403 (local mode)"
  c=$(req -H 'CF-Connecting-IP: 203.0.113.5' "$BASE/connexion"); [ "$c" = 403 ] || ko "request from the tunnel in local mode: $c"
  ok "local mode: $HOTE_PUBLIC and the tunnel refused (403)"
else
  [ "$c" = 303 ] || ko "$HOTE_PUBLIC answers $c instead of 303 to the sign-in page ($MODE mode)"
  c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: other.example.com' "$BASE/"); [ "$c" = 403 ] || ko "another host name answers $c"
  ok "$MODE mode: $HOTE_PUBLIC leads to the sign-in page, another host name is refused"
fi
c=$(req "$BASE/"); [ "$c" = 303 ] || ko "/ answers $c instead of 303"
grep -qi '^location: /connexion' "$TMP/h" || ko "/ does not redirect to /connexion"
ok "/ without a session: to /connexion"
c=$(req "$BASE/connexion"); [ "$c" = 200 ] || ko "/connexion answers $c"
grep -qi "^content-security-policy: default-src 'none'; script-src 'self'" "$TMP/h" || ko "CSP missing on /connexion"
grep -qi '^cache-control: no-store' "$TMP/h" || ko "no-store missing on /connexion"
grep -qi '^set-cookie: __Host-picsou=.*secure.*httponly.*samesite=lax' "$TMP/h" || ko "session cookie without __Host-, Secure, HttpOnly or Lax"
ok "/connexion : CSP, no-store, cookie __Host- Lax"
for f in /app.css /app.js /sw.js /icon-192.png /icon-512.png /favicon.png /embleme.png /vendor/echarts-6.1.0.min.js /polices/inter-400.woff2; do
  c=$(req "$BASE$f"); [ "$c" = 200 ] || ko "$f answers $c"
done
ok "static files served"
echo '<?php // test' > public/zz-verif-$$.php.bak; c=$(req "$BASE/zz-verif-$$.php.bak"); rm -f public/zz-verif-$$.php.bak
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "a .bak in public/ answers $c"
ok "unlisted file refused ($c)"
# Test session to browse the signed-in screens: written to the production session folder, deleted by the trap on exit.
SESS=$(openssl rand -hex 16); CS=$(openssl rand -hex 32); now=$(date +%s)
sv=$(mariadb -N picsou -e "SELECT session_v FROM usager WHERE id = 1")
# Written by the picsou user (a folder it controls: root never writes there directly).
printf 'uid|i:1;sv|i:%s;depuis|i:%s;auth_le|i:%s;vu|i:%s;csrf|s:64:"%s";' "$sv" "$now" "$now" "$now" "$CS" | runuser -u picsou -- sh -c "umask 077; cat > /var/lib/php/sessions-picsou/sess_$SESS"
K="Cookie: __Host-picsou=$SESS"
for p in / /enveloppes /remplir /saisie /transactions /a-classer /mois '/mois?vue=entrees' '/mois?vue=a-venir' '/mois?vue=tendances' /avoir /journal \
         /admin /admin/reglages "/admin/reglages?avance=1" /admin/enveloppes /admin/budget /admin/comptes /admin/compte/$(mariadb -N picsou -e "SELECT MIN(id) FROM comptes") /admin/regles /admin/recurrences /admin/securite /admin/donnees \
         /enveloppe/$(mariadb -N picsou -e "SELECT categorie_id FROM enveloppes LIMIT 1") /api/flux /api/bilan /api/tendances; do
  c=$(req -H "$K" "$BASE$p"); [ "$c" = 200 ] || ko "$p answers $c ($(head -c 300 "$TMP/b"))"
  grep -qi "^content-security-policy: default-src 'none'" "$TMP/h" || ko "CSP missing on $p"
  grep -qi '^cache-control: no-store' "$TMP/h" || ko "no-store missing on $p"
  grep -qi '^x-content-type-options: nosniff' "$TMP/h" || ko "nosniff missing on $p"
  grep -qi '^referrer-policy: same-origin' "$TMP/h" || ko "Referrer-Policy missing on $p"
  if grep -qi '^content-type: text/html' "$TMP/h"; then ! grep -qiE '<script>|<script [^>]*>[^<]' "$TMP/b" || ko "inline script on $p"; ! grep -q ' style="' "$TMP/b" || ko "style attribute on $p (blocked by the CSP)"; fi
done
ok "signed-in screens: 200, CSP, no-store, nosniff, same-origin, no inline script"
# Old addresses (R-23): 303 to the new location.
for p in /flux:/mois?vue=flux /entrees:/mois?vue=entrees /a-venir:/mois?vue=a-venir /tendances:/mois?vue=tendances /bilans:/mois?vue=flux \
         /valeur-nette:/avoir /dettes:/avoir#dettes /placements:/avoir#placements /synchro:/admin/donnees /plus:/; do
  c=$(req -H "$K" "$BASE${p%%:*}"); [ "$c" = 303 ] || ko "${p%%:*} answers $c instead of 303"
  grep -qiF "location: ${p#*:}" "$TMP/h" || ko "${p%%:*} does not redirect to ${p#*:}"
done
ok "old addresses: 303 to Mois, Avoir or Données"
c=$(req -H "$K" -X POST -d 'action=ignorer' "$BASE/transaction/1"); [ "$c" = 403 ] || ko "change without a CSRF token: $c"
c=$(req -H "$K" -H "X-CSRF: $CS" -H 'Origin: https://ailleurs.example' -X POST "$BASE/api/saisie"); [ "$c" = 403 ] || ko "foreign Origin accepted: $c"
c=$(req -H "$K" "$BASE/deconnexion"); [ "$c" = 404 ] || ko "sign-out through GET: $c"
ok "without CSRF token: 403; foreign Origin: 403; no change through GET"
erreurs_apres=$(wc -l < /var/log/php/picsou-error.log)
[ "$erreurs_apres" = "$erreurs_avant" ] || ko "new PHP errors: $(tail -n $((erreurs_apres - erreurs_avant)) /var/log/php/picsou-error.log | head -5)"
ok "no PHP errors"

echo "All good."
