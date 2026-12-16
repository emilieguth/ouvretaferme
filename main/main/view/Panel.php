<?php
/**
 * Affichage d'une panel de navigation
 */
class PanelTemplate extends RootTemplate {

	use SmartPanelTemplate;

	public function __construct() {

		parent::__construct();

		$this->template = 'panel';

		self::buildAssets();

	}

	/**
	 * Ouvert en pleine page, un panneau prend les couleurs de l'univers que la vue pose dans `$section`
	 * (production, commercialisation, accounting, settings), par le même jeton que le gabarit d'une
	 * structure (`reboot.css`). Ouvert par-dessus un écran, il garde celles de l'écran, dont la navigation
	 * ajax ne touche pas `data-template`.
	 */
	protected function getTemplate(): string {

		if($this->section === NULL) {
			return $this->template;
		}

		return $this->template.' structure-'.$this->section;

	}

}
?>
