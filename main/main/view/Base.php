<?php
/**
 * Affichage d'une page de navigation
 */
class BaseTemplate extends RootTemplate {

	use \Notifiable;

	public string $template = 'base ';

	/**
	 * Le gabarit d'une page publique, que l'hôte qui la sert peut remplacer par le sien. Ses observateurs
	 * appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function create(): BaseTemplate {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			return self::notify('main\\getBaseTemplate')[0] ?? new BaseTemplate();
		} else {
			return new BaseTemplate();
		}

	}

	public function __construct() {

		parent::__construct();

		self::buildAssets();

		\Asset::css('main',  'font-bitter.css');
		\Asset::css('main',  'template-base.css');

	}

	/**
	 * Le mot `presentation` est ajouté par la vue, qui s'exécute
	 * après le constructeur : la feuille des pages publiques se charge donc au rendu, avant que les
	 * assets partent avec la page ou la réponse ajax.
	 */
	protected function buildHtml(string $stream): string {

		$this->buildPresentation();

		return parent::buildHtml($stream);

	}

	protected function buildAjax(string $stream): AjaxTemplate {

		$this->buildPresentation();

		return parent::buildAjax($stream);

	}

	private function buildPresentation(): void {

		if(in_array('presentation', explode(' ', $this->template), TRUE)) {
			\Asset::css('main', 'template-presentation.css');
		}

	}

	/**
	 * `base-layout` porte la mise en page de base, la barre et la colonne (template-base.css), à part du mot `base`, qui
	 * habille aussi le contenu : un gabarit servi sous un autre hôte pose `base-layout` seul et prend ainsi la barre et la
	 * colonne de cet hôte sans la police ni le fond que `base` donne à la page (`ShopTemplate::getTemplate()`,
	 * commercialisation/shop/view/Shop.php:35).
	 */
	protected function getTemplate(): string {

		$template = parent::getTemplate();

		if(in_array('base', explode(' ', $template), TRUE)) {
			$template .= ' base-layout';
		}

		return $template;

	}

	protected function getHeader(): string {

		$h = '';

		if($this->header === NULL and $this->title !== NULL) {
			$h .= '<div class="container">';
				$h .= '<h1>'.$this->title.'</h1>';
			$h .= '</div>';
		} else  if($this->header !== '') {
			$h .= '<div class="container">';
				$h .= $this->header;
			$h .= '</div>';
		}

		return $h;

	}

	protected function getMain(string $stream):string {

		if($this->main) {

			return $this->main;

		} else {

			$h = '';

			if($this->mainContainer) {
				$h .= '<div class="container">'.$stream.'</div>';
			} else {
				$h .= $stream;
			}

			return $h;

		}

	}

	protected function getNav(): string {

		$h = '<div class="root-nav-wrapper">';

			$h .= '<div class="container">';

				$h .= '<div class="root-nav-title">';
					$h .= $this->getLogo();
				$h .= '</div>';

				$h .= '<div class="root-nav-actions">';

				if($this->data->isLogged) {

					if($this->data->userDeletedAt) {

							$h .= '<div class="base-nav-deleted">';
							// Là où Mon compte est fermé, la suppression s'annule dans son propre panneau
							$url = \user\UserSetting::$accountOpen ? '/main/account' : '/user/settings:dropAccount';

							$h .= '<a href="'.RootTemplate::getSiteUrl($url).'" class="btn btn-danger"><span>'.\Asset::icon('exclamation-circle-fill').' '.s("Compte en cours de suppression").'</span></a>';
							$h .= '</div>';

					}

					$h .= '<div class="nav-account">';

						$h .= $this->getUserButton('bottom');

						$h .= $this->getUserMenu($this->data);

					$h .= '</div>';

				// Une installation fermée aux visiteurs ne leur offre aucun lien : chacun mènerait à son refus
				} else if(\main\MainSetting::$anonymousOpen) {

					$secondary = '';

					// Les fonctionnalités et les offres se présentent dans le package presentation, que l'export public retire
					if(\structure\StructureSetting::hasPresentationPackage()) {

						$h .= '<div class="nav-item">';
							$h .= '<label for="menu-toggler-checkbox" class="base-nav-link">';
								$h .= '<span class="hide-sm-down">';
									$h .= s("Fonctionnalités");
									$h .= Asset::icon('chevron-down');
								$h .= '</span>';
								// Le CSS ne sait pas remplacer un mot par une icône, et sous 768 px le mot prendrait la place des liens qui le suivent
								$h .= '<span class="hide-md-up">';
									$h .= Asset::icon('list', ['class' => 'font-xl']);
								$h .= '</span>';
							$h .= '</label>';
						$h .= '</div>';

						$secondary .= $this->getNavItem(s("Offres"), Lime::getUrl().\main\SiteUi::getSitePage('offers'));

					}

					if(\learning\LearningSetting::$active) {
						$secondary .= $this->getNavItem(s("Formations"), Lime::getUrl().'/formations');
					}

					if($secondary !== '') {
						$h .= '<div class="base-nav-secondary">'.$secondary.'</div>';
					}

					$h .= $this->getNavItem(s("S'inscrire"), Lime::getUrl()."/inscription", 'base-nav-link-margin-sign-up');

					// Sur la page de connexion, le lien rouvrirait le même formulaire en panneau par-dessus elle
					$logIn = '/user/log:form';

					if(LIME_REQUEST_PATH !== $logIn) {
						$h .= $this->getNavItem(s("Se connecter"), $logIn, 'btn btn-primary');
					}

				}

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		// Le menu des fonctionnalités vit dans le package presentation, que l'export public retire. Une installation
		// fermée aux visiteurs ne le leur rend pas, ses liens menant à leur refus.
		if(
			\structure\StructureSetting::hasPresentationPackage() and
			($this->data->isLogged or \main\MainSetting::$anonymousOpen)
		) {

			if($this->data->isLogged === FALSE) {
				$h .= '<input type="checkbox" name="menu-toggler-checkbox" id="menu-toggler-checkbox">';
			}

			$community = \main\ForumLib::isPromoted($this->data->eUserOnline);
			$h .= implode('', self::notify('main\\getBaseMenu', $community));

		}

		return $h;

	}

	protected function getNavItem(string $title, string $href, string $extraClassLink = ""): string {

		$h = '<div class="nav-item">';
			$h .= '<a href="'.$href.'" class="base-nav-link '.$extraClassLink.'">';
				$h .= $title;
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	protected function getFooter() {

		$h = '';

		if($this->footer === NULL) {
			$h .= $this->getDefaultFooter();
		} else {
			$h .= $this->footer;
		}

		$h .= parent::getFooter();

		return $h;

	}


}
?>
