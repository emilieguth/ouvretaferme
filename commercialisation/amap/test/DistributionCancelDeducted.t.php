<?php
namespace amap;

/**
 * L'annulation d'une distribution par le bureau quand le panier est déduit (G9-19, arbitrages
 * H1 à H7), et son rétablissement.
 *
 * Ce qui s'y prouve :
 * 1. le panneau du bureau dit le panier déduit, et la souscription qui le perd, et son total
 *    est exact au centime ;
 * 2. une souscription réglée à la vente perd aussi son panier ;
 * 3. rétablir une distribution annulée la remet dans la saison ;
 * 4. une seconde annulation des mêmes dates, lues actives avant que la première ne les annule, se
 *    refuse sans rien écrire ;
 * 5. l'annulation d'une autre date de la même AMAP attend la première.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 47 semaines à 12,50 € le panier réglée par la
 * cagnotte, avec un régime d'absence en déduction. La course de verrou joue sur le décor semé pour
 * elle (`seedRace()`).
 *
 * Lancement : dev/test package=amap file=DistributionCancelDeducted
 */
class DistributionCancelDeductedTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedRace();

	}

	public function testThePanelSaysTheBasketDeducted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->walletScene('Camille');

		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscription)->empty(), 'témoin : la souscription en cagnotte a des échéances');

		$cDistributionCanceled = $this->only($this->nth($cDistribution, 5));

		$cSubscriptionDistributionDeducted = SubscriptionDistributionLib::prepareDeductedByDistributions($cDistributionCanceled);

		$this->assertEquals(1, $cSubscriptionDistributionDeducted->count(), 'le panneau ne nomme pas la souscription signée');

		$eDistributionPanel = $this->withYear($cDistributionCanceled->first());
		DutyLib::fillWithdrawn($eDistributionPanel);
		DistributionLib::fillNotified($eDistributionPanel);
		DistributionLib::fillCancelContracts($eDistributionPanel, $cSubscriptionDistributionDeducted, new \Collection());
		$eDistributionPanel['origin'] = NULL;

		$panel = new DistributionUi()->cancel($eDistributionPanel, $cSubscriptionDistributionDeducted, SubscriptionDistributionLib::getAmountDeductedByCollection($cSubscriptionDistributionDeducted), new \Collection());

		$this->assertEquals(12.5, $cSubscriptionDistributionDeducted->first()['amountDeducted'], 'le panneau ne dit pas le panier déduit');
		$this->assertEquals(1, $eDistributionPanel['customers'], 'le panneau ne compte pas l\'adhérent qui perd son panier');
		$this->assertTrue($panel->subTitle !== NULL, 'le panneau n\'a pas de sous-titre');

	}

	/**
	 * La ligne « Total » du panneau qui annule additionne au centime : 0,10 € et 0,20 € font 0,30 €,
	 * que l'addition de deux flottants manque.
	 */
	public function testTheTotalIsSummedToTheCent(): void {

		$cSubscriptionDistribution = new \Collection([
			1 => new SubscriptionDistribution(['amountDeducted' => 0.1]),
			2 => new SubscriptionDistribution(['amountDeducted' => 0.2])
		]);

		$this->assertEquals(0.3, SubscriptionDistributionLib::getAmountDeductedByCollection($cSubscriptionDistribution), 'le total des déductions n\'est pas exact au centime');
		$this->assertEquals(0.0, SubscriptionDistributionLib::getAmountDeductedByCollection(new \Collection()), 'le total d\'aucune déduction n\'est pas nul');

	}

	public function testTheSaleDeductsTheBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->walletScene('Inès');

		// Sans `build()`, qui ne vérifierait que l'appartenance au mode : le décor veut une dérogation
		// posée après la signature, que le formulaire refuse, pour que seul le mode distingue.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$eSubscriptionRead['paymentMode'] = Contract::SALE;
		SubscriptionLib::update($eSubscriptionRead, ['paymentMode']);

		$cSubscriptionDistributionDeducted = SubscriptionDistributionLib::prepareDeductedByDistributions($this->only($this->nth($cDistribution, 5)));

		$this->assertEquals(12.5, $cSubscriptionDistributionDeducted->first()['amountDeducted'], 'le panier n\'est pas déduit');

		$this->cancel($this->only($this->nth($cDistribution, 5)));

		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($this->nth($cDistribution, 5)['id'])['status'], 'la distribution d\'une souscription réglée à la vente ne s\'annule pas');

	}

	/**
	 * Deux annulations simultanées : la seconde a lu les dates actives avant que la première ne les
	 * annule, et le verrou de `cancelCollection()` la refuse au lieu de déduire une seconde fois les
	 * paniers (relecture de G9-19, E2). Le rejeu à deux processus est dans la livraison.
	 */
	public function testASecondCancelOfTheSameDatesIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->walletScene('Ines');

		$cDistributionCanceled = $this->only($this->nth($cDistribution, 5));

		$cDistributionFirst = DistributionLib::getByIds($cDistributionCanceled->getIds());
		$cDistributionSecond = DistributionLib::getByIds($cDistributionCanceled->getIds());

		DistributionLib::prepareCancelCollection($cDistributionFirst);
		DistributionLib::prepareCancelCollection($cDistributionSecond);

		DistributionLib::cancelCollection($cDistributionFirst);

		$amount = $this->amount($eSubscription);

		$fw = new \FailWatch();
		$states = \ModuleModel::getTransactionStates();

		DistributionLib::cancelCollection($cDistributionSecond);

		$this->assertTrue($fw->has('Distribution::cancel.changed'), 'la seconde annulation n\'est pas refusée');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la seconde annulation laisse une transaction ouverte');
		$this->assertEquals($amount, $this->amount($eSubscription), 'la seconde annulation déduit une seconde fois le panier');

	}

	/**
	 * Le verrou de l'AMAP que l'annulation prend avant tout autre, éprouvé sur deux dates différentes
	 * d'une même AMAP : sans lui, l'annulation du 15/10 et celle du 22/10 ne s'attendent pas, et
	 * recomptent les échéances des mêmes souscriptions chacune sans lire l'autre. Deux dates du décor
	 * des courses, que le processus à part voit validées ; la seconde annulation se verrouille dans la
	 * transaction du test, qui la défait (`assertWaitsForTheLock()`).
	 */
	public function testTwoCancelsOfTheSameAmapWaitForEachOther(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$cDistribution = Distribution::model()
			->select(['id'])
			->whereAmap($this->raceAmap)
			->sort(['id' => SORT_ASC])
			->getCollection(0, 2);

		if($this->assertDecorPresent($cDistribution->count() === 2, 'deux distributions de l\'AMAP des courses') === FALSE) {
			return;
		}

		$eDistributionFirst = $cDistribution->first();
		$eDistributionSecond = $cDistribution->last();

		$this->assertWaitsForTheLock(
			'\\amap\\DistributionLib::lockForCancelCollection(\\amap\\DistributionLib::getByIds(['.$eDistributionFirst['id'].']));',
			fn() => DistributionLib::lockForCancelCollection(DistributionLib::getByIds([$eDistributionSecond['id']])),
			'l\'annulation d\'une autre date de la même AMAP n\'attend pas la première'
		);

	}

	public function testRestoringPutsTheDistributionBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->walletScene('Karim');

		$eDistribution = $this->nth($cDistribution, 5);

		$this->cancel($this->only($eDistribution));

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$eDistribution['id']]]), 'une distribution annulée ne se rétablit pas');
		$this->assertEquals(Distribution::ACTIVE, DistributionLib::getById($eDistribution['id'])['status'], 'la distribution ne revient pas dans la saison');

	}

	/** Le montant de la saison, compté comme l'annulation le compte. */
	private function amount(Subscription $eSubscription): float {

		$cSubscription = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		return round($cSubscription->first()['amount'], 2);

	}

	/** Un contrat réglé par la cagnotte, en déduction, et une souscription signée. */
	private function walletScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 47, privatePrice: 12.5);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages.
		$eContract['paymentMode'] = Contract::WALLET;
		$eContract['paymentDates'] = array_map(fn(int $days) => $this->day($days), [10, 40, 70, 100]);
		ContractLib::update($eContract, ['paymentMode', 'paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $cDistribution];

	}

	/** L'annulation que le bureau joue, avec la garde de ses ventes. */
	private function cancel(\Collection $cDistribution): void {

		$cDistributionRead = DistributionLib::getByIds($cDistribution->getIds());

		$fw = new \FailWatch();
		DistributionLib::prepareCancelCollection($cDistributionRead);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('annulation refusée : '.json_encode($fw->get())));

		DistributionLib::cancelCollection($cDistributionRead);

	}

	private function only(Distribution $eDistribution): \Collection {
		return new \Collection([$eDistribution['id'] => $eDistribution]);
	}

	private function withYear(Distribution $eDistribution): Distribution {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		DistributionLib::fillWithYear(new \Collection([$eDistributionRead]));

		return $eDistributionRead;

	}

}
?>
