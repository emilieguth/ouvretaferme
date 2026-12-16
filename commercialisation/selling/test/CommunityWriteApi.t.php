<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Un groupe n'écrit aucune vente par l'API (décidé le 2026-12-12) : l'inscription à une formation écrit seule la vente
 * de la place, qu'elle juge payée sur son total. `ApiData::validateCommunityWrite()` refuse à un groupe toute route
 * autre que `GET` d'une ressource qui déclare `const COMMUNITY_WRITE = FALSE`.
 *
 * L'inventaire : chaque route d'écriture de la famille des ventes, celles des scopes `commercialisation.sales` et
 * `commercialisation.market`, et celles des ressources qui rendent une vente, une ligne, une facture ou un règlement par
 * `getNewElement()`, est sur une ressource fermée, ou ouverte dans `OPEN` avec sa raison. Une route ajoutée plus tard à
 * une ressource fermée est fermée avec elle et jouée ici ; une ressource neuve de la famille rougit tant qu'elle ne
 * s'est pas déclarée.
 *
 * Le jeu : chaque route fermée appelée sous la clé d'un réseau du décor est refusée en 403 `community_not_allowed`,
 * avant toute lecture, et sous la clé d'une structure de production passe le refus ; chaque route d'`OPEN` passe le
 * refus sous la clé du réseau.
 *
 * Non joué ici : la même route sous le jeton officiel de la caisse, qu'un groupe n'obtient pas (offre de la caisse
 * mobile, `ApiData::authorizedOfficial()`) ; le refus y est le même appel.
 *
 * Une route d'un autre domaine qui touche un règlement par son Lib n'est pas de la famille : elle entre dans
 * l'inventaire en se déclarant dans `OPEN`, comme `DELETE cash/{id}` (`accounting.cash`). Une autre route de ce genre
 * reste hors de sa vue tant qu'elle ne s'y déclare pas.
 *
 * Lancement : dev/test package=selling file=CommunityWriteApi
 */
class CommunityWriteApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	/** Réseau du décor, administré par un compte du décor : sa clé passe le rôle, l'offre et l'accès à l'API. */
	const COMMUNITY = \structure\FixtureLib::G4;

	const SCOPES = ['commercialisation.sales:', 'commercialisation.market:'];

	const MODULES = [Sale::class, Item::class, Invoice::class, \payment\Payment::class];

	const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

	/** Les routes d'écriture de la famille qu'un groupe garde, et celles d'un autre domaine qui touchent un règlement, avec la raison. */
	const OPEN = [
		'POST paymentMethod' => 'les moyens de paiement d\'une structure, qu\'un groupe règle à l\'écran (Structure::acceptPaymentSettings()) pour les places de ses formations ; aucune vente ne s\'y écrit',
		'PUT paymentMethod/{id}' => 'les moyens de paiement d\'une structure, qu\'un groupe règle à l\'écran (Structure::acceptPaymentSettings()) ; aucune vente ne s\'y écrit',
		'DELETE paymentMethod/{id}' => 'les moyens de paiement d\'une structure, qu\'un groupe règle à l\'écran (Structure::acceptPaymentSettings()) ; aucune vente ne s\'y écrit',
		'PUT sellingConfiguration' => 'les réglages de la caisse (ConfigurationLib::PROPERTIES_MARKET), que la page n\'écarte qu\'à une AMAP (Structure::acceptMarketSettings()) ; aucune vente ne s\'y écrit',
		'POST composition' => 'la composition d\'un produit, un selling\Sale de profil composition qui n\'est la vente de personne',
		'PUT composition/{id}' => 'la composition d\'un produit, un selling\Sale de profil composition qui n\'est la vente de personne',
		'DELETE composition/{id}' => 'la composition d\'un produit, un selling\Sale de profil composition qui n\'est la vente de personne',
		'PATCH composition/{id}/addProducts' => 'la composition d\'un produit, un selling\Sale de profil composition qui n\'est la vente de personne',
		'POST compositionItem' => 'un ingrédient de la composition d\'un produit, ligne d\'une vente de profil composition',
		'PUT compositionItem/{id}' => 'un ingrédient de la composition d\'un produit, ligne d\'une vente de profil composition',
		'DELETE compositionItem/{id}' => 'un ingrédient de la composition d\'un produit, ligne d\'une vente de profil composition',
		'DELETE cash/{id}' => 'la ligne d\'un cahier de caisse, qui se délie du règlement d\'une vente sans toucher au montant ni à l\'état de la vente : l\'inscription ne s\'en désaccorde pas, et un groupe tient sa comptabilité',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Les routes d'écriture de la famille et celles d'`OPEN`, par `<méthode> <route>`, chacune avec la ressource qui la
	 * pose et si cette ressource se ferme aux groupes.
	 *
	 * @return array<string, array{class: string, closed: bool}>
	 */
	private function getFamilyRoutes(): array {

		\ApiRoute::getDeclaredRoutes(static::VERSION);

		$routes = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $method => $routesByMethod) {

			if(in_array($method, self::METHODS, TRUE) === FALSE) {
				continue;
			}

			foreach($routesByMethod as $route => $routeInfo) {

				$class = new \ReflectionClass($routeInfo['class']);

				$inScope = array_any(self::SCOPES, fn(string $prefix) => str_starts_with($routeInfo['scope'], $prefix));

				$inModule = (
					$class->isSubclassOf(\ModuleApi::class) and
					in_array($class->getMethod('getNewElement')->getReturnType()->getName(), self::MODULES, TRUE)
				);

				$inOpen = array_key_exists($method.' '.$route, self::OPEN);

				if($inScope === FALSE and $inModule === FALSE and $inOpen === FALSE) {
					continue;
				}

				$routes[$method.' '.$route] = [
					'class' => $class->getName(),
					'closed' => ($class->hasConstant('COMMUNITY_WRITE') and $class->getConstant('COMMUNITY_WRITE') === FALSE),
				];

			}

		}

		ksort($routes);

		return $routes;

	}

	public function testInventory(): void {

		$routes = $this->getFamilyRoutes();

		$undeclared = [];
		$declaredClosed = [];

		foreach($routes as $key => ['class' => $class, 'closed' => $closed]) {

			$open = array_key_exists($key, self::OPEN);

			if($closed === FALSE and $open === FALSE) {
				$undeclared[] = $key.' ('.$class.')';
			}

			if($closed and $open) {
				$declaredClosed[] = $key.' ('.$class.')';
			}

		}

		$this->assertEquals([], $undeclared, 'routes d\'écriture de la famille des ventes ni fermées aux groupes ni ouvertes : poser const COMMUNITY_WRITE = FALSE sur leur ressource, ou déclarer la route dans OPEN avec la raison pour laquelle un groupe l\'écrit : '.implode(', ', $undeclared));
		$this->assertEquals([], $declaredClosed, 'routes déclarées ouvertes dans OPEN alors que leur ressource se ferme aux groupes, à retirer d\'OPEN : '.implode(', ', $declaredClosed));

		$stale = array_values(array_diff(array_keys(self::OPEN), array_keys($routes)));
		$this->assertEquals([], $stale, 'entrées d\'OPEN qui ne désignent plus aucune route d\'écriture, à retirer : '.implode(', ', $stale));

		$this->assertTrue(count(array_filter($routes, fn(array $route) => $route['closed'])) > 0, 'témoin : des routes de la famille se ferment aux groupes');

	}

	public function testCommunityRefused(): void {

		$eCommunity = $this->getCommunity();

		if($this->assertDecorPresent($eCommunity->notEmpty(), 'le réseau '.self::COMMUNITY.' du décor, groupe administré et ouvert à l\'API') === FALSE) {
			return;
		}

		$read = $this->callAs($eCommunity, 'GET', 'saleList');
		$this->assertEquals(200, $read['status'], 'témoin : un groupe lit ses ventes, '.$this->describe($read));

		foreach($this->getFamilyRoutes() as $key => ['closed' => $closed]) {

			[$method, $route] = explode(' ', $key, 2);

			$response = $this->callAs($eCommunity, $method, $route);

			if($closed) {
				$this->assertEquals([403, 'community_not_allowed'], [$response['status'], $this->getCode($response)], $key.' sous la clé d\'un groupe, '.$this->describe($response));
			} else {
				$this->assertTrue($this->getCode($response) !== 'community_not_allowed' and $response['status'] !== 500, $key.' reste ouverte à un groupe ('.self::OPEN[$key].'), '.$this->describe($response));
			}

		}

	}

	public function testProducerPasses(): void {

		$this->assertTrue($this->eStructure->isProducer(), 'témoin : la structure '.static::STRUCTURE.' du décor produit');

		foreach($this->getFamilyRoutes() as $key => ['closed' => $closed]) {

			if($closed === FALSE) {
				continue;
			}

			[$method, $route] = explode(' ', $key, 2);

			$response = $this->callAs($this->eStructure, $method, $route);

			$this->assertTrue($this->getCode($response) !== 'community_not_allowed', $key.' sous la clé d\'une structure de production, '.$this->describe($response));

		}

	}

	private function getCommunity(): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(self::COMMUNITY);

		if(
			$eStructure->empty() or
			$eStructure->isCommunity() === FALSE or
			$eStructure->acceptApi() === FALSE or
			\structure\MemberLib::getAdminsByStructure($eStructure)->empty()
		) {
			return new \structure\Structure();
		}

		return $eStructure;

	}

	/**
	 * Un appel sous la clé de `$eStructure`, sur l'identifiant 1 pour une route qui en porte un : le refus d'un groupe
	 * vient avant la lecture de l'élément, et la structure de production reçoit le refus de l'élément ou du corps.
	 * La structure du test est rendue ouverte ensuite, une lecture acceptée ayant connecté celle de la clé.
	 */
	private function callAs(\structure\Structure $eStructure, string $method, string $route): array {

		$tokenInitial = \api\ApiSetting::$devAccessToken;

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($eStructure['id']);
		$this->openStructure($eStructure);

		try {
			return $this->callApi($method, $route, get: str_contains($route, '{id}') ? ['id' => '1'] : []);
		} catch(\Throwable $e) {
			return ['status' => 500, 'body' => get_class($e).' '.$e->getMessage()];
		} finally {
			\api\ApiSetting::$devAccessToken = $tokenInitial;
			$this->openStructure($this->eStructure);
		}

	}

	private function getCode(array $response): ?string {

		if(is_array($response['body']) === FALSE) {
			return NULL;
		}

		return $response['body']['code'] ?? ($response['body'][0]['code'] ?? NULL);

	}

	private function describe(array $response): string {
		return 'reçu '.$response['status'].' '.(is_string($response['body']) ? $response['body'] : json_encode($response['body']));
	}

}
?>
