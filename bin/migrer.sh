#!/bin/bash
# Applique les migrations de db/migrations dans l'ordre, en root par le socket (le compte de l'app n'a pas de DDL).
# Usage : bin/migrer.sh [base]   (défaut : picsou). Refuse si une migration déjà appliquée a changé (somme de contrôle).
set -euo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-picsou}"
[[ "$BASE" =~ ^[a-z_]+$ ]] || { echo "Nom de base invalide."; exit 1; }
existe=$(mariadb -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$BASE' AND table_name='schema_migrations'")
for f in db/migrations/[0-9][0-9][0-9][0-9]-*.sql; do
  v=$((10#$(basename "$f" | cut -c1-4)))
  somme=$(sha256sum "$f" | cut -d' ' -f1)
  if [ "$existe" = 1 ]; then
    deja=$(mariadb -N "$BASE" -e "SELECT somme FROM schema_migrations WHERE version=$v")
    if [ -n "$deja" ]; then
      [ "$deja" = "$somme" ] || { echo "ÉCHEC : $f a changé depuis son application."; exit 1; }
      continue
    fi
  fi
  echo "Application de $f"
  mariadb "$BASE" < "$f"
  existe=1
  mariadb "$BASE" -e "INSERT INTO schema_migrations (version, nom, somme, applique_le) VALUES ($v, '$(basename "$f")', '$somme', UTC_TIMESTAMP())"
done
echo "Base $BASE à jour."
