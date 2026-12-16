<?php
namespace pass;

/**
 * La carte d'un abonnement à l'écran, que rend le prestataire de PassCardLib : le pendant de PassCardProviderLib.
 */
abstract class PassCardProviderUi {

	// Le nom du prestataire, que le texte de l'accord donne au client
	abstract public static function getName(): string;

	/**
	 * Le formulaire de la carte autour de `$content`, qui porte le texte de l'accord et le bouton. `$form` donne ses
	 * adresses (`setupUrl`, `saveUrl`, `returnUrl`, `declinedUrl`) et les messages d'un refus (`declined`, `failed`).
	 */
	abstract public static function getForm(array $form, string $content): string;

	// Ce que la fiche d'un abonnement montre au producteur dont la connexion ne débite pas une carte enregistrée
	abstract public static function getUnlinked(\structure\Structure $eStructure): string;

}
?>
