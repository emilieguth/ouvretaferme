<?php
namespace selling;

/**
 * Ce que le package `selling` apporte au centre de notifications, hors affichage : un nouveau client
 * venu d'une boutique, une facture non réglée à son échéance, une vente de caisse mise de côté, une carte
 * de caisse à vérifier.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`selling-customer` → `selling`) : elle ne porte donc pas le
 * suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 */
class NotificationLib {

	/**
	 * Une fiche client créée par un utilisateur qui commande, `reference` portant la fiche. Groupée par
	 * jour (`group` à 0) : une boutique qui ouvre peut en amener des dizaines dans la journée.
	 *
	 * Émise depuis `CustomerLib::createFromUser()` seul, et non depuis `create()`, qui sert aussi
	 * l'import et la saisie à la main : la structure n'a pas à apprendre ce qu'elle vient de faire.
	 */
	const string CUSTOMER = 'selling-customer';

	/**
	 * Une facture arrivée à échéance sans être réglée, `reference` portant la facture. Groupée par
	 * jour, comme le cron qui l'émet.
	 */
	const string INVOICE_DUE = 'selling-invoice-due';

	/**
	 * Un poste de caisse a envoyé une vente qui ne peut pas entrer dans son marché (après la clôture, après la
	 * fermeture du poste, ou refusée à la réception), gardée hors des totaux jusqu'à ce qu'un gérant la reprenne ou
	 * l'écarte. `reference` porte le marché : `once` n'annonce qu'une fois les ventes d'un même marché, qu'un
	 * appareil qui rend sa journée après la clôture envoie par dizaines.
	 */
	const string MARKET_DEVICE_SET_ASIDE = 'selling-market-device-set-aside';

	/**
	 * Une carte qu'un poste de caisse a encaissée au TPE sans qu'aucune vente du marché la compte, ou que deux ventes
	 * comptent (`MarketDeviceLib::getCardsToVerify()`). `reference` porte le marché, et `once` ne l'annonce qu'une
	 * fois, comme les ventes mises de côté : les cartes suivantes se lisent dans les Réglages de la caisse.
	 */
	const string MARKET_DEVICE_CARD = 'selling-market-device-card';

	/**
	 * Combien de jours d'échéances le cron relit à chaque passage. Une fenêtre et non la seule veille :
	 * une nuit sans cron ne perd aucune facture, et la déduplication du moteur, par facture sur
	 * trente jours, absorbe les passages répétés.
	 */
	const int INVOICE_DUE_DAYS = 7;

	/**
	 * Les types que ce package émet, et ce que chacun suppose (le détail des clés est dans
	 * `shop\NotificationLib::getTypes()`).
	 *
	 * Un nouveau client est éteint par défaut : la commande qui l'amène est déjà notifiée.
	 *
	 * La vente mise de côté s'écrit en entier, sans reprendre la déclaration commune : son droit est `admin`,
	 * celui des routes qui la reprennent ou l'écartent (`MarketDeviceSetAside::canRead()`), et une union avec
	 * `+` garderait `selling`, qui l'enverrait à tous les vendeurs. Elle vaut pour toute structure qui tient des
	 * marchés, offre Pilotage ou non : c'est de l'argent encaissé qui manque aux totaux (décidé par le coordinateur
	 * du chantier caisse le 2026-10-16).
	 */
	public static function getTypes(): array {

		$declaration = [
			'right' => 'selling',
			'family' => \notification\NotificationSetting::COMMERCIALISATION,
			'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
			'once' => TRUE
		];

		return [
			self::CUSTOMER => $declaration + [
				'feature' => 'hasSales',
				'default' => \notification\NotificationSetting::OFF
			],
			self::INVOICE_DUE => $declaration + [
				'feature' => 'hasInvoices',
				'default' => \notification\NotificationSetting::ON
			],
			self::MARKET_DEVICE_SET_ASIDE => [
				'right' => 'admin',
				'feature' => 'hasMarket',
				'family' => \notification\NotificationSetting::COMMERCIALISATION,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE,
				'pilotage' => FALSE
			],
			// Le droit est celui du geste qui sort une carte du signal, la vérification par le gérant, pour la
			// même raison que la vente mise de côté
			self::MARKET_DEVICE_CARD => [
				'right' => 'admin',
				'feature' => 'hasMarket',
				'family' => \notification\NotificationSetting::COMMERCIALISATION,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE,
				'pilotage' => FALSE
			]
		];

	}

	public static function customerCreated(Customer $eCustomer): void {

		\notification\NotificationLib::emit($eCustomer['structure'], self::CUSTOMER, $eCustomer['id']);

	}

	public static function marketDeviceSetAside(\structure\Structure $eStructure, Sale $eSaleMarket): void {

		\notification\NotificationLib::emit($eStructure, self::MARKET_DEVICE_SET_ASIDE, $eSaleMarket['id']);

	}

	public static function marketDeviceCard(\structure\Structure $eStructure, Sale $eSaleMarket): void {

		\notification\NotificationLib::emit($eStructure, self::MARKET_DEVICE_CARD, $eSaleMarket['id']);

	}

	public static function emitInvoicesDue(): void {

		foreach(self::getInvoicesDue(\Clock::date()) as $eInvoice) {
			\notification\NotificationLib::emit($eInvoice['structure'], self::INVOICE_DUE, $eInvoice['id']);
		}

	}

	/**
	 * Les factures dont l'échéance est passée au jour `$date`, depuis `INVOICE_DUE_DAYS` jours au plus,
	 * et qui restent à régler, sur tout le parc. Le jour est un argument pour que les bornes de la
	 * fenêtre s'éprouvent sur n'importe quelle facture.
	 *
	 * « À régler » au sens de ce qu'il reste à encaisser (`InvoiceLib::applyAwaitingPayment()`), donc
	 * jamais un avoir, qui garde pourtant l'échéance saisie. Une lecture par jour ne justifie pas
	 * d'index sur `dueDate` (décidé le 2026-09-21).
	 *
	 * La finale d'un abonnement que ses avoirs de livraisons couvrent reste « à régler » en base, l'argent
	 * n'ayant pas été reçu, mais le producteur n'a rien à y encaisser : `InvoiceLib::applyAwaitingPayment()` l'écarte
	 * déjà, et elle ne s'annonce pas.
	 */
	public static function getInvoicesDue(string $date): \Collection {

		$mInvoice = Invoice::model()
			->select(['id', 'structure'])
			->whereDueDate('>=', date('Y-m-d', strtotime($date.' - '.self::INVOICE_DUE_DAYS.' days')))
			->whereDueDate('<', $date);

		InvoiceLib::applyAwaitingPayment($mInvoice);

		return $mInvoice->getCollection();

	}

	/**
	 * Relit l'objet au moment du traitement.
	 *
	 * ⚠️ Bornée par la structure partout : les clients et les factures vivent dans la base commune, où
	 * un identifiant seul désigne l'objet de n'importe quel tenant (précédent du 10/09/2026,
	 * `ThirdPartyLib::updateElectronicAddresses()`).
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return match($type) {
			self::CUSTOMER => self::describeCustomer($eStructure, $reference),
			self::INVOICE_DUE => self::describeInvoice($eStructure, $reference),
			self::MARKET_DEVICE_SET_ASIDE => self::describeMarketDeviceSetAside($eStructure, $reference),
			self::MARKET_DEVICE_CARD => self::describeMarketDeviceCard($eStructure, $reference)
		};

	}

	private static function describeCustomer(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eCustomer = Customer::model()
			->select(['id', 'name', 'type'])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if($eCustomer->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => 0,
			'content' => [
				'customer' => $eCustomer['name'],
				'customerType' => $eCustomer['type']
			]
		]);

	}

	/**
	 * La facture, relue seulement si elle est échue et reste à régler : un règlement ou un avoir d'abonnement arrivé
	 * entre le cron et le traitement, ou une échéance repoussée entre-temps, retire la raison de la
	 * notification. Le contrôle de l'échéance vaut aussi pour une tâche posée hors du cron,
	 * `QueueLib::push()` étant public.
	 */
	private static function describeInvoice(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$mInvoice = Invoice::model()
			->select([
				'id', 'number', 'priceIncludingVat', 'dueDate',
				'customer' => ['name']
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->whereDueDate('<', \Clock::date());

		InvoiceLib::applyAwaitingPayment($mInvoice);

		$eInvoice = $mInvoice->get();

		if($eInvoice->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => 0,
			'content' => [
				'customer' => $eInvoice['customer']['name'],
				'number' => $eInvoice['number'],
				'dueDate' => $eInvoice['dueDate'],
				'amount' => $eInvoice['priceIncludingVat']
			]
		]);

	}

	/**
	 * Les ventes du marché encore mises de côté au traitement : celles qu'un gérant a déjà reprises ou écartées
	 * entre l'envoi et le cron ne s'annoncent plus, et sans aucune la notification n'a plus de raison.
	 */
	private static function describeMarketDeviceSetAside(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eSaleMarket = Sale::model()
			->select(['id', 'customer' => ['name']])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if($eSaleMarket->empty()) {
			return new \notification\Notification();
		}

		$cMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(['id', 'reason', 'content'])
			->whereStructure($eStructure)
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDeviceSetAside::WAITING)
			->getCollection();

		if($cMarketDeviceSetAside->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => 0,
			'content' => [
				// Le client du marché tel qu'il est lu, vide ou sans nom quand sa fiche n'existe plus : c'est
				// `Customer::getName()` qui sait les nommer, au moment de l'affichage
				'customer' => $eSaleMarket['customer']->getArrayCopy(),
				'sales' => $cMarketDeviceSetAside->count(),
				// Le gérant distingue ce que le vendeur a mis de côté de ce que le serveur a mis de côté seul
				'refused' => $cMarketDeviceSetAside->find(fn(MarketDeviceSetAside $e) => $e['reason'] === MarketDeviceSetAside::REFUSED)->count(),
				'amount' => $cMarketDeviceSetAside->sum(fn(MarketDeviceSetAside $e) => MarketDeviceSetAsideLib::getAmount($e['content']) ?? 0.0)
			]
		]);

	}

	/**
	 * Les cartes du marché encore à vérifier au traitement : celles qu'un gérant a vérifiées, ou dont il a écarté la
	 * vente mise de côté, entre l'émission et le cron ne s'annoncent plus.
	 */
	private static function describeMarketDeviceCard(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eSaleMarket = Sale::model()
			->select(['id', 'structure', 'customer' => ['name']])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if($eSaleMarket->empty()) {
			return new \notification\Notification();
		}

		$cards = MarketDeviceLib::getCardsToVerify($eSaleMarket, MarketDeviceSetAsideLib::getWaitingByMarket($eSaleMarket));

		if($cards['count'] === 0) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => 0,
			'content' => [
				'customer' => $eSaleMarket['customer']->getArrayCopy(),
				'cards' => $cards['count'],
				// Une vente qui compte une carte a toujours ses règlements, donc son montant (MarketDeviceSetAsideLib::getAmount())
				'amount' => round(array_sum(array_column($cards['cards'], 'amount')) + $cards['cMarketDeviceSetAside']->sum('amount'), 2)
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return match($eNotification['type']) {
			self::CUSTOMER => NULL,
			self::INVOICE_DUE => $eNotification['content']['amount'],
			self::MARKET_DEVICE_SET_ASIDE, self::MARKET_DEVICE_CARD => $eNotification['content']['amount']
		};

	}

	/** Le groupe est la journée seule : il ne désigne rien de plus. */
	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	public static function getUrl(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			self::CUSTOMER => CustomerUi::url(new Customer(['id' => $eNotification['reference']])),
			self::INVOICE_DUE => InvoiceUi::url(new Invoice(['id' => $eNotification['reference']])),
			self::MARKET_DEVICE_SET_ASIDE => self::getMarketDevicesUrl($eNotification['reference']),
			self::MARKET_DEVICE_CARD => self::getMarketDevicesUrl($eNotification['reference']).'#market-devices'
		};

	}

	/**
	 * La page Postes de caisse du marché `$market`, à l'adresse de la caisse qu'il tient (SaleUi::urlMarketPage()) : un
	 * marché qu'aucune vente n'a encore fixé s'ouvre sinon sur la caisse en ligne. Un marché supprimé depuis garde
	 * l'adresse hors drapeau, qui ne mène plus à rien.
	 */
	private static function getMarketDevicesUrl(int $market): string {

		$eSaleMarket = SaleLib::getById($market);

		if($eSaleMarket->empty()) {
			return SaleUi::urlMarket(new Sale(['id' => $market])).'/postes';
		}

		MarketLib::applyDeviceChoice(new \Collection([$eSaleMarket]));

		return SaleUi::urlMarketPage($eSaleMarket, 'postes');

	}

}
?>
