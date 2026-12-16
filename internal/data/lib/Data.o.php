<?php
namespace data;

/**
 * Ce que `MigrationPlayLib` demande des scripts de `data/upgrade`. Elle ne nomme ni `UpgradeLib` ni sa
 * route : elle se copie à l'octet dans une installation qui porte le paquet `data` sans ses scripts, et
 * celle-ci ne répond pas à ces événements.
 */
class DataObserverLib {

	public static function getScriptRoute(): string {
		return 'data/upgrade';
	}

	/**
	 * @param ?string[] $directories ceux de `UpgradeLib::getDirectories()` quand il vaut NULL
	 * @return ?string[]
	 */
	public static function getScriptElsewhere(string $name, ?string $server, ?array $directories): ?array {

		$file = self::getFile($name, $directories);

		return ($file === NULL) ? NULL : UpgradeLib::getElsewhere($file, $server);

	}

	/**
	 * Lue dans le source, sans charger le script, comme la lisent `MigrationUpgradeSentinel` et Mycelium : la
	 * sentinelle exige une valeur littérale, donc ce que `UpgradeLib::play()` lit par `getIrreversible()`.
	 * Une déclaration qui ne se lit pas ne rend rien, et `data/upgrade` demande l'accord s'il le faut.
	 *
	 * @param ?string[] $directories ceux de `UpgradeLib::getDirectories()` quand il vaut NULL
	 */
	public static function getScriptIrreversible(string $name, ?array $directories): ?string {

		$file = self::getFile($name, $directories);

		if($file === NULL) {
			return NULL;
		}

		try {
			return UpgradeDeclarationLib::read(file_get_contents($file))['IRREVERSIBLE'];
		} catch(\Exception) {
			return NULL;
		}

	}

	/**
	 * Ne lance que le `check()` du script, qui ne fait que lire : `UpgradeLib` l'exige de chaque script,
	 * `dry=1` l'appelant pour dire ce qui reste à jouer sans rien écrire.
	 *
	 * @param ?string[] $directories ceux de `UpgradeLib::getDirectories()` quand il vaut NULL
	 */
	public static function checkScript(string $name, ?array $directories): ?bool {

		$scripts = UpgradeLib::getScripts($directories ?? UpgradeLib::getDirectories());

		return array_key_exists($name, $scripts) ? $scripts[$name]->check() : NULL;

	}

	/**
	 * Le nom a passé `MigrationPlayLib::NAME` avant l'événement : il ne porte aucun chemin.
	 *
	 * @param ?string[] $directories ceux de `UpgradeLib::getDirectories()` quand il vaut NULL
	 */
	private static function getFile(string $name, ?array $directories): ?string {

		foreach($directories ?? UpgradeLib::getDirectories() as $directory) {

			$file = $directory.'/'.$name.'.php';

			if(is_file($file)) {
				return $file;
			}

		}

		return NULL;

	}

}
?>
