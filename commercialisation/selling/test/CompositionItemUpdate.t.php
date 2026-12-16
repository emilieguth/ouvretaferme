<?php
namespace selling;

/**
 * « Modifier un article » d'une composition s'enregistre sur une structure qui tient sa comptabilité. Une composition
 * n'a pas de compte (`Item::acceptWriteAccounting()`) : le formulaire ne le porte pas, et `ItemLib::update()`, qui
 * refuse le compte sur une composition, ne le reçoit plus. Avant, chaque modification se refusait sans message
 * (signalé le 2026-12-06 sur une composition de panier).
 *
 * Sur F1, qui tient la comptabilité. La composition est créée par l'API, la modification jouée comme
 * `item.p.php` doUpdate la joue.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=CompositionItemUpdate
 */
class CompositionItemUpdateTest extends StallFixtureTest {

	const DAY = '2031-03-05';

	public function testCompositionItemSaves(): void {

		$this->setClock(self::DAY.' 10:00:00');

		$this->assertTrue($this->eStructure->hasAccounting(), 'le décor tient la comptabilité');

		$eProductComposition = $this->createComposition('Panier à modifier', 15.0);
		$eProduct = $this->createProduct('Pomme de terre à modifier', ['privatePrice' => 2.6]);

		$response = $this->callApi('POST', 'composition', body: [
			'product' => $eProductComposition['id'],
			'deliveredAt' => self::DAY,
			'productsList' => [[
				'product' => $eProduct['id'],
				'nature' => Item::GOOD,
				'organic' => Item::NO,
				'qualities' => [],
				'name' => NULL,
				'packaging' => NULL,
				'locked' => Item::PRICE,
				'unit' => NULL,
				'unitPrice' => 2.6,
				'unitPriceInitial' => NULL,
				'number' => 1.0,
				'price' => NULL,
				'vatRate' => 5.5
			]]
		]);

		$this->assertEquals(201, $response['status'], json_encode($response['body']));

		$eItem = Item::model()
			->select(Item::getSelection())
			->whereSale($response['body']['id'])
			->get();

		$properties = ItemLib::getPropertiesUpdate()($eItem);

		$this->assertFalse(in_array('accountNumber', $properties), 'le formulaire d\'un article de composition ne porte pas de compte');
		$this->assertFalse(in_array('accountNumber', ItemLib::getPropertiesUpdate('api')($eItem)), 'l\'API non plus');

		// Le montant saisi, la quantité verrouillée qu'il recalcule : le geste signalé
		$input = [
			'name' => $eItem['name'],
			'locked' => Item::NUMBER,
			'number' => '',
			'unitPrice' => '2.6',
			'unitPriceDiscount' => '',
			'price' => '2.84',
			'vatRate' => '5.5',
			'vatCode' => $eItem['vatCode'],
			'organic' => $eItem['organic'],
			'origin' => '',
			'additional' => '',
		];

		$fw = new \FailWatch();
		$eItem->build($properties, $input, new \PropertyList('update'));
		$this->assertTrue($fw->ok(), 'la saisie se construit : '.json_encode($fw->get()));

		$fw = new \FailWatch();
		ItemLib::update($eItem, $properties);
		$this->assertTrue($fw->ok(), 'la modification s\'enregistre : '.json_encode($fw->get()));

		$eItem = ItemLib::getById($eItem['id']);

		$this->assertEquals(2.84, (float)$eItem['price'], 'le montant saisi est écrit');
		$this->assertEquals(1.09, (float)$eItem['number'], 'la quantité se recalcule');

	}

}
?>
