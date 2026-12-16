<?php
namespace external;

/**
 * Ce que le panneau d'import montre à une structure sans l'offre (`PreviewLib::get()`, offre-verrou L8) :
 * sa dernière vente de marché saisie à la main, sinon sa plus longue vente saisie à la main, sinon
 * l'exemple. Les ventes sont montées dans la transaction de la méthode, sur la structure F1.
 *
 * L'horloge est figée au 15 mars 2037 : la fenêtre court du 1er février au 15 mars, et aucune vente du
 * décor semé n'y tombe, donc la méthode ne compte que ce qu'elle pose.
 *
 * Lancement : dev/test package=external file=Preview
 */
class PreviewTest extends \catalog\CatalogFixtureTest {

	const NOW = '2037-03-15 10:00:00';

	protected function getTransactionModel(): \ModuleModel {
		return new \selling\SaleModel();
	}

	/** Un point de vente dont le nom dit le marché, ce que lit `PreviewLib` faute d'autre marque. */
	private function getCustomerMarket(): \selling\Customer {

		return $this->once('customerMarket', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->eStructure,
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Marché du décor '.uniqid(),
				'email' => 'preview-market-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/** Une vente livrée le `$deliveredAt`, de `$lines` lignes dont les trois premières sur les produits du décor. */
	private function createSaleWithItems(\selling\Customer $eCustomer, string $deliveredAt, int $lines, array $properties = []): \selling\Sale {

		$eSale = $this->createSale($eCustomer, ['deliveredAt' => $deliveredAt] + $properties);

		$cProduct = [$this->getProduct(), $this->getProductOther(), $this->getProductThird()];

		for($line = 0; $line < $lines; $line++) {
			$this->createItem($eSale, $cProduct[$line] ?? new \product\Product(), 1.0, 3.0 + $line);
		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	public function testExampleWithoutSale(): void {

		$this->setClock(self::NOW);

		$preview = PreviewLib::get($this->eStructure);

		$this->assertEquals(PreviewLib::EXAMPLE, $preview['type'], 'aucune vente du décor dans la fenêtre de 2037');

		// Une vente trop courte ne fait pas un ticket
		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-10', PreviewLib::ITEMS_MIN - 1);

		$this->assertEquals(PreviewLib::EXAMPLE, PreviewLib::get($this->eStructure)['type'], 'une vente de quatre lignes ne compte pas');

	}

	public function testSaleIsTheLongest(): void {

		$this->setClock(self::NOW);

		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-12', 5);
		$eSaleLongest = $this->createSaleWithItems($this->getCustomerOther(), '2037-02-03', 7);

		// Hors fenêtre, annulée, importée : plus longues, aucune ne compte
		$this->createSaleWithItems($this->getCustomerOther(), '2037-01-31', 9);
		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-16', 9);
		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-01', 9, ['preparationStatus' => \selling\Sale::CANCELED]);
		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-01', 9, ['imported' => TRUE]);

		$preview = PreviewLib::get($this->eStructure);

		$this->assertEquals(PreviewLib::SALE, $preview['type']);
		$this->assertEquals('2037-02-01', $preview['from'], 'la fenêtre part du 1er du mois précédent');
		$this->assertEquals($eSaleLongest['id'], $preview['eSale']['id'], 'la plus longue des ventes retenues');
		$this->assertEquals(2, $preview['sales']);
		$this->assertEquals(12, $preview['items']);
		$this->assertEquals(PreviewLib::ITEMS_SHOWN, $preview['eSale']['cItem']->count());
		$this->assertEquals(2, $preview['eSale']['itemsRemaining']);
		$this->assertEquals(9.0, $preview['eSale']['cItem']->first()['price'], 'les lignes se montrent par montant décroissant');

	}

	public function testMarketBeforeSale(): void {

		$this->setClock(self::NOW);

		$this->createSaleWithItems($this->getCustomerOther(), '2037-03-14', 8);

		$this->createSaleWithItems($this->getCustomerMarket(), '2037-02-05', 6);
		$eSaleLast = $this->createSaleWithItems($this->getCustomerMarket(), '2037-03-08', 5);

		// Un marché saisi en une ligne ne fait pas un ticket, mais ses lignes restent saisies à la main
		$this->createSaleWithItems($this->getCustomerMarket(), '2037-03-13', 1);

		$preview = PreviewLib::get($this->eStructure);

		$this->assertEquals(PreviewLib::MARKET, $preview['type']);
		$this->assertEquals($eSaleLast['id'], $preview['eSale']['id'], 'le dernier marché, pas la plus longue vente');
		$this->assertTrue($preview['customerMarket'], 'le nom du point de vente commence par « Marché »');
		$this->assertEquals(3, $preview['sales']);
		$this->assertEquals(12, $preview['items']);

		// Lus par une requête qui cite celle des points de vente déjà citée deux fois : sans un rendu
		// unique de la citation, les deux comptes valent zéro
		$this->assertEquals(3, $preview['products'], 'les trois produits du décor');
		$this->assertEquals(5, $preview['productsMissing'], 'les lignes hors catalogue des deux marchés longs, trois et deux');

	}

	public function testOtherStructureIsIgnored(): void {

		$this->setClock(self::NOW);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'la structure F2 du décor') === FALSE) {
			return;
		}

		$eCustomerOther = new \selling\Customer([
			'structure' => $eStructureOther,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::COLLECTIVE,
			'name' => 'Marché de F2 '.uniqid(),
			'email' => 'preview-other-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Le client, les lignes et leur relecture sous F2, comme ses écrans les écrivent : ils vivent dans la base commune
		$this->asConnected($eStructureOther, fn() => \selling\CustomerLib::create($eCustomerOther));

		// Le marché d'une autre structure, plus récent et plus long que celui de F1
		$eSaleOther = $this->createSale($this->asConnected($eStructureOther, fn() => \selling\CustomerLib::getById($eCustomerOther['id'])), ['structure' => $eStructureOther, 'deliveredAt' => '2037-03-14']);

		$eSaleOther = $this->asConnected($eStructureOther, function() use($eSaleOther) {

			for($line = 0; $line < 8; $line++) {
				$this->createItem($eSaleOther, new \product\Product(), 1.0, 3.0 + $line);
			}

			return \selling\SaleLib::getById($eSaleOther['id']);

		});

		$this->assertEquals([\structure\FixtureLib::F2, 8], [$eSaleOther['structure']['id'], $eSaleOther['items']], 'le marché de F2 est bien posé');
		$this->assertEquals(PreviewLib::EXAMPLE, PreviewLib::get($this->eStructure)['type'], 'le marché de F2 ne paraît pas chez F1');

		$eSale = $this->createSaleWithItems($this->getCustomerMarket(), '2037-03-02', 5);

		$preview = PreviewLib::get($this->eStructure);

		$this->assertEquals($eSale['id'], $preview['eSale']['id']);
		$this->assertEquals(1, $preview['sales']);
		$this->assertEquals(5, $preview['items']);
		$this->assertEquals(2, $preview['productsMissing'], 'les lignes hors catalogue de F2 ne se comptent pas');

	}

}
?>
