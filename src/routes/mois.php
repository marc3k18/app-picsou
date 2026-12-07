<?php
declare(strict_types=1);
/* Vues du mois : Entrées (20), Flux et bilan du mois (7, 21), À venir : récurrences et calendrier des sorties (19, 10),
 * Tendances (11), Dettes (12), Bilans mensuels (16), État de la synchro. */

function vue_entrees(): string
{
    $p = periode_demandee();
    [$a, $b] = periode_bornes($p);
    $rev = q("SELECT t.*, c.nom cat, k.nom compte FROM transactions t LEFT JOIN categories c ON c.id = t.categorie_id LEFT JOIN comptes k ON k.id = t.compte_id
              WHERE t.nature = 'revenu' AND t.etat_vie = 'active' AND t.etat_banque = 'comptee' AND COALESCE(t.date_achat, t.date_tx) BETWEEN ? AND ? ORDER BY t.date_tx", [$a, $b])->fetchAll();
    $recu = array_sum(array_map(fn($t) => (int)$t['montant_cents'], $rev));
    $attendues = array_filter(echeancier($a, $b, aujourdhui()), fn($o) => $o['recurrence']['sens'] === 'entree');
    $prevu = array_sum(array_column($attendues, 'prevu'));
    $h = '';
    $h .= '<section class="carte duo"><div class="entre"><span>Reçu</span><strong>' . e(montant_format($recu)) . '</strong></div><div><span>Prévu</span><strong>' . e(montant_format($prevu)) . '</strong></div></section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('entree') . 'Reçues</h2><ul class="liste">' . ($rev ? implode('', array_map('ligne_tx', $rev)) : '<li>Rien encore ce mois-ci.</li>') . '</ul></section>';
    $pas = array_filter($attendues, fn($o) => $o['trouvee'] === null);
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('horloge') . 'Attendues, pas encore reçues</h2><ul class="evts">';
    foreach ($pas as $o) $h .= '<li><span>' . e(date_courte($o['jour']) . ' : ' . $o['recurrence']['nom']) . ' <em class="' . ($o['statut'] === 'en_retard' ? 'retard' : '') . '">' . e(STATUTS[$o['statut']]) . '</em></span>' . m($o['prevu']) . '</li>';
    if (!$pas) $h .= '<li><span>Aucune.</span></li>';
    $h .= '</ul></section>';
    return $h;
}

function vue_flux(): string
{
    $p = periode_demandee();
    $t = totaux_mois($p);
    $sk = sankey($t['entrees'], $t['sorties'], reglage('sankey_noeuds_max'));
    $h = '';
    $h .= '<section class="carte duo"><div class="entre"><span>Entré</span><strong>' . e(montant_format($t['total_entrees'])) . '</strong></div><div class="sort"><span>Sorti</span><strong>' . e(montant_format($t['total_sorties'])) . '</strong></div></section>';
    $h .= '<p class="carte petit">Reste du mois : <strong>' . e(montant_format($t['total_entrees'] - $t['total_sorties'], true)) . '</strong>. Les virements entre tes comptes et les paiements de carte ne comptent ni comme entrée ni comme dépense.</p>';
    $cm = comptant_mois($p);
    if ($cm['retire'] || $cm['saisi']) $h .= '<p class="carte petit">Comptant : ' . e(montant_format($cm['retire'])) . ' retirés, ' . e(montant_format($cm['saisi'])) . ' saisis'
        . ($cm['sans_explication'] ? ', <strong>' . e(montant_format($cm['sans_explication'])) . ' sans explication</strong>' : '') . '. Un repère seulement : saisis tes dépenses payées comptant pour qu\'elles comptent.</p>';
    $h .= '<section class="carte"><div class="graphique haut" data-graphique="flux" data-source="/api/flux?mois=' . e($p) . '" role="img" aria-label="Flux du mois, détail dans la liste ci-dessous"></div>';
    $h .= '<h2>En liste</h2><ul class="evts">';
    foreach ($sk['entrees'] as $k => $v) $h .= '<li><span>' . e($k) . '</span>' . m((int)$v, true) . '</li>';
    $nomsCat = array_column(categories(), 'nom', 'id'); // une seule lecture (R-30)
    $couleurs = array_column(categories(), 'couleur', 'nom');
    foreach ($sk['sorties'] as $k => $v) {
        $cid = array_search($k, $nomsCat, true);
        [$a, $b] = periode_bornes($p);
        $lien = $cid ? '<a href="/transactions?categorie=' . (int)$cid . '&amp;debut=' . e($a) . '&amp;fin=' . e($b) . '">' . e($k) . '</a>' : e($k);
        $h .= '<li><span>' . pastille((string)($couleurs[$k] ?? '')) . $lien . '</span>' . m(-(int)$v) . '</li>';
    }
    $h .= '</ul></section>';
    $ab = abonnements(aujourdhui());
    if ($ab['lignes']) {
        $freq = FREQUENCES;
        $h .= '<details class="carte"><summary>Abonnements : ' . e(montant_format($ab['total'])) . ' sur 12 mois</summary><ul class="evts">';
        foreach ($ab['lignes'] as $a) $h .= '<li><span>' . e($a['nom']) . ' <span class="petit">' . e(count($a['jours']) . ' fois' . ($a['frequence'] ? ', ' . $freq[$a['frequence']] : '')) . '</span></span>' . m($a['total']) . '</li>';
        $h .= '</ul></details>';
    }
    $fige = vue_bilans($p);
    if ($fige !== '') $h .= '<h2 class="section">Bilan figé du mois</h2>' . $fige;
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('barres') . 'Bilan des derniers mois</h2><div class="graphique" data-graphique="bilan" data-source="/api/bilan" role="img" aria-label="Entré contre sorti, mois par mois"></div></section>';
    return $h;
}

if ($chemin === '/api/flux' && $methode === 'GET') {
    $t = totaux_mois(periode_demandee());
    json_sortie(sankey($t['entrees'], $t['sorties'], reglage('sankey_noeuds_max')));
}

if ($chemin === '/api/bilan' && $methode === 'GET') {
    $tend = tendances(aujourdhui(), (int)env('BILAN_MOIS', '6'));
    $sorties = []; foreach ($tend['depenses'] as $r) $sorties[$r['m']] = ($sorties[$r['m']] ?? 0) + (int)$r['s'];
    $entrees = []; foreach ($tend['revenus'] as $r) $entrees[$r['m']] = (int)$r['s'];
    json_sortie(['mois' => array_map('nom_periode', $tend['periodes']), 'cles' => $tend['periodes'],
        'entrees' => array_map(fn($p) => $entrees[$p] ?? 0, $tend['periodes']), 'sorties' => array_map(fn($p) => $sorties[$p] ?? 0, $tend['periodes'])]);
}

function vue_a_venir(): string
{
    $auj = aujourdhui();
    $p = periode_demandee();
    [$a, $b] = periode_bornes($p);
    $mois = echeancier($a, $b, $auj);
    $h = '';
    $aVerifier = (int)q("SELECT COUNT(*) FROM recurrences WHERE actif = 1 AND source = 'detectee'")->fetchColumn();
    if ($aVerifier) $h .= '<p class="bandeau orange">' . $aVerifier . ' récurrence(s) à vérifier : touche un nom pour l\'ouvrir, vérifie-la et enregistre-la. <a href="/admin/recurrences">Toutes les récurrences</a></p>';
    $passe = array_sum(array_map(fn($o) => $o['trouvee']['cents'] ?? 0, array_filter($mois, fn($o) => $o['recurrence']['sens'] === 'sortie' && $o['trouvee'])));
    $avenir = array_sum(array_map(fn($o) => $o['prevu'], array_filter($mois, fn($o) => $o['recurrence']['sens'] === 'sortie' && !$o['trouvee'])));
    $h .= '<section class="carte duo"><div><span>Déjà passé</span><strong>' . e(montant_format($passe)) . '</strong></div><div class="sort"><span>À venir</span><strong>' . e(montant_format($avenir)) . '</strong></div></section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('repeter') . 'Récurrences du mois</h2><table class="tableau"><thead><tr><th>Jour</th><th>Nom</th><th class="num">Montant</th><th>Statut</th></tr></thead><tbody>';
    foreach ($mois as $o) {
        $r = $o['recurrence'];
        $mt = $o['trouvee'] ? $o['trouvee']['cents'] : $o['prevu'];
        $h .= '<tr><td>' . e(date_courte($o['jour'])) . '</td><td><a href="/admin/recurrences#r' . (int)$r['id'] . '">' . e($r['nom']) . '</a>' . ($r['source'] === 'detectee' ? ' <span class="petit">(détectée)</span>' : '') . '</td><td class="num">' . m($r['sens'] === 'sortie' ? -$mt : $mt, true)
            . '</td><td><span class="statut statut-' . e($o['statut']) . '">' . e(STATUTS[$o['statut']]) . '</span>' . ($o['statut'] === 'montant_change' ? ' <span class="petit">prévu ' . e(montant_format($o['prevu'])) . '</span>' : '') . '</td></tr>';
    }
    if (!$mois) $h .= '<tr><td colspan="4">Aucune récurrence. Ajoute-les dans <a href="/admin/recurrences">Administration</a>.</td></tr>';
    $h .= '</tbody></table></section>';
    // Calendrier des sorties (fonction 10) : même calcul que l'Accueil, sur l'horizon choisi.
    $fin = jour_plus($auj, reglage('horizon_calendrier_jours'));
    $evts = array_filter(echeancier($auj, $fin, $auj), fn($o) => !$o['trouvee']);
    $parJour = [];
    foreach ($evts as $o) $parJour[$o['jour']][] = $o;
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('calendrier') . 'Calendrier des sorties</h2><p class="petit">Les ' . e((string)reglage('horizon_calendrier_jours')) . ' prochains jours. Prévisions : les dates peuvent bouger de quelques jours.</p><ol class="calendrier">';
    foreach ($parJour as $j => $os) {
        $h .= '<li><span class="cal-j">' . e(date_courte($j)) . '</span><ul>';
        foreach ($os as $o) $h .= '<li><span>' . e($o['recurrence']['nom']) . '</span>' . m($o['recurrence']['sens'] === 'sortie' ? -$o['prevu'] : $o['prevu'], true) . '</li>';
        $h .= '</ul></li>';
    }
    if (!$parJour) $h .= '<li>Rien de prévu.</li>';
    $h .= '</ol></section>';
    return $h;
}

function vue_tendances(): string
{
    $n = reglage('tendances_mois');
    $t = tendances(aujourdhui(), $n);
    $prem = q("SELECT MIN(date_tx) FROM transactions WHERE source <> 'manuelle' AND etat_vie = 'active'")->fetchColumn();
    $h = '';
    if (!$prem || $prem > periode_bornes($t['periodes'][0])[0]) $h .= '<p class="bandeau orange">L\'historique commence le ' . e($prem ? date_longue($prem) : 'jour de la première synchro') . ' : les mois d\'avant sont vides, pas à zéro.</p>';
    $h .= '<section class="carte"><div class="graphique haut" data-graphique="tendances" data-source="/api/tendances" role="img" aria-label="Dépenses par catégorie, mois par mois"></div></section>';
    $tab = [];
    foreach ($t['depenses'] as $r) $tab[$r['cat']][$r['m']] = (int)$r['s'];
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('barres') . 'Moyenne par mois</h2><ul class="evts">';
    arsort($tab);
    foreach ($tab as $cat => $v) $h .= '<li><span>' . e($cat) . '</span>' . m(intdiv(array_sum($v), max(1, count($v)))) . '</li>';
    $h .= '</ul></section>';
    return $h;
}

if ($chemin === '/api/tendances' && $methode === 'GET') {
    $t = tendances(aujourdhui(), reglage('tendances_mois'));
    $series = [];
    foreach ($t['depenses'] as $r) $series[$r['cat']][$r['m']] = (int)$r['s'];
    $out = [];
    $couleurs = array_column(categories(true), 'couleur', 'nom'); // R-26 : la couleur choisie dans Administration
    foreach ($series as $cat => $v) $out[] = ['nom' => (string)$cat, 'valeurs' => array_map(fn($p) => $v[$p] ?? 0, $t['periodes']), 'couleur' => $couleurs[$cat] ?? null];
    json_sortie(['mois' => array_map('nom_periode', $t['periodes']), 'series' => $out]);
}

function vue_dettes(): string
{
    $h = '';
    $soldes = soldes_actuels();
    $dettes = array_filter($soldes, fn($c) => in_array($c['type'], ['carte', 'pret'], true));
    foreach ($dettes as $c) {
        $du = $c['solde'] === null ? null : abs(min(0, (int)$c['solde']));
        $h .= '<section class="carte"><div class="ligne-titre"><h2>' . e($c['nom']) . '</h2><strong class="moyen">' . ($du === null ? 'aucun solde' : e(montant_format($du))) . '</strong></div><ul class="simple petit">';
        if ($c['dette_taux_pb'] !== null) $h .= '<li>Taux : ' . e(number_format((int)$c['dette_taux_pb'] / 100, 2, ',', ' ')) . ' %</li>'; // technique : points de base en pourcentage
        if ($c['dette_min_cents'] !== null) $h .= '<li>Paiement minimum : ' . e(montant_format((int)$c['dette_min_cents'])) . ($c['dette_jour'] ? ' le ' . (int)$c['dette_jour'] . ' du mois' : '') . '</li>';
        if ($du && $c['dette_taux_pb'] !== null) {
            $h .= '<li>Intérêts d\'un mois à ce solde : environ ' . e(montant_format(interets_mois($du, (int)$c['dette_taux_pb']))) . '</li>';
            if ($c['dette_min_cents']) {
                $n = mois_pour_rembourser($du, (int)$c['dette_taux_pb'], (int)$c['dette_min_cents'], (int)env('DETTE_MOIS_MAX', '600'));
                $h .= '<li>' . ($n === null ? 'Au paiement minimum, le solde ne baisse pas assez.' : 'Au paiement minimum : remboursée dans ' . $n . ' mois.') . '</li>';
            }
        }
        $paye = q("SELECT COALESCE(SUM(montant_cents), 0) FROM transactions WHERE compte_id = ? AND nature IN ('paiement_carte','virement') AND montant_cents > 0 AND etat_vie = 'active' AND etat_banque = 'comptee' AND date_tx >= ?", [$c['id'], periode_bornes(periode_mois(aujourdhui()))[0]])->fetchColumn();
        $h .= '<li>Payé ce mois-ci : ' . e(montant_format((int)$paye)) . ' (un paiement est un virement, pas une dépense)</li></ul></section>';
    }
    if (!$dettes) $h .= '<p class="carte">Aucune carte ni aucun prêt suivi. Ajoute-les dans <a href="/admin/comptes">Administration, Comptes</a>.</p>';
    return $h;
}

function vue_placements(): string
{
    $p = placements_donnees();
    $total = array_sum(array_column($p, 'valeur'));
    $h = '';
    if (!$p) { $h .= '<p class="carte">Aucun placement. Ajoute-en un dans <a href="/admin/comptes">Administration, Comptes</a> avec le type Placement.</p>'; page('Placements', $h, 'plus'); }
    $gains = array_filter($p, fn($x) => $x['gain'] !== null);
    $h .= '<section class="carte heros-placements"><p class="sous">Valeur totale</p><p class="chiffre">' . e(montant_format($total)) . '</p>'
        . '<p class="petit">' . count($p) . ' placements, chacun à la date de son dernier relevé.'
        . ($gains ? ' Gain connu : ' . e(montant_format(array_sum(array_column($gains, 'gain')))) . ' sur ' . e(montant_format(array_sum(array_column($gains, 'cout')))) . ' versés (' . e(implode(', ', array_map(fn($x) => $x['compte']['nom'], $gains))) . ').' : '') . '</p></section>';
    // Où est l'argent : barres classées, une seule couleur.
    $max = max(array_column($p, 'valeur')) ?: 1;
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('avoir') . 'Où est ton argent</h2><ul class="rangs">';
    foreach ($p as $x) {
        $pct = $total ? round($x['valeur'] * 100 / $total) : 0; // technique : part en pour cent
        $h .= '<li><div class="rang-tete"><span>' . e($x['compte']['nom']) . '</span><strong>' . e(montant_format($x['valeur'])) . '</strong></div>'
            . '<div class="rang-barre" role="img" aria-label="' . e($x['compte']['nom'] . ', ' . $pct . ' % du total') . '"><div data-pct="' . round($x['valeur'] * 100 / $max, 1) . '"></div></div>'
            . '<span class="petit">' . $pct . ' % du total</span></li>';
    }
    $h .= '</ul></section>';
    // Rendement sur 12 mois : seulement les taux connus, chacun avec sa source et sa date.
    $r12 = [];
    foreach ($p as $id => $x) foreach ($x['taux'] as $t) if ($t['periode'] === '12 derniers mois') $r12[$id] = ['x' => $x, 't' => $t];
    if ($r12) {
        uasort($r12, fn($a, $b) => $b['t']['pc'] <=> $a['t']['pc']);
        $maxT = max(array_map(fn($r) => abs($r['t']['pc']), $r12)) ?: 1;
        $h .= '<section class="carte"><h2 class="t-ic">' . icone('courbe') . 'Rendement sur 12 mois</h2><p class="petit">Tel que publié par chaque institution, à la date de son relevé. Les méthodes diffèrent : à lire comme un ordre de grandeur, pas un classement au dixième près.</p><ul class="rangs">';
        foreach ($r12 as $r) {
            $h .= '<li><div class="rang-tete"><span>' . e($r['x']['compte']['nom']) . '</span><strong>' . e(pct_format($r['t']['pc'])) . '</strong></div>'
                . '<div class="rang-barre"><div class="' . ($r['t']['pc'] < 0 ? 'negatif' : '') . '" data-pct="' . round(abs($r['t']['pc']) * 100 / $maxT, 1) . '"></div></div>'
                . '<span class="petit">' . e($r['t']['methode'] . ', au ' . date_courte((string)$r['x']['date'])) . '</span></li>';
        }
        $h .= '</ul></section>';
    }
    // Une fiche par placement.
    foreach ($p as $id => $x) {
        $c = $x['compte'];
        $h .= '<section class="carte placement"><div class="ligne-titre"><h2>' . e($c['nom']) . '</h2><strong class="moyen">' . e(montant_format($x['valeur'])) . '</strong></div>'
            . '<p class="petit">' . e(trim(($c['regime'] ? $c['regime'] . ', ' : '') . $c['institution'] . ', au ' . date_longue((string)$x['date']) . ' (' . $x['source'] . ')')) . '</p>';
        if ($x['gain'] !== null) $h .= '<div class="duo"><div><span>Versé</span><strong>' . e(montant_format((int)$x['cout'])) . '</strong></div><div class="entre"><span>Gain</span><strong>' . e(montant_format((int)$x['gain'], true)) . '</strong></div></div>';
        if (count($x['points']) >= 2) { // technique : une courbe demande deux points
            $h .= '<div class="graphique petit-graphique" data-graphique="placement" data-source="/api/placement/' . (int)$id . '" role="img" aria-label="Valeur de ' . e($c['nom']) . ' à chaque relevé, détail ci-dessous"></div>';
        }
        if ($x['periodes']) {
            $h .= '<table class="tableau"><thead><tr><th>Période</th><th class="num">Versé</th><th class="num">Rendu</th><th class="num">Calculé</th></tr></thead><tbody>';
            foreach (array_reverse($x['periodes']) as $q) {
                $h .= '<tr><td>' . e(date_courte($q['debut']) . ' au ' . date_courte($q['fin'])) . '</td><td class="num">' . e(montant_format($q['cotisations'] - $q['retraits'])) . '</td><td class="num">' . m($q['variation'], true) . '</td><td class="num">' . ($q['dietz'] === null ? '' : e(pct_format($q['dietz']))) . '</td></tr>';
            }
            $h .= '</tbody></table><p class="petit">« Rendu » : ce que les placements ont rapporté, cotisations exclues. « Calculé » : rendement de la période selon Picsou, cotisations supposées étalées.</p>';
        }
        if ($x['taux']) {
            $h .= '<ul class="simple liste-montants">';
            foreach ($x['taux'] as $t) $h .= '<li><span>' . e($t['periode']) . '<br><span class="petit">' . e($t['methode']) . '</span></span><strong>' . e(pct_format((int)$t['pc'])) . '</strong></li>';
            $h .= '</ul>';
        } elseif (!$x['periodes']) {
            $h .= '<p class="petit">Pas encore de relevé : le rendement est inconnu. Envoie le relevé ou ajoute-le dans Administration, Comptes.</p>';
        }
        $h .= '</section>';
    }
    return $h;
}

if (preg_match('#^/api/placement/(\d+)$#', $chemin, $mm) && $methode === 'GET') {
    $p = placements_donnees()[(int)$mm[1]] ?? null;
    if (!$p) json_sortie(['erreur' => 'Placement inconnu.'], 404);
    json_sortie(['nom' => $p['compte']['nom'], 'points' => array_map(fn($d, $v) => [$d, $v], array_keys($p['points']), array_values($p['points']))]);
}

function vue_valeur_nette(): string
{
    $v = valeur_nette();
    $h = '';
    $h .= '<section class="carte"><div class="duo"><div class="entre"><span>Tu as</span><strong>' . e(montant_format($v['total_actifs'])) . '</strong></div>'
        . '<div class="sort"><span>Tu dois</span><strong>' . e(montant_format($v['total_passifs'])) . '</strong></div></div>'
        . '<p>Valeur nette : ' . m($v['nette'], true) . '</p>'
        . (isset($v['par_type']['placement']) ? '<p>Hors régimes enregistrés : ' . m($v['hors_placements'], true) . '</p><p class="petit">REER et RPDB : montants avant impôt. REEE : pour les études, subventions comprises.</p>' : '')
        . '</section>';
    $ligne = function (array $c): string {
        $quand = $c['type'] === 'placement' ? 'relevé du ' . date_courte((string)$c['date_solde']) : ($c['concilie'] ? 'concilié' : (string)$c['raison']);
        return '<li><span>' . e($c['nom']) . '<br><span class="petit">' . e(TYPES_COMPTE[$c['type']] . ', ' . $quand) . '</span></span><strong>' . e(montant_format(abs((int)$c['solde']))) . '</strong></li>';
    };
    $h .= '<section class="carte"><div class="ligne-titre"><h2 class="t-ic">' . icone('portefeuille') . 'Ce que tu as</h2></div><ul class="simple liste-montants">' . implode('', array_map($ligne, $v['actifs'])) . '</ul>';
    if ($v['par_type']) {
        $h .= '<p class="petit">' . e(implode(' · ', array_map(fn($t, $s) => TYPES_COMPTE[$t] . ' ' . montant_format($s), array_keys($v['par_type']), $v['par_type']))) . '</p>';
    }
    foreach ($v['actifs'] as $c) {
        if ($c['type'] !== 'epargne' || $c['cible_cents'] === null) continue;
        $cible = (int)$c['cible_cents']; $sol = (int)$c['solde'];
        $h .= '<p class="petit">Objectif ' . e($c['nom']) . ' : ' . e(montant_format($sol)) . ' sur ' . e(montant_format($cible)) . ' (' . e((string)min(100, intdiv(max(0, $sol) * 100, max(1, $cible)))) . ' %)'
            . ($c['cible_date'] ? ($sol >= $cible ? ', atteint.' : ', il faut ' . e(montant_format(epargne_par_mois($cible, $sol, aujourdhui(), (string)$c['cible_date']))) . ' par mois d\'ici le ' . e(date_longue((string)$c['cible_date'])) . '.') : '.') . '</p>';
    }
    $h .= '</section><section class="carte"><div class="ligne-titre"><h2 class="t-ic">' . icone('dette') . 'Ce que tu dois</h2></div><ul class="simple liste-montants">' . implode('', array_map($ligne, $v['passifs'])) . '</ul></section>';
    if ($v['sans_solde']) $h .= '<p class="carte petit">Sans solde, donc pas comptés : ' . e(implode(', ', array_column($v['sans_solde'], 'nom'))) . '.</p>';
    $h .= '<p class="petit carte">Seulement les comptes suivis dans Picsou. Les placements valent ce que disait leur dernier relevé : la bourse a pu bouger depuis. Détail et rendements : <a href="#placements">Placements</a>. Pour en ajouter ou les mettre à jour : <a href="/admin/comptes">Administration, Comptes</a>.</p>';
    return $h;
}

function vue_bilans(?string $periode = null): string
{
    $h = '';
    $rows = $periode === null ? q('SELECT * FROM bilans ORDER BY periode DESC, version DESC')->fetchAll()
        : q('SELECT * FROM bilans WHERE periode = ? ORDER BY version DESC', [$periode])->fetchAll();
    $vus = [];
    foreach ($rows as $r) {
        $d = json_decode($r['donnees'], true);
        $revise = isset($vus[$r['periode']]);
        $vus[$r['periode']] = true;
        $h .= '<section class="carte' . ($revise ? ' ancienne' : '') . '"><div class="ligne-titre"><h2>' . e(nom_periode($r['periode'])) . '</h2><span class="petit">version ' . (int)$r['version'] . ($revise ? ' (remplacée)' : '') . '</span></div>'
            . '<p class="petit">' . e($r['raison']) . ', le ' . e(substr(heure_locale($r['cree_le']), 0, 10)) . '</p>'
            . '<div class="duo"><div class="entre"><span>Entré</span><strong>' . e(montant_format((int)$d['entrees'])) . '</strong></div><div class="sort"><span>Sorti</span><strong>' . e(montant_format((int)$d['sorties'])) . '</strong></div></div>'
            . '<p>Net : ' . m((int)$d['net'], true) . '</p></section>';
    }
    if (!$rows && $periode === null) $h .= '<p class="carte">Le premier bilan sera pris ' . e((string)reglage('bilan_delai_jours')) . ' jour(s) après la fin du mois.</p>';
    return $h;
}

function vue_synchro(): string
{
    $h = '';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('portefeuille') . 'Comptes</h2><table class="tableau"><thead><tr><th>Compte</th><th class="num">Solde</th><th class="num">Écart</th><th>État</th></tr></thead><tbody>';
    foreach (soldes_actuels() as $c) {
        $h .= '<tr><td>' . e($c['nom']) . '<br><span class="petit">' . e($c['solde_le'] ? 'reçu le ' . substr(heure_locale($c['solde_le']), 0, 10) : 'jamais reçu') . ($c['synchro_banque_le'] ? ', banque ' . e(substr(heure_locale($c['synchro_banque_le']), 0, 10)) : '') . '</span></td><td class="num">' . ($c['solde'] === null ? '' : m((int)$c['solde'])) . '</td>'
            . '<td class="num">' . ($c['ecart'] === null ? '' : m((int)$c['ecart'], true)) . '</td><td>' . ($c['solde'] === null ? '<span class="statut">aucun</span>' : ($c['concilie'] ? '<span class="statut statut-passee">concilié</span>' : '<span class="statut statut-en_retard">non concilié</span>'))
            . ($c['etat_connexion'] && $c['etat_connexion'] !== 'good' ? '<br><span class="statut statut-en_retard">connexion : ' . e($c['etat_connexion']) . '</span>' : '') . '</td></tr>';
    }
    $h .= '</tbody></table></section>';
    $imps = q('SELECT * FROM imports ORDER BY id DESC LIMIT ' . (int)env('IMPORTS_LISTE', '20'))->fetchAll();
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('importer') . 'Imports</h2><ul class="simple">';
    foreach ($imps as $i) $h .= '<li><strong>' . e(substr(heure_locale($i['recu_le']), 0, 16)) . '</strong> · ' . e($i['source']) . ' · ' . (int)$i['lues'] . ' lues, ' . (int)$i['ajoutees'] . ' ajoutées, ' . (int)$i['mises_a_jour'] . ' mises à jour, ' . (int)$i['quarantaine'] . ' doublons probables, ' . (int)$i['disparues'] . ' disparues, ' . (int)$i['jumelees'] . ' jumelées' . ($i['statut'] === 'annule' ? ' · <em>annulé</em>' : '') . '</li>';
    if (!$imps) $h .= '<li>Aucun import encore.</li>';
    $h .= '</ul><p><a href="/admin/donnees">Annuler un import</a></p></section>';
    $ref = q('SELECT * FROM imports_refuses ORDER BY id DESC LIMIT 5')->fetchAll();
    if ($ref) {
        $h .= '<section class="carte"><h2 class="t-ic">' . icone('alerte') . 'Fichiers refusés</h2><ul class="simple">';
        foreach ($ref as $r) $h .= '<li>' . e(substr(heure_locale($r['le']), 0, 16) . ' : ' . $r['raison']) . '</li>';
        $h .= '</ul></section>';
    }
    return $h;
}


/* ---------------------------------------------------------------- Mois et Avoir (R-23) : une page, des sous-onglets; les anciennes adresses redirigent */

const VUES_MOIS = ['flux' => 'Flux', 'entrees' => 'Entrées', 'a-venir' => 'À venir', 'tendances' => 'Tendances'];

if ($chemin === '/mois' && $methode === 'GET') {
    $vue = isset(VUES_MOIS[$_GET['vue'] ?? '']) ? (string)$_GET['vue'] : 'flux';
    $p = periode_demandee();
    $onglets = '<nav class="onglets" aria-label="Vues du mois">';
    foreach (VUES_MOIS as $k => $l) {
        $onglets .= '<a href="/mois?vue=' . $k . ($k !== 'tendances' ? '&amp;mois=' . e($p) : '') . '"' . ($k === $vue ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    }
    $h = entete_page('Mois') . $onglets . '</nav>' . ($vue !== 'tendances' ? nav_mois('/mois?vue=' . $vue, $p) : '');
    $h .= match ($vue) { 'entrees' => vue_entrees(), 'a-venir' => vue_a_venir(), 'tendances' => vue_tendances(), default => vue_flux() };
    $graph = in_array($vue, ['flux', 'tendances'], true);
    page(VUES_MOIS[$vue], $h, 'mois', $graph ? ['graphiques' => true, 'page' => 'graphiques'] : []);
}

if ($chemin === '/avoir' && $methode === 'GET') {
    $h = entete_page('Avoir', 'Ce que tu as moins ce que tu dois')
        . vue_valeur_nette()
        . '<h2 class="section" id="dettes">Dettes</h2>' . vue_dettes()
        . '<h2 class="section" id="placements">Placements</h2>' . vue_placements();
    page('Avoir', $h, 'avoir', ['graphiques' => true, 'page' => 'graphiques']);
}

// Anciennes adresses : 303 vers la nouvelle place (le mois demandé suit).
$anciennes = ['/flux' => '/mois?vue=flux', '/entrees' => '/mois?vue=entrees', '/a-venir' => '/mois?vue=a-venir', '/tendances' => '/mois?vue=tendances',
    '/bilans' => '/mois?vue=flux', '/valeur-nette' => '/avoir', '/dettes' => '/avoir#dettes', '/placements' => '/avoir#placements', '/synchro' => '/admin/donnees'];
if (isset($anciennes[$chemin]) && $methode === 'GET') {
    $vers = $anciennes[$chemin];
    $m = (string)($_GET['mois'] ?? '');
    if (str_starts_with($vers, '/mois') && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) $vers .= '&mois=' . $m;
    rediriger($vers);
}
