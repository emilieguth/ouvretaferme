<?php
namespace loan;

/**
 * Les lectures d'un document de la banque. Le fichier arrive dans le stockage des médias (`loan-document`),
 * que l'adresse publique ne sert pas : il ne s'y efface qu'avec sa lecture, et une lecture qu'aucun emprunt ne
 * garde (annulée, remplacée, abandonnée) part avec lui. Rattaché à l'emprunt ou au recalage, il passe aux
 * justificatifs quand la structure les tient (`storeProof()`), et n'est alors plus qu'à cet endroit.
 */
class ReadingLib extends ReadingCrud {

	/**
	 * Le dépôt d'un document, lu ensuite en tâche de fond, pour la saisie d'un emprunt ou pour un recalage
	 * (`$purpose`). `$eReadingReplaced` est la lecture que ce dépôt remplace, « envoyer un autre fichier » :
	 * elle part avec son fichier si aucun emprunt ne la garde, et sert le même geste que lui.
	 */
	public static function deposit(\structure\Structure $eStructure, string $field, string $purpose, Reading $eReadingReplaced = new Reading()): Reading {

		if($eReadingReplaced->notEmpty() and $eReadingReplaced['purpose'] !== $purpose) {
			throw new \NotExpectedAction('Loan reading #'.$eReadingReplaced['id'].' is not replaced by a reading of another purpose');
		}

		if(($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			Reading::fail('documentMissing', wrapper: $field);
			return new Reading();
		}

		$filepath = $_FILES[$field]['tmp_name'];
		$filename = $_FILES[$field]['name'];

		if($eStructure->acceptRealService() === FALSE) {
			Reading::fail('documentRealService', wrapper: $field);
			return new Reading();
		}

		if($eStructure->acceptRealAccounting() === FALSE) {
			Reading::fail('documentTest', wrapper: $field);
			return new Reading();
		}

		if(filesize($filepath) > LoanSetting::DOCUMENT_SIZE_MAX) {
			Reading::fail('documentSize', [filesize($filepath)], $field);
			return new Reading();
		}

		$content = file_get_contents($filepath);

		if(\help\FileLib::isPdf($content) === FALSE) {
			Reading::fail('documentFormat', [$filename], $field);
			return new Reading();
		}

		if(\proof\FileLib::isLocked($content)) {
			Reading::fail('documentLocked', [$filename], $field);
			return new Reading();
		}

		// Un PDF coupé avant sa fin ne se lirait pas, et les justificatifs le refuseraient au rattachement
		if(\proof\FileLib::isTruncated($content)) {
			Reading::fail('documentUnreadable', [$filename], $field);
			return new Reading();
		}

		$pages = \bank\ImportLib::countPages($filepath);

		if($pages === NULL) {
			Reading::fail('documentUnreadable', [$filename], $field);
			return new Reading();
		}

		if($pages > LoanSetting::DOCUMENT_PAGES_MAX) {
			Reading::fail('documentPages', [$filename], $field);
			return new Reading();
		}

		self::deleteAbandoned();

		// Le plafond borne un volume de lectures facturées, pas une ressource : deux dépôts simultanés le
		// dépassent d'une lecture, et aucune ligne n'existe encore qu'un verrou pourrait tenir. Il se juge
		// avant d'annuler la lecture remplacée, qu'un refus ne doit pas emporter
		$processing = self::countProcessing();

		if($eReadingReplaced->notEmpty() and $eReadingReplaced->isProcessing()) {
			$processing--;
		}

		if($processing >= LoanSetting::READING_MAX) {
			Reading::fail('documentProcessing', wrapper: $field);
			return new Reading();
		}

		$hash = NULL;

		// Sans lecture déclarée, le document naît interrompu plutôt qu'en file : rien ne le lirait
		$isRead = ReaderLib::exists();

		$eReading = new Reading([
			'loan' => new Loan(),
			'purpose' => $purpose,
			'filename' => $filename,
			'proof' => new \proof\Proof(),
			'status' => $isRead ? Reading::PROCESSING : Reading::INTERRUPTED,
			'values' => [],
		]);

		Reading::model()->beginTransaction();

		try {

			// La lecture remplacée part avec le dépôt qui la remplace : un envoi qui échoue la garde
			if($eReadingReplaced->notEmpty()) {
				self::cancel($eReadingReplaced);
			}

			new \media\LoanDocumentLib()->send(new Reading(), $hash, $content, 'pdf');

			$eReading['hash'] = $hash;

			self::create($eReading);

			if($isRead) {
				\queue\QueueLib::push($eStructure['id'], ReadLib::TREAT, $eReading['id']);
			}

			Reading::model()->commit();

		} catch(\Throwable $exception) {

			Reading::model()->rollBack();

			// L'annulation retire la ligne `media`, pas le fichier que send() a déjà écrit sur le disque
			if($hash !== NULL) {
				new \media\LoanDocumentLib()->deleteFile($hash);
			}

			throw $exception;

		}

		// Le fichier de la lecture remplacée quitte le disque une fois le dépôt validé (`ReadingLib::delete()`)
		\media\LoanDocumentLib::deleteFiles();

		return $eReading;

	}

	/**
	 * Le dépôt d'un justificatif du dossier Emprunts, lu ensuite en tâche de fond pour la saisie d'un emprunt,
	 * comme un document déposé (`deposit()`). Le document reste dans les justificatifs, où la lecture le cite :
	 * rien n'en passe dans le stockage des médias, et l'effacement de la lecture ne l'emporte pas
	 * (`deleteLocked()`).
	 *
	 * Un justificatif ne donne qu'un emprunt : la lecture qui en porte déjà un est rendue pour mener à cet
	 * emprunt, et celle qui attend encore le sien est rendue pour que la saisie reprenne sur elle. Une lecture
	 * interrompue n'a rien lu du document : elle s'annule, et le justificatif repart en lecture, comme le
	 * document qu'on envoie de nouveau dans `deposit()`. Seule une lecture neuve se refuse.
	 */
	public static function depositFromProof(\structure\Structure $eStructure, \proof\Proof $eProof): Reading {

		$eProof->expects(['id', 'fileName', 'files', 'type']);

		self::deleteAbandoned();

		if($eStructure->acceptRealService() === FALSE) {
			Reading::fail('documentRealService');
			return new Reading();
		}

		if($eStructure->acceptRealAccounting() === FALSE) {
			Reading::fail('documentTest');
			return new Reading();
		}

		// Le document se lit hors du verrou, qui ne tient que la relecture et l'écriture
		$pages = self::countProofPages($eProof);

		Reading::model()->beginTransaction();

			// Deux envois du même justificatif se sérialisent sur sa ligne, et ses lectures se relisent en lecture
			// verrouillante : sous REPEATABLE READ, seule celle-ci voit la lecture que l'autre envoi vient de valider
			\proof\Proof::model()
				->select('id')
				->whereId($eProof)
				->option('for-update')
				->get();

			$eReadingLoan = new Reading();
			$eReadingWaiting = new Reading();
			$cReadingInterrupted = new \Collection();

			foreach(self::getByProofLocked($eProof) as $eReadingProof) {

				if($eReadingProof['loan']->notEmpty()) {
					if($eReadingLoan->empty()) {
						$eReadingLoan = $eReadingProof;
					}
				} else if($eReadingProof->isInterrupted()) {
					$cReadingInterrupted[$eReadingProof['id']] = $eReadingProof;
				} else if($eReadingWaiting->empty() and $eReadingProof->acceptCreateLoan()) {
					$eReadingWaiting = $eReadingProof;
				}

			}

			if($eReadingLoan->notEmpty()) {
				Reading::model()->commit();
				return $eReadingLoan;
			}

			if($eReadingWaiting->notEmpty()) {
				Reading::model()->commit();
				return $eReadingWaiting;
			}

			// Un refus n'a rien écrit, et rollBack() remettrait à zéro la pile des transactions, celle d'un
			// appelant comprise : commit() ne fait que relâcher le verrou
			if(self::acceptCreateFromProof($eProof, $pages) === FALSE) {
				Reading::model()->commit();
				return new Reading();
			}

			foreach($cReadingInterrupted as $eReadingInterrupted) {
				self::cancel($eReadingInterrupted);
			}

			// Comme dans `deposit()`, sans lecture déclarée le justificatif naît interrompu plutôt qu'en file
			$isRead = ReaderLib::exists();

			$eReading = new Reading([
				'loan' => new Loan(),
				'purpose' => Reading::CREATE,
				'filename' => $eProof['fileName'],
				'hash' => NULL,
				'proof' => $eProof,
				'status' => $isRead ? Reading::PROCESSING : Reading::INTERRUPTED,
				'values' => [],
			]);

			self::create($eReading);

			if($isRead) {
				\queue\QueueLib::push($eStructure['id'], ReadLib::TREAT, $eReading['id']);
			}

		Reading::model()->commit();

		return $eReading;

	}

	/** Les refus d'une lecture neuve, chacun posé en échec : le plafond des lectures en cours, puis le document. */
	private static function acceptCreateFromProof(\proof\Proof $eProof, ?int $pages): bool {

		// Le plafond de `deposit()`, qui borne un volume de lectures facturées
		if(self::countProcessing() >= LoanSetting::READING_MAX) {
			Reading::fail('documentProcessing');
			return FALSE;
		}

		if($pages === NULL) {
			Reading::fail('documentUnreadable', [$eProof['fileName']]);
			return FALSE;
		}

		if($pages > LoanSetting::DOCUMENT_PAGES_MAX) {
			Reading::fail('documentPages', [$eProof['fileName']]);
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les lectures d'un justificatif, la plus récente d'abord, lues sous verrou dans la transaction de
	 * `depositFromProof()`. Une lecture annulée n'en est pas une.
	 */
	private static function getByProofLocked(\proof\Proof $eProof): \Collection {

		return Reading::model()
			->select(['id', 'loan', 'purpose', 'status', 'createdAt'])
			->whereProof($eProof)
			->whereStatus('!=', Reading::CANCELLED)
			->sort(['id' => SORT_DESC])
			->option('for-update')
			->getCollection();

	}

	/**
	 * Les pages du justificatif : celles du PDF, ou une par photo, chacune devenant une page du PDF que lit
	 * l'OCR (`getPdf()`). NULL quand le justificatif n'a plus de fichier à lire.
	 */
	private static function countProofPages(\proof\Proof $eProof): ?int {

		if($eProof['type'] !== \proof\Proof::PDF) {
			return $eProof['files'];
		}

		$pdf = self::getProofPdf($eProof);

		if($pdf === NULL) {
			return NULL;
		}

		$file = tempnam(sys_get_temp_dir(), 'loan-reading');

		try {
			file_put_contents($file, $pdf);
			return \bank\ImportLib::countPages($file);
		} finally {
			unlink($file);
		}

	}

	/** Une lecture que la file a perdue ne compte plus (`Reading::isStalled()`). */
	public static function countProcessing(): int {

		return Reading::model()
			->whereStatus(Reading::PROCESSING)
			->whereCreatedAt('>=', Reading::getStalledBefore())
			->count();

	}

	/** Le contenu du document, ou NULL quand la lecture n'en a pas ou que le stockage l'a perdu. */
	public static function getContent(Reading $eReading): ?string {

		$eReading->expects(['hash']);

		if($eReading['hash'] === NULL) {
			return NULL;
		}

		$path = \storage\DriverLib::directory().'/'.new \media\LoanDocumentUi()->getBasenameByHash($eReading['hash']);

		if(is_file($path) === FALSE) {
			return NULL;
		}

		return file_get_contents($path);

	}

	/**
	 * Le PDF que lit l'OCR : le document déposé, ou le justificatif dont la lecture part. La route `pdf` de la
	 * lecture ne sert que le premier (`getContent()`) : un justificatif se montre depuis les justificatifs, qui
	 * contrôlent le droit de le voir. NULL quand le document n'est plus là.
	 */
	public static function getPdf(Reading $eReading): ?string {

		$eReading->expects(['hash', 'proof']);

		if($eReading['hash'] !== NULL or $eReading['proof']->empty()) {
			return self::getContent($eReading);
		}

		$eProof = \proof\ProofLib::getById($eReading['proof'], ['id', 'type', 'files']);

		return $eProof->empty() ? NULL : self::getProofPdf($eProof);

	}

	/**
	 * Un justificatif est un PDF ou une suite de photos, que l'OCR de la lecture d'un emprunt ne lit pas : elles
	 * s'assemblent en un PDF d'une page par photo (`\proof\FileLib::writePdf()`).
	 */
	private static function getProofPdf(\proof\Proof $eProof): ?string {

		$cFile = \proof\FileLib::getByProof($eProof)->find(fn($eFile) => $eFile['hash'] !== NULL);

		if($cFile->empty()) {
			return NULL;
		}

		if($eProof['type'] === \proof\Proof::PDF) {
			return \proof\FileLib::getContent($cFile->first());
		}

		$file = tempnam(sys_get_temp_dir(), 'loan-reading');

		try {
			\proof\FileLib::writePdf($cFile, $file);
			return file_get_contents($file);
		} finally {
			unlink($file);
		}

	}

	/**
	 * Le contrat que garde l'emprunt, que sa fiche propose d'ouvrir, dans le stockage des médias ou dans les
	 * justificatifs. Le document d'un recalage se montre sur sa ligne du tableau, pas à la place du contrat.
	 */
	public static function getByLoan(Loan $eLoan): Reading {

		return Reading::model()
			->select(Reading::getSelection())
			->whereLoan($eLoan)
			->wherePurpose(Reading::CREATE)
			->or(
				fn() => $this->whereHash('!=', NULL),
				fn() => $this->whereProof('!=', NULL),
			)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * L'emprunt créé ou recalé depuis chacun des justificatifs, indexé par justificatif. Un justificatif qui a
	 * servi plusieurs fois mène à sa lecture la plus récente.
	 */
	public static function getLoansByProofs(\Collection $cProof): \Collection {

		$cLoan = new \Collection();

		if($cProof->empty()) {
			return $cLoan;
		}

		$cReading = Reading::model()
			->select([
				'proof',
				'loan' => ['name']
			])
			->whereProof('IN', $cProof)
			->whereLoan('!=', NULL)
			->sort(['id' => SORT_DESC])
			->getCollection();

		foreach($cReading as $eReading) {

			if($cLoan->offsetExists($eReading['proof']['id']) === FALSE) {
				$cLoan[$eReading['proof']['id']] = $eReading['loan'];
			}

		}

		return $cLoan;

	}

	/**
	 * Rattache la lecture à l'emprunt qui vient d'être créé ou recalé depuis elle. La condition porte sur la
	 * ligne elle-même : une lecture annulée, remplacée ou rattachée entre-temps depuis un autre onglet n'est
	 * pas prise, et l'emprunt se crée ou se recale sans elle. Une lecture que la file a perdue se rattache
	 * comme une lecture interrompue, tant qu'elle n'a pas fini entre-temps. Rend FALSE pour une lecture prise
	 * ailleurs.
	 */
	public static function attach(Reading $eReading, Loan $eLoan): bool {

		$eReading->expects(['purpose']);

		$mReading = Reading::model()
			->whereLoan(NULL)
			->wherePurpose($eReading['purpose']);

		if($eReading->isStalled()) {
			$mReading
				->whereStatus(Reading::PROCESSING)
				->whereCreatedAt('<', Reading::getStalledBefore());
		} else {
			$mReading->whereStatus('IN', [Reading::READ, Reading::UNREADABLE, Reading::INTERRUPTED]);
		}

		return ($mReading->update($eReading, ['loan' => $eLoan]) === 1);

	}

	/**
	 * Le document d'une lecture rattachée rejoint les justificatifs, au dossier Emprunts, quand la structure
	 * les tient (`LoanSetting::acceptProof()`). Il n'y est pas lu : un contrat n'a ni montant ni TVA à relever.
	 * Le même fichier déjà déposé dans les justificatifs n'est pas dupliqué : la lecture s'y rattache, et il
	 * garde le dossier où l'utilisateur l'a rangé. Le fichier quitte ensuite le stockage des médias, une fois
	 * la transaction de l'appelant validée (`\media\LoanDocumentLib::deleteFiles()`).
	 *
	 * Une lecture partie d'un justificatif n'a pas de fichier dans les médias : il n'y a rien à faire passer.
	 *
	 * Appelée en dernier dans la transaction : `ProofLib::create()` écrit le fichier sur le stockage, et une
	 * annulation venue après laisserait ce fichier sans sa ligne.
	 */
	public static function storeProof(Reading $eReading): void {

		$eReading->expects(['filename', 'hash']);

		if(LoanSetting::acceptProof(\structure\Structure::getConnected()) === FALSE) {
			return;
		}

		$content = self::getContent($eReading);

		if($content === NULL) {
			return;
		}

		// La recherche « fichier existant ou neuf » de `ResultAllocationLib::prepareProofFile()` : l'empreinte
		// se lit sur le contenu que le contrôle a rendu, un PDF étant recompressé avant d'être stocké
		$l = new \PropertyList('create', 'attach');

		$fw = new \FailWatch();

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => $content], $l);

		$fw->validate();

		$eFileExisting = \proof\FileLib::getByContent($eFile['content']);

		if($eFileExisting->notEmpty() and $eFileExisting['hash'] !== NULL) {

			$eProof = $eFileExisting['proof'];

		} else {

			$fw = new \FailWatch();

			$eProof = new \proof\Proof([
				'eStructure' => \structure\Structure::getConnected(),
			]);
			$eProof->build(\proof\ProofLib::getPropertiesCreate(), [
				'fileName' => $eReading['filename'],
				'folder' => \proof\Proof::LOAN,
			], new \PropertyList('create'));

			$fw->validate();

			// Un fichier effacé à la fin de sa conservation est rendu à son justificatif, qui devient `$eProof`
			\proof\ProofLib::create($eProof, $eFile, read: FALSE);

		}

		$hash = $eReading['hash'];

		$eReading['proof'] = $eProof;
		$eReading['hash'] = NULL;

		self::update($eReading, ['proof', 'hash']);

		new \media\LoanDocumentLib()->deleteByHash($hash);

	}

	/** L'abandon d'une lecture qu'aucun emprunt ne garde : elle part avec son fichier. */
	public static function cancel(Reading $eReading): void {

		$eReading->expects(['id', 'loan']);

		if(
			$eReading->acceptCancel() === FALSE or
			self::deleteLocked($eReading, unattached: TRUE) === FALSE
		) {
			throw new \NotExpectedAction('Loan reading #'.$eReading['id'].' is attached to a loan');
		}

	}

	/**
	 * Les lectures qu'aucun emprunt n'a rattachées depuis `LoanSetting::READING_ABANDONED`, panneau fermé sans
	 * créer l'emprunt ni annuler, et celles que la file a perdues (`Reading::isStalled()`). Rien ne les efface à
	 * heure fixe : le nettoyage se fait au dépôt suivant de la même structure, et une structure qui ne dépose
	 * plus rien garde la ligne et son fichier, que seule la fiche de l'emprunt aurait pu citer.
	 */
	public static function deleteAbandoned(): void {

		$cReading = Reading::model()
			->select('id')
			->whereLoan(NULL)
			->or(
				fn() => $this->whereCreatedAt('<', date('Y-m-d H:i:s', \Clock::timestamp() - LoanSetting::READING_ABANDONED)),
				fn() => $this
					->whereStatus(Reading::PROCESSING)
					->whereCreatedAt('<', Reading::getStalledBefore()),
			)
			->getCollection();

		foreach($cReading as $eReading) {
			self::deleteLocked($eReading, unattached: TRUE);
		}

	}

	public static function deleteByLoan(Loan $eLoan): void {

		$cReading = Reading::model()
			->select('id')
			->whereLoan($eLoan)
			->getCollection();

		foreach($cReading as $eReading) {
			self::delete($eReading);
		}

	}

	public static function delete(Reading $e): void {
		self::deleteLocked($e, unattached: FALSE);
	}

	/**
	 * `$unattached` réserve l'effacement à une lecture qu'aucun emprunt ne garde. Cette garde a été lue avant
	 * la transaction, par la page ou la liste des abandonnées : elle se relit ici sous verrou, un `attach()`
	 * validé entre-temps emportant sinon le document d'un emprunt créé. Rend FALSE quand un emprunt la garde.
	 *
	 * Le fichier quitte le disque une fois la transaction validée : effacé avant, il manquerait à une
	 * lecture que l'annulation de la transaction aurait gardée. Un document passé aux justificatifs y reste :
	 * la lecture n'a plus de `hash`, et le justificatif ne part qu'avec son propre geste.
	 */
	private static function deleteLocked(Reading $e, bool $unattached): bool {

		$e->expects(['id']);

		Reading::model()->beginTransaction();

			$eReadingLocked = Reading::model()
				->select(['loan', 'hash'])
				->whereId($e)
				->getForUpdate();

			if($unattached and $eReadingLocked->notEmpty() and $eReadingLocked['loan']->notEmpty()) {
				Reading::model()->commit();
				return FALSE;
			}

			if($eReadingLocked->notEmpty()) {

				parent::delete($e);

				if($eReadingLocked['hash'] !== NULL) {
					new \media\LoanDocumentLib()->deleteByHash($eReadingLocked['hash']);
				}

			}

		Reading::model()->commit();

		\media\LoanDocumentLib::deleteFiles();

		return TRUE;

	}

}
?>
