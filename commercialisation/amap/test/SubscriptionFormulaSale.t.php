<?php
namespace amap;

/**
 * Le changement de formule et les ventes que la souscription a déjà engendrées.
 *
 * Le producteur change la formule tant qu'aucune distribution n'est livrée
 * (`Subscription::acceptUpdateProduct()`), mais les ventes des premières dates naissent avant leur
 * distribution. Elles gardaient l'ancienne formule à l'ancien prix, que la souscription ne portait
 * plus (vu par securite-souscription, lot argent-echeances, partie C).
 *
 * Ce qui s'y prouve :
 * 1. la ligne d'une vente déjà née prend la formule, le prix payé d'une date et la quantité de la
 *    nouvelle formule, et la vente le montant qui va avec ;
 * 2. un panier reporté sur la date suit aussi : la ligne qui réunit deux paniers passe à deux fois
 *    la nouvelle quantité (R-29) ;
 * 3. une vente réglée refuse le changement en se nommant, et rien ne s'écrit ;
 * 4. une formule reposée à l'identique ne refait aucune ligne.
 *
 * Lancement : dev/test package=amap file=SubscriptionFormulaSale
 */
class SubscriptionFormulaSaleTest extends CompositeFixtureTest {

	const PRICE = 3.335;
	const WEEKS = 4;

	public function testTheSaleAlreadyMadeTakesTheNewFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->serve($eContract, $cDistribution, 1);

		$this->assertEquals([[1.0, 3.34, 3.34]], $this->mothersOn($eDistribution), 'témoin : la vente de la première date ne porte pas l\'ancienne formule');

		$eProductOther = $this->formula($eContract, 7.2);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateProduct($eSubscription, $eProductOther, '2'), 'le changement de formule est refusé');

		$this->assertEquals([[2.0, 7.2, 14.4]], $this->mothersOn($eDistribution), 'la vente déjà née garde l\'ancienne formule');
		$this->assertEquals([$eProductOther['id']], $this->productsOn($eDistribution), 'la ligne de la vente ne porte pas la nouvelle formule');
		$this->assertEquals(14.4, (float)$this->saleRead($this->salesOn($eDistribution)->first())['priceIncludingVat'], 'la vente ne vaut pas la nouvelle formule');

	}

	public function testAPostponedBasketFollowsTheNewFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		$eDistributionHost = $this->nth($cDistribution, 1);

		$this->absent($eSubscription, $this->nth($cDistribution, 0), $eDistributionHost);

		$this->serve($eContract, $cDistribution, 2);

		$this->assertEquals([[2.0, 3.34, 6.68]], $this->mothersOn($eDistributionHost), 'témoin : la date d\'accueil ne vend pas deux paniers');

		$eProductOther = $this->formula($eContract, 7.2);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateProduct($eSubscription, $eProductOther, '3'), 'le changement de formule est refusé');

		$this->assertEquals([[6.0, 7.2, 43.2]], $this->mothersOn($eDistributionHost), 'la date d\'accueil ne vend pas deux paniers de la nouvelle formule');
		$this->assertEquals([], $this->mothersOn($this->nth($cDistribution, 0)), 'la date de l\'absence a reçu une ligne');

	}

	public function testAPaidSaleRefusesTheFormulaChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->serve($eContract, $cDistribution, 1);

		$this->pay($this->salesOn($eDistribution)->first());

		$eProductOther = $this->formula($eContract, 7.2);

		$this->assertEquals([\FailAction::class, 'Subscription::product.sales'], $this->updateProduct($eSubscription, $eProductOther, '1'), 'une vente réglée ne refuse pas le changement de formule');

		$this->assertEquals(self::PRICE, (float)SubscriptionLib::getById($eSubscription['id'], ['unitPrice'])['unitPrice'], 'le refus a pourtant écrit la formule');
		$this->assertEquals([[1.0, 3.34, 3.34]], $this->mothersOn($eDistribution), 'le refus a pourtant refait la ligne');

	}

	public function testTheSameFormulaRemadeLeavesTheLines(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->basketScene();

		$eDistribution = $this->nth($cDistribution, 0);

		$this->serve($eContract, $cDistribution, 1);

		$itemIds = $this->linesOn($eDistribution)->getIds();

		$eProduct = SubscriptionLib::getById($eSubscription['id'], ['product'])['product'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateProduct($eSubscription, $eProduct, '1'), 'la formule reposée est refusée');

		$this->assertEquals($itemIds, $this->linesOn($eDistribution)->getIds(), 'la formule reposée à l\'identique a refait la ligne');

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

	/** Le changement de formule posté par le producteur, par la route du panneau. */
	private function updateProduct(Subscription $eSubscription, \product\Product $eProduct, string $number): array {

		$this->connect($this->userProducer);

		return $this->executePage('amap/subscription:doUpdateProduct', [
			'id' => $eSubscription['id'],
			'product' => $eProduct['id'],
			'number' => $number
		]);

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

	/**
	 * Une vente marquée réglée. Écrite en direct, comme dans `SaleCancel.t.php` : ce test n'éprouve que
	 * l'état qu'elle laisse, que lit `SaleLib::getBlocking()`, et non le règlement.
	 */
	private function pay(\selling\Sale $eSale): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);
	}

	/** Les lignes des ventes de cette date qui ne sont ni annulées ni expirées, ingrédients compris. */
	private function linesOn(Distribution $eDistribution): \Collection {

		return \selling\Item::model()
			->select(['id', 'product', 'ingredientOf', 'unitPrice', 'number', 'price'])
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

	/** Les produits des lignes mères vendues sur cette date. */
	private function productsOn(Distribution $eDistribution): array {

		return array_values($this->linesOn($eDistribution)
			->find(fn(\selling\Item $eItem) => $eItem['ingredientOf']->empty())
			->makeArray(fn(\selling\Item $eItem) => $eItem['product']['id']));

	}

}
?>
