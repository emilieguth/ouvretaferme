<?php
namespace series;

/**
 * Continuer ou arrêter une culture pérenne par l'API (`PATCH series/{id}/continue` et `finish`,
 * production/series/api/Series_0_1beta.a.php), comme les deux boutons du plan de culture
 * (page/series.p.php, perennialContinued et perennialFinished).
 *
 * Seule une saison encore en culture se continue ou s'arrête (`Series::acceptPerennialContinue()`,
 * `acceptPerennialFinish()`). De deux demandes simultanées, la seconde ne trouve plus la saison en culture
 * quand `SeriesLib::updatePerennialContinued()` l'écrit : une saison n'a jamais deux suites. Ici, la course se
 * rejoue par deux copies de la même saison lues avant la première écriture, ce que voit la seconde demande.
 *
 * Le refus d'un emplacement qui n'existe plus la saison suivante défait la transaction du test avec la sienne : il est
 * éprouvé à part, par SeriesPerennialApiRollBackTest.
 *
 * Lancement : dev/test package=series file=SeriesPerennialApi
 */
class SeriesPerennialApiTest extends SeriesFixtureTest {

	const EMAIL_PLANNING = 'decor.f1.planning@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new SeriesModel();
	}

	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;

		\user\ConnectionLib::unrestrict();
		\structure\MemberLib::clearCache();

		parent::tearDown();

	}

	private function createPerennial(): Series {

		return SeriesLib::getById($this->createSeriesPerennial()['id']);

	}

	/** Un refus du module, en 400, avec son message de Alert.u.php et non le texte anglais d'une exception de route. */
	private function assertRefused(array $response, string $gesture): void {

		$code = 'Series::perennialStatus.'.$gesture;

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals($code, $response['body'][0]['code'] ?? NULL);
		$this->assertEquals(AlertUi::getError($code), $response['body'][0]['message'] ?? NULL);

	}

	/** Les saisons de la culture, de la première à la dernière : `continue` en ajoute une, et une seule. */
	private function countSeasons(Series $eSeries): int {

		return Series::model()
			->wherePerennialFirst($eSeries['perennialFirst'])
			->count();

	}

	private function getStatus(Series $eSeries): string {

		return Series::model()
			->select('perennialStatus')
			->whereId($eSeries)
			->getValue('perennialStatus');

	}

	/** La page lit les mêmes `accept*` que la route (page/series.p.php). */
	private function assertAccepts(bool $expected, Series $eSeries, string $case): void {

		$this->assertEquals($expected, $eSeries->acceptPerennialContinue(), $case.' : acceptPerennialContinue()');
		$this->assertEquals($expected, $eSeries->acceptPerennialFinish(), $case.' : acceptPerennialFinish()');

	}

	public function testContinue(): void {

		$eSeries = $this->createPerennial();

		$this->assertAccepts(TRUE, $eSeries, 'une saison en culture');

		$response = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));
		$this->assertTrue(($response['body']['id'] ?? NULL) !== $eSeries['id'], 'la réponse rend la série créée, pas celle continuée');
		$this->assertEquals($eSeries['perennialFirst']['id'], $response['body']['perennialFirst'] ?? NULL);
		$this->assertEquals($eSeries['perennialSeason'] + 1, $response['body']['perennialSeason'] ?? NULL);
		$this->assertEquals($eSeries['season'] + 1, $response['body']['season'] ?? NULL);
		$this->assertEquals(Series::GROWING, $response['body']['perennialStatus'] ?? NULL);

		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeries));
		$this->assertEquals(2, $this->countSeasons($eSeries));

	}

	public function testContinueTwiceIsRefused(): void {

		$eSeries = $this->createPerennial();

		$first = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);
		$this->assertEquals(201, $first['status']);

		$this->assertAccepts(FALSE, SeriesLib::getById($eSeries['id']), 'une saison continuée');

		$second = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertRefused($second, 'continue');
		$this->assertEquals(2, $this->countSeasons($eSeries), 'une seule suite');

	}

	/**
	 * La seconde de deux demandes simultanées a lu la saison en culture avant que la première l'écrive :
	 * son `accept*` passe, et c'est la mise à jour conditionnelle du Lib qui la refuse, sans rien créer.
	 */
	public function testConcurrentContinueCreatesOneSeason(): void {

		$eSeries = $this->createPerennial();

		$eSeriesFirst = SeriesLib::getById($eSeries['id']);
		$eSeriesSecond = SeriesLib::getById($eSeries['id']);

		$this->assertTrue($eSeriesSecond->acceptPerennialContinue(), 'prémisse : la seconde demande a lu la saison en culture');

		$this->assertTrue(SeriesLib::updatePerennialContinued($eSeriesFirst)->notEmpty());
		$this->assertTrue(SeriesLib::updatePerennialContinued($eSeriesSecond)->empty(), 'la seconde demande ne crée rien');

		$this->assertEquals(2, $this->countSeasons($eSeries));

		$this->assertTrue(SeriesLib::updatePerennialFinished(SeriesLib::getById($eSeries['id'])) === FALSE, 'une saison continuée ne s\'arrête plus');
		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeries));

	}

	/** Une culture arrêtée pendant qu'une demande de la continuer est en cours reste arrêtée, sans suite. */
	public function testConcurrentFinishThenContinue(): void {

		$eSeries = $this->createPerennial();

		$eSeriesStale = SeriesLib::getById($eSeries['id']);

		$this->assertTrue(SeriesLib::updatePerennialFinished(SeriesLib::getById($eSeries['id'])));
		$this->assertTrue(SeriesLib::updatePerennialContinued($eSeriesStale)->empty(), 'la demande en retard ne crée rien');

		$this->assertEquals(Series::FINISHED, $this->getStatus($eSeries));
		$this->assertEquals(1, $this->countSeasons($eSeries));

	}

	public function testFinish(): void {

		$eSeries = $this->createPerennial();

		$response = $this->callApi('PATCH', 'series/{id}/finish', get: ['id' => $eSeries['id']]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($eSeries['id'], $response['body']['id'] ?? NULL);
		$this->assertEquals(Series::FINISHED, $response['body']['perennialStatus'] ?? NULL);
		$this->assertEquals($eSeries['perennialSeason'], $response['body']['perennialLifetime'] ?? NULL);

		$this->assertAccepts(FALSE, SeriesLib::getById($eSeries['id']), 'une culture arrêtée');

		$finishAgain = $this->callApi('PATCH', 'series/{id}/finish', get: ['id' => $eSeries['id']]);

		$this->assertRefused($finishAgain, 'finish');

		$continue = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertRefused($continue, 'continue');
		$this->assertEquals(1, $this->countSeasons($eSeries), 'une culture arrêtée ne se continue pas');

	}

	public function testFinishContinuedIsRefused(): void {

		$eSeries = $this->createPerennial();

		$this->assertEquals(201, $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']])['status']);

		$response = $this->callApi('PATCH', 'series/{id}/finish', get: ['id' => $eSeries['id']]);

		$this->assertRefused($response, 'finish');
		$this->assertEquals(Series::CONTINUED, $this->getStatus($eSeries));

	}

	public function testAnnualIsRefused(): void {

		$eSeries = $this->createSeries('Annuelle refusée');

		$this->assertAccepts(FALSE, SeriesLib::getById($eSeries['id']), 'une annuelle');

		$continue = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertRefused($continue, 'continue');

		$finish = $this->callApi('PATCH', 'series/{id}/finish', get: ['id' => $eSeries['id']]);

		$this->assertRefused($finish, 'finish');

		$this->assertEquals(0, Series::model()->whereStructure($this->eStructure)->whereSeason($eSeries['season'] + 1)->whereName($eSeries['name'])->count(), 'aucune suite créée');

	}

	public function testLastSeasonIsNotContinued(): void {

		$eSeries = $this->createPerennial();
		$seasonLast = (int)$this->eStructure->conf(\map\Configuration::class)['seasonLast'];

		// build() refuserait seulement une saison hors des saisons ouvertes : la dernière l'est, et le décor
		// la pose sans le contrôle des interventions que l'écran lancerait sur un changement de saison.
		Series::model()->update($eSeries, ['season' => $seasonLast]);
		$eSeries = SeriesLib::getById($eSeries['id']);

		$this->assertFalse($eSeries->acceptPerennialContinue(), 'la saison suivante n\'est pas ouverte');
		$this->assertTrue($eSeries->acceptPerennialFinish(), 'la saison reste à arrêter');

		$continue = $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']]);

		$this->assertRefused($continue, 'continue');
		$this->assertEquals(1, $this->countSeasons($eSeries), 'aucune saison hors des saisons ouvertes');
		$this->assertEquals(Series::GROWING, $this->getStatus($eSeries));

	}

	public function testReadScopeIsRefused(): void {

		$eSeries = $this->createPerennial();

		\api\ApiSetting::$devScopes = ['production.crops:read'];

		foreach(['continue', 'finish'] as $route) {

			$response = $this->callApi('PATCH', 'series/{id}/'.$route, get: ['id' => $eSeries['id']]);

			$this->assertEquals(403, $response['status'], $route);
			$this->assertEquals('scope_not_allowed', $response['body'][0]['code'] ?? NULL, $route);

		}

		\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write'];

		$this->assertEquals(201, $this->callApi('PATCH', 'series/{id}/continue', get: ['id' => $eSeries['id']])['status'], 'le scope d\'écriture ouvre la route');

	}

	public function testForeignStructureIsNotFound(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		// Insertion directe : createSeriesPerennial() pose la structure du décor, et le cas veut une pérenne d'une
		// autre structure, dont build() n'aurait aucune valeur à refuser.
		$eSeriesForeign = new Series([
			'structure' => $this->getStructureForeign(),
			'name' => 'Pérenne étrangère',
			'cycle' => Series::PERENNIAL,
			'perennialSeason' => 1,
			'perennialStatus' => Series::GROWING,
			'use' => Series::BLOCK,
			'mode' => Series::OPEN_FIELD,
			'season' => $this->getSeason(),
			'plants' => 0
		]);

		Series::model()->insert($eSeriesForeign);

		foreach(['continue', 'finish'] as $route) {

			$response = $this->callApi('PATCH', 'series/{id}/'.$route, get: ['id' => $eSeriesForeign['id']]);

			$this->assertEquals(404, $response['status'], $route);
			$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL, $route);

		}

		$this->assertEquals(Series::GROWING, $this->getStatus($eSeriesForeign));

	}

	/**
	 * La page réserve les deux gestes à qui gère la structure (`Series::canWrite()`). Aucun jeton n'atteint
	 * aujourd'hui ces routes pour une personne qui ne gère pas (`authorized()` relit l'administration d'une clé
	 * ou d'un tiers, le jeton officiel ne sert pas `production.crops`) : le test appelle la route elle-même,
	 * sous un jeton qui n'est pas une clé et pour la personne du planning de F1, comme hr\ManageGuardApiTest.
	 */
	public function testPlanningIsRefused(): void {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_PLANNING)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_PLANNING.' de F1') === FALSE) {
			return;
		}

		$eSeries = $this->createPerennial();

		// Une première demande charge les routes de la ressource
		$this->callApi('GET', 'series/{id}', get: ['id' => $eSeries['id']]);

		\user\ConnectionLib::setOnline($eUser, byToken: TRUE);
		\structure\MemberLib::clearCache();

		$this->assertEquals(FALSE, $this->eStructure->canManage(), 'prémisse : la personne du planning ne gère pas F1');

		$routes = new \ReflectionProperty(\Api::class, 'routes')->getValue();

		foreach(['continue', 'finish'] as $route) {

			$routeInfo = $routes['PATCH']['series/{id}/'.$route];

			$data = new \ApiData($routeInfo, new \api\AccessToken([
				'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
			]));
			$data->eStructure = $this->eStructure;
			$data->query = ['id' => $eSeries['id']];

			$code = NULL;

			// `ModuleApi::load()` lit la série puis juge le geste, avant le callback, comme `ApiRoute::run()`
			try {
				$data->api->load($data, $routeInfo);
				($routeInfo['callback'])($data);
			} catch(\ApiException $e) {
				$code = $e->getCode();
			}

			$this->assertEquals('user_not_allowed', $code, $route);

		}

		$this->assertEquals(Series::GROWING, $this->getStatus($eSeries));
		$this->assertEquals(1, $this->countSeasons($eSeries));

	}

}
?>
