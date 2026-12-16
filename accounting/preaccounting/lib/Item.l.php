<?php
namespace preaccounting;

Class ItemLib {

	/**
	 * Les articles d'abonnement sans compte de chaque structure, par période de livraison (`getPassItemsMissing()`) :
	 * l'écran de précomptabilité les compte puis les liste dans la même réponse. Leurs comptes se jugent à chaque
	 * lecture, sur la configuration et l'exercice du moment ; l'écriture d'un compte d'article ou de produit les vide
	 * (`clearCache()`).
	 */
	private static array $cItemPassByStructure = [];

	public static function clearCache(): void {
		self::$cItemPassByStructure = [];
	}

	public static function filterForAccountingCheck(\structure\Structure $eStructure, \Search $search): \selling\ItemModel {

		$salesId = SaleLib::getPaidSaleIdsForPeriod($eStructure, $search->get('from'), $search->get('to'));

		// Cas de ventes payées plus tard : il faut remonter sur la date de livraison
		$eSale = \selling\Sale::model()
			->select([
				'minDate' => new \Sql('MIN(deliveredAt)'),
				'maxDate' => new \Sql('MAX(deliveredAt)'),
			])
			->whereId('IN', $salesId)
			->get();

		// Articles pour lesquels il manque un numéro de compte
		return self::filterMissingAccount($eStructure, self::getPassItemsMissing($eStructure, [$eSale['minDate'], $eSale['maxDate']]))
			->where('m2.id IN ('.join(', ', $salesId).')', if: count($salesId) > 0)
			->where('m1.deliveredAt BETWEEN '.new \Sql(\selling\Item::model()->format($eSale['minDate']).' AND '.\selling\Item::model()->format($eSale['maxDate'])))
		;

	}

	/**
	 * Les articles sans compte, par une requête que l'appelant complète. Un article d'abonnement n'y entre que si l'un
	 * de ses produits n'a pas de compte, parmi `$passItemIds` (`getPassItemsMissing()`) : ses produits portent les leurs.
	 * L'appelant les lit avant d'ouvrir la requête, que `\selling\Item::model()` porterait dans la leur. `NULL` : la
	 * structure n'a pas les abonnements, et ses articles se jugent tous sur leur produit.
	 *
	 * @param ?list<int> $passItemIds
	 */
	private static function filterMissingAccount(\structure\Structure $eStructure, ?array $passItemIds): \selling\ItemModel {

		$mItem = \selling\Item::model()
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->join(\product\Product::model(), 'm1.product = m3.id', 'LEFT')
			->where('m1.structure = '.$eStructure['id'])
			->where('m3.id IS NULL OR (m3.status NOT IN ("'.join('", "', \product\Product::getManipulable()).'") AND m3.privateAccountNumber IS NULL)')
			->where('m1.accountNumber IS NULL');

		if($passItemIds !== NULL) {
			$mItem->where('m3.id IS NULL OR m3.profile != "'.\product\Product::PASS.'"'.($passItemIds === [] ? '' : ' OR m1.id IN ('.implode(', ', $passItemIds).')'));
		}

		return $mItem;

	}

	/**
	 * Les articles d'abonnement sans compte de la structure dont un produit au moins n'a pas de compte
	 * (`\selling\Item::hasAccountNumber()`), livrés dans `$deliveredAt` quand l'appelant les borne. La règle se tranche
	 * en PHP, comme dans `ResumeLib::getItemsWithoutAccount()`, et non en SQL : la cascade des comptes ne s'y récrit pas.
	 * Le compte particulier choisi pour les abonnements couvre tous les produits, le pro s'y repliant : aucune lecture.
	 * `NULL` pour une structure où les abonnements ne sont pas ouverts (`\pass\PassSetting::isActive()`), sans lecture :
	 * le compteur de toutes les autres ne paie rien pour eux. Ses articles d'abonnement s'y jugent alors sur le produit de
	 * l'offre, ce qui ne laisse passer aucun compte manquant, un produit sans compte prenant celui de l'offre.
	 *
	 * @return ?list<int>
	 */
	private static function getPassItemsMissing(\structure\Structure $eStructure, ?array $deliveredAt): ?array {

		if(\pass\PassSetting::isActive($eStructure) === FALSE) {
			return NULL;
		}

		if(($eStructure->conf(\account\Configuration::class)['profileAccountNumber'][\product\Product::PASS]['privateAccountNumber'] ?? NULL) !== NULL) {
			return [];
		}

		$key = implode('|', $deliveredAt ?? []);

		return (self::$cItemPassByStructure[$eStructure['id']][$key] ??= self::getItemsPass($eStructure, $deliveredAt))
			->find(fn(\selling\Item $eItem) => $eItem->hasAccountNumber() === FALSE)
			->getIds();

	}

	private static function getItemsPass(\structure\Structure $eStructure, ?array $deliveredAt): \Collection {

		$productIds = new \product\ProductModel()
			->whereStructure($eStructure)
			->whereProfile(\product\Product::PASS)
			->getColumn('id');

		// Sans vente payée sur la période, les bornes sont nulles et aucun article n'est livré entre elles
		if(
			$productIds === [] or
			($deliveredAt !== NULL and in_array(NULL, $deliveredAt, TRUE))
		) {
			return new \Collection();
		}

		return new \selling\ItemModel()
			->select([
				'id', 'structure', 'sale', 'type', 'deliveredAt', 'accountNumber', 'vatRate',
				'product' => [
					'profile', 'proAccountNumber', 'privateAccountNumber',
					'variantOf' => ['proAccountNumber', 'privateAccountNumber'],
				],
			])
			->whereProduct('IN', $productIds)
			->whereAccountNumber(NULL)
			->whereDeliveredAt('BETWEEN', $deliveredAt, if: $deliveredAt !== NULL)
			->getCollection();

	}

	public static function countForAccountingCheck(\structure\Structure $eStructure, \Search $search): int {

		return self::filterForAccountingCheck($eStructure, $search)
      ->select(['count' => new \Sql('COUNT(DISTINCT(m1.name))', 'int')])
			->get()['count'] ?? 0;

	}

	// Même règle que filterForAccountingCheck(), mais rattachée au mois du paiement pour la frise :
	// un article compte dans le mois où sa vente, ou la facture de sa vente, a été payée.
	// Deux requêtes plutôt qu'une jointure en OR sur payment : l'optimiseur ne sait pas l'indexer
	// et parcourt tous les paiements de la structure pour chaque article (52 s mesurées en prod).
	public static function countForAccountingCheckByMonth(\structure\Structure $eStructure, \Search $search): \Collection {

		$names = [];
		$passItemIds = self::getPassItemsMissing($eStructure, NULL);

		foreach(['m4.sale = m2.id', 'm2.invoice IS NOT NULL AND m4.invoice = m2.invoice'] as $on) {

			$cItemPaid = self::filterMissingAccount($eStructure, $passItemIds)
				->select(['month' => new \Sql('SUBSTRING(m4.paidAt, 1, 7)', 'string'), 'name'])
				->join(\payment\Payment::model(), $on)
				->where('m2.profile IN ("'.join('", "', [\selling\Sale::SALE, \selling\Sale::MARKET]).'")')
				->where('m4.structure = '.$eStructure['id'])
				->where('m4.status = "'.\payment\Payment::PAID.'"')
				->where('m4.paidAt BETWEEN '.\payment\Payment::model()->format($search->get('from')).' AND '.\payment\Payment::model()->format($search->get('to')))
				->group(['m1_month', 'm1_name'])
				->getCollection();

			foreach($cItemPaid as $eItemPaid) {
				$names[$eItemPaid['month']][$eItemPaid['name']] = TRUE;
			}

		}

		$cItem = new \Collection();

		foreach($names as $month => $list) {
			$cItem[$month] = new \selling\Item(['month' => $month, 'count' => count($list)]);
		}

		return $cItem;

	}

	public static function getForAccountingCheck(\structure\Structure $eStructure, \Search $search, string $type): \Collection {

		return self::filterForAccountingCheck($eStructure, $search, $type)
			->select([
				'name' => new \Sql('DISTINCT(m1.name)'),
			])
			->getCollection();
	}

}
