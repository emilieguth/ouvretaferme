<?php
namespace selling;

/**
 * GET market/{id}/stats (commercialisation/selling/api/Market_0_1beta.a.php) : les chiffres de la page des ventes de la
 * caisse, sur un marché ouvert, où les règlements par mode se calculent sur les ventes payées, puis clos, où ce sont ceux
 * que la clôture a enregistrés.
 *
 * Lancement : dev/test package=selling file=MarketStatsApi
 */
class MarketStatsApiTest extends MarketMobileFixtureTest {

	const KEY = '6b2d9f4e-1a7c-4e3b-8d5f-9c2a6e1b4d70';

	/** Deux moyens de règlement de caisse, pour une vente qui se règle en deux modes. */
	private function getMethods(): ?array {

		$cMethod = \payment\MethodLib::getForMarketDevice($this->eStructure)->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] !== \payment\MethodLib::WALLET);

		if($this->assertDecorPresent($cMethod->count() >= 2, 'la structure a deux moyens de règlement de caisse hors cagnotte') === FALSE) {
			return NULL;
		}

		return [$cMethod->first(), $cMethod->offsetGet($cMethod->getIds()[1])];

	}

	/**
	 * Un marché ouvert où un poste a encaissé trois ventes de 3 € : deux par le premier moyen de la caisse, la troisième
	 * pour 1 € par le premier et 2 € par le second.
	 */
	private function createMarketWithSales(\payment\Method $eMethodFirst, \payment\Method $eMethodSecond): Sale {

		$eSaleMarket = $this->createMarketWithDevice(self::KEY);

		foreach([1, 2] as $sequence) {
			$this->sendFromDevice($eSaleMarket, [
				'key' => self::KEY,
				'pending' => 0,
				'marketSequence' => $sequence,
				'marketChainHash' => NULL,
				'soldAt' => \Clock::date().' 09:30:00',
			]);
		}

		$this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 3,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:40:00',
			'payments' => [
				['method' => $eMethodFirst['id'], 'amount' => 100],
				['method' => $eMethodSecond['id'], 'amount' => 200],
			],
		]);

		return $eSaleMarket;

	}

	private function getStats(Sale $eSaleMarket): array {
		return $this->callApi('GET', 'market/{id}/stats', get: ['id' => $eSaleMarket['id']]);
	}

	/** Les règlements par mode, indexés par moyen, sans l'ordre de la collection. */
	private function indexMethods(array $response): array {
		return array_column($response['body']['methods'] ?? [], NULL, 'method');
	}

	/** Ce que les deux états du marché rendent pareil : ses trois ventes, leur montant et leurs modes. */
	private function assertStats(array $response, \payment\Method $eMethodFirst, \payment\Method $eMethodSecond, string $state): void {

		$this->assertEquals(200, $response['status'], $state.' : '.json_encode($response['body']));
		$this->assertEquals(['sales', 'priceIncludingVat', 'averageBasket', 'hours', 'methods'], array_keys($response['body']), $state.' : les cinq chiffres');
		$this->assertEquals([3, 9.0, 3.0], [$response['body']['sales'], $response['body']['priceIncludingVat'], $response['body']['averageBasket']], $state.' : trois ventes de 3 €');

		$this->assertEquals(3, array_sum(array_column($response['body']['hours'], 'sales')), $state.' : les trois ventes se répartissent par heure');
		$this->assertEquals(9.0, round(array_sum(array_column($response['body']['hours'], 'turnover')), 2), $state.' : avec leur montant');
		$this->assertTrue(array_is_list($response['body']['hours']), $state.' : en liste');

		$methods = $this->indexMethods($response);

		$this->assertEquals(2, count($methods), $state.' : deux modes');
		$this->assertEquals(['method' => $eMethodFirst['id'], 'methodName' => $eMethodFirst['name'], 'sales' => 3, 'amountIncludingVat' => 7.0], $methods[$eMethodFirst['id']], $state.' : la vente en deux modes compte dans le premier');
		$this->assertEquals(['method' => $eMethodSecond['id'], 'methodName' => $eMethodSecond['name'], 'sales' => 1, 'amountIncludingVat' => 2.0], $methods[$eMethodSecond['id']], $state.' : et dans le second');

	}

	public function testTheOpenMarketCalculatesFromItsSales(): void {

		$methods = $this->getMethods();

		if($methods === NULL) {
			return;
		}

		[$eMethodFirst, $eMethodSecond] = $methods;

		$eSaleMarket = $this->createMarketWithSales($eMethodFirst, $eMethodSecond);

		$this->assertStats($this->getStats($eSaleMarket), $eMethodFirst, $eMethodSecond, 'marché ouvert');

		$this->assertFalse(SaleLib::getById($eSaleMarket['id'])['closed'], 'le marché n\'est pas clos');

	}

	/** Clos, le marché rend les règlements que la clôture a enregistrés, et non plus un calcul. */
	public function testTheClosedMarketReadsWhatTheClosingRecorded(): void {

		$methods = $this->getMethods();

		if($methods === NULL) {
			return;
		}

		[$eMethodFirst, $eMethodSecond] = $methods;

		$eSaleMarket = $this->createMarketWithSales($eMethodFirst, $eMethodSecond);

		$this->assertEquals(200, $this->closeFromApi($eSaleMarket)['status'], 'le marché se clôt');

		$eSaleMarketClosed = SaleLib::getById($eSaleMarket['id']);

		$this->assertTrue($eSaleMarketClosed['closed'], 'le marché est clos');
		$this->assertEquals(2, $eSaleMarketClosed['cPayment']->count(), 'sa clôture a enregistré un règlement par mode');

		$this->assertStats($this->getStats($eSaleMarket), $eMethodFirst, $eMethodSecond, 'marché clos');

		// Le règlement enregistré change, la route le suit : elle ne recalcule pas sur les ventes
		$ePaymentRecorded = $eSaleMarketClosed['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['method']->is($eMethodSecond), limit: 1);

		// Sans build() : le règlement enregistré d'un marché clos ne s'écrit par aucun formulaire, et le test ne vérifie
		// que la source de la lecture
		\payment\Payment::model()->update($ePaymentRecorded, ['amountIncludingVat' => 2.5]);

		$this->assertEquals(2.5, $this->indexMethods($this->getStats($eSaleMarket))[$eMethodSecond['id']]['amountIncludingVat'], 'le montant est celui que la clôture a enregistré');

	}

	public function testAMarketWithoutSale(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$response = $this->getStats($eSaleMarket);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([0, NULL, [], []], [$response['body']['sales'], $response['body']['averageBasket'], $response['body']['hours'], $response['body']['methods']], 'aucune vente, aucune heure, aucun mode');

	}

	/** Le refus de la caisse mobile, et la même demande acceptée ensuite, pour que le refus juge le droit. */
	public function testRefusedWithoutTheSellingRight(): void {

		$eSaleMarket = $this->createMarketWithDevice(self::KEY);

		$eUser = $this->getDecorUser(self::SELLER);

		$this->assertRefused('user_not_allowed', 403, $this->callAs($eUser, 'GET', 'market/{id}/stats', ['id' => $eSaleMarket['id']]), 'sans la gestion des ventes, le membre ne lit pas les chiffres');

		$this->getSeller(self::SELLER);

		$this->assertEquals(200, $this->callAs($eUser, 'GET', 'market/{id}/stats', ['id' => $eSaleMarket['id']])['status'], 'avec elle, il les lit');

	}

	public function testTheMarketOfAnotherStructureIsUnknown(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		if($this->assertDecorPresent($eStructureForeign->notEmpty(), 'le décor porte la structure '.\structure\FixtureLib::F2.', autre que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eSaleMarketForeign = $this->createMarketForeign($eStructureForeign, self::KEY);

		$this->assertRefused('not_found', 404, $this->getStats($eSaleMarketForeign), 'le marché d\'une autre structure ne se lit pas');

	}

}
?>
