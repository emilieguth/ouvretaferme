<?php
namespace learning;

/**
 * L'aide de Ouvretaferme (`/aide`), sœur du sommaire des tutoriels (`TutorialUi`) dont elle reprend
 * les bandes de phase, les modules et la recherche. Une aide se consulte par la question qu'on se
 * pose, elle ne se suit pas : la bande d'accueil n'a ni chiffres ni appel à commencer, une phase ne
 * dit ni son rang ni sa durée, et ses modules se suivent en cartes plutôt qu'en étapes numérotées.
 * Les leçons gardent leur numéro, celui de leur lecture et de la recherche.
 */
class HelpUi extends TutorialUi {

	/**
	 * La page de la formation pour tenir sa comptabilité dans Ouvretaferme, sous la mise en page de
	 * l'aide (`LearningSetting::$courseAccounting`).
	 */
	const URL_ACCOUNTING = '/aide/formations-comptabilite';

	/**
	 * Les leçons de l'aide que le produit et les anciennes adresses de la documentation visent, par une
	 * clé qui ne change pas quand la leçon est renommée. Les identifiants sont ceux de la formation
	 * d'aide de Ouvretaferme, les mêmes en dev et en production, et des leçons publiques : une
	 * installation sans aide les lit sur la production (`getOrigin()`), donc la copie publique les garde
	 * (décidé le 2026-12-09).
	 */
	const LESSONS = [
		'amap-adherent' => 426,
		'amap-adherents' => 123,
		'amap-adhesions' => 129,
		'amap-contrats' => 126,
		'amap-demarrer' => 121,
		'amap-distributions' => 425,
		'amap-formulaire' => 130,
		'amap-permanences' => 122,
		'amap-producteur' => 125,
		'amap-producteurs' => 124,
		'amap-reglements' => 128,
		'amap-souscriptions' => 127,
		'annexe-declarer' => 184,
		'autoconsommation' => 183,
		'banque-ecritures' => 146,
		'banque-importer' => 144,
		'banque-rapprocher' => 145,
		'banque-rattacher' => 147,
		'boutique-parametrer' => 118,
		'boutiques-collectives' => 119,
		'cagnottes-utiliser' => 112,
		'caisse-a-quoi' => 104,
		'caisse-tenir' => 149,
		'caisse-tpe-sumup' => 106,
		'compta-introduction' => 138,
		'compta-istea' => 143,
		'compta-premier-exercice' => 141,
		'engagement' => 181,
		'facturation-creer' => 102,
		'fe-faq-quotidien' => 132,
		'fe-faq-reforme' => 131,
		'fe-plateforme' => 133,
		'fe-refus' => 137,
		'gestion-prix' => 101,
		'ie-adherents-exporter' => 193,
		'ie-adherents-importer' => 192,
		'ie-clients' => 189,
		'ie-prix' => 190,
		'ie-produits' => 188,
		'ie-series' => 187,
		'ie-tiers' => 191,
		'immo-definition' => 165,
		'immo-importer' => 167,
		'import-ticket-balance' => 111,
		'import-vente-a-quoi' => 108,
		'import-ventes' => 155,
		'justificatif-deposer' => 159,
		'livre-recettes' => 182,
		'obtenir-aide' => 96,
		'paiement-cagnotte' => 116,
		'paiement-connecter' => 114,
		'photos-libres' => 99,
		'principes-ergonomiques' => 97,
		'relie-automatique' => 152,
		'relie-connecter' => 151,
		'site-creer' => 120,
		'suivi-rh' => 100,
		'trame-appliquer' => 169,
		'trame-definition' => 168,
		'tva-declarer' => 180,
		'tva-ecritures' => 179,
		'utiliser-editeur' => 98,
	];

	/**
	 * Les adresses de l'ancienne documentation (`/doc/…`), chacune vers la clé de la leçon qui en a
	 * repris le contenu, ou NULL quand aucune ne l'a repris : elle mène à l'accueil de l'aide. Elles
	 * restent servies pour les liens posés hors du produit, favoris, e-mails et pages d'autres sites.
	 */
	const ADDRESSES = [
		'/doc/' => NULL,
		'/doc/accounting' => 'compta-introduction',
		'/doc/accounting:accrual' => 'engagement',
		'/doc/accounting:ancillary' => 'annexe-declarer',
		'/doc/accounting:asset' => 'immo-definition',
		'/doc/accounting:bank' => 'banque-importer',
		'/doc/accounting:cash' => 'caisse-tenir',
		'/doc/accounting:import' => 'import-ventes',
		'/doc/accounting:linked' => 'relie-connecter',
		'/doc/accounting:patterns' => 'trame-definition',
		'/doc/accounting:projection' => NULL,
		'/doc/accounting:proof' => 'justificatif-deposer',
		'/doc/accounting:receipts' => 'livre-recettes',
		'/doc/accounting:reconciliate' => 'banque-rapprocher',
		'/doc/accounting:selfConsumption' => 'autoconsommation',
		'/doc/accounting:start' => 'compta-premier-exercice',
		'/doc/accounting:stripe' => 'relie-connecter',
		'/doc/accounting:taxReturn' => NULL,
		'/doc/accounting:vat' => 'tva-ecritures',
		'/doc/admin/' => NULL,
		'/doc/amap/adherents' => 'amap-adherents',
		'/doc/amap/adhesions' => 'amap-adhesions',
		'/doc/amap/contrats' => 'amap-contrats',
		'/doc/amap/demarrer' => 'amap-demarrer',
		'/doc/amap/formulaire' => 'amap-formulaire',
		'/doc/amap/permanences' => 'amap-permanences',
		'/doc/amap/producteur' => 'amap-producteur',
		'/doc/amap/producteurs' => 'amap-producteurs',
		'/doc/amap/reglements' => 'amap-reglements',
		'/doc/amap/souscriptions' => 'amap-souscriptions',
		'/doc/communication:website' => 'site-creer',
		'/doc/editor' => 'utiliser-editeur',
		'/doc/hr' => 'suivi-rh',
		'/doc/import' => NULL,
		'/doc/import:amapCustomers' => 'ie-adherents-importer',
		'/doc/import:amapCustomersExport' => 'ie-adherents-exporter',
		'/doc/import:customers' => 'ie-clients',
		'/doc/import:prices' => 'ie-prix',
		'/doc/import:products' => 'ie-produits',
		'/doc/import:series' => 'ie-series',
		'/doc/import:thirdParties' => 'ie-tiers',
		'/doc/invoicing' => NULL,
		'/doc/invoicing:configuration' => NULL,
		'/doc/invoicing:faq' => 'fe-faq-reforme',
		'/doc/invoicing:faqUsage' => 'fe-faq-quotidien',
		'/doc/invoicing:features' => NULL,
		'/doc/invoicing:start' => 'fe-plateforme',
		'/doc/invoicing:status' => NULL,
		'/doc/invoicing:usage' => NULL,
		'/doc/main:design' => 'principes-ergonomiques',
		'/doc/main:help' => 'obtenir-aide',
		'/doc/selling:external' => 'import-vente-a-quoi',
		'/doc/selling:externalBalance' => 'import-ticket-balance',
		'/doc/selling:invoicing' => 'facturation-creer',
		'/doc/selling:market' => 'caisse-a-quoi',
		'/doc/selling:partner' => 'paiement-connecter',
		'/doc/selling:pricing' => 'gestion-prix',
		'/doc/selling:product' => 'photos-libres',
		'/doc/selling:stripe' => 'paiement-connecter',
		'/doc/selling:sumup' => 'paiement-connecter',
		'/doc/selling:wallet' => 'cagnottes-utiliser',
		'/doc/shop:settings' => 'boutique-parametrer',
		'/doc/shop:shared' => 'boutiques-collectives',
	];

	/**
	 * Les ancres d'une ancienne page qui menaient à une partie devenue une autre leçon. Le serveur ne
	 * reçoit jamais ce qui suit le `#`, c'est donc la page de passage (`main/main/view/doc.v.php`) qui
	 * la lit dans le navigateur.
	 */
	const ANCHORS = [
		'/doc/accounting:asset' => [
			'import' => 'immo-importer',
		],
		'/doc/accounting:bank' => [
			'cashflow-attach' => 'banque-rattacher',
			'cashflow-manage' => 'banque-ecritures',
			'reconciliate-market' => 'banque-rapprocher',
		],
		'/doc/accounting:linked' => [
			'linked-business' => 'relie-connecter',
			'linked-market' => 'relie-automatique',
		],
		'/doc/accounting:patterns' => [
			'apply' => 'trame-appliquer',
		],
		'/doc/accounting:start' => [
			'istea' => 'compta-istea',
		],
		'/doc/accounting:vat' => [
			'accrual' => 'tva-declarer',
			'accrual-purchase' => 'tva-declarer',
		],
		'/doc/invoicing:start' => [
			'refused' => 'fe-refus',
		],
		'/doc/selling:market' => [
			'market-reader' => 'caisse-tpe-sumup',
		],
		'/doc/selling:partner' => [
			'partner-wallet' => 'paiement-cagnotte',
			'sumup-connect' => 'paiement-connecter',
		],
	];

	/**
	 * Le lien vers une leçon de l'aide, par sa clé dans `LESSONS`, ou vers l'accueil de l'aide quand la
	 * clé n'y est pas.
	 */
	public static function url(string $lesson): string {

		if(array_key_exists($lesson, self::LESSONS) === FALSE) {
			return self::urlHome();
		}

		return self::getOrigin().LessonUi::url(new Lesson(['id' => self::LESSONS[$lesson]]));

	}

	/**
	 * Le lien vers l'aide hors d'une phrase, en pastille seule : tête de page, rangée de boutons, encart.
	 * La pastille prend la hauteur de ses voisins par `btn`, et le carré d'une icône seule par la règle
	 * de `btn-only-icon` (component.css), sans la classe : son nom, que l'œil lit dans le dessin, reste
	 * écrit pour un lecteur d'écran, ce qui en fait un bouton à libellé.
	 */
	public static function getButton(string $url, bool $blank = FALSE, string $name = '', string $size = ''): string {

		$h = '<a href="'.$url.'"'.self::getTarget($url, $blank).' class="btn util-help'.($size === '' ? '' : ' '.$size).'">';
			$h .= \Asset::icon('question-lg');
			$h .= '<span class="util-help-name">'.($name === '' ? s("Aide") : $name).'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * L'ouverture du lien vers l'aide dans une phrase, que la phrase poursuit par ses mots et ferme par
	 * `</link>`. La pastille précède les mots, et deux gluons U+2060 la gardent avec ce qui la précède,
	 * une parenthèse par exemple, et avec son premier mot quand la ligne se coupe.
	 */
	public static function getLinkOpening(string $url, bool $blank = FALSE): string {
		return '&#8288;<a href="'.$url.'"'.self::getTarget($url, $blank).' class="util-help-link"><span class="util-help util-help-inline">'.\Asset::icon('question-lg').'</span>&#8288;';
	}

	private static function getTarget(string $url, bool $blank): string {
		return ($blank ? ' target="_blank"' : '').\user\PassageUi::getNavigationOf($url);
	}

	/**
	 * L'accueil de l'aide. Un appelant qui écrit les adresses en entier (un e-mail, un gabarit servi sous un
	 * autre domaine) donne l'origine de son installation, que celle de la production remplace sur une
	 * installation sans aide.
	 */
	public static function urlHome(string $origin = ''): string {

		$originProduction = self::getOrigin();

		return ($originProduction === '' ? $origin : $originProduction).'/aide';

	}

	/**
	 * Une installation sans réseau des tutoriels n'a pas d'aide : ses liens mènent à celle de la production
	 * (décidé le 2026-11-27 pour le bac à sable), où les leçons portent les identifiants de `LESSONS`. La
	 * copie publique, dont l'export vide `STRUCTURE_TUTORIAL`, mène de même aux leçons de la production.
	 */
	private static function getOrigin(): string {
		return (LearningSetting::$structureTutorial === NULL) ? \main\MainSetting::$productionOrigin : '';
	}

	public function getHeroHelp(Course $eCourse): string {

		return \main\DesignUi::getPageHero(
			encode($eCourse['name']),
			label: s("Ressources pédagogiques · Aide"),
			icon: 'question-circle',
			back: '',
			search: $this->getOmnibox('/learning/help:query')
		);

	}

	public function getHeroAccounting(Course $eCourse): string {
		return $this->getHeroCourse($eCourse, s("Ressources pédagogiques · Formation"), 'journal-text', '/learning/help:accountingQuery');
	}

	/**
	 * La bande d'accueil d'une formation montrée sous la mise en page de l'aide : son nom, son résumé et
	 * la recherche dans ses seules leçons.
	 */
	protected function getHeroCourse(Course $eCourse, string $label, string $icon, string $searchUrl): string {

		return \main\DesignUi::getPageHero(
			encode($eCourse['name']),
			label: $label,
			icon: $icon,
			back: '',
			lead: ($eCourse['summary'] === NULL) ? '' : encode($eCourse['summary']),
			search: $this->getOmnibox($searchUrl)
		);

	}

	/**
	 * La recherche lit le serveur à chaque frappe, dans les seules leçons de la formation que la page
	 * montre.
	 */
	protected function getOmnibox(string $url): string {

		return \main\OmniboxUi::get(
			suggestionsUrl: $url,
			placeholder: s("Une question, un mot..."),
			class: 'util-omnibox-hero mt-2'
		);

	}

	/**
	 * Une phase de l'aide prend la couleur de l'univers du logiciel dont elle parle, et non celle de son
	 * rang : l'aide ne se lit pas dans l'ordre.
	 */
	protected function getPhaseTint(Phase $ePhase): string {
		return PhaseUi::getTint($ePhase);
	}

	protected function getPhaseBadge(Phase $ePhase): string {
		return PhaseUi::getBadge($ePhase);
	}

	protected function getPhaseCaption(Phase $ePhase): array {
		return $this->getPhaseContent($ePhase);
	}

	/**
	 * Une formation de l'aide sans phase se lit comme l'aide : une bande par module, son nom en tête de
	 * la colonne et ce qu'il contient sous le filet, ses leçons à droite. Une seule bande sans titre
	 * laisserait les modules sans repère.
	 */
	protected function getCourse(Course $eCourse, array $faqsByChapter): string {

		$eCourse->expects(['lessons', 'cPhase', 'cChapterWithoutPhase']);

		if(
			$eCourse['lessons'] === 0 or
			$eCourse['cPhase']->notEmpty()
		) {
			return parent::getCourse($eCourse, $faqsByChapter);
		}

		$h = '';

		// Une bande sur deux est grisée, dans l'ordre où elles se suivent.
		$alternate = FALSE;

		// Une bande de l'aide prend la teinte de l'univers dont elle parle, et non celle de son rang
		// (`getPhaseTint()`). Sans phase, seule la formation de comptabilité dit son univers ; une autre
		// reste neutre plutôt que de prendre une teinte qui ne serait pas la sienne.
		$tint = $this->getPhaseTint(new Phase(['color' => $eCourse->isAccountingHelp() ? Phase::ACCOUNTING : NULL]));

		foreach($eCourse['cChapterWithoutPhase'] as $eChapter) {

			$caption = [
				s("Formation {value}", $eChapter['number']),
				p("{value} leçon", "{value} leçons", $eChapter['cLesson']->count())
			];

			$side = '<h2>'.encode($eChapter['name']).'</h2>';
			$side .= '<span class="util-rule"></span>';
			// Un nombre ne se sépare pas de son mot en fin de ligne.
			$side .= '<p class="util-rule-caption">'.implode(' · ', array_map(\util\TextUi::nonBreaking(...), $caption)).'</p>';

			$content = \main\DesignUi::getLayoutAsideSide($side);
			$content .= $this->getChapters($eCourse, new \Collection([$eChapter['id'] => $eChapter]), $faqsByChapter);

			$h .= \main\DesignUi::getBand($content, ($alternate ? 'util-band-alt ' : '').$tint, container: \main\DesignUi::getLayoutAsideContainer('19rem'));

			$alternate = !$alternate;

		}

		return $h;

	}

	protected function getChapters(Course $eCourse, \Collection $cChapter, array $faqsByChapter): string {

		$h = '<div class="util-stack">';

			foreach($cChapter as $eChapter) {
				$h .= $this->getChapter($eCourse, $eChapter, $faqsByChapter);
			}

		$h .= '</div>';

		return $h;

	}

}
?>
