<?php
declare(strict_types=1);
/*
 * Picsou : écritures (saisie, solde vu à la banque, relevé de placement, budget) et lecture des champs de formulaire.
 * Les routes lisent la requête, appellent une fonction d'ici ou de donnees.php, puis une fonction de vue (architecture cible, R-36).
 */

/** Message après une saisie, selon son type (R-38). */
function message_saisie(string $nature): string
{
    return ['revenu' => 'Revenu enregistré.', 'remboursement' => 'Remboursement enregistré.'][$nature] ?? 'Dépense enregistrée.';
}

/** Enregistre une saisie. Retourne [id, deja]. Lance InvalidArgumentException si invalide. */
function enregistrer_saisie(array $in): array
{
    $cle = (string)($in['cle_client'] ?? '');
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $cle)) throw new InvalidArgumentException('Clé de saisie invalide. Recharge la page.');
    $deja = q('SELECT id FROM transactions WHERE cle_client = ?', [$cle])->fetchColumn();
    if ($deja) return [(int)$deja, true];
    $c = montant_parse((string)($in['montant'] ?? ''));
    if (!$c) throw new InvalidArgumentException('Montant manquant.');
    // Débit et crédit sont deux façons de payer « par carte » (même ENUM); « carte » reste accepté (brouillons gardés sur le cellulaire). R-07.
    $choixMode = (string)($in['mode'] ?? '');
    // Un revenu n'a pas à dire comment il a été payé : il arrive dans le compte de débit (R-38).
    if ($choixMode === '' && ($in['nature'] ?? '') === 'revenu') $choixMode = 'debit';
    if (!in_array($choixMode, ['debit', 'credit', 'carte', 'comptant'], true)) throw new InvalidArgumentException('Choisis débit, crédit ou comptant.');
    $mode = $choixMode === 'comptant' ? 'comptant' : 'carte';
    $nature = (string)($in['nature'] ?? 'depense');
    if (!in_array($nature, ['depense', 'revenu', 'remboursement'], true)) throw new InvalidArgumentException('Type invalide.');
    $cats = categories();
    $cat = ($in['categorie'] ?? '') === '' ? null : (int)$in['categorie'];
    if ($cat !== null && !isset($cats[$cat])) throw new InvalidArgumentException('Enveloppe inconnue.');
    $cpts = comptes();
    $cpt = ($in['compte'] ?? '') === '' || $mode === 'comptant' ? null : (int)$in['compte'];
    if ($cpt !== null && !isset($cpts[$cpt])) throw new InvalidArgumentException('Compte inconnu.');
    if ($cpt === null && in_array($choixMode, ['debit', 'credit'], true)) {
        $defaut = reglage($choixMode === 'debit' ? 'saisie_compte_debit' : 'saisie_compte_credit');
        $cpt = $defaut > 0 && isset($cpts[$defaut]) ? $defaut : null;
    }
    $jour = (string)($in['date'] ?? aujourdhui());
    try { d($jour); } catch (Throwable) { throw new InvalidArgumentException('Date invalide.'); }
    if ($jour > aujourdhui()) throw new InvalidArgumentException('La date ne peut pas être dans le futur.');
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 300) ?: null;
    $marchand = mb_substr(trim((string)($in['marchand'] ?? '')), 0, 120);
    $signe = $nature === 'depense' ? -1 : 1;
    try {
        q('INSERT INTO transactions (compte_id, mode, date_tx, date_achat, montant_cents, marchand, note, nature, categorie_id, source, etat_classement, cle_client, cree_le, modifie_le)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'manuelle\', ?, ?, ?, ?)',
            [$cpt, $mode, $jour, $jour, $signe * $c, $marchand !== '' ? $marchand : ($cat ? $cats[$cat]['nom'] : 'Saisie'), $note, $nature, $cat, $cat ? 'classee' : 'a_classer', $cle, maintenant_utc(), maintenant_utc()]);
    } catch (PDOException $ex) {
        // Deux envois vraiment simultanés de la même saisie : le second voit la clé déjà prise et répond comme un double toucher (R-41).
        if (($ex->errorInfo[1] ?? 0) !== (int)env('ERREUR_DOUBLON', '1062')) throw $ex;
        $deja = q('SELECT id FROM transactions WHERE cle_client = ?', [$cle])->fetchColumn();
        if (!$deja) throw $ex;
        return [(int)$deja, true];
    }
    $id = (int)db()->lastInsertId();
    journaliser('saisie', "transaction $id", null, ['cents' => $signe * $c, 'mode' => $mode]);
    return [$id, false];
}

/**
 * Solde vu à la banque, saisi par Marc (Administration, Comptes). Premier solde d'un compte : sert de point de départ.
 * Sinon : vérifie le calcul à cette date. Retourne le rapprochement.
 */
function enregistrer_solde_vu(int $compteId, int $cents, string $date): array
{
    return transaction(function () use ($compteId, $cents, $date) {
        $c = q('SELECT * FROM comptes WHERE id = ? FOR UPDATE', [$compteId])->fetch();
        if (!$c) throw new InvalidArgumentException('Compte inconnu.');
        if ($c['type'] === 'placement') {
            // Un placement n'a pas de transactions : la valeur notée fait foi, sans rapprochement.
            q('INSERT INTO soldes (compte_id, rapporte_le, date_solde, solde_cents, attendu_cents, ecart_cents, concilie, depart) VALUES (?, ?, ?, ?, ?, 0, 1, 0)', [$compteId, maintenant_utc(), $date, $cents, $cents]);
            journaliser('valeur de placement', $c['nom'], null, ['date' => $date, 'valeur_cents' => $cents]);
            return ['attendu' => $cents, 'ecart' => 0, 'concilie' => true, 'depart' => false];
        }
        $depart = $c['ancre_date'] === null;
        if ($depart) {
            $etats = etats_banque_comptes();
            $r = q("SELECT COALESCE(SUM(montant_cents), 0) s, MIN(date_tx) d FROM transactions WHERE compte_id = ? AND source <> 'manuelle'
                    AND etat_banque IN $etats AND etat_vie <> 'quarantaine' AND date_tx <= ?", [$compteId, $date])->fetch();
            $ancreDate = jour_plus($r['d'] ?? $date, -1);
            q('UPDATE comptes SET ancre_solde_cents = ?, ancre_date = ? WHERE id = ?', [$cents - (int)$r['s'], $ancreDate, $compteId]);
            journaliser('point de départ', $c['nom'], ['ancre_solde_cents' => null, 'ancre_date' => null], ['ancre_solde_cents' => $cents - (int)$r['s'], 'ancre_date' => $ancreDate]);
            $c = q('SELECT * FROM comptes WHERE id = ?', [$compteId])->fetch();
        }
        $attendu = solde_calcule($c, $date)['solde'];
        $rap = ['attendu' => $attendu, 'ecart' => $cents - $attendu, 'concilie' => $cents === $attendu];
        q('INSERT INTO soldes (compte_id, rapporte_le, date_solde, solde_cents, attendu_cents, ecart_cents, etat_connexion, synchro_banque_le, concilie, depart, import_id) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, NULL)',
            [$compteId, maintenant_utc(), $date, $cents, $rap['attendu'], $rap['ecart'], $rap['concilie'] ? 1 : 0, $depart ? 1 : 0]);
        journaliser('solde vu à la banque', $c['nom'], null, ['date' => $date, 'solde_cents' => $cents] + $rap);
        return $rap + ['depart' => $depart];
    });
}

/** Ajoute ou remplace le relevé d'un placement (clé : compte + date de fin) et note sa valeur. */
function releve_enregistrer(int $compteId, array $r): void
{
    transaction(function () use ($compteId, $r) {
        $c = q('SELECT * FROM comptes WHERE id = ?', [$compteId])->fetch();
        if (!$c || $c['type'] !== 'placement') throw new InvalidArgumentException('Ce compte n\'est pas un placement.');
        $taux = [];
        foreach ($r['taux'] ?? [] as $t) {
            if (!isset($t['periode'], $t['pc']) || !is_int($t['pc'])) throw new InvalidArgumentException('Taux invalide.');
            $taux[] = ['periode' => mb_substr((string)$t['periode'], 0, 40), 'pc' => $t['pc'], 'methode' => mb_substr((string)($t['methode'] ?? ''), 0, 80)];
        }
        $avant = q('SELECT * FROM releves_placement WHERE compte_id = ? AND date_fin = ?', [$compteId, $r['date_fin']])->fetch() ?: null;
        q('DELETE FROM releves_placement WHERE compte_id = ? AND date_fin = ?', [$compteId, $r['date_fin']]);
        q('INSERT INTO releves_placement (compte_id, date_debut, date_fin, valeur_debut_cents, cotisations_cents, retraits_cents, valeur_fin_cents, cout_cents, taux, source, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$compteId, $r['date_debut'] ?? null, $r['date_fin'], $r['valeur_debut'] ?? null, $r['cotisations'] ?? null, $r['retraits'] ?? null, $r['valeur_fin'], $r['cout'] ?? null,
             $taux ? json_encode($taux, JSON_UNESCAPED_UNICODE) : null, mb_substr((string)($r['source'] ?? ''), 0, 120), maintenant_utc()]);
        journaliser('relevé de placement', $c['nom'], $avant, $r);
        enregistrer_solde_vu($compteId, $r['valeur_fin'], $r['date_fin']);
    });
}

/**
 * Écrit le budget d'une catégorie pour une période (ajout ou mise à jour) et le journalise. Rien n'est écrit si la période a déjà
 * exactement ce montant. $avantHerite : le journal note comme « avant » le budget repris d'une période précédente (sinon la ligne exacte, ou rien).
 */
function enregistrer_budget(int $cat, string $periode, int $cents, string $libelle, bool $avantHerite = true): void
{
    $ligne = q('SELECT montant_cents FROM budget WHERE categorie_id = ? AND periode = ?', [$cat, $periode])->fetchColumn();
    if ($ligne !== false && (int)$ligne === $cents) return;
    $avant = $avantHerite ? budget_de($cat, $periode) : ($ligne === false ? null : (int)$ligne);
    q('INSERT INTO budget (categorie_id, periode, montant_cents, confirme_le) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE montant_cents = VALUES(montant_cents), confirme_le = VALUES(confirme_le)', [$cat, $periode, $cents, maintenant_utc()]);
    journaliser('budget', $libelle, $avant, $cents);
}

function lire_montant(string $champ, bool $requis = true): ?int
{
    $v = montant_parse((string)($_POST[$champ] ?? ''));
    if ($requis && $v === null) throw new InvalidArgumentException('Montant requis.');
    return $v;
}

/** Valeur saisie vers valeur stockée, validée par le type et les bornes. */
function reglage_valider(array $r, string $saisie): string
{
    $t = $r['type'];
    if ($t === 'bool') return $saisie === '1' ? '1' : '0';
    if ($t === 'choix') { if (!in_array($saisie, explode(',', (string)$r['choix']), true)) throw new InvalidArgumentException('Choix invalide.'); return $saisie; }
    if ($t === 'texte') { $s = trim($saisie); if (mb_strlen($s) < (int)$r['minimum'] || mb_strlen($s) > (int)$r['maximum']) throw new InvalidArgumentException('Longueur invalide.'); return $s; }
    $v = $t === 'montant' ? montant_parse($saisie) : (preg_match('/^-?\d{1,12}$/', trim($saisie)) ? (int)trim($saisie) : null); // technique
    if ($v === null) throw new InvalidArgumentException('Valeur invalide.');
    if ($r['minimum'] !== null && $v < (int)$r['minimum']) throw new InvalidArgumentException('Sous le minimum permis.');
    if ($r['maximum'] !== null && $v > (int)$r['maximum']) throw new InvalidArgumentException('Au-dessus du maximum permis.');
    if (in_array($r['cle'], ['saisie_compte_debit', 'saisie_compte_credit'], true) && $v !== 0 && !isset(comptes()[$v])) throw new InvalidArgumentException('Aucun compte actif ne porte ce numéro.');
    return (string)$v;
}

