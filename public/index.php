<?php
declare(strict_types=1);
/* Picsou : point d'entrée. Ordre : santé (sans rien), Cloudflare Access, session, connexion, puis les écrans. */
require __DIR__ . '/../src/bootstrap.php';

$chemin = rawurldecode(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($chemin === '/sante') { header('Content-Type: text/plain'); header('Cache-Control: no-store'); echo 'ok'; exit; }

verifier_acces();
require __DIR__ . '/../src/donnees.php';
require __DIR__ . '/../src/import.php';
require __DIR__ . '/../src/ecritures.php';
require __DIR__ . '/../src/vues.php';
require __DIR__ . '/../src/vues_admin.php';
require __DIR__ . '/../src/webauthn.php';
demarrer_session();
if ($methode === 'POST') verifier_csrf();
elseif (!in_array($methode, ['GET', 'HEAD'], true)) refuser(405, 'Méthode refusée.');

// Routes publiques derrière Access : connexion, inscription par lien unique, manifeste.
require __DIR__ . '/../src/routes/connexion.php';

if (!connecte()) {
    if (veut_json()) json_sortie(['erreur' => 'Session expirée. Recharge la page.', 'recharger' => true], 401);
    rediriger('/connexion');
}

foreach (['accueil', 'enveloppes', 'saisie', 'transactions', 'mois', 'admin'] as $r) require __DIR__ . "/../src/routes/$r.php";

http_response_code(404);
page('Introuvable', entete_page('Page introuvable') . '<p><a class="bouton" href="/">Retour à l\'accueil</a></p>');
