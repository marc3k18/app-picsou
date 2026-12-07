<?php
declare(strict_types=1);
/* Administration : tous les réglages, rien de codé en dur. Chaque changement est validé, montré avec son effet, puis journalisé. */

$pagesAdmin = ['reglages' => 'Seuils et réglages', 'enveloppes' => 'Enveloppes et catégories', 'budget' => 'Budget', 'comptes' => 'Comptes', 'regles' => 'Règles de classement',
    'recurrences' => 'Récurrences', 'donnees' => 'Synchro et données', 'securite' => 'Sécurité'];

// Bornes de saisie d'une récurrence (R-20) : un mois au plus de fenêtre, cinq fois le montant au plus d'écart.
const RECURRENCE_FENETRE_MAX = 31; // technique : jours d'un mois
const RECURRENCE_TOLERANCE_MAX = 500; // technique : pourcentage

function admin_page(string $titre, string $h): never { page($titre, entete_page($titre, 'Réglages', '/admin') . $h, 'plus'); }
function val_montant_texte(int $c): string { return str_replace(["\u{202F}$", "\u{202F}"], ['', ' '], montant_format($c)); }

if ($chemin === '/admin' && $methode === 'GET') {
    $h = entete_page('Réglages') . '<ul class="menu">';
    foreach ($pagesAdmin as $k => $l) $h .= '<li><a href="/admin/' . $k . '">' . e($l) . '</a></li>';
    page('Réglages', $h . '</ul>', 'plus');
}

/* ---------------------------------------------------------------- Réglages */

function reglage_affiche(array $r, string $v): string
{
    return match ($r['type']) { 'montant' => montant_format((int)$v), 'bool' => $v === '1' ? 'oui' : 'non', 'pourcent' => $v . ' %', default => $v };
}

if ($chemin === '/admin/reglages' && $methode === 'GET') {
    // Les réglages techniques sont à part (R-27) : la page normale ne garde que ceux qu'on change vraiment.
    $avance = ($_GET['avance'] ?? '') === '1';
    $rows = q('SELECT * FROM reglages WHERE avance = ? ORDER BY groupe, ordre', [$avance ? 1 : 0])->fetchAll();
    $h = $avance ? '<p class="carte petit">Réglages avancés : techniques, rarement utiles. <a href="/admin/reglages">Retour aux réglages courants</a></p>' : ''; $g = null;
    foreach ($rows as $r) {
        if ($r['groupe'] !== $g) { $h .= ($g === null ? '' : '</section>') . '<section class="carte"><h2>' . e($r['groupe']) . '</h2>'; $g = $r['groupe']; }
        $h .= bloc_reglage($r);
    }
    if (!$avance) $h .= '</section><p class="carte"><a href="/admin/reglages?avance=1">Réglages avancés</a></p><section>';
    admin_page($avance ? 'Réglages avancés' : 'Seuils et réglages', $h . '</section>');
}

if ($chemin === '/admin/reglage' && $methode === 'POST') {
    $r = q('SELECT * FROM reglages WHERE cle = ?', [(string)($_POST['cle'] ?? '')])->fetch();
    if (!$r) refuser(404, 'Réglage inconnu.');
    $retour = '/admin/reglages' . ((int)$r['avance'] ? '?avance=1' : ''); // R-27 : on revient à la bonne liste
    try { $nv = reglage_valider($r, (string)($_POST['valeur'] ?? '')); }
    catch (InvalidArgumentException $ex) { flash($r['libelle'] . ' : ' . $ex->getMessage() . ' Rien n\'a changé.'); rediriger($retour); }
    if (($_POST['etape'] ?? '') === 'apercu') {
        $h = '<section class="carte"><h2>' . e($r['libelle']) . '</h2><p>' . e(reglage_affiche($r, $r['valeur'])) . ' devient <strong>' . e(reglage_affiche($r, $nv)) . '</strong>.</p><p>' . e(effet_reglage($r['cle'], $nv)) . '</p>'
            . form_post('/admin/reglage', '<input type="hidden" name="cle" value="' . e($r['cle']) . '"><input type="hidden" name="etape" value="appliquer"><input type="hidden" name="valeur" value="' . e($r['type'] === 'montant' ? val_montant_texte((int)$nv) : $nv) . '"><div class="boutons"><button class="bouton">Appliquer</button><a class="bouton secondaire" href="' . e($retour) . '">Annuler</a></div>') . '</section>';
        admin_page('Confirmer le changement', $h);
    }
    q('UPDATE reglages SET valeur = ?, modifie_le = ? WHERE cle = ?', [$nv, maintenant_utc(), $r['cle']]);
    journaliser('réglage', $r['cle'], $r['valeur'], $nv);
    flash($r['libelle'] . ' : ' . reglage_affiche($r, $nv) . '.');
    rediriger($retour);
}

/* ---------------------------------------------------------------- Enveloppes et catégories */

if ($chemin === '/admin/enveloppes' && $methode === 'GET') {
    $per = periode_mois(aujourdhui());
    $envs = []; foreach (q('SELECT * FROM enveloppes')->fetchAll() as $e) $envs[(int)$e['categorie_id']] = $e;
    $groupes = ['enveloppe' => 'Enveloppe', 'fixe' => 'Compte fixe', 'dette' => 'Dette', 'variable' => 'Variable', 'epargne' => 'Épargne', 'revenu' => 'Revenu'];
    $h = '';
    foreach (categories(true) as $id => $c) {
        $e = $envs[$id] ?? null;
        $gs = implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($c['groupe'] === $k ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($groupes), $groupes));
        $montant = $e ? budget_de($id, $e['periode'] === 'annee' ? periode_annee(aujourdhui()) : $per) : 0;
        $h .= '<details class="carte' . ($c['archive'] ? ' ancienne' : '') . '"><summary><span class="pastille" data-couleur="' . e($c['couleur']) . '"></span>' . e($c['nom']) . ' <span class="petit">' . e($groupes[$c['groupe']]) . ($e ? ', ' . e(montant_format($montant)) . ($e['periode'] === 'annee' ? ' par année' : ' par mois') : '') . ($c['archive'] ? ', archivée' : '') . '</span></summary>'
            . form_post('/admin/categorie', '<input type="hidden" name="id" value="' . $id . '"><label>Nom <input name="nom" value="' . e($c['nom']) . '" maxlength="60" required></label><label>Groupe <select name="groupe">' . $gs . '</select></label>'
                . '<label>Couleur <input type="color" name="couleur" value="' . e($c['couleur']) . '"></label><label>Ordre <input name="ordre" inputmode="numeric" value="' . (int)$c['ordre'] . '"></label>'
                . '<fieldset><legend>Si c\'est une enveloppe</legend><label>Montant <input name="montant" inputmode="decimal" value="' . e(val_montant_texte($montant)) . '"></label>'
                . '<label>Période <select name="periode"><option value="mois"' . (($e['periode'] ?? 'mois') === 'mois' ? ' selected' : '') . '>par mois</option><option value="annee"' . (($e['periode'] ?? '') === 'annee' ? ' selected' : '') . '>par année</option></select></label>'
                . '<label class="case"><input type="checkbox" name="report" value="1"' . (($e['report'] ?? 1) ? ' checked' : '') . '> Reporter le surplus ou le dépassement</label></fieldset>'
                . '<label class="case"><input type="checkbox" name="archive" value="1"' . ($c['archive'] ? ' checked' : '') . '> Archivée</label><button class="bouton">Enregistrer</button>') . '</details>';
    }
    $gs = implode('', array_map(fn($k, $l) => '<option value="' . $k . '">' . e($l) . '</option>', array_keys($groupes), $groupes));
    $h .= '<details class="carte"><summary>Nouvelle catégorie ou enveloppe</summary>' . form_post('/admin/categorie', '<input type="hidden" name="id" value="0"><label>Nom <input name="nom" maxlength="60" required></label><label>Groupe <select name="groupe">' . $gs . '</select></label><label>Couleur <input type="color" name="couleur" value="#5B6474"></label><label>Ordre <input name="ordre" inputmode="numeric" value="' . (int)env('ORDRE_NOUVEAU', '900') . '"></label><label>Montant (enveloppe) <input name="montant" inputmode="decimal"></label><label>Période <select name="periode"><option value="mois">par mois</option><option value="annee">par année</option></select></label><label class="case"><input type="checkbox" name="report" value="1" checked> Reporter</label><button class="bouton">Créer</button>') . '</details>';
    admin_page('Enveloppes et catégories', $h);
}

if ($chemin === '/admin/categorie' && $methode === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $nom = mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 60);
    $groupe = (string)($_POST['groupe'] ?? '');
    $couleur = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['couleur'] ?? '')) ? $_POST['couleur'] : '#5B6474';
    try {
        if ($nom === '' || !in_array($groupe, ['revenu', 'fixe', 'dette', 'enveloppe', 'variable', 'epargne'], true)) throw new InvalidArgumentException('Nom ou groupe invalide.');
        $montant = lire_montant('montant', false) ?? 0;
        $periode = ($_POST['periode'] ?? 'mois') === 'annee' ? 'annee' : 'mois';
        transaction(function () use ($id, $nom, $groupe, $couleur, $montant, $periode) {
            $ordre = (int)($_POST['ordre'] ?? 0);
            if ($id) {
                $avant = q('SELECT * FROM categories WHERE id = ?', [$id])->fetch();
                q('UPDATE categories SET nom = ?, groupe = ?, couleur = ?, ordre = ?, archive = ? WHERE id = ?', [$nom, $groupe, $couleur, $ordre, empty($_POST['archive']) ? 0 : 1, $id]);
                journaliser('catégorie', $nom, $avant, array_diff_key($_POST, ['_csrf' => 1]));
            } else {
                q('INSERT INTO categories (nom, groupe, couleur, ordre) VALUES (?, ?, ?, ?)', [$nom, $groupe, $couleur, $ordre]);
                $id = (int)db()->lastInsertId();
                journaliser('catégorie créée', $nom);
            }
            if ($groupe === 'enveloppe') {
                q('INSERT INTO enveloppes (categorie_id, periode, report) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE periode = VALUES(periode), report = VALUES(report)', [$id, $periode, empty($_POST['report']) ? 0 : 1]);
                $per = $periode === 'annee' ? periode_annee(aujourdhui()) : periode_mois(aujourdhui());
                enregistrer_budget($id, $per, $montant, "$nom, $per");
            }
        });
        flash('Enregistré.');
    } catch (InvalidArgumentException | PDOException $ex) { flash('Non enregistré : ' . ($ex instanceof PDOException ? 'ce nom existe déjà ?' : $ex->getMessage())); }
    rediriger('/admin/enveloppes');
}

/* ---------------------------------------------------------------- Budget par mois */

if ($chemin === '/admin/budget' && $methode === 'GET') {
    $p = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['mois'] ?? '')) ? $_GET['mois'] : periode_mois(aujourdhui());
    $h = nav_mois('/admin/budget', $p) . '<p class="petit carte">Le budget d\'un mois sans montant reprend celui du mois précédent. C\'est la seule source du prévu. Seules les enveloppes ont un budget.</p>';
    $champs = '';
    $envs = array_column(enveloppes_liste(), null, 'id');
    foreach (categories() as $id => $c) {
        if (!isset($envs[$id])) continue; // R-15 (option A) : le budget ne sert qu'aux enveloppes
        $existe = q('SELECT montant_cents FROM budget WHERE categorie_id = ? AND periode = ?', [$id, $p])->fetchColumn();
        $champs .= '<label>' . e($c['nom']) . ($existe === false ? ' <span class="petit">(repris)</span>' : '') . ' <input name="budget[' . $id . ']" inputmode="decimal" value="' . e(val_montant_texte(budget_de($id, $p))) . '"></label>';
    }
    $h .= form_post('/admin/budget', '<input type="hidden" name="mois" value="' . e($p) . '"><section class="carte">' . $champs . '</section><button class="bouton large">Enregistrer le budget de ' . e(nom_periode($p)) . '</button>');
    admin_page('Budget', $h);
}

if ($chemin === '/admin/budget' && $methode === 'POST') {
    $p = (string)($_POST['mois'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p)) refuser(400, 'Mois invalide.');
    $cats = categories();
    $envs = array_column(enveloppes_liste(), null, 'id');
    try {
        transaction(function () use ($p, $cats, $envs) {
            foreach ((array)($_POST['budget'] ?? []) as $id => $v) {
                if (!isset($cats[(int)$id]) || !isset($envs[(int)$id])) continue;
                enregistrer_budget((int)$id, $p, montant_parse((string)$v) ?? 0, $cats[(int)$id]['nom'] . ", $p");
            }
        });
        flash('Budget de ' . nom_periode($p) . ' enregistré.');
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    rediriger('/admin/budget?mois=' . $p);
}

/* ---------------------------------------------------------------- Comptes */

if ($chemin === '/admin/comptes' && $methode === 'GET') {
    // Une liste (R-28) : nom, type, solde, état. Chaque ligne mène à la page du compte.
    $soldes = soldes_actuels();
    $h = '<ul class="liste carte">';
    foreach (comptes(true) as $c) {
        $st = $soldes[(int)$c['id']] ?? null;
        $etat = $st === null || $st['solde'] === null ? 'aucun solde' : ($st['concilie'] ? 'concilié' : $st['raison']);
        $h .= '<li><a class="tx" href="/admin/compte/' . (int)$c['id'] . '"><span class="tx-g"><span class="tx-m">' . e($c['nom']) . '</span>'
            . '<span class="tx-s">' . e(TYPES_COMPTE[$c['type']] . ($c['derniers4'] ? ', ' . $c['derniers4'] : '') . ($c['archive'] ? ', archivé' : '') . ', ' . $etat) . '</span></span>'
            . '<span class="tx-d">' . ($st === null || $st['solde'] === null ? '' : e(montant_format((int)$st['solde']))) . '</span></a></li>';
    }
    $h .= '</ul><details class="carte"><summary>Nouveau compte</summary>' . form_post('/admin/compte', form_compte(null)) . '</details>';
    admin_page('Comptes', $h);
}

if (preg_match('#^/admin/compte/(\d+)$#', $chemin, $mm) && $methode === 'GET') {
    $c = comptes(true)[(int)$mm[1]] ?? null;
    if (!$c) refuser(404, 'Compte introuvable.');
    $st = soldes_actuels()[(int)$c['id']] ?? null;
    $etat = $st === null || $st['solde'] === null ? 'aucun solde' : montant_format((int)$st['solde']) . ($st['concilie'] ? ', concilié' : ', ' . $st['raison']);
    // En haut, l'action fréquente; en dessous, les propriétés repliées.
    $h = '<p class="carte">' . e(TYPES_COMPTE[$c['type']] . ($c['derniers4'] ? ', ' . $c['derniers4'] : '') . ' : ' . $etat) . '</p>'
        . '<section class="carte" id="solde">' . ($c['type'] === 'placement' ? form_post('/admin/releve', form_releve($c)) : form_post('/admin/solde', form_solde_vu($c))) . '</section>'
        . '<details class="carte"><summary>Propriétés du compte</summary>' . form_post('/admin/compte', form_compte($c)) . '</details>';
    page($c['nom'], entete_page($c['nom'], 'Comptes', '/admin/comptes') . $h, 'plus');
}

if ($chemin === '/admin/compte' && $methode === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        $nom = mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 80);
        $type = (string)($_POST['type'] ?? '');
        if ($nom === '' || !isset(TYPES_COMPTE[$type])) throw new InvalidArgumentException('Nom ou type invalide.');
        $d4 = trim((string)($_POST['derniers4'] ?? ''));
        if ($d4 !== '' && !preg_match('/^\d{4}$/', $d4)) throw new InvalidArgumentException('Seulement les 4 derniers chiffres.');
        $hid = trim((string)($_POST['hunch_id'] ?? ''));
        if ($hid !== '' && !preg_match('/^[A-Za-z0-9_:.\-]{1,80}$/', $hid)) throw new InvalidArgumentException('Identifiant Hunch invalide.');
        $taux = trim((string)($_POST['taux'] ?? ''));
        $tauxPb = $taux === '' ? null : montant_parse($taux); // même format que les montants : 19,99 devient 1999 points de base
        $min = lire_montant('minimum', false);
        $jour = trim((string)($_POST['jour'] ?? ''));
        $jour = $jour === '' ? null : max(1, min((int)$jour, (int)env('JOUR_MAX', '31')));
        $regime = mb_substr(trim((string)($_POST['regime'] ?? '')), 0, 12);
        $cible = lire_montant('cible', false);
        $cibleDate = trim((string)($_POST['cible_date'] ?? ''));
        if ($cibleDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cibleDate)) throw new InvalidArgumentException('Date de l\'objectif invalide.');
        if (($cible !== null || $cibleDate !== '') && $type !== 'epargne') throw new InvalidArgumentException('Un objectif ne se met que sur un compte d\'épargne.');
        $vals = [$nom, mb_substr(trim((string)($_POST['institution'] ?? '')), 0, 60), $type, $d4 ?: null, $hid ?: null, empty($_POST['inclus']) ? 0 : 1, empty($_POST['suivi']) ? 0 : 1, (int)($_POST['ordre'] ?? 0), $tauxPb, $min, $jour, empty($_POST['archive']) ? 0 : 1];
        if ($id) {
            $avant = q('SELECT * FROM comptes WHERE id = ?', [$id])->fetch();
            q('UPDATE comptes SET nom = ?, institution = ?, type = ?, derniers4 = ?, hunch_id = ?, inclus_disponible = ?, suivi = ?, ordre = ?, dette_taux_pb = ?, dette_min_cents = ?, dette_jour = ?, archive = ?, regime = ? WHERE id = ?', [...$vals, $regime ?: null, $id]);
            journaliser('compte', $nom, $avant, $vals);
        } else {
            q('INSERT INTO comptes (nom, institution, type, derniers4, hunch_id, inclus_disponible, suivi, ordre, dette_taux_pb, dette_min_cents, dette_jour, archive, regime) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, $regime ?: null]);
            $id = (int)db()->lastInsertId();
            journaliser('compte créé', $nom);
        }
        q('UPDATE comptes SET cible_cents = ?, cible_date = ? WHERE id = ?', [$cible, $cibleDate ?: null, $id]);
        flash('Compte enregistré.');
    } catch (InvalidArgumentException | PDOException $ex) { flash('Non enregistré : ' . ($ex instanceof PDOException ? 'identifiant Hunch déjà utilisé ?' : $ex->getMessage())); }
    rediriger('/admin/comptes');
}

if ($chemin === '/admin/solde' && $methode === 'POST') {
    try {
        $id = (int)($_POST['compte'] ?? 0);
        $cents = montant_parse_signe((string)($_POST['solde'] ?? ''));
        if ($cents === null) throw new InvalidArgumentException('Montant requis.');
        $date = (string)($_POST['date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > aujourdhui()) throw new InvalidArgumentException('Date invalide.');
        d($date);
        $r = enregistrer_solde_vu($id, $cents, $date);
        flash($r['depart'] ? 'Point de départ enregistré.' : ($r['concilie'] ? 'Concilié : le calcul arrive au même solde que la banque.' : 'Écart de ' . montant_format($r['ecart']) . ' : il manque une transaction ou il y en a une de trop.'));
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    catch (Throwable $ex) { error_log('Picsou admin : ' . $ex::class . ' : ' . $ex->getMessage()); flash('Non enregistré : date ou montant invalide.'); }
    rediriger('/admin/comptes');
}

if ($chemin === '/admin/releve' && $methode === 'POST') {
    try {
        $jour = function (string $k, bool $req): ?string {
            $v = trim((string)($_POST[$k] ?? ''));
            if ($v === '' && !$req) return null;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || $v > aujourdhui()) throw new InvalidArgumentException('Date invalide.');
            d($v); return $v;
        };
        $mt = fn(string $k) => montant_parse_signe((string)($_POST[$k] ?? ''));
        $taux = [];
        foreach (['t_periode' => 'Période du relevé', 't_12' => '12 derniers mois', 't_ouverture' => 'Depuis l\'ouverture'] as $k => $l) {
            $v = $mt($k);
            if ($v !== null) $taux[] = ['periode' => $l, 'pc' => $v, 'methode' => 'publié sur le relevé'];
        }
        $fin = $mt('fin');
        if ($fin === null) throw new InvalidArgumentException('La valeur à la fin est obligatoire.');
        $du = $jour('du', false); $au = $jour('au', true);
        if ($du !== null && $du > $au) throw new InvalidArgumentException('Période à l\'envers.');
        releve_enregistrer((int)($_POST['compte'] ?? 0), ['date_debut' => $du, 'date_fin' => $au, 'valeur_debut' => $mt('debut'), 'cotisations' => $mt('cotisations'),
            'retraits' => $mt('retraits'), 'valeur_fin' => $fin, 'cout' => $mt('cout'), 'taux' => $taux, 'source' => 'relevé saisi dans Administration']);
        flash('Relevé ajouté.');
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    catch (Throwable $ex) { error_log('Picsou admin : ' . $ex::class . ' : ' . $ex->getMessage()); flash('Non enregistré : date ou montant invalide.'); }
    rediriger('/admin/comptes');
}

/* ---------------------------------------------------------------- Règles */

if ($chemin === '/admin/regles' && $methode === 'GET') {
    $h = '<p class="petit carte">Les libellés de la banque sont des données : une règle ne fait que comparer du texte.</p>';
    foreach (q('SELECT r.*, c.nom cat FROM regles r LEFT JOIN categories c ON c.id = r.categorie_id ORDER BY r.priorite, r.id')->fetchAll() as $r) {
        $h .= '<details class="carte' . ($r['actif'] ? '' : ' ancienne') . '"><summary>' . e($r['nom']) . ' <span class="petit">' . e($r['marchand_contient'] === '' && $r['categorie_hunch'] !== null ? 'Hunch : ' . $r['categorie_hunch'] : '« ' . $r['marchand_contient'] . ' »') . ' : ' . e($r['action'] === 'categorie' ? ($r['cat'] ?? '?') : ($r['action'] === 'demander' ? 'demander' : ($r['action'] === 'externe' ? 'compte non suivi' : (NATURES[$r['nature']] ?? '')))) . ($r['actif'] ? '' : ', inactive') . '</span></summary>' . form_post('/admin/regle', form_regle($r)) . '</details>';
    }
    $h .= '<details class="carte"><summary>Nouvelle règle</summary>' . form_post('/admin/regle', form_regle(null)) . '</details>';
    admin_page('Règles de classement', $h);
}

if ($chemin === '/admin/regle' && $methode === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['categorie', 'demander', 'nature', 'externe'], true)) throw new InvalidArgumentException('Action invalide.');
        $cat = ($_POST['categorie'] ?? '') === '' ? null : (int)$_POST['categorie'];
        $nat = isset(NATURES[$_POST['nature'] ?? '']) ? $_POST['nature'] : null;
        if ($action === 'categorie' && !$cat) throw new InvalidArgumentException('Choisis une catégorie.');
        if ($cat !== null && !isset(categories(true)[$cat])) throw new InvalidArgumentException('Catégorie inconnue.');
        if (($_POST['compte'] ?? '') !== '' && !isset(comptes(true)[(int)$_POST['compte']])) throw new InvalidArgumentException('Compte inconnu.');
        if ($action === 'nature' && !$nat) throw new InvalidArgumentException('Choisis un type.');
        $ch = trim((string)($_POST['categorie_hunch'] ?? ''));
        if ($ch !== '' && !in_array($ch, categories_hunch(), true)) throw new InvalidArgumentException('Catégorie Hunch inconnue.');
        if (trim((string)($_POST['motif'] ?? '')) === '' && $ch === '') throw new InvalidArgumentException('Donne un texte du marchand ou une catégorie Hunch : sinon la règle ne classe rien.');
        $vals = [mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 80) ?: 'Règle', mb_substr(trim((string)($_POST['motif'] ?? '')), 0, 80), lire_montant('min', false), lire_montant('max', false),
            ($_POST['compte'] ?? '') === '' ? null : (int)$_POST['compte'], $action, $cat, $nat, (int)($_POST['priorite'] ?? 0), empty($_POST['actif']) ? 0 : 1];
        $vals[] = $ch === '' ? null : mb_substr($ch, 0, 80);
        if ($id) q('UPDATE regles SET nom = ?, marchand_contient = ?, montant_min_cents = ?, montant_max_cents = ?, compte_id = ?, action = ?, categorie_id = ?, nature = ?, priorite = ?, actif = ?, categorie_hunch = ? WHERE id = ?', [...$vals, $id]);
        else q('INSERT INTO regles (nom, marchand_contient, montant_min_cents, montant_max_cents, compte_id, action, categorie_id, nature, priorite, actif, categorie_hunch) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $vals);
        journaliser('règle', $vals[0], null, $vals);
        flash('Règle enregistrée. Elle s\'applique aux prochains imports.');
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    rediriger('/admin/regles');
}

/* ---------------------------------------------------------------- Récurrences */

if ($chemin === '/admin/recurrences' && $methode === 'GET') {
    $freqs = FREQUENCES;
    $h = '<p class="petit carte">« Payé avec » : une sortie payée par carte de crédit ne baisse pas le disponible du jour. Une entrée d\'argent sert à trouver la prochaine entrée.</p>';
    foreach (recurrences(false) as $r) $h .= '<details class="carte' . ($r['actif'] ? '' : ' ancienne') . '" id="r' . (int)$r['id'] . '"><summary>' . e($r['nom']) . ' <span class="petit">' . e(($r['sens'] === 'entree' ? '+' : '-') . montant_format((int)$r['montant_cents']) . ', ' . $freqs[$r['frequence']] . ($r['source'] === 'detectee' ? ', détectée : à vérifier' : '')) . '</span></summary>' . form_post('/admin/recurrence', form_recurrence($r)) . '</details>';
    $h .= '<details class="carte"><summary>Nouvelle récurrence</summary>' . form_post('/admin/recurrence', form_recurrence(null)) . '</details>';
    // Détection : marchands vus au moins N fois à intervalle régulier, pas encore suivis.
    $min = reglage('recurrence_detection_min');
    $cands = q("SELECT marchand, GROUP_CONCAT(date_tx ORDER BY date_tx) jours, AVG(montant_cents) moy, COUNT(*) n FROM transactions WHERE source <> 'manuelle' AND etat_vie = 'active' AND etat_banque = 'comptee'
                AND nature IN ('depense','revenu') AND date_tx >= ? GROUP BY marchand HAVING n >= ? ORDER BY n DESC LIMIT 50", [jour_plus(aujourdhui(), -(int)env('DETECTION_JOURS', '400')), $min])->fetchAll();
    $suivis = array_map(fn($r) => marchand_norme($r['motif']), recurrences(false));
    $prop = '';
    foreach ($cands as $c) {
        $f = deviner_frequence(explode(',', $c['jours']), $min, reglage('recurrence_fenetre_jours'));
        if (!$f) continue;
        $mn = marchand_norme($c['marchand']);
        foreach ($suivis as $s) if ($s !== '' && str_contains($mn, $s)) continue 2; // technique
        $jours = explode(',', $c['jours']);
        $prop .= '<li>' . form_post('/admin/recurrence', '<input type="hidden" name="id" value="0"><input type="hidden" name="nom" value="' . e(mb_substr($c['marchand'], 0, 80)) . '"><input type="hidden" name="motif" value="' . e(mb_substr($mn, 0, 80)) . '"><input type="hidden" name="sens" value="' . ((int)$c['moy'] < 0 ? 'sortie' : 'entree') . '"><input type="hidden" name="frequence" value="' . $f . '"><input type="hidden" name="date_ref" value="' . e(end($jours)) . '"><input type="hidden" name="montant" value="' . e(val_montant_texte(abs((int)round((float)$c['moy'])))) . '"><input type="hidden" name="type" value="fixe"><input type="hidden" name="actif" value="1"><input type="hidden" name="source" value="detectee">'
            . '<span>' . e($c['marchand'] . ' : ' . $freqs[$f] . ', environ ' . montant_format(abs((int)round((float)$c['moy'])))) . '</span> <button class="bouton secondaire">Accepter</button>') . '</li>';
    }
    if ($prop) $h .= '<section class="carte"><h2>Détectées dans l\'historique</h2><ul class="simple">' . $prop . '</ul></section>';
    admin_page('Récurrences', $h);
}

if ($chemin === '/admin/recurrence' && $methode === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        $f = (string)($_POST['frequence'] ?? '');
        if (!in_array($f, ['semaine', 'deux_semaines', 'mois', 'trois_mois', 'annee'], true)) throw new InvalidArgumentException('Fréquence invalide.');
        $j = (string)($_POST['date_ref'] ?? ''); d($j);
        $fen = trim((string)($_POST['fenetre'] ?? '')); $tol = trim((string)($_POST['tolerance'] ?? ''));
        $vCompte = ($_POST['compte'] ?? '') === '' ? null : (int)$_POST['compte'];
        $vCat = ($_POST['categorie'] ?? '') === '' ? null : (int)$_POST['categorie'];
        $vals = [mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 80), mb_substr(trim((string)($_POST['motif'] ?? '')), 0, 80), ($_POST['sens'] ?? '') === 'entree' ? 'entree' : 'sortie', $f, $j, lire_montant('montant'),
            ($_POST['type'] ?? '') === 'variable' ? 'variable' : 'fixe', $tol === '' ? null : (int)$tol * 100, $fen === '' ? null : (int)$fen,
            $vCompte, $vCat, empty($_POST['actif']) ? 0 : 1, ($_POST['source'] ?? '') === 'detectee' ? 'detectee' : 'manuelle'];
        if ($vals[0] === '' || $vals[1] === '') throw new InvalidArgumentException('Nom et marchand requis.');
        if ($vCompte !== null && !isset(comptes(true)[$vCompte])) throw new InvalidArgumentException('Compte inconnu.');
        if ($vCat !== null && !isset(categories(true)[$vCat])) throw new InvalidArgumentException('Catégorie inconnue.');
        if ($fen !== '' && (!ctype_digit($fen) || (int)$fen > RECURRENCE_FENETRE_MAX)) throw new InvalidArgumentException('Fenêtre : de 0 à ' . RECURRENCE_FENETRE_MAX . ' jours.');
        if ($tol !== '' && (!ctype_digit($tol) || (int)$tol > RECURRENCE_TOLERANCE_MAX)) throw new InvalidArgumentException('Tolérance : de 0 à ' . RECURRENCE_TOLERANCE_MAX . ' %.');
        if ($id) {
            $vals[12] = 'manuelle'; // revue par Marc // technique
            q('UPDATE recurrences SET nom = ?, motif = ?, sens = ?, frequence = ?, date_ref = ?, montant_cents = ?, type = ?, tolerance_pb = ?, fenetre_jours = ?, compte_id = ?, categorie_id = ?, actif = ?, source = ? WHERE id = ?', [...$vals, $id]);
        } else {
            q('INSERT INTO recurrences (nom, motif, sens, frequence, date_ref, montant_cents, type, tolerance_pb, fenetre_jours, compte_id, categorie_id, actif, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $vals);
        }
        journaliser('récurrence', $vals[0], null, $vals);
        flash('Récurrence enregistrée.');
    } catch (InvalidArgumentException $ex) { flash('Non enregistré : ' . $ex->getMessage()); }
    catch (Throwable $ex) { error_log('Picsou admin : ' . $ex::class . ' : ' . $ex->getMessage()); flash('Non enregistré : données invalides.'); }
    rediriger('/admin/recurrences');
}

/* ---------------------------------------------------------------- Sécurité (reconfirmation exigée) */

if ($chemin === '/reconfirmer' && $methode === 'GET') {
    $h = '<section class="carte"><p>Confirme que c\'est bien toi avant de changer la sécurité.</p><button type="button" class="bouton large" data-cle="reconfirmer">' . icone('cle') . ' Confirmer avec ma clé d\'accès</button><p class="erreur" data-message hidden></p>'
        . '<details><summary>Avec le mot de passe de secours</summary>' . form_post('/reconfirmer', '<label>Mot de passe <input type="password" name="mdp" autocomplete="current-password" required></label><button class="bouton">Confirmer</button>') . '</details></section>';
    page('Reconfirmer', entete_page('Reconfirmer', '', '/admin') . $h, 'plus', ['page' => 'connexion']);
}
if ($chemin === '/reconfirmer' && $methode === 'POST') {
    if (delai_connexion() > 0) { flash('Trop d\'essais manqués. Attends un peu.'); rediriger('/reconfirmer'); }
    $hash = q('SELECT mdp_hash FROM usager WHERE id = 1')->fetchColumn();
    $ok = is_string($hash) && password_verify((string)($_POST['mdp'] ?? ''), $hash);
    noter_tentative('reconfirmer', $ok);
    if (!$ok) { flash('Mot de passe refusé.'); rediriger('/reconfirmer'); }
    $_SESSION['auth_le'] = time();
    rediriger('/admin/securite');
}
if ($chemin === '/reconfirmer/cle/options' && $methode === 'POST') json_sortie(wa_reauth_options());
if ($chemin === '/reconfirmer/cle/verifier' && $methode === 'POST') {
    try { wa_login_verify(corps_json(), 'reauth'); noter_tentative('reconfirmer', true); $_SESSION['auth_le'] = time(); json_sortie(['ok' => true, 'vers' => '/admin/securite']); }
    catch (Throwable $ex) { noter_tentative('reconfirmer', false); json_sortie(['erreur' => wa_error_message($ex)], 400); }
}

if (str_starts_with($chemin, '/admin/securite') && !auth_recente()) {
    if ($methode === 'POST' && veut_json()) json_sortie(['erreur' => 'Confirme d\'abord que c\'est toi.', 'vers' => '/reconfirmer'], 403);
    rediriger('/reconfirmer');
}

if ($chemin === '/admin/securite' && $methode === 'GET') {
    $cles = q('SELECT * FROM cles_acces ORDER BY id')->fetchAll();
    $h = '<section class="carte"><h2 class="t-ic">' . icone('cle') . 'Clés d\'accès</h2><ul class="simple">';
    foreach ($cles as $c) $h .= '<li>' . e($c['nom']) . ' <span class="petit">créée le ' . e(substr(heure_locale($c['cree_le']), 0, 10)) . ($c['utilise_le'] ? ', utilisée le ' . e(substr(heure_locale($c['utilise_le']), 0, 10)) : '') . '</span></li>';
    $h .= '</ul><label>Nom de la clé <input data-nom-cle value="Nouvelle clé" maxlength="80"></label><button type="button" class="bouton" data-cle="ajout">' . icone('cle') . ' Ajouter une clé d\'accès</button><p class="erreur" data-message hidden></p></section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('cadenas') . 'Mot de passe de secours</h2>' . form_post('/admin/securite/mdp', '<label>Nouveau mot de passe <input type="password" name="mdp" autocomplete="new-password" minlength="' . reglage('mdp_min') . '" required></label><label>Encore une fois <input type="password" name="mdp2" autocomplete="new-password" required></label><button class="bouton">Changer</button>') . '</section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('horloge') . 'Sessions</h2><p class="petit">Durée : ' . reglage('session_inactivite_h') . ' h d\'inactivité, ' . reglage('session_max_jours') . ' jours au plus (réglages, groupe Sécurité).</p>' . form_post('/admin/securite/sessions', '<button class="bouton secondaire">Fermer toutes les autres sessions</button>') . '</section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('liste') . 'Journal des connexions</h2><ul class="simple petit">';
    foreach (q('SELECT * FROM tentatives ORDER BY id DESC LIMIT ' . (int)env('JOURNAL_LIGNES', '30'))->fetchAll() as $t) $h .= '<li>' . e(substr(heure_locale($t['le']), 0, 16) . ' · ' . ['cle' => 'clé d\'accès', 'mdp' => 'mot de passe', 'inscription' => 'lien d\'inscription', 'reconfirmer' => 'reconfirmation'][$t['methode']] . ' · ' . ($t['ok'] ? 'réussie' : 'refusée') . ($t['detail'] !== '' && $t['detail'] !== null ? ' · ' . $t['detail'] : '')) . '</li>';
    $h .= '</ul></section>';
    page('Sécurité', entete_page('Sécurité', 'Administration', '/admin') . $h, 'plus', ['page' => 'connexion']);
}
if ($chemin === '/admin/securite/cle/options' && $methode === 'POST') json_sortie(wa_register_options());
if ($chemin === '/admin/securite/cle/verifier' && $methode === 'POST') {
    $in = corps_json();
    try { wa_register_verify($in, mb_substr(trim((string)($in['nom'] ?? '')), 0, 80)); journaliser('sécurité', 'clé d\'accès ajoutée'); json_sortie(['ok' => true, 'vers' => '/admin/securite']); }
    catch (Throwable $ex) { json_sortie(['erreur' => wa_error_message($ex)], 400); }
}
if ($chemin === '/admin/securite/mdp' && $methode === 'POST') {
    $mdp = (string)($_POST['mdp'] ?? '');
    if ($mdp !== (string)($_POST['mdp2'] ?? '') || mb_strlen($mdp) < reglage('mdp_min')) { flash('Mot de passe refusé : trop court ou les deux ne concordent pas.'); rediriger('/admin/securite'); }
    q('UPDATE usager SET mdp_hash = ?, session_v = session_v + 1 WHERE id = 1', [password_hash($mdp, PASSWORD_ARGON2ID)]);
    $_SESSION['sv'] = (int)q('SELECT session_v FROM usager WHERE id = 1')->fetchColumn();
    journaliser('sécurité', 'mot de passe de secours changé');
    flash('Mot de passe changé. Les autres sessions sont fermées.');
    rediriger('/admin/securite');
}
if ($chemin === '/admin/securite/sessions' && $methode === 'POST') {
    q('UPDATE usager SET session_v = session_v + 1 WHERE id = 1');
    $_SESSION['sv'] = (int)q('SELECT session_v FROM usager WHERE id = 1')->fetchColumn();
    journaliser('sécurité', 'autres sessions fermées');
    flash('Les autres sessions sont fermées.');
    rediriger('/admin/securite');
}

/* ---------------------------------------------------------------- Données */

if ($chemin === '/admin/donnees' && $methode === 'GET') {
    $h = vue_synchro() . '<section class="carte"><h2 class="t-ic">' . icone('exporter') . 'Export</h2>' . form_post('/export', '<button class="bouton secondaire">Exporter toutes les transactions (CSV)</button>') . '</section>';
    $etat = is_file('/etc/picsou/sauvegardes.json') ? file_get_contents('/etc/picsou/sauvegardes.json') : false;
    $s = $etat ? json_decode($etat, true) : null;
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('sauvegarde') . 'Sauvegardes</h2>' . (is_array($s) ? '<ul class="simple petit">' . implode('', array_map(fn($k, $v) => '<li>' . e($k . ' : ' . $v) . '</li>', array_keys($s), $s)) . '</ul>' : '<p class="petit">État inconnu : le rapport des sauvegardes n\'a pas encore été écrit.</p>') . '</section>';
    $h .= '<section class="carte"><h2 class="t-ic">' . icone('importer') . 'Imports</h2><ul class="simple">';
    foreach (q('SELECT * FROM imports ORDER BY id DESC LIMIT ' . (int)env('IMPORTS_LISTE', '20'))->fetchAll() as $i) {
        $h .= ligne_import($i);
    }
    $h .= '</ul></section><section class="carte"><h2 class="t-ic">' . icone('journal') . 'Journal des modifications</h2><ul class="simple petit">';
    foreach (q('SELECT * FROM journal_modifs ORDER BY id DESC LIMIT ' . (int)env('JOURNAL_LIGNES', '30'))->fetchAll() as $j) $h .= '<li>' . e(substr(heure_locale($j['le']), 0, 16) . ' · ' . $j['quoi'] . ' · ' . $j['objet']) . ($j['avant'] !== null || $j['apres'] !== null ? ' <span class="petit">' . e(mb_substr((string)$j['avant'], 0, 60) . ' : ' . mb_substr((string)$j['apres'], 0, 60)) . '</span>' : '') . '</li>';
    $h .= '</ul></section>';
    admin_page('Synchro et données', $h);
}

if ($chemin === '/admin/import/annuler' && $methode === 'POST') {
    if (!auth_recente()) rediriger('/reconfirmer'); // action lourde : confirmer que c'est toi (R-46)
    // D'abord l'aperçu de ce qui sera défait, ensuite seulement l'annulation (R-21).
    if (($_POST['etape'] ?? '') !== 'appliquer') {
        $id = (int)($_POST['id'] ?? 0);
        $i = q("SELECT * FROM imports WHERE id = ? AND statut = 'ok'", [$id])->fetch();
        if (!$i) { flash('Import introuvable ou déjà annulé.'); rediriger('/admin/donnees'); }
        $jum = (int)q("SELECT COUNT(*) FROM jumelages WHERE annule_le IS NULL AND cree_le >= ? AND importee_id IN (SELECT ligne_id FROM historique WHERE import_id = ? AND table_nom = 'transactions')", [$i['recu_le'], $id])->fetchColumn();
        $h = '<section class="carte"><h2>Annuler l\'import ' . $id . ' du ' . e(date_longue(substr(heure_locale($i['recu_le']), 0, 10))) . ' ?</h2>' // technique : AAAA-MM-JJ
            . '<p>' . e((int)$i['ajoutees'] . ' ligne(s) ajoutée(s) seront retirées, ' . (int)$i['mises_a_jour'] . ' modification(s) défaites, ' . $jum . ' jumelage(s) défait(s).') . '</p>'
            . '<div class="boutons">' . form_post('/admin/import/annuler', cache('id', (string)$id) . cache('etape', 'appliquer') . '<button class="bouton">Confirmer</button>')
            . '<a class="bouton secondaire" href="/admin/donnees">Garder</a></div></section>';
        admin_page('Annuler un import', $h);
    }
    try { $r = annuler_import((int)($_POST['id'] ?? 0)); flash('Import ' . $r['annule'] . ' annulé : ' . $r['lignes'] . ' changement(s) défait(s).'); }
    catch (RuntimeException $ex) { flash($ex->getMessage()); }
    rediriger('/admin/donnees');
}
