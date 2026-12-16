<?php
namespace cash;

/**
 * Ce qu'un prestataire du registre de cash (`PartnerLib`) affiche sur les écrans des cahiers de caisse. Une méthode par
 * opération de PartnerUi, que la classe déclarée par le prestataire implémente toutes.
 *
 * L'état du compte arrive préparé par la page sur le cahier (`partnerAccount`, de `PartnerLib::getAccount()`), avec
 * les droits du geste (`acceptLinkPartner`, `canLinkPartner`, `canConnectPartner`) et le cahier qui tient déjà le
 * mode (`eRegisterPartnerOther`).
 */
abstract class PartnerProviderUi {

	abstract public static function getLogo(?string $class = NULL): string;

	abstract public static function getName(): string;

	// La carte de synchronisation d'un cahier dont le mode lit le compte et qui n'y est pas relié
	abstract public static function getUnlinked(Register $eRegister): string;

	// L'adresse où reconnecter le compte qui a retiré l'accès, NULL quand le prestataire n'en offre pas
	abstract public static function urlReconnect(Register $eRegister): ?string;

	// L'incitation à relier un cahier qui n'y est pas encore
	abstract public static function getStart(Register $eRegister): string;

	// Ce que le dernier import signale en plus de son résultat, sous la carte de synchronisation
	abstract public static function getImportWarnings(array $result): string;

	/**
	 * Le panneau de liaison, préparé par `register:link`.
	 *
	 * @param array $link dateMinimum, dateLastValid, dateFirst, isOpen, fromDate, balance, amountInitial,
	 * balanceRegister, hasBalanceGap, acceptBalance, isLinkable
	 */
	abstract public static function link(Register $eRegister, array $link): \Panel;

}
?>
