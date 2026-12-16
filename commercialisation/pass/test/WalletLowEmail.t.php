<?php
namespace pass;

/**
 * L'e-mail de cagnotte basse (`PaymentLib::emailWalletLow()`) : il part quand le solde libre ne couvre plus les parts
 * dues et les deux prochaines livraisons, une fois, et un crédit le réarme.
 *
 * Lancement : dev/test package=pass file=WalletLowEmail
 */
class WalletLowEmailTest extends WalletFixtureTest {

	public function testSentOnceThenRearmedByACredit(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());

		// La cagnotte vide ne couvre rien, mais la structure du décor est fermée au package. Le nombre d'envois ne se lit pas
		// ici : la passe parcourt les structures ouvertes de la base, dont les abonnés ne sont pas ceux du décor.
		PaymentLib::emailWalletLow();
		$this->assertEquals(NULL, $this->getEmailedAt($ePass), 'une structure fermée au package n\'envoie rien');

		$this->credit(10.0);
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'le solde couvre les deux prochaines livraisons');

		$this->assertTrue($this->done($ePass, 1));
		$this->assertEquals(5.0, $this->balance());

		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'le solde ne couvre plus les deux prochaines');
		$this->assertDiffer(NULL, $this->getEmailedAt($ePass));

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'une seconde passe ne renvoie rien');

		$this->setClock('2026-12-06 09:00:00');
		$this->credit(1.0);

		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'un crédit qui ne suffit pas réarme l\'e-mail');

		$this->setClock('2026-12-07 09:00:00');
		$this->credit(20.0);

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'un crédit qui suffit le réarme sans qu\'il parte');

	}

	public function testContent(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer());
		$this->credit(3.0);
		$this->assertTrue($this->done($ePass, 1));

		$eDeliveryLast = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 6)->first();
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($eDeliveryLast['id'])), 'décor : la 6e annulée');

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PaymentLib::fillWalletLow($ePass);
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		// Une part due de 5 € et deux livraisons à venir, 15 € pour un solde de 3 €
		$this->assertEquals(12.0, $ePass['walletMissing']);
		$this->assertEquals([TRUE, FALSE, FALSE], array_values($ePass['cDeliveryWallet']->getColumn('walletDue')));
		$this->assertEquals([5.0, 5.0, 5.0], array_values($ePass['cDeliveryWallet']->getColumn('walletAmount')));

		[$title, $text] = MailUi::getWalletLowMail($ePass);

		$this->assertEquals('La cagnotte de votre abonnement Panier du décor', $title);
		$this->assertTrue(str_contains($text, 'Il y manque '.\util\TextUi::money(12.0).'.'), 'ce qui manque');
		$this->assertTrue(str_contains($text, "\n\nIl vous reste 4 livraisons sur 5.\n"), 'ce qui reste à livrer, sans l\'annulée, en paragraphe après la liste');

	}

	public function testNotForSubscriptionOffer(): void {

		$this->setClock(self::TODAY);

		$this->runOpen(fn() => $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL]));

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailWalletLow()), 'témoin : une offre réglée à la souscription n\'en reçoit pas');

	}

	private function getEmailedAt(Pass $ePass): ?string {
		return Pass::model()->select('walletEmailedAt')->whereId($ePass)->get()['walletEmailedAt'];
	}

}
?>
