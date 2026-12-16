<?php
namespace shop;

/**
 * Pour les boutiques
 */
class ShopTemplate extends \BaseTemplate {

	public string $template = 'shop';
	public ?string $footer = '';

	public function __construct() {

		parent::__construct();

		$this->favicon = ShopUi::getHostFavicon() ?? $this->favicon;

		\Asset::css('shop', 'shop.css');
		\Asset::js('shop', 'shop.js');

	}

	protected function getTemplate(): string {

		$template = parent::getTemplate();

		if(Shop::isEmbed()) {
			$template .= ' shop-embedded';
		}

		// Sous un autre hôte, la barre est celle de l'hôte et le thème n'habille que le contenu : shop.css et les
		// feuilles design-*.css écartent shop-hosted de leurs règles sur la barre (test/HostedNavSentinel.t.php), et
		// base-layout lui donne la barre et la colonne que l'hôte prend de son gabarit (template-base.css).
		if(ShopUi::isHosted()) {
			$template .= ' shop-hosted base-layout';
		}

		// Chaque boutique porte le jeton de son thème, « Classique » compris : il a
		// sa feuille comme les autres, et ce qui le concerne n'a donc plus à vivre
		// dans le châssis partagé du package.
		$template .= ' shop-'.$this->getDesignFqn();

		if($this->getDesignFqn() !== ShopSetting::DESIGN_DEFAULT_FQN) {
			// shop-custom porte ce qui vaut pour tous les thèmes sauf l'historique
			$template .= ' shop-custom';
		}

		// L'ambiance sombre est une couche posée par-dessus le thème, pas un thème
		// de plus : elle ne change que les fonds et les encres, et se cumule donc
		// avec les vingt feuilles existantes.
		// Les thèmes composent différemment selon qu'un bandeau est chargé ou non
		if($this->data->eShop['banner'] !== NULL) {

			$template .= ' shop-banner-on';

			// Sans bandeau, il n'y a rien à ouvrir : l'en-tête garde alors son
			// conteneur centré comme partout ailleurs.
			if(in_array($this->getDesignFqn(), ShopUi::getFullBannerDesigns(), TRUE)) {
				$template .= ' shop-banner-full';
			}

		}

		return $template;

	}

	/**
	 * Fqn du thème de la boutique.
	 *
	 * Le thème vient de la table des thèmes ; la prévisualisation, elle, est
	 * résolue en amont dans la page publique, qui remplace le thème de la
	 * boutique par celui dont l'identifiant est passé dans l'URL.
	 */
	protected function getDesignFqn(): string {
		return ShopUi::getDesignFqn($this->data->eShop);
	}

	protected function getCustomEnum(string $property): string {

		if(
			$this->data->eShop->assertWrite() and
			get_exists($property)
		) {
			return GET($property, Shop::model()->getPropertyEnum($property), $this->data->eShop[$property]);
		}

		return $this->data->eShop[$property];

	}

	/**
	 * Couleur ou police, surchargeable en prévisualisation.
	 *
	 * L'aperçu lit le réglage en cours dans l'adresse, qu'un lien envoyé au
	 * producteur peut garnir de n'importe quoi, et une couleur finit dans un
	 * `<style>` : la valeur n'est retenue que si son type au schéma l'admet, sinon
	 * la valeur en base reste. Une valeur vide dit « pas de réglage », ce que le
	 * schéma ne sait pas dire d'une couleur, qui n'y est jamais nulle.
	 */
	protected function getCustomValue(string $property): ?string {

		if(
			$this->data->eShop->assertWrite() and
			get_exists($property)
		) {

			if(GET($property, '?string') === NULL) {
				return NULL;
			}

			return Shop::GET($property, $property, $this->data->eShop[$property]);

		}

		return $this->data->eShop[$property];

	}

	/**
	 * La boutique est-elle regardée par qui a le droit de l'habiller ?
	 */
	protected function isCustomize(): bool {

		return (
			$this->data->eShop->assertWrite() and
			get_exists('customize') and
			Shop::isEmbed() === FALSE
		);

	}

	/**
	 * La page se partage à l'adresse où le client l'a lue : sous l'hôte qui sert la boutique, ou sur le
	 * domaine des boutiques, jamais sur celui du logiciel, où le même chemin n'existe pas. Messenger ouvre
	 * l'adresse que la page déclare, pas celle qu'on a collée.
	 */
	protected function getOg(): array {

		[$ogSiteName, $ogDescription, $ogTitle, $ogType, , $ogImg] = parent::getOg();

		return [$ogSiteName, $ogDescription, $ogTitle, $ogType, ShopUi::getHostOgUrl() ?? ShopUi::domain().LIME_REQUEST_PATH, $ogImg];

	}

	/**
	 * La barre entière de l'hôte qui sert la boutique, quand ce n'est pas le domaine des boutiques.
	 */
	protected function getHostNav(): ?string {
		return ShopUi::getHostNav($this->data->isLogged, $this->data->eUserOnline, $this->data->ccStructureUser);
	}

	protected function getTos(): string {
		return '';
	}

	protected function getFooter(): string {

		$h = parent::getFooter();

		if($this->isCustomize()) {

			$h .= new CustomizeUi()->get(
				$this->data->eShop,
				$this->data->eShop['cDesign'],
				[
					'customDesign' => $this->data->eShop['customDesign']['id'],
					'customDisplay' => $this->getCustomEnum('customDisplay'),
					'customColor' => $this->getCustomValue('customColor'),
					'customBackground' => $this->getCustomValue('customBackground'),
					'customFont' => $this->getCustomValue('customFont'),
					'customTitleFont' => $this->getCustomValue('customTitleFont'),
				]
			);

		}

		return $h;

	}

	protected function getHead(): string {

		$this->og['siteName'] = $this->data->eShop['name'];

		\Asset::css('shop', 'design-'.$this->getDesignFqn().'.css');

		// Chargée après la feuille du thème : elle en reprend les jetons pour les
		// réécrire, et n'a rien à faire quand l'ambiance est claire.
		$h = parent::getHead();

		if(
			Shop::isEmbed() or
			$this->data->eShop['embedOnly'] or
			// Son adresse durable reste celle du domaine des boutiques
			ShopUi::isHosted()
		) {

			$h .= '<meta name="robots" content="noindex"/>';

		}
		$h .= $this->getStyles();

		return $h;

	}

	protected function getNav(): string {

		$hostNav = $this->getHostNav();

		if($hostNav !== NULL) {
			return $hostNav;
		}

		$h = '<div class="root-nav-wrapper">';

			$h .= '<div class="container">';

				$h .= '<div class="root-nav-title">';
					$h .= $this->getLogo();
				$h .= '</div>';

				$h .= '<div class="root-nav-actions">';

				if($this->data->isLogged) {

					$h .= '<div class="nav-account">';

						$h .= $this->getUserButton('bottom');

						$h .= $this->getUserMenu($this->data);

					$h .= '</div>';

				} else {

					$label = '<span class="hide-sm-up">'.s("Inscription").'</span>';
					$label .= '<span class="hide-xs-down">'.s("S'inscrire").'</span>';
					$h .= $this->getNavItem($label, \Lime::getUrl()."/inscription");

					$label = '<span class="hide-sm-up">'.s("Connexion").'</span>';
					$label .= '<span class="hide-xs-down">'.s("Se connecter").'</span>';
					$h .= $this->getNavItem($label, "/user/log:form");

				}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getStyles(): string {

		$fontLabel = ($this->data->eShop->assertWrite() and get_exists('customFont')) ? GET('customFont') : $this->data->eShop['customFont'];
		$titleFontLabel = ($this->data->eShop->assertWrite() and get_exists('customTitleFont')) ? GET('customTitleFont') : $this->data->eShop['customTitleFont'];

		$font = $fontLabel ? \main\CustomizeUi::getFont($fontLabel) : NULL;
		$titleFont = $titleFontLabel ? \main\CustomizeUi::getTitleFont($titleFontLabel) : NULL;

		$families = [];

		if($font !== NULL) {
			$families[] = 'family='.($font['link'] ?? $font['label']);
		}

		if($titleFont !== NULL) {
			$families[] = 'family='.($titleFont['link'] ?? $titleFont['label']);
		}

		$h = '';

		if($families) {
			$h .= '<link rel="preconnect" href="https://fonts.googleapis.com">';
			$h .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
			$h .= '<link href="https://fonts.googleapis.com/css2?'.implode('&', $families).'" rel="stylesheet">';
		}

		$color = $this->getCustomValue('customColor');
		$background = $this->getCustomValue('customBackground');

		$h .= '<style>';
			$h .= ':root {';
				if($color !== NULL) {
					$h .= '--secondary: '.encode($color).' !important;';
				}
				// Le défaut est posé ici et non dans la feuille du package : déclaré
				// sur body, il l'emporterait sur la couleur choisie, qu'une propriété
				// personnalisée déclarée sur l'élément gagne toujours contre celle
				// héritée de :root, !important compris.
				$h .= '--background: '.encode($background ?? ShopSetting::BACKGROUND_DEFAULT).' !important;';
				// Les familles passent par des variables et non en dur dans les règles :
				// c'est ce que la barre de personnalisation réécrit pour montrer une
				// police sans recharger (Customize.setFont). Posées en dur, les règles
				// ignoraient la variable et l'essai restait sans effet à l'écran.
				if($font !== NULL) {
					$h .= '--customFont: '.$font['value'].';';
				}
				$h .= '--customFontAdjust: '.($font['adjust'] ?? 'none').';';
				if($titleFont !== NULL) {
					$h .= '--customTitleFont: '.$titleFont['value'].';';
				}
				$h .= '--customTitleFontAdjust: '.($titleFont['adjust'] ?? 'none').';';
			$h .= '}';
			// `inherit` en repli reproduit l'absence de règle : l'en-tête et le contenu
			// reprennent la police du body, les titres celle du contenu.
			$h .= 'body[data-template~="shop"] header,';
			$h .= 'body[data-template~="shop"] main {
				font-family: var(--customFont, inherit);
				font-size-adjust: var(--customFontAdjust, none);
			}';
			// Toujours posé, y compris sans police de titre choisie : font-size-adjust
			// s'hérite, et les titres reprendraient sinon l'ajustement calibré pour la
			// police de texte, dans une famille qui n'a rien demandé.
			$h .= 'body[data-template~="shop"] header h1,';
			$h .= 'body[data-template~="shop"] main h1,';
			$h .= 'body[data-template~="shop"] .shop-title-group {
				font-family: var(--customTitleFont, inherit);
				font-size-adjust: var(--customTitleFontAdjust, none);
			}';
			if($titleFont !== NULL) {
				// Les titres de catégorie sont des titres de la boutique au même
				// titre que son nom : ils prennent donc la police de titre choisie
				// par la structure, sans quoi celle-ci ne s'appliquait qu'au seul
				// en-tête et le catalogue restait dans la police de texte.
				// Toujours en graisse normale : les polices de titre proposées sont
				// décoratives, et plusieurs thèmes appuient leurs titres jusqu'à 800.
				// Une fantaisie graissée devient une tache, quand elle ne perd pas
				// simplement ses formes — la police choisie porte déjà le caractère.
				//
				// En !important comme les couleurs plus haut : les thèmes posent leur
				// graisse au même poids de sélecteur, et c'est bien le choix de la
				// structure qui doit l'emporter. La famille, elle, n'a besoin de rien
				// — aucun thème ne touche aux familles de polices.
				$h .= 'body[data-template~="shop"] header h1,';
				$h .= 'body[data-template~="shop"] main h1,';
				$h .= 'body[data-template~="shop"] .shop-title-group {
					font-weight: normal !important;
				}';
			}
		$h .= '</style>';

		return $h;
	}

}
?>
