<?php
namespace financialYear;

/**
 * `importFec step=tiers` donne aux à-nouveaux de tiers le tiers de la ligne qu'ils reportent.
 *
 * La reprise ouvre l'exercice qui suit le dernier FEC avant de classer les tiers que le cabinet nomme
 * par CompAuxLib. À l'engagement, l'ouverture reporte alors chaque ligne ouverte de 401 et de 411 en
 * un à-nouveau sans tiers, et le règlement de l'exercice ouvert, qui retrouve l'à-nouveau par son
 * compte, son tiers et sa pièce (LetteringLib::getOpeningKey()), ne le retrouvait plus une fois la
 * ligne d'origine rattachée sans lui.
 *
 * Le décor est celui que la reprise laisse : un import terminé qui conserve son FEC, les écritures
 * que treatImport() en a tirées, sans tiers, puis l'ouverture du produit. Les exercices sont posés
 * en 2096 et 2097, des années que le décor F1 ne porte pas, et la transaction les retire.
 *
 * Lancement : dev/test package=financialYear file=RepriseThirdParty
 */
class RepriseThirdPartyTest extends \account\AccountingTest {

	const HEADER = "JournalCode\tJournalLib\tEcritureNum\tEcritureDate\tCompteNum\tCompteLib\tCompAuxNum\tCompAuxLib\tPieceRef\tPieceDate\tEcritureLib\tDebit\tCredit\tEcritureLet\tDateLet\tValidDate\tMontantdevise\tIdevise";

	const LABEL_CUSTOMER = '41100000';
	const LABEL_SUPPLIER = '40100000';
	const LABEL_BANK = '51200000';
	const LABEL_PRODUCT = '70100000';
	const LABEL_CHARGE = '60100000';

	const NAME_COOPERATIVE = 'ZQXV ALPHA';
	const NAME_GARAGE = 'ZQXV BRAVO';
	const NAME_CUSTOMER = 'ZQXV CHARLIE';
	const NAME_CUSTOMER_OTHER = 'ZQXV DELTA';
	const NAME_EXCLUDED = 'A NOUVEAU';

	/**
	 * Les lignes du FEC de 2096 : écriture, date, date de pièce, compte, CompAuxLib, pièce, libellé, débit,
	 * crédit, date de lettrage.
	 *
	 * Les écritures 1 et 3 portent sur le 401 deux lignes que rien ne distingue hors leur tiers : celle
	 * de l'écriture 1 est lettrée avec son règlement et ne se reporte pas, celle de l'écriture 3 est
	 * ouverte. L'à-nouveau doit recevoir le tiers de la seconde.
	 *
	 * Les écritures 6 et 7 portent sur le 411 deux lignes ouvertes que seule leur date de pièce
	 * distingue, les écritures 8 et 9 sur le 401 deux lignes ouvertes que seule leur pièce distingue,
	 * les écritures 10 et 11 sur le 411 deux lignes ouvertes que seul leur libellé distingue. Dans les
	 * trois couples la plus récente est écrite la première : l'ouverture les reporte dans l'ordre des
	 * dates, à l'inverse du fichier.
	 *
	 * L'écriture 12 porte sur le 411 une ligne ouverte dont la structure a saisi la jumelle, avec son
	 * tiers, à une date antérieure (stage()) : l'ouverture reporte la saisie la première.
	 */
	const LINES = [
		['1', '20961110', '20961110', self::LABEL_CHARGE, '', 'A-1', 'Achat A-1', 60.0, 0.0, NULL],
		['1', '20961110', '20961110', self::LABEL_SUPPLIER, self::NAME_COOPERATIVE, 'A-1', 'Achat A-1', 0.0, 60.0, '2096-11-20'],
		['2', '20961120', '20961120', self::LABEL_SUPPLIER, self::NAME_COOPERATIVE, 'A-1', 'Règlement A-1', 60.0, 0.0, '2096-11-20'],
		['2', '20961120', '20961120', self::LABEL_BANK, '', 'A-1', 'Règlement A-1', 0.0, 60.0, NULL],
		['3', '20961110', '20961110', self::LABEL_CHARGE, '', 'A-1', 'Achat A-1', 60.0, 0.0, NULL],
		['3', '20961110', '20961110', self::LABEL_SUPPLIER, self::NAME_GARAGE, 'A-1', 'Achat A-1', 0.0, 60.0, NULL],
		['4', '20961205', '20961205', self::LABEL_CUSTOMER, self::NAME_CUSTOMER, 'F-1', 'Vente F-1', 120.0, 0.0, NULL],
		['4', '20961205', '20961205', self::LABEL_PRODUCT, '', 'F-1', 'Vente F-1', 0.0, 120.0, NULL],
		['5', '20961231', '20961231', self::LABEL_CHARGE, '', 'A-9', 'Solde repris', 30.0, 0.0, NULL],
		['5', '20961231', '20961231', self::LABEL_SUPPLIER, self::NAME_EXCLUDED, 'A-9', 'Solde repris', 0.0, 30.0, NULL],
		['6', '20961220', '20961220', self::LABEL_CUSTOMER, self::NAME_CUSTOMER, 'F-2', 'Vente F-2', 80.0, 0.0, NULL],
		['6', '20961220', '20961220', self::LABEL_PRODUCT, '', 'F-2', 'Vente F-2', 0.0, 80.0, NULL],
		['7', '20961210', '20961210', self::LABEL_CUSTOMER, self::NAME_CUSTOMER_OTHER, 'F-2', 'Vente F-2', 80.0, 0.0, NULL],
		['7', '20961210', '20961210', self::LABEL_PRODUCT, '', 'F-2', 'Vente F-2', 0.0, 80.0, NULL],
		['8', '20961218', '20961215', self::LABEL_CHARGE, '', 'A-5', 'Achat groupé', 25.0, 0.0, NULL],
		['8', '20961218', '20961215', self::LABEL_SUPPLIER, self::NAME_COOPERATIVE, 'A-5', 'Achat groupé', 0.0, 25.0, NULL],
		['9', '20961216', '20961215', self::LABEL_CHARGE, '', 'A-6', 'Achat groupé', 25.0, 0.0, NULL],
		['9', '20961216', '20961215', self::LABEL_SUPPLIER, self::NAME_GARAGE, 'A-6', 'Achat groupé', 0.0, 25.0, NULL],
		['10', '20961224', '20961222', self::LABEL_CUSTOMER, self::NAME_CUSTOMER, 'F-3', 'Vente F-3 lot 1', 40.0, 0.0, NULL],
		['10', '20961224', '20961222', self::LABEL_PRODUCT, '', 'F-3', 'Vente F-3 lot 1', 0.0, 40.0, NULL],
		['11', '20961223', '20961222', self::LABEL_CUSTOMER, self::NAME_CUSTOMER_OTHER, 'F-3', 'Vente F-3 lot 2', 40.0, 0.0, NULL],
		['11', '20961223', '20961222', self::LABEL_PRODUCT, '', 'F-3', 'Vente F-3 lot 2', 0.0, 40.0, NULL],
		['12', '20961228', '20961226', self::LABEL_CUSTOMER, self::NAME_CUSTOMER_OTHER, 'F-4', 'Vente F-4', 70.0, 0.0, NULL],
		['12', '20961228', '20961226', self::LABEL_PRODUCT, '', 'F-4', 'Vente F-4', 0.0, 70.0, NULL],
	];

	/** Le FEC de 2097 : l'à-nouveau par lequel le cabinet reporte lui-même la vente F-1, tiers nommé. */
	const LINES_NEXT = [
		['1', '20970101', '20961205', self::LABEL_CUSTOMER, self::NAME_CUSTOMER, 'F-1', 'Vente F-1', 120.0, 0.0, NULL],
		['1', '20970101', '20961205', self::LABEL_BANK, '', 'F-1', 'Vente F-1', 0.0, 120.0, NULL],
	];

	private \user\User $eUser;
	private \thirdParty\ThirdParty $eThirdPartyTyped;
	private string $path;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$this->eThirdPartyTyped = new \thirdParty\ThirdParty(['name' => 'TEST saisie']);
		\thirdParty\ThirdPartyLib::create($this->eThirdPartyTyped);

		$this->path = tempnam(sys_get_temp_dir(), 'reprise-tiers-');

		file_put_contents($this->path, json_encode([
			'exclure' => [self::NAME_EXCLUDED],
			'alias' => [],
			'tiers' => [self::NAME_COOPERATIVE, self::NAME_GARAGE, self::NAME_CUSTOMER, self::NAME_CUSTOMER_OTHER],
		]));

	}

	public function tearDown(): void {

		unlink($this->path);

		parent::tearDown();

	}

	/**
	 * Les deux exercices, l'import terminé de 2096 et ses écritures, et une vente saisie par la
	 * structure avec son tiers. Le test ouvre ensuite 2097, par le produit ou par un second FEC.
	 */
	private function stage(string $accountingType): array {

		$cFinancialYear = new \Collection();

		foreach([2096 => FinancialYear::ACCRUAL, 2097 => $accountingType] as $year => $type) {

			$cFinancialYear[$year] = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => $type,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			], origin: 'onboarding');

		}

		$eFinancialYearPrevious = $cFinancialYear[2096];

		$this->import($eFinancialYearPrevious, self::LINES, isOpening: FALSE);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		$this->line($eFinancialYearPrevious, $hash, self::LABEL_CUSTOMER, '2096-12-10', '2096-12-10', 'F-7', 'Vente F-7', \journal\Operation::DEBIT, 50.0, $this->eThirdPartyTyped, NULL, FALSE);
		$this->line($eFinancialYearPrevious, $hash, self::LABEL_PRODUCT, '2096-12-10', '2096-12-10', 'F-7', 'Vente F-7', \journal\Operation::CREDIT, 50.0, new \thirdParty\ThirdParty(), NULL, FALSE);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		$this->line($eFinancialYearPrevious, $hash, self::LABEL_CUSTOMER, '2096-12-27', '2096-12-26', 'F-4', 'Vente F-4', \journal\Operation::DEBIT, 70.0, $this->eThirdPartyTyped, NULL, FALSE);
		$this->line($eFinancialYearPrevious, $hash, self::LABEL_PRODUCT, '2096-12-27', '2096-12-26', 'F-4', 'Vente F-4', \journal\Operation::CREDIT, 70.0, new \thirdParty\ThirdParty(), NULL, FALSE);

		return [$eFinancialYearPrevious, $cFinancialYear[2097]];

	}

	/**
	 * Un import terminé qui conserve son FEC, et les écritures que treatImport() en a tirées : sans
	 * tiers, sous un hash d'import FEC par écriture, avec les lettres que le fichier porte.
	 *
	 * Import et écritures par le modèle et non par les Lib : c'est cet état laissé par l'import qu'on pose
	 * ici, et build() n'aurait vérifié que des valeurs que le décor fixe lui-même.
	 */
	private function import(FinancialYear $eFinancialYear, array $rows, bool $isOpening): void {

		$money = fn(float $value) => number_format($value, 2, ',', '');
		$toDate = fn(string $date) => substr($date, 0, 4).'-'.substr($date, 4, 2).'-'.substr($date, 6, 2);

		$lines = [self::HEADER];
		$hashes = [];

		foreach($rows as [$number, $date, $documentDate, $accountLabel, $auxiliaryLabel, $document, $description, $debit, $credit, $letteredAt]) {

			$lines[] = implode("\t", ['AC', 'Achats', $number, $date, $accountLabel, 'Compte', '', $auxiliaryLabel, $document, $documentDate, $description, $money($debit), $money($credit), $letteredAt === NULL ? '' : 'AA', $letteredAt === NULL ? '' : str_replace('-', '', $letteredAt), '', '', '']);

			$hashes[$number] ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

			$this->line($eFinancialYear, $hashes[$number], $accountLabel, $toDate($date), $toDate($documentDate), $document, $description, $debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, max($debit, $credit), new \thirdParty\ThirdParty(), $letteredAt, $isOpening);

		}

		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'financialYearStatus' => Import::CLOSED,
			'filename' => '123456789FEC'.substr($eFinancialYear['endDate'], 0, 4).'1231.txt',
			'status' => Import::DONE,
			'content' => implode("\r\n", $lines)."\r\n",
			'rules' => [],
			'createdBy' => $this->eUser,
		]);

		Import::model()->insert($eImport);

	}

	private function line(FinancialYear $eFinancialYear, string $hash, string $accountLabel, string $date, string $documentDate, string $document, string $description, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, ?string $letteredAt, bool $isOpening): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty,
			'date' => $date,
			'description' => $description,
			'document' => $document,
			'documentDate' => $documentDate,
			'amount' => $amount,
			'type' => $type,
			'number' => 4242,
			'lettering' => $letteredAt === NULL ? NULL : 'AA',
			'letteredAt' => $letteredAt,
			'isOpening' => $isOpening,
			'hash' => $hash,
			'createdBy' => $this->eUser,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/** Le compte rendu de l'étape, ou le message du refus en dernière ligne. */
	private function tiers(bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::tiers($this->eStructure, ['tiers' => $this->path], $write, $out);
		} catch(\Exception $e) {
			$lines[] = 'REFUS '.$e->getMessage();
		}

		return $lines;

	}

	/**
	 * Le nom du tiers de chaque ligne ouverte de 401, de 404 et de 411 de l'exercice, par pièce, date de pièce
	 * et libellé, NULL sans tiers. Des lignes jumelles rendent la liste triée de leurs noms.
	 */
	private function getThirdPartyNames(FinancialYear $eFinancialYear, bool $isOpening): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'document', 'documentDate', 'description', 'thirdParty' => ['name']])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening($isOpening)
			->whereLetteredAt(NULL)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->sort(['document' => SORT_ASC, 'documentDate' => SORT_ASC, 'description' => SORT_ASC])
			->getCollection();

		$names = [];

		foreach($cOperation as $eOperation) {
			$names[$eOperation['document'].' du '.$eOperation['documentDate'].' '.$eOperation['description']][] = $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['name'];
		}

		foreach($names as $line => $list) {
			sort($list);
			$names[$line] = count($list) === 1 ? $list[0] : $list;
		}

		return $names;

	}

	/** Les clés de report des lignes de 401, de 404 et de 411 de l'exercice, triées. */
	private function getOpeningKeys(FinancialYear $eFinancialYear, bool $isOpening): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'document', 'thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening($isOpening)
			->whereLetteredAt(NULL)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->getCollection();

		$keys = [];

		foreach($cOperation as $eOperation) {
			$keys[] = \journal\LetteringLib::getOpeningKey($eOperation);
		}

		sort($keys);

		return $keys;

	}

	public function testOpeningLinesReceiveTheThirdPartyOfTheirSource(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(FinancialYear::ACCRUAL);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$expectedBefore = [
			'A-1 du 2096-11-10 Achat A-1' => NULL,
			'A-5 du 2096-12-15 Achat groupé' => NULL,
			'A-6 du 2096-12-15 Achat groupé' => NULL,
			'A-9 du 2096-12-31 Solde repris' => NULL,
			'F-1 du 2096-12-05 Vente F-1' => NULL,
			'F-2 du 2096-12-10 Vente F-2' => NULL,
			'F-2 du 2096-12-20 Vente F-2' => NULL,
			'F-3 du 2096-12-22 Vente F-3 lot 1' => NULL,
			'F-3 du 2096-12-22 Vente F-3 lot 2' => NULL,
			'F-4 du 2096-12-26 Vente F-4' => [NULL, 'TEST saisie'],
			'F-7 du 2096-12-10 Vente F-7' => 'TEST saisie',
		];

		$this->assertEquals($expectedBefore, $this->getThirdPartyNames($eFinancialYear, TRUE), 'l\'ouverture reporte les lignes ouvertes du FEC sans tiers, et la vente saisie avec le sien');

		$lines = $this->tiers(FALSE);

		$this->assertEquals(1, count(array_filter($lines, fn(string $line) => str_contains($line, '9 à-nouveau(x) de tiers en '.$eFinancialYear->getLabel().', exercice ouvert'))), 'à blanc, l\'étape annonce les neuf à-nouveaux qui reçoivent un tiers, et l\'état de leur exercice : '.implode(' / ', $lines));
		$this->assertEquals($expectedBefore, $this->getThirdPartyNames($eFinancialYear, TRUE), 'à blanc, aucun à-nouveau ne change');

		$lines = $this->tiers(TRUE);

		$this->assertEquals('Tiers écrits.', end($lines), 'l\'étape écrit : '.implode(' / ', $lines));

		$expected = [
			'A-1 du 2096-11-10 Achat A-1' => self::NAME_GARAGE,
			'A-5 du 2096-12-15 Achat groupé' => self::NAME_COOPERATIVE,
			'A-6 du 2096-12-15 Achat groupé' => self::NAME_GARAGE,
			'A-9 du 2096-12-31 Solde repris' => NULL,
			'F-1 du 2096-12-05 Vente F-1' => self::NAME_CUSTOMER,
			'F-2 du 2096-12-10 Vente F-2' => self::NAME_CUSTOMER_OTHER,
			'F-2 du 2096-12-20 Vente F-2' => self::NAME_CUSTOMER,
			'F-3 du 2096-12-22 Vente F-3 lot 1' => self::NAME_CUSTOMER,
			'F-3 du 2096-12-22 Vente F-3 lot 2' => self::NAME_CUSTOMER_OTHER,
			'F-4 du 2096-12-26 Vente F-4' => ['TEST saisie', self::NAME_CUSTOMER_OTHER],
			'F-7 du 2096-12-10 Vente F-7' => 'TEST saisie',
		];

		$this->assertEquals($expected, $this->getThirdPartyNames($eFinancialYear, TRUE), 'chaque à-nouveau porte le tiers de sa ligne d\'origine, celui d\'un libellé exclu reste sans tiers');
		$this->assertEquals($expected, $this->getThirdPartyNames($eFinancialYearPrevious, FALSE), 'les lignes ouvertes de l\'exercice repris portent les mêmes tiers');
		$this->assertEquals($this->getOpeningKeys($eFinancialYearPrevious, FALSE), $this->getOpeningKeys($eFinancialYear, TRUE), 'chaque ligne ouverte retrouve son à-nouveau par sa clé de report');
		$this->assertEquals($this->getBookBalances($eFinancialYear), $this->getBalanceSheetBalances($eFinancialYear), 'le bilan de l\'exercice ouvert rend, par compte et par tiers, les soldes des livres');

		$lines = $this->tiers(TRUE);

		$this->assertEquals(1, count(array_filter($lines, fn(string $line) => str_contains($line, 'rattachées : 0 '))), 'relancée, l\'étape ne rattache plus rien : '.implode(' / ', $lines));
		$this->assertEquals($expected, $this->getThirdPartyNames($eFinancialYear, TRUE), 'relancée, l\'étape laisse les à-nouveaux tels quels');

	}

	/** En trésorerie, l'ouverture reporte un solde par compte, qui ne recopie aucune ligne et ne reçoit donc aucun tiers. */
	public function testCashOpeningKeepsItsGroupedLines(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(FinancialYear::CASH);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$cOperationBefore = \journal\Operation::model()
			->select(['id', 'accountLabel', 'thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->getCollection();

		$lines = $this->tiers(TRUE);

		$this->assertEquals('Tiers écrits.', end($lines), 'l\'étape écrit : '.implode(' / ', $lines));
		$this->assertEquals(0, count(array_filter($lines, fn(string $line) => str_contains($line, 'à-nouveau(x) de tiers'))), 'aucun à-nouveau de tiers n\'est annoncé : '.implode(' / ', $lines));

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->getCollection();

		$this->assertEquals($cOperationBefore->count(), $cOperation->count(), 'le nombre d\'à-nouveaux ne change pas');
		$this->assertEquals(0, $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->notEmpty())->count(), 'aucun à-nouveau groupé ne reçoit de tiers');

	}

	/**
	 * Un à-nouveau apporté par le FEC de l'exercice suivant se classe par sa propre ligne, comme toute
	 * écriture d'un import : il ne se rattache pas une seconde fois par la ligne qu'il reporte.
	 */
	public function testOpeningLineOfAFecIsAttachedOnce(): void {

		[, $eFinancialYear] = $this->stage(FinancialYear::ACCRUAL);

		$this->import($eFinancialYear, self::LINES_NEXT, isOpening: TRUE);

		$lines = $this->tiers(TRUE);

		$this->assertEquals('Tiers écrits.', end($lines), 'l\'étape écrit : '.implode(' / ', $lines));

		$attached = \journal\Operation::model()
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->whereThirdParty('!=', NULL)
			->count();

		$this->assertEquals(1, count(array_filter($lines, fn(string $line) => str_contains($line, 'rattachées : '.$attached.' '))), 'le compte rendu annonce les '.$attached.' écritures qui portent un tiers, chacune une fois : '.implode(' / ', $lines));
		$this->assertEquals([self::NAME_CUSTOMER], array_values($this->getThirdPartyNames($eFinancialYear, TRUE)), 'l\'à-nouveau du FEC porte le tiers que sa ligne nomme');

	}

	/** Les soldes de 401, de 404 et de 411 de l'exercice aux livres, débit moins crédit, par compte et par id de tiers, 0 sans tiers. */
	private function getBookBalances(FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel', 'thirdParty',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->group(['accountLabel', 'thirdParty'])
			->getCollection();

		return $this->getBalances($cOperation);

	}

	/** Les mêmes soldes tels que le bilan les rend (BalanceSheetLib::getSupplierCustomerBalances()), qui lit aussi les autres comptes 40 et 41 : le décor n'en porte aucun. */
	private function getBalanceSheetBalances(FinancialYear $eFinancialYear): array {

		return $this->getBalances(\overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear));

	}

	private function getBalances(\Collection $cOperation): array {

		$balances = [];

		foreach($cOperation as $eOperation) {

			if(round($eOperation['amount'], 2) !== 0.0) {
				$balances[$eOperation['accountLabel'].'-'.($eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'])] = round($eOperation['amount'], 2);
			}

		}

		ksort($balances);

		return $balances;

	}

	/**
	 * L'état que laisse une reprise jouée avant que l'étape ne nomme les à-nouveaux : les lignes du
	 * FEC portent leur tiers, leurs à-nouveaux n'en portent pas. Relancée, l'étape les rattache.
	 */
	public function testRelaunchAttachesOpeningLinesLeftWithoutThirdParty(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(FinancialYear::ACCRUAL);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$this->tiers(TRUE);

		$expected = $this->getThirdPartyNames($eFinancialYear, TRUE);

		// Par le modèle : c'est l'état d'une base reprise avant ce correctif qu'on pose, que rien du produit n'écrit plus.
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereThirdParty('!=', $this->eThirdPartyTyped)
			->update(['thirdParty' => NULL]);

		$this->assertEquals(2, count(array_filter(array_merge(...array_map(fn($names) => (array)$names, array_values($this->getThirdPartyNames($eFinancialYear, TRUE)))))), 'seuls les deux à-nouveaux des lignes saisies gardent leur tiers');

		$lines = $this->tiers(TRUE);

		$this->assertEquals('Tiers écrits.', end($lines), 'l\'étape écrit : '.implode(' / ', $lines));
		$this->assertEquals($expected, $this->getThirdPartyNames($eFinancialYear, TRUE), 'chaque à-nouveau retrouve le tiers de sa ligne');
		$this->assertEquals($this->getOpeningKeys($eFinancialYearPrevious, FALSE), $this->getOpeningKeys($eFinancialYear, TRUE), 'chaque ligne ouverte retrouve son à-nouveau par sa clé de report');

	}

}
