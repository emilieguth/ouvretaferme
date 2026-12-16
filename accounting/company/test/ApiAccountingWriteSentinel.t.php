<?php
namespace company;

/**
 * L'API garde en écriture ce que Gestion ouvrait déjà, et rien de plus : ajouter une route
 * d'écriture comptable est un arbitrage, pas un geste de routine (décision du 2026-09-09).
 *
 * Rien ne le rappelle à qui travaille dans un accounting/<paquet>/api : un create() ou un update()
 * de plus s'enregistre, sort dans la référence OpenAPI et dans la collection Postman, et devient
 * appelable par toute clé portant accounting:write, sans que personne n'ait eu à le décider. D'où
 * cet inventaire, dérivé des routes réellement enregistrées et confronté à la déclaration ci-dessous.
 *
 * Lancement : dev/test package=company file=ApiAccountingWriteSentinel
 */
class ApiAccountingWriteSentinelTest extends \Test {

	const VERSION = '0.1beta';

	/**
	 * Les scopes d'écriture comptable qu'une clé personnelle porte : celui du domaine, et le dépôt de
	 * justificatifs, qui n'ouvre que ses deux routes (décidé le 2026-11-03).
	 */
	const WRITE_SCOPES = ['accounting:write', 'accounting.proof:write'];

	/**
	 * Les routes d'écriture ouvertes côté Gestion, groupées par ressource. Une entrée de plus se
	 * discute avant de s'écrire ; une entrée qui disparaît se retire d'ici dans le même commit.
	 */
	const WRITE_ROUTES = [
		'POST account', 'PUT account/{id}', 'DELETE account/{id}',
		'POST thirdParty', 'PUT thirdParty/{id}', 'DELETE thirdParty/{id}',
		'POST journalCode', 'PUT journalCode/{id}', 'DELETE journalCode/{id}',
		'POST financialYear', 'PUT financialYear/{id}',
		'POST bankAccount', 'PUT bankAccount/{id}',
		'POST register', 'PUT register/{id}',
		'PUT cash/{id}', 'DELETE cash/{id}',
		'POST asset', 'PUT asset/{id}',
		// Les trames du livre journal, demandées le 2026-09-30. Elles ne portent aucune
		// écriture : une trame est un modèle de ventilation, que seule son application au montant d'une
		// saisie transforme en écritures, et cette application n'a pas de route.
		'POST pattern', 'PUT pattern/{id}', 'DELETE pattern/{id}',
		// Le dépôt de justificatifs, décidé le 2026-11-03 : un justificatif et ses pages, aucune
		// écriture ; son rapprochement, qui en produirait, n'a pas de route. Sous accounting.proof:write.
		'POST proof', 'POST proof/{id}/file',
	];

	/** L'inventaire, dans les deux sens : la route apparue sans arbitrage, la déclaration périmée. */
	public function testWriteRoutesAreDeclared(): void {

		$routes = $this->getWriteRoutes();

		$this->assertTrue($routes !== [], 'les routes de l\'API sont chargées');

		foreach($routes as $route) {
			$this->assertTrue(
				in_array($route, self::WRITE_ROUTES, TRUE),
				$route.' ouvre une écriture comptable de plus : la faire arbitrer, puis la déclarer dans WRITE_ROUTES'
			);
		}

		foreach(self::WRITE_ROUTES as $route) {
			$this->assertTrue(
				in_array($route, $routes, TRUE),
				$route.' est déclarée mais n\'existe plus : retirer l\'entrée'
			);
		}

	}

	/**
	 * Le pendant : ces routes ne valent que si une clé peut les porter. Retirer le scope des scopes
	 * émis les rendrait toutes inatteignables d'un coup, sans qu'aucune d'elles ne change.
	 */
	public function testWriteScopeIsIssued(): void {

		foreach(self::WRITE_SCOPES as $scope) {
			$this->assertTrue(
				in_array($scope, \api\ApiSetting::PERSONAL_SCOPE_NAMES, TRUE),
				$scope.' doit rester émis, sans quoi ses routes ci-dessus répondent 403'
			);
		}

	}

	/**
	 * Les routes enregistrées qui réclament un scope d'écriture comptable, celui du domaine ou d'un de ses
	 * usages (`ApiSetting::getDomainScope()`), sous la forme
	 * « VERBE motif ». \Api::$routes est privée : la documentation la lit déjà ainsi
	 * (\dev\ApiDocLib::getRouteInfoForClass).
	 */
	private function getWriteRoutes(): array {

		// Le registre ne se remplit qu'au premier appel d'\ApiRoute::run() : les ressources sont
		// instanciées ici comme le fait la génération de documentation.
		\ApiRoute::setVersion(self::VERSION);

		foreach(\dev\ApiDocLib::getExposedModules() as $module) {
			\ApiRoute::expose($module);
		}

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = [];

		foreach($property->getValue() as $requestMethod => $routesForMethod) {

			foreach($routesForMethod as $route => $routeInfo) {

				if(\api\ApiSetting::getDomainScope($routeInfo['scope']) === 'accounting:write') {
					$routes[] = $requestMethod.' '.$route;
				}

			}

		}

		sort($routes);

		return $routes;

	}

}
?>
