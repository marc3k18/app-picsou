-- Picsou R-02 : garde-fou de la synchro. Un import qui ferait disparaître trop de lignes déjà connues est refusé en entier.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('import_disparues_max_pct','20','pourcent',0,100,NULL,'20','Synchro',100,'Disparues : maximum','Si plus que ce pourcentage des lignes déjà connues dans les fenêtres relues disparaîtrait, l''import est refusé et rien n''est écrit.');
