<?php
namespace town;

/**
 * Le bourg avant qu'on l'ouvre : une image, la même pour toutes les structures, et le bouton qui met la scène à sa place.
 *
 * Rien de la scène n'est chargé ici : `TownUi` pose ses scripts dès sa construction, et ils n'arrivent qu'avec la
 * réponse de l'action `scene`, au clic.
 */
class PreviewUi {

	/**
	 * Les jetons communs des scènes, sans leur script : l'aperçu tire de `--scene-control` la hauteur de la barre de lecture,
	 * pour donner dès le clic à l'image qui attend la scène la hauteur que celle-ci prendra (town.css).
	 */
	public function __construct() {
		\Asset::css('scene', 'scene.css');
		\Asset::css('town', 'town.css');
	}

	/**
	 * Ce que la Synthèse montre sous les chiffres de l'exercice, selon `TownLib::getEntry()`. La scène elle-même n'y
	 * vient qu'au clic, par la réponse de l'action `scene`.
	 *
	 * L'attente du bourg est posée dès ici, cachée, à côté de l'image et non dedans : le clic la montre sans attendre la
	 * réponse (town.css), et la réponse remplace l'image seule, si bien que la même attente continue de battre au-dessus
	 * de la scène jusqu'à ce que celle-ci retire la sienne. `scene-frame` donne au cadre les jetons des scènes, pour qu'il
	 * lise `--scene-control` avant que la scène n'arrive.
	 */
	public function get(\financialYear\FinancialYear $eFinancialYear, string $entry, string $urlScene): string {

		$h = '<div id="town-preview" class="town-preview scene-frame">';

			$h .= match($entry) {
				TownSetting::ENTRY_PREVIEW => $this->getImage($this->getButton($eFinancialYear->getLabel(), $urlScene)).TownUi::getWait(),
				TownSetting::ENTRY_TEASER => $this->getImage($this->getTeaserCard()),
			};

		$h .= '</div>';

		return $h;

	}

	public static function urlScene(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlConnected('/town/town:scene', $eStructure).'&financialYear='.$eFinancialYear['id'];
	}

	/**
	 * L'annonce seule, à la place de la scène, sur la page du bourg d'un exercice ouvert.
	 */
	public function getTeaser(): string {
		return '<div class="town-preview">'.$this->getImage($this->getTeaserCard()).'</div>';
	}

	/**
	 * L'image, et ce qui se pose dessus. Elle ne dit rien que le texte posé ne dise : son texte alternatif est vide.
	 */
	private function getImage(string $content = ''): string {

		$h = '<div class="town-preview-image">';
			$h .= '<img src="'.\Asset::getPath('town', 'preview.jpg', 'image').'" loading="lazy" alt=""/>';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * La scène se pose à la place de l'image par le `data-ajax` du cadriciel. Son `data-waiter` vide garde le libellé, et
	 * fait poser au cadriciel `click-waiting` sur le bouton dans le clic même, avant la requête : c'est ce qui montre
	 * l'attente du bourg sans attendre la réponse, et la retire si elle échoue.
	 */
	private function getButton(string $label, string $urlScene): string {

		return '<a data-ajax="'.$urlScene.'" data-ajax-method="get" data-waiter="" class="btn btn-primary">'.\Asset::icon('play-fill').' '.s("Voir l'exercice {value} en 3D", $label).'</a>';

	}

	private function getTeaserCard(): string {
		return \main\DesignUi::getAccentCard('info', NULL, NULL, s("Votre exercice en 3D sera disponible à la clôture."), 'town-preview-teaser', '');
	}

}
?>
