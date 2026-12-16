<?php
namespace data;

/**
 * La migration bornée de la dev (`data/migrate amont=<dossier>`) : jusqu'aux seuls doNN poussés, jamais au-delà.
 *
 * La dev sert l'arbre de travail, où une session garde souvent un doNN qu'elle n'a pas encore poussé. Migrer toutes
 * les bases jusqu'à la tête de l'arbre le jouerait partout. La borne vient de `MigrateLib::getUpstreamBound()`,
 * éprouvée ici sur des sources fabriquées, et traverse `all()`, `getForMigrate()`, `one()` et `live()`, éprouvés sur
 * des structures sans base.
 *
 * Les structures posées n'ont pas de base, comme dans `MigrateResume` : chaque doNN rend la main sur son
 * `hasDatabase()` sans exécuter de DDL. Le test tourne sans transaction, `live()` attendant qu'elle se termine pour
 * migrer, et les structures s'écrivent et s'effacent par le modèle, `StructureLib::create()` créant une base que ce
 * test ne veut pas. `build()` ne s'applique pas, la version n'étant saisie par aucun formulaire.
 *
 * Lancement : dev/test package=data file=MigrateBound
 */
class MigrateBoundTest extends \Test {

	public function testLiveStopsAtTheBound(): void {

		$eStructure = $this->createStructure((MigrateLib::VERSION - 3) * 10);

		try {

			MigrateLib::live($eStructure, MigrateLib::VERSION - 1);

			$this->assertEquals((MigrateLib::VERSION - 1) * 10, $this->getVersion($eStructure), 'une base en retard de trois doNN joue les deux premiers et s\'arrête à la borne');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testLiveRestoresAnInterruptedDatabaseAboveTheBound(): void {

		// Une base en +5 d'un doNN au-delà de la borne : interrompu, il se reprend d'ordinaire en entier
		$eStructure = $this->createStructure((MigrateLib::VERSION - 1) * 10 + 5);

		try {

			MigrateLib::live($eStructure, MigrateLib::VERSION - 2);

			$this->assertEquals((MigrateLib::VERSION - 1) * 10, $this->getVersion($eStructure), 'une base interrompue au-delà de la borne revient à sa version de départ sans rejouer le doNN');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testLiveWithoutBoundReachesTheHead(): void {

		$eStructure = $this->createStructure((MigrateLib::VERSION - 2) * 10);

		try {

			MigrateLib::live($eStructure);

			$this->assertEquals(MigrateLib::VERSION * 10, $this->getVersion($eStructure), 'sans borne, la base va jusqu\'à la tête du code');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testOneStopsAtTheBound(): void {

		$eStructure = $this->createStructure((MigrateLib::VERSION - 3) * 10);

		try {

			// L'ouverture de la base migre d'ordinaire jusqu'à la tête : c'est elle que la borne doit retenir.
			\structure\StructureLib::keepConnection(fn() => MigrateLib::one($eStructure, MigrateLib::VERSION - 1, verbose: FALSE));

			$this->assertEquals((MigrateLib::VERSION - 1) * 10, $this->getVersion($eStructure), 'une base ouverte par one() borné s\'arrête à la borne');

		} finally {
			$this->deleteStructure($eStructure);
		}

	}

	public function testGetForMigrate(): void {

		$eStructureBehind = $this->createStructure((MigrateLib::VERSION - 2) * 10);
		$eStructureAtBound = $this->createStructure((MigrateLib::VERSION - 1) * 10);

		try {

			// La collection n'est pas indexée par identifiant : la présence se lit dans ses ids
			$boundedIds = \structure\StructureLib::getForMigrate(MigrateLib::VERSION - 1)->getIds();

			$this->assertTrue(in_array($eStructureBehind['id'], $boundedIds, TRUE), 'une base sous la borne est à migrer');
			$this->assertFalse(in_array($eStructureAtBound['id'], $boundedIds, TRUE), 'une base à la borne ne l\'est pas');

			$ids = \structure\StructureLib::getForMigrate()->getIds();

			$this->assertTrue(in_array($eStructureBehind['id'], $ids, TRUE), 'sans borne, la base en retard est à migrer');
			$this->assertTrue(in_array($eStructureAtBound['id'], $ids, TRUE), 'sans borne, la base sous la tête aussi');

		} finally {
			$this->deleteStructure($eStructureBehind);
			$this->deleteStructure($eStructureAtBound);
		}

	}

	public function testBoundFollowsTheLowerVersion(): void {

		$upstream = $this->source(403, [401 => 'return 1;', 402 => 'return 2;', 403 => 'return 3;']);

		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $upstream, [], 4000), 'un arbre égal à l\'amont migre jusqu\'à la tête');

		$treeAhead = $this->source(404, [401 => 'return 1;', 402 => 'return 2;', 403 => 'return 3;', 404 => 'return 4;']);
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $treeAhead, [], 4000), 'un doNN que l\'arbre porte seul ne se joue pas');

		$treeBehind = $this->source(402, [401 => 'return 1;', 402 => 'return 2;']);
		$this->assertEquals(['until' => 402, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $treeBehind, [], 4000), 'un arbre en retard s\'arrête à sa tête, il n\'a pas les méthodes suivantes');

	}

	public function testBoundComparesTheCodeOfEachMigrationToPlay(): void {

		$upstream = $this->source(403, [401 => 'return 1;', 402 => 'return 2;', 403 => 'return 3;']);

		$treeRewritten = $this->source(403, [401 => 'return 1;', 402 => 'return 20;', 403 => 'return 3;']);
		$this->assertEquals(['until' => NULL, 'reason' => 'corps-different do402'], MigrateLib::getUpstreamBound($upstream, $treeRewritten, [], 4000), 'un doNN réécrit dans l\'arbre fait sauter la nuit');
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $treeRewritten, [], 4020), 'un doNN réécrit que toutes les bases ont déjà joué ne compte pas');

		$treeCommented = $this->source(403, [401 => 'return 1;', 402 => "// une raison\n\t\t\treturn    2;", 403 => 'return 3;']);
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $treeCommented, [], 4000), 'un commentaire ou des blancs ne changent pas le code joué');

		$upstreamMissing = $this->source(403, [401 => 'return 1;', 403 => 'return 3;']);
		$this->assertEquals(['until' => NULL, 'reason' => 'corps-different do402'], MigrateLib::getUpstreamBound($upstreamMissing, $upstream, [], 4000), 'un doNN absent de l\'amont fait sauter la nuit');

	}

	public function testBoundRefusesAModuleThatDiffers(): void {

		$upstream = $this->source(403, [401 => 'return 1;', 402 => 'new \ModuleAdministration(\'note\Note\')->rebuild();', 403 => 'return 3;']);

		$this->assertEquals(['until' => NULL, 'reason' => 'module-different note\Note'], MigrateLib::getUpstreamBound($upstream, $upstream, ['note\Note'], 4000), 'un module reconstruit par un doNN à jouer et changé dans l\'arbre fait sauter la nuit');
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $upstream, ['note\Note'], 4020), 'le même module reconstruit par un doNN déjà joué ne compte pas');
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $upstream, ['hr\Presence'], 4000), 'un autre module changé ne compte pas');

		$upstreamVariable = $this->source(403, [401 => 'return 1;', 402 => '$module = \'note\Note\'; new \ModuleAdministration($module)->rebuild();', 403 => 'return 3;']);
		$this->assertEquals(['until' => NULL, 'reason' => 'module-illisible do402'], MigrateLib::getUpstreamBound($upstreamVariable, $upstreamVariable, [], 4000), 'un module nommé par une variable fait sauter la nuit');

	}

	public function testBoundReadsTheModulesCopiedFromCommon(): void {

		$copy = 'self::copyFromCommon($eStructure, $base, $structureBase, [\'note\Note\' => \'note\', \'note\Notebook\' => \'noteNotebook\',], [\'noteNotebook\' => \'notebook IN (1)\']);';
		$upstream = $this->source(403, [401 => 'return 1;', 402 => $copy, 403 => 'return 3;']);

		$this->assertEquals(['until' => NULL, 'reason' => 'module-different note\Notebook'], MigrateLib::getUpstreamBound($upstream, $upstream, ['note\Notebook'], 4000), 'un module que copyFromCommon() construit et que l\'arbre a changé fait sauter la nuit');
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $upstream, ['hr\Teammate'], 4000), 'un module qu\'elle ne construit pas ne compte pas');
		$this->assertEquals(['until' => 403, 'reason' => NULL], MigrateLib::getUpstreamBound($upstream, $upstream, ['noteNotebook'], 4000), 'les clés de son cinquième argument sont des tables, pas des modules');

		$copyVariable = 'self::copyFromCommon($eStructure, $base, $structureBase, [$module => \'noteNotebook\']);';
		$upstreamVariable = $this->source(403, [401 => 'return 1;', 402 => $copyVariable, 403 => 'return 3;']);
		$this->assertEquals(['until' => NULL, 'reason' => 'module-illisible do402'], MigrateLib::getUpstreamBound($upstreamVariable, $upstreamVariable, [], 4000), 'une clé nommée par une variable fait sauter la nuit');

		$copyTables = 'self::copyFromCommon($eStructure, $base, $structureBase, $tables);';
		$upstreamTables = $this->source(403, [401 => 'return 1;', 402 => $copyTables, 403 => 'return 3;']);
		$this->assertEquals(['until' => NULL, 'reason' => 'module-illisible do402'], MigrateLib::getUpstreamBound($upstreamTables, $upstreamTables, [], 4000), 'un tableau qui n\'est pas écrit sur place fait sauter la nuit');

	}

	public function testBoundRefusesAnUnreadableUpstream(): void {

		$tree = $this->source(403, [401 => 'return 1;', 402 => 'return 2;', 403 => 'return 3;']);

		$this->assertEquals(['until' => NULL, 'reason' => 'amont-illisible'], MigrateLib::getUpstreamBound('', $tree, [], 4000), 'un amont vide, celui d\'un git show qui a échoué, fait sauter la nuit');
		$this->assertEquals(['until' => NULL, 'reason' => 'amont-illisible'], MigrateLib::getUpstreamBound("<?php\n// const VERSION = 403;\n", $tree, [], 4000), 'une VERSION citée en commentaire ne vaut pas une constante');

	}

	public function testModulesFromPaths(): void {

		$this->assertEquals(
			['hr\Teammate', 'note\Note'],
			MigrateLib::getModulesFromPaths(['base/hr/module/Teammate.m.php', 'internal/data/lib/Migrate.l.php', '', 'base/note/module/Note.m.php']),
			'un .m.php donne son module, tout autre chemin est ignoré'
		);

	}

	private function source(int $version, array $bodies): string {

		$source = "<?php\nnamespace data;\n\nClass MigrateLib {\n\n\tconst VERSION = ".$version.";\n\n";

		foreach($bodies as $number => $body) {
			$source .= "\tpublic static function do".$number."(\\structure\\Structure \$eStructure, string \$base, string \$structureBase) {\n\t\t".$body."\n\t}\n\n";
		}

		return $source."}\n";

	}

	private function createStructure(int $version): \structure\Structure {

		$eStructure = new \structure\Structure([
			'name' => 'Structure du test de migration bornée '.uniqid(),
			'legalEmail' => 'migrate-bound-ai@example.org',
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

}
?>
