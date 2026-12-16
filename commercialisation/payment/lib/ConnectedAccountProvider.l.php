<?php
namespace payment;

/**
 * Le compte d'une structure sur lequel la plateforme encaisse pour elle, et qu'elle peut faire payer depuis une carte
 * enregistrée chez elle : ce que seul Stripe propose (Stripe Connect). Une méthode par opération de
 * ConnectedAccountLib, que la classe déclarée implémente toutes.
 */
abstract class ConnectedAccountProviderLib {

	// La structure peut recevoir une carte enregistrée sur la plateforme
	abstract public static function isConnectedAccount(\structure\Structure $eStructure): bool;

	// Le nombre d'autres structures dont la connexion porte le même compte que celle de la structure
	abstract public static function countShared(\structure\Structure $eStructure): int;

	// Oublie les connexions lues, avant une lecture qui doit voir la base
	abstract public static function clearCache(): void;

	// La condition SQL qui dit qu'une structure, désignée par `$structure`, a une connexion, même perdue
	abstract public static function getLinkedSql(\Sql $structure): \Sql;

	/**
	 * Ce que la liste des structures de l'admin montre de la connexion de chacune, rendu par `ConnectedAccountUi`.
	 *
	 * @return array<int, string> indexé par structure, sans entrée pour une structure sans connexion
	 */
	abstract public static function getAdminSummary(\Collection $cStructure): array;

	/**
	 * La cause de la perte de la connexion `$id` de la structure, que la notification dira : `ConnectedAccountLib::LOST_*`,
	 * ou NULL si la connexion n'est plus perdue ou n'est plus celle de la structure.
	 */
	abstract public static function getLostStatus(\structure\Structure $eStructure, int $id): ?string;

}
?>
