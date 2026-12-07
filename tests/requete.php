<?php
// Simule une requête HTTP sur public/index.php (base d'essai), pour les tests des écrans. Lancé par tests/ecrans.php, un processus par requête.
// Arguments : METHODE CHEMIN SESSION [corps-json-ou-formulaire] [type]
[, $m, $chemin, $sid] = $argv;
$corps = $argv[4] ?? '';
$type = $argv[5] ?? 'form';
putenv('PICSOU_ENV=' . __DIR__ . '/essai.env');
ini_set('session.save_path', sys_get_temp_dir() . '/picsou-sessions-essai');
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');
$_SERVER += ['REQUEST_METHOD' => $m, 'REQUEST_URI' => $chemin, 'HTTP_HOST' => 'picsou.interne', 'REMOTE_ADDR' => '127.0.0.1'];
$_COOKIE['__Host-picsou'] = $sid;
session_id($sid);
if (str_contains($chemin, '?')) parse_str(parse_url($chemin, PHP_URL_QUERY), $_GET);
if ($m === 'POST') {
    if ($type === 'json') { $_SERVER['CONTENT_TYPE'] = 'application/json'; $_SERVER['HTTP_ACCEPT'] = 'application/json'; $GLOBALS['__corps'] = $corps; }
    else parse_str($corps, $_POST);
    $j = json_decode($corps, true);
    $_SERVER['HTTP_X_CSRF'] = $type === 'json' ? ($j['_csrf'] ?? '') : ($_POST['_csrf'] ?? '');
    if ($type !== 'json') unset($_SERVER['HTTP_X_CSRF']);
}
register_shutdown_function(function () { $c = http_response_code(); echo "\n@@CODE " . ($c === false ? 200 : $c) . "\n"; foreach (headers_list() as $h) if (stripos($h, 'location:') === 0) echo "@@$h\n"; });
require __DIR__ . '/../public/index.php';
