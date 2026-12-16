<?php
namespace pass;

/**
 * La carte qu'un client enregistre pour le débit des échéances de son abonnement, chez le prestataire qui la tient :
 * une méthode par opération de PassCardLib, que la classe déclarée implémente toutes. Les verrous et les écritures de
 * l'abonnement et de ses échéances restent dans `pass` (`PassLib`, `PaymentLib`), que le prestataire appelle.
 */
abstract class PassCardProviderLib {

	// La structure n'a pas de connexion qui débite une carte enregistrée, ou le prestataire l'a refusée
	abstract public static function isUnlinked(\structure\Structure $eStructure): bool;

	// Le nom du prestataire, que la structure connaît pour y avoir ouvert son compte
	abstract public static function getName(): string;

	// La structure a relié son compte, mais le prestataire ne l'autorise pas à encaisser
	abstract public static function isChargesPending(\structure\Structure $eStructure): bool;

	// Le secret que le navigateur confirme avec la carte, pour l'abonnement et le client connecté
	abstract public static function createSetup(Pass $ePass, \user\User $eUser): string;

	// L'autorisation `$externalId` est celle de cet abonnement, et la carte y est enregistrée
	abstract public static function readSetup(Pass $ePass, string $externalId): bool;

	// Débite une échéance due avec la carte de l'abonnement, en trois temps, et rend une constante de PassCardLib
	abstract public static function debit(Payment $ePayment): string;

	// Reprend le débit d'une échéance resté en cours, ou cherche et libère la part d'un débit illisible
	abstract public static function resume(Payment $ePayment): string;

	// Retire la carte de l'abonnement chez le prestataire, et dit si c'est fait
	abstract public static function forget(Pass $ePass): bool;

	// Oublie les clients que les cartes ont laissés sans abonnement, chez le prestataire et chez les producteurs
	abstract public static function forgetOrphans(): void;

}
?>
