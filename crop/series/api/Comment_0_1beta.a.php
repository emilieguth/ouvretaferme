<?php
namespace series;

class Comment_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'tasks';

	public function __construct() {

		$this->list(
			'taskCommentList',
			[
				'?task' => Comment::getValidator('task')
			]
		);

		$this->create('seriesComment');
		$this->read('seriesComment/{id}');
		$this->update('seriesComment/{id}', validate: ['canWrite']);
		$this->delete('seriesComment/{id}');

		$this->element(
			'series\Comment',
			fn() => [
				'id', 'task',
				'text',
				'createdAt', 'createdBy', 'updatedAt'
			]
		);

	}

	/**
	 * Un commentaire reste signé de son auteur, et l'écran ne laisse que lui le réécrire (`Comment::canUpdate()`). Une
	 * clé personnelle, que `ApiData::validateElement()` admet sans juger de droit, ne réécrit donc que les commentaires
	 * du compte de l'API : le refus de l'auteur se lit ici pour elle comme pour un jeton, et la route de modification
	 * ne juge que `canWrite()`, le reste de `canUpdate()`.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if(
			$routeInfo['requestMethod'] === 'PUT' and
			$data->e->isAuthor() === FALSE
		) {
			throw new \ApiException('Only the author of a comment can update it', 'accept_update', 403, []);
		}

	}

	public function getList(\ApiData $data): CommentModel {

		return $this->getNewModel($data)
			->whereTask(fn() => $data->get('task'), if: $data->exists('task'));

	}

	public function getNewModel(\ApiData $data): CommentModel {

		return new \series\CommentModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Comment {

		return new \series\Comment([
			'structure' => $data->eStructure
		]);

	}

}
?>
