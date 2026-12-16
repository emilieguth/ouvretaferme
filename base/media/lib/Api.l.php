<?php
namespace media;

/**
 * Le dépôt d'une image par l'API : le fichier arrive en base64 dans un corps JSON, l'API n'ayant pas
 * d'autre transport (\Api::load() lit php://input et refuse tout ce qui n'est pas du JSON).
 *
 * Rien du pipeline d'images n'est réécrit ici : ce Lib décode, borne et confie le fichier à
 * MediaLib::putFile(), qui fait déjà le reste (contrôle du type réel, Imagick, conversion vers le
 * format autorisé par le type, rastérisation d'un SVG, enregistrement du média et du champ).
 */
class ApiLib {

	/**
	 * Pose une image sur un élément, en remplaçant celle qui s'y trouve.
	 *
	 * Le format est établi en décodant le fichier. Ni un nom, ni une extension, ni un en-tête
	 * annoncé par l'appelant n'entrent dans la décision : putFile() rend FALSE quand le contenu n'est
	 * ni un SVG ni une image d'un format admis, ce qui écarte un PDF ou un exécutable présenté comme une image.
	 */
	public static function put(string $type, \Element $eElement, string $content): void {

		$file = self::decode($content);

		try {
			self::putFile($type, $eElement, $file);
		} finally {
			unlink($file);
		}

	}

	/**
	 * Pose une image depuis un fichier local, quelle que soit la façon dont il est arrivé : c'est ce que
	 * `put()` fait du contenu décodé, et ce que fait une route qui reçoit son image autrement. Le
	 * fichier reste à l'appelant, qui l'a créé et le retire.
	 */
	public static function putFile(string $type, \Element $eElement, string $file): void {

		$lib = self::getLib($type);

		// Une image remplacée prend toujours un hash neuf. Réécrire en place sous le hash de l'élément
		// écraserait aussi l'image de tout autre élément qui porterait le même hash, et rien ne garantit
		// qu'aucun ne le porte. L'ancienne image part au ramasse-miettes (CleanLib, 5 jours).
		$hash = NULL;

		if($lib->putFile($eElement, $hash, $file, []) === FALSE) {
			throw new \ApiException('Unsupported image content', 'media_invalid_format', 400);
		}

	}

	/**
	 * Pose une image de texte, qui n'appartient à aucun élément, comme celle que l'éditeur dépose
	 * (`/media/:put`, type `editor`), et rend ce que le texte doit en citer. Le type est fixé : un type
	 * dont l'image appartient à un élément laisserait ici un média orphelin. Le média appartient au compte
	 * connecté et reste tant qu'un contenu cite son hash (`EditorLib::clean()`). Seuls les formats de
	 * `$imageTypes`, lus sur le contenu, sont admis : un SVG, que `putFile()` rastériserait, n'a pas de
	 * type pour `exif_imagetype()` et sort ici. Le fichier reste à l'appelant, qui l'a créé et le retire.
	 */
	public static function putEditor(string $file, array $imageTypes): array {

		$lib = self::getLib('editor');

		if(in_array(exif_imagetype($file), $imageTypes, TRUE) === FALSE) {
			throw new \ApiException('Unsupported image content', 'media_invalid_format', 400);
		}

		$hash = NULL;

		if($lib->putFile(new \AnonymousElement(), $hash, $file, []) === FALSE) {
			throw new \ApiException('Unsupported image content', 'media_invalid_format', 400);
		}

		// La version force le navigateur à relire une image remplacée sous le même hash, comme la rend
		// la page du dépôt de l'éditeur (`base/media/view/index.v.php`).
		return [
			'hash' => $hash,
			'width' => $lib->getWidth(),
			'height' => $lib->getHeight(),
			'color' => $lib->getColor(),
			'version' => \Clock::timestamp(),
		];

	}

	/** Retire l'image d'un élément. Sans image, l'appel est sans effet. */
	public static function delete(string $type, \Element $eElement): void {

		self::getLib($type)->delete($eElement);

	}

	/**
	 * Refuse un fichier reçu par l'API sur une installation qui n'en reçoit pas (`MainSetting::$uploadOpen`).
	 * La garde des pages (`PageLib::acceptUpload()`) ne lit que `$_FILES`, où l'API ne pose rien : son fichier
	 * arrive en base64 dans le corps JSON. Tout chemin de l'API qui lit un tel contenu passe donc ici avant de le
	 * décoder, y compris celui qui ne décode pas par `decode()`.
	 */
	public static function checkUploadOpen(): void {

		if(\main\MainSetting::$uploadOpen === FALSE) {
			throw new \ApiException('Files can not be uploaded on this installation', 'upload_not_allowed', 403);
		}

	}

	/**
	 * Écrit le contenu décodé dans un fichier temporaire et rend son chemin.
	 *
	 * La taille est mesurée sur la chaîne, avant décodage : quatre caractères de base64 portent
	 * trois octets. Décoder pour mesurer ensuite reviendrait à allouer ce qu'on s'apprête à refuser.
	 * Le fichier revient à l'appelant, qui le retire. Une route peut borner plus bas que le plafond
	 * commun (`$sizeMax`, en Mo), jamais plus haut : le corps passe par le plafond de nginx.
	 */
	public static function decode(string $content, int $sizeMax = MediaSetting::MAX_API_IMAGE_SIZE): string {

		self::checkUploadOpen();

		$sizeMax = min($sizeMax, MediaSetting::MAX_API_IMAGE_SIZE);

		if((int)(strlen($content) * 3 / 4) > $sizeMax * 1024 * 1024) {
			throw new \ApiException('Media is larger than '.$sizeMax.' Mo', 'media_too_large', 413);
		}

		// Mode strict : un caractère hors alphabet fait échouer le décodage, là où le mode par défaut
		// l'ignore en silence et rend un binaire tronqué qu'Imagick refuserait plus loin, sans dire
		// pourquoi.
		$binary = base64_decode($content, TRUE);

		if($binary === FALSE or $binary === '') {
			throw new \ApiException('Content is not valid base64', 'media_invalid_encoding', 400);
		}

		$file = tempnam(sys_get_temp_dir(), 'otf-media-');

		if($file === FALSE or file_put_contents($file, $binary) === FALSE) {
			throw new \ApiException('Can not store media', 'media_storage_error', 500);
		}

		return $file;

	}

	/** Le type vient toujours du code appelant, jamais du corps de la requête. */
	private static function getLib(string $type): MediaLib {

		if(in_array($type, MediaSetting::$images, TRUE) === FALSE) {
			throw new \ApiException('Unknown media type \''.$type.'\'', 'media_unknown_type', 400);
		}

		return MediaLib::getInstance($type) ?? throw new \ApiException('Unknown media type \''.$type.'\'', 'media_unknown_type', 400);

	}

}
?>
