<?php
namespace selling;

/**
 * Le code de TVA (BT-151) d'une ligne suit son taux quand le taux change hors du formulaire.
 *
 * Seule l'édition d'une ligne pose le code et le contrôle (vatCode.zero, vatCode.notZero dans
 * Item.e.php) ; la création le déduit du taux (ItemLib::prepareCreate()). Deux chemins changent
 * pourtant le taux d'une ligne existante sans passer par là :
 * - la ligne de frais de port prend le plus petit taux de la vente à chaque recalcul
 *   (SaleLib::recalculateShipping() puis ItemLib::recalculateShipping()), ou le taux choisi pour
 *   les frais de port (SaleLib::updateShipping() puis ItemLib::update()) ;
 * - les scripts de redressement réécrivent `vatRate` seul par ItemLib::update().
 *
 * Cas de production, facture #32284 le 11/09/2026 : toutes les lignes à 10 %, frais de port
 * compris. La ligne de frais de port était née sans taux, donc en `E`, puis avait reçu 10 % au
 * recalcul en gardant son code. La plateforme agréée a refusé la facture sur BR-E-05 (une ligne
 * exonérée à taux non nul), BR-E-01 (une ligne exonérée sans ventilation exonérée) et BR-S-08 (la
 * ventilation à 10 % ne retrouvait plus la somme de ses lignes). 89 des 90 lignes de dev qui
 * portaient ce couple ce jour-là étaient des frais de port, toutes créées en septembre 2026.
 *
 * Lancement : dev/test package=selling file=ItemShippingVatCode
 */
class ItemShippingVatCodeTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Une vente assujettie avec frais de port, sans taux imposé aux frais de port sauf à le passer. */
	private function createSaleWithShipping(?float $shippingVatRate = NULL): Sale {

		$eCustomer = $this->getCustomerOther();

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => date('Y-m-d'),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'shipping' => 5.0,
			'shippingVatRate' => $shippingVatRate,
		]);

		SaleLib::create($eSale);

		return SaleLib::getById($eSale['id']);

	}

	private function addServices(Sale $eSale, float $vatRate, int $count): void {

		$input = [];

		for($position = 0; $position < $count; $position++) {

			$line = [
				'product' => '', 'nature' => Item::SERVICE, 'organic' => \product\Product::NO, 'qualities' => [],
				'name' => 'Prestation '.$position, 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '',
				'unitPrice' => 4.0, 'unitPriceDiscount' => '', 'number' => 1, 'price' => '', 'vatRate' => $vatRate,
			];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		$fw = new \FailWatch();

		$cItem = ItemLib::buildFromInput($eSale, $input, TRUE);

		$this->assertTrue($fw->ok(), 'les lignes à '.$vatRate.' % se construisent : '.json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

	}

	private function getShipping(Sale $eSale): Item {

		$eItem = Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->whereProduct(\product\ProductLib::getShippingByStructure($this->eStructure))
			->get();

		$this->assertTrue($eItem->notEmpty(), 'la vente porte sa ligne de frais de port');

		return $eItem;

	}

	private function getServices(Sale $eSale): \Collection {

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->whereNature(Item::SERVICE)
			->getCollection();

	}

	/** Le cas de la facture #32284 : les frais de port prennent 10 % et doivent passer en standard. */
	public function testShippingFollowsTheRateOfTheSale(): void {

		$eSale = $this->createSaleWithShipping();
		$this->addServices($eSale, 10.0, 2);

		$eItemShipping = $this->getShipping($eSale);

		$this->assertEquals(10.0, $eItemShipping['vatRate'], 'les frais de port prennent le taux de la vente');
		$this->assertEquals(Item::S, $eItemShipping['vatCode'], 'à 10 %, les frais de port sont au taux standard, jamais exonérés');

	}

	/**
	 * Le chemin inverse : la vente passe à 0 %, les frais de port la suivent et deviennent exonérés.
	 * La ligne elle-même passe par ItemLib::update() avec son seul taux, comme dans les scripts.
	 */
	public function testShippingAndLineFollowAZeroRate(): void {

		$eSale = $this->createSaleWithShipping();
		$this->addServices($eSale, 10.0, 1);

		$this->assertEquals(Item::S, $this->getShipping($eSale)['vatCode'], 'point de départ : frais de port en standard');

		$eItem = $this->getServices($eSale)->first();
		$eItem['vatRate'] = 0.0;

		ItemLib::update($eItem, ['vatRate']);

		$this->assertEquals(Item::E, ItemLib::getById($eItem['id'])['vatCode'], 'une ligne passée à 0 % par son seul taux devient exonérée');

		$eItemShipping = $this->getShipping($eSale);

		$this->assertEquals(0.0, $eItemShipping['vatRate'], 'les frais de port suivent la vente à 0 %');
		$this->assertEquals(Item::E, $eItemShipping['vatCode'], 'à 0 %, les frais de port sont exonérés');

	}

	/** Un taux choisi pour les frais de port passe par SaleLib::updateShipping(), puis ItemLib::update(). */
	public function testChosenShippingRate(): void {

		$eSale = $this->createSaleWithShipping(shippingVatRate: 0.0);
		$this->addServices($eSale, 10.0, 1);

		$this->assertEquals(Item::E, $this->getShipping($eSale)['vatCode'], 'point de départ : frais de port à 0 %, exonérés');

		$eSale['shippingVatRate'] = 10.0;
		SaleLib::updateShipping($eSale);

		$eItemShipping = $this->getShipping($eSale);

		$this->assertEquals(10.0, $eItemShipping['vatRate'], 'les frais de port prennent le taux choisi');
		$this->assertEquals(Item::S, $eItemShipping['vatCode'], 'au taux choisi de 10 %, les frais de port sont en standard');

	}

	/**
	 * La règle ne touche qu'aux couples refusés par la norme : un code exonérant (Z, E, O) exige un
	 * taux nul, tout autre un taux positif. Un code compatible choisi à l'édition reste en place, et
	 * une vente non assujettie garde le sien.
	 */
	public function testOnlyIncoherentPairsAreRewritten(): void {

		$cases = [
			[TRUE, 0.0, Item::S, Item::E],
			[TRUE, 0.0, Item::K, Item::E],
			[TRUE, 0.0, Item::Z, Item::Z],
			[TRUE, 0.0, Item::O, Item::O],
			[TRUE, 10.0, Item::E, Item::S],
			[TRUE, 10.0, Item::Z, Item::S],
			[TRUE, 10.0, Item::O, Item::S],
			[TRUE, 10.0, Item::K, Item::K],
			[TRUE, 10.0, Item::AE, Item::AE],
			[FALSE, 0.0, Item::E, Item::E],
			[FALSE, 0.0, Item::K, Item::K],
		];

		foreach($cases as [$hasVat, $vatRate, $vatCode, $vatCodeExpected]) {

			$eItem = new Item([
				'sale' => new Sale(['hasVat' => $hasVat]),
				'vatRate' => $vatRate,
				'vatCode' => $vatCode,
			]);

			ItemLib::prepareVatCode($eItem);

			$this->assertEquals($vatCodeExpected, $eItem['vatCode'], ($hasVat ? 'assujetti' : 'non assujetti').', '.$vatRate.' % en '.$vatCode);

		}

	}

	/**
	 * Le taux des frais de port change au recalcul (ici parce que la structure choisit le sien après la vente) :
	 * les totaux par taux de la vente, que la facture d'un particulier reprend, comptent les frais de port à leur
	 * nouveau taux, et non à celui que la ligne portait avant le recalcul.
	 */
	public function testSaleTotalsFollowTheNewShippingRate(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'defaultVatShipping', NULL);

		$eSale = $this->createSaleWithShipping();
		$this->addServices($eSale, 5.5, 1);

		$this->assertEquals(5.5, $this->getShipping($eSale)['vatRate'], 'point de départ : frais de port au taux des articles');

		ConfigurationLib::updateProperty($this->eStructure, 'defaultVatShipping', \product\ProductSetting::getStandardVat($this->eStructure));

		$eSale = SaleLib::getById($eSale['id']);
		SaleLib::recalculate($eSale);

		$this->assertEquals(20.0, $this->getShipping($eSale)['vatRate'], 'les frais de port prennent le taux choisi');

		$amounts = array_map(fn(array $vatByRate) => $vatByRate['vatRate'].' % : '.$vatByRate['amountIncludingVat'], SaleLib::getById($eSale['id'])['vatByRate']);
		sort($amounts);

		$this->assertEquals(['20 % : 5', '5.5 % : 4'], $amounts, 'les totaux de la vente portent les frais de port à 20 %');

	}

}
?>
