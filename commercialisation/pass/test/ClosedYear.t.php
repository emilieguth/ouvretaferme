<?php
namespace pass;

/**
 * Une livraison faite dans un exercice clos ne change plus, quel que soit son régime : à l'engagement, la clôture a
 * compté les livraisons faites à cette date pour la part de la souscription restée au 487 ou constatée en FAE, en
 * trésorerie elle a lu la part livrée non réglée (`DeliveryLib::isFrozen()`).
 *
 * - « Marquer livrée », « Remettre à livrer » et la date corrigée sont refusés sur une date close, « Décaler » reste
 *   permis, puisqu'une livraison à faire n'a rien compté ;
 * - la date corrigée, sur un nombre de livraisons comme sur une offre à dates, tient entre la souscription et
 *   aujourd'hui, et ni l'ancienne ni la nouvelle date dans un exercice clos ; elle suit la règle de « Remettre à
 *   livrer », refusée sur un abonnement résilié, renouvelé ou au client pro ;
 * - hors de la structure connectée, dont seule la base porte les exercices, la date est dite figée ;
 * - la borne vaut pour l'engagement, la trésorerie et le livre des recettes.
 *
 * Le décor est la structure de référence, qui tient un exercice 2025 clos et un exercice 2026 ouvert. Une livraison se
 * date en 2025 par une écriture directe, que le produit refuse justement de faire, et le régime de l'exercice clos se
 * pose de même dans la transaction.
 *
 * Lancement : dev/test package=pass file=ClosedYear
 */
class ClosedYearTest extends PassFixtureTest {

	const CLOSED = '2025-12-20';

	// La souscription des livraisons faites par `createDone()` : avant le jour du geste, qui n'est plus la seule date permise
	const SUBSCRIBED = '2026-10-01';

	const LIST = [
		'name' => 'Colis de décembre',
		'type' => Offer::DATES,
		'deliveries' => 3,
		'frequency' => NULL,
		'weekday' => NULL,
		'dates' => ['2026-12-01', '2026-12-08', '2026-12-15'],
		'price' => 30.0,
	];

	public function testDoneDeliveryFrozen(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eDelivery = $this->createDone();

		$this->assertEquals([FALSE, TRUE, TRUE], [$eDelivery->isFrozen(), $eDelivery->acceptUndo(), $eDelivery->acceptUpdateDate()], 'faite en 2026, ouvert : on la défait, on la redate');

		$this->setDate($eDelivery, self::CLOSED);
		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals([TRUE, FALSE, FALSE], [$eDelivery->isFrozen(), $eDelivery->acceptUndo(), $eDelivery->acceptUpdateDate()], 'faite en 2025, clos : ni défaite, ni redatée');
		$this->assertFalse(DeliveryLib::undo($eDelivery), '« Remettre à livrer » refusé sous le verrou');

		$eDelivery['date'] = '2026-11-02';
		$this->assertFalse(DeliveryLib::updateDate($eDelivery), 'la date close ne se quitte pas');

		$this->assertEquals([Delivery::DONE, self::CLOSED], [$this->reload($eDelivery)['status'], $this->reload($eDelivery)['date']], 'rien n\'a bougé');

	}

	public function testPlannedDeliveryFrozen(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eOffer = $this->createOffer();
		$ePass = $this->subscribe($eOffer, $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->setDate($eDelivery, self::CLOSED);
		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals([FALSE, TRUE], [$eDelivery->acceptDone(), $eDelivery->acceptMove()], 'prévue en 2025 sur une offre à dates : « Marquer livrée » refusé, « Décaler » permis');
		$this->assertFalse(DeliveryLib::done($eDelivery), '« Marquer livrée » refusé sous le verrou');
		$this->assertEquals(Delivery::PLANNED, $this->reload($eDelivery)['status'], 'toujours à faire');

		$this->assertTrue(\selling\SaleLib::getById($ePass['sale']['id'])['invoice']->notEmpty(), 'témoin : l\'abonnement réglé est facturé, seule la date le ferme');
		$this->assertFalse(DeliveryLib::cancel($eDelivery), '« Annuler » refusé sous le verrou : la livraison prévue est figée dans l\'exercice clos');
		$this->assertEquals(0, \selling\Sale::model()->whereDuplicateOf($ePass['sale'])->count(), 'aucun avoir');

	}

	// « Tout marquer livré » compte comme `doDoneCollection`, qui ne marque pas une livraison figée dans l'exercice clos
	public function testDoneCollectionConfirmFrozen(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$cDelivery = $this->getDeliveries($this->subscribe($this->createOffer(), $this->getPaid(\Clock::date())));
		$eDeliveryFrozen = $cDelivery->first();

		$this->setDate($eDeliveryFrozen, self::CLOSED);
		$cDelivery = new \Collection([$this->reload($eDeliveryFrozen), $cDelivery->last()]);

		$getActions = fn(\Collection $cDelivery) => new \ReflectionMethod(DeliveryUi::class, 'getActions')->invoke(NULL, $this->eStructure, self::CLOSED, TRUE, $cDelivery, 0, FALSE, 0);

		$this->assertTrue(str_contains($getActions($cDelivery), 'data-confirm="Marquer livrée la livraison du '), 'la livraison figée ne compte pas');
		$this->assertFalse(str_contains($getActions(new \Collection([$cDelivery->first()])), 'doDoneCollection'), 'seule, la livraison figée n\'offre pas « Tout marquer livré »');

	}

	public function testUpdateDateBounds(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eDelivery = $this->createDone();
		$tomorrow = date('Y-m-d', strtotime(\Clock::date().' +1 day'));

		// La souscription datée d'avant : la vente de souscription est livrée le jour même, que le cas recule
		$this->setSubscribedAt($eDelivery, '2026-10-01');
		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals(['Delivery::date.delivered'], $this->buildDate($eDelivery, $tomorrow), 'pas après aujourd\'hui');
		$this->assertEquals(['Delivery::date.delivered'], $this->buildDate($eDelivery, '2026-09-30'), 'pas avant la souscription');
		$this->assertEquals([], $this->buildDate($eDelivery, '2026-11-02'), 'entre les deux');

		$eDelivery['date'] = '2026-11-02';
		$this->assertTrue(DeliveryLib::updateDate($eDelivery), 'la date corrigée');

		$eDeliveryAfter = $this->reload($eDelivery);
		$eSale = \selling\SaleLib::getById($eDeliveryAfter['sale']['id']);

		$this->assertEquals(['2026-11-02', '2026-11-02', \selling\Sale::DELIVERED], [$eDeliveryAfter['date'], $eSale['deliveredAt'], $eSale['preparationStatus']], 'la livraison et sa vente prennent la date, toujours livrées');

		$eDelivery = $this->reload($eDelivery);
		$eDelivery['date'] = $tomorrow;
		$this->assertFalse(DeliveryLib::updateDate($eDelivery), 'relue sous le verrou, une date future est refusée');

		// La souscription datée de 2025 : seule la borne de l'exercice clos refuse le 30 décembre 2025
		$this->setSubscribedAt($eDelivery, '2025-12-01');
		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals(['Delivery::date.frozen'], $this->buildDate($eDelivery, '2025-12-30'), 'pas dans un exercice clos');

		$eDelivery['date'] = '2025-12-30';
		$this->assertFalse(DeliveryLib::updateDate($eDelivery), 'relue sous le verrou, la date close est refusée');
		$this->assertEquals('2026-11-02', $this->reload($eDelivery)['date'], 'rien n\'a bougé');

	}

	public function testFrozenEveryRegime(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eDeliveryDone = $this->createDone();
		$this->setDate($eDeliveryDone, self::CLOSED);
		$eDeliveryDone = $this->reload($eDeliveryDone);

		$eDeliveryPlanned = $this->getDeliveries($this->subscribe($this->createOffer()))->first();
		$this->setDate($eDeliveryPlanned, self::CLOSED);
		$eDeliveryPlanned = $this->reload($eDeliveryPlanned);

		$regimes = [
			'engagement' => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::ACCOUNTING],
			'trésorerie' => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCOUNTING],
			'livre des recettes' => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::CASH_RECEIPTS],
		];

		foreach($regimes as $regime => [$accountingType, $accountingMode]) {

			$this->setRegime($accountingType, $accountingMode);

			$this->assertEquals([TRUE, FALSE, FALSE], [$eDeliveryDone->isFrozen(), $eDeliveryDone->acceptUndo(), $eDeliveryDone->acceptUpdateDate()], 'faite en 2025, clos en '.$regime.' : ni défaite, ni redatée');
			$this->assertFalse($eDeliveryPlanned->acceptDone(), 'prévue en 2025, clos en '.$regime.' : « Marquer livrée » refusé');

			$eDelivery = $this->createDone();
			$this->setSubscribedAt($eDelivery, '2025-12-01');
			$eDelivery = $this->reload($eDelivery);

			$this->assertEquals(['Delivery::date.frozen'], $this->buildDate($eDelivery, self::CLOSED), 'clos en '.$regime.' : la nouvelle date refusée');

			$eDelivery['date'] = self::CLOSED;
			$this->assertFalse(DeliveryLib::updateDate($eDelivery), 'clos en '.$regime.' : refusée sous le verrou');
			$this->assertEquals(\Clock::date(), $this->reload($eDelivery)['date'], 'clos en '.$regime.' : rien n\'a bougé');

		}

	}

	/**
	 * Sur une offre à liste, une livraison faite se redate hors de la liste ; remise à livrer, elle garde la date
	 * corrigée, passée, et « Décaler » propose de nouveau les dates de la liste.
	 */
	public function testUpdateDateOnList(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eOffer = $this->createOffer(self::LIST);
		$ePass = $this->subscribe($eOffer);

		$this->setClock('2026-12-10 10:00:00');

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'la livraison du 1er décembre faite');

		$eDelivery = $this->reload($eDelivery);
		$this->assertEquals(['2026-12-01', TRUE], [$eDelivery['date'], $eDelivery->acceptUpdateDate()], 'faite à sa date prévue, la date se corrige');
		$this->assertEquals([], $this->buildDate($eDelivery, '2026-12-02'), 'une date hors de la liste est permise');

		$eDelivery['date'] = '2026-12-02';
		$this->assertTrue(DeliveryLib::updateDate($eDelivery), 'la date corrigée');

		$eDelivery = $this->reload($eDelivery);
		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);

		$this->assertEquals(['2026-12-02', '2026-12-01', '2026-12-02', \selling\Sale::DELIVERED], [$eDelivery['date'], $eDelivery['dateInitial'], $eSale['deliveredAt'], $eSale['preparationStatus']], 'la livraison et sa vente prennent la date, la date prévue est gardée');

		$this->assertTrue(DeliveryLib::undo($eDelivery), 'remise à livrer');

		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals([Delivery::PLANNED, '2026-12-02', TRUE], [$eDelivery['status'], $eDelivery['date'], $eDelivery->isLate()], 'à faire à la date corrigée, en retard');
		$this->assertEquals(['2026-12-15'], DeliveryLib::getMoveDates($eDelivery), '« Décaler » propose les dates de la liste à venir');
		$this->assertTrue($eDelivery->acceptDone(), '« Marquer livrée » de nouveau possible');

	}

	// Sur une offre à rythme, la date corrigée est celle que lisent les dates prises de l'abonné
	public function testUpdateDateOnRhythm(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$ePass = $this->subscribe($this->createOffer());
		$eDelivery = $this->getDeliveries($ePass)->first();

		$planned = $eDelivery['date'];
		$corrected = date('Y-m-d', strtotime($planned.' +1 day'));

		$this->setClock($corrected.' 10:00:00');

		$this->assertTrue(DeliveryLib::done($eDelivery), 'la première livraison faite');

		$eDelivery = $this->reload($eDelivery);
		$eDelivery['date'] = $corrected;
		$this->assertTrue(DeliveryLib::updateDate($eDelivery), 'la date corrigée au lendemain');

		$taken = DeliveryLib::getTakenDates(new \Collection([$ePass]))[$ePass['id']];

		$this->assertEquals([TRUE, FALSE], [in_array($corrected, $taken, TRUE), in_array($planned, $taken, TRUE)], 'la date prise est la date corrigée');

	}

	// Sur une offre à dates, « Marquer livrée » d'avance prend la date prévue, à venir : la date corrigée la ramène au jour de la remise
	public function testUpdateDateDoneAhead(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$ePass = $this->subscribe($this->createOffer());
		$eDelivery = $this->getDeliveries($ePass)->first();

		$planned = $eDelivery['date'];
		$this->assertTrue($planned > \Clock::date(), 'témoin : la première livraison est à venir');

		$this->assertTrue(DeliveryLib::done($eDelivery), 'faite d\'avance');

		$eDelivery = $this->reload($eDelivery);
		$this->assertEquals([$planned, TRUE], [$eDelivery['date'], $eDelivery->acceptUpdateDate()], 'faite à sa date prévue, à venir, la date se corrige');

		$eDelivery['date'] = \Clock::date();
		$this->assertTrue(DeliveryLib::updateDate($eDelivery), 'ramenée au jour de la remise');

		$eDelivery = $this->reload($eDelivery);
		$eSale = \selling\SaleLib::getById($eDelivery['sale']['id']);

		$this->assertEquals([\Clock::date(), $planned, \Clock::date()], [$eDelivery['date'], $eDelivery['dateInitial'], $eSale['deliveredAt']], 'la livraison et sa vente prennent le jour de la remise, la date prévue est gardée');

	}

	/**
	 * La route refuse ce que l'écran ne propose pas : un abonnement résilié, renouvelé ou au client pro, sur un nombre
	 * de livraisons comme sur une offre à dates.
	 */
	public function testUpdateDateRefusedLikeUndo(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$offers = [
			'nombre de livraisons' => ['type' => Offer::COUNT, 'deliveries' => 2],
			'offre à dates' => ['deliveries' => 2],
		];

		foreach($offers as $type => $input) {

			$eOffer = $this->createOffer($input);

			// Résilié
			$eDelivery = $this->createDoneOn($eOffer);
			$this->assertTrue($eDelivery->acceptUpdateDate(), $type.', témoin : faite, la date se corrige');

			$this->assertTrue(PassLib::cancel(new Pass(['id' => $eDelivery['pass']['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $eDelivery['id']])), $type.' : résilié');
			$this->assertRouteRefused($this->reload($eDelivery), $type.', résilié');

			// Renouvelé, une livraison encore à faire
			$eDelivery = $this->createDoneOn($eOffer);
			$this->subscribe($eOffer, $eOffer->isCount() ? ['startAt' => NULL] : []);
			$this->assertRouteRefused($this->reload($eDelivery), $type.', renouvelé');

		}

		// Pro
		$eDelivery = $this->createDoneOn($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 2]));

		// Sans CustomerLib : le passage à pro est refusé tant qu'une livraison reste à faire, que le cas garde pour la route
		\selling\Customer::model()->update($eDelivery['pass']['customer'], ['type' => \selling\Customer::PRO]);

		$this->assertRouteRefused($this->reload($eDelivery), 'client pro');

	}

	public function testOtherStructureConnected(): void {

		if(
			$this->requireClosedYear() === FALSE or
			$this->requireStructureForeign() === FALSE
		) {
			return;
		}

		$eDelivery = $this->createDone();

		$this->assertFalse($eDelivery->isFrozen(), 'sous la structure connectée, 2026 est ouvert');

		try {
			\structure\Structure::setConnected($this->getStructureForeign());
			$this->assertEquals([TRUE, FALSE, FALSE], [$eDelivery->isFrozen(), $eDelivery->acceptUndo(), $eDelivery->acceptUpdateDate()], 'sous une autre structure, ses exercices ne se lisent pas : figée');
		} finally {
			$this->openStructure($this->eStructure);
		}

	}

	public function testRouteUpdateDate(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$eDelivery = $this->createDone();
		$this->setSubscribedAt($eDelivery, '2026-10-01');

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doUpdateDate', 'POST', ['id' => $eDelivery['id'], 'date' => '2026-11-03']));

		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals('2026-11-03', $this->reload($eDelivery)['date'], 'la route redate la livraison');

	}

	/**
	 * La date d'une livraison faite ne se corrige que si une autre date que la sienne est permise
	 * (`DeliveryLib::hasOtherDeliveredDate()`) : faite le jour de la souscription, elle n'en a aucune, et la route la
	 * refuse ; le lendemain, elle et la suivante en ont une. Faite d'avance à une date à venir, le jour de la
	 * souscription, la date se corrige aussi (`testUpdateDateDoneAhead()`).
	 */
	public function testUpdateDateOtherDate(): void {

		if($this->requireClosedYear() === FALSE) {
			return;
		}

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL]);

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'la première livraison faite le jour de la souscription');

		$eDelivery = $this->reload($eDelivery);

		$this->assertEquals([\Clock::date(), \Clock::date(), TRUE, FALSE], [$eDelivery['date'], $eDelivery['pass']['sale']['deliveredAt'], $eDelivery->acceptUndo(), $eDelivery->acceptUpdateDate()], 'faite le jour de la souscription : remise à livrer possible, aucune autre date');
		$this->assertRouteRefused($eDelivery, 'faite le jour de la souscription');

		$this->setClock('2026-11-30 10:00:00');

		$eDeliverySecond = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::PLANNED)->first();
		$this->assertTrue(DeliveryLib::done($eDeliverySecond), 'la deuxième livraison faite le lendemain');

		$eDeliverySecond = $this->reload($eDeliverySecond);

		$this->assertEquals(['2026-11-30', TRUE, TRUE], [$eDeliverySecond['date'], $eDeliverySecond->acceptUpdateDate(), $this->reload($eDelivery)->acceptUpdateDate()], 'le lendemain : la veille pour la deuxième, aujourd\'hui pour la première');

		$this->setAdminOnline();

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doUpdateDate', 'POST', ['id' => $eDeliverySecond['id'], 'date' => '2026-11-29']));

		$this->assertTrue($action instanceof \ReloadAction, get_class($action));
		$this->assertEquals('2026-11-29', $this->reload($eDeliverySecond)['date'], 'la route ramène la deuxième au jour de la souscription');

	}

	/** L'exercice 2025 de la structure de référence, clos, et le jour dans 2026. */
	private function requireClosedYear(): bool {

		$this->setClock('2026-11-29 10:00:00');

		return $this->assertDecorPresent(
			$this->getClosedYear()->notEmpty() and $this->getClosedYear()->isClosed(),
			'la structure '.static::STRUCTURE.' porte un exercice clos le '.self::CLOSED
		);

	}

	private function getClosedYear(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getFinancialYearForDate(self::CLOSED, \financialYear\FinancialYearLib::getAll());
	}

	private function setRegime(string $accountingType, string $accountingMode): void {

		// Sans FinancialYearLib : le régime d'un exercice clos ne change plus dans le produit, que le cas parcourt
		\financialYear\FinancialYear::model()->update($this->getClosedYear(), ['accountingType' => $accountingType, 'accountingMode' => $accountingMode]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Un nombre de livraisons dont la première est faite ce jour, par « Marquer livrée ». */
	private function createDone(): Delivery {

		$eOffer = $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]);
		$ePass = $this->subscribe($eOffer, ['startAt' => NULL]);

		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->assertTrue(DeliveryLib::done($eDelivery), 'la première livraison faite');
		$this->setSubscribedAt($eDelivery, self::SUBSCRIBED);

		return $this->reload($eDelivery);

	}

	/** La première livraison d'un abonnement du client du décor à `$eOffer`, faite par « Marquer livrée ». */
	private function createDoneOn(Offer $eOffer): Delivery {

		$ePass = $this->subscribe($eOffer, $eOffer->isCount() ? ['startAt' => NULL] : []);

		$eDelivery = $this->getDeliveries($ePass)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'la première livraison faite');
		$this->setSubscribedAt($eDelivery, self::SUBSCRIBED);

		return $this->reload($eDelivery);

	}

	// `delivery:doUpdateDate` postée comme le champ de la fiche, refusée, et la livraison inchangée
	private function assertRouteRefused(Delivery $eDelivery, string $message): void {

		$this->assertFalse($eDelivery->acceptUpdateDate(), $message.' : la date ne se corrige pas');

		$this->setAdminOnline();

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doUpdateDate', 'POST', ['id' => $eDelivery['id'], 'date' => \Clock::date()]));

		$this->assertTrue($action instanceof \NotExpectedAction, $message.' : '.get_class($action));
		$this->assertEquals($eDelivery['date'], $this->reload($eDelivery)['date'], $message.' : rien n\'a bougé');

		$eDelivery['date'] = \Clock::date();
		$this->assertFalse(DeliveryLib::updateDate($eDelivery), $message.' : refusée sous le verrou');

	}

	// Avec ce que « Remettre à livrer » lit de l'abonnement (`Delivery::acceptUndo()`)
	private function reload(Delivery $eDelivery): Delivery {

		$eDelivery = Delivery::model()
			->select(Delivery::getSelection() + ['pass' => Pass::getSelection()])
			->whereId($eDelivery)
			->get();

		\pass\PassLib::fillRenew($eDelivery['pass']);

		return $eDelivery;

	}

	private function setDate(Delivery $eDelivery, string $date): void {

		// Sans DeliveryLib : une livraison datée d'un exercice clos est l'état que le produit refuse d'écrire
		Delivery::model()->update($eDelivery, ['date' => $date]);

	}

	private function setSubscribedAt(Delivery $eDelivery, string $date): void {

		// Sans SaleLib : la vente de souscription est livrée le jour de la souscription, que le cas recule
		\selling\Sale::model()->update($eDelivery['pass']['sale'], ['deliveredAt' => $date]);

	}

	/** Les refus de la date posée par le champ de la fiche, comme `delivery:doUpdateDate` la construit. */
	private function buildDate(Delivery $eDelivery, string $date): array {

		$fw = new \FailWatch();

		$eDelivery->build(['date'], ['date' => $date]);

		return array_column($fw->format(), 0);

	}

}
?>
