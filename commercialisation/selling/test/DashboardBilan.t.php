<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le bilan des ventes de l'accueil (`selling-bilan`) : l'année jusqu'à aujourd'hui, mois par mois,
 * comparée à la même période de l'an dernier, selon la définition de l'écran Analyses.
 *
 * Monté sur F1, vidée de ses ventes dans la transaction : tout ce que le test lit vient de son
 * décor, donc les attendus sont absolus. L'horloge est figée à chaque méthode, la règle du jour étant tout le sujet.
 *
 * Lancement : dev/test package=selling file=DashboardBilan
 */
class DashboardBilanTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Le bilan du 1er janvier au 21 septembre 2026, comparé au 1er janvier au 21 septembre 2025. */
	private const TODAY = '2026-09-21 10:00:00';

	protected \structure\Structure $eStructure;

	private Customer $eCustomer;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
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

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

		// F1 est une structure du décor partagé, où d'autres tests et les recettes écrivent des ventes : les
		// attendus absolus de ce fichier, et la porte qu'une vente datée après l'horloge figée ouvrirait, ne
		// tiennent que si ses ventes s'effacent ici, dans la transaction que tearDown() annule. Hors de
		// SaleLib::delete(), qui refuse une vente livrée : le décor veut F1 vide, pas un geste du produit.
		Sale::model()
			->whereStructure($this->eStructure)
			->delete();

		// `build()` refuserait un nom fabriqué et demanderait un pays de facturation, deux contrôles de
		// formulaire ; le client n'est ici qu'un porteur de ventes, et rien de lui n'entre dans la mesure.
		$this->eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai bilan '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Bilan',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($this->eCustomer);

	}

	/**
	 * Le cumul de l'année, du 1er janvier à aujourd'hui inclus, face à la même période de l'an dernier. Un
	 * achat compte en négatif, une vente à livrer plus tard n'y est pas, et une vente livrée juste avant
	 * ou juste après la période comparée n'y entre pas.
	 */
	public function testTheYearFacesTheSamePeriodLastYear(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2024-12-31', 50.0);
		$this->deliver('2025-01-01', 100.0);
		$this->deliver('2025-09-21', 200.0);
		$this->deliver('2025-09-22', 999.0);
		$this->deliver('2026-01-05', 300.0);
		$this->deliver('2026-09-15', 400.0);
		$this->deliver('2026-09-17', 50.0, Sale::PURCHASE);
		$this->deliver('2026-09-21', 100.0);
		$this->deliver('2026-09-22', 1000.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(2026, $bilan['year']);
		$this->assertEquals(750.0, $bilan['turnover']['now'], 'du 1er janvier au 21 septembre 2026, l\'achat retranché et la vente du jour comprise');
		$this->assertEquals(150, $bilan['turnover']['variation'], 'face aux 300 € du 1er janvier au 21 septembre 2025');
		$this->assertEquals(range(1, 9), $bilan['months'], 'l\'axe, un mois par barre jusqu\'au mois en cours');
		$this->assertEquals(300.0, $bilan['turnover']['bars'][0], 'la première barre est janvier');
		$this->assertEquals(450.0, $bilan['turnover']['bars'][8], 'la dernière barre est le mois en cours, à ce jour');
		$this->assertEquals($bilan['turnover']['now'], array_sum($bilan['turnover']['bars']), 'le grand chiffre est la somme des barres');

	}

	/** Une caisse compte son montant une seule fois, et non une fois par vente qu'elle porte. */
	public function testAMarketCountsOnce(): void {

		$this->setClock(self::TODAY);

		$eSaleMarket = $this->deliver('2026-09-16', 838.0, Sale::MARKET, 1);
		$this->deliver('2026-09-16', 838.0, Sale::SALE_MARKET, eSaleMarket: $eSaleMarket);
		$this->deliver('2026-09-17', 20.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(858.0, $bilan['turnover']['now'], 'le montant de la caisse une seule fois');

	}

	/**
	 * Un mois sans vente garde sa barre, à zéro, tant que la structure a vendu dans l'année : un mois
	 * d'hiver sans marché ne fait pas disparaître l'activité de l'accueil.
	 */
	public function testAnEmptyMonthKeepsItsBar(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2026-03-10', 100.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(0.0, $bilan['turnover']['bars'][8], 'aucune vente en septembre');
		$this->assertEquals(100.0, $bilan['turnover']['bars'][2], 'la vente de mars reste au graphique');
		$this->assertEquals(100.0, $bilan['turnover']['now']);

	}

	/** Une structure sans aucune vente depuis le 1er janvier n'a pas de bilan. */
	public function testNoSaleThisYearHasNoBilan(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2025-12-30', 200.0);
		$this->deliver('2026-09-25', 100.0);

		$this->assertEquals(NULL, DashboardLib::load('selling-bilan', $this->eStructure), 'ni l\'an dernier ni une vente à venir ne le font parler');

	}

	/** En janvier, le graphique n'a qu'une barre, et les ventes de décembre restent à l'année d'avant. */
	public function testJanuaryHasOneBar(): void {

		$this->setClock('2027-01-04 10:00:00');

		$this->deliver('2025-12-01', 10.0);
		$this->deliver('2026-01-03', 60.0);
		$this->deliver('2026-12-30', 999.0);
		$this->deliver('2027-01-02', 30.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals([1], $bilan['months']);
		$this->assertEquals(30.0, $bilan['turnover']['now']);
		$this->assertEquals(-50, $bilan['turnover']['variation'], 'face aux 60 € du 1er au 4 janvier 2026');

	}

	/** Un 29 février se compare au 28 février de l'an dernier, et non au 1er mars. */
	public function testALeapDayFacesTheTwentyEighth(): void {

		$this->setClock('2028-02-29 10:00:00');

		$this->deliver('2026-12-01', 10.0);
		$this->deliver('2027-02-28', 100.0);
		$this->deliver('2027-03-01', 999.0);
		$this->deliver('2028-02-29', 50.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(-50, $bilan['turnover']['variation'], 'face aux 100 € du 1er janvier au 28 février 2027');

	}

	/** Une structure qui livre depuis janvier de l'an dernier, même après les fêtes, garde son écart. */
	public function testAStructureBornInJanuaryLastYearIsCompared(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2025-01-31', 100.0);
		$this->deliver('2026-09-15', 400.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(300, $bilan['turnover']['variation'], 'elle livre depuis le 31 janvier 2025');

	}

	/** Une structure qui ne livrait pas encore le 1er février de l'an dernier n'a pas d'écart. */
	public function testAStructureBornLastYearHasNoComparison(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2025-02-01', 100.0);
		$this->deliver('2026-09-15', 400.0);

		$bilan = DashboardLib::load('selling-bilan', $this->eStructure);

		$this->assertEquals(400.0, $bilan['turnover']['now']);
		$this->assertEquals(NULL, $bilan['turnover']['variation'], 'elle livre depuis le 1er février 2025');

	}

	/** Sur une année close, le montant du bilan est au centime celui de l'écran Analyses. */
	public function testTheTotalIsTheOfficialTurnover(): void {

		$this->setClock(self::TODAY);

		$this->deliver('2025-01-01', 120.40);
		$this->deliver('2025-05-12', 89.99);
		$this->deliver('2025-08-30', 15.25, Sale::PURCHASE);
		$this->deliver('2025-12-31', 42.10);
		$this->deliver('2026-01-01', 500.0);

		$method = new \ReflectionMethod(DashboardLib::class, 'getTotals');

		$totals = $method->invoke(NULL, $this->eStructure, '2025-01-01', '2025-12-31');
		$official = AnalyzeLib::getGlobalTurnover($this->eStructure, [2025], NULL, NULL);

		$this->assertEquals(round($official[2025]['turnover'], 2), round($totals['turnover'], 2), 'même définition que l\'écran Analyses');
		$this->assertEquals(round(120.40 + 89.99 - 15.25 + 42.10, 2), round($totals['turnover'], 2));
		$this->assertEquals(3, $totals['sales']);

	}

	/**
	 * La porte des ventes du bilan et de ses raccourcis (L128) : une vente livrée depuis douze mois,
	 * jour pour jour, et pas un achat. La réponse se garde par structure, d'où la mémoire vidée entre
	 * deux lectures.
	 */
	public function testTheGateOpensOnASaleInTheLastTwelveMonths(): void {

		$this->setClock(self::TODAY);

		$isSelling = DashboardLib::getBlocks()['selling-bilan']['accept'][0];
		$memory = new \ReflectionProperty(DashboardLib::class, 'selling');

		$this->deliver('2025-09-20', 100.0);
		$this->deliver('2026-09-01', 100.0, Sale::PURCHASE);

		$memory->setValue(NULL, []);
		$this->assertEquals(FALSE, $isSelling($this->eStructure), 'une vente de treize mois et un achat ne l\'ouvrent pas');

		$this->deliver('2025-09-21', 100.0);

		$memory->setValue(NULL, []);
		$this->assertEquals(TRUE, $isSelling($this->eStructure), 'une vente livrée il y a douze mois jour pour jour l\'ouvre');

		$memory->setValue(NULL, []);

	}

	/**
	 * Une vente livrée du décor.
	 *
	 * L'écriture ne passe pas par `SaleLib::create()` : une vente livrée s'obtient par la préparation
	 * puis la livraison d'une commande, avec ses articles. Ce que `build()` aurait vérifié ici, ce sont
	 * les bornes d'un formulaire de vente, sans rapport avec ce que le bilan somme : statut, profil,
	 * date de livraison, prix hors taxes et ventes d'une caisse, que le test veut exactement.
	 */
	private function deliver(string $deliveredAt, float $price, string $profile = Sale::SALE, ?int $marketSales = NULL, Sale $eSaleMarket = new Sale()): Sale {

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
			'marketSales' => $marketSales,
			'marketParent' => $eSaleMarket
		]);

		Sale::model()->insert($eSale);

		return $eSale;

	}

}
?>
