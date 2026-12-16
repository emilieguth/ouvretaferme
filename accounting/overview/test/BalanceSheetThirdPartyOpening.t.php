<?php
namespace overview;

/**
 * Le bilan rend-il chaque tiers d'un compte collectif une seule fois quand son à-nouveau mêle des
 * lignes à son nom et une ligne sans tiers ?
 *
 * Une ligne d'à-nouveau sans tiers fait ouvrir chaque tiers du compte sur son solde de clôture de
 * l'exercice qui précède (BalanceSheetLib::getThirdPartyBalances()). Les à-nouveaux à son nom font
 * partie de ce report : jusqu'au 2026-11-23, ils s'y ajoutaient, et un tiers que l'engagement ou une
 * reprise nommait à l'ouverture comptait deux fois, la part sans tiers absorbant l'écart. Le total
 * du compte restait juste, la répartition entre créances et dettes ne l'était pas (PCG art. 112-2).
 *
 * Quand les à-nouveaux d'un compte égalent son solde de clôture et ne nomment aucun tiers inconnu de
 * celle-ci, l'ouverture rend la clôture précédente tiers par tiers, part sans tiers comprise
 * (assertOpeningIsClosing()). Quand ils s'en écartent, l'écart reste sans tiers.
 *
 * Sur F5, report en 2026 (ou 2025) et ouverture en 2027, un compte par cas pour qu'aucun ne lise les
 * écritures d'un autre ni celles du décor. Le calcul ne lit pas la tenue de l'exercice, seulement la
 * forme de ses à-nouveaux : chaque cas dit la tenue dont il reproduit la forme. Le cas trésorerie puis
 * engagement est seul joué par de vraies ouvertures, sur des exercices 2095 à 2097 qu'il crée. Les
 * montants des deux comptes mêlés sont ceux du décor de financialYear/RepriseThirdParty.
 *
 * Lancement : dev/test package=overview file=BalanceSheetThirdPartyOpening
 */
class BalanceSheetThirdPartyOpeningTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Trésorerie : une ligne groupée sans tiers, remplacée par le report. */
	public function testCashGroupedLine(): void {

		$label = '40100071';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyX, -500.0);
		$this->insert('2026', $label, $eThirdPartyY, 300.0);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -200.0, isOpening: TRUE);

		$this->assertBalances([$eThirdPartyX['id'] => -500.0, $eThirdPartyY['id'] => 300.0], '2027', $label, 'la ligne groupée se répartit entre les tiers du report');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/** Engagement : un à-nouveau par tiers, sans ligne sans tiers. */
	public function testAccrualNamedLines(): void {

		$label = '40100072';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyX, -500.0);
		$this->insert('2026', $label, $eThirdPartyY, 300.0);
		$this->insert('2027', $label, $eThirdPartyX, -500.0, isOpening: TRUE);
		$this->insert('2027', $label, $eThirdPartyY, 300.0, isOpening: TRUE);

		$this->assertBalances([$eThirdPartyX['id'] => -500.0, $eThirdPartyY['id'] => 300.0], '2027', $label, 'les à-nouveaux nommés sont les soldes par tiers');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/**
	 * Engagement après une reprise, le 401 mesuré : deux fournisseurs nommés à l'ouverture, et la ligne
	 * sans tiers que le cabinet portait déjà l'exercice précédent.
	 */
	public function testMixedSupplier(): void {

		$label = '40100073';
		[$eThirdPartyAlpha, $eThirdPartyBravo] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyAlpha, -25.0);
		$this->insert('2026', $label, $eThirdPartyBravo, -85.0);
		$this->insert('2026', $label, new \thirdParty\ThirdParty(), -30.0);
		$this->insert('2027', $label, $eThirdPartyAlpha, -25.0, isOpening: TRUE);
		$this->insert('2027', $label, $eThirdPartyBravo, -85.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -30.0, isOpening: TRUE);

		$this->assertBalances(['' => -30.0, $eThirdPartyAlpha['id'] => -25.0, $eThirdPartyBravo['id'] => -85.0], '2027', $label, 'aucun fournisseur n\'est compté deux fois et aucun fournisseur débiteur n\'apparaît');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/**
	 * Engagement, le 411 mesuré : un client saisi avec son tiers nommé à l'ouverture, les deux autres
	 * dans la ligne sans tiers d'une reprise.
	 */
	public function testMixedCustomer(): void {

		$label = '41100074';
		[$eThirdPartyEntered, $eThirdPartyCharlie, $eThirdPartyDelta] = $this->createThirdParties(3);

		$this->insert('2026', $label, $eThirdPartyEntered, 120.0);
		$this->insert('2026', $label, $eThirdPartyCharlie, 240.0);
		$this->insert('2026', $label, $eThirdPartyDelta, 190.0);
		$this->insert('2027', $label, $eThirdPartyEntered, 120.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), 430.0, isOpening: TRUE);

		$this->assertBalances([$eThirdPartyEntered['id'] => 120.0, $eThirdPartyCharlie['id'] => 240.0, $eThirdPartyDelta['id'] => 190.0], '2027', $label, 'le client nommé garde son solde, les deux autres prennent la ligne sans tiers');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/**
	 * Trésorerie après une reprise de cabinet dont l'à-nouveau porte plus, puis moins, que le report :
	 * totaux discontinus, l'écart reste sans tiers.
	 */
	public function testCabinetGap(): void {

		foreach(['40100075' => -130.0, '40100076' => -70.0] as $label => $amount) {

			[$eThirdPartyX] = $this->createThirdParties(1);

			$this->insert('2026', $label, $eThirdPartyX, -100.0);
			$this->insert('2027', $label, new \thirdParty\ThirdParty(), $amount, isOpening: TRUE);

			$this->assertBalances(['' => round($amount + 100.0, 2), $eThirdPartyX['id'] => -100.0], '2027', $label, 'le fournisseur ouvre sur son report, l\'écart de '.($amount + 100.0).' reste sans tiers');

		}

	}

	/** Engagement après une reprise qui ne nomme qu'une des deux factures ouvertes d'un fournisseur. */
	public function testPartlyNamed(): void {

		$label = '40100077';
		[$eThirdPartyX] = $this->createThirdParties(1);

		$this->insert('2026', $label, $eThirdPartyX, -60.0);
		$this->insert('2026', $label, $eThirdPartyX, -40.0);
		$this->insert('2027', $label, $eThirdPartyX, -60.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -40.0, isOpening: TRUE);

		$this->assertBalances([$eThirdPartyX['id'] => -100.0], '2027', $label, 'la ligne sans tiers complète le fournisseur jusqu\'à son report');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/** Engagement : un à-nouveau nommé d'un tiers que le report ne connaît pas garde son montant. */
	public function testNamedOutsideCarried(): void {

		$label = '40100078';
		[$eThirdPartyX, $eThirdPartyZ] = $this->createThirdParties(2);

		$this->insert('2026', $label, $eThirdPartyX, -100.0);
		$this->insert('2027', $label, $eThirdPartyZ, -50.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -100.0, isOpening: TRUE);

		$this->assertBalances([$eThirdPartyX['id'] => -100.0, $eThirdPartyZ['id'] => -50.0], '2027', $label, 'le tiers absent du report garde son à-nouveau, le reporté prend la ligne sans tiers');

	}

	/** Premier exercice, quelle que soit la tenue : sans report, les lignes d'à-nouveau se lisent comme elles sont écrites. */
	public function testWithoutCarried(): void {

		$label = '40100079';
		[$eThirdPartyX] = $this->createThirdParties(1);

		$this->insert('2027', $label, $eThirdPartyX, -50.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -20.0, isOpening: TRUE);

		$this->assertBalances(['' => -20.0, $eThirdPartyX['id'] => -50.0], '2027', $label, 'sans report, rien ne se redistribue');

	}

	/**
	 * Engagement puis trésorerie : 2026 ouvert comme le 401 mesuré, 2027 par une ligne groupée. Le
	 * report de l'exercice mêlé sert à l'exercice suivant.
	 */
	public function testChained(): void {

		$label = '40100080';
		[$eThirdPartyAlpha, $eThirdPartyBravo] = $this->createThirdParties(2);

		$this->insert('2025', $label, $eThirdPartyAlpha, -25.0);
		$this->insert('2025', $label, $eThirdPartyBravo, -85.0);
		$this->insert('2025', $label, new \thirdParty\ThirdParty(), -30.0);
		$this->insert('2026', $label, $eThirdPartyAlpha, -25.0, isOpening: TRUE);
		$this->insert('2026', $label, $eThirdPartyBravo, -85.0, isOpening: TRUE);
		$this->insert('2026', $label, new \thirdParty\ThirdParty(), -30.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -140.0, isOpening: TRUE);

		$expected = ['' => -30.0, $eThirdPartyAlpha['id'] => -25.0, $eThirdPartyBravo['id'] => -85.0];

		$this->assertBalances($expected, '2026', $label, 'l\'exercice mêlé rend ses livres');
		$this->assertBalances($expected, '2027', $label, 'l\'exercice suivant reprend le report juste');
		$this->assertOpeningIsClosing('2025', '2026', $label);
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/**
	 * Engagement : l'exercice précédent porte un fournisseur nommé, un règlement sans tiers et la dette
	 * sans tiers d'un autre fournisseur ; l'ouverture nomme ce qui reste ouvert chez le premier.
	 */
	public function testNamedBelowCarried(): void {

		$label = '40100082';
		[$eThirdPartyX] = $this->createThirdParties(1);

		$this->insert('2026', $label, $eThirdPartyX, -100.0);
		$this->insert('2026', $label, new \thirdParty\ThirdParty(), 40.0);
		$this->insert('2026', $label, new \thirdParty\ThirdParty(), -30.0);
		$this->insert('2027', $label, $eThirdPartyX, -60.0, isOpening: TRUE);
		$this->insert('2027', $label, new \thirdParty\ThirdParty(), -30.0, isOpening: TRUE);

		$this->assertBalances(['' => 10.0, $eThirdPartyX['id'] => -100.0], '2027', $label, 'l\'ouverture rend la clôture précédente');
		$this->assertOpeningIsClosing('2026', '2027', $label);

	}

	/**
	 * Trésorerie puis engagement, par les vraies ouvertures du produit : 2095 et 2096 en trésorerie,
	 * 2097 à l'engagement. L'ouverture de 2096 reporte le 411 en une ligne sans tiers ; celle de 2097
	 * reporte une à une les lignes non lettrées de 2096 (OpeningLib::applyThirdPartyDetail()), cette
	 * ligne sans tiers comprise, à côté du règlement du client X et de la vente au client Y.
	 */
	public function testCashThenAccrual(): void {

		$label = '41100081';
		[$eThirdPartyX, $eThirdPartyY] = $this->createThirdParties(2);

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get());

		$financialYears = [];

		foreach([2095 => \financialYear\FinancialYear::CASH, 2096 => \financialYear\FinancialYear::CASH, 2097 => \financialYear\FinancialYear::ACCRUAL] as $year => $type) {

			$financialYears[$year] = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => $type,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			], origin: 'onboarding');

		}

		$this->insertPiece($financialYears[2095], $label, $eThirdPartyX, 100.0);

		\financialYear\OpeningLib::open($financialYears[2095], $financialYears[2096], []);

		$this->insertPiece($financialYears[2096], $label, $eThirdPartyX, -100.0);
		$this->insertPiece($financialYears[2096], $label, $eThirdPartyY, 50.0);

		\financialYear\OpeningLib::open($financialYears[2096], $financialYears[2097], []);

		$opening = $this->getOpeningShape($financialYears[2097], $label);

		$this->assertEquals(['named' => 2, 'withoutThirdParty' => 1], $opening, 'l\'ouverture à l\'engagement porte deux à-nouveaux nommés et la ligne sans tiers de la trésorerie');
		$this->assertBalances([$eThirdPartyY['id'] => 50.0], $financialYears[2097], $label, 'le client soldé l\'année d\'avant ne devient pas créditeur');
		$this->assertOpeningIsClosing($financialYears[2096], $financialYears[2097], $label);

	}

	/**
	 * L'invariant des totaux continus : la répartition d'ouverture est celle de la clôture précédente,
	 * tiers par tiers, sans tiers compris. Aucun cas n'écrit hors à-nouveau dans l'exercice ouvert,
	 * sa clôture est donc son ouverture.
	 */
	private function assertOpeningIsClosing(string|\financialYear\FinancialYear $previous, string|\financialYear\FinancialYear $opened, string $label): void {

		$closing = $this->getBalances($previous, $label);

		$this->assertEquals($closing, $this->getBalances($opened, $label), 'l\'ouverture rend la clôture précédente tiers par tiers ('.$label.')');

	}

	/** Les soldes non nuls du compte, par id de tiers, '' sans tiers, et leur total égal à celui des livres. */
	private function assertBalances(array $expected, string|\financialYear\FinancialYear $year, string $label, string $message): void {

		$eFinancialYear = $this->getFinancialYear($year);

		$total = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($label)
			->getValue(new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'));

		$balances = $this->getBalances($eFinancialYear, $label);

		ksort($expected);

		$this->assertEquals($expected, $balances, $message.' ('.$eFinancialYear['startDate'].')');
		$this->assertEquals(round((float)$total, 2), round(array_sum($balances), 2), 'le total du compte est celui des livres ('.$eFinancialYear['startDate'].')');

	}

	private function getBalances(string|\financialYear\FinancialYear $year, string $label): array {

		$balances = [];

		foreach(BalanceSheetLib::getSupplierCustomerBalances($this->getFinancialYear($year)) as $eOperation) {

			if($eOperation['accountLabel'] === $label) {
				$balances[$eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['id']] = round($eOperation['amount'], 2);
			}

		}

		ksort($balances);

		return $balances;

	}

	private function getOpeningShape(\financialYear\FinancialYear $eFinancialYear, string $label): array {

		$cOperation = \journal\Operation::model()
			->select(['thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($label)
			->whereIsOpening(TRUE)
			->getCollection();

		return [
			'named' => $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->notEmpty())->count(),
			'withoutThirdParty' => $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->empty())->count(),
		];

	}

	private function getFinancialYear(string|\financialYear\FinancialYear $year): \financialYear\FinancialYear {
		return is_string($year) ? $this->financialYearByYear($year) : $year;
	}

	private function createThirdParties(int $number): array {

		$thirdParties = [];

		for($i = 0; $i < $number; $i++) {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du décor '.uniqid(),
			]);

			// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$thirdParties[] = $eThirdParty;

		}

		return $thirdParties;

	}

	/**
	 * Une ligne seule, débit si le montant est positif. Insertion directe : build() ne construit pas
	 * isOpening, que seule l'ouverture pose, et l'exercice 2025 du décor est clos. Le bilan par tiers
	 * ne lit que les comptes collectifs, une contrepartie n'y changerait rien.
	 */
	private function insert(string|\financialYear\FinancialYear $year, string $label, \thirdParty\ThirdParty $eThirdParty, float $amount, bool $isOpening = FALSE): void {

		$eFinancialYear = $this->getFinancialYear($year);
		$class = mb_substr($label, 0, 3);
		$date = $isOpening ? $eFinancialYear['startDate'] : mb_substr($eFinancialYear['startDate'], 0, 4).'-06-15';

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'account' => \account\AccountLib::askByClass($class),
			'accountNumber' => $class,
			'accountLabel' => $label,
			'thirdParty' => $eThirdParty,
			'date' => $date,
			'documentDate' => $date,
			'paymentDate' => NULL,
			'description' => 'Ligne du décor ('.$label.')',
			'document' => 'Décor '.$label,
			'amount' => abs($amount),
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'hash' => \journal\OperationLib::generateHash($isOpening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE),
			'isOpening' => $isOpening,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/** Une pièce équilibrée par la banque, que l'ouverture exige pour reporter l'exercice. */
	private function insertPiece(\financialYear\FinancialYear $eFinancialYear, string $label, \thirdParty\ThirdParty $eThirdParty, float $amount): void {

		$this->insert($eFinancialYear, $label, $eThirdParty, $amount);
		$this->insert($eFinancialYear, '51200000', new \thirdParty\ThirdParty(), -$amount);

	}

}
?>
