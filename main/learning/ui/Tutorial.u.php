<?php
namespace learning;

/**
 * Le sommaire des tutoriels (`/tutoriels`), page publique sous le gabarit `presentation` : la bande
 * d'en-tête avec sa recherche et ses chiffres, puis une bande par phase, à la teinte de son rang
 * (`PhaseLib::fillChapters()`), et l'appel à commencer par le premier module. Les leçons se
 * numérotent et disent leur état comme sur la fiche d'une formation (`CourseUi::getLessonNumber()`,
 * `getLessonState()`).
 *
 * La recherche est l'omnibox du produit en mode navigation : ses suggestions sont les modules et les
 * leçons du sommaire, par leur nom ou par leur texte, que le serveur cherche, et en choisir une ouvre
 * la leçon.
 */
class TutorialUi {

	public function getHero(\Collection $cCourse, int $chapters, int $lessons, ?int $minutes): string {

		$search = '';
		$aside = '';

		if($lessons > 0) {

			$search = $this->getSearch();

			$items = [
				\main\DesignUi::getFiguresLineItem((string)$chapters, p("module", "modules", $chapters)),
				\main\DesignUi::getFiguresLineItem((string)$lessons, p("leçon", "leçons", $lessons))
			];

			if($minutes !== NULL) {
				$items[] = \main\DesignUi::getFiguresLineItem(CourseUi::getDuration($minutes), s("au total"));
			}

			$aside = \main\DesignUi::getFiguresLine($items, layout: 'card');

		}

		return \main\DesignUi::getPageHero(
			s("Prendre en main Ouvretaferme, pas&nbsp;à&nbsp;pas"),
			label: s("Ressources pédagogiques · Tutoriels"),
			icon: 'play-btn',
			back: '',
			lead: s("Du compte à l'analyse des résultats, en leçons de quelques minutes. Suivez les modules dans l'ordre, à votre rythme."),
			search: $search,
			aside: $aside
		);

	}

	/**
	 * La recherche lit le serveur à chaque frappe (`learning/tutorial:query`), qui cherche aussi dans
	 * le texte des leçons, que la page ne porte pas.
	 */
	protected function getSearch(): string {

		return \main\OmniboxUi::get(
			suggestionsUrl: '/learning/tutorial:query',
			placeholder: s("Un module, une leçon, un mot..."),
			class: 'util-omnibox-hero mt-2'
		);

	}

	/**
	 * Les suggestions de la recherche, posées par `LessonLib::fillTutorialSearch()`. Un module mène à
	 * sa première leçon écrite (`eLessonFirst`) : il n'a pas d'adresse à lui hors de la fiche, et
	 * c'est là qu'on commence à le suivre. Une leçon trouvée par son texte montre sous son nom le
	 * passage qui le porte. Une leçon porte au bout de son nom le cachet de sa fonctionnalité, un
	 * module jamais.
	 */
	public function getQuery(\Collection $cCourse, bool $partial): array {

		$suggestions = [];

		foreach($cCourse as $eCourse) {

			foreach($eCourse['cChapter'] as $eChapter) {

				if($eChapter['found']) {

					$suggestions[] = [
						'group' => s("Modules"),
						'label' => $eChapter['name'],
						'detail' => s("Module {value}", $eChapter['number']),
						'url' => LessonUi::url($eChapter['eLessonFirst'])
					];

				}

			}

		}

		foreach($cCourse as $eCourse) {

			foreach($eCourse['cChapter'] as $eChapter) {

				foreach($eChapter['cLesson'] as $eLesson) {

					if($eLesson['found']) {

						$suggestions[] = [
							'group' => s("Leçons"),
							'label' => $eLesson['name'],
							'stamp' => \structure\FeatureUi::getStatusWord($eLesson['featureStatus']),
							'detail' => $eChapter['name'],
							'url' => LessonUi::url($eLesson)
						];

					}

				}

			}

		}

		foreach($cCourse as $eCourse) {

			foreach($eCourse['cChapter'] as $eChapter) {

				foreach($eChapter['cLesson'] as $eLesson) {

					if($eLesson['excerpt'] !== NULL) {

						$suggestions[] = [
							'group' => s("Dans le texte"),
							'label' => $eLesson['name'],
							'stamp' => \structure\FeatureUi::getStatusWord($eLesson['featureStatus']),
							'detail' => $eChapter['name'],
							'sub' => encode($eLesson['excerpt']),
							'url' => LessonUi::url($eLesson),
							'partial' => $partial
						];

					}

				}

			}

		}

		return $suggestions;

	}

	public function getEmpty(): string {

		return \main\DesignUi::getBand(
			\main\DesignUi::getBlockEmpty(
				s("Aucun tutoriel publié pour le moment"),
				s("Les tutoriels de Ouvretaferme paraîtront ici dès leur publication.")
			)
		);

	}

	/**
	 * Les formations du réseau, phase par phase. Une seule paraît d'habitude, et elle n'a pas de titre
	 * à elle : la bande d'en-tête la nomme. Plusieurs formations s'annoncent chacune par son nom.
	 */
	public function getSummary(\Collection $cCourse, array $faqsByChapter): string {

		$h = '';

		foreach($cCourse as $eCourse) {

			if($cCourse->count() > 1) {
				$heading = '<h2>'.encode($eCourse['name']).'</h2>';
				if($eCourse['summary'] !== NULL) {
					$heading .= '<p>'.encode($eCourse['summary']).'</p>';
				}
				$h .= \main\DesignUi::getBand($heading);
			}

			$h .= $this->getCourse($eCourse, $faqsByChapter);

		}

		return $h;

	}

	/**
	 * Une formation et son programme. Les phases sans module ne se montrent pas : leurs modules
	 * restent à écrire. Les modules sans phase viennent à la suite, sous « Autres modules » quand la
	 * formation a des phases, et seuls sinon.
	 */
	protected function getCourse(Course $eCourse, array $faqsByChapter): string {

		$eCourse->expects(['lessons', 'cPhase', 'cChapterWithoutPhase']);

		if($eCourse['lessons'] === 0) {

			return \main\DesignUi::getBand(new CourseUi()->getProgram($eCourse, new \Collection(), new \Collection()));

		}

		$h = '';

		// Une bande sur deux est grisée, dans l'ordre où elles se suivent, « Autres modules » compris.
		$alternate = FALSE;

		foreach($eCourse['cPhase'] as $ePhase) {

			if($ePhase['cChapter']->notEmpty()) {
				$h .= $this->getPhase($eCourse, $ePhase, $faqsByChapter, $alternate);
				$alternate = !$alternate;
			}

		}

		if($eCourse['cChapterWithoutPhase']->notEmpty()) {

			$content = \main\DesignUi::getLayoutAsideSide($eCourse['cPhase']->notEmpty() ? '<h2>'.s("Autres modules").'</h2>' : '');
			$content .= $this->getChapters($eCourse, $eCourse['cChapterWithoutPhase'], $faqsByChapter);

			$h .= \main\DesignUi::getBand($content, $alternate ? 'util-band-alt' : '', container: \main\DesignUi::getLayoutAsideContainer('19rem'));

		}

		return $h;

	}

	/**
	 * Une phase en bande, à sa teinte : à gauche sa pastille, son nom, son résumé et ce
	 * qu'elle contient, à droite ses modules. L'ancre de la phase est celle où mènent les anciennes
	 * rubriques des articles (`/articles/index?category=…`).
	 */
	protected function getPhase(Course $eCourse, Phase $ePhase, array $faqsByChapter, bool $alternate): string {

		$ePhase->expects(['cChapter']);

		$side = $this->getPhaseBadge($ePhase);
		$side .= '<h2>'.encode($ePhase['name']).'</h2>';
		if($ePhase['summary'] !== NULL) {
			$side .= '<p>'.encode($ePhase['summary']).'</p>';
		}
		$side .= '<span class="util-rule"></span>';
		// Un nombre ne se sépare pas de son mot en fin de ligne.
		$side .= '<p class="util-rule-caption">'.implode(' · ', array_map(\util\TextUi::nonBreaking(...), $this->getPhaseCaption($ePhase))).'</p>';

		$h = \main\DesignUi::getLayoutAsideSide($side);

		$h .= $this->getChapters($eCourse, $ePhase['cChapter'], $faqsByChapter);

		return \main\DesignUi::getBand($h, ($alternate ? 'util-band-alt ' : '').$this->getPhaseTint($ePhase), container: \main\DesignUi::getLayoutAsideContainer('19rem'), attributes: ['id' => 'phase-'.$ePhase['id']]);

	}

	/**
	 * La teinte de la phase, celle de son rang.
	 */
	protected function getPhaseTint(Phase $ePhase): string {

		$ePhase->expects(['tint']);

		return 'util-tint-phase-'.$ePhase['tint'];

	}

	/**
	 * Le rang de la phase, que les modules suivent dans l'ordre.
	 */
	protected function getPhaseBadge(Phase $ePhase): string {

		$ePhase->expects(['number']);

		return '<span class="badge badge-tint">'.s("Phase {value}", $ePhase['number']).'</span>';

	}

	/**
	 * Ce que la phase contient, sous son filet : ses modules et ses leçons, puis sa durée.
	 */
	protected function getPhaseCaption(Phase $ePhase): array {

		$ePhase->expects(['minutes']);

		$caption = $this->getPhaseContent($ePhase);

		if($ePhase['minutes'] !== NULL) {
			$caption[] = CourseUi::getDuration($ePhase['minutes']);
		}

		return $caption;

	}

	/**
	 * Ce que la phase contient : le numéro de ses modules et le nombre de ses leçons.
	 */
	protected function getPhaseContent(Phase $ePhase): array {

		$ePhase->expects(['chapterFrom', 'chapterTo', 'lessons']);

		return [
			($ePhase['chapterFrom'] === $ePhase['chapterTo'])
				? s("Module {value}", $ePhase['chapterFrom'])
				: s("Modules {from} à {to}", ['from' => $ePhase['chapterFrom'], 'to' => $ePhase['chapterTo']]),
			p("{value} leçon", "{value} leçons", $ePhase['lessons'])
		];

	}

	/**
	 * Les modules en étapes numérotées « 01 », « 02 »… La numérotation reprend celle du programme
	 * d'une phase à l'autre, d'où le premier numéro posé sur la liste.
	 */
	protected function getChapters(Course $eCourse, \Collection $cChapter, array $faqsByChapter): string {

		$stepItems = '';

		foreach($cChapter as $eChapter) {
			$stepItems .= \main\DesignUi::getProcedureStep($this->getChapter($eCourse, $eChapter, $faqsByChapter));
		}

		$h = \main\DesignUi::getProcedure($stepItems, 'tint', start: $cChapter->first()['number']);

		return $h;

	}

	/**
	 * Un module : son nom et sa question, ce qu'il contient à droite, puis ses leçons. Il porte
	 * l'ancre `#module-{id}` des liens de la FAQ.
	 */
	protected function getChapter(Course $eCourse, Chapter $eChapter, array $faqsByChapter): string {

		$h = '<div class="util-deck util-deck-round util-deck-top util-deck-open presentation-tutorial-module" id="module-'.$eChapter['id'].'">';

			$list = '<ul class="util-deck-aside-list">';
				if($eChapter['minutes'] !== NULL) {
					$list .= '<li class="util-deck-aside-total">'.\Asset::icon('clock').' '.CourseUi::getDuration($eChapter['minutes']).'</li>';
				}
				if($eChapter['cLesson']->notEmpty()) {
					$list .= '<li>'.\Asset::icon('play-btn').' '.p("{value} leçon", "{value} leçons", $eChapter['cLesson']->count()).'</li>';
				}
				if(array_key_exists($eChapter['id'], $faqsByChapter)) {
					$list .= '<li><a href="/faq#module-'.$eChapter['id'].'">'.\Asset::icon('chat-square-text').' '.p("{value} question de la FAQ", "{value} questions de la FAQ", $faqsByChapter[$eChapter['id']]).'</a></li>';
				}
			$list .= '</ul>';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'',
				$this->getChapterHeading($eChapter),
				more: ($eChapter['summary'] === NULL) ? '' : '<p class="presentation-tutorial-question">'.encode($eChapter['summary']).'</p>',
				after: $list,
				heading: 'h3'
			);

			if($eChapter['cLesson']->notEmpty()) {

				$h .= '<div class="util-deck-fold">';

					foreach($eChapter['cLesson'] as $eLesson) {

						$linked = $eLesson->isLinked($eCourse);

						$h .= $linked
							? '<a href="'.$this->urlSummaryLesson($eLesson).'" class="util-deck-row util-deck-row-numbered">'
							: '<div class="util-deck-row util-deck-row-numbered">';
							$h .= '<span class="util-deck-row-index">'.CourseUi::getLessonNumber($eCourse, $eLesson).'</span>';
							$h .= '<span class="util-deck-row-name">'.encode($eLesson['name']).\structure\FeatureUi::getStatusStamp($eLesson['featureStatus']).'</span>';
							$h .= CourseUi::getLessonState($eCourse, $eLesson, new \Collection());
						$h .= $linked ? '</a>' : '</div>';

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom du module en tête de sa carte.
	 */
	protected function getChapterHeading(Chapter $eChapter): string {
		return encode($eChapter['name']);
	}

	/**
	 * Où mène une leçon du sommaire : sa lecture.
	 */
	protected function urlSummaryLesson(Lesson $eLesson): string {
		return LessonUi::url($eLesson);
	}

	/**
	 * La carte qui mène à l'aide (`/aide`), sous les phases, pour qui arrive avec une question précise
	 * plutôt qu'un parcours à suivre. Rien quand aucune formation publiée ne tient l'aide.
	 */
	public function getHelpCard(bool $hasHelp): string {

		if($hasHelp === FALSE) {
			return '';
		}

		$h = '<nav class="util-cards util-cards-2">';
			$h .= '<a href="/aide" class="util-deck util-deck-round">';
				$h .= \main\DesignUi::getDeckHeadVisual('', s("Chercher dans l'aide"), arrow: 'chevron-right', kicker: '<div class="util-deck-kicker">'.s("Une question précise").'</div>');
			$h .= '</a>';
		$h .= '</nav>';

		return \main\DesignUi::getBand($h, 'util-band-alt');

	}

	/**
	 * L'appel en fin de page : le premier module qui a une leçon écrite, et le geste qui ouvre cette
	 * leçon. Le module y compte toutes ses leçons, comme sa carte.
	 */
	public function getStart(Chapter $eChapter): string {

		if($eChapter->empty()) {
			return '';
		}

		$text = '<div>';
			$text .= '<div class="util-label">'.s("Votre point de départ").'</div>';
			$text .= '<h2>'.CourseUi::getChapterName($eChapter['course'], $eChapter).'</h2>';
			$text .= '<p>'.implode(', ', array_filter([
				p("{value} leçon", "{value} leçons", $eChapter['cLesson']->count()),
				$eChapter['minutes'] === NULL ? NULL : CourseUi::getDuration($eChapter['minutes'])
			])).'.</p>';
		$text .= '</div>';

		$begin = '<a href="'.LessonUi::url($eChapter['eLessonFirst']).'" class="btn btn-light">'.s("Commencer le module {value}", $eChapter['number']).'</a>';

		return \main\DesignUi::getBand(\main\DesignUi::getActionBar($text, $begin, 'util-block util-block-dark util-block-round bg-primary presentation-start'));

	}

}
?>
