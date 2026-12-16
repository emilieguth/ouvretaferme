<?php
namespace structure;

/**
 * `DemoLib::activate()` porte tous les packages sur la base de la démonstration, et les modèles déjà lus la
 * suivent : `rebuild()` lit les comptes de la structure copiée sur la production avant la bascule, et `close()`,
 * `dropTables()` puis la suite doivent ensuite viser la démonstration, jamais la base qu'ils viennent de lire.
 *
 * Le test ne lit ni n'écrit aucune base : il compare les noms de base que les modèles rendent, puis rend au
 * processus ses rattachements.
 *
 * Lancement : dev/test package=structure file=DemoActivate
 */
class DemoActivateTest extends \Test {

	private array $packages = [];

	public function setUp(): void {

		$this->packages = \Database::getPackages();

		// Les temps de travail vivent dans la base d'une structure, que seule une structure connectée rattache : celle du
		// décor, sans migration ni lecture, et `tearDown()` rend les rattachements d'avant.
		StructureLib::connectDatabase(StructureLib::getById(FixtureLib::F1), migrate: FALSE);

	}

	public function tearDown(): void {

		\Database::setPackages($this->packages);
		\ModuleModel::resetDatabases();

	}

	public function testModulesReadBeforeFollowTheDemo(): void {

		$modules = [Structure::model(), Member::model(), \series\Timesheet::model(), \user\User::model()];

		$before = array_map(fn(\ModuleModel $m) => $m->getDatabase(), $modules);

		if($this->assertDecorPresent(in_array(DemoLib::DATABASE, $before, TRUE) === FALSE, 'des modèles rattachés à une autre base que la démonstration') === FALSE) {
			return;
		}

		DemoLib::activate();

		$this->assertEquals(
			array_fill(0, count($modules), DemoLib::DATABASE),
			array_map(fn(\ModuleModel $m) => $m->getDatabase(), $modules),
			'un modèle lu avant activate() garde la base de la production, et close() la fermerait à la place de la démonstration'
		);

	}

}
?>
