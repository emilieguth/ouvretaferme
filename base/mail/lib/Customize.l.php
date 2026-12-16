<?php
namespace mail;

class CustomizeLib extends CustomizeCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['subject', 'template'];
	}

	public static function getTemplateByStructure(\structure\Structure $eStructure, string $type): ?string {

		return Customize::model()
			->whereType($type)
			->whereStructure($eStructure)
			->getValue('template');

	}

	public static function getTemplateByShop(\shop\Shop $eShop, string $type): ?string {

		return Customize::model()
			->whereType($type)
			->whereShop($eShop)
			->getValue('template');

	}

	public static function getExisting(Customize $e): Customize {

		return Customize::model()
			->select(Customize::getSelection())
			->whereType($e['type'])
			->whereStructure($e['structure'])
			->whereShop($e['shop'])
			->get();

	}

	public static function getByType(\structure\Structure $eStructure, string $type): Customize {

		return Customize::model()
			->select(Customize::getSelection())
			->whereType($type)
			->whereStructure($eStructure)
			->whereShop(new \shop\Shop())
			->get();

	}

	public static function getByStructure(\structure\Structure $eStructure, \shop\Shop $eShop = new \shop\Shop()): \Collection {

		return Customize::model()
			->select(Customize::getSelection())
			->whereStructure($eStructure)
			->whereShop($eShop)
			->getCollection(index: 'type');

	}

	public static function create(Customize $e): void {

		Customize::model()->beginTransaction();

			Customize::model()
				->whereType($e['type'])
				->whereStructure($e['structure'])
				->whereShop($e['shop'])
				->delete();

			Customize::model()->insert($e);

		Customize::model()->commit();

	}

}
?>
