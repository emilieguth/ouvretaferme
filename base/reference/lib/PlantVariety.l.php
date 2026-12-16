<?php
namespace reference;

class PlantVarietyLib extends PlantVarietyCrud {

	// SliceLib::getVarietyById() lit plant\Variety puis cette table sur la même valeur postée : un modèle neuf ne doit jamais prendre l'id d'une copie.
	const ID_FLOOR = 1000000000;

	public static function getByPlant(Plant $ePlantReference): \Collection {

		return PlantVariety::model()
			->select(PlantVariety::getSelection())
			->wherePlant($ePlantReference)
			->getCollection(index: 'id');

	}

	/**
	 * Une variété de référence, vide quand elle n'est pas de cette espèce.
	 */
	public static function getByIdAndPlant(?int $id, Plant $ePlantReference): PlantVariety {

		if($id === NULL) {
			return new PlantVariety();
		}

		return PlantVariety::model()
			->select(['id', 'name', 'plant'])
			->whereId($id)
			->wherePlant($ePlantReference)
			->get();

	}

	/**
	 * Recompte sur chaque variété de référence les structures installées qui tiennent une variété
	 * rattachée (`structures`), que l'autocomplétion lit pour proposer les plus cultivées.
	 *
	 * De nuit, parce que le compte ouvre la base de chaque structure installée, et qu'un classement
	 * de la veille propose les mêmes variétés que celui du jour.
	 */
	public static function synchronizeStructures(): void {

		$cStructure = \structure\Structure::model()
			->select(['id'])
			->whereId('IN', \structure\StructureLib::getInstalledSql())
			->getCollection();

		self::updateStructures(\plant\VarietyLib::getReferencesByStructures($cStructure));

	}

	/**
	 * Écrit sur chaque variété de référence le nombre de structures qui la tiennent, d'après
	 * `$referencesByStructure`, `[id de structure => [id de référence, …]]`. Une référence absente
	 * de toutes les listes ne compte plus personne.
	 */
	public static function updateStructures(array $referencesByStructure): void {

		$structures = [];

		foreach($referencesByStructure as $references) {

			foreach($references as $reference) {
				$structures[$reference] = ($structures[$reference] ?? 0) + 1;
			}

		}

		$cPlantVariety = PlantVariety::model()
			->select(['id', 'structures'])
			->getCollection();

		foreach($cPlantVariety as $ePlantVariety) {

			$count = $structures[$ePlantVariety['id']] ?? 0;

			if($count === $ePlantVariety['structures']) {
				continue;
			}

			$ePlantVariety['structures'] = $count;

			self::update($ePlantVariety, ['structures']);

		}

	}

}
?>
