<?php
namespace preaccounting;

/**
 * Le filet du lot 5 : ce que l'import écrit quand un document et son règlement ne tombent pas dans le
 * même exercice, ou quand le document ne peut plus entrer.
 *
 * Écrit au bout 33 pour fixer l'état du produit au 21/09/2026, cas par cas, chaque bout du lot 5
 * renversant les assertions qui le concernent et seulement celles-là. Depuis le bout 35, la pièce de
 * règlement suit son document (`FecPaymentLib::isAccrualPayment()`, D18 et D19) : elle solde une pièce
 * de tiers écrite ou constatée à la clôture, et ne porte le produit avec elle que pour un document
 * antérieur à tout exercice.
 *
 * Le décor emprunte les deux derniers exercices de la structure hôte : celui du jour, et celui qui le
 * précède. Leur tenue et leur statut sont réécrits dans la transaction du test.
 *
 * Lancement : dev/test package=preaccounting file=CrossFinancialYear
 */
class CrossFinancialYearTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/**
	 * Engagement puis trésorerie : la facture entrée l'an passé par sa pièce de tiers est réglée dans un
	 * exercice en trésorerie, et le règlement la solde par la pièce d'engagement quelle que soit la tenue
	 * de l'exercice où l'argent arrive (D19). Aux quatre régimes, le livre des recettes n'ayant jamais de
	 * pièce de tiers.
	 */
	public function testAccrualThenCashSettlesTheInvoice(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = 'engagement puis trésorerie, '.$accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setHasVat($hasVat);
			$this->setAccountingMode($accountingMode);
			$this->setTenue($this->getPreviousFinancialYear(), $accountingMode, $this->getAccrualWhenAllowed($accountingMode), \financialYear\FinancialYear::OPEN);
			$this->setTenue($this->getFinancialYear(), $accountingMode, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::OPEN);

			[$eInvoice, $ePayment] = $this->createInvoicePaidLater($this->getPreviousDate(), $this->getFinancialYear()['startDate']);

			$this->import('invoice', $this->getMonth($this->getPreviousDate()));

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

			$this->setTenue($this->getPreviousFinancialYear(), $accountingMode, $this->getAccrualWhenAllowed($accountingMode), \financialYear\FinancialYear::CLOSE);

			$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre dans l\'exercice ouvert');

			$product = 0.0;

			if($invoiceHash !== NULL) {
				$product += $this->sumFromClass($this->aggregateOperations($invoiceHash), \account\AccountSetting::PRODUCT_ACCOUNT_CLASS);
			}

			if($paymentHash !== NULL and $paymentHash !== $invoiceHash) {
				$product += $this->sumFromClass($this->aggregateOperations($paymentHash), \account\AccountSetting::PRODUCT_ACCOUNT_CLASS);
			}

			// La facture du décor porte sa TVA quel que soit l'assujettissement du jour : 100 hors taxe
			$this->assertEquals(-100.00, round($product, 2), $label.' : le produit n\'est compté qu\'une fois');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertEquals(-120.00, $this->sumFromClass($this->aggregateOperations((string)$paymentHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le règlement solde le client par la pièce d\'engagement');
			}

		});

		$this->setHasVat(TRUE);

	}

	/**
	 * La facture antérieure à tout exercice, réglée dans un exercice à l'engagement : trouvée en recette du
	 * lot 4 sur douze factures d'une structure réelle, 233,38 de TVA en attente négative. Elle n'aura
	 * jamais de pièce de tiers : son règlement porte le produit avec lui (D18).
	 */
	public function testInvoiceBeforeAnyFinancialYearWritesTheProductWithItsPayment(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYearFirst = \financialYear\FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC])->first();
		$date = date('Y-m-15', strtotime($eFinancialYearFirst['startDate'].' - 1 MONTH'));

		$this->assertTrue(\financialYear\FinancialYearLib::getFinancialYearForDate($date, \financialYear\FinancialYearLib::getAll())->empty(), 'avant tout exercice : aucun exercice ne contient la date de la facture du décor');

		[$eInvoice, $ePayment] = $this->createInvoicePaidLater($date, $this->getFinancialYear()['startDate']);

		$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'avant tout exercice : la facture n\'entre nulle part');
		$this->assertDiffer(NULL, $paymentHash, 'avant tout exercice : son règlement entre');

		$this->assertEquals(
			['70700000' => -100.00, '44571000' => -20.00, '51200000' => 120.00],
			$this->aggregateOperations((string)$paymentHash),
			'avant tout exercice : la pièce de trésorerie, le produit et sa TVA collectée contre la banque, sans ligne de client ni de TVA en attente'
		);

	}

	/**
	 * La facture d'un exercice typé « engagement » jamais entrée : trouvée en recette du lot 4 sur trois
	 * factures d'une structure réelle, 29,30 de TVA jamais déclarée, l'exercice clos sans elle. L'écran de
	 * clôture l'annonce désormais (lot engagement/bascule-n-n1) : la facture entre dans son exercice, qui se
	 * clôt ensuite, et son règlement de l'exercice suivant solde la créance.
	 */
	public function testInvoiceOfAccrualYearMustEnterBeforeTheClosing(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);

		[$eInvoice, $ePayment] = $this->createInvoicePaidLater($this->getPreviousDate(), $this->getFinancialYear()['startDate']);

		$this->assertEquals(1, ResumeLib::countAccrualDocumentsToImport($this->getStructureAccounting(), $this->getPreviousFinancialYear()), 'exercice à l\'engagement : l\'écran de clôture annonce la facture à importer');

		$this->import('invoice', $this->getMonth($this->getPreviousDate()));

		$this->assertDiffer(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'exercice à l\'engagement : la facture porte son empreinte');
		$this->assertEquals(0, ResumeLib::countAccrualDocumentsToImport($this->getStructureAccounting(), $this->getPreviousFinancialYear()), 'exercice à l\'engagement : l\'écran de clôture n\'annonce plus rien');

		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CLOSE);

		$this->assertEquals(NULL, $this->getScreenIgnoredReason($ePayment), 'exercice clos à l\'engagement : l\'écran du mois propose le règlement sans attente');

		$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $paymentHash, 'exercice clos à l\'engagement : le règlement entre');
		$this->assertEquals(
			['51200000' => 120.00, '41100000' => -120.00, '44588000' => 20.00, '44571000' => -20.00],
			$this->aggregateOperations((string)$paymentHash),
			'exercice clos à l\'engagement : la pièce d\'engagement solde la créance de la facture et fait passer la TVA de l\'attente au collecté'
		);

	}

	/**
	 * Trésorerie puis engagement, D19 : la facture de l'exercice clos en trésorerie n'y est jamais entrée,
	 * son règlement tombe dans un exercice à l'engagement. Constatée à la clôture, elle en porte la trace
	 * (`financialYear\Accrual`), et la pièce de règlement solde la créance, que l'ouverture n'extourne pas
	 * pour ce couple (`OpeningLib::isReversing()`) : la TVA quitte l'attente (44588) où la constatation
	 * l'a créditée, ou, exigible dès la facture, la TVA à établir (44587). Décochée à la clôture, elle n'a
	 * pas de trace et rien à solder : le règlement porte le produit, comme en trésorerie.
	 * Aux quatre régimes : sans assujettissement, la pièce n'a pas de ligne de TVA ; au livre des recettes,
	 * le règlement porte le produit contre la banque, sans compte de tiers.
	 */
	public function testCashThenAccrualWritesSettlementAlone(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = 'trésorerie puis engagement, '.$accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setHasVat($hasVat);
			$this->setRegime($accountingMode);
			$this->setTenue($this->getPreviousFinancialYear(), $accountingMode, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$aggregate = $this->importInvoicePaidInNextYear($label, $hasVat, isAccrued: FALSE);

				$this->assertEquals($hasVat ? -100.00 : -120.00, $this->sumFromClass($aggregate, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le règlement porte le produit');
				$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : jamais de compte de tiers au livre des recettes');

				return;

			}

			$this->assertTrue(\financialYear\OpeningLib::isReversing($this->getPreviousFinancialYear(), $this->getFinancialYear()) === FALSE, $label.' : l\'ouverture n\'extourne pas les créances constatées');

			$vatChargeabilities = $hasVat ? [\structure\Configuration::CASH => '44588000', \structure\Configuration::DEBIT => '44587000'] : [\structure\Configuration::CASH => NULL];

			foreach($vatChargeabilities as $vatChargeability => $vatAccruedAccount) {

				$labelChargeability = $label.', exigible '.$vatChargeability;

				$aggregate = $this->withVatChargeability($vatChargeability, fn() => $this->importInvoicePaidInNextYear($labelChargeability, $hasVat, isAccrued: TRUE));

				$expected = ['51200000' => 120.00, '41100000' => -120.00];

				if($vatAccruedAccount !== NULL) {
					$expected += [$vatAccruedAccount => 20.00, '44571000' => -20.00];
				}

				$this->assertEquals($expected, $aggregate, $labelChargeability.' : D19, la pièce de règlement solde le client constaté et bascule sa TVA au collecté, sans écrire le produit');

			}

			$aggregate = $this->importInvoicePaidInNextYear($label.', décochée à la clôture', $hasVat, isAccrued: FALSE);

			$this->assertEquals($hasVat ? -100.00 : -120.00, $this->sumFromClass($aggregate, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.', décochée à la clôture : le règlement porte le produit');
			$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.', décochée à la clôture : aucun client à solder');

		});

		$this->setHasVat(TRUE);

	}

	/**
	 * Trésorerie puis engagement, un achat de biens constaté à la clôture : sa TVA, déductible dès la
	 * facture, attend en 44586 (`ClosingAccrualLib::getVatLabels()`), et chaque règlement en fait
	 * passer sa part au déductible. Réglé de moitié, la moitié de la TVA reste à payer.
	 */
	public function testCashThenAccrualSettlesAccruedPurchaseInTwoParts(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
			'date' => $this->getPreviousDate(),
			'vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE,
		]);

		// La clôture est seule à écrire la trace (`ClosingAccrualLib::writeEntry()`), et aucun formulaire
		// ne la construit : le décor la pose comme la clôture l'aurait posée
		\financialYear\AccrualLib::create(new \financialYear\Accrual([
			'financialYear' => $this->getPreviousFinancialYear(),
			'type' => \financialYear\Accrual::SUPPLIER,
			'invoicing' => $eInvoicing,
			'invoice' => new \selling\Invoice(),
			'sale' => new \selling\Sale(),
			'amountExcludingVat' => 100.00,
			'vat' => 20.00,
		]));

		$paidAt = $this->getFinancialYear()['startDate'];
		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 60.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 60.00, 'Virement fournisseur du décor', $paidAt), ['paidAt' => $paidAt]);

		$this->import('invoicing', $this->getMonth($this->getFinancialYear()['startDate']), \invoicing\Invoicing::IN);

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $paymentHash, 'le règlement de l\'achat entre') === FALSE) {
			return;
		}

		$aggregate = $this->aggregateOperations((string)$paymentHash);

		$this->assertEquals(60.00, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'le règlement solde la moitié de la dette constatée : '.json_encode($aggregate));
		$this->assertEquals(-10.00, $this->sumFromClass($aggregate, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS), 'et la moitié de la TVA à payer');
		$this->assertEquals(10.00, $this->sumFromClass($aggregate, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), 'qui devient déductible');
		$this->assertEquals(0.0, $this->sumFromClass($aggregate, '6'), 'sans écrire la charge');

	}

	/**
	 * Trésorerie puis engagement, une facture de vente aux débits constatée à la clôture et réglée au
	 * cahier de caisse : la ligne de caisse solde le client et fait passer la TVA de 44587 au collecté,
	 * comme un règlement bancaire (`FecCashLib::generateAccrualSettlementLines()`).
	 */
	public function testCashThenAccrualSettlesAccruedInvoiceAtTheRegister(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getPreviousDate()]);

		// Même décor que la clôture, voir testCashThenAccrualSettlesAccruedPurchaseInTwoParts()
		\financialYear\AccrualLib::create(new \financialYear\Accrual([
			'financialYear' => $this->getPreviousFinancialYear(),
			'type' => \financialYear\Accrual::CUSTOMER,
			'invoicing' => new \invoicing\Invoicing(),
			'invoice' => $eInvoice,
			'sale' => new \selling\Sale(),
			'amountExcludingVat' => 100.00,
			'vat' => 20.00,
		]));

		$ePayment = $this->createPayment($eInvoice, 120.00);
		$eCash = $this->createCashSelling(\selling\InvoiceLib::getById($eInvoice['id']), $ePayment, 120.00, 20.0);

		$this->withVatChargeability(\structure\Configuration::DEBIT, function() {
			$this->importCash();
			return [];
		});

		$cashHash = $this->getCashForFec($eCash['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $cashHash, 'la ligne de caisse entre') === FALSE) {
			return;
		}

		$aggregate = $this->aggregateOperations((string)$cashHash);

		$this->assertEquals(-120.00, $this->sumFromClass($aggregate, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'la caisse solde la créance constatée : '.json_encode($aggregate));
		$this->assertEquals(20.00, $this->sumFromClass($aggregate, \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS), 'la TVA quitte le compte à établir');
		$this->assertEquals(-20.00, $this->sumFromClass($aggregate, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), 'pour le collecté');
		$this->assertEquals(0.0, $this->sumFromClass($aggregate, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'sans écrire le produit');

	}

	/**
	 * Trésorerie puis engagement, une vente livrée avant la clôture, constatée par elle, puis facturée
	 * après : son produit est déjà entré avec la constatation, restée en à-nouveau sur le compte du client
	 * (`FecLib::isAccruedInvoice()`). Exigible au règlement, la facture n'a rien à écrire et n'entre pas,
	 * son règlement solde le client et fait passer la TVA au collecté. Exigible aux débits, la facture
	 * entre pour faire passer la TVA du compte à établir au collecté, et son règlement ne solde que le
	 * client. L'export écrit la même chose que l'import. Sans trace, la même facture entre à l'engagement.
	 */
	public function testCashThenAccrualSettlesSaleInvoicedAfterTheClosing(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		$expectedByChargeability = [
			\structure\Configuration::CASH => [
				'invoice' => NULL,
				'payment' => ['51200000' => 120.00, '41100000' => -120.00, '44588000' => 20.00, '44571000' => -20.00],
			],
			\structure\Configuration::DEBIT => [
				'invoice' => ['44571000' => -20.00, '44587000' => 20.00],
				'payment' => ['51200000' => 120.00, '41100000' => -120.00],
			],
		];

		foreach($expectedByChargeability as $vatChargeability => $expected) {

			$label = 'vente constatée puis facturée, exigible '.$vatChargeability;

			[$eInvoice, $ePayment] = $this->createSaleInvoicedInNextYear(isAccrued: TRUE);

			[$isAccruedInvoice, $fec] = $this->withVatChargeability($vatChargeability, function() use($eInvoice) {

				$result = [FecLib::isAccruedInvoice($eInvoice), $this->generateInvoice($eInvoice)];

				$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

				return $result;

			});

			$this->assertEquals($expected['invoice'] === NULL, $isAccruedInvoice, $label.' : la facture n\'a pas de pièce à elle quand la TVA attend le règlement');

			$aggregateFec = $this->aggregateFec($fec);
			ksort($aggregateFec);
			$expectedFec = ($expected['invoice'] ?? []) + $expected['payment'];
			ksort($expectedFec);
			$this->assertEquals($expectedFec, $aggregateFec, $label.' : l\'export écrit sans produit la pièce de la facture et celle de son règlement');

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

			if($expected['invoice'] === NULL) {
				$this->assertEquals(NULL, $invoiceHash, $label.' : la facture n\'entre pas à l\'engagement');
			} else if($this->assertDiffer(NULL, $invoiceHash, $label.' : la facture entre à l\'engagement')) {
				$aggregateInvoice = $this->aggregateOperations((string)$invoiceHash);
				ksort($aggregateInvoice);
				$this->assertEquals($expected['invoice'], $aggregateInvoice, $label.' : sa pièce fait passer la TVA du compte à établir au collecté, sans écrire le produit');
			}

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre') === FALSE) {
				continue;
			}

			$this->assertEquals($expected['payment'], $this->aggregateOperations((string)$paymentHash), $label.' : le règlement solde le client constaté, sans écrire le produit');

		}

		[$eInvoice] = $this->createSaleInvoicedInNextYear(isAccrued: FALSE);

		$this->assertFalse(FecLib::isAccruedInvoice($eInvoice), 'vente non constatée : la facture n\'est pas constatée');

		$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

		$this->assertDiffer(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'vente non constatée : la facture entre à l\'engagement');

		// La clôture ne constate jamais une vente à zéro : elle ne fait pas d'une facture constatée une facture mixte
		[$eSaleAccrued] = $this->createSaleDeliveredBeforeTheClosing(isAccrued: TRUE);
		[$eSaleZero] = $this->createSaleDeliveredBeforeTheClosing(isAccrued: FALSE, items: [[0.00, 20.0]]);

		$eInvoice = $this->createInvoiceInNextYear(new \Collection([$eSaleAccrued, $eSaleZero]));

		[$isAccruedInvoice] = $this->withVatChargeability(\structure\Configuration::CASH, function() use($eInvoice) {
			$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));
			return [FecLib::isAccruedInvoice($eInvoice)];
		});

		$this->assertTrue($isAccruedInvoice, 'vente constatée et vente à zéro : la facture est constatée');
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], 'vente constatée et vente à zéro : la facture n\'entre pas à l\'engagement');

	}

	/**
	 * Trésorerie puis engagement, exigible aux débits, un avoir livré avant la clôture, constaté par
	 * elle, puis facturé après : sa pièce rend au compte à établir la TVA que la clôture en a retirée.
	 */
	public function testCashThenAccrualReversesTheVatOfACreditNote(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		[$eSale] = $this->createSaleDeliveredBeforeTheClosing(isAccrued: TRUE, items: [[-120.00, 20.0]]);

		$eInvoice = $this->createInvoiceInNextYear(new \Collection([$eSale]));

		$aggregate = $this->aggregateFec($this->withVatChargeability(\structure\Configuration::DEBIT, fn() => $this->generateInvoice($eInvoice)));
		ksort($aggregate);

		$this->assertEquals(['44571000' => 20.00, '44587000' => -20.00], $aggregate, 'avoir constaté : sa pièce inverse les deux côtés de la TVA');

	}

	/**
	 * Trésorerie puis engagement, une facture qui porte une vente constatée à la clôture et une vente
	 * livrée après : elle entre à l'engagement pour la seconde seule, le client devant encore la première
	 * en à-nouveau (`FecInvoiceLib::getInvoiceRemaining()`). Exigible aux débits, la TVA de la vente
	 * constatée quitte le compte à établir pour le collecté avec la facture qui l'établit. Réglée avant
	 * son import, la facture n'écrit pas de trop-perçu pour ce que le règlement verse à la constatation.
	 */
	public function testCashThenAccrualWritesOnlyTheSalesNotAccrued(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		$expectedByChargeability = [
			\structure\Configuration::CASH => ['41100000' => 120.00, '44588000' => -20.00],
			\structure\Configuration::DEBIT => ['41100000' => 120.00, '44571000' => -40.00, '44587000' => 20.00],
		];

		foreach([
			[\structure\Configuration::CASH, FALSE],
			[\structure\Configuration::DEBIT, FALSE],
			[\structure\Configuration::CASH, TRUE],
		] as [$vatChargeability, $isPaidBeforeImport]) {

			$label = 'facture mixte, exigible '.$vatChargeability.($isPaidBeforeImport ? ', réglée avant son import' : '');

			[$eSaleAccrued] = $this->createSaleDeliveredBeforeTheClosing(isAccrued: TRUE);

			$eSaleNew = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

			// La vente du décor est livrée le jour même : le décor la livre le premier jour de l'exercice
			\selling\Sale::model()->update($eSaleNew, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

			$eInvoice = $this->createInvoiceInNextYear(new \Collection([$eSaleAccrued, \selling\SaleLib::getById($eSaleNew['id'])]));

			$this->assertFalse(FecLib::isAccruedInvoice($eInvoice), $label.' : une seule des deux ventes est constatée');

			if($isPaidBeforeImport) {
				[, $ePayment] = $this->payInvoice($eInvoice, $this->getFinancialYear()['startDate'], 240.00);
			}

			$this->withVatChargeability($vatChargeability, function() {
				$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));
				return [];
			});

			$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $invoiceHash, $label.' : la facture entre à l\'engagement') === FALSE) {
				continue;
			}

			$aggregate = $this->aggregateOperations((string)$invoiceHash);

			$this->assertEquals(-100.00, $this->sumFromClass($aggregate, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : la pièce ne porte que le produit de la vente livrée après la clôture : '.json_encode($aggregate));
			$aggregateOther = array_filter($aggregate, fn(string $account) => str_starts_with($account, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS) === FALSE, ARRAY_FILTER_USE_KEY);
			ksort($aggregateOther);

			$this->assertEquals($expectedByChargeability[$vatChargeability], $aggregateOther, $label.' : le client et la TVA, sans trop-perçu');

			if($isPaidBeforeImport === FALSE) {

				[, $ePayment] = $this->payInvoice($eInvoice, $this->getFinancialYear()['startDate'], 240.00);

				$this->withVatChargeability($vatChargeability, function() {
					$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));
					return [];
				});

			}

			$aggregatePayment = $this->aggregateOperations((string)\payment\PaymentLib::getById($ePayment['id'])['accountingHash']);

			$this->assertEquals(-240.00, $this->sumFromClass($aggregatePayment, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le règlement solde les deux ventes : '.json_encode($aggregatePayment));
			$this->assertEquals($vatChargeability === \structure\Configuration::CASH ? 40.00 : 0.0, $this->sumFromClass($aggregatePayment, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : et fait passer au collecté la TVA en attente des deux');
			$this->assertEquals(0.0, $this->sumFromClass($aggregatePayment, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : sans écrire de produit');

		}

	}

	/** Une facture de ces ventes, datée du premier jour de l'exercice du jour. */
	private function createInvoiceInNextYear(\Collection $cSale): \selling\Invoice {

		$eInvoice = $this->createInvoiceOfSales($cSale);

		// La facture du décor est datée du jour : le décor la date du premier jour de l'exercice
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		return $this->getInvoiceForFec($eInvoice['id']);

	}

	/** Une facture de plusieurs ventes d'un même client, comme `createInvoice()` en fait une d'une vente. */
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

	/**
	 * Une vente livrée le 15 du dernier mois de l'exercice précédent, constatée ou non à sa clôture, puis
	 * facturée et réglée le premier jour de celui du jour.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	private function createSaleInvoicedInNextYear(bool $isAccrued): array {

		[$eSale] = $this->createSaleDeliveredBeforeTheClosing($isAccrued);

		return $this->createInvoicePaidLater($this->getFinancialYear()['startDate'], $this->getFinancialYear()['startDate'], eSale: $eSale);

	}

	/**
	 * Une vente livrée le 15 du dernier mois de l'exercice précédent, constatée ou non à sa clôture pour
	 * son montant.
	 *
	 * @return array{0: \selling\Sale}
	 */
	private function createSaleDeliveredBeforeTheClosing(bool $isAccrued, array $items = self::ITEMS_VAT): array {

		$eSale = $this->createSaleWithItems($items, withPayment: FALSE);

		// La date de livraison ne se saisit pas en arrière d'un exercice clos : le décor la pose
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getPreviousDate()]);

		if($isAccrued) {

			// Même décor que la clôture, voir testCashThenAccrualSettlesAccruedPurchaseInTwoParts()
			\financialYear\AccrualLib::create(new \financialYear\Accrual([
				'financialYear' => $this->getPreviousFinancialYear(),
				'type' => \financialYear\Accrual::CUSTOMER,
				'invoicing' => new \invoicing\Invoicing(),
				'invoice' => new \selling\Invoice(),
				'sale' => $eSale,
				'amountExcludingVat' => $eSale['priceExcludingVat'],
				'vat' => $eSale['vat'],
			]));

		}

		return [$eSale];

	}

	/**
	 * Une facture du 15 du dernier mois de l'exercice précédent, réglée le premier jour de celui du jour,
	 * constatée ou non à la clôture, puis l'import du mois du règlement. Rend la pièce du règlement.
	 */
	private function importInvoicePaidInNextYear(string $label, bool $hasVat, bool $isAccrued): array {

		[$eInvoice, $ePayment] = $this->createInvoicePaidLater($this->getPreviousDate(), $this->getFinancialYear()['startDate'], items: $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT);

		if($isAccrued) {

			// La clôture est seule à écrire la trace (`ClosingAccrualLib::writeEntry()`), et aucun
			// formulaire ne la construit : le décor la pose comme la clôture l'aurait posée
			\financialYear\AccrualLib::create(new \financialYear\Accrual([
				'financialYear' => $this->getPreviousFinancialYear(),
				'type' => \financialYear\Accrual::CUSTOMER,
				'invoicing' => new \invoicing\Invoicing(),
				'invoice' => $eInvoice,
				'sale' => new \selling\Sale(),
				'amountExcludingVat' => $hasVat ? 100.00 : 120.00,
				'vat' => $hasVat ? 20.00 : 0.00,
			]));

		}

		$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'], $label.' : la facture de l\'exercice clos n\'entre pas');
		$this->assertDiffer(NULL, $paymentHash, $label.' : le règlement entre');

		return $this->aggregateOperations((string)$paymentHash);

	}

	/** L'exigibilité de la TVA des ventes le temps d'une lecture, lue par `FecLib::getSaleVatPendingAccount()`. */
	private function withVatChargeability(string $vatChargeability, \Closure $read): array {

		$eStructure = \structure\Structure::getConnected();
		$vatChargeabilityDecor = $eStructure->conf()['vatChargeability'];

		$eStructure->conf()['vatChargeability'] = $vatChargeability;

		try {
			return $read();
		} finally {
			$eStructure->conf()['vatChargeability'] = $vatChargeabilityDecor;
		}

	}

	/**
	 * Engagement puis engagement : les deux pièces sont justes. L'écran d'ouverture garde une ligne par
	 * compte (D20), l'écriture d'ouverture reporte la facture avec son tiers et sa pièce (bout 34). La
	 * lettre se posant par exercice, le règlement se lettre avec la ligne reportée, jamais avec la
	 * facture : c'est OpeningThirdPartyDetail qui l'éprouve, l'exercice du décor ayant été ouvert
	 * avant la facture et ne portant donc pas son à-nouveau.
	 */
	public function testAccrualThenAccrualReportsTheInvoice(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);

		[$eInvoice, $ePayment] = $this->createInvoicePaidLater($this->getPreviousDate(), $this->getFinancialYear()['startDate']);

		$this->import('invoice', $this->getMonth($this->getPreviousDate()));

		$invoiceHash = \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'];

		$this->assertDiffer(NULL, $invoiceHash, 'engagement puis engagement : la facture entre dans son exercice');
		$this->assertEquals(120.00, $this->sumFromClass($this->aggregateOperations((string)$invoiceHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'engagement puis engagement : le client débité du TTC');

		$balance = $this->getBalance($this->getPreviousFinancialYear(), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		$openingFec = $this->getOpeningLines(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, detailed: FALSE);

		$this->assertEquals(1, count($openingFec), 'à-nouveaux : la reprise d\'un FEC garde une ligne pour tous les clients');
		$this->assertEquals($balance, round(array_sum(array_column($openingFec, 'signed')), 2), 'à-nouveaux : elle porte le solde des clients de l\'exercice clos');
		$this->assertEquals([FALSE], array_values(array_unique(array_column($openingFec, 'hasThirdParty'))), 'à-nouveaux : sans tiers');

		$openingWritten = $this->getOpeningLines(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, detailed: TRUE);
		$openingInvoice = array_values(array_filter($openingWritten, fn(array $line) => $line['document'] === $eInvoice['number']));

		$this->assertEquals($balance, round(array_sum(array_column($openingWritten, 'signed')), 2), 'à-nouveaux : l\'écran d\'ouverture et l\'ouverture lisent la même liste, qui garde le solde des clients au centime');
		$this->assertEquals([['signed' => 120.00, 'hasThirdParty' => TRUE, 'document' => $eInvoice['number']]], $openingInvoice, 'à-nouveaux : la facture y est reportée en une ligne, avec son tiers et sa pièce');

		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CLOSE);

		$this->import('invoice', $this->getMonth($this->getFinancialYear()['startDate']));

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		$this->assertDiffer(NULL, $paymentHash, 'engagement puis engagement : le règlement entre dans l\'exercice ouvert');
		$this->assertEquals(-120.00, $this->sumFromClass($this->aggregateOperations((string)$paymentHash), \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'engagement puis engagement : il solde le client');
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateOperations((string)$paymentHash), \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), 'engagement puis engagement : sans recompter le produit');

		$letterings = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', [$invoiceHash, $paymentHash])
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('lettering');

		$this->assertEquals([], $letterings, 'engagement puis engagement : la facture ne se lettre pas hors de son exercice, et l\'exercice ouvert avant elle ne porte pas son à-nouveau');

	}

	/*
	 * Bascule de tenue entre deux exercices, la pièce de N réglée en N+1, quand l'ordre des gestes n'est
	 * pas celui que les cas au-dessus supposent (lot engagement/bascule-n-n1). Chaque cas affirme ce qui
	 * est juste : le produit ou la charge et la TVA comptés une fois, dans l'exercice de la pièce, et le
	 * compte de tiers soldé. Le livre des recettes n'a ni engagement ni bascule de tenue
	 * (getAccrualWhenAllowed()), la structure du décor est assujettie et sa TVA exigible au règlement :
	 * c'est le cas où la TVA passe par l'attente.
	 */

	/**
	 * Trésorerie en N, engagement en N+1, le règlement de N+1 importé avant la clôture de N, qui
	 * constate ensuite la pièce.
	 */
	public function testCashThenAccrualPaymentImportedBeforeTheClosing(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		foreach([FALSE, TRUE] as $isPurchase) {

			$label = 'trésorerie puis engagement, règlement importé avant la clôture, '.($isPurchase ? 'achat' : 'vente');

			$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
			$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::OPEN);

			[$type, $direction] = $isPurchase ? ['invoicing', \invoicing\Invoicing::IN] : ['invoice', \invoicing\Invoicing::OUT];
			$readyBefore = $this->countReadyPayments($this->getFinancialYear()['startDate'], $type, $direction);

			$document = $this->createDocumentPaidInNextYear($isPurchase);

			$this->withVatChargeability(\structure\Configuration::CASH, function() use($document) {
				$this->import($document['type'], $this->getMonth($this->getFinancialYear()['startDate']), $document['direction']);
				return [];
			});

			$this->assertEquals(NULL, $document['paymentHash'](), $label.' : avant la clôture de N, le règlement attend');
			$this->assertEquals(ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $this->getScreenIgnoredReason($document['ePayment'], $document['type'], $document['direction']), $label.' : l\'écran dit qu\'il attend la clôture de N');
			$this->assertEquals($readyBefore, $this->countReadyPayments($this->getFinancialYear()['startDate'], $document['type'], $document['direction']), $label.' : la frise ne le compte pas parmi les règlements prêts');

			$closingHash = $this->closePreviousCashYear($document);

			$this->assertDiffer(NULL, $closingHash, $label.' : la clôture de N constate la pièce');
			$this->assertEquals(NULL, $this->getScreenIgnoredReason($document['ePayment'], $document['type'], $document['direction']), $label.' : N clos, le règlement n\'attend plus');
			$this->assertEquals($readyBefore + 1, $this->countReadyPayments($this->getFinancialYear()['startDate'], $type, $direction), $label.' : la frise le compte parmi les règlements prêts');

			$this->withVatChargeability(\structure\Configuration::CASH, function() use($document) {
				$this->import($document['type'], $this->getMonth($this->getFinancialYear()['startDate']), $document['direction']);
				return [];
			});

			$aggregatePayment = $this->aggregateOperations((string)$document['paymentHash']());

			$this->assertDiffer('', (string)$document['paymentHash'](), $label.' : le règlement entre');
			$this->assertEquals(0.0, $this->sumFromClass($aggregatePayment, $isPurchase ? (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS : \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le règlement de N+1 ne porte ni produit ni charge, ils sont de N : '.json_encode($aggregatePayment));
			$this->assertCountedOnce($isPurchase, $label, $aggregatePayment, $closingHash === NULL ? [] : $this->aggregateOperations($closingHash));

		}

	}

	/**
	 * Les documents dont la clôture de N n'a rien à constater ne font pas attendre leur règlement : celui
	 * qui porte déjà son empreinte, la facture électronique rejetée, et
	 * tout document d'un exercice déjà clos.
	 */
	public function testAwaitingClosingSkipsTheParticularStates(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::OPEN);

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		$document = $this->createDocumentPaidInNextYear(FALSE);
		$eInvoice = \selling\InvoiceLib::getById($document['id']);
		$this->assertEquals($this->getPreviousFinancialYear()['id'], FecPaymentLib::getAwaitedFinancialYear($eInvoice, $cFinancialYear)['id'], 'facture sans empreinte : elle attend la clôture de N');

		$eInvoice['accountingHash'] = 'empreinte du décor';
		$this->assertTrue(FecPaymentLib::getAwaitedFinancialYear($eInvoice, $cFinancialYear)->empty(), 'facture déjà entrée : rien à attendre');

		$document = $this->createDocumentPaidInNextYear(TRUE);
		$eInvoicing = \invoicing\Invoicing::model()->select(['id', 'date', 'accountingHash', 'pdpStatus', 'direction'])->whereId($document['id'])->get();
		$this->assertEquals($this->getPreviousFinancialYear()['id'], FecPaymentLib::getAwaitedFinancialYear($eInvoicing, $cFinancialYear)['id'], 'facture reçue vivante : elle attend la clôture de N');

		$eInvoicing['pdpStatus'] = first(\invoicing\InvoicingSetting::DEAD_STATUSES);
		$this->assertTrue(FecPaymentLib::getAwaitedFinancialYear($eInvoicing, $cFinancialYear)->empty(), 'facture reçue rejetée : rien à constater, rien à attendre');

		$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);
		$this->assertTrue(FecPaymentLib::getAwaitedFinancialYear($eInvoice, \financialYear\FinancialYearLib::getAll())->empty() and FecPaymentLib::getAwaitedFinancialYear(\selling\InvoiceLib::getById($eInvoice['id']), \financialYear\FinancialYearLib::getAll())->empty(), 'N clos : rien à attendre');

	}

	/**
	 * Engagement en N, trésorerie en N+1, le règlement de N+1 importé avant la pièce de N.
	 */
	public function testAccrualThenCashPaymentImportedBeforeTheDocument(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		foreach([FALSE, TRUE] as $isPurchase) {

			$label = 'engagement puis trésorerie, règlement importé avant la pièce, '.($isPurchase ? 'achat' : 'vente');

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);
			$this->setTenue($this->getFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::OPEN);

			$document = $this->createDocumentPaidInNextYear($isPurchase);

			$this->withVatChargeability(\structure\Configuration::CASH, function() use($document) {
				$this->import($document['type'], $this->getMonth($this->getFinancialYear()['startDate']), $document['direction']);
				return [];
			});

			$this->assertEquals(NULL, $document['paymentHash'](), $label.' : avant la pièce de N, le règlement attend');
			$ePaymentScreen = $this->getScreenPayment($document['ePayment'], $document['type'], $document['direction']);

			$this->assertEquals(ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED, $ePaymentScreen['ignoredReason'], $label.' : l\'écran dit qu\'il attend la pièce de N');
			$this->assertTrue($ePaymentScreen['eFinancialYearDocument']->is($this->getPreviousFinancialYear()), $label.' : et mène à son mois dans l\'exercice N');

			$this->withVatChargeability(\structure\Configuration::CASH, function() use($document) {
				$this->import($document['type'], $this->getMonth($this->getPreviousDate()), $document['direction']);
				$this->import($document['type'], $this->getMonth($this->getFinancialYear()['startDate']), $document['direction']);
				return [];
			});

			$aggregateDocument = $this->aggregateOperations((string)$document['hash']());
			$aggregatePayment = $this->aggregateOperations((string)$document['paymentHash']());

			$this->assertDiffer('', (string)$document['hash'](), $label.' : la pièce entre dans son exercice à l\'engagement');
			$this->assertEquals(0.0, $this->sumFromClass($aggregatePayment, $isPurchase ? (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS : \account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : le règlement de N+1 ne porte ni produit ni charge, ils sont de N : '.json_encode($aggregatePayment));
			$this->assertEquals($isPurchase ? 120.00 : -120.00, $this->sumFromClass($aggregatePayment, $isPurchase ? \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), $label.' : le règlement solde le tiers');

			if($isPurchase === FALSE) {
				$this->assertEquals(20.00, $this->sumFromClass($aggregatePayment, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $label.' : le règlement fait sortir la TVA de l\'attente');
				$this->assertEquals(-20.00, $this->sumFromClass($aggregatePayment, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : pour le collecté');
			}

			$this->assertCountedOnce($isPurchase, $label, $aggregateDocument, $aggregatePayment);

		}

	}

	/**
	 * Un exercice à l'engagement se clôt sans ses pièces si la structure le choisit : une facture déjà
	 * saisie à la main ne doit pas être importée, et rien ne l'écarte de la comptabilité. L'écran de
	 * clôture l'annonce, la clôture passe sans erreur, et la pièce reste hors de l'exercice.
	 */
	public function testAccrualClosingWarnsWithoutTheDocument(): void {

		if($this->requirePreviousFinancialYear() === FALSE) {
			return;
		}

		foreach([FALSE, TRUE] as $isPurchase) {

			$label = 'engagement, pièce à importer à la clôture, '.($isPurchase ? 'achat' : 'vente');

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setTenue($this->getPreviousFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::OPEN);

			// La vente du premier tour, restée hors de l'exercice, compte encore une fois l'exercice rouvert
			$nBefore = ResumeLib::countAccrualDocumentsToImport($this->getStructureAccounting(), $this->getPreviousFinancialYear());

			$document = $this->createDocumentPaidInNextYear($isPurchase);

			$this->assertEquals($nBefore + 1, ResumeLib::countAccrualDocumentsToImport($this->getStructureAccounting(), $this->getPreviousFinancialYear()), $label.' : l\'écran de clôture annonce la pièce à importer');

			$fw = new \FailWatch();
			$this->assertTrue(\financialYear\ClosingLib::closeFinancialYear($this->getStructureAccounting(), $this->getPreviousFinancialYear()), $label.' : la clôture passe malgré l\'avertissement');
			$this->assertFalse($fw->ko(), $label.' : sans aucune erreur');
			$this->assertFalse(\financialYear\FinancialYearLib::getById($this->getPreviousFinancialYear()['id'])->acceptAdd(), $label.' : l\'exercice est clos');
			$this->assertEquals(NULL, $document['hash'](), $label.' : la pièce reste hors de la comptabilité');

		}

	}

	/**
	 * Le produit ou la charge et la TVA comptés une fois sur l'ensemble des pièces de la facture, et le
	 * compte de tiers soldé : 100 hors taxe, 20 de TVA, tirés du décor de createDocumentPaidInNextYear().
	 */
	private function assertCountedOnce(bool $isPurchase, string $label, array ...$aggregates): void {

		$aggregate = [];

		foreach($aggregates as $aggregateOne) {
			foreach($aggregateOne as $accountLabel => $amount) {
				$aggregate[$accountLabel] = round(($aggregate[$accountLabel] ?? 0.0) + $amount, 2);
			}
		}

		$expected = $isPurchase ?
			[
				(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS => 100.00,
				\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => 0.0,
				\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
				\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.0,
			] :
			[
				\account\AccountSetting::PRODUCT_ACCOUNT_CLASS => -100.00,
				\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS => 0.0,
				\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT => -20.00,
				\account\AccountSetting::VAT_SELL_PENDING_CLASS => 0.0,
			];

		$measured = [];

		foreach(array_keys($expected) as $class) {
			$measured[$class] = $this->sumFromClass($aggregate, (string)$class);
		}

		$this->assertEquals($expected, $measured, $label.' : compté une fois, tiers soldé, sur toutes les pièces : '.json_encode($aggregate));

	}

	/**
	 * Une facture de vente ou une facture reçue du 15 du dernier mois de l'exercice précédent, 120 TTC
	 * à 20 %, réglée par virement le premier jour de celui du jour. Rend ce que l'import et la clôture en
	 * lisent, et deux lectures des empreintes, relues en base à chaque appel.
	 */
	private function createDocumentPaidInNextYear(bool $isPurchase): array {

		$paidAt = $this->getFinancialYear()['startDate'];

		if($isPurchase) {

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->getPreviousDate(),
				'vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE,
			]);

			$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor', $paidAt), ['paidAt' => $paidAt]);

			return [
				'type' => 'invoicing',
				'direction' => \invoicing\Invoicing::IN,
				'source' => \financialYear\ClosingAccrualLib::SOURCE_INVOICING,
				'id' => $eInvoicing['id'],
				'ePayment' => $ePayment,
				'hash' => fn(): ?string => \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'],
				'paymentHash' => fn(): ?string => \payment\PaymentLib::getById($ePayment['id'])['accountingHash'],
			];

		}

		[$eInvoice, $ePayment] = $this->createInvoicePaidLater($this->getPreviousDate(), $paidAt);

		return [
			'type' => 'invoice',
			'direction' => \invoicing\Invoicing::OUT,
			'source' => \financialYear\ClosingAccrualLib::SOURCE_INVOICE,
			'id' => $eInvoice['id'],
			'ePayment' => $ePayment,
			'hash' => fn(): ?string => \selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'],
			'paymentHash' => fn(): ?string => \payment\PaymentLib::getById($ePayment['id'])['accountingHash'],
		];

	}

	/**
	 * La clôture de l'exercice précédent, tenu en trésorerie, pour la seule pièce du cas quand elle la
	 * propose, puis l'exercice clos. Cochée comme l'utilisateur la coche : d'office pour une créance
	 * réglée en banque après le dernier jour, à la main pour une dette (`isCheckedByDefault()`). Rend
	 * l'empreinte de l'écriture, NULL quand la pièce n'est pas proposée.
	 */
	private function closePreviousCashYear(array $document): ?string {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getPreviousFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$candidates = $this->withVatChargeability(\structure\Configuration::CASH, fn() => \financialYear\ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, $cAccount));
		$candidates = array_values(array_filter($candidates, fn(array $candidate) => $candidate['source'] === $document['source'] and $candidate['id'] === $document['id']));

		$hash = NULL;

		if($candidates !== []) {

			$candidates[0]['isChecked'] = TRUE;

			$eReconciliation = \financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL, \financialYear\ReconciliationLib::CHECK_ACCRUAL);

			\financialYear\ClosingAccrualLib::writeEntry($eFinancialYear, $eReconciliation, $candidates, \financialYear\ClosingAccrualLib::getEntryLines($candidates, $cAccount, $eFinancialYear), 'Créances et dettes du décor');

			$hash = \financialYear\ReconciliationLib::getEntryHolder($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL, \financialYear\ReconciliationLib::CHECK_ACCRUAL)['hash'];

		}

		$this->setTenue($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CLOSE);

		return $hash;

	}

	/**
	 * Les lignes d'à-nouveaux d'une classe de comptes, telles que l'écran d'ouverture les montre et
	 * que l'ouverture les écrit (getRetainedEarningsToWrite()), ou telles que la reprise d'un FEC
	 * les garde, groupées par compte : le montant signé, débit positif, la présence d'un tiers et
	 * la pièce.
	 */
	private function getOpeningLines(string $class, bool $detailed): array {

		$cOperation = $detailed
			? \financialYear\OpeningLib::getRetainedEarningsToWrite($this->getPreviousFinancialYear(), $this->getFinancialYear(), '')
			: \financialYear\OpeningLib::getRetainedEarnings($this->getPreviousFinancialYear(), $this->getFinancialYear(), '');

		$lines = [];

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class) === FALSE) {
				continue;
			}

			$lines[] = [
				'signed' => ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'],
				'hasThirdParty' => ($eOperation->offsetExists('thirdParty') and $eOperation['thirdParty']->notEmpty()),
				'document' => $eOperation['document'],
			];

		}

		return $lines;

	}

	/** Le solde d'une classe de comptes sur un exercice, débit positif. */
	private function getBalance(\financialYear\FinancialYear $eFinancialYear, string $class): float {

		$eOperation = \journal\Operation::model()
			->select(['total' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float')])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', $class.'%')
			->get();

		return round($eOperation['total'] ?? 0.0, 2);

	}

	/** Les règlements de factures d'un mois que la frise de l'exercice compte comme prêts à s'importer à l'engagement. */
	private function countReadyPayments(string $date, string $type = 'invoice', string $direction = \invoicing\Invoicing::OUT): int {

		$month = substr($date, 0, 7);

		$cPaymentInvoice = ResumeLib::countNotImportedPayments($this->getStructureAccounting(), [$month], $type, $direction, accrual: TRUE);

		return $cPaymentInvoice->offsetExists($month) ? $cPaymentInvoice[$month]['count'] : 0;

	}

	/** Le motif d'attente que l'écran du mois du règlement pose sur lui. */
	private function getScreenIgnoredReason(\payment\Payment $ePayment, string $type = 'invoice', string $direction = \invoicing\Invoicing::OUT): ?string {

		return $this->getScreenPayment($ePayment, $type, $direction)['ignoredReason'];

	}

	/** Le règlement tel que l'écran du mois de son règlement le montre, avec ce qu'il pose sur lui. */
	private function getScreenPayment(\payment\Payment $ePayment, string $type = 'invoice', string $direction = \invoicing\Invoicing::OUT): \payment\Payment {

		$this->setAdminOnline();

		$from = $this->getMonth($ePayment['paidAt']);

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), $type, $from, date('Y-m-t', strtotime($from)), $direction);

		ImportLib::applyIgnoredReasons($cPayment);

		return $cPayment->find(fn($e) => $e->is($ePayment), limit: 1, default: new \payment\Payment(['ignoredReason' => 'absent de l\'écran', 'eFinancialYearDocument' => new \financialYear\FinancialYear()]));

	}

	private function getAccrualWhenAllowed(string $accountingMode): string {

		return match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
			\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
		};

	}

	/** L'exercice qui s'achève la veille de celui du jour. */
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

	/**
	 * La tenue et le statut d'un exercice, écrits en base. Un tableau et non l'élément, comme
	 * `setAccountingMode()` ; le cache de `FinancialYearLib` ne participe pas au rollback.
	 */
	private function setTenue(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, string $accountingType, string $status): void {

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType, 'status' => $status]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Une facture datée, réglée par un virement rapproché d'un mouvement bancaire daté lui aussi : c'est le
	 * rapprochement qui date le règlement (`ReconciliationLib::create()`).
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	private function createInvoicePaidLater(string $date, string $paidAt, float $paid = 120.00, array $items = self::ITEMS_VAT, \selling\Sale $eSale = new \selling\Sale()): array {

		$eInvoice = $this->createInvoice($eSale->notEmpty() ? $eSale : $this->createSaleWithItems($items, withPayment: FALSE));

		\selling\Invoice::model()->update($eInvoice, ['date' => $date]);

		return $this->payInvoice($eInvoice, $paidAt, $paid);

	}

	/**
	 * Le règlement d'une facture par un virement rapproché d'un mouvement bancaire daté.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment}
	 */
	private function payInvoice(\selling\Invoice $eInvoice, string $paidAt, float $paid): array {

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

		return [$this->getInvoiceForFec($eInvoice['id']), \payment\PaymentLib::getById($ePayment['id'])];

	}

	private function getMonth(string $date): string {

		return substr($date, 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
