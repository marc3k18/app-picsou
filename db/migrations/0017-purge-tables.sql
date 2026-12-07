-- Picsou R-40 : durée de conservation des imports refusés et des alertes envoyées. Le journal des modifications et l'historique ne sont jamais purgés ici.
INSERT INTO reglages (cle, valeur, type, minimum, maximum, choix, defaut, groupe, ordre, libelle, description) VALUES
('purge_jours','365','entier',30,3650,NULL,'365','Synchro',120,'Imports refusés et alertes : conservation','Après ce nombre de jours, les imports refusés et les alertes envoyées sont effacés (journal des modifications et historique jamais).');
