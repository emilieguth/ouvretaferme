<?php
namespace structure;

class Production_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'structure';

	public function __construct() {

		$this->list('productionList');

		// Les productions de la structure, un réglage, s'écrivent par qui l'administre, jamais sous un jeton OAuth
		// (`Production::canAdminister()`).
		$this->create('production', addValidate: ['canAdminister']);
		$this->read('production/{id}');
		$this->update('production/{id}', addValidate: ['canAdminister']);
		$this->delete('production/{id}', addValidate: ['canAdminister']);

		$this->element(
			'structure\Production',
			fn() => [
				'id', 'fqn',
				'area', 'areaGreenhouse', 'mechanisation',
				'organic', 'startedAt', 'description',
				'status'
			]
		);

	}

	public function getNewModel(\ApiData $data): ProductionModel {

		return new \structure\ProductionModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Production {

		return new \structure\Production([
			'structure' => $data->eStructure
		]);

	}

}
?>
