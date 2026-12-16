<?php
namespace data;

/**
 * `MigrateLib::live()` reprend un doNN dont le processus est mort sans rendre sa version.
 *
 * Pendant un doNN, la version de la structure vaut celle de départ plus 5, et `live()` rendait la main sur
 * toute version en +5. Une exception et une erreur fatale la rendent (catch, fonction d'arrêt), un
 * processus tué ne rend rien : vu en production le 2026-11-11, une structure était restée en 3045
 * sur un `do305` interrompu, ne migrait plus à aucune connexion, et a fait refuser la migration qui
 * attendait tout le parc au-delà de 3050.
 *
 * Ce qui sépare un doNN en cours d'un doNN abandonné est un verrou MySQL, tenu par la connexion du
 * processus qui migre. Le test joue les deux côtés : une version en +5 sans verrou se reprend, la même
 * sous le verrou d'une autre connexion ne bouge pas.
 *
 * Le test tourne sans transaction, `live()` attendant qu'elle se termine pour migrer. Les structures
 * posées n'ont pas de base, comme dans `MigrateTransaction` : le doNN repris rend la main sur son
 * `hasDatabase()` sans exécuter de DDL. Elles s'écrivent et s'effacent par le modèle,
 * `StructureLib::create()` créant une base que ce test ne veut pas, et `build()` ne s'applique pas, la
 * version n'étant saisie par aucun formulaire.
 *
 * Lancement : dev/test package=data file=MigrateResume
 */
class MigrateResumeTest extends \Test {

	public function testAnAbandonedMigrationIsResumed(): void {

		$eStructure = $this->createStructure(MigrateLib::VERSION * 10 - 5);

		try {

			MigrateLib::live($eStructure);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'une version en +5 que personne ne joue repart de sa version de départ et arrive à la tête');
			$this->assertEquals(1, $this->isLockFree($eStructure), 'le verrou est rendu après la migration');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testARunningMigrationIsLeftAlone(): void {

		$eStructure = $this->createStructure(MigrateLib::VERSION * 10 - 5);

		// Une seconde connexion tient le verrou, comme le processus qui joue le doNN.
		$database = new \Database('structure');
		$name = $database->quote(MigrateLib::getLockName($eStructure));

		try {

			$this->assertEquals(1, (int)$database->selectUnique('SELECT GET_LOCK('.$name.', 0)'), 'décor : le verrou de la migration est pris par une autre connexion');

			MigrateLib::live($eStructure);

			$this->assertEquals(MigrateLib::VERSION * 10 - 5, $this->getVersion($eStructure), 'une version en +5 dont le doNN tourne ailleurs ne bouge pas');

			$database->selectUnique('SELECT RELEASE_LOCK('.$name.')');

			MigrateLib::live($eStructure);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'le verrou rendu, la même structure se reprend');

		} finally {
			$database->selectUnique('SELECT RELEASE_LOCK('.$name.')');
			$this->deleteStructure($eStructure);
		}

	}

	/**
	 * L'ouverture d'une base attend la migration jouée ailleurs, et lève au bout de l'attente plutôt que de
	 * toucher la base ; `data/migrate` (`one()`) passe son chemin sans attendre ni lever.
	 */
	public function testAnOpeningWaitsForARunningMigration(): void {

		$eStructure = $this->createStructure(MigrateLib::VERSION * 10 - 5);

		$database = new \Database('structure');
		$name = $database->quote(MigrateLib::getLockName($eStructure));

		try {

			$this->assertEquals(1, (int)$database->selectUnique('SELECT GET_LOCK('.$name.', 0)'), 'décor : le verrou de la migration est pris par une autre connexion');

			$started = microtime(TRUE);

			try {
				MigrateLib::live($eStructure, wait: 1);
				$this->assertFail('une ouverture qui attend une migration en cours lève au bout de l\'attente');
			} catch(MigrateWaitException) {
				$this->assertTrue(microtime(TRUE) - $started >= 0.9, 'l\'ouverture a attendu le verrou avant de lever');
			}

			$this->assertEquals(MigrateLib::VERSION * 10 - 5, $this->getVersion($eStructure), 'l\'attente expirée ne touche pas la version');

			$started = microtime(TRUE);

			MigrateLib::one($eStructure, verbose: FALSE);

			$this->assertTrue(microtime(TRUE) - $started < 0.5, 'data/migrate n\'attend pas le verrou');
			$this->assertEquals(MigrateLib::VERSION * 10 - 5, $this->getVersion($eStructure), 'data/migrate laisse la structure à qui la migre');

			$database->selectUnique('SELECT RELEASE_LOCK('.$name.')');

			MigrateLib::live($eStructure, wait: 1);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'le verrou rendu, l\'ouverture qui attend reprend la migration');

		} finally {
			$database->selectUnique('SELECT RELEASE_LOCK('.$name.')');
			$this->deleteStructure($eStructure);
		}

	}

	/**
	 * L'ouverture qui a attendu porte la version lue avant l'attente, que la migration attendue a dépassée :
	 * elle ne la réécrit pas.
	 */
	public function testAnOpeningAfterTheWaitKeepsTheVersionReachedElsewhere(): void {

		$eStructure = $this->createStructure(MigrateLib::VERSION * 10);

		try {

			$eStructure['version'] = MigrateLib::VERSION * 10 - 5;

			MigrateLib::live($eStructure, wait: 1);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'une version lue en +5 avant l\'attente ne fait pas redescendre la version atteinte ailleurs');

			$eStructure['version'] = (MigrateLib::VERSION - 1) * 10;

			MigrateLib::live($eStructure, wait: 1);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'une version lue en retard avant l\'attente ne rejoue rien');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testAStructureBehindStillMigrates(): void {

		$eStructure = $this->createStructure((MigrateLib::VERSION - 1) * 10);

		try {

			MigrateLib::live($eStructure);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'une structure en retard d\'un doNN le joue comme avant le verrou');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	private function createStructure(int $version): \structure\Structure {

		$eStructure = new \structure\Structure([
			'name' => 'Structure du test de reprise '.uniqid(),
			'legalEmail' => 'migrate-resume-ai@example.org',
			'version' => $version,
		]);

		\structure\Structure::model()->insert($eStructure);

		return $eStructure;

	}

	// Sans transaction, rien ne défait la ligne posée : elle n'a ni base ni membre, `StructureLib::delete()` n'aurait rien d'autre à retirer.
	private function deleteStructure(\structure\Structure $eStructure): void {
		\structure\Structure::model()->delete($eStructure);
	}

	private function getVersion(\structure\Structure $eStructure): int {

		return (int)\structure\Structure::model()
			->select('version')
			->whereId($eStructure)
			->get()['version'];

	}

	private function isLockFree(\structure\Structure $eStructure): int {

		$pdo = \structure\Structure::model()->pdo();

		return (int)$pdo->selectUnique('SELECT IS_FREE_LOCK('.$pdo->quote(MigrateLib::getLockName($eStructure)).')');

	}

}
?>
