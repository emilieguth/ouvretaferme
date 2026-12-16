<?php
namespace structure;

/**
 * Test bout-en-bout de l'API publique structure\Configuration
 * (base/structure/api/Configuration_0_1beta.a.php).
 *
 * Lancement : dev/test package=structure file=ConfigurationApi
 */
class ConfigurationApiTest extends \dev\ApiTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_EMPLOYEE = 'decor.f1.planning@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new ConfigurationModel();
	}

	/** Le mémo des réglages de production survit au retour arrière de la transaction, comme la borne d'un jeton. */
	public function tearDown(): void {

		\api\ApiSetting::$devScopes = NULL;
		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($this->eStructure['id']);

		\user\ConnectionLib::unrestrict();
		\user\ConnectionLib::setOnline($this->getAdmin(), byToken: FALSE);
		MemberLib::clearCache();

		parent::tearDown();

		\map\ConfigurationLib::forgetAll();
		StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

	}

	/** Les réglages de production vivent dans la base de chaque structure, déjà migrée par l'appel ou par `init()`. */
	protected function readSeasons(Structure $eStructure): array {

		StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eConfiguration = \map\ConfigurationLib::readByStructure($eStructure);

		return ['seasonFirst' => $eConfiguration['seasonFirst'], 'seasonLast' => $eConfiguration['seasonLast']];

	}

	// Sans build() : le test pose la dernière saison qu'il éprouve, une valeur que l'écran atteint d'une saison à la fois
	protected function setSeasonLast(Structure $eStructure, int $season): void {
		\map\ConfigurationLib::updateProperties($eStructure, ['seasonLast' => $season]);
	}

	protected function getThirdPartyAccessToken(Structure $eStructure, \user\User $eUser): \api\AccessToken {

		return new \api\AccessToken([
			'client' => new \api\Client(['isOfficial' => FALSE, 'isPersonal' => FALSE]),
			'reference' => $eStructure['id'],
			'user' => $eUser,
		]);

	}

	/**
	 * Le code du refus que lève la lecture d'une action, comme `ApiRoute::run()` la fait avant le callback, sous un
	 * jeton qui n'est pas une clé, ou `NULL` si elle la laisse passer : le `load()` de la ressource charge la
	 * configuration, puis `ModuleApi` juge le geste de la route, sans identifiant. Le corps vide d'une action sans
	 * argument se lit comme l'objet vide.
	 */
	protected function load(Structure $eStructure): ?string {

		$eAccessToken = new \api\AccessToken([
			'client' => new \api\Client(['isPersonal' => FALSE, 'isOfficial' => FALSE])
		]);

		\ApiRoute::getDeclaredRoutes(\api\ApiSetting::getVersionLatest());

		$routeInfo = new \ReflectionProperty(\Api::class, 'routes')->getValue()['PATCH']['configuration/seasonFirst'];

		$data = new \ApiData($routeInfo, $eAccessToken);
		$data->eStructure = $eStructure;

		\dev\ApiTestInput::set('');

		try {
			new \ReflectionMethod(\ApiRoute::class, 'loadInput')->invoke(NULL, $data, $routeInfo);
		} catch(\ApiException $e) {
			return $e->getCode();
		} finally {
			\dev\ApiTestInput::restore();
		}

		return NULL;

	}

	/** Exposés quel que soit le type de structure. */
	protected const COMMON = [
		'id',
		'hasVat', 'vatNumber', 'vatChargeability', 'vatDebitsOption',
		'stockNotes', 'stockNotesUpdatedAt', 'stockNotesUpdatedBy'
	];

	/** Réservés à une structure qui produit. */
	protected const PRODUCER_ONLY = [
		'seasonFirst', 'seasonLast',
		'defaultBedLength', 'defaultBedWidth', 'defaultAlleyWidth',
		'organicCertifier',
	];

	protected function getConfiguration(): Configuration {
		return ConfigurationLib::readByStructure($this->eStructure);
	}

	/**
	 * Bascule le type de la structure de référence, la transaction du test étant annulée derrière.
	 * \ApiData::authorized() relit la structure à chaque appel, le changement est donc pris en compte.
	 */
	protected function setStructureType(string $type): void {

		Structure::model()
			->whereId($this->eStructure)
			->update(['type' => $type]);

	}

	public function testRead(): void {

		$this->assertEquals(Structure::PRODUCER, $this->eStructure['type']);

		$response = $this->callApi('GET', 'configuration');

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eConfiguration['id'], $response['body']['id']);
		$this->assertEquals($eConfiguration['hasVat'], $response['body']['hasVat']);
		$this->assertEquals(\map\ConfigurationLib::readByStructure($this->eStructure)['seasonLast'], $response['body']['seasonLast'], 'la saison se lit dans map\Configuration');
		$this->assertEquals(\product\ConfigurationLib::readByStructure($this->eStructure)['stockNotes'], $response['body']['stockNotes'], 'les notes se lisent dans product\Configuration');

	}

	/**
	 * Rien d'autre ne sort que les colonnes déclarées. Les réglages des ventes (taux de TVA par
	 * défaut, adresse électronique, caisse) ont leur ressource, `sellingConfiguration`.
	 */
	public function testExposesNothingElse(): void {

		$response = $this->callApi('GET', 'configuration');

		$this->assertEquals(
			array_merge(self::COMMON, self::PRODUCER_ONLY),
			array_keys($response['body'])
		);

	}

	/** Une boutique ou un groupe n'a ni plan de culture ni certification bio. */
	public function testNonProducerHidesCropAndMarket(): void {

		foreach([Structure::SHOP, Structure::COMMUNITY] as $type) {

			$this->setStructureType($type);

			$response = $this->callApi('GET', 'configuration');

			$this->assertEquals(200, $response['status']);
			$this->assertEquals(self::COMMON, array_keys($response['body']));

		}

	}

	/**
	 * Une AMAP n'a pas d'API (décision 7B du lot E2) : `ApiData::authorized()` la refuse avant toute
	 * route, jeton valide ou non, et la même structure redevenue productrice répond de nouveau.
	 */
	public function testAmapIsRefused(): void {

		$this->setStructureType(Structure::AMAP);

		$response = $this->callApi('GET', 'configuration');

		$this->assertEquals(403, $response['status']);
		$this->assertEquals('structure_not_allowed', $response['body'][0]['code'] ?? NULL);

		$this->setStructureType(Structure::PRODUCER);

		$this->assertEquals(200, $this->callApi('GET', 'configuration')['status']);

	}

	/** Le régime de TVA reste lisible sur une structure qui ne produit pas. */
	public function testVatIsExposedToNonProducer(): void {

		$this->setStructureType(Structure::SHOP);

		$response = $this->callApi('GET', 'configuration');

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals($eConfiguration['hasVat'], $response['body']['hasVat']);
		$this->assertEquals($eConfiguration['vatChargeability'], $response['body']['vatChargeability']);

	}

	public function testWriteRoutesAreNotExposed(): void {

		foreach([['POST', 'configuration'], ['PUT', 'configuration'], ['DELETE', 'configuration']] as [$method, $route]) {

			$response = $this->callApi($method, $route);

			$this->assertEquals(405, $response['status']);
			$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

		}

	}

	/**
	 * Ouvrir une saison (`PATCH configuration/seasonFirst` et `seasonLast`) : la saison d'avant la première, la saison
	 * d'après la dernière, rendues par la route et relues en base.
	 */
	public function testOpenSeasons(): void {

		$before = $this->readSeasons($this->eStructure);

		$response = $this->callApi('PATCH', 'configuration/seasonFirst');

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(['seasonFirst' => $before['seasonFirst'] - 1, 'seasonLast' => $before['seasonLast']], $response['body'], 'la saison qui précède la première est ouverte');
		$this->assertEquals($response['body'], $this->readSeasons($this->eStructure), 'relue en base');

		// La dernière saison sous la borne, que la ligne d'une structure du décor peut avoir déjà atteinte
		$this->setSeasonLast($this->eStructure, \Clock::year() + 1);

		$response = $this->callApi('PATCH', 'configuration/seasonLast');

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals(['seasonFirst' => $before['seasonFirst'] - 1, 'seasonLast' => \Clock::year() + 2], $response['body'], 'la saison qui suit la dernière est ouverte');
		$this->assertEquals($response['body'], $this->readSeasons($this->eStructure), 'relue en base');

	}

	/** Pas de saison plus de dix ans après l'année en cours, comme au menu des saisons (`StructureUi`). */
	public function testSeasonLastIsBounded(): void {

		$this->setSeasonLast($this->eStructure, \Clock::year() + 9);

		$this->assertEquals(200, $this->callApi('PATCH', 'configuration/seasonLast')['status'], 'la dixième année reste ouverte');

		$response = $this->callApi('PATCH', 'configuration/seasonLast');

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals('Configuration::seasonLast.future', $response['body'][0]['code'] ?? NULL);
		$this->assertTrue(($response['body'][0]['message'] ?? '') !== '', 'le refus porte son message');
		$this->assertEquals(\Clock::year() + 10, $this->readSeasons($this->eStructure)['seasonLast'], 'rien n\'est écrit');

	}

	/** Le geste est celui du plan de culture : sans l'usage des séries ni le domaine de production, même avec toute la structure, il est refusé. */
	public function testOpenSeasonRequiresProductionScope(): void {

		$before = $this->readSeasons($this->eStructure);

		\api\ApiSetting::$devScopes = ['general:read', 'general:write'];

		$this->assertEquals(200, $this->callApi('GET', 'configuration')['status'], 'la clé lit la configuration');

		foreach(['seasonFirst', 'seasonLast'] as $property) {

			$response = $this->callApi('PATCH', 'configuration/'.$property);

			$this->assertEquals([403, 'scope_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], $property.' : '.json_encode($response['body']));

		}

		$this->assertEquals($before, $this->readSeasons($this->eStructure), 'rien n\'est écrit');

		\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write'];

		$this->assertEquals(200, $this->callApi('PATCH', 'configuration/seasonFirst')['status'], 'l\'usage du plan de culture, que demande une application, suffit');

		\api\ApiSetting::$devScopes = ['production:read', 'production:write'];

		$this->assertEquals(200, $this->callApi('PATCH', 'configuration/seasonFirst')['status'], 'le domaine de production l\'ouvre aussi');

		\api\ApiSetting::$devScopes = ['production.tasks:read', 'production.tasks:write'];

		$this->assertEquals([403, 'scope_not_allowed'], [$this->callApi('PATCH', 'configuration/seasonLast')['status'], $this->callApi('PATCH', 'configuration/seasonLast')['body'][0]['code'] ?? NULL], 'un autre usage de production ne l\'ouvre pas');

	}

	/**
	 * La page réserve le geste à qui gère la structure (`map\Configuration::canWrite()`). Un jeton tiers ne sert qu'un
	 * administrateur, que `authorized()` relit : la personne du planning est refusée là, puis par la lecture de la route,
	 * jouée comme le ferait un jeton délivré avant que l'administration lui soit retirée (modèle :
	 * `hr/test/ManageGuardApi.t.php`).
	 */
	public function testOpenSeasonRequiresManager(): void {

		$cUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail('IN', [self::EMAIL_ADMIN, self::EMAIL_EMPLOYEE])
			->getCollection(index: 'email');

		if($this->assertDecorPresent($cUser->count() === 2, 'les comptes '.self::EMAIL_ADMIN.' et '.self::EMAIL_EMPLOYEE.' de F1') === FALSE) {
			return;
		}

		$before = $this->readSeasons($this->eStructure);

		// Les scopes qu'une application obtient par une demande d'accès, et non ceux d'une clé
		\api\ApiSetting::$devScopes = ['production.crops:read', 'production.crops:write'];

		\api\ApiSetting::$devAccessToken = fn() => $this->getThirdPartyAccessToken($this->eStructure, $cUser[self::EMAIL_EMPLOYEE]);

		$response = $this->callApi('PATCH', 'configuration/seasonFirst');

		$this->assertEquals([403, 'user_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($response['body']));
		$this->assertEquals($before, $this->readSeasons($this->eStructure), 'rien n\'est écrit');

		\user\ConnectionLib::setOnline($cUser[self::EMAIL_EMPLOYEE], byToken: TRUE);
		\structure\MemberLib::clearCache();

		$this->assertFalse($this->eStructure->canManage(), 'prémisse : la personne du planning ne gère pas F1');
		$this->assertEquals('user_not_allowed', $this->load($this->eStructure), 'la route refuse qui ne gère pas');

		\user\ConnectionLib::setOnline($cUser[self::EMAIL_ADMIN], byToken: TRUE);
		\structure\MemberLib::clearCache();

		$this->assertEquals(NULL, $this->load($this->eStructure), 'la route laisse passer qui gère');

		\api\ApiSetting::$devAccessToken = fn() => $this->getThirdPartyAccessToken($this->eStructure, $cUser[self::EMAIL_ADMIN]);

		$this->assertEquals(200, $this->callApi('PATCH', 'configuration/seasonFirst')['status'], 'le jeton tiers de l\'administrateur ouvre la saison');

	}

	/**
	 * Un jeton n'agit que sur sa structure : celui de F2 ouvre la saison de F2 sans toucher à celle de F1, et un jeton
	 * qui désigne F1 au nom de l'administrateur de F2 est refusé.
	 */
	public function testOpenSeasonStaysInTheStructureOfTheToken(): void {

		$eStructureOther = StructureLib::getById(FixtureLib::F2);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2') === FALSE) {
			return;
		}

		$before = $this->readSeasons($this->eStructure);
		$beforeOther = $this->readSeasons($eStructureOther);

		\api\ApiSetting::$devAccessToken = fn() => $this->getDevAccessToken($eStructureOther['id']);

		$response = $this->callApi('PATCH', 'configuration/seasonFirst');

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($beforeOther['seasonFirst'] - 1, $this->readSeasons($eStructureOther)['seasonFirst'], 'la saison de F2 est ouverte');
		$this->assertEquals($before, $this->readSeasons($this->eStructure), 'celle de F1 ne bouge pas');

		$eUserOther = (\api\ApiSetting::$devAccessTokenUser)($eStructureOther['id']);

		$this->assertFalse(MemberLib::isAdmin($eUserOther, $this->eStructure), 'prémisse : l\'administrateur de F2 n\'administre pas F1');

		\api\ApiSetting::$devAccessToken = fn() => $this->getThirdPartyAccessToken($this->eStructure, $eUserOther);

		$response = $this->callApi('PATCH', 'configuration/seasonFirst');

		$this->assertEquals([403, 'user_not_allowed'], [$response['status'], $response['body'][0]['code'] ?? NULL], json_encode($response['body']));
		$this->assertEquals($before, $this->readSeasons($this->eStructure), 'rien n\'est écrit sur F1');

	}

	/** Pas d'id dans la route : la configuration d'une autre structure n'est pas adressable. */
	public function testIsNotAddressableById(): void {

		$response = $this->callApi('GET', 'configuration/{id}', get: ['id' => $this->getConfiguration()['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

}
?>
