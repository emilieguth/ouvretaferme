<?php
namespace taxReturn;

/**
 * La page 1 de la 2139 (DeclarationLib::compute()), depuis une section B, des soldes et des
 * saisies posés à la main : aucune requête.
 *
 * Les montants reprennent la planche de l'incrément 4 :
 * FS 32 787 dont une DEP de 8 000, revenus exonérés de 90 € et 3 € de frais, 1 614 € au 7770, une
 * plus-value à court terme de 38 000 € et à long terme de 4 000 €.
 *
 * Hérite d'AccountingTest pour parcourir les quatre régimes : ni la tenue ni l'assujettissement n'entrent
 * dans la page 1, qui ne lit que la section B et les cessions.
 *
 * Lancement : dev/test package=taxReturn file=Declaration
 */
class DeclarationTest extends \account\AccountingTest {

	private const IDENTITY = [
		'name' => 'EARL des Prés Hauts',
		'address' => 'Le Bourg, 15130 Ytrac',
		'siret' => '12345678900012',
		'startDate' => '2025-01-01',
		'endDate' => '2025-12-31',
	];

	/**
	 * Les lignes de FR et de FP portent les clés que la page 1 lit : la plus-value nette à long terme et la
	 * part exonérée à court terme quand elles ont un montant, la DEP et l'étalement à court terme toujours.
	 */
	private function result(?int $fs, ?int $ft, ?int $dep = NULL, ?int $longGain = 4000, ?int $shortExempt = NULL, ?int $shortDeferred = NULL, ?int $shortReported = NULL, ?int $depReported = NULL): array {

		$deductions = [];

		if($longGain !== NULL) {
			$deductions[] = ['key' => ResultLib::LONG_GAIN, 'value' => $longGain];
		}

		if($shortExempt !== NULL) {
			$deductions[] = ['key' => ResultLib::SHORT_EXEMPT, 'value' => $shortExempt];
		}

		$deductions[] = ['key' => ResultLib::DEP, 'value' => $dep];
		$deductions[] = ['key' => ResultLib::SHORT_DEFERRED, 'value' => $shortDeferred];

		return [
			'cases' => [
				'FS' => ['value' => $fs],
				'FT' => ['value' => $ft],
			],
			'lines' => [
				ResultLib::REINTEGRATIONS => [
					['key' => ResultLib::SHORT_REPORTED, 'value' => $shortReported],
					['key' => ResultLib::DEP_REPORTED, 'value' => $depReported],
				],
				ResultLib::DEDUCTIONS => $deductions,
			],
		];

	}

	private function entry(int|float|null $value, ?int $computed = NULL): array {
		return ['value' => $value, 'text' => NULL, 'computed' => $computed, 'computedText' => NULL, 'updatedAt' => '2026-09-27 10:00:00', 'updatedBy' => new \user\User()];
	}

	private function text(?string $text, ?string $computedText = NULL): array {
		return ['value' => NULL, 'text' => $text, 'computed' => NULL, 'computedText' => $computedText, 'updatedAt' => '2026-09-27 10:00:00', 'updatedBy' => new \user\User()];
	}

	private function compute(array $result, array $entries = [], array $balances = ['7770' => -1614], array $disposalTotals = ['short' => 38000, 'long' => 4000], int $unclassifiedDisposals = 0, ?int $allowances = NULL, array $exemption = []): array {
		return DeclarationLib::compute(self::IDENTITY, $result, $balances, $disposalTotals, $exemption, $unclassifiedDisposals, $entries, $allowances);
	}

	private function value(array $declaration, string $code): int|string|null {
		return $declaration['cases'][$code]['value'];
	}

	/** Cadre A : les cases pré-calculées de la structure et de l'exercice, les cases saisies vides. */
	public function testIdentity(): void {

		$declaration = $this->compute($this->result(32787, NULL, 8000));

		$this->assertEquals(array_keys(DeclarationLib::CASES), array_keys($declaration['cases']), 'une case par code, dans l\'ordre du formulaire');
		$this->assertEquals('EARL des Prés Hauts', $this->value($declaration, DeclarationLib::NAME));
		$this->assertEquals('2025-12-31', $this->value($declaration, DeclarationLib::END));
		$this->assertEquals([ResultLib::ENTRY, NULL], [$declaration['cases'][DeclarationLib::ACTIVITY]['nature'], $this->value($declaration, DeclarationLib::ACTIVITY)], 'l\'activité se saisit');
		$this->assertEquals([1, 'Ouvretaferme'], [$this->value($declaration, DeclarationLib::COMPUTERIZED), $this->value($declaration, DeclarationLib::SOFTWARE)], 'comptabilité informatisée, par Ouvretaferme (R92)');

	}

	/** Une case texte saisie manuellement garde son calcul dans computedText, et signale qu'il a changé (R67, R68). */
	public function testManualText(): void {

		$same = $this->compute($this->result(32787, NULL), [
			DeclarationLib::NAME => $this->text('EARL Les Prés Hauts', 'EARL des Prés Hauts'),
		]);

		$case = $same['cases'][DeclarationLib::NAME];

		$this->assertEquals(['EARL Les Prés Hauts', 'EARL des Prés Hauts', TRUE, NULL], [$case['value'], $case['computed'], $case['isManual'], $case['changed']], 'saisie manuellement, même calcul qu\'à la saisie');
		$this->assertEquals([], $same['gaps']['changed']);

		$moved = $this->compute($this->result(32787, NULL), [
			DeclarationLib::NAME => $this->text('EARL Les Prés Hauts', 'EARL du Bourg'),
		]);

		$this->assertEquals(['from' => 'EARL du Bourg', 'to' => 'EARL des Prés Hauts'], $moved['cases'][DeclarationLib::NAME]['changed']);
		$this->assertEquals([DeclarationLib::NAME], array_column($moved['gaps']['changed'], 'code'), 'la carte en tête la liste');

	}

	/**
	 * Cadre B de la planche : la ligne 1 recopie FS, c vaut a − b, la DEP s'affiche en l sans entrer dans
	 * la colonne 2 (W1), g est la différence des deux totaux.
	 */
	public function testSummary(): void {

		$declaration = $this->compute($this->result(32787, NULL, 8000), [
			DeclarationLib::INCOME_GROSS => $this->entry(90),
			DeclarationLib::INCOME_COSTS => $this->entry(3),
		]);

		$this->assertEquals([32787, NULL], [$this->value($declaration, DeclarationLib::RESULT_PROFIT), $this->value($declaration, DeclarationLib::RESULT_LOSS)], 'ligne 1');
		$this->assertEquals(87, $this->value($declaration, DeclarationLib::INCOME_NET), 'c = 90 − 3');
		$this->assertEquals(8000, $this->value($declaration, DeclarationLib::DEP), 'l recopie la DEP de FR');
		$this->assertEquals([32787, 87], [$this->value($declaration, DeclarationLib::TOTAL_PROFIT), $this->value($declaration, DeclarationLib::TOTAL_LOSS)], 'la DEP n\'entre pas dans la colonne 2');
		$this->assertEquals([32700, NULL, NULL], [$this->value($declaration, DeclarationLib::PROFIT), $this->value($declaration, DeclarationLib::LOSS), $this->value($declaration, DeclarationLib::DEFICIT)], 'g = 32 787 − 87, ni h ni k');

		$empty = $this->compute($this->result(32787, NULL));

		$this->assertEquals([NULL, NULL], [$this->value($empty, DeclarationLib::INCOME_NET), $this->value($empty, DeclarationLib::DEP)], 'ni a ni b saisis : c reste vide, sans DEP : l aussi');

	}

	/** Un déficit : h en colonne 2, recopié en k (R88). */
	public function testLoss(): void {

		$declaration = $this->compute($this->result(NULL, 5000), [
			DeclarationLib::INCOME_TAXED => $this->entry(1000),
		]);

		$this->assertEquals([NULL, 6000], [$this->value($declaration, DeclarationLib::TOTAL_PROFIT), $this->value($declaration, DeclarationLib::TOTAL_LOSS)], 'colonne 2 : 5 000 + 1 000 de revenus imposés ailleurs');
		$this->assertEquals([NULL, 6000, 6000], [$this->value($declaration, DeclarationLib::PROFIT), $this->value($declaration, DeclarationLib::LOSS), $this->value($declaration, DeclarationLib::DEFICIT)]);
		$this->assertEquals([], $declaration['gaps']['youngFarmer'], 'sans abattement, aucun écart');

	}

	/**
	 * BOI-BA-BASE-30-10-30 § 40 et 50 : l'abattement en faveur des jeunes agriculteurs s'applique avant la
	 * DEP et ne constate aucun déficit. Rien ne se corrige seul, l'écart le dit.
	 */
	public function testYoungFarmer(): void {

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(10000),
		]);

		$this->assertEquals([32787, 10000, 22787], [$this->value($declaration, DeclarationLib::TOTAL_PROFIT), $this->value($declaration, DeclarationLib::TOTAL_LOSS), $this->value($declaration, DeclarationLib::PROFIT)], 'g = 32 787 − 10 000');
		$this->assertEquals([], $declaration['gaps']['youngFarmer'], 'un abattement sous le bénéfice');

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(32787),
		]);

		$this->assertEquals([], $declaration['gaps']['youngFarmer'], 'un abattement égal au bénéfice le ramène à zéro');

		$declaration = $this->compute($this->result(32787, NULL, 8000), [
			DeclarationLib::YOUNG_FARMER => $this->entry(40000),
		]);

		$this->assertEquals([], $declaration['gaps']['youngFarmer'], 'le bénéfice se lit avant la DEP : 32 787 + 8 000');

		$declaration = $this->compute($this->result(32787, NULL, 8000), [
			DeclarationLib::INCOME_GROSS => $this->entry(90),
			DeclarationLib::INCOME_COSTS => $this->entry(3),
			DeclarationLib::YOUNG_FARMER => $this->entry(40750),
		]);

		$this->assertEquals(['allowance' => 40750, 'before' => 40700], $declaration['gaps']['youngFarmer'], 'il dépasse le bénéfice, diminué des revenus exonérés');
		$this->assertEquals(8050, $this->value($declaration, DeclarationLib::LOSS), 'et le déficit h reste celui du calcul');

		$declaration = $this->compute($this->result(NULL, 5000), [
			DeclarationLib::YOUNG_FARMER => $this->entry(1000),
		]);

		$this->assertEquals(['allowance' => 1000, 'before' => -5000], $declaration['gaps']['youngFarmer'], 'un abattement sur un déficit');

	}

	/**
	 * Notice 2139-NOT-SD, rubrique EE : l'abattement en faveur des jeunes agriculteurs ne porte pas sur la part du
	 * bénéfice que produisent les recettes accessoires de l'article 75 du CGI rattachées. Faute de connaître cette
	 * part, une alerte le rappelle dès qu'un abattement côtoie des recettes rattachées (audit du 03/11/2026).
	 */
	public function testYoungFarmerAncillary(): void {

		$this->assertEquals(['allowance' => 5000], DeclarationLib::getYoungFarmerAncillaryGap(TaxReturnLib::ANCILLARY_ATTACHED, 5000), 'des recettes rattachées et un abattement');
		$this->assertEquals([], DeclarationLib::getYoungFarmerAncillaryGap(TaxReturnLib::ANCILLARY_DETACHED, 5000), 'des recettes déclarées à part n\'entrent pas dans le bénéfice abattu');
		$this->assertEquals([], DeclarationLib::getYoungFarmerAncillaryGap(TaxReturnLib::ANCILLARY_NONE, 5000), 'sans recettes accessoires');
		$this->assertEquals([], DeclarationLib::getYoungFarmerAncillaryGap(TaxReturnLib::ANCILLARY_ATTACHED, 0), 'sans abattement');

	}

	/**
	 * R84 : la ligne e d'une société recopie la somme des abattements des fiches de ses associés, et une
	 * saisie restée du temps de l'entreprise individuelle ne compte plus.
	 */
	public function testYoungFarmerOfCompany(): void {

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(500),
		], allowances: 10000);

		$case = $declaration['cases'][DeclarationLib::YOUNG_FARMER];

		$this->assertEquals([ResultLib::COPIED, 10000, FALSE], [$case['nature'], $case['value'], $case['isManual']], 'la somme des fiches, et non la saisie');
		$this->assertEquals(22787, $this->value($declaration, DeclarationLib::PROFIT), 'g = 32 787 − 10 000');

		$declaration = $this->compute($this->result(32787, NULL), allowances: 0);

		$this->assertEquals([NULL, 32787], [$this->value($declaration, DeclarationLib::YOUNG_FARMER), $this->value($declaration, DeclarationLib::PROFIT)], 'aucun abattement sur les fiches, la ligne e reste vide');

		$declaration = $this->compute($this->result(32787, NULL), allowances: 40000);

		$this->assertEquals([], $declaration['gaps']['youngFarmer'], 'R84 précisée : la somme des fiches dépasse le bénéfice, mais chaque abattement se plafonne à la part de son associé, que contrôlent les fiches');

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(40000),
		]);

		$this->assertEquals(['allowance' => 40000, 'before' => 32787], $declaration['gaps']['youngFarmer'], 'une entreprise individuelle qui saisit plus que son bénéfice lève l\'écart');

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(500),
		]);

		$this->assertEquals(ResultLib::ENTRY, $declaration['cases'][DeclarationLib::YOUNG_FARMER]['nature'], 'une entreprise individuelle la saisit');

	}

	/** 5 bis et ligne 7 : la plus-value à court terme et la quote-part de subvention, la moins-value, le long terme net (R87, R89). */
	public function testGains(): void {

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::LONG_DEDUCTION => $this->entry(1500),
		], balances: ['7470' => -500, '7770' => -1614, '7071' => -90000], unclassifiedDisposals: 6);

		$this->assertEquals(40114, $this->value($declaration, DeclarationLib::SHORT_GAIN), 'm = 38 000 + 500 (747) + 1 614 (777)');
		$this->assertEquals(['7470' => -500, '7770' => -1614], $declaration['subsidies'], 'les comptes de subvention lus, et eux seuls');
		$this->assertEquals(NULL, $this->value($declaration, DeclarationLib::SHORT_LOSS));
		$this->assertEquals([4000, 2500], [$this->value($declaration, DeclarationLib::LONG_GAIN), $this->value($declaration, DeclarationLib::LONG_NET)], 'net = 4 000 − 1 500');
		$this->assertEquals(6, $declaration['unclassifiedDisposals'], 'les cessions sans fiche, comptées pour la note sous m et sous la ligne 7');

		$losses = $this->compute($this->result(32787, NULL), balances: [], disposalTotals: ['short' => -2000, 'long' => -700]);

		$this->assertEquals([NULL, 2000], [$this->value($losses, DeclarationLib::SHORT_GAIN), $this->value($losses, DeclarationLib::SHORT_LOSS)], 'une moins-value à court terme va en n');

		// R87 corrigée (e4) : m ne prend que la fraction de la plus-value à court terme comprise dans FS
		$spread = $this->compute($this->result(32787, NULL, shortExempt: 3000, shortDeferred: 20000, shortReported: 4500), balances: ['7470' => -500]);

		$this->assertEquals(20000, $this->value($spread, DeclarationLib::SHORT_GAIN), 'm = 38 000 − 20 000 différés − 3 000 exonérés + 4 500 rapportés + 500 (747)');

		$over = $this->compute($this->result(32787, NULL, shortDeferred: 50000, shortReported: 4500), balances: []);

		$this->assertEquals(4500, $this->value($over, DeclarationLib::SHORT_GAIN), 'une part différée saisie au-delà de la plus-value ne rend pas négative celle de l\'exercice, les fractions rapportées restent');

		$reported = $this->compute($this->result(32787, NULL, shortReported: 4500), balances: [], disposalTotals: ['short' => -2000, 'long' => 0]);

		$this->assertEquals([4500, 2000], [$this->value($reported, DeclarationLib::SHORT_GAIN), $this->value($reported, DeclarationLib::SHORT_LOSS)], 'une fraction rapportée va en m même quand l\'exercice a une moins-value à court terme');
		$this->assertEquals([NULL, NULL], [$this->value($losses, DeclarationLib::LONG_GAIN), $this->value($losses, DeclarationLib::LONG_NET)], 'une moins-value à long terme ne va pas en ligne 7');

	}

	/**
	 * L9c, article 151 septies du CGI : les deux montants exonérés se proposent depuis ExemptionLib::applyAmounts()
	 * et restent modifiables. Sans ligne au cadre E, rien ne se propose ni ne se marque ; dès une cession, la case
	 * porte sa valeur, 0 compris ; un montant que l'exonération ne tranche pas se renseigne.
	 */
	public function testExemptionIsProposed(): void {

		$empty = $this->compute($this->result(10000, NULL));

		foreach([DeclarationLib::SHORT_EXEMPT, DeclarationLib::LONG_EXEMPT] as $code) {
			$this->assertEquals([ResultLib::PRECOMPUTED, NULL, FALSE], [$empty['cases'][$code]['nature'], $this->value($empty, $code), $empty['cases'][$code]['isToFill']], $code.' sans ligne au cadre E');
		}

		$loss = $this->compute($this->result(10000, NULL), disposalTotals: ['short' => -1500, 'long' => 0], exemption: $this->exemption(0.0, 0, 0));

		$this->assertEquals([0, 0], [$this->value($loss, DeclarationLib::SHORT_EXEMPT), $this->value($loss, DeclarationLib::LONG_EXEMPT)], 'une moins-value seule : 0, qui s\'écrit');
		$this->assertEquals([FALSE, FALSE], [$loss['cases'][DeclarationLib::SHORT_EXEMPT]['isToFill'], $loss['cases'][DeclarationLib::LONG_EXEMPT]['isToFill']]);

		$full = $this->compute($this->result(10000, NULL), exemption: $this->exemption(1.0, 38000, 4000));

		$this->assertEquals([38000, 4000], [$this->value($full, DeclarationLib::SHORT_EXEMPT), $this->value($full, DeclarationLib::LONG_EXEMPT)]);
		$this->assertEquals([0, FALSE], [$this->value($full, DeclarationLib::LONG_GAIN), $full['cases'][DeclarationLib::LONG_EXEMPT]['isManual']], 'le long terme entièrement exonéré vaut zéro, qui s\'écrit');
		$this->assertEquals($this->exemption(1.0, 38000, 4000), $full['exemption'], 'le taux et sa raison voyagent avec la page 1, jusque dans la photo du dépôt');

		$toVerify = $this->compute($this->result(10000, NULL), exemption: $this->exemption(NULL, NULL, NULL));

		$this->assertEquals([TRUE, TRUE], [$toVerify['cases'][DeclarationLib::SHORT_EXEMPT]['isToFill'], $toVerify['cases'][DeclarationLib::LONG_EXEMPT]['isToFill']], 'à vérifier : la case se renseigne');
		$this->assertEquals(4000, $this->value($toVerify, DeclarationLib::LONG_GAIN), 'tant qu\'elle est vide, rien ne se retire de la plus-value imposable');

		$entered = $this->compute($this->result(10000, NULL), [
			DeclarationLib::LONG_EXEMPT => $this->entry(1000, 4000),
			DeclarationLib::SHORT_EXEMPT => $this->entry(500),
		], exemption: $this->exemption(NULL, NULL, 4000));

		$this->assertEquals([1000, TRUE, NULL], [$this->value($entered, DeclarationLib::LONG_EXEMPT), $entered['cases'][DeclarationLib::LONG_EXEMPT]['isManual'], $entered['cases'][DeclarationLib::LONG_EXEMPT]['changed']], 'la saisie l\'emporte sur le calcul, qui n\'a pas changé');
		$this->assertEquals([500, FALSE], [$this->value($entered, DeclarationLib::SHORT_EXEMPT), $entered['cases'][DeclarationLib::SHORT_EXEMPT]['isToFill']], 'une case à vérifier saisie perd sa marque');
		$this->assertEquals(3000, $this->value($entered, DeclarationLib::LONG_GAIN));

	}

	/** FR déduit la plus-value à court terme exonérée telle que la page 1 l'affiche : la saisie, sinon le calcul. */
	public function testShortExemptOfResult(): void {

		$this->assertEquals(NULL, DeclarationLib::getShortExempt([], []), 'sans ligne au cadre E');
		$this->assertEquals(38000, DeclarationLib::getShortExempt($this->exemption(1.0, 38000, 4000), []), 'le calcul');
		$this->assertEquals(NULL, DeclarationLib::getShortExempt($this->exemption(NULL, NULL, NULL), []), 'à vérifier');
		$this->assertEquals(2000, DeclarationLib::getShortExempt($this->exemption(1.0, 38000, 4000), [DeclarationLib::SHORT_EXEMPT => $this->entry(2000, 38000)]), 'la saisie');

	}

	/** Ce que rend ExemptionLib::applyAmounts(), aux nets de la planche de l'incrément 4. */
	private function exemption(?float $rate, ?int $shortExempt, ?int $longExempt): array {

		return [
			'rate' => $rate,
			'reason' => ExemptionLib::RECEIPTS,
			'short' => 38000,
			'long' => 4000,
			'shortExempt' => $shortExempt,
			'longExempt' => $longExempt,
		];

	}

	/** Les écarts : un total saisi manuellement qui ne vaut plus ses lignes (R86), une DEP qui dépasse le bénéfice avant elle (CL-127). */
	/**
	 * Article 151 septies du CGI : la plus-value à long terme imposable est ce qui reste une fois
	 * retirées la part exonérée et celle dont l'imposition est différée.
	 */
	public function testExemptGains(): void {

		$exempt = $this->compute($this->result(10000, NULL), [
			DeclarationLib::LONG_EXEMPT => $this->entry(4000),
		]);

		$this->assertEquals([0, 0], [$this->value($exempt, DeclarationLib::LONG_GAIN), $this->value($exempt, DeclarationLib::LONG_NET)], 'une plus-value entièrement exonérée vaut zéro, qui s\'écrit');

		$partial = $this->compute($this->result(10000, NULL), [
			DeclarationLib::LONG_EXEMPT => $this->entry(1000),
			DeclarationLib::LONG_EXEMPT_151 => $this->entry(1000),
			DeclarationLib::LONG_DEFERRED => $this->entry(500),
			DeclarationLib::LONG_DEDUCTION => $this->entry(300),
		]);

		$this->assertEquals([2500, 2200], [$this->value($partial, DeclarationLib::LONG_GAIN), $this->value($partial, DeclarationLib::LONG_NET)], '4 000 − 1 000 − 500, le « dont » ne se retire pas une seconde fois');

		$over = $this->compute($this->result(10000, NULL), [
			DeclarationLib::LONG_EXEMPT => $this->entry(9000),
		]);

		$this->assertEquals(0, $this->value($over, DeclarationLib::LONG_GAIN), 'jamais négative');

		$loss = $this->compute($this->result(10000, NULL), [
			DeclarationLib::LONG_EXEMPT => $this->entry(1000),
		], disposalTotals: ['short' => 0, 'long' => -2500]);

		$this->assertEquals(NULL, $this->value($loss, DeclarationLib::LONG_GAIN), 'sans plus-value à long terme, la case reste vide');

		$this->assertEquals(
			[DeclarationLib::LONG_EXEMPT, DeclarationLib::LONG_GAIN, DeclarationLib::LONG_NET],
			DeclarationLib::getDependents(DeclarationLib::LONG_EXEMPT)
		);

	}

	/** e8 : les plus-values taxées selon les règles des particuliers ont un montant et une déduction saisis, et leur net se calcule. */
	public function testIndividualRules(): void {

		$empty = $this->compute($this->result(10000, NULL));

		$this->assertEquals(NULL, $this->value($empty, DeclarationLib::INDIVIDUAL_NET), 'rien de saisi, rien de calculé');
		$this->assertEquals(ResultLib::COPIED, $empty['cases'][DeclarationLib::INDIVIDUAL_NET]['nature'], 'le net ne se saisit pas');

		$declaration = $this->compute($this->result(10000, NULL), [
			DeclarationLib::INDIVIDUAL_GAIN => $this->entry(3000),
			DeclarationLib::INDIVIDUAL_DEDUCTION => $this->entry(800),
		]);

		$this->assertEquals(2200, $this->value($declaration, DeclarationLib::INDIVIDUAL_NET), 'net = 3 000 − 800');
		$this->assertEquals($this->value($empty, DeclarationLib::LONG_NET), $this->value($declaration, DeclarationLib::LONG_NET), 'le net à 12,80 % n\'en reçoit rien');

		$deduction = $this->compute($this->result(10000, NULL), [
			DeclarationLib::INDIVIDUAL_DEDUCTION => $this->entry(800),
		]);

		$this->assertEquals(-800, $this->value($deduction, DeclarationLib::INDIVIDUAL_NET), 'une déduction seule se voit dans le net, comme à 12,80 %');

		$this->assertEquals(
			[DeclarationLib::INDIVIDUAL_DEDUCTION, DeclarationLib::INDIVIDUAL_NET],
			DeclarationLib::getDependents(DeclarationLib::INDIVIDUAL_DEDUCTION)
		);

	}

	public function testGaps(): void {

		$totals = $this->compute($this->result(32787, NULL), [
			DeclarationLib::TOTAL_PROFIT => $this->entry(30000, 32787),
		]);

		$this->assertEquals([DeclarationLib::TOTAL_PROFIT], array_keys($totals['gaps']['totals']));
		$this->assertEquals(30000, $this->value($totals, DeclarationLib::PROFIT), 'g suit le total saisi');

		$this->assertEquals([], $this->compute($this->result(32787, NULL, 8000))['gaps']['dep'], 'DEP de 8 000 sur un bénéfice avant DEP de 40 787');

		$dep = $this->compute($this->result(NULL, 1000, 8000, longGain: NULL));

		$this->assertEquals(['dep' => 8000, 'before' => 7000], $dep['gaps']['dep'], 'FT 1 000 après une DEP de 8 000 : 7 000 de bénéfice avant elle');

		// R109 corrigée (e1), BOI-BA-BASE-30-45-20 § 210 : la plus-value nette à long terme déduite en FR compte dans le bénéfice
		$longGain = $this->compute($this->result(NULL, 3000, 8000, longGain: 6000));

		$this->assertEquals([], $longGain['gaps']['dep'], 'FT 3 000 après une DEP de 8 000 et 6 000 de plus-value à long terme : 11 000 de bénéfice avant elle');

		$withoutLongGain = $this->compute($this->result(NULL, 3000, 8000, longGain: NULL));

		$this->assertEquals(['dep' => 8000, 'before' => 5000], $withoutLongGain['gaps']['dep'], 'sans la plus-value à long terme, 5 000 seulement');

		// § 230 : le bénéfice se prend avant les réintégrations de DEP, de déduction pour investissement et pour aléas
		$depReported = $this->compute($this->result(4000, NULL, 8000, longGain: NULL, depReported: 6000));

		$this->assertEquals(['dep' => 8000, 'before' => 6000], $depReported['gaps']['dep'], 'FS 4 000 après une DEP de 8 000 et 6 000 de réintégration en FP : 12 000 avant la DEP, 6 000 sans la réintégration');

		// § 240 et § 270 : l'exploitant individuel borne la DEP après l'abattement jeunes agriculteurs, pas la société (§ 350)
		$individual = $this->compute($this->result(2000, NULL, 8000, longGain: NULL), [
			DeclarationLib::YOUNG_FARMER => $this->entry(7500),
		]);

		$this->assertEquals(['dep' => 8000, 'before' => 2500], $individual['gaps']['dep'], 'entreprise individuelle : 10 000 avant DEP, 7 500 d\'abattement, 2 500 de plafond');

		$company = $this->compute($this->result(2000, NULL, 8000, longGain: NULL), allowances: 7500);

		$this->assertEquals([], $company['gaps']['dep'], 'EARL : 10 000 avant DEP, l\'abattement des associés ne compte pas');

	}

	/** Cadre G (R100, R109) : les soldes de 6234 et 6257, dus au-delà de leur seuil strict, et l'écart d'une saisie qui ramène sous le seuil. */
	public function testGeneralExpenses(): void {

		$under = $this->compute($this->result(32787, NULL), balances: ['62341' => 2999.6, '6257' => 6099.6]);

		$this->assertEquals([3000, 6100], [$this->value($under, DeclarationLib::GIFTS), $this->value($under, DeclarationLib::RECEPTIONS)], 'le solde débiteur, arrondi à l\'euro, sous-comptes compris');
		$this->assertFalse($under['isGeneralExpensesDue'], 'CL-115 : 3 000 et 6 100 tout juste restent sous les seuils');
		$this->assertEquals([], DeclarationLib::getGeneralExpensesGaps($under));
		$this->assertEquals([DeclarationLib::GIFTS => 3000, DeclarationLib::RECEPTIONS => 6100], $under['generalExpensesThresholds'], 'Y11 : les seuils du millésime 2026, celui d\'un exercice clos en 2025');

		$thresholds = DeclarationLib::GENERAL_EXPENSES_THRESHOLDS[2026];

		$this->assertEquals([$thresholds, $thresholds], [DeclarationLib::getGeneralExpensesThresholds(2024), DeclarationLib::getGeneralExpensesThresholds(2031)], 'Y11 : avant le premier millésime ses seuils, après le dernier les siens');

		$versions = [2026 => ['first'], 2028 => ['second']];

		$this->assertEquals(
			[['first'], ['first'], ['first'], ['second'], ['second']],
			array_map(fn($year) => DeclarationLib::getGeneralExpensesThresholds($year, $versions), [2024, 2026, 2027, 2028, 2031]),
			'Y11 : entre deux millésimes, celui qui précède ; au millésime, le sien'
		);

		$none = $this->compute($this->result(32787, NULL), balances: ['6234' => -50]);

		$this->assertEquals([NULL, NULL], [$this->value($none, DeclarationLib::GIFTS), $this->value($none, DeclarationLib::RECEPTIONS)], 'rien sans charge, ni sur un solde créditeur');

		$over = $this->compute($this->result(32787, NULL), balances: ['6234' => 3000.6]);

		$this->assertTrue($over['isGeneralExpensesDue'], '3 001 de cadeaux rendent le cadre dû');

		$rounded = $this->compute($this->result(32787, NULL), balances: ['6234' => 3000.4]);

		$this->assertEquals(3000, $this->value($rounded, DeclarationLib::GIFTS), 'la case reste arrondie à l\'euro');
		$this->assertTrue($rounded['isGeneralExpensesDue'], 'audit du 14/10 : 3 000,40 de cadeaux dépassent le seuil de 3 000, que l\'arrondi de la case ramène dessus');
		$this->assertEquals([], DeclarationLib::getGeneralExpensesGaps($rounded), 'sans saisie, aucun écart');

		$entered = $this->compute($this->result(32787, NULL), [
			DeclarationLib::GIFTS => $this->entry(2500, 3001),
		], balances: ['6234' => 3000.6]);

		$this->assertEquals(2500, $this->value($entered, DeclarationLib::GIFTS), 'la saisie prime sur le calcul');
		$this->assertTrue($entered['isGeneralExpensesDue'], 'le cadre reste dû, le calcul dépassant le seuil');
		$this->assertEquals([DeclarationLib::GIFTS => ['value' => 2500, 'computed' => 3001, 'threshold' => 3000]], DeclarationLib::getGeneralExpensesGaps($entered), 'R109 : une saisie qui ramène sous le seuil un calcul qui le dépasse est signalée');

		$raised = $this->compute($this->result(32787, NULL), [
			DeclarationLib::RECEPTIONS => $this->entry(7000),
		], balances: []);

		$this->assertTrue($raised['isGeneralExpensesDue'], 'une saisie au-delà du seuil rend le cadre dû sans calcul');
		$this->assertEquals([], DeclarationLib::getGeneralExpensesGaps($raised), 'et ne lève aucun écart');

	}

	/** Cadre G : les voyages et missions de 6251 et 6256 n'entrent pas dans la case des réceptions, mais ce qui en relève y est à reporter dès que le total passe le seuil. */
	public function testTravelExpenses(): void {

		$travels = $this->compute($this->result(32787, NULL), balances: ['6257' => 4000, '62561' => 2500]);

		$this->assertEquals(4000, $this->value($travels, DeclarationLib::RECEPTIONS), 'la case ne compte que 6257');
		$this->assertEquals(['travels' => 2500, 'receptions' => 4000, 'threshold' => 6100], DeclarationLib::getTravelExpensesGap($travels), '4 000 de réceptions et 2 500 de missions dépassent ensemble 6 100');
		$this->assertTrue($travels['isGeneralExpensesDue'], 'et le cadre ouvre ses cases, où se reporte la part des réceptions');

		$reported = $this->compute($this->result(32787, NULL), [
			DeclarationLib::RECEPTIONS => $this->entry(4800, 4000),
		], balances: ['6257' => 4000, '62561' => 2500]);

		$this->assertEquals([], DeclarationLib::getTravelExpensesGap($reported), 'la saisie de la case tranche, l\'alerte se tait');
		$this->assertFalse($reported['isGeneralExpensesDue'], 'et une saisie sous le seuil laisse le cadre néant');
		$this->assertTrue($reported['isGeneralExpensesEntered'], 'mais le cadre garde la saisie à défaire');
		$this->assertFalse($travels['isGeneralExpensesEntered'], 'sans saisie, rien à défaire');

		$under = $this->compute($this->result(32787, NULL), balances: ['6257' => 3000, '6251' => 3100]);

		$this->assertEquals([], DeclarationLib::getTravelExpensesGap($under), '6 100 tout juste reste sous le seuil');

		$credit = $this->compute($this->result(32787, NULL), balances: ['6257' => 7000, '6251' => -200]);

		$this->assertEquals([], DeclarationLib::getTravelExpensesGap($credit), 'rien sans voyage ni mission à la charge');

		$cents = $this->compute($this->result(32787, NULL), balances: ['6257' => 6100, '6256' => 0.4]);

		$this->assertEquals(['travels' => 0, 'receptions' => 6100, 'threshold' => 6100], DeclarationLib::getTravelExpensesGap($cents), 'le seuil se lit sur les soldes, avant l\'arrondi');

	}

	/** Une case à cocher saisie vaut 0 ou 1, et un montant ou un oui / non ne changent pas de sorte. */
	public function testKinds(): void {

		$declaration = $this->compute($this->result(32787, NULL), [
			DeclarationLib::ECF => $this->entry(1),
			DeclarationLib::COMPUTERIZED => $this->entry(0, 1),
		]);

		$this->assertEquals(1, $this->value($declaration, DeclarationLib::ECF));
		$this->assertEquals([0, 1, TRUE], [$this->value($declaration, DeclarationLib::COMPUTERIZED), $declaration['cases'][DeclarationLib::COMPUTERIZED]['computed'], $declaration['cases'][DeclarationLib::COMPUTERIZED]['isManual']]);

		$this->assertTrue(DeclarationLib::isText(DeclarationLib::START), 'une date s\'enregistre en texte');
		$this->assertTrue(DeclarationLib::isBoolean(DeclarationLib::COMPUTERIZED));
		$this->assertFalse(DeclarationLib::isEditable(DeclarationLib::DEP), 'l se saisit en FR, pas en page 1 (W1)');
		$this->assertFalse(in_array(DeclarationLib::RESULT_PROFIT, EntryLib::getCases(), TRUE), 'la ligne 1 ne se saisit pas (R82)');
		$this->assertTrue(in_array(DeclarationLib::TOTAL_LOSS, EntryLib::getCases(), TRUE), 'un total se saisit manuellement (R86)');

	}

	/** e5 : douze coordonnées texte au cadre C, trois intervenants de quatre cases, saisies une à une. */
	public function testContacts(): void {

		$declaration = $this->compute($this->result(32787, NULL), [DeclarationLib::ACCOUNTANT_PHONE => $this->text('04 65 71 00 00')]);

		$this->assertEquals(12, count(DeclarationLib::CONTACTS), 'trois intervenants de quatre cases');
		$this->assertEquals([], array_filter(DeclarationLib::CONTACTS, fn($code) => $declaration['cases'][$code]['nature'] !== ResultLib::ENTRY or DeclarationLib::CASES[$code][1] !== DeclarationLib::TEXT), 'toutes des cases texte saisies');
		$this->assertEquals(['04 65 71 00 00', FALSE], [$this->value($declaration, DeclarationLib::ACCOUNTANT_PHONE), $declaration['cases'][DeclarationLib::ACCOUNTANT_PHONE]['isToFill']], 'une coordonnée saisie se lit');
		$this->assertEquals([], array_diff(DeclarationLib::CONTACTS, DeclarationLib::COPIED_CASES), 'toutes reprises d\'un exercice à l\'autre');
		$this->assertEquals(['D-provider', 'D-adviser'], [DeclarationLib::PROVIDER, DeclarationLib::ADVISER], 'les deux cases d\'avant e5 gardent leur code, et leurs saisies');

	}

	/**
	 * Y18 : le motif d'une cessation ne vaut que sous la case cochée, la date que sous un motif ; masqués, ils
	 * restent vides et sans marque, même saisis. Une date manquante sous un motif se marque à renseigner.
	 */
	public function testCessation(): void {

		$codes = [DeclarationLib::PERIOD, DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE];
		$read = fn(array $declaration) => array_map(fn($code) => [$this->value($declaration, $code), $declaration['cases'][$code]['isToFill']], $codes);

		$declaration = $this->compute($this->result(32787, NULL));
		$this->assertEquals([[NULL, FALSE], [NULL, FALSE], [NULL, FALSE]], $read($declaration), 'décochée par défaut, sans marque');

		$declaration = $this->compute($this->result(32787, NULL), [DeclarationLib::PERIOD => $this->entry(1)]);
		$this->assertEquals([[1, FALSE], [NULL, FALSE], [NULL, FALSE]], $read($declaration), 'une création : cochée, le motif vide et sans marque, la date masquée');
		$this->assertEquals([DeclarationLib::CESSATION_DATE], $declaration['hidden'], 'le motif se montre, la date non');

		$declaration = $this->compute($this->result(32787, NULL), [DeclarationLib::PERIOD => $this->entry(1), DeclarationLib::CESSATION => $this->entry(DeclarationLib::CESSATION_DEATH)]);
		$this->assertEquals([[1, FALSE], [DeclarationLib::CESSATION_DEATH, FALSE], [NULL, TRUE]], $read($declaration), 'un motif sans date : la date se montre, à renseigner');

		$dated = [DeclarationLib::PERIOD => $this->entry(1), DeclarationLib::CESSATION_DATE => $this->text('2025-06-30')];

		$declaration = $this->compute($this->result(32787, NULL), $dated);
		$this->assertEquals([[1, FALSE], [NULL, TRUE], [NULL, FALSE]], $read($declaration), 'une date restée en base sans motif : le motif est à renseigner, la date reste masquée');

		$declaration = $this->compute($this->result(32787, NULL), [DeclarationLib::CESSATION_DATE => $this->text('2025-06-30')]);
		$this->assertEquals([[NULL, FALSE], [NULL, FALSE], [NULL, FALSE]], $read($declaration), 'décochée, la date restée en base ne réclame rien');

		$full = [DeclarationLib::PERIOD => $this->entry(1), DeclarationLib::CESSATION => $this->entry(DeclarationLib::CESSATION_ACTIVITY), DeclarationLib::CESSATION_DATE => $this->text('2025-06-30')];

		$declaration = $this->compute($this->result(32787, NULL), $full);
		$this->assertEquals([[1, FALSE], [DeclarationLib::CESSATION_ACTIVITY, FALSE], ['2025-06-30', FALSE]], $read($declaration), 'une cessation complète se lit');

		unset($full[DeclarationLib::PERIOD]);

		$declaration = $this->compute($this->result(32787, NULL), $full);
		$this->assertEquals([[NULL, FALSE], [NULL, FALSE], [NULL, FALSE]], $read($declaration), 'décochée, le motif et la date saisis ne valent plus rien');
		$this->assertEquals([DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE], $declaration['hidden'], 'et ne se montrent pas');

		$this->assertEquals($codes, DeclarationLib::getDependents(DeclarationLib::PERIOD), 'cocher la case renvoie le motif et la date');
		$this->assertEquals([DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE], DeclarationLib::getDependents(DeclarationLib::CESSATION), 'choisir un motif renvoie la date');

	}

	/**
	 * Y18, formes : dans le PDF seulement, un exercice de création ou de cessation imprime ses deux dates en
	 * « Période du … au … » ; l'écran garde « Exercice ouvert le » et « Clos le », et un exercice ordinaire aussi.
	 */
	public function testPeriodInPdf(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'eDepositShown' => new Deposit()]);

		$panel = function(array $entries, bool $isPdf) use($eStructure, $eFinancialYear): string {

			$declaration = $this->compute($this->result(32787, NULL), $entries);
			$declaration['isCompany'] = FALSE;

			return strip_tags(new DeclarationUi()->getPanel($eStructure, $eFinancialYear, $declaration, FALSE, $isPdf));

		};

		$period = 'Périodedu 01/01/2025 au 31/12/2025';
		$dates = 'Exercice ouvert le01/01/2025';
		$read = fn(string $text) => [str_contains($text, $period), str_contains($text, $dates)];

		$this->assertEquals([TRUE, FALSE], $read($panel([DeclarationLib::PERIOD => $this->entry(1)], TRUE)), 'le PDF d\'un exercice coché imprime la période');
		$this->assertDiffer($panel([DeclarationLib::PERIOD => $this->entry(1)], TRUE), $panel([DeclarationLib::PERIOD => $this->entry(1)], FALSE), 'l\'écran ne se rend pas comme le PDF');
		$this->assertEquals([FALSE, TRUE], $read($panel([], TRUE)), 'le PDF d\'un exercice ordinaire aussi');

	}

	/**
	 * Y18, formes : sous Oui, le motif vide d'une création s'ouvre en saisie et reste vide au PDF comme en
	 * lecture seule ; il n'est à renseigner que sous une date de cessation restée en base.
	 */
	public function testCessationInPanel(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'eDepositShown' => new Deposit()]);

		$panel = function(array $entries, bool $isWritable, bool $isPdf) use($eStructure, $eFinancialYear): string {

			$declaration = $this->compute($this->result(32787, NULL), $entries);
			$declaration['isCompany'] = FALSE;

			return strip_tags(new DeclarationUi()->getPanel($eStructure, $eFinancialYear, $declaration, $isWritable, $isPdf));

		};

		$read = fn(string $text) => [str_contains($text, 'CessationAucune'), str_contains($text, 'Cessationà renseigner')];
		$creation = [DeclarationLib::PERIOD => $this->entry(1)];

		$this->assertEquals(FALSE, $this->compute($this->result(32787, NULL), $creation)['cases'][DeclarationLib::CESSATION]['isToFill'], 'une création n\'a pas de motif à renseigner');
		$this->assertEquals(TRUE, $this->compute($this->result(32787, NULL), $creation + [DeclarationLib::CESSATION_DATE => $this->text('2025-06-30')])['cases'][DeclarationLib::CESSATION]['isToFill'], 'une date sans motif : à renseigner');
		$this->assertDiffer($panel($creation, FALSE, FALSE), $panel($creation, TRUE, FALSE), 'une création, en saisie, ouvre le motif');
		$this->assertEquals([FALSE, FALSE], $read($panel($creation, FALSE, TRUE)), 'au PDF, le motif d\'une création reste vide');
		$this->assertEquals([FALSE, FALSE], $read($panel($creation, FALSE, FALSE)), 'en lecture seule aussi');

	}

	/** R114 : vides, seules l'activité et la question du cadre I restent marquées ; une case à cocher dit non. */
	public function testToFill(): void {

		$declaration = $this->compute($this->result(32787, NULL));
		$marked = array_keys(array_filter($declaration['cases'], fn($case) => $case['isToFill']));

		$this->assertEquals([DeclarationLib::ACTIVITY, DeclarationLib::FOREIGN_ACCOUNTS], $marked, 'les revenus exonérés, l\'abattement jeunes agriculteurs et le conseil ne le sont plus');

		$declaration = $this->compute($this->result(32787, NULL), [DeclarationLib::ACTIVITY => $this->text('Maraîchage')]);

		$this->assertEquals(FALSE, $declaration['cases'][DeclarationLib::ACTIVITY]['isToFill'], 'remplie, elle perd sa marque');

	}

	/** Les quatre régimes : la page 1 ne lit que la section B et les cessions, elle donne partout la même chose. */
	public function testRegimes(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$declaration = $this->compute($this->result(32787, NULL, 8000));

			$this->assertEquals(32787, $this->value($declaration, DeclarationLib::PROFIT), $label);
			$this->assertEquals(39614, $this->value($declaration, DeclarationLib::SHORT_GAIN), $label.', m = 38 000 + 1 614');

		});

	}

}
?>
