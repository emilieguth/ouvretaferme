<?php
namespace taxReturn;

/**
 * La page 1 du 2143-SD (Declaration2143Lib) et la répartition de son cadre C (ShareLib), depuis la 2151 calculée sur
 * des cases, des soldes et des saisies posés à la main : aucune requête.
 *
 * Comme la 2151 (Form2143Result), la page ne lit ni le mode de tenue ni l'assujettissement à la TVA : la matrice des
 * régimes n'a rien à y parcourir.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Declaration
 */
class Form2143DeclarationTest extends \Test {

	private const NO_DISPOSAL = ['long' => 0, 'short' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0];

	private const IDENTITY = [
		'name' => 'EARL des Essais',
		'address' => '1 chemin des Essais, 26000 Valence',
		'oldAddress' => NULL,
		'siret' => '00000000000000',
		'startDate' => '2026-01-01',
		'endDate' => '2026-12-31',
	];

	/**
	 * La 2151 puis la page 1, sur un résultat comptable `$fj`, une DEP de `$dep` déduite en FR et des plus-values de
	 * l'exercice.
	 */
	private function compute(
		int $fj,
		array $balances = [],
		array $disposalTotals = [],
		array $entries = [],
		int $dep = 0,
		?int $allowances = NULL,
		?int $shortExempt = NULL,
	): array {

		$lines = ($dep === 0) ? [] : ['2143-FR' => [['id' => NULL, 'key' => ResultLib::DEP, 'label' => NULL, 'value' => $dep, 'computed' => NULL]]];
		$disposalTotals += self::NO_DISPOSAL;

		$section = ResultLib::compute(['FJ' => $fj, 'EY' => 0], $balances, TRUE, $disposalTotals, FALSE, NULL, Result2143Lib::getResultEntries($entries), Result2143Lib::getResultLines($lines), FALSE, FALSE, NULL, $shortExempt, NULL, NULL);
		$result = Result2143Lib::compute($section, $entries, $allowances, 0);

		return [
			'section' => $section,
			'result' => $result,
			'declaration' => Declaration2143Lib::compute(self::IDENTITY, $result, $section, $balances, $disposalTotals['short'], $entries),
		];

	}

	private function entry(int $value, ?int $computed = NULL): array {
		return ['value' => $value, 'text' => NULL, 'computed' => $computed, 'computedText' => NULL, 'updatedAt' => '2026-10-31 10:00:00', 'updatedBy' => new \user\User()];
	}

	private function value(array $declaration, string $code): int|string|null {
		return $declaration['cases'][$code]['value'];
	}

	/**
	 * La ligne 1 recopie le résultat de la 2151, la DEP (l) entre dans le total des déductions, et g ou h en est la
	 * différence.
	 */
	public function testResultLines(): void {

		[
			'result' => $result,
			'declaration' => $declaration,
		] = $this->compute(10000, dep: 1000, entries: ['2143-XJ' => $this->entry(800)]);

		$this->assertEquals($result['cases'][Form2143_2026Lib::RESULT_PROFIT]['value'], $this->value($declaration, Form2143_2026Lib::DECLARATION_RESULT_PROFIT), 'la ligne 1 recopie XB');
		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_RESULT_LOSS), 'sans déficit, la colonne de droite reste vide');
		$this->assertEquals(1000, $this->value($declaration, Form2143_2026Lib::DECLARATION_DEP), 'l recopie la DEP');
		$this->assertEquals(800, $this->value($declaration, Form2143_2026Lib::DECLARATION_YOUNG_FARMER), 'e recopie XJ');

		$profit = $this->value($declaration, Form2143_2026Lib::DECLARATION_RESULT_PROFIT);

		$this->assertEquals($profit, $this->value($declaration, Form2143_2026Lib::DECLARATION_TOTAL_PROFIT), 'le total de gauche est la ligne 1');
		$this->assertEquals(1800, $this->value($declaration, Form2143_2026Lib::DECLARATION_TOTAL_LOSS), 'le total de droite porte e et l');
		$this->assertEquals($profit - 1800, $this->value($declaration, Form2143_2026Lib::DECLARATION_PROFIT), 'g est la différence des deux totaux');
		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_LOSS), 'h reste vide');
		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_DEFICIT), 'k recopie h');

	}

	/**
	 * Des déductions qui dépassent la ligne 1 font h, que k recopie.
	 */
	public function testLoss(): void {

		['declaration' => $declaration] = $this->compute(500, dep: 1000, entries: ['2143-XJ' => $this->entry(800)]);

		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_PROFIT), 'g reste vide');
		$this->assertEquals(1800 - (int)$this->value($declaration, Form2143_2026Lib::DECLARATION_TOTAL_PROFIT), $this->value($declaration, Form2143_2026Lib::DECLARATION_LOSS), 'h est la différence des deux totaux');
		$this->assertEquals($this->value($declaration, Form2143_2026Lib::DECLARATION_LOSS), $this->value($declaration, Form2143_2026Lib::DECLARATION_DEFICIT), 'k recopie h');

	}

	/**
	 * m porte la plus-value nette à court terme, n la moins-value.
	 */
	public function testShortGain(): void {

		['declaration' => $declaration] = $this->compute(10000, disposalTotals: ['short' => 1200]);

		$this->assertEquals(1200, $this->value($declaration, Form2143_2026Lib::DECLARATION_SHORT_GAIN), 'm');
		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_SHORT_LOSS), 'n reste vide');

		['declaration' => $declaration] = $this->compute(10000, disposalTotals: ['short' => -700]);

		$this->assertEquals(NULL, $this->value($declaration, Form2143_2026Lib::DECLARATION_SHORT_GAIN), 'm reste vide');
		$this->assertEquals(700, $this->value($declaration, Form2143_2026Lib::DECLARATION_SHORT_LOSS), 'n');

	}

	/**
	 * La ligne 7 lit A2 une fois : la plus-value exonérée la recopie, et la plus-value à 12,80 % part de WT, déjà nette
	 * d'A2.
	 */
	public function testLongGainWithoutDoubleExemption(): void {

		[
			'result' => $result,
			'declaration' => $declaration,
		] = $this->compute(10000, disposalTotals: ['long' => 4000], entries: ['2143-A2' => $this->entry(1000)]);

		$this->assertEquals(1000, $this->value($declaration, Form2143_2026Lib::DECLARATION_LONG_EXEMPT), 'la plus-value exonérée recopie A2');
		$this->assertEquals($result['cases'][Form2143_2026Lib::RESULT_LONG_GAIN]['value'], $this->value($declaration, Form2143_2026Lib::DECLARATION_LONG_GAIN), 'la plus-value à 12,80 % est WT');
		$this->assertEquals(3000, $this->value($declaration, Form2143_2026Lib::DECLARATION_LONG_GAIN), 'A2 ne se retire qu\'une fois des 4 000 €');

	}

	/**
	 * Un geste sur les lignes de la 2151 ou un abattement ne redessine que getResultDependents() : aucune case hors
	 * de la liste ne change quand le résultat, la DEP, les plus-values, A2 ou XJ changent.
	 */
	public function testResultDependentsCoverResultChanges(): void {

		$base = $this->compute(10000)['declaration'];

		$variants = [
			'résultat' => $this->compute(25000),
			'déficit' => $this->compute(-3000),
			'DEP' => $this->compute(10000, dep: 1000),
			'court terme' => $this->compute(10000, disposalTotals: ['short' => 1200]),
			'moins-value à court terme' => $this->compute(10000, disposalTotals: ['short' => -700]),
			'long terme et A2' => $this->compute(10000, disposalTotals: ['long' => 4000], entries: ['2143-A2' => $this->entry(1000)]),
			'abattement' => $this->compute(10000, allowances: 800),
		];

		foreach($variants as $label => ['declaration' => $declaration]) {

			$changed = Declaration2143Lib::getChanged($base, $declaration);

			$this->assertTrue($changed !== [], $label.' change la page');
			$this->assertEquals([], array_values(array_diff($changed, Declaration2143Lib::getResultDependents())), $label.' ne change que des cases redessinées');

		}

	}

	/**
	 * Un « dont » saisi au-dessus de sa case se signale, comme UR1 et UR2 contre UR : le « dont art. 151 septies A »
	 * se compare aux plus-values à long terme exonérées, qui recopient A2, et le « dont art. 151 septies, 151 septies A
	 * et 238 quindecies » aux plus-values à court terme exonérées, qui recopient la part exonérée de WZ. Égal, il passe.
	 */
	public function testPartExceedsItsTotal(): void {

		$exempt151 = Form2143_2026Lib::DECLARATION_LONG_EXEMPT_151;

		['declaration' => $declaration] = $this->compute(10000, entries: [$exempt151 => $this->entry(222)]);

		$this->assertEquals([$exempt151 => ['value' => 222, 'line' => 0, 'total' => Form2143_2026Lib::DECLARATION_LONG_EXEMPT]], $declaration['gaps']['parts'], 'sans A2, le « dont » la dépasse');

		['declaration' => $declaration] = $this->compute(10000, disposalTotals: ['long' => 4000], entries: ['2143-A2' => $this->entry(1000), $exempt151 => $this->entry(1500)]);

		$this->assertEquals([$exempt151 => ['value' => 1500, 'line' => 1000, 'total' => Form2143_2026Lib::DECLARATION_LONG_EXEMPT]], $declaration['gaps']['parts'], 'au-dessus d\'A2, il se signale');

		['declaration' => $declaration] = $this->compute(10000, disposalTotals: ['long' => 4000], entries: ['2143-A2' => $this->entry(1000), $exempt151 => $this->entry(1000)]);

		$this->assertEquals([], $declaration['gaps']['parts'], 'égal à A2, il passe');

		['declaration' => $declaration] = $this->compute(10000);

		$this->assertEquals([], $declaration['gaps']['parts'], 'sans saisie, rien');

		$short151 = Form2143_2026Lib::DECLARATION_SHORT_EXEMPT_151;

		['declaration' => $declaration] = $this->compute(10000, entries: [$short151 => $this->entry(600)], shortExempt: 400);

		$this->assertEquals([$short151 => ['value' => 600, 'line' => 400, 'total' => Form2143_2026Lib::DECLARATION_SHORT_EXEMPT]], $declaration['gaps']['parts'], 'au-dessus de la part exonérée à court terme, il se signale');

		['declaration' => $declaration] = $this->compute(10000, entries: [$short151 => $this->entry(400)], shortExempt: 400);

		$this->assertEquals([], $declaration['gaps']['parts'], 'égal à sa case, il passe');

		['declaration' => $declaration] = $this->compute(10000, disposalTotals: ['long' => 4000], entries: ['2143-A2' => $this->entry(1000), $exempt151 => $this->entry(1000), $short151 => $this->entry(600)], shortExempt: 400);

		$this->assertEquals([$short151], array_keys($declaration['gaps']['parts']), 'chaque « dont » se compare à sa propre case, pas à la voisine');

	}

	/**
	 * Le cadre C répartit g entre les associés : la somme des parts retombe sur g, abattements compris.
	 */
	public function testSharesSumToProfit(): void {

		$cAssociate = new \Collection();

		foreach([1 => [60.0, 5000, 800], 2 => [40.0, NULL, NULL]] as $id => [$profitShare, $compensation, $allowance]) {
			$cAssociate[$id] = new Associate([
				'id' => $id,
				'type' => Associate::NATURAL,
				'firstNames' => 'Associé',
				'lastName' => (string)$id,
				'usageName' => NULL,
				'capitalShare' => $profitShare,
				'profitShare' => $profitShare,
				'compensation' => $compensation,
				'interest' => NULL,
				'youngFarmerAllowance' => $allowance,
			]);
		}

		[
			'section' => $section,
			'declaration' => $declaration,
		] = $this->compute(20001, balances: ['64100000' => 5000.0], dep: 1000, allowances: 800);

		$shares = ShareLib::compute($cAssociate, $section, Declaration2143Lib::getShareBases($declaration), [], NULL);

		$profit = $this->value($declaration, Form2143_2026Lib::DECLARATION_PROFIT);

		$this->assertEquals($profit, $shares['bases'][ShareLib::RESULT], 'la base est g');
		$this->assertEquals($profit, $shares['totals'][ShareLib::RESULT], 'le total des parts retombe sur g');
		$this->assertEquals($profit, array_sum(array_map(fn(array $cases) => $cases[ShareLib::RESULT]['value'], $shares['associates'])), 'la somme des parts vaut g');

	}

	/**
	 * Le cadre D se lit des comptes 6234 et 6257 comme le cadre G de la 2139, mais ne signale rien chez une société,
	 * qui ne le sert pas.
	 */
	public function testGeneralExpensesForIndividualOnly(): void {

		['declaration' => $declaration] = $this->compute(10000, balances: ['62340000' => 3500.4, '62570000' => 120.0, '62510000' => 7000.0]);

		$this->assertEquals(3500, $this->value($declaration, DeclarationLib::GIFTS), 'les cadeaux, arrondis à l\'euro');
		$this->assertEquals(120, $this->value($declaration, DeclarationLib::RECEPTIONS), 'les réceptions');

		$individual = Declaration2143Lib::getFrameGaps($declaration, FALSE);
		$company = Declaration2143Lib::getFrameGaps($declaration, TRUE);

		$this->assertEquals(DeclarationLib::getTravelExpensesGap($declaration), $individual['travelExpenses'], 'une entreprise individuelle a l\'alerte du cadre G');
		$this->assertTrue($individual['travelExpenses'] !== [], 'les voyages passent le seuil des réceptions');
		$this->assertEquals([], $company['travelExpenses'], 'une société n\'a pas d\'alerte de frais de voyage');

		// Des cadeaux saisis sous le seuil que leurs comptes dépassent (R109)
		['declaration' => $declaration] = $this->compute(10000, balances: ['62340000' => 3500.0], entries: [DeclarationLib::GIFTS => $this->entry(2000, 3500)]);

		$this->assertTrue(Declaration2143Lib::getFrameGaps($declaration, FALSE)['generalExpenses'] !== [], 'la saisie sous le seuil se signale');
		$this->assertEquals([], Declaration2143Lib::getFrameGaps($declaration, TRUE)['generalExpenses'], 'une société n\'a pas d\'alerte de seuil');

	}

	/**
	 * Un cadeau saisi dont le calcul a changé se signale à une entreprise individuelle, jamais à une société.
	 */
	public function testGeneralExpensesChangedForIndividualOnly(): void {

		['declaration' => $declaration] = $this->compute(10000, balances: ['62340000' => 400.0], entries: [DeclarationLib::GIFTS => $this->entry(300, 250)]);

		$codes = fn(array $gaps) => array_column($gaps['changed'], 'code');

		$this->assertEquals([DeclarationLib::GIFTS], $codes(Declaration2143Lib::getFrameGaps($declaration, FALSE)), 'le calcul changé se signale');
		$this->assertEquals([], $codes(Declaration2143Lib::getFrameGaps($declaration, TRUE)), 'une société ne le voit pas');

	}

	/**
	 * Toute case du formulaire a son calcul, même vide : la page ne rend aucun trou que l'écran lirait.
	 */
	public function testEveryCaseComputed(): void {

		['declaration' => $declaration] = $this->compute(10000);

		$this->assertEquals(array_keys(Form2143_2026Lib::DECLARATION), array_keys($declaration['cases']), 'les cases dans l\'ordre du formulaire');
		$this->assertEquals([], array_keys(array_filter($declaration['cases'], fn($case) => is_array($case) === FALSE)), 'aucune case sans calcul');

	}

	/**
	 * Chaque écran n'enregistre que ses cases : doUpdateCase refuse ce que rejettent Form2143_2026Lib::acceptCase() et
	 * TaxReturnLib::acceptCase2139(). La 2139 refuse toute case de la 2143, la 2143 n'admet que les siennes et le cadre
	 * D, dont les codes sont ceux de la 2139. La page elle-même ne se joue pas ici : elle n'ouvre la liasse qu'aux
	 * structures de FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA, qui ne nomme aucune structure de test.
	 */
	public function testCrossForms(): void {

		$isAccepted2143 = fn(string $code) => Form2143_2026Lib::acceptCase($code);
		$isRefused2139 = fn(string $code) => (TaxReturnLib::acceptCase2139($code) === FALSE);

		$this->assertTrue($isRefused2139(Form2143_2026Lib::DECLARATION_ACTIVITY), 'une case du 2143-SD est refusée à la 2139');
		$this->assertTrue($isRefused2139('2143-XJ'), 'une case de la 2151 aussi');
		$this->assertFalse($isAccepted2143(DeclarationLib::LONG_GAIN), 'une case de la page 1 de la 2139 est refusée à la 2143');
		$this->assertTrue($isAccepted2143(DeclarationLib::GIFTS), 'les cadeaux sont admis à la 2143');
		$this->assertFalse($isRefused2139(DeclarationLib::GIFTS), 'et à la 2139');
		$this->assertTrue(DeclarationLib::isCase(DeclarationLib::GIFTS), 'sous le code de la 2139');

		foreach(Form2143_2026Lib::DECLARATION as $code => [$nature]) {

			if($nature === ResultLib::COPIED) {
				$this->assertFalse($isAccepted2143($code), $code.' se recopie et ne se saisit pas');
			}

		}

	}

}
?>
