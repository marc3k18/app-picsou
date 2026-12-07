<?php
declare(strict_types=1);
/* Saisie rapide (fonction 13) et jumelage (fonction 15). Débit, crédit ou comptant demandé à chaque saisie.
 * Chaque saisie porte une clé unique générée sur le cellulaire : un double toucher ne crée jamais deux dépenses. */

if ($chemin === '/saisie' && $methode === 'GET') {
    $envs = enveloppes_liste();
    $choix = '';
    foreach ($envs as $e) $choix .= '<label class="puce-choix"><input type="radio" name="categorie" value="' . (int)$e['id'] . '"><span>' . e($e['nom']) . '</span></label>';
    $h = entete_page('Saisie', 'Une dépense en trois touchers', '/');
    $h .= '<form method="post" action="/saisie" class="carte saisie" data-saisie>' . champ_csrf() . '<input type="hidden" name="cle_client" data-cle-client>'
        . '<label class="montant-saisie">Montant <input name="montant" inputmode="decimal" autocomplete="off" required placeholder="0,00" data-montant></label>'
        . '<fieldset><legend>Enveloppe</legend><div class="puces-choix">' . $choix . '<label class="puce-choix"><input type="radio" name="categorie" value=""><span>Autre (à classer)</span></label></div></fieldset>'
        . '<fieldset><legend>Payé</legend><div class="puces-choix"><label class="puce-choix"><input type="radio" name="mode" value="debit" required><span>Débit</span></label>'
        . '<label class="puce-choix"><input type="radio" name="mode" value="credit"><span>Crédit</span></label><label class="puce-choix"><input type="radio" name="mode" value="comptant"><span>Comptant</span></label></div></fieldset>'
        . '<details><summary>Plus de détails</summary><label>Type <select name="nature"><option value="depense">Dépense</option><option value="remboursement">Remboursement</option><option value="revenu">Revenu</option></select></label>'
        . '<label>Carte ou compte ' . select_compte('compte', null) . '</label><label>Date <input type="date" name="date" value="' . e(aujourdhui()) . '" max="' . e(aujourdhui()) . '"></label>'
        . '<label>Marchand <input name="marchand" maxlength="120"></label><label>Note <input name="note" maxlength="300"></label></details>'
        . '<button class="bouton large">Enregistrer</button><p class="erreur" data-message hidden></p></form>';
    $props = propositions_jumelage();
    if ($props) {
        $h .= '<section class="carte"><h2 class="t-ic">' . icone('lien') . 'Jumelages à confirmer</h2><p class="petit">La ligne de la banque fait foi pour le montant; ta saisie donne l\'enveloppe et la note.</p><ul class="liste">';
        foreach ($props as $p) {
            $i = q('SELECT * FROM transactions WHERE id = ?', [$p['importee']])->fetch();
            $ss = array_map(fn($id) => q('SELECT * FROM transactions WHERE id = ?', [$id])->fetch(), $p['saisies']);
            $desc = implode(' + ', array_map(fn($s) => montant_format((int)$s['montant_cents']) . ' ' . $s['marchand'], $ss));
            $raison = ['pourboire' => 'montant plus élevé (pourboire ?)', 'plusieurs' => 'plusieurs possibilités', 'categorie' => 'enveloppe différente de la règle', 'groupe' => 'plusieurs saisies pour un achat'][$p['raison']] ?? '';
            $champs = implode('', array_map(fn($id) => '<input type="hidden" name="saisies[]" value="' . (int)$id . '">', $p['saisies'])) . '<input type="hidden" name="importee" value="' . (int)$p['importee'] . '">';
            $h .= '<li class="proposition"><p><strong>' . e($desc) . '</strong> saisi, et <strong>' . e(montant_format((int)$i['montant_cents']) . ' ' . $i['marchand']) . '</strong> le ' . e(date_courte($i['date_tx'])) . ' à la banque.</p><p class="petit">' . e($raison) . '</p>'
                . '<div class="boutons">' . form_post('/jumelage/accepter', $champs . '<button class="bouton">Jumeler</button>') . form_post('/jumelage/refuser', $champs . '<button class="bouton secondaire">Ce n\'est pas ça</button>') . '</div></li>';
        }
        $h .= '</ul></section>';
    }
    $orph = saisies_orphelines(aujourdhui());
    if ($orph) {
        $h .= '<section class="carte" id="orphelines"><h2 class="t-ic">' . icone('alerte') . 'Saisies sans ligne de banque</h2><p class="petit">La banque a été synchronisée depuis, mais aucune de ses lignes n\'a été jumelée à ces saisies. '
            . 'Tant qu\'elles restent ainsi, la dépense risque d\'être comptée deux fois.</p><ul class="liste">';
        foreach ($orph as $o) {
            $id = (int)$o['id'];
            $opts = implode('', array_map(fn($c) => '<option value="' . (int)$c['id'] . '">' . e(date_courte($c['date_tx']) . ', ' . montant_format((int)$c['montant_cents']) . ', ' . ($c['marchand'] ?: $c['marchand_brut'])) . '</option>', candidats_orpheline($o)));
            $h .= '<li class="proposition"><p><strong>' . e(montant_format((int)$o['montant_cents']) . ' ' . $o['marchand']) . '</strong> saisi le ' . e(date_courte((string)($o['date_achat'] ?? $o['date_tx']))) . ($o['compte'] ? ' (' . e($o['compte']) . ')' : '') . '</p>'
                . ($opts ? form_post("/saisie/orpheline/$id", '<input type="hidden" name="action" value="jumeler"><label>Jumeler à <select name="importee">' . $opts . '</select></label><button class="bouton">Jumeler</button>') : '<p class="petit">Aucune ligne de banque proche à jumeler.</p>')
                . '<div class="boutons">' . form_post("/saisie/orpheline/$id", '<input type="hidden" name="action" value="comptant"><button class="bouton secondaire">C\'était comptant</button>')
                . form_post("/saisie/orpheline/$id", '<input type="hidden" name="action" value="retirer"><button class="bouton secondaire">Retirer ma saisie</button>') . '</div></li>';
        }
        $h .= '</ul></section>';
    }
    $recentes = transactions_liste(['source' => 'manuelle'], (int)env('SAISIES_RECENTES', '10'));
    if ($recentes) $h .= '<section class="carte"><h2 class="t-ic">' . icone('liste') . 'Dernières saisies</h2><ul class="liste">' . implode('', array_map('ligne_tx', $recentes)) . '</ul></section>';
    page('Saisie', $h, '', ['page' => 'saisie']);
}

if ($chemin === '/saisie' && $methode === 'POST') {
    try { enregistrer_saisie($_POST); flash(message_saisie((string)($_POST['nature'] ?? 'depense'))); rediriger('/saisie'); }
    catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); rediriger('/saisie'); }
}

if ($chemin === '/api/saisie' && $methode === 'POST') {
    try {
        $in = corps_json();
        [$id, $deja] = enregistrer_saisie($in);
        if (!$deja) flash(message_saisie((string)($in['nature'] ?? 'depense'))); // montré au retour sur la page Saisie
        json_sortie(['ok' => true, 'id' => $id, 'deja' => $deja]);
    } catch (InvalidArgumentException $ex) { json_sortie(['erreur' => 'Non enregistré : ' . $ex->getMessage()], 422); }
}

if (in_array($chemin, ['/jumelage/accepter', '/jumelage/refuser'], true) && $methode === 'POST') {
    $ids = array_values(array_unique(array_map('intval', (array)($_POST['saisies'] ?? []))));
    $imp = (int)($_POST['importee'] ?? 0);
    if (!$ids || !$imp) { flash('Jumelage invalide.'); rediriger('/saisie'); }
    if ($chemin === '/jumelage/refuser') {
        foreach ($ids as $s) q('INSERT IGNORE INTO refus_jumelage (importee_id, saisie_id, le) VALUES (?, ?, ?)', [$imp, $s, maintenant_utc()]);
        flash('Noté : ces lignes ne seront plus proposées ensemble.');
        rediriger('/saisie');
    }
    try { transaction(fn() => jumeler($ids, $imp, false)); flash('Jumelé.'); }
    catch (RuntimeException $ex) { flash($ex->getMessage()); }
    rediriger('/saisie');
}

if (preg_match('#^/jumelage/defaire/(\d+)$#', $chemin, $mm) && $methode === 'POST') {
    transaction(fn() => defaire_jumelage((int)$mm[1], true));
    flash('Jumelage défait : les deux lignes sont redevenues séparées, et ne seront plus proposées ensemble.');
    rediriger('/transaction/' . (int)($_POST['retour'] ?? 0));
}

if (preg_match('#^/saisie/orpheline/(\d+)$#', $chemin, $mm) && $methode === 'POST') {
    $id = (int)$mm[1];
    $s = q("SELECT * FROM transactions WHERE id = ? AND source = 'manuelle' AND etat_vie = 'active'", [$id])->fetch();
    if (!$s) refuser(404, 'Saisie introuvable.');
    $action = (string)($_POST['action'] ?? '');
    try {
        transaction(function () use ($s, $id, $action) {
            if ($action === 'jumeler') {
                $imp = (int)($_POST['importee'] ?? 0);
                if (!in_array($imp, array_map(fn($c) => (int)$c['id'], candidats_orpheline($s)), true)) throw new RuntimeException('Ligne de banque non proposée pour cette saisie.');
                jumeler([$id], $imp, false);
            } elseif ($action === 'comptant') {
                q("UPDATE transactions SET mode = 'comptant', compte_id = NULL, modifie_le = ? WHERE id = ?", [maintenant_utc(), $id]);
                journaliser('saisie : comptant', "transaction $id", ['mode' => $s['mode'], 'compte' => $s['compte_id']], ['mode' => 'comptant', 'compte' => null]);
            } elseif ($action === 'retirer') {
                q("UPDATE transactions SET etat_vie = 'ignoree', modifie_le = ? WHERE id = ?", [maintenant_utc(), $id]);
                journaliser('saisie retirée', "transaction $id", 'active', 'ignoree');
            } else throw new RuntimeException('Action inconnue.');
        });
        flash(['jumeler' => 'Jumelé.', 'comptant' => 'Noté : payé comptant.', 'retirer' => 'Saisie retirée.'][$action]);
    } catch (RuntimeException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    rediriger('/saisie');
}
