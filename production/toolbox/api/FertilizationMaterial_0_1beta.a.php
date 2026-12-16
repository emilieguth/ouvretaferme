<?php
namespace toolbox;

/**
 * Les matières du référentiel des besoins en fertilisation, celles que montre le calculateur de la
 * Boite à outils (`/ferme/{id}/outils/fertilisation`, `page/fertilization.p.php`, qui les lit par
 * `\reference\ToolboxFertilizationMaterialLib::getList()`) à tout membre de toute structure.
 *
 * En lecture seule, et sans borne de structure : ce n'est pas un cadrage oublié. La table ne porte
 * aucune colonne de structure, c'est un référentiel commun identique pour tous, et son seul auteur est
 * le script `toolbox/configure/fertilizationReference` (`\reference\ToolboxFertilizationMaterial::canWrite()` rend FALSE).
 *
 * La liste se trie par identifiant, comme toute liste de l'API : `position` rend l'ordre de l'écran.
 */
class FertilizationMaterial_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'reference';

	public function __construct() {

		$this->list('fertilizationMaterialList');

		$this->element(
			'reference\ToolboxFertilizationMaterial',
			fn() => [
				'id', 'name',
				'nitrogen', 'phosphate', 'potash',
				'availableNitrogen', 'availablePhosphate',
				'source', 'position'
			]
		);

	}

	public function getNewModel(\ApiData $data): \reference\ToolboxFertilizationMaterialModel {

		return new \reference\ToolboxFertilizationMaterialModel();

	}

	public function getNewElement(\ApiData $data): \reference\ToolboxFertilizationMaterial {

		return new \reference\ToolboxFertilizationMaterial();

	}

}
?>
