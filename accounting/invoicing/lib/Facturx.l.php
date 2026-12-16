<?php
namespace invoicing;

/**
 * L'assemblage d'un Factur-X : le PDF de la facture, passé en PDF/A-3b, avec son XML CII attaché.
 *
 * Le travail sur le PDF est fait par main/main/nodejs/facturx.js, avec la bibliothèque qui
 * sert déjà à produire les PDF (pdf-lib) : PHP n'en a aucune qui sache écrire un fichier joint ni des
 * métadonnées XMP.
 */
class FacturxLib {

	/**
	 * Le profil sRGB livré par ghostscript (paquet libgs-common), au même chemin quelle que soit sa
	 * version, donc en dev comme en production.
	 */
	private const ICC_PROFILE = '/usr/share/color/icc/ghostscript/srgb.icc';

	/**
	 * La mémoire virtuelle de node pour la lecture d'un Factur-X, en Kio (`ulimit -v`) : un PDF déposé par
	 * n'importe qui ne retient pas plus que cela du serveur. Mesuré le 2026-12-07 dans php-fpm-otf avec
	 * node 22, réserve de V8 comprise : le cas le plus lourd est un Factur-X de 20,8 Mo dont le
	 * factur-x.xml de 20 Mo est attaché en FlateDecode, que node décode en mémoire. Il échoue jusqu'à
	 * 820 000 Kio et se lit à chacun de dix essais dès 850 000 Kio, soit environ 840 Mo. Un Factur-X ou
	 * un PDF simple de même taille dont le XML est petit se lit sous 513 Mo. Le plafond laisse donc
	 * environ deux fois et demie le cas le plus lourd, et la lecture de ce cas passe encore sous sa
	 * moitié (`FacturxReadTest::testMemoryLeavesMargin()`). Pas de `ulimit -d` ici : node privé de
	 * mémoire inscriptible se bloque au lieu de mourir, et la lecture n'a pas toujours de délai.
	 */
	const MEMORY = 2097152;

	/**
	 * Lève une exception quand le document n'a pas pu être produit : l'appelant décide s'il garde le
	 * PDF d'origine.
	 */
	public static function embed(string $pdf, string $xml, string $title, string $author): string {

		if(is_file(self::ICC_PROFILE) === FALSE) {
			throw new \Exception('Factur-X: missing ICC profile '.self::ICC_PROFILE);
		}

		$directory = sys_get_temp_dir().'/facturx-'.bin2hex(random_bytes(8));
		mkdir($directory);

		$source = $directory.'/source.pdf';
		$data = $directory.'/factur-x.xml';
		$destination = $directory.'/destination.pdf';

		file_put_contents($source, $pdf);
		file_put_contents($data, $xml);

		try {

			$args = escapeshellarg('--source='.$source);
			$args .= ' '.escapeshellarg('--xml='.$data);
			$args .= ' '.escapeshellarg('--icc='.self::ICC_PROFILE);
			$args .= ' '.escapeshellarg('--destination='.$destination);
			$args .= ' '.escapeshellarg('--title='.$title);
			$args .= ' '.escapeshellarg('--author='.$author);

			exec('node '.LIME_DIRECTORY.'/main/main/nodejs/facturx.js '.$args.' 2>&1', $output, $code);

			if($code !== 0 or is_file($destination) === FALSE) {
				throw new \Exception('Factur-X not generated, facturx.js exited with '.$code.': '.implode("\n", array_slice($output, 0, 5)));
			}

			return file_get_contents($destination);

		} finally {

			foreach([$source, $data, $destination] as $file) {
				if(is_file($file)) {
					unlink($file);
				}
			}

			rmdir($directory);

		}

	}

	/**
	 * Le XML attaché à un Factur-X, NULL pour un PDF simple. Lève une exception quand le PDF n'a pas
	 * pu être lu, ou pas dans les `$timeout` secondes données : `timeout` arrête node et rend 124, ou
	 * pas dans les `$memory` Kio d'adressage : node sort en erreur, comme sur un PDF illisible.
	 */
	public static function read(string $pdf, ?float $timeout = NULL, int $memory = self::MEMORY): ?string {

		$directory = sys_get_temp_dir().'/facturx-'.bin2hex(random_bytes(8));
		mkdir($directory);

		$source = $directory.'/source.pdf';
		$destination = $directory.'/factur-x.xml';

		file_put_contents($source, $pdf);

		try {

			$args = escapeshellarg('--source='.$source);
			$args .= ' '.escapeshellarg('--destination='.$destination);

			// `-k 1` tue node une seconde après le délai s'il a ignoré SIGTERM, sans quoi un PDF piégé retiendrait le worker
			$bound = '';

			if($timeout !== NULL) {
				$bound = 'timeout -k 1 '.escapeshellarg(sprintf('%.3F', $timeout)).' ';
			}

			// node qui meurt contre le plafond n'écrit pas de fichier core
			exec('ulimit -c 0; ulimit -v '.(int)$memory.'; '.$bound.'node '.LIME_DIRECTORY.'/main/main/nodejs/facturxRead.js '.$args.' 2>&1', $output, $code);

			return match($code) {
				0 => file_get_contents($destination),
				2 => NULL,
				default => throw new \Exception('Factur-X not read, facturxRead.js exited with '.$code.': '.implode("\n", array_slice($output, 0, 5))),
			};

		} finally {

			foreach([$source, $destination] as $file) {
				if(is_file($file)) {
					unlink($file);
				}
			}

			rmdir($directory);

		}

	}

}
?>
