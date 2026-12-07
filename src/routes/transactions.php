<?php
declare(strict_types=1);
/* Transactions, À classer, détail d'une transaction (classer, nature, ventilation, ignorer, doublon probable, jumelage). */

final class ConfirmerIgnorer extends Exception {}

if ($chemin === '/transactions' && in_array($methode, ['GET', 'POST'], true)) {
    // La recherche passe par POST : aucun nom de marchand ni montant dans les adresses (journaux Apache).
    $src = $methode === 'POST' ? $_POST : $_GET;
    $f = ['recherche' => $methode === 'POST' ? mb_substr(trim((string)($src['q'] ?? '')), 0, 60) : '', 'categorie' => (int)($src['categorie'] ?? 0) ?: null,
          'debut' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($src['debut'] ?? '')) ? $src['debut'] : null,
          'fin' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($src['fin'] ?? '')) ? $src['fin'] : null,
          'vie' => in_array($src['vie'] ?? '', ['active', 'absorbee', 'ignoree', 'quarantaine'], true) ? $src['vie'] : null];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($src['avant_jour'] ?? '')) && ctype_digit((string)($src['avant_id'] ?? ''))) $f['avant'] = [$src['avant_jour'], (int)$src['avant_id']];
    $pg = transactions_page($f, reglage('liste_max'));
    $tx = $pg['lignes'];
    $h = entete_page('Transactions');
    $h .= '<form method="post" action="/transactions" class="carte filtres">' . champ_csrf() . '<label>Chercher <input name="q" value="' . e($f['recherche']) . '"></label>'
        . '<label>Catégorie ' . select_categorie('categorie', $f['categorie'], true) . '</label>'
        . '<label>Du <input type="date" name="debut" value="' . e($f['debut'] ?? '') . '"></label><label>Au <input type="date" name="fin" value="' . e($f['fin'] ?? '') . '"></label>'
        . '<label>État <select name="vie"><option value="">Toutes</option><option value="quarantaine"' . ($f['vie'] === 'quarantaine' ? ' selected' : '') . '>Doublons probables</option><option value="ignoree"' . ($f['vie'] === 'ignoree' ? ' selected' : '') . '>Ignorées</option><option value="absorbee"' . ($f['vie'] === 'absorbee' ? ' selected' : '') . '>Saisies jumelées</option></select></label>'
        . '<button class="bouton secondaire">Filtrer</button></form>';
    $h .= '<ul class="liste carte">' . ($tx ? implode('', array_map('ligne_tx', $tx)) : '<li>Aucune transaction.</li>') . '</ul>';
    if ($pg['suite']) {
        // Page suivante : un formulaire POST qui garde la recherche hors de l'adresse.
        $h .= form_post('/transactions', cache('q', $f['recherche']) . cache('categorie', (string)($f['categorie'] ?? '')) . cache('debut', (string)($f['debut'] ?? ''))
            . cache('fin', (string)($f['fin'] ?? '')) . cache('vie', (string)($f['vie'] ?? '')) . cache('avant_jour', $pg['suite'][0]) . cache('avant_id', (string)$pg['suite'][1])
            . '<button class="bouton secondaire large">Voir les suivantes</button>');
    }
    $h .= form_post('/export', '<button class="bouton secondaire">Exporter toutes les transactions (CSV)</button>');
    page('Transactions', $h, 'plus');
}

if ($chemin === '/a-classer' && $methode === 'GET') {
    // Une carte par marchand : une seule liste de catégories, une règle, un bouton pour toutes ses lignes (R-10).
    $groupes = a_classer_par_marchand();
    $tx = array_merge([], ...array_map(fn($g) => $g['lignes'], array_values($groupes)));
    $total = -array_sum(array_map(fn($t) => (int)$t['montant_cents'], $tx));
    $h = entete_page('À classer', count($tx) . ' transaction(s), ' . montant_format($total) . ' hors enveloppes, ' . count($groupes) . ' marchand(s)', '/');
    foreach ($groupes as $g) {
        $n = count($g['lignes']);
        $une = function (array $t): string {
            return '<li><div class="ligne-titre"><span>' . e(date_courte((string)($t['date_achat'] ?? $t['date_tx'])) . ($t['compte'] ? ' · ' . $t['compte'] : '')) . '</span>' . m((int)$t['montant_cents'], true) . '</div>'
                . form_post('/transaction/' . (int)$t['id'], '<input type="hidden" name="action" value="classer"><input type="hidden" name="retour" value="/a-classer"><label>Catégorie ' . select_categorie('categorie', null, false) . '</label>'
                    . '<div class="boutons"><button class="bouton secondaire">Classer cette ligne</button><a class="bouton secondaire" href="/transaction/' . (int)$t['id'] . '">Ventiler ou autre</a></div>') . '</li>';
        };
        $h .= '<section class="carte"><div class="ligne-titre"><strong>' . e($g['nom']) . '</strong>' . m($g['total'], true) . '</div><p class="petit">' . e($n . ' ligne(s), la plus récente le ' . date_longue((string)($g['lignes'][0]['date_achat'] ?? $g['lignes'][0]['date_tx']))) . '</p>'
            . form_post('/a-classer/marchand', '<input type="hidden" name="motif" value="' . e($g['motif']) . '"><label>Catégorie ' . select_categorie('categorie', null, false) . '</label>'
                . '<label class="case"><input type="checkbox" name="regle" value="1" checked> Créer la règle (toujours classer ce marchand ainsi)</label><button class="bouton">Classer ' . ($n > 1 ? 'les ' . $n . ' lignes' : 'la ligne') . '</button>')
            . '<details><summary>Voir les lignes</summary><ul class="liste">' . implode('', array_map($une, $g['lignes'])) . '</ul></details></section>';
    }
    if (!$tx) $h .= '<p class="carte">Tout est classé.</p>';
    // Mouvements à confirmer (R-04) : virements et paiements sans contrepartie dans un compte suivi.
    $mv = transactions_liste(['classement' => 'a_classer', 'vie' => 'active', 'natures' => ['virement', 'paiement_carte', 'revenu']], reglage('liste_max'));
    $mv = array_values(array_filter($mv, fn($t) => $t['etat_banque'] !== 'disparue' && $t['lien_virement_id'] === null));
    if ($mv) {
        $h .= '<h2 class="section">Mouvements à confirmer</h2><p class="petit carte">Virements et paiements sans autre jambe dans un compte suivi, et dépôts inconnus. Dis à Picsou ce que c\'était : '
            . 'tant que tu n\'as pas répondu, un virement ne compte ni comme revenu ni comme dépense, et un dépôt compte comme revenu (proposé).</p>';
        foreach ($mv as $t) {
            $id = (int)$t['id']; $entre = (int)$t['montant_cents'] > 0;
            $h .= '<section class="carte"><div class="ligne-titre"><strong>' . e($t['marchand'] ?: $t['marchand_brut']) . '</strong>' . m((int)$t['montant_cents'], true) . '</div>'
                . '<p class="petit">' . e(date_longue($t['date_tx']) . ($t['compte'] ? ' · ' . $t['compte'] : '') . ' · ' . (NATURES[$t['nature']] ?? '')) . '</p>'
                . form_post("/mouvement/$id", '<label>Catégorie ' . select_categorie('categorie', null, true) . '</label>'
                    . '<label class="case"><input type="checkbox" name="toujours" value="1"> Toujours pour ce marchand</label><div class="boutons">'
                    . ($entre ? '<button class="bouton" name="choix" value="revenu">C\'est un revenu</button><button class="bouton secondaire" name="choix" value="remboursement">C\'est un remboursement</button>'
                        : '<button class="bouton" name="choix" value="depense">C\'est une dépense</button>')
                    . '<button class="bouton secondaire" name="choix" value="externe">Virement vers un compte non suivi</button></div>')
                . '</section>';
        }
    }
    page('À classer', $h, 'accueil');
}

if ($chemin === '/a-classer/marchand' && $methode === 'POST') {
    $motif = (string)($_POST['motif'] ?? '');
    $cat = (int)($_POST['categorie'] ?? 0);
    $cats = categories();
    $g = a_classer_par_marchand()[$motif] ?? null;
    if (!$g || $motif === '') { flash('Marchand introuvable : rien n\'a changé.'); rediriger('/a-classer'); }
    if (!isset($cats[$cat])) { flash('Choisis une catégorie.'); rediriger('/a-classer'); }
    transaction(function () use ($g, $cat, $motif) {
        $now = maintenant_utc();
        foreach ($g['lignes'] as $t) {
            q("UPDATE transactions SET categorie_id = ?, etat_classement = 'classee', modifie_le = ? WHERE id = ? AND etat_classement = 'a_classer'", [$cat, $now, $t['id']]);
        }
        journaliser('classement par marchand', $g['nom'], null, ['categorie' => $cat, 'lignes' => count($g['lignes'])]);
        if (!empty($_POST['regle'])) {
            q('INSERT INTO regles (nom, marchand_contient, action, categorie_id, priorite) VALUES (?, ?, \'categorie\', ?, ?)', [mb_substr($g['nom'], 0, 80), mb_substr($motif, 0, 80), $cat, (int)env('REGLE_PRIORITE_NOUVELLE', '500')]);
            journaliser('règles', $motif, null, ['categorie' => $cat]);
        }
    });
    flash(count($g['lignes']) . ' ligne(s) de ' . $g['nom'] . ' classée(s) dans ' . $cats[$cat]['nom'] . '.');
    rediriger('/a-classer');
}

if (preg_match('#^/mouvement/(\d+)$#', $chemin, $mm) && $methode === 'POST') {
    $id = (int)$mm[1];
    $t = q("SELECT * FROM transactions WHERE id = ? AND nature IN ('virement','paiement_carte','revenu') AND etat_vie = 'active' AND mouvement_confirme = 0", [$id])->fetch();
    if (!$t) refuser(404, 'Mouvement introuvable.');
    $choix = (string)($_POST['choix'] ?? '');
    $cats = categories();
    try {
        if (!in_array($choix, ['revenu', 'depense', 'remboursement', 'externe'], true)) throw new InvalidArgumentException('Choix inconnu.');
        if (($choix === 'depense') !== ((int)$t['montant_cents'] < 0) && $choix !== 'externe') throw new InvalidArgumentException('Ce choix ne va pas avec le signe du montant.');
        $cat = ($_POST['categorie'] ?? '') === '' ? null : (int)$_POST['categorie'];
        if ($cat !== null && !isset($cats[$cat])) throw new InvalidArgumentException('Catégorie inconnue.');
        transaction(function () use ($t, $id, $choix, $cat) {
            $nature = $choix === 'externe' ? ($t['nature'] === 'revenu' ? 'virement' : $t['nature']) : $choix;
            $etat = $choix === 'externe' || $cat !== null ? 'classee' : 'a_classer';
            q('UPDATE transactions SET nature = ?, categorie_id = ?, etat_classement = ?, mouvement_confirme = 1, modifie_le = ? WHERE id = ?',
                [$nature, $choix === 'externe' ? $t['categorie_id'] : $cat, $etat, maintenant_utc(), $id]);
            journaliser('mouvement confirmé', "transaction $id", ['nature' => $t['nature'], 'categorie' => $t['categorie_id']], ['choix' => $choix, 'categorie' => $cat]);
            $motif = mb_substr(marchand_norme((string)$t['marchand']), 0, 80);
            if (!empty($_POST['toujours']) && $motif !== '') {
                $prio = (int)env('REGLE_PRIORITE_NATURE', '30');
                if ($choix === 'externe') q("INSERT INTO regles (nom, marchand_contient, action, priorite) VALUES (?, ?, 'externe', ?)", [mb_substr('Non suivi : ' . $t['marchand'], 0, 80), $motif, $prio]);
                else {
                    q("INSERT INTO regles (nom, marchand_contient, action, nature, priorite) VALUES (?, ?, 'nature', ?, ?)", [mb_substr($t['marchand'], 0, 80), $motif, $nature, $prio]);
                    if ($cat !== null) q("INSERT INTO regles (nom, marchand_contient, action, categorie_id, priorite) VALUES (?, ?, 'categorie', ?, ?)", [mb_substr($t['marchand'], 0, 80), $motif, $cat, (int)env('REGLE_PRIORITE_NOUVELLE', '500')]);
                }
                journaliser('règles', $motif, null, ['choix' => $choix, 'categorie' => $cat]);
            }
        });
        flash(['externe' => 'Noté : virement avec un compte non suivi.', 'revenu' => 'Noté : c\'est un revenu.', 'remboursement' => 'Noté : c\'est un remboursement.', 'depense' => 'Noté : c\'est une dépense.'][$choix]);
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    rediriger('/a-classer');
}

if (preg_match('#^/transaction/(\d+)$#', $chemin, $mm) && $methode === 'GET') {
    $t = q('SELECT t.*, c.nom cat, k.nom compte FROM transactions t LEFT JOIN categories c ON c.id = t.categorie_id LEFT JOIN comptes k ON k.id = t.compte_id WHERE t.id = ?', [(int)$mm[1]])->fetch();
    if (!$t) refuser(404, 'Transaction introuvable.');
    $id = (int)$t['id'];
    $h = entete_page($t['marchand'] ?: ($t['marchand_brut'] ?: 'Transaction'), date_longue($t['date_achat'] ?? $t['date_tx']), '/transactions');
    $h .= '<section class="carte"><p class="moyen">' . e(montant_format((int)$t['montant_cents'], true)) . '</p><ul class="simple petit">'
        . '<li>Source : ' . e(['manuelle' => 'saisie', 'hunch' => 'banque (Hunch)', 'csv' => 'banque (export CSV)'][$t['source']]) . ($t['mode'] === 'comptant' ? ', comptant' : '') . '</li>'
        . ($t['compte'] ? '<li>Compte : ' . e($t['compte']) . '</li>' : '')
        . ($t['marchand_brut'] && $t['marchand_brut'] !== $t['marchand'] ? '<li>Libellé de la banque : ' . e($t['marchand_brut']) . '</li>' : '')
        . '<li>Date de la banque : ' . e(date_longue($t['date_tx'])) . '</li>'
        . '<li>État : ' . e(['en_attente' => 'en attente (ne compte pas encore)', 'comptee' => 'comptée', 'disparue' => 'disparue de la banque (ne compte plus)'][$t['etat_banque']])
        . ', ' . e(['active' => 'active', 'absorbee' => 'jumelée à une ligne de la banque (ne compte plus)', 'ignoree' => 'ignorée', 'quarantaine' => 'doublon probable (ne compte pas)'][$t['etat_vie']]) . '</li>'
        . ($t['note'] ? '<li>Note : ' . e($t['note']) . '</li>' : '') . '</ul></section>';
    if ($t['etat_vie'] === 'quarantaine') {
        $o = q('SELECT * FROM transactions WHERE id = ?', [$t['doublon_de']])->fetch();
        $h .= '<section class="carte alerte"><p>Doublon probable de la ligne du ' . e(date_courte($o['date_tx'] ?? $t['date_tx'])) . ' (' . e(montant_format((int)($o['montant_cents'] ?? 0))) . '). Picsou ne la compte pas.</p><div class="boutons">'
            . form_post("/transaction/$id", '<input type="hidden" name="action" value="ignorer"><input type="hidden" name="etape" value="appliquer"><button class="bouton">C\'est un doublon</button>')
            . form_post("/transaction/$id", '<input type="hidden" name="action" value="activer"><button class="bouton secondaire">Ce n\'est pas un doublon</button>') . '</div></section>';
    }
    if ($t['etat_vie'] === 'active') {
        $natures = '';
        foreach (NATURES as $k => $l) $natures .= '<option value="' . $k . '"' . ($t['nature'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
        $h .= '<section class="carte"><h2>Classer</h2>' . form_post("/transaction/$id", '<input type="hidden" name="action" value="classer"><label>Type <select name="nature">' . $natures . '</select></label><label>Catégorie ' . select_categorie('categorie', $t['categorie_id'] === null ? null : (int)$t['categorie_id']) . '</label><label>Note <input name="note" maxlength="300" value="' . e($t['note'] ?? '') . '"></label><label class="case"><input type="checkbox" name="regle" value="1"> Toujours classer ce marchand ainsi</label><button class="bouton">Enregistrer</button>') . '</section>';
        $parts = q('SELECT * FROM ventilations WHERE transaction_id = ?', [$id])->fetchAll();
        $n = max(count($parts) + 1, (int)env('VENTILATION_LIGNES', '3'));
        $champs = '';
        for ($k = 0; $k < $n; $k++) {
            $p = $parts[$k] ?? null;
            $champs .= '<div class="part">' . select_categorie("parts[$k][categorie]", $p ? (int)$p['categorie_id'] : null, true) . '<input name="parts[' . $k . '][montant]" inputmode="decimal" placeholder="0,00" value="' . ($p ? e(str_replace("\u{202F}$", '', montant_format(abs((int)$p['montant_cents'])))) : '') . '"></div>';
        }
        $h .= '<details class="carte"' . ((int)$t['ventilee'] ? ' open' : '') . '><summary>Ventiler entre plusieurs enveloppes' . ((int)$t['a_revoir'] ? ' (à revoir : le montant a changé)' : '') . '</summary><p class="petit">La somme des parts doit donner ' . e(montant_format(abs((int)$t['montant_cents']))) . '.</p>'
            . form_post("/transaction/$id", '<input type="hidden" name="action" value="ventiler">' . $champs . '<div class="boutons"><button class="bouton">Ventiler</button></div>')
            . ((int)$t['ventilee'] ? form_post("/transaction/$id", '<input type="hidden" name="action" value="deventiler"><button class="bouton secondaire">Défaire la ventilation</button>') : '') . '</details>';
        $h .= form_post("/transaction/$id", '<input type="hidden" name="action" value="ignorer"><button class="bouton secondaire">Ignorer cette transaction</button>');
    } elseif ($t['etat_vie'] === 'ignoree' && !str_starts_with((string)$t['hunch_id'], 'annule:')) {
        $h .= form_post("/transaction/$id", '<input type="hidden" name="action" value="activer"><button class="bouton secondaire">Ne plus l\'ignorer</button>');
    }
    $jum = q('SELECT j.*, s.marchand sm, s.montant_cents sc, i.marchand im, i.montant_cents ic FROM jumelages j JOIN transactions s ON s.id = j.saisie_id JOIN transactions i ON i.id = j.importee_id
              WHERE (j.importee_id = ? OR j.saisie_id = ?) AND j.annule_le IS NULL', [$id, $id])->fetchAll();
    if ($jum) {
        $h .= '<section class="carte"><h2>Jumelage</h2><ul class="simple">';
        foreach ($jum as $j) $h .= '<li>' . e('Saisie ' . montant_format((int)$j['sc']) . ' ' . $j['sm'] . ' et banque ' . montant_format((int)$j['ic']) . ' ' . $j['im'] . ($j['auto'] ? ' (automatique)' : '')) . '</li>';
        $h .= '</ul>' . form_post('/jumelage/defaire/' . (int)$jum[0]['id'], '<input type="hidden" name="retour" value="' . $id . '"><button class="bouton secondaire">Défaire le jumelage</button>') . '</section>';
    }
    page('Transaction', $h, 'plus');
}

if (preg_match('#^/transaction/(\d+)$#', $chemin, $mm) && $methode === 'POST') {
    $id = (int)$mm[1];
    $t = q('SELECT * FROM transactions WHERE id = ?', [$id])->fetch();
    if (!$t) refuser(404, 'Transaction introuvable.');
    $retour = in_array($_POST['retour'] ?? '', ['/a-classer'], true) ? $_POST['retour'] : "/transaction/$id";
    $action = (string)($_POST['action'] ?? '');
    $cats = categories();
    try {
        transaction(function () use ($t, $id, $action, $cats) {
            $now = maintenant_utc();
            if ($action === 'classer') {
                $cat = ($_POST['categorie'] ?? '') === '' ? null : (int)$_POST['categorie'];
                if ($cat !== null && !isset($cats[$cat])) throw new RuntimeException('Catégorie inconnue.');
                $nature = isset($_POST['nature']) && isset(NATURES[$_POST['nature']]) ? $_POST['nature'] : $t['nature'];
                $note = array_key_exists('note', $_POST) ? (mb_substr(trim((string)$_POST['note']), 0, 300) ?: null) : $t['note'];
                $classee = $cat !== null || in_array($nature, ['virement', 'paiement_carte'], true);
                q('UPDATE transactions SET categorie_id = ?, nature = ?, note = ?, etat_classement = ?, modifie_le = ? WHERE id = ?', [$cat, $nature, $note, $classee ? 'classee' : 'a_classer', $now, $id]);
                journaliser('classement', "transaction $id", ['categorie' => $t['categorie_id'], 'nature' => $t['nature']], ['categorie' => $cat, 'nature' => $nature]);
                if (!empty($_POST['regle']) && $cat !== null && trim((string)$t['marchand']) !== '') {
                    $motif = mb_substr(marchand_norme((string)$t['marchand']), 0, 80);
                    if ($motif !== '') q('INSERT INTO regles (nom, marchand_contient, action, categorie_id, priorite) VALUES (?, ?, \'categorie\', ?, ?)', [mb_substr($t['marchand'], 0, 80), $motif, $cat, (int)env('REGLE_PRIORITE_NOUVELLE', '500')]);
                }
            } elseif ($action === 'ventiler') {
                $parts = [];
                foreach ((array)($_POST['parts'] ?? []) as $p) {
                    $c = montant_parse((string)($p['montant'] ?? ''));
                    if ($c === null || $c === 0) continue;
                    $cat = (int)($p['categorie'] ?? 0);
                    if (!isset($cats[$cat])) throw new RuntimeException('Chaque part doit avoir une catégorie.');
                    $parts[] = [$cat, $c];
                }
                $signe = (int)$t['montant_cents'] < 0 ? -1 : 1;
                if (count($parts) < 2) throw new RuntimeException('Une ventilation demande au moins deux parts.'); // technique
                if (array_sum(array_column($parts, 1)) !== abs((int)$t['montant_cents'])) throw new RuntimeException('La somme des parts doit égaler le montant de la transaction.');
                q('DELETE FROM ventilations WHERE transaction_id = ?', [$id]);
                foreach ($parts as [$cat, $c]) q('INSERT INTO ventilations (transaction_id, categorie_id, montant_cents) VALUES (?, ?, ?)', [$id, $cat, $signe * $c]);
                q('UPDATE transactions SET ventilee = 1, a_revoir = 0, etat_classement = \'classee\', modifie_le = ? WHERE id = ?', [$now, $id]);
                journaliser('ventilation', "transaction $id", null, $parts);
            } elseif ($action === 'deventiler') {
                q('DELETE FROM ventilations WHERE transaction_id = ?', [$id]);
                q('UPDATE transactions SET ventilee = 0, a_revoir = 0, etat_classement = IF(categorie_id IS NULL, \'a_classer\', \'classee\'), modifie_le = ? WHERE id = ?', [$now, $id]);
                journaliser('ventilation défaite', "transaction $id");
            } elseif ($action === 'ignorer' && ($_POST['etape'] ?? '') !== 'appliquer') {
                throw new ConfirmerIgnorer();
            } elseif ($action === 'ignorer') {
                q("UPDATE transactions SET etat_vie = 'ignoree', modifie_le = ? WHERE id = ? AND etat_vie IN ('active','quarantaine')", [$now, $id]);
                journaliser('ignorée', "transaction $id", $t['etat_vie'], 'ignoree');
            } elseif ($action === 'activer') {
                if (str_starts_with((string)$t['hunch_id'], 'annule:')) throw new RuntimeException('Cette ligne vient d\'un import annulé.');
                q("UPDATE transactions SET etat_vie = 'active', doublon_de = NULL, modifie_le = ? WHERE id = ? AND etat_vie IN ('ignoree','quarantaine')", [$now, $id]);
                journaliser('réactivée', "transaction $id", $t['etat_vie'], 'active');
            } else {
                throw new RuntimeException('Action inconnue.');
            }
        });
        flash('Enregistré.');
    } catch (ConfirmerIgnorer) {
        // Ignorer demande une confirmation (R-21).
        $h = '<section class="carte"><h2>Ignorer cette transaction ?</h2><p>' . e(($t['marchand'] ?: $t['marchand_brut']) . ', ' . montant_format((int)$t['montant_cents']) . ', ' . date_longue($t['date_tx']))
            . '</p><p class="petit">Elle ne comptera plus nulle part. Tu pourras la réactiver depuis sa fiche.</p><div class="boutons">'
            . form_post("/transaction/$id", cache('action', 'ignorer') . cache('etape', 'appliquer') . '<button class="bouton">Confirmer</button>')
            . '<a class="bouton secondaire" href="/transaction/' . $id . '">Garder</a></div></section>';
        page('Ignorer', entete_page('Ignorer une transaction', '', "/transaction/$id") . $h, 'plus');
    } catch (RuntimeException | InvalidArgumentException $ex) {
        flash('Non enregistré : ' . $ex->getMessage());
    }
    rediriger($retour);
}

if ($chemin === '/export' && $methode === 'POST') {
    if (!auth_recente()) rediriger('/reconfirmer'); // toutes tes transactions d'un coup : confirmer que c'est toi (R-46)
    entetes();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="picsou-transactions-' . aujourdhui() . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\u{FEFF}" . implode(';', array_map('csv_cellule', ['Date', 'Date banque', 'Montant', 'Marchand', 'Libellé banque', 'Nature', 'Catégorie', 'Compte', 'Mode', 'Source', 'État banque', 'État', 'Note'])) . "\r\n");
    $st = q('SELECT t.*, c.nom cat, k.nom compte FROM transactions t LEFT JOIN categories c ON c.id = t.categorie_id LEFT JOIN comptes k ON k.id = t.compte_id ORDER BY t.date_tx, t.id');
    while ($t = $st->fetch()) {
        $champs = [$t['date_achat'] ?? $t['date_tx'], $t['date_tx'], str_replace(["\u{202F}$", "\u{202F}"], ['', ''], montant_format((int)$t['montant_cents'])), $t['marchand'], $t['marchand_brut'], NATURES[$t['nature']] ?? $t['nature'], $t['cat'] ?? '', $t['compte'] ?? '', $t['mode'], $t['source'], $t['etat_banque'], $t['etat_vie'], $t['note'] ?? ''];
        // Le montant est produit par Picsou (jamais du texte venu de l'extérieur) : pas d'apostrophe devant le signe moins.
        $cellules = array_map(fn($v) => csv_cellule((string)$v), $champs);
        $cellules[2] = '"' . $champs[2] . '"'; // technique : colonne du montant
        fwrite($out, implode(';', $cellules) . "\r\n");
    }
    journaliser('export', 'transactions CSV');
    exit;
}
