<?php
declare(strict_types=1);
/* Connexion : clé d'accès d'abord, mot de passe de secours long, délai croissant après les échecs (compté pour le compte, pas par IP).
 * Inscription : seulement par un lien à usage unique sorti d'une commande sur le serveur (bin/lien-inscription.php). */

if ($chemin === '/manifest.webmanifest') {
    entetes();
    header('Content-Type: application/manifest+json');
    echo json_encode(['name' => 'Picsou', 'short_name' => 'Picsou', 'lang' => 'fr-CA', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
        'background_color' => '#021728', 'theme_color' => '#021728',
        'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable']]],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($chemin === '/connexion' && $methode === 'GET') {
    if (connecte()) rediriger('/');
    $delai = delai_connexion();
    $aMdp = (bool)q('SELECT mdp_hash IS NOT NULL FROM usager WHERE id = 1')->fetchColumn();
    $aCle = (int)q('SELECT COUNT(*) FROM cles_acces')->fetchColumn() > 0;
    $h = '<section class="accueil-connexion"><img src="/icon-192.png" alt="" width="96" height="96"><h1>Picsou</h1>';
    if ($delai > 0) $h .= '<p class="alerte">Trop d\'essais manqués. Réessaie dans ' . e((string)$delai) . ' secondes.</p>';
    if (!$aCle && !$aMdp) $h .= '<p>Aucune clé d\'accès n\'est encore enregistrée. Utilise le lien d\'inscription à usage unique.</p>';
    if ($aCle) $h .= '<button type="button" class="bouton large" data-cle="connexion">' . icone('cle') . ' Me connecter avec ma clé d\'accès</button><p class="erreur" data-message hidden></p>';
    if ($aMdp) $h .= '<details class="secours"><summary>Mot de passe de secours</summary>' . form_post('/connexion', '<label>Nom d\'utilisateur <input name="nom" autocomplete="username" autocapitalize="none" required></label><label>Mot de passe <input type="password" name="mdp" autocomplete="current-password" required></label><button class="bouton">Me connecter</button>') . '</details>';
    page('Connexion', $h . '</section>', '', ['page' => 'connexion', 'csrf' => true, 'sans_nav' => true]);
}

if ($chemin === '/connexion' && $methode === 'POST') {
    if (delai_connexion() > 0) { flash('Attends la fin du délai avant de réessayer.'); rediriger('/connexion'); }
    $u = q('SELECT nom, mdp_hash FROM usager WHERE id = 1')->fetch();
    $hash = $u['mdp_hash'] ?? null;
    // Le mot de passe est toujours vérifié, même si le nom est mauvais : même durée, même message, rien n'indique lequel des deux est faux.
    $mdpOk = is_string($hash) && password_verify((string)($_POST['mdp'] ?? ''), $hash);
    $nomOk = $u && hash_equals(mb_strtolower((string)$u['nom']), mb_strtolower(trim((string)($_POST['nom'] ?? ''))));
    $ok = $mdpOk && $nomOk;
    noter_tentative('mdp', $ok);
    if (!$ok) { flash('Nom d\'utilisateur ou mot de passe refusé.'); rediriger('/connexion'); }
    ouvrir_session();
    rediriger('/');
}

if ($chemin === '/cle/options' && $methode === 'POST') {
    json_sortie(wa_login_options()); // aucun délai : la clé d'accès ne se devine pas (R-01)
}

if ($chemin === '/cle/verifier' && $methode === 'POST') {
    try {
        wa_login_verify(corps_json(), 'auth');
        noter_tentative('cle', true);
        ouvrir_session();
        json_sortie(['ok' => true, 'vers' => '/']);
    } catch (Throwable $ex) {
        noter_tentative('cle', false, $ex::class);
        json_sortie(['erreur' => wa_error_message($ex)], 400);
    }
}

if ($chemin === '/deconnexion' && $methode === 'POST') {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Clear-Site-Data: "cache", "storage"');
    rediriger('/connexion');
}

/* ---------------------------------------------------------------- Inscription par lien unique */

if (preg_match('#^/inscription/([A-Za-z0-9_-]{20,100})$#', $chemin, $mm) && $methode === 'GET') {
    $j = q('SELECT id FROM jetons_inscription WHERE hash = ? AND utilise_le IS NULL AND expire_le > UTC_TIMESTAMP()', [hash('sha256', $mm[1])])->fetchColumn();
    noter_tentative('inscription', (bool)$j);
    if (!$j) { http_response_code(404); page('Lien expiré', entete_page('Lien invalide ou expiré') . '<p>Demande un nouveau lien d\'inscription.</p>', '', ['sans_nav' => true]); }
    session_regenerate_id(true);
    $_SESSION['inscription'] = (int)$j;
    rediriger('/inscription');
}

if ($chemin === '/inscription' && $methode === 'GET') {
    if (!jeton_inscription()) rediriger('/connexion');
    $cles = q('SELECT nom, cree_le FROM cles_acces ORDER BY id')->fetchAll();
    $aMdp = (bool)q('SELECT mdp_hash IS NOT NULL FROM usager WHERE id = 1')->fetchColumn();
    $h = entete_page('Inscription', 'Lien à usage unique');
    $h .= '<section class="carte"><h2>1. Clé d\'accès de ton cellulaire</h2><p>Enregistre au moins une clé, idéalement deux (cellulaire et ordinateur, ou un gestionnaire de mots de passe).</p>';
    $h .= '<ul class="simple">' . ($cles ? implode('', array_map(fn($c) => '<li>' . e($c['nom']) . '</li>', $cles)) : '<li>Aucune pour l\'instant.</li>') . '</ul>';
    $h .= '<label>Nom de la clé <input name="nom_cle" data-nom-cle value="Cellulaire Android" maxlength="80"></label><button type="button" class="bouton" data-cle="inscription">' . icone('cle') . ' Enregistrer une clé d\'accès</button><p class="erreur" data-message hidden></p></section>';
    $h .= '<section class="carte"><h2>2. Mot de passe de secours</h2><p>Long (au moins ' . e((string)reglage('mdp_min')) . ' caractères), gardé dans ton gestionnaire de mots de passe. ' . ($aMdp ? '<strong>Déjà choisi.</strong>' : '') . '</p>'
        . form_post('/inscription/mdp', '<label>Mot de passe <input type="password" name="mdp" autocomplete="new-password" minlength="' . e((string)reglage('mdp_min')) . '" required></label><label>Encore une fois <input type="password" name="mdp2" autocomplete="new-password" required></label><button class="bouton">Enregistrer le mot de passe</button>') . '</section>';
    $h .= form_post('/inscription/terminer', '<button class="bouton large"' . ($cles ? '' : ' disabled') . '>Terminer et fermer ce lien</button>');
    page('Inscription', $h, '', ['page' => 'inscription', 'csrf' => true, 'sans_nav' => true]);
}

if ($chemin === '/inscription/cle/options' && $methode === 'POST') {
    if (!jeton_inscription()) json_sortie(['erreur' => 'Lien expiré.'], 403);
    json_sortie(wa_register_options());
}
if ($chemin === '/inscription/cle/verifier' && $methode === 'POST') {
    if (!jeton_inscription()) json_sortie(['erreur' => 'Lien expiré.'], 403);
    $in = corps_json();
    try {
        wa_register_verify($in, mb_substr(trim((string)($in['nom'] ?? '')), 0, 80));
        journaliser('sécurité', 'clé d\'accès ajoutée (inscription)');
        json_sortie(['ok' => true, 'vers' => '/inscription']);
    } catch (Throwable $ex) { json_sortie(['erreur' => wa_error_message($ex)], 400); }
}
if ($chemin === '/inscription/mdp' && $methode === 'POST') {
    if (!jeton_inscription()) rediriger('/connexion');
    $mdp = (string)($_POST['mdp'] ?? '');
    if ($mdp !== (string)($_POST['mdp2'] ?? '')) { flash('Les deux mots de passe ne concordent pas.'); rediriger('/inscription'); }
    if (mb_strlen($mdp) < reglage('mdp_min')) { flash('Mot de passe trop court.'); rediriger('/inscription'); }
    q('UPDATE usager SET mdp_hash = ? WHERE id = 1', [password_hash($mdp, PASSWORD_ARGON2ID)]);
    journaliser('sécurité', 'mot de passe de secours choisi');
    flash('Mot de passe de secours enregistré.');
    rediriger('/inscription');
}
if ($chemin === '/inscription/terminer' && $methode === 'POST') {
    $j = jeton_inscription();
    if (!$j) rediriger('/connexion');
    if (!(int)q('SELECT COUNT(*) FROM cles_acces')->fetchColumn()) { flash('Enregistre au moins une clé d\'accès d\'abord.'); rediriger('/inscription'); }
    q('UPDATE jetons_inscription SET utilise_le = UTC_TIMESTAMP() WHERE id = ?', [$j]);
    unset($_SESSION['inscription']);
    flash('Inscription terminée. Connecte-toi avec ta clé d\'accès.');
    rediriger('/connexion');
}
