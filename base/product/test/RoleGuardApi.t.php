<?php
namespace product;

/**
 * Une écriture des produits, de leurs catégories et des unités refuse ce que sa page refuse à la personne du jeton.
 * `ModuleApi` juge sur l'élément le droit de chaque geste, après la lecture d'une route à identifiant : la page
 * réserve le produit, la catégorie et l'unité à qui gère la structure (`Product::canCreate()`, `canWrite()`,
 * `Category::canWrite()`, `Unit::canWrite()`), et ouvre le stock et son suivi à qui vend (`Product::canStock()`,
 * stock.p.php). Un identifiant absent rend 404 avant tout refus.
 *
 * Aucun appel de bout en bout n'atteint ces refus aujourd'hui : `authorized()` ne sert une clé ou un jeton tiers qu'à
 * un administrateur, et le jeton de la caisse ne sert que qui vend. Le test lit donc la route lui-même, comme
 * `ApiRoute::run()` avant le callback, sous un jeton qui n'est pas une clé, pour la personne du planning de F1, qui ne
 * gère pas, d'abord sans la vente puis avec, son rôle recevant la vente dans la transaction.
 *
 * Lancement : dev/test package=product file=RoleGuardApi
 */
class RoleGuardApiTest extends \dev\ApiTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	const SCOPE = 'commercialisation.products';

	/** Les ressources de ce package sous le scope, que partagent aussi les compositions de la vente. */
	const RESOURCES = [Category_0_1betaApi::class, Product_0_1betaApi::class, Unit_0_1betaApi::class];

	/** Les écritures que la page ouvre à qui vend, toutes les autres étant à qui gère. */
	const ROUTES_SELLING = ['PATCH product/{id}/disableStock', 'PATCH product/{id}/enableStock', 'PATCH product/{id}/stock'];

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function tearDown(): void {

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	private function getUserPlanning(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

	}

	/** Les écritures des ressources de `RESOURCES`, `<méthode> <route>` vers leur description. */
	private function getRoutes(): array {

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				if(in_array($routeInfo['class'], self::RESOURCES, TRUE)) {
					$routes[$method.' '.$route] = $routeInfo;
				}

			}

		}

		ksort($routes);

		return $routes;

	}

	/** La personne en ligne sous un jeton que bornent F1 et `$scopes`, comme le pose `connect()`. */
	private function connectByToken(\user\User $eUser, array $scopes): void {

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\user\ConnectionLib::restrictToken([$this->eStructure['id']], $scopes);
		\structure\MemberLib::clearCache();

	}

	/**
	 * Le code du refus que lève la lecture de la route, comme `ApiRoute::run()` la fait avant le callback, ou `NULL`
	 * si elle la laisse passer.
	 */
	private function getRefusal(array $routeInfo, array $query = []): ?string {

		$data = new \ApiData($routeInfo, new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]));
		$data->eStructure = $this->eStructure;
		$data->query = $query;

		\dev\ApiTestInput::set('{}');

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/**
	 * Un élément de F1 par ressource du scope, son identifiant rangé sous la classe de la ressource, créé par la clé
	 * de l'API pour la catégorie et l'unité, et lu parmi ceux que la ressource rend pour le produit.
	 */
	private function getElements(): array {

		$category = $this->callApi('POST', 'productCategory', body: ['name' => 'zzTest catégorie des droits', 'icon' => NULL]);
		$unit = $this->callApi('POST', 'unit', body: ['singular' => 'zztest-droit', 'plural' => 'zztest-droits', 'short' => 'zzd', 'type' => 'integer', 'approximate' => FALSE]);

		$this->assertEquals([201, 201], [$category['status'], $unit['status']], 'contrôle : la clé crée une catégorie et une unité');

		$data = new \ApiData(['class' => Product_0_1betaApi::class], new \api\AccessToken());
		$data->eStructure = $this->eStructure;

		$eProduct = new Product_0_1betaApi()->getNewModel($data)
			->select('id')
			->whereStatus(Product::ACTIVE)
			->sort(['id' => SORT_DESC])
			->get();

		return [
			Category_0_1betaApi::class => $category['body']['id'],
			Unit_0_1betaApi::class => $unit['body']['id'],
			Product_0_1betaApi::class => $eProduct->empty() ? NULL : $eProduct['id']
		];

	}

	/**
	 * Ce que rend la lecture de chaque écriture du scope pour la personne en ligne : une création une fois, une route
	 * à identifiant sur l'élément de sa ressource puis sur un identifiant qu'aucun ne porte.
	 */
	private function getWriteRefusals(array $elements): array {

		$refusals = [];

		foreach($this->getRoutes() as $key => $routeInfo) {

			if($routeInfo['id'] === FALSE) {
				$refusals[$key] = $this->getRefusal($routeInfo);
				continue;
			}

			$id = $elements[$routeInfo['class']];

			$refusals[$key] = [
				'existing' => $this->getRefusal($routeInfo, ['id' => $id]),
				'absent' => $this->getRefusal($routeInfo, ['id' => $id + 100000000])
			];

		}

		return $refusals;

	}

	/** Pour chaque écriture, `$selling` sur celles de `ROUTES_SELLING` et `$manage` sur les autres, `not_found` sur un identifiant absent. */
	private function getExpected(array $refusals, ?string $manage, ?string $selling): array {

		$expected = [];

		foreach($refusals as $key => $refusal) {

			$value = in_array($key, self::ROUTES_SELLING, TRUE) ? $selling : $manage;

			$expected[$key] = is_array($refusal) ? ['existing' => $value, 'absent' => 'not_found'] : $value;

		}

		return $expected;

	}

	/**
	 * La personne du planning, qui ne gère pas, n'écrit ni produit, ni catégorie, ni unité ; sans la vente, elle ne
	 * tient pas le stock, et avec la vente, elle le tient et son suivi.
	 */
	public function testPlanningIsRefused(): void {

		$eUser = $this->getUserPlanning();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$elements = $this->getElements();

		if($this->assertDecorPresent($elements[Product_0_1betaApi::class] !== NULL, 'un produit actif de F1') === FALSE) {
			return;
		}

		$this->assertEquals([self::SCOPE], array_values(array_unique(array_map(fn(array $routeInfo) => strtok($routeInfo['scope'], ':'), $this->getRoutes()))), 'contrôle : chaque écriture de RESOURCES est sous le scope '.self::SCOPE);

		$eMember = \structure\Member::model()
			->select(['role' => \structure\Role::getSelection()])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get();

		$eRole = $eMember['role'];

		if($eRole['selling']) {
			$eRole['selling'] = FALSE;
			\structure\RoleLib::update($eRole, ['selling']);
		}

		$this->connectByToken($eUser, [self::SCOPE.':read', self::SCOPE.':write']);

		$this->assertEquals([FALSE, FALSE], [$this->eStructure->canManage(), $this->eStructure->canWriteSelling()], 'prémisse : la personne ne gère pas F1 et ne vend pas');

		$refusals = $this->getWriteRefusals($elements);

		$this->assertEquals($this->getExpected($refusals, 'user_not_allowed', 'user_not_allowed'), $refusals, 'sans la vente');

		// `RoleLib::update()` vide le cache des rôles, que `Structure::canWriteSelling()` lit
		$eRole['selling'] = TRUE;
		\structure\RoleLib::update($eRole, ['selling']);
		\structure\MemberLib::clearCache();

		$this->assertEquals([FALSE, TRUE], [$this->eStructure->canManage(), $this->eStructure->canWriteSelling()], 'prémisse : la personne vend sans gérer F1');

		$refusals = $this->getWriteRefusals($elements);

		$this->assertEquals($this->getExpected($refusals, 'user_not_allowed', NULL), $refusals, 'avec la vente');

	}

	/** Qui gère écrit tout. */
	public function testAdministratorPasses(): void {

		$elements = $this->getElements();

		if($this->assertDecorPresent($elements[Product_0_1betaApi::class] !== NULL, 'un produit actif de F1') === FALSE) {
			return;
		}

		$this->connectByToken($this->getAdmin(), [self::SCOPE.':read', self::SCOPE.':write']);

		$this->assertEquals(TRUE, $this->eStructure->canManage(), 'prémisse : l\'administrateur gère F1');

		$refusals = $this->getWriteRefusals($elements);

		$this->assertEquals($this->getExpected($refusals, NULL, NULL), $refusals);

	}

}
?>
