<?php
namespace selling;

/**
 * Les prix personnalisés : un prix sur un produit, pour un client ou pour un groupe de clients, et
 * jamais les deux à la fois (cf Grid::build(), callback 'group.orCustomer'). Le prix appliqué est
 * porté par price ; priceInitial ne sert qu'à afficher un prix barré, il reste vide sans remise.
 */
class Grid_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		$this->list(
			'customerPriceList',
			[
				'?customer' => Grid::getValidator('customer'),
				'?group' => Grid::getValidator('group'),
				'?product' => Grid::getValidator('product'),
			]
		);

		$this->create('customerPrice');
		$this->read('customerPrice/{id}');
		$this->update('customerPrice/{id}');
		$this->delete('customerPrice/{id}');

		$this->element(
			'selling\Grid',
			fn() => [
				'id', 'customer', 'group', 'product', 'price', 'priceInitial'
			]
		);

	}

	/**
	 * Les prix personnalisés ne se lisent qu'à qui gère la structure (`Grid::canRead()`). `ModuleApi` ne juge que le
	 * droit d'un geste d'écriture, `Grid::canWrite()` : la lecture se garde ici.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): GridModel {

		return $this->getNewModel($data)
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->whereGroup(fn() => $data->get('group'), if: $data->exists('group'))
			->whereProduct(fn() => $data->get('product'), if: $data->exists('product'));

	}

	public function getNewModel(\ApiData $data): GridModel {

		return new GridModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Grid {

		return new Grid([
			'structure' => $data->eStructure
		]);

	}

}
?>
