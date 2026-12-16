<?php
namespace shop;

/**
 * Le champ de la carte d'une commande collective, que rend le prestataire de SharedCardLib : le pendant de
 * SharedCardProviderLib à l'écran.
 */
abstract class SharedCardProviderUi {

	/**
	 * Le formulaire de la carte autour de `$content`, qui porte le texte et le bouton de l'écran ouvert. `$form` donne
	 * ses adresses (`setupUrl`, `chargeUrl`, `returnUrl`, `declinedUrl`) et les messages d'un refus (`declined`,
	 * `failed`).
	 */
	abstract public static function getForm(array $form, string $content): string;

}
?>
