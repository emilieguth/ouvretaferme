<?php
/**
 * Compute migrations
 * php framework/lime.php -e prod data/migrate
 * php framework/lime.php -e dev data/migrate replay=<N> [structure=<id>]
 * php framework/lime.php -e dev data/migrate amont=<dossier>
 *
 * `amont=` migre toutes les bases de dev jusqu'aux seuls doNN poussés (`MigrateLib::getUpstreamBound()`), d'après
 * deux fichiers que l'hôte écrit dans `<dossier>`, le conteneur n'ayant pas git : `Migrate.l.php`, la source
 * d'origin/main, et `modules.txt`, les `.m.php` qui diffèrent d'origin/main. Une seule ligne sort, pour le journal de
 * la nuit : `MIGRATION jouee jusqu'a=<version> structures=<n>`, `n` comptant les structures
 * en deçà de la borne, qu'elles aient une base ou non, ou
 * `MIGRATION sautee raison=<code>`.
 */
new Page()
	->cli('index', function($data) {

		if(get_exists('replay')) {

			$eStructure = get_exists('structure') ? \structure\StructureLib::getById(GET('structure'))->validate() : new \structure\Structure();
			\data\MigrateLib::replay(GET('replay', 'int'), $eStructure);

		} else if(get_exists('amont')) {

			if(LIME_ENV !== ENV_DEV) {
				throw new \Exception('data/migrate amont= migrates dev databases only');
			}

			$directory = rtrim(GET('amont'), '/');

			if(is_file($directory.'/modules.txt') === FALSE) {
				echo 'MIGRATION sautee raison=modules-illisibles'."\n";
				return;
			}

			$upstream = is_file($directory.'/Migrate.l.php') ? file_get_contents($directory.'/Migrate.l.php') : '';
			$modules = \data\MigrateLib::getModulesFromPaths(file($directory.'/modules.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));

			$versions = \structure\StructureLib::getForMigrate()->getColumn('version');
			$from = ($versions === []) ? \data\MigrateLib::VERSION * 10 : min($versions);

			$bound = \data\MigrateLib::getUpstreamBound($upstream, file_get_contents(LIME_DIRECTORY.'/internal/data/lib/Migrate.l.php'), $modules, $from);

			if($bound['until'] === NULL) {
				echo 'MIGRATION sautee raison='.$bound['reason']."\n";
				return;
			}

			// Un changement de schéma attend les passes de tests en cours et en retient de nouvelles jusqu'à la fin du
			// processus, comme `data/upgrade`.
			\dev\TestLockLib::take(\dev\TestLockLib::SCHEMA, 'data/migrate amont');

			$structures = \data\MigrateLib::all($bound['until'], verbose: FALSE);

			echo 'MIGRATION jouee jusqu\'a='.($bound['until'] * 10).' structures='.$structures."\n";

		} else if(get_exists('structure')) {

			$eStructure = \structure\StructureLib::getById(GET('structure'))->validate();
			\data\MigrateLib::one($eStructure);

		} else {
			\data\MigrateLib::all();
		}


	});
?>
