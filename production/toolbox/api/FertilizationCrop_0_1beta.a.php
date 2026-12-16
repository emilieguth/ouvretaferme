<?php
namespace toolbox;

/**
 * Le référentiel des besoins en fertilisation des cultures, celui que montre le calculateur de la Boite
 * à outils (`/ferme/{id}/outils/fertilisation`, `page/fertilization.p.php`, qui le lit par
 * `\reference\ToolboxFertilizationCropLib::getList()`) à tout membre de toute structure.
 *
 * En lecture seule, et sans borne de structure : ce n'est pas un cadrage oublié. Les tables ne portent
 * aucune colonne de structure, c'est un référentiel commun identique pour tous, et son seul auteur est
 * le script `toolbox/configure/fertilizationReference` (`\reference\ToolboxFertilizationCrop::canWrite()` rend FALSE).
 *
 * Une culture se rattache aux espèces d'une structure par `plant`, l'espèce de référence que désigne
 * `reference` dans `plantList`. Elle la nomme aussi par `plantFqn` et `plantName`, pour un client qui
 * n'a que ce référentiel et se synchronise par le code d'espèce. Ses rendements voyagent avec elle,
 * dans l'ordre du référentiel, chacun avec la fiabilité que l'écran marque
 * (`\reference\ToolboxFertilizationYieldLib::delegateByCrop()`) : un rendement n'a de sens qu'avec l'exporté de sa
 * culture, qui juge cette fiabilité. Les sources sortent par leur id, que `fertilizationSourceList`
 * détaille.
 */
class FertilizationCrop_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'reference';

	public function __construct() {

		$this->list(
			'fertilizationCropList',
			[
				'?plant' => \reference\ToolboxFertilizationCrop::getValidator('plant')
			]
		);

		$this->element(
			'reference\ToolboxFertilizationCrop',
			fn() => [
				'id', 'plant', 'plantFqn', 'plantName',
				'exportedNitrogen', 'exportedPhosphate', 'exportedPotash',
				'exportedNitrogenSource', 'exportedPhosphateSource', 'exportedPotashSource',
				'yields'
			],
			[
				'plantFqn' => fn(\ApiData $data, \reference\ToolboxFertilizationCrop $eToolboxFertilizationCrop) => $eToolboxFertilizationCrop['plant']['fqn'],
				'plantName' => fn(\ApiData $data, \reference\ToolboxFertilizationCrop $eToolboxFertilizationCrop) => $eToolboxFertilizationCrop['plant']['name'],
				'yields' => fn(\ApiData $data, \reference\ToolboxFertilizationCrop $eToolboxFertilizationCrop) => $data->exportCollection($eToolboxFertilizationCrop['cYield'])
			]
		);

		// Déclaré ici et non dans un fichier propre : un rendement n'a pas de route, il n'est qu'une
		// forme de sortie, et c'est cette déclaration qui la donne à `exportCollection()`.
		$this->element(
			'reference\ToolboxFertilizationYield',
			fn() => [
				'id', 'name', 'yield',
				'nitrogen', 'phosphate', 'potash',
				'source', 'confidence'
			]
		);

	}

	public function getList(\ApiData $data): \reference\ToolboxFertilizationCropModel {

		return $this->getNewModel($data)
			->select([
				'plant' => ['fqn', 'name'],
				'cYield' => \reference\ToolboxFertilizationYieldLib::delegateByCrop()
			])
			->wherePlant(fn() => $data->get('plant'), if: $data->exists('plant'));

	}

	public function getNewModel(\ApiData $data): \reference\ToolboxFertilizationCropModel {

		return new \reference\ToolboxFertilizationCropModel();

	}

	public function getNewElement(\ApiData $data): \reference\ToolboxFertilizationCrop {

		return new \reference\ToolboxFertilizationCrop();

	}

}
?>
