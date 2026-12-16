<?php
namespace media;

/**
 * Une capture animée d'étape (`block-item`, `imageAnimated` dans `Media.s.php`) se juge avant d'être
 * décodée (`MediaLib::acceptSequence()`) : trop d'images, ou trop de pixels une fois chaque image portée
 * à la taille du canevas, et le fichier est refusé avant tout enregistrement. Les fichiers refusés pèsent
 * quelques kilo-octets : le poids ne borne rien. Un WEBP se juge sur ses morceaux RIFF, écrits ici octet
 * par octet sans aucune image dedans : rien n'est décodé avant le refus.
 *
 * Un WEBP animé se garde animé, en WEBP, à chaque format, et se lit au même rythme que le fichier reçu.
 * Un WEBP fixe se convertit comme avant, et un type sans `imageAnimated` aplatit l'animation. Ces cas
 * écrivent leurs fichiers dans un dossier temporaire (`recordFiles()`) et leurs lignes `media` et
 * `storageBuffer` dans la transaction de `TransactionTest`, annulée à la fin de chaque méthode.
 *
 * Lancement : dev/test package=media file=MediaSequence
 */
class MediaSequenceTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new MediaModel();
	}

	public function testTooManyFramesIsRefusedBeforeDecoding(): void {

		$bounds = MediaSetting::$types['block-item']['imageAnimated'];

		$this->assertRefused($this->makeGif($bounds['frames'] + 1, 4, 4), 'une image de plus que le plafond');

	}

	public function testTooManyPixelsIsRefusedBeforeDecoding(): void {

		$bounds = MediaSetting::$types['block-item']['imageAnimated'];

		// Deux images de quatre pixels sur un canevas dont l'aire dépasse à elle seule la moitié du plafond :
		// c'est le canevas que la coalescence remplit, pas l'image.
		$side = (int)ceil(sqrt($bounds['pixels'] / 2)) + 1;

		$this->assertRefused($this->makeGif(2, 2, 2, $side), 'deux petites images sur un canevas qui dépasse le plafond de pixels');

	}

	public function testWebpTooManyFramesIsRefusedBeforeDecoding(): void {

		$bounds = MediaSetting::$types['block-item']['imageAnimated'];

		$this->assertRefused($this->makeWebpHeader(4, 4, array_fill(0, $bounds['frames'] + 1, [4, 4])), 'un WEBP d\'une image de plus que le plafond');

	}

	public function testWebpTooManyPixelsIsRefusedBeforeDecoding(): void {

		$bounds = MediaSetting::$types['block-item']['imageAnimated'];
		$side = (int)ceil(sqrt($bounds['pixels'] / 2)) + 1;

		$this->assertRefused($this->makeWebpHeader($side, $side, [[2, 2], [2, 2]]), 'un WEBP de deux petites images sur un canevas qui dépasse le plafond');
		$this->assertRefused($this->makeWebpHeader(4, 4, [[$side, $side], [2, 2]]), 'un WEBP dont une image dépasse le petit canevas qu\'il annonce');

	}

	public function testMalformedWebpIsRefused(): void {

		$this->assertRefused($this->makeWebpHeader(NULL, NULL, [[4, 4], [4, 4]]), 'un WEBP dont les images viennent sans canevas');

		$file = $this->makeWebpHeader(4, 4, [[4, 4], [4, 4]]);
		file_put_contents($file, substr(file_get_contents($file), 0, -4));
		$this->assertRefused($file, 'un WEBP dont le dernier morceau déborde du fichier');

		$file = $this->makeWebpHeader(4, 4, []);
		$content = file_get_contents($file).'ANMF'.pack('V', 4).'abcd';
		file_put_contents($file, substr_replace($content, pack('V', strlen($content) - 8), 4, 4));
		$this->assertRefused($file, 'un WEBP dont une image est trop courte pour porter ses dimensions');

	}

	public function testWebpCanvasOutsideTheRiffIsRefused(): void {

		$bounds = MediaSetting::$types['block-item']['imageAnimated'];
		$side = (int)ceil(sqrt($bounds['pixels'] / 2)) + 1;

		// libwebp lit le fichier jusqu'à la taille déclarée par le RIFF, et son premier `VP8X` seul
		$file = $this->makeWebpHeader($side, $side, [[2, 2], [2, 2]]);
		file_put_contents($file, file_get_contents($file).'VP8X'.pack('V', 10)."\x12\0\0\0\0\0\0\0\0\0");
		$this->assertRefused($file, 'un WEBP hors plafond suivi d\'un petit canevas après la fin du RIFF');

		$file = $this->makeWebpHeader($side, $side, [[2, 2], [2, 2]]);
		$content = file_get_contents($file).'VP8X'.pack('V', 10)."\x12\0\0\0\0\0\0\0\0\0";
		file_put_contents($file, substr_replace($content, pack('V', strlen($content) - 8), 4, 4));
		$this->assertRefused($file, 'un WEBP hors plafond dont un second canevas, petit, ferme le RIFF');

		$file = $this->makeWebpHeader(4, 4, [[4, 4], [4, 4]]);
		file_put_contents($file, substr_replace(file_get_contents($file), pack('V', 1000000), 4, 4));
		$this->assertRefused($file, 'un WEBP dont l\'en-tête RIFF déclare plus que le fichier');

	}

	public function testAnimatedWebpStaysAnimated(): void {

		$file = $this->makeWebp([[1900, 1000, 'white', 70], [1900, 1000, 'red', 15], [1900, 1000, 'blue', 80]]);
		$delaysReceived = $this->getDelays($file);

		$this->recordFiles(function() use($file, $delaysReceived) {

			$libMedia = new BlockItemLib();
			$hash = NULL;

			$this->assertTrue($libMedia->putFile(new \block\Block(['id' => 0, 'media' => NULL]), $hash, $file, []), 'le WEBP animé est accepté');
			$this->assertEquals('w', $hash[19], 'le média se garde en WEBP');

			$files = $this->getRecorded();
			$this->assertEquals(['', '1500/', '750/'], array_keys($files), 'l\'original et les deux formats sont écrits');

			foreach($files as $format => $written) {

				$resource = new \Imagick($written);
				$this->assertEquals('WEBP', $resource->getImageFormat(), $format.' : écrit en WEBP');
				$this->assertEquals(3, $resource->getNumberImages(), $format.' : trois images');

				// Là où l'encodeur décale, la dernière se compose de deux durées arrondies au centième
				// (`ServerLib::getWebpSequence()`)
				$delays = $this->getDelays($written);
				$this->assertEquals(array_slice($delaysReceived, 0, 2), array_slice($delays, 0, 2), $format.' : chaque image dure ce qu\'elle durait');
				$this->assertTrue(abs(last($delays) - last($delaysReceived)) <= 1, $format.' : la dernière dure ce qu\'elle durait, au centième près');

			}

			$this->assertEquals([1900, 1500, 750], array_values(array_map(fn($written) => new \Imagick($written)->getImageWidth(), $files)), 'chaque format a sa largeur');

		});

		unlink($file);

	}

	/**
	 * Une animation part vers l'encodeur décalée là où il décale les durées, et telle quelle ailleurs
	 * (`ServerLib::hasWebpDelayShift()`). La mesure ne voit que l'encodeur de la machine où le test tourne :
	 * les deux réponses sont donc posées, et ce qui se juge est l'animation que l'écriture remet à
	 * l'encodeur, que le fichier écrit ne dit que pour l'encodeur de la machine.
	 */
	public function testWebpSequenceFollowsTheEncoder(): void {

		$shiftPrevious = \storage\ServerLib::setWebpDelayShift(NULL);

		try {

			$this->recordFiles(function() {

				\storage\ServerLib::setWebpDelayShift(TRUE);

				$resource = $this->makeSequence([70, 15, 80]);
				\storage\ServerLib::buildImage('block-item', 'm', $resource, 'block-item/a.webp', IMAGETYPE_WEBP);

				// La copie de la dernière dure (3 × 80 - 85) / 4, arrondi : 39 (`ServerLib::getWebpSequence()`)
				$this->assertEquals([0, 70, 15, 39], $this->getSent('block-item/a.webp'), 'encodeur qui décale : chaque durée part sur l\'image qui suit, et une copie de la dernière ferme la liste');
				$this->assertEquals([70, 15, 80], $this->getSequenceDelays($resource), 'encodeur qui décale : l\'animation reçue reste intacte');

				\storage\ServerLib::setWebpDelayShift(FALSE);

				$resource = $this->makeSequence([70, 15, 80]);
				\storage\ServerLib::buildImage('block-item', 'm', $resource, 'block-item/b.webp', IMAGETYPE_WEBP);

				$this->assertEquals([70, 15, 80], $this->getSent('block-item/b.webp'), 'encodeur sans défaut : les durées partent telles quelles, sans copie');

			});

		} finally {
			\storage\ServerLib::setWebpDelayShift($shiftPrevious);
		}

	}

	/**
	 * La mesure juge l'encodeur de la machine où le test tourne : une animation écrite par le chemin d'une
	 * capture d'étape se relit aux durées reçues, dans les morceaux `ANMF` du fichier. Une mesure fausse
	 * décalerait les durées là où l'encodeur ne le fait pas, ou les laisserait décalées là où il le fait.
	 */
	public function testWebpDelayShiftIsMeasured(): void {

		$shiftPrevious = \storage\ServerLib::setWebpDelayShift(NULL);

		try {

			$this->recordFiles(function() {

				\storage\ServerLib::buildImage('block-item', 'm', $this->makeSequence([10, 20, 40]), 'block-item/c.webp', IMAGETYPE_WEBP);

				$durations = \storage\ServerLib::getWebpDurations(file_get_contents($this->getRecorded()['']));

				$this->assertEquals(3, count($durations), 'trois images écrites');
				$this->assertEquals([100, 200], array_slice($durations, 0, 2), 'chaque image dure ce qu\'elle durait');
				$this->assertTrue(abs(last($durations) - 400) <= 10, 'la dernière dure ce qu\'elle durait, au centième près');

			});

		} finally {
			\storage\ServerLib::setWebpDelayShift($shiftPrevious);
		}

	}

	/**
	 * La décision de la mesure, sur les durées relues des deux encodeurs mesurés le 2026-11-26, et le
	 * lecteur des morceaux `ANMF` sur un fichier écrit octet par octet, dont une durée passe 255 ms.
	 */
	public function testWebpDelayShiftReading(): void {

		$this->assertTrue(\storage\ServerLib::isWebpDelayShift([200, 400, 300]), 'la 6.9.11 décale : 200, 400 et 300 ms écrites pour 100, 200 et 400 reçues');
		$this->assertFalse(\storage\ServerLib::isWebpDelayShift([100, 200, 400]), 'un encodeur qui écrit les durées reçues ne décale pas');
		$this->assertFalse(\storage\ServerLib::isWebpDelayShift([]), 'un fichier sans image animée ne dit aucun décalage');

		$file = $this->makeWebpHeader(4, 4, [[4, 4, 100], [4, 4, 1060], [4, 4, 70000]]);
		$this->assertEquals([100, 1060, 70000], \storage\ServerLib::getWebpDurations(file_get_contents($file)), 'chaque durée se lit sur ses trois octets');
		unlink($file);

	}

	public function testStillWebpIsConverted(): void {

		$file = $this->makeWebp([[400, 300, 'white', 0]]);

		$this->recordFiles(function() use($file) {

			$libMedia = new BlockItemLib();
			$hash = NULL;

			$this->assertTrue($libMedia->putFile(new \block\Block(['id' => 0, 'media' => NULL]), $hash, $file, []), 'le WEBP fixe est accepté');
			$this->assertEquals('j', $hash[19], 'le WEBP fixe se garde en JPEG, comme avant');

		});

		unlink($file);

	}

	public function testEditorFlattensAnimatedWebp(): void {

		$file = $this->makeWebp([[400, 300, 'white', 70], [400, 300, 'red', 15]]);

		$this->recordFiles(function() use($file) {

			$libMedia = new EditorLib();
			$hash = NULL;

			$this->assertTrue($libMedia->putFile($libMedia->buildElement(), $hash, $file, []), 'le WEBP animé est accepté par l\'éditeur');
			$this->assertTrue(in_array($hash[19], ['j', 'p'], TRUE), 'l\'éditeur le garde en JPEG ou PNG, aplati comme avant');

			foreach($this->getRecorded() as $format => $written) {
				$this->assertEquals(1, new \Imagick($written)->getNumberImages(), $format.' : une seule image');
			}

		});

		unlink($file);

	}

	/**
	 * Une animation suit les formats de son type comme une image seule : un format `[largeur, hauteur]`
	 * recadre chaque image, et `imageFormatConstraint` dit le côté qui borne chacune. Les formats de
	 * `block-item` sont remplacés le temps du cas, puis rendus.
	 */
	public function testSequenceFollowsCropAndConstraint(): void {

		$cases = [
			'contrainte en hauteur' => [['h' => 100], 'height', '100/', [200, 100]],
			'format recadré' => [['c' => [200, 200]], NULL, '200x200/', [200, 200]]
		];

		$typeInitial = MediaSetting::$types['block-item'];

		foreach($cases as $case => [$formats, $constraint, $directory, $size]) {

			$file = $this->makeWebp([[800, 400, 'white', 70], [800, 400, 'red', 15]]);

			MediaSetting::$types['block-item']['imageFormat'] = $formats;
			MediaSetting::$types['block-item']['imageFormatConstraint'] = $constraint;

			try {

				$this->recordFiles(function() use($file, $case, $directory, $size) {

					\storage\ServerLib::putImage('block-item', 'block-item/'.str_repeat('a', 19).'w.webp', new \Imagick($file));

					$files = $this->getRecorded();
					$this->assertEquals(['', $directory], array_keys($files), $case.' : l\'original et le format sont écrits');

					$resource = new \Imagick($files[$directory]);
					$this->assertEquals(2, $resource->getNumberImages(), $case.' : le format reste animé');

					foreach($resource as $position => $frame) {
						$this->assertEquals($size, [$frame->getImageWidth(), $frame->getImageHeight()], $case.' : image '.$position.' à la taille d\'une image seule');
					}

				});

			} finally {
				MediaSetting::$types['block-item'] = $typeInitial;
				unlink($file);
			}

		}

	}

	/**
	 * Un format que le type reçoit après le dépôt (`ServerLib::buildFormat()`, joué par la reprise
	 * `2026-11-13-block-captures-format-l`) se tire de l'original gardé, animation comprise, et remet
	 * l'image au tampon comme un dépôt. Le dépôt se joue ici sous un type privé du format `l`, rendu ensuite.
	 */
	public function testBuildFormatAddsAFormatAfterUpload(): void {

		$file = $this->makeWebp([[1900, 1000, 'white', 70], [1900, 1000, 'red', 15]]);
		$basename = 'block-item/'.str_repeat('a', 19).'w.webp';
		$typeInitial = MediaSetting::$types['block-item'];

		try {

			$this->recordFiles(function() use($file, $basename, $typeInitial) {

				MediaSetting::$types['block-item']['imageFormat'] = ['m' => 750];
				\storage\ServerLib::putImage('block-item', $basename, new \Imagick($file));
				MediaSetting::$types['block-item'] = $typeInitial;

				// La ligne du dépôt retirée en direct : `BufferLib` n'a pas de suppression, le cron la fait lui-même
				// ainsi (`Buffer.l.php`), et la transaction du test l'annule à la fin de la méthode.
				\storage\Buffer::model()
					->whereType('block-item')
					->whereBasename(basename($basename))
					->delete();

				$this->driver::$recorded = [];

				\storage\ServerLib::buildFormat('block-item', $basename, 'l');

				$files = $this->getRecorded();
				$this->assertEquals(['1500/'], array_keys($files), 'seul le format ajouté est écrit');

				$resource = new \Imagick($files['1500/']);
				$this->assertEquals(2, $resource->getNumberImages(), 'le format reste animé');

				foreach($resource as $position => $frame) {
					$this->assertEquals(1500, $frame->getImageWidth(), 'image '.$position.' à la largeur du format');
				}

				$this->assertTrue(
					\storage\Buffer::model()
						->whereType('block-item')
						->whereBasename(basename($basename))
						->exists(),
					'l\'image revient au tampon'
				);

			});

		} finally {
			MediaSetting::$types['block-item'] = $typeInitial;
			unlink($file);
		}

	}

	private function assertRefused(string $file, string $case): void {

		$libMedia = new BlockItemLib();
		$hash = NULL;

		$this->assertFalse($libMedia->putFile(new \block\Block(['id' => 0, 'media' => NULL]), $hash, $file, []), $case.' : refusé');
		$this->assertEquals(NULL, $hash, $case.' : aucun média n\'est créé');

		unlink($file);

	}

	private ?\storage\DriverLib $driver = NULL;

	/**
	 * Le stockage remplacé le temps de `$test` par un dossier temporaire. Les méthodes de `DriverLib` sont
	 * statiques, la doublure garde donc son dossier et ce qu'elle a écrit dans des propriétés statiques.
	 */
	private function recordFiles(\Closure $test): void {

		$driverInitial = MediaSetting::$mediaDriver;

		$this->driver = new class extends \storage\DriverLib {

			public static string $directory;
			public static array $recorded = [];
			public static array $metadata = [];
			public static array $sent = [];

			public static function getFileResource(string $path): \Imagick {
				return new \Imagick(self::$directory.'/'.str_replace('/', '-', $path));
			}

			public static function sendResource(\Imagick $resource, string $path): void {
				$resource->writeImage(self::record($path));
			}

			public static function sendSequence(\Imagick $resource, string $path): void {

				self::$sent[$path] = [];

				foreach($resource as $frame) {
					self::$sent[$path][] = $frame->getImageDelay();
				}

				$resource->writeImages(self::record($path), TRUE);

			}

			public static function saveMetadata(string $path, array $metadata): void {
				self::$metadata[$path] = $metadata;
			}

			public static function getMetadata(string $path): array {
				return self::$metadata[$path];
			}

			private static function record(string $path): string {

				preg_match('#^[a-z-]+/([0-9x]+/)?#', $path, $match);
				$file = self::$directory.'/'.str_replace('/', '-', $path);

				self::$recorded[$match[1] ?? ''] = $file;

				return $file;

			}

		};

		$directory = sys_get_temp_dir().'/media-sequence-'.bin2hex(random_bytes(4));
		mkdir($directory);

		$this->driver::$directory = $directory;
		$this->driver::$recorded = [];
		$this->driver::$metadata = [];
		$this->driver::$sent = [];

		MediaSetting::$mediaDriver = $this->driver;

		try {
			$test();
		} finally {

			MediaSetting::$mediaDriver = $driverInitial;

			array_map(unlink(...), glob($directory.'/*'));
			rmdir($directory);

		}

	}

	private function getRecorded(): array {
		return $this->driver::$recorded;
	}

	/**
	 * La durée de chaque image de l'animation que l'écriture a remise à l'encodeur pour `$path`, en
	 * centièmes de seconde.
	 */
	private function getSent(string $path): array {
		return $this->driver::$sent[$path];
	}

	/**
	 * La durée de chaque image d'une animation en mémoire, en centièmes de seconde.
	 */
	private function getSequenceDelays(\Imagick $resource): array {

		$delays = [];

		foreach($resource as $frame) {
			$delays[] = $frame->getImageDelay();
		}

		return $delays;

	}

	/**
	 * Une animation WEBP en mémoire, une image unie de 20 × 20 par durée, en centièmes de seconde. Elle ne
	 * passe pas par l'encodeur, qui y laisserait son décalage.
	 */
	private function makeSequence(array $delays): \Imagick {

		$resource = new \Imagick();

		foreach($delays as $position => $delay) {

			$frame = new \Imagick();
			$frame->newImage(20, 20, new \ImagickPixel(['red', 'green', 'blue', 'white'][$position]));
			$frame->setImageFormat('webp');
			$frame->setImageDelay($delay);

			$resource->addImage($frame);

		}

		return $resource;

	}

	/**
	 * La durée de chaque image telle qu'ImageMagick la lit, en centièmes de seconde.
	 */
	private function getDelays(string $file): array {
		return $this->getSequenceDelays(new \Imagick($file));
	}

	/**
	 * Un WEBP d'images unies, chacune `[largeur, hauteur, couleur, durée]`.
	 */
	private function makeWebp(array $frames): string {

		$file = $this->reserve('webp');
		$webp = new \Imagick();

		foreach($frames as [$width, $height, $color, $delay]) {

			$frame = new \Imagick();
			$frame->newImage($width, $height, new \ImagickPixel($color));
			$frame->setImageFormat('webp');
			$frame->setImageDelay($delay);

			$webp->addImage($frame);

		}

		$webp->setFormat('webp');
		$webp->writeImages($file, TRUE);

		return $file;

	}

	/**
	 * Les seuls morceaux RIFF d'un WEBP animé, sans aucune image : un canevas `VP8X` s'il est donné, puis un
	 * `ANMF` par image `[largeur, hauteur]` ou `[largeur, hauteur, durée en millisecondes]`, avec ses seize
	 * octets d'en-tête, la durée nulle quand l'image n'en donne pas : un refus se juge sans elle.
	 */
	private function makeWebpHeader(?int $canvasWidth, ?int $canvasHeight, array $frames): string {

		$size = fn(int $value) => substr(pack('V', $value - 1), 0, 3);
		$chunk = fn(string $name, string $payload) => $name.pack('V', strlen($payload)).$payload.(strlen($payload) % 2 ? "\0" : '');

		$content = '';

		if($canvasWidth !== NULL) {
			$content .= $chunk('VP8X', "\x12\0\0\0".$size($canvasWidth).$size($canvasHeight));
		}

		foreach($frames as $frame) {
			$content .= $chunk('ANMF', str_repeat("\0", 6).$size($frame[0]).$size($frame[1]).substr(pack('V', $frame[2] ?? 0), 0, 3)."\0");
		}

		$file = $this->reserve('webp');
		file_put_contents($file, 'RIFF'.pack('V', strlen($content) + 4).'WEBP'.$content);

		return $file;

	}

	private function reserve(string $extension): string {

		// Le nom réservé par `tempnam()` ne sert qu'à en tirer un libre : l'extension dit le format à Imagick.
		$reserved = tempnam(sys_get_temp_dir(), 'media');
		unlink($reserved);

		return $reserved.'.'.$extension;

	}

	/**
	 * Un GIF d'images unies, que le format compresse à presque rien quelle que soit leur taille, posées
	 * sur un canevas de `$canvas` pixels de côté s'il est donné.
	 */
	private function makeGif(int $frames, int $width, int $height, ?int $canvas = NULL): string {

		$file = $this->reserve('gif');

		$gif = new \Imagick();

		for($position = 0; $position < $frames; $position++) {

			$frame = new \Imagick();
			$frame->newImage($width, $height, new \ImagickPixel('white'));
			$frame->setImageFormat('gif');

			if($canvas !== NULL) {
				$frame->setImagePage($canvas, $canvas, 0, 0);
			}

			$gif->addImage($frame);

		}

		$gif->setFormat('gif');
		$gif->writeImages($file, TRUE);

		return $file;

	}

}
?>
