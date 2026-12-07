<?php
declare(strict_types=1);
/*
 * Picsou : calculs purs. Aucun accès à la base, aucun réglage lu ici : tout arrive en paramètre.
 * Montants : entiers en cents. Dates : chaînes AAAA-MM-JJ. « Aujourd'hui » est fourni par l'appelant (America/Toronto).
 * Couvert par tests/run.php.
 * Les nombres marqués « technique » sont des faits du calendrier ou du format, pas des réglages.
 */

/* ---------------------------------------------------------------- Montants */

/** Montant tapé par Marc vers des cents (toujours positif). null si vide. Lance InvalidArgumentException si invalide.
 * Accepte « 12,50 », « 12.5 », « 1 234,56 » (espaces ordinaires ou insécables), avec ou sans « $ ». Jamais de flottant. */
function montant_parse(string $s): ?int
{
    $t = str_replace(['$', ' ', "\u{00A0}", "\u{202F}", "\t"], '', trim($s));
    if ($t === '') return null;
    if (str_contains($t, ',') && str_contains($t, '.')) throw new InvalidArgumentException('Montant ambigu : utilise la virgule pour les cents.');
    $t = str_replace(',', '.', $t);
    if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $t, $m)) { // technique : 9 chiffres, 2 décimales
        throw new InvalidArgumentException('Montant invalide : écris-le comme 12,50 (deux décimales au plus).');
    }
    $cents = str_pad($m[2] ?? '', 2, '0'); // technique
    return (int)$m[1] * 100 + (int)$cents;
}

/** 123456 vers « 1 234,56 $ » (espace fine insécable). Signe moins ordinaire, jamais de tiret long ou moyen. */
function montant_format(int $c, bool $signe = false): string
{
    $neg = $c < 0;
    $a = abs($c);
    $ent = intdiv($a, 100);
    $dec = $a % 100;
    $s = number_format($ent, 0, ',', "\u{202F}") . ',' . str_pad((string)$dec, 2, '0', STR_PAD_LEFT) . "\u{202F}$"; // technique
    if ($neg) return '-' . $s;
    return $signe && $c > 0 ? '+' . "\u{202F}" . $s : $s;
}

/** Montant arrondi au dollar, pour les grands chiffres d'affichage : « 1 235 $ ». Arrondi vers le bas en valeur absolue. */
function montant_court(int $c): string
{
    $s = number_format(intdiv(abs($c), 100), 0, ',', "\u{202F}") . "\u{202F}$";
    return $c < 0 ? '-' . $s : $s;
}

/* ---------------------------------------------------------------- Calendrier */

function d(string $jour): DateTimeImmutable
{
    $x = DateTimeImmutable::createFromFormat('!Y-m-d', $jour, new DateTimeZone('UTC'));
    if (!$x || $x->format('Y-m-d') !== $jour) throw new InvalidArgumentException("Date invalide : $jour");
    return $x;
}

function jour_plus(string $jour, int $n): string
{
    return d($jour)->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
}

/** Écart en jours civils (b moins a), sans secondes : insensible aux changements d'heure. */
function jours_entre(string $a, string $b): int
{
    return (int)d($a)->diff(d($b))->format('%r%a');
}

function periode_mois(string $jour): string { return substr($jour, 0, 7); } // technique : AAAA-MM
function periode_annee(string $jour): string { return substr($jour, 0, 4); } // technique : AAAA

/** Premier et dernier jour d'une période AAAA-MM ou AAAA. */
function periode_bornes(string $p): array
{
    if (preg_match('/^\d{4}$/', $p)) return ["$p-01-01", "$p-12-31"]; // technique
    if (!preg_match('/^\d{4}-\d{2}$/', $p)) throw new InvalidArgumentException("Période invalide : $p");
    $debut = "$p-01";
    return [$debut, d($debut)->format('Y-m-t')];
}

function periode_jours(string $p): int
{
    [$a, $b] = periode_bornes($p);
    return jours_entre($a, $b) + 1;
}

/** Jours restants dans la période, aujourd'hui compris (le 14 décembre : 18). Jamais moins de 1 dans la période. */
function jours_restants(string $aujourdhui, string $p): int
{
    [$a, $b] = periode_bornes($p);
    if ($aujourdhui < $a) return periode_jours($p);
    if ($aujourdhui > $b) return 0;
    return jours_entre($aujourdhui, $b) + 1;
}

/** Jours écoulés, aujourd'hui compris (le 15 d'un mois de 30 jours : 15). */
function jours_ecoules(string $aujourdhui, string $p): int
{
    [$a, $b] = periode_bornes($p);
    if ($aujourdhui < $a) return 0;
    if ($aujourdhui > $b) return periode_jours($p);
    return jours_entre($a, $aujourdhui) + 1;
}

function periode_precedente(string $p): string
{
    if (preg_match('/^\d{4}$/', $p)) return (string)((int)$p - 1);
    return d("$p-01")->modify('-1 month')->format('Y-m');
}

function periode_suivante(string $p): string
{
    if (preg_match('/^\d{4}$/', $p)) return (string)((int)$p + 1);
    return d("$p-01")->modify('+1 month')->format('Y-m');
}

/* ---------------------------------------------------------------- Enveloppes */

/** Montant par jour : reste divisé par les jours restants (aujourd'hui compris), arrondi vers le bas au cent.
 * null quand il n'y a plus rien (reste nul ou négatif) ou plus de jours : l'écran montre alors le dépassement. */
function par_jour(int $reste, int $joursRestants): ?int
{
    if ($reste <= 0 || $joursRestants <= 0) return null;
    return intdiv($reste, $joursRestants);
}

/** État d'une enveloppe. $depense et $disponible en cents (dépense positive).
 * Avance = % dépensé moins % du temps écoulé (aujourd'hui compris). Calcul en entiers. */
function etat_enveloppe(int $depense, int $disponible, int $joursEcoules, int $joursPeriode, int $seuilAttention, int $seuilTropVite): string
{
    if ($depense > $disponible) return 'depasse';
    if ($disponible <= 0) return 'rythme';
    // avance >= s  <=>  depense*100*J - jours*100*D >= s*D*J
    $gauche = $depense * 100 * $joursPeriode - $joursEcoules * 100 * $disponible;
    if ($gauche >= $seuilTropVite * $disponible * $joursPeriode) return 'trop_vite';
    if ($gauche >= $seuilAttention * $disponible * $joursPeriode) return 'attention';
    return 'rythme';
}

/** Pourcentage entier dépensé (pour la jauge), borné à 0..100. */
function pct_depense(int $depense, int $disponible): int
{
    if ($disponible <= 0) return $depense > 0 ? 100 : 0;
    return max(0, min(100, intdiv($depense * 100, $disponible)));
}

/**
 * Chaîne des périodes d'une enveloppe, du plus ancien au plus récent. Le report n'est jamais stocké : il se recalcule ici.
 * $periodes : liste de ['periode' => 'AAAA-MM', 'budget' => cents, 'ajustements' => cents, 'depense' => cents (positif)].
 * Disponible = budget + report + ajustements; reste = disponible moins dépensé; report suivant = reste (positif ou négatif) si $report.
 * Retourne la même liste, enrichie de report, disponible et reste.
 */
function chaine_enveloppe(array $periodes, bool $report): array
{
    $out = [];
    $entrant = 0;
    foreach ($periodes as $p) {
        $disp = (int)$p['budget'] + $entrant + (int)$p['ajustements'];
        $reste = $disp - (int)$p['depense'];
        $out[] = $p + ['report' => $entrant, 'disponible' => $disp, 'reste' => $reste];
        $entrant = $report ? $reste : 0;
    }
    return $out;
}

/* ---------------------------------------------------------------- Au jour le jour */

/**
 * Projection par jour d'ici la prochaine entrée.
 * $evenements : liste de ['jour' => AAAA-MM-JJ, 'cents' => signé, 'libelle' => ...]. Un événement daté avant aujourd'hui
 * (facture en retard) est compté aujourd'hui. Seuls les événements avant $fin (exclue) comptent : $fin est le jour de la prochaine entrée.
 * Retourne les points par jour, le point le plus bas et sa date, et les totaux qui sortent et qui entrent.
 */
function projeter(int $solde, array $evenements, string $aujourdhui, string $fin): array
{
    $parJour = [];
    $sorties = 0; $entrees = 0; $liste = [];
    foreach ($evenements as $e) {
        $j = max($e['jour'], $aujourdhui);
        if ($j >= $fin) continue;
        $c = (int)$e['cents'];
        $parJour[$j] = ($parJour[$j] ?? 0) + $c;
        if ($c < 0) $sorties += -$c; else $entrees += $c;
        $liste[] = ['jour' => $j] + $e;
    }
    usort($liste, fn($a, $b) => [$a['jour'], $a['cents']] <=> [$b['jour'], $b['cents']]);
    $points = [];
    $s = $solde; $min = $solde; $minJour = $aujourdhui;
    for ($j = $aujourdhui; $j < $fin; $j = jour_plus($j, 1)) {
        $s += $parJour[$j] ?? 0;
        $points[] = ['jour' => $j, 'solde' => $s];
        if ($s < $min) { $min = $s; $minJour = $j; }
    }
    if (!$points) $points[] = ['jour' => $aujourdhui, 'solde' => $solde];
    return ['points' => $points, 'min' => $min, 'min_jour' => $minJour, 'sorties' => $sorties, 'entrees' => $entrees, 'evenements' => $liste];
}

/** Disponible aujourd'hui = soldes réels des comptes inclus, moins les sorties connues d'ici la prochaine entrée,
 * moins (si réglé) ce que les enveloppes vont dépenser d'ici là. */
function disponible_aujourdhui(int $soldesInclus, int $sortiesConnues, int $reserveEnveloppes): int
{
    return $soldesInclus - $sortiesConnues - $reserveEnveloppes;
}

/** Ce que les enveloppes vont dépenser d'ici la prochaine entrée : pour chacune, min(reste, par jour fois jours). */
function reserve_enveloppes(array $enveloppes, int $joursJusquA): int
{
    $t = 0;
    foreach ($enveloppes as $e) {
        $pj = par_jour((int)$e['reste'], (int)$e['jours_restants']);
        if ($pj === null) continue;
        $t += min((int)$e['reste'], $pj * max(0, $joursJusquA));
    }
    return $t;
}

/* ---------------------------------------------------------------- Récurrences */

/** Dates d'une récurrence entre $debut et $fin (inclus). Le jour du mois est gardé et ramené au dernier jour si besoin (31 vers 28 février). */
function occurrences(string $frequence, string $ref, string $debut, string $fin): array
{
    $out = [];
    $pas = ['semaine' => 7, 'deux_semaines' => 14]; // technique
    $mois = ['mois' => 1, 'trois_mois' => 3, 'annee' => 12]; // technique
    if (isset($pas[$frequence])) {
        $n = (int)floor(jours_entre($ref, $debut) / $pas[$frequence]);
        for ($k = $n - 1; ; $k++) {
            $j = jour_plus($ref, $k * $pas[$frequence]);
            if ($j > $fin) break;
            if ($j >= $debut) $out[] = $j;
        }
        return $out;
    }
    if (!isset($mois[$frequence])) throw new InvalidArgumentException("Fréquence inconnue : $frequence");
    $r = d($ref);
    $jourRef = (int)$r->format('j');
    $base = (int)$r->format('Y') * 12 + (int)$r->format('n') - 1; // technique
    $dd = d($debut);
    $nDebut = (int)$dd->format('Y') * 12 + (int)$dd->format('n') - 1 - $base; // technique
    $k0 = intdiv($nDebut, $mois[$frequence]) - 1;
    for ($k = $k0; ; $k++) {
        $m = $base + $k * $mois[$frequence];
        $an = intdiv($m, 12); $mo = $m % 12 + 1; // technique
        if ($m < 0) continue;
        $premier = sprintf('%04d-%02d-01', $an, $mo);
        $dernier = (int)d($premier)->format('t');
        $j = sprintf('%04d-%02d-%02d', $an, $mo, min($jourRef, $dernier));
        if ($j > $fin) break;
        if ($j >= $debut) $out[] = $j;
    }
    return $out;
}

/** Statut d'une occurrence attendue. $trouvee : null ou ['jour' => ..., 'cents' => positif].
 * Variable : signalé seulement au-delà de sa tolérance (plus large). Retard : la fenêtre est passée sans rien trouver. */
function statut_occurrence(string $attendu, int $prevu, ?array $trouvee, string $aujourdhui, int $fenetre, int $tolerancePct): string
{
    if ($trouvee !== null) {
        $ecart = abs((int)$trouvee['cents'] - $prevu);
        if ($ecart * 100 > $tolerancePct * max(1, $prevu)) return 'montant_change';
        return 'passee';
    }
    if (jour_plus($attendu, $fenetre) < $aujourdhui) return 'en_retard';
    return 'a_venir';
}

/**
 * Détection : un même marchand vu au moins $min fois avec un intervalle régulier. Retourne la fréquence devinée ou null.
 * $jours : dates triées. Tolérance d'intervalle : la fenêtre de récurrence.
 */
function deviner_frequence(array $jours, int $min, int $fenetre): ?string
{
    if (count($jours) < $min) return null;
    sort($jours);
    $ecarts = [];
    for ($i = 1; $i < count($jours); $i++) $ecarts[] = jours_entre($jours[$i - 1], $jours[$i]);
    $cibles = ['semaine' => 7, 'deux_semaines' => 14, 'mois' => 30, 'trois_mois' => 91, 'annee' => 365]; // technique
    foreach ($cibles as $f => $n) {
        $marge = $fenetre + ($n >= 30 ? 2 : 0); // technique : longueur variable des mois
        $ok = true;
        foreach ($ecarts as $e) if (abs($e - $n) > $marge) { $ok = false; break; }
        if ($ok) return $f;
    }
    return null;
}

/* ---------------------------------------------------------------- Jumelage */

/** Marchand normalisé pour les empreintes et les comparaisons : majuscules sans accents, lettres seulement, espaces simples. */
function marchand_norme(string $s): string
{
    $s = mb_strtoupper(trim($s));
    $s = strtr($s, ['À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ç' => 'C', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U']);
    $s = preg_replace('/[^A-Z ]+/', ' ', $s) ?? '';
    $s = preg_replace('/\s+/', ' ', $s) ?? '';
    return trim($s);
}

/** Empreinte secondaire : compte, date, montant, marchand normalisé, rang (pour deux achats identiques le même jour). */
function empreinte_tx(string $compte, string $jour, int $cents, string $marchand, int $rang): string
{
    return hash('sha256', implode('|', [$compte, $jour, (string)$cents, marchand_norme($marchand), (string)$rang]));
}

/**
 * Évalue une saisie manuelle contre une ligne importée.
 * $s et $i : ['id','cents' (signé),'jour','compte_id' (null = non précisé),'mode','categorie_id','etat_banque','categorie_regle' (catégorie que la règle donnerait, ou null)].
 * $p : ['fenetre' => jours, 'pourboire_cents' => ..., 'pourboire_pct' => ...].
 * Retourne 'exact' (candidat à l'automatique), 'pourboire' (proposé seulement) ou 'non'.
 */
function jumelage_evaluer(array $s, array $i, array $p): string
{
    if ($s['mode'] === 'comptant') return 'non';
    if (($i['etat_banque'] ?? 'comptee') !== 'comptee') return 'non';
    if (($s['cents'] < 0) !== ($i['cents'] < 0)) return 'non';
    if ($s['compte_id'] !== null && $i['compte_id'] !== null && (int)$s['compte_id'] !== (int)$i['compte_id']) return 'non';
    if (abs(jours_entre($s['jour'], $i['jour'])) > $p['fenetre']) return 'non';
    $a = abs((int)$s['cents']); $b = abs((int)$i['cents']);
    if ($a === $b) return 'exact';
    if ($b > $a) {
        $ecart = $b - $a;
        if ($ecart <= $p['pourboire_cents'] && $ecart * 100 <= $p['pourboire_pct'] * $a) return 'pourboire';
    }
    return 'non';
}

/**
 * Décide pour un lot : retourne ['auto' => [[saisie_id, importee_id]], 'propose' => [[saisie_id, importee_id, raison]]].
 * Automatique seulement si : exact, candidat unique dans les deux sens, catégorie compatible avec la règle, non refusé avant.
 * $refus : ensemble « saisie_id:importee_id ».
 */
function jumelage_decider(array $saisies, array $importees, array $p, array $refus, bool $autoPermis): array
{
    $match = [];
    foreach ($saisies as $s) foreach ($importees as $i) {
        if (isset($refus[$s['id'] . ':' . $i['id']])) continue;
        $r = jumelage_evaluer($s, $i, $p);
        if ($r !== 'non') $match[] = [$s, $i, $r];
    }
    $parSaisie = []; $parImportee = [];
    foreach ($match as [$s, $i]) { $parSaisie[$s['id']] = ($parSaisie[$s['id']] ?? 0) + 1; $parImportee[$i['id']] = ($parImportee[$i['id']] ?? 0) + 1; }
    $auto = []; $propose = [];
    foreach ($match as [$s, $i, $r]) {
        $unique = $parSaisie[$s['id']] === 1 && $parImportee[$i['id']] === 1;
        $catOk = $i['categorie_regle'] === null || $s['categorie_id'] === null || (int)$i['categorie_regle'] === (int)$s['categorie_id'];
        if ($autoPermis && $r === 'exact' && $unique && $catOk) $auto[] = [$s['id'], $i['id']];
        else $propose[] = [$s['id'], $i['id'], $r === 'pourboire' ? 'pourboire' : ($unique ? 'categorie' : 'plusieurs')];
    }
    return ['auto' => $auto, 'propose' => $propose];
}

/** Plusieurs saisies du même jour dont la somme égale une ligne importée (45 $ et 15 $ pour 60 $). Proposé, jamais automatique.
 * Retourne des listes d'ids de saisies (au plus $max saisies par groupe). */
function jumelage_groupes(array $saisies, array $importee, int $fenetre, int $max): array
{
    $cands = array_values(array_filter($saisies, fn($s) => $s['mode'] !== 'comptant'
        && (($s['cents'] < 0) === ($importee['cents'] < 0))
        && abs(jours_entre($s['jour'], $importee['jour'])) <= $fenetre
        && ($s['compte_id'] === null || $importee['compte_id'] === null || (int)$s['compte_id'] === (int)$importee['compte_id'])));
    $out = [];
    $n = count($cands);
    $cible = (int)$importee['cents'];
    $rec = function (int $debut, array $pris, int $somme) use (&$rec, &$out, $cands, $n, $cible, $max): void {
        if (count($pris) >= 2 && $somme === $cible) { $out[] = $pris; return; } // technique
        if (count($pris) >= $max) return;
        for ($k = $debut; $k < $n; $k++) {
            $rec($k + 1, array_merge($pris, [$cands[$k]['id']]), $somme + (int)$cands[$k]['cents']);
        }
    };
    $rec(0, [], 0);
    return $out;
}

/* ---------------------------------------------------------------- Flux (Sankey) */

/**
 * Nœuds et liens du flux d'un mois. $entrees : [source => cents positifs], $sorties : [categorie => cents positifs].
 * Trop de catégories : les plus petites vont dans « Autres ». Mois déficitaire : source « Puisé dans le coussin ».
 * Surplus : sortie « Reste ». Invariant : somme des entrées = somme des sorties, au cent.
 */
function sankey(array $entrees, array $sorties, int $maxNoeuds): array
{
    $entrees = array_filter($entrees, fn($v) => $v > 0);
    $sorties = array_filter($sorties, fn($v) => $v > 0);
    arsort($sorties);
    if (count($sorties) > $maxNoeuds) {
        $garde = array_slice($sorties, 0, $maxNoeuds - 1, true);
        $garde['Autres'] = array_sum(array_slice($sorties, $maxNoeuds - 1, null, true));
        $sorties = $garde;
    }
    $tin = array_sum($entrees); $tout = array_sum($sorties);
    if ($tout > $tin) $entrees['Puisé dans le coussin'] = $tout - $tin;
    elseif ($tin > $tout) $sorties['Reste'] = $tin - $tout;
    $centre = 'Ce qui entre';
    $noeuds = [];
    foreach (array_keys($entrees) as $n) $noeuds[] = ['name' => 'e:' . $n, 'label' => (string)$n];
    $noeuds[] = ['name' => $centre, 'label' => $centre];
    foreach (array_keys($sorties) as $n) $noeuds[] = ['name' => 's:' . $n, 'label' => (string)$n];
    $liens = [];
    foreach ($entrees as $n => $v) $liens[] = ['source' => 'e:' . $n, 'target' => $centre, 'value' => (int)$v];
    foreach ($sorties as $n => $v) $liens[] = ['source' => $centre, 'target' => 's:' . $n, 'value' => (int)$v];
    return ['noeuds' => $noeuds, 'liens' => $liens, 'entrees' => $entrees, 'sorties' => $sorties,
            'total_entrees' => array_sum($entrees), 'total_sorties' => array_sum($sorties)];
}

/* ---------------------------------------------------------------- Rapprochement */

/** Solde attendu = ancre + transactions comptées depuis l'ancre. Écart = rapporté moins attendu. */
function rapprochement(int $ancre, array $montants, int $rapporte): array
{
    $attendu = $ancre + array_sum(array_map('intval', $montants));
    return ['attendu' => $attendu, 'ecart' => $rapporte - $attendu, 'concilie' => $rapporte === $attendu];
}

/* ---------------------------------------------------------------- Placements */

/**
 * Rendement d'une période, méthode de Dietz modifiée avec les cotisations supposées étalées (comptées à moitié).
 * Retourne des centièmes de pour cent (327 = 3,27 %), ou null si le dénominateur n'est pas positif.
 */
function rendement_dietz(int $debut, int $cotisations, int $retraits, int $fin): ?int
{
    $net = $cotisations - $retraits;
    $base = 2 * $debut + $net; // technique : (V0 + flux / 2) multiplié par 2 pour rester en entiers
    if ($base <= 0) return null;
    return (int)round(2 * ($fin - $debut - $net) * 10000 / $base); // technique : centièmes de pour cent
}

/** Pourcentage en centièmes vers texte : 927 devient « 9,27 % ». */
function pct_format(int $pc): string
{
    return ($pc < 0 ? 'moins ' : '') . number_format(abs($pc) / 100, 2, ',', ' ') . ' %'; // technique : centièmes
}

/** Montant signé saisi : un signe moins devant est permis (dettes, rendements négatifs). */
function montant_parse_signe(string $s): ?int
{
    $t = trim($s);
    $neg = str_starts_with($t, '-') || str_starts_with($t, "\u{2212}");
    $v = montant_parse($neg ? ltrim($t, "-\u{2212} ") : $t);
    return $v === null ? null : ($neg ? -$v : $v);
}

/* ---------------------------------------------------------------- Dettes */

/** Intérêts d'un mois sur un solde dû (cents positifs), taux annuel en points de base (1999 = 19,99 %). Arrondi au cent. */
function interets_mois(int $soldeDu, int $tauxPb): int
{
    return intdiv($soldeDu * $tauxPb + 60000, 120000); // technique : 12 mois fois 10 000 points de base, arrondi
}

/** Nombre de mois pour rembourser au paiement donné (null si le paiement ne couvre pas les intérêts). Plafonné à $max mois. */
function mois_pour_rembourser(int $soldeDu, int $tauxPb, int $paiement, int $max): ?int
{
    $n = 0;
    while ($soldeDu > 0) {
        $i = interets_mois($soldeDu, $tauxPb);
        if ($paiement <= $i) return null;
        $soldeDu = $soldeDu + $i - $paiement;
        if (++$n >= $max) return null;
    }
    return $n;
}

/* ---------------------------------------------------------------- Export */

/** Cellule CSV sûre : une formule potentielle (=, +, -, @, tabulation, retour) est neutralisée par une apostrophe. */
function csv_cellule(string $v): string
{
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) $v = "'" . $v;
    return '"' . str_replace('"', '""', $v) . '"';
}

/**
 * Appariement des virements et paiements (R-04) : deux lignes de montants opposés, sur des comptes différents,
 * à au plus $fenetre jours d'écart, et chacune le seul candidat de l'autre (même règle que jumelage_decider).
 * Entrée : lignes ['id', 'compte_id', 'jour', 'cents'] sans lien. Sortie : paires [id_a, id_b] (id_a < id_b), chaque id au plus une fois.
 */
function apparier_virements(array $lignes, int $fenetre): array
{
    $parMontant = [];
    foreach ($lignes as $l) if ((int)$l['cents'] !== 0) $parMontant[abs((int)$l['cents'])][] = $l;
    $cands = [];
    foreach ($parMontant as $groupe) {
        foreach ($groupe as $a) foreach ($groupe as $b) {
            if ((int)$a['id'] >= (int)$b['id'] || (int)$a['cents'] !== -(int)$b['cents'] || (int)$a['compte_id'] === (int)$b['compte_id']) continue;
            if (abs(jours_entre((string)$a['jour'], (string)$b['jour'])) > $fenetre) continue;
            $cands[(int)$a['id']][] = (int)$b['id'];
            $cands[(int)$b['id']][] = (int)$a['id'];
        }
    }
    $paires = [];
    foreach ($cands as $id => $c) {
        if (count($c) !== 1) continue;
        $autre = $c[0];
        if ($id < $autre && count($cands[$autre]) === 1) $paires[] = [$id, $autre];
    }
    // Lignes identiques (même compte, même jour, même montant) des deux côtés et en même nombre, sans autre candidat :
    // elles sont interchangeables, on les apparie dans l'ordre (ex. deux versements identiques le même jour).
    $par = []; foreach ($lignes as $l) $par[(int)$l['id']] = $l;
    $cle = fn(int $id) => $par[$id]['compte_id'] . '|' . $par[$id]['jour'] . '|' . $par[$id]['cents'];
    $groupes = [];
    foreach ($cands as $id => $c) if (count($c) > 1) $groupes[$cle($id)][] = $id;
    foreach ($groupes as $k => $g) {
        $cles = array_unique(array_merge(...array_map(fn($id) => array_map($cle, $cands[$id]), $g)));
        if (count($cles) !== 1 || (int)$par[$g[0]]['cents'] > 0) continue;
        $h = $groupes[$cles[0]] ?? [];
        if (count($h) !== count($g) || count($cands[$g[0]]) !== count($h)) continue;
        $retour = array_unique(array_merge(...array_map(fn($id) => array_map($cle, $cands[$id]), $h)));
        if ($retour !== [$k]) continue;
        sort($g); sort($h);
        foreach ($g as $i => $id) $paires[] = [min($id, $h[$i]), max($id, $h[$i])];
    }
    return $paires;
}

/** Mois restants jusqu'à une date (un mois entamé compte), au moins 1. */
function mois_restants(string $aujourdhui, string $date): int
{
    [$y1, $m1, $d1] = array_map('intval', explode('-', $aujourdhui));
    [$y2, $m2, $d2] = array_map('intval', explode('-', $date));
    $n = ($y2 - $y1) * 12 + ($m2 - $m1) + ($d2 > $d1 ? 1 : 0); // technique : mois par année
    return max(1, $n);
}

/** Objectif d'épargne (R-48) : montant par mois = (cible moins solde) divisé par les mois restants, arrondi au cent supérieur. 0 si atteint. */
function epargne_par_mois(int $cible, int $solde, string $aujourdhui, string $pour): int
{
    $reste = $cible - $solde;
    if ($reste <= 0) return 0;
    $m = mois_restants($aujourdhui, $pour);
    return intdiv($reste + $m - 1, $m);
}
