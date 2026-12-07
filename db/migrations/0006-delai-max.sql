-- Picsou R-01 : plafond du délai de connexion (les échecs de clé d'accès ne comptent plus dans le délai).
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('delai_max_s','900','entier',30,86400,NULL,'900','Sécurité',45,'Délai maximum (secondes)','Le délai après des mots de passe manqués ne dépasse jamais cette durée.');
