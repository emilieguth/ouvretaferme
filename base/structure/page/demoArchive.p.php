<?php
/**
 * Les contrôles de l'archive SQL de la copie publique (`DemoArchiveLib`), joués par
 * `.claude/open-source/export.py archive` dans l'installation jetable qui la prépare.
 *
 *   php framework/lime.php -e dev structure/demoArchive
 *   php framework/lime.php -e dev structure/demoArchive:tables
 *
 * `index` imprime un écart par ligne, puis `ARCHIVE PROPRE` et sort en 0, ou `ARCHIVE REFUSEE : <n> écart(s)` et
 * sort en 1. `tables` imprime une ligne `<base> <table>` par table que l'archive emporte.
 *
 * Les contrôles ne lisent que des bases nommées comme celles de la dev, `dev_*`, celles de l'installation jetable :
 * ailleurs, les noms désigneraient les bases d'une vraie installation.
 */
new Page(function() {

	// Avant toute requête : getBases() refuse un nom hors de DemoArchiveLib::BASE.
	\structure\DemoArchiveLib::getBases();

})
	->cli('index', function($data) {

		$gaps = \structure\DemoArchiveLib::check();

		foreach($gaps as $gap) {
			echo $gap."\n";
		}

		if($gaps === []) {
			echo 'ARCHIVE PROPRE'."\n";
			return;
		}

		echo 'ARCHIVE REFUSEE : '.count($gaps).' écart(s)'."\n";

		$action = new VoidAction();
		$action->setExitCode(1);
		throw $action;

	})
	->cli('tables', function($data) {

		foreach(\structure\DemoArchiveLib::getTables() as $base => $tables) {
			foreach($tables as $table) {
				echo $base.' '.$table."\n";
			}
		}

	});
?>
