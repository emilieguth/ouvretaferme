<?php
namespace pass;

/**
 * Le décompte que le client lit sur la carte de son espace client et sur sa commande de souscription
 * (`SubscribeUi::getFigures()`, sur `PassLib::fillNext()`). Tant qu'une livraison reste à faire, quel que soit l'état de
 * l'abonnement, ce qui reste prend la place du rang sous la prochaine livraison, ou sous « Livraisons » sans date à
 * venir, et les livraisons dues à des dates passées s'y disent, sans « dont » quand c'est tout le reste. Quand il ne
 * reste rien, la carte dit ce qu'elle disait avant le reste.
 *
 * Le texte se juge parce qu'il est la règle : un chiffre au mauvais endroit ou un accord faux ne se voit qu'à la lecture.
 *
 * L'horloge part du dimanche 29 novembre 2026, et l'offre livre chaque jeudi à partir du 3 décembre.
 *
 * Lancement : dev/test package=pass file=PassFigures
 */
class PassFiguresTest extends PassFixtureTest {

	const TODAY = '2026-11-29';
	const DATE = '2026-12-03';

	// Six jeudis, les deux premiers faits, le 3e et le 4e passés sans être retirés, deux à venir
	public function testLateDeliveries(): void {

		$ePass = $this->subscribeThursdays(6);
		$this->done($ePass, [1, 2]);

		$this->setClock('2026-12-25');

		$this->assertEquals([
			'Prochaine livraison · '.$this->getDate('2026-12-31').' · 4 restantes sur 6, dont 2 à des dates passées',
			'Dernière livraison · '.$this->getDate('2027-01-07'),
		], $this->getFigures($ePass), 'le reste compte les livraisons encore dues à une date passée, et le dit');

		$this->setClock('2026-12-18');

		$this->assertEquals([
			'Prochaine livraison · '.$this->getDate('2026-12-24').' · 4 restantes sur 6, dont 1 à une date passée',
			'Dernière livraison · '.$this->getDate('2027-01-07'),
		], $this->getFigures($ePass), 'une seule passée, au singulier');

	}

	// Toutes les livraisons dues sont passées : aucune date à venir, le reste se lit sous « Livraisons », et tout le
	// reste tombe à des dates passées, sans « dont »
	public function testOnlyLateDeliveries(): void {

		$ePass = $this->subscribeThursdays(6);
		$this->done($ePass, [1, 2, 3, 4]);

		$this->setClock('2027-01-08');

		$this->assertEquals([
			'Livraisons · 2 restantes sur 6, à des dates passées',
			'Dernière livraison · '.$this->getDate('2027-01-07'),
		], $this->getFigures($ePass));

	}

	// Deux livraisons le même jour : la prochaine n'est pas la dernière, son rang le dit
	public function testLastByRank(): void {

		$ePass = $this->subscribeThursdays(2);

		$eDeliverySecond = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 2)->first();
		// Écrit sans build() : le décalage d'une livraison (`DeliveryLib::move()`) accepte une date qui porte déjà une
		// livraison de l'abonnement, son panneau la signale sans la refuser ; seul compte ici l'état qu'il laisse
		Delivery::model()->update($eDeliverySecond, ['date' => self::DATE]);

		$this->assertEquals([
			'Prochaine livraison · '.$this->getDate(self::DATE).' · 2 restantes sur 2',
			'Dernière livraison · '.$this->getDate(self::DATE),
		], $this->getFigures($ePass));

	}

	// La prochaine est la dernière : une seule tuile, le reste dessous
	public function testNextIsLast(): void {

		$ePass = $this->subscribeThursdays(6);
		$this->done($ePass, [1, 2, 3, 4, 5]);

		$this->assertEquals([
			'Dernière livraison · '.$this->getDate('2027-01-07').' · 1 restante sur 6',
		], $this->getFigures($ePass));

	}

	// Un carnet n'a pas de date à venir : le reste se lit sous « Livraisons »
	public function testCount(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 10]), ['startAt' => NULL]);
		$this->done($ePass, [1, 2]);

		$this->assertEquals([
			'Livraisons · 8 restantes sur 10',
		], $this->getFigures($ePass));

	}

	// Quand il ne reste rien, la carte dit ce qu'elle disait avant le reste
	public function testNothingLeft(): void {

		$ePassClosed = $this->subscribeThursdays(2);
		$this->done($ePassClosed, [1, 2]);

		$this->assertEquals([
			'Dernière livraison · '.$this->getDate('2026-12-10'),
		], $this->getFigures($ePassClosed), 'terminé, la dernière livraison seule');

		$ePassCanceled = $this->subscribeThursdays(2);
		$this->done($ePassCanceled, [1]);
		$this->cancel($ePassCanceled, 1);

		if($this->assertDecorPresent(PassLib::getById($ePassCanceled['id'])['status'] === Pass::CANCELED, 'résilié après sa 1re livraison faite, il ne garde rien à faire') === FALSE) {
			return;
		}

		$this->assertEquals([
			'Livraisons · 1 sur 1',
			'Dernière livraison · '.$this->getDate(self::DATE),
		], $this->getFigures($ePassCanceled), 'résilié, ses livraisons faites');

	}

	// Résilié en gardant deux livraisons à faire, il reste en cours jusqu'à la dernière (`PassLib::cancel()`)
	public function testCanceledWithDeliveriesKept(): void {

		$ePass = $this->subscribeThursdays(6);
		$this->done($ePass, [1]);
		$this->cancel($ePass, 3);

		$ePassRead = PassLib::getById($ePass['id']);

		if($this->assertDecorPresent($ePassRead['status'] === Pass::ACTIVE and $ePassRead['canceledAt'] !== NULL, 'résilié, en cours tant qu\'il garde des livraisons à faire') === FALSE) {
			return;
		}

		$this->assertEquals([
			'Prochaine livraison · '.$this->getDate('2026-12-10').' · 2 restantes sur 3',
			'Dernière livraison · '.$this->getDate('2026-12-17'),
		], $this->getFigures($ePass));

	}

	// Résilié en gardant sa seule 1re livraison, que le client n'est pas venu chercher à sa date
	public function testCanceledWithLateDeliveryKept(): void {

		$ePass = $this->subscribeThursdays(6);
		$this->cancel($ePass, 1);

		$ePassRead = PassLib::getById($ePass['id']);

		if($this->assertDecorPresent($ePassRead['status'] === Pass::ACTIVE and $ePassRead['canceledAt'] !== NULL, 'résilié, en cours tant qu\'il garde sa 1re livraison à faire') === FALSE) {
			return;
		}

		$this->setClock('2026-12-08');

		$this->assertEquals([
			'Livraisons · 1 restante sur 1, à une date passée',
			'Dernière livraison · '.$this->getDate(self::DATE),
		], $this->getFigures($ePass), 'sa seule livraison restante tombe à une date passée, sans « dont »');

	}

	private function subscribeThursdays(int $deliveries): Pass {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer([
			'name' => 'Panier du jeudi',
			'deliveries' => $deliveries,
			'weekday' => 4,
		]), ['startAt' => self::DATE]);

		$this->assertEquals(self::DATE, $this->getDeliveries($ePass)->first()['date'], 'décor : la première livraison tombe le 3 décembre');

		return $ePass;

	}

	// L'horloge reste avant les dates : `DeliveryLib::done()` ne juge pas la date, la route le fait
	private function done(Pass $ePass, array $positions): void {

		foreach($positions as $position) {
			$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first()), 'décor : la livraison '.$position.' faite');
		}

	}

	// La résiliation qui garde les livraisons jusqu'à la position `$end`, comme le panneau « Résilier l'abonnement »
	private function cancel(Pass $ePass, int $end): void {

		$eDeliveryEnd = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $end)->first();

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => '',
			'cancelEnd' => $eDeliveryEnd['id'],
		])), 'décor : résilié après la livraison '.$end);

	}

	/**
	 * Les chiffres de l'abonnement relu comme l'espace client le lit, un par tuile : son intitulé, sa valeur et sa ligne
	 * secondaire.
	 */
	private function getFigures(Pass $ePass): array {

		$cPass = new \Collection([$ePass['id'] => PassLib::getById($ePass['id'])]);
		PassLib::fillNext($cPass);

		return array_map(function(string $figure) {
			preg_match_all('/<span[^>]*>(.*?)<\/span>/', $figure, $spans);
			return implode(' · ', $spans[1]);
		}, SubscribeUi::getFigures($cPass[$ePass['id']]));

	}

	private function getDate(string $date): string {
		return ucfirst(PassUi::getDate($date));
	}

}
?>
