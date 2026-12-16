<?php
namespace structure;

/**
 * Le nom de la base d'une structure, sur chaque installation.
 *
 * `StructureSetting::getDatabaseName()` prend l'environnement en argument, LIME_ENV étant fixée par l'installation
 * qui lance le test : la dev ne jouerait sinon que son propre préfixe, et le nom de la production, de la démo ou du
 * bac à sable ne se lirait que sur leur serveur. Le `match` de la fonction ne lit pas LIME_ENV et échappe donc à
 * `EnvironmentMatchSentinel` : c'est `testEveryEnvironmentHasItsBase()` qui exige ici un nom pour chaque constante
 * d'environnement déclarée.
 *
 * Non joué ici : la création de la base (`StructureLib::createDatabase()`) et l'appel du rattachement par
 * main/Lime.s.php, qui ne se joue que sur l'installation du bac à sable.
 *
 * Lancement : dev/test package=structure file=DatabaseName
 */
class DatabaseNameTest extends \Test {

	// Un numéro quelconque : l'élément se construit en mémoire et ne se lit jamais en base.
	const ID = 4242;

	public function testNameByEnvironment(): void {

		$eStructure = new Structure(['id' => self::ID]);

		$this->assertEquals('dev_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, environment: ENV_DEV), 'en dev');
		$this->assertEquals('structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, environment: ENV_PROD), 'en production');
		$this->assertEquals('demo_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, environment: ENV_DEMO), 'sur la démo');
		$this->assertEquals('sandbox_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, environment: ENV_SANDBOX), 'sur le bac à sable');
		$this->assertEquals('structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, environment: ENV_YESTERDAY), 'sur hier, le nom de la production, dont il restaure la sauvegarde');

	}

	public function testDefaultIsTheInstallation(): void {

		$eStructure = new Structure(['id' => self::ID]);

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals('dev_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure), 'sans argument, le nom est celui de l\'installation');

	}

	/** Une structure du bac à sable a sa base à elle, et jamais la base commune ni celle d'une voisine. */
	public function testSandboxGivesEachStructureItsBase(): void {

		$first = StructureSetting::getDatabaseName(new Structure(['id' => 1]), environment: ENV_SANDBOX);
		$second = StructureSetting::getDatabaseName(new Structure(['id' => 2]), environment: ENV_SANDBOX);

		$this->assertEquals('sandbox_structure_1', $first);
		$this->assertEquals('sandbox_structure_2', $second);
		$this->assertEquals('sandbox_ouvretaferme', StructureSetting::SANDBOX_DATABASE, 'la base commune porte le même préfixe, celui qui borne le compte MySQL de l\'installation');
		$this->assertTrue($first !== StructureSetting::SANDBOX_DATABASE and $second !== StructureSetting::SANDBOX_DATABASE, 'aucune structure ne vit dans la base commune');

	}

	public function testBlankByEnvironment(): void {

		$eStructure = new Structure(['id' => self::ID]);

		$this->assertEquals('dev_blank_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: ENV_DEV), 'en dev');
		$this->assertEquals('blank_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: ENV_PROD), 'en production');
		$this->assertEquals('blank_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: ENV_DEMO), 'sur la démo, le nom d\'avant le bac à sable');
		$this->assertEquals('sandbox_blank_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: ENV_SANDBOX), 'sur le bac à sable, sous le préfixe de ses bases');
		$this->assertEquals('blank_structure_'.self::ID, StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: ENV_YESTERDAY), 'sur hier, comme en production');

	}

	/** `$isDemo` nomme la base de la démo depuis une autre installation, et une copie à blanc passe avant. */
	public function testDemoIsNamedFromAnyInstallation(): void {

		$eStructure = new Structure(['id' => Structure::DEMO]);

		foreach([ENV_DEV, ENV_PROD, ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY] as $environment) {
			$this->assertEquals('demo_structure_'.Structure::DEMO, StructureSetting::getDatabaseName($eStructure, isDemo: TRUE, environment: $environment), 'depuis '.$environment);
		}

		$this->assertEquals('blank_structure_'.Structure::DEMO, StructureSetting::getDatabaseName($eStructure, isDemo: TRUE, isBlank: TRUE, environment: ENV_PROD), 'la copie à blanc passe avant la démo');

	}

	/**
	 * La démo et le bac à sable portent sur leur base commune tous les packages rattachés, par la même fonction
	 * (`StructureLib::setCommonDatabase()`), et la migration d'une structure lit cette base sur le modèle
	 * (`MigrateLib::liveLocked()`) : aucun autre endroit ne la nomme par environnement.
	 */
	public function testCommonDatabaseIsSetOnce(): void {

		$packages = \Database::getPackages();
		$database = Structure::model()->getDatabase();

		$this->assertEquals('dev_ouvretaferme', $database, 'en dev, la base commune que lit la migration');

		// getDatabase() garde la base de chaque package lue la première fois : il faut l'oublier dans les deux sens.
		try {

			StructureLib::setCommonDatabase(StructureSetting::SANDBOX_DATABASE);
			\ModuleModel::resetDatabases();

			$this->assertEquals([StructureSetting::SANDBOX_DATABASE], array_values(array_unique(\Database::getPackages())), 'tous les packages sont portés sur la base commune du bac à sable');
			$this->assertEquals(array_keys($packages), array_keys(\Database::getPackages()), 'aucun package n\'est perdu ni ajouté');
			$this->assertEquals(StructureSetting::SANDBOX_DATABASE, Structure::model()->getDatabase(), 'la migration lit alors cette base');

			DemoLib::activate();

			$this->assertEquals([DemoLib::DATABASE], array_values(array_unique(\Database::getPackages())), 'la démo passe par la même fonction, avec sa base');

		} finally {
			\Database::setPackages($packages);
			\ModuleModel::resetDatabases();
		}

		$this->assertEquals($database, Structure::model()->getDatabase(), 'les rattachements du poste reviennent après le test');

	}

	/**
	 * Une installation déclarée sans nom de base lèverait une UnhandledMatchError à la première structure connectée,
	 * sur son serveur seulement. Hier seul porte les noms d'une autre installation, ceux de la production, dont il
	 * restaure la sauvegarde sur son propre serveur (décidé le 2026-11-26).
	 */
	public function testEveryEnvironmentHasItsBase(): void {

		$environments = array_filter(get_defined_constants(TRUE)['user'], fn(string $name) => str_starts_with($name, 'ENV_'), ARRAY_FILTER_USE_KEY);

		$this->assertTrue(count($environments) >= 4, 'les constantes ENV_ ne se lisent plus parmi les constantes définies, la lecture est à reprendre dans ce test');

		$eStructure = new Structure(['id' => self::ID]);
		$names = [];
		$missing = [];

		foreach($environments as $constant => $environment) {

			try {
				$names[$environment] = StructureSetting::getDatabaseName($eStructure, environment: $environment);
				StructureSetting::getDatabaseName($eStructure, isBlank: TRUE, environment: $environment);
			} catch(\UnhandledMatchError) {
				$missing[] = $constant;
			}

		}

		$this->assertEquals([], $missing, 'installation sans nom de base dans StructureSetting::getDatabaseName(), ajouter son bras aux deux match : '.implode(', ', $missing));
		$this->assertEquals($names[ENV_PROD], $names[ENV_YESTERDAY] ?? NULL, 'hier porte le nom de la production');

		unset($names[ENV_YESTERDAY]);

		$this->assertEquals(count($names), count(array_unique($names)), 'deux installations ne partagent pas le nom d\'une base de structure, hier mis à part : '.implode(', ', $names));

	}

}
?>
