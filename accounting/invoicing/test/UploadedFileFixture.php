<?php
namespace invoicing;

/**
 * `EventLib::storeAttachment()` n'admet qu'un fichier arrivé par un envoi, ce qu'un test ne fait pas. Appelée sans `\`,
 * la fonction de PHP se cherche d'abord dans le paquet : celle-ci admet en plus les fichiers qu'un cas déclare le temps
 * d'une méthode (`UploadedFileFixture::admit()`).
 *
 * Hors d'un `.t.php`, où l'autoloader interdit une fonction libre : un cas charge ce fichier par `require_once`.
 */
function is_uploaded_file(string $filename): bool {
	return (\is_uploaded_file($filename) or UploadedFileFixture::isAdmitted($filename));
}

abstract class UploadedFileFixture {

	private static array $files = [];

	public static function admit(string $filename): void {
		self::$files[$filename] = $filename;
	}

	public static function forget(): void {
		self::$files = [];
	}

	public static function isAdmitted(string $filename): bool {
		return array_key_exists($filename, self::$files);
	}

}
?>
