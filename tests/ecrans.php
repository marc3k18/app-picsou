<?php
declare(strict_types=1);
// Tests des écrans en action, sur la base d'essai (après tests/integration.php). Une requête simulée par processus.
$dir = sys_get_temp_dir() . '/picsou-sessions-essai';
@mkdir($dir, 0700);
$sid = bin2hex(random_bytes(16)); $cs = bin2hex(random_bytes(32)); $t = time();
file_put_contents("$dir/sess_$sid", "uid|i:1;sv|i:1;depuis|i:$t;auth_le|i:$t;vu|i:$t;csrf|s:64:\"$cs\";");
$req = function (string $m, string $chemin, array|string $corps = '', string $type = 'form') use ($sid, $cs): array {
    if (is_array($corps)) { $corps['_csrf'] ??= $cs; $corps = $type === 'json' ? json_encode($corps) : http_build_query($corps); }
    $cmd = ['php', __DIR__ . '/requete.php', $m, $chemin, $sid, $corps, $type];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p);
    preg_match('/@@CODE (\d+)/', $out, $c); preg_match('/@@Location: (\S+)/i', $out, $l);
    return ['code' => (int)($c[1] ?? 0), 'corps' => $out, 'vers' => $l[1] ?? '', 'err' => $err];
};
$nb = fn(string $sql, array $a = []) => (int)q($sql, $a)->fetchColumn();
$r = $req('GET', '/');
ok('écran Accueil rendu (base d\'essai)', $r['code'] === 200 && str_contains($r['corps'], 'Disponible aujourd'));
$cle = '0f0e0d0c-0b0a-4098-8765-43210fedcba9';
$avant = $nb('SELECT COUNT(*) FROM transactions');
$r = $req('POST', '/api/saisie', ['cle_client' => $cle, 'montant' => '12,50', 'categorie' => '1', 'mode' => 'carte'], 'json');
ok('saisie enregistrée', $r['code'] === 200 && $nb('SELECT COUNT(*) FROM transactions') === $avant + 1 && $nb('SELECT montant_cents FROM transactions WHERE cle_client = ?', [$cle]) === -1250);
$r = $req('POST', '/api/saisie', ['cle_client' => $cle, 'montant' => '12,50', 'categorie' => '1', 'mode' => 'carte'], 'json');
ok('double toucher : une seule dépense', $r['code'] === 200 && str_contains($r['corps'], '"deja":true') && $nb('SELECT COUNT(*) FROM transactions') === $avant + 1);
// R-46 : export et annulation d'un import demandent une connexion récente
$sid5 = bin2hex(random_bytes(16)); $t5 = time(); $vieux = $t5 - 6 * 60; // technique : 6 minutes
file_put_contents("$dir/sess_$sid5", "uid|i:1;sv|i:1;depuis|i:$t5;auth_le|i:$vieux;vu|i:$t5;csrf|s:64:\"$cs\";");
$r46 = function (string $chemin, array $corps) use ($sid5, $cs): string {
    $corps['_csrf'] = $cs;
    $p = proc_open(['php', __DIR__ . '/requete.php', 'POST', $chemin, $sid5, http_build_query($corps), 'form'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
    $o = stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
    return $o;
};
$impOk = $nb("SELECT COUNT(*) FROM imports WHERE statut = 'ok'");
$o = $r46('/export', []);
ok('R-46 : export après 6 minutes : redirigé (reconfirmer), aucun CSV', str_contains($o, '@@CODE 303') && !str_contains($o, 'Date banque'));
$o = $r46('/admin/import/annuler', ['id' => (string)$nb("SELECT MAX(id) FROM imports WHERE statut = 'ok'")]);
ok('R-46 : annuler un import après 6 minutes : redirigé, rien d\'annulé', str_contains($o, '@@CODE 303') && $nb("SELECT COUNT(*) FROM imports WHERE statut = 'ok'") === $impOk);
file_put_contents("$dir/sess_$sid5", "uid|i:1;sv|i:1;depuis|i:$t5;auth_le|i:$t5;vu|i:$t5;csrf|s:64:\"$cs\";");
ok('R-46 : témoin : avec une connexion récente, la même session exporte', str_contains($r46('/export', []), 'Date banque'));

// R-41 : deux envois parallèles avec la même clé : deux réponses « ok », une seule transaction
$cleP = 'eeeeeeee-0b0a-4098-8765-43210fedcba9';
$corpsP = json_encode(['cle_client' => $cleP, 'montant' => '7,25', 'categorie' => '1', 'mode' => 'comptant', '_csrf' => $cs]);
$procs = [];
for ($i = 0; $i < 2; $i++) $procs[] = proc_open(['php', __DIR__ . '/requete.php', 'POST', '/api/saisie', $sid, $corpsP, 'json'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp[$i]);
$sorties = [];
foreach ($procs as $i => $p) { $sorties[] = stream_get_contents($pp[$i][1]); stream_get_contents($pp[$i][2]); proc_close($p); }
ok('R-41 : envois simultanés : deux réponses ok, une seule transaction', count(array_filter($sorties, fn($o) => str_contains($o, '"ok":true'))) === 2 && $nb('SELECT COUNT(*) FROM transactions WHERE cle_client = ?', [$cleP]) === 1);
q('DELETE FROM transactions WHERE cle_client = ?', [$cleP]);
$r = $req('POST', '/api/saisie', ['cle_client' => 'aaaaaaaa-0b0a-4098-8765-43210fedcba9', 'montant' => '5', 'categorie' => '1'], 'json');
ok('saisie sans carte ni comptant : refusée', $r['code'] === 422 && $nb('SELECT COUNT(*) FROM transactions') === $avant + 1);
$r = $req('POST', '/api/saisie', ['cle_client' => 'bbbbbbbb-0b0a-4098-8765-43210fedcba9', 'montant' => '5', 'mode' => 'carte', '_csrf' => 'faux'], 'json');
ok('saisie sans bon jeton CSRF : 403', $r['code'] === 403);
$r = $req('POST', '/transfert', ['de' => '1', 'vers' => '2', 'montant' => '20']);
ok('transfert : deux jambes, somme nulle', $nb("SELECT COUNT(*) FROM mouvements_enveloppe WHERE type = 'transfert'") === 2 && $nb("SELECT SUM(montant_cents) FROM mouvements_enveloppe WHERE type = 'transfert'") === 0);
$paye = $nb("SELECT id FROM transactions WHERE hunch_id = 'a1'");
$r = $req('POST', '/remplir', ['revenu' => (string)$paye, 'budget' => [1 => '300', 2 => '100', 3 => '250']]);
ok('Remplir une deuxième fois le même revenu : refusé', $nb('SELECT COUNT(*) FROM remplissages WHERE transaction_id = ?', [$paye]) === 1);
// R-16 : un 2e revenu dans le même mois : « Ajuster », et rien ne change si les champs restent tels quels
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, categorie_id, source, etat_classement, cree_le, modifie_le) VALUES (1, 'banque', '2026-12-10', 50000, 'DEUXIEME PAYE', 'revenu', 4, 'csv', 'classee', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$paye2 = (int)db()->lastInsertId();
$r = $req('GET', "/remplir?revenu=$paye2");
ok('R-16 : 2e passage du mois : « Ajuster le budget », revenus du mois, plus de « Non assigné »', $r['code'] === 200 && stripos($r['corps'], 'Ajuster le budget de décembre') !== false && str_contains($r['corps'], 'Revenus reçus ce mois-ci') && !str_contains($r['corps'], 'Non assigné'));
q("INSERT INTO budget (categorie_id, periode, montant_cents) VALUES (1, '2026-12', 30000), (2, '2026-12', 10000), (3, '2026-12', 25000) ON DUPLICATE KEY UPDATE montant_cents = VALUES(montant_cents)"); // 1er passage du mois déjà fait
$jb = $nb("SELECT COUNT(*) FROM journal_modifs WHERE quoi = 'budget'");
$r = $req('POST', '/remplir', ['revenu' => (string)$paye2, 'budget' => [1 => '300', 2 => '100', 3 => '250']]);
ok('R-16 : champs inchangés : aucune ligne de budget au journal', $nb("SELECT COUNT(*) FROM journal_modifs WHERE quoi = 'budget'") === $jb && $nb('SELECT COUNT(*) FROM remplissages WHERE transaction_id = ?', [$paye2]) === 1);
$r = $req('POST', '/admin/reglage', ['cle' => 'zone_serree_cents', 'etape' => 'apercu', 'valeur' => '300']);
ok('réglage : effet montré avant', $r['code'] === 200 && str_contains($r['corps'], 'devient') && str_contains($r['corps'], 'Zone serrée') && $nb("SELECT valeur FROM reglages WHERE cle = 'zone_serree_cents'") === 20000);
$r = $req('POST', '/admin/reglage', ['cle' => 'zone_serree_cents', 'etape' => 'appliquer', 'valeur' => '300']);
ok('réglage appliqué et journalisé', $nb("SELECT valeur FROM reglages WHERE cle = 'zone_serree_cents'") === 30000 && $nb("SELECT COUNT(*) FROM journal_modifs WHERE quoi = 'réglage' AND objet = 'zone_serree_cents'") === 1);
$r = $req('POST', '/admin/reglage', ['cle' => 'seuil_trop_vite_points', 'etape' => 'appliquer', 'valeur' => '500']);
ok('réglage hors bornes refusé', $nb("SELECT valeur FROM reglages WHERE cle = 'seuil_trop_vite_points'") === 25);
$tx = $nb("SELECT id FROM transactions WHERE hunch_id = 'a2'");
$r = $req('POST', "/transaction/$tx", ['action' => 'ventiler', 'parts' => [['categorie' => '1', 'montant' => '10'], ['categorie' => '2', 'montant' => '10']]]);
ok('ventilation dont la somme ne concorde pas : refusée', $nb('SELECT ventilee FROM transactions WHERE id = ?', [$tx]) === 0);
$r = $req('GET', '/deconnexion');
ok('aucune modification par GET (déconnexion)', $r['code'] === 404);
$r = $req('POST', '/transactions', ['q' => 'WALMART']);
ok('recherche par POST', $r['code'] === 200 && str_contains($r['corps'], 'WALMART'));
// R-07 : Débit fait baisser le disponible (compte chèques du réglage), Crédit et Comptant non
putenv('PICSOU_AUJOURDHUI=' . aujourdhui());
$inclus = fn() => accueil(aujourdhui())['solde_inclus'];
$s0 = $inclus();
$r = $req('POST', '/api/saisie', ['cle_client' => 'c0c0c0c0-0b0a-4098-8765-43210fedcba1', 'montant' => '50', 'categorie' => '1', 'mode' => 'debit'], 'json');
ok('R-07 : saisie « Débit » de 50 $ : le disponible baisse de 50 $, compte du réglage', $r['code'] === 200 && $inclus() === $s0 - 5000
    && $nb("SELECT compte_id FROM transactions WHERE cle_client = 'c0c0c0c0-0b0a-4098-8765-43210fedcba1'") === reglage('saisie_compte_debit'));
$r = $req('POST', '/api/saisie', ['cle_client' => 'c0c0c0c0-0b0a-4098-8765-43210fedcba2', 'montant' => '50', 'categorie' => '1', 'mode' => 'credit'], 'json');
ok('R-07 : saisie « Crédit » : disponible inchangé, compte de la carte', $r['code'] === 200 && $inclus() === $s0 - 5000
    && $nb("SELECT compte_id FROM transactions WHERE cle_client = 'c0c0c0c0-0b0a-4098-8765-43210fedcba2'") === reglage('saisie_compte_credit')
    && q("SELECT mode FROM transactions WHERE cle_client = 'c0c0c0c0-0b0a-4098-8765-43210fedcba2'")->fetchColumn() === 'carte');
$r = $req('POST', '/api/saisie', ['cle_client' => 'c0c0c0c0-0b0a-4098-8765-43210fedcba3', 'montant' => '50', 'categorie' => '1', 'mode' => 'comptant'], 'json');
ok('R-07 : saisie « Comptant » : disponible inchangé, aucun compte', $r['code'] === 200 && $inclus() === $s0 - 5000
    && q("SELECT compte_id FROM transactions WHERE cle_client = 'c0c0c0c0-0b0a-4098-8765-43210fedcba3'")->fetchColumn() === null);
$r = $req('POST', '/admin/reglage', ['cle' => 'saisie_compte_debit', 'etape' => 'appliquer', 'valeur' => '9999']);
ok('R-07 : compte inexistant refusé dans le réglage', $nb("SELECT valeur FROM reglages WHERE cle = 'saisie_compte_debit'") === 1);
q("DELETE FROM transactions WHERE cle_client LIKE 'c0c0c0c0-%'");
putenv('PICSOU_AUJOURDHUI');

// R-10 : À classer par marchand; l'Accueil ne compte que le mois courant
q("INSERT INTO transactions (compte_id, mode, date_tx, montant_cents, marchand, nature, source, etat_classement, cree_le, modifie_le) VALUES
   (2, 'banque', '2026-12-09', -3000, 'Station Essai', 'depense', 'csv', 'a_classer', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
   (2, 'banque', '2026-12-10', -4000, 'STATION ESSAI', 'depense', 'csv', 'a_classer', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
   (2, 'banque', '2026-10-10', -2500, 'Station Essai', 'depense', 'csv', 'a_classer', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
$acc10 = accueil(aujourdhui());
$nMois = $nb("SELECT COUNT(*) FROM transactions WHERE etat_vie = 'active' AND etat_classement = 'a_classer' AND nature IN ('depense','remboursement') AND etat_banque <> 'disparue' AND COALESCE(date_achat, date_tx) >= '2026-12-01'");
ok('R-10 : Accueil : seulement les lignes du mois, les plus anciennes à part', $acc10['non_classe_n'] === $nMois && $acc10['non_classe_vieux'] >= 1);
$r = $req('GET', '/a-classer');
ok('R-10 : une carte par marchand (« Classer les 3 lignes »)', $r['code'] === 200 && str_contains($r['corps'], 'Classer les 3 lignes') && substr_count($r['corps'], 'name="motif" value="STATION ESSAI"') === 1);
$regles0 = $nb('SELECT COUNT(*) FROM regles');
$r = $req('POST', '/a-classer/marchand', ['motif' => 'STATION ESSAI', 'categorie' => '2', 'regle' => '1']);
ok('R-10 : classer le marchand : toutes ses lignes en une action, une seule règle', $nb("SELECT COUNT(*) FROM transactions WHERE marchand IN ('Station Essai','STATION ESSAI') AND etat_classement = 'classee' AND categorie_id = 2") === 3
    && $nb('SELECT COUNT(*) FROM regles') === $regles0 + 1);

// R-23 : navigation regroupée; anciennes adresses en 303; « À faire » sur l'Accueil
$r = $req('GET', '/flux?mois=2026-06');
ok('R-23 : /flux répond 303 (vers /mois?vue=flux&mois=2026-06)', $r['code'] === 303);
foreach (['/mois', '/mois?vue=entrees', '/mois?vue=a-venir', '/mois?vue=tendances', '/avoir', '/admin/donnees'] as $u) {
    $r = $req('GET', $u);
    ok("R-23 : $u répond 200", $r['code'] === 200);
}
$r = $req('GET', '/');
ok('R-23 : barre Aujourd\'hui, Enveloppes, Mois, Avoir; liste « À faire »', str_contains($r['corps'], 'href="/mois"') && str_contains($r['corps'], 'href="/avoir"') && str_contains($r['corps'], 'À faire</h2>') && !str_contains($r['corps'], 'href="/plus"'));
ok('0.12.0 : en-tête et onglets en haut, avant le contenu', (bool)preg_match('~<header class="haut">.*</header><nav class="barre"[^>]*>.*?</nav><main~s', $r['corps']));
preg_match('~<details class="menu-compte".*?</details>~s', $r['corps'], $mc);
ok('0.12.0 : menu du compte : Transactions, Réglages, Journal, avec icônes, et Déconnexion', isset($mc[0]) && preg_match_all('~<a href="(/transactions|/admin|/journal)"~', $mc[0]) === 3 && substr_count($mc[0], '<svg class="icone"') === 4 && str_contains($mc[0], 'action="/deconnexion"'));
ok('0.12.0 : icônes devant les titres', str_contains($r['corps'], '<h2 class="t-ic">'));
$r = $req('GET', '/plus');
ok('0.12.0 : /plus ramène à l\'accueil', $r['code'] === 303);

// R-26 : la couleur d'une catégorie suit dans Tendances, les enveloppes et le Flux
q("UPDATE categories SET couleur = '#123456' WHERE id = 1");
$r = $req('GET', '/api/tendances');
$tj = json_decode(substr($r['corps'], 0, (int)strpos($r['corps'], "\n@@CODE")), true);
$serieEp = array_values(array_filter($tj['series'] ?? [], fn($x) => $x['nom'] === 'Épicerie'));
ok('R-26 : /api/tendances donne la couleur choisie', ($serieEp[0]['couleur'] ?? '') === '#123456');
ok('R-26 : pastille sur la carte d\'enveloppe', str_contains($req('GET', '/enveloppes')['corps'], 'data-couleur="#123456"'));

// R-27 : moins de 20 réglages sur la page normale, tous modifiables par le lien avancé
$r = $req('GET', '/admin/reglages'); $r2 = $req('GET', '/admin/reglages?avance=1');
$nNormal = substr_count($r['corps'], '<div class="reglage">'); $nAvance = substr_count($r2['corps'], '<div class="reglage">');
ok('R-27 : page normale sous 20 réglages, lien « Réglages avancés »', $nNormal < 20 && $nNormal > 0 && str_contains($r['corps'], '/admin/reglages?avance=1'));
ok('R-27 : normal + avancé = tous les réglages', $nNormal + $nAvance === $nb('SELECT COUNT(*) FROM reglages'));

// R-28 : liste des comptes; page d'un compte : solde en haut, propriétés repliées; champs selon le type
$r = $req('GET', '/admin/comptes');
ok('R-28 : la page Comptes est une liste de liens', $r['code'] === 200 && str_contains($r['corps'], 'href="/admin/compte/1"') && !str_contains($r['corps'], 'name="solde"'));
$r = $req('GET', '/admin/compte/1');
ok('R-28 : compte chèques : solde vu en haut, pas de champs Dette ni Régime', $r['code'] === 200 && str_contains($r['corps'], 'id="solde"') && str_contains($r['corps'], 'name="solde"')
    && strpos($r['corps'], 'name="solde"') < strpos($r['corps'], 'Propriétés du compte') && !str_contains($r['corps'], 'name="taux"') && !str_contains($r['corps'], 'name="regime"'));
ok('R-28 : carte de crédit : champs Dette présents', str_contains($req('GET', '/admin/compte/2')['corps'], 'name="taux"'));
ok('R-28 : l\'Accueil mène au champ de solde du bon compte', !preg_match('#Solde à vérifier#', $req('GET', '/')['corps']) || preg_match('#href="/admin/compte/\d+\#solde"#', $req('GET', '/')['corps']) === 1);

// R-29 : règle par catégorie Hunch créée à l'écran; résumé « Hunch : ... »
q("UPDATE transactions SET categorie_hunch = 'Shopping' WHERE hunch_id = 'v3'");
$req('POST', '/admin/regle', ['id' => '0', 'nom' => 'Hunch Shopping', 'motif' => '', 'categorie_hunch' => 'Shopping', 'action' => 'categorie', 'categorie' => '5', 'priorite' => '950', 'actif' => '1']);
ok('R-29 : règle par catégorie Hunch enregistrée', $nb("SELECT COUNT(*) FROM regles WHERE categorie_hunch = 'Shopping' AND marchand_contient = '' AND categorie_id = 5") === 1);
$r = $req('GET', '/admin/regles');
ok('R-29 : champ « Catégorie donnée par Hunch » et résumé « Hunch : Shopping »', str_contains($r['corps'], 'name="categorie_hunch"') && str_contains($r['corps'], 'Hunch : Shopping'));
$nR29 = $nb('SELECT COUNT(*) FROM regles');
$req('POST', '/admin/regle', ['id' => '0', 'nom' => 'Vide', 'motif' => '', 'categorie_hunch' => '', 'action' => 'categorie', 'categorie' => '5', 'priorite' => '950', 'actif' => '1']);
ok('R-29 : une règle sans texte ni catégorie Hunch est refusée', $nb('SELECT COUNT(*) FROM regles') === $nR29);

// R-21 : annuler un import et ignorer une transaction : aperçu d'abord, rien ne change sans « appliquer »
$impR = $nb("SELECT MAX(id) FROM imports WHERE statut = 'ok'");
$r = $req('POST', '/admin/import/annuler', ['id' => (string)$impR]);
ok('R-21 : annuler un import : page de confirmation, aucun import changé', $r['code'] === 200 && str_contains($r['corps'], 'Confirmer') && str_contains($r['corps'], 'Garder') && $nb('SELECT statut = \'ok\' FROM imports WHERE id = ?', [$impR]) === 1);
$txR = $nb("SELECT MIN(id) FROM transactions WHERE etat_vie = 'active' AND source <> 'manuelle'");
$r = $req('POST', "/transaction/$txR", ['action' => 'ignorer']);
ok('R-21 : ignorer : page de confirmation, la transaction reste active', $r['code'] === 200 && str_contains($r['corps'], 'Ignorer cette transaction ?') && q('SELECT etat_vie FROM transactions WHERE id = ?', [$txR])->fetchColumn() === 'active');
$req('POST', "/transaction/$txR", ['action' => 'ignorer', 'etape' => 'appliquer']);
ok('R-21 : ignorer confirmé', q('SELECT etat_vie FROM transactions WHERE id = ?', [$txR])->fetchColumn() === 'ignoree');
q("UPDATE transactions SET etat_vie = 'active' WHERE id = ?", [$txR]);

// R-11 (écran) : depuis À venir, un toucher mène au bon formulaire; bandeau tant qu'il reste des récurrences détectées
q("INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents, source) VALUES ('Détectée essai', 'ZZDETECT', 'sortie', 'mois', '2026-12-05', 1000, 'detectee')");
$idR11 = (int)db()->lastInsertId();
$r = $req('GET', '/mois?vue=a-venir&mois=2026-12');
ok('R-11 : lien vers /admin/recurrences#r<id> et bandeau « à vérifier »', str_contains($r['corps'], 'href="/admin/recurrences#r' . $idR11 . '"') && str_contains($r['corps'], 'récurrence(s) à vérifier'));
ok('R-11 : le formulaire porte id="r<id>"', str_contains($req('GET', '/admin/recurrences')['corps'], 'id="r' . $idR11 . '"'));
q('DELETE FROM recurrences WHERE id = ?', [$idR11]);

// R-38 : un revenu sans mode est accepté; message selon le type
$r = $req('POST', '/api/saisie', ['cle_client' => 'f1f1f1f1-0b0a-4098-8765-43210fedcba1', 'montant' => '25', 'nature' => 'revenu'], 'json');
ok('R-38 : revenu saisi sans mode de paiement : accepté', $r['code'] === 200 && $nb("SELECT COUNT(*) FROM transactions WHERE cle_client = 'f1f1f1f1-0b0a-4098-8765-43210fedcba1' AND nature = 'revenu' AND montant_cents = 2500") === 1);
ok('R-38 : message « Revenu enregistré »', str_contains((string)file_get_contents("$dir/sess_$sid"), 'Revenu enregistré.'));
q("DELETE FROM transactions WHERE cle_client = 'f1f1f1f1-0b0a-4098-8765-43210fedcba1'");

// R-39 : deux couleurs de barre du navigateur en mode auto
$r = $req('GET', '/journal');
ok('R-39 : theme-color clair et sombre selon le cellulaire', str_contains($r['corps'], 'media="(prefers-color-scheme: light)"') && str_contains($r['corps'], 'media="(prefers-color-scheme: dark)" content="#021728"'));

// R-48 : objectif sur le compte d'épargne, affiché dans Valeur nette
$cE = q('SELECT * FROM comptes WHERE id = 3')->fetch();
$req('POST', '/admin/compte', ['id' => '3', 'nom' => $cE['nom'], 'type' => 'epargne', 'suivi' => '1', 'cible' => '10000', 'cible_date' => '2027-12-01']);
$r = $req('GET', '/avoir');
ok('R-48 : objectif enregistré et affiché avec le montant par mois', $nb('SELECT cible_cents FROM comptes WHERE id = 3') === 1000000 && str_contains($r['corps'], 'Objectif ' . $cE['nom']) && str_contains($r['corps'], 'par mois'));
$req('POST', '/admin/compte', ['id' => '1', 'nom' => 'Chèque', 'type' => 'cheque', 'suivi' => '1', 'inclus' => '1', 'cible' => '500']);
ok('R-48 : pas d\'objectif sur un compte chèques', q('SELECT cible_cents FROM comptes WHERE id = 1')->fetchColumn() === null);

// R-19 : une erreur de base dans Administration est écrite au journal PHP, l'écran garde un message simple
q('RENAME TABLE recurrences TO recurrences_cachee'); // panne de base simulée, sur la base d'essai seulement
$r = $req('POST', '/admin/recurrence', ['id' => '0', 'nom' => 'Erreur essai', 'motif' => 'ZZERR', 'frequence' => 'mois', 'date_ref' => '2026-12-01', 'montant' => '10']);
q('RENAME TABLE recurrences_cachee TO recurrences');
ok('R-19 : erreur de base notée au journal PHP, jamais à l\'écran', str_contains($r['err'], 'Picsou admin : PDOException') && !str_contains($r['corps'], 'SQLSTATE') && $nb("SELECT COUNT(*) FROM recurrences WHERE motif = 'ZZERR'") === 0);

// R-20 : règle et récurrence vers un compte ou une catégorie qui n'existe pas : refusées avec un message clair; bornes
$nR = $nb('SELECT COUNT(*) FROM regles'); $nRec = $nb('SELECT COUNT(*) FROM recurrences');
$req('POST', '/admin/regle', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'action' => 'categorie', 'categorie' => '1', 'compte' => '9999', 'priorite' => '10', 'actif' => '1']);
$req('POST', '/admin/regle', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'action' => 'categorie', 'categorie' => '9999', 'priorite' => '10', 'actif' => '1']);
$req('POST', '/admin/recurrence', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'frequence' => 'mois', 'date_ref' => '2026-12-01', 'montant' => '10', 'compte' => '9999', 'actif' => '1']);
$req('POST', '/admin/recurrence', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'frequence' => 'mois', 'date_ref' => '2026-12-01', 'montant' => '10', 'fenetre' => '45', 'actif' => '1']);
$req('POST', '/admin/recurrence', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'frequence' => 'mois', 'date_ref' => '2026-12-01', 'montant' => '10', 'tolerance' => '900', 'actif' => '1']);
ok('R-20 : compte 9999, catégorie 9999, fenêtre 45, tolérance 900 : tout refusé', $nb('SELECT COUNT(*) FROM regles') === $nR && $nb('SELECT COUNT(*) FROM recurrences') === $nRec);
$r = $req('POST', '/admin/recurrence', ['id' => '0', 'nom' => 'Essai', 'motif' => 'ZZ', 'frequence' => 'mois', 'date_ref' => '2026-12-01', 'montant' => '10', 'compte' => '9999', 'actif' => '1']);
ok('R-20 : message clair (« Compte inconnu »)', str_contains((string)file_get_contents("$dir/sess_$sid"), 'Compte inconnu'));
$lance = false; try { q("INSERT INTO regles (nom, marchand_contient, action, categorie_id, priorite) VALUES ('x', 'x', 'categorie', 9999, 1)"); } catch (PDOException) { $lance = true; }
ok('R-20 : la base refuse aussi une catégorie inexistante (clé étrangère)', $lance);

// R-15 : la page Budget ne liste que les enveloppes
$r = $req('GET', '/admin/budget');
ok('R-15 : Budget : un champ par enveloppe, rien d\'autre', $r['code'] === 200 && substr_count($r['corps'], 'name="budget[') === count(enveloppes_liste()) && !str_contains($r['corps'], 'name="budget[5]"'));
$avantB = $nb('SELECT COUNT(*) FROM budget');
$req('POST', '/admin/budget', ['mois' => '2026-12', 'budget' => [5 => '999']]);
ok('R-15 : un budget envoyé pour une catégorie hors enveloppe est ignoré', $nb('SELECT COUNT(*) FROM budget') === $avantB);

// R-08 : « Jumeler à » depuis la page Saisie
putenv('PICSOU_AUJOURDHUI=' . aujourdhui());
$r = $req('GET', '/saisie');
ok('R-08 : section « Saisies sans ligne de banque » affichée', $r['code'] === 200 && str_contains($r['corps'], 'Saisies sans ligne de banque') && str_contains($r['corps'], "/saisie/orpheline/$orphId"));
$r = $req('POST', "/saisie/orpheline/$orphId", ['action' => 'jumeler', 'importee' => (string)$banqueO]);
ok('R-08 : après « Jumeler à », l\'enveloppe compte 52 $ et non 97 $', depense_de(3, $dO, $dO) === 5200 && !in_array($orphId, array_map(fn($t) => (int)$t['id'], saisies_orphelines(aujourdhui())), true));
putenv('PICSOU_AUJOURDHUI');

// R-04 : « Mouvements à confirmer » : le virement seul devient une dépense et compte dans le mois
$mvId = $nb("SELECT id FROM transactions WHERE hunch_id = 'a8'");
$r = $req('GET', '/a-classer');
ok('R-04 : section Mouvements à confirmer affichée', $r['code'] === 200 && str_contains($r['corps'], 'Mouvements à confirmer') && str_contains($r['corps'], "/mouvement/$mvId"));
$sortiesAvant = totaux_mois('2026-12')['total_sorties'];
$r = $req('POST', "/mouvement/$mvId", ['choix' => 'depense', 'categorie' => '5']);
ok('R-04 : « C\'est une dépense » : nature, catégorie, décision gardée', $nb('SELECT mouvement_confirme FROM transactions WHERE id = ?', [$mvId]) === 1
    && q('SELECT nature FROM transactions WHERE id = ?', [$mvId])->fetchColumn() === 'depense' && totaux_mois('2026-12')['total_sorties'] === $sortiesAvant + 7000);
$r = $req('POST', "/mouvement/$mvId", ['choix' => 'nimporte']);
ok('R-04 : mouvement déjà tranché : plus proposé', $r['code'] === 404);
foreach (glob("$dir/sess_*") as $f) unlink($f);

// Connexion par mot de passe de secours : nom d'utilisateur exigé (session neuve, non connectée)
q('UPDATE usager SET mdp_hash = ? WHERE id = 1', [password_hash('un-mot-de-passe-essai', PASSWORD_ARGON2ID)]);
$connexion = function (string $nom) use ($dir): string {
    $sid2 = bin2hex(random_bytes(16)); $cs2 = bin2hex(random_bytes(32));
    file_put_contents("$dir/sess_$sid2", "csrf|s:64:\"$cs2\";");
    $p = proc_open(['php', __DIR__ . '/requete.php', 'POST', '/connexion', $sid2, http_build_query(['nom' => $nom, 'mdp' => 'un-mot-de-passe-essai', '_csrf' => $cs2]), 'form'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
    $out = stream_get_contents($pp[1]); $er = stream_get_contents($pp[2]); proc_close($p);
    if (getenv('PICSOU_DEBUG')) fwrite(STDERR, substr($out, -400) . $er);
    return (string)q("SELECT ok FROM tentatives WHERE methode = 'mdp' ORDER BY id DESC LIMIT 1")->fetchColumn(); // le résultat de la tentative, noté par l'app
};
ok('connexion : bon nom (casse ignorée) et bon mot de passe', $connexion('ESSAI') === '1');
ok('connexion : mauvais nom refusé même avec le bon mot de passe', $connexion('Autre') === '0');
ok('R-42 : la tentative ratée garde son adresse', q("SELECT detail FROM tentatives WHERE methode = 'mdp' ORDER BY id DESC LIMIT 1")->fetchColumn() === '127.0.0.1');
$sid4 = bin2hex(random_bytes(16)); $t4 = time();
file_put_contents("$dir/sess_$sid4", "uid|i:1;sv|i:1;depuis|i:$t4;auth_le|i:$t4;vu|i:$t4;csrf|s:64:\"$cs\";");
$p4 = proc_open(['php', __DIR__ . '/requete.php', 'GET', '/admin/securite', $sid4], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp4);
$o4 = stream_get_contents($pp4[1]); stream_get_contents($pp4[2]); proc_close($p4);
ok('R-42 : l\'adresse est affichée dans Administration, Sécurité', str_contains($o4, 'mot de passe · refusée · 127.0.0.1'));

// R-01 : les échecs de clé d'accès ne bloquent jamais la connexion; le délai du mot de passe est plafonné (base d'essai seulement).
$anonyme = function (string $chemin, array $corps, string $type) use ($dir): array {
    $sid3 = bin2hex(random_bytes(16)); $cs3 = bin2hex(random_bytes(32));
    file_put_contents("$dir/sess_$sid3", "csrf|s:64:\"$cs3\";");
    $corps['_csrf'] = $cs3;
    $c = $type === 'json' ? json_encode($corps) : http_build_query($corps);
    $p = proc_open(['php', __DIR__ . '/requete.php', 'POST', $chemin, $sid3, $c, $type], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
    $out = stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
    preg_match('/@@CODE (\d+)/', $out, $m);
    return ['code' => (int)($m[1] ?? 0), 'corps' => $out];
};
q('DELETE FROM tentatives');
for ($i = 0; $i < 30; $i++) $anonyme('/cle/verifier', ['id' => 'faux'], 'json');
$o = $anonyme('/cle/options', [], 'json');
ok('R-01 (a) : 30 clés invalides, /cle/options répond 200 avec un défi', $nb("SELECT COUNT(*) FROM tentatives WHERE methode = 'cle' AND ok = 0") === 30 && $o['code'] === 200 && str_contains($o['corps'], '"challenge"') && delai_connexion() === 0);
q('DELETE FROM tentatives');
for ($i = 0; $i < 6; $i++) $connexion('Mauvais');
$o = $anonyme('/cle/options', [], 'json');
ok('R-01 (b) : 6 mauvais mots de passe, mot de passe en délai mais clé d\'accès toujours offerte', delai_connexion() > 0 && $o['code'] === 200 && str_contains($o['corps'], '"challenge"'));
q('DELETE FROM tentatives');
for ($i = 0; $i < 40; $i++) q("INSERT INTO tentatives (le, methode, ok, detail) VALUES (UTC_TIMESTAMP(), 'mdp', 0, '')");
ok('R-01 (c) : 40 mauvais mots de passe, délai plafonné par delai_max_s', delai_connexion() > 0 && delai_connexion() <= reglage('delai_max_s'));
q('DELETE FROM tentatives');
foreach (glob("$dir/sess_*") as $f) unlink($f);
