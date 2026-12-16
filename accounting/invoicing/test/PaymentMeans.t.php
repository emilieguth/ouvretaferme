<?php
namespace invoicing;

/**
 * Traduction du moyen de paiement (BT-81) en mode de règlement du produit.
 *
 * La table InvoicingSetting::PAYMENT_MEANS_METHODS est écrite à la main depuis la codelist UNTDID 4461
 * (XP Z12-012, annexe A). Ce test vérifie qu'elle ne désigne que des modes que le produit connaît :
 * un fqn inventé ne se verrait qu'en production, où la recherche du mode ne rendrait jamais rien et
 * où aucun paiement ne serait créé, sans erreur ni trace.
 *
 * Lancement : dev/test package=invoicing file=PaymentMeans
 */
class PaymentMeansTest extends \Test {

	/** Les fqn visés existent-ils tous dans le référentiel des modes de règlement ? */
	public function testEveryMappedMethodExists(): void {

		$fqnKnown = [
			\payment\MethodLib::CARD,
			\payment\MethodLib::ONLINE_CARD,
			\payment\MethodLib::CASH,
			\payment\MethodLib::CHECK,
			\payment\MethodLib::TRANSFER,
			\payment\MethodLib::DIRECT_DEBIT,
			\payment\MethodLib::BILL_EXCHANGE,
			\payment\MethodLib::WALLET,
		];

		foreach(InvoicingSetting::PAYMENT_MEANS_METHODS as $code => $fqn) {
			$this->assertTrue(in_array($fqn, $fqnKnown, TRUE), 'BT-81 '.$code.' vise le mode '.$fqn);
		}

	}

	/**
	 * La cagnotte n'est pas un moyen de paiement de la norme : la viser depuis un code UNTDID
	 * créerait un mouvement de cagnotte (PaymentLib::writeWallet()) sur une facture d'achat.
	 */
	public function testWalletIsNeverMapped(): void {

		$this->assertFalse(
			in_array(\payment\MethodLib::WALLET, InvoicingSetting::PAYMENT_MEANS_METHODS, TRUE),
			'aucun code BT-81 ne vise la cagnotte'
		);

	}

	/** Les trois codes rencontrés dans le parc, pour que leur traduction ne se perde pas. */
	public function testKnownCodesFromRealInvoices(): void {

		$this->assertEquals(\payment\MethodLib::TRANSFER, InvoicingSetting::PAYMENT_MEANS_METHODS['30'] ?? NULL, '30 : virement');
		$this->assertEquals(\payment\MethodLib::TRANSFER, InvoicingSetting::PAYMENT_MEANS_METHODS['58'] ?? NULL, '58 : virement SEPA');
		$this->assertEquals(\payment\MethodLib::CHECK, InvoicingSetting::PAYMENT_MEANS_METHODS['20'] ?? NULL, '20 : chèque');

	}

	/**
	 * L'émission écrit le premier code de la table qui désigne le mode
	 * (invoicing\UblBuilderLib::getPaymentMeansCode()) : déplacer une ligne changerait le moyen de
	 * paiement de toutes les factures émises, sans qu'aucune erreur ne le dise. L'effet de commerce n'est
	 * pas émis (60 billet à ordre, 70 lettre de change, que le mode ne distingue pas) : son ordre ne
	 * compte que pour la réception.
	 */
	public function testEmittedCodeByMethod(): void {

		$expected = [
			\payment\MethodLib::CASH => '10',
			\payment\MethodLib::CHECK => '20',
			\payment\MethodLib::TRANSFER => '30',
			\payment\MethodLib::CARD => '48',
			\payment\MethodLib::DIRECT_DEBIT => '49',
			\payment\MethodLib::ONLINE_CARD => '68',
		];

		foreach($expected as $fqn => $code) {
			$this->assertEquals($code, (string)array_search($fqn, InvoicingSetting::PAYMENT_MEANS_METHODS, TRUE), $fqn.' émis en '.$code);
		}

	}

	/**
	 * À la réception, le paiement en ligne (68) est une carte bancaire : le vendeur voit Stripe, l'acheteur
	 * est débité sur sa carte de la facture seule (décision du 26/11/2026). Les autres codes gardent le mode
	 * de la table.
	 */
	public function testReceivedOnlinePaymentIsACard(): void {

		foreach(['68' => \payment\MethodLib::CARD, '48' => \payment\MethodLib::CARD, '30' => \payment\MethodLib::TRANSFER] as $code => $fqn) {

			$eInvoicing = new Invoicing(['raw' => ['payment_instructions' => ['payment_means_type_code' => (string)$code]]]);

			$this->assertEquals($fqn, $eInvoicing->getPaymentMeansMethod(), 'BT-81 '.$code.' reçu : '.$fqn);

		}

	}

	/**
	 * Un code sans équivalent ne doit pas être traduit : la facture est alors réglée sans que l'on
	 * sache comment, et le paiement se saisit au rapprochement bancaire.
	 */
	public function testUnmappableCodesStayOut(): void {

		foreach(['1', '57', '97'] as $code) {
			$this->assertFalse(isset(InvoicingSetting::PAYMENT_MEANS_METHODS[$code]), 'BT-81 '.$code.' reste sans équivalent');
		}

	}

}
?>
