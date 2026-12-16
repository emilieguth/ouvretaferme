<?php
namespace catalog;

class Catalog_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->list(
			'catalogList',
			[
				'?type' => Catalog::getValidator('type'),
				'?status' => Catalog::getValidator('status'),
			]
		);

		$this->create('catalog');
		$this->read('catalog/{id}');
		$this->update('catalog/{id}');
		$this->delete('catalog/{id}');

		$this->element(
			'catalog\Catalog',
			fn() => [
				'id', 'name', 'comment', 'type', 'availability', 'status'
			]
		);

	}

	public function getList(\ApiData $data): CatalogModel {

		return $this->getNewModel($data)
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): CatalogModel {

		return new CatalogModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Catalog {

		return new Catalog([
			'structure' => $data->eStructure
		]);

	}

}
?>
