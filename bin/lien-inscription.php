<?php
declare(strict_types=1);
// Creates a single-use registration link (passkeys and backup password). The only way to register a first passkey.
// Usage (as root): runuser -u picsou -- php /var/www/picsou/bin/lien-inscription.php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
restore_exception_handler();
$jeton = b64u_enc(random_bytes(32));
$h = reglage('inscription_validite_h');
q('INSERT INTO jetons_inscription (hash, expire_le, cree_le) VALUES (?, UTC_TIMESTAMP() + INTERVAL ? HOUR, UTC_TIMESTAMP())', [hash('sha256', $jeton), $h]);
journaliser('sécurité', 'lien d\'inscription créé');
echo origine_attendue() . '/inscription/' . $jeton . "\n";
echo "Valide $h heures, une seule fois. Ne le partage pas.\n";
