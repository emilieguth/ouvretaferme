<?php
namespace shop;

class RangeLib extends RangeCrud {

	private static ?\Collection $cCatalogOnline = NULL;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['catalog', 'status', 'datesList'];
	}

	/**
	 * Ce qu'un rattachement laisse changer une fois posé : le catalogue et les ventes visées ne se
	 * reprennent pas, on retire et on recommence. L'écran passe par deux actions à liste explicite
	 * (doUpdateStatus, doUpdateDepartment) qui ne consultent pas cette méthode ; l'API s'y appuie.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['status', 'department'];
	}

	public static function create(Range $e): void {

		Range::model()->beginTransaction();

			// Le `try` ne couvre que l'insertion, et c'est ce qui rend vraie la raison du `commit()`
			// ci-dessous : une seule instruction dedans, donc rien que la clé dupliquée laisse à demi
			// écrit. L'élargir à la boucle qui suit ferait dépendre cette raison des index d'une autre
			// table.
			try {
				parent::create($e);
			} catch(\DuplicateException) {

				// ⚠️ `commit()` et non `rollBack()`, qui remet toute la pile à zéro et emporterait la
				// transaction d'un appelant qui nous englobe. Il n'y a rien à défaire, InnoDB annulant
				// la seule instruction que la clé dupliquée a refusée. Sans ce commit, la pile reste à
				// un cran de plus et le COMMIT de l'appelant ne part jamais.
				Range::model()->commit();

				Range::fail('duplicate');

				return;

			}

			foreach($e['cDate'] as $eDate) {
				\shop\DateLib::updateCatalog($eDate, $e['catalog'], TRUE);
			}

		Range::model()->commit();

	}

	public static function getOnlineCatalogs(): \Collection {

		if(self::$cCatalogOnline === NULL) {

			// Le catalogue d'un partenaire s'ouvre à qui vend dans sa propre structure, pas à tout membre
			// (décidé le 2026-11-20) : il montre les prix, le stock et les offres inactives.
			$cStructure = new \Collection();

			foreach(\structure\StructureLib::getOnline() as $cStructureByType) {
				foreach($cStructureByType as $eStructure) {
					if($eStructure->canSelling()) {
						$cStructure[] = $eStructure;
					}
				}
			}

			if($cStructure->empty()) {
				return new \Collection();
			}

			$cShop = Shop::model()
				->select('id')
				->whereStructure('IN', $cStructure)
				->whereShared(TRUE)
				->getCollection()
				->mergeCollection(
					Share::model()
						->select('shop')
						->whereStructure('IN', $cStructure)
						->getColumn('shop')
				);

			if($cShop->empty()) {
				return new \Collection();
			}

			self::$cCatalogOnline ??= Range::model()
				->whereShop('IN', $cShop)
				->getColumn('catalog');

		}

		return self::$cCatalogOnline;

	}

	public static function getByShop(Shop $eShop): \Collection {

		return Range::model()
			->select(Range::getSelection())
			->whereShop($eShop)
			->getCollection(index: ['structure', 'catalog']);

	}

	public static function hasCatalog(Shop $eShop, \catalog\Catalog $eCatalog): bool {

		return Range::model()
			->whereShop($eShop)
			->whereCatalog($eCatalog)
			->exists();

	}

	public static function dissociate(Range $eRange, bool $removeFromDate): void {

		$eRange->expects(['shop']);

		Range::model()->beginTransaction();

			if($removeFromDate) {

				Date::model()
					->whereShop($eRange['shop'])
					->where('JSON_CONTAINS(catalogs, \''.$eRange['catalog']['id'].'\')')
					->update([
						'catalogs' => new \Sql(Date::model()->pdo()->api->jsonRemove('catalogs', $eRange['catalog']['id']))
					]);

			}

			self::delete($eRange);

		Range::model()->commit();


	}

}
