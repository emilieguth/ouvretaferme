<?php
namespace amap;

/**
 * Ce que lisent les écrans et les ventes d'une commande par date : les cases date × produit
 * que la grille a écrites (`SubscriptionDistributionProduct`), et non la formule ni le prix de la
 * souscription, qui n'en a pas.
 *
 * Ce qui s'y prouve :
 * 1. la vente d'une date porte une ligne par produit commandé sur cette date, au prix figé de sa
 *    case, et chaque ligne porte la souscription ; la seconde exécution ne crée rien, l'anti-join de
 *    `SubscriptionDistributionLib::selectMissing()` voyant la souscription servie ;
 * 2. le montant de la saison est la somme des cases, quantité × prix figé, par les trois lectures
 *    du montant (la liste par `fillAmountsBySubscriptions()`, la fiche par `fillInContract()`, la
 *    grille du contrat par `fillPeriod()`, qui somme aussi les cases de chaque date), et une date
 *    sortie de la période du contrat en sort ;
 * 3. le document d'engagement et l'accusé de signature listent les produits de chaque date ;
 * 4. la fiche dit ce que la saison commande, produit par produit, sans prix de la distribution.
 *
 * « N à préparer » par produit est prouvé avec les autres chiffres du pli, dans
 * `DistributionPreparation.t.php`.
 *
 * Décor : `SubscriptionFixtureTest`, le contrat de la scène passé en commande par date, une seconde
 * ligne de produit à 5 €, la première à 3,50 €.
 *
 * Lancement : dev/test package=amap file=SubscriptionGridReader
 */
class SubscriptionGridReaderTest extends SubscriptionFixtureTest {

	public function testTheSaleCarriesOneLinePerProductAtTheFrozenPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistribution = $this->nth($cDistribution, 0);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '1.5',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1'
		]);

		// Le prix figé s'écarte du prix courant, ce que seul un changement de tarif après la signature
		// produit : la vente doit lire la case, pas la ligne du contrat. Écrit sans `build()` parce que
		// le produit n'a aucun geste qui modifie le prix d'une case, et c'est justement ce qui la fige.
		$eSubscriptionDistributionProduct = SubscriptionDistributionProduct::model()
			->select(['id'])
			->whereSubscriptionDistribution(SubscriptionDistribution::model()
				->select(['id'])
				->whereSubscription($eSubscription)
				->whereDistribution($eDistribution)
				->get())
			->whereProduct($eProduct)
			->get();

		SubscriptionDistributionProduct::model()->update($eSubscriptionDistributionProduct, ['unitPrice' => 4.2]);

		$eProducer = $this->producer($eContract);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$cItem = $this->itemsBySubscription($eSubscription, $eDistribution);

		$this->assertEquals(2, $cItem->count(), 'la vente ne porte pas une ligne par produit commandé sur la date');

		if($this->assertDecorPresent($cItem->offsetExists($eProduct['id']) and $cItem->offsetExists($eProductSecond['id']), 'une ligne de vente pour chacun des deux produits commandés') === FALSE) {
			return;
		}

		$this->assertEquals(4.2, $cItem[$eProduct['id']]['unitPrice'], 'la ligne du premier produit ne porte pas le prix figé de sa case');
		$this->assertEquals(2.0, $cItem[$eProduct['id']]['number'], 'la ligne du premier produit ne porte pas la quantité de sa case');
		$this->assertEquals(5.0, $cItem[$eProductSecond['id']]['unitPrice'], 'la ligne du second produit ne porte pas le prix figé de sa case');
		$this->assertEquals(1.5, $cItem[$eProductSecond['id']]['number'], 'la ligne du second produit ne porte pas la quantité de sa case');

		foreach($cItem as $eItem) {
			$this->assertEquals($eSubscription['id'], $eItem['subscription']['id'], 'une ligne de la commande ne porte pas sa souscription');
		}

		$fw = new \FailWatch();

		$this->assertTrue(SaleLib::createByDistribution($eProducer, $eDistribution)->empty(), 'la seconde exécution rend une vente');
		$this->assertTrue($fw->has('Distribution::salesNone'), 'la seconde exécution ne dit pas qu\'il n\'y avait rien à créer');
		$this->assertEquals(2, $this->itemsBySubscription($eSubscription, $eDistribution)->count(), 'la seconde exécution a doublé les lignes');

	}

	public function testTheSeasonAmountIsTheSumOfTheCells(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		// 2 × 3,50 + 1,5 × 5 le premier jour, 1 × 3,50 le deuxième, 2 × 5 le troisième : 28 €.
		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2',
			$this->nth($cDistribution, 0)['id'].'_'.$eProductSecond['id'] => '1.5',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 2)['id'].'_'.$eProductSecond['id'] => '2'
		]);

		$this->assertEquals([28.0, 3], $this->amountByList($eSubscription), 'la liste ne somme pas les cases');
		$this->assertEquals([28.0, 3], $this->amountByRecord($eSubscription), 'la fiche ne somme pas les cases');

		$eContractSeason = $this->readSeason($eContract);

		$this->assertEquals(28.0, $eContractSeason['cSubscription'][$eSubscription['id']]['amount'], 'la grille de la saison ne somme pas les cases');
		$this->assertEquals(14.5, $eContractSeason['amounts'][$this->nth($cDistribution, 0)['id']], 'le montant d\'une date de la saison ne somme pas ses cases');
		$this->assertEquals(3.5, $eContractSeason['baskets'][$this->nth($cDistribution, 0)['id']], 'les quantités d\'une date de la saison ne somment pas ses cases');
		$this->assertEquals(28.0, $this->amountByMonths($eContractSeason, $eSubscription), 'les mois de la grille ne somment pas les cases de leurs dates');

		// La troisième date sort de la période : ses deux euros fois cinq sortent du montant, comme le
		// panier d'une saison de paniers sorti de la période.
		$this->movePeriod($eContract, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->assertEquals([18.0, 2], $this->amountByList($eSubscription), 'la liste compte une case hors période');
		$this->assertEquals([18.0, 2], $this->amountByRecord($eSubscription), 'la fiche compte une case hors période');

	}

	public function testTheDocumentAndTheMailListTheProductsOfADate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// `period()` part du jour. Figée en juin, la saison tient dans une année, et ses dates s'écrivent
		// sans l'année que le titre cherché plus bas ne porte pas.
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eDistribution = $this->nth($cDistribution, 1);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '1.5'
		]);

		$products = encode($eProduct['name']).'&nbsp;×&nbsp;2, '.encode($eProductSecond['name']).'&nbsp;×&nbsp;1,5';
		$day = DistributionUi::getDayTitle($this->getDeliveryDate($eDistribution));

		$document = $this->engagement($eSubscription);

		$this->assertTrue(str_contains($document, $day.' <span class="color-muted">'.$products.'</span>'), 'le document ne liste pas les produits de la date');

		[, , $html] = MailUi::getSubscriptionSignedMail(SubscriptionLib::getForMail($eSubscription));

		$this->assertTrue(str_contains($html, $products), 'l\'accusé ne liste pas les produits de la date');
		$this->assertTrue(str_contains($html, \util\TextUi::money(14.5)), 'l\'accusé n\'annonce pas le montant de la saison');

	}

	public function testTheRecordShowsTheOrderedProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProductSecond['id'] => '1.5'
		]);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$ordered = [];

		foreach($eSubscriptionRead['cSubscriptionDistributionProductSeason'] as $eSubscriptionDistributionProduct) {
			$ordered[] = [$eSubscriptionDistributionProduct['product']['id'], (float)$eSubscriptionDistributionProduct['number']];
		}

		// Les produits suivent les colonnes de la grille, celles des lignes du contrat.
		$this->assertEquals([[$eProduct['id'], 3.0], [$eProductSecond['id'], 1.5]], $ordered, 'la fiche ne somme pas la saison produit par produit, dans l\'ordre de la grille');

	}

	/** Les lignes de vente de cette souscription sur cette date, indexées par produit. */
	protected function itemsBySubscription(Subscription $eSubscription, Distribution $eDistribution): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'subscription', 'unitPrice', 'number'])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->getCollection(NULL, NULL, 'product');

	}

	/** Le montant et les distributions facturées, lus comme la liste des souscriptions les lit. */
	protected function amountByList(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionLib::fillAmountsBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]));

		return [$eSubscriptionRead['amount'], $eSubscriptionRead['billedDistributions']];

	}

	/** Les mêmes, lus comme la fiche les lit (`$prepareFigures`, `page/subscription.p.php`). */
	protected function amountByRecord(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);

		return [$eSubscriptionRead['amount'], $eSubscriptionRead['billedDistributions']];

	}

	/**
	 * Ce que les mois de l'onglet Adhérents facturent à une souscription, additionnés : chaque mois
	 * daté choisi tour à tour, comme le choisit la frise (`fillPeriodMonth()`).
	 */
	protected function amountByMonths(Contract $eContractSeason, Subscription $eSubscription): float {

		SubscriptionDistributionLib::fillPeriodMonth($eContractSeason, NULL);

		$months = array_keys(array_filter($eContractSeason['periodMonths'], fn(?array $monthData) => $monthData !== NULL));

		$amount = 0.0;

		foreach($months as $month) {

			SubscriptionDistributionLib::fillPeriodMonth($eContractSeason, $month);
			SubscriptionDistributionLib::fillSubscriptionsMonth($eContractSeason);

			$amount += $eContractSeason['cSubscription'][$eSubscription['id']]['amountMonth'];

		}

		return $amount;

	}

	/** La saison du contrat, lue comme son onglet Adhérents la lit (`page/contract.p.php`). */
	protected function readSeason(Contract $eContract): Contract {

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

		ContractLib::prepareSettings($eContractRead);

		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);

		SubscriptionDistributionLib::fillPeriod($eContractRead);

		return $eContractRead;

	}

}
?>
