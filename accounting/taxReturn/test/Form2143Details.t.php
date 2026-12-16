<?php
namespace taxReturn;

/**
 * La 2151-ter de la 2143 (Details2143Lib), depuis des feuillets du 2146, une section B et des saisies posés à la main :
 * aucune requête.
 *
 * Le détail ne lit que le plan comptable de l'exercice, que les tests parcourent tous les deux. Le mode de tenue et
 * l'assujettissement à la TVA ne changent que la TVA collectée, reçue toute calculée : la matrice des régimes n'a rien à
 * y parcourir.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Details
 */
class Form2143DetailsTest extends \Test {

	/**
	 * Des feuillets du 2146 réduits aux trois lignes que la 2151-ter détaille : chaque ligne vaut la somme de ses comptes,
	 * arrondie pour la case.
	 */
	private function taxReturn(array $accounts): array {

		$taxReturn = ['cases' => [], 'amounts' => [], 'accounts' => []];

		foreach(['FZ', 'GC', 'GD'] as $line) {

			$taxReturn['accounts'][$line] = $accounts[$line] ?? [];
			$taxReturn['amounts'][$line] = round(array_sum($taxReturn['accounts'][$line]), 2);
			$taxReturn['cases'][$line] = (int)round($taxReturn['amounts'][$line]);

		}

		return $taxReturn;

	}

	private const ACCOUNTS = [
		'FZ' => ['60111000' => 1000.4, '60221000' => 300.0, '60222000' => 200.0, '60910000' => -100.0],
		'GC' => ['61100000' => 500.0, '61310000' => 1000.0, '61320000' => 200.0, '61410000' => 50.0, '61420000' => 30.0, '60610000' => 400.0],
		'GD' => ['63512000' => 800.0, '63511000' => 150.0, '63100000' => 50.0],
	];

	/** Une section B de la 2139 réduite au cadre des travailleurs indépendants */
	private function section(array $values = []): array {

		$section = ['cases' => []];

		foreach(['HM', 'HN'] as $code) {
			$section['cases'][$code] = [
				'nature' => ResultLib::PRECOMPUTED,
				'computed' => $values[$code] ?? NULL,
				'value' => $values[$code] ?? NULL,
				'isManual' => FALSE,
				'changed' => NULL,
				'entry' => NULL,
			];
		}

		return $section;

	}

	private function entry(int $value): array {
		return ['value' => $value, 'computed' => NULL];
	}

	private function compute(array $accounts = [], array $entries = [], ?int $collectedVat = NULL, array $section = [], array $social = []): array {

		$social = ResultLib::getPrecomputedEntries(['SC' => $social['SC'] ?? NULL, 'SD' => $social['SD'] ?? NULL], []);

		return Details2143Lib::compute($this->taxReturn($accounts), TRUE, $this->section($section), $social, $collectedVat, $entries);

	}

	/**
	 * Au plan agricole, chaque compte va à la case dont le début de numéro est le plus long : 6141 en ZO plutôt qu'en ZP,
	 * 6132 en ZP faute de 6131, 60221 seul en ZI et 63512 seul en ZV. Les autres comptes prennent le reste et le total
	 * reprend la ligne.
	 */
	public function testAgriculturalPlan(): void {

		$values = Details2143Lib::getDetails($this->taxReturn(self::ACCOUNTS), TRUE);

		$this->assertEquals([
			'ZD' => 1000, 'ZE' => NULL, 'ZF' => NULL, 'ZG' => NULL, 'ZH' => NULL, 'ZI' => 300, 'ZJ' => 100, 'ZK' => 1400,
			'ZL' => 500, 'ZM' => NULL, 'ZN' => NULL, 'ZO' => 1050, 'ZP' => 230, 'ZQ' => NULL, 'ZR' => NULL, 'ZS' => NULL, 'ZT' => 400, 'ZU' => 2180,
			'ZV' => 800, 'ZW' => 200, 'ZX' => 1000,
		], $values);

	}

	/**
	 * Au plan général, 601 n'est pas détaillé : ZD à ZH restent vides et tout va aux autres achats, sauf le 60221. Les
	 * fermages sont au 6132, et la 6131 comme la 614 vont au reste des locations.
	 */
	public function testGeneralPlan(): void {

		$values = Details2143Lib::getDetails($this->taxReturn(self::ACCOUNTS), FALSE);

		$this->assertEquals(
			['ZD' => NULL, 'ZE' => NULL, 'ZF' => NULL, 'ZG' => NULL, 'ZH' => NULL, 'ZI' => 300, 'ZJ' => 1100, 'ZK' => 1400],
			array_intersect_key($values, array_flip(['ZD', 'ZE', 'ZF', 'ZG', 'ZH', 'ZI', 'ZJ', 'ZK']))
		);

		$this->assertEquals(['ZO' => 200, 'ZP' => 1080, 'ZT' => 400, 'ZU' => 2180], array_intersect_key($values, array_flip(['ZO', 'ZP', 'ZT', 'ZU'])));
		$this->assertEquals(['ZV' => 800, 'ZW' => 200, 'ZX' => 1000], array_intersect_key($values, array_flip(['ZV', 'ZW', 'ZX'])));

	}

	/**
	 * Une ligne vide rend un détail vide et des autres comptes nuls, et des comptes qui se compensent laissent leur case à
	 * zéro, pas vide.
	 */
	public function testEmpty(): void {

		$values = Details2143Lib::getDetails($this->taxReturn(['GD' => ['63512000' => 120.0, '63512100' => -120.0]]), TRUE);

		$this->assertEquals(['ZD' => NULL, 'ZI' => NULL, 'ZJ' => 0, 'ZK' => 0], array_intersect_key($values, array_flip(['ZD', 'ZI', 'ZJ', 'ZK'])));
		$this->assertEquals(['ZV' => 0, 'ZW' => 0, 'ZX' => 0], array_intersect_key($values, array_flip(['ZV', 'ZW', 'ZX'])));

	}

	/**
	 * Le détail s'arrondit case par case et additionne toujours la ligne. Un écart d'arrondi qui rendrait les autres comptes
	 * négatifs sans qu'aucun ne soit créditeur passe à la plus grosse case détaillée, la première à égalité, et ne se
	 * signale pas ; un compte crédité qui dépasse les autres se signale.
	 */
	public function testOthersRemainder(): void {

		$output = $this->compute([
			'FZ' => ['60111000' => 100.5, '60112000' => 100.5],
			'GC' => ['61100000' => 500.0, '61910000' => -300.0],
		]);

		$this->assertEquals([100, 101, 0, 201], [$output['cases']['ZD']['value'], $output['cases']['ZE']['value'], $output['cases']['ZJ']['value'], $output['cases']['ZK']['value']]);
		$this->assertEquals([500, -300, 200], [$output['cases']['ZL']['value'], $output['cases']['ZT']['value'], $output['cases']['ZU']['value']]);

		$this->assertEquals(['ZT' => ['value' => -300, 'total' => 'ZU']], $output['gaps']['detailsOthers']);

		$output = $this->compute(['FZ' => ['60111000' => 100.5, '60112000' => 300.5]]);

		$this->assertEquals([101, 300, 0, 401], [$output['cases']['ZD']['value'], $output['cases']['ZE']['value'], $output['cases']['ZJ']['value'], $output['cases']['ZK']['value']]);
		$this->assertEquals([], $output['gaps']['detailsOthers']);

	}

	/**
	 * Les deux bords du contrôle des autres comptes : un reste de -0,40 s'arrondit à une case nulle et ne se signale
	 * pas, un reste de -1 donne une case à -1 qui se signale avec ce montant.
	 */
	public function testOthersBounds(): void {

		$output = $this->compute(['FZ' => ['60111000' => 100.0, '60910000' => -0.4]]);

		$this->assertEquals([100, 0, 100], [$output['cases']['ZD']['value'], $output['cases']['ZJ']['value'], $output['cases']['ZK']['value']]);
		$this->assertEquals([], $output['gaps']['detailsOthers']);

		$output = $this->compute(['FZ' => ['60111000' => 100.0, '60910000' => -1.0]]);

		$this->assertEquals([100, -1, 99], [$output['cases']['ZD']['value'], $output['cases']['ZJ']['value'], $output['cases']['ZK']['value']]);
		$this->assertEquals(['ZJ' => ['value' => -1, 'total' => 'ZK']], $output['gaps']['detailsOthers']);

	}

	/**
	 * La masse salariale, l'effectif et la superficie se réclament, la répartition de la superficie tant qu'aucune de ses
	 * réponses n'est donnée. Une superficie qui ne vaut pas sa répartition se signale dès qu'une réponse est donnée,
	 * pas sur la seule mise à disposition par l'associé, comme HB à la 2139.
	 */
	/**
	 * Les apprentis et les handicapés de l'effectif moyen sont facultatifs et se signalent quand ils le dépassent,
	 * décimale comprise, un effectif vide valant zéro.
	 */
	public function testWorkforceParts(): void {

		$output = $this->compute();

		$this->assertFalse($output['cases']['UR1']['isToFill'], 'Les apprentis ne se réclament pas');
		$this->assertFalse($output['cases']['UR2']['isToFill'], 'ni les handicapés');
		$this->assertEquals([], $output['gaps']['detailsWorkforce']);

		$output = $this->compute(entries: [
			'2143-UR' => ['value' => 2.5, 'computed' => NULL],
			'2143-UR1' => ['value' => 2.5, 'computed' => NULL],
			'2143-UR2' => ['value' => 2.6, 'computed' => NULL],
		]);

		$this->assertEquals(['2143-UR2' => ['value' => 2.6, 'line' => 2.5]], $output['gaps']['detailsWorkforce'], 'Égal à l\'effectif, il passe ; au-dessus d\'un dixième, il se signale');

		$output = $this->compute(entries: ['2143-UR1' => ['value' => 1.0, 'computed' => NULL]]);

		$this->assertEquals(['2143-UR1' => ['value' => 1.0, 'line' => 0.0]], $output['gaps']['detailsWorkforce'], 'Sans effectif moyen, un apprenti le dépasse');

	}

	public function testEntries(): void {

		$output = $this->compute();

		foreach(['UQ', 'UR', 'UT', 'UU', 'UW', 'UX'] as $code) {
			$this->assertTrue($output['cases'][$code]['isToFill'], $code.' se réclame vide');
		}

		foreach(['ZA', 'ZB', 'ZC', 'ZZ', 'UP', 'US', 'UY', 'UV'] as $code) {
			$this->assertFalse($output['cases'][$code]['isToFill'], $code.' ne se réclame pas');
		}

		$this->assertEquals([], $output['gaps']['detailsAreas'], 'Rien de saisi, rien à comparer');

		$output = $this->compute(entries: ['2143-UT' => $this->entry(1000), '2143-UV' => $this->entry(400)]);

		$this->assertEquals([], $output['gaps']['detailsAreas'], 'La mise à disposition seule ne déclenche pas la comparaison');
		$this->assertTrue($output['cases']['UU']['isToFill'], 'ni ne répond à la répartition');

		$output = $this->compute(entries: ['2143-UT' => $this->entry(1000), '2143-UU' => $this->entry(600)]);

		$this->assertFalse($output['cases']['UW']['isToFill'], 'Une réponse donnée, la répartition ne se réclame plus');
		$this->assertFalse($output['cases']['UX']['isToFill']);
		$this->assertEquals(['total' => 1000, 'sum' => 600], $output['gaps']['detailsAreas']);

		$output = $this->compute(entries: ['2143-UT' => $this->entry(1000), '2143-UU' => $this->entry(600), '2143-UV' => $this->entry(400)]);

		$this->assertEquals([], $output['gaps']['detailsAreas'], 'Une répartition qui vaut la superficie ne se signale pas');

	}

	/**
	 * Le revenu brut social de la 2151-ter depuis une 2151 calculée : la section B sur les saisies de la 2143, puis la
	 * 2151, puis la 2151-ter, comme TaxReturnLib::refreshEntries2143().
	 */
	private function social(array $entries, array $lines = []): array {

		$contributions = 6000;

		$section = ResultLib::compute(['FJ' => 20000, 'EY' => $contributions], [], TRUE, ['long' => 0, 'short' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 0], FALSE, NULL, Result2143Lib::getResultEntries($entries), Result2143Lib::getResultLines($lines), FALSE, FALSE, NULL, NULL, NULL, NULL);
		$result = Result2143Lib::compute($section, $entries, NULL, $contributions);

		$cases = Details2143Lib::compute($this->taxReturn([]), TRUE, $section, $result['social'], NULL, $entries)['cases'];

		return [$cases['SC']['value'], $cases['SD']['value']];

	}

	/**
	 * Audit du 03/11/2026, n° 1 et 4 : SC ou SD = WP + GF + SA − XP − XA + KB + WY − SB, la séquence de la notice
	 * 2142-NOT-SD sans A5, sur la 2151.
	 * Les réintégrations et les déductions propres à la 2143 y entrent, que HO et HP de la section B ne voient pas : WD,
	 * WK, et WJ et WS depuis le cadre II de la 2151-bis. A5 reprend HL, que SA compte déjà : elle n'entre qu'une fois.
	 */
	public function testSocialIncome(): void {

		$entry = fn(int $value) => ['value' => $value, 'computed' => NULL];
		$dep = ['2143-FR' => [['id' => NULL, 'key' => ResultLib::DEP, 'label' => NULL, 'value' => 4000, 'computed' => NULL]]];
		$entries = ['2143-WD' => $entry(1200), '2143-WK' => $entry(800), '2143-7D' => $entry(5000)];

		$this->assertEquals([NULL, 29000], $this->social($entries, $dep), 'WA 20 000, WD 1 200, WJ 5 000 et WK 800 en WP, plus GF 6 000, moins la DEP de 4 000 en XP');
		$this->assertEquals([NULL, 28500], $this->social($entries + ['2143-WR' => $entry(500)], $dep), 'WR baisse XA, donc SD');
		$this->assertEquals([NULL, 28300], $this->social($entries + ['2143-7E' => $entry(700)], $dep), 'WS reprend la reprise du cadre II, déduite par XA');
		$this->assertEquals([NULL, 29300], $this->social($entries + ['2143-A5' => $entry(300)], $dep), 'la déduction de l\'article 39 decies n\'entre qu\'une fois, par SA');
		$this->assertEquals([7000, NULL], $this->social(['2143-WR' => $entry(33000)]), 'un revenu négatif va en SC');

	}

	/**
	 * La TVA collectée se reprend des déclarations et se réclame quand elles ne couvrent pas l'exercice, et le cadre des
	 * travailleurs indépendants reprend SA et SB de la section B, et SC et SD de la 2151.
	 */
	public function testCopied(): void {

		$output = $this->compute(collectedVat: 5000, section: ['HM' => 12000, 'HN' => 3000], social: ['SC' => 800]);

		$this->assertEquals(5000, $output['cases']['ZY']['value']);
		$this->assertFalse($output['cases']['ZY']['isToFill']);

		$this->assertEquals(['SA' => 12000, 'SB' => 3000, 'SC' => 800, 'SD' => NULL], array_map(fn($case) => $case['value'], array_intersect_key($output['cases'], array_flip(['SA', 'SB', 'SC', 'SD']))));
		$this->assertEquals(ResultLib::PRECOMPUTED, $output['cases']['SA']['nature']);

		$output = $this->compute(entries: ['2143-ZY' => ['value' => 4200, 'computed' => NULL]]);

		$this->assertEquals(4200, $output['cases']['ZY']['value'], 'Saisie sans déclaration, la TVA collectée garde la saisie');
		$this->assertTrue($this->compute()['cases']['ZY']['isToFill'], 'Sans déclaration ni saisie, la TVA collectée se réclame');

	}

	/**
	 * Le taux d'intérêt servi aux associés se saisit en pourcentage, avec une virgule ou un point et deux décimales au
	 * plus, s'enregistre en centièmes de point et se relit tel qu'il a été saisi.
	 */
	public function testRate(): void {

		// Des paires plutôt que des clés : PHP ferait de la clé '3' un entier, qu'aucun formulaire ne poste
		foreach([['2,75', 275], ['2.5', 250], ['3', 300], ['0,05', 5]] as [$input, $expected]) {

			$eEntry = new Entry();
			$eEntry->build(['code', 'value'], ['code' => Form2143_2026Lib::DETAILS_RATE, 'value' => $input]);

			$this->assertEquals($expected, $eEntry['value'], $input.' s\'enregistre en centièmes de point');

		}

		// Le texte rendu est ici un contrat : c'est lui que porte le PDF remis avec la liasse
		$this->assertEquals('2,75 %', new ResultUi()->getValue(Form2143_2026Lib::DETAILS_RATE, 275));

		foreach(['2,755', '-1', '2 %', 'deux'] as $input) {

			$fw = new \FailWatch();

			$eEntry = new Entry();
			$eEntry->build(['code', 'value'], ['code' => Form2143_2026Lib::DETAILS_RATE, 'value' => $input]);

			$this->assertTrue($fw->has('Entry::value.rate'), $input.' se refuse, lu : '.json_encode($fw->get()));

		}

	}

	/**
	 * Chaque case de la 2151-ter, dans l'ordre du formulaire, et aucune autre.
	 */
	public function testOrder(): void {

		$this->assertEquals(Details2143Lib::ORDER, array_keys($this->compute(self::ACCOUNTS)['cases']));

	}

}
?>
