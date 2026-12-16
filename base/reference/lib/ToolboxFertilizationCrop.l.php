<?php
namespace reference;

/**
 * Le référentiel des cultures du calculateur des besoins en fertilisation. Il ne s'écrit que par
 * `toolbox\FertilizationLib::seedReference()`, qui le vide et le repose.
 */
class ToolboxFertilizationCropLib extends ToolboxFertilizationCropCrud {

	/**
	 * Les espèces du référentiel, indexées par id, chacune avec ses rendements de référence, chacun
	 * avec sa fiabilité (`ToolboxFertilizationYieldLib::delegateByCrop()`), et les sources de son
	 * exporté (`exportedSources`, cf. `getExportedSources()`), dans l'ordre alphabétique
	 * français du nom de l'espèce, accents compris, comme `plant\PlantLib` (un tri sur l'octet range
	 * Échalote après Tomate).
	 */
	public static function getList(): \Collection {

		$cToolboxFertilizationCrop = ToolboxFertilizationCrop::model()
			->select(ToolboxFertilizationCrop::getSelection() + [
				'plant' => ['name', 'fqn'],
				'exportedNitrogenSource' => ToolboxFertilizationSource::getSelection(),
				'exportedPhosphateSource' => ToolboxFertilizationSource::getSelection(),
				'exportedPotashSource' => ToolboxFertilizationSource::getSelection(),
				'cYield' => ToolboxFertilizationYieldLib::delegateByCrop(),
			])
			->getCollection(index: 'id')
			->sort(fn(ToolboxFertilizationCrop $eToolboxFertilizationCrop1, ToolboxFertilizationCrop $eToolboxFertilizationCrop2) => \L::getCollator()->compare($eToolboxFertilizationCrop1['plant']['name'], $eToolboxFertilizationCrop2['plant']['name']));

		foreach($cToolboxFertilizationCrop as $eToolboxFertilizationCrop) {
			$eToolboxFertilizationCrop['exportedSources'] = self::getExportedSources($eToolboxFertilizationCrop);
		}

		return $cToolboxFertilizationCrop;

	}

	/**
	 * Les espèces de `$cToolboxFertilizationCrop` dont le nom contient `$query`, sans égard aux accents ni à la
	 * casse (« eche » trouve Échalote), celles dont le nom commence par la saisie d'abord, chaque
	 * groupe dans l'ordre de la liste. Une saisie vide les rend toutes. Le référentiel tient en une
	 * cinquantaine d'espèces déjà chargées par la page : les filtrer ici évite une requête par frappe.
	 */
	public static function getFromQuery(\Collection $cToolboxFertilizationCrop, string $query): \Collection {

		$query = toFqn($query, ' ');

		if($query === '') {
			return $cToolboxFertilizationCrop;
		}

		$cToolboxFertilizationCropStart = new \Collection();
		$cToolboxFertilizationCropInside = new \Collection();

		foreach($cToolboxFertilizationCrop as $eToolboxFertilizationCrop) {

			$position = mb_strpos(toFqn($eToolboxFertilizationCrop['plant']['name'], ' '), $query);

			if($position === 0) {
				$cToolboxFertilizationCropStart[] = $eToolboxFertilizationCrop;
			} else if($position !== FALSE) {
				$cToolboxFertilizationCropInside[] = $eToolboxFertilizationCrop;
			}

		}

		return $cToolboxFertilizationCropStart->mergeCollection($cToolboxFertilizationCropInside);

	}

	/**
	 * Les documents qui publient l'exporté, chacun une fois avec les éléments qu'il donne, dans l'ordre
	 * N, P₂O₅, K₂O : l'azote et les oxydes viennent souvent de deux documents, et un document qui en
	 * donne deux ne s'ouvre pas par deux liens. Vide quand aucun ne publie l'exporté.
	 *
	 * @return array<int, array{eToolboxFertilizationSource: ToolboxFertilizationSource, elements: string[]}>
	 */
	public static function getExportedSources(ToolboxFertilizationCrop $eToolboxFertilizationCrop): array {

		$sources = [];

		foreach(\toolbox\FertilizationLib::ELEMENTS as $element) {

			$eToolboxFertilizationSource = $eToolboxFertilizationCrop['exported'.ucfirst($element).'Source'];

			if($eToolboxFertilizationSource->empty()) {
				continue;
			}

			$sources[$eToolboxFertilizationSource['id']] ??= [
				'eToolboxFertilizationSource' => $eToolboxFertilizationSource,
				'elements' => [],
			];

			$sources[$eToolboxFertilizationSource['id']]['elements'][] = $element;

		}

		return array_values($sources);

	}

}
?>
