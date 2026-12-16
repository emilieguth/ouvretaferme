<?php
namespace portability;

/**
 * Une archive tar compressée, écrite par PHP au fil des fichiers, sans commande du système : l'archive tient
 * en quelques fichiers aux noms connus d'avance, qu'aucune option de tar n'a à interpréter, et la mémoire reste
 * celle d'un bloc quelle que soit leur taille.
 *
 * Le format est celui d'ustar (POSIX.1-1988) : un en-tête de 512 octets par fichier, son contenu complété à 512,
 * et deux blocs nuls pour finir.
 */
class TarLib {

	const BLOCK = 512;

	// Une taille s'écrit en onze chiffres octaux dans l'en-tête
	const SIZE_MAX = 8 ** 11 - 1;

	/**
	 * @param array<string, string> $files Le nom dans l'archive, puis le chemin du fichier sur le disque
	 */
	public static function write(string $archive, array $files): void {

		$gz = gzopen($archive, 'wb6');

		if($gz === FALSE) {
			throw new \Exception('The archive '.basename($archive).' cannot be created');
		}

		try {

			foreach($files as $name => $path) {

				$size = filesize($path);

				self::writeBytes($gz, self::getHeader($name, $size, filemtime($path)));

				$handle = fopen($path, 'rb');

				if($handle === FALSE) {
					throw new \Exception('The file '.$name.' cannot be read');
				}

				try {

					$written = 0;

					while(feof($handle) === FALSE) {

						$chunk = fread($handle, 1 << 20);

						if($chunk === FALSE) {
							throw new \Exception('The file '.$name.' cannot be read');
						}

						self::writeBytes($gz, $chunk);
						$written += strlen($chunk);

					}

				} finally {
					fclose($handle);
				}

				if($written !== $size) {
					throw new \Exception('The file '.$name.' changed while it was archived');
				}

				$padding = (self::BLOCK - $size % self::BLOCK) % self::BLOCK;

				if($padding > 0) {
					self::writeBytes($gz, str_repeat("\0", $padding));
				}

			}

			self::writeBytes($gz, str_repeat("\0", 2 * self::BLOCK));

		} finally {
			gzclose($gz);
		}

	}

	public static function getHeader(string $name, int $size, int $mtime): string {

		if(preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $name) !== 1) {
			throw new \Exception('A name in the archive is not a plain file name');
		}

		if($size > self::SIZE_MAX) {
			throw new \Exception('The file '.$name.' exceeds the size of the ustar format');
		}

		$header = str_pad($name, 100, "\0")
			.sprintf('%07o', 0640)."\0"
			.sprintf('%07o', 0)."\0"
			.sprintf('%07o', 0)."\0"
			.sprintf('%011o', $size)."\0"
			.sprintf('%011o', $mtime)."\0"
			.str_repeat(' ', 8)
			.'0'
			.str_repeat("\0", 100)
			."ustar\0".'00'
			.str_repeat("\0", 32 + 32 + 8 + 8 + 155);

		$header = str_pad($header, self::BLOCK, "\0");

		// La somme se calcule sur l'en-tête dont le champ de contrôle vaut huit espaces
		$checksum = array_sum(array_map(ord(...), str_split($header)));

		return substr_replace($header, sprintf('%06o', $checksum)."\0 ", 148, 8);

	}

	/** @param resource $gz */
	private static function writeBytes($gz, string $bytes): void {

		if(gzwrite($gz, $bytes) !== strlen($bytes)) {
			throw new \Exception('The archive cannot be written');
		}

	}

}
?>
