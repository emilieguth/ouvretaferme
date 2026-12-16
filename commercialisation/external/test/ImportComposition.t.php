<?php
namespace external;

/**
 * Une facture vend aussi des produits composés : la ligne associée à un coffret devient un article qui
 * porte la composition valable à la date de vente, et ses ingrédients (`ItemLib::createIngredients()`).
 * Sans composition à cette date, l'import se refuse avant d'écrire, plutôt que de créer un coffret sans
 * ingrédients.
 *
 * La composition se crée par l'API, le geste réel, sur la structure de décor (`createComposition()`).
 *
 * Lancement : dev/test package=external file=ImportComposition
 */
class ImportCompositionTest extends ImportFixtureTest {

	public function testCompositionImported(): void {

		$this->setClock(self::NOW);

		$eProductBox = $this->createComposition('Coffret du décor', 54.0, '2026-09-20');
		$eDocument = $this->readBox();

		$this->associate($eDocument, ['Coffret' => $eProductBox]);

		$eSale = ImportLib::import($this->getDocument($eDocument), $this->getInput('2026-10-01'));
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals(162.00, $eSale['priceIncludingVat']);
		$this->assertEquals(8.45, $eSale['vat'], 'la TVA imprimée');

		$eItemBox = \selling\Item::model()
			->select(['id', 'number', 'unitPrice', 'composition'])
			->whereSale($eSale)
			->whereProduct($eProductBox)
			->get();

		$this->assertTrue($eItemBox->notEmpty(), 'un article pour le coffret');
		$this->assertEquals(3.0, $eItemBox['number']);
		$this->assertEquals(54.0, $eItemBox['unitPrice']);
		$this->assertTrue($eItemBox['composition']->notEmpty(), 'l\'article porte la composition de la date de vente');
		$this->assertTrue(\selling\Item::model()->whereIngredientOf($eItemBox)->count() > 0, 'les ingrédients de la composition sont créés');

		$this->assertEquals(Document::IMPORTED, $this->getDocument($eDocument)['status']);

	}

	public function testCompositionMissingAtDateRefused(): void {

		$this->setClock(self::NOW);

		$eProductBox = $this->createComposition('Coffret du décor', 54.0, '2026-09-20');
		$eDocument = $this->readBox();

		$this->associate($eDocument, ['Coffret' => $eProductBox]);

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), $this->getInput('2026-09-10'));
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::composition'), (string)$fw);
		$this->assertEquals(Document::READ, $this->getDocument($eDocument)['status'], 'le document reste à importer');
		$this->assertEquals(0, \selling\Sale::model()->whereCustomer($this->getDocument($eDocument)['customer'])->count(), 'aucune vente au client du document');

	}

	/** Une facture d'un seul coffret vendu trois fois, 3 × 54,00 € à 5,5 %. */
	private function readBox(): Document {

		$article = ['quantite' => 3] + $this->getArticle('Coffret', 162.00, 5.5, 8.45);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-21',
			'date_document' => '2026-10-01',
			'base' => 'ttc',
			'total' => 162.00,
			'tva' => 8.45,
			'especes' => NULL,
			'hors_especes' => NULL,
			'acquittee' => FALSE,
		], [$article], pdf: TRUE);

		$this->assertEquals(Document::READ, $eDocument['status'], 'la facture est lue');

		DocumentLib::confirmSeller($eDocument);

		return $this->getDocument($eDocument);

	}

	private function getInput(string $deliveredAt): array {
		return ['deliveredAt' => $deliveredAt, 'paid' => '0'];
	}

}
?>
