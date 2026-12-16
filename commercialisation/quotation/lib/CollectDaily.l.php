<?php
namespace quotation;

/**
 * Les réponses qui fondent le relevé d'une collecte, copiées de `ReferenceDaily` au gel.
 *
 * Le détail du jour est purgé au bout de `ReferenceLib::DAILY_RETENTION` jours, et un arrêté ne
 * se refiltre pas par un périmètre : sans cette copie, le relevé d'une collecte ne se
 * reconstruirait plus avec d'autres réglages une fois ce délai passé. Celles des fermes hors
 * réseau ne servent qu'à reconstruire, et s'effacent donc à l'envoi du relevé.
 */
class CollectDailyLib extends CollectDailyCrud {

	/**
	 * `collect` vient de la collecte qu'on gèle, jamais de l'entrée. Il n'y a pas de mise à jour :
	 * une réponse copiée l'est une fois, au gel.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['structure', 'response', 'quotation', 'type', 'level', 'area', 'organic', 'active', 'productPrice'];
	}

	/**
	 * Copie les lignes du détail que le périmètre de la collecte retient
	 * (`ReferenceLib::getCollectRows()`), avec et sans les fermes hors réseau : chaque variante se
	 * recalcule ensuite sur la même copie.
	 */
	public static function freezeCollect(Collect $eCollect, \Collection $cReferenceDaily): void {

		$fw = new \FailWatch();

		$cCollectDaily = new \Collection();

		foreach($cReferenceDaily as $eReferenceDaily) {

			$eCollectDaily = new CollectDaily(['collect' => $eCollect]);

			$eCollectDaily->build(self::getPropertiesCreate(), [
				'structure' => $eReferenceDaily['structure']->empty() ? NULL : $eReferenceDaily['structure']['id'],
				'response' => $eReferenceDaily['response']->empty() ? NULL : $eReferenceDaily['response']['id'],
				'quotation' => $eReferenceDaily['quotation']['id'],
				'type' => $eReferenceDaily['type'],
				'level' => $eReferenceDaily['level'],
				'area' => $eReferenceDaily['area'],
				'organic' => $eReferenceDaily['organic'],
				'active' => $eReferenceDaily['active'],
				'productPrice' => $eReferenceDaily['productPrice'],
			]);

			$cCollectDaily[] = $eCollectDaily;

		}

		$fw->validate();

		foreach($cCollectDaily as $eCollectDaily) {
			self::create($eCollectDaily);
		}

	}

	/**
	 * Les réponses d'une collecte pour une variante, bornées aux cotations calculées. Les fermes hors
	 * réseau sont les lignes de département (`DEPARTMENT`), que la copie n'a gardées que pour les
	 * fermes hors du réseau.
	 */
	public static function getByCollect(Collect $eCollect, array $quotationIds, bool $outside): \Collection {

		$levels = [CollectDaily::COMMUNITY, CollectDaily::COMMUNITY_DEPARTMENT];

		if($outside) {
			$levels[] = CollectDaily::DEPARTMENT;
		}

		return CollectDaily::model()
			->select(['quotation', 'type', 'level', 'area', 'organic', 'structure', 'response', 'productPrice', 'active'])
			->whereCollect($eCollect)
			->whereQuotation('IN', $quotationIds)
			->whereLevel('IN', $levels)
			->getCollection();

	}

	/**
	 * Supprime les réponses copiées des fermes hors réseau, à l'envoi du relevé
	 * (`CollectLib::markReported()`). Celles du réseau restent : elles fondent le relevé parti.
	 */
	public static function deleteOutsideByCollect(Collect $eCollect): void {

		$cCollectDaily = CollectDaily::model()
			->select(['id'])
			->whereCollect($eCollect)
			->whereLevel(CollectDaily::DEPARTMENT)
			->getCollection();

		foreach($cCollectDaily as $eCollectDaily) {
			self::delete($eCollectDaily);
		}

	}

	/**
	 * Supprime les réponses copiées d'une collecte, avec la collecte.
	 */
	public static function deleteByCollect(Collect $eCollect): void {

		$cCollectDaily = CollectDaily::model()
			->select(['id'])
			->whereCollect($eCollect)
			->getCollection();

		foreach($cCollectDaily as $eCollectDaily) {
			self::delete($eCollectDaily);
		}

	}

	/**
	 * Retire de la copie les réponses de fermes et de réponses sans compte que le réseau exclut de la
	 * collecte : le relevé se reconstruit ensuite sans elles. Deux lectures, une par porteur, chaque
	 * ligne n'en ayant qu'un.
	 */
	public static function deleteByRespondents(Collect $eCollect, \Collection $cStructure, \Collection $cResponse): void {

		$cCollectDaily = new \Collection();

		if($cStructure->notEmpty()) {

			$cCollectDaily->mergeCollection(CollectDaily::model()
				->select(['id'])
				->whereCollect($eCollect)
				->whereStructure('IN', $cStructure->getIds())
				->getCollection());

		}

		if($cResponse->notEmpty()) {

			$cCollectDaily->mergeCollection(CollectDaily::model()
				->select(['id'])
				->whereCollect($eCollect)
				->whereResponse('IN', $cResponse->getIds())
				->getCollection());

		}

		foreach($cCollectDaily as $eCollectDaily) {
			self::delete($eCollectDaily);
		}

	}

}
?>
