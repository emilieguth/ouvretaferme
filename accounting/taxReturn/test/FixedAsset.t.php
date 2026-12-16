<?php
namespace taxReturn;

/**
 * Le 2139-Bis de la liasse fiscale (FixedAssetLib), depuis des soldes et des cessions
 * posés à la main : aucune requête.
 *
 * Le cadre D reprend les comptes d'une structure en 2025 relevés pour la planche de l'incrément 2 : la
 * colonne 8 y vaut 61 588,65 €, comme le 6811. Le cadre E reprend les deux cessions de la planche,
 * le tracteur du parcours nominal et la Peugeot Expert d'une autre structure.
 *
 * Lancement : dev/test package=taxReturn file=FixedAsset
 */
class FixedAssetTest extends \Test {

	/**
	 * Les comptes de la structure de l'en-tête en 2025 : le solde de fin de chaque compte d'immobilisation, et pour
	 * chaque compte d'amortissement son solde de fin et ses dotations de l'exercice.
	 */
	private function getBalancesAndMovements(): array {

		$assets = [
			'20500000' => 2509.40,
			'21100000' => 673.06,
			'21210000' => 1729.31,
			'21310000' => 808556.25,
			'21350000' => 58134.86,
			'21510000' => 54221.61,
			'21510100' => 7470.00,
			'21510200' => 34387.23,
			'21540000' => 414955.96,
			'21540080' => 70701.47,
			'21820000' => 44005.00,
			'21830000' => 12759.83,
			'24110000' => 11200.00,
			'24600000' => 2855.15,
		];

		$amortizations = [
			'28050000' => [2509.40, 0.0],
			'28121000' => [1729.31, 0.0],
			'28131000' => [604589.96, 28687.89],
			'28135000' => [48067.50, 542.71],
			'28151000' => [23599.97, 4353.92],
			'28151010' => [7470.00, 0.0],
			'28151020' => [34387.23, 0.0],
			'28154000' => [291475.88, 25464.60],
			'28154080' => [70701.47, 0.0],
			'28182000' => [17570.84, 2449.73],
			'28183000' => [12759.83, 0.0],
			'28460000' => [1987.08, 89.80],
		];

		$balances = $assets;
		$movements = [];

		foreach($assets as $accountLabel => $balance) {
			$movements[$accountLabel] = ['opening' => $balance, 'debit' => 0.0, 'credit' => 0.0];
		}

		foreach($amortizations as $accountLabel => [$end, $dotation]) {
			$balances[$accountLabel] = -$end;
			$movements[$accountLabel] = ['opening' => -($end - $dotation), 'debit' => 0.0, 'credit' => $dotation];
		}

		// Un compte d'immobilisation soldé dans l'exercice garde sa ligne (I6)
		$movements['21540090'] = ['opening' => 1000.0, 'debit' => 0.0, 'credit' => 1000.0];

		return [$balances, $movements];

	}

	/**
	 * Un compte d'amortissement trouve son bien aux zéros de fin près (28154000 → 21540000), puis par
	 * les chiffres hors zéros (28154080 → 21540080, où la règle du plan donnerait 28154008), puis par
	 * le compte le plus long dont il est le prolongement.
	 */
	public function testAmortizedAccount(): void {

		$assets = ['21540000', '21540080', '21510000', '21510100', '21510200', '20500000', '24600000', '21800000'];

		$this->assertEquals('21540000', FixedAssetLib::getAmortizedAccount('28154000', $assets));
		$this->assertEquals('21540080', FixedAssetLib::getAmortizedAccount('28154080', $assets), 'le plan de la structure ne suit pas la règle de Ouvretaferme');
		$this->assertEquals('21540080', FixedAssetLib::getAmortizedAccount('28154008', $assets), 'la règle de Ouvretaferme');
		$this->assertEquals('21510100', FixedAssetLib::getAmortizedAccount('28151010', $assets));
		$this->assertEquals('20500000', FixedAssetLib::getAmortizedAccount('28050000', $assets));
		$this->assertEquals('24600000', FixedAssetLib::getAmortizedAccount('28460000', $assets));
		$this->assertEquals('21800000', FixedAssetLib::getAmortizedAccount('28182000', $assets), 'le compte le plus long dont il est le prolongement');
		$this->assertEquals(NULL, FixedAssetLib::getAmortizedAccount('28130000', $assets), 'aucun bâtiment');

	}

	/**
	 * Le prix de la colonne 11 : l'indemnité d'un sinistre vaut prix de cession (BOI-BIC-PVMV-10-10-20
	 * § 570 et § 600), un sinistre sans indemnité et une mise au rebut sortent pour zéro, une vente sans
	 * prix reste à renseigner.
	 */
	public function testDisposalsWithoutAsset(): void {

		$disposals = FixedAssetLib::getDisposalsWithoutAsset([
			['id' => 1, 'accountLabel' => '75700000', 'description' => 'Vente du semoir', 'date' => '2025-04-01', 'amount' => 3000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 2, 'accountLabel' => '65700000', 'description' => 'Valeur nette du semoir', 'date' => '2025-04-01', 'amount' => 1200.0, 'type' => \journal\Operation::DEBIT],
			['id' => 3, 'accountLabel' => '65700000', 'description' => 'Rebut de la serre', 'date' => '2025-06-10', 'amount' => 800.0, 'type' => \journal\Operation::DEBIT],
			['id' => 4, 'accountLabel' => '75700000', 'description' => 'Annulation', 'date' => '2025-07-01', 'amount' => 50.0, 'type' => \journal\Operation::DEBIT],
			['id' => 5, 'accountLabel' => '67500000', 'description' => 'Rebut du hangar', 'date' => '2024-11-02', 'amount' => 400.0, 'type' => \journal\Operation::DEBIT],
		]);

		$this->assertEquals([1, 3, 5], array_column($disposals, 'operation'), 'le débit 657 du jour d\'une vente sans fiche et le débit d\'un compte de produit ne font pas de ligne');

		$this->assertEquals(3000.0, $disposals[0]['price']);
		$this->assertEquals(NULL, $disposals[0]['netValue']);

		$this->assertEquals(0.0, $disposals[1]['price'], 'une mise au rebut est une cession à prix nul (BOI-BIC-PVMV-10-10-20 § 550)');
		$this->assertEquals(800.0, $disposals[1]['netValue']);
		$this->assertFalse($disposals[1]['isClassified']);

		$this->assertEquals(400.0, $disposals[2]['netValue'], 'le compte 675 des exercices d\'avant 2025 compte aussi');

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], $disposals, 0.0);
		$this->assertEquals(['count' => 3, 'amount' => 3000.0, 'accounts' => ['657', '675', '757']], $gaps['disposals']);

	}

	/** I11 : un 7671 prend le 6671 du même jour, et la date d'acquisition saisie classe la cession des titres. */
	public function testTitleDisposals(): void {

		$operations = [
			['id' => 1, 'accountLabel' => '76710000', 'description' => 'Cession des parts CUMA', 'date' => '2025-03-01', 'amount' => 5000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 2, 'accountLabel' => '66710000', 'description' => 'Valeur des parts CUMA', 'date' => '2025-03-01', 'amount' => 3000.0, 'type' => \journal\Operation::DEBIT],
			['id' => 3, 'accountLabel' => '76710000', 'description' => 'Cession sans valeur', 'date' => '2025-05-01', 'amount' => 1000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 4, 'accountLabel' => '76710000', 'description' => 'Cession A', 'date' => '2025-06-01', 'amount' => 700.0, 'type' => \journal\Operation::CREDIT],
			['id' => 5, 'accountLabel' => '76710000', 'description' => 'Cession B', 'date' => '2025-06-01', 'amount' => 900.0, 'type' => \journal\Operation::CREDIT],
			['id' => 6, 'accountLabel' => '66710000', 'description' => 'Valeur A et B', 'date' => '2025-06-01', 'amount' => 1200.0, 'type' => \journal\Operation::DEBIT],
			['id' => 7, 'accountLabel' => '66710000', 'description' => 'Parts liquidées', 'date' => '2025-08-01', 'amount' => 800.0, 'type' => \journal\Operation::DEBIT],
			['id' => 8, 'accountLabel' => '75700000', 'description' => 'Vente du semoir', 'date' => '2025-03-01', 'amount' => 3000.0, 'type' => \journal\Operation::CREDIT],
		];

		$onParent = FixedAssetLib::getTitleDisposals([
			['id' => 9, 'accountLabel' => '76700000', 'description' => 'Cession des parts', 'date' => '2025-09-01', 'amount' => 5000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 10, 'accountLabel' => '66710000', 'description' => 'Valeur des parts', 'date' => '2025-09-01', 'amount' => 3000.0, 'type' => \journal\Operation::DEBIT],
		], [10 => '2015-01-01']);

		$this->assertEquals([10], array_column($onParent, 'title'), 'le 767 ne fait pas de ligne');
		$this->assertEquals([FALSE, FixedAssetLib::TITLE_PRODUCT_UNREAD], [$onParent[0]['isClassified'], $onParent[0]['reason']], 'un 6671 le jour d\'un produit au 767 reste à classer plutôt que de passer pour une perte');

		$titles = FixedAssetLib::getTitleDisposals($operations, [1 => '2024-06-01', 7 => '2015-01-01']);

		$this->assertEquals([1, 3, 4, 5, 7], array_column($titles, 'title'), 'une ligne par 7671, et par 6671 sans 7671 ce jour-là ; le 757 n\'en est pas');

		[$cuma, $withoutValue, $first, $second, $liquidated] = $titles;

		$this->assertEquals([TRUE, 3000.0, 2000.0, FixedAssetLib::HELD_SHORT], [$cuma['isClassified'], $cuma['netValue'], $cuma['result'], $cuma['rule']], 'détenus moins de deux ans, à court terme');
		$this->assertEquals(2000, $cuma['cases'][FixedAssetLib::SHORT_GAIN]);
		$this->assertFalse($cuma['isAmortizable'], 'des titres ne s\'amortissent pas');

		$this->assertEquals([FALSE, FixedAssetLib::TITLE_NET_VALUE_MISSING], [$withoutValue['isClassified'], $withoutValue['reason']]);
		$this->assertEquals([FixedAssetLib::TITLE_AMBIGUOUS, FixedAssetLib::TITLE_AMBIGUOUS], [$first['reason'], $second['reason']], 'deux 7671 le même jour restent à classer');

		$this->assertEquals([TRUE, 0.0, FixedAssetLib::NOT_AMORTIZABLE], [$liquidated['isClassified'], $liquidated['price'], $liquidated['rule']], 'un 6671 seul est une sortie à prix nul');
		$this->assertEquals(800, $liquidated['cases'][FixedAssetLib::LONG_LOSS], 'détenus plus de deux ans, à long terme');

		$withoutEntry = FixedAssetLib::getTitleDisposals($operations, [])[0];
		$this->assertEquals([FALSE, FixedAssetLib::TITLE_ENTRY_MISSING, NULL], [$withoutEntry['isClassified'], $withoutEntry['reason'], $withoutEntry['entryDate']], 'sans date, à classer');

		$this->assertEquals(3, FixedAssetLib::countUnclassifiedWithoutAsset($titles), 'les titres à classer comptent avec les cessions sans fiche');

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], $titles, 0.0);
		$this->assertEquals([], $gaps['disposals'], 'des titres n\'ont pas de fiche à créer');

		$totals = FixedAssetLib::getDisposalTotals($titles);
		$this->assertEquals([2, 3, 2000, -800], [$totals['classified'], $totals['toClassify'], $totals['short'], $totals['long']]);

	}

	/** I11 : le détail d'une cession de titres demande la date d'acquisition à qui peut écrire, et pas quand une date ne classerait rien. */
	public function testTitleDetail(): void {

		$operations = [
			['id' => 1, 'accountLabel' => '76710000', 'description' => 'Cession des parts CUMA', 'date' => '2025-03-01', 'amount' => 5000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 2, 'accountLabel' => '66710000', 'description' => 'Valeur des parts CUMA', 'date' => '2025-03-01', 'amount' => 3000.0, 'type' => \journal\Operation::DEBIT],
		];

		$eStructure = new \structure\Structure(['id' => 1]);
		$eFinancialYear = new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'eDepositShown' => new Deposit()]);

		$render = fn(array $titleEntries, bool $isWritable) => new FixedAssetUi()->getDetailDisposal($eStructure, $eFinancialYear, FixedAssetLib::getTitleDisposals($operations, $titleEntries)[0], $isWritable, FALSE)->body;

		$this->assertEquals(FixedAssetLib::TITLE_ENTRY_MISSING, FixedAssetLib::getTitleDisposals($operations, [])[0]['reason'], 'sans date, la ligne reste à classer');
		$this->assertTrue(str_contains($render([], TRUE), ':doUpdateTitleEntry'), 'sans date, le champ se montre à qui peut écrire');

		$this->assertFalse(str_contains($render([], FALSE), s("Date d'acquisition")), 'en lecture seule et sans date, le rang ne s\'affiche pas');

		$classified = FixedAssetLib::getTitleDisposals($operations, [1 => '2024-06-01'])[0];
		$this->assertEquals(['2024-06-01', TRUE, FALSE, FixedAssetLib::HELD_SHORT], [$classified['entryDate'], $classified['isClassified'], $classified['isAmortizable'], $classified['rule']], 'la date saisie classe la cession, à court terme');
		$this->assertDiffer('', $render([1 => '2024-06-01'], FALSE), 'et le détail se rend');

		$onParent = FixedAssetLib::getTitleDisposals([
			['id' => 3, 'accountLabel' => '76700000', 'description' => 'Cession des parts', 'date' => '2025-09-01', 'amount' => 5000.0, 'type' => \journal\Operation::CREDIT],
			['id' => 4, 'accountLabel' => '66710000', 'description' => 'Valeur des parts', 'date' => '2025-09-01', 'amount' => 3000.0, 'type' => \journal\Operation::DEBIT],
		], [])[0];

		$unread = new FixedAssetUi()->getDetailDisposal($eStructure, $eFinancialYear, $onParent, TRUE, FALSE)->body;
		$this->assertEquals(FixedAssetLib::TITLE_PRODUCT_UNREAD, $onParent['reason'], 'le prix est au compte 767');
		$this->assertFalse(str_contains($unread, ':doUpdateTitleEntry'), 'et ne demande pas de date qui ne classerait rien');
		$this->assertDiffer($render([], TRUE), $unread, 'le détail suit la raison qui laisse la ligne à classer');

	}

	public function testPrice(): void {

		$price = fn(string $disposalReason, ?float $amountSold) => FixedAssetLib::getPrice(new \asset\Asset([
			'disposalReason' => $disposalReason,
			'status' => \asset\AssetLib::getStatusFromDisposalReason($disposalReason),
			'amountSold' => $amountSold,
		]));

		$this->assertEquals(12000.0, $price(\asset\Asset::LOSS, 12000.0), 'l\'indemnité est le prix de cession');
		$this->assertEquals(0.0, $price(\asset\Asset::LOSS, NULL), 'sans indemnité, le bien sort pour zéro');
		$this->assertEquals(0.0, $price(\asset\Asset::SCRAPPING, NULL), 'une mise au rebut sort pour zéro');
		$this->assertEquals(NULL, $price(\asset\Asset::SALE, NULL), 'une vente sans prix reste à renseigner');

		$disposal = FixedAssetLib::classify([
			'accountLabel' => '21540000',
			'date' => '2026-06-30',
			'price' => 12000.0,
			'gross' => 20000.0,
			'economic' => 12000.0,
			'excess' => 0.0,
			'deferred' => 0.0,
			'reputed' => 0.0,
			'fiscalBefore' => 0.0,
			'reputedFrom' => NULL,
			'isReputedDurationMissing' => FALSE,
			'fiscalMode' => \asset\Asset::LINEAR,
			'entryDate' => '2022-01-01',
		]);

		$this->assertEquals(
			[FixedAssetLib::SHORT_GAIN => 4000, FixedAssetLib::LONG_GAIN => 0],
			array_intersect_key($disposal['cases'], [FixedAssetLib::SHORT_GAIN => 0, FixedAssetLib::LONG_GAIN => 0]),
			'valeur nette 8 000, indemnité 12 000 : plus-value de 4 000 à court terme'
		);

	}

	/**
	 * e12 : 2818 amortit la classe 218, que ventilent 2181 et 2182, qui forment alors une seule ligne. Un
	 * 281 nu ne ventile rien et fait sa ligne sans valeur brute (Y3). Un 2818 face au seul 2181 rejoint sa
	 * ligne.
	 */
	public function testClassAmortizationAccount(): void {

		$balances = ['21540000' => 20000.0, '21810000' => 10000.0, '21820000' => 30000.0, '28154000' => -5000.0, '28180000' => -12000.4, '28100000' => -300.0];
		$movements = [
			'21540000' => ['opening' => 20000.0, 'debit' => 0.0, 'credit' => 0.0],
			'21810000' => ['opening' => 10000.0, 'debit' => 0.0, 'credit' => 0.0],
			'21820000' => ['opening' => 30000.0, 'debit' => 0.0, 'credit' => 0.0],
			'28154000' => ['opening' => -4000.0, 'debit' => 0.0, 'credit' => 1000.0],
			'28180000' => ['opening' => -8000.0, 'debit' => 0.0, 'credit' => 4000.4],
			'28100000' => ['opening' => -300.0, 'debit' => 0.0, 'credit' => 0.0],
			'28130000' => ['opening' => 0.0, 'debit' => 800.0, 'credit' => 800.0],
		];

		$fixedAssets = FixedAssetLib::computeFixedAssets($balances, $movements, TRUE);

		$this->assertEquals(['21540000', '218', '28100000'], array_map(strval(...), array_keys($fixedAssets['rows'])), 'la ligne de la classe remplace ses comptes, le compte nu vient à la suite, un compte sans bien n\'en fait pas');
		$this->assertEquals(['gross' => 40000, 'previous' => 8000, 'dotation' => 4000], $fixedAssets['rows']['218']['cases']);
		$this->assertEquals(['21810000', '21820000'], array_map(strval(...), array_keys($fixedAssets['rows']['218']['assets'])), 'la ligne garde ses comptes pour son détail');
		$this->assertEquals(['gross' => NULL, 'previous' => 300, 'dotation' => 0], $fixedAssets['rows']['28100000']['cases']);
		$this->assertEquals(['gross' => 60000, 'previous' => 12300, 'dotation' => 5000], $fixedAssets['cases']);
		$this->assertEquals(5000.4, $fixedAssets['dotations'], 'sa dotation entre dans le total que R36 compare au 6811');

		$single = FixedAssetLib::computeFixedAssets(
			['21810000' => 10000.0, '28180000' => -3000.0],
			['21810000' => ['opening' => 10000.0, 'debit' => 0.0, 'credit' => 0.0], '28180000' => ['opening' => -2000.0, 'debit' => 0.0, 'credit' => 1000.0]],
			TRUE
		);

		$this->assertEquals(['21810000'], array_map(strval(...), array_keys($single['rows'])), 'un seul compte ventilé garde son nom');
		$this->assertEquals(['gross' => 10000, 'previous' => 2000, 'dotation' => 1000], $single['rows']['21810000']['cases']);

		$nested = FixedAssetLib::computeFixedAssets(
			['21541000' => 1000.0, '21542000' => 2000.0, '21550000' => 4000.0, '28150000' => -700.0, '28154000' => -300.0, '28000000' => -50.0],
			[
				'21541000' => ['opening' => 1000.0, 'debit' => 0.0, 'credit' => 0.0],
				'21542000' => ['opening' => 2000.0, 'debit' => 0.0, 'credit' => 0.0],
				'21550000' => ['opening' => 4000.0, 'debit' => 0.0, 'credit' => 0.0],
				'28150000' => ['opening' => -500.0, 'debit' => 0.0, 'credit' => 200.0],
				'28154000' => ['opening' => -200.0, 'debit' => 0.0, 'credit' => 100.0],
				'28000000' => ['opening' => -50.0, 'debit' => 0.0, 'credit' => 0.0],
			],
			TRUE
		);

		$this->assertEquals(['215', '28000000'], array_map(strval(...), array_keys($nested['rows'])), 'la classe 2154 se fond dans la classe 215, qui couvre déjà ses comptes ; un 28 nu fait sa ligne');
		$this->assertEquals(['gross' => 7000, 'previous' => 700, 'dotation' => 300], $nested['rows']['215']['cases']);
		$this->assertEquals(['28150000', '28154000'], array_map(strval(...), array_keys($nested['rows']['215']['amortizations'])));
		$this->assertEquals(['gross' => NULL, 'previous' => 50, 'dotation' => 0], $nested['rows']['28000000']['cases']);

	}

	/**
	 * I6 : un tracteur sorti dans l'exercice garde sa ligne à solde nul, avec ses amortissements
	 * d'ouverture en colonne 7 et sa dotation complémentaire en colonne 8, la reprise de ses
	 * amortissements à la sortie restant hors du cadre D.
	 */
	public function testDisposedAccount(): void {

		$fixedAssets = FixedAssetLib::computeFixedAssets(
			['21540000' => 5000.0, '28154000' => -1000.0],
			[
				'21540000' => ['opening' => 15000.0, 'debit' => 0.0, 'credit' => 10000.0],
				'21540010' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0],
				'28154000' => ['opening' => -8000.0, 'debit' => 9000.0, 'credit' => 2000.0],
			],
			TRUE
		);

		$this->assertEquals(['21540000'], array_map(strval(...), array_keys($fixedAssets['rows'])), 'un compte sans solde ni mouvement ne fait pas de ligne');
		$this->assertEquals(['gross' => 5000, 'previous' => 8000, 'dotation' => 2000], $fixedAssets['rows']['21540000']['cases'], 'ouverture en 7, dotations en 8, biens sortis compris');
		$this->assertEquals(9000.0, $fixedAssets['rows']['21540000']['reversal'], 'la reprise à la sortie, hors du cadre D, explique que 7 + 8 dépasse le solde du 28');

		$sold = FixedAssetLib::computeFixedAssets(
			[],
			[
				'21540000' => ['opening' => 10000.0, 'debit' => 0.0, 'credit' => 10000.0],
				'28154000' => ['opening' => -8000.0, 'debit' => 9000.0, 'credit' => 1000.0],
			],
			FALSE
		);

		$this->assertEquals(['gross' => 0, 'previous' => 8000, 'dotation' => 1000], $sold['rows']['21540000']['cases'], 'un compte soldé par la cession garde sa ligne');

	}

	/** Le cadre D de la structure en 2025 (R33), comme la planche le montre. */
	public function testFixedAssets(): void {

		[$balances, $movements] = $this->getBalancesAndMovements();

		$fixedAssets = FixedAssetLib::computeFixedAssets($balances, $movements, TRUE);

		$this->assertEquals(5, $fixedAssets['column'], 'redevable de la TVA : colonne 5');
		$this->assertEquals(3, FixedAssetLib::computeFixedAssets($balances, $movements, FALSE)['column']);

		$this->assertEquals(15, count($fixedAssets['rows']), 'une ligne par compte qui porte un solde ou que l\'exercice a mouvementé');
		$this->assertEquals(['gross' => 0, 'previous' => NULL, 'dotation' => NULL], $fixedAssets['rows']['21540090']['cases'], 'I6 : un compte soldé dans l\'exercice garde sa ligne');

		$this->assertEquals(['gross' => 414956, 'previous' => 266011, 'dotation' => 25465], $fixedAssets['rows']['21540000']['cases'], 'le matériel');
		$this->assertEquals(['gross' => 70701, 'previous' => 70701, 'dotation' => 0], $fixedAssets['rows']['21540080']['cases'], 'amorti au 28154080');
		$this->assertEquals(['gross' => 673, 'previous' => NULL, 'dotation' => NULL], $fixedAssets['rows']['21100000']['cases'], 'un terrain sans amortissement laisse 7 et 8 vides');

		$this->assertEquals(61588.65, $fixedAssets['dotations'], 'la colonne 8 au centime égale le 6811');
		$this->assertEquals(61590, $fixedAssets['cases']['dotation'], 'le total additionne les cases arrondies (R50)');

	}

	/**
	 * R36 suit la règle de l'écart entre l'actif et le passif : les cases arrondies se comparent, et
	 * un écart qui disparaît au centime vient des arrondis.
	 */
	public function testDotationGap(): void {

		[$balances, $movements] = $this->getBalancesAndMovements();

		$fixedAssets = FixedAssetLib::computeFixedAssets($balances, $movements, TRUE);

		$gaps = FixedAssetLib::getGaps($fixedAssets, [], 61588.65);
		$this->assertEquals(['column' => 61590, 'charge' => 61589, 'difference' => 1, 'isRounding' => TRUE], $gaps['dotations'], 'la structure n\'a qu\'un écart d\'arrondi');

		$gaps = FixedAssetLib::getGaps($fixedAssets, [], 62588.65);
		$this->assertEquals(999, $gaps['dotations']['difference']);
		$this->assertFalse($gaps['dotations']['isRounding'], 'une dotation qui manque au cadre D');

		$fixedAssets['cases']['dotation'] = 61589;
		$this->assertEquals([], FixedAssetLib::getGaps($fixedAssets, [], 61588.65)['dotations'], 'aucun écart quand les cases s\'accordent');

	}

	private function getDisposal(array $values): array {

		return $values + [
			'type' => 'asset',
			'asset' => 1,
			'accountLabel' => '21540000',
			'description' => 'Tracteur 6120M',
			'disposalReason' => \asset\Asset::SALE,
			'excess' => 0.0,
			'deferred' => 0.0,
			'reputed' => 0.0,
			'fiscalBefore' => 0.0,
			'reputedFrom' => NULL,
			'isReputedDurationMissing' => FALSE,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 84,
			'isEntryFromMicro' => FALSE,
			'startDate' => NULL,
			'isStartedAtReal' => FALSE,
			'lossDate' => NULL,
			'isIndemnityDeposited' => FALSE,
			'isIndemnityAfter' => FALSE,
			'isLossChargeMissing' => FALSE,
			'lossReintegrated' => 0.0,
			'lossDeducted' => 0.0,
		];

	}

	/** Les quatre cas du BOFIP (R39). */
	public function testClassify(): void {

		// Le tracteur du parcours nominal : 60 000 €, 38 000 € amortis, vendu 64 000 € après six ans
		$tractor = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 64000.0,
			'gross' => 60000.0,
			'economic' => 38000.0,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		]));

		$this->assertTrue($tractor['isClassified']);
		$this->assertEquals(['years' => 6, 'months' => 3, 'days' => 15], $tractor['held'], 'la durée de détention que lit le détail');
		$this->assertEquals(FixedAssetLib::AMORTIZABLE_GAIN, $tractor['rule']);
		$this->assertEquals(22000.0, $tractor['netValue']);
		$this->assertEquals(42000.0, $tractor['result']);
		$this->assertEquals(['shortGain' => 38000, 'longGain' => 4000, 'shortLoss' => 0, 'longLoss' => 0], $tractor['cases'], 'court terme à hauteur des amortissements, long terme au-delà');

		// La Peugeot Expert de la seconde structure de l'en-tête : 3 600 €, 1 440 € amortis, mise au rebut avant deux ans
		$peugeot = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-12-31',
			'price' => 0.0,
			'gross' => 3600.0,
			'economic' => 1440.0,
			'entryDate' => '2024-01-01',
			'acquisitionDate' => '2024-01-01',
			'disposalReason' => \asset\Asset::SCRAPPING,
		]));

		$this->assertEquals(FixedAssetLib::HELD_SHORT, $peugeot['rule']);
		$this->assertFalse($peugeot['isHeldTwoYears'], 'le 31/12/2025 précède le 01/01/2026');
		$this->assertEquals(['shortGain' => 0, 'longGain' => 0, 'shortLoss' => 2160, 'longLoss' => 0], $peugeot['cases']);

		$loss = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 1000.0,
			'gross' => 60000.0,
			'economic' => 38000.0,
			'excess' => 2000.0,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		]));

		$this->assertEquals(FixedAssetLib::AMORTIZABLE_LOSS, $loss['rule']);
		$this->assertEquals(20000.0, $loss['netValue'], 'les dérogatoires non repris s\'ajoutent aux amortissements déduits');
		$this->assertEquals(19000, $loss['cases']['shortLoss'], 'à court terme quelle que soit la durée');

		$land = FixedAssetLib::classify($this->getDisposal([
			'accountLabel' => '21110000',
			'date' => '2025-06-30',
			'price' => 15000.0,
			'gross' => 10000.0,
			'economic' => 0.0,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'entryDate' => '2010-01-01',
			'acquisitionDate' => '2010-01-01',
		]));

		$this->assertEquals(FixedAssetLib::NOT_AMORTIZABLE, $land['rule']);
		$this->assertEquals(5000, $land['cases']['longGain']);

		// BOI-BIC-PVMV-20-10 § 180 : sans mode fiscal sur la fiche, les amortissements déduits rangent quand même la cession
		$amortized = [
			'date' => '2025-06-30',
			'gross' => 40000.0,
			'economic' => 24000.0,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		];

		$gain = FixedAssetLib::classify($this->getDisposal(['price' => 25000.0] + $amortized));

		$this->assertEquals([TRUE, FixedAssetLib::AMORTIZABLE_GAIN], [$gain['isAmortizable'], $gain['rule']], 'un bien amorti est amortissable');
		$this->assertEquals(['shortGain' => 9000, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $gain['cases'], '9 000 de plus-value, sous les 24 000 amortis');

		$gain = FixedAssetLib::classify($this->getDisposal(['price' => 45000.0] + $amortized));

		$this->assertEquals(['shortGain' => 24000, 'longGain' => 5000, 'shortLoss' => 0, 'longLoss' => 0], $gain['cases'], 'à court terme à hauteur des amortissements, à long terme au-delà');

		$loss = FixedAssetLib::classify($this->getDisposal(['price' => 10000.0] + $amortized));

		$this->assertEquals(FixedAssetLib::AMORTIZABLE_LOSS, $loss['rule']);
		$this->assertEquals(['shortGain' => 0, 'longGain' => 0, 'shortLoss' => 6000, 'longLoss' => 0], $loss['cases'], 'la moins-value d\'un bien amorti est à court terme');

	}

	/**
	 * Article 39 duodecies 2 b du CGI : les amortissements différés en contravention à l'article 39 B
	 * majorent la plus-value à court terme.
	 */
	public function testDeferred(): void {

		$amortized = [
			'date' => '2025-06-30',
			'gross' => 30000.0,
			'economic' => 12000.0,
			'deferred' => 3000.0,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		];

		$gain = FixedAssetLib::classify($this->getDisposal(['price' => 40000.0] + $amortized));

		$this->assertEquals(15000.0, $gain['netValue'], 'la valeur nette retire les amortissements différés');
		$this->assertEquals(25000.0, $gain['result']);
		$this->assertEquals(15000.0, $gain['amounts'][FixedAssetLib::SHORT_GAIN], 'à court terme à hauteur des déduits et des différés');
		$this->assertEquals(10000.0, $gain['amounts'][FixedAssetLib::LONG_GAIN]);

		$loss = FixedAssetLib::classify($this->getDisposal(['price' => 14000.0] + $amortized));

		$this->assertEquals(-1000.0, $loss['result'], 'la moins-value comptable de 4 000 est diminuée des différés');
		$this->assertEquals(1000.0, $loss['amounts'][FixedAssetLib::SHORT_LOSS]);

		$turned = FixedAssetLib::classify($this->getDisposal(['price' => 17000.0] + $amortized));

		$this->assertEquals(2000.0, $turned['amounts'][FixedAssetLib::SHORT_GAIN], 'une moins-value comptable plus petite que les différés devient une plus-value à court terme');

		$without = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 5000.0,
			'gross' => 8000.0,
			'economic' => 0.0,
			'deferred' => 2000.0,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		]));

		$this->assertTrue($without['isAmortizable'], 'un bien dont des amortissements ont été différés est amortissable');

	}

	/** Y16 : le compte décide si le bien est amortissable, avant la fiche. */
	public function testNature(): void {

		foreach([
			'20600000' => FALSE, '20700000' => FALSE, '21110000' => FALSE, '21250000' => FALSE, '21700000' => FALSE, '23100000' => FALSE, '26100000' => FALSE, '27100000' => FALSE,
			'20500000' => TRUE, '21210000' => TRUE, '21300000' => TRUE, '21540000' => TRUE, '24000000' => TRUE,
			'21200000' => NULL, '22000000' => NULL, '25000000' => NULL,
		] as $accountLabel => $nature) {
			$this->assertEquals($nature, FixedAssetLib::getNature((string)$accountLabel), 'nature du compte '.$accountLabel);
		}

		// Le tracteur « sans amortissement » cédé à perte après deux ans passe en court terme, avec l'alerte
		$tractor = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 10000.0,
			'gross' => 30000.0,
			'economic' => 0.0,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'entryDate' => '2021-03-15',
			'acquisitionDate' => '2021-03-15',
		]));

		$this->assertEquals([TRUE, FixedAssetLib::AMORTIZABLE_LOSS], [$tractor['isAmortizable'], $tractor['rule']], 'un 2154 est amortissable même sans mode sur sa fiche');
		$this->assertEquals(20000, $tractor['cases'][FixedAssetLib::SHORT_LOSS]);
		$this->assertTrue($tractor['isDeferredMissing'], 'une moins-value à court terme sans amortissement déduit appelle les différés');
		$this->assertFalse($tractor['isNaturePending']);

		$deferred = FixedAssetLib::classify($this->getDisposal(['deferred' => 5000.0, 'price' => 10000.0, 'gross' => 30000.0, 'economic' => 0.0, 'fiscalMode' => \asset\Asset::WITHOUT, 'fiscalDuration' => NULL, 'date' => '2025-06-30', 'entryDate' => '2021-03-15', 'acquisitionDate' => '2021-03-15']));
		$this->assertFalse($deferred['isDeferredMissing'], 'des différés saisis éteignent l\'alerte');

		$gain = FixedAssetLib::classify($this->getDisposal(['price' => 40000.0, 'gross' => 30000.0, 'economic' => 0.0, 'fiscalMode' => \asset\Asset::WITHOUT, 'fiscalDuration' => NULL, 'date' => '2025-06-30', 'entryDate' => '2021-03-15', 'acquisitionDate' => '2021-03-15']));
		$this->assertEquals(['shortGain' => 0, 'longGain' => 10000, 'shortLoss' => 0, 'longLoss' => 0], $gain['cases'], 'sans amortissement déduit, la plus-value d\'un bien amortissable est à long terme');
		$this->assertFalse($gain['isDeferredMissing']);

		// Un terrain amorti par erreur reste non amortissable
		$land = FixedAssetLib::classify($this->getDisposal(['accountLabel' => '21110000', 'price' => 15000.0, 'gross' => 10000.0, 'economic' => 1000.0, 'date' => '2025-06-30', 'entryDate' => '2010-01-01', 'acquisitionDate' => '2010-01-01']));
		$this->assertEquals([FALSE, FixedAssetLib::NOT_AMORTIZABLE], [$land['isAmortizable'], $land['rule']]);

		// Une amélioration du fonds amortie par erreur reste non amortissable, sans alerte (BOI-BA-BASE-20-10-20 § 400)
		$improvement = FixedAssetLib::classify($this->getDisposal(['accountLabel' => '21700000', 'price' => 5000.0, 'gross' => 8000.0, 'economic' => 1000.0, 'date' => '2025-06-30', 'entryDate' => '2019-03-15', 'acquisitionDate' => '2019-03-15']));
		$this->assertEquals([FALSE, FixedAssetLib::NOT_AMORTIZABLE, FALSE], [$improvement['isAmortizable'], $improvement['rule'], $improvement['isNaturePending']]);

		// Un 212 non subdivisé suit la fiche et porte l'alerte ; un 22 suit la fiche sans alerte
		$herd = FixedAssetLib::classify($this->getDisposal(['accountLabel' => '21200000', 'price' => 5000.0, 'gross' => 8000.0, 'economic' => 0.0, 'fiscalMode' => \asset\Asset::WITHOUT, 'fiscalDuration' => NULL, 'date' => '2025-06-30', 'entryDate' => '2019-03-15', 'acquisitionDate' => '2019-03-15']));
		$this->assertEquals([FALSE, FixedAssetLib::NOT_AMORTIZABLE, TRUE], [$herd['isAmortizable'], $herd['rule'], $herd['isNaturePending']]);

		$transfer = FixedAssetLib::classify($this->getDisposal(['accountLabel' => '22000000', 'price' => 5000.0, 'gross' => 8000.0, 'economic' => 0.0, 'fiscalMode' => \asset\Asset::WITHOUT, 'fiscalDuration' => NULL, 'date' => '2025-06-30', 'entryDate' => '2019-03-15', 'acquisitionDate' => '2019-03-15']));
		$this->assertFalse($transfer['isNaturePending']);

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], [$tractor, $herd, $improvement, $transfer, $deferred], 0.0);
		$this->assertEquals(['count' => 1, 'accounts' => ['21200000']], $gaps['disposalNature']);
		$this->assertEquals(['count' => 1, 'amount' => 20000], $gaps['disposalDeferred']);
		$this->assertEquals([], $gaps['disposalStartReal']);

		$startedAtReal = ['isStartedAtReal' => TRUE, 'startDate' => '2024-03-01'] + $tractor;

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], [$startedAtReal, $herd], 0.0);
		$this->assertEquals([['description' => 'Tracteur 6120M', 'acquisitionDate' => '2021-03-15', 'startDate' => '2024-03-01']], $gaps['disposalStartReal'], 'un bien mis en service au réel donne ses deux dates');

	}

	/** Chaque case s'arrondit, et un prix absent laisse la cession à classer (R50, CL-71). */
	public function testRoundingAndUnpriced(): void {

		$disposal = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 1000.50,
			'gross' => 1000.0,
			'economic' => 0.49,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		]));

		$this->assertEquals(0.99, $disposal['result']);
		$this->assertEquals(['shortGain' => 0, 'longGain' => 1, 'shortLoss' => 0, 'longLoss' => 0], $disposal['cases'], '0,49 à court terme vaut 0, 0,50 à long terme vaut 1');

		$unpriced = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => NULL,
			'gross' => 1000.0,
			'deferred' => 120.40,
			'economic' => 0.0,
			'entryDate' => '2019-03-15',
			'acquisitionDate' => '2019-03-15',
		]));

		$this->assertEquals(NULL, $unpriced['result']);
		$this->assertFalse($unpriced['isClassified']);

		$totals = FixedAssetLib::getDisposalTotals([
			$disposal,
			$unpriced,
			['type' => 'operation', 'operation' => 1, 'accountLabel' => '75720000', 'description' => 'Vente', 'date' => '2025-04-01', 'price' => 13000.0, 'isClassified' => FALSE],
		]);

		$this->assertEquals(14001, $totals['price'], 'le prix d\'une cession sans fiche compte dans la colonne 11 (U2)');
		$this->assertEquals(1, $totals['classified']);
		$this->assertEquals(2, $totals['toClassify']);
		$this->assertEquals(1, $totals['long']);
		$this->assertEquals(120, $totals['deferred'], 'le différé d\'une fiche à classer se réintègre aussi : il ne dépend pas du prix');
		$this->assertEquals([[$unpriced['description'], 120]], array_map(fn($deferred) => [$deferred['disposal']['description'], $deferred['amount']], $totals['deferredDisposals']), 'seule la fiche qui porte un différé est listée, avec son montant arrondi');

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], [$disposal, $unpriced, ['type' => 'operation', 'accountLabel' => '75720000', 'price' => 13000.0, 'isClassified' => FALSE]], 0.0);
		$this->assertEquals(['count' => 1, 'amount' => 13000.0, 'accounts' => ['757']], $gaps['disposals']);
		$this->assertEquals(1, $gaps['unpriced']);
		$this->assertEquals(0, $gaps['undated'], 'les deux fiches portent leur date d\'entrée');

		$undated = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 1500.0,
			'gross' => 1000.0,
			'economic' => 0.0,
			'entryDate' => NULL,
			'acquisitionDate' => NULL,
		]));

		$this->assertEquals([FALSE, NULL], [$undated['isClassified'], $undated['held']], 'sans date d\'entrée, la durée de détention ne se calcule pas');

		$gaps = FixedAssetLib::getGaps(['cases' => ['dotation' => 0], 'dotations' => 0.0], [$disposal, $unpriced, $undated], 0.0);
		$this->assertEquals([1, 1], [$gaps['unpriced'], $gaps['undated']], 'la cession sans date se compte à part de celles sans prix');

	}

	/**
	 * Le délai de deux ans court de la date d'acquisition (R40), y compris pour un bien acquis pendant
	 * un exercice au micro et porté au bilan d'ouverture du premier exercice au réel
	 * (BOI-BA-BASE-20-20-30-10 § 40), et un 29 février atteint ses deux ans le 28 (CL-74).
	 */
	public function testEntry(): void {

		$financialYears = [
			['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'isMicro' => FALSE],
			['startDate' => '2024-01-01', 'endDate' => '2024-12-31', 'isMicro' => FALSE],
			['startDate' => '2023-01-01', 'endDate' => '2023-12-31', 'isMicro' => TRUE],
		];

		$this->assertEquals(['entryDate' => '2023-05-10', 'isEntryFromMicro' => TRUE], FixedAssetLib::getEntry('2023-05-10', $financialYears), 'le passage au réel ne déplace pas le départ du délai');
		$this->assertEquals(['entryDate' => '2024-05-10', 'isEntryFromMicro' => FALSE], FixedAssetLib::getEntry('2024-05-10', $financialYears));
		$this->assertEquals(['entryDate' => '2020-05-10', 'isEntryFromMicro' => FALSE], FixedAssetLib::getEntry('2020-05-10', $financialYears), 'un exercice hors de Ouvretaferme garde la date d\'acquisition');

		// CL-75 : acquis au micro le 10/05/2023, vendu au réel le 30/06/2025, détenu plus de deux ans
		$fromMicro = FixedAssetLib::classify($this->getDisposal([
			'date' => '2025-06-30',
			'price' => 9000.0,
			'gross' => 10000.0,
			'economic' => 3000.0,
			'acquisitionDate' => '2023-05-10',
		] + FixedAssetLib::getEntry('2023-05-10', $financialYears)));

		$this->assertTrue($fromMicro['isHeldTwoYears'], 'compté du bilan d\'ouverture du 01/01/2024, le délai ne serait pas atteint');
		$this->assertEquals(['shortGain' => 2000, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $fromMicro['cases']);

		$this->assertEquals('2026-02-28', FixedAssetLib::getTwoYearsDate('2024-02-29'));
		$this->assertEquals('2027-03-15', FixedAssetLib::getTwoYearsDate('2025-03-15'));

		$this->assertEquals(['years' => 6, 'months' => 3, 'days' => 15], FixedAssetLib::getHeld('2019-03-15', '2025-06-30'));

	}

	/**
	 * Un tracteur de 60 000 €, entré le 15/03/2019 et sinistré le 30/06/2025, 38 000 € amortis à la sortie et sa valeur
	 * nette de 22 000 € passée en charge par l'écriture de sortie. La tenue n'entre pas dans le classement : les deux
	 * exercices lisent les mêmes amortissements, réputés ou non, et le réputé, qui lit les exercices en base, est
	 * éprouvé par asset/FiscalDisposal.
	 */
	private function classifyLoss(?float $indemnity, ?string $indemnityDate, string $year, float $deferred = 0.0, ?float $charge = 22000.0): array {

		$financialYears = [
			['startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'isMicro' => FALSE, 'isReputed' => FALSE],
			['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'isMicro' => FALSE, 'isReputed' => FALSE],
		];

		$eFinancialYear2025 = new \financialYear\FinancialYear(['id' => 2025, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']);
		$eFinancialYear2026 = new \financialYear\FinancialYear(['id' => 2026, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$eAsset = new \asset\Asset([
			'id' => 1,
			'accountLabel' => '21540000',
			'description' => 'Tracteur 6120M',
			'status' => \asset\Asset::SCRAPPED,
			'disposalReason' => \asset\Asset::LOSS,
			'endedDate' => '2025-06-30',
			'amountSold' => $indemnity,
			'indemnityDate' => $indemnityDate,
			'value' => 60000.0,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 120,
			'acquisitionDate' => '2019-03-15',
			'startDate' => '2019-03-15',
		]);

		$amortization = [
			'economic' => ['endFinancialYearValue' => 38000.0],
			'excess' => ['endFinancialYearValue' => 0.0],
			'reintegrated' => 0.0,
			'reintegratedOnDisposal' => 0.0,
		];

		return FixedAssetLib::classifyLoss($eAsset, $amortization, $financialYears, $deferred, ($year === '2025') ? $eFinancialYear2025 : $eFinancialYear2026, $eFinancialYear2025, FALSE, $charge);

	}

	/**
	 * BOI-BIC-PVMV-20-30-10 § 380 : un sinistre dont l'assureur accorde l'indemnité
	 * après l'exercice de la sortie se constate en entier dans l'exercice de l'accord. L'exercice de la sortie montre
	 * le bien sans montant et réintègre la valeur nette passée en charge, celui de l'accord la déduit.
	 */
	public function testLossIndemnityAfterExit(): void {

		$whole = $this->classifyLoss(64000.0, '2025-09-01', '2025');

		$this->assertEquals(64000.0, $whole['price'], 'accord dans l\'exercice de la sortie, l\'indemnité est le prix');
		$this->assertEquals(['shortGain' => 38000, 'longGain' => 4000, 'shortLoss' => 0, 'longLoss' => 0], $whole['cases'], 'comme une vente');
		$this->assertEquals([NULL, FALSE, 0.0, 0.0], [$whole['lossDate'], $whole['isIndemnityAfter'], $whole['lossReintegrated'], $whole['lossDeducted']], 'ni réintégration ni déduction');

		// Accord saisi en 2026 pendant que la liasse de 2025 n'est pas déposée : 2025 se recalcule sans rien porter
		$ended = $this->classifyLoss(64000.0, '2026-02-10', '2025', 1000.0);

		$this->assertEquals(['2025-06-30', 0.0, 0.0, TRUE, TRUE], [$ended['date'], $ended['price'], $ended['result'], $ended['isClassified'], $ended['isIndemnityAfter']], 'l\'accord tombe après l\'exercice de la sortie');
		$this->assertEquals(['shortGain' => 0, 'longGain' => 0, 'shortLoss' => 0, 'longLoss' => 0], $ended['cases'], 'aucun montant au cadre E');
		$this->assertEquals([$whole['isAmortizable'], NULL], [$ended['isAmortizable'], $ended['rule']], 'la nature reste celle de la fiche, et la règle attend le signe de la cession entière');
		$this->assertEquals([22000.0, 0.0, 0.0], [$ended['lossReintegrated'], $ended['lossDeducted'], $ended['deferred']], 'la charge se réintègre, le différé attend l\'accord');

		$indemnity = $this->classifyLoss(64000.0, '2026-02-10', '2026', 1000.0);

		$this->assertEquals(['2026-02-10', '2025-06-30', 64000.0, 22000.0], [$indemnity['date'], $indemnity['lossDate'], $indemnity['price'], $indemnity['netValue'] + $indemnity['deferred']], 'la ligne de 2026 porte la cession entière, valeur nette fiscale diminuée du différé');
		$this->assertEquals(['shortGain' => 39000, 'longGain' => 4000, 'shortLoss' => 0, 'longLoss' => 0], $indemnity['cases'], 'le différé n\'entre qu\'une fois, à l\'accord');
		$this->assertEquals(['years' => 6, 'months' => 3, 'days' => 15], $indemnity['held'], 'la détention s\'arrête à la sortie, pas à l\'accord');
		$this->assertEquals([0.0, 22000.0, 1000.0, FALSE], [$indemnity['lossReintegrated'], $indemnity['lossDeducted'], $indemnity['deferred'], $indemnity['isIndemnityDeposited']], 'la charge réintégrée en 2025 se déduit');

		$ended['type'] = 'asset';
		$indemnity['type'] = 'asset';

		$endedTotals = FixedAssetLib::getDisposalTotals([$ended]);
		$indemnityTotals = FixedAssetLib::getDisposalTotals([$indemnity]);

		$this->assertEquals([22000, 0, 0, 0, 0], [$endedTotals['lossReintegrated'], $endedTotals['lossDeducted'], $endedTotals['deferred'], $endedTotals['short'], $endedTotals['long']], 'en 2025, la seule réintégration');
		$this->assertEquals([0, 22000, 1000, 39000, 4000], [$indemnityTotals['lossReintegrated'], $indemnityTotals['lossDeducted'], $indemnityTotals['deferred'], $indemnityTotals['short'], $indemnityTotals['long']], 'en 2026, la cession entière et la déduction');
		$this->assertEquals([1, 1], [count($endedTotals['lossReintegratedDisposals']), count($indemnityTotals['lossDeductedDisposals'])], 'chaque ligne de détail nomme le sinistre');

		// Une indemnité sous la valeur nette : moins-value à court terme en 2026, et rien en 2025
		$endedLoss = $this->classifyLoss(10000.0, '2026-02-10', '2025');
		$indemnityLoss = $this->classifyLoss(10000.0, '2026-02-10', '2026');

		$this->assertEquals([0, 22000.0], [array_sum($endedLoss['cases']), $endedLoss['lossReintegrated']], 'en moins-value, 2025 ne porte que la réintégration');
		$this->assertEquals([12000, 22000.0], [$indemnityLoss['cases']['shortLoss'], $indemnityLoss['lossDeducted']], 'et 2026 la moins-value de la cession entière');

		// Sortie d'avant 2025 au 675 : la charge est celle que getLossCharges() lit, et elle seule
		$this->assertEquals([21500.0, 21500.0], [$this->classifyLoss(64000.0, '2026-02-10', '2025', 0.0, 21500.0)['lossReintegrated'], $this->classifyLoss(64000.0, '2026-02-10', '2026', 0.0, 21500.0)['lossDeducted']], 'la charge écrite fait foi, pas la valeur nette fiscale');

		// Une sortie sans écriture de charge ne se devine pas
		$missingEnded = $this->classifyLoss(64000.0, '2026-02-10', '2025', 0.0, NULL);
		$missingIndemnity = $this->classifyLoss(64000.0, '2026-02-10', '2026', 0.0, NULL);

		$this->assertEquals([TRUE, FALSE], [$missingEnded['isLossChargeMissing'], $missingEnded['isClassified']], 'sans charge, l\'exercice de la sortie reste à classer');
		$this->assertEquals([TRUE, FALSE], [$missingIndemnity['isLossChargeMissing'], $missingIndemnity['isClassified']], 'et celui de l\'accord aussi');
		$this->assertFalse($whole['isLossChargeMissing'], 'un accord dans l\'exercice de la sortie n\'a pas besoin de la charge');

		$noGaps = ['cases' => ['dotation' => 0], 'dotations' => 0.0];

		$this->assertEquals([], FixedAssetLib::getGaps($noGaps, [$ended, $indemnity], 0.0)['disposalIndemnityDeposited'], 'sans liasse de 2025 déposée avec une cession, rien à signaler');
		$this->assertEquals(
			[['description' => 'Tracteur 6120M', 'date' => '2026-02-10', 'lossDate' => '2025-06-30']],
			FixedAssetLib::getGaps($noGaps, [['isIndemnityDeposited' => TRUE] + $indemnity], 0.0)['disposalIndemnityDeposited'],
			'la liasse de 2025 déposée porte une cession'
		);

		$without = $this->classifyLoss(NULL, NULL, '2025');

		$this->assertEquals([0.0, 22000], [$without['price'], $without['cases']['shortLoss']], 'sans accord, la fiche sort pour zéro');

		$undated = $this->classifyLoss(64000.0, NULL, '2025');

		$this->assertEquals([64000.0, $whole['cases']], [$undated['price'], $undated['cases']], 'une indemnité sans date d\'accord se lit accordée à la sortie, comme à la clôture');

	}

}
