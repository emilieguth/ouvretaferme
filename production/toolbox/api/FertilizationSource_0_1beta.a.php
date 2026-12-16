<?php
namespace toolbox;

/**
 * Les documents publiés dont le référentiel des besoins en fertilisation tire ses valeurs, que le
 * calculateur de la Boite à outils cite et ouvre (`/ferme/{id}/outils/fertilisation`,
 * `page/fertilization.p.php`, et sa notice, qui les lit par `\reference\ToolboxFertilizationSourceLib::getList()`).
 * Les cultures, leurs rendements et les matières les désignent par leur id.
 *
 * En lecture seule, et sans borne de structure : ce n'est pas un cadrage oublié. La table ne porte
 * aucune colonne de structure, c'est un référentiel commun identique pour tous, et son seul auteur est
 * le script `toolbox/configure/fertilizationReference` (`\reference\ToolboxFertilizationSource::canWrite()` rend FALSE).
 */
class FertilizationSource_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'reference';

	public function __construct() {

		$this->list('fertilizationSourceList');

		$this->element(
			'reference\ToolboxFertilizationSource',
			fn() => ['id', 'name', 'url']
		);

	}

	public function getNewModel(\ApiData $data): \reference\ToolboxFertilizationSourceModel {

		return new \reference\ToolboxFertilizationSourceModel();

	}

	public function getNewElement(\ApiData $data): \reference\ToolboxFertilizationSource {

		return new \reference\ToolboxFertilizationSource();

	}

}
?>
