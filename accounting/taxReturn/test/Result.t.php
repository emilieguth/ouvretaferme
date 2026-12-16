<?php
namespace taxReturn;

/**
 * La section B de la 2139-B (ResultLib), depuis des cases, des soldes et des saisies posés
 * à la main : aucune requête.
 *
 * Les chiffres reprennent ceux de la planche de l'incrément 3 : une structure en 2025 (FJ 20 632, 22 000 € en
 * 64117002) et en 2024 (FJ −3 937, 20 000 € en 64130020, la piste 6413).
 *
 * Lancement : dev/test package=taxReturn file=Result
 */
class ResultTest extends \Test {

	private const NO_DISPOSAL = ['long' => 0, 'short' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0];

	private function compute(
		int $fj,
		array $balances = [],
		bool $isIndividual = FALSE,
		array $disposalTotals = self::NO_DISPOSAL,
		bool $hasUnclassifiedDisposals = FALSE,
		?int $collectedVat = NULL,
		array $entries = [],
		array $lines = [],
		int $ey = 0,
		bool $isEmpty = FALSE,
		bool $hasVat = FALSE,
		?int $operatorDebit = NULL,
		?int $shortExempt = NULL,
		?int $entryReceivables = NULL,
		?int $microGrants = NULL,
		?int $grantsLeft = NULL,
		array $excessReintegration = ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []],
		array $nonDeductibleDepreciation = ['dotation' => NULL, 'recovery' => NULL],
	): array {

		return ResultLib::compute(['FJ' => $fj, 'EY' => $ey], $balances, $isIndividual, $disposalTotals + self::NO_DISPOSAL, $hasUnclassifiedDisposals, $collectedVat, $entries, $lines, $isEmpty, $hasVat, $operatorDebit, $shortExempt, $entryReceivables, $microGrants, $grantsLeft, $excessReintegration, $nonDeductibleDepreciation);

	}

	private function line(?string $key, ?string $label, int $value, ?int $computed = NULL, ?int $id = NULL): array {

		return ['id' => $id, 'key' => $key, 'label' => $label, 'value' => $value, 'computed' => $computed];

	}

	/** Les natures d'écart présentes, une nature sans écart valant une liste vide */
	private function getNatures(array $gaps): array {
		return array_keys(array_filter($gaps, fn($gap) => $gap !== []));
	}

	/** Un élément ne se compare que par identité : l'associé d'un calcul changé se vérifie à part */
	private function withoutAssociate(array $changed): array {
		return array_map(fn($entry) => array_diff_key($entry, ['associate' => TRUE]), $changed);
	}

	/**
	 * Les lignes du changement de régime (TaxSystemChangeLib) : les créances du bilan d'entrée en FP, les reprises
	 * des subventions du micro-BA en FR, et en FP les subventions non encore rapportées du dernier exercice au réel. Elles entrent au résultat fiscal et au revenu brut social comme
	 * toute ligne de FP et de FR, et restent absentes quand il n'y a rien à reporter.
	 */
	public function testTaxSystemChange(): void {

		$result = $this->compute(10000, isIndividual: TRUE, entryReceivables: 13, microGrants: 2000);

		// Les lignes saisies sans calcul s'affichent toujours, vides
		$computed = fn(array $result, string $group) => array_values(array_diff(array_column($result['lines'][$group], 'key'), ResultLib::ENTERED_LINES));

		$this->assertEquals([ResultLib::ENTRY_RECEIVABLES], $computed($result, ResultLib::REINTEGRATIONS), 'la ligne des créances en FP');
		$this->assertEquals([ResultLib::MICRO_GRANTS], $computed($result, ResultLib::DEDUCTIONS), 'la ligne des subventions en FR');
		$this->assertEquals([13, 2000], [$result['cases']['FP']['value'], $result['cases']['FR']['value']], 'FP et FR');
		$this->assertEquals(8013, $result['cases']['FS']['value'], 'FS = 10 000 + 13 − 2 000');
		$this->assertEquals(8013, $result['cases']['HP']['value'], 'le revenu brut social les compte aussi');

		$deficit = $this->compute(-500, isIndividual: TRUE, entryReceivables: 13);
		$this->assertEquals([NULL, 487], [$deficit['cases']['FS']['value'], $deficit['cases']['FT']['value']], 'la ligne réduit un déficit comme elle augmente un bénéfice');

		// Le dernier exercice au réel avant le micro-BA (CGI ann. III, art. 38 sexdecies OD) : un calcul à 0 garde sa ligne
		$last = $this->compute(10000, isIndividual: TRUE, grantsLeft: 7000);
		$this->assertEquals([[ResultLib::GRANTS_LEFT], 7000, 17000], [$computed($last, ResultLib::REINTEGRATIONS), $last['cases']['FP']['value'], $last['cases']['FS']['value']], 'les subventions non encore rapportées en FP');
		$this->assertEquals([ResultLib::GRANTS_LEFT], $computed($this->compute(10000, isIndividual: TRUE, grantsLeft: 0), ResultLib::REINTEGRATIONS), 'un calcul à 0 garde sa ligne');

		$none = $this->compute(10000, isIndividual: TRUE);
		$this->assertEquals([[], []], [$computed($none, ResultLib::REINTEGRATIONS), $computed($none, ResultLib::DEDUCTIONS)], 'rien à reporter, aucune ligne');

	}

	/** CL-86 : rien de saisi ni de pré-calculé, FK recopie FJ et FS l'égale, les cases saisies sont vides. */
	/**
	 * L'excédent d'amortissement des fiches (FixedAssetLib::getExcessReintegration()) : FN le réintègre, une ligne de FR
	 * déduit ce que le fiscal rattrape (BOI-BIC-AMT-10-40-10 § 40), et une saisie de FN remplace le calcul, comme FM.
	 */
	public function testExcessReintegration(): void {

		$excess = ['reintegrated' => 47, 'deducted' => 73, 'assets' => []];

		$result = $this->compute(10000, excessReintegration: $excess);

		$this->assertEquals([ResultLib::PRECOMPUTED, 47, 47, FALSE], [$result['cases']['FN']['nature'], $result['cases']['FN']['computed'], $result['cases']['FN']['value'], $result['cases']['FN']['isManual']], 'FN pré-calculée depuis les fiches');
		$this->assertEquals(73, ResultLib::getPrecomputedLine($result, ResultLib::DEDUCTIONS, ResultLib::REINTEGRATED_DEDUCTED)['value'], 'la déduction sur sa ligne de FR');
		$this->assertEquals([73, 10000 + 47 - 73], [$result['cases']['FR']['value'], $result['cases']['FS']['value']], 'FR et le résultat fiscal');

		// La part d'un véhicule de tourisme au-delà de son plafond s'ajoute par une saisie, qui garde le calcul d'alors
		$result = $this->compute(10000, entries: ['FN' => ['value' => 547, 'computed' => 47]], excessReintegration: $excess);

		$this->assertEquals([547, 47, TRUE, NULL], [$result['cases']['FN']['value'], $result['cases']['FN']['computed'], $result['cases']['FN']['isManual'], $result['cases']['FN']['changed']], 'la saisie remplace le calcul');
		$this->assertEquals(10000 + 547 - 73, $result['cases']['FS']['value'], 'le résultat fiscal compte la saisie');

		// Une saisie de FN d'avant le calcul n'a pas de valeur calculée : elle reste la valeur, et signale le calcul apparu
		$result = $this->compute(10000, entries: ['FN' => ['value' => 450, 'computed' => NULL]], excessReintegration: $excess);

		$this->assertEquals([450, TRUE, ['from' => NULL, 'to' => 47]], [$result['cases']['FN']['value'], $result['cases']['FN']['isManual'], $result['cases']['FN']['changed']], 'une saisie d\'avant le calcul reste une surcharge');

		// Sans fiche concernée, la part d'un véhicule de tourisme se saisit de même : la saisie est la valeur, sans calcul à
		// signaler
		$result = $this->compute(10000, entries: ['FN' => ['value' => 450, 'computed' => NULL]]);

		$this->assertEquals([450, NULL, TRUE, NULL, 10450], [$result['cases']['FN']['value'], $result['cases']['FN']['computed'], $result['cases']['FN']['isManual'], $result['cases']['FN']['changed'], $result['cases']['FS']['value']], 'une saisie sans calcul est la valeur de FN');

		// Sans fiche concernée, FN reste vide et sans marque, comme une case optionnelle
		$result = $this->compute(10000);

		$this->assertEquals([NULL, FALSE, NULL], [$result['cases']['FN']['value'], $result['cases']['FN']['isToFill'], ResultLib::getPrecomputedLine($result, ResultLib::DEDUCTIONS, ResultLib::REINTEGRATED_DEDUCTED)], 'aucune fiche, ni FN ni ligne de FR');

	}

	/**
	 * Une dépréciation de 20 € dont 8 € non déductibles (BOI-BIC-PROV-40-10-10 § 430) : l'exercice de la dotation, les
	 * 8 € font une ligne pré-calculée du cadre C, donc HK et la ligne du cadre C de FP ; l'exercice de la reprise, ils
	 * se déduisent sur une ligne de FR. La part déductible, 12 €, est dans le résultat comptable et ne paraît nulle part.
	 */
	public function testNonDeductibleDepreciation(): void {

		$amount = 20;
		$deductible = 12;
		$nonDeductible = $amount - $deductible;

		$dotation = $this->compute(10000, nonDeductibleDepreciation: ['dotation' => $nonDeductible, 'recovery' => NULL]);

		$this->assertEquals($nonDeductible, ResultLib::getPrecomputedLine($dotation, ResultLib::PROVISIONS, ResultLib::DEPRECIATION_NOT_DEDUCTIBLE)['value'], 'la ligne du cadre C');
		$this->assertEquals([$nonDeductible, $nonDeductible], [$dotation['cases']['HK']['value'], ResultLib::getPrecomputedLine($dotation, ResultLib::REINTEGRATIONS, ResultLib::NOT_DEDUCTIBLE)['value']], 'HK, et la ligne de FP qui reprend le cadre C');
		$this->assertEquals([$nonDeductible, NULL, 10000 + $nonDeductible], [$dotation['cases']['FP']['value'], $dotation['cases']['FR']['value'], $dotation['cases']['FS']['value']], 'réintégrée au résultat fiscal');

		// Le cadre C additionne la ligne pré-calculée et ses lignes fixes saisies
		$withPaidLeave = $this->compute(10000, lines: [ResultLib::PROVISIONS => [$this->line(ResultLib::PAID_LEAVE, NULL, 300)]], nonDeductibleDepreciation: ['dotation' => $nonDeductible, 'recovery' => NULL]);
		$this->assertEquals(300 + $nonDeductible, $withPaidLeave['cases']['HK']['value'], 'HK compte les deux lignes');

		$recovery = $this->compute(10000, nonDeductibleDepreciation: ['dotation' => NULL, 'recovery' => $nonDeductible]);

		$this->assertEquals($nonDeductible, ResultLib::getPrecomputedLine($recovery, ResultLib::DEDUCTIONS, ResultLib::DEPRECIATION_RECOVERED)['value'], 'la ligne de FR');
		$this->assertEquals([NULL, NULL, $nonDeductible, 10000 - $nonDeductible], [$recovery['cases']['HK']['value'], $recovery['cases']['FP']['value'], $recovery['cases']['FR']['value'], $recovery['cases']['FS']['value']], 'déduite du résultat fiscal, sans rien au cadre C');

		// La ligne se corrige comme toute ligne pré-calculée, et garde le calcul qu'elle remplace
		$manual = $this->compute(10000, lines: [ResultLib::PROVISIONS => [$this->line(ResultLib::DEPRECIATION_NOT_DEDUCTIBLE, NULL, 10, $nonDeductible, 1)]], nonDeductibleDepreciation: ['dotation' => $nonDeductible, 'recovery' => NULL]);
		$line = ResultLib::getPrecomputedLine($manual, ResultLib::PROVISIONS, ResultLib::DEPRECIATION_NOT_DEDUCTIBLE);
		$this->assertEquals([10, $nonDeductible, TRUE, 10], [$line['value'], $line['computed'], $line['isManual'], $manual['cases']['HK']['value']], 'la saisie remplace le calcul');

		$none = $this->compute(10000);
		$this->assertEquals([NULL, NULL], [ResultLib::getPrecomputedLine($none, ResultLib::PROVISIONS, ResultLib::DEPRECIATION_NOT_DEDUCTIBLE), ResultLib::getPrecomputedLine($none, ResultLib::DEDUCTIONS, ResultLib::DEPRECIATION_RECOVERED)], 'sans part non déductible, aucune ligne');

	}

	public function testEmpty(): void {

		$result = $this->compute(12000, isIndividual: TRUE);

		$this->assertEquals([12000, NULL], [$result['cases']['FK']['value'], $result['cases']['FL']['value']], 'R53 : un bénéfice va en FK');
		$this->assertEquals([12000, NULL], [$result['cases']['FS']['value'], $result['cases']['FT']['value']], 'R64 : FS égale FK');
		$this->assertEquals([12000, NULL], [$result['cases']['HP']['value'], $result['cases']['HO']['value']], 'R65 : HP aussi');
		$this->assertEquals([NULL, NULL, NULL, NULL], [$result['cases']['FM']['value'], $result['cases']['FN']['value'], $result['cases']['FP']['value'], $result['cases']['FR']['value']], 'R70 : vides, pas zéro');
		$this->assertEquals([[ResultLib::SHORT_REPORTED, NULL], [ResultLib::DEP_REPORTED, NULL]], array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['FP']), 'FP ne porte que ses deux lignes saisies, les fractions de plus-value à court terme rapportées et les réintégrations de déductions, vides');
		$this->assertEquals([[ResultLib::SOCIAL_CONTRIBUTIONS, NULL], [ResultLib::PAID_LEAVE, NULL]], array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['provisions']), 'le cadre C ne porte que la CSG non déductible puis les congés à payer, vides, qui laissent HK vide');
		$this->assertEquals([NULL, NULL], [$result['cases']['HK']['value'], $result['cases']['HN']['value']], 'sans CSG non déductible saisie, ni HK ni HN');
		$this->assertEquals([[ResultLib::DEP, NULL], [ResultLib::SHORT_DEFERRED, NULL]], array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['FR']), 'FR ne porte que la DEP et la part différée, vides, qui laissent FR vide');
		$this->assertEquals([], $result['hints'], 'pas de piste pour une entreprise individuelle');
		$this->assertEquals([], $this->getNatures($result['gaps']), 'aucun écart');

	}

	/** R54 : FM selon la forme juridique ; 641 (conjoint, salariés) n'y est jamais, 64116 non plus (e2). */
	public function testCompensation(): void {

		$balances = [
			'64400000' => 5000.40,
			'64116000' => 12000.0,
			'64117002' => 22000.0,
			'64110000' => 30000.0,
		];

		$company = $this->compute(20632, $balances);
		$this->assertEquals(27000, $company['cases']['FM']['value'], 'société : 644 et 64117');
		$this->assertEquals(['64400000', '64117002'], array_map(strval(...), array_keys($company['accounts']['FM'])), 'R77 : FM s\'ouvre sur ses comptes');
		$this->assertEquals([['account' => '64116', 'amount' => 12000, 'accounts' => ['64116000' => 12000.0]]], $company['hints'], 'e2 : 64116, associés d\'exploitation, n\'est qu\'une piste');

		$individual = $this->compute(20632, $balances, isIndividual: TRUE);
		$this->assertEquals(5000, $individual['cases']['FM']['value'], 'entreprise individuelle : 644 seul');

		$this->assertEquals(20632 + 27000, $company['cases']['FS']['value'], 'R64 : FM s\'ajoute au résultat');

	}

	/** R55, V2, CL-92, CL-104 : la piste 6413 d'une société sans 644, 64116 ni 64117, reprise par une saisie manuelle. */
	public function testHint(): void {

		$balances = ['64130020' => 20000.0, '64110000' => 30000.0];

		$result = $this->compute(-3937, $balances);

		$this->assertEquals([['account' => '6413', 'amount' => 20000, 'accounts' => ['64130020' => 20000.0]]], $result['hints'], 'la piste porte le solde de 6413');
		$this->assertEquals(NULL, $result['cases']['FM']['value'], '6413 n\'entre pas dans FM');
		$this->assertEquals([NULL, 3937], [$result['cases']['FS']['value'], $result['cases']['FT']['value']], 'le déficit reste un déficit');

		$taken = $this->compute(-3937, $balances, entries: ['FM' => ['value' => 20000, 'computed' => NULL]]);

		$this->assertEquals([20000, NULL, TRUE, NULL], [$taken['cases']['FM']['value'], $taken['cases']['FM']['computed'], $taken['cases']['FM']['isManual'], $taken['cases']['FM']['changed']], 'reprise : saisie manuellement, calcul vide à côté, rien n\'a changé');
		$this->assertEquals([16063, NULL], [$taken['cases']['FS']['value'], $taken['cases']['FT']['value']], 'CL-92 : le déficit effacé par la réintégration');

		$this->assertEquals([], $this->compute(-3937, $balances, isIndividual: TRUE)['hints'], 'pas de piste pour une entreprise individuelle');
		$this->assertEquals(['6413'], array_column($this->compute(-3937, $balances + ['64117002' => 1.0])['hints'], 'account'), 'Y10 : la piste reste quand FM a ses propres comptes');
		$this->assertEquals([], $this->compute(-3937, ['64130020' => 0.004])['hints'], 'un solde nul n\'ouvre pas de piste');

	}

	/** Les deux pistes se rendent sous FM : le compte y est une chaîne, pas une clé que PHP changerait en entier. */
	public function testHintRows(): void {

		$result = $this->compute(-3937, ['64116000' => 12000.0, '64130020' => 20000.0]);

		$eStructure = new \structure\Structure(['id' => 1]);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'eDepositShown' => new Deposit()]);

		$rows = new ResultUi()->getCaseRows($eStructure, $eFinancialYear, 'FM', $result, FALSE);

		$this->assertEquals(['64116', '6413'], array_column($result['hints'], 'account'), 'les deux pistes, chacune sous son compte en chaîne');
		$this->assertDiffer('', $rows, 'et se rendent sous FM');

	}

	/** Y10 : une réintégration n'est jamais négative, FM créditrice vaut 0 et l'écart le dit. */
	public function testCompensationCredit(): void {

		$result = $this->compute(20632, ['64400000' => 1000.0, '64117002' => -3500.0]);

		$this->assertEquals([0, 0], [$result['cases']['FM']['value'], $result['cases']['FM']['computed']], 'FM ramenée à 0');
		$this->assertEquals(['amount' => 2500, 'accounts' => ['64400000' => 1000.0, '64117002' => -3500.0]], $result['gaps']['compensationCredit'], 'l\'écart porte le solde créditeur et ses comptes');
		$this->assertEquals(20632, $result['cases']['FS']['value'], 'FS ne retire rien');

		$this->assertEquals([], $this->compute(20632, ['64117002' => 3500.0])['gaps']['compensationCredit'], 'un solde débiteur ne lève rien');

	}

	/** R68, CL-106 : le calcul change sous une case saisie manuellement, la valeur saisie reste et l'écart se signale. */
	public function testChanged(): void {

		$result = $this->compute(20632, ['64117002' => 18000.0], entries: ['FM' => ['value' => 20000, 'computed' => 0]]);

		$this->assertEquals([20000, 18000], [$result['cases']['FM']['value'], $result['cases']['FM']['computed']], 'la valeur saisie reste, la valeur calculée suit');
		$this->assertEquals(['from' => 0, 'to' => 18000], $result['cases']['FM']['changed'], 'l\'ancien et le nouveau calcul');
		$this->assertEquals([['code' => 'FM', 'key' => NULL, 'value' => 20000, 'from' => 0, 'to' => 18000]], $this->withoutAssociate($result['gaps']['changed']), 'les contrôles le listent');
		$this->assertEquals(TRUE, $result['gaps']['changed'][0]['associate']->empty(), 'sans associé, la section B n\'en porte pas');

		$unchanged = $this->compute(20632, ['64117002' => 18000.0], entries: ['FM' => ['value' => 20000, 'computed' => 18000]]);
		$this->assertEquals([NULL, []], [$unchanged['cases']['FM']['changed'], $unchanged['gaps']['changed']], 'même calcul qu\'à la saisie : rien à signaler');

	}

	/** R58, R59, R60, R61 : les lignes de FP et FR, pré-calculées puis libres, et le cadre C qui fait HK et une ligne de FP. */
	public function testLines(): void {

		$result = $this->compute(10000, disposalTotals: ['long' => -1500, 'short' => 0, 'deferred' => 0], lines: [
			'provisions' => [$this->line(NULL, 'CSG non déductible et CRDS', 1240, id: 1)],
			'FP' => [$this->line(NULL, 'Centre de gestion', 915, id: 2)],
			'FR' => [$this->line(NULL, 'Indemnités journalières', 600, id: 3)],
		]);

		$this->assertEquals(1240, $result['cases']['HK']['value'], 'R59 : le cadre C fait HK');
		$this->assertEquals(
			[[ResultLib::LONG_LOSS, 1500], [ResultLib::NOT_DEDUCTIBLE, 1240], [ResultLib::SHORT_REPORTED, NULL], [ResultLib::DEP_REPORTED, NULL], [NULL, 915]],
			array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['FP']),
			'R58 : la moins-value à long terme et le cadre C d\'abord, puis les fractions rapportées (e4), puis les lignes libres'
		);
		$this->assertEquals(3655, $result['cases']['FP']['value'], 'FP est la somme de ses lignes');
		$this->assertEquals(600, $result['cases']['FR']['value'], 'FR aussi');
		$this->assertEquals(10000 + 3655 - 600, $result['cases']['FS']['value'], 'R64 : HK, déjà dans FP, ne s\'ajoute pas une seconde fois');

		$gain = $this->compute(3000, disposalTotals: ['long' => 8000, 'short' => 0, 'deferred' => 0]);
		$this->assertEquals([[ResultLib::LONG_GAIN, 8000], [ResultLib::DEP, NULL], [ResultLib::SHORT_DEFERRED, NULL]], array_map(fn($line) => [$line['key'], $line['value']], $gain['lines']['FR']), 'R61 : la plus-value nette à long terme en FR, puis la DEP et la part différée');
		$this->assertEquals([NULL, 5000], [$gain['cases']['FS']['value'], $gain['cases']['FT']['value']], 'CL-93 : le bénéfice devient un déficit fiscal, en valeur absolue');

	}

	/**
	 * Les amortissements différés en contravention à l'article 39 B réintégrés en FP, sur l'exemple du
	 * BOI-BIC-PVMV-20-10 § 390 : un bien de 60 000 € amorti de 13 500 € dans les comptes, 4 500 € différés,
	 * cédé 63 000 € après deux ans. Le résultat comptable porte 16 500 € de plus-value, le cadre E 21 000 €,
	 * dont 3 000 € à long terme que FR retire : FS doit contenir 18 000 € de court terme.
	 */
	public function testDisposalDeferred(): void {

		$gain = $this->compute(16500, disposalTotals: ['long' => 3000, 'short' => 18000, 'deferred' => 4500]);
		$this->assertEquals(4500, array_column($gain['lines']['FP'], 'value', 'key')[ResultLib::DISPOSAL_DEFERRED], 'le différé se réintègre en FP');
		$this->assertEquals(16500 + 4500 - 3000, $gain['cases']['FS']['value'], '§ 390 : FS contient les 18 000 € de court terme');

		// 39 duodecies 4 b : un bien de 30 000 € jamais amorti, 6 000 € différés, mis au rebut
		$loss = $this->compute(-30000, disposalTotals: ['long' => 0, 'short' => -24000, 'deferred' => 6000]);
		$this->assertEquals(6000, array_column($loss['lines']['FP'], 'value', 'key')[ResultLib::DISPOSAL_DEFERRED], 'la moins-value déduite perd le différé');
		$this->assertEquals(24000, $loss['cases']['FT']['value'], 'le déficit fiscal ne garde que la moins-value du cadre E');

		$none = $this->compute(16500, disposalTotals: ['long' => 3000, 'short' => 18000, 'deferred' => 0]);
		$this->assertFalse(in_array(ResultLib::DISPOSAL_DEFERRED, array_column($none['lines']['FP'], 'key'), TRUE), 'sans différé, pas de ligne');

	}

	/**
	 * BOI-BIC-PVMV-20-30-10 § 380 : un tracteur de 60 000 €, 38 000 € amortis, sinistré le 30/06/2025, sa valeur
	 * nette de 22 000 € passée au 657, indemnisé 64 000 € le 10/02/2026. En 2025, le résultat comptable de 10 000 €
	 * porte la charge sans aucune cession au cadre E, et FP la réintègre. En 2026, il porte les 64 000 € du 757, le
	 * cadre E la cession entière (38 000 € à court terme, 4 000 € à long terme), et FR déduit la valeur nette.
	 * Sur les deux exercices, FS porte le résultat comptable moins le seul long terme.
	 */
	public function testLossIndemnityAfterExit(): void {

		$ended = $this->compute(10000, disposalTotals: ['lossReintegrated' => 22000]);
		$this->assertEquals(22000, array_column($ended['lines']['FP'], 'value', 'key')[ResultLib::LOSS_REINTEGRATED], 'la valeur nette se réintègre l\'exercice du sinistre');
		$this->assertFalse(in_array(ResultLib::LOSS_DEDUCTED, array_column($ended['lines']['FR'], 'key'), TRUE), 'rien à déduire l\'exercice du sinistre');
		$this->assertEquals(32000, $ended['cases']['FS']['value']);

		$indemnity = $this->compute(70000, disposalTotals: ['long' => 4000, 'short' => 38000, 'lossDeducted' => 22000]);
		$this->assertEquals([ResultLib::LONG_GAIN => 4000, ResultLib::LOSS_DEDUCTED => 22000], array_intersect_key(array_column($indemnity['lines']['FR'], 'value', 'key'), [ResultLib::LONG_GAIN => TRUE, ResultLib::LOSS_DEDUCTED => TRUE]), 'la valeur nette se déduit l\'exercice de l\'accord');
		$this->assertFalse(in_array(ResultLib::LOSS_REINTEGRATED, array_column($indemnity['lines']['FP'], 'key'), TRUE), 'rien à réintégrer l\'exercice de l\'accord');
		$this->assertEquals(44000, $indemnity['cases']['FS']['value']);

		$this->assertEquals(10000 + 70000 - 4000, $ended['cases']['FS']['value'] + $indemnity['cases']['FS']['value'], 'la charge ne se compte qu\'une fois sur les deux exercices');

	}

	/**
	 * 2139-NOT-SD, rubrique HM : la déduction exceptionnelle, la CSG déductible passée en 63 par un
	 * entrepreneur individuel, et ce qui se saisit en lignes libres.
	 */
	public function testSocialAdditions(): void {

		$keys = fn(array $result) => array_map(fn($line) => [$line['key'], $line['value']], $result['lines'][ResultLib::SOCIAL_ADDITIONS]);

		$individual = $this->compute(30000, balances: ['6379' => 2800.4, '6461' => 8000], isIndividual: TRUE, entries: ['HL' => ['value' => 2000, 'computed' => NULL]], lines: [
			ResultLib::SOCIAL_ADDITIONS => [$this->line(NULL, 'Stocks à rotation lente (72 B bis)', 1500)],
		]);

		$this->assertEquals(
			[[ResultLib::EXCEPTIONAL_DEDUCTION, 2000], [ResultLib::DEDUCTIBLE_CONTRIBUTIONS, 2800], [NULL, 1500]],
			$keys($individual)
		);
		$this->assertEquals(6300, $individual['cases']['HM']['value'], 'HM additionne ses lignes');
		$this->assertEquals(['6379' => 2800.4], $individual['accounts'][ResultLib::SOCIAL_ADDITIONS]);

		$company = $this->compute(30000, balances: ['6379' => 2800.4], isIndividual: FALSE);

		$this->assertEquals([[], NULL], [$keys($company), $company['cases']['HM']['value']], 'rien pour une société, dont la CSG des associés ne passe pas par la liasse');

		$credit = $this->compute(30000, balances: ['6379' => -120], isIndividual: TRUE);

		$this->assertEquals([], $keys($credit), 'un 6379 créditeur ne se réintègre pas');

		$manual = $this->compute(30000, balances: ['6379' => 2800], isIndividual: TRUE, lines: [
			ResultLib::SOCIAL_ADDITIONS => [$this->line(ResultLib::DEDUCTIBLE_CONTRIBUTIONS, NULL, 2500, 2700)],
		]);

		$this->assertEquals(2500, $manual['cases']['HM']['value'], 'la ligne se saisit manuellement');
		$this->assertEquals(
			[[ResultLib::SOCIAL_ADDITIONS, ResultLib::DEDUCTIBLE_CONTRIBUTIONS]],
			array_map(fn($gap) => [$gap['code'], $gap['key']], $manual['gaps']['changed']),
			'et son calcul qui a changé se signale'
		);

		$this->assertEquals(['HM', 'HO', 'HP'], array_values(array_diff(ResultLib::getLineDependents(ResultLib::SOCIAL_ADDITIONS), ['FS', 'FT'])));

	}

	/** 2139-NOT-SD, rubrique FR : la plus-value à court terme exonérée de la page 1 se déduit en FR. */
	public function testShortExempt(): void {

		$result = $this->compute(10000, disposalTotals: ['long' => 3000, 'short' => 5000, 'deferred' => 0], shortExempt: 2000);

		$this->assertEquals(
			[[ResultLib::LONG_GAIN, 3000], [ResultLib::SHORT_EXEMPT, 2000], [ResultLib::DEP, NULL], [ResultLib::SHORT_DEFERRED, NULL]],
			array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['FR'])
		);
		$this->assertEquals([5000, 5000], [$result['cases']['FR']['value'], $result['cases']['FS']['value']]);

		$without = $this->compute(10000, shortExempt: 0);

		$this->assertEquals([ResultLib::DEP, ResultLib::SHORT_DEFERRED], array_column($without['lines']['FR'], 'key'), 'à zéro, la ligne ne s\'affiche pas');

	}

	/**
	 * Les charges financières non déductibles du compte de l'exploitant débiteur (BOI-BIC-CHG-50-40-20120912
	 * § 30) : une ligne pré-calculée de FP après les fractions rapportées, absente quand il n'y a rien à
	 * réintégrer ou hors entreprise individuelle, et que la saisie remplace.
	 */
	public function testOperatorDebit(): void {

		$result = $this->compute(10000, isIndividual: TRUE, operatorDebit: 668, lines: [
			'FP' => [$this->line(NULL, 'Centre de gestion', 915, id: 2)],
		]);

		$this->assertEquals(
			[[ResultLib::SHORT_REPORTED, NULL], [ResultLib::DEP_REPORTED, NULL], [ResultLib::OPERATOR_DEBIT, 668], [NULL, 915]],
			array_map(fn($line) => [$line['key'], $line['value']], $result['lines']['FP']),
			'après les fractions rapportées, avant les lignes libres'
		);
		$this->assertEquals([668 + 915, 10000 + 668 + 915], [$result['cases']['FP']['value'], $result['cases']['FS']['value']], 'elle entre dans FP, puis dans FS');

		$none = $this->compute(10000, isIndividual: TRUE);

		$this->assertEquals([[ResultLib::SHORT_REPORTED, ResultLib::DEP_REPORTED], NULL], [array_column($none['lines']['FP'], 'key'), $none['cases']['FP']['value']], 'rien à réintégrer, pas de ligne et FP reste vide (notice 2139, FP)');

		$noneManual = $this->compute(10000, isIndividual: TRUE, lines: [
			'FP' => [$this->line(ResultLib::OPERATOR_DEBIT, NULL, 300, id: 5)],
		]);

		$this->assertEquals([[ResultLib::SHORT_REPORTED, ResultLib::DEP_REPORTED, ResultLib::OPERATOR_DEBIT], 300], [array_column($noneManual['lines']['FP'], 'key'), $noneManual['cases']['FP']['value']], 'rien à réintégrer, une saisie garde la ligne');

		$zero = $this->compute(10000, isIndividual: TRUE, operatorDebit: 0);

		$this->assertEquals([[ResultLib::SHORT_REPORTED, ResultLib::DEP_REPORTED, ResultLib::OPERATOR_DEBIT], 0], [array_column($zero['lines']['FP'], 'key'), $zero['cases']['FP']['value']], 'une ouverture inconnue garde la ligne à 0, pour la corriger');

		$company = $this->compute(10000);

		$this->assertEquals([ResultLib::SHORT_REPORTED, ResultLib::DEP_REPORTED], array_column($company['lines']['FP'], 'key'), 'hors entreprise individuelle, pas de ligne');

		$companyManual = $this->compute(10000, lines: [
			'FP' => [$this->line(ResultLib::OPERATOR_DEBIT, NULL, 300, computed: 668, id: 5)],
		]);

		$this->assertEquals(
			[[ResultLib::SHORT_REPORTED, ResultLib::DEP_REPORTED], NULL, 10000, []],
			[array_column($companyManual['lines']['FP'], 'key'), $companyManual['cases']['FP']['value'], $companyManual['cases']['FS']['value'], $this->withoutAssociate($companyManual['gaps']['changed'])],
			'saisie quand la structure était une entreprise individuelle, la ligne ne survit pas à une société'
		);

		$manual = $this->compute(10000, isIndividual: TRUE, operatorDebit: 668, lines: [
			'FP' => [$this->line(ResultLib::OPERATOR_DEBIT, NULL, 300, computed: 668, id: 5)],
		]);

		$this->assertEquals([300, 668, TRUE], [$manual['lines']['FP'][2]['value'], $manual['lines']['FP'][2]['computed'], $manual['lines']['FP'][2]['isManual']], 'la saisie remplace le calcul, qui reste lisible');
		$this->assertEquals(10300, $manual['cases']['FS']['value'], 'FS prend la saisie');

	}

	/**
	 * Notice 2139, rubrique HN : les indemnités journalières portées en produits se retirent en HN. Aucun
	 * compte ne leur est propre, un produit en 7587 ou en 791 lève seulement l'alerte, sans rien calculer,
	 * chez un exploitant individuel comme dans une société, où HN porte celles des associés (audit du 03/11/2026).
	 */
	public function testReplacementIncome(): void {

		$balances = ['75870000' => -4200.0, '79100000' => -300.0, '7588' => -900.0];

		$individual = $this->compute(30000, balances: $balances, isIndividual: TRUE);

		$this->assertEquals(['amount' => 4500, 'accounts' => ['75870000' => -4200.0, '79100000' => -300.0]], $individual['replacementIncome'], 'le produit des 7587 et 791, sans le 7588');
		$this->assertEquals($individual['replacementIncome'], ResultLib::getGaps($individual)['replacementIncome'], 'l\'écart reprend le produit');
		$this->assertEquals(NULL, $individual['cases']['HN']['value'], 'HN ne change pas');

		$this->assertEquals($individual['replacementIncome'], $this->compute(30000, balances: $balances)['replacementIncome'], 'une société porte en HN les indemnités de ses associés comptées en produits');
		$this->assertEquals([], $this->compute(30000, balances: ['75870000' => 500.0], isIndividual: TRUE)['replacementIncome'], 'un solde débiteur n\'est pas un produit');

	}

	/**
	 * Article 39, 2 du CGI : les amendes et pénalités ne se déduisent pas. Le plan agricole n'a que 658, avec
	 * d'autres charges, le plan comptable général leur donne 6582 : une charge lève l'alerte, sans rien
	 * calculer (audit du 03/11/2026).
	 */
	public function testPenalties(): void {

		$this->assertEquals(['amount' => 750, 'accounts' => ['65800000' => 500.0, '65810000' => 250.0]], ResultLib::getPenalties(['65800000' => 500.0, '65810000' => 250.0, '65700000' => 900.0], TRUE), 'au plan agricole, tout le 658, sans le 657');
		$this->assertEquals([], ResultLib::getPenalties(['65800000' => -500.0], TRUE), 'un solde créditeur n\'est pas une charge');
		$this->assertEquals([], ResultLib::getPenalties(['65800000' => 0.4], TRUE), 'moins d\'un euro après arrondi');

		$this->assertEquals(['amount' => 300, 'accounts' => ['65820000' => 300.0]], ResultLib::getPenalties(['65820000' => 300.0, '65830000' => 800.0, '65880000' => 200.0], FALSE), 'au plan comptable général, le seul 6582');
		$this->assertEquals([], ResultLib::getPenalties(['65830000' => 800.0], FALSE), 'des malis ne sont pas des pénalités');

	}

	/**
	 * R61 précisée le 27/09/2026 : la DEP est une ligne fixe de FR, entre les lignes pré-calculées et les
	 * lignes libres, vide sans rien compter, saisie comme une case, et jamais barrée d'un calcul.
	 */
	public function testDep(): void {

		$result = $this->compute(10000, disposalTotals: ['long' => 3000, 'short' => 0, 'deferred' => 0], lines: [
			'FR' => [
				$this->line(NULL, 'Indemnités journalières', 600, id: 3),
				$this->line(ResultLib::DEP, NULL, 8000, id: 4),
			],
		]);

		$this->assertEquals([ResultLib::LONG_GAIN, ResultLib::DEP, ResultLib::SHORT_DEFERRED, NULL], array_column($result['lines']['FR'], 'key'), 'la DEP suit les lignes pré-calculées, puis la part différée, avant les lignes libres');
		$this->assertEquals(3000 + 8000 + 600, $result['cases']['FR']['value'], 'saisie, elle compte dans FR');
		$this->assertEquals([ResultLib::ENTRY, FALSE, NULL], [$result['lines']['FR'][1]['nature'], $result['lines']['FR'][1]['isManual'], $result['lines']['FR'][1]['computed']], 'elle se saisit sans calcul');
		$this->assertEquals([], $result['gaps']['changed'], 'une DEP saisie n\'est pas un calcul changé');

		$empty = $this->compute(10000, disposalTotals: ['long' => 3000, 'short' => 0, 'deferred' => 0]);

		$this->assertEquals(3000, $empty['cases']['FR']['value'], 'vide, elle ne compte pas');

	}

	/** R62 : une cession sans fiche rend incomplètes les lignes de plus-values et moins-values, pas les autres. */
	public function testIncomplete(): void {

		$result = $this->compute(10000, disposalTotals: ['long' => 8000, 'short' => 0, 'deferred' => 0], hasUnclassifiedDisposals: TRUE, lines: [
			'FR' => [$this->line(NULL, 'Indemnités journalières', 600, id: 3)],
		]);

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], array_column($result['lines']['FR'], 'isIncomplete'), 'la plus-value à long terme seulement');

	}

	/** CL-89 : une seule ligne en FP, puis aucune ; CL-107 : une ligne pré-calculée saisie manuellement dont la cession disparaît. */
	public function testOneLine(): void {

		$one = $this->compute(10000, lines: ['FP' => [$this->line(NULL, 'Centre de gestion', 915, id: 2)]]);
		$this->assertEquals(915, $one['cases']['FP']['value'], 'FP égale sa ligne');

		$none = $this->compute(10000);
		$this->assertEquals(NULL, $none['cases']['FP']['value'], 'sans ligne, FP est vide, pas zéro');

		$gone = $this->compute(10000, lines: ['FR' => [$this->line(ResultLib::LONG_GAIN, NULL, 4000, 4000, id: 5)]]);
		$line = $gone['lines']['FR'][0];

		$this->assertEquals([4000, NULL, ['from' => 4000, 'to' => NULL]], [$line['value'], $line['computed'], $line['changed']], 'la ligne garde sa valeur saisie et signale le calcul passé à rien');
		$this->assertEquals([['code' => 'FR', 'key' => ResultLib::LONG_GAIN, 'value' => 4000, 'from' => 4000, 'to' => NULL]], $this->withoutAssociate($gone['gaps']['changed']), 'les contrôles le listent');

	}

	/** CL-150 : un résultat fiscal nul s'écrit 0 en FS, FT reste vide (R112, qui remplace CL-94 pour FS) ; CL-95 : un revenu brut social négatif va en HO. */
	public function testZeroAndNegative(): void {

		$zero = $this->compute(1000, entries: ['FO' => ['value' => 0, 'computed' => NULL]], lines: ['FR' => [$this->line(NULL, 'Déduction', 1000, id: 1)]]);
		$this->assertEquals([0, NULL], [$zero['cases']['FS']['value'], $zero['cases']['FT']['value']], 'CL-150 : 0 en FS, FT vide');
		$this->assertEquals(0, $zero['cases']['FO']['value'], 'R70 : zéro saisi reste zéro');

		$empty = $this->compute(0, isEmpty: TRUE);
		$this->assertEquals([NULL, NULL], [$empty['cases']['FS']['value'], $empty['cases']['FT']['value']], 'CL-144 : sans écriture, FS et FT restent vides');

		$emptyKept = $this->compute(0, entries: ['FQ' => ['value' => 5000, 'computed' => NULL]], isEmpty: TRUE);
		$this->assertEquals([5000, NULL], [$emptyKept['cases']['FQ']['value'], $emptyKept['cases']['FT']['value']], 'CL-144 : une ancienne saisie ne compose pas de déficit sans écriture');

		$emptyEntered = $this->compute(0, entries: ['FS' => ['value' => 0, 'computed' => NULL]], isEmpty: TRUE);
		$this->assertEquals(0, $emptyEntered['cases']['FS']['value'], 'R70 : un FS saisi reste saisi, même sans écriture');

		$negative = $this->compute(-8000, ey: 3000);
		$this->assertEquals([5000, NULL], [$negative['cases']['HO']['value'], $negative['cases']['HP']['value']], 'CL-95 : HO en valeur absolue, EY compris (R65)');

	}

	/** R65 : HM reprend HL, HN se déduit, le revenu brut social compte EY. */
	public function testSocialIncome(): void {

		$result = $this->compute(10000, ey: 4000, entries: [
			'HL' => ['value' => 2000, 'computed' => NULL],
			'HN' => ['value' => 500, 'computed' => NULL],
		], lines: ['FR' => [$this->line(NULL, '39 decies', 2000, id: 1)]]);

		$this->assertEquals(2000, $result['cases']['HM']['value'], 'HM pré-calculée à HL');
		$this->assertEquals(8000, $result['cases']['FS']['value'], 'HL, un « dont » de FR, ne se retire pas une seconde fois');
		$this->assertEquals(10000 - 2000 + 4000 + 2000 - 500, $result['cases']['HP']['value'], 'V6 : FK − FL + FM + FN + FO + FP − FR + EY + HM − HN');

	}

	/**
	 * R60, R65 : la CSG non déductible et la CRDS d'un entrepreneur individuel, comptées par EY avec tout le
	 * 646 et par FP avec HK, se retirent du revenu brut social par HN (2139-NOT-SD, rubrique HN).
	 */
	public function testSocialContributions(): void {

		$lines = ['provisions' => [$this->line(ResultLib::SOCIAL_CONTRIBUTIONS, NULL, 1200, id: 1)]];

		$individual = $this->compute(30000, isIndividual: TRUE, lines: $lines, ey: 12000);

		$this->assertEquals([1200, 1200], [$individual['cases']['HK']['value'], $individual['cases']['FP']['value']], 'la ligne fixe fait HK et FP comme une ligne libre');
		$this->assertEquals([1200, FALSE], [$individual['cases']['HN']['value'], $individual['cases']['HN']['isManual']], 'HN pré-calculée à la ligne fixe');
		$this->assertEquals(31200, $individual['cases']['FS']['value'], 'le résultat fiscal la réintègre');
		$this->assertEquals(42000, $individual['cases']['HP']['value'], '30 000 + 1 200 + 12 000 − 1 200 : la part non déductible ne compte qu\'une fois');
		$this->assertEquals([], $individual['gaps']['changed'], 'une ligne fixe saisie n\'est pas un calcul changé');

		$withAllowances = $this->compute(30000, isIndividual: TRUE, lines: $lines, ey: 12000, entries: ['HN' => ['value' => 2000, 'computed' => 1200]]);
		$this->assertEquals([2000, 1200, 41200], [$withAllowances['cases']['HN']['value'], $withAllowances['cases']['HN']['computed'], $withAllowances['cases']['HP']['value']], 'HN se saisit manuellement pour y ajouter des indemnités journalières');

		$company = $this->compute(30000, lines: $lines, ey: 12000);
		$this->assertEquals([NULL, 43200], [$company['cases']['HN']['value'], $company['cases']['HP']['value']], 'la notice ne le demande qu\'aux entrepreneurs individuels');

		$free = $this->compute(30000, isIndividual: TRUE, ey: 12000, lines: ['provisions' => [$this->line(NULL, 'Provision non déductible', 800, id: 2)]]);
		$this->assertEquals([800, NULL], [$free['cases']['HK']['value'], $free['cases']['HN']['value']], 'une ligne libre du cadre C ne fait pas HN');

	}

	/** R78, CL-98, CL-99 : HL qui dépasse FR, et un total saisi manuellement qui ne vaut plus la somme de ses cases. */
	public function testGaps(): void {

		$result = $this->compute(10000, entries: [
			'HL' => ['value' => 5000, 'computed' => NULL],
			'FS' => ['value' => 9000, 'computed' => 10000],
		], lines: ['FR' => [$this->line(NULL, 'Déduction', 3000, id: 1)]]);

		$this->assertEquals(['HL' => ['value' => 5000, 'line' => 'FR', 'lineValue' => 3000, 'isAmount' => TRUE]], $result['gaps']['parts'], 'CL-98 : HL dépasse FR');
		$this->assertEquals(['FS'], array_keys($result['gaps']['totals']), 'CL-99 : FS saisie ne vaut plus FK + … − FR');
		$this->assertEquals(7000, $result['cases']['FS']['computed'], 'la valeur calculée reste lisible à côté');
		$this->assertEquals(['totals', 'parts', 'changed'], $this->getNatures($result['gaps']), 'trois natures : total, HL, et le calcul de FS changé depuis la saisie');

		// HK entre dans FP par sa ligne du cadre C : elle ne la dépasse que si FP est saisie par-dessus son calcul
		$provisions = $this->compute(10000, entries: ['FP' => ['value' => 500, 'computed' => 900]], lines: ['provisions' => [$this->line(NULL, 'Provision non déductible', 900, id: 1)]]);

		$this->assertEquals(['HK' => ['value' => 900, 'line' => 'FP', 'lineValue' => 500, 'isAmount' => TRUE]], $provisions['gaps']['parts'], 'FP saisie sous HK');

		$within = $this->compute(10000, entries: ['HL' => ['value' => 3000, 'computed' => NULL]], lines: ['FR' => [$this->line(NULL, 'Déduction', 3000, id: 1)]]);

		$this->assertEquals([], $within['gaps']['parts'], 'HL égale à FR ne dépasse pas');

	}

	/** Y9 : HC saisie qui ne vaut pas HB + HD + HE + HF, dès qu'une case de la répartition est remplie. */
	public function testAreas(): void {

		$area = fn(int $value) => ['value' => $value, 'computed' => NULL];

		$gap = $this->compute(10000, entries: ['HB' => $area(1000), 'HC' => $area(5000), 'HD' => $area(3000)]);

		$this->assertEquals(['HC' => 5000, 'sum' => 4000], $gap['gaps']['areas'], 'HC 5 000 contre HB 1 000 + HD 3 000');

		$this->assertEquals([], $this->compute(10000, entries: ['HB' => $area(1000), 'HC' => $area(4000), 'HD' => $area(3000)])['gaps']['areas'], 'la somme juste');
		$this->assertEquals([], $this->compute(10000, entries: ['HB' => $area(1000), 'HC' => $area(5000)])['gaps']['areas'], 'sans répartition, rien à comparer');
		$this->assertEquals([], $this->compute(10000, entries: ['HD' => $area(3000)])['gaps']['areas'], 'sans HC, rien à comparer');

	}

	/** Y7 : un bénéfice et un déficit ne se déclarent pas ensemble, la case saisie vide l'autre. */
	public function testOpposite(): void {

		$profit = $this->compute(-2000, entries: ['FS' => ['value' => 500, 'computed' => NULL]]);

		$this->assertEquals([500, NULL, NULL], [$profit['cases']['FS']['value'], $profit['cases']['FT']['value'], $profit['cases']['FT']['computed']], 'FS saisie vide FT, calcul compris');

		$loss = $this->compute(3000, entries: ['FT' => ['value' => 800, 'computed' => NULL]]);

		$this->assertEquals([NULL, 800], [$loss['cases']['FS']['value'], $loss['cases']['FT']['value']], 'FT saisie vide FS');

		$both = $this->compute(3000, entries: ['FS' => ['value' => 2500, 'computed' => 3000], 'FT' => ['value' => 100, 'computed' => NULL]]);

		$this->assertEquals([2500, 100], [$both['cases']['FS']['value'], $both['cases']['FT']['value']], 'deux saisies restent, le contrôle des totaux les signale');

		$this->assertEquals(['FT', 'FS', NULL], [ResultLib::getOpposite('FS'), ResultLib::getOpposite('FT'), ResultLib::getOpposite('FM')]);

	}

	/** Y8 : un revenu brut social nul s'écrit 0 en HP, HO reste vide. */
	public function testSocialZero(): void {

		$zero = $this->compute(0);

		$this->assertEquals([0, NULL], [$zero['cases']['HP']['value'], $zero['cases']['HO']['value']], 'HP à 0, HO vide');

		$empty = $this->compute(0, isEmpty: TRUE);

		$this->assertEquals([NULL, NULL], [$empty['cases']['HP']['value'], $empty['cases']['HO']['value']], 'un exercice sans écriture laisse les deux vides');

	}

	/**
	 * Y1 : les congés à payer, seconde ligne fixe du cadre C, comptent dans HK et FP comme la CSG, mais HN
	 * ne reprend que la CSG, seule comptée deux fois dans le revenu brut social (2139-NOT-SD, rubrique HN).
	 */
	public function testPaidLeave(): void {

		$paidLeave = $this->compute(30000, isIndividual: TRUE, lines: ['provisions' => [$this->line(ResultLib::PAID_LEAVE, NULL, 800, id: 2)]], ey: 12000);

		$this->assertEquals([800, 800, 30800], [$paidLeave['cases']['HK']['value'], $paidLeave['cases']['FP']['value'], $paidLeave['cases']['FS']['value']], 'seule, elle fait HK et FP et le résultat fiscal la réintègre');
		$this->assertEquals(NULL, $paidLeave['cases']['HN']['value'], 'elle ne fait pas HN');
		$this->assertEquals([ResultLib::SOCIAL_CONTRIBUTIONS, ResultLib::PAID_LEAVE], array_column($paidLeave['lines']['provisions'], 'key'), 'elle suit la ligne de CSG, restée vide');

		$both = $this->compute(30000, isIndividual: TRUE, lines: ['provisions' => [
			$this->line(ResultLib::SOCIAL_CONTRIBUTIONS, NULL, 1200, id: 1),
			$this->line(ResultLib::PAID_LEAVE, NULL, 800, id: 2),
		]], ey: 12000);

		$this->assertEquals([2000, 1200], [$both['cases']['HK']['value'], $both['cases']['HN']['value']], 'HK somme les deux lignes, HN ne reprend que la CSG');
		$this->assertEquals(30000 + 2000 + 12000 - 1200, $both['cases']['HP']['value'], 'les congés à payer restent dans le revenu brut social');
		$this->assertEquals([], $both['gaps']['changed'], 'une ligne fixe saisie n\'est pas un calcul changé');

	}

	/** e3 : HN n'est pré-calculée que si toute la CSG est dans EY, sinon elle reste à renseigner. */
	public function testSocialContributionsOutsideEy(): void {

		$lines = ['provisions' => [$this->line(ResultLib::SOCIAL_CONTRIBUTIONS, NULL, 1200, id: 1)]];

		$outside = $this->compute(30000, balances: ['6379' => 2800.0], isIndividual: TRUE, lines: $lines, ey: 12000);

		$this->assertEquals([NULL, NULL, TRUE], [$outside['cases']['HN']['value'], $outside['cases']['HN']['computed'], $outside['cases']['HN']['isToFill']], 'une CSG au 6379 laisse HN à renseigner');

		$entered = $this->compute(30000, balances: ['6379' => 2800.0], isIndividual: TRUE, lines: $lines, ey: 12000, entries: ['HN' => ['value' => 900, 'computed' => NULL]]);

		$this->assertEquals([900, FALSE], [$entered['cases']['HN']['value'], $entered['cases']['HN']['isToFill']], 'saisie, elle n\'est plus à renseigner');

	}

	/** e4 : l'étalement de la plus-value à court terme, deux lignes fixes saisies qui comptent dans FR et FP. */
	public function testShortSpread(): void {

		$result = $this->compute(10000, lines: [
			'FR' => [$this->line(ResultLib::SHORT_DEFERRED, NULL, 4000, id: 1)],
			'FP' => [$this->line(ResultLib::SHORT_REPORTED, NULL, 1500, id: 2)],
		]);

		$this->assertEquals([4000, 1500], [$result['cases']['FR']['value'], $result['cases']['FP']['value']], 'les deux lignes comptent');
		$this->assertEquals(10000 + 1500 - 4000, $result['cases']['FS']['value'], 'FS les prend');
		$this->assertEquals([ResultLib::ENTRY, FALSE], [$result['lines']['FR'][1]['nature'], $result['lines']['FR'][1]['isManual']], 'elles se saisissent sans calcul');
		$this->assertEquals([], $result['gaps']['changed'], 'une ligne fixe saisie n\'est pas un calcul changé');

	}

	/** R75 : GA pré-calculée quand les déclarations couvrent l'exercice, à renseigner sinon ; GB et GC saisies (R76). */
	public function testVat(): void {

		$this->assertEquals(4200, $this->compute(10000, collectedVat: 4200)['cases']['GA']['value']);
		$this->assertEquals(ResultLib::PRECOMPUTED, $this->compute(10000)['cases']['GA']['nature'], 'GA reste pré-calculée, même vide');
		$this->assertEquals([ResultLib::ENTRY, NULL], [$this->compute(10000)['cases']['GB']['nature'], $this->compute(10000)['cases']['GB']['value']]);

		$entry = ['value' => 0, 'computed' => NULL];

		$case = ResultLib::getCollectedVatEntry(NULL, $entry);
		$this->assertEquals([0, FALSE, FALSE], [$case['value'], $case['isManual'], $case['isToFill']], 'sans calcul, la saisie renseigne GA sans rien remplacer');

		$case = ResultLib::getCollectedVatEntry(4200, $entry);
		$this->assertEquals([0, TRUE, ['from' => NULL, 'to' => 4200]], [$case['value'], $case['isManual'], $case['changed']], 'les déclarations venues après la saisie font un calcul qu\'elle remplace (R68)');

	}

	/** Toute case de la section B a sa nature, et FK et FL ne se saisissent pas manuellement (V1). */
	public function testNatures(): void {

		$result = $this->compute(10000);

		$this->assertEquals(array_keys(ResultLib::CASES), array_keys($result['cases']), 'les cases dans l\'ordre du formulaire');
		$this->assertEquals([ResultLib::COPIED, ResultLib::COPIED], [ResultLib::getNature('FK'), ResultLib::getNature('FL')]);
		$this->assertEquals(NULL, ResultLib::getNature('FJ'), 'FJ est de l\'incrément 1');

	}

	/** R114 : seule une case à laquelle toute structure au réel répond reste marquée vide, et la répartition de la superficie l'est d'un bloc. */
	public function testToFill(): void {

		$marked = fn(array $result) => array_keys(array_filter($result['cases'], fn($case) => $case['isToFill']));

		$this->assertEquals(['HA', 'HC', 'HD', 'HE', 'HF'], $marked($this->compute(10000, collectedVat: 4200)), 'l\'effectif, la superficie et sa répartition');
		$this->assertEquals(['HA', 'HC'], $marked($this->compute(10000, collectedVat: 4200, entries: ['HE' => ['value' => 1200, 'computed' => NULL]])), 'une case de la répartition remplie retire la marque des trois');
		$this->assertEquals(['HC', 'HD', 'HE', 'HF'], $marked($this->compute(10000, collectedVat: 4200, entries: ['HA' => ['value' => 0, 'computed' => NULL]])), 'un effectif à zéro est une réponse');
		$this->assertEquals(['HA', 'HC', 'HD', 'HE', 'HF', 'GA'], $marked($this->compute(10000)), 'GA sans déclaration de TVA reste marquée (R75)');
		$this->assertEquals(['HA', 'HC', 'HD', 'HE', 'HF', ResultLib::VAT_LIABILITY], $marked($this->compute(10000, collectedVat: 4200, hasVat: TRUE)), 'une structure assujettie dit si elle l\'est totalement ou partiellement');
		$this->assertEquals(['HA', 'HC', 'HD', 'HE', 'HF'], $marked($this->compute(10000, collectedVat: 4200, entries: [ResultLib::VAT_LIABILITY => ['value' => 1, 'computed' => NULL]], hasVat: TRUE)), 'sa réponse retire la marque');

	}

	/** Ce que renvoie l'enregistrement d'une case : elle-même et ce qui peut en changer, dans l'ordre du formulaire. */
	public function testDependents(): void {

		$this->assertEquals(['FM', 'FS', 'FT', 'HO', 'HP'], ResultLib::getDependents('FM'));
		$this->assertEquals(['HL', 'FS', 'FT', 'HM', 'HO', 'HP'], ResultLib::getDependents('HL'), 'HM reprend HL (R64)');
		$this->assertEquals(['FS', 'FT', 'HO', 'HP'], ResultLib::getDependents('FS'), 'un total saisi entraîne les autres');
		$this->assertEquals(['FS', 'FT', 'HO', 'HP', 'HD', 'HE', 'HF'], ResultLib::getDependents('HE'), 'la marque de la répartition suit chacune de ses cases (R114)');
		$this->assertEquals(['CO'], ResultLib::getDependents('CO'), 'une case « dont » de l\'incrément 1 n\'entre dans aucune somme');

	}

	/** Les cases à renseigner de l'incrément 1 prennent la forme des cases saisies de la section B (V7). */
	public function testEntries(): void {

		$cases = ResultLib::getEntries(['DH', 'EO'], ['DH' => ['value' => 1500.0]]);

		$this->assertEquals(['DH', 'EO'], array_keys($cases));
		$this->assertEquals([ResultLib::ENTRY, 1500.0, FALSE], [$cases['DH']['nature'], $cases['DH']['value'], $cases['DH']['isManual']]);
		$this->assertEquals(NULL, $cases['EO']['value'], 'une case jamais remplie reste vide (R70)');

	}

	/** Y4 : CO se pré-calcule au solde de 1641, se saisit par-dessus et dit quand son calcul a changé (R68). */
	public function testPrecomputedEntries(): void {

		$computed = TaxReturnLib::getPrecomputed([
			'16410000' => -30000.0,
			'16410001' => -10732.4,
			'16400000' => -5000.0,
			'51200000' => 45732.4,
		], FALSE);

		$this->assertEquals(['CO' => 40732], $computed, 'les deux 1641 du cas mesuré, pas le 164 des autres emprunts');
		$this->assertEquals(['CO' => 0], TaxReturnLib::getPrecomputed([], FALSE), 'sans 1641, CO vaut zéro et n\'est pas à renseigner');

		$case = ResultLib::getPrecomputedEntries($computed, [])['CO'];

		$this->assertEquals([ResultLib::PRECOMPUTED, 40732, FALSE, FALSE], [$case['nature'], $case['value'], $case['isManual'], $case['isToFill']]);

		$case = ResultLib::getPrecomputedEntries($computed, ['CO' => ['value' => 52000.0, 'computed' => 38000]])['CO'];

		$this->assertEquals([52000.0, TRUE], [$case['value'], $case['isManual']], 'une structure dont les emprunts fonciers sont ailleurs saisit la case');
		$this->assertEquals(['from' => 38000, 'to' => 40732], $case['changed'], 'le calcul gardé à la saisie n\'est plus celui du jour');

	}

	/** Y17 : le capital versé d'une société, au solde de 1013 s'il existe, sinon 101 moins 109 et 4562. */
	public function testPaidCapital(): void {

		$called = TaxReturnLib::getPrecomputed([
			'10110000' => -2000.0,
			'10130000' => -8000.0,
			'10900000' => 1000.0,
		], TRUE);

		$this->assertEquals(8000, $called[TaxReturnLib::PAID_CAPITAL], 'le 1013 seul, ni le capital non appelé ni le 109');

		$bare = TaxReturnLib::getPrecomputed([
			'10100000' => -10000.0,
			'10800000' => -3000.0,
			'10900000' => 1500.0,
			'45620000' => 500.4,
		], TRUE);

		$this->assertEquals(8000, $bare[TaxReturnLib::PAID_CAPITAL], 'sans 1013, 101 moins 109 et 4562, sans le 108 que CA reprend');
		$this->assertEquals(0, TaxReturnLib::getPrecomputed([], TRUE)[TaxReturnLib::PAID_CAPITAL], 'sans capital, zéro');
		$this->assertEquals(['CO'], array_keys(TaxReturnLib::getPrecomputed(['10100000' => -10000.0], FALSE)), 'une entreprise individuelle n\'a pas la case');

		$case = ResultLib::getPrecomputedEntries($bare, [TaxReturnLib::PAID_CAPITAL => ['value' => 6000.0, 'computed' => 8000]])[TaxReturnLib::PAID_CAPITAL];

		$this->assertEquals([6000.0, TRUE, NULL], [$case['value'], $case['isManual'], $case['changed']], 'modifiable, sa saisie garde son calcul');

		// Le détail de FX et de CO montre les comptes qui composent leur calcul
		$balances = ['10110000' => -2000.0, '10130000' => -8000.0, '10900000' => 1000.0, '16410000' => -5000.0];

		$this->assertEquals(['10130000' => -8000.0], TaxReturnLib::getPrecomputedAccounts($balances, TaxReturnLib::PAID_CAPITAL), 'FX : le seul 1013 quand il existe');
		$this->assertEquals(['10100000' => -10000.0, '10900000' => 1500.0, '45620000' => 500.4], TaxReturnLib::getPrecomputedAccounts(['10100000' => -10000.0, '10800000' => -3000.0, '10900000' => 1500.0, '45620000' => 500.4], TaxReturnLib::PAID_CAPITAL), 'FX : 101, 109 et 4562 sans 1013, jamais 108');
		$this->assertEquals(['16410000' => -5000.0], TaxReturnLib::getPrecomputedAccounts($balances, 'CO'), 'CO : ses comptes 1641');

		$eStructure = new \structure\Structure(['id' => 1, 'fqn' => 'recette']);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1]);

		foreach(['CO', TaxReturnLib::PAID_CAPITAL] as $code) {
			$this->assertTrue(str_ends_with((string)ResultUi::getDetailUrl($eStructure, $eFinancialYear, $code), ':detail?code='.$code), $code.' ouvre son détail');
		}

		// Le capital versé est une case « dont » du capital (brief, alerte « dont ») : saisi au-dessus de CA, il lève l'écart
		$values = array_fill_keys(array_merge(array_keys(Form2139_2026Lib::PART_LINES), array_values(Form2139_2026Lib::PART_LINES)), NULL);

		$this->assertEquals(['FX' => ['value' => 200000, 'line' => 'CA', 'lineValue' => 123040, 'isAmount' => TRUE]], ResultLib::getPartsGaps(Form2139_2026Lib::PART_LINES, ['FX' => 200000, 'CA' => 123040] + $values), 'FX au-dessus de CA');
		$this->assertEquals([], ResultLib::getPartsGaps(Form2139_2026Lib::PART_LINES, ['FX' => 123040, 'CA' => 123040] + $values), 'FX égal à CA ne dépasse pas');

	}

}
?>
