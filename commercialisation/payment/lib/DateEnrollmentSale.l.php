<?php
namespace payment;

/**
 * Les ventes d'une inscription à une date de formation payée en ligne, par la connexion Stripe du
 * réseau. La vente naît confirmée avec son lien de paiement, et passe livrée au paiement reçu. La
 * ligne d'inscription ne lit jamais la vente : elle reçoit le verdict (`synchronize()`).
 */
class DateEnrollmentSaleLib extends DateEnrollmentSaleCrud {

	/** L'adresse que l'inscription demande, sans le pays, sous les mêmes noms sur la fiche client. */
	private const PROPERTIES_ADDRESS = ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'];

	/**
	 * Une place se paie en ligne par la connexion Stripe que le réseau a posée, et elle seule (décidé
	 * le 2026-11-05). La plateforme n'encaisse jamais pour une formation, donc aucune commission
	 * n'est retenue sur une place. `LinkLib::createStripe()` crée le lien sur cette connexion.
	 */
	public static function acceptOnlinePayment(\structure\Structure $eStructure): bool {

		return PartnerLib::isPayable($eStructure, Link::STRIPE);

	}

	/**
	 * La connexion Stripe du réseau est faite et active, qu'elle encaisse ou non : Stripe n'autorise un
	 * compte à encaisser qu'une fois son dossier validé.
	 */
	public static function isOnlinePaymentLinked(\structure\Structure $eStructure): bool {

		return PartnerLib::getLinkedIds(new \Collection([$eStructure]), Link::STRIPE) !== [];

	}

	public static function getByDateEnrollment(\learning\DateEnrollment $eDateEnrollment): \Collection {

		return DateEnrollmentSale::model()
			->select(DateEnrollmentSale::getSelection() + [
				'sale' => ['structure', 'preparationStatus', 'paymentStatus', 'priceIncludingVat', 'customer']
			])
			->whereDateEnrollment($eDateEnrollment)
			->getCollection();

	}

	/**
	 * Le lien où la personne paie sa place. La ligne se relit sous verrou : deux clics rendent le même
	 * lien. Un lien actif au même montant et vers la même page se reprend, sinon les liens de la ligne
	 * se retirent et une vente neuve se crée, l'ancienne restant pour un paiement tardif. Une ligne
	 * partie payer ne reçoit pas de lien sur une date dont les places sont prises. Seule une ligne qui
	 * doit son prix en reçoit un (`isOwing()`), donc jamais une place en attente, ni une place qu'une
	 * vente a déjà payée sans la payer (`getPaymentState()`). NULL quand rien ne peut encaisser, ou
	 * que Stripe refuse.
	 */
	public static function getPaymentUrl(\learning\DateEnrollment $eDateEnrollment, ?string $redirectUrl): ?string {

		\learning\DateEnrollment::model()->beginTransaction();

			$eDateEnrollmentLocked = \learning\DateEnrollment::model()
				->select(\learning\DateEnrollment::getSelection() + [
					'date' => ['seats', 'startAt', 'course' => ['name', 'community']]
				])
				->whereId($eDateEnrollment)
				->getForUpdate();

			if(
				$eDateEnrollmentLocked->empty() or
				$eDateEnrollmentLocked->isOwing() === FALSE
			) {
				\learning\DateEnrollment::model()->commit();
				return NULL;
			}

			// Une place qu'une vente a déjà payée sans la payer, en partie ou à un autre prix, se règle
			// sur cette vente : une vente neuve au prix entier la ferait payer deux fois, quel que soit
			// l'appelant.
			if(\learning\DateEnrollmentLib::getPaymentState($eDateEnrollmentLocked) === 'paid') {
				\learning\DateEnrollment::model()->commit();
				return NULL;
			}

			$eStructure = \structure\StructureLib::getById($eDateEnrollmentLocked['date']['course']['community']);

			if(self::acceptOnlinePayment($eStructure) === FALSE) {
				\learning\DateEnrollment::model()->commit();
				return NULL;
			}

			$eLinkActive = self::getActiveLink($eDateEnrollmentLocked);

			if(
				$eLinkActive->notEmpty() and
				$eLinkActive['amountIncludingVat'] === $eDateEnrollmentLocked['price'] and
				$eLinkActive['redirectUrl'] === $redirectUrl
			) {
				\learning\DateEnrollment::model()->commit();
				return $eLinkActive['url'];
			}

			if($eDateEnrollmentLocked->isPaying()) {

				$eDate = $eDateEnrollmentLocked['date'];

				\learning\DateEnrollmentLib::fillCounts(new \Collection([$eDate]));

				if(
					$eDate['seats'] !== NULL and
					$eDate['taken'] >= $eDate['seats']
				) {
					\learning\DateEnrollment::model()->commit();
					return NULL;
				}

			}

			self::deactivateLinks($eDateEnrollmentLocked);

			$eSale = self::createSale($eDateEnrollmentLocked, $eStructure);

		\learning\DateEnrollment::model()->commit();

		// Le lien se crée après le commit de la vente : un refus de Stripe laisse une vente sans lien,
		// que la purge efface avec la ligne, et ne défait rien de ce que l'appelant a écrit.
		$eLink = new Link([
			'source' => Link::SALE,
			'partner' => Link::STRIPE,
			'sale' => \selling\SaleLib::getById($eSale['id']),
			'amountIncludingVat' => $eDateEnrollmentLocked['price'],
			'validUntil' => date('Y-m-d', \Clock::shift('NOW + '.\learning\LearningSetting::PAYING_KEEP_DAYS.' DAYS')),
			'redirectUrl' => $redirectUrl
		]);

		try {
			LinkLib::create($eLink);
		}
		catch(\Exception $exception) {
			trigger_error('Payment link not created for learning date enrollment #'.$eDateEnrollment['id'].': '.$exception->getMessage(), E_USER_WARNING);
			return NULL;
		}

		return $eLink['url'];

	}

	private static function getActiveLink(\learning\DateEnrollment $eDateEnrollment): Link {

		return Link::model()
			->select(Link::getSelection())
			->whereSale('IN', new DateEnrollmentSaleModel()
				->select('sale')
				->whereDateEnrollment($eDateEnrollment)
				->getSql())
			->whereStatus(Link::ACTIVE)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private static function deactivateLinks(\learning\DateEnrollment $eDateEnrollment): void {

		$cDateEnrollmentSale = self::getByDateEnrollment($eDateEnrollment);

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {
			LinkLib::deleteByElement($eDateEnrollmentSale['sale']);
		}

	}

	/**
	 * La vente d'une place : un article sans produit au nom de la formation, au prix de la ligne, au
	 * taux de `structure\CommunityLib::getLearningVatRate()`. Le client est celui du compte, ou de
	 * l'adresse, sinon il se crée, et ne part avec la vente que dans ce cas.
	 *
	 * Le prix de la ligne est ce que le lien encaisse et ce que `isPaid()` compare au total : la vente
	 * se tient donc toutes taxes comprises, quel que soit le client, et sans la remise du client.
	 * Hors taxes, un prix ne se retrouve pas toujours au centime après la TVA : à 20 %,
	 * 25,02 € donnent 30,02 € et 25,03 € donnent 30,04 €.
	 */
	private static function createSale(\learning\DateEnrollment $eDateEnrollment, \structure\Structure $eStructure): \selling\Sale {

		[$eCustomer, $customerCreated] = self::getCustomer($eDateEnrollment, $eStructure);

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'customer' => $eCustomer,
			'profile' => \selling\Sale::SALE,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $eCustomer['id'],
			'deliveredAt' => substr($eDateEnrollment['date']['startAt'], 0, 10),
			'preparationStatus' => \selling\Sale::CONFIRMED,
		], new \PropertyList('create'));

		$fw->validate();

		$eSale['taxes'] = \selling\Sale::INCLUDING;
		$eSale['discountPercent'] = 0;

		$eSale['cItemCreate'] = new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'name' => $eDateEnrollment['date']['course']['name'],
				'product' => new \product\Product(),
				'unitPrice' => $eDateEnrollment['price'],
				'unitPriceInitial' => NULL,
				'number' => 1,
				'nature' => \selling\Item::SERVICE,
				'vatRate' => \structure\CommunityLib::getLearningVatRate($eStructure),
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
			])
		]);

		\selling\SaleLib::create($eSale);

		self::create(new DateEnrollmentSale([
			'structure' => $eStructure,
			'dateEnrollment' => $eDateEnrollment,
			'sale' => $eSale,
			'customerCreated' => $customerCreated,
		]));

		return $eSale;

	}

	/**
	 * Le client d'une ligne et s'il a été créé par ce chemin : trouvé, il compte comme créé quand
	 * une autre vente de place de ce client porte la case, ce qui le laisse partir avec la dernière.
	 *
	 * @return array{0: \selling\Customer, 1: bool}
	 */
	private static function getCustomer(\learning\DateEnrollment $eDateEnrollment, \structure\Structure $eStructure): array {

		$eCustomer = \selling\CustomerLib::getByUserAndStructure($eDateEnrollment['user'], $eStructure);

		// Trouvée par la seule adresse e-mail, que n'importe qui peut taper, la fiche ne prend rien de la ligne.
		if($eCustomer->notEmpty()) {
			self::fillCustomerAddress($eCustomer, $eDateEnrollment, $eStructure);
		} else {
			$eCustomer = \selling\CustomerLib::getByEmailAndStructure($eDateEnrollment->getEmail() ?? '', $eStructure);
		}

		if($eCustomer->notEmpty()) {

			$customerCreated = DateEnrollmentSale::model()
				->whereStructure($eStructure)
				->whereCustomerCreated(TRUE)
				->whereSale('IN', \selling\Sale::model()
					->select('id')
					->whereCustomer($eCustomer)
					->getSql())
				->exists();

			return [$eCustomer, $customerCreated];

		}

		$eUser = $eDateEnrollment['user']->notEmpty()
			? \user\UserLib::getById($eDateEnrollment['user'])
			: new \user\User([
				'type' => \user\User::PRIVATE,
				'email' => $eDateEnrollment['email'],
				'phone' => $eDateEnrollment['phone'],
				'firstName' => $eDateEnrollment['firstName'],
				'lastName' => $eDateEnrollment['lastName'],
				'deliveryStreet1' => $eDateEnrollment['deliveryStreet1'],
				'deliveryStreet2' => $eDateEnrollment['deliveryStreet2'],
				'deliveryPostcode' => $eDateEnrollment['deliveryPostcode'],
				'deliveryCity' => $eDateEnrollment['deliveryCity'],
				'deliveryCountry' => new \user\Country(),
			]);

		// Un compte peut ne pas porter l'adresse de la ligne : sans pays, il ne la reçoit pas
		// (`\learning\DateEnrollmentLib::updateUser()`), et une ligne rattachée n'écrit rien sur lui. Elle
		// ne va qu'à la fiche du réseau qui vend, jamais au compte, qui la recopierait sur ses fiches
		// chez les autres structures.
		if($eUser->hasDeliveryAddress() === FALSE) {
			$eUser->merge($eDateEnrollment->extracts(self::PROPERTIES_ADDRESS));
		}

		// La fiche client exige un pays, et `createFromUser()` prend celui de la structure à défaut
		// de celui du compte.
		return [\selling\CustomerLib::createFromUser($eUser, \structure\Community::getLearningStructure($eStructure)), TRUE];

	}

	/**
	 * La fiche que le réseau tient déjà pour le compte de la ligne prend son adresse quand elle n'en
	 * porte aucune, ni de livraison ni de facturation, même incomplète. Rien ne distingue une adresse que
	 * le réseau a saisie de celle d'une inscription précédente : une fiche qui en porte une la garde.
	 *
	 * L'inscription ne demande pas le pays : c'est celui du compte, sinon celui des places du réseau,
	 * comme pour une fiche neuve. Une fiche d'un autre pays ne prend rien, la facture lirait une ville
	 * dans le mauvais pays.
	 */
	private static function fillCustomerAddress(\selling\Customer $eCustomer, \learning\DateEnrollment $eDateEnrollment, \structure\Structure $eStructure): void {

		if($eDateEnrollment['deliveryCity'] === NULL) {
			return;
		}

		$eCountry = \user\UserLib::getById($eDateEnrollment['user'])['deliveryCountry'];

		if($eCountry->empty()) {
			$eCountry = \structure\Community::getLearningStructure($eStructure)['legalCountry'];
		}

		// Relue sous verrou, dans la transaction de la vente : le réseau a pu écrire l'adresse entre-temps.
		$eCustomerLocked = \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($eCustomer)
			->getForUpdate();

		$address = $eCustomerLocked->extracts(array_merge(self::PROPERTIES_ADDRESS, ['invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity']));

		if(
			$eCustomerLocked['deliveryCountry']->is($eCountry) === FALSE or
			array_filter($address, fn(?string $value) => $value !== NULL) !== []
		) {
			return;
		}

		$eCustomerLocked->merge($eDateEnrollment->extracts(self::PROPERTIES_ADDRESS));

		\selling\CustomerLib::update($eCustomerLocked, self::PROPERTIES_ADDRESS);

	}

	/**
	 * Une vente de la ligne porte un paiement : ni la ligne ni la vente ne s'effacent.
	 */
	public static function hasPaidSale(\learning\DateEnrollment $eDateEnrollment): bool {

		$cDateEnrollmentSale = self::getByDateEnrollment($eDateEnrollment);

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {

			if($eDateEnrollmentSale['sale']->acceptDeletePaymentStatus() === FALSE) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * `hasPaidSale()` pour toute une liste, en une requête : `paidSale` passe à TRUE sur chaque ligne
	 * qu'une vente payée retient, `cSalePaid` porte ces ventes et `paymentReceived` la somme qu'elles
	 * ont reçue. `\learning\CommunityLib::fillPaidSale()` a déjà posé FALSE et 0 partout.
	 *
	 * Pose aussi `eSaleSettle` sur chaque ligne lue : la vente dont l'équipe change le règlement pour
	 * solder la place, vide sinon. C'est la seule vente payée de la ligne, à son prix, pas encore
	 * réglée en entier, que la personne connectée peut régler (`canWrite()`, `acceptUpdatePayment()`).
	 * Une vente à un autre prix que la place, ou une place réglée par deux ventes, ne se soldent pas
	 * par ce geste : régler une vente à son montant ne paierait pas la place.
	 */
	public static function fillPaidSale(\Collection $cDateEnrollment): void {

		if($cDateEnrollment->empty()) {
			return;
		}

		$cDateEnrollmentIndexed = $cDateEnrollment->find(indexByKey: 'id', clone: FALSE);
		$cDateEnrollmentIndexed->setColumn('eSaleSettle', new \selling\Sale());
		// Une collection par ligne : une valeur seule serait la même instance sur toutes.
		$cDateEnrollmentIndexed->setColumn('cSalePaid', fn() => new \Collection());

		$cDateEnrollmentSale = DateEnrollmentSale::model()
			->select([
				'dateEnrollment',
				'sale' => ['document', 'structure', 'profile', 'preparationStatus', 'closed', 'invoice', 'paymentStatus', 'paymentAmount', 'priceIncludingVat']
			])
			->whereDateEnrollment('IN', $cDateEnrollmentIndexed)
			->sort(['sale' => SORT_ASC])
			->getCollection();

		$cDateEnrollmentPaid = new \Collection();

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {

			$eSale = $eDateEnrollmentSale['sale'];

			if($eSale->acceptDeletePaymentStatus()) {
				continue;
			}

			$eDateEnrollment = $cDateEnrollmentIndexed[$eDateEnrollmentSale['dateEnrollment']['id']];

			if($eDateEnrollment['paidSale'] === FALSE) {
				$eDateEnrollment['paidSale'] = TRUE;
				$cDateEnrollmentPaid[$eDateEnrollment['id']] = $eDateEnrollment;
			}

			// `paymentAmount` admet le vide sur une vente payée, qui ne compte alors aucun montant reçu.
			$eDateEnrollment['paymentReceived'] = round($eDateEnrollment['paymentReceived'] + ($eSale['paymentAmount'] ?? 0.0), 2);
			$eDateEnrollment['cSalePaid'][$eSale['id']] = $eSale;

		}

		$cSaleSettle = new \Collection();

		foreach($cDateEnrollmentPaid as $eDateEnrollment) {

			$eSale = $eDateEnrollment['cSalePaid']->first();

			if(
				$eDateEnrollment['cSalePaid']->count() === 1 and
				$eDateEnrollment['price'] !== NULL and
				round($eSale['priceIncludingVat'], 2) === round($eDateEnrollment['price'], 2) and
				$eSale['paymentStatus'] !== \selling\Sale::PAID and
				$eSale->canWrite()
			) {
				$eSale['cPayment'] = new \Collection();
				$cSaleSettle[$eSale['id']] = $eSale;
				$eDateEnrollment['eSaleSettle'] = $eSale;
			}

		}

		if($cSaleSettle->empty()) {
			return;
		}

		// Ce que lit `acceptUpdatePayment()` des règlements : un remboursement Stripe déjà envoyé.
		$cPayment = Payment::model()
			->select(['sale', 'onlineCheckoutId'])
			->whereSale('IN', $cSaleSettle)
			->getCollection();

		foreach($cPayment as $ePayment) {
			$cSaleSettle[$ePayment['sale']['id']]['cPayment']->append($ePayment);
		}

		foreach($cDateEnrollmentPaid as $eDateEnrollment) {

			if(
				$eDateEnrollment['eSaleSettle']->notEmpty() and
				$eDateEnrollment['eSaleSettle']->acceptUpdatePayment() === FALSE
			) {
				$eDateEnrollment['eSaleSettle'] = new \selling\Sale();
			}

		}

	}

	/**
	 * Le lien de la ligne ne se paie plus. Avec `$delete`, sur une ligne partie payer, ses ventes sans
	 * paiement partent avec leur client créé pour elles, s'il n'a plus d'autre vente. Un retrait que
	 * Stripe refuse se signale sans bloquer : un paiement tardif arriverait encore sur la ligne.
	 */
	public static function cancelPayment(\learning\DateEnrollment $eDateEnrollment, bool $delete): void {

		$cDateEnrollmentSale = self::getByDateEnrollment($eDateEnrollment);

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {

			$eSale = $eDateEnrollmentSale['sale'];

			try {
				LinkLib::deleteByElement($eSale);
			}
			catch(\Exception $exception) {
				trigger_error('Payment link of sale #'.$eSale['id'].' still active after learning cancel: '.$exception->getMessage(), E_USER_WARNING);
			}

			if(
				$delete === FALSE or
				$eSale->acceptDeletePaymentStatus() === FALSE
			) {
				continue;
			}

			self::deleteSale($eDateEnrollmentSale);

		}

	}

	private static function deleteSale(DateEnrollmentSale $eDateEnrollmentSale): void {

		$eSale = \selling\SaleLib::getById($eDateEnrollmentSale['sale']['id']);
		$eCustomer = $eSale['customer'];

		DateEnrollmentSale::model()->beginTransaction();

			self::delete($eDateEnrollmentSale);

			\selling\SaleLib::delete($eSale);

			if(
				$eDateEnrollmentSale['customerCreated'] and
				\selling\Sale::model()->whereCustomer($eCustomer)->exists() === FALSE
			) {
				\selling\CustomerLib::delete(\selling\CustomerLib::getById($eCustomer['id']));
			}

		DateEnrollmentSale::model()->commit();

	}

	/**
	 * Au rattachement d'une ligne à un compte, ses ventes suivent la ligne gardée.
	 */
	public static function moveEnrollment(\learning\DateEnrollment $eDateEnrollmentFrom, \learning\DateEnrollment $eDateEnrollmentTo): void {

		// Toutes les ventes de la ligne écartée à la fois : un tableau, `select()` n'écrivant qu'une ligne.
		DateEnrollmentSale::model()
			->whereDateEnrollment($eDateEnrollmentFrom)
			->update(['dateEnrollment' => $eDateEnrollmentTo]);

	}

	/**
	 * Le paiement d'une vente de place a changé (`SaleLib::update()`, remboursement ou contestation
	 * Stripe) : la ligne reçoit le verdict. Elle est payée quand la vente est réglée, du montant de son
	 * prix, et que Stripe n'en a pas rendu ou perdu le tout (`stripe\Charge::getLost()`). Un paiement
	 * que la règle ne prend pas, sur une ligne qui n'est pas payée, se signale une fois au réseau, sans
	 * rien changer : à la liste des inscrits, ou à la vente pour une ligne partie payer, qui ne paraît
	 * dans aucune liste. Une ligne payée que son verdict laisse partie payer (`synchronizePaid()`, date
	 * passée) est signalée de même, à la vente. Un remboursement ou une contestation (`$fromRefund`)
	 * ne change pas l'état de la vente et ne connait pas celui d'avant : il ne se signale jamais comme
	 * un paiement reçu, sans quoi chaque montant remboursé renverrait l'e-mail. `$paymentStatusOld` ne
	 * suffit pas à le dire, une vente de place naissant sans état de paiement (NULL). Sous la
	 * transaction de la vente.
	 */
	public static function synchronize(\selling\Sale $eSale, ?string $paymentStatusOld, bool $fromRefund = FALSE): void {

		$eDateEnrollmentSale = DateEnrollmentSale::model()
			->select(DateEnrollmentSale::getSelection())
			->whereSale($eSale)
			->get();

		if($eDateEnrollmentSale->empty()) {
			return;
		}

		$eSaleLocked = \selling\Sale::model()
			->select(['id', 'paymentStatus', 'priceIncludingVat'])
			->whereId($eSale)
			->getForUpdate();

		$eDateEnrollment = \learning\DateEnrollment::model()
			->select(\learning\DateEnrollment::getSelection())
			->whereId($eDateEnrollmentSale['dateEnrollment'])
			->getForUpdate();

		if($eDateEnrollment->empty()) {
			return;
		}

		if(self::isPaid($eSaleLocked, $eDateEnrollment['price'])) {

			if($eDateEnrollment->isPaid() === FALSE) {

				// Restée partie payer, sur une date passée, la ligne ne paraît dans aucune liste
				if(\learning\DateEnrollmentLib::synchronizePaid($eDateEnrollment, TRUE) === 'payingUnmatched') {
					self::sendPayingUnmatched($eDateEnrollment, $eSale);
				}

			}

			return;

		}

		if($eDateEnrollment->isPaid()) {

			if(self::isPaidByOther($eDateEnrollment, $eSale) === FALSE) {
				\learning\DateEnrollmentLib::synchronizePaid($eDateEnrollment, FALSE);
			}

			return;

		}

		$received = [\selling\Sale::PAID, \selling\Sale::PARTIAL_PAID, \selling\Sale::OVERPAID];

		if(
			$fromRefund === FALSE and
			in_array($eSaleLocked['paymentStatus'], $received, TRUE) and
			in_array($paymentStatusOld, $received, TRUE) === FALSE
		) {

			if($eDateEnrollment->isPaying()) {
				self::sendPayingUnmatched($eDateEnrollment, $eSale);
			} else {
				\learning\DateEnrollmentLib::sendPaymentUnmatched($eDateEnrollment);
			}

		}

	}

	/**
	 * Au réseau, un paiement arrivé pour une ligne partie payer, qu'il ne fait pas entrer : elle ne
	 * paraît dans aucune liste, et l'e-mail mène à la vente.
	 */
	private static function sendPayingUnmatched(\learning\DateEnrollment $eDateEnrollment, \selling\Sale $eSale): void {

		$eDateEnrollment['date'] = \learning\DateLib::getById($eDateEnrollment['date']['id']);

		$eStructureCommunity = \structure\StructureLib::getById($eDateEnrollment['date']['course']['community'], ['legalEmail']);

		\learning\DateEnrollmentLib::send([['to' => $eStructureCommunity['legalEmail'], 'content' => DateEnrollmentSaleUi::getPayingUnmatchedMail($eDateEnrollment, $eSale)]]);

	}

	/**
	 * Pose sur chaque ligne ce que Stripe a rendu ou perdu sur la vente qui l'a réglée à son prix, par
	 * un remboursement ou une contestation perdue : `refunded`, le montant, `refundedAt`, le jour du
	 * dernier, et `disputeLost`, vrai quand une contestation perdue en fait partie.
	 * `\learning\CommunityLib::fillRefunded()` a déjà posé 0, NULL et FALSE partout.
	 *
	 * Sur une ligne due, seule une vente rendue en entier compte : la place reste prise, seul le
	 * paiement est tombé (`synchronize()`), et la ligne n'est plus à payer. Un prix changé depuis rend
	 * la ligne due de nouveau, la vente n'étant plus réglée à son prix. Sur une ligne payée, seule
	 * compte la vente qui la paie encore (`isPaid()`), rendue en partie : une autre vente rendue en
	 * entier ne paie plus la place. Une ligne gratuite n'a rien à rendre.
	 *
	 * `stripe\Charge::isRefundedFully()` ne sert pas : il juge une charge contre son propre montant, et
	 * non une vente contre le prix de la place.
	 */
	public static function fillRefunded(\Collection $cDateEnrollment): void {

		$cDateEnrollmentRead = $cDateEnrollment->find(fn(\learning\DateEnrollment $eDateEnrollment) => ($eDateEnrollment->isDue() or $eDateEnrollment->isPaid()), indexByKey: 'id', clone: FALSE);

		if($cDateEnrollmentRead->empty()) {
			return;
		}

		$cDateEnrollmentSale = DateEnrollmentSale::model()
			->select([
				'dateEnrollment',
				'sale' => ['paymentStatus', 'priceIncludingVat'],
			])
			->whereDateEnrollment('IN', $cDateEnrollmentRead)
			->getCollection();

		$cSale = $cDateEnrollmentSale->getColumnCollection('sale')->find(fn(\selling\Sale $eSale) => $eSale['paymentStatus'] === \selling\Sale::PAID);

		if($cSale->empty()) {
			return;
		}

		$losses = OnlineRefundLib::getLostBySales($cSale);

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {

			$eSale = $eDateEnrollmentSale['sale'];
			$eDateEnrollment = $cDateEnrollmentRead[$eDateEnrollmentSale['dateEnrollment']['id']];

			if(
				isset($losses[$eSale['id']]) === FALSE or
				self::isPaidAtPrice($eSale, $eDateEnrollment['price']) === FALSE
			) {
				continue;
			}

			$isRefundedFully = self::isRefundedFully($losses[$eSale['id']]['lost'], $eDateEnrollment['price']);

			$counts = $eDateEnrollment->isPaid()
				? ($isRefundedFully === FALSE)
				: $isRefundedFully;

			if($counts === FALSE) {
				continue;
			}

			$eDateEnrollment['refunded'] = $losses[$eSale['id']]['lost'];
			$eDateEnrollment['refundedAt'] = max($eDateEnrollment['refundedAt'], $losses[$eSale['id']]['lostAt']);
			$eDateEnrollment['disputeLost'] = $losses[$eSale['id']]['disputeLost'];

		}

	}

	private static function isPaid(\selling\Sale $eSale, ?float $price): bool {

		if(self::isPaidAtPrice($eSale, $price) === FALSE) {
			return FALSE;
		}

		$lost = OnlineRefundLib::getLostBySales(new \Collection([$eSale['id'] => $eSale]))[$eSale['id']]['lost'] ?? 0.0;

		return (self::isRefundedFully($lost, $price) === FALSE);

	}

	/**
	 * La vente est réglée, du montant du prix de la place : la seule qui la paie (`isPaid()`) ou que
	 * son remboursement libère (`fillRefunded()`).
	 */
	private static function isPaidAtPrice(\selling\Sale $eSale, ?float $price): bool {

		return (
			$price !== NULL and
			$eSale['paymentStatus'] === \selling\Sale::PAID and
			round($eSale['priceIncludingVat'], 2) === round($price, 2)
		);

	}

	private static function isRefundedFully(float $refunded, float $price): bool {
		return ($refunded >= $price);
	}

	private static function isPaidByOther(\learning\DateEnrollment $eDateEnrollment, \selling\Sale $eSale): bool {

		$cDateEnrollmentSale = self::getByDateEnrollment($eDateEnrollment);

		foreach($cDateEnrollmentSale as $eDateEnrollmentSale) {

			if(
				$eDateEnrollmentSale['sale']->is($eSale) === FALSE and
				self::isPaid($eDateEnrollmentSale['sale'], $eDateEnrollment['price'])
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Ce que la page de paiement de Stripe et la page de retour lisent d'une place : la formation, la
	 * date, ses séances et leur lieu, le statut de la ligne, si l'accusé est parti et l'adresse où il
	 * part (`getEmail()`). Jamais le jeton, le lien de visio ni la date de son envoi. Vide pour une
	 * vente qui n'est pas une place.
	 */
	public static function getForPublic(\selling\Sale $eSale): DateEnrollmentSale {

		return DateEnrollmentSale::model()
			->select([
				'id',
				'dateEnrollment' => [
					'status', 'mailedAt', 'email',
					'user' => ['email'],
					'date' => [
						'status', 'startAt', 'endAt',
						'course' => ['name'],
						'cDateSequence' => \learning\Date::getSelection()['cDateSequence']
					]
				]
			])
			->whereSale($eSale)
			->get();

	}

	/**
	 * La formation et la date dont une vente porte la place, que la fiche de la vente montre au réseau.
	 * Vide pour une vente qui n'est pas une place.
	 */
	public static function getBySale(\selling\Sale $eSale): DateEnrollmentSale {

		return DateEnrollmentSale::model()
			->select([
				'dateEnrollment' => [
					'date' => ['startAt', 'endAt', 'course' => ['name']]
				]
			])
			->whereSale($eSale)
			->get();

	}

	/**
	 * La ligne de la place que porte chaque vente des commandes d'un client, vide pour une vente qui n'en est pas une,
	 * pour qu'il lise l'état d'une place payée comme le réseau sur sa fiche (`\selling\SaleUi::getDeliveredName()`).
	 * Seul un groupe vend une place : une liste sans vente d'un groupe ne lit rien.
	 */
	public static function fillBySales(\Collection $cSale): void {

		$cSaleCommunity = $cSale->find(fn(\selling\Sale $eSale) => $eSale['structure']->isCommunity());

		$cDateEnrollmentSale = $cSaleCommunity->empty() ? new \Collection() : DateEnrollmentSale::model()
			->select(['sale'])
			->whereSale('IN', $cSaleCommunity)
			->getCollection(index: 'sale');

		foreach($cSale as $eSale) {
			$eSale['eDateEnrollmentSale'] = $cDateEnrollmentSale[$eSale['id']] ?? new DateEnrollmentSale();
		}

	}

	/**
	 * La ligne dont une vente vient de régler la place, après le commit du paiement : elle tient une
	 * place, et c'est cette vente qui la paie, selon la règle de `synchronize()`. Vide pour une ligne
	 * annulée ou en attente, et pour un second paiement d'une place qu'une autre vente a déjà réglée :
	 * le réseau reçoit alors l'e-mail d'un paiement ordinaire (`LinkLib::getStructureEmail()`).
	 */
	public static function getPaidBySale(\selling\Sale $eSale): \learning\DateEnrollment {

		$eDateEnrollmentSale = DateEnrollmentSale::model()
			->select([
				'dateEnrollment' => \learning\DateEnrollment::getSelection(),
				'sale' => ['paymentStatus', 'priceIncludingVat'],
			])
			->whereSale($eSale)
			->get();

		if($eDateEnrollmentSale->empty()) {
			return new \learning\DateEnrollment();
		}

		$eDateEnrollment = $eDateEnrollmentSale['dateEnrollment'];

		if(
			$eDateEnrollment->isTaken() === FALSE or
			$eDateEnrollment->isPaid() === FALSE or
			self::isPaid($eDateEnrollmentSale['sale'], $eDateEnrollment['price']) === FALSE or
			self::isPaidByOther($eDateEnrollment, $eDateEnrollmentSale['sale'])
		) {
			return new \learning\DateEnrollment();
		}

		$eDateEnrollment['date'] = \learning\DateLib::getById($eDateEnrollment['date']['id']);

		return $eDateEnrollment;

	}

	/**
	 * La ligne dont une vente porte la place, réduite à son statut, lue sans verrou avant le paiement
	 * (`LinkLib::paymentSucceed()`), pour que l'e-mail au réseau dise d'où elle revient. Vide hors place.
	 */
	public static function getDateEnrollmentBySale(\selling\Sale $eSale): \learning\DateEnrollment {

		$eDateEnrollmentSale = DateEnrollmentSale::model()
			->select([
				'dateEnrollment' => ['status'],
			])
			->whereSale($eSale)
			->get();

		if($eDateEnrollmentSale->empty()) {
			return new \learning\DateEnrollment();
		}

		return $eDateEnrollmentSale['dateEnrollment'];

	}

	public static function isDateEnrollmentSale(\selling\Sale $eSale): bool {

		return DateEnrollmentSale::model()
			->whereSale($eSale)
			->exists();

	}

	/**
	 * Après le commit du paiement reçu : la vente passe livrée, et une date dont les places sont
	 * prises retire les liens des lignes parties payer (`DateEnrollmentLib::cancelPayingIfComplete()`).
	 */
	public static function postPaymentSucceed(\selling\Sale $eSale): void {

		$eDateEnrollmentSale = DateEnrollmentSale::model()
			->select(['dateEnrollment' => ['date']])
			->whereSale($eSale)
			->get();

		if($eDateEnrollmentSale->empty()) {
			return;
		}

		$eSaleDelivered = \selling\SaleLib::getById($eSale['id']);

		if($eSaleDelivered['preparationStatus'] === \selling\Sale::CONFIRMED) {
			$eSaleDelivered['preparationStatus'] = \selling\Sale::DELIVERED;
			\selling\SaleLib::update($eSaleDelivered, ['preparationStatus']);
		}

		\learning\DateEnrollmentLib::cancelPayingIfComplete($eDateEnrollmentSale['dateEnrollment']['date']);

	}

}
?>
