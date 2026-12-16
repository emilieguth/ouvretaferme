<?php
namespace payment;

/**
 * Ce que le prestataire du remboursement en ligne affiche sur les écrans d'une vente. Une méthode par opération de
 * OnlineRefundUi, que la classe déclarée implémente toutes. Les adresses des gestes sont celles des pages du
 * prestataire : seul lui les écrit.
 */
abstract class OnlineRefundProviderUi {

	// Le bouton « Rembourser » d'un avoir, à côté de son règlement, d'après `OnlineRefundLib::getRefundable()`
	abstract public static function getButton(\selling\Sale $eSale, Payment $ePayment): string;

	// L'invitation à reconnecter le compte qui n'a pas le droit de rembourser, à la place du bouton
	abstract public static function getReconnect(Payment $ePayment): string;

	// L'entrée « Rembourser » du menu d'une vente que `Sale::acceptRefund()` admet
	abstract public static function getMenuItem(\selling\Sale $eSale): string;

	/**
	 * Le badge de la case de règlement : remboursé, contesté, informations demandées. Sans `$alert`, pour un élément
	 * qui ne reçoit pas d'avoir, il dit le remboursement sans réclamer l'avoir.
	 */
	abstract public static function getBadge(\selling\Sale|\selling\Invoice $e, bool $alert): string;

	// Les cartes de la fiche d'une vente : ce qui reste à faire après un remboursement ou une contestation
	abstract public static function getCardsBySale(\selling\Sale $eSale): string;

	// Les mêmes cartes sur la fiche d'une facture
	abstract public static function getCardsByInvoice(\selling\Invoice $eInvoice): string;

	// Les cartes du panneau des règlements, qui n'y reprend que ce qui attend un avoir
	abstract public static function getCreditNoteCards(\selling\Sale|\selling\Invoice $eElement): string;

	// L'en-tête du panneau « Créer un avoir » ouvert depuis une carte, sur le règlement que l'avoir constate
	abstract public static function getCreditNoteInformation(Payment $ePayment): string;

}
?>
