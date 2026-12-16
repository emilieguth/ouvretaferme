<?php
namespace quotation;

/**
 * Le nombre de producteurs de chaque zone d'une collecte, figé avec ses prix.
 *
 * Une zone ne se recompte pas à la lecture : l'envoi du relevé efface les réponses hors réseau qui
 * fondent ce nombre, et il doit rester celui des prix qu'il accompagne.
 */
class CollectAreaLib extends CollectAreaCrud {

	/**
	 * `collect` vient de la collecte qu'on gèle, jamais de l'entrée. Il n'y a pas de mise à jour : un
	 * effectif s'écrit au gel, et se réécrit à la reconstruction après effacement.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['outside', 'area', 'respondents', 'respondentsPrivate', 'respondentsPro'];
	}

	public static function freezeCollect(Collect $eCollect, array $respondents, bool $outside): void {

		$fw = new \FailWatch();

		$cCollectArea = new \Collection();

		// Une clé de tableau numérique devient un entier : le réseau `'6325'` revient en `6325`, d'où
		// le `(string)` sur la zone écrite.
		foreach($respondents as $area => $counts) {

			$eCollectArea = new CollectArea(['collect' => $eCollect]);

			$eCollectArea->build(self::getPropertiesCreate(), [
				'outside' => $outside,
				'area' => (string)$area,
			] + $counts);

			$cCollectArea[] = $eCollectArea;

		}

		$fw->validate();

		foreach($cCollectArea as $eCollectArea) {
			self::create($eCollectArea);
		}

	}

	/**
	 * Écrit les zones qu'une collecte gelée avant cette table ne porte pas. Rend le nombre de zones
	 * écrites.
	 */
	public static function freezeMissing(Collect $eCollect, array $respondents, bool $outside): int {

		$areasWritten = CollectArea::model()
			->select('area')
			->whereCollect($eCollect)
			->whereOutside($outside)
			->getColumn('area');

		$respondentsMissing = array_filter(
			$respondents,
			fn($area) => in_array((string)$area, $areasWritten, TRUE) === FALSE,
			ARRAY_FILTER_USE_KEY
		);

		self::freezeCollect($eCollect, $respondentsMissing, $outside);

		return count($respondentsMissing);

	}

	/**
	 * Les effectifs de la variante publiée, indexés par zone.
	 */
	public static function getByCollect(Collect $eCollect): \Collection {

		return CollectArea::model()
			->select(CollectArea::getSelection())
			->whereCollect($eCollect)
			->whereOutside($eCollect->isOutside())
			->getCollection(NULL, NULL, 'area');

	}

	public static function deleteByCollect(Collect $eCollect): void {

		$cCollectArea = CollectArea::model()
			->select(['id'])
			->whereCollect($eCollect)
			->getCollection();

		foreach($cCollectArea as $eCollectArea) {
			self::delete($eCollectArea);
		}

	}

}
?>
