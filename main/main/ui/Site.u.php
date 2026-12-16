<?php
namespace main;

/**
 * Les adresses du site principal, servies telles quelles sur son hôte et absolues ailleurs. Un lien
 * relatif suit l'hôte courant, que `<base href>` pose (`Root.php`) : servi par un autre domaine que le
 * site (boutiques, réseaux), il y mènerait à une page absente.
 *
 * Le gabarit (`RootTemplate::getSiteUrl()`) et les adresses de structure (`StructureUi::getMenuUrl()`)
 * passent tous les deux par ici : le test d'hôte n'existe qu'en un exemplaire.
 */
class SiteUi {

	use \Notifiable;

	/**
	 * L'adresse d'une page du site de présentation, nommée par `$page` (`legal`, `compliance`, `faq`,
	 * `newsletter`, `offers`, `data`, `trainings`), NULL quand il n'est pas installé : l'appelant ne rend alors pas
	 * son lien.
	 */
	public static function getSitePage(string $page): ?string {

		if(\structure\StructureSetting::hasPresentationPackage() === FALSE) {
			return NULL;
		}

		return self::notify('getSitePage', $page)[0];

	}

	public static function url(string $path, ?string $host = LIME_HOST): string {

		if(\Lime::getHost() === $host) {
			return $path;
		} else {
			return \Lime::getUrl().$path;
		}

	}

}
?>
