-- Picsou : une règle peut aussi viser la catégorie que donne Hunch (repli quand aucune règle de marchand ne classe la ligne).
ALTER TABLE regles ADD COLUMN categorie_hunch VARCHAR(80) NULL AFTER marchand_contient;
INSERT INTO categories (nom, groupe) VALUES ('Restaurants et livraison', 'variable'), ('Magasinage', 'variable'), ('Maison et rénos', 'variable'), ('Transport et sorties', 'variable');
