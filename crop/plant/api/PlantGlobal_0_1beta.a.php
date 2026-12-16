<?php
namespace plant;

/**
 * Le référentiel national des espèces : une liste de l'API ne se passe d'une borne de structure que pour un référentiel
 * national. Il se lit parce que `reference` de `plantList` le désigne, et cette classe n'a aucune route d'écriture.
 */
class PlantGlobal_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list('plantListGlobal');

		$this->element(
			'reference\Plant',
			fn() => ['id', 'fqn', 'name', 'cycle', 'color', 'family', 'usageVegetable', 'usageFruit', 'usageSmallFruit', 'usageFlower', 'usageAromatic', 'usageMushroom', 'usageField']
		);

	}

	public function getNewModel(\ApiData $data): \reference\PlantModel {

		return new \reference\PlantModel();

	}

	public function getNewElement(\ApiData $data): \reference\Plant {

		return new \reference\Plant();

	}

}
?>
