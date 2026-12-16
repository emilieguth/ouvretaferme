<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le chiffre d'affaires livré mois par mois (`AnalyzeLib::getStructureTurnoverByMonthBetween()`), dont le
 * prévisionnel financier tire le profil de ses ventes : il somme ce que somme le chiffre de la période
 * (`getStructureTurnoverBetween()`), et il dit d'où partent les ventes, puisqu'un mois d'avant la
 * première vente n'est pas un mois sans vente.
 *
 * Monté sur F1, qui n'a aucune vente : le test l'établit avant de poser les siennes, si bien que les
 * attendus sont absolus.
 *
 * Lancement : dev/test package=selling file=AnalyzeTurnoverByMonth
 */
class AnalyzeTurnoverByMonthTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	const START = '2025-10-01';
	const END = '2026-09-30';

	private \structure\Structure $eStructure;

	private Customer $eCustomer;

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

	}

	/**
	 * Sans build() : le formulaire demanderait un pays de facturation et refuserait un nom fabriqué, deux
	 * contrôles dont rien n'entre dans le chiffre d'affaires.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai mois '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Mois',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	/** Aucune vente : ni mois, ni point de départ. */
	public function testWithoutSales(): void {

		if($this->assertDecorPresent($this->hasNoSales(), 'F1 sans aucune vente livrée') === FALSE) {
			return;
		}

		$this->assertEquals(['months' => [], 'firstDate' => NULL], AnalyzeLib::getStructureTurnoverByMonthBetween($this->eStructure, self::START, self::END));

	}

	/**
	 * Les mois somment le chiffre de la période, un achat retranché ; une vente livrée hors de la période
	 * n'y entre pas, et la première vente de la période dit d'où partent les ventes.
	 */
	public function testTheMonthsSumTheTurnover(): void {

		if($this->assertDecorPresent($this->hasNoSales(), 'F1 sans aucune vente livrée') === FALSE) {
			return;
		}

		$this->deliver('2025-11-10', 100.0);
		$this->deliver('2025-11-20', 50.0);
		$this->deliver('2026-02-03', 200.0);
		$this->deliver('2026-02-05', 30.0, Sale::PURCHASE);
		$this->deliver('2026-10-01', 999.0);

		$turnover = AnalyzeLib::getStructureTurnoverByMonthBetween($this->eStructure, self::START, self::END);

		$this->assertEquals(['2025-11' => 150.0, '2026-02' => 170.0], $turnover['months'], 'deux mois vendus, l\'achat retranché, octobre 2026 hors période');
		$this->assertEquals('2025-11-01', $turnover['firstDate'], 'les ventes partent du mois de la première');
		$this->assertEquals(AnalyzeLib::getStructureTurnoverBetween($this->eStructure, self::START, self::END), array_sum($turnover['months']), 'la somme des mois est le chiffre de la période');

	}

	/** Une vente livrée avant la période : les ventes partent du premier jour de la période. */
	public function testASaleBeforeThePeriod(): void {

		if($this->assertDecorPresent($this->hasNoSales(), 'F1 sans aucune vente livrée') === FALSE) {
			return;
		}

		$this->deliver('2025-05-15', 10.0);
		$this->deliver('2026-02-03', 200.0);

		$turnover = AnalyzeLib::getStructureTurnoverByMonthBetween($this->eStructure, self::START, self::END);

		$this->assertEquals(['2026-02' => 200.0], $turnover['months'], 'la vente de mai 2025 n\'est pas dans la période');
		$this->assertEquals(self::START, $turnover['firstDate'], 'mais la structure vendait déjà');

	}

	private function hasNoSales(): bool {
		return AnalyzeLib::getStructureTurnoverBetween($this->eStructure, '2000-01-01', '2099-12-31') === NULL;
	}

	/**
	 * Une vente livrée d'un article, au prix dit.
	 *
	 * Sans build() : une vente livrée s'obtient dans le produit par la préparation puis la livraison
	 * d'une commande, dont le formulaire vérifie des bornes sans rapport avec ce que le chiffre somme.
	 * Le test veut exactement le statut, le profil, la date de livraison et le prix net hors taxes.
	 */
	private function deliver(string $deliveredAt, float $price, string $profile = Sale::SALE): void {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => $profile,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => Sale::DELIVERED,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'deliveredAt' => $deliveredAt,
		]);

		Sale::model()->insert($eSale);

		$eItem = new Item([
			'sale' => $eSale,
			'customer' => $this->eCustomer,
			'structure' => $this->eStructure,
			'type' => Sale::PRIVATE,
			'profile' => $profile,
			'name' => 'Article du mois',
			'number' => 1.0,
			'unitPrice' => $price,
			'price' => $price,
			'netPriceExcludingVat' => $price,
			'organic' => Item::NO,
			'qualities' => new \Set(),
			'status' => Sale::DELIVERED,
			'deliveredAt' => $deliveredAt,
		]);

		Item::model()->insert($eItem);

	}

}
?>
