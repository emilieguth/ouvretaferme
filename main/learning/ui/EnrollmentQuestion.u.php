<?php
namespace learning;

/**
 * Les questions qu'un réseau pose à l'inscription à ses formations, et celles de son questionnaire de
 * satisfaction : leur page dans l'onglet Formations du réseau, rangée à la poignée, le panneau d'une
 * question avec ses choix, et, sur l'éditeur d'une formation, une section par usage qui dit lesquelles
 * elle pose, et le panneau qui en écarte ou, au questionnaire, en remplace pour elle seule.
 */
class EnrollmentQuestionUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function urlCommunity(\structure\Structure $eStructure, string $kind): string {

		return '/groupe/'.$eStructure['id'].'/formations/'.match($kind) {
			EnrollmentQuestion::ENROLLMENT => 'questions',
			EnrollmentQuestion::SURVEY => 'questionnaire',
		};

	}

	/**
	 * L'usage d'une question neuve voyage sur son adresse : sans lui, elle nait question d'inscription.
	 */
	protected static function urlCreate(string $kind): string {

		return '/learning/enrollmentQuestion:create?'.match($kind) {
			EnrollmentQuestion::ENROLLMENT => '',
			EnrollmentQuestion::SURVEY => 'kind='.EnrollmentQuestion::SURVEY.'&',
		};

	}

	public function getCommunityTitle(\structure\Structure $eStructure, \Collection $cEnrollmentQuestion, string $kind): string {

		$counter = $cEnrollmentQuestion->empty() ? '' : ' '.\main\DesignUi::getCounter($cEnrollmentQuestion->count());

		$title = match($kind) {
			EnrollmentQuestion::ENROLLMENT => s("Questions d'inscription"),
			EnrollmentQuestion::SURVEY => s("Questions de satisfaction"),
		};

		return \main\DesignUi::getPageHeader(
			$title.$counter,
			back: '/groupe/'.$eStructure['id'].'/formations',
			create: \main\DesignUi::getCreateButton(self::urlCreate($kind).'community='.$eStructure['id'], s("Ajouter une question")),
			backLabel: s("Formations")
		);

	}

	/**
	 * Le texte que le réseau place en tête de chaque questionnaire, au-dessus de ses questions. Seule
	 * une formation datée a un questionnaire (`Course::acceptSurvey()`) : le bandeau le dit, pour qu'un
	 * réseau qui n'a que des formations en ligne n'écrive pas des questions qui ne partiront jamais.
	 */
	public function getSurveyIntro(\structure\Structure $eStructure, \structure\Community $eCommunity): string {

		$h = '<div class="util-block-info mb-2">'.s("Ces questions partent dans le questionnaire que vous envoyez aux personnes confirmées à une date de formation. Une formation en ligne n'a pas de questionnaire.").'</div>';

		$h .= \main\DesignUi::getTitle('h3', s("Texte d'introduction"), '<div><a href="/learning/community:updateSurveyIntro?id='.$eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a></div>');

		if($eCommunity['learningSurveyIntro'] === NULL) {
			$h .= '<div class="util-card mb-2"><span class="util-empty">'.s("Aucun texte").'</span></div>';
		} else {
			$h .= '<div class="util-card mb-2">'.new \editor\EditorUi()->value($eCommunity['learningSurveyIntro']).'</div>';
		}

		$h .= '<h3>'.s("Questions").'</h3>';

		return $h;

	}

	public function updateSurveyIntro(\structure\Structure $eStructure, \structure\Community $eCommunity): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/community:doUpdateSurveyIntro');

			$h .= $form->hidden('id', $eStructure);

			$h .= $form->dynamicGroup($eCommunity, 'learningSurveyIntro', function(\PropertyDescriber $d) {
				$d->after = \util\FormUi::info(s("À l'envoi, NOM_DE_LA_FORMATION est remplacé par le nom de la formation et XX/XX/XXXX par la date de la session."));
			});

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-survey-intro',
			title: s("Texte d'introduction"),
			subTitle: encode($eStructure['name']),
			body: $h
		);

	}

	/**
	 * Le rappel de ce que le produit demande déjà évite qu'un réseau ne le redemande dans une question.
	 * Le numéro se réécrit après un déplacement (`MainSort.renumber()`).
	 *
	 * Le rang entier ouvre le panneau de la question, qui porte aussi sa suppression : son seul autre geste
	 * est la poignée, qui passe au-dessus du lien. Sous 768 px, il se lit en bloc (util-table-stack-line) :
	 * la question, puis son type et ses choix en une phrase.
	 */
	public function getList(\structure\Structure $eStructure, \Collection $cEnrollmentQuestion, string $kind): string {

		$h = match($kind) {
			EnrollmentQuestion::ENROLLMENT => '<div class="util-block-info mb-2">'.s("Chaque inscription demande déjà le prénom, le nom, l'adresse e-mail, le numéro de téléphone, la date de naissance, le sexe, l'adresse postale, la structure et le statut.").'</div>',
			EnrollmentQuestion::SURVEY => '',
		};

		if($cEnrollmentQuestion->empty()) {
			return $h.\main\DesignUi::getBlockEmpty(s("Aucune question"));
		}

		$h .= '<div class="util-table util-table-bordered util-table-stack util-table-stack-line util-list-cards learning-table-enrollment-question" '.\main\SortUi::getAttributes('/learning/enrollmentQuestion:doUpdatePositions').' post-community="'.$eStructure['id'].'" post-kind="'.$kind.'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div>'.self::p('label')->label.'</div>';
				$h .= '<div>'.self::p('type')->label.'</div>';
				$h .= '<div>'.s("Choix").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			$number = 0;

			foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {

				$number++;

				// Une question sans choix n'a qu'un tiret dans sa colonne, que la phrase du téléphone tait.
				$choices = ($eEnrollmentQuestion->hasChoices() or $eEnrollmentQuestion->isScale())
					? '<div class="util-table-stack-line-value color-muted">'.$this->getChoicesSummary($eEnrollmentQuestion).'</div>'
					: '<div class="hide-sm-down"><span class="util-empty">—</span></div>';

				$h .= '<div class="util-table-row util-table-row-open util-table-stack-lead" data-sort-id="'.$eEnrollmentQuestion['id'].'">';
					$h .= '<div class="learning-enrollment-question-handle">'.\main\DesignUi::getDragHandle().'</div>';
					$h .= '<div>';
						$h .= '<a href="'.self::urlUpdate($eEnrollmentQuestion).'"><span data-sort-number="question">'.$number.'</span>. '.encode($eEnrollmentQuestion['label']).'</a>';
						// Le questionnaire de satisfaction ne marque pas ses questions facultatives (décidé le 2026-12-02).
						if($kind === EnrollmentQuestion::ENROLLMENT and $eEnrollmentQuestion['required'] === FALSE) {
							$h .= ' <span class="util-annotation">'.s("facultative").'</span>';
						}
					$h .= '</div>';
					$h .= '<div class="util-table-stack-line-value color-muted">'.self::p('type')->values[$eEnrollmentQuestion['type']].'</div>';
					$h .= $choices;
					$h .= '<div class="text-end util-table-stack-action"><a href="'.self::urlUpdate($eEnrollmentQuestion).'">'.\Asset::icon('pencil').'</a></div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les choix, « Autre » compris, ou les deux bouts d'une échelle.
	 */
	protected function getChoicesSummary(EnrollmentQuestion $eEnrollmentQuestion): string {

		if($eEnrollmentQuestion->isScale()) {
			return s("1 {low}, 5 {high}", ['low' => encode($eEnrollmentQuestion['scaleLow']), 'high' => encode($eEnrollmentQuestion['scaleHigh'])]);
		}

		$choices = array_map(encode(...), $eEnrollmentQuestion['cEnrollmentChoice']->getColumn('label'));

		if($eEnrollmentQuestion['other']) {
			$choices[] = s("Autre (à préciser)");
		}

		return implode(', ', $choices);

	}

	public static function urlUpdate(EnrollmentQuestion $eEnrollmentQuestion): string {
		return '/learning/enrollmentQuestion:update?id='.$eEnrollmentQuestion['id'];
	}

	public static function getCourseCreate(Course $eCourse, string $kind): string {
		return '<a href="'.self::urlCreate($kind).'course='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une question").'</a>';
	}

	/**
	 * Une question supprimée n'est plus posée, et ses réponses restent sur les inscriptions qui l'ont
	 * reçue (`EnrollmentQuestionLib::delete()`) : la confirmation le dit. Au questionnaire, elles
	 * restent sur les dates où il est parti. Supprimer une remplaçante rend à la formation la question
	 * du réseau.
	 */
	protected function getDelete(EnrollmentQuestion $eEnrollmentQuestion, string $origin): string {

		if($eEnrollmentQuestion->isReplacement()) {
			$label = s("Reprendre la question du réseau");
			$confirm = s("La formation posera de nouveau la question du réseau. Reprendre la question du réseau ?");
		} else {
			$label = s("Supprimer la question");
			$confirm = $eEnrollmentQuestion->isSurvey()
				? s("Supprimer cette question ? Les réponses déjà reçues restent sur les dates où le questionnaire est parti.")
				: s("Supprimer cette question ? Les réponses déjà reçues restent sur les inscriptions.");
		}

		return '<a data-ajax="/learning/enrollmentQuestion:doDelete" post-id="'.$eEnrollmentQuestion['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-outline-primary" data-confirm="'.$confirm.'" data-waiter>'.$label.'</a>';

	}

	/**
	 * La section de l'éditeur d'une formation de réseau, préparée par `EnrollmentQuestionLib::fillByCourse()` :
	 * combien de questions du réseau elle pose, lesquelles elle écarte, et les siennes. « Modifier »
	 * choisit parmi celles du réseau, et ne se montre que s'il en a.
	 */
	public function getCourseSection(Course $eCourse): string {

		$eCourse->expects(['community', 'cEnrollmentQuestionCommunity', 'cEnrollmentQuestionExcluded', 'questionsPosed', 'cEnrollmentQuestionCourse']);

		$cEnrollmentQuestionCommunity = $eCourse['cEnrollmentQuestionCommunity'];
		$cEnrollmentQuestionCourse = $eCourse['cEnrollmentQuestionCourse'];

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Questions à l'inscription"),
			'<div class="flex-buttons">'.self::getCourseCreate($eCourse, EnrollmentQuestion::ENROLLMENT).($cEnrollmentQuestionCommunity->notEmpty() ? '<a href="/learning/course:updateQuestions?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a>' : '').'</div>',
			'mt-2'
		);

		$empty = '<span class="util-empty">'.s("Aucune").'</span>';

		if($cEnrollmentQuestionCommunity->empty()) {
			$community = $empty;
		} else {

			$community = p("{value} question posée sur {total}", "{value} questions posées sur {total}", count($eCourse['questionsPosed']), [
				'total' => $cEnrollmentQuestionCommunity->count()
			]);

			foreach($eCourse['cEnrollmentQuestionExcluded'] as $eEnrollmentQuestion) {
				$community .= '<div class="util-annotation">'.s("« {value} » n'est pas posée", encode($eEnrollmentQuestion['label'])).'</div>';
			}

		}

		$h .= CourseUi::getFicheTable([
			s("Questions de {value}", encode($eCourse['community']['name'])) => $community,
			s("Questions de la formation") => $this->getCourseOwn($eCourse['cEnrollmentQuestionCourse']),
		]);

		return $h;

	}

	/**
	 * La section du questionnaire de satisfaction, sous celle de l'inscription, préparée par
	 * `EnrollmentQuestionLib::fillSurveyByCourse()` : elle dit aussi quelles questions du réseau la
	 * formation a modifiées pour elle seule.
	 */
	public function getCourseSurveySection(Course $eCourse): string {

		$eCourse->expects(['community', 'cEnrollmentQuestionSurveyCommunity', 'cEnrollmentQuestionSurveyExcluded', 'questionsSurveyPosed', 'cEnrollmentQuestionSurveyCourse', 'cEnrollmentQuestionSurveyReplacement']);

		$cEnrollmentQuestionCommunity = $eCourse['cEnrollmentQuestionSurveyCommunity'];

		$h = \main\DesignUi::getTitle(
			'h3',
			s("Questionnaire de satisfaction"),
			'<div class="flex-buttons">'.self::getCourseCreate($eCourse, EnrollmentQuestion::SURVEY).($cEnrollmentQuestionCommunity->notEmpty() ? '<a href="/learning/course:updateSurveyQuestions?id='.$eCourse['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil').' '.s("Modifier").'</a>' : '').'</div>',
			'mt-2'
		);

		if($cEnrollmentQuestionCommunity->empty()) {
			$community = '<span class="util-empty">'.s("Aucune").'</span>';
		} else {

			$community = p("{value} question posée sur {total}", "{value} questions posées sur {total}", count($eCourse['questionsSurveyPosed']), [
				'total' => $cEnrollmentQuestionCommunity->count()
			]);

			foreach($eCourse['cEnrollmentQuestionSurveyExcluded'] as $eEnrollmentQuestion) {
				$community .= '<div class="util-annotation">'.s("« {value} » n'est pas posée", encode($eEnrollmentQuestion['label'])).'</div>';
			}

			foreach($cEnrollmentQuestionCommunity as $eEnrollmentQuestion) {
				if($eCourse['cEnrollmentQuestionSurveyReplacement']->offsetExists($eEnrollmentQuestion['id'])) {
					$community .= '<div class="util-annotation">'.s("« {value} » est modifiée pour cette formation", encode($eCourse['cEnrollmentQuestionSurveyReplacement'][$eEnrollmentQuestion['id']]['label'])).'</div>';
				}
			}

		}

		$h .= CourseUi::getFicheTable([
			s("Questions de {value}", encode($eCourse['community']['name'])) => $community,
			s("Questions de la formation") => $this->getCourseOwn($eCourse['cEnrollmentQuestionSurveyCourse']),
		]);

		return $h;

	}

	/**
	 * Les questions propres à la formation, chacune avec son crayon, dans la section de l'éditeur.
	 */
	public function getCourseOwn(\Collection $cEnrollmentQuestion): string {

		if($cEnrollmentQuestion->empty()) {
			return '<span class="util-empty">'.s("Aucune").'</span>';
		}

		$h = '';

		foreach($cEnrollmentQuestion as $eEnrollmentQuestion) {
			$h .= '<div class="flex-justify-space-between flex-align-center">';
				$h .= '<div>';
					$h .= encode($eEnrollmentQuestion['label']);
					$h .= '<div class="util-annotation">'.self::p('type')->values[$eEnrollmentQuestion['type']].'</div>';
				$h .= '</div>';
				$h .= '<a href="'.self::urlUpdate($eEnrollmentQuestion).'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('pencil').'</a>';
			$h .= '</div>';
		}

		return $h;

	}

	protected function getCourseQuestionsGroup(\util\FormUi $form, Course $eCourse, string $label): string {

		$eCourse->expects(['cEnrollmentQuestionCommunity', 'questionsPosed']);

		return $form->group(
			$label,
			$form->checkboxes(
				'questions[]',
				array_map(encode(...), $eCourse['cEnrollmentQuestionCommunity']->getColumn('label', 'id')),
				$eCourse['questionsPosed'],
				['all' => FALSE]
			),
			['data-wrapper' => 'questions']
		);

	}

	/**
	 * Les questions du réseau que la formation pose, cochées. Une case décochée ne poste rien : la
	 * liste postée est celle des questions posées, et le reste s'écarte
	 * (`EnrollmentQuestionExclusionLib::synchronizeByCourse()`).
	 */
	public function updateCourse(Course $eCourse): \Panel {

		$eCourse->expects(['community']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateQuestions');

			$h .= $form->hidden('id', $eCourse);

			$h .= $this->getCourseQuestionsGroup($form, $eCourse, s("À poser sur cette formation"));

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-questions',
			title: s("Questions de {value}", encode($eCourse['community']['name'])),
			subTitle: encode($eCourse['name']),
			body: $h
		);

	}

	/**
	 * Les questions du questionnaire du réseau que la formation pose, cochées, chacune sous le libellé
	 * que la formation lui a donné, et avec son crayon, qui la modifie pour cette formation seule : la
	 * première fois, il ouvre une remplaçante qui part de la question du réseau.
	 */
	public function updateCourseSurvey(Course $eCourse): \Panel {

		$eCourse->expects(['community', 'cEnrollmentQuestionSurveyCommunity', 'questionsSurveyPosed', 'cEnrollmentQuestionSurveyReplacement']);

		$cEnrollmentQuestionReplacement = $eCourse['cEnrollmentQuestionSurveyReplacement'];

		$values = [];

		foreach($eCourse['cEnrollmentQuestionSurveyCommunity'] as $eEnrollmentQuestion) {

			if($cEnrollmentQuestionReplacement->offsetExists($eEnrollmentQuestion['id'])) {
				$eEnrollmentQuestionReplacement = $cEnrollmentQuestionReplacement[$eEnrollmentQuestion['id']];
				$value = encode($eEnrollmentQuestionReplacement['label']).' <span class="util-annotation">'.s("modifiée pour cette formation").'</span>';
				$url = self::urlUpdate($eEnrollmentQuestionReplacement);
			} else {
				$value = encode($eEnrollmentQuestion['label']);
				$url = self::urlCreate(EnrollmentQuestion::SURVEY).'course='.$eCourse['id'].'&replaces='.$eEnrollmentQuestion['id'];
			}

			$values[$eEnrollmentQuestion['id']] = '<div class="learning-course-survey-question"><div class="learning-course-survey-question-label">'.$value.'</div><a href="'.$url.'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('pencil').'</a></div>';

		}

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/course:doUpdateSurveyQuestions');

			$h .= $form->hidden('id', $eCourse);

			$h .= $form->group(
				s("À poser sur cette formation"),
				$form->checkboxes('questions[]', $values, $eCourse['questionsSurveyPosed'], ['all' => FALSE]),
				['data-wrapper' => 'questions']
			);

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-course-questions',
			title: s("Questionnaire de satisfaction - {value}", encode($eCourse['name'])),
			body: $h
		);

	}

	public function create(EnrollmentQuestion $eEnrollmentQuestion): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/enrollmentQuestion:doCreate');

			$h .= $form->hidden('kind', $eEnrollmentQuestion['kind']);

			if($eEnrollmentQuestion->isCourse()) {
				$h .= $form->hidden('course', $eEnrollmentQuestion['course']);
			} else {
				$h .= $form->hidden('community', $eEnrollmentQuestion['community']);
			}

			if($eEnrollmentQuestion->isReplacement()) {
				$h .= $form->hidden('replaces', $eEnrollmentQuestion['replaces']);
			}

			$h .= $this->getFields($form, $eEnrollmentQuestion);

			$h .= $form->group(content: $form->submit($eEnrollmentQuestion->isReplacement() ? s("Enregistrer") : s("Ajouter la question")));

		$h .= $form->close();

		$h .= $this->getChoiceTemplate($form);

		return new \Panel(
			id: $this->getPanelId($eEnrollmentQuestion),
			back: $this->getPanelBack($eEnrollmentQuestion),
			title: $eEnrollmentQuestion->isReplacement() ? s("Modifier pour cette formation") : s("Ajouter une question"),
			subTitle: $this->getPanelSubtitle($eEnrollmentQuestion),
			body: $h
		);

	}

	public function update(EnrollmentQuestion $eEnrollmentQuestion, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/enrollmentQuestion:doUpdate');

			$h .= $form->hidden('id', $eEnrollmentQuestion);
			$h .= $form->hidden('origin', $origin);

			$h .= $this->getFields($form, $eEnrollmentQuestion);

			// Reprendre la question du réseau est l'autre issue du même formulaire, pas une suppression à
			// tenir à l'écart.
			$h .= $form->group(content: $eEnrollmentQuestion->isReplacement()
				? '<div class="flex-buttons">'.$form->submit(s("Enregistrer")).$this->getDelete($eEnrollmentQuestion, $origin).'</div>'
				: \main\DesignUi::getActionBar($form->submit(s("Enregistrer")), $this->getDelete($eEnrollmentQuestion, $origin)));

		$h .= $form->close();

		$h .= $this->getChoiceTemplate($form);

		return new \Panel(
			id: $this->getPanelId($eEnrollmentQuestion),
			back: $this->getPanelBack($eEnrollmentQuestion),
			title: $eEnrollmentQuestion->isReplacement() ? s("Modifier pour cette formation") : s("Modifier la question"),
			subTitle: $this->getPanelSubtitle($eEnrollmentQuestion),
			body: $h
		);

	}

	/**
	 * Une remplaçante s'ouvre depuis le panneau du choix des questions de la formation, et prend sa
	 * place au lieu de s'empiler dessus : deux formulaires ouverts l'un sur l'autre montreraient deux
	 * « Enregistrer ». La flèche de retour rouvre le choix des questions.
	 */
	protected function getPanelId(EnrollmentQuestion $eEnrollmentQuestion): string {
		return $eEnrollmentQuestion->isReplacement() ? 'panel-learning-course-questions' : 'panel-learning-enrollment-question';
	}

	protected function getPanelBack(EnrollmentQuestion $eEnrollmentQuestion): ?string {
		return $eEnrollmentQuestion->isReplacement() ? '/learning/course:updateSurveyQuestions?id='.$eEnrollmentQuestion['course']['id'] : NULL;
	}

	protected function getPanelSubtitle(EnrollmentQuestion $eEnrollmentQuestion): string {

		return $eEnrollmentQuestion->isCourse()
			? encode($eEnrollmentQuestion['course']['name'])
			: encode($eEnrollmentQuestion['community']['name']);

	}

	/**
	 * Le type d'une question répondue se lit sans se changer (`EnrollmentQuestionLib::getPropertiesUpdate()`).
	 * Les choix ne se montrent qu'à une question à choix, mais restent dans le formulaire sous les
	 * autres types : revenir au choix unique retrouve ceux qu'on avait écrits, et le serveur ignore
	 * les choix d'une question qui n'en a pas (`EnrollmentChoiceLib::buildForQuestion()`).
	 */
	protected function getFields(\util\FormUi $form, EnrollmentQuestion $eEnrollmentQuestion): string {

		$eEnrollmentQuestion->expects(['kind', 'answered', 'cEnrollmentChoice']);

		// Une remplaçante rappelle ce que le réseau demande à sa place, dès que son libellé s'en écarte.
		if(
			$eEnrollmentQuestion->isReplacement() and
			$eEnrollmentQuestion['label'] !== $eEnrollmentQuestion['replaces']['label']
		) {
			$h = $form->dynamicGroup($eEnrollmentQuestion, 'label*', function(\PropertyDescriber $d) use($eEnrollmentQuestion) {
				$d->labelAfter = \util\FormUi::info(s("Le réseau pose « {value} »", encode($eEnrollmentQuestion['replaces']['label'])));
			});
		} else {
			$h = $form->dynamicGroup($eEnrollmentQuestion, 'label*');
		}

		if($eEnrollmentQuestion->isReplacement()) {
			$h .= $form->group(
				self::p('type')->label,
				self::p('type')->values[$eEnrollmentQuestion['type']]
			);
		} else if($eEnrollmentQuestion['answered']) {
			$h .= $form->group(
				self::p('type')->label.\util\FormUi::asterisk().\util\FormUi::info($eEnrollmentQuestion->isSurvey() ? s("Le type n'est plus modifiable une fois que le questionnaire est parti.") : s("Le type n'est plus modifiable une fois qu'une personne a répondu.")),
				self::p('type')->values[$eEnrollmentQuestion['type']]
			);
		} else {
			$h .= $form->dynamicGroup($eEnrollmentQuestion, 'type*', function(\PropertyDescriber $d) use($eEnrollmentQuestion) {
				$types = EnrollmentQuestion::getTypes($eEnrollmentQuestion['kind']);
				$d->values = array_combine($types, array_map(fn(string $type) => $d->values[$type], $types));
			});
		}

		$h .= $form->group(
			s("Choix").\util\FormUi::asterisk(),
			$this->getChoices($form, $eEnrollmentQuestion),
			[
				'data-wrapper' => 'choices',
				'class' => $eEnrollmentQuestion->hasChoices() ? '' : 'hide',
			]
		);

		if($eEnrollmentQuestion->isSurvey()) {

			$h .= $form->group(
				s("Les deux bouts de l'échelle").\util\FormUi::asterisk(),
				'<div class="learning-enrollment-question-scale">'.
					$form->inputGroup($form->addon('1').$form->dynamicField($eEnrollmentQuestion, 'scaleLow')).
					$form->inputGroup($form->addon('5').$form->dynamicField($eEnrollmentQuestion, 'scaleHigh')).
				'</div>'.
				\util\FormUi::info(s("Le 1 porte la réponse la plus basse, le 5 la meilleure.")),
				[
					'data-wrapper' => 'scaleLow scaleHigh',
					'class' => $eEnrollmentQuestion->isScale() ? '' : 'hide',
				]
			);

			$h .= $form->dynamicGroup($eEnrollmentQuestion, 'other', function(\PropertyDescriber $d) use($eEnrollmentQuestion) {
				$d->group = ['class' => ($eEnrollmentQuestion['type'] === EnrollmentQuestion::SINGLE) ? '' : 'hide'];
			});

		}

		$h .= $form->dynamicGroup($eEnrollmentQuestion, 'required');

		return $h;

	}

	/**
	 * Les choix, rangés à la poignée : l'ordre posté est celui du formulaire d'inscription.
	 */
	protected function getChoices(\util\FormUi $form, EnrollmentQuestion $eEnrollmentQuestion): string {

		$cEnrollmentChoice = $eEnrollmentQuestion['cEnrollmentChoice'];

		$h = '<div class="util-table util-table-bordered learning-table-enrollment-choice" '.\main\FormRowsUi::getAttributes().'>';

			$index = 0;

			foreach($cEnrollmentChoice as $eEnrollmentChoice) {
				$h .= $this->getChoice($form, $eEnrollmentChoice, (string)$index++);
			}

		$h .= '</div>';

		$h .= \main\FormRowsUi::getAdd('#learning-enrollment-choice-template', $index, EnrollmentQuestion::CHOICES_MAX, s("Ajouter un choix"));

		return $h;

	}

	/**
	 * Hors du formulaire : un `<template>` n'appartient à aucun formulaire, et sa ligne ne poste rien
	 * tant qu'elle n'a pas été posée dans la liste.
	 */
	protected function getChoiceTemplate(\util\FormUi $form): string {
		return '<template id="learning-enrollment-choice-template">'.$this->getChoice($form, new EnrollmentChoice(['label' => NULL]), '{index}').'</template>';
	}

	/**
	 * Chaque champ porte un id tiré du rang : `FormUi` en tirerait un au hasard, que le modèle
	 * recopierait tel quel à chaque choix ajouté.
	 */
	protected function getChoice(\util\FormUi $form, EnrollmentChoice $eEnrollmentChoice, string $index): string {

		$h = '<div class="util-table-row" data-form-row>';

			$h .= '<div>'.\main\DesignUi::getDragHandle().'</div>';

			$h .= '<div data-wrapper="label['.$index.']">';
				$h .= $form->hidden('choices[id]['.$index.']', $eEnrollmentChoice->exists() ? $eEnrollmentChoice['id'] : NULL, ['id' => 'learning-enrollment-choice-'.$index.'-id']);
				$h .= $form->text('choices[label]['.$index.']', $eEnrollmentChoice['label'], ['id' => 'learning-enrollment-choice-'.$index.'-label']);
			$h .= '</div>';

			$h .= '<div>';
				$h .= '<a onclick="MainFormRows.remove(this)" class="btn btn-only-icon btn-sm btn-outline-danger">'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = EnrollmentQuestion::model()->describer($property, [
			'label' => s("Question"),
			'type' => s("Type"),
			'other' => s("Proposer « Autre », à préciser"),
			'required' => s("Réponse obligatoire"),
		]);

		switch($property) {

			case 'type' :
				$d->field = 'radio';
				$d->values = [
					EnrollmentQuestion::TEXT => s("Réponse courte"),
					EnrollmentQuestion::DATE => s("Date"),
					EnrollmentQuestion::SINGLE => s("Choix unique"),
					EnrollmentQuestion::MULTIPLE => s("Choix multiples"),
					EnrollmentQuestion::YES_NO => s("Oui / non"),
					EnrollmentQuestion::CHECK => s("Case à cocher"),
					EnrollmentQuestion::LONG => s("Réponse longue"),
					EnrollmentQuestion::SCALE => s("Échelle de 1 à 5"),
				];
				$d->attributes = ['columns' => 2, 'onchange' => 'LearningEnrollmentQuestion.changeType(this)'];
				$d->required = TRUE;
				break;

			case 'required' :
			case 'other' :
				$d->field = 'yesNo';
				break;

		}

		return $d;

	}

}
?>
