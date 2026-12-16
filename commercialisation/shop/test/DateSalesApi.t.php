<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * Test bout-en-bout des ventes d'une date de vente, shopDate/{id}/salesList et shopDate/{id}/itemsList
 * (commercialisation/shop/api/Date_0_1beta.a.php).
 *
 * Une date de boutique collective porte deux sortes de ventes de producteurs : celles d'une commande
 * passée sur la boutique, rattachées à la commande groupée par sharedParent, et celles qu'un
 * producteur saisit lui-même pour la date, qui n'en ont pas. Les deux routes rendent les deux à la
 * structure qui tient la boutique, et à elle seule.
 *
 * Boutiques, dates et ventes vivent dans la base commune : tout se pose dans la transaction du test.
 *
 * Lancement : dev/test package=shop file=DateSalesApi
 */
class DateSalesApiTest extends \catalog\CatalogFixtureTest {

	use ShareFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	private function getStructureOther(): \structure\Structure {

		return $this->once('structureOther', fn() => \structure\StructureLib::getById(\structure\FixtureLib::F2));

	}

	/** Une boutique collective tenue par $eStructureHost, rejointe par $eStructureJoined s'il y en a un, avec une date. */
	private function createSharedDate(\structure\Structure $eStructureHost, \structure\Structure $eStructureJoined = new \structure\Structure()): Date {

		// Créée hors requête, avant que le premier appel n'ait posé l'utilisateur en ligne :
		// createdBy resterait nul, que la colonne refuse (cf ApiData::authorized())
		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique API '.uniqid(),
			'fqn' => 'test-api-date-sales-'.uniqid(),
			'structure' => $eStructureHost,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		// La boutique et sa date sont des lignes de la structure qui la tient, la participation une ligne du producteur
		// qui la rejoint : chacune s'écrit sous la sienne
		$this->inStructure($eStructureHost, fn() => ShopLib::create($eShop));

		if($eStructureJoined->notEmpty()) {
			$this->joinAsProducer($eShop, $eStructureJoined);
		}

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $eStructureHost,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('+1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+7 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		// Sans build() : il jugerait l'ordre des bornes de commande et la livraison que saisit le gérant ; le test les pose dans l'ordre, et éprouve les ventes de la date, pas sa saisie
		$this->inStructure($eStructureHost, fn() => DateLib::create($eDate));

		return $eDate;

	}

	private function createDateSale(\structure\Structure $eStructure, Date $eDate, string $profile = \selling\Sale::SALE, \selling\Sale $eSaleParent = new \selling\Sale(), string $preparationStatus = \selling\Sale::CONFIRMED): \selling\Sale {

		$eCustomer = $this->getCustomer();

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => $profile,
			'customer' => $eCustomer,
			'sharedParent' => $eSaleParent,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => FALSE,
			'preparationStatus' => $preparationStatus,
			'deliveredAt' => $eDate['deliveryDate'],
			'shop' => $eDate['shop'],
			'shopDate' => $eDate
		]);

		// Sans build() : il vérifierait le client et la date que saisit le producteur ; le test pose une vente complète et éprouve sa lecture
		$this->inStructure($eStructure, fn() => \selling\SaleLib::create($eSale));

		return $eSale;

	}

	private function createDateItem(\selling\Sale $eSale): void {

		$eSale['vatApplication'] = \selling\Sale::NORMAL;

		// Sans build() : il vérifierait le produit et les bornes des montants, et l'article libre posé ici ne sert qu'à être relu
		$this->inStructure($eSale['structure'], fn() => \selling\ItemLib::createCollection($eSale, new \Collection([
			new \selling\Item([
				'sale' => $eSale,
				'structure' => $eSale['structure'],
				'product' => new \product\Product(),
				'unit' => new \product\Unit(),
				'nature' => \selling\Item::GOOD,
				'name' => 'Article de la vente '.$eSale['id'],
				'unitPrice' => 3.0,
				'unitPriceInitial' => NULL,
				'packaging' => NULL,
				'locked' => \selling\Item::PRICE,
				'organic' => \product\Product::NO,
				'qualities' => new \Set(),
				'number' => 2.0,
				'price' => 6.0,
			])
		])));

	}

	/**
	 * La date d'une boutique collective tenue par la structure du test : une commande passée sur la
	 * boutique, répartie entre elle et un producteur, et une vente que ce producteur saisit lui-même.
	 */
	private function createDecor(): array {

		$eDate = $this->createSharedDate($this->eStructure, $this->getStructureOther());

		$eSaleShared = $this->createDateSale($this->eStructure, $eDate, \selling\Sale::SHARED);

		$eSaleOrderHost = $this->createDateSale($this->eStructure, $eDate, eSaleParent: $eSaleShared);
		$eSaleOrderOther = $this->createDateSale($this->getStructureOther(), $eDate, eSaleParent: $eSaleShared);
		$eSaleManual = $this->createDateSale($this->getStructureOther(), $eDate, preparationStatus: \selling\Sale::DRAFT);

		return [$eDate, $eSaleShared, [$eSaleOrderHost['id'], $eSaleOrderOther['id'], $eSaleManual['id']], $eSaleManual];

	}

	/**
	 * La vente saisie par le producteur sort avec celles de la commande, et la commande groupée, qui
	 * ne porte aucun contenu, n'y figure pas.
	 */
	public function testSalesList(): void {

		[$eDate, $eSaleShared, $saleIds, $eSaleManual] = $this->createDecor();

		// Le contrôle sait trouver : par les routes existantes, la vente saisie reste introuvable
		$this->assertEquals(404, $this->callApi('GET', 'sale/{id}', get: ['id' => $eSaleManual['id']])['status']);
		$this->assertEquals(2, $this->callApi('GET', 'sharedSale/{id}/salesList', get: ['id' => $eSaleShared['id']])['body']['count']);

		$response = $this->callApi('GET', 'shopDate/{id}/salesList', get: ['id' => $eDate['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(3, $response['body']['count']);

		$ids = array_column($response['body']['list'], 'id');
		sort($saleIds);

		$this->assertEquals($saleIds, $ids);
		$this->assertFalse(in_array($eSaleShared['id'], $ids), 'la commande groupée ne figure pas parmi les ventes');

		$response = $this->callApi('GET', 'shopDate/{id}/salesList', get: ['id' => $eDate['id'], 'preparationStatus' => \selling\Sale::DRAFT]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([$eSaleManual['id']], array_column($response['body']['list'], 'id'));

	}

	/** Les ventes d'une autre date de la même boutique ne s'y mêlent pas. */
	public function testSalesListIsBoundToTheDate(): void {

		[$eDate] = $this->createDecor();

		$eDateOther = $this->createSharedDate($this->eStructure, $this->getStructureOther());
		$eSaleOther = $this->createDateSale($this->getStructureOther(), $eDateOther);

		$ids = array_column($this->callApi('GET', 'shopDate/{id}/salesList', get: ['id' => $eDate['id'], 'limit' => 50])['body']['list'], 'id');

		$this->assertFalse(in_array($eSaleOther['id'], $ids));
		$this->assertEquals([$eSaleOther['id']], array_column($this->callApi('GET', 'shopDate/{id}/salesList', get: ['id' => $eDateOther['id']])['body']['list'], 'id'));

	}

	public function testItemsList(): void {

		[$eDate, , , $eSaleManual] = $this->createDecor();

		$this->createDateItem($eSaleManual);

		$response = $this->callApi('GET', 'shopDate/{id}/itemsList', get: ['id' => $eDate['id'], 'limit' => 50]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(1, $response['body']['count']);
		$this->assertEquals($eSaleManual['id'], $response['body']['list'][0]['sale'] ?? NULL, 'la ligne dit sa vente');
		$this->assertEquals($eSaleManual['structure']['id'], $response['body']['list'][0]['structure'] ?? NULL, 'la ligne dit son producteur');

	}

	/**
	 * Un producteur lit la date d'une boutique qu'il a rejointe, mais pas ce que vendent les autres
	 * producteurs : le web ne le lui montre pas non plus.
	 */
	public function testProducerCannotListTheSalesOfTheDate(): void {

		$eDate = $this->createSharedDate($this->getStructureOther(), $this->eStructure);

		$eSale = $this->createDateSale($this->getStructureOther(), $eDate);
		$this->createDateItem($eSale);

		// Le contrôle sait trouver : la date elle-même se lit
		$this->assertEquals(200, $this->callApi('GET', 'shopDate/{id}', get: ['id' => $eDate['id']])['status']);

		foreach(['shopDate/{id}/salesList', 'shopDate/{id}/itemsList'] as $route) {

			$response = $this->callApi('GET', $route, get: ['id' => $eDate['id']]);

			$this->assertEquals(403, $response['status'], $route);
			$this->assertEquals('accept_read', $response['body'][0]['code'] ?? NULL, $route);

		}

	}

	/** La date d'une boutique que la structure ne voit pas n'existe pas pour elle. */
	public function testUnknownDate(): void {

		$eDate = $this->createSharedDate($this->getStructureOther());

		$this->createDateSale($this->getStructureOther(), $eDate);

		foreach(['shopDate/{id}/salesList', 'shopDate/{id}/itemsList'] as $route) {
			$this->assertEquals(404, $this->callApi('GET', $route, get: ['id' => $eDate['id']])['status'], $route);
		}

	}

}
?>
