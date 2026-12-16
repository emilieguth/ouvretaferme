<?php
namespace pass;

/**
 * La souscription et les ventes des livraisons.
 *
 * - souscription : une vente livrée du jour liée à l'abonnement, une ligne par taux sur le produit de l'offre, une
 *   facture validée, N livraisons datées par le rythme ;
 * - chaque livraison a sa vente `PASS`, une ligne par produit du contenu, et le TTC des N ventes refait celui de la
 *   souscription, la dernière au rang prenant le reste ;
 * - « Marquer livrée », « Remettre à livrer » et « Décaler » ne passent que par `DeliveryLib` ;
 * - « Créer les ventes » est rejouable sans doublon ;
 * - un nombre de livraisons n'a pas de dates : « Marquer livrée » date la livraison du jour, l'annulation la remet sans date.
 *
 * Lancement : dev/test package=pass file=Subscribe
 */
class SubscribeTest extends PassFixtureTest {

	// Le prix d'une offre est TTC, celui des particuliers : une vente à un client professionnel le lirait HT
	public function testProCustomerRefused(): void {

		$eOffer = $this->createOffer();

		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(['customer'], ['customer' => $this->getCustomerPro()['id']], new \PropertyList('create'));

		$this->assertTrue($fw->has('Pass::customer.private'));

	}

	public function testSubscriptionSale(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$this->assertEquals(Pass::ACTIVE, $ePass['status']);
		$this->assertEquals(6, $ePass['deliveries']);

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertEquals(\selling\Sale::SALE, $eSale['profile']);
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus']);
		$this->assertTrue($eSale['pass']->is($ePass));
		$this->assertEquals(30.0, $eSale['priceIncludingVat']);

		// Sans règlement, la facture attend qu'il soit noté
		$this->assertTrue($eSale['invoice']->empty());

		// 2,70 € à 5,5 % et 8,00 € à 20 % : deux lignes, au prorata de la valeur du contenu
		$cItem = $this->getItems($eSale);
		$this->assertEquals(2, $cItem->count());
		$this->assertEquals([7.57, 22.43], $cItem->getColumn('price'));

		$cDelivery = $this->getDeliveries($ePass);
		$this->assertEquals(6, $cDelivery->count());

		$dates = $cDelivery->getColumn('date');
		$this->assertEquals(OfferLib::getRhythmDates($eOffer, \Clock::date(), 6), $dates);
		$this->assertEquals(2, (int)date('N', strtotime($dates[0])));

	}

	/**
	 * Facture au paiement : un règlement noté à l'ajout facture la souscription à sa date, un règlement noté après coup
	 * la facture quand la vente passe à payée, et un règlement daté avant la dernière facture de la structure est refusé.
	 */
	public function testInvoiceOnPayment(): void {

		$eOffer = $this->createOffer();

		// Réglée à l'ajout
		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($eSale['invoice']->notEmpty());
		$this->assertEquals(\Clock::date(), \selling\InvoiceLib::getById($eSale['invoice']['id'])['date']);

		// Réglée après coup
		$ePass = $this->subscribe($eOffer, eCustomer: $this->getCustomerOther());
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($eSale['invoice']->empty());

		// Non réglée, elle échappe à la facturation de la vente, de la liste de factures et du mois
		$this->assertFalse($eSale->acceptGenerateInvoice(), 'la souscription non réglée ne se facture pas depuis sa vente');
		$this->assertTrue(\selling\SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']])->empty(), 'la souscription non réglée ne se facture pas par une facture');

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $cMethod->first());
		\payment\PaymentTransactionLib::updatePaid($eSale, [], \Clock::date());

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus']);
		$this->assertTrue($eSale['invoice']->notEmpty());

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection());
		$this->assertTrue($eInvoice->isPassSubscription());
		$this->assertEquals(\Clock::date(), $eInvoice['date']);

		// Un règlement daté avant la dernière facture de la structure
		$ePassRefused = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		PassLib::buildPayment($ePassRefused, $this->getPaid(date('Y-m-d', strtotime(\Clock::date().' - 1 day'))));

		$this->assertTrue($fw->has('Pass::paidAt.invoice'));

	}

	/**
	 * Une souscription ne se facture que par `PassLib` : ni la facturation du mois, ni une facture qui la reprendrait
	 * une fois facturée. Elle est réglée pour son montant entier, et une vente déjà reprise en comptabilité ne reçoit pas de facture
	 * au règlement.
	 */
	public function testInvoiceGuards(): void {

		$eOffer = $this->createOffer();

		$ePass = $this->subscribe($eOffer);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$month = substr($eSale['deliveredAt'], 0, 7);

		$monthly = fn() => \selling\SaleLib::getForMonthlyInvoice($this->eStructure, $month, NULL)->getColumn('list');
		$this->assertFalse(in_array((string)$eSale['id'], explode(',', implode(',', $monthly())), TRUE), 'la souscription non réglée échappe à la facturation du mois');

		// Un règlement partiel se refuse
		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		$fw = new \FailWatch();

		\payment\PaymentTransactionLib::prepare($eSale, [
			'id' => $eSale['id'],
			'payment' => ['', ''],
			'method' => [$cMethod->first()['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [10.0],
			'paidAt' => [\Clock::date()],
		]);

		$this->assertTrue($fw->has('Payment::passPartial'), 'un règlement partiel de la souscription est refusé');

		$fw = new \FailWatch();

		$cPayment = \payment\PaymentTransactionLib::prepare($eSale, [
			'id' => $eSale['id'],
			'payment' => ['', ''],
			'method' => [$cMethod->first()['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [$eSale['priceIncludingVat']],
			'paidAt' => [\Clock::date()],
		]);

		$this->assertFalse($fw->has('Payment::passPartial'), 'le règlement entier est accepté');
		$this->assertEquals(1, $cPayment->count());

		// Réglée et facturée, elle ne se refacture pas
		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $cMethod->first());
		\payment\PaymentTransactionLib::updatePaid($eSale, [], \Clock::date());

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertTrue($eSale['invoice']->notEmpty());
		$this->assertTrue(\selling\SaleLib::getAcceptedForInvoice($eSale['customer'], [$eSale['id']])->empty(), 'la souscription facturée ne se reprend pas dans une facture');
		$this->assertFalse(in_array((string)$eSale['id'], explode(',', implode(',', $monthly())), TRUE), 'ni dans la facturation du mois');

		// Reprise en comptabilité avant son règlement, elle ne reçoit pas de facture au règlement
		$ePass = $this->subscribe($eOffer, eCustomer: $this->getCustomerOther());
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		\selling\Sale::model()
			->whereId($eSale)
			->update(['accountingHash' => 'test-pass']);

		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $cMethod->first());
		\payment\PaymentTransactionLib::updatePaid($eSale, [], \Clock::date());

		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(\selling\Sale::PAID, $eSale['paymentStatus']);
		$this->assertTrue($eSale['invoice']->empty(), 'une vente déjà reprise en comptabilité ne reçoit pas de facture au règlement');

		// Un règlement verrouillé, que le formulaire ne reposte pas, compte dans le montant réglé
		$ePass = $this->subscribe($this->createOffer());
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		// Décor : sans PaymentLib, un règlement verrouillé posé tel qu'une clôture de caisse le laisse
		$ePaymentClosed = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $this->eStructure,
			'method' => $cMethod->first(),
			'methodName' => $cMethod->first()['name'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => 10.0,
			'paidAt' => \Clock::date(),
			'closed' => TRUE,
		]);

		\payment\Payment::model()->insert($ePaymentClosed);

		$prepareWith = function(float $amount) use($eSale, $cMethod): \FailWatch {

			$fw = new \FailWatch();

			\payment\PaymentTransactionLib::prepare($eSale, [
				'id' => $eSale['id'],
				'payment' => ['', ''],
				'method' => [$cMethod->first()['id']],
				'status' => [\payment\Payment::PAID],
				'amountIncludingVat' => [$amount],
				'paidAt' => [\Clock::date()],
			]);

			return $fw;

		};

		$this->assertTrue($prepareWith(5.0)->has('Payment::passPartial'), 'un complément qui laisse un reste est refusé');
		$this->assertFalse($prepareWith(round($eSale['priceIncludingVat'] - 10.0, 2))->has('Payment::passPartial'), 'le complément du règlement verrouillé jusqu\'au montant entier est accepté');

	}

	public function testDeliverySalesSumToSubscription(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$total = 0.0;

		foreach($this->getDeliveries($ePass) as $eDelivery) {

			$eSale = DeliveryLib::buildSale($eDelivery, \selling\Sale::CONFIRMED, $eDelivery['date']);
			\selling\SaleLib::create($eSale);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			$this->assertEquals(\selling\Sale::PASS, $eSale['profile']);
			$this->assertEquals(2, $this->getItems($eSale)->count());

			$total += $eSale['priceIncludingVat'];

		}

		$this->assertEquals(30.0, round($total, 2));

	}

	public function testDoneUndoMove(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$eDelivery = $this->getDeliveries($ePass)->first();
		$eDelivery['pass']['offer'] = $eOffer;

		$this->assertTrue(DeliveryLib::done($eDelivery));

		$eDelivery = DeliveryLib::getById($eDelivery['id']);
		$this->assertEquals(Delivery::DONE, $eDelivery['status']);

		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);
		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus']);

		// La vente ne quitte pas Livré par ses propres routes
		$this->assertFalse($eSale->acceptStatusConfirmed());
		$this->assertFalse($eSale->acceptStatusCanceled());
		$this->assertFalse($eSale->acceptStatusDraft());
		$this->assertFalse($eSale->acceptDelete());

		// Deux « Livré » de suite : le second est refusé sous le verrou
		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertFalse(DeliveryLib::done($eDelivery));

		$this->assertTrue(DeliveryLib::undo($eDelivery));

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertEquals(\selling\Sale::CONFIRMED, $eSale['preparationStatus']);
		$this->assertFalse($eSale->acceptStatusDelivered());

		$eDelivery = $this->getDeliveries($ePass)->first();
		$moves = DeliveryLib::getMoveDates($eDelivery);
		$this->assertTrue($moves !== []);

		// Jamais avant la première livraison de l'abonné
		$this->assertEquals([], array_filter($moves, fn(string $date) => $date < $ePass['startAt']));

		$eDelivery['date'] = end($moves);
		$this->assertTrue(DeliveryLib::move($eDelivery));

		$eDelivery = DeliveryLib::getById($eDelivery['id']);
		$this->assertEquals(end($moves), $eDelivery['date']);
		$this->assertTrue($eDelivery['date'] !== $eDelivery['dateInitial']);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$this->assertEquals(end($moves), $eSale['deliveredAt']);

	}

	public function testCreateSalesIdempotent(): void {

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer);

		$date = $this->getDeliveries($ePass)->first()['date'];

		$this->assertEquals(1, DeliveryLib::createSales($this->eStructure, $date));
		$this->assertEquals(0, DeliveryLib::createSales($this->eStructure, $date));

	}

	/**
	 * Une part de produit petite devant le nombre de livraisons : 1 € sur 40 livraisons, qu'un arrondi au plus près
	 * coupait en 0,03 € par livraison et −0,17 € sur la dernière. Aucune ligne n'est négative, et les 40 ventes valent
	 * la souscription.
	 */
	public function testSmallShareOnManyDeliveries(): void {

		$eOffer = $this->createOffer([
			'type' => Offer::COUNT,
			'deliveries' => 40,
			'price' => 3.97,
		]);

		$ePass = $this->subscribe($eOffer, ['startAt' => NULL]);

		$this->assertEquals([1.0, 2.97], PassLib::getTotals($ePass, PassLib::getProducts($ePass)));

		$total = 0.0;
		$lines = 0;

		foreach($this->getDeliveries($ePass) as $eDelivery) {

			$eSale = DeliveryLib::buildSale($eDelivery, \selling\Sale::CONFIRMED, \Clock::date());
			\selling\SaleLib::create($eSale);

			foreach($this->getItems($eSale) as $eItem) {
				$this->assertTrue($eItem['price'] >= 0.0, 'livraison '.$eDelivery['position'].' : '.$eItem['price']);
				$lines++;
			}

			$total += \selling\SaleLib::getById($eSale['id'])['priceIncludingVat'];

		}

		$this->assertEquals(80, $lines);
		$this->assertEquals(3.97, round($total, 2));

	}

	/**
	 * Le prix d'une livraison est arrondi une seule fois, depuis celui de l'abonnement (`DeliveryLib::getShares()`) :
	 * 60 € en 6 livraisons de trois produits font 10 € chacune, et non 9,98 € puis 10,10 € comme quand chaque produit
	 * était arrondi avant d'être divisé. Les six ventes refont la souscription produit par produit, donc l'avoir de
	 * toutes les livraisons rend la facture taux par taux. Une division inexacte laisse son reste à la dernière.
	 */
	public function testDeliveryPriceRoundedOnce(): void {

		$eProductBunch = $this->createProduct('Botte du décor', [
			'privatePrice' => 1.0,
			'vat' => $this->getVat(5.5),
		]);

		$numbers = [
			$this->getProduct()['id'] => 1,
			$this->getProductContent()['id'] => 2,
			$eProductBunch['id'] => 3,
		];

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6, 'price' => 60.0], $numbers), ['startAt' => NULL]);

		$totals = PassLib::getTotals($ePass, PassLib::getProducts($ePass));
		$this->assertEquals(3, count($totals), 'trois produits');

		$amounts = [];
		$byProduct = array_fill(0, 3, 0.0);

		foreach($this->getDeliveries($ePass) as $eDelivery) {

			$amounts[] = DeliveryLib::getAmount($eDelivery);

			foreach(DeliveryLib::getShares($eDelivery, $totals) as $position => $share) {
				$this->assertTrue($share >= 0.0, 'livraison '.$eDelivery['position'].', produit '.$position.' : '.$share);
				$byProduct[$position] = round($byProduct[$position] + $share, 2);
			}

		}

		$this->assertEquals(array_fill(0, 6, 10.0), $amounts, '10 € chaque livraison');
		$this->assertEquals($totals, $byProduct, 'les six livraisons refont chaque produit de la souscription');

		$ePassOdd = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 7, 'price' => 100.0], $numbers), ['startAt' => NULL]);

		$amounts = [];

		foreach($this->getDeliveries($ePassOdd) as $eDelivery) {
			$amounts[] = DeliveryLib::getAmount($eDelivery);
		}

		$this->assertEquals([14.28, 14.28, 14.28, 14.28, 14.28, 14.28, 14.32], $amounts, '100 € en 7 : le reste à la dernière');

		// Beaucoup de livraisons et de produits : l'écart d'un produit à son prorata ne s'accumule pas
		foreach([
			[3.97, 40, [1.0, 2.97]],
			[123.45, 40, [10.01, 20.02, 30.03, 40.04, 23.35]],
			[87.0, 13, [0.5, 0.5, 0.5, 85.5]],
			[50.0, 52, [12.34, 0.66, 37.0]],
			// Tiré au hasard : le dernier produit prenait le reste, -0,01 € aux livraisons 18 et 36, -0,02 € à la 41e
			[209.75, 41, [4.59, 49.59, 7.48, 54.58, 93.2, 0.31]],
		] as [$price, $deliveries, $totalsCase]) {

			$sums = array_fill(0, count($totalsCase), 0.0);
			$prices = [];

			for($position = 1; $position <= $deliveries; $position++) {

				$shares = DeliveryLib::getShares(new Delivery(['position' => $position, 'pass' => new Pass(['price' => $price, 'deliveries' => $deliveries])]), $totalsCase);
				$amount = round(array_sum($shares), 2);

				foreach($shares as $index => $share) {
					$this->assertTrue($share >= 0.0, $price.' € en '.$deliveries.', livraison '.$position.', produit '.$index.' : '.$share);
					$this->assertTrue(abs($share - $totalsCase[$index] * $amount / $price) < 0.01 * count($totalsCase), $price.' € en '.$deliveries.', livraison '.$position.', produit '.$index.' au plus près de son prorata : '.$share);
					$sums[$index] = round($sums[$index] + $share, 2);
				}

				$prices[] = $amount;

			}

			$this->assertEquals($totalsCase, $sums, $price.' € en '.$deliveries.' : chaque produit refait son total');
			$this->assertEquals(array_fill(0, $deliveries - 1, floor(round($price * 100 / $deliveries, 6)) / 100), array_slice($prices, 0, -1), $price.' € en '.$deliveries.' : le même prix jusqu\'à la dernière');

		}

	}

	/**
	 * Entre produits d'une livraison, les centimes vont aux plus forts restes. 1,85 € en 7 livraisons de trois produits
	 * à trois taux, 0,83 €, 0,97 € et 0,05 € : quand le dernier produit prenait le reste, la 7e livraison lui donnait
	 * -0,01 € (0,14 €, 0,16 €, -0,01 €). Aucune ligne n'est négative, chaque vente fait le prix de sa livraison, et les
	 * sept ventes refont la souscription taux par taux.
	 */
	public function testDeliverySharesLargestRemainder(): void {

		$numbers = [
			$this->createProduct('Botte à 5,5 %', ['privatePrice' => 8.3, 'vat' => $this->getVat(5.5)])['id'] => 1,
			$this->createProduct('Pot à 20 %', ['privatePrice' => 9.7, 'vat' => $this->getVat(20.0)])['id'] => 1,
			$this->createProduct('Sachet à 10 %', ['privatePrice' => 0.5, 'vat' => $this->getVat(10.0)])['id'] => 1,
		];

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 7, 'price' => 1.85], $numbers), ['startAt' => NULL]);

		$this->assertEquals([0.83, 0.97, 0.05], PassLib::getTotals($ePass, PassLib::getProducts($ePass)));

		$byRate = [];
		$amounts = [];

		foreach($this->getDeliveries($ePass) as $eDelivery) {

			$amounts[] = DeliveryLib::getAmount($eDelivery);

			$eSale = DeliveryLib::buildSale($eDelivery, \selling\Sale::CONFIRMED, \Clock::date());
			\selling\SaleLib::create($eSale);

			foreach($this->getItems($eSale) as $eItem) {
				$this->assertTrue($eItem['price'] >= 0.0, 'livraison '.$eDelivery['position'].', '.$eItem['name'].' : '.$eItem['price']);
				$rate = (string)$eItem['vatRate'];
				$byRate[$rate] = round(($byRate[$rate] ?? 0.0) + $eItem['price'], 2);
			}

			$this->assertEquals($amounts[array_key_last($amounts)], round(\selling\SaleLib::getById($eSale['id'])['priceIncludingVat'], 2), 'la vente de la livraison '.$eDelivery['position'].' fait son prix');

		}

		$this->assertEquals([0.26, 0.26, 0.26, 0.26, 0.26, 0.26, 0.29], $amounts, 'le prix de chaque livraison ne change pas');
		$this->assertEquals(['5.5' => 0.83, '20' => 0.97, '10' => 0.05], $byRate, 'les sept ventes refont la souscription taux par taux');

		$eDeliveryLast = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 7)->first();
		$this->assertEquals([0.13, 0.15, 0.01], DeliveryLib::getShares($eDeliveryLast, PassLib::getTotals($ePass, PassLib::getProducts($ePass))), 'la 7e livraison, au plus fort reste');

	}

	// Le prix posté n'est libre que sur une offre à liste de dates : une offre à rythme et un nombre de livraisons gardent celui de l'offre
	public function testPriceFixed(): void {

		foreach([
			'rythme' => $this->createOffer(),
			'nombre' => $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 3]),
		] as $label => $eOffer) {

			$ePass = new Pass([
				'structure' => $this->eStructure,
				'offer' => $eOffer,
			]);

			$fw = new \FailWatch();

			$ePass->build(PassLib::getPropertiesCreate(), [
				'customer' => $this->getCustomer()['id'],
				'startAt' => OfferLib::getStarts($eOffer)[0] ?? NULL,
				'price' => 12.0,
			], new \PropertyList('create'));

			$this->assertTrue($fw->has('Pass::price.fixed'), $label);

		}

		$eOffer = $this->createOffer([
			'deliveries' => 2,
			'frequency' => '',
			'dates' => [
				date('Y-m-d', strtotime(\Clock::date().' + 7 days')),
				date('Y-m-d', strtotime(\Clock::date().' + 14 days')),
			],
			'price' => 30.0,
		]);

		$ePass = $this->subscribe($eOffer, ['price' => 25.0]);
		$this->assertEquals(25.0, $ePass['price']);

		// Le prix d'une offre à liste de dates se change, sans tomber à 0 €
		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(PassLib::getPropertiesCreate(), [
			'customer' => $this->getCustomerOther()['id'],
			'startAt' => OfferLib::getStarts($eOffer)[0] ?? NULL,
			'price' => 0.0,
		], new \PropertyList('create'));

		$this->assertTrue($fw->has('Pass::price.empty'), 'une souscription à 0 € est refusée');

	}

	public function testCount(): void {

		$eOffer = $this->createOffer([
			'type' => Offer::COUNT,
			'frequency' => Offer::W1,
			'weekday' => 2,
			'deliveries' => 3,
		]);

		$this->assertEquals(NULL, $eOffer['frequency']);
		$this->assertEquals(NULL, $eOffer['weekday']);

		$ePass = $this->subscribe($eOffer, ['startAt' => NULL]);

		$cDelivery = $this->getDeliveries($ePass);
		$this->assertEquals(3, $cDelivery->count());
		$this->assertEquals(0, $cDelivery->find(fn($e) => $e['date'] !== NULL)->count());

		$eDelivery = $this->getNextPlanned($ePass);
		$this->assertTrue(DeliveryLib::done($eDelivery));

		$eDelivery = DeliveryLib::getById($eDelivery['id']);
		$this->assertEquals(\Clock::date(), $eDelivery['date']);

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::undo($eDelivery));
		$this->assertEquals(NULL, DeliveryLib::getById($eDelivery['id'])['date']);
		$this->assertEquals([], DeliveryLib::getMoveDates($this->getDeliveries($ePass)->first()));

	}

	// Tout livré, la fiche d'un nombre de livraisons n'a plus de prochaine livraison : elle reste vide, sans l'abonnement
	public function testCountAllDone(): void {

		$eOffer = $this->createOffer([
			'type' => Offer::COUNT,
			'deliveries' => 2,
		]);

		$ePass = $this->subscribe($eOffer, ['startAt' => NULL]);

		$eDelivery = $this->getNextPlanned($ePass);
		$this->assertEquals($ePass['id'], $eDelivery['pass']['id'], 'la livraison porte son abonnement');
		$this->assertTrue(DeliveryLib::done($eDelivery));
		$this->assertTrue(DeliveryLib::done($this->getNextPlanned($ePass)));

		$this->assertTrue($this->getNextPlanned($ePass)->empty(), 'tout est livré');

	}

	public function testList(): void {

		$dates = [
			date('Y-m-d', strtotime(\Clock::date().' - 7 days')),
			date('Y-m-d', strtotime(\Clock::date().' + 7 days')),
			date('Y-m-d', strtotime(\Clock::date().' + 14 days')),
			date('Y-m-d', strtotime(\Clock::date().' + 21 days')),
		];

		$fw = new \FailWatch();

		$eOffer = new Offer(['structure' => $this->eStructure]);
		$eOffer->build(OfferLib::getPropertiesCreate(), [
			'name' => 'Année',
			'type' => Offer::DATES,
			'deliveries' => 4,
			'frequency' => '',
			'dates' => $dates,
			'price' => 40.0,
			'paymentMode' => Offer::SUBSCRIPTION,
		], new \PropertyList('create'));

		// Une date passée est refusée
		$this->assertTrue($fw->has('Offer::dates.future'));

		$eOffer = $this->createOffer([
			'deliveries' => 3,
			'frequency' => '',
			'dates' => array_slice($dates, 1),
			'price' => 30.0,
		]);

		$this->assertTrue($eOffer->isList());
		$this->assertEquals(array_slice($dates, 1), $eOffer['dates']);

		// Commencer à la deuxième date : deux livraisons, 20 € au prorata
		$this->assertEquals(20.0, OfferLib::getProratedPrice($eOffer, 2));

		$ePass = $this->subscribe($eOffer, ['startAt' => $dates[2], 'price' => 20.0]);
		$this->assertEquals(2, $ePass['deliveries']);
		$this->assertEquals(20.0, $ePass['price']);

	}

	public function testRhythmMonthly(): void {

		$eOffer = new Offer(['frequency' => Offer::M1, 'weekday' => 2]);

		// Le 5e mardi n'existe pas en février : le dernier
		$this->assertEquals(['2026-12-29', '2027-01-26', '2027-02-23', '2027-03-30'], OfferLib::getRhythmDates($eOffer, '2026-12-29', 4));
		$this->assertEquals(['2026-12-15', '2027-01-19', '2027-02-16', '2027-03-16'], OfferLib::getRhythmDates($eOffer, '2026-12-15', 4));

	}

	/**
	 * « Décaler » propose le rythme de l'abonné, compté depuis sa première livraison : partie d'aujourd'hui, une
	 * quinzaine ne proposerait que les semaines hors de sa suite.
	 */
	public function testMoveFortnightFollowsStart(): void {

		$this->setClock('2026-12-01 10:00:00');

		$eOffer = $this->createOffer(['frequency' => Offer::W2, 'weekday' => 6, 'deliveries' => 4]);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-05']);

		$this->setClock('2026-12-08 10:00:00');

		$this->assertEquals(['2027-01-30', '2027-02-13', '2027-02-27', '2027-03-13'], DeliveryLib::getMoveDates($this->getDeliveries($ePass)->offsetGet(1)));

	}

	/**
	 * Souscrite en milieu de liste, la suite de l'abonné commence à sa première livraison : ni le décalage ni les dates
	 * des livraisons ne reprennent une date de la liste qui la précède, même à venir.
	 */
	public function testMoveListNeverBeforeStart(): void {

		$dates = [];

		for($week = 1; $week <= 4; $week++) {
			$dates[] = date('Y-m-d', strtotime(\Clock::date().' + '.(7 * $week).' days'));
		}

		$eOffer = $this->createOffer([
			'deliveries' => 4,
			'frequency' => '',
			'dates' => $dates,
			'price' => 40.0,
		]);

		$ePass = $this->subscribe($eOffer, ['startAt' => $dates[2], 'price' => 20.0]);

		$this->assertEquals([$dates[2], $dates[3]], $this->getDeliveries($ePass)->getColumn('date'), 'les deux dernières dates de la liste');

		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->assertEquals([$dates[3]], DeliveryLib::getMoveDates($eDelivery), 'aucune date d\'avant la première livraison');

	}

	/**
	 * Une livraison à faire du jour est due sans être en retard, la veille elle est les deux, le lendemain aucun ; une
	 * livraison faite n'est ni l'un ni l'autre. La fiche, la liste des abonnés et la liste de préparation lisent ces deux états.
	 */
	public function testDueAndLate(): void {

		$this->setClock('2026-12-01 10:00:00');

		$ePass = $this->subscribe($this->createOffer());
		$eDelivery = $this->getDeliveries($ePass)->first();
		$date = $eDelivery['date'];

		$this->setClock(date('Y-m-d', strtotime($date.' - 1 day')).' 10:00:00');
		$this->assertFalse($eDelivery->isDue(), 'la veille, pas encore à faire');
		$this->assertFalse($eDelivery->isLate());

		$this->setClock($date.' 10:00:00');
		$this->assertTrue($eDelivery->isDue(), 'le jour même, à faire');
		$this->assertFalse($eDelivery->isLate(), 'sans être en retard');

		$this->setClock(date('Y-m-d', strtotime($date.' + 1 day')).' 10:00:00');
		$this->assertTrue($eDelivery->isDue(), 'le lendemain, toujours à faire');
		$this->assertTrue($eDelivery->isLate(), 'et en retard');

		$ePass['next'] = $date;
		$this->assertTrue($ePass->isNextLate(), 'la liste des abonnés le montre en retard');

		$eDelivery['status'] = Delivery::DONE;
		$this->assertFalse($eDelivery->isDue(), 'faite, plus rien à faire');
		$this->assertFalse($eDelivery->isLate());

	}

	public function testMoveMonthFollowsStart(): void {

		// Un mois souscrit le troisième mardi part de ce rang
		$this->setClock('2026-12-15 08:00:00');

		$eOffer = $this->createOffer(['frequency' => Offer::M1, 'weekday' => 2, 'deliveries' => 3]);
		$ePass = $this->subscribe($eOffer, ['startAt' => '2026-12-15']);

		$this->setClock('2026-12-16 10:00:00');

		// Le troisième mardi de chaque mois, celui du 15 décembre, et non le quatrième, celui du lendemain
		$this->assertEquals(['2027-03-16', '2027-04-20', '2027-05-18', '2027-06-15'], DeliveryLib::getMoveDates($this->getDeliveries($ePass)->offsetGet(1)));

	}

	// La prochaine livraison d'un nombre de livraisons, lue comme la fiche de l'abonnement la lit (`PassLib::fillDeliveries()`)
	private function getNextPlanned(Pass $ePass): Delivery {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillDeliveries($ePass, PaymentLib::getCreditNotes($ePass['sale']));

		return $ePass['eDeliveryNext'];

	}

}
?>
