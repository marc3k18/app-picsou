-- Picsou R-48 : objectif simple sur un compte d'épargne (cible et date, facultatifs). Aucun virement automatique.
-- Conséquence : deux colonnes de plus dans comptes, vides. Retour arrière : ALTER TABLE comptes DROP COLUMN cible_cents, DROP COLUMN cible_date.
ALTER TABLE comptes ADD COLUMN cible_cents BIGINT NULL, ADD COLUMN cible_date DATE NULL;
