<?php
namespace structure;

class StructureSentinelUi {

	public function __construct() {
		\Asset::css('structure', 'structure.css');
	}

	/**
	 * Le choix de la structure sur laquelle ouvrir l'adresse demandée.
	 *
	 * Les decks sont ceux de l'accueil, sans leurs portes : la question posée ici n'est pas quel
	 * outil ouvrir, mais sur quelle structure ouvrir celui qui a été demandé. Chaque deck n'a donc
	 * qu'une destination, et c'est le bloc entier qui est le lien.
	 */
	public function getChoice(\Collection $cStructure): string {

		$h = '<div class="member-structures util-cards util-cards-3">';

			foreach($cStructure as $eStructure) {

				$h .= '<a href="'.encode($eStructure['urlRequested']).'" class="util-deck">';

					$h .= \main\DesignUi::getDeckHeadVisual(StructureUi::getLogo($eStructure, '4rem'), encode($eStructure['name']), ($eStructure['legalCity'] !== NULL) ? \Asset::icon('geo-fill').' '.encode($eStructure['legalCity']) : '', 'chevron-right');

				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

}
?>
