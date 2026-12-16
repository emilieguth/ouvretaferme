<?php
namespace shop;

/**
 * Le vendeur peut annuler un panier pendant que son client est sur la page de carte (`\selling\Sale::acceptStatusCanceled()`),
 * et l'annulation laisse la page payable : elle ne retire que les liens de paiement de la vente. L'avis de paiement qui
 * suit enregistre l'argent reçu sur la vente annulée, où le vendeur le voit et le rend par un avoir, sans la confirmer ni
 * prévenir le client d'une commande qui n'aura pas lieu : confirmée, la vente redeviendrait une commande que le vendeur a
 * refusée, et la souscription d'un abonnement ferait naitre l'abonnement.
 *
 * Deux paniers : celui d'une date de boutique, payé par Stripe (`SaleLib::paymentSucceeded()`) ou par SumUp
 * (`SaleLib::sumupPaymentSucceeded()`), et la souscription d'un abonnement en boutique, sans date
 * (`\pass\PassLib::createBasket()`), que seule la carte Stripe paie. Les avis se rejouent simulés, sans appel à Stripe
 * ni à SumUp.
 *
 * Lancement : dev/test package=shop file=CanceledBasketPaid
 */
class CanceledBasketPaidTest extends \pass\PassFixtureTest {

	const TODAY = '2026-03-02';

	private \Closure $enabledInitial;

	// La structure du décor n'est pas dans la liste des structures qui reçoivent les notifications
	public function setUp(): void {

		parent::setUp();

		$this->enabledInitial = \notification\NotificationSetting::$enabled;

		\notification\NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

		$this->setClock(self::TODAY);

	}

	public function tearDown(): void {

		\notification\NotificationSetting::$enabled = $this->enabledInitial;

		parent::tearDown();

	}

	/** Le panier d'une date de boutique dont les commandes ferment dans deux jours. */
	private function createDatedBasket(): \selling\Sale {

		$eShop = $this->getShop();

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime(self::TODAY.' - 3 day')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime(self::TODAY.' + 2 day')),
			'deliveryDate' => date('Y-m-d', strtotime(self::TODAY.' + 3 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		$eProduct = $this->getProduct();

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'customer' => $this->getCustomer(),
			'profile' => \selling\Sale::SALE,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $this->getCustomer()['id'],
			'deliveredAt' => $eDate['deliveryDate'],
			'preparationStatus' => \selling\Sale::DRAFT,
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Vente refusée : '.json_encode($fw->get())));

		// La ligne écrite sans build(), comme `\pass\PassLib::buildSale()` : le décor veut une ligne à ce prix, sans
		// catalogue de date ni grille à juger
		$eSale['cItemCreate'] = new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $this->eStructure,
				'name' => $eProduct['name'],
				'product' => $eProduct,
				'unitPrice' => 12.0,
				'unitPriceInitial' => NULL,
				'number' => 1,
				'vatRate' => 5.5,
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
				'discountable' => FALSE,
			])
		]);

		// Le statut BASKET, que build() refuse à une création, se pose avec la boutique, comme `SaleLib::createForShop()`
		$eSale->merge([
			'shop' => $eShop,
			'shopDate' => $eDate,
			'shopShared' => FALSE,
			'shopPoint' => new Point(),
			'preparationStatus' => \selling\Sale::BASKET,
		]);

		\selling\SaleLib::create($eSale);

		return \selling\SaleLib::getById($eSale['id']);

	}

	/** La souscription au panier d'une offre vendue en boutique, sans date de boutique. */
	private function createPassBasket(): \selling\Sale {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;

		// Écrit sans build() : l'interrupteur refuse une structure hors de
		// `PassSetting::STRUCTURES`, refus qui n'est pas le sujet
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$eShop = $this->getShop();
		$eOffer = $this->createOffer();

		// Sans build() : l'étape `owned` de `shops` demande une carte Stripe reliée, que ce test n'éprouve pas
		$eOffer['shops'] = [$eShop['id']];
		\pass\OfferLib::update($eOffer, ['shops']);

		$eOffer = $this->loadOffer($eOffer);

		$ePass = new \pass\Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'customer' => $this->getCustomer(),
		]);

		$fw = new \FailWatch();

		$ePass->build(['startAt'], ['startAt' => \pass\OfferLib::getStarts($eOffer)[0]], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription refusée : '.json_encode($fw->get())));

		$eSale = \pass\PassLib::createBasket($ePass, $eShop, new Point(), $this->getUser());

		return \selling\SaleLib::getById($eSale['id']);

	}

	// Le client sur la page de carte : le règlement en ligne qui attend Stripe, ou SumUp sans paiement Stripe
	private function openCard(\selling\Sale $eSale, string $partner): \selling\Sale {

		\payment\PaymentTransactionLib::replaceCollection($eSale, new \Collection([
			new \payment\Payment([
				'sale' => $eSale,
				'amountIncludingVat' => $eSale['priceIncludingVat'],
				'method' => match($partner) {
					'stripe' => \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::ONLINE_CARD),
					'sumup' => \payment\MethodLib::getOrCreateSumup($eSale['structure'])['eMethod'],
				},
				'status' => \payment\Payment::NOT_PAID,
				'externalId' => ($partner === 'stripe') ? 'pi_zzCanceledBasketPaid'.$eSale['id'] : NULL,
				'onlineCheckoutId' => 'cs_zzCanceledBasketPaid'.$eSale['id'],
			]),
		]));

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function getMethodFqn(string $partner): string {

		return match($partner) {
			'stripe' => \payment\MethodLib::ONLINE_CARD,
			'sumup' => \payment\MethodLib::SUMUP_CARD,
		};

	}

	// L'annulation par le vendeur, depuis la liste des ventes
	private function cancel(\selling\Sale $eSale): void {
		$this->runStatus($eSale, 'doUpdateCanceledCollection', 'le vendeur annule le panier');
	}

	// Un changement d'état par le vendeur, depuis la liste des ventes
	private function runStatus(\selling\Sale $eSale, string $action, string $gesture): void {

		\user\ConnectionLib::setOnline($this->getAdmin());

		$this->assertTrue($this->runPage('selling/sale', $action, 'POST', ['ids' => [$eSale['id']]]) instanceof \ReloadAction, 'témoin : '.$gesture);

	}

	/**
	 * L'avis de paiement de la page de carte, tel que le connecteur de Stripe ou de SumUp le passe. L'adresse du client
	 * est seule écoutée : l'e-mail s'enregistre sans sortir de la machine (`\main\MailLib::send()`).
	 */
	private function pay(\selling\Sale $eSale, string $partner, string $type): void {

		$eSalePaid = \selling\SaleLib::getById($eSale['id']);
		$eSalePaid['shop']['structure'] = $eSalePaid['structure'];

		$devSendOnly = \mail\MailSetting::$devSendOnly;

		\mail\MailSetting::$devSendOnly = [$this->getCustomer()['email']];
		\util\CurlLib::setLocked(TRUE);

		// Le refus du fournisseur d'e-mails, que le verrou des requêtes fait lever, est attendu ; toute autre erreur passe
		set_error_handler(fn(int $level, string $message): bool => str_contains($message, 'HTTP requests are locked'), E_USER_NOTICE);

		try {

			if($partner === 'sumup') {
				SaleLib::sumupPaymentSucceeded($eSalePaid, 'cs_zzCanceledBasketPaid'.$eSale['id'], 'tx_zzCanceledBasketPaid'.$eSale['id']);
			} else {
				SaleLib::paymentSucceeded($eSalePaid, [
					'id' => 'evt_zzCanceledBasketPaid'.$eSale['id'],
					'data' => ['object' => [
						'id' => 'pi_zzCanceledBasketPaid'.$eSale['id'],
						'amount_received' => (int)round($eSalePaid['priceIncludingVat'] * 100),
						'metadata' => ['type' => $type],
					]],
				]);
			}

		} finally {
			restore_error_handler();
			\mail\MailSetting::$devSendOnly = $devSendOnly;
			\util\CurlLib::setLocked(FALSE);
		}

	}

	/** Chaque panier, avec le prestataire de sa page de carte et le type de paiement que lit `ShopObserverLib::salePaid()`. */
	private function getBaskets(): array {

		return [
			'panier daté payé par Stripe' => [fn() => $this->createDatedBasket(), 'stripe', 'shop'],
			'panier daté payé par SumUp' => [fn() => $this->createDatedBasket(), 'sumup', 'shop'],
			'souscription au panier' => [fn() => $this->createPassBasket(), 'stripe', 'pass'],
		];

	}

	// Les e-mails écrits au client du décor, dont celui qui confirme la commande payée (`ShopObserverLib::salePaid()`)
	private function countEmails(): int {

		return \mail\Email::model()
			->whereCustomer($this->getCustomer())
			->whereTo($this->getCustomer()['email'])
			->count();

	}

	// Ce que la vente dit après l'avis : son état, son état de paiement, et ses règlements
	private function read(\selling\Sale $eSale): array {

		$eSaleRead = \selling\SaleLib::getById($eSale['id']);

		return [
			$eSaleRead['preparationStatus'],
			$eSaleRead['paymentStatus'],
			\payment\PaymentTransactionLib::getAll($eSale)->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['method']['fqn'], $ePayment['status'], $ePayment['amountIncludingVat']]),
		];

	}

	/**
	 * Témoin : sans annulation, l'avis confirme le panier et le dit au client, et la souscription fait naitre l'abonnement,
	 * qui la passe livrée du jour. Le décor et l'avis simulé sont ceux des autres cas.
	 */
	public function testOpenBasketIsConfirmed(): void {

		foreach($this->getBaskets() as $case => [$create, $partner, $type]) {

			$eSale = $this->openCard($create(), $partner);

			$emails = $this->countEmails();

			$this->pay($eSale, $partner, $type);

			$this->assertTrue($this->countEmails() > $emails, $case.' : le client reçoit la confirmation de sa commande');

			$preparationStatus = match($type) {
				'shop' => \selling\Sale::CONFIRMED,
				'pass' => \selling\Sale::DELIVERED,
			};

			$this->assertEquals(
				[$preparationStatus, \selling\Sale::PAID, [[$this->getMethodFqn($partner), \payment\Payment::PAID, $eSale['priceIncludingVat']]]],
				$this->read($eSale),
				$case.' : le paiement confirme le panier'
			);

			$this->assertEquals($type === 'pass', \pass\Pass::model()->whereSale($eSale)->exists(), $case.' : seule la souscription fait naitre un abonnement');

		}

	}

	/**
	 * Annulé par le vendeur puis payé, le panier reste annulé : l'argent reçu est noté sur la vente, réglée, et le vendeur
	 * peut le rendre par un avoir. Le client ne reçoit pas la confirmation de la commande, et aucun abonnement ne nait.
	 */
	public function testCanceledBasketStaysCanceled(): void {

		foreach($this->getBaskets() as $case => [$create, $partner, $type]) {

			$eSale = $this->openCard($create(), $partner);

			$this->cancel($eSale);

			$emails = $this->countEmails();

			$this->pay($eSale, $partner, $type);

			$this->assertEquals($emails, $this->countEmails(), $case.' : le client ne reçoit pas la confirmation d\'une commande annulée');

			$this->assertEquals(
				[\selling\Sale::CANCELED, \selling\Sale::PAID, [[$this->getMethodFqn($partner), \payment\Payment::PAID, $eSale['priceIncludingVat']]]],
				$this->read($eSale),
				$case.' : la vente reste annulée, et l\'argent reçu y est noté'
			);

			$this->assertTrue(\selling\SaleLib::getById($eSale['id'])->acceptCreditNote(), $case.' : le vendeur rend l\'argent par un avoir');

			$this->assertFalse(\pass\Pass::model()->whereSale($eSale)->exists(), $case.' : aucun abonnement ne nait');

		}

	}

	/**
	 * Le paiement ne confirme que le panier qui l'attend. Annulé puis remis en cours par le vendeur, le panier reste un
	 * brouillon ; livré ensuite, il reste livré. L'argent reçu y est noté, sans e-mail au client ni abonnement.
	 */
	public function testSaleChangedBySellerKeepsItsStatus(): void {

		$gestures = [
			'remis en cours' => [['doUpdateCanceledCollection', 'doUpdateDraftCollection'], \selling\Sale::DRAFT],
			'livré' => [['doUpdateCanceledCollection', 'doUpdateDraftCollection', 'doUpdateDeliveredCollection'], \selling\Sale::DELIVERED],
		];

		foreach($gestures as $gesture => [$actions, $preparationStatus]) {

			foreach($this->getBaskets() as $case => [$create, $partner, $type]) {

				$eSale = $this->openCard($create(), $partner);

				foreach($actions as $action) {
					$this->runStatus($eSale, $action, $case.', '.$gesture.' : '.$action);
				}

				$emails = $this->countEmails();

				$this->pay($eSale, $partner, $type);

				$this->assertEquals(
					[$preparationStatus, \selling\Sale::PAID, [[$this->getMethodFqn($partner), \payment\Payment::PAID, $eSale['priceIncludingVat']]]],
					$this->read($eSale),
					$case.', '.$gesture.' : la vente garde son état, et l\'argent reçu y est noté'
				);

				$this->assertEquals($emails, $this->countEmails(), $case.', '.$gesture.' : le client ne reçoit pas de confirmation');
				$this->assertFalse(\pass\Pass::model()->whereSale($eSale)->exists(), $case.', '.$gesture.' : aucun abonnement ne nait');

			}

		}

	}

	/**
	 * Les commandes de la date fermées, le vendeur confirme le panier pendant que son client est sur la page de carte.
	 * La commande a lieu : le paiement la laisse confirmée, y note l'argent reçu, et le client reçoit l'e-mail de sa
	 * commande payée, par Stripe comme par SumUp.
	 */
	public function testSaleConfirmedBySellerIsAnnounced(): void {

		// Les paniers datés seuls : la souscription au panier ne se confirme qu'expirée (`testExpiredPassConfirmedBySellerSubscribes()`)
		foreach(array_intersect_key($this->getBaskets(), array_flip(['panier daté payé par Stripe', 'panier daté payé par SumUp'])) as $case => [$create, $partner, $type]) {

			$this->setClock(self::TODAY);

			$eSale = $this->openCard($create(), $partner);

			$this->setClock(date('Y-m-d H:i:s', strtotime(self::TODAY.' + 2 day + 12 hour')));

			$this->runStatus($eSale, 'doUpdateConfirmedCollection', $case.' : le vendeur confirme le panier, commandes fermées');

			$emails = $this->countEmails();

			$this->pay($eSale, $partner, $type);

			$this->assertEquals(
				[\selling\Sale::CONFIRMED, \selling\Sale::PAID, [[$this->getMethodFqn($partner), \payment\Payment::PAID, $eSale['priceIncludingVat']]]],
				$this->read($eSale),
				$case.' : la vente reste confirmée, et l\'argent reçu y est noté'
			);

			$this->assertEquals($emails + 1, $this->countEmails(), $case.' : le client reçoit l\'e-mail de sa commande payée');

		}

	}

	/**
	 * Le vendeur ne confirme pas une souscription au panier tant qu'elle attend son paiement (`\selling\Sale::isBasketOpen()`),
	 * mais il la confirme une fois expirée, la page de carte restant payable. Le paiement fait alors naitre l'abonnement,
	 * comme sur un panier, et la souscription passe livrée.
	 */
	public function testExpiredPassConfirmedBySellerSubscribes(): void {

		$eSale = $this->openCard($this->createPassBasket(), 'stripe');

		// Sans SaleLib : l'expiration vient de la tâche `cancelExpired()`, que le décor ne fait pas tourner
		\selling\Sale::model()->update($eSale, ['preparationStatus' => \selling\Sale::EXPIRED]);

		$this->runStatus($eSale, 'doUpdateConfirmedCollection', 'le vendeur confirme la souscription expirée');

		$this->pay($eSale, 'stripe', 'pass');

		$this->assertEquals(\selling\Sale::DELIVERED, $this->read($eSale)[0], 'la souscription passe livrée');
		$this->assertTrue(\pass\Pass::model()->whereSale($eSale)->exists(), 'l\'abonnement nait');

	}

	/**
	 * Le client qui revient du prestataire sur une commande annulée apprend qu'elle l'est, plutôt qu'aucune commande ou
	 * la boutique, et la page dit le remboursement quand la carte a payé. Une page de carte ouverte sans paiement arrivé
	 * garde la page annulée, sans dire que le client a payé. Une commande annulée sans page de carte, réglée par un mode
	 * noté à la main, garde la page d'avant.
	 */
	public function testConfirmationSaysCanceled(): void {

		$cases = [
			'payé après l\'annulation' => ['paid', ':confirmationCanceled', \payment\Payment::PAID],
			'page de carte ouverte, jamais payée' => ['open', ':confirmationCanceled', \payment\Payment::NOT_PAID],
			'carte refusée, la page restant payable' => ['failed', ':confirmationCanceled', \payment\Payment::NOT_PAID],
			'réglé à la main' => ['manual', ':confirmationEmpty', NULL],
		];

		foreach($cases as $case => [$card, $path, $checkoutStatus]) {

			$eSale = $this->createDatedBasket();

			if($card === 'manual') {

				\payment\PaymentTransactionLib::replaceCollection($eSale, new \Collection([
					new \payment\Payment([
						'sale' => $eSale,
						'amountIncludingVat' => $eSale['priceIncludingVat'],
						'method' => \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first(),
						'status' => \payment\Payment::NOT_PAID,
					]),
				]));

			} else {
				$this->openCard($eSale, 'stripe');
			}

			// Sans PaymentLib : le refus d'une carte n'arrive que par l'avis de Stripe, que ce cas ne joue pas
			if($card === 'failed') {
				\payment\Payment::model()
					->whereSale($eSale)
					->update(['status' => \payment\Payment::FAILED]);
			}

			$this->cancel($eSale);

			if($card === 'paid') {
				$this->pay($eSale, 'stripe', 'shop');
			}

			$eSale = \selling\SaleLib::getById($eSale['id']);

			[$viewPath, $data] = $this->runConfirmation('shop/public', '/shop/public/{fqn}/{date}/confirmation', [
				'fqn' => ShopLib::getById($eSale['shop'])['fqn'],
				'date' => (string)$eSale['shopDate']['id'],
				'reference' => SaleLib::getReference($eSale),
			]);

			$this->assertEquals(
				[$path, $checkoutStatus],
				[$viewPath, ($checkoutStatus === NULL) ? NULL : $data->eSaleCanceled['checkoutStatus']],
				'panier daté, '.$case
			);

		}

		$eSale = $this->openCard($this->createPassBasket(), 'stripe');
		$this->cancel($eSale);
		$this->pay($eSale, 'stripe', 'pass');

		$eOffer = \pass\Offer::model()
			->select('id')
			->whereProduct(\selling\Item::model()->select('product')->whereSale($eSale)->get()['product'])
			->get();

		[$viewPath, $data] = $this->runConfirmation('pass/public', '/shop/public/{fqn}/abonnement/{offer}/confirmation', [
			'fqn' => ShopLib::getById($eSale['shop'])['fqn'],
			'offer' => (string)$eOffer['id'],
		]);

		$this->assertEquals([':confirmationCanceled', \payment\Payment::PAID], [$viewPath, $data->eSale['checkoutStatus']], 'souscription payée après l\'annulation');

	}

	/**
	 * La page de confirmation ouverte par le client du décor : le nom de la vue qu'elle lève, et ce qu'elle a préparé
	 *
	 * @return array{0: ?string, 1: \stdClass}
	 */
	private function runConfirmation(string $page, string $route, array $input): array {

		\user\ConnectionLib::setOnline($this->getUser());

		$getBefore = $_GET;
		$_GET = $input;

		try {
			$action = $this->runOpen(fn() => $this->runPage($page, $route, 'GET', $input));
		} finally {
			$_GET = $getBefore;
			\user\ConnectionLib::setOnline($this->getAdmin());
		}

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		return [
			new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action),
			$this->getViewData($action),
		];

	}

	/**
	 * L'avis d'une vente annulée laisse sa trace dans l'historique de la vente, que le vendeur lit pour comprendre le
	 * règlement d'une vente qu'il a annulée.
	 */
	public function testCanceledBasketPaymentIsTraced(): void {

		foreach($this->getBaskets() as $case => [$create, $partner, $type]) {

			$eSale = $this->openCard($create(), $partner);

			$this->cancel($eSale);
			$this->pay($eSale, $partner, $type);

			$this->assertTrue(
				\selling\History::model()
					->whereSale($eSale)
					->whereEvent(\selling\Event::model()->select('id')->whereFqn('shop-payment-succeeded')->get())
					->exists(),
				$case.' : l\'historique de la vente note le paiement'
			);

		}

	}

}
?>
