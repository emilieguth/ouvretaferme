<?php
namespace payment;

/**
 * Le contrat des écrans d'un prestataire de TPE, rendu par `TerminalUi`. Chaque méthode lit ce que
 * `TerminalProviderLib` a posé sur la pièce sous les clés du prestataire.
 */
abstract class TerminalProviderUi {

	/**
	 * Le nom du prestataire, tel que la caisse le dit au vendeur quand c'est lui qui ne répond pas.
	 */
	abstract public function getName(): string;

	/**
	 * Les minutes au bout desquelles une carte dont le prestataire n'a rien dit cesse de retenir le poste.
	 */
	abstract public function getReaderTimeout(): int;

	abstract public function getBadge(\selling\Sale|\selling\Invoice $eElement): string;

	abstract public function getReader(\selling\Sale|\selling\Invoice $eElement, string $origin): string;

	abstract public function getSendItems(\selling\Sale $eSale, string $origin): string;

	abstract public function getSendDisc(\selling\Invoice $eInvoice, string $origin): string;

	abstract public function getPaymentReader(\selling\Sale|\selling\Invoice $eElement, Payment $ePayment, string $origin, bool $isRefundShown): string;

	abstract public function getPreparation(\selling\Sale $eSale): string;

	/**
	 * La marque d'une vente que le pointage a trouvée dans le compte du prestataire.
	 */
	abstract public function getFound(): string;

	/**
	 * La section du pointage du panneau de clôture, sur le modèle de `TerminalProviderLib::pointForClosing()`.
	 */
	abstract public function getClosing(\selling\Sale $eSaleMarket, array $closing, bool $canConnect): string;

	abstract public function getPromotion(\structure\Structure $eStructure, array $promotion, string $origin): string;

	/**
	 * L'offre du TPE dite sous le mode de règlement de sa carte, sur le modèle de `TerminalProviderLib::getMethodOffer()`.
	 */
	abstract public function getMethodOffer(\structure\Structure $eStructure, array $offer): string;

	/**
	 * Les gestes du gérant sur une carte à vérifier, rendue par `TerminalProviderLib::getCardsUnpaid()`.
	 */
	abstract public function getCardActions(array $card): string;

	/**
	 * Le TPE qui a payé le règlement, lu par `TerminalProviderLib::selectCheckout()`.
	 */
	abstract public function getPaid(Payment $ePayment): string;

	/**
	 * L'envoi au TPE du panneau de crédit d'une cagnotte, à la place de l'enregistrement, sur ce que
	 * `TerminalProviderLib::applyToWallet()` a posé sur le crédit. `$isShown` dit si le moyen choisi part au TPE.
	 */
	abstract public function getWalletFields(\util\FormUi $form, Wallet $eWallet, bool $isShown): string;

	/**
	 * L'envoi que suit le panneau de crédit d'une cagnotte : à la place de ses champs tant qu'il attend la carte
	 * (`isReaderSent`) ou une fois payé (`isReaderPaid`), au-dessus d'eux sinon.
	 */
	abstract public function getWalletCheckout(\util\FormUi $form, Wallet $eWallet): string;

}
?>
