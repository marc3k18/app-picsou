-- Picsou R-06 : une sortie en retard reste retranchée du disponible un certain temps.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('retard_garde_jours','14','entier',0,60,NULL,'14','Récurrences',15,'Sortie en retard : jours gardés','Garder une sortie en retard dans le disponible pendant ce nombre de jours.');
