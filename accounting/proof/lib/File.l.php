<?php
namespace proof;

class FileLib extends FileCrud {

	/**
	 * Marques de la boîte `ftyp` qui désignent une image HEIF, dont le HEIC des photos d'iPhone. Une
	 * vidéo porte la même boîte avec d'autres marques, et ne passe donc pas.
	 */
	const HEIF_BRANDS = ['heic', 'heix', 'heim', 'heis', 'hevc', 'mif1', 'msf1'];

	public static function getByProofs(array $proofIds): \Collection {

		return File::model()
			->select(File::getSelection())
			->whereProof('IN', $proofIds)
			->sort(['position' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

	}

	public static function getByProof(Proof $eProof): \Collection {

		return File::model()
			->select(File::getSelection())
			->whereProof($eProof)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getByContent(string $content): File {

		$selection = File::getSelection();
		$selection['proof'] = [...Proof::getNameSelection(), 'files', 'status', 'erasedAt', 'createdAt', 'folder', 'customFolder' => ['name']];

		return File::model()
			->select($selection)
			->whereSha256(hash('sha256', $content))
			->where(new ProofModel()->whereId(new \Sql('m1.proof'))->whereStatus('!=', Proof::DELETED)->existsSql())
			->sort([
				'erased' => new \Sql('m1.hash IS NULL ASC'),
				'id' => SORT_ASC
			])
			->get();

	}

	public static function prepare(File $e): void {

		$e->expects(['content']);

		$e['type'] = self::detectType($e['content']);
		$e['size'] = strlen($e['content']);
		$e['sha256'] = hash('sha256', $e['content']);
		$e['hash'] = NULL;

	}

	public static function createFirst(File $e): void {

		$e->expects(['proof', 'type', 'size', 'sha256', 'content']);

		$e['position'] = 1;

		self::send($e);
		parent::create($e);

	}

	/**
	 * Une page ajoutée par la zone de dépôt accepte les CGU que la zone annonce quand elle renvoie le
	 * justificatif à la lecture (`create()`) : pas d'acceptation pour un envoi qui ne part pas à l'IA.
	 */
	public static function acceptTosByPage(Proof $eProof): void {

		if(
			$eProof->acceptReadAfterPage() and
			\structure\Structure::getConnected()->acceptFeature(\structure\Structure::FEATURE_PROOF_READ)
		) {
			\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF);
		}

	}

	/** `$deposit` relit l'état du dépôt sous le verrou (`getDepositSelection()`). */
	public static function create(File $e, bool $deposit = FALSE): void {

		$e->expects(['proof']);

		self::prepare($e);

		File::model()->beginTransaction();

		try {

			// La borne de `acceptCreate()` a été lue hors transaction : deux ajouts simultanés sur la
			// quatorzième page passeraient tous deux sans ce verrou.
			$eProof = Proof::model()
				->select(array_merge(['id', 'files', 'reading', 'folder'], self::getDepositSelection($deposit)))
				->whereId($e['proof'])
				->getForUpdate();

			if($eProof['files'] >= ProofSetting::MAX_FILES) {
				throw new \FailAction('proof\File::proof.full');
			}

			if(
				$deposit and
				$eProof->acceptDeposit() === FALSE
			) {
				throw new \FailAction('proof\File::proof.deposit');
			}

			$e['position'] = $eProof['files'] + 1;

			self::send($e);
			parent::create($e);

			Proof::model()->update($eProof, [
				'files' => new \Sql('files + 1'),
				'size' => new \Sql('size + '.(int)$e['size']),
			]);

			if($eProof->acceptReadAfterPage()) {
				ReadLib::push($eProof, ProofSetting::READ_DELAY);
			}

			File::model()->commit();

		} catch(\Throwable $exception) {

			File::model()->rollBack();
			self::deleteUnsaved($e);

			throw $exception;

		}

	}

	/**
	 * Le fichier part sur le disque avant la ligne, qui n'en porte que le hash. La ligne `media` est
	 * écrite sur le même serveur que la base de la structure, donc dans la même transaction, mais le
	 * disque n'en fait pas partie : un rollback retire les deux lignes et laisse le fichier, que rien ne
	 * cite plus et que `CleanLib` ne retirera pas.
	 */
	private static function send(File $e): void {

		$hash = NULL;

		new \media\ProofFileLib()->send(new File(), $hash, $e['content'], self::getMediaType($e['type']));

		$e['hash'] = $hash;

	}

	public static function deleteUnsaved(File $e): void {

		if($e['hash'] !== NULL) {
			new \media\ProofFileLib()->deleteUnsaved($e['hash']);
		}

	}

	public static function getMediaType(string $type): int|string {

		return match($type) {
			File::JPEG => IMAGETYPE_JPEG,
			File::PNG => IMAGETYPE_PNG,
			File::PDF => 'pdf',
		};

	}

	/**
	 * La dernière page emporte le justificatif, sous les règles de `ProofLib::delete()`, à qui passent
	 * `$cancel` et `$deposit`. `$deposit` relit aussi l'état du dépôt sous le verrou, quelle que soit la
	 * page (`getDepositSelection()`).
	 */
	public static function delete(File $e, bool $cancel = FALSE, bool $deposit = FALSE): void {

		$e->expects(['id', 'proof' => ['fileName'], 'position', 'size', 'hash']);

		File::model()->beginTransaction();

			$eProof = Proof::model()
				->select(array_merge([
					'id', 'files', 'number', 'date', 'fileName', 'reading', 'folder',
					'attached' => ProofLib::getAttachedSql(),
					'declared' => ProofLib::getDeclaredSql(),
				], self::getDepositSelection($deposit)))
				->whereId($e['proof'])
				->getForUpdate();

			if(
				$deposit and
				$eProof->acceptDeposit() === FALSE
			) {

				File::model()->rollBack();

				throw new \FailAction('proof\File::proof.deposit');

			}

			if($eProof['files'] === 1) {

				ProofLib::fillDocumented(new \Collection([$eProof]));

				if($eProof['documented']) {

					File::model()->rollBack();

					throw new \FailAction('proof\File::proof.documented');

				}

				if($eProof['attached']) {

					File::model()->rollBack();

					throw new \FailAction('proof\File::proof.attached');

				}

				if($eProof['declared']) {

					File::model()->rollBack();

					throw new \FailAction('proof\File::proof.declared');

				}

				ProofLib::delete($e['proof'], $cancel, $deposit);

				File::model()->commit();

				\media\ProofFileLib::deleteFiles();

				return;

			}

			parent::delete($e);

			if($e['hash'] !== NULL) {
				new \media\ProofFileLib()->deleteByHash($e['hash']);
			}

			$cFile = self::getByProof($e['proof']);

			// Une à une et dans l'ordre : l'unicité de `(proof, position)` refuserait un décalage d'ensemble.
			foreach($cFile as $eFile) {

				if($eFile['position'] > $e['position']) {

					$eFile['position']--;

					File::model()
						->select(['position'])
						->update($eFile);

				}

			}

			Proof::model()->update($eProof, [
				'files' => new \Sql('files - 1'),
				'size' => new \Sql('size - '.(int)$e['size']),
				'type' => $cFile->first()['type'],
			]);

			// Le nom suit la nouvelle page 1, comme le type : la route de la comptabilité le construit
			// pendant le dépôt, et le laisse tel quel ailleurs. Le déposant ne renomme rien (DM-4) : seule
			// l'extension suit le type, et rien de ce qu'il poste n'y entre.
			if($e['position'] === 1) {

				$e['proof']['type'] = $cFile->first()['type'];

				if($deposit) {
					$e['proof']['fileName'] = $eProof->getBaseName().'.'.$cFile->first()->getExtension();
				}

				ProofLib::update($e['proof'], ['fileName']);

			}

			if($eProof->acceptReadAfterPage()) {
				ReadLib::push($eProof, ProofSetting::READ_DELAY);
			}

		File::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Le déposant ajoute ou retire une page sous la règle de `Proof::acceptDeposit()` (DM-4), que la route
	 * a lue avant la transaction : un rapprochement, une immobilisation ou un rangement validés
	 * entre-temps ne s'y voient pas. Cette sélection la relit sous le verrou.
	 */
	private static function getDepositSelection(bool $deposit): array {

		if($deposit === FALSE) {
			return [];
		}

		return [
			'status', 'customFolder',
			'isAttached' => ProofLib::getAttachedOrAssetSql(),
		];

	}

	public static function giveBack(File $e, File $eFileNew): void {

		$e->expects(['id', 'proof']);

		File::model()->beginTransaction();

		try {

			$eProof = Proof::model()
				->select(['id', 'status', 'erasedAt', 'retentionDate'])
				->whereId($e['proof'])
				->getForUpdate();

			self::send($eFileNew);

			$e['hash'] = $eFileNew['hash'];

			File::model()
				->select(['hash'])
				->update($e);

			$eProof['retentionDate'] = \Clock::date();
			$eProof['expiresAt'] = ProofLib::getExpiresAt(\structure\Structure::getConnected(), $eProof['retentionDate']);

			$missing = File::model()
				->whereProof($eProof)
				->whereHash(NULL)
				->count();

			if($missing === 0) {
				$eProof['status'] = Proof::ACTIVE;
				$eProof['erasedAt'] = NULL;
			}

			Proof::model()
				->select(['status', 'erasedAt', 'retentionDate', 'expiresAt'])
				->update($eProof);

			File::model()->commit();

		} catch(\Throwable $exception) {

			File::model()->rollBack();
			self::deleteUnsaved($eFileNew);

			throw $exception;

		}

	}

	public static function eraseByProof(Proof $eProof): void {

		$cFile = self::getByProof($eProof)->find(fn($eFile) => $eFile['hash'] !== NULL);

		foreach($cFile as $eFile) {
			new \media\ProofFileLib()->deleteByHash($eFile['hash']);
		}

		// Un tableau et non un élément : `update()` bornerait l'écriture à l'identifiant de l'élément.
		File::model()
			->whereProof($eProof)
			->update(['hash' => NULL]);

	}

	public static function removeByProof(Proof $eProof): void {

		foreach(self::getByProof($eProof) as $eFile) {

			parent::delete($eFile);

			if($eFile['hash'] !== NULL) {
				new \media\ProofFileLib()->deleteByHash($eFile['hash']);
			}

		}

	}

	/**
	 * Le type se lit sur les premiers octets du fichier, jamais sur son extension ni sur ce que
	 * déclare le navigateur. Seuls les types stockés sont reconnus : un HEIF est converti avant
	 * (`isHeif()`).
	 */
	public static function detectType(?string $content): ?string {

		if($content === NULL) {
			return NULL;
		}

		if(str_starts_with($content, '%PDF-')) {
			return Proof::PDF;
		}

		if(str_starts_with($content, "\xFF\xD8\xFF")) {
			return Proof::JPEG;
		}

		if(str_starts_with($content, "\x89PNG\r\n\x1A\n")) {
			return Proof::PNG;
		}

		return NULL;

	}

	/**
	 * Vrai pour un HEIF, HEIC compris, que ni `media\UtilLib::detectFileType()` ni les navigateurs ne
	 * savent lire (R-04c).
	 */
	public static function isHeif(?string $content): bool {

		return (
			$content !== NULL and
			substr($content, 4, 4) === 'ftyp' and
			in_array(substr($content, 8, 4), self::HEIF_BRANDS, TRUE)
		);

	}

	/**
	 * Recompresse un PNG sans perte (R-04, décidé le 2026-10-03) : mêmes pixels, mêmes métadonnées,
	 * seul le niveau de compression change. Le fichier d'origine est gardé s'il était déjà plus petit,
	 * ou si Imagick ne sait pas le lire. Un PNG coupé est gardé tel quel : Imagick en réécrirait un
	 * fichier complet avec ce qu'il a pu lire, et `isTruncated()` ne verrait plus la coupure.
	 */
	public static function optimizePng(string $content): string {

		if(self::isTruncated($content)) {
			return $content;
		}

		try {

			$image = new \Imagick();
			$image->readImageBlob($content);
			$image->setOption('png:compression-level', '9');

			$optimized = $image->getImageBlob();

			$image->clear();

		} catch(\ImagickException) {
			return $content;
		}

		return (strlen($optimized) < strlen($content)) ? $optimized : $content;

	}

	/**
	 * Compresse un PDF (R-04d, décidé le 2026-10-06), à une résolution où une facture et un scan restent
	 * lisibles. Ne sont jamais touchés : un PDF coupé, que Ghostscript réparerait sous les yeux de
	 * `isTruncated()` ; un PDF chiffré, qu'il déverrouillerait avant `isLocked()` ; un PDF signé, dont
	 * la signature ne tiendrait plus ; un PDF à fichier joint (Factur-X), que pdfwrite perd ; un PDF
	 * déjà sorti de Ghostscript, qu'une seconde passe rétrécirait encore et qui, retéléchargé puis
	 * redéposé, ne serait plus vu en doublon.
	 */
	public static function compressPdf(string $content): string {

		if(
			self::detectType($content) !== Proof::PDF or
			self::isTruncated($content) or
			str_contains($content, '/Encrypt') or
			str_contains($content, '/ByteRange') or
			str_contains($content, '/EmbeddedFile') or
			preg_match('/\/Producer\s*\(GPL Ghostscript/', $content) === 1
		) {
			return $content;
		}

		$input = tempnam(sys_get_temp_dir(), 'proof');

		if($input === FALSE) {
			return $content;
		}

		$output = tempnam(sys_get_temp_dir(), 'proof');

		if($output === FALSE) {
			unlink($input);
			return $content;
		}

		file_put_contents($input, $content);

		// Ghostscript écrit la date et le nom du fichier de sortie dans `/ID` : la date fixée et une
		// sortie sur `-` rendent les mêmes octets pour le même fichier, sans quoi le doublon ne se
		// verrait plus. Ses messages vont aussi sur stdout, mêlés au PDF, d'où `-sstdout=%stderr`, et un
		// flux d'objets cacherait `/Producer`, que la garde ci-dessus doit lire en clair. Il rend 0 sur
		// un fichier qu'il n'a pas su lire, et en tire un PDF vide : seuls ses `****` le disent.
		$result = \media\GhostscriptLib::run(
			[
				'-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sstdout=%stderr', '-sDEVICE=pdfwrite',
				'-dWriteObjStms=false', '-dWriteXRefStm=false', '-dPDFSETTINGS=/printer', '-dDetectDuplicateImages=true',
				'-dColorImageResolution=200', '-dGrayImageResolution=200', '-dMonoImageResolution=400',
				'-dColorImageDownsampleThreshold=1.0', '-dGrayImageDownsampleThreshold=1.0', '-dMonoImageDownsampleThreshold=1.0',
				'-sOutputFile=-', $input,
			],
			ProofSetting::PDF_COMPRESS_TIMEOUT,
			ProofSetting::PDF_MESSAGES_LENGTH,
			stdoutFile: $output,
			withStderr: TRUE,
			environment: ['SOURCE_DATE_EPOCH' => '0']
		);

		$compressed = file_get_contents($output);

		unlink($input);
		unlink($output);

		// Des messages coupés ont pu perdre les `****` : le fichier est gardé tel quel, comme quand gs n'a
		// pas démarré, a échoué ou a été arrêté par une borne.
		if(
			$result === NULL or
			$result['code'] !== 0 or
			$result['cut'] or
			str_contains($result['output'], '****') or
			$compressed === FALSE or
			self::detectType($compressed) !== Proof::PDF or
			self::isTruncated($compressed) or
			strlen($compressed) >= strlen($content)
		) {
			return $content;
		}

		return $compressed;

	}

	/**
	 * Réduit sur le serveur une photo que le navigateur n'a pas réduite, celle reçue par e-mail (E-3),
	 * comme `MainDrop.reduce()` le fait au dépôt (R-04b) : le grand côté ramené à `PHOTO_SIZE`, un
	 * PNG plus lourd que la borne passé en JPEG sur fond blanc. Une photo qui n'a rien à gagner ressort
	 * octet pour octet, ce qui laisse intacte celle que le navigateur a déjà réduite, et un doublon reste
	 * un doublon. Un PNG coupé est gardé tel quel, pour la même raison que dans `optimizePng()`.
	 */
	public static function reducePhoto(string $content): string {

		$type = self::detectType($content);

		if(
			in_array($type, [Proof::JPEG, Proof::PNG], TRUE) === FALSE or
			self::isTruncated($content)
		) {
			return $content;
		}

		try {

			$image = new \Imagick();
			$image->readImageBlob($content);

			$large = (max($image->getImageWidth(), $image->getImageHeight()) > ProofSetting::PHOTO_SIZE);
			$heavy = ($type === Proof::PNG and strlen($content) > ProofSetting::MAX_SIZE);

			if($large === FALSE and $heavy === FALSE) {
				$image->clear();
				return $content;
			}

			$image->autoOrient();

			if($large) {
				$image->thumbnailImage(ProofSetting::PHOTO_SIZE, ProofSetting::PHOTO_SIZE, TRUE);
			}

			if($type === Proof::JPEG or $heavy) {

				// Un JPEG n'a pas de transparence : sans fond posé, elle sortirait en noir
				$image->setImageBackgroundColor('white');
				$image = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);

				$image->setImageFormat('jpeg');
				$image->setImageCompressionQuality(ProofSetting::PHOTO_QUALITY);

			}

			$reduced = $image->getImageBlob();

			$image->clear();

		} catch(\ImagickException) {
			return $content;
		}

		return $reduced;

	}

	/**
	 * Convertit un HEIF ou un HEIC en JPEG (R-04c, décidé le 2026-10-03) : ni Chrome ni Firefox ne savent l'afficher
	 * ni le réduire, donc le serveur le fait, à la taille de lecture des autres photos. L'orientation de
	 * la prise de vue est appliquée aux pixels, le JPEG n'ayant pas à la relire. Le fichier est rendu tel
	 * quel si Imagick ne sait pas le lire, et `build()` le refuse alors.
	 */
	public static function convertHeif(string $content): string {

		try {

			$image = new \Imagick();
			$image->readImageBlob($content);
			$image->setIteratorIndex(0);
			$image->autoOrient();

			if(max($image->getImageWidth(), $image->getImageHeight()) > ProofSetting::PHOTO_SIZE) {
				$image->thumbnailImage(ProofSetting::PHOTO_SIZE, ProofSetting::PHOTO_SIZE, TRUE);
			}

			$image->setImageFormat('jpeg');
			$image->setImageCompressionQuality(ProofSetting::PHOTO_QUALITY);

			$converted = $image->getImageBlob();

			$image->clear();

		} catch(\ImagickException) {
			return $content;
		}

		return $converted;

	}

	/**
	 * Vrai pour un PDF ou un PNG coupé avant sa fin (CL-34) : un envoi interrompu, une copie partielle.
	 * Un PDF se termine par `%%EOF`, suivi au plus de quelques octets que certains logiciels ajoutent ;
	 * un PNG par son bloc `IEND`. Un JPEG n'est pas contrôlé : il porte souvent des données après son
	 * marqueur de fin (aperçus, métadonnées de fabricant), et celui que le navigateur réduit est
	 * réécrit entier par le canvas.
	 */
	public static function isTruncated(?string $content): bool {

		return match(self::detectType($content)) {
			Proof::PDF => (str_contains(substr($content, -1024), '%%EOF') === FALSE),
			Proof::PNG => (str_ends_with($content, "IEND\xAE\x42\x60\x82") === FALSE),
			Proof::JPEG, NULL => FALSE,
		};

	}

	/**
	 * Vrai pour un PDF qui ne s'ouvre qu'avec un mot de passe (CL-34). `/Encrypt` ne suffit pas : un PDF
	 * protégé seulement contre l'impression ou la copie le porte aussi, et se lit sans rien demander.
	 * Ghostscript tranche, et seulement par ce qu'il écrit : il rend 0 même quand il refuse le fichier.
	 * Un Ghostscript absent ou défaillant laisse passer le fichier plutôt que de refuser un justificatif
	 * lisible.
	 */
	public static function isLocked(?string $content): bool {

		if(
			self::detectType($content) !== Proof::PDF or
			str_contains($content, '/Encrypt') === FALSE
		) {
			return FALSE;
		}

		$file = tempnam(sys_get_temp_dir(), 'proof');

		if($file === FALSE) {
			return FALSE;
		}

		file_put_contents($file, $content);

		// `-dSAFER` explicite bien qu'il soit le défaut depuis la version 9.50 : le fichier vient de
		// l'extérieur, et rien ne garantit la version installée sur le serveur.
		// Un fichier fabriqué pour occuper Ghostscript est arrêté à sa borne : la requête rend alors la
		// main, et le fichier passe, comme avec un Ghostscript défaillant, sauf si le refus du mot de
		// passe, qu'il écrit à l'ouverture, était déjà lu.
		$result = \media\GhostscriptLib::run(
			['-q', '-dNODISPLAY', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-dLastPage=1', $file],
			ProofSetting::PDF_LOCKED_TIMEOUT,
			ProofSetting::PDF_MESSAGES_LENGTH,
			withStderr: TRUE
		);

		unlink($file);

		return (
			$result !== NULL and
			str_contains($result['output'], 'requires a password')
		);

	}

	/**
	 * Le fichier envoyé sous `$name`, ou NULL quand rien n'est arrivé entier : `build()` refuse alors
	 * la page par son étape `received`. `is_uploaded_file()` garantit que le chemin vient bien
	 * de l'envoi, et non d'une valeur postée.
	 */
	public static function getUploaded(string $name): ?string {

		$file = $_FILES[$name] ?? NULL;

		if(
			is_array($file) === FALSE or
			$file['error'] !== UPLOAD_ERR_OK or
			is_uploaded_file($file['tmp_name']) === FALSE
		) {
			return NULL;
		}

		$content = file_get_contents($file['tmp_name']);

		return ($content === FALSE or $content === '') ? NULL : $content;

	}

	/**
	 * Le nom du fichier envoyé sous `$name`, NULL quand aucun fichier n'a été choisi. Un fichier choisi
	 * qui n'est pas arrivé entier garde son nom : c'est `getUploaded()` qui rend NULL, et `build()` qui
	 * le refuse. Le nom vient du navigateur, `basename()` en retire tout chemin.
	 */
	public static function getUploadedName(string $name): ?string {

		$file = $_FILES[$name] ?? NULL;

		// Un champ posté sous `proofFile[]` donne des tableaux, que la page ne lit pas
		if(
			is_array($file) === FALSE or
			is_string($file['name']) === FALSE or
			$file['error'] === UPLOAD_ERR_NO_FILE or
			$file['name'] === ''
		) {
			return NULL;
		}

		return basename($file['name']);

	}

	/**
	 * Le fichier d'une page, lu sur le disque sous le type de média `proof-file`. L'application ne le
	 * montre que d'ici, depuis une route qui contrôle le droit de voir le justificatif (R-30) ; l'adresse
	 * publique du stockage le sert à qui connaît son hash, que rien ne publie. Rend NULL pour une page
	 * effacée (D2), dont le justificatif reste sans fichier à montrer, et pour un fichier que le
	 * stockage aurait perdu.
	 */
	public static function getContent(File $eFile): ?string {

		$eFile->expects(['hash']);

		if($eFile['hash'] === NULL) {
			return NULL;
		}

		$path = \storage\DriverLib::directory().'/'.new \media\ProofFileUi()->getBasenameByHash($eFile['hash']);

		if(is_file($path) === FALSE) {
			return NULL;
		}

		$content = file_get_contents($path);

		return ($content === FALSE) ? NULL : $content;

	}

	public static function write(Proof $eProof, string $file): bool {

		$eProof->expects(['files', 'cFile']);

		$cFile = $eProof['cFile']->find(fn($eFile) => $eFile['hash'] !== NULL);

		if($cFile->empty()) {
			return FALSE;
		}

		if($eProof['files'] > 1) {
			self::writePdf($cFile, $file);
			return TRUE;
		}

		$content = self::getContent($cFile->first());

		if($content === NULL) {
			return FALSE;
		}

		file_put_contents($file, $content);

		return TRUE;

	}

	/**
	 * La politique d'ImageMagick des serveurs interdit d'écrire un PDF, d'où l'écriture à la main. Elle
	 * se fait page après page dans un fichier, les décalages comptés au fil : quinze pages PNG en RGB
	 * dépassent ensemble la mémoire que cette même politique accorde.
	 */
	public static function writePdf(\Collection $cFile, string $file): void {

		$handle = fopen($file, 'wb');

		$offsets = [];
		$position = 0;

		$write = function(string $data) use($handle, &$position): void {
			fwrite($handle, $data);
			$position += strlen($data);
		};

		$write("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");

		$pages = [];
		$object = 3;

		foreach($cFile as $eFile) {

			$content = self::getContent($eFile);

			if($content === NULL) {
				continue;
			}

			$image = match($eFile['type']) {
				File::JPEG => self::getPdfJpeg($content),
				File::PNG => self::getPdfPng($content),
			};

			unset($content);

			$scale = 842 / max($image['width'], $image['height']);
			$width = round($image['width'] * $scale, 2);
			$height = round($image['height'] * $scale, 2);

			$stream = 'q '.$width.' 0 0 '.$height.' 0 0 cm /Im0 Do Q';

			$offsets[$object] = $position;
			$write($object." 0 obj\n<< /Type /XObject /Subtype /Image /Width ".$image['width'].' /Height '.$image['height'].' '.$image['dictionary'].' /Length '.strlen($image['data'])." >>\nstream\n");
			$write($image['data']);
			$write("\nendstream\nendobj\n");

			unset($image['data']);

			$offsets[$object + 1] = $position;
			$write(($object + 1)." 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream\nendobj\n");

			$offsets[$object + 2] = $position;
			$write(($object + 2)." 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ".$width.' '.$height.'] /Rotate '.$image['rotate'].' /Resources << /XObject << /Im0 '.$object.' 0 R >> >> /Contents '.($object + 1)." 0 R >>\nendobj\n");

			$pages[] = ($object + 2).' 0 R';
			$object += 3;

		}

		$offsets[1] = $position;
		$write("1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n");

		$offsets[2] = $position;
		$write("2 0 obj\n<< /Type /Pages /Kids [".implode(' ', $pages).'] /Count '.count($pages)." >>\nendobj\n");

		ksort($offsets);

		$xref = $position;
		$write("xref\n0 ".$object."\n0000000000 65535 f \n");

		foreach($offsets as $offset) {
			$write(sprintf("%010d 00000 n \n", $offset));
		}

		$write("trailer\n<< /Size ".$object." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n");

		fclose($handle);

	}

	private static function getPdfJpeg(string $content): array {

		$size = getimagesizefromstring($content);

		$colorSpace = match($size['channels']) {
			1 => '/ColorSpace /DeviceGray',
			3 => '/ColorSpace /DeviceRGB',
			// Un JPEG CMYK d'Adobe, la quasi-totalité, stocke ses composantes inversées.
			4 => '/ColorSpace /DeviceCMYK /Decode [1 0 1 0 1 0 1 0]',
		};

		$exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode(substr($content, 0, 65536)));

		$rotate = match($exif['Orientation'] ?? 1) {
			3, 4 => 180,
			5, 6 => 90,
			7, 8 => 270,
			default => 0,
		};

		return [
			'width' => $size[0],
			'height' => $size[1],
			'dictionary' => $colorSpace.' /BitsPerComponent 8 /Filter /DCTDecode',
			'rotate' => $rotate,
			'data' => $content,
		];

	}

	private static function getPdfPng(string $content): array {

		$image = new \Imagick();
		$image->readImageBlob($content);
		$image->setImageBackgroundColor('white');
		$image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
		$image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
		$image->setImageFormat('png');
		$image->setOption('png:color-type', '2');
		$image->setOption('png:bit-depth', '8');
		$image->setInterlaceScheme(\Imagick::INTERLACE_NO);

		$png = $image->getImageBlob();

		$image->clear();

		$width = unpack('N', substr($png, 16, 4))[1];
		$height = unpack('N', substr($png, 20, 4))[1];

		$data = '';
		$offset = 8;

		while($offset < strlen($png)) {

			$length = unpack('N', substr($png, $offset, 4))[1];
			$type = substr($png, $offset + 4, 4);

			if($type === 'IDAT') {
				$data .= substr($png, $offset + 8, $length);
			}

			$offset += 12 + $length;

		}

		return [
			'width' => $width,
			'height' => $height,
			'dictionary' => '/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors 3 /BitsPerComponent 8 /Columns '.$width.' >>',
			'rotate' => 0,
			'data' => $data,
		];

	}

}
?>
