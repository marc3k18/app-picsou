<?php
// Contrôle « aucune valeur codée en dur » : cherche les nombres écrits dans src/ (hors 0, 1 et 100).
// Exceptions explicites : une ligne marquée « technique » (fait du calendrier, d'un format ou d'un protocole), src/webauthn.php (format CBOR et DER),
// et les lignes de protocole ou de format (codes HTTP, longueurs de colonnes, découpage de dates).
// Les nombres dans les chaînes (SQL, valeurs par défaut d'environnement) ne sont pas des jetons numériques : voir le README.
$trouves = [];
foreach (glob(__DIR__ . '/../src/{,routes/}*.php', GLOB_BRACE) as $f) {
    if (basename($f) === 'webauthn.php') continue;
    $lignes = file($f);
    foreach (token_get_all(file_get_contents($f)) as $t) {
        if (!is_array($t) || !in_array($t[0], [T_LNUMBER, T_DNUMBER], true)) continue;
        $v = strtolower($t[1]);
        if (in_array($v, ['0', '1', '100'], true)) continue;
        $l = $lignes[$t[2] - 1];
        if (str_contains($l, 'technique')) continue;
        // Protocole et format : codes HTTP, longueurs des colonnes de la base, découpage de dates AAAA-MM-JJ.
        if (preg_match('/refuser\(|json_sortie\(|http_response_code\(|header\(|substr\(|maxlength=|str_repeat\(|random_bytes\(/', $l)) continue;
        $trouves[] = basename($f) . ':' . $t[2] . ' : ' . $v;
    }
}
if ($trouves) { echo implode("\n", $trouves), "\n"; exit(1); }
echo "aucun nombre codé en dur\n";
