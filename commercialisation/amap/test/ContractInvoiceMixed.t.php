<?php
namespace amap;

/**
 * Une vente qui porte d'autres lignes que celles du contrat ne se facture pas depuis lui (décidé le
 * 2026-11-17) : l'écran de facturation d'un contrat ne compte que les lignes de ce contrat, et la
 * vente mêlée est nommée à part sur la fiche, qui renvoie à la facturation depuis les ventes.
 *
 * Une vente se fait par adhérent et par date (`SaleLib::createByDistribution()`), donc un adhérent
 * engagé à deux contrats d'un même producteur livrés le même jour reçoit une seule vente, qui porte
 * les lignes des deux. Le contrat d'une vente se lit par ses lignes (`selling\Item::$subscription`).
 *
 * Ce qui s'y prouve, sur une scène montée par le test :
 * 1. deux contrats facturés au mois sur les mêmes dates, Camille engagée aux deux, Damien au premier :
 *    l'écran de facturation de chaque mois du premier ne propose que les ventes de Damien,
 *    `getIdsForInvoice()` ne rend aucune vente de Camille, et la fiche du contrat compte les ventes
 *    de Camille à part ;
 * 2. à chaque livraison, une période dont toutes les ventes portent aussi l'autre contrat n'ouvrirait
 *    qu'un écran sans vente : la fiche ne la propose pas et garde le compte des ventes mêlées, que le
 *    menu nomme seul ;
 * 3. au mois, seul le mois qui porte une vente de ce seul contrat est proposé.
 *
 * Lancement : dev/test package=amap file=ContractInvoiceMixed
 */
class ContractInvoiceMixedTest extends SubscriptionFixtureTest {

	public function testAMixedSaleIsLeftAsideFromTheContractInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->legalInfo();

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->invoiceBy($eContract, Contract::MONTHLY);
		$this->invoiceBy($eContractOther, Contract::MONTHLY);

		$eCustomerCamille = $this->customer($eStructureAmap, 'Camille');

		$eSubscriptionCamille = $this->engage($eStructureAmap, $eContract, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCamilleOther = $this->engage($eStructureAmap, $eContractOther, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDamien = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Damien'), $eProduct, $ePoint, $cDistribution);

		$this->deliver($eContract, $cDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 3)))->modify('+10 days')->format('Y-m-d').' 10:00:00');

		$salesCamille = $this->salesOf($eSubscriptionCamille);
		$salesMixed = array_values(array_intersect($salesCamille, $this->salesOf($eSubscriptionCamilleOther)));
		$salesDamien = $this->salesOf($eSubscriptionDamien);

		if($this->assertDecorPresent(count($salesMixed) === 4 and count($salesDamien) === 4, 'quatre ventes de Camille qui portent les deux contrats, quatre ventes de Damien') === FALSE) {
			return;
		}

		$invoiced = SubscriptionLib::getInvoicedByContract($eContract);
		$periods = ContractLib::getInvoicePeriods($eContract, $invoiced);

		if($this->assertDecorPresent($periods !== [], 'les mois du premier contrat proposés') === FALSE) {
			return;
		}

		$ids = [];
		$cSale = new \Collection();

		foreach($periods as $value => $period) {
			$ids = array_merge($ids, SaleLib::getIdsForInvoice($this->producer($eContract)['producer'], $invoiced[Contract::MONTHLY], $period['start'], $period['end']));
			$cSale->mergeCollection($this->invoiceScreen($eContract, $value));
		}

		sort($ids);

		$this->assertEquals([], array_values(array_intersect($ids, $salesMixed)), 'les ventes à facturer depuis le contrat portent les ventes de Camille, qui portent aussi l\'autre contrat');
		$this->assertEquals($salesDamien, array_values(array_intersect($ids, $salesDamien)), 'les ventes de Damien, qui ne portent que ce contrat, ne sont plus à facturer depuis lui');

		$this->assertEquals($salesDamien, $this->salesOnScreen($cSale), 'l\'écran de facturation du contrat ne propose pas que les ventes de Damien');
		$this->assertEquals($this->priceOf($salesDamien), round(array_sum($cSale->getColumn('priceIncludingVat')), 2), 'l\'écran de facturation compte des lignes d\'un autre contrat');

		$this->assertEquals(4, $this->invoiceMixed($eContract), 'la fiche du contrat ne compte pas à part les quatre ventes de Camille');
		$this->assertEquals(array_keys($periods), array_keys($this->contractRead($eContract)['invoicePeriods']), 'la fiche ne propose plus les mois qui portent les ventes de Damien');

	}

	public function testAPeriodWithOnlyMixedSalesIsNotOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->legalInfo();

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->invoiceBy($eContract, Contract::BY_DELIVERY);
		$this->invoiceBy($eContractOther, Contract::BY_DELIVERY);

		// Camille est la seule adhérente du premier contrat : chacune de ses ventes porte aussi le second.
		$eCustomerCamille = $this->customer($eStructureAmap, 'Camille');

		$eSubscriptionCamille = $this->engage($eStructureAmap, $eContract, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCamilleOther = $this->engage($eStructureAmap, $eContractOther, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);

		$this->deliver($eContract, $cDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 3)))->modify('+10 days')->format('Y-m-d').' 10:00:00');

		$salesCamille = $this->salesOf($eSubscriptionCamille);
		$salesMixed = array_values(array_intersect($salesCamille, $this->salesOf($eSubscriptionCamilleOther)));

		$periods = ContractLib::getInvoicePeriods($eContract, SubscriptionLib::getInvoicedByContract($eContract));

		if($this->assertDecorPresent(count($salesMixed) === 4 and $salesMixed === $salesCamille and count($periods) === 4, 'quatre ventes de Camille, toutes mêlées, et une période par livraison') === FALSE) {
			return;
		}

		$eContractRead = $this->contractRead($eContract);

		$this->assertEquals([], $eContractRead['invoicePeriods'], 'la fiche propose une période dont l\'écran de facturation n\'aurait aucune vente');
		$this->assertEquals(4, $eContractRead['invoiceMixed'], 'la fiche ne compte plus à part les quatre ventes de Camille, qui restent à facturer depuis les ventes');

	}

	public function testOnlyTheMonthsWithASaleToInvoiceAreOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8);

		$this->legalInfo();

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);

		$this->invoiceBy($eContract, Contract::MONTHLY);
		$this->invoiceBy($eContractOther, Contract::BY_DELIVERY);

		// Camille porte les deux contrats à chaque date, Damien ce seul contrat à la première date.
		$eCustomerCamille = $this->customer($eStructureAmap, 'Camille');

		$this->engage($eStructureAmap, $eContract, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractOther, $eCustomerCamille, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDamien = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Damien'), $eProduct, $ePoint, $cDistribution, [$this->nth($cDistribution, 0)['id']]);

		$this->deliver($eContract, $cDistribution);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 7)))->modify('+10 days')->format('Y-m-d').' 10:00:00');

		$firstAt = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$periods = ContractLib::getInvoicePeriods($eContract, SubscriptionLib::getInvoicedByContract($eContract));
		$periodsExpected = array_keys(array_filter($periods, fn(array $period) => $period['start'] <= $firstAt and $firstAt <= $period['end']));

		if($this->assertDecorPresent(count($this->salesOf($eSubscriptionDamien)) === 1 and count($periods) >= 2 and count($periodsExpected) === 1, 'une vente de Damien, et au moins deux mois proposés au contrat') === FALSE) {
			return;
		}

		$eContractRead = $this->contractRead($eContract);

		$this->assertEquals($periodsExpected, array_keys($eContractRead['invoicePeriods']), 'la fiche ne propose pas le seul mois de la vente de Damien');
		$this->assertEquals(8, $eContractRead['invoiceMixed'], 'la fiche ne compte plus à part les huit ventes de Camille');

	}

	/**
	 * Écrite en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, et
	 * l'écran de facturation ne veut que les trois colonnes que lit `isLegalInfo()`, que la transaction
	 * de la méthode défait.
	 */
	private function legalInfo(): void {

		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

	}

	private function invoiceBy(Contract $eContract, string $invoicing): void {

		$eContract['paymentMode'] = Contract::INVOICE;
		$eContract['invoicing'] = $invoicing;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des deux valeurs à leur enum et
		// qu'aucun rythme ancien n'est posé : les deux constantes passent, et le décor veut un état du
		// contrat, pas le formulaire.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** Les ventes de ces distributions créées puis livrées, par le chemin du produit. */
	private function deliver(Contract $eContract, \Collection $cDistribution): void {

		$eProducer = $this->producer($eContract);

		foreach($cDistribution as $eDistribution) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
		}

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection();

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

	}

	/** @return int[] les ventes qui portent une ligne de cette souscription, rangées */
	private function salesOf(Subscription $eSubscription): array {

		$sales = \selling\Item::model()
			->whereSubscription($eSubscription)
			->getColumn('sale')
			->getIds();

		$sales = array_values(array_unique($sales));
		sort($sales);

		return $sales;

	}

	/** @return int[] les ventes que l'écran de facturation propose, rangées */
	private function salesOnScreen(\Collection $cSale): array {

		$sales = [];

		foreach($cSale as $eSale) {
			$sales = array_merge($sales, array_map(intval(...), explode(',', $eSale['list'])));
		}

		sort($sales);

		return $sales;

	}

	private function priceOf(array $sales): float {

		return round(array_sum(\selling\Sale::model()
			->select('priceIncludingVat')
			->whereId('IN', $sales)
			->getColumn('priceIncludingVat')), 2);

	}

	/** Les lignes de l'écran de facturation, ouvert par l'adresse d'une entrée du menu « Facturer ». */
	private function invoiceScreen(Contract $eContract, string $period): \Collection {

		$this->connect($this->userProducer);

		$action = $this->executePageAction('selling/invoice:createMonthly', [
			'structure' => $this->producer($eContract)['producer']['id'],
			'contract' => $eContract['id'],
			'period' => $period
		], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran de facturation ne s\'ouvre pas sur '.$period.' ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cSale;

	}

	/** Le nombre de ventes mêlées que la fiche du contrat, côté producteur, pose pour le menu « Facturer ». */
	private function invoiceMixed(Contract $eContract): ?int {

		$eContractRead = $this->contractRead($eContract);

		return $eContractRead->offsetExists('invoiceMixed') ? $eContractRead['invoiceMixed'] : NULL;

	}

	/** Le contrat tel que sa fiche, côté producteur, le prépare pour l'en-tête. */
	private function contractRead(Contract $eContract): Contract {

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		return $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'])->eContract;

	}

}
?>
