<?php
namespace account;

/**
 * Le déplacement vers un sous-compte de l'activité annexe, et son annulation.
 *
 * Un sous-compte qu'on vient de marquer dans l'activité annexe n'a encore aucune écriture : celles qui le
 * concernent sont restées sur son compte parent (le 707 pour un 7071). Le déplacement les y reprend, avec
 * les lignes de cahier et les produits qui portent le compte parent, sur les exercices ouverts où le
 * sous-compte existe. Chaque déplacement garde une trace (`AncillaryMove`) qui permet de le défaire.
 *
 * ⚠️ Les écritures, les lignes de cahier et le journal des déplacements vivent dans la base de la structure,
 * les produits dans la base commune. Aucune requête ne joint les deux : les produits se lisent par
 * `structure` et par numéro de compte, et la trace garde leurs ids en json. Une seule transaction couvre
 * pourtant les deux, `beginTransaction()` étant tenue par serveur (`Module.php:1985`).
 */
class AncillaryMoveLib extends AncillaryMoveCrud {

	const PRODUCT_PROPERTIES = ['proAccountNumber', 'privateAccountNumber'];

	// Raisons pour lesquelles une annulation laisse une ligne sur le sous-compte
	const GAP_DELETED = 'deleted';
	const GAP_LOCKED = 'locked';
	const GAP_CLOSED = 'closed';
	const GAP_CHANGED = 'changed';
	const GAP_IMPORTED = 'imported';
	const GAP_REFUSED = 'refused';

	/**
	 * Ce qui peut quitter le compte parent pour le sous-compte : les écritures, les lignes de cahier et les
	 * produits, chacun avec sa raison de rester (`refusal`, NULL quand il peut partir) et ce qu'il impute au
	 * compte (`amountAccount`), et chaque produit avec les propriétés qui portent le compte parent
	 * (`properties`). La raison que partagent toutes les écritures retenues est remontée en `refusal`.
	 * Les `c*Movable` sont ce qui peut partir, filtré par `filterMovable()`, les `n*Movable` les comptent, et
	 * `isSwitch` dit qu'il ne part que des produits : c'est alors une bascule, qui ne touche ni au journal ni
	 * au cahier.
	 *
	 * @return array{eAccountParent: Account, cFinancialYear: \Collection, cOperation: \Collection, cCash: \Collection, cProduct: \Collection, refusal: ?string, cOperationMovable: \Collection, cCashMovable: \Collection, cProductMovable: \Collection, nOperationMovable: int, nCashMovable: int, nProductMovable: int, isSwitch: bool}
	 */
	public static function getMovable(Account $eAccount): array {

		$eAccount->expects(['class', 'financialYear']);

		$eAccountParent = AccountLib::getParent($eAccount);

		$movable = [
			'eAccountParent' => $eAccountParent,
			'cFinancialYear' => new \Collection(),
			'cOperation' => new \Collection(),
			'cCash' => new \Collection(),
			'cProduct' => new \Collection(),
			'refusal' => NULL,
			'cOperationMovable' => new \Collection(),
			'cCashMovable' => new \Collection(),
			'cProductMovable' => new \Collection(),
			'nOperationMovable' => 0,
			'nCashMovable' => 0,
			'nProductMovable' => 0,
			'isSwitch' => TRUE,
		];

		if($eAccountParent->empty()) {
			return $movable;
		}

		// Les exercices ouverts où le sous-compte existe : une écriture ne peut porter qu'un compte de son exercice
		$financialYearIds = Account::model()
			->select('financialYear')
			->whereClass($eAccount['class'])
			->whereIncomeCategory('!=', NULL)
			->getColumn('financialYear')
			->getIds();

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($eFinancialYear) => in_array($eFinancialYear['id'], $financialYearIds));

		if($cFinancialYear->empty()) {
			return $movable;
		}

		$movable['cFinancialYear'] = $cFinancialYear;
		$movable['cOperation'] = self::getMovableOperations($eAccountParent['class'], $cFinancialYear);
		$movable['cCash'] = self::getMovableCashes($eAccountParent['class'], $cFinancialYear, $movable['cOperation']);
		$movable['cProduct'] = self::getMovableProducts($eAccountParent['class'], $eAccount['class']);
		$movable['refusal'] = self::getCommonReason($movable['cOperation'], 'refusal');
		$movable['cOperationMovable'] = self::filterMovable($movable['cOperation']);
		$movable['cCashMovable'] = self::filterMovable($movable['cCash']);
		$movable['cProductMovable'] = self::filterMovable($movable['cProduct']);
		$movable['nOperationMovable'] = $movable['cOperationMovable']->count();
		$movable['nCashMovable'] = $movable['cCashMovable']->count();
		$movable['nProductMovable'] = $movable['cProductMovable']->count();
		$movable['isSwitch'] = ($movable['nOperationMovable'] === 0 and $movable['nCashMovable'] === 0);

		return $movable;

	}

	/**
	 * Le seul endroit qui dit ce qui peut partir : une écriture, une ligne de cahier ou un produit sans
	 * raison de rester.
	 */
	private static function filterMovable(\Collection $c): \Collection {

		return $c->find(fn($e) => $e['refusal'] === NULL);

	}

	private static function getMovableOperations(string $parentClass, \Collection $cFinancialYear): \Collection {

		$cOperation = \journal\Operation::model()
			->select([
				'id', 'hash', 'number', 'date', 'description', 'document', 'amount', 'type', 'lettering', 'accountNumber',
				'financialYear' => \financialYear\FinancialYear::getSelection(),
				'cOperationAsset' => \journal\OperationAssetLib::delegateByOperation(),
			])
			->whereFinancialYear('IN', $cFinancialYear->getIds())
			->whereAccountLabel(AccountLabelLib::pad($parentClass))
			->whereAccountNumber($parentClass)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		foreach($cOperation as $eOperation) {
			$eOperation['refusal'] = $eOperation->getAncillaryMoveRefusal();
			$eOperation['amountAccount'] = self::getOperationAmount($eOperation, $parentClass);
		}

		return $cOperation;

	}

	/**
	 * Une ligne non importée suit son seul numéro de compte. Une ligne importée a ses écritures dans le
	 * journal, sous le même hash, et part ou reste avec toutes celles qui portent le compte parent, sinon le
	 * cahier et le journal diraient deux comptes différents (`followsOperations`). Une seule de ces écritures
	 * verrouillée retient donc la ligne, et la ligne retient à son tour les autres (`refusal` à `cash`).
	 *
	 * Aucun `accept*` du cahier n'est consulté, à la différence des écritures (`acceptMoveAccount()`) :
	 * `Cash::acceptUpdate()` ferme la saisie d'une ligne venue d'une vente ou de la banque, pas son numéro
	 * de compte, que le déplacement réécrit comme un changement du plan. Ce qui fige un compte est le
	 * passage en comptabilité, et il est jugé sur les écritures que la ligne suit.
	 */
	private static function getMovableCashes(string $parentClass, \Collection $cFinancialYear, \Collection $cOperation): \Collection {

		$startDate = min($cFinancialYear->getColumn('startDate'));
		$endDate = max($cFinancialYear->getColumn('endDate'));

		$cCash = \cash\Cash::model()
			->select(['id', 'register', 'position', 'date', 'description', 'source', 'amountIncludingVat', 'amountExcludingVat', 'type', 'accountNumber', 'accountingHash'])
			->whereAccountNumber($parentClass)
			->whereStatus(\cash\Cash::VALID)
			->whereDate('BETWEEN', new \Sql(\cash\Cash::model()->format($startDate).' AND '.\cash\Cash::model()->format($endDate)))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$operationsByHash = [];

		foreach($cOperation as $eOperation) {
			$operationsByHash[$eOperation['hash']][] = $eOperation;
		}

		foreach($cCash as $eCash) {

			$eCash['refusal'] = NULL;
			$eCash['amountAccount'] = self::getCashAmount($eCash);
			$eCash['followsOperations'] = ($eCash['accountingHash'] !== NULL and isset($operationsByHash[$eCash['accountingHash']]));

			if($eCash['followsOperations'] === FALSE) {
				continue;
			}

			foreach($operationsByHash[$eCash['accountingHash']] as $eOperation) {
				if($eOperation['refusal'] !== NULL) {
					$eCash['refusal'] = 'operations';
				}
			}

			if($eCash['refusal'] !== NULL) {
				foreach($operationsByHash[$eCash['accountingHash']] as $eOperation) {
					$eOperation['refusal'] ??= 'cash';
				}
			}

		}

		return $cCash;

	}

	/**
	 * Tous les produits partent vers le même sous-compte : la ventilation des ventes au réel agricole
	 * (`Product::proAccountNumber.breakdown`) les refuse donc tous ou aucun, et une seule question suffit.
	 * Un produit ne part qu'aux conditions où l'annulation pourra le remettre (`acceptUpdate()`, comme
	 * `getCancellable()`) : un produit hors des statuts modifiables partirait sans retour.
	 */
	private static function getMovableProducts(string $parentClass, string $class): \Collection {

		if(self::isProductAccountIgnored()) {
			return new \Collection();
		}

		$cProduct = \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure(\structure\Structure::getConnected())
			->whereStatus('!=', \product\Product::DELETED)
			->or(
				fn() => $this->whereProAccountNumber($parentClass),
				fn() => $this->wherePrivateAccountNumber($parentClass)
			)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id')
			->find(fn($eProduct) => $eProduct->acceptUpdate());

		$refusal = self::getProductRefusal($class);

		foreach($cProduct as $eProduct) {
			$eProduct['properties'] = array_values(array_filter(self::PRODUCT_PROPERTIES, fn($property) => $eProduct[$property] === $parentClass));
			$eProduct['refusal'] = $refusal;
		}

		return $cProduct;

	}

	/**
	 * Au livre des recettes, toute vente part au compte de ventes et aucun code ne lit le compte d'un produit, que
	 * le produit refuse d'ailleurs de changer (`Product::acceptUpdateAccounting()`). Le déplacement et l'annulation
	 * laissent alors les produits où ils sont. Le régime est celui du jour du geste, comme pour la règle du produit.
	 */
	private static function isProductAccountIgnored(): bool {

		return \structure\Structure::getConnected()->isCashReceipts(\Clock::date());

	}

	private static function getProductRefusal(string $class): ?string {

		return SaleBreakdownLib::isRefusedForStructure(\structure\Structure::getConnected(), $class) ? 'breakdown' : NULL;

	}

	/**
	 * Le solde de ces écritures dans le sens du compte : au crédit pour un produit, au débit pour une charge.
	 */
	public static function sumOperations(\Collection $cOperation, string $class): float {

		$amount = 0.0;

		foreach($cOperation as $eOperation) {
			$amount += self::getOperationAmount($eOperation, $class);
		}

		return round($amount, 2);

	}

	private static function getOperationAmount(\journal\Operation $eOperation, string $class): float {

		$sign = AccountLabelLib::isFromClass($class, AccountSetting::PRODUCT_ACCOUNT_CLASS) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		return ($eOperation['type'] === $sign) ? $eOperation['amount'] : -$eOperation['amount'];

	}

	public static function sumCashes(\Collection $cCash): float {

		$amount = 0.0;

		foreach($cCash as $eCash) {
			$amount += self::getCashAmount($eCash);
		}

		return round($amount, 2);

	}

	/**
	 * Une ligne de cahier impute son montant hors taxes au compte, ou son montant entier quand elle n'a pas de TVA.
	 */
	private static function getCashAmount(\cash\Cash $eCash): float {

		return $eCash['amountExcludingVat'] ?? $eCash['amountIncludingVat'];

	}

	/**
	 * La raison que partagent toutes les écritures qui en portent une, NULL quand aucune n'en porte ou qu'elles
	 * en portent plusieurs : une raison commune se dit une fois dans la pesée, au lieu de se répéter sur chaque ligne.
	 */
	private static function getCommonReason(\Collection $cOperation, string $property): ?string {

		$reasons = array_unique(array_filter($cOperation->getColumn($property), fn($reason) => $reason !== NULL));

		if(count($reasons) === 1) {
			return reset($reasons);
		}

		return NULL;

	}

	/**
	 * Les écritures par mois (`AAAA-MM`), chacune avec ce qu'elle déplace : le total d'un mois ne compte pas
	 * les écritures qui restent sur le compte parent.
	 *
	 * @return array<string, array{cOperation: \Collection, nMovable: int, amount: float}>
	 */
	public static function groupOperationsByMonth(\Collection $cOperation, string $class): array {

		$groups = [];

		foreach($cOperation as $eOperation) {
			$month = mb_substr($eOperation['date'], 0, 7);
			$groups[$month] ??= ['cOperation' => new \Collection(), 'amount' => 0.0];
			$groups[$month]['cOperation'][$eOperation['id']] = $eOperation;
		}

		foreach($groups as $month => $group) {
			$cOperationMovable = self::filterMovable($group['cOperation']);
			$groups[$month]['nMovable'] = $cOperationMovable->count();
			$groups[$month]['amount'] = self::sumOperations($cOperationMovable, $class);
		}

		return $groups;

	}

	/**
	 * @return array<int, array{eFinancialYear: \financialYear\FinancialYear, cCash: \Collection, nMovable: int, amount: float}>
	 */
	public static function groupCashesByFinancialYear(\Collection $cCash, \Collection $cFinancialYear): array {

		$groups = [];

		foreach($cFinancialYear as $eFinancialYear) {

			$cCashFinancialYear = $cCash->find(fn($eCash) => $eCash['date'] >= $eFinancialYear['startDate'] and $eCash['date'] <= $eFinancialYear['endDate']);

			if($cCashFinancialYear->notEmpty()) {

				$cCashMovable = self::filterMovable($cCashFinancialYear);

				$groups[$eFinancialYear['id']] = [
					'eFinancialYear' => $eFinancialYear,
					'cCash' => $cCashFinancialYear,
					'nMovable' => $cCashMovable->count(),
					'amount' => self::sumCashes($cCashMovable),
				];

			}

		}

		return $groups;

	}

	/**
	 * Pose sur un compte du plan son parent (`eAccountParent`) et ce qui peut le rejoindre (`movable`). `movable`
	 * reste NULL quand `Account::isAncillaryWritable()`, `isIncomeClass()` ou `acceptMoveAncillary()` le refuse, ou
	 * que `isMovable()` ne trouve rien à déplacer.
	 */
	public static function fillMovable(Account $eAccount): void {

		$eAccount['movable'] = NULL;

		if(Account::isAncillaryWritable() === FALSE or $eAccount->isIncomeClass() === FALSE) {
			return;
		}

		$eAccount['eAccountParent'] = AccountLib::getParent($eAccount);

		if($eAccount->acceptMoveAncillary() === FALSE) {
			return;
		}

		$movable = self::getMovable($eAccount);

		if(self::isMovable($movable)) {
			$eAccount['movable'] = $movable;
		}

	}

	public static function hasMovable(Account $eAccount): bool {

		return self::isMovable(self::getMovable($eAccount));

	}

	public static function isMovable(array $movable): bool {

		return ($movable['nOperationMovable'] + $movable['nCashMovable'] + $movable['nProductMovable'] > 0);

	}

	/**
	 * Déplace ce qui a été coché et qui peut l'être : les ids postés sont refiltrés par ce que `getMovable()`
	 * retient, un POST pouvant nommer une écriture verrouillée ou d'une autre structure.
	 */
	public static function move(Account $eAccount, array $operationIds, array $cashIds, array $productIds): AncillaryMove {

		$movable = self::getMovable($eAccount);

		$cOperation = $movable['cOperationMovable']->find(fn($eOperation) => in_array($eOperation['id'], $operationIds));

		// Une ligne importée n'a pas de case : elle part si toutes ses écritures sont cochées, et les retient sinon
		$cCash = new \Collection();

		foreach($movable['cCashMovable'] as $eCash) {

			if($eCash['followsOperations'] === FALSE) {

				if(in_array($eCash['id'], $cashIds)) {
					$cCash[$eCash['id']] = $eCash;
				}

				continue;

			}

			$cOperationLinked = $movable['cOperation']->find(fn($eOperation) => $eOperation['hash'] === $eCash['accountingHash']);

			if($cOperationLinked->find(fn($eOperation) => $cOperation->offsetExists($eOperation['id']) === FALSE)->empty()) {
				$cCash[$eCash['id']] = $eCash;
			} else {
				foreach($cOperationLinked as $eOperation) {
					$cOperation->offsetUnset($eOperation['id']);
				}
			}

		}

		$cProduct = $movable['cProductMovable']->find(fn($eProduct) => in_array($eProduct['id'], $productIds));

		if($cOperation->empty() and $cCash->empty() and $cProduct->empty()) {
			\Fail::log('AncillaryMove::empty');
			return new AncillaryMove();
		}

		$retainedIds = $cOperation->getIds();

		$eAncillaryMove = new AncillaryMove([
			'account' => $eAccount,
			'parentClass' => $movable['eAccountParent']['class'],
			'operations' => $retainedIds,
			'cashes' => $cCash->makeArray(fn($eCash) => $eCash['accountingHash'], preserveKeys: TRUE),
			'products' => $cProduct->makeArray(fn($eProduct) => $eProduct['properties'], preserveKeys: TRUE),
			'status' => AncillaryMove::DONE,
		]);

		AncillaryMove::model()->beginTransaction();

		try {

			// Les produits d'abord : leur build() peut refuser, et rien ne doit alors avoir bougé
			self::moveProducts($cProduct, $eAccount['class']);

			\journal\OperationLib::moveAccount($cOperation, $eAccount['class']);
			\cash\CashLib::moveAccount($cCash, $eAccount['class']);

			parent::create($eAncillaryMove);

		} catch(\Throwable $e) {

			AncillaryMove::model()->rollBack();

			throw $e;

		}

		AncillaryMove::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_ANCILLARY_MOVE, [
			'account' => $eAccount,
			'parentClass' => $eAncillaryMove['parentClass'],
			'nOperation' => $cOperation->count(),
			'nCash' => $cCash->count(),
			'nProduct' => $cProduct->count(),
		]);

		return $eAncillaryMove;

	}

	private static function moveProducts(\Collection $cProduct, string $class): void {

		foreach($cProduct as $eProduct) {

			$fw = new \FailWatch();

			$eProduct->build($eProduct['properties'], array_fill_keys($eProduct['properties'], $class));

			$fw->validate();

			\product\ProductLib::update($eProduct, $eProduct['properties']);

		}

	}

	/**
	 * Les déplacements de l'exercice qu'on peut encore annuler, pour la carte du plan comptable.
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return AncillaryMove::model()
			->select(AncillaryMove::getSelection())
			->whereAccount('IN', new AccountModel()->select('id')->whereFinancialYear($eFinancialYear)->getSql())
			->whereStatus(AncillaryMove::DONE)
			->sort(['createdAt' => SORT_DESC])
			->getCollection(index: 'id');

	}

	/**
	 * Ce que l'annulation remettrait sur le compte parent, et ce qui reste sur le sous-compte, par raison.
	 *
	 * Le critère est le compte, jamais `updatedAt` : un libellé corrigé depuis n'empêche pas de remettre
	 * l'écriture, un compte changé à la main l'empêche. Une écriture revient aux mêmes conditions qu'elle
	 * est partie (`acceptMoveAccount()`) : validée, lettrée ou liée à une immobilisation depuis, elle reste.
	 * Une ligne de cahier, qui n'a pas d'`updatedAt`, se compare par son `accountingHash` : importée depuis
	 * le déplacement, elle a ses écritures sur le sous-compte et doit y rester avec elles. Comme au
	 * déplacement, une ligne importée et ses écritures reviennent ensemble ou restent ensemble. Une ligne
	 * d'un exercice clos depuis reste, comme l'écriture : au livre des recettes, elle est le livre de cet exercice.
	 * Au livre des recettes (`isProductAccountIgnored()`), aucun produit ne revient : ils sont tous comptés en
	 * `nProductCashReceipts`, et `nProductStaying` ne compte que les produits supprimés ou changés depuis.
	 *
	 * La raison que partagent toutes les écritures qui restent est remontée en `gap`, et en `refusal` quand
	 * c'est un verrou : un verrou ne se dit qu'avec sa propre raison, faute de quoi `gap` reste NULL.
	 *
	 * @return array{cOperation: \Collection, cCash: \Collection, cProduct: \Collection, cOperationStaying: \Collection, nProductStaying: int, nProductCashReceipts: int, gaps: array<string, int>, gap: ?string, refusal: ?string, cFinancialYearClosed: \Collection}
	 */
	public static function getCancellable(AncillaryMove $e): array {

		$e->expects(['account' => ['class'], 'parentClass', 'operations', 'cashes', 'products']);

		$class = $e['account']['class'];

		$gaps = [
			self::GAP_DELETED => 0,
			self::GAP_LOCKED => 0,
			self::GAP_CLOSED => 0,
			self::GAP_CHANGED => 0,
			self::GAP_IMPORTED => 0,
			self::GAP_REFUSED => 0,
		];

		$cOperationAll = \journal\Operation::model()
			->select([
				'id', 'hash', 'date', 'document', 'description', 'amount', 'type', 'number', 'lettering', 'accountNumber',
				'financialYear' => \financialYear\FinancialYear::getSelection(),
				'cOperationAsset' => \journal\OperationAssetLib::delegateByOperation(),
			])
			->whereId('IN', $e['operations'])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$gaps[self::GAP_DELETED] += count($e['operations']) - $cOperationAll->count();

		$cOperation = new \Collection();
		$cOperationStaying = new \Collection();

		foreach($cOperationAll as $eOperation) {

			$eOperation['refusal'] = $eOperation->getAncillaryMoveRefusal();

			if($eOperation['financialYear']->acceptAdd() === FALSE) {
				$eOperation['gap'] = self::GAP_CLOSED;
			} else if($eOperation->acceptMoveAccount() === FALSE) {
				$eOperation['gap'] = self::GAP_LOCKED;
			} else if($eOperation['accountNumber'] !== $class) {
				$eOperation['gap'] = self::GAP_CHANGED;
			} else {
				$cOperation[$eOperation['id']] = $eOperation;
				continue;
			}

			$gaps[$eOperation['gap']]++;
			$cOperationStaying[$eOperation['id']] = $eOperation;

		}

		$cashIds = array_keys($e['cashes']);

		$cCashAll = \cash\Cash::model()
			->select(['id', 'date', 'accountNumber', 'accountingHash', 'status'])
			->whereId('IN', $cashIds)
			->getCollection(index: 'id');

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();

		$cCash = new \Collection();

		foreach($e['cashes'] as $cashId => $accountingHash) {

			if($cCashAll->offsetExists($cashId) === FALSE or $cCashAll[$cashId]['status'] === \cash\Cash::DELETED) {
				$gaps[self::GAP_DELETED]++;
				continue;
			}

			// Une ligne n'a pas d'exercice en base : son exercice est celui qui couvre sa date, jugé comme celui d'une écriture
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($cCashAll[$cashId]['date'], $cFinancialYearAll);

			if($eFinancialYear->empty() or $eFinancialYear->acceptAdd() === FALSE) {
				$gaps[self::GAP_CLOSED]++;
			} else if($cCashAll[$cashId]['accountNumber'] !== $class) {
				$gaps[self::GAP_CHANGED]++;
			} else if($cCashAll[$cashId]['accountingHash'] !== $accountingHash) {
				$gaps[self::GAP_IMPORTED]++;
			} else if($accountingHash !== NULL and $cOperationStaying->find(fn($eOperation) => $eOperation['hash'] === $accountingHash)->notEmpty()) {

				$gaps[self::GAP_LOCKED]++;

				foreach($cOperation->find(fn($eOperation) => $eOperation['hash'] === $accountingHash) as $eOperation) {

					$eOperation['refusal'] = 'cash';
					$eOperation['gap'] = self::GAP_LOCKED;
					$gaps[self::GAP_LOCKED]++;

					$cOperation->offsetUnset($eOperation['id']);
					$cOperationStaying[$eOperation['id']] = $eOperation;

				}

			} else {
				$cCash[$cashId] = $cCashAll[$cashId];
			}

		}

		// Au livre des recettes, les produits restent sur le sous-compte et l'annulation les annonce : si la structure
		// repasse au réel, ils y vendront, et l'annulation est le dernier moment où cela se voit
		$isProductAccountIgnored = self::isProductAccountIgnored();
		$products = $isProductAccountIgnored ? [] : $e['products'];
		$productIds = array_keys($products);

		$cProductAll = \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $productIds)
			->getCollection(index: 'id');

		$cProduct = new \Collection();
		$productRefusal = ($products === []) ? NULL : self::getProductRefusal($e['parentClass']);
		$nProductStaying = 0;
		$nProductCashReceipts = $isProductAccountIgnored ? count($e['products']) : 0;

		foreach($products as $productId => $properties) {

			if($cProductAll->offsetExists($productId) === FALSE or $cProductAll[$productId]->acceptUpdate() === FALSE) {
				$gaps[self::GAP_DELETED]++;
				$nProductStaying++;
				continue;
			}

			if($productRefusal !== NULL) {
				$gaps[self::GAP_REFUSED]++;
				continue;
			}

			$eProduct = $cProductAll[$productId];
			$eProduct['properties'] = array_values(array_filter($properties, fn($property) => $eProduct[$property] === $class));

			if($eProduct['properties'] === []) {
				$gaps[self::GAP_CHANGED]++;
				$nProductStaying++;
			} else {
				$cProduct[$productId] = $eProduct;
			}

		}

		$gap = self::getCommonReason($cOperationStaying, 'gap');
		$refusal = self::getCommonReason($cOperationStaying, 'refusal');

		if($gap === self::GAP_LOCKED and $refusal === NULL) {
			$gap = NULL;
		}

		// La phrase commune remplace l'annotation « exercice 2024 clos » de chaque ligne : elle nomme donc les exercices, du plus ancien au plus récent.
		// L'ordre vient des écritures, lues par date : une écriture ajoutée ensuite par sa ligne de caisse porte GAP_LOCKED, et la raison n'est alors plus commune
		$cFinancialYearClosed = new \Collection();

		if($gap === self::GAP_CLOSED) {
			foreach($cOperationStaying as $eOperation) {
				$cFinancialYearClosed[$eOperation['financialYear']['id']] = $eOperation['financialYear'];
			}
		}

		return [
			'cOperation' => $cOperation,
			'cCash' => $cCash,
			'cProduct' => $cProduct,
			'cOperationStaying' => $cOperationStaying,
			'nProductStaying' => $nProductStaying,
			'nProductCashReceipts' => $nProductCashReceipts,
			'gaps' => $gaps,
			'gap' => $gap,
			'refusal' => $refusal,
			'cFinancialYearClosed' => $cFinancialYearClosed,
		];

	}

	public static function cancel(AncillaryMove $e): void {

		$cancellable = self::getCancellable($e);

		$e['status'] = AncillaryMove::CANCELLED;
		$e['cancelledAt'] = \Clock::datetime();
		$e['cancelledBy'] = \user\ConnectionLib::getOnline();

		AncillaryMove::model()->beginTransaction();

		try {

			self::moveProducts($cancellable['cProduct'], $e['parentClass']);

			\journal\OperationLib::moveAccount($cancellable['cOperation'], $e['parentClass']);
			\cash\CashLib::moveAccount($cancellable['cCash'], $e['parentClass']);

			parent::update($e, ['status', 'cancelledAt', 'cancelledBy']);

		} catch(\Throwable $exception) {

			AncillaryMove::model()->rollBack();

			throw $exception;

		}

		AncillaryMove::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_ANCILLARY_CANCEL, [
			'account' => $e['account'],
			'parentClass' => $e['parentClass'],
			'nOperation' => $cancellable['cOperation']->count(),
			'nCash' => $cancellable['cCash']->count(),
			'nProduct' => $cancellable['cProduct']->count(),
		]);

	}

}
?>
