<?php
namespace selling;

/**
 * Les valeurs du ticket imprimé sur l'appareil sans réseau (chantier caisse, lot L5b) : les lignes, la TVA par taux, le
 * hors taxe et le TTC que `SellingMarketDeviceTicket.getValues()` tire de la vente scellée sont ceux que le serveur
 * écrit en recevant cette vente. Le ticket est remis au client : c'est un texte-contrat, que l'écran ne permet pas de
 * vérifier au centime.
 *
 * Les ventes se construisent sous node par le vrai `marketDeviceDraft.js` et le vrai `marketCalculation.js`, sur
 * les données d'écran de `MarketDeviceLib::getScreen()`, comme dans `MarketDeviceScreen`, puis partent par
 * `MarketLib::createFromMarket()`. Aucune assertion ne porte sur le gabarit, qui est de l'écran.
 *
 * Lancement : dev/test package=selling file=MarketDeviceTicketScreen
 */
class MarketDeviceTicketScreenTest extends MarketDeviceFixtureTest {

	const TICKET = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceTicket.js';
	const DRAFT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js';
	const CALCULATION = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketCalculation.js';

	const KEY = '2b8e5d14-7a3c-4f96-8d01-6c9e3a5f2b78';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Le marché ouvert, l'appareil en service et l'arrondi de caisse permis, avec trois articles : `simple` à 3 € et
	 * 5,5 %, `bareme` à 3 € le kg qui passe à 2,50 € dès 5 kg, et `fixe` à 4,15 € et 20 %, non remisable.
	 *
	 * @return array{Sale, array<string, Item>}
	 */
	protected function openMarket(): array {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$articles = [
			'simple' => $this->createItemParent($eSaleMarket, 'Article simple', 5.5, TRUE, 3.0),
			'bareme' => $this->createItemParent($eSaleMarket, 'Article au barème', 5.5, TRUE, 3.0, ['privatePrice' => 3.0, 'privatePriceSteps' => [['from' => 5, 'price' => 2.5]]]),
			'fixe' => $this->createItemParent($eSaleMarket, 'Article non remisable', 20.0, FALSE, 4.15),
		];

		return [SaleLib::getById($eSaleMarket['id']), $articles];

	}

	/** Les données de l'écran, préparées comme la page de la caisse les prépare. */
	protected function getScreen(Sale $eSaleMarket): array {

		$eSaleTemplate = MarketDeviceLib::getSaleTemplate($eSaleMarket);

		$cItemMarket = ItemLib::getBySaleForMarketDisplay($eSaleMarket);
		GridLib::applyPriceStepsByCustomer($cItemMarket, $eSaleTemplate['customer'], $eSaleTemplate['type']);

		$cMethod = \payment\MethodLib::getForMarket($eSaleMarket['structure'], $eSaleTemplate['customer']);

		return MarketDeviceLib::getScreen($eSaleMarket, $cItemMarket, $cMethod, \payment\TerminalLib::getReaders($eSaleMarket['structure']));

	}

	/**
	 * Une vente simple, une pesée, une remise, deux taux et l'arrondi de caisse : le ticket de l'appareil porte les
	 * lignes, la TVA par taux, le hors taxe et le TTC de la vente que le serveur écrit.
	 */
	public function testTicketValuesAreThoseOfTheReceivedSale(): void {

		[$eSaleMarket, $articles] = $this->openMarket();

		$screen = $this->getScreen($eSaleMarket);

		$cMethodDevice = \payment\MethodLib::getForMarketDevice($this->eStructure);
		$methods = array_values(array_intersect($screen['methods'], $cMethodDevice->getIds()));

		if($this->assertDecorPresent(count($methods) >= 1, 'la caisse propose un moyen qu\'un appareil peut envoyer') === FALSE) {
			return;
		}

		$screen['method'] = $methods[0];

		$simple = $articles['simple']['id'];
		$bareme = $articles['bareme']['id'];
		$fixe = $articles['fixe']['id'];

		$line = fn(int $parent, string $number, string $unitPrice): array => ['action' => 'line', 'parent' => $parent, 'locked' => Item::PRICE, 'number' => $number, 'unitPrice' => $unitPrice, 'unitPriceDiscount' => NULL, 'price' => NULL, 'packaging' => NULL];
		$step = fn(int $parent): array => ['action' => 'step', 'parent' => $parent, 'delta' => 1];

		$cases = [
			'vente simple' => [$step($simple), $step($simple)],
			'pesée' => [$line($bareme, '1.234', '3')],
			'remise' => [$line($simple, '2', '3.33'), $line($fixe, '1', '4.15'), ['action' => 'discount', 'discountPercent' => '10', 'discountValue' => NULL]],
			'deux taux' => [$line($simple, '3', '3'), $line($fixe, '2', '4.15')],
			'arrondi de caisse' => [$line($simple, '1', '12.37'), $line($fixe, '1', '4.15'), ['action' => 'round']],
		];

		$built = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const Draft = context.SellingMarketDeviceDraft;
			const results = {};

			Object.entries(input.cases).forEach(([name, gestures], index) => {

				let draft = Draft.create({structure: 1, market: 2, user: 3}, 7, "2026-10-23 10:00:00");

				for(const gesture of gestures) {

					const applied = Draft.apply(draft, gesture, input.screen);

					if(applied.refused !== undefined) {
						results[name] = {refused: applied.refused};
						return;
					}

					draft = applied.draft;

				}

				const prepared = Draft.prepare(draft, input.screen);
				const content = {discountPercent: draft.discountPercent, discountValue: draft.discountValue, round: draft.round, items: prepared.items, payments: prepared.payments};
				const sale = {sequence: index + 1, sale: {...content, soldAt: "2026-10-23 10:00:00"}};

				results[name] = {refused: null, content: content, values: SellingMarketDeviceTicket.getValues(sale, input.screen, 41)};

			});

			emit(results);
		', json_encode(['screen' => $screen, 'cases' => $cases], JSON_THROW_ON_ERROR), module: self::TICKET, class: 'SellingMarketDeviceTicket', setup: '
			vm.runInContext(readFileSync('.json_encode(self::CALCULATION).', "utf8") + ";globalThis.SellingMarketCalculation = SellingMarketCalculation;", context);
			vm.runInContext(readFileSync('.json_encode(self::DRAFT).', "utf8") + ";globalThis.SellingMarketDeviceDraft = SellingMarketDeviceDraft;", context);
		');

		$sequence = 0;
		$chainHash = NULL;

		foreach($cases as $name => $gestures) {

			$result = $built[$name];

			if($this->assertEquals(NULL, $result['refused'], $name.' : l\'écran construit la vente') === FALSE) {
				continue;
			}

			$sequence++;
			$chainHash = MarketDeviceLib::chain($chainHash, $sequence);

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, [
				'key' => self::KEY,
				'pending' => 0,
				'marketSequence' => $sequence,
				'marketChainHash' => $chainHash,
				'soldAt' => \Clock::date().' 10:00:00',
			] + $result['content']);

			$this->assertTrue($fw->ok(), $name.' : '.json_encode($fw->get()));

			if($this->assertTrue($eSale->exists(), $name.' : le serveur écrit la vente, sans la mettre de côté') === FALSE) {
				continue;
			}

			$eSaleWritten = Sale::model()
				->select(['priceExcludingVat', 'priceIncludingVat', 'vatByRate'])
				->whereId($eSale)
				->get();

			$cItem = Item::model()
				->select(['parent', 'number', 'unitPrice', 'price'])
				->whereSale($eSale)
				->sort(['id' => SORT_ASC])
				->getCollection();

			$values = $result['values'];

			$this->assertEquals([41, $sequence, '2026-10-23 10:00:00'], [$values['poste'], $values['sequence'], $values['soldAt']], $name.' : le poste, le numéro et l\'heure de l\'appareil');

			$this->assertEquals($cItem->makeArray(fn(Item $eItem) => [
				'parent' => $eItem['parent']['id'],
				'number' => (int)round($eItem['number'] * 10000),
				'unitPrice' => (int)round($eItem['unitPrice'] * 10000),
				'price' => (int)round($eItem['price'] * 100),
			]), $values['items'], $name.' : les lignes écrites');

			$this->assertEquals(array_map(fn(array $vatByRate): array => [
				'rate' => (float)$vatByRate['vatRate'],
				'amount' => (int)round($vatByRate['vat'] * 100),
			], $eSaleWritten['vatByRate']), array_map(fn(array $vat): array => ['rate' => (float)$vat['rate'], 'amount' => $vat['amount']], $values['vat']), $name.' : la TVA par taux');

			$this->assertEquals((int)round($eSaleWritten['priceExcludingVat'] * 100), $values['excludingVat'], $name.' : le hors taxe');
			$this->assertEquals((int)round($eSaleWritten['priceIncludingVat'] * 100), $values['includingVat'], $name.' : le TTC');

		}

	}

}
?>
