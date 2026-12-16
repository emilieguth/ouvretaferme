<?php
namespace structure;

/**
 * Les contrôles de l'archive SQL de la copie publique (`DemoArchiveLib`) refusent chacun ce qu'ils gardent, et
 * laissent passer une base propre. L'archive part chez qui la demande et reste dans l'historique du dépôt public :
 * un contrôle qui laisserait passer un jeton ou un mot de passe ne se rattrape pas.
 *
 * Le test ne lit ni n'écrit la base de démonstration du poste ni le décor : il monte sa propre base, y crée les
 * tables qu'il lui faut, puis la supprime. Les tables y sont écrites en SQL, sans les Lib ni `build()` : elles
 * reproduisent la forme d'une base que la copie de la démonstration a remplie, pas un geste du produit.
 *
 * Lancement : dev/test package=structure file=DemoArchive
 */
class DemoArchiveTest extends \Test {

	const BASE_PREFIX = 'dev_demo_archive_';

	private string $base = '';

	public function setUp(): void {

		$this->base = self::BASE_PREFIX.getmypid();

		$this->exec('DROP DATABASE IF EXISTS '.$this->field($this->base));
		$this->exec('CREATE DATABASE '.$this->field($this->base));

	}

	public function tearDown(): void {

		$this->exec('DROP DATABASE IF EXISTS '.$this->field($this->base));

	}

	public function testSecretNamedColumnWithValueIsRefused(): void {

		$this->exec('CREATE TABLE '.$this->table('apiClient').' (id INT PRIMARY KEY, secret VARCHAR(64) NULL, refreshToken TEXT NULL)');
		$this->exec('INSERT INTO '.$this->table('apiClient').' VALUES (1, NULL, \'\')');

		$this->assertEquals([], DemoArchiveLib::checkSecretNames($this->base), 'une colonne de secret vide passe');

		$this->exec('UPDATE '.$this->table('apiClient').' SET refreshToken = \'jeton\'');

		$gaps = DemoArchiveLib::checkSecretNames($this->base);

		$this->assertEquals(1, count($gaps), 'un jeton rempli est refusé');
		$this->assertTrue(str_contains($gaps[0], 'apiClient.refreshToken'), 'l\'écart nomme la colonne');
		$this->assertFalse(str_contains($gaps[0], 'jeton'), 'l\'écart ne porte jamais la valeur');

	}

	public function testSecretNameIsReadWithoutCase(): void {

		$this->exec('CREATE TABLE '.$this->table('stripe').' (id INT PRIMARY KEY, apiSecretKey VARCHAR(64) NULL, sceneTOKEN VARCHAR(64) NULL)');
		$this->exec('INSERT INTO '.$this->table('stripe').' VALUES (1, \'a\', \'b\')');

		$this->assertEquals(2, count(DemoArchiveLib::checkSecretNames($this->base)), 'le nom d\'une colonne se lit sans casse');

	}

	public function testKeptSecretNameIsNotRefused(): void {

		$this->exec('CREATE TABLE '.$this->table('referencePlantVarietyName').' (id INT PRIMARY KEY, searchKey VARCHAR(64) NULL, sortKey VARCHAR(64) NULL)');
		$this->exec('INSERT INTO '.$this->table('referencePlantVarietyName').' VALUES (1, \'tomate\', \'tomate\')');

		$this->assertEquals([], DemoArchiveLib::checkSecretNames($this->base), 'une colonne déclarée dans SECRET_NAMES_KEPT passe');

	}

	public function testBinaryWithValueIsRefused(): void {

		$this->exec('CREATE TABLE '.$this->table('media').' (id INT PRIMARY KEY, content BLOB NULL)');
		$this->exec('CREATE TABLE '.$this->table('mapRelief').' (id INT PRIMARY KEY, altitudes MEDIUMBLOB NULL)');
		$this->exec('INSERT INTO '.$this->table('mapRelief').' VALUES (1, \'abc\')');
		$this->exec('INSERT INTO '.$this->table('media').' VALUES (1, NULL)');

		$this->assertEquals([], DemoArchiveLib::checkBinaries($this->base), 'un binaire vide et les altitudes du relief passent');

		$this->exec('UPDATE '.$this->table('media').' SET content = \'abc\'');

		$this->assertEquals(1, count(DemoArchiveLib::checkBinaries($this->base)), 'un binaire rempli est refusé');

	}

	public function testJournalWithRowsIsRefused(): void {

		foreach(['session', 'userLog', 'devError', 'apiAccessToken', 'queueTask', 'apiAuthCode', 'apiLog', 'apiWebhookDelivery', 'apiClientRequestScope', 'paymentLink', 'plant'] as $table) {
			$this->exec('CREATE TABLE '.$this->table($table).' (id INT PRIMARY KEY)');
		}

		$this->exec('INSERT INTO '.$this->table('plant').' VALUES (1)');

		$this->assertEquals([], DemoArchiveLib::checkEmptyTables($this->base), 'des journaux vides et une table de données remplie passent');

		foreach(['session', 'userLog', 'devError', 'apiAccessToken', 'queueTask', 'apiAuthCode', 'apiLog', 'apiWebhookDelivery', 'apiClientRequestScope', 'paymentLink'] as $table) {
			$this->exec('INSERT INTO '.$this->table($table).' VALUES (1)');
		}

		$this->assertEquals(10, count(DemoArchiveLib::checkEmptyTables($this->base)), 'chaque journal rempli est refusé');

	}

	public function testIpOtherThanLocalIsRefused(): void {

		$mTos = \user\Tos::model();

		$this->exec('CREATE TABLE '.$this->table($mTos->getTable()).' (id INT PRIMARY KEY, ip INT NULL)');
		$this->exec('INSERT INTO '.$this->table($mTos->getTable()).' VALUES (1, NULL), (2, '.ip2long('127.0.0.1').')');

		$this->assertEquals([], DemoArchiveLib::checkIps($this->base, [$mTos->getTable() => $mTos]), 'une adresse vide ou locale passe');

		$this->exec('INSERT INTO '.$this->table($mTos->getTable()).' VALUES (3, '.ip2long('10.0.0.1').')');

		$this->assertEquals(1, count(DemoArchiveLib::checkIps($this->base, [$mTos->getTable() => $mTos])), 'une adresse autre que locale est refusée');

	}

	public function testPasswordOtherThanTheDemoIsRefused(): void {

		$this->createUsers();

		$this->insertAuth(1, password_hash(DemoLib::PASSWORD, PASSWORD_DEFAULT), NULL);

		$this->assertEquals([], DemoArchiveLib::checkPasswords($this->base), 'le mot de passe de la démonstration passe');

		$this->insertAuth(2, password_hash('un autre', PASSWORD_DEFAULT), NULL);

		$this->assertEquals(1, count(DemoArchiveLib::checkPasswords($this->base)), 'un autre mot de passe est refusé');

	}

	public function testLoginLinkHashIsRefused(): void {

		$this->createUsers();

		$this->insertAuth(1, password_hash(DemoLib::PASSWORD, PASSWORD_DEFAULT), 'empreinte');

		$this->assertEquals(1, count(DemoArchiveLib::checkPasswords($this->base)), 'une empreinte de lien de connexion est refusée');

	}

	public function testDecorAccountWithAuthIsRefused(): void {

		$this->createUsers();

		$email = array_key_first(FixtureLib::USERS);

		$this->exec('UPDATE '.$this->table(\user\User::model()->getTable()).' SET email = '.$this->quote($email).' WHERE id = 1');
		$this->insertAuth(1, password_hash(DemoLib::PASSWORD, PASSWORD_DEFAULT), NULL);

		$this->assertEquals(1, count(DemoArchiveLib::checkPasswords($this->base)), 'un compte du décor qui a un moyen de connexion est refusé');

	}

	public function testFabricatedValuesAreRecognized(): void {

		$this->assertTrue(DemoArchiveLib::isFabricated('structure', 'siret', DemoLib::SIRET), 'le SIRET de la démonstration est fabriqué');
		$this->assertTrue(DemoArchiveLib::isFabricated('financialYear', 'siret', FixtureLib::DECOR[FixtureLib::F1]['legal']['siret']), 'le SIRET d\'une structure du décor est fabriqué');
		$this->assertFalse(DemoArchiveLib::isFabricated('structure', 'siret', $this->getSiret()), 'un autre SIRET ne l\'est pas');

		$pdf = \financialYear\Pdf::model()->getTable();

		$this->assertTrue(DemoArchiveLib::isFabricated($pdf, 'name', 'immobilisations-2024-01-01-2024-12-31'), 'le nom daté d\'un document d\'exercice est fabriqué');
		$this->assertFalse(DemoArchiveLib::isFabricated($pdf, 'name', 'Appeler le 06 12 34 56 78'), 'un autre nom ne l\'est pas');

	}

	public function testLeakSkipsOnlyFabricatedValues(): void {

		$this->exec('CREATE TABLE '.$this->table('structure').' (id INT PRIMARY KEY, siret VARCHAR(14) NULL)');
		$this->exec('INSERT INTO '.$this->table('structure').' VALUES (1, '.$this->quote(DemoLib::SIRET).')');

		$this->assertEquals([], DemoLeakLib::getLeaks($this->base, DemoArchiveLib::isFabricated(...)), 'un SIRET fabriqué ne fuit pas');

		$this->exec('INSERT INTO '.$this->table('structure').' VALUES (2, '.$this->quote($this->getSiret()).')');

		$this->assertEquals(['structure.siret (siret)' => 1], DemoLeakLib::getLeaks($this->base, DemoArchiveLib::isFabricated(...)), 'un autre SIRET fuit, compté sans sa valeur');

	}

	public function testBaseOutsideTheDevIsRefused(): void {

		foreach(['ouvretaferme', 'demo_ouvretaferme', 'structure_7', 'dev_x`.`user', 'dev_X', 'dev_'] as $base) {

			try {
				DemoArchiveLib::checkEmptyTables($base);
				$this->assertFail('la base '.$base.' passe la borne des contrôles');
			} catch(\Exception $e) {
				$this->assertTrue(str_contains($e->getMessage(), 'bases dev_*'), 'la base '.$base.' est refusée avant toute requête');
			}

		}

		DemoArchiveLib::assertBase($this->base);
		$this->assertTrue(TRUE, 'la base du test passe la borne');

	}

	public function testExtraSchemaIsNamed(): void {

		$mUser = \user\User::model();

		$real = [
			$mUser->getTable() => array_fill_keys(array_merge($mUser->getProperties(), ['ghost']), 'int'),
			'tableOrpheline' => ['id' => 'int'],
		];

		$this->assertEquals(['tableOrpheline', $mUser->getTable().'.ghost'], \data\SchemaLib::compareExtra([$mUser], $real), 'une table et une colonne qu\'aucun module ne déclare sont nommées');
		$this->assertEquals([], \data\SchemaLib::compareExtra([$mUser], [$mUser->getTable() => array_fill_keys($mUser->getProperties(), 'int')]), 'une base au niveau du code n\'a rien en trop');

	}

	/**
	 * Quatorze chiffres dont la clé de Luhn est juste, et qu'aucune constante du décor ne porte.
	 */
	private function getSiret(): string {

		$base = '7320000000001';

		for($digit = 0; $digit <= 9; $digit++) {

			$siret = $base.$digit;

			if(\structure\DemoLeakLib::getMatches($siret) === ['siret']) {
				return $siret;
			}

		}

		throw new \Exception('aucune clé de Luhn ne complète '.$base);

	}

	private function createUsers(): void {

		foreach([\user\User::model(), \user\UserAuth::model()] as $m) {
			$this->exec('CREATE TABLE '.$this->table($m->getTable()).' LIKE '.$this->field($m->getDatabase()).'.'.$this->field($m->getTable()));
		}

		$this->exec('INSERT IGNORE INTO '.$this->table(\user\User::model()->getTable()).' (id, email) VALUES (1, \'1@example.org\'), (2, \'2@example.org\')');

	}

	/**
	 * Par INSERT IGNORE, qui donne aux colonnes non nommées leur valeur implicite : le contrôle ne lit que le compte,
	 * le mot de passe et l'empreinte.
	 */
	private function insertAuth(int $user, string $password, ?string $hash): void {

		$this->exec('INSERT IGNORE INTO '.$this->table(\user\UserAuth::model()->getTable()).' (user, password, passwordHash) VALUES ('.$user.', '.$this->quote($password).', '.($hash === NULL ? 'NULL' : $this->quote($hash)).')');

	}

	private function exec(string $query): void {
		\user\User::model()->pdo()->exec($query);
	}

	private function field(string $name): string {
		return \user\User::model()->pdo()->api->field($name);
	}

	private function quote(string $value): string {
		return \user\User::model()->pdo()->quote($value);
	}

	private function table(string $table): string {
		return $this->field($this->base).'.'.$this->field($table);
	}

}
?>
