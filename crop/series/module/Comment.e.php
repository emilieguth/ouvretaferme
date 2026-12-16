<?php
namespace series;

class Comment extends CommentElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'createdBy' => ['firstName', 'lastName', 'visibility', 'vignette'],
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWrite();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canPlanningLimited();

	}

	// Un commentaire reste signé de son auteur : le réécrire au nom d'un autre lui ferait dire ce qu'il
	// n'a pas écrit, d'où la modification réservée à l'auteur et le retrait ouvert aussi à qui gère.
	public function canUpdate(): bool {

		$this->expects(['createdBy']);

		return (
			$this->canWrite() and
			$this->isAuthor()
		);

	}

	public function canDelete(): bool {

		$this->expects(['structure', 'createdBy']);

		return (
			$this->canWrite() and
			($this->isAuthor() or $this['structure']->canManage())
		);

	}

	public function isAuthor(): bool {
		return $this['createdBy']->is(\user\ConnectionLib::getOnline());
	}

	public static function properties(\PropertyList $l): void {

		$l->property('task')
			->addAfterCheck('owned', function(Task $eTask): bool {

				$this->expects(['structure']);

				return Task::model()
					->select('structure', 'series', 'cultivation')
					->whereStructure($this['structure'])
					->get($eTask);

			});

	}

}
?>