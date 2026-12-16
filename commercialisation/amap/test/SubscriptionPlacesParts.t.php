<?php
namespace amap;

/**
 * Une place est une part (arbitrage du 16/11) : une souscription prend `CEIL(parts)` places
 * quand sa formule porte sa quantité, et une seule sinon.
 *
 * Ce qui s'y prouve :
 * 1. la base et la mémoire comptent pareil, ligne à ligne, sur une formule fixe à 1, 2 et 1,5 parts,
 *    au poids pour admettre la part et demie, et une formule à quantité libre, et
 *    `countPlacesTaken()` fait leur somme, contrat au-delà de ses places compris ; la liste des
 *    contrats compte adhérents et places à part ;
 * 2. une quantité fixée après coup sur une formule libre fait monter le compte (D1) ;
 * 3. la création refuse plus de parts qu'il ne reste de places (`number.full`), et dit combien il en
 *    reste ; la signature refuse un brouillon qui en prend plus (`contract.signPlaces`) ;
 * 4. sur un contrat au-delà de ses places, une hausse est refusée et une baisse passe ;
 * 5. un changement de formule qui ajoute des places est refusé à l'accord sans place libre, et à la
 *    signature quand les places sont parties entre-temps (D2) ; un changement qui n'en ajoute pas
 *    passe sur un contrat complet ;
 * 6. la place libre se date pour le nombre de places à prendre ;
 * 7. un brouillon, ou le brouillon d'un changement de formule, qui prend plus de places qu'il n'en
 *    reste ne s'offre pas à la signature, et le producteur le ramène au nombre de places ;
 * 8. la résiliation de l'ancienne souscription d'un changement accepté retire son brouillon, qui ne
 *    pèse plus aucune place sur le contrat ;
 * 9. une formule à la pièce se souscrit en parts entières, une formule au poids garde ses parts
 *    décimales.
 */
class SubscriptionPlacesPartsTest extends SubscriptionFixtureTest {

	public function testTheBaseAndTheMemoryCountThePlacesAlike(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProductFree = $this->formulaOf($eContract, 2.0, NULL);

		// Céleste prend une part et demie, que seule une formule au poids admet.
		$this->weigh($eProduct);

		$cases = [
			['Albane', $eProduct, 1.0, 1],
			['Bastien', $eProduct, 2.0, 2],
			['Céleste', $eProduct, 1.5, 2],
			['Dimitri', $eProductFree, 3.0, 1]
		];

		$cSubscription = new \Collection();
		$expected = [];

		foreach($cases as [$name, $eProductCase, $parts, $places]) {
			$eSubscription = $this->engageParts($eStructureAmap, $eContract, $name, $eProductCase, $ePoint, $cDistribution, $parts);
			$cSubscription[$eSubscription['id']] = $eSubscription;
			$expected[$eSubscription['id']] = $places;
		}

		$cContractProduct = SubscriptionLib::getProductsByContract($eContract);

		$memory = [];

		foreach(SubscriptionLib::getByIds($cSubscription->getIds(), ['id', 'product', 'parts']) as $eSubscription) {
			$memory[$eSubscription['id']] = SubscriptionLib::getPlacesByFormula($cContractProduct, $eSubscription['product'], $eSubscription['parts']);
		}

		ksort($memory);
		ksort($expected);

		$base = SubscriptionLib::getPlacesBySubscriptions($cSubscription);
		ksort($base);

		$this->assertEquals($expected, $memory, 'la mémoire ne compte pas une place par part sur une formule fixe et une place sur une formule libre');
		$this->assertEquals($expected, $base, 'la base ne compte pas comme la mémoire');
		$this->assertEquals(6, SubscriptionLib::countPlacesTaken($eContract), 'les places prises ne font pas la somme des places de chaque souscription');

		// Un contrat ramené sous ses places prises compte pareil, et en a un nombre négatif de libres.
		$this->tune($eContract, ['places' => 5]);

		$this->assertEquals($expected, $this->sorted(SubscriptionLib::getPlacesBySubscriptions($cSubscription)), 'un contrat au-delà de ses places ne compte plus pareil');
		$this->assertEquals(-1, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'])), 'un contrat au-delà de ses places ne rend pas un nombre négatif de places libres');

		$this->assertEquals(
			[$eContract['id'] => ['subscribers' => 4, 'places' => 6]],
			SubscriptionLib::countPlacesTakenByContracts(new \Collection([$eContract['id'] => $eContract])),
			'la liste des contrats ne compte pas les adhérents et les places à part'
		);

	}

	/** D1 : une quantité fixée après coup sur une formule libre engagée fait monter le compte. */
	public function testAQuantityFixedAfterwardsRaisesTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene();

		$eProductFree = $this->formulaOf($eContract, 2.0, NULL);

		$this->engageParts($eStructureAmap, $eContract, 'Émile', $eProductFree, $ePoint, $cDistribution, 3.0);

		$this->assertEquals(1, SubscriptionLib::countPlacesTaken($eContract), 'témoin : une formule libre prend plus d\'une place');

		$this->quantityOf($eContract, $eProductFree, 2.0);

		$this->assertEquals(3, SubscriptionLib::countPlacesTaken($eContract), 'une quantité fixée après coup ne compte pas les parts engagées');

	}

	/**
	 * La création refuse plus de parts qu'il ne reste de places, et dit combien il en reste ; autant de
	 * parts que de places passent. La signature d'un brouillon qui en prend plus est refusée.
	 */
	public function testMorePartsThanPlacesAreRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 2]);

		$input = $this->post($eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution->getIds());
		$input['number'] = '3';

		$action = $this->executePageAction('amap/subscription:doCreate', $input);

		$this->assertEquals(\FailAction::class, $action === NULL ? 'aucune action' : $action::class, 'trois parts passent sur deux places');

		$fails = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format();

		$this->assertEquals(
			[['Subscription::number.full', AlertUi::getError('Subscription::number.full')(2), 'number']],
			$fails,
			'le refus ne dit pas les places qui restent, ou ne se rattache pas au nombre de parts'
		);

		$input['number'] = '2';

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'deux parts ne passent pas sur deux places');

		// Un brouillon posé sans la liste de création, comme avant que le contrat ne se remplisse,
		// ne se signe pas au-delà des places.
		$this->tune($eContract, ['places' => NULL]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, ['number' => '3'] + $this->post($eContract, $this->customer($eStructureAmap, 'Gaspard'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->tune($eContract, ['places' => 2]);

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			SubscriptionLib::sign(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), $this->consent());
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un brouillon de trois parts se signe sur deux places');
		$this->assertTrue($fw->has('Subscription::contract.signPlaces'), 'le refus de la signature ne dit pas les places qui manquent');
		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le brouillon refusé est signé');

	}

	/**
	 * Une formule à la pièce se souscrit en parts entières : une part et demie serait une demi-pièce
	 * par distribution. Une formule au poids garde ses parts décimales.
	 */
	public function testAPieceFormulaTakesWholeParts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$input = $this->post($eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution->getIds());
		$input['number'] = '1.5';

		$this->assertEquals([\FailAction::class, 'Subscription::number.integer'], $this->executePage('amap/subscription:doCreate', $input), 'une part et demie passe sur une formule à la pièce');
		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a laissé une souscription derrière lui');

		$this->weigh($eProduct);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscription:doCreate', $input), 'une part et demie est refusée sur une formule au poids');

	}

	/**
	 * Un brouillon qui prend plus de places qu'il n'en reste ne s'offre pas à la signature
	 * (`Subscription::acceptSignPlaces()`), sur sa fiche, dans le panneau et sur la grille du contrat.
	 * Le panneau s'ouvre encore, pour dire pourquoi. Le producteur ramène la formule au nombre de
	 * places par « Changer de produit », et le brouillon se signe.
	 */
	public function testADraftBeyondThePlacesLeftIsNotOfferedToSign(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionSigned = $this->engageParts($eStructureAmap, $eContract, 'Inès', $eProduct, $ePoint, $cDistribution, 1.0);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, ['number' => '3'] + $this->post($eContract, $this->customer($eStructureAmap, 'Lucie'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->tune($eContract, ['places' => 3]);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$cSubscription = SubscriptionLib::getByContract($eContractRead);

		SubscriptionLib::fillPlacesForSign($eContractRead, $cSubscription);

		$eSubscriptionDraft = $cSubscription[$eSubscription['id']];

		$this->assertEquals([2, 3, FALSE], [$eSubscriptionDraft['placesLeftForSign'], $eSubscriptionDraft['placesForSign'], $eSubscriptionDraft['placesForSignAdded']], 'la grille ne compte pas les deux places libres et les trois que le brouillon prend');
		$this->assertFalse($eSubscriptionDraft->acceptSignPlaces(), 'un brouillon de trois parts s\'offre à la signature sur deux places');
		$this->assertEquals([NULL, NULL], [$cSubscription[$eSubscriptionSigned['id']]['placesLeftForSign'], $cSubscription[$eSubscriptionSigned['id']]['placesForSign']], 'une souscription signée se pèse comme un brouillon');
		$this->assertTrue($cSubscription[$eSubscriptionSigned['id']]->acceptSignPlaces(), 'une souscription signée est refusée faute de places');

		$this->connect($this->userProducer);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'), 'le panneau ne s\'ouvre plus pour dire pourquoi le brouillon ne se signe pas');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProduct['id'], 'number' => '2']),
			'le producteur ne ramène pas la formule du brouillon au nombre de places'
		);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::fillPlacesForSign($eSubscriptionRead['contract'], new \Collection([$eSubscriptionRead]));

		$this->assertTrue($eSubscriptionRead->acceptSignPlaces(), 'le brouillon ramené à deux parts ne s\'offre pas à la signature sur deux places');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()), 'le brouillon ramené au nombre de places ne se signe pas');

	}

	/** Sur un contrat déjà au-delà de ses places, une hausse des parts est refusée et une baisse passe. */
	public function testAContractBeyondItsPlacesRefusesARiseAndLetsADecrease(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engageParts($eStructureAmap, $eContract, 'Hélène', $eProduct, $ePoint, $cDistribution, 3.0);

		$this->tune($eContract, ['places' => 2]);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::number.full'],
			$this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProduct['id'], 'number' => '4']),
			'une hausse des parts passe sur un contrat au-delà de ses places'
		);

		$this->assertEquals(3.0, SubscriptionLib::getById($eSubscription['id'], ['parts'])['parts'], 'la hausse refusée est écrite');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateProduct', ['id' => $eSubscription['id'], 'product' => $eProduct['id'], 'number' => '1']),
			'une baisse des parts est refusée sur un contrat au-delà de ses places'
		);

		$this->assertEquals(1, SubscriptionLib::countPlacesTaken($eContract), 'la baisse ne rend pas les places');

	}

	/**
	 * D2 : un changement de formule qui ajoute des places est refusé à l'accord quand le contrat n'en
	 * a plus, et à la signature quand elles sont parties depuis l'accord.
	 */
	public function testAFormulaChangeThatAddsPlacesIsWeighed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $eProductFixed] = $this->changeScene(1);

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductFixed);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'SubscriptionRequest::product.full'],
			$this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]),
			'l\'accord d\'une formule qui prend une place de plus passe sur un contrat complet'
		);

		// Une place de plus : l'accord passe, puis la place part avant la signature.
		$this->tune($eContract, ['places' => 2]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord est refusé avec une place libre');

		$eSubscriptionNew = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['subscriptionNew'])['subscriptionNew'];

		$this->assertTrue($this->acceptedSignable($eSubscription), 'témoin : la carte de l\'accord n\'offre pas « Je m\'engage » avec une place libre');

		$this->tune($eContract, ['places' => 1]);

		// La signature le refuserait (`product.full`) : ni la fiche, ni la carte, ni le panneau ne
		// l'offrent, et la place qui manque est celle que la nouvelle formule ajoute.
		$eSubscriptionNewRead = SubscriptionLib::getById($eSubscriptionNew['id'], Subscription::getSelection());

		SubscriptionLib::fillPlacesForSign($eSubscriptionNewRead['contract'], new \Collection([$eSubscriptionNewRead]));

		$this->assertEquals([0, 1, TRUE], [$eSubscriptionNewRead['placesLeftForSign'], $eSubscriptionNewRead['placesForSign'], $eSubscriptionNewRead['placesForSignAdded']], 'le brouillon du changement ne compte pas la place que sa formule ajoute');
		$this->assertFalse($eSubscriptionNewRead->acceptSignPlaces(), 'le brouillon d\'un changement qui ajoute une place s\'offre à la signature sur un contrat complet');
		$this->assertFalse($this->acceptedSignable($eSubscription), 'la carte de l\'accord offre « Je m\'engage » sur un contrat complet');

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\FailAction::class, 'SubscriptionRequest::product.full'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent()),
			'la signature d\'une formule qui prend une place de plus passe sur un contrat complet'
		);

		$this->assertEquals(Subscription::DRAFT, SubscriptionLib::getById($eSubscriptionNew['id'], ['status'])['status'], 'la nouvelle souscription refusée est signée');
		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'l\'ancienne souscription ne reste pas signée après le refus');

		$this->tune($eContract, ['places' => 2]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent()), 'la signature est refusée avec une place libre');
		$this->assertEquals(2, SubscriptionLib::countPlacesTaken($eContract), 'la nouvelle formule ne prend pas ses deux places');

	}

	/**
	 * Une ancienne souscription résiliée par le producteur entre l'accord et la signature retire le
	 * brouillon (décision du 17/11) : ses places ne se pèsent plus, et le contrat les rend toutes.
	 */
	public function testAFormulaChangeAfterACancelFreesItsPlaces(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $eProductFixed] = $this->changeScene(2);

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductFixed);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord est refusé');

		$eSubscriptionNew = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['subscriptionNew'])['subscriptionNew'];

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => $eSubscriptionRead->getEndAtEmpty(),
			'canceledReason' => 'zzTest résiliation'
		]);

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'témoin : l\'ancienne souscription n\'est pas résiliée');

		$this->assertTrue(SubscriptionLib::getById($eSubscriptionNew['id'], ['id'])->empty(), 'la résiliation laisse le brouillon du changement');
		$this->assertEquals(2, SubscriptionLib::getPlacesLeft(ContractLib::getById($eContract['id'], Contract::getSelection())), 'le contrat ne rend pas toutes ses places après la résiliation');

	}

	/** Réserve (j) : un changement qui n'ajoute pas de place passe sur un contrat complet. */
	public function testAFormulaChangeWithoutNewPlacesPassesOnAFullContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, , $eProductFree] = $this->changeScene(1);

		$eProductOther = $this->formulaOf($eContract, 4.0, NULL);

		$eSubscriptionRequest = $this->requested($eSubscription, $eProductOther);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'l\'accord d\'une formule qui garde les places est refusé sur un contrat complet');

		$eSubscriptionNew = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], ['subscriptionNew'])['subscriptionNew'];

		$eSubscriptionNewRead = SubscriptionLib::getById($eSubscriptionNew['id'], Subscription::getSelection());

		SubscriptionLib::fillPlacesForSign($eSubscriptionNewRead['contract'], new \Collection([$eSubscriptionNewRead]));

		$this->assertTrue($eSubscriptionNewRead->acceptSignPlaces(), 'le brouillon d\'une formule qui garde les places ne s\'offre pas à la signature sur un contrat complet');
		$this->assertTrue($this->acceptedSignable($eSubscription), 'la carte d\'une formule qui garde les places n\'offre pas « Je m\'engage » sur un contrat complet');

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent()), 'la signature d\'une formule qui garde les places est refusée sur un contrat complet');
		$this->assertEquals(1, SubscriptionLib::countPlacesTaken($eContract), 'le changement compte deux fois la place');

	}

	/**
	 * Deux arrêts d'une part qui courent, à deux bornes, sur deux places : une part se prend après la
	 * plus proche, deux parts après la plus lointaine.
	 */
	public function testThePlaceFreeFromCountsThePlacesToTake(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 2]);

		foreach([['Inès', 2], ['Jonas', 5]] as [$name, $position]) {

			$eSubscription = $this->engageParts($eStructureAmap, $eContract, $name, $eProduct, $ePoint, $cDistribution, 1.0);

			SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
				'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $position)),
				'canceledReason' => 'zzTest arrêt'
			]);

		}

		$eContract = ContractLib::getById($eContract['id']);

		$this->assertEquals(2, SubscriptionLib::getPlacesLeft($eContract), 'témoin : les deux arrêts ne laissent pas deux places');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 3)), SubscriptionLib::getPlaceFreeFrom($eContract), 'une part ne se prend pas après la borne la plus proche');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 6)), SubscriptionLib::getPlaceFreeFrom($eContract, new \Collection(), 2), 'deux parts ne se prennent pas après la borne la plus lointaine');
		$this->assertEquals(NULL, SubscriptionLib::getPlaceFreeFrom($eContract, new \Collection(), 3), 'trois parts trouvent une date sur deux places');

	}

	/**
	 * Le contrat de la scène à `$places` places, une formule fixe d'une part, et Agathe engagée sur une
	 * formule libre à deux unités, une place : une demande vers la formule fixe garde ses deux parts
	 * et prend une place de plus.
	 */
	private function changeScene(int $places): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages, comme `SubscriptionRequestTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$eProductFree = $this->formulaOf($eContract, 6.0, NULL);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$input = $this->post($eContract, $eCustomer, $eProductFree, $ePoint, $cDistribution->getIds());
		$input['number'] = '2';

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->tune($eContract, ['places' => $places]);

		return [
			ContractLib::getById($eContract['id'], Contract::getSelection()),
			SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()),
			$eProduct,
			$eProductFree
		];

	}

	/** La carte de l'accord sur la fiche de l'ancienne souscription offre-t-elle « Je m'engage » ? */
	private function acceptedSignable(Subscription $eSubscription): bool {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		return SubscriptionRequestLib::getNewChange($eSubscriptionRead)['eSubscriptionRequestAccepted']['signable'];

	}

	/** La demande que l'adhérente pose depuis sa fiche, sur cette formule. */
	private function requested(Subscription $eSubscription, \product\Product $eProduct): SubscriptionRequest {

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProduct['id']]), 'témoin : la demande de l\'adhérente est refusée');

		return SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

	}

	/** La souscription signée d'un adhérent neuf, à ces parts. */
	private function engageParts(\structure\Structure $eStructureAmap, Contract $eContract, string $name, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, float $parts): Subscription {

		$input = $this->post($eContract, $this->customer($eStructureAmap, $name), $eProduct, $ePoint, $cDistribution->getIds());
		$input['number'] = (string)$parts;

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/** Une formule de ce contrat, au prix et à la quantité donnés, dans le catalogue que le décor emploie. */
	private function formulaOf(Contract $eContract, float $price, ?float $number): \product\Product {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProduct = $this->product($price);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog, $number);

		return $eProduct;

	}

	/** La quantité d'une part de cette formule, changée par le producteur. */
	private function quantityOf(Contract $eContract, \product\Product $eProduct, float $number): void {

		$eContractProduct = ContractProduct::model()
			->select(ContractProduct::getSelection())
			->whereContract($eContract)
			->whereProduct($eProduct)
			->get();

		$eContractProduct['number'] = $number;

		// Sans `build()`, qui ne vérifierait que la borne du schéma : le cas veut une quantité posée
		// après la signature, pas le formulaire du producteur.
		ContractProductLib::update($eContractProduct, ['number']);

	}

	private function sorted(array $values): array {

		ksort($values);

		return $values;

	}

}
?>
