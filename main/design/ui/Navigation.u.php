<?php
namespace design;

/**
 * Le passage d'une page du design system à l'autre, par des onglets. Il vit ici plutôt que dans `DesignUi` parce
 * qu'il est une navigation et non un composant de la charte : ce qu'il relie ne s'illustre pas, ça se visite.
 *
 * Cinq onglets. Ui porte les composants, et avec eux Web mobile et Abonnements, où mène le sommaire des composants.
 * Images porte les espèces, les icônes de catégorie et les illustrations, une page chacune sous son sous-onglet. PDF
 * porte les documents, Dev dit comment on travaille avec les agents, et Tests décrit le décor des tests. Un package
 * fermé en ajoute à leur suite (`DesignUi::getExtraTabs()`), chacun sous `/?<clé>`.
 */
class NavigationUi {

	const DEV = '/?dev';
	const TESTS = '/?tests';
	const SUBSCRIPTIONS = '/abonnements';
	const WEB_MOBILE = '/web-mobile';
	const PLANTS = '/plants';
	const CATEGORIES = '/categories';
	const FRIENDS = '/friends';
	const PDF = '/pdf';

	// La page où se servent les composants quand ce n'est pas /design, posée par la page qui les rend.
	private static string $base = '';

	/**
	 * La tête d'une page est celle d'un écran du produit (`getPageHeader()`), son titre et ses gestes, que suivent les
	 * onglets. Une section se montre seule par son adresse, pour qu'une recette ne charge et ne mesure qu'elle : la
	 * bascule de vue et le retour à la page entière restent alors sur cette section.
	 */
	public static function getHeader(string $title, string $current, ?bool $forAgents = NULL, string $section = ''): string {

		\Asset::css('design', 'design.css');

		$tools = '';

		if($section !== '') {
			$tools .= '<a href="'.self::urlComponents().'#design-'.$section.'" class="btn btn-outline-primary" data-ajax-navigation="never">'.s("Voir dans la page entière").'</a>';
		}

		if($forAgents !== NULL) {
			$tools .= $forAgents
				? '<a href="'.self::getReadingUrl($current, $section).'" class="btn btn-outline-primary">'.s("Vue de lecture").'</a>'
				: '<a href="'.self::getAgentsUrl($current, $section).'" class="btn btn-outline-primary">'.s("Vue pour les agents").'</a>';
		}

		return \main\DesignUi::getPageHeader(encode($title), tools: $tools).self::getTabs($current);

	}

	/**
	 * Construire sert les pages de composants à la communauté sous sa propre adresse : les liens de leur contenu y
	 * restent, /design étant réservé à l'équipe. La base vaut pour la requête entière, qui ne rend qu'une page.
	 */
	public static function setBase(string $base): void {
		self::$base = $base;
	}

	/**
	 * Les chemins de cette classe sont ceux du sous-domaine du design system, dont nginx réécrit la
	 * racine en `/design/` (`main/conf/rewrite/dev.cfg` et `prod.cfg`). Servie par l'hôte du site, la page vit sous
	 * `/design/`, et un chemin écrit pour la racine y mènerait hors du design system. Le test d'hôte
	 * est celui de `main\SiteUi::url()`.
	 */
	private static function url(string $path): string {

		// `/` et `/?…` désignent la page des composants, qui est la base elle-même.
		if(self::$base !== '') {
			return self::$base.(($path === '/' or str_starts_with($path, '/?')) ? substr($path, 1) : $path);
		}

		if(LIME_HOST === \Lime::getHost()) {
			return '/design'.$path;
		} else {
			return $path;
		}

	}

	public static function urlComponents(): string {
		return self::url('/');
	}

	/**
	 * Une section dans la page entière où elle vit, la vue gardée : un renvoi vers une section d'une autre page
	 * charge cette page et s'arrête sur l'ancre.
	 */
	public static function urlPage(string $page, bool $forAgents = FALSE, string $section = ''): string {
		return self::url($page.($forAgents ? '?agents' : '')).($section === '' ? '' : '#design-'.$section);
	}

	/**
	 * La clé vient en dernier : appelée sans clé, l'adresse sert de préfixe à design.js, qui y ajoute
	 * celle de la section qu'un lien vise.
	 */
	public static function urlSection(string $section, bool $forAgents = FALSE): string {
		return self::url('/?'.($forAgents ? 'agents&' : '').'section='.$section);
	}

	/**
	 * Le rendu d'une brique de la page PDF, affiché en iframe par la page PDF (`PdfUi::getBrick()`).
	 */
	public static function urlSample(string $case): string {
		return self::url(self::PDF.':sample?case='.urlencode($case));
	}

	private static function getReadingUrl(string $current, string $section): string {

		if($section === '') {
			return self::url($current);
		} else {
			return self::urlSection($section);
		}

	}

	private static function getAgentsUrl(string $current, string $section): string {

		if($section !== '') {
			return self::urlSection($section, TRUE);
		}

		return self::url(match($current) {
			'/' => '/?agents',
			self::SUBSCRIPTIONS => self::SUBSCRIPTIONS.'?agents',
			self::WEB_MOBILE => self::WEB_MOBILE.'?agents',
			self::TESTS => self::TESTS.'&agents',
		});

	}

	/**
	 * L'onglet d'une page, nommé par l'adresse de la page qu'il ouvre : Web mobile et Abonnements sont des pages de
	 * Ui, et chaque image en est une d'Images, qui ouvre les espèces. Une page sans onglet lève, plutôt que de
	 * s'ouvrir sous un onglet qui n'est pas le sien.
	 */
	public static function getTab(string $current): string {

		// L'onglet d'un package fermé est sa propre page.
		if(
			str_starts_with($current, '/?') and
			array_key_exists(substr($current, 2), DesignUi::getExtraTabs())
		) {
			return $current;
		}

		return match($current) {
			'/', self::WEB_MOBILE, self::SUBSCRIPTIONS => '/',
			self::PLANTS, self::CATEGORIES, self::FRIENDS => self::PLANTS,
			self::PDF => self::PDF,
			self::DEV => self::DEV,
			self::TESTS => self::TESTS,
		};

	}

	private static function getTabs(string $current): string {

		$tab = self::getTab($current);

		$tabs = [
			'/' => s("Ui"),
			self::PLANTS => s("Images"),
			self::PDF => s("PDF"),
			self::DEV => s("Dev"),
			self::TESTS => s("Tests"),
		];

		foreach(DesignUi::getExtraTabs() as $key => $label) {
			$tabs['/?'.$key] = $label;
		}

		$h = '<div class="tabs tabs-h">';
			$h .= '<div class="tabs-item">';
				foreach($tabs as $url => $label) {
					$h .= '<a href="'.self::url($url).'" class="tab-item '.($url === $tab ? 'selected' : '').'">'.$label.'</a>';
				}
			$h .= '</div>';

			// Le passage d'une image à l'autre est une seconde rangée sous l'onglet choisi, comme sur les soldes des tiers.
			if($tab === self::PLANTS) {

				$images = [
					self::PLANTS => s("Espèces"),
					self::CATEGORIES => s("Icônes de catégorie"),
					self::FRIENDS => s("Illustrations"),
				];

				$h .= '<div class="tab-panel selected">';
					$h .= '<div class="tabs">';
						$h .= '<div class="tabs-item tabs-sub">';
							foreach($images as $url => $label) {
								$h .= '<a href="'.self::url($url).'" class="tab-item '.($url === $current ? 'selected' : '').'">'.$label.'</a>';
							}
						$h .= '</div>';
					$h .= '</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

}
?>
