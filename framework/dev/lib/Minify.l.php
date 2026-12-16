<?php
namespace dev;

/**
 * To minify JS and CSS
 */
class MinifyLib {

	/**
	 * Le nombre de fichiers qu'une version peut écrire dans son répertoire. Le site en émet une par
	 * combinaison de feuilles d'une page ; le plafond borne le disque que l'adresse, librement composée,
	 * pourrait remplir, le répertoire d'une version étant effacé à la suivante (clean()).
	 */
	const MAX_FILES = 1000;

	/**
	 * Les octets qu'une version peut écrire dans son répertoire. Une liste se compose librement, et une
	 * seule peut porter tous les scripts du site : le nombre de fichiers ne borne pas le disque.
	 */
	const MAX_BYTES = 256 * 1024 * 1024;

	/**
	 * Extracts files list according to an asset element array
	 *
	 * @param array $assets
	 * @return array
	 */
	public static function extractFiles(array $assets): array {

		$paths = array_unique(array_keys($assets));
		$files = [];

		foreach($paths as $path) {

			if(substr_count($path, '/') < 3) {
				continue;
			}

			$split = array_filter(explode('/', $path));

			array_shift($split); // asset
			array_shift($split); // app

			$package = array_shift($split);
			$formattedFile = $package.':'.join('/', $split);

			$files[] = substr($formattedFile, 0, strrpos($formattedFile, '.'));

		}

		return array_values(array_unique($files));

	}

	public static function isFull(string $directory, int $maxFiles = self::MAX_FILES, int $maxBytes = self::MAX_BYTES): bool {

		if(is_dir($directory) === FALSE) {
			return FALSE;
		}

		$files = array_diff(scandir($directory), ['.', '..']);

		if(count($files) >= $maxFiles) {
			return TRUE;
		}

		$bytes = 0;

		foreach($files as $file) {
			$bytes += filesize($directory.'/'.$file);
		}

		return ($bytes >= $maxBytes);

	}

	/**
	 * Le chemin d'un fichier de la liste, ou NULL pour toute autre forme : la liste vient de l'adresse.
	 * Deux formes y arrivent : `<package>:<chemin sous static/>` d'une page servie entière
	 * (extractFiles()), et `<app>/<package>:<chemin sous static/>` d'une navigation ajax, que le
	 * navigateur compose lui-même (`Ajax.Asset`, `util/static/js/ajax.js`).
	 */
	public static function getFilePath(string $file, string $type): ?string {

		if(
			str_contains($file, '..') or
			preg_match('/^(?:([a-zA-Z]+)\/)?([a-zA-Z]+):([a-zA-Z0-9\/\.\-\_]+)$/', $file, $matches) !== 1
		) {
			return NULL;
		}

		[, $appAsked, $package, $mediaFile] = $matches;

		$app = \Package::getApp($package);

		if(
			$app === NULL or
			($appAsked !== '' and $appAsked !== $app)
		) {
			return NULL;
		}

		return LIME_DIRECTORY.'/'.$app.'/'.$package.'/static/'.$mediaFile.'.'.$type;

	}

	/**
	 * Constructs the file name according to the list of medias required
	 *
	 * @param $files array treated by extractFiles first
	 *
	 * @return string
	 */
	public static function buildFilename(array $files, string $type): string {

		return md5(implode('|', $files)).'.'.$type;

	}

	public static function clean(): void {

		$directories = glob(DevSetting::MINIFY_DIRECTORY.'/main/*');

		foreach($directories as $directory) {

			$version = basename($directory);

			if(\Asset::getVersion() !== $version) {
				exec('rm -rf '.$directory);
			}

		}

	}
}

?>
