<?php
namespace learning;

/**
 * Commencer une formation. Un compte à plusieurs structures choisit dans un panneau celle au nom de
 * laquelle il la suit.
 */
class EnrollmentUi {

	public function __construct() {
		\Asset::js('learning', 'learning.js');
	}

	/**
	 * Le bouton qui commence la formation, en grand sur la fiche et à la taille des autres gestes
	 * sous une leçon. À plusieurs structures, ou quand l'inscription peut partir en demande
	 * (`onlineConfirm`, posé sur la formation par la page), il ouvre le panneau, où se lisent la note
	 * du réseau et la question de la prise en charge ; sinon il poste la seule structure du compte, ou
	 * aucune, et l'inscription passe par le même `build()` que le panneau. Quand le réseau confirme
	 * chaque inscription, le bouton dit d'emblée qu'il envoie une demande.
	 *
	 * Sous une leçon, `$eLessonOrigin` est la leçon lue : elle voyage jusqu'à `doCreate`, qui y
	 * ramène le lecteur au lieu de la première leçon. Depuis la fiche, il n'y en a pas.
	 */
	public function getStart(Course $eCourse, \Collection $cStructure, bool $small = FALSE, Lesson $eLessonOrigin = new Lesson()): string {
		return $this->getButton($eCourse, $cStructure, s("Commencer la formation"), $small, $eLessonOrigin);
	}

	/**
	 * Le même geste sur la fiche d'une formation qui s'offre à l'inscription : la personne s'inscrit
	 * et revient à la fiche, d'où elle commence quand elle veut (`enrollment:doCreate`).
	 */
	public function getEnroll(Course $eCourse, \Collection $cStructure): string {
		return $this->getButton($eCourse, $cStructure, self::getEnrollLabel(), FALSE, new Lesson());
	}

	protected static function getEnrollLabel(): string {
		return s("S'inscrire");
	}

	protected static function getRequestLabel(): string {
		return s("Envoyer la demande");
	}

	/**
	 * Le panneau ouvert à l'arrivée sur la fiche, comme si la personne avait cliqué sur le bouton :
	 * c'est là que revient un compte créé sur une formation où l'inscription peut partir en demande
	 * (`account:doCreate`), et où mène la carte « S'inscrire » d'une formation proposée. Ouvert en
	 * navigation et non en simple requête, le panneau est un calque : sa croix laisse la fiche
	 * dessous et lui rend son adresse, sans `enroll`, et le titre de l'onglet
	 * (`LearningEnrollment.openOnArrival()`).
	 */
	public function getPanelOnArrival(Course $eCourse): string {
		return '<div onrender="LearningEnrollment.openOnArrival(\'/learning/enrollment:create?course='.$eCourse['id'].'\')"></div>';
	}

	protected function getButton(Course $eCourse, \Collection $cStructure, string $label, bool $small, Lesson $eLessonOrigin): string {

		$class = 'btn btn-primary'.($small ? '' : ' btn-lg');
		$origin = $eLessonOrigin->empty() ? '' : $eLessonOrigin['id'];

		if($eCourse['onlineConfirm'] === \structure\Community::ALWAYS) {
			$label = self::getRequestLabel();
		}

		if(
			$cStructure->count() > 1 or
			$eCourse->hasEnrollmentPanel()
		) {
			return '<a href="/learning/enrollment:create?course='.$eCourse['id'].($origin === '' ? '' : '&origin='.$origin).'" class="'.$class.'">'.$label.'</a>';
		}

		$structure = $cStructure->empty() ? '' : $cStructure->first()['id'];

		return '<a data-ajax="/learning/enrollment:doCreate" post-course="'.$eCourse['id'].'" post-structure="'.$structure.'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="'.$class.'" data-waiter>'.$label.'</a>';

	}

	/**
	 * Le panneau du choix de la structure et de la question de la prise en charge. Son titre est le mot
	 * de son bouton d'envoi : « S'inscrire » depuis la fiche d'une formation où l'on s'inscrit avant
	 * de lire (`$enrollFirst`, posé par la page), « Commencer la formation » ailleurs. Ce qui part en
	 * demande s'envoie par « Envoyer la demande », le bouton des dates (`DateEnrollmentUi::getSendTexts()`) :
	 * toujours quand le réseau confirme chaque inscription, sur le choix de la prise en charge sinon,
	 * où le titre change avec le bouton (`LearningEnrollment.changeFunding()`).
	 *
	 * « Au nom de » ne se demande qu'à un compte qui a plusieurs structures : la seule structure du
	 * compte, ou aucune, part en champ caché, comme pour une date (`DateEnrollmentUi::getStructureField()`).
	 */
	public function create(Enrollment $eEnrollment, bool $enrollFirst): \Panel {

		$eCourse = $eEnrollment['course'];

		$label = $enrollFirst ? self::getEnrollLabel() : s("Commencer la formation");
		$send = self::getRequestLabel();
		$title = $label;

		$form = new \util\FormUi();

		$h = $form->hidden('course', $eCourse);
		$h .= $form->hidden('origin', GET('origin'));

		$h .= $form->group(
			s("Formation"),
			'<b>'.encode($eCourse['name']).'</b>'
		);

		// Le prénom d'un compte qui n'en a pas, que le réseau lit (`Enrollment::isFirstNameMissing()`).
		if($eEnrollment->isFirstNameMissing()) {
			$h .= $form->group(
				s("Prénom").\util\FormUi::asterisk(),
				$form->text('firstName'),
				['data-wrapper' => 'firstName']
			);
		}

		if($eEnrollment->hasPersonalFields()) {
			$h .= DateEnrollmentUi::getPersonalFields($form, $eEnrollment);
		}

		if($eEnrollment['cStructure']->count() > 1) {
			$h .= $form->dynamicGroup($eEnrollment, 'structure');
		} else {
			$h .= $form->hidden('structure', $eEnrollment['cStructure']->empty() ? '' : $eEnrollment['cStructure']->first());
		}

		if($eEnrollment->hasViveaQuestion()) {
			$h .= $form->dynamicGroup($eEnrollment, 'vivea*', function(\PropertyDescriber $d) {
				$d->attributes = ['oninput' => 'LearningDate.changePersonal(this)'];
			});
		}

		if($eEnrollment->hasPersonalFields()) {
			$h .= DateEnrollmentUi::getPersonalDetailFields($form, $eEnrollment);
		}

		$h .= new EnrollmentAnswerUi()->getFields($form, $eEnrollment['cEnrollmentQuestion']);

		if($eEnrollment->hasConditions()) {
			$h .= $this->getConditionsField($form, $eEnrollment);
		}

		if($eEnrollment->hasFundingQuestion()) {

			$h .= $form->dynamicGroup($eEnrollment, 'fundingRequested');

			$footer = $form->submit($label, ['data-label' => $label, 'data-label-requested' => $send]);

		} else if($eCourse['onlineConfirm'] === \structure\Community::ALWAYS) {

			$title = $send;

			$h .= $form->group(
				content: \util\FormUi::info(s("{value} confirme chaque inscription. Un e-mail vous le dira.", encode($eCourse['community']['name'])))
			);

			$footer = $form->submit($send);

		} else {
			$footer = $form->submit($label);
		}

		return new \Panel(
			id: 'panel-learning-enrollment',
			title: $title,
			dialogOpen: $form->openAjax('/learning/enrollment:doCreate', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	/**
	 * Les conditions du réseau et leur case, sous leur propre titre : une formation en ligne ne
	 * demande aucun engagement de présence, donc sa seule case n'a pas de bloc à rejoindre. Elle poste
	 * `conditions`, et l'inscription garde l'heure où elle a été cochée (`conditionsAcceptedAt`).
	 */
	protected function getConditionsField(\util\FormUi $form, Enrollment $eEnrollment): string {

		$community = encode($eEnrollment['eStructureCommunity']['name']);

		$h = '<h3 class="mt-2">'.s("Les conditions de {value}", $community).'</h3>';
		$h .= '<div class="mb-1">'.new \editor\EditorUi()->value($eEnrollment['eStructureCommunity']->getCommunity('learningConditions')).'</div>';

		$h .= $form->group(
			content: $form->checkbox('conditions', '1', [
				'callbackLabel' => fn($input) => $input.' <b>'.s("J'accepte les conditions de {value}", $community).'</b>'
			]),
			attributes: ['data-wrapper' => 'conditions']
		);

		return $h;

	}

	/**
	 * La marque de la fiche quand la demande attend le réseau, à la place de « S'inscrire » : les
	 * formes et les mots de la marque d'une date (`DateEnrollmentUi::getMineTexts()`), pour que l'état
	 * se reconnaisse d'une formation à l'autre.
	 */
	public function getRequest(Enrollment $eEnrollment): string {

		[$label, $class, $action, $confirm] = DateEnrollmentUi::getMineTexts(DateEnrollment::REQUESTED);

		$h = '<div>';
			$h .= '<a class="btn btn-badge badge '.$class.' dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';
			$h .= '<div class="dropdown-list">';
				$h .= '<a data-ajax="/learning/enrollment:doCancel" post-id="'.$eEnrollment['id'].'" class="dropdown-item" data-confirm="'.s("Annuler votre demande d'inscription à cette formation ?").'" data-waiter>'.$action.'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'inscription confirmée à une formation en ligne, dans la même forme qu'une demande
	 * (`getRequest()`) : le badge dit l'état, son menu porte le départ.
	 */
	public function getLeave(Enrollment $eEnrollment): string {

		[$label, $class] = DateEnrollmentUi::getMineTexts(DateEnrollment::CONFIRMED);

		$h = '<div>';
			$h .= '<a class="btn btn-badge badge '.$class.' dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';
			$h .= '<div class="dropdown-list">';
				$h .= '<a data-ajax="/learning/enrollment:doLeave" post-id="'.$eEnrollment['id'].'" class="dropdown-item" data-confirm="'.s("Quitter cette formation ? Vous n'aurez plus accès aux leçons. Votre progression vous sera rendue si vous vous inscrivez de nouveau.").'" data-waiter>'.s("Quitter la formation").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les demandes à confirmer, en tête du suivi d'une formation en ligne, que l'annulation redessine
	 * seules (`learning-enrollment-requests`). Le bloc reste dans la page sans demande, vide, pour
	 * que la réponse ciblée trouve toujours sa place. Sous 768 px, chaque demande se lit en carte
	 * (util-table-stack), la roue en tête à côté du nom.
	 */
	public function getRequests(Course $eCourse, \Collection $cEnrollment): string {

		$h = '<div id="learning-enrollment-requests">';

			if($cEnrollment->notEmpty()) {

				$h .= \main\DesignUi::getTitle('h3', s("À confirmer").' '.\main\DesignUi::getCounter($cEnrollment->count()));

				$h .= '<div class="util-table util-table-even util-table-stack util-list-cards learning-table-enrolled learning-table-enrolled-answer mb-2">';

					$h .= '<div class="util-table-head">';
						$h .= '<div>'.s("Stagiaire").'</div>';
						$h .= '<div>'.s("Adresse e-mail").'</div>';
						$h .= '<div>'.s("Reçue le").'</div>';
						$h .= '<div></div>';
						$h .= '<div></div>';
					$h .= '</div>';

					foreach($cEnrollment as $eEnrollment) {
						$h .= $this->getRequestRow($eEnrollment);
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La structure au titre de laquelle la personne s'inscrit, comme `DateEnrollmentUi::getStructure()` le dit
	 * d'une inscription à une date.
	 */
	public static function getStructure(Enrollment $eEnrollment): string {
		return $eEnrollment['structure']->empty() ? s("À titre personnel") : encode($eEnrollment['structure']['name']);
	}

	/**
	 * La demande de prise en charge se dit sous le nom, avec la structure : c'est elle qui fait
	 * attendre la demande quand le réseau ne confirme que celles-là. La confirmation est le geste
	 * qu'attend le rang, posé sur lui comme sur la liste des inscrits d'une date
	 * (`DateEnrollmentUi::getAnswer()`), et la roue ne garde que l'annulation (décidé le 2026-12-11).
	 * Le titre « À confirmer » dit l'état du bloc entier : aucun rang n'en est détaché par un fond.
	 */
	protected function getRequestRow(Enrollment $eEnrollment): string {

		$structure = self::getStructure($eEnrollment);

		$h = '<div class="util-table-row" id="learning-enrollment-'.$eEnrollment['id'].'">';

			$h .= '<div>';
				$h .= '<b>'.$eEnrollment['user']->getName().'</b>';
				$h .= '<div class="util-annotation">'.($eEnrollment['fundingRequested'] === TRUE ? s("{structure}, prise en charge demandée", ['structure' => $structure]) : $structure).'</div>';
			$h .= '</div>';
			$h .= '<div>'.SupervisorUi::getEmail($eEnrollment['user']['email']).'</div>';
			$h .= '<div data-label="'.s("Reçue le").'">'.\util\DateUi::numeric($eEnrollment['createdAt'], \util\DateUi::DAY_MONTH).'</div>';
			$h .= '<div class="util-table-stack-answer util-table-stack-answer-end learning-enrolled-answer">';
				$h .= '<a data-ajax="/learning/enrollment:doConfirm" post-id="'.$eEnrollment['id'].'" class="btn btn-outline-primary btn-sm" data-waiter>'.s("Confirmer l'inscription").'</a>';
			$h .= '</div>';
			$h .= '<div class="text-end util-table-stack-action">'.$this->getRequestActions($eEnrollment).'</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getRequestActions(Enrollment $eEnrollment): string {

		$items = '<a href="/learning/enrollment:cancelByCommunity?id='.$eEnrollment['id'].'" class="dropdown-item">'.s("Annuler la demande").'</a>';

		return \main\DesignUi::getGear($items, $eEnrollment['user']->getName(), 'btn-sm');

	}

	protected static function getCourseUrl(Enrollment $eEnrollment): string {
		return \Lime::getUrl().CourseUi::url($eEnrollment['course']);
	}

	/**
	 * À la confirmation par le réseau. La personne commence depuis la fiche.
	 */
	public function getConfirmedMail(Enrollment $eEnrollment): array {

		$eCourse = $eEnrollment['course'];

		return \main\MailSoftwareUi::format(
			s("Votre inscription à la formation « {value} » est confirmée", $eCourse['name']),
			heroTitle: s("Inscription confirmée"),
			heroText: s("{community} confirme votre inscription à la formation « {course} ».", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name'])]),
			buttonLabel: s("Voir la formation"),
			buttonUrl: self::getCourseUrl($eEnrollment)
		);

	}

	/**
	 * À la personne, quand le réseau annule sa demande. L'adresse d'envoi ne reçoit pas de réponse :
	 * c'est le contact (`DateEnrollmentUi::getContact()`) qui permet d'en savoir plus.
	 */
	public function getCanceledByCommunityMail(Enrollment $eEnrollment, Supervisor $eSupervisorContact, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse = $eEnrollment['course'];

		$title = s("Votre demande d'inscription à la formation « {value} » est annulée", $eCourse['name']);
		$content = '<p>'.implode(' ', array_filter([DateEnrollmentUi::getContact($eCourse['community'], $eSupervisorContact), s("Vous pouvez vous inscrire de nouveau depuis la fiche de la formation.")])).'</p>';

		if($template !== NULL) {
			[$title, $content] = MailTemplateUi::applyTemplate(self::getCustomizeValues(Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, $eEnrollment), $subject, $template, $title, $content);
		}

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			heroTitle: s("Demande annulée"),
			heroText: s("{community} annule votre demande d'inscription à la formation « {course} ».", ['community' => encode($eCourse['community']['name']), 'course' => encode($eCourse['name'])]),
			buttonLabel: s("Voir la formation"),
			buttonUrl: self::getCourseUrl($eEnrollment)
		);

	}

	/**
	 * Le panneau qui remplace la confirmation de « Annuler la demande » : ce que le geste change, puis
	 * l'e-mail que la personne recevra (`$mail`, vide pour un compte fermé, à qui rien ne part).
	 */
	public function cancelByCommunity(Enrollment $eEnrollment, array $mail): \Panel {

		$eCourse = $eEnrollment['course'];

		$lines = [
			($mail === [])
				? ['icon' => 'envelope-slash', 'text' => s("<b>Aucun e-mail</b> ne partira, cette personne n'a plus de compte.")]
				: ['icon' => 'envelope', 'text' => s("<b>{value}</b> recevra un e-mail qui annonce l'annulation.", $eEnrollment['user']->getName())],
			['icon' => 'x-circle', 'text' => s("Sa demande passera à « Annulée ».")]
		];

		$test = MailTemplateUi::getTestButton('/learning/enrollment:doTestMail', ['id' => $eEnrollment['id']]);

		$h = \main\DesignUi::getWeigh('info', 'x-circle', NULL, NULL, $lines, [s("La personne peut s'inscrire de nouveau depuis la fiche de la formation.")], NULL);

		$h .= '<div class="flex-buttons mt-1">';
			$h .= '<a data-ajax="/learning/enrollment:doCancelByCommunity" post-id="'.$eEnrollment['id'].'" class="btn btn-primary" data-waiter>'.s("Annuler la demande").'</a>';
			$h .= '<a class="btn btn-outline-primary" onclick="Lime.Panel.closeLast()">'.s("Garder la demande").'</a>';
			if($mail !== [] and MailTemplateUi::hasPreview($mail) === FALSE) {
				$h .= $test;
			}
		$h .= '</div>';

		if($mail !== []) {
			$h .= MailTemplateUi::getSend(MailTemplateUi::getCustomizeButton($eCourse['community'], Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY, $eCourse['id']), $test, $mail);
		}

		return new \Panel(
			id: 'panel-learning-enrollment-cancel',
			title: s("Annuler la demande ?"),
			subTitle: encode($eCourse['name']),
			body: $h
		);

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => s("E-mail d'une demande annulée par l'équipe")
		};

	}

	public static function getCustomizeLabel(string $type): string {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => s("Texte d'accompagnement, avant le contact de la formation")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => [
				'formation' => s("Nom de la formation"),
				'reseau' => s("Nom du réseau")
			]
		};

	}

	public static function getCustomizeValues(string $type, Enrollment $eEnrollment): array {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => [
				'formation' => encode($eEnrollment['course']['name']),
				'reseau' => encode($eEnrollment['course']['community']['name'])
			]
		};

	}

	public static function getCustomizeBlocks(string $type, Enrollment $eEnrollment): array {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => []
		};

	}

	// Le titre du code, et aucun texte : un e-mail qui n'est pas personnalisé reste celui du code.
	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => [s("Votre demande d'inscription à la formation « @formation » est annulée"), '']
		};

	}

	/**
	 * L'aperçu du panneau de personnalisation, sur la demande d'exemple
	 * (`EnrollmentLib::getCustomizeExample()`).
	 */
	public function getCustomizePreview(string $type, Enrollment $eEnrollment, ?string $subject, ?string $template): array {

		if($eEnrollment['course']->exists() === FALSE) {
			$eEnrollment['course']['name'] = s("Nom de la formation");
		}

		return match($type) {
			Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => $this->getCanceledByCommunityMail($eEnrollment, $eEnrollment['eSupervisorContact'], $subject, $template)
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Enrollment::model()->describer($property, [
			'structure' => s("Au nom de"),
			'fundingRequested' => s("Prise en charge"),
		]);

		switch($property) {

			case 'structure' :
				$d->field = 'radio';
				$d->values = fn(Enrollment $e) => DateEnrollmentUi::getStructureValues($e, TRUE, FALSE);
				$d->attributes = ['oninput' => 'LearningDate.changeStructureAddress(this)'];
				$d->required = TRUE;
				break;

			// Aucun choix coché d'avance (`Enrollment::properties()`) : chacun dit ce qui le suit.
			case 'fundingRequested' :
				$d->field = 'radio';
				$d->values = function(Enrollment $e) {

					return [
						0 => \util\FormUi::radioOption(s("Sans prise en charge"), s("Vous êtes inscrit dès l'envoi et vous pouvez commencer.")),
						1 => \util\FormUi::radioOption(s("Je demande une prise en charge"), s("{value} confirme votre inscription. Un e-mail vous le dira.", encode($e['course']['community']['name']))),
					];

				};
				$d->attributes = ['onchange' => 'LearningEnrollment.changeFunding(this)'];
				$d->required = TRUE;
				break;

			default :
				DateEnrollmentUi::describePersonal($property, $d);
				break;

		}

		return $d;

	}

}
?>
