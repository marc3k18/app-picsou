-- Picsou R-08 : fenêtre de recherche d'une ligne de banque pour une saisie restée seule.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('orpheline_fenetre_jours','7','entier',1,31,NULL,'7','Jumelage',50,'Saisie sans ligne de banque : recherche','Pour « Jumeler à », lignes de banque du même compte à ce nombre de jours près.');
