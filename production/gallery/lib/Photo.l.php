<?php
namespace gallery;

class PhotoLib extends PhotoCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['takenAt', 'structure', 'sequence', 'series', 'task', 'title' /* Le titre est vérifié à la fin car il dépend d'autres paramètres */];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['title', 'takenAt'];
	}

	public static function getBySequence(\sequence\Sequence $eSequence): \Collection {

		return Photo::model()
			->select(Photo::getSelection())
			->whereStructure($eSequence['structure'])
			->whereSequence($eSequence)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	public static function getBySeries(\series\Series $eSeries): \Collection {

		return Photo::model()
			->select(Photo::getSelection())
			->whereSeries($eSeries)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	public static function getByTask(\series\Task $eTask): \Collection {

		return Photo::model()
			->select(Photo::getSelection())
			->whereTask($eTask)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Le fichier posté par son hash est celui que le compte connecté vient de déposer : le hash d'une photo
	 * figure dans l'adresse publique de son image, et celui d'une autre structure ne se reprend pas.
	 */
	public static function canCreate(string $hash): bool {

		$eUser = \user\ConnectionLib::getOnline();

		return \media\Media::model()
			->select('hash')
			->whereUser($eUser)
			->whereType('gallery')
			->whereHash($hash)
			->exists();

	}

	public static function create(Photo $e): void {

		$e->add([
			'sequence' => new \sequence\Sequence(),
			'series' => new \series\Series(),
			'task' => new \series\Task()
		]);

		$path = \storage\DriverLib::directory().'/'.new \media\GalleryUi()->getBasenameByHash($e['hash']);

		[$e['width'], $e['height']] = getimagesize($path);

		// Une photo n'a qu'un rattachement : un numéro d'itinéraire ne vaut que dans sa structure, et gardé à côté d'une série ou d'une intervention d'une autre structure, il y désignerait un autre itinéraire
		if($e['series']->notEmpty()) {
			$e['structure'] = $e['series']['structure'];
			$e['sequence'] = new \sequence\Sequence();
		} else if($e['task']->notEmpty()) {
			$e['structure'] = $e['task']['structure'];
			$e['series'] = $e['task']['series'];
			$e['sequence'] = new \sequence\Sequence();
		} else if($e['sequence']->notEmpty()) {
			$e['structure'] = $e['sequence']['structure'];
		} else {
			throw new \Exception('Missing series, sequence or structure in Photo');
		}

		Photo::model()->insert($e);

	}

}
?>
