-- Picsou R-27 : les réglages techniques passent dans « Réglages avancés ». Conséquence : une colonne de plus, aucune donnée perdue.
-- Retour arrière : ALTER TABLE reglages DROP COLUMN avance.
ALTER TABLE reglages ADD COLUMN avance TINYINT NOT NULL DEFAULT 0;
UPDATE reglages SET avance = 1 WHERE (groupe = 'Synchro' AND cle <> 'synchro_alerte_jours') OR cle IN (
  'jumelage_fenetre_jours','recurrence_detection_min','entree_recherche_jours','echecs_avant_delai','delai_base_s','inscription_validite_h','reconfirmer_min',
  'journal_connexions_jours','sankey_noeuds_max','liste_max','bilan_delai_jours',
  -- ajoutés par l'audit, techniques aussi :
  'delai_max_s','orpheline_fenetre_jours','retrait_motifs',
  -- pour que la page normale garde moins de 20 réglages :
  'session_inactivite_h','session_max_jours','mdp_min','pourboire_max_cents','pourboire_max_pct','recurrence_fenetre_jours','recurrence_tolerance_pct','recurrence_tolerance_variable_pct');
