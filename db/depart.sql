-- Picsou: example seed data (applied once on a fresh database, never on the test database).
-- Everything here is fictional: adapt the envelopes, accounts, rules and recurrences to your situation,
-- or change them later in Settings (Réglages). Each account's Hunch id is set in Réglages, Comptes.
-- Accounts: last 4 digits at most, never a full account number.
-- Names are in French because they are shown as-is in the (French) user interface.

INSERT INTO usager (id, nom, mdp_hash, session_v, cree_le) VALUES (1, 'Moi', NULL, 1, UTC_TIMESTAMP());

INSERT INTO categories (nom, groupe, couleur, ordre) VALUES
('Épicerie','enveloppe','#0F766E',10),('Essence','enveloppe','#B7791F',20),('Restaurants','enveloppe','#7C5E3C',30),('Pharmacie et divers','enveloppe','#3B6EA5',40),
('Logement','fixe','#18202E',100),('Électricité','fixe','#2A6F97',110),('Assurances','fixe','#4C566A',120),('Téléphone et internet','fixe','#5E548E',130),
('Abonnements','fixe','#9A6324',140),('Taxes','fixe','#7A6C5D',160),('Frais bancaires','fixe','#8D99AE',170),
('Prêts','dette','#A23B2A',200),('Intérêts','dette','#C2410C',210),
('Loisirs','variable','#B45309',300),('Divers','variable','#5B6474',310),
('Épargne','epargne','#0F5E87',400),
('Paye','revenu','#0F766E',500),('Gouvernement','revenu','#2B7A5B',510),('Autres revenus','revenu','#4D7C0F',520);

INSERT INTO enveloppes (categorie_id, periode, report) SELECT id, 'mois', 1 FROM categories WHERE groupe = 'enveloppe';
INSERT INTO budget (categorie_id, periode, montant_cents, confirme_le) SELECT id, DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m'),
  CASE nom WHEN 'Épicerie' THEN 40000 WHEN 'Essence' THEN 15000 WHEN 'Restaurants' THEN 10000 ELSE 10000 END, UTC_TIMESTAMP()
  FROM categories WHERE groupe = 'enveloppe';

INSERT INTO comptes (nom, institution, type, derniers4, inclus_disponible, suivi, ordre) VALUES
('Compte chèques','Banque exemple','cheque','0001',1,1,10),
('Carte de crédit','Banque exemple','carte','0002',0,1,20),
('Prêt auto','Caisse exemple','pret','0003',0,1,30);

INSERT INTO regles (nom, marchand_contient, action, categorie_id, nature, priorite) VALUES
('Paiement de carte','CREDIT CARD','nature',NULL,'paiement_carte',10),
('Virement','MB TRANSFER','nature',NULL,'virement',20),
('Walmart','WALMART','categorie',(SELECT id FROM categories WHERE nom='Épicerie'),NULL,100),
('Station-service : demander','PETRO','demander',NULL,NULL,110),
('Station-service : demander','SHELL','demander',NULL,NULL,111),
('Station-service : demander','ESSO','demander',NULL,NULL,112),
('Station-service : demander','ULTRAMAR','demander',NULL,NULL,113),
('Station-service : demander','COUCHE TARD','demander',NULL,NULL,114),
('Station-service : demander','STATION','demander',NULL,NULL,115),
('Hydro-Québec','HYDRO QUEBEC','categorie',(SELECT id FROM categories WHERE nom='Électricité'),NULL,130);

INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents, type, categorie_id, source) VALUES
('Paye','PAYROLL','entree','deux_semaines',CURDATE(),200000,'variable',(SELECT id FROM categories WHERE nom='Paye'),'manuelle'),
('Loyer','LOYER','sortie','mois',CURDATE(),120000,'fixe',(SELECT id FROM categories WHERE nom='Logement'),'manuelle'),
('Électricité','HYDRO QUEBEC','sortie','mois',CURDATE(),9000,'variable',(SELECT id FROM categories WHERE nom='Électricité'),'manuelle'),
('Prêt auto','PRET AUTO','sortie','mois',CURDATE(),35000,'fixe',(SELECT id FROM categories WHERE nom='Prêts'),'manuelle');
