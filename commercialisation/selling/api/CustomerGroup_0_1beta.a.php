<?php
namespace selling;

class CustomerGroup_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		$this->list(
			'customerGroupList',
			[
				'?type' => CustomerGroup::getValidator('type'),
			]
		);

		$this->create('customerGroup');
		$this->read('customerGroup/{id}');
		$this->update('customerGroup/{id}');
		$this->delete('customerGroup/{id}');

		$this->element(
			'selling\CustomerGroup',
			fn() => [
				'id', 'name', 'type', 'color'
			]
		);

	}

	/**
	 * La page des groupes de clients ne s'ouvre qu'à qui gère la structure (`CustomerGroup::canRead()`). `ModuleApi`
	 * ne juge que le droit d'un geste d'écriture, `CustomerGroup::canWrite()` : la lecture se garde ici.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): CustomerGroupModel {

		return $this->getNewModel($data)
			->whereType(fn() => $data->get('type'), if: $data->exists('type'));

	}

	public function getNewModel(\ApiData $data): CustomerGroupModel {

		return new CustomerGroupModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): CustomerGroup {

		return new CustomerGroup([
			'structure' => $data->eStructure
		]);

	}

}
?>
