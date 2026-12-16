<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les ventes de chaque espèce par canal, par unité et par mois (`AnalyzeLib::getStructurePlantsByMonthBetween()`),
 * que le prévisionnel financier compare à ses objectifs : la lecture reste bornée à la structure, à la période et aux
 * ventes livrées, sans les achats, et elle ne dépend pas des profils que le lecteur a choisis pour ses analyses.
 *
 * Monté sur F1, qui n'a aucune vente : le test l'établit avant de poser les siennes, si bien que les attendus sont
 * absolus. Une vente de F2 au même produit vérifie la borne de la structure.
 *
 * Lancement : dev/test package=selling file=AnalyzePlantsByMonth
 */
class AnalyzePlantsByMonthTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;
	const STRUCTURE_OTHER = \structure\FixtureLib::F2;

	const START = '2026-04-01';
	const END = '2026-09-30';

	private \structure\Structure $eStructure;
	private \structure\Structure $eStructureOther;

	private Customer $eCustomer;
	private Customer $eCustomerOther;

	private \plant\Plant $ePlant;
	private \product\Product $eProduct;
	private \product\Unit $eUnit;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function init(): void {

		$cStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId('IN', [\structure\FixtureLib::F1, \structure\FixtureLib::F2])
			->getCollection(NULL, NULL, 'id');

		if($cStructure->count() !== 2) {
			throw new \Exception('Structures de référence #'.self::STRUCTURE.' et #'.self::STRUCTURE_OTHER.' introuvables : monte le décor par dev/test package=structure file=Fixture');
		}

		$this->eStructure = $cStructure[self::STRUCTURE];
		$this->eStructureOther = $cStructure[self::STRUCTURE_OTHER];

	}

	/**
	 * Sans build() : le formulaire client demanderait un pays de facturation et refuserait un nom fabriqué, et le
	 * formulaire produit jugerait une saisie que le test fixe ; rien de cela n'entre dans les ventes lues.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		$this->ePlant = \plant\Plant::model()
			->select('id')
			->whereStructure($this->eStructure)
			->get();

		$this->eUnit = \product\UnitLib::getOneByStructure($this->eStructure, 'kg');

		$this->eCustomer = $this->createCustomer($this->eStructure);
		$this->eCustomerOther = $this->createCustomer($this->eStructureOther);

		$this->eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::PLANT,
			'name' => 'Espèce du mois '.uniqid(),
			'unit' => $this->eUnit,
			'plant' => $this->ePlant,
			'duplicateOf' => new \product\Product(),
			'vat' => (int)array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure)),
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => TRUE,
			'proPrice' => 2.0,
		]);

		\product\ProductLib::create($this->eProduct);

	}

	/** Aucune vente : aucune ligne. */
	public function testWithoutSales(): void {

		if($this->assertDecorPresent($this->hasNoSales(), 'F1 sans aucune vente livrée') === FALSE) {
			return;
		}

		$this->assertEquals([], AnalyzeLib::getStructurePlantsByMonthBetween($this->eStructure, self::START, self::END));

	}

	/**
	 * Les ventes d'un mois et d'un canal se somment en montant et en volume ; un achat, une vente hors de la période,
	 * une vente non livrée et une vente d'une autre structure n'y entrent pas.
	 */
	public function testSalesByPlant(): void {

		if($this->assertDecorPresent($this->hasNoSales(), 'F1 sans aucune vente livrée') === FALSE) {
			return;
		}

		$this->deliver($this->eStructure, $this->eCustomer, '2026-05-10', 10.0, 4.0);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-05-20', 6.0, 2.0);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-05-21', 20.0, 10.0, type: Sale::PRO);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-07-01', 9.0, 3.0);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-05-22', 7.0, 7.0, Sale::PURCHASE);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-10-01', 99.0, 9.0);
		$this->deliver($this->eStructure, $this->eCustomer, '2026-05-23', 50.0, 5.0, status: Sale::CONFIRMED);
		$this->deliver($this->eStructureOther, $this->eCustomerOther, '2026-05-24', 500.0, 50.0);

		$sales = AnalyzeLib::getStructurePlantsByMonthBetween($this->eStructure, self::START, self::END);

		$rows = [];

		foreach($sales as $sale) {
			$this->assertEquals($this->ePlant['id'], $sale['plant']);
			$this->assertEquals($this->eUnit['id'], $sale['unit']['id']);
			$rows[$sale['month'].' '.$sale['type']] = [$sale['amount'], $sale['volume'], $sale['amountIncludingVat']];
		}

		ksort($rows);

		$this->assertEquals([
			'2026-05 private' => [16.0, 6.0, 17.6],
			'2026-05 pro' => [20.0, 10.0, 22.0],
			'2026-07 private' => [9.0, 3.0, 9.9],
		], $rows, 'deux canaux en mai, un en juillet ; ni l\'achat, ni octobre, ni la vente confirmée, ni F2');

	}

	private function hasNoSales(): bool {
		return AnalyzeLib::getStructureTurnoverBetween($this->eStructure, '2000-01-01', '2099-12-31') === NULL;
	}

	/**
	 * Un client écrit sans `build()`, pour la raison dite sur `setUp()`.
	 */
	private function createCustomer(\structure\Structure $eStructure): Customer {

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai espèce '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Espèce',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($eCustomer);

		return $eCustomer;

	}

	/**
	 * Une vente d'un article du produit de l'espèce, au prix et au volume dits.
	 *
	 * Sans build() : une vente livrée s'obtient dans le produit par la préparation puis la livraison d'une commande,
	 * dont le formulaire vérifie des bornes sans rapport avec ce que la lecture somme. Le test veut exactement le
	 * statut, le profil, le canal, la date de livraison, le volume et le prix net hors taxes. La vente de F2 porte le
	 * produit de F1, ce que le produit refuserait : c'est ce qui éprouve la borne de la structure.
	 */
	private function deliver(\structure\Structure $eStructure, Customer $eCustomer, string $deliveredAt, float $price, float $number, string $profile = Sale::SALE, string $type = Sale::PRIVATE, string $status = Sale::DELIVERED): void {

		$eSale = new Sale([
			'structure' => $eStructure,
			'customer' => $eCustomer,
			'profile' => $profile,
			'type' => $type,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => $status,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'deliveredAt' => $deliveredAt,
		]);

		Sale::model()->insert($eSale);

		$eItem = new Item([
			'sale' => $eSale,
			'customer' => $eCustomer,
			'structure' => $eStructure,
			'product' => $this->eProduct,
			'type' => $type,
			'profile' => $profile,
			'name' => 'Article de l\'espèce',
			'unit' => $this->eUnit,
			'number' => $number,
			'unitPrice' => $price / $number,
			'price' => $price,
			'netPriceExcludingVat' => $price,
			'netPriceIncludingVat' => round($price * 1.1, 2),
			'organic' => Item::NO,
			'qualities' => new \Set(),
			'status' => $status,
			'deliveredAt' => $deliveredAt,
		]);

		Item::model()->insert($eItem);

	}

}
?>
