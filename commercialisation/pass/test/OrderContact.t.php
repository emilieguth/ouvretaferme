<?php
namespace pass;

/**
 * Sur la commande de sa souscription (`selling/page/order.p.php`, /commande/{id}), le client écrit à la structure par
 * un e-mail (`PassLib::fillContact()`, `PassUi::getCustomerContact()`) : pour une souscription en boutique, à l'adresse
 * où répond la confirmation de sa commande, celle de la boutique ou à défaut l'adresse légale ; sinon à l'adresse
 * légale, où répondent les e-mails d'échéance et de cagnotte. La commande n'ouvre aucune résiliation au client.
 *
 * Le rendu n'est lu que pour la cible du lien, que l'œil ne voit pas. La phrase et le bouton se jugent dans Chrome.
 *
 * Lancement : dev/test package=pass file=OrderContact
 */
class OrderContactTest extends PassFixtureTest {

	public function testOrderWritesToLegalEmail(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));

		$legalEmail = \structure\Structure::model()->select('legalEmail')->whereId($this->eStructure)->get()['legalEmail'];
		$this->assertDiffer(NULL, $legalEmail, 'témoin : la structure du décor a une adresse légale');

		[$ePassOrder, $html] = $this->renderOrder($ePass);

		$this->assertEquals($legalEmail, $ePassOrder['contactEmail'], 'hors boutique, l\'adresse légale de la structure');
		$this->assertEquals(1, substr_count($html, 'href="mailto:'.encode($legalEmail).'?subject='), 'le bouton écrit à cette adresse');
		$this->assertFalse(str_contains($html, 'doCancel'), 'la commande n\'ouvre aucune résiliation au client');

	}

	// La même lecture que l'adresse de réponse des e-mails de la boutique (`\shop\SaleLib::getStructureEmail()`)
	public function testShopSubscriptionWritesToShop(): void {

		$getEmail = function(\shop\Shop $eShop, string $legalEmail): string {

			$ePass = new Pass();

			PassLib::fillContact($ePass, new \selling\Sale([
				'shop' => $eShop,
				'structure' => new \structure\Structure(['id' => $this->eStructure['id'], 'legalEmail' => $legalEmail]),
			]));

			return $ePass['contactEmail'];

		};

		$this->assertEquals('boutique@example.org', $getEmail(new \shop\Shop(['id' => 1, 'shared' => FALSE, 'email' => 'boutique@example.org']), 'legale@example.org'), 'la boutique a son adresse');
		$this->assertEquals('legale@example.org', $getEmail(new \shop\Shop(['id' => 1, 'shared' => FALSE, 'email' => NULL]), 'legale@example.org'), 'une boutique sans adresse rend l\'adresse légale');
		$this->assertEquals('legale@example.org', $getEmail(new \shop\Shop(['id' => 1, 'shared' => TRUE, 'email' => 'organisatrice@example.org']), 'legale@example.org'), 'l\'adresse d\'une boutique partagée est celle de son organisatrice, pas de la structure');
		$this->assertEquals('legale@example.org', $getEmail(new \shop\Shop(), 'legale@example.org'), 'hors boutique');

	}

	/**
	 * La commande de la souscription, rendue par sa vue pour le client du décor.
	 *
	 * @return array{0: Pass, 1: string}
	 */
	private function renderOrder(Pass $ePass): array {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline($this->getUser());

			[$data, $html] = $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']]);

			return [$data->ePass, $html];

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
?>
