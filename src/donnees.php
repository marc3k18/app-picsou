<?php
declare(strict_types=1);
/*
 * Picsou : lecture des données pour les écrans. Toutes les sommes passent par la vue lignes_comptees
 * et par les fonctions pures de calculs.php. Aucun second chemin vers les sommes.
 */

function categories(bool $avecArchives = false): array
{
    $sql = 'SELECT * FROM categories' . ($avecArchives ? '' : ' WHERE archive = 0') . ' ORDER BY ordre, nom';
    $out = [];
    foreach (q($sql)->fetchAll() as $c) $out[(int)$c['id']] = $c;
    return $out;
}

const TYPES_COMPTE = ['cheque' => 'Chèque', 'epargne' => 'Épargne', 'placement' => 'Placement', 'carte' => 'Carte de crédit', 'pret' => 'Prêt', 'autre' => 'Autre'];

/** Valeur nette : ce que Marc a moins ce qu'il doit, à partir des soldes suivis. Un compte sans solde est listé à part, jamais compté à zéro. */
function valeur_nette(): array
{
    $actifs = []; $passifs = []; $sans = [];
    foreach (soldes_actuels() as $c) {
        if ($c['solde'] === null) { $sans[] = $c; continue; }
        if (in_array($c['type'], ['carte', 'pret'], true)) $passifs[] = $c; else $actifs[] = $c;
    }
    $somme = fn(array $l) => array_sum(array_map(fn($c) => (int)$c['solde'], $l));
    $parType = [];
    foreach ($actifs as $c) $parType[$c['type']] = ($parType[$c['type']] ?? 0) + (int)$c['solde'];
    return ['actifs' => $actifs, 'passifs' => $passifs, 'sans_solde' => $sans, 'total_actifs' => $somme($actifs), 'total_passifs' => -$somme($passifs),
        'nette' => $somme($actifs) + $somme($passifs), 'par_type' => $parType,
        'hors_placements' => $somme($actifs) + $somme($passifs) - ($parType['placement'] ?? 0)]; // sous-total sans REER, RPDB, REEE (R-33)
}

/** Tout ce que la page Placements affiche, compte par compte. */
function placements_donnees(): array
{
    $out = [];
    $tous = [];
    foreach (q('SELECT * FROM releves_placement ORDER BY date_fin')->fetchAll() as $x) $tous[(int)$x['compte_id']][] = $x; // une seule lecture (R-30)
    foreach (soldes_actuels() as $c) {
        if ($c['type'] !== 'placement') continue;
        $rel = $tous[(int)$c['id']] ?? [];
        $periodes = [];
        foreach ($rel as $x) {
            if ($x['date_debut'] === null || $x['valeur_debut_cents'] === null || $x['cotisations_cents'] === null) continue;
            $deb = (int)$x['valeur_debut_cents']; $cot = (int)$x['cotisations_cents']; $ret = (int)($x['retraits_cents'] ?? 0); $fin = (int)$x['valeur_fin_cents'];
            $periodes[] = ['debut' => $x['date_debut'], 'fin' => $x['date_fin'], 'valeur_debut' => $deb, 'cotisations' => $cot, 'retraits' => $ret, 'valeur_fin' => $fin,
                'variation' => $fin - $deb - $cot + $ret, 'dietz' => rendement_dietz($deb, $cot, $ret, $fin)];
        }
        $dernier = $rel ? $rel[array_key_last($rel)] : null;
        $taux = $dernier && $dernier['taux'] ? json_decode($dernier['taux'], true) : [];
        $cout = $dernier['cout_cents'] ?? null;
        $points = [];
        foreach ($rel as $x) {
            if ($x['date_debut'] !== null && $x['valeur_debut_cents'] !== null) $points[jour_plus($x['date_debut'], -1)] = (int)$x['valeur_debut_cents'];
            $points[$x['date_fin']] = (int)$x['valeur_fin_cents'];
        }
        if (!$rel && $c['solde'] !== null) $points[(string)$c['date_solde']] = (int)$c['solde'];
        ksort($points);
        $out[(int)$c['id']] = ['compte' => $c, 'valeur' => (int)($c['solde'] ?? 0), 'date' => $c['date_solde'], 'cout' => $cout === null ? null : (int)$cout,
            'gain' => $cout === null ? null : (int)$c['solde'] - (int)$cout, 'taux' => $taux, 'periodes' => $periodes, 'points' => $points,
            'source' => $dernier['source'] ?? 'valeur notée sans relevé'];
    }
    uasort($out, fn($a, $b) => $b['valeur'] <=> $a['valeur']);
    return $out;
}

function comptes(bool $tous = false): array
{
    $out = [];
    foreach (q('SELECT * FROM comptes' . ($tous ? '' : ' WHERE archive = 0') . ' ORDER BY ordre, nom')->fetchAll() as $c) $out[(int)$c['id']] = $c;
    return $out;
}

function enveloppes_liste(): array
{
    return q('SELECT c.id, c.nom, c.couleur, c.ordre, e.periode, e.report FROM enveloppes e JOIN categories c ON c.id = e.categorie_id
              WHERE c.archive = 0 AND c.groupe = \'enveloppe\' ORDER BY c.ordre, c.nom')->fetchAll(); // une catégorie sortie du groupe n'est plus une enveloppe (R-14)
}

/** Budget d'une catégorie pour une période : la ligne de la période, sinon la plus récente avant (même table, aucune autre source). */
/** États de banque qui comptent dans un solde : « comptée », plus « en attente » si le réglage le demande. Fragment SQL fixe (aucune donnée). */
function etats_banque_comptes(): string
{
    return reglage('solde_inclut_en_attente') ? "('comptee','en_attente')" : "('comptee')";
}

/** Enveloppe active par son identifiant de catégorie, ou null. */
function enveloppe_par_id(int $id): ?array
{
    foreach (enveloppes_liste() as $e) if ((int)$e['id'] === $id) return $e;
    return null;
}

function budget_de(int $cat, string $periode): int
{
    $annuel = strlen($periode) === 4; // technique : AAAA
    $v = q('SELECT montant_cents FROM budget WHERE categorie_id = ? AND periode <= ? AND CHAR_LENGTH(periode) = ? ORDER BY periode DESC LIMIT 1',
        [$cat, $periode, strlen($periode)])->fetchColumn();
    return $v === false ? 0 : (int)$v;
}

/** Dépensé net par catégorie et période (dépenses moins remboursements), en cents positifs. */
function depense_de(int $cat, string $debut, string $fin): int
{
    return -(int)q("SELECT COALESCE(SUM(montant_cents), 0) FROM lignes_comptees WHERE categorie_id = ? AND jour BETWEEN ? AND ?
                    AND nature IN ('depense','remboursement')", [$cat, $debut, $fin])->fetchColumn();
}

function ajustements_de(int $cat, string $periode): int
{
    return (int)q('SELECT COALESCE(SUM(montant_cents), 0) FROM mouvements_enveloppe WHERE categorie_id = ? AND periode = ? AND annule_le IS NULL', [$cat, $periode])->fetchColumn();
}

/** Première période connue d'une enveloppe (budget le plus ancien). */
function premiere_periode(int $cat, bool $annuel): ?string
{
    $v = q('SELECT MIN(periode) FROM budget WHERE categorie_id = ? AND CHAR_LENGTH(periode) = ?', [$cat, $annuel ? 4 : 7])->fetchColumn(); // technique
    return $v ?: null;
}

/**
 * Données des enveloppes chargées en 3 requêtes groupées (R-30) : budgets, ajustements, dépensé net par catégorie et par mois.
 * Mêmes règles que budget_de(), ajustements_de() et depense_de(), appliquées en mémoire.
 */
function enveloppes_precharger(array $ids): array
{
    $pre = ['budgets' => [], 'ajustements' => [], 'depenses' => []];
    if (!$ids) return $pre;
    $in = implode(',', array_map('intval', $ids));
    foreach (q("SELECT categorie_id, periode, montant_cents FROM budget WHERE categorie_id IN ($in) ORDER BY periode")->fetchAll() as $r) $pre['budgets'][(int)$r['categorie_id']][$r['periode']] = (int)$r['montant_cents'];
    foreach (q("SELECT categorie_id, periode, SUM(montant_cents) s FROM mouvements_enveloppe WHERE categorie_id IN ($in) AND annule_le IS NULL GROUP BY categorie_id, periode")->fetchAll() as $r) $pre['ajustements'][(int)$r['categorie_id']][$r['periode']] = (int)$r['s'];
    foreach (q("SELECT categorie_id, DATE_FORMAT(jour, '%Y-%m') m, SUM(montant_cents) s FROM lignes_comptees WHERE categorie_id IN ($in) AND nature IN ('depense','remboursement') GROUP BY categorie_id, m")->fetchAll() as $r) {
        $c = (int)$r['categorie_id']; $d = -(int)$r['s'];
        $pre['depenses'][$c][$r['m']] = ($pre['depenses'][$c][$r['m']] ?? 0) + $d;
        $an = substr($r['m'], 0, 4); // technique : AAAA
        $pre['depenses'][$c][$an] = ($pre['depenses'][$c][$an] ?? 0) + $d;
    }
    return $pre;
}

/** budget_de() en mémoire : la ligne de la période, sinon la plus récente avant, de même longueur (mois ou année). */
function budget_en_memoire(array $budgets, string $periode): int
{
    $v = 0;
    foreach ($budgets as $p => $m) if (strlen((string)$p) === strlen($periode) && (string)$p <= $periode) $v = $m; // triés par période
    return $v;
}

/** État complet d'une enveloppe pour la période qui contient $jour (report recalculé depuis la première période). $pre : enveloppes_precharger(). */
function etat_enveloppe_complet(array $env, string $jour, ?array $pre = null): array
{
    $id = (int)$env['id'];
    $pre ??= enveloppes_precharger([$id]);
    $annuel = $env['periode'] === 'annee';
    $cible = $annuel ? periode_annee($jour) : periode_mois($jour);
    $budgets = $pre['budgets'][$id] ?? [];
    $longueur = strlen($cible);
    $periodes = array_filter(array_map('strval', array_keys($budgets)), fn($x) => strlen($x) === $longueur);
    $p = $periodes ? min($periodes) : $cible;
    if ($p > $cible) $p = $cible;
    $chaine = [];
    for ($x = $p; $x <= $cible; $x = periode_suivante($x)) {
        $chaine[] = ['periode' => $x, 'budget' => budget_en_memoire($budgets, $x), 'ajustements' => $pre['ajustements'][$id][$x] ?? 0, 'depense' => $pre['depenses'][$id][$x] ?? 0];
    }
    $c = chaine_enveloppe($chaine, (bool)$env['report']);
    $cur = end($c);
    $jr = jours_restants($jour, $cible);
    $je = jours_ecoules($jour, $cible);
    $etat = etat_enveloppe($cur['depense'], $cur['disponible'], $je, periode_jours($cible), reglage('seuil_attention_points'), reglage('seuil_trop_vite_points'));
    return $env + $cur + [
        'periode_cle' => $cible, 'jours_restants' => $jr, 'jours_periode' => periode_jours($cible),
        'par_jour' => par_jour($cur['reste'], $jr), 'etat' => $etat, 'pct' => pct_depense($cur['depense'], $cur['disponible']),
        'chaine' => $c,
    ];
}

function etats_enveloppes(string $jour): array
{
    $envs = enveloppes_liste();
    $pre = enveloppes_precharger(array_column($envs, 'id'));
    return array_map(fn($e) => etat_enveloppe_complet($e, $jour, $pre), $envs);
}

/* ---------------------------------------------------------------- Comptes et soldes */

/**
 * Solde de banque calculé : ancre + transactions de banque comptées après l'ancre (jusqu'à $jusqua inclus si donné).
 * Retourne null si le compte n'a pas encore de point de départ. Ce calcul ne dépend d'aucun solde fourni par Hunch.
 */
function solde_calcule(array $c, ?string $jusqua = null): ?array
{
    if ($c['type'] === 'placement' || $c['ancre_date'] === null || $c['ancre_solde_cents'] === null) return null;
    $etats = etats_banque_comptes();
    $sql = "SELECT COALESCE(SUM(montant_cents), 0) s, MAX(date_tx) m FROM transactions WHERE compte_id = ? AND source <> 'manuelle'
            AND etat_banque IN $etats AND etat_vie <> 'quarantaine' AND date_tx > ?";
    $args = [$c['id'], $c['ancre_date']];
    if ($jusqua !== null) { $sql .= ' AND date_tx <= ?'; $args[] = $jusqua; }
    $r = q($sql, $args)->fetch();
    return ['solde' => (int)$c['ancre_solde_cents'] + (int)$r['s'], 'derniere_tx' => $r['m']];
}

/** solde_calcule() pour tous les comptes en une requête (mêmes règles). Clé : id du compte. */
function soldes_calcules(array $comptes): array
{
    $etats = etats_banque_comptes();
    $r = [];
    foreach (q("SELECT k.id, COALESCE(SUM(t.montant_cents), 0) s, MAX(t.date_tx) m FROM comptes k LEFT JOIN transactions t ON t.compte_id = k.id AND t.source <> 'manuelle'
                AND t.etat_banque IN $etats AND t.etat_vie <> 'quarantaine' AND t.date_tx > k.ancre_date GROUP BY k.id")->fetchAll() as $x) $r[(int)$x['id']] = $x;
    $out = [];
    foreach ($comptes as $id => $c) {
        $out[$id] = ($c['type'] === 'placement' || $c['ancre_date'] === null || $c['ancre_solde_cents'] === null) ? null
            : ['solde' => (int)$c['ancre_solde_cents'] + (int)($r[$id]['s'] ?? 0), 'derniere_tx' => $r[$id]['m'] ?? null];
    }
    return $out;
}

/**
 * Solde de chaque compte suivi. Le solde affiché est le solde calculé (ancre + transactions importées).
 * Il est « concilié » seulement si un solde vu à la banque (import ou saisie dans Administration) a confirmé le calcul
 * et qu'aucune transaction de banque n'est arrivée après la date de ce solde. Sinon : non concilié, avec la raison.
 */
function soldes_actuels(): array
{
    $out = [];
    // Quatre requêtes en tout, quel que soit le nombre de comptes (R-30) : comptes, dernier solde vu, soldes calculés, saisies.
    $comptes = comptes();
    $derniers = [];
    foreach (q('SELECT * FROM (SELECT s.*, ROW_NUMBER() OVER (PARTITION BY compte_id ORDER BY date_solde DESC, rapporte_le DESC, id DESC) rang FROM soldes s WHERE annule = 0) x WHERE rang = 1')->fetchAll() as $r) {
        unset($r['rang']); $derniers[(int)$r['compte_id']] = $r;
    }
    $calculs = soldes_calcules($comptes);
    $manuelles = q("SELECT compte_id, COALESCE(date_achat, date_tx) jour, montant_cents FROM transactions WHERE source = 'manuelle' AND etat_vie = 'active' AND compte_id IS NOT NULL")->fetchAll();
    foreach ($comptes as $id => $c) {
        if (!$c['suivi']) continue;
        $s = $derniers[$id] ?? null;
        $calc = $calculs[$id];
        $solde = $calc['solde'] ?? ($s ? (int)$s['solde_cents'] : null);
        $derniere = $calc['derniere_tx'] ?? null;
        $raison = null;
        if ($solde === null) $raison = 'aucun solde de départ';
        elseif (!$s) $raison = 'jamais vérifié avec la banque';
        elseif (!$s['concilie']) $raison = 'écart de ' . montant_format((int)$s['ecart_cents']) . ' avec la banque le ' . $s['date_solde'];
        elseif ($derniere !== null && $derniere > $s['date_solde']) $raison = 'calculé, vérifié avec la banque le ' . $s['date_solde'] . ' seulement';
        // Saisies non jumelées après la dernière ligne de banque : elles ne sont pas encore dans la banque.
        $depuis = max($derniere ?? '1970-01-01', $s['date_solde'] ?? '1970-01-01');
        $saisies = 0;
        foreach ($manuelles as $m) if ((int)$m['compte_id'] === $id && (string)$m['jour'] >= $depuis) $saisies += (int)$m['montant_cents'];
        $out[$id] = $c + ['solde' => $solde, 'solde_le' => $s['rapporte_le'] ?? null, 'date_solde' => $s['date_solde'] ?? null,
            'concilie' => $raison === null, 'raison' => $raison, 'derniere_tx' => $derniere, 'ecart' => $s['ecart_cents'] ?? null, 'etat_connexion' => $s['etat_connexion'] ?? null,
            'synchro_banque_le' => $s['synchro_banque_le'] ?? null, 'saisies_depuis' => $saisies,
            'estime' => $solde === null ? null : $solde + $saisies];
    }
    return $out;
}

/* ---------------------------------------------------------------- Récurrences et prochaine entrée */

function recurrences(bool $actives = true): array
{
    return q('SELECT * FROM recurrences' . ($actives ? ' WHERE actif = 1' : '') . ' ORDER BY sens, nom')->fetchAll();
}

/**
 * Transaction qui correspond à une occurrence attendue (motif dans le marchand, même sens, dans la fenêtre, la plus proche d'abord).
 * $lignes : lignes comptées déjà lues (echeancier), sinon une requête.
 */
function occurrence_trouvee(array $r, string $attendu, int $fenetre, ?array $lignes = null): ?array
{
    $de = jour_plus($attendu, -$fenetre); $a = jour_plus($attendu, $fenetre);
    $lignes ??= q('SELECT transaction_id, compte_id, jour, montant_cents, marchand FROM lignes_comptees WHERE jour BETWEEN ? AND ?', [$de, $a])->fetchAll();
    $sortie = $r['sens'] === 'sortie';
    $rows = array_filter($lignes, fn($x) => (string)$x['jour'] >= $de && (string)$x['jour'] <= $a && ($sortie ? (int)$x['montant_cents'] < 0 : (int)$x['montant_cents'] > 0));
    usort($rows, fn($x, $y) => [abs(jours_entre($attendu, (string)$x['jour'])), (int)$x['transaction_id']] <=> [abs(jours_entre($attendu, (string)$y['jour'])), (int)$y['transaction_id']]);
    foreach ($rows as $x) {
        if ($r['compte_id'] !== null && $x['compte_id'] !== null && (int)$x['compte_id'] !== (int)$r['compte_id']) continue;
        if (str_contains(marchand_norme($x['marchand']), marchand_norme($r['motif']))) {
            return ['jour' => $x['jour'], 'cents' => abs((int)$x['montant_cents']), 'transaction_id' => (int)$x['transaction_id']];
        }
    }
    return null;
}

/** Occurrences des récurrences entre deux dates, avec leur statut. */
function echeancier(string $debut, string $fin, string $aujourdhui): array
{
    $fen = reglage('recurrence_fenetre_jours');
    $out = [];
    $recs = recurrences();
    // Une seule lecture des lignes comptées pour toutes les occurrences (R-30).
    $large = max([$fen, ...array_map(fn($r) => (int)($r['fenetre_jours'] ?? 0), $recs)]);
    $lignes = q('SELECT transaction_id, compte_id, jour, montant_cents, marchand FROM lignes_comptees WHERE jour BETWEEN ? AND ?', [jour_plus($debut, -$large), jour_plus($fin, $large)])->fetchAll();
    foreach ($recs as $r) {
        $f = $r['fenetre_jours'] !== null ? (int)$r['fenetre_jours'] : $fen;
        $tol = $r['tolerance_pb'] !== null ? intdiv((int)$r['tolerance_pb'], 100)
            : ($r['type'] === 'variable' ? reglage('recurrence_tolerance_variable_pct') : reglage('recurrence_tolerance_pct'));
        foreach (occurrences($r['frequence'], $r['date_ref'], $debut, $fin) as $j) {
            $t = occurrence_trouvee($r, $j, $f, $lignes);
            $out[] = ['recurrence' => $r, 'jour' => $j, 'prevu' => (int)$r['montant_cents'], 'trouvee' => $t,
                'statut' => statut_occurrence($j, (int)$r['montant_cents'], $t, $aujourdhui, $f, $tol)];
        }
    }
    usort($out, fn($a, $b) => [$a['jour'], $a['recurrence']['nom']] <=> [$b['jour'], $b['recurrence']['nom']]);
    return $out;
}

/** Prochaine entrée d'argent attendue, pas encore reçue (aujourd'hui compris), ou null. $ech : un échéancier qui couvre déjà la recherche (accueil). */
function prochaine_entree(string $aujourdhui, ?array $ech = null): ?array
{
    $fen = reglage('recurrence_fenetre_jours');
    $fin = jour_plus($aujourdhui, reglage('entree_recherche_jours'));
    foreach ($ech ?? echeancier(jour_plus($aujourdhui, -$fen), $fin, $aujourdhui) as $o) {
        if ($o['jour'] > $fin) continue;
        if ($o['recurrence']['sens'] !== 'entree' || $o['trouvee'] !== null) continue;
        if ($o['prevu'] < reglage('entree_horizon_min_cents')) continue; // une petite entrée ne ferme pas la période (R-05)
        if ($o['statut'] === 'en_retard') continue;
        if ($o['jour'] < $aujourdhui) continue;
        return $o;
    }
    return null;
}

/* ---------------------------------------------------------------- Accueil au jour le jour */

/** Le chiffre principal et ce qui l'entoure. Retourne aussi pourquoi il serait « non concilié ». */
function accueil(string $aujourdhui): array
{
    $soldes = soldes_actuels();
    $inclus = array_filter($soldes, fn($c) => (int)$c['inclus_disponible'] === 1);
    $epargne = array_filter($soldes, fn($c) => $c['type'] === 'epargne');
    $doutes = [];
    $soldeInclus = 0;
    foreach ($inclus as $c) {
        if ($c['solde'] === null) { $doutes[] = $c['nom'] . ' : aucun solde reçu'; continue; }
        if (!$c['concilie']) $doutes[] = $c['nom'] . ' : ' . $c['raison'];
        if ($c['etat_connexion'] !== null && $c['etat_connexion'] !== 'good') $doutes[] = $c['nom'] . ' : connexion bancaire ' . $c['etat_connexion'];
        $soldeInclus += (int)$c['estime'];
    }
    if (!$inclus) $doutes[] = 'aucun compte inclus dans le disponible (Administration, Comptes)';
    $fen = reglage('recurrence_fenetre_jours');
    // Un seul échéancier, du plus vieux retard gardé jusqu'au bout de la recherche d'entrée (R-30).
    $ech = echeancier(jour_plus($aujourdhui, -($fen + reglage('retard_garde_jours'))), jour_plus($aujourdhui, reglage('entree_recherche_jours')), $aujourdhui);
    $entree = prochaine_entree($aujourdhui, $ech);
    $fin = $entree['jour'] ?? jour_plus($aujourdhui, reglage('entree_recherche_jours'));
    if (!$entree) $doutes[] = 'aucune entrée d\'argent attendue (Administration, Récurrences)';
    $idsInclus = array_map('intval', array_keys($inclus));
    $evts = [];
    // Une sortie en retard (pas encore vue à la banque) reste due : on remonte assez loin pour la garder (R-06).
    foreach ($ech as $o) {
        if ($o['jour'] > jour_plus($fin, -1)) continue;
        if ($o['trouvee'] !== null || $o['statut'] === 'passee') continue;
        $cpt = $o['recurrence']['compte_id'];
        if ($cpt !== null && !in_array((int)$cpt, $idsInclus, true)) continue; // payé par carte ou ailleurs
        $signe = $o['recurrence']['sens'] === 'sortie' ? -1 : 1;
        $evts[] = ['jour' => $o['jour'], 'cents' => $signe * $o['prevu'], 'libelle' => $o['recurrence']['nom'], 'statut' => $o['statut']];
    }
    $proj = projeter($soldeInclus, $evts, $aujourdhui, $fin);
    $envs = etats_enveloppes($aujourdhui);
    $reserve = reglage('disponible_inclut_enveloppes') ? reserve_enveloppes(array_filter($envs, fn($e) => $e['periode'] === 'mois'), jours_entre($aujourdhui, $fin)) : 0;
    // À classer : le mois courant seulement sur l'Accueil; les plus anciennes sont comptées à part (R-10).
    $debutMois = periode_bornes(periode_mois($aujourdhui))[0];
    $nonClasse = q("SELECT COALESCE(SUM(COALESCE(date_achat, date_tx) >= ?), 0) n, COALESCE(SUM(IF(COALESCE(date_achat, date_tx) >= ?, montant_cents, 0)), 0) s,
                    COALESCE(SUM(COALESCE(date_achat, date_tx) < ?), 0) vieux FROM transactions WHERE etat_vie = 'active' AND etat_classement = 'a_classer'
                    AND etat_banque <> 'disparue' AND nature IN ('depense','remboursement')", [$debutMois, $debutMois, $debutMois])->fetch();
    $dernierImport = q("SELECT MAX(recu_le) FROM imports WHERE statut = 'ok'")->fetchColumn() ?: null;
    $joursImport = $dernierImport ? max(0, jours_entre(substr(heure_locale((string)$dernierImport), 0, 10), $aujourdhui)) : null; // technique : AAAA-MM-JJ
    return [
        'disponible' => disponible_aujourdhui($soldeInclus, $proj['sorties'], $reserve),
        'solde_inclus' => $soldeInclus, 'sorties' => $proj['sorties'], 'entrees' => $proj['entrees'], 'reserve' => $reserve,
        'min' => $proj['min'], 'min_jour' => $proj['min_jour'], 'points' => $proj['points'], 'evenements' => $proj['evenements'],
        'entree' => $entree, 'fin' => $fin, 'epargne' => array_sum(array_map(fn($c) => (int)($c['solde'] ?? 0), $epargne)),
        'enveloppes' => $envs, 'non_classe_n' => (int)$nonClasse['n'], 'non_classe_cents' => -(int)$nonClasse['s'], 'non_classe_vieux' => (int)$nonClasse['vieux'],
        'dernier_import' => $dernierImport, 'jours_import' => $joursImport, 'doutes' => $doutes, 'soldes' => $soldes, 'orphelines_n' => count(saisies_orphelines($aujourdhui)),
        'zone_serree' => $proj['min'] < reglage('zone_serree_cents'),
    ];
}

/** Dépenses et remboursements à classer, regroupés par marchand (R-10). Clé : marchand normalisé. */
function a_classer_par_marchand(): array
{
    $rows = q("SELECT t.*, k.nom compte FROM transactions t LEFT JOIN comptes k ON k.id = t.compte_id WHERE t.etat_vie = 'active' AND t.etat_classement = 'a_classer'
               AND t.etat_banque <> 'disparue' AND t.nature IN ('depense','remboursement') ORDER BY COALESCE(t.date_achat, t.date_tx) DESC, t.id DESC")->fetchAll();
    $g = [];
    foreach ($rows as $t) {
        $k = marchand_norme((string)($t['marchand'] ?: $t['marchand_brut']));
        $g[$k] ??= ['motif' => $k, 'nom' => $t['marchand'] ?: $t['marchand_brut'], 'lignes' => [], 'total' => 0];
        $g[$k]['lignes'][] = $t; $g[$k]['total'] += (int)$t['montant_cents'];
    }
    uasort($g, fn($a, $b) => [count($b['lignes']), -abs($b['total'])] <=> [count($a['lignes']), -abs($a['total'])]);
    return $g;
}

/* ---------------------------------------------------------------- Saisies sans ligne de banque (R-08) */

/**
 * Saisies par carte restées seules : plus vieilles que la fenêtre de jumelage, alors qu'un import réussi a été reçu après
 * pour leur compte (ou pour n'importe quel compte si la saisie n'en a pas). Elles risquent d'être comptées deux fois.
 */
function saisies_orphelines(string $aujourdhui): array
{
    return q("SELECT t.*, k.nom compte FROM transactions t LEFT JOIN comptes k ON k.id = t.compte_id
              WHERE t.source = 'manuelle' AND t.etat_vie = 'active' AND t.mode = 'carte' AND COALESCE(t.date_achat, t.date_tx) < ?
              AND EXISTS (SELECT 1 FROM imports i WHERE i.statut = 'ok' AND DATE(i.recu_le) > COALESCE(t.date_achat, t.date_tx)
                          AND (t.compte_id IS NULL OR EXISTS (SELECT 1 FROM soldes s WHERE s.import_id = i.id AND s.compte_id = t.compte_id)))
              ORDER BY COALESCE(t.date_achat, t.date_tx) DESC, t.id DESC", [jour_plus($aujourdhui, -reglage('jumelage_fenetre_jours'))])->fetchAll();
}

/** Lignes de banque auxquelles une saisie orpheline peut être jumelée : même compte (ou tous), même signe, à orpheline_fenetre_jours près. */
function candidats_orpheline(array $s): array
{
    $j = (string)($s['date_achat'] ?? $s['date_tx']); $f = reglage('orpheline_fenetre_jours');
    $sql = "SELECT t.*, k.nom compte FROM transactions t LEFT JOIN comptes k ON k.id = t.compte_id WHERE t.source <> 'manuelle' AND t.etat_vie = 'active'
            AND t.etat_banque = 'comptee' AND t.ventilee = 0 AND t.date_tx BETWEEN ? AND ? AND SIGN(t.montant_cents) = SIGN(?)";
    $a = [jour_plus($j, -$f), jour_plus($j, $f), (int)$s['montant_cents']];
    if ($s['compte_id'] !== null) { $sql .= ' AND t.compte_id = ?'; $a[] = (int)$s['compte_id']; }
    return q($sql . ' ORDER BY ABS(t.montant_cents - ?), ABS(DATEDIFF(t.date_tx, ?))', [...$a, (int)$s['montant_cents'], $j])->fetchAll();
}

/* ---------------------------------------------------------------- Mois : entrées, flux, bilan */

const LIBELLE_PRETS = 'Remboursement de prêts';

/**
 * Versements vers un prêt suivi (R-03) : jambes sortantes de virement ou de paiement dont l'autre jambe (R-04) est sur un compte de type prêt.
 * Les paiements de carte de crédit n'y sont pas : les achats sont déjà comptés sur la carte. Retourne des cents positifs.
 */
function prets_rembourses(string $debut, string $fin): int
{
    return -(int)q("SELECT COALESCE(SUM(l.montant_cents), 0) FROM lignes_comptees l JOIN transactions t ON t.id = l.transaction_id
                    JOIN transactions p ON p.id = t.lien_virement_id JOIN comptes k ON k.id = p.compte_id
                    WHERE l.jour BETWEEN ? AND ? AND l.montant_cents < 0 AND l.nature IN ('virement','paiement_carte') AND k.type = 'pret'", [$debut, $fin])->fetchColumn();
}

/** Même chose par mois (pour les tendances). */
function prets_rembourses_par_mois(string $debut): array
{
    return q("SELECT DATE_FORMAT(l.jour, '%Y-%m') m, ? cat, -SUM(l.montant_cents) s FROM lignes_comptees l JOIN transactions t ON t.id = l.transaction_id
              JOIN transactions p ON p.id = t.lien_virement_id JOIN comptes k ON k.id = p.compte_id
              WHERE l.jour >= ? AND l.montant_cents < 0 AND l.nature IN ('virement','paiement_carte') AND k.type = 'pret' GROUP BY m ORDER BY m", [LIBELLE_PRETS, $debut])->fetchAll();
}

function totaux_mois(string $periode): array
{
    [$a, $b] = periode_bornes($periode);
    $entrees = []; $sorties = [];
    $rows = q("SELECT l.nature, l.montant_cents, l.marchand, l.categorie_id, c.nom cat, c.groupe FROM lignes_comptees l LEFT JOIN categories c ON c.id = l.categorie_id
               WHERE l.jour BETWEEN ? AND ? AND l.nature IN ('depense','revenu','remboursement')", [$a, $b])->fetchAll();
    foreach ($rows as $r) {
        $m = (int)$r['montant_cents'];
        if ($r['nature'] === 'revenu') { $k = $r['cat'] ?? ($r['marchand'] ?: 'Revenu'); $entrees[$k] = ($entrees[$k] ?? 0) + $m; }
        else { $k = $r['cat'] ?? 'À classer'; $sorties[$k] = ($sorties[$k] ?? 0) - $m; }
    }
    $prets = prets_rembourses($a, $b);
    if ($prets > 0) $sorties[LIBELLE_PRETS] = ($sorties[LIBELLE_PRETS] ?? 0) + $prets;
    // Un remboursement plus gros que les dépenses d'une catégorie ne crée pas de flux négatif : il devient une entrée.
    foreach ($sorties as $k => $v) if ($v < 0) { $entrees['Remboursements'] = ($entrees['Remboursements'] ?? 0) - $v; unset($sorties[$k]); }
    return ['entrees' => $entrees, 'sorties' => $sorties, 'total_entrees' => array_sum($entrees), 'total_sorties' => array_sum($sorties)];
}

/** Retraits au guichet (reconnus par retrait_motifs, mot entier) et comptant saisi, pour un mois. Un repère seulement : aucun calcul n'en dépend (R-32). */
function comptant_mois(string $periode): array
{
    [$a, $b] = periode_bornes($periode);
    $motifs = array_values(array_filter(array_map(fn($m) => marchand_norme($m), explode(',', (string)reglage('retrait_motifs')))));
    $retire = 0;
    foreach (q("SELECT marchand, marchand_brut, montant_cents FROM transactions WHERE source <> 'manuelle' AND etat_vie = 'active' AND etat_banque = 'comptee'
                AND montant_cents < 0 AND date_tx BETWEEN ? AND ?", [$a, $b])->fetchAll() as $t) {
        $texte = ' ' . marchand_norme($t['marchand'] . ' ' . $t['marchand_brut']) . ' ';
        foreach ($motifs as $m) if (str_contains($texte, ' ' . $m . ' ')) { $retire -= (int)$t['montant_cents']; break; }
    }
    $saisi = -(int)q("SELECT COALESCE(SUM(montant_cents), 0) FROM lignes_comptees WHERE source = 'manuelle' AND mode = 'comptant' AND nature = 'depense' AND jour BETWEEN ? AND ?", [$a, $b])->fetchColumn();
    return ['retire' => $retire, 'saisi' => $saisi, 'sans_explication' => max(0, $retire - $saisi)];
}

function transactions_liste(array $filtre, int $limite): array
{
    $w = ['1=1']; $a = [];
    if (!empty($filtre['debut'])) { $w[] = 'COALESCE(t.date_achat, t.date_tx) >= ?'; $a[] = $filtre['debut']; }
    if (!empty($filtre['fin'])) { $w[] = 'COALESCE(t.date_achat, t.date_tx) <= ?'; $a[] = $filtre['fin']; }
    if (!empty($filtre['categorie'])) { $w[] = '(t.categorie_id = ? OR EXISTS (SELECT 1 FROM ventilations v WHERE v.transaction_id = t.id AND v.categorie_id = ?))'; $a[] = (int)$filtre['categorie']; $a[] = (int)$filtre['categorie']; }
    if (!empty($filtre['nature'])) { $w[] = 't.nature = ?'; $a[] = $filtre['nature']; }
    if (!empty($filtre['natures'])) { $w[] = 't.nature IN (' . implode(',', array_fill(0, count($filtre['natures']), '?')) . ')'; array_push($a, ...$filtre['natures']); }
    if (!empty($filtre['classement'])) { $w[] = 't.etat_classement = ?'; $a[] = $filtre['classement']; }
    if (!empty($filtre['vie'])) { $w[] = 't.etat_vie = ?'; $a[] = $filtre['vie']; }
    if (!empty($filtre['recherche'])) { $w[] = '(t.marchand LIKE ? OR t.marchand_brut LIKE ? OR t.note LIKE ?)'; $x = '%' . $filtre['recherche'] . '%'; array_push($a, $x, $x, $x); }
    if (!empty($filtre['source'])) { $w[] = 't.source = ?'; $a[] = $filtre['source']; }
    // Curseur (R-22) : seulement les lignes après la dernière de la page précédente, dans le même ordre. Pas d'OFFSET.
    if (!empty($filtre['avant'])) { $w[] = '(COALESCE(t.date_achat, t.date_tx), t.id) < (?, ?)'; $a[] = (string)$filtre['avant'][0]; $a[] = (int)$filtre['avant'][1]; }
    $sql = 'SELECT t.*, c.nom cat, k.nom compte FROM transactions t LEFT JOIN categories c ON c.id = t.categorie_id LEFT JOIN comptes k ON k.id = t.compte_id
            WHERE ' . implode(' AND ', $w) . ' ORDER BY COALESCE(t.date_achat, t.date_tx) DESC, t.id DESC LIMIT ' . max(1, $limite);
    return q($sql, $a)->fetchAll();
}

/**
 * Abonnements (R-45) : lignes comptées de la catégorie « Abonnements » des 12 derniers mois, regroupées par marchand,
 * avec le total et la fréquence devinée. Le total général égale la somme de la catégorie.
 */
function abonnements(string $aujourdhui): array
{
    $cat = q("SELECT id FROM categories WHERE nom = 'Abonnements' LIMIT 1")->fetchColumn();
    if (!$cat) return ['lignes' => [], 'total' => 0];
    $debut = jour_plus(periode_bornes(periode_mois($aujourdhui))[0], -(int)env('ABONNEMENTS_JOURS', '365'));
    $par = [];
    foreach (q('SELECT jour, marchand, montant_cents FROM lignes_comptees WHERE categorie_id = ? AND jour >= ? ORDER BY jour', [(int)$cat, $debut])->fetchAll() as $r) {
        $k = marchand_norme((string)$r['marchand']);
        $par[$k] ??= ['nom' => $r['marchand'], 'total' => 0, 'jours' => []];
        $par[$k]['total'] -= (int)$r['montant_cents']; $par[$k]['jours'][] = $r['jour'];
    }
    foreach ($par as &$a) $a['frequence'] = deviner_frequence($a['jours'], reglage('recurrence_detection_min'), reglage('recurrence_fenetre_jours'));
    unset($a);
    uasort($par, fn($x, $y) => $y['total'] <=> $x['total']);
    return ['lignes' => $par, 'total' => array_sum(array_column($par, 'total'))];
}

/** Une page de transactions : les lignes et le curseur de la suivante (null s'il n'y en a plus). On lit une ligne de plus pour le savoir. */
function transactions_page(array $filtre, int $limite): array
{
    $l = transactions_liste($filtre, $limite + 1);
    $suite = null;
    if (count($l) > $limite) {
        $l = array_slice($l, 0, $limite);
        $der = end($l);
        $suite = [(string)($der['date_achat'] ?? $der['date_tx']), (int)$der['id']];
    }
    return ['lignes' => $l, 'suite' => $suite];
}

/** Tendances : dépensé net par catégorie et par mois sur N mois (comptes actifs, lignes qui comptent). */
function tendances(string $aujourdhui, int $mois): array
{
    $fin = periode_mois($aujourdhui);
    $p = $fin;
    for ($k = 1; $k < $mois; $k++) $p = periode_precedente($p);
    [$debut] = periode_bornes($p);
    $rows = q("SELECT DATE_FORMAT(l.jour, '%Y-%m') m, COALESCE(c.nom, 'À classer') cat, -SUM(l.montant_cents) s FROM lignes_comptees l
               LEFT JOIN categories c ON c.id = l.categorie_id WHERE l.jour >= ? AND l.nature IN ('depense','remboursement') GROUP BY m, cat ORDER BY m", [$debut])->fetchAll();
    $rows = array_merge($rows, prets_rembourses_par_mois($debut)); // R-03 : cohérent avec le Flux
    usort($rows, fn($x, $y) => $x['m'] <=> $y['m']);
    $rev = q("SELECT DATE_FORMAT(jour, '%Y-%m') m, SUM(montant_cents) s FROM lignes_comptees WHERE jour >= ? AND nature = 'revenu' GROUP BY m", [$debut])->fetchAll();
    $periodes = [];
    for ($x = $p; $x <= $fin; $x = periode_suivante($x)) $periodes[] = $x;
    return ['periodes' => $periodes, 'depenses' => $rows, 'revenus' => $rev];
}

/** Photo du bilan d'un mois (fonction 16). */
function bilan_donnees(string $periode): array
{
    $t = totaux_mois($periode);
    [, $fin] = periode_bornes($periode);
    $env = array_map(fn($e) => ['nom' => $e['nom'], 'disponible' => $e['disponible'], 'depense' => $e['depense'], 'reste' => $e['reste']],
        array_filter(etats_enveloppes($fin), fn($e) => $e['periode'] === 'mois'));
    return ['periode' => $periode, 'entrees' => $t['total_entrees'], 'sorties' => $t['total_sorties'], 'net' => $t['total_entrees'] - $t['total_sorties'],
        'par_categorie' => $t['sorties'], 'par_source' => $t['entrees'], 'enveloppes' => array_values($env)];
}

/** Effet concret d'un changement, montré avant de l'appliquer. */
function effet_reglage(string $cle, string $nouvelle): string
{
    $auj = aujourdhui();
    if ($cle === 'zone_serree_cents') {
        $a = accueil($auj);
        $avant = $a['min'] < reglage('zone_serree_cents'); $apres = $a['min'] < (int)$nouvelle;
        return 'Point le plus bas d\'ici la prochaine entrée : ' . montant_format($a['min']) . ' le ' . date_courte($a['min_jour']) . '. Zone serrée : ' . ($avant ? 'oui' : 'non') . ' maintenant, ' . ($apres ? 'oui' : 'non') . ' après.';
    }
    if (in_array($cle, ['seuil_attention_points', 'seuil_trop_vite_points'], true)) {
        $att = $cle === 'seuil_attention_points' ? (int)$nouvelle : reglage('seuil_attention_points');
        $trop = $cle === 'seuil_trop_vite_points' ? (int)$nouvelle : reglage('seuil_trop_vite_points');
        $chg = [];
        foreach (etats_enveloppes($auj) as $e) {
            $n = etat_enveloppe($e['depense'], $e['disponible'], jours_ecoules($auj, $e['periode'] === 'annee' ? periode_annee($auj) : periode_mois($auj)), $e['jours_periode'], $att, $trop);
            if ($n !== $e['etat']) $chg[] = $e['nom'] . ' passe de « ' . ETATS[$e['etat']] . ' » à « ' . ETATS[$n] . ' »';
        }
        return $chg ? implode('. ', $chg) . '.' : 'Aucune enveloppe ne change d\'état aujourd\'hui.';
    }
    if ($cle === 'disponible_inclut_enveloppes') {
        $a = accueil($auj);
        return 'Disponible aujourd\'hui : ' . montant_format($a['disponible']) . ' maintenant, ' . montant_format($nouvelle === '1' ? $a['solde_inclus'] - $a['sorties'] - reserve_enveloppes(array_filter($a['enveloppes'], fn($e) => $e['periode'] === 'mois'), jours_entre($auj, $a['fin'])) : $a['solde_inclus'] - $a['sorties']) . ' après.';
    }
    if ($cle === 'entree_horizon_min_cents') {
        $a = accueil($auj);
        $b = avec_reglage($cle, $nouvelle, fn() => accueil($auj));
        $borne = fn($x) => $x['entree'] ? $x['entree']['recurrence']['nom'] . ' le ' . date_courte($x['entree']['jour']) : 'aucune';
        return 'Disponible aujourd\'hui : ' . montant_format($a['disponible']) . ' maintenant (jusqu\'à ' . $borne($a) . '), ' . montant_format($b['disponible']) . ' après (jusqu\'à ' . $borne($b) . ').';
    }
    return 'La nouvelle valeur s\'applique dès la prochaine page.';
}
