<?php
namespace learning;

/**
 * Le quiz d'une leçon, du côté de l'auteur : la section de l'écran de la leçon qui liste ses
 * questions, et le panneau d'une question avec ses choix (planche L5, QZ3 A et QZ4).
 */
class QuestionUi {

	public function __construct() {
		\Asset::lib('util', 'Sortable-1.11.0.js');
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	/**
	 * La section du quiz, dans son onglet de l'écran de la leçon (`LessonUi::getEdition()`), passée par
	 * `QuestionLib::fillEditor()`. Un interrupteur sous le titre pose le quiz ou le retire, tout de
	 * suite (`lesson:doPoseQuiz`, `lesson:doUnposeQuiz`) : retiré, la leçon se déclare suivie et garde
	 * ses questions, qui ne sont pas posées. Sous une formation publiée, une leçon ne passe au quiz qu'avec une
	 * question (`Lesson::validation.questioned`) : sans question, l'interrupteur est verrouillé et dit
	 * pourquoi, et le bouton de la première question est à côté. Un quiz posé dit son seuil, qui se
	 * modifie sur place, en nombre de bonnes réponses.
	 */
	public function getEditor(Lesson $eLesson): string {

		$eLesson->expects(['validation', 'quizThreshold', 'cQuestion', 'needed', 'course' => ['status']]);

		$cQuestion = $eLesson['cQuestion'];
		$posed = ($eLesson['validation'] === Lesson::QUIZ);

		$locked = (
			$posed === FALSE and
			$cQuestion->empty() and
			$eLesson['course']['status'] === Course::PUBLISHED
		);

		$h = '<div id="lesson-quiz">';

			$h .= \main\DesignUi::getTitle(
				'h3',
				LessonUi::getEditionPanelTitle('quiz').($cQuestion->notEmpty() ? ' '.\main\DesignUi::getCounter($cQuestion->count()) : ''),
				'<div>'.$this->getCreate($eLesson, $cQuestion->empty() ? 'btn-primary' : 'btn-outline-primary').'</div>',
				'mt-2'
			);

			$h .= '<div class="mb-1">';
				$h .= \util\TextUi::switch([
					'id' => 'learning-lesson-quiz-'.$eLesson['id'],
					'data-ajax' => $posed ? '/learning/lesson:doUnposeQuiz' : '/learning/lesson:doPoseQuiz',
					'post-id' => $eLesson['id'],
					'disabled' => $locked,
				], $posed, s("Le quiz valide la leçon"), s("La leçon se déclare suivie"));
			$h .= '</div>';

			if($locked) {
				$h .= \util\FormUi::info(s("Ajoutez d'abord une question"));
			}

			if($posed and $cQuestion->notEmpty()) {
				$h .= $this->getThreshold($eLesson);
			}

			if($cQuestion->notEmpty()) {
				$h .= $this->getList($eLesson, $posed);
			} else {
				$h .= \main\DesignUi::getBlockEmpty(s("Aucune question"));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le seuil d'un quiz posé, seul endroit où se lit le nombre de bonnes réponses qu'il demande, et
	 * qui se modifie sur place (`lesson:doQuick`).
	 */
	public function getThreshold(Lesson $eLesson): string {

		$eLesson->expects(['quizThreshold', 'cQuestion', 'needed']);

		$threshold = s("{threshold}&nbsp;%, soit {needed} sur {total}", [
			'threshold' => $eLesson['quizThreshold'],
			'needed' => p("{value} bonne réponse", "{value} bonnes réponses", $eLesson['needed']),
			'total' => $eLesson['cQuestion']->count()
		]);

		$item = \main\DesignUi::getRecordItem(s("Seuil de réussite"), $eLesson->quick('quizThreshold', $threshold));

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$item.'</ul>', layout: 'plain', attributes: ['id' => 'lesson-quiz-threshold'], class: 'mb-1');

	}

	protected function getCreate(Lesson $eLesson, string $class): string {
		return '<a href="/learning/question:create?lesson='.$eLesson['id'].'" class="btn '.$class.'">'.\Asset::icon('plus-circle').' '.s("Ajouter une question").'</a>';
	}

	/**
	 * Les questions dans l'ordre du quiz, rangées à la poignée comme les fichiers, que la liste suit
	 * au même gabarit. Le numéro se réécrit après un déplacement (`MainSort.renumber()`).
	 */
	protected function getList(Lesson $eLesson, bool $posed): string {

		$h = '<div class="util-table util-table-bordered learning-table-question mb-2'.($posed ? '' : ' color-muted').'" '.\main\SortUi::getAttributes('/learning/question:doUpdatePositions').' post-lesson="'.$eLesson['id'].'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Question").'</div>';
				$h .= '<div>'.s("Bonnes réponses").'</div>';
				$h .= '<div>'.s("Image").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($eLesson['cQuestion'] as $eQuestion) {

				$h .= '<div class="util-table-row" data-sort-id="'.$eQuestion['id'].'">';
					$h .= '<div>'.\main\DesignUi::getDragHandle().'</div>';
					$h .= '<div><a href="/learning/question:update?id='.$eQuestion['id'].'"><span data-sort-number="question">'.$eQuestion['number'].'</span>. '.encode($eQuestion['statement']).'</a></div>';
					$h .= '<div class="color-muted">'.self::p('type')->values[$eQuestion['type']].'</div>';
					$h .= '<div class="color-muted">'.($eQuestion['hasImage'] ? \Asset::icon('image') : '').'</div>';
					$h .= '<div>'.$this->getActions($eQuestion).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getActions(Question $eQuestion): string {

		$items = '<a href="/learning/question:update?id='.$eQuestion['id'].'" class="dropdown-item">'.s("Modifier la question").'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="/learning/question:doDelete" post-id="'.$eQuestion['id'].'" class="dropdown-item" data-confirm="'.s("Supprimer cette question et les réponses des stagiaires ?").'" data-waiter>'.s("Supprimer la question").'</a>';

		return \main\DesignUi::getGear($items, s("Question {value}", $eQuestion['number']));

	}

	public function create(Question $eQuestion): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/question:doCreate');

			$h .= $form->hidden('lesson', $eQuestion['lesson']);
			$h .= $form->hidden('origin', $eQuestion['origin']);

			$h .= $this->getFields($form, $eQuestion);

			$h .= $form->group(content: $form->submit(s("Ajouter la question")));

		$h .= $form->close();

		$h .= $this->getChoiceTemplate($form, $eQuestion['type']);

		return new \Panel(
			id: 'panel-learning-question',
			title: s("Ajouter une question"),
			subTitle: s("Question {value}", $eQuestion['number']),
			body: $h
		);

	}

	public function update(Question $eQuestion): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/question:doUpdate');

			$h .= $form->hidden('id', $eQuestion);
			$h .= $form->hidden('origin', $eQuestion['origin']);

			$h .= $this->getFields($form, $eQuestion);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		$h .= $this->getChoiceTemplate($form, $eQuestion['type']);

		return new \Panel(
			id: 'panel-learning-question',
			title: s("Modifier la question"),
			subTitle: s("Question {number} sur {total}", ['number' => $eQuestion['number'], 'total' => $eQuestion['questions']]),
			body: $h
		);

	}

	protected function getFields(\util\FormUi $form, Question $eQuestion): string {

		$eQuestion->expects(['cChoice']);

		$h = $form->dynamicGroups($eQuestion, ['statement*', 'image', 'type*']);

		$h .= $form->group(
			s("Choix").\util\FormUi::asterisk(),
			$this->getChoices($form, $eQuestion),
			['data-wrapper' => 'choices']
		);

		$h .= $form->dynamicGroup($eQuestion, 'explanation');

		return $h;

	}

	/**
	 * Les choix, rangés à la poignée (`\main\FormRowsUi`) : l'ordre posté est celui du quiz (QZ4).
	 * Les lignes ajoutées naissent du gabarit de `getChoiceTemplate()`.
	 */
	protected function getChoices(\util\FormUi $form, Question $eQuestion): string {

		$cChoice = $eQuestion['cChoice'];

		$h = '<div class="util-table util-table-bordered learning-table-choice" '.\main\FormRowsUi::getAttributes().'>';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.s("Juste").'</div>';
				$h .= '<div>'.s("Libellé").'</div>';
				$h .= '<div>'.s("Image").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			$index = 0;

			foreach($cChoice as $eChoice) {
				$h .= $this->getChoice($form, $eQuestion['type'], $eChoice, (string)$index++);
			}

		$h .= '</div>';

		// La case « Juste » vient en premier dans la ligne : l'auteur écrit d'abord le libellé.
		$h .= \main\FormRowsUi::getAdd('#learning-choice-template', $index, Question::CHOICES_MAX, s("Ajouter un choix"), 'input[type="text"]');

		return $h;

	}

	/**
	 * Hors du formulaire : un `<template>` n'appartient à aucun formulaire, et sa ligne ne poste rien
	 * tant qu'elle n'a pas été posée dans la liste. Sa marque suit le type de la question, ici puis à
	 * chaque changement de type (`LearningQuiz.changeType()`).
	 */
	protected function getChoiceTemplate(\util\FormUi $form, string $type): string {
		return '<template id="learning-choice-template">'.$this->getChoice($form, $type, new Choice(['label' => NULL, 'image' => NULL, 'correct' => FALSE]), '{index}').'</template>';
	}

	/**
	 * Une ligne de choix. « Juste » est un bouton radio ou une case selon le type de la question, sans
	 * nom : il pilote le champ caché voisin, que le formulaire poste toujours, coché ou non. Une case
	 * décochée ne poste rien, et un choix enregistré garderait sinon la valeur qu'il avait.
	 *
	 * Chaque champ porte un id tiré du rang : `FormUi` en tirerait un au hasard, que le modèle
	 * recopierait tel quel à chaque choix ajouté.
	 */
	protected function getChoice(\util\FormUi $form, string $type, Choice $eChoice, string $index): string {

		$attributes = [
			'id' => 'learning-choice-'.$index.'-right',
			'checked' => $eChoice['correct'],
			'onchange' => 'LearningQuiz.check(this)',
		];

		$h = '<div class="util-table-row" data-form-row>';

			$h .= '<div>'.\main\DesignUi::getDragHandle().'</div>';

			$right = '<label>';
				$right .= match($type) {
					Question::SINGLE => $form->inputRadio(NULL, '1', attributes: $attributes),
					Question::MULTIPLE => $form->inputCheckbox(NULL, '1', $attributes),
				};
			$right .= '</label>';
			$right .= $form->hidden('choices[id]['.$index.']', $eChoice->exists() ? $eChoice['id'] : NULL, ['id' => 'learning-choice-'.$index.'-id']);
			$right .= $form->hidden('choices[correct]['.$index.']', $eChoice['correct'], ['id' => 'learning-choice-'.$index.'-correct', 'data-choice-correct' => TRUE]);

			$h .= \main\DesignUi::getCheckbox('div', $right);

			$h .= '<div data-wrapper="label['.$index.']">';
				$h .= $form->text('choices[label]['.$index.']', $eChoice['label'], ['id' => 'learning-choice-'.$index.'-label', 'placeholder' => s("Sans libellé")]);
			$h .= '</div>';

			$h .= '<div data-wrapper="image['.$index.']">';
				$h .= new \media\LearningQuizUi()->getHashCamera('choices[image]['.$index.']', 'learning-choice-'.$index, $eChoice['image'], '4rem', '3rem');
			$h .= '</div>';

			$h .= '<div>';
				$h .= '<a onclick="MainFormRows.remove(this)" class="btn btn-only-icon btn-sm btn-outline-danger">'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Question::model()->describer($property, [
			'statement' => s("Question"),
			'image' => s("Image"),
			'type' => s("Bonnes réponses"),
			'explanation' => s("Explication"),
		]);

		switch($property) {

			case 'statement' :
				$d->field = 'textarea';
				$d->attributes = ['rows' => 2];
				break;

			case 'image' :
				$d->field = fn(\util\FormUi $form, Question $e) => new \media\LearningQuizUi()->getHashCamera('image', 'learning-question', $e['image'], '12rem', '8.5rem');
				break;

			case 'type' :
				$d->field = 'radio';
				$d->values = [
					Question::SINGLE => s("Une seule"),
					Question::MULTIPLE => s("Plusieurs"),
				];
				$d->attributes = ['columns' => 2, 'onchange' => 'LearningQuiz.changeType(this)'];
				$d->required = TRUE;
				break;

			case 'explanation' :
				$d->field = 'textarea';
				$d->attributes = ['rows' => 3];
				$d->after = \util\FormUi::info(s("Montrée au stagiaire une fois sa réponse validée."));
				break;

		}

		return $d;

	}

}
?>
