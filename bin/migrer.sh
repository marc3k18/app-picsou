#!/bin/bash
# Applies the migrations in db/migrations in order, as root through the socket (the app's account has no DDL rights).
# Usage: bin/migrer.sh [database]   (default: picsou). Refuses if an already applied migration has changed (checksum).
set -euo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-picsou}"
[[ "$BASE" =~ ^[a-z_]+$ ]] || { echo "Invalid database name."; exit 1; }
existe=$(mariadb -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$BASE' AND table_name='schema_migrations'")
for f in db/migrations/[0-9][0-9][0-9][0-9]-*.sql; do
  v=$((10#$(basename "$f" | cut -c1-4)))
  somme=$(sha256sum "$f" | cut -d' ' -f1)
  if [ "$existe" = 1 ]; then
    deja=$(mariadb -N "$BASE" -e "SELECT somme FROM schema_migrations WHERE version=$v")
    if [ -n "$deja" ]; then
      [ "$deja" = "$somme" ] || { echo "FAIL: $f changed after it was applied."; exit 1; }
      continue
    fi
  fi
  echo "Applying $f"
  mariadb "$BASE" < "$f"
  existe=1
  mariadb "$BASE" -e "INSERT INTO schema_migrations (version, nom, somme, applique_le) VALUES ($v, '$(basename "$f")', '$somme', UTC_TIMESTAMP())"
done
echo "Database $BASE is up to date."
