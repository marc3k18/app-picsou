<?php
declare(strict_types=1);
/*
 * Picsou : importeur. Un seul chemin d'entrée pour les données de banque (Hunch ou export CSV converti).
 * Le contenu du fichier est une DONNÉE : aucun libellé n'est interprété comme une consigne.
 * Validation complète avant toute écriture; une seule transaction SQL; verrou; empreinte du fichier (même fichier = aucun effet);
 * contrôle du nombre et de la somme par fenêtre; rapprochement des soldes par compte; historique pour l'annulation exacte.
 *
 * Format (schema 1) :
 * {"schema":1,"source":"hunch"|"csv","genere_le":"AAAA-MM-JJTHH:MM:SSZ",
 *  "comptes":[{"hunch_id":"...","solde_cents":-428585,"date_solde":"AAAA-MM-JJ","etat_connexion":"good","derniere_synchro":"..."}],
 *  "fenetres":[{"compte_hunch_id":"...","debut":"AAAA-MM-JJ","fin":"AAAA-MM-JJ","nombre_total":12,"somme_sorties_cents":51234,"somme_entrees_cents":10000}],
 *  (nombre_total : le totalCount que Hunch rend pour la recherche de la fenêtre, obligatoire. Sommes facultatives et vérifiées si présentes :
 *   le spentCents de Hunch exclut virements et paiements de carte, il ne sert donc pas ici)
 *  "transactions":[{"hunch_id":"...","compte_hunch_id":"...","date":"AAAA-MM-JJ","montant_cents":-1234,"description":"...","marchand":"...","categorie":"...","en_attente":false}]}
 */

final class ImportRefuse extends RuntimeException {}

/** Lit et valide un fichier. Retourne [données, empreinte]. Lance ImportRefuse avec une raison claire. */
function import_valider(string $chemin, string $aujourdhui): array
{
    if (!is_file($chemin)) throw new ImportRefuse('Fichier introuvable.');
    $taille = filesize($chemin);
    if ($taille === false || $taille > reglage('import_max_octets')) throw new ImportRefuse('Fichier trop gros.');
    $brut = (string)file_get_contents($chemin);
    $emp = hash('sha256', $brut);
    if (!mb_check_encoding($brut, 'UTF-8')) throw new ImportRefuse('Le fichier n\'est pas en UTF-8.');
    try { $j = json_decode($brut, true, 8, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); } // technique : profondeur JSON
    catch (JsonException $e) { throw new ImportRefuse('JSON invalide : ' . $e->getMessage()); }
    if (!is_array($j) || ($j['schema'] ?? null) !== 1) throw new ImportRefuse('Version de schéma inconnue (1 attendu).');
    $source = $j['source'] ?? '';
    if (!in_array($source, ['hunch', 'csv'], true)) throw new ImportRefuse('Source inconnue.');
    foreach (['comptes', 'fenetres', 'transactions'] as $k) if (!isset($j[$k]) || !is_array($j[$k]) || !array_is_list($j[$k])) throw new ImportRefuse("Liste « $k » absente.");
    if (count($j['transactions']) > reglage('import_max_lignes')) throw new ImportRefuse('Trop de lignes.');

    $connus = [];
    foreach (q('SELECT id, hunch_id FROM comptes WHERE hunch_id IS NOT NULL AND archive = 0 AND suivi = 1')->fetchAll() as $c) $connus[$c['hunch_id']] = (int)$c['id'];
    $max = reglage('import_texte_max');
    $min = jour_plus($aujourdhui, -reglage('import_jours_passes'));
    $maxJ = jour_plus($aujourdhui, reglage('import_jours_futurs'));
    $date = function (mixed $v, string $ou) use ($min, $maxJ): string {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new ImportRefuse("Date invalide ($ou).");
        try { d($v); } catch (Throwable) { throw new ImportRefuse("Date invalide ($ou)."); }
        if ($v < $min || $v > $maxJ) throw new ImportRefuse("Date hors des bornes ($ou : $v).");
        return $v;
    };
    $entier = function (mixed $v, string $ou): int {
        if (!is_int($v)) throw new ImportRefuse("Montant non entier ($ou).");
        return $v;
    };
    $texte = function (mixed $v, string $ou) use ($max): string {
        if ($v === null) return '';
        if (!is_string($v)) throw new ImportRefuse("Texte invalide ($ou).");
        if (mb_strlen($v) > $max) throw new ImportRefuse("Texte trop long ($ou).");
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) throw new ImportRefuse("Caractère de contrôle ($ou).");
        return $v;
    };
    $compte = function (mixed $v, string $ou) use ($connus): int {
        if (!is_string($v) || !isset($connus[$v])) throw new ImportRefuse("Compte inconnu ($ou). Ajoute-le dans Administration, Comptes.");
        return $connus[$v];
    };

    $comptes = [];
    foreach ($j['comptes'] as $n => $c) {
        if (!is_array($c)) throw new ImportRefuse("Compte $n invalide.");
        $id = $compte($c['hunch_id'] ?? null, "comptes[$n]");
        if (isset($comptes[$id])) throw new ImportRefuse("Compte en double (comptes[$n]).");
        $comptes[$id] = ['solde' => $entier($c['solde_cents'] ?? null, "comptes[$n].solde_cents"), 'date' => $date($c['date_solde'] ?? null, "comptes[$n].date_solde"),
            'etat' => $texte($c['etat_connexion'] ?? null, "comptes[$n].etat_connexion"), 'synchro' => horodatage_utc($texte($c['derniere_synchro'] ?? null, "comptes[$n].derniere_synchro"))];
    }
    $fenetres = [];
    foreach ($j['fenetres'] as $n => $f) {
        if (!is_array($f)) throw new ImportRefuse("Fenêtre $n invalide.");
        $cid = $compte($f['compte_hunch_id'] ?? null, "fenetres[$n]");
        $a = $date($f['debut'] ?? null, "fenetres[$n].debut"); $b = $date($f['fin'] ?? null, "fenetres[$n].fin");
        if ($a > $b) throw new ImportRefuse("Fenêtre $n à l'envers.");
        $sommes = [];
        foreach (['somme_cents', 'somme_sorties_cents', 'somme_entrees_cents'] as $k) if (array_key_exists($k, $f)) $sommes[$k] = $entier($f[$k], "fenetres[$n].$k");
        // Les sommes sont facultatives : le spentCents de Hunch exclut les virements et les paiements de carte, il ne vaut donc pas
        // la somme des sorties d'une fenêtre (constaté le 25 novembre). Le contrôle fort reste le nombre de lignes et le rapprochement des soldes.
        if ((isset($sommes['somme_sorties_cents']) && $sommes['somme_sorties_cents'] < 0) || (isset($sommes['somme_entrees_cents']) && $sommes['somme_entrees_cents'] < 0)) throw new ImportRefuse("Fenêtre $n : les sommes de sorties et d'entrées sont des valeurs positives.");
        $fenetres[] = ['compte' => $cid, 'debut' => $a, 'fin' => $b, 'nombre' => $entier($f['nombre_total'] ?? null, "fenetres[$n].nombre_total"), 'sommes' => $sommes, 'vus' => 0, 'total' => 0, 'sorties' => 0, 'entrees' => 0];
    }
    if (!$fenetres) throw new ImportRefuse('Aucune fenêtre : impossible de contrôler le nombre et la somme.');
    $txs = []; $ids = [];
    foreach ($j['transactions'] as $n => $t) {
        if (!is_array($t)) throw new ImportRefuse("Transaction $n invalide.");
        $hid = $texte($t['hunch_id'] ?? null, "transactions[$n].hunch_id");
        if ($hid === '' || strlen($hid) > 100) throw new ImportRefuse("Identifiant absent ou trop long (transactions[$n])."); // technique : colonne de 120 moins le préfixe d'annulation
        if (isset($ids[$hid])) throw new ImportRefuse("Identifiant en double (transactions[$n]).");
        $ids[$hid] = true;
        $att = $t['en_attente'] ?? false;
        if (!is_bool($att)) throw new ImportRefuse("en_attente invalide (transactions[$n]).");
        $x = ['hunch_id' => $hid, 'compte' => $compte($t['compte_hunch_id'] ?? null, "transactions[$n]"), 'date' => $date($t['date'] ?? null, "transactions[$n].date"),
            'cents' => $entier($t['montant_cents'] ?? null, "transactions[$n].montant_cents"), 'description' => $texte($t['description'] ?? null, "transactions[$n].description"),
            'marchand' => $texte($t['marchand'] ?? null, "transactions[$n].marchand"), 'categorie' => $texte($t['categorie'] ?? null, "transactions[$n].categorie"), 'en_attente' => $att];
        $dans = false;
        foreach ($fenetres as &$f) {
            if ($f['compte'] === $x['compte'] && $x['date'] >= $f['debut'] && $x['date'] <= $f['fin']) {
                $f['vus']++; $f['total'] += $x['cents']; $dans = true;
                if ($x['cents'] < 0) $f['sorties'] -= $x['cents']; else $f['entrees'] += $x['cents'];
            }
        }
        unset($f);
        if (!$dans) throw new ImportRefuse("Transaction hors de toute fenêtre (transactions[$n]).");
        $txs[] = $x;
    }
    foreach ($fenetres as $n => $f) {
        if ($f['vus'] !== $f['nombre']) throw new ImportRefuse("Fenêtre $n : {$f['vus']} lignes reçues, {$f['nombre']} annoncées. Rien n'a été écrit.");
        $calc = ['somme_cents' => $f['total'], 'somme_sorties_cents' => $f['sorties'], 'somme_entrees_cents' => $f['entrees']];
        foreach ($f['sommes'] as $k => $v) if ($calc[$k] !== $v) throw new ImportRefuse("Fenêtre $n : $k {$calc[$k]} au lieu de $v. Rien n'a été écrit.");
    }
    return [['source' => $source, 'comptes' => $comptes, 'fenetres' => $fenetres, 'transactions' => $txs], $emp];
}

/** Horodatage ISO 8601 vers DATETIME UTC (vide si absent). */
function horodatage_utc(string $v): string
{
    if ($v === '') return '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $v)) throw new ImportRefuse('Horodatage invalide.');
    return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/** Nature par défaut d'une ligne de banque (avant les règles). Le libellé n'est qu'une donnée de classement. */
function nature_defaut(array $x, string $typeCompte): string
{
    $c = mb_strtolower($x['categorie']);
    if (str_contains($c, 'card payment')) return 'paiement_carte';
    if (str_contains($c, 'transfer')) return 'virement';
    if ($x['cents'] < 0) return 'depense';
    if (str_contains($c, 'income')) return 'revenu';
    // Un dépôt inconnu dans un compte chèques ou épargne peut être un revenu : on le propose comme tel, à confirmer (R-09).
    // Sur une carte de crédit, une entrée est un remboursement d'achat.
    if (in_array($typeCompte, ['cheque', 'epargne'], true)) return 'revenu';
    return 'remboursement';
}

/** Repli sur la catégorie Hunch permis ? Jamais pour un dépôt inconnu d'un compte chèques ou épargne : seule une règle de marchand le classe (R-09). */
function repli_hunch_permis(array $x, string $typeCompte): bool
{
    $c = mb_strtolower($x['categorie']);
    if ($x['cents'] <= 0 || str_contains($c, 'income') || str_contains($c, 'transfer') || str_contains($c, 'card payment')) return true;
    return !in_array($typeCompte, ['cheque', 'epargne'], true);
}

/** Règles de classement par priorité. Retourne [nature, categorie_id|null, demander]. */
function classer(string $marchand, int $cents, ?int $compte, string $nature, ?array $regles = null, string $categorieHunch = ''): array
{
    static $cache = null;
    $regles ??= ($cache ??= q('SELECT * FROM regles WHERE actif = 1 ORDER BY priorite, id')->fetchAll());
    $m = marchand_norme($marchand);
    $cat = null; $demander = false;
    foreach ($regles as $r) {
        if ($r['marchand_contient'] !== '' && !str_contains($m, marchand_norme($r['marchand_contient']))) continue;
        if (($r['categorie_hunch'] ?? null) !== null && mb_strtolower($r['categorie_hunch']) !== mb_strtolower($categorieHunch)) continue;
        if ($r['marchand_contient'] === '' && ($r['categorie_hunch'] ?? null) === null) continue; // une règle sans critère ne classe rien
        $a = abs($cents);
        if ($r['montant_min_cents'] !== null && $a < (int)$r['montant_min_cents']) continue;
        if ($r['montant_max_cents'] !== null && $a > (int)$r['montant_max_cents']) continue;
        if ($r['compte_id'] !== null && (int)$r['compte_id'] !== $compte) continue;
        if ($r['action'] === 'nature' && $r['nature']) { $nature = $r['nature']; continue; }
        if ($r['action'] === 'demander') { $demander = true; break; }
        if ($r['action'] === 'categorie' && $r['categorie_id']) { $cat = (int)$r['categorie_id']; break; }
    }
    return [$nature, $cat, $demander];
}

function hist(int $import, string $table, int $id, string $action, ?array $avant): void
{
    q('INSERT INTO historique (import_id, table_nom, ligne_id, action, avant, le) VALUES (?, ?, ?, ?, ?, ?)',
        [$import, $table, $id, $action, $avant === null ? null : json_encode($avant, JSON_UNESCAPED_UNICODE), maintenant_utc()]);
}

/** Importe un fichier validé. Retourne le rapport. Même fichier déjà importé : aucun effet. */
function importer(string $chemin, string $aujourdhui): array
{
    $verrou = (int)q("SELECT GET_LOCK('picsou_import', 0)")->fetchColumn();
    if ($verrou !== 1) throw new ImportRefuse('Un autre import est en cours.');
    try {
        try {
            [$d, $emp] = import_valider($chemin, $aujourdhui);
        } catch (ImportRefuse $e) {
            q('INSERT INTO imports_refuses (le, empreinte, raison) VALUES (?, ?, ?)', [maintenant_utc(), is_file($chemin) ? hash_file('sha256', $chemin) : str_repeat('0', 64), mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }
        $deja = q("SELECT id FROM imports WHERE empreinte_fichier = ? AND statut = 'ok'", [$emp])->fetchColumn();
        if ($deja) return ['deja' => (int)$deja, 'message' => 'Ce fichier a déjà été importé : aucun effet.'];
        try {
            return transaction(fn() => importer_dans_transaction($d, $emp));
        } catch (ImportRefuse $e) {
            // Refus décidé pendant l'import (garde-fou) : tout a été annulé, on note seulement le refus.
            q('INSERT INTO imports_refuses (le, empreinte, raison) VALUES (?, ?, ?)', [maintenant_utc(), $emp, mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }
    } finally {
        q("SELECT RELEASE_LOCK('picsou_import')");
    }
}

function importer_dans_transaction(array $d, string $emp): array
{
    $now = maintenant_utc();
    $debut = min(array_column($d['fenetres'], 'debut'));
    $fin = max(array_column($d['fenetres'], 'fin'));
    q('INSERT INTO imports (empreinte_fichier, source, recu_le, debut, fin, lues) VALUES (?, ?, ?, ?, ?, ?)', [$emp, $d['source'], $now, $debut, $fin, count($d['transactions'])]);
    $imp = (int)db()->lastInsertId();
    $types = [];
    foreach (q('SELECT id, type FROM comptes')->fetchAll() as $c) $types[(int)$c['id']] = $c['type'];
    $r = ['ajoutees' => 0, 'mises_a_jour' => 0, 'quarantaine' => 0, 'disparues' => 0, 'jumelees' => 0, 'comptes' => []];
    $rangs = [];
    foreach ($d['transactions'] as $x) {
        $etat = $x['en_attente'] ? 'en_attente' : 'comptee';
        $marchand = $x['marchand'] !== '' ? $x['marchand'] : $x['description'];
        $cle = $x['compte'] . '|' . $x['date'] . '|' . $x['cents'] . '|' . marchand_norme($marchand);
        $rang = $rangs[$cle] = ($rangs[$cle] ?? -1) + 1;
        $empr = empreinte_tx((string)$x['compte'], $x['date'], $x['cents'], $marchand, $rang);
        $ex = q('SELECT * FROM transactions WHERE hunch_id = ?', [$x['hunch_id']])->fetch();
        if ($ex) {
            $chg = ['date_tx' => $x['date'], 'montant_cents' => $x['cents'], 'etat_banque' => $etat, 'marchand_brut' => mb_substr($x['description'], 0, 200), 'empreinte' => $empr];
            $diff = array_filter($chg, fn($v, $k) => (string)$ex[$k] !== (string)$v, ARRAY_FILTER_USE_BOTH);
            if ($diff) {
                hist($imp, 'transactions', (int)$ex['id'], 'modif', array_intersect_key($ex, $diff + ['a_revoir' => 0, 'vu_import_id' => 0]));
                $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($diff)));
                $revoir = isset($diff['montant_cents']) && $ex['ventilee'] ? ', a_revoir = 1' : '';
                q("UPDATE transactions SET $set$revoir, vu_import_id = ?, modifie_le = ? WHERE id = ?", [...array_values($diff), $imp, $now, $ex['id']]);
                $r['mises_a_jour']++;
            } else {
                q('UPDATE transactions SET vu_import_id = ? WHERE id = ?', [$imp, $ex['id']]);
            }
            continue;
        }
        // Nouvel identifiant : doublon probable si la même empreinte existe déjà sous un autre id (reconnexion de banque).
        $double = q("SELECT id FROM transactions WHERE empreinte = ? AND source <> 'manuelle' AND etat_banque <> 'disparue' AND etat_vie <> 'quarantaine' LIMIT 1", [$empr])->fetchColumn();
        if ($double) {
            // La ligne d'origine reste celle qui compte : elle est considérée comme revue (pas « disparue »).
            hist($imp, 'transactions', (int)$double, 'modif', ['vu_import_id' => q('SELECT vu_import_id FROM transactions WHERE id = ?', [$double])->fetchColumn()]);
            q('UPDATE transactions SET vu_import_id = ? WHERE id = ?', [$imp, $double]);
        }
        $nature = nature_defaut($x, $types[$x['compte']] ?? 'autre');
        [$nature, $cat, $demander] = classer($marchand, $x['cents'], $x['compte'], $nature, null, repli_hunch_permis($x, $types[$x['compte']] ?? 'autre') ? $x['categorie'] : '');
        $classee = in_array($nature, ['virement', 'paiement_carte'], true) || ($cat !== null && !$demander);
        q('INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand_brut, marchand, nature, categorie_id, source, hunch_id, categorie_hunch, empreinte,
               etat_banque, etat_classement, etat_vie, doublon_de, import_id, vu_import_id, cree_le, modifie_le) VALUES (?, \'banque\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$x['compte'], $x['date'], $x['cents'], mb_substr($x['description'], 0, 200), mb_substr($marchand, 0, 120), $nature, $demander ? null : $cat, $d['source'], $x['hunch_id'],
             mb_substr($x['categorie'], 0, 80), $empr, $etat, $classee ? 'classee' : 'a_classer', $double ? 'quarantaine' : 'active', $double ?: null, $imp, $imp, $now, $now]);
        hist($imp, 'transactions', (int)db()->lastInsertId(), 'ajout', null);
        $double ? $r['quarantaine']++ : $r['ajoutees']++;
    }
    // Disparues : relues dans une fenêtre, absentes du fichier. Jamais effacées.
    $connues = 0; $aDisparaitre = 0;
    foreach ($d['fenetres'] as $f) {
        $connues += (int)q("SELECT COUNT(*) FROM transactions WHERE compte_id = ? AND source <> 'manuelle' AND date_tx BETWEEN ? AND ? AND etat_banque <> 'disparue'
                            AND etat_vie <> 'quarantaine' AND (import_id IS NULL OR import_id <> ?)", [$f['compte'], $f['debut'], $f['fin'], $imp])->fetchColumn();
        $aDisparaitre += (int)q("SELECT COUNT(*) FROM transactions WHERE compte_id = ? AND source <> 'manuelle' AND date_tx BETWEEN ? AND ? AND etat_banque <> 'disparue'
                                 AND (vu_import_id IS NULL OR vu_import_id <> ?)", [$f['compte'], $f['debut'], $f['fin'], $imp])->fetchColumn();
    }
    // Garde-fou (R-02) : un fichier qui ferait disparaître une grande part de l'historique connu est refusé (la transaction SQL annule tout).
    if ($connues > 0 && $aDisparaitre * 100 > $connues * reglage('import_disparues_max_pct')) { // technique : pourcentage
        throw new ImportRefuse("Trop de lignes disparaîtraient ($aDisparaitre sur $connues) : import refusé, rien n'a été écrit.");
    }
    foreach ($d['fenetres'] as $f) {
        $rows = q("SELECT * FROM transactions WHERE compte_id = ? AND source <> 'manuelle' AND date_tx BETWEEN ? AND ? AND etat_banque <> 'disparue'
                   AND (vu_import_id IS NULL OR vu_import_id <> ?)", [$f['compte'], $f['debut'], $f['fin'], $imp])->fetchAll();
        foreach ($rows as $t) {
            hist($imp, 'transactions', (int)$t['id'], 'modif', ['etat_banque' => $t['etat_banque']]);
            q("UPDATE transactions SET etat_banque = 'disparue', modifie_le = ? WHERE id = ?", [$now, $t['id']]);
            $r['disparues']++;
        }
    }
    // Rapprochement des soldes, compte par compte.
    $avecAttente = reglage('solde_inclut_en_attente');
    foreach ($d['comptes'] as $cid => $c) {
        $cpt = q('SELECT * FROM comptes WHERE id = ?', [$cid])->fetch();
        $depart = $cpt['ancre_date'] === null;
        if ($depart) {
            // Point de départ : l'ancre est le solde rapporté moins les transactions du fichier pour ce compte.
            $somme = 0;
            foreach ($d['transactions'] as $x) if ($x['compte'] === $cid && (!$x['en_attente'] || $avecAttente)) $somme += $x['cents'];
            $debutC = min(array_column(array_filter($d['fenetres'], fn($f) => $f['compte'] === $cid), 'debut') ?: [$c['date']]);
            hist($imp, 'comptes', $cid, 'modif', ['ancre_solde_cents' => null, 'ancre_date' => null]);
            q('UPDATE comptes SET ancre_solde_cents = ?, ancre_date = ? WHERE id = ?', [$c['solde'] - $somme, jour_plus($debutC, -1), $cid]);
            $cpt = q('SELECT * FROM comptes WHERE id = ?', [$cid])->fetch();
        }
        $etats = etats_banque_comptes();
        $montants = q("SELECT montant_cents FROM transactions WHERE compte_id = ? AND source <> 'manuelle' AND etat_banque IN $etats AND etat_vie <> 'quarantaine'
                       AND date_tx > ? AND date_tx <= ?", [$cid, $cpt['ancre_date'], $c['date']])->fetchAll(PDO::FETCH_COLUMN);
        $rap = rapprochement((int)$cpt['ancre_solde_cents'], $montants, $c['solde']);
        $bon = $c['etat'] === '' || strtolower($c['etat']) === 'good';
        $concilie = $rap['concilie'] && $bon;
        q('INSERT INTO soldes (compte_id, rapporte_le, date_solde, solde_cents, attendu_cents, ecart_cents, etat_connexion, synchro_banque_le, concilie, depart, import_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$cid, $now, $c['date'], $c['solde'], $rap['attendu'], $rap['ecart'], $c['etat'] ?: null, $c['synchro'] ?: null, $concilie ? 1 : 0, $depart ? 1 : 0, $imp]);
        $r['comptes'][] = ['compte' => $cpt['nom'], 'rapporte' => $c['solde'], 'attendu' => $rap['attendu'], 'ecart' => $rap['ecart'], 'concilie' => $concilie, 'depart' => $depart, 'connexion' => $c['etat']];
    }
    $ap = apparier_mouvements($imp, aujourdhui());
    $r['virements_apparies'] = $ap['paires']; $r['mouvements_a_confirmer'] = $ap['a_confirmer'];
    $r['jumelees'] = jumeler_auto($imp);
    q('UPDATE imports SET ajoutees = ?, mises_a_jour = ?, quarantaine = ?, disparues = ?, jumelees = ?, rapport = ? WHERE id = ?',
        [$r['ajoutees'], $r['mises_a_jour'], $r['quarantaine'], $r['disparues'], $r['jumelees'], json_encode($r, JSON_UNESCAPED_UNICODE), $imp]);
    journaliser('import', "import $imp", null, $r);
    return ['import_id' => $imp] + $r;
}

/** Annule un import : remet exactement l'état d'avant (lignes ajoutées neutralisées, modifications restaurées, jumelages défaits). */
function annuler_import(int $imp): array
{
    return transaction(function () use ($imp) {
        $i = q('SELECT * FROM imports WHERE id = ? FOR UPDATE', [$imp])->fetch();
        if (!$i) throw new RuntimeException('Import inconnu.');
        if ($i['statut'] !== 'ok') throw new RuntimeException('Import déjà annulé.');
        $plusRecent = q("SELECT id FROM imports WHERE id > ? AND statut = 'ok' LIMIT 1", [$imp])->fetchColumn();
        if ($plusRecent) throw new RuntimeException("Annule d'abord l'import $plusRecent, plus récent.");
        foreach (q("SELECT * FROM jumelages WHERE annule_le IS NULL AND cree_le >= ? AND importee_id IN (SELECT ligne_id FROM historique WHERE import_id = ? AND table_nom = 'transactions')", [$i['recu_le'], $imp])->fetchAll() as $j) {
            defaire_jumelage((int)$j['id']);
        }
        $n = 0;
        foreach (q('SELECT * FROM historique WHERE import_id = ? ORDER BY id DESC', [$imp])->fetchAll() as $h) {
            if ($h['action'] === 'ajout') {
                q("UPDATE transactions SET hunch_id = CONCAT('annule:', ?, ':', hunch_id), empreinte = NULL, etat_vie = 'ignoree', etat_banque = 'disparue', modifie_le = ? WHERE id = ?",
                    [$imp, maintenant_utc(), $h['ligne_id']]);
            } else {
                $avant = json_decode((string)$h['avant'], true) ?: [];
                $t = $h['table_nom'];
                if (!in_array($t, ['transactions', 'comptes'], true)) continue;
                $cols = array_filter(array_keys($avant), fn($k) => preg_match('/^[a-z_]+$/', $k));
                if (!$cols) continue;
                q("UPDATE $t SET " . implode(', ', array_map(fn($k) => "$k = ?", $cols)) . ' WHERE id = ?', [...array_map(fn($k) => $avant[$k], $cols), $h['ligne_id']]);
            }
            $n++;
        }
        q('UPDATE soldes SET annule = 1 WHERE import_id = ?', [$imp]);
        q("UPDATE imports SET statut = 'annule', annule_le = ? WHERE id = ?", [maintenant_utc(), $imp]);
        journaliser('import annulé', "import $imp", null, ['lignes' => $n]);
        return ['annule' => $imp, 'lignes' => $n];
    });
}

/* ---------------------------------------------------------------- Jumelage */

function saisies_libres(): array
{
    return q("SELECT id, montant_cents cents, COALESCE(date_achat, date_tx) jour, compte_id, mode, categorie_id, etat_banque FROM transactions
              WHERE source = 'manuelle' AND etat_vie = 'active'")->fetchAll();
}

function importees_libres(int $fenetre): array
{
    return q("SELECT t.id, t.montant_cents cents, t.date_tx jour, t.compte_id, t.mode, t.categorie_id, t.etat_banque, t.marchand FROM transactions t
              WHERE t.source <> 'manuelle' AND t.etat_vie = 'active' AND t.etat_banque = 'comptee' AND t.date_tx >= ? AND t.ventilee = 0
              AND NOT EXISTS (SELECT 1 FROM jumelages j WHERE j.importee_id = t.id AND j.annule_le IS NULL)", [jour_plus(aujourdhui(), -$fenetre)])->fetchAll();
}

function parametres_jumelage(): array
{
    return ['fenetre' => reglage('jumelage_fenetre_jours'), 'pourboire_cents' => reglage('pourboire_max_cents'), 'pourboire_pct' => reglage('pourboire_max_pct')];
}

function refus_jumelage(): array
{
    $r = [];
    foreach (q('SELECT saisie_id, importee_id FROM refus_jumelage')->fetchAll() as $x) $r[$x['saisie_id'] . ':' . $x['importee_id']] = true;
    return $r;
}

function preparer_jumelage(): array
{
    $p = parametres_jumelage();
    $saisies = saisies_libres();
    if (!$saisies) return [[], [], $p];
    $plusVieille = min(array_column($saisies, 'jour'));
    $imp = importees_libres(max(0, jours_entre($plusVieille, aujourdhui())) + $p['fenetre']);
    foreach ($imp as &$i) { [, $cat] = classer((string)$i['marchand'], (int)$i['cents'], $i['compte_id'] === null ? null : (int)$i['compte_id'], 'depense'); $i['categorie_regle'] = $cat; }
    unset($i);
    foreach ($saisies as &$s) $s['categorie_regle'] = null;
    unset($s);
    return [$saisies, $imp, $p];
}

/** Jumelages automatiques après un import (conditions strictes). */
function jumeler_auto(int $imp): int
{
    if (!reglage('jumelage_auto')) return 0;
    [$s, $i, $p] = preparer_jumelage();
    if (!$s || !$i) return 0;
    $dec = jumelage_decider($s, $i, $p, refus_jumelage(), true);
    foreach ($dec['auto'] as [$sid, $iid]) jumeler([(int)$sid], (int)$iid, true);
    return count($dec['auto']);
}

/** Propositions à montrer dans Saisie (une à une et par groupes). */
function propositions_jumelage(): array
{
    [$s, $i, $p] = preparer_jumelage();
    if (!$s || !$i) return [];
    $dec = jumelage_decider($s, $i, $p, refus_jumelage(), false);
    $out = [];
    foreach ($dec['propose'] as [$sid, $iid, $raison]) $out[] = ['saisies' => [(int)$sid], 'importee' => (int)$iid, 'raison' => $raison];
    foreach ($i as $imp) foreach (jumelage_groupes($s, $imp, $p['fenetre'], (int)env('JUMELAGE_GROUPE_MAX', '4')) as $g) $out[] = ['saisies' => $g, 'importee' => (int)$imp['id'], 'raison' => 'groupe'];
    return $out;
}

/**
 * Jumelle une ou plusieurs saisies à une ligne importée. La ligne importée fait foi pour le montant, la date bancaire et le compte;
 * les saisies sont absorbées (hors des sommes) et donnent leur catégorie, leur note et leur date d'achat. Plusieurs saisies = ventilation.
 */
function jumeler(array $saisieIds, int $importeeId, bool $auto): void
{
    $i = q('SELECT * FROM transactions WHERE id = ? FOR UPDATE', [$importeeId])->fetch();
    if (!$i || $i['source'] === 'manuelle' || $i['etat_vie'] !== 'active' || $i['etat_banque'] !== 'comptee') throw new RuntimeException('Transaction de banque non jumelable.');
    if ((int)$i['ventilee'] === 1) throw new RuntimeException('Cette transaction est déjà ventilée : défais la ventilation d\'abord.');
    $saisies = [];
    foreach ($saisieIds as $sid) {
        $s = q("SELECT * FROM transactions WHERE id = ? AND source = 'manuelle' AND etat_vie = 'active' FOR UPDATE", [$sid])->fetch();
        if (!$s) throw new RuntimeException('Saisie déjà jumelée ou introuvable.');
        if ($s['mode'] === 'comptant') throw new RuntimeException('Une dépense payée comptant ne se jumelle jamais.');
        $saisies[] = $s;
    }
    $avant = ['importee' => array_intersect_key($i, array_flip(['categorie_id', 'etat_classement', 'note', 'date_achat', 'ventilee', 'nature']))];
    $now = maintenant_utc();
    if (count($saisies) === 1) {
        $s = $saisies[0];
        q('UPDATE transactions SET categorie_id = COALESCE(?, categorie_id), etat_classement = IF(? IS NULL, etat_classement, \'classee\'), note = COALESCE(?, note),
           date_achat = ?, nature = ?, modifie_le = ? WHERE id = ?', [$s['categorie_id'], $s['categorie_id'], $s['note'], $s['date_achat'] ?? $s['date_tx'], $s['nature'], $now, $importeeId]);
        if ((int)$s['ventilee'] === 1) {
            foreach (q('SELECT categorie_id, montant_cents FROM ventilations WHERE transaction_id = ?', [$s['id']])->fetchAll() as $v)
                q('INSERT INTO ventilations (transaction_id, categorie_id, montant_cents) VALUES (?, ?, ?)', [$importeeId, $v['categorie_id'], $v['montant_cents']]);
            q('UPDATE transactions SET ventilee = 1, a_revoir = IF(montant_cents <> ?, 1, 0) WHERE id = ?', [$s['montant_cents'], $importeeId]);
        }
    } else {
        $somme = array_sum(array_map(fn($s) => (int)$s['montant_cents'], $saisies));
        if ($somme !== (int)$i['montant_cents']) throw new RuntimeException('La somme des saisies ne correspond pas au montant de la banque.');
        foreach ($saisies as $s) {
            if ($s['categorie_id'] === null) throw new RuntimeException('Chaque saisie d\'un groupe doit avoir une enveloppe.');
            q('INSERT INTO ventilations (transaction_id, categorie_id, montant_cents) VALUES (?, ?, ?)', [$importeeId, $s['categorie_id'], $s['montant_cents']]);
        }
        q('UPDATE transactions SET ventilee = 1, etat_classement = \'classee\', date_achat = ?, modifie_le = ? WHERE id = ?', [$saisies[0]['date_achat'] ?? $saisies[0]['date_tx'], $now, $importeeId]);
    }
    foreach ($saisies as $s) {
        q("UPDATE transactions SET etat_vie = 'absorbee', modifie_le = ? WHERE id = ?", [$now, $s['id']]);
        q('INSERT INTO jumelages (importee_id, saisie_id, auto, avant, cree_le) VALUES (?, ?, ?, ?, ?)', [$importeeId, $s['id'], $auto ? 1 : 0, json_encode($avant, JSON_UNESCAPED_UNICODE), $now]);
    }
    journaliser($auto ? 'jumelage auto' : 'jumelage', "transaction $importeeId", null, ['saisies' => $saisieIds]);
}

/** Défait un jumelage (et ceux du même groupe) : état exact d'avant, et le refus est retenu. */
function defaire_jumelage(int $jid, bool $retenirRefus = false): void
{
    $j = q('SELECT * FROM jumelages WHERE id = ? AND annule_le IS NULL', [$jid])->fetch();
    if (!$j) return;
    $groupe = q('SELECT * FROM jumelages WHERE importee_id = ? AND annule_le IS NULL', [$j['importee_id']])->fetchAll();
    $avant = json_decode($j['avant'], true)['importee'] ?? [];
    $now = maintenant_utc();
    q('DELETE FROM ventilations WHERE transaction_id = ?', [$j['importee_id']]);
    $cols = array_filter(array_keys($avant), fn($k) => preg_match('/^[a-z_]+$/', $k));
    if ($cols) q('UPDATE transactions SET ' . implode(', ', array_map(fn($k) => "$k = ?", $cols)) . ', a_revoir = 0, modifie_le = ? WHERE id = ?', [...array_map(fn($k) => $avant[$k], $cols), $now, $j['importee_id']]);
    foreach ($groupe as $g) {
        q("UPDATE transactions SET etat_vie = 'active', modifie_le = ? WHERE id = ?", [$now, $g['saisie_id']]);
        q('UPDATE jumelages SET annule_le = ? WHERE id = ?', [$now, $g['id']]);
        if ($retenirRefus) q('INSERT IGNORE INTO refus_jumelage (importee_id, saisie_id, le) VALUES (?, ?, ?)', [$g['importee_id'], $g['saisie_id'], $now]);
    }
    journaliser('jumelage défait', 'transaction ' . $j['importee_id'], null, null);
}

/* ---------------------------------------------------------------- Virements et paiements entre comptes (R-04) */

/** Une règle « compte non suivi » couvre ce marchand : Marc a déjà tranché, on ne demande plus. */
function mouvement_externe(string $marchand, array $regles): bool
{
    $m = marchand_norme($marchand);
    foreach ($regles as $r) {
        if ($r['action'] === 'externe' && $r['marchand_contient'] !== '' && str_contains($m, marchand_norme($r['marchand_contient']))) return true;
    }
    return false;
}

/**
 * Apparie les jambes de virement et de paiement (lien_virement_id, chacune vers l'autre), puis passe à « à classer »
 * les mouvements restés seuls plus vieux que la fenêtre (leur contrepartie ne viendra plus) : ils vont dans « Mouvements à confirmer ».
 * Avec un import : l'état d'avant est noté par hist() (annulation exacte). Sans import (bin/apparier.php) : journal seulement.
 * $ecrire = false : compte seulement (essai).
 */
function apparier_mouvements(?int $imp, string $aujourdhui, bool $ecrire = true): array
{
    $fen = reglage('virement_fenetre_jours');
    $lignes = q("SELECT id, compte_id, date_tx jour, montant_cents cents FROM transactions WHERE nature IN ('virement','paiement_carte') AND lien_virement_id IS NULL
                 AND etat_vie = 'active' AND etat_banque <> 'disparue' AND source <> 'manuelle' AND compte_id IS NOT NULL")->fetchAll();
    $paires = apparier_virements($lignes, $fen);
    $avant = function (int $id) use ($imp): void {
        if ($imp === null) return;
        $t = q('SELECT lien_virement_id, etat_classement FROM transactions WHERE id = ?', [$id])->fetch();
        hist($imp, 'transactions', $id, 'modif', $t);
    };
    $now = maintenant_utc();
    if ($ecrire) {
        foreach ($paires as [$a, $b]) {
            $avant($a); $avant($b);
            q("UPDATE transactions SET lien_virement_id = ?, etat_classement = IF(mouvement_confirme = 1, etat_classement, 'classee'), modifie_le = ? WHERE id = ?", [$b, $now, $a]);
            q("UPDATE transactions SET lien_virement_id = ?, etat_classement = IF(mouvement_confirme = 1, etat_classement, 'classee'), modifie_le = ? WHERE id = ?", [$a, $now, $b]);
        }
    }
    $apparies = array_fill_keys(array_merge([], ...$paires), true);
    $regles = q('SELECT * FROM regles WHERE actif = 1')->fetchAll();
    $seules = q("SELECT id, marchand FROM transactions WHERE nature IN ('virement','paiement_carte') AND lien_virement_id IS NULL AND mouvement_confirme = 0
                 AND etat_classement = 'classee' AND etat_vie = 'active' AND etat_banque <> 'disparue' AND source <> 'manuelle' AND date_tx < ?", [jour_plus($aujourdhui, -$fen)])->fetchAll();
    $n = 0;
    foreach ($seules as $t) {
        if (isset($apparies[(int)$t['id']]) || mouvement_externe((string)$t['marchand'], $regles)) continue;
        $n++;
        if (!$ecrire) continue;
        $avant((int)$t['id']);
        q("UPDATE transactions SET etat_classement = 'a_classer', modifie_le = ? WHERE id = ?", [$now, $t['id']]);
    }
    return ['paires' => count($paires), 'a_confirmer' => $n];
}
