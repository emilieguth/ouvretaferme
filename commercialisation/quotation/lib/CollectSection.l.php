<?php
namespace quotation;

/**
 * Les sous-groupes du périmètre d'une collecte.
 *
 * Les écritures passent par CollectLib, qui pose le périmètre entier d'un geste ; celui-ci
 * n'existe que pour donner au Crud généré la classe qu'il attend, et pour relire un périmètre.
 */
class CollectSectionLib extends CollectSectionCrud {

	/**
	 * `collect` vient de la collecte qu'on ouvre, jamais de l'entrée. Il n'y a pas de mise à
	 * jour : une ligne de périmètre existe ou n'existe pas.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['section'];
	}

	/**
	 * Les sous-groupes de chaque collecte, en une requête : la liste des collectes nomme le
	 * périmètre sur chaque ligne, et une requête par ligne les multiplierait.
	 */
	public static function getByCollects(\Collection $cCollect): array {

		$collectIds = $cCollect->getIds();
		$ccSection = [];

		foreach($collectIds as $collectId) {
			$ccSection[$collectId] = new \Collection();
		}

		if($collectIds === []) {
			return $ccSection;
		}

		$cCollectSection = CollectSection::model()
			->select([
				'collect',
				'section' => ['name', 'users', 'status'],
			])
			->whereCollect('IN', $collectIds)
			->getCollection();

		foreach($cCollectSection as $eCollectSection) {
			$ccSection[$eCollectSection['collect']['id']][$eCollectSection['section']['id']] = $eCollectSection['section'];
		}

		return $ccSection;

	}

}
?>
