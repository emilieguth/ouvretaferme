<?php
namespace selling;

/**
 * Le décor de la correction d'une vente de caisse : un marché qui vend, un poste ouvert, ses ventes reçues, et l'avoir
 * que le poste scelle pour l'une d'elles, l'opposé de ses lignes et de ses règlements.
 */
abstract class MarketDeviceCorrectFixtureTest extends MarketDeviceFixtureTest {

	const KEY = '3e9a1c57-8d24-4b6f-a0c3-7f1e5d2b9a46';
	const KEY_OTHER = 'b41f7d02-6c3e-4a58-9e17-2c8d0f6a3b95';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		return [$eSaleMarket, $eMarketDevice];

	}

	protected function getMethodByFqn(string $fqn): \payment\Method {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, $fqn);

		$this->assertDecorPresent($eMethod->notEmpty() and $eMethod['status'] === \payment\Method::ACTIVE, 'le mode '.$fqn.' actif sur la structure du décor');

		return $eMethod;

	}

	/** Les espèces, un moyen qui se corrige, là où le décor commun encaisse par carte. */
	protected function getMethod(): \payment\Method {
		return $this->getMethodByFqn(\payment\MethodLib::CASH);
	}

	protected function getInput(int $sequence, array $input = []): array {

		return $input + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:00:00',
		];

	}

	/** L'envoi par la route de l'appareil, la seule qui accepte une correction. */
	protected function send(Sale $eSaleMarket, array $input): Sale {

		return MarketLib::sendFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $this->seal($eSaleMarket, $input), $this->getAdmin(), new MarketDevice());

	}

	/** Une vente reçue, relue en base : par défaut l'article à 3 € du décor, réglé par le premier moyen de la caisse. */
	protected function receive(Sale $eSaleMarket, int $sequence, array $input = []): Sale {

		$fw = new \FailWatch();

		$eSale = $this->send($eSaleMarket, $this->getInput($sequence, $input));

		$this->assertTrue($fw->ok() and $eSale->exists(), 'la vente est reçue : '.json_encode($fw->get()));

		return SaleLib::getById($eSale['id']);

	}

	/** L'avoir que l'appareil scelle pour `$eSale` : l'opposé de ses lignes et de ses règlements, une fois vendue. */
	protected function getCorrection(Sale $eSale, int $sequence, array $input = []): array {

		$items = [];

		$cItem = Item::model()
			->select(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging'])
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cItem as $eItem) {

			$item = MarketDeviceLib::getContentItem($eItem);
			$item['number'] *= -1;
			$item['price'] *= -1;

			$items[] = $item;

		}

		$payments = \payment\Payment::model()
			->select(['method', 'amountIncludingVat'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\payment\Payment $ePayment) => [
				'method' => $ePayment['method']['id'],
				'amount' => (int)round($ePayment['amountIncludingVat'] * -100),
			]);

		$correction = $input + [
			'corrects' => ['sequence' => $eSale['marketSequence'], 'seal' => $eSale['marketSeal']],
			'discountPercent' => $eSale['discountPercent'],
			'discountValue' => 0,
			'round' => FALSE,
			'items' => $items,
			'payments' => $payments,
			'soldAt' => \Clock::date().' 09:30:00',
		];

		if($eSale['customer']->notEmpty()) {
			$correction += ['customer' => $eSale['customer']['id']];
		}

		return $this->getInput($sequence, $correction);

	}

	/** Le formulaire de l'avoir manuel d'une vente de caisse, sur sa seule ligne au prix demandé. */
	protected function getCreditNoteInput(Sale $eSale, float $unitPrice): array {

		$eItem = Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->get();

		$properties = [
			'product' => '',
			'parent' => $eItem['parent']->empty() ? '' : $eItem['parent']['id'],
			'nature' => $eItem['nature'],
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eItem['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => $unitPrice,
			'unitPriceDiscount' => '',
			'number' => 1,
			'price' => '',
			'vatRate' => $eItem['vatRate'],
		];

		$input = ['deliveredAt' => $eSale['deliveredAt']];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		return $input;

	}

}
?>
