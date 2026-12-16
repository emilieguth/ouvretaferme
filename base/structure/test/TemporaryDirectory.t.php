<?php
namespace structure;

/**
 * Le dossier jetable d'un test. `create()` se joue avant `parent::setUp()`, et `delete()` après `parent::tearDown()`.
 *
 * `tearDown()` tourne aussi quand `setUp()` a levé, et la même instance joue toutes les méthodes d'une classe : la
 * propriété peut être vide, ou nommer le dossier d'une méthode passée. Un `glob($directory.'/*')` sur un nom vide
 * désigne la racine du disque. `delete()` n'efface donc rien sur un nom vide, refuse un dossier qui n'est pas posé
 * dans le dossier temporaire, et vide la propriété.
 *
 * Abstraite, l'exécuteur la saute.
 */
abstract class TemporaryDirectoryTest {

	// Reçoit chaque chemin à la place de l'effacement, pour éprouver delete() sans rien effacer.
	public static ?\Closure $remove = NULL;

	public static function create(string $name): string {

		$directory = sys_get_temp_dir().'/'.$name.'-'.bin2hex(random_bytes(8));

		if(mkdir($directory, 0700) === FALSE) {
			throw new \Exception('Le dossier '.$directory.' ne se crée pas');
		}

		return $directory;

	}

	public static function delete(string &$directory): void {

		$asked = $directory;
		$directory = '';

		if($asked === '') {
			return;
		}

		$path = realpath($asked);

		if($path === FALSE) {
			return;
		}

		$temporary = realpath(sys_get_temp_dir());

		// Le chemin résolu : un lien et un « .. » mènent ailleurs que ce que leur nom dit.
		if($temporary === FALSE or $path !== $temporary.'/'.basename($asked)) {
			throw new \Exception($asked.' n\'est pas un dossier du dossier temporaire, rien n\'est effacé');
		}

		self::deleteContent($path);
		self::remove($path);

	}

	private static function deleteContent(string $directory): void {

		foreach(array_diff(scandir($directory), ['.', '..']) as $name) {

			$path = $directory.'/'.$name;

			// Un lien s'efface sans être suivi.
			if(is_dir($path) and is_link($path) === FALSE) {
				self::deleteContent($path);
			}

			self::remove($path);

		}

	}

	private static function remove(string $path): void {

		if(self::$remove !== NULL) {
			(self::$remove)($path);
		} else if(is_dir($path) and is_link($path) === FALSE) {
			rmdir($path);
		} else {
			unlink($path);
		}

	}

}
?>
