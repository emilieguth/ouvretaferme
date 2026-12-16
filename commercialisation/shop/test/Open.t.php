<?php
namespace shop;

/**
 * L'e-mail d'ouverture des ventes programmé (`OpenLib`, lot 12 du chantier commercialisation).
 *
 * Quatre familles de cas :
 * - l'instant d'envoi : jour de la semaine, heure, envoi encore en attente dans l'heure qui suit, règle
 *   des sept jours comptée en jours (R-06), changement d'heure ;
 * - les dates qu'un envoi annonce, les quatre conditions que porte la requête (section 6 de la
 *   spécification), la cinquième, les produits, se vérifiant à l'envoi ;
 * - l'allumage, qui marque traité l'envoi qui le précède (R-02) ;
 * - la tâche : une campagne par type de client, la date marquée, la double exécution (CL-18), et
 *   chacun des envois qui avaient des dates et ne partent pas.
 *
 * Les envois se font sur une boutique posée dans la transaction avec ses clients particuliers livrés,
 * en `example.org`, domaine réservé où rien n'est délivré : la boutique est allumée dans la
 * transaction, annulée en tearDown(), comme les campagnes et les e-mails. En dev, `SendLib`
 * n'envoie de toute façon qu'aux adresses de `MailSetting::$devSendOnly`.
 *
 * Lancement : dev/test package=shop file=Open
 */
class OpenTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		// Une autre boutique allumée ferait partir ses propres envois dans send(), dans la transaction
		Shop::model()
			->whereEmailOpen(TRUE)
			->update(['emailOpen' => FALSE]);

	}

	private function createShop(): Shop {

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-open-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		ShopLib::create($eShop);

		return $this->getShop($eShop['id']);

	}

	/**
	 * Une boutique aux clients livrés, particuliers seulement : trois clients, dont deux avec une
	 * adresse, chacun avec une vente livrée sur une date passée. La création d'un client avec une
	 * adresse lui pose son contact, qui accepte les e-mails.
	 */
	private function createShopWithCustomers(): Shop {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, date('Y-m-d', \Clock::shift('-14 days')));

		foreach(['open-ai-'.uniqid().'@example.org', 'open-ai-'.uniqid().'@example.org', NULL] as $email) {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'firstName' => 'Client',
				'lastName' => 'Ouverture '.uniqid(),
				'email' => $email,
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR')
			]);

			// Sans build() : il jugerait le nom, l'adresse e-mail et le pays que saisit l'utilisateur ; le test pose des particuliers complets, et seule compte leur place parmi les destinataires
			\selling\CustomerLib::create($eCustomer);

			// Sans build() : il jugerait le client et alignerait la date de livraison sur la date de boutique ; le test pose en direct une vente déjà livrée, sans article et aux montants fixés, pour l'historique d'achat du client
			\selling\SaleLib::create(new \selling\Sale([
				'structure' => $this->eStructure,
				'profile' => \selling\Sale::SALE,
				'customer' => $eCustomer,
				'type' => \selling\Customer::PRIVATE,
				'taxes' => \selling\Sale::INCLUDING,
				'hasVat' => TRUE,
				'vatApplication' => \selling\Sale::NORMAL,
				'preparationStatus' => \selling\Sale::DELIVERED,
				'deliveredAt' => $eDate['deliveryDate'],
				'shop' => $eShop,
				'shopDate' => $eDate,
				'shopShared' => FALSE,
				'priceIncludingVat' => 12.0,
				'priceExcludingVat' => 10.0
			]));

		}

		return $this->getShop($eShop['id']);

	}

	private function getShop(int $id): Shop {

		$eShop = ShopLib::getById($id);
		$eShop['structure'] = $this->eStructure;

		return $eShop;

	}

	private function createDate(Shop $eShop, ?string $deliveryDate, array $properties = []): Date {

		$eDate = new Date($properties + [
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 day')),
			'orderEndAt' => ($deliveryDate === NULL) ? NULL : $deliveryDate.' 06:00:00',
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	/** Un produit actif de la structure, posé dans la transaction : le test ne dépend pas du catalogue qu'elle tient. */
	private function createProduct(): \product\Product {

		$vat = array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure));
		$this->assertTrue($vat !== FALSE, 'le pays de la structure connait le taux de TVA 5,5 %');

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::OTHER,
			'name' => 'Produit du décor '.uniqid(),
			'vat' => (int)$vat,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => TRUE,
			'proPrice' => 2.0,
		]);

		// Sans build() : il jugerait l'unité (une unité de la structure), la TVA (un taux du pays) et les prix des canaux ouverts ; le test fixe la TVA à 5,5 %, aucune unité et les deux prix, et ne veut qu'un produit vendable à proposer
		\product\ProductLib::create($eProduct);

		return \product\ProductLib::getById($eProduct['id']);

	}

	private function createOffer(Shop $eShop, Date $eDate, string $type = \catalog\Offer::PRIVATE): void {

		$eOffer = new \catalog\Offer([
			'structure' => $this->eStructure,
			'type' => $type,
			'shop' => $eShop,
			'date' => $eDate,
			'catalog' => new \catalog\Catalog(),
			'product' => $this->createProduct(),
			'price' => 1.0,
			'priceInitial' => NULL
		]);

		\catalog\OfferLib::create($eOffer);

	}

	/**
	 * Allume la boutique sur un instant d'envoi déjà passé de cinq minutes, sans passer par
	 * `ShopLib::update()`, qui le marquerait traité (R-02) : c'est l'état d'une boutique allumée avant.
	 */
	private function switchOn(Shop $eShop, string $sendAt): Shop {

		Shop::model()->update($eShop, [
			'emailOpen' => TRUE,
			'emailOpenWeekday' => (int)date('N', strtotime($sendAt)),
			'emailOpenTime' => substr($sendAt, 11, 8),
			'emailOpenAt' => NULL
		]);

		return $this->getShop($eShop['id']);

	}

	private function getCampaigns(Shop $eShop): \Collection {

		return \selling\Campaign::model()
			->select(\selling\Campaign::getSelection())
			->whereSourceShop($eShop)
			->whereOrigin(\selling\Campaign::SHOP_OPEN)
			->getCollection();

	}

	private function getOpenCampaign(Date $eDate): \selling\Campaign {

		return Date::model()
			->select(['openCampaign'])
			->whereId($eDate)
			->get()['openCampaign'];

	}

	// ---- L'instant d'envoi

	public function testSendTimes(): void {

		// Le mercredi à 8 h ; le 22/09/2026 est un mardi
		$eShop = new Shop([
			'emailOpenWeekday' => 3,
			'emailOpenTime' => '08:00:00',
			'emailOpenAt' => NULL
		]);

		$this->assertEquals('2026-09-16', OpenLib::getSendDay($eShop, '2026-09-22'), 'le jour d\'envoi d\'un mardi est le mercredi qui le précède');
		$this->assertEquals('2026-09-23', OpenLib::getSendDay($eShop, '2026-09-23'), 'le jour d\'envoi d\'un mercredi est lui-même');
		$this->assertEquals('2026-09-23', OpenLib::getSendDay($eShop, '2026-09-29'), 'la semaine ciblée compte sept jours à partir du jour d\'envoi');

		$this->assertEquals('2026-09-16 08:00:00', OpenLib::getLastSendAt($eShop, '2026-09-23 07:59:00'), 'l\'envoi du jour ne compte qu\'à son heure');
		$this->assertEquals('2026-09-23 08:00:00', OpenLib::getLastSendAt($eShop, '2026-09-23 08:00:00'), 'l\'envoi du jour compte dès son heure');

		$this->assertEquals('2026-09-23 08:00:00', OpenLib::getNextSendAt($eShop, '2026-09-22 12:00:00', NULL), 'prochain envoi');

		// Passé de trente minutes et pas encore traité, l'envoi est encore à venir ; au-delà de l'heure, il ne part plus (R-15)
		$this->assertEquals('2026-09-23 08:00:00', OpenLib::getNextSendAt($eShop, '2026-09-23 08:30:00', NULL), 'un envoi pas encore traité reste à venir dans l\'heure');
		$this->assertEquals('2026-09-30 08:00:00', OpenLib::getNextSendAt($eShop, '2026-09-23 09:30:00', NULL), 'un envoi manqué de plus d\'une heure ne part plus');

		$eShop['emailOpenAt'] = '2026-09-23 08:00:00';
		$this->assertEquals('2026-09-30 08:00:00', OpenLib::getNextSendAt($eShop, '2026-09-23 08:30:00', NULL), 'un envoi traité n\'est plus à venir');

		// R-06 : un envoi parti le vendredi 18 écarte le mercredi 23, moins de sept jours après
		$eShop['emailOpenAt'] = NULL;
		$this->assertEquals('2026-09-30 08:00:00', OpenLib::getNextSendAt($eShop, '2026-09-22 12:00:00', '2026-09-18 10:00:00'), 'R-06 n\'écarte pas l\'envoi qui suit de moins de sept jours');
		$this->assertTrue(OpenLib::acceptSendAt('2026-09-25 07:00:00', '2026-09-18 10:00:00'), 'R-06 se compte en jours : avancer l\'heure d\'une semaine sur l\'autre ne saute pas un envoi');

		$this->assertEquals(NULL, OpenLib::getNextSendAt(new Shop(['emailOpenWeekday' => NULL, 'emailOpenTime' => NULL, 'emailOpenAt' => NULL]), '2026-09-22 12:00:00', NULL), 'sans jour d\'envoi, pas de prochain envoi');

		// Le passage à l'heure d'hiver, le dimanche 25/10/2026, ne décale pas l'envoi du dimanche
		$eShop = new Shop([
			'emailOpenWeekday' => 7,
			'emailOpenTime' => '08:00:00',
			'emailOpenAt' => '2026-10-18 08:00:00'
		]);

		$this->assertEquals('2026-10-25 08:00:00', OpenLib::getNextSendAt($eShop, '2026-10-19 12:00:00', '2026-10-18 08:00:00'), 'le changement d\'heure décale l\'envoi');
		$this->assertEquals('2026-11-01 08:00:00', OpenLib::getLastSendAt($eShop, '2026-11-01 09:00:00'), 'le changement d\'heure décale l\'envoi suivant');

	}

	/**
	 * La tâche filtre en SQL les boutiques dont l'envoi reste à traiter : l'expression doit rendre
	 * l'instant de `getLastSendAt()` pour tout jour, toute heure et tout instant, y compris les deux
	 * changements d'heure et le passage d'année.
	 */
	public function testLastSendAtSql(): void {

		$eShop = $this->createShop();

		$datetimes = [
			'2026-09-22 12:00:00', '2026-09-23 07:59:00', '2026-09-23 08:00:00', '2026-09-27 23:59:00',
			'2026-09-28 00:00:00', '2026-10-25 08:30:00', '2026-03-29 02:30:00', '2026-11-01 09:00:00',
			'2026-12-31 23:59:00', '2027-01-01 00:00:00'
		];

		$mismatches = [];

		foreach([1, 3, 7] as $weekday) {

			foreach(['00:00:00', '08:00:00', '23:59:00'] as $time) {

				Shop::model()->update($eShop, [
					'emailOpenWeekday' => $weekday,
					'emailOpenTime' => $time
				]);

				$eShop['emailOpenWeekday'] = $weekday;
				$eShop['emailOpenTime'] = $time;

				foreach($datetimes as $datetime) {

					$expected = OpenLib::getLastSendAt($eShop, $datetime);
					$found = Shop::model()
						->select(['lastSendAt' => new \Sql(OpenLib::getLastSendAtSql($datetime))])
						->whereId($eShop)
						->get()['lastSendAt'];

					if($found !== $expected) {
						$mismatches[] = 'jour '.$weekday.' à '.$time.' le '.$datetime.' : '.$found.' au lieu de '.$expected;
					}

				}

			}

		}

		$this->assertEquals([], $mismatches, 'l\'expression SQL diverge de getLastSendAt() : '.implode(', ', $mismatches));

	}

	// ---- Les dates annoncées

	public function testDates(): void {

		$eShop = $this->createShop();

		$day = date('Y-m-d', strtotime('+1 day'));
		$sendAt = $day.' 08:00:00';

		$in = fn(int $shift) => date('Y-m-d', strtotime($day.' + '.$shift.' days'));

		$eDateFirst = $this->createDate($eShop, $in(0), ['orderEndAt' => $in(0).' 20:00:00']);
		$eDateLast = $this->createDate($eShop, $in(6));
		$eDateNotOpen = $this->createDate($eShop, $in(3), ['orderStartAt' => $in(2).' 10:00:00']);

		$this->createDate($eShop, $in(7));
		$this->createDate($eShop, $in(-1));
		$this->createDate($eShop, $in(2), ['status' => Date::INACTIVE]);
		$this->createDate($eShop, $in(0), ['orderEndAt' => $in(0).' 07:00:00']);
		$this->createDate($eShop, NULL);

		$eDateAnnounced = $this->createDate($eShop, $in(4));

		Date::model()->update($eDateAnnounced, [
			'openCampaign' => new \selling\Campaign(['id' => 1])
		]);

		$this->assertEquals(
			[$eDateFirst['id'], $eDateNotOpen['id'], $eDateLast['id']],
			OpenLib::getDates($eShop, $sendAt)->getIds(),
			'dates annoncées : la semaine ciblée, en ligne, prise de commande pas fermée à l\'envoi même si pas encore ouverte, jamais annoncées'
		);

	}

	public function testAnnouncesFollowDates(): void {

		$sendAt = date('Y-m-d', strtotime('+1 day')).' 08:00:00';
		$in = fn(int $shift) => date('Y-m-d', strtotime(substr($sendAt, 0, 10).' + '.$shift.' days'));

		$eShop = $this->switchOn($this->createShop(), $sendAt);

		$eDateActive = $this->createDate($eShop, $in(2));
		$eDateInactive = $this->createDate($eShop, $in(2), ['status' => Date::INACTIVE]);
		$eDateEndless = $this->createDate($eShop, $in(2), ['orderEndAt' => NULL]);

		$cDate = Date::model()
			->select(Date::getSelection())
			->whereId('IN', [$eDateActive, $eDateInactive, $eDateEndless])
			->getCollection(index: 'id');

		$announces = OpenLib::getAnnounces($eShop, $cDate);

		$this->assertEquals(OpenLib::PLANNED, $announces[$eDateActive['id']]['state'], 'une date en ligne de la semaine ciblée ne se dit pas annoncée au prochain envoi');
		$this->assertEquals(OpenLib::NONE, $announces[$eDateInactive['id']]['state'], 'une date hors ligne se dit annoncée au prochain envoi, que la tâche ne lui fera pas');
		$this->assertEquals(OpenLib::NONE, $announces[$eDateEndless['id']]['state'], 'une date sans fin de prise de commande se dit annoncée au prochain envoi, que la tâche ne lui fera pas');

		// `sendShop()` n'envoie rien pour une boutique fermée, et l'écran ne dit pas le contraire
		$eShop['status'] = Shop::CLOSED;

		$this->assertEquals(OpenLib::NONE, OpenLib::getAnnounces($eShop, $cDate)[$eDateActive['id']]['state'], 'une livraison d\'une boutique fermée se dit annoncée au prochain envoi, que la tâche ne lui fera pas');

	}

	// ---- L'allumage

	public function testSwitchOnMarksLastSendProcessed(): void {

		$eShop = $this->createShop();

		$eShop['emailOpen'] = TRUE;
		$eShop['emailOpenWeekday'] = (int)date('N');
		$eShop['emailOpenTime'] = '00:00:00';

		ShopLib::update($eShop, ['emailOpen', 'emailOpenWeekday', 'emailOpenTime']);

		$eShopRead = $this->getShop($eShop['id']);

		$this->assertEquals(date('Y-m-d').' 00:00:00', $eShopRead['emailOpenAt'], 'l\'allumage ne marque pas traité l\'envoi du jour, déjà passé, qui partirait sur-le-champ (R-02)');

		$eShopRead['emailOpen'] = FALSE;

		ShopLib::update($eShopRead, ['emailOpen']);

		$this->assertEquals(date('Y-m-d').' 00:00:00', $this->getShop($eShop['id'])['emailOpenAt'], 'l\'extinction touche au dernier envoi traité');

	}

	// ---- La tâche

	public function testSend(): void {

		$sendAt = date('Y-m-d H:i', strtotime('-5 minutes')).':00';
		$day = substr($sendAt, 0, 10);

		$eShop = $this->switchOn($this->createShopWithCustomers(), $sendAt);

		$eDateProducts = $this->createDate($eShop, date('Y-m-d', strtotime($day.' + 2 days')));
		$this->createOffer($eShop, $eDateProducts);

		$eDateEmpty = $this->createDate($eShop, date('Y-m-d', strtotime($day.' + 3 days')));

		// Un type de client que la boutique n'a pas livré : la date reste sans annonce
		$eDatePro = $this->createDate($eShop, date('Y-m-d', strtotime($day.' + 4 days')), ['type' => Date::PRO]);
		$this->createOffer($eShop, $eDatePro, \catalog\Offer::PRO);

		$recipients = OpenLib::getRecipients($eShop, \selling\Customer::PRIVATE);
		$this->assertTrue(count($recipients) > 0, 'la boutique du décor n\'a aucun client particulier qui accepte les e-mails, le test n\'envoie rien');

		// L'onglet E-mails annonce l'envoi en attente et les dates qui ont un produit, de chaque type : la sans produit n'y est pas
		$eShopExample = OpenLib::getExample($this->eStructure, $eShop);

		$this->assertEquals([$eDateProducts['id'], $eDatePro['id']], $eShopExample['cDateNext']->getIds(), 'le prochain envoi n\'annonce pas les dates avec produit, de chaque type');

		$h = OpenUi::getBlock($eShopExample, new \mail\Customize());
		$this->assertTrue($h !== '', 'l\'onglet E-mails ne rend rien');

		OpenLib::send();

		$cCampaign = $this->getCampaigns($eShop);

		$this->assertEquals(1, $cCampaign->count(), 'une campagne par type de client qui a des destinataires');

		$eCampaign = $cCampaign->first();

		$this->assertEquals(\selling\Campaign::SENT, $eCampaign['status'], 'la campagne n\'est pas marquée partie');
		$this->assertEquals(count($recipients), $eCampaign['scheduled'], 'la campagne ne compte pas les clients particuliers qui acceptent les e-mails');
		$this->assertEquals($eCampaign['id'], $this->getOpenCampaign($eDateProducts)['id'], 'la date annoncée ne porte pas sa campagne');
		$this->assertTrue($this->getOpenCampaign($eDateEmpty)->empty(), 'une date sans produit est marquée annoncée');
		$this->assertTrue($this->getOpenCampaign($eDatePro)->empty(), 'une date professionnelle est marquée annoncée alors qu\'aucun professionnel n\'a reçu l\'e-mail');

		$eShop = $this->getShop($eShop['id']);
		$this->assertEquals($sendAt, $eShop['emailOpenAt'], 'l\'envoi n\'est pas marqué traité');

		// CL-18 : la tâche relancée sur le même instant ne refait rien
		OpenLib::send();
		OpenLib::sendShop($eShop, $sendAt, \Clock::datetime());

		$this->assertEquals(1, $this->getCampaigns($eShop)->count(), 'une seconde exécution de la tâche renvoie l\'e-mail');

		// L'état des lignes de livraison
		$cDate = Date::model()
			->select(Date::getSelection())
			->whereId('IN', [$eDateProducts, $eDateEmpty, $eDatePro])
			->getCollection(index: 'id');

		$announces = OpenLib::getAnnounces($eShop, $cDate);

		$this->assertEquals(OpenLib::ANNOUNCED, $announces[$eDateProducts['id']]['state'], 'la date annoncée ne se dit pas annoncée');
		$this->assertEquals(count($recipients), $announces[$eDateProducts['id']]['recipients'], 'le nombre de clients de la date annoncée');

		// Le webhook compte dans `failed` les retours d'erreur, bien après l'envoi : ils ne retirent personne de ceux qui l'ont reçu
		\selling\Campaign::model()->update($eCampaign, ['failed' => new \Sql('failed + 1')]);

		$this->assertEquals(count($recipients), OpenLib::getAnnounces($eShop, $cDate)[$eDateProducts['id']]['recipients'], 'un retour d\'erreur du webhook retire un client de ceux qui ont reçu l\'annonce');
		$this->assertEquals(OpenLib::NONE, $announces[$eDateEmpty['id']]['state'], 'une date que l\'envoi de sa semaine a laissée ne se dit pas sans annonce');

		$eShop['emailOpen'] = FALSE;
		$this->assertEquals([], OpenLib::getAnnounces($eShop, $cDate), 'une boutique éteinte montre l\'état de ses annonces');

	}

	/**
	 * La boutique d'une AMAP qui a éteint sa fonction boutique reste ouverte en base, et ses clients n'y commandent
	 * pas (`Shop::isClosedToCustomers()`) : la tâche ne l'annonce pas, et l'écran ne dit aucun envoi prévu. Une boutique
	 * du décor à qui il ne manque rien pour partir, comme celle de `testSend()`, reçoit ici une structure d'AMAP sans
	 * ligne de configuration AMAP : ses fonctionnalités sont les défauts de `amap\Configuration`, boutique éteinte.
	 */
	public function testAmapShopTurnedOffIsNotAnnounced(): void {

		$sendAt = date('Y-m-d H:i', strtotime('-5 minutes')).':00';

		$eShop = $this->switchOn($this->createShopWithCustomers(), $sendAt);

		$eDate = $this->createDate($eShop, date('Y-m-d', strtotime(substr($sendAt, 0, 10).' + 2 days')));
		$this->createOffer($eShop, $eDate);

		$eShop['structure'] = (clone $this->eStructure)->merge(['type' => \structure\Structure::AMAP]);

		// `readByStructure()` rend un élément sans `features` pour une structure sans ligne, quand le mémo y range les défauts ;
		// il s'oublie en fin de méthode, les autres méthodes du fichier partageant l'identifiant de la structure du décor
		\amap\ConfigurationLib::memorizeByStructures(new \Collection([$eShop['structure']]));

		if($this->assertDecorPresent($eShop['status'] === Shop::OPEN and $eShop->acceptAmapShop() === FALSE, 'une boutique ouverte en base, dont l\'AMAP a éteint la fonction boutique') === FALSE) {
			return;
		}

		$cDate = Date::model()
			->select(Date::getSelection())
			->whereId($eDate['id'])
			->getCollection(index: 'id');

		$this->assertEquals(OpenLib::NONE, OpenLib::getAnnounces($eShop, $cDate)[$eDate['id']]['state'], 'une livraison d\'une boutique que l\'AMAP a éteinte se dit annoncée au prochain envoi');

		OpenLib::sendShop($eShop, $sendAt, \Clock::datetime());

		$this->assertEquals(0, $this->getCampaigns($eShop)->count(), 'la tâche annonce une boutique que l\'AMAP a éteinte');

		\amap\ConfigurationLib::forget($eShop['structure']);

	}

	/**
	 * Le verrou seul protège un envoi qui n'est pas parti : la règle des sept jours ne connaît que les
	 * campagnes. Une offre ajoutée après le passage de la tâche attend l'envoi suivant.
	 */
	public function testSendOnce(): void {

		$sendAt = date('Y-m-d H:i', strtotime('-5 minutes')).':00';

		$eShop = $this->switchOn($this->createShopWithCustomers(), $sendAt);

		$eDate = $this->createDate($eShop, date('Y-m-d', strtotime(substr($sendAt, 0, 10).' + 2 days')));

		OpenLib::send();

		$this->createOffer($eShop, $eDate);

		OpenLib::send();

		$this->assertEquals(0, $this->getCampaigns($eShop)->count(), 'la tâche refait un envoi déjà traité');

	}

	/**
	 * Les envois qui avaient des dates et ne partent pas : aucune campagne, aucune date marquée.
	 */
	public function testSendRefused(): void {

		$sendAt = date('Y-m-d H:i', strtotime('-5 minutes')).':00';
		$day = substr($sendAt, 0, 10);

		// Plus d'une heure de retard (R-15)
		$eShop = $this->switchOn($this->createShopWithCustomers(), $sendAt);

		$eDate = $this->createDate($eShop, date('Y-m-d', strtotime($day.' + 2 days')));
		$this->createOffer($eShop, $eDate);

		OpenLib::sendShop($eShop, $sendAt, date('Y-m-d H:i:s', strtotime($sendAt.' + 2 hours')));

		$this->assertEquals(0, $this->getCampaigns($eShop)->count(), 'un envoi en retard de plus d\'une heure part');
		$this->assertTrue($this->getOpenCampaign($eDate)->empty(), 'un envoi en retard marque sa date');

		// Aucune date avec produit
		$eShopEmpty = $this->switchOn($this->createShop(), $sendAt);
		$eDateEmpty = $this->createDate($eShopEmpty, date('Y-m-d', strtotime($day.' + 2 days')));

		OpenLib::sendShop($eShopEmpty, $sendAt, \Clock::datetime());

		$this->assertEquals(0, $this->getCampaigns($eShopEmpty)->count(), 'un envoi sans produit part');
		$this->assertTrue($this->getOpenCampaign($eDateEmpty)->empty(), 'un envoi sans produit marque sa date');

		// Aucun client livré
		$this->createOffer($eShopEmpty, $eDateEmpty);

		OpenLib::sendShop($eShopEmpty, $sendAt, \Clock::datetime());

		$this->assertEquals(0, $this->getCampaigns($eShopEmpty)->count(), 'un envoi sans client part');

		// Boutique fermée : l'envoi est traité, rien ne part (R-26)
		Shop::model()->update($eShop, ['status' => Shop::CLOSED]);

		OpenLib::send();

		$this->assertEquals($sendAt, $this->getShop($eShop['id'])['emailOpenAt'], 'l\'envoi d\'une boutique fermée n\'est pas marqué traité');
		$this->assertEquals(0, $this->getCampaigns($eShop)->count(), 'une boutique fermée envoie l\'e-mail');

	}

	/**
	 * Les e-mails rendus à la structure, pour chaque raison, sans passer par l'envoi.
	 */
	public function testNoticeRendering(): void {

		$sendAt = date('Y-m-d', strtotime('+1 day')).' 08:00:00';

		$eShop = $this->createShopWithCustomers();
		OpenLib::prepareShop($eShop);

		$eDate = $this->createDate($eShop, date('Y-m-d', strtotime('+2 days')));
		$cDate = new \Collection([$eDate['id'] => DateLib::getById($eDate['id'])]);

		foreach([OpenLib::REASON_PRODUCT, OpenLib::REASON_CUSTOMER, OpenLib::REASON_LATE, OpenLib::REASON_LIMIT] as $reason) {

			[$title, $text, $html] = OpenUi::getNotice($eShop, $sendAt, $reason, $cDate, ['already' => 1900, 'attempt' => 200]);

			$this->assertTrue($title !== '' and $text !== '' and $html !== '', 'avis « '.$reason.' » vide');

		}

		OpenLib::applyProducts($eShop, $cDate);
		PointLib::applyToDates($cDate);

		[$title, $text] = OpenUi::getMail($eShop, new \mail\Customize(), $cDate, $sendAt);

		$this->assertTrue(str_contains($title, $eShop['name']), 'le sujet par défaut ne nomme pas la boutique');
		$this->assertTrue(str_contains($text, 'Livraison du '), 'l\'e-mail ne présente pas la livraison');

	}


	/**
	 * L'exemple du panneau de personnalisation, une seule livraison, et l'aperçu rendu dessus.
	 */
	public function testCustomizePreview(): void {

		$ePoint = new Point([
			'structure' => $this->eStructure,
			'name' => 'Point de l\'ouverture '.uniqid(),
			'type' => Point::PLACE,
			'status' => Point::ACTIVE,
		]);

		// Sans build() : il jugerait le nom, le lieu, l'adresse et les créneaux que saisit le gérant ; le test pose un mode complet et éprouve son usage, pas sa saisie
		PointLib::create($ePoint);

		// Une boutique qui n'a jamais livré : une livraison inventée le lendemain de l'envoi, sans produit
		$eShop = $this->createShop();
		$eShopExample = OpenLib::getExample($this->eStructure, $eShop);

		$day = substr($eShopExample['openAt'], 0, 10);
		$eDateExample = $eShopExample['cDateOpen']->first();

		$this->assertEquals(1, $eShopExample['cDateOpen']->count(), 'une seule livraison d\'exemple');
		$this->assertEquals(NULL, $eDateExample['id'], 'livraison inventée');
		$this->assertEquals(date('Y-m-d', strtotime($day.' + 1 day')), $eDateExample['deliveryDate'], 'livraison inventée le lendemain de l\'envoi');
		$this->assertEquals($day.' 20:00:00', $eDateExample['orderEndAt'], 'close la veille à 20:00');
		$this->assertEquals([], $eDateExample['products'], 'aucun produit inventé');
		$this->assertTrue($eDateExample['cPoint']->notEmpty(), 'les modes de la structure');

		// La dernière livraison de la boutique, passée, décalée sur son jour dans la semaine de l'envoi
		$deliveryDate = date('Y-m-d', strtotime($day.' - 18 days'));

		$eDateLast = $this->createDate($eShop, $deliveryDate, ['points' => [$ePoint['id']], 'orderEndAt' => date('Y-m-d', strtotime($deliveryDate.' - 1 day')).' 19:30:00']);
		$this->createOffer($eShop, $eDateLast);

		// Le jour d'envoi proposé se lit sur l'historique des livraisons, que cette livraison vient de changer
		$eShopExample = OpenLib::getExample($this->eStructure, $eShop);
		$eDateExample = $eShopExample['cDateOpen']->first();
		$day = substr($eShopExample['openAt'], 0, 10);

		$this->assertEquals(1, $eShopExample['cDateOpen']->count(), 'une seule livraison d\'exemple');
		$this->assertEquals($eDateLast['id'], $eDateExample['id'], 'la dernière livraison de la boutique');
		$this->assertEquals(date('N', strtotime($deliveryDate)), date('N', strtotime($eDateExample['deliveryDate'])), 'son jour de la semaine est gardé');
		$this->assertTrue($eDateExample['deliveryDate'] >= $day and $eDateExample['deliveryDate'] <= date('Y-m-d', strtotime($day.' + 6 days')), 'dans la semaine de l\'envoi');
		$this->assertEquals(date('Y-m-d', strtotime($eDateExample['deliveryDate'].' - 1 day')).' 19:30:00', $eDateExample['orderEndAt'], 'sa fin de commande suit la livraison');
		$this->assertTrue($eDateExample['products'] !== [], 'ses produits');
		$this->assertEquals([$ePoint['id']], $eDateExample['cPoint']->getIds(), 'ses modes');

		// Une livraison que le prochain envoi annoncerait
		$eDateNext = $this->createDate($eShop, date('Y-m-d', strtotime($day.' + 2 days')), ['orderEndAt' => date('Y-m-d', strtotime($day.' + 1 day')).' 20:00:00']);
		$this->createOffer($eShop, $eDateNext);

		$eShopExample = OpenLib::getExample($this->eStructure, $eShop);

		$this->assertEquals([$eDateNext['id']], $eShopExample['cDateOpen']->getIds(), 'la livraison du prochain envoi');

		$product = $eShopExample['cDateOpen']->first()['products'][0];

		$eCustomize = new \mail\Customize([
			'structure' => $this->eStructure,
			'type' => Shop::CUSTOMIZE_OPEN,
			'shop' => $eShop,
			'subject' => NULL,
			'template' => '@products'
		]);

		$html = new \mail\CustomizeUi()->getPreview($eCustomize, \mail\CustomizeUi::getDeclaredMail($eCustomize, OpenUi::class, $eShopExample));

		$this->assertTrue(str_contains($html, 'id="mail-customize-preview"'), 'nœud de l\'aperçu');
		$this->assertTrue(str_contains($html, encode('Les commandes sont ouvertes sur '.$eShop['name'])), 'un titre vide reprend celui par défaut');
		$this->assertTrue(str_contains($html, encode($product)), 'le contenu du formulaire est rendu');
		$this->assertTrue(str_contains($html, encode("Vous pouvez passer commande jusqu'au")) === FALSE, '@products seul ne porte pas la période');

		$eCustomize['subject'] = 'Essai @shop';
		$this->assertTrue(str_contains(\mail\CustomizeUi::getDeclaredMail($eCustomize, OpenUi::class, $eShopExample)[0], 'Essai '.$eShop['name']), 'le titre du formulaire est rendu');

		$eCustomize['template'] = '@dates';

		$body = new \mail\CustomizeUi()->createDeclared($eCustomize, OpenUi::class, $eShopExample)->body;
		$preview = substr($body, strpos($body, 'id="mail-customize-preview"'));

		$this->assertTrue(str_contains($preview, 'Commander pour cette livraison</a>'), '@dates en HTML dans l\'aperçu');
		$this->assertFalse(str_contains($preview, 'bgcolor='), 'la commande d\'une livraison est un lien, « Voir la boutique » reste le seul bouton');
		$this->assertTrue(str_contains($body, 'data-variable="@dates"'), '@dates se pose d\'un clic');

	}

	// ---- Les destinataires

	/**
	 * Une boutique réservée à des groupes écrit tout le monde à ses clients, qu'ils aient commandé ou non
	 * (R-11). `groups` est un mot réservé de MySQL 8 : la colonne non quotée faisait lever la page de
	 * configuration de la boutique 1322 en production, le 26/09/2026.
	 */
	public function testCustomersOfAShopRestrictedToGroups(): void {

		$eCustomerGroup = new \selling\CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'Groupe ouverture '.uniqid(),
			'type' => \selling\Customer::PRIVATE,
		]);

		// Sans build() : il jugerait le nom et le type du groupe que saisit l'utilisateur ; seul compte ici le rattachement des clients
		\selling\CustomerGroupLib::create($eCustomerGroup);

		// Deux clients du groupe, dont un en majuscules que l'envoi rend en minuscules, un client hors groupe, et un du groupe sans adresse
		foreach([
			['open-ai-'.uniqid().'@example.org', [$eCustomerGroup['id']]],
			['OPEN-AI-'.uniqid().'@example.org', [$eCustomerGroup['id']]],
			['open-ai-'.uniqid().'@example.org', []],
			[NULL, [$eCustomerGroup['id']]],
		] as [$email, $groups]) {

			// Sans build() : il jugerait le nom, l'adresse e-mail et le pays que saisit l'utilisateur ; le test pose des particuliers complets, et seule compte leur place parmi les destinataires
			\selling\CustomerLib::create(new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'firstName' => 'Client',
				'lastName' => 'Groupe '.uniqid(),
				'email' => $email,
				'groups' => $groups,
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR')
			]));

		}

		$cCustomer = \selling\Customer::model()
			->select(['email', 'groups'])
			->whereStructure($this->eStructure)
			->whereEmail('!=', NULL)
			->getCollection();

		$group = $eCustomerGroup['id'];

		$expected = $cCustomer
			->find(fn(\selling\Customer $eCustomer) => in_array($group, $eCustomer['groups']))
			->getColumn('email');

		$eShop = $this->createShop();
		$eShop['limitCustomers'] = [];
		$eShop['limitGroups'] = [$group];

		$emails = OpenLib::getCustomers($eShop);

		sort($emails);
		$expected = array_values(array_unique(array_map(mb_strtolower(...), $expected)));
		sort($expected);

		$this->assertEquals(2, count($expected), 'les deux clients du groupe qui ont une adresse');
		$this->assertEquals($expected, $emails);

	}

}
?>
