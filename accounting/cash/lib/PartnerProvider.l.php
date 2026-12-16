<?php
namespace cash;

/**
 * Ce qu'un prestataire dit à cash du compte dont un cahier importe les mouvements. Une méthode par opération que
 * tous les prestataires ont, que la classe déclarée à PartnerLib implémente toutes. Le rapprochement, d'un règlement
 * à une transaction, reste dans cash : le répondant n'écrit qu'à travers TransactionLib.
 */
abstract class PartnerProviderLib {

	// Le compte de la structure qu'un cahier peut relier maintenant, NULL s'il n'y en a pas
	abstract public static function getAccountId(\structure\Structure $eStructure): ?int;

	/**
	 * L'état du compte de la structure, pour l'écran d'un cahier qui n'y est pas relié.
	 *
	 * @return array{state: string, revokedAt: ?string} `state` est une constante ACCOUNT_* de PartnerLib
	 */
	abstract public static function getAccount(\structure\Structure $eStructure): array;

	// Les gardes de la liaison propres au prestataire, en plus de celles de `Register::acceptLinkPartner()`
	abstract public static function acceptLink(Register $eRegister): bool;

	// Relit le compte du cahier et lève NotExpectedAction quand il n'est plus là ou appartient à une autre structure
	abstract public static function checkLinked(Register $eRegister): void;

	/**
	 * Lit le compte du cahier sur la fenêtre, écrit le brut sur l'import, puis importe les mouvements par
	 * `TransactionLib::importFamilies()`.
	 *
	 * @return array le résultat de `importFamilies()`, complété de ce que le prestataire y ajoute
	 */
	abstract public static function import(Register $eRegister, Import $eImport, string $fromDate, string $toDate): array;

	// Le solde du compte à l'instant de l'import, NULL s'il ne fait pas foi
	abstract public static function getBalance(Register $eRegister): ?float;

	/**
	 * Le solde du compte au début de la journée `$date`. PartnerException si le compte ne répond pas.
	 *
	 * @return array{balance: float, isReliable: bool}
	 */
	abstract public static function getBalanceAt(Register $eRegister, string $date): array;

	// La date du premier mouvement du compte depuis `$from`, NULL sans mouvement. PartnerException si le compte ne répond pas.
	abstract public static function getFirstDate(Register $eRegister, string $from): ?string;

	/**
	 * La date de reprise proposée à un cahier jamais ouvert, quand l'utilisateur n'en a pas choisi. `$dateFirst` est
	 * celle de `getFirstDate()`, NULL quand le compte n'a pas de mouvement ou ne répond pas.
	 */
	abstract public static function proposeDate(Register $eRegister, string $dateMinimum, ?string $dateFirst): string;

	/**
	 * Le solde d'ouverture que la liaison écrit, vide quand le cahier en a déjà un, à partir du solde réinterrogé à
	 * `$fromDate`. Lève FailAction quand la liaison se refuse.
	 *
	 * @param array $input le formulaire posté, `$_POST`
	 */
	abstract public static function prepareLink(Register $eRegister, string $fromDate, array $input): Cash;

}
?>
