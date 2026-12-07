<?php
declare(strict_types=1);
/* Day-to-day home screen: available today, then what goes out and comes in until the next income (mockup 3). */

if ($chemin === '/' && $methode === 'GET') {
    $auj = aujourdhui();
    $a = accueil($auj);
    $doute = (bool)$a['doutes'];
    $h = '<header class="tete accueil"><div><p class="sous">' . e(ucfirst(date_longue($auj))) . '</p><h1>Bonjour ' . e((string)reglage('prenom')) . '</h1></div></header>';
    // Available: the computation is shown as ledger lines, not hidden in a sentence (UI audit, section 8.4).
    $h .= '<section class="carte principale' . ($doute ? ' doute' : '') . '"><p class="petit">Disponible aujourd\'hui</p>';
    if ($doute) {
        $h .= '<p class="chiffre">non concilié</p><ul class="petit">' . implode('', array_map(fn($d) => '<li>' . e($d) . '</li>', $a['doutes'])) . '</ul>';
    } else {
        $h .= '<p class="chiffre">' . e(montant_format($a['disponible'])) . '</p>'
            . ($a['entree'] ? '<p class="petit">jusqu\'à ' . e($a['entree']['recurrence']['nom']) . ', ' . e(date_longue($a['entree']['jour'])) . '</p>' : '')
            . '<ul class="registre"><li><span>Comptes chèques</span>' . m($a['solde_inclus']) . '</li><li><span>Sort d\'ici là</span>' . m(-$a['sorties']) . '</li>'
            . ($a['reserve'] ? '<li><span>Rythme des enveloppes</span>' . m(-$a['reserve']) . '</li>' : '') . '</ul>';
    }
    $h .= '<p class="puces"><span>Épargne à côté : ' . e(montant_format($a['epargne'])) . '</span><span class="' . ($a['zone_serree'] ? 'serre' : '') . '">Point le plus bas : '
        . e(montant_format($a['min'])) . ' le ' . e(date_courte($a['min_jour'])) . '</span></p></section>';

    // To do: one line per thing to settle, each leading to the screen that settles it (R-23).
    $faire = [];
    if ($a['jours_import'] === null || $a['jours_import'] > reglage('synchro_alerte_jours')) {
        $faire[] = ['/admin/donnees', $a['jours_import'] === null ? 'Aucune synchro reçue encore' : 'Synchro en retard : il y a ' . $a['jours_import'] . ' jours', true];
    }
    if ($a['non_classe_n'] || $a['non_classe_vieux']) {
        $faire[] = ['/a-classer', $a['non_classe_n'] . ' transaction(s) à classer ce mois-ci' . ($a['non_classe_vieux'] ? ', et ' . $a['non_classe_vieux'] . ' plus anciennes' : ''), false];
    }
    $mv = (int)q("SELECT COUNT(*) FROM transactions WHERE etat_vie = 'active' AND etat_classement = 'a_classer' AND etat_banque <> 'disparue' AND mouvement_confirme = 0
                  AND nature IN ('virement','paiement_carte','revenu')")->fetchColumn();
    if ($mv) $faire[] = ['/a-classer', $mv . ' mouvement(s) à confirmer', false];
    $jum = count(propositions_jumelage());
    if ($jum) $faire[] = ['/saisie', $jum . ' jumelage(s) à confirmer', false];
    if ($a['orphelines_n']) $faire[] = ['/saisie#orphelines', $a['orphelines_n'] . ' saisie(s) sans ligne de banque', true];
    foreach ($a['soldes'] as $c) {
        if ($c['solde'] !== null && !$c['concilie']) $faire[] = ['/admin/compte/' . (int)$c['id'] . '#solde', 'Solde à vérifier : ' . $c['nom'], false];
    }
    $h .= '<section class="carte afaire col-d"><h2 class="t-ic">' . icone('coche') . 'À faire</h2><ul class="registre liens">';
    foreach ($faire as [$u, $l, $urgent]) $h .= '<li><a href="' . e($u) . '"' . ($urgent ? ' class="urgent"' : '') . '>' . e($l) . '</a></li>';
    if (!$faire) $h .= '<li><span>Rien à régler. Tout est à jour.</span></li>';
    $h .= '</ul></section>';

    $h .= '<section class="carte"><div class="ligne-titre"><h2 class="t-ic">' . icone('calendrier') . 'D\'ici la prochaine entrée</h2><span class="petit">' . ($a['entree'] ? e($a['entree']['recurrence']['nom'] . ', ' . date_courte($a['entree']['jour'])) : 'aucune attendue') . '</span></div>'
        . '<div class="duo"><div class="sort"><span>Sort</span><strong>' . e(montant_format($a['sorties'])) . '</strong></div><div class="entre"><span>Entre</span><strong>' . e(montant_format($a['entrees'])) . '</strong></div></div>';
    $h .= svg_projection($a['points'], reglage('zone_serree_cents'));
    $h .= '<ul class="evts">';
    foreach (array_slice($a['evenements'], 0, (int)env('ACCUEIL_LIGNES', '6')) as $ev) {
        $h .= '<li><span>' . e(date_courte($ev['jour']) . ' : ' . $ev['libelle']) . ($ev['statut'] === 'en_retard' ? ' <em class="retard">en retard</em>' : '') . '</span>' . m((int)$ev['cents'], true) . '</li>';
    }
    if (!$a['evenements']) $h .= '<li><span>Rien de prévu d\'ici là.</span></li>';
    $h .= '</ul><a href="/mois?vue=a-venir">Voir le calendrier complet</a></section>';

    $envs = array_filter($a['enveloppes'], fn($e) => $e['periode'] === 'mois');
    $h .= '<section class="carte col-d"><div class="ligne-titre"><h2 class="t-ic">' . icone('enveloppe') . 'Enveloppes</h2><a class="petit" href="/enveloppes">Toutes</a></div><ul class="registre">';
    foreach ($envs as $e) $h .= '<li><span>' . e($e['nom']) . ' <span class="petit etat-' . e($e['etat']) . '">' . e(ETATS[$e['etat']]) . '</span></span>' . m((int)$e['reste']) . '</li>';
    $h .= '</ul></section>';
    $h .= '<p class="pied"><a href="/journal">Picsou ' . e(APP_VERSION) . '</a></p><p class="bandeau nouveau" data-quoi-de-neuf="' . e(APP_VERSION) . '" hidden>Picsou a été mis à jour. <a href="/journal">Quoi de neuf</a></p>';
    page('Aujourd\'hui', $h, 'accueil', ['grille' => 'grille-accueil']);
}

if ($chemin === '/journal' && $methode === 'GET') {
    $h = entete_page('Journal des changements', 'Picsou ' . APP_VERSION);
    foreach (JOURNAL as [$v, $d, $lignes]) $h .= '<section class="carte"><h2>' . e($v) . '</h2><p class="petit">' . e(date_longue($d)) . '</p><ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $lignes)) . '</ul></section>';
    page('Journal', $h, 'plus');
}

// The "Plus" page is replaced by the account menu at the top; the old address goes back to the home screen.
if ($chemin === '/plus' && $methode === 'GET') rediriger('/');
