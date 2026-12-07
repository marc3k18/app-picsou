<?php
declare(strict_types=1);
/*
 * Picsou : socle. Environnement, base, réglages, session, CSRF, en-têtes, Cloudflare Access.
 * Les secrets, la CSP, le domaine et l'audience d'Access viennent de /etc/picsou/picsou.env (jamais de l'écran).
 */
const APP_ROOT = '/var/www/picsou';
date_default_timezone_set('America/Toronto');
require_once __DIR__ . '/calculs.php';
require_once __DIR__ . '/changelog.php';

set_exception_handler(function (Throwable $ex): void {
    error_log('Picsou exception ' . $ex::class . ' : ' . $ex->getMessage() . ' (' . $ex->getFile() . ':' . $ex->getLine() . ")\n" . $ex->getTraceAsString());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, 'Erreur : ' . $ex->getMessage() . PHP_EOL); exit(1); }
    $msg = 'Oups, quelque chose a planté. Rien n\'a été enregistré à moitié : réessaie dans un instant.';
    if (!headers_sent()) { header_remove('Location'); http_response_code(500); entetes(); }
    if (veut_json()) { header('Content-Type: application/json'); echo json_encode(['erreur' => $msg], JSON_UNESCAPED_UNICODE); return; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fr-CA"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Oups</title><link rel="stylesheet" href="/app.css?v=' . e(APP_VERSION) . '"><main class="etroit"><section class="carte"><h1>Oups</h1><p>' . e($msg) . '</p><p><a class="bouton" href="/">Retour à l\'accueil</a></p></section></main>';
});

/* ---------------------------------------------------------------- Environnement et base */

function env(string $k, ?string $defaut = null): ?string
{
    static $e = null;
    if ($e === null) {
        $e = [];
        $f = getenv('PICSOU_ENV') ?: '/etc/picsou/picsou.env';
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue;
            [$a, $b] = explode('=', $l, 2); // technique
            $e[trim($a)] = trim($b);
        }
    }
    return $e[$k] ?? $defaut;
}

function db(?PDO $remplacer = null): PDO
{
    static $p = null;
    if ($remplacer) { $p = $remplacer; return $p; }
    if ($p === null) {
        $p = new PDO('mysql:host=' . env('DB_HOST') . ';dbname=' . env('DB_NAME') . ';charset=utf8mb4', env('DB_USER'), env('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $p->exec("SET time_zone = '+00:00'");
    }
    return $p;
}

function q(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

/** Horodatage technique en UTC. */
function maintenant_utc(): string { return gmdate('Y-m-d H:i:s'); }

/** Horodatage technique (UTC) vers l'heure de Marc, « AAAA-MM-JJ HH:MM ». */
function heure_locale(?string $utc): string
{
    if (!$utc) return '';
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i');
}

/** Aujourd'hui pour Marc (America/Toronto). Remplaçable dans les tests. */
function aujourdhui(?string $forcer = null): string
{
    static $f = null;
    if ($forcer !== null) $f = $forcer;
    // Tests des écrans (une requête simulée par processus, en ligne de commande seulement) : même « aujourd'hui » que le test.
    if ($f === null && PHP_SAPI === 'cli' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)getenv('PICSOU_AUJOURDHUI'))) $f = (string)getenv('PICSOU_AUJOURDHUI');
    return $f ?? date('Y-m-d');
}

function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function transaction(callable $f): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) return $f(); // déjà dans une transaction : la plus extérieure valide ou annule le tout
    $pdo->beginTransaction();
    try { $r = $f(); $pdo->commit(); return $r; }
    catch (Throwable $t) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $t; }
}

function journaliser(string $quoi, string $objet, mixed $avant = null, mixed $apres = null): void
{
    $j = fn($v) => $v === null ? null : (is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE));
    q('INSERT INTO journal_modifs (le, quoi, objet, avant, apres) VALUES (?, ?, ?, ?, ?)', [maintenant_utc(), $quoi, mb_substr($objet, 0, 120), $j($avant), $j($apres)]);
}

/* ---------------------------------------------------------------- Réglages (une seule fonction typée) */

/** Valeur typée d'un réglage. Une clé inconnue est une erreur de programmation : exception. */
function reglage(string $cle): int|string|bool
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q('SELECT cle, valeur, type FROM reglages')->fetchAll() as $r) $cache[$r['cle']] = $r;
    }
    if (!isset($cache[$cle])) throw new LogicException("Réglage inconnu : $cle");
    $r = $cache[$cle];
    $f = reglages_forces();
    if (array_key_exists($cle, $f)) $r['valeur'] = $f[$cle];
    return match ($r['type']) {
        'entier', 'montant', 'pourcent', 'jour_semaine' => (int)$r['valeur'],
        'bool' => $r['valeur'] === '1',
        default => (string)$r['valeur'],
    };
}

/** Valeurs forcées le temps d'un calcul (aperçu de l'effet d'un réglage). Rien n'est écrit en base. */
function &reglages_forces(): array { static $f = []; return $f; }

function avec_reglage(string $cle, string $valeur, callable $fn): mixed
{
    $f = &reglages_forces();
    $avait = array_key_exists($cle, $f); $ancien = $f[$cle] ?? null;
    $f[$cle] = $valeur;
    try { return $fn(); } finally { if ($avait) $f[$cle] = $ancien; else unset($f[$cle]); }
}

/* ---------------------------------------------------------------- Requête */

function veut_json(): bool
{
    return isset($_SERVER['HTTP_X_CSRF']) || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json');
}

function origine_attendue(): string { return (string)env('ORIGINE', 'https://picsou.kaifi.ca'); }

/** En-têtes de sécurité sur chaque réponse dynamique (la CSP vient du fichier d'environnement). */
function entetes(): void
{
    header('Content-Security-Policy: ' . env('CSP', "default-src 'none'"));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin'); // no-referrer fait envoyer « Origin: null » par Chrome sur les formulaires, refusés par la vérification d'origine
    header('X-Frame-Options: DENY');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
}

function refuser(int $code, string $msg): never
{
    http_response_code($code);
    entetes();
    if (veut_json()) { header('Content-Type: application/json'); echo json_encode(['erreur' => $msg], JSON_UNESCAPED_UNICODE); exit; }
    header('Content-Type: text/plain; charset=utf-8');
    echo $msg;
    exit;
}

/* ---------------------------------------------------------------- Cloudflare Access (seconde barrière) */

/**
 * Mode « cloudflare » : chaque requête doit porter un jeton Cf-Access-Jwt-Assertion valide (signature RS256, aud, iss, exp, courriel).
 * Mode « local » : seulement par le nom interne, depuis la machine elle-même (aucun nom public ne mène ici).
 * Tout autre cas : 403. Aucune règle de contournement.
 */
function verifier_acces(): void
{
    $mode = env('ACCES_MODE', 'ferme');
    $hote = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($mode === 'local') {
        if ($hote === env('HOTE_LOCAL', 'picsou.interne') && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1' && empty($_SERVER['HTTP_CF_CONNECTING_IP'])) return;
        refuser(403, 'Accès refusé.');
    }
    // Mode « ouvert » (décision de Marc du 25 novembre, sans Cloudflare Access) : le nom public et le nom interne sont acceptés;
    // la seule barrière est la connexion de Picsou (clé d'accès, mot de passe de secours, délai croissant).
    if ($mode === 'ouvert') {
        if (in_array($hote, [env('HOTE_PUBLIC', 'picsou.kaifi.ca'), env('HOTE_LOCAL', 'picsou.interne')], true)) return;
        refuser(403, 'Accès refusé.');
    }
    if ($mode !== 'cloudflare') refuser(403, 'Accès refusé.');
    $jwt = (string)($_SERVER['HTTP_CF_ACCESS_JWT_ASSERTION'] ?? '');
    if ($jwt === '' || !jwt_access_valide($jwt, time())) refuser(403, 'Accès refusé.');
}

function b64u_dec(string $s): string
{
    $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    if ($r === false) throw new RuntimeException('base64');
    return $r;
}
function b64u_enc(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }

/** Certificats publics d'Access, gardés une heure dans storage. */
function certs_access(bool $forcer = false): array
{
    $f = APP_ROOT . '/storage/access-certs.json';
    $ttl = (int)env('ACCESS_CERTS_TTL', '3600');
    if (!$forcer && is_file($f) && time() - filemtime($f) < $ttl) {
        $j = json_decode((string)file_get_contents($f), true);
        if (is_array($j)) return $j;
    }
    $url = 'https://' . env('ACCESS_EQUIPE') . '/cdn-cgi/access/certs';
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)env('HTTP_DELAI', '10'), CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
    $b = curl_exec($ch);
    $j = is_string($b) ? json_decode($b, true) : null;
    if (!is_array($j) || empty($j['public_certs'])) return [];
    $out = [];
    foreach ($j['public_certs'] as $c) if (isset($c['kid'], $c['cert'])) $out[$c['kid']] = $c['cert'];
    file_put_contents($f, json_encode($out), LOCK_EX);
    return $out;
}

function jwt_access_valide(string $jwt, int $now, ?array $certs = null): bool
{
    $p = explode('.', $jwt);
    if (count($p) !== 3) return false; // technique
    try {
        $h = json_decode(b64u_dec($p[0]), true);
        $c = json_decode(b64u_dec($p[1]), true);
        $sig = b64u_dec($p[2]); // technique
    } catch (Throwable) { return false; }
    if (!is_array($h) || !is_array($c) || ($h['alg'] ?? '') !== 'RS256' || empty($h['kid'])) return false;
    $certs ??= certs_access();
    if (!isset($certs[$h['kid']])) { if (func_num_args() < 3) $certs = certs_access(true); if (!isset($certs[$h['kid']])) return false; } // technique
    if (openssl_verify($p[0] . '.' . $p[1], $sig, $certs[$h['kid']], OPENSSL_ALGO_SHA256) !== 1) return false;
    $aud = (array)($c['aud'] ?? []);
    if (!in_array(env('ACCESS_AUD'), $aud, true)) return false;
    if (($c['iss'] ?? '') !== 'https://' . env('ACCESS_EQUIPE')) return false;
    if ((int)($c['exp'] ?? 0) < $now || (int)($c['nbf'] ?? 0) > $now) return false;
    $courriel = strtolower((string)env('ACCESS_COURRIEL', ''));
    if ($courriel === '' || strtolower((string)($c['email'] ?? '')) !== $courriel) return false;
    return true;
}

/* ---------------------------------------------------------------- Session */

function demarrer_session(): void
{
    session_name('__Host-picsou');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)(86400 * reglage('session_max_jours'))); // technique
    session_start();
    $now = time();
    if (!empty($_SESSION['uid'])) {
        $inactif = $now - (int)($_SESSION['vu'] ?? 0) > 3600 * reglage('session_inactivite_h'); // technique
        $vieux = $now - (int)($_SESSION['depuis'] ?? 0) > 86400 * reglage('session_max_jours'); // technique
        $sv = (int)q('SELECT session_v FROM usager WHERE id = 1')->fetchColumn();
        if ($inactif || $vieux || $sv !== (int)($_SESSION['sv'] ?? 0)) { $_SESSION = []; session_regenerate_id(true); }
    }
    $_SESSION['vu'] = $now;
}

function connecte(): bool { return !empty($_SESSION['uid']); }

function ouvrir_session(): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = 1;
    $_SESSION['sv'] = (int)q('SELECT session_v FROM usager WHERE id = 1')->fetchColumn();
    $_SESSION['depuis'] = time();
    $_SESSION['auth_le'] = time();
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function champ_csrf(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'; }

/** Toute requête qui modifie : POST, jeton CSRF (champ ou en-tête X-CSRF) et Origin vérifiée quand elle est présente. */
function verifier_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') refuser(405, 'Méthode refusée.');
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '' && $o !== origine_attendue()) refuser(403, 'Origine refusée.');
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    $s = $_SESSION['csrf'] ?? '';
    if (!is_string($t) || $t === '' || $s === '' || !hash_equals($s, $t)) refuser(403, 'Jeton de sécurité invalide. Recharge la page.');
}

function rediriger(string $vers): never { header('Location: ' . $vers, true, 303); exit; }

function flash(?string $m = null): ?string
{
    if ($m !== null) { $_SESSION['flash'] = $m; return null; }
    $x = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    return $x;
}

function json_sortie(array $d, int $code = 200): never
{
    http_response_code($code);
    entetes();
    header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Action sensible (page Sécurité) : authentification récente exigée. */
function auth_recente(): bool { return time() - (int)($_SESSION['auth_le'] ?? 0) <= 60 * reglage('reconfirmer_min'); } // technique

/* ---------------------------------------------------------------- Tentatives de connexion (par compte, pas par IP) */

function delai_connexion(): int
{
    // Seuls le mot de passe et la reconfirmation comptent : une clé d'accès ne se devine pas, et un échec de clé
    // (n'importe qui peut en provoquer) ne doit jamais bloquer la connexion (R-01). Les échecs de clé restent notés pour le journal.
    $n = (int)q('SELECT COUNT(*) FROM tentatives WHERE ok = 0 AND methode IN (\'mdp\',\'reconfirmer\') AND le > COALESCE((SELECT MAX(le) FROM tentatives WHERE ok = 1 AND methode IN (\'cle\',\'mdp\',\'reconfirmer\')), \'1970-01-01\')')->fetchColumn();
    $seuil = reglage('echecs_avant_delai');
    if ($n < $seuil) return 0;
    $dernier = (string)q('SELECT MAX(le) FROM tentatives WHERE ok = 0 AND methode IN (\'mdp\',\'reconfirmer\')')->fetchColumn();
    $attente = min(reglage('delai_max_s'), reglage('delai_base_s') * (2 ** min($n - $seuil, 16))); // technique
    $reste = strtotime($dernier . ' UTC') + $attente - time();
    return max(0, $reste);
}

function noter_tentative(string $methode, bool $ok, string $detail = ''): void
{
    // Sans autre détail : l'adresse d'où vient la tentative (celle du visiteur derrière Cloudflare), pour le journal des connexions (R-42).
    if ($detail === '') $detail = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
    q('INSERT INTO tentatives (le, methode, ok, detail) VALUES (?, ?, ?, ?)', [maintenant_utc(), $methode, $ok ? 1 : 0, mb_substr($detail, 0, 120)]);
    q('DELETE FROM tentatives WHERE le < UTC_TIMESTAMP() - INTERVAL ? DAY', [reglage('journal_connexions_jours')]);
}

/** Corps JSON d'une requête fetch. */
function corps_json(): array
{
    $j = json_decode((string)($GLOBALS['__corps'] ?? file_get_contents('php://input')), true); // __corps : seulement les tests en ligne de commande
    return is_array($j) ? $j : [];
}

/** Jeton d'inscription valide de la session, ou null. */
function jeton_inscription(): ?int
{
    $id = (int)($_SESSION['inscription'] ?? 0);
    if (!$id) return null;
    $ok = q('SELECT id FROM jetons_inscription WHERE id = ? AND utilise_le IS NULL AND expire_le > UTC_TIMESTAMP()', [$id])->fetchColumn();
    return $ok ? (int)$ok : null;
}
