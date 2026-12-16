<?php
namespace shop;

/**
 * L'e-mail d'ouverture des ventes programmé (lot 12 du chantier commercialisation).
 *
 * Une boutique allumée (`emailOpen`) envoie au plus un e-mail par semaine, au jour et à l'heure qu'elle
 * choisit (`emailOpenWeekday`, `emailOpenTime`). Un envoi à l'instant S annonce les livraisons de la
 * semaine ciblée, les sept jours qui commencent le jour de S, qui remplissent à cet instant les cinq
 * conditions de la spécification (section 6) :
 * 1. la livraison tombe dans la semaine ciblée ;
 * 2. la prise de commande n'est pas fermée, elle peut ne pas être encore ouverte ;
 * 3. la date est en ligne et la boutique ouverte ;
 * 4. la date n'a figuré dans aucun envoi parti (`Date.openCampaign`) ;
 * 5. la date propose au moins un produit.
 *
 * Un envoi parti est une campagne de la source SHOP, d'origine SHOP_OPEN, une par type de client
 * (particulier, professionnel) : chaque client ne reçoit que les dates de son type.
 *
 * `Shop.emailOpenAt` porte le dernier envoi traité, parti ou non. Il sert de verrou contre une double
 * exécution de la tâche (passage conditionnel, comme `CampaignLib::sendConfirmed()`), et de repère à
 * l'allumage : l'envoi qui précède l'instant où l'on allume est marqué traité, sans quoi la tâche le
 * prendrait pour un envoi manqué.
 *
 * Tests : `shop/test/Open.t.php`.
 */
class OpenLib {

	// L'état de l'annonce d'une livraison à venir, affiché sur sa ligne
	const ANNOUNCED = 'announced';
	const PLANNED = 'planned';
	const NONE = 'none';

	// Les raisons d'un envoi qui avait des dates à annoncer et n'est pas parti
	const REASON_PRODUCT = 'product';
	const REASON_CUSTOMER = 'customer';
	const REASON_LATE = 'late';
	const REASON_LIMIT = 'limit';

	/** Un envoi que la tâche n'a pas fait partir dans l'heure ne part plus (R-15). */
	const DELAY = 3600;

	/**
	 * L'e-mail déclaré au registre de `base/mail`, personnalisé boutique par boutique.
	 */
	public static function getCustomizeTypes(): array {

		return [
			Shop::CUSTOMIZE_OPEN => [
				'variables' => ['shop', 'structure'],
				'blocks' => ['dates', 'link', 'products'],
				'shop' => TRUE,
				'accept' => fn(\structure\Structure $eStructure): bool => $eStructure->conf(\structure\Feature::class)['hasShops'],
				'example' => fn(\structure\Structure $eStructure, Shop $eShop): Shop => self::getExample($eStructure, $eShop),
				'ui' => OpenUi::class
			]
		];

	}

	/**
	 * La boutique préparée pour le panneau de personnalisation, sans toucher à celle de la page.
	 */
	public static function getExample(\structure\Structure $eStructure, Shop $eShop): Shop {

		$eShop = clone $eShop;
		$eShop['structure'] = $eStructure;

		self::prepareExample($eShop);

		return $eShop;

	}

	/**
	 * Pose sur la boutique ce que l'onglet E-mails montre du prochain envoi (R-27) : son instant
	 * (`openAt`), les dates qu'il annoncerait aujourd'hui (`cDateNext`), le nombre de clients et celui
	 * des destinataires. L'aperçu (`cDateOpen`) ne porte qu'une livraison, celle de `getExampleDate()`.
	 */
	public static function prepareExample(Shop $eShop): void {

		$eShop->expects(['structure' => ['name']]);

		// Le jour d'envoi jamais réglé prend celui que propose R-05, pour le formulaire comme pour l'aperçu
		if($eShop['emailOpenWeekday'] === NULL or $eShop['emailOpenTime'] === NULL) {
			[$eShop['emailOpenWeekday'], $eShop['emailOpenTime']] = self::getProposal($eShop);
		}

		$sendAt = self::getNextSendAt($eShop, \Clock::datetime(), self::getLastSentAt($eShop));

		self::prepareShop($eShop);

		$cDate = self::getDates($eShop, $sendAt);

		self::applyProducts($eShop, $cDate);

		$cDateNext = $cDate->find(fn(Date $eDate) => $eDate['products'] !== [], clone: FALSE);
		$cDateOpen = new \Collection([self::getExampleDate($eShop, $cDateNext, $sendAt)]);

		PointLib::applyToDates($cDateOpen);

		$eShop['openAt'] = $sendAt;
		$eShop['cDateNext'] = $cDateNext;
		$eShop['cDateOpen'] = $cDateOpen;

		// Deux requêtes que l'écran ne lit que sur une boutique allumée, et qui coûtent la population entière
		if($eShop['emailOpen']) {

			$customers = self::getCustomers($eShop);

			$eShop['openCustomers'] = count($customers);
			$eShop['openRecipients'] = count(self::applyConsent($eShop, $customers));

		} else {

			$eShop['openCustomers'] = 0;
			$eShop['openRecipients'] = 0;

		}

	}

	/**
	 * La livraison que montrent les exemples et l'aperçu, toujours dans la semaine de l'envoi `$sendAt` :
	 * la première que cet envoi annoncerait ; à défaut, la dernière livraison de la boutique, décalée dans
	 * cette semaine sur son jour, avec ses heures de commande, ses modes et ses produits ; à défaut encore,
	 * une livraison inventée le lendemain de l'envoi, close la veille à 20:00, sur les modes de la
	 * structure et sans produit. Aucune n'est enregistrée.
	 */
	public static function getExampleDate(Shop $eShop, \Collection $cDateNext, string $sendAt): Date {

		if($cDateNext->notEmpty()) {
			return $cDateNext->first();
		}

		$day = substr($sendAt, 0, 10);

		$eDateLast = Date::model()
			->select(Date::getSelection())
			->whereShop($eShop)
			->where('deliveryDate IS NOT NULL')
			->sort(['deliveryDate' => SORT_DESC, 'id' => SORT_DESC])
			->get();

		if($eDateLast->notEmpty()) {

			self::applyProducts($eShop, new \Collection([$eDateLast]));

			// Le jour de la semaine est gardé : la livraison passe au premier jour de la semaine de l'envoi qui le porte
			$shift = ((int)date('N', strtotime($eDateLast['deliveryDate'])) - (int)date('N', strtotime($day)) + 7) % 7;
			$deliveryDate = date('Y-m-d', strtotime($day.' + '.$shift.' days'));
			$days = sprintf('%+d days', (int)round((strtotime($deliveryDate) - strtotime($eDateLast['deliveryDate'])) / 86400));

			$move = fn(?string $datetime): ?string => ($datetime === NULL) ? NULL : date('Y-m-d H:i:s', strtotime($datetime.' '.$days));

			$eDateLast['deliveryDate'] = $deliveryDate;
			$eDateLast['orderStartAt'] = $move($eDateLast['orderStartAt']);
			$eDateLast['orderEndAt'] = $move($eDateLast['orderEndAt']);

			return $eDateLast;

		}

		return new Date([
			'id' => NULL,
			'shop' => $eShop,
			'deliveryDate' => date('Y-m-d', strtotime($day.' + 1 day')),
			'orderStartAt' => NULL,
			'orderEndAt' => $day.' 20:00:00',
			'points' => Point::model()
				->whereStructure($eShop['structure'])
				->whereStatus(Point::ACTIVE)
				->getColumn('id'),
			'products' => []
		]);

	}

	/**
	 * `OfferLib::getByDate()` lit les producteurs d'une boutique collective, et l'e-mail la structure qui
	 * la tient.
	 */
	public static function prepareShop(Shop $eShop): void {

		$eShop['cShare'] = $eShop->isShared() ? ShareLib::getByShop($eShop) : new \Collection();

	}

	/**
	 * Le jour d'envoi de la semaine qui contient `$date` : le dernier jour d'envoi qui ne la dépasse pas.
	 */
	public static function getSendDay(Shop $eShop, string $date): string {

		$shift = ((int)date('N', strtotime($date)) - $eShop['emailOpenWeekday'] + 7) % 7;

		return date('Y-m-d', strtotime($date.' - '.$shift.' days'));

	}

	public static function getSendAt(Shop $eShop, string $day): string {
		return $day.' '.substr($eShop['emailOpenTime'], 0, 5).':00';
	}

	/**
	 * Le dernier instant d'envoi qui ne dépasse pas `$datetime`. Les semaines se comptent en jours puis
	 * l'heure se pose : un changement d'heure ne décale pas l'envoi.
	 */
	public static function getLastSendAt(Shop $eShop, string $datetime): string {

		$day = self::getSendDay($eShop, substr($datetime, 0, 10));
		$sendAt = self::getSendAt($eShop, $day);

		if($sendAt > $datetime) {
			$sendAt = self::getSendAt($eShop, date('Y-m-d', strtotime($day.' - 7 days')));
		}

		return $sendAt;

	}

	/**
	 * `getLastSendAt()` écrit en SQL sur les colonnes de la boutique, pour que la tâche ne lise que les
	 * boutiques dont l'envoi reste à traiter. Les deux calculs doivent rendre le même instant : c'est
	 * `OpenTest::testLastSendAtSql()` qui les compare.
	 */
	public static function getLastSendAtSql(string $datetime): string {

		// emailOpenWeekday est non signé : MySQL refuse une soustraction qui passe sous zéro, d'où les huit
		// jours ajoutés avant de la retrancher (WEEKDAY() compte de 0, le jour ISO de 1)
		$today = Shop::model()->format(substr($datetime, 0, 10));
		$sendDay = 'DATE_SUB('.$today.', INTERVAL MOD(WEEKDAY('.$today.') + 8 - emailOpenWeekday, 7) DAY)';
		$sendAt = 'TIMESTAMP('.$sendDay.', TIME_FORMAT(emailOpenTime, \'%H:%i:00\'))';

		return 'CAST(IF('.$sendAt.' > '.Shop::model()->format($datetime).', '.$sendAt.' - INTERVAL 7 DAY, '.$sendAt.') AS DATETIME)';

	}

	/**
	 * Le prochain envoi qui partira, en sautant ceux que la règle des sept jours écarte (R-06). NULL
	 * quand le jour d'envoi n'est pas réglé.
	 */
	public static function getNextSendAt(Shop $eShop, string $datetime, ?string $lastSentAt): ?string {

		if(
			$eShop['emailOpenWeekday'] === NULL or
			$eShop['emailOpenTime'] === NULL
		) {
			return NULL;
		}

		$sendAt = self::getLastSendAt($eShop, $datetime);

		if(self::isPending($eShop, $sendAt, $datetime) === FALSE) {
			$sendAt = self::getSendAt($eShop, date('Y-m-d', strtotime(substr($sendAt, 0, 10).' + 7 days')));
		}

		while(self::acceptSendAt($sendAt, $lastSentAt) === FALSE) {
			$sendAt = self::getSendAt($eShop, date('Y-m-d', strtotime(substr($sendAt, 0, 10).' + 7 days')));
		}

		return $sendAt;

	}

	/**
	 * Un envoi déjà passé reste à venir tant que la tâche peut encore le faire partir.
	 */
	protected static function isPending(Shop $eShop, string $sendAt, string $datetime): bool {

		return (
			($eShop['emailOpenAt'] === NULL or $eShop['emailOpenAt'] < $sendAt) and
			strtotime($sendAt) >= strtotime($datetime) - self::DELAY
		);

	}

	/**
	 * La règle des sept jours (R-06) se compte en jours : un envoi avancé d'une heure la semaine suivante
	 * n'est pas « moins de sept jours après ».
	 */
	public static function acceptSendAt(string $sendAt, ?string $lastSentAt): bool {

		return (
			$lastSentAt === NULL or
			substr($sendAt, 0, 10) >= date('Y-m-d', strtotime(substr($lastSentAt, 0, 10).' + 7 days'))
		);

	}

	public static function getLastSentAt(Shop $eShop): ?string {

		return \selling\Campaign::model()
			->whereSourceShop($eShop)
			->whereOrigin(\selling\Campaign::SHOP_OPEN)
			->getValue(new \Sql('MAX(sentAt)'));

	}

	/**
	 * Les dates qu'un envoi à `$sendAt` annonce, sauf la condition des produits, qui demande une lecture
	 * par date (`applyProducts()`).
	 */
	public static function getDates(Shop $eShop, string $sendAt): \Collection {

		$day = substr($sendAt, 0, 10);

		// Les mêmes conditions que self::acceptDate(), que l'écran rejoue en PHP
		return Date::model()
			->select(Date::getSelection())
			->whereShop($eShop)
			->whereDeliveryDate('BETWEEN', new \Sql(Date::model()->format($day).' AND '.Date::model()->format(date('Y-m-d', strtotime($day.' + 6 days')))))
			->whereStatus(Date::ACTIVE)
			->whereOrderEndAt('>', $sendAt)
			->whereOpenCampaign(NULL)
			->sort(['deliveryDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Pose sur chaque date les noms des produits que la boutique publique y propose. Les têtes de famille
	 * n'ont pas de produit : ce sont leurs variantes qui se commandent.
	 */
	public static function applyProducts(Shop $eShop, \Collection $cDate): void {

		$eShop->expects(['cShare']);

		foreach($cDate as $eDate) {

			$eDate['shop'] = $eShop;

			$products = [];

			foreach(\catalog\OfferLib::getByDate($eDate, public: TRUE) as $eOffer) {

				// L'annonce ne nomme que ce que la boutique propose, et elle ne propose pas un produit sans taux (`OfferLib::findAvailable()`)
				if(
					$eOffer['product']->notEmpty() and
					$eOffer['product']->acceptVatRate()
				) {
					$products[] = $eOffer['product']->getName();
				}

			}

			$eDate['products'] = array_values(array_unique($products));

		}

	}

	/**
	 * Les adresses des clients de la boutique : ceux qui y ont été livrés, ou sur une boutique réservée
	 * ceux qu'elle autorise, qu'ils aient commandé ou non (R-10, R-11). La boutique d'une AMAP est réservée
	 * à ses adhérents (`Shop::acceptAmapCustomer()`) : ce sont eux, et non un ancien adhérent livré.
	 * `$type` borne au type de client.
	 */
	public static function getCustomers(Shop $eShop, ?string $type = NULL): array {

		$eShop->expects(['structure' => ['type'], 'limitCustomers', 'limitGroups']);

		if($eShop['structure']->isAmap()) {

			$emails = \selling\Customer::model()
				->whereStructure($eShop['structure'])
				->whereType($type, if: $type !== NULL)
				->whereStatus(\selling\Customer::ACTIVE)
				->whereMergedTo(NULL)
				->whereEmail('!=', NULL)
				->getColumn('email');

		} else if($eShop['limitCustomers'] !== [] or $eShop['limitGroups'] !== []) {

			$customers = $eShop['limitCustomers'];
			$groups = implode(', ', array_map(intval(...), $eShop['limitGroups']));

			$emails = \selling\Customer::model()
				->whereStructure($eShop['structure'])
				->whereType($type, if: $type !== NULL)
				->whereEmail('!=', NULL)
				->or(
					fn() => $this->whereId('IN', $customers),
					fn() => $this->where('JSON_OVERLAPS('.\selling\Customer::model()->field('groups').', \'['.$groups.']\')')
				)
				->getColumn('email');

		} else {

			$emails = \selling\Sale::model()
				->select([
					'customer' => ['type', 'email']
				])
				->whereShop($eShop)
				->wherePreparationStatus(\selling\Sale::DELIVERED)
				->group('customer')
				->getColumn('customer')
				->find(fn(\selling\Customer $eCustomer) => (
					$eCustomer['email'] !== NULL and
					($type === NULL or $eCustomer['type'] === $type)
				))
				->getColumn('email');

		}

		return array_values(array_unique(array_map(mb_strtolower(...), $emails)));

	}

	/**
	 * Parmi les clients, ceux qui peuvent recevoir une campagne de la structure qui tient la boutique
	 * (R-13). Sur une boutique collective, ce sont les contacts de la propriétaire.
	 */
	public static function getRecipients(Shop $eShop, ?string $type = NULL): array {
		return self::applyConsent($eShop, self::getCustomers($eShop, $type));
	}

	/**
	 * Les adresses qui acceptent encore les e-mails de la structure, parmi celles qu'on lui donne.
	 */
	public static function applyConsent(Shop $eShop, array $emails): array {

		if($emails === []) {
			return [];
		}

		\mail\ContactLib::applyExport();

		return \mail\Contact::model()
			->whereStructure($eShop['structure'])
			->whereEmail('IN', $emails)
			->getColumn('email');

	}

	/**
	 * Le jour d'envoi proposé à l'allumage (R-05) : celui qui aurait annoncé le plus de dates de la
	 * boutique sur les douze derniers mois. Une date compte pour un jour si ce jour tombe dans les sept
	 * jours qui finissent à sa livraison, après sa création et avant la fermeture de sa prise de
	 * commande. Rend `[jour ISO, heure]`.
	 */
	public static function getProposal(Shop $eShop): array {

		$time = $eShop['structure']->conf(\selling\Configuration::class)['emailDefaultTime'];

		$cDate = Date::model()
			->select(['createdAt', 'orderStartAt', 'orderEndAt', 'deliveryDate'])
			->whereShop($eShop)
			->whereDeliveryDate('BETWEEN', new \Sql('CURRENT_DATE - INTERVAL 12 MONTH AND CURRENT_DATE - INTERVAL 1 DAY'))
			->whereOrderEndAt('!=', NULL)
			->getCollection();

		if($cDate->notEmpty()) {

			$time ??= '08:00:00';

			$scores = array_fill(1, 7, 0);

			foreach($cDate as $eDate) {

				foreach(range(0, 6) as $shift) {

					$day = date('Y-m-d', strtotime($eDate['deliveryDate'].' - '.$shift.' days'));
					$sendAt = $day.' '.substr($time, 0, 5).':00';

					if($sendAt >= $eDate['createdAt'] and $sendAt < $eDate['orderEndAt']) {
						$scores[(int)date('N', strtotime($day))]++;
					}

				}

			}

			return [array_search(max($scores), $scores), substr($time, 0, 5)];

		}

		$eDate = Date::model()
			->select(['orderStartAt', 'orderEndAt', 'deliveryDate'])
			->whereShop($eShop)
			->whereDeliveryDate('>=', \Clock::date())
			->whereOrderStartAt('!=', NULL)
			->whereOrderEndAt('!=', NULL)
			->sort(['deliveryDate' => SORT_ASC])
			->get();

		if($eDate->empty()) {
			return [(int)date('N', strtotime(\Clock::date().' + 1 day')), substr($time ?? '08:00', 0, 5)];
		}

		// Sans historique, le lendemain de l'ouverture de la prochaine date, s'il l'annonce encore ; sinon
		// le jour même de l'ouverture (repli tranché par la spécification, sans mesure possible)
		$time ??= substr($eDate['orderStartAt'], 11, 5);
		$day = date('Y-m-d', strtotime(substr($eDate['orderStartAt'], 0, 10).' + 1 day'));
		$sendAt = $day.' '.substr($time, 0, 5).':00';

		if(
			$sendAt >= $eDate['orderEndAt'] or
			$day < date('Y-m-d', strtotime($eDate['deliveryDate'].' - 6 days')) or
			$day > $eDate['deliveryDate']
		) {
			$day = substr($eDate['orderStartAt'], 0, 10);
			$time = substr($eDate['orderStartAt'], 11, 5);
		}

		return [(int)date('N', strtotime($day)), substr($time, 0, 5)];

	}

	/**
	 * Appelé par `ShopLib::update()` quand le réglage change : l'envoi qui précède est marqué traité, pour
	 * que l'allumage ne fasse rien partir sur-le-champ (R-02) et que la tâche n'y voie pas un envoi
	 * manqué.
	 */
	public static function prepareUpdate(Shop $eShop, array &$properties): void {

		if(
			array_intersect($properties, ['emailOpen', 'emailOpenWeekday', 'emailOpenTime']) === [] or
			$eShop['emailOpen'] === FALSE
		) {
			return;
		}

		$eShop->expects(['emailOpenWeekday', 'emailOpenTime']);

		$eShop['emailOpenAt'] = self::getLastSendAt($eShop, \Clock::datetime());
		$properties[] = 'emailOpenAt';

	}

	/**
	 * Ce qu'une livraison doit tenir pour qu'un envoi l'annonce, hors de sa semaine et de sa boutique :
	 * en ligne, et sa prise de commande encore ouverte à l'instant de l'envoi. `getDates()` pose les
	 * mêmes conditions en SQL pour choisir les livraisons à annoncer ; l'écran les rejoue ici sur des
	 * livraisons déjà chargées, pour dire ce qui partira. Les deux ne peuvent pas diverger sans que
	 * l'écran annonce un envoi qui n'aura pas lieu.
	 */
	public static function acceptDate(Date $eDate, string $sendAt): bool {
		return ($eDate['status'] === Date::ACTIVE and $eDate['orderEndAt'] !== NULL and $eDate['orderEndAt'] > $sendAt);
	}

	/**
	 * L'état de l'annonce des livraisons à venir, indexé par date, pour leurs lignes (R-28). Vide quand
	 * l'e-mail de la boutique est éteint.
	 */
	public static function getAnnounces(Shop $eShop, \Collection $cDate): array {

		if($eShop['emailOpen'] === FALSE) {
			return [];
		}

		$campaigns = $cDate->getColumnCollection('openCampaign')->getIds();

		$cCampaign = ($campaigns === []) ?
			new \Collection() :
			\selling\Campaign::model()
				->select(['id', 'sentAt', 'scheduled', 'consent', 'limited'])
				->whereId('IN', $campaigns)
				->getCollection(index: 'id');

		$now = \Clock::datetime();
		$lastSentAt = self::getLastSentAt($eShop);

		$announces = [];

		foreach($cDate as $eDate) {

			if($eDate['deliveryDate'] === NULL) {
				continue;
			}

			if($eDate['openCampaign']->notEmpty()) {

				$eCampaign = $cCampaign[$eDate['openCampaign']['id']];

				$announces[$eDate['id']] = [
					'state' => self::ANNOUNCED,
					'at' => $eCampaign['sentAt'],
					'recipients' => \selling\CampaignLib::countSent($eCampaign)
				];

				continue;

			}

			$sendAt = self::getSendAt($eShop, self::getSendDay($eShop, $eDate['deliveryDate']));

			$planned = (
				$eShop->isClosedToCustomers() === FALSE and
				($sendAt > $now or self::isPending($eShop, $sendAt, $now)) and
				self::acceptSendAt($sendAt, $lastSentAt) and
				self::acceptDate($eDate, $sendAt)
			);

			$announces[$eDate['id']] = [
				'state' => $planned ? self::PLANNED : self::NONE,
				'at' => $sendAt
			];

		}

		return $announces;

	}

	/**
	 * La tâche planifiée, chaque minute : chaque boutique allumée dont l'instant d'envoi est passé et
	 * pas encore traité. Une boutique fermée voit aussi son envoi traité, sans rien envoyer (R-26) :
	 * rouverte après l'heure, elle prendrait sinon cet envoi pour un envoi manqué.
	 */
	public static function send(): void {

		$now = \Clock::datetime();

		// La condition ne demande pas « l'envoi est maintenant » mais « il n'a pas été traité » : un envoi
		// manqué pendant une panne de la tâche remonte encore, et part en notification de retard.
		// Seule la liste se lit sur tout le parc, et chaque boutique se relit puis envoie sous sa structure
		// (`runInStructure()`)
		$cShopListed = Shop::model()
			->select(['id', 'structure'])
			->whereEmailOpen(TRUE)
			->whereStatus('IN', [Shop::OPEN, Shop::CLOSED])
			->where('emailOpenAt IS NULL OR emailOpenAt < '.self::getLastSendAtSql($now))
			->getCollection();

		foreach($cShopListed as $eShopListed) {

			\structure\StructureLib::runInStructure($eShopListed['structure'], migrate: FALSE, closure: function() use($eShopListed, $now) {

				$eShop = Shop::model()
					->select(Shop::getSelection() + [
						'structure' => \structure\StructureElement::getSelection()
					])
					->whereEmailOpen(TRUE)
					->whereStatus('IN', [Shop::OPEN, Shop::CLOSED])
					->whereId($eShopListed['id'])
					->get();

				if($eShop->empty()) {
					return;
				}

				$sendAt = self::getLastSendAt($eShop, $now);

				// Le passage conditionnel garde d'une double exécution de la tâche (CL-18)
				if(ShopLib::updateEmailOpenAt($eShop, $sendAt) === FALSE) {
					return;
				}

				self::sendShop($eShop, $sendAt, $now);

			});

		}

	}

	public static function sendShop(Shop $eShop, string $sendAt, string $now): void {

		// La question de l'écran (`getAnnounces()`) : une boutique fermée, ou que l'AMAP a éteinte, ne prend aucune commande à annoncer.
		if(
			$eShop->isClosedToCustomers() or
			self::acceptSendAt($sendAt, self::getLastSentAt($eShop)) === FALSE
		) {
			return;
		}

		self::prepareShop($eShop);

		$cDate = self::getDates($eShop, $sendAt);

		if($cDate->empty()) {
			return;
		}

		$eStructure = $eShop['structure'];

		if(strtotime($now) - strtotime($sendAt) > self::DELAY) {
			self::notify($eShop, $sendAt, self::REASON_LATE, $cDate);
			return;
		}

		self::applyProducts($eShop, $cDate);

		$cDateEmpty = $cDate->find(fn(Date $eDate) => $eDate['products'] === []);
		$cDateAnnounced = $cDate->find(fn(Date $eDate) => $eDate['products'] !== []);

		if($cDateAnnounced->empty()) {
			self::notify($eShop, $sendAt, self::REASON_PRODUCT, $cDateEmpty);
			return;
		}

		PointLib::applyToDates($cDateAnnounced);

		$types = [];

		foreach([\selling\Customer::PRIVATE, \selling\Customer::PRO] as $type) {

			$cDateType = $cDateAnnounced->find(fn(Date $eDate) => $eDate['type'] === $type, clone: FALSE);

			if($cDateType->empty()) {
				continue;
			}

			$to = self::getRecipients($eShop, $type);

			if($to !== []) {
				$types[$type] = [$cDateType, $to];
			}

		}

		if($types === []) {
			self::notify($eShop, $sendAt, self::REASON_CUSTOMER, $cDateAnnounced);
			return;
		}

		$already = \selling\CampaignLib::countScheduled($eStructure, $now);
		$attempt = array_sum(array_map(fn(array $type) => count($type[1]), $types));

		if($already + $attempt > $eStructure->getCampaignLimit()) {
			self::notify($eShop, $sendAt, self::REASON_LIMIT, $cDateAnnounced, ['already' => $already, 'attempt' => $attempt]);
			return;
		}

		$eCustomize = \mail\CustomizeLib::getExisting(new \mail\Customize([
			'type' => Shop::CUSTOMIZE_OPEN,
			'structure' => $eStructure,
			'shop' => $eShop
		]));

		$cCampaign = new \Collection();

		foreach($types as [$cDateType, $to]) {
			$cCampaign[] = self::sendCampaign($eShop, $eCustomize, $cDateType, $to, $sendAt, $now);
		}

		self::report($eShop, $eCustomize, $cCampaign, $cDateAnnounced->find(fn(Date $eDate) => $eDate['openCampaign']->notEmpty(), clone: FALSE), $cDateEmpty);

	}

	protected static function sendCampaign(Shop $eShop, \mail\Customize $eCustomize, \Collection $cDate, array $to, string $sendAt, string $now): \selling\Campaign {

		$eStructure = $eShop['structure'];

		[$title, $text] = OpenUi::getMail($eShop, $eCustomize, $cDate, $sendAt);

		$eCampaign = new \selling\Campaign([
			'structure' => $eStructure,
			'source' => \selling\Campaign::SHOP,
			'sourceShop' => $eShop,
			'sourceGroup' => new \selling\CustomerGroup(),
			'sourcePeriod' => NULL,
			'origin' => \selling\Campaign::SHOP_OPEN,
			'to' => $to,
			// Le sujet d'une personnalisation va jusqu'à 150 caractères avant remplacement des variables,
			// celui d'une campagne s'arrête à 100 : seule la trace est coupée, l'e-mail garde le sien
			'subject' => mb_substr($title, 0, 100),
			'content' => new \editor\XmlLib()->fromHtml(OpenUi::getCampaignContent($text)),
			'status' => \selling\Campaign::SENT,
			'scheduledAt' => $now,
			'sentAt' => $now
		]);

		\selling\CampaignLib::create($eCampaign);

		foreach($cDate as $eDate) {
			DateLib::updateOpenCampaign($eDate, $eCampaign);
		}

		\selling\CampaignLib::sendRecipients(
			$eCampaign,
			fn(string $to) => OpenUi::getMail($eShop, $eCustomize, $cDate, $sendAt, \mail\ContactUi::unsubscribe($eStructure, $to)),
			$eShop['email'] ?? $eStructure['legalEmail']
		);

		$eCampaign['cDate'] = $cDate;

		return $eCampaign;

	}

	/**
	 * Compte rendu et avis partent à l'adresse de la boutique, sinon à celle de la structure, comme la
	 * synthèse de fin de prise de commande (R-25), et ne partent pas sans adresse (CL-28).
	 */
	protected static function getReportTo(Shop $eShop): ?string {
		return $eShop['email'] ?? $eShop['structure']['legalEmail'];
	}

	protected static function report(Shop $eShop, \mail\Customize $eCustomize, \Collection $cCampaign, \Collection $cDate, \Collection $cDateEmpty): void {

		$to = self::getReportTo($eShop);

		if($to === NULL) {
			return;
		}

		foreach($cCampaign as $eCampaign) {
			$eCampaign['sent'] = \selling\CampaignLib::countSent($eCampaign);
		}

		new \mail\SendLib()
			->setTo($to)
			->setContent(...OpenUi::getReport($eShop, $eCustomize, $cCampaign, $cDate, $cDateEmpty))
			->send();

	}

	protected static function notify(Shop $eShop, string $sendAt, string $reason, \Collection $cDate, array $limit = []): void {

		$to = self::getReportTo($eShop);

		if($to === NULL) {
			return;
		}

		new \mail\SendLib()
			->setTo($to)
			->setContent(...OpenUi::getNotice($eShop, $sendAt, $reason, $cDate, $limit))
			->send();

	}

}
?>
