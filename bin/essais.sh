#!/bin/bash
# Picsou test suite: syntax, tests (pure calculations, then integration on a fresh test database), versions, hard-coded values.
# Run before every commit and every deployment, from a working copy of the repository.
# Only tests the files of the folder it lives in: no request to the live application, and the real "picsou"
# database is never touched (throwaway databases picsou_essai and picsou_essai_restauration, recreated every time).
# Checking the live application is bin/verifier.sh, after deployment.
# Usage (as root): bash bin/essais.sh   (ends with "All tests passed.", non-zero exit code on the first failure)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  FAIL  %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || ko "must run as root (test database)"

echo "1. Syntax"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "no PHP file found"
ok "php -l on $n files"
command -v node >/dev/null || ko "node missing: install the nodejs package to check the JavaScript"
for f in public/*.js; do node --check "$f" 2>/dev/null || ko "JavaScript syntax: $f"; done
ok "node --check on the JavaScript files"

echo "2. Tests"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai; CREATE DATABASE picsou_essai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; DROP DATABASE IF EXISTS picsou_essai_restauration; CREATE DATABASE picsou_essai_restauration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || ko "test database"
bash bin/migrer.sh picsou_essai >/dev/null || ko "migrations replayed on an empty database"
ok "migrations replayed on an empty database"
out=$(PICSOU_ESSAI=1 php tests/run.php 2>&1) || ko "tests: $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "PHP warning during the tests: $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "tests: $(printf '%s\n' "$out" | tail -1)"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai_restauration"

echo "3. Versions"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION not found"
grep -qF "['$ver'," src/changelog.php || ko "the changelog has no entry for $ver"
[ "$(grep -oP "^\s*\['\K[0-9.]+" src/changelog.php | head -1)" = "$ver" ] || ko "the most recent changelog entry is not $ver"
grep -qF "picsou-v$ver'" public/sw.js || ko "the CACHE in public/sw.js is not picsou-v$ver"
grep -qF "/app.css?v=$ver'" public/sw.js && grep -qF "/app.js?v=$ver'" public/sw.js || ko "public/sw.js does not list app.css and app.js at version $ver"
ok "APP_VERSION, changelog and service worker: $ver"

echo "4. No hard-coded values"
out=$(php bin/nombres.php) || ko "numbers in src/: $out"
ok "$out"

echo "All tests passed."
