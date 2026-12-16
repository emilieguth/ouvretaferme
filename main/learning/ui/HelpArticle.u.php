<?php
namespace learning;

/**
 * L'aide à la comptabilité agricole, une formation du réseau des tutoriels qui reprend les articles de
 * `/articles/` (`LearningSetting::$courseArticles`). Elle se lit à leurs adresses : le sommaire, phase
 * par phase, à `/articles/`, et chaque module en entier, ses leçons à la suite, à l'adresse de l'article
 * qu'il reprend (`LearningSetting::$articles`). Une leçon y porte l'ancre de l'ancienne section, pour
 * que les liens posés avant mènent au même endroit.
 */
class HelpArticleUi extends HelpUi {

	const URL_ARTICLES = LearningSetting::URL_ARTICLES;

	/**
	 * La page de l'article que reprend le module, ou, pour un module que la table ne nomme pas, sa
	 * place au sommaire, d'où ses leçons se lisent à leur page de formation.
	 */
	public static function urlChapter(Chapter $eChapter): string {

		$path = $eChapter->getArticlePath();

		return ($path === NULL) ? self::URL_ARTICLES.'#module-'.$eChapter['id'] : self::URL_ARTICLES.$path;

	}

	/**
	 * Un article par son ancienne adresse (`<category>/<fqn>`, une clé de `LearningSetting::$articles`),
	 * à l'ancre d'une de ses anciennes sections quand le lien vise une partie : la table mène l'une et
	 * l'autre à la leçon qui les reprend.
	 */
	public static function urlArticle(string $path, string $anchor = ''): string {

		return self::URL_ARTICLES.$path.($anchor === '' ? '' : '#'.$anchor);

	}

	/**
	 * La leçon dans la page de son article, à son ancre (`Lesson::getArticleAnchor()`), ou sa page de
	 * formation quand la table ne nomme pas son module, que rien ne renvoie alors vers les articles.
	 */
	public static function urlLesson(Lesson $eLesson): string {

		$eLesson->expects(['chapter']);

		$path = $eLesson['chapter']->getArticlePath();

		if($path === NULL) {
			return LessonUi::url($eLesson);
		}

		return self::URL_ARTICLES.$path.'#'.$eLesson->getArticleAnchor($path);

	}

	/**
	 * Le rappel des articles à relire (`LessonLib::getArticlesToReview()`), sur le Discord de l'équipe :
	 * chaque module avec son lien et les sources à rouvrir, numérotées.
	 */
	public function getReviewDiscord(\Collection $cChapter): array {

		$fields = [];

		foreach($cChapter as $eChapter) {

			$links = [];

			foreach($eChapter['sources'] as $index => $source) {
				if($source['url'] !== NULL) {
					$links[] = '['.($index + 1).']('.$source['url'].')';
				}
			}

			$fields[] = [
				'name' => $eChapter['name'],
				'value' => '['.s("Lire l'article").']('.\Lime::getUrl().self::urlChapter($eChapter).')'."\n"
					.($eChapter['sources'] === [] ? s("Aucune source dans le module, à relever pendant la relecture") : s("Sources à rouvrir : {links}", ['links' => implode(' · ', $links)])),
				'inline' => FALSE,
			];

		}

		$embed = [
			'title' => s("Ces articles citent des sources lues avant le 1er janvier"),
			'color' => 15844367,
			'description' => s("Un article cite des règles qui changent sans que le code change, et la loi de finances les change au 1er janvier. Un article revient ici quand une de ses sources a été lue avant le dernier 1er janvier, quand sa date de lecture est illisible, ou quand il n'a pas de sources. Pour chacun, rouvrir chaque source, corriger la leçon dans l'éditeur de la formation, puis redater la source (« lu le … »). Le skill `/article` porte la marche à suivre."),
			'fields' => $fields,
		];

		return ['📚 **'.s("Articles d'aide à relire").'**', [$embed]];

	}

	public function getHeroArticles(Course $eCourse): string {
		return $this->getHeroCourse($eCourse, s("Ressources pédagogiques · Articles"), 'newspaper', '/learning/help:articlesQuery');
	}

	/**
	 * Au sommaire, le nom du module mène à son article entier, quand la table le nomme.
	 */
	protected function getChapterHeading(Chapter $eChapter): string {

		if($eChapter->getArticlePath() === NULL) {
			return parent::getChapterHeading($eChapter);
		}

		return '<a href="'.self::urlChapter($eChapter).'">'.parent::getChapterHeading($eChapter).'</a>';

	}

	protected function urlSummaryLesson(Lesson $eLesson): string {
		return self::urlLesson($eLesson);
	}

	/**
	 * Le module en entier, sous le nom de sa phase quand il en a une : sa bande, la colonne de ses
	 * leçons, qui mène à chacune dans la page, puis ses leçons à la suite, chacune à son ancre (`anchor`,
	 * `LessonLib::fillArticle()`) et sous son nom, sauf un résumé que sa bande nomme déjà, et la paire
	 * qui mène aux articles voisins de la phase.
	 */
	public function getArticle(Phase $ePhase, Chapter $eChapter, Chapter $eChapterPrevious, Chapter $eChapterNext): string {

		\Asset::js('learning', 'learning.js');
		\Asset::js('main', 'summary.js');

		$h = \main\DesignUi::getPageHero(
			encode($eChapter['name']),
			label: $ePhase->empty() ? '' : encode($ePhase['name']),
			back: self::URL_ARTICLES.($ePhase->empty() ? '' : '#phase-'.$ePhase['id']),
			lead: ($eChapter['summary'] === NULL) ? '' : encode($eChapter['summary'])
		);

		$url = self::urlChapter($eChapter);

		$side = '';

		foreach($eChapter['cLesson'] as $eLesson) {
			$side .= \main\DesignUi::getFilterOption(encode($eLesson['name']), ['href' => $url.'#'.$eLesson['anchor'], 'data-target' => $eLesson['anchor'], 'data-ajax-navigation' => 'never', 'onclick' => 'MainSummary.go(event, this)']);
		}

		$content = \main\DesignUi::getLayoutAsideSide(\main\DesignUi::getFilterNav($side, 'veil'), 'nav', ['id' => 'learning-lesson-side', 'onrender' => 'MainSummary.start(this)']);

		$content .= '<div>';

			foreach($eChapter['cLesson'] as $eLesson) {
				$content .= '<section id="'.encode($eLesson['anchor']).'" class="learning-article-lesson">';
					if(self::opensWithRecap($eLesson) === FALSE) {
						$content .= '<h2>'.encode($eLesson['name']).'</h2>';
					}
					$content .= new LessonUi()->getContent($eLesson);
				$content .= '</section>';
			}

			$content .= $this->getPager($eChapterPrevious, $eChapterNext);

		$content .= '</div>';

		$h .= \main\DesignUi::getBand($content, 'learning-lesson learning-article', container: \main\DesignUi::getLayoutAsideContainer('17rem'));

		return $h;

	}

	/**
	 * Une leçon qui s'ouvre sur la bande d'un résumé, comme « En résumé » en fin de module : son
	 * surtitre la nomme déjà, et le nom de la leçon au-dessus le redirait.
	 */
	protected static function opensWithRecap(Lesson $eLesson): bool {

		$eBlock = $eLesson['cBlock']->first();

		return (
			$eBlock !== NULL and
			$eBlock['type'] === \block\BlockTypeLib::SECTION and
			$eBlock['variant'] === \block\BlockTypeLib::RECAP
		);

	}

	/**
	 * Les articles voisins dans la phase, comme le pied des anciens articles : le précédent à gauche, le
	 * suivant à droite, la phase se lisant en boucle. Rien quand le module est seul dans sa phase.
	 */
	protected function getPager(Chapter $eChapterPrevious, Chapter $eChapterNext): string {

		if(
			$eChapterPrevious->empty() and
			$eChapterNext->empty()
		) {
			return '';
		}

		$lessonUi = new LessonUi();

		$h = '<nav class="util-cards util-cards-2 mt-3">';
			$h .= $eChapterPrevious->empty()
				? '<div></div>'
				: $lessonUi->getPagerCard(self::urlChapter($eChapterPrevious), s("Article précédent"), encode($eChapterPrevious['name']));
			$h .= $eChapterNext->empty()
				? ''
				: $lessonUi->getPagerCard(self::urlChapter($eChapterNext), s("Article suivant"), encode($eChapterNext['name']), TRUE);
		$h .= '</nav>';

		return $h;

	}

}
?>
