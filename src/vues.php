<?php
declare(strict_types=1);
/* Picsou : gabarit et composants HTML. Toute sortie passe par e(). Aucun script en ligne (CSP stricte). */

const ETATS = ['rythme' => 'dans le rythme', 'attention' => 'attention', 'trop_vite' => 'trop vite', 'depasse' => 'dépassé'];
const NATURES = ['depense' => 'Dépense', 'revenu' => 'Revenu', 'virement' => 'Virement entre comptes', 'paiement_carte' => 'Paiement de carte', 'remboursement' => 'Remboursement'];
const STATUTS = ['passee' => 'passé', 'a_venir' => 'à venir', 'en_retard' => 'en retard', 'montant_change' => 'montant changé'];
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juill.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

function v_url(string $f): string { return '/' . $f . '?v=' . APP_VERSION; }

function date_longue(string $j): string
{
    $x = d($j);
    return JOURS[(int)$x->format('w')] . ' ' . (int)$x->format('j') . ' ' . MOIS[(int)$x->format('n') - 1];
}
function date_courte(string $j): string
{
    $x = d($j);
    return (int)$x->format('j') . ' ' . MOIS_COURTS[(int)$x->format('n') - 1];
}
function nom_periode(string $p): string
{
    if (strlen($p) === 4) return $p; // technique
    return ucfirst(MOIS[(int)substr($p, 5, 2) - 1]) . ' ' . substr($p, 0, 4); // technique
}

function m(int $c, bool $signe = false): string { return '<span class="montant">' . e(montant_format($c, $signe)) . '</span>'; }

function icone(string $n): string
{
    $p = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'accueil' => '<path d="M3 11 12 4l9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'enveloppe' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'flux' => '<path d="M4 6h6c4 0 4 12 10 12M4 18h6c4 0 4-12 10-12"/>',
        'calendrier' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'plus_menu' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
        'cle' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3"/>',
        'retour' => '<path d="M15 18 9 12l6-6"/>',
        'avoir' => '<path d="M3 21h18M5 21V10M19 21V10M9 21V10M15 21V10M2 10l10-6 10 6z"/>',
        'liste' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'reglages' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/>',
        'journal' => '<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3V4Z"/><path d="M5 17a3 3 0 0 1 3-3h11M9 8h6"/>',
        'sortir' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/>',
        'coche' => '<path d="M4 7l2 2 4-4M4 17l2 2 4-4M13 7h7M13 17h7"/>',
        'horloge' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'courbe' => '<path d="M3 17l5-5 4 3 8-8"/><path d="M15 7h5v5"/>',
        'barres' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'entree' => '<path d="M12 4v12M7 11l5 5 5-5M5 20h14"/>',
        'repeter' => '<path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/>',
        'portefeuille' => '<path d="M4 7h15a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a2 2 0 0 1 2-2h11v3"/><path d="M16 13h.01"/>',
        'dette' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6"/>',
        'importer' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'exporter' => '<path d="M12 15V4M7 9l5-5 5 5M5 20h14"/>',
        'cadenas' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'sauvegarde' => '<path d="M5 4h11l3 3v13H5V4Z"/><path d="M8 4v5h7V4M8 20v-6h8v6"/>',
        'lien' => '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1"/><path d="M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
        'alerte' => '<path d="M12 3 2 20h20L12 3Z"/><path d="M12 10v4M12 17h.01"/>',
    ][$n] ?? '';
    return '<svg class="icone" viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
}

/** Couleur de la barre du navigateur (R-39) : claire en thème clair, foncée en sombre; en mode auto, selon le cellulaire. */
function barre_navigateur(string $theme): string
{
    $clair = (string)env('BARRE_CLAIRE', '#F5F3EE'); $sombre = (string)env('BARRE_SOMBRE', '#021728');
    return match ($theme) {
        'clair' => '<meta name="theme-color" content="' . e($clair) . '">',
        'sombre' => '<meta name="theme-color" content="' . e($sombre) . '">',
        default => '<meta name="theme-color" media="(prefers-color-scheme: light)" content="' . e($clair) . '"><meta name="theme-color" media="(prefers-color-scheme: dark)" content="' . e($sombre) . '">',
    };
}

/** Page complète. $actif : onglet de navigation. $script : nom d'un module JS à activer (data-page). */
function page(string $titre, string $corps, string $actif = '', array $opt = []): never
{
    entetes();
    header('Content-Type: text/html; charset=utf-8');
    $theme = reglage('theme');
    $f = flash();
    $nav = '';
    if (connecte() && empty($opt['sans_nav'])) {
        $items = ['accueil' => ['/', 'Aujourd\'hui', 'accueil'], 'enveloppes' => ['/enveloppes', 'Enveloppes', 'enveloppe'], 'mois' => ['/mois', 'Mois', 'calendrier'],
                  'avoir' => ['/avoir', 'Avoir', 'avoir']];
        // Onglets en haut, sous l'en-tête commun, comme Tchin; Transactions, Réglages et Journal sont dans le menu du compte.
        $nav = '<header class="haut"><a class="marque" href="/"><img class="embleme" src="/embleme.png" alt="" width="34" height="34"><span>Picsou</span></a>' . menu_compte() . '</header>'
            . '<nav class="barre" aria-label="Navigation">';
        foreach ($items as $k => [$u, $l, $i]) $nav .= '<a href="' . $u . '"' . ($k === $actif ? ' aria-current="page"' : '') . '>' . icone($i) . '<span>' . e($l) . '</span></a>';
        $nav .= '</nav>';
        $fab = '<a class="fab" href="/saisie" aria-label="Ajouter une dépense">' . icone('plus') . '<span class="fab-texte">Ajouter une dépense</span></a>';
    }
    $fab ??= '';
    $graph = !empty($opt['graphiques']) ? '<script src="/vendor/echarts-6.1.0.min.js" defer></script>' : '';
    echo '<!doctype html><html lang="fr-CA" data-theme="' . e($theme) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . barre_navigateur($theme) . '<meta name="referrer" content="same-origin">'
        . '<title>' . e($titre) . ' · Picsou</title>'
        . '<link rel="manifest" href="/manifest.webmanifest" crossorigin="use-credentials">'
        . '<link rel="icon" href="/favicon.png"><link rel="apple-touch-icon" href="/icon-192.png">'
        . '<link rel="stylesheet" href="' . v_url('app.css') . '">' . $graph
        . '<script src="' . v_url('app.js') . '" defer></script></head>'
        . '<body data-page="' . e($opt['page'] ?? '') . '" data-csrf="' . e(connecte() || !empty($opt['csrf']) ? csrf() : '') . '">'
        . $nav . '<main' . (!empty($opt['grille']) ? ' class="' . e($opt['grille']) . '"' : '') . '>' . ($f ? '<p class="flash" role="status">' . e($f) . '</p>' : '') . $corps . '</main>' . $fab . '</body></html>';
    exit;
}

/** Menu du compte en haut à droite (repris du style de Tchin et de Pu d'Puff!, copié ici) : initiale, liens avec icônes, déconnexion. */
function menu_compte(): string
{
    $nom = trim((string)reglage('prenom'));
    $init = $nom !== '' ? mb_strtoupper(mb_substr($nom, 0, 1)) : '?';
    $ici = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $h = '';
    foreach ([['/transactions', 'liste', 'Transactions'], ['/admin', 'reglages', 'Réglages'], ['/journal', 'journal', 'Journal des changements']] as [$u, $i, $l]) {
        $on = ($ici === $u || str_starts_with($ici, $u . '/')) ? ' aria-current="page"' : '';
        $h .= '<a href="' . $u . '"' . $on . '>' . icone($i) . '<span>' . e($l) . '</span></a>';
    }
    $h .= form_post('/deconnexion', '<button type="submit">' . icone('sortir') . '<span>Me déconnecter</span></button>');
    return '<details class="menu-compte" id="menu-compte"><summary aria-label="' . e('Menu de ' . ($nom !== '' ? $nom : 'ton compte')) . '"><span class="avatar" aria-hidden="true">' . e($init) . '</span><span class="fleche" aria-hidden="true">▾</span></summary>'
        . '<div class="dd">' . ($nom !== '' ? '<p class="dd-nom">' . e($nom) . '</p>' : '') . $h . '</div></details>';
}

function entete_page(string $titre, string $sous = '', string $retour = ''): string
{
    return '<header class="tete">' . ($retour ? '<a class="retour" href="' . e($retour) . '" aria-label="Retour">' . icone('retour') . '</a>' : '')
        . '<div>' . ($sous !== '' ? '<p class="sous">' . e($sous) . '</p>' : '') . '<h1>' . e($titre) . '</h1></div></header>';
}

function form_post(string $action, string $contenu, string $classe = ''): string
{
    return '<form method="post" action="' . e($action) . '"' . ($classe ? ' class="' . e($classe) . '"' : '') . '>' . champ_csrf() . $contenu . '</form>';
}

function select_categorie(string $nom, ?int $choisi, bool $vide = true, ?string $groupe = null): string
{
    $h = '<select name="' . e($nom) . '">' . ($vide ? '<option value="">À classer</option>' : '');
    foreach (categories() as $id => $c) {
        if ($groupe && $c['groupe'] !== $groupe) continue;
        $h .= '<option value="' . $id . '"' . ($choisi === $id ? ' selected' : '') . '>' . e($c['nom']) . '</option>';
    }
    return $h . '</select>';
}

function select_compte(string $nom, ?int $choisi, string $vide = 'Non précisé'): string
{
    $h = '<select name="' . e($nom) . '"><option value="">' . e($vide) . '</option>';
    foreach (comptes() as $id => $c) $h .= '<option value="' . $id . '"' . ($choisi === $id ? ' selected' : '') . '>' . e($c['nom'] . ($c['derniers4'] ? ' (' . $c['derniers4'] . ')' : '')) . '</option>';
    return $h . '</select>';
}

function etat_badge(string $etat): string { return '<span class="etat etat-' . e($etat) . '">' . e(ETATS[$etat] ?? $etat) . '</span>'; }

/** Ligne de transaction pour les listes. */
function ligne_tx(array $t): string
{
    $j = $t['date_achat'] ?? $t['date_tx'];
    $etats = [];
    if ($t['etat_banque'] === 'en_attente') $etats[] = 'en attente';
    if ($t['etat_banque'] === 'disparue') $etats[] = 'disparue';
    if ($t['etat_vie'] === 'quarantaine') $etats[] = 'doublon probable';
    if ($t['etat_vie'] === 'absorbee') $etats[] = 'jumelée';
    if ($t['etat_vie'] === 'ignoree') $etats[] = 'ignorée';
    if ($t['etat_classement'] === 'a_classer' && $t['etat_vie'] === 'active' && in_array($t['nature'], ['depense', 'remboursement'], true)) $etats[] = 'à classer';
    if ((int)$t['a_revoir'] === 1) $etats[] = 'ventilation à revoir';
    if ($t['mode'] === 'comptant') $etats[] = 'comptant';
    $cat = (int)$t['ventilee'] === 1 ? 'Ventilée' : ($t['cat'] ?? (NATURES[$t['nature']] ?? ''));
    return '<li><a class="tx" href="/transaction/' . (int)$t['id'] . '"><span class="tx-g"><span class="tx-m">' . e($t['marchand'] ?: $t['marchand_brut'] ?: 'Sans nom') . '</span>'
        . '<span class="tx-s">' . e(date_courte($j) . ' · ' . $cat . ($t['compte'] ? ' · ' . $t['compte'] : '')) . ($etats ? ' · <em>' . e(implode(', ', $etats)) . '</em>' : '') . '</span></span>'
        . '<span class="tx-d' . ((int)$t['montant_cents'] > 0 ? ' plus' : '') . '">' . e(montant_format((int)$t['montant_cents'], true)) . '</span></a></li>';
}

/** Courbe SVG du solde projeté d'ici la prochaine entrée (rendue par PHP, aucune bibliothèque). */
function svg_projection(array $points, int $zone): string
{
    $n = count($points);
    if ($n < 2) return ''; // technique
    $w = 326; $h = 120; $mx = 8; $my = 14; // technique : dimensions du dessin
    $vals = array_column($points, 'solde');
    $lo = min(min($vals), $zone, 0); $hi = max(max($vals), $zone);
    if ($hi === $lo) $hi = $lo + 100;
    $x = fn($i) => $mx + ($w - 2 * $mx) * $i / max(1, $n - 1); // technique
    $y = fn($v) => $my + ($h - 2 * $my) * ($hi - $v) / ($hi - $lo); // technique
    $pts = [];
    foreach ($points as $i => $p) $pts[] = round($x($i), 1) . ',' . round($y($p['solde']), 1);
    $min = min($vals); $iMin = array_search($min, $vals, true);
    $label = 'Solde projeté de ' . montant_court($vals[0]) . ' aujourd\'hui à ' . montant_court(end($vals)) . ', point le plus bas ' . montant_court($min) . ' le ' . date_courte($points[$iMin]['jour']);
    return '<svg class="projection" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($label) . '">'
        . '<line class="zone" x1="' . $mx . '" x2="' . ($w - $mx) . '" y1="' . round($y($zone), 1) . '" y2="' . round($y($zone), 1) . '"/>'
        . ($lo < 0 ? '<line class="zero" x1="' . $mx . '" x2="' . ($w - $mx) . '" y1="' . round($y(0), 1) . '" y2="' . round($y(0), 1) . '"/>' : '')
        . '<polyline points="' . implode(' ', $pts) . '"/>'
        . '<circle cx="' . round($x($iMin), 1) . '" cy="' . round($y($min), 1) . '" r="4"/></svg>';
}

function periode_demandee(): string
{
    $p = (string)($_GET['mois'] ?? '');
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : periode_mois(aujourdhui());
}

function nav_mois(string $url, string $p): string
{
    $sep = str_contains($url, '?') ? '&amp;' : '?'; // l'adresse peut déjà porter la vue (/mois?vue=flux)
    return '<nav class="nav-mois"><a href="' . e($url) . $sep . 'mois=' . e(periode_precedente($p)) . '" aria-label="Mois précédent">' . icone('retour') . '</a><strong>' . e(nom_periode($p)) . '</strong>'
        . ($p < periode_mois(aujourdhui()) ? '<a class="suivant" href="' . e($url) . $sep . 'mois=' . e(periode_suivante($p)) . '" aria-label="Mois suivant">' . icone('retour') . '</a>' : '<span></span>') . '</nav>';
}

/**
 * Champ de formulaire : « <label>Libellé <input ...></label> » (R-37). Le libellé est un texte du code (jamais une donnée).
 * $attr garde l'ordre des attributs : les clés « name » et « value » y marquent leur place (sinon : name en premier, value en dernier);
 * true : attribut sans valeur (required); false : attribut absent (« value » => false : aucun attribut value).
 */
function champ(string $libelle, string $nom, string $valeur, array $attr = []): string
{
    if (!array_key_exists('name', $attr)) $attr = ['name' => true] + $attr;
    if (!array_key_exists('value', $attr)) $attr['value'] = true;
    $h = '';
    foreach ($attr as $k => $v) {
        if ($v === false || $v === null) continue;
        $h .= match (true) { $k === 'name' => ' name="' . e($nom) . '"', $k === 'value' => ' value="' . e($valeur) . '"', $v === true => ' ' . $k, default => ' ' . $k . '="' . e((string)$v) . '"' };
    }
    return '<label>' . $libelle . ' <input' . $h . '></label>';
}

/** Pastille de la couleur d'une catégorie (posée en CSSOM par app.js, la CSP refuse les attributs style). Rien si la couleur n'est pas valide. */
function pastille(string $couleur): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $couleur) ? '<span class="pastille" data-couleur="' . e($couleur) . '"></span>' : '';
}

/** Champ caché. */
function cache(string $nom, string $valeur): string { return '<input type="hidden" name="' . e($nom) . '" value="' . e($valeur) . '">'; }

/** Case à cocher dans son libellé (valeur 1). */
function case_cocher(string $nom, string $libelle, bool $coche): string
{
    return '<label class="case"><input type="checkbox" name="' . e($nom) . '" value="1"' . ($coche ? ' checked' : '') . '> ' . $libelle . '</label>';
}

/** Options d'une liste : clé => libellé, $choisi coché. */
function options(array $choix, string $choisi): string
{
    return implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($choisi === (string)$k ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($choix), $choix));
}
