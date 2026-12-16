<?php
namespace media;

abstract class MediaLib {

	use \Notifiable;

	protected $settings = [];
	protected $field = NULL;

	protected $type = NULL;
	protected $regenerate = FALSE;

	protected $output;

	public function __construct() {

		// Une classe dont le nom ne donne pas le type le porte elle-même
		$this->type ??= preg_replace_callback('/([A-Z])/', function($data) { return '-'.strtolower($data[1]); }, lcfirst(substr(get_class($this), 6, -3)));

		$this->settings = MediaSetting::$types[$this->type];
		$this->field = $this->settings['field'];

	}

	/**
	 * Get an MediaLib instance for the given structure
	 */
	public static function getInstance(string $type): ?MediaLib {

		$class = MediaSetting::getClass($type);

		if($class) {
			return new ('\\'.$class.'Lib')();
		} else {
			return NULL;
		}

	}

	/**
	 * Les types que d'autres packages déclarent (`media.getTypes`), à la suite les uns des autres.
	 */
	public static function getObserverTypes(): array {
		return array_merge(...array_values(self::getObserverTypesByPackage()));
	}

	/**
	 * Les types déclarés, rangés par le package qui les déclare. Un observateur n'est appelé que si son package est là
	 * (`\Package::exists()`) : une copie qui retire un package garde les types des autres, et la liste des observateurs
	 * n'appelle pas une classe absente.
	 *
	 * Un type peut dire aux sentinelles comment il se range (`sentinel`) : `media` pour l'adresse du stockage
	 * (PUBLIC, PRIVATE, ou ROUTED pour un type privé servi par une route), `demo` pour la copie de la démo (EXCLUDED
	 * seul), `duplicate` pour le module qui porte ses hashes, qu'aucune copie de structure ne reprend. Chacun avec sa
	 * raison, que lit `getSentinelDeclarations()`.
	 *
	 * @return array<string, array<string, array>>
	 */
	public static function getObserverTypesByPackage(): array {

		$types = [];

		foreach(\Package::getObservers()['lib']['media']['getTypes'] ?? [] as $package) {

			if(\Package::exists($package)) {
				$types[$package] = ('\\'.$package.'\\MediaObserverLib')::getTypes();
			}

		}

		return $types;

	}

	/**
	 * Ce que les types déclarés par un package disent à une sentinelle (`$sentinel`, `media`, `demo` ou `duplicate`),
	 * par type : la valeur rangée puis sa raison. Un type sans déclaration pour cette sentinelle n'y est pas, et la
	 * sentinelle le traite comme un type de sa liste écrite à la main.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function getSentinelDeclarations(string $sentinel): array {

		$declarations = [];

		foreach(self::getObserverTypesByPackage() as $types) {

			foreach($types as $type => $setting) {

				if(isset($setting['sentinel'][$sentinel])) {
					$declarations[$type] = $setting['sentinel'][$sentinel];
				}

			}

		}

		return $declarations;

	}

	/**
	 * Les contenus d'éditeur des campagnes d'e-mails de la vente, pour que le nettoyage garde les images
	 * qu'ils citent.
	 */
	public static function getCampaignContents(): array {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return [];
		}

		return \selling\CampaignLib::getContents();

	}

	/**
	 * Les contenus d'éditeur que d'autres packages déclarent (`media.getEditorContents`), pour que le nettoyage garde les
	 * images qu'ils citent. Une image qu'aucun contenu rendu ne cite s'efface : un package rend tous les siens. Chacun les
	 * rend en tableau ou au fil de sa lecture, et ils passent un à un, sans jamais être tous en mémoire.
	 *
	 * @return \Generator<string>
	 */
	protected static function getObserverEditorContents(): \Generator {

		foreach(self::notify('getEditorContents') as $contents) {
			yield from $contents;
		}

	}

	/**
	 * Get module for this type of image
	 *
	 * @return \Module
	 */
	public function getModel(): ?\ModuleModel {

		$element = $this->settings['element'];

		if($element) {
			return $element::model();
		} else {
			return NULL;
		}

	}

	/**
	 * Get field for this type of image
	 */
	public function getField() {
		return $this->field;
	}

	/**
	 * Build elements from input
	 */
	public function buildElement(): \Element {
		return new \AnonymousElement();
	}

	/**
	 * Ouvre la base de la structure postée avec l'envoi, pour un élément qui vit dans cette base et ne
	 * s'y retrouve pas sans elle. Le droit se juge avant d'ouvrir la base, qui se migre à l'ouverture.
	 */
	protected function connectStructure(\Closure $canStructure): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(POST('structure'));

		if($eStructure->empty()) {
			throw new \NotExistsAction('Structure');
		}

		if($canStructure($eStructure) === FALSE) {
			throw new \NotAllowedAction();
		}

		\structure\StructureLib::connectDatabase($eStructure);

		return $eStructure;

	}

	/**
	 * Puts a media on the server after cropping it if necessary
	 *
	 */
	public function putBasename(\Element $eElement, &$hash, string $basename, array $bounds, ?int $fileType = NULL): bool {

		\storage\ServerLib::validateBasename($basename);

		try {
			$resource = new \Imagick($basename);
		} catch (\ImagickException $e) {
			return FALSE;
		}

		return $this->putImagick($eElement, $hash, $resource, $bounds, $fileType);

	}

	/**
	 * Puts a media from a file
	 *
	 */
	public function putFile(\Element $eElement, &$hash, string $file, array $bounds, ?int $fileType = NULL): bool {

		// Un SVG n'est pas stockable tel quel : il est rendu en PNG, qui prend sa place
		// pour la suite du pipeline
		$fileRasterized = NULL;
		$typePreferred = NULL;

		if(SvgLib::isSvg($file)) {

			$fileRasterized = SvgLib::rasterize($file, $this->settings['imageMaxLength'] ?? 1024);

			if($fileRasterized === NULL) {
				return FALSE;
			}

			$file = $fileRasterized;

			// Le rendu d'un vecteur n'a pas de format d'origine à préserver : on vise le
			// JPEG, bien plus léger. Le PNG ne sert que si le type refuse le JPEG.
			$typePreferred = IMAGETYPE_JPEG;

		} else if(in_array(exif_imagetype($file), MediaSetting::IMAGES_INPUT_TYPE, TRUE) === FALSE) {
			// Imagick devine le format sur le contenu et décode bien plus que des images, dont un SVG
			// que isSvg() n'a pas reconnu et dont il suivrait les ressources externes
			return FALSE;
		} else if($this->acceptSequence($file, exif_imagetype($file)) === FALSE) {
			return FALSE;
		}

		try {
			$resource = new \Imagick($file);
		} catch (\ImagickException $e) {
			return FALSE;
		} finally {
			// Imagick a déjà décodé le fichier : le temporaire ne sert plus
			if($fileRasterized !== NULL) {
				unlink($fileRasterized);
			}
		}

		return $this->putImagick($eElement, $hash, $resource, $bounds, $fileType, $typePreferred);

	}

	/**
	 * Une animation d'un type qui les garde (`imageAnimated`, `Media.s.php`) se juge avant d'être décodée :
	 * quelques kilo-octets peuvent porter des centaines d'images à la taille d'un grand canevas, que la
	 * coalescence (`ServerLib::putImage()`) porte toutes en mémoire. Le plafond porte sur le nombre
	 * d'images, et sur ce nombre fois l'aire du canevas, qui est celle de chaque image une fois coalescée.
	 * Un type qui ne garde pas les animations les aplatit à une image, comme avant : rien ne se juge.
	 */
	protected function acceptSequence(string $file, int|false $fileType): bool {

		$bounds = $this->settings['imageAnimated'] ?? NULL;

		if($bounds === NULL) {
			return TRUE;
		}

		$sequence = match($fileType) {
			IMAGETYPE_GIF => $this->getGifSequence($file),
			IMAGETYPE_WEBP => $this->getWebpSequence($file),
			default => ['frames' => 1, 'area' => 0]
		};

		return (
			$sequence !== NULL and
			$sequence['frames'] <= $bounds['frames'] and
			$sequence['frames'] * $sequence['area'] <= $bounds['pixels']
		);

	}

	/**
	 * Le nombre d'images d'un GIF et la plus grande aire, du canevas ou d'une image : `pingImage()` lit leurs
	 * dimensions sans leurs pixels.
	 */
	private function getGifSequence(string $file): ?array {

		try {
			$ping = new \Imagick();
			$ping->pingImage($file);
		} catch(\ImagickException) {
			return NULL;
		}

		$page = $ping->getImagePage();
		$area = $page['width'] * $page['height'];

		foreach($ping as $frame) {
			$area = max($area, $frame->getImageWidth() * $frame->getImageHeight());
		}

		return [
			'frames' => $ping->getNumberImages(),
			'area' => $area
		];

	}

	/**
	 * Le nombre d'images d'un WEBP et la plus grande aire, du canevas ou d'une image, lus dans ses morceaux
	 * RIFF : `pingImage()` décode toutes les images d'un WEBP, comme une lecture. La lecture suit celle de
	 * libwebp, qui décode ensuite le fichier : elle s'arrête à la taille que déclare l'en-tête RIFF, et le
	 * canevas n'est lu que dans un `VP8X` premier morceau. Un `VP8X` ailleurs, que libwebp ignore ou refuse,
	 * annoncerait sinon un canevas qui n'est pas celui qu'il décode. Chaque image d'une animation est dans
	 * un morceau `ANMF`, sa largeur et sa hauteur moins un sur trois octets aux positions 6 et 9. Un WEBP sans
	 * `ANMF` est une image seule, qui ne se juge pas, comme avant. Un fichier dont l'en-tête ou un morceau
	 * déborde, ou qui annonce une image sans canevas ou trop courte pour porter ses dimensions, n'est pas un
	 * WEBP lisible.
	 */
	private function getWebpSequence(string $file): ?array {

		$content = file_get_contents($file);

		if(strlen($content) < 12) {
			return NULL;
		}

		$length = 8 + unpack('V', $content, 4)[1];

		if($length > strlen($content)) {
			return NULL;
		}

		$frames = 0;
		$area = NULL;
		$position = 12;

		while($position + 8 <= $length) {

			$chunk = substr($content, $position, 4);
			$size = unpack('V', $content, $position + 4)[1];

			if($position + 8 + $size > $length) {
				return NULL;
			}

			if($chunk === 'VP8X') {

				if($position !== 12 or $size < 10) {
					return NULL;
				}

				$area = $this->getWebpArea($content, $position + 8 + 4);

			} else if($chunk === 'ANMF') {

				if($area === NULL or $size < 16) {
					return NULL;
				}

				$frames++;
				$area = max($area, $this->getWebpArea($content, $position + 8 + 6));

			}

			$position += 8 + $size + ($size % 2);

		}

		if($frames === 0) {
			return ['frames' => 1, 'area' => 0];
		}

		return [
			'frames' => $frames,
			'area' => $area
		];

	}

	private function getWebpArea(string $content, int $position): int {

		$width = unpack('V', substr($content, $position, 3)."\0")[1] + 1;
		$height = unpack('V', substr($content, $position + 3, 3)."\0")[1] + 1;

		return $width * $height;

	}

	/**
	 * Puts a media on the server after cropping it if necessary
	 *
	 */
	public function putImagick(\Element $eElement, &$hash, \Imagick $resource, array $bounds, ?int $fileType = NULL, ?int $typePreferred = NULL): bool {

		if($this->regenerate) {
			$hash = NULL;
			$this->regenerate = FALSE;
		}

		// L'extension vient de la lettre du hash, l'encodage vient de putImage() : les deux
		// doivent sortir du même arbitrage, sinon le contenu et l'extension divergent
		$fileType = \storage\ServerLib::getOutputType($this->type, $resource, $typePreferred) ?? $fileType;

		$this->addMedia($eElement, $hash, $fileType);

		$toBasename = $this->type.'/'.$hash.'.'.MediaUi::getExtension($hash);

		if($bounds) {

			if(count($bounds) !== 4) {
				throw new \NotExpectedAction('Bounds parameter must be an array of 4 elements');
			}

			$toType = $this->type;

			// We extract a portion
			$apply = function(\Imagick $resource, &$result) use($bounds, $toType) {

				if(\storage\ImageLib::extractImagePortion($bounds, $resource, $toType)) {
					$result['crop'] = $bounds;
				}

			};

			$result = $this->putImage($toBasename, $resource, $apply, $typePreferred);

		} else {

			$result = $this->putImage($toBasename, $resource, NULL, $typePreferred);

		}

		if($result) {

			$this->output = $result;
			$this->saveElement($eElement);

			return TRUE;

		} else {
			return FALSE;
		}

	}

	/**
	 * Le décodage a eu lieu, mais la coalescence, le redimensionnement et l'encodage d'une animation peuvent
	 * encore épuiser les ressources que la politique d'ImageMagick accorde : l'image est alors refusée comme
	 * un format illisible, et non levée en erreur, sous le verrou que tient parfois l'appelant
	 * (`BlockLib::putMedia()`).
	 */
	private function putImage(string $toBasename, \Imagick $resource, ?\Closure $apply, ?int $typePreferred): array|false {

		try {
			return \storage\ServerLib::putImage($this->type, $toBasename, $resource, $apply, $typePreferred);
		} catch(\ImagickException) {
			return FALSE;
		}

	}

	public function crop(\Element $eElement, string $hash, array $bounds): void {

		$basename = MediaUi::getInstance($this->type)->getBasenameByHash($hash);

		\storage\ServerLib::validateBasename($basename);

		if(count($bounds) !== 4) {
			throw new \NotExpectedAction('Bounds parameter must be an array of 4 elements');
		}

		try {
			array_expects($bounds, ['top', 'left', 'width', 'height']);
		} catch(Exception $e) {
			throw new \NotExistsAction('Missing top, left, width, height properties in bounds parameter');
		}

		if($this->regenerate) {

			$hash = NULL;
			$this->putBasename($eElement, $hash, $basename, $bounds);

			return;

		}

		$bounds['top'] = (float)$bounds['top'];
		$bounds['left'] = (float)$bounds['left'];
		$bounds['width'] = (float)$bounds['width'];
		$bounds['height'] = (float)$bounds['height'];

		// We extract a portion
		$type = $this->type;
		$apply = function(\Imagick $resource, &$metadata) use($bounds, $type) {

			if(\storage\ImageLib::extractImagePortion($bounds, $resource, $type)) {

				$metadata['crop'] = $bounds;

			}

		};

		\storage\ServerLib::reput($type, $basename, $apply);

		if($eElement->notEmpty()) {

			$this->incVersion($eElement);

			$this->saveElement($eElement);
		}

	}

	public function copy(\Element $eElement, &$hash, string $toType, string $basenameFrom): void {

		\storage\ServerLib::validateBasename($basenameFrom);

		// Le média d'arrivée reprend le format de la source, sans quoi ServerLib::copy()
		// recopierait les octets sous une extension qui ne leur correspond pas ;
		// addMedia() le ramène aux formats autorisés du type d'arrivée s'il n'y figure pas
		$this->addMedia($eElement, $hash, self::getFileType(\storage\ServerLib::parseBasename($basenameFrom)['hash']));

		$basenameTo = MediaUi::getInstance($toType)->getBasenameByHash($hash);

		\storage\ServerLib::copy($basenameTo, $basenameFrom);

		if($eElement->notEmpty()) {
			$this->output = $this->getMetadata($hash);
			$this->saveElement($eElement);
		}

	}

	/**
	 * Rotates a media
	 *
	 *
	 */
	public function rotate(\Element $eElement, &$hash, int $angle): bool {

		if($hash === NULL) {
			throw new \NotExpectedAction('Cannot rotate a missing media');
		}

		// Une rotation ne change pas le format : sans lui passer celui du média existant,
		// addMedia() réattribue first(imageOutputType) et le basename qui suit désigne un
		// fichier qui n'existe pas
		$this->addMedia($eElement, $hash, self::getFileType($hash));

		$basename = $this->type.'/'.$hash.'.'.MediaUi::getExtension($hash);
		$result = \storage\ServerLib::rotate($this->type, $basename, $angle);

		if($result) {

			$this->output = $result;
			$this->saveElement($eElement);

			return TRUE;

		} else {
			return FALSE;
		}

	}

	/**
	 * Send a media
	 *
	 * Une image qu'Imagick ne sait pas lire est refusée comme putFile() refuse la sienne : FALSE, avant tout
	 * enregistrement, `$hash` inchangé.
	 */
	public function send(\Element $eElement, &$hash, string $binary, int|string|null $fileType = NULL): bool {

		// Un type qui retient un format d'image le donne à tout fichier (`addMedia()`), sinon seul un IMAGETYPE_* en est une
		if(isset($this->settings['imageFormat']) or is_int($fileType)) {

			$resource = $this->readImage($binary);

			if($resource === NULL) {
				return FALSE;
			}

		} else {
			$resource = NULL;
		}

		$this->addMedia($eElement, $hash, $fileType);

		$path = $this->type.'/'.$hash.'.'.MediaUi::getExtension($hash);

		if($resource === NULL) {

			MediaSetting::$mediaDriver->sendBinary($binary, $path);

		} else {

			MediaSetting::$mediaDriver->sendResource($resource, $path);

			$this->output = \storage\ServerLib::extractMetadata($resource);

		}

		$this->saveElement($eElement);

		return TRUE;

	}

	/**
	 * Les octets d'une image décodés par Imagick, NULL s'il ne sait pas les lire. Imagick devine le format sur le
	 * contenu et décode bien plus que des images : le contenu se juge avant lui, comme dans putFile(). Un en-tête
	 * valide suivi d'autre chose passe ce jugement, et c'est Imagick qui le refuse.
	 */
	private function readImage(string $binary): ?\Imagick {

		$imageSize = getimagesizefromstring($binary);

		if($imageSize === FALSE or in_array($imageSize[2], MediaSetting::IMAGES_INPUT_TYPE, TRUE) === FALSE) {
			return NULL;
		}

		try {
			$resource = new \Imagick();
			$resource->readImageBlob($binary);
		} catch(\ImagickException) {
			return NULL;
		}

		return $resource;

	}

	protected function saveElement(\Element $eElement): void {

		if($eElement->notEmpty()) {

			$eElement->expects([$this->field]);

			$color = $this->getColor();

			if($color !== NULL) {
				$eElement[$this->field] = substr($eElement[$this->field], 0, 20).$this->getColor().substr($eElement[$this->field], -3);
			}

			$eElement->model()
				->select($this->field)
				->update($eElement);

		}

	}

	/**
	 * Returns main color of last image
	 */
	public function getColor() {
		return $this->output['color'] ?? NULL;
	}

	/**
	 * Returns crop info about the last image
	 */
	public function getCrop() {
		return $this->output['crop'] ?? NULL;
	}

	/**

	 * Returns width of the last image
	 */
	public function getWidth() {
		return $this->output['width'] ?? NULL;
	}

	/**
	 * Returns height of the last image
	 */
	public function getHeight() {
		return $this->output['height'] ?? NULL;
	}

	/**
	 * Returns date of the last image
	 */
	public function getTakenAt() {
		return $this->output['takenAt'] ?? NULL;
	}

	/**
	 * Increment version
	 */
	public function incVersion(\Element $eElement): void {

		$eElement[$this->field] = substr($eElement[$this->field], 0, 27).sprintf('%03d', ((int)substr($eElement[$this->field], -3) + 1) % 1000);

	}

	/**
	 * Get metadata for the given hash
	 *
	 * @param string $hash
	 * @return string
	 */
	public function getMetadata(string $hash): ?array {

		$result = MediaSetting::$mediaDriver->getMetadata($this->type.'/'.$hash.'.'.MediaUi::getExtension($hash));

		if($result) {
			return $result;
		} else {
			return NULL;
		}

	}

	/**
	 * Type de fichier d'un média existant, tel que la lettre de son hash le code
	 *
	 * Inverse de la lettre attribuée par addMedia()
	 */
	protected static function getFileType(string $hash): int|string {

		return match($hash[19]) {
			'j' => IMAGETYPE_JPEG,
			'p' => IMAGETYPE_PNG,
			'g' => IMAGETYPE_GIF,
			'w' => IMAGETYPE_WEBP,
			'f' => 'pdf',
			'b' => 'bin'
		};

	}

	protected function addMedia(\Element $eElement, ?string &$hash, int|string|null $fileType = NULL) {

		if($eElement->notEmpty()) {
			$eElement->expects(['id', $this->field]);
		}

		// Check the fileType if authorized or not
		if(isset($this->settings['imageFormat'])) {

			$types = (array)$this->settings['imageOutputType'];

			if(
				$fileType === NULL or
				in_array($fileType, $types) === FALSE
			) {
				$fileType = first($types);
			}

		}

		if($fileType === IMAGETYPE_JPEG) {
			$letter = 'j';
		} elseif($fileType === IMAGETYPE_PNG) {
			$letter = 'p';
		} elseif($fileType === IMAGETYPE_GIF) {
			$letter = 'g';
		} elseif($fileType === IMAGETYPE_WEBP) {
			$letter = 'w';
		} elseif($fileType === 'pdf') {
			$letter = 'f';
		} elseif($fileType === 'bin') {
			$letter = 'b';
		} else {
			throw new \Exception('Bad file type ('.$fileType.')');
		}

		$eUser = \user\ConnectionLib::getOnline();

		// Match hash validity
		if($hash === NULL) {

			$hashGenerated = \media\UtilLib::generateHash().$letter;

		} else {

			// Check letter
			if($letter !== $hash[19]) { // Image format has changed (ie: image switched from jpeg to png)
				$hashGenerated = substr($hash, 0, 19).$letter;
			} else {
				$hashGenerated = NULL;
			}

		}

		// Hash needs to be generated
		if($hashGenerated !== NULL) {

			$hash = $hashGenerated;

			$eMedia = new \media\Media([
				'user' => $eUser,
				'type' => $this->type,
				'status' => \media\Media::ACTIVE,
				'updatedAt' => new \Sql('NOW()'),
				'hash' => $hash
			]);

			\media\Media::model()
				->option('add-replace')
				->insert($eMedia);

			if($eElement->notEmpty()) {

				if(MediaUi::isImage($hash)) {
					$color = $this->getColor() ?? '#000000';
					$eElement[$this->field] = $hash.$color.'001';
				} else {
					$eElement[$this->field] = $hash;
				}

			}

		} else {

			// Checks hash consistency
			if(
				$hash[19] !== 'p' and
				$hash[19] !== 'j' and
				$hash[19] !== 'g' and
				$hash[19] !== 'w' and
				$hash[19] !== 'f' and
				$hash[19] !== 'b'
			) {
				throw new \Exception('Hash '.$hash.' must end with j (for jpeg files), p (for png files), g (for gif files), w (for webp files), f (for pdf files) or b (for binary files)');
			}

			if($eElement->notEmpty()) {

				if(substr($eElement[$this->field], 0, 20) !== $hash) {
					throw new \Exception('Hash inconsistency in Media::addMedia()');
				}

			}

			$eMedia = new \media\Media([
				'user' => $eUser,
				'type' => $this->type,
				'status' => \media\Media::ACTIVE,
				'updatedAt' => new \Sql('NOW()'),
				'hash' => $hash
			]);

			\media\Media::model()
				->option('add-replace')
				->insert($eMedia);

			if($eElement->notEmpty()) {
				$this->incVersion($eElement);
			}

		}

	}

	/**
	 * Duplicates the media entry and the physical medias
	 */
	public function duplicate(\Element $eElement) {

		if($eElement[$this->field] === NULL) {
			return;
		}

		// Element étend ArrayObject : garder la valeur et non l'élément, que duplicateMedia()
		// modifie juste après
		$fieldFrom = $eElement[$this->field];

		$this->duplicateMedia($eElement);

		$uiMedia = MediaUi::getInstance($this->type);

		$basenameFrom = $uiMedia->getBasenameByHash($fieldFrom);
		$basenameTo = $uiMedia->getBasenameByHash($eElement[$this->field]);

		\storage\ServerLib::copy($basenameTo, $basenameFrom);

	}

	protected function duplicateMedia(\Element $eElement): void {

		// La lettre de format est en position 19, pas en fin de champ : celui d'une image
		// porte encore la couleur dominante et la version derrière le hash
		$hashFrom = substr($eElement[$this->field], 0, 20);

		$eUser = \user\ConnectionLib::getOnline();
		$hash = \media\UtilLib::generateHash().$hashFrom[19];

		$eMedia = new \media\Media([
			'user' => $eUser,
			'type' => $this->type,
			'status' => \media\Media::ACTIVE,
			'updatedAt' => new \Sql('NOW()'),
			'hash' => $hash
		]);

		\media\Media::model()->insert($eMedia);

		if($eElement->notEmpty()) {

			if(MediaUi::isImage($hash)) {
				// Même image que l'original : elle en garde la couleur dominante
				$eElement[$this->field] = $hash.substr($eElement[$this->field], 20, 7).'001';
			} else {
				$eElement[$this->field] = $hash;
			}

		}

	}

	/**
	 * Sets the \media\Media to DELETED
	 * Asks for the \media\Media to be DELETED too
	 * (will be deleted later)
	 */
	public function delete(\Element $eElement): void {

		if($eElement->empty()) {
			throw new \Exception('Element is missing');
		}

		$hash = $eElement[$this->field];

		// Media already deleted
		if($hash === NULL) {
			return;
		}

		$eElement[$this->field] = NULL;

		$this->getModel($eElement)
			->select($this->field)
			->update($eElement);

		// Le champ d'une image porte encore la couleur dominante et la version derrière le hash
		$this->deleteMedia(substr($hash, 0, 20));

	}

	protected function deleteMedia(string $hash): void {

		\media\Media::model()
			->whereHash('IN', $hash)
			->whereType($this->type)
			->update([
				'updatedAt' => new \Sql('NOW()'),
				'status' => \media\Media::DELETED
			]);

	}

	private static array $hashesPending = [];

	/**
	 * Pour un type dont le fichier ne doit pas rester servi par l'adresse publique du stockage jusqu'au
	 * passage de `CleanLib::delete()`, dix jours plus tard : le fichier quitte le disque à `deleteFiles()`.
	 */
	public function deleteByHash(string $hash): void {

		$this->deleteMedia($hash);

		self::$hashesPending[$this->type][$hash] = TRUE;

	}

	// Un fichier effacé avant le COMMIT manquerait à la ligne qu'un rollback remettrait en ACTIVE
	public static function deleteFiles(): void {

		if(Media::model()->inTransaction()) {
			return;
		}

		self::deleteFilesPending();

	}

	// Le statut se relit avant d'effacer : un rollback a pu remettre le média en ACTIVE
	public static function deleteFilesPending(): void {

		$hashesPending = self::$hashesPending;
		self::$hashesPending = [];

		foreach($hashesPending as $type => $hashes) {

			$cMedia = Media::model()
				->select('hash')
				->whereType($type)
				->whereHash('IN', array_keys($hashes))
				->whereStatus(Media::DELETED)
				->getCollection();

			foreach($cMedia as $eMedia) {
				MediaSetting::$mediaDriver->delete($type.'/'.$eMedia['hash'].'.'.MediaUi::getExtension($eMedia['hash']));
			}

		}

	}

	/**
	 * Set unused medias of the type at DELETED
	 *
	 */
	public function clean(): bool {

		if($this->field !== NULL) {

			$active = [];

			$cElement = $this->getModel()
				->select('id', $this->field)
				->where($this->field, '!=', NULL)
				->recordset()
				->getCollection();

			foreach($cElement as $eElement) {

				$active[] = substr($eElement[$this->field], 0, 20);

				if(count($active) > 100) {
					$this->activeMedias($active);
					$active = [];
				}

			}

			if($active) {
				$this->activeMedias($active);
			}

		} else {

			\media\Media::model()
				->whereType($this->type)
				->update([
					'status' => \media\Media::ACTIVE
				]);

		}

		return TRUE;

	}

	/**
	 * Remet en ACTIVE tout ce que la passe a mis en SEARCHING pour ce type, sans toucher à ce qu'un
	 * effacement voulu a passé en DELETED : rien de ce type ne partira à la fin du passage.
	 */
	protected function activeSearching(): void {

		// Une seule instruction pour tout le type : une ligne lue puis réécrite par élément pourrait
		// être passée en DELETED entre-temps par un effacement voulu, que le filtre sur SEARCHING écarte.
		Media::model()
			->whereType($this->type)
			->whereStatus(Media::SEARCHING)
			->update([
				'status' => Media::ACTIVE
			]);

	}

	protected function activeMedias(array $hashes): void {

		$hashes = array_map(function($value) {
			return substr($value, 0, 20);
		}, $hashes);

		\media\Media::model()
			->whereHash('IN', $hashes)
			->whereType($this->type)
			->update([
				'status' => \media\Media::ACTIVE
			]);

	}

}
?>
