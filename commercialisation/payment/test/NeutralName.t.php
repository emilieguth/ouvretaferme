<?php
namespace payment;

/**
 * Les noms que le code ouvert de payment porte sans nommer le prestataire de paiement en ligne : la clé d'une
 * demande de remboursement par carte et les clés d'alerte de la configuration et du lien de paiement. Ils ont
 * remplacé des noms en `Stripe`, pour que le code ouvert tienne quand Stripe part dans son connecteur.
 *
 * Les règlements d'avoir déjà en base portent `Payment::REFUND_KEY_PREFIX` au début de `onlineCheckoutId`, et la
 * vente, la caisse et les remboursements les retrouvent par cette valeur : elle ne change pas à l'octet près. Aucun
 * accès à la base.
 *
 * Lancement : dev/test package=payment file=NeutralName
 */
class NeutralNameTest extends \Test {

	public function testRefundKeyPrefix(): void {

		$this->assertEquals('otf-credit-note-', Payment::REFUND_KEY_PREFIX, 'la valeur que portent les demandes en base');

	}

	public function testAlertKeys(): void {

		$this->assertTrue(AlertUi::getError('Link::disabled') !== NULL, 'le lien de paiement refusé a son message');
		$this->assertTrue(AlertUi::getError('Configuration::demo.write') !== NULL, 'la configuration refusée en démo a son message');

	}

}
?>
