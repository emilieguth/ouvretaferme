<?php
namespace help;

/**
 * Les pièces jointes à une demande d'aide : tableau des immobilisations, tableau des subventions,
 * fichier des écritures comptables.
 *
 * Même parti que financialYear\FileLib, dont ceci reprend la forme : le fichier est stocké tel
 * qu'il a été déposé, sans transformation ni interprétation. Ce qu'il contient est l'affaire de
 * celui qui traitera la demande.
 *
 * Les pièces vivent dans la base de la structure, la demande dans la base commune : chaque lecture
 * part d'une demande et vérifie que la base ouverte est la sienne (`AccountingHelpLib::expectConnected()`).
 */
class FileLib extends FileCrud {

	const MAX_SIZE = 10 * 1024 * 1024;

	/**
	 * Plafonds d'un envoi, sous ceux du serveur : nginx refuse en 413 un corps de plus de 20 Mo
	 * avant que PHP ne le voie, et PHP écarte sans rien dire les fichiers au-delà du vingtième
	 * (`max_file_uploads`). Le plafond reste donc un fichier sous celui de PHP : un envoi qui en
	 * compte vingt peut en avoir perdu, et il est refusé au lieu d'être rangé incomplet.
	 */
	const MAX_FILES = 19;
	const MAX_TOTAL_SIZE = 19 * 1024 * 1024;

	/**
	 * Plafonds de lecture d'une archive .zip, que readArchive() monte entière en mémoire : quelques
	 * centaines de kilooctets compressés peuvent en porter des centaines de mégaoctets. Une archive de
	 * FEC se compresse d'un facteur proche de 8, donc une archive au plafond d'envoi tient sous dix fois
	 * MAX_SIZE.
	 */
	const MAX_ARCHIVE_ENTRIES = 1000;
	const MAX_ARCHIVE_SIZE = 10 * self::MAX_SIZE;

	const TYPES_OTHER = [
		File::ASSET,
		File::GRANT,
		File::ACCOUNTING,
	];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['type', 'name', 'content'];
	}

	/**
	 * Le contenu n'est jamais dans la sélection : il pèse jusqu'à dix mégaoctets et n'a rien à
	 * faire dans un écran qui n'affiche que le nom du fichier. Il se relit par getContent().
	 */
	public static function getSelection(): array {
		return ['id', 'accountingHelp', 'year', 'message', 'copyOf', 'type', 'name', 'createdAt'];
	}

	/**
	 * Les pièces de la demande elle-même, hors pièces jointes aux messages, qui se lisent avec leur message.
	 */
	public static function getByAccountingHelp(\company\AccountingHelp $eAccountingHelp): \Collection {

		if($eAccountingHelp->empty()) {
			return new \Collection();
		}

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return File::model()
			->select(self::getSelection())
			->whereAccountingHelp($eAccountingHelp)
			->whereMessage(NULL)
			->sort(['type' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Une pièce de cette demande : l'identifiant vient de l'URL.
	 * Une pièce jointe à un brouillon de l'équipe n'est pas encore à la structure, qui ne voit pas le
	 * brouillon dans son fil : côté structure, elle ne se télécharge qu'une fois le message envoyé.
	 */
	public static function getByAccountingHelpAndId(\company\AccountingHelp $eAccountingHelp, int $id, string $side): File {

		if($eAccountingHelp->empty()) {
			return new File();
		}

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		$sentSql = new MessageModel()
			->select('id')
			->whereSentAt('!=', NULL)
			->getSql();

		return File::model()
			->select(self::getSelection())
			->whereId($id)
			->whereAccountingHelp($eAccountingHelp)
			->or(
				fn() => $this->whereMessage(NULL),
				fn() => $this->whereMessage('IN', $sentSql),
				if: $side === Message::STRUCTURE
			)
			->get();

	}

	/**
	 * Lit le contenu d'une pièce obtenue par un des accesseurs ci-dessus, qui ont vérifié la base.
	 */
	public static function getContent(File $eFile): ?string {

		if($eFile->empty()) {
			return NULL;
		}

		return File::model()
			->whereId($eFile['id'])
			->getValue('content');

	}

	public static function getSize(File $eFile): int {

		return (int)File::model()
			->whereId($eFile['id'])
			->getValue(new \Sql('LENGTH(content)', 'int'));

	}

	/**
	 * Les fichiers reçus dans un champ de formulaire, qu'il en porte un seul (`asset`) ou plusieurs
	 * (`asset[]`, `fec[2]`) : PHP range les seconds colonne par colonne, `name[$index]`,
	 * `tmp_name[$index]`. Un champ laissé vide n'en rend aucun.
	 */
	public static function getUploaded(array $file): array {

		if(is_array($file['tmp_name'] ?? NULL) === FALSE) {
			$file = array_map(fn($value) => [$value], $file);
		}

		$files = [];

		foreach($file['tmp_name'] ?? [] as $index => $tmpName) {

			if(empty($tmpName) or ($file['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
				continue;
			}

			if(is_uploaded_file($tmpName) === FALSE) {
				throw new \FailAction('help\\File::fileInvalid');
			}

			if((int)($file['size'][$index] ?? 0) > self::MAX_SIZE) {
				throw new \FailAction('help\\File::fileTooBig');
			}

			$files[$index] = [
				'name' => basename($file['name'][$index] ?? ''),
				'size' => (int)$file['size'][$index],
				'content' => file_get_contents($tmpName),
			];

		}

		return $files;

	}

	/**
	 * Les fichiers d'un champ multiple répété par ligne (`financialStatements[2][]`), rangés par index
	 * de ligne : PHP les range colonne par colonne sur deux niveaux, `name[$index][$position]`. Une ligne
	 * laissée vide n'apparaît pas.
	 *
	 * @return array<int|string, array<array{name: string, size: int, content: string}>>
	 */
	public static function getUploadedByIndex(array $file): array {

		$files = [];

		foreach(array_keys(is_array($file['tmp_name'] ?? NULL) ? $file['tmp_name'] : []) as $index) {

			$uploaded = self::getUploaded(array_map(fn($column) => is_array($column) ? ($column[$index] ?? NULL) : NULL, $file));

			if($uploaded !== []) {
				$files[$index] = array_values($uploaded);
			}

		}

		return $files;

	}

	public static function isPdf(?string $content): bool {
		return ($content !== NULL and str_starts_with($content, '%PDF'));
	}

	/**
	 * Ce qui ne se lit pas comme un FEC à son en-tête n'en est pas un : un fichier pris au hasard pour
	 * franchir le formulaire. Le reste, dates ou montants que l'import refuserait, se reprend à la main
	 * par une copie retouchée (`copyOf`), et un FEC exporté par Ouvretaferme se signale à la reprise.
	 * Un FEC en XML se reconnaît à sa première balise, l'article A. 47 A-1 du LPF l'admettant.
	 */
	public static function isFec(string $name, string $content): bool {

		$extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

		if($extension === 'zip') {

			foreach(self::readArchive($content) as $nameArchived => $contentArchived) {
				if(mb_strtolower(pathinfo($nameArchived, PATHINFO_EXTENSION)) !== 'zip' and self::isFec($nameArchived, $contentArchived)) {
					return TRUE;
				}
			}

			return FALSE;

		}

		if($extension === 'xml') {
			return str_starts_with(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $content)), '<');
		}

		$problems = \financialYear\ImportLib::readFormat(new \financialYear\Import(), $name, $content);

		return array_intersect_key($problems, array_flip(['header.incorrect', 'content.delimiter', 'header.column', 'header.count'])) === [];

	}

	public static function checkUploaded(array $files): void {

		if(count($files) > self::MAX_FILES) {
			throw new \FailAction('company\\AccountingHelp::tooMany');
		}

		if(array_sum(array_column($files, 'size')) > self::MAX_TOTAL_SIZE) {
			throw new \FailAction('company\\AccountingHelp::tooBig');
		}

	}

	public static function store(\company\AccountingHelp $eAccountingHelp, string $type, array $file, Year $eYear = new Year(), Message $eMessage = new Message()): File {

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		$eFile = new File([
			'accountingHelp' => $eAccountingHelp,
			'year' => $eYear,
			'message' => $eMessage,
		]);

		$fw = new \FailWatch();

		$eFile->build(['type', 'name', 'content'], [
			'type' => $type,
			'name' => $file['name'],
			'content' => $file['content'],
		]);

		$fw->validate();

		self::create($eFile);

		return $eFile;

	}

	/**
	 * Emporte les copies retouchées du fichier (`copyOf`) : une copie sans son original remplacerait
	 * encore, à la lecture des FEC, un fichier qui n'existe plus.
	 */
	public static function delete(File $e): void {

		$e->expects(['id']);

		File::model()->beginTransaction();

		try {

			$cFileCopy = File::model()
				->select('id')
				->whereCopyOf($e)
				->getCollection();

			foreach($cFileCopy as $eFileCopy) {
				self::delete($eFileCopy);
			}

			parent::delete($e);

		} catch(\Throwable $exception) {
			File::model()->rollBack();
			throw $exception;
		}

		File::model()->commit();

	}

	/**
	 * Lu par Phar et non par ZipArchive : l'extension zip n'est pas installée partout, Phar l'est avec
	 * PHP, et exige un fichier d'extension .zip.
	 *
	 * Une archive au-delà de MAX_ARCHIVE_ENTRIES entrées ou de MAX_ARCHIVE_SIZE octets décompressés se
	 * lit comme une archive illisible, que chaque appelant traite déjà dans son propre canal. Les deux
	 * se comptent avant d'ouvrir la première entrée, sur la taille que chacune déclare, parce que Phar
	 * décompresse une entrée en entier dès qu'on l'ouvre. Les dossiers comptent : Phar les parcourt.
	 *
	 * @return array<string, string> le contenu de chaque fichier de l'archive, par nom
	 */
	public static function readArchive(string $content): array {

		// tempnam() crée le fichier qu'il nomme, et Phar ne lit et n'écrit qu'un nom en .zip : les deux se retirent.
		$base = tempnam(sys_get_temp_dir(), 'help');
		$file = $base.'.zip';

		file_put_contents($file, $content);

		$files = [];

		try {

			$archive = new \PharData($file);

			$entries = 0;
			$size = 0;

			foreach(new \RecursiveIteratorIterator($archive, \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
				$entries++;
				$size += $entry->getSize();
			}

			if($entries <= self::MAX_ARCHIVE_ENTRIES and $size <= self::MAX_ARCHIVE_SIZE) {

				foreach(new \RecursiveIteratorIterator($archive) as $entry) {

					if($entry->isFile() === FALSE or str_starts_with($entry->getFilename(), '.')) {
						continue;
					}

					$files[$entry->getFilename()] = file_get_contents($entry->getPathname());

				}

			}

		} catch(\UnexpectedValueException) {
			$files = [];
		} finally {
			unlink($file);
			unlink($base);
		}

		return $files;

	}

	/**
	 * Les pièces déposées des demandes d'aide que `$accountingHelpKept` ne garde pas, à la réinitialisation de la
	 * comptabilité (`ResetLib::reset()`) : une demande traitée s'efface avec la comptabilité, et ce qui
	 * cite une demande absente aussi. Sans demande gardée, tout s'efface. Rend les identifiants effacés,
	 * lus sous verrou.
	 */
	public static function deleteForReset(array $accountingHelpKept): array {

		$cFile = File::model()
			->select('id')
			->whereAccountingHelp('NOT IN', $accountingHelpKept, if: $accountingHelpKept !== [])
			->option('for-update')
			->getCollection();

		foreach($cFile as $eFile) {
			self::delete($eFile);
		}

		return $cFile->getIds();

	}

}
?>
