<?php
declare(strict_types=1);
// Tests d'intégration sur la base picsou_essai (recréée par bin/verifier.sh avant chaque passage). Inclus par tests/run.php, en root.
putenv('PICSOU_ENV=' . __DIR__ . '/essai.env');
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/donnees.php';
require_once __DIR__ . '/../src/import.php';
require_once __DIR__ . '/../src/ecritures.php';
restore_exception_handler();
db(new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=picsou_essai;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]));
db()->exec("SET time_zone = '+00:00'");
aujourdhui('2026-12-14');

$x = fn(string $sql, array $a = []) => q($sql, $a)->fetchColumn();
q("INSERT INTO usager (id, nom, cree_le) VALUES (1, 'Essai', UTC_TIMESTAMP())");
q("INSERT INTO comptes (id, nom, type, hunch_id, inclus_disponible) VALUES (1, 'Chèque', 'cheque', 'A', 1), (2, 'Visa', 'carte', 'V', 0), (3, 'Épargne', 'epargne', 'E', 0)");
q("DELETE FROM categories"); // les migrations ajoutent des catégories de départ; les tests posent les leurs
q("INSERT INTO categories (id, nom, groupe) VALUES (1, 'Épicerie', 'enveloppe'), (2, 'Essence', 'enveloppe'), (3, 'Restaurants', 'enveloppe'), (4, 'Paye', 'revenu'), (5, 'Logement', 'fixe')");
q("INSERT INTO enveloppes (categorie_id, periode, report) VALUES (1, 'mois', 1), (2, 'mois', 1), (3, 'mois', 1)");
q("INSERT INTO budget (categorie_id, periode, montant_cents) VALUES (1, '2026-11', 30000), (2, '2026-11', 10000), (3, '2026-11', 25000)");
q("INSERT INTO regles (nom, marchand_contient, action, categorie_id, nature, priorite) VALUES ('W', 'WALMART', 'categorie', 1, NULL, 10), ('P', 'CREDIT CARD', 'nature', NULL, 'paiement_carte', 5), ('S', 'PETRO', 'demander', NULL, NULL, 20)");

$n = 0;
function fichier(array $d): string { global $n; $f = sys_get_temp_dir() . '/picsou-essai-' . getmypid() . '-' . (++$n) . '.json'; file_put_contents($f, json_encode($d)); return $f; }
function tx(string $id, string $c, string $j, int $m, string $desc, bool $att = false, string $cat = ''): array
{ return ['hunch_id' => $id, 'compte_hunch_id' => $c, 'date' => $j, 'montant_cents' => $m, 'description' => $desc, 'marchand' => $desc, 'categorie' => $cat, 'en_attente' => $att]; }
function lot(array $txs, array $soldes, array $fen): array
{
    $f = [];
    foreach ($fen as [$c, $a, $b]) {
        $l = array_filter($txs, fn($t) => $t['compte_hunch_id'] === $c && $t['date'] >= $a && $t['date'] <= $b);
        $m = array_column($l, 'montant_cents');
        $f[] = ['compte_hunch_id' => $c, 'debut' => $a, 'fin' => $b, 'nombre_total' => count($l), 'somme_sorties_cents' => -array_sum(array_filter($m, fn($v) => $v < 0)), 'somme_entrees_cents' => array_sum(array_filter($m, fn($v) => $v > 0))];
    }
    $cs = [];
    foreach ($soldes as $c => $s) $cs[] = ['hunch_id' => $c, 'solde_cents' => $s, 'date_solde' => '2026-12-14', 'etat_connexion' => 'good', 'derniere_synchro' => '2026-12-14T03:00:00Z'];
    return ['schema' => 1, 'source' => 'hunch', 'genere_le' => '2026-12-14T03:00:00Z', 'comptes' => $cs, 'fenetres' => $f, 'transactions' => array_values($txs)];
}
$compteTx = fn() => (int)q('SELECT COUNT(*) FROM transactions')->fetchColumn();
$soldeOk = fn(int $c) => (bool)q('SELECT concilie FROM soldes WHERE compte_id = ? AND annule = 0 ORDER BY id DESC LIMIT 1', [$c])->fetchColumn();
$depense = fn(int $cat) => depense_de($cat, '2026-12-01', '2026-12-31');

// 1. Premier import : historique, solde de départ rapproché à 0,00 $
$t1 = [tx('a1', 'A', '2026-12-01', 221144, 'PAYROLL ACME', false, 'Income'), tx('a2', 'A', '2026-12-02', -32450, 'HABITATIONS EXEMPLE'),
       tx('v1', 'V', '2026-12-03', -8000, 'WALMART #123'), tx('a3', 'A', '2026-12-05', -10000, 'CREDIT CARD/LOC PAY.', false, 'Card Payment'),
       tx('v2', 'V', '2026-12-05', 10000, 'PAYMENT THANK YOU', false, 'Card Payment'), tx('a4', 'A', '2026-12-06', -50000, 'MB-TRANSFER', false, 'Transfers'),
       tx('e1', 'E', '2026-12-06', 50000, 'MB-TRANSFER', false, 'Transfers'), tx('v3', 'V', '2026-12-07', -6000, 'PETRO-CANADA'), tx('v4', 'V', '2026-12-08', -1500, 'COUCHE TARD', true)];
$f1 = fichier(lot($t1, ['A' => 300000, 'V' => -100000, 'E' => 500000], [['A', '2026-12-01', '2026-12-14'], ['V', '2026-12-01', '2026-12-14'], ['E', '2026-12-01', '2026-12-14']]));
$r1 = importer($f1, '2026-12-14');
$instantane = fn() => q("SELECT GROUP_CONCAT(CONCAT(transaction_id, ':', montant_cents) ORDER BY transaction_id) FROM lignes_comptees")->fetchColumn();
$apres1 = $instantane();
ok('import 1 : lignes ajoutées', ($r1['ajoutees'] ?? 0) === 9);
ok('import 1 : soldes de départ conciliés', $soldeOk(1) && $soldeOk(2) && $soldeOk(3));
ok('Walmart classé Épicerie', $depense(1) === 8000);
ok('station : demander, à classer', $x("SELECT etat_classement FROM transactions WHERE hunch_id = 'v3'") === 'a_classer');
ok('en attente hors des sommes', $x("SELECT COUNT(*) FROM lignes_comptees WHERE transaction_id = (SELECT id FROM transactions WHERE hunch_id = 'v4')") === 0);
$tm = totaux_mois('2026-12');
ok('paiement Visa et pont : ni dépensé ni reçu', $tm['total_entrees'] === 221144 && $tm['total_sorties'] === 32450 + 8000 + 6000);
ok('virements : somme nulle sur les comptes suivis', (int)$x("SELECT SUM(montant_cents) FROM transactions WHERE nature IN ('virement','paiement_carte') AND etat_vie = 'active'") === 0);
$idH = fn(string $h) => (int)$x('SELECT id FROM transactions WHERE hunch_id = ?', [$h]);
$lien = fn(string $h) => (int)$x('SELECT lien_virement_id FROM transactions WHERE hunch_id = ?', [$h]);
ok('R-04 : paiement de carte apparié, chaque jambe pointe vers l\'autre', $lien('a3') === $idH('v2') && $lien('v2') === $idH('a3'));
ok('R-04 : virement vers l\'épargne apparié', $lien('a4') === $idH('e1') && $lien('e1') === $idH('a4') && ($r1['virements_apparies'] ?? 0) === 2);

// 2. Même fichier deux fois : aucun effet
$avant = $compteTx();
$r2 = importer($f1, '2026-12-14');
ok('même fichier : aucun effet', isset($r2['deja']) && $compteTx() === $avant);

// 3. Fichiers invalides : aucune écriture
$avantImports = (int)$x('SELECT COUNT(*) FROM imports');
$inval = [
    'compte inconnu' => lot([tx('z1', 'Z', '2026-12-10', -100, 'X')], [], [['Z', '2026-12-10', '2026-12-10']]),
    'date future' => lot([tx('z2', 'A', '2027-03-10', -100, 'X')], [], [['A', '2027-03-10', '2027-03-10']]),
    'texte trop long' => lot([tx('z3', 'A', '2026-12-10', -100, str_repeat('x', 500))], [], [['A', '2026-12-10', '2026-12-10']]),
];
$m = lot([tx('z4', 'A', '2026-12-10', -100, 'X')], [], [['A', '2026-12-10', '2026-12-10']]); $m['transactions'][0]['montant_cents'] = 1.5; $inval['montant non entier'] = $m;
$m = lot([tx('z5', 'A', '2026-12-10', -100, 'X'), tx('z6', 'A', '2026-12-11', -200, 'Y')], [], [['A', '2026-12-10', '2026-12-11']]); array_pop($m['transactions']); $inval['ligne retirée'] = $m;
$m = lot([tx('z7', 'A', '2026-12-10', -100, 'X'), tx('z8', 'A', '2026-12-11', -200, 'Y')], [], [['A', '2026-12-10', '2026-12-11']]); $m['transactions'][1]['montant_cents'] = -2000; $inval['chiffre mal retranscrit'] = $m;
$m = lot([tx('z9', 'A', '2026-12-10', -100, 'X')], [], [['A', '2026-12-10', '2026-12-10']]); unset($m['fenetres'][0]['nombre_total']); $inval['nombre de Hunch absent'] = $m;
foreach ($inval as $nom => $d) {
    $refuse = false;
    try { importer(fichier($d), '2026-12-14'); } catch (ImportRefuse) { $refuse = true; }
    ok("fichier invalide ($nom) : refusé", $refuse);
}
ok('fichiers invalides : aucune écriture', $compteTx() === $avant && (int)$x('SELECT COUNT(*) FROM imports') === $avantImports);

// 4. Deux imports en même temps : le second est refusé
$autre = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=picsou_essai', 'root', '');
$autre->query("SELECT GET_LOCK('picsou_import', 0)");
$refuse = false;
try { importer(fichier(lot([], ['A' => 300000], [['A', '2026-12-13', '2026-12-14']])), '2026-12-14'); } catch (ImportRefuse) { $refuse = true; }
ok('deux imports en même temps : refusé', $refuse);
$autre->query("SELECT RELEASE_LOCK('picsou_import')");
$autre = null;

// 5. Fenêtre qui chevauche, en attente devenue comptée avec un autre id, montant et date, ligne disparue
$t2 = array_values(array_filter($t1, fn($t) => $t['hunch_id'] !== 'v4'));
$t2[] = tx('v4b', 'V', '2026-12-09', -1800, 'COUCHE TARD');
$t2[] = tx('a5', 'A', '2026-12-12', -4000, 'WALMART #123');
$f2 = fichier(lot($t2, ['A' => 296000, 'V' => -101800, 'E' => 500000], [['A', '2026-12-01', '2026-12-14'], ['V', '2026-12-01', '2026-12-14'], ['E', '2026-12-01', '2026-12-14']]));
$r5 = importer($f2, '2026-12-14');
ok('ligne disparue marquée, jamais effacée', $x("SELECT etat_banque FROM transactions WHERE hunch_id = 'v4'") === 'disparue' && $r5['disparues'] === 1);
ok('en attente devenue comptée : une seule compte', (int)$x("SELECT COUNT(*) FROM lignes_comptees WHERE marchand = 'COUCHE TARD'") === 1);
ok('rapprochement à 0,00 $ sur tous les comptes', $soldeOk(1) && $soldeOk(2) && $soldeOk(3));

// 6. Reconnexion : mêmes transactions sous de nouveaux ids : zéro doublon compté
$avantDep = $depense(1);
$t3 = array_map(fn($t) => ['hunch_id' => 'r-' . $t['hunch_id']] + $t, $t2);
$r6 = importer(fichier(lot($t3, ['A' => 296000, 'V' => -101800, 'E' => 500000], [['A', '2026-12-01', '2026-12-14'], ['V', '2026-12-01', '2026-12-14'], ['E', '2026-12-01', '2026-12-14']])), '2026-12-14');
ok('reconnexion : doublons en quarantaine', $r6['quarantaine'] === count($t3) && $r6['ajoutees'] === 0);
ok('reconnexion : zéro doublon compté', $depense(1) === $avantDep && $r6['disparues'] === 0);
ok('reconnexion : comptes toujours conciliés', $soldeOk(1) && $soldeOk(2));

// 7. Annuler un import remet l'état d'avant, puis le refaire
$etat = fn() => q("SELECT GROUP_CONCAT(CONCAT(id, ':', etat_vie, ':', etat_banque, ':', montant_cents) ORDER BY id) FROM transactions WHERE hunch_id NOT LIKE 'annule:%' OR hunch_id IS NULL")->fetchColumn();
$avantAnnul = $etat();
annuler_import($r6['import_id']);
annuler_import($r5['import_id']);
ok('annuler : la ligne disparue revient en attente', $x("SELECT etat_banque FROM transactions WHERE hunch_id = 'v4'") === 'en_attente');
ok('annuler : état identique à celui d\'avant les deux imports', $instantane() === $apres1);
$r7 = importer($f2, '2026-12-14');
ok('refaire l\'import annulé', ($r7['ajoutees'] ?? -1) === 2 && $soldeOk(1) && $soldeOk(2));

// R-04 : un virement seul plus vieux que la fenêtre va dans « Mouvements à confirmer », un récent attend sa contrepartie; annuler remet tout
$liens = fn() => q("SELECT GROUP_CONCAT(CONCAT(id, ':', COALESCE(lien_virement_id, '-'), ':', etat_classement) ORDER BY id) FROM transactions WHERE nature IN ('virement','paiement_carte')")->fetchColumn();
$liensHorsAnnules = fn() => q("SELECT GROUP_CONCAT(CONCAT(id, ':', COALESCE(lien_virement_id, '-'), ':', etat_classement) ORDER BY id) FROM transactions WHERE nature IN ('virement','paiement_carte') AND (hunch_id IS NULL OR hunch_id NOT LIKE 'annule:%')")->fetchColumn();
ok('R-04 : liens d\'origine intacts après annulations et reprise', $lien('a3') === $idH('v2') && $lien('a4') === $idH('e1'));
$t4 = array_merge($t2, [tx('a8', 'A', '2026-12-02', -7000, 'INTERAC E-TRANSFER', false, 'Transfers'), tx('a9', 'A', '2026-12-13', -3000, 'INTERAC E-TRANSFER', false, 'Transfers')]);
$f4 = fichier(lot($t4, ['A' => 286000, 'V' => -101800, 'E' => 500000], [['A', '2026-12-01', '2026-12-14'], ['V', '2026-12-01', '2026-12-14'], ['E', '2026-12-01', '2026-12-14']]));
$avantLiens = $liensHorsAnnules();
$r8 = importer($f4, '2026-12-14');
$cl = fn(string $h) => $x('SELECT etat_classement FROM transactions WHERE hunch_id = ?', [$h]);
ok('R-04 : virement seul de 12 jours : à confirmer', $cl('a8') === 'a_classer' && ($r8['mouvements_a_confirmer'] ?? 0) === 1);
ok('R-04 : virement seul d\'hier : attend sa contrepartie', $cl('a9') === 'classee');
annuler_import($r8['import_id']);
if (getenv('PICSOU_DEBUG')) fwrite(STDERR, "AVANT $avantLiens\nAPRES " . $liensHorsAnnules() . "\n");
ok('R-04 : annuler l\'import remet les liens et les états d\'avant', $liensHorsAnnules() === $avantLiens);
$r8 = importer($f4, '2026-12-14');
ok('R-04 : refaire l\'import, même résultat', $cl('a8') === 'a_classer' && $cl('a9') === 'classee' && $lien('a3') === $idH('v2'));
ok('R-04 : soldes inchangés par l\'appariement', $soldeOk(1) && $soldeOk(2) && $soldeOk(3));

// R-02 : garde-fou. Un fichier où presque toute la carte V a disparu est refusé en entier, rien n'est écrit.
$avantGF = $etat(); $nImports = (int)$x('SELECT COUNT(*) FROM imports'); $nRefus = (int)$x('SELECT COUNT(*) FROM imports_refuses');
$tGF = array_values(array_filter($t2, fn($t) => $t['compte_hunch_id'] !== 'V'));
$refuse = false;
try { importer(fichier(lot($tGF, ['A' => 296000, 'V' => -101800, 'E' => 500000], [['A', '2026-12-01', '2026-12-14'], ['V', '2026-12-01', '2026-12-14'], ['E', '2026-12-01', '2026-12-14']])), '2026-12-14'); }
catch (ImportRefuse $e) { $refuse = str_contains($e->getMessage(), 'Trop de lignes disparaîtraient'); }
ok('R-02 : trop de disparues, import refusé', $refuse);
ok('R-02 : rien d\'écrit (transactions, imports), refus noté', $etat() === $avantGF && (int)$x('SELECT COUNT(*) FROM imports') === $nImports && (int)$x('SELECT COUNT(*) FROM imports_refuses') === $nRefus + 1);

// 8. Jumelage : saisie de 40 $ (compte non précisé) et l'achat Walmart de 40 $ importé
aujourdhui('2026-12-14');
q("INSERT INTO transactions (mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES ('carte', '2026-12-12', -4000, 'Walmart', 'depense', 1, 'manuelle', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$sid = (int)db()->lastInsertId();
$avantJ = $depense(1);
ok('saisie et importée : comptées deux fois avant le jumelage', $avantJ === 8000 + 4000 + 4000);
transaction(fn() => jumeler_auto(0));
ok('jumelage automatique : 40 $ comptés une fois', $depense(1) === 12000 && $x('SELECT etat_vie FROM transactions WHERE id = ?', [$sid]) === 'absorbee');
$jid = (int)$x('SELECT id FROM jumelages WHERE saisie_id = ?', [$sid]);
transaction(fn() => defaire_jumelage($jid, true));
ok('annulation du jumelage : état identique à l\'avant', $depense(1) === $avantJ && $x('SELECT etat_vie FROM transactions WHERE id = ?', [$sid]) === 'active');
transaction(fn() => jumeler_auto(0));
ok('le refus est retenu', $x('SELECT etat_vie FROM transactions WHERE id = ?', [$sid]) === 'active');
q("UPDATE transactions SET etat_vie = 'ignoree' WHERE id = ?", [$sid]);

// 9. Comptant jamais jumelé
q("INSERT INTO transactions (mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES ('comptant', '2026-12-07', -6000, 'Dépanneur', 'depense', 2, 'manuelle', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$cid = (int)db()->lastInsertId();
transaction(fn() => jumeler_auto(0));
ok('comptant jamais jumelé', $x('SELECT etat_vie FROM transactions WHERE id = ?', [$cid]) === 'active');
q("UPDATE transactions SET etat_vie = 'ignoree' WHERE id = ?", [$cid]);

// 10. Ventilation : 45 $ et 15 $ saisis, 60 $ importé : 60 $ comptés
q("INSERT INTO transactions (mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES
   ('carte', '2026-12-07', -4500, 'Petro', 'depense', 2, 'manuelle', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
   ('carte', '2026-12-07', -1500, 'Petro', 'depense', 3, 'manuelle', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$s1 = (int)db()->lastInsertId(); $s2 = $s1 + 1; // insertion multiple : premier id
$props = propositions_jumelage();
$groupe = array_values(array_filter($props, fn($p) => $p['raison'] === 'groupe'));
ok('groupe 45 $ + 15 $ proposé', count($groupe) >= 1 && $groupe[0]['saisies'] === [$s1, $s2]);
transaction(fn() => jumeler([$s1, $s2], (int)$groupe[0]['importee'], false));
ok('60 $ comptés (45 essence, 15 restaurants)', $depense(2) === 4500 && $depense(3) === 1500);
ok('somme des parts = montant', (int)$x('SELECT SUM(montant_cents) FROM ventilations WHERE transaction_id = ?', [$groupe[0]['importee']]) === -6000);

// 11. Enveloppe recalculée et Remplir une seule fois par revenu
$env = etat_enveloppe_complet(['id' => 2, 'nom' => 'Essence', 'periode' => 'mois', 'report' => 1], '2026-12-14');
ok('Essence : disponible = budget + report', $env['disponible'] === 10000 + 10000 && $env['reste'] === 20000 - 4500);
$paye = (int)$x("SELECT id FROM transactions WHERE hunch_id = 'a1'");
q('INSERT INTO remplissages (transaction_id, periode, cree_le) VALUES (?, ?, UTC_TIMESTAMP())', [$paye, '2026-12']);
$deux = false;
try { q('INSERT INTO remplissages (transaction_id, periode, cree_le) VALUES (?, ?, UTC_TIMESTAMP())', [$paye, '2026-12']); } catch (PDOException) { $deux = true; }
ok('paye réimportée : pas de second remplissage', $deux);

// 11 bis. Marchand contenant du HTML : affiché en texte
require_once __DIR__ . '/../src/vues.php';
$html = ligne_tx(['id' => 1, 'date_tx' => '2026-12-01', 'date_achat' => null, 'marchand' => '<script>alert(1)</script>', 'marchand_brut' => '', 'etat_banque' => 'comptee',
    'etat_vie' => 'active', 'etat_classement' => 'classee', 'nature' => 'depense', 'a_revoir' => 0, 'mode' => 'banque', 'ventilee' => 0, 'cat' => '<b>x</b>', 'compte' => null, 'montant_cents' => -100]);
ok('marchand HTML échappé dans les listes', !str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;') && !str_contains($html, '<b>'));
ok('CSV : marchand avec formule neutralisé', str_starts_with(csv_cellule('=cmd|x'), '"\'='));

// 12. Restauration d'un dump dans une base d'essai : même disponible
$acc = accueil('2026-12-14');
ok('accueil calculé', is_int($acc['disponible']));
ok('aucune entrée attendue : signalé', in_array('aucune entrée d\'argent attendue (Administration, Récurrences)', $acc['doutes'], true));
q("INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents) VALUES ('Paye', 'PAYROLL', 'entree', 'deux_semaines', '2026-12-01', 221144), ('Loyer', 'HABITATIONS', 'sortie', 'mois', '2026-12-02', 32450)");
$acc = accueil('2026-12-14');
ok('prochaine entrée : 15 décembre', ($acc['entree']['jour'] ?? '') === '2026-12-15');
ok('disponible = soldes inclus moins sorties moins réserve', $acc['disponible'] === $acc['solde_inclus'] - $acc['sorties'] - $acc['reserve']);
exec('mariadb-dump --single-transaction picsou_essai 2>/dev/null | mariadb picsou_essai_restauration 2>&1', $o, $rc);
if ($rc === 0) {
    $principal = db();
    db(new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=picsou_essai_restauration;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]));
    $acc2 = accueil('2026-12-14');
    ok('restauration : même disponible', $acc2['disponible'] === $acc['disponible']);
    db($principal);
} else { ok('restauration : dump rejoué', false); }

// Jeton Cloudflare Access (remarque 11) : signature, audience, émetteur, expiration, courriel
$cle = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$pub = openssl_pkey_get_details($cle)['key'];
$jwt = function (array $c, string $alg = 'RS256', string $kid = 'k1') use ($cle): string {
    $h = b64u_enc(json_encode(['alg' => $alg, 'kid' => $kid])); $p = b64u_enc(json_encode($c));
    openssl_sign("$h.$p", $sig, $cle, OPENSSL_ALGO_SHA256);
    return "$h.$p." . b64u_enc($sig);
};
$t0 = time();
$bon = ['aud' => ['aud-essai'], 'iss' => 'https://equipe-essai.cloudflareaccess.com', 'exp' => $t0 + 600, 'nbf' => $t0 - 10, 'email' => 'owner@example.com'];
ok('Access : jeton valide accepté', jwt_access_valide($jwt($bon), $t0, ['k1' => $pub]));
ok('Access : mauvaise audience refusée', !jwt_access_valide($jwt(['aud' => ['autre']] + $bon), $t0, ['k1' => $pub]));
ok('Access : expiré refusé', !jwt_access_valide($jwt(['exp' => $t0 - 1] + $bon), $t0, ['k1' => $pub]));
ok('Access : autre courriel refusé', !jwt_access_valide($jwt(['email' => 'intrus@example.com'] + $bon), $t0, ['k1' => $pub]));
ok('Access : autre émetteur refusé', !jwt_access_valide($jwt(['iss' => 'https://autre.cloudflareaccess.com'] + $bon), $t0, ['k1' => $pub]));
ok('Access : alg none refusé', !jwt_access_valide(b64u_enc('{"alg":"none","kid":"k1"}') . '.' . b64u_enc(json_encode($bon)) . '.', $t0, ['k1' => $pub]));
$autreCle = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]))['key'];
ok('Access : signature d\'une autre clé refusée', !jwt_access_valide($jwt($bon), $t0, ['k1' => $autreCle]));
ok('Access : kid inconnu refusé', !jwt_access_valide($jwt($bon, 'RS256', 'k9'), $t0, ['k1' => $pub]));

// Solde calculé et solde vu à la banque (sans solde fourni par l'import)
q("INSERT INTO comptes (id, nom, type, hunch_id, inclus_disponible) VALUES (90, 'Sans solde', 'cheque', 'Z', 0)");
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand_brut, marchand, nature, source, hunch_id, etat_banque, etat_classement, etat_vie, cree_le, modifie_le) VALUES
   (90, 'banque', '2026-12-01', -1000, 'X', 'X', 'depense', 'csv', 'z1', 'comptee', 'classee', 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
   (90, 'banque', '2026-12-05', 5000, 'Y', 'Y', 'revenu', 'csv', 'z2', 'comptee', 'classee', 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$s90 = fn() => soldes_actuels()[90];
ok('Solde : sans point de départ, aucun solde et non concilié', $s90()['solde'] === null && !$s90()['concilie']);
$r = enregistrer_solde_vu(90, 14000, '2026-12-05');
ok('Solde vu : premier solde devient le point de départ', $r['depart'] && $r['concilie'] && (int)$x('SELECT ancre_solde_cents FROM comptes WHERE id = 90') === 10000);
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand_brut, marchand, nature, source, hunch_id, etat_banque, etat_classement, etat_vie, cree_le, modifie_le) VALUES
   (90, 'banque', '2026-12-10', -2500, 'W', 'W', 'depense', 'csv', 'z3', 'comptee', 'classee', 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
ok('Solde : calculé avec les transactions arrivées après', $s90()['solde'] === 11500);
ok('Solde : transaction après la dernière vérification, non concilié', !$s90()['concilie'] && str_contains((string)$s90()['raison'], 'vérifié avec la banque le 2026-12-05'));
$r = enregistrer_solde_vu(90, 11000, '2026-12-10');
ok('Solde vu : écart signalé', !$r['concilie'] && $r['ecart'] === -500 && !$s90()['concilie']);
$r = enregistrer_solde_vu(90, 11500, '2026-12-10');
ok('Solde vu : concilié quand le calcul et la banque concordent', $r['concilie'] && $s90()['concilie']);

// Placements et valeur nette
q("INSERT INTO comptes (id, nom, type, inclus_disponible) VALUES (91, 'REER essai', 'placement', 0)");
$epAvant = accueil('2026-12-14')['epargne'];
enregistrer_solde_vu(91, 100000, '2026-09-30');
$vn = valeur_nette();
ok('Placement : compté dans la valeur nette', in_array(91, array_map(fn($c) => (int)$c['id'], $vn['actifs']), true) && ($vn['par_type']['placement'] ?? 0) === 100000);
ok('Placement : jamais dans l\'épargne de l\'accueil', accueil('2026-12-14')['epargne'] === $epAvant);
ok('Valeur nette : actifs moins dettes', $vn['nette'] === $vn['total_actifs'] - $vn['total_passifs']);

// Relevés de placement
releve_enregistrer(91, ['date_debut' => '2026-10-01', 'date_fin' => '2026-12-01', 'valeur_debut' => 100000, 'cotisations' => 20000, 'retraits' => 0, 'valeur_fin' => 125000, 'cout' => 110000,
    'taux' => [['periode' => '12 derniers mois', 'pc' => 850, 'methode' => 'essai']], 'source' => 'essai']);
$pl = placements_donnees()[91];
ok('Relevé : valeur et gain', $pl['valeur'] === 125000 && $pl['gain'] === 15000);
ok('Relevé : variation sans les cotisations', $pl['periodes'][0]['variation'] === 5000);
ok('Relevé : placement toujours concilié, sans ancre', soldes_actuels()[91]['concilie'] && $x('SELECT ancre_date FROM comptes WHERE id = 91') === null);
ok('Relevé : refusé sur un compte qui n\'est pas un placement', lance(fn() => releve_enregistrer(1, ['date_fin' => '2026-12-01', 'valeur_fin' => 1])));
releve_enregistrer(91, ['date_fin' => '2026-12-01', 'valeur_fin' => 126000]);
ok('Relevé : même date remplace', (int)$x('SELECT COUNT(*) FROM releves_placement WHERE compte_id = 91') === 1 && placements_donnees()[91]['valeur'] === 126000);

// Classement : remboursement et repli sur la catégorie Hunch
ok('Nature : montant positif hors revenu sur une carte = remboursement (R-09 : sur un compte chèques, revenu proposé)', nature_defaut(['cents' => 2000, 'categorie' => 'Shopping'], 'carte') === 'remboursement' && nature_defaut(['cents' => 2000, 'categorie' => 'Shopping'], 'cheque') === 'revenu');
ok('Nature : revenu seulement si Hunch dit Income', nature_defaut(['cents' => 2000, 'categorie' => 'Income'], 'cheque') === 'revenu');
$rg = [['marchand_contient' => 'WALMART', 'categorie_hunch' => null, 'montant_min_cents' => null, 'montant_max_cents' => null, 'compte_id' => null, 'action' => 'categorie', 'categorie_id' => 1, 'nature' => null],
       ['marchand_contient' => '', 'categorie_hunch' => 'Dining', 'montant_min_cents' => null, 'montant_max_cents' => null, 'compte_id' => null, 'action' => 'categorie', 'categorie_id' => 2, 'nature' => null]];
ok('Classement : la règle de marchand passe avant la catégorie Hunch', classer('Walmart', -100, 1, 'depense', $rg, 'Dining')[1] === 1);
ok('Classement : repli sur la catégorie Hunch', classer('Uber Eats', -100, 1, 'depense', $rg, 'Dining')[1] === 2);
ok('Classement : rien sans correspondance', classer('Inconnu', -100, 1, 'depense', $rg, 'Autre')[1] === null);
// R-09 : un dépôt inconnu dans un compte chèques devient un revenu à classer; sur une carte, un remboursement classé par Hunch
$rg9 = [['marchand_contient' => '', 'categorie_hunch' => 'Shopping', 'montant_min_cents' => null, 'montant_max_cents' => null, 'compte_id' => null, 'action' => 'categorie', 'categorie_id' => 22, 'nature' => null]];
$x9 = ['cents' => 10000, 'categorie' => 'Shopping'];
$n9 = nature_defaut($x9, 'cheque'); $c9 = classer('Boutique X', 10000, 1, $n9, $rg9, repli_hunch_permis($x9, 'cheque') ? 'Shopping' : '');
ok('R-09 : +100 $ Shopping sur un compte chèques : revenu, à classer', $n9 === 'revenu' && $c9[1] === null);
$n9 = nature_defaut($x9, 'carte'); $c9 = classer('Boutique X', 10000, 2, $n9, $rg9, repli_hunch_permis($x9, 'carte') ? 'Shopping' : '');
ok('R-09 : la même sur une carte : remboursement classé Magasinage', $n9 === 'remboursement' && $c9[1] === 22);
ok('R-09 : un dépôt « Income » reste un revenu', nature_defaut(['cents' => 10000, 'categorie' => 'Income'], 'cheque') === 'revenu' && repli_hunch_permis(['cents' => 10000, 'categorie' => 'Income'], 'cheque'));

// R-03 : un versement vers un prêt suivi compte dans « Sorti »; un paiement de carte non; Sankey équilibré
q("INSERT INTO comptes (id, nom, type, hunch_id, inclus_disponible) VALUES (40, 'Prêt LN2', 'pret', 'P', 0)");
$ins = function (int $c, string $j, int $m, string $mar, string $nat) { q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, source, etat_classement, cree_le, modifie_le) VALUES (?, 'banque', ?, ?, ?, ?, 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [$c, $j, $m, $mar, $nat]); return (int)db()->lastInsertId(); };
$pa = $ins(1, '2026-06-12', -82780, 'Transfer /To LN 02', 'virement'); $pb = $ins(40, '2026-06-12', 82780, 'Automatic Payment', 'virement');
$ca = $ins(1, '2026-06-15', -5000, 'CREDIT CARD/LOC PAY.', 'paiement_carte'); $cb = $ins(2, '2026-06-15', 5000, 'PAYMENT THANK YOU', 'paiement_carte');
$rv = $ins(1, '2026-06-01', 200000, 'PAYROLL ACME', 'revenu');
apparier_mouvements(null, aujourdhui());
$tj = totaux_mois('2026-06');
ok('R-03 : versement au prêt LN2 compté en « Remboursement de prêts »', ($tj['sorties'][LIBELLE_PRETS] ?? 0) === 82780 && $tj['total_sorties'] === 82780);
ok('R-03 : paiement de carte jamais en sortie', count($tj['sorties']) === 1);
$skj = sankey($tj['entrees'], $tj['sorties'], reglage('sankey_noeuds_max'));
ok('R-03 : Sankey, entrées = sorties au cent', $skj['total_entrees'] === $skj['total_sorties']);
$tdj = tendances('2026-06-20', 2);
ok('R-03 : tendances cohérentes avec le Flux', in_array(['m' => '2026-06', 'cat' => LIBELLE_PRETS, 's' => '82780'], array_map(fn($r) => ['m' => $r['m'], 'cat' => $r['cat'], 's' => (string)$r['s']], $tdj['depenses']), true));
q('DELETE FROM transactions WHERE id IN (?, ?, ?, ?, ?)', [$pa, $pb, $ca, $cb, $rv]);
q('DELETE FROM comptes WHERE id = 40');

// R-14 : une catégorie sortie du groupe « enveloppe » n'est plus une enveloppe; elle revient avec son budget
$noms = fn(array $l) => array_column($l, 'nom');
$budEss = budget_de(2, periode_mois(aujourdhui()));
q("UPDATE categories SET groupe = 'variable' WHERE id = 2");
ok('R-14 : Essence passée en « variable » : plus dans les enveloppes ni dans l\'Accueil', !in_array('Essence', $noms(enveloppes_liste()), true) && !in_array('Essence', $noms(accueil(aujourdhui())['enveloppes']), true));
q("UPDATE categories SET groupe = 'enveloppe' WHERE id = 2");
ok('R-14 : remise en enveloppe, elle revient avec son budget', in_array('Essence', $noms(enveloppes_liste()), true) && budget_de(2, periode_mois(aujourdhui())) === $budEss && $budEss > 0);

// R-32 : comptant retiré contre comptant saisi (un retrait au guichet, un virement Interac qui n'en est pas un)
$insC = fn(string $j, int $m, string $mar, string $src, string $mode, string $nat) => q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, marchand_brut, nature, source, etat_classement, cree_le, modifie_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
    [$src === 'manuelle' ? null : 1, $mode, $j, $m, $mar, $mar, $nat, $src]);
$insC('2026-05-03', -32000, 'ABM Withdrawal', 'csv', 'banque', 'virement');
$insC('2026-05-04', -50000, 'Withdrawal Free Interac E-Transfer', 'csv', 'banque', 'virement');
$insC('2026-05-05', -18500, 'Dépanneur', 'manuelle', 'comptant', 'depense');
$cm = comptant_mois('2026-05');
$sqlRet = -(int)$x("SELECT SUM(montant_cents) FROM transactions WHERE date_tx BETWEEN '2026-05-01' AND '2026-05-31' AND source <> 'manuelle' AND montant_cents < 0 AND UPPER(marchand) LIKE 'ABM WITHDRAWAL%'");
ok('R-32 : retirés = somme SQL des retraits du mois, saisis, sans explication', $cm['retire'] === 32000 && $cm['retire'] === $sqlRet && $cm['saisi'] === 18500 && $cm['sans_explication'] === 13500);
q("DELETE FROM transactions WHERE date_tx BETWEEN '2026-05-03' AND '2026-05-05'");

// R-33 : sous-total hors régimes enregistrés, total inchangé
q("INSERT INTO comptes (id, nom, type, inclus_disponible, suivi) VALUES (41, 'REER essai', 'placement', 0, 1)");
$vn0 = valeur_nette();
q("INSERT INTO soldes (compte_id, rapporte_le, date_solde, solde_cents, attendu_cents, ecart_cents, concilie, depart) VALUES (41, UTC_TIMESTAMP(), '2026-12-01', 1000000, 1000000, 0, 1, 0)");
$vn = valeur_nette();
ok('R-33 : le total compte le placement, le sous-total l\'enlève', $vn['nette'] === $vn0['nette'] + 1000000 && $vn['hors_placements'] === $vn['nette'] - $vn['par_type']['placement'] && $vn['hors_placements'] === $vn0['hors_placements']);
q('DELETE FROM soldes WHERE compte_id = 41'); q('DELETE FROM comptes WHERE id = 41');

// R-17 : la ligne de cron efface une session de 8 jours et garde une session de 2 jours (même commande, dossier d'essai)
$ligneCron = (string)current(array_filter(file(__DIR__ . '/../deploy/cron/picsou'), fn($l) => str_contains($l, 'sessions-picsou') && !str_starts_with($l, '#')));
$dossierS = sys_get_temp_dir() . '/picsou-essai-sessions-' . getmypid(); @mkdir($dossierS, 0700);
touch("$dossierS/sess_vieille", time() - 8 * 86400); touch("$dossierS/sess_active", time() - 2 * 86400); // technique : âge des fichiers d'essai
preg_match('/(find \S+ .*-delete)/', $ligneCron, $cmd);
exec(str_replace('/var/lib/php/sessions-picsou', escapeshellarg($dossierS), $cmd[1] ?? 'false'), $o, $code);
ok('R-17 : session de 8 jours effacée, session de 2 jours gardée', $code === 0 && !is_file("$dossierS/sess_vieille") && is_file("$dossierS/sess_active"));
array_map('unlink', glob("$dossierS/*")); rmdir($dossierS);
// R-18 : le fichier logrotate est valide
exec('logrotate -d ' . escapeshellarg(__DIR__ . '/../deploy/logrotate/picsou') . ' 2>&1', $o2, $code2);
ok('R-18 : logrotate -d sans erreur', $code2 === 0 && !preg_grep('/^error/i', $o2));

// R-12 : copies chiffrées : inactif quand la clé ou la destination est vide; sinon, chiffré si age est installé
$dS = sys_get_temp_dir() . '/picsou-essai-sauv-' . getmypid(); @mkdir("$dS/src", 0700, true); @mkdir("$dS/dest", 0700);
file_put_contents("$dS/src/picsou-1.sql.gz", gzencode('-- essai')); @mkdir("$dS/src/hebdo", 0700); copy("$dS/src/picsou-1.sql.gz", "$dS/src/hebdo/picsou-2026-12-13.sql.gz");
$sauv = function (string $cle, string $dest) use ($dS): array {
    file_put_contents("$dS/env", "SAUVEGARDE_CLE_AGE=$cle\nSAUVEGARDE_DESTINATION=$dest\n");
    exec('PICSOU_ENV=' . escapeshellarg("$dS/env") . ' SAUVEGARDE_SRC=' . escapeshellarg("$dS/src") . ' SAUVEGARDE_ETAT=' . escapeshellarg("$dS/etat.json") . ' bash ' . escapeshellarg(__DIR__ . '/../bin/sauvegardes.sh') . ' 2>&1', $o, $c);
    return [$c, json_decode((string)@file_get_contents("$dS/etat.json"), true) ?: []];
};
[$c12, $e12] = $sauv('', '');
ok('R-12 : clé et destination vides : inactif, rien ne sort', $c12 === 0 && str_starts_with($e12['chiffrement hors du serveur'] ?? '', 'inactif') && !glob("$dS/dest/*"));
[$c12, $e12] = $sauv('age1' . str_repeat('q', 58), "$dS/dest");
$attendu = trim((string)shell_exec('command -v age')) === '' ? 'en attente' : 'ok';
ok('R-12 : clé et destination remplies : ' . $attendu, $c12 === 0 && str_starts_with($e12['chiffrement hors du serveur'] ?? '', $attendu));
exec('rm -rf ' . escapeshellarg($dS));

// R-40 : purge des imports refusés et des alertes (essai : annonce sans effacer)
q("INSERT INTO imports_refuses (le, empreinte, raison) VALUES (UTC_TIMESTAMP() - INTERVAL 400 DAY, ?, 'vieux'), (UTC_TIMESTAMP(), ?, 'récent')", [str_repeat('a', 64), str_repeat('b', 64)]);
q("INSERT INTO alertes_envoyees (cle, le, ok, detail) VALUES ('vieille', UTC_TIMESTAMP() - INTERVAL 400 DAY, 1, ''), ('recente', UTC_TIMESTAMP(), 1, '')");
$nJ = (int)$x('SELECT COUNT(*) FROM journal_modifs');
$sortieQ = shell_exec('PICSOU_ENV=' . escapeshellarg(__DIR__ . '/essai.env') . ' php ' . escapeshellarg(__DIR__ . '/../bin/quotidien.php') . ' --essai 2>&1');
ok('R-40 : --essai annonce ce qui serait effacé, sans rien effacer', str_contains((string)$sortieQ, 'serait effacé : 1 import(s) refusé(s)') && str_contains((string)$sortieQ, 'serait effacé : 1 alerte(s)')
    && (int)$x("SELECT COUNT(*) FROM imports_refuses WHERE raison = 'vieux'") === 1);
shell_exec('PICSOU_ENV=' . escapeshellarg(__DIR__ . '/essai.env') . ' php ' . escapeshellarg(__DIR__ . '/../bin/quotidien.php') . ' 2>&1');
ok('R-40 : sans --essai : les vieilles lignes partent, les récentes et le journal restent', (int)$x("SELECT COUNT(*) FROM imports_refuses WHERE raison = 'vieux'") === 0
    && (int)$x("SELECT COUNT(*) FROM imports_refuses WHERE raison = 'récent'") === 1 && (int)$x("SELECT COUNT(*) FROM alertes_envoyees WHERE cle = 'recente'") === 1 && (int)$x('SELECT COUNT(*) FROM journal_modifs') >= $nJ);

// R-30 : les lectures groupées donnent exactement les mêmes résultats que les fonctions une à une
$cpts = comptes(true); $grp = soldes_calcules($cpts);
ok('R-30 : soldes calculés groupés = solde_calcule() compte par compte', array_map(fn($c) => solde_calcule($c), $cpts) == $grp);
$jE = aujourdhui();
$egal = true;
foreach (enveloppes_liste() as $env) {
    $id = (int)$env['id']; $cible = $env['periode'] === 'annee' ? periode_annee($jE) : periode_mois($jE);
    $p0 = premiere_periode($id, $env['periode'] === 'annee') ?? $cible; if ($p0 > $cible) $p0 = $cible;
    $ancienne = [];
    for ($xp = $p0; $xp <= $cible; $xp = periode_suivante($xp)) { [$pa, $pb] = periode_bornes($xp); $ancienne[] = ['periode' => $xp, 'budget' => budget_de($id, $xp), 'ajustements' => ajustements_de($id, $xp), 'depense' => depense_de($id, $pa, $pb)]; }
    $nouv = etats_enveloppes($jE)[array_search($id, array_column(enveloppes_liste(), 'id'))];
    $egal = $egal && chaine_enveloppe($ancienne, (bool)$env['report']) == $nouv['chaine'];
}
ok('R-30 : chaînes d\'enveloppes en mémoire = calcul requête par requête', $egal);
$nQ = fn() => (int)q("SHOW SESSION STATUS LIKE 'Questions'")->fetch()['Value'];
$q0 = $nQ(); etats_enveloppes($jE); $q1 = $nQ();
q("INSERT INTO budget (categorie_id, periode, montant_cents) VALUES (1, '2025-01', 100)"); $q2 = $nQ(); etats_enveloppes($jE); $q3 = $nQ();
ok('R-30 : etats_enveloppes() à nombre de requêtes constant, quel que soit le nombre de mois', $q1 - $q0 === $q3 - $q2 && $q1 - $q0 <= 5);
q("DELETE FROM budget WHERE categorie_id = 1 AND periode = '2025-01'");
$q4 = $nQ(); accueil($jE); $q5 = $nQ();
ok('R-30 : accueil() sous 40 requêtes', $q5 - $q4 - 1 < 40);

// R-37 : composant champ(), ordre des attributs gardé
require_once __DIR__ . '/../src/vues.php';
require_once __DIR__ . '/../src/vues_admin.php';
ok('R-37 : champ() simple', champ('Nom', 'nom', 'x"y', ['maxlength' => '80', 'required' => true]) === '<label>Nom <input name="nom" maxlength="80" required value="x&quot;y"></label>');
ok('R-37 : champ() type avant name, sans value', champ('Au', 'au', '', ['type' => 'date', 'name' => true, 'required' => true, 'value' => false]) === '<label>Au <input type="date" name="au" required></label>');

// R-22 : pagination par curseur : on atteint la plus vieille transaction, sans doublon ni trou
$tous = array_column(transactions_liste([], 100000), 'id');
$vus = []; $curseur = null; $pages = 0;
do {
    $pg = transactions_page($curseur ? ['avant' => $curseur] : [], 3);
    foreach ($pg['lignes'] as $t) $vus[] = $t['id'];
    $curseur = $pg['suite']; $pages++;
} while ($curseur && $pages < 1000);
ok('R-22 : toutes les pages mises bout à bout = la liste complète (ordre, aucun doublon, aucun trou)', $vus === $tous && count($tous) > 3 && $pages > 1);

// R-45 : abonnements regroupés par marchand; le total égale la somme SQL de la catégorie
q("INSERT INTO categories (id, nom, groupe) VALUES (9, 'Abonnements', 'fixe')");
foreach (['2026-09-03', '2026-10-03', '2026-11-03', '2026-12-03'] as $jA) q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES (2, 'banque', ?, -1799, 'Netflix', 'depense', 9, 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [$jA]);
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES (2, 'banque', '2026-11-20', -999, 'Spotify', 'depense', 9, 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$ab = abonnements(aujourdhui());
$sqlAb = -(int)$x("SELECT SUM(montant_cents) FROM lignes_comptees WHERE categorie_id = 9 AND jour >= ?", [jour_plus(periode_bornes(periode_mois(aujourdhui()))[0], -365)]);
ok('R-45 : total des abonnements = somme SQL de la catégorie, regroupé par marchand, fréquence devinée', $ab['total'] === $sqlAb && $ab['total'] === 4 * 1799 + 999 && count($ab['lignes']) === 2 && ($ab['lignes']['NETFLIX']['frequence'] ?? '') === 'mois');
q("DELETE FROM transactions WHERE categorie_id = 9"); q('DELETE FROM categories WHERE id = 9');

// R-05 : une petite entrée ne ferme pas la période du disponible (récurrences isolées le temps du test)
$jR = aujourdhui();
$actifsAvant = q('SELECT id FROM recurrences WHERE actif = 1')->fetchAll(PDO::FETCH_COLUMN);
q('UPDATE recurrences SET actif = 0');
q("INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents, source) VALUES ('Petite entrée', 'ZZPETITE', 'entree', 'annee', ?, 20000, 'manuelle'),
   ('Grosse entrée', 'ZZGROSSE', 'entree', 'annee', ?, 200000, 'manuelle'), ('Sortie essai', 'ZZSORTIE', 'sortie', 'annee', ?, 50000, 'manuelle')",
   [jour_plus($jR, 2), jour_plus($jR, 5), jour_plus($jR, 3)]);
$pe = prochaine_entree($jR);
ok('R-05 : la prochaine entrée est celle de 2 000 $', ($pe['prevu'] ?? 0) === 200000);
ok('R-05 : la sortie de 500 $ du 3e jour est retranchée', accueil($jR)['sorties'] === 50000);
avec_reglage('entree_horizon_min_cents', '0', function () use ($jR) {
    ok('R-05 : réglage à 0, ancien comportement (petite entrée, sortie non retranchée)', (prochaine_entree($jR)['prevu'] ?? 0) === 20000 && accueil($jR)['sorties'] === 0);
});
// R-06 : une sortie en retard reste dans le disponible pendant retard_garde_jours
q("INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents, source) VALUES ('Facture en retard', 'ZZRETARD', 'sortie', 'annee', ?, 10000, 'manuelle')", [jour_plus($jR, -6)]);
$acR = accueil($jR);
$ev = array_values(array_filter($acR['evenements'], fn($e) => $e['libelle'] === 'Facture en retard'));
ok('R-06 : facture en retard de 6 jours toujours retranchée, statut en_retard', $acR['sorties'] === 60000 && ($ev[0]['statut'] ?? '') === 'en_retard');
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, source, etat_classement, cree_le, modifie_le) VALUES (1, 'banque', ?, -10000, 'ZZRETARD', 'depense', 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [jour_plus($jR, -5)]);
$idR = (int)db()->lastInsertId();
ok('R-06 : payée, elle n\'est plus retranchée', accueil($jR)['sorties'] === 50000);
q('DELETE FROM transactions WHERE id = ?', [$idR]);
q("DELETE FROM recurrences WHERE motif LIKE 'ZZ%'");
if ($actifsAvant) q('UPDATE recurrences SET actif = 1 WHERE id IN (' . implode(',', array_map('intval', $actifsAvant)) . ')');

// R-08 : saisie de 45 $ il y a 10 jours, ligne de banque de 52 $ le même jour, import reçu depuis : saisie orpheline
$jO = aujourdhui(); $dO = jour_plus($jO, -10);
q("INSERT INTO transactions (compte_id, mode, date_tx, date_achat, montant_cents, marchand, nature, categorie_id, source, etat_classement, cle_client, cree_le, modifie_le)
   VALUES (2, 'carte', ?, ?, -4500, 'Dépanneur essai', 'depense', 3, 'manuelle', 'classee', 'd0d0d0d0-0b0a-4098-8765-43210fedcba0', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [$dO, $dO]);
$orphId = (int)db()->lastInsertId();
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le)
   VALUES (2, 'banque', ?, -5200, 'DEPANNEUR ESSAI', 'depense', 3, 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [$dO]);
$banqueO = (int)db()->lastInsertId();
q("INSERT INTO imports (empreinte_fichier, source, recu_le, debut, fin, lues) VALUES (?, 'csv', ?, ?, ?, 0)", [str_repeat('e', 64), jour_plus($jO, -1) . ' 12:00:00', $dO, $jO]);
q("INSERT INTO soldes (compte_id, rapporte_le, date_solde, solde_cents, attendu_cents, ecart_cents, concilie, depart, import_id) VALUES (2, UTC_TIMESTAMP(), ?, 0, 0, 0, 1, 0, ?)", [$jO, (int)db()->lastInsertId()]);
ok('R-08 : la saisie de 45 $ est orpheline', in_array($orphId, array_map(fn($t) => (int)$t['id'], saisies_orphelines($jO)), true) && accueil($jO)['orphelines_n'] >= 1);
ok('R-08 : la ligne de 52 $ est proposée', in_array($banqueO, array_map(fn($t) => (int)$t['id'], candidats_orpheline(q('SELECT * FROM transactions WHERE id = ?', [$orphId])->fetch())), true));
ok('R-08 : avant, l\'enveloppe compte les deux (97 $)', depense_de(3, $dO, $dO) === 9700);

// Écrans en action
require __DIR__ . '/ecrans.php';
