<?php
namespace asset;

/**
 * Les frais d'un bien : des lignes de charge qui lui sont imputées, en entier ou pour une part (F-03). La somme
 * des frais d'une ligne ne dépasse jamais la ligne, et une ligne garde ses frais quand elle change (F-04).
 */
class ExpenseLib extends ExpenseCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['asset', 'operation', 'amount'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['amount'];
	}

	/** Ce que les étapes de `Expense::properties()` et la fiche lisent d'une ligne de charge. */
	public static function getOperationSelection(): array {

		return [
			'accountLabel', 'accountNumber', 'amount', 'type', 'date', 'description', 'hash',
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'thirdParty' => ['name'],
			'financialYear' => ['startDate', 'endDate', 'status', 'closeDate', 'accountingMode'],
			'cOperationAsset' => \journal\OperationAssetLib::delegateByOperation(),
		];

	}

	public static function getAssetSelection(): array {
		return ['description', 'accountLabel', 'isGrant', 'endedDate'];
	}

	public static function getOperation(\journal\Operation $eOperation): \journal\Operation {

		return \journal\Operation::model()
			->select(array_merge(['id'], self::getOperationSelection()))
			->whereId($eOperation)
			->get();

	}

	public static function getAsset(Asset $eAsset): Asset {

		return Asset::model()
			->select(array_merge(['id'], self::getAssetSelection()))
			->whereId($eAsset)
			->get();

	}

	/**
	 * L'onglet « Frais » d'un bien : ses exercices du plus récent au plus ancien (§ 5), et dans chacun ses frais
	 * regroupés par compte, chaque frais avec ceux que sa ligne porte sur d'autres biens, pour dire « 80,00 €
	 * imputés à Remorque plateau ». Un compte de peu de frais se déplie d'office, au seuil commun des blocs
	 * repliables.
	 *
	 * @return list<array{eFinancialYear: \financialYear\FinancialYear, total: float, accounts: list<array{accountLabel: string, eAccount: \account\Account, total: float, isOpen: bool, cExpense: \Collection}>}>
	 */
	public static function getByAsset(Asset $eAsset): array {

		$cExpense = Expense::model()
			->select(Expense::getSelection())
			->whereAsset($eAsset)
			->getCollection();

		$cExpenseOther = self::getByOperations($cExpense->getColumnCollection('operation'), $eAsset);

		// Les exercices du plus récent au plus ancien, les comptes dans l'ordre du plan, les frais d'un compte dans l'ordre où ils sont venus
		$cExpense->sort(fn(Expense $e1, Expense $e2) => [
			$e2['operation']['financialYear']['startDate'], $e1['operation']['accountLabel'], $e1['operation']['date'], $e1['id']
		] <=> [
			$e1['operation']['financialYear']['startDate'], $e2['operation']['accountLabel'], $e2['operation']['date'], $e2['id']
		]);

		$exercises = [];

		foreach($cExpense as $eExpense) {

			$eOperation = $eExpense['operation'];
			$eExpense['cExpenseOther'] = $cExpenseOther[$eOperation['id']] ?? new \Collection();

			$financialYearId = $eOperation['financialYear']['id'];
			$accountLabel = $eOperation['accountLabel'];

			$exercises[$financialYearId] ??= [
				'eFinancialYear' => $eOperation['financialYear'],
				'total' => 0.0,
				'accounts' => [],
			];

			$exercises[$financialYearId]['accounts'][$accountLabel] ??= [
				'accountLabel' => $accountLabel,
				'eAccount' => $eOperation['account?']()->fetch(eFinancialYear: $eOperation['financialYear']),
				'total' => 0.0,
				'cExpense' => new \Collection(),
			];

			$exercises[$financialYearId]['total'] += $eExpense['amount'];
			$exercises[$financialYearId]['accounts'][$accountLabel]['total'] += $eExpense['amount'];
			$exercises[$financialYearId]['accounts'][$accountLabel]['cExpense'][$eExpense['id']] = $eExpense;

		}

		foreach($exercises as $financialYearId => $exercise) {

			$exercises[$financialYearId]['total'] = round($exercise['total'], 2);

			foreach($exercise['accounts'] as $accountLabel => $account) {
				$exercises[$financialYearId]['accounts'][$accountLabel]['total'] = round($account['total'], 2);
				$exercises[$financialYearId]['accounts'][$accountLabel]['isOpen'] = ($account['cExpense']->count() < \cash\CashSetting::SUMMARY_OPEN_LIMIT);
			}

			$exercises[$financialYearId]['accounts'] = array_values($exercises[$financialYearId]['accounts']);

		}

		return array_values($exercises);

	}

	/**
	 * Les frais que ces lignes portent, rangés sous leur ligne, hors ceux du bien exclu : la fiche d'un bien
	 * montre ce que ses lignes portent ailleurs, la saisie tout ce qu'elles portent. Le bien vient entier, le
	 * champ de saisie le rappelant comme un choix de son autocomplétion.
	 *
	 * @return array<int, \Collection>
	 */
	public static function getByOperations(\Collection $cOperation, Asset $eAssetExcluded = new Asset()): array {

		if($cOperation->empty()) {
			return [];
		}

		$cExpense = Expense::model()
			->select([
				'id', 'operation', 'amount',
				'asset' => Asset::getSelection(),
			])
			->whereOperation('IN', $cOperation->getIds())
			->whereAsset('!=', $eAssetExcluded, if: $eAssetExcluded->notEmpty())
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cExpenseByOperation = [];

		foreach($cExpense as $eExpense) {
			$cExpenseByOperation[$eExpense['operation']['id']] ??= new \Collection();
			$cExpenseByOperation[$eExpense['operation']['id']][$eExpense['id']] = $eExpense;
		}

		return $cExpenseByOperation;

	}

	public static function getByOperation(\journal\Operation $eOperation): \Collection {
		return self::getByOperations(new \Collection([$eOperation]))[$eOperation['id']] ?? new \Collection();
	}

	/** Les lignes des frais de l'onglet, à qui il pose leur justificatif (F-09). */
	public static function getOperations(array $exercises): \Collection {

		$cOperation = new \Collection();

		foreach($exercises as $exercise) {
			foreach($exercise['accounts'] as $account) {
				foreach($account['cExpense'] as $eExpense) {
					$cOperation[$eExpense['operation']['id']] = $eExpense['operation'];
				}
			}
		}

		return $cOperation;

	}

	public static function countByAsset(Asset $eAsset): int {

		return Expense::model()
			->whereAsset($eAsset)
			->count();

	}

	/** Les frais d'un bien datés de cet exercice (F-10), NULL quand l'exercice n'en a aucun (FI-30). */
	public static function getSumByFinancialYear(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): ?float {

		$eExpense = Expense::model()
			->select([
				'count' => new \Sql('COUNT(*)', 'int'),
				'sum' => new \Sql('SUM(m1.amount)', 'float'),
			])
			->join(\journal\Operation::model(), 'm1.operation = m2.id')
			->where('m1.asset', $eAsset)
			->where('m2.financialYear', $eFinancialYear)
			->get();

		return ($eExpense['count'] === 0) ? NULL : round($eExpense['sum'], 2);

	}

	/**
	 * Le coût d'un bien sur l'exercice en cours, posé seulement si l'exercice a des frais (FI-30) : les frais,
	 * et la dotation économique que le plan porte pour l'exercice (F-10). Le dérogatoire et la dépréciation
	 * n'y entrent pas, ce ne sont pas des coûts d'usage.
	 *
	 * @return array{expenses: float, amortization: float, total: float}|null
	 */
	public static function getCost(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): ?array {

		$expenses = self::getSumByFinancialYear($eAsset, $eFinancialYear);

		if($expenses === NULL) {
			return NULL;
		}

		$amortization = AmortizationLib::getPeriodAmortization($eAsset, $eFinancialYear);

		return [
			'expenses' => $expenses,
			'amortization' => $amortization,
			'total' => round($expenses + $amortization, 2),
		];

	}

	/**
	 * Le plafond (F-03, FI-07) ne se vérifie pas dans build() : il dépend des autres frais de la ligne, et deux
	 * biens peuvent recevoir la même ligne au même instant. La ligne d'écriture se verrouille d'abord, ce qui
	 * sérialise aussi les imputations avec une correction de son montant (F-04) ; sur une ligne encore sans
	 * frais, verrouiller la seule somme ne retiendrait rien. Le même verrou sérialise deux onglets qui imputent
	 * la même ligne au même bien (FI-19) : le second voit le frais du premier.
	 */
	public static function create(Expense $e): void {

		$e->expects(['asset', 'operation', 'amount']);

		// Un refus n'a rien écrit : la transaction se referme par commit(), un rollBack() imbriqué viderait
		// celle de l'appelant, la saisie d'une écriture par exemple.
		Expense::model()->beginTransaction();

			if(self::acceptCeiling($e)) {
				parent::create($e);
			}

		Expense::model()->commit();

	}

	public static function update(Expense $e, array $properties): void {

		$e->expects(['id', 'operation']);

		Expense::model()->beginTransaction();

			if(
				in_array('amount', $properties) === FALSE or
				self::acceptCeiling($e)
			) {
				parent::update($e, $properties);
			}

		Expense::model()->commit();

	}

	/**
	 * Les lignes de charge que le panneau « Imputer un frais » propose à un bien (§ 4) : par libellé, compte,
	 * tiers, date ou montant, les plus récentes d'abord, la recherche vide montrant les dernières saisies. Une
	 * ligne déjà imputée à ce bien s'écarte par anti-jointure, une ligne que ses frais couvrent en entier aussi
	 * (FI-33), comme celles déjà choisies dans le panneau, et celles que `Operation::acceptExpense()` refuse
	 * (exercice au livre des recettes, lien qui augmente la valeur d'une fiche) s'écartent dans la requête : la
	 * limite de lignes ne doit compter que des lignes proposables (F-07, FI-28).
	 */
	public static function getOperationsForQuery(Asset $eAsset, string $query, array $excludedOperationIds = []): \Collection {

		$match = self::getOperationMatch($query);

		// La table d'une structure se balaie : la recherche couvre tous ses exercices (F-08), ce qui ferme l'index
		// (financialYear, accountLabel) par son premier membre, et les plus récentes d'abord se trient sur une date
		$cOperation = new \journal\OperationModel()
			->select(array_merge(['id'], self::getOperationSelection()))
			->join(Expense::model(), 'm1.id = m2.operation AND m2.asset = '.Expense::model()->format($eAsset['id']), 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.accountLabel', 'LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%')
			->where('m1.accountLabel', 'NOT LIKE', \account\AccountSetting::CHARGE_DEPRECIATION_PROVISION_ACCOUNT_CLASS.'%')
			->where('m1.accountLabel', 'NOT LIKE', \account\AccountSetting::CHARGE_PROFIT_TAX_ACCOUNT_CLASS.'%')
			->where('m1.amount', '!=', 0)
			// Une ligne que ses frais couvrent déjà en entier n'a plus rien à imputer, comme une ligne à 0 € (FI-33)
			->where('m1.amount', '>', new ExpenseModel()
				->select(['imputed' => new \Sql('COALESCE(ABS(SUM(s1.amount)), 0)', 'float')])
				->where('s1.operation', new \Sql('m1.id'))
				->getSql())
			->where('m1.date', '<=', $eAsset['endedDate'], if: $eAsset['endedDate'] !== NULL)
			->where('m1.financialYear', 'NOT IN', new \financialYear\FinancialYearModel()
				->select('id')
				->whereAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS)
				->getSql())
			->where('NOT '.new \journal\OperationAssetModel()
				->whereOperation(new \Sql('m1.id'))
				->whereMode(\journal\OperationAsset::ADD)
				->existsSql())
			// Une ligne déjà choisie dans le panneau n'est plus proposée
			->where('m1.id', 'NOT IN', $excludedOperationIds, if: $excludedOperationIds !== [])
			->where($match, if: $match !== NULL)
			->sort(['m1.date' => SORT_DESC, 'm1.id' => SORT_DESC])
			->getCollection(0, AssetSetting::EXPENSE_OPERATIONS_MAX, 'id');

		$cExpenseByOperation = self::getByOperations($cOperation);

		// Le champ « Imputé » d'une ligne choisie part de ce qu'il lui reste, pas de son montant
		foreach($cOperation as $eOperation) {
			$eOperation['cExpense'] = $cExpenseByOperation[$eOperation['id']] ?? new \Collection();
			$eOperation['expenseRemaining'] = round($eOperation->getExpenseAmount() - $eOperation['cExpense']->sum('amount'), 2);
		}

		return $cOperation;

	}

	/**
	 * Un mot cherche dans le libellé et le compte par l'index plein texte, la recherche entière dans le nom du
	 * tiers, et une recherche qui s'écrit comme un montant ou une date (« 104,30 », « 16/10/2026 ») les cherche
	 * aussi. Le tiers vit dans la base de la structure, comme l'écriture : la sous-requête ne traverse rien.
	 */
	private static function getOperationMatch(string $query): ?string {

		$query = trim($query);

		if($query === '') {
			return NULL;
		}

		$conditions = [];

		$match = \journal\OperationLib::getTextMatch($query);

		if($match !== NULL) {
			$conditions[] = $match;
		}

		$conditions[] = 'm1.thirdParty IN '.new \thirdParty\ThirdPartyModel()
			->select('id')
			->whereName('LIKE', '%'.$query.'%')
			->getSql();

		if(preg_match('/^[0-9]+([.,][0-9]{1,2})?$/', $query)) {
			$conditions[] = 'm1.amount = '.\journal\Operation::model()->format((float)str_replace(',', '.', $query));
		}

		if(preg_match('/^([0-9]{2})\/([0-9]{2})\/([0-9]{4})$/', $query, $matches) and checkdate((int)$matches[2], (int)$matches[1], (int)$matches[3])) {
			$conditions[] = 'm1.date = '.\journal\Operation::model()->format($matches[3].'-'.$matches[2].'-'.$matches[1]);
		}

		return '('.implode(' OR ', $conditions).')';

	}

	/**
	 * Les frais que le panneau poste, un par ligne choisie, chacun construit sous l'identifiant de sa ligne :
	 * c'est lui qui nomme son champ « Imputé » (`amount[<ligne>]`), et donc où se lit son refus.
	 *
	 * @return \Collection<int, Expense>
	 */
	public static function buildCollection(Asset $eAsset, array $operationIds, array $amounts): \Collection {

		$cExpense = new \Collection();

		if($operationIds === []) {
			Expense::fail('operation.empty');
			return $cExpense;
		}

		foreach($operationIds as $operationId) {

			$eExpense = new Expense();

			$eExpense->buildIndex(['asset', 'operation', 'amount'], [
				'asset' => [$operationId => $eAsset['id']],
				'operation' => [$operationId => $operationId],
				'amount' => $amounts,
			], $operationId);

			$cExpense[$operationId] = $eExpense;

		}

		return $cExpense;

	}

	/**
	 * Plusieurs lignes imputées d'un geste depuis la fiche (§ 4) : toutes ou aucune. Les lignes se verrouillent
	 * et se vérifient d'abord, et l'écriture ne vient qu'après, puisqu'un refus ne peut pas défaire ce qu'une
	 * transaction imbriquée aurait déjà écrit. Le verrou de chaque ligne voit aussi un frais déjà posé sur ce
	 * bien, que l'unicité refuserait au milieu du lot.
	 *
	 * @param \Collection<int, Expense> $cExpense les frais, sous l'identifiant de leur ligne, qui nomme leurs champs
	 */
	public static function createCollection(\Collection $cExpense): void {

		Expense::model()->beginTransaction();

			$accepted = TRUE;

			foreach($cExpense as $operationId => $eExpense) {
				$accepted = (self::acceptCeiling($eExpense, $operationId) and $accepted);
			}

			if($accepted) {
				foreach($cExpense as $eExpense) {
					parent::create($eExpense);
				}
			}

		Expense::model()->commit();

	}

	private static function acceptCeiling(Expense $e, ?int $index = NULL): bool {

		$eOperation = \journal\Operation::model()
			->select(['id', 'amount', 'type'])
			->whereId($e['operation'])
			->option('for-update')
			->get();

		$cExpenseOther = Expense::model()
			->select(['id', 'asset', 'amount'])
			->whereOperation($e['operation'])
			->whereId('!=', $e, if: $e->exists())
			->option('for-update')
			->getCollection();

		$wrapper = ($index === NULL) ? NULL : '['.$index.']';

		if(
			$e->exists() === FALSE and
			$cExpenseOther->contains(fn(Expense $eExpenseOther) => $eExpenseOther['asset']->is($e['asset']))
		) {
			Expense::fail('operation.duplicate', wrapper: ($wrapper === NULL) ? NULL : 'operation'.$wrapper);
			return FALSE;
		}

		$remaining = round($eOperation->getExpenseAmount() - $cExpenseOther->sum('amount'), 2);

		if(abs($e['amount']) > abs($remaining)) {
			Expense::fail('amount.ceiling', ['remaining' => $remaining], ($wrapper === NULL) ? NULL : 'amount'.$wrapper);
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Les frais des lignes d'un groupe modifié, relevés avant que la saisie n'y touche, sous le rang de la ligne
	 * dans le formulaire : c'est le seul repère qui survive à la reconstruction du groupe. Chaque frais porte le
	 * montant de sa ligne d'avant, qui dit s'il la prenait entière.
	 *
	 * @return array<int, \Collection>
	 */
	public static function getByOperationIndexes(array $operationIds): array {

		$operationIds = array_filter($operationIds);

		if($operationIds === []) {
			return [];
		}

		$cExpense = Expense::model()
			->select([
				'id', 'amount',
				'asset' => ['description', 'endedDate'],
				'operation' => ['amount', 'type'],
			])
			->whereOperation('IN', array_values($operationIds))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cExpenseByIndex = [];

		foreach($operationIds as $index => $operationId) {
			$cExpenseByIndex[$index] = $cExpense->find(fn($e) => $e['operation']['id'] === (int)$operationId);
		}

		return $cExpenseByIndex;

	}

	/** Le montant d'avant voyage avec chaque frais relevé : c'est lui qui dit si le frais prenait la ligne entière. */
	private static function isWhole(\Collection $cExpense): bool {
		return ($cExpense->notEmpty() and $cExpense->first()['operation']->isExpenseWhole($cExpense));
	}

	/**
	 * Indexé par structure, comme `AccountLib::getUsed()` : la grille pose la question à chaque ligne de charge
	 * qu'elle rend. `AssetLib` vide l'entrée à chaque écriture qui peut changer la réponse.
	 */
	private static array $hasAssetsByStructure = [];

	/** Une structure sans bien qui puisse recevoir un frais n'a pas de champ « Immobilisation » sur ses charges (FI-01). */
	public static function hasAssets(): bool {

		return self::$hasAssetsByStructure[\structure\Structure::getConnected()['id']] ??= Asset::model()
			->whereIsGrant(FALSE)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS.'%')
			->exists();

	}

	public static function emptyCache(): void {
		unset(self::$hasAssetsByStructure[\structure\Structure::getConnected()['id']]);
	}

	/**
	 * Les biens qu'une ligne datée peut recevoir en frais (F-07) : ni subvention, ni immobilisation en cours, ni
	 * bien sorti avant elle. Sans date, la ligne n'est pas encore datée, et c'est build() qui bornera.
	 */
	public static function getAssetsForQuery(\Search $search): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->whereIsGrant(FALSE)
			->or(
				fn() => $this->whereDescription('LIKE', '%'.$search->get('query').'%'),
				fn() => $this->whereAccountLabel('LIKE', '%'.$search->get('query').'%'),
				if: $search->get('query')
			)
			->sort(['acquisitionDate' => SORT_DESC])
			->getCollection()
			->find(fn(Asset $e) => (
				$e->acceptExpense() and
				($search->get('date') === NULL or $e->acceptExpenseDate($search->get('date')))
			));

	}

	/**
	 * Une ligne corrigée garde des frais que build() accepterait (F-04, F-07, FI-09, FI-12). La question se pose
	 * sur le formulaire, avant toute écriture : le refus ne doit rien laisser derrière lui, ni groupe détruit ni
	 * ligne réécrite. Seuls les frais que la ligne emporte sans champ sont en cause, un champ posté repartant de
	 * build(), sauf sur une ligne partagée, qui n'en rend pas. La ligne ne passe pas après la sortie d'un de leurs biens, et ne descend pas sous ses frais
	 * partagés, un frais entier suivant son montant. Un montant ou une date illisibles sont laissés à build(),
	 * qui les refusera de lui-même.
	 */
	public static function acceptOperationExpenses(array $cExpenseByIndex, array $input): bool {

		$assetsEnded = [];
		$assetsExceeded = [];
		$assetsShared = [];

		foreach($cExpenseByIndex as $index => $cExpense) {

			if($cExpense->empty()) {
				continue;
			}

			// Le formulaire ne rend pas de champ sur une ligne partagée : celui qui revient a été ouvert avant le
			// partage, et il écraserait les frais des autres biens
			if(self::hasField($cExpense, $input, $index)) {

				if(self::isWhole($cExpense) === FALSE) {
					$assetsShared = array_merge($assetsShared, $cExpense->getColumnCollection('asset')->getColumn('description'));
				}

				continue;

			}

			$date = $input['date'][$index] ?? NULL;

			if(is_string($date) and \util\DateLib::isValid($date)) {
				$assetsEnded = array_merge($assetsEnded, $cExpense->find(fn(Expense $e) => $e['asset']->acceptExpenseDate($date) === FALSE)->getColumnCollection('asset')->getColumn('description'));
			}

			if(self::isWhole($cExpense)) {
				continue;
			}

			$amount = var_filter($input['amount'][$index] ?? NULL, '?float');
			$type = $input['type'][$index] ?? NULL;

			if($amount === NULL or in_array($type, [\journal\Operation::DEBIT, \journal\Operation::CREDIT], TRUE) === FALSE) {
				continue;
			}

			$expected = new \journal\Operation(['amount' => $amount, 'type' => $type])->getExpenseAmount();
			$expenses = round($cExpense->sum('amount'), 2);

			if(
				abs($expenses) > abs($expected) or
				($expenses > 0) !== ($expected > 0)
			) {
				$assetsExceeded = array_merge($assetsExceeded, $cExpense->getColumnCollection('asset')->getColumn('description'));
			}

		}

		if($assetsEnded !== []) {
			\journal\Operation::fail('date.expense', ['assets' => array_values(array_unique($assetsEnded))]);
		}

		if($assetsExceeded !== []) {
			\journal\Operation::fail('amount.expense', ['assets' => array_values(array_unique($assetsExceeded))]);
		}

		if($assetsShared !== []) {
			\journal\Operation::fail('expense.shared', ['assets' => array_values(array_unique($assetsShared))]);
		}

		return ($assetsEnded === [] and $assetsExceeded === [] and $assetsShared === []);

	}

	/**
	 * Le champ « Immobilisation » posté sur la ligne, sauf s'il désigne le bien qui a déjà toute la ligne : le
	 * frais la suit alors comme sans champ.
	 */
	private static function hasField(\Collection $cExpense, array $input, int $index): bool {

		if(array_key_exists($index, var_filter($input['expense'] ?? [], 'array')) === FALSE) {
			return FALSE;
		}

		return (
			self::isWhole($cExpense) === FALSE or
			$cExpense->first()['asset']['id'] !== var_filter($input['expense'][$index], '?int')
		);

	}

	/**
	 * Aligne les frais d'une ligne qui vient d'être écrite sur ce que la saisie en a fait.
	 *
	 * Le champ « Immobilisation » posté désigne le seul bien qui reçoit la ligne entière, et un champ vidé la
	 * détache, comme celui d'une classe 2 : il passe par build(), le seul à savoir si ce bien et cette ligne
	 * peuvent aller ensemble. Sans champ, les frais d'avant reviennent : entier, le frais prend le nouveau montant ;
	 * partagés, ils gardent le leur, que acceptOperationExpenses() a déjà confronté à la ligne. Une ligne qui ne
	 * peut plus porter de frais, passée hors des charges par exemple, les perd : un frais ne fige pas l'écriture
	 * (F-05).
	 *
	 * $restore dit que la ligne est neuve, le groupe ayant été reconstruit : ses frais sont partis avec
	 * l'ancienne et se recréent sur elle.
	 */
	public static function synchronizeOperation(\journal\Operation $eOperation, \Collection $cExpense, bool $restore, array $input, int $index): void {

		if(self::hasField($cExpense, $input, $index)) {

			if($restore === FALSE) {
				foreach($cExpense as $eExpense) {
					self::delete($eExpense);
				}
			}

			$assetId = var_filter($input['expense'][$index], '?int');

			if($assetId === NULL) {
				return;
			}

			$fw = new \FailWatch();

			$eExpense = new Expense();
			$eExpense->build(self::getPropertiesCreate(), [
				'asset' => $assetId,
				'operation' => $eOperation['id'],
				'amount' => $eOperation->getExpenseAmount(),
			]);

			$fw->validate();

			self::create($eExpense);

			return;

		}

		if($cExpense->empty()) {
			return;
		}

		// Elle se relit : ses liens d'immobilisation viennent d'être posés, et un lien ADD lui retire ses frais (FI-28)
		if(self::getOperation($eOperation)->acceptExpense() === FALSE) {

			if($restore === FALSE) {
				foreach($cExpense as $eExpense) {
					self::delete($eExpense);
				}
			}

			return;

		}

		$isWhole = self::isWhole($cExpense);

		foreach($cExpense as $eExpense) {

			$amount = $isWhole ? $eOperation->getExpenseAmount() : $eExpense['amount'];

			if($restore) {

				self::create(new Expense([
					'asset' => $eExpense['asset'],
					'operation' => $eOperation,
					'amount' => $amount,
				]));

			} else if($isWhole) {

				$eExpense['operation'] = $eOperation;
				$eExpense['amount'] = $amount;

				self::update($eExpense, ['amount']);

			}

		}

	}

	/** Une écriture supprimée emporte ses frais (F-06, FI-20), et le bien qui les portait reste. */
	public static function deleteByOperations(\Collection $cOperation): void {

		if($cOperation->empty()) {
			return;
		}

		$cExpense = Expense::model()
			->select(['id'])
			->whereOperation('IN', $cOperation->getIds())
			->getCollection();

		foreach($cExpense as $eExpense) {
			self::delete($eExpense);
		}

	}

	/** Un bien supprimé emporte ses frais, et les écritures restent (F-06, FI-21). */
	public static function deleteByAsset(Asset $eAsset): void {

		$cExpense = Expense::model()
			->select(['id'])
			->whereAsset($eAsset)
			->getCollection();

		foreach($cExpense as $eExpense) {
			self::delete($eExpense);
		}

	}

}
?>
