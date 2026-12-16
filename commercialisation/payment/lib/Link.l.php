<?php
namespace payment;

class LinkLib extends LinkCrud {

	/**
	 * La durée d'un lien de recharge de cagnotte, en heures. `validUntil` est une date et ne la porte
	 * pas : le retour de la recharge (`\amap\WalletLib::fillRefill()`) la relit ici pour reconnaître le
	 * lien qu'il vient de payer.
	 */
	const WALLET_HOURS = 3;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['validUntil', 'source', 'invoice', 'sale', 'partner', 'amountIncludingVat'];
	}

	public static function clearCache(): void {
		PartnerLib::clearCache();
	}

	/**
	 * Les prestataires par lesquels la structure peut faire payer un lien, dans l'ordre de l'énumération, où le
	 * formulaire les propose. Lu pour chaque facture d'une liste : chaque prestataire garde la connexion de la
	 * structure pour le processus, et l'oublie quand elle se perd.
	 */
	public static function getPartners(\structure\Structure $eStructure): array {

		return array_values(array_filter(
			Link::model()->getPropertyEnum('partner'),
			fn(string $partner) => PartnerLib::isLinkPayable($eStructure, $partner)
		));

	}

	/**
	 * Le prestataire par lequel les clients de la structure rechargent leur cagnotte en ligne, ou NULL si aucun ne
	 * le peut. C'est celui qui encaisse la carte (`ConfigurationLib::getCardPartner()`) : un prestataire choisi
	 * recharge seul, sans repli sur l'autre (décidé le 10/10/2026). Stripe ne recharge que par la connexion de la
	 * structure (R-29).
	 */
	public static function getWalletPartner(\structure\Structure $eStructure): ?string {

		return match(ConfigurationLib::getCardPartner($eStructure)) {
			Configuration::STRIPE => PartnerLib::acceptWalletOnline($eStructure, Link::STRIPE) ? Link::STRIPE : NULL,
			Configuration::SUMUP => Link::SUMUP,
			NULL => NULL,
		};

	}

	/**
	 * Une connexion à refaire pour faire payer un lien : le panneau du lien s'ouvre pour la proposer.
	 */
	public static function acceptReconnect(\structure\Structure $eStructure): bool {

		foreach(Link::model()->getPropertyEnum('partner') as $partner) {

			if(PartnerLib::acceptReconnect($eStructure, $partner)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La référence du lien de paiement, que Stripe suit après l'encaissement pour ramener le client sur
	 * sa confirmation.
	 *
	 * Signée et non chiffrée : `CryptLib::encrypt()` est un AES-CBC sans authentification dont l'IV voyage
	 * en clair, donc le porteur d'une référence réécrivait celle de n'importe quel autre lien et lisait la
	 * confirmation d'un autre client. Le préfixe la borne à cet usage, le secret `payment` servant aussi
	 * au `state` du retour Stripe.
	 */
	public static function getPublicReference(Link $eLink): string {

		return \main\CryptLib::sign('paymentLink:'.$eLink['id'], 'payment');

	}

	public static function getByPublicReference(?string $reference): Link {

		if($reference === NULL) {
			return new Link();
		}

		$data = \main\CryptLib::verify($reference, 'payment');

		if($data === NULL) {
			return new Link();
		}

		$parts = explode(':', $data);

		if(count($parts) === 2 and $parts[0] === 'paymentLink' and ctype_digit($parts[1])) {
			return self::getById((int)$parts[1]);
		}

		return new Link();

	}

	public static function sendToClient(Link $eLink): void {

		$eElement = $eLink->getElement();
		$eStructure = $eElement['structure'];
		$eCustomer = $eElement['customer'];
		$customerEmails = $eCustomer->getDocumentEmails(\selling\Pdf::INVOICE);

		// Sans adresse, rien ne part : le lien ne se marque pas envoyé, et l'action reste offerte
		if($customerEmails === []) {
			Link::fail('noCustomerEmail');
			return;
		}

		Link::model()->beginTransaction();

			// La ferme écrit à son client, comme pour la confirmation de paiement juste
			// après : sans structure ni nom d'expéditeur, le message partait signé du site
			// alors qu'il vient de la ferme, et le client ne pouvait pas y répondre.
			// Un message par adresse, pour qu'aucun destinataire ne voie les autres.
			foreach($customerEmails as $customerEmail) {

				new \mail\SendLib()
					->setTo($customerEmail)
					->setStructure($eStructure)
					->setCustomer($eCustomer)
					->setReplyTo($eStructure['legalEmail'])
					->setFromName($eStructure['name'])
					->setContent(...LinkUi::sentLinkToClient($eLink))
					->send();

			}

			Link::model()->update($eLink, ['sentToClientAt' => new \Sql('NOW()')]);

		Link::model()->commit();

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		Link::model()
			->whereCustomer($eCustomerFrom)
			->whereStructure($eCustomerFrom['structure'])
			->update(['customer' => $eCustomerTo]);

	}

	public static function deleteWalletByCustomer(\selling\Customer $eCustomer): void {

		$cLink = Link::model()
			->select(Link::getSelection())
			->whereCustomer($eCustomer)
			->whereSource(Link::WALLET)
			->whereStatus(Link::ACTIVE)
			->getCollection();

		Link::model()->beginTransaction();

			foreach($cLink as $eLink) {
				self::delete($eLink);
			}

		Link::model()->commit();
	}

	// Désactive les liens de paiement en attente de règlement
	public static function deleteByElement(\selling\Invoice|\selling\Sale $eElement): void {

		$eElement->expects(['structure']);

		$cLink = Link::model()
			->select(Link::getSelection())
			->whereInvoice($eElement, if: $eElement instanceof \selling\Invoice)
			->whereSale($eElement, if: $eElement instanceof \selling\Sale)
			->whereStatus(Link::ACTIVE)
			->getCollection();

		if($cLink->empty()) {
			return;
		}

		foreach($cLink as $eLink) {

			self::delete($eLink);

		}

	}

	/**
	 * Retire les liens d'une vente ou d'une facture qui demandent plus que ce qui reste à payer, après un règlement
	 * que la structure enregistre elle-même : formulaire des règlements, « Marquer payé », API, rapprochement
	 * bancaire, cahier de caisse. Un règlement partiel suffit, le lien demandant toujours le montant qu'il portait à
	 * sa création. Le webhook d'un lien ne l'appelle pas : il règle la pièce pendant que son lien est encore actif.
	 *
	 * Le retrait part après le commit, d'où le reste dû relu en base : Stripe et SumUp ne sont pas appelés sous le
	 * verrou des règlements, et leur refus n'annule pas le règlement écrit. Le lien reste alors actif, et un
	 * paiement qui arrive encore par lui s'enregistre sur la pièce (`stripe\LinkLib::getForWebhook()`).
	 *
	 * Un rappel après commit n'attend que la transaction de son serveur (`ModuleModel::afterCommit()`), et une base de structure
	 * n'est pas tenue d'être sur le serveur de la base commune : l'appelant dont la transaction est ouverte sur un
	 * modèle d'une base de structure passe ce modèle en $mModule. Le retrait attend alors son commit, puis celui
	 * de la base commune.
	 */
	public static function deleteOverpaidByElement(\selling\Invoice|\selling\Sale $eElement, \ModuleModel $mModule = new LinkModel()): void {

		$isInvoice = ($eElement instanceof \selling\Invoice);

		// Un geste qui règle plusieurs fois la même pièce dans sa transaction ne la relit qu'une fois
		$key = 'payment\LinkLib::deleteOverpaidByElement '.($isInvoice ? 'invoice' : 'sale').' #'.$eElement['id'];

		$mModule->afterCommit($key, fn() => Link::model()->afterCommit($key, function() use($eElement, $isInvoice) {

			$cLink = Link::model()
				->select(Link::getSelection())
				->whereInvoice($eElement, if: $isInvoice)
				->whereSale($eElement, if: $isInvoice === FALSE)
				->whereStatus(Link::ACTIVE)
				->getCollection();

			if($cLink->empty()) {
				return;
			}

			$eElementPaid = $isInvoice ?
				\selling\Invoice::model()
					->select(['netPriceIncludingVat', 'paymentAmount'])
					->whereId($eElement)
					->get() :
				\selling\Sale::model()
					->select(['priceIncludingVat', 'paymentAmount'])
					->whereId($eElement)
					->get();

			if($eElementPaid->empty()) {
				return;
			}

			$owed = PaymentTransactionLib::getOwedByElement($eElementPaid);

			foreach($cLink as $eLink) {

				if(round($eLink['amountIncludingVat'], 2) <= $owed) {
					continue;
				}

				// Un appel qui lève depuis ce rappel ferait lever le commit, déjà fait, de l'appelant
				try {
					self::delete($eLink);
				}
				catch(\Throwable $exception) {
					trigger_error('Payment link #'.$eLink['id'].' still active on '.$eLink['partner'].' after a payment recorded on '.$eLink['source'].' #'.$eElement['id'].': '.$exception->getMessage(), E_USER_WARNING);
				}

			}

		}));

	}

	public static function delete(Link $e): void {
		self::deactivate($e, Link::INACTIVE);
	}

	public static function expire(Link $e): void {

		Link::model()->update($e, ['status' => Link::EXPIRED]);

		try {

			PartnerLib::deactivateLink($e, $e['partner']);

		}
		catch(\Exception $exception) {
			trigger_error('Payment link #'.$e['id'].' expired but still active on '.$e['partner'].': '.$exception->getMessage(), E_USER_WARNING);
		}

	}

	public static function expireAll(): void {

		$cLink = Link::model()
			->select(['id', 'structure', 'partner', 'paymentLinkId', 'checkoutId'])
			->whereStatus(Link::ACTIVE)
			->whereValidUntil('<', \Clock::date())
			->getCollection();

		foreach($cLink as $eLink) {
			self::expire($eLink);
		}

	}

	/**
	 * Le lien se désactive chez nous et chez son prestataire ensemble, sauf quand le prestataire reporte son retrait
	 * après le commit le plus extérieur, comme SumUp. Une erreur du prestataire, autre que le refus
	 * de la connexion (`deactivatePartner()`), laisse le lien dans son statut des deux côtés. Sous la transaction d'un
	 * appelant, le statut se rétablit au lieu d'un retour arrière, qui emporterait aussi ce que l'appelant a écrit
	 * (`rollBack()`, `framework/core/Module.php`).
	 */
	private static function deactivate(Link $e, string $status): void {

		$e->expects(['status']);

		$statusBefore = $e['status'];
		$isolated = (Link::model()->inTransaction() === FALSE);

		Link::model()->beginTransaction();

		try {

			Link::model()->update($e, ['status' => $status]);

			self::deactivatePartner($e);

		}
		catch(\Throwable $exception) {

			if($isolated) {
				Link::model()->rollBack();
				throw $exception;
			} else {
				Link::model()->update($e, ['status' => $statusBefore]);
				Link::model()->commit();
				throw $exception;
			}

		}

		Link::model()->commit();

	}

	private static function deactivatePartner(Link $e): void {

		try {
			PartnerLib::deactivateLink($e, $e['partner']);
		}
		catch(PartnerException $exception) {

			// Le refus marqué par la connexion est validé avec cette transaction, et le lien se retire quand même
			if(PartnerLib::isRefusal($exception, $e['partner']) === FALSE) {
				throw $exception;
			}

		}

	}

	/**
	 * Les liens SumUp d'une structure qui perd sa connexion, ou change de marchand, ne sont plus payables. Rien
	 * n'est demandé à SumUp : le jeton est retiré ou celui d'un autre marchand, et l'appel peut venir du milieu
	 * d'un import. Une page de paiement encore ouverte expire seule chez SumUp en 30 minutes.
	 */
	public static function deactivateSumupByStructure(\structure\Structure $eStructure): void {

		// Écriture de masse, d'où le tableau de valeurs : aucune règle du Lib ne porte sur un lien désactivé
		Link::model()
			->whereStructure($eStructure)
			->wherePartner(Link::SUMUP)
			->whereStatus(Link::ACTIVE)
			->update(['status' => Link::INACTIVE]);

		// Ce que les prestataires gardent des connexions est oublié pour toutes les structures, celle-ci comprise
		PartnerLib::clearCache();

	}

	public static function createForWallet(\selling\Customer $eCustomer, float $amount, ?string $redirect): Link {

		self::deleteWalletByCustomer($eCustomer);

		$eLink = new \payment\Link([
			'source' => \payment\Link::WALLET,
			'partner' => self::getWalletPartner($eCustomer['structure']),
			'customer' => $eCustomer,
			'amountIncludingVat' => $amount,
			'validUntil' => new \Sql('NOW() + INTERVAL '.self::WALLET_HOURS.' HOUR'),
			'redirectUrl' => $redirect
		]);

		self::create($eLink);

		return $eLink;

	}

	public static function create(Link $e): void {

		$e->expects([
			'source',
			'partner',
			'amountIncludingVat'
		]);

		switch($e['source']) {

			case Link::INVOICE :
				// La finale soldée d'un abonnement n'attend plus rien, le client paierait ce que ses avoirs couvrent
				$e['invoice']->validate('acceptPaymentLink', 'acceptUpdatePaymentUnsettled');
				$e['structure'] = $e['invoice']['structure'];
				$e['customer'] = $e['invoice']['customer'];
				break;

			case Link::SALE :
				$e['sale']->validate('acceptPaymentLink');
				$e['structure'] = $e['sale']['structure'];
				$e['customer'] = $e['sale']['customer'];
				break;

			case Link::WALLET :
				$e['customer']->validate('acceptWallet');
				$e['structure'] = $e['customer']['structure'];
				break;

			default :
				throw new \UnsupportedException();

		}

		match($e['partner']) {
			// Un refus de Stripe se marque de nouveau sur la connexion, hors de la transaction que `createStripe()` défait
			Link::STRIPE => PartnerLib::keepRefusal($e['structure'], Link::STRIPE, fn() => self::createStripe($e)),
			Link::SUMUP => self::createSumup($e),
		};

	}

	// SumUp n'ouvre sa page qu'à la visite du client (`\sumup\PartnerLib::createLink()`) : le lien se crée sans rien demander au prestataire
	private static function createSumup(Link $e): void {

		if(PartnerLib::isPayable($e['structure'], Link::SUMUP) === FALSE) {
			throw new \FailAction('payment\Link::disabled');
		}

		Link::model()->beginTransaction();

			parent::create($e);

			$e['url'] = PartnerLib::createLink($e, $e->getElementName(), Link::SUMUP)['url'];

			self::update($e, ['url']);

		Link::model()->commit();

	}

	/**
	 * Le lien se crée sur la connexion de la structure : une recharge de cagnotte quand Stripe est le prestataire de la
	 * cagnotte (R-29), une place de formation sur celle du réseau, qui encaisse quand elle accepte les paiements
	 * (`DateEnrollmentSaleLib::acceptOnlinePayment()`, par `PartnerLib::isPayable()`). La page de
	 * paiement nomme une place par sa formation et sa date (`DateEnrollmentSaleUi::getStripeName()`), tout autre lien
	 * par son élément.
	 */
	private static function createStripe(Link $e): void {

		$eDateEnrollmentSale = ($e['source'] === Link::SALE) ? DateEnrollmentSaleLib::getForPublic($e['sale']) : new DateEnrollmentSale();

		if($e['source'] === Link::WALLET) {
			$payable = (self::getWalletPartner($e['structure']) === Link::STRIPE);
		} else {
			$payable = PartnerLib::isPayable($e['structure'], Link::STRIPE);
		}

		$name = $eDateEnrollmentSale->notEmpty() ? DateEnrollmentSaleUi::getStripeName($eDateEnrollmentSale['dateEnrollment']['date']) : $e->getElementName();

		if($payable === FALSE) {
			throw new \FailAction('payment\Link::disabled');
		}

		// Toute exception ferme l'étage de la transaction avant de repartir : un appelant qui l'attrape
		// (`DateEnrollmentSaleLib::getPaymentUrl()`) écrirait sinon la suite de sa requête dans une
		// transaction que rien ne valide, jusqu'à l'avertissement qui dit l'échec. Sous la transaction
		// d'un appelant, le lien ne s'isole pas : le cadriciel n'a pas de point de sauvegarde, et le
		// retour arrière emporterait aussi ce que l'appelant a écrit (`rollBack()`, `framework/core/Module.php`).
		$isolated = (Link::model()->inTransaction() === FALSE);

		Link::model()->beginTransaction();

		try {

			parent::create($e);

			$paymentLink = PartnerLib::createLink($e, $name, Link::STRIPE);

			if($paymentLink !== NULL) {

				$e->merge([
					'paymentLinkId' => $paymentLink['id'],
					'url' => $paymentLink['url']
				]);

				self::update($e, ['paymentLinkId', 'url']);

			}

		}
		catch(\Throwable $exception) {

			$refused = PartnerLib::isRefusal($exception, Link::STRIPE);

			if($isolated === FALSE) {

				// Le lien écrit sans adresse de Stripe se retire, comme le défait le rollBack() d'une transaction
				// isolée : validé par l'appelant, il resterait le lien actif de la vente (`DateEnrollmentSaleLib::getActiveLink()`).
				// `parent::delete()` et non `self::delete()`, qui désactive un lien que Stripe connait
				if($e->exists()) {
					parent::delete($e);
				}

				// Rend son étage à l'appelant sans rien valider : commit() ne s'adresse à la base qu'au dernier,
				// et le refus marqué par le prestataire sur sa connexion reste dans la transaction de l'appelant
				Link::model()->commit();

				if($refused) {
					throw new \FailAction('payment\Link::disabled');
				}

				throw $exception;

			}

			Link::model()->rollBack();

			// Le refus marqué par le prestataire vient d'être annulé avec la transaction : il se marque de nouveau, hors d'elle
			if($refused) {
				PartnerLib::lose($e['structure'], Link::STRIPE);
				throw new \FailAction('payment\Link::disabled');
			}

			throw $exception;

		}

		Link::model()->commit();

	}

	public static function getByElement(\selling\Invoice|\selling\Sale|\invoicing\Invoicing $eElement): \Collection {

		if($eElement instanceof \invoicing\Invoicing) {
			$eStructure = \structure\Structure::getConnected();
		} else {
			$eStructure = $eElement['structure'];
		}
		return Link::model()
			->select(Link::getSelection())
			->whereStructure($eStructure)
			->whereSale($eElement, if: $eElement instanceof \selling\Sale)
			->whereInvoice($eElement, if: $eElement instanceof \selling\Invoice)
			->whereInvoicing($eElement, if: $eElement instanceof \invoicing\Invoicing)
			->whereStatus('IN', [Link::ACTIVE, Link::PAID])
			->where(new \Sql('validUntil > CURDATE()'))
			->getCollection();

	}

	public static function paymentSucceed(Link $eLink, Payment $ePayment) {

		switch($eLink['source']) {

			case Link::SALE :
			case Link::INVOICE :
				$eElement = $eLink->getElement();
				// Le statut de la place avant que le paiement ne la confirme, pour l'e-mail au réseau après le commit (`getStructureEmail()`)
				if($eLink['source'] === Link::SALE) {
					$eLink['eDateEnrollmentOld'] = DateEnrollmentSaleLib::getDateEnrollmentBySale($eElement);
				}
				// Le prestataire a encaissé ce montant, à cette date, par ce moyen : le modifier à la main ferait mentir la vente
				$ePayment['updatable'] = FALSE;

				if(
					$eElement instanceof \selling\Invoice and
					$eElement['invoicing']->notEmpty()
				) {

					// Le lien survit à l'envoi de sa facture à la plateforme agréée, qui porte ensuite ses règlements par sa facture
					// électronique (`PaymentTransactionLib::associateInvoicing()`) : le paiement l'y rejoint et s'y déclare encaissé
					// (fr:212), comme le remboursement d'un abonnement (`\pass\PassLib::refundOverpaid()`)
					$eInvoicing = \invoicing\InvoicingLib::getById($eElement['invoicing']);

					$ePayment['invoicing'] = $eInvoicing;
					$ePayment['invoice'] = $eElement;
					PaymentTransactionLib::addCollection($eInvoicing, new \Collection([$ePayment]), collected: TRUE);

					\invoicing\EventLib::addCashEventByPaymentWithoutFail($ePayment, $eInvoicing);

				} else {
					PaymentTransactionLib::addCollection($eElement, new \Collection([$ePayment]), collected: TRUE);
				}
				\selling\HistoryLib::createByElement($eElement, 'shop-payment-link-succeeded', match($eLink['partner']) {
					Link::STRIPE => 'Stripe event #'.$ePayment['externalId'],
					Link::SUMUP => 'SumUp transaction #'.$ePayment['externalId'],
				});
				break;

			case Link::WALLET :
				$eWallet = new Wallet([
					'source' => Wallet::IN_PAYMENT,
					'amount' => $ePayment['amountIncludingVat'],
					'structure' => $eLink['structure'],
					'customer' => $eLink['customer'],
					'payment' => $ePayment,
					'createdBy' => $eLink['customer']['user']
				]);

				\payment\WalletLib::create($eWallet);
				break;

		}

	}

	/**
	 * L'e-mail à la structure d'une vente ou d'une facture réglée par un lien, après le commit : celui
	 * d'une place quand la vente vient de la régler (`DateEnrollmentSaleLib::getPaidBySale()`), sinon
	 * celui d'un paiement ordinaire. `postPaymentSucceed()` envoie ce contenu tel quel. Une place que
	 * le paiement confirme dit si elle était annulée (`eDateEnrollmentOld`, lu par `paymentSucceed()`),
	 * et si elle a été prise au-delà des places de la date.
	 */
	public static function getStructureEmail(Link $eLink): array {

		if($eLink['source'] === Link::SALE) {

			$eDateEnrollment = DateEnrollmentSaleLib::getPaidBySale($eLink['sale']);

			if($eDateEnrollment->notEmpty()) {

				$eDateEnrollmentOld = $eLink['eDateEnrollmentOld'];

				// Une personne retirée par l'équipe qui paie revient à confirmer, l'e-mail ne la dit pas confirmée
				$confirmed = ($eDateEnrollment['status'] === \learning\DateEnrollment::CONFIRMED);

				$reactivated = (
					$confirmed and
					$eDateEnrollmentOld['status'] === \learning\DateEnrollment::CANCELED
				);

				\learning\DateEnrollmentLib::fillCounts(new \Collection([$eDateEnrollment['date']]));

				$over = (
					$confirmed and
					$eDateEnrollmentOld->isTaken() === FALSE and
					$eDateEnrollment['date']->isOverbooked()
				);

				return DateEnrollmentSaleUi::getPaidCommunityMail($eDateEnrollment, $eLink, $reactivated, $over);

			}

		}

		return LinkUi::getPaymentReceivedEmail($eLink);

	}

	public static function postPaymentSucceed(Link $eLink) {

		NotificationLib::paymentSucceeded($eLink);

		switch($eLink['source']) {

			case Link::SALE :
			case Link::INVOICE :
				$eElement = $eLink->getElement();
				$eStructure = $eElement['structure'];
				$eCustomer = $eElement['customer'];

				self::deleteByElement($eElement);

				new \mail\SendLib()
					->setTo($eStructure['legalEmail'])
					->setContent(...self::getStructureEmail($eLink))
					->send();

				// La place d'une formation a son accusé, parti avec le paiement (`DateEnrollmentLib::synchronizePaid()`)
				$isLearning = (
					$eLink['source'] === Link::SALE and
					DateEnrollmentSaleLib::isDateEnrollmentSale($eElement)
				);

				if($isLearning) {
					DateEnrollmentSaleLib::postPaymentSucceed($eElement);
				}

				if($isLearning === FALSE) {

					// Un message par adresse, pour qu'aucun destinataire ne voie les autres
					foreach($eCustomer->getDocumentEmails(\selling\Pdf::INVOICE) as $customerEmail) {

						new \mail\SendLib()
							->setTo($customerEmail)
							->setStructure($eStructure)
							->setCustomer($eCustomer)
							->setReplyTo($eStructure['legalEmail'])
							->setFromName($eStructure['name'])
							->setContent(...LinkUi::getPaymentConfirmationEmail($eLink))
							->send();

					}

				}

				break;

			case Link::WALLET :

				$eCustomer = $eLink['customer'];
				$eStructure = $eCustomer['structure'];

				new \mail\SendLib()
					->setTo($eStructure['legalEmail'])
					->setContent(...LinkUi::getWalletRefillEmail($eLink))
					->send();

				// Un message par adresse, pour qu'aucun destinataire ne voie les autres
				foreach($eCustomer->getDocumentEmails(\selling\Pdf::INVOICE) as $customerEmail) {

					new \mail\SendLib()
						->setTo($customerEmail)
						->setStructure($eStructure)
						->setCustomer($eCustomer)
						->setReplyTo($eStructure['legalEmail'])
						->setFromName($eStructure['name'])
						->setContent(...LinkUi::getWalletRefillConfirmationEmail($eLink))
						->send();

				}

				break;

		}

	}

}
