<?php
namespace financialYear;

/**
 * Les à-nouveaux détaillés des comptes de tiers (bout 34 de l'étude de la comptabilité à
 * l'engagement, D20).
 *
 * À l'ouverture d'un exercice à l'engagement, derrière la porte, le 411, le 401 et le 404 ne se
 * reportent plus en un solde par compte mais ligne par ligne non lettrée de l'exercice clos, avec
 * le tiers, la pièce, la date de pièce et le libellé d'origine. Les autres comptes gardent leur
 * ligne groupée, l'écran d'ouverture aussi, et le total par compte ne bouge pas d'un centime. Ce
 * détail est ce qui permet au règlement de l'exercice ouvert de se lettrer avec la ligne reportée,
 * et aux comptes de tiers de lire l'ancienneté d'origine.
 *
 * Décor posé à des années lointaines, comme OpeningReversalTenue : la structure de référence
 * occupe les années courantes, et la transaction du harnais est annulée après chaque test. Chaque
 * tour de matrice avance de quatre ans pour ne pas recouper le précédent.
 *
 * Lancement : dev/test package=financialYear file=OpeningThirdPartyDetail
 */
class OpeningThirdPartyDetailTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	const LABEL_CUSTOMER = '41100000';
	const LABEL_SUPPLIER = '40100000';
	const LABEL_BANK = '51200000';
	const LABEL_PRODUCT = '70100000';
	const LABEL_CHARGE = '60100000';

	/** Le solde du 411 du décor : 120 + 100 - 40 + 80 - 80 + 30. */
	const CUSTOMER_BALANCE = 210.00;

	private \user\User $eUser;
	private \thirdParty\ThirdParty $eThirdPartyCustomer;
	private \thirdParty\ThirdParty $eThirdPartySupplier;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$this->eThirdPartyCustomer = new \thirdParty\ThirdParty(['name' => 'TEST AN client']);
		$this->eThirdPartySupplier = new \thirdParty\ThirdParty(['name' => 'TEST AN fournisseur']);

		\thirdParty\ThirdPartyLib::create($this->eThirdPartyCustomer);
		\thirdParty\ThirdPartyLib::create($this->eThirdPartySupplier);

	}

	/**
	 * Les quatre régimes, et pour la tenue complète les quatre couples de types : seul l'exercice
	 * ouvert à l'engagement détaille, quelle que soit la tenue de l'exercice clos. Le livre des
	 * recettes n'ouvre pas.
	 */
	public function testAccrualOpeningReportsThirdPartiesLineByLine(): void {

		$year = 1850;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$couples = match($accountingMode) {
				FinancialYear::ACCOUNTING => [
					[FinancialYear::ACCRUAL, FinancialYear::ACCRUAL],
					[FinancialYear::CASH, FinancialYear::ACCRUAL],
					[FinancialYear::ACCRUAL, FinancialYear::CASH],
					[FinancialYear::CASH, FinancialYear::CASH],
				],
				FinancialYear::CASH_RECEIPTS => [[FinancialYear::CASH, FinancialYear::CASH]],
			};

			foreach($couples as [$accountingTypePrevious, $accountingType]) {

				$label = $accountingMode.' / '.$accountingTypePrevious.' puis '.$accountingType.', hasVat '.(int)$hasVat;

				// Une lettre n'existe qu'à l'engagement : un exercice clos en trésorerie n'en porte aucune.
				[$eFinancialYearPrevious, $eFinancialYear] = $this->stage($year, $accountingMode, $accountingTypePrevious, $accountingType, withLettering: ($accountingTypePrevious === FinancialYear::ACCRUAL));

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {

					$refused = FALSE;

					try {
						OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);
					} catch(\NotExpectedAction) {
						$refused = TRUE;
					}

					$this->assertTrue($refused, $label.' : le livre des recettes n\'ouvre pas');

				} else {

					OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

					$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYear), $label.' : l\'exercice ouvert est équilibré');

					$cOperationCustomer = $this->getOpeningLines($eFinancialYear, self::LABEL_CUSTOMER);
					$cOperationSupplier = $this->getOpeningLines($eFinancialYear, self::LABEL_SUPPLIER);
					$cOperationBank = $this->getOpeningLines($eFinancialYear, self::LABEL_BANK);

					$this->assertEquals(self::CUSTOMER_BALANCE, $this->sum($cOperationCustomer), $label.' : le 411 reporte le solde de l\'exercice clos au centime');
					$this->assertEquals(-60.00, $this->sum($cOperationSupplier), $label.' : le 401 reporte le solde de l\'exercice clos au centime');
					$this->assertEquals(1, count($cOperationBank), $label.' : la banque garde une ligne par compte');
					$this->assertTrue($cOperationBank->first()['thirdParty']->empty(), $label.' : la ligne groupée ne porte pas de tiers');

					if($eFinancialYear->isAccrualEnabled()) {
						$this->assertDetailed($label, $eFinancialYearPrevious, $eFinancialYear, $cOperationCustomer, $cOperationSupplier, withLettering: ($accountingTypePrevious === FinancialYear::ACCRUAL));
					} else {
						$this->assertGrouped($label, $eFinancialYearPrevious, $cOperationCustomer, $cOperationSupplier);
					}

					// L'écran d'ouverture lit getRetainedEarningsToWrite(), comme open() : il annonce
					// exactement les lignes écrites, détaillées ou groupées selon la tenue.
					$cOperationScreen = OpeningLib::getRetainedEarningsToWrite($eFinancialYearPrevious, $eFinancialYear, '')
						->find(fn(\journal\Operation $eOperation) => $eOperation['accountLabel'] === self::LABEL_CUSTOMER);

					$this->assertEquals($this->describe($cOperationCustomer), $this->describe($cOperationScreen), $label.' : l\'écran d\'ouverture annonce exactement les lignes du 411 que l\'ouverture a écrites');

					// La reprise d'un FEC garde une ligne par compte, sans lettre à lire
					$cOperationFec = OpeningLib::getRetainedEarnings($eFinancialYearPrevious, $eFinancialYear, '')
						->find(fn(\journal\Operation $eOperation) => $eOperation['accountLabel'] === self::LABEL_CUSTOMER);

					$this->assertEquals(1, $cOperationFec->count(), $label.' : la reprise d\'un FEC garde une ligne pour le 411');
					$this->assertEquals(self::CUSTOMER_BALANCE, $cOperationFec->first()['amount'], $label.' : et elle porte le solde');

				}

				$this->clean($eFinancialYearPrevious, $eFinancialYear);

				$year += 4;

			}

		});

		$this->assertEquals(1850 + 10 * 4, $year, '2 tenues × 2 assujettissements, quatre couples pour la tenue complète : 10 tours');

	}

	/**
	 * Un règlement de l'exercice ouvert se lettre avec la ligne reportée, automatiquement, par le
	 * compte, le tiers et la pièce qu'elle a gardés. La ligne de l'exercice clos, elle, reste sans
	 * lettre : la lettre se pose par exercice.
	 */
	public function testSettlementLettersTheReportedLine(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(1950, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL, FinancialYear::ACCRUAL, withLettering: TRUE);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$hashes = $this->getHashesByDocument($eFinancialYearPrevious);

		// F-1, réglée en une fois
		$hashSettlement = $this->settle($eFinancialYear, 'F-1', 120.00, $this->eThirdPartyCustomer, '1951-02-10');

		$letterings = \journal\LetteringLib::letterSettled($eFinancialYear, [$hashes['F-1'], $hashSettlement]);

		$this->assertEquals(1, count($letterings), 'F-1 : une lettre posée');

		$cOperationLettered = $this->getLettered($eFinancialYear, $letterings[0]);

		$this->assertEquals(2, $cOperationLettered->count(), 'F-1 : la ligne reportée et le règlement portent la lettre');
		$this->assertEquals([TRUE, FALSE], $cOperationLettered->getColumn('isOpening'), 'F-1 : dans l\'ordre des dates, l\'à-nouveau puis le règlement');
		$this->assertEquals(['F-1', 'F-1'], $cOperationLettered->getColumn('document'), 'F-1 : les deux lignes portent la pièce');
		$this->assertEquals(['1951-02-10', '1951-02-10'], $cOperationLettered->getColumn('letteredAt'), 'F-1 : la lettre est datée du règlement');

		$eOperationPrevious = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash($hashes['F-1'])
			->whereAccountLabel(self::LABEL_CUSTOMER)
			->get();

		$this->assertEquals(NULL, $eOperationPrevious['lettering'], 'F-1 : la ligne de l\'exercice clos reste sans lettre');

		// F-2, réglée pour partie dans l'exercice clos, le reste dans l'exercice ouvert
		$hashSettlement = $this->settle($eFinancialYear, 'F-2', 60.00, $this->eThirdPartyCustomer, '1951-03-05');

		$letterings = \journal\LetteringLib::letterSettled($eFinancialYear, [$hashes['F-2'], $hashSettlement, $hashes['F-2-acompte']]);

		$this->assertEquals(1, count($letterings), 'F-2 : une lettre posée');
		$this->assertEquals(3, $this->getLettered($eFinancialYear, $letterings[0])->count(), 'F-2 : la facture reportée, l\'acompte reporté et le solde portent la lettre');

		// F-4, sans tiers : la ligne reportée se retrouve par son compte et sa pièce
		$hashSettlement = $this->settle($eFinancialYear, 'F-4', 30.00, new \thirdParty\ThirdParty(), '1951-03-20');

		$letterings = \journal\LetteringLib::letterSettled($eFinancialYear, [$hashes['F-4'], $hashSettlement]);

		$this->assertEquals(1, count($letterings), 'F-4 : une lettre posée sans tiers');
		$this->assertEquals(2, $this->getLettered($eFinancialYear, $letterings[0])->count(), 'F-4 : la ligne reportée et le règlement');

		// A-1, réglée pour partie : la ligne reportée et le règlement forment un groupe partiel
		$hashSettlement = $this->settle($eFinancialYear, 'A-1', 10.00, $this->eThirdPartySupplier, '1951-04-01', isPurchase: TRUE);

		$letterings = \journal\LetteringLib::letterSettled($eFinancialYear, [$hashes['A-1'], $hashSettlement]);

		$this->assertEquals([1, TRUE], [count($letterings), \journal\LetteringLib::isPartial($letterings[0])], 'A-1 : un règlement partiel pose une lettre partielle');
		$cOperationPartial = $this->getLettered($eFinancialYear, $letterings[0]);

		$this->assertEquals([2, 0], [$cOperationPartial->count(), $cOperationPartial->find(fn(\journal\Operation $eOperation) => $eOperation['letteredAt'] !== NULL)->count()], 'A-1 : sur la ligne reportée et le règlement, sans date');

		$this->clean($eFinancialYearPrevious, $eFinancialYear);

	}

	/**
	 * Un règlement de janvier importé avant la clôture de décembre n'a trouvé aucun à-nouveau : c'est
	 * l'ouverture qui le lettre avec la ligne reportée, une pièce par groupe (LetteringLib::letterOpening()).
	 * Le décor règle F-1 en entier, A-1 pour partie, F-4 sans tiers, et le reste de F-2 par une ligne
	 * déjà réunie à la main, qui garde son groupe.
	 */
	public function testSettlementBeforeOpeningIsLetteredAtOpening(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(1990, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL, FinancialYear::ACCRUAL, withLettering: TRUE);

		$this->settle($eFinancialYear, 'F-1', 120.00, $this->eThirdPartyCustomer, '1991-01-10');
		$this->settle($eFinancialYear, 'A-1', 10.00, $this->eThirdPartySupplier, '1991-01-12', isPurchase: TRUE);
		$this->settle($eFinancialYear, 'F-4', 30.00, new \thirdParty\ThirdParty(), '1991-01-14');

		$this->piece($eFinancialYear, 'F-2', '1991-01-16', 'Règlement F-2', [
			[self::LABEL_BANK, \journal\Operation::DEBIT, 60.00, new \thirdParty\ThirdParty()],
			[self::LABEL_CUSTOMER, \journal\Operation::CREDIT, 60.00, $this->eThirdPartyCustomer, 'ac'],
		]);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$byDocument = [];

		foreach(\journal\Operation::model()
			->select(['document', 'accountLabel', 'isOpening', 'lettering', 'letteredAt'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('IN', [self::LABEL_CUSTOMER, self::LABEL_SUPPLIER])
			->sort(['isOpening' => SORT_DESC, 'id' => SORT_ASC])
			->getCollection() as $eOperation) {
			$byDocument[$eOperation['document']][] = [$eOperation['isOpening'], $eOperation['lettering'], $eOperation['letteredAt']];
		}

		$lettering = $byDocument['F-1'][0][1];

		$this->assertTrue($lettering !== NULL and \journal\LetteringLib::isPartial($lettering) === FALSE, 'F-1 : la ligne reportée reçoit une lettre soldée');
		$this->assertEquals([[TRUE, $lettering, '1991-01-10'], [FALSE, $lettering, '1991-01-10']], $byDocument['F-1'], 'F-1 : avec son règlement de janvier, datée du règlement');

		$lettering = $byDocument['A-1'][0][1];

		$this->assertTrue($lettering !== NULL and \journal\LetteringLib::isPartial($lettering), 'A-1 : réglée pour partie, la lettre est partielle');
		$this->assertEquals([[TRUE, $lettering, NULL], [FALSE, $lettering, NULL]], $byDocument['A-1'], 'A-1 : sur la ligne reportée et le règlement, sans date');

		$lettering = $byDocument['F-4'][0][1];

		$this->assertTrue($lettering !== NULL, 'F-4 : sans tiers, la ligne reportée reçoit une lettre');
		$this->assertEquals([[TRUE, $lettering, '1991-01-14'], [FALSE, $lettering, '1991-01-14']], $byDocument['F-4'], 'F-4 : avec son règlement, par le compte et la pièce');

		$this->assertEquals([[TRUE, NULL, NULL], [TRUE, NULL, NULL], [FALSE, 'ac', NULL]], $byDocument['F-2'], 'F-2 : la ligne déjà réunie garde son groupe, les à-nouveaux restent ouverts');

		$this->assertEquals(3, count(array_unique([$byDocument['F-1'][0][1], $byDocument['A-1'][0][1], $byDocument['F-4'][0][1]])), 'une lettre par pièce');

		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereAccountLabel(self::LABEL_BANK)->where('lettering IS NOT NULL')->count(), 'la banque n\'est pas lettrée');

		$this->clean($eFinancialYearPrevious, $eFinancialYear);

	}

	/** Les comptes de tiers lisent l'ancienneté d'une ligne reportée depuis sa date de pièce, pas depuis le premier jour de l'exercice. */
	public function testAgesReadTheReportedDocumentDate(): void {

		[$eFinancialYearPrevious, $eFinancialYear] = $this->stage(1970, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL, FinancialYear::ACCRUAL, withLettering: TRUE);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, []);

		$rows = \journal\ThirdPartyBalanceLib::getByFinancialYear($eFinancialYear, \journal\ThirdPartyBalanceLib::CUSTOMER, '1971-03-15', withAges: TRUE);

		$row = $rows['thirdParty-'.$this->eThirdPartyCustomer['id']];

		$this->assertEquals(180.00, $row['balance'], 'le client doit F-1 et le reste de F-2');
		// F-1 du 15/11 : 120 jours ; F-2 du 20/12 : 85 jours, dont l'acompte
		$this->assertEquals([0.0, 0.0, 0.0, 60.0, 120.0], $row['ages'], 'F-1 dans la tranche ouverte, le reste de F-2 entre 61 et 90 jours');

		$rowAccount = $rows['account-'.self::LABEL_CUSTOMER];

		$this->assertEquals([0.0, 0.0, 0.0, 30.0, 0.0], $rowAccount['ages'], 'F-4 du 31/12, sans tiers, entre 61 et 90 jours');

		$this->clean($eFinancialYearPrevious, $eFinancialYear);

	}

	/**
	 * Deux exercices consécutifs, le premier portant sur ses comptes de tiers : une facture client
	 * F-1 non réglée, une F-2 réglée pour partie, une F-3 réglée et lettrée, une F-4 sans tiers, et
	 * une facture fournisseur A-1 non réglée. Au livre des recettes, build() impose le micro-BA et
	 * la trésorerie ; ailleurs le réel simplifié garde le type posté.
	 */
	private function stage(int $year, string $accountingMode, string $accountingTypePrevious, string $accountingType, bool $withLettering): array {

		$taxSystem = match($accountingMode) {
			FinancialYear::ACCOUNTING => FinancialYear::BA_REEL_SIMPLIFIE,
			FinancialYear::CASH_RECEIPTS => FinancialYear::MICRO_BA,
		};

		$cFinancialYear = new \Collection();

		foreach([$year => $accountingTypePrevious, $year + 1 => $accountingType] as $y => $type) {

			$cFinancialYear[$y] = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $y.'-01-01',
				'endDate' => $y.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => $accountingMode,
				'accountingType' => $type,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

		}

		$eFinancialYear = $cFinancialYear[$year];
		$eThirdPartyCustomer = $this->eThirdPartyCustomer;
		$eThirdPartySupplier = $this->eThirdPartySupplier;
		$none = new \thirdParty\ThirdParty();

		$lettering = $withLettering ? 'AA' : NULL;
		$letteredAt = $withLettering ? $year.'-12-05' : NULL;

		// La facture F-2 et son acompte forment un groupe partiel : en minuscules, sans date
		$letteringPartial = $withLettering ? 'ab' : NULL;

		$this->piece($eFinancialYear, 'F-1', $year.'-11-15', 'Facture F-1', [
			[self::LABEL_CUSTOMER, \journal\Operation::DEBIT, 120.00, $eThirdPartyCustomer],
			[self::LABEL_PRODUCT, \journal\Operation::CREDIT, 120.00, $none],
		]);

		$this->piece($eFinancialYear, 'F-2', $year.'-12-20', 'Facture F-2', [
			[self::LABEL_CUSTOMER, \journal\Operation::DEBIT, 100.00, $eThirdPartyCustomer, $letteringPartial],
			[self::LABEL_PRODUCT, \journal\Operation::CREDIT, 100.00, $none],
		]);

		$this->piece($eFinancialYear, 'F-2', $year.'-12-20', 'Acompte F-2', [
			[self::LABEL_BANK, \journal\Operation::DEBIT, 40.00, $none],
			[self::LABEL_CUSTOMER, \journal\Operation::CREDIT, 40.00, $eThirdPartyCustomer, $letteringPartial],
		], date: $year.'-12-28', key: 'F-2-acompte');

		$this->piece($eFinancialYear, 'F-3', $year.'-12-01', 'Facture F-3', [
			[self::LABEL_CUSTOMER, \journal\Operation::DEBIT, 80.00, $eThirdPartyCustomer, $lettering, $letteredAt],
			[self::LABEL_PRODUCT, \journal\Operation::CREDIT, 80.00, $none],
		]);

		$this->piece($eFinancialYear, 'F-3', $year.'-12-01', 'Règlement F-3', [
			[self::LABEL_BANK, \journal\Operation::DEBIT, 80.00, $none],
			[self::LABEL_CUSTOMER, \journal\Operation::CREDIT, 80.00, $eThirdPartyCustomer, $lettering, $letteredAt],
		], date: $year.'-12-05', key: 'F-3-reglement');

		$this->piece($eFinancialYear, 'F-4', $year.'-12-31', 'Facture F-4 sans tiers', [
			[self::LABEL_CUSTOMER, \journal\Operation::DEBIT, 30.00, $none],
			[self::LABEL_PRODUCT, \journal\Operation::CREDIT, 30.00, $none],
		]);

		$this->piece($eFinancialYear, 'A-1', $year.'-12-10', 'Facture A-1', [
			[self::LABEL_CHARGE, \journal\Operation::DEBIT, 60.00, $none],
			[self::LABEL_SUPPLIER, \journal\Operation::CREDIT, 60.00, $eThirdPartySupplier],
		]);

		return [$cFinancialYear[$year], $cFinancialYear[$year + 1]];

	}

	/**
	 * Une pièce du décor, insérée telle qu'une pièce importée l'est : les lignes partagent le hash,
	 * la pièce et la date de pièce. `$key` distingue deux pièces d'un même document dans
	 * getHashesByDocument().
	 */
	private function piece(FinancialYear $eFinancialYear, string $document, string $documentDate, string $description, array $lines, ?string $date = NULL, ?string $key = NULL): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		foreach($lines as $line) {

			[$accountLabel, $type, $amount, $eThirdParty] = $line;

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				'accountNumber' => substr($accountLabel, 0, 3),
				'accountLabel' => $accountLabel,
				'thirdParty' => $eThirdParty,
				'date' => $date ?? $documentDate,
				'description' => $description,
				'document' => $document,
				'documentDate' => $documentDate,
				'amount' => $amount,
				'type' => $type,
				'number' => 4242,
				'lettering' => $line[4] ?? NULL,
				'letteredAt' => $line[5] ?? NULL,
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	/** Le règlement d'une pièce de l'exercice clos, écrit dans l'exercice ouvert comme la pièce d'engagement du bout 34 l'écrit. */
	private function settle(FinancialYear $eFinancialYear, string $document, float $amount, \thirdParty\ThirdParty $eThirdParty, string $date, bool $isPurchase = FALSE): string {

		$lines = $isPurchase ? [
			[self::LABEL_SUPPLIER, \journal\Operation::DEBIT, $amount, $eThirdParty],
			[self::LABEL_BANK, \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty()],
		] : [
			[self::LABEL_BANK, \journal\Operation::DEBIT, $amount, new \thirdParty\ThirdParty()],
			[self::LABEL_CUSTOMER, \journal\Operation::CREDIT, $amount, $eThirdParty],
		];

		return $this->piece($eFinancialYear, $document, $date, 'Règlement '.$document, $lines, date: $date);

	}

	/** Le hash de chaque pièce de l'exercice clos, par document, l'acompte et le règlement de F-3 sous leur clé. */
	private function getHashesByDocument(FinancialYear $eFinancialYear): array {

		$hashes = [];

		foreach(\journal\Operation::model()->select(['id', 'hash', 'document', 'description'])->whereFinancialYear($eFinancialYear)->getCollection() as $eOperation) {

			$key = match($eOperation['description']) {
				'Acompte F-2' => 'F-2-acompte',
				'Règlement F-3' => 'F-3-reglement',
				default => $eOperation['document'],
			};

			$hashes[$key] = $eOperation['hash'];

		}

		return $hashes;

	}

	private function getOpeningLines(FinancialYear $eFinancialYear, string $accountLabel): \Collection {

		return \journal\Operation::model()
			->select(['id', 'accountLabel', 'thirdParty', 'date', 'description', 'document', 'documentDate', 'amount', 'type', 'hash', 'isOpening', 'lettering', 'journalCode' => ['code']])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($accountLabel)
			->whereIsOpening(TRUE)
			->sort(['documentDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce qu'une ligne d'à-nouveau montre et écrit : la pièce, sa date, le libellé, le montant, le
	 * sens et le tiers, dans l'ordre de la date de pièce.
	 */
	private function describe(\Collection $cOperation): array {

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [
				$eOperation['document'],
				$eOperation['documentDate'],
				$eOperation['description'],
				$eOperation['amount'],
				$eOperation['type'],
				$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['id'] : NULL,
			];
		}

		usort($lines, fn(array $a, array $b) => [$a[1], $a[0], $a[2]] <=> [$b[1], $b[0], $b[2]]);

		return $lines;

	}

	private function getLettered(FinancialYear $eFinancialYear, string $lettering): \Collection {

		return \journal\Operation::model()
			->select(['id', 'document', 'isOpening', 'letteredAt'])
			->whereFinancialYear($eFinancialYear)
			->whereLettering($lettering)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	private function sum(\Collection $cOperation): float {

		$sum = 0.0;

		foreach($cOperation as $eOperation) {
			$sum += match($eOperation['type']) {
				\journal\Operation::DEBIT => $eOperation['amount'],
				\journal\Operation::CREDIT => -$eOperation['amount'],
			};
		}

		return round($sum, 2);

	}

	/** Une ligne par écriture ouverte, groupe partiel compris, telle quelle : le tiers, la pièce, sa date, le libellé, le montant et le sens, sous le hash et la date de l'ouverture. */
	private function assertDetailed(string $label, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, \Collection $cOperationCustomer, \Collection $cOperationSupplier, bool $withLettering): void {

		$year = substr($eFinancialYearPrevious['startDate'], 0, 4);

		$expected = [
			['F-1', $year.'-11-15', 'Facture F-1', 120.00, \journal\Operation::DEBIT, TRUE],
			['F-2', $year.'-12-20', 'Facture F-2', 100.00, \journal\Operation::DEBIT, TRUE],
			['F-2', $year.'-12-20', 'Acompte F-2', 40.00, \journal\Operation::CREDIT, TRUE],
			['F-4', $year.'-12-31', 'Facture F-4 sans tiers', 30.00, \journal\Operation::DEBIT, FALSE],
		];

		// Sans lettre, la paire de F-3 se reporte aussi, et se solde à zéro
		if($withLettering === FALSE) {
			array_splice($expected, 1, 0, [
				['F-3', $year.'-12-01', 'Facture F-3', 80.00, \journal\Operation::DEBIT, TRUE],
				['F-3', $year.'-12-01', 'Règlement F-3', 80.00, \journal\Operation::CREDIT, TRUE],
			]);
		}

		$actual = [];

		foreach($cOperationCustomer as $eOperation) {
			$actual[] = [$eOperation['document'], $eOperation['documentDate'], $eOperation['description'], $eOperation['amount'], $eOperation['type'], $eOperation['thirdParty']->notEmpty()];
		}

		$this->assertEquals($expected, $actual, $label.' : le 411 se reporte ligne par ligne non lettrée, avec la pièce, sa date, le libellé, le montant, le sens et le tiers');

		foreach($cOperationCustomer as $eOperation) {

			$this->assertEquals($eFinancialYear['startDate'], $eOperation['date'], $label.' : la ligne reportée est datée de l\'ouverture');
			$this->assertEquals(\journal\JournalSetting::HASH_LETTER_RETAINED, substr($eOperation['hash'], -1), $label.' : sous le hash des à-nouveaux');
			$this->assertEquals(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN, $eOperation['journalCode']['code'], $label.' : au journal des OD de bilan');
			$this->assertEquals(NULL, $eOperation['lettering'], $label.' : sans lettre, celle d\'un groupe partiel comprise, une lettre vivant dans un exercice');

			if($eOperation['thirdParty']->notEmpty()) {
				$this->assertEquals($this->eThirdPartyCustomer['id'], $eOperation['thirdParty']['id'], $label.' : le tiers est celui de la ligne d\'origine');
			}

		}

		$this->assertEquals(1, $cOperationSupplier->count(), $label.' : le 401 reporte sa seule ligne ouverte');
		$this->assertEquals(['A-1', $year.'-12-10', $this->eThirdPartySupplier['id']], [$cOperationSupplier->first()['document'], $cOperationSupplier->first()['documentDate'], $cOperationSupplier->first()['thirdParty']['id']], $label.' : avec sa pièce, sa date et son tiers');

	}

	/** Une ligne par compte, sans tiers ni pièce d'origine : ce que l'ouverture écrit hors de l'engagement. */
	private function assertGrouped(string $label, FinancialYear $eFinancialYearPrevious, \Collection $cOperationCustomer, \Collection $cOperationSupplier): void {

		$document = new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);

		$this->assertEquals(1, $cOperationCustomer->count(), $label.' : le 411 garde une ligne groupée');
		$this->assertEquals([$document, TRUE], [$cOperationCustomer->first()['document'], $cOperationCustomer->first()['thirdParty']->empty()], $label.' : sans tiers, sous la pièce de l\'ouverture');
		$this->assertEquals(1, $cOperationSupplier->count(), $label.' : le 401 garde une ligne groupée');

	}

	/** Chaque tour repart d'un terrain vierge : la transaction du harnais ne s'annule qu'entre tests, pas entre tours. */
	private function clean(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): void {

		\journal\Operation::model()->whereFinancialYear('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
		FinancialYear::model()->whereId('IN', [$eFinancialYearPrevious, $eFinancialYear])->delete();
		FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
