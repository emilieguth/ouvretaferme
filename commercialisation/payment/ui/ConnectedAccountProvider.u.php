<?php
namespace payment;

/**
 * Ce que le prestataire du compte connecté affiche hors de ses propres écrans. Une méthode par opération de
 * ConnectedAccountUi, que la classe déclarée implémente toutes.
 */
abstract class ConnectedAccountProviderUi {

	// La connexion d'une structure dans la liste de l'admin, d'après ce qu'en dit `ConnectedAccountProviderLib::getAdminSummary()`
	abstract public static function getAdminUsage(string $summary): string;

}
?>
