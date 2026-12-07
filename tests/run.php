<?php
declare(strict_types=1);
// Tests de Picsou sans framework. Lancé par bin/verifier.sh. Usage : php tests/run.php (code 1 s'il y a un échec).
// Partie 1 : calculs purs. Partie 2 (si lancé en root) : base d'essai picsou_essai, recréée à chaque fois.
if (PHP_SAPI !== 'cli') exit;
date_default_timezone_set('America/Toronto');
require_once __DIR__ . '/../src/calculs.php';

$cas = 0; $echecs = 0;
function ok(string $nom, bool $v): void { global $cas, $echecs; $cas++; if (!$v) { $echecs++; echo "  ÉCHEC : $nom\n"; } }
function lance(callable $f): bool { try { $f(); } catch (Throwable) { return true; } return false; }

// Montants (remarque 25)
ok('12,50', montant_parse('12,50') === 1250);
ok('12.5', montant_parse('12.5') === 1250);
ok('1 234,56 insécable', montant_parse("1\u{00A0}234,56") === 123456);
ok('1 234,56 fine', montant_parse("1\u{202F}234,56 $") === 123456);
ok('19,99 sans flottant', montant_parse('19,99') === 1999);
ok('0,07', montant_parse('0,07') === 7);
ok('vide', montant_parse('  ') === null);
ok('3 décimales refusées', lance(fn() => montant_parse('12,505')));
ok('négatif refusé', lance(fn() => montant_parse('-5')));
ok('lettres refusées', lance(fn() => montant_parse('abc')));
ok('virgule et point refusés', lance(fn() => montant_parse('1,234.56')));
ok('signé : moins permis', montant_parse_signe('-4 285,85') === -428585 && montant_parse_signe('12,50') === 1250 && montant_parse_signe('') === null);
// Rendement d'une période (Dietz modifiée, cotisations étalées), vérifié sur un relevé réel
ok('Dietz : relevé réel', rendement_dietz(1171792, 130000, 0, 1341814) === 324);
ok('Dietz : sans cotisation = variation simple', rendement_dietz(100000, 0, 0, 110000) === 1000);
ok('Dietz : perte', rendement_dietz(354093, 35000, 0, 385151) === -106);
ok('Dietz : base nulle', rendement_dietz(0, 0, 0, 0) === null);
ok('Pourcentage : format', pct_format(927) === '9,27 %' && pct_format(-106) === 'moins 1,06 %');
ok('format', montant_format(123456) === "1\u{202F}234,56\u{202F}$");
ok('format négatif sans tiret long', montant_format(-500) === "-5,00\u{202F}$");
ok('format sans tiret long ni moyen', !preg_match('/[\x{2013}\x{2014}]/u', montant_format(-123456789, true)));

// Calendrier (remarques 26 et 29)
ok('jours restants 14 déc', jours_restants('2026-12-14', '2026-12') === 18);
ok('jours restants 31 déc', jours_restants('2026-12-31', '2026-12') === 1);
ok('jours restants 28 févr 2027', jours_restants('2027-02-28', '2027-02') === 1);
ok('février 2027 : 28 jours', periode_jours('2027-02') === 28);
ok('novembre : 30 jours', periode_jours('2026-11') === 30);
ok('14 mars 2027 (changement d\'heure)', jours_entre('2027-03-13', '2027-03-15') === 2);
ok('jours écoulés 15 sur 30', jours_ecoules('2026-11-15', '2026-11') === 15);
ok('période annuelle', periode_jours('2027') === 365 && jours_restants('2027-12-31', '2027') === 1);
ok('période précédente', periode_precedente('2027-01') === '2026-12' && periode_suivante('2026-12') === '2027-01');
ok('le 31 : pas de division par zéro', par_jour(1000, jours_restants('2026-12-31', '2026-12')) === 1000);
ok('par jour reste négatif', par_jour(-500, 5) === null);
ok('par jour enveloppe à 0', par_jour(0, 5) === null);
ok('par jour arrondi vers le bas', par_jour(1000, 3) === 333);
ok('par jour premier jour', par_jour(30000, jours_restants('2026-12-01', '2026-12')) === 967);

// États d'enveloppe : 10 et 25 points d'avance (réponse de Marc)
ok('mi-mois 60 % : attention', etat_enveloppe(6000, 10000, 15, 30, 10, 25) === 'attention');
ok('mi-mois 75 % : trop vite', etat_enveloppe(7500, 10000, 15, 30, 10, 25) === 'trop_vite');
ok('mi-mois 55 % : rythme', etat_enveloppe(5500, 10000, 15, 30, 10, 25) === 'rythme');
ok('dépassé', etat_enveloppe(10100, 10000, 15, 30, 10, 25) === 'depasse');
ok('jauge bornée', pct_depense(15000, 10000) === 100 && pct_depense(0, 0) === 0);

// Report à la volée (remarques 4 et 9) : Essence 100 $ + 12 $ reportés, 72 $ dépensés = 40 $ de reste
$c = chaine_enveloppe([
    ['periode' => '2026-11', 'budget' => 10000, 'ajustements' => 0, 'depense' => 8800],
    ['periode' => '2026-12', 'budget' => 10000, 'ajustements' => 0, 'depense' => 7200],
], true);
ok('report entrant 12 $', $c[1]['report'] === 1200);
ok('Essence recalculée : 40 $', $c[1]['reste'] === 4000 && $c[1]['disponible'] === 11200);
$c2 = chaine_enveloppe([
    ['periode' => '2026-12', 'budget' => 10000, 'ajustements' => 0, 'depense' => 8800 + 1500],
    ['periode' => '2027-01', 'budget' => 10000, 'ajustements' => 0, 'depense' => 0],
], true);
ok('transaction tardive de décembre : report de janvier cohérent', $c2[1]['report'] === -300 && $c2[1]['disponible'] === 9700);
$c3 = chaine_enveloppe([['periode' => '2026-12', 'budget' => 10000, 'ajustements' => 0, 'depense' => 0], ['periode' => '2027-01', 'budget' => 10000, 'ajustements' => 0, 'depense' => 0]], false);
ok('sans report', $c3[1]['report'] === 0);
ok('transfert : somme nulle', chaine_enveloppe([['periode' => 'x', 'budget' => 0, 'ajustements' => 2000, 'depense' => 0]], false)[0]['disponible']
    + chaine_enveloppe([['periode' => 'x', 'budget' => 0, 'ajustements' => -2000, 'depense' => 0]], false)[0]['disponible'] === 0);

// Projection au jour le jour (remarque 2 adaptée)
$pr = projeter(100000, [
    ['jour' => '2026-12-16', 'cents' => -402924, 'libelle' => 'Visa'],
    ['jour' => '2026-12-23', 'cents' => 345600, 'libelle' => 'Croix Bleue'],
    ['jour' => '2026-12-10', 'cents' => -5000, 'libelle' => 'Hydro en retard'],
], '2026-12-14', '2026-12-23');
ok('creux avant l\'entrée', $pr['min'] === 100000 - 5000 - 402924 && $pr['min_jour'] === '2026-12-16');
ok('facture en retard comptée aujourd\'hui', $pr['points'][0]['solde'] === 95000);
ok('entrée du jour de fin exclue', $pr['entrees'] === 0 && $pr['sorties'] === 407924);
$pr2 = projeter(5000, [['jour' => '2027-01-06', 'cents' => 300000, 'libelle' => 'en retard de 14 jours']], '2026-12-23', '2027-01-07');
ok('entrée attendue 14 jours en retard', $pr2['min'] === 5000 && count($pr2['points']) === 15);
ok('disponible', disponible_aujourdhui(223219, 147724, 0) === 75495);
ok('réserve enveloppes', reserve_enveloppes([['reste' => 3000, 'jours_restants' => 10], ['reste' => -500, 'jours_restants' => 10]], 4) === 1200);

// Récurrences (remarque 17)
ok('mensuelle du 31 en février', in_array('2027-02-28', occurrences('mois', '2026-10-31', '2027-02-01', '2027-02-28'), true));
ok('aux deux semaines', occurrences('deux_semaines', '2026-11-05', '2026-11-01', '2026-12-10') === ['2026-11-05', '2026-11-19', '2026-12-03']);
ok('aux trois mois', occurrences('trois_mois', '2026-01-15', '2026-01-01', '2026-12-31') === ['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15']);
ok('annuelle', occurrences('annee', '2025-03-01', '2026-01-01', '2027-12-31') === ['2026-03-01', '2027-03-01']);
ok('Hydro variable ne sonne pas', statut_occurrence('2026-11-10', 10000, ['jour' => '2026-11-11', 'cents' => 12500], '2026-11-20', 3, 35) === 'passee');
ok('fixe au-delà de 2 % sonne', statut_occurrence('2026-11-10', 10000, ['jour' => '2026-11-11', 'cents' => 10300], '2026-11-20', 3, 2) === 'montant_change');
ok('facture en retard de 4 jours sonne', statut_occurrence('2026-11-10', 10000, null, '2026-11-14', 3, 2) === 'en_retard');
ok('dans la fenêtre : à venir', statut_occurrence('2026-11-10', 10000, null, '2026-11-13', 3, 2) === 'a_venir');
ok('détection mensuelle', deviner_frequence(['2026-08-02', '2026-09-01', '2026-10-02', '2026-11-01'], 3, 3) === 'mois');
ok('détection irrégulière', deviner_frequence(['2026-08-02', '2026-08-09', '2026-10-02'], 3, 3) === null);

// Jumelage (remarques 7 et 8)
$p = ['fenetre' => 4, 'pourboire_cents' => 500, 'pourboire_pct' => 20];
$s = fn($id, $c, $j, $mode = 'carte', $cat = null, $cpt = null) => ['id' => $id, 'cents' => $c, 'jour' => $j, 'compte_id' => $cpt, 'mode' => $mode, 'categorie_id' => $cat, 'etat_banque' => 'comptee', 'categorie_regle' => null];
$i = fn($id, $c, $j, $cpt = 1, $regle = null, $etat = 'comptee') => ['id' => $id, 'cents' => $c, 'jour' => $j, 'compte_id' => $cpt, 'mode' => 'banque', 'categorie_id' => null, 'etat_banque' => $etat, 'categorie_regle' => $regle];
ok('(a) comptant jamais jumelé', jumelage_evaluer($s(1, -2000, '2026-11-10', 'comptant'), $i(9, -2000, '2026-11-10'), $p) === 'non');
ok('signe opposé jamais jumelé (c)', jumelage_evaluer($s(1, -2500, '2026-11-10'), $i(9, 2500, '2026-11-10'), $p) === 'non');
ok('en attente jamais jumelée', jumelage_evaluer($s(1, -2500, '2026-11-10'), $i(9, -2500, '2026-11-10', 1, null, 'en_attente'), $p) === 'non');
$d1 = jumelage_decider([$s(1, -4000, '2026-11-10')], [$i(8, -4000, '2026-11-10'), $i(9, -4000, '2026-11-11')], $p, [], true);
ok('(b) une saisie, deux importées : proposé, pas automatique', !$d1['auto'] && count($d1['propose']) === 2);
$d2 = jumelage_decider([$s(1, -4000, '2026-11-10', 'carte', 5)], [$i(8, -4000, '2026-11-11')], $p, [], true);
ok('un seul candidat exact : automatique', $d2['auto'] === [[1, 8]]);
$d3 = jumelage_decider([$s(1, -4000, '2026-11-10', 'carte', 5)], [$i(8, -4000, '2026-11-11', 1, 6)], $p, [], true);
ok('catégorie incompatible : proposé', !$d3['auto'] && $d3['propose'][0][2] === 'categorie');
$d4 = jumelage_decider([$s(1, -4000, '2026-11-10')], [$i(8, -4000, '2026-11-11')], $p, ['1:8' => true], true);
ok('refus mémorisé', !$d4['auto'] && !$d4['propose']);
ok('(d) 31 décembre compté le 2 janvier', jumelage_evaluer($s(1, -3000, '2026-12-31'), $i(9, -3000, '2027-01-02'), $p) === 'exact');
ok('pourboire proposé', jumelage_evaluer($s(1, -4000, '2026-11-10'), $i(9, -4400, '2026-11-11'), $p) === 'pourboire');
ok('pourboire trop grand', jumelage_evaluer($s(1, -1000, '2026-11-10'), $i(9, -1300, '2026-11-11'), $p) === 'non');
$d5 = jumelage_decider([$s(1, -4000, '2026-11-10')], [$i(8, -4400, '2026-11-11')], $p, [], true);
ok('pourboire jamais automatique', !$d5['auto'] && $d5['propose'][0][2] === 'pourboire');
$g = jumelage_groupes([$s(1, -4500, '2026-11-10'), $s(2, -1500, '2026-11-10'), $s(3, -700, '2026-11-10')], $i(9, -6000, '2026-11-11'), 4, 4);
ok('45 $ et 15 $ pour 60 $ : groupe proposé', $g === [[1, 2]]);

// Empreintes
ok('empreinte stable', empreinte_tx('A', '2026-11-10', -500, 'WALMART #1234', 0) === empreinte_tx('A', '2026-11-10', -500, 'walmart  ', 0));
ok('rang différent', empreinte_tx('A', '2026-11-10', -500, 'X', 0) !== empreinte_tx('A', '2026-11-10', -500, 'X', 1));

// Sankey (remarque 23)
$sk = sankey(['Croix Bleue' => 345600, 'Gouv' => 32255], ['Visa' => 402924, 'Épicerie' => 30000, 'Essence' => 10000], 8);
ok('mois déficitaire : puisé dans le coussin', isset($sk['entrees']['Puisé dans le coussin']));
ok('entrées = sorties au cent', $sk['total_entrees'] === $sk['total_sorties']);
$sk2 = sankey(['Paye' => 100000], ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5], 3);
ok('regroupement Autres et reste', isset($sk2['sorties']['Autres']) && isset($sk2['sorties']['Reste']) && $sk2['total_entrees'] === $sk2['total_sorties']);

// Rapprochement, dettes, CSV
ok('rapprochement à 0,00 $', rapprochement(212775, [-5000, 2500], 210275)['concilie']);
ok('ligne retirée : écart', !rapprochement(212775, [-5000], 210275)['concilie']);
ok('intérêts', interets_mois(100000, 1999) === 1666);
ok('remboursement impossible', mois_pour_rembourser(100000, 1999, 1000, 600) === null);
ok('remboursement', mois_pour_rembourser(100000, 0, 25000, 600) === 4);
ok('CSV formule neutralisée', csv_cellule('=HYPERLINK("x")') === '"\'=HYPERLINK(""x"")"');
ok('CSV normal', csv_cellule('Walmart') === '"Walmart"');

// R-04 : appariement des virements (montants opposés, comptes différents, fenêtre, candidat unique dans les deux sens)
$L = fn($id, $c, $j, $m) => ['id' => $id, 'compte_id' => $c, 'jour' => $j, 'cents' => $m];
ok('appariement : paire simple', apparier_virements([$L(1, 1, '2026-12-01', -50000), $L(2, 3, '2026-12-02', 50000)], 4) === [[1, 2]]);
ok('appariement : même compte refusé', apparier_virements([$L(1, 1, '2026-12-01', -50000), $L(2, 1, '2026-12-01', 50000)], 4) === []);
ok('appariement : même signe refusé', apparier_virements([$L(1, 1, '2026-12-01', -50000), $L(2, 3, '2026-12-01', -50000)], 4) === []);
ok('appariement : hors fenêtre refusé', apparier_virements([$L(1, 1, '2026-12-01', -50000), $L(2, 3, '2026-12-06', 50000)], 4) === []);
ok('appariement : deux candidats, rien d\'apparié', apparier_virements([$L(1, 1, '2026-12-01', -50000), $L(2, 3, '2026-12-02', 50000), $L(3, 2, '2026-12-02', 50000)], 4) === []);
$pp = apparier_virements([$L(1, 1, '2026-12-01', -100), $L(2, 2, '2026-12-01', 100), $L(3, 1, '2026-12-20', -100), $L(4, 2, '2026-12-21', 100), $L(5, 1, '2026-12-25', -999)], 4);
ok('appariement : deux paires distinctes, jamais une ligne deux fois', $pp === [[1, 2], [3, 4]] && count(array_unique(array_merge(...$pp))) === 4);
$pp = apparier_virements([$L(10, 4, '2026-01-23', -41390), $L(11, 4, '2026-01-23', -41390), $L(12, 7, '2026-01-23', 41390), $L(13, 7, '2026-01-23', 41390)], 4);
ok('appariement : deux versements identiques le même jour, appariés dans l\'ordre', $pp === [[10, 12], [11, 13]]);
ok('appariement : identiques mais en nombre différent, rien', apparier_virements([$L(10, 4, '2026-01-23', -41390), $L(11, 4, '2026-01-23', -41390), $L(12, 7, '2026-01-23', 41390)], 4) === []);

// R-48 : objectif d'épargne
ok('objectif : mois restants', mois_restants('2026-11-25', '2027-06-01') === 7 && mois_restants('2026-11-25', '2026-11-30') === 1 && mois_restants('2026-11-25', '2027-11-25') === 12);
ok('objectif : par mois arrondi au cent supérieur', epargne_par_mois(100000, 0, '2026-11-25', '2027-02-25') === 33334 && epargne_par_mois(100000, 100000, '2026-11-25', '2027-02-25') === 0);

// R-24 : système de design (jetons) dans app.css
$css = (string)file_get_contents(__DIR__ . '/../public/app.css');
preg_match_all('/font-size:\s*([^;}]+)/', $css, $fs);
ok('R-24 : toutes les tailles de texte sont des jetons --t-N', $fs[1] && !array_filter($fs[1], fn($v) => !preg_match('/^var\(--t-[1-6]\)$/', trim($v))));
preg_match_all('/border-radius:\s*([^;}]+)/', $css, $rs);
ok('R-24 : tous les rayons sont des jetons --r-N', !array_filter($rs[1], fn($v) => trim(preg_replace('/var\(--r-[1-3]\)|\b0\b/', '', $v)) !== ''));
ok('R-24 : .tableau défini une seule fois, couleurs en un seul bloc (plus celui de l\'identité R-43, à part)', substr_count($css, '.tableau {') === 1 && !str_contains($css, 'prefers-color-scheme') && substr_count($css, '--fond:') === (str_contains($css, 'R-43 :') ? 2 : 1));
foreach (['--encre', '--doux', '--or', '--sarcelle', '--orange', '--ligne', '--carte'] as $v) ok("R-24 : variable $v toujours définie (lue par app.js)", (bool)preg_match('/' . preg_quote($v, '/') . ':/', $css));

// R-47 : message sans réseau dans app.js
$js = (string)file_get_contents(__DIR__ . '/../public/app.js');
ok('R-47 : fetch sans réseau (TypeError) donne un message en français, formulaire gardé', str_contains($js, 'Pas de réseau. Ta saisie est gardée : réessaie dans un instant.') && str_contains($js, 'e instanceof TypeError'));

// R-43 : contrastes de l'identité « le registre » : 4,5 pour 1 au moins pour tout texte, en clair et en sombre
if (str_contains($css, 'R-43 :')) {
    $bloc = substr($css, strpos($css, 'R-43 :'));
    preg_match_all('/(--[a-z-]+):\s*light-dark\((#[0-9A-Fa-f]{6}),\s*(#[0-9A-Fa-f]{6})\)/', $bloc, $mm, PREG_SET_ORDER);
    $pal = []; foreach ($mm as [, $n, $c, $o]) $pal[$n] = [$c, $o];
    $lum = function (string $h): float { $f = fn($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        [$r, $g, $b] = array_map(fn($i) => $f(hexdec(substr($h, $i, 2)) / 255), [1, 3, 5]); return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b; };
    $ratio = function (string $a, string $b) use ($lum): float { [$x, $y] = [$lum($a), $lum($b)]; return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); };
    $paires = [['--encre', '--fond'], ['--encre', '--carte'], ['--doux', '--fond'], ['--doux', '--carte'], ['--sarcelle', '--carte'], ['--orange', '--carte'], ['--sarcelle', '--fond'],
        ['--orange', '--fond'], ['--principal-texte', '--principal'], ['--principal-doux', '--principal'], ['--or', '--principal'], ['--sort-texte', '--sort-fond'], ['--entre-texte', '--entre-fond'], ['--encre', '--report-fond']];
    $faibles = [];
    foreach ([0, 1] as $th) foreach ($paires as [$t, $f]) if (isset($pal[$t], $pal[$f]) && $ratio($pal[$t][$th], $pal[$f][$th]) < 4.5) $faibles[] = "$t sur $f (" . ($th ? 'sombre' : 'clair') . ')';
    ok('R-43 : contrastes de 4,5 pour 1 au moins' . ($faibles ? ' : ' . implode(', ', $faibles) : ''), !$faibles && count($pal) >= 12);
}

// Partie 2 : intégration sur une base d'essai (seulement en root, par verifier.sh)
if (posix_getuid() === 0 && getenv('PICSOU_ESSAI') === '1') {
    require __DIR__ . '/integration.php';
}

echo "$cas cas, $echecs échec(s)\n";
exit($echecs ? 1 : 0);
