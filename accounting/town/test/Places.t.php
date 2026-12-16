<?php
namespace town;

/**
 * Les lieux du bourg : d'où vient l'argent de la trésorerie et où il part. Chaque pièce qui touche un
 * compte de trésorerie se lit par ses autres lignes, rangées par compte et par mois.
 *
 * Le test pose ses pièces dans l'exercice ouvert de F1 et fige l'horloge à la clôture, pour que tous
 * les mois de l'exercice soient montrés.
 *
 * Lancement : dev/test package=town file=Places
 */
class PlacesTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2026');
	}

	/**
	 * Une pièce : ses lignes partagent un hash. Chaque ligne donne son compte, son sens, son montant, et
	 * sa date quand elle n'est pas celle de la pièce.
	 */
	private function createPiece(string $date, array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$accountNumber, $type, $amount, $lineDate]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->eFinancialYear()['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => $lineDate ?? $date,
				'paymentDate' => NULL,
				'description' => 'Test des lieux du bourg',
				'document' => 'Test des lieux du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

	}

	private function getPlaces(): array {

		$eFinancialYear = $this->eFinancialYear();

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		return TownLib::getPlaces($eFinancialYear, $months, \account\AccountLib::getLabels($this->eStructure, $eFinancialYear), TownLib::getBalances($eFinancialYear, $months));

	}

	/**
	 * Les comptes d'un lieu, par numéro sans son complément de zéros, comme le décor les écrit.
	 */
	private function byAccount(array $places, string $place): array {
		$accounts = [];

		foreach($places[$place] ?? [] as $account) {
			$accounts[rtrim($account['account'], '0')] = $account;
		}

		return $accounts;
	}

	private function net(array $places): float {

		$net = 0.0;

		foreach($places as $accounts) {
			foreach($accounts as $account) {
				$net += array_sum($account['in']) - array_sum($account['out']);
			}
		}

		return round($net, 2);

	}

	private function netTreasury(): float {

		$eFinancialYear = $this->eFinancialYear();
		$treasury = TownLib::getTreasury($eFinancialYear, \overview\AnalysisLib::getPeriods($eFinancialYear), []);

		return round(array_sum($treasury['in']) - array_sum($treasury['out']), 2);

	}

	public function testPlaceOfAnAccount(): void {

		$expected = [
			'701' => TownSetting::PLACE_CUSTOMERS,
			// Un numéro complété de zéros garde sa racine, y compris quand elle finit elle-même par un zéro
			'70000000' => TownSetting::PLACE_CUSTOMERS,
			'60000000' => TownSetting::PLACE_SUPPLIERS,
			'40000000' => TownSetting::PLACE_SUPPLIERS,
			'411' => TownSetting::PLACE_CUSTOMERS,
			'44571' => TownSetting::PLACE_CUSTOMERS,
			'601' => TownSetting::PLACE_SUPPLIERS,
			'615' => TownSetting::PLACE_SUPPLIERS,
			'401' => TownSetting::PLACE_SUPPLIERS,
			'445661' => TownSetting::PLACE_SUPPLIERS,
			'641' => TownSetting::PLACE_STAFF,
			'421' => TownSetting::PLACE_STAFF,
			'431' => TownSetting::PLACE_STAFF,
			'2154' => TownSetting::PLACE_INVESTMENTS,
			// La racine la plus longue l'emporte : un fournisseur d'immobilisations n'est pas un fournisseur de charges
			'4041' => TownSetting::PLACE_INVESTMENTS,
			'44562' => TownSetting::PLACE_INVESTMENTS,
			'44551' => TownSetting::PLACE_STATE,
			'44583' => TownSetting::PLACE_STATE,
			'6351' => TownSetting::PLACE_STATE,
			'74' => TownSetting::PLACE_STATE,
			'4551' => TownSetting::PLACE_ASSOCIATES,
			// Le capital et le compte de l'exploitant vont aux associés
			'108' => TownSetting::PLACE_ASSOCIATES,
			'101' => TownSetting::PLACE_ASSOCIATES,
			'1013' => TownSetting::PLACE_ASSOCIATES,
			'131' => TownSetting::PLACE_STATE,
			'164' => TownSetting::PLACE_BANK,
			'661' => TownSetting::PLACE_BANK,
			// Les escomptes obtenus sont un produit financier, mais ils viennent des fournisseurs
			'765' => TownSetting::PLACE_SUPPLIERS,
			'761' => TownSetting::PLACE_OTHER,
			'271' => TownSetting::PLACE_OTHER,
			'758' => TownSetting::PLACE_OTHER,
		];

		foreach($expected as $account => $place) {
			$this->assertEquals($place, TownLib::getPlace($account), 'le lieu du compte '.$account);
		}

	}

	public function testPieceWithVat(): void {

		// Une vente encaissée avec sa TVA : la banque reçoit 120, les ventes en ont versé 100 et 20
		$this->createPiece('2026-03-10', [
			['512', \journal\Operation::DEBIT, 120.00, NULL],
			['701', \journal\Operation::CREDIT, 100.00, NULL],
			['44571', \journal\Operation::CREDIT, 20.00, NULL],
		]);

		$places = $this->getPlaces();
		$customers = $this->byAccount($places, TownSetting::PLACE_CUSTOMERS);

		$this->assertEquals([TownSetting::PLACE_CUSTOMERS], array_keys($places), 'un seul lieu a bougé');
		$this->assertEquals(['44571000', '70100000'], array_column($places[TownSetting::PLACE_CUSTOMERS], 'account'), 'une ligne par compte, à son numéro entier, dans l\'ordre des numéros');
		$this->assertEquals(100.00, $customers['701']['in'][2], 'le compte 701 a versé 100 en mars');
		$this->assertEquals(20.00, $customers['44571']['in'][2], 'la TVA collectée suit les ventes');
		$this->assertEquals(0.0, array_sum($customers['701']['out']), 'rien de reçu par les ventes');
		$this->assertEquals(12, count($customers['701']['in']), 'une valeur par mois');

		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	/**
	 * Une racine qui finit par un zéro : le lieu se lit sur le numéro entier, jamais sur un numéro privé de ses zéros.
	 */
	public function testAccountWhoseRootEndsWithZero(): void {

		$this->createPiece('2026-05-05', [
			['512', \journal\Operation::DEBIT, 70.00, NULL],
			['70', \journal\Operation::CREDIT, 70.00, NULL],
		]);

		$places = $this->getPlaces();

		$this->assertEquals([TownSetting::PLACE_CUSTOMERS], array_keys($places), 'un compte 70 complété de zéros reste aux ventes');
		$this->assertEquals(['70000000'], array_column($places[TownSetting::PLACE_CUSTOMERS], 'account'), 'son numéro s\'affiche entier, comme dans la balance');

	}

	public function testOnlyPiecesOfTreasury(): void {

		// Une facture non encaissée ne touche pas la trésorerie : aucun lieu ne bouge
		$this->createPiece('2026-02-01', [
			['411', \journal\Operation::DEBIT, 300.00, NULL],
			['701', \journal\Operation::CREDIT, 300.00, NULL],
		]);

		$this->assertEquals([], $this->getPlaces(), 'une pièce sans ligne de trésorerie');

		// Son encaissement, lui, vient des ventes par le compte du client
		$this->createPiece('2026-02-20', [
			['512', \journal\Operation::DEBIT, 300.00, NULL],
			['411', \journal\Operation::CREDIT, 300.00, NULL],
		]);

		$places = $this->getPlaces();

		$this->assertEquals(['411'], array_column($places[TownSetting::PLACE_CUSTOMERS], 'account'), 'le compte du client seul, sous son collectif');
		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	public function testTransferBetweenTreasuryAccounts(): void {

		// De la banque à la caisse : la trésorerie compte une entrée et une sortie, aucun lieu ne bouge
		$this->createPiece('2026-04-02', [
			['531', \journal\Operation::DEBIT, 80.00, NULL],
			['512', \journal\Operation::CREDIT, 80.00, NULL],
		]);

		$this->assertEquals([], $this->getPlaces(), 'un virement interne ne passe par aucun lieu');
		$this->assertEquals(0.0, $this->netTreasury(), 'et son net de trésorerie est nul');

	}

	/**
	 * Les à-nouveaux de l'exercice, sur son premier jour : chaque ligne donne son compte, son sens et son montant.
	 */
	private function createOpening(array $lines): void {

		$eFinancialYear = $this->eFinancialYear();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		foreach($lines as [$accountNumber, $type, $amount]) {

			// Sans build() : `isOpening` n'est pas une propriété de saisie, aucun formulaire ne la construit. L'ouverture
			// de l'exercice écrit ses à-nouveaux ainsi (OpeningLib::getRetainedEarnings()), sur le premier jour
			\journal\OperationLib::create(new \journal\Operation([
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'thirdParty' => new \thirdParty\ThirdParty(),
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'Test des lieux du bourg, à-nouveau',
				'amount' => $amount,
				'document' => 'Test des lieux du bourg',
				'documentDate' => $eFinancialYear['startDate'],
				'type' => $type,
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
				'isOpening' => TRUE,
			]));

		}

	}

	public function testOpeningIsNotAFlow(): void {

		$this->createOpening([['512', \journal\Operation::DEBIT, 5000.00], ['101', \journal\Operation::CREDIT, 5000.00]]);

		$this->assertEquals([], $this->getPlaces(), 'le report de trésorerie ne vient d\'aucun lieu');

	}

	public function testBankStandsOnALoanCarriedForward(): void {

		$this->createOpening([['512', \journal\Operation::DEBIT, 20000.00], ['164', \journal\Operation::CREDIT, 20000.00]]);

		$this->assertEquals([TownSetting::PLACE_BANK => []], $this->getPlaces(), 'un emprunt repris de l\'exercice d\'avant bâtit la banque, sans un euro de mouvement');

	}

	public function testBankStandsOnALoanWrittenOutsideTreasury(): void {

		// Un emprunt versé directement au vendeur d'un matériel : l'argent ne passe pas par la trésorerie
		$this->createPiece('2026-04-10', [['2154', \journal\Operation::DEBIT, 15000.00, NULL], ['164', \journal\Operation::CREDIT, 15000.00, NULL]]);

		$this->assertEquals([TownSetting::PLACE_BANK => []], $this->getPlaces(), 'un emprunt écrit sans la trésorerie bâtit la banque');

	}

	public function testBankTakesItsChargesWithALoan(): void {

		$this->createPiece('2026-03-05', [['512', \journal\Operation::DEBIT, 10000.00, NULL], ['164', \journal\Operation::CREDIT, 10000.00, NULL]]);
		$this->createPiece('2026-10-05', [['512', \journal\Operation::CREDIT, 450.00, NULL], ['164', \journal\Operation::DEBIT, 400.00, NULL], ['661', \journal\Operation::DEBIT, 50.00, NULL]]);

		$places = $this->getPlaces();
		$bank = $this->byAccount($places, TownSetting::PLACE_BANK);

		$this->assertEquals([TownSetting::PLACE_BANK], array_keys($places), 'l\'emprunt et ses intérêts vont à la banque, rien aux fournisseurs');
		$this->assertEquals(10000.00, $bank['164']['in'][2], 'l\'emprunt reçu en mars');
		$this->assertEquals(400.00, $bank['164']['out'][9], 'le capital remboursé en octobre');
		$this->assertEquals(50.00, $bank['661']['out'][9], 'et ses intérêts');
		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	public function testBankChargesGoToSuppliersWithoutALoan(): void {

		$this->createPiece('2026-06-30', [['512', \journal\Operation::CREDIT, 12.00, NULL], ['661', \journal\Operation::DEBIT, 12.00, NULL]]);

		$places = $this->getPlaces();

		$this->assertEquals([TownSetting::PLACE_SUPPLIERS], array_keys($places), 'sans emprunt, pas de banque');
		$this->assertEquals(12.00, $this->byAccount($places, TownSetting::PLACE_SUPPLIERS)['661']['out'][5], 'ses frais vont aux fournisseurs');
		$this->assertEquals(NULL, $this->byAccount($places, TownSetting::PLACE_SUPPLIERS)['661']['family'], 'avec leur famille, que le quai lit');

	}

	public function testCentsOnALoanAccountGoToOthers(): void {

		// 0,40 € reçus puis rendus : 0,80 € de mouvement, mais aucun montant ne fait 50 centimes
		$this->createOtherEntry('2026-02-05', '164', 0.40);
		$this->createOtherExit('2026-02-18', '164', 0.40);
		$this->createOtherEntry('2026-02-20', '758', 1.00);

		$places = $this->getPlaces();

		$this->assertEquals([TownSetting::PLACE_OTHER], array_keys($places), 'quelques centimes au 16 ne bâtissent pas la banque');
		$this->assertEquals([164, 758], array_keys($this->byAccount($places, TownSetting::PLACE_OTHER)), 'ils restent aux autres');

	}

	public function testEveryPlace(): void {

		$this->createPiece('2026-01-15', [['512', \journal\Operation::CREDIT, 60.00, NULL], ['601', \journal\Operation::DEBIT, 50.00, NULL], ['44566', \journal\Operation::DEBIT, 10.00, NULL]]);
		$this->createPiece('2026-05-31', [['512', \journal\Operation::CREDIT, 1500.00, NULL], ['421', \journal\Operation::DEBIT, 1500.00, NULL]]);
		$this->createPiece('2026-06-01', [['512', \journal\Operation::CREDIT, 12000.00, NULL], ['2154', \journal\Operation::DEBIT, 10000.00, NULL], ['44562', \journal\Operation::DEBIT, 2000.00, NULL]]);
		$this->createPiece('2026-07-20', [['512', \journal\Operation::CREDIT, 400.00, NULL], ['44551', \journal\Operation::DEBIT, 400.00, NULL]]);
		$this->createPiece('2026-08-08', [['512', \journal\Operation::DEBIT, 2500.00, NULL], ['4551', \journal\Operation::CREDIT, 2500.00, NULL]]);
		$this->createPiece('2026-09-09', [['512', \journal\Operation::DEBIT, 9000.00, NULL], ['164', \journal\Operation::CREDIT, 9000.00, NULL]]);
		$this->createPiece('2026-10-10', [['512', \journal\Operation::CREDIT, 300.00, NULL], ['455', \journal\Operation::DEBIT, 300.00, NULL]]);

		// Sans `OperationLib` : la saisie refuse un numéro absent du plan du décor, et le cas veut le compte courant d'un
		// associé nommé, écrit sous son propre numéro comme le fait une comptabilité reprise
		\journal\Operation::model()
			->whereDate('2026-10-10')
			->whereAccountLabel(\account\AccountLabelLib::pad('455'))
			->whereDescription('Test des lieux du bourg')
			->update(['accountLabel' => \account\AccountLabelLib::pad('45511')]);

		$places = $this->getPlaces();

		$this->assertEquals(50.00, $this->byAccount($places, TownSetting::PLACE_SUPPLIERS)['601']['out'][0], 'un achat payé en janvier');
		$this->assertEquals(10.00, $this->byAccount($places, TownSetting::PLACE_SUPPLIERS)['44566']['out'][0], 'sa TVA déductible le suit');
		$this->assertEquals(1500.00, $this->byAccount($places, TownSetting::PLACE_STAFF)['421']['out'][4], 'un salaire versé en mai');
		$this->assertEquals(10000.00, $this->byAccount($places, TownSetting::PLACE_INVESTMENTS)['2154']['out'][5], 'un matériel payé en juin');
		$this->assertEquals(2000.00, $this->byAccount($places, TownSetting::PLACE_INVESTMENTS)['44562']['out'][5], 'sa TVA le suit');
		$this->assertEquals(400.00, $this->byAccount($places, TownSetting::PLACE_STATE)['44551']['out'][6], 'la TVA versée en juillet');
		$this->assertEquals(2500.00, $this->byAccount($places, TownSetting::PLACE_ASSOCIATES)['455']['in'][7], 'un apport en aout, sous la racine du compte courant');
		$this->assertEquals(300.00, $this->byAccount($places, TownSetting::PLACE_ASSOCIATES)['455']['out'][9], 'un retrait en octobre sur le compte d\'un associé nommé, sous la même racine');
		$this->assertEquals(['455'], array_map(strval(...), array_keys($this->byAccount($places, TownSetting::PLACE_ASSOCIATES))), 'le compte nominatif ne part pas en clair');
		$this->assertEquals(9000.00, $this->byAccount($places, TownSetting::PLACE_BANK)['164']['in'][8], 'un emprunt reçu en septembre, à la banque');

		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	/**
	 * Une pièce de banque dont l'autre ligne va à un compte sans lieu : le montant entre en trésorerie.
	 */
	private function createOtherEntry(string $date, string $accountNumber, float $amount): void {

		$this->createPiece($date, [['512', \journal\Operation::DEBIT, $amount, NULL], [$accountNumber, \journal\Operation::CREDIT, $amount, NULL]]);

	}

	/**
	 * La même pièce dans l'autre sens : le montant sort de la trésorerie.
	 */
	private function createOtherExit(string $date, string $accountNumber, float $amount): void {

		$this->createPiece($date, [['512', \journal\Operation::CREDIT, $amount, NULL], [$accountNumber, \journal\Operation::DEBIT, $amount, NULL]]);

	}

	// Relevé sur une structure, exercice 2026 : un seul centime au 758
	public function testOtherIsAbsentForOneCent(): void {

		$this->createOtherEntry('2026-03-10', '758', 0.01);

		$this->assertEquals([], array_keys($this->getPlaces()), 'un centime ne fait pas exister « Autres »');

	}

	// Relevé sur la structure 7, exercice 2026 : un centime au 758, un autre au 778, et 1 075,56 € au 471 reçus puis rendus en février
	public function testOtherExistsWhenItsNetStaysNil(): void {

		$this->createOtherEntry('2026-03-12', '778', 0.01);
		$this->createOtherEntry('2026-04-05', '758', 0.01);
		$this->createOtherEntry('2026-02-03', '471', 1075.56);
		$this->createPiece('2026-02-20', [['512', \journal\Operation::CREDIT, 1075.56, NULL], ['471', \journal\Operation::DEBIT, 1075.56, NULL]]);

		$other = $this->byAccount($this->getPlaces(), TownSetting::PLACE_OTHER);

		$this->assertEquals([471, 758, 778], array_keys($other), 'reçu puis rendu dans le mois, le net reste nul mais le lieu a bougé');
		$this->assertEquals(1075.56, $other['471']['in'][1]);
		$this->assertEquals(1075.56, $other['471']['out'][1]);

	}

	// Une grosse somme à côté de quelques centimes, comme sur la structure 7 en 2024 (15 000 € et 0,28 €)
	public function testOtherKeepsItsAccountUnderAnEuro(): void {

		$this->createOtherEntry('2026-05-15', '471', 15000.00);
		$this->createOtherEntry('2026-09-01', '758', 0.28);

		$other = $this->byAccount($this->getPlaces(), TownSetting::PLACE_OTHER);

		$this->assertEquals([471, 758], array_keys($other), 'le lieu existe, et son compte à 0,28 € n\'est pas écarté');
		$this->assertEquals(0.28, $other['758']['in'][8]);

	}

	public function testOtherExistsWhenSmallAccountsMakeAnEuroTogether(): void {

		// 0,45 € s'affiche 0 €, deux comptes à 0,45 € le même mois affichent 1 € d'entrées
		$this->createOtherEntry('2026-02-05', '758', 0.45);
		$this->createOtherEntry('2026-02-18', '778', 0.45);

		$other = $this->byAccount($this->getPlaces(), TownSetting::PLACE_OTHER);

		$this->assertEquals([758, 778], array_keys($other), 'le lieu existe, avec ses deux comptes');
		$this->assertEquals(0.45, $other['758']['in'][1]);
		$this->assertEquals(0.45, $other['778']['in'][1]);

	}

	public function testOtherExistsByItsEntriesAlone(): void {

		// Février : 0,60 € reçus et 0,30 € rendus, soit 1 € d'entrées affiché, 0 € de sorties et 0 € de net
		$this->createOtherEntry('2026-02-05', '758', 0.60);
		$this->createOtherExit('2026-02-18', '471', 0.30);

		$this->assertEquals([TownSetting::PLACE_OTHER], array_keys($this->getPlaces()), 'un euro d\'entrées suffit');

	}

	public function testOtherExistsByItsExitsAlone(): void {

		$this->createOtherExit('2026-02-05', '471', 0.60);
		$this->createOtherEntry('2026-02-18', '758', 0.30);

		$this->assertEquals([TownSetting::PLACE_OTHER], array_keys($this->getPlaces()), 'un euro de sorties suffit');

	}

	public function testOtherExistsByItsCumulatedNetAlone(): void {

		// Aucun mois n'affiche un euro d'entrées, c'est le net cumulé de juin qui l'affiche
		$this->createOtherEntry('2026-02-05', '758', 0.30);
		$this->createOtherEntry('2026-06-18', '778', 0.30);

		$this->assertEquals([TownSetting::PLACE_OTHER], array_keys($this->getPlaces()), 'un euro de net cumulé suffit');

	}

	public function testOtherIsAbsentAtHalfAnEuroBelowZero(): void {

		// Un net de -0,50 € s'écrit 0 € sur l'étiquette, que Math.round() arrondit vers le haut : le lieu n'a rien à montrer
		$this->createOtherExit('2026-02-05', '471', 0.25);
		$this->createOtherExit('2026-06-18', '471', 0.25);

		$this->assertEquals([], array_keys($this->getPlaces()), 'le verdict est celui de l\'étiquette');

	}

	public function testOwnerAccountGoesToAssociates(): void {

		// Un prélèvement de l'exploitant, puis un apport : les deux passent par « Les associés », rien par « Autres »
		$this->createPiece('2026-02-02', [['512', \journal\Operation::CREDIT, 800.00, NULL], ['108', \journal\Operation::DEBIT, 800.00, NULL]]);
		$this->createPiece('2026-04-04', [['512', \journal\Operation::DEBIT, 300.00, NULL], ['108', \journal\Operation::CREDIT, 300.00, NULL]]);

		$places = $this->getPlaces();
		$associates = $this->byAccount($places, TownSetting::PLACE_ASSOCIATES);

		$this->assertEquals([TownSetting::PLACE_ASSOCIATES], array_keys($places), 'le compte de l\'exploitant ne fait pas naitre « Autres »');
		$this->assertEquals(800.00, $associates['108']['out'][1], 'le prélèvement de février');
		$this->assertEquals(300.00, $associates['108']['in'][3], 'l\'apport d\'avril');

	}

	public function testPieceAcrossTwoMonths(): void {

		// La banque le 31 mars, la contrepartie datée du 1er avril : chaque ligne tombe dans son mois
		$this->createPiece('2026-03-31', [
			['512', \journal\Operation::DEBIT, 200.00, NULL],
			['701', \journal\Operation::CREDIT, 200.00, '2026-04-01'],
		]);

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$treasury = TownLib::getTreasury($eFinancialYear, $months, []);
		$customers = $this->byAccount($this->getPlaces(), TownSetting::PLACE_CUSTOMERS);

		$this->assertEquals(200.00, $treasury['in'][2], 'la trésorerie reçoit en mars');
		$this->assertEquals(0.0, $customers['701']['in'][2], 'les ventes ne versent rien en mars');
		$this->assertEquals(200.00, $customers['701']['in'][3], 'elles versent en avril, à la date de leur ligne');

	}

	public function testUnbalancedPieceLeavesItsGap(): void {

		// Une pièce déséquilibrée : la banque reçoit 100, la contrepartie n'en dit que 90. Rien ne rattrape l'écart
		$this->createPiece('2026-10-10', [
			['512', \journal\Operation::DEBIT, 100.00, NULL],
			['701', \journal\Operation::CREDIT, 90.00, NULL],
		]);

		$places = $this->getPlaces();

		$this->assertEquals([TownSetting::PLACE_CUSTOMERS], array_keys($places), 'aucun lieu ne reçoit le reliquat');
		$this->assertEquals(90.00, $this->net($places), 'les lieux disent ce que la pièce dit');
		$this->assertEquals(100.00, $this->netTreasury(), 'la trésorerie aussi');

	}

	public function testFamilyOfAnAccount(): void {

		$expected = [
			'60112' => TownSetting::FAMILY_PLANTS,
			'60114' => TownSetting::FAMILY_LIVESTOCK,
			'60117' => TownSetting::FAMILY_LIVESTOCK,
			'6061' => TownSetting::FAMILY_ENERGY,
			'60221' => TownSetting::FAMILY_ENERGY,
			'60222' => TownSetting::FAMILY_SUPPLIES,
			'6063' => TownSetting::FAMILY_SUPPLIES,
			'6068' => TownSetting::FAMILY_SUPPLIES,
			// La racine la plus longue l'emporte : l'entretien n'est pas un service comme les autres
			'6155' => TownSetting::FAMILY_MAINTENANCE,
			'61500000' => TownSetting::FAMILY_MAINTENANCE,
			'607' => TownSetting::FAMILY_GOODS,
			'6026' => TownSetting::FAMILY_GOODS,
			'611' => TownSetting::FAMILY_SERVICES,
			'6226' => TownSetting::FAMILY_SERVICES,
			'601' => TownSetting::FAMILY_OTHER,
			'60000000' => TownSetting::FAMILY_OTHER,
			// Ni la TVA, ni un fournisseur, ni une charge hors des comptes 60 à 62 n'ont de famille
			'44566' => NULL,
			'401' => NULL,
			'651' => NULL,
			'661' => NULL,
			'2154' => NULL,
			'701' => NULL,
		];

		foreach([\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::ASSOCIATION] as $plan) {

			$eFinancialYear = new \financialYear\FinancialYear(['plan' => $plan]);

			foreach($expected as $account => $family) {
				$this->assertEquals($family, TownLib::getFamily((string)$account, $eFinancialYear), 'la famille du compte '.$account.' au plan '.$plan);
			}

			// Le seul numéro dont la famille tient au plan
			$this->assertEquals(
				($plan === \financialYear\FinancialYear::AGRICULTURAL) ? TownSetting::FAMILY_LIVESTOCK : TownSetting::FAMILY_SERVICES,
				TownLib::getFamily('60400000', $eFinancialYear),
				'la famille du compte 604 au plan '.$plan
			);

		}

	}

	public function testSupplierAccountsCarryTheirFamily(): void {

		// Des plants réglés avec leur TVA, un entretien, une charge de gestion, et une vente encaissée
		$this->createPiece('2026-03-10', [
			['512', \journal\Operation::CREDIT, 120.00, NULL],
			['60112', \journal\Operation::DEBIT, 100.00, NULL],
			['44566', \journal\Operation::DEBIT, 20.00, NULL],
		]);
		$this->createPiece('2026-04-02', [['512', \journal\Operation::CREDIT, 80.00, NULL], ['6155', \journal\Operation::DEBIT, 80.00, NULL]]);
		$this->createPiece('2026-04-03', [['512', \journal\Operation::CREDIT, 15.00, NULL], ['651', \journal\Operation::DEBIT, 15.00, NULL]]);
		$this->createPiece('2026-04-04', [['512', \journal\Operation::DEBIT, 50.00, NULL], ['701', \journal\Operation::CREDIT, 50.00, NULL]]);

		$places = $this->getPlaces();
		$suppliers = $this->byAccount($places, TownSetting::PLACE_SUPPLIERS);

		$this->assertEquals(
			['44566' => NULL, '60112' => TownSetting::FAMILY_PLANTS, '6155' => TownSetting::FAMILY_MAINTENANCE, '651' => NULL],
			array_map(fn($account) => $account['family'], $suppliers),
			'chaque compte du lieu des fournisseurs dit sa famille, ou qu\'il n\'en a pas'
		);

		$this->assertFalse(array_key_exists('family', $places[TownSetting::PLACE_CUSTOMERS][0]), 'un autre lieu ne porte pas la clé');

	}

	/**
	 * Une facture passée par le compte du fournisseur puis réglée : la trésorerie ne voit que le 401, le compte d'achat ne
	 * passe par aucune pièce de trésorerie. Le lieu garde son montant, aucune famille n'en reçoit.
	 */
	public function testPurchaseSettledThroughTheSupplierAccountHasNoFamily(): void {

		$this->createPiece('2026-05-05', [['60112', \journal\Operation::DEBIT, 300.00, NULL], ['401', \journal\Operation::CREDIT, 300.00, NULL]]);
		$this->createPiece('2026-06-06', [['512', \journal\Operation::CREDIT, 300.00, NULL], ['401', \journal\Operation::DEBIT, 300.00, NULL]]);

		$places = $this->getPlaces();
		$suppliers = $this->byAccount($places, TownSetting::PLACE_SUPPLIERS);

		$this->assertEquals([401], array_keys($suppliers), 'seul le compte du fournisseur a touché la trésorerie');
		$this->assertEquals(NULL, $suppliers['401']['family'], 'et il n\'a pas de famille');
		$this->assertEquals(-300.00, $this->net($places), 'le lieu des fournisseurs garde ce qu\'il a reçu');

	}

	/**
	 * Un compte d'une racine qui peut dire une personne se lit sous la racine : deux comptes courants d'associés le même
	 * mois font une ligne, comme deux comptes de salaire, et le net des lieux ne bouge pas. Un compte d'achat reste au sien.
	 */
	public function testPersonalAccountsUnderTheirRoot(): void {

		$this->createPiece('2026-03-03', [['512', \journal\Operation::DEBIT, 1000.00, NULL], ['4551', \journal\Operation::CREDIT, 1000.00, NULL]]);
		$this->createPiece('2026-03-20', [['512', \journal\Operation::DEBIT, 250.50, NULL], ['4552', \journal\Operation::CREDIT, 250.50, NULL]]);
		$this->createPiece('2026-04-30', [['512', \journal\Operation::CREDIT, 1800.00, NULL], ['421', \journal\Operation::DEBIT, 1500.00, NULL], ['425', \journal\Operation::DEBIT, 300.00, NULL]]);
		$this->createPiece('2026-05-31', [['512', \journal\Operation::CREDIT, 900.00, NULL], ['6411', \journal\Operation::DEBIT, 700.00, NULL], ['6451', \journal\Operation::DEBIT, 200.00, NULL]]);
		$this->createPiece('2026-06-15', [['512', \journal\Operation::CREDIT, 400.00, NULL], ['108', \journal\Operation::DEBIT, 400.00, NULL]]);
		$this->createPiece('2026-06-20', [['512', \journal\Operation::CREDIT, 80.00, NULL], ['6011', \journal\Operation::DEBIT, 80.00, NULL]]);
		$this->createPiece('2026-10-05', [['512', \journal\Operation::DEBIT, 2000.00, NULL], ['456', \journal\Operation::CREDIT, 2000.00, NULL]]);
		$this->createPiece('2026-10-12', [['512', \journal\Operation::CREDIT, 600.00, NULL], ['457', \journal\Operation::DEBIT, 600.00, NULL]]);
		$this->createPiece('2026-10-19', [['512', \journal\Operation::DEBIT, 150.00, NULL], ['467', \journal\Operation::CREDIT, 150.00, NULL]]);
		$this->createPiece('2026-09-10', [['512', \journal\Operation::DEBIT, 0.10, NULL], ['4551', \journal\Operation::CREDIT, 0.10, NULL]]);
		$this->createPiece('2026-09-20', [['512', \journal\Operation::DEBIT, 0.20, NULL], ['4552', \journal\Operation::CREDIT, 0.20, NULL]]);

		$places = $this->getPlaces();
		$labels = \account\AccountLib::getLabels($this->eStructure, $this->eFinancialYear());

		$associates = $this->byAccount($places, TownSetting::PLACE_ASSOCIATES);
		$staff = $this->byAccount($places, TownSetting::PLACE_STAFF);

		$this->assertEquals(['108', '455'], array_column($places[TownSetting::PLACE_ASSOCIATES], 'account'), 'les associés : une ligne par racine, aucun compte nominatif');
		$this->assertEquals(1250.50, $associates['455']['in'][2], 'les deux comptes courants de mars font une somme');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '455'), $associates['455']['label'], 'sous le libellé de la racine');
		$this->assertEquals(400.00, $associates['108']['out'][5], 'le prélèvement de l\'exploitant sous sa racine');
		$this->assertTrue($associates['455']['in'][8] === 0.3, 'une somme de deux comptes s\'arrondit au centime');

		$this->assertEquals(['421', '425', '64'], array_column($places[TownSetting::PLACE_STAFF], 'account'), 'les salaires : une ligne par racine');
		$this->assertEquals(1500.00, $staff['421']['out'][3], 'le salaire net d\'avril');
		$this->assertEquals(300.00, $staff['425']['out'][3], 'l\'avance d\'avril');
		$this->assertEquals(900.00, $staff['64']['out'][4], 'le salaire et les cotisations de mai font une somme');

		$this->assertEquals([6011], array_keys($this->byAccount($places, TownSetting::PLACE_SUPPLIERS)), 'un achat reste à son compte');

		// Le numéro rendu, et non `byAccount()`, qui ôte les zéros : rangé au compte, le 456 de F1 serait 45600000
		$this->assertEquals(['456', '457', '467'], array_column($places[TownSetting::PLACE_OTHER], 'account'), 'le capital dû, les dividendes et un compte de particulier sous leur racine');

		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	/**
	 * Le compte propre d'un client ou d'un fournisseur, souvent un particulier, se lit sous son collectif, comme le
	 * sous-compte de capital d'un associé sous le 101 : la page ne montre jamais ce qu'une personne a versé ou reçu mois par
	 * mois, ni le numéro à lettres qui la nomme.
	 */
	public function testThirdPartyAndCapitalAccountsUnderTheirRoot(): void {

		$this->createPiece('2026-02-02', [['512', \journal\Operation::DEBIT, 120.00, NULL], ['411', \journal\Operation::CREDIT, 120.00, NULL]]);
		$this->createPiece('2026-02-03', [['512', \journal\Operation::DEBIT, 30.25, NULL], ['411', \journal\Operation::CREDIT, 30.25, NULL]]);
		$this->createPiece('2026-03-04', [['512', \journal\Operation::CREDIT, 75.00, NULL], ['401', \journal\Operation::DEBIT, 75.00, NULL]]);
		$this->createPiece('2026-03-05', [['512', \journal\Operation::CREDIT, 25.00, NULL], ['401', \journal\Operation::DEBIT, 25.00, NULL]]);
		$this->createPiece('2026-04-06', [['512', \journal\Operation::CREDIT, 5000.00, NULL], ['404', \journal\Operation::DEBIT, 5000.00, NULL]]);
		$this->createPiece('2026-05-07', [['512', \journal\Operation::DEBIT, 1000.00, NULL], ['101', \journal\Operation::CREDIT, 1000.00, NULL]]);
		$this->createPiece('2026-05-08', [['512', \journal\Operation::DEBIT, 500.00, NULL], ['101', \journal\Operation::CREDIT, 500.00, NULL]]);
		$this->createPiece('2026-06-09', [['512', \journal\Operation::DEBIT, 200.00, NULL], ['109', \journal\Operation::CREDIT, 200.00, NULL]]);
		$this->createPiece('2026-08-10', [['512', \journal\Operation::CREDIT, 11.00, NULL], ['408', \journal\Operation::DEBIT, 11.00, NULL]]);
		$this->createPiece('2026-08-11', [['512', \journal\Operation::CREDIT, 12.00, NULL], ['409', \journal\Operation::DEBIT, 12.00, NULL]]);
		$this->createPiece('2026-08-12', [['512', \journal\Operation::DEBIT, 13.00, NULL], ['416', \journal\Operation::CREDIT, 13.00, NULL]]);
		$this->createPiece('2026-08-13', [['512', \journal\Operation::DEBIT, 14.00, NULL], ['418', \journal\Operation::CREDIT, 14.00, NULL]]);
		$this->createPiece('2026-08-14', [['512', \journal\Operation::DEBIT, 15.00, NULL], ['419', \journal\Operation::CREDIT, 15.00, NULL]]);

		// Sans `OperationLib` : la saisie refuse un numéro absent du plan du décor, et le cas veut les comptes propres des
		// tiers et des associés, numéro à lettres compris, écrits sous leur numéro comme le fait une comptabilité reprise
		$rename = fn(string $date, string $account, string $accountLabel) => \journal\Operation::model()
			->whereDate($date)
			->whereAccountLabel(\account\AccountLabelLib::pad($account))
			->whereDescription('Test des lieux du bourg')
			->update(['accountLabel' => $accountLabel]);

		$rename('2026-02-02', '411', '411AB12C');
		$rename('2026-02-03', '411', '41100012');
		$rename('2026-03-04', '401', '401ZX9Q1');
		$rename('2026-03-05', '401', '40100007');
		$rename('2026-04-06', '404', '40400003');
		$rename('2026-05-07', '101', '10130001');
		$rename('2026-05-08', '101', '10130002');
		$rename('2026-06-09', '109', '10900001');
		$rename('2026-08-10', '408', '40800001');
		$rename('2026-08-11', '409', '40900001');
		$rename('2026-08-12', '416', '41600001');
		$rename('2026-08-13', '418', '41800001');
		$rename('2026-08-14', '419', '41900001');

		$places = $this->getPlaces();
		$labels = \account\AccountLib::getLabels($this->eStructure, $this->eFinancialYear());

		// Le numéro rendu, et non `byAccount()`, qui ôte les zéros : rangé au compte, le 41100012 resterait lui-même
		$this->assertEquals(['411', '416', '418', '419'], array_column($places[TownSetting::PLACE_CUSTOMERS], 'account'), 'les clients : une ligne par collectif, un sous-compte par client tout en chiffres compris');
		$this->assertEquals(150.25, $places[TownSetting::PLACE_CUSTOMERS][0]['in'][1], 'les deux clients de février font une somme');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '411'), $places[TownSetting::PLACE_CUSTOMERS][0]['label'], 'sous le libellé du collectif');
		$this->assertEquals(['401', '408', '409'], array_column($places[TownSetting::PLACE_SUPPLIERS], 'account'), 'les fournisseurs : une ligne par collectif, un sous-compte par fournisseur tout en chiffres compris');
		$this->assertEquals(100.00, $places[TownSetting::PLACE_SUPPLIERS][0]['out'][2], 'les deux fournisseurs de mars font une somme');
		$this->assertEquals(NULL, $places[TownSetting::PLACE_SUPPLIERS][0]['family'], 'le collectif n\'a pas de famille d\'achats');
		$this->assertEquals(['404'], array_column($places[TownSetting::PLACE_INVESTMENTS], 'account'), 'le fournisseur d\'immobilisations sous le sien');
		$this->assertEquals(['101', '109'], array_column($places[TownSetting::PLACE_ASSOCIATES], 'account'), 'le capital de chaque associé sous le 101, le capital souscrit non appelé sous le 109');
		$this->assertEquals(1500.00, $places[TownSetting::PLACE_ASSOCIATES][0]['in'][4], 'les deux apports de mai font une somme');
		$this->assertFalse(str_contains(json_encode($places), 'AB12C') or str_contains(json_encode($places), 'ZX9Q1'), 'aucun numéro à lettres ne part');

		$this->assertEquals($this->netTreasury(), $this->net($places), 'le net des lieux est celui de la trésorerie');

	}

	/**
	 * Un import de FEC garde le numéro du cabinet tel quel, lettres comprises, sous toute racine : seuls ses chiffres de tête
	 * partent, dans les lieux, le résultat et la trésorerie, et deux numéros qui les partagent font une ligne.
	 */
	public function testAccountNumberWithLettersLeavesItsDigits(): void {

		$this->createPiece('2026-07-01', [['512', \journal\Operation::DEBIT, 40.00, NULL], ['4191', \journal\Operation::CREDIT, 40.00, NULL]]);
		$this->createPiece('2026-07-02', [['512', \journal\Operation::DEBIT, 60.00, NULL], ['4191', \journal\Operation::CREDIT, 60.00, NULL]]);
		$this->createPiece('2026-07-03', [['512', \journal\Operation::DEBIT, 25.00, NULL], ['7011', \journal\Operation::CREDIT, 25.00, NULL]]);

		// Sans `OperationLib` : la saisie refuse un numéro absent du plan du décor, et le cas veut des numéros à lettres
		// écrits tels quels, comme le fait une comptabilité reprise
		$rename = fn(string $date, string $account, string $accountLabel) => \journal\Operation::model()
			->whereDate($date)
			->whereAccountLabel(\account\AccountLabelLib::pad($account))
			->whereDescription('Test des lieux du bourg')
			->update(['accountLabel' => $accountLabel]);

		$rename('2026-07-01', '4191', '4191AB12C');
		$rename('2026-07-02', '4191', '4191ZX9Q1');
		$rename('2026-07-03', '7011', '7011MARCEL');
		$rename('2026-07-03', '512', '512ABCDE');

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYear());
		$json = json_encode($payload);

		$customers = $payload['places'][TownSetting::PLACE_CUSTOMERS];

		$this->assertEquals(['419', '7011'], array_column($customers, 'account'), 'les clients sous leur collectif, le produit sous les chiffres de son numéro');
		$this->assertEquals(100.00, $customers[0]['in'][6], 'les deux avances de juillet font une ligne');
		$this->assertTrue(in_array('7011', array_column($payload['result']['accounts'], 'account'), TRUE), 'le produit sous ses chiffres');
		$this->assertTrue(in_array('512', array_column($payload['treasury']['accounts'], 'account'), TRUE), 'le compte de trésorerie sous les siens');
		$this->assertFalse(str_contains($json, 'AB12C') or str_contains($json, 'ZX9Q1') or str_contains($json, 'MARCEL') or str_contains($json, 'ABCDE'), 'aucune lettre d\'un numéro ne part');

	}

	public function testPayloadCarriesPlaces(): void {

		$this->createPiece('2026-03-10', [
			['512', \journal\Operation::DEBIT, 120.00, NULL],
			['701', \journal\Operation::CREDIT, 120.00, NULL],
		]);

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYear());

		$this->assertEquals(5, TownSetting::PAYLOAD_VERSION, 'la version ne monte que si une clé disparaît ou change de sens');
		$this->assertEquals([TownSetting::PLACE_CUSTOMERS], array_keys($payload['places']), 'les lieux descendent dans la charge');
		$this->assertTrue($payload['places'][TownSetting::PLACE_CUSTOMERS][0]['label'] !== '', 'un compte porte son intitulé');

	}

	/**
	 * L'étiquette des associés dit le solde de leur compte courant, lu dans la charge : l'apport de l'exploitant au 108 passe
	 * par le même lieu sans entrer dans la dette, une charge que paie un associé l'augmente sans argent. Rouge quand elle
	 * monte, vert quand elle baisse, un mois calme gardant le sens d'avant. Passée sous zéro, ce sont eux qui doivent.
	 */
	public function testAssociatesSayWhatIsOwedOnTheirCurrentAccount(): void {

		$this->createPiece('2026-02-02', [['512', \journal\Operation::DEBIT, 1000.00, NULL], ['108', \journal\Operation::CREDIT, 1000.00, NULL]]);
		$this->createPiece('2026-03-03', [['512', \journal\Operation::DEBIT, 5000.00, NULL], ['455', \journal\Operation::CREDIT, 5000.00, NULL]]);
		$this->createPiece('2026-05-05', [['6226', \journal\Operation::DEBIT, 2000.00, NULL], ['455', \journal\Operation::CREDIT, 2000.00, NULL]]);
		$this->createPiece('2026-07-07', [['512', \journal\Operation::CREDIT, 8000.00, NULL], ['455', \journal\Operation::DEBIT, 8000.00, NULL]]);

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYear());

		// Les mots de la page, que la scène complète : `getTexts()` est protégée, la page ne la lit que par `get()`
		$ui = new class extends TownUi {
			public function readTexts(\structure\Structure $eStructure, array $payload): array {
				return $this->getTexts($eStructure, $payload, new \Collection());
			}
		};

		$texts = $ui->readTexts(\structure\StructureLib::getById($this->eStructure['id']), $payload);

		$labels = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownFlows, TownLedger } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townLedger.js').', "utf8") + "; return { TownScene, TownFlows, TownLedger };")(document);

			const payload = '.json_encode($payload).';
			const treasury = { monthLength: TownScene.MONTH, months: payload.financialYear.months.length, coin: 100 };

			const scene = Object.assign(Object.create(TownScene.prototype), {
				flows: new TownFlows(payload.places, treasury, payload.balances),
				ledger: new TownLedger(payload.places, payload.balances, TownScene.MONTH, treasury.months),
				format: new Intl.NumberFormat("fr", { style: "currency", currency: "EUR", maximumFractionDigits: 0 }),
				texts: { associates: '.json_encode($texts['associates']).' }
			});

			// Le texte sans ses espaces insécables, et le sens
			const read = month => {
				const [amount, sense] = scene.readPlace("associates", (month + 1) * TownScene.MONTH - TownFlows.STOP, 0);
				return [amount.replace(/\\s/gu, " "), sense];
			};

			process.stdout.write(JSON.stringify({ february: read(1), march: read(2), may: read(4), july: read(6), august: read(7) }));
		');

		$this->assertEquals(['0 €', 0], $labels['february'], 'l\'apport de l\'exploitant au 108 ne doit rien : le montant seul, sans verbe ni couleur');
		$this->assertEquals(['dû 5 000 €', -1], $labels['march'], 'un apport au 455 est une dette qui monte, en rouge');
		$this->assertEquals(['dû 7 000 €', -1], $labels['may'], 'une charge payée par un associé l\'augmente sans argent');
		$this->assertEquals(['doivent 1 000 €', 1], $labels['july'], 'un remboursement qui passe la dette la retourne, en vert et sans signe');
		$this->assertEquals(['doivent 1 000 €', 1], $labels['august'], 'un mois calme garde le sens du dernier mouvement');

	}

	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve l\'étiquette des associés');

	}

}
?>
