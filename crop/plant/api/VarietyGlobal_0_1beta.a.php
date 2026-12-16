<?php
namespace plant;

/**
 * Le référentiel national des variétés, sans structure : une liste de l'API ne se passe d'une borne
 * de structure que pour un référentiel national. Il se lit parce que `reference` de
 * `plantVarietyList` le désigne, et cette classe n'a aucune route d'écriture.
 * `?plant` ne fait que restreindre : ce qui sort reste du référentiel.
 */
class VarietyGlobal_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list(
			'plantVarietyListGlobal',
			[
				'?plant' => \reference\PlantVariety::getValidator('plant')
			]
		);

		$this->element(
			'reference\PlantVariety',
			fn() => ['id', 'name', 'fqn', 'plant', 'tags']
		);

	}

	public function getNewModel(\ApiData $data): \reference\PlantVarietyModel {

		return new \reference\PlantVarietyModel()
			->wherePlant(fn() => $data->get('plant'), if: $data->exists('plant'));

	}

	public function getNewElement(\ApiData $data): \reference\PlantVariety {

		return new \reference\PlantVariety();

	}

}
?>
