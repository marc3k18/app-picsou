<?php
// "No hard-coded values" check: looks for numbers written in src/ (except 0, 1 and 100).
// Explicit exceptions: a line marked "technical" (a calendar, format or protocol fact), src/webauthn.php (CBOR and DER formats),
// and protocol or format lines (HTTP codes, column lengths, date slicing).
// Numbers inside strings (SQL, environment defaults) are not numeric tokens: see the README.
$trouves = [];
foreach (glob(__DIR__ . '/../src/{,routes/}*.php', GLOB_BRACE) as $f) {
    if (basename($f) === 'webauthn.php') continue;
    $lignes = file($f);
    foreach (token_get_all(file_get_contents($f)) as $t) {
        if (!is_array($t) || !in_array($t[0], [T_LNUMBER, T_DNUMBER], true)) continue;
        $v = strtolower($t[1]);
        if (in_array($v, ['0', '1', '100'], true)) continue;
        $l = $lignes[$t[2] - 1];
        if (str_contains($l, 'technical')) continue;
        // Protocol and format: HTTP codes, database column lengths, YYYY-MM-DD date slicing.
        if (preg_match('/refuser\(|json_sortie\(|http_response_code\(|header\(|substr\(|maxlength=|str_repeat\(|random_bytes\(/', $l)) continue;
        $trouves[] = basename($f) . ':' . $t[2] . ' : ' . $v;
    }
}
if ($trouves) { echo implode("\n", $trouves), "\n"; exit(1); }
echo "no hard-coded numbers\n";
