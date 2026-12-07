<?php
declare(strict_types=1);
// Reclasse les lignes de banque importées avec les règles actuelles (nature et catégorie). Les saisies manuelles ne sont jamais touchées.
// Usage : runuser -u picsou -- php bin/reclasser.php [--essai]   (--essai : affiche sans écrire)
if (PHP_SAPI !== 'cli') exit;
if (function_exists('posix_getuid') && posix_getuid() === 0) { fwrite(STDERR, "Lance-moi sous l'usager picsou.\n"); exit(1); }
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';
require __DIR__ . '/../src/import.php';
restore_exception_handler();
$essai = in_array('--essai', $argv, true);
$types = array_column(q('SELECT id, type FROM comptes')->fetchAll(), 'type', 'id');
$regles = q('SELECT * FROM regles WHERE actif = 1 ORDER BY priorite, id')->fetchAll();
$n = 0; $par = [];
// Une décision de Marc sur un mouvement sans contrepartie (R-04) n'est jamais refaite par les règles.
$rows = q("SELECT * FROM transactions WHERE source <> 'manuelle' AND etat_vie <> 'ignoree' AND ventilee = 0 AND mouvement_confirme = 0")->fetchAll();
$f = function () use ($rows, $types, $regles, $essai, &$n, &$par) {
    foreach ($rows as $t) {
        $x = ['cents' => (int)$t['montant_cents'], 'categorie' => (string)$t['categorie_hunch']];
        $nature = nature_defaut($x, $types[$t['compte_id']] ?? 'autre');
        $repli = repli_hunch_permis($x, $types[$t['compte_id']] ?? 'autre') ? (string)$t['categorie_hunch'] : '';
        [$nature, $cat, $dem] = classer((string)$t['marchand'], (int)$t['montant_cents'], (int)$t['compte_id'], $nature, $regles, $repli);
        $cat = $dem ? null : $cat;
        $etat = in_array($nature, ['virement', 'paiement_carte'], true) || $cat !== null ? 'classee' : 'a_classer';
        // Mouvement resté seul, déjà dans « Mouvements à confirmer » : il y reste (R-04).
        if ($etat === 'classee' && $nature === $t['nature'] && in_array($nature, ['virement', 'paiement_carte'], true) && $t['lien_virement_id'] === null && $t['etat_classement'] === 'a_classer') $etat = 'a_classer';
        if ($nature === $t['nature'] && (string)$cat === (string)$t['categorie_id'] && $etat === $t['etat_classement']) continue;
        $n++; $par[$t['nature'] . ' > ' . $nature]= ($par[$t['nature'] . ' > ' . $nature] ?? 0) + 1;
        if ($essai) continue;
        q('UPDATE transactions SET nature = ?, categorie_id = ?, etat_classement = ?, modifie_le = ? WHERE id = ?', [$nature, $cat, $etat, maintenant_utc(), $t['id']]);
    }
    if (!$essai) journaliser('reclassement', 'lignes importées', null, ['lignes' => $n, 'natures' => $par]);
};
$essai ? $f() : transaction($f);
echo json_encode(['essai' => $essai, 'modifiees' => $n, 'natures' => $par], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
