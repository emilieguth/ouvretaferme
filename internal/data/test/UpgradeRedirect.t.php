<?php
namespace data;

/**
 * Le `check()` d'un script de migration/ qui redirige un module, puis lève sa redirection, rend celles que
 * l'appelant avait posées : `UpgradeLib::getStates()` les joue tous dans le processus de Mycelium ou d'un test,
 * et un `redirectModules([])` y renverrait vers la vraie base un module redirigé avant lui
 * (`migration/HistoryAbsent`). `DemoLib::isRebuilt()`, appelé par l'archive de la copie publique, de même.
 *
 * La redirection posée vise la base du module lui-même : elle ne change rien à ce que les scripts lisent.
 *
 * Lancement : dev/test package=data file=UpgradeRedirect
 */
class UpgradeRedirectTest extends \Test {

	public function tearDown(): void {
		\ModuleModel::redirectModules([]);
	}

	public function testChecksKeepTheRedirection(): void {

		$redirected = [\migration\History::class => \migration\History::model()->getDatabase()];
		$scripts = UpgradeLib::getScripts(UpgradeLib::getDirectories());

		$lifted = SchemaLib::read(function() use($scripts, $redirected): array {

			$lifted = [];

			foreach($scripts as $name => $script) {

				\ModuleModel::redirectModules($redirected);

				// Un `check()` qui lève ne dit rien de la redirection : seul compte ce qu'il en laisse.
				try {
					$script->check();
				} catch(\Throwable) {
				}

				if(\ModuleModel::getRedirectedModules() !== $redirected) {
					$lifted[] = $name;
				}

			}

			return $lifted;

		});

		$this->assertEquals([], $lifted, 'ces scripts lèvent dans check() une redirection posée avant eux');

		// `isRebuilt()` ne redirige que sur une base qui a la table des structures : la base commune l'a toujours.
		$database = \structure\Structure::model()->getDatabase();
		$this->assertTrue(SchemaLib::hasTable($database, \structure\Structure::model()->getTable()), 'DemoLib::isRebuilt() ne redirigerait pas, faute de table des structures');

		\ModuleModel::redirectModules($redirected);
		\structure\DemoLib::isRebuilt($database);

		$this->assertEquals($redirected, \ModuleModel::getRedirectedModules(), 'DemoLib::isRebuilt() lève une redirection posée avant lui');

	}

	/**
	 * Lu dans le source, pour que `run()` et ce qu'il appelle soient gardés comme `check()`, sans dépendre de l'état
	 * de la base : chaque redirection se compose avec celle d'avant, lue juste au-dessus, et la remise la repose.
	 */
	public function testSourcesComposeTheRedirection(): void {

		$files = [LIME_DIRECTORY.'/base/structure/lib/Demo.l.php'];

		foreach(UpgradeLib::getDirectories() as $directory) {
			$files = array_merge($files, glob($directory.'/*.php'));
		}

		$refused = [];

		foreach($files as $file) {

			$lines = file($file, FILE_IGNORE_NEW_LINES);

			foreach($lines as $index => $line) {

				if(str_contains($line, '\ModuleModel::redirectModules(') === FALSE) {
					continue;
				}

				$composed = (
					preg_match('/\\\\ModuleModel::redirectModules\(\$redirected\);$/', $line) === 1 or
					(
						preg_match('/\\\\ModuleModel::redirectModules\(.+ \+ \$redirected\);$/', $line) === 1 and
						trim($lines[$index - 1]) === '$redirected = \ModuleModel::getRedirectedModules();'
					)
				);

				if($composed === FALSE) {
					$refused[] = substr($file, strlen(LIME_DIRECTORY) + 1).':'.($index + 1);
				}

			}

		}

		$this->assertEquals([], $refused, 'ces lignes posent ou lèvent une redirection sans reposer celle d\'avant (redirectModules(X + $redirected) après getRedirectedModules(), puis redirectModules($redirected))');

	}

}
?>
