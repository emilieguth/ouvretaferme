<?php
namespace learning;

/**
 * Une leçon : sa lecture, sur une page publique (`view/lesson.v.php`), et son édition par l'auteur de
 * la formation.
 */
class LessonUi {

	use \Notifiable;

	const EDITION_TABS = ['content', 'attachments', 'quiz'];

	const MODE_EDITION = 'edition';
	const MODE_PREVIEW = 'preview';

	const EDITION_MODES = [self::MODE_EDITION, self::MODE_PREVIEW];

	public function __construct() {
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'learning.js');
	}

	public static function url(Lesson $eLesson, array $query = []): string {
		return '/formation/lecon/'.$eLesson['id'].($query === [] ? '' : '?'.http_build_query($query));
	}

	/**
	 * La leçon dans le module qu'ouvre son lien de partage (`ChapterUi::urlLink()`).
	 */
	public static function urlModule(Chapter $eChapterModule, Lesson $eLesson): string {

		$eChapterModule->expects(['token']);

		return '/formation/module/'.$eChapterModule['token'].'/lecon/'.$eLesson['id'];

	}

	/**
	 * La leçon par la formation, ou par le lien du module quand le lecteur y est arrivé.
	 */
	protected static function urlReading(Lesson $eLesson, Chapter $eChapterModule): string {
		return $eChapterModule->empty() ? self::url($eLesson) : self::urlModule($eChapterModule, $eLesson);
	}

	public static function urlEdition(Lesson $eLesson): string {
		return self::url($eLesson).'/edition';
	}

	/**
	 * L'écran de l'auteur, son contenu dans le mode demandé. Le mode voyage dans l'adresse et nulle
	 * part ailleurs : sans lui, le contenu s'ouvre en édition. L'onglet du contenu est demandé avec
	 * lui, pour que la bascule y reste quel que soit l'onglet que le navigateur a retenu.
	 */
	public static function urlEditionMode(Lesson $eLesson, string $mode): string {

		return self::urlEdition($eLesson).'?tab=content'.match($mode) {
			self::MODE_EDITION => '',
			self::MODE_PREVIEW => '&mode='.self::MODE_PREVIEW,
		};

	}

	public static function urlLeave(Lesson $eLesson, string $destination): string {
		return '/learning/lesson:leave?id='.$eLesson['id'].'&destination='.$destination;
	}

	/**
	 * La marque d'une leçon vide (`Lesson::isWritten()`), partout où le programme la montre : la
	 * colonne d'une leçon, la fiche et son menu, le sommaire des tutoriels. Seule une formation en
	 * ligne la porte (`hasSoon()`).
	 */
	public static function getSoon(): string {
		return '<span class="badge badge-info">'.s("À venir").'</span>';
	}

	/**
	 * Une leçon vide d'une formation en ligne n'est pas encore écrite et se lit « À venir ». À des
	 * dates, les leçons sont les points abordés le jour même : une leçon vide y garde sa seule ligne,
	 * comme un sommaire, pour que personne n'y lise un programme pas prêt (décidé le 09/12).
	 */
	public static function hasSoon(Course $eCourse, Lesson $eLesson): bool {

		$eCourse->expects(['type']);

		return (
			$eLesson['written'] === FALSE and
			$eCourse['type'] === Course::ONLINE
		);

	}

	/**
	 * La forme calculée d'une leçon (`LessonLib::getFormat()`). Une leçon vide n'a pas de picto : elle
	 * n'a pas de forme, seulement son état.
	 */
	public static function getFormat(string $format): string {

		$icon = match($format) {
			Lesson::VIDEO => \Asset::icon('play-btn-fill').' ',
			Lesson::STEPS => \Asset::icon('list-ol').' ',
			Lesson::TEXT => \Asset::icon('file-text').' ',
			Lesson::EMPTY => '',
		};

		return '<span class="learning-format">'.$icon.self::p('format')->values[$format].'</span>';

	}

	public static function getSteps(int $steps): string {
		return p("{value}&nbsp;étape", "{value}&nbsp;étapes", $steps);
	}

	/**
	 * Ce que la leçon contient, puis sa durée, lus sur ses blocs (`LessonLib::fillReader()`). La vidéo
	 * passe devant les étapes, que la leçon lit à côté d'elle. Une leçon vide n'annonce rien, ni
	 * durée : il n'y a rien à y lire.
	 */
	public static function getFigures(Lesson $eLesson): array {

		if($eLesson['written'] === FALSE) {
			return [];
		}

		$figures = [];

		if($eLesson['eBlockVideo']->notEmpty()) {
			$figures[] = s("Vidéo");
		} else if($eLesson['steps'] > 0) {
			$figures[] = self::getSteps($eLesson['steps']);
		}

		if($eLesson['minutes'] !== NULL) {
			$figures[] = s("{value} de lecture", CourseUi::getDuration($eLesson['minutes']));
		}

		return $figures;

	}

	/**
	 * La bande de la leçon (`DesignUi::getPageHero()`) : son module en surtitre, la flèche de retour,
	 * vers la même adresse que le retour de la paire (`getBack()`), et sous le titre, après le bouton qui
	 * masque ou rend la colonne des leçons (`getSideToggle()`), sa place dans le module (`ChapterLib::fillPosition()`),
	 * sur toute leçon, puis ce qu'elle contient. Arrivé
	 * par le lien d'un module, le lecteur n'a pas de retour : la fiche n'est pas à lui.
	 */
	public function getHero(Lesson $eLesson, Course $eCourse, \Collection $cChapter, Chapter $eChapterModule = new Chapter()): string {

		$eLesson->expects(['positionNumber', 'positionTotal']);

		$eChapter = $cChapter[$eLesson['chapter']['id']];

		[$back] = $eChapterModule->empty() ? $this->getBack($eCourse) : [''];

		$figures = array_merge(
			[s("Leçon&nbsp;{number} sur&nbsp;{total}", ['number' => $eLesson['positionNumber'], 'total' => $eLesson['positionTotal']])],
			self::getFigures($eLesson)
		);

		return \main\DesignUi::getPageHero(
			encode($eLesson['name']).\structure\FeatureUi::getStatusStamp($eLesson['featureStatus']),
			label: CourseUi::getChapterName($eCourse, $eChapter),
			back: $back,
			lead: $this->getSideToggle().implode('&nbsp;· ', $figures)
		);

	}

	/**
	 * Le bouton qui masque ou rend la colonne des leçons (`getSide()`), dans la bande, à la même place
	 * dans les deux états : seul son libellé bascule (`LearningLessonSide`). Les deux libellés occupent la
	 * même case (util-btn-labels), l'un caché, pour que sa largeur, et la ligne qui le suit, ne bougent pas. Sous 992 px, la
	 * colonne passe au-dessus du contenu et rien ne s'y retire.
	 */
	public function getSideToggle(): string {

		$h = '<button type="button" id="learning-lesson-side-toggle" class="btn btn-sm btn-outline-primary mr-1 hide-md-down" data-side="shown" '.attr('onclick', 'LearningLessonSide.toggle()').'>';
			$h .= '<span class="util-btn-labels">';
				$h .= '<span class="learning-lesson-side-label-hide">'.\Asset::icon('layout-sidebar').' '.s("Masquer les leçons").'</span>';
				$h .= '<span class="learning-lesson-side-label-show">'.\Asset::icon('layout-sidebar-inset').' '.s("Afficher les leçons").'</span>';
			$h .= '</span>';
		$h .= '</button>';

		return $h;

	}

	/**
	 * La bande transparente de la leçon d'un réseau (`learning.css`), la colonne à
	 * gauche, que le téléphone pose en rangée au-dessus du contenu, comme celle de `/faq`. Elle porte
	 * sa formation, sous laquelle le navigateur retient l'onglet choisi d'un bloc à onglets d'une leçon
	 * à l'autre (`LearningLessonTabs`), et la colonne masquée ou non d'une leçon à l'autre
	 * (`LearningLessonSide`). Le disque qui remonte en haut suit le contenu, qui le porte
	 * (`MainScrollTop`).
	 */
	public function getBody(Course $eCourse, string $side, string $content): string {

		\Asset::js('main', 'scrollTop.js');

		$h = $side;
		$h .= '<div>';
			$h .= $content;
			$h .= '<button type="button" class="btn btn-outline-primary btn-only-icon util-scroll-top" '.attr('onrender', 'MainScrollTop.start(this)').'>'.\Asset::icon('arrow-up').'</button>';
		$h .= '</div>';

		return \main\DesignUi::getBand(
			$h,
			'learning-lesson',
			container: \main\DesignUi::getLayoutAsideContainer('17rem') + ['onrender' => 'LearningLessonSide.restore(this)'],
			attributes: ['data-course' => (string)$eCourse['id'], 'onrender' => 'LearningLessonTabs.start(this)']
		);

	}

	/**
	 * La colonne : la progression du stagiaire, puis les leçons du module. Elle compte et coche toutes
	 * les leçons, comme la fin de la formation (`Course::isDone()`), qui attend aussi les leçons vides :
	 * une leçon vide reste à suivre, et s'y lit « À venir » en ligne tant qu'elle ne l'est pas
	 * (`hasSoon()`). Elle n'est un lien que pour qui peut la cocher (`Lesson::isLinked()`), comme sur
	 * la fiche et le sommaire des tutoriels ; la leçon ouverte reste le sien. Un quiz
	 * réussi redessine la colonne entière (`view/response.v.php`), qui coche la leçon et compte une
	 * leçon suivie de plus. Par le lien d'un module, ses liens y restent.
	 * Au bureau, le bouton de la bande la masque pour rendre sa largeur à la leçon, et la rend
	 * (`getSideToggle()`).
	 */
	public function getSide(Lesson $eLesson, Course $eCourse, \Collection $cChapter, \Collection $cProgress, Enrollment $eEnrollment, Chapter $eChapterModule = new Chapter()): string {

		$eChapter = $cChapter[$eLesson['chapter']['id']];

		$h = $eEnrollment->notEmpty() ? new ProgressUi()->getColumn($eCourse) : '';

		$options = '';

		foreach($eChapter['cLesson'] as $eLessonChapter) {

			$selected = ($eLessonChapter['id'] === $eLesson['id']);
			$soon = (
				self::hasSoon($eCourse, $eLessonChapter) and
				$selected === FALSE
			);
			$linked = (
				$selected or
				$eLessonChapter->isLinked($eCourse)
			);

			$label = self::getNumbered($eCourse, $eLessonChapter);
			if($cProgress->offsetExists($eLessonChapter['id'])) {
				// Sur l'aplat de la leçon courante, le vert du succès se fond : la coche y prend l'encre
				// de l'entrée.
				$label .= ' '.\Asset::icon('check-circle-fill', $selected ? [] : ['class' => 'color-success']);
			} else if($soon) {
				$label .= ' '.self::getSoon();
			}

			if($linked) {
				$options .= \main\DesignUi::getFilterOption($label, ['href' => self::urlReading($eLessonChapter, $eChapterModule)], $selected);
			} else {
				$options .= \main\DesignUi::getFilterOption($label, disabled: TRUE);
			}

		}

		$h .= \main\DesignUi::getFilterNav($options, 'veil');

		return \main\DesignUi::getLayoutAsideSide($h, 'nav', ['id' => 'learning-lesson-side']);

	}

	/**
	 * La fin d'une formation en ligne, sur chaque leçon dès que toutes sont suivies
	 * (`LessonLib::fillEnd()`) : l'attestation et l'avis, les deux boutons de la fiche
	 * (`CourseUi::getStart()`), à la taille de ceux de la leçon. Un quiz réussi la pose sous sa
	 * section, par son identifiant (`view/response.v.php`).
	 */
	public function getEnd(Course $eCourse): string {

		$eCourse->expects(['withEnd']);

		if($eCourse['withEnd'] === FALSE) {
			return '';
		}

		$h = '<div id="learning-lesson-end" class="util-block-success mt-2">';
			$h .= '<h4>'.s("Vous avez suivi toute la formation").'</h4>';
			$h .= '<div class="flex-buttons mt-1">';
				$h .= CourseUi::getAttestationButton($eCourse, 'btn btn-primary');
				$h .= ReviewUi::getStartButton($eCourse, 'btn btn-outline-primary');
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La paire du bas de page, vers les voisines écrites de la leçon sur toute la formation
	 * (`LessonLib::fillWritten()`) : la précédente à gauche, la suivante à droite, rangée contre le bord
	 * droit. Chacune dit son côté par une flèche dans son surtitre, qui pointe vers le bord où elle mène,
	 * comme dans la maquette des tutoriels. Sans voisine d'un côté, la carte de ce côté ramène au sommaire
	 * ou à la fiche, rangée comme la voisine qu'elle remplace ; sans aucune voisine, il ne reste que ce
	 * retour, à gauche.
	 *
	 * Par le lien d'un module, les voisines sont celles du module, et rien ne ramène à la fiche : sans
	 * précédente, une cellule vide garde la suivante à droite, et sans aucune voisine la paire disparait.
	 */
	public function getPager(Lesson $eLesson, Course $eCourse, Chapter $eChapterModule = new Chapter()): string {

		$eLessonPrevious = $eLesson['eLessonPreviousWritten'];
		$eLessonNext = $eLesson['eLessonNextWritten'];

		if($eChapterModule->notEmpty()) {

			if(
				$eLessonPrevious->empty() and
				$eLessonNext->empty()
			) {
				return '';
			}

			$h = '<nav class="util-cards util-cards-2 mt-3">';
				$h .= $eLessonPrevious->empty()
					? '<div></div>'
					: $this->getPagerCard(self::urlModule($eChapterModule, $eLessonPrevious), s("Leçon précédente"), self::getNumbered($eCourse, $eLessonPrevious), FALSE);
				$h .= $eLessonNext->empty()
					? ''
					: $this->getPagerCard(self::urlModule($eChapterModule, $eLessonNext), s("Leçon suivante"), self::getNumbered($eCourse, $eLessonNext), TRUE);
			$h .= '</nav>';

			return $h;

		}

		[$backUrl, $backName] = $this->getBack($eCourse);

		$h = '<nav class="util-cards util-cards-2 mt-3">';

			if(
				$eLessonPrevious->empty() and
				$eLessonNext->empty()
			) {

				$h .= $this->getPagerCard($backUrl, s("Retour"), $backName);

			} else {

				$h .= $eLessonPrevious->empty()
					? $this->getPagerCard($backUrl, s("Retour"), $backName)
					: $this->getPagerCard(self::url($eLessonPrevious), s("Leçon précédente"), self::getNumbered($eCourse, $eLessonPrevious), FALSE);

				$h .= $eLessonNext->empty()
					? $this->getPagerCard($backUrl, s("Retour"), $backName, end: TRUE)
					: $this->getPagerCard(self::url($eLessonNext), s("Leçon suivante"), self::getNumbered($eCourse, $eLessonNext), TRUE);

			}

		$h .= '</nav>';

		return $h;

	}

	/**
	 * Une carte de la paire du bas de page, que la page d'un article reprend pour ses voisins
	 * (`HelpArticleUi::getPager()`).
	 */
	public function getPagerCard(string $url, string $kicker, string $title, bool $end = FALSE): string {

		$h = '<a href="'.$url.'" class="util-deck util-deck-round'.($end ? ' util-deck-end' : '').'">';
			$h .= \main\DesignUi::getDeckHeadVisual('', $title, kicker: '<div class="util-deck-kicker">'.($end ? '<span>'.$kicker.'</span>'.\Asset::icon('arrow-right') : \Asset::icon('arrow-left').'<span>'.$kicker.'</span>').'</div>');
		$h .= '</a>';

		return $h;

	}

	/**
	 * Où ramène la leçon, et son nom : une leçon de l'aide à l'aide, une leçon de la formation de
	 * comptabilité à sa page, un tutoriel d'une seule leçon, qui n'a pas de suite à reprendre, au
	 * sommaire des tutoriels, toute autre formation à sa fiche, qui reprend sa progression là où le
	 * sommaire la mêle à tous les tutoriels (`isHelp`, `isAccountingHelp` et `isTutorialSingle`, posés
	 * par la page).
	 */
	protected function getBack(Course $eCourse): array {

		if($eCourse['isHelp']) {
			return ['/aide', s("Toute l'aide")];
		}

		if($eCourse['isAccountingHelp']) {
			return [HelpUi::URL_ACCOUNTING, s("Toute la formation")];
		}

		if($eCourse['isTutorialSingle']) {
			return ['/tutoriels', s("Tous les tutoriels")];
		}

		return [CourseUi::url($eCourse), s("Fiche de la formation")];

	}

	/**
	 * Une leçon par son numéro et son nom, comme le menu de la fiche la nomme (`CourseUi::getMenu()`).
	 */
	protected static function getNumbered(Course $eCourse, Lesson $eLesson): string {

		return match($eCourse['type']) {
			Course::ONLINE => CourseUi::getLessonNumber($eCourse, $eLesson).' ',
			Course::REMOTE, Course::ONSITE, Course::MIXED => CourseUi::getLessonNumber($eCourse, $eLesson).'. '
		}.encode($eLesson['name']);

	}

	/**
	 * Ce que la leçon apprend, en tête de sa lecture (planche L8, bloc 2). Rien quand elle n'en dit
	 * pas : un libellé seul annoncerait un contenu qui n'existe pas.
	 */
	public function getObjective(Lesson $eLesson): string {

		if($eLesson['objective'] === NULL) {
			return '';
		}

		$h = '<div class="mb-2">';
			$h .= '<div class="util-label">'.self::p('objective')->label.'</div>';
			$h .= '<div>'.encode($eLesson['objective']).'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une leçon dont la fonctionnalité n'est pas encore ouverte au lecteur se lit quand même, et le dit
	 * en tête de sa lecture, sous le cachet du titre. La phrase d'un visiteur sans compte ne parle
	 * d'aucune structure : il n'en a pas.
	 */
	public function getFeature(Lesson $eLesson, bool $isLogged): string {

		if($eLesson['featureStatus'] !== \structure\FeatureLib::NOT_YET) {
			return '';
		}

		$h = '<div class="util-block-info mb-2">';
			$h .= $isLogged ? s("Cette fonctionnalité n'est pas encore ouverte à vos structures.") : s("Cette fonctionnalité n'est pas encore ouverte à tous.");
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le contenu de la leçon : la carte de la vidéo (`getVideoCard()`), puis ses blocs, où chaque liste
	 * d'étapes qui a une capture se lit dans son lecteur (`getReader()`), et le reste sur toute la
	 * largeur. Sous la largeur de deux colonnes, chaque étape garde sa capture sous son texte
	 * (`learning.css`).
	 *
	 * Une leçon vide le dit, sauf sur la page de lecture d'une formation à dates (`$eCourse`), où elle
	 * est un point abordé le jour même et n'annonce rien, comme sa ligne au programme (`hasSoon()`).
	 * L'aperçu de l'éditeur et l'aide ne passent pas de formation et gardent l'annonce.
	 */
	public function getContent(Lesson $eLesson, Course $eCourse = new Course()): string {

		if($eLesson['written'] === FALSE) {

			if(
				$eCourse->notEmpty() and
				self::hasSoon($eCourse, $eLesson) === FALSE
			) {
				return '';
			}

			return \main\DesignUi::getBlockEmpty(
				s("Cette leçon n'est pas encore écrite"),
				s("Elle paraîtra ici dès qu'elle le sera.")
			);

		}

		// Écrite par son seul quiz, la leçon n'a rien à lire : le quiz se rend à part, sous le contenu.
		if($eLesson['cBlock']->empty()) {
			return '';
		}

		$h = new \block\BlockUi(fn(\block\Block $eBlock, string $read) => $this->getReader($eLesson, $eBlock, $read))->render($eLesson['cBlockRead']);

		if($eLesson['videoCard']) {
			$h = '<div class="util-stack">'.$this->getVideoCard($eLesson).$h.'</div>';
		}

		return new PlaceholderUi()->replace($h, $eLesson);

	}

	/**
	 * La vidéo en tête de la leçon, à côté de son titre, qui mène aux étapes. Le texte que l'auteur a
	 * posé à côté d'elle vient avec : la carte remplace le bloc dans le fil, il n'aurait pas d'autre
	 * place. Il ne se lit qu'avec la vidéo à gauche ou à droite, comme dans le fil
	 * (`BlockTypeUi::renderVideo()`) : une autre disposition le garde sans le montrer.
	 */
	protected function getVideoCard(Lesson $eLesson): string {

		$title = $eLesson['eBlockVideo']['title'] ?? $eLesson['name'];

		$h = '<div class="util-card util-split learning-lesson-video">';

			$h .= new \block\BlockTypeUi()->getVideoFigure($eLesson['eBlockVideo']);

			$h .= '<div>';
				$h .= '<div class="util-label">'.s("Vidéo").'</div>';

				$h .= '<a href="#learning-lesson-steps" '.attr('onclick', 'LearningVideoCard.toSteps(event)').' class="util-deck-title-heading">'.encode($title).'</a>';

				if(in_array($eLesson['eBlockVideo']['variant'], [\block\BlockTypeLib::LEFT, \block\BlockTypeLib::RIGHT], TRUE)) {
					$h .= '<div class="mt-1">'.new \editor\EditorUi()->value($eLesson['eBlockVideo']['content']).'</div>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un bloc lu de la leçon (`BlockUi`, `$around`). Une liste d'étapes qui a une capture se lit dans son
	 * lecteur : les étapes à gauche, à droite la capture de l'étape choisie, que le script recopie
	 * (`LearningReader`). Comme dans la maquette des tutoriels, un clic sur la capture passe à l'étape
	 * suivante, et le bouton posé dans son coin bas droit l'agrandit (`EditorZoom`, zoom.js). Le
	 * bouton vit hors de la capture recopiée, un lien, où un bouton n'a pas sa place. La première liste
	 * qui se lit sans geste porte la cible de la carte vidéo, sur son lecteur ou, sans capture, sur une
	 * enveloppe. Les autres blocs passent tels quels.
	 */
	protected function getReader(Lesson $eLesson, \block\Block $eBlock, string $read): string {

		// La vidéo à venir prend en fond la première capture de la leçon, que seule la lecture connaît.
		if($eBlock['type'] === BlockTypeLib::VIDEO_SOON) {
			return new BlockTypeUi()->getVideoSoon($eBlock, $eLesson['eBlockCapture']);
		}

		$id = $eBlock->is($eLesson['eBlockStepsFirst']) ? ' id="learning-lesson-steps"' : '';

		if($eLesson['cBlockReader']->offsetExists($eBlock['id']) === FALSE) {
			return ($id === '') ? $read : '<div'.$id.'>'.$read.'</div>';
		}

		$h = '<div'.$id.' class="learning-reader" '.attr('onrender', 'LearningReader.start(this)').'>';
			$h .= '<div class="learning-reader-text util-procedure-text-titles">'.$read.'</div>';
			$h .= '<div class="learning-reader-view">';
				$h .= '<div class="learning-reader-capture">';
					$h .= '<button type="button" class="learning-reader-zoom">'.\Asset::icon('arrows-angle-expand').'</button>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nœud qui fait signaler la lecture de la leçon (`LearningReading`), posé seulement quand la
	 * page a tenu le journal (`ReadingLib::see()`). Il ne montre rien : les cadences viennent du Lib,
	 * pour que le serveur et le navigateur ne comptent pas deux délais différents, et le plafond d'une
	 * vidéo lancée (`videoLimit`, en secondes) de la page, qui le tire de la durée de la leçon.
	 */
	public function getReading(Lesson $eLesson): string {

		if($eLesson['reading'] === FALSE) {
			return '';
		}

		return '<div class="hide" data-lesson="'.$eLesson['id'].'" data-period="'.ReadingLib::PERIOD.'" data-idle="'.ReadingLib::IDLE.'" data-video-limit="'.$eLesson['videoLimit'].'" '.attr('onrender', 'LearningReading.start(this)').'></div>';

	}

	/**
	 * La suppression de la leçon, à côté du bouton qui enregistre son panneau, grisée quand quelque chose
	 * la retient (`acceptDelete()`). Sans droit d'écrire, le panneau ne s'ouvre pas.
	 */
	public function getDelete(Lesson $eLesson): string {

		if($eLesson->assertDelete()) {
			return '<a data-ajax="/learning/lesson:doDelete" post-id="'.$eLesson['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Supprimer cette leçon ?").'" data-waiter>'.s("Supprimer la leçon").'</a>';
		}

		if($this->getDeleteRefusal($eLesson) !== '') {
			return '<span class="btn btn-outline-primary disabled">'.s("Supprimer la leçon").'</span>';
		}

		return '';

	}

	/**
	 * Ce qui retient la suppression, dit sous les boutons du panneau, ou rien quand elle est ouverte.
	 */
	public function getDeleteRefusal(Lesson $eLesson): string {

		if($eLesson->assertDelete()) {
			return '';
		} else if($eLesson['holdsProgram']) {
			return s("C'est la dernière leçon d'une formation en ligne publiée. Dépubliez-la d'abord.");
		} else if($eLesson['holdsCompleted']) {
			return s("Un inscrit a suivi toute la formation. Dépubliez-la d'abord.");
		} else {
			return '';
		}

	}

	/**
	 * Les boutons du panneau de la leçon : enregistrer, supprimer, et sous eux ce qui retient la suppression.
	 */
	protected function getActions(string $submit, Lesson $eLesson): string {

		$refusal = $this->getDeleteRefusal($eLesson);

		$h = \main\DesignUi::getActionBar($submit, $this->getDelete($eLesson));

		if($refusal !== '') {
			$h .= '<div class="util-annotation text-end mt-1">'.$refusal.'</div>';
		}

		return $h;

	}

	/**
	 * Ouvert depuis « Avant de publier », la leçon ajoutée y ramène (`CourseUi::getOriginClose()`) au
	 * lieu d'ouvrir son écran.
	 */
	public function create(Lesson $eLesson, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/lesson:doCreate');

			$h .= $form->hidden('chapter', $eLesson['chapter']);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->group(
				s("Module"),
				'<b>'.encode($eLesson['chapter']['name']).'</b>'
			);

			// La durée se demande sous le titre sans s'exiger, même sous une formation publiée
			// (décision du 11/12) : les totaux ne comptent que les leçons qui en ont une.
			$h .= $form->dynamicGroups($eLesson, ['name*', 'minutes']);

			$h .= $form->group(
				content: $form->submit(s("Ajouter la leçon"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-lesson-create',
			title: s("Ajouter une leçon"),
			body: $h,
			close: CourseUi::getOriginClose($origin)
		);

	}

	/**
	 * La tête de l'éditeur, la même sous les deux gabarits : l'en-tête d'écran du socle, comme celle
	 * de la formation (`CourseUi::getEditionHead()`). Le retour ramène aux leçons de la formation, que
	 * la bande d'un groupe nomme au-dessus du titre. Ce qui situe la leçon est sous le titre pour
	 * l'équipe, dont la tête n'a pas de surtitre, et ouvre le contenu sous un groupe
	 * (`getEditionRecord()`).
	 */
	public function getEditionHead(Lesson $eLesson, \Collection $cChapter): string {

		return \main\DesignUi::getPageHeader(
			encode($eLesson['name']),
			context: $eLesson['course']->isTeam() ? '<span class="util-annotation">'.$this->getEditionSubTitle($eLesson, $cChapter).'</span>' : '',
			back: CourseUi::urlEdition($eLesson['course']).'?tab=lessons',
			settings: $this->getEditionActions($eLesson),
			backLabel: encode($eLesson['course']['name'])
		);

	}

	/**
	 * La roue ouvre le panneau de la leçon, pas un menu : elle n'a donc pas le chevron de la roue de
	 * la formation, dont elle garde le fond blanc.
	 */
	public function getEditionActions(Lesson $eLesson): string {
		return '<a href="/learning/lesson:updateSettings?id='.$eLesson['id'].'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';
	}

	/**
	 * La fiche qui ouvre l'éditeur d'une leçon sous un groupe : le module, le rang de la leçon, sa
	 * forme et sa durée, que l'équipe lit sous le titre (`getEditionSubTitle()`). Elle n'ouvre que
	 * le panneau du contenu (`getEditionTabs()`). Une leçon sans durée n'a pas de rang Durée, une leçon
	 * encore vide pas de rang Format.
	 */
	public function getEditionRecord(Lesson $eLesson, \Collection $cChapter): string {

		$eChapter = $cChapter[$eLesson['chapter']['id']];

		$items = \main\DesignUi::getRecordItem(s("Module"), s("{number}&nbsp;· {name}", ['number' => $eChapter['number'], 'name' => encode($eChapter['name'])]));
		$items .= \main\DesignUi::getRecordItem(s("Leçon"), $eLesson['number']);
		if($eLesson['format'] !== Lesson::EMPTY) {
			$items .= \main\DesignUi::getRecordItem(s("Format"), self::getFormat($eLesson['format']));
		}
		if($eLesson['minutes'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Durée"), CourseUi::getDuration($eLesson['minutes']));
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

	}

	/**
	 * La ligne de contexte de l'éditeur : le module et le rang de la leçon, sa forme, sa durée. Le
	 * titre est juste au-dessus et n'y est pas répété ; la formation non plus, le retour du titre y
	 * mène. Une leçon sans durée perd le dernier terme, et `array_filter()` retire son séparateur
	 * avec lui.
	 */
	protected function getEditionSubTitle(Lesson $eLesson, \Collection $cChapter): string {

		$eChapter = $cChapter[$eLesson['chapter']['id']];

		return implode('&nbsp;· ', array_filter([
			s("Module {number}&nbsp;· {name}", ['number' => $eChapter['number'], 'name' => encode($eChapter['name'])]),
			s("Leçon&nbsp;{value}", $eLesson['number']),
			self::getFormat($eLesson['format']),
			$eLesson['minutes'] === NULL ? NULL : CourseUi::getDuration($eLesson['minutes'])
		]));

	}

	/**
	 * L'écran d'une leçon, en onglets comme l'édition d'une formation (`CourseUi::getEdition()`) : ses
	 * blocs, édités sur leur rendu, avec le plan qui ne décrit qu'eux, puis ses fichiers et son quiz.
	 * La barre est commune aux trois, sous les onglets. Chaque bloc ouvert porte son propre formulaire :
	 * il n'y a pas de formulaire autour de la page, deux formulaires ne s'imbriquant pas.
	 *
	 * L'écran s'ouvre toujours sur le contenu, sauf quand un lien demande un autre onglet (`$tab`, le
	 * quiz depuis ce qui manque à une formation pour être publiée). La rangée ne porte donc pas d'`id` :
	 * c'est sous lui que `Lime.Tab` retient le dernier onglet ouvert d'une visite à l'autre.
	 *
	 * Le panneau de la roue ramène sur l'onglet d'où il est ouvert : son lien porte cet onglet
	 * (`origin`), que le formulaire reposte. Le délégué de navigation lit un lien en capture, avant
	 * tout `onclick` posé sur lui : l'origine s'y écrit donc quand l'onglet change, et non quand la
	 * roue est cliquée (`LearningLesson.updateOrigin()`), à la suite de `Lime.Tab.restore()` comme de
	 * `Lime.Tab.select()`.
	 *
	 * `$mode` ne concerne que le contenu, édité ou visualisé : les fichiers et le quiz sont les mêmes
	 * dans les deux modes.
	 */
	public function getEdition(Lesson $eLesson, string $tab = '', string $mode = self::MODE_EDITION): string {

		$edition = $this->getEditionTabs($eLesson, $tab, $mode);

		$h = '<div class="tabs tabs-h tabs-h-fold" '.attrs($edition['attributes']).'>';
			$h .= '<div class="tabs-item">'.$edition['items'].'</div>';
			$h .= $edition['panels'];
		$h .= '</div>';

		$h .= $this->getEditionBar($eLesson);

		return $h;

	}

	/**
	 * Les onglets de l'écran en trois morceaux, comme ceux de la formation (`CourseUi::getEditionTabs()`) :
	 * les attributs de leur `.tabs`, les onglets et les panneaux. Sous un groupe, les onglets sont dans
	 * la bande de l'écran et le gabarit pose le `.tabs` autour de la bande et du corps
	 * (`MastheadTemplate::$mainTabsAttributes`) ; `getEdition()` les assemble pour l'équipe.
	 * `$record`, la fiche de la leçon sous un groupe (`getEditionRecord()`), ouvre le seul panneau du
	 * contenu : sur Fichiers et Quiz, elle repousserait l'éditeur sans rien lui apprendre.
	 */
	public function getEditionTabs(Lesson $eLesson, string $tab = '', string $mode = self::MODE_EDITION, string $record = ''): array {

		$panels = [
			'content' => $record.$this->getEditionContent($eLesson, $mode),
			'attachments' => new AttachmentUi()->getEditor($eLesson),
			'quiz' => new QuestionUi()->getEditor($eLesson),
		];

		$default = 'content';

		$items = '';

		foreach(self::EDITION_TABS as $name) {
			$items .= $this->getEditionTabItem($eLesson, $name, $name === $default);
		}

		$h = '';

		foreach($panels as $name => $content) {
			$h .= '<div class="tab-panel'.($name === $default ? ' selected' : '').'" data-tab="'.$name.'">';
				$h .= $content;
			$h .= '</div>';
		}

		return [
			'attributes' => [
				'onrender' => 'Lime.Tab.restore(this, "'.$default.'", "'.$tab.'"); LearningLesson.updateOrigin()'
			],
			'items' => $items,
			'panels' => $h
		];

	}

	/**
	 * Le panneau du contenu : l'interrupteur entre l'édition et la visualisation, en tête et à droite,
	 * puis les blocs dans le mode demandé (retours du 01/10/2026). En édition, l'éditeur des
	 * blocs et son plan. En visualisation, les blocs tels que la page de lecture les rend
	 * (`getContent()`, sur `BlockLib::getReadable()`), sans plan, sans « + » et sans bloc vide.
	 */
	protected function getEditionContent(Lesson $eLesson, string $mode): string {

		$h = '<div class="text-end mb-1">';

			// Le sommaire est une option de la page : il se pose ici, une fois, et se retire comme un bloc. Le
			// bouton est rendu masqué quand le sommaire existe : son retrait le montre (`data-block-placed`).
			if($mode === self::MODE_EDITION) {

				$eLesson->expects(['hasSummary']);

				$h .= '<a data-ajax="/learning/lesson:doSummary" post-id="'.$eLesson['id'].'" data-block-placed="'.encode(BlockTypeLib::SUMMARY).'" class="btn btn-outline-primary'.($eLesson['hasSummary'] ? ' hide' : '').'">'.\Asset::icon('list-ol').' '.s("Ajouter un sommaire").'</a> ';

			}

			$h .= $this->getEditionMode($eLesson, $mode);

		$h .= '</div>';

		if($mode === self::MODE_PREVIEW) {

			$eLesson->expects(['cBlock']);

			$h .= $this->getContent($eLesson);

		} else {

			$eLesson->expects(['cBlock', 'blockChoices', 'cBlockNew', 'placeholders']);

			$h .= new \block\BlockUi()->getEditor($eLesson['cBlock'], $eLesson['blockChoices'], $eLesson['cBlockNew'], BlockOwnerLib::LESSON, $eLesson['id'], placeholders: $this->getPlaceholders($eLesson['placeholders']));

		}

		return $h;

	}

	/**
	 * Les entrées que l'éditeur des blocs propose à la frappe de `{{` (`BlockUi::getPlaceholders()`),
	 * nommées par le package qui déclare chaque balise (`getPlaceholderLabels`). Une entrée insère
	 * `before`, puis la forme neutre, ou le texte que l'auteur avait sélectionné, puis `after` : une
	 * balise sans forme neutre tient tout entière dans `before`.
	 */
	public function getPlaceholders(array $proposals): array {

		if($proposals === []) {
			return [];
		}

		$labels = array_merge(...self::notify('getPlaceholderLabels'));

		$placeholders = [];

		foreach($proposals as ['name' => $name, 'argument' => $argument]) {

			['label' => $label, 'icon' => $icon, 'neutral' => $neutral] = $labels[$name]($argument);

			$opening = '{{'.$name.(($argument === NULL) ? '' : ':'.$argument);

			$placeholders[] = ($neutral === NULL) ?
				['label' => $label, 'icon' => $icon, 'before' => $opening.'}}', 'neutral' => NULL, 'after' => ''] :
				['label' => $label, 'icon' => $icon, 'before' => $opening.'|', 'neutral' => $neutral, 'after' => '}}'];

		}

		return $placeholders;

	}

	/**
	 * L'interrupteur du contenu. C'est un lien vers le même écran dans l'autre mode : l'éditeur des
	 * blocs le retient le temps d'enregistrer le bloc ouvert (`block.js`), comme les issues de la barre.
	 */
	public function getEditionMode(Lesson $eLesson, string $mode): string {

		$modeTarget = match($mode) {
			self::MODE_EDITION => self::MODE_PREVIEW,
			self::MODE_PREVIEW => self::MODE_EDITION,
		};

		return \util\TextUi::switch(['href' => self::urlEditionMode($eLesson, $modeTarget)], on: $mode === self::MODE_EDITION, textOn: s("Édition"), textOff: s("Visualisation"));

	}

	/**
	 * Le nom d'un onglet, court pour tenir dans la rangée et dans son menu replié.
	 */
	public static function getEditionTabName(string $tab): string {

		return match($tab) {
			'content' => s("Contenu de la leçon"),
			'attachments' => s("Fichiers à télécharger"),
			'quiz' => s("Quiz de fin"),
		};

	}

	/**
	 * Le titre d'un panneau : le nom de son onglet, sauf pour les fichiers, dont le titre dit en plus
	 * à qui ils sont destinés (retour du 01/10/2026), ce que l'onglet n'a pas la place de dire.
	 */
	public static function getEditionPanelTitle(string $tab): string {

		return match($tab) {
			'attachments' => s("Fichiers à télécharger par les stagiaires"),
			'content', 'quiz' => self::getEditionTabName($tab),
		};

	}

	protected function getEditionTabItem(Lesson $eLesson, string $tab, bool $selected): string {

		return \main\DesignUi::getTabItem($tab, $this->getEditionTab($eLesson, $tab), $selected, id: 'learning-lesson-tab-'.$tab, onSelect: 'LearningLesson.updateOrigin()');

	}

	/**
	 * La tête d'un onglet : son nom, suivi du nombre de fichiers ou de questions dès qu'il y en a un.
	 * Un geste sur les fichiers ou le quiz la rend de nouveau (`view/attachment.v.php`,
	 * `view/question.v.php`), sans toucher à l'onglet qui la porte, dont seul le navigateur sait s'il
	 * est encore choisi quand la réponse arrive. Le repli de la rangée se refait ensuite
	 * (`LearningLesson.refreshTabs()`), pour que son menu reprenne le nombre à jour.
	 */
	public function getEditionTab(Lesson $eLesson, string $tab): string {

		$count = match($tab) {
			'content' => 0,
			'attachments' => $eLesson['cAttachment']->count(),
			'quiz' => $eLesson['cQuestion']->count(),
		};

		return self::getEditionTabName($tab).($count > 0 ? ' '.\main\DesignUi::getCounter($count) : '');

	}

	/**
	 * Les deux déplacements de l'écran : la leçon d'avant et celle d'après. Le retour à la formation est
	 * en tête, par le retour du titre (`getEditionHead()`).
	 * Ce sont des liens ordinaires : l'éditeur des blocs retient tout lien qui quitte l'écran le temps
	 * d'enregistrer le bloc ouvert (`block.js`), ceux-ci comme le menu du haut. Chacun passe par
	 * `lesson:leave`, qui cherche la voisine au moment du clic. Aux deux bouts du programme le bouton
	 * de déplacement est absent, jamais grisé : il n'y a rien à espérer d'un clic dessus. Une leçon
	 * seule dans sa formation n'a aucune voisine, donc pas de barre.
	 */
	public function getEditionBar(Lesson $eLesson): string {

		if(
			$eLesson['eLessonPrevious']->empty() and
			$eLesson['eLessonNext']->empty()
		) {
			return '';
		}

		$h = '<div class="learning-lesson-bar">';

			$h .= '<div class="learning-lesson-bar-move">';
				if($eLesson['eLessonPrevious']->notEmpty()) {
					$h .= '<a href="'.self::urlLeave($eLesson, 'previous').'" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Leçon précédente").'</a>';
				}
			$h .= '</div>';

			$h .= '<div class="learning-lesson-bar-move">';
				if($eLesson['eLessonNext']->notEmpty()) {
					$h .= '<a href="'.self::urlLeave($eLesson, 'next').'" class="btn btn-outline-primary">'.s("Leçon suivante").' '.\Asset::icon('chevron-right').'</a>';
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function updateSettings(Lesson $eLesson): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/lesson:doUpdateSettings');

			$h .= $form->hidden('id', $eLesson);
			$h .= $form->hidden('origin', GET('origin'));

			$properties = ['name*', 'objective', 'minutes', 'chapter*'];

			if($eLesson['course']->acceptTutorial()) {
				$properties[] = 'feature';
			}

			$h .= $form->dynamicGroups($eLesson, $properties);

			$h .= $form->group(content: $this->getActions($form->submit(s("Enregistrer")), $eLesson));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-lesson-settings',
			title: s("Modifier la leçon"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Lesson::model()->describer($property, [
			'name' => s("Titre"),
			'objective' => s("Objectif"),
			'minutes' => s("Durée estimée"),
			'format' => s("Forme"),
			'chapter' => s("Module"),
			'validation' => s("Validation"),
			'quizThreshold' => s("Seuil de réussite"),
			'feature' => s("Fonctionnalité"),
		]);

		switch($property) {

			case 'objective' :
				$d->placeholder = s("Ex. : savoir constituer son dossier de notification");
				break;

			case 'minutes' :
				$d->unit = s("min");
				break;

			case 'format' :
				$d->values = [
					Lesson::VIDEO => s("Vidéo"),
					Lesson::STEPS => s("Étapes"),
					Lesson::TEXT => s("Texte"),
					Lesson::EMPTY => s("Vide"),
				];
				break;

			case 'chapter' :
				$d->field = 'select';
				$d->values = function(Lesson $e) {

					$e->expects(['cChapter']);

					$values = [];

					foreach($e['cChapter'] as $eChapter) {
						$values[$eChapter['id']] = s("Module {number} · {name}", ['number' => $eChapter['number'], 'name' => $eChapter['name']]);
					}

					return $values;

				};
				$d->required = TRUE;
				break;

			// Les clés déclarées, posées par la route `lesson:updateSettings`.
			case 'feature' :
				$d->field = 'select';
				$d->values = function(Lesson $e) {

					$e->expects(['features']);

					$labels = \structure\FeatureUi::getLabels();

					$values = array_combine($e['features'], array_map(fn(string $feature): string => $labels[$feature], $e['features']));
					asort($values, SORT_STRING | SORT_FLAG_CASE);

					return $values;

				};
				$d->placeholder = s("Aucune");
				break;

			case 'quizThreshold' :
				$d->unit = s("%");
				break;

		}

		return $d;

	}

}
?>
