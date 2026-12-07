-- Picsou R-04 : appariement des virements et paiements entre comptes suivis.
-- Conséquences : une colonne de plus dans transactions (décision de Marc sur un mouvement sans contrepartie), une action de règle de plus. Aucune donnée perdue.
-- Retour arrière : ALTER TABLE transactions DROP COLUMN mouvement_confirme; remettre l'ENUM d'origine (après avoir retiré les règles « externe »).
ALTER TABLE transactions ADD COLUMN mouvement_confirme TINYINT(1) NOT NULL DEFAULT 0 AFTER lien_virement_id;
ALTER TABLE transactions ADD KEY lien_virement_id (lien_virement_id);
ALTER TABLE regles MODIFY action ENUM('categorie','demander','nature','externe') NOT NULL;
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('virement_fenetre_jours','4','entier',0,15,NULL,'4','Synchro',110,'Virements : fenêtre d''appariement','Écart de jours accepté entre les deux jambes d''un virement ou d''un paiement entre deux comptes suivis.');
