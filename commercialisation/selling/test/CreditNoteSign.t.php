<?php
namespace selling;

/**
 * Un avoir rend la quantité vendue au prix unitaire de la vente, quel que soit le verrou de la ligne (décidé le
 * 2026-11-19) : la quantité passe en négatif, le prix unitaire garde son signe, et la ligne reçoit la remise de la
 * vente d'origine (`Item::isInDiscountBase()`), que l'avoir rembourse alors exactement.
 *
 * `locked` dit laquelle des trois valeurs se recalcule à partir des deux autres. Avant le correctif,
 * `SaleLib::creditNote()` ne passait la quantité en négatif que sous `Item::PRICE`, et changeait le signe du montant
 * sinon : sous `Item::UNIT_PRICE`, le prix unitaire recalculé sortait négatif, et l'avoir perdait la remise.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CreditNoteSign
 */
class CreditNoteSignTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/**
	 * L'avoir d'une vente de deux paniers à 15 €, remisée de 10 %, saisi sous le verrou `$locked`, à la quantité
	 * `$number` et au montant `$price`. `$refused` est le refus attendu, nom et case, parmi ceux que le panneau montre.
	 */
	private function createCreditNote(string $locked, int $number = 2, float $price = 30.0, array $refused = []): array {

		$eSale = $this->createSale(properties: ['discountPercent' => 10]);
		$this->createItem($eSale, number: 2.0, unitPrice: 15.0);

		$eSale = SaleLib::getById($eSale['id']);

		// Le panneau d'avoir poste la ligne telle qu'elle a été vendue, ses trois valeurs comprises, et son verrou
		$properties = [
			'product' => '',
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => 'Panier du décor',
			'packaging' => '',
			'locked' => $locked,
			'unit' => '',
			'unitPrice' => 15.0,
			'unitPriceDiscount' => '',
			'number' => $number,
			'price' => $price,
			'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat()),
		];

		$input = [
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::DELIVERED,
		];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$eSaleCreditNote = SaleLib::buildCreditNote($eSale, $input);

		if($refused !== []) {
			$this->assertTrue(in_array($refused, array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), TRUE), $locked.' : '.$refused[0].' sous '.$refused[1].' : '.json_encode($fw->get()));
			return [$eSale, new Sale(), new \Collection()];
		}

		if($this->assertTrue($fw->ok(), $locked.' : l\'avoir se construit : '.json_encode($fw->get())) === FALSE) {
			return [$eSale, new Sale(), new \Collection()];
		}

		SaleLib::creditNote($eSaleCreditNote);

		$cItem = Item::model()
			->select(['number', 'unitPrice', 'price', 'discountable'])
			->whereSale($eSaleCreditNote)
			->getCollection();

		return [$eSale, SaleLib::getById($eSaleCreditNote['id']), $cItem];

	}

	public function testEveryLockGivesANegativeNumberAndKeepsTheDiscount(): void {

		foreach([Item::PRICE, Item::NUMBER, Item::UNIT_PRICE] as $locked) {

			[$eSale, $eSaleCreditNote, $cItem] = $this->createCreditNote($locked);

			if($eSaleCreditNote->empty()) {
				continue;
			}

			$this->assertEquals(27.0, $eSale['priceIncludingVat'], $locked.' : la vente coûte 30 € remisés de 10 %');

			$eItem = $cItem->first();

			$this->assertEquals([-2.0, 15.0, -30.0], [$eItem['number'], $eItem['unitPrice'], $eItem['price']], $locked.' : l\'avoir rend la quantité vendue au prix unitaire de la vente');
			$this->assertEquals(-27.0, $eSaleCreditNote['priceIncludingVat'], $locked.' : l\'avoir rembourse ce que la vente a coûté');

		}

	}

	/** creditNote() passe la quantité et le montant en négatif : l'un ou l'autre saisi négatif ferait de la ligne d'avoir une vente. */
	public function testNegativeNumberOrPriceIsRefused(): void {

		foreach([Item::PRICE, Item::NUMBER, Item::UNIT_PRICE] as $locked) {
			$this->createCreditNote($locked, number: -2, price: 30.0, refused: ['Item::number.negative', 'number[0]']);
			$this->createCreditNote($locked, number: 2, price: -30.0, refused: ['Item::price.negative', 'price[0]']);
		}

	}

}
?>
