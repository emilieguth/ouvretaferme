<?php
namespace amap;

/**
 * La reprise des rythmes de facture retirés et des échéances sur facture
 * (`commercialisation/amap/migration/2026-11-26-amap-facture-reprise.php`).
 *
 * Le modèle ne déclare plus les anciens rythmes (refonte-L3), mais la reprise reste vivante : dès
 * qu'une souscription sur facture porte une échéance, quel que soit son rythme, `check()` redevient
 * faux et `data/upgrade` rejoue `run()` sous le code du moment.
 *
 * Ce qui s'y prouve :
 * 1. sur un contrat sur facture au mois ou à chaque livraison, les échéances sont retirées et le
 *    contrat n'est pas réécrit ;
 * 2. une échéance réglée d'une souscription sur facture fait refuser la reprise avant toute
 *    écriture, et la reprise voit son contrat ;
 * 3. la garde d'arrivée lève sur une échéance d'une autre souscription qui a changé ;
 * 4. le compte que l'étape 1 du `.md` imprime avant l'accord (`getLoss()`, `describe()`) dit sans retour
 *    les échéances passées, celles d'une souscription résiliée et celles des deux souscriptions d'un
 *    changement de formule, par AMAP, jamais celles d'une souscription hors facture, et compte à part
 *    une échéance réglée.
 *
 * La reprise se joue sur le contrat du cas seul (`recover()`), dans la transaction de la méthode : la
 * dev porte d'autres contrats à reprendre, que `check()` compte.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis. Les souscriptions sont signées à la
 * distribution, qui pose leur échéance du jour de la signature, puis le contrat reçoit en direct le
 * mode sur facture, sous lequel le produit ne pose plus d'échéance.
 *
 * Lancement : dev/test package=amap file=InvoiceRecovery
 */
class InvoiceRecoveryTest extends SubscriptionFixtureTest {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-26-amap-facture-reprise.php';

	public function testTheInstallmentsOfAMonthlyContractOnInvoiceAreRemoved(): void {
		$this->assertInstallmentsRemoved(Contract::MONTHLY);
	}

	public function testTheInstallmentsOfAContractByDeliveryOnInvoiceAreRemoved(): void {
		$this->assertInstallmentsRemoved(Contract::BY_DELIVERY);
	}

	/**
	 * Agathe suit un contrat sur facture à `$invoicing`, un rythme qui reste : seules ses échéances,
	 * posées avant la refonte, sont retirées, et le contrat garde son rythme.
	 */
	private function assertInstallmentsRemoved(string $invoicing): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[$eContract, $subscriptions] = $this->saleScene(['Agathe']);

		// Écrit en direct, sans `build()` ni `ContractLib::update()`, qui refait les échéances des
		// souscriptions quand le mode change : le décor veut celles qu'une signature posait sur facture
		// avant la refonte.
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => $invoicing]);

		$removed = $this->payments($subscriptions['Agathe'])->count();

		$this->assertTrue($removed > 0, 'témoin : Agathe n\'a aucune échéance, le test ne prouve rien');
		$this->assertTrue($script->getContracts()->offsetExists($eContract['id']), 'la reprise ne voit pas le contrat d\'une échéance sur facture');

		$report = $script->recover($this->only($eContract));

		$this->assertEquals([Contract::INVOICE, $invoicing], $this->contractRead($eContract), 'le contrat est réécrit');
		$this->assertEquals(0, $this->payments($subscriptions['Agathe'])->count(), 'les échéances d\'Agathe, sur facture, restent');
		$this->assertEquals(['contracts' => 0, 'derogations' => 0, 'payments' => $removed], $report, 'la reprise ne dit pas ce qu\'elle a fait');
		$this->assertFalse($script->getContracts()->offsetExists($eContract['id']), 'repris, le contrat reste à reprendre');

	}

	public function testAPaidPaymentOnInvoiceIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[$eContract, $subscriptions] = $this->saleScene(['Agathe']);

		// Écrits en direct : le décor veut une échéance réglée d'une souscription sur facture, que le
		// produit ne pose plus et ne laisse plus noter (`SubscriptionPayment::acceptPay()`).
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);
		SubscriptionPayment::model()->update($this->payments($subscriptions['Agathe'])->first(), ['paidAt' => \Clock::datetime()]);

		$this->assertTrue($script->getContracts()->offsetExists($eContract['id']), 'la reprise ne voit pas le contrat d\'une échéance réglée sur facture');

		$before = $this->snapshot($subscriptions);

		$this->assertEquals('1 paid installments of subscriptions on invoice, nothing is written', $this->raised(fn() => $script->recover($this->only($eContract))), 'la reprise ne refuse pas l\'échéance réglée');
		$this->assertEquals([Contract::INVOICE, Contract::MONTHLY], $this->contractRead($eContract), 'refusée, la reprise écrit le contrat');
		$this->assertEquals($before, $this->snapshot($subscriptions), 'refusée, la reprise retire une échéance');

	}

	/**
	 * Agathe suit le contrat sur facture, Bruno aussi, résilié, Denis et Emma aussi, l'ancienne et la
	 * nouvelle souscription d'un changement de formule, et Chloé déroge à l'échéancier : le compte que
	 * l'étape 1 du `.md` imprime avant l'accord (`describe()`) dit les échéances de Bruno, de Denis et
	 * d'Emma sans retour dès aujourd'hui, celles d'Agathe une fois leur date passée, jamais celles de
	 * Chloé, et une échéance réglée à part.
	 */
	public function testTheLossCountsInstallmentsWithoutReturn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[$eContract, $subscriptions, $cDistribution] = $this->saleScene(['Agathe', 'Bruno', 'Chloé', 'Denis', 'Emma']);

		// Écrits en direct, pour la raison de `assertInstallmentsRemoved()`. Bruno est résilié sans passer
		// par la résiliation, dont la borne le décor ne veut pas : il garde l'échéance de sa signature,
		// comme une souscription résiliée avant la refonte. Le changement de formule de Denis vers Emma
		// est posé accepté sans la demande ni la signature, dont le décor ne veut que le lien entre les
		// deux souscriptions.
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);
		Subscription::model()->update($subscriptions['Bruno'], ['status' => Subscription::CANCELED]);
		Subscription::model()->update($subscriptions['Chloé'], ['paymentMode' => Subscription::SCHEDULE]);
		$eSubscriptionRequest = new SubscriptionRequest([
			'subscription' => $subscriptions['Denis'],
			'type' => SubscriptionRequest::CHANGE,
			'status' => SubscriptionRequest::ACCEPTED,
			'distribution' => $this->nth($cDistribution, 1),
			'subscriptionNew' => $subscriptions['Emma']
		]);

		SubscriptionRequest::model()->insert($eSubscriptionRequest);

		$agathe = $this->payments($subscriptions['Agathe']);
		$bruno = $this->payments($subscriptions['Bruno'])->count();
		$formula = $this->payments($subscriptions['Denis'])->count() + $this->payments($subscriptions['Emma'])->count();

		$this->assertTrue($agathe->notEmpty() and $bruno > 0 and $this->payments($subscriptions['Chloé'])->notEmpty(), 'témoin : une souscription n\'a aucune échéance, le test ne prouve rien');
		$this->assertTrue($this->payments($subscriptions['Denis'])->notEmpty() and $this->payments($subscriptions['Emma'])->notEmpty(), 'témoin : une souscription du changement de formule n\'a aucune échéance, le test ne prouve rien');
		$this->assertTrue($agathe->contains(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] < \Clock::date()) === FALSE, 'témoin : une échéance d\'Agathe est déjà passée');
		$this->assertTrue($agathe->contains(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] >= $eContract['endAt']) === FALSE, 'témoin : une échéance d\'Agathe tombe à la fin du contrat');

		$eStructureAmap = $eContract['producer']['amap'];
		$payments = $agathe->count() + $bruno + $formula;

		$this->assertEquals(
			['payments' => $payments, 'past' => 0, 'canceled' => $bruno, 'formula' => $formula, 'paid' => 0, 'amaps' => [$eStructureAmap['id'] => ['name' => $eStructureAmap['name'], 'past' => 0, 'canceled' => $bruno, 'formula' => $formula]]],
			$script->getLoss($this->only($eContract)),
			'aujourd\'hui, seules les échéances de la souscription résiliée et du changement de formule sont sans retour'
		);

		$this->setClock($eContract['endAt'].' 12:00:00');

		$this->assertEquals(
			['payments' => $payments, 'past' => $payments, 'canceled' => $bruno, 'formula' => $formula, 'paid' => 0, 'amaps' => [$eStructureAmap['id'] => ['name' => $eStructureAmap['name'], 'past' => $payments, 'canceled' => $bruno, 'formula' => $formula]]],
			$script->getLoss($this->only($eContract)),
			'leur date passée, les échéances ne comptent pas toutes comme passées'
		);

		$this->assertEquals(
			'sans retour passees='.$payments.' resiliees='.$bruno.' formule='.$formula.', sur echeances='.$payments.' retirees, reglees=0'."\n".
			'amap '.$eStructureAmap['id'].' '.$eStructureAmap['name'].' passees='.$payments.' resiliees='.$bruno.' formule='.$formula."\n",
			$script->describe($this->only($eContract)),
			'l\'étape 1 n\'imprime pas le compte de getLoss()'
		);

		// Écrit en direct, pour la raison de `testAPaidPaymentOnInvoiceIsRefused()`.
		SubscriptionPayment::model()->update($agathe->first(), ['paidAt' => \Clock::datetime()]);

		$this->assertEquals(
			['payments' => $payments - 1, 'past' => $payments - 1, 'canceled' => $bruno, 'formula' => $formula, 'paid' => 1, 'amaps' => [$eStructureAmap['id'] => ['name' => $eStructureAmap['name'], 'past' => $payments - 1, 'canceled' => $bruno, 'formula' => $formula]]],
			$script->getLoss($this->only($eContract)),
			'une échéance réglée compte parmi celles que la reprise retire'
		);

	}

	public function testTheArrivalGuardRaisesOnAChangedPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[$eContract, $subscriptions] = $this->saleScene(['Agathe']);

		$cSubscription = new \Collection([$subscriptions['Agathe']['id'] => new Subscription(['id' => $subscriptions['Agathe']['id']])]);
		$before = $script->snapshot($cSubscription);

		$this->assertEquals(NULL, $this->raised(fn() => $script->assertArrival($this->only($eContract), $cSubscription, $before)), 'témoin : la garde lève sans changement');

		$eSubscriptionPayment = $this->payments($subscriptions['Agathe'])->first();

		// Écrit en direct : le décor simule une écriture de la reprise sur une échéance qu'elle ne doit
		// pas toucher.
		SubscriptionPayment::model()->update($eSubscriptionPayment, ['amount' => $eSubscriptionPayment['amount'] + 1.0]);

		$this->assertEquals(
			'the recovery left 0 former rhythms, 0 installments on invoice and 1 changed schedules, nothing is written',
			$this->raised(fn() => $script->assertArrival($this->only($eContract), $cSubscription, $before)),
			'la garde ne lève pas sur une échéance changée'
		);

	}

	/**
	 * Le contrat de la scène, et une souscription signée à la distribution par prénom, chacune avec
	 * l'échéance que la signature pose. Rend le contrat relu, les souscriptions par prénom et les
	 * distributions de la saison.
	 */
	private function saleScene(array $firstNames): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect($this->userProducer);

		$subscriptions = [];

		foreach($firstNames as $firstName) {
			$subscriptions[$firstName] = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
		}

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $subscriptions, $cDistribution];

	}

	/** Le message de l'exception que `$run` lève, NULL sans exception. */
	private function raised(\Closure $run): ?string {

		try {
			$run();
		} catch(\Exception $e) {
			return $e->getMessage();
		}

		return NULL;

	}

	private function only(Contract $eContract): \Collection {
		return new \Collection([$eContract['id'] => new Contract(['id' => $eContract['id']])]);
	}

	private function contractRead(Contract $eContract): array {

		$eContractRead = Contract::model()->select(['paymentMode', 'invoicing'])->whereId($eContract)->get();

		return [$eContractRead['paymentMode'], $eContractRead['invoicing']];

	}

	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'amountCalled', 'paidAt'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** Les échéances par prénom, chacune par identifiant avec sa date, ses montants et son règlement. */
	private function snapshot(array $subscriptions): array {

		$snapshot = [];

		foreach($subscriptions as $firstName => $eSubscription) {

			$snapshot[$firstName] = [];

			foreach($this->payments($eSubscription) as $id => $eSubscriptionPayment) {
				$snapshot[$firstName][$id] = [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment['amount'], $eSubscriptionPayment['amountCalled'], $eSubscriptionPayment['paidAt']];
			}

		}

		return $snapshot;

	}

}
?>
