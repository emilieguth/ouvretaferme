<?php
namespace dev;

/**
 * Une paire de bornes `<nom>From` et `<nom>To` qu'une route déclare se juge dans \Api::load() : une borne
 * de début qui suit la borne de fin est refusée en 400 sous `<nom>From.after.<nom>To`. Avant, une liste
 * appelée avec `dateFrom` après `dateTo` répondait 200 et vide, relevé par un intégrateur le 05/12 sur
 * `timesheetList`, et vrai des dix-huit listes qui portent une paire de dates.
 *
 * Les cas passent par une route sonde, qui déclare les formes qu'aucune route du produit ne porte encore
 * (une paire de semaines, une borne sans sa paire). Les routes du produit passent par ApiListFilterTour.
 *
 * Lancement : dev/test package=dev file=ApiArgumentRange
 */
class ApiArgumentRangeTest extends ApiTest {

	const ROUTE = 'devArgumentRangeProbeAi';

	protected function getTransactionModel(): \ModuleModel {
		return new \api\LogModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->registerProbeRoute([
			'?dateFrom' => new \FilterValidator('date'),
			'?dateTo' => new \FilterValidator('date'),
			'?weekFrom' => new \FilterValidator('week'),
			'?weekTo' => new \FilterValidator('week'),
			'?updatedAtFrom' => new \FilterValidator('datetime'),
			'?atFrom' => new \FilterValidator('datetime'),
			'?atTo' => new \FilterValidator('datetime'),
			'?mixedFrom' => new \FilterValidator('datetime'),
			'?mixedTo' => new \FilterValidator('date'),
		]);

	}

	public function tearDown(): void {

		$this->forgetProbeRoute();

		parent::tearDown();

	}

	/** Une borne de début après la borne de fin se refuse en nommant les deux. */
	public function testInvertedDatesAreRefused(): void {

		$response = $this->callApi('GET', self::ROUTE, get: ['dateFrom' => '2026-12-31', 'dateTo' => '2026-01-01']);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['dateFrom.after.dateTo'], $this->getCodes($response));
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals(\api\AlertUi::getError('Api::argument.after', ['from' => 'dateFrom', 'to' => 'dateTo']), $response['body'][0]['message'] ?? NULL);

	}

	/** Deux bornes égales désignent un jour, et passent, comme deux bornes dans l'ordre. */
	public function testOrderedOrEqualDatesPass(): void {

		foreach([['2026-03-01', '2026-03-01'], ['2026-03-01', '2026-03-02']] as [$from, $to]) {

			$response = $this->callApi('GET', self::ROUTE, get: ['dateFrom' => $from, 'dateTo' => $to]);

			$this->assertEquals(200, $response['status'], $from.' '.$to.' '.json_encode($response['body']));

		}

	}

	/** Une semaine se compare par son lundi : 2026-W52 précède 2027-W01, et 2026-W53 existe. */
	public function testWeeksAcrossTheYear(): void {

		foreach([['2026-W52', '2027-W01'], ['2026-W53', '2027-W01'], ['2026-W53', '2026-W53']] as [$from, $to]) {

			$response = $this->callApi('GET', self::ROUTE, get: ['weekFrom' => $from, 'weekTo' => $to]);

			$this->assertEquals(200, $response['status'], $from.' '.$to.' '.json_encode($response['body']));

		}

		$response = $this->callApi('GET', self::ROUTE, get: ['weekFrom' => '2027-W01', 'weekTo' => '2026-W52']);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['weekFrom.after.weekTo'], $this->getCodes($response));

		// Écrites sans zéro devant le numéro, des semaines se compareraient mal comme des chaînes :
		// 2026-W9 suivrait 2026-W10. Le format les refuse avant toute comparaison.
		$response = $this->callApi('GET', self::ROUTE, get: ['weekFrom' => '2026-W9', 'weekTo' => '2026-W10']);

		$this->assertEquals(['weekFrom.check'], $this->getCodes($response));

	}

	/** 2027 n'a que 52 semaines : 2027-W53 se refuse comme une semaine mal écrite, et la paire ne se juge pas. */
	public function testWeekThatDoesNotExistIsRefusedWithTheFormat(): void {

		$response = $this->callApi('GET', self::ROUTE, get: ['weekFrom' => '2027-W53', 'weekTo' => '2027-W01']);

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['weekFrom.check'], $this->getCodes($response));

		$response = $this->callApi('GET', self::ROUTE, get: ['weekFrom' => '2027-W01', 'weekTo' => '2027-W53']);

		$this->assertEquals(['weekTo.check'], $this->getCodes($response));

	}

	/** Une borne sans sa paire déclarée ne se juge pas, même quand la requête porte un argument qui en a le nom. */
	public function testBoundWithoutDeclaredPairIsNotJudged(): void {

		$response = $this->callApi('GET', self::ROUTE, get: ['updatedAtFrom' => '2027-01-01 00:00:00', 'updatedAtTo' => '2026-01-01 00:00:00']);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

	}

	/** Une date-heure se compare par son instant, qu'elle soit écrite avec un T ou avec une espace. */
	public function testDatetimeComparedAsInstant(): void {

		$response = $this->callApi('GET', self::ROUTE, get: ['atFrom' => '2026-01-01T10:00', 'atTo' => '2026-01-01 09:00:00']);

		$this->assertEquals(['atFrom.after.atTo'], $this->getCodes($response));

		$response = $this->callApi('GET', self::ROUTE, get: ['atFrom' => '2026-01-01 09:00:00', 'atTo' => '2026-01-01T10:00']);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

	}

	/** Une date-heure face à une date ne se juge pas : comparé à minuit, le jour même refuserait 10:00. */
	public function testMixedPairIsNotJudged(): void {

		$response = $this->callApi('GET', self::ROUTE, get: ['mixedFrom' => '2026-01-01T10:00', 'mixedTo' => '2026-01-01']);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

	}

	private function getCodes(array $response): array {
		return is_array($response['body']) ? array_column($response['body'], 'code') : [];
	}

	/**
	 * \Api::$routes est privée : l'y écrire fait passer la sonde par le vrai \ApiRoute::run() sans exposer
	 * de ressource (même procédé que ApiNotActionTest).
	 */
	private function registerProbeRoute(array $arguments): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		$routes['GET'][self::ROUTE] = [
			'requestMethod' => 'GET',
			'requestRoute' => self::ROUTE,
			'class' => ApiArgumentRangeProbe::class,
			'id' => FALSE,
			'callback' => fn(\ApiData $data) => $data->push('probe', TRUE),
			'arguments' => $arguments,
			'scope' => 'general:read',
			'reference' => TRUE
		];

		$property->setValue(NULL, $routes);

	}

	/** La route ne survit pas au cas : le registre est statique, les tests suivants la verraient. */
	private function forgetProbeRoute(): void {

		$property = new \ReflectionProperty(\Api::class, 'routes');

		$routes = $property->getValue();

		unset($routes['GET'][self::ROUTE]);

		$property->setValue(NULL, $routes);

	}

}

/** La ressource de la sonde, sans module : elle ne lit que ses arguments. */
class ApiArgumentRangeProbe extends \Api {

	public string $scopeName = 'general';

}
?>
