<?php
namespace amap;

/**
 * Une commande par date réglée par l'échéancier crédite la cagnotte de ce que ses ventes en
 * débiteront : chaque case vaut ce que sa ligne de vente calcule (`\selling\Item::calcPrice()`), et
 * se vend en une ligne à elle, report compris (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`,
 * `SaleLib::aggregateCustomers()`).
 *
 * Ce qui s'y prouve :
 * 1. trois parts à 1,025 € valent 3,07 €, sur la fiche, la liste, une date annulée et l'onglet
 *    Adhérents du contrat, et la vente de la date les facture 3,07 € ;
 * 2. une case reportée sur une date qui a déjà la sienne se vend en une seconde ligne, chacune à son
 *    prix et arrondie seule : deux cases à 1,004 € font 2,00 € de ventes et 2,00 € sur la liste ;
 * 3. réglées par la cagnotte, les mêmes cases gardent la somme exacte, 3,075 € et 2,008 €, et la case
 *    reportée rejoint celle de la date sur une seule ligne.
 *
 * Décor : `SubscriptionFixtureTest`, son contrat passé en commande par date (`orderByDate()`).
 *
 * Lancement : dev/test package=amap file=ScheduleOrderByDate
 */
class ScheduleOrderByDateTest extends SubscriptionFixtureTest {

	public function testThreePartsAt1025AreWorth307(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->orderScene(Contract::SCHEDULE, 1.025, [0 => '3']);

		$eDistribution = $this->nth($cDistribution, 0);

		$this->assertEquals(3.07, $this->amountByList($eSubscription), 'sous l\'échéancier, la liste ne compte pas la case comme sa ligne de vente');
		$this->assertEquals(3.07, $this->amountByRecord($eSubscription), 'sous l\'échéancier, la fiche ne compte pas la case comme sa ligne de vente');
		$this->assertEquals(3.07, $this->amountDeducted($eDistribution, $eSubscription), 'sous l\'échéancier, la date annulée ne retire pas ce que sa vente aurait facturé');
		$this->assertEquals(3.07, $this->amountByContract($eContract, $eSubscription), 'sous l\'échéancier, l\'onglet Adhérents ne compte pas la case comme sa ligne de vente');

		$this->assertEquals([[1.025, 3.0, 3.07]], $this->sold($eContract, $eDistribution, $eSubscription), 'témoin : la vente ne facture pas la case 3,07 €');

	}

	public function testAPostponedCaseIsSoldOnItsOwnLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->orderScene(Contract::SCHEDULE, 1.004, [1 => '1', 2 => '1']);

		$eDistributionHost = $this->postpone($cDistribution, $eContract, $eSubscription);

		$this->assertEquals([[1.004, 1.0, 1.0], [1.004, 1.0, 1.0]], $this->sold($eContract, $eDistributionHost, $eSubscription), 'sous l\'échéancier, la case reportée ne se vend pas sur une ligne à elle');
		$this->assertEquals(2.0, $this->amountByList($eSubscription), 'sous l\'échéancier, la liste n\'est pas la somme des lignes arrondies');

	}

	public function testTheWalletKeepsTheExactSum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->orderScene(Contract::WALLET, 1.025, [0 => '3']);

		$this->assertEquals(3.075, $this->amountByList($eSubscription), 'par la cagnotte, la liste ne garde pas la somme exacte');
		$this->assertEquals(3.075, $this->amountByRecord($eSubscription), 'par la cagnotte, la fiche ne garde pas la somme exacte');

	}

	public function testTheWalletSellsAPostponedCaseWithTheDateOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->orderScene(Contract::WALLET, 1.004, [1 => '1', 2 => '1']);

		$eDistributionHost = $this->postpone($cDistribution, $eContract, $eSubscription);

		$this->assertEquals([[1.004, 2.0, 2.01]], $this->sold($eContract, $eDistributionHost, $eSubscription), 'par la cagnotte, la case reportée ne rejoint pas celle de la date');
		$this->assertEquals(2.008, $this->amountByList($eSubscription), 'par la cagnotte, la liste ne garde pas la somme exacte');

	}

	/**
	 * La commande par date signée d'un adhérent sur un contrat réglé par `$paymentMode`, au prix
	 * `$price`, ses cases posées sur les dates de rang `$numbers` (`[rang => quantité]`).
	 */
	private function orderScene(string $paymentMode, float $price, array $numbers): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, $price);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des valeurs à leur enum et la forme
		// des dates : le décor veut un état du contrat, pas le formulaire des réglages.
		$this->tune($eContract, ['paymentMode' => $paymentMode, 'paymentDates' => [$this->day(10)]]);

		$number = [];

		foreach($numbers as $position => $quantity) {
			$number[$this->nth($cDistribution, $position)['id'].'_'.$eProduct['id']] = $quantity;
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, $number);

		return [$eContract, $eSubscription, $cDistribution];

	}

	/**
	 * La livraison de la date de rang 1 reportée par le producteur sur celle de rang 2, qui porte déjà
	 * la case de la souscription, et que la fonction rend.
	 *
	 * Écriture directe de la livraison et de la ligne : le décor veut l'état qu'un report de livraison
	 * laisse (`DistributionHolder::POSTPONED`, la date gardée au contrat et ses cases servies sur la
	 * date d'accueil, `selectHosted()`), et `build()` ne vérifierait que l'appartenance du statut à
	 * son enum et de la date d'accueil au contrat, que le calendrier du décor garantit.
	 */
	private function postpone(\Collection $cDistribution, Contract $eContract, Subscription $eSubscription): Distribution {

		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$eDistributionHolder = DistributionHolder::model()
			->select(['id', 'status'])
			->whereDistribution($eDistributionOrigin)
			->whereProducer($eContract['producer'])
			->get();

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id', 'postponedTo'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionOrigin)
			->get();

		if($this->assertDecorPresent($eDistributionHolder->notEmpty() and $eSubscriptionDistribution->notEmpty(), 'la livraison du producteur et la ligne de la souscription sur la date reportée') === FALSE) {
			return new Distribution();
		}

		$eDistributionHolder['status'] = DistributionHolder::POSTPONED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;
		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['postponedTo']);

		return $eDistributionHost;

	}

	/** Le montant de la souscription lu comme les listes le lisent (`fillAmountsBySubscriptions()`). */
	private function amountByList(Subscription $eSubscription): float {

		$cSubscription = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		return $cSubscription[$eSubscription['id']]['amount'];

	}

	/** Le montant de la souscription lu comme sa fiche le lit (`fillInContract()`). */
	private function amountByRecord(Subscription $eSubscription): float {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

		return $eSubscriptionRead['amount'];

	}

	/** Ce que l'annulation de la date retirerait à la souscription (`prepareDeductedByDistributions()`). */
	private function amountDeducted(Distribution $eDistribution, Subscription $eSubscription): float {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$cSubscriptionDistribution = SubscriptionDistributionLib::prepareDeductedByDistributions(new \Collection([$eDistributionRead['id'] => $eDistributionRead]))
			->find(fn(SubscriptionDistribution $e) => $e['subscription']->is($eSubscription));

		return $cSubscriptionDistribution->first()['amountDeducted'];

	}

	/** Le montant de la souscription sur l'onglet Adhérents du contrat (`fillPeriod()`). */
	private function amountByContract(Contract $eContract, Subscription $eSubscription): float {

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

		ContractLib::prepareSettings($eContractRead);

		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);

		SubscriptionDistributionLib::fillPeriod($eContractRead);

		return $eContractRead['cSubscription'][$eSubscription['id']]['amount'];

	}

	/**
	 * Les lignes que la vente de la date porte pour la souscription, `[prix unitaire, quantité, prix]`,
	 * rangées par identifiant.
	 */
	private function sold(Contract $eContract, Distribution $eDistribution, Subscription $eSubscription): array {

		$this->connect($this->userProducer);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$cItem = \selling\Item::model()
			->select(['unitPrice', 'number', 'price'])
			->whereSubscription($eSubscription)
			->whereIngredientOf(NULL)
			->sort('id')
			->getCollection();

		$lines = [];

		foreach($cItem as $eItem) {
			$lines[] = [$eItem['unitPrice'], $eItem['number'], $eItem['price']];
		}

		return $lines;

	}

}
?>
