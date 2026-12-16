<?php
namespace pass;

/**
 * Le décor des remboursements d'un trop-perçu sur une facture envoyée à la plateforme agréée (`RefundCashedTest`,
 * `RefundCashedRollBackTest`).
 *
 * Aucune plateforme n'est appelée : le décor déclare la sienne, qui retient ce qu'on lui envoie
 * (`\invoicing\PlatformLib::getPlatform()`, remise à NULL en tearDown() pour que la suivante relise l'installation).
 * La facture électronique est posée sur la base de la structure, comme la plateforme l'y écrit au premier envoi.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class RefundCashedFixtureTest extends PassFixtureTest {

	protected array $sent = [];

	// Le nombre d'encaissements enregistrés au-delà duquel la connexion expire, NULL pour une connexion qui tient
	protected ?int $expireAfter = NULL;

	// Ce que la base portait de remboursements sur les factures électroniques au premier envoi
	protected ?int $refundsAtFirstSend = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->sent = [];
		$this->expireAfter = NULL;
		$this->refundsAtFirstSend = NULL;

		$operations = array_fill_keys(\invoicing\PlatformLib::OPERATIONS, fn() => NULL);
		$operations['getValidPartner'] = fn(): ?int => ($this->expireAfter === NULL or $this->countCashed() < $this->expireAfter) ? 1 : NULL;
		$operations['isConnectedPartner'] = fn(int $partner): bool => TRUE;
		$operations['sendEvent'] = function(int $partnerId, string $status, array $options): array {
			$this->refundsAtFirstSend ??= \payment\Payment::model()->whereSource(\payment\Payment::INVOICING)->whereAmountIncludingVat('<', 0)->count();
			$this->sent[] = ['partnerId' => $partnerId, 'status' => $status, 'options' => $options];
			return ['id' => 990000000 + count($this->sent)];
		};

		new \ReflectionProperty(\invoicing\PlatformLib::class, 'platform')->setValue(NULL, $operations);

	}

	public function tearDown(): void {

		new \ReflectionProperty(\invoicing\PlatformLib::class, 'platform')->setValue(NULL, NULL);

		parent::tearDown();

	}

	/**
	 * Réglé en une fois, deux livraisons faites, résilié : l'avoir des quatre livraisons annulées est facturé, et le
	 * trop-perçu y est remboursé (`CancelTest::testDeliveredThenOverpaid()`).
	 *
	 * @return array{Pass, \selling\Invoice, float}
	 */
	protected function cancel(): array {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= 2) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

		$eDeliveryEnd = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $eDeliveryEnd['id']])));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$cSaleCredit = PaymentLib::getCreditNotes($eSale);

		$this->assertEquals(1, $cSaleCredit->count(), 'un avoir');

		$overpaid = PaymentLib::getOverpaid($ePass, $eSale);

		$this->assertTrue($overpaid > 0.0, 'un trop-perçu');
		$this->assertTrue($overpaid <= $cSaleCredit->first()['refundable'], 'remboursé sur l\'avoir seul');

		return [$ePass, \selling\InvoiceLib::getById($cSaleCredit->first()['invoice']['id']), $overpaid];

	}

	/**
	 * La facture électronique de la facture, comme la plateforme l'écrit à son premier envoi.
	 */
	protected function send(\selling\Invoice $eInvoice): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(1000, 9999999);

		// Sans build() : la facture électronique naît de la réponse de la plateforme, que le décor remplace ici
		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => 1,
			'direction' => \invoicing\Invoicing::OUT,
			'processingRule' => \invoicing\InvoicingSetting::PROCESSING_RULE_B2B,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => $eInvoice['number'],
			'type' => 381,
			'date' => $eInvoice['date'],
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => $eInvoice,
			'priceExcludingVat' => $eInvoice['priceExcludingVat'],
			'priceIncludingVat' => $eInvoice['priceIncludingVat'],
			'netPriceIncludingVat' => $eInvoice['priceIncludingVat'],
			'amountDueForPayment' => $eInvoice['priceIncludingVat'],
			'hasVat' => $eInvoice['hasVat'],
			'vat' => $eInvoice['vat'],
			'vatByRate' => $this->getVatByRateExcludingVat($eInvoice),
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		// Sans build() : la plateforme pose le lien à l'envoi (`\invoicing\InvoicingLib::afterCreate()`), aucun formulaire
		\selling\Invoice::model()->update($eInvoice, ['invoicing' => $eInvoicing]);

		return \invoicing\InvoicingLib::getById($eInvoicing['id']);

	}

	/**
	 * La ventilation de la facture électronique porte la base hors taxes de chaque taux, comme le connecteur l'écrit
	 * à l'envoi (`\invoicing\UblBuilderLib::getTaxableAmount()`), quand celle d'une facture toutes taxes comprises
	 * porte le TTC.
	 */
	protected function getVatByRateExcludingVat(\selling\Invoice $eInvoice): array {

		return array_map(fn(array $vatByRate) => [
			'vatRate' => $vatByRate['vatRate'],
			'amount' => match($eInvoice['taxes']) {
				\selling\Invoice::EXCLUDING => $vatByRate['amount'],
				\selling\Invoice::INCLUDING => round($vatByRate['amount'] - $vatByRate['vat'], 2)
			},
			'vat' => $vatByRate['vat'],
		], $eInvoice['vatByRate']);

	}

	/**
	 * Le montant réparti au prorata du TTC de chaque taux de la facture, le dernier taux prenant l'arrondi.
	 *
	 * @return array<string, float>
	 */
	protected function getShares(\selling\Invoice $eInvoice, float $amount): array {

		$byVat = [];

		foreach($eInvoice['vatByRate'] as ['vatRate' => $vatRate, 'amount' => $base, 'vat' => $vat]) {
			$byVat[(string)$vatRate] = match($eInvoice['taxes']) {
				\selling\Invoice::EXCLUDING => round($base + $vat, 2),
				\selling\Invoice::INCLUDING => $base
			};
		}

		$total = array_sum($byVat);
		$last = array_key_last($byVat);

		$shares = [];

		foreach($byVat as $vatRate => $amountIncludingVat) {

			$shares[$vatRate] = ($vatRate === $last) ?
				round($amount - array_sum($shares), 2) :
				round($amount * $amountIncludingVat / $total, 2);

		}

		return $shares;

	}

	protected function getRefund(): \payment\Payment {

		return new \payment\Payment([
			'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
			'paidAt' => \Clock::date(),
		]);

	}

	/**
	 * En deux fois, la première réglée, deux livraisons faites, résilié : l'avoir des quatre livraisons annulées est
	 * envoyé à la plateforme (`$send`), et le trop-perçu n'en est qu'une part, la seconde échéance n'étant pas réglée.
	 *
	 * @return array{Pass, \selling\Invoice, float}
	 */
	protected function cancelPartial(bool $send = TRUE): array {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= 2) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

		$eDeliveryEnd = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $eDeliveryEnd['id']])));

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eSaleCredit = PaymentLib::getCreditNotes($eSale)->first();
		$overpaid = PaymentLib::getOverpaid($ePass, $eSale);

		$this->assertTrue($overpaid > 0.0 and $overpaid < -$eSaleCredit['priceIncludingVat'], 'témoin : le trop-perçu n\'est qu\'une part de l\'avoir');

		$eInvoice = \selling\InvoiceLib::getById($eSaleCredit['invoice']['id']);

		if($send) {
			$this->send($eInvoice);
		}

		return [$ePass, \selling\InvoiceLib::getById($eInvoice['id']), $overpaid];

	}

	// Les encaissements enregistrés pour la plateforme, envoyés ou en attente
	protected function countCashed(): int {
		return \invoicing\OutgoingEvent::model()->whereStatusCode(\invoicing\InvoicingSetting::STATUS_CASHED)->count();
	}

	/**
	 * Réglé en une fois, les 5e et 6e livraisons annulées l'une après l'autre : deux avoirs facturés, envoyés à la
	 * plateforme, que le remboursement règle chacun à son montant (`CancelDeliveryTest::testRefundSplit()`).
	 *
	 * @return array{Pass, \Collection}
	 */
	protected function cancelTwoDeliveries(): array {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$cInvoice = new \Collection();

		foreach([5, 6] as $position) {

			$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();

			$this->assertTrue(DeliveryLib::cancel($eDelivery));

			$eSaleCredit = \selling\SaleLib::getById(DeliveryLib::getById($eDelivery['id'])['creditNote']['id']);
			$eInvoice = \selling\InvoiceLib::getById($eSaleCredit['invoice']['id']);

			$this->send($eInvoice);

			$cInvoice[] = \selling\InvoiceLib::getById($eInvoice['id']);

		}

		return [PassLib::getById($ePass['id']), $cInvoice];

	}

	protected function getRefundPayment(\selling\Invoice $eInvoice): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereInvoice($eInvoice)
			->whereStatus(\payment\Payment::PAID)
			->whereAmountIncludingVat('<', 0)
			->get();

	}

}
?>
