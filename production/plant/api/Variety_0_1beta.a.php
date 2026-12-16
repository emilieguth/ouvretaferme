<?php
namespace plant;

class Variety_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list(
			'plantVarietyList',
			[
				'?plant' => Variety::getValidator('plant')
			],
			get:
				fn($data) => $this->getNewModel($data)
					->whereStructure($data->eStructure)
		);

		$this->create('plantVariety');
		$this->read('plantVariety/{id}');
		$this->update('plantVariety/{id}');
		$this->delete('plantVariety/{id}');

		$this->element(
			'plant\Variety',
			fn(\ApiData $data, Variety $e) => array_merge(
				[
					'id', 'name', 'fqn', 'plant'
				],
				$e['structure']->empty() ? ['tags'] : ['reference', 'supplierSeed', 'supplierPlant', 'weightSeed1000', 'numberPlantKilogram', 'stock']
			)
		);

	}

	/**
	 * Sans structure, il ne reste ici que les variétés 1 et 2, que les tranches citent : elles se lisent
	 * mais ne s'écrivent pas. getById() sert aussi à update() et delete(), l'élargir sans distinguer la
	 * méthode laisserait n'importe quelle clé API les renommer pour toutes les structures.
	 */
	public function getNewModel(\ApiData $data): VarietyModel {

		if($data->routeInfo['requestMethod'] === 'GET') {

			$m = new VarietyModel()
				->or(
					fn() => $this->whereStructure($data->eStructure),
					fn() => $this->whereStructure(NULL),
				);

		} else {

			$m = new VarietyModel()->whereStructure($data->eStructure);

		}

		$m->wherePlant(fn() => $data->get('plant'), if: $data->exists('plant'));

		return $m;

	}

	public function getNewElement(\ApiData $data): Variety {

		return new Variety([
			'structure' => $data->eStructure
		]);

	}

}
?>
