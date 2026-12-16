<?php
namespace media;

/**
 * Une image envoyée en octets (`MediaLib::send()`) s'enregistre telle qu'elle a été lue.
 *
 * La branche image écrivait les octets dans un fichier temporaire, le fermait, ce qui l'efface, puis le confiait à
 * Imagick, qui ne lisait rien : « Can not process empty Imagick object » à l'écriture. Le seul type qui l'atteint
 * est `invoicing-event`, la pièce jointe d'un événement de facture électronique, déposée par `doAddEvent` ou
 * rapatriée de la plateforme (`SuperpdpSynchronizerLib`), un PNG ou un JPEG reconnu par `UtilLib::detectFileType()`.
 *
 * Les fichiers s'écrivent dans un dossier temporaire (`recordFiles()`), les lignes `media` dans la transaction de
 * `TransactionTest`, annulée à la fin de chaque méthode.
 *
 * Lancement : dev/test package=media file=MediaSendImage
 */
class MediaSendImageTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new MediaModel();
	}

	public function testAnImageIsStoredAsRead(): void {

		foreach(['png' => IMAGETYPE_PNG, 'jpeg' => IMAGETYPE_JPEG] as $format => $fileType) {

			$image = new \Imagick();
			$image->newImage(5, 2, 'white');
			$image->setImageFormat($format);
			$binary = $image->getImageBlob();

			$this->assertEquals($fileType, UtilLib::detectFileType($binary), $format.' : reconnu comme le reconnaît la pièce jointe');

			$files = $this->recordFiles(function() use($binary, $fileType) {
				$hash = NULL;
				$this->assertTrue(new InvoicingEventLib()->send(new \invoicing\OutgoingEvent(), $hash, $binary, $fileType), 'l\'envoi aboutit');
			});

			$this->assertEquals(1, count($files), $format.' : un fichier est écrit');

			foreach($files as $content) {
				$stored = new \Imagick();
				$stored->readImageBlob($content);
				$this->assertEquals([5, 2], [$stored->getImageWidth(), $stored->getImageHeight()], $format.' : l\'image écrite est celle envoyée');
			}

		}

	}

	/**
	 * Une image illisible est refusée comme putFile() refuse la sienne : FALSE, aucun média, aucun fichier. Un SVG
	 * annoncé en PNG s'arrête avant Imagick, qui devine le format sur le contenu ; un en-tête PNG valide suivi d'autre
	 * chose passe ce jugement, et c'est Imagick qui ne sait pas le lire.
	 */
	public function testAnUnreadableImageIsRefused(): void {

		$image = new \Imagick();
		$image->newImage(5, 2, 'white');
		$image->setImageFormat('png');

		foreach([
			'SVG annoncé en PNG' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
			'en-tête PNG suivi d\'autre chose' => substr($image->getImageBlob(), 0, 33).str_repeat('x', 200),
		] as $case => $binary) {

			$nMedia = Media::model()->whereType('invoicing-event')->count();

			$files = $this->recordFiles(function() use($binary, $case) {

				$hash = NULL;

				$this->assertFalse(new InvoicingEventLib()->send(new \invoicing\OutgoingEvent(), $hash, $binary, IMAGETYPE_PNG), $case.' : refusé');
				$this->assertEquals(NULL, $hash, $case.' : aucun hash');

			});

			$this->assertEquals([], $files, $case.' : aucun fichier n\'est écrit');
			$this->assertEquals($nMedia, Media::model()->whereType('invoicing-event')->count(), $case.' : aucun média n\'est créé');

		}

	}

	/**
	 * Le stockage remplacé le temps de `$test` par un dossier temporaire, retiré ensuite. Rend le contenu des fichiers
	 * écrits.
	 */
	private function recordFiles(\Closure $test): array {

		$driverInitial = MediaSetting::$mediaDriver;

		$driver = new class extends \storage\DriverLib {

			public static string $directory;

			public static function sendResource(\Imagick $resource, string $path): void {
				$resource->writeImage(self::$directory.'/'.str_replace('/', '-', $path));
			}

			public static function sendBinary(string $data, string $path): void {
				file_put_contents(self::$directory.'/'.str_replace('/', '-', $path), $data);
			}

			public static function saveMetadata(string $path, array $metadata): void {
			}

		};

		$directory = sys_get_temp_dir().'/media-send-'.uniqid();
		mkdir($directory);
		$driver::$directory = $directory;

		MediaSetting::$mediaDriver = $driver;

		try {
			$test();
			return array_map(file_get_contents(...), glob($directory.'/*'));
		} finally {
			MediaSetting::$mediaDriver = $driverInitial;
			array_map(unlink(...), glob($directory.'/*'));
			rmdir($directory);
		}

	}

}
?>
