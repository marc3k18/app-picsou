#!/bin/bash
# Picsou : copies hebdomadaires (4) et mensuelles (6) du dump quotidien fait par /opt/kaifi/bin/sauvegarde-bd (7 jours).
# Lancé en root par /etc/cron.d/picsou (après le dump). Écrit l'état dans /etc/picsou/sauvegardes.json (dossier de root, jamais dans storage/,
# que l'usager picsou contrôle : un lien symbolique y ferait écrire root ailleurs).
# Copies chiffrées hors du serveur (R-12) : si SAUVEGARDE_CLE_AGE (clé publique age de Marc, « age1... ») et SAUVEGARDE_DESTINATION
# (dossier hors du serveur, déjà monté) sont remplis dans /etc/picsou/picsou.env et que l'outil age est installé, chaque copie
# hebdomadaire et mensuelle est chiffrée vers la destination (« .sql.gz.age »). Sinon : inactif, rien ne sort du serveur.
# Variables d'essai (tests seulement) : PICSOU_ENV, SAUVEGARDE_SRC, SAUVEGARDE_ETAT.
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

# Lecture des deux valeurs sans exécuter le fichier d'environnement.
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
    # Même nombre de copies que sur le serveur.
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
