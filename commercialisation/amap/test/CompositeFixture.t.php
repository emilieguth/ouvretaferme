<?php
namespace amap;

/**
 * Le décor d'un contrat dont la formule est un produit composé, partagé par `SaleCancel.t.php` et
 * `ContractComposed.t.php`.
 *
 * Le produit composé est monté comme `selling/test/Composition.t.php` le monte, par `POST
 * composition` de l'API, le geste réel : ses ingrédients naissent alors du mécanisme de `selling`,
 * que ces tests ne réécrivent pas. Les ventes naissent du geste d'A1, la résiliation passe par le
 * Lib, au nom du producteur.
 */
abstract class CompositeFixtureTest extends SubscriptionFixtureTest {

	/**
	 * Le produit composé du contrat, à 12 € ou au prix passé, et sa composition posée par l'API à la
	 * date passée, sur l'ingrédient passé ou sur un produit neuf à 2 €.
	 *
	 * Le produit se construit à la main pour la raison de `product()` : ce décor n'éprouve rien du
	 * produit. La composition passe par `POST composition`, le geste réel de `Composition.t.php`,
	 * pour que les ingrédients naissent de `selling` et non d'une écriture de ce fichier.
	 */
	protected function composite(Contract $eContract, string $deliveredAt, \product\Product $eProductIngredient = new \product\Product(), float $price = 12.0): \product\Product {

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProduct = new \product\Product([
			'structure' => $eStructureProducer,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::COMPOSITION,
			'compositionVisibility' => \product\Product::PRIVATE,
			'distribution' => \product\Product::PRODUCTION,
			'name' => 'zzTest panier '.uniqid(),
			'unit' => NULL,
			'plant' => NULL,
			'variety' => NULL,
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'duplicateOf' => new \product\Product(),
			'private' => TRUE,
			'privatePrice' => $price,
			'pro' => FALSE,
			'proPrice' => NULL
		]);

		$this->inStructure($eStructureProducer, fn() => \product\ProductLib::create($eProduct));

		if($eProductIngredient->empty()) {
			$eProductIngredient = $this->product(2.0);
		}

		// `Sale::acceptCreate()` ne laisse créer une composition qu'à une structure légale qui a répondu
		// sur la TVA, ce que le décor commun d'AMAP ne pose pas. Écrit en direct : `build()` vérifierait
		// le formulaire de l'identité légale, que ce test n'éprouve pas, et la transaction de la méthode
		// défait les deux écritures.
		$this->inStructure($eStructureProducer, function() use($eStructureProducer) {

			\structure\Structure::model()->update($eStructureProducer, ['isLegal' => TRUE]);
			\structure\Configuration::model()
				->whereStructure($eStructureProducer)
				->whereHasVat(NULL)
				->update(['hasVat' => FALSE]);

		});

		$this->postComposition($eProduct, $deliveredAt, $eProductIngredient);

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		return $eProduct;

	}

	protected function postComposition(\product\Product $eProduct, string $deliveredAt, \product\Product $eProductIngredient): void {

		require_once LIME_DIRECTORY.'/framework/dev/test/Api.t.php';

		// L'appel à l'API remplace le compte connecté par celui du jeton, et `engage()` attend ensuite
		// celui que `scene()` a connecté : les deux se rendent à la sortie, comme le jeton. La borne du
		// jeton (`ConnectionLib::restrictToken()`) se lève aussi : elle ne vaut que pour la requête, et
		// resterait sinon posée sur la suite de la méthode, où le bureau ne serait plus membre de l'AMAP.
		// L'API demande l'offre Gestion quand les offres existent (`Structure::acceptFeature()`), et la structure du
		// jeton ne la tient pas forcément ce jour-là : un observateur qui ouvre la fonctionnalité tient lieu des vrais le
		// temps de l'appel. Sans le package des abonnements, comme sur une installation publique, l'API est déjà ouverte.
		$observersInitial = \Package::getObservers();

		if($this->getStructure($this->structureFirst)->acceptFeature(\structure\Structure::FEATURE_API) === FALSE) {

			require_once __DIR__.'/ObserverApiOpenFixture.php';

			$observers = $observersInitial;
			$observers['lib']['structure']['acceptFeature'] = ['amapApiOpenFixture'];
			\Package::setObservers($observers);

		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		$tokenInitial = \api\ApiSetting::$devAccessToken;
		\api\ApiSetting::$devAccessToken = fn() => new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE]),
			'reference' => $this->structureFirst,
			'user' => $this->getUser($this->userProducer)
		]);

		try {

			$response = $this->callApiRequest('POST', 'composition', [
				'product' => $eProduct['id'],
				'deliveredAt' => $deliveredAt,
				'productsList' => [[
					'product' => $eProductIngredient['id'],
					'nature' => \selling\Item::GOOD,
					'organic' => \selling\Item::NO,
					'qualities' => [],
					'name' => NULL,
					'packaging' => NULL,
					'locked' => \selling\Item::PRICE,
					'unit' => NULL,
					'unitPrice' => 2.0,
					'unitPriceInitial' => NULL,
					'number' => 3,
					'price' => NULL,
					'vatRate' => 5.5
				]]
			]);

		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
			\Package::setObservers($observersInitial);
			\user\ConnectionLib::unrestrict();
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		if($response['status'] !== 201) {
			throw new \Exception('composition refusée par l\'API : '.json_encode($response['body']));
		}

	}

	/**
	 * Le chemin de `dev\ApiTest::callApi()`, sur la structure du jeton posé par l'appelant : la classe
	 * hérite de la fixture AMAP et ne peut pas hériter aussi de `ApiTest`, qui porte la méthode. Même
	 * forme que `shop/test/PointSlot.t.php`.
	 */
	private function callApiRequest(string $method, string $route, array $body): array {

		$routeProperty = new \ReflectionProperty(\Route::class, 'requestMethod');
		$routeProperty->setValue(NULL, $method);

		$_GET = [];

		// Le statut se pose comme Action::setStatusCode() : http_response_code() est sans effet après header('HTTP/…')
		header('HTTP/1.0 200 OK');

		\dev\ApiTestInput::set(json_encode($body));

		try {
			\ApiRoute::run('0.1beta', $route);
			return ['status' => http_response_code(), 'body' => NULL];
		} catch(\JsonAction $action) {
			return ['status' => http_response_code(), 'body' => new \ReflectionProperty($action, 'data')->getValue($action)];
		} finally {
			\dev\ApiTestInput::restore();
		}

	}

	/** Les ventes de ces premières dates, créées par le geste d'A1, rendues avec leurs dates. */
	protected function serve(Contract $eContract, \Collection $cDistribution, int $count): \Collection {

		$eProducer = $this->producer($eContract);

		$cDistributionServed = new \Collection();

		for($position = 0; $position < $count; $position++) {

			$eDistribution = $this->nth($cDistribution, $position);

			SaleLib::createByDistribution($eProducer, $eDistribution);

			$cDistributionServed[$eDistribution['id']] = $eDistribution;

		}

		return $cDistributionServed;

	}

	/**
	 * La résiliation au nom du producteur, par le Lib comme `Subscription.t.php` la joue, sur une
	 * souscription relue. Rend le nom du refus, ou NULL si elle est passée.
	 */
	protected function terminate(Subscription $eSubscription, string $endAt): ?string {

		$this->connect($this->userProducer);

		try {

			SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
				'endAt' => $endAt,
				'canceledReason' => 'zzTest A3'
			]);

			return NULL;

		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0));

		}

	}

	/** Toutes les ventes de cette date, annulées comprises : une vente supprimée doit s'y voir manquer. */
	protected function salesOn(Distribution $eDistribution): \Collection {

		return \selling\Sale::model()
			->select(['id', 'customer', 'preparationStatus', 'deliveredAt', 'shopDate'])
			->whereShopDate($eDistribution['shopDate'])
			->sort('id')
			->getCollection(NULL, NULL, 'id');

	}

	/** Les lignes d'une vente, ingrédients compris. */
	protected function itemsOf(\selling\Sale $eSale): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'subscription', 'ingredientOf', 'unitPrice', 'number', 'deliveredAt', 'shopDate', 'catalog', 'offer'])
			->whereSale($eSale)
			->getCollection(NULL, NULL, 'id');

	}

	protected function saleRead(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

}
?>
