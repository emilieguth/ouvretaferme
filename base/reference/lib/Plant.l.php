<?php
namespace reference;

class PlantLib extends PlantCrud {

	// Plusieurs lecteurs prennent un même id dans plant\Plant ou dans cette table (NoteTargetLib::getByIds(), le plan de composition) : un modèle neuf ne doit jamais prendre l'id d'une copie.
	const ID_FLOOR = 1000000000;

	// Les espèces et variétés que crée une structure, dans sa base, prennent leurs ids au-dessus de tous les modèles,
	// neufs (`ID_FLOOR`) comme déplacés (ids venus de la table des copies).
	const ID_FLOOR_OWNED = 2000000000;

	/**
	 * Les espèces qu'une liste d'ids désigne, modèles et copies de `$eStructure` mêlés, indexées par id.
	 *
	 * Les deux tables ne partagent aucun id : `ID_FLOOR` les tient disjointes pour les modèles neufs, et les modèles
	 * déplacés gardent des ids venus de la table des copies. Une colonne que seule une copie porte (`vignette`) ne se
	 * lit pas sur un modèle, dont le `fqn` donne la vignette.
	 *
	 * Le modèle se lit d'abord parce que cette lecture ne connaît pas la structure : si les ids d'une copie rejoignaient un
	 * jour le plancher, une coïncidence rendrait le nom d'une espèce publique, jamais celui d'une autre structure. Une
	 * copie se lit dans la base de sa structure, où son id n'est unique que borné par elle.
	 */
	public static function getMixedByIds(\structure\Structure $eStructure, array $ids, array $select): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		$cPlant = Plant::model()
			->select(array_values(array_filter($select, fn(string $property) => Plant::model()->hasProperty($property))))
			->whereId('IN', $ids)
			->getCollection(index: 'id');

		$idsOwned = array_values(array_diff($ids, $cPlant->getIds()));

		if($idsOwned !== []) {

			$cPlantOwned = \plant\Plant::model()
				->select($select)
				->whereStructure($eStructure)
				->whereId('IN', $idsOwned)
				->getCollection(index: 'id');

			foreach($cPlantOwned as $ePlantOwned) {
				$cPlant[$ePlantOwned['id']] = $ePlantOwned;
			}

		}

		return $cPlant->sort(['id' => SORT_ASC]);

	}

	/**
	 * Les espèces actives, par nom. Le référentiel en compte moins de deux cents : la liste se lit entière.
	 */
	public static function getActive(): \Collection {

		return Plant::model()
			->select(['id', 'name', 'fqn'])
			->whereStatus(Plant::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les espèces actives dont le nom ou un alias contient `$query`, celles dont le nom commence par lui d'abord, comme
	 * la recherche d'une structure dans ses propres espèces (`\plant\PlantLib::applyWhereName()`).
	 */
	public static function search(string $query, int $limit): \Collection {

		$contains = Plant::model()->format('%'.$query.'%');

		return Plant::model()
			->select(['id', 'name', 'fqn'])
			->whereStatus(Plant::ACTIVE)
			->where('name LIKE '.$contains.' OR aliases LIKE '.$contains)
			->sort([
				new \Sql('IF(name LIKE '.Plant::model()->format($query.'%').', 1, 0) DESC'),
				'name' => SORT_ASC
			])
			->getCollection(0, $limit, index: 'id');

	}

}
?>
