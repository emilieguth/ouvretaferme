<?php
namespace api;

/**
 * Les motifs que rend `\ApiRoute::getDeclaredRoutes()`, que la lecture `api-calls` de la porte des agents compare
 * aux routes du journal des appels : chaque motif déclaré, une fois, tel que les ressources l'écrivent, jamais un
 * chemin appelé. Aucune base : les routes se chargent en mémoire.
 *
 * Lancement : dev/test package=api file=DeclaredRoute
 */
class DeclaredRouteTest extends \Test {

	public function testDeclaredRoutesArePatternsWithoutDuplicate(): void {

		$routes = \ApiRoute::getDeclaredRoutes(ApiSetting::getVersionLatest());

		// Le registre est privé, et la documentation le lit déjà ainsi (`\dev\ApiDocLib`) : les méthodes qui portent chaque motif
		$declared = [];

		foreach(new \ReflectionProperty(\Api::class, 'routes')->getValue() as $requestMethod => $routesForMethod) {

			foreach(array_keys($routesForMethod) as $route) {
				$declared[$route][] = $requestMethod;
			}

		}

		$shared = array_key_first(array_filter($declared, fn(array $requestMethods, string $route) => count($requestMethods) > 1 and str_contains($route, '/{id}'), ARRAY_FILTER_USE_BOTH));

		if($this->assertDecorPresent($shared !== NULL, 'un motif à identifiant déclaré sous plusieurs méthodes') === FALSE) {
			return;
		}

		$this->assertEquals(1, count(array_keys($routes, $shared, TRUE)), $shared.', déclaré sous '.implode(', ', $declared[$shared]).', sort une fois');
		$this->assertEquals(count($routes), count(array_unique($routes)), 'aucun motif ne sort deux fois');
		$this->assertEquals([], array_values(preg_grep('#(^|/)[0-9]+(/|$)#', $routes)), 'aucun segment n\'est un identifiant');

		$routesSorted = $routes;
		sort($routesSorted);

		$declaredSorted = array_keys($declared);
		sort($declaredSorted);

		$this->assertEquals($declaredSorted, $routesSorted, 'chaque motif déclaré sort, et rien d\'autre');

	}

}
?>
