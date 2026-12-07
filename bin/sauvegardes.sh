#!/bin/bash
# Picsou: weekly (4) and monthly (6) copies of the daily database dump (expected in SAUVEGARDE_SRC, 7 days kept by the dump job).
# Run as root by /etc/cron.d/picsou (after the dump). Writes its status to /etc/picsou/sauvegardes.json (a root folder, never storage/,
# which the picsou user controls: a symbolic link there could make root write elsewhere).
# Encrypted off-server copies (R-12): if SAUVEGARDE_CLE_AGE (the owner's age public key, "age1...") and SAUVEGARDE_DESTINATION
# (an off-server folder, already mounted) are set in /etc/picsou/picsou.env and the age tool is installed, every weekly
# and monthly copy is encrypted to the destination (".sql.gz.age"). Otherwise: inactive, nothing leaves the server.
# Test variables (tests only): PICSOU_ENV, SAUVEGARDE_SRC, SAUVEGARDE_ETAT.
# The status strings below are read by the app and the tests: keep them as they are.
set -euo pipefail
SRC=${SAUVEGARDE_SRC:-/var/backups/apps/picsou}
ENVF=${PICSOU_ENV:-/etc/picsou/picsou.env}
ETAT=${SAUVEGARDE_ETAT:-/etc/picsou/sauvegardes.json}
umask 077
mkdir -p "$SRC/hebdo" "$SRC/mensuel"
dernier=$(ls -t "$SRC"/picsou-*.sql.gz 2>/dev/null | head -1 || true)
if [ -n "$dernier" ]; then
  [ "$(date +%u)" = 7 ] && cp -p "$dernier" "$SRC/hebdo/picsou-$(date +%F).sql.gz"
  [ "$(date +%d)" = 01 ] && cp -p "$dernier" "$SRC/mensuel/picsou-$(date +%Y-%m).sql.gz"
  { ls -t "$SRC"/hebdo/*.sql.gz 2>/dev/null || true; } | tail -n +5 | xargs -r rm -f
  { ls -t "$SRC"/mensuel/*.sql.gz 2>/dev/null || true; } | tail -n +7 | xargs -r rm -f
fi

# Read both values without executing the environment file.
val() { grep -m1 "^$1=" "$ENVF" 2>/dev/null | cut -d= -f2- | tr -d '[:space:]' || true; }
CLE=$(val SAUVEGARDE_CLE_AGE)
DEST=$(val SAUVEGARDE_DESTINATION)
chiffre="inactif (clé ou destination vide dans picsou.env)"
if [ -n "$CLE" ] && [ -n "$DEST" ]; then
  if ! command -v age >/dev/null; then chiffre="en attente : l'outil age n'est pas installé"
  elif ! [[ "$CLE" =~ ^age1[0-9a-z]{58}$ ]]; then chiffre="erreur : SAUVEGARDE_CLE_AGE n'est pas une clé publique age"
  elif ! [ -d "$DEST" ] || [[ "$DEST" != /* ]]; then chiffre="erreur : la destination $DEST n'est pas un dossier accessible"
  else
    n=0
    for sous in hebdo mensuel; do
      mkdir -p "$DEST/$sous"
      for f in "$SRC/$sous"/*.sql.gz; do
        [ -e "$f" ] || continue
        cible="$DEST/$sous/$(basename "$f").age"
        [ -e "$cible" ] && continue
        age -r "$CLE" -o "$cible.tmp" "$f" && mv "$cible.tmp" "$cible" && n=$((n + 1))
      done
    done
    # Same number of copies as on the server.
    { ls -t "$DEST"/hebdo/*.age 2>/dev/null || true; } | tail -n +5 | xargs -r rm -f
    { ls -t "$DEST"/mensuel/*.age 2>/dev/null || true; } | tail -n +7 | xargs -r rm -f
    chiffre="ok : $n nouvelle(s) copie(s) chiffrée(s) le $(date +%F)"
  fi
fi

q() { { ls $1 2>/dev/null || true; } | wc -l; }
d() { { ls -t $1 2>/dev/null || true; } | head -1 | xargs -r stat -c %y | cut -c1-16; }
printf '{"quotidiens":"%s (dernier : %s)","hebdomadaires":"%s","mensuels":"%s","chiffrement hors du serveur":"%s"}\n' \
  "$(q "$SRC/picsou-*.sql.gz")" "$(d "$SRC/picsou-*.sql.gz")" "$(q "$SRC/hebdo/*.sql.gz")" "$(q "$SRC/mensuel/*.sql.gz")" "$chiffre" > "$ETAT.tmp"
install -o root -g picsou -m 640 "$ETAT.tmp" "$ETAT"
rm -f "$ETAT.tmp"
