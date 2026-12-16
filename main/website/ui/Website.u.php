<?php
namespace website;

class WebsiteUi {

	use \Notifiable;

	/**
	 * Une entrée de menu qui mène hors du site porte l'icône d'une boutique quand elle mène à une boutique, sinon
	 * celle d'un lien sortant.
	 */
	public static function getMenuIcon(string $url): string {

		if(
			\structure\StructureSetting::hasCommercialisationApp() and
			str_starts_with($url, \shop\ShopUi::domain())
		) {
			return \Asset::icon('basket2-fill');
		}

		return \Asset::icon('box-arrow-up-right');

	}

	/**
	 * Le site d'une AMAP mène ses adhérents à leur espace, même quand le bureau n'a posé aucune entrée. Un autre
	 * site n'a pas d'espace, d'où l'adresse vide.
	 */
	public static function getSpaceUrl(Website $eWebsite): string {

		if(
			\structure\StructureSetting::hasCommercialisationApp() === FALSE or
			$eWebsite['structure']->isAmap() === FALSE
		) {
			return '';
		}

		return \amap\HomeUi::urlSpaceAbsolute($eWebsite['structure']);

	}

	/**
	 * Le domaine des sites sans domaine propre. Un autre hôte qui sert les sites les sert à sa propre adresse : leurs
	 * liens, leurs formulaires et leur `<base>` restent sur l'origine de la page.
	 */
	public static function domain(): string {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$domains = array_filter(self::notify('getDomain'));

			if($domains) {
				return reset($domains);
			}

		}

		return WebsiteSetting::domain();

	}

	public static function link(Website $eWebsite): string {

		$url = self::url($eWebsite['eWebsiteDomain']);

		return '<a href="'.encode($url).'" target="_blank">'.$url.'</a>';

	}

	public static function url(\reference\WebsiteDomain $eWebsiteDomain, string $url = '/', bool $showProtocol = TRUE, bool $internalDomain = FALSE): string {

		$eWebsiteDomain->expects(['id', 'domain', 'domainStatus', 'internalDomain']);

		if(
			$internalDomain === FALSE and
			$eWebsiteDomain['domainStatus'] === \reference\WebsiteDomain::PINGED_SECURED and
			LIME_ENV === ENV_PROD
		) {
			$domain = $eWebsiteDomain['domain'];
		} else {
			$domain = self::domain().'/'.encode($eWebsiteDomain['internalDomain']);
		}

		return $showProtocol ? match(LIME_ENV) {
			ENV_DEV => 'http://'.$domain.$url,
			ENV_PROD => SERVER('REQUEST_SCHEME', default: 'https').'://'.$domain.$url,
			// Ni la démo, ni le bac à sable, ni hier ne servent cet hôte : ses liens mènent à la page qui le dit, dont le « ? » absorbe la suite de l'adresse
			ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => \Lime::getUrl().'/hors-demo?'
		} : $domain;

	}

	public static function path(\reference\WebsiteDomain $eWebsiteDomain, string $url = '/'): string {

		$eWebsiteDomain->expects(['id', 'domain', 'domainStatus', 'internalDomain']);

		if($eWebsiteDomain['domainStatus'] === \reference\WebsiteDomain::PINGED_SECURED and LIME_ENV === ENV_PROD) {
			$prefix = '';
		} else {
			$prefix = '/'.encode($eWebsiteDomain['internalDomain']);
		}

		if(get_exists('customDesign')) {

			$parameters = [];

			foreach([
				'customDesign', 'customDesignPosition', 'customWidth', 'customText',
				'customBackground', 'customColor', 'customLinkColor', 'customFont', 'customTitleFont'
			] as $parameter) {

				if(GET($parameter)) {
					$parameters[$parameter] = GET($parameter);
				}

			}

			$url .= '?'.http_build_query($parameters);

		}
		return match(LIME_ENV) {
			ENV_DEV => $prefix.$url,
			ENV_PROD, ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => $prefix.$url
		};

	}

	public static function getTitleParts(string $title): string {

		$title = trim($title);
		$position = mb_strpos($title, ' ');

		if($position === FALSE) {
			return '<span class="website-title-lead">'.encode($title).'</span>';
		}

		return '<span class="website-title-lead">'.encode(mb_substr($title, 0, $position)).'</span> '.
			'<span class="website-title-rest">'.encode(mb_substr($title, $position + 1)).'</span>';

	}

	public static function getLogo(Website $eWebsite, string $size): string {

		$eWebsite->expects(['id', 'logo']);

		if($eWebsite['logo'] === NULL) {
			return '';
		}

		$ui = new \media\WebsiteLogoUi();

		$format = $ui->convertToFormat($size);

		$style = 'background-image: url('.$ui->getUrlByElement($eWebsite, $format).');';

		return '<div class="media-rectangle-view" style="'.$ui->getSquareCss($size).'; '.$style.'"></div>';

	}

	public static function getBanner(Website $eWebsite, string $width): string {

		$eWebsite->expects(['id', 'banner']);

		$ui = new \media\WebsiteBannerUi();

		$class = 'media-banner-view'.' ';
		$style = '';

		if($eWebsite['banner'] !== NULL) {
			$style .= 'background-image: url('.$ui->getUrlByElement($eWebsite, 's').');';
		}

		return '<div class="'.$class.'" style="width: '.$width.'; max-width: 100%; height: auto; aspect-ratio: 3; '.$style.'"></div>';

	}

	public static function getLogoImage(Website $eWebsite): string {

		$eWebsite->expects(['id', 'logo']);

		if($eWebsite['logo'] === NULL) {
			return '';
		}

		$ui = new \media\WebsiteLogoUi();

		return \Asset::image($ui->getUrlByElement($eWebsite, 'm'));

	}

	public static function getFavicon(Website $eWebsite, string $size): string {

		$eWebsite->expects(['id', 'favicon']);

		if($eWebsite['favicon'] === NULL) {
			return '';
		}

		$ui = new \media\WebsitefaviconUi();

		$format = $ui->convertToFormat($size);
		$style = 'background-image: url('.$ui->getUrlByElement($eWebsite, $format).');';

		return '<div class="media-rectangle-view" style="'.$ui->getSquareCss($size).'; '.$style.'"></div>';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Website::model()->describer($property, [
			'customBackground' => s("Couleur d'arrière plan"),
			'customText' => s("Couleur du texte"),
			'customColor' => s("Couleur contrastante"),
			'customLinkColor' => s("Couleur des liens"),
			'customDesign' => s("Template"),
			'customDesignPosition' => s("Position du menu"),
			'customWidth' => s("Largeur maximale du contenu"),
			'customFont' => s("Police pour le texte"),
			'customTitleFont' => s("Police pour le titre principal des pages"),
			'logo' => s("Logo"),
			'name' => s("Titre du site"),
			'description' => s("Description du site"),
			'footer' => s("Pied de page"),
		]);

		switch($property) {

			case 'name' :
				$d->attributes = ['data-limit' => Website::model()->getPropertyRange('name')[1]];
				break;

			case 'description' :
				$d->field = 'textarea';
				$d->attributes = ['data-limit' => Website::model()->getPropertyRange('description')[1]];
				$d->label .= \util\FormUi::info(s("Utilisée pour les moteurs de recherche"));
				break;

			case 'footer' :
				$d->options = [
					'acceptFigure' => TRUE
				];
				$d->labelAfter = \util\FormUi::info(s("Le pied de page est affiché sur toutes les pages de votre site."));
				break;

			case 'customDesign':
				$d->values = fn(Website $e) => $e['cWebsiteDesign'] ?? $e->expects(['cWebsiteDesign']);
				$d->required = TRUE;
				break;

			case 'customDesignPosition':
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Website::TOP => s("En haut"),
					Website::LEFT => s("Sur le côté"),
				];
				$d->labelAfter = \util\FormUi::info(s("Sur les petits écrans, le menu est toujours affiché en haut de la page."));
				break;

			case 'customWidth':
				$d->unit = 'pixels';
				$d->labelAfter = \util\FormUi::info(s("La valeur par défaut de {value} pixels est généralement un bon compromis.", Website::model()->getDefaultValue('customWidth')));
				break;

			case 'customText':
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Website::BLACK => s("Noir"),
					Website::WHITE => s("Blanc"),
				];
				break;

			case 'customFont':
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = \main\CustomizeUi::CUSTOM_FONTS;
				break;

			case 'customColor':
				$d->labelAfter = \util\FormUi::info(s("Utilisée sur certains templates ainsi que sur les petits écrans"));
				break;

			case 'customLinkColor':
				$d->labelAfter = \util\FormUi::info(s("À l'exception des liens du menu principal de votre site"));
				$d->placeholder = s("Par défaut");
				break;

			case 'customTitleFont':
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = \main\CustomizeUi::CUSTOM_TITLE_FONTS;
				break;
		}

		return $d;

	}

}
?>
