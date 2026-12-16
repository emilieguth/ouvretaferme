<?php
namespace structure;

/**
 * `DemoLib::anonymizeUsers()` ne garde de la copie que les comptes de la structure copiée, et lève plutôt
 * que de tous les garder quand elle n'en trouve aucun : l'ORM rend un NOT IN vide par (0), qui n'aurait
 * retiré aucun compte du parc.
 *
 * Le test ne lit ni n'écrit les bases du poste : il monte la sienne, y rattache le temps d'une méthode les
 * packages que la méthode lit (`structure`, `series`, `user`), y crée leurs tables vides, puis la supprime
 * et rend au processus ses rattachements, comme `DemoClose.t.php`. Les comptes gardés par les ventes
 * (`\selling\DemoLib::getUsersKept()`) n'y sont pas éprouvés : commercialisation/ sort des applications le temps d'un cas.
 *
 * Lancement : dev/test package=structure file=DemoAnonymizeUsers
 */
class DemoAnonymizeUsersTest extends \Test {

	const BASE_PREFIX = 'dev_demo_users_';

	const USER_MEMBER = 101;
	const USER_OTHER = 102;

	const PACKAGES = ['structure', 'series', 'user'];

	private string $base = '';
	private array $packages = [];
	private array $apps = [];
	private Structure $eStructureConnected;

	public function setUp(): void {

		// Avant toute connexion : un setUp() qui lève ensuite laisse à tearDown() de quoi tout rendre au processus.
		$this->base = self::BASE_PREFIX.getmypid();
		$this->packages = \Database::getPackages();
		$this->apps = \Lime::getApps();
		$this->eStructureConnected = Structure::hasConnected() ? Structure::getConnected() : new Structure();

		$pdo = Structure::model()->pdo();
		$baseCommon = Structure::model()->getDatabase();

		// `series` vit dans la base de chaque structure : sa table se copie de celle de F1.
		$basesModel = [
			$baseCommon => [Member::model(), \user\User::model(), \user\UserAuth::model()],
			StructureSetting::getDatabaseName(new Structure(['id' => FixtureLib::F1])) => [\series\Timesheet::model()],
		];

		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));
		$pdo->exec('CREATE DATABASE '.$pdo->api->field($this->base));

		foreach($basesModel as $baseModel => $models) {
			foreach($models as $m) {
				$pdo->exec('CREATE TABLE '.$pdo->api->field($this->base).'.'.$pdo->api->field($m->getTable()).' LIKE '.$pdo->api->field($baseModel).'.'.$pdo->api->field($m->getTable()));
			}
		}

		\Database::addBase($this->base, \Database::getServerByBase($baseCommon));

		foreach(self::PACKAGES as $package) {
			\Database::setPackage($package, $this->base);
		}

		// La démonstration passe pour connectée : `StructureLib::connectDatabase()`, que la méthode appelle
		// pour lire les temps de travail, rattacherait sinon `series` à la base de la démonstration du poste.
		Structure::setConnected(new Structure(['id' => Structure::DEMO]));

		\ModuleModel::resetDatabases();

		\Lime::setApps(array_values(array_diff($this->apps, ['commercialisation'])));

		// Sans build() ni UserLib::create() : deux comptes fabriqués dans la base du test, dont
		// anonymizeUsers() ne lit que l'identifiant, et qu'aucun formulaire ne pose à un identifiant choisi.
		foreach([self::USER_MEMBER, self::USER_OTHER] as $user) {
			$pdo->exec('INSERT INTO '.$this->getTable(\user\User::model()).' (id, lastName, email, createdAt, loggedAt, ping) VALUES ('.$user.', "Origine", "'.$user.'@example.org", "2026-01-01 00:00:00", "2026-01-01 00:00:00", "2026-01-01 00:00:00")');
		}

	}

	public function tearDown(): void {

		\Lime::setApps($this->apps);
		\Database::setPackages($this->packages);

		if($this->eStructureConnected->empty()) {
			Structure::resetConnected();
		} else {
			Structure::setConnected($this->eStructureConnected);
		}

		\ModuleModel::resetDatabases();

		$pdo = Structure::model()->pdo();
		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));

	}

	public function testRefusesWithoutStructureUser(): void {

		if($this->assertDecorPresent($this->isIsolated(), 'les packages '.implode(', ', self::PACKAGES).' rattachés à la base '.$this->base) === FALSE) {
			return;
		}

		try {
			DemoLib::anonymizeUsers();
			$this->assertFail('anonymizeUsers() ne lève pas sans membre ni auteur de temps de travail, et garde tous les comptes du parc dans la démonstration');
		} catch(\Exception) {
			$this->assertPass();
		}

		$this->assertEquals(
			[self::USER_MEMBER => 'Origine', self::USER_OTHER => 'Origine'],
			$this->getLastNames(),
			'anonymizeUsers() refusée ne touche à aucun compte'
		);

	}

	public function testKeepsOnlyStructureUsers(): void {

		if($this->assertDecorPresent($this->isIsolated(), 'les packages '.implode(', ', self::PACKAGES).' rattachés à la base '.$this->base) === FALSE) {
			return;
		}

		// Sans build() ni MemberLib::create() : anonymizeUsers() ne lit du membre que son compte
		Member::model()->pdo()->exec('INSERT INTO '.$this->getTable(Member::model()).' (structure, user, helpers, notifications, createdAt) VALUES ('.Structure::DEMO.', '.self::USER_MEMBER.', "[]", "[]", "2026-01-01 00:00:00")');

		DemoLib::anonymizeUsers();

		$this->assertEquals([self::USER_MEMBER], array_keys($this->getLastNames()), 'seul le compte du membre reste dans la démonstration');

	}

	/**
	 * Toutes les lectures et écritures de la méthode visent la base du test : sans quoi elle supprimerait
	 * les comptes de la base commune du poste.
	 */
	private function isIsolated(): bool {

		foreach([Member::model(), new \series\TimesheetModel(), new \user\UserModel(), \user\UserAuth::model()] as $m) {
			if($m->getDatabase() !== $this->base) {
				return FALSE;
			}
		}

		return TRUE;

	}

	private function getTable(\ModuleModel $m): string {
		$pdo = $m->pdo();
		return $pdo->api->field($this->base).'.'.$pdo->api->field($m->getTable());
	}

	/**
	 * Les noms des comptes de la base du test, lus par son nom : la lecture ne passe par aucun rattachement de
	 * package, et ne peut donc pas rendre un compte d'une autre base.
	 */
	private function getLastNames(): array {

		$lastNames = [];

		foreach(\user\User::model()->pdo()->select('SELECT id, lastName FROM '.$this->getTable(\user\User::model()).' ORDER BY id') as $row) {
			$lastNames[(int)$row['id']] = $row['lastName'];
		}

		return $lastNames;

	}

}
?>
