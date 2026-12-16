<?php
namespace series;

class CommentUi {

	public function createCollection(\structure\Structure $eStructure, \Collection $cTask): \Panel {

		$eComment = new Comment();

		$form = new \util\FormUi();

		$h = $form->openAjax('/series/comment:doCreateCollection');

			$h .= $form->hidden('structure', $eStructure);

			$h .= new TaskUi()->getTasksField($form, $cTask);

			$h .= $form->dynamicGroup($eComment, 'text');
			$h .= $form->group(content: $form->submit(s("Envoyer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-comment-create',
			title: s("Commenter"),
			body: $h,
			close: 'reloadOnHistory'
		);

	}

	public function getList(\Collection $cComment, bool $update = FALSE, bool $link = FALSE): string {

		$h = '';

		if($cComment->empty()) {

			$h .= \main\DesignUi::getCallout('info', s("Il n'y a pas de commentaire sur cette intervention."));

		} else {

			$h .= '<div class="util-comment'.($update ? ' util-comment-editable' : '').'">';

			foreach($cComment as $eComment) {

					$text = \util\TextUi::tiny(\util\TextUi::multiline($eComment['text']), $link);

					$h .= '<div>';
						$h .= \util\DateUi::numeric($eComment['createdAt'], \util\DateUi::DAY_MONTH);
					$h .= '</div>';
					$h .= '<div>';
						$h .= \user\UserUi::getVignette($eComment['createdBy'], '1.25rem');
						$h .= ' '.$text;
					$h .= '</div>';

					if($update) {

						$h .= '<div>';
							if($eComment->assertUpdate()) {
								$h .= '<a href="/series/comment:update?structure='.$eComment['structure']['id'].'&id='.$eComment['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('pencil-fill').'</a>&nbsp;&nbsp;';
							}
							if($eComment->assertDelete()) {
								$h .= '<a data-ajax="/series/comment:doDelete" post-structure="'.$eComment['structure']['id'].'" post-id="'.$eComment['id'].'" class="btn btn-only-icon btn-sm btn-outline-primary" data-confirm="'.s("Supprimer ce commentaire ?").'">'.\Asset::icon('trash').'</a>';
							}
						$h .= '</div>';

					}
			}

			$h .= '</div>';

		}

		return $h;

	}

	public function update(\series\Comment $eComment): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/series/comment:doUpdate');

			$h .= $form->hidden('structure', $eComment['structure']);
			$h .= $form->hidden('id', $eComment['id']);
			$h .= $form->dynamicGroup($eComment, 'text');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-comment-update',
			title: s("Modifier un commentaire"),
			body: $h,
			close: 'reloadOnHistory'
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Comment::model()->describer($property, [
			'createdBy' => s("Utilisateur"),
			'text' => s("Commentaire"),
		]);

		switch($property) {

			case 'text' :
				$d->field = 'textarea';
				$d->attributes = [
					'data-limit' => Comment::model()->getPropertyRange('text')[1],
					'onrender' => 'this.focus();'
				];
				break;

		}

		return $d;

	}

}
