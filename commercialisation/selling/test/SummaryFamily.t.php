<?php
namespace selling;

/**
 * L2 · arbitrage C : le récapitulatif de ventes en PDF regroupe visuellement les variantes
 * d'une même famille (ItemLib::extractSummaryBySales() -> applyFamilyGrouping(), lu par
 * PdfUi::getSalesSummary()) sans aucun sous-total : un intitulé de famille (tr-title) au-dessus
 * des lignes qui la composent (tr-sub). Demandé le 2026-09-04 : « Visuellement regrouper les
 * variantes est intéressant mais pas de sous total ».
 *
 * Une famille dont une seule variante apparaît dans le résultat reste une ligne ordinaire, sans
 * intitulé ni indentation : un regroupement d'un seul élément serait du bruit.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=SummaryFamily
 */
class SummaryFamilyTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createVariant(\product\Product $eProductPrincipal, string $name): \product\Product {
		return $this->createProduct($name, ['variantOf' => $eProductPrincipal]);
	}

	private function createSaleDraft(): Sale {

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
		]);

		SaleLib::create($eSale);

		return SaleLib::getById($eSale['id']);

	}

	/** Le POST de doCreateCollection : une colonne par propriété, une ligne par article. */
	private function getInput(array $lines): array {

		$input = [];

		foreach($lines as $position => $line) {

			$line += ['product' => '', 'nature' => Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => '', 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '', 'unitPrice' => '', 'unitPriceDiscount' => '', 'number' => '', 'price' => '', 'vatRate' => 5.5];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		return $input;

	}

	public function testSummaryGroupsFamilyVariants(): void {

		$eProductVariantFirst = $this->createProduct('Famille Ai C');
		$eProductPrincipal = \product\VariantLib::enable($eProductVariantFirst);
		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		$eProductVariantSecond = $this->createVariant($eProductPrincipal, 'Variante 2 Ai C');
		$eProductVariantThird = $this->createVariant($eProductPrincipal, 'Variante 3 Ai C');

		$eProductSimple = $this->createProduct('Solo Ai C');

		// Une famille réelle (deux variantes existent) dont une seule est vendue ici : le
		// regroupement ne doit pas se déclencher pour une seule ligne.
		$eProductVariantSoloFirst = $this->createProduct('Famille solo Ai C');
		$eProductSoloPrincipal = \product\VariantLib::enable($eProductVariantSoloFirst);
		$this->assertTrue($eProductSoloPrincipal->notEmpty());
		$this->createVariant($eProductSoloPrincipal, 'Variante non vendue Ai C');

		$eSale = $this->createSaleDraft();

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => \product\ProductLib::getById($eProductVariantFirst['id'])['id'], 'unitPrice' => 3.0, 'number' => 1],
			1 => ['product' => $eProductVariantSecond['id'], 'unitPrice' => 3.0, 'number' => 1],
			2 => ['product' => $eProductVariantThird['id'], 'unitPrice' => 3.0, 'number' => 1],
			3 => ['product' => $eProductSimple['id'], 'unitPrice' => 3.0, 'number' => 1],
			4 => ['product' => \product\ProductLib::getById($eProductVariantSoloFirst['id'])['id'], 'unitPrice' => 3.0, 'number' => 1],
		]), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		$cSale = new \Collection([$eSale]);
		SaleLib::fillForExport($cSale);

		$cItemSummary = ItemLib::extractSummaryBySales($cSale);
		ItemLib::fillSummaryDistribution($cSale, $cItemSummary);

		$byName = fn(string $name) => $cItemSummary->find(fn($eItem) => $eItem['name'] === $name)->first();

		$eItemFirst = $byName('Famille Ai C');
		$eItemSecond = $byName('Famille Ai C - Variante 2 Ai C');
		$eItemThird = $byName('Famille Ai C - Variante 3 Ai C');
		$eItemSimple = $byName('Solo Ai C');
		$eItemSolo = $byName('Famille solo Ai C');

		foreach(['Famille Ai C' => $eItemFirst, 'Famille Ai C - Variante 2 Ai C' => $eItemSecond, 'Famille Ai C - Variante 3 Ai C' => $eItemThird, 'Solo Ai C' => $eItemSimple, 'Famille solo Ai C' => $eItemSolo] as $name => $eItem) {
			$this->assertTrue($eItem->notEmpty(), 'ligne attendue au récapitulatif introuvable : '.$name);
		}

		$this->assertEquals(3, $eItemFirst['familyCount']);
		$this->assertEquals(3, $eItemSecond['familyCount']);
		$this->assertEquals(3, $eItemThird['familyCount']);
		$this->assertEquals($eItemFirst['familyId'], $eItemSecond['familyId']);
		$this->assertEquals($eItemFirst['familyId'], $eItemThird['familyId']);
		$this->assertEquals('Famille Ai C', $eItemFirst['familyName']);
		$this->assertEquals($eProductPrincipal['id'], $eItemFirst['familyId']);

		$this->assertEquals(NULL, $eItemSimple['familyId'], 'un produit sans variante ne porte pas de famille');
		$this->assertEquals(0, $eItemSimple['familyCount']);

		$this->assertEquals(1, $eItemSolo['familyCount'], 'une seule variante vendue : pas de regroupement, même si la famille en compte deux');

		// Les trois variantes de la famille se suivent : le regroupement visuel dépend de leur
		// contiguïté dans le récapitulatif trié.
		$names = [];
		foreach($cItemSummary as $eItem) {
			$names[] = $eItem['name'];
		}

		$indexFirst = array_search('Famille Ai C', $names, TRUE);
		$indexSecond = array_search('Famille Ai C - Variante 2 Ai C', $names, TRUE);
		$indexThird = array_search('Famille Ai C - Variante 3 Ai C', $names, TRUE);

		$indexesSorted = [$indexFirst, $indexSecond, $indexThird];
		sort($indexesSorted);
		$this->assertEquals([$indexesSorted[0], $indexesSorted[0] + 1, $indexesSorted[0] + 2], $indexesSorted, 'les trois variantes de la famille sont contiguës dans le récapitulatif');

		// Le rendu : un intitulé pour la famille qui en a plusieurs, aucun pour la famille solo,
		// aucun chiffre ajouté (pas de sous-total).
		$h = new PdfUi()->getSales($this->eStructure, $cSale, $cItemSummary, 'line');

		$this->assertTrue(str_contains($h, '<td colspan="6">Famille Ai C</td>'), 'intitulé de famille rendu sans aucun chiffre à côté');
		$this->assertFalse(str_contains($h, '<td colspan="6">Famille solo Ai C</td>'), 'la famille solo n\'a pas d\'intitulé');

	}

	// Signalé le 18/09/2026 : « Échalote » rangée après « Tomate » sur le récapitulatif, alors que
	// le catalogue la range entre E et F. Le tri par famille comparait les noms octet par octet,
	// et un É en UTF-8 passe après toutes les lettres non accentuées.
	public function testSummarySortsAccentedNames(): void {

		$eProductAccented = $this->createProduct('Échalote Ai C');
		$eProductAfter = $this->createProduct('Tomate Ai C');
		$eProductBefore = $this->createProduct('Ail Ai C');

		$eSale = $this->createSaleDraft();

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $this->getInput([
			0 => ['product' => $eProductAfter['id'], 'unitPrice' => 3.0, 'number' => 1],
			1 => ['product' => $eProductAccented['id'], 'unitPrice' => 3.0, 'number' => 1],
			2 => ['product' => $eProductBefore['id'], 'unitPrice' => 3.0, 'number' => 1],
		]), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		$names = [];
		foreach(ItemLib::extractSummaryBySales(new \Collection([$eSale])) as $eItem) {
			$names[] = $eItem['name'];
		}

		$this->assertEquals(['Ail Ai C', 'Échalote Ai C', 'Tomate Ai C'], $names, 'ordre alphabétique rendu : '.implode(', ', $names));

	}

	// Signalé le 2026-11-09 : la liste des articles d'une ligne du récapitulatif s'agrégeait par
	// GROUP_CONCAT, coupé à 1 024 octets, soit une centaine d'articles. Ceux d'au-delà ne trouvaient
	// pas leur ligne, et la répartition des quantités les perdait.
	public function testSummaryDistributesEveryItemOfALargeLine(): void {

		$eProduct = $this->createProduct('Panier Ai C');

		$eSale = $this->createSaleDraft();

		$lines = [];

		for($position = 0; $position < 200; $position++) {
			$lines[$position] = ['product' => $eProduct['id'], 'unitPrice' => 3.0, 'number' => ($position % 2) + 1];
		}

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSale, $this->getInput($lines), TRUE);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		$cSale = new \Collection([$eSale]);
		SaleLib::fillForExport($cSale);

		$cItemSummary = ItemLib::extractSummaryBySales($cSale);
		ItemLib::fillSummaryDistribution($cSale, $cItemSummary);

		$this->assertEquals(1, $cItemSummary->count(), 'une seule ligne au récapitulatif');
		$this->assertEquals(['direct' => [100 => 100, 200 => 100], 'packaging' => []], $cItemSummary->first()['distribution'], 'les deux cents articles répartis');

	}

}
