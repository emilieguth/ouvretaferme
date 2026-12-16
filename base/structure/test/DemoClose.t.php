<?php
namespace structure;

/**
 * `DemoLib::close()` sur une base de démonstration démontée : le rechargement de la nuit doit repartir d'une
 * base sans table `structure`, celle que laisse un rechargement arrêté entre le DROP et la recréation.
 *
 * Le test ne lit ni n'écrit les bases de démonstration du poste : il monte la sienne, y rattache le package
 * `structure` le temps d'une méthode, puis la supprime et rend au processus ses rattachements de packages.
 * La base déclarée par `\Database::addBase()` y reste inscrite, le cadriciel n'ayant pas de retrait : elle ne
 * désigne plus rien une fois supprimée. Son nom porte le numéro du processus, deux lancements simultanés sur
 * le même poste se supprimant sinon la base l'un à l'autre.
 *
 * Lancement : dev/test package=structure file=DemoClose
 */
class DemoCloseTest extends \Test {

	const BASE_PREFIX = 'dev_demo_close_';

	private string $base = '';
	private array $packages = [];
	private string $baseCommon = '';

	public function setUp(): void {

		$mStructure = Structure::model();
		$pdo = $mStructure->pdo();

		$this->base = self::BASE_PREFIX.getmypid();
		$this->packages = \Database::getPackages();
		$this->baseCommon = $mStructure->getDatabase();

		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));
		$pdo->exec('CREATE DATABASE '.$pdo->api->field($this->base));

		\Database::addBase($this->base, \Database::getServerByBase($this->baseCommon));
		\Database::setPackage('structure', $this->base);
		\ModuleModel::resetDatabases();

	}

	public function tearDown(): void {

		\Database::setPackages($this->packages);
		\ModuleModel::resetDatabases();

		$pdo = Structure::model()->pdo();
		$pdo->exec('DROP DATABASE IF EXISTS '.$pdo->api->field($this->base));

	}

	public function testClosesNothingWithoutTheTable(): void {

		$mStructure = Structure::model();

		if($this->assertDecorPresent($mStructure->pdo()->manager->hasTable($this->base, $mStructure->getTable()) === FALSE, 'une base de démonstration sans table '.$mStructure->getTable()) === FALSE) {
			return;
		}

		try {
			DemoLib::close();
			$this->assertPass();
		} catch(\Exception $e) {
			$this->assertFail('close() lève sur une base démontée, et le rechargement ne repart plus seul : '.$e->getMessage());
		}

		$this->assertFalse($mStructure->pdo()->manager->hasTable($this->base, $mStructure->getTable()), 'close() ne recrée pas la table, qui revient à createTables()');

	}

	public function testClosesTheDemoStructureWithTheTable(): void {

		$mStructure = Structure::model();
		$pdo = $mStructure->pdo();

		$source = $pdo->api->field($this->baseCommon).'.'.$pdo->api->field($mStructure->getTable());
		$target = $pdo->api->field($this->base).'.'.$pdo->api->field($mStructure->getTable());

		// Sans build() ni StructureLib::create() : le décor veut une ligne à l'identifiant de la démonstration,
		// qu'aucun formulaire ne pose, à côté d'une autre structure, et close() n'en lit que `id` et `status`.
		$pdo->exec('CREATE TABLE '.$target.' LIKE '.$source);
		$copied = $pdo->exec('INSERT INTO '.$target.' SELECT * FROM '.$source.' WHERE id IN ('.FixtureLib::F1.', '.FixtureLib::F2.')');

		if($this->assertDecorPresent($copied === 2, 'les structures F1 et F2 du décor dans la base commune') === FALSE) {
			return;
		}

		$pdo->exec('UPDATE '.$target.' SET id = '.Structure::DEMO.', status = '.$pdo->quote(Structure::ACTIVE).' WHERE id = '.FixtureLib::F1);
		$pdo->exec('UPDATE '.$target.' SET status = '.$pdo->quote(Structure::ACTIVE).' WHERE id = '.FixtureLib::F2);

		DemoLib::close();

		$this->assertEquals(
			[Structure::DEMO => Structure::CLOSED, FixtureLib::F2 => Structure::ACTIVE],
			$this->getStatuses(),
			'la structure de démonstration est fermée quand la table existe, et elle seule'
		);

		$this->assertFalse(DemoLib::isRebuilt($this->base), 'l\'archive de la copie publique tient pour finie une recopie que close() vient d\'ouvrir, avant même le DROP');

		DemoLib::open();

		$this->assertEquals(
			[Structure::DEMO => Structure::ACTIVE, FixtureLib::F2 => Structure::ACTIVE],
			$this->getStatuses(),
			'open() la rouvre'
		);

		$this->assertTrue(DemoLib::isRebuilt($this->base), 'l\'archive de la copie publique ne tient pas pour finie une recopie que open() a terminée');

	}

	/**
	 * Les statuts des lignes de la base du test, lus par son nom : la lecture ne passe par aucun rattachement de
	 * package, et ne peut donc pas rendre une structure d'une autre base.
	 */
	private function getStatuses(): array {

		$mStructure = Structure::model();
		$pdo = $mStructure->pdo();

		$statuses = [];

		foreach($pdo->select('SELECT id, status FROM '.$pdo->api->field($this->base).'.'.$pdo->api->field($mStructure->getTable()).' ORDER BY id') as $row) {
			$statuses[(int)$row['id']] = $row['status'];
		}

		return $statuses;

	}

}
?>
