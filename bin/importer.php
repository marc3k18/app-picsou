<?php
declare(strict_types=1);
// Imports a sync file (Hunch or converted CSV). Runs as the picsou user, never as root.
// Usage: php bin/importer.php <file.json>     or     php bin/importer.php --annuler <id>
// Output: a JSON report. Exit code 0 if imported or already imported, 2 if refused, 1 on any other error.
if (PHP_SAPI !== 'cli') exit;
if (function_exists('posix_getuid') && posix_getuid() === 0) { fwrite(STDERR, "Refusé : lance-moi sous l'usager picsou (runuser -u picsou -- php bin/importer.php ...).\n"); exit(1); }
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';
require __DIR__ . '/../src/import.php';
restore_exception_handler();
$a = $argv[1] ?? '';
try {
    if ($a === '--annuler') { echo json_encode(annuler_import((int)($argv[2] ?? 0)), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n"; exit(0); }
    $chemin = realpath($a);
    $dossier = realpath(APP_ROOT . '/storage/imports');
    if ($chemin === false || $dossier === false || !str_starts_with($chemin, $dossier . '/')) { fwrite(STDERR, "Le fichier doit être dans storage/imports.\n"); exit(2); }
    $r = importer($chemin, aujourdhui());
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit(0);
} catch (ImportRefuse $e) {
    echo json_encode(['refuse' => $e->getMessage()], JSON_UNESCAPED_UNICODE), "\n";
    exit(2);
} catch (Throwable $e) {
    error_log('Picsou import : ' . $e::class . ' : ' . $e->getMessage());
    echo json_encode(['erreur' => $e->getMessage()], JSON_UNESCAPED_UNICODE), "\n";
    exit(1);
}
