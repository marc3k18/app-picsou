<?php
declare(strict_types=1);
// Apparie les virements et paiements déjà importés (R-04), puis met les mouvements restés seuls dans « Mouvements à confirmer ».
// Usage : runuser -u picsou -- php bin/apparier.php [--essai]   (--essai : compte sans écrire)
if (PHP_SAPI !== 'cli') exit;
if (function_exists('posix_getuid') && posix_getuid() === 0) { fwrite(STDERR, "Lance-moi sous l'usager picsou.\n"); exit(1); }
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';
require __DIR__ . '/../src/import.php';
restore_exception_handler();
$essai = in_array('--essai', $argv, true);
$compter = fn() => q("SELECT COUNT(*) n, COALESCE(SUM(montant_cents > 0), 0) entrants, COALESCE(SUM(CASE WHEN montant_cents > 0 THEN montant_cents END), 0) e,
                      COALESCE(SUM(CASE WHEN montant_cents < 0 THEN -montant_cents END), 0) s FROM transactions WHERE nature IN ('virement','paiement_carte')
                      AND etat_vie = 'active' AND etat_banque <> 'disparue' AND source <> 'manuelle' AND lien_virement_id IS NULL")->fetch();
$total = (int)q("SELECT COUNT(*) FROM transactions WHERE nature IN ('virement','paiement_carte') AND etat_vie = 'active' AND etat_banque <> 'disparue' AND source <> 'manuelle'")->fetchColumn();
$avant = $compter();
$r = $essai ? apparier_mouvements(null, aujourdhui(), false) : transaction(function () {
    $r = apparier_mouvements(null, aujourdhui());
    journaliser('appariement des virements', 'lignes importées', null, $r);
    return $r;
});
$apres = $essai ? null : $compter();
echo json_encode(['essai' => $essai, 'mouvements' => $total, 'sans_lien_avant' => (int)$avant['n'], 'paires' => $r['paires'], 'lignes_appariees' => 2 * $r['paires'],
    'a_confirmer' => $r['a_confirmer'], 'sans_lien_apres' => $apres === null ? $total - 2 * $r['paires'] : (int)$apres['n'],
    'sans_lien_apres_entrees' => $apres === null ? null : montant_format((int)$apres['e']), 'sans_lien_apres_sorties' => $apres === null ? null : montant_format((int)$apres['s'])],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
