<?php
declare(strict_types=1);
// Picsou state for the sync (MCP tool picsou_etat): tracked accounts, last import, window to re-read, expected format.
// No transaction amount is returned: only what is needed to prepare the file.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
restore_exception_handler();
$dernier = q("SELECT id, recu_le, fin FROM imports WHERE statut = 'ok' ORDER BY id DESC LIMIT 1")->fetch() ?: null;
$auj = aujourdhui();
$debut = $dernier ? jour_plus($dernier['fin'], -reglage('synchro_chevauchement_jours')) : null;
$comptes = array_map(fn($c) => ['nom' => $c['nom'], 'institution' => $c['institution'], 'type' => $c['type'], 'derniers4' => $c['derniers4'], 'hunch_id' => $c['hunch_id'],
    'premier_import' => $c['ancre_date'] === null], q('SELECT * FROM comptes WHERE suivi = 1 AND archive = 0 ORDER BY ordre')->fetchAll());
echo json_encode([
    'aujourdhui' => $auj,
    'dernier_import' => $dernier,
    'relire_depuis' => $debut,
    'conseil' => $debut ? "Relire du $debut à $auj (chevauchement inclus)." : 'Premier import : relire l\'historique voulu (12 mois sur les comptes actifs, décision de Marc).',
    'comptes_suivis' => $comptes,
    'comptes_sans_identifiant' => array_values(array_map(fn($c) => $c['nom'], array_filter($comptes, fn($c) => !$c['hunch_id']))),
    'limites' => ['lignes' => reglage('import_max_lignes'), 'octets' => reglage('import_max_octets'), 'texte' => reglage('import_texte_max')],
    'format' => 'schema 1 : voir l\'en-tête de src/import.php. Montants en cents entiers signés, tels que Hunch les donne (amountCents), sans conversion. '
        . 'Une fenêtre par compte et par plage de dates, avec nombre_total (le totalCount de la recherche Hunch de cette fenêtre) : l\'importeur refuse si son propre compte diffère. Ne pas mettre spentCents comme somme : il exclut les virements.',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
