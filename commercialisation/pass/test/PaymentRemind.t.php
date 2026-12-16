<?php
namespace pass;

/**
 * Les relances d'une échéance passée et non réglée, envoyées par le producteur depuis la fiche (`pass/payment:doRemind`),
 * sur la règle des relances de facture (`Payment::getPendingReminder()`) : la 1re dès le lendemain, la 2e quand le délai
 * des réglages des ventes est passé depuis la 1re, jamais quand ce délai est vide. Chaque relance part une fois.
 *
 * Lancement : dev/test package=pass file=PaymentRemind
 */
class PaymentRemindTest extends PassFixtureTest {

	public function testPendingReminder(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$cPayment = PaymentLib::getByPass($ePass);

		$this->setClock(date('Y-m-d', strtotime($cPayment[2]['dueAt'].' + 1 day')));

		$ePass = $this->getPass($ePass);

		$this->assertEquals(NULL, $ePass['cPayment'][1]->getPendingReminder(), 'réglée, l\'échéance n\'attend rien');
		$this->assertEquals(\selling\Invoice::REMINDER_FIRST, $ePass['cPayment'][2]->getPendingReminder(), 'passée et non réglée, la 1re relance');
		$this->assertEquals(NULL, $ePass['cPayment'][3]->getPendingReminder(), 'à venir, rien');

		// Le jour même, pas encore
		$this->setClock($cPayment[2]['dueAt']);
		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][2]->getPendingReminder(), 'le jour de l\'échéance, pas de relance');

		// Résilié, plus de relance
		$this->setClock(date('Y-m-d', strtotime($cPayment[2]['dueAt'].' + 1 day')));
		// Écrit sans build() : la résiliation n'est pas le sujet du test, seul compte le statut qu'elle laisse
		Pass::model()->update($ePass, ['status' => Pass::CANCELED]);
		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][2]->getPendingReminder(), 'un abonnement résilié n\'est pas relancé');

	}

	public function testRemind(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$dueAt = PaymentLib::getByPass($ePass)[2]['dueAt'];

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 1 day')));

		$ePayment = $this->getPass($ePass)['cPayment'][2];

		// Un compte qui ne gère pas la structure ne relance pas
		$eUserInitial = \user\ConnectionLib::getOnline();

		try {

			\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail('decor.f1.planning@example.org')->get());
			$this->assertFalse($this->eStructure->canManage(), 'prémisse : la personne du planning ne gère pas la structure');

			$action = $this->remind($ePayment);
			$this->assertFalse($action instanceof \ReloadAction, 'la relance est refusée à qui ne gère pas la structure');

		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][2]['remindedAt']);

		// Structure fermée au package : la route n'existe pas
		$this->assertTrue($this->runPage('pass/payment', 'doRemind', 'POST', ['id' => $ePayment['id']]) instanceof \NotExistsAction, 'une structure fermée au package ne relance pas');

		$action = $this->remind($ePayment);
		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals(\Clock::date(), $this->getPass($ePass)['cPayment'][2]['remindedAt'], 'la 1re relance est datée');

		// Un second clic ne renvoie rien
		$this->assertTrue($this->remind($ePayment) instanceof \FailAction, 'la 1re relance ne part qu\'une fois');

		// Délai vide dans les réglages des ventes : pas de 2e relance
		\selling\ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', NULL);

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 60 days')));
		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][2]->getPendingReminder(), 'sans délai, pas de 2e relance');

		// Délai de 15 jours : la 2e relance après lui
		\selling\ConfigurationLib::updateProperty($this->eStructure, 'invoiceSecondReminderDays', 15);

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 15 days')));
		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][2]->getPendingReminder(), 'avant le délai, pas de 2e relance');

		$this->setClock(date('Y-m-d', strtotime($dueAt.' + 16 days')));
		$this->assertEquals(\selling\Invoice::REMINDER_SECOND, $this->getPass($ePass)['cPayment'][2]->getPendingReminder(), 'le délai passé, la 2e relance');

		$this->assertTrue($this->remind($ePayment) instanceof \ReloadAction);
		$this->assertEquals(\Clock::date(), $this->getPass($ePass)['cPayment'][2]['secondRemindedAt'], 'la 2e relance est datée');
		$this->assertTrue($this->remind($ePayment) instanceof \FailAction, 'après la 2e, plus de relance');

		// Réglée entre-temps, plus de relance
		$ePayment3 = $this->getPass($ePass)['cPayment'][3];
		$this->setClock(date('Y-m-d', strtotime($ePayment3['dueAt'].' + 1 day')));
		$this->assertEquals(\selling\Invoice::REMINDER_FIRST, $this->getPass($ePass)['cPayment'][3]->getPendingReminder());

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		\payment\PaymentTransactionLib::addCollection(\selling\SaleLib::getById($ePass['sale']['id']), new \Collection([
			new \payment\Payment([
				'structure' => $this->eStructure,
				'method' => $cMethod->first(),
				'amountIncludingVat' => 20.0,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			])
		]));

		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][3]->getPendingReminder(), 'réglée entre-temps, plus de relance');
		$this->assertTrue($this->remind($ePayment3) instanceof \FailAction, 'le geste est refusé');
		$this->assertTrue($this->remind($ePayment3) instanceof \FailAction, 'une échéance couverte n\'est pas relancée');

	}

	// Le client sans adresse : la relance échoue avec le texte de la relance de facture
	public function testNoEmail(): void {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::COLLECTIVE,
			'name' => 'Sans adresse du décor '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3], \selling\CustomerLib::getById($eCustomer['id']));
		$ePayment = PaymentLib::getByPass($ePass)[1];

		$this->setClock(date('Y-m-d', strtotime($ePayment['dueAt'].' + 1 day')));

		$action = $this->remind($ePayment);

		$this->assertTrue($action instanceof \FailAction, get_class($action));
		$this->assertTrue(str_contains(json_encode(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get()), 'noCustomerEmail'), 'le refus est celui de la relance de facture');
		$this->assertEquals(NULL, $this->getPass($ePass)['cPayment'][1]['remindedAt'], 'rien n\'est réservé');

	}

	private function remind(Payment $ePayment): \Action {
		return $this->runOpen(fn() => $this->runPage('pass/payment', 'doRemind', 'POST', ['id' => $ePayment['id']]));
	}

	private function getPass(Pass $ePass): Pass {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PaymentLib::fill($ePass);

		return $ePass;

	}

}
?>
