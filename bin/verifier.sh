#!/bin/bash
# Vérification avant chaque commit de Picsou. Doit finir par « Tout est beau. ». Lancé en root (base d'essai et session de test).
# 1 syntaxe, 2 tests (calculs, puis intégration sur une base d'essai neuve), 3 copies, 4 versions, 5 nombres codés en dur,
# 6 tirets longs et moyens, 7 fumée sur Apache local (accès, CSRF, en-têtes et CSP sur chaque route, erreurs PHP).
set -u
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
H="Host: picsou.interne"
TMP=$(mktemp -d)
SESS=""
nettoyer() { rm -rf "$TMP"; [ -n "$SESS" ] && runuser -u picsou -- rm -f "/var/lib/php/sessions-picsou/sess_$SESS"; }
trap nettoyer EXIT
ok() { echo "  ok    $*"; }
ko() { echo "  ÉCHEC $*" >&2; exit 1; }
req() { curl -s -m 20 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$H" "$@"; }

echo "1. Syntaxe"
n=0
while IFS= read -r -d '' f; do out=$(php -l "$f" 2>&1) || ko "$f : $out"; n=$((n + 1)); done < <(find public src bin tests -name '*.php' -print0)
ok "php -l sur $n fichiers"
if command -v node >/dev/null; then for f in public/*.js; do node --check "$f" || ko "$f"; done; ok "node --check"; else echo "  (node absent : syntaxe JavaScript non vérifiée par un outil)"; fi

echo "2. Tests"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai; CREATE DATABASE picsou_essai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; DROP DATABASE IF EXISTS picsou_essai_restauration; CREATE DATABASE picsou_essai_restauration CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || ko "base d'essai"
bin/migrer.sh picsou_essai >/dev/null || ko "migrations rejouées depuis une base vide"
ok "migrations rejouées depuis une base vide"
PICSOU_ESSAI=1 php tests/run.php > "$TMP/t" 2>&1 || ko "tests : $(cat "$TMP/t")"
ok "tests : $(tail -1 "$TMP/t")"
mariadb -e "DROP DATABASE IF EXISTS picsou_essai_restauration"
# Contrôle seulement : ce script n'applique jamais de migration sur la base réelle (R-31).
attente=""
for f in db/migrations/[0-9][0-9][0-9][0-9]-*.sql; do
  v=$((10#$(basename "$f" | cut -c1-4)))
  [ -n "$(mariadb -N picsou -e "SELECT version FROM schema_migrations WHERE version=$v")" ] || attente="$attente $(basename "$f")"
done
[ -z "$attente" ] || ko "migration en attente :$attente. Lance bin/migrer.sh picsou après accord de Marc"
ok "base picsou à jour (contrôle, rien d'appliqué)"

echo "3. Aucune copie dans l'app"
bak=$(find public src bin db tests -name '*.bak*' -o -name '*~' -o -name '*.orig' | head -1)
[ -z "$bak" ] || ko "copie trouvée : $bak (git sert d'historique)"
ok "aucune copie"

echo "4. Versions"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION introuvable"
grep -qF "['$ver'," src/changelog.php || ko "le journal n'a pas d'entrée pour $ver"
[ "$(grep -oP "^\s*\['\K[0-9.]+" src/changelog.php | head -1)" = "$ver" ] || ko "l'entrée la plus récente du journal n'est pas $ver"
grep -qF "picsou-v$ver'" public/sw.js || ko "le CACHE de public/sw.js n'est pas picsou-v$ver"
grep -qF "/app.css?v=$ver'" public/sw.js && grep -qF "/app.js?v=$ver'" public/sw.js || ko "public/sw.js ne liste pas app.css et app.js en version $ver"
ok "APP_VERSION, journal et service worker : $ver"

echo "5. Aucune valeur codée en dur"
php bin/nombres.php > "$TMP/n" || ko "nombres dans src/ : $(cat "$TMP/n")"
ok "$(cat "$TMP/n")"

echo "6. Aucun tiret long ni moyen"
t=$(grep -rlP '\x{2013}|\x{2014}' --include='*' public src bin db docs tests README.md 2>/dev/null | grep -v vendor | head -3)
[ -z "$t" ] || ko "tiret long ou moyen dans : $t"
ok "aucun tiret long ni moyen"

echo "7. Fumée sur Apache local"
erreurs_avant=$(wc -l < /var/log/php/picsou-error.log)
c=$(req "$BASE/sante"); [ "$c" = 200 ] && [ "$(cat "$TMP/b")" = ok ] || ko "/sante répond $c"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante envoie un cookie"
ok "/sante répond ok, sans cookie"
MODE=$(grep -oP '^ACCES_MODE=\K.*' /etc/picsou/picsou.env)
c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: picsou.kaifi.ca' "$BASE/")
if [ "$MODE" = local ]; then
  [ "$c" = 403 ] || ko "picsou.kaifi.ca répond $c au lieu de 403 (mode local)"
  c=$(req -H 'CF-Connecting-IP: 203.0.113.5' "$BASE/connexion"); [ "$c" = 403 ] || ko "requête venue du tunnel en mode local : $c"
  ok "mode local : picsou.kaifi.ca et le tunnel refusés (403)"
else
  [ "$c" = 303 ] || ko "picsou.kaifi.ca répond $c au lieu de 303 vers la connexion (mode $MODE)"
  c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: autre.kaifi.ca' "$BASE/"); [ "$c" = 403 ] || ko "un autre nom répond $c"
  ok "mode $MODE : picsou.kaifi.ca mène à la connexion, un autre nom est refusé"
fi
c=$(req "$BASE/"); [ "$c" = 303 ] || ko "/ répond $c au lieu de 303"
grep -qi '^location: /connexion' "$TMP/h" || ko "/ ne redirige pas vers /connexion"
ok "/ sans session : vers /connexion"
c=$(req "$BASE/connexion"); [ "$c" = 200 ] || ko "/connexion répond $c"
grep -qi "^content-security-policy: default-src 'none'; script-src 'self'" "$TMP/h" || ko "CSP absente sur /connexion"
grep -qi '^cache-control: no-store' "$TMP/h" || ko "no-store absent sur /connexion"
grep -qi '^set-cookie: __Host-picsou=.*secure.*httponly.*samesite=lax' "$TMP/h" || ko "cookie de session sans __Host-, Secure, HttpOnly ou Lax"
ok "/connexion : CSP, no-store, cookie __Host- Lax"
for f in /app.css /app.js /sw.js /icon-192.png /icon-512.png /favicon.png /embleme.png /vendor/echarts-6.1.0.min.js /polices/inter-400.woff2; do
  c=$(req "$BASE$f"); [ "$c" = 200 ] || ko "$f répond $c"
done
ok "fichiers statiques servis"
echo '<?php // essai' > public/zz-verif-$$.php.bak; c=$(req "$BASE/zz-verif-$$.php.bak"); rm -f public/zz-verif-$$.php.bak
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "un .bak dans public/ répond $c"
ok "fichier non autorisé refusé ($c)"
# Session de test pour parcourir les écrans connectés : écrite dans le dossier de sessions de production, supprimée par le trap à la sortie.
SESS=$(openssl rand -hex 16); CS=$(openssl rand -hex 32); now=$(date +%s)
sv=$(mariadb -N picsou -e "SELECT session_v FROM usager WHERE id = 1")
# Écrit par l'usager picsou (dossier qu'il contrôle : root n'y écrit jamais directement).
printf 'uid|i:1;sv|i:%s;depuis|i:%s;auth_le|i:%s;vu|i:%s;csrf|s:64:"%s";' "$sv" "$now" "$now" "$now" "$CS" | runuser -u picsou -- sh -c "umask 077; cat > /var/lib/php/sessions-picsou/sess_$SESS"
K="Cookie: __Host-picsou=$SESS"
for p in / /enveloppes /remplir /saisie /transactions /a-classer /mois '/mois?vue=entrees' '/mois?vue=a-venir' '/mois?vue=tendances' /avoir /journal \
         /admin /admin/reglages "/admin/reglages?avance=1" /admin/enveloppes /admin/budget /admin/comptes /admin/compte/$(mariadb -N picsou -e "SELECT MIN(id) FROM comptes") /admin/regles /admin/recurrences /admin/securite /admin/donnees \
         /enveloppe/$(mariadb -N picsou -e "SELECT categorie_id FROM enveloppes LIMIT 1") /api/flux /api/bilan /api/tendances; do
  c=$(req -H "$K" "$BASE$p"); [ "$c" = 200 ] || ko "$p répond $c ($(head -c 300 "$TMP/b"))"
  grep -qi "^content-security-policy: default-src 'none'" "$TMP/h" || ko "CSP absente sur $p"
  grep -qi '^cache-control: no-store' "$TMP/h" || ko "no-store absent sur $p"
  grep -qi '^x-content-type-options: nosniff' "$TMP/h" || ko "nosniff absent sur $p"
  grep -qi '^referrer-policy: same-origin' "$TMP/h" || ko "Referrer-Policy absent sur $p"
  if grep -qi '^content-type: text/html' "$TMP/h"; then ! grep -qiE '<script>|<script [^>]*>[^<]' "$TMP/b" || ko "script en ligne sur $p"; ! grep -q ' style="' "$TMP/b" || ko "attribut style sur $p (bloqué par la CSP)"; fi
done
ok "écrans connectés : 200, CSP, no-store, nosniff, same-origin, aucun script en ligne"
# Anciennes adresses (R-23) : 303 vers la nouvelle place.
for p in /flux:/mois?vue=flux /entrees:/mois?vue=entrees /a-venir:/mois?vue=a-venir /tendances:/mois?vue=tendances /bilans:/mois?vue=flux \
         /valeur-nette:/avoir /dettes:/avoir#dettes /placements:/avoir#placements /synchro:/admin/donnees /plus:/; do
  c=$(req -H "$K" "$BASE${p%%:*}"); [ "$c" = 303 ] || ko "${p%%:*} répond $c au lieu de 303"
  grep -qiF "location: ${p#*:}" "$TMP/h" || ko "${p%%:*} ne redirige pas vers ${p#*:}"
done
ok "anciennes adresses : 303 vers Mois, Avoir ou Synchro et données"
c=$(req -H "$K" -X POST -d 'action=ignorer' "$BASE/transaction/1"); [ "$c" = 403 ] || ko "modification sans jeton CSRF : $c"
c=$(req -H "$K" -H "X-CSRF: $CS" -H 'Origin: https://ailleurs.example' -X POST "$BASE/api/saisie"); [ "$c" = 403 ] || ko "Origin étrangère acceptée : $c"
c=$(req -H "$K" "$BASE/deconnexion"); [ "$c" = 404 ] || ko "déconnexion par GET : $c"
ok "sans jeton CSRF : 403; Origin étrangère : 403; aucune modification par GET"
erreurs_apres=$(wc -l < /var/log/php/picsou-error.log)
[ "$erreurs_apres" = "$erreurs_avant" ] || ko "nouvelles erreurs PHP : $(tail -n $((erreurs_apres - erreurs_avant)) /var/log/php/picsou-error.log | head -5)"
ok "aucune erreur PHP"

echo "Tout est beau."
