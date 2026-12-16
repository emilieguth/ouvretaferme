<?php
namespace reference;

/**
 * La file de modération des modèles 3D importés. Un envoi (`map\DecorUpload`) vit dans la base de sa structure, et
 * l'équipe les examine tous d'un seul écran : une ligne de la base commune par envoi dit où le trouver, s'il attend et
 * quand il a été examiné pour la dernière fois. Elle ne porte rien du modèle, qui se lit dans sa base, structure par
 * structure (`map\DecorUploadLib::getWaiting()`, `getExamined()`).
 *
 * Chaque écriture se fait dans la transaction de l'envoi qu'elle suit, les bases de structure partageant la connexion
 * de la base commune : la file et l'envoi ne se séparent pas.
 */
class MapDecorUploadLib extends MapDecorUploadCrud {

	public static function createByUpload(\map\DecorUpload $eDecorUpload): MapDecorUpload {

		$eDecorUpload->expects(['id', 'structure', 'sharedAt']);

		$e = new MapDecorUpload([
			'structure' => $eDecorUpload['structure'],
			'upload' => $eDecorUpload,
			'shared' => ($eDecorUpload['sharedAt'] !== NULL)
		]);

		self::create($e);

		return $e;

	}

	public static function getByUpload(\map\DecorUpload $eDecorUpload): MapDecorUpload {

		$eDecorUpload->expects(['id', 'structure']);

		return MapDecorUpload::model()
			->select(MapDecorUpload::getSelection())
			->whereStructure($eDecorUpload['structure'])
			->whereUpload($eDecorUpload)
			->get();

	}

	/**
	 * Un geste de l'équipe sur l'envoi, garder, retirer ou sélectionner : il quitte les modèles à examiner, et remonte en
	 * tête des examinés à chaque geste suivant.
	 */
	public static function examine(\map\DecorUpload $eDecorUpload): void {

		$e = self::getByUpload($eDecorUpload);

		if($e->empty()) {
			throw new \Exception('Upload #'.$eDecorUpload['id'].' of structure #'.$eDecorUpload['structure']['id'].' is not in the moderation queue');
		}

		$e['status'] = MapDecorUpload::EXAMINED;
		$e['examinedAt'] = \Clock::datetime();

		self::update($e, ['status', 'examinedAt']);

	}

	public static function deleteByUpload(\map\DecorUpload $eDecorUpload): void {

		$e = self::getByUpload($eDecorUpload);

		if($e->notEmpty()) {
			self::delete($e);
		}

	}

	private static function getQueueSelection(): array {

		return [
			'id', 'upload', 'shared', 'status', 'createdAt', 'examinedAt',
			'structure' => ['name']
		];

	}

	/**
	 * Les premières lignes à examiner et leur nombre, la plus ancienne en tête, et `$first` avant toutes, la ligne que nomme
	 * le lien de l'alerte Discord. `$shared` ne garde que les modèles dont l'auteur a accepté le partage.
	 */
	public static function getWaiting(int $first, bool $shared, int $limit): array {

		$c = MapDecorUpload::model()
			->select(self::getQueueSelection())
			->whereStatus(MapDecorUpload::WAITING)
			->whereShared(TRUE, if: $shared)
			->sort(new \Sql('m1.id = '.$first.' DESC, m1.createdAt ASC, m1.id ASC'))
			->option('count')
			->getCollection(0, $limit);

		return [$c, MapDecorUpload::model()->found()];

	}

	/**
	 * Les lignes encore à examiner parmi celles que la page affichait, d'où la borne : aucun formulaire n'en poste plus.
	 */
	public static function getWaitingByIds(array $ids, int $limit): \Collection {

		if($ids === [] or count($ids) > $limit) {
			return new \Collection();
		}

		return MapDecorUpload::model()
			->select(MapDecorUpload::getSelection())
			->whereId('IN', $ids)
			->whereStatus(MapDecorUpload::WAITING)
			->getCollection();

	}

	public static function countWaiting(): int {

		return MapDecorUpload::model()
			->whereStatus(MapDecorUpload::WAITING)
			->count();

	}

	/**
	 * Les lignes examinées, du dernier geste au premier, la page demandée et leur nombre.
	 */
	public static function getExamined(int $page, bool $shared, int $limit): array {

		$c = MapDecorUpload::model()
			->select(self::getQueueSelection())
			->whereStatus(MapDecorUpload::EXAMINED)
			->whereShared(TRUE, if: $shared)
			->sort(new \Sql('m1.examinedAt DESC, m1.id DESC'))
			->option('count')
			->getCollection($page * $limit, $limit);

		return [$c, MapDecorUpload::model()->found()];

	}

}
?>
