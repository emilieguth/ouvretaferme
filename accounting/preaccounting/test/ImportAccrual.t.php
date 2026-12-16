<?php
namespace preaccounting;

/**
 * L'import à l'engagement (bout 12 de l'étude), derrière la porte `FinancialYear::isAccrualEnabled()`.
 *
 * L'import d'un mois écrit d'abord les documents du mois, chacun sous sa propre empreinte
 * (`Invoice.accountingHash`, `Invoicing.accountingHash`, `Sale.accountingHash`), puis les règlements du
 * mois, chacun sous la sienne, et lettre le tiers dès qu'un règlement le solde (`LetteringLib`). Un
 * règlement dont le document n'est pas encore importé attend, et l'écran le dit. Une vente sans document
 * n'entre qu'une fois son mois échu (D6). Un document dont un règlement est déjà passé en comptabilité
 * sans lui reste sur le circuit d'aujourd'hui, avec ses règlements.
 *
 * Le document est daté du premier jour de l'exercice et le mouvement du jour : deux mois, deux imports,
 * ce qui prouve que chaque pièce entre le mois qui est le sien.
 *
 * Lancement : dev/test package=preaccounting file=ImportAccrual
 */
class ImportAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Le compte des encaissements par cagnotte, un compte client du plan de la structure de référence (classe 41 exigée). */
	private const ACCOUNT_WALLET = '4197';

	/** Les quatre régimes : deux empreintes et un lettrage à l'engagement, une seule empreinte ailleurs. */
	public function testInvoiceAndPaymentAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$vat = $hasVat ? 20.00 : 0.0;

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertDiffer(NULL, $invoiceHash, $label.' : la facture porte sa propre empreinte');
				$this->assertDiffer($invoiceHash, $paymentHash, $label.' : deux pièces, deux empreintes');

				$document = $this->aggregateOperations($invoiceHash);
				$this->assertEquals(120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client au débit du TTC');
				$this->assertEquals(-(120.00 - $vat), $this->sumFromClass($document, self::ACCOUNT_SALE), $label.' : le produit au crédit du HT');
				$this->assertEquals(-$vat, $this->sumFromClass($document, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : la TVA en attente');
				$this->assertEquals(0.0, $this->sumFromClass($document, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : pas de banque dans la pièce du document');
				$this->assertVatLinesFollowTheirOrigin($invoiceHash, $hasVat ? 1 : 0, $label);

				$payment = $this->aggregateOperations($paymentHash);
				$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au débit');
				$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client soldé');
				$this->assertEquals($vat, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : l\'attente soldée');
				$this->assertEquals(-$vat, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA collectée');
				$this->assertEquals(0.0, $this->sumFromClass($payment, self::ACCOUNT_SALE), $label.' : aucun produit dans la pièce du règlement');

				$this->assertLettered([$invoiceHash, $paymentHash], $label);

			} else {

				$this->assertEquals(NULL, $invoiceHash, $label.' : la facture n\'a pas d\'empreinte, son règlement porte tout');

				// Le livre des recettes n'écrit que le côté des produits, sur son compte unique
				$payment = $this->aggregateOperations($paymentHash);
				$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : pas de client');
				$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : pas de TVA en attente');
				$this->assertEquals(-(120.00 - $vat), $this->sumFromClass($payment, \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS), $label.' : le produit dans la pièce du règlement');
				$this->assertEquals([], $this->getLetterings([$paymentHash]), $label.' : rien à lettrer');

			}

		});

	}

	/** Un règlement dont la facture n'est pas importée attend, et l'écran sait dire pourquoi. */
	public function testPaymentWaitsForItsDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$ignored = $this->import('invoice', $this->getPaymentMonth());

		$this->assertTrue($ignored, 'attente : l\'import signale qu\'il a laissé quelque chose de côté');
		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'attente : le règlement n\'est pas importé');
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'attente : la facture d\'un autre mois non plus');

		$ePaymentScreen = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', $this->getPaymentMonth(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment))
			->first();

		$this->assertEquals(ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED, ImportLib::getIgnoredReason($ePaymentScreen), 'attente : la raison est celle du document');

		$this->import('invoice', $this->getDocumentMonth());

		$this->assertDiffer(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'attente : la facture entre avec son mois');
		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'attente : pas le règlement, qui est d\'un autre mois');

		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'attente : le règlement entre une fois sa facture écrite');
		$this->assertLettered([\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], $paymentHash], 'attente');

	}

	/**
	 * Deux règlements : le premier pose une lettre partielle, le second la passe en majuscules sur les trois lignes. Un règlement
	 * seul solde toujours sa facture, l'écart en compte d'attente (`Payment::getAccountingGap()`) : c'est
	 * avec deux règlements que le tiers reste ouvert entre les deux.
	 */
	public function testLetteringWaitsForTheBalance(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->createPayment($eInvoice, 60.00, $this->getMethodTransfer());
		$this->createPayment($eInvoice, 60.00, $this->getMethodTransfer());

		$ePaymentFirst = $this->reconcileInvoicePayment($eInvoice, 60.00)['payment'];

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$firstHash = \payment\PaymentLib::getById($ePaymentFirst['id'])['accountingHash'];

		$this->assertDiffer(NULL, $firstHash, 'partiel : le premier règlement est importé');
		$this->assertEquals(-60.00, $this->sumFromClass($this->aggregateOperations($firstHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'partiel : il solde sa part');
		$letterings = $this->getLetterings([$invoiceHash, $firstHash]);
		$this->assertTrue(count($letterings) === 2 and count(array_unique($letterings)) === 1 and preg_match('/^[a-z]+@$/', first($letterings)) === 1, 'partiel : la facture et le premier règlement forment un groupe partiel, en minuscules et sans date, tant que le client doit encore : '.implode(', ', $letterings));

		$ePaymentSecond = $this->reconcileInvoicePayment($eInvoice, 60.00)['payment'];

		$this->import('invoice', $this->getPaymentMonth());

		$secondHash = \payment\PaymentLib::getById($ePaymentSecond['id'])['accountingHash'];
		$this->assertDiffer(NULL, $secondHash, 'partiel : le solde est importé');
		$this->assertLettered([$invoiceHash, $firstHash, $secondHash], 'partiel', 3);

	}

	/**
	 * Une facture taxée d'une structure que son historique dit non redevable sur tout l'exercice : la
	 * TVA suit le document. Le produit et la TVA collectée gardent leur taux et leur règle, sans quoi la
	 * déclaration, qui filtre sur la règle, perdrait une TVA dont le 445 porte pourtant le solde. Une
	 * facture sans TVA du même jour garde la règle du régime.
	 */
	public function testTaxedInvoiceKeepsItsVatWhateverTheHistory(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => TRUE]);

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);
		[$eInvoiceNoVat] = $this->createInvoiceReconciled(self::ITEMS_NO_VAT, 120.00);

		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => FALSE],
			'effectiveAt' => $this->getFinancialYear()['startDate'],
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		$this->assertFalse(\structure\ConfigurationLib::getHasVatByDate($this->eStructure, \Clock::date()), 'prémisse : l\'historique dit la structure non redevable au jour du règlement');

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$document = $this->getVatByAccount(\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash']);
		$payment = $this->getVatByAccount(\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);
		$documentNoVat = $this->getVatByAccount(\selling\InvoiceLib::getById($eInvoiceNoVat['id'])['accountingHash']);

		$this->assertEquals([self::ACCOUNT_SALE, 20.0, \journal\Operation::VAT_STD_COLLECTED], $document[self::ACCOUNT_SALE], 'le produit garde le taux et la règle de sa facture');
		$this->assertEquals([\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 20.0, \journal\Operation::VAT_STD_COLLECTED], $payment[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT], 'la TVA collectée au règlement garde son taux et sa règle');
		$this->assertEquals([self::ACCOUNT_SALE, 0.0, \journal\Operation::VAT_0], $documentNoVat[self::ACCOUNT_SALE], 'sans TVA dans la facture, la règle reste celle du régime');

	}

	/** Une vente sans facture attend la fin de son mois, puis entre, et ne se facture plus qu'à part de la facturation mensuelle. */
	public function testSaleEntersOnceItsMonthIsOver(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

		$this->import('sale', $this->getPaymentMonth());

		$this->assertEquals(NULL, \selling\SaleLib::getById($eSale['id'])['accountingHash'], 'D6 : une vente du mois en cours n\'entre pas');
		$this->assertEquals(1, \selling\SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']])->count(), 'D6 : elle peut encore être facturée');
		$this->assertTrue($this->getSaleForInvoicing($eSale['id'])->acceptGenerateCommonInvoice(), 'D6 : et l\'écran de la vente le propose');

		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$this->import('sale', $this->getDocumentMonth());

		$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];
		$this->assertDiffer(NULL, $saleHash, 'D6 : une vente d\'un mois échu entre');

		$document = $this->aggregateOperations($saleHash);
		$this->assertEquals(120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'D6 : le client au débit du TTC');
		$this->assertEquals(-100.00, $this->sumFromClass($document, self::ACCOUNT_SALE), 'D6 : le produit au crédit du HT');

		// Depuis le 2026-12-09, la vente importée se facture seule et la facture reprend sa pièce (`InvoiceImportedSale`)
		$this->assertEquals(1, \selling\SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']])->count(), 'D6 : une vente importée se facture encore');
		$this->assertTrue($this->getSaleForInvoicing($eSale['id'])->acceptGenerateCommonInvoice(), 'D6 : et l\'écran de la vente le propose');

		$cSaleMonthly = \selling\SaleLib::getForMonthlyInvoice($this->getStructureAccounting(), substr($this->getFinancialYear()['startDate'], 0, 7), NULL);
		$this->assertFalse(array_any($cSaleMonthly->getArrayCopy(), fn($eSaleMonthly) => in_array($eSale['id'], explode(',', $eSaleMonthly['list']), FALSE)), 'D6 : ni par la facturation mensuelle');

	}

	/** Une facture dont le règlement est passé en trésorerie avant l'engagement n'a jamais de pièce de tiers. */
	public function testDocumentSettledBeforeAccrualStaysOnTodayCircuit(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'reprise : le règlement est importé en trésorerie');
		$this->assertEquals(-100.00, $this->sumFromClass($this->aggregateOperations($paymentHash), self::ACCOUNT_SALE), 'reprise : avec le produit');

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$this->import('invoice', $this->getDocumentMonth());

		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'reprise : la facture n\'entre pas une seconde fois');

		$fec = $this->generateInvoice($this->getInvoiceForFec($eInvoice['id']));
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateFec($fec), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'reprise : l\'export ne lui écrit pas de pièce de tiers non plus');

	}

	/** Une facture électronique reçue à la TVA exigible à l'encaissement : le fournisseur (401) est lettré par son règlement. */
	public function testPurchaseInvoicingLettered(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, self::VAT_DUE_ON_PAYMENT);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

		$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoicingHash, 'achat : la facture reçue porte son empreinte');
		$this->assertDiffer(NULL, $paymentHash, 'achat : et son règlement la sienne');

		$document = $this->aggregateOperations($invoicingHash);
		$this->assertEquals(-120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur au crédit du TTC');
		$this->assertEquals(100.00, $this->sumFromClass($document, self::ACCOUNT_PURCHASE), 'achat : la charge au débit du HT');
		$this->assertEquals(20.00, $this->sumFromClass($document, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'achat : la TVA déductible en attente');
		$this->assertVatLinesFollowTheirOrigin($invoicingHash, 1, 'achat');

		$payment = $this->aggregateOperations($paymentHash);
		$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'achat : la banque au crédit');
		$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur soldé');

		$this->assertLettered([$invoicingHash, $paymentHash], 'achat');

	}

	/**
	 * Un fournisseur dont la fiche porte son compte (`ThirdParty::supplierAccountNumber`) le reçoit à la
	 * place du 401 collectif, sur la pièce de la facture comme sur celle du règlement, que le lettrage
	 * rapproche alors sur ce compte. Cas vu le 01/10/2026 sur une structure : OVH en 401OVHCL importé au 401.
	 */
	public function testPurchaseInvoicingOnSupplierAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$accountLabel = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.strtoupper(substr(uniqid(), -5));

		// Sans build() : ses étapes format, accrual et taken jugent une saisie, le décor pose seulement un
		// fournisseur qui porte déjà un compte au format, que personne d'autre ne porte
		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur à compte propre '.uniqid(),
			'supplierAccountNumber' => $accountLabel,
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['seller' => $eThirdParty]);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

		$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$document = $this->aggregateOperations($invoicingHash);
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(-120.00, $document[$accountLabel] ?? 0.0, 'la facture crédite le compte du fournisseur : '.implode(', ', array_keys($document)));
		$this->assertEquals(120.00, $payment[$accountLabel] ?? 0.0, 'le règlement le débite : '.implode(', ', array_keys($payment)));
		$this->assertFalse(array_key_exists(\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), $document + $payment), 'le 401 collectif n\'est pas écrit');

		$this->assertLettered([$invoicingHash, $paymentHash], 'compte propre');

	}

	/**
	 * Le règlement d'un achat solde le compte que la pièce de la facture porte au journal, et non celui
	 * que la fiche du fournisseur donne le jour du règlement : entrée au 401 collectif, la facture y est
	 * soldée même si le fournisseur a reçu un compte depuis ; entrée sur un compte, elle y reste soldée
	 * quand la fiche en change. Sans cela les deux pièces ne se lettrent pas.
	 */
	public function testPurchaseSettlementFollowsTheJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$collective = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

		foreach([
			'compte fournisseur posé après' => [NULL, $this->getSupplierAccountLabel(), $collective],
			'compte fournisseur changé' => [$accountLabel = $this->getSupplierAccountLabel(), $this->getSupplierAccountLabel(), $accountLabel],
		] as $label => [$accountLabelDocument, $accountLabelNext, $expected]) {

			// Sans build() : ses étapes format, accrual et taken jugent une saisie, le décor pose seulement un
			// fournisseur dont le compte, quand il en porte un, est déjà au format et n'est à personne d'autre
			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Fournisseur du décor '.uniqid(),
				'supplierAccountNumber' => $accountLabelDocument,
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['seller' => $eThirdParty]);

			$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

			$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
			$this->assertEquals(-120.00, $this->aggregateOperations((string)$invoicingHash)[$expected] ?? 0.0, $label.' : la facture est entrée sur '.$expected);

			// Sans build(), pour la même raison
			$eThirdParty['supplierAccountNumber'] = $accountLabelNext;
			\thirdParty\ThirdPartyLib::update($eThirdParty, ['supplierAccountNumber']);

			$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

			$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

			$payment = $this->aggregateOperations((string)$paymentHash);

			$this->assertEquals(120.00, $payment[$expected] ?? 0.0, $label.' : le règlement débite le compte de la facture : '.implode(', ', array_keys($payment)));
			$this->assertFalse(array_key_exists($accountLabelNext, $payment), $label.' : et non le compte que la fiche porte depuis');

			$this->assertLettered([$invoicingHash, $paymentHash], $label);

		}

	}

	/**
	 * Une facture électronique émise entre par sa propre pièce, qu'elle vienne d'une facture de vente
	 * transmise à la plateforme ou qu'elle ait été émise directement sur la plateforme, sans facture de
	 * vente derrière elle (une seule dans le parc au 02/10/2026, sur 249). Son acheteur est le tiers :
	 * son compte Client s'écrit à la place du 411 collectif, et le règlement solde le compte que la
	 * pièce de la facture porte au journal, que la fiche ait reçu son compte après ou en ait changé.
	 */
	public function testInvoicingOutSettlementFollowsTheJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$collective = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		foreach(['transmise', 'émise sur la plateforme'] as $origin) {

			foreach(['compte posé avant', 'compte posé après', 'compte changé'] as $situation) {

				$label = 'facture '.$origin.', '.$situation;

				$accountLabel = $this->getCustomerAccountLabel();
				$accountLabelNext = $this->getCustomerAccountLabel();

				// Sans build() : il juge une saisie, le décor pose seulement un acheteur au nom que personne d'autre ne porte
				$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Acheteur du décor '.uniqid()]);
				\thirdParty\ThirdPartyLib::create($eThirdParty);

				if($situation !== 'compte posé après') {
					$this->setThirdPartyCustomerAccount($eThirdParty, $accountLabel);
				}

				$expected = ($situation === 'compte posé après') ? $collective : $accountLabel;

				$eInvoicing = ($origin === 'transmise') ? $this->createInvoicingOutFromInvoice($eThirdParty) : $this->createInvoicingOutFromPlatform($eThirdParty);

				$this->import('invoice', $this->getPaymentMonth());

				$invoicingHash = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
				$this->assertDiffer(NULL, $invoicingHash, $label.' : la facture électronique entre par sa propre pièce');

				$document = $this->aggregateOperations((string)$invoicingHash);
				$this->assertEquals(120.00, $document[$expected] ?? 0.0, $label.' : la facture débite '.$expected.' : '.implode(', ', array_keys($document)));

				if($situation !== 'compte posé avant') {
					$this->setThirdPartyCustomerAccount($eThirdParty, $accountLabelNext);
				}

				$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 120.00, 'Virement client du décor'));

				$this->import('invoice', $this->getPaymentMonth());

				$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
				$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement est importé');

				$payment = $this->aggregateOperations((string)$paymentHash);

				$this->assertEquals(-120.00, $payment[$expected] ?? 0.0, $label.' : le règlement crédite le compte de la facture : '.implode(', ', array_keys($payment)));
				$this->assertFalse(array_key_exists($accountLabelNext, $payment), $label.' : et non un compte que la fiche porte depuis');

				$this->assertLettered([$invoicingHash, $paymentHash], $label);

			}

		}

	}

	/**
	 * Le pendant côté vente, demandé le 02/10/2026 : un client dont le tiers porte son compte
	 * (`ThirdParty::customerAccountNumber`) le reçoit à la place du 411 collectif, sur la pièce de la
	 * facture comme sur celle de son règlement par la banque, que le lettrage rapproche sur ce compte.
	 * L'export FEC écrit le même compte, et non le 411 suivi du numéro du client.
	 */
	public function testInvoiceOnCustomerAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$accountLabel = $this->getCustomerAccountLabel();

		[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($this->createCustomerOnAccount($accountLabel));

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$document = $this->aggregateOperations($invoiceHash);
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(120.00, $document[$accountLabel] ?? 0.0, 'la facture débite le compte du client : '.implode(', ', array_keys($document)));
		$this->assertEquals(-120.00, $payment[$accountLabel] ?? 0.0, 'le règlement le crédite : '.implode(', ', array_keys($payment)));
		$this->assertFalse(array_key_exists(\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $document + $payment), 'le 411 collectif n\'est pas écrit');
		$this->assertEquals(-100.00, $this->sumFromClass($document, self::ACCOUNT_SALE), 'le produit reste au crédit du HT');

		$this->assertLettered([$invoiceHash, $paymentHash], 'compte du client');

		$this->assertEquals(
			[$accountLabel, $accountLabel],
			$this->getReceivableLabels($this->generateInvoice($this->getInvoiceForFec($eInvoice['id']))),
			'export : la pièce de la facture et celle du règlement sur le compte du client'
		);

	}

	/** Une vente au compte de son client, réglée en caisse : la caisse solde ce compte et non le collectif. */
	public function testSaleOnCustomerAccountSettledByCash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$accountLabel = $this->getCustomerAccountLabel();
		$eCustomer = $this->createCustomerOnAccount($accountLabel);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, ['customer' => $eCustomer, 'type' => $eCustomer['type']], withPayment: FALSE);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$this->import('sale', $this->getDocumentMonth());

		$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];
		$this->assertDiffer(NULL, $saleHash, 'compte du client en caisse : la vente entre avec son mois');

		$document = $this->aggregateOperations($saleHash);
		$this->assertEquals(120.00, $document[$accountLabel] ?? 0.0, 'la vente débite le compte du client : '.implode(', ', array_keys($document)));
		$this->assertEquals([$accountLabel], $this->getReceivableLabels($this->generateSale($this->getSaleForFec($eSale['id']))), 'export : la pièce de la vente sur le compte du client');

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0);

		$this->assertCashSettles($eCash, $saleHash, 'compte du client en caisse');

		$settlement = $this->aggregateOperations(\cash\CashLib::getById($eCash['id'])['accountingHash']);
		$this->assertEquals(-120.00, $settlement[$accountLabel] ?? 0.0, 'la caisse crédite le compte du client : '.implode(', ', array_keys($settlement)));

	}

	/**
	 * Le règlement solde le compte que la pièce de son document porte au journal, et non celui que la
	 * fiche du tiers donne le jour du règlement, sans quoi rien ne se lettre. Une facture entrée au 411
	 * collectif y est soldée même si le tiers a reçu un compte depuis. L'export, qui récrit la pièce de
	 * la facture avec celle du règlement, suit la fiche du tiers pour les deux.
	 */
	public function testBankSettlementFollowsTheCollectiveOfItsDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$collective = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);
		$accountLabel = $this->getCustomerAccountLabel();
		$eCustomer = $this->createCustomerWithThirdParty();

		[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($eCustomer);

		$this->import('invoice', $this->getDocumentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$this->assertEquals(120.00, $this->aggregateOperations($invoiceHash)[$collective] ?? 0.0, 'compte posé après : la facture est entrée au 411 collectif');

		$this->setCustomerAccount($eCustomer, $accountLabel);

		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(-120.00, $payment[$collective] ?? 0.0, 'compte posé après : le règlement solde le 411 collectif de la facture : '.implode(', ', array_keys($payment)));
		$this->assertFalse(array_key_exists($accountLabel, $payment), 'compte posé après : et non le compte reçu depuis');

		$this->assertLettered([$invoiceHash, $paymentHash], 'compte posé après');

		$this->assertEquals(
			[$accountLabel, $accountLabel],
			$this->getReceivableLabels($this->generateInvoice($this->getInvoiceForFec($eInvoice['id']))),
			'compte posé après : l\'export écrit les deux pièces sur le compte de la fiche'
		);

	}

	/** Une facture entrée sur le compte de son client y reste soldée quand la fiche du tiers en change. */
	public function testBankSettlementFollowsTheAccountOfItsDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$accountLabel = $this->getCustomerAccountLabel();
		$accountLabelNext = $this->getCustomerAccountLabel();
		$eCustomer = $this->createCustomerOnAccount($accountLabel);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($eCustomer);

		$this->import('invoice', $this->getDocumentMonth());

		$this->setCustomerAccount($eCustomer, $accountLabelNext);

		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertDiffer($accountLabel, $accountLabelNext, 'compte changé : deux comptes distincts');
		$this->assertEquals(-120.00, $payment[$accountLabel] ?? 0.0, 'compte changé : le règlement solde le compte de la facture : '.implode(', ', array_keys($payment)));
		$this->assertFalse(array_key_exists($accountLabelNext, $payment), 'compte changé : et non le nouveau compte de la fiche');

		$this->assertLettered([$invoiceHash, $paymentHash], 'compte changé');

	}

	/** La caisse suit la même règle : une vente entrée au 411 collectif y est soldée, compte reçu depuis ou non. */
	public function testCashSettlementFollowsTheCollectiveOfItsDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$collective = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);
		$accountLabel = $this->getCustomerAccountLabel();
		$eCustomer = $this->createCustomerWithThirdParty();

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, ['customer' => $eCustomer, 'type' => $eCustomer['type']], withPayment: FALSE);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$this->import('sale', $this->getDocumentMonth());

		$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];
		$this->assertEquals(120.00, $this->aggregateOperations((string)$saleHash)[$collective] ?? 0.0, 'caisse, compte posé après : la vente est entrée au 411 collectif');

		$this->setCustomerAccount($eCustomer, $accountLabel);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0);

		$this->importCash();

		$cashHash = \cash\CashLib::getById($eCash['id'])['accountingHash'];
		$this->assertDiffer(NULL, $cashHash, 'caisse, compte posé après : la ligne est importée');

		$settlement = $this->aggregateOperations((string)$cashHash);

		$this->assertEquals(-120.00, $settlement[$collective] ?? 0.0, 'caisse, compte posé après : la caisse solde le 411 collectif de la vente : '.implode(', ', array_keys($settlement)));
		$this->assertFalse(array_key_exists($accountLabel, $settlement), 'caisse, compte posé après : et non le compte reçu depuis');

		$this->assertLettered([$saleHash, $cashHash], 'caisse, compte posé après');

		$this->assertEquals(
			[$accountLabel],
			$this->getReceivableLabels($this->generateCash($this->getCashForFec($eCash['id']))),
			'caisse, compte posé après : l\'export écrit la pièce de caisse sur le compte de la fiche, comme celle de la vente'
		);

	}

	/** Un client lié à un tiers qui ne porte pas de compte reste au 411 collectif, facture et règlement. */
	public function testInvoiceOfThirdPartyWithoutAccountStaysOnCollective(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($this->createCustomerWithThirdParty());

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$collective = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		$document = $this->aggregateOperations($invoiceHash);
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(120.00, $document[$collective] ?? 0.0, 'sans compte : la facture au 411 collectif : '.implode(', ', array_keys($document)));
		$this->assertEquals(-120.00, $payment[$collective] ?? 0.0, 'sans compte : le règlement aussi : '.implode(', ', array_keys($payment)));

		$this->assertLettered([$invoiceHash, $paymentHash], 'sans compte');

	}

	/**
	 * En trésorerie le compte du client ne s'écrit nulle part : le règlement porte le produit contre la
	 * banque à l'import, et l'export garde sa contrepartie suivie du numéro du client. La facture n'est
	 * réglée qu'à moitié : c'est le reste dû qui s'exporte sur une contrepartie, un document soldé n'en a pas.
	 */
	public function testCustomerAccountIgnoredInCashAccounting(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$accountLabel = $this->getCustomerAccountLabel();

		[$eInvoice, $ePayment] = $this->createInvoiceReconciledForCustomer($this->createCustomerOnAccount($accountLabel), 60.00);

		$this->import('invoice', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'trésorerie : le règlement est importé');

		$payment = $this->aggregateOperations($paymentHash);
		$this->assertEquals(-50.00, $this->sumFromClass($payment, self::ACCOUNT_SALE), 'trésorerie : le produit dans la pièce du règlement');
		$this->assertFalse(array_key_exists($accountLabel, $payment), 'trésorerie : le compte du client n\'est pas écrit à l\'import : '.implode(', ', array_keys($payment)));

		$fec = $this->aggregateFec($this->generateInvoice($this->getInvoiceForFec($eInvoice['id'])));
		$this->assertEquals(60.00, $this->sumFromClass($fec, \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'trésorerie : l\'export porte le reste dû en compte d\'attente : '.implode(', ', array_keys($fec)));
		$this->assertFalse(array_key_exists($accountLabel, $fec), 'trésorerie : et non sur le compte du client');

	}

	/** Supprimer une pièce délettre ce qu'elle soldait et rend au document sa liberté. */
	public function testDeleteByHashUnlettersAndReleasesTheDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertLettered([$invoiceHash, $paymentHash], 'suppression');

		\journal\OperationLib::deleteByHash($paymentHash);

		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'suppression : le règlement redevient à importer');
		$this->assertEquals([], $this->getLetterings([$invoiceHash]), 'suppression : la facture est délettrée, plus rien ne la solde');
		$this->assertDiffer(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'suppression : la pièce de la facture reste');

		\journal\OperationLib::deleteByHash($invoiceHash);

		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'suppression : la facture redevient à importer');
		$this->assertEquals(0, \journal\Operation::model()->whereHash('IN', [$invoiceHash, $paymentHash])->count(), 'suppression : plus aucune écriture');

	}

	/**
	 * Une facture importée à l'engagement porte une pièce de tiers : elle ne s'annule plus tant que
	 * cette pièce existe, comme une vente importée ne se facture plus (D6). Sans règlement, pour que
	 * seule l'empreinte de la facture tienne la garde.
	 */
	public function testImportedInvoiceCannotBeCanceled(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->setInvoiceGenerated($this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE)));

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->assertTrue(\selling\InvoiceLib::getById($eInvoice['id'])->acceptStatusCanceled(), 'annulation : possible avant l\'import');

		$this->import('invoice', $this->getDocumentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoiceHash, 'annulation : la facture sans règlement entre à l\'engagement');
		$this->assertFalse(\selling\InvoiceLib::getById($eInvoice['id'])->acceptStatusCanceled(), 'annulation : refusée tant que la pièce existe');

		\journal\OperationLib::deleteByHash($invoiceHash);

		$this->assertTrue(\selling\InvoiceLib::getById($eInvoice['id'])->acceptStatusCanceled(), 'annulation : possible de nouveau une fois la pièce supprimée');

	}

	/** Une vente entrée à l'engagement puis réglée en caisse : la caisse solde le client, sans second produit. */
	public function testCashSettlesImportedSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$this->import('sale', $this->getDocumentMonth());

		$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];
		$this->assertDiffer(NULL, $saleHash, 'caisse sur vente : la vente entre avec son mois');

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0);

		$this->assertCashSettles($eCash, $saleHash, 'caisse sur vente');

	}

	/** Une facture entrée à l'engagement puis réglée en caisse, même pièce. */
	public function testCashSettlesImportedInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->import('invoice', $this->getDocumentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$this->assertDiffer(NULL, $invoiceHash, 'caisse sur facture : la facture entre avec son mois');

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$eCash = $this->createCashSelling($eInvoice, $this->createPayment($eInvoice, 120.00), 120.00, 20.0);

		$this->assertCashSettles($eCash, $invoiceHash, 'caisse sur facture');

	}

	/** D7 : une vente réglée en caisse avant d'entrer n'a jamais de pièce de tiers, la journée de caisse porte son produit. */
	public function testCashSaleStaysOnTodayCircuit(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0);

		$this->import('sale', $this->getDocumentMonth());

		$this->assertEquals(NULL, \selling\SaleLib::getById($eSale['id'])['accountingHash'], 'D7 : une vente réglée en caisse n\'entre pas en pièce de tiers');

		$this->importCash();

		$cashHash = \cash\CashLib::getById($eCash['id'])['accountingHash'];
		$this->assertDiffer(NULL, $cashHash, 'D7 : la ligne de caisse est importée');

		$piece = $this->aggregateOperations($cashHash);
		$this->assertEquals(120.00, $this->sumFromClass($piece, $this->getRegister()['accountNumber']), 'D7 : la caisse au débit du TTC');
		$this->assertEquals(-100.00, $this->sumFromClass($piece, self::ACCOUNT_SALE), 'D7 : avec son produit');
		$this->assertEquals(0.0, $this->sumFromClass($piece, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'D7 : sans tiers');
		$this->assertEquals([], $this->getLetterings([$cashHash]), 'D7 : rien à lettrer');

	}

	/** Un règlement par cagnotte d'un document importé : le compte de cagnotte solde le client, comme la banque. */
	public function testWalletSettlesImportedSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setWalletCustomerAccountNumber(self::ACCOUNT_WALLET);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$this->import('sale', $this->getDocumentMonth());

		$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];
		$this->assertDiffer(NULL, $saleHash, 'cagnotte : la vente entre avec son mois');

		// Le mode cagnotte n'accepte qu'un client dont la cagnotte est ouverte, ce que le règlement lit sur le client de sa vente
		\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 200.00);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale['customer'] = \selling\CustomerLib::getById($eSale['customer']['id']);

		$ePayment = $this->createPayment($eSale, 120.00, $this->getMethodWallet());

		$this->assertTrue($ePayment['methodWallet']->notEmpty(), 'cagnotte : le règlement a débité la cagnotte du client');

		$this->import('wallet', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'cagnotte : le règlement est importé');

		$settlement = $this->aggregateOperations($paymentHash);
		$this->assertEquals(120.00, $this->sumFromClass($settlement, self::ACCOUNT_WALLET), 'cagnotte : le compte de cagnotte au débit du TTC');
		$this->assertEquals(-120.00, $this->sumFromClass($settlement, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'cagnotte : le client soldé');
		$this->assertEquals(20.00, $this->sumFromClass($settlement, \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'cagnotte : l\'attente soldée');
		$this->assertEquals(-20.00, $this->sumFromClass($settlement, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'cagnotte : la TVA collectée');
		$this->assertEquals(0.0, $this->sumFromClass($settlement, self::ACCOUNT_SALE), 'cagnotte : aucun produit dans la pièce du règlement');

		$this->assertLettered([$saleHash, $paymentHash], 'cagnotte');

	}

	/**
	 * En trésorerie, une structure qui tient sa cagnotte sur le 411 (en prod, 90 pièces importées
	 * ainsi) écrit un règlement par cagnotte avec une ligne de tiers sans que rien ne soit à l'engagement :
	 * la raison « document pas encore importé » ne lui est pas opposée, le règlement entre comme
	 * aujourd'hui, 411 contre produit.
	 */
	public function testWalletOnReceivableAccountStaysImportableInCashAccounting(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setWalletCustomerAccountNumber(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

		\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 200.00);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$eSale['customer'] = \selling\CustomerLib::getById($eSale['customer']['id']);

		$ePayment = $this->createPayment($eSale, 120.00, $this->getMethodWallet());

		$ePaymentScreen = ResumeLib::getPayments($this->getStructureAccounting(), 'wallet', $this->getPaymentMonth(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment))
			->first();

		$this->assertEquals(120.00, $this->sumFromClass($this->aggregateFec($ePaymentScreen['operations']), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'cagnotte 411 : la pièce porte bien une ligne 411, la cagnotte');
		$this->assertEquals(NULL, ImportLib::getIgnoredReason($ePaymentScreen), 'cagnotte 411 : rien ne l\'écarte en trésorerie');

		$this->import('wallet', $this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$this->assertDiffer(NULL, $paymentHash, 'cagnotte 411 : le règlement est importé');
		$this->assertEquals(NULL, \selling\SaleLib::getById($eSale['id'])['accountingHash'], 'cagnotte 411 : la vente n\'a pas de pièce à elle');

		$settlement = $this->aggregateOperations($paymentHash);
		$this->assertEquals(120.00, $this->sumFromClass($settlement, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'cagnotte 411 : la cagnotte au débit du TTC');
		$this->assertEquals(-100.00, $this->sumFromClass($settlement, self::ACCOUNT_SALE), 'cagnotte 411 : le produit dans la pièce du règlement, comme aujourd\'hui');
		$this->assertEquals(-20.00, $this->sumFromClass($settlement, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'cagnotte 411 : la TVA collectée');

	}

	/**
	 * Un acompte à l'engagement : la facture d'acompte et la finale entrent chacune avec leur règlement,
	 * l'avance (4191) et sa TVA à régulariser (44587) sont reprises par la finale, et le client est soldé
	 * pièce par pièce.
	 */
	public function testDepositTakenOverByTheFinal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$startDate = $this->getFinancialYear()['startDate'];

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

		$ePaymentDeposit = $this->createPayment($eSale, 60.00, $this->getMethodTransfer());
		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $ePaymentDeposit));
		\selling\Invoice::model()->update($eInvoiceDeposit, ['date' => $startDate]);
		$this->reconcileInvoicePayment($eInvoiceDeposit, 60.00);

		$eInvoiceFinal = $this->createInvoice($eSale);
		\selling\Invoice::model()->update($eInvoiceFinal, ['date' => $startDate]);
		$this->createPayment($eInvoiceFinal, 60.00, $this->getMethodTransfer());
		$ePaymentFinal = $this->reconcileInvoicePayment($eInvoiceFinal, 60.00)['payment'];

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$hashes = [
			'acompte' => \selling\InvoiceLib::getById($eInvoiceDeposit['id'])['accountingHash'],
			'règlement de l\'acompte' => \payment\PaymentLib::getById($ePaymentDeposit['id'])['accountingHash'],
			'finale' => \selling\InvoiceLib::getById($eInvoiceFinal['id'])['accountingHash'],
			'règlement de la finale' => \payment\PaymentLib::getById($ePaymentFinal['id'])['accountingHash'],
		];

		$all = [];

		foreach($hashes as $label => $hash) {

			$this->assertDiffer(NULL, $hash, 'acompte : la pièce « '.$label.' » est écrite');

			$piece = $this->aggregateOperations($hash);
			$this->assertEquals(0.0, round(array_sum($piece), 2), 'acompte : la pièce « '.$label.' » est équilibrée');

			foreach($piece as $account => $amount) {
				$all[$account] = round(($all[$account] ?? 0.0) + $amount, 2);
			}

		}

		$this->assertEquals(60.00, $this->sumFromClass($this->aggregateOperations($hashes['acompte']), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'acompte : le client doit l\'avance');
		$this->assertEquals(-60.00, $this->sumFromClass($this->aggregateOperations($hashes['acompte']), \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'acompte : l\'avance au crédit du 4191');

		$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'acompte : le client est soldé au bout des quatre pièces');
		$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'acompte : l\'avance est reprise');
		$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), 'acompte : la TVA à régulariser est reprise');
		$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'acompte : plus rien en attente');
		$this->assertEquals(-20.00, $this->sumFromClass($all, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'acompte : toute la TVA collectée');
		$this->assertEquals(-100.00, $this->sumFromClass($all, self::ACCOUNT_SALE), 'acompte : le produit une seule fois');
		$this->assertEquals(120.00, $this->sumFromClass($all, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'acompte : la banque a reçu le tout');

		$this->assertLettered([$hashes['acompte'], $hashes['règlement de l\'acompte']], 'acompte');
		$this->assertLettered([$hashes['finale'], $hashes['règlement de la finale']], 'finale');

	}

	/** Un avoir à l'engagement : le client au crédit, le produit au débit, et le remboursement le solde. */
	public function testCreditNoteRefunded(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems([[-120.00, 20.0]], withPayment: FALSE));
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->assertTrue(\selling\InvoiceLib::getById($eInvoice['id'])->isCreditNote(), 'avoir : la facture négative est un avoir');

		$this->createPayment($eInvoice, -120.00, $this->getMethodTransfer());

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])->first();

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Remboursement du décor FEC'),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'amount' => -120.00,
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoiceHash, 'avoir : la pièce de l\'avoir est écrite');
		$this->assertDiffer(NULL, $paymentHash, 'avoir : celle du remboursement aussi');

		$document = $this->aggregateOperations($invoiceHash);
		$this->assertEquals(-120.00, $this->sumFromClass($document, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'avoir : le client au crédit du TTC');
		$this->assertEquals(100.00, $this->sumFromClass($document, self::ACCOUNT_SALE), 'avoir : le produit au débit du HT');
		$this->assertEquals(20.00, $this->sumFromClass($document, \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'avoir : la TVA en attente au débit');

		$refund = $this->aggregateOperations($paymentHash);
		$this->assertEquals(-120.00, $this->sumFromClass($refund, \account\AccountSetting::BANK_ACCOUNT_CLASS), 'avoir : la banque au crédit');
		$this->assertEquals(120.00, $this->sumFromClass($refund, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'avoir : le client soldé');
		$this->assertEquals(-20.00, $this->sumFromClass($refund, \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'avoir : l\'attente soldée');
		$this->assertEquals(20.00, $this->sumFromClass($refund, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'avoir : la TVA collectée reprise');

		$this->assertLettered([$invoiceHash, $paymentHash], 'avoir');

	}

	/**
	 * Ce qu'une ligne de caisse écrit quand elle solde un document déjà entré : sa propre empreinte, que
	 * son règlement porte, la caisse contre le client pour le TTC, la TVA de l'attente au collecté, aucun
	 * produit, la lettre sur les deux pièces, et l'export qui retrouve la même pièce compte par compte.
	 */
	private function assertCashSettles(\cash\Cash $eCash, string $documentHash, string $label): void {

		$this->importCash();

		$eCash = $this->getCashForFec($eCash['id']);
		$cashHash = $eCash['accountingHash'];

		$this->assertDiffer(NULL, $cashHash, $label.' : la ligne est importée');
		$this->assertDiffer($documentHash, $cashHash, $label.' : sous sa propre empreinte');
		$this->assertEquals($cashHash, \payment\PaymentLib::getById($eCash['payment']['id'])['accountingHash'], $label.' : le règlement porte celle de la ligne');

		$settlement = $this->aggregateOperations($cashHash);
		$this->assertEquals(120.00, $this->sumFromClass($settlement, $this->getRegister()['accountNumber']), $label.' : la caisse au débit du TTC');
		$this->assertEquals(-120.00, $this->sumFromClass($settlement, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client soldé');
		$this->assertEquals(20.00, $this->sumFromClass($settlement, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : l\'attente soldée');
		$this->assertEquals(-20.00, $this->sumFromClass($settlement, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA collectée');
		$this->assertEquals(0.0, $this->sumFromClass($settlement, self::ACCOUNT_SALE), $label.' : aucun produit dans la pièce de caisse');

		$this->assertLettered([$documentHash, $cashHash], $label);

		$this->assertMatchesJournal($eCash, $this->generateCash($eCash));

	}

	/** La facture électronique d'une facture de vente du décor, transmise à la plateforme, dont l'acheteur est ce tiers. */
	private function createInvoicingOutFromInvoice(\thirdParty\ThirdParty $eThirdParty): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicing($this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE)));

		// Sans build() : la synchronisation pose l'acheteur que la plateforme donne, le décor pose ce tiers
		\invoicing\Invoicing::model()->update($eInvoicing, ['buyer' => $eThirdParty]);

		return \invoicing\InvoicingLib::getById($eInvoicing['id']);

	}

	/**
	 * Une facture électronique émise directement sur la plateforme, de 120 € à 20 % : aucune facture de
	 * vente derrière elle, les montants et l'acheteur que la synchronisation pose, une ligne sur le
	 * compte de vente du décor.
	 */
	private function createInvoicingOutFromPlatform(\thirdParty\ThirdParty $eThirdParty): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		// Sans build() : la synchronisation écrit ces valeurs telles que la plateforme les donne
		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'PLA-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => $eThirdParty,
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 100.00,
			'priceIncludingVat' => 120.00,
			'netPriceIncludingVat' => 120.00,
			'paymentAmount' => 120.00,
			'hasVat' => TRUE,
			'vat' => 20.00,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eLine = new \invoicing\Line([
			'invoicing' => $eInvoicing,
			'identifier' => '1',
			'name' => 'Ligne à 20 % du décor',
			'description' => '',
			'netPriceExcludingVat' => 100.00,
			'netPriceIncludingVat' => 120.00,
			'vatRate' => 20.0,
			'accountNumber' => self::ACCOUNT_SALE,
		]);

		\invoicing\LineLib::createIgnore($eLine);

		return \invoicing\InvoicingLib::getById($eInvoicing['id']);

	}

	/** Un compte Fournisseur au format de la fiche du tiers, que personne d'autre ne porte. */
	private function getSupplierAccountLabel(): string {

		return \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.strtoupper(substr(uniqid(), -5));

	}

	/** Un compte Client au format de la fiche du tiers, que personne d'autre ne porte. */
	private function getCustomerAccountLabel(): string {

		return \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.strtoupper(substr(uniqid(), -5));

	}

	/** Un client du décor dont le tiers porte ce compte Client. */
	private function createCustomerOnAccount(string $accountLabel): \selling\Customer {

		$eCustomer = $this->createCustomerWithThirdParty();

		$this->setCustomerAccount($eCustomer, $accountLabel);

		return $eCustomer;

	}

	/** Pose ce compte Client sur la fiche du tiers du client, à la place de celui qu'elle portait. */
	private function setCustomerAccount(\selling\Customer $eCustomer, string $accountLabel): void {

		$this->setThirdPartyCustomerAccount($eCustomer['thirdParty'], $accountLabel);

	}

	private function setThirdPartyCustomerAccount(\thirdParty\ThirdParty $eThirdParty, string $accountLabel): void {

		// Sans build() : ses étapes format, accrual et taken jugent une saisie, le décor pose seulement un
		// compte déjà au format, que personne d'autre ne porte
		$eThirdParty = new \thirdParty\ThirdParty([
			'id' => $eThirdParty['id'],
			'customerAccountNumber' => $accountLabel,
		]);

		\thirdParty\ThirdPartyLib::update($eThirdParty, ['customerAccountNumber']);

	}

	/**
	 * Une facture de ce client datée du premier jour de l'exercice, réglée par virement et rapprochée
	 * d'un mouvement du jour : `createInvoiceReconciled()` pour un autre client que celui du décor.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	private function createInvoiceReconciledForCustomer(\selling\Customer $eCustomer, float $paid = 120.00): array {

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, ['customer' => $eCustomer, 'type' => $eCustomer['type']], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		return [$eInvoice, $this->addPaymentReconciled($eInvoice, $paid)];

	}

	/** Les comptes de la classe des clients que portent ces lignes FEC, dans l'ordre des lignes. */
	private function getReceivableLabels(array $fec): array {

		return array_values(array_filter(
			array_column($fec, FecLib::FEC_COLUMN_ACCOUNT_LABEL),
			fn($label) => \account\AccountLabelLib::isFromClass((string)$label, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)
		));

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

	/** Le compte, le taux et la règle de TVA de chaque ligne d'un groupe, par compte sans ses zéros de fin. */
	private function getVatByAccount(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'vatRate', 'vatRule'])
			->whereHash($hash)
			->getCollection();

		$lines = [];

		foreach($cOperation as $eOperation) {
			$account = rtrim($eOperation['accountLabel'], '0');
			$lines[$account] = [$account, $eOperation['vatRate'], $eOperation['vatRule']];
		}

		return $lines;

	}

	/** Une ligne de TVA rattachée porte la règle de son écriture d'origine, ce que le contrôle d'intégrité exige (\vat\DevObserverLib::checkVatRules()). */
	private function assertVatLinesFollowTheirOrigin(string $hash, int $lines, string $label): void {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'vatRule', 'operation' => ['vatRule']])
			->whereHash($hash)
			->whereOperation('!=', NULL)
			->getCollection();

		$this->assertEquals($lines, $cOperation->count(), $label.' : '.$lines.' ligne(s) de TVA rattachée(s)');

		foreach($cOperation as $eOperation) {
			$this->assertEquals($eOperation['operation']['vatRule'], $eOperation['vatRule'], $label.' : la ligne '.$eOperation['accountLabel'].' porte la règle de son origine');
		}

	}

	/** La vente telle que l'écran de facturation la lit, avec ses règlements. */
	private function getSaleForInvoicing(int $id): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection() + ['cPayment' => \payment\PaymentTransactionLib::delegateBySale()])
			->whereId($id)
			->get();

	}

	/** Les lettres des lignes de tiers de ces groupes, avec leur date. */
	private function getLetterings(array $hashes): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'lettering', 'letteredAt'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection();

		$letterings = [];

		foreach($cOperation as $eOperation) {
			$letterings[] = $eOperation['lettering'].'@'.$eOperation['letteredAt'];
		}

		return $letterings;

	}

	/** Les lignes de tiers de ces groupes partagent une lettre, datée du jour du mouvement qui a soldé. */
	private function assertLettered(array $hashes, string $label, int $lines = 2): void {

		$letterings = array_values($this->getLetterings($hashes));

		$this->assertEquals($lines, count($letterings), $label.' : '.$lines.' lignes lettrées');
		$this->assertEquals(1, count(array_unique($letterings)), $label.' : une seule lettre, datée du jour du solde : '.implode(', ', $letterings));
		$this->assertTrue(str_ends_with((string)first($letterings), '@'.\Clock::date()), $label.' : lettrées au jour du mouvement');

	}

}
?>
