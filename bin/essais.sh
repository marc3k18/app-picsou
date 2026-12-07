#!/bin/bash
# Essais du code de Picsou : syntaxe, tests (calculs, puis intégration sur une base d'essai neuve), versions, valeurs codées en dur.
# Lancé par « projet-git commit picsou » et « projet-git publier picsou » dans la copie de travail (/root/travail/picsou).
# Ne teste que les fichiers du dossier où il se trouve : aucune requête sur l'application en ligne, et la vraie base
# « picsou » n'est jamais touchée (bases jetables picsou_essai et picsou_essai_restauration, recréées à chaque fois).
# La vérification de l'application en ligne, c'est bin/verifier.sh, après la publication.
# Usage (en root) : bash bin/essais.sh   (finit par « Essais réussis. », code de sortie non nul au premier échec)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  ÉCHEC %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || ko "à lancer en root (base d'essai)"

echo "1. Syntaxe"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "aucun fichier PHP trouvé"
ok "php -l sur $n fichiers"
command -v node >/dev/null || ko "node absent : installe le paquet nodejs pour vérifier le JavaScript"
for f in public/*.js; do node --check "$f" 2>/dev/null || ko "syntaxe JavaScript : $f"; done
ok "node --check sur les fichiers JavaScript"

echo "2. Tests"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai; CREATE DATABASE picsou_essai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; DROP DATABASE IF EXISTS picsou_essai_restauration; CREATE DATABASE picsou_essai_restauration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || ko "base d'essai"
bash bin/migrer.sh picsou_essai >/dev/null || ko "migrations rejouées depuis une base vide"
ok "migrations rejouées depuis une base vide"
out=$(PICSOU_ESSAI=1 php tests/run.php 2>&1) || ko "tests : $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "avertissement PHP pendant les tests : $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "tests : $(printf '%s\n' "$out" | tail -1)"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai_restauration"

echo "3. Versions"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION introuvable"
grep -qF "['$ver'," src/changelog.php || ko "le journal n'a pas d'entrée pour $ver"
[ "$(grep -oP "^\s*\['\K[0-9.]+" src/changelog.php | head -1)" = "$ver" ] || ko "l'entrée la plus récente du journal n'est pas $ver"
grep -qF "picsou-v$ver'" public/sw.js || ko "le CACHE de public/sw.js n'est pas picsou-v$ver"
grep -qF "/app.css?v=$ver'" public/sw.js && grep -qF "/app.js?v=$ver'" public/sw.js || ko "public/sw.js ne liste pas app.css et app.js en version $ver"
ok "APP_VERSION, journal et service worker : $ver"

echo "4. Aucune valeur codée en dur"
out=$(php bin/nombres.php) || ko "nombres dans src/ : $out"
ok "$out"

echo "Essais réussis."
