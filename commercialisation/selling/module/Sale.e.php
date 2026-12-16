<?php
namespace selling;

class Sale extends SaleElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'customer' => CustomerElement::getSelection(),
			'shop' => \shop\ShopElement::getSelection() + [
				'structure' => ['name', 'legalEmail', 'type']
			],
			'shopDate' => \shop\Date::getSelection(),
			'shopPoint' => ['type', 'name'],
			'structure' => \structure\StructureElement::getSelection(),
			'price' => fn($e) => match($e['taxes']) {
				Sale::EXCLUDING => $e['priceExcludingVat'],
				Sale::INCLUDING => $e['priceIncludingVat'],
			},
			'invoice' => InvoiceElement::getSelection() + [
				'cPayment' => \payment\PaymentTransactionLib::delegateByFinalInvoice(),
				'invoicing?' => fn($e) => \invoicing\InvoicingLib::delegate($e, 'invoicing'),
			],
			'compositionOf' => ['name', 'additional'],
			'marketParent' => [
				'customer' => ['type', 'name'],
				'closed', 'profile', 'preparationStatus'
			],
			'paymentStatus',
			'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
			'credited' => SaleLib::delegateCredited(),
			'cCatalog?' => fn($e) => fn() => \catalog\CatalogLib::askCollection($e['catalogs'], $e['structure']),
		];

	}

	public static function validateBatch(\Collection $cSale): void {

		if($cSale->empty()) {
			throw new \FailAction('selling\Sale::sales.check');
		}

		// Les routes de lot bornent ce qui est posté (un moyen de paiement) à la structure de la première vente.
		$eStructure = $cSale->first()['structure'];

		foreach($cSale as $eSale) {

			if($eSale['structure']->is($eStructure) === FALSE) {
				throw new \NotExpectedAction('Different structures');
			}

		}

	}

	public function getReferenceDate(): string {
		return $this['deliveredAt'];
	}

	public function isSale(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::SALE;

	}

	/** La vente d'une livraison d'abonnement, que seul `pass\DeliveryLib` passe à Livré ou en fait sortir. */
	public function isPass(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::PASS;

	}

	/**
	 * La vente porte un abonnement : sa souscription, ou l'avoir qui rend des livraisons annulées
	 * (`\pass\PassLib::refund()`). Ni l'une ni l'autre ne se change par les routes de la vente : seul le package
	 * de l'abonnement les écrit, et le prix, le client ou l'état changés défairaient ce que ses livraisons et ses
	 * factures ont compté.
	 */
	public function hasPass(): bool {

		$this->expects(['pass']);

		return $this['pass']->notEmpty();

	}

	/**
	 * La vente de la souscription d'un abonnement. L'avoir de ses livraisons porte aussi l'abonnement, mais il n'est ni
	 * réglé par échéances ni facturé au règlement.
	 */
	public function isPassSubscription(): bool {

		$this->expects(['pass', 'duplicateOf']);

		return (
			$this['pass']->notEmpty() and
			$this['duplicateOf']->empty()
		);

	}

	// L'avoir de livraisons annulées d'un abonnement (`\pass\PassLib::refund()`), qui corrige la vente de sa souscription
	public function isPassCreditNote(): bool {

		$this->expects(['pass', 'duplicateOf']);

		return (
			$this['pass']->notEmpty() and
			$this['duplicateOf']->notEmpty()
		);

	}

	/**
	 * Le montant réglé que la vente accepte. Une souscription d'abonnement est réglée pour son montant entier, ou pour la
	 * somme de ses premières échéances (`\pass\PaymentLib::acceptPaidAmount()`) : chaque règlement payé reçoit sa facture
	 * (`\pass\PassLib::invoiceOnPayment()`), et un règlement qui n'en couvrirait aucune resterait sans facture alors que
	 * sa TVA est exigible à l'encaissement (CGI, art. 269, 2, a). Chaque voie qui écrit un règlement lit cette garde
	 * (`\payment\PaymentTransactionLib`, `\cash\TransactionLib::reconciliateWithElement()`), en amont quand le
	 * prestataire encaisse.
	 */
	public function acceptPaidAmount(float $amount): bool {

		$this->expects(['pass', 'duplicateOf', 'priceIncludingVat']);

		if($this['pass']->empty()) {
			return TRUE;
		}

		// L'avoir d'une livraison annulée (`\pass\PassLib::refund()`) ne rend pas plus que son montant
		if($this->isPassSubscription() === FALSE) {
			return \pass\PaymentLib::acceptCreditNoteAmount($this, $amount);
		}

		return \pass\PaymentLib::acceptPaidAmount($this, $amount);

	}

	public function isPurchase(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::PURCHASE;

	}

	public function isMarket(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::MARKET;

	}

	public function isMarketSale(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::SALE_MARKET;

	}

	/**
	 * L'heure de la transaction d'une vente de caisse. Celle d'un appareil porte l'heure de son paiement (`soldAt`),
	 * qu'elle scelle et que son ticket imprime, à côté de l'heure où elle a été commencée, qui la nomme
	 * (`createdAt`). Une vente faite en ligne ne connait que sa création.
	 */
	public function getSoldAt(): string {

		$this->expects(['marketDevice', 'soldAt', 'createdAt']);

		return $this['marketDevice']->empty() ? $this['createdAt'] : $this['soldAt'];

	}

	public function isImported(): bool {

		$this->expects(['imported']);

		return $this['imported'];

	}

	public function getAccountingCustomer(): Customer {

		$this->expects(['customer']);

		if($this->isMarketSale()) {

			$this->expects(['marketParent']);

			if($this['customer']->empty()) {
				return $this['marketParent']['customer'];
			}

		}

		return $this['customer'];

	}

	public function hasSuccessfulPayment(): bool {

		return in_array($this['paymentStatus'], [Sale::OVERPAID, Sale::PARTIAL_PAID, Sale::PAID]);

	}

	public function isComposition(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::COMPOSITION;

	}

	public function isShared(): bool {

		$this->expects(['profile']);

		return $this['profile'] === Sale::SHARED;

	}

	/**
	 * Le régime sous lequel la commande a été passée, celui d'une boutique collective ou celui d'une
	 * boutique personnelle.
	 *
	 * `shopShared` ne suffit pas à le dire : `\shop\SaleLib::createSharedByShop()` ne le pose pas sur
	 * la vente mère, qui vaut donc FALSE alors que son profil la dit collective (2 216 lignes au
	 * 20/09/2026).
	 */
	public function isSharedRegime(): bool {

		$this->expects(['profile', 'shopShared']);

		return ($this['profile'] === Sale::SHARED or $this['shopShared'] === TRUE);

	}

	/**
	 * La commande a été passée sous le régime qu'a aujourd'hui sa boutique.
	 *
	 * Une boutique change de régime sans emporter ses commandes : celles d'avant restent préparées,
	 * livrées et facturées comme elles l'étaient, mais leur client ne les modifie plus, les deux
	 * modèles ne se mélangeant pas sur une même livraison.
	 */
	public function hasShopRegime(): bool {

		$this->expects(['shop' => ['shared']]);

		return ($this->isSharedRegime() === $this['shop']['shared']);

	}

	public function acceptSendTicket(): bool {

		$this->expects(['profile', 'price', 'preparationStatus', 'marketDevice', 'duplicateOf']);

		return (
			$this->isMarketSale() and
			$this['preparationStatus'] === Sale::DELIVERED and
			$this->isMarketDeviceCorrection() === FALSE
		);

	}

	/** L'avoir qu'un poste de caisse a envoyé pour corriger sa vente, le seul qui porte à la fois son poste et son origine. */
	public function isMarketDeviceCorrection(): bool {

		$this->expects(['marketDevice', 'duplicateOf']);

		return (
			$this['marketDevice']->notEmpty() and
			$this['duplicateOf']->notEmpty()
		);

	}

	public function getDeliveryAddress(string $type = 'text', \structure\Structure $eStructure = new \structure\Structure()): ?string {

		if($this->hasDeliveryAddress() === FALSE) {
			return NULL;
		}

		$address = $this['deliveryStreet1']."\n";
		if($this['deliveryStreet2'] !== NULL) {
			$address .= $this['deliveryStreet2']."\n";
		}
		$address .= $this['deliveryPostcode'].' '.$this['deliveryCity'];

		if(
			$this['deliveryCountry']->notEmpty() and
			($eStructure->empty() or $this['deliveryCountry']->is($eStructure['legalCountry']) === FALSE)
		) {
			$address .= "\n".\user\Country::ask($this['deliveryCountry'])['name'];
		}

		return ($type === 'text') ? $address : \util\TextUi::multiline($address);

	}

	public function getDeliveryAddressLink(): ?string {

		if($this->hasDeliveryAddress() === FALSE) {
			return NULL;
		}

		return 'https://www.google.fr/maps/place/'.str_replace('%0A', ',', urlencode($this->getDeliveryAddress())).'/';

	}

	public function hasAllAccounts(): bool {

		$this->expects(['cItem']);

		// Vérifie si tous les items ont un numéro de compte
		foreach($this['cItem'] as $eItem) {

			if($eItem->hasAccountNumber() === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function hasDeliveryAddress(): bool {
		return ($this['deliveryCity'] !== NULL);
	}

	public function emptyDeliveryAddress(&$properties = []): void {

		$this->merge([
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'deliveryCountry' => NULL,
		]);

		$properties = array_merge($properties, ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry']);

	}

	public static function calculateDiscount(float $amount, int $discount): float {
		return round($amount * $discount / 100, 2);
	}

	public function canRead(): bool {

		$this->expects(['structure', 'shop', 'shopShared']);

		if($this['structure']->canSelling()) {
			return TRUE;
		}

		if(
			$this['shop']->notEmpty() and
			$this['shopShared']
		) {

			return (
				$this['shop']->canRead() and
				\shop\ShareLib::match($this['shop'], $this['structure'])
			);

		}

		return FALSE;

	}

	/**
	 * Le commentaire interne ne sort pas de la structure qui tient la vente : l'animateur d'une
	 * boutique partagée lit la vente d'un partenaire (canRead()), pas ce que celui-ci y note pour lui.
	 */
	public function canReadComment(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	public function canDownload(): bool {

		$this->expects(['structure', 'shop', 'shopShared']);

		if($this['structure']->canManage()) {
			return TRUE;
		}

		return (
			$this['shop']->notEmpty() and
			$this['shopShared'] and
			$this['shop']['structure']->canManage()
		);

	}

	public function canWrite(): bool {
		return $this->canWriteBy(\user\ConnectionLib::getOnline());
	}

	public function canWriteBy(\user\User $eUser): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSellingBy($eUser);

	}

	/**
	 * Une vente d'une ferme école ne s'écrit pas : elle est fabriquée par agrégation, pas saisie.
	 *
	 * ⚠️ C'est un `accept*` et non un `can*`, et le partage n'est pas cosmétique : le produit n'a
	 * **pas** de droit de lecture seule sur les ventes — `canWrite()` rend `canSelling()`, celui-là
	 * même qui ouvre la lecture. Une règle rangée dans un `can*` fermerait donc la consultation en
	 * même temps que l'écriture. La condition est l'état de l'élément, pas le rôle du lecteur, et
	 * `ModuleApi` n'appelle que les `accept*` (`framework/core/Api.php:446`).
	 *
	 * `acceptUpdate()` et `acceptDelete()` en héritent, donc `ModulePage` refuse aussi.
	 */
	public function acceptWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->acceptWrite();

	}

	public function canDocument(string $type): bool {

		$this->expects(['structure']);

		return match($type) {
			Pdf::DELIVERY_NOTE => $this['structure']->canSelling(),
			default => $this['structure']->canManage()
		};

	}

	public function canManage(): bool {
		return $this->canManageBy(\user\ConnectionLib::getOnline());
	}

	public function canManageBy(\user\User $eUser): bool {

		$this->expects(['structure']);
		return $this['structure']->canManageBy($eUser);

	}

	public function canBasket(\shop\Shop $eShop, \shop\Date $eDate, Customer $eCustomer): bool {

		// Le bureau et les producteurs d'une AMAP voient sa boutique (`Shop::canCustomerRead()`), seul un adhérent y commande.
		// Sans le type, `isAmap()` lirait une clé absente et rendrait faux : la garde tomberait ouverte.
		$eShop->expects(['structure' => ['type']]);

		if(
			$eShop['structure']->isAmap() and
			$eShop->acceptAmapCustomer($eCustomer) === FALSE
		) {
			return FALSE;
		}

		if($this->empty()) {

			if($eDate['deliveryDate'] === NULL) {
				return TRUE;
			} else {

				if($eShop['openingFrequencySeveral']) {
					return TRUE;
				} else {
					return \shop\SaleLib::existsCurrentSaleForDate($eShop, $eDate, $eCustomer) === FALSE;
				}

			}

		} else {

			return (
				($eShop['anonymous'] and \user\ConnectionLib::getOnline()->empty()) or
				(
					$eShop->notEmpty() and
					$this['preparationStatus'] === Sale::BASKET
				)
			);

		}

	}

	public function acceptCreate(): bool {
		return (
			$this['structure']['isLegal'] and
			$this['structure']->isVatAccountingConfigured()
		);
	}

	public function canUpdate(): bool {

		$this->expects(['preparationStatus']);

		return (
			$this->canWrite() and
			$this->isMarketSale() === FALSE and
			$this->isShared() === FALSE
		);

	}

	public function canUpdatePreparationStatus(): bool {

		return $this->canWrite();

	}

	/**
	 * Une vente qui porte un règlement en cagnotte, payé ou non, garde son client : le changement se reporte sur tous
	 * ses règlements, et la cagnotte de l'un serait débitée ou recréditée pour l'achat de l'autre.
	 */
	public function acceptUpdateCustomer(): bool {
		return (
			$this->isComposition() === FALSE and
			$this->isPass() === FALSE and
			$this->hasPass() === FALSE and
			$this->isShared() === FALSE and
			$this['closed'] === FALSE and
			$this['shopShared'] === FALSE and
			$this['invoice']->empty() and
			$this->isOnlineRefundSent() === FALSE and
			$this->hasWalletPayment() === FALSE and
			// La cagnotte qui a reçu le trop-perçu est celle de ce client
			$this['overpaidAllocation'] !== Sale::WALLET and
			$this->isBasketOpen() === FALSE
		);
	}

	public function hasWalletPayment(): bool {

		$this->expects(['cPayment']);

		return $this['cPayment']->contains(fn(\payment\Payment $ePayment) => $ePayment['method']['fqn'] === \payment\MethodLib::WALLET);

	}

	public function hasWalletPaymentPaid(): bool {

		$this->expects(['cPayment']);

		return $this['cPayment']->contains(fn(\payment\Payment $ePayment) => (
			$ePayment['method']['fqn'] === \payment\MethodLib::WALLET and
			$ePayment['status'] === \payment\Payment::PAID
		));

	}

	public function canUpdateCustomer(): bool {

		return $this->canWrite();

	}

	public function acceptCatalog(): bool {

		return $this->isMarket();

	}

	public function acceptSecuring(): bool {

		return (
			$this['secured'] === FALSE and
			$this['type'] === Sale::PRIVATE
		);

	}

	public function acceptMarketSaleUpdate(): bool {

		return (
			$this->isMarketSale() and
			$this['closed'] === FALSE and
			$this['preparationStatus'] === Sale::DRAFT
		);

	}

	public function canUpdatePayment(): bool {
		return $this->canUpdate();
	}

	/**
	 * La souscription d'un abonnement réglé par la cagnotte ne reçoit que les débits de ses livraisons faites
	 * (`\pass\PassLib::debitWallet()`), qui n'écrivent ni par le formulaire des règlements ni par l'API : un règlement noté
	 * à la main ferait régler deux fois une part, ou laisserait un trop-perçu que la résiliation, sans avoir, ne rend pas.
	 * Les autres ventes, l'avoir d'un abonnement compris, en reçoivent. L'étape `passWallet` de `\payment\Payment` le
	 * refuse par cette méthode. Hors de `acceptUpdatePayment()`, que des ventes lues sans leur abonnement appellent aussi
	 * (AMAP, marché, caisse) : les écrans d'une vente l'ajoutent à ce geste, après `\pass\PaymentLib::fillPaymentMode()`
	 * ou `\pass\PassLib::fillBySales()`, qui lisent le mode de règlement des offres en une fois pour toute la liste.
	 */
	public function acceptManualPayment(): bool {
		return ($this->isPassWallet() === FALSE);
	}

	/** La vente de la souscription d'un abonnement réglé par la cagnotte. */
	public function isPassWallet(): bool {

		$this->expects(['pass']);

		if($this['pass']->empty()) {
			return FALSE;
		}

		$this['pass']->expects(['offer' => ['paymentMode']]);

		return $this['pass']['offer']->isWallet();

	}

	public function acceptUpdatePayment(): bool {

		$this->expects(['cPayment', 'invoice']);

		return (
			$this->isSale() and
			$this['preparationStatus'] !== Sale::CANCELED and
			$this['closed'] === FALSE and
			$this['invoice']->empty() and
			$this->isOnlineRefundSent() === FALSE and
			$this->isBasketOpen() === FALSE
		);

	}

	public function acceptPaymentLink(): bool {

		return (
			$this['shop']->empty() and
			$this->acceptPaymentLinkState() and
			\payment\LinkLib::getPartners($this['structure']) !== []
		);

	}

	/**
	 * Le panneau s'ouvre aussi sur une vente de boutique, pour dire pourquoi aucun lien ne s'y crée, et sur
	 * une connexion à refaire pour créer des liens, pour proposer de la refaire.
	 */
	public function acceptDisplayPaymentLink(): bool {

		return (
			$this->acceptPaymentLinkState() and
			(
				\payment\LinkLib::getPartners($this['structure']) !== [] or
				\payment\LinkLib::acceptReconnect($this['structure'])
			)
		);

	}

	/**
	 * Encaisser au TPE ce qui reste dû : le règlement passe par le TPE, et il reste quelque chose à encaisser.
	 */
	public function acceptTerminalCheckout(): bool {
		return (
			$this->acceptTerminalPayment() and
			\payment\PaymentTransactionLib::getOwedByElement($this) > 0.0
		);
	}

	/**
	 * Ce qui a été payé au-delà du prix, NULL sans trop-perçu. Une vente sans article n'a rien à encaisser
	 * (`PaymentTransactionLib::getOwedByElement()`) : tout ce qu'elle a reçu est perçu en trop.
	 */
	public function getOverpaid(): ?float {

		$this->expects(['priceIncludingVat', 'paymentAmount']);

		$overpaid = -\payment\PaymentTransactionLib::getOwedByElement($this);

		return ($overpaid > 0.0) ? $overpaid : NULL;

	}

	/**
	 * Choisir ce que devient le trop-perçu (`\payment\OverpaidLib`) ne vaut que pour une vente ordinaire : la vente
	 * d'un abonnement a son propre geste (`\pass\PassLib::refundOverpaid()`), et une vente d'AMAP, une adhésion ou une
	 * commande d'une boutique collective ont un prix que l'AMAP ou le client réécrivent, que le choix ne saurait
	 * geler. Une vente facturée se choisit sur sa facture. Le choix se fige dès qu'un règlement est en comptabilité.
	 * Une vente sans prix, ou que ses règlements ne dépassent pas, n'a aucun trop-perçu à traiter, quel que soit son
	 * statut de règlement.
	 */
	public function acceptOverpaid(): bool {

		$this->expects(['paymentStatus', 'priceIncludingVat', 'paymentAmount']);

		return (
			$this['paymentStatus'] === Sale::OVERPAID and
			$this['priceIncludingVat'] !== NULL and
			$this->getOverpaid() !== NULL and
			$this->acceptOverpaidAllocation()
		);

	}

	/**
	 * Ce qui permet de choisir l'issue d'un trop-perçu, son existence mise à part : la seule liste, que lisent la fiche
	 * (`acceptOverpaid()`) et le rapprochement bancaire, qui ne crée un trop-perçu que sur une vente qui en offrira le
	 * choix (`acceptReconciliateOverpaid()`).
	 */
	public function acceptOverpaidAllocation(): bool {

		$this->expects(['pass', 'profile', 'shopShared', 'structure' => ['type'], 'shop']);

		return (
			$this->acceptUpdatePayment() and
			$this->hasPass() === FALSE and
			$this->isSharedRegime() === FALSE and
			$this->isAmapSale() === FALSE and
			\payment\OverpaidLib::hasPaymentAccounted($this) === FALSE
		);

	}

	/**
	 * Un virement qui dépasse le reste de la vente la règle en entier (`\bank\ReconciliationLib::acceptOverpaid()`) quand
	 * il est son premier règlement payé, seul à porter le trop-perçu, et que la vente en offrira le choix.
	 */
	public function acceptReconciliateOverpaid(): bool {

		$this->expects(['priceIncludingVat', 'cPayment']);

		return (
			$this->acceptReconciliate() and
			$this['priceIncludingVat'] > 0.0 and
			$this['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID)->empty() and
			$this->acceptOverpaidAllocation()
		);

	}

	/**
	 * Une vente dont la structure a choisi de rendre le trop-perçu reçoit le virement sortant qui le rend, tant qu'il en
	 * reste à rendre. Lu sur un débit seulement : `acceptReconciliate()` la refuse, et doit la refuser à tout encaissement.
	 * Une vente facturée rend son trop-perçu par sa facture, qui porte ses règlements.
	 */
	public function acceptReconciliateRefund(): bool {

		$this->expects(['priceIncludingVat', 'paymentAmount']);

		// Les montants d'abord : une vente qui n'est pas trop payée se juge sur eux seuls, quelle que soit la sélection
		if(
			$this['priceIncludingVat'] === NULL or
			$this['priceIncludingVat'] < 0.0 or
			($this['paymentAmount'] ?? 0.0) <= $this['priceIncludingVat'] or
			$this->isBasketOpen() or
			\payment\OverpaidLib::getRefundLeft($this) <= 0.0
		) {
			return FALSE;
		}

		$this->expects(['invoice']);

		return $this['invoice']->empty();

	}

	/**
	 * Une vente de l'AMAP elle-même, comme une adhésion, ou d'un producteur dans la boutique d'une AMAP : la
	 * seconde porte la structure du producteur, seule sa boutique dit l'AMAP.
	 */
	public function isAmapSale(): bool {

		$this->expects(['structure' => ['type'], 'shop']);

		return (
			$this['structure']->isAmap() or
			($this['shop']->notEmpty() and $this['shop']['structure']->isAmap())
		);

	}

	/**
	 * La réponse demande deux requêtes : elle se garde sur la vente, que `OverpaidLib::fill()` et
	 * `ItemLib::getBySales()` posent d'avance pour la fiche et pour chacune de ses lignes.
	 */
	public function isOverpaidAllocationFrozen(): bool {

		$this->expects(['overpaidAllocation']);

		if($this['overpaidAllocation'] === NULL) {
			return FALSE;
		}

		if($this->offsetExists('overpaidFrozen') === FALSE) {
			$this['overpaidFrozen'] = \payment\OverpaidLib::isFrozen($this);
		}

		return $this['overpaidFrozen'];

	}

	public function isOverpaidAllocationUndone(): bool {
		return \payment\OverpaidLib::isUndone($this);
	}

	/**
	 * Le règlement passe par le TPE tant qu'il se change encore, comme pour un lien de paiement. Une vente de boutique
	 * s'encaisse aussi, au retrait de la commande. Le reste dû n'y entre pas : l'envoi depuis la fiche le juge en plus
	 * (`acceptTerminalCheckout()`).
	 */
	public function acceptTerminalPayment(): bool {
		return $this->acceptPaymentLinkState();
	}

	/**
	 * Un lien de paiement et le TPE encaissent comme un règlement noté à la main : la souscription d'un abonnement réglé
	 * par la cagnotte n'en reçoit pas (`acceptManualPayment()`), sa cagnotte débitant encore chaque livraison faite.
	 */
	private function acceptPaymentLinkState(): bool {

		return (
			$this['profile'] === Sale::SALE and
			$this->acceptManualPayment() and
			$this['invoice']->empty() and
			$this->acceptUpdatePayment() and
			in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED]) and
			$this['paymentStatus'] !== Sale::PAID
		);

	}

	public function acceptReconciliate(): bool {

		// Un panier en cours reste payable en ligne par son client : un virement rapproché lui ferait un second règlement
		if($this->isBasketOpen()) {
			return FALSE;
		}

		// Un avoir porte un total négatif : ce qui reste à rembourser est négatif lui aussi
		if($this['priceIncludingVat'] < 0) {
			return (
				$this['priceIncludingVat'] <= ($this['paymentAmount'] ?? 0) and
				$this->isOnlineRefundSent() === FALSE
			);
		}

		return ($this['priceIncludingVat'] >= ($this['paymentAmount'] ?? 0));

	}

	public function acceptReplacePayment(): bool {

		return (
			$this->acceptUpdatePayment() and
			$this['paymentStatus'] !== Sale::PAID and
			$this['paymentStatus'] !== Sale::PARTIAL_PAID and
			$this['paymentStatus'] !== Sale::OVERPAID
		);

	}

	/**
	 * Le mode d'un règlement d'une vente de caisse payée se remplace jusqu'à ce que la vente se ferme, par son ticket
	 * ou par la clôture du marché : après, ce qu'elle porte est ce que le client a reçu.
	 */
	public function acceptMarketReplacePayment(): bool {

		$this->expects(['profile', 'preparationStatus', 'closed', 'invoice', 'marketParent' => ['closed']]);

		return (
			$this->isMarketSale() and
			$this['preparationStatus'] === Sale::DELIVERED and
			$this['closed'] === FALSE and
			$this['marketParent']['closed'] === FALSE and
			$this['invoice']->empty()
		);

	}

	/**
	 * Une vente de poste de caisse se corrige par un avoir scellé tant que son marché vend, fermée par son ticket ou non :
	 * l'avoir ne touche pas à la vente qu'il annule (décidé le 2026-11-06). Une remise en euros ne se mire pas, et le
	 * total d'un arrondi avec écart non plus, puisque l'écart y devient une remise en euros.
	 */
	public function acceptMarketCorrect(): bool {

		$this->expects(['profile', 'preparationStatus', 'priceIncludingVat', 'marketSeal', 'invoice', 'discountValue', 'marketParent' => ['profile', 'preparationStatus']]);

		return (
			$this->isMarketSale() and
			$this['preparationStatus'] === Sale::DELIVERED and
			$this['priceIncludingVat'] > 0.0 and
			$this['marketSeal'] !== NULL and
			$this['invoice']->empty() and
			$this['marketParent']->isMarketSelling() and
			(float)$this['discountValue'] === 0.0
		);

	}

	/** La suppression d'un règlement défait une vente que l'appareil a scellée sans que rien la refuse à côté. */
	public function acceptPaymentDelete(): bool {

		$this->expects(['marketDevice']);

		return $this['marketDevice']->empty();

	}

	public function acceptNeverPaid(): bool {

		return (
			$this->acceptReplacePayment() and
			$this['paymentStatus'] !== Sale::NEVER_PAID
		);

	}

	// Une vente livrée dont aucun règlement n'entrera en comptabilité par une autre voie
	public function acceptAccountingIgnore(): bool {
		return (
			$this['preparationStatus'] === Sale::DELIVERED and
			$this['invoice']->empty() and
			$this['accountingIgnoredAt'] === NULL
		);
	}

	public function acceptPayPayment(): bool {

		return (
			$this->acceptUpdatePayment() and
			$this['paymentStatus'] === Sale::NOT_PAID
		);

	}

	public function acceptWalletPayment(): bool {

		$this->expects([
			'customer' => ['wallet'],
			'structure'
		]);

		return (
			$this['structure']->conf(Configuration::class)['walletShopNegative'] or
			$this['customer']['wallet'] >= $this['priceIncludingVat']
		);

	}

	public function acceptManageAccountingGapAutomatically(): bool {

		return $this['cPayment']->count() <= 1;

	}

	public function acceptDocumentTarget(): bool {

		$this->expects(['type', 'structure']);

		$target = $this['structure']->conf(Configuration::class)['documentTarget'];

		return match($this['type']) {
			\selling\Sale::PRO => in_array($target, [Configuration::ALL, Configuration::PRO]),
			\selling\Sale::PRIVATE => in_array($target, [Configuration::ALL, Configuration::PRIVATE]),
		};

	}

	public function acceptAccess(): bool {
		return in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED, Sale::CANCELED]);
	}

	public function acceptProof(): bool {
		return (
			$this->isMarket() and
			$this->isMarketClosed()
		);
	}

	public function acceptSlate(): bool {

		if($this->isComposition() === FALSE) {
			return FALSE;
		}

		$this->expects(['hasSlate']);
		return $this['hasSlate'];

	}

	public function canAccess(): bool {

		$this->expects(['customer', 'structure']);

		return (
			$this->canRead() and
			in_array($this['profile'], [Sale::SALE, Sale::MARKET, Sale::PASS])
		) or $this->canCustomer();

	}

	/**
	 * Le client de la vente, connecté, sur une vente qu'on lui montre : ni un achat, ni une composition. Une livraison
	 * d'abonnement est dans son historique (`SaleLib::applyCustomerHistory()`), sa page s'ouvre donc.
	 */
	public function canCustomer(): bool {

		$this->expects(['customer', 'profile']);

		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			in_array($this['profile'], [Sale::SALE, Sale::MARKET, Sale::PASS]) and
			$eUserOnline->notEmpty() and
			$this['customer']->notEmpty() and
			$this['customer']['user']->notEmpty() and
			$this['customer']['user']['id'] === $eUserOnline['id']
		);

	}

	public function isPro(): bool {
		$this->expects(['type']);
		return $this['type'] === Customer::PRO;
	}

	public function isPrivate(): bool {
		$this->expects(['type']);
		return $this['type'] === Customer::PRIVATE;
	}

	public function isMarketPreparing(): bool {

		return (
			$this->isMarket() and
			in_array($this['preparationStatus'], [Sale::DRAFT, Sale::CONFIRMED])
		);

	}

	public function isMarketClosed(): bool {

		return (
			$this->isMarket() and
			$this->isLocked()
		);

	}

	/** Un marché qui a ouvert et ne vend plus : clos, terminé, facturé ou annulé. */
	public function isMarketOver(): bool {

		return (
			$this->isMarket() and
			(
				$this['closed'] or
				$this['invoice']->notEmpty() or
				in_array($this['preparationStatus'], [Sale::DELIVERED, Sale::CANCELED])
			)
		);

	}

	public function isMarketSelling(): bool {

		return (
			$this->isMarket() and
			in_array($this['preparationStatus'], [Sale::SELLING])
		);

	}

	/**
	 * La vente que l'écran de vente de l'appareil clone (`MarketDeviceLib::getSaleTemplate()`), rendue sans id ni
	 * lien vers le serveur. `template` n'est pas une colonne et seule cette vente la reçoit, d'où la lecture par
	 * défaut sur toutes les autres.
	 */
	public function isMarketDeviceTemplate(): bool {
		return ($this['template'] ?? FALSE);
	}

	/**
	 * Le poste de caisse pris par la session de l'appareil, sans clé d'API, s'ouvre sur tout marché qu'aucune vente créée
	 * en ligne ne tient sur la caisse en ligne (`MarketLib::applyDeviceChoice()`, décidé le 2026-11-16), avec ou sans
	 * offre. Un poste de caisse ouvert garde le marché sur la caisse de l'appareil : une vente sans poste arrivée
	 * ensuite, par l'API ou par un Lib, ne verrouille pas un marché en service sur ses appareils.
	 */
	public function acceptMarketDeviceSession(): bool {

		$this->expects(['profile', 'marketSaleOnline', 'marketDeviceEngaged', 'marketOnlineOpened']);

		return (
			SellingSetting::isMarketDeviceActive() and
			$this->isMarket() and
			(
				$this['marketDeviceEngaged'] or
				(
					$this['marketSaleOnline'] === FALSE and
					// La caisse en ligne ouverte sur un marché que rien n'a fixé (`MarketLib::applyOnlineOpened()`)
					$this['marketOnlineOpened'] === FALSE
				)
			)
		);

	}

	/**
	 * La caisse de l'appareil qui encaisse sans réseau, réservée à l'offre Gestion ou Pilotage (décidé le 2026-10-27) :
	 * écran gardé, service worker qui le rouvre, vente scellée quand le réseau manque. Sans elle, la caisse de
	 * l'appareil demande le réseau. Aucune route ne la lit : le serveur ne peut pas savoir qu'une vente a été encaissée
	 * sans réseau, et une vente en file part toujours. Seule la marque de la caisse la porte à l'appareil
	 * (`MarketDeviceUi::getMark()`).
	 */
	public function acceptMarketOffline(): bool {

		return (
			$this->acceptMarketDeviceSession() and
			$this['structure']->acceptFeature(\structure\Structure::FEATURE_MARKET_OFFLINE)
		);

	}

	/**
	 * Une vente de caisse s'ouvre en ligne tant qu'aucun poste de caisse ne tient le marché sur la caisse de l'appareil :
	 * celle-ci garde ses ventes hors ligne, et une vente ouverte en ligne à côté échapperait à sa file et à la chaine
	 * des ventes de l'appareil (chantier caisse, lot L3c-vente, C4). L'API garde son chemin.
	 */
	public function acceptCreateMarketSaleOnline(): bool {

		$this->expects(['marketDeviceEngaged']);

		return ($this['marketDeviceEngaged'] === FALSE);

	}

	/**
	 * Une vente de caisse en cours qui compte : son marché ne se clôture pas tant qu'elle n'est ni payée ni
	 * annulée (décision du 2026-10-12). C'est le montant qui compte, pas la présence d'un article :
	 * une vente sans article n'a pas de montant, et une vente dont le total fait 0,00 € n'engage personne.
	 */
	public function isMarketSaleUnfinished(): bool {

		$this->expects(['profile', 'preparationStatus', 'priceIncludingVat']);

		return (
			$this->isMarketSale() and
			$this['preparationStatus'] === Sale::DRAFT and
			$this['priceIncludingVat'] !== NULL and
			round($this['priceIncludingVat'], 2) !== 0.0
		);

	}

	public function isLocked(): bool {
		if($this->isComposition()) {
			return $this->acceptUpdateComposition() === FALSE;
		} else {
			return (
				$this['closed'] or
				$this['invoice']->notEmpty() or
				in_array($this['preparationStatus'], [Sale::CANCELED, Sale::DELIVERED, Sale::BASKET])
			);
		}
	}

	public function isOpen(): bool {
		return $this->isLocked() === FALSE;
	}

	/**
	 * Les statuts sous lesquels une vente accueille une ligne de plus.
	 *
	 * `amap\SaleLib::getByDistribution()` borne sa lecture dessus pour voir toute vente qui en
	 * recevrait une : une copie de la liste chez elle se périmerait au premier statut ajouté ici,
	 * sans que rien ne le signale.
	 */
	public static function getCreateItemsStatuses(): array {
		return [Sale::COMPOSITION, Sale::DRAFT, Sale::CONFIRMED, Sale::PREPARED, Sale::SELLING];
	}

	const CREATE_ITEMS_REFUSED_MARKET = 'market';
	const CREATE_ITEMS_REFUSED_INVOICED = 'invoiced';
	const CREATE_ITEMS_REFUSED_STATUS = 'status';
	const CREATE_ITEMS_REFUSED_COMPOSITION_CLOSED = 'composition-closed';

	/**
	 * L'état que dit un avoir de livraisons d'abonnement déduit de ce que doit la souscription
	 * (`SaleLib::fillPaymentStatusShown()`, `InvoiceLib::fillPaymentStatusShown()`). Il n'est jamais écrit : rien n'est
	 * réglé ni rendu, et l'état en base, celui de la recherche et des exports, reste celui des règlements reçus.
	 */
	const DEDUCTED = 'deducted';

	/**
	 * L'état que dit la facture finale d'un abonnement, et sa souscription, quand les avoirs de livraisons déduisent ce
	 * que les règlements n'en couvrent pas (`\pass\PaymentLib::getFinalsSettled()`) : Soldée. L'avoir ne paie pas la
	 * facture, il rectifie son prix (CGI, art. 289, I, 5), d'où un autre mot que Payé. Comme `DEDUCTED`, il n'est jamais
	 * écrit : l'état en base reste celui des règlements reçus.
	 */
	const SETTLED = 'settled';

	/**
	 * Pourquoi cette vente n'accueille pas de ligne de plus, ou `NULL` si elle en accueille une.
	 *
	 * Les quatre raisons sont les quatre refus d'`acceptCreateItems()`, dans le même ordre : la
	 * garde écarte, celle-ci dit pourquoi, et les tenir dans la même méthode est ce qui garantit
	 * qu'une vente écartée par l'une ait une raison à lire dans l'autre.
	 *
	 * Les constantes vivent ici et leurs libellés chez l'appelant : un refus se nomme là où il se
	 * décide. Contrôle du contrat entre les deux : `amap/test/SaleRefusalSentinel.t.php`.
	 */
	public function getCreateItemsRefusal(): ?string {

		$this->expects(['preparationStatus', 'deliveredAt']);

		if($this->isMarketSale()) {
			return self::CREATE_ITEMS_REFUSED_MARKET;
		}

		if($this['invoice']->notEmpty()) {
			return self::CREATE_ITEMS_REFUSED_INVOICED;
		}

		if(in_array($this['preparationStatus'], self::getCreateItemsStatuses()) === FALSE) {
			return self::CREATE_ITEMS_REFUSED_STATUS;
		}

		if($this->isComposition() and $this->acceptUpdateComposition() === FALSE) {
			return self::CREATE_ITEMS_REFUSED_COMPOSITION_CLOSED;
		}

		return NULL;

	}

	public function acceptCreateItems(): bool {

		// Le contenu d'une livraison d'abonnement est celui de la souscription, comme dans `Item::acceptWrite()`.
		// Pas de motif dans `getCreateItemsRefusal()` : il ne sert qu'aux ventes d'une distribution d'AMAP, où
		// aucune vente d'abonnement n'entre
		return (
			$this->isPass() === FALSE and
			$this->isOverpaidAllocationFrozen() === FALSE and
			$this->getCreateItemsRefusal() === NULL
		);

	}

	public function acceptUpdateComposition(): bool {

		if($this->isComposition()) {
			return self::testWriteComposition($this['deliveredAt']);
		} else {
			return TRUE;
		}

	}

	public static function testWriteComposition(string $date): bool {
		return $date >= date('Y-m-d', \Clock::shift('NOW - '.SellingSetting::COMPOSITION_LOCKED.' DAYS'));
	}

	public function acceptUpdateDeliveredAt(): bool {

		$this->expects(['preparationStatus', 'shop']);

		// La date d'une vente d'abonnement suit sa livraison (`pass\DeliveryLib::move()`)
		return (
			$this['preparationStatus'] !== Sale::DELIVERED and
			$this->acceptUpdatePreparationStatus() and
			$this->isMarketSale() === FALSE and
			$this->isPass() === FALSE
		);

	}

	public function acceptUpdatePreparationStatus(): bool {

		return (
			$this['closed'] === FALSE and
			$this->isReadonly() === FALSE and
			$this->isComposition() === FALSE and
			$this->isShared() === FALSE and
			(
				$this['shopDate']->empty() or
				$this['customer']['user']->is($this['createdBy']) === FALSE or
				$this['shopDate']->acceptSaleUpdatePreparationStatus()
			) and
			$this->isOnlineRefundSent() === FALSE
		);

	}

	public function acceptUpdateShopPoint(): bool {

		return (
			$this->isLocked() === FALSE and
			$this['shop']->notEmpty()
		);

	}

	public function acceptDiscount(): bool {
		return $this->isSale();
	}

	/** La remise en euros saisie par le vendeur, sans la part qu'y ajoute l'arrondi de caisse (`discountRound`). */
	public function getDiscountValueSeller(): float {

		$this->expects(['discountValue', 'discountRound']);

		return round($this['discountValue'] - $this['discountRound'], 2);

	}

	public function acceptMarketDiscount(): bool {
		return $this->isMarketSale() and $this['paymentStatus'] !== Sale::PAID and $this['closed'] === FALSE;
	}

	/**
	 * Une remise qui change pour `$value` se pose sur une vente qui a de quoi la recevoir (`Item::isInDiscountBase()`).
	 * Une vente sans ligne la reçoit, ses lignes venant ensuite, et une vente neuve aussi, dont les lignes s'écrivent
	 * après elle, celle d'un appareil comprise. Une remise inchangée passe toujours : elle se garde ou se retire autour
	 * d'une ligne retirée, sans bloquer le reste du formulaire. Jumelle : `SellingMarketDeviceDraft.acceptDiscountChange()`.
	 */
	public function acceptDiscountChange(int|float $value, int|float|null $valueOld): bool {

		if(
			$value <= 0 or
			$value === $valueOld or
			$this->exists() === FALSE
		) {
			return TRUE;
		}

		$cItem = SaleLib::getItemsForDiscountBase($this);

		return (
			$cItem->empty() or
			$cItem->contains(fn(Item $eItem) => $eItem->isInDiscountBase())
		);

	}

	public function acceptDelivery(): bool {

		return (
			$this->isSale() and
			$this['shopShared'] === FALSE
		);

	}

	public function acceptUpdateDelivery(): bool {

		return (
			$this->isLocked() === FALSE and
			$this->acceptDelivery()
		);

	}

	public function acceptUpdateDeliveryAddress(): bool {

		return (
			$this->acceptUpdateDelivery() and
			(
				$this['shopPoint']->empty() or
				$this['shopPoint']['type'] === \shop\Point::HOME
			)
		);

	}

	public function isCreditNote(): bool {
		return ($this['priceExcludingVat'] < 0.0);
	}

	// Une vente porte aussi un `onlineCheckoutId` le temps d'une session de paiement : seul le préfixe y distingue une demande de remboursement d'avoir.
	public function isOnlineRefundSent(): bool {

		$this->expects(['cPayment']);

		return $this['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['onlineCheckoutId'] !== NULL and
			str_starts_with($ePayment['onlineCheckoutId'], \payment\Payment::REFUND_KEY_PREFIX)
		))->notEmpty();

	}

	public function isOnlineRefundPending(): bool {

		$this->expects(['cPayment']);

		return $this['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['onlineCheckoutId'] !== NULL and
			str_starts_with($ePayment['onlineCheckoutId'], \payment\Payment::REFUND_KEY_PREFIX) and
			$ePayment['status'] === \payment\Payment::NOT_PAID
		))->notEmpty();

	}

	public function acceptOnlineRefund(): bool {

		$this->expects(['preparationStatus', 'invoice', 'duplicateOf', 'cPayment']);

		return (
			$this->isCreditNote() and
			$this['preparationStatus'] === Sale::DELIVERED and
			$this['invoice']->empty() and
			$this['duplicateOf']->notEmpty() and
			$this['cPayment']->empty()
		);

	}

	/**
	 * La vente se rembourse depuis Ouvretaferme : un avoir livré est créé et son remboursement part chez Stripe en une
	 * fois. Une vente non facturée, réglée par une seule carte en ligne que Stripe peut encore rembourser. Le compte
	 * Stripe se lit en dernier, une fois par structure : un compte qui n'a pas le droit de rembourser garde l'entrée, et
	 * le panneau propose de le reconnecter.
	 */
	public function acceptRefund(): bool {

		if(
			$this->isSale() === FALSE or
			$this->acceptCreditNote() === FALSE
		) {
			return FALSE;
		}

		$this->expects(['invoice', 'cPayment']);

		if(
			$this['invoice']->notEmpty() or
			$this['cPayment']->count() !== 1
		) {
			return FALSE;
		}

		$ePayment = \payment\OnlineRefundLib::getRefundableSale($this);

		return (
			$ePayment->notEmpty() and
			\payment\OnlineRefundLib::getRemaining($ePayment) > 0.0
		);

	}

	// Une vente est online seulement si le paiement lié est validé.
	public function isPaymentOnline(?string $status = \payment\Payment::PAID): bool {

		$this->expects(['cPayment']);
		return \payment\PaymentLib::isOnline($this['cPayment'], $status);

	}

	public function isReadonly(): bool {

		return (
			(int)max(
				substr($this['statusAt'] ?? '0000-00-00', 0, 4),
				substr($this['deliveredAt'], 0, 4)
			) < \Clock::year() - 1
		);

	}

	public function acceptCancelDelivered(): bool {

		$this->expects(['preparationStatus', 'deliveredAt', 'invoice']);

		return (
			$this['preparationStatus'] === Sale::DELIVERED and
			$this['invoice']->empty() and
			\Clock::timestamp() - strtotime($this['deliveredAt']) < 86400 * 45 and
			$this->isOnlineRefundSent() === FALSE
		);

	}

	public function acceptAnyDocument(): bool {

		return (
			$this->acceptDeliveryNote() or
			$this->acceptOrderForm() or
			$this->acceptInvoice()
		);

	}

	public function acceptGenerateDocument(string $type): bool {

		return match($type) {
			Pdf::DELIVERY_NOTE => $this->acceptGenerateDeliveryNote(),
			Pdf::ORDER_FORM => $this->acceptGenerateOrderForm(),
		};

	}

	public function acceptRegenerateDocument(string $type): bool {

		$this->expects(['invoice']);

		return match($type) {
			Pdf::DELIVERY_NOTE => $this->acceptGenerateDocument($type),
			Pdf::ORDER_FORM => $this->acceptGenerateDocument($type)
		};

	}

	public function acceptOrderForm(): bool {

		return
			$this->isSale() and
			$this->isImported() === FALSE and
			$this->acceptCommonDocument() and
			$this['shop']->empty() and
			$this['invoice']->empty() and
			($this['paymentStatus'] === NULL or $this['paymentStatus'] === Sale::NOT_PAID);

	}

	public function acceptGenerateOrderForm(): bool {

		return (
			$this->acceptOrderForm() and
			in_array($this['preparationStatus'], [Sale::DRAFT, Sale::CONFIRMED])
		);

	}

	public function acceptInvoice(): bool {

		return (
			$this['customer']->acceptInvoice() and
			$this->isSale() and
			$this->isImported() === FALSE
		);

	}

	/**
	 * Une vente en comptabilité se facture, mais seule dans sa facture : la facture reprend alors son empreinte
	 * (`InvoiceLib::createFinal()`), et une facture ne porte qu'une empreinte (`Invoice::sales.accounted`).
	 */
	public function acceptGenerateCommonInvoice(): bool {

		return (
			$this->acceptInvoice() and
			// Une souscription d'abonnement ne se facture que par `\pass\PassLib` (`SaleLib::getAcceptedForInvoice()`)
			$this->hasPass() === FALSE and
			$this['items'] > 0 and
			// Le trop-perçu choisi sur la vente serait écrit sur sa facture, qui ne le connaît pas
			$this['overpaidAllocation'] === NULL
		);

	}

	/**
	 * La vente a sa pièce en comptabilité, à l'engagement, ou l'un de ses règlements a la sienne, en trésorerie ou au
	 * livre des recettes.
	 */
	public function isAccounted(): bool {

		$this->expects(['accountingHash', 'cPayment']);

		return (
			$this['accountingHash'] !== NULL or
			$this['cPayment']->contains(fn(\payment\Payment $ePayment) => $ePayment['accountingHash'] !== NULL)
		);

	}

	public function acceptGenerateInvoice(): bool {

		return (
			$this->acceptGenerateCommonInvoice() and
			$this['invoice']->empty() and
			(
				in_array($this['preparationStatus'], SellingSetting::SALE_INVOICE_STATUS) or
				(
					in_array($this['preparationStatus'], SellingSetting::SALE_INVOICE_PAID_STATUS) and
					$this['paymentStatus'] === Sale::PAID
				)
			)
		);
	}

	/**
	 * Une facture d'acompte ne reprend pas l'empreinte de sa vente, seule la facture finale le fait
	 * (`InvoiceLib::createFinal()`) : elle reste refusée à une vente déjà en comptabilité.
	 */
	public function acceptGenerateDepositInvoice(): bool {

		return (
			$this->acceptGenerateCommonInvoice() and
			$this->isAccounted() === FALSE and
			// Pas de facture d'acompte sur un débit de cagnotte : elle n'est due qu'entre assujettis (CGI, art. 289, I, 1, c),
			// et le client d'une cagnotte est un particulier. La TVA est exigible au débit de la cagnotte (BOI-TVA-BASE-20-40, § 280)
			$this->hasWalletPayment() === FALSE and
			$this['paymentStatus'] === Sale::PARTIAL_PAID and
			in_array($this['preparationStatus'], SellingSetting::SALE_DEPOSIT_STATUS)
		);

	}

	public function acceptDeliveryNote(): bool {

		return (
			$this->isSale() and
			// Les paniers d'un abonnement sont remis par les ventes de ses livraisons, jamais par sa souscription
			$this->isPassSubscription() === FALSE and
			$this->isImported() === FALSE and
			in_array($this['nature'], [Sale::MIXED, Sale::GOOD]) and
			$this->acceptCommonDocument()
		);

	}

	public function acceptCommonDocument(): bool {

		return (
			$this['customer']->notEmpty() and
			$this['customer']['destination'] !== Customer::COLLECTIVE and
			$this->isMarket() === FALSE and
			$this->isMarketSale() === FALSE and
			$this->acceptDocumentTarget()
		);

	}

	public function acceptGenerateDeliveryNote(): bool {

		return $this->acceptDeliveryNote() and in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED]);

	}

	public function acceptAssociateShop(): bool {
		return (
			$this->isSale() and
			in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::PREPARED]) and
			$this['shop']->empty()
		);
	}

	public function acceptDissociateShop(): bool {
		return (
			$this['shop']->notEmpty() and
			$this['shop']->isShared() === FALSE and
			$this->isBasketOpen() === FALSE
		);
	}

	/**
	 * `$eSaleCreditNoteExcluded` est l'avoir qu'on rembourse, qui existe déjà : la vente ne se juge pas couverte par lui
	 * (`OnlineRefundLib::getRefundable()`).
	 */
	public function acceptCreditNote(Sale $eSaleCreditNoteExcluded = new Sale()): bool {

		$this->expects(['priceIncludingVat', 'structure' => ['type']]);

		// Un groupe ne vend que les places de ses formations : l'inscription fabrique la vente et la juge payée sur son
		// total (`DateEnrollmentSaleLib::isPaid()`), qu'un avoir ou un remboursement fausserait (décidé le 2026-11-26).
		if($this['structure']->isCommunity()) {
			return FALSE;
		}

		if($this['priceIncludingVat'] <= 0) {
			return FALSE;
		}

		// Une vente de caisse annulée ou corrigée par un avoir ne s'en voit pas proposer un second (décidé le 2026-11-06)
		if($this->isMarketSale()) {
			return (SaleLib::hasCreditNote($this) === FALSE);
		}

		if(
			$this->isSale() === FALSE or
			$this->hasPass() or
			$this->isBasketOpen()
		) {
			return FALSE;
		}

		// Des avoirs partiels s'y succèdent tant que les avoirs non annulés ne couvrent pas tout son montant (décidé le 2026-11-24)
		return ($this->getCreditNoteRemaining($eSaleCreditNoteExcluded) > 0.0);

	}

	/**
	 * Ce qui reste à couvrir par un avoir sur la vente, dans sa base de taxe (`getPriceByTaxes()`) : son total moins ses
	 * avoirs non annulés, hors `$eSaleCreditNoteExcluded` (`acceptCreditNote()`). Un avoir ne le dépasse pas (décidé le
	 * 2026-11-24). En HT, chaque avoir arrondit sa propre TVA, et la somme des TTC passerait celui de la vente.
	 */
	public function getCreditNoteRemaining(Sale $eSaleCreditNoteExcluded = new Sale()): float {

		$this->expects(['credited']);

		$credited = $this['credited'];

		// L'avoir écarté compte dans `credited` comme tout avoir non annulé de la vente (`SaleLib::whereCreditNote()`)
		if($eSaleCreditNoteExcluded->notEmpty()) {

			$eSaleCreditNoteExcluded->expects(['duplicateOf', 'priceIncludingVat', 'preparationStatus']);

			if(
				$eSaleCreditNoteExcluded['duplicateOf']->is($this) and
				$eSaleCreditNoteExcluded['priceIncludingVat'] < 0 and
				$eSaleCreditNoteExcluded['preparationStatus'] !== Sale::CANCELED
			) {
				$credited = round($credited + $eSaleCreditNoteExcluded->getPriceByTaxes(), 2);
			}

		}

		return round($this->getPriceByTaxes() - $credited, 2);

	}

	// Le total de la vente dans la base de taxe où ses prix se saisissent.
	public function getPriceByTaxes(): float {

		$this->expects(['taxes', 'priceIncludingVat', 'priceExcludingVat']);

		return match($this['taxes']) {
			Sale::INCLUDING => $this['priceIncludingVat'],
			Sale::EXCLUDING => $this['priceExcludingVat'],
		};

	}

	public function assertCreditNote(Sale $eSaleCreditNoteExcluded = new Sale()): bool {
		return $this->assertWrite() and $this->acceptCreditNote($eSaleCreditNoteExcluded);
	}

	public function acceptDuplicate(): bool {

		$this->expects(['structure' => ['type']]);

		// Une copie serait une vente de groupe que l'inscription n'a pas fabriquée (`acceptCreditNote()`)
		if($this['structure']->isCommunity()) {
			return FALSE;
		}

		return (
			($this->isSale() and $this->hasPass() === FALSE) or
			$this->isMarketSale() or
			$this->isMarket()
		);

	}

	public function getOrderForm(\structure\Structure $eStructure): string {

		$this->expects(['document']);

		return Configuration::getNumber(SellingSetting::ORDER_FORM, $this['document']);

	}

	public function getDeliveryNote(\structure\Structure $eStructure): string {

		$this->expects(['document']);

		return Configuration::getNumber(SellingSetting::DELIVERY_NOTE, $this['document']);

	}

	public function acceptDelete(): bool {

		return (
			$this['secured'] === FALSE and
			$this['invoice']->empty() and
			$this->isPass() === FALSE and
			$this->hasPass() === FALSE and
			$this->acceptDeleteStatus() and
			$this->acceptDeletePaymentStatus() and
			$this->acceptDeleteMarketSale() and
			$this->acceptUpdateComposition() and
			$this->isOnlineRefundSent() === FALSE
		);

	}

	public function validateMarketParentNotClosed(): bool {

		if($this->isMarketSale() === FALSE) {
			return TRUE;
		}

		$this->expects(['marketParent']);

		$eSaleMarket = $this['marketParent'];

		Sale::model()
			->select('closed')
			->get($eSaleMarket);

		if($eSaleMarket['closed']) {
			throw new \FailAction('selling\Sale::market.closed');
		} else {
			return TRUE;
		}

	}

	public function acceptDeleteMarketSale(): bool {

		if($this->isMarketSale() === FALSE) {
			return TRUE;
		}

		$this->expects(['items', 'marketDevice']);

		// On ne peut pas supprimer une vente qui contient des articles. Une vente envoyée par un appareil ne
		// s'annule que par son statut : supprimée, elle libérerait sa séquence, et un renvoi tardif de
		// l'appareil la recréerait (décision du 2026-10-12)
		return (
			$this['items'] === 0 and
			$this['marketDevice']->empty()
		);

	}

	/**
	 * Une vente annulée se supprime comme une vente en cours, sauf à la caisse. Un marché annulé porte les
	 * ventes que son annulation a annulées avec lui (`MarketLib::cancel()`), que sa suppression rendrait
	 * autonomes (`SaleLib::delete()`), et une vente de caisse annulée reste dans le compte de sa journée.
	 */
	public function acceptDeleteStatus(): bool {

		$this->expects(['preparationStatus']);

		if($this['preparationStatus'] === Sale::CANCELED) {
			return (
				$this->isMarket() === FALSE and
				$this->isMarketSale() === FALSE
			);
		}

		return (
			in_array($this['preparationStatus'], $this->getDeleteStatuses()) and
			$this->isBasketOpen() === FALSE
		);

	}

	/**
	 * Le panier que son client peut encore payer : celui d'une date de boutique qui prend des commandes. La souscription
	 * d'un abonnement en boutique n'a pas de date de boutique (`\pass\PassLib::createBasket()`), et son panier attend son
	 * paiement jusqu'à ce qu'il expire (`\shop\SaleLib::cancelExpired()`). L'avis de paiement confirme le panier avec
	 * la boutique, le client et les règlements qu'il y trouve (`\shop\SaleLib::paymentSucceeded()`) : le vendeur ne le
	 * confirme ni ne le supprime, ne le dissocie pas de sa boutique, n'en change ni le client ni les règlements et n'en
	 * fait pas d'avoir. Il peut l'annuler : l'avis note alors l'argent reçu sur la vente annulée, sans la confirmer.
	 */
	public function isBasketOpen(): bool {

		return (
			$this['preparationStatus'] === Sale::BASKET and
			(
				$this['shopDate']->empty() or
				$this['shopDate']->acceptOrder()
			)
		);

	}

	public static function getStatsProfiles(\structure\Structure $eStructure): array {

		return match($eStructure->getView('viewSellingTransaction')) {
			\structure\Member::SALE => [Sale::SALE, Sale::MARKET, Sale::PASS],
			\structure\Member::PURCHASE => [Sale::PURCHASE],
			default => [Sale::SALE, Sale::MARKET, Sale::PASS, Sale::PURCHASE]
		};

	}

	public static function getDeleteStatuses(): array {
		return [Sale::COMPOSITION, Sale::CONFIRMED, Sale::PREPARED, Sale::DRAFT, Sale::BASKET];
	}

	public function acceptDeletePaymentStatus() {
		return in_array($this['paymentStatus'], [NULL, Sale::NOT_PAID, Sale::NEVER_PAID, Sale::FAILED]);
	}

	public function validateMarketRead() {

		return (
			$this->isMarketSelling() or
			$this->isMarketClosed()
		);

	}

	public function validateMarketSelling() {

		if(
			$this->isMarketSelling() === FALSE
		) {
			if($this->isMarket()) {
				throw new \RedirectAction(\selling\SaleUi::url($this).'?error=selling\\Sale::canNotSell');
			} else {
				throw new \NotExpectedAction('Not a market sale');
			}
		}

	}

	public function getTaxes(): string {

		$this->expects(['hasVat', 'taxes']);

		if($this['hasVat']) {
			return SaleUi::p('taxes')->values[$this['taxes']];
		} else {
			return '';
		}

	}

	/**
	 * Les prix unitaires des lignes de la vente se saisissent toutes taxes comprises : la règle est celle
	 * d'une ligne (`Item::isUnitPriceIncluding()`), qui ne tient qu'à la vente et à sa structure.
	 */
	public function isUnitPriceIncluding(): bool {

		$this->expects(['structure']);

		return new Item([
			'sale' => $this,
			'structure' => $this['structure']
		])->isUnitPriceIncluding();

	}

	public function getTaxesFromType(): string {

		return match($this['type']) {
			Sale::PRO => Sale::EXCLUDING,
			Sale::PRIVATE => Sale::INCLUDING
		};

	}

	/**
	 * Le type d'une vente de boutique, qui porte celui de sa date, une fois son client connu : un client professionnel
	 * achète hors taxes, même sur une date pour les particuliers. Il se lit vente par vente, un même compte pouvant
	 * être professionnel chez un producteur d'une boutique collective et particulier chez un autre.
	 */
	public function getTypeForCustomer(Customer $eCustomer): string {

		$this->expects(['type']);

		if($eCustomer->isPro()) {
			return Sale::PRO;
		} else {
			return $this['type'];
		}

	}

	public function acceptStatusPrepared(): bool {

		return (
			$this['closed'] === FALSE and
			$this->acceptUpdatePreparationStatus() and
			(
				($this->isSale() and $this->hasPass() === FALSE) or
				$this->isPass()
			) and
			in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::DRAFT])
		);

	}

	public function acceptStatusDelivered(): bool {

		return (
			$this['closed'] === FALSE and
			$this->acceptUpdatePreparationStatus() and
			$this->isMarket() === FALSE and
			$this->isMarketSale() === FALSE and
			$this->isPass() === FALSE and
			in_array($this['preparationStatus'], $this->isMarketSale() ? [Sale::DRAFT] : [Sale::CONFIRMED, Sale::PREPARED, Sale::DRAFT])
		);

	}

	public function acceptStatusSelling(): bool {

		return (
			$this['closed'] === FALSE and
			$this->isMarket() and
			in_array($this['preparationStatus'], [Sale::CONFIRMED, Sale::DELIVERED]) and
			$this['deliveredAt'] <= \Clock::date()
		);

	}

	public function acceptStatusConfirmed(): bool {

		// Une vente d'abonnement ne quitte Livré que par « Remettre à livrer » (`pass\DeliveryLib::undo()`)
		if(
			$this->hasPass() or
			($this->isPass() and in_array($this['preparationStatus'], [Sale::DELIVERED, Sale::CANCELED]))
		) {
			return FALSE;
		}

		if(
			$this['closed'] or
			in_array($this['preparationStatus'], $this->isMarketSale() ? [] : [Sale::BASKET, Sale::DRAFT, Sale::PREPARED, Sale::DELIVERED, Sale::CANCELED, Sale::EXPIRED]) === FALSE
		) {
			return FALSE;
		}

		if($this->isBasketOpen()) {
			return FALSE;
		}

		return TRUE;

	}

	public function acceptStatusCanceled(): bool {

		if(
			$this['closed'] or
			$this->isPass() or
			$this->hasPass()
		) {
			return FALSE;
		}

		if(
			($this->isMarket() or $this->isSale()) and
			in_array($this['preparationStatus'], [Sale::BASKET, Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED, Sale::SELLING]) === FALSE
		) {
			return FALSE;
		}

		if(
			$this->isMarket() and
			$this['preparationStatus'] === Sale::SELLING and
			$this['marketSales'] > 0
		) {
			return FALSE;
		}

		if(
			$this->isMarketSale() and
			$this['preparationStatus'] !== Sale::DRAFT
		) {
			return FALSE;
		}

		if($this['invoice']->notEmpty()) {
			return FALSE;
		}

		return TRUE;

	}

	public function acceptUpdatePaymentByCustomer(): bool {

		$this->expects([
			'shopDate' => ['deliveryDate']
		]);

		return (
			$this->hasShopRegime() and
			$this['invoice']->empty() and
			$this['customer']['user']->notEmpty() and
			$this['preparationStatus'] === Sale::CONFIRMED and
			in_array($this['paymentStatus'], [NULL, Sale::NOT_PAID]) and
			$this['shop']['hasPayment'] and
			$this['shop']['shared'] === FALSE and
			$this['shopDate']['deliveryDate'] !== NULL
		);

	}

	public function acceptUpdateByCustomer(): bool {

		if($this['shop']->empty()) {
			return FALSE;
		}

		// Autres que les commandes en brouillon ou confirmées => NON
		if(in_array($this['preparationStatus'], [\selling\Sale::DRAFT, \selling\Sale::BASKET, \selling\Sale::CONFIRMED]) === FALSE) {
			return FALSE;
		}

		// C'est plus le moment. Sans date de boutique, rien ne se modifie en boutique : la souscription d'un abonnement
		// (`\pass\PassLib::createBasket()`), que le vendeur peut confirmer lui-même une fois son panier expiré
		if(
			$this['shopDate']->empty() or
			$this['shopDate']->acceptCustomerUpdate() === FALSE
		) {
			return FALSE;
		}

		// C'est déjà facturé
		if($this['invoice']->notEmpty()) {
			return FALSE;
		}

		// La boutique a changé de régime depuis
		if($this->hasShopRegime() === FALSE) {
			return FALSE;
		}

		// La vente payée d'une commande collective : payée par carte en une fois (`shop\SharedPaymentLib::settle()`), sa
		// commande commune l'est aussi et ne se modifie plus. Elle se relit seulement pour une vente payée, une liste de
		// commandes n'ayant pas à la lire pour chacune
		$this->expects(['sharedParent', 'paymentStatus']);

		if(
			$this['sharedParent']->notEmpty() and
			$this['paymentStatus'] === Sale::PAID
		) {

			$eSaleShared = Sale::model()
				->select('paymentStatus')
				->whereId($this['sharedParent'])
				->get();

			if($eSaleShared['paymentStatus'] === Sale::PAID) {
				return FALSE;
			}

		}

		// Non payé. Une commande collective se modifie quel que soit le règlement de chaque producteur, sauf payée
		// par carte en une fois (`shop\SharedPaymentLib::settle()`) : sa commande commune est alors payée
		return (
			$this['customer']['user']->notEmpty() and
			(
				(
					$this['shop']['shared'] and
					($this['profile'] !== Sale::SHARED or $this['paymentStatus'] !== Sale::PAID)
				) or
				in_array($this['paymentStatus'], [NULL, Sale::NOT_PAID])
			)
		);

	}

	/**
	 * L'annulation par la boutique emporte la vente du producteur, donc la part due d'un contrat d'AMAP
	 * avec elle : cette part reste due, l'adhérent qui ne vient pas pose une absence.
	 */
	public function acceptCancelByCustomer(): bool {

		$this->expects(['cItem']);

		return (
			$this->acceptUpdateByCustomer() and
			\shop\BasketLib::getItemsDue($this['cItem'])->empty()
		);

	}

	public function canUpdateByCustomer(): bool {

		return (
			$this['customer']['user']->notEmpty() and
			$this['customer']['user']->is(\user\ConnectionLib::getOnline())
		);

	}

	/**
	 * La référence d'une commande ouvre sa lecture, depuis un courriel, et n'autorise pas à elle seule de
	 * l'écrire (décidé le 2026-11-03). Une boutique sans compte fait exception : son client peut n'avoir jamais
	 * eu de quoi se connecter, et le lien est tout ce qu'il a.
	 */
	public function canWriteFromShop(\shop\Shop $eShop): bool {

		$eShop->expects(['anonymous']);

		return (
			$eShop['anonymous'] or
			$this->canUpdateByCustomer()
		);

	}

	public function acceptStatusDraft(): bool {

		if(
			$this['invoice']->notEmpty() or
			$this->isPass() or
			$this->hasPass() or
			$this->acceptUpdatePreparationStatus() === FALSE or
			in_array($this['preparationStatus'], [Sale::CANCELED, Sale::CONFIRMED, Sale::DELIVERED]) === FALSE
		) {
			return FALSE;
		}

		if($this->isMarketSale() === FALSE) {
			return TRUE;
		}

		$this->expects(['marketDevice']);

		// Une vente remise en cours se modifie entièrement, alors qu'une vente envoyée par un appareil est scellée et
		// chaînée par lui : elle ne se remet pas en cours (décidé le 2026-10-18). Un règlement en cagnotte payé a
		// écrit sa ligne de cagnotte, que la remise en cours ne défait pas : l'avoir qui l'a recréditée, annulé ensuite,
		// laisserait un second avoir recréditer encore. Une vente dont un avoir rend des articles ne se remet pas en
		// cours non plus : ce que rendent ses avoirs ne se juge qu'à leur écriture, jamais à celle de la vente
		return (
			$this['marketDevice']->empty() and
			$this->hasWalletPaymentPaid() === FALSE and
			SaleLib::hasCreditNoteItems($this) === FALSE
		);

	}

	public function getDiscountPercentValue(): float {
		return $this['priceInitial'] - $this['price'] - $this['discountValue'] ?? 0;
	}

	/**
	 * Un avoir de caisse porte la remise de sa vente, remise en euros et arrondi compris, convertie en pourcentage de ce
	 * qu'il rend (`SaleLib::getCreditNoteDiscountPercent()`) : ni `discountPercent` ni `discountValue` ne la disent alors,
	 * et elle s'affiche en une seule ligne de remise.
	 */
	public function hasCreditNoteDiscount(): bool {

		$this->expects(['discountPercent', 'discountValue', 'discountPercentCalculated']);

		return (
			$this['discountValue'] === 0.0 and
			$this['discountPercentCalculated'] > $this['discountPercent']
		);

	}

	/** Une heure d'appareil se lit au format `Y-m-d H:i:s` et désigne un instant qui existe : ni 24:00:00, ni 31 avril. */
	/**
	 * Une heure de l'appareil au format `Y-m-d H:i:s`, gardée entre le début du jour du marché et `$ceiling`, et
	 * ramenée à `$ceiling` hors de ces bornes (Sale::properties(), `soldAt`). Rend faux sur une autre forme.
	 */
	private function boundDeviceTime(string &$time, string $ceiling): bool {

		$this->expects(['marketParent' => ['deliveredAt']]);

		if(self::isDeviceTime($time) === FALSE) {
			return FALSE;
		}

		if(
			substr($time, 0, 10) < $this['marketParent']['deliveredAt'] or
			$time > $ceiling
		) {
			$time = $ceiling;
		}

		return TRUE;

	}

	public static function isDeviceTime(string $time): bool {

		$date = \DateTime::createFromFormat('!Y-m-d H:i:s', $time);

		return (
			$date !== FALSE and
			$date->format('Y-m-d H:i:s') === $time
		);

	}

	/**
	 * Le client d'une vente reçue d'un appareil, que la réception retire au lieu de le refuser : un client absorbé
	 * par une fusion est suivi jusqu'à sa fiche conservée, un client inactif, professionnel, collectif, supprimé ou d'une autre
	 * structure est retiré. Rend le client à poser, vide s'il est retiré, et pose sur la vente ce que la trace en
	 * écrit (MarketLib::traceMarketDeviceCustomer()) : l'id scellé, la fiche conservée d'une fusion et la raison.
	 */
	private function prepareMarketDeviceCustomer(Customer $eCustomerSealed): Customer {

		$this->expects(['structure', 'customerSealed', 'eCustomerKept', 'customerReason']);

		$this['customerSealed'] = $eCustomerSealed['id'];

		// Chaque lecture est bornée à la structure de la vente : un client d'une autre structure s'y lit comme un
		// client supprimé, et rien de lui ne sort d'ici que l'id reçu
		$getCustomer = fn(Customer $eCustomer): Customer => Customer::model()
			->select(CustomerElement::getSelection())
			->whereStructure($this['structure'])
			->whereId($eCustomer)
			->get();

		$eCustomer = $getCustomer($eCustomerSealed);

		// Les ids vus arrêtent la chaîne des fusions : rien dans le schéma n'interdit un cycle sur mergedTo, donc la
		// lecture doit s'en garder elle-même
		$customersSeen = [];

		while(
			$eCustomer->notEmpty() and
			$eCustomer['mergedTo']->notEmpty()
		) {

			$customersSeen[] = $eCustomer['id'];

			if(in_array($eCustomer['mergedTo']['id'], $customersSeen, TRUE)) {
				$eCustomer = new Customer();
			} else {
				$eCustomer = $getCustomer($eCustomer['mergedTo']);
			}

		}

		if($eCustomer->empty()) {
			$this['customerReason'] = 'unknown';
			return new Customer();
		}

		if($eCustomer['id'] !== $eCustomerSealed['id']) {
			$this['eCustomerKept'] = $eCustomer;
		}

		if($eCustomer['status'] !== Customer::ACTIVE) {
			$this['customerReason'] = 'inactive';
			return new Customer();
		}

		if($eCustomer->isPro()) {
			$this['customerReason'] = 'pro';
			return new Customer();
		}

		if($eCustomer->acceptSaleMarket() === FALSE) {
			$this['customerReason'] = 'collective';
			return new Customer();
		}

		if($this['eCustomerKept']->notEmpty()) {
			$this['customerReason'] = 'merged';
		}

		return $eCustomer;

	}

	public static function properties(\PropertyList $l): void {

		// Le choix se poste seul, et ne s'efface pas par l'écran : un trop-perçu qui disparaît l'efface (`\payment\OverpaidLib::reset()`)
		$l->property('overpaidAllocation')
			->required();

		$l->property('customer')
			// Le client remplacé, que l'étape `typeChange` compare au nouveau : `required` pose ce dernier sur la vente
			->addAfterCast('old', function(mixed $value, \PropertyList $l): bool {

				if($l->for === 'update') {
					$this['oldCustomer'] = $this['customer'];
				}

				return TRUE;

			})
			// Par référence : le `set` pose la valeur de l'étape après elle, et une vente reçue d'un appareil peut
			// changer de client ici (prepareMarketDeviceCustomer())
			->addAfterCheck('required', function(Customer &$eCustomer, \PropertyList $l): bool {

				$this->expects(['structure']);

				if($l->for === 'update') {

					if($eCustomer->empty()) {

						if($this->isMarketSale()) {
							return TRUE;
						} else {
							return FALSE;
						}

					}

				} else {

					if($eCustomer->empty()) {

						if($this->isComposition() === FALSE) {
							return FALSE;
						} else {

							$this['type'] = $this['compositionOf']['private'] ? Sale::PRIVATE : Sale::PRO;
							$this['taxes'] = $this->getTaxesFromType();
							$this['discountPercent'] = 0;
							$this['customer'] = $eCustomer;

							\selling\SaleLib::fillVat($this);

							return TRUE;

						}
					}

				}

				// La vente est déjà encaissée par l'appareil, et refuser son client la perdrait : un client
				// inutilisable est retiré au lieu d'être refusé
				if(
					$l->for === 'create' and
					$this->isMarketSale() and
					$this['marketDevice']->notEmpty()
				) {

					$eCustomer = $this->prepareMarketDeviceCustomer($eCustomer);
					$this['customer'] = $eCustomer;

					\selling\SaleLib::fillVat($this);

					return TRUE;

				}

				if(
					Customer::model()
						->select(CustomerElement::getSelection())
						->whereStructure($this['structure'])
						->whereStatus(Customer::ACTIVE)
						->get($eCustomer)
				) {

					// Un client professionnel a son propre refus (étape `marketPro`)
					if(
						$this['profile'] === Sale::SALE_MARKET and
						$eCustomer->isPro() === FALSE and
						$eCustomer->acceptSaleMarket() === FALSE
					) {
						return FALSE;
					}

					// Une vente de caisse s'écrit en particulier, taxes incluses, aux prix de la caisse
					// (MarketLib::createFromMarket()) : son client n'en change ni le type, ni les taxes, ni la remise
					if(
						$l->for === 'create' and
						$this->isMarketSale() === FALSE
					) {
						$this['type'] = $eCustomer['type'];
						$this['taxes'] = $this->getTaxesFromType();
						$this['discountPercent'] = $eCustomer['discount'];
					}

					$this['customer'] = $eCustomer;

					\selling\SaleLib::fillVat($this);

					return TRUE;
				} else {
					return FALSE;
				}

			})
			// La caisse vend à des particuliers, prix taxes comprises et sans facture : un client professionnel s'y refuse
			->addAfterCheck('marketPro', function(Customer $eCustomer, \PropertyList $l): bool {

				$l->skipIfInvalid('customer');

				return (
					$this->isMarketSale() === FALSE or
					$eCustomer->empty() or
					$eCustomer->isPro() === FALSE
				);

			})
			// Les prix d'une vente sont toutes taxes comprises pour un particulier et hors taxes pour un professionnel :
			// changer de client ne les convertit pas, donc une vente ne passe qu'à un client de son type
			->addAfterCheck('typeChange', function(Customer $eCustomer, \PropertyList $l): bool {

				$l->skipIfInvalid('customer');

				// Une vente qui garde son client garde son type, même enregistré avant que la vente d'un professionnel
				// passe hors taxes
				if(
					$l->for !== 'update' or
					$eCustomer->empty() or
					$eCustomer->is($this['oldCustomer'])
				) {
					return TRUE;
				}

				$this->expects(['type']);

				return $eCustomer['type'] === $this['type'];

			})
			->addAfterCheck('market', function(Customer $eCustomer, \PropertyList $l): bool {

				$this->expects(['profile']);

				$l->skipIfInvalid('customer');

				if($this->isMarket()) {
					return $eCustomer->acceptMarket();
				} else {
					return TRUE;
				}

			})
			->addAfterCheck('purchase', function(Customer $eCustomer, \PropertyList $l): bool {

				$this->expects(['profile']);

				$l->skipIfInvalid('customer');

				if($this->isPurchase()) {
					return $eCustomer->acceptPurchase();
				} else {
					return TRUE;
				}

			});

		$l->property('preparationStatus')
			->addAfterCheck('transition', function(?string &$preparationStatus, \PropertyList $l): bool {

				$l->skipIfInvalid('customer');

				switch($l->for) {

					case 'create' :
						if($this->isMarket()) {
							return in_array($preparationStatus, [Sale::DRAFT, Sale::CONFIRMED]);
						} else {
							return in_array($preparationStatus, [Sale::DRAFT, Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED]);
						}

					case 'update' :

						$this->expects(['preparationStatus', 'deliveredAt', 'profile', 'marketParent']);

						if($this->acceptUpdatePreparationStatus() === FALSE) {
							return FALSE;
						}

						return match($preparationStatus) {
							Sale::DRAFT => in_array($this['preparationStatus'], $this->isMarketSale() ? [Sale::CANCELED, Sale::DELIVERED] : [Sale::CONFIRMED, Sale::PREPARED, Sale::SELLING]),
							Sale::CONFIRMED => $this->acceptStatusConfirmed(),
							Sale::SELLING => in_array($this['preparationStatus'], $this->isMarket() ? [Sale::CONFIRMED, Sale::DELIVERED] : []),
							Sale::PREPARED => in_array($this['preparationStatus'], $this->isMarketSale() ? [] : [Sale::CONFIRMED]),
							Sale::CANCELED => $this->acceptStatusCanceled(),
							Sale::DELIVERED => $this->acceptStatusDelivered(),
							default => FALSE
						};

				}

			});

		$l->property('deliveredAt')
			->addAfterCheck('shop', function(string &$date, \PropertyList $l): bool {

				// Erreur dans la date de vente, on ignore cette vérification
				// Ce test ne pose pas de problème sur les ventes réalisées hors boutique
				$l->skipIfInvalid('shopDate');

				// La date est gérée directement dans la boutique
				if(
					$this->isComposition() === FALSE and
					$this['shopDate']->notEmpty() and
					$this['shopDate']['deliveryDate'] !== NULL
				) {

					$this->expects([
						'shopDate' => ['deliveryDate']
					]);

					$date = $this['shopDate']['deliveryDate'];

					return TRUE;

				} else {

					if(
						$this->isComposition() or
						($l->for === 'create') or
						($l->for === 'update' and $this->acceptUpdateDeliveredAt())
					) {
						return \Filter::check('date', $date);
					} else {
						return FALSE;
					}

				}

			})
			->addAfterCheck('composition', function(string $date, \PropertyList $l): bool {

				if($this->isComposition() === FALSE) {
					return TRUE;
				} else {
					return Sale::model()
						->whereCompositionOf($this['compositionOf'])
						->whereDeliveredAt($date)
						->whereId('!=', $this, if: $l->for === 'update')
						->exists() === FALSE;
				}

			})
			->addAfterCheck('compositionTooLate', function(string $date): bool {

				if($this->isComposition() === FALSE) {
					return TRUE;
				} else {
					return Sale::testWriteComposition($date);
				}

			});

		$l->property('discountPercent')
			->addAfterCast('default', function(mixed &$value): bool {
				if($value === NULL) {
					$value = 0;
				}

				$this['oldDiscountPercent'] = $this['discountPercent'];

				return TRUE;
			})
			->addAfterCheck('discountable', fn(int $value): bool => $this->acceptDiscountChange($value, $this['oldDiscountPercent']));

		// Le plafond de la remise en valeur est celui du recalcul de la vente, sur sa base (`SaleLib::recalculate()`)
		$l->property('discountValue')
			->addAfterCast('default', function(mixed &$value): bool {

				if($value === NULL) {
					$value = 0;
				}

				$this['oldDiscountValue'] = $this['discountValue'];

				return TRUE;
			})
			// Une remise négative ferait payer au client plus que ses articles
			->addAfterCheck('negative', fn(float $value): bool => $value >= 0)
			->addAfterCheck('discountable', fn(float $value): bool => $this->acceptDiscountChange($value, $this['oldDiscountValue']));

		// Associer une vente à une boutique sans date n'écrirait rien : détacher la vente de sa boutique passe par
		// `dissociateShop()`, et créer une vente hors boutique par un build sans cette origine
		$l->property('shopDate')
			->required(fn(\PropertyList $l): bool => $l->origin === 'associate')
			->addAfterCheck('type', function(\shop\Date &$eDate): bool {

				if($eDate->notEmpty()) {

					// La date et la boutique d'une boutique collective appartiennent à la structure qui la tient. Quand la
					// vente est celle de la structure ouverte, la boutique se vérifie parmi celles où cette structure entre,
					// avant que la fiche du client se lise chez la structure qui tient la boutique. Une vente bâtie hors de
					// sa structure, par une tâche, n'a que l'existence et le type de la date, ici, puis `acceptSaleBy()` sur
					// la structure de la vente, plus bas
					$eDate = \shop\DateLib::getById($eDate);

					if(
						$eDate->empty() or
						$eDate['type'] !== $this['type']
					) {
						return FALSE;
					} else {

						$eDate['shop'] = \shop\ShopLib::getById($eDate['shop']);

						if(
							\structure\Structure::hasConnected() and
							$this['structure']->is(\structure\Structure::getConnected()) and
							\shop\ShareLib::getStructureIdsByShopJoined($eDate['shop']) === []
						) {
							return FALSE;
						}

						$this['shop'] = $eDate['shop'];
						$this['shopShared'] = $eDate['shop']['shared'];

						// Seul le compte relie le client à sa fiche chez la structure de la boutique :
						// sans compte, `whereUser()` chercherait `user IS NULL` et rendrait la fiche d'un
						// autre. Un appelant qui connaît la fiche par ailleurs la pose après `build()`
						// (`amap\SaleLib::buildSale()`).
						if($this['shopShared'] and $this['customer']['user']->notEmpty()) {

							$this['sharedCustomer'] = \selling\Customer::model()
								->select(['id', 'structure'])
								->whereStructure($this['shop']['structure'])
								->whereUser($this['customer']['user'])
								->get();

						} else {
							$this['sharedCustomer'] = new Customer();
						}

						if(
							$eDate['deliveryDate'] !== NULL and
							Sale::model()
								->wherePreparationStatus('IN', \shop\SaleLib::getValidStatuses())
								->whereShopDate($eDate)
								->whereCustomer($this['customer'])
								->exists()
						) {
							\Fail::log('Sale::shopDate.existing');
							return TRUE;
						}

						return $eDate->acceptSaleBy($this['structure']);

					}

				} else {
					$this['shop'] = new \shop\Shop();
					$this['shopShared'] = FALSE;
					$this['sharedCustomer'] = new Customer();
					$this['shopDate'] = new \shop\Date();
					return TRUE;
				}

			});

		$l->property('shopPointPermissive')
			->replaceCheck(function(mixed $point): bool {

				$this->expects(['structure']);

				$this['oldShopPoint'] = $this['shopPoint'];

				if($point === '') {
					$this['shopPointPermissive'] = new \shop\Point();
					return TRUE;
				}

				$this['shopPointPermissive'] = \shop\PointLib::getValidBySale($this, $point);

				return $this['shopPointPermissive']->notEmpty();

			});

		$l->property('shopPoint')
			->addAfterCast('available', function(\shop\Point &$ePoint): bool {

				$this->expects([
					'shop' => ['hasPoint'],
					'shopDate'
				]);

				if($this['shop']['hasPoint'] === FALSE) {
					$ePoint = new \shop\Point();
					return TRUE;
				}

				$eDate = $this['shopDate'];

				// Une vente de la boutique sans date, la souscription d'un abonnement en ligne, prend un des points que la
				// page propose, ceux des dates à venir de la boutique (`PointLib::getUpcomingByShop()`) : aucune date de la
				// vente ne les borne, et un identifiant posté peut nommer n'importe quel point
				if($eDate->empty()) {

					if($ePoint->empty()) {
						return FALSE;
					}

					$cPoint = \shop\PointLib::getUpcomingByShop($this['shop']);

					if($cPoint->offsetExists($ePoint['id']) === FALSE) {
						return FALSE;
					}

					$ePoint = $cPoint[$ePoint['id']];

					return TRUE;

				}

				if($eDate['ccPoint']->empty()) {
					$ePoint = new \shop\Point();
					return TRUE;
				} else {

					$eDate->expects(['points']);

					if(
						$ePoint->notEmpty() and
						in_array($ePoint['id'], $eDate['points'])
					) {

						return \shop\Point::model()
							->select(\shop\Point::getSelection())
							->get($ePoint);

					} else {
						return FALSE;
					}

				}

			});

		$l->property('shippingVatRate')
			->replaceCheck(function(?float $vat): bool {
				return (
					$vat === NULL or
					in_array($vat, \product\ProductSetting::getVatRates($this['structure']))
				);
			});

		$l->property('orderFormValidUntil')
			->replaceCheck(function(?string &$date): bool {

				return (
					$date === NULL or (
						\Filter::check('date', $date) and
						$date >= \Clock::date()
					)
				);

			});

		$l->property('deliveryNoteDate')
			->replaceCheck(function(?string &$date): bool {

				return \Filter::check('date', $date);

			});

		$l->property('deliveryAddress')
			->addAfterCheck('empty', fn() => \user\User::buildAddress('delivery', $this));

		$l->property('deliveryCountry')
			->replaceCheck(function(\user\Country $eCountry): bool {

				return (
					$eCountry->empty() or
					\user\Country::model()->exists($eCountry)
				);

			});

		$l->property('source')
			->replaceCheck(function(?string $source) {

				if($this->acceptCatalog() and $source === NULL) {
					return FALSE;
				}

				if(
					$this->acceptCatalog() and
					$source === 'sale-catalog'
				) {
					$this['source'] = 'sale-catalog';
				} else {
					$this['source'] = 'sale-direct';
				}

			});

		$l->property('catalogs')
			// Une composition garde le catalogue d'où elle part, l'un de ceux que la recherche de son étal propose
			// (`CompositionLib::getSearchCatalog()`), sans que ses articles en soient construits
			->addAfterCast('composition', function(?array &$catalogs, \PropertyList $l) {

				if($this->isComposition() === FALSE) {
					return TRUE;
				}

				$l->skipIfInvalid(['customer']);

				if(empty($catalogs)) {
					$catalogs = NULL;
					return TRUE;
				}

				$this->expects(['structure', 'type']);

				$cCatalog = \catalog\CatalogLib::getByStructure($this['structure'], $this['type'], onlyIds: $catalogs);

				if(
					count($catalogs) !== 1 or
					$cCatalog->count() !== 1
				) {
					return FALSE;
				}

				$catalogs = $cCatalog->getIds();

				return TRUE;

			})
			->addAfterCast('source', function(?array &$catalogs, \PropertyList $l) {

				$l->skipIfInvalid(['customer', 'source']);

				$this->expects(['source']);

				if($this->isComposition()) {
					return TRUE;
				}

				if($this['source'] !== 'sale-catalog') {
					$catalogs = NULL;
					return TRUE;
				}

				if(empty($catalogs)) {

					switch($l->for) {

						case 'create' :
							return FALSE;

						default :
							$catalogs = NULL;
							return TRUE;

					}

				}

				$this->expects(['structure', 'type']);

				$cCatalog = \catalog\CatalogLib::getForMarket($this['structure'], onlyIds: $catalogs);

				if($cCatalog->count() !== count($catalogs)) {
					return FALSE;
				} else {

					$catalogs = $cCatalog->getIds();

					$this['cItemCreate'] = \selling\ItemLib::buildFromCatalogs($this, $cCatalog);

					// Les catalogues sont valides, c'est un produit qui ne l'est pas : le refus est celui d'une ligne
					if($this['cItemCreate']->contains(fn(Item $eItem) => $eItem['product']->acceptVatRate() === FALSE)) {
						Item::fail('vatRate.vat');
					}

					return TRUE;

				}

			});

		$l->property('productsList')
			->replaceCheck(function(mixed $value, \PropertyList $l): bool {

				// Les articles se construisent à la date de la vente, qui choisit l'exercice de leur compte. Une
				// date de boutique refusée la laisse sans valeur sans la marquer invalide : l'étape `shop` de
				// `deliveredAt` se saute alors (`skipIfInvalid()`, `framework/core/Data.php`)
				$l->skipIfInvalid(['customer', 'source', 'shopDate', 'deliveredAt']);

				$this->expects(['source']);

				if($this['source'] !== 'sale-direct') {
					return TRUE;
				}

				if($l->isInvalid('customer')) {
					return TRUE;
				}

				$fw = new \FailWatch();

				$this['cItemCreate'] = \selling\ItemLib::buildFromInput($this, $l->input, FALSE, $l->origin);

				if($fw->ko()) {
					Item::fail('createCollectionError');
				}

				return TRUE;

			})
			->addAfterCheck('required', function(mixed $value, \PropertyList $l): bool {

				// En modification, la liste remplace tous les articles : la vider effacerait le contenu
				return (
					$l->for === 'create' or
					$this['cItemCreate']->notEmpty()
				);

			})
			->addAfterCheck('creditNoteEmpty', function(mixed $value, \PropertyList $l): bool {

				return (
					$l->origin !== 'creditNote' or
					$this['cItemCreate']->notEmpty() or
					$this['shipping'] > 0.0
				);

			});

		$l->property('productsBasket')
			->replaceCheck(function(): bool {

				$this->expects([
					'shopDate' => ['cOffer', 'status', 'orderStartAt', 'orderEndAt'],
					'cItem'
				]);

				// L'écran ferme le panier avec la date, un POST arrive encore après
				if($this['shopDate']->acceptOrder() === FALSE) {
					return FALSE;
				}

				$products = POST('products', 'array');

				$hasDue = \shop\BasketLib::getItemsDue($this['cItem'])->notEmpty();

				if($products === []) {
					$this['basket'] = [];
					return $hasDue;
				}

				$warning = FALSE;
				$this['basket'] = \shop\BasketLib::checkAvailableProducts($products, $this['shopDate']['cOffer'], $this['cItem'], $this['shopDate'], $warning);

				return (
					($this['basket'] !== [] or $hasDue) and
					$warning === FALSE
				);

			});

		// La séquence est la clé d'idempotence de l'envoi. La borne haute du schéma est laissée à la séquence
		// attendue de la vente suivante, que l'alerte range dans une colonne de même taille
		$l->property('marketSequence')
			->required()
			->addAfterCheck('last', fn(int $sequence): bool => $sequence < Sale::model()->getPropertyRange('marketSequence')[1]);

		$l->property('marketChainHash')
			// Le cadriciel lit un booléen FALSE comme un champ absent : la vente entrerait sans maillon, et l'appareil
			// croirait sa chaîne tenue. Seule une chaîne de caractères est un maillon
			->addBeforeCast('string', fn(mixed $chainHash): bool => ($chainHash === NULL or is_string($chainHash)))
			// En minuscules, comme MarketDeviceLib::chain() les calcule : une majuscule romprait la chaîne à tort
			->addAfterCheck('sha256', fn(?string $chainHash): bool => ($chainHash === NULL or preg_match('/^[0-9a-f]{64}\z/', $chainHash) === 1));

		// Calculé par l'appareil sous le secret de son service (MarketDeviceLib::seal()), en minuscules comme
		// hash_hmac() le rend : comparé par hash_equals(), une majuscule le rendrait faux à tort
		$l->property('marketSeal')
			->required()
			->addBeforeCast('string', fn(mixed $seal): bool => ($seal === NULL or is_string($seal)))
			->addAfterCheck('hmac', fn(string $seal): bool => preg_match('/^[0-9a-f]{64}\z/', $seal) === 1);

		// L'heure telle que l'appareil l'a envoyée, à venir ou d'un autre jour comprises : elle ne date pas la vente,
		// elle permet de reconnaître son renvoi, qui porte la même. Tolérance voulue : rien n'est refusé ici, une heure
		// illisible l'est par `soldAt`, nourrie du même champ, pour que l'appareil ne lise qu'un refus par champ, et
		// ce refus arrête l'envoi avant toute écriture
		$l->property('marketSoldAt')
			->replaceCheck(fn(?string $soldAt): bool => TRUE);

		// L'heure de l'appareil s'envoie au format du reste de l'API, `Y-m-d H:i:s` en heure locale ; une autre forme
		// est refusée, plutôt que lue de travers. Une heure absente l'est aussi (chef de projet de caisse, le
		// 2026-10-14) : elle date la vente et son règlement, et l'heure d'envoi la rangerait le jour de son arrivée,
		// peut-être après l'arrêt du cahier. Tolérance voulue (décidé le 2026-10-18) : l'appareil vend tant que son
		// poste est ouvert, et c'est la fermeture du poste qui termine le marché, pas minuit. Une heure entre le début
		// du jour du marché et l'arrivée de la vente est donc gardée, une vente de nuit ou un rattrapage du lendemain
		// compris ; antérieure au jour du marché ou postérieure à l'arrivée, elle ne refuse pas une vente qui a bien
		// eu lieu, elle prend l'heure d'arrivée. L'arrivée est posée par l'appelant, et non lue sur l'horloge : une
		// vente reprise des jours plus tard se borne encore par l'instant où le serveur l'a reçue
		$l->property('soldAt')
			->required()
			->replaceCheck(function(string &$soldAt): bool {

				$this->expects(['marketReceivedAt']);

				return $this->boundDeviceTime($soldAt, $this['marketReceivedAt']);

			});

		// L'heure où la vente a été commencée sur l'appareil, qui la nomme comme l'heure de création nomme une vente
		// faite en ligne, alors que `soldAt` reste l'heure du paiement : le nom ne change plus entre l'écran de
		// l'appareil et celui du serveur. Elle n'entre ni dans le sceau ni dans l'acte. Une vente se commence avant
		// d'être payée : celle qui l'est se borne par son paiement, déjà borné, et celle qui ne l'est pas par son
		// arrivée. Une heure absente, celle d'une version de l'appareil qui ne l'envoie pas ou d'une vente reprise, dont
		// le contenu scellé ne la porte pas, prend cette borne. Le cast d'une colonne non nullable la rend vide. Un
		// paiement refusé refuse déjà la vente, et ne borne rien
		$l->property('createdAt')
			->replaceCheck(function(string &$createdAt, \PropertyList $l): bool {

				if($l->hasProperty('soldAt')) {
					$l->skipIfNotBuilt('soldAt');
					$ceiling = $this['soldAt'];
				} else {
					$this->expects(['marketReceivedAt']);
					$ceiling = $this['marketReceivedAt'];
				}

				if($createdAt === '') {
					$createdAt = $ceiling;
					return TRUE;
				}

				return $this->boundDeviceTime($createdAt, $ceiling);

			});

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		\user\User::propertyAddress('delivery', $properties);

		parent::build($properties, $input, $l);

	}

}
?>
