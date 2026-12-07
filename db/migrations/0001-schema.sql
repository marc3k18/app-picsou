-- Picsou : schéma de départ (version 1).
-- Montants : BIGINT en cents, signés (négatif = sortie). Jour d'une transaction : DATE. Horodatage technique : DATETIME en UTC.
-- Aucune suppression physique des transactions : les états disent ce qui compte.

CREATE TABLE schema_migrations (
  version    INT UNSIGNED PRIMARY KEY,
  nom        VARCHAR(120) NOT NULL,
  somme      CHAR(64) NOT NULL,
  applique_le DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE reglages (
  cle         VARCHAR(60) PRIMARY KEY,
  valeur      VARCHAR(255) NOT NULL,
  type        ENUM('entier','montant','pourcent','bool','texte','choix','jour_semaine','heure') NOT NULL,
  minimum     BIGINT NULL,
  maximum     BIGINT NULL,
  choix       VARCHAR(255) NULL,
  defaut      VARCHAR(255) NOT NULL,
  groupe      VARCHAR(40) NOT NULL,
  ordre       INT NOT NULL DEFAULT 0,
  libelle     VARCHAR(120) NOT NULL,
  description VARCHAR(500) NOT NULL,
  modifie_le  DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE journal_modifs (
  id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  le        DATETIME NOT NULL,
  quoi      VARCHAR(60) NOT NULL,
  objet     VARCHAR(120) NOT NULL,
  avant     TEXT NULL,
  apres     TEXT NULL,
  KEY (le)
) ENGINE=InnoDB;

-- Connexion -----------------------------------------------------------------
CREATE TABLE usager (
  id         INT UNSIGNED PRIMARY KEY,
  nom        VARCHAR(60) NOT NULL,
  mdp_hash   VARCHAR(255) NULL,
  session_v  INT UNSIGNED NOT NULL DEFAULT 1,
  cree_le    DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE cles_acces (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cred_id     VARCHAR(255) NOT NULL UNIQUE,
  public_key  TEXT NOT NULL,
  alg         INT NOT NULL,
  sign_count  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  nom         VARCHAR(80) NOT NULL,
  cree_le     DATETIME NOT NULL,
  utilise_le  DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE jetons_inscription (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  hash       CHAR(64) NOT NULL UNIQUE,
  expire_le  DATETIME NOT NULL,
  utilise_le DATETIME NULL,
  cree_le    DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE tentatives (
  id       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  le       DATETIME NOT NULL,
  methode  ENUM('cle','mdp','inscription','reconfirmer') NOT NULL,
  ok       TINYINT(1) NOT NULL,
  detail   VARCHAR(120) NULL,
  KEY (le)
) ENGINE=InnoDB;

-- Comptes et soldes -----------------------------------------------------------
CREATE TABLE comptes (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom                VARCHAR(80) NOT NULL,
  institution        VARCHAR(60) NOT NULL DEFAULT '',
  type               ENUM('cheque','epargne','carte','pret','autre') NOT NULL,
  derniers4          CHAR(4) NULL,
  hunch_id           VARCHAR(80) NULL UNIQUE,
  inclus_disponible  TINYINT(1) NOT NULL DEFAULT 0,
  suivi              TINYINT(1) NOT NULL DEFAULT 1,
  ordre              INT NOT NULL DEFAULT 0,
  ancre_solde_cents  BIGINT NULL,
  ancre_date         DATE NULL,
  dette_taux_pb      INT NULL,
  dette_min_cents    BIGINT NULL,
  dette_jour         TINYINT NULL,
  archive            TINYINT(1) NOT NULL DEFAULT 0,
  CHECK (derniers4 IS NULL OR derniers4 REGEXP '^[0-9]{4}$')
) ENGINE=InnoDB;

CREATE TABLE soldes (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compte_id         INT UNSIGNED NOT NULL,
  rapporte_le       DATETIME NOT NULL,
  date_solde        DATE NOT NULL,
  solde_cents       BIGINT NOT NULL,
  attendu_cents     BIGINT NULL,
  ecart_cents       BIGINT NULL,
  etat_connexion    VARCHAR(40) NULL,
  synchro_banque_le DATETIME NULL,
  concilie          TINYINT(1) NOT NULL DEFAULT 0,
  depart            TINYINT(1) NOT NULL DEFAULT 0,
  annule            TINYINT(1) NOT NULL DEFAULT 0,
  import_id         BIGINT UNSIGNED NULL,
  KEY (compte_id, rapporte_le),
  FOREIGN KEY (compte_id) REFERENCES comptes(id)
) ENGINE=InnoDB;

-- Catégories, enveloppes, budget ---------------------------------------------
CREATE TABLE categories (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom      VARCHAR(60) NOT NULL UNIQUE,
  groupe   ENUM('revenu','fixe','dette','enveloppe','variable','epargne') NOT NULL,
  couleur  CHAR(7) NOT NULL DEFAULT '#5B6474',
  ordre    INT NOT NULL DEFAULT 0,
  archive  TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE enveloppes (
  categorie_id INT UNSIGNED PRIMARY KEY,
  periode      ENUM('mois','annee') NOT NULL DEFAULT 'mois',
  report       TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (categorie_id) REFERENCES categories(id)
) ENGINE=InnoDB;

-- Seule source du prévu. periode = 'AAAA-MM' (mensuel) ou 'AAAA' (enveloppe annuelle).
CREATE TABLE budget (
  categorie_id  INT UNSIGNED NOT NULL,
  periode       VARCHAR(7) NOT NULL,
  montant_cents BIGINT NOT NULL,
  confirme_le   DATETIME NULL,
  PRIMARY KEY (categorie_id, periode),
  FOREIGN KEY (categorie_id) REFERENCES categories(id),
  CHECK (montant_cents >= 0)
) ENGINE=InnoDB;

-- Remplir : une seule fois par revenu (clé unique).
CREATE TABLE remplissages (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id  BIGINT UNSIGNED NOT NULL UNIQUE,
  periode         VARCHAR(7) NOT NULL,
  cree_le         DATETIME NOT NULL,
  annule_le       DATETIME NULL
) ENGINE=InnoDB;

-- Ajustements et transferts entre enveloppes (somme nulle pour un transfert). Les reports ne sont jamais stockés.
CREATE TABLE mouvements_enveloppe (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type           ENUM('ajustement','transfert') NOT NULL,
  categorie_id   INT UNSIGNED NOT NULL,
  periode        VARCHAR(7) NOT NULL,
  montant_cents  BIGINT NOT NULL,
  groupe_id      CHAR(32) NULL,
  remplissage_id INT UNSIGNED NULL,
  note           VARCHAR(200) NULL,
  cree_le        DATETIME NOT NULL,
  annule_le      DATETIME NULL,
  KEY (categorie_id, periode),
  FOREIGN KEY (categorie_id) REFERENCES categories(id)
) ENGINE=InnoDB;

-- Imports ---------------------------------------------------------------------
CREATE TABLE imports (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empreinte_fichier CHAR(64) NOT NULL,
  source           VARCHAR(20) NOT NULL,
  recu_le          DATETIME NOT NULL,
  debut            DATE NULL,
  fin              DATE NULL,
  lues             INT NOT NULL DEFAULT 0,
  ajoutees         INT NOT NULL DEFAULT 0,
  mises_a_jour     INT NOT NULL DEFAULT 0,
  quarantaine      INT NOT NULL DEFAULT 0,
  disparues        INT NOT NULL DEFAULT 0,
  jumelees         INT NOT NULL DEFAULT 0,
  statut           ENUM('ok','annule') NOT NULL DEFAULT 'ok',
  rapport          TEXT NULL,
  annule_le        DATETIME NULL,
  KEY (empreinte_fichier)
) ENGINE=InnoDB;

-- Refus enregistrés (fichier invalide) : aucune écriture ailleurs.
CREATE TABLE imports_refuses (
  id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  le        DATETIME NOT NULL,
  empreinte CHAR(64) NOT NULL,
  raison    VARCHAR(500) NOT NULL
) ENGINE=InnoDB;

-- Transactions -------------------------------------------------------------------
CREATE TABLE transactions (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  compte_id        INT UNSIGNED NULL,
  mode             ENUM('carte','comptant','banque') NOT NULL,
  date_tx          DATE NOT NULL,
  date_achat       DATE NULL,
  montant_cents    BIGINT NOT NULL,
  marchand_brut    VARCHAR(200) NOT NULL DEFAULT '',
  marchand         VARCHAR(120) NOT NULL DEFAULT '',
  note             VARCHAR(300) NULL,
  nature           ENUM('depense','revenu','virement','paiement_carte','remboursement') NOT NULL,
  categorie_id     INT UNSIGNED NULL,
  source           ENUM('manuelle','hunch','csv') NOT NULL,
  hunch_id         VARCHAR(120) NULL UNIQUE,
  categorie_hunch  VARCHAR(80) NULL,
  empreinte        CHAR(64) NULL,
  etat_banque      ENUM('en_attente','comptee','disparue') NOT NULL DEFAULT 'comptee',
  etat_classement  ENUM('a_classer','classee') NOT NULL DEFAULT 'a_classer',
  etat_vie         ENUM('active','absorbee','ignoree','quarantaine') NOT NULL DEFAULT 'active',
  doublon_de       BIGINT UNSIGNED NULL,
  lien_virement_id BIGINT UNSIGNED NULL,
  ventilee         TINYINT(1) NOT NULL DEFAULT 0,
  a_revoir         TINYINT(1) NOT NULL DEFAULT 0,
  cle_client       CHAR(36) NULL UNIQUE,
  import_id        BIGINT UNSIGNED NULL,
  vu_import_id     BIGINT UNSIGNED NULL,
  cree_le          DATETIME NOT NULL,
  modifie_le       DATETIME NOT NULL,
  KEY (date_tx),
  KEY (empreinte),
  KEY (compte_id, date_tx),
  FOREIGN KEY (compte_id) REFERENCES comptes(id),
  FOREIGN KEY (categorie_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE ventilations (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_id BIGINT UNSIGNED NOT NULL,
  categorie_id   INT UNSIGNED NOT NULL,
  montant_cents  BIGINT NOT NULL,
  KEY (transaction_id),
  FOREIGN KEY (transaction_id) REFERENCES transactions(id),
  FOREIGN KEY (categorie_id) REFERENCES categories(id)
) ENGINE=InnoDB;

-- Jumelage : une ligne importée (qui fait foi) absorbe une ou plusieurs saisies.
CREATE TABLE jumelages (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  importee_id BIGINT UNSIGNED NOT NULL,
  saisie_id   BIGINT UNSIGNED NOT NULL,
  auto        TINYINT(1) NOT NULL,
  avant       TEXT NOT NULL,
  cree_le     DATETIME NOT NULL,
  annule_le   DATETIME NULL,
  KEY (importee_id),
  KEY (saisie_id)
) ENGINE=InnoDB;

CREATE TABLE refus_jumelage (
  importee_id BIGINT UNSIGNED NOT NULL,
  saisie_id   BIGINT UNSIGNED NOT NULL,
  le          DATETIME NOT NULL,
  PRIMARY KEY (importee_id, saisie_id)
) ENGINE=InnoDB;

-- Historique des modifications faites par un import (annulation exacte).
CREATE TABLE historique (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  import_id  BIGINT UNSIGNED NOT NULL,
  table_nom  VARCHAR(40) NOT NULL,
  ligne_id   BIGINT UNSIGNED NOT NULL,
  action     ENUM('ajout','modif') NOT NULL,
  avant      TEXT NULL,
  le         DATETIME NOT NULL,
  KEY (import_id)
) ENGINE=InnoDB;

-- Règles de classement --------------------------------------------------------------
CREATE TABLE regles (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom              VARCHAR(80) NOT NULL,
  marchand_contient VARCHAR(80) NOT NULL DEFAULT '',
  montant_min_cents BIGINT NULL,
  montant_max_cents BIGINT NULL,
  compte_id        INT UNSIGNED NULL,
  action           ENUM('categorie','demander','nature') NOT NULL,
  categorie_id     INT UNSIGNED NULL,
  nature           ENUM('depense','revenu','virement','paiement_carte','remboursement') NULL,
  priorite         INT NOT NULL DEFAULT 100,
  actif            TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Récurrences (factures, abonnements, revenus attendus) ----------------------------------
CREATE TABLE recurrences (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom            VARCHAR(80) NOT NULL,
  motif          VARCHAR(80) NOT NULL,
  sens           ENUM('sortie','entree') NOT NULL,
  frequence      ENUM('semaine','deux_semaines','mois','trois_mois','annee') NOT NULL,
  date_ref       DATE NOT NULL,
  montant_cents  BIGINT NOT NULL,
  type           ENUM('fixe','variable') NOT NULL DEFAULT 'fixe',
  tolerance_pb   INT NULL,
  fenetre_jours  INT NULL,
  compte_id      INT UNSIGNED NULL,
  categorie_id   INT UNSIGNED NULL,
  source         ENUM('detectee','manuelle') NOT NULL DEFAULT 'manuelle',
  actif          TINYINT(1) NOT NULL DEFAULT 1,
  CHECK (montant_cents >= 0)
) ENGINE=InnoDB;

-- Bilans mensuels (photo datée, versions révisées visibles) ------------------------------
CREATE TABLE bilans (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  periode  CHAR(7) NOT NULL,
  version  INT NOT NULL,
  cree_le  DATETIME NOT NULL,
  raison   VARCHAR(200) NOT NULL,
  donnees  TEXT NOT NULL,
  UNIQUE (periode, version)
) ENGINE=InnoDB;

CREATE TABLE alertes_envoyees (
  id    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cle   VARCHAR(120) NOT NULL UNIQUE,
  le    DATETIME NOT NULL,
  ok    TINYINT(1) NOT NULL,
  detail VARCHAR(200) NULL
) ENGINE=InnoDB;

-- La seule vue que lisent les calculs : une ligne par part qui compte (ventilation comprise).
-- Compte : active ET (saisie manuelle OU ligne bancaire comptée). Les absorbées, ignorées, en quarantaine,
-- en attente et disparues ne comptent jamais.
CREATE VIEW lignes_comptees AS
  SELECT t.id AS transaction_id, t.compte_id, t.mode, COALESCE(t.date_achat, t.date_tx) AS jour, t.date_tx,
         t.nature, t.source, t.marchand, t.categorie_id, t.montant_cents
  FROM transactions t
  WHERE t.etat_vie = 'active' AND t.etat_banque = 'comptee' AND t.ventilee = 0
  UNION ALL
  SELECT t.id, t.compte_id, t.mode, COALESCE(t.date_achat, t.date_tx), t.date_tx,
         t.nature, t.source, t.marchand, v.categorie_id, v.montant_cents
  FROM transactions t JOIN ventilations v ON v.transaction_id = t.id
  WHERE t.etat_vie = 'active' AND t.etat_banque = 'comptee' AND t.ventilee = 1;
