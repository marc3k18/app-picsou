<?php
declare(strict_types=1);
/* Enveloppes (fonctions 1, 2, 4, 5, 6, 9) et Remplir (fonction 3). */

function carte_enveloppe(array $e): string
{
    $annuel = $e['periode'] === 'annee';
    $h = '<a class="carte env lien" href="/enveloppe/' . (int)$e['id'] . '"><div class="ligne-titre"><h3>' . pastille((string)($e['couleur'] ?? '')) . e($e['nom']) . ($annuel ? ' <span class="petit">(annuelle)</span>' : '') . '</h3><strong class="moyen">' . e(montant_court($e['reste'])) . '</strong></div>'
        . '<div class="ligne-titre petit"><span>' . e(montant_court($e['depense'])) . ' dépensés sur ' . e(montant_court($e['disponible'])) . '</span><span>reste</span></div>'
        . '<div class="jauge" role="img" aria-label="' . e($e['pct'] . ' % dépensé') . '"><div class="jauge-' . e($e['etat']) . '" data-pct="' . (int)$e['pct'] . '"></div>'
            . '<span class="repere" data-pos="' . intdiv(100 * max(0, $e['jours_periode'] - $e['jours_restants']), max(1, $e['jours_periode'])) . '"></span></div>'
        . '<div class="ligne-titre petit">' . etat_badge($e['etat']) . '<span>' . ($e['par_jour'] !== null ? e(montant_format($e['par_jour'])) . ' par jour' : ($e['reste'] < 0 ? 'dépassé de ' . e(montant_format(-$e['reste'])) : 'plus rien')) . '</span></div>';
    if ($e['report'] && $e['report'] !== 0 && isset($e['chaine']) && count($e['chaine']) > 1) {
        $h .= '<p class="puce-report">' . e(montant_format($e['report'], true)) . ' reporté' . ($annuel ? '' : ' de ' . MOIS[(int)substr(periode_precedente(periode_mois(aujourdhui())), 5, 2) - 1]) . '</p>'; // technique
    }
    return $h . '</a>';
}

if ($chemin === '/enveloppes' && $methode === 'GET') {
    $auj = aujourdhui();
    $envs = etats_enveloppes($auj);
    $mens = array_filter($envs, fn($e) => $e['periode'] === 'mois');
    $h = entete_page('Enveloppes', ucfirst(MOIS[(int)substr($auj, 5, 2) - 1]) . ', ' . jours_restants($auj, periode_mois($auj)) . ' jours restants'); // technique
    $h .= '<section class="carte ligne-titre"><div><p class="petit">Total restant</p><p class="moyen">' . e(montant_court(array_sum(array_column($mens, 'reste')))) . ' <span class="petit">sur ' . e(montant_court(array_sum(array_column($mens, 'disponible')))) . '</span></p></div><a class="bouton" href="/remplir">Remplir</a></section>';
    foreach ($envs as $e) $h .= carte_enveloppe($e);
    if (!$envs) $h .= '<p>Aucune enveloppe. Crée-les dans <a href="/admin/enveloppes">Administration</a>.</p>';
    if (count($envs) > 1) {
        $opts = implode('', array_map(fn($e) => '<option value="' . (int)$e['id'] . '">' . e($e['nom']) . '</option>', $envs));
        $h .= '<details class="carte"><summary>Transférer entre enveloppes</summary>' . form_post('/transfert', '<label>De <select name="de">' . $opts . '</select></label><label>Vers <select name="vers">' . $opts . '</select></label><label>Montant <input name="montant" inputmode="decimal" required></label><label>Note <input name="note" maxlength="200"></label><button class="bouton">Transférer</button>') . '</details>';
    }
    $h .= '<p class="carte petit"><a href="/remplir">Remplir les enveloppes</a> · <a href="/admin/budget">Budget de chaque enveloppe</a> · <a href="/admin/enveloppes">Catégories et enveloppes</a></p>';
    page('Enveloppes', $h, 'enveloppes');
}

if ($chemin === '/transfert' && $methode === 'POST') {
    $de = (int)($_POST['de'] ?? 0); $vers = (int)($_POST['vers'] ?? 0);
    try { $c = montant_parse((string)($_POST['montant'] ?? '')); } catch (InvalidArgumentException $ex) { flash($ex->getMessage()); rediriger('/enveloppes'); }
    $env = []; foreach (enveloppes_liste() as $e) $env[(int)$e['id']] = $e;
    if (!$c || $de === $vers || !isset($env[$de], $env[$vers])) { flash('Transfert invalide.'); rediriger('/enveloppes'); }
    $groupe = bin2hex(random_bytes(16));
    $per = fn($id) => $env[$id]['periode'] === 'annee' ? periode_annee(aujourdhui()) : periode_mois(aujourdhui());
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 200) ?: null;
    transaction(function () use ($de, $vers, $c, $groupe, $per, $note) {
        // Deux jambes, somme nulle, journalisé. Aucun effet sur le disponible du jour.
        q('INSERT INTO mouvements_enveloppe (type, categorie_id, periode, montant_cents, groupe_id, note, cree_le) VALUES (\'transfert\', ?, ?, ?, ?, ?, ?)', [$de, $per($de), -$c, $groupe, $note, maintenant_utc()]);
        q('INSERT INTO mouvements_enveloppe (type, categorie_id, periode, montant_cents, groupe_id, note, cree_le) VALUES (\'transfert\', ?, ?, ?, ?, ?, ?)', [$vers, $per($vers), $c, $groupe, $note, maintenant_utc()]);
        journaliser('transfert', "enveloppes $de vers $vers", null, ['cents' => $c]);
    });
    flash('Transfert de ' . montant_format($c) . ' fait.');
    rediriger('/enveloppes');
}

if (preg_match('#^/enveloppe/(\d+)$#', $chemin, $mm) && $methode === 'GET') {
    $env = enveloppe_par_id((int)$mm[1]);
    if (!$env) refuser(404, 'Enveloppe introuvable.');
    $auj = aujourdhui();
    $e = etat_enveloppe_complet($env, $auj);
    $per = $e['periode_cle'];
    [$a, $b] = periode_bornes($per);
    $h = entete_page($env['nom'], nom_periode($per), '/enveloppes') . carte_enveloppe($e);
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('courbe') . 'Dépense contre le rythme idéal</h2><div class="graphique" data-graphique="enveloppe" data-source="/api/enveloppe/' . (int)$env['id'] . '" role="img" aria-label="Dépense cumulée comparée au rythme idéal"></div>'
        . '<p class="petit">Disponible ' . e(montant_format($e['disponible'])) . ' = budget ' . e(montant_format($e['budget'])) . ', report ' . e(montant_format($e['report'], true)) . ', ajustements ' . e(montant_format($e['ajustements'], true)) . '.</p></section>';
    $tx = transactions_liste(['debut' => $a, 'fin' => $b, 'categorie' => $env['id']], reglage('liste_max'));
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('liste') . 'Transactions</h2><ul class="liste">' . ($tx ? implode('', array_map('ligne_tx', $tx)) : '<li>Aucune pour l\'instant.</li>') . '</ul></section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('horloge') . 'Historique</h2><table class="tableau"><thead><tr><th>Période</th><th class="num">Report</th><th class="num">Dispo.</th><th class="num">Reste</th></tr></thead><tbody>';
    foreach (array_reverse($e['chaine']) as $c) $h .= '<tr><td>' . e(nom_periode($c['periode'])) . '</td><td class="num">' . m($c['report'], true) . '</td><td class="num">' . m($c['disponible']) . '</td><td class="num">' . m($c['reste']) . '</td></tr>';
    $h .= '</tbody></table><p><a href="/admin/enveloppes">Réglages de l\'enveloppe</a></p></section>';
    page($env['nom'], $h, 'enveloppes', ['graphiques' => true, 'page' => 'graphiques']);
}

if (preg_match('#^/api/enveloppe/(\d+)$#', $chemin, $mm) && $methode === 'GET') {
    $env = enveloppe_par_id((int)$mm[1]);
    if (!$env) json_sortie(['erreur' => 'introuvable'], 404);
    $auj = aujourdhui();
    $e = etat_enveloppe_complet($env, $auj);
    [$a, $b] = periode_bornes($e['periode_cle']);
    $parJour = [];
    foreach (q("SELECT jour, -SUM(montant_cents) s FROM lignes_comptees WHERE categorie_id = ? AND jour BETWEEN ? AND ? AND nature IN ('depense','remboursement') GROUP BY jour", [$env['id'], $a, $b])->fetchAll() as $r) $parJour[$r['jour']] = (int)$r['s'];
    $jours = []; $cumul = []; $ideal = []; $c = 0; $n = periode_jours($e['periode_cle']); $k = 0;
    for ($j = $a; $j <= $b; $j = jour_plus($j, 1)) {
        $k++;
        $jours[] = date_courte($j);
        $c += $parJour[$j] ?? 0;
        $cumul[] = $j <= $auj ? $c : null;
        $ideal[] = intdiv($e['disponible'] * $k, $n);
    }
    json_sortie(['jours' => $jours, 'depense' => $cumul, 'ideal' => $ideal, 'disponible' => $e['disponible']]);
}

/* ---------------------------------------------------------------- Remplir (une seule fois par revenu) */

if ($chemin === '/remplir' && $methode === 'GET') {
    $auj = aujourdhui();
    $revenus = q("SELECT t.* FROM transactions t WHERE t.nature = 'revenu' AND t.etat_vie = 'active' AND t.etat_banque = 'comptee' AND COALESCE(t.date_achat, t.date_tx) >= ?
                  AND NOT EXISTS (SELECT 1 FROM remplissages r WHERE r.transaction_id = t.id AND r.annule_le IS NULL) ORDER BY t.date_tx DESC", [jour_plus($auj, -reglage('entree_recherche_jours'))])->fetchAll();
    $choisi = (int)($_GET['revenu'] ?? ($revenus[0]['id'] ?? 0));
    $rev = null; foreach ($revenus as $r) if ((int)$r['id'] === $choisi) $rev = $r;
    $h = entete_page('Remplir les enveloppes', 'Une fois par revenu', '/enveloppes');
    if (!$rev) {
        $h .= '<p class="carte">Aucun revenu à répartir. Une paye apparaît ici après la synchro (ou une saisie de revenu).</p>';
        page('Remplir', $h, 'enveloppes');
    }
    $per = periode_mois($rev['date_achat'] ?? $rev['date_tx']);
    $envs = array_filter(enveloppes_liste(), fn($e) => $e['periode'] === 'mois');
    $total = 0; $lignes = '';
    foreach ($envs as $e) {
        $b = budget_de((int)$e['id'], $per);
        $total += $b;
        $lignes .= '<label>' . e($e['nom']) . ' <input name="budget[' . (int)$e['id'] . ']" inputmode="decimal" value="' . e(str_replace("\u{202F}$", '', montant_format($b))) . '"></label>';
    }
    if (count($revenus) > 1) {
        $h .= '<form method="get" action="/remplir" class="carte"><label>Revenu <select name="revenu">' . implode('', array_map(fn($r) => '<option value="' . (int)$r['id'] . '"' . ((int)$r['id'] === $choisi ? ' selected' : '') . '>' . e(date_courte($r['date_tx']) . ' · ' . $r['marchand'] . ' · ' . montant_format((int)$r['montant_cents'])) . '</option>', $revenus)) . '</select></label><button class="bouton secondaire">Choisir</button></form>';
    }
    // Le budget est mensuel (R-16) : on montre le budget du mois et les revenus du mois, jamais « paye moins budget ».
    [$debP, $finP] = periode_bornes($per);
    $recus = (int)q("SELECT COALESCE(SUM(montant_cents), 0) FROM lignes_comptees WHERE nature = 'revenu' AND jour BETWEEN ? AND ?", [$debP, $finP])->fetchColumn();
    $deja = (bool)q('SELECT 1 FROM remplissages WHERE periode = ? AND annule_le IS NULL LIMIT 1', [$per])->fetchColumn();
    $h .= '<section class="carte"><p class="petit">' . e(date_longue($rev['date_tx'])) . ' · ' . e($rev['marchand']) . ' · ' . e(montant_format((int)$rev['montant_cents'])) . '</p>'
        . ($deja ? '<h2>Ajuster le budget de ' . e(nom_periode($per)) . '</h2>' : '')
        . '<p>Budget des enveloppes pour ' . e(nom_periode($per)) . ' : <strong>' . e(montant_format($total)) . '</strong>.</p><p>Revenus reçus ce mois-ci : <strong>' . e(montant_format($recus)) . '</strong>.</p></section>';
    $h .= form_post('/remplir', '<input type="hidden" name="revenu" value="' . (int)$rev['id'] . '"><section class="carte">' . $lignes . '</section><button class="bouton large">' . ($deja ? 'Enregistrer' : 'Remplir') . '</button>');
    page('Remplir', $h, 'enveloppes');
}

if ($chemin === '/remplir' && $methode === 'POST') {
    $rid = (int)($_POST['revenu'] ?? 0);
    $rev = q("SELECT * FROM transactions WHERE id = ? AND nature = 'revenu' AND etat_vie = 'active'", [$rid])->fetch();
    if (!$rev) { flash('Revenu introuvable.'); rediriger('/remplir'); }
    $per = periode_mois($rev['date_achat'] ?? $rev['date_tx']);
    $envs = []; foreach (enveloppes_liste() as $e) if ($e['periode'] === 'mois') $envs[(int)$e['id']] = $e;
    $montants = [];
    foreach ((array)($_POST['budget'] ?? []) as $id => $v) {
        if (!isset($envs[(int)$id])) continue;
        try { $montants[(int)$id] = montant_parse((string)$v) ?? 0; } catch (InvalidArgumentException $ex) { flash($envs[(int)$id]['nom'] . ' : ' . $ex->getMessage()); rediriger('/remplir?revenu=' . $rid); }
    }
    try {
        transaction(function () use ($rid, $per, $montants) {
            q('INSERT INTO remplissages (transaction_id, periode, cree_le) VALUES (?, ?, ?)', [$rid, $per, maintenant_utc()]);
            foreach ($montants as $cat => $c) {
                enregistrer_budget($cat, $per, $c, "catégorie $cat, $per", false); // rien de changé : aucune écriture, aucun journal (R-16)
            }
        });
    } catch (PDOException $ex) {
        if (($ex->errorInfo[1] ?? 0) === (int)env('ERREUR_DOUBLON', '1062')) { flash('Ce revenu a déjà servi à remplir les enveloppes.'); rediriger('/enveloppes'); }
        throw $ex;
    }
    flash('Budget des enveloppes enregistré pour ' . nom_periode($per) . '.');
    rediriger('/enveloppes');
}
