<?php
namespace external;

class DocumentLib extends DocumentCrud {

	use \Notifiable;

	// Les états d'un document déposé et pas encore importé, ni abandonné
	const WAITING = [Document::READING, Document::UNREADABLE, Document::FAILED, Document::READ, Document::REFUSED];

	/**
	 * Le dépôt ne demande rien d'autre que les fichiers : le client se choisit sur l'écran de
	 * vérification, pour tout document (R-47, R-48).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return [];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['customer', 'date'];
	}

	public static function update(Document $e, array $properties): void {

		if(
			in_array('date', $properties) and
			in_array('dateDeduced', $properties) === FALSE
		) {
			$e['dateDeduced'] = FALSE;
			$properties[] = 'dateDeduced';
		}

		if(in_array('customer', $properties) === FALSE) {
			parent::update($e, $properties);
			return;
		}

		Document::model()->beginTransaction();

			parent::update($e, $properties);

			$cLine = Line::model()
				->select('id')
				->whereDocument($e)
				->whereUnitPrice('!=', NULL)
				->getCollection();

			foreach($cLine as $eLine) {
				$eLine['unitPrice'] = NULL;
				LineLib::update($eLine, ['unitPrice']);
			}

		Document::model()->commit();

		// Le tiers comptable naît avec le client professionnel confirmé : c'est lui que le justificatif de la
		// vente et l'opération bancaire du règlement doivent retrouver
		if(
			$e['customer']->notEmpty() and
			$e['customer']['type'] === \selling\Customer::PRO and
			\structure\Structure::getConnected()->hasAccounting()
		) {
			self::notify('customerConfirmed', $e['customer']);
		}

	}

	/**
	 * Les documents de la fiche absorbée suivent la fusion, importés compris : `getDuplicate()` cherche le
	 * doublon d'une commande ou d'un document sans numéro parmi les documents importés au même client, et
	 * la vente d'un document importé a déjà suivi la fusion. La base de la structure est ouverte par la
	 * fusion, avant sa transaction (`CustomerMergeLib::merge()`).
	 *
	 * Le prix unitaire saisi sur une ligne d'un document en attente est dans la base de prix du client, HT
	 * pour un professionnel : `update()` l'efface à tout changement de client. La fusion garde le type de la
	 * fiche conservée, donc le prix n'est effacé que si les deux types diffèrent, et reste saisi sinon.
	 * L'écriture des documents est de masse : un document ne porte rien d'autre qui dépende de son client.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerMerged, \selling\Customer $eCustomerKept): void {

		$eCustomerMerged->expects(['type']);
		$eCustomerKept->expects(['type']);

		Document::model()->beginTransaction();

			if($eCustomerMerged['type'] !== $eCustomerKept['type']) {

				$cLine = Line::model()
					->select('id')
					->whereDocument('IN', new DocumentModel()
						->select('id')
						->whereCustomer($eCustomerMerged)
						->whereStatus('IN', self::WAITING)
						->getSql())
					->whereUnitPrice('!=', NULL)
					->getCollection();

				foreach($cLine as $eLine) {
					$eLine['unitPrice'] = NULL;
					LineLib::update($eLine, ['unitPrice']);
				}

			}

			Document::model()
				->whereCustomer($eCustomerMerged)
				->update([
					'customer' => $eCustomerKept
				]);

		Document::model()->commit();

	}

	/**
	 * Dépose un ticket et ses photos, puis confie la lecture à la file (R-05). `$cFile` vient de
	 * `FileLib::build()` : une à huit photos dans l'ordre du ticket, ou un seul PDF (R-02).
	 *
	 * Déposé de nouveau (E-c), il remplace `$eDocumentReplaced`, abandonné dans la même transaction. Les
	 * photos de l'ancien ticket que l'on a gardées (`$keep`, leurs ids) passent en tête du nouveau
	 * (« Ajouter une photo ») : relues sur ce seul ticket et sous son verrou, recopiées parce qu'une
	 * photo n'appartient qu'à un document, et comptées avec les nouvelles dans les plafonds. Les fichiers
	 * du ticket remplacé, médias compris, sont supprimés sans attendre le ménage d'un an (décidé le
	 * 2026-10-11).
	 */
	public static function create(Document $e, \Collection $cFile = new \Collection(), Document $eDocumentReplaced = new Document(), array $keep = []): void {

		Document::model()->beginTransaction();

		// Rien n'est encore écrit quand un refus tombe : la transaction se ferme sans `rollBack()`, qui
		// viderait celle de l'appelant
		if($eDocumentReplaced->notEmpty()) {

			$eDocumentReplaced = Document::model()
				->select(['id', 'status', 'sheet'])
				->whereId($eDocumentReplaced['id'])
				->getForUpdate();

			if($eDocumentReplaced->empty() or $eDocumentReplaced->acceptAbandon() === FALSE) {
				Document::model()->commit();
				Document::fail('status');
				return;
			}

			$cFile = self::getFilesKept($eDocumentReplaced, $keep)->mergeCollection($cFile);

		}

		if($cFile->empty() or $cFile->count() > ExternalSetting::FILES_MAX) {
			Document::model()->commit();
			Document::fail('files.count');
			return;
		}

		if(
			$cFile->count() > 1 and
			$cFile->find(fn(File $eFile) => $eFile->isPhoto() === FALSE)->notEmpty()
		) {
			Document::model()->commit();
			Document::fail('files.pdf');
			return;
		}

		$position = 0;

		foreach($cFile as $eFile) {
			$eFile['position'] = $position++;
		}

		if($eDocumentReplaced->notEmpty()) {
			self::writeAbandon($eDocumentReplaced);
			FileLib::deleteByDocumentReplaced($eDocumentReplaced);
		}

		$e['status'] = Document::READING;

		parent::create($e);

		FileLib::createCollection($e, $cFile);

		\queue\QueueLib::push(\structure\Structure::getConnected()['id'], ReadLib::TREAT, $e['id']);

		Document::model()->commit();

		// Après la transaction la plus haute : `createFromProof()` appelle `create()` sous le verrou de son justificatif,
		// et un registre écrit dedans y prendrait ses verrous, son interblocage annulant le document qu'il ne doit pas
		// annuler (`ExternalRegisterLib::synchronizeDocument()`)
		Document::model()->afterCommit(NULL, function() use($e, $eDocumentReplaced) {

			\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $e['id']);

			if($eDocumentReplaced->notEmpty()) {
				\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $eDocumentReplaced['id']);
			}

			\media\ExternalFileLib::deleteFiles();

		});

	}

	/**
	 * Crée le document d'une vente depuis un justificatif (« Créer la vente » de sa fiche), avec une copie de ses
	 * fichiers, puisqu'un fichier n'appartient qu'à un document. Deux envois du même justificatif se sérialisent sur
	 * sa ligne : le second trouve le document du premier et le rend, sans en créer un autre ni payer une seconde
	 * lecture. Le document se relit en lecture verrouillante, la seule qui voie, sous REPEATABLE READ, ce que l'autre
	 * envoi vient de valider. Chaque contenu repasse par `FileLib::build()`, qui relit son type comme à un dépôt, et
	 * `create()` applique les plafonds du dépôt. Un fichier que le stockage ne rend plus refuse la création.
	 */
	public static function createFromProof(\proof\Proof $eProof): Document {

		$eProof->expects(['id']);

		Document::model()->beginTransaction();

			\proof\Proof::model()
				->select('id')
				->whereId($eProof)
				->option('for-update')
				->get();

			$eDocumentExisting = Document::model()
				->select('id')
				->whereProof($eProof)
				->whereStatus('!=', Document::ABANDONED)
				->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
				->option('for-update')
				->get();

			// Rien n'est encore écrit quand on rend ou qu'on refuse : la transaction se ferme sans `rollBack()`, qui
			// viderait celle de l'appelant
			if($eDocumentExisting->notEmpty()) {
				Document::model()->commit();
				return $eDocumentExisting;
			}

			$fw = new \FailWatch();

			$cFile = new \Collection();

			foreach(\proof\FileLib::getByProof($eProof) as $eFileProof) {

				$content = \proof\FileLib::getContent($eFileProof);

				if($content === NULL) {
					Document::model()->commit();
					Document::fail('proofContent');
					return new Document();
				}

				$cFile[] = FileLib::build($content, $cFile->count());

			}

			if($fw->ok() === FALSE) {
				Document::model()->commit();
				return new Document();
			}

			$eDocument = new Document([
				'proof' => $eProof,
			]);

			self::create($eDocument, $cFile);

		Document::model()->commit();

		return $eDocument->offsetExists('id') ? $eDocument : new Document();

	}

	/**
	 * Les photos gardées du ticket remplacé, recopiées en photos neuves avant que les originales soient
	 * supprimées avec lui. Un id posté qui n'est pas une photo de ce ticket est ignoré.
	 */
	private static function getFilesKept(Document $eDocumentReplaced, array $keep): \Collection {

		$cFileKept = new \Collection();

		foreach(FileLib::getByDocument($eDocumentReplaced, withContent: TRUE) as $eFile) {

			if(in_array($eFile['id'], $keep, TRUE)) {
				$cFileKept[] = new File($eFile->extracts(['type', 'content']));
			}

		}

		return $cFileKept;

	}

	/**
	 * Retire un ticket sans rien créer (R-34) : ses lignes sont effacées, il peut être redéposé. Ses
	 * fichiers restent, comme tout fichier déposé, jusqu'au ménage d'un an après le dépôt (`clean()`).
	 * Le ticket abandonné reste pour qu'une tâche de lecture encore en file le trouve et s'arrête.
	 */
	public static function abandon(Document $e): void {

		self::writeAbandon($e);

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $e['id']);

	}

	private static function writeAbandon(Document $e): void {

		$e->expects(['id', 'status', 'sheet']);

		if($e->acceptAbandon() === FALSE) {
			throw new \UnsupportedException();
		}

		Document::model()->beginTransaction();

		// Un import du même ticket a pu passer entre la lecture de l'appelant et ce geste : relu sous
		// verrou, le ticket importé entre-temps n'est pas défait, sans quoi il pourrait s'importer deux fois (R-12)
		$eDocumentLocked = Document::model()
			->select(['status', 'sheet'])
			->whereId($e['id'])
			->getForUpdate();

		// Rien n'est encore écrit : la transaction se ferme sans `rollBack()`, qui viderait celle de l'appelant
		if($eDocumentLocked->acceptAbandon() === FALSE) {
			Document::model()->commit();
			throw new \UnsupportedException();
		}

		$e['status'] = Document::ABANDONED;

		self::update($e, ['status']);

		LineLib::deleteByDocument($e);

		// Abandonnée, une feuille AmapJ emporte la vente de ses adhérents
		self::abandonMembers($e);

		Document::model()->commit();

	}

	/**
	 * La vente d'un adhérent d'une feuille AmapJ, écrite par la lecture de la feuille (`ReadLib`) : ni
	 * fichier ni lecture en file, la feuille porte les deux.
	 */
	public static function createMember(Document $e): void {

		$e->expects(['sheet']);

		$e['status'] = Document::READING;

		parent::create($e);

	}

	// Les adhérents encore à importer d'une feuille importée ou abandonnée, abandonnés avec elle
	public static function abandonMembers(Document $eDocumentSheet): void {

		$cDocumentMember = Document::model()
			->select('id')
			->whereSheet($eDocumentSheet)
			->whereStatus(Document::READ)
			->getCollection();

		if($cDocumentMember->empty()) {
			return;
		}

		LineLib::deleteByDocuments($cDocumentMember);

		Document::model()
			->whereId('IN', $cDocumentMember)
			->update(['status' => Document::ABANDONED]);

	}

	/**
	 * « Oui, c'est ma structure » (v1, CL-83) : l'émetteur que la lecture ne reconnaissait pas est
	 * confirmé, et la facture peut s'importer. Relu sous verrou comme `refuseSeller()` : une facture
	 * refusée depuis un autre écran resté ouvert ne se confirme plus.
	 */
	public static function confirmSeller(Document $e): void {

		$e->expects(['id', 'status', 'sellerConfirmed']);

		if($e->acceptSeller() === FALSE) {
			throw new \UnsupportedException();
		}

		Document::model()->beginTransaction();

		$eDocumentLocked = Document::model()
			->select(['status', 'sellerConfirmed'])
			->whereId($e['id'])
			->getForUpdate();

		// Rien n'est encore écrit : la transaction se ferme sans `rollBack()`, qui viderait celle de l'appelant
		if($eDocumentLocked->acceptSeller() === FALSE) {
			Document::model()->commit();
			throw new \UnsupportedException();
		}

		$e['sellerConfirmed'] = TRUE;

		self::update($e, ['sellerConfirmed']);

		Document::model()->commit();

	}

	public static function confirmDate(Document $e): void {

		$e->expects(['id', 'status', 'dateDeduced']);

		if($e->acceptConfirmDate() === FALSE) {
			throw new \UnsupportedException();
		}

		Document::model()->beginTransaction();

		$eDocumentLocked = Document::model()
			->select(['status', 'dateDeduced'])
			->whereId($e['id'])
			->getForUpdate();

		if($eDocumentLocked->acceptConfirmDate() === FALSE) {
			Document::model()->commit();
			throw new \UnsupportedException();
		}

		$e['dateDeduced'] = FALSE;

		self::update($e, ['dateDeduced']);

		Document::model()->commit();

	}

	/**
	 * « C'est une seule vente » : le document refusé pour plusieurs ventes repart en lecture, et la
	 * relecture le tient pour une vente (`ReadLib::treatByTask()`). Un refus n'a gardé ni lecture ni
	 * ligne, d'où un appel de modèle de plus, facturé. Relu sous verrou : un second clic trouve le
	 * document en lecture et ne pousse pas une seconde lecture.
	 */
	public static function rereadAsSingle(Document $e): void {

		$e->expects(['id', 'status', 'refusal']);

		if($e->acceptRereadAsSingle() === FALSE) {
			throw new \UnsupportedException();
		}

		Document::model()->beginTransaction();

		$eDocumentLocked = Document::model()
			->select(['status', 'refusal'])
			->whereId($e['id'])
			->getForUpdate();

		// Rien n'est encore écrit : la transaction se ferme sans `rollBack()`, qui viderait celle de l'appelant
		if($eDocumentLocked->acceptRereadAsSingle() === FALSE) {
			Document::model()->commit();
			throw new \UnsupportedException();
		}

		$e->merge([
			'status' => Document::READING,
			'refusal' => NULL,
		]);

		self::update($e, ['status', 'refusal']);

		\queue\QueueLib::push(\structure\Structure::getConnected()['id'], ReadLib::TREAT, $e['id'], ['single' => TRUE]);

		Document::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $e['id']);

	}

	/**
	 * « Non, c'est un achat » (r1b, CL-83) : la facture est refusée comme une facture d'achat, et
	 * `sellerConfirmed` reste à FALSE, ce qui distingue ce refus déclaré de celui que la lecture pose
	 * d'elle-même (r1). Comme `abandon()`, relu sous verrou : un import passé entre la lecture de
	 * l'appelant et ce geste n'est pas défait, et les lignes s'effacent puisque rien ne s'importera.
	 */
	public static function refuseSeller(Document $e): void {

		$e->expects(['id', 'status', 'sellerConfirmed']);

		if($e->acceptSeller() === FALSE) {
			throw new \UnsupportedException();
		}

		Document::model()->beginTransaction();

		$eDocumentLocked = Document::model()
			->select(['status', 'sellerConfirmed'])
			->whereId($e['id'])
			->getForUpdate();

		// Rien n'est encore écrit : la transaction se ferme sans `rollBack()`, qui viderait celle de l'appelant
		if($eDocumentLocked->acceptSeller() === FALSE) {
			Document::model()->commit();
			throw new \UnsupportedException();
		}

		$e->merge([
			'status' => Document::REFUSED,
			'refusal' => Document::PURCHASE,
		]);

		self::update($e, ['status', 'refusal']);

		LineLib::deleteByDocument($e);

		Document::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $e['id']);

	}

	/**
	 * Pré-remplit « Ajouter un client » (v6, R-47) de ce que la facture imprime de son client : un
	 * client professionnel, son nom, son adresse de facturation, son numéro de TVA et son e-mail. Le
	 * SIRET ne se pré-remplit que sur quatorze chiffres (`ReadLib::getParty()`) ; quand la facture
	 * n'imprime que le SIREN, `sirenPrinted` le porte, pour que le formulaire dise pourquoi le champ
	 * reste vide. Rien n'est écrit : le client se crée par le formulaire, et `build()`.
	 */
	public static function fillCustomer(Document $e, \selling\Customer $eCustomer): void {

		$e->expects(['buyer']);

		$eCustomer['type'] = \selling\Customer::PRO;
		$eCustomer['sirenPrinted'] = NULL;

		if($e['buyer'] === NULL) {
			return;
		}

		// Un acheteur sans aucun identifiant d'entreprise est un particulier, comme le client d'une boutique en ligne
		if($e['buyer']['siret'] === NULL and $e['buyer']['siren'] === NULL and $e['buyer']['vat'] === NULL) {
			$eCustomer['type'] = \selling\Customer::PRIVATE;
		}

		// Les champs des deux catégories sont remplis : changer de catégorie dans le formulaire ne fait rien ressaisir.
		// Le nom imprimé ne dit pas où finit le prénom, il va en entier dans le nom.
		// Un particulier n'a pas d'adresse de facturation à la création, l'adresse imprimée est aussi celle de livraison.
		$eCustomer->merge([
			'commercialName' => $e['buyer']['name'],
			'lastName' => $e['buyer']['name'],
			'email' => $e['buyer']['email'],
			'deliveryStreet1' => $e['buyer']['address'],
			'deliveryPostcode' => $e['buyer']['postcode'],
			'deliveryCity' => $e['buyer']['city'],
			'siret' => $e['buyer']['siret'],
			'vatNumber' => $e['buyer']['vat'],
			'sirenPrinted' => ($e['buyer']['siret'] === NULL) ? $e['buyer']['siren'] : NULL,
		]);

		// L'adresse de facturation reste vide pour un particulier, et « Même adresse que la livraison » cochée s'il passe en professionnel
		if($eCustomer['type'] === \selling\Customer::PRO) {
			$eCustomer->merge([
				'invoiceStreet1' => $e['buyer']['address'],
				'invoicePostcode' => $e['buyer']['postcode'],
				'invoiceCity' => $e['buyer']['city'],
			]);
		}

	}

	/**
	 * Les documents d'un client qui attendent leur import, ceux des adhérents d'une feuille compris : la fusion
	 * les annonce quand il y en a (`CustomerMergeUi::mergeCompose()`), puisqu'elle les reprend tous.
	 */
	public static function countWaitingByCustomer(\selling\Customer $eCustomer): int {

		return Document::model()
			->whereCustomer($eCustomer)
			->whereStatus('IN', self::WAITING)
			->count();

	}

	// Le compte que porte le lien de la liste des ventes, sans rien lire de ce que la page des ventes à importer montre
	public static function countWaiting(): int {

		return Document::model()
			->whereStatus('IN', self::WAITING)
			->whereSheet(NULL)
			->count();

	}

	/**
	 * Les tickets déposés et pas encore importés, qui attendent sur la page des ventes à importer :
	 * en lecture, illisibles, interrompus, refusés ou lus, du plus récent au plus ancien. Un ticket lu reçoit de quoi dire son
	 * état comme sur sa fiche (`fillRead()`), « Incomplet », « Déjà importé » ou « À paramétrer » plutôt
	 * qu'« À importer », qui ne reste qu'au document dont l'import n'attend plus que son bouton.
	 * Les tickets en attente sont peu nombreux : les lectures par ticket lu restent bornées.
	 */
	public static function getWaiting(\structure\Structure $eStructure): \Collection {

		$cDocument = Document::model()
			->select(Document::getSelection())
			->whereStatus('IN', self::WAITING)
			// La vente d'un adhérent attend sur sa feuille
			->whereSheet(NULL)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		self::fillStates($eStructure, $cDocument);

		return $cDocument;

	}

	/**
	 * Le document créé depuis chaque justificatif (« Créer la vente » de sa fiche), indexé par l'id du justificatif :
	 * le plus récent qui n'est pas abandonné, puisqu'un document abandonné rend au justificatif son bouton. Chacun
	 * reçoit ce que lisent `DocumentUi::getName()`, `getState()` et `url()`, et l'auteur que nomme l'historique du
	 * justificatif. La structure est celle de la base connectée, où vivent les justificatifs comme les documents.
	 */
	public static function getByProofs(\Collection $cProof): \Collection {

		if($cProof->empty()) {
			return new \Collection();
		}

		$cDocumentByProof = new \Collection();

		$cDocument = Document::model()
			->select(Document::getSelection() + [
				'createdBy' => ['firstName', 'lastName'],
			])
			->whereProof('IN', $cProof)
			->whereStatus('!=', Document::ABANDONED)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		foreach($cDocument as $eDocument) {

			if($cDocumentByProof->offsetExists($eDocument['proof']['id']) === FALSE) {
				$cDocumentByProof[$eDocument['proof']['id']] = $eDocument;
			}

		}

		self::fillStates(\structure\Structure::getConnected(), $cDocumentByProof);

		return $cDocumentByProof;

	}

	/**
	 * Le justificatif d'où le document a été créé, que l'en-tête de sa fiche nomme : seulement pour qui lit la
	 * comptabilité, puisque la fiche s'ouvre à qui lit les ventes. Vide sinon, et pour un document déposé.
	 */
	public static function fillProof(Document $e): void {

		$e->expects(['proof']);

		if(
			$e['proof']->empty() or
			new \proof\Proof()->canRead() === FALSE
		) {
			$e['proof'] = new \proof\Proof();
			return;
		}

		$e['proof'] = \proof\ProofLib::getById($e['proof'], array_merge(['id'], \proof\Proof::getNameSelection()));

	}

	/**
	 * Ce qui dit l'état d'un document comme sur sa fiche : le type d'un refus, et pour un document lu, son client
	 * relu et `fillRead()`. Une lecture de lignes par document lu, ce qui reste borné sur les quelques documents
	 * qu'une page montre à la fois.
	 */
	private static function fillStates(\structure\Structure $eStructure, \Collection $cDocument): void {

		self::fillTyped($eStructure, $cDocument);

		$cCustomer = \selling\CustomerLib::getByIds(
			$cDocument
				->find(fn($e) => ($e['status'] === Document::READ and $e['customer']->notEmpty()))
				->getColumnCollection('customer'),
			index: 'id'
		);

		$cLineByDocument = LineLib::getByDocuments($cDocument->find(fn($e) => $e['status'] === Document::READ, clone: FALSE));

		foreach($cDocument as $eDocument) {

			if($eDocument['status'] === Document::READ) {
				$eDocument['customer'] = ($eDocument['customer']->notEmpty() and $cCustomer->offsetExists($eDocument['customer']['id'])) ?
					$cCustomer[$eDocument['customer']['id']] :
					new \selling\Customer();
				self::fillRead($eDocument, $eStructure, $cLineByDocument[$eDocument['id']]);
			}

		}

	}

	/**
	 * Un refus se nomme d'après le type lu, et seul le registre sait si la lecture en a rendu un : le
	 * document garde le type du dépôt quand elle n'en a pas rendu (R-3). Une ligne absente du registre
	 * vaut un refus sans type, nommé par son dépôt, ce qui n'est jamais faux.
	 */
	public static function fillTyped(\structure\Structure $eStructure, \Collection $cDocument): void {

		$cDocumentRefused = $cDocument->find(fn(Document $eDocument) => $eDocument['status'] === Document::REFUSED, clone: FALSE);

		$typed = \selling\ExternalRegisterLib::getTypedByDocuments($eStructure, $cDocumentRefused);

		foreach($cDocumentRefused as $eDocument) {
			$eDocument['typed'] = in_array($eDocument['id'], $typed, TRUE);
		}

	}

	public static function getStatusByIds(array $ids): \Collection {

		return Document::model()
			->select(['id', 'status'])
			->whereId('IN', $ids)
			->getCollection(index: 'id');

	}

	public static function fillState(Document $e, \structure\Structure $eStructure, \Collection $cLine): void {

		$e['cLine'] = $cLine;
		$e['control'] = self::getControl($e, $e['cLine'], $eStructure);
		$e['eDocumentDuplicate'] = self::getDuplicate($e);

	}

	/**
	 * Ce que la fiche d'un document lu et `DocumentUi::getState()` en lisent : ses lignes, leur contrôle
	 * par les totaux, le document déjà importé dont il serait la copie, le client proposé et, pour un bon
	 * de commande, la vente qu'il donnerait. Le prix habituel de ses articles ne sert qu'à la fiche, qui le
	 * passe (`LineLib::getPricesUsualByDocument()`) : la liste des ventes, qui remplit chaque ticket lu,
	 * n'affiche pas les lignes.
	 */
	public static function fillRead(Document $e, \structure\Structure $eStructure, \Collection $cLine, array $pricesUsual = []): void {

		$e->expects(['customer']);

		SheetLib::fillMode($e);

		self::fillState($e, $eStructure, $cLine);

		$control = $e['control'];

		$e['states'] = LineLib::fillStates($e['cLine'], $control, $control['suggestions'], $pricesUsual);

		if($e->isOrder()) {
			LineLib::fillUnitPrice($eStructure, $e['cLine']);
		}
		$e['eCustomerProposed'] = $e['customer']->empty() ?
			self::getCustomerProposed($eStructure, $e) :
			new \selling\Customer();

		// Un client exonéré se refuse même proposé : c'est le cas du client qu'on vient de créer depuis la
		// facture et que `exempt` n'a pas laissé rattacher, et sa carte dit pourquoi au lieu de le proposer
		$eCustomerVat = $e['customer']->notEmpty() ? $e['customer'] : $e['eCustomerProposed'];

		$e['customerVat'] = (
			$eCustomerVat->empty() or
			$e->isOrder() or
			$e->acceptCustomerVat($eCustomerVat, $control['vat'])
		);

		$e['duplicateConfirmed'] = FALSE;

		// La vente d'un document s'importe livrée, et une vente ne se livre pas sans l'identité légale de sa
		// structure (`SaleLib::updatePreparationStatusCollection()`) : la fiche le dit dès l'ouverture. Un bon de
		// commande s'importe en vente confirmée, que rien ne retient. La fiche nomme ce qui manque
		// (`Structure::getLegalMissing()`, la règle que lit aussi `isLegalInfo()`, juge du refus).
		$e['legalMissing'] = $e->isOrder() ? [] : $eStructure->getLegalMissing();

		$e['eSaleOrder'] = ($e->isOrder() and $e['customer']->notEmpty()) ?
			ImportLib::getSaleOrder($eStructure, $e['customer'], $e['cLine'], $control['suggestions']) :
			new \selling\Sale();

	}

	/**
	 * Le ticket dont la vente est importée, que la vente nomme (R-31). Vide pour toute autre vente.
	 */
	public static function getBySale(\selling\Sale $eSale): Document {

		$eDocument = Document::model()
			->select(Document::getSelection())
			->whereSale($eSale)
			->get();

		if($eDocument->notEmpty()) {
			$eDocument['eFileOriginal'] = FileLib::getOriginal($eDocument);
		}

		return $eDocument;

	}

	/**
	 * Si la vente mène à la page de son document : là où cette page s'ouvre, ou là où elle rend l'écran
	 * fermé de l'abonnement qui propose de reprendre l'offre. La structure est celle de la page, une vente
	 * pouvant s'afficher sans structure connectée.
	 */
	public static function canOpen(\structure\Structure $eStructure): bool {
		return (
			ExternalSetting::acceptStructure($eStructure) or
			$eStructure->acceptFeature(\structure\Structure::FEATURE_BALANCE) === FALSE
		);
	}

	/**
	 * Le document de chaque vente importée d'une liste (R-51), pour son badge et pour l'original que
	 * propose sa roue : une requête par page sur les ventes importées, jamais une jointure, la vente
	 * vivant dans la base commune et le document dans celle de la structure. Une vente importée avant le
	 * lot 3 n'a pas de document et reçoit un élément vide, comme toute autre vente. La base de la
	 * structure n'est connectée que si la liste porte une vente importée.
	 */
	public static function fillSales(\structure\Structure $eStructure, \Collection $cSale): void {

		$cSaleImported = $cSale->find(fn($eSale) => $eSale->isImported());

		if($cSaleImported->empty()) {
			$cDocument = new \Collection();
			$cFileOriginal = new \Collection();
		} else {

			\structure\StructureLib::connectDatabase($eStructure);

			$cDocument = Document::model()
				->select(['id', 'sale', 'type'])
				->whereSale('IN', $cSaleImported)
				->getCollection(index: 'sale');

			$cFileOriginal = FileLib::getOriginals($cDocument);

		}

		foreach($cSale as $eSale) {

			if($cDocument->offsetExists($eSale['id'])) {

				$eDocument = $cDocument[$eSale['id']];
				$eDocument['eFileOriginal'] = $cFileOriginal->offsetExists($eDocument['id']) ? $cFileOriginal[$eDocument['id']] : new File();
				$eDocument['open'] = self::canOpen($eStructure);

				$eSale['eDocument'] = $eDocument;

			} else {
				$eSale['eDocument'] = new Document();
			}

		}

	}

	/**
	 * Le client que la lecture désigne (R-47) : le client actif de la structure dont le SIREN est celui
	 * du client imprimé, sinon celui dont le nom est le nom imprimé, comparé sans casse ni accents par la
	 * collation de la colonne. Proposé à l'écran, jamais posé : l'utilisateur le confirme. Aucun quand
	 * deux clients répondent, la lecture ne sachant pas les départager.
	 */
	public static function getCustomerProposed(\structure\Structure $eStructure, Document $e): \selling\Customer {

		$e->expects(['buyer']);

		$siren = $e['buyer']['siren'] ?? NULL;
		$name = $e['buyer']['name'] ?? NULL;

		$mCustomer = fn() => \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL);

		if($siren !== NULL) {

			$cCustomer = $mCustomer()
				->whereSiret('LIKE', $siren.'%')
				->getCollection(0, 2);

			if($cCustomer->count() === 1) {
				return $cCustomer->first();
			}

		}

		if($name !== NULL) {

			$cCustomer = $mCustomer()
				// `legalName` et `commercialName` sont en collation binaire, `name` non : la collation se pose
				// dans la comparaison, pour que les trois ignorent casse et accents
				->where('m1.name = '.\selling\Customer::model()->format($name).' OR m1.legalName COLLATE utf8mb4_general_ci = '.\selling\Customer::model()->format($name).' OR m1.commercialName COLLATE utf8mb4_general_ci = '.\selling\Customer::model()->format($name))
				->getCollection(0, 2);

			if($cCustomer->count() === 1) {
				return $cCustomer->first();
			}

		}

		return new \selling\Customer();

	}

	/**
	 * Le document déjà importé dont celui-ci est la copie, reconnu par ce qu'il imprime :
	 * - un ticket de balance par son numéro de balance et son numéro de rapport (R-12), parmi les seuls
	 *   rapports : un ticket de caisse porte le numéro du rapport dont il fait partie, et un rapport Z
	 *   déposé après lui en retire la vente au lieu d'en être la copie ;
	 * - une facture par son numéro, unique dans la numérotation de son logiciel (R-50) ;
	 * - un ticket de caisse par son numéro et sa date, une caisse pouvant reprendre sa numérotation
	 *   chaque jour (R-50) ;
	 * - un bon de commande par son client et sa date de livraison, une plateforme ne commandant qu'une
	 *   livraison par jour à un même client (décidé le 2026-10-12).
	 * Sans numéro lisible, un document importé au même client, à la même date de vente et au même total
	 * n'est qu'un doublon probable, rendu avec `probable` à `TRUE` : il s'importe après confirmation.
	 * Un document sans client n'en a pas encore : la question se repose quand il est choisi. Un document
	 * dont la vente a été supprimée ou annulée n'a plus de copie à craindre (`getWithSaleKept()`).
	 */
	public static function getDuplicate(Document $e): Document {

		$e->expects(['id', 'type', 'customer', 'sheet', 'scale', 'report', 'number', 'documentDate', 'date', 'amountIncludingVat']);

		// Un modèle à soi : la requête s'assemble avant les sorties sans doublon possible, qui laisseraient
		// sinon ses conditions sur `Document::model()` pour la requête suivante
		$mDocument = new DocumentModel()
			->select(Document::getSelection())
			->whereStatus(Document::IMPORTED)
			// Une feuille AmapJ importée par adhérent n'a pas de vente à elle : ce sont ses adhérents qui en ont
			->whereSale('!=', NULL)
			->whereId('!=', $e['id']);

		$probable = FALSE;

		if($e['type'] === Document::BALANCE and $e['report'] !== NULL) {

			$mDocument
				->whereType(Document::BALANCE)
				->whereScale($e['scale'])
				->whereReport($e['report']);

		} else if($e['type'] === Document::INVOICE and $e['number'] !== NULL) {

			$mDocument
				->whereType(Document::INVOICE)
				->whereNumber($e['number']);

		} else if($e['type'] === Document::RECEIPT and $e['number'] !== NULL and $e['documentDate'] !== NULL) {

			$mDocument
				->whereType(Document::RECEIPT)
				->whereNumber($e['number'])
				->whereDocumentDate($e['documentDate']);

		} else if($e->isOrder()) {

			if($e['customer']->empty() or $e['date'] === NULL) {
				return new Document();
			}

			$mDocument
				->whereType($e['type'])
				->whereCustomer($e['customer'])
				->whereDate($e['date']);

		} else {

			if($e['customer']->empty() or $e['date'] === NULL or $e['amountIncludingVat'] === NULL) {
				return new Document();
			}

			$mDocument
				->whereCustomer($e['customer'])
				->whereDate($e['date'])
				->whereAmountIncludingVat($e['amountIncludingVat']);

			$probable = TRUE;

		}

		$cDocument = $mDocument->getCollection(index: 'id');

		// L'adhérent d'une feuille AmapJ n'est en double que de sa vente née d'une feuille de la même AMAP
		if($e->isOrder() and $e['sheet']->notEmpty()) {
			$cDocument = SheetLib::getMembersSame(self::getById($e['sheet']['id'], ['id', 'buyer']), $cDocument);
		}

		$eDocument = self::getWithSaleKept($cDocument)->first() ?? new Document();

		if($eDocument->notEmpty()) {
			$eDocument['probable'] = $probable;
		}

		return $eDocument;

	}

	/**
	 * Les documents importés dont la vente compte encore : ni supprimée, ni annulée. Une vente disparue
	 * ne compte plus nulle part, et le document qui l'a créée ne retient plus rien, ni comme doublon, ni
	 * comme rapport Z de la période, ni comme ticket à retirer (A3). Chaque document gardé porte sa
	 * vente lue avec `$properties`, dans la base commune, en une requête.
	 */
	private static function getWithSaleKept(\Collection $cDocument, array $properties = ['id', 'preparationStatus']): \Collection {

		if($cDocument->empty()) {
			return $cDocument;
		}

		$cSale = \selling\SaleLib::getByIds($cDocument->getColumnCollection('sale')->getIds(), $properties, index: 'id');

		$cDocumentKept = new \Collection();

		foreach($cDocument as $eDocument) {

			if(
				$cSale->offsetExists($eDocument['sale']['id']) and
				$cSale[$eDocument['sale']['id']]['preparationStatus'] !== \selling\Sale::CANCELED
			) {
				$eDocument['sale'] = $cSale[$eDocument['sale']['id']];
				$cDocumentKept[$eDocument['id']] = $eDocument;
			}

		}

		return $cDocumentKept;

	}

	/**
	 * Le rapport Z importé qui compte déjà la vente de ce ticket de caisse (règle 2, décidé le
	 * 2026-10-11) : même balance, même rapport, et le ticket daté dans sa période (`getReportStart()`).
	 * Le ticket ne s'importe pas, sa vente compterait deux fois. Un rapport dont la vente a été supprimée
	 * ou annulée ne compte plus rien, et le ticket s'importe, comme le ticket dont la vente a disparu ne
	 * se retire plus d'un rapport (A3). Vide pour tout autre document.
	 */
	public static function getReportImported(Document $e): Document {

		$e->expects(['type', 'scale', 'report', 'documentDate']);

		if(
			$e['type'] !== Document::RECEIPT or
			$e['report'] === NULL or
			$e['documentDate'] === NULL
		) {
			return new Document();
		}

		$cDocumentReport = Document::model()
			->select(['id', 'scale', 'report', 'documentDate', 'sale'])
			->whereType(Document::BALANCE)
			->whereStatus(Document::IMPORTED)
			->whereScale($e['scale'])
			->whereReport($e['report'])
			->whereDocumentDate('>=', $e['documentDate'])
			->sort(['documentDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		foreach(self::getWithSaleKept($cDocumentReport) as $eDocumentReport) {

			if($e['documentDate'] >= self::getReportStart($eDocumentReport)) {
				return $eDocumentReport;
			}

		}

		return new Document();

	}

	/**
	 * Les tickets de caisse importés que ce rapport Z compte déjà (règle 1, décidé le 2026-10-11) : même
	 * balance, même rapport, datés dans sa période, et pas encore retirés d'un autre rapport. Un ticket
	 * dont la vente a été supprimée ou annulée ne compte plus nulle part, et le rapport ne le retire pas
	 * (A3). La vente de chaque ticket est lue en une requête, dans la base commune.
	 */
	public static function getReportReceipts(Document $e): \Collection {

		// Lue avant la requête : elle interroge le même modèle, dont elle viderait les conditions posées
		$start = self::getReportStart($e);

		$cDocument = Document::model()
			->select(['id', 'number', 'documentDate', 'taxes', 'amountIncludingVat', 'vat', 'cash', 'nonCash', 'sale'])
			->whereType(Document::RECEIPT)
			->whereStatus(Document::IMPORTED)
			->whereScale($e['scale'])
			->whereReport($e['report'])
			->whereDeductedFrom(NULL)
			->whereDocumentDate('>=', $start)
			->whereDocumentDate('<=', $e['documentDate'])
			->sort(['documentDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		return self::getWithSaleKept($cDocument, ['id', 'document', 'preparationStatus']);

	}

	/**
	 * Les tickets de caisse que la vente de ce rapport Z a retirés à son import, avec leur vente, pour la
	 * consultation du rapport et de sa vente (R-31). Lus par `deductedFrom`, posé à l'import : la liste
	 * ne change plus quand la vente d'un ticket est supprimée ensuite (CL-102).
	 */
	public static function getDeducted(Document $e): \Collection {

		$cDocument = Document::model()
			->select(['id', 'number', 'documentDate', 'amountIncludingVat', 'sale'])
			->whereDeductedFrom($e)
			->sort(['documentDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cDocument->empty()) {
			return $cDocument;
		}

		$cSale = \selling\SaleLib::getByIds($cDocument->getColumnCollection('sale')->getIds(), ['id', 'document'], index: 'id');

		foreach($cDocument as $eDocument) {
			$eDocument['sale'] = $cSale->offsetExists($eDocument['sale']['id']) ? $cSale[$eDocument['sale']['id']] : new \selling\Sale();
		}

		return $cDocument;

	}

	/**
	 * Le début de la période d'un rapport Z, inclus : la clôture du rapport Z importé précédent de la même
	 * balance, sinon 31 jours avant la sienne. Un compteur de rapports revient à zéro quand la balance est
	 * remise à zéro ou changée, et sans cette borne un ticket d'avril numéroté comme un rapport d'octobre
	 * en serait retiré (A2). Inclus parce qu'une date de document n'a pas d'heure : un rapport clos le
	 * matin laisse le jour même aux ventes du rapport suivant, que sépare leur numéro de rapport.
	 */
	private static function getReportStart(Document $e): string {

		$eDocumentPrevious = Document::model()
			->select(['documentDate'])
			->whereType(Document::BALANCE)
			->whereStatus(Document::IMPORTED)
			->whereScale($e['scale'])
			->whereDocumentDate('<', $e['documentDate'])
			->sort(['documentDate' => SORT_DESC])
			->get();

		return $eDocumentPrevious->notEmpty() ?
			$eDocumentPrevious['documentDate'] :
			date('Y-m-d', strtotime($e['documentDate'].' - 31 days'));

	}

	/**
	 * Ce que la vente d'un rapport Z garde une fois retirés les tickets de caisse de sa période déjà
	 * importés (règle 1, décidé le 2026-10-11), recalculé à chaque lecture et à l'import (A4) :
	 * - `cDocument` : les tickets retirés (`getReportReceipts()`) ;
	 * - `cLine` : les lignes de la vente, copies de celles du rapport dont chaque ligne de ticket se
	 *   retire, d'abord de la ligne au même numéro d'article, sinon du « Divers » de son taux. Les lignes
	 *   lues restent ce que la balance imprime (A4), et une ligne retirée à zéro sort de la vente (R-29) ;
	 * - `blocked` : les lignes de ticket qui ne se retirent pas, ligne du rapport plus petite, unité
	 *   différente, ni ligne au même numéro ni « Divers » du taux, ou ticket dans une autre base de
	 *   montants. Une lecture est fausse quelque part, et rien ne se force : les lignes et les totaux
	 *   restent alors ceux du rapport ;
	 * - `amountIncludingVat`, `vat` : les totaux imprimés moins ceux des tickets, `amountDeducted` ce
	 *   qui est retiré du total ;
	 * - `cash`, `nonCash` : les règlements imprimés moins ceux des tickets, ce qui dépasse d'un côté se
	 *   retirant de l'autre. Un ticket qui ne les imprime pas est réglé hors espèces.
	 * Pour tout autre document, ou sans ticket à retirer, les lignes et les totaux tels quels.
	 * Les lignes reçues portent déjà la TVA calculée de celles qui ne l'impriment pas
	 * (`getLinesVatProduct()`), comme celles des tickets retirés. Celles-ci la prennent au taux que porte
	 * leur produit à l'import du rapport : un taux changé depuis l'import du ticket donne un retrait qui
	 * diffère de sa vente, ce qui est assumé, aucun taux n'étant gardé sur la ligne.
	 */
	public static function getDeduction(Document $e, \Collection $cLine, \structure\Structure $eStructure): array {

		$e->expects(['type', 'scale', 'report', 'documentDate', 'taxes', 'amountIncludingVat', 'vat', 'cash', 'nonCash']);

		$deduction = [
			'cDocument' => new \Collection(),
			'cLine' => $cLine,
			'blocked' => [],
			'amountIncludingVat' => $e['amountIncludingVat'],
			'amountDeducted' => 0.0,
			'vat' => $e['vat'],
			'cash' => $e['cash'],
			'nonCash' => $e['nonCash'],
		];

		if(
			$e['type'] !== Document::BALANCE or
			$e['report'] === NULL or
			$e['documentDate'] === NULL or
			$e['amountIncludingVat'] === NULL
		) {
			return $deduction;
		}

		$cDocument = self::getReportReceipts($e);

		if($cDocument->empty()) {
			return $deduction;
		}

		$ccLineReceipt = Line::model()
			->select(Line::getSelection() + [
				'unit' => LineLib::UNIT_SELECTION,
				'product' => ['profile', 'vat'],
			])
			->whereDocument('IN', $cDocument)
			->sort(['position' => SORT_ASC])
			->getCollection(index: ['document', 'position']);

		$cLineDeducted = new \Collection();

		foreach($cLine as $position => $eLine) {
			$cLineDeducted[$position] = clone $eLine;
		}

		// Sans copie : le retrait s'écrit sur la ligne trouvée, qui doit rester celle de la vente
		$cLineRemainder = $cLineDeducted->find(fn(Line $eLine) => self::isRemainder($eLine), clone: FALSE);

		$positionsDeducted = [];
		$amount = 0.0;
		$vat = 0.0;
		$cash = 0.0;
		$nonCash = 0.0;

		foreach($cDocument as $eDocument) {

			// Le rapport porte la TVA calculée de ses lignes non imprimées : le ticket retire la sienne
			$cLineReceipt = $ccLineReceipt->offsetExists($eDocument['id']) ?
				self::getLinesVatProduct($eStructure, $eDocument, $ccLineReceipt[$eDocument['id']]) :
				new \Collection();

			foreach($cLineReceipt as $eLineReceipt) {

				$eLineDeducted = ($eDocument['taxes'] === $e['taxes']) ?
					self::getLineDeducted($eStructure, $cLineDeducted, $cLineRemainder, $eLineReceipt) :
					new Line();

				if($eLineDeducted->empty()) {
					$deduction['blocked'][] = ['eDocument' => $eDocument, 'eLine' => $eLineReceipt];
					continue;
				}

				// Un « Divers » n'a pas de quantité qui corresponde à celle d'un article
				if(self::isRemainder($eLineDeducted) === FALSE) {
					$eLineDeducted['quantity'] = round($eLineDeducted['quantity'] - $eLineReceipt['quantity'], 3);
				}

				$eLineDeducted['amountIncludingVat'] = round($eLineDeducted['amountIncludingVat'] - $eLineReceipt['amountIncludingVat'], 2);
				$eLineDeducted['vatAmount'] = round($eLineDeducted['vatAmount'] - $eLineReceipt['vatAmount'], 2);

				$positionsDeducted[] = $eLineDeducted['position'];

			}

			$amountReceipt = round($cLineReceipt->sum('amountIncludingVat'), 2);
			$cashReceipt = $eDocument['cash'] ?? 0.0;

			$amount += $amountReceipt;
			$vat += $cLineReceipt->sum('vatAmount');
			$cash += $cashReceipt;
			$nonCash += $eDocument['nonCash'] ?? round($amountReceipt - $cashReceipt, 2);

		}

		$deduction['cDocument'] = $cDocument;

		// Un retrait en partie impossible ne laisse aucune vente à proposer : rien ne se retire
		if($deduction['blocked'] !== []) {
			return $deduction;
		}

		$deduction['cLine'] = $cLineDeducted->find(fn(Line $eLine) => (
			in_array($eLine['position'], $positionsDeducted, TRUE) === FALSE or
			$eLine['amountIncludingVat'] !== 0.0
		));
		$deduction['amountIncludingVat'] = round($e['amountIncludingVat'] - $amount, 2);
		$deduction['amountDeducted'] = round($amount, 2);
		$deduction['vat'] = ($e['vat'] === NULL) ? NULL : round($e['vat'] - $vat, 2);

		if($e['cash'] !== NULL or $e['nonCash'] !== NULL) {

			$cashDeducted = round(($e['cash'] ?? 0.0) - $cash, 2);
			$nonCashDeducted = round(($e['nonCash'] ?? 0.0) - $nonCash, 2);

			if($cashDeducted < 0.0) {
				$nonCashDeducted = round($nonCashDeducted + $cashDeducted, 2);
				$cashDeducted = 0.0;
			} else if($nonCashDeducted < 0.0) {
				$cashDeducted = round($cashDeducted + $nonCashDeducted, 2);
				$nonCashDeducted = 0.0;
			}

			$deduction['cash'] = $cashDeducted;
			$deduction['nonCash'] = $nonCashDeducted;

		}

		return $deduction;

	}

	/**
	 * La ligne du rapport dont se retire une ligne de ticket : celle au même numéro d'article, la balance
	 * numérotant ses touches de la même façon sur ses tickets et sur ses rapports, dans la même unité et
	 * assez grande pour la contenir. Un ticket sans numéro (« Prix direct ») se retire du « Divers » de son
	 * taux. Vide quand aucune ne convient, une ligne au même numéro trop petite ne se reportant pas sur le
	 * « Divers ». La ligne rendue est celle de `$cLineDeducted` et non une copie : l'appelant y écrit le
	 * retrait.
	 */
	private static function getLineDeducted(\structure\Structure $eStructure, \Collection $cLineDeducted, \Collection $cLineRemainder, Line $eLineReceipt): Line {

		// La TVA n'entre pas dans la comparaison : déduite de part et d'autre de la ventilation, elle peut
		// différer d'un centime sur une ligne que le montant laisse pourtant à zéro
		$fits = fn(Line $eLine) => $eLine['amountIncludingVat'] >= $eLineReceipt['amountIncludingVat'];

		if($eLineReceipt['number'] !== NULL) {

			$cLineNumber = $cLineDeducted->find(fn(Line $eLine) => $eLine['number'] === $eLineReceipt['number'], clone: FALSE);

			if($cLineNumber->notEmpty()) {

				return $cLineNumber->find(fn(Line $eLine) => (
					$eLine['unit']->is($eLineReceipt['unit']) and
					$eLine['quantity'] >= $eLineReceipt['quantity'] and
					$fits($eLine)
				), limit: 1, clone: FALSE, default: new Line());

			}

		}

		$rate = self::getRate($eStructure, $eLineReceipt);

		if($rate === NULL) {
			return new Line();
		}

		return $cLineRemainder->find(fn(Line $eLine) => (
			self::getRate($eStructure, $eLine) === $rate and
			$fits($eLine)
		), limit: 1, clone: FALSE, default: new Line());

	}

	/**
	 * Le contrôle du ticket par ses totaux, ou d'un bon de commande par ses seules lignes, recalculé à chaque lecture parce que les lignes se corrigent
	 * jusqu'à l'import (R-33) :
	 * - `cLine` : des copies des lignes, dont celles qui n'impriment pas leur TVA portent celle de leur
	 *   produit (`getLinesVatProduct()`), et sur lesquelles se calcule tout le reste ;
	 * - `amount`, `amountGap` : la somme des montants des lignes et son écart au total imprimé, qui doit
	 *   être nul au centime (R-08) ;
	 * - `remainder`, `amountRead` : le montant des « Divers » qui complètent les articles lus jusqu'au
	 *   total (`getRemainder()`), et celui des articles lus, NULL sans « Divers » ;
	 * - `vat`, `vatGap` : de même pour la TVA imprimée, qui contrôle la lecture et ne fait pas la TVA de
	 *   la vente (R-23) ;
	 * - `vatMissing` : les positions des lignes dont la TVA n'est pas encore connue, ni imprimée ni
	 *   calculée au taux d'un produit (`getLinesVatProduct()`). `vat` les compte pour zéro, et `vatGap`
	 *   ne dit donc l'écart de la lecture qu'une fois la liste vide. Les lignes de `positionsDeducted`
	 *   n'y entrent pas : sans produit à recevoir ni TVA à saisir, elles ne la videraient jamais ;
	 * - `rates` : le taux de chaque ligne, indexé par sa position, NULL quand le taux apparent ne
	 *   désigne pas un seul taux de la structure (R-22), ou quand une ligne qui n'imprime pas sa TVA n'a
	 *   pas de produit, ou est sur un document hors taxes ;
	 * - `suggestions` : le produit suggéré à chaque ligne qui n'en porte pas (`MappingLib::getSuggestions()`),
	 *   indexé par sa position, que l'import retient sans confirmation (R-14) ;
	 * - `open` : les positions des lignes encore à associer, ni produit, ni suggestion, ni « sans
	 *   produit » choisi, y compris celles dont le produit a été désactivé : une ligne ne devient jamais
	 *   libre faute de choix (R-15b) ;
	 * - `quantityMissing` : les positions des lignes dont la quantité vendue reste à saisir. Sur une
	 *   commande, la quantité n'est pas lue, ou ne se convertit pas dans l'unité du produit
	 *   (`LineLib::getNumberOrder()`). Sur un ticket de balance, une ligne à passages en compte zéro
	 *   alors qu'elle porte un montant, y compris quand les tickets déjà importés l'y ramènent en lui
	 *   laissant un reste : l'import n'en devine pas le nombre de pièces (CL-1) ;
	 * - `rateUnknown` : les positions des lignes dont le taux est NULL dans `rates`, hors celles de
	 *   `open` : une ligne à associer n'a pas encore le produit qui donnerait la TVA qu'elle n'imprime pas ;
	 * - `positionsDeducted` : les positions des lignes d'un rapport Z que les tickets déjà importés
	 *   retirent à zéro. Elles n'entrent pas dans la vente, n'ont ni produit à recevoir ni taux à
	 *   connaître, et ne comptent ni dans `open`, ni dans `rateUnknown`, ni dans `rateSingle` ;
	 * - `rateSingle` : le taux commun à toutes les lignes, que la présentation nomme à côté de la TVA
	 *   (« Dont TVA 5,5 % »), NULL dès que deux taux se mêlent ou qu'une ligne n'en a pas ;
	 * - `vatIgnored` : une structure non assujettie reprend les lignes sans TVA, et le ticket qui en
	 *   porte est signalé sans bloquer (R-24) ;
	 * - `unread` : le total imprimé n'a pas été lu, ou la TVA totale alors que les lignes en portent. Le
	 *   ticket se redépose avec la photo du bas, il ne se complète jamais à la main : un total recopié
	 *   de la somme affichée ne contrôlerait plus rien (R-08b). Un ticket qui n'imprime de TVA ni au
	 *   total ni sur ses lignes est un ticket sans TVA, contrôlé sur ses seuls montants (CL-61) ;
	 * - `ready` : rien ne bloque l'import ;
	 * - `doubts` : ce qui fait douter de la lecture d'un ticket de balance (`getDoubts()`). L'écran marque
	 *   les chiffres en doute et l'utilisateur les corrige s'il le faut (décidé le 2026-10-13, qui revient
	 *   sur le blocage du 2026-10-11). Seul `weight` bloque l'import : un article pesé lu sans quantité
	 *   donnerait une ligne de vente fausse sous des totaux justes, quand `amount` et `vat` se bloquent
	 *   déjà par leurs écarts aux totaux, et que `numbers` et `remainder` ne faussent aucun total ;
	 * - `amountExcludingVat` : le total HT imprimé, que la présentation annote sous le TTC, déduit du
	 *   total et de la TVA imprimés, NULL quand l'un des deux n'est pas lu ;
	 * - `reportImported` : pour un ticket de caisse, le rapport Z importé qui compte déjà sa vente
	 *   (`getReportImported()`), qui bloque l'import ;
	 * - `deduction` : pour un rapport Z, ce que sa vente garde une fois retirés les tickets de caisse déjà
	 *   importés (`getDeduction()`). Un ticket qui ne se retire pas bloque l'import, comme un rapport que
	 *   les tickets couvrent en entier (`reportCovered`), qui ne laisse aucune vente à créer (CL-98).
	 */
	public static function getControl(Document $e, \Collection $cLine, \structure\Structure $eStructure): array {

		$e->expects(['type', 'taxes', 'amountIncludingVat', 'vat', 'vatRates', 'vatPrinted', 'scale', 'report', 'documentDate', 'cash', 'nonCash', 'pricing']);

		if($e->isOrder()) {
			return self::getControlOrder($e, $cLine, $eStructure);
		}

		$hasVat = $eStructure->hasVat();

		// Un document qui n'imprime aucune TVA n'a rien à relire (CL-61)
		$withoutVat = ($e['vatPrinted'] === FALSE);

		$suggestions = MappingLib::getSuggestions($eStructure, $cLine);

		$cLine = self::getLinesVatProduct($eStructure, $e, $cLine, $suggestions);

		$amount = round($cLine->sum('amountIncludingVat'), 2);
		$vat = round($cLine->sum('vatAmount'), 2);

		$amountGap = ($e['amountIncludingVat'] === NULL) ? NULL : round($e['amountIncludingVat'] - $amount, 2);
		$vatGap = ($e['vat'] === NULL) ? NULL : round($e['vat'] - $vat, 2);

		$unread = (
			$e['amountIncludingVat'] === NULL or
			($hasVat and $e['vat'] === NULL and $withoutVat === FALSE)
		);

		$rates = [];

		foreach($cLine as $eLine) {

			if($hasVat === FALSE) {
				$rates[$eLine['position']] = 0.0;
			} else if($e['taxes'] === Document::EXCLUDING and self::isVatUnprinted($eLine)) {
				// Sur un document hors taxes, la TVA d'une ligne ne se calcule pas (`getLinesVatProduct()`) :
				// la ligne est à corriger, sa TVA à saisir
				$rates[$eLine['position']] = NULL;
			} else {
				$rates[$eLine['position']] = self::getRate($eStructure, $eLine, $suggestions[$eLine['position']] ?? new \product\Product());
			}

		}

		$doubts = ($e['type'] === Document::BALANCE) ? self::getDoubts($e, $cLine, $amountGap, $suggestions) : [];

		$remainder = self::getRemainder($cLine);

		$eDocumentReport = self::getReportImported($e);
		$deduction = self::getDeduction($e, $cLine, $eStructure);

		$positionsDeducted = array_values(array_diff($cLine->getKeys(), $deduction['cLine']->getKeys()));
		$ratesSale = array_diff_key($rates, array_flip($positionsDeducted));

		$vatMissing = $hasVat ? $deduction['cLine']->find(fn(Line $eLine) => (
			self::isVatUnprinted($eLine) and
			$eLine['rateProduct'] === NULL
		))->getKeys() : [];

		$quantityMissing = $deduction['cLine']->find(fn(Line $eLine) => (
			$eLine['quantityPassages'] and
			$eLine['quantity'] === 0.0 and
			$eLine['amountIncludingVat'] !== 0.0 and
			self::isWeightless($eLine, $suggestions[$eLine['position']] ?? new \product\Product()) === FALSE
		))->getKeys();

		$open = $deduction['cLine']->find(fn(Line $eLine) => (
			$eLine['product']->empty() and
			$eLine['free'] === FALSE and
			array_key_exists($eLine['position'], $suggestions) === FALSE
		))->getKeys();

		$reportCovered = (
			$deduction['cDocument']->notEmpty() and
			$deduction['amountIncludingVat'] <= 0.0
		);

		$ready = (
			$cLine->notEmpty() and
			$amountGap === 0.0 and
			array_key_exists('weight', $doubts) === FALSE and
			$quantityMissing === [] and
			$eDocumentReport->empty() and
			$deduction['blocked'] === [] and
			$reportCovered === FALSE and
			$open === [] and (
				$hasVat === FALSE or (
					($vatGap === 0.0 or $withoutVat) and
					in_array(NULL, $ratesSale, TRUE) === FALSE
				)
			)
		);

		return [
			'cLine' => $cLine,
			'amount' => $amount,
			'amountGap' => $amountGap,
			'remainder' => $remainder,
			'amountRead' => ($remainder === NULL) ? NULL : round($amount - $remainder, 2),
			'vat' => $vat,
			'vatGap' => $vatGap,
			'vatMissing' => $vatMissing,
			'rates' => $rates,
			'suggestions' => $suggestions,
			'open' => $open,
			'quantityMissing' => $quantityMissing,
			'rateUnknown' => array_values(array_diff(array_keys($ratesSale, NULL, TRUE), $open)),
			'rateSingle' => (count(array_unique(array_filter($ratesSale, fn(?float $rate) => $rate !== NULL))) === 1 and in_array(NULL, $ratesSale, TRUE) === FALSE) ? current($ratesSale) : NULL,
			'vatIgnored' => ($hasVat === FALSE and $vat !== 0.0),
			'unread' => $unread,
			'ready' => $ready,
			'doubts' => $doubts,
			'amountExcludingVat' => ($e['amountIncludingVat'] === NULL or $e['vat'] === NULL) ? NULL : round($e['amountIncludingVat'] - $e['vat'], 2),
			'reportImported' => $eDocumentReport,
			'deduction' => $deduction,
			'positionsDeducted' => $positionsDeducted,
			'reportCovered' => $reportCovered,
		];

	}

	/**
	 * L'écart entre le total TTC imprimé sur un document OTHER et la somme des montants de ses lignes, lus
	 * ou corrigés, qui bloque l'import comme celui d'un ticket (R-08) : il attrape une ligne mal lue.
	 * Il se mesure sur la lecture et non sur la vente, dont l'arrondi par ligne d'une vente hors taxes
	 * n'est pas une erreur de lecture. NULL quand le total n'est pas lu ou qu'une ligne n'a pas de
	 * montant, comme pour un bon de commande, dont le total imprimé ne contrôle rien.
	 */
	private static function getAmountGapOther(Document $e, \Collection $cLine): ?float {

		if(
			$e['type'] !== Document::OTHER or
			$e['amountIncludingVat'] === NULL or
			$cLine->contains(fn(Line $eLine) => $eLine['amountIncludingVat'] === NULL)
		) {
			return NULL;
		}

		return round($e['amountIncludingVat'] - $cLine->sum('amountIncludingVat'), 2);

	}

	private static function getControlOrder(Document $e, \Collection $cLine, \structure\Structure $eStructure): array {

		$suggestions = MappingLib::getSuggestions($eStructure, $cLine);

		$open = $cLine->find(fn(Line $eLine) => (
			$eLine['product']->empty() and (
				($eLine['free'] and $eLine['amountIncludingVat'] === NULL) or
				($eLine['free'] === FALSE and array_key_exists($eLine['position'], $suggestions) === FALSE)
			)
		))->getKeys();

		$hasVat = $eStructure->hasVat();

		$quantityMissing = [];
		$rates = array_fill_keys($cLine->getKeys(), NULL);
		$rateUnknown = [];

		foreach($cLine as $eLine) {

			if($eLine['free'] and $eLine['amountIncludingVat'] !== NULL) {

				$rates[$eLine['position']] = $hasVat ? self::getRate($eStructure, $eLine) : 0.0;

				if($rates[$eLine['position']] === NULL) {
					$rateUnknown[] = $eLine['position'];
				}

			}

			$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : ($suggestions[$eLine['position']] ?? new \product\Product());

			$number = $eProduct->empty() ?
				($eLine['quantitySale'] ?? $eLine['quantity']) :
				LineLib::getNumberOrder($eLine, $eProduct);

			if($number === NULL and $eLine['free'] === FALSE) {
				$quantityMissing[] = $eLine['position'];
			}

		}

		$amountGap = self::getAmountGapOther($e, $cLine);

		return [
			'cLine' => $cLine,
			'amount' => ($amountGap === NULL) ? NULL : round($cLine->sum('amountIncludingVat'), 2),
			'amountGap' => $amountGap,
			'remainder' => NULL,
			'amountRead' => NULL,
			'vat' => NULL,
			'vatGap' => NULL,
			'vatMissing' => [],
			'rates' => $rates,
			'suggestions' => $suggestions,
			'open' => $open,
			'quantityMissing' => $quantityMissing,
			'rateUnknown' => $rateUnknown,
			'rateSingle' => NULL,
			'vatIgnored' => FALSE,
			'unread' => FALSE,
			'ready' => ($cLine->notEmpty() and $open === [] and $quantityMissing === [] and $rateUnknown === [] and in_array($amountGap, [NULL, 0.0], TRUE)),
			'doubts' => [],
			'amountExcludingVat' => NULL,
			'reportImported' => new Document(),
			'deduction' => ['cLine' => $cLine, 'cDocument' => new \Collection(), 'amountIncludingVat' => NULL, 'blocked' => []],
			'positionsDeducted' => [],
			'reportCovered' => FALSE,
		];

	}

	/**
	 * Ce qui fait douter de la lecture d'un ticket de balance, que l'écran de vérification marque sur les
	 * chiffres en cause (`LineLib::fillStates()`, `figures`). Une balance imprime un rapport régulier, et
	 * chacun de ces signes désigne une ligne mal lue plutôt qu'un ticket singulier. Chaque doute porte ce
	 * que l'écran en dit :
	 * - `amount` : les articles ne retombent pas sur le total imprimé, avec l'écart ;
	 * - `remainder` : les articles lus n'y retombaient pas, et la lecture les a complétés d'un « Divers »
	 *   (`ReadLib::getLinesRemainder()`), avec son montant. Un ticket réduit à ses totaux, qui n'imprime
	 *   aucun article, se vend en « Divers » sans que rien n'ait été mal lu ;
	 * - `numbers` : un numéro d'article plus petit que le précédent (`getNumberDisorder()`) ;
	 * - `weight` : des articles pesés, au kilo ou au litre, sont lus sans quantité alors qu'ils portent
	 *   un montant, avec leurs libellés lus (`isWeightless()`, qui lit le produit suggéré d'une ligne sans
	 *   produit, celui que l'import vendrait) ;
	 * - `vat` : la ventilation de TVA imprimée ne tombe pas juste, la base et la TVA d'un taux ne
	 *   s'accordant pas avec le taux, ou leur somme pas avec le total, à 0,02 près, l'arrondi d'une
	 *   balance qui déduit la TVA du TTC. Celle que la lecture a pu réparer est juste
	 *   (`ReadLib::repairVatRates()`).
	 *
	 * @param \product\Product[] $suggestions celles de `MappingLib::getSuggestions()`
	 * @return array{amount?: float, remainder?: float, numbers?: array{from: int, to: int, position: int}, weight?: string[], vat?: true}
	 */
	public static function getDoubts(Document $e, \Collection $cLine, ?float $amountGap, array $suggestions = []): array {

		$doubts = [];

		$remainder = self::getRemainder($cLine);

		if($amountGap !== NULL and $amountGap !== 0.0) {
			$doubts['amount'] = $amountGap;
		} else if($remainder !== NULL) {
			$doubts['remainder'] = $remainder;
		}

		$numberDisorder = self::getNumberDisorder($cLine);

		if($numberDisorder !== NULL) {
			$doubts['numbers'] = $numberDisorder;
		}

		$cLineWeightless = $cLine->find(fn(Line $eLine) => self::isWeightless($eLine, $suggestions[$eLine['position']] ?? new \product\Product()));

		if($cLineWeightless->notEmpty()) {
			$doubts['weight'] = $cLineWeightless->getColumn('label');
		}

		if(self::isVatRatesInconsistent($e)) {
			$doubts['vat'] = TRUE;
		}

		return $doubts;

	}

	/**
	 * Un article pesé, au kilo ou au litre, lu sans quantité alors qu'il porte un montant. Une balance
	 * sans colonne de pièces imprime aussi le nombre de passages sous un article pesé : la quantité tirée
	 * des passages d'une ligne vendue en produit pesé, associé ou suggéré, est un poids qui n'a pas été lu.
	 */
	public static function isWeightless(Line $eLine, \product\Product $eProductSuggested = new \product\Product()): bool {

		if($eLine['amountIncludingVat'] === 0.0) {
			return FALSE;
		}

		if($eLine['quantityPassages']) {

			$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : $eProductSuggested;

			return (
				$eProduct->notEmpty() and
				$eProduct['unit']->notEmpty() and
				$eProduct['unit']['type'] === \product\Unit::DECIMAL
			);

		}

		return (
			$eLine['unit']->notEmpty() and
			$eLine['unit']['type'] === \product\Unit::DECIMAL and
			$eLine['quantity'] === 0.0
		);

	}

	/**
	 * Le montant des « Divers » que la lecture a ajoutés aux articles lus pour retomber sur le total
	 * (`ReadLib::getLinesRemainder()`), NULL sans « Divers ». Un ticket réduit à ses totaux, qui n'imprime
	 * aucun article, se vend en « Divers » sans que rien n'ait été mal lu : NULL aussi.
	 */
	private static function getRemainder(\Collection $cLine): ?float {

		$cLineRemainder = $cLine->find(fn(Line $eLine) => self::isRemainder($eLine));

		if($cLineRemainder->empty() or $cLineRemainder->count() === $cLine->count()) {
			return NULL;
		}

		return round($cLineRemainder->sum('amountIncludingVat'), 2);

	}

	public static function isRemainder(Line $eLine): bool {

		return (
			$eLine['number'] === NULL and
			$eLine['free'] and
			in_array($eLine['label'], [new LineUi()->getLabelRemainder(NULL), new LineUi()->getLabelRemainder($eLine['vatRate'])], TRUE)
		);

	}

	private static function isVatRatesInconsistent(Document $e): bool {

		if(
			$e['vatRates'] === NULL or
			$e['amountIncludingVat'] === NULL or
			$e['taxes'] !== Document::INCLUDING or
			in_array(NULL, array_column($e['vatRates'], 'base'), TRUE)
		) {
			return FALSE;
		}

		$total = 0.0;

		foreach($e['vatRates'] as ['rate' => $rate, 'base' => $base, 'vat' => $vat]) {

			if(abs($base * $rate / 100 - $vat) > 0.02) {
				return TRUE;
			}

			$total += $base + $vat;

		}

		return (abs($total - $e['amountIncludingVat']) > 0.02);

	}

	/**
	 * Le premier numéro d'article plus petit que celui de la ligne d'avant, dans l'ordre où le ticket les
	 * imprime : un rapport de balance range ses articles par numéro croissant, et un numéro qui recule
	 * désigne un chiffre mal lu, ou deux photos qui se recouvrent. Un numéro répété ne recule pas, la
	 * même touche pouvant vendre sous deux quantités (`ReadLib::getLines()`). Comme pour
	 * `getNumberJump()`, une ligne sans numéro entier coupe la suite. NULL quand les numéros montent ;
	 * sinon les deux numéros, et la position de la ligne qui recule, que l'écran marque.
	 *
	 * @return array{from: int, to: int, position: int}|null
	 */
	public static function getNumberDisorder(\Collection $cLine): ?array {

		$previous = NULL;

		foreach($cLine as $eLine) {

			if($eLine['number'] === NULL or ctype_digit($eLine['number']) === FALSE) {
				$previous = NULL;
				continue;
			}

			$number = (int)$eLine['number'];

			if($previous !== NULL and $number < $previous) {
				return ['from' => $previous, 'to' => $number, 'position' => $eLine['position']];
			}

			$previous = $number;

		}

		return NULL;

	}

	/**
	 * Le plus grand saut entre deux numéros d'article consécutifs du ticket, dans l'ordre où il les
	 * imprime (b3) : le rapport de balance range ses articles par numéro croissant, et un saut large au
	 * milieu d'un ticket dont le total ne tombe pas juste désigne souvent une photo manquante (« Les
	 * numéros passent de 24 à 68 »). Seules comptent deux lignes voisines dont les numéros sont des
	 * entiers croissants : une ligne sans numéro (« Prix direct ») coupe la suite. NULL quand aucun
	 * saut ne dépasse un numéro.
	 *
	 * @return array{from: int, to: int}|null
	 */
	public static function getNumberJump(\Collection $cLine): ?array {

		$jump = NULL;
		$previous = NULL;

		foreach($cLine as $eLine) {

			if($eLine['number'] === NULL or ctype_digit($eLine['number']) === FALSE) {
				$previous = NULL;
				continue;
			}

			$number = (int)$eLine['number'];

			if(
				$previous !== NULL and
				$number - $previous > 1 and
				($jump === NULL or $number - $previous > $jump['to'] - $jump['from'])
			) {
				$jump = ['from' => $previous, 'to' => $number];
			}

			$previous = $number;

		}

		return $jump;

	}

	/**
	 * La ligne n'imprime pas sa TVA et la lecture n'a trouvé aucun taux pour la répartir : ni taux
	 * imprimé, ni taux unique de ventilation (`ReadLib::shareVat()`).
	 */
	public static function isVatUnprinted(Line $eLine): bool {

		return ($eLine['vatDeduced'] and $eLine['vatRate'] === NULL);

	}

	/**
	 * Des copies des lignes, où celles dont la TVA n'est pas imprimée (`isVatUnprinted()`) portent la TVA
	 * de leur montant au taux de leur produit, ou du produit suggéré. Les lignes en base gardent la TVA
	 * nulle de la lecture : la TVA suit le produit, qui se change jusqu'à l'import. Seulement pour une
	 * structure assujettie et un document TTC, dont le total ne change pas : sur un document hors taxes,
	 * le total imprimé est le montant hors taxes, et la TVA ajoutée aux lignes le contredirait.
	 * `rateProduct` porte sur chaque copie le taux qui a donné sa TVA, NULL quand elle n'est pas calculée.
	 *
	 * @param \product\Product[] $suggestions indexés par position
	 */
	public static function getLinesVatProduct(\structure\Structure $eStructure, Document $e, \Collection $cLine, array $suggestions = []): \Collection {

		$cLineCopy = new \Collection();

		foreach($cLine as $key => $eLine) {

			$eLineCopy = clone $eLine;
			$eLineCopy['rateProduct'] = NULL;

			if(
				$eStructure->hasVat() and
				$e['taxes'] === Document::INCLUDING and
				$eLineCopy['amountIncludingVat'] !== NULL and
				self::isVatUnprinted($eLineCopy)
			) {

				$rate = self::getRate($eStructure, $eLineCopy, $suggestions[$eLineCopy['position']] ?? new \product\Product());

				if($rate !== NULL) {
					$eLineCopy['vatAmount'] = ReadLib::getVatFromRate($eLineCopy['amountIncludingVat'], $rate, Document::INCLUDING);
					$eLineCopy['rateProduct'] = $rate;
				}

			}

			$cLineCopy[$key] = $eLineCopy;

		}

		return $cLineCopy;

	}

	/**
	 * Le taux que la ligne imprime, TVA sur montant hors TVA, en pour cent. NULL pour une TVA posée sur
	 * un montant hors TVA nul, qui ne désigne aucun taux.
	 */
	public static function getRateApparent(Line $eLine): ?float {

		$amountExcludingVat = round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2);

		if($amountExcludingVat === 0.0) {
			return ($eLine['vatAmount'] === 0.0) ? 0.0 : NULL;
		}

		return $eLine['vatAmount'] / $amountExcludingVat * 100;

	}

	/**
	 * Le taux imprimé sur la ligne quand la structure le connaît, sinon le taux de la structure le plus
	 * proche du taux apparent de la ligne, TVA imprimée sur montant hors
	 * TVA, à moins d'un point (R-22). Sur l'exemple, 5,44 € de TVA pour 104,03 € TTC donnent 5,52 %,
	 * donc 5,5 %. NULL quand aucun taux n'est assez proche, ou que deux le sont : la ligne est alors à
	 * corriger. Une ligne sans montant ni TVA (article offert) prend le taux nul quand la structure en
	 * a un, son montant ne portant aucune TVA.
	 */
	public static function getRate(\structure\Structure $eStructure, Line $eLine, \product\Product $eProductSuggested = new \product\Product()): ?float {

		$vat = self::getVat($eStructure, $eLine, $eProductSuggested);

		return ($vat === NULL) ? NULL : (float)\product\ProductSetting::getVatRates($eStructure)[$vat];

	}

	/**
	 * Le taux de `getRate()` désigné par sa clé dans `ProductSetting::getVatRates()`, celle que porte
	 * la TVA d'un produit : c'est elle que reprend le produit créé depuis la ligne (R-17).
	 *
	 * Une ligne dont la TVA n'est ni imprimée ni répartie depuis une ventilation (`isVatUnprinted()`)
	 * prend la TVA de son produit, ou à défaut celle du produit suggéré (décidé le 2026-10-12) : la
	 * balance connaît le taux de chaque article sans l'imprimer, et la TVA nulle que la lecture lui a
	 * posée ne désigne aucun taux. Sans produit, NULL. Le produit des frais de livraison n'a pas de
	 * TVA à lui (`ProductSetting::VAT_UNKNOWN`) : la ligne prend celle que la structure a choisie pour la
	 * livraison, et sans ce choix NULL, la ligne étant alors à corriger. Le taux le plus bas de la vente,
	 * celui d'une vente saisie à la main (`SaleLib::getShippingVatRate()`), ne se devine pas sur un
	 * document dont la TVA fait foi (R-23).
	 */
	public static function getVat(\structure\Structure $eStructure, Line $eLine, \product\Product $eProductSuggested = new \product\Product()): ?int {

		$rates = \product\ProductSetting::getVatRates($eStructure);

		if(self::isVatUnprinted($eLine)) {

			$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : $eProductSuggested;

			if($eProduct->empty()) {
				return NULL;
			}

			if($eProduct['profile'] === \product\Product::SHIPPING) {
				return $eStructure->conf(\selling\Configuration::class)['defaultVatShipping'];
			}

			return $eProduct['vat'];

		}

		// Le taux imprimé sur la ligne prime sur le taux apparent, que l'arrondi de la TVA d'une petite
		// ligne peut éloigner de plus d'un point. Imprimé mais inconnu de la structure, il ne désigne
		// rien, et la ligne retombe sur le taux apparent.
		if($eLine['vatRate'] !== NULL) {

			$vat = array_search((float)$eLine['vatRate'], array_map(fn(?float $rate) => ($rate === NULL) ? NULL : (float)$rate, $rates), TRUE);

			if($vat !== FALSE) {
				return $vat;
			}

		}

		$apparent = self::getRateApparent($eLine);

		if($apparent === NULL) {
			return NULL;
		}

		$candidates = array_filter(
			$rates,
			fn(?float $rate) => $rate !== NULL and abs($apparent - $rate) <= ExternalSetting::VAT_RATE_TOLERANCE
		);

		if(count($candidates) === 1) {
			return array_key_first($candidates);
		}

		return self::getVatRounded($rates, $eLine, $eLine['product']->notEmpty() ? $eLine['product'] : $eProductSuggested);

	}

	/**
	 * La clé du taux dont la TVA de la ligne est l'arrondi au centime, quand le taux apparent n'en désigne
	 * aucun à moins d'un point (`getVat()`). Sur une petite ligne, l'arrondi éloigne le taux apparent de
	 * tous les autres : 0,01 € de TVA sur 0,25 € TTC fait 4,2 %, et c'est l'arrondi de 2,1 % comme de 5,5 %.
	 * Deux taux qui donnent le même arrondi se départagent par celui du produit, sinon NULL. La TVA se
	 * calcule sur le TTC comme sur le HT de la ligne, la ligne ne disant pas sur lequel la caisse l'a tirée.
	 */
	private static function getVatRounded(array $rates, Line $eLine, \product\Product $eProduct): ?int {

		$amountExcludingVat = round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2);

		$candidates = array_filter(
			$rates,
			fn(?float $rate) => $rate !== NULL and (
				ReadLib::getVatFromRate($eLine['amountIncludingVat'], $rate, Document::INCLUDING) === $eLine['vatAmount'] or
				ReadLib::getVatFromRate($amountExcludingVat, $rate, Document::EXCLUDING) === $eLine['vatAmount']
			)
		);

		if(count($candidates) === 1) {
			return array_key_first($candidates);
		}

		if($eProduct->notEmpty() and array_key_exists($eProduct['vat'], $candidates)) {
			return $eProduct['vat'];
		}

		return NULL;

	}


	/**
	 * Les bases de structure qui portent les tables du package : [id de structure => base], relevées
	 * dans `information_schema` sans ouvrir aucune base. `connectDatabase()` migre la base qu'il
	 * ouvre, et une structure pas reconnectée depuis do175 n'a pas encore ses tables : elle est
	 * absente de la liste, ni en erreur, ni comptée.
	 */
	public static function getBases(): array {

		return \structure\StructureLib::getDatabasesWithTable(Document::model()->getTable());

	}

	/**
	 * Les documents d'une base comptés par type et par état, avec le dernier dépôt de chaque groupe :
	 * [['type' => …, 'status' => …, 'count' => …, 'createdAt' => …], …].
	 *
	 * En SQL brut sur une base relevée par getBases(), pour la même raison qu'elle : aucune migration ne
	 * se joue en lisant. Seules des colonnes présentes depuis do175 sont lues.
	 */
	public static function countByBase(string $base): array {

		$database = \structure\Structure::model()->pdo();

		$rows = $database->select('
			SELECT type, status, COUNT(*) AS count, MAX(createdAt) AS createdAt
			FROM '.$database->api->field($base).'.'.$database->api->field(Document::model()->getTable()).'
			GROUP BY type, status
		')->fetchAll(\PDO::FETCH_ASSOC);

		return array_map(fn(array $row) => ['count' => (int)$row['count']] + $row, $rows);

	}

	/**
	 * Le ménage quotidien des documents déposés depuis plus de `ExternalSetting::CLEAN_DELAY` (R-04,
	 * lot ménage), sur le cron qui porte déjà `ReadLib::rescue()`. Chaque base se compte d'abord en SQL
	 * brut, comme dans `rescue()` : `connectDatabase()` migre la base qu'il ouvre, il n'est donc appelé
	 * que sur celles qui ont un document à traiter. Les fichiers du disque partent ensuite, par
	 * `FileLib::cleanMedia()`, qui ne regarde que ce que plus aucune ligne ne cite. Rend le nombre de
	 * documents traités.
	 */
	public static function clean(): int {

		$documentsCleaned = 0;

		$threshold = self::getCleanThreshold();

		foreach(self::getBases() as $structureId => $base) {

			if(self::countCleanByBase($base, $threshold) === 0) {
				continue;
			}

			$eStructure = \structure\StructureLib::getById($structureId);

			if($eStructure->empty()) {
				continue;
			}

			\structure\StructureLib::connectDatabase($eStructure);

			$documentsCleaned += self::cleanStructure($eStructure);

		}

		\selling\ExternalRegisterLib::purge();

		FileLib::cleanMedia();

		return $documentsCleaned;

	}

	/**
	 * Le nombre de documents de `$base` que `cleanStructure()` traiterait, en SQL brut pour ne pas
	 * ouvrir la base. La condition est celle de `cleanStructure()`, et `File.t.php` compare les deux.
	 */
	public static function countCleanByBase(string $base, string $threshold): int {

		$database = \structure\Structure::model()->pdo();

		$documents = $database->api->field($base).'.'.$database->api->field(Document::model()->getTable());
		$files = $database->api->field($base).'.'.$database->api->field(File::model()->getTable());

		return (int)$database->select('
			SELECT COUNT(*) FROM '.$documents.' d
			WHERE
				d.createdAt < '.$database->api->quote($threshold).' AND (
					d.status != '.$database->api->quote(Document::IMPORTED).' OR (
						d.type != '.$database->api->quote(Document::INVOICE).' AND
						EXISTS (SELECT 1 FROM '.$files.' f WHERE f.document = d.id)
					)
				)
		')->fetchColumn();

	}

	/**
	 * Le ménage de la base connectée, qui rend le nombre de documents traités. Un document qui n'a pas
	 * été importé disparaît avec ses lignes et ses fichiers (M-2). Un document importé garde sa ligne,
	 * qui refuse un second import (R-12) et porte le lien avec la vente, et perd ses fichiers (M-3),
	 * sauf une facture (M-4, R-56) : elle n'a que son PDF, `create()` refusant un PDF accompagné et la
	 * lecture une facture en photos (r2). La vente, ses articles, ses règlements et les correspondances
	 * ne sont pas lus (M-7).
	 *
	 * Chaque document se traite dans sa transaction, relu sous verrou : un ménage interrompu laisse
	 * des documents entiers, traités ou non (CL-95). Seules les lignes s'effacent ici, les médias
	 * passent par `FileLib::cleanMedia()`.
	 */
	public static function cleanStructure(\structure\Structure $eStructure): int {

		$cDocument = Document::model()
			->select(['id'])
			->whereCreatedAt('<', self::getCleanThreshold())
			->or(
				fn() => $this->whereStatus('!=', Document::IMPORTED),
				fn() => $this
					->whereType('!=', Document::INVOICE)
					->where(new FileModel()->whereDocument(new \Sql('m1.id'))->existsSql()),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cDocument as $eDocument) {

			self::cleanDocument($eDocument);

			\selling\ExternalRegisterLib::synchronizeDocument($eStructure, $eDocument['id']);

		}

		return $cDocument->count();

	}

	private static function cleanDocument(Document $eDocument): void {

		Document::model()->beginTransaction();

		try {

			$eDocumentLocked = Document::model()
				->select(['id', 'status', 'type'])
				->whereId($eDocument['id'])
				->getForUpdate();

			if($eDocumentLocked->notEmpty()) {

				if($eDocumentLocked['status'] !== Document::IMPORTED) {
					LineLib::deleteByDocument($eDocumentLocked);
					FileLib::deleteByDocument($eDocumentLocked);
					self::delete($eDocumentLocked);
				} else if($eDocumentLocked['type'] !== Document::INVOICE) {
					FileLib::deleteByDocument($eDocumentLocked);
				}

			}

		} catch(\Throwable $exception) {
			Document::model()->rollBack();
			throw $exception;
		}

		Document::model()->commit();

	}

	public static function getCleanThreshold(): string {

		return date('Y-m-d H:i:s', \Clock::shift('-'.ExternalSetting::CLEAN_DELAY));

	}

	/**
	 * La commission imprimée par chaque document importé, par vente. Elle n'est ni déduite
	 * de la vente ni réglée (`commission`, external.yml).
	 *
	 * @return float[] [id de vente => commission]
	 */
	public static function getCommissionBySale(): array {

		return Document::model()
			->select(['sale', 'commission'])
			->whereStatus(Document::IMPORTED)
			->whereSale('!=', NULL)
			->whereCommission('>', 0)
			->getCollection(index: 'sale')
			->makeArray(fn(Document $eDocument) => $eDocument['commission'], preserveKeys: TRUE);

	}

}
?>
