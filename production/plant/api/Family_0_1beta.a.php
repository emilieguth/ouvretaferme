<?php
namespace plant;

class Family_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list('plantFamilyList');

		$this->read('plantFamily/{id}');

		$this->element(
			'reference\PlantFamily',
			fn() => [
				'id', 'name', 'fqn', 'color'
			]
		);

	}

	public function getNewModel(\ApiData $data): \reference\PlantFamilyModel {
		return new \reference\PlantFamilyModel();
	}

	public function getNewElement(\ApiData $data): \reference\PlantFamily {
		return new \reference\PlantFamily();
	}

}
?>
