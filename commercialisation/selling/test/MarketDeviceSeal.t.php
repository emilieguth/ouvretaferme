<?php
namespace selling;

/**
 * Le sceau que l'appareil pose sur ses ventes, sur le rendu de son poste (chantier caisse, lot L3c) et sur l'émission
 * d'un ticket (lot L5a), recalculé sous node depuis `marketDeviceSeal.js`, le module que la caisse charge : ses
 * octets et ses signatures doivent être ceux de MarketDeviceLib, sinon chaque vente part en SEAL_INVALID et aucun
 * poste ne se rend.
 *
 * La clé se tire du secret hexadécimal que le serveur garde, par `importKey()`, la même importation que
 * `confirm()` dans `marketDevice.js` : le serveur signe sous les octets de la chaîne, et une importation des 32
 * octets qu'elle code signerait autre chose.
 *
 * Lancement : dev/test package=selling file=MarketDeviceSeal
 */
class MarketDeviceSealTest extends MarketDeviceFixtureTest {

	const KEY = '9a4c2e61-7b3d-4f8e-a5c1-0d2b4f6e8a37';

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSeal.js';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/**
	 * Le module recalcule sur `$input` les formes et les sceaux d'une vente, d'un rendu, d'un ticket et d'un
	 * remplacement de mode de règlement, sur une vente du poste ou sur la vente `sale` du marché, et le maillon
	 * des trois premières ventes ; `decoded` est le sceau sous la clé importée des octets que le secret code.
	 */
	protected function evaluate(array $input): array {

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const bytes = Uint8Array.from(input.secret.match(/../g), pair => parseInt(pair, 16));

			Promise.all([
				SellingMarketDeviceSeal.importKey(input.secret),
				crypto.subtle.importKey("raw", bytes, {name: "HMAC", hash: "SHA-256"}, false, ["sign"])
			]).then(([cryptoKey, cryptoKeyDecoded]) => Promise.all([
				SellingMarketDeviceSeal.seal(cryptoKey, input.content),
				SellingMarketDeviceSeal.sealReturn(cryptoKey, input.key, input.id, input.sequence),
				SellingMarketDeviceSeal.sealTicket(cryptoKey, input.key, input.sequence),
				SellingMarketDeviceSeal.sealReplace(cryptoKey, input.key, input.sequence, input.from, input.to, input.replacedAt),
				SellingMarketDeviceSeal.sealReplaceSale(cryptoKey, input.key, input.sale, input.from, input.to, input.replacedAt),
				SellingMarketDeviceSeal.seal(cryptoKeyDecoded, input.content),
				SellingMarketDeviceSeal.chain(null, 1)
			])).then(([seal, sealReturn, sealTicket, sealReplace, sealReplaceSale, decoded, chain1]) => SellingMarketDeviceSeal.chain(chain1, 2).then(chain2 => SellingMarketDeviceSeal.chain(chain2, 3).then(chain3 => emit({
				canonical: SellingMarketDeviceSeal.getCanonical(input.content),
				seal: seal,
				canonicalReturn: SellingMarketDeviceSeal.getCanonicalReturn(input.key, input.id, input.sequence),
				sealReturn: sealReturn,
				canonicalTicket: SellingMarketDeviceSeal.getCanonicalTicket(input.key, input.sequence),
				sealTicket: sealTicket,
				canonicalReplace: SellingMarketDeviceSeal.getCanonicalReplace(input.key, input.sequence, input.from, input.to, input.replacedAt),
				sealReplace: sealReplace,
				canonicalReplaceSale: SellingMarketDeviceSeal.getCanonicalReplaceSale(input.key, input.sale, input.from, input.to, input.replacedAt),
				sealReplaceSale: sealReplaceSale,
				decoded: decoded,
				chain: [chain1, chain2, chain3]
			}))));
		', json_encode($input, JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

	}

	/** Le vecteur figé de `MarketDeviceSale::testCanonicalVector()`, clés dans le désordre. */
	protected function getVector(): array {

		return [
			'payments' => [['amount' => 500, 'method' => 12], ['method' => 3, 'amount' => 180]],
			'items' => [
				['parent' => 98765, 'locked' => Item::PRICE, 'number' => 15000, 'unitPrice' => 32000, 'unitPriceInitial' => NULL, 'price' => 480, 'packaging' => NULL],
				['packaging' => 5000, 'parent' => 98766, 'locked' => Item::NUMBER, 'number' => 2000, 'unitPrice' => 125000, 'unitPriceInitial' => 150000, 'price' => 250],
			],
			'round' => FALSE,
			'discountValue' => 50,
			'discountPercent' => 0,
			'soldAt' => '2026-10-10 09:41:00',
			'chainHash' => NULL,
			'sequence' => 7,
			'key' => '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35',
			'market' => 1234,
		];

	}

	/** Le vecteur figé, rendu à l'identique. */
	public function testVectorIsTheServerOne(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = $this->getVector();

		$eMarketDevice = new MarketDevice(['id' => 4321, 'key' => $content['key']]);

		$result = $this->evaluate(['secret' => $secret, 'content' => $content, 'key' => $eMarketDevice['key'], 'id' => $eMarketDevice['id'], 'sequence' => 7, 'from' => 12, 'to' => 3, 'replacedAt' => '2026-10-10 17:05:00', 'sale' => 7]);

		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['canonical'], 'les octets de la vente');
		$this->assertEquals('6f16733d03f70248af92782a3ee6c75d9612148b4cd179fd7c6f7ca1567e4747', $result['seal'], 'le sceau figé du serveur');
		$this->assertEquals(MarketDeviceLib::seal($secret, $content), $result['seal']);
		$this->assertEquals(MarketDeviceLib::getCanonicalReturn($eMarketDevice, 7), $result['canonicalReturn'], 'les octets du rendu');
		$this->assertEquals(MarketDeviceLib::sealReturn($secret, $eMarketDevice, 7), $result['sealReturn']);
		$this->assertTrue($result['sealReturn'] !== $result['seal'], 'un rendu ne se scelle pas comme une vente');
		$this->assertEquals('{"action":"ticket","key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sequence":7}', MarketDeviceLib::getCanonicalTicket($eMarketDevice, 7), 'la forme arbitrée du ticket, clés dans cet ordre');
		$this->assertEquals(MarketDeviceLib::getCanonicalTicket($eMarketDevice, 7), $result['canonicalTicket'], 'les octets du ticket');
		$this->assertEquals(MarketDeviceLib::sealTicket($secret, $eMarketDevice, 7), $result['sealTicket']);
		$this->assertTrue($result['sealTicket'] !== $result['seal'] and $result['sealTicket'] !== $result['sealReturn'], 'un ticket ne se scelle ni comme une vente ni comme un rendu');
		$this->assertEquals('{"action":"replace","key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sequence":7,"from":12,"to":3,"replacedAt":"2026-10-10 17:05:00"}', MarketDeviceLib::getCanonicalReplace($eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), 'la forme du remplacement, clés dans cet ordre');
		$this->assertEquals(MarketDeviceLib::getCanonicalReplace($eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), $result['canonicalReplace'], 'les octets du remplacement');
		$this->assertEquals(MarketDeviceLib::sealReplace($secret, $eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), $result['sealReplace']);
		$this->assertEquals('{"action":"replace","key":"5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35","sale":7,"from":12,"to":3,"replacedAt":"2026-10-10 17:05:00"}', MarketDeviceLib::getCanonicalReplaceSale($eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), 'la forme du remplacement sur une vente du marché, clés dans cet ordre');
		$this->assertEquals(MarketDeviceLib::getCanonicalReplaceSale($eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), $result['canonicalReplaceSale'], 'les octets du remplacement sur une vente du marché');
		$this->assertEquals(MarketDeviceLib::sealReplaceSale($secret, $eMarketDevice, 7, 12, 3, '2026-10-10 17:05:00'), $result['sealReplaceSale']);
		$this->assertTrue($result['sealReplaceSale'] !== $result['sealReplace'], 'la vente 7 du marché ne se scelle pas comme la vente numéro 7 du poste');

		$chainHash = NULL;

		foreach([1, 2, 3] as $index => $sequence) {
			$chainHash = MarketDeviceLib::chain($chainHash, $sequence);
			$this->assertEquals($chainHash, $result['chain'][$index], 'maillon '.$sequence);
		}

		$this->assertTrue($result['decoded'] !== $result['seal'], 'les 32 octets décodés du secret ne signent pas ce que le serveur signe');

	}

	/**
	 * Le client ne s'écrit que pour un client : `JSON.stringify()` omet une clé `undefined` mais écrit
	 * `"customer":null`, et l'un comme l'autre doivent rendre les octets d'une vente sans client. Avec un client, la
	 * clé vient entre `round` et `items`, comme côté serveur.
	 */
	public function testCustomerIsOmittedWithoutClient(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = [
			'market' => 1234,
			'key' => '5d8e2a41-9c3b-4f7e-a612-0b4c7d9e1f35',
			'sequence' => 7,
			'chainHash' => NULL,
			'soldAt' => '2026-10-10 09:41:00',
			'discountPercent' => 0,
			'discountValue' => 50,
			'round' => FALSE,
			'items' => [
				['parent' => 98765, 'locked' => Item::PRICE, 'number' => 15000, 'unitPrice' => 32000, 'unitPriceInitial' => NULL, 'price' => 480, 'packaging' => NULL],
			],
			'payments' => [['method' => 12, 'amount' => 430]],
		];

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			const absent = Object.assign({}, input.content);
			const undefinedCustomer = Object.assign({}, input.content, {customer: undefined});
			const nullCustomer = Object.assign({}, input.content, {customer: null});
			const withCustomer = Object.assign({}, input.content, {customer: 42});

			SellingMarketDeviceSeal.importKey(input.secret)
				.then(cryptoKey => SellingMarketDeviceSeal.seal(cryptoKey, withCustomer))
				.then(seal => emit({
					absent: SellingMarketDeviceSeal.getCanonical(absent),
					undefined: SellingMarketDeviceSeal.getCanonical(undefinedCustomer),
					null: SellingMarketDeviceSeal.getCanonical(nullCustomer),
					customer: SellingMarketDeviceSeal.getCanonical(withCustomer),
					seal: seal
				}));
		', json_encode(['secret' => $secret, 'content' => $content], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

		$canonical = MarketDeviceLib::getCanonical($content);

		$this->assertEquals($canonical, $result['absent'], 'client absent');
		$this->assertEquals($canonical, $result['undefined'], 'client undefined');
		$this->assertEquals($canonical, $result['null'], 'client null');

		$contentWithCustomer = ['customer' => 42] + $content;

		$this->assertEquals(MarketDeviceLib::getCanonical($contentWithCustomer), $result['customer'], 'les octets avec client');
		$this->assertTrue(str_contains($result['customer'], '"round":false,"customer":42,"items":'), 'le client entre l\'arrondi et les lignes');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentWithCustomer), $result['seal'], 'le sceau avec client');

	}

	/**
	 * L'annulation (lot R16) ne s'écrit que pour `true` : absente, `undefined`, `false` ou `null`, la vente garde ses
	 * octets. Posée, elle vient entre le client et les lignes, comme côté serveur.
	 */
	public function testCanceledIsWrittenOnlyWhenTrue(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = ['customer' => 42] + $this->getVector();

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			const canceled = Object.assign({}, input.content, {canceled: true});

			SellingMarketDeviceSeal.importKey(input.secret)
				.then(cryptoKey => SellingMarketDeviceSeal.seal(cryptoKey, canceled))
				.then(seal => emit({
					absent: SellingMarketDeviceSeal.getCanonical(input.content),
					undefined: SellingMarketDeviceSeal.getCanonical(Object.assign({}, input.content, {canceled: undefined})),
					false: SellingMarketDeviceSeal.getCanonical(Object.assign({}, input.content, {canceled: false})),
					null: SellingMarketDeviceSeal.getCanonical(Object.assign({}, input.content, {canceled: null})),
					canceled: SellingMarketDeviceSeal.getCanonical(canceled),
					seal: seal
				}));
		', json_encode(['secret' => $secret, 'content' => $content], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

		$canonical = MarketDeviceLib::getCanonical($content);

		foreach(['absent', 'undefined', 'false', 'null'] as $case) {
			$this->assertEquals($canonical, $result[$case], 'annulation '.$case);
		}

		$contentCanceled = ['canceled' => TRUE] + $content;

		$this->assertEquals(MarketDeviceLib::getCanonical($contentCanceled), $result['canceled'], 'les octets d\'une vente annulée');
		$this->assertTrue(str_contains($result['canceled'], '"customer":42,"canceled":true,"items":'), 'l\'annulation entre le client et les lignes');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentCanceled), $result['seal'], 'le sceau d\'une vente annulée');

	}

	/** `corrects` vient après l'annulation et avant les lignes, en octets et en sceau comme le serveur, et s'omet sinon. */
	public function testCorrectsIsTheServerOne(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = $this->getVector();
		$contentCorrection = ['corrects' => ['seal' => str_repeat('ab', 32), 'sequence' => 7]] + $content;

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			SellingMarketDeviceSeal.importKey(input.secret)
				.then(cryptoKey => SellingMarketDeviceSeal.seal(cryptoKey, input.correction))
				.then(seal => emit({
					absent: SellingMarketDeviceSeal.getCanonical(input.content),
					undefined: SellingMarketDeviceSeal.getCanonical(Object.assign({}, input.content, {corrects: undefined})),
					correction: SellingMarketDeviceSeal.getCanonical(input.correction),
					seal: seal
				}));
		', json_encode(['secret' => $secret, 'content' => $content, 'correction' => $contentCorrection], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['absent']);
		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['undefined'], 'la clé non définie s\'omet');
		$this->assertEquals(MarketDeviceLib::getCanonical($contentCorrection), $result['correction'], 'les octets d\'un avoir');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentCorrection), $result['seal'], 'le sceau d\'un avoir');

	}

	/**
	 * Lot G2l. `creditNote` vient après `corrects` et avant les lignes, en octets et en sceau comme le serveur, et
	 * s'omet sinon ; la file le garde dans la vente qu'elle envoie (SellingMarketDeviceQueue.create()).
	 */
	public function testCreditNoteIsTheServerOne(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = $this->getVector();
		$contentReplacement = ['creditNote' => ['seal' => str_repeat('cd', 32), 'sequence' => 8]] + $content;

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			SellingMarketDeviceSeal.importKey(input.secret)
				.then(cryptoKey => SellingMarketDeviceSeal.seal(cryptoKey, input.replacement))
				.then(seal => emit({
					absent: SellingMarketDeviceSeal.getCanonical(input.content),
					undefined: SellingMarketDeviceSeal.getCanonical(Object.assign({}, input.content, {creditNote: undefined})),
					replacement: SellingMarketDeviceSeal.getCanonical(input.replacement),
					seal: seal
				}));
		', json_encode(['secret' => $secret, 'content' => $content, 'replacement' => $contentReplacement], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['absent']);
		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['undefined'], 'la clé non définie s\'omet');
		$this->assertEquals(MarketDeviceLib::getCanonical($contentReplacement), $result['replacement'], 'les octets d\'une vente recréée');
		$this->assertTrue(str_contains($result['replacement'], '"creditNote":{"sequence":8,"seal":"'), 'le numéro avant le sceau');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentReplacement), $result['seal'], 'le sceau d\'une vente recréée');

	}

	/** De bout en bout : la vente scellée par le module est reçue, et le rendu scellé par le module rend le poste. */
	public function testDeviceSealIsAccepted(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$input = $this->seal($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		]);

		$sealServer = $input['marketSeal'];
		unset($input['marketSeal']);

		$content = [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'sequence' => 1,
			'chainHash' => NULL,
			'soldAt' => $input['soldAt'],
		] + $input;

		$result = $this->evaluate(['secret' => $this->getSecret(self::KEY), 'content' => $content, 'key' => self::KEY, 'id' => $eMarketDevice['id'], 'sequence' => 1]);

		$this->assertEquals($sealServer, $result['seal'], 'le module scelle la vente comme le décor');

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, ['marketSeal' => $result['seal']] + $input);

		$this->assertTrue($fw->ok() and $eSale->exists(), 'la vente scellée par le module est reçue : '.json_encode($fw->get()));

		MarketDeviceLib::writeOrFail(fn() => MarketDeviceLib::returnServiceSealed($eMarketDevice, ['sequence' => 1, 'pending' => 0], $result['sealReturn'], $this->getAdmin()));

		$this->assertTrue($fw->ok(), 'le rendu scellé par le module est accepté : '.json_encode($fw->get()));
		$this->assertEquals(MarketDevice::RETURNED, MarketDevice::model()->whereId($eMarketDevice)->getValue('status'));

	}

	/**
	 * Le vecteur figé réglé en partie par carte : l'id de l'envoi vient après le montant, sur le seul règlement qui le
	 * porte, et les octets comme le sceau sont ceux du serveur.
	 */
	public function testCheckoutIsTheServerOne(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = $this->getVector();
		$content['payments'][1] = ['checkout' => 41, 'method' => 3, 'amount' => 180];

		$result = $this->evaluate(['secret' => $secret, 'content' => $content, 'key' => $content['key'], 'id' => 4321, 'sequence' => 7]);

		$this->assertEquals(MarketDeviceLib::getCanonical($content), $result['canonical'], 'les octets de la vente');
		$this->assertTrue(str_ends_with($result['canonical'], '"payments":[{"method":12,"amount":500},{"method":3,"amount":180,"checkout":41}]}'), 'l\'id après le montant, sur le seul règlement par carte');
		$this->assertEquals('01d24bbe648b43a1b8f63f3cabc73244c3740a1bd9ea04e4c2c8e8bfb5ffb028', $result['seal'], 'le sceau figé du serveur');
		$this->assertEquals(MarketDeviceLib::seal($secret, $content), $result['seal']);

	}

	/**
	 * Lot R16b : une vente scellée avant que l'appareil ne porte plusieurs cartes se vérifie toujours. Les sceaux figés
	 * avant le lot, sans carte et avec une carte, restent ceux du serveur sur une forme qu'il dit canonique. Le sceau
	 * à deux cartes est figé à son tour, et le module le rend à l'identique.
	 */
	public function testSealsBeforeTheRemainderStillVerify(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$contentWithout = $this->getVector();

		$contentOne = $this->getVector();
		$contentOne['payments'][1] = ['checkout' => 41, 'method' => 3, 'amount' => 180];

		$contentTwo = $this->getVector();
		$contentTwo['payments'] = [['checkout' => 40, 'method' => 3, 'amount' => 500], ['checkout' => 41, 'method' => 3, 'amount' => 180]];

		$frozen = [
			'6f16733d03f70248af92782a3ee6c75d9612148b4cd179fd7c6f7ca1567e4747' => $contentWithout,
			'01d24bbe648b43a1b8f63f3cabc73244c3740a1bd9ea04e4c2c8e8bfb5ffb028' => $contentOne,
		];

		foreach($frozen as $seal => $content) {
			$this->assertTrue(MarketDeviceLib::isCanonical($content), 'une forme scellée avant le lot');
			$this->assertEquals($seal, MarketDeviceLib::seal($secret, $content), 'un sceau figé avant le lot');
		}

		$result = $this->evaluate(['secret' => $secret, 'content' => $contentTwo, 'key' => $contentTwo['key'], 'id' => 4321, 'sequence' => 7]);

		$this->assertTrue(MarketDeviceLib::isCanonical($contentTwo), 'deux cartes');
		$this->assertEquals('1ba0eb2a64d403301db7162f05cb746828154491f42251428e8bb7370dabe80b', MarketDeviceLib::seal($secret, $contentTwo), 'le sceau figé à deux cartes');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentTwo), $result['seal'], 'le module scelle deux cartes comme le serveur');

	}

	/**
	 * Sans carte, l'id s'omet : `JSON.stringify()` omet une clé `undefined` mais écrit `"checkout":null`, et l'un
	 * comme l'autre doivent rendre les octets et le sceau figé d'une vente réglée sans TPE.
	 */
	public function testCheckoutIsOmittedWithout(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$result = MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));

			const withPayment = payment => Object.assign({}, input.content, {payments: [input.content.payments[0], Object.assign({}, input.content.payments[1], payment)]});
			const contents = {absent: input.content, undefined: withPayment({checkout: undefined}), null: withPayment({checkout: null})};

			SellingMarketDeviceSeal.importKey(input.secret)
				.then(cryptoKey => Promise.all(Object.values(contents).map(content => SellingMarketDeviceSeal.seal(cryptoKey, content))))
				.then(seals => emit(Object.fromEntries(Object.entries(contents).map(([name, content], index) => [name, [SellingMarketDeviceSeal.getCanonical(content), seals[index]]]))));
		', json_encode(['secret' => $secret, 'content' => $this->getVector()], JSON_THROW_ON_ERROR), module: self::MODULE, class: 'SellingMarketDeviceSeal');

		$expected = [MarketDeviceLib::getCanonical($this->getVector()), '6f16733d03f70248af92782a3ee6c75d9612148b4cd179fd7c6f7ca1567e4747'];

		$this->assertEquals($expected, $result['absent'], 'carte absente');
		$this->assertEquals($expected, $result['undefined'], 'carte undefined');
		$this->assertEquals($expected, $result['null'], 'carte null');

	}

	/**
	 * Les octets que le module scelle avec une carte, relus par le serveur, ont la forme scellée que `isCanonical()`
	 * accepte, et le serveur y retrouve le sceau du module.
	 */
	public function testDeviceSealWithCheckoutIsAccepted(): void {

		$secret = str_repeat('0123456789abcdef', 4);

		$content = $this->getVector();
		$content['payments'][1]['checkout'] = 41;

		$result = $this->evaluate(['secret' => $secret, 'content' => $content, 'key' => $content['key'], 'id' => 4321, 'sequence' => 7]);

		$contentRead = json_decode($result['canonical'], TRUE, flags: JSON_THROW_ON_ERROR);

		$this->assertTrue(MarketDeviceLib::isCanonical($contentRead), 'la forme scellée par le module');
		$this->assertEquals(41, $contentRead['payments'][1]['checkout'], 'l\'id de l\'envoi est scellé');
		$this->assertEquals(MarketDeviceLib::seal($secret, $contentRead), $result['seal'], 'le serveur retrouve le sceau du module');

	}

}
?>
