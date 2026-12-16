<?php
namespace structure;

/**
 * `StructureLib::runByStructures()` appelle la closure dans la base de chaque structure, rend les
 * résultats par structure, puis rend la connexion de départ, y compris quand la closure lève.
 *
 * Rien n'est lu ni écrit en base : la connexion se fait sans migration, ce qui ne fait que rattacher
 * les packages à un nom de base (même raison que `DisconnectDatabase.t.php`). Les structures sont des
 * éléments construits à la main sur les identifiants du décor.
 *
 * Lancement : dev/test package=structure file=RunByStructures
 */
class RunByStructuresTest extends \Test {

	private array $packages = [];

	private \Collection $cStructure;

	public function init(): void {

		$this->packages = \Database::getPackages();

		$this->cStructure = new \Collection([
			FixtureLib::F1 => new Structure(['id' => FixtureLib::F1]),
			FixtureLib::F2 => new Structure(['id' => FixtureLib::F2]),
			FixtureLib::F3 => new Structure(['id' => FixtureLib::F3]),
		]);

	}

	public function tearDown(): void {

		StructureLib::disconnectDatabase($this->packages);

	}

	public function testClosureSeesEachStructureConnected(): void {

		$results = StructureLib::runByStructures($this->cStructure, fn(Structure $eStructure) => [
			'connected' => Structure::getConnected()->is($eStructure),
			'base' => \Database::getBase('hr'),
		]);

		$this->assertEquals([FixtureLib::F1, FixtureLib::F2, FixtureLib::F3], array_keys($results), 'un résultat par structure, dans l\'ordre de la collection');

		foreach($this->cStructure as $eStructure) {
			$this->assertTrue($results[$eStructure['id']]['connected'], 'la structure '.$eStructure['id'].' est connectée pendant son tour');
			$this->assertEquals(StructureSetting::getDatabaseName($eStructure), $results[$eStructure['id']]['base'], 'hr lit la base de la structure '.$eStructure['id']);
		}

	}

	public function testStartConnectionIsRestored(): void {

		$eStructureStart = new Structure(['id' => FixtureLib::F4]);

		StructureLib::connectDatabase($eStructureStart, migrate: FALSE);

		StructureLib::runByStructures($this->cStructure, fn() => NULL);

		$this->assertTrue(Structure::isConnected($eStructureStart), 'la structure de départ est de nouveau connectée');
		$this->assertEquals(StructureSetting::getDatabaseName($eStructureStart), \Database::getBase('hr'), 'hr relit la base de la structure de départ');

	}

	public function testStartStructureInsideTheCollection(): void {

		$eStructureStart = new Structure(['id' => FixtureLib::F2]);

		StructureLib::connectDatabase($eStructureStart, migrate: FALSE);

		$results = StructureLib::runByStructures($this->cStructure, fn(Structure $eStructure) => Structure::getConnected()->is($eStructure));

		$this->assertEquals([FixtureLib::F1 => TRUE, FixtureLib::F2 => TRUE, FixtureLib::F3 => TRUE], $results, 'la structure de départ se reconnecte à son tour, après une autre');
		$this->assertTrue(Structure::isConnected($eStructureStart), 'puis reste connectée');

	}

	public function testNothingConnectedBeforeStaysSo(): void {

		StructureLib::disconnectDatabase($this->packages);

		StructureLib::runByStructures($this->cStructure, fn() => NULL);

		$this->assertEquals($this->packages, \Database::getPackages(), 'les rattachements sont ceux de départ');

		try {
			Structure::getConnected();
			$this->assertFail('aucune structure connectée après le parcours');
		} catch(\Exception $e) {
			$this->assertException($e, 'No connected structure');
		}

	}

	public function testExceptionRestoresConnection(): void {

		$eStructureStart = new Structure(['id' => FixtureLib::F4]);

		StructureLib::connectDatabase($eStructureStart, migrate: FALSE);

		$visited = [];

		try {

			StructureLib::runByStructures($this->cStructure, function(Structure $eStructure) use(&$visited) {

				$visited[] = $eStructure['id'];

				if($eStructure['id'] === FixtureLib::F2) {
					throw new \Exception('arrêt au deuxième tour');
				}

			});

			$this->assertFail('l\'exception de la closure remonte');

		} catch(\Exception $e) {
			$this->assertException($e, 'arrêt au deuxième tour');
		}

		$this->assertEquals([FixtureLib::F1, FixtureLib::F2], $visited, 'le parcours s\'arrête au tour qui lève');
		$this->assertTrue(Structure::isConnected($eStructureStart), 'la structure de départ est rendue');
		$this->assertEquals(StructureSetting::getDatabaseName($eStructureStart), \Database::getBase('hr'), 'et sa base');

	}

	public function testEmptyCollection(): void {

		$this->assertEquals([], StructureLib::runByStructures(new \Collection(), fn() => TRUE), 'aucune structure, aucun résultat');

	}

}
?>
