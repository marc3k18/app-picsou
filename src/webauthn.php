<?php
declare(strict_types=1);

/*
 * Clés d'accès (WebAuthn) sans bibliothèque externe.
 * La cryptographie (vérification des signatures) est faite par OpenSSL.
 */

/* Repris de Tchin (revu le 25 novembre 2026 pour Picsou) : RP et origine viennent du fichier d'environnement,
 * un seul usager (id 1), table cles_acces. b64u_enc et b64u_dec sont dans bootstrap.php. */
function wa_rp_id(): string { return (string)env('WA_RP_ID', 'picsou.kaifi.ca'); }
function wa_origin(): string { return origine_attendue(); }
function wa_ttl(): int { return (int)env('WA_DEFI_SECONDES', '180'); }

/* ---------- CBOR (le minimum utile pour WebAuthn) ---------- */

const CBOR_MAX_DEPTH = 8;   // technique : WebAuthn n'imbrique jamais plus de 3 ou 4 niveaux

function cbor_decode(string $d, int &$o = 0, int $depth = 0): mixed
{
    if ($depth > CBOR_MAX_DEPTH) throw new RuntimeException('CBOR trop profond');
    if ($o >= strlen($d)) throw new RuntimeException('CBOR tronqué');
    $ib = ord($d[$o++]);
    $mt = $ib >> 5;
    $ai = $ib & 0x1f;
    if ($mt === 7) {
        return match ($ai) { 20 => false, 21 => true, 22, 23 => null, default => throw new RuntimeException('CBOR simple non géré') };
    }
    $len = cbor_len($d, $o, $ai);
    // Types 2 à 5 : chaque octet ou élément déclaré exige au moins un octet restant
    if ($mt >= 2 && $mt <= 5 && $len > strlen($d) - $o) throw new RuntimeException('CBOR tronqué');
    switch ($mt) {
        case 0: return $len;
        case 1: return -1 - $len;
        case 2:
        case 3:
            if ($o + $len > strlen($d)) throw new RuntimeException('CBOR tronqué');
            $v = substr($d, $o, $len); $o += $len; return $v;
        case 4:
            $a = []; for ($i = 0; $i < $len; $i++) $a[] = cbor_decode($d, $o, $depth + 1); return $a;
        case 5:
            $m = [];
            for ($i = 0; $i < $len; $i++) {
                $k = cbor_decode($d, $o, $depth + 1);
                if (!is_int($k) && !is_string($k)) throw new RuntimeException('CBOR clé de map invalide');
                $m[$k] = cbor_decode($d, $o, $depth + 1);
            }
            return $m;
    }
    throw new RuntimeException('CBOR type non géré');
}

/** Message montré à l'usager : seulement ceux rédigés pour lui (RuntimeException de ce fichier). Le reste va au journal. */
function wa_error_message(Throwable $ex): string
{
    // PDOException hérite de RuntimeException : on l'exclut explicitement
    if ($ex instanceof RuntimeException && !($ex instanceof PDOException)) return $ex->getMessage();
    error_log('Picsou clé d\'accès : ' . $ex::class . ' : ' . $ex->getMessage());
    return 'La clé d\'accès a été refusée. Réessaie.';
}

function cbor_len(string $d, int &$o, int $ai): int
{
    if ($ai < 24) return $ai;
    $n = match ($ai) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new RuntimeException('CBOR longueur') };
    if ($o + $n > strlen($d)) throw new RuntimeException('CBOR tronqué');
    $v = 0;
    for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($d[$o + $i]);
    if ($v < 0) throw new RuntimeException('CBOR longueur');
    $o += $n;
    return $v;
}

/* ---------- Clé publique COSE vers PEM ---------- */

function der_len(int $n): string
{
    if ($n < 0x80) return chr($n);
    $b = ltrim(pack('N', $n), "\0");
    return chr(0x80 | strlen($b)) . $b;
}
function der(int $tag, string $v): string { return chr($tag) . der_len(strlen($v)) . $v; }
function der_uint(string $b): string
{
    $b = ltrim($b, "\0");
    if ($b === '' || (ord($b[0]) & 0x80)) $b = "\0" . $b;
    return der(0x02, $b);
}

/** Retourne [pem, alg]. */
function cose_to_pem(array $k): array
{
    $kty = $k[1] ?? null;
    $alg = (int)($k[3] ?? 0);
    if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1 && strlen($k[-2] ?? '') === 32 && strlen($k[-3] ?? '') === 32) {
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
    } elseif ($kty === 3 && $alg === -257 && isset($k[-1], $k[-2])) {
        $rsa = der(0x30, der_uint($k[-1]) . der_uint($k[-2]));
        $spki = der(0x30, der(0x30, hex2bin('06092a864886f70d0101010500')) . der(0x03, "\0" . $rsa));
    } else {
        throw new RuntimeException('Type de clé non pris en charge');
    }
    return ["-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n", $alg];
}

/* ---------- Données de l'authentificateur ---------- */

function wa_parse_auth_data(string $a): array
{
    if (strlen($a) < 37) throw new RuntimeException('authData trop court');
    $r = ['rpIdHash' => substr($a, 0, 32), 'flags' => ord($a[32]), 'signCount' => unpack('N', substr($a, 33, 4))[1]];
    if ($r['flags'] & 0x40) {
        if (strlen($a) < 55) throw new RuntimeException('authData tronqué');
        $l = unpack('n', substr($a, 53, 2))[1];
        $r['credId'] = substr($a, 55, $l);
        $o = 55 + $l;
        $r['cose'] = cbor_decode($a, $o);
    }
    return $r;
}

function wa_check_common(array $ad, string $clientJson, string $type, string $challenge): void
{
    $c = json_decode($clientJson, true);
    if (!is_array($c)) throw new RuntimeException('clientData invalide');
    if (($c['type'] ?? '') !== $type) throw new RuntimeException('Mauvais type');
    if (!hash_equals($challenge, (string)($c['challenge'] ?? ''))) throw new RuntimeException('Défi invalide');
    if (($c['origin'] ?? '') !== wa_origin()) throw new RuntimeException('Origine invalide');
    if (!empty($c['crossOrigin'])) throw new RuntimeException('Origine croisée refusée');
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $ad['rpIdHash'])) throw new RuntimeException('Mauvais site');
    if (!($ad['flags'] & 0x01)) throw new RuntimeException('Présence non confirmée');
    if (!($ad['flags'] & 0x04)) throw new RuntimeException('Empreinte ou NIP non vérifié');
}

function wa_new_challenge(string $purpose): string
{
    $c = b64u_enc(random_bytes(32));
    $_SESSION['wa'] = ['c' => $c, 'p' => $purpose, 't' => time()];
    return $c;
}

function wa_take_challenge(string $purpose): string
{
    $w = $_SESSION['wa'] ?? null;
    unset($_SESSION['wa']);
    if (!$w || $w['p'] !== $purpose || time() - $w['t'] > wa_ttl()) throw new RuntimeException('Défi expiré, recommence.');
    return $w['c'];
}

/* ---------- Enregistrement ---------- */

function wa_register_options(): array
{
    $exclude = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['cred_id']], q('SELECT cred_id FROM cles_acces')->fetchAll());
    $nom = (string)q('SELECT nom FROM usager WHERE id = 1')->fetchColumn();
    return [
        'challenge' => wa_new_challenge('reg'),
        'rp' => ['id' => wa_rp_id(), 'name' => 'Picsou'],
        'user' => ['id' => b64u_enc(pack('N', 1)), 'name' => $nom, 'displayName' => $nom],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'excludeCredentials' => $exclude,
        'attestation' => 'none',
        'timeout' => 60000, // technique
    ];
}

/** Champ texte reçu du navigateur. Un autre type (tableau, nombre) est refusé proprement au lieu de produire un avertissement PHP. */
function wa_str(array $in, string $k): string
{
    $v = $in[$k] ?? '';
    if (!is_string($v)) throw new RuntimeException('Réponse de la clé d\'accès invalide.');
    return $v;
}

function wa_register_verify(array $in, string $name): void
{
    $challenge = wa_take_challenge('reg');
    $clientJson = b64u_dec(wa_str($in, 'clientDataJSON'));
    $o = 0;
    $att = cbor_decode(b64u_dec(wa_str($in, 'attestationObject')), $o);
    if (!is_array($att) || !isset($att['authData'])) throw new RuntimeException('Attestation invalide');
    $ad = wa_parse_auth_data($att['authData']);
    wa_check_common($ad, $clientJson, 'webauthn.create', $challenge);
    if (empty($ad['credId']) || !is_array($ad['cose'] ?? null)) throw new RuntimeException('Clé absente');
    [$pem, $alg] = cose_to_pem($ad['cose']);
    if (!openssl_pkey_get_public($pem)) throw new RuntimeException('Clé publique illisible');
    $id = b64u_enc($ad['credId']);
    if (q('SELECT 1 FROM cles_acces WHERE cred_id = ?', [$id])->fetchColumn()) throw new RuntimeException('Cette clé est déjà enregistrée.');
    q('INSERT INTO cles_acces (cred_id, public_key, alg, sign_count, nom, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$id, $pem, $alg, $ad['signCount'], mb_substr($name ?: 'Clé d\'accès', 0, 80), maintenant_utc()]);
}

/* ---------- Connexion ---------- */

function wa_login_options(): array
{
    return ['challenge' => wa_new_challenge('auth'), 'rpId' => wa_rp_id(), 'allowCredentials' => [], 'userVerification' => 'required', 'timeout' => 60000]; // technique : délai du navigateur en ms
}

/** Options pour reconfirmer l'usager connecté : seulement ses propres clés. */
function wa_reauth_options(): array
{
    $allow = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['cred_id']], q('SELECT cred_id FROM cles_acces')->fetchAll());
    return ['challenge' => wa_new_challenge('reauth'), 'rpId' => wa_rp_id(), 'allowCredentials' => $allow, 'userVerification' => 'required', 'timeout' => 60000]; // technique
}

/** Retourne l'id de l'usager si la clé est valide.
 * $purpose : 'auth' (connexion) ou 'reauth' (reconfirmation). $mustBe : la clé doit appartenir à cet usager. */
function wa_login_verify(array $in, string $purpose = 'auth'): int
{
    $challenge = wa_take_challenge($purpose);
    $credId = wa_str($in, 'id');
    $pk = q('SELECT * FROM cles_acces WHERE cred_id = ?', [$credId])->fetch();
    if (!$pk) throw new RuntimeException('Clé d\'accès inconnue.');
    $clientJson = b64u_dec(wa_str($in, 'clientDataJSON'));
    $authData = b64u_dec(wa_str($in, 'authenticatorData'));
    $sig = b64u_dec(wa_str($in, 'signature'));
    $ad = wa_parse_auth_data($authData);
    wa_check_common($ad, $clientJson, 'webauthn.get', $challenge);
    if (!empty($in['userHandle']) && b64u_dec(wa_str($in, 'userHandle')) !== pack('N', 1)) throw new RuntimeException('Usager invalide');
    $ok = openssl_verify($authData . hash('sha256', $clientJson, true), $sig, $pk['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Signature invalide');
    $count = (int)$ad['signCount'];
    if ($count > 0 && $count <= (int)$pk['sign_count']) throw new RuntimeException('Compteur suspect, clé possiblement copiée.');
    q('UPDATE cles_acces SET sign_count = ?, utilise_le = ? WHERE id = ?', [$count, maintenant_utc(), $pk['id']]);
    return 1;
}
