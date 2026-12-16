<?php
namespace proof;

/**
 * Les fichiers qu'un cas écrit dans le stockage, que l'annulation de la transaction ne défait pas. Le
 * dossier est celui de toute la dev, où un écran ou un script de décor dépose en même temps : un cas ne
 * retire donc que les chemins qu'il a lui-même écrits, notés au passage par le driver des médias qu'il
 * remplace le temps du cas. Un fichier qu'aucune ligne ne cite plus à la fin du cas (dépôt refusé,
 * transaction annulée par le geste) est retiré comme les autres. Abstraite, l'exécuteur la saute.
 */
abstract class StoredFileTest {

	private static ?\storage\DriverLib $driverInitial = NULL;
	private static array $paths = [];

	public static function record(): void {

		self::$driverInitial = \media\MediaSetting::$mediaDriver;
		self::$paths = [];

		\media\MediaSetting::$mediaDriver = new class extends \storage\DriverLib {

			public static function sendBinary(string $data, string $path): void {
				StoredFileTest::note($path);
				parent::sendBinary($data, $path);
			}

			public static function sendResource(\Imagick $resource, string $path): void {
				StoredFileTest::note($path);
				parent::sendResource($resource, $path);
			}

		};

	}

	/** Un fichier qui existait avant l'écriture n'est pas au cas : il ne fait que le réécrire. */
	public static function note(string $path): void {

		$file = \storage\DriverLib::getFileName($path);

		if(is_file($file) === FALSE) {
			self::$paths[$file] = $file;
		}

	}

	/** Les fichiers écrits depuis `record()` qui sont encore sur le disque. */
	public static function getLeft(): array {
		return array_values(array_filter(self::$paths, is_file(...)));
	}

	public static function clear(): void {

		array_map(unlink(...), self::getLeft());

		self::$paths = [];

		\media\MediaSetting::$mediaDriver = self::$driverInitial;
		self::$driverInitial = NULL;

	}

}
?>
