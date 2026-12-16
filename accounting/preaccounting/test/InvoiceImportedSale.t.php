<?php
namespace preaccounting;

/**
 * La facture d'une vente déjà en comptabilité : sa propre pièce à l'engagement, ou celle d'un de ses règlements
 * (`Sale::isAccounted()`). Elle se facture par le bouton de la vente (`Sale::acceptGenerateInvoice()`) comme par
 * Facturer un client (`SaleLib::getAcceptedForInvoice()`, puis le `build()` de la facture), mais seule dans sa
 * facture (`Invoice::sales.accounted`), qui reprend l'empreinte de la vente (`selling\InvoiceLib::createFinal()`) :
 * le réimport n'écrit rien. Une vente réglée par la cagnotte se facture comme une autre : la recharge de la cagnotte
 * n'a pas de facture, la vente qu'elle règle en a une.
 *
 * Chaque régime joue dans sa propre transaction : l'import d'un régime ne reprend pas les ventes du précédent.
 *
 * Lancement : dev/test package=preaccounting file=InvoiceImportedSale
 */
class InvoiceImportedSaleTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Le compte des encaissements par cagnotte, un compte client du plan de la structure hôte (classe 41 exigée). */
	private const ACCOUNT_WALLET = '4197';

	private ?bool $hasVatBefore = NULL;

	public function tearDown(): void {

		if($this->hasVatBefore !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatBefore;
			$this->hasVatBefore = NULL;
		}

		parent::tearDown();

	}

	/** Une vente réglée par virement, rapprochée et importée, facturée seule par chacun des deux chemins. */
	public function testPaidSaleInvoicedAlone(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			foreach(['bouton', 'Facturer un client'] as $path) {

				$label = $regime.', '.$path;

				$eSale = $this->createSalePaidImported($hasVat);
				$ePayment = $this->getPayments($eSale)->first();

				$this->assertDiffer(NULL, $ePayment['accountingHash'], $label.' : le règlement est importé');
				$this->assertTrue($this->getSaleForInvoicing($eSale)->isAccounted(), $label.' : la vente est en comptabilité');

				$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];

				if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
					$this->assertDiffer(NULL, $saleHash, $label.' : la vente a sa pièce');
				} else {
					$this->assertEquals(NULL, $saleHash, $label.' : la pièce est celle du règlement');
				}

				$operations = $this->countOperations();

				$eInvoice = $this->createInvoiceByPath($eSale, $path, $label);

				$this->assertEquals($saleHash, $eInvoice['accountingHash'], $label.' : la facture reprend l\'empreinte de la vente');
				$this->assertSettledOnInvoice($ePayment, $eInvoice, $label);
				$this->assertEquals($operations, $this->countOperations(), $label.' : la facture n\'écrit rien');

				$this->reimport();

				$this->assertEquals($operations, $this->countOperations(), $label.' : le réimport n\'écrit rien');

			}

		});

	}

	/**
	 * Une vente sans règlement, écrite à l'engagement une fois son mois échu, puis facturée seule : la facture garde
	 * la pièce de la vente, son règlement s'écrit une fois, contre le client de cette pièce, et la facture électronique
	 * émise ensuite n'écrit rien de plus. Au livre des recettes, la même vente n'est pas en comptabilité et suit le
	 * chemin ordinaire.
	 */
	public function testUnpaidSaleInvoicedThenPaid(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			$eSale = $this->createSaleOfFirstMonth($hasVat);
			$this->import('sale', $this->getDocumentMonth());

			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);
			$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];

			$this->assertEquals($isAccrual, $this->getSaleForInvoicing($eSale)->isAccounted(), $regime.' : la vente est en comptabilité à l\'engagement seulement');

			$operations = $this->countOperations();
			$product = $this->sumProduct();

			$eInvoice = $this->createInvoiceByPath($eSale, 'bouton', $regime);

			$this->assertEquals($saleHash, $eInvoice['accountingHash'], $regime.' : la facture reprend l\'empreinte de la vente');

			$this->reimport();

			$this->assertEquals($operations, $this->countOperations(), $regime.' : le réimport n\'écrit rien avant le règlement');

			$ePayment = $this->addPaymentReconciled($eInvoice, 120.00);

			$this->reimport();

			$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $regime.' : le règlement s\'importe');

			$productHt = $hasVat ? -100.00 : -120.00;

			$this->assertEquals(round($product + ($isAccrual ? 0.0 : $productHt), 2), $this->sumProduct(), $regime.' : le produit s\'écrit une fois');

			if($isAccrual) {

				$this->assertEquals(0.0, $this->sumClass('411', [$saleHash, \payment\PaymentLib::getById($ePayment['id'])['accountingHash']]), $regime.' : le règlement solde le client de la pièce de la vente');

				$operations = $this->countOperations();

				$this->createInvoicing(\selling\InvoiceLib::getById($eInvoice['id']));
				$this->reimport();

				$this->assertEquals($operations, $this->countOperations(), $regime.' : la facture électronique émise ensuite n\'écrit rien');

			}

		});

	}

	/**
	 * La facture d'une vente déjà écrite, envoyée sur la plateforme agréée avant son règlement : la facture
	 * électronique a la pièce de la vente, et ni elle ni son règlement ne réécrivent le produit.
	 */
	public function testUnpaidSaleInvoicedThenSentElectronically(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			$eSale = $this->createSaleOfFirstMonth($hasVat);
			$this->import('sale', $this->getDocumentMonth());

			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);
			$saleHash = \selling\SaleLib::getById($eSale['id'])['accountingHash'];

			$eInvoice = $this->createInvoiceByPath($eSale, 'bouton', $regime);

			$operations = $this->countOperations();
			$product = $this->sumProduct();

			$eInvoicing = $this->createInvoicing(\selling\InvoiceLib::getById($eInvoice['id']));

			$this->assertEquals($saleHash, \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'], $regime.' : la facture électronique reprend l\'empreinte de la facture');

			$this->reimport();

			$this->assertEquals($operations, $this->countOperations(), $regime.' : la facture électronique n\'écrit rien');

			$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 120.00, 'Virement de la facture électronique');
			$ePayment = $this->createPaymentOnInvoicing(\invoicing\InvoicingLib::getById($eInvoicing['id']), 120.00, $eCashflow);
			$this->reimport();

			$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $regime.' : le règlement s\'importe');

			$productHt = $hasVat ? -100.00 : -120.00;

			$this->assertEquals(round($product + ($isAccrual ? 0.0 : $productHt), 2), $this->sumProduct(), $regime.' : le produit s\'écrit une fois');

		});

	}

	/** Une vente en comptabilité refusée dans une facture de plusieurs ventes, et hors de la liste des ventes à ajouter. */
	public function testAccountedSaleRefusedInGroupedInvoice(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			// À l'engagement la vente non réglée a sa pièce : le refus ne doit rien à `Invoice::sales.paid`
			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$eSaleAccounted = $this->createSaleOfFirstMonth($hasVat);
				$this->import('sale', $this->getDocumentMonth());
			} else {
				$eSaleAccounted = $this->createSalePaidImported($hasVat);
			}

			$eSaleOther = $this->createSaleOfFirstMonth($hasVat);

			$this->assertTrue($this->getSaleForInvoicing($eSaleAccounted)->isAccounted(), $regime.' : la première vente est en comptabilité');
			$this->assertFalse($this->getSaleForInvoicing($eSaleOther)->isAccounted(), $regime.' : la seconde ne l\'est pas');

			$invoices = $this->countInvoices();

			[, $fw] = $this->buildInvoice($eSaleAccounted, [$eSaleAccounted['id'], $eSaleOther['id']]);

			$this->assertTrue($fw->has('Invoice::sales.accounted'), $regime.' : la facture des deux ventes est refusée');
			$this->assertEquals($invoices, $this->countInvoices(), $regime.' : aucune facture créée');

			$eCustomer = \selling\CustomerLib::getById($eSaleAccounted['customer']['id']);

			$cSaleSelected = \selling\SaleLib::getAcceptedForInvoice($eCustomer, [$eSaleAccounted['id']]);
			$this->assertEquals(0, \selling\SaleLib::getForInvoiceByCustomer($eCustomer, $cSaleSelected, 3650)->count(), $regime.' : aucune vente à ajouter à une vente en comptabilité');

			$cSaleSelected = \selling\SaleLib::getAcceptedForInvoice($eCustomer, [$eSaleOther['id']]);
			$this->assertFalse($this->isListed($eCustomer, $cSaleSelected, $eSaleAccounted['id']), $regime.' : la vente en comptabilité ne s\'ajoute pas à une autre');

			$this->assertTrue($this->isListed($eCustomer, new \Collection(), $eSaleAccounted['id']), $regime.' : Facturer un client la propose seule');

		});

	}

	/**
	 * Une vente réglée par la cagnotte se facture (décidé le 2026-12-16), par son bouton et par Facturer un client,
	 * aux quatre régimes, avant ou après son import : la facture porte la TVA de la vente, et l'import n'écrit son
	 * produit et sa TVA qu'une fois.
	 */
	public function testWalletPaymentInvoiced(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			$this->setWalletCustomerAccountNumber(self::ACCOUNT_WALLET);

			foreach(['bouton', 'Facturer un client'] as $path) {

				foreach([FALSE, TRUE] as $importedBefore) {

					$label = $regime.', '.$path.', cagnotte '.($importedBefore ? 'importée' : 'pas encore importée');

					$product = $this->sumProduct();
					$vat = $this->sumClass((string)\account\AccountSetting::VAT_CLASS);

					$eSale = $this->createSaleWallet($hasVat);
					$ePayment = $this->getPayments($eSale)->first();

					$this->assertTrue($ePayment['methodWallet']->notEmpty(), $label.' : le règlement a débité la cagnotte');

					if($importedBefore) {
						$this->reimport();
						$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $label.' : le règlement est importé');
					}

					$operations = $this->countOperations();

					$eInvoice = $this->createInvoiceByPath($eSale, $path, $label);
					$eSale = \selling\SaleLib::getById($eSale['id']);

					$this->assertTrue($eInvoice->notEmpty(), $label.' : la facture est créée');
					$this->assertEquals($eSale['vat'], $eInvoice['vat'], $label.' : la facture porte la TVA de la vente');
					$this->assertEquals($hasVat ? 20.00 : 0.00, (float)$eInvoice['vat'], $label.' : 20 % de 100 HT, ou rien sans assujettissement');
					$this->assertEquals($eSale['priceIncludingVat'], $eInvoice['priceIncludingVat'], $label.' : et son montant');
					$this->assertTrue(\payment\PaymentLib::getById($ePayment['id'])['invoice']->is($eInvoice), $label.' : le règlement par la cagnotte passe sur la facture');
					$this->assertTrue(str_contains($this->getInvoicePdf($eInvoice), 'Reçu Cagnotte de'), $label.' : la facture dit ce que la cagnotte a réglé');

					if($importedBefore) {
						$this->assertEquals($operations, $this->countOperations(), $label.' : la facture n\'écrit rien');
					}

					$this->reimport();

					$this->assertEquals(round($product + ($hasVat ? -100.00 : -120.00), 2), $this->sumProduct(), $label.' : le produit s\'écrit une fois');
					$this->assertEquals(round($vat + ($hasVat ? -20.00 : 0.00), 2), $this->sumClass((string)\account\AccountSetting::VAT_CLASS), $label.' : la TVA s\'écrit une fois');

					$operations = $this->countOperations();
					$this->reimport();
					$this->assertEquals($operations, $this->countOperations(), $label.' : le réimport n\'écrit rien');

				}

			}

		});

	}

	/**
	 * Le débit de la cagnotte précède la facture : l'import écrit la TVA collectée de la vente à la date du débit, où
	 * elle est exigible (BOI-TVA-BASE-20-40, § 280), et non à celle de la facture. À l'engagement, sous l'exigibilité
	 * aux encaissements du décor, la facture la pose à sa date en attente d'encaissement, et le débit l'en sort à la
	 * sienne.
	 */
	public function testWalletDebitBeforeInvoiceVatDate(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			$this->setWalletCustomerAccountNumber(self::ACCOUNT_WALLET);

			$eSale = $this->createSaleWallet($hasVat);
			$ePayment = $this->getPayments($eSale)->first();

			// Sans `build()` : la date d'un débit de cagnotte ne se change par aucun formulaire, et le cas la veut le jour de
			// la livraison, avant la facture du jour
			$debitDate = \selling\SaleLib::getById($eSale['id'])['deliveredAt'];
			\payment\Payment::model()->update($ePayment, ['paidAt' => $debitDate]);

			$eInvoice = $this->createInvoiceByPath($eSale, 'bouton', $regime);

			$this->assertTrue($debitDate < $eInvoice['date'], $regime.' : le débit précède la facture');

			$this->reimport();

			$hashes = array_values(array_filter([
				\payment\PaymentLib::getById($ePayment['id'])['accountingHash'],
				\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'],
				\selling\SaleLib::getById($eSale['id'])['accountingHash'],
			]));

			$this->assertEquals($hasVat ? [$debitDate] : [], $this->getVatDates($hashes, \account\AccountSetting::VAT_SELL_CLASS_PREFIX), $regime.' : la TVA collectée s\'écrit à la date du débit');

			if($hasVat and $accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertEquals([$debitDate, $eInvoice['date']], $this->getVatDates($hashes, \account\AccountSetting::VAT_SELL_PENDING_CLASS), $regime.' : la facture la pose en attente à sa date, le débit l\'en sort à la sienne');
			}

		});

	}

	/**
	 * Sans comptabilité, la vente réglée par la cagnotte se facture aussi, avec la TVA de la vente.
	 */
	public function testWalletPaymentInvoicedWithoutAccounting(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			// Sans `build()` : la comptabilité ne se désactive par aucun formulaire, et la transaction rend le réglage
			\structure\Feature::model()
				->whereStructure($this->eStructure)
				->update(['hasAccounting' => FALSE]);

			\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] = FALSE;

			try {

				$this->assertFalse(\structure\StructureLib::getById($this->eStructure['id'])->hasAccounting(), $regime.' : la structure ne tient pas sa comptabilité');

				foreach(['bouton', 'Facturer un client'] as $path) {

					$label = $regime.', sans comptabilité, '.$path;

					$eSale = $this->createSaleWallet($hasVat);
					$eInvoice = $this->createInvoiceByPath($eSale, $path, $label);

					$this->assertEquals(\selling\SaleLib::getById($eSale['id'])['vat'], $eInvoice['vat'], $label.' : la facture porte la TVA de la vente');
					$this->assertEquals($hasVat ? 20.00 : 0.00, (float)$eInvoice['vat'], $label.' : 20 % de 100 HT, ou rien sans assujettissement');

				}

			} finally {
				\structure\FeatureLib::forget(\structure\Structure::getConnected());
			}

		});

	}

	/**
	 * Le débit d'une cagnotte n'ouvre pas de facture d'acompte, quand le même acompte réglé par virement en ouvre une.
	 */
	public function testWalletPaymentNoDepositInvoice(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			foreach(['virement', 'cagnotte'] as $method) {

				$label = $regime.', acompte par '.$method;

				$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);

				// Sans `build()` : un acompte se règle sur une vente confirmée, que le cas veut sans livraison
				\selling\Sale::model()->update($eSale, ['preparationStatus' => \selling\Sale::CONFIRMED]);

				if($method === 'cagnotte') {

					\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 200.00);

					$eSale = \selling\SaleLib::getById($eSale['id']);
					$eSale['customer'] = \selling\CustomerLib::getById($eSale['customer']['id']);

					$this->createPayment($eSale, 50.00, $this->getMethodWallet());

				} else {
					$this->createPayment(\selling\SaleLib::getById($eSale['id']), 50.00, $this->getMethodTransfer());
				}

				$eSale = $this->getSaleForInvoicing($eSale);

				$this->assertEquals(\selling\Sale::PARTIAL_PAID, $eSale['paymentStatus'], $label.' : la vente est réglée en partie');
				$this->assertEquals($method === 'virement', $eSale->acceptGenerateDepositInvoice(), $label.' : la facture d\'acompte se propose par virement seulement');

			}

		});

	}

	/** Un acompte importé ferme la facture d'acompte, comme avant. */
	public function testDepositRefusedOnceAccounted(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			if($accountingMode !== \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);

			// Sans `build()` : un acompte se règle sur une vente confirmée, que le cas veut sans livraison
			\selling\Sale::model()->update($eSale, ['preparationStatus' => \selling\Sale::CONFIRMED]);

			$ePayment = $this->createPaymentReconciled(\selling\SaleLib::getById($eSale['id']), 50.00);

			$this->assertEquals(\selling\Sale::PARTIAL_PAID, $this->getSaleForInvoicing($eSale)['paymentStatus'], $regime.' : la vente est réglée en partie');
			$this->assertTrue($this->getSaleForInvoicing($eSale)->acceptGenerateDepositInvoice(), $regime.' : la facture d\'acompte se propose avant l\'import');

			$this->import('sale', $this->getPaymentMonth());

			$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $regime.' : l\'acompte est importé');
			$this->assertFalse($this->getSaleForInvoicing($eSale)->acceptGenerateDepositInvoice(), $regime.' : la facture d\'acompte ne se propose plus');

		});

	}

	/**
	 * L'avoir de la facture d'une vente déjà en comptabilité, sans remboursement. Relevé, sans règle neuve : à
	 * l'engagement il écrit sa pièce et annule le produit de la vente ; au livre des recettes il n'écrit rien tant que
	 * rien n'est remboursé.
	 */
	public function testCreditNoteOfAccountedSale(): void {

		$this->eachRegimeFresh(function(string $accountingMode, bool $hasVat, string $regime): void {

			$eSale = $this->createSalePaidImported($hasVat);
			$eInvoice = $this->createInvoiceByPath($eSale, 'bouton', $regime);

			$operations = $this->countOperations();
			$product = $this->sumProduct();

			$eInvoiceCredit = $this->createCreditNote($eInvoice, $hasVat);
			$this->reimport();

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(0.0, $this->sumProduct(), $regime.' : l\'avoir annule le produit de la vente');
				$this->assertEquals($hasVat ? 3 : 2, $this->countOperations() - $operations, $regime.' : en une pièce de client, de produit et de TVA');

				// La vente est réglée : l'avoir non remboursé laisse au client un crédit ouvert, et la pièce de la vente reste
				// lettrée avec son règlement
				$creditHash = \selling\InvoiceLib::getById($eInvoiceCredit['id'])['accountingHash'];

				$this->assertEquals([NULL], $this->getLetterings($creditHash), $regime.' : le client de l\'avoir reste ouvert');
				$this->assertEquals(['AA'], $this->getLetterings($eInvoice['accountingHash']), $regime.' : le client de la vente reste lettré avec son règlement');

			} else {
				$this->assertEquals($product, $this->sumProduct(), $regime.' : l\'avoir sans remboursement n\'écrit rien');
				$this->assertEquals($operations, $this->countOperations(), $regime.' : aucune écriture');
			}

		});

	}

	/**
	 * Les quatre régimes, chacun dans une transaction neuve, sur un exercice et une TVA posés.
	 */
	private function eachRegimeFresh(\Closure $scenario): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario): void {

			$this->tearDown();
			$this->setUp();

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$scenario($accountingMode, $hasVat, $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie'));

		});

	}

	/** Une vente livrée le premier jour de l'exercice, sans règlement : à l'engagement son mois est échu. */
	private function createSaleOfFirstMonth(bool $hasVat): \selling\Sale {

		$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);

		// Sans `build()` : la date de livraison d'une vente livrée ne se modifie plus, et le cas la veut dans un mois échu
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Une vente du premier mois, réglée par virement et rapprochée, puis importée sur ses deux mois. */
	private function createSalePaidImported(bool $hasVat): \selling\Sale {

		$eSale = $this->createSaleOfFirstMonth($hasVat);

		$this->createPaymentReconciled($eSale, 120.00);

		$this->import('sale', $this->getDocumentMonth());
		$this->import('sale', $this->getPaymentMonth());

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** Un règlement par virement sur la vente, rapproché d'un mouvement du jour de son montant. */
	private function createPaymentReconciled(\selling\Sale $eSale, float $amount): \payment\Payment {

		$ePayment = $this->createPayment($eSale, $amount, $this->getMethodTransfer());

		// Sans `build()` : le cas veut ce rapprochement-là, que le formulaire écrit à l'identique
		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Virement du décor de facturation'),
			'source' => \bank\Reconciliation::SALE,
			'payment' => \payment\PaymentTransactionLib::getAll($eSale, \payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])->find(fn($e) => $e->is($ePayment), limit: 1),
			'sale' => \selling\SaleLib::getById($eSale['id']),
			'amount' => $amount,
		]);

		\bank\ReconciliationLib::create($eReconciliation);

		return \payment\PaymentLib::getById($ePayment['id']);

	}

	/** Une vente du premier mois réglée par la cagnotte de son client. */
	private function createSaleWallet(bool $hasVat): \selling\Sale {

		$eSale = $this->createSaleOfFirstMonth($hasVat);

		// Le mode cagnotte n'accepte qu'un client dont la cagnotte est ouverte, ce que le règlement lit sur le client de sa vente
		\payment\WalletLib::enable(\selling\CustomerLib::getById($eSale['customer']['id']), 200.00);

		$eSale['customer'] = \selling\CustomerLib::getById($eSale['customer']['id']);

		$this->createPayment($eSale, 120.00, $this->getMethodWallet());

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * L'avoir de la facture, comme le produit le fait : une vente clonée de la vente facturée, qui la désigne par
	 * `duplicateOf`, aux montants négatifs, facturée à part.
	 */
	private function createCreditNote(\selling\Invoice $eInvoice, bool $hasVat): \selling\Invoice {

		$eSale = $this->createSaleWithItems([[-120.00, $hasVat ? 20.0 : 0.0]], withPayment: FALSE);

		// Sans getClone() ni build() : `duplicateOf` n'est pas une propriété qu'un formulaire poste, et la comptabilité
		// ne lit de l'avoir que son montant et la vente qu'il corrige
		\selling\Sale::model()->update($eSale, ['duplicateOf' => new \selling\Sale(['id' => first($eInvoice['sales'])])]);

		$eInvoiceCredit = $this->createInvoice($eSale);

		$this->assertTrue($eInvoiceCredit->isCreditNote(), 'le décor pose un avoir');

		return $eInvoiceCredit;

	}

	/** La facture d'une seule vente, par le chemin nommé : le bouton de la vente, ou la sélection de Facturer un client. */
	private function createInvoiceByPath(\selling\Sale $eSale, string $path, string $label): \selling\Invoice {

		if($path === 'bouton') {
			$this->assertTrue($this->getSaleForInvoicing($eSale)->acceptGenerateInvoice(), $label.' : le bouton propose la facture');
		} else {
			$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);
			$this->assertTrue($this->isListed($eCustomer, new \Collection(), $eSale['id']), $label.' : Facturer un client propose la vente');
		}

		[$eInvoice, $fw] = $this->buildInvoice($eSale, [$eSale['id']]);
		$this->assertTrue($fw->ok(), $label.' : la facture se construit ('.implode(', ', array_column($fw->get(), 1)).')');

		\selling\InvoiceLib::create($eInvoice);
		\selling\InvoiceLib::associateDocument($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * La facture construite comme le formulaire de Facturer un client la poste, et le relevé de ses refus.
	 *
	 * @return array{0: \selling\Invoice, 1: \FailWatch}
	 */
	private function buildInvoice(\selling\Sale $eSale, array $sales): array {

		$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);

		$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL)->merge([
			'customer' => $eCustomer,
			'generation' => \selling\Invoice::NOW,
		]);

		$fw = new \FailWatch();

		$eInvoice->build(\selling\InvoiceLib::getPropertiesCreate()($eInvoice), [
			'sales' => $sales,
			'date' => \Clock::date(),
			'dueDate' => \Clock::date(),
			'paymentCondition' => $eInvoice['paymentCondition'],
			'header' => $eInvoice['header'],
			'footer' => $eInvoice['footer'],
			'status' => \selling\Invoice::CONFIRMED,
		], new \PropertyList('create'));

		return [$eInvoice, $fw];

	}

	private function assertSettledOnInvoice(\payment\Payment $ePayment, \selling\Invoice $eInvoice, string $label): void {

		$ePaymentAfter = \payment\PaymentLib::getById($ePayment['id']);

		$this->assertEquals(\payment\Payment::INVOICE, $ePaymentAfter['source'], $label.' : le règlement passe sur la facture');
		$this->assertTrue($ePaymentAfter['invoice']->is($eInvoice), $label.' : sur cette facture');
		$this->assertEquals($ePayment['accountingHash'], $ePaymentAfter['accountingHash'], $label.' : avec son empreinte');
		$this->assertEquals(1, \payment\Payment::model()->whereInvoice($eInvoice)->count(), $label.' : sans copie');

	}

	/** Ventes, factures et cagnotte, au mois du document et au mois du règlement. */
	private function reimport(): void {

		foreach(['sale', 'invoice', 'wallet'] as $type) {
			foreach([$this->getDocumentMonth(), $this->getPaymentMonth()] as $month) {
				$this->import($type, $month);
			}
		}

	}

	/** Les lettres des lignes de client d'un groupe d'écritures. */
	private function getLetterings(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['lettering'])
			->whereHash($hash)
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS.'%')
			->getCollection();

		$letterings = [];

		foreach($cOperation as $eOperation) {
			$letterings[] = $eOperation['lettering'];
		}

		return $letterings;

	}

	/** Les dates, triées et sans doublon, des lignes d'un compte de TVA écrites par les pièces données. */
	private function getVatDates(array $hashes, string $class): array {

		$dates = \journal\Operation::model()
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', $class.'%')
			->getColumn('date');

		$dates = array_values(array_unique($dates));
		sort($dates);

		return $dates;

	}

	/** Le contenu du PDF de la facture, lu comme la page qui l'imprime (`selling/pdf:getInvoice`). */
	private function getInvoicePdf(\selling\Invoice $eInvoice): string {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$eInvoice['customer']['user'] = \user\UserLib::getById($eInvoice['customer']['user']);

		\selling\SaleLib::fillForInvoice($eInvoice);

		return new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($eInvoice['structure']['id']));

	}

	/** La vente figure dans la liste de Facturer un client, à côté de la sélection donnée. */
	private function isListed(\selling\Customer $eCustomer, \Collection $cSaleSelected, int $saleId): bool {

		return in_array($saleId, \selling\SaleLib::getForInvoiceByCustomer($eCustomer, $cSaleSelected, 3650)->getIds(), TRUE);

	}

	private function getPayments(\selling\Sale $eSale): \Collection {

		return \payment\PaymentTransactionLib::getAll($eSale);

	}

	private function getSaleForInvoicing(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale['id'])
			->get();

	}

	private function countOperations(): int {

		return \journal\Operation::model()->count();

	}

	private function countInvoices(): int {

		return \selling\Invoice::model()->whereStructure($this->eStructure)->count();

	}

	/** Le solde signé (débit moins crédit) des comptes de produit, sur tout le journal de la transaction. */
	private function sumProduct(): float {

		return $this->sumClass('7');

	}

	private function sumClass(string $class, array $hashes = []): float {

		$cOperation = \journal\Operation::model()
			->select(['amount', 'type'])
			->whereAccountLabel('LIKE', $class.'%')
			->whereHash('IN', $hashes, if: $hashes !== [])
			->getCollection();

		$sum = 0.0;

		foreach($cOperation as $eOperation) {
			$sum += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -1 * $eOperation['amount'];
		}

		return round($sum, 2) + 0.0;

	}

	/**
	 * Sans `build()`, qui demanderait le reste des réglages de TVA : seul compte ici l'assujettissement, que
	 * le cas fait varier et que `tearDown()` rend avec la transaction.
	 */
	private function setHasVat(bool $hasVat): void {

		$this->hasVatBefore ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

}
?>
