-- Picsou R-03 : le prêt Scotia hebdomadaire (« LOANS VERSEMENT ») n'est pas un compte suivi : son versement est une dépense.
-- Règle de type, avant la catégorie. Retour arrière : DELETE FROM regles WHERE nom = 'Prêt Scotia : dépense'.
INSERT INTO regles (nom, marchand_contient, action, nature, priorite, actif) VALUES ('Prêt Scotia : dépense', 'LOANS VERSEMENT', 'nature', 'depense', 5, 1);
