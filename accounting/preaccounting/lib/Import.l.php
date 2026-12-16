<?php
namespace preaccounting;

Class ImportLib {

	const IGNORED_NO_ENTRY = 'no-entry';
	const IGNORED_MISSING_ACCOUNT = 'missing-account';
	const IGNORED_MISSING_CASH_ACCOUNT = 'missing-cash-account';
	const IGNORED_MISSING_BANK_ACCOUNT = 'missing-bank-account';
	const IGNORED_MISSING_WALLET_CONF = 'missing-wallet-conf';
	const IGNORED_ZERO_DOCUMENT = 'zero-document';
	const IGNORED_DEAD_INVOICING = 'dead-invoicing';
	const IGNORED_DOCUMENT_NOT_IMPORTED = 'document-not-imported';
	const IGNORED_DOCUMENT_BLOCKED = 'document-blocked';
	const IGNORED_FINANCIAL_YEAR_OPEN = 'financial-year-open';

	// Le règlement d'une vente en autoconsommation crédite sa contrepartie (FecLib::generateSelfConsumptionPaymentData()), qui lui manque
	const IGNORED_SELF_CONSUMPTION_FINANCIAL_YEAR = \financialYear\SelfConsumptionLib::COUNTERPART_FINANCIAL_YEAR;
	const IGNORED_SELF_CONSUMPTION_ACCOUNT = \financialYear\SelfConsumptionLib::COUNTERPART_ACCOUNT;
	const IGNORED_SELF_CONSUMPTION_INACTIVE = \financialYear\SelfConsumptionLib::COUNTERPART_INACTIVE;

	// Une opération écartée pour l'une de ces raisons attend une étape menée ailleurs, la clôture d'un exercice
	// ou l'import de son document : elle n'a rien à corriger
	const IGNORED_AWAITING_STEP = [self::IGNORED_FINANCIAL_YEAR_OPEN, self::IGNORED_DOCUMENT_NOT_IMPORTED];

	/**
	 * Pourquoi une opération de la page d'import sera laissée de côté par do(), ou NULL si elle passe.
	 *
	 * L'écran et l'import lisent cette méthode : dupliquer la règle des deux côtés les a déjà fait
	 * diverger, la page annonçant importable une opération que do() sautait ensuite en silence.
	 *
	 * Le règlement d'une facture rejetée ou refusée entre quand l'utilisateur l'a rapproché d'un
	 * mouvement bancaire, ce que les suggestions ne proposent jamais. Réglée par une cagnotte, sans
	 * mouvement, elle reste bloquée.
	 */
	public static function getIgnoredReason(\Element $eElement): ?string {

		if(
			$eElement instanceof \payment\Payment
			and $eElement['invoicing']->notEmpty()
			and $eElement['invoicing']->isDead()
			and $eElement['cashflow']->empty()
		) {
			return self::IGNORED_DEAD_INVOICING;
		}

		$fecData = $eElement['operations'];

		// La pièce d'un règlement qui attend porte une ligne de tiers : c'est la règle du générateur
		// (FecPaymentLib::isAccrualPayment()), lue au lieu d'être réécrite ici. Le débit de la part d'un
		// abonnement n'attend rien (FecPaymentLib::isPassWalletShare()) : sa ligne de tiers est le compte
		// client de la cagnotte, quand c'est un 411
		if(
			$eElement instanceof \payment\Payment and
			self::hasThirdPartyLine($fecData) and
			FecPaymentLib::isPassWalletShare($eElement) === FALSE
		) {

			if(FecPaymentLib::isAwaitingClosing($eElement)) {
				return self::IGNORED_FINANCIAL_YEAR_OPEN;
			}

			if(self::isDocumentPending($eElement)) {
				return self::IGNORED_DOCUMENT_NOT_IMPORTED;
			}

		}

		$reasons = $eElement['missing']['reasons'];

		if(in_array(FecLib::MISSING_CASH_ACCOUNT, $reasons, TRUE)) {
			return self::IGNORED_MISSING_CASH_ACCOUNT;
		}

		if(in_array(FecLib::MISSING_BANK_ACCOUNT, $reasons, TRUE)) {
			return self::IGNORED_MISSING_BANK_ACCOUNT;
		}

		if(in_array(FecLib::MISSING_WALLET_CONF, $reasons, TRUE)) {
			return self::IGNORED_MISSING_WALLET_CONF;
		}

		if(in_array(FecLib::MISSING_ZERO_DOCUMENT, $reasons, TRUE)) {
			return self::IGNORED_ZERO_DOCUMENT;
		}

		foreach([self::IGNORED_SELF_CONSUMPTION_FINANCIAL_YEAR, self::IGNORED_SELF_CONSUMPTION_ACCOUNT, self::IGNORED_SELF_CONSUMPTION_INACTIVE] as $reason) {
			if(in_array($reason, $reasons, TRUE)) {
				return $reason;
			}
		}

		if(count($fecData) === 0) {
			return self::IGNORED_NO_ENTRY;
		}

		if($eElement instanceof \cash\Cash and $eElement->acceptAccountingImport() === FALSE) {
			return self::IGNORED_MISSING_ACCOUNT;
		}

		if(self::isFecDataImportable($fecData) === FALSE) {
			return self::IGNORED_MISSING_ACCOUNT;
		}

		return NULL;

	}

	/**
	 * Un règlement à l'engagement solde la pièce de tiers de son document : tant qu'elle peut encore
	 * s'écrire et ne l'est pas, il attend (FecLib::acceptAccrualImport()). Un document qui ne peut plus
	 * entrer ne fait attendre personne. La pièce de règlement se reconnaît à sa ligne de tiers
	 * (hasThirdPartyLine()). Une ligne de tiers existe aussi en trésorerie, quand le compte client de
	 * la cagnotte est un 411 : la tenue de l'exercice du document tranche après elle.
	 */
	private static function isDocumentPending(\payment\Payment $ePayment): bool {

		return FecLib::acceptAccrualImport(self::getDocument($ePayment));

	}

	private static function hasThirdPartyLine(array $fecData): bool {

		return array_any($fecData, fn($line) => \account\AccountLabelLib::isFromClasses($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES));

	}

	/**
	 * Pose sur chaque opération d'un écran ce que do() en fera. Un règlement dont le document est dans
	 * le lot du mois s'importe dans la foulée quand le document y passe, le lot écrivant les documents
	 * avant les règlements : sa raison d'attente tombe. Quand le document y est bloqué, le règlement
	 * attend que ce blocage soit levé sur le même écran, pas que le document soit importé ailleurs.
	 */
	public static function applyIgnoredReasons(\Collection $cElement, \Collection $cDocumentBatch = new \Collection()): void {

		foreach($cElement as $eElement) {

			$reason = self::getIgnoredReason($eElement);

			if($reason === self::IGNORED_DOCUMENT_NOT_IMPORTED) {

				$eDocument = self::getDocument($eElement);

				$cDocumentInBatch = $cDocumentBatch->find(fn($eDocumentBatch) => (
					$eDocumentBatch::class === $eDocument::class and
					$eDocumentBatch->is($eDocument)
				));

				if($cDocumentInBatch->notEmpty()) {
					$reason = ($cDocumentInBatch->first()['ignoredReason'] === NULL) ? NULL : self::IGNORED_DOCUMENT_BLOCKED;
				}

			}

			$eElement['ignoredReason'] = $reason;

			// L'écran nomme l'exercice à clôturer et mène à sa clôture
			$eElement['eFinancialYearAwaited'] = ($reason === self::IGNORED_FINANCIAL_YEAR_OPEN)
				? FecPaymentLib::getAwaitedFinancialYear(self::getDocument($eElement))
				: new \financialYear\FinancialYear();

			// Le document attendu peut dater d'un autre exercice que l'écran : son lien ouvre le mois dans le sien
			$eElement['eFinancialYearDocument'] = ($reason === self::IGNORED_DOCUMENT_NOT_IMPORTED)
				? \financialYear\FinancialYearLib::getFinancialYearForDate(FecLib::getDocumentDate(self::getDocument($eElement)), new \Collection())
				: new \financialYear\FinancialYear();

		}

	}

	/** Une opération dont une ligne d'écriture n'a pas de compte : l'étape des comptes manquants s'ouvre */
	public static function hasEmptyAccount(\Collection $cElement): bool {

		return $cElement->find(fn($eElement) => array_find($eElement['operations'], fn($operation) => empty($operation[FecLib::FEC_COLUMN_ACCOUNT_LABEL])))->notEmpty();

	}

	/** Les opérations qu'un import laissera de côté, d'après la raison posée par applyIgnoredReasons() */
	public static function countIgnored(\Collection ...$cElementLists): int {

		$count = 0;

		foreach($cElementLists as $cElement) {
			$count += $cElement->find(fn($eElement) => $eElement['ignoredReason'] !== NULL)->count();
		}

		return $count;

	}

	/** Les opérations qu'un import écrira : toutes celles de l'écran, moins les ignorées */
	public static function countImportable(\Collection ...$cElementLists): int {

		$count = 0;

		foreach($cElementLists as $cElement) {
			$count += $cElement->count();
		}

		return $count - self::countIgnored(...$cElementLists);

	}

	/**
	 * Ce que les deux sections de l'écran du mois disent à la place de leur liste, quand aucune de leurs
	 * lignes ne s'importe pour une même raison que l'écran sait réparer ailleurs :
	 * - documents : tous attendent un compte, que l'étape précédente paramètre ;
	 * - operations : la section des règlements ne montre que des règlements qui attendent ces documents,
	 *   ou n'a rien à montrer, et disparaît avec eux ;
	 * - waiting : tous les règlements attendent l'import de documents d'un même mois, avec l'écran de ce
	 *   mois (`type` au sens de SaleUi::getDocumentMonthUrl()), sa date et l'exercice qui la porte, posé
	 *   par applyIgnoredReasons() ; ou, quand l'écran n'a aucun document et que tous les règlements
	 *   attendent la clôture d'un même exercice, `type` vaut `closing` et l'exercice est celui à clôturer.
	 * Des raisons mêlées, plusieurs mois ou exercices, ou un document bloqué sur le même écran laissent
	 * la liste, qui nomme chaque raison sur sa ligne. `sentence` dit qu'une section porte sa phrase :
	 * l'avertissement général du pied la répéterait. `nFixable` compte les opérations écartées qui ont un point à corriger,
	 * les seules que le pied nomme : une opération qui attend une étape (IGNORED_AWAITING_STEP) la nomme sur
	 * sa ligne et n'a rien à corriger. `nAwaiting` compte ces dernières : à côté d'elles, le pied ne peut pas
	 * dire que les autres opérations s'importent, ni parler de toutes celles du mois.
	 *
	 * @return array{documents: bool, operations: bool, waiting: array{type: string, date?: string, eFinancialYear: \financialYear\FinancialYear}|null, sentence: bool, nFixable: int, nAwaiting: int}
	 */
	public static function getSectionsBlocked(\Collection $cDocument, \Collection $cOperation): array {

		$hasReason = fn(\Collection $cElement, string $reason) => $cElement->find(fn($eElement) => $eElement['ignoredReason'] !== $reason)->empty();

		$documents = ($cDocument->notEmpty() and $hasReason($cDocument, self::IGNORED_MISSING_ACCOUNT));

		$sections = [
			'documents' => $documents,
			'operations' => ($documents and $hasReason($cOperation, self::IGNORED_DOCUMENT_BLOCKED)),
			'waiting' => NULL,
			'sentence' => $documents,
			'nFixable' => self::countFixable($cDocument) + self::countFixable($cOperation),
			'nAwaiting' => self::countAwaiting($cDocument) + self::countAwaiting($cOperation),
		];

		// Un document à l'écran s'importe ou reste à corriger : la liste des règlements reste à côté de la sienne
		if(
			$cDocument->empty() and
			$cOperation->notEmpty() and
			$hasReason($cOperation, self::IGNORED_FINANCIAL_YEAR_OPEN)
		) {

			$financialYears = [];

			foreach($cOperation as $ePayment) {
				$financialYears[$ePayment['eFinancialYearAwaited']['id']] = $ePayment['eFinancialYearAwaited'];
			}

			if(count($financialYears) === 1) {
				$sections['waiting'] = ['type' => 'closing', 'eFinancialYear' => first($financialYears)];
				$sections['sentence'] = TRUE;
			}

			return $sections;

		}

		if(
			$cOperation->empty() or
			$hasReason($cOperation, self::IGNORED_DOCUMENT_NOT_IMPORTED) === FALSE
		) {
			return $sections;
		}

		$months = [];

		foreach($cOperation as $ePayment) {

			[$type, $date] = match($ePayment['source']) {
				\payment\Payment::INVOICE => ['invoice', $ePayment['invoice']['date']],
				\payment\Payment::INVOICING => [$ePayment['invoicing']->isBuyer() ? 'invoicing' : 'invoice', $ePayment['invoicing']['date']],
				\payment\Payment::SALE => ['sale', $ePayment['sale']['deliveredAt']],
			};

			$months[$type.' '.mb_substr($date, 0, 7)] = ['type' => $type, 'date' => $date, 'eFinancialYear' => $ePayment['eFinancialYearDocument']];

		}

		if(count($months) === 1) {
			$sections['waiting'] = first($months);
			$sections['sentence'] = TRUE;
		}

		return $sections;

	}

	private static function countFixable(\Collection $cElement): int {

		return $cElement->find(fn($eElement) => (
			$eElement['ignoredReason'] !== NULL and
			in_array($eElement['ignoredReason'], self::IGNORED_AWAITING_STEP, TRUE) === FALSE
		))->count();

	}

	private static function countAwaiting(\Collection $cElement): int {

		return $cElement->find(fn($eElement) => in_array($eElement['ignoredReason'], self::IGNORED_AWAITING_STEP, TRUE))->count();

	}

	/**
	 * Les sections qu'un geste doit repeindre, d'après ce que getSectionsBlocked() en disait avant et après
	 * lui : celle des documents quand elle passe de sa phrase à sa liste ou l'inverse, celle des règlements
	 * quand elle apparaît, disparaît, change de phrase, ou suit celle des documents, ses règlements retenus
	 * nommant l'étape où se règle leur document. Une section dont l'état ne bouge pas garde son contenu, la
	 * repeindre ferait payer au geste la liste entière.
	 *
	 * @return array{documents: bool, operations: bool}
	 */
	public static function getSectionsChanged(array $sectionsBefore, array $sectionsAfter): array {

		return [
			'documents' => ($sectionsBefore['documents'] !== $sectionsAfter['documents']),
			'operations' => (
				$sectionsBefore['documents'] !== $sectionsAfter['documents'] or
				$sectionsBefore['operations'] !== $sectionsAfter['operations'] or
				$sectionsBefore['waiting'] !== $sectionsAfter['waiting']
			),
		];

	}

	private static function getDocument(\payment\Payment $ePayment): \selling\Invoice|\invoicing\Invoicing|\selling\Sale {

		return match($ePayment['source']) {
			\payment\Payment::INVOICE => $ePayment['invoice'],
			\payment\Payment::INVOICING => $ePayment['invoicing'],
			\payment\Payment::SALE => $ePayment['sale'],
		};

	}

	const TYPES = ['invoicing', 'invoice', 'sale', 'cash', 'wallet'];

	// Les opérations qu'une source montre sur la page d'un mois, avant le lien vers son écran
	const ROWS_SHOWN = 15;

	/**
	 * La source demandée par l'écran des ventes, ramenée à celle que le reste de la chaîne connaît.
	 *
	 * Les factures de vente et les factures électroniques de vente sont une seule source depuis la
	 * fusion, mais deux valeurs continuent d'arriver dans l'URL : les liens du produit émettent
	 * `bank\Reconciliation.source` (`bank/ui/Cashflow.u.php:786`), qui distingue encore les deux
	 * stades. Elles mènent donc au même écran plutôt qu'à un écran vide.
	 *
	 * ⚠️ Un helper, et la valeur normalisée qui descend jusqu'aux vues — pas une ligne dans la page.
	 * Le GET et le POST de cet écran vivent dans deux `new Page(` distincts, et six lectures de
	 * `GET('type')` lui survivaient, dont deux qui le réémettaient dans une URL ou dans le POST du
	 * bouton d'import : normalisé au seul endroit qui lit l'URL, le lien reconstruisait la valeur
	 * d'origine et l'import n'aurait écrit que la moitié de ce que l'écran montrait.
	 *
	 * ⚠️ Ne vaut que pour les ventes. L'écran des achats passe `invoicing` en dur avec
	 * `direction = IN` (`purchase.p.php:30, 85`), et ce mot y garde son sens de stade électronique.
	 */
	public static function normalizeSaleType(?string $type): string {

		return ($type === 'invoicing') ? 'invoice' : (string)$type;

	}

	public static function do(\structure\Structure $eStructure, string $type, string $from, \cash\Register $eRegister, string $direction = \invoicing\Invoicing::OUT): bool {

		if(in_array($type, self::TYPES, TRUE) === FALSE) {
			\Fail::log('preaccounting\Import::importUnknownType');
			return FALSE;
		}

		$eFinancialYear = self::getFinancialYearForImport($from);

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		$to = self::getMonthEnd($from);

		$ignored = FALSE;

		\payment\Payment::model()->beginTransaction();

			// Le compte du cahier relu sous verrou : un changement de compte en cours écrit l'OD qui reporte le solde
			// du 53 (`RegisterLib::update()`), et l'import écrit alors sur le nouveau compte, jamais sur l'ancien
			if($type === 'cash') {
				$eRegister = \cash\RegisterLib::lock($eRegister);
			}

			$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
			$cPaymentMethod = \payment\MethodLib::getByStructure($eStructure, NULL, FALSE);

			// À l'engagement les documents du mois entrent avant leurs règlements, qui les soldent : les
			// règlements se lisent après, sur des documents déjà écrits
			$cDocument = self::getDocumentsForImport($eStructure, $eFinancialYear, $type, $from, $to, $direction);

			$creditNoteLinks = self::getCreditNoteLinks($eStructure, $cDocument);

			foreach($cDocument as $eDocument) {

				if(self::getIgnoredReason($eDocument) !== NULL) {
					$ignored = TRUE;
					continue;
				}

				self::importDocument($eStructure, $eFinancialYear, $eDocument, $eDocument['operations'], $cAccount, $cPaymentMethod, $creditNoteLinks);

			}

			$cOperation = self::getOperationsForImport($eStructure, $type, $from, $to, $eRegister, $direction, $cDocument, forImport: TRUE);

			foreach($cOperation as $eOperation) {

				if(self::getIgnoredReason($eOperation) !== NULL) {
					$ignored = TRUE;
					continue;
				}

				match($eOperation::class) {
					\payment\Payment::class => self::importPayment($eFinancialYear, $eOperation, $eOperation['operations'], $cAccount, $cPaymentMethod),
					\cash\Cash::class => self::importCash($eFinancialYear, $eOperation, $eOperation['operations'], $cAccount, $cPaymentMethod),
					\payment\Wallet::class => self::importWallet($eFinancialYear, $eOperation, $eOperation['operations'], $cAccount, $cPaymentMethod),
				};

			}

		\payment\Payment::model()->commit();

		return $ignored;

	}

	/**
	 * Ce que le bouton d'un mois importera, source par source et dans l'ordre de doMonth() : les sources
	 * qu'il prend, et de chacune les opérations que rien n'écarte, avec le nombre de celles qu'il laisse de
	 * côté. Une source dont la génération écarte tout ne figure pas, doMonth() n'y écrivant rien.
	 *
	 * La page ne montre que les ROWS_SHOWN premières, documents d'abord comme à l'écran de la source,
	 * qui reste le lieu de la liste entière : au-delà, une source de plusieurs centaines d'opérations
	 * ferait de la page un relevé que personne ne lit avant d'importer.
	 *
	 * @param array $month Un mois de ResumeLib::getImportSummary()
	 * @return list<array{source: array, direction: string, cDocument: \Collection, cOperation: \Collection, cDocumentShown: \Collection, cOperationShown: \Collection, count: int, ignored: int, cIgnored: \Collection, hasMore: bool}>
	 */
	public static function getMonth(\structure\Structure $eStructure, array $month): array {

		$sources = [];

		foreach($month['sources'] as $source) {

			if($source['ready'] === 0) {
				continue;
			}

			// Les opérations bancaires ne sont pas des écritures à générer mais des lignes du relevé, que l'écran de la
			// banque montre avec le compte que l'historique propose
			if($source['type'] === 'bank') {

				$cCashflow = BankLib::getCandidates($eStructure, $month['date'].'-01', self::getMonthEnd($month['date'].'-01'), BankLib::getHistory())
					->find(fn($eCashflow) => $eCashflow['reason'] === NULL);

				BankLib::prepareList($eStructure, $cCashflow, FALSE);

				if($cCashflow->notEmpty()) {

					$sources[] = [
						'source' => $source,
						'direction' => \invoicing\Invoicing::IN,
						'cDocument' => new \Collection(),
						'cOperation' => $cCashflow,
						'cDocumentShown' => new \Collection(),
						'cOperationShown' => $cCashflow->slice(0, min($cCashflow->count(), self::ROWS_SHOWN), preserveKeys: TRUE),
						'count' => $cCashflow->count(),
						'ignored' => 0,
						'cIgnored' => new \Collection(),
						'hasMore' => ($cCashflow->count() > self::ROWS_SHOWN),
					];

				}

				continue;

			}

			[$cDocument, $cOperation] = self::getSourceOperations($eStructure, $month['date'], $source);

			// Compté avant le filtre et par la fonction de l'écran de la source, que la page annonce le même nombre
			$ignored = self::countIgnored($cDocument, $cOperation);

			// Montrées sous la liste avec leur motif, que l'avertissement de la source renvoie à quelque chose de visible
			$cElementIgnored = new \Collection();

			foreach([$cDocument, $cOperation] as $cElement) {
				foreach($cElement->find(fn($eElement) => $eElement['ignoredReason'] !== NULL) as $eElement) {
					$cElementIgnored[] = $eElement;
				}
			}

			$cDocument = $cDocument->find(fn($eDocument) => $eDocument['ignoredReason'] === NULL);
			$cOperation = $cOperation->find(fn($eOperation) => $eOperation['ignoredReason'] === NULL);

			$count = $cDocument->count() + $cOperation->count();

			if($count > 0) {

				$cDocumentShown = $cDocument->slice(0, min($cDocument->count(), self::ROWS_SHOWN), preserveKeys: TRUE);

				$sources[] = [
					'source' => $source,
					'direction' => self::getSourceType($source)[1],
					'cDocument' => $cDocument,
					'cOperation' => $cOperation,
					'cDocumentShown' => $cDocumentShown,
					'cOperationShown' => $cOperation->slice(0, min($cOperation->count(), self::ROWS_SHOWN - $cDocumentShown->count()), preserveKeys: TRUE),
					'count' => $count,
					'ignored' => $ignored,
					'cIgnored' => $cElementIgnored,
					'hasMore' => ($count > self::ROWS_SHOWN),
				];

			}

		}

		return $sources;

	}

	/**
	 * Les opérations d'une source du mois, chacune avec la raison que l'import a de la laisser de côté,
	 * sans rien écrire : ce que la page d'un mois montre avant que son bouton importe. La lecture est
	 * celle de do(), et non une copie, pour que la page ne puisse pas annoncer autre chose.
	 *
	 * @param $source Une source d'un mois de ResumeLib::getImportSummary()
	 * @return array{0: \Collection, 1: \Collection} les documents, puis les autres opérations
	 */
	public static function getSourceOperations(\structure\Structure $eStructure, string $month, array $source): array {

		$from = $month.'-01';
		$to = self::getMonthEnd($from);

		// L'exercice où do() écrira, celui du premier jour du mois, et non celui qu'affiche l'écran : un
		// exercice qui commence en cours de mois laisse ce premier jour au précédent. Sans exercice ouvert,
		// do() échoue ou en ouvre un, et n'aurait de toute façon rien lu de ce qu'un autre montre.
		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($from);

		if($eFinancialYear->empty()) {
			return [new \Collection(), new \Collection()];
		}

		[$type, $direction] = self::getSourceType($source);

		$cDocument = self::getDocumentsForImport($eStructure, $eFinancialYear, $type, $from, $to, $direction);
		// Les écritures dans la forme de l'écran de la source, qui somme la TVA de la caisse que l'import
		// écrit ligne à ligne : la page se lit à côté de cet écran, et les deux ne doivent pas diverger
		$cOperation = self::getOperationsForImport($eStructure, $type, $from, $to, $source['eRegister'], $direction, $cDocument, forImport: FALSE);

		self::applyIgnoredReasons($cDocument);
		self::applyIgnoredReasons($cOperation, $cDocument);

		return [$cDocument, $cOperation];

	}

	/** Le dernier jour du mois de $from, borne que do() et la page d'un mois partagent. */
	private static function getMonthEnd(string $from): string {

		return date('Y-m-t', strtotime($from));

	}

	/** @return array{0: string, 1: string} le type de do() et le sens des factures */
	private static function getSourceType(array $source): array {

		return match($source['type']) {
			ResumeLib::SOURCE_PURCHASE => ['invoicing', \invoicing\Invoicing::IN],
			'invoice', 'sale', 'cash', 'wallet' => [$source['type'], \invoicing\Invoicing::OUT],
		};

	}

	/**
	 * Les documents qu'écrit l'import d'une source, à l'engagement seulement. Bornés à l'exercice : un
	 * mois à cheval sur deux exercices n'écrit que dans celui du premier jour, comme ses règlements
	 * (importNotBelongsToFinancialYear).
	 */
	private static function getDocumentsForImport(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $type, string $from, string $to, string $direction): \Collection {

		if(in_array($type, ['invoicing', 'invoice', 'sale'], TRUE) === FALSE or $eFinancialYear->isAccrualEnabled() === FALSE) {
			return new \Collection();
		}

		return ResumeLib::getDocuments($eStructure, $type, max($from, $eFinancialYear['startDate']), min($to, $eFinancialYear['endDate']), $direction);

	}

	/**
	 * Les opérations qu'écrit l'import d'une source après ses documents. $forImport ne change que les
	 * écritures de la caisse portées par chaque opération, pas les opérations retenues.
	 */
	private static function getOperationsForImport(\structure\Structure $eStructure, string $type, string $from, string $to, \cash\Register $eRegister, string $direction, \Collection $cDocument, bool $forImport): \Collection {

		return match($type) {
			'invoicing', 'invoice', 'sale' => ResumeLib::getMonthPayments($eStructure, $type, $cDocument, $from, $to, $direction),
			'cash' => ResumeLib::getCash($eStructure, $eRegister, $from, $forImport),
			// Les mouvements de la cagnotte, puis les règlements par la cagnotte
			'wallet' => ResumeLib::getWallets($eStructure, $from, $to)
				->mergeCollection(ResumeLib::getPayments($eStructure, $type, $from, $to, $direction)),
		};

	}

	/**
	 * L'exercice où écrit un import du mois de $from, vide s'il ne peut pas y écrire, avec la raison
	 * posée en échec.
	 */
	private static function getFinancialYearForImport(string $from): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($from);

		// Au livre des recettes, un mois qui tombe après le dernier exercice l'ouvre plutôt que de
		// faire échouer l'import. Résolu ici, avant toute écriture : l'import insère ensuite en direct,
		// sans repasser par OperationLib::prepareOperations() qui porte la même règle pour la saisie.
		if($eFinancialYear->empty()) {
			$eFinancialYear = \financialYear\FinancialYearLib::createUntilDate($from);
		}

		// L'existence avant le statut : une ouverture refusée rend un élément vide, dont lire le statut
		// n'apprend rien et désigne le mauvais reproche.
		if($eFinancialYear->empty()) {
			\Fail::log('preaccounting\Import::importNoFinancialYear');
			return new \financialYear\FinancialYear();
		}

		if($eFinancialYear['status'] !== \financialYear\FinancialYear::OPEN) {
			\Fail::log('preaccounting\Import::importCannotWriteInFinancialYear');
			return new \financialYear\FinancialYear();
		}

		return $eFinancialYear;

	}

	/**
	 * Importe les sources du mois que rien n'arrête au chargement, dans l'ordre du résumé : à
	 * l'engagement un règlement attend son document, donc les factures et les ventes passent les
	 * premières. Chaque source garde sa transaction, celle de do(), et le mois s'arrête à la première
	 * qui échoue.
	 *
	 * @param array $month Un mois de ResumeLib::getImportSummary()
	 */
	public static function doMonth(\structure\Structure $eStructure, array $month): void {

		$from = $month['date'].'-01';

		// Ce qui fait refuser do() ne tient qu'au mois : jugé une fois ici, le refus ne se répète pas
		// source par source
		if(self::getFinancialYearForImport($from)->empty()) {
			return;
		}

		$fw = new \FailWatch();
		$hasImported = FALSE;

		foreach($month['sources'] as $source) {

			if($source['ready'] === 0) {
				continue;
			}

			if($source['type'] === 'bank') {
				try {
					BankLib::import($eStructure, $from, self::getMonthEnd($from));
				} catch(\FailAction) {
					// Le refus reste posé sur $fw, qui le voit comme toute surveillance ouverte : le mois s'arrête
					// par le même test que pour les autres sources, et garde la trace de ce qu'il a écrit
				}
			} else {
				[$type, $direction] = self::getSourceType($source);
				self::do($eStructure, $type, $from, $source['eRegister'], $direction);
			}

			$hasImported = TRUE;

			// Les sources suivantes peuvent attendre celle-ci : à l'engagement, un règlement attend son document
			if($fw->ok() === FALSE) {
				break;
			}

		}

		if($hasImported) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT, $from);
		}

	}

	private static function isFecDataImportable(array $fecData): bool {

		// On n'importe (et ne pose le hash) que si des écritures COMPLÈTES ont été générées :
		// au moins une ligne, et aucune sans compte (compte manquant => import incomplet, on ne hashe pas).
		return count($fecData) > 0 and array_any($fecData, fn($line) => empty($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL])) === FALSE;

	}

	private static function isOverpaidAllocationChanged(\selling\Sale|\selling\Invoice $e): bool {

		$eElementLocked = $e->model()
			->select('overpaidAllocation', 'overpaidAllocationAmount')
			->whereId($e)
			->getForUpdate();

		return (
			$eElementLocked['overpaidAllocation'] !== $e['overpaidAllocation'] or
			round((float)$eElementLocked['overpaidAllocationAmount'], 2) !== round((float)$e['overpaidAllocationAmount'], 2)
		);

	}

	private static function importPayment(
		\financialYear\FinancialYear $eFinancialYear,
		\payment\Payment $ePayment,
		array $fecData,
		\Collection $cAccount,
		\Collection $cPaymentMethod,
	): void {

		$fw = new \FailWatch();

		$date = $ePayment['paidAt'];

		if(\financialYear\FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
			\Fail::log('preaccounting\Import::importNotBelongsToFinancialYear');
			return;
		}

		$fw->validate();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		\payment\Payment::model()->beginTransaction();

			// Les écritures ont été calculées sur le choix du trop-perçu lu avant la transaction : relu sous le verrou
			// de la pièce, un choix qui a changé entre-temps ferait écrire l'ancien, et l'import attend le suivant
			if(
				$ePayment['source'] !== \payment\Payment::INVOICING and
				self::isOverpaidAllocationChanged($ePayment[$ePayment['source']])
			) {
				\payment\Payment::model()->commit();
				\Fail::log('preaccounting\Import::overpaidAllocationChanged');
				return;
			}

			if($ePayment['source'] === \payment\Payment::INVOICING) {

				$eThirdParty = \invoicing\InvoicingUi::getThirdPartyCounterpart($ePayment['invoicing']);

			} else {

				$eCustomer = match($ePayment['source']) {
					\payment\Payment::INVOICE => $ePayment['invoice']['customer'],
					\payment\Payment::SALE => $ePayment['sale']->getAccountingCustomer(),
				};

				$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($eCustomer);

			}

			if($ePayment['cashflow']->notEmpty()) {
				\bank\Cashflow::model()->update($ePayment['cashflow'], ['status' => \bank\Cashflow::ALLOCATED]);
			}

			$eOperationBase = new \journal\Operation([
				'thirdParty' => $eThirdParty,
				'hash' => $hash,
			]);

			self::createOperations($eFinancialYear, $fecData, $cAccount, $cPaymentMethod, $eOperationBase, $ePayment['cashflow']);

			// Les écritures portent la commission : son justificatif est la pièce de ces écritures, et
			// ne s'écrit plus ailleurs (`proof\CashflowLib::readCommission()`)
			if($ePayment['cashflow']->notEmpty() and $ePayment['cashflow']->getCommission() !== 0.0) {

				\proof\OperationLib::create(new \proof\Operation([
					'proof' => $ePayment['cashflow']['eProofCommission'],
					'hash' => $hash,
				]));

			}

			\payment\PaymentAccountingLib::setImported($ePayment, $hash);

			if($ePayment['reconciliation']->notEmpty()) {
				\bank\ReconciliationLib::setImported($ePayment['reconciliation'], $hash);
			}

			if($ePayment['methodWallet']->notEmpty()) {
				WalletLib::setImported($ePayment['methodWallet'], $hash);
			}

			\journal\LetteringLib::letterSettled($eFinancialYear, self::getSettlementHashes($ePayment['structure'], self::getDocument($ePayment), $hash));

		\payment\Payment::model()->commit();

	}

	/**
	 * Les groupes d'écritures qui soldent un document : sa pièce et celles de ses règlements importés, en
	 * banque, par cagnotte ou en caisse. Relus en base plutôt que sur l'élément, dont la sélection date
	 * d'avant l'import de ce règlement et de ceux du même document passés dans la même boucle.
	 */
	private static function getSettlementHashes(\structure\Structure $eStructure, \selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, string $hash): array {

		$property = match($eDocument::class) {
			\selling\Invoice::class => 'invoice',
			\invoicing\Invoicing::class => 'invoicing',
			\selling\Sale::class => 'sale',
		};

		$hashes = \payment\Payment::model()
			->whereStructure($eStructure)
			->where($property, $eDocument)
			->whereAccountingHash('!=', NULL)
			->getColumn('accountingHash');

		return array_merge([$eDocument['accountingHash'], $hash], $hashes);

	}

	/**
	 * La pièce d'un document à l'engagement : produit ou charge et TVA contre le tiers, à la date du
	 * document, sans mouvement bancaire. L'empreinte se pose sur le document, que ses règlements ne
	 * portent pas : chacun garde la sienne, et c'est elle que l'écran des ventes compte.
	 *
	 * Un avoir que rien ne règle rejoint le lettrage de la facture qu'il corrige, et la facture celui
	 * de ses avoirs quand elle entre après eux (getCreditNoteHashes()).
	 *
	 * @param array $creditNoteLinks getCreditNoteLinks() sur le lot du document
	 */
	private static function importDocument(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument,
		array $fecData,
		\Collection $cAccount,
		\Collection $cPaymentMethod,
		array $creditNoteLinks,
	): void {

		$fw = new \FailWatch();

		if(\financialYear\FinancialYearLib::isDateInFinancialYear(FecLib::getDocumentDate($eDocument), $eFinancialYear) === FALSE) {
			\Fail::log('preaccounting\Import::importNotBelongsToFinancialYear');
			return;
		}

		$fw->validate();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		\payment\Payment::model()->beginTransaction();

			// Comme pour un règlement (`importPayment()`) : le choix du trop-perçu se relit sous le verrou de la pièce
			if(
				$eDocument instanceof \invoicing\Invoicing === FALSE and
				self::isOverpaidAllocationChanged($eDocument)
			) {
				\payment\Payment::model()->commit();
				\Fail::log('preaccounting\Import::overpaidAllocationChanged');
				return;
			}

			if($eDocument instanceof \invoicing\Invoicing) {
				$eThirdParty = \invoicing\InvoicingUi::getThirdPartyCounterpart($eDocument);
			} else {
				$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($eDocument['customer']);
			}

			$eOperationBase = new \journal\Operation([
				'thirdParty' => $eThirdParty,
				'hash' => $hash,
			]);

			self::createOperations($eFinancialYear, $fecData, $cAccount, $cPaymentMethod, $eOperationBase, new \bank\Cashflow());

			if($eDocument instanceof \selling\Invoice) {
				\selling\InvoiceLib::updateAccountingHash($eDocument, $hash);
			} else if($eDocument instanceof \invoicing\Invoicing) {
				\invoicing\InvoicingLib::updateAccountingHash($eDocument, $hash);
			} else {
				\selling\SaleLib::updateAccountingHash($eDocument, $hash);
			}

			$hashes = self::getCreditNoteHashes($eStructure, self::getSellingInvoiceId($eDocument), $creditNoteLinks);

			if($hashes !== []) {
				\journal\LetteringLib::letterSettled($eFinancialYear, [$hash, ...$hashes]);
			}

		\payment\Payment::model()->commit();

	}

	/**
	 * Les factures de vente que chaque facture du lot retrouve au lettrage. Pour un avoir, celles qu'il
	 * corrige, lues comme `\selling\InvoiceLib::getCorrectedByCreditNote()` les lit : chaque vente
	 * clonée de l'avoir désigne son originale par `duplicateOf`, dont la facture est la facture
	 * corrigée, et l'avoir d'un acompte nomme l'acompte par `creditNoteOf`. Pour une autre facture,
	 * les avoirs qui la corrigent, par les mêmes liens lus dans l'autre sens.
	 *
	 * Le lot se lit en cinq requêtes au plus, quel que soit le nombre de ses documents : seul un
	 * document lié relit ensuite les factures qui lui sont liées (getCreditNoteHashes()). Ce qui se dit
	 * avoir ou facture se relit alors, sur la facture liée.
	 *
	 * @return array<int, int[]> Par facture de vente du lot, les identifiants des factures liées
	 */
	private static function getCreditNoteLinks(\structure\Structure $eStructure, \Collection $cDocument): array {

		$invoiceIds = [];

		foreach($cDocument as $eDocument) {

			$invoiceId = self::getSellingInvoiceId($eDocument);

			if($invoiceId !== NULL) {
				$invoiceIds[] = $invoiceId;
			}

		}

		if($invoiceIds === []) {
			return [];
		}

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'sales', 'creditNoteOf', 'priceExcludingVat'])
			->whereStructure($eStructure)
			->whereId('IN', $invoiceIds)
			->getCollection(index: 'id');

		$links = [];

		// L'avoir peut porter la même facture que sa vente d'origine quand les deux ont été facturés
		// ensemble : un document ne se lettre pas avec lui-même
		$link = function(int $invoiceId, int $linkedId) use(&$links): void {
			if($invoiceId !== $linkedId) {
				$links[$invoiceId][$linkedId] = $linkedId;
			}
		};

		$cInvoiceCredit = $cInvoice->find(fn(\selling\Invoice $eInvoice) => $eInvoice->isCreditNote());
		$cInvoiceFinal = $cInvoice->find(fn(\selling\Invoice $eInvoice) => $eInvoice->isCreditNote() === FALSE);

		// Les factures que corrigent les avoirs du lot

		$creditSales = [];

		foreach($cInvoiceCredit as $eInvoice) {

			if($eInvoice['creditNoteOf']->notEmpty()) {
				$link($eInvoice['id'], $eInvoice['creditNoteOf']['id']);
			}

			$creditSales = array_merge($creditSales, $eInvoice['sales']);

		}

		if($creditSales !== []) {

			$cSaleCredit = \selling\Sale::model()
				->select(['id', 'duplicateOf'])
				->whereStructure($eStructure)
				->whereId('IN', $creditSales)
				->whereDuplicateOf('!=', NULL)
				->getCollection(index: 'id');

			$cSaleOrigin = $cSaleCredit->empty() ? new \Collection() : \selling\Sale::model()
				->select(['id', 'invoice'])
				->whereStructure($eStructure)
				->whereId('IN', $cSaleCredit->getColumnCollection('duplicateOf'))
				->whereInvoice('!=', NULL)
				->getCollection(index: 'id');

			foreach($cInvoiceCredit as $eInvoice) {

				foreach($eInvoice['sales'] as $saleId) {

					$originId = $cSaleCredit->offsetExists($saleId) ? $cSaleCredit[$saleId]['duplicateOf']['id'] : NULL;

					if($originId !== NULL and $cSaleOrigin->offsetExists($originId)) {
						$link($eInvoice['id'], $cSaleOrigin[$originId]['invoice']['id']);
					}

				}

			}

		}

		// Les avoirs qui corrigent les autres factures du lot

		if($cInvoiceFinal->notEmpty()) {

			$invoiceBySale = [];

			foreach($cInvoiceFinal as $eInvoice) {
				foreach($eInvoice['sales'] as $saleId) {
					$invoiceBySale[$saleId] = $eInvoice['id'];
				}
			}

			$cSaleCredit = ($invoiceBySale === []) ? new \Collection() : \selling\Sale::model()
				->select(['duplicateOf', 'invoice'])
				->whereStructure($eStructure)
				->whereDuplicateOf('IN', array_keys($invoiceBySale))
				->whereInvoice('!=', NULL)
				->getCollection();

			foreach($cSaleCredit as $eSale) {
				$link($invoiceBySale[$eSale['duplicateOf']['id']], $eSale['invoice']['id']);
			}

			$cInvoiceCreditOf = \selling\Invoice::model()
				->select(['id', 'creditNoteOf'])
				->whereStructure($eStructure)
				->whereCreditNoteOf('IN', $cInvoiceFinal)
				->getCollection();

			foreach($cInvoiceCreditOf as $eInvoice) {
				$link($eInvoice['creditNoteOf']['id'], $eInvoice['id']);
			}

		}

		return array_map(array_values(...), $links);

	}

	/**
	 * Les groupes d'écritures qu'un document rejoint au lettrage parce qu'il est un avoir ou une facture
	 * que l'avoir corrige (voie 1, arbitrée le 09/12/2026) : pour un avoir, les pièces des factures qu'il
	 * corrige ; pour une facture, celles de ses avoirs ; et, avec chaque facture, ses règlements importés.
	 * `letterSettled()` les réunit alors par compte et par tiers, en lettre totale si le groupe se solde,
	 * partielle sinon. Les pièces sont relues ici et non dans getCreditNoteLinks(), une facture liée ayant
	 * pu entrer plus tôt dans la même boucle.
	 *
	 * Un avoir qui porte un règlement, quel que soit son état, n'est jamais rattaché, dans un sens comme
	 * dans l'autre : remboursé ou compensé au rapprochement, il se solde par le sien, un groupe lettré
	 * par document (décision D4 de l'étude, `test/SaleCreditNoteSettlement.t.php`). Ne sont rattachés que
	 * l'avoir et la facture vivants, de sens contraires : un avoir qui corrige un autre avoir n'a rien à
	 * solder avec lui.
	 *
	 * Une facture électronique émise d'une facture de vente en est la pièce au journal
	 * (`InvoiceLib::filterForExport()`) : c'est sur elle que se lit l'empreinte, et elle porte peut-être
	 * les règlements.
	 *
	 * @param $invoiceId La facture de vente du document importé (getSellingInvoiceId()), NULL pour une vente
	 */
	private static function getCreditNoteHashes(\structure\Structure $eStructure, ?int $invoiceId, array $creditNoteLinks): array {

		if($invoiceId === NULL or array_key_exists($invoiceId, $creditNoteLinks) === FALSE) {
			return [];
		}

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'status', 'priceExcludingVat', 'accountingHash', 'invoicing'])
			->whereStructure($eStructure)
			->whereId('IN', [$invoiceId, ...$creditNoteLinks[$invoiceId]])
			->getCollection(index: 'id');

		$isCreditNote = $cInvoice[$invoiceId]->isCreditNote();

		$cInvoiceLinked = $cInvoice->find(fn(\selling\Invoice $eInvoice) => (
			$eInvoice['id'] !== $invoiceId and
			$eInvoice->isCreditNote() !== $isCreditNote and
			in_array($eInvoice['status'], [\selling\Invoice::DRAFT, \selling\Invoice::CANCELED], TRUE) === FALSE
		));

		$cInvoiceCredit = $isCreditNote ? new \Collection([$invoiceId => $cInvoice[$invoiceId]]) : $cInvoiceLinked;
		$paidIds = self::getPaidInvoiceIds($eStructure, $cInvoiceCredit);

		if($isCreditNote and $paidIds !== []) {
			return [];
		}

		$cInvoiceLinked = $cInvoiceLinked->find(fn(\selling\Invoice $eInvoice) => in_array($eInvoice['id'], $paidIds, TRUE) === FALSE);

		if($cInvoiceLinked->empty()) {
			return [];
		}

		$invoicingIds = self::getInvoicingIds($cInvoiceLinked);

		$cInvoicing = ($invoicingIds === []) ? new \Collection() : \invoicing\Invoicing::model()
			->select(['id', 'accountingHash'])
			->whereId('IN', $invoicingIds)
			->getCollection(index: 'id');

		$hashes = [];

		foreach($cInvoiceLinked as $eInvoice) {
			$hashes[] = $eInvoice['invoicing']->empty() ? $eInvoice['accountingHash'] : $cInvoicing[$eInvoice['invoicing']['id']]['accountingHash'];
		}

		$hashes = array_values(array_filter($hashes));

		if($hashes === []) {
			return [];
		}

		// Les règlements des factures : la facture d'un avoir, ou la facture importée elle-même
		$cInvoiceFinal = $isCreditNote ? $cInvoiceLinked : new \Collection([$invoiceId => $cInvoice[$invoiceId]]);

		$hashesPayment = self::getPaymentModelByInvoices($eStructure, $cInvoiceFinal)
			->whereAccountingHash('!=', NULL)
			->getColumn('accountingHash');

		return array_merge($hashes, $hashesPayment);

	}

	/** Parmi ces avoirs, ceux qui portent un règlement, quel que soit son état. */
	private static function getPaidInvoiceIds(\structure\Structure $eStructure, \Collection $cInvoiceCredit): array {

		if($cInvoiceCredit->empty()) {
			return [];
		}

		$invoiceByInvoicing = [];

		foreach($cInvoiceCredit as $eInvoice) {
			if($eInvoice['invoicing']->notEmpty()) {
				$invoiceByInvoicing[$eInvoice['invoicing']['id']] = $eInvoice['id'];
			}
		}

		$cPayment = self::getPaymentModelByInvoices($eStructure, $cInvoiceCredit)
			->select(['invoice', 'invoicing'])
			->getCollection();

		$paidIds = [];

		foreach($cPayment as $ePayment) {
			$paidIds[] = $ePayment['invoice']->notEmpty() ? $ePayment['invoice']['id'] : $invoiceByInvoicing[$ePayment['invoicing']['id']];
		}

		return array_values(array_unique($paidIds));

	}

	/** Les règlements de ces factures de vente, portés par elles ou par leur facture électronique. */
	private static function getPaymentModelByInvoices(\structure\Structure $eStructure, \Collection $cInvoice): \payment\PaymentModel {

		$invoicingIds = self::getInvoicingIds($cInvoice);

		return \payment\Payment::model()
			->whereStructure($eStructure)
			->or(
				fn() => $this->whereInvoice('IN', $cInvoice->getIds()),
				fn() => $this->whereInvoicing('IN', $invoicingIds),
				if: $invoicingIds !== []
			)
			->whereInvoice('IN', $cInvoice->getIds(), if: $invoicingIds === []);

	}

	/** Les factures électroniques émises de ces factures de vente. */
	private static function getInvoicingIds(\Collection $cInvoice): array {

		$invoicingIds = [];

		foreach($cInvoice as $eInvoice) {
			if($eInvoice['invoicing']->notEmpty()) {
				$invoicingIds[] = $eInvoice['invoicing']['id'];
			}
		}

		return $invoicingIds;

	}

	/**
	 * La facture de vente d'un document importé : la sienne, ou celle d'où vient une facture électronique
	 * émise ; aucune pour une vente. Typé `\Element` et non par l'union des documents, que
	 * `PaymentElementUnionSentinel` compte par fichier : le `match` sans `default` lève sur toute
	 * autre classe.
	 */
	private static function getSellingInvoiceId(\Element $eDocument): ?int {

		return match($eDocument::class) {
			\selling\Invoice::class => $eDocument['id'],
			\invoicing\Invoicing::class => ($eDocument['direction'] === \invoicing\Invoicing::OUT and $eDocument['invoice']->notEmpty()) ? $eDocument['invoice']['id'] : NULL,
			\selling\Sale::class => NULL,
		};

	}
	private static function importCash(\financialYear\FinancialYear $eFinancialYear, \cash\Cash $eCash, array $fecData, \Collection $cAccount, \Collection $cPaymentMethod): void {

		$fw = new \FailWatch();

		$date = $eCash['date'];

		if(\financialYear\FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
			\Fail::log('preaccounting\Import::importNotBelongsToFinancialYear');
			return;
		}

		$fw->validate();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		\payment\Payment::model()->beginTransaction();

			$eCustomer = $eCash['customer'];

			if($eCustomer->notEmpty()) {
				$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($eCustomer);
			} else {
				// Une ligne sans client peut porter son tiers directement (frais Stripe, facture électronique)
				$eThirdParty = $eCash['thirdParty'];
			}

			$eOperationBase = new \journal\Operation([
				'thirdParty' => $eThirdParty,
				'hash' => $hash,
			]);

			if($eCash['cashflow']->notEmpty()) {
				$eCashflow = $eCash['cashflow'];
				\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::ALLOCATED]);
				\bank\ReconciliationLib::setImportedByCash($eCash, $eCashflow, $hash);
			} else {
				$eCashflow = new \bank\Cashflow();
			}

			self::createOperations($eFinancialYear, $fecData, $cAccount, $cPaymentMethod, $eOperationBase, $eCashflow, vatRuleLinked: $eCash['vatAutoLiquidation'] ? \journal\Operation::VAT_AUTO_LIQUIDATION : NULL);

			if($eCash['isWithoutProof']) {
				\journal\OperationLib::markWithoutProof($hash);
			}

			// Un document écrit à l'engagement garde ses autres règlements à importer, chacun sous sa
			// pièce : la ligne ne marque que le sien, et lettre le tiers si elle le solde
			$eDocument = self::getCashDocument($eCash);
			$isSettlement = ($eDocument->notEmpty() and FecLib::acceptSettlement($eDocument, $eFinancialYear));

			if($eCash['payment']->exists()) {
				\payment\PaymentAccountingLib::setImported($eCash['payment'], $hash);
			}
			if($isSettlement === FALSE) {

				if($eCash['invoice']->exists()) {
					\payment\PaymentAccountingLib::setImportedByExternal($eCash['invoice'], $hash);
				}
				// Une vente de caisse peut être réglée en plusieurs modes, dont les autres restent portés par le
				// groupé de son marché : seul le règlement de la ligne est marqué
				if($eCash['sale']->exists() and ($eCash['payment']->exists() === FALSE or $eCash['sale']->isMarketSale() === FALSE)) {
					\payment\PaymentAccountingLib::setImportedByExternal($eCash['sale'], $hash);
				}

			}
			if($eCash['wallet']->exists()) {
				\payment\PaymentAccountingLib::setImportedByWallet($eCash['wallet'], $hash);
			}
			\cash\Cash::model()->update($eCash, ['accountingHash' => $hash]);

			if($isSettlement) {
				\journal\LetteringLib::letterSettled($eFinancialYear, self::getSettlementHashes($eCash['payment']['structure'], $eDocument, $hash));
			}

		\payment\Payment::model()->commit();

	}

	/**
	 * Les règlements que l'import d'une ligne du cahier ou d'une cagnotte sous `$hash` a dits intégrés à
	 * l'historique de leur facture sans leur poser l'empreinte (`PaymentAccountingLib::setImportedByExternal()` et
	 * `setImportedByWallet()`) : ceux de la facture, de la vente et de la cagnotte que désignent les lignes du cahier
	 * et les cagnottes qui portent l'empreinte, sous toute empreinte quand `$hash` vaut NULL (remise à zéro). Lus
	 * avant que l'empreinte parte des lignes et des cagnottes, pour que leur facture reçoive la ligne de retrait
	 * (`PaymentAccountingLib::withExternal()`). Un hash n'est unique que dans sa structure : les cagnottes et les
	 * règlements de la base commune se bornent à la sienne.
	 *
	 * Seules comptent les sources de cagnotte qu'importe `importWallet()` (`ResumeLib::getWallets()`, sans sa
	 * condition sur l'opération bancaire, qu'une empreinte posée suppose déjà) : une cagnotte de sortie reçoit
	 * l'empreinte du règlement qu'elle paie (`WalletLib::setImported()`), sans rien écrire par sa vente. Un
	 * règlement qui porte l'empreinte de sa propre pièce reste en comptabilité quand celle-ci part : sa facture ne
	 * reçoit pas de ligne de retrait. Une facture que règle le règlement propre de la ligne ou de la cagnotte est
	 * écartée, comme `createHistory()` l'écarte à l'entrée : ce règlement porte l'empreinte, sa ligne de retrait
	 * vient de lui, et `cancelAccounting()` peut la lui avoir déjà retirée.
	 */
	public static function getPaymentsByExternal(\structure\Structure $eStructure, ?string $hash): \Collection {

		$cCash = \cash\Cash::model()
			->select(['invoice', 'sale', 'wallet', 'payment'])
			->whereAccountingHash($hash, if: $hash !== NULL)
			->whereAccountingHash('!=', NULL, if: $hash === NULL)
			->getCollection();

		$cWallet = \payment\Wallet::model()
			->select(['id', 'invoice', 'sale', 'payment'])
			->whereStructure($eStructure)
			->whereSource('IN', [\payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_MANUAL, \payment\Wallet::OUT_MANUAL, \payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT])
			->whereAccountingHash($hash, if: $hash !== NULL)
			->whereAccountingHash('!=', NULL, if: $hash === NULL)
			->getCollection();

		$ids = [
			'invoice' => array_merge($cCash->getColumnCollection('invoice')->getIds(), $cWallet->getColumnCollection('invoice')->getIds()),
			'sale' => array_merge($cCash->getColumnCollection('sale')->getIds(), $cWallet->getColumnCollection('sale')->getIds()),
			'methodWallet' => array_merge($cCash->getColumnCollection('wallet')->getIds(), $cWallet->getIds()),
		];

		// Une branche de or() sans condition laisserait une parenthèse vide dans la requête
		$wheres = [];

		foreach(array_filter($ids) as $property => $values) {
			$wheres[] = fn() => $this->where('m1.'.$property, 'IN', array_values(array_unique($values)));
		}

		if($wheres === []) {
			return new \Collection();
		}

		$paymentsOwn = array_merge($cCash->getColumnCollection('payment')->getIds(), $cWallet->getColumnCollection('payment')->getIds());

		$invoicesOwn = ($paymentsOwn === []) ? [] : \payment\Payment::model()
			->whereStructure($eStructure)
			->whereId('IN', $paymentsOwn)
			->whereInvoice('!=', NULL)
			->getColumn('invoice')
			->getIds();

		return \selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()
			->whereStructure($eStructure)
			->whereAccountingHash(NULL)
			->whereInvoice('NOT IN', $invoicesOwn, if: $invoicesOwn !== [])
			->or(...$wheres));

	}

	private static function getCashDocument(\cash\Cash $eCash): \selling\Invoice|\invoicing\Invoicing|\selling\Sale {

		if($eCash['invoice']->notEmpty()) {
			return $eCash['invoice'];
		}

		if($eCash['invoicing']->notEmpty()) {
			return $eCash['invoicing'];
		}

		return $eCash['sale'];

	}

	private static function importWallet(\financialYear\FinancialYear $eFinancialYear, \payment\Wallet $eWallet, array $fecData, \Collection $cAccount, \Collection $cPaymentMethod): void {

		$fw = new \FailWatch();

		$date = $eWallet['payment']['paidAt'] ?? mb_substr($eWallet['createdAt'], 0, 10);

		if(\financialYear\FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
			\Fail::log('preaccounting\Import::importNotBelongsToFinancialYear');
			return;
		}

		$fw->validate();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_IMPORT_SELLING);

		\payment\Payment::model()->beginTransaction();

			$eCustomer = $eWallet['customer'];

			if($eCustomer->notEmpty()) {
				$eThirdParty = \thirdParty\ThirdPartyLib::getOrCreateByCustomer($eCustomer);
			} else {
				$eThirdParty = new \thirdParty\ThirdParty();
			}

			$eOperationBase = new \journal\Operation([
				'thirdParty' => $eThirdParty,
				'hash' => $hash,
			]);

			if($eWallet['reconciliation']->notEmpty()) {
				\bank\ReconciliationLib::setImported($eWallet['reconciliation'], $hash);
				$eCashflow = $eWallet['reconciliation']['cashflow'];
			} else {
				$eCashflow = new \bank\Cashflow();
			}

			if($eCashflow->notEmpty()) {
				\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::ALLOCATED]);
			}

			self::createOperations($eFinancialYear, $fecData, $cAccount, $cPaymentMethod, $eOperationBase, $eCashflow);

			if($eWallet['payment']->exists()) {
				\payment\PaymentAccountingLib::setImported($eWallet['payment'], $hash);
			}
			if($eWallet['invoice']->exists()) {
				\payment\PaymentAccountingLib::setImportedByExternal($eWallet['invoice'], $hash);
			}
			if($eWallet['sale']->exists()) {
				\payment\PaymentAccountingLib::setImportedByExternal($eWallet['sale'], $hash);
			}
			\payment\PaymentAccountingLib::setImportedByWallet($eWallet, $hash);
			\payment\Wallet::model()->update($eWallet, ['accountingHash' => $hash]);

		\payment\Payment::model()->commit();

	}

	private static function createOperations(
		\financialYear\FinancialYear $eFinancialYear,
		array $fecData,
		\Collection $cAccount,
		\Collection $cPaymentMethod,
		\journal\Operation $eOperationBase,
		\bank\Cashflow $eCashflow,
		?string $vatRuleLinked = NULL,
	): void {

		$cOperation = new \Collection();
		$eStructure = \structure\Structure::getConnected();
		$isVatFromDocument = self::hasVatLine($fecData);
		$numbersLinked = [];

		foreach($fecData as $data) {

			$eAccount = $cAccount[trim($data[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], '0')] ?? new \account\Account();
			if($eAccount->empty()) {
				if(
					\account\AccountLabelLib::isFromClass(
						$data[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL],
						\account\AccountSetting::BANK_ACCOUNT_CLASS)
				) {
					$eAccount = $cAccount[\account\AccountSetting::BANK_ACCOUNT_CLASS] ?? new \account\Account();
				} else { // On va boucler pour retrouver le account le plus proche
					$eAccount = \account\AccountLib::findByAccountNumber($cAccount, $data[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL]);

				}
			}

			if($data[FecLib::FEC_COLUMN_JOURNAL_CODE] === \journal\JournalSetting::JOURNAL_CODE_BANK) {
				$eJournalCode = \journal\JournalCodeLib::askBank();
			} else {
				$eJournalCode = \journal\JournalCodeLib::askByCode($data[FecLib::FEC_COLUMN_JOURNAL_CODE]);
			}

			$date = date('Y-m-d', strtotime($data[\preaccounting\FecLib::FEC_COLUMN_DATE]));
			$documentDate = date('Y-m-d', strtotime($data[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT_DATE]));
			$paymentDate = $data[\preaccounting\FecLib::FEC_COLUMN_PAYMENT_DATE] !== NULL ? date('Y-m-d', strtotime($data[\preaccounting\FecLib::FEC_COLUMN_PAYMENT_DATE])) : NULL;
			$ePaymentMethod = $cPaymentMethod->find(fn($e) => $e['name'] === $data[\preaccounting\FecLib::FEC_COLUMN_PAYMENT_METHOD])->first();

			if($isVatFromDocument) {
				$vatRule = \account\AccountLib::getVatRuleByClass($eAccount, $eFinancialYear);
			} else {
				$vatRule = \account\AccountLib::getVatRule($eStructure, $eAccount, $eFinancialYear, $date);
			}

			$fw = new \FailWatch();

			$eOperation = new \journal\Operation();

			$eOperation->build([
				'financialYear', 'date',
				'accountNumber', 'accountLabel',
				'description', 'journalCode',
				'document', 'documentDate',
				'amount', 'type',
				'vatRate', 'vatAccountNumber', 'vatRule',
				'operation', 'paymentDate', 'paymentMethod',
				'thirdParty', 'hash',
			], [
				'financialYear' => $eFinancialYear['id'],
				'date' => $date,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => $data[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL],
				'description' => $data[\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION],
				'journalCode' => $eJournalCode['id'] ?? NULL,
				'document' => $data[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT], // On copie l'info
				'documentDate' => $documentDate,
				'amount' => abs($data[\preaccounting\FecLib::FEC_COLUMN_DEVISE_AMOUNT]),
				'type' => $data[\preaccounting\FecLib::FEC_COLUMN_DEBIT] > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'vatRate' => self::getUnlinkedVatRate($data, $eAccount),
				'vatAccountNumber' => NULL,
				'operation' => NULL,
				'paymentDate' => $paymentDate,
				'paymentMethod' => $ePaymentMethod['id'] ?? NULL,
				'vatRule' => $vatRule,
				'thirdParty' => $eOperationBase['thirdParty']['id'] ?? NULL,
				'hash' => $eOperationBase['hash'],
			], new \PropertyList(origin: $isVatFromDocument ? 'document' : NULL));

			$fw->validate();

			// On essaie de rattacher les opérations liées (type TVA) à leurs copines
			if(
				$data[\preaccounting\FecLib::FEC_COLUMN_NUMBER] !== NULL and
				strpos($data[\preaccounting\FecLib::FEC_COLUMN_NUMBER], '-') !== FALSE
			) {

				[$currentNumber, $number] = array_map(intval(...), explode('-', $data[\preaccounting\FecLib::FEC_COLUMN_NUMBER]));

				if($cOperation->offsetExists($number)) {

					$eOperationOrigin = $cOperation->offsetGet($number);
					$eOperation['operation'] = $eOperationOrigin;
					// Une règle que la ligne de caisse a décidée (TVA autoliquidée) ne se lit pas dans le compte de TVA : le 445662
					// et le 4452 la reçoivent avec leur écriture d'origine, où la déclaration la lit (RawLib::intracomAcquisitionByNature())
					$eOperation['vatRule'] = $vatRuleLinked ?? self::getOriginVatRule($eOperation);

					// Seule la première ligne rattachée décrit la TVA de son origine : une TVA autoliquidée en rattache deux, le
					// 445662 puis le 4452, et la charge garde le 445662 comme celle d'une écriture bancaire (OperationLib::prepareOperations())
					if(in_array($number, $numbersLinked, TRUE) === FALSE) {

						\journal\Operation::model()
							->update($eOperationOrigin, [
								'vatRate' => self::getLinkedVatRate($eStructure, $data, $eOperation, $cOperation[$number]),
								'vatAccountNumber' => $eOperation['accountNumber'],
								'vatRule' => $eOperation['vatRule'],
							]);

						$numbersLinked[] = $number;

					}

				}
				$offset = $currentNumber;
			} else {
				$offset = (int)$data[\preaccounting\FecLib::FEC_COLUMN_NUMBER];
			}

			\journal\OperationLib::create($eOperation);

			if($eCashflow->notEmpty()) {

				$eOperationCashflow = new \journal\OperationCashflow([
					'operation' => $eOperation,
					'cashflow' => $eCashflow,
					'amount' => min($eOperation['amount'], abs($eCashflow['amount'])),
					'hash' => $eOperation['hash'],
				]);

				\journal\OperationCashflow::model()->insert($eOperationCashflow);

			}

			$cOperation->offsetSet($offset, $eOperation);

		}

	}

	/**
	 * La TVA d'une pièce suit son document, qui l'a portée ou non, et non le régime que l'historique de
	 * la structure donne à sa date : une vente taxée s'importe HT et TVA même si la structure se déclare
	 * non redevable ce jour-là. Une facture reçue n'en porte déjà aucune ligne quand la structure ne
	 * déduit pas, RatioTransaction ayant mis sa TVA dans la charge.
	 */
	private static function hasVatLine(array $fecData): bool {

		foreach($fecData as $data) {

			if(\account\AccountLabelLib::isFromClass($data[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::VAT_CLASS)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Une ligne de TVA née sans sa base, la bascule du compte d'attente au règlement, garde son taux :
	 * la déclaration n'a aucune écriture liée où le lire. Une ligne rattachée par son numéro composé
	 * laisse le sien à l'écriture d'origine.
	 */
	private static function getUnlinkedVatRate(array $data, \account\Account $eAccount): float {

		if(
			$eAccount->empty() or
			str_contains((string)$data[\preaccounting\FecLib::FEC_COLUMN_NUMBER], '-') or
			\account\AccountLabelLib::isFromClasses($eAccount['class'], [\account\AccountSetting::VAT_BUY_CLASS_PREFIX, \account\AccountSetting::VAT_SELL_CLASS_PREFIX]) === FALSE
		) {
			return 0.0;
		}

		return (float)$data[\preaccounting\FecLib::EXTRA_FEC_COLUMN_VAT_RATE];

	}

	/**
	 * Le taux que la ligne de TVA donne à son écriture d'origine. La précomptabilité le porte sur la ligne :
	 * le retrouver par le quotient de la TVA sur la base, deux montants arrondis au centime, se trompe de
	 * taux sur une petite base (0,01 € de TVA sur 0,27 € donne 3,7 %, le taux le plus proche est 2,1 %
	 * quand la vente est à 5,5 %). Le quotient ne sert que pour une ligne qui ne porte aucun taux.
	 */
	private static function getLinkedVatRate(\structure\Structure $eStructure, array $data, \journal\Operation $eOperationVat, \journal\Operation $eOperationOrigin): float {

		$vatRate = (float)$data[\preaccounting\FecLib::EXTRA_FEC_COLUMN_VAT_RATE];

		if($vatRate === 0.0) {
			$vatRate = round($eOperationVat['amount'] / $eOperationOrigin['amount'], 4) * 100;
		}

		return \vat\VatLib::getClosestVatRate($eStructure, $vatRate);

	}

	/**
	 * La règle de TVA que la ligne de TVA partage avec son écriture d'origine, comme le demande le
	 * contrôle d'intégrité (\vat\DevObserverLib::checkVatRules()). Un compte d'attente n'a pas de règle
	 * à lui, et AccountLib::getVatRule() le dit hors champ : les deux lignes prennent alors la règle du
	 * compte où cette TVA basculera au règlement, sans quoi un produit taxé se lirait hors champ.
	 */
	private static function getOriginVatRule(\journal\Operation $eOperationVat): ?string {

		if(\account\AccountLabelLib::isFromClass($eOperationVat['accountNumber'], \account\AccountSetting::VAT_SELL_PENDING_CLASS)) {
			return \journal\Operation::VAT_STD_COLLECTED;
		}

		if(\account\AccountLabelLib::isFromClass($eOperationVat['accountNumber'], \account\AccountSetting::VAT_BUY_PENDING_CLASS)) {
			return \journal\Operation::VAT_STD_DEDUCTIBLE;
		}

		return $eOperationVat['vatRule'];

	}


}
