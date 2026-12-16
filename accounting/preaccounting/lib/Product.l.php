<?php
namespace preaccounting;

Class ProductLib {
	
	private static function filterForAccountingCheck(\structure\Structure $eStructure, \Search $search, bool $searchProblems = TRUE): \product\ProductModel {

		$profiles = self::getProfilesWithAccount($eStructure);

		if($searchProblems) {
			\product\Product::model()
				->wherePrivateAccountNumber(NULL)
				->whereProfile('NOT IN', $profiles, if: $profiles !== []);
		} else if($profiles !== []) {
			\product\Product::model()->or(
				fn() => $this->where('privateAccountNumber IS NOT NULL'),
				fn() => $this->whereProfile('IN', $profiles),
			);
		} else {
			\product\Product::model()->where('privateAccountNumber IS NOT NULL');
		}

		if($search->get('name')) {
			\product\Product::model()->whereName('LIKE', '%'.$search->get('name').'%');
		}

		if($search->get('profile')) {
			\product\Product::model()->where('m1.profile = '.\product\Product::model()->format($search->get('profile')));
		}

		if($search->get('plant')) {
			$cPlant = \plant\PlantLib::getFromQuery($search->get('plant'), $eStructure);
			\product\Product::model()->wherePlant('IN', $cPlant);
		}

		static $ids = [];

		$key = $eStructure['id'].'-'.$search->get('from').'-'.$search->get('to');

		$ids[$key] ??= self::getSoldProductIds($eStructure, $search);

		return \product\Product::model()
			->whereId('IN', $ids[$key])
			->whereStatus('IN', \product\Product::getManipulable());

	}

	/**
	 * Les profils auxquels la configuration donne un compte particulier : leurs produits le reçoivent à
	 * l'export (`\selling\Item::getAccountNumber()`), le pro s'y repliant faute de compte pro, et ne sont
	 * donc pas sans compte même quand ils n'en portent aucun.
	 */
	private static function getProfilesWithAccount(\structure\Structure $eStructure): array {

		$profiles = [];

		foreach($eStructure->conf(\account\Configuration::class)['profileAccountNumber'] as $profile => $accounts) {
			if(($accounts['privateAccountNumber'] ?? NULL) !== NULL) {
				$profiles[] = $profile;
			}
		}

		return \product\Product::getProfilesByAccounting($profiles);

	}

	/**
	 * Les produits vendus sur la période, une variante comptant pour sa tête de famille : elle ne porte
	 * aucun compte, c'est la tête qui le reçoit.
	 */
	private static function getSoldProductIds(\structure\Structure $eStructure, \Search $search): array {

		$productIds = \selling\Item::model()
			->where('m1.structure = '.$eStructure['id'])
			->option('index-force', ['structure', 'deliveredAt'])
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->join(\selling\Invoice::model(), 'm2.invoice = m3.id', 'LEFT')
			->or(
				fn() => $this->where('m3.id IS NULL'),
				fn() => $this->where('m3.date BETWEEN '.new \Sql(\selling\Item::model()->format($search->get('from')).' AND '.\selling\Item::model()->format($search->get('to')))),
			)
			->where('m1.deliveredAt BETWEEN '.new \Sql(\selling\Item::model()->format($search->get('from')).' AND '.\selling\Item::model()->format($search->get('to'))))
			->where('m1.status = '.\selling\Item::model()->format(\selling\Sale::DELIVERED))
			->whereProduct('!=', NULL)
			->getColumn(new \Sql('DISTINCT product', 'int'));

		// Un modèle neuf : `Product::model()` porte déjà les conditions que filterForAccountingCheck() y a posées
		return new \product\ProductModel()
			->whereId('IN', $productIds)
			->getColumn(new \Sql('DISTINCT IFNULL(variantOf, id)', 'int'));

	}

	/**
	 * Gets all the products linked to a sale but without any account
	 */
	public static function countForAccountingCheck(\structure\Structure $eStructure, \Search $search, bool $searchProblems = TRUE): int {

		return (self::filterForAccountingCheck($eStructure, $search, $searchProblems)
			->select(['count' => new \Sql('COUNT(DISTINCT(m1.id))', 'int')])
			->get()['count'] ?? 0);

	}

	public static function countForAccountingCheckByMonth(\structure\Structure $eStructure, \Search $search): \Collection {

		$profiles = self::getProfilesWithAccount($eStructure);

		$from = \selling\Item::model()->format($search->get('from'));
		$to = \selling\Item::model()->format($search->get('to'));

		return \selling\Item::model()
			->select(['month' => new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)', 'string'), 'count' => new \Sql('COUNT(DISTINCT m5.id)', 'int')])
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->join(\selling\Invoice::model(), 'm2.invoice = m3.id', 'LEFT')
			->join(\product\Product::model(), 'm1.product = m4.id')
			->join(new \product\ProductModel(), 'IFNULL(m4.variantOf, m4.id) = m5.id')
			->where('m1.structure = '.$eStructure['id'])
			->or(
				fn() => $this->where('m3.id IS NULL'),
				fn() => $this->where('m3.date BETWEEN '.new \Sql($from.' AND '.$to)),
			)
			->where('m1.deliveredAt BETWEEN '.new \Sql($from.' AND '.$to))
			->where('m1.status = '.\selling\Item::model()->format(\selling\Sale::DELIVERED))
			->where('m5.privateAccountNumber IS NULL')
			->where('m5.profile', 'NOT IN', $profiles, if: $profiles !== [])
			->where('m5.status IN ("'.join('", "', \product\Product::getManipulable()).'")')
			->group(['m1_month'])
			->getCollection(index: ['month']);

	}

	/**
	 * Gets all the products linked to a sale but without any account
	 * On est dans l'onglet product et il faut déterminer le sous onglet (catégorie / item / non catégorisé)
	 */
	public static function getForAccountingCheck(\structure\Structure $eStructure, \Search $search, int $nItemToCheck): array {

		$cCategories = \product\CategoryLib::getByStructure($eStructure, index: 'id');

		$cProduct = self::filterForAccountingCheck($eStructure, $search)
			->select(['category', 'count' => new \Sql('COUNT(DISTINCT(m1.id))')])
			->group('category')
			->getCollection(NULL, NULL, 'category');
		$productsByCategory = [];
		foreach($cProduct as $eProduct) {
			$productsByCategory[$eProduct['category']['id'] ?? 0] = $eProduct['count'];
		}

		if(get_exists('productTab')) {

			\session\SessionLib::set('preAccountingProductTab', GET('productTab'));
			$productTab = GET('productTab', 'string', '');

		} else {

			try {
				$productTab = \session\SessionLib::get('preAccountingProductTab');
			} catch(\Exception) {
				$productTab = \product\CategoryLib::getById(first(array_keys($productsByCategory)));
				\session\SessionLib::set('preAccountingProductTab', $productTab);
			}

		}

		if($productTab !== 'items' and empty($productsByCategory)) {
			$productTab = 'items';
			\session\SessionLib::set('preAccountingProductTab', 'items');
		}

		if($productTab === 'items' and $nItemToCheck > 0) {

			return [new \Collection(), $cCategories, $productsByCategory];

		} else if(is_string($productTab)) {

			if(in_array((int)$productTab, array_keys($productsByCategory)) === FALSE) {

				$productTab = first(array_keys($productsByCategory));
			}

			$productTab = \product\CategoryLib::getById($productTab);

		} else {

			if(
				($productTab->empty() and isset($productsByCategory[0]) === FALSE) or
				($productTab->notEmpty() and in_array($productTab['id'], array_keys($productsByCategory)) === FALSE)
			) {
				$productTab = first(array_keys($productsByCategory));
				$productTab = \product\CategoryLib::getById($productTab);
			}

		}

		\session\SessionLib::set('preAccountingProductTab', $productTab);

		$cProduct = self::filterForAccountingCheck($eStructure, $search)
			->select([
				'id' => new \Sql('DISTINCT(m1.id)'), 'name' => new \Sql('m1.name'),
				'proAccountNumber', 'privateAccountNumber',
				'proAccount?' => fn($e) => \account\Account::delegate($e, 'proAccountNumber'),
				'privateAccount?' => fn($e) => \account\Account::delegate($e, 'privateAccountNumber'),
				'category', 'reference', 'discountable',
				'vignette', 'plant' => ['fqn', 'vignette'], 'profile', 'structure', 'status', 'variety', 'frozen', 'variants', 'organic', 'qualities', 'additional', 'origin', 'distribution',
			])
			->whereCategory($productTab)
			->sort(['m1.name' => SORT_ASC])
			->getCollection();

		return [$cProduct, $cCategories, $productsByCategory];

	}
	
}
