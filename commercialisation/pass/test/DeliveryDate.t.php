<?php
namespace pass;

/**
 * Une date compte la même chose partout (lot S2-9u) :
 *
 * - la tuile d'une date à venir compte les lignes de sa liste de préparation, livrées comprises, et l'intro de
 *   « Créer les ventes » les mêmes, ventes à créer et lignes repliées sous leur motif ;
 *   une date à venir qui porte aussi une livraison restée sur la date fermée de son offre la compte comme une ligne ;
 * - la tuile d'une date passée compte ce qui reste à marquer, et une date passée sans rien à marquer n'a pas de tuile ;
 * - la fiche d'un abonnement ouverte depuis la liste de préparation d'une date y ramène, et la liste des abonnements
 *   reste le retour sans origine, avec une origine inconnue ou une date invalide.
 *
 * L'horloge est le samedi 5 décembre 2026, et l'offre livre chaque jeudi à partir du 3 décembre.
 *
 * Lancement : dev/test package=pass file=DeliveryDate
 */
class DeliveryDateTest extends PassFixtureTest {

	const TODAY = '2026-12-05';
	const PAST = '2026-12-03';
	const NEXT = '2026-12-10';

	private Offer $eOffer;

	public function testLateDates(): void {

		[$cPass] = $this->subscribeAll(3);

		// Une seule des trois livraisons du 3 décembre est marquée
		$this->assertTrue(DeliveryLib::done($this->getDelivery($cPass->first(), self::PAST)));

		$lateDates = DeliveryLib::getLateDates($this->eStructure, new \Collection());

		$this->assertEquals(['open' => 2, 'closed' => 0], $lateDates[self::PAST] ?? [], 'la tuile du 3 décembre compte les deux livraisons à marquer');

		$data = $this->getDateData(self::PAST);
		$this->assertEquals(3, $data->cDelivery->count(), 'la liste de préparation du 3 décembre garde ses trois lignes');

		foreach($cPass as $ePass) {
			$eDelivery = $this->getDelivery($ePass, self::PAST);
			if($eDelivery['status'] === Delivery::PLANNED) {
				$this->assertTrue(DeliveryLib::done($eDelivery));
			}
		}

		$this->assertFalse(array_key_exists(self::PAST, DeliveryLib::getLateDates($this->eStructure, new \Collection())), 'tout marqué, la date passée n\'a plus de tuile');
		$this->assertFalse(array_key_exists(self::PAST, DeliveryLib::getNextDates($this->eStructure, new \Collection(), 100)), 'une date passée n\'est pas une prochaine livraison');

	}

	public function testNextDateEqualsPanelAndSales(): void {

		[$cPass] = $this->subscribeAll(3);

		$passes = $cPass->getIds();
		$ePassDone = $cPass[$passes[0]];
		$ePassSale = $cPass[$passes[1]];

		// Une livraison du 10 marquée d'avance, comme on en trouve en dev, et deux ventes créées d'avance
		$this->assertTrue(DeliveryLib::done($this->getDelivery($ePassDone, self::NEXT)));
		$this->assertEquals(2, DeliveryLib::createSales($this->eStructure, self::NEXT));

		// Un quatrième abonné, dont la vente est à créer
		$this->subscribe($this->eOffer, ['startAt' => self::NEXT], $this->createCustomer('Dora', 'Quatre'));

		$nextDates = DeliveryLib::getNextDates($this->eStructure, new \Collection(), 100);
		$this->assertEquals(['open' => 3, 'done' => 1, 'closed' => 0], $nextDates[self::NEXT] ?? [], 'la tuile du 10 sépare les trois abonnés attendus de celui qui est livré');

		$this->assertEquals(4, $this->getDateData(self::NEXT)->cDelivery->count(), 'la liste de préparation du 10 a quatre lignes');

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'createSales', 'GET', $this->getInput(self::NEXT))));

		$this->assertEquals(1, $data->cDelivery->count(), 'une vente à créer');
		$this->assertEquals(3, $data->cDeliveryOther->count(), 'trois lignes repliées');
		$this->assertEquals(4, $data->cDelivery->count() + $data->cDeliveryOther->count(), 'l\'intro compte les lignes de la tuile');

		$this->assertEquals(1, $data->cDeliveryOther->find(fn(Delivery $e) => $e['status'] === Delivery::DONE)->count(), 'déjà livrée, avec sa vente');
		$this->assertEquals(2, $data->cDeliveryOther->find(fn(Delivery $e) => $e['status'] === Delivery::PLANNED and $e['sale']->notEmpty())->count(), 'ventes déjà créées');
		$this->assertTrue($data->cDeliveryOther->find(fn(Delivery $e) => $e['pass']->is($ePassSale))->notEmpty());

	}

	// Une date à venir qui porte une livraison à faire et une livraison restée sur la date fermée de son offre : la
	// tuile les sépare, reste pour la seconde quand la première est faite, et part quand elle est annulée
	public function testNextDateWithClosedOffer(): void {

		$this->subscribeAll(1);

		$this->setClock('2026-11-29');

		$eOfferClosed = $this->createOffer([
			'name' => 'Panier fermé le 10',
			'deliveries' => 4,
			'weekday' => 4,
		]);
		// Réglée à la souscription, donc facturée : sa livraison s'annule (`Delivery::acceptCancel()`)
		$this->subscribe($eOfferClosed, ['startAt' => self::PAST] + $this->getPaid('2026-11-29'), $this->createCustomer('Client', 'Fermé'));

		// Écrit sans DeliveryLib::closeDate(), qui reporterait la livraison : elle reste sur la date fermée, comme celle
		// d'un abonnement résilié
		Offer::model()->update($eOfferClosed, ['closedDates' => [self::NEXT]]);

		$this->setClock(self::TODAY);

		$cOffer = new \Collection([
			$this->eOffer['id'] => $this->loadOffer($this->eOffer),
			$eOfferClosed['id'] => $this->loadOffer($eOfferClosed),
		]);

		$this->assertEquals(['open' => 1, 'done' => 0, 'closed' => 1], DeliveryLib::getNextDates($this->eStructure, $cOffer, 100)[self::NEXT] ?? [], 'la tuile sépare la livraison à faire de celle de la date fermée, à annuler');
		$this->assertEquals(2, $this->getDateData(self::NEXT)->cDelivery->count(), 'la liste de préparation montre les deux');

		// La livraison à faire marquée, la date ne porte plus que la livraison à annuler : sa tuile reste, et ne part
		// qu'avec elle
		$ePass = Pass::model()->select(Pass::getSelection())->whereOffer($this->eOffer)->get();
		$this->assertTrue(DeliveryLib::done($this->getDelivery($ePass, self::NEXT)));

		$this->assertEquals(['open' => 0, 'done' => 1, 'closed' => 1], DeliveryLib::getNextDates($this->eStructure, $cOffer, 100)[self::NEXT] ?? [], 'la tuile reste tant qu\'une livraison est à annuler');

		$ePassClosed = Pass::model()->select(Pass::getSelection())->whereOffer($eOfferClosed)->get();
		$this->assertTrue(DeliveryLib::cancel($this->getDelivery($ePassClosed, self::NEXT)));

		$this->assertFalse(array_key_exists(self::NEXT, DeliveryLib::getNextDates($this->eStructure, $cOffer, 100)), 'la livraison annulée, la date n\'a plus de tuile');

	}

	// Une date passée garde sa tuile tant qu'une livraison y reste à annuler, comme une prochaine date
	public function testLateDateWithClosedOffer(): void {

		[$cPass] = $this->subscribeAll(1);

		$this->setClock('2026-11-29');

		$eOfferClosed = $this->createOffer([
			'name' => 'Panier fermé le 3',
			'deliveries' => 4,
			'weekday' => 4,
		]);
		// Réglée à la souscription, donc facturée : sa livraison s'annule (`Delivery::acceptCancel()`)
		$this->subscribe($eOfferClosed, ['startAt' => self::PAST] + $this->getPaid('2026-11-29'), $this->createCustomer('Client', 'Fermé'));

		// Écrit sans DeliveryLib::closeDate(), qui reporterait la livraison : elle reste sur la date fermée
		Offer::model()->update($eOfferClosed, ['closedDates' => [self::PAST]]);

		$this->setClock(self::TODAY);

		$cOffer = new \Collection([
			$this->eOffer['id'] => $this->loadOffer($this->eOffer),
			$eOfferClosed['id'] => $this->loadOffer($eOfferClosed),
		]);

		$this->assertEquals(['open' => 1, 'closed' => 1], DeliveryLib::getLateDates($this->eStructure, $cOffer)[self::PAST] ?? [], 'la tuile sépare la livraison à marquer de celle à annuler');

		$this->assertTrue(DeliveryLib::done($this->getDelivery($cPass->first(), self::PAST)));

		$this->assertEquals(['open' => 0, 'closed' => 1], DeliveryLib::getLateDates($this->eStructure, $cOffer)[self::PAST] ?? [], 'tout marqué, la tuile reste pour la livraison à annuler');

		$ePassClosed = Pass::model()->select(Pass::getSelection())->whereOffer($eOfferClosed)->get();
		$this->assertTrue(DeliveryLib::cancel($this->getDelivery($ePassClosed, self::PAST)));

		$this->assertFalse(array_key_exists(self::PAST, DeliveryLib::getLateDates($this->eStructure, $cOffer)), 'la livraison annulée, la date n\'a plus de tuile');

	}

	public function testBack(): void {

		[$cPass] = $this->subscribeAll(1);
		$ePass = $cPass->first();

		$getBack = fn(array $input) => $this->getViewData($this->runOpen(fn() => $this->runPage('pass/pass', '/abonnement/{id}', 'GET', ['id' => (string)$ePass['id']] + $input)))->back;

		$this->assertEquals(DeliveryUi::urlDate($this->eStructure, self::NEXT), $getBack(['origin' => 'delivery', 'date' => self::NEXT]), 'ouverte depuis la liste de préparation, la fiche y ramène');
		$this->assertEquals(NULL, $getBack([]), 'sans origine, la liste des abonnements');
		$this->assertEquals(NULL, $getBack(['origin' => 'sale', 'date' => self::NEXT]), 'une origine inconnue est ignorée');
		$this->assertEquals(NULL, $getBack(['origin' => 'delivery', 'date' => '2026-13-45']), 'une date invalide est ignorée');
		$this->assertEquals(NULL, $getBack(['origin' => 'delivery']), 'sans date, la liste des abonnements');

	}

	/**
	 * `$number` abonnés neufs à l'offre du jeudi, à partir du 3 décembre, l'horloge au 5 décembre.
	 *
	 * @return array{0: \Collection}
	 */
	private function subscribeAll(int $number): array {

		$this->setClock('2026-11-29');

		$this->eOffer = $this->createOffer([
			'name' => 'Panier du jeudi',
			'deliveries' => 4,
			'weekday' => 4,
		]);

		$cPass = new \Collection();

		for($position = 1; $position <= $number; $position++) {
			$ePass = $this->subscribe($this->eOffer, ['startAt' => self::PAST], $this->createCustomer('Client', 'Numéro '.$position));
			$cPass[$ePass['id']] = $ePass;
		}

		$this->setClock(self::TODAY);

		return [$cPass];

	}

	private function getDelivery(Pass $ePass, string $date): Delivery {

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['date'] === $date)->first();
		$this->assertTrue($eDelivery !== NULL, 'décor : une livraison le '.$date);

		return $eDelivery;

	}

	private function getDateData(string $date): \stdClass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('pass/delivery', 'date', 'GET', $this->getInput($date))));
	}

	private function getInput(string $date): array {

		return [
			'structure' => (string)$this->eStructure['id'],
			'date' => $date,
		];

	}

	/** Un particulier neuf de la structure du décor, nommé par `CustomerLib::fillName()` comme à la saisie. */
	private function createCustomer(string $firstName, string $lastName): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => 'pass-delivery-date-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

}
?>
