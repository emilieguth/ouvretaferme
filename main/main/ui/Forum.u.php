<?php
namespace main;

/**
 * Les adresses et la tuile de la communauté que le code publié affiche, quand elle est installée
 * (`\structure\StructureSetting::hasForumPackage()`).
 */
class ForumUi {

	use \Notifiable;

	/**
	 * Si la requête est servie sur le sous-domaine de la communauté : un écran d'une ferme qu'elle sert aussi y choisit
	 * ses adresses (`\toolbox\CompositionUi::url()`).
	 */
	public static function isHost(): bool {

		if(\structure\StructureSetting::hasForumPackage() === FALSE) {
			return FALSE;
		}

		return self::notify('isForumHost')[0];

	}

	/**
	 * L'adresse d'une page de la communauté, nommée par `$page` (`home`, `farm`, `showcases`, `showcasePost`,
	 * `mapSightings`, `mapSighting`, `mapProducers`, `toolBasket`, `library`, `buildContribute`), pour la ferme
	 * `$eStructure` quand la page en nomme une. NULL quand la communauté n'est pas installée : l'appelant ne rend alors pas son lien.
	 */
	public static function url(string $page, \structure\Structure $eStructure = new \structure\Structure()): ?string {

		if(\structure\StructureSetting::hasForumPackage() === FALSE) {
			return NULL;
		}

		return self::notify('getForumUrl', $page, $eStructure)[0];

	}

	/**
	 * Le contenu de la partie communauté de l'accueil, sur ce que `ForumLib::getHome()` a lu ; vide quand il n'y a rien
	 * à montrer.
	 */
	public static function getHome(array $home): string {

		if(\structure\StructureSetting::hasForumPackage() === FALSE) {
			return '';
		}

		return self::notify('getForumHome', $home)[0];

	}

}
?>
