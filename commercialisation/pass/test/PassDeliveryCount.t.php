<?php
namespace pass;

/**
 * Au stand (lot S4-a2), le producteur dit au client le même décompte que celui que le client lit sur sa commande : une
 * livraison annulée n'a pas de rang et ne compte pas dans le total, sur la fiche de l'abonnement, la liste d'une date
 * et la carte de l'espace client (`PassLib::fillNext()`). La fiche donne en tête la livraison à marquer
 * (`eDeliveryDue`), et la liste d'une date lit en une fois ce que « Remettre à livrer » demande à chaque abonnement
 * (`PassLib::fillRenewedByPasses()`). « Remettre à livrer » ferme son panneau, dont la fermeture relit ce qu'il couvre.
 * Le panneau « Résilier l'abonnement » compte de même (lot S4-a3).
 *
 * L'horloge est le dimanche 29 novembre 2026, et l'offre livre chaque jeudi à partir du 3 décembre.
 *
 * Lancement : dev/test package=pass file=PassDeliveryCount
 */
class PassDeliveryCountTest extends PassFixtureTest {

	const TODAY = '2026-11-29';
	const DATE = '2026-12-03';

	// Quatre livraisons, la 2e annulée : la 3e se lit « 2e sur 3 » partout
	public function testCountWithoutCanceled(): void {

		$ePass = $this->subscribeDates();
		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée');

		$eDeliveryThird = $cDelivery->find(fn(Delivery $e) => $e['position'] === 3)->first();

		$ePassRecord = $this->getRecordData($ePass);

		$cPassNext = new \Collection([$ePass['id'] => PassLib::getById($ePass['id'])]);
		PassLib::fillNext($cPassNext);

		$this->assertEquals(3, $ePassRecord['deliveriesKept'], 'la fiche dit « sur 3 »');
		$this->assertEquals($cPassNext[$ePass['id']]['total'], $ePassRecord['deliveriesKept'], 'la fiche et la carte du client disent le même total');
		$this->assertEquals(NULL, $ePassRecord['cDelivery']->find(fn(Delivery $e) => $e['position'] === 2)->first()['rank'], 'sur la fiche, l\'annulée n\'a pas de rang');
		$this->assertEquals(2, $ePassRecord['cDelivery']->find(fn(Delivery $e) => $e['position'] === 3)->first()['rank'], 'sur la fiche, la 3e se lit 2e');

		$eDeliveryDate = DeliveryLib::getByDate($this->eStructure, $eDeliveryThird['date'])[$eDeliveryThird['id']];

		$this->assertEquals([2, 3], [$eDeliveryDate['rank'], $eDeliveryDate['ranksTotal']], 'la liste de la date dit « 2e livraison sur 3 »');

		$cDeliveryCancel = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'cancel', 'GET', ['id' => (string)$eDeliveryThird['id']])))->cDelivery;

		$this->assertEquals(2, $cDeliveryCancel->find(fn(Delivery $e) => $e->is($eDeliveryThird))->first()['rank'], 'le panneau « Annuler une livraison » la nomme 2e');

	}

	// Ce qui reste à livrer côté client se compte sans les annulées, comme le total (lot S5)
	public function testLeftWithoutCanceled(): void {

		$ePass = $this->subscribeDates();
		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée');

		$ePassNext = $this->getNext($ePass);

		$this->assertEquals([3, 1, 2], [$ePassNext['total'], $ePassNext['done'], $ePassNext['left']], 'trois livraisons, une faite, deux à faire');

	}

	// Une date passée que le producteur n'a pas marquée livrée reste à faire, après la prochaine à venir
	public function testLeftKeepsLateDeliveries(): void {

		$ePass = $this->subscribeDates();

		$this->setClock('2026-12-11');

		$ePassNext = $this->getNext($ePass);

		$this->assertEquals(3, $ePassNext['nextRank'], 'la prochaine à venir est la 3e, le 17 décembre');
		$this->assertEquals([4, 4, 2], [$ePassNext['total'], $ePassNext['left'], $ePassNext['late']], 'aucune faite : les quatre restent à faire, dont deux passées');

	}

	// Seules les livraisons à faire comptent parmi les passées, pas celles qui sont faites
	public function testLateOnlyPlanned(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['name' => 'Panier du jeudi', 'deliveries' => 6, 'weekday' => 4]), ['startAt' => self::DATE] + $this->getPaid(self::TODAY));
		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()));

		$this->setClock('2026-12-25');

		$ePassNext = $this->getNext($ePass);

		$this->assertEquals([6, 4, 2, 5], [$ePassNext['total'], $ePassNext['left'], $ePassNext['late'], $ePassNext['nextRank']], 'quatre dates passées, deux faites : deux en retard, la 5e à venir');

	}

	// Une livraison de carnet n'a pas de date, elle n'est jamais passée
	public function testLateNeverOnCount(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(self::TODAY));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));

		$ePassNext = $this->getNext($ePass);

		$this->assertEquals([4, 3, 0], [$ePassNext['total'], $ePassNext['left'], $ePassNext['late']], 'trois à faire, aucune passée');

	}

	// Le panneau « Résilier l'abonnement » nomme les livraisons comme la fiche, et ses conséquences les listent à la suite
	public function testCancelPanelWithoutCanceled(): void {

		$ePass = $this->subscribe($this->createOffer(), $this->getPaid(\Clock::date()));
		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::done($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 2)->first()['id'])), 'témoin : la 2e annulée');

		$ePassCancel = PassLib::getById($ePass['id']);
		PaymentLib::fill($ePassCancel);
		PassLib::fillCancel($ePassCancel);

		$cDeliveryEnd = $ePassCancel['cCancelEnd'];

		$this->assertEquals([1, 3, 4, 5], array_values($cDeliveryEnd->getColumn('position')), 'décor : la 1re faite, puis chaque livraison à faire sauf la dernière');
		$this->assertEquals([1, 2, 3, 4], array_values($cDeliveryEnd->getColumn('rank')), 'les fins proposées se nomment sans l\'annulée');

		$cDeliveryCanceled = $cDeliveryEnd->first()['effects']['cDeliveryCanceled'];

		$this->assertEquals([2, 3, 4, 5], array_values($cDeliveryCanceled->getColumn('rank')), 'résilié après la 1re, les livraisons annulées se suivent, de la 2e à la 5e');

	}

	// La même chose sur un carnet, dont les livraisons n'ont pas de date avant le geste
	public function testCountOfferWithoutCanceled(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(self::TODAY));
		$cDelivery = $this->getDeliveries($ePass);

		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($cDelivery->find(fn(Delivery $e) => $e['position'] === 1)->first()['id'])), 'témoin : la 1re annulée');

		$ePassRecord = $this->getRecordData($ePass);

		$this->assertEquals(3, $ePassRecord['deliveriesKept'], 'la fiche du carnet dit « sur 3 »');
		$this->assertTrue($ePassRecord['eDeliveryDue']->is($ePassRecord['eDeliveryNext']), 'un carnet donne à marquer sa prochaine livraison');
		$this->assertEquals([2, 1], [$ePassRecord['eDeliveryDue']['position'], $ePassRecord['eDeliveryDue']['rank']], 'la 2e, la première à faire, se lit 1re');

	}

	// La livraison à marquer est la plus ancienne dont la date est venue, et aucune avant sa date
	public function testDeliveryDue(): void {

		$ePass = $this->subscribeDates();

		$this->assertTrue($this->getRecordData($ePass)['eDeliveryDue']->empty(), 'avant le 3 décembre, rien à marquer');

		$this->setClock('2026-12-11');

		$ePassRecord = $this->getRecordData($ePass);
		$eDeliveryFirst = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

		$this->assertTrue($ePassRecord['eDeliveryDue']->is($eDeliveryFirst), 'le 11, la livraison du 3, en retard, passe avant celle du 10');
		$this->assertTrue($ePassRecord['eDeliveryDue']->isLate(), 'elle est en retard');

		$this->assertTrue(DeliveryLib::done($eDeliveryFirst));

		$eDeliverySecond = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();

		$this->assertTrue($this->getRecordData($ePass)['eDeliveryDue']->is($eDeliverySecond), 'faite, la suivante prend sa place');

	}

	// Ce que la liste d'une date pose sur chaque abonnement est ce que la fiche pose sur un seul (`fillRenew()`)
	public function testRenewedByPasses(): void {

		$eOffer = $this->createOfferDates();

		$ePass = $this->subscribe($eOffer, ['startAt' => self::DATE]);

		// L'horloge reste au 29 novembre, où l'offre propose encore ses dates : `DeliveryLib::done()` ne juge pas la date, la route le fait
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->first()));

		$this->assertRenewedLikeOne($ePass, 'en cours');

		// Il ne se renouvelle qu'à sa dernière livraison à faire (`Pass::isRunning()`)
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()));
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 3)->first()));

		$this->assertRenewedLikeOne($ePass, 'à sa dernière livraison');

		// Le renouvellement, comme le panneau le poste, le jeudi qui suit la 4e livraison du 24 décembre. La route exige la
		// fonctionnalité Abonnements, écrite sans build() comme dans `RenewTest::setUp()` : l'interrupteur refuse une
		// structure hors de `PassSetting::STRUCTURES`, refus qui n'est pas le sujet ; la transaction de la méthode la défait.
		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'doCreate', 'POST', [
			'offer' => $eOffer['id'],
			'from' => $ePass['id'],
			'customer' => $this->getCustomer()['id'],
			'startAt' => '2026-12-31',
			'price' => $eOffer['price'],
			'payments' => 1,
		]));

		if($this->assertDecorPresent(Pass::model()->whereOffer($eOffer)->count() === 2, 'le renouvellement est souscrit ('.get_class($action).')') === FALSE) {
			return;
		}

		$this->assertRenewedLikeOne($ePass, 'renouvelé');

		$cPass = new \Collection([$ePass['id'] => PassLib::getById($ePass['id'])]);
		PassLib::fillRenewedByPasses($cPass);

		$this->assertTrue($cPass[$ePass['id']]['renewed'], 'un abonnement plus récent du client sur l\'offre le renouvelle');

	}

	// Deux livraisons d'un carnet faites le même jour : chaque ligne de la liste de ce jour dit si le geste est ouvert
	public function testDateTwoDeliveriesOfOnePass(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(self::TODAY));

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()));
		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first()));

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', ['structure' => (string)$this->eStructure['id'], 'date' => self::TODAY])));
		$cDelivery = $data->cDelivery->find(fn(Delivery $e) => $e['pass']->is($ePass));

		if($this->assertDecorPresent($cDelivery->count() === 2, 'les deux livraisons faites le 29 novembre') === FALSE) {
			return;
		}

		$this->assertEquals([TRUE, TRUE], array_values($cDelivery->makeArray(fn(Delivery $e) => $e->acceptUndo())), 'les deux se remettent à livrer, l\'abonnement en ayant encore deux à faire');

	}

	// « Remettre à livrer » ferme son panneau, et sa fermeture relit la liste de la date ou la fiche qu'il couvre
	public function testUndoClosesPanel(): void {

		$ePass = $this->subscribeDates();
		$eDelivery = $this->getDeliveries($ePass)->first();

		$this->setClock(self::DATE);
		$this->assertTrue(DeliveryLib::done($eDelivery));

		$action = $this->runOpen(fn() => $this->runPage('pass/delivery', 'doUndo', 'POST', ['id' => (string)$eDelivery['id']]));

		$this->assertEquals(Delivery::PLANNED, DeliveryLib::getById($eDelivery['id'])['status'], 'la livraison est de nouveau à livrer');

		$data = $this->getViewData($action);
		$output = new \ReflectionMethod(\View::class, 'getOutput')->invoke($this->getView('pass/delivery', 'doUndo'), $data, NULL);

		$this->assertTrue(in_array(['qs', '#panel-pass-undo', [['setAttribute', ['data-close', 'reload']]]], $output['__instructions'], TRUE), 'la fermeture du panneau relit ce qu\'il couvre');
		$this->assertTrue(in_array(['js', [['closePanel', ['#panel-pass-undo']]]], $output['__instructions'], TRUE), 'le panneau se ferme');
		$this->assertFalse(isset($output['__redirect']), 'rien ne relit le panneau lui-même, refusé une fois le geste fait');

	}

	// La recherche gardée dans l'adresse revient dans le champ au rechargement du calque
	public function testDateSearch(): void {

		$this->subscribeDates();

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', ['structure' => (string)$this->eStructure['id'], 'date' => self::DATE, 'search' => 'Lambert'])));

		$this->assertEquals('Lambert', $data->search);

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', ['structure' => (string)$this->eStructure['id'], 'date' => self::DATE])));

		$this->assertEquals('', $data->search, 'sans recherche, le champ est vide');

	}

	private function getNext(Pass $ePass): Pass {

		$cPass = new \Collection([$ePass['id'] => PassLib::getById($ePass['id'])]);
		PassLib::fillNext($cPass);

		return $cPass[$ePass['id']];

	}

	private function assertRenewedLikeOne(Pass $ePass, string $message): void {

		$ePassOne = PassLib::getById($ePass['id']);
		PassLib::fillRenew($ePassOne);

		$cPass = new \Collection([$ePass['id'] => PassLib::getById($ePass['id'])]);
		PassLib::fillRenewedByPasses($cPass);

		$this->assertEquals(
			[$ePassOne['planned'], $ePassOne['done'], $ePassOne['renewed']],
			[$cPass[$ePass['id']]['planned'], $cPass[$ePass['id']]['done'], $cPass[$ePass['id']]['renewed']],
			$message
		);

	}

	private function createOfferDates(): Offer {

		$this->setClock(self::TODAY);

		return $this->createOffer([
			'name' => 'Panier du jeudi',
			'deliveries' => 4,
			'weekday' => 4,
		]);

	}

	private function subscribeDates(): Pass {

		$ePass = $this->subscribe($this->createOfferDates(), ['startAt' => self::DATE] + $this->getPaid(self::TODAY));

		$this->assertEquals(self::DATE, $this->getDeliveries($ePass)->first()['date'], 'décor : la première livraison tombe le 3 décembre');

		return $ePass;

	}

}
?>
