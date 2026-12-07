-- Picsou R-32 : mots qui reconnaissent un retrait d'argent comptant dans le libellé de la banque (séparés par des virgules).
-- « ABM WITHDRAWAL » plutôt que « WITHDRAW » seul : chez Scotia, « Withdrawal Free Interac E-Transfer » est un virement Interac, pas du comptant.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('retrait_motifs','RETRAIT,ATM,GAB,ABM WITHDRAWAL','texte',1,255,NULL,'RETRAIT,ATM,GAB,ABM WITHDRAWAL','Affichage',80,'Retraits d''argent comptant','Mots (séparés par des virgules) qui reconnaissent un retrait au guichet dans le libellé de la banque. Sert au repère « Comptant » du mois.');
