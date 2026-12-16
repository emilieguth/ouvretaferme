<?php
namespace selling;

/**
 * Un avoir vu par son client se nomme pour ce qu'il est (`OrderUi::getName()`), sans état de livraison ni date dans
 * la liste de ses commandes (`SaleUi::getPreparationStatusForCustomer()`, `OrderUi::getDeliveredAt()`), et son en-tête
 * dit son montant sans signe, que la liste garde (`OrderUi::getTotal()`). Une vente ordinaire n'en change rien.
 * La forme de chaque écran se juge dans Chrome.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=OrderCreditNoteName
 */
class OrderCreditNoteNameTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function testCreditNote(): void {

		[$eSale, $eSaleCreditNote] = $this->createCreditNote();

		if($this->assertDecorPresent($eSaleCreditNote->notEmpty(), 'l\'avoir d\'une vente livrée') === FALSE) {
			return;
		}

		$this->assertTrue($eSaleCreditNote->isCreditNote(), 'témoin : un avoir');

		// Ce que les pages des commandes lisent de toute vente
		\amap\MembershipLib::fillBySales(new \Collection([$eSale, $eSaleCreditNote]));

		$this->assertEquals(s("Avoir #{value}", $eSaleCreditNote['document']), OrderUi::getName($eSaleCreditNote), 'l\'avoir se nomme avoir');
		$this->assertEquals(s("Commande #{value}", $eSale['document']), OrderUi::getName($eSale), 'la vente reste une commande');

		$this->assertEquals('', OrderUi::getDeliveredAt($eSaleCreditNote), 'l\'avoir n\'a pas de date de livraison');
		$this->assertEquals(\util\DateUi::numeric($eSale['deliveredAt']), OrderUi::getDeliveredAt($eSale), 'la vente garde la sienne');

		$this->assertTrue(SaleUi::getPreparationStatusForCustomer($eSale) !== SaleUi::getPreparationStatusForCustomer($eSaleCreditNote), 'l\'avoir ne dit pas l\'état de la vente livrée');

		// L'en-tête dit le montant de l'avoir sans signe, la liste garde le signe
		$this->assertTrue($eSaleCreditNote['priceIncludingVat'] < 0.0 or $eSaleCreditNote['priceExcludingVat'] < 0.0, 'témoin : un montant négatif');
		$this->assertEquals(OrderUi::getTotal($this->withAbsolutePrices($eSaleCreditNote)), OrderUi::getTotal($eSaleCreditNote, absolute: TRUE), 'sans signe');
		$this->assertTrue(OrderUi::getTotal($eSaleCreditNote) !== OrderUi::getTotal($eSaleCreditNote, absolute: TRUE), 'la liste garde le signe');
		$this->assertEquals(OrderUi::getTotal($eSale), OrderUi::getTotal($eSale, absolute: TRUE), 'une vente ordinaire n\'a pas de signe à retirer');

	}

	// Un avoir annulé le dit, comme toute vente annulée : la liste ne le confond pas avec un avoir livré
	public function testCanceledCreditNote(): void {

		[, $eSaleCreditNote] = $this->createCreditNote();

		if($this->assertDecorPresent($eSaleCreditNote->notEmpty(), 'l\'avoir d\'une vente livrée') === FALSE) {
			return;
		}

		\amap\MembershipLib::fillBySales(new \Collection([$eSaleCreditNote]));

		// L'état seul compte ici : la lecture de l'écran, pas le geste d'annulation, que ses propres tests éprouvent
		$eSaleCanceled = clone $eSaleCreditNote;
		$eSaleCanceled['preparationStatus'] = Sale::CANCELED;

		$this->assertTrue(SaleUi::getPreparationStatusForCustomer($eSaleCanceled) !== SaleUi::getPreparationStatusForCustomer($eSaleCreditNote), 'l\'avoir annulé ne se dit pas comme l\'avoir livré');
		$this->assertEquals(SaleUi::getPreparationStatusForCustomer(new Sale(['preparationStatus' => Sale::CANCELED, 'priceExcludingVat' => 1.0, 'profile' => Sale::SALE, 'pass' => new \pass\Pass(), 'duplicateOf' => new Sale()])), SaleUi::getPreparationStatusForCustomer($eSaleCanceled), 'il se dit annulé, comme une vente annulée');
		$this->assertEquals(s("Avoir #{value}", $eSaleCanceled['document']), OrderUi::getName($eSaleCanceled), 'il reste un avoir');

	}

	// L'avoir de toute une vente de deux paniers à 15 €, livrée
	private function createCreditNote(): array {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DELIVERED, 'deliveredAt' => \Clock::date()]);
		$this->createItem($eSale, number: 2.0, unitPrice: 15.0);

		$eSale = SaleLib::getById($eSale['id']);

		// Le panneau d'avoir poste la ligne telle qu'elle a été vendue (`CreditNoteSign`)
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
			'number' => 2,
			'price' => 30.0,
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

		if($this->assertTrue($fw->ok(), 'l\'avoir se construit : '.json_encode($fw->get())) === FALSE) {
			return [$eSale, new Sale()];
		}

		SaleLib::creditNote($eSaleCreditNote);

		return [$eSale, SaleLib::getById($eSaleCreditNote['id'])];

	}

	// Le même avoir, aux montants sans signe, pour dire ce que l'en-tête doit écrire
	private function withAbsolutePrices(Sale $eSale): Sale {

		$eSaleAbsolute = clone $eSale;
		$eSaleAbsolute['priceIncludingVat'] = ($eSale['priceIncludingVat'] === NULL) ? NULL : abs($eSale['priceIncludingVat']);
		$eSaleAbsolute['priceExcludingVat'] = ($eSale['priceExcludingVat'] === NULL) ? NULL : abs($eSale['priceExcludingVat']);

		return $eSaleAbsolute;

	}

}
?>
