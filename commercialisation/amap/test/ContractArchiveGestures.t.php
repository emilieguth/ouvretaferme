<?php
namespace amap;

/**
 * Les gestes qui changeraient encore les dates d'un contrat archivé, donc le bilan que l'archivage a
 * envoyé, sur les dates que le lot 3 du chantier sans saison verrouille : les dates passées qu'un
 * contrat archivé livre (`BalanceLib::fillArchivedByDistributions()`). Une date à venir reste au
 * bureau et au producteur.
 *
 * Ce qui s'y prouve : l'annulation d'une livraison par le producteur et le déplacement d'une date se
 * refusent sur une date passée d'un contrat archivé, et restent ouverts sur une date à venir, contrat
 * archivé ou non : leurs gardes de date sont le complément exact du verrou.
 *
 * Décor : `BalanceFixtureTest`, une saison de huit semaines.
 *
 * Lancement : dev/test package=amap file=ContractArchiveGestures
 */
class ContractArchiveGesturesTest extends BalanceFixtureTest {

	public function testCancellingADeliveryStopsOnAPassedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 4)).' 10:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelDelivery($eContract, $this->nth($cDistribution, 5)), 'le producteur n\'annule pas une livraison à venir d\'un contrat ouvert');

		$this->connect($this->userProducer);
		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'témoin : le producteur n\'archive pas son contrat en cours');

		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::status.past'], $this->cancelDelivery($eContract, $this->nth($cDistribution, 2)), 'le producteur annule une livraison passée d\'un contrat archivé');
		$this->assertEquals(DistributionHolder::ACTIVE, $this->holderStatus($eContract, $this->nth($cDistribution, 2)), 'le refus a annulé la livraison passée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->cancelDelivery($eContract, $this->nth($cDistribution, 6)), 'le producteur n\'annule plus une livraison à venir de son contrat archivé');

		// La page restée ouverte sur la livraison qu'il vient d'annuler : une alerte, et non une erreur,
		// et ni la livraison ni ses lignes ne bougent.
		$states = \ModuleModel::getTransactionStates();
		$lines = $this->lines($this->nth($cDistribution, 6));

		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::status.changed'], $this->cancelDelivery($eContract, $this->nth($cDistribution, 6)), 'le producteur annule deux fois la même livraison');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'une seconde annulation laisse une transaction ouverte');
		$this->assertEquals([DistributionHolder::CANCELED, $lines], [$this->holderStatus($eContract, $this->nth($cDistribution, 6)), $this->lines($this->nth($cDistribution, 6))], 'le refus d\'une seconde annulation a changé la livraison ou ses lignes');

		$this->assertEquals([\FailAction::class, 'amap\\DistributionHolder::postpone.changed'], $this->executePage('amap/index:doPostponeDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $this->nth($cDistribution, 6)['id'],
			'postponedTo' => $this->nth($cDistribution, 7)['id']
		]), 'le producteur reporte une livraison qu\'il vient d\'annuler');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'un report laisse une transaction ouverte');
		$this->assertEquals([DistributionHolder::CANCELED, $lines], [$this->holderStatus($eContract, $this->nth($cDistribution, 6)), $this->lines($this->nth($cDistribution, 6))], 'le refus d\'un report a changé la livraison ou ses lignes');

	}

	public function testMovingADateStopsOnAPassedDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 4)).' 10:00:00');
		$this->connect($this->userProducer);
		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'témoin : le producteur n\'archive pas son contrat en cours');

		$this->connect(self::USER);

		$eDistributionPassed = $this->nth($cDistribution, 2);
		$eDistributionUpcoming = $this->nth($cDistribution, 6);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdate'], $this->move($eDistributionPassed), 'le bureau déplace une date passée d\'un contrat archivé');
		$this->assertEquals($this->getDeliveryDate($eDistributionPassed), $this->getDeliveryDate(DistributionLib::getById($eDistributionPassed['id'])), 'le refus a déplacé la date passée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($eDistributionUpcoming), 'le bureau ne déplace plus une date à venir');

	}

	private function holderStatus(Contract $eContract, Distribution $eDistribution): ?string {

		return DistributionHolder::model()
			->whereProducer($eContract['producer'])
			->whereDistribution($eDistribution)
			->getValue('status');

	}

	/** L'annulation de sa livraison, par la page du producteur. */
	/** L'état et la date d'accueil de chaque ligne de la date, pour voir qu'un refus n'en a rien changé. */
	private function lines(Distribution $eDistribution): array {

		return SubscriptionDistribution::model()
			->select(['status', 'postponedTo'])
			->whereDistribution($eDistribution)
			->getCollection()
			->makeArray(fn(SubscriptionDistribution $eSubscriptionDistribution) => [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['postponedTo']->empty() ? NULL : $eSubscriptionDistribution['postponedTo']['id']], preserveKeys: TRUE);

	}

	private function cancelDelivery(Contract $eContract, Distribution $eDistribution): array {

		$this->connect($this->userProducer);

		return $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id'],
			'message' => ''
		]);

	}

	/** Le déplacement de la date au lendemain, par le panneau du bureau. */
	private function move(Distribution $eDistribution): array {

		return $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d')
		]);

	}

}
?>
