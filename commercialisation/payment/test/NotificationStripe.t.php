<?php
namespace payment;

/**
 * La perte de la connexion Stripe n'est un type de notification que là où un fournisseur Stripe est branché.
 * Sans lui, rien n'émet le type et son clic ne mènerait nulle part : le type ne se déclare pas, et le centre
 * de notifications ne le connaît pas.
 *
 * Le registre des prestataires est mémoïsé pour le processus : chaque cas le pose, puis le remet à NULL pour
 * que le suivant le relise.
 *
 * Lancement : dev/test package=payment file=NotificationStripe
 */
class NotificationStripeTest extends \Test {

	public function tearDown(): void {

		new \ReflectionProperty(PartnerLib::class, 'partners')->setValue(NULL, NULL);

		parent::tearDown();

	}

	public function testWithoutProviderTheTypeIsNotDeclared(): void {

		new \ReflectionProperty(PartnerLib::class, 'partners')->setValue(NULL, []);

		$this->assertFalse(array_key_exists(NotificationLib::STRIPE, NotificationLib::getTypes()), 'sans fournisseur Stripe, payment ne déclare pas le type');
		$this->assertFalse(array_key_exists(NotificationLib::STRIPE, \notification\NotificationLib::getTypes()), 'sans fournisseur Stripe, le centre de notifications ne connaît pas le type');
		$this->assertTrue(array_key_exists(NotificationLib::SALE, NotificationLib::getTypes()), 'les règlements par lien restent déclarés sans fournisseur');

	}

	/**
	 * Le fournisseur se déclare depuis `connector/stripe` : présent sur cette installation, le type l'est aussi.
	 */
	public function testTheTypeFollowsTheInstalledProvider(): void {

		new \ReflectionProperty(PartnerLib::class, 'partners')->setValue(NULL, NULL);

		$this->assertEquals(
			\Package::exists('stripe'),
			array_key_exists(NotificationLib::STRIPE, NotificationLib::getTypes()),
			'le type payment-stripe est déclaré si et seulement si le package stripe est installé'
		);

	}

}
?>
