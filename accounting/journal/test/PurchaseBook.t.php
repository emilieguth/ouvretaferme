<?php
namespace journal;

/**
 * Le registre des achats de l'activité commerciale d'une entreprise individuelle au micro-BA.
 *
 * Les achats du décor portent des sous-comptes que le plan de F1 n'a pas (607991, 609991, 613991, 622991
 * pour le registre, 603991, 681991 et 635991 hors de ses classes, 607992 et 607993 hors de sa catégorie) et une
 * description propre au test : les sommes se lisent par différence, ou sur les seules lignes du décor.
 *
 * Lancement : dev/test package=journal file=PurchaseBook
 */
class PurchaseBookTest extends MicroBookFixtureTest {

	const YEAR = 2025;
	const DESCRIPTION = 'Achat du décor du registre des achats';

	const CLASS_GOODS = '607991';
	const CLASS_DISCOUNT = '609991';
	const CLASS_STOCK = '603991';
	const CLASS_RENT = '613991';
	const CLASS_FEES = '622991';
	const CLASS_DEPRECIATION = '681991';
	const CLASS_TAX = '635991';
	const CLASS_AGRICULTURAL = '607992';
	const CLASS_SERVICES = '607993';
	const CLASS_SALES = '70791';

	/** B3-CL-01 : la porte du livre-journal, puis un compte d'achat rangé en « Commerciale, ventes ». */
	public function testTheRegisterOpensOnlyWithAPurchaseAccountInCommercialSales(): void {

		$this->setMicroBa(self::YEAR);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->createAccount(self::CLASS_GOODS, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([], PurchaseBookLib::getYears(), 'sans activité annexe déclarée, aucune année');

		$this->setAncillaryActivity(TRUE);
		$this->assertEquals([self::YEAR], PurchaseBookLib::getYears(), 'un compte d\'achat en « Commerciale, ventes » ouvre l\'année');
		$this->assertEquals([\financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, self::YEAR)], PurchaseBookLib::getDocuments($this->financialYearByYear((string)self::YEAR)), 'un document par année');
		$this->assertFalse(PurchaseBookLib::isMicroEntreprise(self::YEAR), 'le registre du micro-BA est celui de l\'activité annexe');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => 6598]);
		$this->assertEquals([], PurchaseBookLib::getYears(), 'une EARL au micro-BA n\'a pas de registre');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);
		$this->assertEquals([self::YEAR], PurchaseBookLib::getYears(), 'la micro-entreprise ouvre l\'édition par sa propre porte');
		$this->assertTrue(PurchaseBookLib::isMicroEntreprise(self::YEAR), 'le registre de la micro-entreprise est celui de toute son activité');

	}

	/** Une vente rangée en « Commerciale, ventes » ouvre le livre-journal, pas le registre, comme un achat rangé ailleurs. */
	public function testTheRegisterStaysClosedWithoutAPurchaseAccount(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);
		$this->createAccount(self::CLASS_DEPRECIATION, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'le livre-journal est ouvert');
		$this->assertEquals([], PurchaseBookLib::getYears(), 'une vente, un achat de prestataire et une dotation n\'ouvrent pas le registre');

	}

	/**
	 * B3-CL-02 à B3-CL-04 et B3-A3 : ce que lit le registre, dans les deux régimes de tenue. Les achats des
	 * classes 60 à 62 rangés en « Commerciale, ventes », l'avoir et le rabais obtenu en moins, le mode de
	 * règlement sur la ligne et le compte de ceux qui n'en ont pas ; ni variation des stocks, ni dotation, ni
	 * impôt, ni achat agricole, ni achat d'une autre catégorie, ni à-nouveau.
	 */
	public function testTheRegisterReadsCommercialPurchases(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setMicroBa(self::YEAR);
			$this->setAncillaryActivity(TRUE);

			$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
			$this->updateFinancialYear($eFinancialYear, ['accountingMode' => $accountingMode]);

			foreach([self::CLASS_GOODS, self::CLASS_DISCOUNT, self::CLASS_STOCK, self::CLASS_RENT, self::CLASS_FEES, self::CLASS_DEPRECIATION, self::CLASS_TAX] as $class) {
				$this->createAccount($class, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
			}

			$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);

			$before = PurchaseBookLib::getBook(self::YEAR);

			$eMethodCash = $this->getMethodCash();
			$eThirdParty = $this->createThirdParty();

			$this->createOperation($eFinancialYear, self::CLASS_RENT, Operation::DEBIT, 50.0, date: '2025-04-01', vatRate: 20.0);
			$this->createOperation($eFinancialYear, self::CLASS_GOODS, Operation::DEBIT, 100.0, date: '2025-03-01', eThirdParty: $eThirdParty, eMethod: $eMethodCash);
			$this->createOperation($eFinancialYear, self::CLASS_FEES, Operation::DEBIT, 30.0, date: '2025-05-01');
			$this->createOperation($eFinancialYear, self::CLASS_GOODS, Operation::CREDIT, 15.0, date: '2025-06-01');
			$this->createOperation($eFinancialYear, self::CLASS_DISCOUNT, Operation::CREDIT, 5.0, date: '2025-06-02', eMethod: $eMethodCash);
			$this->createOperation($eFinancialYear, self::CLASS_STOCK, Operation::DEBIT, 90.0);
			$this->createOperation($eFinancialYear, self::CLASS_DEPRECIATION, Operation::DEBIT, 40.0);
			$this->createOperation($eFinancialYear, self::CLASS_TAX, Operation::DEBIT, 60.0);
			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, Operation::DEBIT, 70.0);
			$this->createOperation($eFinancialYear, self::CLASS_SERVICES, Operation::DEBIT, 80.0);
			$this->createOperation($eFinancialYear, self::CLASS_GOODS, Operation::DEBIT, 25.0, date: '2025-01-01', isOpening: TRUE);

			$book = PurchaseBookLib::getBook(self::YEAR);

			// eachRegime() repasse sur la même base : seules comptent les lignes que ce régime a posées
			$ids = $before['cOperation']->getIds();
			$cOperation = $this->getMine($book)->find(fn(Operation $eOperation) => in_array($eOperation['id'], $ids) === FALSE);

			$this->assertEquals([self::CLASS_GOODS, self::CLASS_RENT, self::CLASS_FEES, self::CLASS_GOODS, self::CLASS_DISCOUNT], array_values($cOperation->getColumn('accountNumber')), $regime.' : les achats 60 à 62 dans l\'ordre chronologique, sans 603, 681, 63, achat agricole, achat de prestataire ni à-nouveau');
			$this->assertEquals([100.0, 50.0, 30.0, -15.0, -5.0], array_values($cOperation->getColumn('purchase')), $regime.' : l\'avoir fournisseur et le rabais obtenu sont en négatif');
			$this->assertEquals(160.0, round($book['total'] - $before['total'], 2), $regime.' : le total HT déduit l\'avoir et le rabais');
			$this->assertEquals(170.0, round($book['totalIncludingVat'] - $before['totalIncludingVat'], 2), $regime.' : le TTC suit le taux de l\'écriture');
			$this->assertEquals(3, $book['missing'] - $before['missing'], $regime.' : trois achats sans règlement renseigné, pas ceux réglés en espèces');

			$eOperationCash = $cOperation->find(fn(Operation $eOperation) => $eOperation['paymentMethod']->notEmpty(), limit: 1);
			$this->assertEquals(\payment\MethodLib::CASH, $eOperationCash['paymentMethod']['fqn'], $regime.' : le règlement en espèces se lit sur la ligne');
			$this->assertEquals($eThirdParty['name'], $eOperationCash['thirdParty']['name'], $regime.' : le fournisseur se lit sur la ligne');

		});

	}

	/**
	 * Une micro-entreprise ne range pas ses comptes : son registre lit tout achat des classes 60 à 62, sans la
	 * variation des stocks ni ce qui n'est pas un achat, au registre comme dans le cahier. Sans activité annexe
	 * ni compte rangé, l'année s'ouvre quand même.
	 */
	public function testAMicroEntrepriseRegisterReadsEveryPurchase(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setAncillaryActivity(FALSE);

			$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'accountingMode' => $accountingMode]);

			$this->assertEquals([self::YEAR], PurchaseBookLib::getYears(), $regime.' : l\'année s\'ouvre sans compte rangé');

			$before = PurchaseBookLib::getBook(self::YEAR);
			$beforePending = PurchaseBookLib::getCashPending(self::YEAR);

			$this->createOperation($eFinancialYear, self::CLASS_GOODS, Operation::DEBIT, 100.0, date: '2025-03-01');
			$this->createOperation($eFinancialYear, self::CLASS_RENT, Operation::DEBIT, 50.0, date: '2025-04-01');
			$this->createOperation($eFinancialYear, self::CLASS_FEES, Operation::DEBIT, 30.0, date: '2025-05-01');
			$this->createOperation($eFinancialYear, self::CLASS_DISCOUNT, Operation::CREDIT, 5.0, date: '2025-06-02');
			$this->createOperation($eFinancialYear, self::CLASS_STOCK, Operation::DEBIT, 90.0);
			$this->createOperation($eFinancialYear, self::CLASS_DEPRECIATION, Operation::DEBIT, 40.0);
			$this->createOperation($eFinancialYear, self::CLASS_TAX, Operation::DEBIT, 60.0);

			$eRegister = $this->createRegister();
			$this->createCash($eRegister, '2025-02-01', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 30.0, accountNumber: self::CLASS_GOODS);
			$this->createCash($eRegister, '2025-02-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 20.0, accountNumber: self::CLASS_STOCK);
			$this->createCash($eRegister, '2025-02-03', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 10.0, accountNumber: self::CLASS_TAX);

			$book = PurchaseBookLib::getBook(self::YEAR);

			$ids = $before['cOperation']->getIds();
			$cOperation = $this->getMine($book)->find(fn(Operation $eOperation) => in_array($eOperation['id'], $ids) === FALSE);

			$this->assertTrue($book['isMicroEntreprise'], $regime.' : le registre se sait en micro-entreprise');
			$this->assertEquals([self::CLASS_GOODS, self::CLASS_RENT, self::CLASS_FEES, self::CLASS_DISCOUNT], array_values($cOperation->getColumn('accountNumber')), $regime.' : 607, 613, 622 et 609 sans catégorie, sans 603, 681 ni 635');
			$this->assertEquals(175.0, round($book['total'] - $before['total'], 2), $regime.' : 100 + 50 + 30 - 5');
			$this->assertEquals(30.0, round(PurchaseBookLib::getCashPending(self::YEAR)['amount'] - $beforePending['amount'], 2), $regime.' : le cahier compte l\'achat du 607, pas la variation des stocks ni l\'impôt');

		});

	}

	/**
	 * B3-CL-05 : les achats validés du cahier pas encore en comptabilité, sur les seuls comptes du registre. Un
	 * achat agricole réglé en espèces ne compte pas, ni une vente, ni un brouillon, ni une ligne importée.
	 */
	public function testCashPendingCountsOnlyCommercialPurchases(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$this->createAccount(self::CLASS_GOODS, $this->financialYearByYear((string)self::YEAR), \account\Account::COMMERCIAL_SALES);

		$before = PurchaseBookLib::getCashPending(self::YEAR);

		$eRegister = $this->createRegister();

		$this->createCash($eRegister, '2025-02-01', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 30.0, accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2025-03-01', \cash\Cash::DEBIT, \cash\Cash::INVOICING, 20.0, accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2025-04-01', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 500.0, accountNumber: self::CLASS_AGRICULTURAL);
		$this->createCash($eRegister, '2025-05-01', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 700.0, accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2025-05-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 900.0, status: \cash\Cash::DRAFT, accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2025-05-03', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 800.0, accountingHash: OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE), accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2026-01-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 600.0, accountNumber: self::CLASS_GOODS);

		$after = PurchaseBookLib::getCashPending(self::YEAR);

		$this->assertEquals(2, $after['count'] - $before['count'], 'la saisie et la facture reçue réglée en espèces, sans achat agricole, vente, brouillon, ligne importée ni 2026');
		$this->assertEquals(50.0, round($after['amount'] - $before['amount'], 2), 'un achat compte en positif');

	}

	/** B3-CL-07 : une année civile lit les deux exercices qui la recoupent, chacun avec sa catégorie, au registre comme dans le cahier. */
	public function testShiftedExercisesReadTheirOwnCategory(): void {

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->updateFinancialYear($eFinancialYear2025, ['endDate' => '2025-06-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-07-01']);

		$this->setAncillaryActivity(TRUE);

		foreach([$eFinancialYear2025, $eFinancialYear2026] as $eFinancialYear) {
			$this->updateFinancialYear($eFinancialYear, [
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			]);
		}

		// Les deux exercices commencent désormais en 2025 : ils se relisent par leur id
		$eFinancialYear2025 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2025['id']];
		$eFinancialYear2026 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2026['id']];

		// Le compte rangé sur 2025 se recopie sur 2026 avec sa catégorie : 2026 le range autrement
		$this->createAccount(self::CLASS_GOODS, $eFinancialYear2025, \account\Account::COMMERCIAL_SALES);

		// build() vérifierait que la catégorie posée est une valeur de l'enum ; le décor retire la catégorie de la copie pour éprouver une catégorie par exercice
		\account\Account::model()
			->whereFinancialYear($eFinancialYear2026)
			->whereClass(self::CLASS_GOODS)
			->update(['incomeCategory' => NULL]);

		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear2026);

		$this->assertEquals([self::YEAR], PurchaseBookLib::getYearsByFinancialYear($eFinancialYear2026), 'l\'exercice 2026 porte le registre de 2025, où l\'exercice 2025 range le compte, et pas celui de 2026');

		$beforePending = PurchaseBookLib::getCashPending(self::YEAR);

		$this->createOperation($eFinancialYear2025, self::CLASS_GOODS, Operation::DEBIT, 11.0, date: '2025-03-01');
		$this->createOperation($eFinancialYear2026, self::CLASS_GOODS, Operation::DEBIT, 13.0, date: '2025-09-01');

		$eRegister = $this->createRegister();
		$this->createCash($eRegister, '2025-03-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 17.0, accountNumber: self::CLASS_GOODS);
		$this->createCash($eRegister, '2025-09-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 19.0, accountNumber: self::CLASS_GOODS);

		$this->assertEquals([11.0], array_values($this->getMine(PurchaseBookLib::getBook(self::YEAR))->getColumn('amount')), 'l\'achat de l\'exercice 2025 suit la catégorie de 2025, celui de l\'exercice suivant la sienne');
		$this->assertEquals(17.0, round(PurchaseBookLib::getCashPending(self::YEAR)['amount'] - $beforePending['amount'], 2), 'le cahier suit la catégorie de l\'exercice qui couvre sa date');

	}

	/**
	 * B3-CL-06 : la route du PDF, ouverte par sa seule clé distante. Fermée tant que l'année n'a pas de compte
	 * d'achat rangé, ouverte ensuite, introuvable hors des années de l'édition.
	 */
	public function testTheRemoteRouteReadsTheYearsOfTheRegister(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
		$type = \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, self::YEAR);

		$this->assertEquals(\NotExistsAction::class, $this->callPdf('journal/pdf/purchaseBook', $eFinancialYear, $type)->action, 'sans compte d\'achat rangé, la route est introuvable');

		$this->createAccount(self::CLASS_GOODS, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$data = $this->callPdf('journal/pdf/purchaseBook', $eFinancialYear, $type);
		$this->assertEquals(\ViewAction::class, $data->action, 'avec un compte d\'achat rangé, la route rend sa vue');
		$this->assertEquals(self::YEAR, $data->year, 'l\'année vient du type du document');

		$this->assertEquals(\NotExistsAction::class, $this->callPdf('journal/pdf/purchaseBook', $eFinancialYear, \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, 2024))->action, 'une année hors de l\'édition est introuvable');

	}

	public function testThePurchaseBookTypeCarriesItsYear(): void {

		$type = \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, 2025);

		$this->assertEquals('purchase-book-2025', $type, 'le type porte l\'année');
		$this->assertEquals(2025, \financialYear\Document::getYear($type), 'l\'année se relit du type');
		$this->assertEquals(\financialYear\DocumentLib::PURCHASE_BOOK, \financialYear\Document::getKind($type), 'le genre du document est le registre des achats');
		$this->assertEquals('Registre provisoire des achats 2025, activité commerciale', new \financialYear\PdfUi()->getTitle($type, TRUE), 'le titre provisoire du PDF et de la pile');
		$this->assertEquals('Registre provisoire des achats 2025', new \financialYear\PdfUi()->getTitle($type, TRUE, TRUE), 'le titre provisoire d\'une micro-entreprise ne nomme pas l\'activité commerciale');
		$this->assertEquals('Registre des achats 2025', new \financialYear\PdfUi()->getTitle($type, FALSE, TRUE), 'le titre définitif d\'une micro-entreprise non plus');
		$this->assertTrue(\financialYear\Document::isType($type), 'le type est un document de l\'exercice');
		$this->assertFalse(\financialYear\Document::isType('purchase-book'), 'le préfixe seul n\'est pas un type');

	}

	/** Les lignes du décor dans le registre d'une année. */
	private function getMine(array $book): \Collection {

		return $book['cOperation']->find(fn(Operation $eOperation) => $eOperation['description'] === static::DESCRIPTION);

	}

}
?>
