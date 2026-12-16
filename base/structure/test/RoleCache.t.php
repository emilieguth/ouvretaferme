<?php
namespace structure;

/**
 * Le cache des rôles d'une structure (`RoleLib::deferred()`) ne garde ni un droit que l'écriture vient de retirer, ni un
 * droit qui n'a jamais été validé. Chaque cas impose l'ordre des gestes de deux acteurs, sans attente ni hasard.
 *
 * Le second acteur est joué dans le même processus, sur une connexion MySQL et un client Redis à lui (`asOther()`). Il ne
 * voit que des lignes validées, et `deferred()` ne remplit pas le cache dans une transaction : les rôles s'écrivent donc
 * hors de toute transaction de test, sous une structure qui n'existe pas, et s'effacent à la fin. L'écriture dans la
 * transaction d'un appelant se joue par l'API (`RoleApi`).
 *
 * Lancement : dev/test package=structure file=RoleCache
 */
class RoleCacheTest extends \Test {

	/** Un identifiant qu'aucune structure ne porte : personne d'autre ne lit ni n'écrit ses rôles. */
	const STRUCTURE_UNUSED = 999999998;

	private Structure $eStructure;
	private Role $eRole;

	// Le décor est à ce lancement, et non à un autre qui tournerait au même moment
	private \Database $database;

	public function setUp(): void {

		$this->eStructure = new Structure(['id' => self::STRUCTURE_UNUSED, 'type' => Structure::PRODUCER]);

		$this->database = new \Database('structure');

		if((int)$this->database->selectUnique('SELECT GET_LOCK("structure-role-cache", 60)') !== 1) {
			throw new \Exception('Un autre lancement de RoleCache tient encore le décor');
		}

		\RedisCache::setPrefix($this->getRedisPrefix());

		// Ce qu'un lancement interrompu aurait laissé
		$this->clean();

		$this->eRole = new Role(['structure' => $this->eStructure, 'name' => 'Vendeur', 'selling' => TRUE]);
		RoleLib::create($this->eRole);

	}

	public function tearDown(): void {

		$this->clean();

		\RedisCache::setPrefix('');

		$client = \Cache::redis()->getClient();
		$keys = $client->keys($this->getRedisPrefix().'*');

		if($keys !== []) {
			$client->del(...$keys);
		}

		$this->database->selectUnique('SELECT RELEASE_LOCK("structure-role-cache")');

	}

	private function getRedisPrefix(): string {
		return 'structure-role-cache-'.getmypid().':';
	}

	private function clean(): void {

		Role::model()
			->whereStructure($this->eStructure)
			->delete();

	}

	/** Un droit retiré entre la lecture de la base et l'écriture du cache : l'ancienne liste ne s'y pose pas. */
	public function testARightRemovedWhileTheCacheFills(): void {

		$cRole = $this->fillDuring(fn() => $this->updateSelling(FALSE));

		$this->assertTrue($cRole[$this->eRole['id']]['selling'], 'la lecture croisée rend ce que la base disait quand elle l\'a lue');
		$this->assertFalse($this->readSelling(), 'la lecture suivante rend le droit retiré');

	}

	/** Un droit retiré juste avant la surveillance : la base se lit après elle, donc avec l'écriture. */
	public function testARightRemovedBeforeTheWatch(): void {

		\Cache::redis()->delete('roles-v3-'.self::STRUCTURE_UNUSED);

		$played = 0;

		$this->withBeforeSet('roles-written-', function() use(&$played) {
			$played++;
			$this->asOther(fn() => $this->updateSelling(FALSE));
		}, fn() => RoleLib::deferred($this->eStructure));

		$this->assertEquals(1, $played, 'l\'autre acteur a agi avant la surveillance');
		$this->assertFalse($this->readSelling());

	}

	/** Deux écritures de suite : la première a laissé la clé absente, la seconde n'a rien à effacer. */
	public function testARightRemovedAfterAnotherWrite(): void {

		$this->readSelling();

		$this->eRole['name'] = 'Vendeuse';
		RoleLib::update($this->eRole, ['name']);

		$this->fillDuring(fn() => $this->updateSelling(FALSE));

		$this->assertFalse($this->readSelling());

	}

	public function testARoleCreatedOrDeletedWhileTheCacheFills(): void {

		$eRoleAdded = new Role(['structure' => $this->eStructure, 'name' => 'Comptable']);

		$this->fillDuring(fn() => RoleLib::create($eRoleAdded));
		$this->assertTrue(RoleLib::ask($eRoleAdded['id'], $this->eStructure)->notEmpty(), 'le rôle créé se lit');

		RoleLib::deleteCache($this->eStructure);

		$this->fillDuring(fn() => RoleLib::delete($eRoleAdded));
		$this->assertTrue(RoleLib::ask($eRoleAdded['id'], $this->eStructure)->empty(), 'le rôle supprimé ne se lit plus');

	}

	/** Le cache sert encore : une fois la liste lue, aucune page ne relit la base. */
	public function testTheCacheIsKept(): void {

		RoleLib::deleteCache($this->eStructure);

		$this->assertEquals(1, $this->countQueries(fn() => $this->readSelling()), 'clé absente, une requête');
		$this->assertEquals(0, $this->countQueries(fn() => $this->readSelling()), 'clé pleine, aucune');

		$this->updateSelling(FALSE);

		$this->assertEquals(1, $this->countQueries(fn() => $this->readSelling()), 'une écriture fait relire la base une fois');
		$this->assertEquals(0, $this->countQueries(fn() => $this->readSelling()), 'et une seule');

	}

	public function testWithoutCache(): void {

		\Cache::disable();

		try {

			$this->updateSelling(FALSE);
			$this->assertFalse($this->readSelling());

		} finally {
			\Cache::enable();
		}

	}

	/** Un Redis plein refuse d'écrire la clé témoin et efface encore : le droit retiré part quand même du cache. */
	public function testARightRemovedWhenRedisIsFull(): void {

		$this->readSelling();

		$refused = FALSE;

		try {
			$this->withBeforeSet('roles-written-', fn() => throw new \RedisException('OOM command not allowed'), fn() => $this->updateSelling(FALSE));
		} catch(\RedisException) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le refus de Redis remonte');
		$this->assertFalse($this->readSelling());

	}

	/** Une liste lue avant l'écriture et posée pendant l'effacement part avec lui : la clé témoin se touche d'abord. */
	public function testAFillDuringTheDeletion(): void {

		$cRole = RoleLib::deferred($this->eStructure);

		$this->assertTrue(\Cache::redis()->exists('roles-v3-'.self::STRUCTURE_UNUSED), 'témoin : la liste est sous cette clé');

		$this->withBeforeSet(
			'roles-written-',
			fn() => $this->asOther(fn() => \Cache::redis()->set('roles-v3-'.self::STRUCTURE_UNUSED, $cRole, 60)),
			fn() => $this->updateSelling(FALSE)
		);

		$this->assertFalse($this->readSelling());

	}

	/** La connexion à Redis coupée avant le remplissage : la liste lue se rend, et la lecture suivante remplit le cache. */
	public function testRedisLostWhileTheCacheFills(): void {

		\Cache::redis()->delete('roles-v3-'.self::STRUCTURE_UNUSED);

		$cRole = $this->withBeforeSet('roles-v3-', fn(int $id) => $this->asOther(fn() => \Cache::redis()->getClient()->rawCommand('CLIENT', 'KILL', 'ID', $id)), fn() => RoleLib::deferred($this->eStructure));

		$this->assertTrue($cRole[$this->eRole['id']]['selling']);
		$this->assertEquals(1, $this->countQueries(fn() => $this->readSelling()), 'rien ne s\'est écrit');
		$this->assertEquals(0, $this->countQueries(fn() => $this->readSelling()), 'puis le cache sert');

	}

	/** Une lecture de la base qui lève ne laisse pas la surveillance sur le client, que tout le processus partage. */
	public function testAFailedReadLeavesNoWatch(): void {

		\Cache::redis()->delete('roles-v3-'.self::STRUCTURE_UNUSED);

		$redirected = new \ReflectionProperty(\ModuleModel::class, 'basesRedirected');
		$redirectedInitial = $redirected->getValue();

		// Une base sans la table des rôles, que redirectModules() refuserait faute de la connaitre
		$redirected->setValue(NULL, ['structure\Role' => 'information_schema']);

		$failed = FALSE;

		try {
			RoleLib::deferred($this->eStructure);
		} catch(\Exception) {
			$failed = TRUE;
		} finally {
			$redirected->setValue(NULL, $redirectedInitial);
		}

		$this->assertTrue($failed, 'la lecture a levé');

		$this->updateSelling(FALSE);

		$this->assertEquals([TRUE], \Cache::redis()->getClient()->multi()->set('other', 1, ['ex' => 60])->exec(), 'une écriture étrangère passe');

	}

	private function updateSelling(bool $selling): void {

		$this->eRole['selling'] = $selling;

		RoleLib::update($this->eRole, ['selling']);

	}

	private function readSelling(): bool {
		return RoleLib::ask($this->eRole['id'], $this->eStructure)['selling'];
	}

	/**
	 * Lit les rôles sur une clé absente, et joue `$write` par l'autre acteur après la lecture de la base et avant que la
	 * liste parte en cache.
	 */
	private function fillDuring(\Closure $write): \Collection {

		\Cache::redis()->delete('roles-v3-'.self::STRUCTURE_UNUSED);

		$played = FALSE;

		$cRole = $this->withBeforeSet('roles-v3-', function() use($write, &$played) {

			if($played === FALSE) {
				$played = TRUE;
				$this->asOther($write);
			}

		}, fn() => RoleLib::deferred($this->eStructure));

		$this->assertTrue($played, 'l\'autre acteur a agi avant le remplissage');

		return $cRole;

	}

	/**
	 * Joue `$run` sous un client Redis qui appelle `$beforeSet`, avec le numéro de sa connexion, avant d'écrire ou de
	 * surveiller une clé qui commence par `$start`.
	 */
	private function withBeforeSet(string $start, \Closure $beforeSet, \Closure $run): mixed {

		$client = new class extends \Redis {

			public string $start;
			public int $connection;
			public \Closure $beforeSet;

			public function set(string $key, mixed $value, mixed $options = NULL): \Redis|string|bool {

				if(str_starts_with($key, $this->start)) {
					($this->beforeSet)($this->connection);
				}

				return parent::set($key, $value, $options);

			}

			public function watch(array|string $key, string ...$other): \Redis|bool {

				if(str_starts_with($key, $this->start)) {
					($this->beforeSet)($this->connection);
				}

				return parent::watch($key, ...$other);

			}

		};

		$client->start = $start;
		$client->beforeSet = $beforeSet;

		// Le client du processus est ouvert, quel que soit l'ordre des cas
		\Cache::redis()->getClient();

		$clients = new \ReflectionProperty(\RedisCache::class, 'clients');
		$clientsInitial = $clients->getValue();
		$address = array_key_first($clientsInitial);

		[$host, $port] = explode(':', $address);
		\Cache::redis()->connect($client, $host, $port, 2);
		$client->connection = $client->rawCommand('CLIENT', 'ID');

		$clients->setValue(NULL, [$address => $client]);

		try {
			return $run();
		} finally {
			\RedisCache::closeClients();
			$clients->setValue(NULL, $clientsInitial);
		}

	}

	/**
	 * Joue `$closure` comme le ferait un autre processus : sa connexion MySQL, sans la transaction de celui-ci ni ses
	 * rappels, et son client Redis.
	 */
	private function asOther(\Closure $closure): mixed {

		$properties = [
			new \ReflectionProperty(\ModuleModel::class, 'db'),
			new \ReflectionProperty(\ModuleModel::class, 'dbTransactionStack'),
			new \ReflectionProperty(\ModuleModel::class, 'dbTransactionBase'),
			new \ReflectionProperty(\ModuleModel::class, 'dbCommitCallbacks'),
			new \ReflectionProperty(\RedisCache::class, 'clients'),
		];

		$values = [];

		foreach($properties as $key => $property) {
			$values[$key] = $property->getValue();
			$property->setValue(NULL, []);
		}

		try {
			return $closure();
		} finally {

			\RedisCache::closeClients();

			foreach($properties as $key => $property) {
				$property->setValue(NULL, $values[$key]);
			}

		}

	}

}
