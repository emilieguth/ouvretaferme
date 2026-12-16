<?php
namespace quotation;

/**
 * Les filières du périmètre d'une collecte.
 *
 * Les écritures passent par CollectLib, qui pose le périmètre entier d'un geste ; celui-ci
 * n'existe que pour donner au Crud généré la classe qu'il attend, et pour relire un périmètre.
 */
class CollectSectorLib extends CollectSectorCrud {

	/**
	 * `collect` vient de la collecte qu'on ouvre, jamais de l'entrée. Il n'y a pas de mise à
	 * jour : une ligne de périmètre existe ou n'existe pas.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['sector'];
	}

	/**
	 * Les filières de chaque collecte, en une requête : la liste des collectes nomme le
	 * périmètre sur chaque ligne, et une requête par ligne les multiplierait.
	 */
	public static function getByCollects(\Collection $cCollect): array {

		$collectIds = $cCollect->getIds();
		$ccSector = [];

		foreach($collectIds as $collectId) {
			$ccSector[$collectId] = new \Collection();
		}

		if($collectIds === []) {
			return $ccSector;
		}

		$cCollectSector = CollectSector::model()
			->select([
				'collect',
				'sector' => ['name', 'position'],
			])
			->whereCollect('IN', $collectIds)
			->getCollection();

		foreach($cCollectSector as $eCollectSector) {
			$ccSector[$eCollectSector['collect']['id']][$eCollectSector['sector']['id']] = $eCollectSector['sector'];
		}

		return $ccSector;

	}

}
?>
