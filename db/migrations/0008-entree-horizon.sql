-- Picsou R-05 : une petite entrée d'argent ne ferme pas la période du disponible.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('entree_horizon_min_cents','50000','montant',0,100000000,NULL,'50000','Récurrences',65,'Prochaine entrée : montant minimum','Une entrée plus petite ne ferme pas la période du disponible (elle reste dans la courbe et dans « Entre »).');
