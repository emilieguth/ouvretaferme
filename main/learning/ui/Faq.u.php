<?php
namespace learning;

/**
 * La FAQ publiée d'une structure, sur deux pages : les questions d'utilisation de Ouvretaferme
 * (`/faq`, réseau des tutoriels) et les questions fréquentes d'un réseau (`/reseau/{fqn}/faq`).
 *
 * Les deux s'ouvrent sur leur bande d'accueil (`getHero()`, `getNetworkHero()`), puis la liste
 * des questions à côté d'un rail qui la filtre : par écran sur `/faq` (`getBody()`), par module
 * sur un réseau (`getNetworkBody()`), dont les questions se rangent par formation. Elles
 * partagent la question et sa réponse (`getItem()`), la feuille des pages publiques
 * (`template-presentation.css`) et `faq.js`.
 *
 * La recherche est l'omnibox du produit en mode local : `faq.js` y propose les questions déjà
 * dans la page, trouvées aussi par leur réponse courte, leurs symptômes et leurs mots-clés
 * (`terms`). Une question liée à un module mène à lui, et l'ancre `#module-{id}` venue du sommaire
 * des tutoriels pose ce module en jeton sur `/faq`, ou choisit son option du rail sur un réseau.
 */
class FaqUi {

	public function __construct() {
		\Asset::js('learning', 'faq.js');
	}

	public function getHero(int $faqs, int $screens): string {

		return \main\DesignUi::getPageHero(
			s("Que se passe-t-il à l'écran ?"),
			label: s("Ressources pédagogiques · Questions d'utilisation"),
			icon: 'question-circle',
			back: '',
			lead: s("Décrivez ce que vous voyez avec vos mots, sans chercher le nom de la fonction. Chaque réponse dit pourquoi, et comment faire autrement."),
			search: $this->getSearch($faqs),
			aside: ($faqs === 0) ? '' : $this->getFigures([
				[$faqs, p("question", "questions", $faqs)],
				[$screens, p("écran", "écrans", $screens)]
			])
		);

	}

	/**
	 * La bande d'un réseau se passe de surtitre : le bandeau au-dessus dit déjà « Formations ». Elle
	 * prend la teinte de la marque sous `util-brand-scope`, que pose `DatePublicUi::getPublic()`.
	 */
	public function getNetworkHero(int $faqs, string $back): string {

		return \main\DesignUi::getPageHero(
			s("Questions fréquentes"),
			icon: 'question-circle',
			back: $back,
			lead: s("Les réponses de l'équipe du réseau aux questions qui reviennent. Décrivez ce que vous voyez avec vos mots."),
			search: $this->getSearch($faqs),
			// Sous 768 px, le compte de la bande redit celui du rail et de la liste, qui le suivent de près.
			aside: ($faqs === 0) ? '' : $this->getFigures([
				[$faqs, p("question", "questions", $faqs)]
			], 'hide-sm-down')
		);

	}

	protected function getSearch(int $faqs): string {

		if($faqs === 0) {
			return '';
		}

		return \main\OmniboxUi::get(
			placeholder: s("Ce que vous voyez à l'écran..."),
			id: 'learning-faq-search',
			class: 'util-omnibox-hero mt-2',
			singleByGroup: TRUE
		);

	}

	protected function getFigures(array $figures, string $class = ''): string {

		$items = [];

		foreach($figures as [$value, $label]) {
			$items[] = \main\DesignUi::getFiguresLineItem((string)$value, $label);
		}

		return \main\DesignUi::getFiguresLine($items, $class, 'card');

	}

	/**
	 * Les questions de `/faq` à côté du rail des écrans, puis l'appel au Discord. Le rail filtre la
	 * liste sans la recharger (`faq.js`) : chaque option porte l'écran qu'elle garde, « Tous les
	 * écrans » aucun. Sous le jeton d'un module, « Tous » ne compte que les écrans du module.
	 */
	public function getBody(\Collection $ccFaq, int $faqs): string {

		if($faqs === 0) {
			return \main\DesignUi::getBand($this->getEmpty().$this->getAsk());
		}

		$options = \main\DesignUi::getFilterOption('<span data-faq-all>'.s("Tous les écrans").'</span>', ['data-label-all' => s("Tous les écrans"), 'data-label-chapter' => s("Tous les écrans du module")], TRUE, (string)$faqs);
		$items = '';

		foreach($ccFaq as $screen => $cFaq) {

			$label = encode(self::getScreenLabel($screen));

			$options .= $this->getOption('screen', $screen, $label, $cFaq->count());

			foreach($cFaq as $eFaq) {
				$items .= $this->getItem($eFaq, $screen, $label);
			}

		}

		return \main\DesignUi::getBand($this->getLayout('screen', s("Où cela se passe-t-il ?"), $options, $faqs, $items).$this->getAsk());

	}

	/**
	 * Les questions d'un réseau à côté du rail de ses modules, rangées par `FaqLib::groupByChapter()`,
	 * sans appel au Discord, qui est celui de Ouvretaferme. Le module qui chapeaute une question
	 * porte sa formation quand le réseau en lie plusieurs (`$withCourse`) : deux formations ont
	 * chacune leur « Module 1 ». L'option du rail garde le nom du module seul, sous l'intitulé de
	 * sa formation, et le rail perd alors son libellé : les intitulés disent déjà ce qu'il filtre.
	 */
	public function getNetworkBody(\Collection $cccFaq, int $faqs, bool $withCourse): string {

		if($faqs === 0) {
			return \main\DesignUi::getBand($this->getEmpty());
		}

		$options = \main\DesignUi::getFilterOption('<span data-faq-all>'.s("Tous les modules").'</span>', ['data-label-all' => s("Tous les modules")], TRUE, (string)$faqs);
		$items = '';

		foreach($cccFaq as $course => $ccFaq) {

			if($withCourse and $course !== '') {
				$options .= \main\DesignUi::getFilterNavTitle(encode($ccFaq->first()->first()['eChapterLinked']['course']['name']));
			}

			foreach($ccFaq as $chapter => $cFaq) {

				if($chapter === '') {
					$label = s("Questions générales");
					$kicker = $label;
				} else {
					$eChapter = $cFaq->first()['eChapterLinked'];
					$label = CourseUi::getChapterName($eChapter['course'], $eChapter);
					$kicker = $withCourse ? s("{course}&nbsp;· {chapter}", ['course' => encode($eChapter['course']['name']), 'chapter' => $label]) : $label;
				}

				$options .= $this->getOption('chapter', (string)$chapter, $label, $cFaq->count());

				foreach($cFaq as $eFaq) {
					$items .= $this->getItem($eFaq, $eFaq['screen'] ?? '', $kicker);
				}

			}

		}

		return \main\DesignUi::getBand($this->getLayout('chapter', $withCourse ? '' : s("Quel module ?"), $options, $faqs, $items));

	}

	/**
	 * Le rail filtre une seule dimension par page, que `faq.js` lit sur la racine (`data-filter`) :
	 * l'écran ou le module, porté par chaque option et chaque question.
	 */
	protected function getLayout(string $filter, string $title, string $options, int $faqs, string $items): string {

		// Le rail passe à la ligne sous 992 px : aucun module ne sort de l'écran.
		$side = \main\DesignUi::getFilter(($title !== '') ? $title : NULL, \main\DesignUi::getFilterNav($options, 'wrap'));

		$content = '<p class="util-annotation" data-faq-count>'.p("{value} question", "{value} questions", $faqs).'</p>';
		$content .= '<div class="util-stack util-stack-xs">';
			$content .= $items;
		$content .= '</div>';

		return \main\DesignUi::getLayoutAsideStart($side, $content, '17rem', 'nav', attributes: $this->getListAttributes($filter));

	}

	/**
	 * `$label` est déjà échappé : un nom de module vient de `CourseUi::getChapterName()`, qui
	 * l'échappe lui-même.
	 */
	protected function getOption(string $filter, string $value, string $label, int $faqs): string {
		return \main\DesignUi::getFilterOption('<span data-faq-label>'.$label.'</span>', ['data-'.$filter => $value], count: (string)$faqs);
	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Aucune question publiée pour le moment"),
			s("Les réponses paraîtront ici dès leur publication.")
		);

	}

	/**
	 * La racine de la liste porte ce que `faq.js` écrit dans l'omnibox, qui n'a pas de traduction :
	 * le nom des familles de suggestions et de celle du module venu par l'ancre, et le décompte au
	 * singulier et au pluriel.
	 */
	protected function getListAttributes(string $filter): array {

		return [
			'id' => 'learning-faq-list',
			'data-filter' => $filter,
			'data-group-questions' => s("Questions"),
			'data-group-chapters' => s("Modules"),
			'data-count-one' => s("{value} question", '{value}'),
			'data-count-many' => s("{value} questions", '{value}'),
		];

	}

	protected static function getScreenLabel(string $screen): string {
		return ($screen === '') ? s("Questions générales") : self::p('screen')->values[$screen];
	}

	/**
	 * Une question repliée sur sa réponse, son verdict et ce qui la range au-dessus, l'écran ou le
	 * module, déjà échappé par l'appelant. L'écran est la clé de sa collection sur `/faq`, la chaîne
	 * vide pour les questions générales, et le module la clé vide quand il n'y en a pas : le rail
	 * filtre sur l'un ou l'autre. La réponse est dans la page même fermée : la recherche la lit, et
	 * un moteur l'indexe.
	 */
	protected function getItem(Faq $eFaq, string $screen, string $kicker): string {

		$eChapter = $eFaq['eChapterLinked'];

		$h = '<div class="util-deck util-deck-round presentation-faq-item" id="faq-'.$eFaq['id'].'" data-screen="'.encode($screen).'" data-chapter="'.($eChapter->empty() ? '' : $eChapter['id']).'"';
		if($eFaq['keywords'] !== NULL) {
			$h .= ' data-keywords="'.encode($eFaq['keywords']).'"';
		}
		if($eChapter->notEmpty()) {
			$h .= ' data-chapter-name="'.encode($eChapter['name']).'"';
		}
		$h .= '>';

			$h .= \main\DesignUi::getDeckHeadVisual(
				'',
				encode($eFaq['question']),
				kicker: '<div class="util-deck-kicker">'.$this->getVerdict($eFaq).'<span>'.$kicker.'</span></div>',
				heading: TRUE,
				titleAttributes: ['class' => 'presentation-faq-question'],
				toggle: \main\DesignUi::getDeckToggle()
			);

			$h .= '<div class="util-deck-fold">';
				$h .= $this->getAnswer($eFaq);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La réponse en champs : la réponse courte, les symptômes, « Comment faire » et « À savoir » côte
	 * à côte, puis la page de la démo où corriger et le module où apprendre. Une réponse qui n'a ni
	 * l'un ni l'autre des deux derniers champs tient sur une colonne, sans titre vide.
	 */
	protected function getAnswer(Faq $eFaq): string {

		$eChapter = $eFaq['eChapterLinked'];

		$h = '<div class="util-deck-content util-stack">';

			$h .= '<div class="presentation-faq-lead">'.new \editor\EditorUi()->value($eFaq['answer']).'</div>';

			if($eFaq['symptoms'] !== NULL) {
				$h .= '<div class="util-block-inside presentation-faq-symptoms">';
					$h .= '<div class="util-label">'.self::p('symptoms')->label.'</div>';
					$h .= new \editor\EditorUi()->value($eFaq['symptoms']);
				$h .= '</div>';
			}

			$columns = '';

			foreach(['steps', 'notes'] as $property) {
				if($eFaq[$property] !== NULL) {
					$columns .= '<div>';
						$columns .= '<div class="util-label">'.self::p($property)->label.'</div>';
						$columns .= '<div class="presentation-faq-list-text">'.new \editor\EditorUi()->value($eFaq[$property]).'</div>';
					$columns .= '</div>';
				}
			}

			if($columns !== '') {
				$h .= '<div class="util-split">'.$columns.'</div>';
			}

			$links = '';

			// `demoPage` n'admet qu'un chemin qui commence par un seul `/` (`Faq::demoPage.relative`) :
			// collé derrière l'hôte de la démo, il ne peut pas mener ailleurs.
			if($eFaq['demoPage'] !== NULL) {
				$links .= '<a href="'.encode($eFaq->getDemoUrl()).'" target="_blank" rel="noopener" class="util-link-path">';
					$links .= \Asset::icon('box-arrow-up-right');
					$links .= '<span>'.s("Corriger dans la démo");
						if($eFaq['demoPath'] !== NULL) {
							$links .= '<small>'.encode($eFaq['demoPath']).'</small>';
						}
					$links .= '</span>';
				$links .= '</a>';
			}

			if($eChapter->notEmpty()) {
				$links .= '<a href="'.$this->urlChapter($eChapter).'" class="util-link-path">';
					$links .= \Asset::icon('play-btn');
					$links .= '<span>'.($eChapter['course']->acceptTutorial() ? s("Tutoriel") : s("Formation"));
						$links .= '<small>'.CourseUi::getChapterName($eChapter['course'], $eChapter).'</small>';
					$links .= '</span>';
				$links .= '</a>';
			}

			if($links !== '') {
				$h .= '<div class="presentation-faq-links">'.$links.'</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le module dans le programme public de sa formation : l'aide, la page de la formation de
	 * comptabilité, le sommaire des tutoriels, ou la fiche d'une formation de réseau, qui portent tous
	 * l'ancre du module (`CourseUi::getProgram()`). Un module de la formation des articles mène à son
	 * article entier.
	 */
	protected function urlChapter(Chapter $eChapter): string {

		$eCourse = $eChapter['course'];

		if($eCourse->isArticles()) {
			return HelpArticleUi::urlChapter($eChapter);
		}

		if($eCourse->isHelp()) {
			$url = '/aide';
		} else if($eCourse->isAccountingHelp()) {
			$url = HelpUi::URL_ACCOUNTING;
		} else if($eCourse->acceptTutorial()) {
			$url = '/tutoriels';
		} else {
			$url = CourseUi::url($eCourse);
		}

		return $url.'#module-'.$eChapter['id'];

	}

	/**
	 * Un verdict classe la question, il n'alerte pas : un état qu'on lit, en point, sans l'orange
	 * ni le rouge des alertes.
	 */
	protected function getVerdict(Faq $eFaq): string {

		$class = match($eFaq['verdict']) {
			Faq::POSSIBLE => 'badge-success',
			Faq::PARTIAL => 'badge-info',
			Faq::INTENDED => 'badge-neutral',
			Faq::IMPOSSIBLE => 'badge-off',
		};

		return '<span class="badge badge-dot '.$class.'">'.self::p('verdict')->values[$eFaq['verdict']].'</span>';

	}

	/**
	 * Une question qui manque se pose sur le Discord, par l'invitation : le salon lui-même ne
	 * s'ouvre qu'à ceux qui y sont déjà. Sur `/faq` seulement : le Discord est celui de
	 * Ouvretaferme, pas celui d'un réseau.
	 */
	protected function getAsk(): string {

		$text = '<div>';
			$text .= '<h2>'.s("Votre question n'y est pas ?").'</h2>';
			$text .= '<p>'.s("Posez-la sur le Discord de Ouvretaferme, où l'équipe et les utilisateurs répondent. Les questions qui reviennent rejoignent cette page.").'</p>';
		$text .= '</div>';

		$join = '<a href="'.\main\MainSetting::URL_DISCORD_INVITE.'" target="_blank" rel="noopener" class="btn btn-light">'.\Asset::icon('discord').' '.s("Rejoindre le Discord").'</a>';

		return \main\DesignUi::getActionBar($text, $join, 'util-block util-block-dark util-block-round bg-primary presentation-start mt-2');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Faq::model()->describer($property, [
			'question' => s("Question"),
			'answer' => s("Réponse"),
			'symptoms' => s("Vous constatez peut-être"),
			'steps' => s("Comment faire"),
			'notes' => s("À savoir"),
			'demoPage' => s("Page de la démo où corriger"),
			'demoPath' => s("Emplacement de cette page dans le menu"),
			'keywords' => s("Mots-clés de la recherche"),
			'screen' => s("Écran"),
			'verdict' => s("Ce que permet le logiciel"),
			'status' => s("Publication"),
			'chapter' => s("Module lié"),
			'discordUrl' => s("Discussion sur le Discord"),
		]);

		switch($property) {

			case 'screen' :
				$d->values = [
					Faq::SERIES => s("Plan de culture"),
					Faq::SOIL => s("Plan d'assolement"),
					Faq::SEQUENCE => s("Itinéraires techniques"),
					Faq::PLANNING => s("Planning"),
					Faq::EXPORT => s("Exports"),
					Faq::SEEDLING => s("Semences et plants"),
					Faq::FORECAST => s("Prévisionnel financier"),
				];
				break;

			case 'verdict' :
				$d->values = [
					Faq::POSSIBLE => s("Possible"),
					Faq::PARTIAL => s("Possible en partie ou contournement"),
					Faq::INTENDED => s("C'est voulu"),
					Faq::IMPOSSIBLE => s("Pas possible aujourd'hui"),
				];
				break;

			case 'status' :
				$d->values = [
					Faq::DRAFT => s("Brouillon"),
					Faq::PUBLISHED => s("Publiée"),
				];
				break;

		}

		return $d;

	}

}
?>
