<?php
namespace amap;

/**
 * L'interrupteur d'un rang du tableau Échéances de l'onglet Règlements, et la feuille qui corrige la date
 * de réception d'une échéance réglée.
 *
 * Ce qui s'y prouve :
 * 1. l'interrupteur allumé note l'échéance au moyen par défaut du contrat, aujourd'hui, et crédite la
 *    cagnotte de son montant ; la page ne renvoie que le rang et le titre de sa date ;
 * 2. un second allumage, parti avant que la réponse du premier ne redessine l'interrupteur, n'écrit
 *    rien ; une seconde extinction non plus ;
 * 3. l'interrupteur éteint rend à la cagnotte ce que la note a versé, au même moyen ;
 * 4. un règlement repris par la banque, la comptabilité, un cahier de caisse, une plateforme ou une
 *    recharge en ligne ne s'annule ni ne se redate ;
 * 5. la feuille ne réécrit que la date du règlement, refuse une date future ou vide, une autre
 *    propriété, et quiconque ne note pas les règlements ; la date future se refuse sous le champ de
 *    la feuille ; l'onglet redessine le rang, la page d'une date se recharge ;
 * 6. « Marquer réglées » du titre d'une date relit ses échéances à noter, et coche le moyen par défaut ;
 *    depuis la page d'une date, le panneau garde la date du jour préremplie ;
 * 7. une date passée entièrement réglée garde son titre, sans retard.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de huit jeudis à 3,50 €, soit 28,00 €, passé à
 * l'échéancier en deux échéances de 14,00 €, le jour de la 1re et de la 5e distribution, aux espèces et
 * au chèque, la date du jour posée à la première.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentSwitch
 */
class SubscriptionPaymentSwitchTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testTheSwitchNotesAtTheDefaultMethodAndRedrawsItsRow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$id = $this->payments($eSubscription)->first()['id'];

		// Sans moyen choisi au contrat, le chèque, qu'il accepte.
		$data = new \stdClass();
		$this->assertEquals(\ViewAction::class, get_class($this->executePageAction('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled'], data: $data)), 'l\'interrupteur ne redessine pas le rang');

		$cWallet = $this->walletLines($eSubscription);

		$this->assertEquals(1, $cWallet->count(), 'l\'interrupteur n\'écrit pas une ligne de cagnotte, et une seule');
		$this->assertEquals([\payment\Wallet::IN_PAYMENT, 14.0, $this->methodCheck(), $dueAt], [$cWallet->first()['source'], $cWallet->first()['amount'], $cWallet->first()['payment']['method']['id'], $cWallet->first()['payment']['paidAt']], 'l\'interrupteur ne crédite pas le montant, au chèque, aujourd\'hui');
		$this->assertEquals(14.0, $this->balance($eSubscription), 'le solde n\'est pas le crédit de la note');

		// Le redessin : le rang noté reste sous sa date, que plus rien ne met en retard.
		$this->assertEquals([$id, $dueAt, 0.0, FALSE], [$data->eSubscriptionPayment['id'], $data->group['date'], $data->group['total'], $data->group['alert']], 'le redessin ne porte pas le rang noté sous sa date, au total à jour');
		$this->assertTrue($data->eSubscriptionPayment['paidAt'] !== NULL, 'le rang redessiné n\'est pas réglé');

		// Le second clic, parti avant le redessin, ne note rien de plus.
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']), 'le second allumage refuse');
		$this->assertEquals(1, $this->walletLines($eSubscription)->count(), 'le second allumage écrit une seconde ligne');

		// Le moyen enregistré au contrat passe avant le chèque.
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled']), 'l\'interrupteur éteint ne redessine pas le rang');

		$this->tune($eContract, ['paymentMethodDefault' => new \payment\Method(['id' => $this->methodCash()])]);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']), 'l\'interrupteur ne note pas de nouveau');
		$this->assertEquals($this->methodCash(), $this->walletLines($eSubscription)->last()['payment']['method']['id'], 'l\'interrupteur ne prend pas le moyen enregistré au contrat');

		// Hors de l'onglet, la route recharge, comme avant.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id]), 'l\'annulation hors de l\'onglet ne recharge pas');

	}

	/**
	 * Une date passée garde son titre une fois toutes ses échéances réglées (`getScheduledMode()`,
	 * `dateKept`), sans retard : le retard ne se dit que d'une date qui garde une échéance à régler.
	 */
	public function testAPastDateFullyPaidLosesItsDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$id = $this->payments($eSubscription)->first()['id'];

		$this->setClock(new \DateTime($dueAt)->modify('+3 days')->format('Y-m-d').' 12:00:00');

		$title = fn(\stdClass $data) => new SubscriptionPaymentUi()->getScheduledTitle($data->eStructure, $data->eProducer, $data->group, $data->dates);

		// Témoin : à régler trois jours après sa date, l'échéance la met en retard.
		$data = new \stdClass();
		$this->executePageAction('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled'], data: $data);
		$this->assertEquals([$dueAt, TRUE], [$data->group['date'], $data->group['alert']], 'témoin : une date passée à régler n\'est pas en retard');
		$this->assertTrue(str_contains($title($data), 'de retard'), 'témoin : le titre d\'une date en retard ne le dit pas');

		$data = new \stdClass();
		$this->executePageAction('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled'], data: $data);
		$this->assertEquals([$dueAt, 0.0, FALSE], [$data->group['date'], $data->group['total'], $data->group['alert']], 'une date passée entièrement réglée reste en retard');
		$this->assertFalse(str_contains($title($data), 'de retard'), 'le titre redessiné d\'une date réglée dit encore son retard');

	}

	public function testTheSwitchTurnedOffGivesBackWhatTheNotePaidIn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$id = $this->payments($eSubscription)->first()['id'];

		$this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']);

		$data = new \stdClass();
		$this->assertEquals(\ViewAction::class, get_class($this->executePageAction('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled'], data: $data)), 'l\'interrupteur éteint ne redessine pas le rang');

		$cWallet = $this->walletLines($eSubscription);

		$this->assertEquals([\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT], $cWallet->getColumn('source'), 'la cagnotte n\'a pas une ligne inverse');
		$this->assertEquals([-14.0, $this->methodCheck()], [$cWallet->last()['amount'], $cWallet->last()['payment']['method']['id']], 'la ligne inverse ne rend pas le crédit, au même moyen');
		$this->assertEquals(0.0, $this->balance($eSubscription), 'la cagnotte garde le crédit d\'une échéance remise à régler');
		$this->assertEquals([NULL, 14.0], [$data->eSubscriptionPayment['paidAt'], $data->group['total']], 'le redessin ne remet pas l\'échéance à régler sous sa date');

		// Le second clic sur l'interrupteur éteint n'écrit rien.
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled']), 'la seconde extinction refuse');
		$this->assertEquals(2, $this->walletLines($eSubscription)->count(), 'la seconde extinction écrit une ligne');

	}

	/**
	 * Chaque reprise du règlement de la ligne ferme l'annulation et la correction de la date. Les marques
	 * s'écrivent en direct : le décor ne veut que la colonne que lit `\payment\Payment::acceptUpdatePaidAt()`,
	 * pas le rapprochement, l'import, le cahier, la transmission ou la recharge qui la poseraient.
	 */
	public function testAPaymentHeldElsewhereIsNeitherUndoneNorRedated(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$id = $this->payments($eSubscription)->first()['id'];

		$this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']);

		$payment = SubscriptionPaymentLib::getForPay($id)['wallet']['payment']['id'];

		$marks = [
			'cashflow' => [1, NULL],
			'accountingHash' => ['zzTestHashReglement0', NULL],
			'cash' => [1, NULL],
			'partnerId' => [1, NULL],
			'onlineCheckoutId' => ['zzTest-checkout', NULL],
			'externalId' => ['zzTest-pi', NULL]
		];

		foreach($marks as $property => [$held, $free]) {

			\payment\Payment::model()->whereId($payment)->update([$property => $held]);

			$this->assertFalse(SubscriptionPaymentLib::getForPay($id)->acceptUnpay(), 'un règlement repris par '.$property.' s\'annule');
			$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::unpay'], $this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled']), 'l\'interrupteur annule un règlement repris par '.$property);
			$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::redate'], $this->executePage('@module/amap/SubscriptionPayment/doQuick', ['id' => $id, 'property' => 'receivedAt', 'receivedAt' => $dueAt]), 'la feuille redate un règlement repris par '.$property);
			$this->assertEquals(14.0, $this->balance($eSubscription), 'le refus a touché la cagnotte, sous '.$property);

			\payment\Payment::model()->whereId($payment)->update([$property => $free]);

		}

		$this->assertTrue(SubscriptionPaymentLib::getForPay($id)->acceptUnpay(), 'témoin : le règlement remis à neuf ne s\'annule plus');

	}

	public function testTheSheetRedatesThePaymentOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$before = new \DateTime($dueAt)->modify('-3 days')->format('Y-m-d');
		$beforeDate = new \DateTime($dueAt)->modify('-1 day')->format('Y-m-d');
		$tomorrow = new \DateTime($dueAt)->modify('+1 day')->format('Y-m-d');
		$id = $this->payments($eSubscription)->first()['id'];

		$redate = fn(array $input) => $this->executePage('@module/amap/SubscriptionPayment/doQuick', $input + ['id' => $id, 'property' => 'receivedAt']);

		// Sans ligne de cagnotte, rien à redater.
		$this->assertEquals([\FailAction::class, 'amap\\SubscriptionPayment::redate'], $redate(['receivedAt' => $before]), 'une échéance à régler se redate');

		$this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']);

		$eSubscriptionPaymentBefore = $this->payments($eSubscription)->first();
		$cWalletBefore = $this->walletLines($eSubscription);

		$this->assertEquals([\FailAction::class, 'SubscriptionPayment::receivedAt.future'], $redate(['receivedAt' => $tomorrow]), 'une date future passe');
		$this->assertEquals([['SubscriptionPayment::receivedAt.future', 'receivedAt']], $this->failsWithWrapper($id, $tomorrow), 'le refus d\'une date future ne paraît pas sous le champ de la feuille');
		$this->assertTrue(AlertUi::getError('SubscriptionPayment::receivedAt.future') !== NULL, 'le refus d\'une date future n\'a pas de message');
		$this->assertEquals([\FailAction::class, 'Payment::paidAt.empty'], $redate(['receivedAt' => '']), 'une date vide passe');
		$this->assertEquals([\FailAction::class, 'Payment::paidAt.check'], $redate(['receivedAt' => '2026-13-45']), 'une date mal formée passe');
		$this->assertTrue(\payment\AlertUi::getError('Payment::paidAt.check') !== NULL, 'le refus d\'une date mal formée n\'a pas de message');
		$this->assertEquals(\NotAllowedAction::class, $redate(['property' => 'amount', 'amount' => 1.0])[0], 'la feuille écrit une autre propriété');
		$this->assertEquals($dueAt, $this->walletLines($eSubscription)->first()['payment']['paidAt'], 'un refus a écrit la date');

		// La page d'une date ne porte pas le rang de l'onglet : elle se recharge.
		$this->assertEquals([\ReloadAction::class, NULL], $redate(['receivedAt' => $beforeDate]), 'la feuille de la page d\'une date ne recharge pas');
		$this->assertEquals($beforeDate, $this->walletLines($eSubscription)->first()['payment']['paidAt'], 'la feuille de la page d\'une date n\'écrit pas la date');
		$this->assertEquals([\ReloadAction::class, NULL], $redate(['receivedAt' => $beforeDate, 'origin' => 'x']), 'une origine inconnue ne recharge pas');

		$data = new \stdClass();
		$this->assertEquals(\ViewAction::class, get_class($this->executePageAction('@module/amap/SubscriptionPayment/doQuick', ['id' => $id, 'property' => 'receivedAt', 'receivedAt' => $before, 'origin' => 'scheduled'], data: $data)), 'la feuille de l\'onglet ne redessine pas le rang');

		$cWallet = $this->walletLines($eSubscription);
		$eSubscriptionPayment = $this->payments($eSubscription)->first();

		$this->assertEquals($before, $cWallet->first()['payment']['paidAt'], 'la feuille n\'écrit pas la date du règlement');
		$this->assertEquals([$cWalletBefore->getIds(), 14.0], [$cWallet->getIds(), $this->balance($eSubscription)], 'la feuille touche la cagnotte');
		$this->assertEquals([$eSubscriptionPaymentBefore['paidAt'], $eSubscriptionPaymentBefore['wallet']['id']], [$eSubscriptionPayment['paidAt'], $eSubscriptionPayment['wallet']['id']], 'la feuille réécrit le moment du geste ou la référence');
		$this->assertEquals($before, $data->eSubscriptionPayment['wallet']['payment']['paidAt'], 'le rang redessiné ne porte pas la date corrigée');

		// Seul le producteur corrige ce qu'il a reçu.
		$this->connect(self::USER);
		$this->assertEquals([\NotAllowedAction::class, 'canPay'], $redate(['receivedAt' => $dueAt]), 'le bureau redate une échéance');

	}

	public function testMarkPaidFromTheTitleReadsTheDateAndChecksTheDefault(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->switchScene();

		if($eContract === NULL) {
			return;
		}

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$id = $this->payments($eSubscription)->first()['id'];
		$producer = $eContract['producer']['id'];

		$data = new \stdClass();
		$this->assertEquals(\ViewAction::class, get_class($this->executePageAction('amap/subscriptionPayment:payCollection', ['producer' => $producer, 'dueAt' => $dueAt], 'GET', $data)), 'le titre n\'ouvre pas le panneau');
		$this->assertEquals([[$id], $this->methodCheck()], [$data->c->getIds(), $data->eMethodDefault['id']], 'le panneau ne lit pas l\'échéance de la date, ou ne coche pas le chèque');
		$this->assertEquals(NULL, $data->paidAt, 'le panneau du titre préremplit la date au lieu de la faire choisir');

		// Depuis la page de la date, le panneau garde sa date préremplie à aujourd'hui, comme avant.
		$data = new \stdClass();
		$this->assertEquals(\ViewAction::class, get_class($this->executePageAction('amap/subscriptionPayment:payCollection', ['ids' => [$id], 'dueAt' => $dueAt], 'GET', $data)), 'la page de la date n\'ouvre pas le panneau');
		$this->assertEquals([[$id], $dueAt], [$data->c->getIds(), $data->paidAt], 'le panneau de la page de la date ne préremplit plus la date du jour');

		// Notée par l'interrupteur depuis l'affichage, elle sort du panneau, qui n'a plus rien à noter.
		$this->executePage('amap/subscriptionPayment:doPay', ['id' => $id, 'origin' => 'scheduled']);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscriptionPayment:payCollection', ['producer' => $producer, 'dueAt' => $dueAt], 'GET')[0], 'le panneau garde une échéance déjà notée');

		// L'adhérent n'ouvre rien.
		$this->executePage('amap/subscriptionPayment:doUnpay', ['id' => $id, 'origin' => 'scheduled']);

		$this->connect(self::USER);
		$this->assertTrue(in_array($this->executePage('amap/subscriptionPayment:payCollection', ['producer' => $producer, 'dueAt' => $dueAt], 'GET')[0], [\NotExistsAction::class, \NotAllowedAction::class], TRUE), 'le bureau ouvre le panneau du producteur');

	}

	/**
	 * Un contrat à l'échéancier en deux échéances, aux espèces et au chèque, et la souscription signée
	 * d'Agathe, la date du jour posée à la première échéance, le producteur connecté. Rend le contrat
	 * relu, la souscription et les distributions, ou trois `NULL` sans chèque actif chez le producteur.
	 */
	private function switchScene(): array {

		if($this->assertDecorPresent($this->methodCheck() !== NULL, 'le chèque actif de la structure productrice') === FALSE) {
			return [NULL, NULL, NULL];
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Sans `build()` : le décor veut un état du contrat, que `ContractPaymentScheduleTest` éprouve
		// par la marche du règlement.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentMethods' => [$this->methodCash(), $this->methodCheck()],
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 4))]
		]);

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 0)).' 12:00:00');

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution];

	}

	/** Le chèque de la structure productrice, une ligne du producteur, qui la lit, `NULL` s'il n'est pas actif. */
	private function methodCheck(): ?int {

		$eMethod = $this->inStructure($this->getStructure($this->structureFirst), fn() => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CHECK));

		return ($eMethod->notEmpty() and $eMethod['status'] === \payment\Method::ACTIVE) ? $eMethod['id'] : NULL;

	}

	/**
	 * Les refus de la feuille et le champ sous lequel chacun paraît (`[data-wrapper~="..."]`), que
	 * `executePage()` ne rend pas.
	 */
	private function failsWithWrapper(int $id, string $receivedAt): array {

		$action = $this->executePageAction('@module/amap/SubscriptionPayment/doQuick', ['id' => $id, 'property' => 'receivedAt', 'receivedAt' => $receivedAt]);

		if($action instanceof \FailAction === FALSE) {
			return [$action === NULL ? 'aucune action' : $action::class];
		}

		$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $format) => [$format[0], $format[2]], $fail->format());

	}

	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'paidAt', 'wallet'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** La fiche de l'adhérent chez le producteur, une ligne du producteur, qui la lit. */
	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		$customer = Subscription::model()->select(['customerProducer'])->whereId($eSubscription)->get()['customerProducer']['id'];

		return $this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\CustomerLib::getById($customer));

	}

	/** Les lignes de la cagnotte que les notes écrivent et défont, dans l'ordre, avec la date de leur règlement. */
	private function walletLines(Subscription $eSubscription): \Collection {

		$eCustomer = $this->customerProducer($eSubscription);

		return \payment\Wallet::model()
			->select(['id', 'source', 'amount', 'payment' => ['method', 'paidAt']])
			->whereCustomer($eCustomer)
			->whereSource('IN', [\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT])
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Le solde de la cagnotte. La fiche se lit d'abord : sa lecture passe par le même model. */
	private function balance(Subscription $eSubscription): float {

		$eCustomer = $this->customerProducer($eSubscription);

		return round(\selling\Customer::model()->select('wallet')->whereId($eCustomer)->get()['wallet'], 2);

	}

}
?>
