<?php
namespace work;

class Supplier_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list('supplierList');

		$this->create('supplier');
		$this->read('supplier/{id}');
		$this->update('supplier/{id}');
		$this->delete('supplier/{id}');

		$this->element(
			'work\Supplier',
			fn() => [
				'id', 'name'
			]
		);

	}

	/**
	 * Les fournisseurs ne se lisent qu'à qui gère la structure (`Supplier::canRead()`). `ModuleApi` ne juge que les gestes
	 * d'écriture, que `Supplier::canWrite()` réserve à la même personne : la lecture se garde ici.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

	}

	public function getNewModel(\ApiData $data): SupplierModel {

		return new SupplierModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Supplier {

		return new Supplier([
			'structure' => $data->eStructure
		]);

	}

}
?>
