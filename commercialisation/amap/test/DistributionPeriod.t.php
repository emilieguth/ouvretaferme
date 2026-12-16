<?php
namespace amap;

/**
 * A4, correctif d'A3 (décidé le 02/10/2026 à 20:18) : déplacer une distribution est refusé quand le
 * nouveau jour sort de la période d'un contrat qui la porte, et le refus nomme chaque contrat.
 *
 * Toutes les dates se lisent sur la saison que monte la fixture : la période du contrat de
 * `scene()` va de la première à la dernière distribution, et aucun jour n'est écrit en dur.
 */
class DistributionPeriodTest extends SubscriptionFixtureTest {

	public function testADayOutsideTheContractIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, $cDistribution->count() - 1);

		$dateAfter = $this->shift($eContract['endAt'], 1);

		[$fails, $arguments] = $this->move($eDistributionLast, $eConfiguration, $dateAfter);

		$this->assertEquals(['Distribution::deliveryDate.contract'], $fails, 'un jour après la fin du contrat n\'est pas refusé');
		$this->assertEquals([[$eContract['id']], $dateAfter], $this->refused($arguments), 'le refus ne nomme pas le contrat et le jour demandé');
		$this->assertEquals($eContract['endAt'], $this->getDeliveryDate($eDistributionLast), 'la date de boutique a bougé malgré le refus');

		$dateBefore = $this->shift($eContract['startAt'], -1);

		[$fails, $arguments] = $this->move($eDistributionFirst, $eConfiguration, $dateBefore);

		$this->assertEquals(['Distribution::deliveryDate.contract'], $fails, 'un jour avant le début du contrat n\'est pas refusé');
		$this->assertEquals([[$eContract['id']], $dateBefore], $this->refused($arguments), 'un jour avancé ne nomme pas le contrat');

		// Un second contrat sur la même période porte la même distribution : les deux sont nommés.
		$eContractSecond = $this->contract($eContract['producer'], $eContract['startAt'], $eContract['endAt']);

		[$fails, $arguments] = $this->move($eDistributionLast, $eConfiguration, $dateAfter);

		$contracts = [$eContract['id'], $eContractSecond['id']];
		sort($contracts);

		$this->assertEquals(['Distribution::deliveryDate.contract'], $fails, 'deux contrats qui portent la date ne refusent pas');
		$this->assertEquals([$contracts, $dateAfter], $this->refused($arguments), 'le refus ne nomme pas tous les contrats');

	}

	public function testADayBackInsideTheContractIsAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eDistributionLast = $this->nth($cDistribution, $cDistribution->count() - 1);

		// Un jour avancé qui reste dans la période passe.
		$dateInside = $this->shift($eContract['endAt'], -1);

		[$fails] = $this->move($eDistributionLast, $eConfiguration, $dateInside);

		$this->assertEquals([], $fails, 'un jour qui reste dans la période est refusé');

		// Le 7/11 du décor a3 : une distribution déplacée hors de la période avant A4, puis remise au
		// dernier jour du contrat. Écrite en direct, sans `build()` ni `updateDay()` : le `build()` ne
		// jugerait que la forme de la date, et `updateDay()` refuserait désormais ce déplacement, que
		// le test pose comme un état déjà en base.
		$eDate = new \shop\Date([
			'id' => $eDistributionLast['shopDate']['id'],
			'deliveryDate' => $this->shift($eContract['endAt'], 1)
		]);

		\shop\Date::model()->select(['deliveryDate'])->update($eDate);

		[$fails] = $this->move($eDistributionLast, $eConfiguration, $eContract['endAt']);

		$this->assertEquals([], $fails, 'une distribution remise dans la période de son contrat est refusée');
		$this->assertEquals($eContract['endAt'], $this->getDeliveryDate($eDistributionLast), 'le jour remis n\'est pas écrit');

	}

	public function testAContractThatDoesNotCarryTheDistributionDoesNotBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, $cDistribution->count() - 1);

		// Un contrat du même producteur qui s'arrête à la première distribution : il ne porte pas la
		// dernière, et le nouveau jour sort de sa période sans qu'il ait à le refuser.
		$this->contract($eContract['producer'], $eContract['startAt'], $this->getDeliveryDate($eDistributionFirst));

		[$fails] = $this->move($eDistributionLast, $eConfiguration, $this->shift($eContract['endAt'], -1));

		$this->assertEquals([], $fails, 'un contrat qui ne porte pas la distribution refuse son déplacement');

	}

	public function testAnotherProducerThatDoesNotHoldTheDistributionDoesNotBlock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionLast = $this->nth($cDistribution, $cDistribution->count() - 1);

		// Un autre producteur du même collectif tient une autre date que celle qu'on déplace : la
		// jointure doit se borner à la distribution, pas au seul producteur. Son contrat d'un jour
		// contient le jour actuel de la dernière distribution, et le nouveau jour sort de sa période
		// tout en restant dans celle du contrat de `scene()`.
		$eProducerSecond = $this->link($this->structureSecond);

		$this->hold($eProducerSecond, $cDistribution, $eDistributionFirst);
		$this->contract($eProducerSecond, $eContract['endAt'], $eContract['endAt']);

		[$fails] = $this->move($eDistributionLast, $eConfiguration, $this->shift($eContract['endAt'], -1));

		$this->assertEquals([], $fails, 'un contrat d\'un autre producteur qui ne tient pas la distribution refuse son déplacement');

	}

	/**
	 * Le geste de `doUpdate` : `updateDay()` puis, s'il ne refuse rien, l'écriture. Rend les noms des
	 * refus et les arguments que chacun passe à `AlertUi`.
	 */
	private function move(Distribution $eDistribution, Configuration $eConfiguration, string $deliveryDate): array {

		$eDistribution = DistributionLib::getById($eDistribution['id']);

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistribution, $eConfiguration, $deliveryDate);

		// Le refus se lit dans `$fw` par l'appelant, qui en compare le nom et le message.
		try {
			$fw->validate(onOk: fn() => DistributionLib::updateShopDate($eDistribution));
		} catch(\FailAction) {
		}

		return [
			array_column($fw->get(), 1),
			array_column($fw->get(), 2)
		];

	}

	/**
	 * Les contrats que nomme le seul refus de `move()`, triés, et le jour qu'il refuse.
	 */
	private function refused(array $arguments): array {

		$contracts = $arguments[0]['cContract']->getIds();
		sort($contracts);

		return [$contracts, $arguments[0]['deliveryDate']];

	}

	private function shift(string $date, int $days): string {
		return new \DateTimeImmutable($date)->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
	}

}
?>
