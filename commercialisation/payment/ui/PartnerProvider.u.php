<?php
namespace payment;

/**
 * Ce qu'un prestataire d'encaissement en ligne affiche hors de ses propres écrans. Une méthode par opération de
 * PartnerUi, que la classe déclarée par le prestataire implémente toutes.
 */
abstract class PartnerProviderUi {

	// L'écran où la structure règle sa connexion
	abstract public static function url(\structure\Structure $eStructure): string;

	// Le rappel montré avec la carte d'une boutique
	abstract public static function getWarning(): string;

	// La marque du prestataire, à côté de son nom ou à sa place
	abstract public static function getLogo(?string $class = NULL): string;

	abstract public static function getName(): string;

	/**
	 * Le bouton qui relie la structure au prestataire, ou la reconnecte. `$register` est le cahier de caisse à relier au
	 * retour de la connexion, 0 sinon.
	 */
	abstract public static function getConnectButton(\structure\Structure $eStructure, string $label, string $class = 'btn btn-primary', int $register = 0): string;

}
?>
