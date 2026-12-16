<?php
namespace learning;

/**
 * L'ouverture d'une formation de groupe, aux promotions d'un groupe de formation ou aux membres d'un
 * réseau : le panneau où l'équipe la règle, ce que la fenêtre de lecture d'une promotion dit au
 * stagiaire sur la carte de la formation, et l'e-mail qui l'annonce.
 */
class ShareUi {

	public function __construct() {

		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');

	}

	/**
	 * La tuile du tableau de bord d'un membre du réseau qui n'est pas de l'équipe : les formations que
	 * le réseau lui montre (`ShareLib::getNetworkCoursesByUserAndCommunity()`), que l'onglet
	 * Formations détaille. Chacune mène où mène sa carte : la page publique du réseau pour une
	 * formation datée où il n'a pas de place confirmée, dont la fiche lui serait refusée.
	 */
	public function getDashboard(\structure\Structure $eStructure, \Collection $cCourse, int $shares): string {

		if($cCourse->empty()) {
			return '';
		}

		$h = \structure\StructureCommunityUi::getDashboardFigure($shares, p("formation proposée par le réseau", "formations proposées par le réseau", $shares));

		$rows = '';
		foreach($cCourse as $eCourse) {
			$cells = '<div>';
				$cells .= '<a href="'.($eCourse['proposed'] ? CourseUi::urlProposed($eCourse) : CourseUi::url($eCourse)).'">'.encode($eCourse['name']).'</a>';
				$cells .= $this->getDashboardProgress($eCourse);
			$cells .= '</div>';
			$rows .= \main\DesignUi::getRow('div', $cells);
		}
		$h .= \main\DesignUi::getRows($rows);

		$h .= \structure\StructureCommunityUi::getDashboardMore(\structure\StructureUi::urlCommunityLearning($eStructure), s("Toutes les formations"));

		return \structure\StructureCommunityUi::getDashboardTile('learning', s("Formations"), $h);

	}

	/**
	 * L'avancement avec les mots de la bande de la carte (`ProgressUi::getBand()`), sans sa barre :
	 * une ligne de tuile n'en a pas la place. Une formation sans leçon n'a rien à suivre.
	 */
	private function getDashboardProgress(Course $eCourse): string {

		if($eCourse->isDone()) {
			$progress = s("Suivie en entier");
		} else if($eCourse['lessons'] === 0) {
			return '';
		} else {
			$progress = ProgressUi::getProgress($eCourse);
		}

		return '<div class="util-annotation">'.$progress.'</div>';

	}

	/**
	 * Un groupe par promotion proposée : son nom en libellé, la case qui la partage, puis
	 * l'ouverture et l'échéance, qui ne se saisissent que case cochée. Une case décochée laisse ses
	 * dates vides, et la cocher reprend l'ouverture du jour que porte le partage à créer
	 * (`data-default`).
	 *
	 * `$cShare` sont les partages des cases cochées, tels que le panneau les posterait, préparés par
	 * `ShareLib::fillAnnounceSend()` : l'annonce qu'ils envoient se pèse sous l'introduction, et son
	 * e-mail suit « Enregistrer ». Cocher une case ou changer une date les recalcule
	 * (`LearningShare.preview()`, `doSharePreview`).
	 */
	public function share(Course $eCourse, \Collection $cChapter, \Collection $cSection, \Collection $cShare): \Panel {

		$form = new \util\FormUi();

		$h = '<p>'.s("Les stagiaires des promotions cochées trouvent la formation dans « Mes formations ». Les membres de l'équipe la voient toujours.").'</p>';

		$h .= $form->hidden('id', $eCourse);

		if($cSection->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucune promotion ouverte"),
				s("Les promotions closes ne reçoivent plus de nouvelle formation.")
			);

			return $this->getPanel($form, s("Ouvrir à une promotion"), $eCourse, $cChapter, $h);

		} else {

			$h .= $this->getAnnounceWeigh($eCourse, $cShare);

			foreach($cSection as $eSection) {
				$h .= $this->getSection($form, $eSection);
			}

			$h .= '<p class="util-annotation">'.s("Sans échéance, elle reste ouverte.").'</p>';

		}

		return $this->getPanel($form, s("Ouvrir à une promotion"), $eCourse, $cChapter, $h, $this->getAnnounceSend($form, $eCourse, $cShare));

	}

	/**
	 * Le panneau d'un réseau, qui envoie l'e-mail d'annonce à ses membres : ils voient déjà la
	 * formation publiée, et l'e-mail seul reste à décider (décision du 10/12, maquette G202). La
	 * première fois, il part à tous les membres hors de l'équipe ; ensuite, aux seuls membres qui ne
	 * l'ont pas reçu, comme ceux arrivés depuis (`ShareLib::claimAnnounceMembers()`). `$eShare` est
	 * l'annonce qu'il reprend, ou celle que l'envoi créera (`ShareLib::getForNetworkPanel()`), et la
	 * formation porte le nombre de membres (`members`) et de ceux que l'envoi atteindrait (`targets`).
	 *
	 * L'envoi se pèse en tête, avec son bouton : le panneau n'a pas d'autre champ que l'audience, posée
	 * d'avance. L'aperçu de l'e-mail suit. Un réseau sans membre hors de l'équipe n'a rien à envoyer :
	 * `doShare` refuse alors tout envoi (`Course::acceptShareAudience()`).
	 */
	public function shareNetwork(Course $eCourse, \Collection $cChapter, Share $eShare): \Panel {

		$eCourse->expects(['members', 'targets']);

		$form = new \util\FormUi();

		$h = $form->hidden('id', $eCourse);

		$title = s("Envoyer l'e-mail aux membres");

		if($eCourse['members'] === 0) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Aucun membre"),
				s("Le réseau ne compte aucun membre hors de son équipe.")
			);

			return $this->getPanel($form, $title, $eCourse, $cChapter, $h);

		}

		$h .= $form->hidden('audience', Share::MEMBERS);

		$cShare = new \Collection([$eShare->getKey() => $eShare]);

		$h .= $this->getAnnounceWeigh($eCourse, $cShare, $form->submit(s("Envoyer l'e-mail")));

		return $this->getPanel($form, $title, $eCourse, $cChapter, $h, $this->getAnnounceSend($form, $eCourse, $cShare));

	}

	/**
	 * « Enregistrer » suit le dernier champ, dans le corps, avec l'e-mail de l'annonce dessous
	 * (`$send`, `getAnnounceSend()`), et la croix du panneau suffit à le fermer sans enregistrer.
	 * Sans promotion ni membre à proposer, il n'a rien à enregistrer et ne porte aucun bouton : un
	 * envoi ne porterait aucune audience et se ferait refuser sur un champ que l'écran ne montre pas.
	 */
	private function getPanel(\util\FormUi $form, string $title, Course $eCourse, \Collection $cChapter, string $body, string $send = ''): \Panel {

		$body .= $send;

		return new \Panel(
			id: 'panel-learning-course-share',
			title: $title,
			subTitle: CourseUi::getPublicationSubTitle($eCourse, $cChapter),
			dialogOpen: $form->openAjax('/learning/course:doShare', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $body
		);

	}

	/**
	 * Ce que l'enregistrement enverra, pesé avant le choix (`targets` et `eUserAnnounce`,
	 * `ShareLib::fillAnnounceSend()`), sous un id que `doSharePreview` réécrit.
	 *
	 * Pour un réseau : le nombre de membres que l'e-mail atteindra, et le bouton qui l'envoie
	 * (`$action`). Un membre qui l'a déjà reçu ou qui est inscrit n'est pas compté, et la ligne
	 * dessous ne le dit que lorsqu'elle retire quelqu'un. Sans personne à prévenir, pas de bouton.
	 *
	 * Pour un groupe : une ligne par promotion cochée qui envoie, dans l'ordre du formulaire, le jour
	 * du départ pour celle qui ouvre plus tard, que le cron annonce le matin de son ouverture. Une
	 * promotion déjà annoncée n'envoie rien, et le dit avec le jour de son annonce, comme un réseau ;
	 * une promotion dont l'échéance est passée n'envoie rien et ne se dit pas.
	 */
	public function getAnnounceWeigh(Course $eCourse, \Collection $cShare, ?string $action = NULL): string {

		$h = '<div id="learning-share-weigh">';

		if($eCourse['community']->isNetwork()) {
			$h .= $this->getAnnounceWeighNetwork($eCourse, $action);
		} else {
			$h .= $this->getAnnounceWeighSection($eCourse, $cShare);
		}

		$h .= '</div>';

		return $h;

	}

	protected function getAnnounceWeighNetwork(Course $eCourse, ?string $action): string {

		if($eCourse['targets'] === 0) {

			return \main\DesignUi::getWeigh('info', 'send', NULL, NULL, [
				['icon' => 'envelope-slash', 'text' => s("<b>Aucun e-mail</b> ne partira, aucun membre n'est à prévenir.")],
			], [], NULL);

		}

		$rest = ($eCourse['targets'] < $eCourse['members']) ? [s("Les membres déjà inscrits ou déjà prévenus ne le reçoivent pas.")] : [];

		return \main\DesignUi::getWeigh('info', 'send', NULL, NULL, [
			['icon' => 'envelope', 'text' => p("<b>Un membre</b> recevra l'e-mail.", "<b>{value} membres</b> recevront l'e-mail.", $eCourse['targets'])],
		], $rest, NULL, $action);

	}

	protected function getAnnounceWeighSection(Course $eCourse, \Collection $cShare): string {

		$consequences = [];
		$announced = [];
		$pending = FALSE;
		$counted = FALSE;

		foreach($cShare as $eShare) {

			$section = encode($eShare['section']['name']);

			if($eShare['announcedAt'] !== NULL) {
				$announced[] = s("L'annonce du {date} à la promotion « {section} » ne repart pas.", ['section' => $section, 'date' => \util\DateUi::textual($eShare['announcedAt'], \util\DateUi::DATE)]);
				continue;
			}

			if($eShare->isOpen() === FALSE) {
				$consequences[] = ['icon' => 'calendar-event', 'text' => s("<b>La promotion « {section} »</b> recevra l'annonce par e-mail le matin du {date}, à son ouverture.", ['section' => $section, 'date' => \util\DateUi::textual($eShare['opensAt'], \util\DateUi::DATE)])];
			} else if($eShare->acceptProgress()) {

				$pending = TRUE;

				if($eShare['targets'] > 0) {
					$consequences[] = ['icon' => 'envelope', 'text' => p("<b>Un stagiaire</b> de la promotion « {section} » recevra l'annonce par e-mail à l'enregistrement.", "<b>{value} stagiaires</b> de la promotion « {section} » recevront l'annonce par e-mail à l'enregistrement.", $eShare['targets'], ['section' => $section])];
					$counted = TRUE;
				}

			}

		}

		if($consequences === []) {

			if($pending === FALSE) {
				return ($announced === []) ? '' : \main\DesignUi::getWeigh('info', 'envelope-check', NULL, NULL, [], $announced, NULL);
			}

			return \main\DesignUi::getWeigh('info', 'send', NULL, NULL, [
				['icon' => 'envelope-slash', 'text' => s("<b>Aucun e-mail</b> ne partira, aucun stagiaire n'est à prévenir.")],
			], $announced, NULL);

		}

		return \main\DesignUi::getWeigh('info', 'send', NULL, NULL, $consequences, [
			...($counted ? [s("Les stagiaires déjà inscrits ou déjà prévenus ne reçoivent pas l'annonce.")] : []),
			...$announced
		], NULL);

	}

	/**
	 * « Enregistrer », puis l'e-mail tel qu'il partira, sous un id que `doSharePreview` réécrit.
	 *
	 * L'aperçu et « Personnaliser l'e-mail » viennent de `base/mail`, qui rend l'aperçu par
	 * l'observateur `getMailExample` : sans lui, la version publique envoie l'e-mail du code et
	 * n'en montre rien. L'e-mail de test reste, seule façon d'y voir l'e-mail avant l'envoi, et part
	 * à qui le demande. Personnaliser l'e-mail est un geste des gérants (`Structure::canManage()`),
	 * que le panneau de `base/mail` exige aussi ; l'aperçu et le test sont à toute l'équipe.
	 *
	 * Sans aperçu, ces boutons se rangent à côté d'« Enregistrer » ; ils ne paraissent pas quand
	 * l'enregistrement n'envoie rien, ni maintenant ni à l'ouverture d'une promotion. L'e-mail montré
	 * est celui d'un destinataire de la première promotion qui part à l'enregistrement.
	 *
	 * Le panneau d'un réseau porte son bouton dans la pesée de l'envoi (`getAnnounceWeighNetwork()`) :
	 * il ne reste ici que l'aperçu de l'e-mail, ou sans lui ses deux boutons.
	 */
	public function getAnnounceSend(\util\FormUi $form, Course $eCourse, \Collection $cShare): string {

		$withMail = \structure\StructureSetting::hasMailPackage();

		$customize = MailTemplateUi::getCustomizeButton($eCourse['community'], Share::CUSTOMIZE_ANNOUNCE, $eCourse['id']);
		$test = '<a class="btn btn-outline-primary" onclick="LearningShare.test(this)">'.\Asset::icon('envelope').' '.s("Envoyer un e-mail de test").'</a>';

		if($eCourse['community']->isNetwork()) {

			$h = '<div id="learning-share-send">';

				if($eCourse['targets'] > 0 and $withMail) {
					$h .= MailTemplateUi::getSend($customize, $test, $this->getAnnounceMail($eCourse, $eCourse['eUserAnnounce'], ...$eCourse['mailTemplate']), title: s("Aperçu de l'e-mail"));
				} else if($eCourse['targets'] > 0) {
					$h .= '<div class="flex-buttons mt-1">'.$customize.$test.'</div>';
				}

			$h .= '</div>';

			return $h;

		}

		$later = FALSE;

		foreach($cShare as $eShare) {

			if(
				$eShare['announcedAt'] === NULL and
				$eShare->isOpen() === FALSE
			) {
				$later = TRUE;
			}

		}

		$h = '<div id="learning-share-send">';

			if($eCourse['targets'] > 0 and $withMail) {

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

				$h .= MailTemplateUi::getSend($customize, $test, $this->getAnnounceMail($eCourse, $eCourse['eUserAnnounce'], ...$eCourse['mailTemplate']));

			} else if($eCourse['targets'] > 0 or $later) {

				$h .= $form->group(
					content: '<div class="flex-buttons">'.$form->submit(s("Enregistrer")).$customize.$test.'</div>'
				);

			} else {

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			}

		$h .= '</div>';

		return $h;

	}

	protected function getSection(\util\FormUi $form, \structure\Section $eSection): string {

		$eShare = $eSection['eShare'];
		$checked = $eShare->exists();
		$id = $eSection['id'];

		$label = encode($eSection['name']).' '.\main\DesignUi::getCounter($eSection['learners']);

		if($eSection->isClosed()) {
			$label .= ' <span class="util-annotation">'.s("Promotion close").'</span>';
		}

		$content = $form->checkbox('section[]', $id, [
			'checked' => $checked,
			'onclick' => 'LearningShare.toggle(this)',
			'callbackLabel' => fn($input) => $input.' '.s("Ouvrir la formation à cette promotion")
		]);

		$content .= $form->inputGroup(
			$form->addon(s("Du")).
			$form->date('opensAt['.$id.']', $checked ? $eShare['opensAt'] : NULL, [
				'disabled' => $checked ? NULL : TRUE,
				'data-default' => $eShare['opensAt'],
				'onchange' => 'LearningShare.preview(this.form)'
			]).
			$form->addon(s("au")).
			$form->date('dueAt['.$id.']', $checked ? $eShare['dueAt'] : NULL, [
				'disabled' => $checked ? NULL : TRUE,
				'onchange' => 'LearningShare.preview(this.form)'
			]),
			['class' => 'mt-1']
		);

		// Les deux dates dans un seul wrapper : un refus de l'une ou de l'autre s'affiche sous la
		// promotion, comme la période d'une distribution (`amap/ui/Distribution.u.php`).
		return $form->group($label, $content, ['for' => FALSE, 'data-wrapper' => 'opensAt['.$id.'] dueAt['.$id.']']);

	}

	/**
	 * La bande de la carte d'une formation que la promotion n'a pas encore ouverte : le jour où elle
	 * s'ouvre, à la place de la progression.
	 */
	public static function getOpensBand(Share $eShare): string {
		return '<div class="util-deck-band"><span>'.s("Ouvre le {value}", \util\DateUi::numeric($eShare['opensAt'], \util\DateUi::DATE)).'</span></div>';
	}

	/**
	 * L'échéance de la promotion, que la bande de progression de la carte porte à la suite (planche
	 * carte-hierarchie du 02/10, bandes C) : jusqu'à quand la suivre, ou que l'échéance est passée.
	 * Rien hors promotion, sans échéance, ou une fois la formation suivie en entier.
	 */
	public static function getCardDue(Course $eCourse, Share $eShare): ?string {

		if(
			$eShare->empty() or
			$eShare['dueAt'] === NULL or
			$eCourse->isDone()
		) {
			return NULL;
		}

		return $eShare->acceptProgress() ? self::getDue($eShare) : self::getDuePast($eShare);

	}

	/**
	 * L'échéance d'une formation ouverte, sur la carte et sous le titre de la fiche.
	 */
	public static function getDue(Share $eShare): string {

		return s("À suivre avant le {value}", \util\DateUi::numeric($eShare['dueAt'], \util\DateUi::DATE));

	}

	/**
	 * Ce que lit le stagiaire à la place du geste de suivi, sur une formation figée.
	 */
	public static function getDuePast(Share $eShare): string {

		return s("Échéance passée le {value}", \util\DateUi::numeric($eShare['dueAt'], \util\DateUi::DATE));

	}

	/**
	 * L'e-mail d'annonce d'une formation ouverte (F35), un par compte que les partages atteignent
	 * (`ShareLib::claimAnnounce()`) : ce qui est ouvert, par qui, et pour une promotion à quel titre
	 * et jusqu'à quand. Le compte d'une promotion porte ses promotions (`cSection`) et son échéance
	 * (`dueAt`) ; la formation ses leçons, leur durée, sa prochaine date et son réseau
	 * (`ShareLib::fillAnnounce()`).
	 *
	 * Un réseau propose la formation à ses membres, qui s'y inscrivent : l'e-mail ne dit pas
	 * qu'elle leur est ouverte, et ne porte pas d'échéance. Le bouton d'une formation datée mène à
	 * sa page publique, où l'on s'inscrit à une date, celui d'une formation en ligne à sa fiche.
	 *
	 * Une formation datée montre sa prochaine date, la durée et le prix de cette date, repris de la
	 * formation quand la date n'en porte pas ; sans date à venir, ni date ni prix, la fiche dira
	 * quand une date s'ouvre. Une formation en ligne montre ses leçons et leur durée.
	 *
	 * Le réseau ou le groupe peut écrire le titre et le texte (`$subject`, `$template`, lus par
	 * `ShareLib::fillAnnounce()`) : le texte prend la place du résumé, au-dessus des faits, et le
	 * reste demeure au code. Le texte par défaut, « @resume », rend l'e-mail du code.
	 */
	public function getAnnounceMail(Course $eCourse, \user\User $eUser, ?string $subject = NULL, ?string $template = NULL): array {

		$eCourse->expects(['lessons', 'minutes', 'eDateNext', 'eCommunity']);

		$values = self::getCustomizeValues(Share::CUSTOMIZE_ANNOUNCE, $eCourse, $eUser);

		$community = encode($eCourse['community']['name']);

		if($eCourse['community']->isNetwork()) {

			$title = s("{value} vous propose une formation", $eCourse['community']['name']);

			$heroText = $eCourse->isDated()
				? s("Le réseau {community} vous propose cette formation. Vous vous y inscrivez en votre nom, à la date de votre choix.", ['community' => $community])
				: s("Le réseau {community} vous propose cette formation en ligne. Vous vous y inscrivez en votre nom.", ['community' => $community]);

			$facts = [s("Réseau") => $community];

			$buttonLabel = s("Voir la formation et s'inscrire");

			if($eCourse->isDated() === FALSE) {
				$buttonUrl = \Lime::getUrl().CourseUi::url($eCourse);
			} else if($eCourse['eDateNext']->notEmpty()) {
				$buttonUrl = DatePublicUi::urlDate($eCourse['eCommunity'], $eCourse['eDateNext']);
			} else {
				$buttonUrl = DatePublicUi::urlList($eCourse['eCommunity']);
			}

			$buttonNote = NULL;

		} else {

			$eUser->expects(['cSection', 'dueAt']);

			$sections = self::getNames($eUser['cSection'], quoted: TRUE);
			$several = ($eUser['cSection']->count() > 1);

			$title = $several
				? s("Une nouvelle formation pour vos promotions")
				: s("Une nouvelle formation pour votre promotion");

			$heroText = $several
				? s("Le groupe {community} ouvre cette formation à vos promotions {sections}.", ['community' => $community, 'sections' => $sections])
				: s("Le groupe {community} ouvre cette formation à votre promotion {sections}.", ['community' => $community, 'sections' => $sections]);

			$facts = [s("Groupe") => $community];

			$buttonLabel = s("Lire la formation");
			$buttonUrl = \Lime::getUrl().CourseUi::url($eCourse);
			$buttonNote = $several
				? s("Vous la retrouverez aussi dans «&nbsp;Mes formations&nbsp;», sous le nom de vos promotions.")
				: s("Vous la retrouverez aussi dans «&nbsp;Mes formations&nbsp;», sous le nom de votre promotion.");

		}

		if($values['niveau'] !== '') {
			$facts[s("Niveau")] = $values['niveau'];
		}

		if($values['date'] !== '') {
			$facts[s("Prochaine date")] = $values['date'];
		}

		if($values['duree'] !== '') {
			$facts[s("Durée")] = $values['duree'];
		}

		if($values['prix'] !== '') {
			$facts[s("Prix")] = $values['prix'];
		}

		if($eCourse['community']->isNetwork() === FALSE) {
			$facts[s("Échéance")] = ($eUser['dueAt'] === NULL)
				? s("Aucune, la formation reste ouverte")
				: \util\DateUi::textual($eUser['dueAt'], \util\DateUi::DATE);
		}

		if($template === NULL) {
			$content = ($eCourse['summary'] === NULL) ? '' : '<p>'.encode($eCourse['summary']).'</p>';
		} else {

			$content = implode('', array_map(fn(string $paragraph) => '<p>'.$paragraph.'</p>', MailTemplateUi::getParagraphs($template, $values)));

			if($subject !== NULL) {
				$title = MailTemplateUi::getSubject($subject, $values, $title);
			}

		}

		return \main\MailSoftwareUi::format(
			$title,
			content: $content,
			heroTitle: encode($eCourse['name']),
			heroText: $heroText,
			facts: $facts,
			buttonLabel: $buttonLabel,
			buttonUrl: $buttonUrl,
			buttonNote: $buttonNote
		);

	}

	/**
	 * L'aperçu du panneau de personnalisation, sur la formation et le destinataire fabriqués par
	 * `ShareLib::getAnnounceExample()` tant que le groupe n'a rien publié : leurs textes s'écrivent ici.
	 */
	public function getAnnouncePreview(Course $eCourse, ?string $subject, string $template): array {

		if($eCourse->exists() === FALSE) {
			$eCourse['name'] = s("Nom de la formation");
			$eCourse['summary'] = s("Le résumé de la formation.");
		}

		$eUser = $eCourse['eUserAnnounce'];

		foreach($eUser['cSection'] as $eSection) {

			if($eSection['name'] === NULL) {
				$eSection['name'] = s("Nom de la promotion");
			}

		}

		return $this->getAnnounceMail($eCourse, $eUser, $subject, $template);

	}

	public static function getCustomizeTitle(string $type): string {

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => s("E-mail d'annonce d'une formation")
		};

	}

	public static function getCustomizeLabel(string $type): string {

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => s("Texte de présentation, avant les informations de la formation")
		};

	}

	public static function getCustomizeVariables(string $type): array {

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => [
				'formation' => s("Nom de la formation"),
				'reseau' => s("Nom du réseau ou du groupe"),
				'resume' => s("Résumé de la formation"),
				'date' => s("Prochaine date, pour une formation datée"),
				'duree' => s("Durée de la prochaine date, ou de la formation en ligne"),
				'prix' => s("Prix de la prochaine date"),
				'niveau' => s("Niveau de la formation"),
				'promotion' => s("Promotions du stagiaire, pour un groupe de formation"),
				'echeance' => s("Échéance du stagiaire, pour un groupe de formation")
			]
		};

	}

	/**
	 * Les valeurs, encodées pour le HTML, vides quand la donnée manque : un paragraphe qui en cite une
	 * vide ne part pas (`MailTemplateUi::getParagraphs()`). La promotion et l'échéance sont celles du
	 * stagiaire d'un groupe (`cSection`, `dueAt`), et toujours vides pour un réseau, dont l'e-mail ne
	 * nomme pas le destinataire.
	 */
	public static function getCustomizeValues(string $type, Course $eCourse, \user\User $eUser = new \user\User()): array {

		$eDateNext = $eCourse['eDateNext'];

		if($eDateNext->notEmpty()) {

			$date = DateUi::getDays($eDateNext);
			$duration = CourseUi::getDuration($eDateNext->getMinutes());
			$price = CourseUi::isPaidOnline($eCourse, $eDateNext)
				? CourseUi::getAmount($eDateNext->getPrice())
				: CourseUi::getPriceAmounts($eDateNext);

		} else {

			$volume = CourseUi::getVolume($eCourse);

			$date = '';
			$duration = ($volume === NULL) ? '' : $volume;
			$price = '';

		}

		$network = $eCourse['community']->isNetwork();

		if($network === FALSE) {
			$eUser->expects(['cSection', 'dueAt']);
		}

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => [
				'formation' => encode($eCourse['name']),
				'reseau' => encode($eCourse['community']['name']),
				'resume' => ($eCourse['summary'] === NULL) ? '' : encode($eCourse['summary']),
				'date' => $date,
				'duree' => $duration,
				'prix' => $price,
				'niveau' => $eCourse['level']->empty() ? '' : encode($eCourse['level']['name']),
				'promotion' => $network ? '' : self::getNames($eUser['cSection'], quoted: TRUE),
				'echeance' => ($network or $eUser['dueAt'] === NULL) ? '' : \util\DateUi::textual($eUser['dueAt'], \util\DateUi::DATE)
			]
		};

	}

	public static function getCustomizeBlocks(string $type, Course $eCourse): array {

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => []
		};

	}

	/**
	 * Un seul défaut pour un réseau et un groupe, dont le titre est celui que le code donne à
	 * l'annonce d'un réseau : `getCustomizeDefault()` ne connaît pas la structure.
	 */
	public static function getCustomizeDefault(string $type): array {

		return match($type) {
			Share::CUSTOMIZE_ANNOUNCE => [
				s("@reseau vous propose une formation"),
				s("@resume")
			]
		};

	}

	/**
	 * « A », « A et B », « A, B et C », chaque nom encodé, et entre guillemets quand `$quoted` le
	 * demande : un nom de promotion se lit mal sans eux au fil de la phrase (« à votre promotion
	 * Promotion 2026 »).
	 */
	private static function getNames(\Collection $c, bool $quoted = FALSE): string {

		$names = [];

		foreach($c as $e) {
			$names[] = $quoted ? '«&nbsp;'.encode($e['name']).'&nbsp;»' : encode($e['name']);
		}

		$last = array_pop($names);

		return ($names === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $names), 'last' => $last]);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Share::model()->describer($property, [
			'audience' => s("Ouvrir à"),
			'section' => s("Promotion"),
			'opensAt' => s("Ouverture"),
			'dueAt' => s("Échéance"),
		]);

		switch($property) {

			case 'audience' :
				$d->values = [
					Share::MEMBERS => s("Tous les membres du réseau"),
				];
				break;

		}

		return $d;

	}

}
?>
