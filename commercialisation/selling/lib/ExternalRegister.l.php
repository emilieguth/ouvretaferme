<?php
namespace selling;

/**
 * Le registre des documents de vente déposés dans tout le parc (lot registre du chantier ticket-balance).
 * Une ligne s'écrit après chaque geste sur un document, hors de sa transaction, et après ceux qui la
 * changent hors du package : la vente supprimée, l'avoir, le ménage. Aucune passe ne la rattrape : le
 * parcours du parc ne sert qu'à remplir l'existant et à réparer une structure, par un script (décidé le
 * 2026-10-12). Aucune requête ne joint la base commune et celle d'une structure : chaque base se lit
 * seule, le registre s'écrit ensuite par ses identifiants.
 */
class ExternalRegisterLib extends ExternalRegisterCrud {

	// Le registre ne garde pas un document supprimé au-delà (G-4)
	const DELETED_MONTHS = 12;

	// Les valeurs comparées entre la lecture et la valeur actuelle, avec leur bit dans `corrected`, dans
	// l'ordre où l'écran les nomme. Les lignes se comparent à part, par leur empreinte.
	const CORRECTED = [
		'amountIncludingVat' => ExternalRegister::AMOUNT,
		'vat' => ExternalRegister::VAT,
		'date' => ExternalRegister::DATE,
		'cash' => ExternalRegister::CASH,
		'nonCash' => ExternalRegister::NON_CASH,
		'tickets' => ExternalRegister::TICKETS,
	];

	// Les clés de `DocumentLib::getDoubts()` et leur bit dans `doubts`. Le prix inhabituel d'un article
	// (`LineLib::getPricesUsualByDocument()`) n'en est pas une : il se marque à l'écran sans se compter ici,
	// et une clé absente de cette liste lèverait à l'enregistrement de la lecture
	const DOUBTS = [
		'amount' => ExternalRegister::AMOUNT_GAP,
		'remainder' => ExternalRegister::REMAINDER,
		'numbers' => ExternalRegister::NUMBERS,
		'weight' => ExternalRegister::WEIGHT,
		'vat' => ExternalRegister::VAT_GAP,
	];

	const STATUSES = [
		ExternalRegister::READING,
		ExternalRegister::UNREADABLE,
		ExternalRegister::FAILED,
		ExternalRegister::REFUSED,
		ExternalRegister::READ,
		ExternalRegister::ABANDONED,
		ExternalRegister::IMPORTED,
		ExternalRegister::CREDITED,
		ExternalRegister::SALE_DELETED,
		ExternalRegister::DELETED,
	];

	// Les états où le document garde ses lignes : un abandon et un refus les effacent, et leur absence
	// ne dit rien d'une correction
	const STATUSES_WITH_LINES = [
		ExternalRegister::READ,
		ExternalRegister::IMPORTED,
		ExternalRegister::CREDITED,
		ExternalRegister::SALE_DELETED,
	];

	const PER_PAGE = 100;

	// Les options du filtre « Doutes et corrections » : les doutes de la lecture, puis une valeur ou une ligne corrigée
	const DOUBTS_SEARCH = ['amount', 'remainder', 'numbers', 'weight', 'vat', 'value', 'lines'];

	const SALE_SELECTION = ['document', 'type', 'customer' => ['name']];

	// Le dernier doNN qui change une table que lisent la passe et la fiche : do353, qui reconstruit `externalDocument`
	// pour son justificatif (`proof`), colonne que ni l'une ni l'autre ne lit. Une base à ce niveau se lit, même en
	// retard sur une table que le registre ne lit pas. Un doNN qui change l'une d'elles monte cette
	// constante, ce que `testNoLaterMigrationChangesWhatTheRegisterReads` exige.
	const MIGRATION = 353;

	// La passe de minuit lit les colonnes de `SYNCHRONIZE_DOCUMENT`, de `SYNCHRONIZE_LINE`, `document` et `type`
	// de `externalFile`, et `externalDocument.sheet`, créée par do325, qui écarte la vente d'un adhérent d'une
	// feuille AmapJ : elle tient donc les lignes d'une base à ce niveau. Un doNN qui ajoute l'une de ces colonnes
	// monte cette constante, ce que `testNoLaterMigrationAddsWhatThePassReads` exige.
	const MIGRATION_SYNCHRONIZE = 325;

	// Jamais l'émetteur ni le client imprimés : le registre ne garde aucune personne
	const SYNCHRONIZE_DOCUMENT = [
		'id', 'type', 'status', 'refusal', 'software', 'sale',
		'date', 'amountIncludingVat', 'vat', 'cash', 'nonCash', 'tickets',
		'createdAt', 'createdBy'
	];

	// Ce que l'empreinte d'une ligne lit (`getFingerprint()`) : une correction de l'un d'eux réécrit le registre
	const FINGERPRINT = ['number', 'label', 'quantity', 'unit', 'amountIncludingVat'];

	const SYNCHRONIZE_LINE = ['id', 'document', 'position', 'number', 'label', 'quantity', 'unit', 'amountIncludingVat', 'product', 'free'];

	/**
	 * Ouvre la base de la structure sans la migrer, et dit si elle se lit. Une base absente, ou en retard
	 * sur les tables que lit l'appelant (`MIGRATION` pour la fiche, `MIGRATION_SYNCHRONIZE` pour la passe),
	 * ne se lit pas : la migrer ici jouerait du DDL depuis
	 * la passe ou un écran de l'administration (G-9, CL-112).
	 *
	 * `$bases` vient de `\external\DocumentLib::getBases()`, lu une fois par l'appelant.
	 */
	public static function connect(\structure\Structure $eStructure, array $bases, int $migration = self::MIGRATION): bool {

		$eStructure->expects(['id', 'version']);

		if(
			array_key_exists($eStructure['id'], $bases) === FALSE or
			$eStructure['version'] < $migration * 10
		) {
			return FALSE;
		}

		// Une structure posée comme connectée ne prouve pas que sa base est ouverte, et connectDatabase()
		// s'arrêterait alors sans rien faire
		\structure\Structure::resetConnected();
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		return TRUE;

	}

	/**
	 * Le parcours du parc, ou des seules structures de `$structureIdsSearched` : chaque base se compte
	 * d'abord en SQL brut, et seule s'ouvre celle qui a un document ou déjà une ligne au registre. Rend le
	 * nombre de structures dont la base n'a pas pu se lire : leurs lignes restent telles quelles, rien n'y
	 * passe supprimé sur une base qu'on n'a pas vue (G-4).
	 */
	public static function synchronize(array $structureIdsSearched = []): int {

		$bases = \external\DocumentLib::getBases();

		if($structureIdsSearched !== []) {
			$bases = array_intersect_key($bases, array_flip($structureIdsSearched));
		}

		$structureIdsRegistered = ExternalRegister::model()
			->select(['structure'])
			->whereStructure('IN', $structureIdsSearched, if: $structureIdsSearched !== [])
			->group('structure')
			->getCollection()
			->getColumnCollection('structure')
			->getIds();

		$structureIds = [];

		foreach($bases as $structureId => $base) {

			if(
				in_array($structureId, $structureIdsRegistered) or
				\external\DocumentLib::countByBase($base) !== []
			) {
				$structureIds[] = $structureId;
			}

		}

		// Une structure qui a des lignes et plus de base ne se lit pas : elle compte parmi les échecs
		$failedIds = array_values(array_diff($structureIdsRegistered, array_keys($bases)));

		$cStructure = ($structureIds === []) ? new \Collection() : \structure\Structure::model()
			->select(['id', 'version', 'producerType'])
			->whereId('IN', $structureIds)
			->getCollection();

		foreach($cStructure as $eStructure) {

			try {

				if(self::connect($eStructure, $bases, self::MIGRATION_SYNCHRONIZE) === FALSE) {
					$failedIds[] = $eStructure['id'];
					continue;
				}

				self::synchronizeStructure($eStructure);

			} catch(\Exception) {
				$failedIds[] = $eStructure['id'];
			}

		}

		return count($failedIds);

	}

	/**
	 * Le registre après un geste sur un document, appelé hors de la transaction du geste et sur la base
	 * déjà ouverte : un registre qui lève n'annule pas le geste, et la ligne reste fausse jusqu'au geste
	 * suivant ou au script qui répare la structure (CL-111). `$read` recopie les valeurs du document dans
	 * les valeurs lues, ce que seul le moment de la lecture connaît, et `$typed` dit si la lecture a rendu
	 * un type (R-3). Le message de l'exception ne se journalise pas, il peut citer ces valeurs.
	 */
	public static function synchronizeDocument(\structure\Structure $eStructure, int $documentId, bool $read = FALSE, bool $typed = TRUE): void {

		try {

			// Le script de remplissage ou un geste concurrent peut créer la ligne entre la lecture du registre
			// et son écriture : elle existe alors, et le second passage la met à jour
			try {
				self::synchronizeStructure($eStructure, $documentId, $read, $typed);
			} catch(\DuplicateException) {
				self::synchronizeStructure($eStructure, $documentId, $read, $typed);
			}

		} catch(\Throwable $exception) {
			trigger_error('External register not written for document #'.$documentId.' of structure #'.$eStructure['id'].' ('.get_class($exception).')', E_USER_WARNING);
		}

	}

	/**
	 * Aligne les lignes d'une structure, ou d'un seul de ses documents, sur sa base, déjà ouverte. Trois
	 * lectures dans la base de la structure, deux dans la base commune, puis l'écriture des seules
	 * propriétés qui ont changé.
	 */
	public static function synchronizeStructure(\structure\Structure $eStructure, ?int $documentId = NULL, bool $read = FALSE, bool $typed = TRUE): void {

		$now = \Clock::datetime();

		$properties = self::SYNCHRONIZE_DOCUMENT;

		// Le contrôle de la lecture demande en plus ce qu'attend `DocumentLib::getControl()`, dont la base de
		// prix d'une commande. Il n'a lieu que sur la base d'un geste, que sa connexion a migrée
		if($read) {
			$properties = array_merge($properties, ['taxes', 'vatRates', 'vatPrinted', 'scale', 'report', 'documentDate', 'pricing']);
		}

		// La vente d'un adhérent d'une feuille AmapJ n'est pas un document déposé : la feuille seule y entre
		$cDocument = \external\Document::model()
			->select($properties)
			->whereId($documentId, if: $documentId !== NULL)
			->whereSheet(NULL)
			->getCollection(index: 'id');

		$files = self::getFiles($documentId);
		$linesByDocument = self::getLines($documentId);
		$sales = self::getSales(self::getSaleIds($cDocument));

		$cExternalRegister = ExternalRegister::model()
			->select(ExternalRegister::getSelection())
			->whereStructure($eStructure)
			->whereDocument($documentId, if: $documentId !== NULL)
			->getCollection(index: 'document');

		$excluded = \company\CompanyLib::isExcludedFromRegister($eStructure);

		foreach($cDocument as $eDocument) {

			if($cExternalRegister->offsetExists($eDocument['id'])) {
				$eExternalRegister = $cExternalRegister[$eDocument['id']];
			} else {
				$eExternalRegister = new ExternalRegister([
					'structure' => $eStructure,
					'document' => $eDocument['id'],
					'type' => NULL,
					'readAt' => NULL,
					'readDate' => NULL,
					'readAmountIncludingVat' => NULL,
					'readVat' => NULL,
					'readCash' => NULL,
					'readNonCash' => NULL,
					'readTickets' => NULL,
					'readLines' => NULL,
					'doubts' => new \Set(),
					'filesErasedAt' => NULL,
					// Hors d'un geste, la ligne naît sur un document peut-être déjà avancé, sans savoir quand : le
					// statut prend la date du dépôt, que l'écran ne répète pas
					'statusAt' => ($documentId === NULL) ? $eDocument['createdAt'] : $now,
				]);
			}

			$cLine = $linesByDocument[$eDocument['id']] ?? new \Collection();

			$values = self::getValues($eDocument, $eExternalRegister, $cLine, $files[$eDocument['id']] ?? NULL, $sales, $now);
			$values['excluded'] = $excluded;

			if($read) {
				$values = array_merge($values, self::getValuesRead($eStructure, $eDocument, $cLine, $now, $typed));
			}

			self::write($eExternalRegister, $values, $now, self::getFingerprints($cLine));

		}

		// Un document qui n'est plus dans sa base a été effacé par le ménage : la ligne le dit, puis s'en va
		// avec les autres supprimés
		foreach($cExternalRegister as $eExternalRegister) {

			if(
				$cDocument->offsetExists($eExternalRegister['document']) or
				$eExternalRegister['status'] === ExternalRegister::DELETED
			) {
				continue;
			}

			self::write($eExternalRegister, [
				'status' => ExternalRegister::DELETED,
				'statusAt' => $now,
				'deletedAt' => $now,
				'files' => 0,
			], $now);

		}

	}

	/**
	 * Le registre après la suppression d'une vente ou la création d'un avoir, qui ne touchent pas au
	 * document : le statut d'un document importé ne dépend que de sa vente, et se lit en base commune sans
	 * ouvrir celle de la structure. Même contrat que `synchronizeDocument()` : appelé après la transaction
	 * du geste, il ne lève jamais (CL-111).
	 */
	public static function synchronizeSales(\structure\Structure $eStructure, array $saleIds): void {

		if($saleIds === []) {
			return;
		}

		try {

			$cExternalRegister = ExternalRegister::model()
				->select(ExternalRegister::getSelection())
				->whereStructure($eStructure)
				->whereSale('IN', $saleIds)
				->whereStatus('IN', [ExternalRegister::IMPORTED, ExternalRegister::CREDITED, ExternalRegister::SALE_DELETED])
				->getCollection();

			if($cExternalRegister->empty()) {
				return;
			}

			$now = \Clock::datetime();
			$sales = self::getSales($cExternalRegister->getColumnCollection('sale')->getIds());

			foreach($cExternalRegister as $eExternalRegister) {

				$status = self::getStatusBySale($eExternalRegister['sale']['id'], $sales);

				if($status === $eExternalRegister['status']) {
					continue;
				}

				self::write($eExternalRegister, [
					'status' => $status,
					'statusAt' => $now,
				], $now);

			}

		} catch(\Throwable $exception) {
			trigger_error('External register not written for sales #'.implode(', #', $saleIds).' of structure #'.$eStructure['id'].' ('.get_class($exception).')', E_USER_WARNING);
		}

	}

	/**
	 * Le nombre de fichiers de chaque document, et s'il y a un PDF ou une feuille AmapJ en .xls parmi eux.
	 *
	 * @return array<int, array{count: int, pdf: bool, xls: bool}>
	 */
	private static function getFiles(?int $documentId): array {

		$cFile = \external\File::model()
			->select([
				'document',
				'count' => new \Sql('COUNT(*)', 'int'),
				'pdf' => new \Sql('SUM(type = "'.\external\File::PDF.'")', 'int'),
				'xls' => new \Sql('SUM(type = "'.\external\File::XLS.'")', 'int'),
			])
			->whereDocument($documentId, if: $documentId !== NULL)
			->group('document')
			->getCollection();

		$files = [];

		foreach($cFile as $eFile) {
			$files[$eFile['document']['id']] = [
				'count' => $eFile['count'],
				'pdf' => ($eFile['pdf'] > 0),
				'xls' => ($eFile['xls'] > 0),
			];
		}

		return $files;

	}

	/**
	 * Les lignes de chaque document, dans l'ordre du document.
	 *
	 * @return array<int, \Collection>
	 */
	private static function getLines(?int $documentId): array {

		$cLine = \external\Line::model()
			->select(self::SYNCHRONIZE_LINE)
			->whereDocument($documentId, if: $documentId !== NULL)
			->sort(['document' => SORT_ASC, 'position' => SORT_ASC])
			->getCollection();

		$linesByDocument = [];

		foreach($cLine as $eLine) {
			$linesByDocument[$eLine['document']['id']] ??= new \Collection();
			$linesByDocument[$eLine['document']['id']][] = $eLine;
		}

		return $linesByDocument;

	}

	private static function getSaleIds(\Collection $cDocument): array {

		$saleIds = [];

		foreach($cDocument as $eDocument) {
			if($eDocument['sale']->notEmpty()) {
				$saleIds[] = $eDocument['sale']['id'];
			}
		}

		return $saleIds;

	}

	/**
	 * Parmi `$saleIds`, les ventes encore en base commune, et celles qu'un avoir corrige.
	 *
	 * @return array{existing: int[], credited: int[]}
	 */
	private static function getSales(array $saleIds): array {

		if($saleIds === []) {
			return ['existing' => [], 'credited' => []];
		}

		$cSale = Sale::model()
			->select(['id'])
			->whereId('IN', $saleIds)
			->getCollection(index: 'id');

		$credited = SaleLib::getCreditNotes($cSale)
			->getColumnCollection('duplicateOf')
			->getIds();

		return ['existing' => $cSale->getIds(), 'credited' => $credited];

	}

	private static function getValues(\external\Document $eDocument, ExternalRegister $eExternalRegister, \Collection $cLine, ?array $files, array $sales, string $now): array {

		$status = self::getStatus($eDocument, $sales);

		$values = [
			'type' => self::getType($eDocument, $eExternalRegister),
			'files' => $files['count'] ?? 0,
			'depositedAt' => $eDocument['createdAt'],
			'depositedBy' => $eDocument['createdBy'],
			'refusal' => $eDocument['refusal'],
			'software' => $eDocument['software'],
			'date' => $eDocument['date'],
			'amountIncludingVat' => $eDocument['amountIncludingVat'],
			'vat' => $eDocument['vat'],
			'cash' => $eDocument['cash'],
			'nonCash' => $eDocument['nonCash'],
			'tickets' => $eDocument['tickets'],
			'sale' => $eDocument['sale'],
			'status' => $status,
			'linesProduct' => 0,
			'linesFree' => 0,
		];

		if(
			$eDocument['type'] === \external\Document::INVOICE and
			$eDocument['status'] !== \external\Document::REFUSED
		) {
			$values['fileType'] = ExternalRegister::PDF;
		} else if($files !== NULL) {

			if($files['pdf']) {
				$values['fileType'] = ExternalRegister::PDF;
			} else if($files['xls']) {
				$values['fileType'] = ExternalRegister::XLS;
			} else {
				$values['fileType'] = ExternalRegister::PHOTO;
			}

		} else if($eExternalRegister->exists() === FALSE) {
			$values['fileType'] = ExternalRegister::PHOTO;
		}

		if(in_array($status, [ExternalRegister::IMPORTED, ExternalRegister::CREDITED, ExternalRegister::SALE_DELETED], TRUE)) {
			$values['linesProduct'] = $cLine->find(fn(\external\Line $eLine) => $eLine['product']->notEmpty())->count();
			$values['linesFree'] = $cLine->count() - $values['linesProduct'];
		}

		// Un document importé dont les fichiers ont disparu les a perdus au ménage d'un an (T-10)
		if(
			$files === NULL and
			$eDocument['status'] === \external\Document::IMPORTED and
			$eExternalRegister->exists() and
			$eExternalRegister['filesErasedAt'] === NULL
		) {
			$values['filesErasedAt'] = $now;
		}

		if($eExternalRegister->exists() and $eExternalRegister['status'] !== $status) {
			$values['statusAt'] = $now;
		}

		return $values;

	}

	private static function getStatus(\external\Document $eDocument, array $sales): string {

		if($eDocument['status'] !== \external\Document::IMPORTED) {

			return match($eDocument['status']) {
				\external\Document::READING => ExternalRegister::READING,
				\external\Document::UNREADABLE => ExternalRegister::UNREADABLE,
				\external\Document::FAILED => ExternalRegister::FAILED,
				\external\Document::REFUSED => ExternalRegister::REFUSED,
				\external\Document::READ => ExternalRegister::READ,
				\external\Document::ABANDONED => ExternalRegister::ABANDONED,
			};

		}

		// Une feuille AmapJ importée par adhérent n'a pas de vente à elle, ses adhérents en ont une chacun
		if($eDocument['sale']->empty()) {
			return ExternalRegister::IMPORTED;
		}

		return self::getStatusBySale($eDocument['sale']['id'], $sales);

	}

	private static function getStatusBySale(int $saleId, array $sales): string {

		if(in_array($saleId, $sales['existing']) === FALSE) {
			return ExternalRegister::SALE_DELETED;
		}

		if(in_array($saleId, $sales['credited'])) {
			return ExternalRegister::CREDITED;
		}

		return ExternalRegister::IMPORTED;

	}

	/**
	 * Le type ne se lit que sur un document lu : avant, il garde sa valeur par défaut sans que rien l'ait
	 * lu. Un document refusé garde celui que sa lecture a rendu, que seul le moment de la lecture connaît
	 * (`getValuesRead()`, R-3) ; hors de ce moment, seul un refus qui suppose un type le donne, une nature
	 * refusée (devis, brouillon…) pouvant n'en avoir aucun.
	 */
	private static function getType(\external\Document $eDocument, ExternalRegister $eExternalRegister): ?string {

		if(in_array($eDocument['status'], [\external\Document::READING, \external\Document::UNREADABLE, \external\Document::FAILED], TRUE)) {
			return NULL;
		}

		if($eDocument['status'] !== \external\Document::REFUSED) {
			return $eDocument['type'];
		}

		if($eExternalRegister['type'] !== NULL) {
			return $eExternalRegister['type'];
		}

		return in_array($eDocument['refusal'], [\external\Document::PURCHASE, \external\Document::PHOTO_INVOICE, \external\Document::NOT_CLOSED], TRUE) ? $eDocument['type'] : NULL;

	}

	/**
	 * Les valeurs lues, recopiées du document au moment où la lecture vient de l'écrire, et les doutes que
	 * la lecture laisse sur un ticket de balance. La dernière lecture gagne (CL-108).
	 */
	private static function getValuesRead(\structure\Structure $eStructure, \external\Document $eDocument, \Collection $cLine, string $now, bool $typed): array {

		$doubts = new \Set();

		if($eDocument['status'] === \external\Document::READ) {

			$cLineControl = \external\LineLib::getByDocument($eDocument);

			foreach(array_keys(\external\DocumentLib::getControl($eDocument, $cLineControl, $eStructure)['doubts']) as $doubt) {
				$doubts->value(self::DOUBTS[$doubt], TRUE);
			}

		}

		$values = [
			'readAt' => $now,
			'readDate' => $eDocument['date'],
			'readAmountIncludingVat' => $eDocument['amountIncludingVat'],
			'readVat' => $eDocument['vat'],
			'readCash' => $eDocument['cash'],
			'readNonCash' => $eDocument['nonCash'],
			'readTickets' => $eDocument['tickets'],
			'readLines' => self::getFingerprints($cLine),
			'doubts' => $doubts,
		];

		if($eDocument['status'] === \external\Document::REFUSED) {
			$values['type'] = $typed ? $eDocument['type'] : NULL;
		}

		return $values;

	}

	/**
	 * Chaque ligne réduite à ce que le registre garde (f1b) : numéro, quantité, unité, montant, et
	 * l'empreinte de la ligne entière, libellé compris, qui dit si elle a changé sans recopier le libellé.
	 *
	 * @return list<array{number: ?string, quantity: ?float, unit: ?int, amount: ?float, fingerprint: string}>
	 */
	public static function getFingerprints(\Collection $cLine): array {

		$lines = [];

		foreach($cLine as $eLine) {

			$unit = $eLine['unit']->empty() ? NULL : $eLine['unit']['id'];

			$lines[] = [
				'number' => $eLine['number'],
				'quantity' => $eLine['quantity'],
				'unit' => $unit,
				'amount' => $eLine['amountIncludingVat'],
				'fingerprint' => self::getFingerprint($eLine['number'], $eLine['label'], $eLine['quantity'], $unit, $eLine['amountIncludingVat']),
			];

		}

		return $lines;

	}

	public static function getFingerprint(?string $number, string $label, ?float $quantity, ?int $unit, ?float $amount): string {

		return substr(sha1(json_encode([$number, $label, ($quantity === NULL) ? NULL : round($quantity, 3), $unit, ($amount === NULL) ? NULL : round($amount, 2)])), 0, 8);

	}

	/**
	 * Pose les valeurs sur la ligne et n'écrit que celles qui ont changé, `corrected` recalculé sur la
	 * ligne complétée. `$currentLines` ne s'écrit pas : les lignes actuelles se lisent dans la base de la
	 * structure, le registre n'en garde que la comparaison.
	 */
	private static function write(ExternalRegister $eExternalRegister, array $values, string $now, ?array $currentLines = NULL): void {

		$propertiesChanged = [];

		foreach($values as $property => $value) {

			if($eExternalRegister->exists() and self::isSame($eExternalRegister[$property], $value)) {
				continue;
			}

			$eExternalRegister[$property] = $value;
			$propertiesChanged[] = $property;

		}

		$corrected = self::getCorrected($eExternalRegister, $currentLines);

		if($eExternalRegister->exists() === FALSE or self::isSame($eExternalRegister['corrected'], $corrected) === FALSE) {
			$eExternalRegister['corrected'] = $corrected;
			$propertiesChanged[] = 'corrected';
		}

		if($eExternalRegister->exists() === FALSE) {
			$eExternalRegister['updatedAt'] = $now;
			self::create($eExternalRegister);
			return;
		}

		if($propertiesChanged === []) {
			return;
		}

		$eExternalRegister['updatedAt'] = $now;
		$propertiesChanged[] = 'updatedAt';

		self::update($eExternalRegister, $propertiesChanged);

	}

	/**
	 * Une valeur lue différente de la valeur actuelle. Une ligne sans date de lecture n'a pas de valeurs
	 * lues, parce que le document a été lu avant que le registre existe, et rien n'y est alors tenu pour
	 * corrigé (T-9). Une valeur que la lecture n'a pas trouvée et que la structure a saisie complète le
	 * document, elle ne corrige rien. Les lignes se comparent par leur empreinte, tant que le document
	 * les garde ; `$currentLines` est NULL quand la ligne passe supprimée, qui garde sa comparaison.
	 */
	private static function getCorrected(ExternalRegister $eExternalRegister, ?array $currentLines): \Set {

		if($currentLines === NULL) {
			return $eExternalRegister['corrected'];
		}

		$corrected = new \Set();

		if($eExternalRegister['readAt'] === NULL) {
			return $corrected;
		}

		foreach(self::CORRECTED as $property => $bit) {

			$read = $eExternalRegister['read'.ucfirst($property)];

			if($read !== NULL and self::isSame($read, $eExternalRegister[$property]) === FALSE) {
				$corrected->value($bit, TRUE);
			}

		}

		if(
			$eExternalRegister['readLines'] !== NULL and
			in_array($eExternalRegister['status'], self::STATUSES_WITH_LINES, TRUE)
		) {

			$fingerprintsRead = array_column($eExternalRegister['readLines'], 'fingerprint');
			$fingerprintsCurrent = array_column($currentLines, 'fingerprint');

			sort($fingerprintsRead);
			sort($fingerprintsCurrent);

			if($fingerprintsRead !== $fingerprintsCurrent) {
				$corrected->value(ExternalRegister::LINES, TRUE);
			}

		}

		return $corrected;

	}

	private static function isSame(mixed $value, mixed $valueNew): bool {

		if($value instanceof \Set) {
			return ($value->get() === $valueNew->get());
		}

		if($value instanceof \Element) {
			return ($value->empty() ? NULL : $value['id']) === ($valueNew->empty() ? NULL : $valueNew['id']);
		}

		if($value === NULL or $valueNew === NULL) {
			return ($value === $valueNew);
		}

		if(is_array($value)) {
			return ($value === $valueNew);
		}

		return ((string)$value === (string)$valueNew);

	}

	/**
	 * Pose la recherche de l'écran sur le modèle, sauf les filtres de `$propertiesExclude` : chaque option
	 * d'un filtre porte le nombre de documents qu'elle trouverait sous tous les autres filtres.
	 */
	private static function applySearch(\Search $search, array $propertiesExclude = []): ExternalRegisterModel {

		$filters = $search->getFiltered($propertiesExclude);

		$mExternalRegister = ExternalRegister::model()->whereExcluded(FALSE);

		if(isset($filters['id'])) {
			$mExternalRegister->whereStructure($filters['id']);
		}

		if(isset($filters['name'])) {
			$mExternalRegister->whereStructure('IN', new \structure\StructureModel()
				->select('id')
				->whereName('LIKE', '%'.$filters['name'].'%')
				->getSql());
		}

		if(isset($filters['type'])) {
			$mExternalRegister->whereType($filters['type']);
		}

		if(isset($filters['status'])) {
			$mExternalRegister->whereStatus($filters['status']);
		}

		if(isset($filters['doubt'])) {
			$mExternalRegister->where(self::getDoubtCondition($filters['doubt']));
		}

		return $mExternalRegister;

	}

	/**
	 * Un filtre « Doutes et corrections » : un doute de la lecture, une valeur corrigée, quelle qu'elle
	 * soit, ou une ligne corrigée.
	 */
	private static function getDoubtCondition(string $doubt): string {

		if($doubt === 'value') {
			return '(corrected & '.array_sum(self::CORRECTED).') != 0';
		}

		if($doubt === 'lines') {
			return '(corrected & '.ExternalRegister::LINES.') != 0';
		}

		return '(doubts & '.self::DOUBTS[$doubt].') != 0';

	}

	/**
	 * Une page de la liste de l'écran, les derniers dépôts en tête.
	 */
	public static function getForAdmin(\Search $search, int $page): \Collection {

		return self::applySearch($search)
			->select(ExternalRegister::getSelection() + [
				'structure' => ['name'],
				'depositedBy' => ['firstName', 'lastName'],
				'sale' => self::SALE_SELECTION,
			])
			->sort(['depositedAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection($page * self::PER_PAGE, self::PER_PAGE);

	}

	/**
	 * Les documents auxquels la lecture a rendu un type, que seul le registre garde : un document refusé
	 * porte le type par défaut du dépôt quand la lecture n'en a pas rendu (R-3).
	 */
	public static function getTypedByDocuments(\structure\Structure $eStructure, \Collection $cDocument): array {

		if($cDocument->empty()) {
			return [];
		}

		return ExternalRegister::model()
			->whereStructure($eStructure)
			->whereDocument('IN', $cDocument->getIds())
			->whereType('!=', NULL)
			->getColumn('document');

	}

	/**
	 * La ligne de la fiche d'un document.
	 */
	public static function getForSheet(int $id): ExternalRegister {

		$eExternalRegister = ExternalRegister::model()
			->select(ExternalRegister::getSelection() + [
				'structure' => ['name', 'version'],
				'depositedBy' => ['firstName', 'lastName'],
				'sale' => self::SALE_SELECTION,
			])
			->whereId($id)
			->get();

		if($eExternalRegister->empty()) {
			return $eExternalRegister;
		}

		$eExternalRegister['readAmountLines'] = ($eExternalRegister['readLines'] === NULL) ?
			NULL :
			round(array_sum(array_column($eExternalRegister['readLines'], 'amount')), 2);

		return $eExternalRegister;

	}

	/**
	 * Les structures qui ont déposé au moins un document, et les documents déposés, pour la carte de la
	 * bêta dans les statistiques. Un document disparu de sa base ne compte plus.
	 */
	public static function countForStatistics(): array {

		return ExternalRegister::model()
			->select([
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
				'documents' => new \Sql('COUNT(*)', 'int'),
			])
			->whereExcluded(FALSE)
			->whereStatus('!=', ExternalRegister::DELETED)
			->get()
			->extracts(['structures', 'documents']);

	}

	/**
	 * Les documents de chaque structure, pour le détail de la bêta dans les statistiques. Les déposés sont
	 * ceux de countForStatistics(), dont leur somme redonne le total de la carte ; les importés en sont
	 * l'usage, un document lu puis abandonné, refusé ou illisible ne devenant pas une vente.
	 *
	 * @return array{deposited: array<int, int>, imported: array<int, int>} Les deux nombres par id de structure
	 */
	public static function countByStructure(): array {

		$statusesImported = array_map(
			fn(string $status) => ExternalRegister::model()->format($status),
			[ExternalRegister::IMPORTED, ExternalRegister::CREDITED]
		);

		$cExternalRegister = ExternalRegister::model()
			->select([
				'structure',
				'deposited' => new \Sql('COUNT(*)', 'int'),
				'imported' => new \Sql('SUM(status IN ('.implode(', ', $statusesImported).'))', 'int'),
			])
			->whereExcluded(FALSE)
			->whereStatus('!=', ExternalRegister::DELETED)
			->group('structure')
			->getCollection();

		$counts = ['deposited' => [], 'imported' => []];

		foreach($cExternalRegister as $eExternalRegister) {
			$counts['deposited'][$eExternalRegister['structure']['id']] = $eExternalRegister['deposited'];
			$counts['imported'][$eExternalRegister['structure']['id']] = $eExternalRegister['imported'];
		}

		return $counts;

	}

	/**
	 * Les nombres de l'écran, sur toute la recherche et jamais sur la page affichée : la phrase, la barre
	 * des statuts et chaque option des filtres.
	 */
	public static function countForAdmin(\Search $search): array {

		$count = fn(string $condition) => new \Sql('COUNT(CASE WHEN '.$condition.' THEN 1 END)', 'int');

		$counts = self::applySearch($search)
			->select([
				'total' => new \Sql('COUNT(*)', 'int'),
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
			])
			->get()
			->extracts(['total', 'structures']);

		$counts['statuses'] = self::countByProperty($search, 'status', self::STATUSES);
		$counts['types'] = self::countByProperty($search, 'type', [ExternalRegister::INVOICE, ExternalRegister::BALANCE, ExternalRegister::RECEIPT, ExternalRegister::ORDER, ExternalRegister::OTHER]);

		$select = [];

		foreach(self::DOUBTS_SEARCH as $doubt) {
			$select[$doubt] = $count(self::getDoubtCondition($doubt));
		}

		$counts['doubts'] = self::applySearch($search, ['doubt'])
			->select($select)
			->get()
			->extracts(self::DOUBTS_SEARCH);

		// La barre va du plus rassurant au plus urgent ; sa piste nue porte ce qui n'accuse pas le document
		$statuses = $counts['statuses'];

		$counts['parts'] = [
			'imported' => $statuses[ExternalRegister::IMPORTED] + $statuses[ExternalRegister::CREDITED],
			'read' => $statuses[ExternalRegister::READ],
			'refused' => $statuses[ExternalRegister::REFUSED] + $statuses[ExternalRegister::UNREADABLE],
		];

		$counts['percents'] = [];

		foreach($counts['parts'] as $part => $value) {
			$counts['percents'][$part] = ($counts['total'] > 0) ? round($value / $counts['total'] * 100, 2) : 0;
		}

		return $counts;

	}

	/**
	 * Le nombre de documents de chaque valeur d'une propriété, sous tous les autres filtres.
	 */
	private static function countByProperty(\Search $search, string $property, array $values): array {

		$counts = array_fill_keys($values, 0);

		$cExternalRegister = self::applySearch($search, [$property])
			->select([
				$property,
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->where($property.' IS NOT NULL')
			->group($property)
			->getCollection();

		foreach($cExternalRegister as $eExternalRegister) {
			$counts[$eExternalRegister[$property]] = $eExternalRegister['count'];
		}

		return $counts;

	}

	/**
	 * Le document dans la base de sa structure, déjà ouverte par `connect()`, avec ses lignes, ses
	 * fichiers et, pour un rapport Z, les tickets déjà importés qu'il retire. Jamais l'émetteur ni le
	 * client imprimés. Vide quand il n'y est plus (CL-112).
	 */
	public static function getDocument(ExternalRegister $eExternalRegister): \external\Document {

		$eDocument = \external\Document::model()
			->select([
				'id', 'type', 'status', 'refusal', 'number', 'software', 'report', 'scale', 'taxes',
				'date', 'documentDate', 'amountIncludingVat', 'vat', 'cash', 'nonCash', 'tickets', 'sale', 'createdAt'
			])
			->whereId($eExternalRegister['document'])
			->get();

		if($eDocument->empty()) {
			return $eDocument;
		}

		$eDocument['cLine'] = \external\LineLib::getByDocument($eDocument);
		$eDocument['cFile'] = \external\FileLib::getByDocument($eDocument);
		$eDocument['amountLines'] = round($eDocument['cLine']->sum('amountIncludingVat'), 2);

		$eDocument['cDocumentDeducted'] = ($eDocument['type'] === \external\Document::BALANCE) ?
			\external\DocumentLib::getDeducted($eDocument) :
			new \Collection();

		// Sur un document à importer, la colonne Produit dit l'association que la structure se voit proposer
		$eDocument['suggestions'] = ($eDocument['status'] === \external\Document::READ) ?
			\external\MappingLib::getSuggestions($eExternalRegister['structure'], $eDocument['cLine']) :
			[];

		$eDocument['linesProduct'] = $eDocument['cLine']->find(fn(\external\Line $eLine) => $eLine['product']->notEmpty() or array_key_exists($eLine['position'], $eDocument['suggestions']))->count();
		$eDocument['linesFree'] = $eDocument['cLine']->find(fn(\external\Line $eLine) => $eLine['free'])->count();

		return $eDocument;

	}

	/**
	 * La vente du document, ses règlements et ses avoirs, en base commune.
	 */
	public static function getSale(ExternalRegister $eExternalRegister): Sale {

		if($eExternalRegister['sale']->empty()) {
			return new Sale();
		}

		$eSale = Sale::model()
			->select([
				'id', 'document', 'type', 'priceIncludingVat', 'paymentStatus',
				'customer' => ['name', 'type'],
			])
			->whereId($eExternalRegister['sale'])
			->get();

		if($eSale->empty()) {
			return $eSale;
		}

		$eSale['cPayment'] = \payment\PaymentTransactionLib::getAll($eSale, ['amountIncludingVat', 'status', 'method' => ['name']])
			->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID);
		$eSale['cSaleCredit'] = SaleLib::getCreditNotes(new \Collection([$eSale]));

		return $eSale;

	}

	/**
	 * Une page du document, cherchée parmi les siennes : l'identifiant vient de l'adresse.
	 */
	public static function getFile(ExternalRegister $eExternalRegister, int $fileId): \external\File {

		return \external\File::model()
			->select(['id', 'type', 'hash', 'position'])
			->whereId($fileId)
			->whereDocument($eExternalRegister['document'])
			->get();

	}

	/**
	 * Les lignes de la fiche (f1b), dans l'ordre du document : chaque ligne actuelle appariée par son
	 * empreinte à une ligne lue, et chaque ligne lue sans paire à sa place, retirée. Une ligne retirée et
	 * une ligne ajoutée qui portent le même numéro sont une ligne corrigée. Une ligne sans valeur lue,
	 * parce que lue avant le registre, se montre telle quelle.
	 *
	 * @return list<array{state: string, eLine: \external\Line, read: ?array}>
	 */
	public static function getRows(ExternalRegister $eExternalRegister, \Collection $cLine): array {

		// Un document refusé, illisible ou en lecture n'a pas d'articles acceptés à montrer
		if(in_array($eExternalRegister['status'], self::STATUSES_WITH_LINES, TRUE) === FALSE) {
			return [];
		}

		$linesRead = $eExternalRegister['readLines'];

		if($linesRead === NULL) {

			$rows = [];

			foreach($cLine as $eLine) {
				$rows[] = ['state' => 'same', 'eLine' => $eLine, 'read' => NULL];
			}

			return $rows;

		}

		$lines = [];

		foreach($cLine as $eLine) {
			$lines[] = $eLine;
		}

		$fingerprints = array_column(self::getFingerprints($cLine), 'fingerprint');

		// Chaque ligne lue prend la première ligne actuelle libre qui porte son empreinte
		$matches = [];
		$taken = [];

		foreach($linesRead as $position => $lineRead) {

			foreach($fingerprints as $index => $fingerprint) {
				if($fingerprint === $lineRead['fingerprint'] and isset($taken[$index]) === FALSE) {
					$matches[$position] = $index;
					$taken[$index] = TRUE;
					break;
				}
			}

		}

		// Une ligne lue retirée et une ligne actuelle ajoutée au même numéro forment une correction
		$corrections = [];

		foreach($linesRead as $position => $lineRead) {

			if(isset($matches[$position]) or $lineRead['number'] === NULL) {
				continue;
			}

			foreach($lines as $index => $eLine) {
				if(isset($taken[$index]) === FALSE and $eLine['number'] === $lineRead['number']) {
					$corrections[$position] = $index;
					$taken[$index] = TRUE;
					break;
				}
			}

		}

		$rows = [];
		$next = 0;

		$emitUntil = function(int $until) use(&$next, &$rows, $lines, $taken): void {
			for(; $next <= $until; $next++) {
				if(isset($taken[$next]) === FALSE) {
					$rows[] = ['state' => 'added', 'eLine' => $lines[$next], 'read' => NULL];
				}
			}
		};

		foreach($linesRead as $position => $lineRead) {

			if(isset($matches[$position])) {
				$emitUntil($matches[$position] - 1);
				$rows[] = ['state' => 'same', 'eLine' => $lines[$matches[$position]], 'read' => $lineRead];
				$next = max($next, $matches[$position] + 1);
			} else if(isset($corrections[$position])) {
				$emitUntil($corrections[$position] - 1);
				$rows[] = ['state' => 'corrected', 'eLine' => $lines[$corrections[$position]], 'read' => $lineRead];
				$next = max($next, $corrections[$position] + 1);
			} else {
				$rows[] = ['state' => 'removed', 'eLine' => new \external\Line(), 'read' => $lineRead];
			}

		}

		$emitUntil(count($lines) - 1);

		return $rows;

	}

	/**
	 * Les unités des lignes lues, qui ne gardent que leur identifiant.
	 */
	public static function getUnits(ExternalRegister $eExternalRegister): \Collection {

		$unitIds = array_values(array_unique(array_filter(array_column($eExternalRegister['readLines'] ?? [], 'unit'))));

		if($unitIds === []) {
			return new \Collection();
		}

		return \product\Unit::model()
			->select(array_merge(['id'], \external\LineLib::UNIT_SELECTION))
			->whereId('IN', $unitIds)
			->getCollection(index: 'id');

	}

	/**
	 * Un document supprimé reste douze mois au registre (G-4). Appelé par le ménage, qui supprime les
	 * documents.
	 */
	public static function purge(): void {

		$cExternalRegister = ExternalRegister::model()
			->select(['id'])
			->whereStatus(ExternalRegister::DELETED)
			->whereDeletedAt('<', \Clock::now()->modify('-'.self::DELETED_MONTHS.' months')->format('Y-m-d H:i:s'))
			->getCollection();

		foreach($cExternalRegister as $eExternalRegister) {
			self::delete($eExternalRegister);
		}

	}

}
?>
