-- Picsou : relevés de placement (valeur, cotisations, rendements publiés) et régime du compte (REER, RPDB, REEE, CELI).
ALTER TABLE comptes ADD COLUMN regime VARCHAR(12) NULL AFTER type;
CREATE TABLE releves_placement (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compte_id           INT UNSIGNED NOT NULL,
  date_debut          DATE NULL,
  date_fin            DATE NOT NULL,
  valeur_debut_cents  BIGINT NULL,
  cotisations_cents   BIGINT NULL,
  retraits_cents      BIGINT NULL,
  valeur_fin_cents    BIGINT NOT NULL,
  cout_cents          BIGINT NULL,
  taux                TEXT NULL,
  source              VARCHAR(120) NOT NULL DEFAULT '',
  cree_le             DATETIME NOT NULL,
  UNIQUE KEY (compte_id, date_fin),
  FOREIGN KEY (compte_id) REFERENCES comptes(id)
) ENGINE=InnoDB;
