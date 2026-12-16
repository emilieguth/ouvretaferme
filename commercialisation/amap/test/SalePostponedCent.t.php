<?php
namespace amap;

/**
 * G11-03c : réglée date par date, à la distribution ou par la cagnotte, la vente d'une date vaut
 * au centime le nombre de paniers servis × le prix payé d'une date, comme la saison
 * (`SubscriptionPaymentLib::getUnitPricePaid()`).
 *
 * Quatre dates à 3,335 € font une saison de 4 × 3,34 € = 13,36 €. Un panier reporté est servi sur la
 * ligne de la date d'accueil, de quantité 2 (R-29), que `selling` arrondit une seule fois : au prix
 * de la souscription, elle valait 6,67 €, et les ventes 13,35 € pour 13,36 € de saison.
 *
 * Ce qui s'y prouve :
 * 1. le panier reporté se vend 6,68 €, et les ventes de la saison valent 13,36 €, que la vente
 *    d'accueil naisse après l'absence ou avant ;
 * 2. la bande de la date d'accueil annonce ce que la vente vaudra ;
 * 3. un panier composé reporté se vend de même, et ses ingrédients se partagent les 6,68 € ;
 * 4. une quantité qui ne divise pas le prix payé se vend au quotient arrondi au dix-millième :
 *    2,80 kg à 1,33 € font 3,72 € la date, 7,44 € avec un report, à 1,3286 € le kilo ;
 * 5. le prix d'une ligne, mode par mode : arrondi au centime à la date, divisé par la quantité, et
 *    gardé sur la saison.
 *
 * Lancement : dev/test package=amap file=SalePostponedCent
 */
class SalePostponedCentTest extends CompositeFixtureTest {

	const PRICE = 3.335;
	const WEEKS = 4;

	public function testThePostponedBasketIsSoldAtTheCentOfItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		if($this->assertDecorPresent($cDistribution->count() === self::WEEKS, 'une saison de quatre distributions') === FALSE) {
			return;
		}

		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $eDistributionHost);

		$eProducer = $this->producer($eContract);

		SaleLib::fillSales($eProducer, $eDistributionHost);

		$this->assertEquals(6.68, $eDistributionHost['pendingAmount'], 'la bande de la date d\'accueil n\'annonce pas deux paniers à 3,34 €');

		$this->serve($eContract, $cDistribution, self::WEEKS);

		$this->assertEquals([[2.0, 3.34, 6.68]], $this->mothersOn($eDistributionHost), 'la date d\'accueil ne vend pas deux paniers à 3,34 €');

		SaleLib::fillSales($eProducer, $eDistributionHost);

		$this->assertEquals(6.68, $eDistributionHost['salesAmount'], 'la bande de la date d\'accueil ne dit plus, une fois servie, ce qu\'elle annonçait');

		$this->assertEquals(13.36, $this->amount($eSubscription), 'témoin : la saison ne vaut pas 4 × 3,34 €, ce test ne prouve donc rien');
		$this->assertEquals(13.36, $this->sold($cDistribution), 'les ventes de la saison ne valent pas la saison');

	}

	public function testABasketPostponedOnASaleAlreadyMadeIsSoldAtTheCentOfItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		if($this->assertDecorPresent($cDistribution->count() === self::WEEKS, 'une saison de quatre distributions') === FALSE) {
			return;
		}

		$this->serve($eContract, $cDistribution, self::WEEKS);

		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $eDistributionHost);

		$this->assertEquals([[2.0, 3.34, 6.68]], $this->mothersOn($eDistributionHost), 'le report sur une vente déjà créée ne la porte pas à deux paniers à 3,34 €');
		$this->assertEquals(13.36, $this->sold($cDistribution), 'les ventes de la saison ne valent pas la saison');

	}

	public function testAPostponedCompositeIsSoldAtTheCentAndItsIngredientsShareIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(self::WEEKS);

		// Sans `build()`, qui ne vérifierait que l'appartenance des valeurs à leur enum : le décor veut un
		// état du contrat, pas le formulaire des réglages, comme `ContractComposedTest`. Par la cagnotte,
		// l'autre mode réglé date par date, quand le panier simple se règle à la distribution.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eProductComposite = $this->composite($eContract, $this->getDeliveryDate($this->nth($cDistribution, 0)), price: self::PRICE);

		$this->connect($this->userProducer);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);

		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $eDistributionHost);

		$this->serve($eContract, $cDistribution, 2);

		$this->assertEquals([[2.0, 3.34, 6.68]], $this->mothersOn($eDistributionHost), 'la date d\'accueil ne vend pas deux paniers composés à 3,34 €');

		$cItemIngredient = $this->linesOn($eDistributionHost)->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->notEmpty());

		if($this->assertDecorPresent($cItemIngredient->notEmpty(), 'un ingrédient sous le panier composé de la date d\'accueil') === FALSE) {
			return;
		}

		$this->assertEquals(6.68, round($cItemIngredient->sum('price'), 2), 'les ingrédients ne se partagent pas les 6,68 € du panier composé');
		$this->assertEquals(6.68, (float)$this->saleRead($this->salesOn($eDistributionHost)->first())['priceIncludingVat'], 'la vente d\'accueil ne vaut pas deux paniers composés à 3,34 €');

	}

	public function testAQuantityThatDoesNotDivideThePriceIsSoldAtTheCentOfItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(self::WEEKS);

		$this->tune($eContract, ['paymentMode' => Contract::SALE, 'absence' => Contract::POSTPONE]);

		// Une formule de 2,80 kg à 1,33 € le kilo : la souscription d'une part en porte la quantité.
		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];
		$eProductKilo = $this->product(1.33);
		$this->offer($eCatalog, $eProductKilo);
		$this->line($eContract, $eProductKilo, $eCatalog, 2.8);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductKilo, $ePoint, $cDistribution);

		if($this->assertDecorPresent($cDistribution->count() === self::WEEKS and (float)SubscriptionLib::getById($eSubscription['id'], ['number'])['number'] === 2.8, 'une saison de quatre distributions et une souscription de 2,80 kg') === FALSE) {
			return;
		}

		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $eDistributionHost);

		$this->serve($eContract, $cDistribution, self::WEEKS);

		$this->assertEquals([[5.6, 1.3286, 7.44]], $this->mothersOn($eDistributionHost), 'la date d\'accueil ne vend pas deux fois 3,72 €');
		$this->assertEquals([[2.8, 1.3286, 3.72]], $this->mothersOn($this->nth($cDistribution, 2)), 'une date ne vend pas 3,72 €');

		$this->assertEquals(14.88, $this->amount($eSubscription), 'témoin : la saison ne vaut pas 4 × 3,72 €, ce test ne prouve donc rien');
		$this->assertEquals(14.88, $this->sold($cDistribution), 'les ventes de la saison ne valent pas la saison');

	}

	public function testTheLinePriceFollowsThePaymentMode(): void {

		$this->assertEquals(3.34, SubscriptionPaymentLib::getUnitPricePaid(Contract::SALE, self::PRICE, 1.0), 'à la distribution, le panier à 3,335 € ne se vend pas 3,34 €');
		$this->assertEquals(3.34, SubscriptionPaymentLib::getUnitPricePaid(Contract::WALLET, self::PRICE, 1.0), 'par la cagnotte, le panier à 3,335 € ne se vend pas 3,34 €');

		// 2 × 1,115 € = 2,23 € la date, qu'aucun prix au centime multiplié par 2 ne rend : le prix de
		// la ligne est au dix-millième, et c'est ici le prix de la souscription.
		$this->assertEquals(1.115, SubscriptionPaymentLib::getUnitPricePaid(Contract::SALE, 1.115, 2.0), 'une quantité de 2 ne garde pas le prix qui rend 2,23 € la date');

		// 2,80 × 1,33 € = 3,72 € la date, que la quantité ne divise pas juste : le quotient s'arrondit
		// au dix-millième, et 1,3286 € × 2,80 rend encore 3,72 €.
		$this->assertEquals(1.3286, SubscriptionPaymentLib::getUnitPricePaid(Contract::SALE, 1.33, 2.8), 'une quantité qui ne divise pas le prix payé ne prend pas le quotient au dix-millième');

		$this->assertEquals(self::PRICE, SubscriptionPaymentLib::getUnitPricePaid(Contract::INVOICE, self::PRICE, 1.0), 'sur facture, la saison se paie d\'un bloc et la ligne perd le prix du contrat');
		$this->assertEquals(NULL, SubscriptionPaymentLib::getUnitPricePaid(Contract::SALE, NULL, 1.0), 'une souscription sans formule prend un prix');

	}

	/**
	 * Le contrat à quatre dates d'un panier à 3,335 €, réglé à la distribution, qui reporte les
	 * absences, et la souscription de Noé sur toutes ses dates. Rendu au nom du producteur.
	 */
	private function basketScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::WEEKS, self::PRICE);

		$this->tune($eContract, ['paymentMode' => Contract::SALE, 'absence' => Contract::POSTPONE]);

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		return [$eContract, $eSubscription, $cDistribution];

	}

	/** L'absence de la souscription sur cette date, reportée sur la seconde. */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => $eDistributionHost['id']]);

	}

	/** Les lignes des ventes de cette date qui ne sont ni annulées ni expirées, ingrédients compris. */
	private function linesOn(Distribution $eDistribution): \Collection {

		return \selling\Item::model()
			->select(['id', 'ingredientOf', 'unitPrice', 'number', 'price'])
			->whereShopDate($eDistribution['shopDate'])
			->whereStatus('NOT IN', [\selling\Sale::CANCELED, \selling\Sale::EXPIRED])
			->sort('id')
			->getCollection();

	}

	/** Les lignes mères vendues sur cette date : quantité, prix unitaire et prix. */
	private function mothersOn(Distribution $eDistribution): array {

		return array_values($this->linesOn($eDistribution)
			->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->empty())
			->makeArray(fn(\selling\Item $eItem) => [(float)$eItem['number'], (float)$eItem['unitPrice'], (float)$eItem['price']]));

	}

	/** Ce que les ventes de ces dates facturent, lignes mères seules. */
	private function sold(\Collection $cDistribution): float {

		$sold = 0.0;

		foreach($cDistribution as $eDistribution) {
			foreach($this->mothersOn($eDistribution) as [, , $price]) {
				$sold += $price;
			}
		}

		return round($sold, 2);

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
