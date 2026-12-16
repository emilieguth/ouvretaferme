<?php
namespace amap;

/**
 * Ce que `SubscriptionDistributionLib::fillWithdrawn()` pose dans `shownWithdrawn` : la ligne d'une
 * date que le bureau annule se montre sortie du contrat, que le panier y soit retenu ou que
 * l'adhérent s'y soit dit absent, et que la souscription ait été signée avant l'annulation ou après.
 * Une absence sur une date qui a lieu ne sort rien du contrat.
 *
 * Ce qui sépare `shownWithdrawn` de `lost` : la souscription signée après l'annulation montre la date
 * sortie sans la barrer, sa signature n'ayant jamais engagé cette date.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de cinq jeudis à 12,50 € le panier, en déduction.
 * L'horloge est figée au 1er juin 2026 : la saison part du jeudi 2 juillet.
 *
 * Lancement : dev/test package=amap file=SubscriptionDistributionShownWithdrawn
 */
class SubscriptionDistributionShownWithdrawnTest extends SubscriptionFixtureTest {

	public function testACanceledDateIsShownWithdrawn(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 5, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que la forme des deux dates : le décor veut un
		// échéancier posé, pas le formulaire des réglages, comme `DistributionMovedTest`.
		$eContract['paymentDates'] = ['2026-07-10', '2026-08-10'];
		ContractLib::update($eContract, ['paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentMode' => Contract::SCHEDULE]);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eSubscriptionBefore = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Carla'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionAfter = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Dany'), $eProduct, $ePoint, $cDistribution->getIds()));

		$eDistributionKept = $this->nth($cDistribution, 0);
		$eDistributionAbsent = $this->nth($cDistribution, 1);
		$eDistributionActive = $this->nth($cDistribution, 2);

		// Carla se dit absente le 9 juillet, que le bureau annule ensuite, et le 16, qui a lieu.
		$this->absent($eSubscriptionBefore, $eDistributionAbsent);
		$this->absent($eSubscriptionBefore, $eDistributionActive);

		$this->assertEquals(
			[SubscriptionDistribution::KEPT, SubscriptionDistribution::ABSENT, SubscriptionDistribution::ABSENT],
			SubscriptionDistribution::model()
				->select('status')
				->whereSubscription($eSubscriptionBefore)
				->whereDistribution('IN', [$eDistributionKept, $eDistributionAbsent, $eDistributionActive])
				->sort(['distribution' => SORT_ASC])
				->getColumn('status'),
			'témoin : les deux absences ne sont pas posées'
		);

		$this->setClock('2026-06-02 10:00:00');
		$this->connect(self::USER);
		$this->cancel($eDistributionKept);
		$this->cancel($eDistributionAbsent);

		$this->setClock('2026-06-03 10:00:00');

		SubscriptionLib::sign($eSubscriptionAfter, $this->consent());

		$this->assertEquals(
			[
				$eDistributionKept['id'] => [TRUE, TRUE],
				$eDistributionAbsent['id'] => [TRUE, TRUE],
				$eDistributionActive['id'] => [FALSE, FALSE],
				$this->nth($cDistribution, 3)['id'] => [FALSE, FALSE],
				$this->nth($cDistribution, 4)['id'] => [FALSE, FALSE]
			],
			$this->shown($eSubscriptionBefore),
			'signée avant l\'annulation, la fiche ne montre pas sorties et barrées les deux dates annulées, le panier retenu comme l\'absence, ou montre sortie l\'absence d\'une date qui a lieu'
		);

		$this->assertEquals(
			[
				$eDistributionKept['id'] => [TRUE, FALSE],
				$eDistributionAbsent['id'] => [TRUE, FALSE],
				$eDistributionActive['id'] => [FALSE, FALSE],
				$this->nth($cDistribution, 3)['id'] => [FALSE, FALSE],
				$this->nth($cDistribution, 4)['id'] => [FALSE, FALSE]
			],
			$this->shown($eSubscriptionAfter),
			'signée après l\'annulation, la fiche ne montre pas sorties les dates annulées, ou les barre'
		);

	}

	/**
	 * Un panier que le producteur a reporté, sur une date que le bureau annule ensuite, puis déduit
	 * faute de date après celle qui l'accueille (`deductedCanceled`). Sa ligne n'est pas sortie du
	 * contrat (`isWithdrawn()`), la livraison reportée gardant la date au contrat : seule la
	 * souscription signée après la déduction la montre sortie, sans la barrer.
	 */
	public function testAPostponedBasketDeductedOnACanceledDateIsShownWithdrawnOnlyAfterSignature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 5, privatePrice: 12.5);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eSubscriptionBefore = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Elsa'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionAfter = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Fanny'), $eProduct, $ePoint, $cDistribution->getIds()));

		$eDistributionPostponed = $this->nth($cDistribution, 2);
		$eDistributionHost = $this->nth($cDistribution, 4);

		// Le 2 juin, le producteur reporte sa livraison du 16 juillet au 30, la dernière date, puis le
		// bureau annule le 16.
		$this->setClock('2026-06-02 10:00:00');
		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/index:doPostponeDelivery', ['id' => $eContract['producer']['producer']['id'], 'producer' => $eContract['producer']['id'], 'distribution' => $eDistributionPostponed['id'], 'postponedTo' => $eDistributionHost['id'], 'message' => '']),
			'témoin : le report de la livraison est refusé'
		);

		$this->connect(self::USER);
		$this->cancel($eDistributionPostponed);

		// Le 3 juin, le bureau annule le 30 : aucune date ne suit, le panier reporté est déduit.
		$this->setClock('2026-06-03 10:00:00');
		$this->cancel($eDistributionHost);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['status', 'deductedAt'])
			->whereSubscription($eSubscriptionBefore)
			->whereDistribution($eDistributionPostponed)
			->get();

		$eDistributionHolder = DistributionHolder::model()
			->select(['status'])
			->whereProducer($eContract['producer'])
			->whereDistribution($eDistributionPostponed)
			->get();

		$this->assertEquals(
			[SubscriptionDistribution::DEDUCTED, '2026-06-03 10:00:00', DistributionHolder::POSTPONED],
			[$eSubscriptionDistribution['status'], $eSubscriptionDistribution['deductedAt'], $eDistributionHolder['status']],
			'témoin : le panier reporté n\'est pas déduit sur une livraison reportée'
		);

		$this->setClock('2026-06-04 10:00:00');

		SubscriptionLib::sign($eSubscriptionAfter, $this->consent());

		$this->assertEquals([FALSE, FALSE], $this->shown($eSubscriptionBefore)[$eDistributionPostponed['id']], 'signée avant la déduction, la fiche montre sortie ou barre une date que la livraison reportée garde au contrat');
		$this->assertEquals([TRUE, FALSE], $this->shown($eSubscriptionAfter)[$eDistributionPostponed['id']], 'signée après la déduction, la fiche ne montre pas sortie la date annulée, ou la barre');

	}

	/**
	 * Par distribution, ce que la fiche lit de chaque ligne après `fillWithdrawn()`, dans l'ordre de la
	 * page de la fiche : `shownWithdrawn`, puis `lost`.
	 */
	private function shown(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);

		$shown = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			$shown[$eSubscriptionDistribution['distribution']['id']] = [$eSubscriptionDistribution['shownWithdrawn'], $eSubscriptionDistribution['lost']];
		}

		ksort($shown);

		return $shown;

	}

	/** L'absence de l'adhérent sur cette date, sans report : le contrat déduit le panier. */
	private function absent(Subscription $eSubscription, Distribution $eDistribution): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

	}

	/** L'annulation du bureau, par le Lib et dans l'ordre de la page. */
	private function cancel(Distribution $eDistribution): void {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		$c = new \Collection([$eDistributionRead['id'] => $eDistributionRead]);

		DistributionLib::prepareCancelCollection($c);
		DistributionLib::cancelCollection($c);

	}

}
?>
