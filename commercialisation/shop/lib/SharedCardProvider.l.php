<?php
namespace shop;

/**
 * La carte d'une commande de boutique collective chez le prestataire qui la tient : une méthode par opération de
 * SharedCardLib, que la classe déclarée implémente toutes. Une erreur du prestataire sort en `payment\PartnerException`,
 * avec son code.
 */
abstract class SharedCardProviderLib {

	// La plateforme sait saisir une carte chez le prestataire
	abstract public static function isOffered(): bool;

	// Le montant sous lequel le prestataire refuse une part
	abstract public static function getCardMinimum(): float;

	// Le secret que le navigateur confirme avec la carte, pour le total de la commande
	abstract public static function createSetup(\selling\Sale $eSaleShared, \Collection $cSale): string;

	// Prélève la commande avec la carte enregistrée, comme le décrit SharedCardLib::charge()
	abstract public static function charge(Shop $eShop, Date $eDate, \selling\Sale $eSaleShared, string $setupId): array;

	// L'issue d'une tentative, une constante de SharedCardLib, sous le verrou de la commande
	abstract public static function conclude(\Collection $cPayment, bool $close): string;

	// L'état de chaque part défaite, une constante PART_* de SharedCardLib, ou NULL quand une part ne se lit pas encore
	abstract public static function unwind(\Collection $cPayment, bool $final): ?array;

	// Ce que le prestataire a débité sur une part
	abstract public static function getAmountReceived(\payment\Payment $ePayment): float;

	// Ce que chaque structure peut recevoir, une constante SHARE_* de SharedCardLib indexée par l'id de la structure
	abstract public static function getShareStates(\Collection $cStructure): array;

	// Les connexions des producteurs de la commande, lues hors transaction
	abstract public static function readConnections(\selling\Sale $eSaleShared): \Collection;

	// Récrit, après un retour arrière, la perte d'une connexion que le prestataire a refusée pendant la transaction
	abstract public static function markLost(\Collection $connections): void;

	// Le producteur n'a plus de connexion, ou le prestataire l'a refusée
	abstract public static function isUnlinked(\structure\Structure $eStructure): bool;

	// Oublie les clients que la carte a laissés chez les producteurs
	abstract public static function forgetOrphans(): void;

}
?>
