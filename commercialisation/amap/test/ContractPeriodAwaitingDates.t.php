<?php
namespace amap;

/**
 * Le brouillon avant les dates (G10-14) : le producteur dont le brouillon a été écrit sans période,
 * quand un contrat s'ouvrait encore sans dates tenues, arrive sur la dernière marche, où la période
 * attend ses dates. Le bloc l'envoie les choisir lui-même dans la saison de l'AMAP (décidé le
 * 2026-11-20), sans rien demander au bureau.
 *
 * Ce qui s'y prouve :
 * 1. le bloc de la marche ouvre le panneau des dates du producteur avec `origin=tunnel`, et la
 *    marche ne publie pas ;
 * 2. les dates enregistrées depuis la marche rechargent l'écran ;
 * 3. un producteur qui ne peut plus choisir ses dates (retiré) lit le bloc sans bouton.
 *
 * Décor : `SubscriptionFixtureTest` sans sa scène, comme `ContractWithoutPeriod` : la saison de
 * l'AMAP, son point de retrait et sa boutique, le rattachement de `structureFirst` sans aucune date
 * tenue, et son brouillon sans période (`draftWithoutPeriod()`), avec une formule.
 *
 * Lancement : dev/test package=amap file=ContractPeriodAwaitingDates
 */
class ContractPeriodAwaitingDatesTest extends SubscriptionFixtureTest {

	public function testTheBlockOpensTheDatesFromTheLastStep(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eContract, $cDistribution] = $this->draftScene();

		$this->connect($this->userProducer);

		$screen = $this->publishScreen($eProducer, $eContract);

		$this->assertEquals(
			[1, FALSE],
			[
				substr_count($screen, 'href="'.DistributionUi::urlUpdateHolder($eProducer).'&origin=tunnel"'),
				str_contains($screen, 'contract:doPublish')
			],
			'le bloc de la marche n\'ouvre pas le panneau des dates, ou la marche publie'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/producer:doUpdateHolder', [
				'id' => $eProducer['id'],
				'distributions' => $cDistribution->getIds(),
				'origin' => 'tunnel',
				'datesFrequency' => '',
				'datesStartAt' => $cDistribution->first()['shopDate']['deliveryDate'],
				'datesEndAt' => $cDistribution->last()['shopDate']['deliveryDate']
			]),
			'les dates enregistrées depuis la marche ne rechargent pas l\'écran'
		);

		$this->assertEquals($cDistribution->count(), DistributionHolderLib::countUpcomingByProducer($eProducer), 'les dates choisies depuis la marche ne sont pas tenues');

	}

	public function testARetiredProducerReadsTheBlockOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer] = $this->draftScene();

		$this->connect($this->userProducer);

		// Le bloc rendu seul, sur un rattachement retiré sans rien écrire : ce qui retire un producteur
		// ne passe pas par la marche, et ce que le bloc lit tient sur l'élément.
		$eProducer['status'] = Producer::ARCHIVED;
		$eProducer['holds'] = 0;
		$eProducer['amap'] = $eStructureAmap;

		$this->assertFalse(str_contains(ContractUi::getPeriodAwaitingDates($eProducer), DistributionUi::urlUpdateHolder($eProducer)), 'un producteur retiré se voit proposer de choisir ses dates');

	}

	/** Le brouillon sans période d'un producteur qui ne tient aucune date (`draftWithoutPeriod()`). */
	private function draftScene(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->draftWithoutPeriod($eProducer, $cDistribution);

		$this->connect($this->userProducer);

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		return [$eStructureAmap, $eProducer, ContractLib::getByProducerAndId($eProducer, $eContract['id']), $cDistribution];

	}

	/** La dernière marche du brouillon, rendue par sa vue sur un rattachement relu. */
	private function publishScreen(Producer $eProducer, Contract $eContract): string {

		$this->forgetSeed();

		return $this->renderView('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier');

	}

}
