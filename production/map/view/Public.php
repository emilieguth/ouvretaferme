<?php
namespace map;

/**
 * La page publique de la scène, que le visiteur ouvre sans compte : la scène y prend tout l'écran, sans le menu ni le pied du site,
 * le crédit de Ouvretaferme vivant sur la scène (`ScenePublicUi::get()`).
 */
class PublicTemplate extends \BaseTemplate {

	public string $template = 'map-public';
	public ?string $header = '';
	public ?string $footer = '';
	public bool $mainContainer = FALSE;

	// L'adresse porte le jeton qui ouvre la page : aucun moteur ne la garde
	public bool $metaNoindex = TRUE;

	public function __construct() {

		parent::__construct();

		\Asset::css('map', 'scenePublic.css');

	}

	/**
	 * Un lien suivi depuis la page n'emporte pas son adresse, donc le jeton, vers un autre site.
	 */
	protected function getHead(): string {

		$h = parent::getHead();
		$h .= '<meta name="referrer" content="same-origin"/>';

		return $h;

	}

	protected function getNav(): string {
		return '';
	}

}
?>
