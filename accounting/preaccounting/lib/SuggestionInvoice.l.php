<?php
namespace preaccounting;

/**
 * Rapprochement des factures
 */
Class SuggestionInvoiceLib {

	public static function scoreInvoiceReference(?string $invoiceRef, string $bankLabel): int {
    // --- Préparation ---
		if($invoiceRef === NULL) {
			return 0;
		}
    $sig = self::extractInvoiceSignature($invoiceRef);
    if (empty($sig['nums'])) {
        return 0;
    }

    $label = mb_strtolower($bankLabel, 'UTF-8');
    $bankNums = self::extractBankNumbers($label);
    $hasContext = self::hasInvoiceContext($label);

    $score = 0;

    // --- Identifier année et numéro(s) ---
    $year = null;
    $numbers = [];

    foreach ($sig['nums'] as $n) {
        if (preg_match('/^20\d{2}$/', $n)) {
            $year = $n;
        } else {
            $numbers[] = $n;
        }
    }

    // --- Scoring des numéros ---
    foreach ($numbers as $num) {
        if (!in_array($num, $bankNums, true)) {
            continue;
        }

        $len = strlen($num);

        // numéro long = très fiable
        if ($len >= 4) {
            $score += 150;
        }
        // numéro court accepté uniquement avec contexte facture
        elseif ($hasContext) {
            $score += 80;
        }
    }

    // --- Scoring de l'année ---
    if ($year !== null && in_array($year, $bankNums, true)) {
        $score += 60;
    }

    // --- Bonus combinaison année + numéro ---
    if (
        $year !== null &&
        in_array($year, $bankNums, true)
    ) {
        foreach ($numbers as $num) {
            if (in_array($num, $bankNums, true)) {
                $score += 50;
                break;
            }
        }
    }

    // --- Bonus préfixe alpha (fa, fact, sj, etc.) ---
    foreach ($sig['alpha'] as $a) {
        if (preg_match('/\b' . preg_quote($a, '/') . '\b/', $label)) {
            $score += 40;
            break;
        }
    }

    // --- Bonus contexte facture ---
    if ($hasContext) {
        $score += 40;
    }

    // --- Bonus fiabilité : numéro court + année + contexte ---
    if ($hasContext && $year !== null) {
        foreach ($numbers as $num) {
            if (
                strlen($num) <= 2 &&
                in_array($num, $bankNums, true)
            ) {
                $score += 40;
                break;
            }
        }
    }

    // --- Sécurité anti-faux positifs ---
    // Numéro court sans contexte facture → rejet
    if (!$hasContext) {
        foreach ($numbers as $num) {
            if (strlen($num) <= 2 && in_array($num, $bankNums, true)) {
                return 0;
            }
        }
    }

    return $score;
	}

	/**
	 * Une banque découpe souvent une référence et n'en garde que les chiffres : « FA-2026-421 » s'y écrit
	 * « 2026 421 ». La référence se reconnaît alors quand tous ses nombres s'y suivent, dans son ordre,
	 * séparés par des espaces ou une ponctuation, sans mot de contexte. Il en faut deux au moins, dont
	 * une année : un numéro court seul se trouve au hasard dans un libellé, collé à son année il ne s'y
	 * trouve plus. Les zéros de tête ne comptent pas, d'un côté comme de l'autre (« 2026-0421 »).
	 *
	 * La suite ne prolonge pas une date écrite avec ses séparateurs collés : « 03/04/2026 1 » ou
	 * « 2026-05-12 » portent une année suivie d'un nombre sans écrire aucune référence. Une date à
	 * espaces (« juin 2026 1 ») n'est pas écartée : elle s'écrit comme une référence que la banque
	 * a réduite à « 2026 5 », et refuser l'une perdrait l'autre.
	 */
	public static function matchesYearAndNumber(string $reference, string $label): bool {

		preg_match_all('/\d+/', $reference, $matches);
		$numbers = $matches[0];

		if(
			count($numbers) < 2 or
			array_filter($numbers, fn(string $number) => preg_match('/^20\d{2}$/', $number) === 1) === []
		) {
			return FALSE;
		}

		$pattern = implode('[^\p{L}\p{N}]{1,3}', array_map(
			fn(string $number) => '0*'.preg_quote(ltrim($number, '0') ?: '0', '/'),
			$numbers
		));

		return preg_match('/(?<!\p{N})(?<!\d[\/.\-])'.$pattern.'(?!\p{N})(?![\/.\-]\d)/u', $label) === 1;

	}

	private static function extractInvoiceSignature(string $ref): array {
    $ref = mb_strtolower($ref, 'UTF-8');

    preg_match_all('/[a-z]+/', $ref, $alpha);
    preg_match_all('/\d+/', $ref, $nums);

    return [
        'alpha' => $alpha[0] ?? [],
        'nums'  => array_map(
            fn($n) => ltrim($n, '0'),
            $nums[0] ?? []
        ),
    ];
	}

	private static function extractBankNumbers(string $label): array {
    preg_match_all('/\d+/', $label, $m);
    return $m[0] ?? [];
	}


	private static function hasInvoiceContext(string $label): bool {
    $label = mb_strtolower($label, 'UTF-8');

    return preg_match(
        '/\b(fa|fact|facture|inv|invoice|regl|reglement)\b/',
        $label
    ) === 1;
	}



}
