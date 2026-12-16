<?php
namespace shop;

/**
 * La carte « Boutiques en ligne » de l'accueil (`shop-dates`) : un rang par boutique, avec la livraison
 * qu'elle suit (L70), sous l'état de ses commandes (L71), et ce qu'elle en a déjà pris, en nombre et en
 * montant hors taxes (L74), la livraison du jour gardant son rang jusqu'au soir.
 *
 * L'horloge est posée en 2030, où aucune livraison que la structure porterait déjà n'est à venir : le
 * bloc ne lit que celles du décor.
 *
 * Lancement : dev/test package=shop file=Dashboard
 */
class DashboardTest extends \dev\ApiTest {

	private const NOW = '2030-06-14 10:00:00';
	private const TODAY = '2030-06-14';
	private const TOMORROW = '2030-06-15';

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	/**
	 * La livraison du jour garde le rang de sa boutique avec ses commandes, même quand une autre suit
	 * (L74, tranché le 2026-10-20). Le lendemain, la suivante le prend.
	 */
	public function testTodayKeepsItsRow(): void {

		$this->setClock(self::NOW);

		$eShop = $this->createShop();

		$eDate = $this->createDate($eShop, self::TODAY);
		$this->createSale($eDate, \selling\Sale::PREPARED, 12.0, 11.37);

		$this->createDate($eShop, self::TOMORROW);

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals(1, count($this->getRows($values)), 'un seul rang pour la boutique');
		$this->assertEquals(self::TODAY, $this->getRows($values)[0]['deliveryDate'], 'sur la livraison du jour');
		$this->assertEquals(1, $this->getRows($values)[0]['sales'], 'avec ses commandes');

		$this->setClock(self::TOMORROW.' 08:00:00');

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals(self::TOMORROW, $this->getRows($values)[0]['deliveryDate'], 'le lendemain, la suivante prend le rang');
		$this->assertEquals(0, $this->getRows($values)[0]['sales'], 'compté même à zéro');
		$this->assertEquals(0.0, $this->getRows($values)[0]['amount'], 'avec un montant nul');

	}

	/**
	 * Le nombre est celui de l'écran de la livraison : les commandes réelles seules, un panier en cours
	 * et une commande annulée restant dehors. Le montant est leur hors taxes, comme sur tout l'accueil.
	 */
	public function testSalesAreRealOrdersExcludingVat(): void {

		$this->setClock(self::NOW);

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, self::TOMORROW);

		$this->createSale($eDate, \selling\Sale::CONFIRMED, 10.0, 9.48);
		$this->createSale($eDate, \selling\Sale::PREPARED, 20.5, 19.43);
		$this->createSale($eDate, \selling\Sale::BASKET, 100.0, 94.79);
		$this->createSale($eDate, \selling\Sale::CANCELED, 100.0, 94.79);

		$row = $this->getRows(DashboardLib::load('shop-dates', $this->eStructure))[0];

		DateLib::applySales($eDate);

		$this->assertEquals(2, $row['sales'], 'deux commandes réelles');
		$this->assertEquals($eDate['sales']['countValid'], $row['sales'], 'le nombre de l\'écran de la livraison');
		$this->assertEquals(28.91, $row['amount'], 'le hors taxes des deux commandes');

	}

	/**
	 * Une boutique dont la prochaine livraison vient après les quatre d'une autre a quand même son rang :
	 * lire les quatre premières livraisons de la structure puis regrouper l'aurait perdue (architecte,
	 * premier tour sur le plan de L70).
	 */
	public function testEachShopHasItsRow(): void {

		$this->setClock(self::NOW);

		$eShopBusy = $this->createShop();
		$eShopLater = $this->createShop();

		foreach(['2030-06-15', '2030-06-16', '2030-06-17', '2030-06-18'] as $date) {
			$this->createDate($eShopBusy, $date);
		}

		$this->createDate($eShopLater, '2030-06-20');

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals([$eShopBusy['name'], $eShopLater['name']], array_column($this->getRows($values), 'shopName'), 'un rang par boutique, la plus proche de sa livraison d\'abord');
		$this->assertEquals(['2030-06-15', '2030-06-20'], array_column($this->getRows($values), 'deliveryDate'), 'chacune sur sa prochaine livraison');

	}

	/**
	 * Deux livraisons d'une boutique le même jour ne font qu'un rang, celui de la livraison d'identifiant
	 * le plus petit, et une livraison close du même jour, créée avant elles, ne ressort pas par le couple
	 * que la lecture cherche. Chacune ferme ses commandes à une heure différente, ce qui les distingue
	 * dans la donnée du bloc.
	 */
	public function testSameDayDeliveriesMakeOneRow(): void {

		$this->setClock(self::NOW);

		$eShop = $this->createShop();

		$this->createDate($eShop, '2030-06-20', Date::CLOSED, '2030-06-18 08:00:00');
		$this->createDate($eShop, '2030-06-20', Date::ACTIVE, '2030-06-19 20:00:00');
		$this->createDate($eShop, '2030-06-20', Date::ACTIVE, '2030-06-19 22:00:00');

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals(1, count($this->getRows($values)), 'un seul rang pour la boutique');
		$this->assertEquals('2030-06-19 20:00:00', $this->getRows($values)[0]['orderEndAt'], 'sur la première livraison active du jour, pas sur la livraison close');

	}

	/**
	 * La fermeture ne porte le numéro du jour qu'à une semaine ou plus : six jours après aujourd'hui, le
	 * nom du jour suffit, sept jours après il désignerait celui de la semaine qui vient.
	 */
	public function testTheClosingCarriesItsDayFromAWeekAhead(): void {

		$this->setClock(self::NOW);

		$this->createDate($this->createShop(), '2030-06-21', orderEndAt: '2030-06-20 23:59:00');
		$this->createDate($this->createShop(), '2030-06-22', orderEndAt: '2030-06-21 23:59:00');
		$this->createDate($this->createShop(), '2030-06-23');

		$closings = array_column($this->getRows(DashboardLib::load('shop-dates', $this->eStructure)), 'closing');

		$this->assertEquals(['weekday' => 4, 'day' => NULL, 'time' => '2030-06-20 23:59:00'], $closings[0], 'à six jours, le nom du jour seul');
		$this->assertEquals(['weekday' => 5, 'day' => 21, 'time' => '2030-06-21 23:59:00'], $closings[1], 'à sept jours, son numéro aussi');
		$this->assertEquals(NULL, $closings[2], 'pas de fermeture sans fin de commandes');

	}

	/** Cinq boutiques n'en montrent que quatre, les plus proches de leur livraison. */
	public function testAtMostFourShops(): void {

		$this->setClock(self::NOW);

		$names = [];

		foreach(['2030-06-15', '2030-06-16', '2030-06-17', '2030-06-18', '2030-06-19'] as $date) {

			$eShop = $this->createShop();
			$this->createDate($eShop, $date);

			$names[] = $eShop['name'];

		}

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals(array_slice($names, 0, DashboardLib::MAX), array_column($this->getRows($values), 'shopName'), 'les quatre boutiques qui livrent le plus tôt');

	}

	/**
	 * Les boutiques se rangent sous l'état de leurs commandes, ouvertes, bientôt ouvertes, puis fermées,
	 * quel que soit l'ordre de leurs livraisons, et un état sans boutique n'a pas de groupe (L71).
	 */
	public function testShopsAreGroupedByOrderState(): void {

		$this->setClock(self::NOW);

		$eShopEnded = $this->createShop();
		$eShopSoon = $this->createShop();
		$eShopOpen = $this->createShop();

		$this->createDate($eShopEnded, '2030-06-15', orderEndAt: '2030-06-14 08:00:00');
		$this->createDate($eShopSoon, '2030-06-16', orderStartAt: '2030-06-15 08:00:00');
		$this->createDate($eShopOpen, '2030-06-17', orderEndAt: '2030-06-16 20:00:00');

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals([DashboardLib::ORDERS_OPEN, DashboardLib::ORDERS_SOON, DashboardLib::ORDERS_ENDED], array_keys($values['groups']), 'ouvertes, puis bientôt ouvertes, puis fermées');
		$this->assertEquals([$eShopOpen['name'], $eShopSoon['name'], $eShopEnded['name']], array_column($this->getRows($values), 'shopName'), 'chaque boutique sous son état');

		$this->createDate($eShopSoon, '2030-06-15', orderEndAt: '2030-06-14 20:00:00');

		$values = DashboardLib::load('shop-dates', $this->eStructure);

		$this->assertEquals([DashboardLib::ORDERS_OPEN, DashboardLib::ORDERS_ENDED], array_keys($values['groups']), 'plus de boutique qui ouvre bientôt, plus de groupe');

	}

	/**
	 * Chaque rang porte sa livraison et sa boutique, où il mène (L87), et le bloc coûte les mêmes
	 * requêtes à une livraison qu'à quatre : les ventes se comptent en une lecture groupée par livraison.
	 */
	public function testRowsLeadToTheirDateAtAFixedCost(): void {

		$this->setClock(self::NOW);

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, '2030-06-15');
		$this->createSale($eDate, \selling\Sale::CONFIRMED, 12.0, 11.37);

		$single = $this->countQueries(fn() => DashboardLib::load('shop-dates', $this->eStructure));

		$row = $this->getRows(DashboardLib::load('shop-dates', $this->eStructure))[0];

		$this->assertEquals([$eDate['id'], $eShop['id']], [$row['id'], $row['shop']], 'le rang porte sa livraison et sa boutique');

		foreach(['2030-06-16', '2030-06-17', '2030-06-18'] as $date) {

			$eDateOther = $this->createDate($this->createShop(), $date);
			$this->createSale($eDateOther, \selling\Sale::CONFIRMED, 12.0, 11.37);

		}

		$this->assertEquals(DashboardLib::MAX, count($this->getRows(DashboardLib::load('shop-dates', $this->eStructure))), 'quatre rangs');
		$this->assertEquals($single, $this->countQueries(fn() => DashboardLib::load('shop-dates', $this->eStructure)), 'autant de requêtes à quatre livraisons qu\'à une');

	}

	/** Les rangs de tous les groupes, dans l'ordre où l'écran les lit. */
	private function getRows(array $values): array {
		return array_merge(...array_values($values['groups']));
	}

	/**
	 * Une boutique privée de la structure du décor.
	 *
	 * Sans `build()` : il vérifierait le nom, l'adresse et le type que le formulaire poste, que le décor
	 * choisit lui-même. Le module prend l'utilisateur connecté pour défaut de `createdBy`, d'où la
	 * connexion de l'utilisateur de l'API, qu'un test n'a pas autrement.
	 */
	private function createShop(): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-dashboard-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		ShopLib::create($eShop);

		return $eShop;

	}

	/**
	 * Une commande de la livraison, à l'état et aux montants donnés.
	 *
	 * Sans `build()` : il vérifierait le client et les articles d'un formulaire de vente, que le décor
	 * n'a pas. Les montants sont posés tels quels, le bloc ne lisant que leur somme.
	 */
	private function createSale(Date $eDate, string $preparationStatus, float $priceIncludingVat, float $priceExcludingVat): void {

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => new \selling\Customer(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => $preparationStatus,
			'deliveredAt' => $eDate['deliveryDate'],
			'shop' => $eDate['shop'],
			'shopDate' => $eDate,
			'priceIncludingVat' => $priceIncludingVat,
			'priceExcludingVat' => $priceExcludingVat
		]);

		\selling\SaleLib::create($eSale);

	}

	/**
	 * Une livraison du jour dit, active sauf mention, aux commandes ouvertes sauf mention.
	 *
	 * Sans `build()` : il refuserait une livraison sans catalogue ni point de retrait, deux contrôles
	 * du formulaire qui ne changent rien à ce que le bloc lit, la date, l'état et la boutique.
	 */
	private function createDate(Shop $eShop, string $deliveryDate, string $status = Date::ACTIVE, ?string $orderEndAt = NULL, ?string $orderStartAt = NULL): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => $status,
			'orderStartAt' => $orderStartAt,
			'orderEndAt' => $orderEndAt,
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

}
?>
