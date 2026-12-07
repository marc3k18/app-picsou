<?php
declare(strict_types=1);
/* Picsou : formulaires de l'administration, un formulaire par fonction, un champ par ligne (R-37). Le HTML produit est identique à l'avant. */

const ACTIONS_REGLE = ['categorie' => 'Mettre dans une catégorie', 'demander' => 'Me demander (à classer)', 'nature' => 'Changer le type',
    'externe' => 'Virement vers un compte non suivi (ne plus demander)'];
const FREQUENCES = ['semaine' => 'chaque semaine', 'deux_semaines' => 'aux deux semaines', 'mois' => 'chaque mois',
    'trois_mois' => 'aux trois mois', 'annee' => 'chaque année'];

/** Un réglage : valeur, description, aperçu de l'effet, retour à la valeur par défaut. */
function bloc_reglage(array $r): string
{
    $v = $r['valeur'];
    $champ = match ($r['type']) {
        'bool' => '<select name="valeur">' . options(['1' => 'oui', '0' => 'non'], $v) . '</select>',
        'choix' => '<select name="valeur">'
            . implode('', array_map(fn($c) => '<option' . ($c === $v ? ' selected' : '') . '>' . e($c) . '</option>',
                explode(',', (string)$r['choix'])))
            . '</select>',
        'montant' => '<input name="valeur" inputmode="decimal" value="' . e(val_montant_texte((int)$v)) . '">',
        default => '<input name="valeur" value="' . e($v) . '"' . ($r['type'] === 'texte' ? '' : ' inputmode="numeric"') . '>',
    };
    $defaut = $v !== $r['defaut'];
    $valDefaut = $r['type'] === 'montant' ? val_montant_texte((int)$r['defaut']) : $r['defaut'];
    return '<div class="reglage"><p><strong>' . e($r['libelle']) . '</strong> : ' . e(reglage_affiche($r, $v))
        . ($defaut ? ' <span class="petit">(défaut : ' . e(reglage_affiche($r, $r['defaut'])) . ')</span>' : '') . '</p>'
        . '<p class="petit">' . e($r['description']) . '</p>'
        . form_post('/admin/reglage', cache('cle', $r['cle']) . cache('etape', 'apercu') . $champ
            . '<button class="bouton secondaire">Voir l\'effet</button>')
        . ($defaut ? form_post('/admin/reglage', cache('cle', $r['cle']) . cache('etape', 'apercu') . cache('valeur', $valDefaut)
            . '<button class="lien-bouton">Valeur par défaut</button>') : '')
        . '</div>';
}

/** Propriétés d'un compte (nouveau si null). */
function form_compte(?array $c): string
{
    $montant = fn(string $k) => isset($c[$k]) ? val_montant_texte((int)$c[$k]) : '';
    $taux = isset($c['dette_taux_pb']) ? str_replace('.', ',', (string)($c['dette_taux_pb'] / 100)) : '';
    $type = $c['type'] ?? null; // R-28 : les champs Dette, Régime et Objectif ne paraissent que pour le type qui s'en sert
    return cache('id', (string)(int)($c['id'] ?? 0))
        . champ('Nom', 'nom', (string)($c['nom'] ?? ''), ['maxlength' => '80', 'required' => true])
        . champ('Institution', 'institution', (string)($c['institution'] ?? ''), ['maxlength' => '60'])
        . '<label>Type <select name="type">' . options(TYPES_COMPTE, (string)($c['type'] ?? '')) . '</select></label>'
        . champ('4 derniers chiffres (jamais le numéro complet)', 'derniers4', (string)($c['derniers4'] ?? ''),
            ['inputmode' => 'numeric', 'maxlength' => '4', 'pattern' => '[0-9]{4}'])
        . ($type === null || $type === 'placement' ? champ('Régime (REER, RPDB, REEE, CELI)', 'regime', (string)($c['regime'] ?? ''), ['maxlength' => '12']) : '')
        . champ('Identifiant Hunch du compte', 'hunch_id', (string)($c['hunch_id'] ?? ''), ['maxlength' => '80'])
        . case_cocher('inclus', 'Compté dans « disponible aujourd\'hui » (comptes chèques)', !empty($c['inclus_disponible']))
        . case_cocher('suivi', 'Suivi (importé et rapproché)', (bool)($c['suivi'] ?? 1))
        . ($type === null || in_array($type, ['carte', 'pret'], true) ? '<fieldset><legend>Dette</legend>'
            . champ('Taux annuel (%)', 'taux', $taux, ['inputmode' => 'decimal'])
            . champ('Paiement minimum', 'minimum', $montant('dette_min_cents'), ['inputmode' => 'decimal'])
            . champ('Jour d\'échéance', 'jour', (string)($c['dette_jour'] ?? ''), ['inputmode' => 'numeric'])
            . '</fieldset>' : '')
        . ($type === null || $type === 'epargne' ? '<fieldset><legend>Objectif (compte d\'épargne, facultatif)</legend>'
            . champ('Cible', 'cible', $montant('cible_cents'), ['inputmode' => 'decimal'])
            . champ('Pour le', 'cible_date', (string)($c['cible_date'] ?? ''), ['type' => 'date', 'name' => true])
            . '</fieldset>' : '')
        . champ('Ordre', 'ordre', (string)(int)($c['ordre'] ?? 0), ['inputmode' => 'numeric'])
        . case_cocher('archive', 'Archivé', !empty($c['archive']))
        . '<button class="bouton">Enregistrer</button>';
}

/** Solde vu à la banque, pour vérifier le calcul (ou servir de point de départ). */
function form_solde_vu(array $c): string
{
    return '<fieldset><legend>Solde vu à la banque</legend><p class="petit">Le solde est calculé à partir des transactions importées. '
        . 'Entre ici le solde que montre la banque pour le vérifier'
        . ($c['ancre_date'] === null ? ' (premier solde : il sert de point de départ)' : '')
        . '. Une carte ou un prêt : montant dû en négatif. Un placement : la valeur du dernier relevé.</p>'
        . cache('compte', (string)(int)$c['id'])
        . champ('Solde', 'solde', '', ['inputmode' => 'decimal', 'required' => true, 'value' => false])
        . champ('En date du', 'date', aujourdhui(), ['type' => 'date', 'name' => true, 'required' => true])
        . '<button class="bouton">Vérifier</button></fieldset>';
}

/** Nouveau relevé d'un placement. */
function form_releve(array $c): string
{
    $montant = fn(string $lib, string $nom, bool $requis = false)
        => champ($lib, $nom, '', ['inputmode' => 'decimal', 'required' => $requis, 'value' => false]);
    return '<fieldset><legend>Nouveau relevé</legend><p class="petit">Recopie les chiffres du relevé. Seule la valeur à la fin est obligatoire; '
        . 'les cotisations permettent de calculer le rendement, les taux du relevé sont affichés tels quels.</p>'
        . cache('compte', (string)(int)$c['id'])
        . champ('Du', 'du', '', ['type' => 'date', 'name' => true, 'value' => false])
        . champ('Au', 'au', '', ['type' => 'date', 'name' => true, 'required' => true, 'value' => false])
        . $montant('Valeur au début', 'debut')
        . $montant('Cotisations', 'cotisations')
        . $montant('Retraits', 'retraits')
        . $montant('Valeur à la fin', 'fin', true)
        . $montant('Coût comptable (total versé)', 'cout')
        . $montant('Taux de la période (%)', 't_periode')
        . $montant('Taux sur 12 mois (%)', 't_12')
        . $montant('Depuis l\'ouverture (%)', 't_ouverture')
        . '<button class="bouton">Ajouter le relevé</button></fieldset>';
}

/** Catégories que donne Hunch, vues dans les transactions (R-29). */
function categories_hunch(): array
{
    static $c = null;
    return $c ??= q("SELECT DISTINCT categorie_hunch FROM transactions WHERE categorie_hunch IS NOT NULL AND categorie_hunch <> '' ORDER BY categorie_hunch")->fetchAll(PDO::FETCH_COLUMN);
}

/** Règle de classement (nouvelle si null). */
function form_regle(?array $r): string
{
    $montant = fn(string $k) => isset($r[$k]) ? val_montant_texte((int)$r[$k]) : '';
    return cache('id', (string)(int)($r['id'] ?? 0))
        . champ('Nom', 'nom', (string)($r['nom'] ?? ''), ['maxlength' => '80', 'required' => true])
        . champ('Le marchand contient', 'motif', (string)($r['marchand_contient'] ?? ''), ['maxlength' => '80'])
        . '<label>Catégorie donnée par Hunch <select name="categorie_hunch"><option value="">(aucune)</option>'
        . options(array_combine(categories_hunch(), categories_hunch()) ?: [], (string)($r['categorie_hunch'] ?? '')) . '</select></label>'
        . champ('Montant minimum', 'min', $montant('montant_min_cents'), ['inputmode' => 'decimal'])
        . champ('Montant maximum', 'max', $montant('montant_max_cents'), ['inputmode' => 'decimal'])
        . '<label>Compte ' . select_compte('compte', isset($r['compte_id']) ? (int)$r['compte_id'] : null, 'Tous') . '</label>'
        . '<label>Action <select name="action">' . options(ACTIONS_REGLE, (string)($r['action'] ?? '')) . '</select></label>'
        . '<label>Catégorie ' . select_categorie('categorie', isset($r['categorie_id']) ? (int)$r['categorie_id'] : null) . '</label>'
        . '<label>Type <select name="nature"><option value="">(aucun)</option>' . options(NATURES, (string)($r['nature'] ?? '')) . '</select></label>'
        . champ('Priorité (plus petit d\'abord)', 'priorite', (string)(int)($r['priorite'] ?? env('REGLE_PRIORITE_NOUVELLE', '500')),
            ['inputmode' => 'numeric'])
        . case_cocher('actif', 'Active', (bool)($r['actif'] ?? 1))
        . '<button class="bouton">Enregistrer</button>';
}

/** Récurrence (nouvelle si null). */
function form_recurrence(?array $r): string
{
    $tol = isset($r['tolerance_pb']) ? (string)intdiv((int)$r['tolerance_pb'], 100) : '';
    return cache('id', (string)(int)($r['id'] ?? 0))
        . champ('Nom', 'nom', (string)($r['nom'] ?? ''), ['maxlength' => '80', 'required' => true])
        . champ('Le marchand contient', 'motif', (string)($r['motif'] ?? ''), ['maxlength' => '80', 'required' => true])
        . '<label>Sens <select name="sens"><option value="sortie"' . (($r['sens'] ?? '') === 'sortie' ? ' selected' : '') . '>Sortie</option>'
        . '<option value="entree"' . (($r['sens'] ?? '') === 'entree' ? ' selected' : '') . '>Entrée d\'argent</option></select></label>'
        . '<label>Fréquence <select name="frequence">' . options(FREQUENCES, (string)($r['frequence'] ?? 'mois')) . '</select></label>'
        . champ('Une date connue', 'date_ref', (string)($r['date_ref'] ?? aujourdhui()), ['type' => 'date', 'name' => true, 'required' => true])
        . champ('Montant habituel', 'montant', isset($r['montant_cents']) ? val_montant_texte((int)$r['montant_cents']) : '',
            ['inputmode' => 'decimal', 'required' => true])
        . '<label>Montant <select name="type">' . options(['fixe' => 'fixe', 'variable' => 'variable (Hydro)'], (string)($r['type'] ?? ''))
        . '</select></label>'
        . champ('Fenêtre en jours (vide : réglage général)', 'fenetre', (string)($r['fenetre_jours'] ?? ''), ['inputmode' => 'numeric'])
        . champ('Tolérance en % (vide : réglage général)', 'tolerance', $tol, ['inputmode' => 'numeric'])
        . '<label>Payé avec ' . select_compte('compte', isset($r['compte_id']) ? (int)$r['compte_id'] : null) . '</label>'
        . '<label>Catégorie ' . select_categorie('categorie', isset($r['categorie_id']) ? (int)$r['categorie_id'] : null) . '</label>'
        . case_cocher('actif', 'Active', (bool)($r['actif'] ?? 1))
        . '<button class="bouton">Enregistrer</button>';
}

/** Une ligne de la liste des imports (Données). */
function ligne_import(array $i): string
{
    $quand = substr(heure_locale($i['recu_le']), 0, 16); // technique : AAAA-MM-JJ HH:MM
    $annuler = form_post('/admin/import/annuler', cache('id', (string)(int)$i['id']) . '<button class="lien-bouton">Annuler cet import</button>');
    return '<li><span>' . e('Import ' . $i['id'] . ' du ' . $quand . ' : ' . $i['ajoutees'] . ' ajoutées')
        . ($i['statut'] === 'annule' ? ' <em>annulé</em>' : '') . '</span>'
        . ($i['statut'] === 'ok' ? $annuler : '')
        . '</li>';
}
