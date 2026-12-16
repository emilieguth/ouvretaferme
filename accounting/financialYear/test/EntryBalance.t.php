<?php
namespace financialYear;

/**
 * Le bilan d'entrée composé à neuf (EntryBalanceLib) : quand il s'applique, au réel après un micro-BA ou en
 * compta complète après un livre des recettes, ce que l'ouverture propose et ce qu'elle écrit une fois les
 * stocks et les créances corrigés, et l'effet nul sur le résultat d'une créance réglée après l'ouverture
 * (BOI-BA-DECLA-30 § 110), par ses deux chemins.
 *
 * Décor posé à des années lointaines sur F5, comme OpeningReversalTenue : la transaction du harnais est
 * annulée après chaque test, et chaque tour avance de quatre ans.
 *
 * Lancement : dev/test package=financialYear file=EntryBalance
 */
class EntryBalanceTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const INDIVIDUAL = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	private \journal\JournalCode $eJournalCode;
	private \user\User $eUser;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

		$fw = new \FailWatch();

		$this->eJournalCode = new \journal\JournalCode();
		$this->eJournalCode->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'CST', 'name' => 'Constatations', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($this->eJournalCode);

	}

	/**
	 * Un exercice tenu en mémoire, pour la table de vérité de isEntryBalance(), qui ne lit que ses propriétés.
	 */
	private function makeFinancialYear(array $values): FinancialYear {

		return new FinancialYear($values + [
			'startDate' => '1930-01-01',
			'endDate' => '1930-12-31',
			'status' => FinancialYear::OPEN,
			'closeDate' => NULL,
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => self::INDIVIDUAL,
			'incomeTax' => NULL,
		]);

	}

	public function testIsEntryBalance(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			// Un id, parce qu'isCashReceipts() ne reconnaît un livre qu'à un exercice qui existe.
			$eFinancialYearPrevious = $this->makeFinancialYear([
				'id' => 1,
				'taxSystem' => FinancialYear::MICRO_BA,
				'accountingMode' => $accountingMode,
				'status' => FinancialYear::CLOSE,
				'closeDate' => '1931-02-01',
			]);
			$eFinancialYearNext = $this->makeFinancialYear(['startDate' => '1931-01-01', 'endDate' => '1931-12-31']);

			// Le livre des recettes comme la compta complète : le bilan d'entrée qui suit un livre se compose à neuf.
			$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), $label.' : micro-BA vers le réel simplifié');
			$this->assertTrue(EntryBalanceLib::isFirstReal($eFinancialYearPrevious, $eFinancialYearNext), $label.' : passage au réel');

			// Resté au micro-BA, seul un livre n'a pas de comptes à reprendre : une compta complète se reporte.
			$isBook = ($accountingMode === FinancialYear::CASH_RECEIPTS);
			$eFinancialYearMicro = $this->makeFinancialYear(['startDate' => '1931-01-01', 'endDate' => '1931-12-31', 'taxSystem' => FinancialYear::MICRO_BA]);

			$this->assertEquals($isBook, EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearMicro), $label.' : micro-BA vers micro-BA');
			$this->assertFalse(EntryBalanceLib::isFirstReal($eFinancialYearPrevious, $eFinancialYearMicro), $label.' : micro-BA vers micro-BA, pas de passage au réel');

			$eFinancialYearSociety = $this->makeFinancialYear(['startDate' => '1931-01-01', 'endDate' => '1931-12-31', 'taxSystem' => FinancialYear::MICRO_BA, 'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC]);

			$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearSociety), $label.' : micro-BA vers micro-BA, société');

		});

		$eFinancialYearPrevious = $this->makeFinancialYear(['taxSystem' => FinancialYear::MICRO_BA, 'status' => FinancialYear::CLOSE, 'closeDate' => '1931-02-01']);
		$makeFinancialYearNext = fn(array $values) => $this->makeFinancialYear($values + ['startDate' => '1931-01-01', 'endDate' => '1931-12-31']);

		$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['taxSystem' => FinancialYear::BA_REEL_NORMAL])), 'vers le réel normal');
		$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['accountingType' => FinancialYear::ACCRUAL])), 'vers l\'engagement');

		$this->assertFalse(EntryBalanceLib::isEntryBalance(new FinancialYear(), $makeFinancialYearNext([])), 'sans exercice précédent');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($this->makeFinancialYear(['taxSystem' => FinancialYear::MICRO_BA]), $makeFinancialYearNext([])), 'précédent pas clos');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($this->makeFinancialYear(['status' => FinancialYear::CLOSE, 'closeDate' => '1931-02-01']), $makeFinancialYearNext([])), 'réel vers réel');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($this->makeFinancialYear(['taxSystem' => FinancialYear::MICRO_ENTREPRISE, 'status' => FinancialYear::CLOSE, 'closeDate' => '1931-02-01']), $makeFinancialYearNext([])), 'micro-entreprise');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['incomeTax' => FinancialYear::IS])), 'impôt sur les sociétés');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC])), 'société');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['startDate' => '1931-07-01', 'endDate' => '1932-06-30'])), 'exercice décalé, L8');
		$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $makeFinancialYearNext(['accountingMode' => FinancialYear::CASH_RECEIPTS])), 'vers le livre des recettes');

	}

	/**
	 * Un micro-BA clos en compta complète, en trésorerie, puis le premier exercice au réel du type demandé.
	 * L'exercice clos porte un stock, une créance constatée à la clôture au journal extournable, une
	 * constatation saisie à la main au même journal, une créance saisie à la main hors de lui, un
	 * règlement partiel au crédit du 411, une dette, un bénéfice, et la créance d'une facture importée à
	 * l'engagement, que sa facture désigne par son `accountingHash`. Le nouvel exercice est au réel, sauf
	 * quand l'appelant en demande un autre.
	 *
	 * Avec la TVA, la créance constatée vaut 120 dont 20 de TVA et la facture importée 240 dont 40 ; s'y
	 * ajoutent, sous le hash des constatations et une même pièce, deux clients à 20 % et à 5,5 % séparés
	 * par l'avoir d'un troisième à 5,5 %, une facture importée à deux taux, et une facture de 120 dont
	 * 20 de TVA importée en deux pièces, son acompte de 60 puis sa finale de 60, chacune telle que l'import
	 * l'écrit : l'acompte porte sa TVA à régulariser au débit du 44587, que la finale reprend au crédit.
	 * S'y ajoute la facture de 240 dont 40 qui établit une vente constatée de 120 dont 20 à la clôture
	 * précédente : sa créance n'en porte que le reste, et la TVA de la constatation passe du 44587 au
	 * collecté (forme tenue par CrossFinancialYear::testCashThenAccrualWritesOnlyTheSalesNotAccrued()),
	 * et la créance de 120 dont 20 d'une facture dont seule la vente en avoir, 10 de TVA, avait été
	 * constatée : la TVA de la constatation revient alors du collecté au 44587, au crédit. La dernière,
	 * de 240 dont 40, porte les deux à la fois : sa finale reprend un acompte de 60 dont 10 et établit une
	 * constatation de 120 dont 20, sa créance de 60 n'en porte que le reste.
	 */
	private function stage(int $year, string $accountingTypeNext, string $taxSystemNext = FinancialYear::BA_REEL_SIMPLIFIE, bool $vat = FALSE): array {

		$eFinancialYearPrevious = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => FinancialYear::MICRO_BA,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => self::INDIVIDUAL,
		], origin: 'onboarding');

		$eFinancialYearNext = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => ($year + 1).'-01-01',
			'endDate' => ($year + 1).'-12-31',
			'taxSystem' => $taxSystemNext,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => $accountingTypeNext,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => self::INDIVIDUAL,
		], origin: 'onboarding');

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$hashWrite = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$hashAccrual = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL);
		$hashInvoice = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashInvoiceRates = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashDeposit = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashFinal = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashEstablished = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashEstablishedCredit = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);
		$hashEstablishedFinal = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		$operations = $vat ? [
			['31', '31000000', \journal\Operation::DEBIT, 1000.00, $hashWrite, $eJournalCodeOd, 'stock'],
			['108', '10800000', \journal\Operation::CREDIT, 1000.00, $hashWrite, $eJournalCodeOd, 'stock'],
			['512', '51200000', \journal\Operation::DEBIT, 500.00, $hashWrite, $eJournalCodeOd, 'vente'],
			['706', '70600000', \journal\Operation::CREDIT, 500.00, $hashWrite, $eJournalCodeOd, 'vente'],
			['411', '41100000', \journal\Operation::DEBIT, 120.00, $hashAccrual, $this->eJournalCode, 'constatée'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashAccrual, $this->eJournalCode, 'constatée'],
			['44587', '44587000', \journal\Operation::CREDIT, 20.00, $hashAccrual, $this->eJournalCode, 'constatée'],
			['411', '41100000', \journal\Operation::DEBIT, 30.00, $hashAccrual, $this->eJournalCode, 'saisie'],
			['4181', '41810000', \journal\Operation::CREDIT, 30.00, $hashAccrual, $this->eJournalCode, 'saisie'],
			// Trois constatations sous la même pièce, dans l'ordre où la clôture les écrit : la contrepartie
			// en tête, puis les produits et la TVA. L'avoir s'écrit du côté opposé.
			['411', '41100000', \journal\Operation::DEBIT, 120.00, $hashAccrual, $this->eJournalCode, 'journée'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashAccrual, $this->eJournalCode, 'journée'],
			['44587', '44587000', \journal\Operation::CREDIT, 20.00, $hashAccrual, $this->eJournalCode, 'journée'],
			['411', '41100000', \journal\Operation::CREDIT, 105.50, $hashAccrual, $this->eJournalCode, 'journée'],
			['701', '70100000', \journal\Operation::DEBIT, 100.00, $hashAccrual, $this->eJournalCode, 'journée'],
			['44587', '44587000', \journal\Operation::DEBIT, 5.50, $hashAccrual, $this->eJournalCode, 'journée'],
			['411', '41100000', \journal\Operation::DEBIT, 105.50, $hashAccrual, $this->eJournalCode, 'journée'],
			['701', '70100000', \journal\Operation::CREDIT, 100.00, $hashAccrual, $this->eJournalCode, 'journée'],
			['44587', '44587000', \journal\Operation::CREDIT, 5.50, $hashAccrual, $this->eJournalCode, 'journée'],
			['411', '41100000', \journal\Operation::DEBIT, 50.00, $hashWrite, $eJournalCodeOd, 'manuelle'],
			['411', '41100000', \journal\Operation::CREDIT, 20.00, $hashWrite, $eJournalCodeOd, 'partiel'],
			['401', '40100000', \journal\Operation::CREDIT, 80.00, $hashWrite, $eJournalCodeOd, 'dette'],
			['108', '10800000', \journal\Operation::CREDIT, 50.00, $hashWrite, $eJournalCodeOd, 'manuelle'],
			['108', '10800000', \journal\Operation::DEBIT, 100.00, $hashWrite, $eJournalCodeOd, 'partiel et dette'],
			['411', '41100000', \journal\Operation::DEBIT, 240.00, $hashInvoice, $eJournalCodeOd, 'facture'],
			['706', '70600000', \journal\Operation::CREDIT, 200.00, $hashInvoice, $eJournalCodeOd, 'facture'],
			['44571', '44571000', \journal\Operation::CREDIT, 40.00, $hashInvoice, $eJournalCodeOd, 'facture'],
			['411', '41100000', \journal\Operation::DEBIT, 225.50, $hashInvoiceRates, $eJournalCodeOd, 'deux taux'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashInvoiceRates, $eJournalCodeOd, 'deux taux'],
			['701', '70100000', \journal\Operation::CREDIT, 100.00, $hashInvoiceRates, $eJournalCodeOd, 'deux taux'],
			['44571', '44571000', \journal\Operation::CREDIT, 25.50, $hashInvoiceRates, $eJournalCodeOd, 'deux taux'],
			['411', '41100000', \journal\Operation::DEBIT, 60.00, $hashDeposit, $eJournalCodeOd, 'acompte'],
			['4191', '41910000', \journal\Operation::CREDIT, 60.00, $hashDeposit, $eJournalCodeOd, 'acompte'],
			['44571', '44571000', \journal\Operation::CREDIT, 10.00, $hashDeposit, $eJournalCodeOd, 'acompte'],
			['44587', '44587000', \journal\Operation::DEBIT, 10.00, $hashDeposit, $eJournalCodeOd, 'acompte'],
			['411', '41100000', \journal\Operation::DEBIT, 60.00, $hashFinal, $eJournalCodeOd, 'finale'],
			['4191', '41910000', \journal\Operation::DEBIT, 60.00, $hashFinal, $eJournalCodeOd, 'finale'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashFinal, $eJournalCodeOd, 'finale'],
			['44571', '44571000', \journal\Operation::CREDIT, 10.00, $hashFinal, $eJournalCodeOd, 'finale'],
			['44587', '44587000', \journal\Operation::CREDIT, 10.00, $hashFinal, $eJournalCodeOd, 'finale'],
			['411', '41100000', \journal\Operation::DEBIT, 120.00, $hashEstablished, $eJournalCodeOd, 'établie'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashEstablished, $eJournalCodeOd, 'établie'],
			['44571', '44571000', \journal\Operation::CREDIT, 40.00, $hashEstablished, $eJournalCodeOd, 'établie'],
			['44587', '44587000', \journal\Operation::DEBIT, 20.00, $hashEstablished, $eJournalCodeOd, 'établie'],
			['411', '41100000', \journal\Operation::DEBIT, 120.00, $hashEstablishedCredit, $eJournalCodeOd, 'avoir établi'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashEstablishedCredit, $eJournalCodeOd, 'avoir établi'],
			['44571', '44571000', \journal\Operation::CREDIT, 20.00, $hashEstablishedCredit, $eJournalCodeOd, 'avoir établi'],
			['44571', '44571000', \journal\Operation::DEBIT, 10.00, $hashEstablishedCredit, $eJournalCodeOd, 'avoir établi'],
			['44587', '44587000', \journal\Operation::CREDIT, 10.00, $hashEstablishedCredit, $eJournalCodeOd, 'avoir établi'],
			['411', '41100000', \journal\Operation::DEBIT, 60.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
			['4191', '41910000', \journal\Operation::DEBIT, 60.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
			['44571', '44571000', \journal\Operation::CREDIT, 30.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
			['44587', '44587000', \journal\Operation::CREDIT, 10.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
			['44587', '44587000', \journal\Operation::DEBIT, 20.00, $hashEstablishedFinal, $eJournalCodeOd, 'finale établie'],
		] : [
			// Le stock et sa contrepartie, puis un bénéfice encaissé de 500
			['31', '31000000', \journal\Operation::DEBIT, 1000.00, $hashWrite, $eJournalCodeOd, 'stock'],
			['108', '10800000', \journal\Operation::CREDIT, 1000.00, $hashWrite, $eJournalCodeOd, 'stock'],
			['512', '51200000', \journal\Operation::DEBIT, 500.00, $hashWrite, $eJournalCodeOd, 'vente'],
			['706', '70600000', \journal\Operation::CREDIT, 500.00, $hashWrite, $eJournalCodeOd, 'vente'],
			// La créance constatée à la clôture, au journal extournable : son origine se prouve
			['411', '41100000', \journal\Operation::DEBIT, 100.00, $hashAccrual, $this->eJournalCode, 'constatée'],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashAccrual, $this->eJournalCode, 'constatée'],
			// Une constatation saisie à la main, que son 4181 désigne : l'ouverture la contre-passe toujours
			['411', '41100000', \journal\Operation::DEBIT, 30.00, $hashAccrual, $this->eJournalCode, 'saisie'],
			['4181', '41810000', \journal\Operation::CREDIT, 30.00, $hashAccrual, $this->eJournalCode, 'saisie'],
			// Saisies à la main : une créance, un règlement partiel et une dette, contre le compte de l'exploitant
			['411', '41100000', \journal\Operation::DEBIT, 50.00, $hashWrite, $eJournalCodeOd, 'manuelle'],
			['411', '41100000', \journal\Operation::CREDIT, 20.00, $hashWrite, $eJournalCodeOd, 'partiel'],
			['401', '40100000', \journal\Operation::CREDIT, 80.00, $hashWrite, $eJournalCodeOd, 'dette'],
			['108', '10800000', \journal\Operation::CREDIT, 50.00, $hashWrite, $eJournalCodeOd, 'manuelle'],
			['108', '10800000', \journal\Operation::DEBIT, 100.00, $hashWrite, $eJournalCodeOd, 'partiel et dette'],
			// La facture importée à l'engagement, hors de tout journal extournable : son origine se prouve
			['411', '41100000', \journal\Operation::DEBIT, 200.00, $hashInvoice, $eJournalCodeOd, 'facture'],
			['706', '70600000', \journal\Operation::CREDIT, 200.00, $hashInvoice, $eJournalCodeOd, 'facture'],
		];

		foreach($operations as [$accountNumber, $accountLabel, $type, $amount, $hash, $eJournalCode, $document]) {

			// Le décor pose les écritures d'un exercice déjà clos, que la saisie refuserait : build() y
			// vérifierait la date dans un exercice ouvert et l'équilibre de chaque pièce, que ce décor
			// équilibre dans son ensemble.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearPrevious,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-12-31',
				'description' => 'Décor '.$document,
				'document' => 'D-'.$document,
				'documentDate' => $year.'-12-31',
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		// `build()` exigerait un nom commercial d'un professionnel et une adresse de facturation complète
		// (`selling/module/Customer.e.php:856`, `:895`) : ici le client ne fait que porter la facture, et le
		// bilan d'entrée ne lit rien de lui.
		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRO,
			'name' => 'Décor bilan d\'entrée '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\Customer::model()->insert($eCustomer);

		// Une facture se génère depuis des ventes livrées, que `build()` ne fabrique pas : le décor pose la
		// facture générée telle que l'import l'a lue, avec le hash de sa pièce.
		$eInvoice = new \selling\Invoice([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'number' => 'EB-'.uniqid(),
			'profile' => \selling\Invoice::FINAL,
			'taxes' => \selling\Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 200.0,
			'priceIncludingVat' => 200.0,
			'netPriceIncludingVat' => 200.0,
			'date' => $year.'-12-15',
			'status' => \selling\Invoice::GENERATED,
			'accountingHash' => $hashInvoice,
		]);

		\selling\Invoice::model()->insert($eInvoice);

		if($vat) {

			// Comme la facture précédente : seul compte le hash de sa pièce.
			$eInvoiceRates = new \selling\Invoice([
				'structure' => $this->eStructure,
				'customer' => $eCustomer,
				'number' => 'EB-'.uniqid(),
				'profile' => \selling\Invoice::FINAL,
				'taxes' => \selling\Invoice::INCLUDING,
				'hasVat' => TRUE,
				'vatByRate' => [],
				'vat' => 25.5,
				'priceExcludingVat' => 200.0,
				'priceIncludingVat' => 225.5,
				'netPriceIncludingVat' => 225.5,
				'date' => $year.'-12-15',
				'status' => \selling\Invoice::GENERATED,
				'accountingHash' => $hashInvoiceRates,
			]);

			\selling\Invoice::model()->insert($eInvoiceRates);

			// L'acompte, sa finale et les trois factures qui établissent une constatation, posées de même.
			foreach([
				[\selling\Invoice::DEPOSIT, $hashDeposit, 50.0, 60.0],
				[\selling\Invoice::FINAL, $hashFinal, 50.0, 60.0],
				[\selling\Invoice::FINAL, $hashEstablished, 200.0, 240.0],
				[\selling\Invoice::FINAL, $hashEstablishedCredit, 100.0, 120.0],
				[\selling\Invoice::FINAL, $hashEstablishedFinal, 200.0, 240.0],
			] as [$profile, $hash, $priceExcludingVat, $priceIncludingVat]) {

				$eInvoiceSplit = new \selling\Invoice([
					'structure' => $this->eStructure,
					'customer' => $eCustomer,
					'number' => 'EB-'.uniqid(),
					'profile' => $profile,
					'taxes' => \selling\Invoice::INCLUDING,
					'hasVat' => TRUE,
					'vatByRate' => [],
					'vat' => $priceIncludingVat - $priceExcludingVat,
					'priceExcludingVat' => $priceExcludingVat,
					'priceIncludingVat' => $priceIncludingVat,
					'netPriceIncludingVat' => $priceIncludingVat,
					'date' => $year.'-12-15',
					'status' => \selling\Invoice::GENERATED,
					'accountingHash' => $hash,
				]);

				\selling\Invoice::model()->insert($eInvoiceSplit);

			}

		}

		// La clôture passe les refus de `ClosingLib::CLOSE_REFUSALS`, que ce décor n'a pas à rejouer : seul
		// compte l'état clos.
		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => ($year + 1).'-02-01']);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = ($year + 1).'-02-01';

		return [$eFinancialYearPrevious, $eFinancialYearNext];

	}

	private function clean(FinancialYear ...$financialYears): void {

		\journal\Operation::model()->whereFinancialYear('IN', $financialYears)->delete();
		FinancialYear::model()->whereId('IN', $financialYears)->delete();
		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function findByDocument(\Collection $cOperation, string $document): \journal\Operation {
		return $cOperation->find(fn($eOperation) => $eOperation['document'] === 'D-'.$document)->first() ?? new \journal\Operation();
	}

	/**
	 * Ce que la proposition rend corrigeable : le stock, la créance constatée et celle de la facture
	 * importée, jamais la créance saisie à la main, le règlement partiel ni la dette. La créance constatée
	 * est contre-passée quand le nouvel exercice reste en trésorerie, chemin (a), et soldée par son
	 * règlement à l'engagement, chemin (b). La facture importée suit le chemin (b) dans les deux types.
	 */
	public function testProposal(): void {

		$year = 1930;

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage($year, $accountingType);

			$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), $accountingType.' : le décor est un bilan d\'entrée');

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

			$cOperationStock = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_STOCK);
			$this->assertEquals(1, $cOperationStock->count(), $accountingType.' : une ligne de stock');
			$this->assertEquals('stock-31000000', $cOperationStock->first()['entryKey'], $accountingType.' : le stock se corrige');

			$cOperationReceivable = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE);
			$this->assertEquals(5, $cOperationReceivable->count(), $accountingType.' : cinq lignes au 411, détaillées même en trésorerie');

			$eOperationProven = $this->findByDocument($cOperationReceivable, 'constatée');
			$this->assertTrue($eOperationProven['entryKey'] !== NULL, $accountingType.' : la créance constatée se corrige');
			$this->assertEquals($accountingType === FinancialYear::CASH, $eOperationProven['entryReversed'], $accountingType.' : contre-passée seulement si le nouvel exercice reste en trésorerie');
			$eOperationInvoice = $this->findByDocument($cOperationReceivable, 'facture');
			$this->assertEquals('receivable-'.$eOperationInvoice['eOperationSource']['id'], $eOperationInvoice['entryKey'], $accountingType.' : la créance de la facture importée se corrige');
			$this->assertEquals(FALSE, $eOperationInvoice['entryReversed'], $accountingType.' : chemin (b), la créance de la facture importée n\'est pas contre-passée');

			// L'écran mène de la pièce à la facture qui la prouve, et laisse en texte celle d'une constatation ou
			// d'une saisie à la main
			$this->assertEquals(
				[TRUE, TRUE, TRUE],
				[$eOperationInvoice['eInvoice']->notEmpty(), $eOperationInvoice['eSale']->empty(), $eOperationInvoice['eInvoicing']->empty()],
				$accountingType.' : la créance de la facture importée porte sa facture'
			);
			$this->assertEquals(
				\selling\Invoice::model()->whereStructure($this->eStructure)->whereAccountingHash(\journal\Operation::model()->select(['hash'])->whereId($eOperationInvoice['eOperationSource']['id'])->getValue('hash'))->getValue('id'),
				$eOperationInvoice['eInvoice']['id'],
				$accountingType.' : celle de son hash'
			);

			foreach(['constatée', 'manuelle'] as $document) {
				$eOperationReceivable = $this->findByDocument($cOperationReceivable, $document);
				$this->assertEquals([TRUE, TRUE, TRUE], [$eOperationReceivable['eInvoice']->empty(), $eOperationReceivable['eSale']->empty(), $eOperationReceivable['eInvoicing']->empty()], $accountingType.' : '.$document.', aucune pièce à ouvrir');
			}

			foreach(['manuelle' => 'la créance saisie à la main', 'saisie' => 'la constatation saisie à la main', 'partiel' => 'le règlement partiel'] as $document => $label) {
				$eOperationReceivable = $this->findByDocument($cOperationReceivable, $document);
				$this->assertTrue($eOperationReceivable->notEmpty(), $accountingType.' : '.$label.' a sa ligne');
				$this->assertEquals(NULL, $eOperationReceivable['entryKey'], $accountingType.' : '.$label.' ne se corrige pas');
			}

			$cOperationDebt = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_DEBT);
			$this->assertEquals(1, $cOperationDebt->count(), $accountingType.' : une dette');
			$this->assertEquals(NULL, $cOperationDebt->first()['entryKey'], $accountingType.' : la dette ne se corrige pas');

			$this->assertEquals(0, $cOperation->find(fn($eOperation) => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], ['6', '7']))->count(), $accountingType.' : aucun compte de résultat');

			$summary = OpeningLib::summarizeOpening($cOperation, OpeningLib::getResultOperation($eFinancialYearPrevious, $eFinancialYearNext, '', ''));
			$this->assertTrue($summary['isBalanced'], $accountingType.' : la proposition s\'équilibre avec le résultat');

			$this->clean($eFinancialYearPrevious, $eFinancialYearNext);
			$year += 4;

		}

	}

	public function testBuildCorrectionsRefusesForgedKeys(): void {

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage(1950, FinancialYear::CASH);

		$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
		$keyProven = $this->findByDocument($cOperation, 'constatée')['entryKey'];

		foreach([
			'clé absente' => 'stock-99999999',
			'dette' => 'receivable-'.$this->findByDocument($cOperation, 'dette')['eOperationSource']['id'],
			'créance saisie à la main' => 'receivable-'.$this->findByDocument($cOperation, 'manuelle')['eOperationSource']['id'],
			'constatation saisie à la main' => 'receivable-'.$this->findByDocument($cOperation, 'saisie')['eOperationSource']['id'],
		] as $label => $key) {

			$refused = FALSE;

			try {
				EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => [$key => '10']]);
			} catch(\NotExpectedAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, $label.' : refusée');

		}

		$refused = FALSE;

		try {
			EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => [$keyProven => '150']]);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'une créance retenue au-delà de son montant est refusée');

		foreach(['stock-31000000' => 'un stock', $keyProven => 'une créance'] as $key => $label) {

			$refused = FALSE;

			try {
				EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => [$key => '-10']]);
			} catch(\FailAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, $label.' retenu en négatif est refusé');

		}

		$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => ['stock-31000000' => '1000', $keyProven => '60']]);
		$this->assertEquals([$keyProven => 60.0], $corrections, 'une valeur inchangée n\'est pas une correction');

	}

	/**
	 * Le stock retenu à 600, la créance constatée de 100 retenue à 60, puis réglée de 60 ou de 100, et la
	 * créance de la facture importée de 200 retenue à 150, puis réglée de 200. Le résultat du premier
	 * exercice ne garde de la créance constatée que l'écart entre ce qui est encaissé et la valeur retenue,
	 * et rien de la facture importée ni du règlement de la dette.
	 */
	public function testOpenWithCorrections(): void {

		$year = 1960;

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			foreach([60.00, 100.00] as $cashed) {

				$label = $accountingType.', encaissée '.$cashed;

				[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage($year, $accountingType);

				$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
				$keyProven = $this->findByDocument($cOperationProposal, 'constatée')['entryKey'];
				$keyInvoice = $this->findByDocument($cOperationProposal, 'facture')['entryKey'];

				$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => ['stock-31000000' => '600', $keyProven => '60', $keyInvoice => '150']]);

				// Aucun journal coché : au bilan d'entrée, les journaux extournables le sont tous.
				OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], $corrections);

				$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $label.' : l\'exercice ouvert est équilibré');

				$cOperation = \journal\Operation::model()
					->select(['accountLabel', 'type', 'amount', 'isOpening', 'journalCode'])
					->whereFinancialYear($eFinancialYearNext)
					->getCollection();

				// Le bilan d'ouverture lit les à-nouveaux et le résultat de l'exercice clos, en OD de bilan, sans les
				// extournes ni la reprise de la dépréciation (BalanceSheetLib::applyOpeningCondition()).
				$eJournalCodeOpening = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
				$cOperationOpening = $cOperation->find(fn($eOperation) => (
					$eOperation['journalCode']->is($eJournalCodeOpening) and
					($eOperation['isOpening'] or \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], (string)\account\AccountSetting::RESULT_CLASS))
				));
				$openingDebit = round(array_sum($cOperationOpening->find(fn($eOperation) => $eOperation['type'] === \journal\Operation::DEBIT)->getColumn('amount')), 2);
				$openingCredit = round(array_sum($cOperationOpening->find(fn($eOperation) => $eOperation['type'] === \journal\Operation::CREDIT)->getColumn('amount')), 2);
				$this->assertEquals($openingDebit, $openingCredit, $label.' : le bilan d\'ouverture s\'équilibre seul');

				$sum = function(string $class, string $type) use($cOperation): float {
					return round(array_sum($cOperation->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class) and $eOperation['type'] === $type)->getColumn('amount')), 2);
				};

				$this->assertEquals(600.0, $sum('31', \journal\Operation::DEBIT), $label.' : le stock à sa valeur retenue');
				$this->assertEquals(380.0, $sum('411', \journal\Operation::DEBIT), $label.' : les créances à leur nominal au 411');

				if($accountingType === FinancialYear::CASH) {

					$this->assertEquals(150.0, $sum('411', \journal\Operation::CREDIT), $label.' : chemin (a), le règlement partiel, la créance constatée et la constatation saisie contre-passées');
					$this->assertEquals(90.0, $sum('491', \journal\Operation::CREDIT), $label.' : les deux dépréciations en à-nouveau, 40 et 50');
					$this->assertEquals(40.0, $sum('491', \journal\Operation::DEBIT), $label.' : chemin (a), la créance constatée reprise au même jour, pas la facture');
					$this->assertEquals(40.0, $sum('781', \journal\Operation::CREDIT), $label.' : chemin (a), la reprise au produit');

					// Le règlement d'une créance contre-passée entre au produit (FecLib::acceptSettlement() faux),
					// celui de la facture importée solde le 411 (FecLib::isAccrualImported()).
					$this->settle($eFinancialYearNext, '70600000', $cashed);
					$this->settle($eFinancialYearNext, '41100000', 200.00);

					$resultExpected = round($cashed - 60.0, 2);

				} else {

					$this->assertEquals(50.0, $sum('411', \journal\Operation::CREDIT), $label.' : chemin (b), seule la constatation saisie est contre-passée, avec le règlement partiel');
					$this->assertEquals(90.0, $sum('491', \journal\Operation::CREDIT), $label.' : chemin (b), les deux écarts en dépréciation, 40 et 50');
					$this->assertEquals(0.0, $sum('491', \journal\Operation::DEBIT), $label.' : chemin (b), la reprise reste au geste de l\'exploitant');

					// Le règlement d'une créance non contre-passée solde le 411 (FecLib::isAccruedAtClosing(),
					// FecLib::isAccrualImported()).
					$this->settle($eFinancialYearNext, '41100000', $cashed);
					$this->settle($eFinancialYearNext, '41100000', 200.00);

					$resultExpected = 0.0;

				}

				$this->assertEquals($resultExpected, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : le résultat ne garde de la créance constatée que l\'écart à la valeur retenue, rien de la facture importée');

				// La dette reportée au 401 sans correction : son règlement la solde, hors du résultat.
				$this->settle($eFinancialYearNext, '40100000', 80.00, \journal\Operation::DEBIT);

				$this->assertEquals($resultExpected, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $label.' : le règlement de la dette n\'entre pas au résultat');

				$cOperationDebt = \journal\Operation::model()
					->select(['type', 'amount'])
					->whereFinancialYear($eFinancialYearNext)
					->whereAccountLabel('LIKE', '401%')
					->getCollection();
				$debtDebit = array_sum($cOperationDebt->find(fn($eOperation) => $eOperation['type'] === \journal\Operation::DEBIT)->getColumn('amount'));
				$debtCredit = array_sum($cOperationDebt->find(fn($eOperation) => $eOperation['type'] === \journal\Operation::CREDIT)->getColumn('amount'));
				$this->assertEquals([80.0, 80.0], [round($debtDebit, 2), round($debtCredit, 2)], $label.' : la dette reportée puis soldée');

				$this->assertEquals(490.0, $sum('108', \journal\Operation::DEBIT), $label.' : l\'écart total, 400 de stock, 40 et 50 de créances, au compte de l\'exploitant');

				$this->clean($eFinancialYearPrevious, $eFinancialYearNext);
				$year += 4;

			}

		}

	}

	/**
	 * Le bilan d'ouverture se relit par la requête de l'écran et du PDF (BalanceSheetModelLib::getSheet()) :
	 * le stock à sa valeur retenue, les créances à leur nominal et leur écart en dépréciation, et l'exercice
	 * équilibré, que l'exercice clos ait été tenu en trésorerie ou à l'engagement.
	 */
	public function testOpeningDocument(): void {

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $i => $accountingType) {

			[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage(1940 + 4 * $i, $accountingType);

			$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
			$keyProven = $this->findByDocument($cOperationProposal, 'constatée')['entryKey'];
			$keyInvoice = $this->findByDocument($cOperationProposal, 'facture')['entryKey'];

			OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => ['stock-31000000' => '600', $keyProven => '60', $keyInvoice => '150']]));

			FinancialYearLib::deleteCache($this->eStructure);
			$eFinancialYearNext = FinancialYearLib::getById($eFinancialYearNext['id']);

			$sheet = \overview\BalanceSheetModelLib::getSheet($eFinancialYearNext, FinancialYearLib::getPreviousFinancialYear($eFinancialYearNext), DocumentLib::OPENING_DETAILED, TRUE)['sheet'];

			$supplies = \overview\BalanceSheetModelLib::findPost($sheet, \overview\BalanceSheetModelLib::ASSETS, 'supplies');
			$customers = \overview\BalanceSheetModelLib::findPost($sheet, \overview\BalanceSheetModelLib::ASSETS, 'customers');

			$this->assertEquals([TRUE, TRUE], [$supplies !== NULL, $customers !== NULL], $accountingType.' : le stock et les créances sont au bilan d\'ouverture');

			if($supplies === NULL or $customers === NULL) {
				continue;
			}

			$this->assertEquals(600.0, $supplies['currentNet'], $accountingType.' : le stock à sa valeur retenue');
			$this->assertEquals([360.0, 90.0, 270.0], [$customers['currentBrut'], $customers['currentDepreciation'], $customers['currentNet']], $accountingType.' : les créances à leur nominal, l\'écart en dépréciation');
			$this->assertEquals(['total' => 1370.0, 'equity' => 1260.0, 'debts' => 110.0], array_intersect_key(array_map(floatval(...), $sheet['figures']), array_flip(['total', 'equity', 'debts'])), $accountingType.' : le bilan d\'ouverture équilibré, l\'écart total au 108');

			$this->clean($eFinancialYearPrevious, $eFinancialYearNext);

		}

	}

	public function testReceivableRetainedAtZero(): void {

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage(1990, FinancialYear::ACCRUAL);

		$keyProven = $this->findByDocument(EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext), 'constatée')['entryKey'];

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => [$keyProven => '0']]));

		$amounts = \journal\Operation::model()
			->whereFinancialYear($eFinancialYearNext)
			->whereAccountLabel('LIKE', '491%')
			->getColumn('amount');

		$this->assertEquals([100.0], array_map(floatval(...), $amounts), 'une créance retenue à zéro reste au 411, entièrement dépréciée');
		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), 'l\'exercice ouvert est équilibré');

	}

	/**
	 * Le même décor ouvert vers un second micro-BA : rien ne s'y corrige, et la créance de la facture
	 * importée y entre à son nominal. Cet exercice clos à son tour, le premier exercice au réel lit
	 * l'à-nouveau de la facture, dont l'ouverture a remplacé le hash : la facture ne le désigne plus, et la
	 * créance reportée depuis N−2 ne se corrige pas.
	 */
	public function testCarriedForwardIsNotCorrectable(): void {

		[$eFinancialYearFirst, $eFinancialYearPrevious] = $this->stage(2010, FinancialYear::CASH, FinancialYear::MICRO_BA);

		$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearFirst, $eFinancialYearPrevious), 'micro-BA vers micro-BA : pas de bilan d\'entrée');

		$cOperationWrite = OpeningLib::getRetainedEarningsToWrite($eFinancialYearFirst, $eFinancialYearPrevious, '');
		$this->assertTrue($cOperationWrite->notEmpty(), 'micro-BA vers micro-BA : des à-nouveaux');
		$this->assertEquals(0, $cOperationWrite->find(fn($eOperation) => $eOperation->offsetExists('entryKey'))->count(), 'micro-BA vers micro-BA : aucune ligne ne porte de clé de correction');

		$keyInvoice = $this->findByDocument(EntryBalanceLib::getProposal($eFinancialYearFirst, $eFinancialYearPrevious), 'facture')['entryKey'];

		// Une correction qui parviendrait à open() hors du bilan d'entrée n'y est pas lue.
		OpeningLib::open($eFinancialYearFirst, $eFinancialYearPrevious, [], [$keyInvoice => 150.0]);

		$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearPrevious), 'micro-BA vers micro-BA : l\'exercice ouvert est équilibré');
		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYearPrevious)->whereAccountLabel('LIKE', '491%')->count(), 'micro-BA vers micro-BA : aucune dépréciation');

		// Même raccourci que stage() : seul compte l'état clos.
		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => '2012-02-01']);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = '2012-02-01';

		$eFinancialYearNext = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => '2012-01-01',
			'endDate' => '2012-12-31',
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => self::INDIVIDUAL,
		], origin: 'onboarding');

		$this->assertTrue(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), 'le second micro-BA vers le réel : bilan d\'entrée');

		$cOperationReceivable = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext)
			->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['type'] === \journal\Operation::DEBIT);

		$this->assertTrue($cOperationReceivable->find(fn($eOperation) => round($eOperation['amount'], 2) >= 200.0)->notEmpty(), 'le 411 reporté, agrégé en trésorerie, comprend la créance de la facture');
		$this->assertEquals(0, $cOperationReceivable->find(fn($eOperation) => $eOperation['entryKey'] !== NULL)->count(), 'une créance reportée depuis N−2 ne se corrige pas');

		$this->clean($eFinancialYearFirst, $eFinancialYearPrevious, $eFinancialYearNext);

	}

	/**
	 * La dépréciation d'une créance qui comprend de la TVA se limite à son montant hors taxes
	 * (BOI-BIC-PROV-40-20 § 230), au rapport de sa pièce ; une créance sans TVA se déprécie de tout
	 * l'écart. Valeurs posées à la main depuis le texte, la valeur retenue saisie TTC :
	 * - la créance constatée de 120 dont 20 de TVA, retenue à 60 : 60 × 100 / 120 = 50 ;
	 * - la facture importée de 240 dont 40 de TVA, retenue à 150 : 90 × 200 / 240 = 75 ;
	 * - deux clients constatés sous une même pièce, 120 dont 20 et 105,50 dont 5,50, retenus à 0 : 100 et
	 *   100, chacun au rapport de sa constatation et non au rapport mêlé (106,43 et 93,57), et le premier
	 *   à 100 et non 105,50 quand l'avoir d'un troisième client à 5,5 % s'écrit entre eux ;
	 * - la facture à deux taux de 225,50 dont 25,50 de TVA, retenue à 112,75 : 112,75 × 200 / 225,50 = 100 ;
	 * - l'acompte de 60 dont 10 de TVA et la finale qui le reprend, de 60 dont 10, retenus à 0 : 60 × 50 / 60
	 *   = 50 chacun, la TVA à régulariser de l'acompte au 44587 n'étant pas la TVA de la créance ;
	 * - la créance de 120 dont 20 de la facture qui établit une vente constatée, retenue à 0 : 120 × 100 /
	 *   120 = 100, la TVA de la constatation retranchée du collecté de la pièce ;
	 * - la créance de 120 dont 20 de la facture qui établit un avoir constaté, retenue à 0 : 120 × 100 / 120
	 *   = 100, la TVA de l'avoir rendue au collecté de la pièce ;
	 * - la créance de 60 dont 10 de la finale qui reprend un acompte et établit une constatation, retenue à
	 *   0 : 60 × 50 / 60 = 50, la reprise de l'acompte écartée et la constatation retranchée.
	 * Le stock retenu à 600 laisse 400 au compte de l'exploitant, plus les dépréciations.
	 */
	public function testDepreciationExcludesVat(): void {

		$year = 1900;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			// Au livre des recettes, aucun bilan d'entrée : il n'y a rien à déprécier.
			if($accountingMode === FinancialYear::CASH_RECEIPTS) {

				$eFinancialYearPrevious = $this->makeFinancialYear(['status' => FinancialYear::CLOSE, 'taxSystem' => FinancialYear::MICRO_BA, 'accountingMode' => FinancialYear::CASH_RECEIPTS]);
				$this->assertFalse(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $this->makeFinancialYear(['accountingMode' => FinancialYear::CASH_RECEIPTS])), $label.' : pas de bilan d\'entrée');

				return;

			}

			foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

				foreach($hasVat ? [60.00, 120.00] : [60.00] as $cashed) {

					$labelCase = $label.', '.$accountingType.', encaissée '.$cashed;

					[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stage($year, $accountingType, vat: $hasVat);

					$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

					$amounts = ['stock-31000000' => '600'];
					$amounts[$this->findByDocument($cOperationProposal, 'constatée')['entryKey']] = '60';
					$amounts[$this->findByDocument($cOperationProposal, 'facture')['entryKey']] = '150';

					if($hasVat) {
						foreach($cOperationProposal->find(fn($eOperation) => $eOperation['document'] === 'D-journée' and $eOperation['entryKey'] !== NULL) as $eOperation) {
							$amounts[$eOperation['entryKey']] = '0';
						}
						$amounts[$this->findByDocument($cOperationProposal, 'deux taux')['entryKey']] = '112.75';
						$amounts[$this->findByDocument($cOperationProposal, 'acompte')['entryKey']] = '0';
						$amounts[$this->findByDocument($cOperationProposal, 'finale')['entryKey']] = '0';
						$amounts[$this->findByDocument($cOperationProposal, 'établie')['entryKey']] = '0';
						$amounts[$this->findByDocument($cOperationProposal, 'avoir établi')['entryKey']] = '0';
						$amounts[$this->findByDocument($cOperationProposal, 'finale établie')['entryKey']] = '0';
					}

					OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => $amounts]));

					$this->assertTrue(FinancialYearLib::isBalanced($eFinancialYearNext), $labelCase.' : l\'exercice ouvert est équilibré');

					$cOperation = \journal\Operation::model()
						->select(['accountLabel', 'type', 'amount', 'isOpening'])
						->whereFinancialYear($eFinancialYearNext)
						->getCollection();

					$sum = fn(string $class, string $type, bool $isOpening) => round(array_sum($cOperation->find(fn($eOperation) => (
						\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class) and
						$eOperation['type'] === $type and
						$eOperation['isOpening'] === $isOpening
					))->getColumn('amount')), 2);

					$depreciations = $cOperation
						->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], '491') and $eOperation['type'] === \journal\Operation::CREDIT)
						->getColumn('amount');
					$depreciations = array_map(fn($amount) => round($amount, 2), $depreciations);
					sort($depreciations);

					if($hasVat) {

						$this->assertEquals([50.0, 50.0, 50.0, 50.0, 75.0, 100.0, 100.0, 100.0, 100.0, 100.0], $depreciations, $labelCase.' : une dépréciation hors taxes par créance');
						$this->assertEquals(1175.0, $sum('108', \journal\Operation::DEBIT, TRUE), $labelCase.' : 400 de stock et 775 de dépréciations au compte de l\'exploitant');

					} else {

						$this->assertEquals([40.0, 50.0], $depreciations, $labelCase.' : sans TVA, tout l\'écart en dépréciation');
						$this->assertEquals(490.0, $sum('108', \journal\Operation::DEBIT, TRUE), $labelCase.' : 400 de stock et 90 de dépréciations au compte de l\'exploitant');

					}

					if($accountingType === FinancialYear::CASH) {

						// Chemin (a) : les constatations sont contre-passées, leur dépréciation reprise au même jour.
						$reversed = $hasVat ? 250.0 : 40.0;
						$this->assertEquals($reversed, $sum('491', \journal\Operation::DEBIT, FALSE), $labelCase.' : chemin (a), la dépréciation des constatations reprise');
						$this->assertEquals($reversed, $sum('781', \journal\Operation::CREDIT, FALSE), $labelCase.' : chemin (a), la reprise au produit');

						// L'encaissement d'une créance contre-passée entre au produit et à la TVA collectée.
						if($hasVat) {
							$this->settle($eFinancialYearNext, '70600000', round($cashed * 100 / 120, 2));
							$this->settle($eFinancialYearNext, '44571000', round($cashed * 20 / 120, 2));
						} else {
							$this->settle($eFinancialYearNext, '70600000', $cashed);
						}

						// La créance constatée : − 100 contre-passés, l'encaissé hors taxes, 50 repris. Les deux clients
						// retenus à 0 : − 100 et 100 repris chacun. L'avoir contre-passé et non remboursé : + 100.
						$resultExpected = $hasVat
							? round($cashed * 100 / 120 - 50.0 + 100.0, 2)
							: round($cashed - 60.0, 2);

					} else {

						$this->assertEquals(0.0, $sum('491', \journal\Operation::DEBIT, FALSE), $labelCase.' : chemin (b), la reprise reste au geste de l\'exploitant');

						$this->settle($eFinancialYearNext, '41100000', $cashed);

						$resultExpected = 0.0;

					}

					$this->assertEquals($resultExpected, \overview\IncomeStatementLib::computeResult($eFinancialYearNext), $labelCase.' : le résultat ne garde que l\'écart entre l\'encaissé et la valeur retenue, hors taxes');

					$this->clean($eFinancialYearPrevious, $eFinancialYearNext);
					$year += 4;

				}

			}

		});

	}

	/**
	 * Le règlement tel que l'import l'écrit, au premier jour du mois suivant l'ouverture : la pièce de
	 * trésorerie que FecLib produirait, contre la banque, au compte que l'appelant lui donne, au crédit pour
	 * un encaissement et au débit pour un décaissement. Le choix de ce compte, au produit, au 411 ou au 401,
	 * est celui de FecLib et ses tests le portent : ce test le suppose et éprouve ce que l'ouverture laisse
	 * au résultat.
	 */
	private function settle(FinancialYear $eFinancialYearNext, string $accountLabel, float $amount, string $type = \journal\Operation::CREDIT): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$typeBank = match($type) {
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
		};

		foreach([['512', '51200000', $typeBank], [substr($accountLabel, 0, 3), $accountLabel, $type]] as [$accountNumber, $label, $typeLine]) {

			// Comme le décor de l'exercice clos : la pièce que l'import aurait écrite, sans passer par la saisie.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearNext,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				'accountNumber' => $accountNumber,
				'accountLabel' => $label,
				'date' => substr($eFinancialYearNext['startDate'], 0, 4).'-02-01',
				'description' => 'Règlement',
				'document' => 'R-1',
				'documentDate' => substr($eFinancialYearNext['startDate'], 0, 4).'-02-01',
				'amount' => $amount,
				'type' => $typeLine,
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/**
	 * Le verdict rendu après le panneau de la durée restante recompte ce qui manque avec ce que l'écran porte déjà :
	 * un montant de 0 est saisi, un champ vide ne l'est pas, et une rubrique dont tout est saisi ne se nomme plus.
	 */
	public function testMissingAfterTypedValues(): void {

		$typed = EntryBalanceLib::getTypedKeys([
			'duration' => ['asset-2' => '60', 'asset-3' => ''],
			'amount' => ['treasury-bank-1' => '0'],
		]);

		$this->assertEquals(['asset-2' => TRUE, 'treasury-bank-1' => TRUE], $typed, 'un 0 est saisi, un champ vide non');

		$cOperation = new \Collection([
			new \journal\Operation(['entryKey' => 'asset-2', 'entryRule' => EntryBalanceLib::RULE_ASSET, 'entryRequired' => TRUE]),
			new \journal\Operation(['entryKey' => 'asset-3', 'entryRule' => EntryBalanceLib::RULE_ASSET, 'entryRequired' => TRUE]),
			new \journal\Operation(['entryKey' => 'treasury-bank-1', 'entryRule' => EntryBalanceLib::RULE_TREASURY, 'entryRequired' => TRUE]),
			new \journal\Operation(['entryKey' => NULL, 'entryRule' => EntryBalanceLib::RULE_ASSET, 'entryRequired' => FALSE]),
		]);

		$this->assertEquals(1, EntryBalanceLib::getMissing($cOperation, $typed), 'seule la durée du second bien manque');
		$this->assertEquals([EntryBalanceLib::RULE_ASSET], EntryBalanceLib::getMissingRules($cOperation, $typed), 'la trésorerie saisie ne se nomme plus');

		try {
			EntryBalanceLib::getTypedKeys(['amount' => '0']);
			$this->assertTrue(FALSE, 'un montant posté hors tableau est refusé');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, 'un montant posté hors tableau est refusé');
		}

		try {
			EntryBalanceLib::getBookPreview($this->makeFinancialYear(['status' => FinancialYear::CLOSE, 'closeDate' => '1931-02-01']), $this->makeFinancialYear([]), []);
			$this->assertTrue(FALSE, 'le recompte est refusé hors d\'un bilan d\'entrée après un livre');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, 'le recompte est refusé hors d\'un bilan d\'entrée après un livre');
		}

	}

}
?>
