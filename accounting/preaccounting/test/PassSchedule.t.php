<?php
namespace preaccounting;

/**
 * La souscription d'un abonnement hors AMAP, dans les quatre régimes.
 *
 * La souscription est la seule écriture des abonnements qui entre en comptabilité : une vente `SALE`, livrée du jour,
 * facturée quand son règlement est noté (`\pass\PassLib::subscribe()`), avec une ligne par taux sur le produit de
 * l'offre. Les ventes de livraison ne sont pas facturées et restent hors de la préaccomptabilité, qui ne lit que les
 * ventes `SALE` et `MARKET` (`SaleLib::countDeliveredByMonth()`).
 *
 * Le prix de la souscription est un acompte sur des biens livrés plus tard, dont la taxe est exigible à
 * l'encaissement (CGI, art. 269, 2, a) : la facture prend la date du règlement, et ses lignes sont des biens.
 *
 * Lancement : dev/test package=preaccounting file=PassSchedule
 */
class PassScheduleTest extends FecFixtureTest {

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

		// Les acomptes que le produit génère lui-même reçoivent une page blanche pour PDF : leur rendu passerait par
		// www.dev, qui ne voit pas la transaction du test
		\main\PdfLib::setBlank(TRUE);

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;

	}

	/** Réglée à l'ajout, la souscription est facturée du jour, en biens, et ses écritures valent le prix de l'offre. */
	public function testSubscriptionInvoiceEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$ePass = $this->subscribe($this->createOffer());

			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$this->assertTrue($eSale['invoice']->notEmpty(), $label.' : la souscription réglée est facturée');
			$this->assertEquals(30.0, $eSale['priceIncludingVat'], $label.' : la vente vaut le prix de l\'offre');

			$cItem = \selling\Item::model()
				->select(['nature', 'vatRate'])
				->whereSale($eSale)
				->getCollection();

			$this->assertEquals($hasVat ? 2 : 1, $cItem->count(), $label.' : une ligne par taux');
			$this->assertEquals([\selling\Item::GOOD], array_values(array_unique($cItem->getColumn('nature'))), $label.' : des biens');

			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(\Clock::date(), $eInvoice['date'], $label.' : la facture prend la date du règlement');

			$this->assertInvoiceConsistent($accountingMode, $eInvoice, $label.', facture de la souscription');

		});

	}

	/**
	 * Réglée après coup, la souscription est facturée quand sa vente passe à payée (`\pass\PassLib::invoiceOnPayment()`),
	 * à la date du règlement. Un règlement daté avant la dernière facture de la structure prend la date de cette facture,
	 * le règlement gardant la sienne : c'est le choix écrit dans le docblock de `invoiceOnPayment()`.
	 */
	public function testInvoiceOnPaymentEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$eOffer = $this->createOffer();

			// Réglée du jour, après coup
			$eSale = $this->payAfter($this->subscribe($eOffer, paid: FALSE), \Clock::date());
			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(\Clock::date(), $eInvoice['date'], $label.' : la facture prend la date du règlement');
			$this->assertInvoiceConsistent($accountingMode, $eInvoice, $label.', règlement après coup');

			// Réglée après coup, à une date antérieure à la dernière facture
			$paidAt = date('Y-m-d', strtotime(\Clock::date().' - 1 day'));
			$lastDate = \selling\InvoiceLib::getLastDate($this->getStructureFull());

			$eSale = $this->payAfter($this->subscribe($eOffer, paid: FALSE), $paidAt);
			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals($paidAt, $eSale['paidAt'], $label.' : le règlement garde sa date');
			$this->assertEquals($lastDate, $eInvoice['date'], $label.' : la facture prend la date de la dernière facture');
			$this->assertTrue($eInvoice['date'] > $paidAt, $label.' : postérieure au règlement');
			$this->assertInvoiceConsistent($accountingMode, $eInvoice, $label.', règlement antérieur à la dernière facture');

		});

	}

	/**
	 * Réglée en trois fois, la souscription reçoit une facture d'acompte par règlement, du montant encaissé
	 * (BOI-TVA-BASE-20-10, § 65), puis la facture finale au solde, qui reprend les deux acomptes. Livrée sans facture
	 * finale, elle n'entre pas dans l'export des ventes sans facture, qui la compterait une seconde fois.
	 */
	public function testScheduleEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$ePass = $this->subscribe($this->createOffer(), payments: 3);
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$this->assertTrue($eSale['invoice']->empty(), $label.' : pas de facture finale avant le solde');
			$this->assertEquals(0, SaleLib::filterForAccountingCheck($this->getStructureAccounting(), new \Search(['ids' => [$eSale['id']]]))->select(['id'])->getCollection()->count(), $label.' : hors de l\'export des ventes sans facture');

			$this->pay($eSale, 10.0);

			$cInvoiceDeposit = \selling\Invoice::model()
				->select(['id'])
				->whereDepositSale($eSale)
				->sort(['id' => SORT_ASC])
				->getCollection();

			$this->assertEquals(2, $cInvoiceDeposit->count(), $label.' : une facture d\'acompte par règlement');

			foreach($cInvoiceDeposit as $eInvoiceDeposit) {

				$eInvoiceDeposit = \selling\InvoiceLib::getById($eInvoiceDeposit['id']);

				$this->assertEquals(\selling\Invoice::DEPOSIT, $eInvoiceDeposit['profile'], $label);
				$this->assertEquals(10.0, $eInvoiceDeposit['priceIncludingVat'], $label.' : l\'acompte vaut le montant encaissé');
				$this->assertDepositFec($accountingMode, $eInvoiceDeposit, $label);

			}

			$this->pay($eSale, 10.0);

			$eSale = \selling\SaleLib::getById($eSale['id']);
			$this->assertTrue($eSale['invoice']->notEmpty(), $label.' : le solde reçoit la facture finale');

			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(2, count($eInvoice['deposits']), $label.' : la finale reprend les deux acomptes');
			$this->assertEquals(30.0, $eInvoice['priceIncludingVat'], $label.' : la finale vaut le prix');
			$this->assertEquals(10.0, $eInvoice['netPriceIncludingVat'], $label.' : reste à payer de la finale, le prix moins les acomptes');

		});

	}

	/**
	 * Un acompte dont la génération a échoué ne fait pas refuser le règlement qui solde : la facture finale attend, la
	 * passe remet l'acompte en attente au lieu du brouillon (`InvoiceLib::failGeneration()`), et sa génération crée la
	 * finale (`\pass\PassLib::invoiceAfterDeposit()`), qui reprend les deux acomptes. Le chemin passe sans erreur par
	 * l'observateur de création de facture (`\bank\SellingObserverLib::invoiceCreated()`) dans les quatre régimes. Le
	 * solde, daté de la veille, laisse la finale à la date de la dernière facture, celle de l'acompte généré du jour.
	 */
	public function testDepositFailedEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$ePass = $this->subscribe($this->createOffer(), payments: 3);
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$this->pay($eSale, 10.0);

			// La génération du second acompte a planté il y a deux heures
			$eInvoiceFailed = \selling\Invoice::model()
				->select(['id'])
				->whereDepositSale($eSale)
				->sort(['id' => SORT_DESC])
				->get();

			\selling\Invoice::model()->update($eInvoiceFailed, [
				'status' => \selling\Invoice::CONFIRMED,
				'generation' => \selling\Invoice::PROCESSING,
				'generationAt' => date('Y-m-d H:i:s', strtotime(\Clock::datetime().' - 2 hours'))
			]);

			$paidAt = date('Y-m-d', strtotime(\Clock::date().' - 1 day'));

			$this->pay($eSale, 10.0, $paidAt);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus'], $label.' : le règlement qui solde est validé');
			$this->assertTrue($eSale['invoice']->empty(), $label.' : la finale attend l\'acompte');

			$eInvoiceFailed = \selling\InvoiceLib::getById($eInvoiceFailed['id'], \selling\Invoice::getSelection());

			\selling\InvoiceLib::failGeneration($eInvoiceFailed);

			$eInvoiceFailed = \selling\InvoiceLib::getById($eInvoiceFailed['id'], \selling\Invoice::getSelection());

			$this->assertEquals(\selling\Invoice::CONFIRMED, $eInvoiceFailed['status'], $label.' : l\'acompte n\'est pas remis au brouillon');
			$this->assertEquals(\selling\Invoice::WAITING, $eInvoiceFailed['generation'], $label.' : l\'acompte repart en attente');

			$lastDate = \selling\InvoiceLib::getLastDate($this->getStructureFull());

			$this->generateDeposit($eInvoiceFailed);

			$eSale = \selling\SaleLib::getById($eSale['id']);
			$this->assertTrue($eSale['invoice']->notEmpty(), $label.' : l\'acompte généré crée la finale');

			$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

			$this->assertEquals(2, count($eInvoice['deposits']), $label.' : la finale reprend les deux acomptes');
			$this->assertEquals(10.0, $eInvoice['netPriceIncludingVat'], $label.' : reste à payer de la finale, le prix moins les acomptes');
			$this->assertEquals($lastDate, $eInvoice['date'], $label.' : la finale prend la date de la dernière facture');
			$this->assertTrue($eInvoice['date'] > $paidAt, $label.' : postérieure au solde');

		});

	}

	/**
	 * Résilié avant toute livraison, l'abonnement rend ses deux acomptes de 10 € (`\pass\PassLib::cancel()`) : chaque
	 * avoir d'acompte, remboursé le jour même, passe exactement les écritures de son acompte en sens inverse, compte par
	 * compte, dans les quatre régimes. En trésorerie et au livre des recettes, l'avoir négatif ne laisse aucun reste
	 * à ventiler (`RatioTransaction`) : l'égalité au miroir le constate. Sans TVA, ni l'acompte ni l'avoir n'en portent.
	 */
	public function testDepositCreditNoteEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			// Sur le premier régime, le produit génère lui-même les acomptes, que l'assertion qui suit le règlement juge :
			// posés générés par le test, elle ne vérifierait plus rien. Un seul régime suffit, la génération au règlement
			// (`\pass\PassLib::invoiceDeposits()`) ne lisant pas le régime
			$pdf = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat);

			$ePass = $this->subscribe($this->createOffer(), payments: 3, pdf: $pdf);
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$this->pay($eSale, 10.0, pdf: $pdf);

			if($pdf) {

				$this->assertEquals(2, \selling\Invoice::model()
					->whereDepositSale($eSale)
					->whereStatus(\selling\Invoice::GENERATED)
					->count(), $label.' : les deux acomptes sont générés au règlement');

			}

			$this->assertTrue(\pass\PassLib::cancel(new \pass\Pass(['id' => $ePass['id'], 'canceledReason' => NULL, 'cancelEnd' => 0]), new \payment\Payment([
				'method' => $this->getMethodCheck(),
				'paidAt' => \Clock::date(),
			])), $label.' : résilié');

			$cInvoiceCredit = \selling\Invoice::model()
				->select(['id', 'creditNoteOf'])
				->whereDepositSale($eSale)
				->whereCreditNoteOf('!=', NULL)
				->getCollection();

			$this->assertEquals(2, $cInvoiceCredit->count(), $label.' : un avoir par acompte');

			foreach($cInvoiceCredit as $eInvoiceCredit) {

				$fecDeposit = $this->getFecRounded($eInvoiceCredit['creditNoteOf']['id']);
				$fecCredit = $this->getFecRounded($eInvoiceCredit['id']);

				$this->assertEquals(array_map(fn($value) => round(-$value, 2), $fecDeposit), $fecCredit, $label.' : l\'avoir d\'acompte passe les écritures de l\'acompte en sens inverse');
				$this->assertEquals($hasVat, ($fecCredit['44587000'] ?? 0.0) !== 0.0, $label.' : TVA sur l\'avoir selon l\'assujettissement');

			}

		});

	}

	/**
	 * Ce que fait la passe pour un acompte en attente (`InvoiceLib::generateWaiting()`), sans construire son PDF, que le
	 * test ne lit pas : le numéro, l'état généré, puis la finale qui n'attendait plus que cet acompte.
	 */
	private function generateDeposit(\selling\Invoice $eInvoice): void {

		\pass\PassFixtureTest::setGenerated($eInvoice);

		\pass\PassLib::invoiceAfterDeposit($eInvoice['depositSale']);

	}

	// Les écritures d'une facture, sommées par compte et arrondies au centime
	private function getFecRounded(int $invoiceId): array {

		$eInvoice = \selling\InvoiceLib::getById($invoiceId);
		\selling\InvoiceLib::associateDocument($eInvoice);

		$fec = array_map(fn($value) => round($value, 2), $this->aggregateFec($this->generateInvoice($this->getInvoiceForFec($invoiceId))));
		ksort($fec);

		return $fec;

	}

	/**
	 * Les écritures d'une facture d'acompte de 10 €, celles que le moteur passe pour tout acompte (`FecLib`) : l'avance
	 * reçue au crédit de 4191, contre le client en comptabilité d'engagement, et sa TVA, exigible à l'encaissement,
	 * au débit de 44587 et au crédit de 44588 en engagement, de 44571 au livre des recettes. Le test constate ces
	 * écritures, il ne les fonde pas.
	 */
	private function assertDepositFec(string $accountingMode, \selling\Invoice $eInvoice, string $label): void {

		\selling\InvoiceLib::associateDocument($eInvoice);

		$fec = $this->aggregateFec($this->generateInvoice($this->getInvoiceForFec($eInvoice['id'])));

		$vat = round($eInvoice['vat'] ?? 0.0, 2);
		$cashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

		$expected = ['41910000' => -10.0];

		if($cashReceipts === FALSE) {
			$expected['41100000'] = 10.0;
		}

		if($vat > 0.0) {
			$expected['44587000'] = $vat;
			$expected[$cashReceipts ? '44571000' : '44588000'] = -$vat;
		}

		ksort($expected);
		ksort($fec);

		$this->assertEquals($expected, array_map(fn($value) => round($value, 2), $fec), $label.', facture d\'acompte : écritures');

	}

	/**
	 * Une échéance réglée au panneau de règlement de la vente, par le mode du décor. Les acomptes qu'elle crée sont
	 * générés sans leur PDF (`\pass\PassFixtureTest::runDepositsWithoutPdf()`), sauf `$pdf`, qui laisse le produit les
	 * générer lui-même.
	 */
	private function pay(\selling\Sale $eSale, float $amount, ?string $paidAt = NULL, bool $pdf = FALSE): void {

		$pay = fn() => \payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'structure' => $this->getStructureFull(),
				'method' => $this->getMethodCheck(),
				'amountIncludingVat' => $amount,
				'status' => \payment\Payment::PAID,
				'paidAt' => $paidAt ?? \Clock::date(),
			])
		]));

		if($pdf) {
			$pay();
		} else {
			\pass\PassFixtureTest::runDepositsWithoutPdf($this->getStructureFull(), $pay);
		}

	}

	/** Une livraison livrée crée une vente au prorata, qui n'est ni facturée ni lue par la préaccomptabilité. */
	public function testDeliverySaleOutOfAccounting(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$ePass = $this->subscribe($this->createOffer());

			$eDelivery = \pass\Delivery::model()
				->select(\pass\Delivery::getSelection() + ['pass' => \pass\Pass::getSelection()])
				->wherePass($ePass)
				->wherePosition(1)
				->get();

			$date = $eDelivery['date'];
			$before = SaleLib::countDeliveredByMonth($this->getStructureAccounting(), $date, $date)->sum('count');

			\pass\DeliveryLib::done($eDelivery);

			$eDelivery = \pass\DeliveryLib::getById($eDelivery['id']);
			$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);

			$this->assertEquals(\selling\Sale::PASS, $eSale['profile'], $label.' : la vente de livraison est une vente d\'abonnement');
			$this->assertTrue($eSale['invoice']->empty(), $label.' : la vente de livraison n\'est pas facturée');
			$this->assertEquals($before, SaleLib::countDeliveredByMonth($this->getStructureAccounting(), $date, $date)->sum('count'), $label.' : la préaccomptabilité ne compte pas la vente de livraison');

		});

	}

	private function assertInvoiceConsistent(string $accountingMode, \selling\Invoice $eInvoice, string $label, float $amount = 30.0): void {

		\selling\InvoiceLib::associateDocument($eInvoice);

		$eInvoice = $this->getInvoiceForFec($eInvoice['id']);

		$fec = $this->generateInvoice($eInvoice);

		// Le livre des recettes n'a pas de contrepartie client : la recette et sa TVA suivent l'encaissement
		if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

			$totals = $this->totals($fec);

			$this->assertEquals(0.0, $totals['debit'], $label.' : aucune contrepartie client au débit');
			$this->assertEquals($amount, $totals['credit'], $label.' : produits et TVA valent le montant de la facture');
			$this->assertEquals(round($eInvoice['vat'] ?? 0.0, 2), $this->vatTotal($fec), $label.' : la TVA de la facture');

		} else {
			$this->assertSelfConsistent($fec, $eInvoice['priceIncludingVat'], $eInvoice['vat'] ?? 0.0, $label);
		}

	}

	// Le règlement noté depuis la vente, par le mode du décor
	private function payAfter(\pass\Pass $ePass, string $paidAt): \selling\Sale {

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($eSale['invoice']->empty(), 'sans règlement, la souscription attend sa facture');

		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $this->getMethodCheck());
		\payment\PaymentTransactionLib::updatePaid($eSale, [], $paidAt);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertTrue($eSale['invoice']->notEmpty(), 'réglée, la souscription est facturée');

		return $eSale;

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Une offre à rythme de six livraisons à 30 €, d'un produit à 5,5 % et d'un produit à 20 %. */
	private function createOffer(): \pass\Offer {

		$eStructure = $this->getStructureFull();

		$eProductReduced = $this->createProduct('Courgette du décor');
		$eProductNormal = $this->createProduct('Fleurs du décor');

		// Sans build() : le décor veut un second taux, que le formulaire du produit poserait par la même colonne
		\product\Product::model()->update($eProductNormal, ['vat' => array_search(20.0, \product\ProductSetting::getVatRates($eStructure), TRUE)]);

		$numbers = [
			$eProductReduced['id'] => 2,
			$eProductNormal['id'] => 1,
		];

		$eOffer = new \pass\Offer([
			'structure' => $eStructure,
		]);

		$fw = new \FailWatch();

		$eOffer->build(\pass\OfferLib::getPropertiesCreate(), [
			'name' => 'Panier du décor FEC',
			'type' => \pass\Offer::DATES,
			'deliveries' => 6,
			'frequency' => \pass\Offer::W1,
			'weekday' => 2,
			'dates' => NULL,
			'price' => 30.0,
			'paymentMode' => \pass\Offer::SUBSCRIPTION,
		], new \PropertyList('create'));

		$eOffer['cOfferProduct'] = \pass\OfferLib::buildProducts($eOffer, array_keys($numbers), $numbers);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Offre refusée : '.json_encode($fw->get())));

		\pass\OfferLib::create($eOffer);

		$eOffer = \pass\OfferLib::getById($eOffer['id']);
		$eOffer['cOfferProduct'] = \pass\OfferProduct::model()
			->select(\pass\OfferProduct::getSelection())
			->whereOffer($eOffer)
			->getCollection(index: 'id');

		return $eOffer;

	}

	/**
	 * La souscription d'un client particulier, réglée à l'ajout par le mode du décor, ou à régler. Comme pour `pay()`,
	 * l'acompte qu'elle crée est généré sans son PDF, sauf `$pdf`.
	 */
	private function subscribe(\pass\Offer $eOffer, bool $paid = TRUE, int $payments = 1, bool $pdf = FALSE): \pass\Pass {

		$ePass = new \pass\Pass([
			'structure' => $this->getStructureFull(),
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(\pass\PassLib::getPropertiesCreate(), [
			'customer' => $this->createCustomerWithThirdParty()['id'],
			'startAt' => \pass\OfferLib::getStarts($eOffer)[0],
			'price' => $eOffer['price'],
		], new \PropertyList('create'));

		\pass\PassLib::buildPayment($ePass, ($paid ? [
			'method' => $this->getMethodCheck()['id'],
			'paidAt' => \Clock::date(),
		] : []) + ['payments' => $payments]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription refusée : '.json_encode($fw->get())));

		if($pdf) {
			\pass\PassLib::subscribe($ePass);
		} else {
			\pass\PassFixtureTest::runDepositsWithoutPdf($this->getStructureFull(), fn() => \pass\PassLib::subscribe($ePass));
		}

		return \pass\PassLib::getById($ePass['id']);

	}

}
?>
