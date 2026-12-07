-- Picsou R-07 : compte pris par défaut pour une saisie « Débit » ou « Crédit » (identifiant de compte, 0 = aucun).
-- Valeurs de départ choisies par Marc : 1 (Chèque personnel Scotia) et 2 (Visa Scene+).
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('saisie_compte_debit','1','entier',0,2147483647,NULL,'1','Affichage',60,'Saisie « Débit » : compte','Numéro du compte utilisé pour une saisie payée par débit quand aucun compte n''est choisi (0 = aucun). Voir Administration, Comptes.'),
('saisie_compte_credit','2','entier',0,2147483647,NULL,'2','Affichage',70,'Saisie « Crédit » : compte','Numéro du compte utilisé pour une saisie payée par carte de crédit quand aucun compte n''est choisi (0 = aucun).');
