<?php
namespace catalog;

class CatalogLib extends CatalogCrud {

	use \ModuleDeferred;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'type', 'availability'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'comment', 'availability'];
	}

	public static function create(Catalog $e): void {

		try {
			Catalog::model()->insert($e);
		} catch(\DuplicateException) {
			Catalog::fail('name.duplicate');
		}

	}

	public static function update(Catalog $e, array $properties): void {

		Catalog::model()->beginTransaction();

			try {
				parent::update($e, $properties);
			} catch(\DuplicateException) {
				Catalog::fail('name.duplicate');
				// L'écriture refusée n'a rien écrit, et rollBack() viderait toute la pile, transaction de l'appelant comprise
				Catalog::model()->commit();
				return;
			}

			if(
				in_array('availability', $properties) and
				$e['availability'] === Catalog::STOCK
			) {

				Offer::model()
					->whereCatalog($e)
					->update([
						'available' => NULL
					]);

			}

		Catalog::model()->commit();

	}

	public static function deferred(\structure\Structure $eStructure): \Collection {

		$callback = fn() => Catalog::model()
			->select(Catalog::getSelection())
			->whereStructure($eStructure)
			->sort([
				'name' => SORT_ASC
			])
			->getCollection(index: 'id');

		return self::getCache($eStructure['id'], $callback);

	}

	public static function getByStructure(\structure\Structure $eStructure, ?string $type = NULL, array $onlyIds = []): \Collection {

		return self::deferred($eStructure)
			->find(fn($eCatalog) => (
				$eCatalog['status'] === Catalog::ACTIVE and
				($type === NULL or $eCatalog['type'] === $type) and
				($onlyIds === [] or in_array($eCatalog['id'], $onlyIds))
			));

	}

	public static function getForMarket(\structure\Structure $eStructure, array $onlyIds = []): \Collection {

		$cCatalog = self::getByStructure($eStructure, Catalog::PRIVATE, onlyIds: $onlyIds);
		$cCatalog->setColumn('selected', FALSE);

		return $cCatalog;

	}

	public static function getForShop(\shop\Shop $eShop, ?string $type = NULL, array $onlyIds = [], ?array &$defaultCatalogs = NULL): \Collection {

		if($eShop['shared']) {

			$cRange = \shop\Range::model()
				->select([
					'status',
					'catalog' => Catalog::getSelection() + [
						'structure' => \structure\StructureElement::getSelection()
					],
				])
				->whereCatalog('IN', $onlyIds, if: $onlyIds)
				->whereShop($eShop)
				->getCollection();

			$cCatalog = new \Collection();
			$defaultCatalogs ??= [];

			foreach($cRange as $eRange) {

				$cCatalog[$eRange['catalog']['id']] = $eRange['catalog'];

				if($eRange['status'] === \shop\Range::AUTO) {
					$defaultCatalogs[] = $eRange['catalog']['id'];
				}

			}

			$cCatalog->sort(['structure' => ['name'], 'name'], natural: TRUE);

		} else {

			$cCatalog = self::getByStructure($eShop['structure'], $type, onlyIds: $onlyIds);
			$cCatalog->setColumn('selected', FALSE);

		}

		return $cCatalog;

	}

	public static function getForRange(\structure\Structure $eStructure, \shop\Shop $eShop): \Collection {

		$cCatalogUsed = \shop\Range::model()
			->whereStructure($eStructure)
			->whereShop($eShop)
			->getColumn('catalog');

		return Catalog::model()
			->select(Catalog::getSelection())
			->whereId('NOT IN', $cCatalogUsed, if: $cCatalogUsed->notEmpty())
			->whereStructure($eStructure)
			->whereType($eShop['type'])
			->whereStatus(Catalog::ACTIVE)
			->sort([
				'name' => SORT_ASC
			])
			->getCollection(index: 'id');

	}

	public static function getDefaultAvailability(\structure\Structure $eStructure): string {

		return Catalog::model()
			->whereStructure($eStructure)
			->whereStatus(Catalog::ACTIVE)
			->sort(['id' => SORT_DESC])
			->getValue('availability') ?? Catalog::model()->getDefaultValue('availability');

	}

	public static function duplicate(Catalog $eCatalog): Catalog {

		$eCatalog->expects(['duplicateOf']);

		Catalog::model()->beginTransaction();

			self::create($eCatalog);

			$cOffer = OfferLib::getForDuplicateByCatalog($eCatalog['duplicateOf']);
			$cOfferNew = new \Collection();

			// Les têtes de famille en premier : `variantOf` est un id, une sous-ligne ne peut donc
			// nommer la sienne qu'une fois celle-ci insérée dans le nouveau catalogue. Le
			// repointage est explicite parce que rien ne le rattraperait : OfferLib::create() reçoit
			// ici un élément cloné, et une clé étrangère valide vers le catalogue d'origine ne se
			// distingue d'une bonne par aucune contrainte.
			foreach($cOffer as $eOffer) {

				if($eOffer->isFamily() === FALSE) {
					continue;
				}

				$eOfferNew = OfferLib::getClone($eOffer);
				$eOfferNew['catalog'] = $eCatalog;

				OfferLib::create($eOfferNew);

				$cOfferNew[$eOffer['id']] = $eOfferNew;

			}

			foreach($cOffer as $eOffer) {

				if($eOffer->isFamily()) {
					continue;
				}

				$eOfferNew = OfferLib::getClone($eOffer);
				$eOfferNew['catalog'] = $eCatalog;

				if(
					$eOffer['variantOf']->notEmpty() and
					$cOfferNew->offsetExists($eOffer['variantOf']['id'])
				) {
					$eOfferNew['variantOf'] = $cOfferNew[$eOffer['variantOf']['id']];
				} else {
					$eOfferNew['variantOf'] = new Offer();
				}

				OfferLib::create($eOfferNew);

				$cOfferNew[$eOffer['id']] = $eOfferNew;

			}

		Catalog::model()->commit();

		return $eCatalog;

	}

	public static function buildDuplicate(Catalog $eCatalog, array $input): Catalog {

		$eCatalogNew = self::getClone($eCatalog);
		$eCatalogNew->build(['name'], $input, new \PropertyList('create'));

		return $eCatalogNew;

	}

	protected static function getClone(Catalog $eCatalog): Catalog {

		$propertiesExclude = [
			'id', 'name', 'offers'
		];

		$propertiesKeep = array_diff(
			Catalog::model()->getProperties(),
			$propertiesExclude
		);

		$eCatalog->expects($propertiesKeep);

		$eCatalogNew = new Catalog($eCatalog->extracts($propertiesKeep));
		$eCatalogNew['duplicateOf'] = $eCatalog;

		return $eCatalogNew;

	}

	public static function delete(Catalog $e): void {

		$e->expects(['structure']);

		Catalog::model()->beginTransaction();

		\shop\Department::model()
			->where('JSON_CONTAINS(catalogs, \''.$e['id'].'\')')
			->update([
				'catalogs' => new \Sql(\shop\Department::model()->pdo()->api->jsonRemove('catalogs', $e['id']))
			]);

		\shop\Range::model()
			->whereCatalog($e)
			->delete();

		\selling\Item::model()
			->whereStructure($e['structure'])
			->whereCatalog($e)
			->update([
				'catalog' => new Catalog()
			]);

		if(
			// Un produit a déjà été créé avec ce catalogue
			Offer::model()
				->whereCatalog($e)
				->exists() or
			// Une date a déjà été créée avec ce catalogue
			\shop\Date::model()
				->where('JSON_CONTAINS(catalogs, \''.$e['id'].'\')')
				->exists()
		) {

			Catalog::model()->update($e, [
				'name' => NULL,
				'status' => Catalog::DELETED,
			]);

		} else {
			Catalog::model()->delete($e);
		}

		Catalog::model()->commit();

	}

	public static function synchronizePrices(Catalog $e): void {

		// Avec les têtes : une famille se synchronise par sa tête, qui redescend ensuite sur ses
		// sous-lignes. Sans elles, le geste rendait son message de succès sans avoir touché une
		// seule ligne de famille.
		$cOffer = OfferLib::getByCatalog($e, onlyActive: FALSE, withFamily: TRUE);

		foreach($cOffer as $eOffer) {

			// Une sous-ligne dont le prix appartient à sa famille ne le détient pas : la rebrancher
			// sur celui de son produit lui donnerait un second propriétaire, et le « = » de l'écran
			// mentirait dès la prochaine écriture de la tête.
			if($eOffer->followsFamilyPrice()) {
				continue;
			}

			// Une tête qui ne tient pas le prix de sa famille est écartée par la condition suivante,
			// et non par une garde à elle : elle ne déclare aucune source. C'est ce qui referme le
			// prix mort du contenant descendu sur toute la famille — le geste annonçait l'avoir
			// alignée sur les prix de base des produits.
			if($eOffer['priceSource'] === Offer::OFFER) {

				$eOffer['oldPriceSource'] = $eOffer['priceSource'];
				$eOffer['priceSource'] = Offer::PRODUCT;

				OfferLib::update($eOffer, ['priceSource']);

			}

		}

	}

	public static function recalculate(Catalog $e): void {

		$e['offers'] = OfferLib::countByCatalog($e);

		Catalog::model()
			->select('offers')
			->update($e);

	}


}
?>