<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Les ventes agrégées d'une ferme école (`SchoolLib::aggregate()`) rendent le chiffre d'affaires
 * livré de la source en entier, décidé le 2026-12-14 : une ferme école ne recevait que 169 € sur les
 * 6 382 € de sa source, dont un seul client particulier porte toutes les ventes de marché.
 *
 * La source est F1, sans vente livrée, et la copie F3, sans aucune vente, comme une ferme école que
 * le script vient d'effacer : le test l'établit avant de poser les siennes, si bien que les attendus
 * sont absolus.
 *
 * Lancement : dev/test package=selling file=SchoolAggregate
 */
class SchoolAggregateTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const SOURCE = \structure\FixtureLib::F1;
	const SCHOOL = \structure\FixtureLib::F3;

	private \structure\Structure $eStructure;

	private Customer $eCustomer;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::SOURCE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::SOURCE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

	}

	/**
	 * Sans build() : le formulaire demanderait un pays de facturation et refuserait un nom fabriqué, deux
	 * contrôles dont rien n'entre dans l'agrégat.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai marché '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Marché',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	private function sum(int $structure): float {

		return (float)Item::model()
			->select(['total' => new \Sql('SUM(netPriceIncludingVat)', 'float')])
			->whereStructure($structure)
			->whereStatus(Sale::DELIVERED)
			->get()['total'];

	}

	/**
	 * Une vente livrée de deux lignes, l'une sans produit.
	 *
	 * Sans build() : une vente livrée s'obtient dans le produit par la préparation puis la livraison
	 * d'une commande, dont le formulaire vérifie des bornes sans rapport avec ce que l'agrégat somme.
	 * Le produit cité n'existe pas dans la base de F1 : l'agrégat le lit en jointure externe.
	 */
	private function deliver(string $deliveredAt): void {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => FALSE,
			'items' => 2,
			'preparationStatus' => Sale::DELIVERED,
			'priceExcludingVat' => 30.0,
			'priceIncludingVat' => 30.0,
			'deliveredAt' => $deliveredAt,
		]);

		Sale::model()->insert($eSale);

		foreach([[new \product\Product(['id' => 1]), 'Carottes', 20.0], [new \product\Product(), 'Panier du marché', 10.0]] as [$eProduct, $name, $price]) {

			$eItem = new Item([
				'sale' => $eSale,
				'customer' => $this->eCustomer,
				'structure' => $this->eStructure,
				'type' => Sale::PRIVATE,
				'product' => $eProduct,
				'name' => $name,
				'number' => 1.0,
				'unitPrice' => $price,
				'price' => $price,
				'netPriceIncludingVat' => $price,
				'netPriceExcludingVat' => $price,
				'organic' => Item::NO,
				'qualities' => new \Set(),
				'status' => Sale::DELIVERED,
				'deliveredAt' => $deliveredAt,
			]);

			Item::model()->insert($eItem);

		}

	}

	/** Un seul client et une ligne sans produit : tout le chiffre passe, et la borne coupe la vente d'après. */
	public function testTheWholeTurnoverIsAggregated(): void {

		if($this->assertDecorPresent($this->sum(self::SOURCE) === 0.0 and Sale::model()->whereStructure(self::SCHOOL)->exists() === FALSE, 'F1 sans vente livrée, F3 sans aucune vente') === FALSE) {
			return;
		}

		$this->deliver('2026-03-02');
		$this->deliver('2026-03-04');
		$this->deliver('2026-04-15');

		$written = SchoolLib::aggregate(self::SOURCE, self::SCHOOL, 1000000, '2026-03-31');

		$this->assertEquals(['ventes' => 1, 'lignes' => 2], $written, 'une semaine, une ligne par produit et une pour la ligne sans produit');
		$this->assertEquals(60.0, $this->sum(self::SCHOOL), 'les deux ventes de mars, à un seul client');

		$cItem = Item::model()
			->select(['product', 'productVariantOf', 'name', 'number'])
			->whereStructure(self::SCHOOL)
			->whereProduct(NULL)
			->getCollection();

		$this->assertEquals(1, $cItem->count(), 'la ligne sans produit garde son nom');
		$this->assertEquals('Panier du marché', $cItem->first()['name']);
		$this->assertTrue($cItem->first()['productVariantOf']->empty(), 'sans produit, sans axe');
		$this->assertEquals(2.0, $cItem->first()['number'], 'ses deux paniers');

	}

}
?>
