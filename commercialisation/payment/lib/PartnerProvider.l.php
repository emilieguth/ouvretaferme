<?php
namespace payment;

/**
 * Ce qu'un prestataire d'encaissement en ligne dit à payment de la connexion d'une structure, en booléens : aucune
 * opération ne rend un élément du prestataire. Une méthode par opération que tous les prestataires ont, que la classe
 * déclarée à PartnerLib implémente toutes. Ce qui n'existe que chez un prestataire passe par sa propre façade
 * (`ConnectedAccountLib` pour Stripe, `TerminalLib` pour SumUp).
 */
abstract class PartnerProviderLib {

	// La structure a une connexion, même perdue : elle garde sa place parmi les prestataires et se reconnecte
	abstract public static function isLinked(\structure\Structure $eStructure): bool;

	// La connexion peut encaisser une carte maintenant
	abstract public static function isPayable(\structure\Structure $eStructure): bool;

	/**
	 * `isPayable()` lu pour chaque facture d'une liste par le panneau du lien de paiement : le répondant peut garder sa
	 * réponse pour le processus, et l'oublie par `clearCache()`.
	 */
	abstract public static function isLinkPayable(\structure\Structure $eStructure): bool;

	// Les clients de la structure peuvent recharger leur cagnotte en ligne par cette connexion
	abstract public static function acceptWalletOnline(\structure\Structure $eStructure): bool;

	// Retire la connexion de la structure, s'il y en a une, chez le prestataire puis en base
	abstract public static function deleteByStructure(\structure\Structure $eStructure): void;

	/**
	 * Ouvre la page de paiement d'une vente de boutique, sans rien écrire en base.
	 *
	 * @return array{id: string, url: string} l'identifiant de la page, posé sur le règlement, et son adresse
	 */
	abstract public static function createSaleCheckout(\selling\Sale $eSale, string $successUrl, string $cancelUrl, int $expiresAt, string $type = 'shop'): array;

	// Ferme la page d'un règlement en attente, FALSE si elle a été payée ; PartnerCheckoutUnknownException si le prestataire ne le dit pas
	abstract public static function expireCheckout(Payment $ePayment): bool;

	// Ferme la page d'un règlement qu'on supprime, sans lever pour un refus du prestataire
	abstract public static function closeCheckout(Payment $ePayment): void;

	// L'état de la page d'un règlement, relu sans la fermer : une constante CHECKOUT_* de PaymentOnlineLib, ou NULL
	abstract public static function getCheckoutStatus(Payment $ePayment): ?string;

	/**
	 * Ouvre chez le prestataire la page d'un lien de paiement déjà écrit en base. `id` est NULL chez un prestataire qui
	 * n'ouvre sa page qu'à la visite du client, `url` menant alors à cette visite.
	 *
	 * @return array{id: ?string, url: string}|null
	 */
	abstract public static function createLink(Link $eLink, string $name): ?array;

	// Désactive chez le prestataire la page d'un lien de paiement
	abstract public static function deactivateLink(Link $eLink): void;

	// Le plus petit paiement par carte que le prestataire accepte
	abstract public static function getCardMinimum(): float;

	// L'exception dit que le prestataire refuse la connexion de la structure, qu'il faut alors marquer perdue
	abstract public static function isRefusal(\Throwable $e): bool;

	// Marque perdue la connexion de la structure, après le retour arrière qui a défait la marque posée pendant la requête
	abstract public static function lose(\structure\Structure $eStructure): void;

	/**
	 * Lance `$run`, qui ouvre et ferme sa propre transaction, et marque de nouveau perdue la connexion de la structure
	 * quand `$run` lève après un refus du prestataire, que son retour arrière a défait. Le refus se lit aussi sur une
	 * connexion perdue en silence pendant `$run`, et non sur la seule exception.
	 */
	abstract public static function keepRefusal(\structure\Structure $eStructure, \Closure $run): mixed;

	/**
	 * Relit chez le prestataire la page en attente d'une commande de boutique, et enregistre son paiement s'il a eu lieu
	 * sans que l'avis du prestataire soit arrivé. TRUE si la commande est payée par cette page. Un prestataire dont l'avis
	 * règle seul la commande rend FALSE.
	 */
	abstract public static function settleWaiting(\selling\Sale $eSale): bool;

	/**
	 * Parmi les structures `$cStructure`, celles dont la connexion sert : un compte choisi, que le prestataire n'a pas
	 * retiré.
	 *
	 * @return int[]
	 */
	abstract public static function getLinkedIds(\Collection $cStructure): array;

	/**
	 * La structure est reliée, mais sa connexion doit être refaite pour encaisser par un lien de paiement ou dans la
	 * boutique : le panneau du lien et les réglages de la boutique s'ouvrent pour la proposer.
	 */
	abstract public static function acceptReconnect(\structure\Structure $eStructure): bool;

	// Oublie ce que le répondant garde des connexions des structures pour le processus
	abstract public static function clearCache(): void;

}
?>
