-- Picsou R-20 : clés étrangères sur les références qui n'en avaient pas. Vérifié avant : aucune valeur orpheline.
-- Instantané à cette taille. Échoue sans rien changer si une valeur orpheline existe. Retour arrière : ALTER TABLE ... DROP FOREIGN KEY <nom>.
ALTER TABLE regles ADD CONSTRAINT fk_regles_compte FOREIGN KEY (compte_id) REFERENCES comptes (id), ADD CONSTRAINT fk_regles_categorie FOREIGN KEY (categorie_id) REFERENCES categories (id);
ALTER TABLE recurrences ADD CONSTRAINT fk_recurrences_compte FOREIGN KEY (compte_id) REFERENCES comptes (id), ADD CONSTRAINT fk_recurrences_categorie FOREIGN KEY (categorie_id) REFERENCES categories (id);
ALTER TABLE jumelages ADD CONSTRAINT fk_jumelages_importee FOREIGN KEY (importee_id) REFERENCES transactions (id), ADD CONSTRAINT fk_jumelages_saisie FOREIGN KEY (saisie_id) REFERENCES transactions (id);
ALTER TABLE remplissages ADD CONSTRAINT fk_remplissages_transaction FOREIGN KEY (transaction_id) REFERENCES transactions (id);
