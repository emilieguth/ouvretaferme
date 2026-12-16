<?php
namespace amap;

/**
 * Un contrat dont la formule est un produit composé, de la souscription à la résiliation (lot
 * Composé).
 *
 * Le panier vaut 12 € et sa composition porte un ingrédient, 3 × 2 €. La saison compte quatre
 * distributions et le contrat se règle par la cagnotte. Chaque total se compare à sa valeur calculée
 * à la main, et c'est le compte de l'ingrédient qui les distingue : le compter avec le panier
 * donnerait 24 € par panier au lieu de 12 €.
 *
 * Ce qui s'y prouve :
 * 1. le producteur et l'adhérent souscrivent au panier composé par la route de création, au prix du
 *    panier : 48 € pour quatre distributions, sans aucune échéance ;
 * 2. la vente d'une distribution porte le panier et, sous lui, son ingrédient, comme `selling` le fait
 *    hors AMAP : une ligne mère à 12 €, un ingrédient à 3 unités, une vente à 12 € ;
 * 3. la bande de la distribution compte le panier une fois, avant comme après la création des ventes,
 *    et la préparation ne range que le panier, pas son ingrédient ;
 * 4. une absence reportée porte le panier et son ingrédient sur la date d'accueil, en double, sans
 *    toucher au montant de la souscription, que les ventes existent déjà ou naissent après ;
 * 5. une absence déduite retire le panier et son ingrédient, et le montant suit ;
 * 6. une résiliation retire le panier et son ingrédient des dates qui sortent, et le montant suit ;
 * 7. la date de boutique range chaque produit sous le contrat qui le sert en formule : l'ingrédient,
 *    qui hérite de la souscription du panier, ne l'en déloge plus.
 *
 * Décor : `CompositeFixtureTest`, dont la saison commence dans trente jours.
 *
 * Lancement : dev/test package=amap file=ContractComposed
 */
class ContractComposedTest extends CompositeFixtureTest {

	const PRICE = 12.0;
	const INGREDIENT_NUMBER = 3.0;
	const WEEKS = 4;

	public function testBothSidesSubscribeToTheCompositeAtItsPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eCustomerProducerSide = $this->customer($eStructureAmap, 'Noé');

		[$action] = $this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomerProducerSide, $eProductComposite, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']);
		$this->assertEquals(\RedirectAction::class, $action, 'le producteur ne peut pas inscrire au panier composé');

		$eSubscriptionProducerSide = $this->subscriptionOf($eContract, $eCustomerProducerSide);
		SubscriptionLib::sign($eSubscriptionProducerSide, $this->consent());

		$eUserMember = $this->getUser($this->userEmployee);
		$eCustomerMemberSide = $this->customer($eStructureAmap, 'Maëlle', $eUserMember);

		$this->connect($this->userEmployee);

		[$action] = $this->executePage('amap/subscription:doCreate', $this->post($eContract, $eCustomerMemberSide, $eProductComposite, $ePoint, $cDistribution->getIds()));
		$this->assertEquals(\RedirectAction::class, $action, 'l\'adhérent ne peut pas souscrire au panier composé');

		$eSubscriptionMemberSide = $this->subscriptionOf($eContract, $eCustomerMemberSide);
		SubscriptionLib::sign($eSubscriptionMemberSide, $this->consent());

		$this->connect($this->userProducer);

		foreach([$eSubscriptionProducerSide, $eSubscriptionMemberSide] as $eSubscription) {

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

			$this->assertEquals(Subscription::SIGNED, $eSubscriptionRead['status'], 'la souscription au panier composé n\'est pas signée');
			$this->assertEquals($eProductComposite['id'], $eSubscriptionRead['product']['id'], 'la souscription ne porte pas le panier composé');
			$this->assertEquals(self::PRICE, (float)$eSubscriptionRead['unitPrice'], 'la souscription ne porte pas le prix du panier');

			$this->assertEquals(48.0, $this->amount($eSubscription), 'le montant ne vaut pas 4 × 12 €');
			$this->assertEquals(0, SubscriptionPaymentLib::getBySubscription($eSubscription)->count(), 'la souscription en cagnotte pose des échéances');

		}

		$eSubscriptionRecord = SubscriptionLib::getById($eSubscriptionMemberSide['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscriptionRecord, SubscriptionDistributionLib::getBySubscription($eSubscriptionRecord));
		SubscriptionLib::fillAmounts($eSubscriptionRecord, $eSubscriptionRecord['keptInContract'], $eSubscriptionRecord['absentInContract']);

		$this->assertEquals([4, self::PRICE, TRUE], [$eSubscriptionRecord['billedDistributions'], (float)$eSubscriptionRecord['amountDistributionShown'], $eSubscriptionRecord['calculationShown']], 'la fiche de l\'adhérent n\'annonce pas 4 paniers à 12 €');

	}

	public function testTheSaleCarriesTheCompositeAndItsIngredientOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$eDistribution = $this->nth($this->serve($eContract, $cDistribution, 1), 0);

		$eSale = $this->salesOn($eDistribution)->first();

		$this->assertEquals(
			[[$eProductComposite['id'], 1.0, self::PRICE, $eSubscription['id']]],
			$this->mothersOf($eSale),
			'la vente ne porte pas une ligne de panier composé, à 1 × 12 €, de la souscription'
		);

		$this->assertEquals(
			[[self::INGREDIENT_NUMBER, $eSubscription['id']]],
			$this->ingredientsOf($eSale),
			'le panier n\'a pas son ingrédient à 3 unités, rattaché à la souscription'
		);

		$eSaleRead = $this->saleRead($eSale);

		$this->assertEquals(self::PRICE, (float)$eSaleRead['priceIncludingVat'], 'la vente compte l\'ingrédient avec le panier');
		$this->assertEquals(1, $eSaleRead['items'], 'la vente compte l\'ingrédient parmi ses articles');

	}

	public function testTheDistributionCountsTheCompositeOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maëlle'), $eProductComposite, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals([2, 2.0, 24.0], [$eDistribution['pendingCustomers'], $eDistribution['pendingNumber'], $eDistribution['pendingAmount']], 'la bande n\'annonce pas deux paniers à 12 € à servir');
		$this->assertEquals([$eProductComposite['id'] => [2, 2.0]], $this->preparationOf($eDistribution), 'la préparation ne range pas deux paniers composés, et eux seuls');

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals([2, 24.0, 0], [$eDistribution['salesCount'], $eDistribution['salesAmount'], $eDistribution['pendingCustomers']], 'la bande ne compte pas deux ventes à 12 € une fois servies');
		$this->assertEquals([$eProductComposite['id'] => [2, 2.0]], $this->preparationOf($eDistribution), 'la préparation des paniers servis compte l\'ingrédient');

	}

	public function testAPostponedAbsenceCarriesTheIngredientToTheHostDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene(Contract::POSTPONE);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$cDistributionServed = $this->serve($eContract, $cDistribution, 2);

		$eDistributionLeft = $this->nth($cDistributionServed, 0);
		$eDistributionHost = $this->nth($cDistributionServed, 1);

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);

		$eSaleLeft = $this->salesOn($eDistributionLeft)->first();
		$eSaleHost = $this->salesOn($eDistributionHost)->first();

		$this->assertEquals(0, $this->itemsOf($eSaleLeft)->count(), 'le panier ou son ingrédient est resté sur la date quittée');
		$this->assertEquals(\selling\Sale::CANCELED, $eSaleLeft['preparationStatus'], 'la vente vidée de son panier n\'est pas annulée');

		$this->assertEquals([[$eProductComposite['id'], 2.0, self::PRICE, $eSubscription['id']]], $this->mothersOf($eSaleHost), 'la date d\'accueil ne porte pas deux paniers');
		$this->assertEquals([[2 * self::INGREDIENT_NUMBER, $eSubscription['id']]], $this->ingredientsOf($eSaleHost), 'l\'ingrédient n\'a pas suivi le report du panier');
		$this->assertEquals(24.0, (float)$this->saleRead($eSaleHost)['priceIncludingVat'], 'la vente d\'accueil ne vaut pas deux paniers');

		$this->assertEquals(48.0, $this->amount($eSubscription), 'un report a changé le montant');

	}

	public function testAPostponedAbsenceBeforeTheSalesDoublesTheIngredientAtCreation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene(Contract::POSTPONE);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$eDistributionLeft = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $eDistributionLeft, $eDistributionHost);

		$this->serve($eContract, $cDistribution, 2);

		$this->assertTrue($this->salesOn($eDistributionLeft)->empty(), 'une vente est née sur la date quittée');

		$eSaleHost = $this->salesOn($eDistributionHost)->first();

		$this->assertEquals([[$eProductComposite['id'], 2.0, self::PRICE, $eSubscription['id']]], $this->mothersOf($eSaleHost), 'la vente d\'accueil ne naît pas avec deux paniers');
		$this->assertEquals([[2 * self::INGREDIENT_NUMBER, $eSubscription['id']]], $this->ingredientsOf($eSaleHost), 'l\'ingrédient ne naît pas au double du panier reporté');
		$this->assertEquals(24.0, (float)$this->saleRead($eSaleHost)['priceIncludingVat'], 'la vente d\'accueil ne vaut pas deux paniers');

	}

	public function testADeductedAbsenceTakesTheIngredientAndLowersTheAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene(Contract::DEDUCT);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$cDistributionServed = $this->serve($eContract, $cDistribution, 2);

		$eDistributionKept = $this->nth($cDistributionServed, 0);
		$eDistributionLeft = $this->nth($cDistributionServed, 1);

		$this->absent($eSubscription, $eDistributionLeft, new Distribution());

		$eSaleLeft = $this->salesOn($eDistributionLeft)->first();

		$this->assertEquals(0, $this->itemsOf($eSaleLeft)->count(), 'le panier ou son ingrédient est resté sur la date d\'absence');
		$this->assertEquals(\selling\Sale::CANCELED, $eSaleLeft['preparationStatus'], 'la vente vidée de son panier n\'est pas annulée');
		$this->assertEquals([[self::INGREDIENT_NUMBER, $eSubscription['id']]], $this->ingredientsOf($this->salesOn($eDistributionKept)->first()), 'la date gardée a perdu son ingrédient');

		$this->assertEquals(36.0, $this->amount($eSubscription), 'le montant ne vaut pas 3 × 12 €');

	}

	public function testTerminationTakesTheIngredientAndLowersTheAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$cDistributionServed = $this->serve($eContract, $cDistribution, 2);

		$eDistributionKept = $this->nth($cDistributionServed, 0);
		$eDistributionLeft = $this->nth($cDistributionServed, 1);

		$this->assertTrue($this->terminate($eSubscription, $this->getDeliveryDate($eDistributionKept)) === NULL, 'la résiliation est refusée');

		$this->connect($this->userProducer);

		$this->assertEquals(0, $this->itemsOf($this->salesOn($eDistributionLeft)->first())->count(), 'le panier ou son ingrédient est resté sur la date qui sort');

		$eSaleKept = $this->salesOn($eDistributionKept)->first();

		$this->assertEquals([[self::INGREDIENT_NUMBER, $eSubscription['id']]], $this->ingredientsOf($eSaleKept), 'la date gardée a perdu son ingrédient');
		$this->assertEquals(self::PRICE, (float)$this->saleRead($eSaleKept)['priceIncludingVat'], 'la vente gardée ne vaut plus un panier');

		$this->assertEquals(12.0, $this->amount($eSubscription), 'le montant ne vaut pas un panier de 12 €');

	}

	public function testTheShopDateNamesTheContractThatServesTheIngredientAsAFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProductIngredient = $this->product(2.0);

		[$eStructureAmap, $eContract, $eProductComposite, $ePoint, $cDistribution] = $this->composedScene(eProductIngredient: $eProductIngredient);

		$eContractIngredient = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$this->offer($eCatalog, $eProductIngredient);
		$this->line($eContractIngredient, $eProductIngredient, $eCatalog);
		$this->open($eContractIngredient);

		$this->engage($eStructureAmap, $eContractIngredient, $this->customer($eStructureAmap, 'Maëlle'), $eProductIngredient, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$eDistribution = $this->nth($this->serve($eContract, $cDistribution, 1), 0);

		$items = 0;

		foreach($this->salesOn($eDistribution) as $eSale) {
			$items += $this->itemsOf($eSale)->count();
		}

		$this->assertEquals(3, $items, 'les deux ventes ne portent pas la formule, le panier et son ingrédient, le décor ne prouve rien');

		$contracts = [];

		foreach(ContractLib::getByShopDate($eDistribution['shopDate']) as $productId => $eContractServing) {
			$contracts[$productId] = $eContractServing['id'];
		}

		ksort($contracts);

		$this->assertEquals(
			[$eProductIngredient['id'] => $eContractIngredient['id'], $eProductComposite['id'] => $eContract['id']],
			$contracts,
			'la date de boutique rend le produit sous le contrat du panier qui le contient, et non sous celui qui le sert en formule'
		);

	}

	/**
	 * Le contrat du décor commun, réglé par la cagnotte, et le panier composé dont la composition
	 * commence à la première date, sur l'ingrédient passé s'il l'est. Rendu au nom du producteur.
	 */
	private function composedScene(string $absence = Contract::POSTPONE, \product\Product $eProductIngredient = new \product\Product()): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(weeks: self::WEEKS);

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut un
		// état du contrat, pas le formulaire des réglages, comme `SubscriptionPaymentTest`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$this->tune($eContract, ['absence' => $absence]);

		$eProductComposite = $this->composite($eContract, $this->getDeliveryDate($this->nth($cDistribution, 0)), $eProductIngredient);

		$this->connect($this->userProducer);

		return [$eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $eProductComposite, $ePoint, $cDistribution];

	}

	private function subscriptionOf(Contract $eContract, \selling\Customer $eCustomer): Subscription {

		return Subscription::model()
			->select(Subscription::getSelection())
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

	}

	/** L'absence de la souscription sur cette date, reportée sur la seconde ou déduite si elle est vide. */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => $eDistributionHost->empty() ? '' : $eDistributionHost['id']]);

	}

	/** Les lignes mères de la vente : produit, quantité, prix unitaire et souscription. */
	private function mothersOf(\selling\Sale $eSale): array {

		return array_values($this->itemsOf($eSale)
			->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->empty())
			->makeArray(fn(\selling\Item $eItem) => [$eItem['product']['id'], (float)$eItem['number'], (float)$eItem['unitPrice'], $eItem['subscription']['id']]));

	}

	/** Les ingrédients de la vente : quantité et souscription. */
	private function ingredientsOf(\selling\Sale $eSale): array {

		return array_values($this->itemsOf($eSale)
			->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->notEmpty())
			->makeArray(fn(\selling\Item $eItem) => [(float)$eItem['number'], $eItem['subscription']['id']]));

	}

	/** Les produits de la préparation, chacun avec son nombre d'adhérents et de paniers. */
	private function preparationOf(Distribution $eDistribution): array {

		$preparation = [];

		foreach($eDistribution['cProduct'] as $productId => $eProduct) {
			$preparation[$productId] = [$eProduct['cCustomer']->count(), (float)$eProduct['cCustomer']->sum('numberDistribution')];
		}

		return $preparation;

	}

	/** Le montant de la souscription, lu comme la fiche le lit. */
	private function amount(Subscription $eSubscription): float {

		$eSubscription = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

		return (float)$eSubscription['amount'];

	}

}
?>
