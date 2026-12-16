<?php
namespace api;

/**
 * `\ApiRoute::writeRoute()` défait l'écriture d'une route qui refuse après avoir écrit, comme `task/{id}/harvest`
 * qui rejuge ses refus après `TaskLib::update()` : l'appelant lit un refus, rien ne doit rester en base. Une route
 * d'essai le fait exprès (`WriteRouteProbe_0_1betaApi`), sur une espèce de F1.
 *
 * Le cas ferme la transaction du test : sous une transaction ouverte par l'appelant, `writeRoute()` ne défait rien et
 * rend la pile au niveau d'entrée. L'espèce s'écrit donc pour de bon, et se retire en sortant.
 *
 * Une route hors de `ModuleApi` n'ouvre pas de transaction propre : `writeRoute()` défait alors celle qu'un Lib laisse
 * ouverte sur son refus, sans quoi la clôture du journal resterait dedans (`WriteRouteOpenProbe_0_1betaApi`).
 *
 * Lancement : dev/test package=api file=ApiWriteRouteUndo
 */
class ApiWriteRouteUndoTest extends \dev\ApiTest {

	const CLOSED_BY_TEST = TRUE;

	protected function getTransactionModel(): \ModuleModel {
		return new AccessTokenModel();
	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::unrestrict();

	}

	public function testRefusalAfterTheWriteIsUndone(): void {

		$this->getTransactionModel()->rollBack();

		$ePlant = new \plant\Plant([
			'name' => 'Espèce de writeRoute '.uniqid(),
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		try {

			\ApiRoute::getDeclaredRoutes(self::VERSION);
			new WriteRouteProbe_0_1betaApi();

			try {
				\ApiRoute::writeRoute(self::VERSION, 'PATCH', 'writeRouteProbe/{id}', $ePlant['id'], json_encode(['name' => 'Écrit puis refusé']), $this->getAccessToken(), ScopeLib::getNamesWithRead(ApiSetting::PERSONAL_SCOPE_NAMES));
				$this->assertTrue(FALSE, 'la route refuse');
			} catch(\ApiException $e) {
				$this->assertEquals('probe_refused', $e->getCode());
			}

			$this->assertEquals($ePlant['name'], \plant\Plant::model()->select('name')->whereId($ePlant['id'])->get()['name'], 'l\'écriture est défaite');
			$this->assertFalse(\plant\Plant::model()->inTransaction(), 'aucune transaction ne reste ouverte');

			$eLog = Log::model()
				->select('status', 'responseStatusCode')
				->whereReference($this->eStructure['id'])
				->whereRoute('writeRouteProbe/{id}')
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertEquals([Log::ERROR, 400], [$eLog['status'], $eLog['responseStatusCode']], 'la ligne du journal reste, close sur le refus');

		} finally {

			\plant\PlantLib::delete($ePlant);

			Log::model()
				->whereReference($this->eStructure['id'])
				->whereRoute('writeRouteProbe/{id}')
				->delete();

		}

	}

	public function testTransactionLeftOpenIsUndone(): void {

		$this->getTransactionModel()->rollBack();

		$ePlant = new \plant\Plant([
			'name' => 'Espèce de writeRoute '.uniqid(),
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		\plant\PlantLib::create($ePlant);

		try {

			\ApiRoute::getDeclaredRoutes(self::VERSION);
			new WriteRouteOpenProbe_0_1betaApi();

			try {
				\ApiRoute::writeRoute(self::VERSION, 'PATCH', 'writeRouteOpenProbe/{id}', $ePlant['id'], json_encode(['name' => 'Écrit sous une transaction laissée ouverte']), $this->getAccessToken(), ScopeLib::getNamesWithRead(ApiSetting::PERSONAL_SCOPE_NAMES));
				$this->assertTrue(FALSE, 'la route refuse');
			} catch(\ApiException $e) {
				$this->assertEquals('probe_refused', $e->getCode());
			}

			$this->assertEquals([], array_keys(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => $state['connection'])), 'aucune transaction MySQL ne reste ouverte : la clôture du journal est écrite pour de bon');
			$this->assertEquals($ePlant['name'], \plant\Plant::model()->select('name')->whereId($ePlant['id'])->get()['name'], 'l\'écriture de la transaction laissée ouverte est défaite');

			$eLog = Log::model()
				->select('status', 'responseStatusCode')
				->whereReference($this->eStructure['id'])
				->whereRoute('writeRouteOpenProbe/{id}')
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertEquals([Log::ERROR, 400], [$eLog['status'], $eLog['responseStatusCode']], 'la clôture du journal est écrite pour de bon');

		} finally {

			\plant\PlantLib::delete($ePlant);

			Log::model()
				->whereReference($this->eStructure['id'])
				->whereRoute('writeRouteOpenProbe/{id}')
				->delete();

		}

	}

	private function getAccessToken(): AccessToken {

		$eAccessToken = $this->getDevAccessToken($this->eStructure['id']);
		$eAccessToken['client'] = new Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]);

		return $eAccessToken;

	}

}

/**
 * Une route qui écrit puis refuse, posée par le seul cas qui l'appelle.
 */
class WriteRouteProbe_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->requestPatch('writeRouteProbe/{id}', [], function(\ApiData $data) {

			$data->e['name'] = $data->body['name'];

			\plant\PlantLib::update($data->e, ['name']);

			throw new \ApiException('Refused after the write', 'probe_refused', 400);

		});

	}

	public function getNewModel(\ApiData $data): \plant\PlantModel {

		return new \plant\PlantModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): \plant\Plant {

		return new \plant\Plant([
			'structure' => $data->eStructure
		]);

	}

}
/**
 * Une route hors de `ModuleApi` dont l'écriture ouvre une transaction et refuse sans la fermer, posée par le seul cas
 * qui l'appelle.
 */
class WriteRouteOpenProbe_0_1betaApi extends \Api {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->requestPatch('writeRouteOpenProbe/{id}', [], function(\ApiData $data) {

			$ePlant = \plant\Plant::model()
				->select('id', 'name', 'structure')
				->whereId((int)$data->query['id'])
				->get();

			\plant\Plant::model()->beginTransaction();

			$ePlant['name'] = $data->body['name'];

			\plant\PlantLib::update($ePlant, ['name']);

			throw new \ApiException('Refused with a transaction left open', 'probe_refused', 400);

		});

	}

}
?>
