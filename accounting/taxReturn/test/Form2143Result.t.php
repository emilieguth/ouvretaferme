<?php
namespace taxReturn;

/**
 * La 2151 et la 2151-bis de la 2143 (Result2143Lib), depuis la section B de la 2139 calculée sur des cases, des soldes et
 * des saisies posés à la main : aucune requête.
 *
 * Le calcul ne lit ni le mode de tenue ni l'assujettissement à la TVA, qui ne changent que la case d'assujettissement du
 * bas de la 2139 : la matrice des régimes n'a rien à y parcourir.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Result
 */
class Form2143ResultTest extends \Test {

	private const NO_DISPOSAL = ['long' => 0, 'short' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0];

	private function compute(
		int $fj,
		array $balances = [],
		bool $isIndividual = FALSE,
		array $disposalTotals = [],
		array $entries = [],
		array $lines = [],
		bool $isEmpty = FALSE,
		?int $operatorDebit = NULL,
		?int $shortExempt = NULL,
		?int $allowances = NULL,
		?int $entryReceivables = NULL,
		?int $microGrants = NULL,
		?int $grantsLeft = NULL,
		array $nonDeductibleDepreciation = ['dotation' => NULL, 'recovery' => NULL],
	): array {

		$result = ResultLib::compute(['FJ' => $fj, 'EY' => 0], $balances, $isIndividual, $disposalTotals + self::NO_DISPOSAL, FALSE, NULL, Result2143Lib::getResultEntries($entries), Result2143Lib::getResultLines($lines), $isEmpty, FALSE, $operatorDebit, $shortExempt, $entryReceivables, $microGrants, $grantsLeft);

		return ['2139' => $result, '2151' => Result2143Lib::compute($result, $entries, $allowances, 0, $nonDeductibleDepreciation)];

	}

	private function line(?string $key, ?string $label, int $value): array {
		return ['id' => NULL, 'key' => $key, 'label' => $label, 'value' => $value, 'computed' => NULL];
	}

	private function entry(int $value, ?int $computed = NULL): array {
		return ['value' => $value, 'computed' => $computed];
	}

	/** Les valeurs de ces cases */
	private function values(array $output, array $codes): array {
		return array_map(fn($code) => $output['cases'][$code]['value'], array_combine($codes, $codes));
	}

	/**
	 * Chaque case et chaque ligne de la 2139 trouvent leur case à la 2151, et le résultat fiscal de la 2151 vaut FS augmenté
	 * de la DEP, que la 2151 déduit après lui.
	 */
	public function testMapping(): void {

		[
			'2139' => $result,
			'2151' => $output,
		] = $this->compute(
			10000,
			balances: ['64400000' => 5000.0],
			isIndividual: TRUE,
			disposalTotals: ['long' => 4000, 'lossReintegrated' => 700],
			entries: ['2143-WF' => $this->entry(200), '2143-A5' => $this->entry(100), '2143-WY' => $this->entry(60), '2143-KB1' => $this->entry(40), '2143-XJ' => $this->entry(800)],
			lines: [
				'2143-FP' => [$this->line(NULL, 'Impôts non déductibles', 300), $this->line(NULL, 'Réintégration libre', 150)],
				'2143-FR' => [$this->line(ResultLib::DEP, NULL, 1000), $this->line(ResultLib::SHORT_DEFERRED, NULL, 250), $this->line(NULL, 'Déduction libre', 50)],
			],
			shortExempt: 400,
		);

		$this->assertEquals([
			'WA' => 10000, 'WB' => 5000, 'WF' => 200, 'WJ' => NULL, 'WM' => NULL, 'WN' => NULL, 'WO' => 1150,
			'WQ' => NULL, 'WT' => 4000, 'WX' => 250, 'WY' => 60, 'KB1' => 40, 'WZ' => 450, 'A5' => 100,
			'XJ' => 800, 'XP' => 1000,
		], $this->values($output, ['WA', 'WB', 'WF', 'WJ', 'WM', 'WN', 'WO', 'WQ', 'WT', 'WX', 'WY', 'KB1', 'WZ', 'A5', 'XJ', 'XP']));

		$this->assertEquals(['WP' => 16350, 'XA' => 4800, 'XB' => 11550, 'XC' => NULL], $this->values($output, ['WP', 'XA', 'XB', 'XC']));
		$this->assertEquals($result['cases']['FS']['value'] + $output['cases']['XP']['value'], $output['cases']['XB']['value'], 'XB vaut FS augmenté de la DEP');

		// WO détaille le sinistre, puis les lignes libres, FO compris, pour le feuillet séparé
		$this->assertEquals([[ResultLib::LOSS_REINTEGRATED, 700], [NULL, 300], [NULL, 150]], array_map(fn($detail) => [$detail['key'], $detail['value']], $output['details']['WO']));
		// WF suit FN, pré-calculée depuis le plan des fiches et remplacée par une saisie (BOI-BIC-AMT-10-40-10 § 40)
		$this->assertEquals([ResultLib::PRECOMPUTED, TRUE], [$output['cases']['WF']['nature'], $output['cases']['WF']['isManual']], 'une case que la 2139 pré-calcule se saisit à la 2151 par-dessus le calcul');
		$this->assertEquals(['Déduction libre'], array_values(array_filter(array_column($output['details']['WZ'], 'label'))), 'la ligne libre de FR garde son libellé en WZ');

		// Un panneau sert une case : ses lignes sont celles qu'elle additionne, et seule WT, part taxée, retire ses parts
		foreach(['WO', 'WX', 'WZ', 'XP'] as $code) {
			$this->assertEquals($output['cases'][$code]['value'], array_sum(array_column($output['lines'][$code], 'value')), 'les lignes du panneau de '.$code.' font la case');
		}

		$this->assertEquals([ResultLib::LONG_GAIN], array_column($output['lines']['WT'], 'key'), 'WT ne montre que la plus-value nette à long terme');
		$this->assertEquals(
			['WJ' => NULL, 'WM' => NULL, 'WO' => '2143-FP', 'WT' => '2143-FR', 'WX' => '2143-FR', 'WZ' => '2143-FR', 'XP' => '2143-FR'],
			array_intersect_key($output['groups'], array_flip(['WM', 'WO', 'WT', 'WX', 'WZ', 'XP', 'WJ'])),
			'une case ouvre son panneau quand elle a des lignes ou reçoit les lignes libres, WM sans moins-value non'
		);

		$this->assertEquals(array_fill_keys(array_keys($output['gaps']), []), $output['gaps'], 'rien ne cloche');

	}

	/**
	 * Les lignes de FP qui ont leur case : la moins-value à long terme en WM, les fractions de plus-value à court terme
	 * des exercices antérieurs en WN, et le reste en WO. Une ligne restée au cadre C ne compose pas WJ.
	 */
	public function testReintegrations(): void {

		['2139' => $result, '2151' => $output] = $this->compute(
			-2000,
			isIndividual: TRUE,
			disposalTotals: ['long' => -900, 'deferred' => 120, 'lossDeducted' => 330],
			lines: [
				ResultLib::PROVISIONS => [$this->line(ResultLib::PAID_LEAVE, NULL, 600)],
				'2143-FP' => [$this->line(ResultLib::SHORT_REPORTED, NULL, 180), $this->line(ResultLib::DEP_REPORTED, NULL, 70)],
			],
			operatorDebit: 45,
		);

		$this->assertEquals(['WJ' => NULL, 'WM' => 900, 'WN' => 180, 'WO' => 235, 'WQ' => 2000, 'WZ' => 330], $this->values($output, ['WJ', 'WM', 'WN', 'WO', 'WQ', 'WZ']));

		// FT −2000 + 900 + 180 + 120 + 70 + 45 − 330 = −1015 : un déficit de 1015
		$this->assertEquals(['XB' => NULL, 'XC' => 1015], $this->values($output, ['XB', 'XC']));
		$this->assertEquals($result['cases']['FT']['value'], $output['cases']['XC']['value'], 'sans DEP, XC vaut FT');

	}

	/**
	 * Les lignes du changement de régime ont leur case comme à la 2139 leur ligne : les créances du bilan d'entrée
	 * en WO, les reprises des subventions du micro-BA en WZ, les subventions non encore rapportées du dernier exercice
	 * au réel en WO.
	 */
	public function testTaxSystemChange(): void {

		['2151' => $output] = $this->compute(10000, isIndividual: TRUE, entryReceivables: 13, microGrants: 2000);

		$this->assertEquals(['WO' => 13, 'WZ' => 2000], $this->values($output, ['WO', 'WZ']));
		$this->assertEquals(['XB' => 8013, 'XC' => NULL], $this->values($output, ['XB', 'XC']), 'XB = 10 000 + 13 − 2 000');

		['2151' => $last] = $this->compute(10000, isIndividual: TRUE, grantsLeft: 7000);
		$this->assertEquals(['WO' => 7000, 'XB' => 17000], $this->values($last, ['WO', 'XB']), 'les subventions non encore rapportées du dernier réel en WO');

	}

	/**
	 * WT est la seule part de la plus-value nette à long terme taxée à 12,8 % : les quatre parts la refont entière, et des
	 * imputations qui la dépassent rendent WT négative, ce que l'écart dit, comme des parts saisies sans plus-value.
	 */
	public function testLongGain(): void {

		$entries = ['2143-WU' => $this->entry(1000), '2143-A2' => $this->entry(500)];

		['2151' => $output] = $this->compute(0, disposalTotals: ['long' => 4000], entries: $entries);

		$this->assertEquals(2500, $output['cases']['WT']['value']);
		$this->assertEquals(4000, array_sum($this->values($output, ['WT', 'WU', 'WV', 'A2'])), 'WT + WU + WV + A2 vaut la plus-value nette à long terme');
		$this->assertEquals([], $output['gaps']['longGainExceeds']);

		['2151' => $exceeded] = $this->compute(0, disposalTotals: ['long' => 4000], entries: ['2143-WV' => $this->entry(4600)] + $entries);

		$this->assertEquals(-2100, $exceeded['cases']['WT']['value']);
		$this->assertEquals(['gain' => 4000, 'parts' => 6100], $exceeded['gaps']['longGainExceeds']);
		$this->assertEquals(4000, array_sum($this->values($exceeded, ['WT', 'WU', 'WV', 'A2'])), 'la somme tient encore');

		['2151' => $none] = $this->compute(0, entries: $entries);

		$this->assertEquals(NULL, $none['cases']['WT']['value'], 'sans plus-value, WT reste vide');
		$this->assertEquals(['XA' => 1500, 'XC' => 1500], $this->values($none, ['XA', 'XC']), 'ses parts saisies se déduisent quand même');
		$this->assertEquals(['gain' => NULL, 'parts' => 1500], $none['gaps']['longGainExceeds'], 'et l\'écart le dit');

		['2151' => $blank] = $this->compute(0);
		$this->assertEquals([], $blank['gaps']['longGainExceeds'], 'sans plus-value ni part, rien ne cloche');

	}

	/**
	 * Un exercice sans écriture n'a pas de résultat, même nul ; un résultat nul s'écrit 0 en XB.
	 */
	public function testEmptyAndZero(): void {

		['2151' => $empty] = $this->compute(0, isEmpty: TRUE);
		$this->assertEquals(['XB' => NULL, 'XC' => NULL], $this->values($empty, ['XB', 'XC']));
		$this->assertEquals(NULL, $empty['fiscal']);

		['2151' => $zero] = $this->compute(0);
		$this->assertEquals(['XB' => 0, 'XC' => NULL], $this->values($zero, ['XB', 'XC']));

	}

	/**
	 * Les totaux se saisissent manuellement, et une saisie qui ne vaut plus ce qu'ils additionnent se signale. Saisir XB
	 * vide XC.
	 */
	public function testManualTotals(): void {

		['2151' => $output] = $this->compute(
			-1500,
			entries: ['2143-WP' => $this->entry(100, 0), '2143-XB' => $this->entry(900, NULL)],
		);

		$this->assertEquals(['WP' => 100, 'XA' => 1500, 'XB' => 900, 'XC' => NULL], $this->values($output, ['WP', 'XA', 'XB', 'XC']));
		$this->assertTrue($output['cases']['WP']['isManual']);
		$this->assertEquals(['WP' => ['value' => 100, 'computed' => NULL], 'XB' => ['value' => 900, 'fiscal' => -1400]], $output['gaps']['totals']);

		['2151' => $kept] = $this->compute(1500, entries: ['2143-XB' => $this->entry(1500, 1500)]);
		$this->assertEquals([], $kept['gaps']['totals'], 'une saisie égale au calcul ne cloche pas');

		$this->assertEquals([2300, 1500], [ResultLib::getResultGap('2143-XB', 900, -1400), ResultLib::getResultGap('2143-XC', 100, 1400)], 'XB et XC s\'écartent du résultat signé, comme FS et FT');

	}

	/**
	 * Le cadre II de la 2151-bis : YU additionne les dotations et se reporte en WJ, YV les reprises et se reporte en WS,
	 * qui entre dans XA. WJ saisie manuellement garde le report qu'elle remplace et compose WP à sa place.
	 */
	public function testProvisions(): void {

		$frame = ['2143-7D' => $this->entry(200), '2143-7R' => $this->entry(40), '2143-7E' => $this->entry(50)];

		['2151' => $output] = $this->compute(1000, entries: $frame);

		$this->assertEquals(['YU' => 240, 'YV' => 50, 'WS' => 50, 'WJ' => 240], $this->values($output, ['YU', 'YV', 'WS', 'WJ']));
		$this->assertEquals(FALSE, $output['cases']['WJ']['isManual']);
		$this->assertEquals(['WP' => 1240, 'XA' => 50, 'XB' => 1190], $this->values($output, ['WP', 'XA', 'XB']));

		['2151' => $manual] = $this->compute(1000, entries: $frame + ['2143-WJ' => $this->entry(300, 240)]);
		$this->assertEquals([TRUE, 300, 240], [$manual['cases']['WJ']['isManual'], $manual['cases']['WJ']['value'], $manual['cases']['WJ']['computed']]);
		$this->assertEquals(['WP' => 1300, 'XB' => 1250], $this->values($manual, ['WP', 'XB']));
		$this->assertEquals([], $manual['gaps']['totals'], 'WJ corrigée n\'est pas un total qui diverge');

		['2151' => $blank] = $this->compute(1000);
		$this->assertEquals(['YU' => NULL, 'YV' => NULL, 'WS' => NULL, 'WJ' => NULL], $this->values($blank, ['YU', 'YV', 'WS', 'WJ']));

		// Une ligne en blanc au Cerfa qui porte un montant réclame sa nature, sans rien bloquer ; 7D a son libellé
		$this->assertEquals(['7R' => 40], $output['gaps']['provisionsNature'], 'la charge à payer de 7R ne dit pas sa nature');
		$this->assertEquals([], $blank['gaps']['provisionsNature'], 'une ligne vide n\'a pas de nature à dire');

		['2151' => $recovery] = $this->compute(1000, entries: ['2143-7G' => $this->entry(30)]);
		$this->assertEquals(['7F' => 30], $recovery['gaps']['provisionsNature'], 'une reprise seule réclame aussi la nature');

		['2151' => $named] = $this->compute(1000, entries: $frame + ['2143-7RN' => ['value' => NULL, 'computed' => NULL, 'text' => 'Primes de fin d\'année']]);
		$this->assertEquals('Primes de fin d\'année', $named['natures']['7R']);
		$this->assertEquals([NULL, []], [$named['natures']['7F'], $named['gaps']['provisionsNature']], 'la nature écrite lève la réclamation');
		$this->assertEquals(240, $named['cases']['YU']['value'], 'la nature ne compte dans aucun total');

		$fw = new \FailWatch();
		new Entry()->build(['code', 'text'], ['code' => '2143-7FN', 'text' => 'Provision pour litige']);
		$this->assertEquals(TRUE, $fw->ok(), 'la nature d\'une ligne en blanc se saisit');

		$fw = new \FailWatch();
		new Entry()->build(['code', 'key'], ['code' => '2143-FP', 'key' => ResultLib::NOT_DEDUCTIBLE]);
		$this->assertEquals(TRUE, $fw->has('Entry::key.check'), 'une ligne qu\'aucune case de la 2151 ne reçoit ne se saisit pas');

	}

	/**
	 * Une dépréciation de 20 € dont 8 € non déductibles (BOI-BIC-PROV-40-10-10 § 430) : les 8 € se pré-calculent sur la
	 * première ligne en blanc des autres provisions pour dépréciation du cadre II, 7N l'exercice de la dotation, donc YU
	 * puis WJ, et 7O l'exercice de la reprise, donc YV puis WS.
	 */
	public function testNonDeductibleDepreciation(): void {

		$amount = 20;
		$deductible = 12;
		$nonDeductible = $amount - $deductible;

		['2151' => $dotation] = $this->compute(1000, entries: ['2143-7D' => $this->entry(200)], nonDeductibleDepreciation: ['dotation' => $nonDeductible, 'recovery' => NULL]);

		$this->assertEquals(['7N' => $nonDeductible, '7O' => NULL, 'YU' => 200 + $nonDeductible, 'WJ' => 200 + $nonDeductible, 'WS' => NULL], $this->values($dotation, ['7N', '7O', 'YU', 'WJ', 'WS']));
		$this->assertEquals([ResultLib::PRECOMPUTED, FALSE], [$dotation['cases']['7N']['nature'], $dotation['cases']['7N']['isManual']], '7N se pré-calcule');
		$this->assertEquals(1000 + 200 + $nonDeductible, $dotation['cases']['XB']['value'], 'réintégrée au résultat fiscal');
		$this->assertEquals(['7N' => $nonDeductible], $dotation['gaps']['provisionsNature'], 'la ligne en blanc réclame sa nature, comme une saisie');

		['2151' => $recovery] = $this->compute(1000, nonDeductibleDepreciation: ['dotation' => NULL, 'recovery' => $nonDeductible]);

		$this->assertEquals(['7N' => NULL, '7O' => $nonDeductible, 'YV' => $nonDeductible, 'WS' => $nonDeductible, 'WJ' => NULL], $this->values($recovery, ['7N', '7O', 'YV', 'WS', 'WJ']));
		$this->assertEquals(1000 - $nonDeductible, $recovery['cases']['XB']['value'], 'déduite du résultat fiscal');

		// La ligne se corrige comme une case pré-calculée, et garde le calcul qu'elle remplace
		['2151' => $manual] = $this->compute(1000, entries: ['2143-7N' => $this->entry(10, $nonDeductible)], nonDeductibleDepreciation: ['dotation' => $nonDeductible, 'recovery' => NULL]);
		$this->assertEquals([10, $nonDeductible, TRUE, 10], [$manual['cases']['7N']['value'], $manual['cases']['7N']['computed'], $manual['cases']['7N']['isManual'], $manual['cases']['WJ']['value']], 'la saisie remplace le calcul');

		$this->assertEquals(TRUE, in_array('2143-7N', Form2143_2026Lib::getResultPrecomputed(), TRUE) and in_array('2143-7O', Form2143_2026Lib::getResultPrecomputed(), TRUE), 'sa saisie garde le calcul');

	}

	/**
	 * Les cases saisies restent vides sans marque, UN vaut UL moins UM, et A5 plus grande que WZ se signale. Une saisie
	 * ou une ligne restée d'une 2139 ne compose pas la 2151.
	 */
	public function testEntries(): void {

		['2151' => $output] = $this->compute(0, entries: ['2143-UL' => $this->entry(800), '2143-UM' => $this->entry(300), '2143-WD' => $this->entry(75), '2143-A5' => $this->entry(90)]);

		$this->assertEquals(['UL' => 800, 'UM' => 300, 'UN' => 500, 'WD' => 75, 'WE' => NULL], $this->values($output, ['UL', 'UM', 'UN', 'WD', 'WE']));
		$this->assertEquals([], array_keys(array_filter($output['cases'], fn($case) => $case['isToFill'])), 'aucune case ne se réclame');
		$this->assertEquals(['value' => 90, 'line' => NULL], $output['gaps']['exceptionalExceeds']);

		['2151' => $blank] = $this->compute(0);
		$this->assertEquals(NULL, $blank['cases']['UN']['value'], 'sans suivi de déficit, UN reste vide');
		$this->assertEquals(Result2143Lib::ORDER, array_keys($blank['cases']), 'les cases suivent le formulaire');

		['2151' => $stale] = $this->compute(
			1000,
			entries: ['FN' => $this->entry(500), 'HL' => $this->entry(90)],
			lines: [ResultLib::REINTEGRATIONS => [$this->line(NULL, 'Ligne de la 2139', 200)]],
		);
		$this->assertEquals(['WF' => NULL, 'A5' => NULL, 'WO' => NULL, 'XB' => 1000], $this->values($stale, ['WF', 'A5', 'WO', 'XB']));

	}

	/**
	 * XJ d'une société reprend la somme des abattements de ses associés et garde une correction saisie ; celle d'une
	 * entreprise individuelle reste une saisie.
	 */
	public function testYoungFarmerAllowance(): void {

		['2151' => $company] = $this->compute(1000, allowances: 400);
		$this->assertEquals(400, $company['cases']['XJ']['value'], 'la somme des fiches');
		$this->assertEquals(ResultLib::PRECOMPUTED, $company['cases']['XJ']['nature']);

		['2151' => $corrected] = $this->compute(1000, entries: ['2143-XJ' => $this->entry(300, 400)], allowances: 400);
		$this->assertEquals(300, $corrected['cases']['XJ']['value'], 'la correction garde sa valeur');

		['2151' => $none] = $this->compute(1000, allowances: 0);
		$this->assertEquals(NULL, $none['cases']['XJ']['value'], 'aucun abattement, la case reste vide');

		['2151' => $individual] = $this->compute(1000, entries: ['2143-XJ' => $this->entry(250)]);
		$this->assertEquals(250, $individual['cases']['XJ']['value'], 'une entreprise individuelle saisit son abattement');

	}

	/**
	 * Chaque ligne se reporte sur une case qui ouvre son groupe ; une case sans ligne n'ouvre rien, WJ comprise, qui
	 * reprend le cadre II. Une saisie ne redessine que ce qu'elle change.
	 */
	public function testLinesAndChanges(): void {

		foreach(Form2143_2026Lib::RESULT_GROUPS as $group => $source) {

			$keys = array_merge([NULL], array_keys(Form2143_2026Lib::RESULT_LINES[$source] ?? []));

			foreach($keys as $key) {

				$this->assertEquals($group, Result2143Lib::getCaseGroup(Result2143Lib::getLineCase($group, $key)), 'la case de la ligne '.$group.'/'.$key.' ouvre son groupe');

			}

		}

		$this->assertEquals('2143-FR', Result2143Lib::getCaseGroup(Result2143Lib::getLineCase('2143-FR', ResultLib::LONG_GAIN)));

		['2151' => $empty] = $this->compute(1000);
		$this->assertEquals(
			['WM' => NULL, 'WO' => '2143-FP', 'WT' => NULL, 'WZ' => '2143-FR'],
			array_intersect_key($empty['groups'], array_flip(['WM', 'WO', 'WT', 'WZ'])),
			'sans ligne, seules WO et WZ ouvrent leur panneau, pour y ajouter une ligne libre'
		);
		$this->assertEquals([NULL, NULL, NULL, NULL], [Result2143Lib::getCaseGroup('WA'), Result2143Lib::getCaseGroup('WJ'), Result2143Lib::getCaseGroup('WS'), Result2143Lib::getCaseGroup('XB')]);

		$shared = array_intersect(array_map(fn(string $code) => '2143-'.$code, Result2143Lib::ORDER), Form2143_2026Lib::TO_FILL);
		$this->assertEquals([], array_values($shared), 'une case de la 2151 ne partage pas sa saisie avec une case d\'un autre feuillet de la 2143');

		$dependents = Result2143Lib::getLineDependents();
		$this->assertEquals([TRUE, TRUE, TRUE], [in_array('WO', $dependents, TRUE), in_array('WP', $dependents, TRUE), in_array('XB', $dependents, TRUE)], 'un geste sur les lignes redessine leurs cases, les totaux et le résultat');
		$this->assertEquals(FALSE, in_array('WJ', $dependents, TRUE), 'WJ ne dépend que du cadre II');
		$this->assertEquals(FALSE, in_array('WA', $dependents, TRUE), 'le résultat comptable ne dépend d\'aucune ligne');

		['2151' => $before] = $this->compute(1000);
		['2151' => $after] = $this->compute(1000, entries: ['2143-WD' => $this->entry(75)]);

		$this->assertEquals(['WD', 'WP', 'XB'], Result2143Lib::getChanged($before, $after));
		$this->assertEquals([], Result2143Lib::getChanged($before, $before));

	}

}
