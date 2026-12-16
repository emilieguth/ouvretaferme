<?php
namespace selling;

/**
 * Un avoir ne se crée pas à 0 € (chantier stripe, lot F, décidé le 2026-10-05).
 *
 * Le panneau d'avoir laisse décocher tous les articles, et `productsList.required` laisse passer une
 * liste vide en création. Sans frais de livraison, l'avoir partait alors sans aucune ligne. Le refus
 * vit dans l'étape `creditNoteEmpty` de `productsList`, qui ne joue que pour l'origine `creditNote`
 * que pose `SaleLib::buildCreditNote()` :
 * - liste vide sans frais de livraison, ou avec des frais à 0 € : refusé ;
 * - liste vide avec frais de livraison : accepté, l'avoir reprend les frais (6 € mesurés en dev) ;
 * - un article coché : accepté ;
 * - la duplication d'une vente, qui construit la même propriété, n'est pas touchée.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Rien n'est écrit au-delà du décor :
 * le test s'arrête à `buildCreditNote()`, avant `creditNote()`.
 *
 * Lancement : dev/test package=selling file=CreditNoteEmpty
 */
class CreditNoteEmptyTest extends \catalog\CatalogFixtureTest {

	const FAIL = 'Sale::productsList.creditNoteEmpty';

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	private function createSaleWithItem(array $properties = []): Sale {

		$eSale = $this->createSale(properties: $properties);
		$this->createItem($eSale, unitPrice: 15.0);

		return SaleLib::getById($eSale['id']);

	}

	/** Ce que le panneau poste pour un article coché : la même saisie que celle qui l'a créé. */
	private function getInputItem(): array {

		$properties = [
			'product' => '',
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => 'Panier du décor',
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => 15.0,
			'unitPriceDiscount' => '',
			'number' => 1,
			'price' => '',
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = [];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		return $input;

	}

	private function getInput(array $input = []): array {
		return $input + [
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::DELIVERED,
		];
	}

	public function testEmptyWithoutShippingIsRefused(): void {

		$eSale = $this->createSaleWithItem();

		$fw = new \FailWatch();
		SaleLib::buildCreditNote($eSale, $this->getInput());

		$this->assertTrue($fw->has(self::FAIL), 'un avoir sans article ni frais de livraison est refusé : '.json_encode($fw->get()));

	}

	public function testEmptyWithZeroShippingIsRefused(): void {

		$eSale = $this->createSaleWithItem(['shipping' => 0.0]);

		$fw = new \FailWatch();
		SaleLib::buildCreditNote($eSale, $this->getInput());

		$this->assertTrue($fw->has(self::FAIL), 'des frais de livraison à 0 € ne suffisent pas à remplir l\'avoir');

	}

	public function testEmptyWithShippingIsAccepted(): void {

		$eSale = $this->createSaleWithItem(['shipping' => 6.0]);

		$fw = new \FailWatch();
		SaleLib::buildCreditNote($eSale, $this->getInput(['creditShipping' => '1']));

		$this->assertFalse($fw->has(self::FAIL), 'un avoir sans article reprend les frais de livraison, il n\'est pas vide');

	}

	public function testEmptyWithShippingUncheckedIsRefused(): void {

		$eSale = $this->createSaleWithItem(['shipping' => 6.0]);

		$fw = new \FailWatch();
		SaleLib::buildCreditNote($eSale, $this->getInput());

		$this->assertTrue($fw->has(self::FAIL), 'la case de la livraison décochée, un avoir sans article est vide');

	}

	public function testItemCheckedIsAccepted(): void {

		$eSale = $this->createSaleWithItem();

		$fw = new \FailWatch();
		$eSaleCreditNote = SaleLib::buildCreditNote($eSale, $this->getInput($this->getInputItem()));

		$this->assertTrue($fw->ok(), 'un avoir avec un article coché se construit : '.json_encode($fw->get()));
		$this->assertEquals(1, $eSaleCreditNote['cItemCreate']->count(), 'avec son article');

	}

	public function testDuplicateIsNotConcerned(): void {

		$eSale = $this->createSaleWithItem();

		$fw = new \FailWatch();
		SaleLib::buildDuplicate($eSale, $this->getInput(['source' => 'sale-direct']));

		$this->assertFalse($fw->has(self::FAIL), 'la duplication d\'une vente ne passe pas par le refus de l\'avoir');

	}

}
?>
