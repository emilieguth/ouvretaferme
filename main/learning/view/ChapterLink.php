<?php
namespace learning;

/**
 * Une leçon ouverte par le lien de partage d'un module (`/formation/module/<jeton>/lecon/<id>`), dans
 * le gabarit des pages publiques. L'adresse porte le jeton qui ouvre le module : aucun moteur ne la
 * garde, et aucun lien suivi depuis la page ne l'emporte.
 */
class ChapterLinkTemplate extends \BaseTemplate {

	public bool $metaNoindex = TRUE;

	/**
	 * Un lien vers un autre site ne reçoit pas l'adresse de la page, donc le jeton. Le lecteur d'une
	 * vidéo garde sa propre politique (`block\BlockTypeUi::getVideoFrame()`, `read.js`), qui ne donne que
	 * l'origine à l'hébergeur.
	 */
	protected function getHead(): string {

		$h = parent::getHead();
		$h .= '<meta name="referrer" content="same-origin"/>';

		return $h;

	}

}
?>
