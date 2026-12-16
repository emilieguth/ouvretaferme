<?php
namespace user;

/**
 * Le journal des pages de l'admin : ce qu'une requête y laisse, et ce que l'écran y retrouve.
 *
 * Les lignes du test portent un administrateur qui n'existe pas, pour ne compter que les siennes, et
 * leurs adresses une structure qui n'existe pas, le journal ne lisant que son identifiant,
 * et tout se joue en transaction annulée par `tearDown()`, la dev étant partagée par plusieurs
 * sessions.
 *
 * Lancement : dev/test package=user file=AdminLog
 */
class AdminLogTest extends \Test {

	const ADMIN_ID = 999999901;
	const TARGET_ID = 999999902;
	const STRUCTURE_ID = 999999903;

	public function setUp(): void {
		AdminLog::model()->beginTransaction();
	}

	public function tearDown(): void {
		AdminLog::model()->rollBack();
	}

	public function testPrepareEntryRoute(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/admin/log', 'index', 'GET', ['page' => '2'], []);

		$this->assertEquals('/user/admin/log', $eAdminLog['request']);
		$this->assertEquals(AdminLog::GET, $eAdminLog['method']);
		$this->assertEquals(['page' => '2'], $eAdminLog['parameters']);
		$this->assertEquals(self::ADMIN_ID, $eAdminLog['user']['id']);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'dev/admin/index', 'doStatus', 'POST', [], ['id' => '146819']);

		$this->assertEquals('/dev/admin/:doStatus', $eAdminLog['request']);
		$this->assertEquals(AdminLog::POST, $eAdminLog['method']);
		$this->assertEquals(['id' => '146819'], $eAdminLog['parameters']);

	}

	public function testPrepareEntryHidesSecrets(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'doUpdate', 'POST', ['token' => 'abc'], [
			'password' => 'secret',
			'email' => 'a@b.fr',
			'nested' => ['apiKey' => 'k', 'name' => 'n'],
			'long' => str_repeat('x', 500),
		]);

		$parameters = $eAdminLog['parameters'];

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $parameters['token']);
		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $parameters['password']);
		$this->assertEquals('a@b.fr', $parameters['email']);
		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $parameters['nested']['apiKey']);
		$this->assertEquals('n', $parameters['nested']['name']);
		$this->assertEquals(AdminLogLib::VALUE_LENGTH, mb_strlen($parameters['long']));

	}

	public function testSearch(): void {

		$this->createEntries();

		[$cAdminLog, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID]), 0);

		$this->assertEquals(3, $nAdminLog);
		$this->assertEquals(3, $cAdminLog->count());

		[$cAdminLog, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'type' => AdminLogLib::TYPE_READ]), 0);

		$this->assertEquals(1, $nAdminLog);
		$this->assertEquals('/user/admin/', $cAdminLog->first()['request']);

		[$cAdminLog, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'type' => AdminLogLib::TYPE_WRITE]), 0);

		$this->assertEquals(1, $nAdminLog);
		$this->assertEquals('/user/admin/ban:do', $cAdminLog->first()['request']);

		[$cAdminLog, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'type' => AdminLogLib::TYPE_LOGIN_EXTERNAL]), 0);

		$this->assertEquals(1, $nAdminLog);
		$this->assertEquals(AdminLogLib::REQUEST_LOGIN_EXTERNAL, $cAdminLog->first()['request']);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'request' => 'ban']), 0);

		$this->assertEquals(1, $nAdminLog);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'from' => date('Y-m-d'), 'to' => date('Y-m-d')]), 0);

		$this->assertEquals(3, $nAdminLog);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'from' => date('Y-m-d', strtotime('+1 day'))]), 0);

		$this->assertEquals(0, $nAdminLog);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'to' => date('Y-m-d', strtotime('-1 day'))]), 0);

		$this->assertEquals(0, $nAdminLog);

	}

	public function testTargets(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'structure/admin/index', 'index', 'GET', ['id' => '6436'], []);
		$this->assertEquals([AdminLogLib::TARGET_STRUCTURE, 6436], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'dev/admin/index', 'doStatus', 'POST', [], ['id' => '146819']);
		$this->assertEquals([AdminLogLib::TARGET_ERROR, 146819], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/admin/ban', 'form', 'GET', ['userToBan' => '12'], []);
		$this->assertEquals([AdminLogLib::TARGET_USER, 12], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'payment/admin/index', 'index', 'GET', [], []);
		$this->assertEquals([], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'index', 'GET', ['id' => 'abc'], []);
		$this->assertEquals([], AdminLogLib::getTarget($eAdminLog));

		$eUserExisting = User::model()
			->select(['id'])
			->sort(['id' => SORT_ASC])
			->get();

		$this->createEntries($eUserExisting['id']);

		[$cAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'type' => AdminLogLib::TYPE_READ]), 0);

		$eAdminLog = $cAdminLog->first();

		$this->assertEquals($eUserExisting['id'], $eAdminLog['eUserTarget']['id']);
		$this->assertEquals(NULL, $eAdminLog['structureTarget']);
		$this->assertEquals(NULL, $eAdminLog['errorTarget']);

	}

	public function testClean(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		$eAdminLogOld = AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'index', 'GET', [], []);
		$eAdminLogOld['createdAt'] = date('Y-m-d H:i:s', strtotime('-'.(UserSetting::KEEP_LOGS + 1).' days'));
		AdminLogLib::create($eAdminLogOld);

		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'index', 'GET', [], []));

		AdminLogLib::clean();

		$this->assertEquals(1, AdminLog::model()->whereUser(self::ADMIN_ID)->count());

	}

	public function testRecordOnce(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		AdminLogLib::record($eUser);
		AdminLogLib::record($eUser);

		$this->assertEquals(1, AdminLog::model()->whereUser(self::ADMIN_ID)->count());

	}

	public function testExternalEntry(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);
		$eUserExternal = new User(['id' => self::TARGET_ID]);

		$eAdminLog = AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, '/ferme/'.self::STRUCTURE_ID.'/ventes', 'GET', ['id' => (string)self::STRUCTURE_ID], []);

		$this->assertEquals('/ferme/'.self::STRUCTURE_ID.'/ventes', $eAdminLog['request']);
		$this->assertEquals(AdminLog::GET, $eAdminLog['method']);
		$this->assertEquals(self::ADMIN_ID, $eAdminLog['user']['id']);
		$this->assertEquals(self::TARGET_ID, $eAdminLog['userExternal']['id']);
		$this->assertEquals([AdminLogLib::TARGET_STRUCTURE, self::STRUCTURE_ID], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, '/selling/sale:doCreate', 'POST', [], ['structure' => (string)self::STRUCTURE_ID, 'password' => 'secret']);

		$this->assertEquals(AdminLog::POST, $eAdminLog['method']);
		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $eAdminLog['parameters']['password']);
		$this->assertEquals([AdminLogLib::TARGET_STRUCTURE, self::STRUCTURE_ID], AdminLogLib::getTarget($eAdminLog));

		$eAdminLog = AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, '/vente/12', 'GET', ['id' => '12'], []);

		$this->assertEquals([], AdminLogLib::getTarget($eAdminLog));

	}

	public function testAcceptExternal(): void {

		$this->assertTrue(AdminLogLib::acceptExternal('GET', '/ferme/17/outils', 'index'));
		$this->assertTrue(AdminLogLib::acceptExternal('GET', '/ferme/17/outils', 'query'));
		$this->assertTrue(AdminLogLib::acceptExternal('POST', '/selling/customer', 'doCreate'));
		$this->assertTrue(AdminLogLib::acceptExternal('POST', '/selling/customer', 'doUpdateProperties'));
		$this->assertTrue(AdminLogLib::acceptExternal('POST', '/series/series', 'addPlant'));

		$this->assertFalse(AdminLogLib::acceptExternal('POST', '/selling/customer', 'query'));
		$this->assertFalse(AdminLogLib::acceptExternal('POST', '/selling/customer', 'queryLabel'));
		$this->assertFalse(AdminLogLib::acceptExternal('POST', '/selling/customer', 'getFields'));
		$this->assertFalse(AdminLogLib::acceptExternal('POST', '/journal/operation', 'selectAccount'));

		$this->assertFalse(AdminLogLib::acceptExternal('GET', '/minify/77bab959/3f7bbcb5656d7459b1f8b65d0c0b9d52.css', 'index'), 'une feuille de style ne s\'enregistre pas');
		$this->assertFalse(AdminLogLib::acceptExternal('GET', '/minify/77bab959/b7bf54a7ff323a529593448bcec5c63f.js', 'index'), 'un script ne s\'enregistre pas');
		$this->assertTrue(AdminLogLib::acceptExternal('GET', '/ferme/17/minify', 'index'), 'seul le début de la route compte');

	}

	public function testLoginExternalCarriesAccount(): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/log', 'doLoginExternal', 'POST', [], ['user' => (string)self::TARGET_ID]);
		$this->assertEquals(self::TARGET_ID, $eAdminLog['userExternal']['id']);

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/log', 'doLoginExternal', 'POST', [], ['user' => 'abc']);
		$this->assertTrue($eAdminLog['userExternal']->empty());

		$eAdminLog = AdminLogLib::prepareEntry($eUser, 'user/admin/ban', 'do', 'POST', [], ['user' => (string)self::TARGET_ID]);
		$this->assertTrue($eAdminLog['userExternal']->empty());

	}

	public function testSearchExternal(): void {

		$eUserExternal = User::model()
			->select(['id', 'firstName', 'lastName', 'email'])
			->whereFirstName('!=', NULL)
			->whereEmail('!=', NULL)
			->sort(['id' => SORT_ASC])
			->get();

		$eUser = new User(['id' => self::ADMIN_ID]);

		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'index', 'GET', [], []));
		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/log', 'doLoginExternal', 'POST', [], ['user' => (string)$eUserExternal['id']]));
		AdminLogLib::create(AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, '/ferme/'.self::STRUCTURE_ID.'/ventes', 'GET', [], []));
		AdminLogLib::create(AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, '/selling/sale:doCreate', 'POST', [], ['structure' => (string)self::STRUCTURE_ID]));
		AdminLogLib::create(AdminLogLib::prepareExternalEntry($eUser, $eUserExternal, AdminLogLib::REQUEST_LOGOUT_EXTERNAL, 'POST', [], []));

		foreach([$eUserExternal['lastName'], $eUserExternal['email'], $eUserExternal['firstName'].' '.$eUserExternal['lastName']] as $external) {

			[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'external' => $external]), 0);
			$this->assertEquals(4, $nAdminLog, 'Compte emprunté cherché par « '.$external.' »');

		}

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'external' => 'aucun-compte-ne-porte-ce-nom']), 0);
		$this->assertEquals(0, $nAdminLog);

		[$cAdminLog, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'external' => $eUserExternal['email'], 'type' => AdminLogLib::TYPE_READ]), 0);
		$this->assertEquals(1, $nAdminLog);
		$this->assertEquals('/ferme/'.self::STRUCTURE_ID.'/ventes', $cAdminLog->first()['request']);
		$this->assertEquals($eUserExternal['lastName'], $cAdminLog->first()['userExternal']['lastName']);
		$this->assertEquals(self::STRUCTURE_ID, $cAdminLog->first()['structureTarget']);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'external' => $eUserExternal['email'], 'type' => AdminLogLib::TYPE_WRITE]), 0);
		$this->assertEquals(2, $nAdminLog);

		[, $nAdminLog] = AdminLogLib::getAll(new \Search(['user' => self::ADMIN_ID, 'type' => AdminLogLib::TYPE_READ]), 0);
		$this->assertEquals(2, $nAdminLog);

	}

	private function createEntries(int $targetId = self::TARGET_ID): void {

		$eUser = new User(['id' => self::ADMIN_ID]);

		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/admin/index', 'index', 'GET', ['id' => (string)$targetId], []));
		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/admin/ban', 'do', 'POST', [], ['userToBan' => (string)$targetId, 'reason' => 'test']));
		AdminLogLib::create(AdminLogLib::prepareEntry($eUser, 'user/log', 'doLoginExternal', 'POST', [], ['user' => (string)$targetId]));

	}

}
?>
