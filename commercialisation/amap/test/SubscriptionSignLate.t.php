<?php
namespace amap;

/**
 * Un brouillon signé après une ou plusieurs de ses distributions : la signature n'engage que les
 * dates à partir du jour où elle a lieu (`SubscriptionLib::getSignedFrom()`).
 *
 * Relevé à la contre-recette du 05/12 : le panneau d'un brouillon écrit avant la première
 * distribution annonçait encore cette date passée dans son nombre de livraisons et son montant, et
 * la signature l'écrivait, facturée et comptée livrée, alors qu'aucune vente ne la servira plus (R7).
 *
 * Ce qui s'y prouve :
 * 1. la signature retire les lignes passées, commence le jour même et compte les distributions
 *    d'avant comme celles d'avant l'entrée ; le montant de la fiche ne les facture pas ;
 * 2. le panneau annonce ce que la signature écrira, nombre et montant ;
 * 3. la distribution du jour de la signature reste engagée ;
 * 4. un brouillon qui ne retient que des dates passées ne se signe plus, ni par la route ni par la
 *    roue de sa rangée sur la page du contrat ;
 * 5. la fiche du brouillon compte les dates que la signature engagerait ce jour, pour dire quand il
 *    ne reste rien à signer, et garde le montant de toutes ses lignes, celui de ses échéances.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit jeudis à un panier de 3,50 €, le brouillon
 * posé au nom du producteur sur toutes les dates, puis l'horloge avancée.
 *
 * Lancement : dev/test package=amap file=SubscriptionSignLate
 */
class SubscriptionSignLateTest extends SubscriptionFixtureTest {

	public function testTheSignatureLeavesThePassedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(8, SubscriptionDistributionLib::countBySubscription($eSubscription)[SubscriptionDistribution::KEPT], 'témoin : le brouillon ne retient pas les huit dates');

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));
		$signedAt = new \DateTimeImmutable($first)->modify('+2 days')->format('Y-m-d');

		$this->setClock($signedAt.' 10:00:00');

		$this->connect($this->userProducer);
		SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id']), $this->consent());

		$eSubscriptionSigned = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'le brouillon signé après sa première distribution n\'est pas signé');
		$this->assertEquals($signedAt, $eSubscriptionSigned['startAt'], 'la souscription ne commence pas le jour de la signature');

		$this->assertEquals([], $this->datesBefore($eSubscriptionSigned, $signedAt), 'la signature garde une distribution passée');
		$this->assertEquals(7, SubscriptionDistributionLib::countBySubscription($eSubscriptionSigned)[SubscriptionDistribution::KEPT], 'la signature n\'engage pas les sept dates qui restent');

		$this->assertEquals([0, 1], [$eSubscriptionSigned['absencesSigned'], $eSubscriptionSigned['absencesBefore']], 'la distribution passée ne compte pas comme une distribution d\'avant l\'entrée');

		$this->assertEquals([7, 24.5], $this->billed($eSubscriptionSigned), 'la fiche de la souscription signée facture la distribution passée');

	}

	public function testThePanelAnnouncesWhatTheSignatureWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, $cDistribution);

		$second = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$signedAt = new \DateTimeImmutable($second)->modify('+1 day')->format('Y-m-d');

		$this->setClock($signedAt.' 10:00:00');

		$this->connect($this->userProducer);

		$data = $this->signData($eSubscription);

		$this->assertEquals(
			[6, 6, 21.0, $signedAt],
			[$data->counts[SubscriptionDistribution::KEPT], $data->e['billedDistributions'], $data->e['amountShown'], $data->e['startAt']],
			'le panneau n\'annonce pas les six distributions qui restent, ni leur montant'
		);

		$this->assertEquals(6, $data->cSubscriptionDistribution->count(), 'le panneau compte ses dates sur des lignes passées');

		// Rien n'est écrit par le panneau : le brouillon garde ses huit lignes jusqu'à la signature.
		$this->assertEquals(8, SubscriptionDistributionLib::countBySubscription($eSubscription)[SubscriptionDistribution::KEPT], 'le panneau retire les lignes du brouillon');

		SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id']), $this->consent());

		$this->assertEquals([6, 21.0], $this->billed(SubscriptionLib::getById($eSubscription['id'])), 'la signature n\'écrit pas ce que le panneau annonçait');

	}

	/** Témoin de la borne : le jour même, les ventes de la distribution naissent encore. */
	public function testTheDistributionOfTheDayStaysEngaged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, $cDistribution);

		$first = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$this->setClock($first.' 08:00:00');

		$this->connect($this->userProducer);
		SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id']), $this->consent());

		$eSubscriptionSigned = SubscriptionLib::getById($eSubscription['id']);

		$this->assertEquals([Subscription::SIGNED, $first], [$eSubscriptionSigned['status'], $eSubscriptionSigned['startAt']], 'le brouillon signé le jour de sa première distribution ne commence pas ce jour-là');
		$this->assertEquals([8, 28.0], $this->billed($eSubscriptionSigned), 'la distribution du jour de la signature sort de la souscription');

	}

	public function testADraftOfPassedDatesOnlyIsNotSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, [$eDistributionFirst['id']]));

		$this->assertTrue(SubscriptionLib::getById($eSubscription['id'])->acceptSign(), 'témoin : le brouillon d\'une seule date ne se signe pas avant elle');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertFalse(SubscriptionLib::getById($eSubscription['id'])->acceptSign(), 'un brouillon qui ne retient qu\'une date passée se signe encore');

		// La roue de la rangée pose la même question que le panneau, et non le compte de toutes les
		// dates que la page du contrat lit.
		$eContractRead = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'])->eContract;

		$this->assertTrue($eContractRead['cSubscription']->offsetExists($eSubscription['id']), 'témoin : la page du contrat ne liste pas le brouillon');
		$this->assertFalse(
			array_key_exists('sign', SubscriptionUi::getLineGestures($eContractRead['cSubscription'][$eSubscription['id']], Subscription::PRODUCER)),
			'la roue de la rangée offre la signature d\'un brouillon qui ne retient qu\'une date passée'
		);

		$this->assertEquals(
			[\NotExpectedAction::class],
			array_slice((array)$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 0, 1),
			'la route signe un brouillon qui ne retient qu\'une date passée'
		);

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'])['status'], 'le brouillon d\'une date passée est signé');

	}

	/**
	 * La fiche du brouillon compte les dates que sa signature engagerait ce jour, et garde le montant,
	 * les lignes et la période de toutes ses dates, comme ses échéances, que seule la signature
	 * recalcule. Le panneau annonce le recalage (`testThePanelAnnouncesWhatTheSignatureWrites()`).
	 */
	public function testTheDraftRecordKeepsItsAmountUntilTheSignature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->draft($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals([8, 8, 28.0], $this->record($eContract, $eSubscription), 'témoin : la fiche du brouillon n\'annonce pas ses huit dates avant la première');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->assertEquals([6, 8, 28.0], $this->record($eContract, $eSubscription), 'la fiche du brouillon ne compte plus les dates engagées sur ce jour, ou son montant quitte celui de ses échéances');

		$data = $this->recordData($eContract, $eSubscription);

		$this->assertEquals([8, $eSubscription['startAt']], [$data->cSubscriptionDistribution->count(), $data->eSubscription['startAt']], 'la fiche du brouillon perd ses lignes ou sa période avant la signature');

	}

	/**
	 * La fiche d'un brouillon qui ne retient que des dates passées sait qu'il ne reste rien à signer :
	 * c'est sur ce compte qu'elle dit pourquoi, et non sur celui de toutes les dates, qui en garde une.
	 */
	public function testTheRecordOfADraftOfPassedDatesKnowsNothingIsLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Karine'), $eProduct, $ePoint, [$eDistributionFirst['id']]));

		$this->assertEquals(1, $this->recordData($eContract, $eSubscription)->eSubscription['keptSigned'], 'témoin : la fiche du brouillon d\'une seule date ne la compte pas avant elle');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$data = $this->recordData($eContract, $eSubscription);

		$this->assertEquals(
			[1, 0],
			[$data->counts[SubscriptionDistribution::KEPT], $data->eSubscription['keptSigned']],
			'la fiche d\'un brouillon qui ne retient qu\'une date passée la compte encore dans ce que la signature engage'
		);

		$this->assertFalse($data->eSubscription->assertSign(), 'témoin : la tête de la fiche offre la signature du brouillon d\'une date passée');

	}

	/** Ce que la fiche du producteur prépare d'une souscription. */
	private function recordData(Contract $eContract, Subscription $eSubscription): \stdClass {
		return $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id']);
	}

	/** Les dates que la signature engagerait ce jour, puis les distributions facturées et le montant de la fiche du producteur. */
	private function record(Contract $eContract, Subscription $eSubscription): array {

		$eSubscriptionRead = $this->recordData($eContract, $eSubscription)->eSubscription;

		return [$eSubscriptionRead['keptSigned'], $eSubscriptionRead['billedDistributions'], $eSubscriptionRead['amountShown']];

	}

	/** Un brouillon posé au nom du producteur, sur toutes les dates. */
	private function draft(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): Subscription {

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		return SubscriptionLib::getById($eSubscription['id']);

	}

	/** Les jours des lignes de la souscription d'avant ce jour. */
	private function datesBefore(Subscription $eSubscription, string $date): array {

		$dates = [];

		foreach(SubscriptionDistributionLib::getBySubscription($eSubscription) as $eSubscriptionDistribution) {

			$deliveryDate = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];

			if($deliveryDate < $date) {
				$dates[] = $deliveryDate;
			}

		}

		return $dates;

	}

	/** Le nombre de distributions facturées et le montant, par le calcul de la fiche (`$prepareFigures`). */
	private function billed(Subscription $eSubscription): array {

		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);

		SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

		return [$eSubscription['billedDistributions'], $eSubscription['amountShown']];

	}

	/** Ce que la lecture `sign` prépare pour le panneau. */
	private function signData(Subscription $eSubscription): \stdClass {

		$action = $this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau de signature ne s\'ouvre pas : '.($action === NULL ? 'aucune action' : $action::class));
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
