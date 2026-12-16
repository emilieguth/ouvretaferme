<?php
namespace company;

/**
 * Le registre des justificatifs du parc (R-139). Une ligne s'écrit à la lecture, seul moment où les
 * valeurs lues existent, et la passe horaire tient tout le reste à jour (R-144). Aucune requête ne
 * joint la base commune et celle d'une structure : chaque base se lit seule, le registre s'écrit
 * ensuite par ses identifiants.
 */
class ProofRegisterLib extends ProofRegisterCrud {

	// Le registre ne garde pas un justificatif supprimé au-delà (R-145)
	const DELETED_MONTHS = 12;

	// Les valeurs comparées entre la lecture et la valeur d'aujourd'hui, avec leur bit dans `corrected`,
	// dans l'ordre où l'écran les nomme
	const CORRECTED = [
		'amount' => ProofRegister::AMOUNT,
		'date' => ProofRegister::DATE,
		'number' => ProofRegister::NUMBER,
		'direction' => ProofRegister::DIRECTION,
		'siren' => ProofRegister::SIREN,
		'currency' => ProofRegister::CURRENCY,
	];

	// Les bits de `proof.edited` qui disent chacune de ces valeurs corrigée à la main. Une nature corrigée
	// fixe le sens (`prepareNature()`) et retourne le signe du montant (`ProofLib::prepareSign()`), elle
	// les corrige donc aussi.
	const CORRECTED_EDITED = [
		'amount' => [\proof\Proof::AMOUNT, \proof\Proof::NATURE],
		'date' => [\proof\Proof::DATE],
		'number' => [\proof\Proof::NUMBER],
		'direction' => [\proof\Proof::DIRECTION, \proof\Proof::NATURE],
		'siren' => [\proof\Proof::THIRD_PARTY],
		'currency' => [\proof\Proof::CURRENCY],
	];

	// Les filtres de l'écran qui ne sont pas une colonne
	const READINGS = ['read', 'reading', 'unreadable', 'never'];
	const ATTACHMENTS = ['suggestion', 'manual'];

	// Ce qu'un geste rattache, à la main ou en acceptant une proposition : une facture électronique se
	// rattache seule
	const LINKED = [
		ProofRegister::CASHFLOW,
		ProofRegister::CASH,
		ProofRegister::OPERATION,
	];

	const PER_PAGE = 100;

	// Le dernier sort l'emporte : « ce qui en est fait » est la valeur la plus avancée (R-141)
	const OUTCOMES = [
		ProofRegister::TO_ATTACH,
		ProofRegister::SUGGESTED,
		ProofRegister::SUGGESTION_REJECTED,
		ProofRegister::CASHFLOW,
		ProofRegister::CASH,
		ProofRegister::OPERATION,
		ProofRegister::INVOICING,
		ProofRegister::DUPLICATE,
		ProofRegister::DISCARDED,
		ProofRegister::DELETED,
	];

	// Le dernier doNN qui change une table que lisent la passe et la fiche, même par une colonne qu'ils ne
	// lisent pas : une base en retard sur lui n'a pas la table telle que le module la décrit. Un doNN qui
	// change l'une d'elles monte cette constante, ce que `testNoLaterMigrationChangesWhatTheRegisterReads` exige.
	// - do265 : index de `proof.createdBy`, après `proof.email` de do261 et l'index de `bankCashflow` de do257 ;
	// - do270 : `bankCashflow.remittance` ;
	// - do275 : index de `journalOperation` par numéro de compte ;
	// - do276 : `thirdParty.user` et `proof.payer` ;
	// - do278 : `bankCashflow.declined` ;
	// - do280 : la nature `other` de `proof.nature`.
	// - do282 : la fin de conservation `proof.expiresAt`.
	// - do285 : la valeur `locked` de `proof.reading`.
	// - do286 : la valeur `accepted` de `proofSuggestion.status`.
	// - do295 : l'autoliquidation `proof.vatAutoLiquidation`.
	// - do298 : `proof.expiresAt`, qui refuse NULL.
	// - do299 : les index de `proof.siren` et de `proof.vatNumber`.
	// - do300 : `proof.thirdPartyNameDoubtful`, `proof.siret` et `proof.doubted`.
	// - do301 : `thirdParty.accountNumber` bornée à 10 caractères dans le modèle, sans changement de base.
	// - do306 : les natures `cash-withdrawal` et `cash-deposit` de `proof.nature`.
	// - do307 : la nature `payment-notice` de `proof.nature`.
	// - do308 : le reste à régler `proof.amountDueForPayment` et le doute `amount-due` de `proof.doubted`.
	// - do310 : la nature `social-contribution` de `proof.nature` et l'associé `proof.associate`.
	// - do312 : la nature `payment-schedule` de `proof.nature`, les échéances `proof.installments` et le doute `installments` de `proof.doubted`.
	// - do315 : la nature `tax-payment` de `proof.nature`.
	// - do316 : la nature `cheque-deposit` de `proof.nature`.
	// - do317 : la nature `reminder` de `proof.nature`.
	// - do322 : la colonne `journalOperation.import`, que le registre ne lit pas.
	// - do331 : la colonne `thirdParty.hasSupplierVatOnPayment`, que le registre ne lit pas.
	// - do335 : la valeur `initial-correction` de `cash.source`.
	// - do342 : `thirdParty.type`, `lastName` et `firstNames`, que le registre ne lit pas.
	// - do372 : la nature `payout-statement` de `proof.nature`.
	// - do374 : la nature `payslip` de `proof.nature`.
	// - do375 : la colonne `cash.vatAutoLiquidation`, que le registre ne lit pas.
	// - do378 : la nature `bank-statement` de `proof.nature`, avec `proof.bankImport` et `proof.bankImportRefusal`, que le registre ne lit pas.
	const MIGRATION = 378;

	const ATTACHED = [
		ProofRegister::CASHFLOW,
		ProofRegister::CASH,
		ProofRegister::OPERATION,
		ProofRegister::INVOICING,
	];

	// Les valeurs de la fiche, dans l'ordre de R-156, avec le bit de `edited` qui les dit corrigées à la
	// main. La devise n'en a pas : aucun formulaire ne la propose, et son bit suit celui du montant
	// (G1-3). Le tiers lu, le SIREN, le numéro de TVA et le reste à régler ne se corrigent pas, seul le
	// tiers reconnu se choisit.
	const PROOF = [
		'direction' => \proof\Proof::DIRECTION,
		'thirdPartyName' => NULL,
		'siren' => NULL,
		'vatNumber' => NULL,
		'number' => \proof\Proof::NUMBER,
		'date' => \proof\Proof::DATE,
		'dueDate' => \proof\Proof::DUE_DATE,
		'amount' => \proof\Proof::AMOUNT,
		'vatByRate' => \proof\Proof::VAT,
		'amountDueForPayment' => NULL,
		'currency' => NULL,
		'thirdParty' => \proof\Proof::THIRD_PARTY,
	];

	/**
	 * Ouvre la base de la structure sans la migrer, et dit si elle se lit (CL-67).
	 *
	 * `$bases` vient de `StructureLib::getDatabasesWithTable('proof')`, lu une fois par l'appelant.
	 */
	public static function connect(\structure\Structure $eStructure, array $bases): bool {
		return CompanyLib::connectRegister($eStructure, $bases, self::MIGRATION);
	}

	/**
	 * La passe horaire. Rend le nombre de structures dont la base n'a pas pu se lire : leurs lignes
	 * restent telles quelles, rien n'y passe supprimé sur une base qu'on n'a pas vue.
	 */
	public static function compute(): int {

		$cStructure = CompanyLib::getAccountingStructures();
		$bases = \structure\StructureLib::getDatabasesWithTable('proof');

		$failedIds = [];

		foreach($cStructure as $eStructure) {

			try {

				if(self::connect($eStructure, $bases) === FALSE) {
					$failedIds[] = $eStructure['id'];
					continue;
				}

				self::synchronizeStructure($eStructure);

			} catch(\Exception) {
				$failedIds[] = $eStructure['id'];
			}

		}

		self::deleteOutside($cStructure->getIds());

		self::purge();

		return count($failedIds);

	}

	/**
	 * Recopie les valeurs lues, puis aligne la ligne sur le justificatif. Appelée par la lecture, hors de
	 * sa transaction et sur la base déjà ouverte. `$values` est `NULL` pour un justificatif illisible, qui
	 * garde ce qu'une lecture précédente avait relevé, comme le justificatif lui-même.
	 */
	public static function read(\structure\Structure $eStructure, int $proofId, ?array $values): void {

		$valuesRead = [];

		if($values !== NULL) {
			foreach(array_keys(self::CORRECTED) as $property) {
				$valuesRead['read'.ucfirst($property)] = $values[$property];
			}
		}

		// La passe peut créer la ligne entre la lecture du registre et son écriture : elle existe alors, et
		// le second passage y pose les valeurs lues, que la passe ne connaît pas
		try {
			self::synchronizeStructure($eStructure, $proofId, $valuesRead);
		} catch(\DuplicateException) {
			self::synchronizeStructure($eStructure, $proofId, $valuesRead);
		}

	}

	/**
	 * Aligne les lignes d'une structure, ou d'un seul de ses justificatifs, sur sa base, déjà ouverte.
	 * Cinq lectures dans la base de la structure, une dans la base commune, puis l'écriture des seules
	 * propriétés qui ont changé : la passe repasse sur tout le parc chaque heure.
	 */
	public static function synchronizeStructure(\structure\Structure $eStructure, ?int $proofId = NULL, array $valuesRead = []): void {

		$now = \Clock::datetime();

		$cProof = \proof\Proof::model()
			->select([
				'id', 'type', 'files', 'size', 'createdAt', 'createdBy',
				'reading', 'readAt', 'edited',
				'direction', 'nature', 'date', 'amount', 'currency', 'number', 'siren', 'vatNumber', 'thirdPartyName',
				'duplicateOf', 'invoicing',
				'status', 'erasedAt', 'deletedAt'
			])
			->whereId($proofId, if: $proofId !== NULL)
			->getCollection(index: 'id');

		$attached = self::getAttached($proofId);
		$suggestions = self::getSuggestions($proofId);

		$cProofRegister = ProofRegister::model()
			->select(ProofRegister::getSelection())
			->whereStructure($eStructure)
			->whereProof($proofId, if: $proofId !== NULL)
			->getCollection(index: 'proof');

		$excluded = CompanyLib::isExcludedFromRegister($eStructure);

		foreach($cProof as $eProof) {

			if($cProofRegister->offsetExists($eProof['id'])) {
				$eProofRegister = $cProofRegister[$eProof['id']];
			} else {
				$eProofRegister = new ProofRegister([
					'structure' => $eStructure,
					'proof' => $eProof['id'],
					'readDirection' => NULL,
					'readDate' => NULL,
					'readAmount' => NULL,
					'readCurrency' => NULL,
					'readNumber' => NULL,
					'readSiren' => NULL,
					'attachedAt' => NULL,
					'outcomeAt' => NULL,
				]);
			}

			$values = $valuesRead + self::getValues($eProof, $eProofRegister, $attached[$eProof['id']] ?? NULL, $suggestions[$eProof['id']] ?? [], $now);
			$values['excluded'] = $excluded;

			self::write($eProofRegister, $values, $now, $eProof['edited']);

		}

		if($proofId !== NULL) {
			return;
		}

		// Un justificatif qui n'est plus dans sa base a été purgé : la ligne le dit, puis s'en va avec les
		// autres supprimés
		foreach($cProofRegister as $eProofRegister) {

			if(
				$cProof->offsetExists($eProofRegister['proof']) or
				$eProofRegister['status'] === ProofRegister::DELETED
			) {
				continue;
			}

			self::write($eProofRegister, [
				'status' => ProofRegister::DELETED,
				'deletedAt' => $now,
				'outcome' => ProofRegister::DELETED,
				'outcomeAt' => $now,
			], $now, NULL);

		}

	}

	/**
	 * Le premier rattachement de chaque justificatif à une opération bancaire, une ligne de caisse ou une
	 * écriture, et la forme la plus avancée.
	 *
	 * @return array<int, array{outcome: string, at: string}>
	 */
	private static function getAttached(?int $proofId): array {

		$attached = [];

		foreach([
			ProofRegister::CASHFLOW => \proof\Cashflow::model(),
			ProofRegister::CASH => \proof\Cash::model(),
			ProofRegister::OPERATION => \proof\Operation::model(),
		] as $outcome => $mLink) {

			$rows = $mLink
				->select([
					'proof',
					'first' => new \Sql('MIN(createdAt)')
				])
				->whereProof($proofId, if: $proofId !== NULL)
				->group('proof')
				->getCollection();

			foreach($rows as $row) {

				$id = $row['proof']['id'];

				if(array_key_exists($id, $attached)) {
					$attached[$id] = [
						'outcome' => $outcome,
						'at' => min($attached[$id]['at'], $row['first']),
					];
				} else {
					$attached[$id] = [
						'outcome' => $outcome,
						'at' => $row['first'],
					];
				}

			}

		}

		return $attached;

	}

	/**
	 * Les états des suggestions de chaque justificatif.
	 *
	 * @return array<int, string[]>
	 */
	private static function getSuggestions(?int $proofId): array {

		$rows = \proof\Suggestion::model()
			->select(['proof', 'status'])
			->whereProof($proofId, if: $proofId !== NULL)
			->group(['proof', 'status'])
			->getCollection();

		$suggestions = [];

		foreach($rows as $row) {
			$suggestions[$row['proof']['id']][] = $row['status'];
		}

		return $suggestions;

	}

	/**
	 * Le registre mesure la lecture : un justificatif que l'offre n'a pas laissé lire n'a jamais été lu,
	 * comme un justificatif d'avant la lecture.
	 */
	private static function getReading(?string $reading): ?string {

		return match($reading) {
			\proof\Proof::READING => ProofRegister::READING,
			\proof\Proof::READ => ProofRegister::READ,
			\proof\Proof::UNREADABLE => ProofRegister::UNREADABLE,
			\proof\Proof::LOCKED, NULL => NULL,
		};

	}

	private static function getValues(\proof\Proof $eProof, ProofRegister $eProofRegister, ?array $attached, array $suggestions, string $now): array {

		$outcome = self::getOutcome($eProof, $attached, $suggestions);

		// Un mouvement d'espèces n'a ni sens, ni SIREN, ni tiers, même lus avant que sa nature ne change
		// (`Proof::isCashMovement()`) : le justificatif les garde pour le jour où sa nature est rendue
		$isCashMovement = $eProof->isCashMovement();

		$values = [
			'type' => $eProof['type'],
			'files' => $eProof['files'],
			'size' => $eProof['size'],
			'depositedAt' => $eProof['createdAt'],
			'depositedBy' => $eProof['createdBy'],
			'reading' => self::getReading($eProof['reading']),
			'readAt' => $eProof['readAt'],
			'direction' => $isCashMovement ? NULL : $eProof['direction'],
			'nature' => $eProof['nature'],
			'date' => $eProof['date'],
			'amount' => $eProof['amount'],
			'currency' => $eProof['currency'],
			'number' => $eProof['number'],
			'siren' => $isCashMovement ? NULL : $eProof['siren'],
			// Sans SIREN ni numéro de TVA, le tiers peut être un particulier : il ne passe pas au registre (R-142)
			'thirdPartyName' => ($isCashMovement === FALSE and ($eProof['siren'] !== NULL or $eProof['vatNumber'] !== NULL)) ? $eProof['thirdPartyName'] : NULL,
			'outcome' => $outcome,
			// Une proposition acceptée vit autant que le rattachement qu'elle a fait : le détacher la refuse
			'suggestionAccepted' => in_array(\proof\Suggestion::ACCEPTED, $suggestions),
			'status' => $eProof['status'],
			'erasedAt' => $eProof['erasedAt'],
			'deletedAt' => $eProof['deletedAt'],
		];

		// Une ligne neuve ne date que ce que la base de la structure date : un rattachement par son lien,
		// une suppression par sa date. Le reste a eu lieu avant le registre, à une date qu'il ne connaît pas,
		// et l'heure de la passe la ferait passer pour celle de l'événement. Une ligne qui existe voit son
		// sort changer entre deux passes, à l'heure près.
		if($eProofRegister->exists() === FALSE) {

			if($outcome === ProofRegister::DELETED) {
				$values['outcomeAt'] = $eProof['deletedAt'];
			} else if(in_array($outcome, self::ATTACHED)) {
				$values['outcomeAt'] = $attached['at'] ?? NULL;
			} else {
				$values['outcomeAt'] = NULL;
			}

		} else if($eProofRegister['outcome'] !== $outcome) {
			$values['outcomeAt'] = $now;
		}

		// Le premier rattachement ne se réécrit pas : un justificatif détaché puis rattaché garde sa date.
		// Le lien la porte, et une facture électronique, qui n'en a pas, se date par la passe qui la voit
		// arriver.
		if($eProofRegister->exists() === FALSE or $eProofRegister['attachedAt'] === NULL) {

			if($attached !== NULL) {
				$values['attachedAt'] = $attached['at'];
			} else if(
				$outcome === ProofRegister::INVOICING and
				$eProofRegister->exists() and
				$eProofRegister['outcome'] !== $outcome
			) {
				$values['attachedAt'] = $now;
			} else {
				$values['attachedAt'] = NULL;
			}

		}

		return $values;

	}

	private static function getOutcome(\proof\Proof $eProof, ?array $attached, array $suggestions): string {

		$outcomes = [ProofRegister::TO_ATTACH];

		if(in_array(\proof\Suggestion::PROPOSED, $suggestions)) {
			$outcomes[] = ProofRegister::SUGGESTED;
		}

		if(in_array(\proof\Suggestion::REJECTED, $suggestions)) {
			$outcomes[] = ProofRegister::SUGGESTION_REJECTED;
		}

		if($attached !== NULL) {
			$outcomes[] = $attached['outcome'];
		}

		if($eProof['invoicing']->notEmpty()) {
			$outcomes[] = ProofRegister::INVOICING;
		}

		$outcomes[] = match($eProof['status']) {
			\proof\Proof::ACTIVE => ProofRegister::TO_ATTACH,
			\proof\Proof::DELETED => ProofRegister::DELETED,
		};

		return self::OUTCOMES[max(array_map(fn(string $outcome) => array_search($outcome, self::OUTCOMES), $outcomes))];

	}

	/**
	 * Pose les valeurs sur la ligne et n'écrit que celles qui ont changé, `corrected` recalculé sur la
	 * ligne complétée. Sans `$edited`, le justificatif a quitté sa base : ses corrections ne se lisent plus,
	 * la ligne garde celles qu'elle porte.
	 */
	private static function write(ProofRegister $eProofRegister, array $values, string $now, ?\Set $edited): void {

		$propertiesChanged = [];

		foreach($values as $property => $value) {

			if($eProofRegister->exists() and self::isSame($eProofRegister[$property], $value)) {
				continue;
			}

			$eProofRegister[$property] = $value;
			$propertiesChanged[] = $property;

		}

		$corrected = ($edited === NULL) ? $eProofRegister['corrected'] : self::getCorrected($eProofRegister, $edited);

		if($eProofRegister->exists() === FALSE or self::isSame($eProofRegister['corrected'], $corrected) === FALSE) {
			$eProofRegister['corrected'] = $corrected;
			$propertiesChanged[] = 'corrected';
		}

		if($eProofRegister->exists() === FALSE) {
			$eProofRegister['updatedAt'] = $now;
			self::create($eProofRegister);
			return;
		}

		if($propertiesChanged === []) {
			return;
		}

		$eProofRegister['updatedAt'] = $now;
		$propertiesChanged[] = 'updatedAt';

		self::update($eProofRegister, $propertiesChanged);

	}

	/**
	 * Une valeur lue différente de la valeur d'aujourd'hui. Le sens est toujours rendu par la lecture :
	 * une ligne sans sens lu n'a pas de valeurs lues, parce que le justificatif a été lu avant que le
	 * registre existe, et rien n'y est alors tenu pour corrigé. Une valeur que la lecture n'a pas trouvée
	 * et que la structure a saisie complète le justificatif, elle ne corrige rien.
	 *
	 * Seule une correction à la main compte (décidé le 2026-11-14) : une valeur que la lecture écrit
	 * autrement qu'elle ne l'a lue, parce que `\proof\ReaderLib::secure()` la vide, la remplace ou change la nature,
	 * n'a pas son bit dans `proof.edited`, et ne corrige rien.
	 */
	private static function getCorrected(ProofRegister $eProofRegister, \Set $edited): \Set {

		$corrected = new \Set();

		if($eProofRegister['readDirection'] === NULL) {
			return $corrected;
		}

		// Le sens et le SIREN d'un mouvement d'espèces ne sont pas corrigés, ils n'existent plus pour lui :
		// les comparer à la lecture ferait passer pour une correction le changement de nature
		$properties = $eProofRegister->isCashMovement() ?
			array_diff_key(self::CORRECTED, array_flip(['direction', 'siren'])) :
			self::CORRECTED;

		foreach($properties as $property => $bit) {
			$read = $eProofRegister['read'.ucfirst($property)];

			if(
				$read !== NULL and
				self::isSame($read, $eProofRegister[$property]) === FALSE and
				array_any(self::CORRECTED_EDITED[$property], fn(int $bitEdited) => $edited->value($bitEdited))
			) {
				$corrected->value($bit, TRUE);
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

		return ((string)$value === (string)$valueNew);

	}

	/**
	 * La tuile de la synthèse comptable : les structures qui ont déposé au moins un justificatif, supprimés
	 * compris, et les justificatifs que le parc garde (arbitrage du 11/10).
	 */
	public static function countForStatistics(): array {

		return ProofRegister::model()
			->select([
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
				'proofs' => new \Sql('COUNT(CASE WHEN status != '.ProofRegister::model()->format(ProofRegister::DELETED).' THEN 1 END)', 'int'),
			])
			->whereExcluded(FALSE)
			->get()
			->extracts(['structures', 'proofs']);

	}

	/**
	 * Les justificatifs de chaque structure, pour le détail de la bêta dans les statistiques. Les déposés
	 * sont ceux de countForStatistics(), dont leur somme redonne le total de la carte ; les rattachés en
	 * sont l'usage, un justificatif déposé puis laissé de côté ne servant à rien. Les fichiers conservés et
	 * leur taille disent ce que chaque structure fait stocker, sans limite de nombre (décidé le 2026-11-05) :
	 * de quoi repérer un abus. Un fichier effacé ne pèse plus rien, ni un justificatif à la corbeille, qui
	 * part à la purge.
	 *
	 * @return array{deposited: array<int, int>, attached: array<int, int>, files: array<int, int>, size: array<int, int>} Les nombres par id de structure
	 */
	public static function countByStructure(): array {

		$outcomesAttached = array_map(
			fn(string $outcome) => ProofRegister::model()->format($outcome),
			[ProofRegister::CASHFLOW, ProofRegister::CASH, ProofRegister::OPERATION, ProofRegister::INVOICING]
		);

		$cProofRegister = ProofRegister::model()
			->select([
				'structure',
				'deposited' => new \Sql('COUNT(*)', 'int'),
				'attached' => new \Sql('SUM(outcome IN ('.implode(', ', $outcomesAttached).'))', 'int'),
				'files' => new \Sql('SUM(IF(erasedAt IS NULL, files, 0))', 'int'),
				'size' => new \Sql('SUM(IF(erasedAt IS NULL, size, 0))', 'int'),
			])
			->whereExcluded(FALSE)
			->whereStatus('!=', ProofRegister::DELETED)
			->group('structure')
			->getCollection();

		$counts = ['deposited' => [], 'attached' => [], 'files' => [], 'size' => []];

		foreach($cProofRegister as $eProofRegister) {
			foreach(array_keys($counts) as $column) {
				$counts[$column][$eProofRegister['structure']['id']] = $eProofRegister[$column];
			}
		}

		return $counts;

	}

	/**
	 * Pose la recherche de l'écran sur le modèle, sauf les filtres de `$propertiesExclude` : chaque option
	 * d'un filtre porte le nombre de justificatifs qu'elle trouverait sous tous les autres filtres.
	 */
	private static function applySearch(\Search $search, array $propertiesExclude = []): ProofRegisterModel {

		$filters = $search->getFiltered($propertiesExclude);

		$mProofRegister = ProofRegister::model()->whereExcluded(FALSE);

		if(isset($filters['id'])) {
			$mProofRegister->whereStructure($filters['id']);
		}

		if(isset($filters['name'])) {
			$mProofRegister->whereStructure('IN', new \structure\StructureModel()
				->select('id')
				->whereName('LIKE', '%'.$filters['name'].'%')
				->getSql());
		}

		if(isset($filters['reading'])) {

			match($filters['reading']) {
				'read' => $mProofRegister->whereReading(ProofRegister::READ),
				'reading' => $mProofRegister->whereReading(ProofRegister::READING),
				'unreadable' => $mProofRegister->whereReading(ProofRegister::UNREADABLE),
				'never' => $mProofRegister->whereReading(NULL),
			};

		}

		if(isset($filters['outcome'])) {
			$mProofRegister->whereOutcome($filters['outcome']);
		}

		if(isset($filters['attachment'])) {

			match($filters['attachment']) {
				'suggestion' => $mProofRegister->whereSuggestionAccepted(TRUE),
				'manual' => $mProofRegister
					->whereOutcome('IN', self::LINKED)
					->whereSuggestionAccepted(FALSE),
			};

		}

		if(isset($filters['corrected'])) {
			$mProofRegister->where('(corrected & '.self::CORRECTED[$filters['corrected']].') != 0');
		}

		return $mProofRegister;

	}

	/**
	 * Une page de la liste de l'écran, les derniers dépôts en tête.
	 */
	public static function getForAdmin(\Search $search, int $page): \Collection {

		return self::applySearch($search)
			->select(ProofRegister::getSelection() + [
				'structure' => ['name'],
				'depositedBy' => ['firstName', 'lastName'],
				'readDelay' => self::getReadDelaySql(),
			])
			->sort(['depositedAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection($page * self::PER_PAGE, self::PER_PAGE);

	}

	/**
	 * La ligne de la fiche d'un justificatif.
	 */
	public static function getForSheet(int $id): ProofRegister {

		return ProofRegister::model()
			->select(ProofRegister::getSelection() + [
				'structure' => ['name', 'version'],
				'depositedBy' => ['firstName', 'lastName'],
				'readDelay' => self::getReadDelaySql(),
			])
			->whereId($id)
			->get();

	}

	private static function getReadDelaySql(): \Sql {
		return new \Sql('TIMESTAMPDIFF(SECOND, depositedAt, readAt)', 'int');
	}

	/**
	 * Les nombres de l'écran, sur toute la recherche et jamais sur la page affichée : la phrase, la barre
	 * des lectures, et chaque option des filtres des rattachements et des champs corrigés.
	 */
	public static function countForAdmin(\Search $search): array {

		$count = fn(string $condition) => new \Sql('COUNT(CASE WHEN '.$condition.' THEN 1 END)', 'int');
		$reading = fn(string $value) => 'reading = '.ProofRegister::model()->format($value);

		$eProofRegisterCount = self::applySearch($search)
			->select([
				'total' => new \Sql('COUNT(*)', 'int'),
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
				'read' => $count($reading(ProofRegister::READ)),
				'reading' => $count($reading(ProofRegister::READING)),
				'unreadable' => $count($reading(ProofRegister::UNREADABLE)),
				'never' => $count('reading IS NULL'),
			])
			->get();

		$counts = $eProofRegisterCount->extracts(['total', 'structures', 'read', 'reading', 'unreadable', 'never']);

		$counts['percents'] = [];

		foreach(['read', 'reading', 'unreadable'] as $part) {
			$counts['percents'][$part] = ($counts['total'] > 0) ? round($counts[$part] / $counts['total'] * 100, 2) : 0;
		}

		$counts['readMedian'] = self::getReadMedian($search);

		$counts['outcomes'] = array_fill_keys(self::OUTCOMES, 0);

		$cProofRegister = self::applySearch($search, ['outcome'])
			->select([
				'outcome',
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group('outcome')
			->getCollection();

		foreach($cProofRegister as $eProofRegister) {
			$counts['outcomes'][$eProofRegister['outcome']] = $eProofRegister['count'];
		}

		$counts['attachments'] = self::applySearch($search, ['attachment'])
			->select([
				'suggestion' => $count('suggestionAccepted = 1'),
				'manual' => $count('suggestionAccepted = 0 AND outcome IN ('.implode(', ', array_map(fn(string $outcome) => ProofRegister::model()->format($outcome), self::LINKED)).')'),
			])
			->get()
			->extracts(self::ATTACHMENTS);

		$select = [];

		foreach(self::CORRECTED as $field => $bit) {
			$select[$field] = $count('(corrected & '.$bit.') != 0');
		}

		$counts['corrected'] = self::applySearch($search, ['corrected'])
			->select($select)
			->get()
			->extracts(array_keys(self::CORRECTED));

		return $counts;

	}

	/**
	 * Le délai en dessous duquel la moitié des justificatifs lus l'ont été, arrondi au-dessus à l'heure,
	 * ou à la minute sous une heure, pour que la phrase « en moins de » reste vraie. Une lecture datée
	 * d'avant son dépôt est une lecture rejouée, qui ne dit rien du délai.
	 */
	private static function getReadMedian(\Search $search): ?int {

		$delays = self::applySearch($search)
			->select([
				'delay' => new \Sql('TIMESTAMPDIFF(SECOND, depositedAt, readAt)', 'int'),
			])
			->whereReading(ProofRegister::READ)
			->where('readAt >= depositedAt')
			->getCollection()
			->getColumn('delay');

		if($delays === []) {
			return NULL;
		}

		sort($delays);

		$middle = intdiv(count($delays), 2);

		$median = (count($delays) % 2 === 1) ? $delays[$middle] : ($delays[$middle - 1] + $delays[$middle]) / 2;

		$unit = ($median >= 3600) ? 3600 : 60;

		return (int)max($unit, ceil($median / $unit) * $unit);

	}

	/**
	 * Le justificatif dans la base de sa structure, déjà ouverte par `connect()` (R-155), avec ses
	 * fichiers, ses rattachements et ses suggestions. Sans le texte lu, qui ne s'affiche pas (R-157).
	 * Vide quand il n'y est plus (CL-66).
	 */
	public static function getProof(ProofRegister $eProofRegister): \proof\Proof {

		$eProof = \proof\Proof::model()
			->select([
				'id', 'fileName', 'type', 'size', 'files', 'status', 'erasedAt',
				'reading', 'readAt',
				'direction', 'nature', 'thirdPartyName', 'siren', 'vatNumber', 'number', 'date', 'dueDate', 'amount', 'amountDueForPayment', 'vatByRate', 'currency',
				'thirdParty' => ['name'],
				'edited'
			])
			->whereId($eProofRegister['proof'])
			->get();

		if($eProof->empty()) {
			return $eProof;
		}

		$cProof = new \Collection([$eProof]);

		\proof\ProofLib::fillLinks($cProof);
		\proof\ProofLib::fillFiles($cProof);

		$eProof['cSuggestion'] = \proof\SuggestionLib::getByProofWithTargets($eProof);

		// La date de la suggestion se lit sur elle : `outcomeAt` date aussi bien la première passe du registre
		$cSuggestionProposed = $eProof['cSuggestion']->find(fn($eSuggestion) => $eSuggestion['status'] === \proof\Suggestion::PROPOSED);
		$eProof['suggestedAt'] = $cSuggestionProposed->empty() ? NULL : min($cSuggestionProposed->getColumn('createdAt'));

		return $eProof;

	}

	/**
	 * Une page du justificatif, cherchée parmi les siennes : l'identifiant vient de l'adresse.
	 */
	public static function getFile(ProofRegister $eProofRegister, int $fileId): \proof\File {

		return \proof\File::model()
			->select(\proof\File::getSelection())
			->whereId($fileId)
			->whereProof($eProofRegister['proof'])
			->get();

	}

	/**
	 * Ce qui a été lu et ce que porte le justificatif aujourd'hui (R-156), propriété par propriété. Le
	 * registre garde la valeur lue des champs de `CORRECTED` depuis qu'il existe. Pour les autres, et
	 * pour un justificatif lu avant lui, la valeur lue est celle d'aujourd'hui tant que la structure n'y
	 * a pas touché, la lecture écrivant tout ce que `edited` ne protège pas (`ReadLib::read()`).
	 * Ailleurs, `known` est faux : ce qui a été lu ne se retrouve plus. Le tiers reconnu ne se lit
	 * jamais, il se rapproche des tiers de la structure.
	 *
	 * @return array<string, array{read: mixed, known: bool, current: mixed, changed: bool, edited: bool}>
	 */
	public static function getReadingValues(\proof\Proof $eProof, ProofRegister $eProofRegister): array {

		$hasRead = ($eProof['reading'] === \proof\Proof::READ or $eProofRegister['readDirection'] !== NULL);

		$values = [];

		foreach(self::PROOF as $property => $bit) {

			$current = $eProof[$property];
			$read = NULL;
			$known = FALSE;
			$changed = FALSE;

			if($hasRead and $property !== 'thirdParty') {

				if(array_key_exists($property, self::CORRECTED) and $eProofRegister['readDirection'] !== NULL) {
					$read = $eProofRegister['read'.ucfirst($property)];
					$known = TRUE;
					$changed = ($read !== NULL and self::isSame($read, $current) === FALSE);
				} else if($eProof['edited']->value(\proof\ReadLib::EDITED[$property]) === FALSE) {
					$read = $current;
					$known = TRUE;
				}

			}

			$values[$property] = [
				'read' => $read,
				'known' => $known,
				'current' => $current,
				'changed' => $changed,
				'edited' => ($bit !== NULL and $eProof['edited']->value($bit)),
			];

		}

		return $values;

	}

	/**
	 * Une structure sortie du parc comptable emporte ses lignes (R-145).
	 */
	private static function deleteOutside(array $structureIds): void {

		// Les valeurs lues ne se reconstituent pas : une population vide dit que la base commune a mal
		// répondu, pas que le parc comptable a disparu. Un `NOT IN` vide ne retient aucune ligne
		// (`whereBuild()`), et c'est ce qui la laisse sans effet.
		$cProofRegister = ProofRegister::model()
			->select(['id'])
			->whereStructure('NOT IN', $structureIds)
			->getCollection();

		foreach($cProofRegister as $eProofRegister) {
			self::delete($eProofRegister);
		}

	}

	/**
	 * Un justificatif supprimé reste douze mois au registre (R-145).
	 */
	private static function purge(): void {

		$cProofRegister = ProofRegister::model()
			->select(['id'])
			->whereStatus(ProofRegister::DELETED)
			->whereDeletedAt('<', \Clock::now()->modify('-'.self::DELETED_MONTHS.' months')->format('Y-m-d H:i:s'))
			->getCollection();

		foreach($cProofRegister as $eProofRegister) {
			self::delete($eProofRegister);
		}

	}

}
?>
