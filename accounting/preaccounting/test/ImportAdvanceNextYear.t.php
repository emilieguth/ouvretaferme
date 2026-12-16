<?php
namespace preaccounting;

/**
 * Le règlement reçu dans un exercice à l'engagement pour un document daté après sa clôture
 * (`FecPaymentLib::isAdvancePayment()`) : sans livraison dans l'exercice, il entre en acompte au 4191,
 * sa TVA collectée à l'encaissement contre le 44587, et la pièce du document le reprend dans l'exercice
 * suivant. Livrée dans l'exercice, la vente garde la pièce d'aujourd'hui.
 *
 * Le décor emprunte les deux derniers exercices de la structure hôte, tenus à l'engagement et ouverts
 * dans la transaction du test : le règlement tombe le 15 du dernier mois du premier, la facture le
 * premier jour du second.
 *
 * Lancement : dev/test package=preaccounting file=ImportAdvanceNextYear
 */
class ImportAdvanceNextYearTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];

	/**
	 * L'acompte et sa reprise, aux quatre régimes : à l'engagement le 4191 et le 44587 s'annulent sur les
	 * deux exercices, le produit n'entre qu'avec la facture, la TVA n'est collectée qu'une fois, et le
	 * client est soldé. Le livre des recettes n'a pas d'engagement : son règlement porte le produit.
	 */
	public function testAdvanceThenTakeover(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setHasVat($hasVat);
			$this->setAccountingMode($accountingMode);
			$this->setYears($accountingMode);

			[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00);

			$isAdvance = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->assertEquals($isAdvance, FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), $label.' : le règlement est un acompte à l\'engagement seulement');

			$this->assertEquals(1, $this->countReadyPayments($ePayment['paidAt']), $label.' : la synthèse compte le règlement prêt');
			$this->assertEquals(NULL, $this->getScreenPayment($ePayment)['ignoredReason'], $label.' : l\'écran du mois le prend');

			$this->import('invoice', $this->getMonth($ePayment['paidAt']));

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre dans son exercice');

			$payment = $this->aggregateOperations((string)$paymentHash);

			if($isAdvance === FALSE) {
				$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : pas d\'acompte au livre des recettes');
				return;
			}

			// La facture du décor porte sa TVA quel que soit l'assujettissement du jour, et l'acompte la suit : 100 hors taxe
			$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : l\'acompte au crédit du 4191, TTC');
			$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : aucun produit dans l\'exercice du règlement');
			$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : aucun client dans l\'exercice du règlement');
			$this->assertEquals(20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), $label.' : la TVA de l\'acompte au débit du 44587');
			$this->assertEquals(-20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : collectée à l\'encaissement');

			$this->import('invoice', $this->getMonth($eInvoice['date']));

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$this->assertDiffer(NULL, $invoiceHash, $label.' : la facture entre dans l\'exercice suivant');

			$total = $this->sumHashes([$paymentHash, $invoiceHash]);

			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : la facture reprend l\'acompte');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), $label.' : et sa TVA');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client est soldé');
			$this->assertEquals(-100.00, $this->sumFromClass($total, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le produit entre une fois, avec la facture');
			$this->assertEquals(-20.00, round($this->sumFromClass($total, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT) + $this->sumFromClass($total, '44588'), 2), $label.' : la TVA n\'est collectée qu\'une fois');

			$this->assertEquals(0.0, $this->sumFromClass($this->aggregateOperations((string)$invoiceHash), \account\AccountSetting::PRODUCT_ACCOUNT_CLASS) - $this->sumFromClass($total, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le produit est dans l\'exercice de la facture');

		});

		$this->setHasVat(TRUE);

	}

	/**
	 * Un acompte sur une prestation de services : sa TVA est exigible à l'encaissement (CGI, art. 269, 2, c), et sous l'option
	 * pour les débits aussi, l'option ne pouvant retarder l'exigibilité au-delà de l'encaissement d'un acompte
	 * (BOI-TVA-BASE-20-50-10). La taxe de l'acompte est collectée en N, et la facture de N+1 la reprend sans la collecter une
	 * seconde fois, que sa propre taxe attende l'encaissement au 44588 ou soit collectée au 44571 dès la facture.
	 */
	public function testServiceAdvanceWithoutDebitOption(): void {

		$this->checkServiceAdvance(\structure\Configuration::CASH, 'prestation, sans option pour les débits');

	}

	/** Le même acompte, sous l'option pour les débits. */
	public function testServiceAdvanceWithDebitOption(): void {

		$this->checkServiceAdvance(\structure\Configuration::DEBIT, 'prestation, option pour les débits');

	}

	private function checkServiceAdvance(string $vatChargeability, string $label): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		$eStructure = \structure\Structure::getConnected();
		$vatChargeabilityDecor = $eStructure->conf()['vatChargeability'];

		// Décor : l'exigibilité de la structure, sans historique, vaut pour toutes les dates (ConfigurationLib::getVatChargeabilityByDates())
		$eStructure->conf()['vatChargeability'] = $vatChargeability;

		try {

			$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

			// Décor : une prestation de services, que le formulaire de l'article choisit par sa nature
			\selling\Item::model()->whereSale($eSale)->update(['nature' => \selling\Item::SERVICE]);

			[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00, cSale: new \Collection([\selling\SaleLib::getById($eSale['id'])]));

			$this->assertTrue(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), $label.' : le règlement est un acompte');

			$this->import('invoice', $this->getMonth($ePayment['paidAt']));

			$paymentHash = (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
			$payment = $this->aggregateOperations($paymentHash);

			$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : 4191 au crédit en N, TTC');
			$this->assertEquals(20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), $label.' : 44587 au débit en N');
			$this->assertEquals(-20.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la TVA de l\'acompte collectée en N, au 44571');
			$this->assertEquals(0.0, $this->sumFromClass($payment, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : aucun produit en N');

			$this->import('invoice', $this->getMonth($eInvoice['date']));

			$invoiceHash = (string)\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
			$this->assertDiffer('', $invoiceHash, $label.' : la facture entre en N+1');

			$invoice = $this->aggregateOperations($invoiceHash);
			$total = $this->sumHashes([$paymentHash, $invoiceHash]);

			$this->assertEquals(0.0, $this->sumFromClass($invoice, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : la reprise en N+1 ne collecte pas une seconde fois au 44571');

			// Le chemin de la facture diffère : sous l'option, sa taxe est collectée au 44571 et la reprise l'en retire ; sans
			// elle, sa taxe attend au 44588 et la reprise l'y solde
			$linesVatSell = \journal\Operation::model()
				->whereHash($invoiceHash)
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT.'%')
				->count();

			$this->assertEquals($vatChargeability === \structure\Configuration::DEBIT ? 2 : 0, $linesVatSell, $label.' : les lignes du 44571 dans la pièce de la facture');
			$this->assertEquals(-20.00, $this->sumFromClass($total, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : 44571 collecté une seule fois sur les deux exercices');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : rien n\'attend au 44588');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), $label.' : le 44587 est soldé');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), $label.' : le 4191 est soldé');
			$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le client est soldé');
			$this->assertEquals(-100.00, $this->sumFromClass($invoice, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le produit entre en N+1');

		} finally {
			$eStructure->conf()['vatChargeability'] = $vatChargeabilityDecor;
		}

	}

	/** Un acompte partiel : la reprise porte ce que le règlement a versé, et le reste attend son règlement. */
	public function testPartialAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 60.00);

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));

		$paymentHash = (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(-60.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'partiel : 60 au 4191');
		$this->assertEquals(10.00, $this->sumFromClass($payment, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS), 'partiel : 10 au 44587');

		$this->import('invoice', $this->getMonth($eInvoice['date']));

		$invoiceHash = (string)\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$total = $this->sumHashes([$paymentHash, $invoiceHash]);

		$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'partiel : la facture reprend les 60');
		$this->assertEquals(60.00, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'partiel : le client doit encore 60');

	}

	/** Livrée dans l'exercice du règlement, la vente n'est pas un acompte : son règlement attend la facture, comme aujourd'hui. */
	public function testDeliveredBeforeClosingIsNotAnAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: TRUE, paid: 120.00);

		$this->assertFalse(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), 'livrée dans l\'exercice : pas d\'acompte');

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertTrue(
			$paymentHash === NULL or $this->sumFromClass($this->aggregateOperations($paymentHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS) === 0.0,
			'livrée dans l\'exercice : rien au 4191'
		);

	}

	/**
	 * Une facture de deux ventes, l'une livrée dans l'exercice du règlement, l'autre après : la dernière livraison tombe
	 * après la clôture, le règlement entier entre en acompte, et la clôture propose de constater la seule vente livrée,
	 * pour son montant.
	 */
	public function testMixedInvoiceAccruesTheDeliveredSale(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		$eSaleDelivered = $this->createSaleWithItems([[60.00, 20.0]], withPayment: FALSE);
		$eSaleLater = $this->createSaleWithItems([[60.00, 20.0]], withPayment: FALSE);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00, cSale: new \Collection([$eSaleDelivered, $eSaleLater]));

		// Décor : la première vente livrée dans l'exercice du règlement
		\selling\Sale::model()->update($eSaleDelivered, ['deliveredAt' => $this->getPreviousDate()]);

		$this->assertEquals(1, $this->countReadyPayments($ePayment['paidAt']), 'facture mixte : la synthèse compte l\'acompte prêt, comme l\'écran');
		$this->assertEquals(NULL, $this->getScreenPayment($ePayment)['ignoredReason'], 'facture mixte : l\'écran du mois le prend');

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));

		$paymentHash = (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertEquals(-120.00, $this->sumFromClass($this->aggregateOperations($paymentHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'facture mixte : le règlement entier au 4191');

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getPreviousFinancialYear();

		$candidates = array_values(array_filter(
			\financialYear\ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear)),
			fn(array $candidate) => ($candidate['eSale']['id'] ?? NULL) === $eSaleDelivered['id'] or ($candidate['eSale']['id'] ?? NULL) === $eSaleLater['id']
		));

		$this->assertEquals([$eSaleDelivered['id']], array_map(fn(array $candidate) => $candidate['eSale']['id'], $candidates), 'facture mixte : la clôture ne propose que la vente livrée');
		$this->assertEquals([50.00, 10.00, 60.00], [$candidates[0]['amountExcludingVat'] ?? NULL, $candidates[0]['vat'] ?? NULL, $candidates[0]['amountIncludingVat'] ?? NULL], 'facture mixte : pour son montant, 50 hors taxe et 10 de TVA');

		// La constatation validée, comme le point de clôture l'écrit
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$cOperationAccrual = \financialYear\ReconciliationLib::writeEntry(
			$eFinancialYear,
			\financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL, \financialYear\ReconciliationLib::CHECK_ACCRUAL),
			\financialYear\ClosingAccrualLib::getEntryLines($candidates, $cAccount, $eFinancialYear),
			'Factures à établir'
		);

		$productClass = (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS;
		$accrualHash = (string)$cOperationAccrual->first()['hash'];

		$this->assertEquals(-50.00, round($this->sumFromClass($this->sumHashes([$paymentHash, $accrualHash]), $productClass), 2), 'facture mixte : 706 vaut -50 dans l\'exercice du règlement, la vente livrée');

		// L'ouverture de l'exercice suivant extourne la constatation (OpeningLib::isReversing(), d'un engagement à l'autre)
		$this->assertTrue(\financialYear\OpeningLib::isReversing($eFinancialYear, $this->getFinancialYear()), 'facture mixte : l\'ouverture extourne la constatation');

		[, $ccOperationReversed] = \financialYear\OpeningLib::getReversableData($eFinancialYear, $this->getFinancialYear(), $accrualHash);

		$reversed = 0.0;

		foreach($ccOperationReversed as $cOperationReversed) {
			foreach($cOperationReversed as $eOperationReversed) {
				if(\account\AccountLabelLib::isFromClass($eOperationReversed['accountLabel'], $productClass)) {
					$reversed += ($eOperationReversed['type'] === \journal\Operation::DEBIT) ? $eOperationReversed['amount'] : -$eOperationReversed['amount'];
				}
			}
		}

		$this->import('invoice', $this->getMonth($eInvoice['date']));

		$invoiceHash = (string)\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];
		$invoiceProduct = $this->sumFromClass($this->aggregateOperations($invoiceHash), $productClass);

		$this->assertEquals(-100.00, $invoiceProduct, 'facture mixte : la facture porte ses deux ventes au 706');
		$this->assertEquals(-50.00, round($invoiceProduct + $reversed, 2), 'facture mixte : 706 vaut -50 dans l\'exercice suivant, avec l\'extourne');

	}

	/**
	 * Un achat réglé avant sa facture, sans période de service dans l'exercice : le 409 au TTC, aucune TVA déduite
	 * sans facture, puis la pièce de la facture solde le fournisseur par le 409 et déduit sa TVA à sa date.
	 */
	public function testPurchaseAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		$invoiceDate = $this->getFinancialYear()['startDate'];

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $invoiceDate, 'periodEndDate' => $invoiceDate]);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor', $this->getPreviousDate()), ['paidAt' => $this->getPreviousDate()]);

		$this->import('invoicing', $this->getMonth($this->getPreviousDate()), \invoicing\Invoicing::IN);

		$paymentHash = (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals(120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS), 'achat : 409 au débit, TTC');
		$this->assertEquals(0.0, $this->sumFromClass($payment, '4456'), 'achat : aucune TVA déduite sans facture');
		$this->assertEquals(0.0, $this->sumFromClass($payment, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), 'achat : aucune charge dans l\'exercice du règlement');

		$this->import('invoicing', $this->getMonth($invoiceDate), \invoicing\Invoicing::IN);

		$invoicingHash = (string)\invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'];
		$total = $this->sumHashes([$paymentHash, $invoicingHash]);

		$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS), 'achat : la facture solde le 409');
		$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'achat : le fournisseur est soldé');
		$this->assertEquals(20.00, $this->sumFromClass($total, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), 'achat : la TVA se déduit avec la facture');
		$this->assertEquals(0.0, $this->sumFromClass($total, \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'achat : rien n\'attend');

	}

	/**
	 * L'exercice du document tenu en trésorerie : sa pièce ne reprendrait pas l'acompte, et le produit n'entrerait dans
	 * aucun exercice. Le règlement n'est pas un acompte, et la synthèse le compte comme l'écran le montre.
	 */
	public function testNextYearInCashIsNotAnAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);
		$this->setTenue($this->getFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::OPEN);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00);

		$this->assertFalse(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), 'exercice suivant en trésorerie : pas d\'acompte');
		$this->assertEquals($this->getScreenPayment($ePayment)['ignoredReason'] === NULL ? 1 : 0, $this->countReadyPayments($ePayment['paidAt']), 'exercice suivant en trésorerie : la synthèse dit ce que l\'écran montre');

	}

	/**
	 * Aucun exercice ne couvre encore la date du document : la tenue de l'exercice du règlement vaut pour lui, et le
	 * règlement entre en acompte.
	 */
	public function testNoNextYearPresumesAccrual(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		// Le dernier exercice de la structure : rien ne couvre le lendemain de sa fin
		$eFinancialYearLast = \financialYear\FinancialYearLib::getAll()->sort(['endDate' => SORT_DESC])->first();

		$this->setTenue($eFinancialYearLast, \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);

		$invoiceDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));
		$paidAt = $eFinancialYearLast['startDate'];

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00, invoiceDate: $invoiceDate, paidAt: $paidAt);

		$this->assertTrue(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), 'sans exercice suivant : acompte, par la tenue de l\'exercice du règlement');
		$this->assertEquals(1, $this->countReadyPayments($paidAt), 'sans exercice suivant : la synthèse le compte prêt');
		$this->assertEquals(NULL, $this->getScreenPayment($ePayment)['ignoredReason'], 'sans exercice suivant : l\'écran le prend');

	}

	/** Une facture sans TVA : l'acompte n'écrit que la banque et le 4191. */
	public function testNoVatInvoiceWritesOnlyTheAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(FALSE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00, items: [[120.00, 0.0]]);

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));

		$payment = $this->aggregateOperations((string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

		$this->assertEquals(-120.00, $this->sumFromClass($payment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'sans TVA : 120 au 4191');
		$this->assertEquals([], array_keys(array_filter($payment, fn($amount, $accountLabel) => str_starts_with((string)$accountLabel, '445'), ARRAY_FILTER_USE_BOTH)), 'sans TVA : aucune ligne de TVA');
		$this->assertEquals(2, count($payment), 'sans TVA : la banque et le 4191 seulement');

		$this->setHasVat(TRUE);

	}

	/** La pièce d'acompte ne se défait pas tant que la pièce de sa facture la reprend. */
	public function testUndoTakenOverAdvanceIsRefused(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00);

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));
		$paymentHash = (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->import('invoice', $this->getMonth($eInvoice['date']));

		$this->assertEquals([$eInvoice['number']], \preaccounting\FecLib::getAdvanceTakeoverDocuments([$paymentHash]), 'la facture importée reprend l\'acompte');

		$refused = FALSE;

		try {
			\journal\OperationLib::deleteByHash($paymentHash);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'défaire l\'acompte avant sa facture est refusé');
		$this->assertDiffer([], $this->aggregateOperations($paymentHash), 'la pièce d\'acompte reste au journal');

		// Supprimer les écritures depuis le mouvement bancaire : la pièce du rapprochement n'en fait pas partie
		// (extractNotReconciliatedCashflowOperations()), le geste la laisse
		\journal\OperationLib::unlinkCashflow(\bank\CashflowLib::getById($ePayment['cashflow']['id']), 'delete');

		$this->assertEquals($paymentHash, (string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'depuis le mouvement : le règlement garde sa pièce d\'acompte');
		$this->assertDiffer([], $this->aggregateOperations($paymentHash), 'depuis le mouvement : la pièce d\'acompte reste au journal');

	}

	/**
	 * Un document déjà importé porte le client au journal : son règlement le solde, ce n'est pas un acompte, et la pièce
	 * du document ne reprend rien.
	 */
	public function testImportedDocumentIsNotAnAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00);

		$this->import('invoice', $this->getMonth($eInvoice['date']));

		$eInvoice = $this->getInvoiceForFec($eInvoice['id']);
		FecPaymentLib::fillInvoicesDelivery(new \Collection([$eInvoice]));

		$invoiceHash = (string)$eInvoice['accountingHash'];

		$this->assertDiffer('', $invoiceHash, 'document déjà importé : la facture entre la première');
		$this->assertFalse(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), 'document déjà importé : pas d\'acompte');
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateOperations($invoiceHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS), 'document déjà importé : sa pièce ne reprend aucun acompte');

		$this->import('invoice', $this->getMonth($ePayment['paidAt']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertTrue(
			$paymentHash === NULL or $this->sumFromClass($this->aggregateOperations($paymentHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS) === 0.0,
			'document déjà importé : rien au 4191'
		);

	}

	/**
	 * Un règlement de N rapproché d'un mouvement de N+1 entre dans N+1 : ce n'est pas un acompte, et la synthèse du mois
	 * de son règlement dit ce que l'écran montre.
	 */
	public function testLateCashflowIsNotAnAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 120.00, paidAt: $this->getFinancialYear()['startDate']);

		// Décor : un règlement daté avant son mouvement, comme une saisie à la main que le rapprochement ne redate pas
		\payment\Payment::model()->update($ePayment, ['paidAt' => $this->getPreviousDate()]);
		$ePayment = \payment\PaymentLib::getById($ePayment['id']);

		$this->assertFalse(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoice)), 'mouvement de N+1 : pas d\'acompte');
		$this->assertEquals($this->getScreenPayment($ePayment)['ignoredReason'] === NULL ? 1 : 0, $this->countReadyPayments($ePayment['paidAt']), 'mouvement de N+1 : la synthèse dit ce que l\'écran montre');

	}

	/**
	 * Le règlement d'une facture électronique reçue datée après N, payé en N et rapproché d'un mouvement de N+1, entre
	 * dans N+1 comme celui d'une facture : la synthèse ne le compte pas en acompte.
	 */
	public function testLateCashflowOnInvoicingIsNotAnAdvance(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		$invoiceDate = $this->getFinancialYear()['startDate'];

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $invoiceDate, 'periodEndDate' => $invoiceDate]);
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor', $invoiceDate), ['paidAt' => $this->getPreviousDate()]);

		$this->assertFalse(FecPaymentLib::isAdvancePayment($this->withDocument($ePayment, $eInvoicing)), 'facture électronique, mouvement de N+1 : pas d\'acompte');

		$screen = $this->getScreenPayment($ePayment, \invoicing\Invoicing::IN);

		$this->assertDiffer('absent de l\'écran', $screen['ignoredReason'], 'facture électronique, mouvement de N+1 : l\'écran montre le règlement');
		$this->assertEquals($screen['ignoredReason'] === NULL ? 1 : 0, $this->countReadyPayments($ePayment['paidAt'], \invoicing\Invoicing::IN), 'facture électronique, mouvement de N+1 : la synthèse dit ce que l\'écran montre');

	}

	/** L'écart d'un acompte ne compte pas ce qui sépare son montant de celui du document. */
	public function testAdvanceHasNoGap(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setYears(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePayment] = $this->createAdvance(deliveredInPrevious: FALSE, paid: 119.50);

		$this->assertEquals(0.0, $this->getScreenPayment($ePayment)['accountingGap'], 'acompte : aucun écart');

	}

	/** Les deux exercices à l'engagement, ouverts ; au livre des recettes, en trésorerie. */
	private function setYears(string $accountingMode): void {

		$accountingType = match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
			\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
		};

		$this->setTenue($this->getPreviousFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::OPEN);
		$this->setTenue($this->getFinancialYear(), $accountingMode, $accountingType, \financialYear\FinancialYear::OPEN);

	}

	/**
	 * Une facture datée du premier jour de l'exercice du jour, réglée le 15 du dernier mois de l'exercice
	 * précédent, sa vente livrée avec la facture ou dans l'exercice précédent.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	private function createAdvance(bool $deliveredInPrevious, float $paid, \Collection $cSale = new \Collection(), ?string $invoiceDate = NULL, ?string $paidAt = NULL, array $items = self::ITEMS_VAT): array {

		if($cSale->empty()) {
			$cSale = new \Collection([$this->createSaleWithItems($items, withPayment: FALSE)]);
		}

		$eInvoice = $cSale->count() === 1 ? $this->createInvoice($cSale->first()) : $this->createInvoiceOfSales($cSale);

		$invoiceDate ??= $this->getFinancialYear()['startDate'];
		$paidAt ??= $this->getPreviousDate();

		// Décor : une facture et une livraison datées dans le passé, que le formulaire ne propose pas
		\selling\Invoice::model()->update($eInvoice, ['date' => $invoiceDate]);

		foreach($cSale as $eSale) {
			\selling\Sale::model()->update($eSale, ['deliveredAt' => $deliveredInPrevious ? $paidAt : $invoiceDate]);
		}

		$this->createPayment($eInvoice, $paid, $this->getMethodTransfer());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])
			->find(fn($ePayment) => $ePayment['cashflow']->empty(), limit: 1, default: new \payment\Payment());

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $paid, 'Virement du décor', $paidAt),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => $eInvoice,
			'amount' => $paid,
		]));

		$eInvoice = $this->getInvoiceForFec($eInvoice['id']);
		FecPaymentLib::fillInvoicesDelivery(new \Collection([$eInvoice]));

		return [$eInvoice, \payment\PaymentLib::getById($ePayment['id'])];

	}

	private function createInvoiceOfSales(\Collection $cSale): \selling\Invoice {

		$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $cSale->first()['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => $cSale,
			'sales' => $cSale->getIds(),
		]);

		\selling\InvoiceLib::create($eInvoice);
		\selling\InvoiceLib::associateDocument($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	private function withDocument(\payment\Payment $ePayment, \Element $eDocument): \payment\Payment {

		$ePayment = clone $ePayment;
		$ePayment->setElement($eDocument);
		$ePayment['cashflow'] = \bank\CashflowLib::getById($ePayment['cashflow']['id']);

		return $ePayment;

	}

	private function sumHashes(array $hashes): array {

		$total = [];

		foreach($hashes as $hash) {
			foreach($this->aggregateOperations($hash) as $accountLabel => $amount) {
				$total[$accountLabel] = round(($total[$accountLabel] ?? 0.0) + $amount, 2);
			}
		}

		return $total;

	}

	private function countReadyPayments(string $date, string $direction = \invoicing\Invoicing::OUT): int {

		$month = substr($date, 0, 7);

		$cPayment = ResumeLib::countNotImportedPayments($this->getStructureAccounting(), [$month], 'invoice', $direction, accrual: TRUE);

		return $cPayment->offsetExists($month) ? $cPayment[$month]['count'] : 0;

	}

	private function getScreenPayment(\payment\Payment $ePayment, string $direction = \invoicing\Invoicing::OUT): \payment\Payment {

		$this->setAdminOnline();

		$from = $this->getMonth($ePayment['paidAt']);

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', $from, date('Y-m-t', strtotime($from)), $direction);

		ImportLib::applyIgnoredReasons($cPayment);

		return $cPayment->find(fn($e) => $e->is($ePayment), limit: 1, default: new \payment\Payment(['ignoredReason' => 'absent de l\'écran', 'accountingGap' => NULL]));

	}

	private function getPreviousFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getFinancialYearForDate($this->getPreviousDate(), \financialYear\FinancialYearLib::getAll());

	}

	/** Le 15 du dernier mois de l'exercice précédent. */
	private function getPreviousDate(): string {

		return date('Y-m-15', strtotime($this->getFinancialYear()['startDate'].' - 1 DAY'));

	}

	private function requirePreviousFinancialYear(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		return $this->assertTrue($this->getPreviousFinancialYear()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice qui précède celui du jour');

	}

	/** Décor : la tenue et le statut d'un exercice, écrits en base sans build(), le formulaire ne rouvrant pas un exercice. */
	private function setTenue(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, string $accountingType, string $status): void {

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'status' => $status]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getMonth(string $date): string {

		return substr($date, 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

	/** Décor : l'assujettissement posé sans build(), comme CrossFinancialYearTest. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
