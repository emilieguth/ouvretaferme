<?php
namespace quotation;

/**
 * Les fermes membres du périmètre d'une collecte, arrêtées à sa fin, et celles que le réseau en a
 * exclues.
 *
 * Les fermes retenues s'écrivent d'un geste par `CollectLib::arrest()` et ne changent plus : la
 * collecte se lit ensuite sur elles et non sur les rattachements du jour, qu'un retrait du groupe
 * réduit. Une ferme exclue (`excluded`) a sa ligne dès l'exclusion, la collecte ouverte comprise :
 * chaque lecture des fermes retenues l'écarte.
 */
class CollectStructureLib extends CollectStructureCrud {

	/**
	 * Les fermes arrêtées de chaque collecte, avec leur réponse, indexées par collecte puis par
	 * ferme : la liste des collectes les lit toutes en une requête.
	 */
	public static function getByCollects(\Collection $cCollect): array {

		$collectIds = $cCollect->getIds();
		$arrested = array_fill_keys($collectIds, []);

		if($collectIds === []) {
			return $arrested;
		}

		$cCollectStructure = CollectStructure::model()
			->select(['collect', 'structure', 'answeredAt', 'automatic'])
			->whereCollect('IN', $collectIds)
			->whereExcluded(FALSE)
			->getCollection();

		foreach($cCollectStructure as $eCollectStructure) {
			$arrested[$eCollectStructure['collect']['id']][$eCollectStructure['structure']['id']] = [
				'answeredAt' => $eCollectStructure['answeredAt'],
				'automatic' => $eCollectStructure['automatic'],
			];
		}

		return $arrested;

	}

	/**
	 * Les groupes que chaque ferme arrêtée alimente à une date, indexés par ferme : ceux des
	 * collectes arrêtées qui se lisent ce jour-là (`Collect::getValuationDate()`). L'arrêté de la
	 * date les ajoute aux rattachements du jour où il se calcule, deux jours plus tard.
	 */
	public static function getCommunitiesByDate(string $date, array $communities): array {

		if($communities === []) {
			return [];
		}

		$cCollect = Collect::model()
			->select(['id', 'community'])
			->whereCommunity('IN', $communities)
			->whereArrestedAt('!=', NULL)
			->or(
				fn() => $this
					->whereClosedAt(NULL)
					->whereEndsAt($date),
				fn() => $this
					->whereClosedAt('>=', $date.' 00:00:00')
					->whereClosedAt('<=', $date.' 23:59:59')
			)
			->getCollection(index: 'id');

		if($cCollect->empty()) {
			return [];
		}

		$cCollectStructure = CollectStructure::model()
			->select(['collect', 'structure'])
			->whereCollect('IN', $cCollect->getIds())
			->whereExcluded(FALSE)
			->getCollection();

		$structures = [];

		foreach($cCollectStructure as $eCollectStructure) {

			$communityId = $cCollect[$eCollectStructure['collect']['id']]['community']['id'];

			$structures[$eCollectStructure['structure']['id']][$communityId] = $communityId;

		}

		return $structures;

	}

	/**
	 * Les fermes exclues de chaque collecte, indexées par collecte : la liste de leurs ids.
	 */
	public static function getExcludedByCollects(\Collection $cCollect): array {

		$collectIds = $cCollect->getIds();
		$excluded = array_fill_keys($collectIds, []);

		if($collectIds === []) {
			return $excluded;
		}

		$cCollectStructure = CollectStructure::model()
			->select(['collect', 'structure'])
			->whereCollect('IN', $collectIds)
			->whereExcluded(TRUE)
			->getCollection();

		foreach($cCollectStructure as $eCollectStructure) {
			$excluded[$eCollectStructure['collect']['id']][] = $eCollectStructure['structure']['id'];
		}

		return $excluded;

	}

	/**
	 * Exclut une ferme de la collecte. Une ferme arrêtée garde sa ligne, qui passe exclue ; une ferme
	 * d'une collecte qui court en reçoit une, sans réponse : sa confirmation n'a plus à être relevée.
	 * L'arrêt ne la retiendra pas (`CollectLib::applyScope()`), donc n'écrira pas une seconde ligne.
	 */
	public static function exclude(Collect $eCollect, \structure\Structure $eStructure): void {

		$eCollectStructure = new CollectStructure([
			'collect' => $eCollect,
			'structure' => $eStructure,
			'answeredAt' => NULL,
			'automatic' => FALSE,
			'excluded' => TRUE,
		]);

		$inserted = CollectStructure::model()
			->option('add-ignore')
			->insert($eCollectStructure);

		if($inserted === 0) {

			// Un tableau de valeurs : la ligne se désigne par la clé unique, son id n'est pas lu.
			CollectStructure::model()
				->whereCollect($eCollect)
				->whereStructure($eStructure)
				->update(['excluded' => TRUE]);

		}

	}

	public static function deleteByCollect(Collect $eCollect): void {

		$cCollectStructure = CollectStructure::model()
			->select(['id'])
			->whereCollect($eCollect)
			->getCollection();

		foreach($cCollectStructure as $eCollectStructure) {
			self::delete($eCollectStructure);
		}

	}

}
?>
