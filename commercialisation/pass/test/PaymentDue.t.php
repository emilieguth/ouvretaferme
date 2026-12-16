<?php
namespace pass;

/**
 * L'e-mail du jour de l'échéance (`PaymentLib::emailDue()`) : il part le jour même pour une échéance qui n'est pas
 * réglée, une fois, et seulement dans une structure où le package est ouvert. Une échéance réglée, un client sans
 * adresse ou un abonnement résilié n'en reçoivent pas. En dev, l'envoi à une adresse `example.org` ne sort pas
 * (`\main\MailLib`, liste `MailSetting::$devSendOnly`) : il se lit par la date réservée.
 *
 * Lancement : dev/test package=pass file=PaymentDue
 */
class PaymentDueTest extends PassFixtureTest {

	public function testDue(): void {

		$eOffer = $this->createOffer();

		$ePass = $this->subscribe($eOffer, ['payments' => 3]);
		$ePassPaid = $this->subscribe($eOffer, ['payments' => 3] + $this->getPaid(\Clock::date()), $this->getCustomerOther());

		$cPayment = PaymentLib::getByPass($ePass);
		$dueAt = $cPayment->first()['dueAt'];

		$this->setClock($dueAt.' 08:00:00');

		// La liste des structures ouvertes est la garde : vide, rien ne part
		$structures = PassSetting::$structures;

		try {
			PassSetting::$structures = [];
			$this->assertEquals(0, PaymentLib::emailDue(), 'une structure fermée au package n\'envoie rien');
		} finally {
			PassSetting::$structures = $structures;
		}

		$this->assertEquals(1, $this->runOpen(fn() => PaymentLib::emailDue()), 'la 1re échéance non réglée reçoit son e-mail');

		$this->assertDiffer(NULL, $this->getPayment($ePass, 1)['emailedAt']);
		$this->assertEquals(NULL, $this->getPayment($ePass, 2)['emailedAt'], 'l\'échéance suivante attend son jour');
		$this->assertEquals(NULL, $this->getPayment($ePassPaid, 1)['emailedAt'], 'une échéance réglée n\'en reçoit pas');

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'une seconde passe ne renvoie rien');

		// Le lendemain, l'e-mail du jour n'est pas rattrapé
		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')).' 08:00:00');

		// Écrit sans build() : `emailedAt` n'est posé que par la tâche, le test défait sa réservation pour le jour suivant
		Payment::model()->update($this->getPayment($ePass, 1), ['emailedAt' => NULL]);
		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()), 'une passe manquée ne se rattrape pas');

	}

	public function testSkipped(): void {

		$eOffer = $this->createOffer();

		$ePassCanceled = $this->subscribe($eOffer, ['payments' => 3]);
		// Écrit sans build() : la résiliation n'est pas le sujet du test, seul compte le statut qu'elle laisse
		Pass::model()->update($ePassCanceled, ['status' => Pass::CANCELED]);

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::COLLECTIVE,
			'name' => 'Sans adresse du décor '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		$ePassNoEmail = $this->subscribe($eOffer, ['payments' => 3], \selling\CustomerLib::getById($eCustomer['id']));

		$this->setClock(PaymentLib::getByPass($ePassNoEmail)->first()['dueAt'].' 08:00:00');

		$this->assertEquals(0, $this->runOpen(fn() => PaymentLib::emailDue()));
		$this->assertEquals(NULL, $this->getPayment($ePassCanceled, 1)['emailedAt'], 'un abonnement résilié n\'en reçoit pas');
		$this->assertEquals(NULL, $this->getPayment($ePassNoEmail, 1)['emailedAt'], 'un client sans adresse n\'en reçoit pas, sans réserver la date');

	}

	public function testContent(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());

		$this->setClock(PaymentLib::getByPass($ePass)->find(fn(Payment $e) => $e['position'] === 2)->first()['dueAt']);

		PaymentLib::fill($ePass);
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		$ePayment = $ePass['cPayment'][2];

		[$title, $text, $html] = MailUi::getDueMail($ePass, $ePayment);

		$this->assertEquals('Échéance de votre abonnement Panier du décor', $title);
		$this->assertTrue(str_contains($text, 'La 2e échéance de votre abonnement Panier du décor tombe aujourd\'hui, '.PassUi::getDate($ePayment['dueAt']).'. Son montant est de '.\util\TextUi::money(10.0).'.'));
		$this->assertTrue(str_contains($text, '1re échéance, '.PassUi::getDate($ePass['cPayment'][1]['dueAt']).' : '.\util\TextUi::money(10.0).' payés'));
		$this->assertTrue(str_contains($text, '2e échéance, aujourd\'hui : '.\util\TextUi::money(10.0).' à régler'));
		$this->assertTrue(str_contains($html, 'Vos échéances'));
		$this->assertTrue(str_contains($text, \util\TextUi::money(10.0)."\n\nIl vous reste 6 livraisons sur 6.\n\nCordialement,"), 'ce qui reste à livrer, en paragraphe entre la liste et la signature');

		[$title, $text] = MailUi::getReminderMail($ePass, $ePayment, \selling\Invoice::REMINDER_FIRST);

		$this->assertEquals('Relance de paiement pour votre abonnement Panier du décor', $title);
		$this->assertTrue(str_contains($text, 'pour la 2e échéance de votre abonnement Panier du décor, d\'un montant de '.\util\TextUi::money(10.0).'.'));

		$ePayment['remindedAt'] = \Clock::date();

		[$title, $text] = MailUi::getReminderMail($ePass, $ePayment, \selling\Invoice::REMINDER_SECOND);

		$this->assertEquals('Deuxième relance pour votre abonnement Panier du décor', $title);
		$this->assertTrue(str_contains($text, 'Nous vous avons envoyé une relance le '.\util\DateUi::textual(\Clock::date()).' pour la 2e échéance'));

	}

	// Le nom de l'offre écrit par le producteur est encodé dans l'e-mail
	public function testEncoded(): void {

		$ePass = $this->subscribe($this->createOffer(['name' => 'Panier <b>"bio"</b>']), ['payments' => 3]);
		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());

		PaymentLib::fill($ePass);
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		[, , $html] = MailUi::getDueMail($ePass, $ePass['cPayment'][1]);

		$this->assertFalse(str_contains($html, '<b>"bio"</b>'));
		$this->assertTrue(str_contains($html, '&lt;b&gt;'));

	}

	// Ce qui reste à livrer suit les livraisons faites, au singulier pour la dernière, et se tait quand il ne reste rien
	public function testContentLeft(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$cDelivery = $this->getDeliveries($ePass);

		$this->setClock(PaymentLib::getByPass($ePass)->find(fn(Payment $e) => $e['position'] === 2)->first()['dueAt']);

		// `DeliveryLib::done()` ne juge pas la date, la route le fait
		foreach([1, 2, 3, 4, 5] as $position) {
			$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === $position)->first()), 'décor : la livraison '.$position.' faite');
		}

		$this->assertTrue(str_contains($this->getDueText($ePass), "\n\nIl vous reste 1 livraison sur 6.\n\n"), 'une seule livraison à faire');

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 6)->first()), 'décor : la 6e faite');

		$text = $this->getDueText($ePass);

		$this->assertFalse(str_contains($text, 'reste'), 'plus rien à livrer, rien ne le dit');
		$this->assertTrue(str_contains($text, \util\TextUi::money(10.0)."\n\nCordialement,"), 'la signature suit la liste');

	}

	private function getDueText(Pass $ePass): string {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());

		PaymentLib::fill($ePass);
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		return MailUi::getDueMail($ePass, $ePass['cPayment'][2])[1];

	}

	private function getPayment(Pass $ePass, int $position): Payment {

		return Payment::model()
			->select(Payment::getSelection())
			->wherePass($ePass)
			->wherePosition($position)
			->get();

	}

}
?>
