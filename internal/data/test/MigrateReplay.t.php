<?php
namespace data;

/**
 * `data/migrate replay=<N>` ramène sous doN les bases de dev qui l'ont passé, et elles seules.
 *
 * Deux chantiers qui prennent le même numéro se départagent au push, et le second renumérote ses
 * `doNN`. Une base de dev qui a déjà joué l'ancien numéro saute alors en silence celui qui prend sa
 * place, `live()` ne comparant qu'un entier : mesuré le 2026-10-05 sur un poste, 18 bases arrêtées à
 * 1540 avaient joué un do154 qui n'était plus celui de l'amont (conseil des gardiens
 * du 2026-10-05, migrations numérotées sans collision, pièce 2).
 *
 * Le test porte sur le recul, qui est tout ce que le rejeu ajoute : le reste est `live()`, que
 * `MigrationIdempotent` éprouve. Les structures sont posées par le modèle, comme dans
 * `MigrateTransaction` et pour la même raison : `StructureLib::create()` émet un `CREATE DATABASE`,
 * un DDL qui validerait la transaction du test et laisserait les structures en base. `build()` ne
 * s'applique pas, la version n'étant saisie par aucun formulaire.
 *
 * Lancement : dev/test package=data file=MigrateReplay
 */
class MigrateReplayTest extends \account\AccountingTest {

	public function testRewindsOnlyTheDatabasesPastTheNumber(): void {

		$from = MigrateLib::VERSION;

		$eStructurePast = $this->createStructure($from * 10);
		$eStructureBehind = $this->createStructure(($from - 2) * 10);
		$eStructureRunning = $this->createStructure($from * 10 + 5);

		$this->assertEquals(1, MigrateLib::rewind($from, $eStructurePast), 'une base passée au-delà de doN recule');
		$this->assertEquals(($from - 1) * 10, $this->getVersion($eStructurePast), 'elle recule juste sous doN, qui se rejoue');

		$this->assertEquals(0, MigrateLib::rewind($from, $eStructureBehind), 'une base en retard ne bouge pas');
		$this->assertEquals(($from - 2) * 10, $this->getVersion($eStructureBehind));

		$this->assertEquals(0, MigrateLib::rewind($from, $eStructureRunning), 'une base qui joue un doNN garde sa version en +5');
		$this->assertEquals($from * 10 + 5, $this->getVersion($eStructureRunning));

	}

	public function testRefusesANumberOutOfRange(): void {

		foreach([0, MigrateLib::VERSION + 1] as $from) {

			$message = '';

			try {
				MigrateLib::rewind($from, $this->createStructure(MigrateLib::VERSION * 10));
			} catch(\Exception $e) {
				$message = $e->getMessage();
			}

			$this->assertTrue(str_starts_with($message, 'Replay starts between'), 'do'.$from.' est refusé');

		}

	}

	private function createStructure(int $version): \structure\Structure {

		$eStructure = new \structure\Structure([
			'name' => 'Structure du test de rejeu '.uniqid(),
			'legalEmail' => 'migrate-replay-ai@example.org',
			'version' => $version,
		]);

		\structure\Structure::model()->insert($eStructure);

		return $eStructure;

	}

	private function getVersion(\structure\Structure $eStructure): int {

		return (int)\structure\Structure::model()
			->select('version')
			->whereId($eStructure)
			->get()['version'];

	}

}
?>
