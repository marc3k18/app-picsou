<?php
declare(strict_types=1);
// Tâches quotidiennes de Picsou (cron, usager picsou) : bilan mensuel, ménage des fichiers d'import, veille de la synchro, alertes Home Assistant.
// Usage : php bin/quotidien.php [--essai]   (--essai : affiche ce qui serait fait, n'envoie rien, n'écrit rien)
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';
restore_exception_handler();
$essai = in_array('--essai', $argv, true);
$auj = aujourdhui();
$log = fn(string $m) => print(gmdate('Y-m-d H:i') . " $m\n");

// 1. Bilan mensuel (fonction 16) : photo du mois précédent après le délai; version révisée si les chiffres ont changé depuis.
$prec = periode_precedente(periode_mois($auj));
[$pd, $pf] = periode_bornes($prec);
$aDesDonnees = (int)q('SELECT COUNT(*) FROM lignes_comptees WHERE jour BETWEEN ? AND ?', [$pd, $pf])->fetchColumn() > 0;
// Un mois sans aucune donnée n'a pas de bilan (un bilan à zéro serait faux, pas vide).
if ($aDesDonnees && jours_entre($pf, $auj) >= reglage('bilan_delai_jours')) {
    $d = bilan_donnees($prec);
    $json = json_encode($d, JSON_UNESCAPED_UNICODE);
    $dernier = q('SELECT version, donnees FROM bilans WHERE periode = ? ORDER BY version DESC LIMIT 1', [$prec])->fetch();
    $comparer = fn($j) => json_encode(array_intersect_key(json_decode($j, true), ['entrees' => 1, 'sorties' => 1, 'par_categorie' => 1, 'par_source' => 1]));
    if (!$dernier || $comparer($dernier['donnees']) !== $comparer($json)) {
        $v = $dernier ? (int)$dernier['version'] + 1 : 1;
        $raison = $dernier ? 'Version révisée : une transaction tardive a changé le mois' : 'Clôture du mois';
        if (!$essai) q('INSERT INTO bilans (periode, version, cree_le, raison, donnees) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?)', [$prec, $v, $raison, $json]);
        $log("bilan $prec version $v ($raison)");
    }
}

// 2. Ménage : fichiers d'import plus vieux que la rétention.
$lim = time() - 86400 * reglage('imports_retention_jours'); // technique : secondes par jour
foreach (glob(APP_ROOT . '/storage/imports/*.json') ?: [] as $f) {
    if (filemtime($f) < $lim) { if (!$essai) unlink($f); $log('effacé ' . basename($f)); }
}

// 2 b. Tables qui grossissent (R-40) : imports refusés et alertes envoyées plus vieux que la conservation. journal_modifs et historique : jamais.
foreach (['imports_refuses' => 'import(s) refusé(s)', 'alertes_envoyees' => 'alerte(s) envoyée(s)'] as $table => $quoi) {
    $n = (int)q("SELECT COUNT(*) FROM $table WHERE le < UTC_TIMESTAMP() - INTERVAL ? DAY", [reglage('purge_jours')])->fetchColumn();
    if ($n === 0) continue;
    if (!$essai) q("DELETE FROM $table WHERE le < UTC_TIMESTAMP() - INTERVAL ? DAY", [reglage('purge_jours')]);
    $log(($essai ? 'serait effacé : ' : 'effacé : ') . "$n $quoi de plus de " . reglage('purge_jours') . ' jours');
}

// 3. Alertes Home Assistant (fonction 17) : appel sortant seulement, une alerte par sujet et par jour.
$url = (string)env('HA_WEBHOOK_URL', '');
if (reglage('ha_actif') && $url !== '') {
    $a = accueil($auj);
    $alertes = [];
    if (!$a['doutes'] && $a['disponible'] < reglage('ha_seuil_disponible_cents')) $alertes['disponible'] = 'Disponible aujourd\'hui : ' . montant_format($a['disponible']);
    if (reglage('ha_alerte_enveloppe')) foreach ($a['enveloppes'] as $e) if (in_array($e['etat'], ['trop_vite', 'depasse'], true)) $alertes['env-' . $e['id']] = $e['nom'] . ' : ' . ($e['etat'] === 'depasse' ? 'dépassée' : 'trop vite');
    if (reglage('ha_alerte_non_concilie')) foreach ($a['soldes'] as $c) if ($c['solde'] !== null && !$c['concilie']) $alertes['nc-' . $c['id']] = $c['nom'] . ' : non concilié';
    if (reglage('ha_alerte_synchro') && ($a['jours_import'] === null || $a['jours_import'] > reglage('synchro_alerte_jours'))) $alertes['synchro'] = 'Synchro en retard';
    foreach ($alertes as $cle => $msg) {
        $k = $cle . ':' . $auj;
        if (q('SELECT 1 FROM alertes_envoyees WHERE cle = ?', [$k])->fetchColumn()) continue;
        if ($essai) { $log("alerte (essai) $msg"); continue; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)env('HTTP_DELAI', '10'),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['titre' => 'Picsou', 'message' => $msg], JSON_UNESCAPED_UNICODE)]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ok = $code >= 200 && $code < 300; // technique : codes HTTP de succès
        q('INSERT INTO alertes_envoyees (cle, le, ok, detail) VALUES (?, UTC_TIMESTAMP(), ?, ?)', [$k, $ok ? 1 : 0, "HTTP $code"]);
        $log("alerte $msg : HTTP $code");
    }
}
$log('fini');
