<?php
namespace selling;

/**
 * Corriger une vente de caisse depuis le poste (chantier caisse, lot corriger) : l'appareil envoie un avoir scellé,
 * vente négative numérotée de sa file, qui porte `corrects` et désigne l'origine par son numéro et son sceau. Le
 * serveur juge l'avoir sous le verrou de l'origine, et n'y reconnait que l'exact opposé de ce que l'origine porte.
 * L'origine reste intacte, `duplicateOf` est le seul lien.
 *
 * L'ordre des verrous, qui ne se voit pas dans un seul processus, est éprouvé dans `MarketDeviceCorrectLock`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceCorrect
 */
class MarketDeviceCorrectTest extends MarketDeviceCorrectFixtureTest {

	protected function getFailNames(\FailWatch $fw): array {
		return array_column($fw->get(), 1);
	}

	/** Reçu : l'avoir est livré, payé, négatif, signé, et désigne son origine. */
	protected function assertReceived(Sale $eSaleMarket, Sale $eSale, int $total, string $case): Sale {

		$this->assertTrue($eSale->notEmpty() and $eSale->exists(), $case.' : un avoir est créé');

		$eSale = SaleLib::getById($eSale['id']);

		$this->assertEquals(Sale::DELIVERED, $eSale['preparationStatus'], $case.' : livré');
		$this->assertEquals(Sale::PAID, $eSale['paymentStatus'], $case.' : payé');
		$this->assertEquals($total, (int)round($eSale['priceIncludingVat'] * 100), $case.' : son total');

		$this->assertSaleSignature($eSale, $case);

		return $eSale;

	}

	/** Mis de côté sous `$reason`, sans vente créée ni marché touché. */
	protected function assertSetAside(Sale $eSaleMarket, Sale $eSale, string $reason, string $case): void {

		$before = $this->getMarketTotal($eSaleMarket);

		$this->assertTrue($eSale->exists() === FALSE and isset($eSale['eMarketDeviceSetAside']), $case.' : mis de côté');
		$this->assertEquals($reason, $eSale['eMarketDeviceSetAside']['reason'], $case.' : le motif');
		$this->assertEquals($before, $this->getMarketTotal($eSaleMarket), $case.' : le marché ne bouge pas');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure), $case.' : mise de côté signée');

	}

	protected function assertSaleSignature(Sale $eSale, string $case): void {

		ob_start();
		SaleLib::controlSignatures($this->eStructure, $eSale);
		$output = ob_get_clean();

		$this->assertFalse(str_contains($output, '*'), $case.' : la signature de la vente se recalcule : '.$output);

	}

	protected function getMarketTotal(Sale $eSaleMarket): int {

		return (int)round(Sale::model()
			->whereId($eSaleMarket)
			->getValue('priceIncludingVat') * 100);

	}

	protected function getSale(Sale $eSale): array {

		$eSaleRead = Sale::model()
			->select(['preparationStatus', 'paymentStatus', 'priceIncludingVat', 'marketSeal', 'closed', 'duplicateOf'])
			->whereId($eSale)
			->get();

		return $eSaleRead->extracts(['preparationStatus', 'paymentStatus', 'priceIncludingVat', 'marketSeal', 'closed']) + [
			'duplicateOf' => $eSaleRead['duplicateOf']['id'] ?? NULL,
		];

	}

	public function testMirrorIsReceivedAndLinkedToItsOrigin(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$before = $this->getSale($eSale);

		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket), 'la vente compte');

		$fw = new \FailWatch();

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avoir');

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id'], 'le seul lien est posé');
		$this->assertEquals(2, $eSaleCredit['marketSequence'], 'avec son propre numéro');
		$this->assertEquals($before, $this->getSale($eSale), 'l\'origine reste intacte');
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'le marché revient à zéro');

		$this->assertEquals(2, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'le poste avance');

		$eSaleReplayed = $this->send($eSaleMarket, $this->getCorrection($eSale, 2));

		$this->assertEquals($eSaleCredit['id'], $eSaleReplayed['id'], 'le renvoi rend le même avoir');
		$this->assertTrue($eSaleReplayed['replayed'], 'sous le drapeau du renvoi');
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'sans rien compter deux fois');

	}

	/**
	 * L'avoir que l'appareil construit (`SellingMarketDeviceDraft.getCorrection()`) depuis ce que la page de la vente lui
	 * donne (`applyReplace()`) est l'exact opposé que le serveur reconnait, et la ligne de la vente neuve repart des
	 * valeurs de l'origine. Les noms de l'avoir viennent du module, aucun n'est recopié ici.
	 */
	public function testDeviceBuiltCorrectionIsAccepted(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$this->applyDisplay($eSale);

		$this->assertTrue($eSale['marketCorrectShown'], 'un écran qui tient un poste le propose');
		$this->assertTrue(is_array($eSale['marketCorrect']), 'la vente se corrige');
		$this->assertFalse($eSale['marketCorrected'], 'elle n\'est pas encore annulée');

		$correction = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			emit(SellingMarketDeviceDraft.getCorrection(input.origin));
		', json_encode(['origin' => $eSale['marketCorrect']], JSON_THROW_ON_ERROR), module: LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceDraft.js', class: 'SellingMarketDeviceDraft');

		$input = $correction + $this->getCorrection($eSale, 2);

		$fw = new \FailWatch();

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $input), -300, 'avoir construit par le module');

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id']);

		$this->applyDisplay($eSale);

		$this->assertTrue($eSale['marketCorrected'], 'l\'origine se montre annulée');
		$this->assertTrue($eSale['marketCreditNote'], 'et ferme son ticket');
		$this->assertTrue($eSale['marketCorrect'] === NULL, 'une seule fois');
		$this->assertFalse($eSale['marketReplace'], 'et le remplacement de ses modes');

		$this->applyDisplay($eSaleCredit);

		$this->assertFalse($eSaleCredit['marketCorrectShown'], 'un avoir ne se corrige pas');

	}

	/** La vente telle que la page de la caisse la prépare, sur un écran qui tient un poste. */
	protected function applyDisplay(Sale &$eSale): void {

		$eSale = Sale::model()
			->select(Sale::getSelection() + ['cPayment' => \payment\PaymentTransactionLib::delegateBySale()])
			->whereId($eSale['id'])
			->get();

		MarketLib::applyReplace($eSale, TRUE);

	}

	/**
	 * Le poste admet une ligne offerte : son miroir refusé laisserait l'origine et la neuve comptées, argent rendu. Un
	 * montant à 0 n'est d'aucun côté, y compris dans le zéro négatif que `getContentItem()` pourrait rendre.
	 */
	public function testFreeLineIsMirrored(): void {

		[$eSaleMarket] = $this->openMarket();

		$eItemFree = $this->createItemParent($eSaleMarket, 'Offert', 5.5, TRUE, 0.0);
		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$eSale = $this->receive($eSaleMarket, 1, [
			'discountPercent' => 10,
			'items' => [
				[
					'parent' => $eItemParent['id'],
					'locked' => Item::PRICE,
					'number' => 50000,
					'unitPrice' => 30000,
					'unitPriceInitial' => NULL,
					'price' => 1500,
					'packaging' => NULL,
				],
				[
					'parent' => $eItemFree['id'],
					'locked' => Item::PRICE,
					'number' => 10000,
					'unitPrice' => 0,
					'unitPriceInitial' => NULL,
					'price' => 0,
					'packaging' => NULL,
				],
			],
			'payments' => [[
				'method' => $this->getMethod()['id'],
				'amount' => 1350,
			]],
		]);

		$this->assertEquals(1350, (int)round($eSale['priceIncludingVat'] * 100), 'origine remisée de 10 %');

		$correction = $this->getCorrection($eSale, 2);

		$this->assertEquals(0, $correction['items'][1]['price'], 'la ligne offerte se mire à 0');

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $correction), -1350, 'ligne offerte et pourcentage');

		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id']);
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

		$this->assertSaleSignature($eSale, 'origine');

	}

	/** Une quantité nulle et un prix unitaire positif : la seule forme de zéro que le poste écrit sur `number`. */
	public function testFreeLineByNumberIsMirrored(): void {

		[$eSaleMarket] = $this->openMarket();

		$eItemFree = $this->createItemParent($eSaleMarket, 'Vide', 5.5, TRUE, 2.0);
		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$eSale = $this->receive($eSaleMarket, 1, [
			'items' => [
				[
					'parent' => $eItemParent['id'],
					'locked' => Item::PRICE,
					'number' => 10000,
					'unitPrice' => 30000,
					'unitPriceInitial' => NULL,
					'price' => 300,
					'packaging' => NULL,
				],
				[
					'parent' => $eItemFree['id'],
					'locked' => Item::PRICE,
					'number' => 0,
					'unitPrice' => 20000,
					'unitPriceInitial' => NULL,
					'price' => 0,
					'packaging' => NULL,
				],
			],
		]);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'quantité nulle');

	}

	/**
	 * Une ligne à prix unitaire négatif, une consigne reprise, se mire comme les autres : quantité et montant
	 * inversés, prix unitaire gardé, donc un montant positif dans l'avoir. C'est la vente relevée en production le
	 * 2026-11-18, une bouteille à 2,45 € et sa consigne à -0,15 €, deux fois, en espèces.
	 */
	public function testNegativeUnitPriceLineIsMirrored(): void {

		[$eSaleMarket] = $this->openMarket();

		$eItemBottle = $this->createItemParent($eSaleMarket, 'Bouteille', 5.5, TRUE, 2.45);
		$eItemDeposit = $this->createItemParent($eSaleMarket, 'Consigne', 20.0, FALSE, -0.15);

		$eSale = $this->receive($eSaleMarket, 1, [
			'items' => [
				['parent' => $eItemBottle['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => 24500, 'unitPriceInitial' => NULL, 'price' => 490, 'packaging' => NULL],
				['parent' => $eItemDeposit['id'], 'locked' => Item::PRICE, 'number' => 20000, 'unitPrice' => -1500, 'unitPriceInitial' => NULL, 'price' => -30, 'packaging' => NULL],
			],
			'payments' => [['method' => $this->getMethod()['id'], 'amount' => 460]],
		]);

		$this->assertEquals(460, (int)round($eSale['priceIncludingVat'] * 100), 'la vente compte la consigne');

		$correction = $this->getCorrection($eSale, 2);

		$this->assertEquals([-20000, -1500, 30], [$correction['items'][1]['number'], $correction['items'][1]['unitPrice'], $correction['items'][1]['price']], 'la consigne se mire en montant positif');

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $correction), -460, 'consigne');

		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id']);
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'le marché revient à zéro');

	}

	public function testTwoPaymentsAreMirrored(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1, [
			'payments' => [
				['method' => $this->getMethodByFqn(\payment\MethodLib::CASH)['id'], 'amount' => 100],
				['method' => $this->getMethodByFqn(\payment\MethodLib::CHECK)['id'], 'amount' => 200],
			],
		]);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'deux règlements');

		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

	}

	public function testCustomerIsKept(): void {

		[$eSaleMarket] = $this->openMarket();

		$eCustomer = $this->createCustomerIndividual();

		$eSale = $this->receive($eSaleMarket, 1, ['customer' => $eCustomer['id']]);

		$this->assertEquals($eCustomer['id'], $eSale['customer']['id'], 'le client est sur l\'origine');

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avec son client');

		$this->assertEquals($eCustomer['id'], $eSaleCredit['customer']['id'], 'et sur l\'avoir');

		$eCustomerOther = $this->createCustomerIndividual();

		$eSaleSecond = $this->receive($eSaleMarket, 3, ['customer' => $eCustomer['id']]);

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleSecond, 4, ['customer' => $eCustomerOther['id']])), MarketDeviceSetAside::CORRECTION_REFUSED, 'autre client');

		$correction = $this->getCorrection($eSaleSecond, 5);
		unset($correction['customer']);

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $correction), MarketDeviceSetAside::CORRECTION_REFUSED, 'sans client');

	}

	/** Hors de la session de l'appareil, l'API comprise, `corrects` lève comme `canceled`. */
	public function testCorrectsIsRefusedOutsideTheDeviceSession(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$fw = new \FailWatch();

		$eSaleCredit = $this->sendFromDevice($eSaleMarket, $this->getCorrection($eSale, 2));

		$this->assertTrue($eSaleCredit->empty(), 'rien n\'est créé');
		$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), 'le refus est posé');
		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'rien n\'est mis de côté');

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getCorrection($eSale, 2)));

		$this->assertTrue($response['status'] >= 400 and $response['status'] < 500, 'l\'API refuse : '.json_encode($response['body']));
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket));

	}

	public function testCorrectsFormIsRefused(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$seal = $eSale['marketSeal'];

		$cases = [
			'sans numéro' => ['seal' => $seal],
			'sans sceau' => ['sequence' => 1],
			'numéro en chaîne' => ['sequence' => '1', 'seal' => $seal],
			'numéro nul' => ['sequence' => 0, 'seal' => $seal],
			'sceau trop court' => ['sequence' => 1, 'seal' => 'abc'],
			'sceau en majuscules' => ['sequence' => 1, 'seal' => strtoupper($seal)],
			'clé en trop' => ['sequence' => 1, 'seal' => $seal, 'autre' => 1],
			'nul' => NULL,
			'une liste' => [1, $seal],
			'en texte' => 'origine',
		];

		foreach($cases as $case => $corrects) {

			$fw = new \FailWatch();

			// Un sceau posé d'avance : une forme que le serveur refuse ne se scelle pas, et le refus précède le sceau
			$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['corrects' => $corrects, 'marketSeal' => str_repeat('0', 64)]));

			$this->assertTrue($eSaleCredit->empty(), $case.' : rien n\'est créé');
			$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), $case.' : le refus est posé');

		}

		$fw = new \FailWatch();

		$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['canceled' => TRUE]));

		$this->assertTrue($eSaleCredit->empty(), 'annulée : rien n\'est créé');
		$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), 'annulée : le refus est posé');

		$fw = new \FailWatch();

		$correction = $this->getCorrection($eSale, 2);
		$correction['payments'][0]['checkout'] = 12;

		$eSaleCredit = $this->send($eSaleMarket, $correction);

		$this->assertTrue($eSaleCredit->empty(), 'avec une carte : rien n\'est créé');
		$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), 'avec une carte : le refus est posé');

	}

	public function testCanonicalCarriesCorrects(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$input = $this->seal($eSaleMarket, $this->getCorrection($eSale, 2));

		$content = [
			'market' => $eSaleMarket['id'],
			'sequence' => 2,
			'chainHash' => NULL,
		] + $input;

		$canonical = json_decode(MarketDeviceLib::getCanonical($content), TRUE);

		$this->assertEquals(['market', 'key', 'sequence', 'chainHash', 'soldAt', 'discountPercent', 'discountValue', 'round', 'corrects', 'items', 'payments'], array_keys($canonical), 'la clé suit `canceled` dans l\'ordre scellé');
		$this->assertEquals(['sequence', 'seal'], array_keys($canonical['corrects']));

		$this->assertTrue(MarketDeviceLib::isCanonical($canonical), 'la forme est canonique');

		$cases = [
			'sans sceau' => ['sequence' => 1],
			'numéro nul' => ['sequence' => 0, 'seal' => $eSale['marketSeal']],
			'nul' => NULL,
		];

		foreach($cases as $case => $corrects) {
			$this->assertFalse(MarketDeviceLib::isCanonical(['corrects' => $corrects] + $canonical), $case);
		}

		$this->assertFalse(MarketDeviceLib::isCanonical(['canceled' => TRUE] + $canonical), 'une correction n\'est pas annulée');

		$withCard = $canonical;
		$withCard['payments'][0]['checkout'] = 12;

		$this->assertFalse(MarketDeviceLib::isCanonical($withCard), 'une correction ne porte pas de carte');

		$without = $canonical;
		unset($without['corrects']);

		$this->assertTrue(str_contains(MarketDeviceLib::getCanonical($without), 'corrects') === FALSE, 'une vente ordinaire garde ses octets');

	}

	/**
	 * Le classement : les quantités et les règlements d'une correction sont négatifs, ceux d'une vente ordinaire jamais.
	 * Le motif est `MISMATCH`. Un prix unitaire négatif n'est d'aucun côté, l'avoir qui en porte un se juge au miroir
	 * (`testFalseMirrorIsRefused()`).
	 */
	public function testSignsAreClassified(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$correction = $this->getCorrection($eSale, 2);

		$item = $correction['items'][0];

		$cases = [
			'correction positive' => [
				'items' => [['number' => 10000, 'price' => 300] + $item],
				'payments' => [['method' => $correction['payments'][0]['method'], 'amount' => 300]],
			],
			'correction à total nul' => [
				'items' => [['number' => 0, 'price' => 0] + $item],
				'payments' => [['method' => $correction['payments'][0]['method'], 'amount' => 0]],
			],
			'règlement positif sous un total négatif' => [
				'items' => [['number' => -10000, 'price' => -300] + $item],
				'payments' => [
					['method' => $this->getMethodByFqn(\payment\MethodLib::CASH)['id'], 'amount' => -500],
					['method' => $this->getMethodByFqn(\payment\MethodLib::CHECK)['id'], 'amount' => 200],
				],
			],
		];

		$sequence = 2;

		foreach($cases as $case => $more) {

			$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, $sequence, $more)), MarketDeviceSetAside::MISMATCH, $case);

			$sequence++;

		}

		$cases = [
			'moins par moins sans corrects' => [
				'items' => [['number' => -10000, 'unitPrice' => -30000, 'price' => 300] + $item],
				'payments' => [['method' => $correction['payments'][0]['method'], 'amount' => 300]],
			],
			'ligne négative sans corrects' => [
				'items' => [['number' => -10000, 'unitPrice' => 30000, 'price' => -300] + $item],
				'payments' => [['method' => $correction['payments'][0]['method'], 'amount' => -300]],
			],
			'-12 espèces et +27 chèque sans corrects' => [
				'items' => [['number' => 50000, 'unitPrice' => 30000, 'price' => 1500] + $item],
				'payments' => [
					['method' => $this->getMethodByFqn(\payment\MethodLib::CASH)['id'], 'amount' => -1200],
					['method' => $this->getMethodByFqn(\payment\MethodLib::CHECK)['id'], 'amount' => 2700],
				],
			],
		];

		foreach($cases as $case => $more) {

			$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getInput($sequence, $more)), MarketDeviceSetAside::MISMATCH, $case);

			$sequence++;

		}

		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket), 'seule l\'origine compte');
		$this->assertEquals(Sale::DELIVERED, $this->getSale($eSale)['preparationStatus']);

	}

	/** Un miroir faux ne devient jamais une vente : mis de côté, service avancé, origine et chaine inchangées. */
	public function testFalseMirrorIsRefused(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1, ['discountPercent' => 10, 'payments' => [['method' => $this->getMethod()['id'], 'amount' => 270]]]);

		$before = $this->getSale($eSale);

		$correction = $this->getCorrection($eSale, 2);

		$item = $correction['items'][0];
		$payment = $correction['payments'][0];

		$cases = [
			'moitié seulement' => ['items' => [['number' => -5000, 'price' => -150] + $item], 'payments' => [['amount' => -135] + $payment]],
			'autre mode' => ['payments' => [['method' => $this->getMethodByFqn(\payment\MethodLib::CHECK)['id'] === $payment['method'] ? $this->getMethodByFqn(\payment\MethodLib::CASH)['id'] : $this->getMethodByFqn(\payment\MethodLib::CHECK)['id']] + $payment]],
			'autre pourcentage' => ['discountPercent' => 0],
			'autre ligne au même total' => ['items' => [['number' => -20000, 'unitPrice' => 15000] + $item]],
			'prix unitaire de signe inversé' => ['items' => [['unitPrice' => -30000, 'price' => 300] + $item]],
			'autre sceau' => ['corrects' => ['sequence' => 1, 'seal' => str_repeat('a', 64)]],
			'autre numéro' => ['corrects' => ['sequence' => 99, 'seal' => $eSale['marketSeal']]],
			'heure antérieure' => ['soldAt' => \Clock::date().' 08:59:59'],
		];

		$sequence = 2;

		foreach($cases as $case => $more) {

			$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, $sequence, $more));

			$this->assertSetAside($eSaleMarket, $eSaleCredit, MarketDeviceSetAside::CORRECTION_REFUSED, $case);
			$this->assertEquals($sequence, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), $case.' : le poste avance, 0 trou dans sa suite');

			$sequence++;

		}

		$this->assertEquals($before, $this->getSale($eSale), 'l\'origine reste intacte');
		$this->assertEquals(0, MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(), 'aucune alerte de suite');
		$this->assertEquals(270, $this->getMarketTotal($eSaleMarket));
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente en plus');

	}

	/** La ligne refusée s'écarte, et ne se reprend pas. */
	public function testRefusedLineIsDismissedOnly(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eSaleRefused = $this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['soldAt' => \Clock::date().' 08:00:00']));

		$eMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereId($eSaleRefused['eMarketDeviceSetAside'])
			->get();

		$eMarketDeviceSetAside['market'] = SaleLib::getById($eSaleMarket['id']);
		$eMarketDeviceSetAside['eSaleTaken'] = new Sale();
		$eMarketDeviceSetAside['checkoutLost'] = FALSE;

		$this->assertFalse($eMarketDeviceSetAside->acceptResume(), 'ne se reprend pas');
		$this->assertTrue($eMarketDeviceSetAside->acceptDismiss(), 's\'écarte');
		$this->assertTrue($eMarketDeviceSetAside->isCorrection(), 'sa confirmation ne propose pas de la ressaisir');
		$this->assertFalse(new MarketDeviceSetAside(['content' => []])->isCorrection(), 'une vente se ressaisit');

		$this->assertTrue(array_key_exists(MarketDeviceSetAside::CORRECTION_REFUSED, MarketDeviceSetAsideUi::p('reason')->values), 'le motif a son libellé');
		$this->assertTrue(is_string(new MarketDeviceSetAsideUi()->getResumeRefused($eMarketDeviceSetAside)), 'et son texte');

	}

	/** Remise en valeur et arrondi : un miroir ne s'écrit pas dessus, Corriger se grise, et le serveur tranche. */
	public function testDiscountValueAndRoundingAreRefused(): void {

		ConfigurationLib::updateProperty($this->eStructure, 'marketRound', TRUE);

		[$eSaleMarket] = $this->openMarket();

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$item = [
			'parent' => $eItemParent['id'],
			'locked' => Item::PRICE,
			'number' => 50000,
			'unitPrice' => 30000,
			'unitPriceInitial' => NULL,
			'price' => 1500,
			'packaging' => NULL,
		];

		$method = $this->getMethodByFqn(\payment\MethodLib::CASH)['id'];

		$eSaleValue = $this->receive($eSaleMarket, 1, [
			'discountValue' => 300,
			'items' => [$item],
			'payments' => [['method' => $method, 'amount' => 1200]],
		]);

		$this->assertFalse($eSaleValue->acceptMarketCorrect(), 'remise en valeur');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleValue, 2)), MarketDeviceSetAside::CORRECTION_REFUSED, 'remise en valeur');

		$eSaleRound = $this->receive($eSaleMarket, 3, [
			'round' => TRUE,
			'items' => [['number' => 13700, 'price' => 411] + $item],
			'payments' => [['method' => $method, 'amount' => 410]],
		]);

		$this->assertEquals(410, (int)round($eSaleRound['priceIncludingVat'] * 100), 'arrondi 4,11 à 4,10');
		$this->assertFalse($eSaleRound->acceptMarketCorrect(), 'arrondi avec écart');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleRound, 4)), MarketDeviceSetAside::CORRECTION_REFUSED, 'arrondi avec écart');

		$eSaleRoundExact = $this->receive($eSaleMarket, 5, ['round' => TRUE]);

		$this->assertTrue($eSaleRoundExact->acceptMarketCorrect(), 'arrondi sans écart');

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleRoundExact, 6)), -300, 'arrondi sans écart, avoir sans `round`');

		$eSaleExact = $this->receive($eSaleMarket, 7);

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleExact, 8, ['discountValue' => 10])), MarketDeviceSetAside::CORRECTION_REFUSED, 'avoir remisé en valeur');
		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleExact, 9, ['round' => TRUE])), MarketDeviceSetAside::CORRECTION_REFUSED, 'avoir arrondi');

	}

	public function testSecondCorrectionIsRefused(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'premier avoir');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 3)), MarketDeviceSetAside::CORRECTION_REFUSED, 'second avoir');

		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

	}

	/** Un échange de la caisse en ligne rend l'article de la vente sans être un avoir de total négatif : le poste ne la corrige plus. */
	public function testCorrectionAfterAnExchangeIsRefused(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$fw = new \FailWatch();

		$eSaleCredit = SaleLib::buildCreditNote($eSale, $this->getCreditNoteInput($eSale, 3.0));

		SaleLib::creditNote($eSaleCredit);

		$this->assertTrue($fw->ok(), 'l\'avoir de l\'article passe : '.json_encode($fw->get()));

		// Hors Lib : le total nul d'un échange, où la caisse en ligne vend sur l'avoir un autre article au prix de celui qu'il
		// rend. Le décor de ce second article demanderait un autre produit au marché, sans rien changer à ce qui est jugé
		Sale::model()->update($eSaleCredit, ['priceIncludingVat' => 0.0]);

		$this->assertFalse(SaleLib::hasCreditNote($eSale), 'l\'échange n\'est pas un avoir de total négatif');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection(SaleLib::getById($eSale['id']), 2)), MarketDeviceSetAside::CORRECTION_REFUSED, 'correction après un échange');

	}

	/**
	 * Les listes du marché barrent ensemble la vente qu'un poste a annulée et son avoir (`marketCorrectPair`, posé par
	 * `SaleLib::getByParent()`). Ni la vente neuve, ni un avoir manuel et sa vente, ni un avoir refusé, qui reste hors du
	 * marché, ne se barrent.
	 */
	public function testCorrectPairIsMarkedInTheMarket(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$eSaleNew = $this->receive($eSaleMarket, 3);
		$eSaleManual = $this->receive($eSaleMarket, 4);
		$eSaleManualCredit = $this->createCreditNote($eSaleManual);

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avoir');
		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleNew, 5, ['corrects' => ['sequence' => 3, 'seal' => str_repeat('a', 64)]])), MarketDeviceSetAside::CORRECTION_REFUSED, 'avoir refusé');

		$marks = [];

		foreach(SaleLib::getByParent($eSaleMarket, FALSE) as $eSaleListed) {
			$marks[$eSaleListed['id']] = $eSaleListed['marketCorrectPair'];
		}

		$this->assertTrue($marks[$eSale['id']], 'la vente annulée par le poste');
		$this->assertTrue($marks[$eSaleCredit['id']], 'son avoir');
		$this->assertFalse($marks[$eSaleNew['id']], 'la vente dont l\'avoir est refusé');
		$this->assertFalse($marks[$eSaleManual['id']], 'la vente d\'un avoir manuel');
		$this->assertFalse($marks[$eSaleManualCredit['id']], 'l\'avoir manuel');
		$this->assertEquals(5, count($marks), 'l\'avoir refusé n\'est pas une vente du marché');

		$ccSale = SaleLib::getByParent($eSaleMarket);
		$this->assertEquals([TRUE, TRUE], array_values($ccSale[Sale::DELIVERED]->find(fn(Sale $eSaleListed) => in_array($eSaleListed['id'], [$eSale['id'], $eSaleCredit['id']], TRUE))->makeArray(fn(Sale $eSaleListed) => $eSaleListed['marketCorrectPair'])), 'rangées par état, les mêmes marques');

	}

	/**
	 * « Annuler la vente » est la correction sans vente neuve : l'avoir seul se reçoit sous les mêmes contrôles, la vente
	 * et lui se barrent, le marché revient à zéro, et la vente suivante du poste se reçoit comme toute autre, sans que
	 * rien n'attende de vente neuve entre les deux.
	 */
	public function testReverseWithoutANewSale(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avoir seul');

		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'le marché revient à zéro');

		$eSaleNext = $this->receive($eSaleMarket, 3, ['soldAt' => \Clock::date().' 10:00:00']);

		$marks = [];

		foreach(SaleLib::getByParent($eSaleMarket, FALSE) as $eSaleListed) {
			$marks[$eSaleListed['id']] = $eSaleListed['marketCorrectPair'];
		}

		ksort($marks);

		$this->assertEquals([$eSale['id'] => TRUE, $eSaleCredit['id'] => TRUE, $eSaleNext['id'] => FALSE], $marks, 'la vente et son avoir barrés, la vente suivante non');
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket), 'la vente suivante compte');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 4)), MarketDeviceSetAside::CORRECTION_REFUSED, 'une vente annulée ne s\'annule pas deux fois');

	}

	/**
	 * Une correction scelle son avoir puis la vente neuve dans la même seconde, et la vente neuve garde l'heure où elle a
	 * été commencée : les listes du marché rangent la vente neuve, puis son avoir, puis l'origine, l'avoir étant reçu le
	 * premier. Défaut signalé : l'avoir passait au-dessus de la vente neuve.
	 */
	public function testCorrectionListsTheCreditBeforeTheNewSale(): void {

		// L'heure d'arrivée borne celles que le poste envoie (Sale::properties(), `soldAt` puis `createdAt`) : les heures
		// du cas ne tiennent que reçues après elles, quelle que soit l'heure à laquelle le test se lance
		$this->setClock(\Clock::date().' 12:00:00');

		[$eSaleMarket] = $this->openMarket();

		$at = \Clock::date().' 11:48:41';

		// L'heure de vente borne l'heure de création, et la vente neuve se paie après sa création
		$eSale = $this->receive($eSaleMarket, 1, ['createdAt' => \Clock::date().' 11:47:38', 'soldAt' => \Clock::date().' 11:47:50']);
		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['createdAt' => $at, 'soldAt' => $at])), -300, 'avoir');
		$eSaleNew = $this->receive($eSaleMarket, 3, ['createdAt' => $at, 'soldAt' => \Clock::date().' 11:49:10']);

		$this->assertEquals([$at, $at], [SaleLib::getById($eSaleCredit['id'])['createdAt'], SaleLib::getById($eSaleNew['id'])['createdAt']], 'l\'avoir et la vente neuve à la même seconde');

		$this->assertEquals(
			[$eSaleNew['id'], $eSaleCredit['id'], $eSale['id']],
			SaleLib::getByParent($eSaleMarket)[Sale::DELIVERED]->getIds(),
			'la vente neuve, son avoir, puis l\'origine'
		);

	}

	public function testManualCreditNoteBlocksTheCorrection(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eSaleCredit = $this->createCreditNote($eSale);

		$this->assertTrue($eSaleCredit->exists(), 'l\'avoir manuel existe');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), MarketDeviceSetAside::CORRECTION_REFUSED, 'avoir manuel présent');

		// Un avoir annulé n'a rien rendu : l'origine se corrige de nouveau
		// Sans le Lib : seul compte l'état d'un avoir annulé, qu'un décor pose sans en rejouer le geste, et build() n'aurait rien à y vérifier
		Sale::model()->update($eSaleCredit, ['preparationStatus' => Sale::CANCELED]);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 3)), -300, 'avoir manuel annulé');

	}

	/** Écrit sans le Lib : le décor n'éprouve pas le geste de l'avoir manuel, seulement sa présence, et build() n'y vérifierait rien. */
	protected function createCreditNote(Sale $eSale): Sale {

		$eSaleCredit = new Sale([
			'structure' => $eSale['structure'],
			'customer' => $eSale['customer'],
			'profile' => Sale::SALE_MARKET,
			'marketParent' => $eSale['marketParent'],
			'type' => $eSale['type'],
			'taxes' => $eSale['taxes'],
			'hasVat' => $eSale['hasVat'],
			'preparationStatus' => Sale::DELIVERED,
			'deliveredAt' => $eSale['deliveredAt'],
			'priceIncludingVat' => -1 * $eSale['priceIncludingVat'],
			'priceExcludingVat' => -1 * $eSale['priceExcludingVat'],
			'duplicateOf' => $eSale,
		]);

		Sale::model()->insert($eSaleCredit);

		return $eSaleCredit;

	}

	/** Un numéro réutilisé : la seconde vente sous ce numéro est mise de côté, et le sceau sépare les deux. */
	public function testReusedSequenceIsSeparatedBySeal(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$input = $this->getInput(1, ['soldAt' => \Clock::date().' 09:05:00']);

		$eSaleReused = $this->send($eSaleMarket, $input);

		$this->assertEquals(MarketDeviceSetAside::SEQUENCE_REUSED, $eSaleReused['eMarketDeviceSetAside']['reason']);

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['corrects' => ['sequence' => 1, 'seal' => $this->seal($eSaleMarket, $input)['marketSeal']]])), MarketDeviceSetAside::CORRECTION_REFUSED, 'sceau de la vente mise de côté');

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 3)), -300, 'sceau de la vente reçue');

	}

	/** Une origine mise de côté n'a pas de vente, une origine reprise n'a ni numéro ni sceau. */
	public function testOriginSetAsideOrResumedIsRefused(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$eSaleSetAside = $this->send($eSaleMarket, $input);

		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $eSaleSetAside['eMarketDeviceSetAside']['reason']);

		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$fw = new \FailWatch();

		$eSaleResumed = MarketLib::resumeFromMarket($eSaleSetAside['eMarketDeviceSetAside'], $this->getAdmin());

		$this->assertTrue($fw->ok() and $eSaleResumed->exists(), 'l\'origine est reprise : '.json_encode($fw->get()));
		$this->assertEquals(NULL, SaleLib::getById($eSaleResumed['id'])['marketSeal'], 'sans sceau');

		$correction = $this->getInput(1, ['key' => self::KEY_OTHER]) + [];
		$correction['corrects'] = ['sequence' => 1, 'seal' => $input['marketSeal']];
		$correction['items'] = $this->getCorrection($eSaleResumed, 1)['items'];
		$correction['payments'] = $this->getCorrection($eSaleResumed, 1)['payments'];
		$correction['soldAt'] = \Clock::date().' 09:30:00';

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $correction), MarketDeviceSetAside::CORRECTION_REFUSED, 'origine reprise, sur un autre poste');

		$this->assertTrue($eMarketDeviceOther->exists());

	}

	/**
	 * Lot G2i. La vente d'un autre poste du même marché se corrige depuis tout poste ouvert, le sien ouvert ou rendu :
	 * l'avoir prend sa place dans la file du poste qui corrige, et la vente garde un seul avoir.
	 */
	public function testOtherDeviceCorrects(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$eSaleSecond = $this->receive($eSaleMarket, 2);

		$this->takeService($eSaleMarket, self::KEY_OTHER);

		$this->applyDisplay($eSale);
		$this->assertTrue(is_array($eSale['marketCorrect']), 'la vente se propose à la correction');
		$this->assertEquals($eMarketDevice['id'], $eSale['marketCorrect']['poste'], 'sous le poste qui l\'a encaissée');

		$eSaleCredit = $this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 1, ['key' => self::KEY_OTHER])), -300, 'autre poste, le sien ouvert');
		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id'], 'l\'avoir pointe la vente d\'origine');
		$this->assertEquals(self::KEY_OTHER, MarketDevice::model()->select('key')->whereId($eSaleCredit['marketDevice'])->get()['key'], 'dans la file du poste qui corrige');

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 3)), MarketDeviceSetAside::CORRECTION_REFUSED, 'son propre poste après l\'autre, un seul avoir');

		$this->returnService($eMarketDevice, 3);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSaleSecond, 2, ['key' => self::KEY_OTHER])), -300, 'autre poste, le sien rendu');

	}

	/**
	 * Lot G2l. La vente recréée par une correction scelle `creditNote`, l'avoir de son poste, et n'entre dans le marché
	 * qu'avec lui. L'avoir refusé parce qu'un autre poste a déjà corrigé la vente, la vente recréée est mise de côté
	 * comme lui : le marché ne compte pas la vente corrigée deux fois (glaçon g2ij, vente 1000058864).
	 */
	public function testReplacementWaitsForItsCreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->takeService($eSaleMarket, self::KEY_OTHER);

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 1, ['key' => self::KEY_OTHER])), -300, 'l\'autre poste corrige le premier');

		$correction = $this->seal($eSaleMarket, $this->getCorrection($eSale, 2));

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $correction), MarketDeviceSetAside::CORRECTION_REFUSED, 'l\'avoir du poste après celui de l\'autre');

		$eSaleReplacement = $this->send($eSaleMarket, $this->getInput(3, ['creditNote' => ['sequence' => 2, 'seal' => $correction['marketSeal']]]));

		$this->assertSetAside($eSaleMarket, $eSaleReplacement, MarketDeviceSetAside::CORRECTION_REFUSED, 'la vente recréée');
		$this->assertTrue(MarketDeviceLib::isReplacement($eSaleReplacement['eMarketDeviceSetAside']['content']), 'la mise de côté garde l\'avoir qu\'elle suit');
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'le marché ne compte que la vente corrigée et l\'avoir de l\'autre poste');

		$eMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection() + ['market' => ['profile', 'preparationStatus']])
			->whereId($eSaleReplacement['eMarketDeviceSetAside'])
			->get();

		$this->assertFalse($eMarketDeviceSetAside->acceptResume(), 'elle ne se reprend pas');

		// L'avoir entré, la vente recréée entre après lui
		$eSaleSecond = $this->receive($eSaleMarket, 4);
		$correctionSecond = $this->seal($eSaleMarket, $this->getCorrection($eSaleSecond, 5));

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $correctionSecond), -300, 'l\'avoir de la seconde vente');

		$fw = new \FailWatch();

		$eSaleReplaced = $this->send($eSaleMarket, $this->getInput(6, ['creditNote' => ['sequence' => 5, 'seal' => $correctionSecond['marketSeal']]]));

		$this->assertTrue($fw->ok() and $eSaleReplaced->exists(), 'la vente recréée après son avoir est reçue : '.json_encode($fw->get()));
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket));

		// Un autre sceau sous le même numéro ne désigne pas l'avoir
		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getInput(7, ['creditNote' => ['sequence' => 5, 'seal' => str_repeat('a', 64)]])), MarketDeviceSetAside::CORRECTION_REFUSED, 'un sceau qui n\'est pas celui de l\'avoir');
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket));

	}

	/**
	 * Lot G2l. Une vente recréée mise de côté pour un autre motif ne se reprend qu'une fois son avoir entré, par une
	 * reprise comprise, qui n'écrit sur la vente ni numéro ni sceau.
	 */
	public function testReplacementResumeWaitsForItsCreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$correction = $this->seal($eSaleMarket, $this->getCorrection($eSale, 2));
		$replacement = $this->seal($eSaleMarket, $this->getInput(3, ['creditNote' => ['sequence' => 2, 'seal' => $correction['marketSeal']]]));

		$eSaleSetAsideCredit = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $correction, $this->getAdmin(), new MarketDevice());
		$eSaleSetAsideReplacement = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $replacement, $this->getAdmin(), new MarketDevice());

		$this->assertTrue(MarketDeviceLib::isReplacement($eSaleSetAsideReplacement['eMarketDeviceSetAside']['content']), 'la mise de côté garde la clé');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

		$fw = new \FailWatch();

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideReplacement['eMarketDeviceSetAside'], $this->getAdmin())->empty(), 'la vente recréée attend son avoir');
		$this->assertEquals(['MarketDeviceSetAside::resumeCreditNote'], $this->getFailNames($fw));
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket));

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideCredit['eMarketDeviceSetAside'], $this->getAdmin())->exists(), 'l\'avoir est repris');
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

		$other = $this->seal($eSaleMarket, $this->getInput(5));
		$replacementOther = $this->seal($eSaleMarket, $this->getInput(4, ['creditNote' => ['sequence' => 2, 'seal' => $other['marketSeal']]]));
		$eSaleSetAsideOther = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $replacementOther, $this->getAdmin(), new MarketDevice());

		$fw = new \FailWatch();

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideOther['eMarketDeviceSetAside'], $this->getAdmin())->empty(), 'le numéro de l\'avoir repris sous un autre sceau ne le désigne pas');
		$this->assertEquals(['MarketDeviceSetAside::resumeCreditNote'], $this->getFailNames($fw));
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

		$fw = new \FailWatch();

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideReplacement['eMarketDeviceSetAside'], $this->getAdmin())->exists(), 'puis la vente recréée : '.json_encode($fw->get()));
		$this->assertEquals(300, $this->getMarketTotal($eSaleMarket));

	}

	/**
	 * Lot G2l. `creditNote` a la forme de `corrects`, ne part que de la session de l'appareil, et ne se pose ni sur une
	 * vente annulée ni sur un avoir. Une carte y est permise : la vente recréée se paie comme une autre.
	 */
	public function testCreditNoteForm(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$creditNote = ['sequence' => 1, 'seal' => $eSale['marketSeal']];

		$cases = [
			'sans sceau' => ['sequence' => 1],
			'numéro nul' => ['sequence' => 0, 'seal' => $eSale['marketSeal']],
			'clé en trop' => $creditNote + ['key' => self::KEY],
			'nul' => NULL,
			'avec annulation' => ['canceled' => TRUE],
		];

		foreach($cases as $case => $value) {

			$fw = new \FailWatch();

			$input = ($case === 'avec annulation') ? ['creditNote' => $creditNote] + $value : ['creditNote' => $value];

			$this->assertTrue($this->send($eSaleMarket, $this->getInput(2, $input + ['marketSeal' => str_repeat('0', 64)]))->empty(), $case.' : rien n\'est créé');
			$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), $case.' : le refus est posé');

		}

		$fw = new \FailWatch();

		$this->assertTrue($this->send($eSaleMarket, $this->getCorrection($eSale, 2, ['creditNote' => $creditNote]))->empty(), 'sur un avoir : rien n\'est créé');
		$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), 'sur un avoir : le refus est posé');

		$fw = new \FailWatch();

		$this->assertTrue($this->sendFromDevice($eSaleMarket, $this->getInput(2, ['creditNote' => $creditNote]))->empty(), 'hors de la session de l\'appareil : rien n\'est créé');
		$this->assertEquals(['Sale::market.corrects'], $this->getFailNames($fw), 'hors de la session de l\'appareil : le refus est posé');
		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'rien n\'est mis de côté');

		$content = [
			'market' => $eSaleMarket['id'],
			'sequence' => 2,
			'chainHash' => NULL,
		] + $this->seal($eSaleMarket, $this->getInput(2, ['creditNote' => $creditNote]));

		$canonical = json_decode(MarketDeviceLib::getCanonical($content), TRUE);

		$this->assertEquals(['market', 'key', 'sequence', 'chainHash', 'soldAt', 'discountPercent', 'discountValue', 'round', 'creditNote', 'items', 'payments'], array_keys($canonical), 'la clé suit `corrects` dans l\'ordre scellé');
		$this->assertTrue(MarketDeviceLib::isCanonical($canonical), 'la forme est canonique');
		$this->assertFalse(MarketDeviceLib::isCanonical(['creditNote' => NULL] + $canonical), 'nulle');
		$this->assertFalse(MarketDeviceLib::isCanonical(['canceled' => TRUE] + $canonical), 'annulée');
		$this->assertFalse(MarketDeviceLib::isCanonical(['corrects' => $creditNote] + $canonical), 'sur un avoir');

		$withCard = $canonical;
		$withCard['payments'][0]['checkout'] = 12;

		$this->assertTrue(MarketDeviceLib::isCanonical($withCard), 'avec une carte');

	}

	/**
	 * Lot G2i. Le poste d'un autre marché de la structure ne corrige pas la vente : ses articles sont ceux de son marché,
	 * et l'origine se cherche aussi dans le seul marché du poste qui corrige.
	 */
	public function testOtherMarketCanNotCorrect(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eSaleMarketOther = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarketOther, self::KEY_OTHER);

		$eSaleRefused = $this->send($eSaleMarketOther, $this->getCorrection($eSale, 1, ['key' => self::KEY_OTHER]));

		$this->assertTrue($eSaleRefused['eMarketDeviceSetAside']->notEmpty(), 'autre marché, l\'avoir est mis de côté');

		$this->assertFalse(SaleLib::hasCreditNote(SaleLib::getById($eSale['id'])), 'la vente reste sans avoir');

	}

	/**
	 * Lot G2i. Le menu de remplacement propose la cagnotte à un client qui en a une (`marketReplaceWallet`), que le
	 * serveur pose en ligne sur son solde, et ne la montre pas aux autres.
	 */
	public function testReplaceMenuOffersTheWallet(): void {

		[$eSaleMarket] = $this->openMarket();

		$eCustomer = $this->createCustomerIndividual();

		$eSale = $this->receive($eSaleMarket, 1, ['customer' => $eCustomer['id']]);
		$this->applyDisplay($eSale);

		$this->assertTrue($eSale['marketReplace'], 'la vente change encore de mode');
		$this->assertFalse($eSale['marketReplaceWallet'], 'un client sans cagnotte ne la voit pas');

		// Hors Lib : seul le solde du client compte pour l'écran, et une cagnotte s'alimente par des mouvements que ce
		// test ne juge pas
		Customer::model()->update($eCustomer, ['wallet' => 5.0]);
		$this->applyDisplay($eSale);

		$this->assertTrue($eSale['marketReplaceWallet'], 'un client qui a une cagnotte la voit');

		$eSaleAnonymous = $this->receive($eSaleMarket, 2);
		$this->applyDisplay($eSaleAnonymous);

		$this->assertFalse($eSaleAnonymous['marketReplaceWallet'], 'une vente sans client non plus');

	}

	/**
	 * Un ticket édité ferme la vente, qui se corrige encore : l'avoir ne la modifie pas (décidé le 2026-11-06). La vente
	 * reste fermée sous son avoir, et son ticket ne ressort plus.
	 */
	public function testClosedSaleIsCorrected(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		SaleLib::close($eSale);

		$eSale = SaleLib::getById($eSale['id']);

		$this->assertTrue($eSale->acceptMarketCorrect(), 'la vente fermée par son ticket se corrige');

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avoir d\'une vente fermée');

		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket), 'le marché revient à zéro');
		$this->assertTrue(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente reste fermée');
		$this->assertFalse(MarketLib::closeTicket(SaleLib::getById($eSale['id'])), 'son ticket ne ressort plus');

	}

	public function testCorrectedSaleTakesNoSecondCreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		SaleLib::close($eSale);

		$this->assertTrue(SaleLib::getById($eSale['id'])->acceptCreditNote(), 'la vente fermée sans avoir en prend un');

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'avoir de la vente');

		$this->assertFalse(SaleLib::getById($eSale['id'])->acceptCreditNote(), 'la vente annulée par son avoir n\'en prend pas un second');

	}

	public function testAcceptMarketCorrect(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->assertTrue($eSale->acceptMarketCorrect(), 'la vente reçue se corrige');

		$cases = [
			'non livrée' => ['preparationStatus' => Sale::DRAFT],
			'annulée' => ['preparationStatus' => Sale::CANCELED],
			'négative' => ['priceIncludingVat' => -3.0],
			'nulle' => ['priceIncludingVat' => 0.0],
			'sans sceau' => ['marketSeal' => NULL],
			'facturée' => ['invoice' => new Invoice(['id' => 1])],
			'remise en valeur' => ['discountValue' => 0.01],
		];

		foreach($cases as $case => $values) {

			$eSaleCase = clone $eSale;
			$eSaleCase->merge($values);

			$this->assertFalse($eSaleCase->acceptMarketCorrect(), $case);

		}

		$eSaleOver = clone $eSale;
		$eSaleOver['marketParent'] = (clone $eSale['marketParent']);
		$eSaleOver['marketParent']['preparationStatus'] = Sale::DELIVERED;

		$this->assertFalse($eSaleOver->acceptMarketCorrect(), 'marché qui ne vend plus');

	}

	/** Toute carte, et ce qui rattache un règlement à un partenaire, à la caisse ou à la comptabilité, ferme la correction. */
	public function testAcceptPaymentMarketCorrect(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();

		$this->assertTrue($ePayment->acceptMarketCorrect(), 'le règlement se corrige');

		$cases = [
			'non modifiable' => ['updatable' => FALSE],
			'fermé' => ['closed' => TRUE],
			'verrouillé' => ['locked' => TRUE],
			'identifiant externe' => ['externalId' => 'tx-1'],
			'paiement en ligne' => ['onlineCheckoutId' => 'co-1'],
			'en caisse' => ['cash' => new \cash\Cash(['id' => 1])],
			'en banque' => ['cashflow' => new \bank\Cashflow(['id' => 1])],
			'en comptabilité' => ['accountingHash' => str_repeat('a', 20)],
			'ignoré en comptabilité' => ['accountingIgnoredAt' => \Clock::datetime()],
			'envoyé à la plateforme' => ['partnerId' => 1],
			'sur un cahier' => ['register' => new \cash\Register(['id' => 1])],
			'validé au cahier' => ['cashStatus' => \payment\Payment::VALID],
			'cagnotte' => ['methodWallet' => new \payment\Wallet(['id' => 1])],
		];

		foreach($cases as $case => $values) {

			$ePaymentCase = clone $ePayment;
			$ePaymentCase->merge($values);

			$this->assertFalse($ePaymentCase->acceptMarketCorrect(), $case);

		}

		foreach([\payment\MethodLib::CARD, \payment\MethodLib::ONLINE_CARD, \payment\MethodLib::SUMUP_CARD, \payment\MethodLib::WALLET] as $fqn) {

			$ePaymentCase = clone $ePayment;
			$ePaymentCase['method'] = new \payment\Method(['fqn' => $fqn]);

			$this->assertFalse($ePaymentCase->acceptMarketCorrect(), 'mode '.$fqn);

		}

	}

	/** Une carte déclarée sans TPE, identifiée après coup, mise de côté à l'envoi : l'origine et la chaine ne bougent pas. */
	public function testCardIsRefusedOffline(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eMethodCard = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CARD);

		$this->assertDecorPresent($eMethodCard->notEmpty(), 'le mode carte de la structure du décor');

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();

		// Sans le Lib : `updatable` à 1 avec un `externalId`, état que le pointage SumUp écrit sans formulaire, et build() n'en couvre aucun
		\payment\Payment::model()->update($ePayment, ['externalId' => 'decor-'.$ePayment['id']]);

		$before = $this->getSale($eSale);

		$this->assertSetAside($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), MarketDeviceSetAside::CORRECTION_REFUSED, 'identifiant externe');

		$this->assertEquals($before, $this->getSale($eSale), 'l\'origine reste intacte');
		$this->assertEquals(2, MarketDevice::model()->whereId($eMarketDevice)->getValue('sequence'), 'la chaine suit');

	}

	/** `doSetAsideRefused` garde la correction telle quelle, et le gérant la rejuge à la reprise. */
	public function testRefusedThenResumedCorrectionIsJudged(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$input = $this->seal($eSaleMarket, $this->getCorrection($eSale, 2));

		$fw = new \FailWatch();

		$eSaleSetAside = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $input, $this->getAdmin(), new MarketDevice());

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(MarketDeviceSetAside::REFUSED, $eSaleSetAside['eMarketDeviceSetAside']['reason']);
		$this->assertTrue(array_key_exists('corrects', $eSaleSetAside['eMarketDeviceSetAside']['content']), 'la clé est gardée');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

		$eSaleCredit = MarketLib::resumeFromMarket($eSaleSetAside['eMarketDeviceSetAside'], $this->getAdmin());

		$this->assertTrue($fw->ok() and $eSaleCredit->exists(), 'la correction reprise est reçue : '.json_encode($fw->get()));

		$eSaleCredit = SaleLib::getById($eSaleCredit['id']);

		$this->assertEquals($eSale['id'], $eSaleCredit['duplicateOf']['id'], 'la reprise pose le lien');
		$this->assertEquals(NULL, $eSaleCredit['marketSeal'], 'et ne porte ni sceau');
		$this->assertEquals(-300, (int)round($eSaleCredit['priceIncludingVat'] * 100));
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));
		$this->assertSaleSignature($eSaleCredit, 'reprise');

	}

	public function testResumeJudgesEveryReason(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$inputFirst = $this->seal($eSaleMarket, $this->getCorrection($eSale, 2));
		$inputSecond = $this->seal($eSaleMarket, $this->getCorrection($eSale, 3));

		$eSaleSetAsideFirst = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $inputFirst, $this->getAdmin(), new MarketDevice());
		$eSaleSetAsideSecond = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $inputSecond, $this->getAdmin(), new MarketDevice());

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideFirst['eMarketDeviceSetAside'], $this->getAdmin())->exists(), 'la première reprise passe');

		$fw = new \FailWatch();

		$eSaleCredit = MarketLib::resumeFromMarket($eSaleSetAsideSecond['eMarketDeviceSetAside'], $this->getAdmin());

		$this->assertTrue($eSaleCredit->empty(), 'la seconde est refusée, l\'origine a déjà son avoir');
		$this->assertEquals(['MarketDeviceSetAside::resume'], $this->getFailNames($fw));

		$eMarketDeviceSetAside = MarketDeviceSetAside::model()
			->select(['status'])
			->whereId($eSaleSetAsideSecond['eMarketDeviceSetAside'])
			->get();

		$this->assertTrue($eMarketDeviceSetAside->isWaiting(), 'la ligne reste à écarter');
		$this->assertEquals(0, $this->getMarketTotal($eSaleMarket));

		// Le classement passe aussi à la reprise : une mise de côté sous `REFUSED` n'a pas été classée à l'envoi
		$inputPositive = $this->seal($eSaleMarket, $this->getInput(4, [
			'items' => [['number' => -10000, 'price' => -300] + $inputFirst['items'][0]],
			'payments' => [['amount' => -300] + $inputFirst['payments'][0]],
		]));

		$eSaleSetAsideNegative = MarketLib::setAsideRefusedFromMarketDevice(SaleLib::getById($eSaleMarket['id']), $inputPositive, $this->getAdmin(), new MarketDevice());

		$fw = new \FailWatch();

		$this->assertTrue(MarketLib::resumeFromMarket($eSaleSetAsideNegative['eMarketDeviceSetAside'], $this->getAdmin())->empty(), 'une vente négative sans `corrects` ne se reprend pas');
		$this->assertEquals(['MarketDeviceSetAside::resume'], $this->getFailNames($fw));

	}

	/** Après la clôture, l'avoir suit le chemin de toute vente reçue : mis de côté, sans jugement ni texte neuf. */
	public function testCorrectionAfterCloseIsSetAside(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$correction = $this->getCorrection($eSale, 2);

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$before = $this->getMarketTotal($eSaleMarket);

		$eSaleCredit = $this->send($eSaleMarket, $correction);

		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, $eSaleCredit['eMarketDeviceSetAside']['reason'], 'la clôture passe avant le jugement');
		$this->assertEquals($before, $this->getMarketTotal($eSaleMarket));

	}

	/** Seul un avoir de poste porte le lien signé : `getSignatureData()` ne change rien aux autres ventes. */
	public function testSignatureCarriesTheLinkOnTheCorrectionOnly(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$dataSale = SaleLib::getSignatureData($eSale);

		$this->assertFalse(array_key_exists('duplicateOf', $dataSale), 'la vente ordinaire de poste garde ses données');
		$this->assertFalse(array_key_exists('createdBy', $dataSale));

		$eSaleCredit = SaleLib::getById($this->send($eSaleMarket, $this->getCorrection($eSale, 2))['id']);

		$dataCredit = SaleLib::getSignatureData($eSaleCredit);

		$this->assertEquals($eSale['id'], $dataCredit['duplicateOf'], 'le lien est signé');
		$this->assertEquals($this->getAdmin()['id'], $dataCredit['createdBy'], 'avec son auteur');

		$this->assertSaleSignature($eSaleCredit, 'avoir');

		// La ligne écrite à la main : le contrôle voit le lien retouché
		// Sans le Lib : le cas retouche la ligne hors produit, c'est lui qu'il éprouve, et build() le refuserait
		Sale::model()->update($eSaleCredit, ['duplicateOf' => $eSaleMarket]);

		ob_start();
		SaleLib::controlSignatures($this->eStructure, SaleLib::getById($eSaleCredit['id']));
		$output = ob_get_clean();

		$this->assertTrue(str_contains($output, '*'), 'un lien retouché se voit au contrôle : '.$output);

	}

	/** Ventes sans appareil et factures : `recalculate()` demande les deux colonnes sans que rien d'autre change. */
	public function testRecalculateAcceptsAnOrdinarySale(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		SaleLib::recalculate(SaleLib::getById($eSale['id']));

		$this->assertSaleSignature(SaleLib::getById($eSale['id']), 'recalcul');

	}

	/** Point de lecture de « Vente annulée » : un avoir qui compte, jamais l'état de l'origine. */
	public function testOriginKeepsItsStateUnderItsCorrection(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->send($eSaleMarket, $this->getCorrection($eSale, 2));

		$eSale = SaleLib::getById($eSale['id']);

		$this->assertEquals(Sale::DELIVERED, $eSale['preparationStatus'], 'jamais `CANCELED`');
		$this->assertEquals(Sale::PAID, $eSale['paymentStatus'], 'payée');
		$this->assertTrue(SaleLib::whereCreditNote(new SaleModel()->whereDuplicateOf($eSale), 'm')->exists(), 'et son avoir se lit');

	}

	/** L'article composé : son miroir ne porte que ses lignes de tête. */
	public function testCompositionIsMirrored(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$cItemIngredient = Item::model()
			->select('id')
			->whereSale($eSale)
			->where('ingredientOf IS NOT NULL')
			->getCollection();

		$this->assertEquals(0, $cItemIngredient->count(), 'sans ingrédient sur l\'article du décor');

		$this->assertReceived($eSaleMarket, $this->send($eSaleMarket, $this->getCorrection($eSale, 2)), -300, 'lignes de tête');

	}

	/**
	 * La suppression d'un règlement défaisait une correction sans écart visible : sur une vente de poste,
	 * `/payment/payment:doDelete` lève, sur une vente en ligne et sur une facture, elle supprime comme avant.
	 */
	public function testPaymentDeleteIsClosedOnADeviceSale(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale)->first();

		$this->assertTrue($ePayment->acceptDelete(), 'la garde d\'avant laissait passer');

		$action = $this->executePage('doDelete', ['id' => $ePayment['id']], $this->getAdmin(), 'POST', 'payment/payment');

		$this->assertTrue($action instanceof \NotExpectedAction, 'la route refuse : '.get_class($action));
		$this->assertEquals(1, \payment\Payment::model()->whereId($ePayment)->count(), 'le règlement reste');
		$this->assertFalse($eSale->acceptPaymentDelete(), 'la question est posée à la vente');

		$eSaleOnline = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']), acceptDeviceEngaged: TRUE);

		$this->assertTrue(SaleLib::getById($eSaleOnline['id'])->acceptPaymentDelete(), 'une vente de caisse en ligne reste ouverte');

	}

	/**
	 * Un règlement de facture peut porter une vente de poste, ou aucune quand la facture en réunit plusieurs : seule la
	 * source dit qu'il règle cette vente, et la suppression reste ouverte dans les deux cas.
	 */
	public function testPaymentDeleteStaysOpenOnAnInvoice(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		// Sans build() : InvoiceLib::create() numérote et génère la facture depuis ses ventes, ce que la suppression d'un
		// règlement ne lit pas
		$eInvoice = new Invoice([
			'customer' => $this->createCustomerIndividual(),
			'structure' => $eSale['structure'],
			'sales' => [$eSale['id']],
			'taxes' => $eSale['taxes'],
			'hasVat' => TRUE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 0.0,
			'priceIncludingVat' => 0.0,
			'netPriceIncludingVat' => 0.0,
			'date' => \Clock::date(),
			'status' => Invoice::DRAFT,
		]);

		Invoice::model()->insert($eInvoice);

		foreach([$eSale, new Sale()] as $eSalePayment) {

			// Sans build() : aucune propriété de ce formulaire n'est éprouvée, et PaymentTransactionLib réclame un encaissement
			// réel là où ce cas n'a besoin que d'une ligne à supprimer
			$ePayment = new \payment\Payment([
				'source' => \payment\Payment::INVOICE,
				'sale' => $eSalePayment,
				'invoice' => $eInvoice,
				'structure' => $eSale['structure'],
				'amountIncludingVat' => 3.0,
				'method' => $this->getMethod(),
				'methodName' => $this->getMethod()['name'],
				'status' => \payment\Payment::NOT_PAID,
			]);

			\payment\Payment::model()->insert($ePayment);

			$action = $this->executePage('doDelete', ['id' => $ePayment['id']], $this->getAdmin(), 'POST', 'payment/payment');

			$label = $eSalePayment->empty() ? 'sans vente' : 'portant une vente de poste';

			$this->assertTrue($action instanceof \ReloadAction, 'un règlement de facture '.$label.' se supprime : '.get_class($action));
			$this->assertEquals(0, \payment\Payment::model()->whereId($ePayment)->count(), 'le règlement de facture '.$label.' est parti');

		}

	}

}
?>
