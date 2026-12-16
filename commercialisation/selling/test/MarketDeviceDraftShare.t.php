<?php
namespace selling;

/**
 * Le partage des ventes en cours d'un poste de caisse (chantier caisse, lot R17) : la liste entière à chaque fois,
 * une révision qui ne recule pas, une vente absente qui s'efface, un poste qui ne partage plus rien une fois fermé, et
 * ce que les autres écrans en lisent.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDraftShare
 */
class MarketDeviceDraftShareTest extends MarketDeviceDraftFixtureTest {

	public function testShareWritesAndForgets(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$shared = $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1), $this->getDraft($eSaleMarket, 2, 3)]);

		$this->assertEquals([1 => 1, 2 => 3], $shared['shared'], 'le serveur dit ce qu\'il a pris');
		$this->assertEquals([1 => 1, 2 => 3], $this->getRevisions($eMarketDevice));
		$this->assertEquals('2026-10-30 11:53:00', MarketDevice::model()->whereId($eMarketDevice)->getValue('signaledAt'), 'le partage vaut signe de vie');

		$eMarketDeviceDraft = MarketDeviceDraft::model()
			->select(['total', 'startedAt', 'content', 'status'])
			->whereMarketDevice($eMarketDevice)
			->whereDraft(1)
			->get();

		$this->assertEquals(3.0, $eMarketDeviceDraft['total'], 'le total en euros');
		$this->assertEquals('2026-10-30 11:52:08', $eMarketDeviceDraft['startedAt']);
		$this->assertEquals(MarketDeviceDraft::OPEN, $eMarketDeviceDraft['status']);
		$this->assertEquals(300, $eMarketDeviceDraft['content']['items'][0]['price'], 'le contenu en entiers, comme l\'appareil le garde');

		// Une révision qui recule, un autre onglet en retard, ne réécrit rien
		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1, 2, ['total' => 600]), $this->getDraft($eSaleMarket, 2, 2, ['total' => 900])]);

		$this->assertEquals([1 => 2, 2 => 3], $this->getRevisions($eMarketDevice));
		$this->assertEquals(6.0, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->whereDraft(1)->getValue('total'), 'la révision suivante réécrit');
		$this->assertEquals(3.0, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->whereDraft(2)->getValue('total'), 'la révision passée ne réécrit pas');

		// Une vente absente a été payée ou supprimée sur l'appareil
		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 2, 3)]);

		$this->assertEquals([2 => 3], $this->getRevisions($eMarketDevice));

		$this->share($eMarketDevice, []);

		$this->assertEquals([], $this->getRevisions($eMarketDevice), 'une liste vide efface tout');

	}

	/**
	 * Une consigne reprise seule fait une vente en cours à total négatif, qui se vend comme une autre
	 * (`MarketDeviceSale::testNegativeTotalSaleIsAccepted()`) : elle se partage avec les autres ventes du poste. Le
	 * glaçon du 2026-11-19 voyait le partage refusé à chaque ouverture d'une telle vente.
	 */
	public function testNegativeTotalIsShared(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 5.5, FALSE, -0.15);

		$this->share($eMarketDevice, [
			$this->getDraft($eSaleMarket, 1),
			$this->getDraft($eSaleMarket, 2, more: [
				'total' => -15,
				'items' => [['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -15, 'packaging' => NULL]],
			]),
		]);

		$this->assertEquals([1 => 1, 2 => 1], $this->getRevisions($eMarketDevice));
		$this->assertEquals(-0.15, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->whereDraft(2)->getValue('total'));

	}

	public function testFormIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$draft = $this->getDraft($eSaleMarket, 1);

		$cases = [
			'pas une liste' => ['1' => $draft],
			'un id en double' => [$draft, $draft],
			'un id en chaîne' => [['id' => '1'] + $draft],
			'un total en flottant' => [['total' => 3.0] + $draft],
			'un client en chaîne' => [['customer' => '12'] + $draft],
			'un transfert illisible' => [['transfer' => 'abc'] + $draft],
			'au-delà du plafond' => array_map(fn(int $id) => $this->getDraft($eSaleMarket, $id), range(1, SellingSetting::MARKET_DEVICE_DRAFTS + 1)),
			'une heure illisible' => [['createdAt' => 'ce matin'] + $draft],
			'une ligne illisible' => [['items' => [['parent' => 'abc']]] + $draft],
		];

		foreach($cases as $case => $drafts) {

			$fw = new \FailWatch();

			$this->assertEquals([], MarketDeviceDraftLib::share($eMarketDevice, $drafts), $case);
			$this->assertTrue($fw->ko(), $case.' : refusé');
			$this->assertEquals([], $this->getRevisions($eMarketDevice), $case.' : rien d\'écrit');

		}

	}

	/** Un client que la caisse ne vend plus est retiré plutôt que refusé : le partage ne se bloque pas pour lui. */
	public function testUnsellableCustomerIsDropped(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();
		$eCustomerInactive = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomerInactive);

		$this->share($eMarketDevice, [
			$this->getDraft($eSaleMarket, 1, more: ['customer' => $eCustomer['id']]),
			$this->getDraft($eSaleMarket, 2, more: ['customer' => $eCustomerInactive['id']]),
		]);

		$customers = MarketDeviceDraft::model()
			->select(['draft', 'customer'])
			->whereMarketDevice($eMarketDevice)
			->getCollection()
			->getColumn('customer', 'draft');

		$this->assertEquals($eCustomer['id'], $customers[1]['id']);
		$this->assertTrue($customers[2]->empty(), 'le client inactif est retiré');

	}

	/**
	 * Un poste rendu ne partage plus, et ses ventes en cours partent avec lui. Le rendu est celui de l'appareil, scellé :
	 * fermé depuis un autre écran, le poste garderait sa vente et resterait ouvert
	 * (`MarketDeviceClose::testDeclaredReturnIsRefusedWithAHeldDraft()`).
	 */
	public function testReturnedDeviceForgetsItsDrafts(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		$fw = new \FailWatch();

		MarketDeviceLib::returnServiceSealed($eMarketDevice, ['sequence' => 0, 'pending' => 0], MarketDeviceLib::sealReturn($this->getSecret(self::KEY), $eMarketDevice, 0), $eMarketDevice['user']);

		$this->assertTrue($fw->ok(), 'le service est rendu : '.json_encode($fw->get()));

		// Le rendu recopie sur le poste sa ligne relue, marché compris, et la route repose le marché à chaque partage
		$eMarketDevice['market'] = SaleLib::getById($eSaleMarket['id']);

		$this->assertEquals(0, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->count(), 'le rendu efface les ventes en cours');

		$fw = new \FailWatch();

		$this->assertEquals([], MarketDeviceDraftLib::share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]));
		$this->assertTrue($fw->has('MarketDevice::service.required'), json_encode($fw->get()));
		$this->assertEquals(0, MarketDeviceDraft::model()->whereMarketDevice($eMarketDevice)->count(), 'rien ne se réécrit');

	}

	/**
	 * Les autres écrans lisent les ventes de tous les postes ouverts, les plus récentes d'abord, chacune avec le
	 * silence de son poste. La signature d'un poste ne porte pas les siennes.
	 */
	public function testOthersReadTheSharedDrafts(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1, more: ['createdAt' => '2026-10-30 11:40:00'])]);
		$this->share($eMarketDeviceOther, [$this->getDraft($eSaleMarket, 1, 2, ['createdAt' => '2026-10-30 11:50:00'])]);

		$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);

		$cMarketDeviceDraft = MarketDeviceDraftLib::getSharedByMarket($eSaleMarketRead);

		$this->assertEquals(['2026-10-30 11:50:00', '2026-10-30 11:40:00'], array_values($cMarketDeviceDraft->getColumn('startedAt')), 'les plus récentes d\'abord');
		$this->assertEquals([FALSE, FALSE], array_values($cMarketDeviceDraft->getColumn('stale')));

		$signature = MarketDeviceDraftLib::getSignature($cMarketDeviceDraft, $eMarketDevice);

		$this->assertEquals(1, count($signature), 'sans les ventes du poste qui lit');
		$this->assertEquals([$eMarketDeviceOther['id'], 2, FALSE], array_slice($signature[0], 1));

		// Le poste qui se tait se dit dans la liste
		$this->setClock($this->getSilentTime());
		$this->share($eMarketDeviceOther, [$this->getDraft($eSaleMarket, 1, 2, ['createdAt' => '2026-10-30 11:50:00'])]);

		$cMarketDeviceDraft = MarketDeviceDraftLib::getSharedByMarket($eSaleMarketRead);

		$this->assertFalse($cMarketDeviceDraft->find(fn(MarketDeviceDraft $e) => $e['marketDevice']->is($eMarketDeviceOther))->first()['stale'], 'le poste qui vient de partager parle');
		$this->assertTrue($cMarketDeviceDraft->find(fn(MarketDeviceDraft $e) => $e['marketDevice']->is($eMarketDevice))->first()['stale'], 'le poste muet se tait');

		$eMarketDeviceDraft = MarketDeviceDraftLib::getSharedById($eSaleMarketRead, $cMarketDeviceDraft->first()['id']);

		['eSale' => $eSale, 'cItem' => $cItem] = MarketDeviceDraftLib::getSale($eSaleMarketRead, $eMarketDeviceDraft);

		$this->assertEquals(3.0, $eSale['priceIncludingVat']);
		$this->assertEquals(1, $cItem->count(), 'les lignes de la vente lue');
		$this->assertEquals(300, (int)round($cItem->first()['price'] * 100), 'le prix de la ligne en euros');

		// Un autre marché ne lit rien de celui-ci
		$this->assertTrue(MarketDeviceDraftLib::getSharedById(SaleLib::getById($this->openMarket()['id']), $eMarketDeviceDraft['id'])->empty());

	}

	/** Une vente en cours avec un client se lit depuis un autre écran : sa TVA suit le régime du client. */
	public function testOthersReadASharedDraftWithCustomer(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1, more: ['customer' => $eCustomer['id']])]);

		$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);

		$eMarketDeviceDraft = MarketDeviceDraftLib::getSharedById($eSaleMarketRead, MarketDeviceDraftLib::getSharedByMarket($eSaleMarketRead)->first()['id']);

		['eSale' => $eSale] = MarketDeviceDraftLib::getSale($eSaleMarketRead, $eMarketDeviceDraft);

		$this->assertEquals($eCustomer['id'], $eSale['customer']['id']);
		$this->assertTrue($eSale['hasVat'], 'un particulier paie la TVA');

	}

	/**
	 * Un article composé du marché se lit dans une vente en cours avec ses ingrédients, aux quantités de cette vente.
	 * Sans eux, la page de la vente partagée levait à chaque rechargement (signalé en production le 27/11).
	 */
	public function testSharedDraftReadsTheIngredientsOfAComposedItem(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		// La composition est une vente dont seules les lignes comptent pour les ingrédients : celle d'un autre marché
		$eSaleComposition = $this->openMarket();
		$this->createItemParent($eSaleComposition, 'Carotte', 5.5, TRUE);

		// Hors Lib, en masse : les articles d'un marché ne portent que ce qu'il a vendu, et une ligne de composition dit
		// combien chaque panier en contient
		Item::model()->whereSale($eSaleComposition)->update(['number' => 3.0]);

		// Hors Lib et hors build() : aucun geste ne rattache après coup une composition à un article de marché
		$eItemMarket = $this->getItemParent($eSaleMarket['id']);
		Item::model()->update($eItemMarket, ['composition' => $eSaleComposition]);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1, more: [
			'total' => 600,
			'items' => [['parent' => $eItemMarket['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => 30000, 'unitPriceInitial' => NULL, 'price' => 600, 'packaging' => NULL]],
		])]);

		$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);
		$eMarketDeviceDraft = MarketDeviceDraftLib::getSharedById($eSaleMarketRead, MarketDeviceDraftLib::getSharedByMarket($eSaleMarketRead)->first()['id']);

		['eSale' => $eSale, 'cItem' => $cItem] = MarketDeviceDraftLib::getSale($eSaleMarketRead, $eMarketDeviceDraft);

		$cItemIngredient = $cItem->first()['cItemIngredient'];

		$this->assertEquals(2, $cItemIngredient->count(), 'les deux lignes de la composition');
		$this->assertEquals([6.0, 6.0], array_values($cItemIngredient->getColumn('number')), 'deux paniers de trois de chaque ingrédient');

		$cMethod = \payment\MethodLib::getForMarketDevice($eSaleMarketRead['structure']);

		$this->assertTrue(new MarketDeviceDraftUi()->getRead($eMarketDeviceDraft, $eSaleMarketRead, $eSale, $cItem, $cMethod) !== '', 'la page de la vente partagée se rend');

	}

	public function testRouteAnswers(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$action = $this->executePage('doShareDrafts', [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'drafts' => json_encode([$this->getDraft($eSaleMarket, 1)]),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([1 => 1], $data->shared['shared']);
		$this->assertEquals(1, $data->cMarketDeviceTarget->count(), 'l\'autre poste ouvert');
		$this->assertEquals([], $data->others, 'aucune vente d\'un autre poste');
		$this->assertEquals([1 => 1], $this->getRevisions($eMarketDevice));

		$action = $this->executePage('shared', ['market' => $eSaleMarket['id']], $this->getAdmin(), 'GET');

		$this->assertTrue($action instanceof \JsonAction, get_class($action));

		$action = $this->executePage('doShareDrafts', [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'drafts' => json_encode([]),
		], new \user\User());

		$this->assertTrue($action instanceof \ViewAction, 'session perdue : '.get_class($action));
		$this->assertEquals([1 => 1], $this->getRevisions($eMarketDevice), 'session perdue : rien d\'effacé');

	}

	/**
	 * La vente en cours d'un autre poste, que l'écran de la caisse resté monté ouvre à côté de lui (lot vente-payee) : la
	 * lecture rend la vente partagée seule. Sous un autre marché, elle ne se trouve pas et ramène à la caisse.
	 */
	public function testSharedReadsBesideTheScreen(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		$eSaleMarketRead = SaleLib::getById($eSaleMarket['id']);
		$eMarketDeviceDraft = MarketDeviceDraftLib::getSharedByMarket($eSaleMarketRead)->first();

		$action = $this->executePage('shared', ['id' => $eSaleMarket['id'], 'subId' => $eMarketDeviceDraft['id']], $this->getAdmin(), 'GET', 'selling/market');

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		if($action instanceof \ViewAction) {

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertTrue($data->eMarketDeviceDraft->is($eMarketDeviceDraft), 'la vente partagée de la ligne');
			$this->assertEquals(1, $data->cItem->count(), 'ses lignes');
			$this->assertFalse(property_exists($data, 'ccSale'), 'la colonne des ventes ne se relit pas');

		}

		$eSaleMarketOther = $this->openMarket();

		$action = $this->executePage('shared', ['id' => $eSaleMarketOther['id'], 'subId' => $eMarketDeviceDraft['id']], $this->getAdmin(), 'GET', 'selling/market');

		$this->assertTrue($action instanceof \RedirectAction, 'sous un autre marché : '.get_class($action));

	}

}
?>
