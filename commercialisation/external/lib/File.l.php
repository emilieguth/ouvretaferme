<?php
namespace external;

/**
 * Les fichiers d'un document, photos, PDF ou feuille de distribution AmapJ en .xls. Tout fichier déposé est conservé un an après son dépôt,
 * puis effacé par le ménage quotidien (`DocumentLib::clean()`), sauf le PDF d'une facture importée
 * (R-04, R-56), et sauf ceux d'un ticket remplacé par un nouveau dépôt, effacés aussitôt (décidé le
 * 2026-10-11). Le dépôt dit toujours que la photo n'est pas conservée (R-04 amendée le 06/10/2026).
 */
class FileLib extends FileCrud {

	const MIMES = [
		File::JPEG => 'image/jpeg',
		File::PNG => 'image/png',
		File::PDF => 'application/pdf',
		File::XLS => 'application/vnd.ms-excel',
	];

	/**
	 * Les types que `finfo` rend pour un conteneur OLE2 dont il ne reconnaît pas l'application, d'après
	 * `src/readcdf.c` de libmagic (révisions 1.80 de file 5.46 et 1.83 de la branche principale) :
	 * `application/vnd.ms-office` pour un résumé sans application connue (`cdf_check_summary_info()`),
	 * `application/CDFV2` pour un catalogue (`cdf_file_catalog()`), `application/x-ole-storage` faute de
	 * mieux (`file_trycdf()`). Une feuille AmapJ peut y tomber selon la version de libmagic : elle est prise
	 * pour un XLS, et la lecture refuse ensuite tout ce qui n'est pas une feuille AmapJ (`ReadAmapjLib::getSheet()`).
	 */
	const MIMES_OLE2 = ['application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'];

	/**
	 * Une photo construite depuis le contenu d'un fichier déposé. Le type se lit dans le contenu, jamais
	 * dans le nom ni dans ce que le navigateur annonce. Un HEIC arrive converti en JPEG par le
	 * navigateur (R-03) : il n'a pas de type ici. Le contenu voyage sur l'élément sous `content`, qui
	 * n'est pas une colonne, jusqu'à `create()` qui l'écrit sur le disque.
	 */
	public static function build(string $content, int $position): File {

		$eFile = new File([
			'position' => $position,
		]);

		if(strlen($content) > ExternalSetting::FILE_SIZE_MAX) {
			File::fail('size');
			return $eFile;
		}

		$mime = new \finfo(FILEINFO_MIME_TYPE)->buffer($content);
		$type = array_search($mime, self::MIMES, TRUE);

		if($type === FALSE and in_array($mime, self::MIMES_OLE2, TRUE)) {
			$type = File::XLS;
		}

		if($type === FALSE) {
			File::fail('type');
			return $eFile;
		}

		$eFile['type'] = $type;
		$eFile['content'] = $content;

		return $eFile;

	}

	/**
	 * Les photos envoyées par le dépôt (`photos[]`, dans l'ordre du ticket), chacune construite par
	 * `build()`. Un fichier que PHP n'a pas reçu entier compte comme refusé : l'ignorer décalerait
	 * l'ordre du ticket sans rien dire. Une partie vide n'est pas un fichier : c'est le champ que le
	 * navigateur envoie quand un nouveau dépôt ne garde que des photos déjà déposées. Elle ne décale
	 * rien, `DocumentLib::create()` renumérotant les fichiers, et un dépôt sans aucun fichier reste
	 * refusé par `Document::files.count`.
	 */
	public static function getUploaded(string $name): \Collection {

		$cFile = new \Collection();

		$files = $_FILES[$name] ?? NULL;

		if(is_array($files) === FALSE or is_array($files['tmp_name']) === FALSE) {
			return $cFile;
		}

		foreach(array_values($files['tmp_name']) as $position => $file) {

			$error = array_values($files['error'])[$position];

			if($error === UPLOAD_ERR_NO_FILE) {
				continue;
			}

			if(
				$error !== UPLOAD_ERR_OK or
				is_uploaded_file($file) === FALSE
			) {
				File::fail(($error === UPLOAD_ERR_INI_SIZE or $error === UPLOAD_ERR_FORM_SIZE) ? 'size' : 'type');
				continue;
			}

			$content = file_get_contents($file);

			if($content === FALSE) {
				File::fail('type');
				continue;
			}

			$cFile[] = self::build($content, $position);

		}

		return $cFile;

	}

	public static function getMime(File $eFile): string {

		return self::MIMES[$eFile['type']];

	}

	/**
	 * Le fichier tel que la lecture le reçoit, avec son contenu et son type de média : une photo redressée
	 * d'après l'orientation qu'elle déclare, comme le navigateur l'affiche. Une lecture d'image ne tient pas
	 * compte de cette orientation, que porte une métadonnée, et le navigateur ne redessine pas un JPEG déjà
	 * assez petit (`reduce()`, document.js), qui garde la sienne. Une photo droite, un PDF et une photo
	 * qu'Imagick ne sait pas lire partent tels quels.
	 */
	public static function getOriented(File $eFile): array {

		$file = ['content' => $eFile['content'], 'mime' => self::getMime($eFile)];

		if($eFile['type'] === File::PDF) {
			return $file;
		}

		try {

			$image = new \Imagick();
			$image->pingImageBlob($eFile['content']);

			if(in_array($image->getImageOrientation(), [\Imagick::ORIENTATION_UNDEFINED, \Imagick::ORIENTATION_TOPLEFT], TRUE)) {
				return $file;
			}

			$image->readImageBlob($eFile['content']);
			$image->autoOrient();

			if($eFile['type'] === File::JPEG) {
				$image->setImageCompressionQuality(ExternalSetting::READ_QUALITY);
			}

			return ['content' => $image->getImageBlob(), 'mime' => $file['mime']];

		} catch(\ImagickException) {
			return $file;
		}

	}

	/**
	 * Les photos d'un ticket dans l'ordre du dépôt. Le contenu n'est lu sur le disque que sur demande :
	 * il pèse jusqu'à 5 Mo par photo. Un fichier absent du disque lève : la lecture et le remplacement
	 * d'un ticket ne travaillent pas sur un dépôt amputé d'une photo sans le dire.
	 */
	public static function getByDocument(Document $eDocument, bool $withContent = FALSE): \Collection {

		$cFile = File::model()
			->select(['id', 'document', 'position', 'type', 'hash', 'createdAt'])
			->whereDocument($eDocument)
			->sort(['position' => SORT_ASC])
			->getCollection();

		if($withContent) {
			foreach($cFile as $eFile) {
				$eFile['content'] = self::getContent($eFile) ?? throw new \Exception('External file #'.$eFile['id'].' is missing from storage');
			}
		}

		return $cFile;

	}

	/**
	 * Le fichier tel qu'il a été déposé, lu sur le disque sous le type de média `external-file`. NULL
	 * quand le fichier manque : la ligne survit au fichier si le stockage l'a perdu.
	 */
	public static function getContent(File $eFile): ?string {

		$path = \storage\DriverLib::directory().'/'.new \media\ExternalFileUi()->getBasenameByHash($eFile['hash']);

		if(is_file($path) === FALSE) {
			return NULL;
		}

		$content = file_get_contents($path);

		return ($content === FALSE) ? NULL : $content;

	}

	/**
	 * L'original d'une vente importée d'une facture (R-56) : le PDF déposé de chaque document de type
	 * facture, indexé par document. `DocumentLib::create()` refuse un PDF accompagné d'autres
	 * fichiers ; le premier PDF par position est retenu, pour qu'une donnée qui contournerait cette
	 * règle rende toujours le même original. Une facture en photos est refusée à la lecture et n'en a
	 * aucun. Un ticket de caisse déposé en PDF n'en a pas non plus, il n'est pas la pièce de la vente.
	 * Le lien de la vente et sa route de téléchargement lisent cette seule règle ; le contenu, jusqu'à
	 * 5 Mo, se lit à part par `getContent()`.
	 */
	public static function getOriginals(\Collection $cDocument): \Collection {

		$cDocumentInvoice = $cDocument->find(fn($eDocument) => $eDocument['type'] === Document::INVOICE);

		if($cDocumentInvoice->empty()) {
			return new \Collection();
		}

		$cFile = File::model()
			->select(['id', 'document', 'type', 'hash'])
			->whereDocument('IN', $cDocumentInvoice)
			->whereType(File::PDF)
			->sort(['position' => SORT_ASC])
			->getCollection();

		$cFileOriginal = new \Collection();

		foreach($cFile as $eFile) {
			if($cFileOriginal->offsetExists($eFile['document']['id']) === FALSE) {
				$cFileOriginal[$eFile['document']['id']] = $eFile;
			}
		}

		return $cFileOriginal;

	}

	public static function getOriginal(Document $eDocument): File {

		$cFileOriginal = self::getOriginals(new \Collection([$eDocument['id'] => $eDocument]));

		return $cFileOriginal->offsetExists($eDocument['id']) ? $cFileOriginal[$eDocument['id']] : new File();

	}

	/**
	 * Le type de média d'un fichier, qui donne la lettre finale de son hash et son extension sur le
	 * disque. Il se déduit du type du fichier, que `build()` a lu dans le contenu.
	 */
	public static function getMediaType(string $type): int|string {

		return match($type) {
			File::JPEG => IMAGETYPE_JPEG,
			File::PNG => IMAGETYPE_PNG,
			File::PDF => 'pdf',
			File::XLS => 'bin',
		};

	}

	/**
	 * Le contenu part sur le disque avant la ligne, qui ne porte que le hash du média.
	 */
	public static function create(File $e): void {

		$hash = NULL;
		new \media\ExternalFileLib()->send(new File(), $hash, $e['content'], self::getMediaType($e['type']));

		$e['hash'] = $hash;

		parent::create($e);

	}

	public static function createCollection(Document $eDocument, \Collection $cFile): void {

		File::model()->beginTransaction();

			foreach($cFile as $eFile) {

				$eFile['document'] = $eDocument;

				self::create($eFile);

			}

		File::model()->commit();

	}

	/**
	 * Passe en DELETED les médias `external-file` de plus de `ExternalSetting::CLEAN_DELAY` que plus
	 * aucune ligne `externalFile` ne cite, et retire leur fichier du disque (M-5, M-6) : ceux des lignes
	 * que `DocumentLib::cleanStructure()` vient d'effacer, ceux qu'un ménage interrompu a laissés (CL-95)
	 * et ceux des suppressions d'avant le ménage. Un média encore cité reste, même par une autre ligne
	 * que celle qui l'a créé (CL-94). Le délai couvre aussi le fichier envoyé dont la ligne n'est pas
	 * encore écrite.
	 *
	 * L'âge est celui du média : pour un fichier passé de la base au disque par do178, c'est la date de
	 * la migration et non celle du dépôt, et l'orphelin part alors quelques jours après son document.
	 *
	 * Les candidats se lisent d'abord dans la base commune, et sans candidat aucune base de structure
	 * n'est lue. Sinon, chaque base qui porte `externalFile.hash` rend tous les hashes qu'elle cite, en
	 * une lecture et sans jointure entre bases : les PDF des factures importées restent candidats chaque
	 * nuit, et les comparer par paquets à une table sans index sur `hash` relirait la table à chaque
	 * paquet. Toutes les bases sont lues, celles qu'aucune structure ne nomme comprises : un hash
	 * qu'elles citent est protégé. Une base que do178 n'a pas encore migrée garde ses fichiers dans
	 * `content` et ne cite aucun média. Une lecture qui échoue lève avant qu'aucun média ne soit marqué.
	 * Rend le nombre de médias effacés.
	 */
	public static function cleanMedia(): int {

		$libMedia = new \media\ExternalFileLib();

		$hashes = $libMedia->getHashesActiveBefore(DocumentLib::getCleanThreshold());

		if($hashes === []) {
			return 0;
		}

		$database = \structure\Structure::model()->pdo();

		$bases = $database->select('
			SELECT TABLE_SCHEMA FROM information_schema.COLUMNS
			WHERE TABLE_NAME = '.$database->api->quote(File::model()->getTable()).' AND COLUMN_NAME = '.$database->api->quote('hash').'
		')->fetchAll(\PDO::FETCH_COLUMN);

		$cited = [];

		foreach($bases as $base) {

			$rows = $database->select('
				SELECT hash FROM '.$database->api->field($base).'.'.$database->api->field(File::model()->getTable()).'
			')->fetchAll(\PDO::FETCH_COLUMN);

			foreach($rows as $hash) {
				$cited[$hash] = TRUE;
			}

		}

		$deleted = 0;

		foreach($hashes as $hash) {

			if(isset($cited[$hash])) {
				continue;
			}

			$libMedia->deleteByHash($hash);
			$deleted++;

		}

		\media\ExternalFileLib::deleteFiles();

		return $deleted;

	}

	public static function deleteByDocument(Document $eDocument): void {

		$cFile = self::getByDocument($eDocument);

		File::model()->beginTransaction();

			foreach($cFile as $eFile) {
				self::delete($eFile);
			}

		File::model()->commit();

	}

	/**
	 * Efface les fichiers d'un ticket remplacé par un nouveau dépôt, médias compris, sans attendre
	 * `cleanMedia()` : ils ont servi à leur seule lecture, et les photos gardées en sont des copies sous
	 * un hash neuf. Un média qu'une autre ligne de la base cite encore reste (CL-94). Le fichier quitte
	 * le disque par `ExternalFileLib::deleteFiles()`, que l'appelant lance après sa transaction.
	 */
	public static function deleteByDocumentReplaced(Document $eDocument): void {

		$cFile = self::getByDocument($eDocument);

		if($cFile->empty()) {
			return;
		}

		$hashes = $cFile->getColumn('hash');

		File::model()->beginTransaction();

			self::deleteByDocument($eDocument);

			$hashesCited = File::model()
				->select('hash')
				->whereHash('IN', $hashes)
				->getColumn('hash');

			$libMedia = new \media\ExternalFileLib();

			foreach(array_diff($hashes, $hashesCited) as $hash) {
				$libMedia->deleteByHash($hash);
			}

		File::model()->commit();

	}

}
?>
