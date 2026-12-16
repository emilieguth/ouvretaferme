<?php
namespace amap;

/**
 * Les paniers d'une date sur l'écran des distributions du bureau
 * (`SubscriptionDistributionLib::fillBasketsServedByDistributions()`) : ceux que la feuille sert ce
 * jour-là, tous producteurs réunis, chaque ligne pesant les places de sa souscription (F8).
 *
 * Ce qui s'y prouve :
 * 1. une, deux et 1,5 parts d'une formule fixe et trois parts d'une formule libre font 1 + 2 + 2 + 1
 *    paniers, et un brouillon n'en fait aucun ;
 * 2. une absence reportée quitte sa date pour la date d'accueil, où la souscription compte alors son
 *    panier et celui du report ;
 * 3. une livraison annulée par le producteur et une distribution annulée par le collectif comptent 0 ;
 *    une absence reportée sur une date d'accueil annulée sans date suivante passe déduite et ne compte
 *    nulle part, que le producteur ait annulé sa livraison ou que le collectif ait annulé la
 *    distribution puis l'ait rétablie ;
 * 4. un producteur retiré qui livre encore compte, comme la feuille le sert ;
 * et à chaque fois, sur chaque date, le compte est celui de la feuille.
 */
class DistributionBasketsTest extends SubscriptionFixtureTest {

	public function testAPartWeighsItsPlacesAndADraftNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Edgar'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(array_fill(0, 4, 6), $this->counted($cDistribution), 'les parts ne pèsent pas leurs places, ou un brouillon compte');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	public function testAnAbsenceLeavesItsDateForItsHost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		[$eSubscriptionOne, $eSubscriptionTwo] = $this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		// Albane (une place) reporte le deuxième jeudi au troisième, Bastien (deux places) le quatrième
		// au premier.
		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscriptionOne, $this->nth($cDistribution, 1)), ['postponedTo' => (string)$this->nth($cDistribution, 2)['id']]);
		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscriptionTwo, $this->nth($cDistribution, 3)), ['postponedTo' => (string)$this->nth($cDistribution, 0)['id']]);

		$this->assertEquals([8, 5, 7, 4], $this->counted($cDistribution), 'une absence ne quitte pas sa date, ou son report n\'arrive pas à la date d\'accueil');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	public function testACanceledDeliveryOrDateCountsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		// Le producteur ne livre pas le deuxième jeudi, le collectif annule le troisième en déduisant.
		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/index:doCancelDelivery', ['id' => $eProducer['producer']['id'], 'producer' => $eProducer['id'], 'distribution' => $this->nth($cDistribution, 1)['id'], 'message' => '']),
			'témoin : l\'annulation de la livraison est refusée'
		);

		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 2)['id']]]),
			'témoin : l\'annulation de la distribution est refusée'
		);

		$this->assertEquals([6, 0, 0, 6], $this->counted($cDistribution), 'une livraison ou une distribution annulée compte encore ses paniers');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	public function testADeductedAbsenceCountsNowhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		[$eSubscriptionOne] = $this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		// Albane reporte le deuxième jeudi au dernier, dont le producteur annule ensuite la livraison :
		// aucune date ne suit, son panier passe déduit.
		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscriptionOne, $this->nth($cDistribution, 1)), ['postponedTo' => (string)$this->nth($cDistribution, 3)['id']]);

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/index:doCancelDelivery', ['id' => $eProducer['producer']['id'], 'producer' => $eProducer['id'], 'distribution' => $this->nth($cDistribution, 3)['id'], 'message' => '']),
			'témoin : l\'annulation de la livraison est refusée'
		);

		$this->connect(self::USER);

		$this->assertEquals(SubscriptionDistribution::DEDUCTED, $this->fullLineOf($eSubscriptionOne, $this->nth($cDistribution, 1))['status'], 'témoin : le panier reporté n\'est pas déduit');
		$this->assertEquals([6, 5, 6, 0], $this->counted($cDistribution), 'une absence déduite compte encore à sa date d\'origine ou d\'accueil');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	public function testADeductedAbsenceStaysOffItsRestoredHost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		[$eSubscriptionOne] = $this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		// Albane reporte le deuxième jeudi au dernier, que le collectif annule en déduisant puis rétablit :
		// la date et son porteur sont de nouveau actifs, le panier reporté reste déduit.
		SubscriptionDistributionLib::absent($this->fullLineOf($eSubscriptionOne, $this->nth($cDistribution, 1)), ['postponedTo' => (string)$this->nth($cDistribution, 3)['id']]);

		// `scene()` rend la main au nom du producteur, et l'annulation comme le rétablissement sont au bureau.
		$this->connect(self::USER);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 3)['id']]]),
			'témoin : l\'annulation de la distribution est refusée'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$this->nth($cDistribution, 3)['id']]]),
			'témoin : le rétablissement de la distribution est refusé'
		);

		$this->assertEquals(SubscriptionDistribution::DEDUCTED, $this->fullLineOf($eSubscriptionOne, $this->nth($cDistribution, 1))['status'], 'témoin : le panier reporté n\'est pas déduit');
		$this->assertEquals([6, 5, 6, 6], $this->counted($cDistribution), 'une absence déduite compte sur sa date d\'accueil rétablie');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	public function testARetiredProducerStillDeliveringCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->seedParts($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		ProducerLib::archive($this->producer($eContract));

		$this->assertEquals(Producer::ARCHIVED, $this->producer($eContract)['status'], 'témoin : le producteur n\'est pas retiré');
		$this->assertEquals(array_fill(0, 4, 6), $this->counted($cDistribution), 'un producteur retiré qui livre encore ne compte plus');
		$this->assertSheet($eStructureAmap, $cDistribution);

	}

	/**
	 * Albane une part, Bastien deux, Céleste 1,5 sur la formule fixe du décor, passée au poids, Dimitri
	 * trois sur une formule libre, sur toutes les dates : six paniers par date.
	 *
	 * @return Subscription[]
	 */
	private function seedParts(\structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): array {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		// Au poids, pour admettre la part et demie de Céleste.
		$this->weigh($eProduct);

		$eProductFree = $this->product(2.0);

		$this->offer($eCatalog, $eProductFree);
		$this->line($eContract, $eProductFree, $eCatalog, NULL);

		$subscriptions = [];

		foreach([['Albane', $eProduct, 1.0], ['Bastien', $eProduct, 2.0], ['Céleste', $eProduct, 1.5], ['Dimitri', $eProductFree, 3.0]] as [$name, $eProductCase, $parts]) {

			$input = $this->post($eContract, $this->customer($eStructureAmap, $name), $eProductCase, $ePoint, $cDistribution->getIds());
			$input['number'] = (string)$parts;

			$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

			SubscriptionLib::sign($eSubscription, $this->consent());

			$subscriptions[] = $eSubscription;

		}

		return $subscriptions;

	}

	/** Le compte de chaque date, dans l'ordre des dates, lu comme la page le prépare. */
	private function counted(\Collection $cDistribution): array {

		$cDistributionRead = DistributionLib::getByIds($cDistribution->getIds());

		SubscriptionDistributionLib::fillBasketsServedByDistributions($cDistributionRead);

		$counts = [];

		foreach($cDistributionRead as $eDistribution) {
			$counts[$eDistribution['id']] = $eDistribution['basketsServed'];
		}

		return array_map(fn(int $position) => $counts[$this->nth($cDistribution, $position)['id']], range(0, $cDistribution->count() - 1));

	}

	/** Le compte de chaque date face à la feuille du bureau, ses producteurs et ses lignes pesées en places. */
	private function assertSheet(\structure\Structure $eStructureAmap, \Collection $cDistribution): void {

		$cDistributionRead = DistributionLib::getByIds($cDistribution->getIds());

		SubscriptionDistributionLib::fillBasketsServedByDistributions($cDistributionRead);

		foreach($cDistributionRead as $eDistribution) {

			$cProducer = SheetLib::getProducers($eStructureAmap, $eDistribution);

			$sheet = 0;

			if($cProducer->notEmpty()) {

				$cSubscriptionDistribution = SubscriptionDistributionLib::getEngagedByProducersAndDistributions(
					$cProducer,
					new \Collection([$eDistribution['id'] => $eDistribution]),
					['contract', 'product', 'parts']
				)->get($eDistribution['id'], new \Collection());

				foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

					$eSubscription = $eSubscriptionDistribution['subscription'];

					$sheet += SubscriptionLib::getPlacesByFormula(SubscriptionLib::getProductsByContract($eSubscription['contract']), $eSubscription['product'], $eSubscription['parts']);

				}

			}

			$this->assertEquals($sheet, $eDistribution['basketsServed'], 'le compte du '.$eDistribution['shopDate']['deliveryDate'].' n\'est pas celui de la feuille');

		}

	}

	private function fullLineOf(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

}
?>
