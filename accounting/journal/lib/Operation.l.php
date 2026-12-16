<?php
namespace journal;

class OperationLib extends OperationCrud {

	const MAX_BY_PAGE = 300;

	// Un lot écrit au plus `\proof\WritingBatchLib::LIMIT` justificatifs, chacun avec sa facture et son règlement
	const HASH_LIMIT = 2 * \proof\WritingBatchLib::LIMIT;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['account', 'accountNumber', 'accountLabel', 'date', 'description', 'document', 'documentDate', 'amount', 'type', 'vatRate', 'thirdParty', 'hash'];
	}

	/**
	 * Dernier filet avant l'écriture : contrairement à acceptWrite(), appelé par ModulePage
	 * avant la construction de l'élément, on connaît ici l'exercice pour de bon.
	 */
	public static function create(Operation $e): void {

		$eFinancialYear = $e['financialYear'] ?? new \financialYear\FinancialYear();

		if($eFinancialYear->notEmpty() and isset($eFinancialYear['status']) === FALSE) {
			$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
		}

		if($eFinancialYear->empty() or $eFinancialYear->acceptAdd() === FALSE) {
			throw new \FailAction('Operation::FinancialYear.notUpdatable');
		}

		self::checkFinancialYearDate($e);

		$e['occurredAt'] ??= $e['date'];

		parent::create($e);

	}

	/**
	 * Les écritures qu'un générateur produit d'un coup (à-nouveaux, clôture, import), en une requête.
	 * L'état de l'exercice n'y est pas reposé : chaque générateur le tranche avant de produire.
	 */
	public static function createCollection(\Collection $cOperation): void {

		foreach($cOperation as $eOperation) {
			self::checkFinancialYearDate($eOperation);
			$eOperation['occurredAt'] ??= $eOperation['date'];
		}

		Operation::model()->insert($cOperation);

	}

	public static function update(Operation $e, array $properties): void {

		if(array_intersect(['date', 'financialYear'], $properties) !== []) {
			self::checkFinancialYearDate($e);
		}

		if(in_array('date', $properties) and in_array('occurredAt', $properties) === FALSE) {
			$properties = self::prepareOccurredAt($e, $properties);
		}

		parent::update($e, $properties);

		if(in_array('document', $properties) and $e['document'] !== NULL) {
			self::fillGroupDocument($e);
		}

	}

	/**
	 * Une date d'écriture corrigée déplace la survenance qui lui était égale : c'est le jour de l'opération qu'on
	 * corrige. Une survenance déjà distincte garde le jour de l'opération quand l'écriture change de date. La
	 * comparaison se fait sur la base et non sur la propriété postée, parce que le panneau d'une écriture
	 * renvoie `date` à chaque enregistrement (`updateMainOperation()`), qu'elle change ou non. La survenance gardée
	 * est aussi posée sur l'élément, sans être écrite, pour les lignes que le panneau recrée d'après lui : la TVA
	 * (`createVatOperation()`) et la contrepartie de banque (`createBankOperationFromCashflow()`).
	 */
	private static function prepareOccurredAt(Operation $e, array $properties): array {

		$eOperationStored = Operation::model()
			->select(['date', 'occurredAt'])
			->whereId($e['id'])
			->get();

		if($eOperationStored['occurredAt'] === $eOperationStored['date']) {
			$e['occurredAt'] = $e['date'];
			$properties[] = 'occurredAt';
		} else {
			$e['occurredAt'] = $eOperationStored['occurredAt'];
		}

		return $properties;

	}

	/**
	 * La survenance que toutes les écritures d'un groupe partagent quand elle s'écarte de leur date, NULL sinon :
	 * un groupe vide, des survenances différentes ou une survenance égale à une date n'en donnent aucune.
	 */
	private static function getSharedOccurredAt(\Collection $cOperation): ?string {

		$occurredAts = array_values(array_unique($cOperation->getColumn('occurredAt')));

		if(count($occurredAts) !== 1 or in_array($occurredAts[0], $cOperation->getColumn('date'))) {
			return NULL;
		}

		return $occurredAts[0];

	}

	/**
	 * La pièce posée sur une ligne comble celles de son groupe qui n'en ont pas. Le panneau d'une
	 * écriture la modifie ligne par ligne et n'affiche ni la contrepartie de banque ni la TVA, que le
	 * produit a écrites : sans cela, elles restaient sans pièce sous une écriture qui en montrait une.
	 * Elle ne remplace jamais une pièce, comme celle d'un justificatif rattaché (R-19b), et ne touche
	 * aucune ligne que `acceptWrite()` refuse.
	 */
	private static function fillGroupDocument(Operation $eOperation): void {

		$cOperation = Operation::model()
			->select(['id', 'hash', 'number', 'vatDeclaration', 'isOpening', 'financialYear' => ['status']])
			->whereHash($eOperation['hash'])
			->whereDocument(NULL)
			->getCollection()
			->find(fn(Operation $eOperationGroup) => $eOperationGroup->acceptWrite());

		self::updateMissingDocument($cOperation, $eOperation['document']);

	}

	/**
	 * Une écriture appartient à l'exercice de sa date, dans tous les régimes : les bilans, les soldes et le
	 * dossier de gestion lisent un exercice par sa colonne. Chaque saisie refuse avant d'arriver ici, avec
	 * son message, donc atteindre ce refus est un défaut du code. Les dates d'un exercice se figent à sa
	 * première écriture, ce qui permet de les lire dans la liste mémoïsée.
	 */
	private static function checkFinancialYearDate(Operation $eOperation): void {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		if($cFinancialYear->offsetExists($eOperation['financialYear']['id']) === FALSE) {
			throw new \NotExpectedAction('Operation on unknown financial year #'.$eOperation['financialYear']['id']);
		}

		$eFinancialYear = $cFinancialYear[$eOperation['financialYear']['id']];

		if(\financialYear\FinancialYearLib::isDateInFinancialYear($eOperation['date'], $eFinancialYear) === FALSE) {
			throw new \NotExpectedAction('Operation dated '.$eOperation['date'].' outside financial year #'.$eFinancialYear['id']);
		}

	}

	public static function countByFinancialYear(\financialYear\FinancialYear $eFinancialYear): int {

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->count();

	}

	/**
	 * Une recherche « vide » au sens du livre journal : l'exercice et les identifiants ne sont pas
	 * des critères posés par l'utilisateur, ils sont le cadre de toute lecture du journal.
	 */
	public static function isEmptySearch(\Search $search): bool {
		return (
			$search->empty(['ids', 'financialYear']) and
			$search->get('hasDocument') === NULL and
			$search->get('needsAsset') === NULL and
			$search->get('vatRate') === NULL and
			$search->get('cashflowFilter') === NULL
		);
	}

	public static function countOpeningCalculated(\financialYear\FinancialYear $eFinancialYear): int {

		return self::whereOpeningCalculated($eFinancialYear)->count();

	}

	public static function isOpeningDeletable(\financialYear\FinancialYear $eFinancialYear): bool {

		return (
			$eFinancialYear->isClosed() === FALSE and
			self::whereOpeningCalculated($eFinancialYear)
				->where('number IS NOT NULL')
				->exists() === FALSE
		);

	}

	/**
	 * Les à-nouveaux de l'exercice sont-ils acquis ? Une seule de leurs lignes, sur quelque compte que ce soit, que
	 * l'écran ne laisse plus supprimer (validée, prise par une déclaration de TVA, importée d'un FEC ou écrite dans un
	 * exercice clos) suffit : ils sont tenus pour ceux que le report ne remplacera plus. Ceux qu'il a posés et que rien
	 * n'a figés ne le sont pas, `deleteOpening()` les retire.
	 *
	 * $lock pour l'OD qui en dépend, comme isValidated().
	 */
	public static function isOpeningKept(\financialYear\FinancialYear $eFinancialYear, bool $lock = FALSE): bool {

		$mOperation = self::applyOpening(Operation::model(), $eFinancialYear)
			->select(['id', 'hash', 'number', 'vatDeclaration', 'isOpening', 'financialYear' => ['status']])
			->whereFinancialYear($eFinancialYear);

		if($lock) {
			$mOperation->option('for-update');
		}

		return $mOperation
			->getCollection()
			->contains(fn(Operation $eOperation) => in_array($eOperation->getWriteRefusal(), [NULL, 'retained'], TRUE) === FALSE);

	}

	private static function whereOpeningCalculated(\financialYear\FinancialYear $eFinancialYear): OperationModel {

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.JournalSetting::HASH_LETTER_RETAINED);

	}

	public static function countByFinancialYears(\Collection $cFinancialYear): array {

		return Operation::model()
			->select(['financialYear', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereFinancialYear('IN', $cFinancialYear->getIds())
			->group('financialYear')
			->getCollection(NULL, NULL, 'financialYear')
			->getArrayCopy();

	}
	/**
	 * Les à-nouveaux d'un exercice : ceux que le report pose (`isOpening`, et la ligne de résultat
	 * reporté), et ceux qu'un utilisateur saisit au premier jour dans un journal de bilan, qui sont
	 * des écritures comme les autres et ne portent pas `isOpening`.
	 */
	public static function applyOpening(OperationModel $mOperation, \financialYear\FinancialYear $eFinancialYear): OperationModel {

		$cJournalCode = JournalCodeLib::getForBilan();

		$conditions = [
			fn() => $this->whereHash('LIKE', '%'.JournalSetting::HASH_LETTER_RETAINED),
			fn() => $this->whereIsOpening(TRUE),
		];

		// La branche ne se pose que s'il existe un journal de bilan : or() écrit ses parenthèses
		// même pour une condition qui n'écrit rien, et `()` n'est pas du SQL.
		if($cJournalCode->notEmpty()) {
			$conditions[] = fn() => $this->whereJournalCode('IN', $cJournalCode);
		}

		return $mOperation
			->or(...$conditions)
			->whereDate($eFinancialYear['startDate']);

	}

	public static function applyAssetCondition(): OperationModel {

		return Operation::model()
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%'),
			)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%');

	}

	/**
	 * Les lignes de l'exercice dont le taux de TVA est à revoir, sur ses seules périodes assujetties.
	 *
	 * Une vente se lit contre la grille du pays : un taux qui n'y est pas ouvre sa propre ligne dans la
	 * déclaration. Un achat ne se lit que contre le plus haut taux de la grille, car une déduction
	 * partielle s'écrit comme un taux faute de coefficient sur la ligne (16 % pour 80 % de 20 %) et
	 * descend sous le taux légal sans jamais le dépasser. Un taux aberrant sous ce plafond (0,46 %)
	 * n'est donc pas signalé : c'est un choix, la ligne ne permettant pas de le distinguer d'une
	 * déduction partielle. Le plafond d'un achat porte une tolérance d'arrondi
	 * (JournalSetting::VAT_RATE_PURCHASE_TOLERANCE), son taux étant recalculé depuis les montants de la
	 * facture.
	 *
	 * La grille n'a pas de date : ses taux sont ceux de toutes les périodes qu'un exercice ouvert peut
	 * couvrir, la recodification au CIBS du 01/01/2027 ne les changeant pas.
	 */
	public static function applyVatRateCondition(OperationModel $mOperation, \structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): OperationModel {

		$vatRateMax = \product\ProductSetting::getVatRateMax($eStructure);

		if($vatRateMax === NULL) {
			return $mOperation->where('FALSE');
		}

		$vatRates = array_filter(\product\ProductSetting::getVatRates($eStructure), fn(?float $vatRate) => $vatRate !== NULL);

		return $mOperation
			->whereIsOpening(FALSE)
			->where(self::getHasVatPeriodsSql($eStructure, $eFinancialYear))
			->where('(
				(m1.accountLabel LIKE '.Operation::model()->format(\account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%').' AND m1.vatRate NOT IN ('.implode(', ', array_map(fn($vatRate) => Operation::model()->format((float)$vatRate), $vatRates)).'))
				OR (
					(m1.accountLabel LIKE '.Operation::model()->format(\account\AccountSetting::ASSET_GENERAL_CLASS.'%').' OR m1.accountLabel LIKE '.Operation::model()->format(\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%').')
					AND m1.vatRate > '.Operation::model()->format($vatRateMax + JournalSetting::VAT_RATE_PURCHASE_TOLERANCE).'
				)
			)');

	}

	/**
	 * La condition SQL des dates assujetties de l'exercice, fausse quand il n'en a aucune.
	 */
	private static function getHasVatPeriodsSql(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$periods = \structure\ConfigurationLib::getHasVatPeriods($eStructure, $eFinancialYear['startDate'], $eFinancialYear['endDate']);

		if($periods === []) {
			return 'FALSE';
		}

		return '('.implode(' OR ', array_map(
			fn(array $period) => 'm1.date BETWEEN '.Operation::model()->format($period[0]).' AND '.Operation::model()->format($period[1]),
			$periods
		)).')';

	}

	/**
	 * Le carburant dont la TVA est déduite en entier, au plus haut taux du pays, par compte. La part non
	 * déductible ne s'écrit que comme un taux plus bas faute de coefficient sur la ligne : une ligne au
	 * plus haut taux déduit donc toute sa TVA. Un tracteur y a droit, une voiture non, et rien dans la
	 * comptabilité ne dit lequel des deux a fait le plein : le point informe, il ne juge pas.
	 *
	 * Le taux d'une ligne, recalculé depuis la facture, s'arrondit : une ligne est au plus haut taux
	 * quand elle s'en écarte d'au plus `JournalSetting::VAT_RATE_FUEL_FULL_BAND`.
	 *
	 * NULL hors de la métropole, où le point n'est pas calculé : la limite de déduction du carburant
	 * (CGI, art. 298) n'a pas d'objet dans les DOM, où les produits énergétiques sont exonérés en
	 * Guadeloupe, en Martinique et à La Réunion (CGI, art. 295) et où la TVA n'est pas applicable en
	 * Guyane ni à Mayotte (CGI, art. 294), et le régime des autres territoires comme celui d'un autre
	 * pays n'est pas lu. Un tableau vide dit au contraire que le point a été calculé sans rien trouver.
	 */
	public static function getFuelFullyDeducted(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): ?array {

		if($eStructure->getVatZone() !== \product\ProductSetting::VAT_ZONE_FR) {
			return NULL;
		}

		$vatRateMax = \product\ProductSetting::getVatRateMax($eStructure);
		$vatRateBand = $vatRateMax * JournalSetting::VAT_RATE_FUEL_FULL_BAND;

		$cOperation = Operation::model()
			->select([
				'accountLabel',
				'count' => new \Sql('COUNT(*)', 'int'),
				'debit' => new \Sql('SUM(IF(type = '.Operation::model()->format(Operation::DEBIT).', amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_FUEL_ACCOUNT_CLASS.'%')
			->whereVatRate('BETWEEN', new \Sql(Operation::model()->format($vatRateMax - $vatRateBand).' AND '.Operation::model()->format($vatRateMax + $vatRateBand)))
			->where(self::getHasVatPeriodsSql($eStructure, $eFinancialYear))
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$accounts = [];

		foreach($cOperation as $eOperation) {
			$accounts[] = [
				'accountLabel' => $eOperation['accountLabel'],
				'count' => $eOperation['count'],
				'debit' => round($eOperation['debit'], 2),
			];
		}

		return $accounts;

	}

	public static function countVatRateToCheck(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): int {

		return self::applyVatRateCondition(Operation::model(), $eStructure, $eFinancialYear)
			->whereFinancialYear($eFinancialYear)
			->count();

	}

	public static function countByOldDatesButNotNewDate(\financialYear\FinancialYear $eFinancialYear, string $newStartDate, string $newEndDate): int {

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereDate('NOT BETWEEN', new \Sql(\financialYear\FinancialYear::model()->format($newStartDate).' AND '.\financialYear\FinancialYear::model()->format($newEndDate)))
			->count();

	}

	public static function countMissingDocuments(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): int {

		return Operation::model()
			->where(self::getMissingDocumentSql($eStructure))
			->whereFinancialYear($eFinancialYear)
			->count();

	}

	/**
	 * Les groupes d'écritures que compte `countMissingDocuments()`, les plus anciens en tête, `$limit` au
	 * plus (R-51). Une écriture sans hash est un groupe à elle seule, d'où la clé `IFNULL(m1.hash, m1.id)`.
	 * Chaque groupe est représenté par sa plus petite écriture sans pièce, qui porte `nMissing`, le nombre
	 * de ses écritures sans pièce, `groupAmount`, le montant qu'on retrouve en ouvrant l'écriture, et
	 * `groupDate`, la date qui classe le groupe. Ce montant est le débit de toutes les lignes du groupe,
	 * pièce ou non, une contrepartie de banque ou de tiers déjà justifiée faisant partie de la même
	 * écriture ; une écriture seule rend son propre montant, sans quoi un crédit seul vaudrait 0,00 €.
	 * Le plus grand du débit et du crédit, pour la même raison : au livre des recettes, une recette est
	 * un groupe sans contrepartie, tout au crédit.
	 *
	 * La sélection se borne à ce que lisent la carte du point de clôture, `assertUpdateFromRead()` et
	 * `\proof\OperationLib::fillOperations()` : celle de `getSelection()` charge par écriture un journal,
	 * un tiers et un moyen de paiement que la carte n'affiche pas.
	 */
	public static function getMissingDocumentGroups(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $limit): \Collection {

		$key = new \Sql('IFNULL(m1.hash, m1.id)');

		$cOperationGroup = Operation::model()
			->select([
				'firstId' => new \Sql('MIN(m1.id)', 'int'),
				'nMissing' => new \Sql('COUNT(*)', 'int'),
				'groupDate' => new \Sql('MIN(m1.date)', 'date'),
			])
			->where(self::getMissingDocumentSql($eStructure))
			->whereFinancialYear($eFinancialYear)
			->group($key)
			->sort(new \Sql('MIN(m1.date), MIN(m1.id)'))
			->getCollection(0, $limit);

		if($cOperationGroup->empty()) {
			return new \Collection();
		}

		$selection = Operation::getSelection();

		$cOperationFirst = Operation::model()
			->select([
				'id', 'hash', 'date', 'description', 'document', 'number', 'vatDeclaration', 'isOpening', 'amount',
				'financialYear' => $selection['financialYear'],
				'cOperationHash' => $selection['cOperationHash'],
			])
			->whereId('IN', $cOperationGroup->getColumn('firstId'))
			->getCollection(index: 'id');

		// L'ordre est celui des groupes, par leur première date, que la ligne qui les représente ne porte pas forcément
		$cOperationSorted = new \Collection();

		foreach($cOperationGroup as $eOperationGroup) {

			$eOperation = $cOperationFirst[$eOperationGroup['firstId']];
			$eOperation['nMissing'] = $eOperationGroup['nMissing'];
			$eOperation['groupAmount'] = ($eOperation['hash'] === NULL) ?
				$eOperation['amount'] :
				max(
					$eOperation['cOperationHash']->sum(fn($e) => ($e['type'] === Operation::DEBIT) ? $e['amount'] : 0),
					$eOperation['cOperationHash']->sum(fn($e) => ($e['type'] === Operation::CREDIT) ? $e['amount'] : 0)
				);
			$eOperation['groupDate'] = $eOperationGroup['groupDate'];

			$cOperationSorted[$eOperation['id']] = $eOperation;

		}

		return $cOperationSorted;

	}

	/**
	 * Les écritures qui n'ont ni pièce comptable ni justificatif, derrière `Structure::acceptProof()` pour
	 * le justificatif, que lisent le point de clôture, la validation, le contrôle du FEC et le filtre
	 * `hasDocument`. Un groupe « Sans justificatif requis » n'y manque de rien (R-123), un groupe marqué
	 * « justificatif manquant » si. Filtre aussi sur number pour ne pas prendre en compte les écritures déjà verrouillées
	 * (comme celles importées via un FEC). Le filtre `hasDocument=1` n'en est donc pas la négation : il
	 * retient les écritures qui portent une pièce ou un justificatif (R-133), et une écriture verrouillée
	 * sans l'un ni l'autre n'est retenue par aucun des deux filtres.
	 */
	public static function getMissingDocumentSql(\structure\Structure $eStructure): \Sql {

		$sql = 'm1.document IS NULL AND m1.number IS NULL';

		// Sans le module des justificatifs, le numéro se juge aussi par saisie : une ligne numérotée suffit au groupe (décidé le 2026-11-13)
		$justified = $eStructure->acceptProof() ? \proof\OperationLib::getJustifiedSql() : \proof\OperationLib::getNumberedSql();

		$sql .= ' AND (m1.hash IS NULL OR NOT '.$justified.')';

		return new \Sql('('.$sql.')', 'bool');

	}

	public static function applySearch(\Search $search = new \Search()): OperationModel {

		$model = Operation::model();

		if($search->get('needsAsset') !== NULL) {
			$cOperation = self::getWithoutAsset($search->get('financialYear'));
			$model = self::applyAssetCondition()
				->whereId('IN', $cOperation->getIds(), if: $search->get('needsAsset') === 1)
				->whereId('NOT IN', $cOperation->getIds(), if: $search->get('needsAsset') === 0)
			;
		}

		if($search->get('vatRate') === TRUE and $search->get('financialYear')->notEmpty()) {
			self::applyVatRateCondition($model, \structure\Structure::getConnected(), $search->get('financialYear'));
		}

		// Une écriture appartient à l'exercice qui la porte, même datée hors de ses bornes
		if($search->get('financialYear')->notEmpty()) {
			$model->whereFinancialYear($search->get('financialYear'));
		}

		if($search->get('cashflowFilter') === TRUE) {
			$model
				->join(OperationCashflow::model(), 'm1.id = m2.operation', 'LEFT')
				->where('m2.cashflow IS NOT NULL');
		} else if($search->get('cashflowFilter') === FALSE) {
			$model
				->join(OperationCashflow::model(), 'm1.id = m2.operation', 'LEFT')
				->where('m2.cashflow IS NULL');
		}

		if($search->has('cashflow') and $search->get('cashflow')->notEmpty()) {
			$model
				->join(OperationCashflow::model(), 'm1.id = m2.operation')
				->where('m2.cashflow', $search->get('cashflow'));

		}

		if($search->get('journalCode')) {
			if($search->get('journalCode') === '-1') {
				$model->whereJournalCode(NULL);
			} else {
				$model->whereJournalCode('=', $search->get('journalCode'));
			}
		}

		if($search->get('withoutProof') === TRUE) {

			$hashesUncovered = $search->get('financialYear')->empty() ? [] : \proof\CoverageLib::getUncoveredHashes(fn(OperationModel $mOperation) => $mOperation->whereFinancialYear($search->get('financialYear')));

			\proof\OperationLib::applyControlledWithoutProof($model, $hashesUncovered);

		}

		if($search->get('hasDocument') !== NULL) {

			if($search->get('hasDocument') !== 1) {
				$model->where(self::getMissingDocumentSql(\structure\Structure::getConnected()));
			} else if(\structure\Structure::getConnected()->acceptProof()) {
				$model->where('(m1.document IS NOT NULL OR (m1.hash IS NOT NULL AND '.\proof\OperationLib::getJustifiedSql().'))');
			} else {
				$model->where('(m1.document IS NOT NULL OR (m1.hash IS NOT NULL AND '.\proof\OperationLib::getNumberedSql().'))');
			}

		}

		// Une période de TVA se lit par le rattachement des écritures et non par leur date : une écriture déclarée ne
		// compte que dans la déclaration qui l'a prise, et une écriture datée dans une période déjà déclarée revient
		// dans la suivante (vat\VatLib::getSearchForPeriod())
		if($search->isFiltered('vatDeclaration')) {

			$model->whereVatDeclaration($search->get('vatDeclaration'));

		} else if($search->isFiltered('vatPendingFrom')) {

			// Une déclaration rouverte garde les écritures que son dépôt a prises : validées, elles ne reviennent dans
			// aucune autre, et son prochain dépôt doit les compter de nouveau
			if($search->isFiltered('vatDeclarationDraft')) {

				$model->where(
					'm1.vatDeclaration = '.Operation::model()->format($search->get('vatDeclarationDraft')).' OR ('.
						'm1.vatDeclaration IS NULL'.
						' AND m1.date >= '.Operation::model()->format($search->get('vatPendingFrom')).
						' AND m1.date <= '.Operation::model()->format($search->get('maxDate')).
					')'
				);

			} else {

				$model
					->whereVatDeclaration(NULL)
					->whereDate('>=', $search->get('vatPendingFrom'))
					->whereDate('<=', $search->get('maxDate'));

			}

		}

		if($search->isFiltered('vatDeclaration') or $search->isFiltered('vatPendingFrom')) {

			// Les écritures rattrapées d'une période, datées avant son début, bornées au besoin par le délai de la déduction
			$model
				->whereDate('<', $search->get('vatCaughtUpBefore'), if: $search->get('vatCaughtUpBefore'))
				->whereDate('>=', $search->get('vatCaughtUpFrom'), if: $search->get('vatCaughtUpFrom'));

			// Une vente déclarée par une rectificative de sa période est prise par la déclaration qui la trouve, sans y
			// être comptée : seuls le rattachement et le bloc des écritures rattrapées la lisent
			if($search->get('vatRectified') === 'only') {
				$model->whereVatRectifiedAt('!=', NULL);
			} else if($search->get('vatRectified') !== 'all') {
				$model->whereVatRectifiedAt(NULL);
			}

			if($search->get('vatRectificationRanges')) {
				$model->where(self::getVatRectificationSql($search->get('vatRectificationRanges'), $search->get('vatRectificationNeeded') === TRUE));
			}

		} else {

			$model
				->whereDate('>=', $search->get('minDate'), if: $search->get('minDate'))
				->whereDate('<=', $search->get('maxDate'), if: $search->get('maxDate'));

		}

		if($search->get('hash')) {
			$model->whereHash('IN', self::splitHashes($search->get('hash')));
		}

		return $model
			->whereId('=', $search->get('id'), if: $search->get('id'))
			->whereAmount('>=', $search->get('amountMin'), if: $search->has('amountMin'))
			->whereAmount('<=', $search->get('amountMax'), if: $search->has('amountMax'))
			->whereDate('LIKE', '%'.$search->get('date').'%', if: $search->get('date'))
			->wherePaymentDate('LIKE', '%'.$search->get('paymentDate').'%', if: $search->get('paymentDate'))
			->wherePaymentMethod($search->get('paymentMethod'), if: $search->has('paymentMethod') and $search->get('paymentMethod')->notEmpty())
			->whereAccountLabel('LIKE', $search->get('accountLabel').'%', if: $search->get('accountLabel'))
			->where(fn() => 'accountLabel LIKE "'.join('%" OR accountLabel LIKE "', $search->get('accountLabels')).'"', if: $search->get('accountLabels'))
			->whereDescription('LIKE', '%'.$search->get('description').'%', if: $search->get('description'))
			->whereDocument('LIKE', '%'.$search->get('document').'%', if: $search->get('document'))
			->whereType($search->get('type'), if: $search->get('type'))
			->whereThirdParty('=', $search->get('thirdParty'), if: $search->has('thirdParty') and $search->get('thirdParty')->notEmpty());

	}

	public static function getByThirdPartyAndOrderedByUsage(\thirdParty\ThirdParty $eThirdParty): \Collection {

		return \journal\Operation::model()
			->select(['accountNumber', 'count' => new \Sql('COUNT(*)')])
			->whereThirdParty($eThirdParty)
			->group('accountNumber')
			->sort(['count' => SORT_DESC])
			->getCollection(NULL, NULL, 'accountNumber');

	}
	public static function getOrderedByUsage(): \Collection {

		return \journal\Operation::model()
			->select(['accountNumber', 'count' => new \Sql('COUNT(*)')])
			->group('accountNumber')
			->sort(['count' => SORT_DESC])
			->getCollection(NULL, NULL, 'accountNumber');

	}

	/**
	 * Les lignes `$cOperation` passent sur le compte `$accountNumber`, celles d'une banque dont le numéro change.
	 * Une ligne validée ne bouge pas (PCG, art. 1031-3).
	 */
	public static function updateAccountNumber(\Collection $cOperation, string $accountNumber): void {

		if($cOperation->empty()) {
			return;
		}

		// Écriture de masse : seul le compte de la ligne change, et toutes les lignes prennent le même
		Operation::model()
			->whereId('IN', $cOperation->getIds())
			->whereValidatedAt(NULL)
			->update([
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			]);

	}

	/**
	 * Les comptes sur lesquels l'exercice porte au moins une écriture
	 */
	public static function getAccountLabelsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		return array_values(
			Operation::model()
				->select('accountLabel')
				->whereFinancialYear($eFinancialYear)
				->group('accountLabel')
				->sort(['accountLabel' => SORT_ASC])
				->getColumn('accountLabel')
		);

	}

	public static function getThirdPartiesByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Operation::model()
			->select(['thirdParty' => ['id', 'name']])
			->whereFinancialYear($eFinancialYear)
			->whereThirdParty('!=', NULL)
			->group('thirdParty')
			->getColumn('thirdParty')
			->sort(['name' => SORT_ASC]);

	}

	public static function getByHashes(array $hashes): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->whereHash('IN', $hashes)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');
	}

	/**
	 * L'acquéreur que porte un groupe d'écritures de vente.
	 *
	 * Le groupe entier, et non la seule ligne de produit : sur une vente arrivée par la banque, le
	 * tiers est posé au rapprochement, donc sur la ligne 512 ; sur une saisie manuelle il est sur la
	 * ligne client. La ligne 757 ne le porte que par exception.
	 */
	public static function getThirdPartyByHashes(array $hashes): \thirdParty\ThirdParty {

		$hashes = array_filter($hashes);

		if($hashes === []) {
			return new \thirdParty\ThirdParty();
		}

		return Operation::model()
			->select(['thirdParty' => ['id', 'name']])
			->whereHash('IN', $hashes)
			->where('thirdParty IS NOT NULL')
			->sort(['id' => SORT_ASC])
			->get()['thirdParty'] ?? new \thirdParty\ThirdParty();

	}

	public static function getByIdWithElements(int $id): Operation {

		return Operation::model()
			->select(
				Operation::getSelection() + [
					'payment' => \payment\Payment::model()
						->select(\payment\Payment::getSelection() + ['sale' => \selling\SaleElement::getSelection()])
						->delegateElement('accountingHash', propertyParent: 'hash'),
					'wallet' => \payment\Wallet::model()
						->select(\payment\Wallet::getSelection())
						->delegateElement('accountingHash', propertyParent: 'hash'),
					'cash' => \cash\Cash::model()
						->select(\cash\Cash::getSelection())
						->delegateElement('accountingHash', propertyParent: 'hash'),
				]
			)
			->whereId($id)
			->get();

	}

	public static function getByHash(string $hash): \Collection {

		return Operation::model()
			->select(Operation::getSelection() + [
				'cOperationCashflow' => OperationCashflowLib::delegateByOperation(),
				'cash' => \cash\Cash::model()
					->select(\cash\Cash::getSelection())
					->delegateElement('accountingHash', propertyParent: 'hash'),
				'payment' => \payment\Payment::model()
					->select(\payment\Payment::getSelection() + ['sale' => \selling\SaleElement::getSelection()])
					->delegateElement('accountingHash', propertyParent: 'hash'),
				'wallet' => \payment\Wallet::model()
					->select(\payment\Wallet::getSelection())
					->delegateElement('accountingHash', propertyParent: 'hash'),
			])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');
	}

	public static function getAllForBook(\Search $search): \Collection {

		$lettering = BookLib::getLettering($search->get('financialYear'), $search->get('lettering'));

		return self::applySearch($search)
			->select(
				[
					'id', 'date', 'document', 'description', 'type', 'amount', 'accountNumber',
					'account?' => fn($e) => fn() => new \account\Account(['class' => $e['accountNumber']]),
					'financialYear', 'lettering', 'letteredAt',
				]
				+ ['thirdParty' => ['name']]
				+ ['class' => new \Sql('SUBSTRING(IF(accountLabel IS NULL, accountNumber, accountLabel), 1, 3)')]
				+ ['accountLabel' => new \Sql('IF(accountLabel IS NULL, RPAD(accountNumber, 8, "0"), accountLabel)')]
			)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES), if: $lettering !== NULL)
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les écritures de getAllForBook() rangées sous leur compte : le solde qui court d'une ligne à
	 * la suivante, les totaux du compte, puis ceux du livre entier.
	 *
	 * Le grand livre de l'écran et celui de l'API lisent ce même regroupement : calculé par chacun,
	 * les deux se sépareraient à la première correction.
	 *
	 * La collection est déjà triée par compte puis par date : la rupture se lit sur la ligne
	 * précédente, sans second parcours.
	 */
	public static function groupForBook(\Collection $cOperation, bool $withLettering = FALSE): array {

		$eStructure = \structure\Structure::getConnected();

		$accounts = [];
		$index = NULL;
		$debit = 0.0;
		$credit = 0.0;

		foreach($cOperation as $eOperation) {

			if(
				$index === NULL or
				$eOperation['class'] !== $accounts[$index]['class'] or
				$eOperation['accountLabel'] !== $accounts[$index]['account']
			) {

				$eAccount = $eOperation['account?']()->fetch($eStructure, $eOperation['financialYear']);

				$accounts[] = [
					'class' => $eOperation['class'],
					'account' => $eOperation['accountLabel'],
					'label' => $eAccount->notEmpty() ? $eAccount['description'] : NULL,
					'debit' => 0.0,
					'credit' => 0.0,
					'balance' => 0.0,
					'operations' => []
				];

				$index = array_key_last($accounts);

			}

			$isDebit = ($eOperation['type'] === Operation::DEBIT);

			// Operation.amount est un decimal(10, 2) : tout cumul est un multiple du centime, et
			// l'arrondi le rétablit exactement au lieu de laisser l'epsilon du flottant, que
			// TextUi::money() rendrait en quatre décimales.
			$accounts[$index]['debit'] = round($accounts[$index]['debit'] + ($isDebit ? $eOperation['amount'] : 0), 2);
			$accounts[$index]['credit'] = round($accounts[$index]['credit'] + ($isDebit ? 0 : $eOperation['amount']), 2);
			$accounts[$index]['balance'] = round($accounts[$index]['debit'] - $accounts[$index]['credit'], 2);

			$accounts[$index]['operations'][] = [
				'id' => $eOperation['id'],
				'date' => $eOperation['date'],
				'document' => $eOperation['document'],
				'description' => $eOperation['description'],
				'thirdParty' => $eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['id'] : NULL,
				'thirdPartyName' => $eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : NULL,
				'debit' => $isDebit ? $eOperation['amount'] : NULL,
				'credit' => $isDebit ? NULL : $eOperation['amount'],
				'balance' => $accounts[$index]['balance']
			];

			if($withLettering) {
				$accounts[$index]['operations'][array_key_last($accounts[$index]['operations'])] += [
					'accountLabel' => $eOperation['accountLabel'],
					'lettering' => $eOperation['bookLettering'],
				];
			}

			$debit = round($debit + ($isDebit ? $eOperation['amount'] : 0), 2);
			$credit = round($credit + ($isDebit ? 0 : $eOperation['amount']), 2);

		}

		return [
			'accounts' => $accounts,
			'debit' => $debit,
			'credit' => $credit,
			'balance' => round($debit - $credit, 2)
		];

	}

	public static function getAllForJournal(?int $page, \Search $search = new \Search()): array {

		$selection = array_merge(Operation::getSelection(),
			['account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')],
			['thirdParty' => ['id', 'name']],
		);

		self::applySearch($search)
			->select($selection)
			->option('count')
			->sort($search->buildSort());

		if($page === NULL) {
			$cOperation = Operation::model()->getCollection();
		} else {
			$cOperation = Operation::model()->getCollection($page * self::MAX_BY_PAGE, self::MAX_BY_PAGE);
		}

		$nOperation = Operation::model()->found();
		$nPage = ceil($nOperation / self::MAX_BY_PAGE);

		return [$cOperation, $nOperation, $nPage];

	}

	/**
	 * Les numéros de compte de tiers (401 et 411 suivis d'un suffixe) que l'exercice mouvemente hors du
	 * plan comptable, un par numéro : le collectif qu'il subdivise, le nombre de tiers distincts posés sur
	 * ses lignes et le plus petit d'entre eux, qui est le seul quand il n'y en a qu'un.
	 *
	 * @param string[] $accountLabelsPlan les libellés au journal des comptes du plan, qui ne sont pas des numéros de tiers
	 */
	public static function getThirdPartyAccountsByFinancialYear(\financialYear\FinancialYear $eFinancialYear, array $accountLabelsPlan): \Collection {

		$prefixes = \thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES;

		return Operation::model()
			->select([
				'accountLabel',
				'accountNumber' => new \Sql('MIN(accountNumber)'),
				'thirdParties' => new \Sql('COUNT(DISTINCT thirdParty)', 'int'),
				'thirdPartyId' => new \Sql('MIN(thirdParty)', 'int'),
			])
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereAccountLabel('LIKE', $prefixes['supplierAccountNumber'].'%'),
				fn() => $this->whereAccountLabel('LIKE', $prefixes['customerAccountNumber'].'%'),
			)
			->whereAccountLabel('NOT IN', $accountLabelsPlan, if: $accountLabelsPlan !== [])
			->group('accountLabel')
			->getCollection(index: 'accountLabel');

	}

	/**
	 * Les lignes que withoutTreasuryLines() retirera de l'affichage, comptées en SQL parce que le
	 * retrait ne travaille que sur la page chargée. Les deux se lisent ensemble : changer la règle de
	 * l'une demande de changer l'autre.
	 */
	public static function countTreasuryLines(\Search $search): int {

		$cJournalCode = JournalCodeLib::deferred()->find(
			fn($e) => in_array($e['code'], [JournalSetting::JOURNAL_CODE_BUY, JournalSetting::JOURNAL_CODE_SELL], TRUE)
		);

		if($cJournalCode->empty()) {
			return 0;
		}

		return self::applySearch(clone $search)
			->whereJournalCode('IN', $cJournalCode->getIds())
			->whereAccountNumber('LIKE', \account\AccountSetting::FINANCIAL_GENERAL_CLASS.'%')
			->count();

	}

	/**
	 * Au livre des recettes, les lignes qu'une recette ou une dépense porte avec elle, sa TVA : rattachées à
	 * leur ligne par `operation`, elles ne sont pas une écriture saisie de plus. La trésorerie est comptée à
	 * part, par `countTreasuryLines()`.
	 */
	public static function countLinkedLines(\Search $search): int {

		return self::applySearch(clone $search)
			->whereOperation('!=', NULL)
			->whereAccountNumber('NOT LIKE', \account\AccountSetting::FINANCIAL_GENERAL_CLASS.'%')
			->count();

	}

	public static function countUnbalanced(\financialYear\FinancialYear $eFinancialYear): int {
		return count(self::getUnbalancedHashes($eFinancialYear));
	}

	/**
	 * Un groupe tenu tout entier dans un journal de bilan n'est pas compté, mais il se juge sur toutes
	 * ses lignes dès que l'une d'elles est ailleurs : écarter ses lignes de bilan une à une ferait d'un
	 * virement entre deux banques, saisi au 5123 en OD de bilan et au 5121 en OD, un groupe déséquilibré.
	 */
	private static function getUnbalancedHashes(\financialYear\FinancialYear $eFinancialYear): array {

		$cJournalCodeBilan = JournalCodeLib::getForBilan();

		$properties = ['hash', 'balance' => new \Sql('SUM(IF(type = "'.Operation::CREDIT.'", amount, -amount))', 'float')];

		if($cJournalCodeBilan->notEmpty()) {
			$properties['linesOutsideBilan'] = new \Sql('SUM(m1.journalCode IS NULL OR m1.journalCode NOT IN ('.join(', ', $cJournalCodeBilan->getIds()).'))', 'int');
		}

		return self::applySearch(new \Search(['financialYear' => $eFinancialYear]))
			->select($properties)
			->where(new \Sql('SUBSTRING(hash, LENGTH(hash), 1) != "'.\journal\JournalSetting::HASH_LETTER_RETAINED.'"'))
			->group('hash')
			->having('balance != 0.0'.($cJournalCodeBilan->notEmpty() ? ' AND linesOutsideBilan > 0' : ''))
			->getCollection()
			->getColumn('hash');

	}

	public static function countWithoutAsset(\financialYear\FinancialYear $eFinancialYear): int {

		return self::getWithoutAsset($eFinancialYear)->count();
	}

	public static function containsWithoutAsset(\Collection $cOperation): bool {

		if($cOperation->empty()) {
			return FALSE;
		}

		$operationIds = self::getWithoutAsset($cOperation->first()['financialYear'])->getIds();

		// Le toast qui en découle annonce le geste de la ligne : au livre des recettes, une subvention ou une
		// dépréciation n'en a pas, puisque le régime ne leur donne aucune fiche.
		return $cOperation->contains(fn($eOperation) => (in_array($eOperation['id'], $operationIds) and $eOperation->acceptCreateAsset()));

	}

	public static function getWithoutAsset(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return self::applyWithoutAssetCondition(self::applyOwnEntriesCondition(Operation::model(), $eFinancialYear))
			->select(Operation::getSelection())
			->getCollection()
			->find(fn($e) => $e->amountLeftToAttachToAsset() > 0);

	}

	/**
	 * Les écritures sans fiche d'un mois, celles que la synthèse des achats propose d'immobiliser après
	 * l'import. Les mêmes que celles du contrôle de clôture, bornées au mois : le bloc et le filet de la
	 * clôture regardent les mêmes écritures, l'un tout de suite, l'autre à la fin de l'exercice.
	 *
	 * La sélection se borne à ce que le bloc lit (`PurchaseLib::getAssetsByMonth()`, `PurchaseUi::getAssets()`) et
	 * à ce que ses gestes interrogent (`acceptCreateAsset()`, `acceptAttachAsset()`) : celle de `Operation::getSelection()`
	 * recharge à chaque visite de la synthèse l'exercice, les fiches et les auteurs de chaque écriture de la pièce.
	 */
	public static function getWithoutAssetByMonth(\financialYear\FinancialYear $eFinancialYear, string $from, string $to): \Collection {

		return self::applyWithoutAssetCondition(self::applyOwnEntriesCondition(Operation::model(), $eFinancialYear))
			->select([
				'id', 'hash', 'date', 'description', 'amount', 'type', 'accountNumber', 'accountLabel',
				'financialYear' => ['accountingMode'],
				'thirdParty' => ['name'],
				'cOperationAsset' => OperationAsset::model()
					->select(['operation', 'asset', 'amount'])
					->delegateCollection('operation'),
				// new OperationModel() et non Operation::model() : le singleton est celui de la requête appelante
				'cOperationHash' => new OperationModel()
					->select(['id', 'accountLabel'])
					->delegateCollection('hash', propertyParent: 'hash'),
			])
			->whereDate('>=', $from)
			->whereDate('<=', $to)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->find(fn($e) => $e->amountLeftToAttachToAsset() > 0);

	}

	/**
	 * Les comptes qui portent une fiche, immobilisation ou subvention, hors amortissements et immobilisations
	 * en cours, sur une écriture que la clôture n'a pas encore numérotée.
	 */
	private static function applyWithoutAssetCondition(OperationModel $mOperation): OperationModel {

		return $mOperation
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%'),
			)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%')
			->whereNumber(NULL);

	}

	/**
	 * Les écritures nées dans l'exercice, celles qu'un contrôle d'immobilisation peut renvoyer à la
	 * structure : ni un à-nouveau, qui reporte un exercice déjà tenu, ni une reprise de FEC, qui
	 * recopie ce que le cabinet a déjà jugé. Partagé par getWithoutAsset() et getPotentialAssets()
	 * pour que les deux sens du même contrôle regardent les mêmes écritures.
	 *
	 * Les colonnes sont qualifiées en m1. parce qu'un appelant compose ces conditions avec une jointure,
	 * qui rend ambiguë toute colonne que portent les deux tables.
	 */
	private static function applyOwnEntriesCondition(OperationModel $mOperation, \financialYear\FinancialYear $eFinancialYear): OperationModel {

		return $mOperation
			// L'exercice ouvre l'index (financialYear, accountLabel), et une écriture lui appartient même datée hors de ses bornes
			->where('m1.financialYear', $eFinancialYear['id'])
			->where('m1.hash', 'NOT LIKE', '%'.JournalSetting::HASH_LETTER_RETAINED)
			->where('m1.hash', 'NOT LIKE', '%'.JournalSetting::HASH_LETTER_FEC_IMPORT);

	}

	/**
	 * L'inverse de getWithoutAsset() : les achats passés en charge qui ressemblent à une
	 * immobilisation. On ne cherche que dans les comptes où l'erreur se loge vraiment (petit
	 * équipement, fournitures administratives, entretiens et réparations) et au-dessus du seuil
	 * d'immobilisation.
	 *
	 * Le logiciel ne tranche pas, et ne le peut pas : une réparation qui remet en état est une
	 * charge, une amélioration qui prolonge la durée de vie s'immobilise, le remplacement d'un
	 * composant significatif aussi, même à l'identique (PCG art. 213-20), et seule la facture le
	 * dit. Il montre donc la liste, du plus gros au plus petit, et laisse juger.
	 *
	 * Le seuil se compare au montant de la ligne, qui peut regrouper plusieurs biens d'une facture
	 * et porte la TVA chez une structure qui ne la récupère pas, alors que la tolérance vise une
	 * valeur unitaire hors taxes. Les deux écarts font montrer plus d'achats, jamais moins : pour une
	 * liste à juger, c'est le bon sens d'erreur, et reconstituer un hors-taxes demanderait un taux
	 * que la saisie ne porte pas.
	 *
	 * Une écriture déjà liée à une fiche, même pour une part, a été jugée : elle sort de la liste.
	 */
	public static function getPotentialAssets(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$classes = \account\AccountSetting::HIDDEN_ASSET_CHARGE_CLASSES;

		// Une jointure rend ambiguë toute colonne que portent les deux tables : celles de l'écriture se
		// lisent en m1.
		return self::applyOwnEntriesCondition(Operation::model(), $eFinancialYear)
			->select(Operation::getSelection())
			->join(OperationAsset::model(), 'm1.id = m2.operation', 'LEFT')
			->where('m2.operation IS NULL')
			->or(...array_map(
				fn($class) => fn() => $this->where('m1.accountLabel', 'LIKE', $class.'%'),
				$classes
			))
			->where('m1.type', Operation::DEBIT)
			// 500 € pile inclus : un composant de 500 € s'identifie (BOI-BIC-CHG-20-10-10 § 90), et le point ne bloque rien.
			->where('m1.amount', '>=', \account\AccountSetting::ASSET_THRESHOLD)
			->sort(['m1.amount' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Les écritures de dépréciation d'immobilisation qu'aucune fiche ne porte : un 29x saisi à la
	 * main. Le pendant de getAmortizationWithoutAsset() pour le compte 29, celui-ci n'étant pas
	 * couvert par la recherche sur les 28x et 139x.
	 *
	 * L'anti-join tient en une requête et évite de collecter les ids déjà rattachés : la condition sur
	 * la table de droite est dans le ON, sans quoi elle éliminerait les lignes sans correspondance et
	 * annulerait l'anti-join.
	 */
	public static function getDepreciationWithoutAsset(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->join(OperationAsset::model(), 'm1.id = m2.operation', 'LEFT')
			->where('m2.operation IS NULL')
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->whereDate('>', $eFinancialYear['startDate'])
			->sort(['date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les dotations aux amortissements et reprises de subvention saisies à la main, c'est-à-dire les
	 * écritures 28x / 139x qu'aucune fiche d'immobilisation ne porte.
	 *
	 * L'enjeu n'est pas la saisie elle-même mais ce qui suit : la clôture appelle amortizeAll(), qui
	 * calcule les dotations depuis les fiches sans regarder le journal. Ces écritures s'ajoutent donc
	 * aux écritures saisies, et le compte d'amortissement compte deux fois la même annuité — sans
	 * message, la balance restant équilibrée des deux côtés.
	 *
	 * Deux filtres suffisent. Le lien vers la fiche distingue ce qu'a écrit la clôture de ce qu'a
	 * saisi l'utilisateur. La date écarte les à-nouveaux, qu'ils soient générés ou saisis à la main —
	 * ces derniers portent isOpening = 0 et sont légitimes pour une structure qui arrive avec un
	 * historique d'amortissements. Un filtre sur isOpening n'ajouterait rien : sur les 412 bases de
	 * la copie de production, les 2 310 écritures marquées à-nouveau sont toutes datées du premier
	 * jour de leur exercice, aucune exception.
	 */
	public static function getAmortizationWithoutAsset(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->join(OperationAsset::model(), 'm1.id = m2.operation', 'LEFT')
			->where('m2.operation IS NULL')
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%'),
			)
			->whereFinancialYear($eFinancialYear)
			->whereDate('>', $eFinancialYear['startDate'])
			->sort(['date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

	}

	public static function getUnbalanced(\Search $search): array {

		$eFinancialYear = $search->get('financialYear');
		$defaultOrder = ['date' => SORT_ASC, 'm1.id' => SORT_ASC];

		$hashes = self::getUnbalancedHashes($eFinancialYear);

		$cOperation = Operation::model()
			->select(
			 Operation::getSelection()
			 + ['account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')]
			 + ['thirdParty' => ['id', 'name']]
			)
			->sort( $defaultOrder)
			->option('count')
			->whereHash('IN', $hashes)
			->getCollection();

		$nOperation = Operation::model()->found();

		return [$cOperation, $nOperation];

	}

	/**
	 * Le journal de banque doit ressortir toutes les contreparties au compte AccountSetting\BANK_ACCOUNT_CLASS
	 */
	public static function getAllForBankJournal(?int $page, \Search $search = new \Search()): array {

		$searchFiltered = new \Search($search->getFiltered(['journalCode']));
		$cJournalBilan = JournalCodeLib::getForBilan();

		$hashes = self::applySearch($searchFiltered)
			->select([
				'hash' => new \Sql('DISTINCT(hash)'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->whereJournalCode('NOT IN', $cJournalBilan)
			->getCollection()
			->getColumn('hash');

		self::applySearch($searchFiltered)
			->select(
			 Operation::getSelection()
			 + ['account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')]
			 + ['thirdParty' => ['id', 'name']]
			)
			->sort($search->buildSort())
			->option('count')
			->whereHash('IN', $hashes)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%');

		if($page === NULL) {
			$cOperation = Operation::model()->getCollection();
		} else {
			$cOperation = Operation::model()->getCollection($page * self::MAX_BY_PAGE, self::MAX_BY_PAGE);
		}

		$nOperation = Operation::model()->found();
		$nPage = ceil($nOperation / self::MAX_BY_PAGE);

		return [$cOperation, $nOperation, $nPage];

	}

	public static function getAllForVatJournal(string $type, \Search $search = new \Search(), ?array $index = ['accountLabel', 'month', NULL]): \Collection {

		// Si c'est le journal des achats il faut tout afficher en positif
		if($type === 'buy') {
			$amount = new \Sql('IF(type = "credit", -1 * amount, amount)');
		} else {
			$amount = new \Sql('IF(type = "debit", -1 * amount, amount)');
		}
		return self::applySearch($search)
			->select([
				'id', 'document', 'financialYear', 'description', 'thirdParty' => ['id', 'name'],
				'amount' => $amount,
				'operation' => [
					'id', 'accountLabel', 'amount' => $amount, 'date', 'document', 'financialYear', 'description',
					'thirdParty' => ['id', 'name'], 'vatRate',
					'cOperationAsset' => OperationAssetLib::delegateByOperation()
				],
				'date', 'accountLabel', 'accountNumber', 'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
				'month' => new \Sql('SUBSTRING(date, 1, 7)'),
			])
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->whereAccountLabel('LIKE', ($type === 'buy' ? \account\AccountSetting::VAT_BUY_CLASS_PREFIX : \account\AccountSetting::VAT_SELL_CLASS_PREFIX).'%')
			->getCollection(NULL, NULL, $index);

	}

	/**
	 * Generates a 19-characters hash
	 *
	 * @param string $end Optional end (from 0 to 6 characters)
	 * @return string
	 */
	/**
	 * Ce groupe d'écritures est-il une affectation du résultat produite par l'ouverture ?
	 *
	 * Le seul moyen sûr de le savoir. Le journal ne suffit pas — l'affectation est en OD, comme
	 * n'importe quelle écriture saisie à la main —, ni la date, ni le compte, ni le libellé, qui est
	 * du texte traduit. Seul le hash porte l'information, et il la porte de façon infalsifiable :
	 * la partie aléatoire de generateHash() est hexadécimale, `r` ne peut donc pas y apparaître.
	 *
	 * Sert de garde à qui doit remplacer ce groupe : la vérification garantit que le chemin ne
	 * pourra jamais toucher un vrai à-nouveau, dont le hash se termine par `n` sans le `r`.
	 */
	public static function isResultAllocationHash(?string $hash): bool {

		return ($hash !== NULL and str_ends_with($hash, JournalSetting::HASH_LETTER_ALLOCATION.JournalSetting::HASH_LETTER_RETAINED));

	}

	/**
	 * Ce groupe d'écritures est-il celui des factures non parvenues et à établir passé par la
	 * clôture ? Son extourne à l'ouverture garde la lettre devant celle des à-nouveaux
	 * (`financialYear\OpeningLib::getReversableData()`), ce qui la laisse hors de ce groupe et dans
	 * les filtres d'ouverture. Le livre des recettes écarte les deux par ces lettres (`IncomeBookLib`).
	 */
	public static function isAccrualHash(?string $hash): bool {

		return ($hash !== NULL and str_ends_with($hash, JournalSetting::HASH_LETTER_ACCRUAL));

	}

	/**
	 * Ce groupe d'écritures a-t-il été repris du FEC d'un cabinet ? Ses lignes, sa pièce comprise, sont
	 * celles du fichier importé : un justificatif s'y joint sans rien y écrire
	 * (`proof\WritingLib::updateMissingDocument()`), et le FEC exporté garde la PieceRef reprise
	 * (`financialYear\FecLib::getPieceRefs()`).
	 */
	public static function isFecImportHash(?string $hash): bool {

		return ($hash !== NULL and str_ends_with($hash, JournalSetting::HASH_LETTER_FEC_IMPORT));

	}

	/** Ce groupe corrige-t-il l'écart entre un cahier de caisse et son compte (`JournalSetting::HASH_LETTER_CASH_LEDGER`) ? */
	public static function isCashLedgerHash(?string $hash): bool {

		return ($hash !== NULL and str_ends_with($hash, JournalSetting::HASH_LETTER_CASH_LEDGER));

	}

	/** Les lignes d'un groupe qui corrige l'écart d'un cahier (`isCashLedgerHash()`), en condition SQL sur m1. */
	public static function getCashLedgerHashSql(): string {

		return 'm1.hash LIKE '.Operation::model()->format('%'.JournalSetting::HASH_LETTER_CASH_LEDGER);

	}

	/**
	 * Les groupes d'écritures qu'une adresse du livre journal désigne, séparés par des virgules : ceux qu'une saisie
	 * vient de créer, la facture et son règlement (`OperationCreateLib::create()`), ou ceux d'un lot de justificatifs.
	 * Au plus `HASH_LIMIT`, deux par justificatif d'un lot : au-delà, la liste est refusée entière plutôt que
	 * tronquée, qui montrerait un résultat partiel sans le dire.
	 *
	 * @return string[]
	 */
	public static function splitHashes(string $hash): array {

		$hashes = array_values(array_unique(explode(',', $hash)));

		if(count($hashes) > self::HASH_LIMIT) {
			throw new \NotExpectedAction('Too many hashes');
		}

		return $hashes;

	}

	/** @param string[] $hashes */
	public static function joinHashes(array $hashes): string {
		return implode(',', $hashes);
	}

	public static function generateHash(string $end = ''): string {

		$endLength = strlen($end);

		if($endLength > 6) {
			throw new \Exception('Parameter \'end\' is too long (max length expected: 6, received: '.$end.')');
		}

		// CSPRNG : le hash identifie un groupe d'écritures dans les URL, il ne doit pas être devinable.
		// uniqid() est un microtime et mt_rand() n'est pas cryptographique.
		$hash = substr(bin2hex(random_bytes(10)), 0, 20 - $endLength);

		return $hash.$end;
	}

	/**
	 * La date et l'auteur de la première écriture de chaque groupe, par empreinte. Une empreinte dont
	 * le groupe n'a plus d'écriture n'a pas de clé.
	 *
	 * @return array<string, array{date: string, user: ?int}>
	 */
	public static function getFirstByHashes(array $hashes): array {

		$operations = [];

		foreach(array_chunk($hashes, 1000) as $hashesChunk) {

			$cOperation = Operation::model()
				->select(['hash', 'createdAt', 'createdBy'])
				->whereHash('IN', $hashesChunk)
				->sort(['id' => SORT_ASC])
				->getCollection();

			foreach($cOperation as $eOperation) {
				$operations[$eOperation['hash']] ??= [
					'date' => $eOperation['createdAt'],
					'user' => $eOperation['createdBy']->empty() ? NULL : $eOperation['createdBy']['id'],
				];
			}

		}

		return $operations;

	}

	/**
	 * Les écritures dont le formulaire poste l'identifiant, et qui se réécrivent donc.
	 *
	 * Le formulaire pose un champ caché `id[<rang>]` par ligne affichée, et seulement pour celles qui
	 * existent déjà en base. Le critère est donc là : une écriture du groupe dont l'identifiant revient
	 * dans le POST est une ligne, et se réécrit ; toutes les autres sont jetables et se recalculent,
	 * qu'il s'agisse d'une écriture de TVA — qui pointe sa ligne d'origine par `operation` — ou de la
	 * contrepartie de banque, qui ne pointe rien du tout. C'est ce qui permet de traiter l'allocation
	 * bancaire sans règle particulière.
	 */
	private static function getMainOperations(\Collection $cOperationHash, array $input): \Collection {

		$ids = self::getPostedIds($input);

		return $cOperationHash->find(fn($e) => in_array($e['id'], $ids));

	}

	/**
	 * Tout le reste du groupe : les écritures que le produit a dérivées et qu'il recalculera, et les
	 * lignes que l'utilisateur a retirées du formulaire. Les unes et les autres disparaissent.
	 */
	private static function getUnpostedOperations(\Collection $cOperationHash, array $input): \Collection {

		$ids = self::getPostedIds($input);

		return $cOperationHash->find(fn($e) => in_array($e['id'], $ids) === FALSE);

	}

	/**
	 * Les identifiants d'écriture postés, rangés sous le rang de leur ligne.
	 *
	 * Une ligne ajoutée en cours de modification n'en porte pas — le formulaire ne pose le champ caché
	 * que sur ce qui existe déjà (OperationWrite.u.php) — donc les rangs sautent, et c'est le rang qui
	 * rapproche un identifiant de sa ligne. Les valeurs vides sont écartées : elles viendraient d'un
	 * appelant qui poste le champ sans le remplir, et `(int) ''` vaut 0, un identifiant qu'aucune
	 * écriture ne porte.
	 *
	 * @return array<int, int>
	 */
	private static function getPostedIds(array $input): array {

		$ids = [];

		foreach(var_filter($input['id'] ?? [], 'array') as $index => $id) {

			if((int)$id > 0) {
				$ids[$index] = (int)$id;
			}

		}

		return $ids;

	}

	/**
	 * Cette modification peut-elle réécrire les lignes du groupe au lieu de le détruire et le recréer ?
	 *
	 * Le partage est celui de l'identité : ce que l'utilisateur voit et manipule garde son identifiant,
	 * ce que le produit dérive est jetable. Une ligne affichée par le formulaire en poste
	 * l'identifiant, elle se réécrit ; l'écriture de TVA, la contrepartie d'autoliquidation et la
	 * contrepartie de banque ne sont jamais affichées, donc jamais postées, et se recalculent
	 * intégralement.
	 *
	 * Ce qui survit à une modification acceptée ici : l'identifiant, donc celui de l'API, les
	 * rattachements d'immobilisation, les reports, createdAt et createdBy. Le PieceRef du FEC d'une
	 * écriture sans numéro de pièce est le plus petit identifiant du groupe, celui d'une ligne saisie,
	 * puisque la saisie l'insère avant ses lignes de TVA et de banque et qu'ici les lignes recalculées
	 * renaissent après elle : il survit tant que cette ligne reste, et passe à l'identifiant suivant quand
	 * elle est retirée. Sur une
	 * allocation bancaire, le lien écriture - opération bancaire survit aussi, et le statut de
	 * l'opération bancaire cesse de faire l'aller-retour entre « en attente » et « affectée ».
	 *
	 * Ajouter et retirer une ligne se traitent tous deux ici. Une ligne ajoutée n'existe pas encore en
	 * base, elle n'a pas d'identifiant à poster, donc elle naît. Une ligne retirée laisse dans le groupe
	 * une écriture dont plus rien ne poste l'identifiant : elle disparaît, avec ses rattachements
	 * d'immobilisation et ses reports, exactement comme si le groupe entier avait été supprimé.
	 *
	 * ⚠️ Conséquence à connaître : un POST qui perdrait un identifiant en route détruirait la ligne
	 * correspondante. Rien ne l'en distingue d'un retrait délibéré, et c'est un arbitrage assumé plutôt
	 * qu'un oubli — la seule protection possible serait un second champ disant ce que le formulaire a
	 * affiché, que le même POST malformé perdrait tout autant. Ce qui protège vraiment est ailleurs :
	 * deleteUnpostedOperations() refuse de détruire une écriture qui porte de la valeur brute
	 * d'immobilisation ou qui n'est plus modifiable, comme le fait la suppression d'un groupe.
	 *
	 * Une seule situation reste sur le chemin historique : un groupe partagé entre plusieurs opérations
	 * bancaires, où le lien qu'on garderait pour une ligne ne dirait plus à laquelle il appartient.
	 *
	 * Un refus n'est pas une erreur : il renvoie sur la reconstruction, qui reste correcte.
	 */
	public static function acceptUpdateInPlace(\Collection $cOperationHash, array $input, \bank\Cashflow $eCashflow): bool {

		if($cOperationHash->empty()) {
			return FALSE;
		}

		$ids = self::getPostedIds($input);

		// Plus d'identifiants que de lignes est incohérent ; moins est le cas ordinaire d'un ajout.
		if($ids === [] or count($ids) > count($input['amount'] ?? [])) {
			return FALSE;
		}

		$cOperationMain = self::getMainOperations($cOperationHash, $input);

		if($cOperationMain->count() !== count($ids)) {
			return FALSE;
		}

		if($eCashflow->notEmpty() and self::isSharedWithAnotherCashflow($cOperationHash, $eCashflow)) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Le groupe est-il aussi rattaché à une autre opération bancaire ?
	 *
	 * Le cas d'une écriture réglée en plusieurs fois, où chaque opération bancaire a posé sa propre
	 * contrepartie. Garder les liens des lignes n'y suffirait pas : il faudrait aussi savoir laquelle
	 * des contreparties se recalcule, et le formulaire n'en montre qu'une.
	 */
	private static function isSharedWithAnotherCashflow(\Collection $cOperationHash, \bank\Cashflow $eCashflow): bool {

		return OperationCashflow::model()
			->whereOperation('IN', $cOperationHash->getIds())
			->whereCashflow('!=', $eCashflow)
			->count() > 0;

	}

	/**
	 * Les lignes que le POST retire du groupe, par opposition à ce que le produit a dérivé.
	 *
	 * Une écriture dérivée pointe sa ligne d'origine par `operation` ; la contrepartie de banque ne
	 * pointe rien mais se reconnaît à son compte, et seulement tant qu'une opération bancaire est en
	 * cours. Tout le reste est une ligne que l'utilisateur a retirée du formulaire.
	 */
	private static function getRemovedOperations(\Collection $cOperationHash, array $input, \bank\Cashflow $eCashflow): \Collection {

		return self::getUnpostedOperations($cOperationHash, $input)
			->find(fn($e) => (
				$e['operation']->empty() and
				(
					$eCashflow->empty() or
					\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE
				)
			));

	}

	/**
	 * Une ligne retirée du groupe emporte tout ce qu'elle porte : c'est ce qui le lui interdit.
	 *
	 * Le formulaire n'affiche plus le bouton sur une ligne rattachée (operation.p.php pose la donnée,
	 * OperationWrite.u.php la lit), donc ce refus ne se voit que sur un POST qui ne vient pas de lui.
	 * Il n'en est pas moins nécessaire : mesuré le 2026-08-23 sur une cession d'immobilisation, retirer
	 * deux des trois lignes a emporté deux des trois rattachements et laissé au journal un amortissement
	 * sans la sortie du bilan qui va avec, sur un bien pourtant déclaré vendu.
	 *
	 * La modification de ces mêmes lignes reste ouverte : réécrire une écriture rattachée ne touche à
	 * rien, seule sa disparition casse quelque chose. C'est toute la différence que le chemin en place
	 * permet enfin d'exprimer.
	 */
	private static function acceptRemovedOperations(\Collection $cOperationHash, array $input, \bank\Cashflow $eCashflow): bool {

		$operationsWithDeferral = DeferralLib::getOperationsWithDeferral(self::getRemovedOperations($cOperationHash, $input, $eCashflow));

		foreach(self::getRemovedOperations($cOperationHash, $input, $eCashflow) as $eOperation) {

			if($eOperation['cOperationAsset']->notEmpty()) {
				Operation::fail('removeLinkedToAsset');
				return FALSE;
			}

			// Depuis son opération bancaire, la ligne se retire : la contrepartie se recalcule et l'équilibre du groupe
			// se vérifie contre le relevé. Sans elle, rien ne dirait que l'opération bancaire n'est plus couverte.
			if($eCashflow->empty() and $eOperation['cOperationCashflow']->notEmpty()) {
				Operation::fail('removeLinkedToCashflow');
				return FALSE;
			}

			if(isset($operationsWithDeferral[$eOperation['id']])) {
				Operation::fail('removeLinkedToDeferral');
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Efface les écritures dont l'identifiant n'est pas posté : celles que le produit avait dérivées,
	 * qu'il va recalculer, et les lignes que l'utilisateur a retirées du formulaire.
	 *
	 * Les mêmes gardes et les mêmes cascades que la suppression d'un groupe entier (deleteByHash), et
	 * pour la même raison : une ligne retirée peut porter un rattachement d'immobilisation ou un
	 * report, là où une écriture dérivée n'en porte jamais. Les appliquer à toutes est sans effet sur
	 * les dérivées et indispensable aux retraits.
	 *
	 * Leur lien vers l'opération bancaire part avec elles, et il le faut : getReconciliationMissing()
	 * somme les liens dont l'écriture est sur un compte de banque pour décider du montant de la
	 * contrepartie suivante. En laisser un derrière ferait naître une contrepartie à zéro.
	 */
	private static function deleteUnpostedOperations(\Collection $cOperationHash, array $input): void {

		$cOperationUnposted = self::getUnpostedOperations($cOperationHash, $input);

		if($cOperationUnposted->empty()) {
			return;
		}

		foreach($cOperationUnposted as $eOperation) {
			$eOperation->validate('isNotLinkedToAssetValue', 'acceptWrite');
		}

		OperationCashflow::model()
			->whereOperation('IN', $cOperationUnposted->getIds())
			->delete();

		OperationAssetLib::deleteByOperations($cOperationUnposted);
		\asset\ExpenseLib::deleteByOperations($cOperationUnposted);
		DeferralLib::deleteByOperations($cOperationUnposted);

		Operation::model()
			->whereId('IN', $cOperationUnposted->getIds())
			->delete();

	}

	/**
	 * Toutes les lignes du groupe se modifient-elles encore, comme à l'ouverture du formulaire ? Une validation ou une
	 * déclaration de TVA a pu les figer depuis, et une écriture validée est intangible (PCG, art. 1031-3). Un envoi
	 * forgé peut aussi désigner des à-nouveaux repris de la clôture, que le formulaire n'ouvre pas. Lu sous verrou :
	 * l'appelant tient la transaction qui réécrit le groupe, et une validation concurrente attend sa fin.
	 */
	private static function acceptUpdateGroup(string $hash): bool {

		return Operation::model()
			->select(['id', 'hash', 'number', 'vatDeclaration', 'isOpening', 'financialYear' => ['status']])
			->whereHash($hash)
			->option('for-update')
			->getCollection()
			->contains(fn(Operation $eOperation) => $eOperation->acceptUpdateLine() === FALSE) === FALSE;

	}

	/**
	 * Le groupe importé sous ce hash par une ou plusieurs opérations d'un cahier actif porte-t-il encore leur montant ?
	 * Comme face à une opération bancaire, les lignes hors du compte du cahier en portent la contrepartie, sens compris.
	 * Celles du compte du cahier en portent le montant : sinon le compte s'écarte du cahier sans que le cahier bouge. Un
	 * groupe peut n'en avoir aucune, la vente d'un cahier importée au livre des recettes n'écrivant pas de trésorerie
	 * (`preaccounting\FecLib`). Une ligne est au compte du cahier quand un cahier actif tient son compte et que l'un des
	 * cahiers actifs de ce compte a écrit le hash (`RegisterLib::getHoldersForEntries()`, interrogé sans hash puis avec) :
	 * dans un virement entre deux cahiers, la ligne de l'autre cahier est une contrepartie.
	 */
	private static function acceptRegisterTotal(string $hash, \Collection $cOperation): bool {

		$amount = \cash\CashLib::getImportedAmount($hash);

		if($amount === NULL) {
			return TRUE;
		}

		$cOperationAccount = new \Collection();
		$cOperationWritten = new \Collection();

		foreach($cOperation as $key => $eOperation) {
			$cOperationAccount[$key] = new Operation(['accountLabel' => $eOperation['accountLabel'], 'hash' => NULL]);
			$cOperationWritten[$key] = new Operation(['accountLabel' => $eOperation['accountLabel'], 'hash' => $hash]);
		}

		$registerKeys = array_diff(
			array_keys(\cash\RegisterLib::getHoldersForEntries($cOperationAccount)),
			array_keys(\cash\RegisterLib::getHoldersForEntries($cOperationWritten))
		);

		$totalRegister = 0.0;
		$totalOther = 0.0;

		foreach($cOperation as $key => $eOperation) {

			$signed = ($eOperation['type'] === Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];

			if(in_array($key, $registerKeys, TRUE)) {
				$totalRegister += $signed;
			} else {
				$totalOther += $signed;
			}

		}

		return (
			round($totalOther + $amount, 2) === 0.0 and
			(
				$registerKeys === [] or
				round($totalRegister - $amount, 2) === 0.0
			)
		);

	}

	/**
	 * Réécrit une ligne du formulaire sur l'écriture qu'elle désigne.
	 *
	 * Les valeurs sont posées sur l'élément avant d'être extraites : Model::update() travaille sur un
	 * clone, et la collection rendue à la page serait sinon celle d'avant la modification — c'est elle
	 * qui décide du message de succès et de la proposition de créer une fiche d'immobilisation.
	 *
	 * Ce qui n'est pas dans la liste est ce qui n'a pas à bouger : le hash, qui fait le groupe ;
	 * `number` et `validatedAt`, qu'une écriture modifiable n'a pas ; `isOpening` et `operation`, qui
	 * disent ce que l'écriture est et non ce qu'elle porte ; createdAt et createdBy, dont la
	 * conservation est tout l'objet de ce chemin.
	 */
	private static function updateMainOperation(Operation $eOperation, int $id): void {

		$properties = [
			'financialYear', 'journalCode',
			'accountNumber', 'accountLabel', 'thirdParty',
			'date', 'description', 'document', 'documentDate',
			'amount', 'type',
			'vatRate', 'vatAccountNumber', 'vatRule',
			'paymentDate', 'paymentMethod',
		];

		// Seules les propriétés que l'élément porte vraiment : une que buildIndex() n'a pas construite,
		// faute d'avoir été postée, s'écrirait à NULL et effacerait ce que personne n'a voulu changer.
		// C'est ce qui vidait la date de règlement, qu'aucun champ visible ne poste en modification.
		$properties = array_values(array_filter($properties, fn($property) => $eOperation->offsetExists($property)));

		$eOperation['id'] = $id;
		$eOperation['updatedAt'] = Operation::model()->now();

		self::update($eOperation, [...$properties, 'updatedAt']);

	}


	/**
	 * Chaque ligne du formulaire de saisie porte un compte choisi dans la liste. Le champ du compte est une
	 * autocomplétion : un numéro tapé sans choisir de ligne ne poste rien, et le refus se pose sous le champ de
	 * la ligne qui n'en a pas. Les lignes sont celles que prepareOperations() parcourt, d'après les montants, et
	 * il y en a au moins une : un envoi qui n'en porte aucune n'a rien à écrire et s'arrête là.
	 *
	 * Une ligne payée par un associé ne poste pas son compte, que `\proof\WritingLib::createAssociate()` pose
	 * d'après l'associé choisi : `$indexesPosedLater` les nomme.
	 */
	public static function checkAccountNumbers(array $input, array $indexesPosedLater = []): void {

		$accountNumbers = var_filter($input['accountNumber'] ?? [], 'array');
		$indexes = max(1, count(var_filter($input['amount'] ?? [], 'array')));

		for($index = 0; $index < $indexes; $index++) {

			if(
				in_array($index, $indexesPosedLater, TRUE) === FALSE and
				($accountNumbers[$index] ?? '') === ''
			) {
				Operation::fail('accountNumber.chosen', ['line' => $index + 1], wrapper: 'accountNumber['.$index.']');
			}

		}

	}

	public static function acceptPaymentFields(\financialYear\FinancialYear $eFinancialYear, \bank\Cashflow $eCashflow, array $accountLabels): bool {

		if($eCashflow->notEmpty() or $eFinancialYear->isAccrualEnabled() === FALSE) {
			return TRUE;
		}

		foreach($accountLabels as $accountLabel) {

			if(\account\AccountLabelLib::isFromClass((string)$accountLabel, (string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le journal où prepareOperations() range un groupe d'écritures quand aucun n'est choisi : celui du compte
	 * de la première, que les suivantes reprennent. Vide quand la première n'a pas encore de compte, ou que son
	 * compte ne désigne aucun journal.
	 */
	public static function getJournalCodeByDefault(\Collection $cOperation, \financialYear\FinancialYear $eFinancialYear): JournalCode {

		$eOperation = $cOperation->first();

		if($eOperation === NULL or $eOperation['account']->empty()) {
			return new JournalCode();
		}

		$eAccount = \account\AccountLib::askByClass($eOperation['account']['class'], $eFinancialYear);

		return $eAccount->empty() ? new JournalCode() : $eAccount['journalCode'];

	}

	/**
	 * La date de la pièce justificative d'une ligne écrite par prepareOperations() : celle qui figure sur la pièce,
	 * à défaut la date d'enregistrement en comptabilité (BOI-CF-IOR-60-40-20, § 190). Le formulaire ne la saisit pas,
	 * donc seule une pièce déjà connue du groupe d'avant porte une date de pièce, et une modification la garde :
	 * - la ligne existait et garde sa pièce, ou la retire : sa date reste ;
	 * - la ligne porte une pièce que le groupe d'avant datait déjà : elle prend cette date, celle de la première
	 *   ligne qui la porte, car une pièce n'a qu'une date ;
	 * - sinon, une référence nouvelle ou une date jamais connue prend la date de l'écriture, et une ligne neuve
	 *   sans pièce n'a pas de date de pièce.
	 *
	 * En création, $cOperationHash est vide et seul le dernier cas joue.
	 */
	private static function getDocumentDate(Operation $eOperation, \Collection $cOperationHash, int $id): ?string {

		if($cOperationHash->offsetExists($id)) {

			$eOperationBefore = $cOperationHash[$id];

			if(
				$eOperationBefore['documentDate'] !== NULL and
				($eOperation['document'] === NULL or $eOperation['document'] === $eOperationBefore['document'])
			) {
				return $eOperationBefore['documentDate'];
			}

		}

		if($eOperation['document'] === NULL) {
			return NULL;
		}

		$eOperationSameDocument = $cOperationHash->find(fn($e) => (
			$e['document'] === $eOperation['document'] and
			$e['documentDate'] !== NULL
		), limit: 1, default: new Operation());

		return $eOperationSameDocument->empty() ? $eOperation['date'] : $eOperationSameDocument['documentDate'];

	}

	/**
	 * $hashLetter remplace la lettre que le groupe prend d'ordinaire, celle d'une saisie ou d'une attribution
	 * depuis la banque, pour qu'un geste du produit qui écrit la même chose qu'elles reste reconnaissable.
	 *
	 * $manualFrom nomme l'écran d'une saisie à la main (`CashReceiptsBookLib::FROM_JOURNAL` ou `FROM_BANK`),
	 * dont les comptes se bornent à ceux du livre des recettes ; NULL pour ce que le produit écrit lui-même.
	 *
	 * $cashLedgerAmounts dit, par compte, ce que la correction d'un cahier créée sous `JournalSetting::HASH_LETTER_CASH_LEDGER`
	 * doit porter sur le compte des cahiers actifs (`cash\LedgerGapLib::checkCorrectionAmounts()`).
	 */
	public static function prepareOperations(\structure\Structure $eStructure, array $input, string $for = 'create', \bank\Cashflow $eCashflow = new \bank\Cashflow(), string $hashLetter = '', ?string $manualFrom = NULL, array $cashLedgerAmounts = []): \Collection {

		// Un groupe réglé par plusieurs opérations bancaires porte une contrepartie par opération, et le
		// formulaire n'en ouvre qu'une : les autres seraient recalculées depuis le mauvais relevé. Le
		// rattachement après coup, lui, ne fait plus obstacle depuis que les écritures survivent.
		if($for === 'update' and new Operation(['hash' => $input['hash'] ?? ''])->isSharedBetweenCashflows()) {
			Operation::fail('sharedBetweenCashflowsNotUpdatable');
			return new \Collection();
		}

		if($for === 'update' and self::acceptUpdateGroup($input['hash'] ?? '') === FALSE) {
			Operation::fail('notUpdatable');
			return new \Collection();
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getById($input['financialYear'] ?? NULL);

		$date = first($input['date'] ?? []);

		if(
			$date !== NULL and
			$eFinancialYear->notEmpty() and
			$date > $eFinancialYear['endDate']
		) {

			$eFinancialYearNext = \financialYear\FinancialYearLib::createUntilDate($date);

			if($eFinancialYearNext->notEmpty()) {
				$eFinancialYear = $eFinancialYearNext;
			}

		}

		// Une écriture appartient à l'exercice de sa date, dans tous les régimes : les bilans, les soldes et
		// le dossier de gestion lisent un exercice par sa colonne, et non par ses dates
		if($eFinancialYear->notEmpty()) {

			$dates = array_unique(array_filter($input['date'] ?? [], fn($e) => $e !== NULL and $e !== ''));

			$outside = array_filter(
				$dates,
				fn($e) => \financialYear\FinancialYearLib::isDateInFinancialYear($e, $eFinancialYear) === FALSE
			);

			if($outside !== []) {

				// Deux refus pour deux situations : des lignes datées d'exercices différents, et une
				// écriture entière qui tombe hors du sien. Le second est le cas courant depuis que la
				// borne haute du champ est levée, et lui servir « toutes les lignes doivent… » quand il
				// n'y en a qu'une désigne un problème que l'utilisateur n'a pas.
				\Fail::log(count($dates) > 1 ? 'Operation::date.severalFinancialYears' : 'Operation::date.check');

				return new \Collection();

			}

		}

		if($hashLetter === '') {
			$hashLetter = $eCashflow->empty() ? JournalSetting::HASH_LETTER_WRITE : JournalSetting::HASH_LETTER_CASHFLOW;
		}

		$hash = self::generateHash($hashLetter);

		// On n'écrit pas dans un exercice clos, en modification comme en création : une mise à jour
		// réécrit les lignes du groupe, ou le recrée sous un nouveau hash quand acceptUpdateInPlace()
		// le refuse, et l'un comme l'autre changerait un exercice fermé. Pour y toucher, il faut le rouvrir.
		if($eFinancialYear->acceptAdd() === FALSE) {
			\Fail::log('Operation::FinancialYear.notUpdatable');
			return new \Collection();
		}

		$isFromCashflow = $eCashflow->notEmpty();

		if($for === 'create' and $isFromCashflow and \bank\CashflowLib::lockWaiting(new \Collection([$eCashflow])) === FALSE) {
			\Fail::log('Operation::cashflow.notWaiting');
			return new \Collection();
		}

		// Le journal et le mode de règlement se lisent dans l'entrée, que le produit remplit sans formulaire
		// (`preaccounting\BankLib`). La superglobale reste lue à défaut : une vingtaine de tests de journal
		// et de banque n'y passent que par elle.
		$paymentMethod = $input['paymentMethod'] ?? POST('paymentMethod');
		$journalCode = $input['journalCode'] ?? POST('journalCode');

		if($isFromCashflow) {

			$ePaymentMethod = \payment\MethodLib::getById($paymentMethod);
			if($ePaymentMethod->empty()) {
				\Fail::log('Operation::paymentMethod.empty');
				return new \Collection();
			}
		}

		$eOperationDefault = new Operation();

		$eOperationDefault['journalCode'] = JournalCodeLib::getById($journalCode);

		// Les rattachements d'immobilisation du groupe, rendus aux écritures qui le remplacent quand il
		// est recréé. Vide sur le chemin en place, où chaque écriture garde les siens avec son identifiant.
		$cOperationAssetByIndex = [];

		// Les écritures à réécrire, rangées sous le rang de la ligne qui a posté leur identifiant. Vide
		// sur le chemin de reconstruction, où toutes les écritures naissent.
		$cOperationMainByIndex = [];

		// Les frais imputés aux lignes du groupe, relevés de même et pour la même raison.
		$cExpenseByIndex = [];

		// Le groupe tel qu'il est en base, lu avant d'être réécrit : une ligne qui garde son compte reste
		// modifiable même quand le livre ne le reçoit plus
		$cOperationHash = new \Collection();

		// L'écart du groupe avant sa réécriture, nul pour une saisie neuve : la saisie au livre journal ne peut pas l'agrandir
		$gapBefore = 0.0;

		if($for === 'update') {

			$cOperationHash = self::getByHash($input['hash']);

			$gapBefore = self::getSignaledGap($cOperationHash, self::getBalance($cOperationHash));

			// Bornés au groupe : un identifiant posté qui n'en est pas ne prête pas ses frais à la ligne recréée.
			$cExpenseByIndex = \asset\ExpenseLib::getByOperationIndexes(array_intersect(var_filter($input['id'] ?? [], 'array'), $cOperationHash->getIds()));

			if(\asset\ExpenseLib::acceptOperationExpenses($cExpenseByIndex, $input) === FALSE) {
				return new \Collection();
			}

			// Les lignes du formulaire gardent leur identifiant, les écritures dérivées se recalculent :
			// c'est l'identité de ce que l'utilisateur manipule qui est préservée, pas celle de ce que le
			// produit déduit. Le hash suit les lignes, sans quoi rien de ce qui le cite ne les retrouverait.
			$updateInPlace = self::acceptUpdateInPlace($cOperationHash, $input, $eCashflow);

			if($updateInPlace) {

				$hash = $input['hash'];

				$cOperationMain = self::getMainOperations($cOperationHash, $input);

				foreach(var_filter($input['id'] ?? [], 'array') as $index => $id) {
					$cOperationMainByIndex[$index] = $cOperationMain[(int)$id];
				}

				if(self::acceptRemovedOperations($cOperationHash, $input, $eCashflow) === FALSE) {
					return new \Collection();
				}

				LetteringLib::unletterByHashes([$hash]);

				self::deleteUnpostedOperations($cOperationHash, $input);

			} else {

				// Les rattachements d'immobilisation du groupe, relevés avant sa destruction et rendus aux
				// écritures qui les remplacent. Indexés par le rang de l'écriture dans le formulaire, seul
				// repère qui survive au changement d'identifiant.
				$cOperationAssetByIndex = OperationAssetLib::getByOperationIndexes(var_filter($input['id'] ?? [], 'array'));

				self::deleteByHash($input['hash'], $hash);

			}

		}

		$vatValues = var_filter($input['vatValue'] ?? [], 'array');
		$indexes = count($input['amount'] ?? []);
		$idsPosted = self::getPostedIds($input);
		$occurredAtGroup = self::getSharedOccurredAt($cOperationHash);

		$fw = new \FailWatch();

		$cOperation = new \Collection();
		$cOperationCashflow = new \Collection();
		// La date avant les comptes : le compte de vente se juge sur l'exercice de la date de l'écriture.
		$properties = [
			'date',
			'account', 'accountNumber', 'accountLabel',
			'description', 'amount', 'type', 'document',
			'thirdParty',
			'paymentDate', 'paymentMethod',
			'vatRate', 'vatRule'
		];

		// À l'engagement, une pièce sans compte financier est une facture : rien n'y est encore payé.
		// Seulement à la création, une écriture modifiée reposte ce qu'elle portait déjà.
		if($for === 'create' and self::acceptPaymentFields($eFinancialYear, $eCashflow, var_filter($input['accountLabel'] ?? [], 'array')) === FALSE) {
			$input['paymentDate'] = [];
			$input['paymentMethod'] = [];
		}

		if($isFromCashflow) {

			$cashflowFields = [
				'paymentDate' => ($input['paymentDate'] ?? NULL),
				'paymentMethod' => ($input['paymentMethod'] ?? NULL),
			];

		}

		$eOperationDefault['thirdParty'] = new \thirdParty\ThirdParty();

		$eOperationDefault['hash'] = $hash;
		$eOperationDefault['financialYear'] = $eFinancialYear;
		$eOperationDefault['manualFrom'] = $manualFrom;

		$ids = var_filter($input['id'] ?? [], 'array');

		for($index = 0; $index < $indexes; $index++) {

			$eOperation = clone $eOperationDefault;

			$id = (int)($ids[$index] ?? 0);
			$eOperation['accountNumberBefore'] = $cOperationHash->offsetExists($id) ? $cOperationHash[$id]['accountNumber'] : NULL;
			$eOperation['vatRuleBefore'] = $cOperationHash->offsetExists($id) ? $cOperationHash[$id]['vatRule'] : NULL;

			$propertiesIndex = $properties;

			if($isFromCashflow) { // Ces champs sont hors des index dans l'interface

				foreach(['paymentDate', 'paymentMethod'] as $property) {

					if(array_key_exists($property, $input)) {

						$input[$property] = [$index => $cashflowFields[$property]];
						continue;

					}

					// Une clé absente n'est pas une valeur vide : la laisser dans la liste l'écrirait à
					// NULL, build() traitant toute propriété listée même sans valeur à lui donner
					// (framework/core/Data.php). C'est ce qui effaçait la date de règlement d'un groupe
					// modifié, son champ étant affiché désactivé donc non posté.
					$propertiesIndex = array_values(array_diff($propertiesIndex, [$property]));

				}

			}

			$eOperation->buildIndex($propertiesIndex, $input, $index, new \PropertyList(origin: 'entry'));

			$fw->validate();

			$eOperation['documentDate'] = self::getDocumentDate($eOperation, $cOperationHash, $id);

			if($isFromCashflow) { // On les recopie dans operationDefault pour la création des écritures TVA / Banque
				foreach(['date', 'paymentDate', 'paymentMethod'] as $property) {

					// La ligne ne porte pas forcément la propriété : celles que le POST ne donne pas sont
					// retirées de la construction plus haut, pour ne pas les effacer.
					if($eOperation->offsetExists($property) === FALSE) {
						continue;
					}

					if(isset($eOperationDefault[$property]) === FALSE) {
						$eOperationDefault[$property] = $eOperation[$property];
					}

				}
			}

			// Enregistre les termes du libellé de banque pour améliorer les prédictions
			if($isFromCashflow === TRUE) {
				\thirdParty\ThirdPartyLib::learnFromCashflow($eCashflow, $eOperation['thirdParty']);
			}

			// Ce type d'écriture a un compte de TVA correspondant
			$vatValue = var_filter($vatValues[$index] ?? NULL, 'float', 0.0);
			$eAccount = self::manageVat($eOperation, $vatValue);

			if($eAccount === FALSE) {
				return new \Collection();
			}

			$hasVatAccount = (
				\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eOperation['date']) and
				$eAccount->notEmpty() and
				$eAccount['vatClass'] !== NULL and
				(
					$vatValue !== 0.0 or
					// Cas où on enregistre quand même une entrée de TVA à 0% : Si c'est explicitement indiqué dans eAccount.
					$eAccount['vatRate'] === 0.0
				)
			);

			if($hasVatAccount === TRUE) {
				$eOperation['vatAccountNumber'] = $eAccount['vatClass'];
			}

			$fw->validate();

			// Doit passer après validate (account doit être setté)
			if($eOperation['journalCode']->empty()) {
					$eOperation['journalCode'] = \account\AccountLib::askByClass($eOperation['accountNumber'], $eOperation['financialYear'])['journalCode'];
			}

			// Le compte d'une immobilisation ne désigne pas de journal, parce qu'un bien entre au bilan par un achat
			// comme par une opération diverse. La saisie au livre des recettes ne demande pas le journal, et le bien
			// y entre par son achat, qui se range au registre des achats avec les autres. acceptAssetLink() écarte
			// les comptes 23 et 29, qui ne désignent aucun bien acheté.
			if(
				$eOperation['journalCode']->empty() and
				$eFinancialYear->isCashReceipts() and
				\asset\AssetLib::isAsset($eOperation['accountLabel']) and
				$eOperation->acceptAssetLink($eFinancialYear)
			) {
				$eOperation['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_BUY);
			}

			// Données que l'on va recopier par défaut sur toutes les autres écritures du groupe
			$eOperationDefault->merge($eOperation->extracts(['document', 'documentDate', 'thirdParty', 'journalCode', 'date', 'paymentMethod']));

			$eOperationMain = $cOperationMainByIndex[$index] ?? new Operation();

			// Une ligne créée ici est de la même opération que le groupe qu'elle rejoint. Celle qui remplace une écriture
			// du groupe reconstruit en garde la survenance distincte, comme une écriture réécrite (`prepareOccurredAt()`) ;
			// celle que le panneau ajoute prend la survenance que tout le groupe partage
			if($eOperationMain->empty()) {

				$idPosted = $idsPosted[$index] ?? NULL;

				if($idPosted !== NULL and $cOperationHash->offsetExists($idPosted)) {

					if($cOperationHash[$idPosted]['occurredAt'] !== $cOperationHash[$idPosted]['date']) {
						$eOperation['occurredAt'] = $cOperationHash[$idPosted]['occurredAt'];
					}

				} else if($occurredAtGroup !== NULL) {
					$eOperation['occurredAt'] = $occurredAtGroup;
				}

			}

			if($eOperationMain->notEmpty()) {
				self::updateMainOperation($eOperation, $eOperationMain['id']);
			} else {
				self::create($eOperation);
			}

			// C'est le champ du formulaire qui désigne la fiche, à la création comme à la modification :
			// le montrer sans qu'il puisse rien changer serait pire que de ne rien montrer. Un champ
			// vidé détache donc, et un champ changé déplace le rattachement.
			//
			// La distinction porte sur la présence de la clé, pas sur sa valeur. Une ligne dont le
			// compte n'appelle pas d'immobilisation n'a pas de champ, donc pas de clé : ses liens sont
			// ceux que le produit a posés lui-même et ils reviennent tels quels. Même chose pour un
			// appelant qui reconstruit le groupe sans passer par le formulaire — la mise à jour d'une
			// opération bancaire, par exemple : sans cette reprise, corriger un montant effacerait le
			// lien qu'amortize() ou dispose() avait créé.
			$hasAssetField = array_key_exists($index, var_filter($input['asset'] ?? [], 'array'));

			if($eOperationMain->notEmpty()) {

				// L'écriture n'a pas été détruite : ses liens sont toujours là, il n'y a rien à rendre.
				// Seul le champ du formulaire peut encore les déplacer, et il repart alors de zéro pour
				// les modes qu'il pilote — les autres ont été posés par le produit et lui appartiennent.
				if($hasAssetField) {
					$cOperationAssetReplaced = OperationAssetLib::deleteFormDriven($eOperation);
					OperationAssetLib::createFromSelection($eOperation, $input['asset'][$index] ?? NULL, $cOperationAssetReplaced, $input, $index);
				} else {
					$eOperation['cOperationAsset'] = $eOperationMain['cOperationAsset'];
				}

			} else if($for === 'create' or $hasAssetField) {
				OperationAssetLib::createFromSelection($eOperation, $input['asset'][$index] ?? NULL, input: $input, index: $index);
			} else {
				OperationAssetLib::restore($eOperation, $cOperationAssetByIndex[$index] ?? new \Collection());
			}

			\asset\ExpenseLib::synchronizeOperation($eOperation, $cExpenseByIndex[$index] ?? new \Collection(), $eOperationMain->empty(), $input, $index);

			// Apprend le rôle du tiers (client/fournisseur) d'après le compte de l'écriture (classe 6/7)
			\thirdParty\ThirdPartyLib::learnRoleFromOperation($eOperation['thirdParty'], $eOperation['accountNumber']);

			$cOperation->append($eOperation);

			// Une ligne réécrite a déjà son lien vers l'opération bancaire : le recréer violerait la
			// clé unique (operation, cashflow), et le refaire à l'identique n'apporterait rien.
			if($isFromCashflow and $eOperationMain->empty()) {
				$cOperationCashflow->append(new OperationCashflow([
					'operation' => $eOperation,
					'cashflow' => $eCashflow,
					'hash' => $hash,
				]));
			}

			// Ajout de l'entrée de compte de TVA correspondante
			if($hasVatAccount === TRUE) {

				$defaultValues = $isFromCashflow === TRUE
					? [
						'date' => $eOperation['date'],
						'description' => $eOperation['description'] ?? $eCashflow->getMemo(),
						'cashflow' => $eCashflow,
						'paymentMethod' => $eOperation['paymentMethod'],
						'hash' => $hash,
						'vatRule' => $eOperation['vatRule'],
					]
					: $eOperation->getArrayCopy();

				$eOperationVat = \journal\OperationLib::createVatOperation(
					$eOperation,
					$eAccount,
					$input['vatValue'][$index],
					defaultValues: $defaultValues,
					eCashflow: $eCashflow,
				);
				$cOperation->append($eOperationVat);

				if($isFromCashflow) {

					$cOperationCashflow->append(new OperationCashflow([
						'operation' => $eOperationVat,
						'cashflow' => $eCashflow,
						'hash' => $hash,
					]));

				}

				// Gestion de l'auto-liquidation de TVA
				if($eOperationVat['accountNumber'] === \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS) {

					$eAccount['vatClass'] = \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS;
					$eOperationClone = clone $eOperation;
					$eOperationClone['type'] = $eOperation['type'] === Operation::DEBIT ? Operation::CREDIT : Operation::DEBIT;
					$eOperationVat = \journal\OperationLib::createVatOperation(
						$eOperationClone,
						$eAccount,
						$input['vatValue'][$index],
						defaultValues: $defaultValues,
						eCashflow: $eCashflow,
					);
					$cOperation->append($eOperationVat);

					if($isFromCashflow) {

						$cOperationCashflow->append(new OperationCashflow([
							'operation' => $eOperationVat,
							'cashflow' => $eCashflow,
							'hash' => $hash,
						]));

					}
				}

				// Gestion des acomptes (409x et 419x) qui doivent être enregistrés TTC + une contrepartie 44581 pour la TVA
				$eOperationDeposit = self::manageDeposit($eOperation, $eOperationVat);

				if($eOperationDeposit->notEmpty()) {

					$cOperation->append($eOperationDeposit);

					if($isFromCashflow) {
						$cOperationCashflow->append(new OperationCashflow([
							'operation' => $eOperationDeposit,
							'cashflow' => $eCashflow,
							'hash' => $hash,
						]));
					}

				}

			}


		}

		// Ajout de la transaction sur le numéro de compte bancaire 512
		if($isFromCashflow === TRUE) {

			// Avant la contrepartie, qui porte le compte de la banque : une ligne saisie sur ce même compte ne
			// déplacerait rien
			if(self::validateBankAccount(new \Collection([$eCashflow]), $cOperation) === FALSE) {
				return new \Collection();
			}

			// L'écriture de cash concatène toutes les pièces comptables
			$documents = $cOperation->getColumn('document');
			$uniqueDocuments = array_unique($documents);
			if(count($uniqueDocuments) > 1) {
				$document = join(', ', $uniqueDocuments);
			} else if(count($uniqueDocuments) === 1) {
				$document = first($uniqueDocuments);
			} else {
				$document = NULL;
			}

			// La contrepartie de banque est de la même opération que les lignes qu'elle règle : elle prend la survenance
			// de la première, comme elle prend la date que la boucle a posée sur toutes
			$eOperationDefault['occurredAt'] = $cOperation->first()['occurredAt'];

			$eOperationBank = \journal\OperationLib::createBankOperationFromCashflow(
				$eCashflow,
				$eOperationDefault,
				$document,
			);
			$cOperation->append($eOperationBank);
			$cOperationCashflow->append(new OperationCashflow(['operation' => $eOperationBank, 'cashflow' => $eCashflow, 'hash' => $hash]));

			$balance = $cOperation->reduce(
				fn(Operation $eOperationBalance, float $balance) => $balance + ($eOperationBalance['type'] === Operation::DEBIT ? $eOperationBalance['amount'] : -$eOperationBalance['amount']),
				0.0
			);

			if(round($balance, 2) !== 0.0) {
				\Fail::log('Operation::cashflow.unbalanced');
				return new \Collection();
			}

			\bank\Cashflow::model()->update(
				$eCashflow,
				['status' => \bank\CashflowElement::ALLOCATED, 'updatedAt' => \bank\Cashflow::model()->now()]
			);

			if($cOperationCashflow->notEmpty()) {
				OperationCashflow::model()->insert($cOperationCashflow);
			}

		}

		// Le groupe qu'un cahier de caisse actif a importé se corrige comme celui d'une opération bancaire : ses lignes
		// changent librement, son total reste le montant de l'opération de caisse. Celui d'une opération bancaire se
		// juge sur elle, au-dessus.
		if(
			$for === 'update' and
			$isFromCashflow === FALSE and
			self::acceptRegisterTotal($input['hash'] ?? '', $cOperation) === FALSE
		) {
			\Fail::log('Operation::cash.unbalanced');
			return new \Collection();
		}

		// Saisi au livre journal, un groupe ne s'enregistre plus déséquilibré, contrepartie de banque comprise :
		// elle se saisit dans le groupe, ou le groupe depuis l'opération bancaire. Le livre des recettes admet une
		// recette ou une dépense sans contrepartie. Un groupe déjà déséquilibré reste modifiable tant que son
		// écart ne grandit pas, pour se corriger en une ou plusieurs fois. Le refus tombe après les écritures,
		// que la page annule avec sa transaction.
		if(
			$fw->ok() and
			$manualFrom === CashReceiptsBookLib::FROM_JOURNAL and
			$isFromCashflow === FALSE and
			$eFinancialYear->isCashReceipts() === FALSE
		) {

			$gapAfter = self::getSignaledGap($cOperation, self::getAmountLeftToAttach($cOperation));

			if(abs($gapAfter) > abs($gapBefore)) {

				if($gapBefore === 0.0) {
					Operation::fail('allocate.unbalanced', [abs($gapAfter)]);
				} else {
					Operation::fail('allocate.unbalancedIncreased', [abs($gapBefore), abs($gapAfter)]);
				}

			}

		}

		// La correction d'un cahier (`cash\LedgerGapLib::getCorrection()`) passe sur le compte des cahiers par son seul hash
		// (`Operation::accountLabel.register`) : le groupe écrit doit y porter ce que le serveur a relu, le montant de la
		// cause à la création, ce qu'il y portait déjà à la modification. Le refus tombe après les écritures, que l'appelant
		// annule avec sa transaction.
		if(self::isCashLedgerHash($hash)) {

			\cash\LedgerGapLib::checkCorrectionAmounts(
				self::getByHash($hash),
				($for === 'update') ? \cash\LedgerGapLib::getRegisterAmounts($cOperationHash) : $cashLedgerAmounts
			);

		}

		if($fw->ko()) {
			return new \Collection();
		}

		$event = match($for) {
			'update' => \securing\LogSetting::EVENT_OPERATION_UPDATE,
			default => \securing\LogSetting::EVENT_OPERATION_CREATE,
		};

		\securing\LogLib::createByValues(
			$event,
			['nOperation' => $cOperation->count(), 'cashflow' => $eCashflow]
		);

		// Une écriture saisie ou corrigée peut être la cible d'un justificatif qui attend (R-16d).
		\proof\MatchLib::push($eStructure);

		return $cOperation;

	}

	private static function manageVat(Operation $eOperation, float $vatValue): \account\Account|bool {

		$eAccount = \account\AccountLib::askByClass($eOperation['accountNumber'], $eOperation['financialYear']);

		// L'utilisateur force le type de TVA à enregistrer
		if($eOperation['vatRule'] === Operation::VAT_STD_DEDUCTIBLE) {

			$eAccount['vatClass'] = \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT;

		} else if($eOperation['vatRule'] === Operation::VAT_STD_COLLECTED) {

			$eAccount['vatClass'] = \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT;

		} else if($eOperation['vatRule'] === Operation::VAT_AUTO_LIQUIDATION) {

			$eAccount['vatClass'] = \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS;

		} else if($eOperation['vatRule'] === Operation::VAT_STD and $eAccount['vatClass'] === NULL) {

			\Fail::log('Operation::vatStd.unknown');
			return FALSE;

		// Une valeur de TVA a été saisie avec une règle qui dit "pas de TVA"
		} else if($eOperation['vatRule'] !== Operation::VAT_STD and $vatValue) {

			\Fail::log('Operation::vatRuleNoWithVatValue.inconsistency', [$eOperation['vatRule']]);
			return FALSE;

		}

		return $eAccount;
	}

	/**
	 * Les acomptes (409x et 419x) doivent être enregistrés TTC avec une contrepartie 44581 pour la TVA
	 */
	private static function manageDeposit(Operation $eOperation, Operation $eOperationVat): Operation {

		if(
				\account\AccountLabelLib::isDeposit($eOperation['accountLabel']) === FALSE or
				(int)$eOperation['vatRate'] === 0 or
				$eOperationVat->empty())
		{
			return new Operation();
		}

		$eAccountVatRegul = \account\AccountLib::askByClass(\account\AccountSetting::VAT_TO_REGULATE_CLASS);
		$eOperation['amount'] += $eOperationVat['amount'] ?? 0;
		Operation::model()->update($eOperation, ['amount' => $eOperation['amount']]);

		// Créer l'écriture de TVA de régul
		$eOperationVatRegul = self::createVatRegulOperation($eOperationVat, $eAccountVatRegul, $eOperation);

		return $eOperationVatRegul;

	}

	public static function createVatRegulOperation(Operation $eOperationVat, \account\Account $eAccountVatRegul, Operation $eOperationParent): Operation {

		$eOperationVatRegul = new Operation($eOperationVat->getArrayCopy());
		unset($eOperationVatRegul['id']);
		$eOperationVatRegul['type'] = $eOperationParent['type'] === Operation::DEBIT ? Operation::CREDIT : Operation::DEBIT;
		$eOperationVatRegul['account'] = $eAccountVatRegul;
		$eOperationVatRegul['accountNumber'] = $eAccountVatRegul['class'];
		$eOperationVatRegul['accountLabel'] = \account\AccountLabelLib::pad($eAccountVatRegul['class']);

		self::create($eOperationVatRegul);

		return $eOperationVatRegul;
	}

	public static function createVatOperation(Operation $eOperationLinked, \account\Account $eAccount, float $vatValue, array $defaultValues, \bank\Cashflow $eCashflow): Operation {

		$values = [
			...$defaultValues,
			'accountNumber' => $eAccount['vatClass'] ?? NULL,
			'accountLabel' => \account\AccountLabelLib::pad($eAccount['vatClass']),
			'document' => $eOperationLinked['document'],
			'documentDate' => $eOperationLinked['documentDate'],
			'thirdParty' => $eOperationLinked['thirdParty']['id'] ?? NULL,
			'type' => $eOperationLinked['type'],
			'amount' => abs($vatValue),
			'financialYear' => $eOperationLinked['financialYear']['id'],
			'hash' => $eOperationLinked['hash'],
			'journalCode' => $eOperationLinked['journalCode']['id'] ?? NULL,
			'date' => $defaultValues['date'],
		];

		if($eCashflow->empty()) {
			$values['paymentDate'] = $eOperationLinked['paymentDate'];
			$values['paymentMethod'] = $eOperationLinked['paymentMethod']['id'] ?? NULL;
		}

		$eOperationVat = new Operation();

		$fw = new \FailWatch();

		$eOperationVat->build(
			array_merge([
				'financialYear',
				'accountNumber', 'accountLabel', 'description', 'document', 'documentDate',
				'type', 'amount', 'operation',
				'hash', 'journalCode', // On prend le journalCode de l'opération d'origine
				'thirdParty', 'date', 'vatRule',
			], $eCashflow->empty() ? ['paymentDate', 'paymentMethod',] : []),
			$values,
		);

		$eOperationVat['operation'] = $eOperationLinked;
		// La TVA d'une ligne est de la même opération qu'elle, y compris quand le panneau la recrée sous une date corrigée
		$eOperationVat['occurredAt'] = $eOperationLinked['occurredAt'];
		if($eCashflow->notEmpty()) {
			$eOperationVat['paymentDate'] = $eCashflow['date'];
			// Celui de la ligne, dont build() a vérifié la structure : prepareOperations() le lit dans son entrée,
			// que le produit remplit aussi sans formulaire
			$eOperationVat['paymentMethod'] = $eOperationLinked['paymentMethod'];
		}

		$fw->validate();

		self::create($eOperationVat);

		// On retourne l'opération complète
		return OperationLib::getById($eOperationVat['id']);

	}

	/* Renomme un groupe d'écritures, en emportant tout ce qui le désigne par son hash.
	 */
	public static function replaceHash(string $hash, string $hashNew): void {

		Operation::model()->beginTransaction();

			Operation::model()->whereHash($hash)->update(['hash' => $hashNew]);
			OperationCashflow::model()->whereHash($hash)->update(['hash' => $hashNew]);

			self::replaceAccountingHash($hash, $hashNew);

		Operation::model()->commit();

	}

	/* Réoriente ce qui désigne un groupe d'écritures depuis l'extérieur, via accountingHash. Sept tables
	 * portent ce champ, dont quatre dans la base commune : en oublier une laisse une facture ou un paiement
	 * pointer sur un hash qui n'existe plus, sans la moindre erreur. Un justificatif le désigne aussi, par
	 * son rattachement à une écriture.
	 * $hashNew à NULL coupe le lien, pour un groupe qu'on supprime.
	 */
	public static function replaceAccountingHash(string $hash, ?string $hashNew): void {

		// Un hash n'est unique que dans sa structure : dans la base commune, sans cette borne, le même hash
		// d'une autre structure serait réécrit avec celui-ci.
		$eStructure = \structure\Structure::getConnected();

		// Un groupe renommé reste en comptabilité, un groupe supprimé en sort : seul le second se dit à
		// l'historique des factures, lu avant que l'empreinte parte, des lignes du cahier et des cagnottes
		// comprises pour les règlements que leur import a dits intégrés sans la leur poser
		$cPaymentHistory = new \Collection();
		$cInvoiceHistory = new \Collection();

		if($hashNew === NULL) {

			$cPaymentHistory = \payment\PaymentAccountingLib::withExternal(
				\selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()->whereStructure($eStructure)->whereAccountingHash($hash)),
				\preaccounting\ImportLib::getPaymentsByExternal($eStructure, $hash)
			);

			$cInvoiceHistory = \selling\Invoice::model()
				->select(['id', 'structure'])
				->whereStructure($eStructure)
				->whereAccountingHash($hash)
				->getCollection();

		}

		\cash\Cash::model()->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);
		\bank\Reconciliation::model()->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);
		\invoicing\Invoicing::model()->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);

		\payment\Payment::model()->whereStructure($eStructure)->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);
		\payment\Wallet::model()->whereStructure($eStructure)->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);
		\selling\Invoice::model()->whereStructure($eStructure)->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);
		\selling\Sale::model()->whereStructure($eStructure)->whereAccountingHash($hash)->update(['accountingHash' => $hashNew]);

		\selling\HistoryLib::createByPayments($cPaymentHistory, 'invoice-payment-unaccounted');

		foreach($cInvoiceHistory as $eInvoice) {
			\selling\HistoryLib::createByElement($eInvoice, 'invoice-unaccounted');
		}

		\proof\OperationLib::replaceHash($hash, $hashNew);
		// Après le rattachement : son détachement pose un rejet sur le groupe supprimé, qui doit partir avec lui.
		\proof\SuggestionLib::replaceHash($hash, $hashNew);
		\proof\OperationMissingLib::replaceHash($hash, $hashNew);

	}

	/**
	 * Supprime le groupe d'écritures d'une affectation du résultat.
	 *
	 * deleteByHash() ne peut pas servir ici : il valide acceptWrite() sur chaque écriture, et
	 * acceptWrite() refuse tout hash terminé par la lettre des à-nouveaux — c'est ce qui empêche de
	 * retoucher un bilan d'ouverture à la main, et il n'est pas question de l'assouplir. Or le
	 * groupe de l'affectation porte cette lettre, délibérément : sans elle, onze filtres cesseraient
	 * de le reconnaître comme une écriture d'ouverture.
	 *
	 * Le garde n'est donc pas « on fait confiance à l'appelant » mais une impossibilité de fait : le
	 * marqueur `r` du hash ne peut pas apparaître dans un hash ordinaire, generateHash() tirant sa
	 * partie aléatoire de bin2hex(). Un vrai à-nouveau ne franchit pas cette ligne.
	 */
	public static function deleteResultAllocation(string $hash, ?string $hashNew = NULL): void {

		if(self::isResultAllocationHash($hash) === FALSE) {
			throw new \Exception('Not a result allocation hash: '.$hash);
		}

		Operation::model()->beginTransaction();

			// Numérotée, l'écriture tient sa place dans la séquence continue du FEC (LPF, art. A47 A-1) : la supprimer y
			// laisserait un trou. Lu sous verrou, pour qu'un verrouillage validé entre-temps ne passe pas inaperçu
			if(self::isValidated([$hash], lock: TRUE)) {
				throw new \NotExpectedAction('Result allocation '.$hash.' is validated');
			}

			// Une affectation réenregistrée passe son hash neuf : ce qui justifiait l'ancien groupe, le procès-verbal
			// en tête, suit les écritures qui le remplacent
			self::replaceAccountingHash($hash, $hashNew);

			OperationCashflow::model()->whereHash($hash)->delete();
			Operation::model()->whereHash($hash)->delete();

		Operation::model()->commit();

	}

	// Ces trois écritures de masse passent un tableau : un élément passé à update() borne l'écriture à sa seule ligne
	public static function markWithoutProof(string $hash): void {

		Operation::model()
			->whereHash($hash)
			->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%')
			->whereVatRate(0.0)
			->update(['isWithoutProof' => TRUE]);

	}

	public static function unmarkWithoutProof(string $hash): void {

		Operation::model()
			->whereHash($hash)
			->update(['isWithoutProof' => FALSE]);

	}

	public static function updateMissingDocument(\Collection $cOperation, string $document): void {

		if($cOperation->empty()) {
			return;
		}

		Operation::model()
			->whereId('IN', $cOperation->getIds())
			->whereDocument(NULL)
			->update([
				'document' => $document,
				'documentDate' => new \Sql('IF(documentDate IS NULL, date, documentDate)'),
				'updatedAt' => Operation::model()->now(),
			]);

	}

	/**
	 * Le numéro qu'un justificatif détaché avait recopié (`\proof\WritingLib::deleteCopiedDocument()`) :
	 * seule la ligne qui le porte encore le perd, une pièce corrigée depuis reste.
	 */
	public static function deleteCopiedDocument(\Collection $cOperation, string $document): void {

		if($cOperation->empty()) {
			return;
		}

		Operation::model()
			->whereId('IN', $cOperation->getIds())
			->whereDocument($document)
			->update([
				'document' => NULL,
				'updatedAt' => Operation::model()->now(),
			]);

	}

	public static function deleteByHash(string $hash, ?string $newHash = NULL): void {

		// Suppression de toutes les opérations liées par le hash
		$cOperationOriginByHash = OperationLib::getByHash($hash);

		// Le groupe recréé ($newHash) reprend ses liens sur les écritures qui remplacent celles-ci : seul un
		// retrait est refusé par une fiche
		$isRemoved = ($newHash === NULL);

		// validate() lève : hors de la transaction, sinon elle resterait ouverte chez l'appelant
		if($isRemoved) {
			self::validateAssetAcquisition($cOperationOriginByHash);
			self::validateAdvanceTakeover([$hash]);
		}

		foreach($cOperationOriginByHash as $eOperationOriginByHash) {
			$eOperationOriginByHash->validate('isNotLinkedToAssetValue', 'acceptWrite');
		}

		foreach(DeferralLib::getByOperations($cOperationOriginByHash) as $eDeferral) {
			$eDeferral->validate('acceptDelete');
		}

		Operation::model()->beginTransaction();

			// Relu sous verrou : un rattachement validé depuis la lecture du groupe y serait sinon effacé en silence
			if($isRemoved and OperationAssetLib::hasAcquisitionByOperations($cOperationOriginByHash, lock: TRUE)) {
				throw new \NotExpectedAction('Operations '.$hash.' are linked to an asset acquisition');
			}

			// Relu sous verrou : une reprise importée depuis la lecture laisserait sinon le 4191 ou le 409 ouvert
			if($isRemoved and \preaccounting\FecLib::getAdvanceTakeoverDocuments([$hash], lock: TRUE) !== []) {
				throw new \NotExpectedAction('Operations '.$hash.' are taken over by their document');
			}

			self::deleteGroup($hash, $newHash, $cOperationOriginByHash);

		Operation::model()->commit();

	}

	/**
	 * Ce qui retient le groupe : les fiches dont une de ses écritures fonde la valeur (OperationAsset::isAcquisition()),
	 * par leur libellé, et si toutes s'en dissocient encore. Une fiche amortie ou mise en service ne s'en dissocie
	 * plus (OperationAsset::acceptUnattach()) : retirer l'écriture qui porte sa valeur fausserait la fiche et ses dotations,
	 * et le groupe ne se supprime alors plus du tout. Un tableau vide quand rien ne retient le groupe.
	 *
	 * @return array{}|array{assets: string[], acceptUnattach: bool}
	 */
	public static function getAssetAcquisitions(\Collection $cOperation): array {

		$assets = [];
		$acceptUnattach = TRUE;

		foreach($cOperation as $eOperation) {

			foreach($eOperation['cOperationAsset']->find(fn($e) => $e->isAcquisition()) as $eOperationAsset) {

				$assets[] = $eOperationAsset['asset']['description'];

				if($eOperationAsset->acceptUnattach() === FALSE) {
					$acceptUnattach = FALSE;
				}

			}

		}

		if($assets === []) {
			return [];
		}

		return [
			'assets' => array_values(array_unique($assets)),
			'acceptUnattach' => $acceptUnattach,
		];

	}

	/**
	 * Refuse de retirer un groupe dont une écriture fonde la valeur d'une fiche, en nommant les fiches.
	 */
	private static function validateAssetAcquisition(\Collection $cOperation): void {

		$fw = new \FailWatch();

		$assetAcquisitions = self::getAssetAcquisitions($cOperation);

		if($assetAcquisitions !== []) {
			Operation::fail('deleteLinkedToAsset', $assetAcquisitions);
		}

		$fw->validate();

	}

	/**
	 * Une pièce d'acompte que la pièce de son document reprend ne se défait pas avant elle : refaite, elle s'écrirait
	 * contre le tiers, et la reprise laisserait le 4191 ou le 409 ouvert sans rien qui le signale
	 * (\preaccounting\FecLib::generateAdvanceTakeover()). Le message nomme les pièces à défaire d'abord.
	 */
	private static function validateAdvanceTakeover(array $hashes): void {

		$documents = \preaccounting\FecLib::getAdvanceTakeoverDocuments($hashes);

		if($documents === []) {
			return;
		}

		$fw = new \FailWatch();

		Operation::fail('deleteAdvanceTakenOver', ['documents' => $documents]);

		$fw->validate();

	}

	/**
	 * Supprime le groupe d'une régularisation, des FNP et FAE, des charges et produits constatés
	 * d'avance ou de l'autoconsommation passés par la clôture.
	 *
	 * deleteByHash() ne peut pas servir ici : acceptWrite() refuse ces groupes, pour que le point de
	 * clôture qui les relit par leur hash reste seul à les remplacer. Le garde est celui de
	 * deleteResultAllocation() : la lettre du hash est hors de [0-9a-f], un hash ordinaire ne la
	 * porte jamais.
	 */
	public static function deleteClosingEntry(string $hash): void {

		if(in_array(substr($hash, -1), [JournalSetting::HASH_LETTER_RECONCILIATION, JournalSetting::HASH_LETTER_ACCRUAL, JournalSetting::HASH_LETTER_DEFERRAL, JournalSetting::HASH_LETTER_SELF_CONSUMPTION], TRUE) === FALSE) {
			throw new \Exception('Not a closing entry hash: '.$hash);
		}

		Operation::model()->beginTransaction();

			// Numérotée, l'écriture tient sa place dans la séquence continue du FEC (LPF, art. A47 A-1) : la supprimer y
			// laisserait un trou. Lu sous verrou, pour qu'un verrouillage validé entre-temps ne passe pas inaperçu
			if(self::isValidated([$hash], lock: TRUE)) {
				throw new \NotExpectedAction('Closing entry '.$hash.' is validated');
			}

			self::deleteGroup($hash, NULL, self::getByHash($hash));

		Operation::model()->commit();

	}

	/**
	 * Une ligne de taxe de l'écriture des dettes de la clôture, seule, quand le dépôt d'une déclaration en refait la
	 * taxe (`financialYear\ClosingAccrualLib::writeDeducted()`) : delete() retirerait tout le groupe. Une ligne de taxe ne
	 * porte ni règlement, ni lettrage, ni fiche, rien d'autre ne la désigne. Une ligne numérotée ou rattachée à une
	 * déclaration tient sa place au journal : la retirer est un défaut de l'appelant, qui la relit sous verrou.
	 */
	public static function deleteClosingLine(Operation $e): void {

		$e->expects(['id', 'hash', 'number', 'vatDeclaration']);

		if(substr($e['hash'], -1) !== JournalSetting::HASH_LETTER_ACCRUAL or $e['number'] !== NULL or $e['vatDeclaration']->notEmpty()) {
			throw new \Exception('Not a free line of a closing accrual entry: #'.$e['id']);
		}

		parent::delete($e);

	}

	/**
	 * acceptWrite() refuse les groupes des à-nouveaux calculés : deleteByHash() ne peut pas servir.
	 */
	public static function deleteOpening(\financialYear\FinancialYear $eFinancialYear): void {

		if(self::isOpeningDeletable($eFinancialYear) === FALSE) {
			throw new \Exception('Opening of financial year #'.$eFinancialYear['id'].' cannot be deleted');
		}

		$hashes = self::whereOpeningCalculated($eFinancialYear)
			->select('hash')
			->group('hash')
			->getColumn('hash');

		Operation::model()->beginTransaction();

			foreach($hashes as $hash) {
				self::deleteGroup($hash, NULL, self::getByHash($hash));
			}

			\financialYear\FinancialYearLib::recalculateHasOpeningBalance($eFinancialYear);

		Operation::model()->commit();

	}

	/**
	 * Les lignes d'un import FEC, avec leurs rapprochements et les frais imputés depuis, quand l'import est retiré
	 * (`financialYear\ImportLib::withdraw()`) ou qu'un passage en double part (`financialYear\RepriseLib`). Ce qui
	 * accroche une ligne hors de ces tables, fiche, report, lettre, justificatif, l'appelant l'a refusé avant.
	 * L'appelant remet ensuite à rapprocher les opérations bancaires que les lignes rapprochaient
	 * (`bank\CashflowLib::release()`), dont le recalcul lit le reste à rapprocher sur les rapprochements qui restent.
	 * Un frais ne fige pas son écriture (F-05), il part avec elle.
	 */
	public static function deleteImported(\Collection $cOperation): void {

		foreach($cOperation as $eOperation) {

			$eOperation->expects(['id', 'hash']);

			// acceptWrite() refuse une ligne numérotée, ce qu'est une ligne importée avec son EcritureNum : la méthode
			// passe outre, donc l'appelant ne lui donne que des lignes écrites par un import
			if(substr($eOperation['hash'], -1) !== JournalSetting::HASH_LETTER_FEC_IMPORT) {
				throw new \Exception('Not a line of a FEC import: #'.$eOperation['id']);
			}

		}

		Operation::model()->beginTransaction();

			OperationCashflowLib::deleteByOperations($cOperation);

			\asset\ExpenseLib::deleteByOperations($cOperation);

			Operation::model()
				->whereId('IN', $cOperation)
				->delete();

		Operation::model()->commit();

	}

	/**
	 * Une opération bancaire qui redevient à traiter se voit reproposer un rapprochement, plutôt que de
	 * rester sur un calcul fait avant la saisie qu'on vient de défaire : une facture arrivée entre-temps
	 * ne la cherche que parmi les opérations en attente, et ne la reverrait jamais. Sauf si un
	 * rapprochement a bien eu lieu : les écritures retirées ne sont alors qu'une correction comptable,
	 * le rapprochement lui-même reste valable.
	 */
	public static function recalculateSuggestions(\Collection $cCashflow): void {

		foreach($cCashflow as $eCashflow) {

			$hasReconciliation = \bank\Reconciliation::model()->whereCashflow($eCashflow)->count() > 0;

			if($hasReconciliation === FALSE) {
				\bank\ReconciliationLib::resetForCashflow($eCashflow);
			}

		}

	}

	private static function deleteGroup(string $hash, ?string $newHash, \Collection $cOperationOriginByHash): void {

		// Mise à jour de tout ce qui désignait le groupe (sinon hash périmé → double-import au ré-import)
		self::replaceAccountingHash($hash, $newHash);

		LetteringLib::unletterByHashes([$hash]);

		// Mise à jour des cashflow liés
		$cCashflow = OperationCashflow::model()
			->select('cashflow')
			->whereHash($hash)
			->getCollection()
			->getColumnCollection('cashflow');

		if($cCashflow->notEmpty()) {
			\bank\Cashflow::model()
				->whereId('IN', $cCashflow->getIds())
				->update(['status' => \bank\Cashflow::WAITING]);
		}

		OperationCashflow::model()->whereHash($hash)->delete();
		OperationAssetLib::deleteByOperations($cOperationOriginByHash);
		\asset\ExpenseLib::deleteByOperations($cOperationOriginByHash);
		DeferralLib::deleteByOperations($cOperationOriginByHash);
		Operation::model()->whereHash($hash)->delete();

		self::recalculateSuggestions($cCashflow);

		// Si on a supprimé les à nouveau il faut vérifier s'il faut resynchroniser le statut hasOpeningBalance de l'exercice
		$eOperationOriginByHash = $cOperationOriginByHash->first();
		if(
			$eOperationOriginByHash and
			$eOperationOriginByHash['journalCode']->notEmpty() and
			$eOperationOriginByHash['journalCode']['isBilan'] and
			$eOperationOriginByHash['financialYear']['hasOpeningBalance'] and
			$eOperationOriginByHash['date'] === $eOperationOriginByHash['financialYear']['startDate']
		) {
			\financialYear\FinancialYearLib::recalculateHasOpeningBalance($eOperationOriginByHash['financialYear']);
		}

	}

	public static function delete(Operation $e): void {

		$e->expects(['id']);

		// Filet, doublon volontaire d'acceptDelete() : une écriture qui fonde la valeur d'une fiche ne se
		// supprime pas.
		if(OperationAssetLib::hasAcquisitionByOperations(new \Collection([$e]))) {
			throw new \Exception('Impossible to delete operation attached to an asset acquisition');
		}

		// Sans transaction ici : deleteByHash() ouvre la sienne, et refuse avant de l'ouvrir. Une transaction
		// ouverte autour resterait ouverte sur son refus.
		self::deleteByHash($e['hash']);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_DELETE, $e);

	}

	/**
	 * Une ligne d'un exercice clos ne change plus. Sans exercice ouvert, aucune ligne n'est donc à écrire,
	 * et la condition ne laisse rien passer, au lieu de laisser tout passer.
	 */
	private static function addOpenFinancialYearCondition(): OperationModel {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->empty()) {
			return Operation::model()->where('FALSE');
		}

		return Operation::model()->whereFinancialYear('IN', $cFinancialYear);

	}

	public static function countByCashflow(\bank\Cashflow $eCashflow): int {

		return OperationCashflow::model()
			->whereCashflow($eCashflow)
			->count();

	}

	public static function getForAttachQuery(\bank\Cashflow $eCashflow, \Search $search): \Collection {

		if($eCashflow->empty()) {
			return new \Collection();
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eCashflow['date']);

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		$selection = Operation::getSelection();

		if($search->get('thirdParty')->notEmpty()) {
			$selection['isThirdParty'] = new \Sql('IF(thirdParty = '.(int)$search->get('thirdParty')['id'].', 1, 0)', 'bool');
			$sort = ['isThirdParty' => SORT_DESC];
		} else {
			$selection['isThirdParty'] = new \Sql('0');
			$sort = ['isThirdParty' => SORT_DESC];
		}

		$hashes = self::getForAttachHashes($eFinancialYear);

		if($hashes === []) {
			return new \Collection();
		}

		// La recherche choisit la ligne qui représente un groupe, jamais le solde qui le rend candidat : posée
		// sur la requête des groupes, elle sommait les seules lignes trouvées et faisait proposer un groupe équilibré.
		$match = self::getTextMatch($search->get('query'));

		$excludedOperationIds = array_filter($search->get('excludedOperationIds'), fn($entry) => $entry);

		$excludedPrefix = array_filter($search->get('excludedPrefix'), fn($val) => $val);

		foreach($excludedPrefix as $prefix) {
			Operation::model()->whereAccountLabel('NOT LIKE', $prefix.'%');
		}

		return Operation::model()
			->select($selection)
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CLASS.'%')
			->whereHash('IN', $hashes)
			->whereId('NOT IN', $excludedOperationIds, if: count($excludedOperationIds) > 0)
			->where($match, if: $match !== NULL)
			->sort($sort + ['date' => SORT_DESC])
			->getCollection(index: 'hash'); // Pour ne conserver que 1 opération par hash

	}

	/**
	 * Les groupes de l'exercice qu'un rattachement peut encore solder : ceux dont les débits ne valent pas les crédits.
	 * Le groupe d'une ligne de cahier de caisse n'en est pas : au livre des recettes, le cahier écrit une vente sans
	 * contrepartie, et c'est lui qui la solde.
	 */
	private static function getForAttachHashes(\financialYear\FinancialYear $eFinancialYear, ?int $limit = NULL): array {

		$mCash = \cash\Cash::model()->where('s1.accountingHash', new \Sql('m1.hash'));

		return Operation::model()
			->select([
				'hash',
				'debit' => new \Sql('SUM(IF(type = "debit", amount, 0))'),
				'credit' => new \Sql('SUM(IF(type = "credit", amount, 0))'),
			])
			->whereFinancialYear($eFinancialYear)
			->where('NOT '.$mCash->existsSql())
			->group('hash')
			->having('ABS(debit) != ABS(credit)')
			->getCollection(0, $limit)
			->getColumn('hash');

	}

	/**
	 * Pose sur chaque exercice si « Rattacher des écritures existantes » s'y propose : jamais sur un exercice fermé
	 * à la saisie ni à l'engagement, qui refuse le rattachement, toujours au livre des recettes, où une recette ou une
	 * dépense se saisit sans contrepartie puis se rattache, et en comptabilité quand un groupe reste à solder.
	 */
	public static function fillForAttach(\Collection $cFinancialYear): void {

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear->acceptAdd() === FALSE or $eFinancialYear->isAccrualEnabled()) {
				$eFinancialYear['hasOperationForAttach'] = FALSE;
			} else if($eFinancialYear->isCashReceipts()) {
				$eFinancialYear['hasOperationForAttach'] = TRUE;
			} else {
				$eFinancialYear['hasOperationForAttach'] = (self::getForAttachHashes($eFinancialYear, 1) !== []);
			}

		}

	}

	/**
	 * Les écritures de charge ou de produit de l'exercice qu'une charge ou un produit constaté
	 * d'avance peut étaler, pour l'autocomplétion du point de clôture : une par ligne, et non une par
	 * groupe, c'est la ligne qui porte le compte et le montant à reporter. Une ligne qui porte déjà un
	 * report s'écarte par anti-jointure. La classe est celle de la famille du report : une charge
	 * constatée d'avance s'étale sur une écriture de charge, un produit sur une écriture de produit.
	 * Une écriture que la clôture a passée elle-même ne s'étale pas : l'ouverture la contre-passe
	 * déjà en entier.
	 */
	public static function getForDeferral(string $query, \financialYear\FinancialYear $eFinancialYear, string $accountClass): \Collection {

		$match = self::getTextMatch($query);

		return Operation::model()
			->select(Operation::getSelection())
			->whereAccountLabel('LIKE', $accountClass.'%')
			->join(Deferral::model(), 'm1.id = m2.operation', 'LEFT')
			->where('m2.id IS NULL')
			->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_RECONCILIATION)
			->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_ACCRUAL)
			->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_DEFERRAL)
			->where($match, if: $match !== NULL)
			// Qualifiée : le report joint porte aussi son exercice
			->where('m1.financialYear', $eFinancialYear['id'])
			->sort(['date' => SORT_DESC, 'm1.id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les mots d'une recherche, cherchés dans le compte, le libellé et la pièce par l'index plein texte, chacun
	 * au milieu d'un mot : les opérateurs du mode booléen sont retirés de la saisie, qui ne les tape pas exprès.
	 */
	public static function getTextMatch(string $query): ?string {

		$words = array_filter(preg_split('/\s+/', trim(preg_replace('/[+\-><\(\)~*\"@%]+/', ' ', $query))));

		if($words === []) {
			return NULL;
		}

		$keywords = array_map(fn(string $word) => '*'.$word.'*', $words);

		return 'MATCH(m1.accountLabel, m1.description, m1.document) AGAINST ('.Operation::model()->format(implode(' ', $keywords)).' IN BOOLEAN MODE) > 0';

	}

	/* Récupère la liste des opérations à rattacher à une opération bancaire.
	 * - toutes les opérations (via le hash)
	 * Il n'y a pas de filtre sur le fait que les opérations soient déjà rattachées à une opération bancaire
	 * (exemple d'une écriture réglée en plusieurs paiements différents)
	 * En revanche les contreparties de banque nées d'un rattachement précédent sont écartées : elles portent
	 * le hash de l'écriture d'origine, mais appartiennent à l'opération bancaire qui les a fait naître.
	 * Sans ce filtre, chaque nouveau rattachement réembarque celles des rattachements précédents et les relie
	 * en plus à l'opération bancaire courante.
	 * Une contrepartie se reconnaît au compte de l'opération bancaire qui l'a fait naître, et non à la seule
	 * classe 512 : un virement entre deux comptes bancaires de la structure porte une ligne 512 saisie, qui
	 * appartient à l'écriture et doit suivre chaque rattachement.
	 */
	public static function getOperationsForAttach(array $operationIds): \Collection {

		return self::getMovedByAttach(self::getGroupsForAttach($operationIds));

	}

	/**
	 * Les groupes entiers des écritures choisies, contreparties de banque comprises : ce que validateAttach() juge.
	 */
	public static function getGroupsForAttach(array $operationIds): \Collection {

		$hashes = Operation::model()
			->select('hash')
			->whereId('IN', $operationIds)
			->getCollection()
			->getColumn('hash');

		return self::getByHashes($hashes);

	}

	/**
	 * Les lignes qu'un rattachement déplace : toutes, sauf les contreparties de banque des rattachements précédents.
	 */
	private static function getMovedByAttach(\Collection $cOperationGroup): \Collection {

		return $cOperationGroup->find(fn($eOperation) => self::isBankCounterpart($eOperation) === FALSE);

	}

	private static function isBankCounterpart(Operation $eOperation): bool {

		return $eOperation['cOperationCashflow']->contains(function(OperationCashflow $eOperationCashflow) use ($eOperation) {

			$eBankAccount = $eOperationCashflow['cashflow']['account'];

			return (
				$eBankAccount->notEmpty() and
				$eBankAccount['accountNumber'] !== NULL and
				\account\AccountLabelLib::pad($eBankAccount['accountNumber']) === $eOperation['accountLabel']
			);

		});

	}

	/* Montant qu'il reste à rattacher à des opérations bancaires sur un groupe d'écritures : le solde de la
	 * pièce, contreparties de banque des rattachements précédents comprises. Le signe est celui du relevé
	 * bancaire (un débit en comptabilité est une sortie de banque), pour être comparable au montant d'une
	 * opération bancaire.
	 */
	public static function getAmountLeftToAttach(\Collection $cOperation): float {

		if($cOperation->empty()) {
			return 0.0;
		}

		$cOperationHash = self::getByHashes(array_unique($cOperation->getColumn('hash')));

		return self::getBalance($cOperationHash);

	}

	/**
	 * Crédit moins débit, arrondi au centime : le solde d'un groupe, lu avant comme après sa réécriture.
	 */
	private static function getBalance(\Collection $cOperationGroup): float {

		return round($cOperationGroup->sum(fn($eOperation) => $eOperation['type'] === Operation::CREDIT ? $eOperation['amount'] : -1 * $eOperation['amount']), 2);

	}

	/**
	 * L'écart d'un groupe tel que getUnbalancedHashes() l'annonce : nul pour des à-nouveaux et pour un groupe
	 * tenu tout entier dans un journal de bilan. La saisie se refuse sur ce même écart, pour qu'un groupe
	 * accepté ne ressorte jamais parmi les déséquilibrés, et qu'un groupe refusé soit un groupe que le livre journal y aurait compté.
	 */
	private static function getSignaledGap(\Collection $cOperationGroup, float $balance): float {

		if(
			$cOperationGroup->empty() or
			str_ends_with($cOperationGroup->first()['hash'], JournalSetting::HASH_LETTER_RETAINED) or
			self::isHeldInBilan($cOperationGroup)
		) {
			return 0.0;
		}

		return $balance;

	}

	/**
	 * Une ligne sans journal compte hors bilan, comme dans getUnbalancedHashes(), qui ne tolère rien quand la
	 * structure n'a aucun journal de bilan.
	 */
	private static function isHeldInBilan(\Collection $cOperationGroup): bool {

		$cJournalCodeBilan = JournalCodeLib::getForBilan();

		if($cOperationGroup->empty() or $cJournalCodeBilan->empty()) {
			return FALSE;
		}

		return $cOperationGroup->contains(fn(Operation $eOperation) => (
			$eOperation['journalCode']->empty() or
			$cJournalCodeBilan->offsetExists($eOperation['journalCode']['id']) === FALSE
		)) === FALSE;

	}

	/**
	 * Un rattachement n'écrit que la contrepartie de banque de chaque opération bancaire, et en comptabilité il ne
	 * laisse pas les groupes plus déséquilibrés qu'il ne les a trouvés : la règle et l'écart de la saisie au livre
	 * journal (prepareOperations()), jugés sur tout le geste, quel que soit le nombre d'opérations bancaires. Le livre
	 * des recettes rattache une recette ou une dépense saisie sans contrepartie, il n'est pas jugé.
	 *
	 * Le jugement se lit avant la transaction du rattachement, sans verrou sur les écritures : deux gestes simultanés
	 * sur le même groupe ne laissent au pire qu'un groupe déséquilibré, que le livre journal annonce et que la clôture
	 * bloque (décidé le 2026-11-10).
	 *
	 * Le premier groupe passe entier sous le hash rattaché ; des autres ne suivent que les lignes choisies, et leurs
	 * contreparties de banque restent sous leur hash (attachOperationsToCashflow()). L'écart avant est donc la somme
	 * des écarts de chaque groupe choisi, et l'écart après celle du groupe rattaché et de ce qui reste sous les autres.
	 *
	 * Un à-nouveau repris de la clôture ne se rattache pas : le rattachement change la lettre qui le fige, la date de
	 * règlement et le tiers de toute l'ouverture, qui est le bilan de clôture du précédent (PCG, art. 112-2). Son
	 * règlement est une écriture de l'exercice.
	 */
	public static function validateAttach(\Collection $cCashflow, \Collection $cOperationGroup): void {

		$eOperationCash = self::getAttachCash($cOperationGroup);

		if($eOperationCash->notEmpty()) {
			Operation::fail('attach.cash', [$eOperationCash['cash']]);
			return;
		}

		if(self::hasAttachOpening($cOperationGroup)) {
			Operation::fail('attach.opening');
			return;
		}

		$gaps = self::getAttachGaps($cCashflow, $cOperationGroup);

		if($gaps === NULL) {
			return;
		}

		[$gapBefore, $gapAfter] = $gaps;

		if($gapAfter > $gapBefore) {

			if($gapBefore === 0.0) {
				Operation::fail('attach.unbalanced', [$gapAfter]);
			} else {
				Operation::fail('attach.unbalancedIncreased', [$gapBefore, $gapAfter]);
			}

		}

	}

	/**
	 * Une écriture sur le compte de la banque d'une opération bancaire ne se rattache pas à cette opération : liée
	 * à elle, rien ne la distingue plus de la contrepartie que le rattachement pose, et le rattachement suivant d'un
	 * même groupe ne trouverait plus aucune écriture à déplacer.
	 *
	 * Un à-nouveau repris de la clôture porte souvent la banque : validateAttach() le refuse pour ce qu'il est, et
	 * demander un autre compte n'y changerait rien.
	 *
	 * @param \Collection $cOperation les écritures saisies ou choisies, contreparties de banque comprises
	 */
	public static function validateAttachBankAccount(\Collection $cCashflow, \Collection $cOperation): void {

		if(self::hasAttachOpening($cOperation)) {
			return;
		}

		self::validateBankAccount($cCashflow, self::getMovedByAttach($cOperation));

	}

	/**
	 * Le refus de validateAttachBankAccount(), sur des lignes qui ne portent encore aucune contrepartie de banque.
	 * Rend FALSE sur un refus.
	 *
	 * Un compte que porte aussi une autre banque active de la structure dit pourquoi l'utilisateur l'a choisi : il
	 * notait un virement entre ses banques, que le grand livre ne distingue pas tant qu'elles partagent un compte.
	 * Le refus nomme alors le 58, que la saisie depuis la banque accepte dans tous les régimes (PCG 1215-58).
	 */
	private static function validateBankAccount(\Collection $cCashflow, \Collection $cOperation): bool {

		$accountLabels = [];
		$cBankAccount = new \Collection();

		foreach($cCashflow as $eCashflow) {

			$eBankAccount = $eCashflow['account'];

			if($eBankAccount->notEmpty() and $eBankAccount['accountNumber'] !== NULL) {
				$accountLabels[] = \account\AccountLabelLib::pad($eBankAccount['accountNumber']);
				$cBankAccount[$eBankAccount['id']] = $eBankAccount;
			}

		}

		// Au livre, le 512 n'a aucune section : sur l'opération d'une banque qui a sa subdivision, une ligne saisie
		// en 512 ne compte rien au livre et double la contrepartie que la saisie ajoute
		$bankClassLabel = \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS);
		$refusesBankClass = ($accountLabels !== [] and in_array($bankClassLabel, $accountLabels, TRUE) === FALSE);

		$eOperationOnBank = $cOperation->find(fn(Operation $eOperation) => (
			in_array($eOperation['accountLabel'], $accountLabels, TRUE) or
			(
				$refusesBankClass and
				$eOperation['accountLabel'] === $bankClassLabel and
				$eOperation['financialYear']->isCashReceipts()
			)
		), limit: 1, default: new Operation());

		if($eOperationOnBank->empty()) {
			return TRUE;
		}

		$isShared = \bank\BankAccount::model()
			->select('accountNumber')
			->whereStatus(\bank\BankAccount::ACTIVE)
			->whereId('NOT IN', $cBankAccount->getIds())
			->getCollection()
			->contains(fn(\bank\BankAccount $eBankAccountOther) => (
				$eBankAccountOther['accountNumber'] !== NULL and
				\account\AccountLabelLib::pad($eBankAccountOther['accountNumber']) === $eOperationOnBank['accountLabel']
			));

		if($isShared) {
			Operation::fail('attach.bankAccountShared', [$eOperationOnBank['accountLabel'], \bank\BankAccountLib::acceptAccountNumber()]);
		} else {
			Operation::fail('attach.bankAccount', [$eOperationOnBank['accountLabel']]);
		}

		return FALSE;

	}

	/**
	 * Ce que validateAttach() répondra, pour le panneau qui calcule le rattachement avant de l'envoyer.
	 */
	public static function acceptAttach(\Collection $cCashflow, \Collection $cOperationGroup): bool {

		if(
			self::getAttachCash($cOperationGroup)->notEmpty() or
			self::hasAttachOpening($cOperationGroup)
		) {
			return FALSE;
		}

		$gaps = self::getAttachGaps($cCashflow, $cOperationGroup);

		return ($gaps === NULL or $gaps[1] <= $gaps[0]);

	}

	/**
	 * La première écriture des groupes qu'une ligne de cahier de caisse porte. Le cahier solde lui-même ses
	 * écritures : rattachée, une vente du cahier sortirait de son groupe pour celui de la banque, et la banque
	 * compterait une seconde fois ce que le cahier porte déjà.
	 */
	private static function getAttachCash(\Collection $cOperationGroup): Operation {

		return $cOperationGroup->find(fn(Operation $eOperation) => $eOperation['cash']->notEmpty())->first() ?? new Operation();

	}

	/**
	 * Les groupes portent-ils un à-nouveau repris de la clôture ? L'engagement n'est pas jugé ici : il ferme tout
	 * rattachement (`CashflowLib::attach()`).
	 */
	private static function hasAttachOpening(\Collection $cOperationGroup): bool {

		return $cOperationGroup->contains(fn(Operation $eOperation) => $eOperation->isCarriedFromClosing() and $eOperation->acceptCashflowLinkEdit());

	}

	/**
	 * L'écart des groupes avant et après le rattachement, ou NULL quand le rattachement n'est pas jugé. Les groupes
	 * et les opérations bancaires sont ceux que la page a lus : le panneau calcule à chaque écriture ajoutée ou
	 * retirée, et relire ici chaque groupe coûtait une vingtaine de requêtes par groupe (décidé le 2026-11-10).
	 *
	 * @param \Collection $cOperationGroup les lignes entières des groupes choisis, contreparties de banque comprises
	 * @return float[]|null [avant, après]
	 */
	private static function getAttachGaps(\Collection $cCashflow, \Collection $cOperationGroup): ?array {

		$cOperation = self::getMovedByAttach($cOperationGroup);

		if($cCashflow->empty() or $cOperation->empty()) {
			return NULL;
		}

		// Chaque écriture répond de son exercice : la première ne dispense pas les autres, que la page ne borne pas à un seul
		if($cOperation->contains(fn(Operation $eOperation) => $eOperation['financialYear']->isCashReceipts() === FALSE) === FALSE) {
			return NULL;
		}

		// Par les ids et non par les clés, que la page n'indexe pas forcément ainsi. La ligne modèle est la première par
		// id, comme celle que attachOperationsToCashflow() lit (getByHashes()), quel que soit l'ordre de lecture des groupes
		$operationIds = $cOperation->getIds();
		$operationIdModel = min($operationIds);
		$eOperationModel = $cOperation->find(fn(Operation $eOperation) => $eOperation['id'] === $operationIdModel)->first();

		// Le hash que le rattachement posera, qu'on n'écrit pas : seule sa lettre compte pour l'écart
		$hashAttached = str_ends_with($eOperationModel['hash'], JournalSetting::HASH_LETTER_ATTACH) ? $eOperationModel['hash'] : self::generateHash(JournalSetting::HASH_LETTER_ATTACH);

		$gapBefore = 0.0;
		$gapAfter = 0.0;
		$cOperationAttached = new \Collection();

		foreach(array_unique($cOperation->getColumn('hash')) as $hash) {

			$cOperationHash = $cOperationGroup->find(fn(Operation $eOperation) => $eOperation['hash'] === $hash);
			$gapBefore += abs(self::getSignaledGap($cOperationHash, self::getBalance($cOperationHash)));

			if($hash === $eOperationModel['hash']) {
				$cOperationMoved = $cOperationHash;
			} else {

				$cOperationMoved = $cOperationHash->find(fn(Operation $eOperation) => in_array($eOperation['id'], $operationIds));
				$cOperationLeft = $cOperationHash->find(fn(Operation $eOperation) => in_array($eOperation['id'], $operationIds) === FALSE);

				$gapAfter += abs(self::getSignaledGap($cOperationLeft, self::getBalance($cOperationLeft)));

			}

			foreach($cOperationMoved as $eOperation) {

				$eOperationAttached = clone $eOperation;
				$eOperationAttached['hash'] = $hashAttached;

				$cOperationAttached->append($eOperationAttached);

			}

		}

		foreach($cCashflow as $eCashflow) {

			$eOperationBank = self::getBankLine($eCashflow, $eCashflow->getReconciliationMissing());
			$eOperationBank['hash'] = $hashAttached;
			$eOperationBank['journalCode'] = $eOperationModel['journalCode'];

			$cOperationAttached->append($eOperationBank);

		}

		$gapAfter += abs(self::getSignaledGap($cOperationAttached, self::getBalance($cOperationAttached)));

		return [round($gapBefore, 2), round($gapAfter, 2)];

	}

	/**
	 * La contrepartie de banque qu'un rattachement écrit pour une opération bancaire, dans le sens de l'opération,
	 * pour ce qui lui reste à rapprocher.
	 */
	private static function getBankLine(\bank\Cashflow $eCashflow, float $reconciliationMissing): Operation {

		return new Operation([
			'type' => ($eCashflow['amount'] > 0 ? Operation::DEBIT : Operation::CREDIT),
			'amount' => abs($reconciliationMissing),
		]);

	}

	public static function attachOperationsToCashflow(\bank\Cashflow $eCashflow, \Collection $cOperation, \thirdParty\ThirdParty $eThirdParty, bool $createBankOperation = TRUE): void {

		$eOperationModel = $cOperation->first();
		$hashes = array_unique($cOperation->getColumn('hash'));

		// Le groupe change de hash à son premier rattachement : la lettre finale dit d'où viennent les
		// écritures, et un groupe rattaché n'est plus une simple saisie. Les rattachements suivants
		// reprennent le hash existant, qui porte déjà la lettre.
		// Une pièce rattachée sans contrepartie garde sa lettre : sa ligne de banque est la sienne, la
		// dissociation la laisse donc en place (unlinkCashflow()), et la vérification, le retrait et le
		// rejeu d'un import FEC retrouvent ses pièces par leur lettre.
		$hash = $eOperationModel['hash'];

		if(str_ends_with($hash, JournalSetting::HASH_LETTER_ATTACH) === FALSE and $createBankOperation) {

			$hashAttach = self::generateHash(JournalSetting::HASH_LETTER_ATTACH);
			self::replaceHash($hash, $hashAttach);
			$hash = $hashAttach;

		}

		$update = [
			'updatedAt' => Operation::model()->now(),
			'paymentDate' => $eCashflow['date'],
		];

		// Sans contrepartie, le hash ne change pas
		if($createBankOperation) {
			$update['hash'] = $hash;
		}

		if($eThirdParty->notEmpty()) {
			$update['thirdParty'] = new \Sql('IF(thirdParty IS NULL, '.$eThirdParty['id'].', thirdParty)');
		}

		// Un lien sans contrepartie touche une écriture déjà passée, qui peut porter la date de validation
		// du fichier importé ou une date de règlement : la date de la banque ne s'écrit que sur une ligne
		// qui n'a ni l'une ni l'autre, et une ligne laissée telle quelle ne change pas du tout
		self::addOpenFinancialYearCondition()
			->select(array_keys($update))
			->whereId('IN', $cOperation->getIds())
			->whereValidatedAt(NULL, if: $createBankOperation === FALSE)
			->wherePaymentDate(NULL, if: $createBankOperation === FALSE)
			->update($update);

		// Create OperationCashflow entries
		$cOperationCashflow = new \Collection();

		foreach($cOperation as $eOperation) {

			$cOperationCashflow->append(new OperationCashflow([
				'operation' => $eOperation,
				'cashflow' => $eCashflow,
				'hash' => $hash,
			]));

		}

		if($createBankOperation) {

			// Create Bank line with the good third party
			$eOperationBank = OperationLib::createBankOperationFromCashflow($eCashflow, new Operation([
				'thirdParty' => $eThirdParty,
				'journalCode' => $eOperationModel['journalCode'],
				'documentDate' => $eOperationModel['documentDate'],
				'paymentMethod' => $eOperationModel['paymentMethod'],
				'financialYear' => $eOperationModel['financialYear'],
				'hash' => $hash,
			]), $eOperationModel['document']);

			$cOperationCashflow->append(new OperationCashflow(['operation' => $eOperationBank, 'cashflow' => $eCashflow, 'hash' => $hash]));

		}

		OperationCashflow::model()->insert($cOperationCashflow);

		// Le premier groupe a suivi par replaceHash(), sa marque avec lui ; les autres ont gardé leur hash
		foreach($hashes as $hashOrigin) {
			\proof\OperationMissingLib::moveToCashflow(($hashOrigin === $eOperationModel['hash']) ? $hash : $hashOrigin, $hash, $eCashflow);
		}

		// Enregistre les termes du libellé de banque pour améliorer les prédictions
		\thirdParty\ThirdPartyLib::learnFromCashflow($eCashflow, $eThirdParty);
	}

	/**
	 * La pièce porte déjà la ligne de banque de l'opération : sur le compte de la banque, au montant et dans le sens
	 * de la contrepartie qu'un rattachement écrirait.
	 */
	public static function carriesBankLine(\bank\Cashflow $eCashflow, \Collection $cOperation, float $reconciliationMissing): bool {

		if($reconciliationMissing === 0.0) {
			return FALSE;
		}

		$label = \account\AccountLabelLib::pad(\account\AccountLib::askByClass($eCashflow['account']['accountNumber'])['class']);
		$eOperationBank = self::getBankLine($eCashflow, $reconciliationMissing);

		$carried = $cOperation
			->find(fn(Operation $eOperation) => $eOperation['accountLabel'] === $label)
			->sum(fn(Operation $eOperation) => ($eOperation['type'] === Operation::DEBIT ? $eOperation['amount'] : -1 * $eOperation['amount']));

		return (round($carried ?? 0, 2) === round($eOperationBank['type'] === Operation::DEBIT ? $eOperationBank['amount'] : -1 * $eOperationBank['amount'], 2));

	}

	/**
	 * Une pièce rattachée qui a gardé la lettre d'une saisie ou d'un import FEC l'a été sans contrepartie
	 * (attachOperationsToCashflow()) : sa ligne de banque n'est pas celle du rattachement.
	 */
	private static function isLinkedWithoutCounterpart(string $hash): bool {

		return in_array(mb_substr($hash, -1), [JournalSetting::HASH_LETTER_WRITE, JournalSetting::HASH_LETTER_FEC_IMPORT], TRUE);

	}

	public static function createBankOperationFromCashflow(\bank\Cashflow $eCashflow, Operation $eOperation, ?string $document = NULL): Operation {

		$eAccountBank = \account\AccountLib::askByClass($eCashflow['account']['accountNumber']);
		$label = \account\AccountLabelLib::pad($eAccountBank['class']);

		$eThirdParty = $eOperation['thirdParty'] ?? new \thirdParty\ThirdParty();
		$eOperationBankLine = self::getBankLine($eCashflow, \bank\CashflowLib::getReconciliationMissing($eCashflow['id']));

		$values = [
			'date' => $eOperation['date'] ?? $eCashflow['date'],
			'account' => $eAccountBank['id'],
			'accountNumber' => $eAccountBank['class'],
			'accountLabel' => $label,
			'description' => $eCashflow->getMemo(),
			'document' => $document,
			'documentDate' => $eOperation['documentDate'] ?? NULL,
			'thirdParty' => $eThirdParty['id'] ?? NULL,
			'type' => $eOperationBankLine['type'],
			'amount' => $eOperationBankLine['amount'],
			'paymentDate' => $eOperation['paymentDate'] ?? $eCashflow['date'],
			'paymentMethod'=> $eOperation['paymentMethod']['id'] ?? NULL,
			'financialYear'=> $eOperation['financialYear']['id'],
			'journalCode'=> $eOperation['journalCode']['id'] ?? NULL,
			'hash'=> $eOperation['hash'],
		];

		$eOperationBank = new Operation();

		$fw = new \FailWatch();

		$eOperationBank->build([
			'financialYear', 'date', 'account', 'accountNumber', 'accountLabel', 'description', 'document', 'documentDate', 'type', 'amount',
			'operation', 'paymentDate', 'paymentMethod', 'hash', 'journalCode', 'thirdParty',
		], $values, new \PropertyList('create'));

		$fw->validate();

		// Le rattachement d'écritures à une opération bancaire (`attachOperationsToCashflow()`) ne donne pas de
		// survenance : la contrepartie est alors du jour où elle s'écrit
		$eOperationBank['occurredAt'] = $eOperation['occurredAt'] ?? $eOperationBank['date'];

		self::create($eOperationBank);

		return $eOperationBank;

	}

	/**
	 * $assetMode dit ce que le lien est, et n'a pas de valeur par défaut : le mode par défaut de la
	 * colonne valait ADD pour toutes les écritures créées ici, dotations comprises, ce qui les
	 * faisait déduire de la valeur brute de la fiche.
	 */
	public static function createFromValues(array $values, \bank\Cashflow $eCashflow = new \bank\Cashflow(), \asset\Asset $eAsset = new \asset\Asset(), ?string $assetMode = NULL): Operation {

		if($eAsset->notEmpty() and $assetMode === NULL) {
			throw new \NotExpectedAction('An asset was given without its attachment mode');
		}


		$eOperation = new Operation();

		$fw = new \FailWatch();

		$properties = [
			'financialYear', 'date', 'paymentDate',
			'accountNumber', 'accountLabel',
			'journalCode', 'hash',
			'operation', 'thirdParty',
			'description', 'type', 'amount',
			'document', 'documentDate',
			'vatRate', 'vatAccountNumber',
		];

		// Construite, une règle absente serait déduite du compte (Operation::properties()) : seul l'appelant qui la pose la fait construire.
		if(array_key_exists('vatRule', $values)) {
			$properties[] = 'vatRule';
		}

		$eOperation->build($properties, $values, new \PropertyList('create'));

		$fw->validate();

		self::create($eOperation);

		\financialYear\FinancialYearLib::setHasOpeningBalanceFromOperation($eOperation);

		if($eCashflow->notEmpty()) {

			$eOperationCashflow = new OperationCashflow([
				'operation' => $eOperation,
				'cashflow' => $eCashflow,
				'amount' => min($eOperation['amount'], abs($eCashflow['amount'])),
				'hash' => $eOperation['hash'],
			]);

			OperationCashflow::model()->insert($eOperationCashflow);

		}

		if($eAsset->notEmpty()) {

			$eOperationAsset = new OperationAsset([
				'operation' => $eOperation,
				'asset' => $eAsset,
				'amount' => $eOperation['amount'],
				'mode' => $assetMode,
			]);

			OperationAsset::model()->insert($eOperationAsset);

		}

		return $eOperation;

	}

	/* Les autres opérations bancaires qui règlent le même groupe d'écritures.
	 *
	 * Un groupe réglé en plusieurs fois est indivisible : chacune y a posé sa propre contrepartie de
	 * banque, et n'en retirer qu'une laisserait le groupe déséquilibré du montant des autres. Le
	 * détachement porte donc sur le groupe entier, et les rend toutes à l'attente.
	 */
	public static function getCashflowsForUnlink(\bank\Cashflow $eCashflow): \Collection {

		$cOperation = self::getOperationsForUnlink($eCashflow);

		if($cOperation->empty()) {
			return new \Collection();
		}

		$cOperationCashflow = OperationCashflow::model()
			->select(['cashflow'])
			->whereOperation('IN', $cOperation->getIds())
			->whereCashflow('!=', $eCashflow)
			->getCollection();

		return \bank\CashflowLib::getByIds($cOperationCashflow->getColumnCollection('cashflow')->getIds(), sort: ['date' => SORT_ASC], index: 'id');

	}

	/* Écritures qu'un détachement de cette opération bancaire fait disparaître : tout le groupe, y
	 * compris quand d'autres opérations bancaires y sont rattachées (cf. getCashflowsForUnlink()).
	 */
	public static function getOperationsForUnlink(\bank\Cashflow $eCashflow): \Collection {

		return self::getByHashes(array_unique($eCashflow->extractNotReconciliatedCashflowOperations()->getColumn('hash')));

	}

	/**
	 * Nombre d'écritures que compte le groupe de chaque opération bancaire.
	 *
	 * Le groupe entier, et non les seuls rattachements de l'opération bancaire : une charge réglée en
	 * plusieurs fois n'expose à chacune que sa contrepartie de banque, alors que c'est le groupe qu'un
	 * détachement emporte. Compté ici en une requête pour toute la page, la liste en affichant cent.
	 *
	 * @return array id d'opération bancaire => nombre d'écritures de son groupe
	 */
	public static function countGroupOperationsByCashflow(\Collection $cCashflow): array {

		$hashesByCashflow = [];

		foreach($cCashflow as $eCashflow) {

			$hashes = array_unique($eCashflow->extractNotReconciliatedCashflowOperations()->getColumn('hash'));

			if($hashes !== []) {
				$hashesByCashflow[$eCashflow['id']] = $hashes;
			}

		}

		if($hashesByCashflow === []) {
			return [];
		}

		$cOperation = Operation::model()
			->select(['hash', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereHash('IN', array_unique(array_merge(...array_values($hashesByCashflow))))
			->group('hash')
			->getCollection(NULL, NULL, 'hash');

		$counts = [];

		foreach($hashesByCashflow as $cashflowId => $hashes) {

			$counts[$cashflowId] = 0;

			foreach($hashes as $hash) {

				if($cOperation->offsetExists($hash)) {
					$counts[$cashflowId] += $cOperation[$hash]['count'];
				}

			}

		}

		return $counts;

	}

	public static function unlinkCashflow(\bank\Cashflow $eCashflow, string $action): void {

		$hashes = array_unique($eCashflow->extractNotReconciliatedCashflowOperations()->getColumn('hash'));

		$cOperation = self::getOperationsForUnlink($eCashflow);
		$cCashflowOther = self::getCashflowsForUnlink($eCashflow);

		if($action === 'dissociate' and $cOperation->contains(fn(Operation $eOperation) => $eOperation->acceptCashflowLinkEdit() === FALSE)) {
			throw new \NotExpectedAction('Cashflow #'.$eCashflow['id'].' cannot be dissociated on an accrual financial year');
		}

		// Dissocier retire la contrepartie de banque de chaque groupe : le geste touche les écritures autant
		// que les supprimer
		Operation::validateBatch($cOperation);

		// Avant la transaction : rien n'est écrit quand une fiche retient un groupe. deleteByHash() relit les
		// liens sous verrou avant de les effacer.
		if($action === 'delete') {
			self::validateAssetAcquisition($cOperation);
		}

		// Avant cancelAccounting(), qui délie le règlement de sa pièce : l'acompte ne se reconnaîtrait plus
		self::validateAdvanceTakeover($hashes);

		Operation::model()->beginTransaction();

		// Numérotée, une écriture tient sa place dans la séquence continue du FEC (LPF, art. A47 A-1) : en
		// retirer la contrepartie de banque la laisserait déséquilibrée sous son numéro. Lu sous verrou,
		// pour qu'un verrouillage validé entre-temps ne passe pas inaperçu
		if(self::isValidated($hashes, lock: TRUE)) {
			throw new \NotExpectedAction('Cashflow #'.$eCashflow['id'].' is linked to validated operations');
		}

		// Relu sous verrou, comme dans deleteByHash()
		if(\preaccounting\FecLib::getAdvanceTakeoverDocuments($hashes, lock: TRUE) !== []) {
			throw new \NotExpectedAction('Cashflow #'.$eCashflow['id'].' is linked to an advance taken over by its document');
		}

		// Dissociation cashflow et operation
		$cOperationIds = $cOperation->getIds();
		if($cOperationIds) {
			OperationCashflow::model()
				->or(
					fn() => $this->whereCashflow($eCashflow),
					fn() => $this->whereOperation('IN', $cOperationIds)
				)
				->delete();
		} else {
			OperationCashflow::model()
				->whereCashflow($eCashflow)
				->delete();
		}

		// Suppression du lien écritures - paiement (mais pas du rapprochement)
		foreach($hashes as $hash) {
			\payment\PaymentAccountingLib::cancelAccounting(\structure\Structure::getConnected(), $hash);
		}

		if($action === 'delete') {

			foreach($hashes as $hash) {
				self::deleteByHash($hash);
			}

		} else {

			$hashesDissociated = [];

			// Suppression de l'écriture sur le compte 512 (banque) (qui est créée automatiquement).
			//
			// Toute la classe 512 et non le seul 5121 : la contrepartie prend la classe du compte du
			// mouvement (createBankOperationFromCashflow()), et `BankAccount::accountNumber` n'exige
			// d'un compte de banque que d'être dans cette classe. Bornée à 5121, la suppression laissait
			// la contrepartie d'un compte ouvert ailleurs dans la classe, alors même que l'écran de
			// confirmation venait de la nommer parmi celles qui seraient supprimées.
			foreach($hashes as $hash) {

				if(self::isLinkedWithoutCounterpart($hash) === FALSE) {

					\journal\Operation::model()
						->whereHash($hash)
						->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
						->delete();

				}

				// On affecte 1 hash à tout le nouveau groupe d'opérations : plus rattaché, il redevient
				// une saisie ordinaire.
				$hashNew = self::generateHash(JournalSetting::HASH_LETTER_WRITE);
				self::replaceHash($hash, $hashNew);
				$hashesDissociated[] = $hashNew;

			}

			\proof\CashflowLib::attachDissociated($eCashflow, $hashesDissociated);

		}

		\bank\Cashflow::model()->update($eCashflow, ['status' => \bank\Cashflow::WAITING]);

		foreach($cCashflowOther as $eCashflowOther) {
			\bank\Cashflow::model()->update($eCashflowOther, ['status' => \bank\Cashflow::WAITING]);
		}

		// Les liens sont effacés avant deleteByHash(), qui ne trouve donc plus d'opération à recalculer
		self::recalculateSuggestions(new \Collection([$eCashflow])->mergeCollection($cCashflowOther));

		Operation::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASHFLOW_UNLINK, ['cashflow' => $eCashflow, 'action' => $action]);

		// Les autres opérations bancaires du groupe perdent leur rattachement par ricochet : sans leur
		// propre trace, le journal des événements laisserait leur retour en attente inexpliqué.
		foreach($cCashflowOther as $eCashflowOther) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASHFLOW_UNLINK, ['cashflow' => $eCashflowOther, 'action' => $action]);
		}

	}

	public static function countByThirdParty(): \Collection {

		return Operation::model()
			->select(['count' => new \Sql('COUNT(*)', 'int'), 'thirdParty'])
			->group(['thirdParty'])
			->getCollection(NULL, NULL, ['thirdParty']);

	}

	public static function countGroupByThirdParty(array $financialYearIds): \Collection {

		return Operation::model()
			->select(['financialYear', 'count' => new \Sql('COUNT(*)', 'int'), 'thirdParty'])
			->whereFinancialYear('IN', $financialYearIds)
			->group(['thirdParty', 'financialYear'])
			->getCollection(NULL, NULL, ['thirdParty', 'financialYear']);

	}

	public static function getDescriptions(string $accountLabel, \thirdParty\ThirdParty $eThirdParty): array {

		return Operation::model()
			->select(['description', 'count' => new \Sql('COUNT(*)')])
			->whereThirdParty($eThirdParty, if: $eThirdParty and $eThirdParty->notEmpty())
			->whereAccountLabel($accountLabel, if: $accountLabel)
			// Exclusion banque et TVA qui sont générés automatiquement
			->where('accountLabel NOT LIKE "'.\account\AccountSetting::BANK_ACCOUNT_CLASS.'%"')
			->where('accountLabel NOT LIKE "'.\account\AccountSetting::VAT_CLASS.'%"')
			->group('description')
			->sort(['count' => SORT_DESC])
			->having('count > 2')
			->getCollection()
			->getColumn('description');

	}

	public static function getLabels(string $query, \thirdParty\ThirdParty $eThirdParty, ?string $accountNumber): array {

		$labels = Operation::model()
			->select(['accountLabel' => new \Sql('DISTINCT(accountLabel)')])
			->whereThirdParty($eThirdParty, if: $eThirdParty->notEmpty())
			->whereAccountNumber($accountNumber, if: $accountNumber !== NULL)
			->whereAccountLabel('LIKE', $query.'%', if: $query !== '')
			// Les comptes de 8 et les numéros des fiches de tiers ; les comptes d'autres longueurs viennent des
			// FEC de cabinet repris, et la saisie ne les propose pas.
			->or(
				fn() => $this->where('LENGTH(accountLabel) = '.\account\AccountLabelLib::ACCOUNT_LABEL_SIZE),
				fn() => $this->whereAccountLabel('IN', new \thirdParty\ThirdPartyModel()->select('supplierAccountNumber')->getSql()),
				fn() => $this->whereAccountLabel('IN', new \thirdParty\ThirdPartyModel()->select('customerAccountNumber')->getSql()),
			)
			->sort(['accountLabel' => SORT_ASC])
			->getCollection()
			->getColumn('accountLabel');

		return $labels;

	}

	public static function countByAccounts(array $financialYearIds): \Collection {

		return Operation::model()
			->select(['financialYear', 'accountNumber', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereFinancialYear('IN', $financialYearIds)
			->group(['accountNumber', 'financialYear'])
			->getCollection(index: ['accountNumber', 'financialYear']);

	}

	/**
	 * Une ligne de ces groupes porte-t-elle un numéro de validation ? Rend faux pour une liste vide comme pour un
	 * hash NULL, ce qui laisse passer un point qui n'a encore rien écrit.
	 *
	 * $lock pour la garde relue dans la transaction qui supprime : sous REPEATABLE READ, une lecture simple rend
	 * l'instantané, alors que le DELETE frappe la dernière version validée.
	 */
	public static function isValidated(array $hashes, bool $lock = FALSE): bool {

		$mOperation = Operation::model()
			->whereHash('IN', $hashes)
			->whereNumber('!=', NULL);

		if($lock) {
			$mOperation->option('for-update');
		}

		return $mOperation->exists();

	}

	/**
	 * Une écriture de l'exercice porte-t-elle déjà l'un de ces numéros ? Rend faux pour une liste vide.
	 *
	 * $lock pour la numérotation, comme getLastValidationNumber().
	 */
	public static function hasNumbers(\financialYear\FinancialYear $eFinancialYear, array $numbers, bool $lock = FALSE): bool {

		if($numbers === []) {
			return FALSE;
		}

		$mOperation = Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereNumber('IN', $numbers);

		if($lock) {
			$mOperation->option('for-update');
		}

		return $mOperation->exists();

	}

	/**
	 * $lock pour la numérotation : sous REPEATABLE READ, une lecture simple rend l'instantané de l'appelant, qui a pu
	 * lire les écritures avant d'attendre le verrou de l'exercice, et donc un numéro qu'une autre numérotation a
	 * déjà pris.
	 */
	public static function getLastValidationNumber(\financialYear\FinancialYear $eFinancialYear, bool $lock = FALSE): int {

		$mOperation = Operation::model()
			->select(['number' => new \Sql('MAX(number)')])
			->whereNumber('!=', NULL)
			->whereFinancialYear($eFinancialYear);

		if($lock) {
			$mOperation->option('for-update');
		}

		$eOperationLastValidation = $mOperation->get();

		if($eOperationLastValidation['number'] === NULL) {
			return 0;
		} else {
			return $eOperationLastValidation['number'];
		}

	}

	/**
	 * Numérote toutes les écritures non validées de l'exercice, à la clôture.
	 */
	public static function setNumbers(\financialYear\FinancialYear $eFinancialYear): void {
		self::lockWhere($eFinancialYear, fn(OperationModel $mOperation) => $mOperation, NULL);
	}

	/**
	 * Comptes de l'exploitant
	 */
	public static function getMembersAccountValue(\financialYear\FinancialYear $eFinancialYear): float {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'%')
			->get()['total'] ?? 0.0;

	}

	/**
	 * Les comptes d'attente non soldés, 470 à 473. Seules les opérations portées aux subdivisions 471 à 473
	 * « sont reclassées en fin d'exercice parmi les comptes figurant au modèle de bilan » (PCG, art. 1214-47).
	 * Les autres comptes transitoires du 47 gardent leur solde à la clôture : les différences d'évaluation
	 * (474 et 475) et de conversion (476 et 477) restent au bilan, et le mali de fusion du 4781 est comptabilisé par
	 * catégorie d'actif (PCG, art. 745-6), puis amorti ou rapporté au résultat comme l'actif auquel il est
	 * affecté (PCG, art. 745-7).
	 */
	public static function getWaitingAccountValues(\financialYear\FinancialYear $eFinancialYear): array {

		// Un solde par compte et non par classe : deux sous-comptes d'attente qui se compensent
		// doivent tout de même empêcher la clôture, chacun devant être soldé pour lui-même.
		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::WAITING_ACCOUNT_CLASSES))
			->group('accountLabel')
			->having('total != 0.0')
			->getCollection(NULL, NULL, 'accountLabel')
			->getArrayCopy();

	}

	/**
	 * Les débiteurs et créditeurs divers non soldés, un solde par sous-compte, à-nouveaux compris.
	 *
	 * Chaque compte porte aussi le nombre de ses écritures de l'exercice hors à-nouveaux : un 46 qui
	 * n'a rien reçu depuis l'ouverture traîne souvent un oubli d'un exercice précédent. Un à-nouveau
	 * importé d'un autre logiciel ne porte pas toujours `isOpening`, mais il est daté du premier jour,
	 * comme tous ceux que l'ouverture écrit : la date l'écarte aussi.
	 */
	public static function getOtherThirdPartyValues(\financialYear\FinancialYear $eFinancialYear): array {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", amount, -amount))', 'float'),
				'operations' => new \Sql('SUM(isOpening = 0 AND date > "'.$eFinancialYear['startDate'].'")', 'int'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::OTHER_THIRD_PARTY_CLASS.'%')
			->group('accountLabel')
			->having('total != 0.0')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection(NULL, NULL, 'accountLabel')
			->getArrayCopy();

	}

	/**
	 * La TVA déductible rattachée aux écritures de ces comptes de charge, par compte de charge et par
	 * compte de TVA : [compte de charge => [compte de TVA => montant]], débit moins crédit.
	 *
	 * C'est la TVA que la structure a vraiment déduite sur chaque charge, coefficient de déduction et
	 * achats sans TVA compris, et non un taux appliqué au solde. Celle d'une autoliquidation s'écarte :
	 * elle est collectée autant que déduite, et la part privée n'y change rien.
	 */
	public static function getDeductibleVatByCharge(\financialYear\FinancialYear $eFinancialYear, array $classes): array {

		$cOperation = Operation::model()
			->select([
				'chargeLabel' => new \Sql('m2.accountLabel', 'string'),
				'vatLabel' => new \Sql('m1.accountLabel', 'string'),
				'total' => new \Sql('SUM(IF(m1.type = "'.Operation::DEBIT.'", m1.amount, -m1.amount))', 'float'),
			])
			->join(new OperationModel(), 'm1.operation = m2.id')
			->where('m1.financialYear', $eFinancialYear['id'])
			->where('m1.accountLabel', 'LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->where('m1.accountLabel', 'NOT LIKE', \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS.'%')
			->or(...array_map(
				fn($class) => fn() => $this->where('m2.accountLabel', 'LIKE', $class.'%'),
				$classes
			))
			->group(new \Sql('m2.accountLabel, m1.accountLabel'))
			->getCollection();

		$vat = [];

		foreach($cOperation as $eOperation) {
			$vat[$eOperation['chargeLabel']][$eOperation['vatLabel']] = round($eOperation['total'], 2);
		}

		return $vat;

	}

	/**
	 * La TVA rattachée aux écritures de chaque compte, sur les comptes de TVA de ce préfixe : [compte de
	 * l'écriture => montant], débit moins crédit. Un seul préfixe et un seul exercice par requête : la
	 * requête part des lignes de TVA, peu nombreuses, par l'index de l'exercice et du compte, puis lit
	 * chaque écriture mère par sa clé primaire.
	 */
	public static function getVatByAccount(\financialYear\FinancialYear $eFinancialYear, string $vatPrefix): array {

		return self::getVatByParent(
			Operation::model()->where('m1.financialYear', $eFinancialYear['id']),
			$vatPrefix
		);

	}

	/**
	 * La même TVA, sur les lignes de TVA datées entre deux jours inclus, à cheval sur plusieurs exercices s'il
	 * le faut, comme `getTotalsByAccountBetween()`. Les exercices qui recoupent la période bornent la lecture,
	 * comme dans `getTotalsByAccountAndMonthBetween()`, pour garder l'index `[financialYear, accountLabel]`.
	 */
	public static function getVatByAccountBetween(string $startDate, string $endDate, string $vatPrefix, \Collection $cFinancialYear): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		return self::getVatByParent(
			Operation::model()
				->where('m1.financialYear', 'IN', $cFinancialYear->getIds())
				->where('m1.date', 'BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate))),
			$vatPrefix
		);

	}

	/** La TVA par compte de l'écriture mère, sur les lignes de TVA que le model a déjà bornées. */
	private static function getVatByParent(OperationModel $mOperation, string $vatPrefix): array {

		$cOperation = $mOperation
			->select([
				'parentLabel' => new \Sql('m2.accountLabel', 'string'),
				'total' => new \Sql('SUM(IF(m1.type = "'.Operation::DEBIT.'", m1.amount, -m1.amount))', 'float'),
			])
			->join(new OperationModel(), 'm1.operation = m2.id')
			->where('m1.accountLabel', 'LIKE', $vatPrefix.'%')
			->group(new \Sql('m2.accountLabel'))
			->getCollection();

		$vat = [];

		foreach($cOperation as $eOperation) {
			$vat[$eOperation['parentLabel']] = round($eOperation['total'], 2);
		}

		return $vat;

	}

	/**
	 * Le résultat de l'exercice précédent encore en attente d'affectation.
	 *
	 * Se lit sur le solde des comptes de classe 12, jamais sur l'existence d'une ligne d'affectation
	 * enregistrée. C'est ce qui rend le contrôle juste pour tout le monde : les exercices ouverts
	 * avant que cet écran existe portent une affectation écrite d'office par OpeningLib, les imports
	 * FEC en portent une venue d'un autre logiciel, et certains l'ont passée à la main. Aucun n'a de
	 * ligne dans accountResultAllocation, et tous sont pourtant parfaitement affectés.
	 *
	 * Mesuré sur la copie de production : 367 exercices sur 373 ont leur compte 12 soldé.
	 *
	 * Un solde par compte plutôt qu'une somme : un 120 et un 129 qui se compensent ne s'annulent
	 * pas, chacun doit être soldé pour lui-même.
	 */
	public static function getUnallocatedResultValues(\financialYear\FinancialYear $eFinancialYear): array {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'))
			->group('accountLabel')
			->having('total != 0.0')
			->getCollection(NULL, NULL, 'accountLabel')
			->getArrayCopy();

	}

	/**
	 * La répartition telle qu'elle a été écrite : ce que chaque compte a reçu du résultat.
	 *
	 * Pendant de getUnallocatedResultValues(), et lue à la même source pour la même raison : les
	 * écritures. Une affectation venue d'un import FEC, d'OpeningLib ou d'une saisie à la main n'a
	 * aucune ligne dans accountResultAllocation, et l'écran d'affectation ne saurait rien en montrer
	 * s'il ne lisait que cette table.
	 *
	 * Le sens seul distingue ce qui vide le compte 12 de ce qui l'a alimenté : le bilan d'ouverture
	 * crédite le compte de résultat d'un bénéfice, l'affectation le débite. Aucun marqueur ne peut
	 * remplacer cette lecture — le hash que pose ResultAllocationLib n'existe que sur les
	 * affectations passées depuis le produit.
	 *
	 * Le couple (hash, journalCode) et non le hash seul : un cabinet écrit couramment l'ouverture et
	 * l'affectation dans un même groupe, dont le solde sur le compte 12 est alors nul et qu'un
	 * regroupement par hash laisserait passer. Le journal les sépare, l'affectation ayant le sien.
	 * Mesuré le 31/08/2026 : une structure de dev est dans ce cas, une autre dans l'autre.
	 *
	 * Les parts sont positives quand le compte reçoit, quel que soit le signe du résultat : une
	 * perte se répartit au débit des mêmes comptes qu'un bénéfice au crédit.
	 */
	public static function getAllocatedResultValues(\financialYear\FinancialYear $eFinancialYear, float $result): array {

		if(round($result, 2) === 0.0) {
			return [];
		}

		$cOperationGroup = Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
				'hash',
				'journalCode'
			])
			->whereFinancialYear($eFinancialYear)
			->whereHash('!=', NULL)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'))
			->group(['hash', 'journalCode'])
			->having(($result >= 0) ? 'total < 0' : 'total > 0')
			->getCollection();

		if($cOperationGroup->empty()) {
			return [];
		}

		$keys = [];
		$hashes = [];

		foreach($cOperationGroup as $eOperationGroup) {
			$keys[$eOperationGroup['hash'].'/'.$eOperationGroup['journalCode']['id']] = TRUE;
			$hashes[$eOperationGroup['hash']] = TRUE;
		}

		// Les contreparties, sommées en PHP plutôt qu'en SQL : le filtre porte sur un couple, qu'une
		// clause SQL obligerait à écrire valeur par valeur dans la requête. Un groupe d'écritures
		// dépasse rarement la cinquantaine de lignes, le tri ne coûte rien.
		//
		// Pas de filtre sur les destinations autorisées : l'écran montre ce qui a été écrit, et un
		// cabinet qui a soldé le compte 12 sur un compte inattendu doit le voir plutôt que de le
		// perdre en route.
		$cOperation = Operation::model()
			->select(['accountLabel', 'type', 'amount', 'hash', 'journalCode'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('IN', array_keys($hashes))
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) != "'.\account\AccountSetting::RESULT_CLASS.'"'))
			->getCollection();

		$receiveType = ($result >= 0) ? Operation::CREDIT : Operation::DEBIT;

		$allocatedResult = [];

		foreach($cOperation as $eOperation) {

			if(array_key_exists($eOperation['hash'].'/'.$eOperation['journalCode']['id'], $keys) === FALSE) {
				continue;
			}

			$accountLabel = $eOperation['accountLabel'];

			$allocatedResult[$accountLabel] ??= ['accountLabel' => $accountLabel, 'total' => 0.0];

			$allocatedResult[$accountLabel]['total'] += ($eOperation['type'] === $receiveType)
				? $eOperation['amount']
				: -$eOperation['amount'];

		}

		// Un compte qui se compense en entier n'est pas une destination du résultat : il a servi de
		// passage. Même règle que le having de getUnallocatedResultValues().
		foreach($allocatedResult as $accountLabel => $allocated) {

			$total = round($allocated['total'], 2);

			if($total === 0.0) {
				unset($allocatedResult[$accountLabel]);
			} else {
				$allocatedResult[$accountLabel]['total'] = $total;
			}

		}

		return $allocatedResult;

	}

	/**
	 * Le compte de résultat a-t-il reçu quelque chose sur cet exercice ?
	 *
	 * Un compte 12 soldé et un compte 12 vide rendent la même mesure à getUnallocatedResultValues(),
	 * qui ne regarde que les soldes non nuls : « rien à affecter » et « déjà affecté » s'y
	 * confondent. La distinction compte pour l'écran d'affectation, qui annoncerait sans elle une
	 * affectation faite sur un exercice dont le bilan d'ouverture n'a jamais porté le résultat.
	 *
	 * Le cas est réel : sur la base de dev du 31/08/2026, une structure porte un exercice dont
	 * le précédent dégage 21 935,24 € et dont le compte 12 n'a jamais reçu la moindre écriture.
	 */
	public static function hasResultOperations(\financialYear\FinancialYear $eFinancialYear): bool {

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'))
			->exists();

	}

	/**
	 * La structure a-t-elle déjà écrit, sur n'importe quel exercice ? Ouvrir un exercice ne suffit
	 * pas à dire qu'elle tient sa comptabilité ici : tant qu'elle n'a rien écrit, les écrans hors de
	 * la comptabilité ne lui demandent pas de numéros de compte (décidé le 17/10).
	 */
	public static function hasOperations(): bool {
		return Operation::model()->exists();
	}

	/**
	 * L'exercice porte une opération intracommunautaire ou autoliquidée : sa base par la règle de TVA de
	 * l'écriture, sa taxe par les comptes 4452 et 445662, qui seuls la portent quand elle est saisie à la
	 * main, comme la déclaration les lit (vat\RawLib).
	 */
	public static function hasIntracom(\financialYear\FinancialYear $eFinancialYear): bool {

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereVatRule('IN', [Operation::VAT_0_INTRACOM, Operation::VAT_AUTO_LIQUIDATION]),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS.'%'),
			)
			->exists();

	}

	/**
	 * Le résultat que l'exercice a reçu de son ouverture, avant toute affectation.
	 *
	 * Lu sur les écritures du compte 12 qui ne sont pas l'affectation elle-même : le bilan
	 * d'ouverture, un import FEC ou une saisie à la main, pour un exercice dont le précédent n'est
	 * pas tenu dans le logiciel. Positif pour un bénéfice, négatif pour une perte, comme
	 * IncomeStatementLib::computeResult().
	 */
	public static function getOpeningResultValue(\financialYear\FinancialYear $eFinancialYear): float {

		$mOperation = Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'));

		$eOperation = self::applyNotResultAllocation($mOperation)->get();

		return round($eOperation['total'] ?? 0.0, 2);

	}

	/**
	 * Écarte les écritures que pose l'affectation du résultat (ResultAllocationLib), dont le hash
	 * finit par la lettre de l'affectation suivie de celle de l'à-nouveau : leur `…n` les ferait
	 * passer pour une ouverture. Une écriture sans hash n'est pas une affectation, et `NOT LIKE` seul
	 * l'écarterait aussi, un NULL ne satisfaisant aucune comparaison.
	 */
	public static function applyNotResultAllocation(OperationModel $mOperation): OperationModel {

		return $mOperation->or(
			fn() => $this->whereHash(NULL),
			fn() => $this->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_ALLOCATION.JournalSetting::HASH_LETTER_RETAINED),
		);

	}

	/**
	 * Le solde créditeur que l'ouverture porte sur chacune des racines demandées, sous-comptes
	 * compris, avant toute affectation du résultat : l'état des capitaux propres que l'assemblée a
	 * sous les yeux. Une racine sans écriture rend 0.
	 *
	 * @return array<int|string, float> le solde, crédit moins débit, par racine
	 */
	public static function getOpeningValuesByClass(\financialYear\FinancialYear $eFinancialYear, array $classes): array {

		$select = [];

		foreach($classes as $class) {
			// Un alias fait de chiffres deviendrait une clé entière, que select() lit comme un nom de propriété.
			$select['class'.$class] = new \Sql('COALESCE(SUM(IF(accountLabel LIKE '.Operation::model()->format($class.'%').', IF(type="debit", -amount, amount), 0)), 0)', 'float');
		}

		$mOperation = Operation::model()
			->select($select)
			->whereFinancialYear($eFinancialYear);

		$eOperation = self::applyNotResultAllocation(self::applyOpening($mOperation, $eFinancialYear))->get();

		$values = [];

		foreach($classes as $class) {
			$values[$class] = round($eOperation['class'.$class], 2);
		}

		return $values;

	}

	/**
	 * Virements internes
	 */
	public static function getInternalTransferAccountValues(\financialYear\FinancialYear $eFinancialYear): array {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS.'"'))
			->group('accountLabel')
			->having('total != 0.0')
			->getCollection(NULL, NULL, 'accountLabel')
			->getArrayCopy();

	}

	/**
	 * Comptes de stock : solde repris à l'ouverture et nombre d'écritures de l'exercice.
	 *
	 * L'inventaire est intermittent en France : les comptes de classe 3 ne bougent qu'à la clôture,
	 * où le stock de l'an dernier s'annule et celui de l'exercice s'enregistre. Un compte qui porte
	 * un à-nouveau et n'a rien reçu depuis est donc resté à la valeur de l'exercice précédent, et
	 * la balance n'en dit rien : elle reste équilibrée, l'à-nouveau ayant sa contrepartie.
	 *
	 * La dépréciation 39x est écartée : elle se traite par une reprise, pas par un inventaire.
	 *
	 * Tous les comptes sont rendus, y compris ceux qui ont bougé, pour que l'appelant sache
	 * distinguer « aucun stock figé » de « pas de stock du tout ».
	 */
	public static function getStockAccounts(\financialYear\FinancialYear $eFinancialYear): array {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(isOpening, IF(type="debit", -amount, amount), 0))', 'float'),
				'movements' => new \Sql('SUM(isOpening = 0)', 'int'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::STOCK_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::STOCK_DEPRECIATION_CLASS.'%')
			->group('accountLabel')
			->getCollection(NULL, NULL, 'accountLabel')
			->getArrayCopy();

	}

	/**
	 * Le solde de chaque compte de stock, hors groupes d'écritures désignés.
	 *
	 * ⚠️ La convention de signe est **l'inverse** de celle des méthodes voisines
	 * (getWaitingAccountValues, getInternalTransferAccountValues) : ici débit moins crédit, donc
	 * **positif pour un stock à l'actif**. C'est ce qu'attend l'écran d'inventaire, qui montre ce
	 * chiffre tel quel à côté de la valeur comptée — un stock affiché négatif y serait
	 * incompréhensible.
	 *
	 * $excludeHashes écarte les écritures que l'inventaire a lui-même produites : c'est le solde
	 * qu'elles doivent annuler qui nous intéresse, pas celui qu'elles ont déjà obtenu.
	 *
	 * @return array<string, float> Indexé par accountLabel
	 */
	public static function getStockBalances(\financialYear\FinancialYear $eFinancialYear, array $excludeHashes = []): array {

		$cOperation = Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", amount, -amount))', 'float'),
				'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::STOCK_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::STOCK_DEPRECIATION_CLASS.'%')
			->whereHash('NOT IN', $excludeHashes, if: $excludeHashes !== [])
			->group('accountLabel')
			->having('total != 0.0')
			->getCollection(NULL, NULL, 'accountLabel');

		$balances = [];

		foreach($cOperation as $accountLabel => $eOperation) {
			$balances[(string)$accountLabel] = $eOperation['total'];
		}

		return $balances;

	}

	public static function getForOpening(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Operation::model()
			->select([
				'total' => new \Sql('SUM(IF(type="debit", -amount, amount))', 'float'),
				'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
				'accountNumber', 'accountLabel'
			])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(accountLabel, 1, 1) NOT IN ("'.join('", "', [\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS]).'")'))
			->sort(['accountLabel' => SORT_ASC])
			->group(['accountNumber', 'accountLabel'])
			->having(new \Sql('ABS(total) > 0.0'))
			->getCollection();

	}

	public static function getThirdPartyForOpening(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Operation::model()
			->select(['id', 'accountNumber', 'accountLabel', 'thirdParty' => ['id', 'name'], 'date', 'description', 'document', 'documentDate', 'amount', 'type'])
			->whereFinancialYear($eFinancialYear)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->whereLetteredAt(NULL)
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function getHashes(\Collection $cOperation): array {

		return array_values(array_unique(array_filter($cOperation->getColumn('hash'))));

	}

	/**
	 * Les valeurs que toutes les écritures de la sélection partagent déjà, pour pré-remplir le
	 * formulaire de modification en masse.
	 *
	 * Sans ça, un champ laissé vide efface. Corriger le seul numéro de pièce d'un groupe effacerait
	 * la date de la pièce, que l'utilisateur n'a pas touchée et ne voit pas partir. Une propriété
	 * qui diverge d'une écriture à l'autre reste vide : il n'y a pas de valeur commune à proposer,
	 * et la remplir en imposerait une.
	 */
	public static function getCommonValues(\Collection $cOperation, array $properties): Operation {

		$eOperationFirst = $cOperation->first();

		$eOperationCommon = new Operation();

		foreach($properties as $property) {

			// Les valeurs se lisent écriture par écriture, et non par getColumn(), qui écarte les NULL
			// (isset() dans Collection::getRecursiveColumn()) : sur un groupe sans pièce comptable il
			// rendait un tableau vide, dont first() tire FALSE, et le champ s'ouvrait pré-rempli à 0.
			$valueCommon = $eOperationFirst[$property];

			foreach($cOperation as $eOperation) {

				$value = $eOperation[$property];

				$isCommon = ($valueCommon instanceof \Element and $value instanceof \Element)
					? $valueCommon->is($value)
					: $valueCommon === $value;

				if($isCommon === FALSE) {
					$valueCommon = NULL;
					break;
				}

			}

			$eOperationCommon[$property] = $valueCommon;

		}

		return $eOperationCommon;

	}

	/**
	 * Si les écritures d'une saisie portent des valeurs différentes pour l'une des propriétés. La
	 * saisie s'ouvre alors écriture par écriture : en saisie commune, la valeur de la première
	 * remplacerait les autres sans que personne la voie.
	 *
	 * Une valeur vide compte comme une valeur, puisque la saisie commune la remplirait aussi. Une
	 * propriété que l'écriture ne porte pas remplit son champ à vide, et compte donc comme vide :
	 * la méthode sert à toute écriture qu'un formulaire de saisie s'apprête à rendre, quel que soit
	 * ce qui l'a construite (trame, justificatif, rejeu d'une opération).
	 */
	public static function hasDivergentValues(\Collection $cOperation, array $properties): bool {

		foreach($properties as $property) {

			$values = [];

			foreach($cOperation as $eOperation) {

				$value = $eOperation[$property] ?? NULL;

				if($value instanceof \Element) {
					$values[] = $value->empty() ? NULL : $value['id'];
				} else {
					$values[] = ($value === '') ? NULL : $value;
				}

			}

			if(count(array_unique($values, SORT_REGULAR)) > 1) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Réordonne les écritures pour que celles d'un même groupe se suivent, et désigne la première
	 * de chaque groupe.
	 *
	 * Le tri SQL du journal ne porte que sur une colonne, la date le plus souvent (getAllForJournal),
	 * sans départage : deux groupes du même jour peuvent s'entrelacer, et le font dès qu'une
	 * modification a recréé un groupe avec de nouveaux identifiants. Le regroupement se fait donc
	 * ici, en conservant l'ordre d'apparition — chaque groupe se range à la place de sa première
	 * écriture, ce qui ne change rien au tri choisi par l'utilisateur.
	 *
	 * acceptBatch dit si le groupe se laisse modifier en masse. Il vaut pour tout le groupe et pas
	 * pour la seule écriture : une case ne s'affiche que si aucune écriture visible du groupe ne
	 * refuse l'écriture. Le contrôle est refait côté serveur sur le groupe complet, la pagination
	 * pouvant n'en montrer qu'une partie.
	 */
	/**
	 * Les mêmes écritures, sans la contrepartie de trésorerie des journaux d'achat et de vente.
	 *
	 * Le livre des recettes n'est pas une comptabilité en partie double : une recette ou une dépense
	 * s'y lit sur sa seule ligne de produit ou de charge, et la ligne de banque qui l'accompagne ne
	 * fait que répéter le même montant. Elle n'est d'ailleurs pas produite partout : la génération
	 * depuis le module de vente la saute déjà (`preaccounting\FecLib`), là où une écriture née d'une
	 * ligne bancaire la porte. Deux ventes identiques s'affichaient donc différemment selon qu'elles
	 * avaient été rapprochées ou non.
	 *
	 * Filtre d'affichage seulement : les lignes restent en base, et le journal de banque comme celui
	 * de caisse gardent les leurs, qui sont tout leur objet.
	 *
	 * Sert à l'onglet Général, au détail d'un groupe et à l'archive. Les sections du livre ne lisent
	 * pas la trésorerie (`CashReceiptsBookLib`).
	 */
	public static function withoutTreasuryLines(\Collection $cOperation, \financialYear\FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYear->isCashReceipts() === FALSE) {
			return $cOperation;
		}

		return $cOperation->find(function(Operation $eOperation) {

			$code = $eOperation['journalCode']['code'] ?? NULL;

			if(in_array($code, [JournalSetting::JOURNAL_CODE_BUY, JournalSetting::JOURNAL_CODE_SELL], TRUE) === FALSE) {
				return TRUE;
			}

			return (str_starts_with((string)$eOperation['accountNumber'], (string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS) === FALSE);

		});

	}

	public static function groupByHash(\Collection $cOperation): \Collection {

		$groups = [];

		foreach($cOperation as $key => $eOperation) {
			$groups[$eOperation['hash'] ?? '#'.$eOperation['id']][$key] = $eOperation;
		}

		$cOperationGrouped = new \Collection();

		foreach($groups as $group) {

			$acceptBatch = TRUE;

			foreach($group as $eOperation) {
				$acceptBatch = ($acceptBatch and $eOperation->acceptWrite() and $eOperation->canWrite());
			}

			$isHashFirst = TRUE;

			foreach($group as $key => $eOperation) {

				$eOperation['isHashFirst'] = $isHashFirst;
				$eOperation['acceptBatch'] = $acceptBatch;
				$isHashFirst = FALSE;

				$cOperationGrouped[$key] = $eOperation;

			}

		}

		return $cOperationGrouped;

	}

	/**
	 * Modifie des propriétés sur des groupes d'écritures entiers, sans les détruire ni les recréer.
	 *
	 * Le chemin normal de modification, prepareOperations(), réécrit les lignes du groupe et recalcule
	 * ses écritures dérivées (TVA, contrepartie de banque), ou le recrée sous un nouveau hash quand
	 * acceptUpdateInPlace() le refuse : indispensable dès qu'un montant ou un compte bouge, hors de prix
	 * pour un libellé. Ici rien ne se recalcule et le hash ne change jamais, donc rien de ce qui le
	 * désigne de l'extérieur n'a à être réorienté (replaceAccountingHash) et les rattachements
	 * d'immobilisation restent en place.
	 */
	public static function updateByHash(\Collection $cOperation, array $properties, array $input): void {

		$hashes = self::getHashes($cOperation);

		if($hashes === []) {
			return;
		}

		$eOperation = new Operation();

		$fw = new \FailWatch();

		foreach($properties as $property) {

			// Vider la pièce comptable ou le tiers est un choix légitime, que build() refuserait :
			// il ne sait pas distinguer « pas de valeur » d'une valeur vide invalide. Le journal, à
			// l'inverse, se refuse ici : build() accepte son vide, que la fiche d'une écriture admet,
			// alors qu'une modification en masse n'a pas à retirer le journal de tout un groupe.
			if(($input[$property] ?? '') === '' and in_array($property, Operation::PROPERTIES_BATCH_EMPTIABLE)) {
				$eOperation[$property] = NULL;
			} else if(($input[$property] ?? '') === '' and $property === 'journalCode') {
				Operation::fail('journalCode.check');
			} else {
				$eOperation->build([$property], $input);
			}

		}

		$fw->validate();

		// Le compte d'un cahier ne reçoit de la saisie que le report à nouveau (`Operation::accountLabel.register`) :
		// sorti de son journal de bilan, il deviendrait la saisie que ce compte refuse
		if(
			in_array('journalCode', $properties, TRUE) and
			JournalCodeLib::getForBilan()->offsetExists($eOperation['journalCode']['id']) === FALSE and
			\cash\RegisterLib::getHoldersForEntries($cOperation->find(fn(Operation $eOperationGroup) => (
				$eOperationGroup['journalCode']->notEmpty() and
				$eOperationGroup['journalCode']['isBilan']
			))) !== []
		) {
			Operation::fail('journalCode.register');
		}

		$fw->validate();

		if(in_array('thirdParty', $properties)) {
			LetteringLib::unletterByHashes($hashes);
		}

		$eOperation['updatedAt'] = Operation::model()->now();

		Operation::model()
			->select([...$properties, 'updatedAt'])
			->whereHash('IN', $hashes)
			->update($eOperation);

		// Le tiers départage les propositions de justificatifs (R-16d) et le libellé porte leur référence
		// (R-V2a-6) ; les autres propriétés ne touchent ni le montant, ni la date, ni le sens d'un groupe.
		if(array_intersect($properties, ['thirdParty', 'description']) !== []) {
			\proof\MatchLib::push(\structure\Structure::getConnected());
		}

		foreach($properties as $property) {

			\securing\LogLib::createByValues(
				\securing\LogSetting::EVENT_OPERATION_UPDATE_COLLECTION,
				[
					'property' => $property,
					'value' => $eOperation[$property] instanceof \Element ? $eOperation[$property]['name'] ?? $eOperation[$property]['id'] : $eOperation[$property],
					'nOperation' => $cOperation->count(),
				]
			);

		}

	}

	public static function validateLockUntil(Operation $eOperation): void {

		$hasMissingDocument = Operation::model()
			->where(self::getMissingDocumentSql(\structure\Structure::getConnected()))
			->whereDate('<=', $eOperation['date'])
			->whereFinancialYear($eOperation['financialYear'])
			->exists();

		if($hasMissingDocument) {
			\Fail::log('Operation::validate.missingDocument');
		}

	}

	/**
	 * Les ventes rattrapées qu'une déclaration ne peut pas régulariser, et qui se déclarent par une rectificative de
	 * leur période (BOI-TVA-DECLA-20-20-20-10, § 240 et § 245) : l'écriture entière, dès qu'une de ses lignes de TVA
	 * collectée est datée dans l'un des intervalles, pour que ni sa base ni sa taxe ne restent dans le calcul. Les
	 * intervalles viennent de vat\VatLib::getRectificationRanges().
	 *
	 * @param array $ranges [['from' => 'Y-m-d', 'to' => 'Y-m-d'], …]
	 */
	private static function getVatRectificationSql(array $ranges, bool $isNeeded): \Sql {

		$pdo = Operation::model()->pdo();

		$collected = fn(string $alias): string => '('.$alias.'.vatRectifiedAt IS NULL AND '.$alias.'.accountLabel LIKE '.$pdo->quote(\account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%').' AND ('.implode(' OR ', array_map(
			fn(array $range): string => $alias.'.date BETWEEN '.$pdo->quote($range['from']).' AND '.$pdo->quote($range['to']),
			$ranges
		)).'))';

		$mOperationCollected = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->where($collected('s1'));

		// Une ligne sans pièce ne se regroupe avec aucune autre : elle se juge seule
		$sql = '('.$mOperationCollected->existsSql().' OR (m1.hash IS NULL AND '.$collected('m1').'))';

		return new \Sql($isNeeded ? $sql : 'NOT '.$sql);

	}

	/**
	 * Le jour où l'utilisateur dit avoir déclaré par une rectificative les ventes que la recherche retient, posé sur
	 * l'écriture entière.
	 */
	public static function markVatRectified(\Search $search): void {

		// Lues avant d'écrire : MySQL refuse un UPDATE dont une sous-requête lit la table qu'il écrit, ce que fait la
		// borne des ventes à rectifier (getVatRectificationSql())
		$hashes = array_filter(self::applySearch($search)
			->select('hash')
			->group('hash')
			->getColumn('hash'));

		$idsWithoutHash = self::applySearch($search)
			->select('id')
			->whereHash(NULL)
			->getColumn('id');

		Operation::model()->beginTransaction();

			// Écritures de masse sur les lignes des pièces retenues : un tableau de valeurs, pas un élément
			if($hashes !== []) {

				Operation::model()
					->whereVatRectifiedAt(NULL)
					->whereHash('IN', $hashes)
					->update(['vatRectifiedAt' => \Clock::date()]);

			}

			if($idsWithoutHash !== []) {

				Operation::model()
					->whereId('IN', $idsWithoutHash)
					->update(['vatRectifiedAt' => \Clock::date()]);

			}

		Operation::model()->commit();

	}

	/**
	 * Rattache à la déclaration de TVA les écritures que son calcul a prises, par pièce : une écriture prise emporte
	 * les autres lignes de son hash, pour qu'une pièce ne soit jamais déclarée à moitié. Rend les écritures que ce
	 * rattachement a écrites, et elles seules : une déclaration rouverte porte déjà celles de son dépôt, qu'un envoi
	 * rejeté ne doit pas libérer (R-101).
	 */
	public static function attachToVatDeclaration(\Search $search, \vat\Declaration $eDeclaration): array {

		// Lues avant d'écrire : MySQL refuse un UPDATE dont une sous-requête lit la table qu'il écrit, ce que fait la
		// borne des ventes à rectifier (getVatRectificationSql())
		$hashes = array_filter(self::applySearch($search)
			->select('hash')
			->group('hash')
			->getColumn('hash'));

		$idsWithoutHash = self::applySearch($search)
			->select('id')
			->whereHash(NULL)
			->getColumn('id');

		Operation::model()->beginTransaction();

			// Les lignes encore libres se relisent sous verrou : la liste rendue est exactement celle que l'écriture touche
			$ids = [];

			if($hashes !== []) {

				$ids = Operation::model()
					->select('id')
					->whereVatDeclaration(NULL)
					->whereHash('IN', $hashes)
					->option('for-update')
					->getColumn('id');

			}

			if($idsWithoutHash !== []) {

				$ids = array_merge($ids, Operation::model()
					->select('id')
					->whereVatDeclaration(NULL)
					->whereId('IN', $idsWithoutHash)
					->option('for-update')
					->getColumn('id'));

			}

			// Écriture de masse sur les lignes des pièces prises : un tableau de valeurs, pas un élément
			if($ids !== []) {

				Operation::model()
					->whereId('IN', $ids)
					->update(['vatDeclaration' => $eDeclaration['id']]);

			}

		Operation::model()->commit();

		return $ids;

	}

	/**
	 * Libère les écritures qu'un envoi rejeté avait rattachées à sa déclaration, encore à déposer : elles redeviennent
	 * modifiables (R-101). Celles d'un dépôt antérieur restent à la déclaration, d'où la liste et jamais la seule
	 * déclaration : une liste vide ne libère rien. Écriture de masse, donc un tableau de valeurs et non l'élément.
	 */
	public static function detachFromVatDeclaration(\vat\Declaration $eDeclaration, array $ids): void {

		if($ids === []) {
			return;
		}

		Operation::model()
			->whereVatDeclaration($eDeclaration)
			->whereId('IN', $ids)
			->update(['vatDeclaration' => NULL]);

	}

	/**
	 * Les écritures de liquidation appartiennent à la déclaration qu'elles soldent : datées du jour de la
	 * comptabilisation et non rattachées, la déclaration suivante les prendrait.
	 */
	public static function attachLiquidationToVatDeclaration(\Collection $cOperation, \vat\Declaration $eDeclaration): void {

		$hashes = array_values(array_unique($cOperation->getColumn('hash')));

		// Écriture de masse sur les lignes des pièces de liquidation : un tableau de valeurs, pas un élément
		if($hashes !== []) {

			Operation::model()
				->whereVatDeclaration(NULL)
				->whereHash('IN', $hashes)
				->update(['vatDeclaration' => $eDeclaration['id']]);

		}

	}

	public static function lockUntil(Operation $eOperation): int {

		return self::lockUntilDate($eOperation['financialYear'], $eOperation['date'], $eOperation['id']);

	}

	public static function lockUntilDate(\financialYear\FinancialYear $eFinancialYear, string $date, ?int $operationLastId): int {

		if($eFinancialYear->isCashReceipts()) {
			return 0;
		}

		$nOperation = self::lockWhere($eFinancialYear, fn(OperationModel $mOperation) => $mOperation->whereDate('<=', $date), $operationLastId);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK, ['financialYear' => $eFinancialYear, 'to' => $date]);

		return $nOperation;

	}

	/**
	 * Une écriture crédite-t-elle le compte de remboursement de TVA après cette date ? L'écriture de liquidation d'une
	 * demande de remboursement le débite (vat\VatLib::createOperations()), la réception du virement le crédite.
	 */
	public static function hasVatRefundAfter(string $date): bool {

		return Operation::model()
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_REIMBURSE_CLASS.'%')
			->whereType(Operation::CREDIT)
			->whereDate('>', $date)
			->exists();

	}

	/**
	 * Les exercices des écritures qu'une déclaration de TVA a prises, dont ceux d'avant sa période qui portent une
	 * écriture rattrapée.
	 */
	public static function getFinancialYearIdsByVatDeclaration(\vat\Declaration $eDeclaration): array {

		return Operation::model()
			->whereVatDeclaration($eDeclaration)
			->group('financialYear')
			->getColumn('financialYear')
			->getIds();

	}

	/**
	 * Valide les écritures de l'exercice qu'une déclaration de TVA vient de prendre, et elles seules : une
	 * écriture antérieure à la première déclaration, qu'aucune n'a prise, reste modifiable.
	 */
	public static function lockByVatDeclaration(\financialYear\FinancialYear $eFinancialYear, \vat\Declaration $eDeclaration): int {

		if($eFinancialYear->isCashReceipts()) {
			return 0;
		}

		$nOperation = self::lockWhere($eFinancialYear, fn(OperationModel $mOperation) => $mOperation->whereVatDeclaration($eDeclaration), NULL);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_LOCK, ['financialYear' => $eFinancialYear, 'to' => min($eDeclaration['to'], $eFinancialYear['endDate'])]);

		return $nOperation;

	}

	/**
	 * Numérote à la suite les écritures non validées de l'exercice que le filtre retient, pièce par pièce, dans
	 * l'ordre des dates. C'est le seul chemin qui numérote : la clôture, le verrouillage jusqu'à une date et celui
	 * d'une déclaration de TVA y passent tous.
	 *
	 * La ligne de l'exercice est verrouillée avant la lecture du dernier numéro, lui-même lu en lecture
	 * verrouillante : deux numérotations du même exercice s'attendent et ne prennent jamais le même numéro. Ce
	 * MAX(...) FOR UPDATE tient toutes les écritures de l'exercice jusqu'au commit : pendant une clôture, une
	 * modification de l'exercice attend la fin de la clôture.
	 */
	private static function lockWhere(\financialYear\FinancialYear $eFinancialYear, \Closure $filter, ?int $operationLastId): int {

		Operation::model()->beginTransaction();

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear)
				->getForUpdate();

			$numberFirst = self::getLastValidationNumber($eFinancialYear, lock: TRUE);

			$mOperation = Operation::model()
				->select('id', 'hash')
				->whereNumber(NULL)
				->whereFinancialYear($eFinancialYear);

			$filter($mOperation);

			$cOperation = $mOperation
				->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection();

			$hashes = [];
			foreach($cOperation as $eOperationToNumber) {

				$hashes[$eOperationToNumber['hash']] = TRUE;

				// On a atteint l'écriture demandée (nécessaire au cas où des écritures datent du même jour)
				if($operationLastId !== NULL and $operationLastId === $eOperationToNumber['id']) {
					break;
				}
			}

			$numberLast = self::numberHashes($eFinancialYear, array_keys($hashes), $numberFirst);

		Operation::model()->commit();

		return $numberLast - $numberFirst;

	}

	/**
	 * Donne à chaque groupe, dans l'ordre reçu, le numéro qui suit $number, et rend le dernier numéro attribué. Un
	 * groupe dont le hash a disparu depuis sa sélection (dissociation, suppression) ou qui a déjà son numéro ne
	 * touche aucune ligne, et ne consomme pas de numéro : la suite reste continue.
	 */
	private static function numberHashes(\financialYear\FinancialYear $eFinancialYear, array $hashes, int $number): int {

		foreach($hashes as $hash) {

			// Écriture de masse sur les lignes d'un groupe : un tableau de valeurs, pas un élément
			$affected = Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereHash($hash)
				->whereNumber(NULL)
				->update(['number' => $number + 1, 'validatedAt' => new \Sql('NOW()'), 'updatedAt' => new \Sql('NOW()')]);

			if($affected > 0) {
				$number++;
			}

		}

		return $number;

	}

	/**
	 * Retire le numéro et la date de validation des lignes importées d'un FEC que `$ids` désigne, hors à-nouveaux,
	 * pour `financialYear\RepriseLib::unvalidate()`. La ligne de l'exercice se verrouille d'abord, comme pour la
	 * numérotation (lockWhere()) : une numérotation qui démarre attend la fin du retrait, et ce qui le refuse se relit
	 * après ce verrou (`$refusals`), une validation ou un rattachement survenus depuis la lecture de l'appelant
	 * compris. Rien ne s'écrit si une raison tient ou si les lignes retrouvées sous ce verrou ne sont plus celles de `$ids`.
	 *
	 * `$trace` écrit la trace du retrait dans la même transaction : des numéros retirés ne restent jamais sans elle.
	 *
	 * @param \Closure $refusals rend les raisons qui ferment le retrait, [] si rien ne le ferme
	 * @param \Closure $trace écrit la trace du retrait, appelée après l'écriture et avant le commit
	 * @return array les raisons relues sous verrou, [] quand les lignes ont été rendues à la saisie
	 */
	public static function unvalidateImported(\financialYear\FinancialYear $eFinancialYear, array $ids, \Closure $refusals, \Closure $trace): array {

		$mOperation = fn() => Operation::model()
			->whereId('IN', $ids)
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.JournalSetting::HASH_LETTER_FEC_IMPORT)
			->whereIsOpening(FALSE)
			->whereNumber('!=', NULL)
			->whereVatDeclaration(NULL);

		Operation::model()->beginTransaction();

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear)
				->getForUpdate();

			// Lues avant toute écriture : un refus referme la transaction sans rien avoir à défaire
			$refused = $refusals();

			$found = $mOperation()
				->option('for-update')
				->count();

			if($found !== count($ids)) {
				$refused['changed'] = count($ids) - $found;
			}

			if($refused === []) {

				// Écriture de masse sur les lignes désignées : un tableau de valeurs, pas un élément
				$mOperation()->update(['number' => NULL, 'validatedAt' => NULL, 'updatedAt' => new \Sql('NOW()')]);

				$trace();

			}

		Operation::model()->commit();

		return $refused;

	}

	public static function getAssociateAccounts(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$cOperationDay = Operation::model()
			->select([
				'accountLabel',
				'accountNumber',
				'date',
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float')
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			->group(['accountLabel', 'accountNumber', 'date'])
			->whereFinancialYear($eFinancialYear)
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC])
			->getCollection();

		// Le solde se cumule jour par jour, à-nouveaux compris : un compte revenu à zéro ou au crédit à
		// la fin a pu être débiteur pendant l'année, et l'associé devait alors de l'argent à la structure.
		// Le solde le plus débiteur d'un mois compte le solde de la veille de sa première écriture, que
		// le compte a porté jusque-là, sauf si cette écriture tombe le premier jour du mois dans l'exercice :
		// la veille appartient alors au mois précédent, ou n'existe pas à l'ouverture. Les mois sans écriture
		// n'ont pas de clé : ClosingLib::getAssociateBars() leur reporte le mois précédent.
		//
		// Un compte par numéro à huit chiffres et non par compte du plan : le relevé que l'associé signe
		// porte sur son compte, et deux associés peuvent partager le même compte 4551 du plan.
		$cOperation = new \Collection();

		foreach($cOperationDay as $eOperationDay) {

			$accountLabel = $eOperationDay['accountLabel'];
			$month = substr($eOperationDay['date'], 0, 7);
			$monthFirstDay = max($month.'-01', $eFinancialYear['startDate']);

			if($cOperation->offsetExists($accountLabel) === FALSE) {
				$cOperation[$accountLabel] = new Operation([
					'accountLabel' => $accountLabel,
					'accountNumber' => $eOperationDay['accountNumber'],
					'amount' => 0.0,
					'debitMax' => 0.0,
					'debitMaxDate' => NULL,
					'debitMaxByMonth' => [],
					'endByMonth' => [],
				]);
			}

			$eOperation = $cOperation[$accountLabel];
			$balanceBefore = $eOperation['amount'];
			$eOperation['amount'] = round($eOperation['amount'] + $eOperationDay['amount'], 2);

			if($eOperation['amount'] > $eOperation['debitMax']) {
				$eOperation['debitMax'] = $eOperation['amount'];
				$eOperation['debitMaxDate'] = $eOperationDay['date'];
			}

			if(array_key_exists($month, $eOperation['debitMaxByMonth'])) {
				$eOperation['debitMaxByMonth'][$month] = max($eOperation['debitMaxByMonth'][$month], $eOperation['amount']);
			} else if($eOperationDay['date'] === $monthFirstDay) {
				$eOperation['debitMaxByMonth'][$month] = $eOperation['amount'];
			} else {
				$eOperation['debitMaxByMonth'][$month] = max($balanceBefore, $eOperation['amount']);
			}

			$eOperation['endByMonth'][$month] = $eOperation['amount'];

		}

		$cOperation = $cOperation->find(fn($e) => ($e['amount'] !== 0.0 or $e['debitMax'] > 0.0));

		$cAccount = \account\Account::model()
			->select(\account\Account::getSelection())
			->whereClass('IN', $cOperation->getColumn('accountNumber'))
			->whereFinancialYear($eFinancialYear)
			->getCollection(index: 'class');

		foreach($cOperation as $eOperation) {

			$eOperation['account'] = $cAccount->offsetGet($eOperation['accountNumber']);

		}

		return $cOperation;

	}

	/**
	 * Les écritures de l'exercice sur un compte et ses sous-comptes, à-nouveaux compris : un dépôt de
	 * garantie versé avant l'exercice ne se voit que par son report.
	 */
	public static function getByClass(\financialYear\FinancialYear $eFinancialYear, string $class): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', $class.'%')
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le nombre d'écritures et le solde, débit moins crédit, de chaque compte de l'exercice qui commence
	 * par l'une de ces classes. Un compte dont les écritures se compensent reste : ses écritures sont
	 * là, et c'est elles qu'on relit. Avec $maxDate, seules comptent les écritures datées jusqu'à ce
	 * jour, à-nouveaux compris : c'est le solde du compte à cette date.
	 *
	 * La part soumise à la TVA se lit sur le taux de l'écriture, posé avec sa ligne de TVA : ni la
	 * règle de TVA, qu'un import laisse vide ou que la saisie pose sans taux, ni le groupe, où une
	 * ligne sans TVA côtoie la TVA d'une autre ligne, ne le disent.
	 */
	public static function getTotalsByAccount(\financialYear\FinancialYear $eFinancialYear, array $classes, ?string $maxDate = NULL): \Collection {

		return Operation::model()
			->select([
				'accountLabel',
				'operations' => new \Sql('COUNT(*)', 'int'),
				'total' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, -amount))', 'float'),
				'operationsWithVat' => new \Sql('SUM(IF(vatRate > 0, 1, 0))', 'int'),
				'totalWithVat' => new \Sql('SUM(IF(vatRate > 0, IF(type = "'.Operation::DEBIT.'", amount, -amount), 0))', 'float'),
				'operationsWithoutVat' => new \Sql('SUM(IF(vatRate > 0, 0, 1))', 'int'),
				'totalWithoutVat' => new \Sql('SUM(IF(vatRate > 0, 0, IF(type = "'.Operation::DEBIT.'", amount, -amount)))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereDate('<=', $maxDate, if: $maxDate !== NULL)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				$classes
			))
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le solde, débit moins crédit, de chaque compte qui commence par l'une de ces classes, sur les
	 * écritures datées entre deux jours inclus, à cheval sur plusieurs exercices s'il le faut. Les
	 * à-nouveaux sont exclus : sur une période qui passe d'un exercice au suivant, ils reporteraient
	 * le solde que les écritures de l'exercice précédent viennent de compter.
	 */
	public static function getTotalsByAccountBetween(string $startDate, string $endDate, array $classes): \Collection {

		return Operation::model()
			->select([
				'accountLabel',
				'operations' => new \Sql('COUNT(*)', 'int'),
				'total' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				$classes
			))
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

	}

	/**
	 * L'ouverture et le mouvement, débit moins crédit, de chaque compte de l'exercice qui commence par
	 * l'une de ces classes : les à-nouveaux font l'ouverture, le reste le mouvement.
	 */
	public static function getOpeningAndMovementByAccount(\financialYear\FinancialYear $eFinancialYear, array $classes): \Collection {

		return Operation::model()
			->select([
				'accountLabel',
				'opening' => new \Sql('SUM(IF(isOpening = 1, IF(type = "'.Operation::DEBIT.'", amount, -amount), 0))', 'float'),
				'movement' => new \Sql('SUM(IF(isOpening = 0, IF(type = "'.Operation::DEBIT.'", amount, -amount), 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				$classes
			))
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le solde, débit moins crédit, de chaque compte de l'exercice qui commence par l'une de ces
	 * classes, mois par mois : [accountLabel => ['Y-m' => total]]. Un mois sans écriture n'a pas
	 * d'entrée.
	 */
	public static function getTotalsByAccountAndMonth(\financialYear\FinancialYear $eFinancialYear, array $classes): array {

		return self::getTotalsByMonth(
			Operation::model()->whereFinancialYear($eFinancialYear),
			$classes
		);

	}

	/**
	 * Le même solde mois par mois, sur les écritures datées entre deux jours inclus, à cheval sur
	 * plusieurs exercices s'il le faut, comme `getTotalsByAccountBetween()`. Les exercices qui recoupent
	 * la période bornent la lecture : ils ne changent rien au résultat, mais l'index
	 * `[financialYear, accountLabel]` ne sert qu'à une requête qui les nomme.
	 */
	public static function getTotalsByAccountAndMonthBetween(string $startDate, string $endDate, array $classes, \Collection $cFinancialYear): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		return self::getTotalsByMonth(
			Operation::model()
				->whereFinancialYear('IN', $cFinancialYear)
				->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate))),
			$classes
		);

	}

	/** Les soldes mois par mois des écritures que le model a déjà bornées, à-nouveaux exclus. */
	private static function getTotalsByMonth(OperationModel $mOperation, array $classes): array {

		$month = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = $mOperation
			->select([
				'accountLabel',
				'month' => $month,
				'total' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				$classes
			))
			// Deux appels à group() ne s'additionnent pas, le second écrase le premier
			->group(['accountLabel', $month])
			->getCollection();

		$totals = [];

		foreach($cOperation as $eOperation) {
			$totals[$eOperation['accountLabel']][$eOperation['month']] = round($eOperation['total'], 2);
		}

		ksort($totals, SORT_STRING);

		return $totals;

	}

	/**
	 * Les lignes de fournisseurs courants (401) au crédit dont l'écriture achète une immobilisation et
	 * dont la dette reste due à la clôture : ce que la structure doit encore pour elle se range au
	 * compte 404 (PCG art. 1214-40). Seule la ligne du fournisseur est à reprendre, c'est donc elle
	 * qui est rendue, portant `due`, la part de la ligne qui reste due.
	 *
	 * Le reste dû est le solde créditeur du 401 du tiers à la date de clôture, à-nouveaux compris,
	 * plafonné aux achats d'immobilisation du tiers : le lettrage ne dit rien d'un règlement saisi
	 * sans lettre. Une ligne sans tiers se juge sur le 401 sans tiers, compte par compte. Le 401 se
	 * lit seul, pour que le point se vide quand une écriture de reclassement le débite.
	 */
	public static function getAssetPurchasesOnSupplier(\financialYear\FinancialYear $eFinancialYear): \Collection {

		// Le groupe d'à-nouveaux porte sous un même hash les immobilisations reprises et, en
		// engagement, des fournisseurs repris hors à-nouveau : ce n'est pas un achat
		$mOperationAsset = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				\account\AccountSetting::ASSET_PURCHASE_CLASSES
			));

		$cOperation = Operation::model()
			->select(Operation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereType(Operation::CREDIT)
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.'%')
			->where($mOperationAsset->existsSql())
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cOperation->empty()) {
			return $cOperation;
		}

		$cOperationBalance = new OperationModel()
			->select([
				'accountLabel',
				'thirdParty',
				'balance' => new \Sql('SUM(IF(type = "'.Operation::CREDIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.'%')
			->group(['accountLabel', 'thirdParty'])
			->getCollection();

		$balances = [];

		foreach($cOperationBalance as $eOperationBalance) {

			$key = self::getAssetPurchaseKey($eOperationBalance);
			$balances[$key] = ($balances[$key] ?? 0.0) + $eOperationBalance['balance'];

		}

		$purchases = [];
		$operations = [];

		foreach($cOperation as $eOperation) {

			$key = self::getAssetPurchaseKey($eOperation);
			$purchases[$key] = ($purchases[$key] ?? 0.0) + $eOperation['amount'];
			$operations[] = $eOperation;

		}

		// Le reste dû se répartit des achats les plus récents aux plus anciens : un règlement solde d'abord
		// la plus ancienne dette, et la somme des parts ne dépasse jamais le reste
		$rests = [];

		foreach($purchases as $key => $purchase) {
			$rests[$key] = min($purchase, $balances[$key]);
		}

		foreach(array_reverse($operations) as $eOperation) {

			$key = self::getAssetPurchaseKey($eOperation);
			$due = round(max(0.0, min($eOperation['amount'], $rests[$key])), 2);

			$rests[$key] -= $due;
			$eOperation['due'] = $due;

		}

		return $cOperation->find(fn(Operation $eOperation) => $eOperation['due'] > 0.0);

	}

	/** Un tiers se juge sur son 401, une ligne sans tiers sur son compte exact. */
	private static function getAssetPurchaseKey(Operation $eOperation): string {

		return $eOperation['thirdParty']->empty() ? 'account-'.$eOperation['accountLabel'] : 'third-party-'.$eOperation['thirdParty']['id'];

	}

	/**
	 * Les apports et les prélèvements de l'exploitant (compte 108, PCG art. 1211-10) : par sens et par
	 * compte en face, le nombre d'écritures et la somme des lignes en face, hors TVA. Le sens se lit
	 * sur la ligne en face, débitée par un apport et créditée par un prélèvement, et c'est elle qu'on
	 * somme : une écriture qui porte le 108 sur deux lignes ne le compte ainsi qu'une fois.
	 *
	 * Le capital et le résultat (101, 12) n'entrent pas : le solde du 108 viré au capital à la
	 * clôture, ou un report du résultat, ne sont ni un apport ni un prélèvement.
	 */
	public static function getOwnerMovements(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$account = new \Sql('LEFT(accountLabel, IF(accountLabel LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%" OR accountLabel LIKE "'.\account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%", 2, 3))', 'string');

		return self::whereOwnerMovement($eFinancialYear)
			->select([
				'type',
				'accountLabel' => $account,
				'operations' => new \Sql('COUNT(DISTINCT hash)', 'int'),
				'total' => new \Sql('SUM(amount)', 'float'),
			])
			// Deux appels à group() ne s'additionnent pas, le second écrase le premier
			->group(['type', $account])
			->getCollection();

	}

	/**
	 * Le nombre d'écritures du compte de l'exploitant par sens, qui ne se déduit pas des lignes de
	 * getOwnerMovements() : une écriture qui a deux comptes en face y compte une fois par compte.
	 */
	public static function countOwnerMovements(\financialYear\FinancialYear $eFinancialYear): array {

		return self::whereOwnerMovement($eFinancialYear)
			->select([
				'type',
				'operations' => new \Sql('COUNT(DISTINCT hash)', 'int'),
			])
			->group('type')
			->getCollection()
			->getColumn('operations', 'type');

	}

	/**
	 * Les lignes en face du compte de l'exploitant, jamais la ligne du 108 elle-même : une écriture qui
	 * a deux comptes en face compterait sinon le 108 deux fois. La TVA, le capital et le résultat en
	 * sont écartés, ce ne sont ni des apports ni des prélèvements.
	 */
	private static function whereOwnerMovement(\financialYear\FinancialYear $eFinancialYear): OperationModel {

		$mOperationOwner = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'%')
			->whereIsOpening(FALSE);

		return Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::CAPITAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::RESULT_CLASS.'%')
			->where($mOperationOwner->existsSql());

	}

	/**
	 * Ce que l'exploitant et les associés ont prélevé ou apporté par la banque ou la caisse, mois par mois,
	 * sur les écritures datées entre deux jours inclus : les lignes du compte de l'exploitant (108) et des
	 * comptes courants d'associés (455) dont l'écriture porte aussi une ligne de trésorerie (51, 53, 54).
	 * La part privée d'une charge ou une charge payée de la poche de l'exploitant passent par ces comptes
	 * sans toucher la banque : elles n'y sont pas. Les exercices bornent la lecture comme dans
	 * `getTotalsByAccountAndMonthBetween()`, l'index `[financialYear, accountLabel]` ne servant qu'à une
	 * requête qui les nomme.
	 *
	 * @return array [type => ['AAAA-MM' => montant]], le débit pour un prélèvement, le crédit pour un apport ;
	 * un sens sans écriture a ses mois vides
	 */
	public static function getOwnerBankByMonthBetween(string $startDate, string $endDate, \Collection $cFinancialYear): array {

		$mOperationTreasury = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereFinancialYear('IN', $cFinancialYear)
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				\overview\AnalysisLib::TREASURY_ACCOUNTS
			));

		$month = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');

		$cOperation = Operation::model()
			->select([
				'type',
				'month' => $month,
				'total' => new \Sql('SUM(amount)', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::OWNER_S_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			)
			->where($mOperationTreasury->existsSql())
			// Deux appels à group() ne s'additionnent pas, le second écrase le premier
			->group(['type', $month])
			->getCollection();

		$totals = [
			Operation::DEBIT => [],
			Operation::CREDIT => [],
		];

		foreach($cOperation as $eOperation) {
			$totals[$eOperation['type']][$eOperation['month']] = round($eOperation['total'], 2);
		}

		return $totals;

	}

	/**
	 * Les lignes des écritures qui touchent la banque ou la caisse (51, 53, 54), datées entre deux jours inclus,
	 * additionnées par compte, mois et sens : les lignes de trésorerie elles-mêmes, dont la somme est le mouvement
	 * du mois, et toutes leurs contreparties. Les exercices bornent la lecture comme dans
	 * `getOwnerBankByMonthBetween()`, et les à-nouveaux en sont exclus : sur une période qui passe d'un exercice au
	 * suivant, ils reporteraient ce que les écritures du premier viennent de compter.
	 *
	 * `isLoan` dit qu'une ligne de charges financières (66) est dans une écriture qui porte aussi un emprunt
	 * (164), l'échéance payée en une fois. La sous-requête ne s'évalue que sur ces lignes : posée sur toutes,
	 * elle double le temps de la lecture.
	 *
	 * Une ligne de tiers lettrée (401, 404, 411, `letteredAt` posé) d'un exercice de `$cFinancialYearLettered`
	 * reste à part, avec son exercice, sa lettre et son tiers (`settledFinancialYear`, `settledLettering`,
	 * `settledThirdParty`) : `LetteringLib::getSettledCounterparts()` la suit jusqu'à sa facture. Ailleurs ces
	 * trois colonnes valent NULL.
	 *
	 * @param \Collection $cFinancialYearLettered Les exercices dont on suit le lettrage, ceux à l'engagement
	 */
	public static function getTreasuryCounterpartsByMonthBetween(string $startDate, string $endDate, \Collection $cFinancialYear, \Collection $cFinancialYearLettered): \Collection {

		$mOperationTreasury = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereFinancialYear('IN', $cFinancialYear)
			->whereIsOpening(FALSE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				\overview\AnalysisLib::TREASURY_ACCOUNTS
			));

		$mOperationLoan = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereFinancialYear('IN', $cFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_LOANS_CLASS.'%');

		if($cFinancialYearLettered->empty()) {
			$isSettled = 'FALSE';
		} else {
			$isSettled = 'letteredAt IS NOT NULL AND financialYear IN ('.implode(', ', $cFinancialYearLettered->getIds()).') AND '.ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES);
		}

		$month = new \Sql('DATE_FORMAT(date, "%Y-%m")', 'string');
		$isLoan = new \Sql('IF(accountLabel LIKE '.Operation::model()->format(\account\AccountSetting::CHARGE_FINANCIAL_ACCOUNT_CLASS.'%').', '.$mOperationLoan->existsSql().', FALSE)', 'bool');
		$settledFinancialYear = new \Sql('IF('.$isSettled.', financialYear, NULL)', 'int');
		$settledLettering = new \Sql('IF('.$isSettled.', lettering, NULL)', 'string');
		$settledThirdParty = new \Sql('IF('.$isSettled.', thirdParty, NULL)', 'int');

		return Operation::model()
			->select([
				'accountLabel',
				'type',
				'month' => $month,
				'isLoan' => $isLoan,
				'settledFinancialYear' => $settledFinancialYear,
				'settledLettering' => $settledLettering,
				'settledThirdParty' => $settledThirdParty,
				'amount' => new \Sql('SUM(amount)', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			->where($mOperationTreasury->existsSql())
			// isLoan se regroupe par son alias : son expression cite m1.hash, que only_full_group_by ne tient pas pour
			// une fonction des colonnes regroupées
			->group(['accountLabel', 'type', $month, new \Sql('isLoan'), $settledFinancialYear, $settledLettering, $settledThirdParty])
			->getCollection();

	}

	/**
	 * Ce que les à-nouveaux de l'exercice posent en banque et en caisse (51, 53, 54), débit moins crédit, ou NULL
	 * quand ils n'en portent aucune ligne : les lignes que `getTreasuryCounterpartsByMonthBetween()` écarte.
	 */
	public static function getOpeningTreasury(\financialYear\FinancialYear $eFinancialYear): ?float {

		$eOperation = Operation::model()
			->select([
				'operations' => new \Sql('COUNT(*)', 'int'),
				'total' => new \Sql('SUM(IF(type = '.Operation::model()->format(Operation::DEBIT).', amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				\overview\AnalysisLib::TREASURY_ACCOUNTS
			))
			->get();

		return ($eOperation['operations'] === 0) ? NULL : round($eOperation['total'], 2);

	}

	/**
	 * Ce qu'une rémunération passée en charge a porté aux comptes courants d'associés (455), sur les écritures
	 * datées entre deux jours inclus : les lignes 455 dont l'écriture porte aussi une ligne de l'une des
	 * classes de rémunération, le crédit moins le débit, pour qu'une extourne se retranche. Payée ensuite par
	 * la banque, cette somme ressort au débit du 455 dans `getOwnerBankByMonthBetween()`. Les exercices
	 * bornent la lecture : l'index `[financialYear, accountLabel]` ne sert qu'à une requête qui les nomme.
	 *
	 * @param array $classes Les classes de rémunération, 644 et 646 pour le prévisionnel
	 */
	public static function getAssociateRemunerationBetween(string $startDate, string $endDate, \Collection $cFinancialYear, array $classes): float {

		$mOperationRemuneration = new OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereFinancialYear('IN', $cFinancialYear)
			->or(...array_map(
				fn($class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'),
				$classes
			));

		$total = Operation::model()
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			->where($mOperationRemuneration->existsSql())
			->getValue(new \Sql('COALESCE(SUM(IF(type = '.Operation::model()->format(Operation::CREDIT).', amount, -amount)), 0)', 'float'));

		return round($total, 2);

	}

	public static function getNextDocument(\financialYear\FinancialYear $eFinancialYear): int {

		$value = Operation::model()
			->select(['value' => new \Sql('MAX(CAST(IF(document REGEXP "^[0-9]+$", document, "0") AS SIGNED))', 'int')])
			->whereFinancialYear($eFinancialYear)
			->get()['value'] ?? 0;

		return $value + 1;

	}

	public static function moveAccount(\Collection $cOperation, string $class): void {

		if($cOperation->empty()) {
			return;
		}

		// Écriture de masse en tableau : un élément passé à update() ajouterait AND id = <id>
		Operation::model()
			->whereId('IN', $cOperation->getIds())
			->update([
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'updatedAt' => Operation::model()->now(),
			]);

	}
}
?>
