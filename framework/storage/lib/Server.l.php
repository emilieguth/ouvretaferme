<?php
namespace storage;

/**
 * Image handling
 */
class ServerLib {

	/**
	 * Saves a temporary image
	 *
	 * @param string $basename
	 * @param string $file file contents (binary)
	 * @param string $type
	 */
	public static function saveTemporaryImage(string $basename, string $data, string $type) {


		file_put_contents('/tmp/'.$basename, $data);
		$isImage = ImageLib::isImage('/tmp/'.$basename);
		unlink('/tmp/'.$basename);

		if($isImage === FALSE) {
			return NULL;
		}

		$path = 'tmp/'.$basename;
		\media\MediaSetting::$mediaDriver->sendBinary($data, $path);

		return $path;

	}

	/**
	 * Reputs an existing file
	 *
	 * @param string $type
	 * @param string $basename
	 * @param callable|NULL $callback
	 * @return array
	 */
	public static function reput(string $type, string $basename, ?callable $callback = NULL): array {

		$resource = \media\MediaSetting::$mediaDriver->getFileResource($basename);
		$metadata = \media\MediaSetting::$mediaDriver->getMetadata($basename);

		// Save original file
		self::buildImage($type, NULL, $resource, $basename, self::getTypeFromResource($resource));

		return self::buildFormats($type, $basename, $metadata, $resource, $callback);

	}

	/**
	 * Rotates an existing file
	 */
	public static function rotate(string $type, string $basename, int $angle): array {

		$resource = \media\MediaSetting::$mediaDriver->getFileResource($basename);
		$typeSource = self::getTypeFromResource($resource);

		if($typeSource !== IMAGETYPE_JPEG and $typeSource !== IMAGETYPE_PNG) {
			throw new \NotExpectedAction('Can only rotate PNG and JPG files');
		}

		$resource->rotateImage('white', $angle);

		$metadata = \media\MediaSetting::$mediaDriver->getMetadata($basename);
		$metadata['crop'] = ['top' => 0, 'left' => 0, 'width' => 100, 'height' => 100];

		self::buildImage($type, NULL, $resource, $basename, $typeSource);

		return self::buildFormats($type, $basename, $metadata, $resource);

	}

	protected static function getTypeFromResource(\Imagick $resource): int {

		switch(strtolower($resource->identifyFormat('%m'))) {

			case 'jpg':
			case 'jpeg':
				return IMAGETYPE_JPEG;

			case 'png':
				return IMAGETYPE_PNG;

			case 'gif':
				return IMAGETYPE_GIF;

			case 'webp':
				return IMAGETYPE_WEBP;

		}

		return 0;

	}

	/**
	 * Returns the type an image will be stored as
	 *
	 * Sole authority on that choice: MediaLib::addMedia() derives the file extension from
	 * it while putImage() encodes with it. If the two ever disagree, the payload and the
	 * extension no longer match.
	 *
	 * @param string $type type of the image
	 * @param Imagick $resource
	 * @param int|NULL $typePreferred type wanted by the caller, honoured when the type allows it
	 * @return int|NULL NULL when the type stores raw binaries
	 */
	public static function getOutputType(string $type, \Imagick $resource, ?int $typePreferred = NULL): ?int {

		$typeDestination = StorageSetting::$types[$type]['imageOutputType'] ?? NULL;

		if(is_array($typeDestination) === FALSE) {
			return $typeDestination;
		}

		// A rasterized vector has no original format worth keeping: the caller asks for JPEG
		if(
			$typePreferred !== NULL and
			in_array($typePreferred, $typeDestination)
		) {
			return $typePreferred;
		}

		$typeSource = self::getTypeFromResource($resource);

		// A WEBP is only kept as an animation that the type keeps animated (`isSequence()`): a single
		// image is converted, as it always was
		if(
			in_array($typeSource, $typeDestination) and
			($typeSource !== IMAGETYPE_WEBP or self::isSequence($type, $resource, $typeSource))
		) {
			return $typeSource;
		}

		// A source that must be converted keeps its transparency if PNG is allowed,
		// otherwise first() would flatten a transparent logo onto white
		if(
			$resource->getImageAlphaChannel() and
			in_array(IMAGETYPE_PNG, $typeDestination)
		) {
			return IMAGETYPE_PNG;
		}

		return first($typeDestination);

	}

	/**
	 * Flattens a source that would otherwise lose its transparency to black
	 *
	 * Keyed on the alpha channel rather than on a list of source formats, which would need
	 * extending every time an input format is accepted
	 */
	private static function flattenForDestination(\Imagick $resource, ?int $typeDestination): void {

		if(
			$typeDestination === IMAGETYPE_JPEG and
			$resource->getImageAlphaChannel()
		) {
			ImageLib::flatten($resource);
		}

	}

	/**
	 * Puts a file into a file storage system
	 *
	 * @param string $type type of the image
	 * @param string $basename
	 * @param Imagick $resource
	 * @param callable $callback
	 */
	public static function putImage(string $type, string $basename, \Imagick $resource, ?callable $callback = NULL, ?int $typePreferred = NULL): array {

		$typeSource = self::getTypeFromResource($resource);

		// Même préférence qu'au moment où MediaLib::addMedia() a fixé l'extension, sans quoi
		// l'encodage et l'extension divergeraient
		$typeDestination = self::getOutputType($type, $resource, $typePreferred);

		self::flattenForDestination($resource, $typeDestination);

		if($typeSource === IMAGETYPE_JPEG) {
			ImageLib::rotateImage($resource);
		}

		if(self::isSequence($type, $resource, $typeDestination)) {

			// Chaque image d'une animation est portée à la taille du canevas, puis redimensionnée comme une
			// image seule : l'original aussi, qui garde sinon toutes ses images à pleine taille.
			$resource = self::resizeSequence($resource->coalesceImages(), StorageSetting::$types[$type]['imageMaxLength']);

		} else if(
			$typeDestination !== IMAGETYPE_GIF or
			(StorageSetting::$types[$type]['imageAnimated'] ?? NULL) !== NULL
		) {

			// We resize the original file, a single-frame GIF too when the type keeps animations
			$maxSize = StorageSetting::$types[$type]['imageMaxLength'];

			if($maxSize !== NULL) {

				$minPixels = StorageSetting::$types[$type]['imageMinPixels'] ?? NULL;
				ImageLib::resize($maxSize, $resource, StorageSetting::$types[$type]['imageFormatConstraint'] ?? NULL, $minPixels);

			}

		}

		// Extract metadata before dropping them from file
		$metadata = self::extractMetadata($resource);

		// Save original file
		self::buildImage($type, NULL, $resource, $basename, $typeDestination);

		return self::buildFormats($type, $basename, $metadata, $resource, $callback);

	}

	public static function extractMetadata(\Imagick $resource): array {

		\dev\ErrorPhpLib::$doNothingFromError = TRUE;

		// Pas de identifyFormat('%[exif:<tag>]') : sous ImageMagick 7, un tag absent d'une image qui porte de
		// l'Exif fait abandonner le processus PHP entier, sans exception à rattraper
		$properties = $resource->getImageProperties('exif:*');

		if(empty($properties)) {
			$metadata = [
				'make' => NULL,
				'model' => NULL,
				'exposureTime' => NULL,
				'aperture' => NULL,
				'iso' => NULL,
				'focalLength' => NULL,
				'takenAt' => NULL,
				'crop' => NULL,
			];
		} else {
			$metadata = [
				'make' => $properties['exif:Make'] ?? NULL,
				'model' => $properties['exif:Model'] ?? NULL,
				'exposureTime' => $properties['exif:ExposureTime'] ?? NULL,
				'aperture' => $properties['exif:FNumber'] ?? NULL,
				'iso' => $properties['exif:ISOSpeedRatings'] ?? NULL,
				'focalLength' => $properties['exif:FocalLength'] ?? NULL,
				'takenAt' => !empty($properties['exif:DateTimeOriginal']) ? date('Y-m-d H:i:s', strtotime($properties['exif:DateTimeOriginal'])) : NULL,
				'crop' => NULL,
			];
		}


		\dev\ErrorPhpLib::$doNothingFromError = FALSE;

		return $metadata;

	}

	/**
	 * Physically copies the images from a basename to another basename
	 *
	 * if types are differents, evaluates the thumbnails
	 * if types are the same, copies without treatment
	 *
	 */
	public static function copy(string $basenameTo, string $basenameFrom) {

		$elementsTo = self::parseBasename($basenameTo);
		$elementsFrom = self::parseBasename($basenameFrom);

		if($elementsFrom['type'] === $elementsTo['type']) {

			// All formats (+ original)
			$formats = StorageSetting::$types[$elementsTo['type']]['imageFormat'];
			$formats[] = NULL;

			foreach($formats as $format) {

				$from = self::getPath($elementsFrom['type'], $format, $elementsFrom['hash'].'.'.$elementsFrom['extension']);
				$to = self::getPath($elementsTo['type'], $format, $elementsTo['hash'].'.'.$elementsTo['extension']);
				\media\MediaSetting::$mediaDriver->copy($from, $to);

			}

			self::copyMetadata($elementsTo['type'], $basenameFrom, $basenameTo);

		} else {

			$metadata = \media\MediaSetting::$mediaDriver->getMetadata($basenameFrom);
			$resource = \media\MediaSetting::$mediaDriver->getFileResource($basenameFrom);

			// The destination type has its own allowed formats: encoding with the source
			// type would not match the extension carried by the destination hash
			$typeDestination = self::getOutputType($elementsTo['type'], $resource) ?? self::getTypeFromResource($resource);

			self::flattenForDestination($resource, $typeDestination);

			self::buildImage($elementsTo['type'], NULL, $resource, $basenameTo, $typeDestination);
			self::buildFormats($elementsTo['type'], $basenameTo, $metadata, $resource);

		}


		return TRUE;
	}

	/**
	 * Create formats of a file
	 *
	 */
	public static function buildFormats(string $type, string $basename, array $metadata, \Imagick $resource, ?callable $callback = NULL): array {

		$metadata['width'] = $resource->getImageWidth();
		$metadata['height'] = $resource->getImageHeight();

		// Apply given callback
		if($callback) {
			$callback($resource, $metadata);
		}

		// Save required formats
		$formats = array_reverse(StorageSetting::$types[$type]['imageFormat'], TRUE);
		$resizeReference = StorageSetting::$types[$type]['imageResizeReference'] ?? [];

		$typeDestination = self::getOutputType($type, $resource);

		$splitBasename = self::parseBasename($basename);

		if($formats) {

			$resourceWidth = $metadata['width'];
			$resourceHeight = $metadata['height'];

			foreach($formats as $name => $format) {

				$fileDestination = self::getPath($splitBasename['type'], $format, $splitBasename['hash'].'.'.$splitBasename['extension']);

				$resourceDestination = self::buildFormatImage($type, $name, $format, $resource, $resourceWidth, $resourceHeight, $fileDestination, $typeDestination);

				if(in_array($name, $resizeReference)) {

					$resource->clear();
					$resource = $resourceDestination;

					$resourceWidth = $resource->getImageWidth();
					$resourceHeight = $resource->getImageHeight();

				}

			}

			$metadata['color'] = self::getColor($resourceDestination);

		}

		// Add image to buffer
		$eBuffer = new Buffer([
			'type' => $type,
			'basename' => $splitBasename['hash'].'.'.$splitBasename['extension']
		]);

		Buffer::model()
			->option('add-ignore')
			->insert($eBuffer);

		// Saves metadata file
		\media\MediaSetting::$mediaDriver->saveMetadata($basename, $metadata);

		return $metadata;

	}

	/**
	 * Un format de l'image, écrit depuis une copie de `$resource` : réduite quand l'image dépasse
	 * `IMAGE_RESIZE_REQUIRED_FACTOR` fois la borne du format, image par image pour une animation, et
	 * recopiée telle quelle en deçà. `$width` et `$height` sont ceux sur lesquels la borne se juge,
	 * ceux de l'image avant un recadrage. Rend l'image écrite.
	 */
	private static function buildFormatImage(string $type, string $name, int|array $format, \Imagick $resource, int $width, int $height, string $fileDestination, ?int $typeDestination): \Imagick {

		$resourceDestination = clone $resource;

		if(is_int($format)) {
			$resizeFactor = max($width, $height) / $format;
		} else {
			$resizeFactor = min($width / $format[0], $height / $format[1]);
		}

		if($resizeFactor >= StorageSetting::IMAGE_RESIZE_REQUIRED_FACTOR) {

			if(self::isSequence($type, $resourceDestination, $typeDestination)) {
				$resourceDestination = self::resizeSequence($resourceDestination, $format, StorageSetting::$types[$type]['imageFormatConstraint'] ?? NULL);
			} else {
				ImageLib::resize($format, $resourceDestination, StorageSetting::$types[$type]['imageFormatConstraint'] ?? NULL);
			}

		}

		self::buildImage($type, $name, $resourceDestination, $fileDestination, $typeDestination);

		return $resourceDestination;

	}

	/**
	 * Le format `$name` d'une image déjà déposée, celui qu'un type ajoute à `imageFormat` après coup :
	 * tiré de l'original gardé comme `buildFormats()` l'aurait tiré au dépôt, recadrage compris. Une
	 * animation, que l'original garde réduite à ce qui change d'une image à l'autre, se reporte d'abord
	 * à la taille de son canevas. L'original, ses métadonnées et ses autres formats ne changent pas.
	 *
	 * Un type dont les petits formats se tirent d'un format intermédiaire (`imageResizeReference`) ne
	 * se reprend pas ainsi : le format se tirerait de l'original, et non de celui que `buildFormats()`
	 * lui aurait donné.
	 */
	public static function buildFormat(string $type, string $basename, string $name): void {

		if((StorageSetting::$types[$type]['imageResizeReference'] ?? []) !== []) {
			throw new \Exception('Type '.$type.' has a resize reference');
		}

		$format = StorageSetting::$types[$type]['imageFormat'][$name];

		$resource = \media\MediaSetting::$mediaDriver->getFileResource($basename);
		$metadata = \media\MediaSetting::$mediaDriver->getMetadata($basename);

		$typeDestination = self::getTypeFromResource($resource);

		if(self::isSequence($type, $resource, $typeDestination)) {
			$resource = $resource->coalesceImages();
		}

		// La borne se juge sur l'original avant recadrage, comme `buildFormats()` sur la largeur relevée avant son rappel.
		$width = $resource->getImageWidth();
		$height = $resource->getImageHeight();

		// Un recadrage (`MediaLib::putImagick()`, `MediaLib::crop()`, `rotate()`) s'inscrit dans les métadonnées et
		// ne touche que les formats ; une image qui n'en a jamais reçu n'a pas la clé, ni parfois de métadonnées.
		$bounds = $metadata['crop'] ?? NULL;

		if($bounds !== NULL) {
			ImageLib::extractImagePortion($bounds, $resource, $type);
		}

		self::buildFormatImage($type, $name, $format, $resource, $width, $height, self::getPath(self::parseBasename($basename)['type'], $format, basename($basename)), $typeDestination);

		// Comme après un dépôt : le tampon fait recompresser les formats écrits (`storage/cron/buffer`).
		$eBuffer = new Buffer([
			'type' => $type,
			'basename' => basename($basename)
		]);

		Buffer::model()
			->option('add-ignore')
			->insert($eBuffer);

	}

	private static function getColor(\Imagick $resource) {

		require_once \Lime::getPath('framework').'/storage/lib/ColorExtractor/Color.php';
		require_once \Lime::getPath('framework').'/storage/lib/ColorExtractor/Palette.php';
		require_once \Lime::getPath('framework').'/storage/lib/ColorExtractor/ColorExtractor.php';

		$palette = \League\ColorExtractor\Palette::fromImagick($resource);
		$extractor = new \League\ColorExtractor\ColorExtractor($palette);

		$color = $extractor->extract(1)[0];

		return \League\ColorExtractor\Color::fromIntToHex($color);

	}

	/**
	 * Build an image
	 */
	public static function buildImage(string $type, ?string $format, \Imagick $resource, string $filePath, int $fileType) {

		if($fileType !== IMAGETYPE_GIF or $format === NULL) {

			switch($fileType) {

				case IMAGETYPE_JPEG :
					$resource->setImageFormat('jpeg');
					break;

				case IMAGETYPE_PNG:
					$resource->setImageFormat('png');
					break;

				case IMAGETYPE_GIF:
					$resource->setImageFormat('gif');
					break;

				case IMAGETYPE_WEBP:
					$resource->setImageFormat('webp');
					break;

			}

			$profiles = $resource->getImageProfiles("icc", true);

			$resource->stripImage();

			if($profiles) {
				$resource->profileImage("icc", $profiles['icc']);
			}

			$compression = ImageLib::getCompression($type, $fileType, $format);

			if($compression !== NULL) {
				$resource->setImageCompressionQuality($compression);
			}


		}

		// Les images d'une animation se réduisent à ce qui change de l'une à l'autre avant d'être écrites.
		if(self::isSequence($type, $resource, $fileType)) {

			// L'encodeur WEBP réduit lui-même chaque image à ce qui change : il reçoit l'animation entière
			$sequence = match($fileType) {
				IMAGETYPE_GIF => $resource->optimizeImageLayers(),
				IMAGETYPE_WEBP => self::getWebpSequence($resource)
			};

			\media\MediaSetting::$mediaDriver->sendSequence($sequence, $filePath);

		} else {
			\media\MediaSetting::$mediaDriver->sendResource($resource, $filePath);
		}

	}

	/**
	 * Une animation que le type garde animée (`imageAnimated`, `Media.s.php`) : un GIF ou un WEBP de plusieurs
	 * images. Tout autre type, et une image seule, s'écrit comme avant.
	 */
	private static function isSequence(string $type, \Imagick $resource, ?int $typeDestination): bool {

		return (
			($typeDestination === IMAGETYPE_GIF or $typeDestination === IMAGETYPE_WEBP) and
			(StorageSetting::$types[$type]['imageAnimated'] ?? NULL) !== NULL and
			$resource->getNumberImages() > 1
		);

	}

	/**
	 * L'animation telle que l'ImageMagick de la machine doit la recevoir pour l'écrire en WEBP, qui lit le
	 * fichier au rythme de l'animation reçue : telle quelle, sauf là où l'encodeur décale les durées
	 * (`hasWebpDelayShift()`). Celui-là écrit chaque image avec la durée de celle qui la suit, et la
	 * dernière avec la moyenne des durées qu'il a écrites : chaque image prend donc la durée de celle qui
	 * la précède, la première une durée qui ne sert pas. Une copie de la dernière ferme la liste, que
	 * l'encodeur fond avec elle, deux images identiques n'en faisant qu'une : la dernière dure alors la durée
	 * posée avant la copie plus la moyenne écrite pour la copie, et cette durée est choisie pour que leur
	 * somme rende celle de la dernière image reçue. La copie laisse intacte l'animation reçue, dont
	 * `buildFormats()` tire ensuite les autres formats.
	 */
	private static function getWebpSequence(\Imagick $resource): \Imagick {

		if(self::hasWebpDelayShift() === FALSE) {
			return $resource;
		}

		$sequence = clone $resource;
		$delays = [];

		foreach($sequence as $frame) {
			$delays[] = $frame->getImageDelay();
		}

		$sequence->setIteratorIndex(count($delays) - 1);
		$last = $sequence->getImage();

		foreach($sequence as $position => $frame) {
			$frame->setImageDelay($position === 0 ? 0 : $delays[$position - 1]);
		}

		// Avant la copie : c, puis la moyenne (S + c) / n, S la somme des n - 1 premières durées reçues ;
		// c + (S + c) / n vaut la dernière durée reçue L pour c = (n × L - S) / (n + 1). Une dernière image
		// plus courte que la moyenne des autres ne s'atteint pas : elle dure alors cette moyenne.
		$count = count($delays);
		$durationLast = array_pop($delays);

		$last->setImageDelay(max(1, (int)round(($count * $durationLast - array_sum($delays)) / ($count + 1))));
		$sequence->addImage($last);

		return $sequence;

	}

	/**
	 * La réponse de `hasWebpDelayShift()`, mesurée une fois par requête ou par commande, au premier WEBP
	 * animé : elle tient à l'ImageMagick de la machine, le même pour toute l'installation. NULL tant
	 * qu'elle n'est pas mesurée.
	 */
	private static ?bool $webpDelayShift = NULL;

	/**
	 * Si l'encodeur WEBP de la machine écrit chaque image d'une animation avec la durée de celle qui la
	 * suit. Mesuré le 2026-11-26 : la 6.9.11 écrit 200, 400 et 300 ms une animation reçue à 100, 200 et
	 * 400 ms, et la 7.1.2 de la production l'écrit telle qu'elle la reçoit, la compensation y décalant
	 * chaque durée d'une image (`media/configure/webpDelays`). Le défaut vit dans l'encodeur WEBP, que les
	 * branches 6 et 7 d'ImageMagick maintiennent chacune, et aucune version entre les deux n'a été
	 * mesurée : la réponse se lit donc sur une animation de trois images de deux pixels écrite en mémoire
	 * à 100, 200 et 400 ms, dont les durées se relisent dans le fichier (`getWebpDurations()`). Un encodeur
	 * qui ne rend ni le décalage ni les durées reçues reçoit l'animation telle quelle, et
	 * `media/configure/webpDelays` dit l'écart.
	 */
	public static function hasWebpDelayShift(): bool {

		if(self::$webpDelayShift === NULL) {

			$probe = new \Imagick();

			foreach([10, 20, 40] as $position => $delay) {

				$frame = new \Imagick();
				$frame->newImage(2, 2, new \ImagickPixel(['red', 'green', 'blue'][$position]));
				$frame->setImageFormat('webp');
				$frame->setImageDelay($delay);

				$probe->addImage($frame);

			}

			$probe->setFormat('webp');

			self::$webpDelayShift = self::isWebpDelayShift(self::getWebpDurations($probe->getImagesBlob()));

		}

		return self::$webpDelayShift;

	}

	/**
	 * Si les durées relues de l'animation de la mesure, reçue à 100, 200 et 400 ms
	 * (`hasWebpDelayShift()`), portent le décalage : la première image a pris la durée de la deuxième, et
	 * la deuxième celle de la troisième.
	 */
	public static function isWebpDelayShift(array $durations): bool {
		return (array_slice($durations, 0, 2) === [200, 400]);
	}

	/**
	 * La durée de chaque image d'un WEBP animé, en millisecondes, telle que le fichier l'écrit, sans passer
	 * par la lecture d'ImageMagick, dont l'écriture est ce qu'on éprouve. Un morceau RIFF porte son nom
	 * sur quatre octets, sa taille sur quatre, puis ses données, complétées d'un octet quand leur taille
	 * est impaire ; la durée d'une image tient sur trois octets après les douze premiers des données de
	 * son `ANMF`. Elle ne lit qu'un fichier que l'encodeur vient d'écrire, et ne borne donc pas un
	 * morceau tronqué : un fichier déposé se juge avant d'être décodé (`MediaLib::acceptSequence()`).
	 */
	public static function getWebpDurations(string $content): array {

		$durations = [];

		for($offset = 12; $offset + 8 <= strlen($content); ) {

			$size = unpack('V', $content, $offset + 4)[1];

			if(substr($content, $offset, 4) === 'ANMF') {
				$durations[] = unpack('V', substr($content, $offset + 20, 3)."\0")[1];
			}

			$offset += 8 + $size + ($size % 2);

		}

		return $durations;

	}

	/**
	 * Pose la réponse de `hasWebpDelayShift()` à la place de la mesure : un test éprouve ainsi l'écriture
	 * d'un encodeur que sa machine n'a pas. NULL fait mesurer de nouveau au prochain appel. Rend la réponse
	 * remplacée.
	 */
	public static function setWebpDelayShift(?bool $shift): ?bool {

		$shiftPrevious = self::$webpDelayShift;

		self::$webpDelayShift = $shift;

		return $shiftPrevious;

	}

	/**
	 * Chaque image d'une animation déjà portée à la taille du canevas (`coalesceImages()`), réduite ou
	 * recadrée à `$format` sous `$constraint` comme une image seule (`ImageLib::resize()`) ; son décalage
	 * dans le canevas, qui ne vaut plus rien, est retiré.
	 */
	private static function resizeSequence(\Imagick $resource, int|array $format, ?string $constraint = NULL): \Imagick {

		foreach($resource as $frame) {
			ImageLib::resize($format, $frame, $constraint);
			$frame->setImagePage(0, 0, 0, 0);
		}

		return $resource;

	}

	/**
	 * Browse images for the given type and apply callback
	 *
	 * @param string $type
	 * @param callable $callback
	 */
	public static function browse(string $type, callable $callback): bool {

		$directory = self::getDirectory($type);

		if(is_dir($directory) === FALSE) {
			return FALSE;
		}

		$files = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS);

		foreach($files as $file) {

			if($file->isFile() and in_array(substr($file->getFileName(), -4), ['.jpg', '.png'])) {

				$callback($file);

			}

		}

		return TRUE;

	}

	/**
	 * Get path for the given type, format and file name
	 *
	 * @param string $type
	 * @param mixed $format
	 * @param string $basename
	 */
	public static function getPath(string $type, $format, string $basename): string {

		if($format === NULL) {
			return $type.'/'.$basename;
		} else {
			return $type.'/'.(is_int($format) ? $format : implode('x', $format)).'/'.$basename;
		}

	}

	public static function getAbsolutePath(string $type, $format, string $basename): string {
		return DriverLib::directory().'/'.self::getPath($type, $format, $basename);
	}

	/**
	 * Returns directory for a given type
	 *
	 * @param string $type
	 * @return string
	 */
	public static function getDirectory(string $type): string {
		return  DriverLib::directory().'/'.$type;
	}

	public static function validateBasename(string $basename): void {

		// Le hash fait exactement 20 caractères (textFixed(20, 20)), dont la lettre de format
		// en dernière position : les appelants la lisent, elle doit être là
		if(preg_match('#^[a-z][a-z0-9-]*/[A-Za-z0-9]{20}\.[a-z0-9]+$#', $basename) !== 1) {
			throw new \NotExpectedAction('Invalid basename '.$basename);
		}

	}

	public static function parseBasename(string $basename): array {

		list($type, $hash, $extension) = preg_split("/[\/\.]/", $basename);

		return [
			'type' => $type,
			'hash' => $hash,
			'extension' => $extension
		];

	}

	private static function copyMetadata(string $type, string $basenameFrom, string $basenameTo): void {

		$metadataFrom = \media\MediaSetting::$mediaDriver->getMetadata($basenameFrom);
		\media\MediaSetting::$mediaDriver->saveMetadata($basenameTo, $metadataFrom);

	}

}
?>
