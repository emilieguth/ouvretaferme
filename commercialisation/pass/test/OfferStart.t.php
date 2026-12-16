<?php
namespace pass;

/**
 * La période et le délai d'une offre à rythme, qui bornent la première livraison d'un abonné (lot S1-p) :
 *
 * - les premières livraisons proposées partent au plus tôt d'aujourd'hui plus le délai et du début de la période, et
 *   s'arrêtent à sa fin ; les livraisons suivantes ne sont pas bornées ;
 * - une offre où plus aucune ne tombe est close : l'ajout d'un abonné est refusé ;
 * - le tunnel refuse une fin avant le début, une période sans jour du rythme et une offre qui naîtrait close, et
 *   oublie la période et le délai hors d'un rythme ;
 * - « Modifier » change la période et le délai d'une offre souscrite sans toucher au rythme.
 *
 * L'horloge est le dimanche 29 novembre 2026, et l'offre livre chaque jeudi.
 *
 * Lancement : dev/test package=pass file=OfferStart
 */
class OfferStartTest extends PassFixtureTest {

	const TODAY = '2026-11-29';

	// L'offre à rythme du tunnel, livrée le jeudi
	const RHYTHM = [
		'name' => 'Panier du jeudi',
		'type' => Offer::DATES,
		'deliveries' => 6,
		'frequency' => Offer::W1,
		'weekday' => 4,
		'dates' => NULL,
		'price' => 30.0,
		'paymentMode' => Offer::SUBSCRIPTION,
	];

	public function testWithoutBounds(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);

		$this->assertEquals(NULL, $eOffer['startsStartAt']);
		$this->assertEquals(NULL, $eOffer['startsEndAt']);
		$this->assertEquals(NULL, $eOffer['startsDelay']);
		$this->assertEquals(['2026-12-03', '2026-12-10', '2026-12-17', '2026-12-24'], OfferLib::getStarts($eOffer), 'sans bornes, les quatre prochains jeudis');

	}

	// Le renouvellement d'un abonnement (`after`) : les premières livraisons d'après la dernière du carnet en cours
	public function testAfter(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(self::RHYTHM);

		$this->assertEquals(['2026-12-24', '2026-12-31', '2027-01-07', '2027-01-14'], OfferLib::getStarts($eOffer, '2026-12-17'), 'les jeudis d\'après le jeudi 17');
		$this->assertEquals(['2026-12-03', '2026-12-10', '2026-12-17', '2026-12-24'], OfferLib::getStarts($eOffer, '2026-11-26'), 'un carnet fini avant aujourd\'hui ne recule pas les dates');

		$eOfferDelay = $this->createOffer(['startsDelay' => 7] + self::RHYTHM);
		$this->assertEquals(['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'], OfferLib::getStarts($eOfferDelay, '2026-12-03'), 'le délai l\'emporte sur une dernière livraison plus proche');

		// L'offre naît avant sa première date, qui est passée aujourd'hui
		$this->setClock('2026-11-15');

		$eOfferList = $this->createOffer([
			'deliveries' => 4,
			'frequency' => '',
			'weekday' => NULL,
			'dates' => ['2026-11-19', '2026-12-03', '2026-12-17', '2027-01-07'],
		] + self::RHYTHM);

		$this->setClock(self::TODAY);

		$this->assertEquals(['2027-01-07'], OfferLib::getStarts($eOfferList, '2026-12-17'), 'une liste, les dates d\'après la dernière livraison');
		$this->assertEquals(['2026-12-03', '2026-12-17', '2027-01-07'], OfferLib::getStarts($eOfferList, '2026-11-01'), 'une liste, jamais une date passée');
		$this->assertEquals([], OfferLib::getStarts($eOfferList, '2027-01-07'), 'une liste épuisée n\'a plus de première livraison');

	}

	public function testDelay(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['startsDelay' => 7] + self::RHYTHM);

		// Le jeudi 3 décembre tombe avant le dimanche 6
		$this->assertEquals(['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'], OfferLib::getStarts($eOffer));

	}

	public function testStartInFuture(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['startsStartAt' => '2027-01-01', 'startsDelay' => 2] + self::RHYTHM);

		$this->assertTrue($eOffer->isOpen(), 'une période qui n\'a pas commencé laisse l\'offre ouverte');
		$this->assertEquals(['2027-01-07', '2027-01-14', '2027-01-21', '2027-01-28'], OfferLib::getStarts($eOffer));

	}

	public function testEndCutsAndFollowingDeliveriesNotBounded(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['startsEndAt' => '2026-12-17'] + self::RHYTHM);

		$this->assertEquals(['2026-12-03', '2026-12-10', '2026-12-17'], OfferLib::getStarts($eOffer));

		// Six livraisons depuis la dernière première livraison possible, la dernière après la fin de la période
		$this->assertEquals(
			['2026-12-17', '2026-12-24', '2026-12-31', '2027-01-07', '2027-01-14', '2027-01-21'],
			OfferLib::getDates($eOffer, '2026-12-17')
		);

	}

	// Une seule date reste, puis aucune : l'offre est close et l'ajout d'un abonné refusé
	public function testClosed(): void {

		$this->setClock('2027-01-20');

		$eOffer = $this->createOffer(['startsStartAt' => '2026-12-01', 'startsEndAt' => '2027-01-28', 'startsDelay' => 2] + self::RHYTHM);

		$this->assertEquals(['2027-01-28'], OfferLib::getStarts($eOffer), 'le jeudi 21 tombe avant le vendredi 22');
		$this->assertTrue($eOffer->isOpen());

		$this->setClock('2027-01-29');

		$this->assertEquals([], OfferLib::getStarts($eOffer));
		$this->assertFalse($eOffer->isOpen());
		// La structure du décor n'a pas la fonctionnalité Abonnements : `acceptSubscribe()` fermé par l'offre se voit
		// dans Chrome sur une structure ouverte, ici seule la date refusée le prouve
		$this->assertFalse($eOffer->acceptSubscribe());

		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(['startAt'], ['startAt' => '2027-01-28'], new \PropertyList('create'));

		$this->assertTrue($fw->has('Pass::startAt.offered'), 'une date sortie de la période est refusée');

	}

	public function testRefusals(): void {

		$this->setClock(self::TODAY);

		$this->assertTrue($this->build(['startsStartAt' => '2026-12-10', 'startsEndAt' => '2026-12-03'])->has('Offer::startsEndAt.order'), 'fin avant le début');
		$this->assertTrue($this->build(['startsStartAt' => '2026-12-04', 'startsEndAt' => '2026-12-09'])->has('Offer::startsEndAt.weekday'), 'aucun jeudi entre le vendredi et le mercredi');
		$this->assertTrue($this->build(['startsEndAt' => '2026-12-05', 'startsDelay' => 7])->has('Offer::startsDelay.open'), 'plus aucun jeudi avant la fin, délai compté');
		$this->assertTrue($this->build(['startsEndAt' => '2026-11-20'])->has('Offer::startsDelay.open'), 'une fin passée');
		$this->assertTrue($this->build(['startsDelay' => -1])->has('Offer::startsDelay.check'), 'un délai négatif');

		$fw = $this->build(['startsStartAt' => '2026-12-03', 'startsEndAt' => '2026-12-03', 'startsDelay' => 4]);
		$this->assertTrue($fw->ok(), 'un seul jeudi, à quatre jours : '.json_encode($fw->get()));

	}

	// Hors d'un rythme, la période et le délai postés sont oubliés
	public function testOnlyRhythm(): void {

		$this->setClock(self::TODAY);

		$starts = ['startsStartAt' => '2026-12-01', 'startsEndAt' => '2026-12-31', 'startsDelay' => 3];

		$eOfferList = $this->createOffer($starts + [
			'deliveries' => 2,
			'frequency' => '',
			'weekday' => NULL,
			'dates' => ['2026-12-02', '2026-12-09'],
		] + self::RHYTHM);

		$eOfferCount = $this->createOffer($starts + ['type' => Offer::COUNT, 'deliveries' => 3] + self::RHYTHM);

		foreach(['liste' => $eOfferList, 'nombre' => $eOfferCount] as $label => $eOffer) {

			$this->assertEquals(NULL, $eOffer['startsStartAt'], $label);
			$this->assertEquals(NULL, $eOffer['startsEndAt'], $label);
			$this->assertEquals(NULL, $eOffer['startsDelay'], $label);
			$this->assertTrue($eOffer->acceptUpdate(), $label.' : « Modifier » s\'ouvre aussi sans rythme');

		}

	}

	// « Modifier » rouvre une offre souscrite et close, sans toucher au rythme
	public function testUpdate(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['startsEndAt' => '2026-12-03'] + self::RHYTHM);
		$this->subscribe($eOffer);

		$this->setClock('2026-12-04');

		$this->assertFalse($eOffer->isOpen());
		$this->assertTrue($eOffer->acceptUpdate());

		OfferLib::fillPasses($eOffer);
		$properties = OfferLib::getPropertiesUpdate()($eOffer);

		$fw = new \FailWatch();

		$eOffer->build($properties, [
			'name' => self::RHYTHM['name'],
			'startsStartAt' => '',
			'startsEndAt' => '2027-01-28',
			'startsDelay' => '2',
			'frequency' => Offer::W2,
			'deliveries' => 12,
			'price' => '30',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		OfferLib::update($eOffer, $properties);

		$eOffer = $this->loadOffer($eOffer);

		$this->assertEquals(NULL, $eOffer['startsStartAt']);
		$this->assertEquals('2027-01-28', $eOffer['startsEndAt']);
		$this->assertEquals(2, $eOffer['startsDelay']);
		$this->assertEquals(Offer::W1, $eOffer['frequency'], 'le rythme posté est ignoré');
		$this->assertEquals(6, $eOffer['deliveries']);
		$this->assertEquals(30.0, $eOffer['price']);
		$this->assertTrue($eOffer->isOpen());
		$this->assertEquals(['2026-12-10', '2026-12-17', '2026-12-24', '2026-12-31'], OfferLib::getStarts($eOffer));

		// Une période close de nouveau est refusée
		$fw = new \FailWatch();

		$eOffer->build(['startsStartAt', 'startsEndAt', 'startsDelay'], ['startsStartAt' => '', 'startsEndAt' => '2026-12-05', 'startsDelay' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->has('Offer::startsDelay.open'));

	}

	// La route ne s'ouvre qu'aux structures du package, l'offre lue en base portant la sienne
	public function testUpdateRouteRefused(): void {

		$this->setClock(self::TODAY);

		$eOffer = $this->createOffer(['startsEndAt' => '2026-12-17'] + self::RHYTHM);

		$action = $this->runPage('pass/offer', 'doUpdate', 'POST', [
			'id' => (string)$eOffer['id'],
			'structure' => (string)\pass\PassSetting::STRUCTURES[0],
			'startsEndAt' => '2027-06-30',
		]);

		$this->assertTrue($action instanceof \NotExistsAction, 'l\'offre d\'une structure fermée n\'existe pas, quelle que soit la structure postée');
		$this->assertEquals('2026-12-17', $this->loadOffer($eOffer)['startsEndAt'], 'rien n\'est écrit');

	}

	// Le tunnel entier, comme `offer:doCreate` le construit : les dates avant la période et le délai
	private function build(array $input): \FailWatch {

		$eOffer = new Offer([
			'structure' => $this->eStructure,
		]);

		$fw = new \FailWatch();

		$eOffer->build(OfferLib::getPropertiesCreate(), $input + self::RHYTHM, new \PropertyList('create'));

		return $fw;

	}

}
?>
