<?php
namespace cash;

/**
 * Une vente envoyée par un appareil de caisse après l'arrêt du cahier (chantier caisse, lot L2b, avis compta du
 * 14/10). Son règlement est daté du jour où la vente a eu lieu, le jour du marché, et non du jour où elle arrive :
 * il reste proposé au cahier, dans la pile d'avant la clôture, et l'import l'écrit au lendemain de la clôture sans
 * toucher au solde arrêté. Le règlement garde sa date vraie.
 *
 * Le scénario de l'avis : un marché du samedi 10/10, une vente reçue le jour même, le cahier arrêté au lundi 12/10,
 * une seconde vente du samedi arrivée le mardi 13/10, puis le marché clos. Il se joue sur un marché dont le cahier
 * prend le règlement groupé, et sur un marché éclaté dont il prend les ventes une à une. Un cahier ne tient jamais un
 * mode bancaire (`MethodLib::getForCash()`), que le marché éclate d'office : le marché s'éclate ici parce que sa
 * première vente est déjà rapprochée en banque (`PaymentMarketLib::getTakenCondition()`). Le cahier ne dépend pas
 * du régime, mais il écrit au cahier : chaque régime est parcouru.
 *
 * Le même chemin vaut pour une vente de nuit (chantier caisse, lot L3c-vente, arbitrage du 18/10) : l'appareil vend
 * tant que son poste est ouvert, une vente du dimanche 11/10 à 1 h se règle le 11, et le cahier arrêté au lundi 12/10
 * la reçoit le mardi 13/10. Le marché éclaté la propose au 11, le groupé au jour du marché
 * (`PaymentMarketLib::calculateAggregation()`), avant la clôture dans les deux cas.
 *
 * Lancement : dev/test package=cash file=MarketDeviceLateSale
 */
class MarketDeviceLateSaleTest extends RegisterFixtureTest {

	const MARKET_DAY = '2026-10-10';
	const REGISTER_START = '2026-10-01';
	const REGISTER_CLOSE = '2026-10-12';
	const IMPORT_DAY = '2026-10-13';

	/** La seconde vente du samedi, arrivée le mardi après l'arrêt du lundi. */
	const LATE = ['soldAt' => self::MARKET_DAY.' 15:10:00', 'paidAt' => self::MARKET_DAY, 'close' => self::REGISTER_CLOSE, 'arrival' => self::IMPORT_DAY];

	/**
	 * Une vente de la nuit du samedi au dimanche, arrivée le mardi après l'arrêt du lundi. L'arrêt se pose au lundi et
	 * non au dimanche : un règlement daté du jour même de l'arrêt passe dans la pile d'après (`date >= closedAt`,
	 * `SuggestionLib`), ce qui vaut pour toute vente et reste à trancher par le chantier du cahier.
	 */
	const NIGHT = ['soldAt' => '2026-10-11 01:00:00', 'paidAt' => '2026-10-11', 'close' => self::REGISTER_CLOSE, 'arrival' => self::IMPORT_DAY];

	private int $device = 0;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testLateSaleIsStillProposedBeforeTheCloseAndImportedAfterIt(): void {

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

			$this->playScenario($label.', groupé', $this->createMethod(), FALSE, self::LATE);
			$this->playScenario($label.', éclaté', $this->createMethod(), TRUE, self::LATE);

		});

	}

	public function testNightSaleIsProposedBeforeTheCloseOfItsDay(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			\financialYear\FinancialYear::model()
				->where('startDate', '<=', self::MARKET_DAY)
				->where('endDate', '>=', self::MARKET_DAY)
				->update(['accountingMode' => $accountingMode]);

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$label = 'nuit, '.$accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->playScenario($label.', groupé', $this->createMethod(), FALSE, self::NIGHT);
			$this->playScenario($label.', éclaté', $this->createMethod(), TRUE, self::NIGHT);

		});

	}

	/**
	 * Contre-épreuve : la date tirée de l'heure de vente est bien ce qui range le règlement avant la clôture. Daté
	 * du jour de son arrivée, comme `PaymentMarketLib::pay()` le faisait avant le lot, le règlement d'une vente
	 * d'un marché éclaté tomberait dans la pile d'après. Le groupé, lui, se date toujours du jour du marché
	 * (`PaymentMarketLib::calculateAggregation()`).
	 */
	public function testPaymentDatedOnArrivalWouldFallAfterTheClose(): void {

		$eMethod = $this->createMethod();
		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		[$eSaleMarket, $eSaleFirst, $eSaleLate] = $this->createMarketWithLateSale($eRegister, $eMethod, 'contre-épreuve', self::LATE);

		// La date d'avant le lot. La vente entière suit le règlement : `PaymentLib::update()` recalcule la vente
		// quand `paidAt` change, et `PaymentTransactionLib::recalculate()` lit ses colonnes
		$ePaymentLate = \payment\Payment::model()
			->select(\payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])
			->whereSale($eSaleLate)
			->get();

		$ePaymentLate['paidAt'] = self::IMPORT_DAY;

		\payment\PaymentLib::update($ePaymentLate, ['paidAt']);

		// `PaymentLib::update()` rend la main sans rien écrire sur un règlement clos ou verrouillé
		$this->assertEquals([self::IMPORT_DAY], $this->getPaidAt($eSaleLate), 'contre-épreuve : le règlement est daté du jour de son arrivée');

		$this->setClock(self::IMPORT_DAY.' 11:00:00');

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']), $this->getMarketDevicesOpen($eSaleMarket));

		$this->reconciliate($eSaleFirst, $eMethod, 'contre-épreuve');

		$ePayment = $this->getSuggestion(RegisterLib::getById($eRegister['id']), $eSaleLate);

		$this->assertTrue($ePayment->notEmpty(), 'contre-épreuve : le règlement est proposé');
		$this->assertTrue($ePayment['isAfter'] ?? NULL, 'contre-épreuve : daté du jour d\'arrivée, il passe après la clôture');

	}

	/** Les services restés ouverts, que la personne qui clôture a sous les yeux et poste avec la clôture (lot L2c). */
	protected function getMarketDevicesOpen(\selling\Sale $eSaleMarket): array {

		return \selling\MarketDevice::model()
			->whereMarket($eSaleMarket)
			->whereStatus(\selling\MarketDevice::OPEN)
			->getColumn('id');

	}

	/**
	 * Le marché, ses deux ventes et l'arrêt du cahier, puis la clôture du marché, la suggestion et son import.
	 * `$isSplit` dit si le cahier prend les ventes une à une plutôt que le groupé, `$late` quand la vente tardive a
	 * eu lieu, quand le cahier est arrêté et quand elle arrive (`LATE`, `NIGHT`).
	 */
	protected function playScenario(string $label, \payment\Method $eMethod, bool $isSplit, array $late): void {

		$eRegister = $this->createRegister(self::REGISTER_START, 0.0, $eMethod);

		[$eSaleMarket, $eSaleFirst, $eSaleLate] = $this->createMarketWithLateSale($eRegister, $eMethod, $label, $late);

		$this->assertEquals([$late['paidAt']], $this->getPaidAt($eSaleLate), $label.' : la vente arrivée le '.$late['arrival'].' se règle le jour de son heure de vente');

		$this->setClock($late['arrival'].' 11:00:00');

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']), $this->getMarketDevicesOpen($eSaleMarket));

		if($isSplit) {
			$this->reconciliate($eSaleFirst, $eMethod, $label);
		}

		// Le groupé se date toujours du jour du marché, le règlement d'une vente du jour de son heure de vente
		$proposedAt = $isSplit ? $late['paidAt'] : self::MARKET_DAY;

		$eRegister = RegisterLib::getById($eRegister['id']);
		RegisterLib::computeBalanceForDate($eRegister, $late['close']);
		$balanceClosed = $eRegister['balance'];

		$eSuggestion = $this->getSuggestion($eRegister, $isSplit ? $eSaleLate : $eSaleMarket);

		$this->assertTrue($eSuggestion->notEmpty(), $label.' : le règlement est encore proposé au cahier');

		if($eSuggestion->empty()) {
			return;
		}

		$this->assertEquals($proposedAt, substr($eSuggestion['date'], 0, 10), $label.' : proposé à la date de son règlement');
		$this->assertFalse($eSuggestion['isAfter'], $label.' : dans la pile d\'avant la clôture');

		$eCash = SuggestionLib::import($eRegister, Cash::SELL_SALE, $eSuggestion['reference']);

		$this->assertEquals($late['arrival'], substr($eCash['date'], 0, 10), $label.' : écrit au lendemain de la clôture');
		$this->assertEquals($proposedAt, substr(\payment\Payment::model()->whereId($eSuggestion['reference'])->getValue('paidAt'), 0, 10), $label.' : le règlement garde sa date vraie');

		$eRegister = RegisterLib::getById($eRegister['id']);
		RegisterLib::computeBalanceForDate($eRegister, $late['close']);

		$this->assertEquals($balanceClosed, $eRegister['balance'], $label.' : le solde arrêté ne bouge pas');
		$this->assertEquals(0, Cash::model()->whereRegister($eRegister)->whereSource('!=', Cash::INITIAL)->where('date', '<=', $late['close'])->count(), $label.' : rien ne s\'écrit dans la période arrêtée');

	}

	/**
	 * Un marché du samedi garni d'un article à 12 €, un service pris le matin, une vente reçue à 10 h 42, le cahier
	 * arrêté, puis la vente tardive reçue après l'arrêt, d'après `$late`. Rend le marché, la vente de 10 h 42 et la
	 * vente tardive.
	 */
	protected function createMarketWithLateSale(Register $eRegister, \payment\Method $eMethod, string $label, array $late): array {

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

		$key = sprintf('%08x-0000-4000-8000-000000000000', ++$this->device);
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

		$eSaleFirst = $this->send($eSaleMarket, $eItemMarket, $eMethod, $key, $secret, 1, self::MARKET_DAY.' 10:42:00', $label);

		$this->setClock($late['arrival'].' 09:00:00');

		RegisterLib::close($eRegister, $late['close']);

		$this->setClock($late['arrival'].' 10:00:00');

		$eSaleLate = $this->send(\selling\SaleLib::getById($eSaleMarket['id']), $eItemMarket, $eMethod, $key, $secret, 2, $late['soldAt'], $label);

		return [$eSaleMarket, $eSaleFirst, $eSaleLate];

	}

	/**
	 * La vente de 10 h 42 rapprochée seule en banque, ce qui éclate le marché pour son mode. Le produit ne rapproche
	 * une vente de caisse qu'une fois son marché clos, d'où l'appel après `MarketLib::close()`.
	 */
	protected function reconciliate(\selling\Sale $eSale, \payment\Method $eMethod, string $label): void {

		$ePayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSale)
			->get();

		if($this->reconciliateSalePayment($ePayment, $label.', la vente de 10 h 42')->empty()) {
			return;
		}

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit(\selling\SaleLib::getById($eSale['marketParent']['id']), $eMethod), $label.' : le marché est éclaté pour son mode');

	}

	/** Une vente de 12 € envoyée entière et scellée, comme l'appareil l'envoie, réglée par `$eMethod`. */
	protected function send(\selling\Sale $eSaleMarket, \selling\Item $eItemMarket, \payment\Method $eMethod, string $key, string $secret, int $sequence, string $soldAt, string $label): \selling\Sale {

		$input = [
			'key' => $key,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => $soldAt,
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $eItemMarket['id'],
				'locked' => \selling\Item::PRICE,
				'number' => 10000,
				'unitPrice' => 120000,
				'unitPriceInitial' => NULL,
				'price' => 1200,
				'packaging' => NULL,
			]],
			'payments' => [[
				'method' => $eMethod['id'],
				'amount' => 1200,
			]],
		];

		$input['marketSeal'] = \selling\MarketDeviceLib::seal($secret, [
			'market' => $eSaleMarket['id'],
			'sequence' => $sequence,
			'chainHash' => NULL,
		] + $input);

		$fw = new \FailWatch();

		$eSale = \selling\MarketLib::createFromMarket($eSaleMarket, $input, \user\ConnectionLib::getOnline());

		$this->assertTrue($fw->ok() and $eSale->exists(), $label.' : la vente '.$sequence.' est reçue : '.json_encode($fw->get()));

		return $eSale;

	}

	protected function getPaidAt(\selling\Sale $eSale): array {

		return array_map(fn(string $paidAt) => substr($paidAt, 0, 10), \payment\Payment::model()
			->whereSale($eSale)
			->getColumn('paidAt'));

	}

	/** La suggestion du règlement de `$eSale`, le groupé du marché ou celui d'une vente de caisse. */
	protected function getSuggestion(Register $eRegister, \selling\Sale $eSale): \payment\Payment {

		$cSuggestion = SuggestionLib::getForSale($eRegister, self::REGISTER_START, $eRegister['closedAt'])
			->find(fn(\payment\Payment $ePayment) => $ePayment['sale']->is($eSale));

		return $cSuggestion->empty() ? new \payment\Payment() : $cSuggestion->first();

	}

}
?>
