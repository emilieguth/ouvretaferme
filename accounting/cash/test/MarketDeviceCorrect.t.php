<?php
namespace cash;

/**
 * La correction d'une vente de caisse vue du cahier (chantier caisse, lot corriger, avis compta). L'origine reste, l'avoir
 * lié à elle par `corrects` en est l'opposé, la neuve est une vente ordinaire : rien n'entre en préparation avant la
 * clôture, et le groupé comme les ventes une à une comptent ce qui a été encaissé. Le cahier ne dépend pas du régime,
 * mais il écrit au cahier : chaque régime est parcouru.
 *
 * Lancement : dev/test package=cash file=MarketDeviceCorrect
 */
class MarketDeviceCorrectTest extends RegisterFixtureTest {

	const MARKET_DAY = '2026-10-10';
	const REGISTER_START = '2026-10-01';
	const REGISTER_CLOSE = '2026-10-12';
	const LATER_DAY = '2026-10-13';
	const BALANCE_DAY = '2026-10-20';

	private int $device = 0;
	private array $market = [];

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testCorrectionOnEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			\financialYear\FinancialYear::model()
				->where('startDate', '<=', self::MARKET_DAY)
				->where('endDate', '>=', self::MARKET_DAY)
				->update(['accountingMode' => $accountingMode]);

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->playGrouped($label);
			$this->playGroupedAtZero($label);
			$this->playSplitByOrigin($label);
			$this->playSplitOnBankMethod($label);
			$this->playSeveralDaysGrouped($label);
			$this->playSeveralDaysSplit($label);

		});

	}

	/** Groupé : 12, -12, 15 ne proposent qu'un crédit de 15, ce qui a été encaissé. */
	protected function playGrouped(string $regime): void {

		$label = $regime.', groupé';

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		$this->openMarket($eMethod, $label);
		$this->sell(1200, self::MARKET_DAY.' 09:00:00', $label);
		$this->correct(0, self::MARKET_DAY.' 09:30:00', $label);
		$this->sell(1500, self::MARKET_DAY.' 09:31:00', $label);

		$this->closeMarket();

		$this->assertEquals(15.0, (float)\selling\SaleLib::getById($this->market['eSaleMarket']['id'])['priceIncludingVat'], $label.' : le marché vaut 15 €');

		$ePaymentGroup = $this->getGroup();

		$this->assertEquals(15.0, $ePaymentGroup['amountIncludingVat'], $label.' : le groupé vaut 15 €');
		$this->assertEquals(
			[$ePaymentGroup['id']],
			$this->getSuggestions($eRegister),
			$label.' : une seule suggestion, le groupé'
		);

		$eCash = SuggestionLib::import($eRegister, Cash::SELL_SALE, $ePaymentGroup['id']);

		$this->assertEquals([Cash::CREDIT, 15.0], [$eCash['type'], $eCash['amountIncludingVat']], $label.' : crédit de 15 €');
		$this->assertEquals(15.0, $this->getBalance($eRegister), $label.' : solde de 15 €');

	}

	/** Une vente corrigée puis abandonnée : le marché ne compte rien et le cahier n'a rien à prendre. */
	protected function playGroupedAtZero(string $regime): void {

		$label = $regime.', groupé net nul';

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		$this->openMarket($eMethod, $label);
		$this->sell(1200, self::MARKET_DAY.' 09:00:00', $label);
		$this->correct(0, self::MARKET_DAY.' 09:30:00', $label);

		$this->closeMarket();

		$this->assertEquals(0.0, (float)\selling\SaleLib::getById($this->market['eSaleMarket']['id'])['priceIncludingVat'], $label.' : le marché vaut 0 €');
		$this->assertTrue($this->getGroup()->empty(), $label.' : aucun groupé');
		$this->assertEquals([], $this->getSuggestions($eRegister), $label.' : aucune suggestion');
		$this->assertEquals(0.0, $this->getBalance($eRegister), $label.' : solde nul');

	}

	/**
	 * L'origine rapprochée en banque éclate le marché : son crédit de 12 € est en banque, le débit de l'avoir et le crédit
	 * de la neuve restent au cahier. Le solde de 3 € plus les 12 € en banque font les 15 € encaissés.
	 */
	protected function playSplitByOrigin(string $regime): void {

		$label = $regime.', éclaté par l\'origine';

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		$this->openMarket($eMethod, $label);
		$eSaleOrigin = $this->sell(1200, self::MARKET_DAY.' 09:00:00', $label);
		$eSaleCorrection = $this->correct(0, self::MARKET_DAY.' 09:30:00', $label);
		$eSaleNew = $this->sell(1500, self::MARKET_DAY.' 09:31:00', $label);

		$this->closeMarket();

		$this->reconciliateSalePayment($this->getPayment($eSaleOrigin), $label.', l\'origine');

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit(\selling\SaleLib::getById($this->market['eSaleMarket']['id']), $eMethod), $label.' : le marché est éclaté');

		$ePaymentCorrection = $this->getPayment($eSaleCorrection);
		$ePaymentNew = $this->getPayment($eSaleNew);

		$this->assertEquals(
			[$ePaymentCorrection['id'], $ePaymentNew['id']],
			$this->getSuggestions($eRegister),
			$label.' : l\'avoir et la neuve sont proposés, pas l\'origine'
		);

		$eCashCorrection = SuggestionLib::import($eRegister, Cash::SELL_SALE, $ePaymentCorrection['id']);
		$eCashNew = SuggestionLib::import($eRegister, Cash::SELL_SALE, $ePaymentNew['id']);

		$this->assertEquals([Cash::DEBIT, 12.0], [$eCashCorrection['type'], $eCashCorrection['amountIncludingVat']], $label.' : débit de 12 €');
		$this->assertEquals([Cash::CREDIT, 15.0], [$eCashNew['type'], $eCashNew['amountIncludingVat']], $label.' : crédit de 15 €');
		$this->assertEquals(3.0, $this->getBalance($eRegister), $label.' : solde de 3 €, les 12 € sont en banque');

	}

	/** Un mode bancaire éclate d'office et n'a pas de cahier : les trois règlements restent à rapprocher un à un. */
	protected function playSplitOnBankMethod(string $regime): void {

		$label = $regime.', éclaté en mode bancaire';

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le mode virement sur la structure du décor') === FALSE) {
			return;
		}

		$this->openMarket($eMethod, $label);
		$eSaleOrigin = $this->sell(1200, self::MARKET_DAY.' 09:00:00', $label);
		$eSaleCorrection = $this->correct(0, self::MARKET_DAY.' 09:30:00', $label);
		$eSaleNew = $this->sell(1500, self::MARKET_DAY.' 09:31:00', $label);

		$this->closeMarket();

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit(\selling\SaleLib::getById($this->market['eSaleMarket']['id']), $eMethod), $label.' : le marché est éclaté');
		$this->assertEquals(
			[12.0, -12.0, 15.0],
			[$this->getPayment($eSaleOrigin)['amountIncludingVat'], $this->getPayment($eSaleCorrection)['amountIncludingVat'], $this->getPayment($eSaleNew)['amountIncludingVat']],
			$label.' : les trois règlements gardent leur montant'
		);

		$this->assertTrue($this->reconciliateSalePayment($this->getPayment($eSaleNew), $label.', la neuve')->notEmpty(), $label.' : la neuve se rapproche seule');

	}

	/**
	 * Origine le samedi, cahier arrêté le lundi, avoir et neuve le mardi, marché clos ensuite : le groupé de 35 € reste daté
	 * du samedi, s'écrit le lendemain de l'arrêt, et le solde arrêté ne bouge pas.
	 */
	protected function playSeveralDaysGrouped(string $regime): void {

		$label = $regime.', plusieurs jours, groupé';

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		$this->openMarket($eMethod, $label);
		$this->sell(2000, self::MARKET_DAY.' 09:00:00', $label);
		$this->sell(1200, self::MARKET_DAY.' 09:10:00', $label);

		$this->setClock(self::LATER_DAY.' 09:00:00');
		RegisterLib::close($eRegister, self::REGISTER_CLOSE);

		$this->setClock(self::LATER_DAY.' 10:00:00');
		$this->correct(1, self::LATER_DAY.' 09:30:00', $label);
		$this->sell(1500, self::LATER_DAY.' 09:31:00', $label);

		$this->closeMarket();

		$ePaymentGroup = $this->getGroup();

		$this->assertEquals(35.0, $ePaymentGroup['amountIncludingVat'], $label.' : le groupé vaut 35 €');
		$this->assertEquals(self::MARKET_DAY, substr($ePaymentGroup['paidAt'], 0, 10), $label.' : le groupé est daté du marché');

		$this->assertClosedBalanceIsKept($eRegister, $ePaymentGroup, 35.0, $label);

	}

	/** La même chose sur un marché éclaté par sa première vente : l'avoir et la neuve s'écrivent le mardi, à leur date. */
	protected function playSeveralDaysSplit(string $regime): void {

		$label = $regime.', plusieurs jours, éclaté';

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		$this->openMarket($eMethod, $label);
		$eSaleWitness = $this->sell(2000, self::MARKET_DAY.' 09:00:00', $label);
		$this->sell(1200, self::MARKET_DAY.' 09:10:00', $label);

		$this->setClock(self::LATER_DAY.' 09:00:00');
		RegisterLib::close($eRegister, self::REGISTER_CLOSE);

		$this->setClock(self::LATER_DAY.' 10:00:00');
		$eSaleCorrection = $this->correct(1, self::LATER_DAY.' 09:30:00', $label);
		$eSaleNew = $this->sell(1500, self::LATER_DAY.' 09:31:00', $label);

		$this->closeMarket();

		$this->reconciliateSalePayment($this->getPayment($eSaleWitness), $label.', le témoin');

		$ePaymentCorrection = $this->getPayment($eSaleCorrection);

		$this->assertEquals(self::MARKET_DAY, \selling\SaleLib::getById($eSaleCorrection['id'])['deliveredAt'], $label.' : l\'avoir garde le jour du marché');
		$this->assertEquals(self::LATER_DAY, substr($ePaymentCorrection['paidAt'], 0, 10), $label.' : l\'avoir se règle le mardi');

		$this->assertClosedBalanceIsKept($eRegister, $ePaymentCorrection, -12.0, $label);
		$this->assertClosedBalanceIsKept($eRegister, $this->getPayment($eSaleNew), 15.0, $label);

	}

	protected function assertClosedBalanceIsKept(Register $eRegister, \payment\Payment $ePayment, float $amount, string $label): void {

		$eRegisterClosed = RegisterLib::getById($eRegister['id']);
		RegisterLib::computeBalanceForDate($eRegisterClosed, self::REGISTER_CLOSE);

		$balanceClosed = $eRegisterClosed['balance'];

		$eCash = SuggestionLib::import($eRegisterClosed, Cash::SELL_SALE, $ePayment['id']);

		$this->assertEquals(self::LATER_DAY, substr($eCash['date'], 0, 10), $label.' : écrit au lendemain de l\'arrêt');
		$this->assertEquals(abs($amount), $eCash['amountIncludingVat'], $label.' : le montant du règlement');

		$eRegisterClosed = RegisterLib::getById($eRegister['id']);
		RegisterLib::computeBalanceForDate($eRegisterClosed, self::REGISTER_CLOSE);

		$this->assertEquals($balanceClosed, $eRegisterClosed['balance'], $label.' : le solde arrêté ne bouge pas');

	}

	/** Un marché du samedi garni d'un article, le service pris sur un appareil, sa suite de ventes à zéro. */
	protected function openMarket(\payment\Method $eMethod, string $label): void {

		$this->setClock(self::MARKET_DAY.' 08:00:00');
		$this->setAdminOnline();

		$eSaleMarket = new \selling\Sale([
			'structure' => $this->getStructureFull(),
			'profile' => \selling\Sale::MARKET,
			'customer' => $this->getCustomerCollective(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'deliveredAt' => self::MARKET_DAY,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::fillVat($eSaleMarket);
		\selling\SaleLib::create($eSaleMarket);

		$eItemMarket = $this->createItem($eSaleMarket, 12.0)->first();

		\selling\SaleLib::updatePreparationStatus(\selling\SaleLib::getById($eSaleMarket['id']), \selling\Sale::SELLING);

		$eSaleMarket = \selling\SaleLib::getById($eSaleMarket['id']);

		$key = sprintf('%08x-0000-4000-8000-000000000001', ++$this->device);
		$secret = hash('sha256', 'secret '.$key);

		$fw = new \FailWatch();

		\selling\MarketDeviceLib::create(new \selling\MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
			'key' => $key,
			'secret' => $secret,
			'user' => \user\ConnectionLib::getOnline(),
		]));

		$this->assertTrue($fw->ok(), $label.' : le service est pris : '.json_encode($fw->get()));

		$this->setClock(self::MARKET_DAY.' 11:00:00');

		$this->market = [
			'eSaleMarket' => $eSaleMarket,
			'eItemMarket' => $eItemMarket,
			'eMethod' => $eMethod,
			'key' => $key,
			'secret' => $secret,
			'cSale' => [],
		];

	}

	/** Une vente au montant entier en centimes, ou l'opposé de `$corrects`, envoyée scellée comme l'appareil l'envoie. */
	protected function send(int $price, string $soldAt, string $label, array $corrects = []): \selling\Sale {

		$sequence = count($this->market['cSale']) + 1;
		$number = ($price < 0) ? -10000 : 10000;

		$input = $corrects + [
			'key' => $this->market['key'],
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => $soldAt,
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $this->market['eItemMarket']['id'],
				'locked' => \selling\Item::PRICE,
				'number' => $number,
				'unitPrice' => abs($price) * 100,
				'unitPriceInitial' => NULL,
				'price' => $price,
				'packaging' => NULL,
			]],
			'payments' => [[
				'method' => $this->market['eMethod']['id'],
				'amount' => $price,
			]],
		];

		$eSaleMarket = \selling\SaleLib::getById($this->market['eSaleMarket']['id']);

		$input['marketSeal'] = \selling\MarketDeviceLib::seal($this->market['secret'], [
			'market' => $eSaleMarket['id'],
			'sequence' => $sequence,
			'chainHash' => NULL,
		] + $input);

		$fw = new \FailWatch();

		$eSale = \selling\MarketLib::sendFromMarketDevice($eSaleMarket, $input, \user\ConnectionLib::getOnline(), new \selling\MarketDevice());

		$this->assertTrue($fw->ok() and $eSale->exists(), $label.' : la vente '.$sequence.' est reçue : '.json_encode($fw->get()));

		$this->market['cSale'][] = \selling\SaleLib::getById($eSale['id']);

		return $eSale;

	}

	protected function sell(int $price, string $soldAt, string $label): \selling\Sale {
		return $this->send($price, $soldAt, $label);
	}

	/** L'avoir de la vente de rang `$index`, lié à elle par `corrects`. */
	protected function correct(int $index, string $soldAt, string $label): \selling\Sale {

		$eSaleOrigin = $this->market['cSale'][$index];

		$eSale = $this->send((int)round($eSaleOrigin['priceIncludingVat'] * -100), $soldAt, $label, [
			'corrects' => ['sequence' => $eSaleOrigin['marketSequence'], 'seal' => $eSaleOrigin['marketSeal']],
		]);

		$this->assertEquals($eSaleOrigin['id'], \selling\Sale::model()->whereId($eSale)->getValue('duplicateOf')['id'], $label.' : l\'avoir est lié à son origine');

		return $eSale;

	}

	protected function closeMarket(): void {

		$eSaleMarket = $this->market['eSaleMarket'];

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']), \selling\MarketDevice::model()
			->whereMarket($eSaleMarket)
			->whereStatus(\selling\MarketDevice::OPEN)
			->getColumn('id'));

	}

	/** Le règlement groupé du marché sur son mode. */
	protected function getGroup(): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($this->market['eSaleMarket'])
			->whereMethod($this->market['eMethod'])
			->get();

	}

	protected function getPayment(\selling\Sale $eSale): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSale)
			->get();

	}

	/** Les règlements proposés au cahier, en ids triés dans l'ordre de leur création. */
	protected function getSuggestions(Register $eRegister): array {

		$references = [];

		foreach(SuggestionLib::getForSale(RegisterLib::getById($eRegister['id']), self::REGISTER_START, self::BALANCE_DAY) as $ePayment) {
			$references[] = $ePayment['reference'];
		}

		sort($references);

		return $references;

	}

	protected function getBalance(Register $eRegister): float {

		$eRegister = RegisterLib::getById($eRegister['id']);
		RegisterLib::computeBalanceForDate($eRegister, self::BALANCE_DAY);

		return (float)$eRegister['balance'];

	}

}
?>
