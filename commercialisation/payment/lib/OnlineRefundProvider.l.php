<?php
namespace payment;

/**
 * Le remboursement d'une vente par la carte qui l'a payée en ligne, et la contestation de ce paiement par la banque du
 * client : ce que seul Stripe propose. Une méthode par opération de OnlineRefundLib, que la classe déclarée implémente
 * toutes.
 */
abstract class OnlineRefundProviderLib {

	// Le règlement d'origine que le bouton « Rembourser » d'un avoir viserait, ou un règlement vide
	abstract public static function getRefundable(\selling\Sale $eSale): Payment;

	// Le règlement par carte d'une vente que le prestataire peut encore rembourser, ou un règlement vide
	abstract public static function getRefundableSale(\selling\Sale $eSale): Payment;

	// Ce que le prestataire peut encore rendre sur un règlement rendu par `getRefundableSale()`
	abstract public static function getRemaining(Payment $ePayment): float;

	// Le bouton « Rembourser » est proposé sur l'avoir
	abstract public static function isOffered(\selling\Sale $eSale): bool;

	// Juge sous verrou la création de l'avoir qu'on rembourse depuis la vente, première instruction de sa transaction
	abstract public static function lockRefund(\selling\Sale $eSaleOrigin, Payment $ePaymentOrigin): bool;

	// Pose la demande de remboursement sur l'avoir créé, avant tout appel au prestataire
	abstract public static function claim(\selling\Sale $eSale, string $key): Payment;

	// Le règlement d'une vente que le prestataire a remboursé ou perdu sans avoir, avec ce qu'il reste à constater (`owed`)
	abstract public static function getPaymentForCreditNote(\selling\Sale $eSale, int $paymentId): Payment;

	// Le règlement de l'avoir qui constate un remboursement déjà sorti chez le prestataire
	abstract public static function createRefunded(\selling\Sale $eSale, Payment $ePaymentOrigin): void;

	// Oublie ce que le prestataire tient d'un règlement qu'on supprime
	abstract public static function deleteByPayment(Payment $ePayment): void;

	/**
	 * Ce que le prestataire a rendu ou perdu sur chaque règlement de la vente ou de la facture.
	 *
	 * @return array<int, array> indexé par règlement, avec au moins `owed`
	 */
	abstract public static function getOwedByElement(\selling\Sale|\selling\Invoice $e): array;

	// La banque du client a repris le paiement, et la contestation est perdue
	abstract public static function isDisputeLost(Payment $ePayment): bool;

	/**
	 * Ce qu'une lecture des règlements ajoute à sa sélection pour que les opérations qui suivent lisent la charge du
	 * prestataire, sous la clé `eOnlineCharge`.
	 *
	 * @return array<string, mixed>
	 */
	abstract public static function selectCharge(): array;

	// Le règlement porte une charge du prestataire, lue par `selectCharge()`
	abstract public static function hasCharge(Payment $ePayment): bool;

	/**
	 * Ce que le prestataire a rendu sur le règlement, ou NULL s'il n'a rien rendu : la part du règlement (`refunded`),
	 * le jour du remboursement (`refundedAt`) et `fully` quand la charge entière est rendue.
	 */
	abstract public static function getRefunded(Payment $ePayment): ?array;

	// Le jour où l'avoir d'un remboursement ou d'une contestation perdue prend date, ou NULL sans charge
	abstract public static function getCreditNoteDate(Payment $ePayment): ?string;

	/**
	 * Ce que le prestataire a rendu ou perdu sur les règlements de chaque vente, lus en base par leur vente.
	 *
	 * @return array<int, array> indexé par vente, avec `lost`, `lostAt` et `disputeLost`, sans les ventes qui n'ont rien perdu
	 */
	abstract public static function getLostBySales(\Collection $cSale): array;

}
?>
