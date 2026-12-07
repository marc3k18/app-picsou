<?php
declare(strict_types=1);
/*
 * Picsou: pure calculations. No database access, no setting read here: everything comes in as a parameter.
 * Amounts: integers in cents. Dates: YYYY-MM-DD strings. "Today" is supplied by the caller (America/Toronto).
 * Covered by tests/run.php.
 * Numbers marked "technical" are calendar or format facts, not settings.
 */

/* ---------------------------------------------------------------- Amounts */

/** Amount typed by the user to cents (always positive). null if empty. Throws InvalidArgumentException if invalid.
 * Accepts "12,50", "12.5", "1 234,56" (regular or non-breaking spaces), with or without "$". Never a float. */
function montant_parse(string $s): ?int
{
    $t = str_replace(['$', ' ', "\u{00A0}", "\u{202F}", "\t"], '', trim($s));
    if ($t === '') return null;
    if (str_contains($t, ',') && str_contains($t, '.')) throw new InvalidArgumentException('Montant ambigu : utilise la virgule pour les cents.');
    $t = str_replace(',', '.', $t);
    if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $t, $m)) { // technical: 9 digits, 2 decimals
        throw new InvalidArgumentException('Montant invalide : écris-le comme 12,50 (deux décimales au plus).');
    }
    $cents = str_pad($m[2] ?? '', 2, '0'); // technical
    return (int)$m[1] * 100 + (int)$cents;
}

/** 123456 to "1 234,56 $" (narrow no-break space). Regular minus sign, never an en or em dash. */
function montant_format(int $c, bool $signe = false): string
{
    $neg = $c < 0;
    $a = abs($c);
    $ent = intdiv($a, 100);
    $dec = $a % 100;
    $s = number_format($ent, 0, ',', "\u{202F}") . ',' . str_pad((string)$dec, 2, '0', STR_PAD_LEFT) . "\u{202F}$"; // technical
    if ($neg) return '-' . $s;
    return $signe && $c > 0 ? '+' . "\u{202F}" . $s : $s;
}

/** Amount rounded to the dollar, for large display figures: "1 235 $". Rounded down in absolute value. */
function montant_court(int $c): string
{
    $s = number_format(intdiv(abs($c), 100), 0, ',', "\u{202F}") . "\u{202F}$";
    return $c < 0 ? '-' . $s : $s;
}

/* ---------------------------------------------------------------- Calendar */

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

/** Difference in calendar days (b minus a), without seconds: immune to daylight saving changes. */
function jours_entre(string $a, string $b): int
{
    return (int)d($a)->diff(d($b))->format('%r%a');
}

function periode_mois(string $jour): string { return substr($jour, 0, 7); } // technical : AAAA-MM
function periode_annee(string $jour): string { return substr($jour, 0, 4); } // technical : AAAA

/** First and last day of a YYYY-MM or YYYY period. */
function periode_bornes(string $p): array
{
    if (preg_match('/^\d{4}$/', $p)) return ["$p-01-01", "$p-12-31"]; // technical
    if (!preg_match('/^\d{4}-\d{2}$/', $p)) throw new InvalidArgumentException("Période invalide : $p");
    $debut = "$p-01";
    return [$debut, d($debut)->format('Y-m-t')];
}

function periode_jours(string $p): int
{
    [$a, $b] = periode_bornes($p);
    return jours_entre($a, $b) + 1;
}

/** Days left in the period, today included (on December 14: 18). Never less than 1 within the period. */
function jours_restants(string $aujourdhui, string $p): int
{
    [$a, $b] = periode_bornes($p);
    if ($aujourdhui < $a) return periode_jours($p);
    if ($aujourdhui > $b) return 0;
    return jours_entre($aujourdhui, $b) + 1;
}

/** Days elapsed, today included (on the 15th of a 30-day month: 15). */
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

/* ---------------------------------------------------------------- Envelopes */

/** Amount per day: remaining divided by days left (today included), rounded down to the cent.
 * null when nothing is left (zero or negative remainder) or no days are left: the screen then shows the overrun. */
function par_jour(int $reste, int $joursRestants): ?int
{
    if ($reste <= 0 || $joursRestants <= 0) return null;
    return intdiv($reste, $joursRestants);
}

/** State of an envelope. $depense and $disponible in cents (spending is positive).
 * Lead = % spent minus % of time elapsed (today included). Integer arithmetic. */
function etat_enveloppe(int $depense, int $disponible, int $joursEcoules, int $joursPeriode, int $seuilAttention, int $seuilTropVite): string
{
    if ($depense > $disponible) return 'depasse';
    if ($disponible <= 0) return 'rythme';
    // lead >= s  <=>  depense*100*J - jours*100*D >= s*D*J
    $gauche = $depense * 100 * $joursPeriode - $joursEcoules * 100 * $disponible;
    if ($gauche >= $seuilTropVite * $disponible * $joursPeriode) return 'trop_vite';
    if ($gauche >= $seuilAttention * $disponible * $joursPeriode) return 'attention';
    return 'rythme';
}

/** Whole percentage spent (for the gauge), clamped to 0..100. */
function pct_depense(int $depense, int $disponible): int
{
    if ($disponible <= 0) return $depense > 0 ? 100 : 0;
    return max(0, min(100, intdiv($depense * 100, $disponible)));
}

/**
 * Chain of an envelope's periods, oldest to newest. The carry-over is never stored: it is recomputed here.
 * $periodes: list of ['periode' => 'YYYY-MM', 'budget' => cents, 'ajustements' => cents, 'depense' => cents (positive)].
 * Available = budget + carry-over + adjustments; remaining = available minus spent; next carry-over = remaining (positive or negative) if $report.
 * Returns the same list, enriched with carry-over, available and remaining.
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

/* ---------------------------------------------------------------- Day to day */

/**
 * Daily projection until the next income.
 * $evenements: list of ['jour' => YYYY-MM-DD, 'cents' => signed, 'libelle' => ...]. An event dated before today
 * (overdue bill) is counted today. Only events before $fin (exclusive) count: $fin is the day of the next income.
 * Returns the daily points, the lowest point and its date, and the outgoing and incoming totals.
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

/** Available today = actual balances of included accounts, minus known outflows until the next income,
 * minus (if enabled) what the envelopes will spend until then. */
function disponible_aujourdhui(int $soldesInclus, int $sortiesConnues, int $reserveEnveloppes): int
{
    return $soldesInclus - $sortiesConnues - $reserveEnveloppes;
}

/** What the envelopes will spend until the next income: for each, min(remaining, per day times days). */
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

/* ---------------------------------------------------------------- Recurrences */

/** Dates of a recurrence between $debut and $fin (inclusive). The day of month is kept and clamped to the last day if needed (31 to February 28). */
function occurrences(string $frequence, string $ref, string $debut, string $fin): array
{
    $out = [];
    $pas = ['semaine' => 7, 'deux_semaines' => 14]; // technical
    $mois = ['mois' => 1, 'trois_mois' => 3, 'annee' => 12]; // technical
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
    $base = (int)$r->format('Y') * 12 + (int)$r->format('n') - 1; // technical
    $dd = d($debut);
    $nDebut = (int)$dd->format('Y') * 12 + (int)$dd->format('n') - 1 - $base; // technical
    $k0 = intdiv($nDebut, $mois[$frequence]) - 1;
    for ($k = $k0; ; $k++) {
        $m = $base + $k * $mois[$frequence];
        $an = intdiv($m, 12); $mo = $m % 12 + 1; // technical
        if ($m < 0) continue;
        $premier = sprintf('%04d-%02d-01', $an, $mo);
        $dernier = (int)d($premier)->format('t');
        $j = sprintf('%04d-%02d-%02d', $an, $mo, min($jourRef, $dernier));
        if ($j > $fin) break;
        if ($j >= $debut) $out[] = $j;
    }
    return $out;
}

/** Status of an expected occurrence. $trouvee: null or ['jour' => ..., 'cents' => positive].
 * Variable: flagged only beyond its (wider) tolerance. Late: the window has passed without a match. */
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
 * Detection: the same merchant seen at least $min times at a regular interval. Returns the guessed frequency or null.
 * $jours: sorted dates. Interval tolerance: the recurrence window.
 */
function deviner_frequence(array $jours, int $min, int $fenetre): ?string
{
    if (count($jours) < $min) return null;
    sort($jours);
    $ecarts = [];
    for ($i = 1; $i < count($jours); $i++) $ecarts[] = jours_entre($jours[$i - 1], $jours[$i]);
    $cibles = ['semaine' => 7, 'deux_semaines' => 14, 'mois' => 30, 'trois_mois' => 91, 'annee' => 365]; // technical
    foreach ($cibles as $f => $n) {
        $marge = $fenetre + ($n >= 30 ? 2 : 0); // technical: variable month length
        $ok = true;
        foreach ($ecarts as $e) if (abs($e - $n) > $marge) { $ok = false; break; }
        if ($ok) return $f;
    }
    return null;
}

/* ---------------------------------------------------------------- Matching */

/** Normalized merchant for fingerprints and comparisons: uppercase without accents, letters only, single spaces. */
function marchand_norme(string $s): string
{
    $s = mb_strtoupper(trim($s));
    $s = strtr($s, ['À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ç' => 'C', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U']);
    $s = preg_replace('/[^A-Z ]+/', ' ', $s) ?? '';
    $s = preg_replace('/\s+/', ' ', $s) ?? '';
    return trim($s);
}

/** Secondary fingerprint: account, date, amount, normalized merchant, rank (for two identical purchases on the same day). */
function empreinte_tx(string $compte, string $jour, int $cents, string $marchand, int $rang): string
{
    return hash('sha256', implode('|', [$compte, $jour, (string)$cents, marchand_norme($marchand), (string)$rang]));
}

/**
 * Scores a manual entry against an imported line.
 * $s and $i: ['id','cents' (signed),'jour','compte_id' (null = unspecified),'mode','categorie_id','etat_banque','categorie_regle' (category the rule would give, or null)].
 * $p: ['fenetre' => days, 'pourboire_cents' => ..., 'pourboire_pct' => ...].
 * Returns 'exact' (candidate for automatic matching), 'pourboire' (tip, proposed only) or 'non'.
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
 * Decides for a batch: returns ['auto' => [[saisie_id, importee_id]], 'propose' => [[saisie_id, importee_id, raison]]].
 * Automatic only if: exact, single candidate in both directions, category compatible with the rule, not refused before.
 * $refus: set of "saisie_id:importee_id".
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

/** Several entries on the same day whose sum equals an imported line ($45 and $15 for $60). Proposed, never automatic.
 * Returns lists of entry ids (at most $max entries per group). */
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
        if (count($pris) >= 2 && $somme === $cible) { $out[] = $pris; return; } // technical
        if (count($pris) >= $max) return;
        for ($k = $debut; $k < $n; $k++) {
            $rec($k + 1, array_merge($pris, [$cands[$k]['id']]), $somme + (int)$cands[$k]['cents']);
        }
    };
    $rec(0, [], 0);
    return $out;
}

/* ---------------------------------------------------------------- Cash flow (Sankey) */

/**
 * Nodes and links of a month's cash flow. $entrees: [source => positive cents], $sorties: [category => positive cents].
 * Too many categories: the smallest go into "Autres". Deficit month: source "Puisé dans le coussin" (drawn from savings).
 * Surplus: outflow "Reste". Invariant: sum of inflows = sum of outflows, to the cent.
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

/* ---------------------------------------------------------------- Reconciliation */

/** Expected balance = anchor + counted transactions since the anchor. Gap = reported minus expected. */
function rapprochement(int $ancre, array $montants, int $rapporte): array
{
    $attendu = $ancre + array_sum(array_map('intval', $montants));
    return ['attendu' => $attendu, 'ecart' => $rapporte - $attendu, 'concilie' => $rapporte === $attendu];
}

/* ---------------------------------------------------------------- Investments */

/**
 * Return over a period, modified Dietz method with contributions assumed spread out (counted at half weight).
 * Returns hundredths of a percent (327 = 3.27 %), or null if the denominator is not positive.
 */
function rendement_dietz(int $debut, int $cotisations, int $retraits, int $fin): ?int
{
    $net = $cotisations - $retraits;
    $base = 2 * $debut + $net; // technical: (V0 + flows / 2) multiplied by 2 to stay in integers
    if ($base <= 0) return null;
    return (int)round(2 * ($fin - $debut - $net) * 10000 / $base); // technical: hundredths of a percent
}

/** Percentage in hundredths to text: 927 becomes "9,27 %". */
function pct_format(int $pc): string
{
    return ($pc < 0 ? 'moins ' : '') . number_format(abs($pc) / 100, 2, ',', ' ') . ' %'; // technical: hundredths
}

/** Signed amount typed in: a leading minus sign is allowed (debts, negative returns). */
function montant_parse_signe(string $s): ?int
{
    $t = trim($s);
    $neg = str_starts_with($t, '-') || str_starts_with($t, "\u{2212}");
    $v = montant_parse($neg ? ltrim($t, "-\u{2212} ") : $t);
    return $v === null ? null : ($neg ? -$v : $v);
}

/* ---------------------------------------------------------------- Debts */

/** One month of interest on an amount owed (positive cents), annual rate in basis points (1999 = 19.99 %). Rounded to the cent. */
function interets_mois(int $soldeDu, int $tauxPb): int
{
    return intdiv($soldeDu * $tauxPb + 60000, 120000); // technical : 12 mois fois 10 000 points de base, arrondi
}

/** Number of months to pay off at the given payment (null if the payment does not cover the interest). Capped at $max months. */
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

/** Safe CSV cell: a potential formula (=, +, -, @, tab, carriage return) is neutralized with an apostrophe. */
function csv_cellule(string $v): string
{
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) $v = "'" . $v;
    return '"' . str_replace('"', '""', $v) . '"';
}

/**
 * Transfer and payment pairing (R-04): two lines with opposite amounts, on different accounts,
 * at most $fenetre days apart, and each the only candidate of the other (same rule as jumelage_decider).
 * Input: lines ['id', 'compte_id', 'jour', 'cents'] without a link. Output: pairs [id_a, id_b] (id_a < id_b), each id at most once.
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
    // Identical lines (same account, same day, same amount) on both sides and in equal numbers, with no other candidate:
    // they are interchangeable, so they are paired in order (e.g. two identical payments on the same day).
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

/** Months left until a date (a started month counts), at least 1. */
function mois_restants(string $aujourdhui, string $date): int
{
    [$y1, $m1, $d1] = array_map('intval', explode('-', $aujourdhui));
    [$y2, $m2, $d2] = array_map('intval', explode('-', $date));
    $n = ($y2 - $y1) * 12 + ($m2 - $m1) + ($d2 > $d1 ? 1 : 0); // technical: months per year
    return max(1, $n);
}

/** Savings goal (R-48): amount per month = (target minus balance) divided by months left, rounded up to the cent. 0 if reached. */
function epargne_par_mois(int $cible, int $solde, string $aujourdhui, string $pour): int
{
    $reste = $cible - $solde;
    if ($reste <= 0) return 0;
    $m = mois_restants($aujourdhui, $pour);
    return intdiv($reste + $m - 1, $m);
}
