<?php
namespace amap;

/**
 * La cagnotte de l'adhérent chez le producteur, vue de l'AMAP : son ouverture à la signature, les
 * souscriptions qu'elle règle et ce que son solde couvre. Le solde et ses lignes restent ceux de
 * `\payment\WalletLib`, que la boutique du producteur partage.
 *
 * La cagnotte est celle de la fiche que l'adhérent a chez le producteur (`customerProducer`) : elle
 * règle tous ses contrats réglés par la cagnotte chez ce producteur, et sa boutique avec eux. Tout
 * se calcule par cagnotte, à une part près : l'enveloppe de l'échéancier
 * (`getEnvelopesByCustomers()`), l'argent que ses échéances notées ont versé et que ses ventes n'ont
 * pas encore pris. Le reste, le solde libre, règle seul la cagnotte libre. La boutique, hors du
 * package, débite le solde entier sans lire l'enveloppe.
 */
class WalletLib {

	/**
	 * La cagnotte ouverte à zéro quand l'adhérent s'engage sur une souscription réglée par la
	 * cagnotte, libre ou par l'échéancier, dérogation comprise : son solde se lit dès la signature, ce qu'il reste à couvrir
	 * compris, au lieu d'attendre le premier crédit.
	 *
	 * ⚠️ La fiche se relit verrouillée, et une cagnotte déjà ouverte ne se rouvre pas :
	 * `\payment\WalletLib::enable()` écrirait une seconde ligne d'ouverture au solde courant, et deux
	 * signatures simultanées chez le même producteur liraient toutes deux une cagnotte fermée.
	 */
	public static function enableBySubscription(Subscription $eSubscription): void {

		$eSubscription->expects(['customerProducer', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]);

		if(Contract::settlesByWallet(SubscriptionLib::getPaymentMode($eSubscription)[0]) === FALSE) {
			return;
		}

		self::enableByCustomer($eSubscription['customerProducer']);

	}

	/**
	 * La cagnotte de cette fiche ouverte à zéro si elle ne l'est pas encore, sous le verrou de `enableBySubscription()`.
	 *
	 * La fiche est celle du client chez le producteur, retiré compris, une souscription signée chez un producteur
	 * retiré devant encore ses paniers.
	 */
	private static function enableByCustomer(\selling\Customer $eCustomer): void {

		\selling\Customer::model()->beginTransaction();

			$eCustomerLocked = \selling\Customer::model()
				->select(['id', 'structure', 'wallet'])
				->whereId($eCustomer)
				->getForUpdate();

			if($eCustomerLocked['wallet'] === NULL) {
				\payment\WalletLib::enable($eCustomerLocked, 0.0);
			}

		\selling\Customer::model()->commit();

	}

	/**
	 * Une dérogation posée sur une souscription déjà signée : passée à la cagnotte, elle l'ouvre comme
	 * une signature l'aurait fait (`enableBySubscription()`). Un brouillon attend sa signature, qui
	 * ouvrira la cagnotte du mode qu'elle porte alors.
	 *
	 * La souscription se relit après l'écriture : le mode effectif se juge sur ce que la base porte
	 * désormais, dérogation et mode du contrat ensemble, quel que soit l'appelant.
	 */
	public static function enableByDerogation(Subscription $eSubscription): void {

		$eSubscriptionRead = Subscription::model()
			->select([
				'status', 'customerProducer', 'paymentMode', 'invoicing',
				'contract' => ['paymentMode', 'invoicing']
			])
			->whereId($eSubscription)
			->get();

		if($eSubscriptionRead['status'] === Subscription::SIGNED) {
			self::enableBySubscription($eSubscriptionRead);
		}

	}

	/**
	 * Un contrat dont le mode change : chacune de ses souscriptions signées que la cagnotte règle
	 * désormais l'ouvre, comme sa signature l'aurait fait sous ce mode (`enableBySubscription()`). Le
	 * mode effectif se juge souscription par souscription, une dérogation gardant la sienne.
	 */
	public static function enableByContract(Contract $eContract): void {

		$cSubscription = Subscription::model()
			->select([
				'id', 'customerProducer', 'paymentMode', 'invoicing',
				'contract' => ['paymentMode', 'invoicing']
			])
			->whereContract($eContract)
			->whereStatus(Subscription::SIGNED)
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			self::enableBySubscription($eSubscription);
		}

	}

	/**
	 * Les souscriptions engagées que la cagnotte de cette fiche règle : celles dont la fiche chez le
	 * producteur est la sienne, signées, arrivées au terme ou résiliées, et dont le mode effectif est
	 * la cagnotte (`SubscriptionLib::getPaymentMode()`).
	 *
	 * ⚠️ Jamais de filtre sur `profile` (G10-03) : une commande par date réglée par la cagnotte est
	 * une souscription en cagnotte comme un panier de saison.
	 */
	public static function getSubscriptionsByCustomer(\selling\Customer $eCustomer): \Collection {
		return self::getSubscriptionsByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]));
	}

	/** Les mêmes souscriptions pour plusieurs fiches en une lecture, chacune avec sa fiche (`customerProducer`). */
	public static function getSubscriptionsByCustomers(\Collection $cCustomer): \Collection {

		return Subscription::model()
			->select([
				'id', 'customerProducer', 'unitPrice', 'number', 'status', 'paymentMode', 'invoicing',
				'contract' => ['name', 'paymentMode', 'invoicing', 'producer' => ['amap']]
			])
			->whereCustomerProducer('IN', $cCustomer)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection(NULL, NULL, 'id')
			->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);

	}

	/**
	 * La fiche que nomme le retour d'une recharge : `$returned` dit le retour (`refilled`, que
	 * `\payment\WalletUi::refill()` ajoute à l'adresse), et `$customer` la fiche rechargée (`wallet`,
	 * que `WalletUi::urlRefill()` y pose). Une fiche vide hors d'un retour. L'identifiant venant de
	 * l'adresse, la fiche n'est jamais lue : elle ne sert qu'à reconnaître, parmi les cagnottes que
	 * l'écran charge déjà, celle qui revient de la recharge (`fillRefill()`).
	 */
	public static function getRefilled(bool $returned, ?int $customer): \selling\Customer {

		if($returned === FALSE or $customer === NULL) {
			return new \selling\Customer();
		}

		return new \selling\Customer(['id' => $customer]);

	}

	/**
	 * La cagnotte qui règle cette souscription, pour sa fiche : ce que le solde couvre
	 * (`fillCoverage()`), la recharge et son retour (`fillRefill()`), l'échéance arrivée qu'une
	 * recharge règle en premier (`eSubscriptionPaymentNext`, pour qui recharge), et le nom des autres
	 * contrats qu'elle règle, dont les distributions entrent dans le compte des tuiles avec celles-ci.
	 *
	 * Une fiche vide quand la cagnotte ne règle pas la souscription : un brouillon n'engage encore
	 * rien, et un autre mode se règle hors de la cagnotte. Le solde se lit par quiconque ouvre la
	 * fiche, par le droit que sa route pose (`Subscription::canFollow()` chez l'adhérent, `canRead()`
	 * et la borne du rattachement au collectif et chez le producteur), le second adhérent compris
	 * (architecture § 5, réponse 2), qui ne recharge pas une cagnotte qui n'est pas la sienne.
	 *
	 * Les autres contrats se bornent d'après qui lit, jamais d'après la route empruntée : un membre
	 * du bureau lit aussi la fiche par l'écran de l'adhérent. Ils sont les affaires du titulaire,
	 * qui les lit tous comme le producteur qui les tient. Le collectif n'en lit que ceux de son AMAP,
	 * la fiche chez le producteur étant la même d'une AMAP à l'autre, et le second adhérent aucun.
	 */
	public static function getBySubscription(Subscription $eSubscription, \selling\Customer $eCustomerRefilled): \selling\Customer {

		$eSubscription->expects(['status', 'customerProducer', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'producer' => ['amap', 'producer']]]);

		if(
			$eSubscription['status'] === Subscription::DRAFT or
			SubscriptionLib::getPaymentMode($eSubscription)[0] !== Contract::WALLET
		) {
			return new \selling\Customer();
		}

		// La fiche de la souscription chez son producteur, lue sous l'AMAP ouverte par l'identifiant que la souscription porte
		$eCustomer = \selling\CustomerLib::getById($eSubscription['customerProducer']['id'], ['id', 'structure', 'user', 'wallet']);

		self::fillCoverage($eCustomer);
		self::fillRefill($eCustomer, $eCustomerRefilled);

		// Une recharge règle d'abord l'échéance arrivée de la fiche (E7, `SubscriptionPaymentLib::payByRefill()`),
		// que le titulaire lit sous « Recharger » (décision du 24/11)
		$eCustomer['eSubscriptionPaymentNext'] = $eCustomer['refill']
			? (SubscriptionPaymentLib::getForRefill($eCustomer, FALSE)->first() ?? new SubscriptionPayment())
			: new SubscriptionPayment();

		$eProducer = $eSubscription['contract']['producer'];

		if(
			$eCustomer->canPublic() or
			$eProducer['producer']->canSelling()
		) {
			$cSubscriptionOther = self::getSubscriptionsByCustomer($eCustomer);
		} else if($eProducer['amap']->canAmapCollective()) {
			$cSubscriptionOther = self::getSubscriptionsByCustomer($eCustomer)->find(fn(Subscription $eSubscriptionWallet) => $eSubscriptionWallet['contract']['producer']['amap']->is($eProducer['amap']));
		} else {
			$cSubscriptionOther = new \Collection();
		}

		$contracts = [];

		foreach($cSubscriptionOther as $eSubscriptionWallet) {

			$eContract = $eSubscriptionWallet['contract'];

			if($eContract->is($eSubscription['contract']) === FALSE) {
				$contracts[$eContract['id']] = $eContract['name'];
			}

		}

		$eCustomer['contractsOther'] = array_values($contracts);

		return $eCustomer;

	}

	/**
	 * La cagnotte d'une souscription réglée par l'échéancier, pour sa fiche : son solde, que ses
	 * échéances notées créditent et ses livraisons débitent (`balance`), et pour qui la recharge
	 * lui-même (`fillRefill()`), ce que la carte règle. Une fiche vide en brouillon, hors de
	 * l'échéancier, ou tant que la cagnotte n'est pas ouverte : sans cagnotte, ni solde ni carte n'ont
	 * de sens. Elle a les droits de `getBySubscription()` : le solde se lit par quiconque ouvre la
	 * fiche, le reste par le titulaire seul. La carte doit aussi être parmi les moyens acceptés du contrat
	 * (`cMethodAccepted`, `ContractLib::getPaymentMethods()`), en plus des gardes de la recharge :
	 * sans elle, `refill` est faux.
	 *
	 * La carte règle la première échéance que la recharge noterait (`eSubscriptionPaymentNext`,
	 * `SubscriptionPaymentLib::getForRefill()`), d'un autre contrat de la fiche s'il le faut, au
	 * montant de `getRefillAmount()` (`refillAmount`, `NULL` si la carte ne la règle pas), dont
	 * `refillRest` reste au solde libre. `refillCase` dit pourquoi ce montant : `exact` (l'échéance,
	 * au centime), `rounded` (l'euro supérieur), `minimum`, `fixed` (le montant de toute recharge),
	 * `refused` (au-dessus du plafond, ou un montant fixe qui ne la couvre pas), `upcoming` (aucune
	 * échéance arrivée, `refillUpcomingAt` donnant la prochaine de cette souscription), ou `NULL`
	 * quand il ne reste rien à régler.
	 */
	public static function getScheduleBySubscription(Subscription $eSubscription, \selling\Customer $eCustomerRefilled): \selling\Customer {

		$eSubscription->expects(['id', 'status', 'customerProducer', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'cMethodAccepted']]);

		if(
			$eSubscription['status'] === Subscription::DRAFT or
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0]) === FALSE
		) {
			return new \selling\Customer();
		}

		$eCustomer = \selling\CustomerLib::getById($eSubscription['customerProducer']['id'], ['id', 'structure', 'user', 'wallet']);

		if($eCustomer->acceptWallet() === FALSE) {
			return new \selling\Customer();
		}

		$eCustomer['balance'] = $eCustomer['wallet'];

		self::fillRefill($eCustomer, $eCustomerRefilled);

		// La carte suit aussi les moyens acceptés que l'adhérent lit (E9, le 24/11) : un contrat
		// qui ne la cite pas, ou une carte désactivée par la structure, n'en montre pas le bouton
		if($eSubscription['contract']['cMethodAccepted']->contains(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CARD) === FALSE) {
			$eCustomer['refill'] = FALSE;
		}

		$eCustomer['eSubscriptionPaymentNext'] = new SubscriptionPayment();
		$eCustomer['refillAmount'] = NULL;
		$eCustomer['refillRest'] = 0.0;
		$eCustomer['refillCase'] = NULL;
		$eCustomer['refillUpcomingAt'] = NULL;

		if($eCustomer['refill'] === FALSE) {
			return $eCustomer;
		}

		$eSubscriptionPayment = SubscriptionPaymentLib::getForRefill($eCustomer, FALSE)->first();

		if($eSubscriptionPayment === NULL) {

			$eCustomer['refillUpcomingAt'] = SubscriptionPayment::model()
				->whereSubscription($eSubscription)
				->wherePaidAt(NULL)
				->whereAmount('>', 0.0)
				->whereDueAt('>', \Clock::date())
				->sort(['dueAt' => SORT_ASC])
				->getValue('dueAt');

			$eCustomer['refillCase'] = ($eCustomer['refillUpcomingAt'] === NULL) ? NULL : 'upcoming';

			return $eCustomer;

		}

		$eConfiguration = $eCustomer['structure']->conf(\selling\Configuration::class);
		$due = (int)round($eSubscriptionPayment['amount'] * 100);
		$amount = self::getRefillAmount($eConfiguration, $eSubscriptionPayment['amount']);

		$eCustomer['eSubscriptionPaymentNext'] = $eSubscriptionPayment;
		$eCustomer['refillAmount'] = $amount;
		$eCustomer['refillRest'] = ($amount === NULL) ? 0.0 : ($amount * 100 - $due) / 100;
		if($amount === NULL) {
			$eCustomer['refillCase'] = 'refused';
		} else if($amount * 100 === $due) {
			$eCustomer['refillCase'] = 'exact';
		} else if($eConfiguration['walletOnlineMin'] === $eConfiguration['walletOnlineMax']) {
			$eCustomer['refillCase'] = 'fixed';
		} else if($amount > intdiv($due + 99, 100)) {
			$eCustomer['refillCase'] = 'minimum';
		} else {
			$eCustomer['refillCase'] = 'rounded';
		}

		return $eCustomer;

	}

	/**
	 * Le montant de la recharge en ligne qui règle une échéance de `$due` : un entier, la recharge
	 * n'en postant pas d'autre (`/payment/wallet:doRefill`), donc l'échéance arrondie à l'euro
	 * supérieur, calculée en centimes entiers, et portée au minimum de la recharge. Sous un montant
	 * fixe, ce montant s'il couvre l'échéance. `NULL` si la recharge ne peut pas la couvrir : au-dessus
	 * du plafond, ou sous un montant fixe plus petit. Ce que la recharge verse au-delà de l'échéance
	 * reste au solde libre de la cagnotte.
	 */
	public static function getRefillAmount(\selling\Configuration $eConfiguration, float $due): ?int {

		$eConfiguration->expects(['walletOnlineMin', 'walletOnlineMax']);

		$amount = intdiv((int)round($due * 100) + 99, 100);

		if($eConfiguration['walletOnlineMin'] === $eConfiguration['walletOnlineMax']) {
			return ($eConfiguration['walletOnlineMin'] >= $amount) ? $eConfiguration['walletOnlineMin'] : NULL;
		}

		if($amount > $eConfiguration['walletOnlineMax']) {
			return NULL;
		}

		return max($amount, $eConfiguration['walletOnlineMin']);

	}

	/**
	 * Les cagnottes que l'accueil de l'adhérent montre, une par producteur : celles des souscriptions
	 * en cours dont il est le titulaire, signées et réglées par la cagnotte. Le second adhérent n'en a
	 * pas, la cagnotte étant celle de la fiche du titulaire chez le producteur.
	 *
	 * Chaque fiche porte ce que le solde couvre (`fillCoverageByCustomers()`), `due` compris, et la
	 * recharge et son retour (`fillRefill()`).
	 */
	public static function getForHome(\Collection $cSubscriptionRunning, \selling\Customer $eCustomer, \selling\Customer $eCustomerRefilled): \Collection {

		if($cSubscriptionRunning->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select([
				'id', 'customerProducer', 'paymentMode', 'invoicing',
				'contract' => ['paymentMode', 'invoicing']
			])
			->whereId('IN', $cSubscriptionRunning)
			->whereCustomer($eCustomer)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection()
			->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);

		if($cSubscription->empty()) {
			return new \Collection();
		}

		// Les fiches de l'adhérent chez les producteurs, lues sous l'AMAP ouverte par leur identifiant, que ses souscriptions portent
		$cCustomer = \selling\Customer::model()
			->select([
				'id', 'user', 'wallet',
				'structure' => ['name']
			])
			->whereId('IN', $cSubscription->getColumnCollection('customerProducer'))
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		self::fillCoverageByCustomers($cCustomer);

		foreach($cCustomer as $eCustomerProducer) {
			self::fillRefill($eCustomerProducer, $eCustomerRefilled);
		}

		return $cCustomer;

	}

	/**
	 * La recharge en ligne et son retour. `refill` dit si celui qui lit l'écran recharge lui-même :
	 * c'est la porte de `/payment/wallet:refill` (`canPublic`, `acceptPublicWalletOnline`), que le
	 * second adhérent ne passe pas, la fiche étant celle du titulaire.
	 *
	 * Au retour d'un paiement par Stripe, le crédit arrive par son webhook, qui peut suivre le
	 * navigateur (SumUp, lui, est relu au retour même : `\sumup\LinkLib::settle()`) : le lien de la recharge reste actif tant qu'il n'est pas passé (`refillPending`), et
	 * il est payé ensuite (`refillCredited`). Le retour nomme la fiche rechargée
	 * (`$eCustomerRefilled`, `WalletUi::urlRefill()`) : un paiement abandonné chez un autre producteur
	 * laisse son lien actif, que l'accueil ne doit pas lire comme accepté. Le retour ne se dit qu'au
	 * titulaire, seul à avoir payé : l'adresse se forge, et le second adhérent, le bureau ou le
	 * producteur qui l'ouvriraient liraient sinon l'état d'un paiement qui n'est pas le leur. Un lien
	 * de recharge vit `\payment\LinkLib::WALLET_HOURS` heures, donc un lien payé créé depuis est celui
	 * de ce retour.
	 */
	public static function fillRefill(\selling\Customer $eCustomer, \selling\Customer $eCustomerRefilled): void {

		$eCustomer->expects(['id', 'structure', 'user', 'wallet']);

		// Les réglages de la structure de la fiche
		$eCustomer['refill'] = (
			$eCustomer->canPublic() and
			$eCustomer->acceptPublicWalletOnline()
		);

		$eCustomer['refillPending'] = FALSE;
		$eCustomer['refillCredited'] = FALSE;

		if(
			$eCustomer->canPublic() === FALSE or
			$eCustomerRefilled->is($eCustomer) === FALSE
		) {
			return;
		}

		$statuses = \payment\Link::model()
			->select('status')
			->whereCustomer($eCustomer)
			->whereSource(\payment\Link::WALLET)
			->whereStatus('IN', [\payment\Link::ACTIVE, \payment\Link::PAID])
			->whereCreatedAt('>=', date('Y-m-d H:i:s', \Clock::shift('-'.\payment\LinkLib::WALLET_HOURS.' hours')))
			->getColumn('status');

		$eCustomer['refillPending'] = in_array(\payment\Link::ACTIVE, $statuses, TRUE);
		$eCustomer['refillCredited'] = ($eCustomer['refillPending'] === FALSE and in_array(\payment\Link::PAID, $statuses, TRUE));

	}

	/**
	 * Les contrats de ce rattachement que la cagnotte règle : réglés par elle, ou dont un adhérent
	 * l'est par dérogation, et sortis du brouillon, qui n'engage encore personne. C'est ce qui fait
	 * paraître l'onglet Règlements de l'AMAP, vide ou non : un contrat en cagnotte sans souscription y
	 * montre que les cagnottes de ses adhérents se suivront là.
	 *
	 * La dérogation se lit sur la colonne de la souscription, et non sur son mode effectif : le
	 * contrat paraît dès qu'une souscription porte la cagnotte, et le mode effectif de chacune trie
	 * ensuite celles que la cagnotte règle (`getByContracts()`).
	 */
	public static function getContractsByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id']);

		return self::findContracts(Contract::model()
			->select(Contract::getSelection())
			->whereProducer($eProducer)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id'));

	}

	/**
	 * Parmi ces contrats, ceux que la cagnotte règle, selon la règle de `getContractsByProducer()`,
	 * pour un appelant qui a déjà lu ses contrats.
	 */
	public static function findContracts(\Collection $cContract): \Collection {

		$cContract = $cContract->find(fn(Contract $eContract) => $eContract['status'] !== Contract::DRAFT);

		if($cContract->empty()) {
			return $cContract;
		}

		$contractsDerogated = Subscription::model()
			->whereContract('IN', $cContract)
			->wherePaymentMode(Contract::WALLET)
			->getColumn('contract')
			->getIds();

		return $cContract->find(fn(Contract $eContract) => (
			$eContract['paymentMode'] === Contract::WALLET or
			in_array($eContract['id'], $contractsDerogated, TRUE)
		));

	}

	/**
	 * Ce que la barre d'onglets de l'AMAP et l'onglet Règlements disent des cagnottes, posé sur le
	 * rattachement :
	 * - `wallet`, vrai quand un contrat se règle par la cagnotte (`getContractsByProducer()`) ;
	 * - `cCustomerWallet`, les cagnottes de ses adhérents (`getByContracts()`), que le tableau
	 *   « Cagnotte » range par ce qu'elles demandent (`SubscriptionPaymentLib::getModesByProducer()`) ;
	 * - `walletsDueByContract`, le nombre de cagnottes à recharger de chaque contrat, celles qui ne
	 *   règlent pas la prochaine distribution (`due`), avec la première date que l'une d'elles ne
	 *   couvre pas (`dueAt`, `NULL` quand seul le déjà livré manque), pour la ligne de la liste des
	 *   contrats ;
	 * - `invoiced`, s'il y a des livraisons sur facture, qui font aussi paraître l'onglet.
	 *
	 * Une cagnotte qui règle deux contrats du rattachement ne compte que dans ceux qui la laissent à
	 * court (`getContractsShort()`) : un contrat fini n'annonce pas la recharge que demande la date
	 * d'un autre.
	 */
	public static function fillByProducer(Producer $eProducer): void {

		$cContract = self::getContractsByProducer($eProducer);
		$cCustomer = self::getByContracts($cContract);

		$cCustomerDue = $cCustomer->find(fn(\selling\Customer $eCustomer) => $eCustomer['due']);

		// Les lignes impayées ne se lisent que pour les cagnottes dont le solde libre ne suffit pas aux ventes
		// déjà livrées : ailleurs, ce qui manque tient aux seules dates à venir.
		$cSubscriptionShort = new \Collection();

		foreach($cCustomerDue as $eCustomer) {
			if($eCustomer['unpaid'] > $eCustomer['balanceFree']) {
				$cSubscriptionShort->mergeCollection($eCustomer['cSubscription']);
			}
		}

		$unpaid = SaleLib::getWalletUnpaidBySubscriptions($cSubscriptionShort);

		$walletsDueByContract = [];

		foreach($cCustomerDue as $eCustomer) {

			foreach(self::getContractsShort($eCustomer, $unpaid) as $contract => $dated) {

				$walletsDueByContract[$contract] ??= ['wallets' => 0, 'dueAt' => NULL];
				$walletsDueByContract[$contract]['wallets']++;

				if(
					$dated and
					($walletsDueByContract[$contract]['dueAt'] === NULL or $eCustomer['uncoveredAt'] < $walletsDueByContract[$contract]['dueAt'])
				) {
					$walletsDueByContract[$contract]['dueAt'] = $eCustomer['uncoveredAt'];
				}

			}

		}

		$eProducer['wallet'] = $cContract->notEmpty();
		$eProducer['cCustomerWallet'] = $cCustomer;
		$eProducer['walletsDueByContract'] = $walletsDueByContract;
		$eProducer['invoiced'] = SaleLib::hasSubscriptionsInvoiced($eProducer);

	}

	/**
	 * Les contrats d'une cagnotte à recharger qui la laissent à court, chacun avec vrai quand il en
	 * donne l'échéance :
	 * - ceux qui livrent la première date que le solde ne couvre pas (`uncoveredAt`, lue dans
	 *   `upcomingContracts`), dont c'est l'échéance ;
	 * - quand le solde ne suffit pas aux ventes déjà livrées, ceux dont une ligne reste à régler
	 *   (`$unpaid`, `SaleLib::getWalletUnpaidBySubscriptions()`), sans échéance.
	 *
	 * @return array<int, bool> par identifiant de contrat
	 */
	private static function getContractsShort(\selling\Customer $eCustomer, array $unpaid): array {

		$contractsDated = ($eCustomer['uncoveredAt'] === NULL) ? [] : $eCustomer['upcomingContracts'][$eCustomer['uncoveredAt']];
		$short = ($eCustomer['unpaid'] > $eCustomer['balanceFree']);

		$contracts = [];

		foreach($eCustomer['cSubscription'] as $eSubscription) {

			$contract = $eSubscription['contract']['id'];
			$dated = in_array($contract, $contractsDated, TRUE);

			if($dated or ($short and $unpaid[$eSubscription['id']] > 0.0)) {
				$contracts[$contract] = $dated;
			}

		}

		return $contracts;

	}

	/**
	 * Le nombre de cagnottes que montre chacun des deux filtres de la page du bureau : celles des
	 * adhérents, et celles des retirés dont le solde reste à rendre ou à recouvrer.
	 *
	 * @return array{active: int, retired: int}
	 */
	public static function countByRetired(\Collection $cProducer): array {

		$counts = ['active' => 0, 'retired' => 0];

		foreach($cProducer as $eProducer) {
			foreach($eProducer['cCustomerWallet'] as $eCustomer) {
				if(self::acceptRetired($eCustomer, TRUE)) {
					$counts['retired']++;
				} else if(self::acceptRetired($eCustomer, FALSE)) {
					$counts['active']++;
				}
			}
		}

		return $counts;

	}

	/**
	 * Ne garde à chaque producteur que les cagnottes du filtre, et que les producteurs qui en gardent
	 * une.
	 */
	public static function applyRetired(\Collection $cProducer, bool $retired): \Collection {

		foreach($cProducer as $eProducer) {
			$eProducer['cCustomerWallet'] = $eProducer['cCustomerWallet']->find(fn(\selling\Customer $eCustomer) => self::acceptRetired($eCustomer, $retired));
		}

		return $cProducer->find(fn(Producer $eProducer) => $eProducer['cCustomerWallet']->notEmpty());

	}

	/**
	 * Un retiré n'a plus de distribution à régler : sa cagnotte ne dit plus que le solde qui lui reste,
	 * à rendre ou à recouvrer, et sort de la page quand il est à zéro.
	 */
	private static function acceptRetired(\selling\Customer $eCustomer, bool $retired): bool {

		if($retired) {
			return ($eCustomer['retired'] and $eCustomer['balance'] !== 0.0);
		} else {
			return ($eCustomer['retired'] === FALSE);
		}

	}

	/**
	 * Les cagnottes des adhérents de ces contrats, une par fiche chez le producteur, rangées par nom.
	 * Chacune porte ce que son solde couvre (`fillCoverageByCustomers()`), compté sur tous les contrats
	 * qu'elle règle chez ce producteur et non sur ces seuls contrats, puis :
	 * - `cSubscription`, ses souscriptions de ces contrats que la cagnotte règle, rangées par contrat,
	 *   dont la première mène à l'adhérent ;
	 * - `retired`, vrai quand l'adhérent a quitté l'AMAP (sa fiche d'adhérent est inactive).
	 *
	 * Une cagnotte n'a plus rien à dire quand la saison de toutes ses souscriptions est passée, son
	 * solde à zéro et rien ne manquant : elle sort de la liste.
	 */
	public static function getByContracts(\Collection $cContract): \Collection {

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select([
				'id', 'status', 'paymentMode', 'invoicing', 'customerProducer',
				'customer' => ['status'],
				'contract'
			])
			->whereContract('IN', $cContract)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		$cSubscription = $cSubscription->find(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET);

		if($cSubscription->empty()) {
			return new \Collection();
		}

		// Les fiches des adhérents chez le producteur, lues sous l'AMAP ouverte par l'identifiant que leurs souscriptions portent
		$cCustomer = \selling\Customer::model()
			->select(['id', 'structure', 'user', 'wallet', 'name'])
			->whereId('IN', $cSubscription->getColumnCollection('customerProducer'))
			->getCollection(NULL, NULL, 'id');

		self::fillCoverageByCustomers($cCustomer);

		$collator = \L::getCollator(TRUE);

		foreach($cCustomer as $eCustomer) {

			$eCustomer['cSubscription'] = $cSubscription
				->find(fn(Subscription $eSubscription) => $eSubscription['customerProducer']->is($eCustomer))
				->sort(fn(Subscription $e1, Subscription $e2) => $collator->compare($e1['contract']['name'], $e2['contract']['name']) ?: ($e1['id'] <=> $e2['id']));

			$eCustomer['retired'] = ($eCustomer['cSubscription']->first()['customer']['status'] === \selling\Customer::INACTIVE);

		}

		return $cCustomer
			->find(fn(\selling\Customer $eCustomer) => (
				$eCustomer['cSubscription']->contains(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::SIGNED) or
				$eCustomer['balance'] !== 0.0 or
				$eCustomer['missing'] > 0.0
			))
			->sort(fn(\selling\Customer $e1, \selling\Customer $e2) => $collator->compare($e1->getName(), $e2->getName()) ?: ($e1['id'] <=> $e2['id']));

	}

	/**
	 * Les cagnottes de chaque producteur qui livre ce collectif, pour la page Cagnottes du bureau :
	 * les rattachements dont un contrat se règle par la cagnotte, chacun avec ses cagnottes
	 * (`fillByProducer()`).
	 */
	public static function getProducersByAmap(\structure\Structure $eStructureAmap): \Collection {

		$eStructureAmap->expects(['id']);

		$cProducer = ProducerLib::getDeliveringByAmap($eStructureAmap);

		foreach($cProducer as $eProducer) {
			self::fillByProducer($eProducer);
		}

		return $cProducer->find(fn(Producer $eProducer) => $eProducer['wallet']);

	}

	/**
	 * Les cagnottes d'un adhérent, une chez chaque producteur dont il règle un contrat par la
	 * cagnotte, pour sa fiche au bureau. Elles se lisent à partir des souscriptions que la fiche a déjà
	 * lues (`SubscriptionLib::getByAmapAndCustomer()`), celles d'un second adhérent exceptées : la
	 * cagnotte est celle du titulaire. Chacune porte ce que son solde couvre, son rattachement
	 * (`eProducer`), qui la crédite, et ses souscriptions (`cSubscription`). Elle se garde aux mêmes
	 * conditions que sur l'onglet du producteur (`getByContracts()`), rangée par producteur.
	 */
	public static function getByMember(\selling\Customer $eCustomerMember, \Collection $cSubscription): \Collection {

		$cSubscription = $cSubscription->find(fn(Subscription $eSubscription) => (
			$eSubscription['customer']->is($eCustomerMember) and
			$eSubscription['status'] !== Subscription::DRAFT and
			SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET
		));

		if($cSubscription->empty()) {
			return new \Collection();
		}

		// Les fiches de l'adhérent chez ses producteurs, lues sous l'AMAP ouverte par l'identifiant que ses souscriptions portent
		$cCustomer = \selling\Customer::model()
			->select(['id', 'structure', 'user', 'wallet', 'name'])
			->whereId('IN', $cSubscription->getColumnCollection('customerProducer'))
			->getCollection(NULL, NULL, 'id');

		self::fillCoverageByCustomers($cCustomer);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['cSubscription'] = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['customerProducer']->is($eCustomer));
			$eCustomer['eProducer'] = $eCustomer['cSubscription']->first()['contract']['producer'];
		}

		$collator = \L::getCollator(TRUE);

		return $cCustomer
			->find(fn(\selling\Customer $eCustomer) => (
				$eCustomer['cSubscription']->contains(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::SIGNED) or
				$eCustomer['balance'] !== 0.0 or
				$eCustomer['missing'] > 0.0
			))
			->sort(fn(\selling\Customer $e1, \selling\Customer $e2) => $collator->compare($e1['eProducer']['producer']['name'], $e2['eProducer']['producer']['name']) ?: ($e1['id'] <=> $e2['id']));

	}

	/**
	 * La cagnotte que « Créditer » vise, lue pour ce rattachement seulement : celle d'une fiche qui
	 * règle par la cagnotte une souscription engagée d'un de ses contrats, avec ce que son solde
	 * couvre. Vide pour toute autre fiche, celle d'une autre AMAP comprise : le geste ne crédite que
	 * les cagnottes que les écrans du rattachement montrent (`getByContracts()`, même sélection).
	 */
	public static function getForCredit(Producer $eProducer, ?int $customer): \selling\Customer {

		$cContract = self::getContractsByProducer($eProducer);

		if($customer === NULL or $cContract->empty()) {
			return new \selling\Customer();
		}

		$cSubscription = Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract'])
			->whereContract('IN', $cContract)
			->whereCustomerProducer($customer)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection();

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		if($cSubscription->contains(fn(Subscription $eSubscription) => SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET) === FALSE) {
			return new \selling\Customer();
		}

		// La fiche est celle du client chez le producteur.
		$eCustomer = \selling\Customer::model()
			->select(['id', 'structure', 'user', 'wallet', 'name'])
			->whereId($customer)
			->get();

		self::fillCoverage($eCustomer);

		return $eCustomer;

	}

	/**
	 * La ligne de cagnotte que le panneau de « Créditer » décrit : un crédit par chèque, que le
	 * producteur ou le bureau a reçu, daté d'aujourd'hui.
	 */
	public static function prepareCredit(Producer $eProducer, \selling\Customer $eCustomer): \payment\Wallet {

		$eProducer->expects(['producer']);

		$eWallet = new \payment\Wallet([
			'source' => \payment\Wallet::IN_PAYMENT,
			'structure' => $eProducer['producer'],
			'customer' => $eCustomer,
			'createdAt' => \Clock::datetime()
		]);

		// Le champ de date lit la date de référence de la ligne de cagnotte (`Payment::getElement()`).
		$eWallet['payment'] = new \payment\Payment([
			'source' => \payment\Payment::WALLET,
			'wallet' => $eWallet,
			'structure' => $eProducer['producer'],
			'customer' => $eCustomer,
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date()
		]);

		return $eWallet;

	}

	/**
	 * « Créditer » : un chèque reçu par le producteur ou par le bureau crédite la cagnotte de son
	 * montant, à la date de réception, avec la banque et les numéros en description. La ligne est une
	 * ligne de cagnotte comme les autres (`\payment\WalletLib::create()`), dont l'auteur dit qui a
	 * crédité, et son crédit règle les ventes livrées qui attendaient (`walletCreated`).
	 *
	 * Le moyen ne se poste pas : un crédit noté ici est un chèque. Il est posé devant la saisie, qui ne
	 * peut pas le remplacer, et `build()` refuse un moyen que le producteur n'accepte plus
	 * (`Payment::method.allowed`), comme `Producer::acceptCredit()` le refuse aux routes. Le montant,
	 * la date et la description passent par `build()`.
	 *
	 * La cagnotte d'une signature antérieure à son ouverture se lit à zéro et ne se crédite pas encore :
	 * elle s'ouvre dans la même transaction, comme une signature l'aurait ouverte
	 * (`enableByCustomer()`).
	 */
	public static function credit(Producer $eProducer, \selling\Customer $eCustomer, array $input): void {

		$eProducer->expects(['producer']);

		$fw = new \FailWatch();

		$eMethodCheck = \payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CHECK);

		$eWallet = new \payment\Wallet([
			'source' => \payment\Wallet::IN_PAYMENT,
			'structure' => $eProducer['producer'],
			'customer' => $eCustomer
		]);

		$eWallet->build(['amount', 'description', 'payment'], ['method' => $eMethodCheck['id']] + $input);

		$fw->validate();

		\payment\Wallet::model()->beginTransaction();

			self::enableByCustomer($eCustomer);

			\payment\WalletLib::create($eWallet);

		\payment\Wallet::model()->commit();

	}

	/**
	 * Les cagnottes que « Créditer des cagnottes » propose, celles des écrans du rattachement
	 * (`getByContracts()`), rangées par nom. L'ancien adhérent n'y est que s'il doit encore : un
	 * solde positif ou nul se rend, il ne se crédite pas. Chacune porte `owed`, le retard que l'onglet
	 * Règlements dit aussi (`fillCoverageByCustomers()`).
	 */
	public static function getForCreditCollection(Producer $eProducer): \Collection {

		return self::getByContracts(self::getContractsByProducer($eProducer))
			->find(fn(\selling\Customer $eCustomer) => ($eCustomer['retired'] === FALSE or $eCustomer['balance'] < 0.0));

	}

	/**
	 * Les fiches postées par « Créditer des cagnottes », rangées par leur rang dans le formulaire, lues
	 * en une fois parmi les cagnottes de ce rattachement, comme `getForCredit()` les lit une à une :
	 * une fiche qui ne règle par la cagnotte aucune souscription engagée de ses contrats rend 404,
	 * celle d'une autre AMAP comprise. Une fiche postée deux fois refuse le lot : le formulaire n'en
	 * porte qu'un rang, et la créditer deux fois écrirait deux chèques.
	 */
	public static function getForCreditByIds(Producer $eProducer, array $customers): \Collection {

		$ids = [];

		foreach($customers as $index => $customer) {

			if(is_string($customer) === FALSE or ctype_digit($customer) === FALSE) {
				throw new \NotExistsAction('Customer');
			}

			$ids[$index] = (int)$customer;

		}

		if(count(array_unique($ids)) !== count($ids)) {
			throw new \NotExpectedAction('Customer posted twice');
		}

		if($ids === []) {
			return new \Collection();
		}

		$cContract = self::getContractsByProducer($eProducer);

		if($cContract->empty()) {
			throw new \NotExistsAction('Customer');
		}

		$cSubscription = Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract', 'customerProducer'])
			->whereContract('IN', $cContract)
			->whereCustomerProducer('IN', $ids)
			->whereStatus('!=', Subscription::DRAFT)
			->getCollection();

		$wallets = [];

		foreach($cSubscription as $eSubscription) {

			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];

			if(SubscriptionLib::getPaymentMode($eSubscription)[0] === Contract::WALLET) {
				$wallets[$eSubscription['customerProducer']['id']] = TRUE;
			}

		}

		if(count($wallets) !== count($ids)) {
			throw new \NotExistsAction('Customer');
		}

		$cCustomerById = \selling\Customer::model()
			->select(['id', 'structure', 'user', 'wallet', 'name'])
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, 'id');

		$cCustomer = new \Collection();

		foreach($ids as $index => $id) {
			$cCustomer[$index] = $cCustomerById[$id];
		}

		return $cCustomer;

	}

	/**
	 * « Créditer des cagnottes » : les chèques reçus le même jour, une ligne par cagnotte, chacune
	 * écrite comme `credit()` l'écrit. La date de réception est dite une fois pour le lot, le montant
	 * et la banque sur chaque rang. Chaque rang se lit dans les seuls tableaux `$amounts` et
	 * `$descriptions`, au rang de sa fiche, et le chèque est posé devant sa saisie, que le formulaire ne
	 * peut pas remplacer. Un rang dont le montant et la banque sont vides n'écrit rien.
	 *
	 * Tout le lot se juge avant la première écriture, sous un seul `FailWatch` : la date une fois, son
	 * refus sous son champ, puis chaque rang par `buildIndex()`, son refus sous son montant ou sa banque,
	 * et le bandeau nomme les rangs à corriger (`Producer::creditCollection`). Un refus n'écrit rien,
	 * et un second envoi ne crédite pas deux fois ce qu'un premier aurait écrit en partie. Les lignes
	 * s'écrivent ensuite dans une seule transaction, chaque cagnotte ouverte dans la même
	 * (`enableByCustomer()`).
	 *
	 * Rend le nombre de cagnottes créditées.
	 */
	public static function creditCollection(Producer $eProducer, \Collection $cCustomer, array $amounts, array $descriptions, string $paidAt): int {

		$eProducer->expects(['producer']);

		$fw = new \FailWatch();

		$eMethodCheck = \payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CHECK);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::WALLET,
			'structure' => $eProducer['producer'],
			'customer' => new \selling\Customer(),
			'status' => \payment\Payment::PAID
		]);

		$ePayment->build(['method', 'paidAt'], ['method' => $eMethodCheck['id'], 'paidAt' => $paidAt]);

		// Une date refusée l'est une fois, sous son champ : les rangs ne la rejugent pas.
		$properties = $fw->ok() ? ['amount', 'description', 'payment'] : ['amount', 'description'];

		$amounts = array_map(fn($amount) => is_string($amount) ? $amount : '', $amounts);
		$descriptions = array_map(fn($description) => is_string($description) ? $description : '', $descriptions);

		$input = [
			'amount' => $amounts,
			'description' => $descriptions,
			'method' => array_fill_keys($cCustomer->getKeys(), $eMethodCheck['id']),
			'paidAt' => array_fill_keys($cCustomer->getKeys(), $paidAt)
		];

		$cWallet = new \Collection();
		$cCustomerRefused = new \Collection();

		foreach($cCustomer as $index => $eCustomer) {

			if(trim($amounts[$index] ?? '') === '' and trim($descriptions[$index] ?? '') === '') {
				continue;
			}

			$eWallet = new \payment\Wallet([
				'source' => \payment\Wallet::IN_PAYMENT,
				'structure' => $eProducer['producer'],
				'customer' => $eCustomer
			]);

			$fails = $fw->count();

			$eWallet->buildIndex($properties, $input, $index);

			if($fw->count() > $fails) {
				$cCustomerRefused[] = $eCustomer;
			}

			$cWallet[] = $eWallet;

		}

		if($cCustomerRefused->notEmpty()) {
			Producer::fail('creditCollection', ['cCustomer' => $cCustomerRefused]);
		} else if($cWallet->empty() and $fw->ok()) {
			Producer::fail('creditCollectionEmpty');
		}

		$fw->validate();

		\payment\Wallet::model()->beginTransaction();

			foreach($cWallet as $eWallet) {

				self::enableByCustomer($eWallet['customer']);

				\payment\WalletLib::create($eWallet);

			}

		\payment\Wallet::model()->commit();

		return $cWallet->count();

	}

	/**
	 * La ligne qu'une échéance de l'échéancier notée réglée écrit dans la cagnotte de sa fiche : un
	 * crédit `IN_PAYMENT` de son montant, au moyen que le producteur a reçu, comme celui de
	 * « Créditer » (`credit()`). Le crédit règle ensuite les ventes livrées qui attendaient
	 * (`walletCreated`).
	 *
	 * Rien ne vient du formulaire hors du moyen, que l'appelant a borné aux moyens du contrat
	 * (`SubscriptionPaymentLib::getMethodsByPay()`), et de la date de réception `$paidAt`, aujourd'hui
	 * pour `NULL` : le montant est celui de l'échéance lue en base, et les trois passent par `build()`
	 * (`Wallet::amount.positive`, `Payment::method.allowed`, `Payment::paidAt.future`). Aucune borne vers
	 * le passé, comme au crédit d'une cagnotte (`credit()`). Un refus s'inscrit dans le `FailWatch` de
	 * l'appelant, qui construit toutes les lignes d'un lot avant d'en écrire une.
	 */
	public static function prepareCreditBySchedule(SubscriptionPayment $eSubscriptionPayment, \payment\Method $eMethod, ?string $paidAt = NULL): \payment\Wallet {

		$eSubscriptionPayment->expects(['amount', 'subscription' => ['customerProducer' => ['structure']]]);

		return self::prepareBySchedule(\payment\Wallet::IN_PAYMENT, $eSubscriptionPayment['subscription']['customerProducer'], $eSubscriptionPayment['amount'], $eMethod, $paidAt ?? \Clock::date());

	}

	/**
	 * La ligne qui reprend à la cagnotte ce que la note d'une échéance lui a versé, quand le producteur
	 * l'annule : un `OUT_PAYMENT`, l'inverse comptable du crédit, au moyen et au montant de la ligne
	 * `$eWalletCredit`, jamais au montant courant de l'échéance, qu'un repartage a pu changer depuis.
	 * Le solde n'est pas contrôlé : quand les livraisons ont déjà consommé le crédit, l'annulation
	 * rend la cagnotte négative, et ce solde est ce que l'adhérent doit encore.
	 *
	 * Le moyen passe par `build()` comme au crédit : un moyen que le producteur a retiré depuis refuse
	 * l'annulation (`Payment::method.allowed`), qu'il rouvre pour annuler.
	 */
	public static function prepareDebitBySchedule(\payment\Wallet $eWalletCredit): \payment\Wallet {

		$eWalletCredit->expects(['amount', 'customer' => ['structure'], 'payment' => ['method']]);

		return self::prepareBySchedule(\payment\Wallet::OUT_PAYMENT, $eWalletCredit['customer'], $eWalletCredit['amount'], $eWalletCredit['payment']['method'], \Clock::date());

	}

	private static function prepareBySchedule(string $source, \selling\Customer $eCustomer, float $amount, \payment\Method $eMethod, string $paidAt): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'source' => $source,
			'structure' => $eCustomer['structure'],
			'customer' => $eCustomer
		]);

		$eWallet->build(['amount', 'payment'], [
			'amount' => $amount,
			'method' => $eMethod['id'],
			'paidAt' => $paidAt
		]);

		return $eWallet;

	}

	/**
	 * La ligne de l'échéancier écrite (`prepareCreditBySchedule()`, `prepareDebitBySchedule()`). Une
	 * cagnotte qu'aucune signature n'a ouverte s'ouvre dans la même transaction, comme `credit()`.
	 */
	public static function createBySchedule(\payment\Wallet $eWallet): void {

		\payment\Wallet::model()->beginTransaction();

			self::enableByCustomer($eWallet['customer']);

			\payment\WalletLib::create($eWallet);

		\payment\Wallet::model()->commit();

	}

	/**
	 * L'enveloppe de l'échéancier de chacune de ces fiches, par identifiant de fiche : la somme des
	 * échéances notées réglées de ses souscriptions de l'échéancier, au mode effectif, moins la part
	 * de l'échéancier des ventes que la cagnotte a débitées (`SaleLib::getSalesSettledByWallet()`).
	 * Zéro pour une fiche sans échéancier.
	 *
	 * Toute échéance notée compte, que sa note ait crédité la cagnotte ou non : la note s'écrit
	 * avant le crédit, et la référence `wallet` après lui. Une échéance notée avant que la note
	 * crédite la compte donc aussi, sans que son argent soit dans le solde.
	 *
	 * Une vente débitée l'est entière (`SaleLib::debitWallet()`), et remboursée, son net par la
	 * cagnotte revient à zéro (`SaleLib::refundWallet()`) : seul ce net dit qu'elle a pris l'argent.
	 *
	 * @return array<int, float>
	 */
	public static function getEnvelopesByCustomers(\Collection $cCustomer): array {

		$envelopes = array_fill_keys($cCustomer->getIds(), 0.0);

		$cSubscription = Subscription::model()
			->select([
				'id', 'customerProducer', 'paymentMode', 'invoicing',
				'contract' => ['paymentMode', 'invoicing']
			])
			->whereCustomerProducer('IN', $cCustomer)
			->getCollection(NULL, NULL, 'id')
			->find(fn(Subscription $eSubscription) => Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0]));

		if($cSubscription->empty()) {
			return $envelopes;
		}

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['subscription', 'amount'])
			->whereSubscription('IN', $cSubscription)
			->wherePaidAt('!=', NULL)
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$customer = $cSubscription[$eSubscriptionPayment['subscription']['id']]['customerProducer']['id'];
			$envelopes[$customer] = round($envelopes[$customer] + $eSubscriptionPayment['amount'], 2);
		}

		$cItem = \selling\Item::model()
			->select(['sale', 'subscription', 'netPriceIncludingVat'])
			->whereSubscription('IN', $cSubscription)
			->whereIngredientOf(NULL)
			->getCollection();

		if($cItem->empty()) {
			return $envelopes;
		}

		$sales = array_values(array_unique($cItem->getColumnCollection('sale')->getIds()));
		$debited = array_fill_keys($sales, 0.0);

		$cPayment = \payment\Payment::model()
			->select(['sale', 'amountIncludingVat', 'method' => ['fqn']])
			->whereSale('IN', $sales)
			->whereStatus(\payment\Payment::PAID)
			->getCollection();

		foreach($cPayment as $ePayment) {

			if($ePayment['method']['fqn'] === \payment\MethodLib::WALLET) {
				$sale = $ePayment['sale']['id'];
				$debited[$sale] = round($debited[$sale] + $ePayment['amountIncludingVat'], 2);
			}

		}

		foreach($cItem as $eItem) {

			if($debited[$eItem['sale']['id']] > 0.0) {
				$customer = $cSubscription[$eItem['subscription']['id']]['customerProducer']['id'];
				$envelopes[$customer] = round($envelopes[$customer] - $eItem['netPriceIncludingVat'], 2);
			}

		}

		return $envelopes;

	}

	/**
	 * Ce que le solde de cette cagnotte couvre, posé sur la fiche pour que l'écran le lise sans
	 * calcul (`fillCoverageByCustomers()`).
	 */
	public static function fillCoverage(\selling\Customer $eCustomer): void {
		self::fillCoverageByCustomers(new \Collection([$eCustomer['id'] => $eCustomer]));
	}

	/**
	 * Ce que le solde de chacune de ces cagnottes couvre, posé sur sa fiche pour que l'écran le lise
	 * sans calcul. Les lectures se font pour toutes les fiches à la fois, un écran en montrant
	 * plusieurs dizaines. Le parcours d'une cagnotte suit l'ordre des dates :
	 * 1. le solde libre, le solde moins l'enveloppe de l'échéancier (`getEnvelopesByCustomers()`),
	 *    zéro tant que la cagnotte n'est pas ouverte : l'argent des échéances notées règle les ventes
	 *    de l'échéancier, pas la cagnotte libre ;
	 * 2. moins la part de la cagnotte libre des ventes de distribution livrées que la cagnotte doit
	 *    encore régler (`SaleLib::getWalletUnpaidByCustomers()`, `walletPart`), posée en `unpaid` ;
	 * 3. puis les distributions à venir de toutes les souscriptions en cagnotte de la fiche, date par
	 *    date (`getUpcomingAmountsByCustomers()`). Une date qui ne coûte rien, une commande par date
	 *    sans case, ne se compte pas comme couverte et n'arrête pas le parcours.
	 *
	 * Ce qui est posé :
	 * - `balance`, le solde, zéro tant que la cagnotte n'est pas ouverte, et `balanceFree`, le solde
	 *   libre, que tout ce qui suit compare ;
	 * - `owed`, ce que le solde libre ne règle pas des ventes livrées impayées, le retard que l'onglet
	 *   Règlements met à encaisser et que « Créditer des cagnottes » dit sur chaque rang ;
	 * - `coveredUntil`, la dernière date dont le cumul tient dans le solde, et `coveredCount`, le
	 *   nombre de distributions couvertes ;
	 * - `uncoveredAt`, la première date que le solde ne couvre pas, et `missing`, ce qui manque pour la
	 *   couvrir avec tout ce qui la précède. Sans date à venir, `missing` est ce qui manque pour les
	 *   ventes livrées impayées ;
	 * - `due`, vrai quand le solde ne règle ni la prochaine distribution ni ce qui est déjà livré :
	 *   c'est la cagnotte à recharger avant la distribution, que l'accueil de l'adhérent, l'onglet du
	 *   producteur et la page du bureau disent par la même règle ;
	 * - `upcomingAmount`, le montant de toutes les dates à venir ;
	 * - `coversSeason`, vrai quand rien ne manque, ni avant ni pendant ce qui reste de la saison ;
	 * - `beyondSeason`, le solde au-delà de la saison, qui reste dans la cagnotte : la recharge n'est
	 *   pas plafonnée au reste de la saison, la cagnotte servant aussi la boutique ;
	 * - `missingSeason`, à l'inverse, ce qui manque au solde pour régler les ventes livrées impayées et
	 *   toutes les dates à venir, que l'onglet Règlements du producteur porte en reste dû ;
	 * - `upcomingAmounts`, le montant de chaque date à venir, rangé par date, que lit le manque à une
	 *   date donnée (`getByCustomersAt()`), et `upcomingContracts`, les contrats qui en font le montant,
	 *   rangés de même, d'où la liste des contrats tire ceux qu'une cagnotte à recharger laisse à court
	 *   (`getContractsShort()`) ;
	 * - `upcomingBySubscription`, le montant à venir de chacune de ses souscriptions en cagnotte, par
	 *   identifiant, zéro pour celle qui n'a plus de date à venir : le reste à venir de chaque contrat que
	 *   l'onglet Règlements dit (`SubscriptionPaymentLib::getUpcomingByCustomer()`). Il additionne les
	 *   mêmes parts que `upcomingAmount`, rangées par souscription au lieu de l'être par date.
	 *
	 * Le maximum d'un contrat (G10-01) n'a pas de traitement à part : seules les dates engagées ont un
	 * montant, donc le parcours s'arrête de lui-même à la dernière.
	 */
	public static function fillCoverageByCustomers(\Collection $cCustomer): void {

		if($cCustomer->empty()) {
			return;
		}

		$unpaidByCustomer = array_fill_keys($cCustomer->getIds(), 0.0);

		foreach(SaleLib::getWalletUnpaidByCustomers($cCustomer) as $eSale) {
			$unpaidByCustomer[$eSale['customer']['id']] += $eSale['walletPart'];
		}

		$envelopes = self::getEnvelopesByCustomers($cCustomer);

		[$amountsByCustomer, $contractsByCustomer, $amountsBySubscription] = self::getUpcomingAmountsByCustomers($cCustomer);

		foreach($cCustomer as $eCustomer) {

			$eCustomer->expects(['id', 'wallet']);

			$unpaid = round($unpaidByCustomer[$eCustomer['id']], 2);
			$amounts = $amountsByCustomer[$eCustomer['id']];

			// Une cagnotte que rien n'a encore ouverte porte `NULL`, et ne contient rien.
			$balance = $eCustomer['wallet'] ?? 0.0;
			$balanceFree = round($balance - $envelopes[$eCustomer['id']], 2);
			$remaining = round($balanceFree - $unpaid, 2);

			$cumulated = 0.0;
			$coveredUntil = NULL;
			$coveredCount = 0;
			$uncoveredAt = NULL;
			$missing = ($remaining < 0.0) ? -$remaining : 0.0;

			foreach($amounts as $date => $amount) {

				if($amount === 0.0) {
					continue;
				}

				$cumulated = round($cumulated + $amount, 2);

				if($cumulated > $remaining) {
					$uncoveredAt = $date;
					$missing = round($cumulated - $remaining, 2);
					break;
				}

				$coveredUntil = $date;
				$coveredCount++;

			}

			$upcomingAmount = round(array_sum($amounts), 2);

			$eCustomer['balance'] = $balance;
			$eCustomer['balanceFree'] = $balanceFree;
			$eCustomer['unpaid'] = $unpaid;
			$eCustomer['owed'] = max(0.0, round($unpaid - $balanceFree, 2));
			$eCustomer['coveredUntil'] = $coveredUntil;
			$eCustomer['coveredCount'] = $coveredCount;
			$eCustomer['uncoveredAt'] = $uncoveredAt;
			$eCustomer['missing'] = $missing;
			$eCustomer['due'] = ($missing > 0.0 and $coveredCount === 0);
			$eCustomer['upcomingAmount'] = $upcomingAmount;
			$eCustomer['coversSeason'] = ($missing === 0.0);
			$eCustomer['beyondSeason'] = max(0.0, round($remaining - $upcomingAmount, 2));
			$eCustomer['missingSeason'] = max(0.0, round($upcomingAmount - $remaining, 2));
			$eCustomer['upcomingAmounts'] = $amounts;
			$eCustomer['upcomingContracts'] = $contractsByCustomer[$eCustomer['id']];
			$eCustomer['upcomingBySubscription'] = $amountsBySubscription[$eCustomer['id']];

		}

	}

	/**
	 * Les cagnottes de ces fiches, lues pour une distribution, indexées par fiche : ce que chacune couvre
	 * (`fillCoverageByCustomers()`), et `missingAt`, ce qui manque au solde libre pour régler les ventes
	 * livrées et toutes les distributions jusqu'à celle-ci comprise. Zéro quand le solde libre la couvre.
	 *
	 * Une distribution passée ne compte que les ventes livrées : ses paniers le sont ou ne se règleront
	 * plus par la cagnotte, puisque le parcours part d'aujourd'hui.
	 */
	public static function getByCustomersAt(array $customerIds, string $date): \Collection {

		if($customerIds === []) {
			return new \Collection();
		}

		$cCustomer = \selling\Customer::model()
			->select(['id', 'structure' => ['name'], 'user', 'wallet', 'name'])
			->whereId('IN', $customerIds)
			->getCollection(NULL, NULL, 'id');

		self::fillCoverageByCustomers($cCustomer);

		foreach($cCustomer as $eCustomer) {

			$cumulated = $eCustomer['unpaid'];

			foreach($eCustomer['upcomingAmounts'] as $dateUpcoming => $amount) {

				if($dateUpcoming > $date) {
					break;
				}

				$cumulated += $amount;

			}

			$eCustomer['missingAt'] = max(0.0, round($cumulated - $eCustomer['balanceFree'], 2));

		}

		return $cCustomer;

	}

	/**
	 * Le montant de chaque distribution à venir, aujourd'hui compris, que chacune de ces cagnottes
	 * règlera, rangé par date, par fiche. Une date que deux contrats du même producteur partagent
	 * additionne les deux.
	 *
	 * Le montant d'une date est celui de `SubscriptionDistributionLib::fillPeriod()`, appelé une fois
	 * par contrat sur les souscriptions de toutes ces fiches, chacune portant sa part
	 * (`amountsServed`) : la règle des deux passes, le report compté sur la date qui sert le panier,
	 * l'absence et la déduction sans panier, et sur une commande par date la somme quantité × prix
	 * figé de ses cases.
	 *
	 * Une date dont la vente de l'adhérent est déjà livrée sort du parcours : réglée, elle est déjà
	 * sortie du solde, et impayée, elle compte parmi les ventes livrées.
	 *
	 * Rend aussi, rangés de même, les contrats dont une souscription donne un montant à la date : une
	 * date qu'un contrat ne livre pas à l'adhérent ne lui doit rien. Puis les mêmes parts additionnées
	 * par souscription, chaque souscription de la fiche présente, à zéro sans date à venir.
	 *
	 * @return array{0: array<int, array<string, float>>, 1: array<int, array<string, int[]>>, 2: array<int, array<int, float>>} les montants, les contrats, puis les montants par souscription, par identifiant de fiche
	 */
	private static function getUpcomingAmountsByCustomers(\Collection $cCustomer): array {

		$amountsByCustomer = array_fill_keys($cCustomer->getIds(), []);
		$contractsByCustomer = array_fill_keys($cCustomer->getIds(), []);

		$cSubscription = self::getSubscriptionsByCustomers($cCustomer);

		$amountsBySubscription = array_fill_keys($cCustomer->getIds(), []);

		foreach($cSubscription as $eSubscription) {
			$amountsBySubscription[$eSubscription['customerProducer']['id']][$eSubscription['id']] = 0.0;
		}

		if($cSubscription->empty()) {
			return [$amountsByCustomer, $contractsByCustomer, $amountsBySubscription];
		}

		$today = \Clock::date();

		$cContract = Contract::model()
			->select(['id', 'producer', 'profile', 'absence', 'paymentMode', 'invoicing', 'startAt', 'endAt'])
			->whereId('IN', $cSubscription->getColumnCollection('contract'))
			->getCollection(NULL, NULL, 'id');

		// Par jour de vente et non par date : la vente livrée qui sort une date du parcours est celle de
		// son jour de vente.
		$amountsByShopDate = [];
		$contractsByShopDate = [];
		$subscriptionsByShopDate = [];
		$dates = [];

		foreach($cContract as $eContract) {

			$eContract['cDistribution'] = ContractLib::getDistributionsByContract($eContract);
			$eContract['cSubscription'] = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['contract']->is($eContract));

			foreach($eContract['cSubscription'] as $eSubscription) {
				$eSubscription['contract'] = $eContract;
			}

			SubscriptionDistributionLib::fillPeriod($eContract);

			foreach($eContract['cDistribution'] as $distributionId => $eDistribution) {

				$date = $eDistribution['shopDate']['deliveryDate'];

				if($date < $today) {
					continue;
				}

				$shopDateId = $eDistribution['shopDate']['id'];
				$dates[$shopDateId] = $date;

				foreach($eContract['cSubscription'] as $eSubscription) {

					$customer = $eSubscription['customerProducer']['id'];

					$amountsByShopDate[$customer][$shopDateId] = ($amountsByShopDate[$customer][$shopDateId] ?? 0.0) + $eSubscription['amountsServed'][$distributionId];
					$subscriptionsByShopDate[$customer][$shopDateId][$eSubscription['id']] = $eSubscription['amountsServed'][$distributionId];

					if($eSubscription['amountsServed'][$distributionId] !== 0.0) {
						$contractsByShopDate[$customer][$shopDateId][$eContract['id']] = $eContract['id'];
					}

				}

			}

		}

		if($dates === []) {
			return [$amountsByCustomer, $contractsByCustomer, $amountsBySubscription];
		}

		$cSaleDelivered = \selling\Sale::model()
			->select(['customer', 'shopDate'])
			->whereCustomer('IN', $cCustomer)
			->whereShopDate('IN', array_keys($dates))
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->getCollection();

		foreach($cSaleDelivered as $eSale) {
			unset($amountsByShopDate[$eSale['customer']['id']][$eSale['shopDate']['id']]);
		}

		foreach($amountsByShopDate as $customer => $amounts) {

			foreach($amounts as $shopDateId => $amount) {

				$amountsByCustomer[$customer][$dates[$shopDateId]] = round(($amountsByCustomer[$customer][$dates[$shopDateId]] ?? 0.0) + $amount, 2);
				$contractsByCustomer[$customer][$dates[$shopDateId]] = array_values(array_unique(array_merge($contractsByCustomer[$customer][$dates[$shopDateId]] ?? [], $contractsByShopDate[$customer][$shopDateId] ?? [])));

				foreach($subscriptionsByShopDate[$customer][$shopDateId] as $subscription => $amountServed) {
					$amountsBySubscription[$customer][$subscription] = round($amountsBySubscription[$customer][$subscription] + $amountServed, 2);
				}

			}

			ksort($amountsByCustomer[$customer]);

		}

		return [$amountsByCustomer, $contractsByCustomer, $amountsBySubscription];

	}

}
?>
