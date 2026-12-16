<?php
namespace selling;

/**
 * Ce que l'envoi d'un appareil de caisse refuse, champ par champ, et ce qu'un refus laisse en base : rien.
 * Un appareil hors ligne renvoie sa file telle quelle jusqu'à ce qu'elle passe, donc un envoi refusé qui
 * aurait écrit un appareil, avancé une séquence ou posé une alerte fausserait tous les envois suivants.
 *
 * Les envois acceptés et leurs alertes sont dans `MarketDevice`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceInput
 */
class MarketDeviceInputTest extends MarketDeviceFixtureTest {

	const KEY = '5d6e7f80-91a2-4b3c-8d4e-5f60718293a4';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché ouvert, où l'appareil du décor a pris son service : un refus ne doit pas le faire bouger. */
	protected function openMarket(): Sale {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$this->takeService($eSaleMarket, self::KEY);

		return $eSaleMarket;

	}

	protected function getInput(int $sequence, array $more = []): array {

		return $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 08:15:00',
		];

	}

	/**
	 * Chaque envoi fautif par un seul champ, avec le fail qui le refuse. La séquence est passée par le cas
	 * pour qu'un même tableau serve sur un appareil neuf et sur un appareil qui en est à sa troisième vente.
	 *
	 * Le contenu de la vente se refuse avant que son sceau soit vérifié : un contenu fautif porte un sceau bien
	 * formé, que rien ne calcule, la forme scellée n'existant pas pour lui.
	 *
	 * @return array<string, array{string, array}>
	 */
	protected function getRefusedInputs(Sale $eSaleMarket, int $sequence): array {

		$chainHash = MarketDeviceLib::chain(NULL, $sequence);

		$seal = str_repeat('0', 64);
		$item = $this->seal($eSaleMarket, $this->getInput($sequence))['items'][0];
		$payment = ['method' => $this->getMethod()['id'], 'amount' => $item['price']];

		$itemsOverLimit = [];

		for($position = 1; $position <= SellingSetting::MARKET_SALE_ITEMS + 1; $position++) {
			$itemsOverLimit[] = ['parent' => $position] + $item;
		}

		return [
			'sceau absent' => ['Sale::marketSeal.required', ['marketSeal' => NULL]],
			'sceau vide' => ['Sale::marketSeal.required', ['marketSeal' => '']],
			'sceau de 63 caractères' => ['Sale::marketSeal.check', ['marketSeal' => substr($seal, 0, 63)]],
			'sceau en majuscules' => ['Sale::marketSeal.hmac', ['marketSeal' => str_repeat('A', 64)]],
			'sceau non hexadécimal' => ['Sale::marketSeal.hmac', ['marketSeal' => str_repeat('g', 64)]],
			'sceau en entier' => ['Sale::marketSeal.string', ['marketSeal' => 12]],
			'lignes absentes' => ['Sale::market.items', ['items' => NULL, 'marketSeal' => $seal]],
			'aucune ligne' => ['Sale::market.items', ['items' => [], 'marketSeal' => $seal]],
			'lignes en objet' => ['Sale::market.items', ['items' => ['tomates' => $item], 'marketSeal' => $seal]],
			'lignes au-delà du plafond' => ['Sale::market.items', ['items' => $itemsOverLimit, 'marketSeal' => $seal]],
			'article en double' => ['Sale::market.items', ['items' => [$item, $item], 'marketSeal' => $seal]],
			'article absent' => ['Sale::market.items', ['items' => [array_diff_key($item, array_flip(['parent']))], 'marketSeal' => $seal]],
			'valeur déduite inconnue' => ['Sale::market.items', ['items' => [['locked' => 'total'] + $item], 'marketSeal' => $seal]],
			'quantité en décimal' => ['Sale::market.items', ['items' => [['number' => 1.5] + $item], 'marketSeal' => $seal]],
			'quantité en texte' => ['Sale::market.items', ['items' => [['number' => '10000'] + $item], 'marketSeal' => $seal]],
			'prix unitaire en décimal' => ['Sale::market.items', ['items' => [['unitPrice' => 30000.5] + $item], 'marketSeal' => $seal]],
			'montant de ligne nul' => ['Sale::market.items', ['items' => [['price' => NULL] + $item], 'marketSeal' => $seal]],
			'conditionnement en texte' => ['Sale::market.items', ['items' => [['packaging' => '1'] + $item], 'marketSeal' => $seal]],
			'ligne en entier' => ['Sale::market.items', ['items' => [12], 'marketSeal' => $seal]],
			'règlements absents' => ['Sale::market.payments', ['payments' => NULL, 'marketSeal' => $seal]],
			'aucun règlement' => ['Sale::market.payments', ['payments' => [], 'marketSeal' => $seal]],
			'règlements au-delà du plafond' => ['Sale::market.payments', ['payments' => array_fill(0, SellingSetting::MARKET_SALE_PAYMENTS + 1, $payment), 'marketSeal' => $seal]],
			'montant réglé en texte' => ['Sale::market.payments', ['payments' => [['amount' => '300'] + $payment], 'marketSeal' => $seal]],
			'moyen en texte' => ['Sale::market.payments', ['payments' => [['method' => (string)$payment['method']] + $payment], 'marketSeal' => $seal]],
			'remise en pourcentage en texte' => ['Sale::market.discount', ['discountPercent' => '0', 'marketSeal' => $seal]],
			'remise en pourcentage précédée d\'une espace' => ['Sale::market.discount', ['discountPercent' => ' 0', 'marketSeal' => $seal]],
			'remise en valeur précédée d\'une espace' => ['Sale::market.discount', ['discountValue' => ' 0', 'marketSeal' => $seal]],
			'remise en valeur absente' => ['Sale::market.discount', ['discountValue' => NULL, 'marketSeal' => $seal]],
			'remise en valeur décimale' => ['Sale::market.discount', ['discountValue' => 1.5, 'marketSeal' => $seal]],
			'arrondi en entier' => ['Sale::market.discount', ['round' => 0, 'marketSeal' => $seal]],
			'arrondi absent' => ['Sale::market.discount', ['round' => NULL, 'marketSeal' => $seal]],
			'client nul' => ['Sale::market.customer', ['customer' => NULL, 'marketSeal' => $seal]],
			'client à zéro' => ['Sale::market.customer', ['customer' => 0, 'marketSeal' => $seal]],
			'client négatif' => ['Sale::market.customer', ['customer' => -1, 'marketSeal' => $seal]],
			'client en texte' => ['Sale::market.customer', ['customer' => '12', 'marketSeal' => $seal]],
			'client décimal' => ['Sale::market.customer', ['customer' => 1.5, 'marketSeal' => $seal]],
			'séquence à zéro' => ['Sale::marketSequence.check', ['marketSequence' => 0]],
			'séquence négative' => ['Sale::marketSequence.check', ['marketSequence' => -1]],
			'séquence en texte' => ['Sale::marketSequence.check', ['marketSequence' => 'douze']],
			'séquence vide' => ['Sale::marketSequence.required', ['marketSequence' => '']],
			'séquence nulle' => ['Sale::marketSequence.required', ['marketSequence' => NULL]],
			'séquence décimale' => ['Sale::marketSequence.check', ['marketSequence' => '1.5']],
			'séquence entière écrite en décimal' => ['Sale::marketSequence.check', ['marketSequence' => '3.0']],
			'séquence en décimal JSON' => ['Sale::marketSequence.check', ['marketSequence' => 1.5]],
			'séquence en notation scientifique' => ['Sale::marketSequence.check', ['marketSequence' => '1e3']],
			'séquence coupée d\'une espace' => ['Sale::marketSequence.check', ['marketSequence' => '1 2']],
			'séquence suivie de lettres' => ['Sale::marketSequence.check', ['marketSequence' => '1abc']],
			'séquence négative en texte' => ['Sale::marketSequence.check', ['marketSequence' => '-1']],
			'séquence en booléen' => ['Sale::marketSequence.check', ['marketSequence' => TRUE]],
			'séquence à la borne de la colonne' => ['Sale::marketSequence.last', ['marketSequence' => $this->getSequenceMax() + 1]],
			'séquence au-delà de la colonne' => ['Sale::marketSequence.check', ['marketSequence' => $this->getSequenceMax() + 2]],
			'clé de 35 caractères' => ['MarketDevice::key.check', ['key' => substr(self::KEY, 0, 35)]],
			'clé de 37 caractères' => ['MarketDevice::key.check', ['key' => self::KEY.'0']],
			'clé non ascii' => ['MarketDevice::key.check', ['key' => '5d6e7f80-91a2-4b3c-8d4e-5f60718293é']],
			'clé en majuscules' => ['MarketDevice::key.uuid', ['key' => strtoupper(self::KEY)]],
			'clé vide' => ['MarketDevice::key.check', ['key' => '']],
			'clé d\'un uuid v1' => ['MarketDevice::key.uuid', ['key' => '5d6e7f80-91a2-1b3c-8d4e-5f60718293a4']],
			'clé sans tirets' => ['MarketDevice::key.uuid', ['key' => '5d6e7f8091a24b3c8d4e5f60718293a40000']],
			'maillon de 63 caractères' => ['Sale::marketChainHash.check', ['marketChainHash' => substr($chainHash, 0, 63)]],
			'maillon de 65 caractères' => ['Sale::marketChainHash.check', ['marketChainHash' => $chainHash.'0']],
			'maillon en majuscules' => ['Sale::marketChainHash.sha256', ['marketChainHash' => strtoupper($chainHash)]],
			'maillon non hexadécimal' => ['Sale::marketChainHash.sha256', ['marketChainHash' => str_repeat('g', 64)]],
			'heure illisible' => ['Sale::soldAt.check', ['soldAt' => 'ce matin']],
			'heure ISO avec T' => ['Sale::soldAt.check', ['soldAt' => \Clock::date().'T08:15:00']],
			'heure ISO avec fuseau' => ['Sale::soldAt.check', ['soldAt' => \Clock::date().'T08:15:00+02:00']],
			'heure ISO en UTC' => ['Sale::soldAt.check', ['soldAt' => \Clock::date().'T08:15:00Z']],
			'heure sans secondes' => ['Sale::soldAt.check', ['soldAt' => \Clock::date().' 08:15']],
			'date sans heure' => ['Sale::soldAt.check', ['soldAt' => \Clock::date()]],
			'heure à 24:00:00' => ['Sale::soldAt.check', ['soldAt' => \Clock::date().' 24:00:00']],
			'29 février d\'une année ordinaire' => ['Sale::soldAt.check', ['soldAt' => '2027-02-29 08:15:00']],
			'31 avril' => ['Sale::soldAt.check', ['soldAt' => '2026-04-31 08:15:00']],
			'heure en horodatage' => ['Sale::soldAt.check', ['soldAt' => '1791792000']],
			'heure nulle' => ['Sale::soldAt.required', ['soldAt' => NULL]],
			'heure vide' => ['Sale::soldAt.required', ['soldAt' => '']],
			'attente négative' => ['MarketDevice::pending.check', ['pending' => -1]],
			'attente au-delà de la colonne' => ['MarketDevice::pending.check', ['pending' => MarketDevice::model()->getPropertyRange('pending')[1] + 1]],
			'attente en texte' => ['MarketDevice::pending.check', ['pending' => 'beaucoup']],
			'attente décimale' => ['MarketDevice::pending.check', ['pending' => '2.5']],
			'attente entière écrite en décimal' => ['MarketDevice::pending.check', ['pending' => '3.0']],
			'attente en décimal JSON' => ['MarketDevice::pending.check', ['pending' => 2.5]],
			'attente en notation scientifique' => ['MarketDevice::pending.check', ['pending' => '1e2']],
			'attente coupée d\'une espace' => ['MarketDevice::pending.check', ['pending' => '2 5']],
			'attente en booléen' => ['MarketDevice::pending.check', ['pending' => TRUE]],
			'maillon à FALSE' => ['Sale::marketChainHash.string', ['marketChainHash' => FALSE]],
			'maillon à TRUE' => ['Sale::marketChainHash.string', ['marketChainHash' => TRUE]],
			'maillon en entier' => ['Sale::marketChainHash.string', ['marketChainHash' => 12]],
			'maillon en décimal' => ['Sale::marketChainHash.string', ['marketChainHash' => 0.5]],
		];

	}

	/**
	 * La plus haute séquence acceptée : la borne du schéma moins un, pour que la séquence attendue de la vente
	 * suivante tienne encore dans la colonne de l'alerte. La borne se lit dans le schéma.
	 */
	protected function getSequenceMax(): int {
		return Sale::model()->getPropertyRange('marketSequence')[1] - 1;
	}

	/** Les ventes de caisse du marché, les appareils et les alertes : ce qu'un envoi peut écrire. */
	protected function countWritten(Sale $eSaleMarket): array {

		return [
			'ventes' => Sale::model()->whereMarketParent($eSaleMarket)->count(),
			'appareils' => MarketDevice::model()->whereMarket($eSaleMarket)->count(),
			'alertes' => MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(),
		];

	}

	protected function getDevice(Sale $eSaleMarket): MarketDevice {

		return MarketDevice::model()
			->select(['sequence', 'chainHash', 'pending'])
			->whereMarket($eSaleMarket)
			->whereKey(self::KEY)
			->get();

	}

	public function testRefusedSendWritesNothing(): void {

		$eSaleMarket = $this->openMarket();

		foreach($this->getRefusedInputs($eSaleMarket, 1) as $case => [$fail, $more]) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, $more));

			$this->assertTrue($eSale->empty(), $case.' : l\'envoi ne rend pas de vente');
			$this->assertTrue($fw->has($fail), $case.' : attendu '.$fail.', reçu '.json_encode($fw->get()));
			$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket), $case);

		}

	}

	public function testRefusedSendLeavesAKnownDeviceUntouched(): void {

		$eSaleMarket = $this->openMarket();

		$chainHash1 = MarketDeviceLib::chain(NULL, 1);
		$chainHash2 = MarketDeviceLib::chain($chainHash1, 2);

		foreach([[1, $chainHash1], [2, $chainHash2]] as [$sequence, $chainHash]) {

			$fw = new \FailWatch();
			$this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['marketChainHash' => $chainHash, 'pending' => 6]));
			$this->assertTrue($fw->ok(), json_encode($fw->get()));

		}

		$before = $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']);

		$this->assertEquals(['sequence' => 2, 'chainHash' => $chainHash2, 'pending' => 6], $before);

		foreach($this->getRefusedInputs($eSaleMarket, 3) as $case => [$fail, $more]) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(3, $more + ['pending' => 9]));

			$this->assertTrue($eSale->empty(), $case.' : l\'envoi ne rend pas de vente');
			$this->assertTrue($fw->has($fail), $case.' : attendu '.$fail.', reçu '.json_encode($fw->get()));
			$this->assertEquals($before, $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']), $case.' : l\'appareil connu ne bouge pas');
			$this->assertEquals(['ventes' => 2, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket), $case);

		}

	}

	public function testRefusedSendAnswers400ThroughTheApi(): void {

		$eSaleMarket = $this->openMarket();

		foreach($this->getRefusedInputs($eSaleMarket, 1) as $case => [$fail, $more]) {

			$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, $more)));

			$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));
			$this->assertEquals([$fail], array_column($response['body'], 'code'), $case);

		}

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Une vente envoyée sans son heure est refusée, jamais datée de l'heure d'arrivée : renvoyée le lendemain,
	 * elle tomberait sur un autre jour que celui du marché.
	 */
	public function testSendWithoutSoldAtAnswers400ThroughTheApi(): void {

		$eSaleMarket = $this->openMarket();

		$input = $this->getInput(1);
		unset($input['soldAt']);

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $input));

		$this->assertEquals(400, $response['status'], json_encode($response['body']));
		$this->assertEquals(['Sale::soldAt.required'], array_column($response['body'], 'code'));
		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));
		$this->assertEquals(['sequence' => 0, 'chainHash' => NULL, 'pending' => 0], $this->getDevice($eSaleMarket)->extracts(['sequence', 'chainHash', 'pending']));

	}

	/**
	 * Un corps JSON porte des types qu'un formulaire ne poste pas. Aucun ne doit traverser la validation
	 * jusqu'à une erreur de type, qui répondrait 500 : l'appareil la prendrait pour une panne et renverrait
	 * sans fin une vente que le serveur ne prendra jamais.
	 */
	public function testWrongJsonTypeAnswers400(): void {

		$eSaleMarket = $this->openMarket();

		$cases = [
			'clé en tableau' => ['key' => [self::KEY]],
			'clé en objet' => ['key' => ['value' => self::KEY]],
			'clé en booléen' => ['key' => TRUE],
			'clé en entier' => ['key' => 12],
			'séquence en tableau' => ['marketSequence' => [1]],
			'séquence en booléen' => ['marketSequence' => TRUE],
			'séquence en hexadécimal' => ['marketSequence' => '0x1A'],
			'maillon en tableau' => ['marketChainHash' => [MarketDeviceLib::chain(NULL, 1)]],
			'maillon en entier' => ['marketChainHash' => 12],
			'maillon en booléen' => ['marketChainHash' => TRUE],
			'heure en tableau' => ['soldAt' => [\Clock::date().' 08:15:00']],
			'heure en entier' => ['soldAt' => 1791792000],
			'heure en booléen' => ['soldAt' => TRUE],
			'attente en tableau' => ['pending' => [0]],
			'sceau en tableau' => ['marketSeal' => [str_repeat('0', 64)]],
			'lignes en texte' => ['items' => 'tomates', 'marketSeal' => str_repeat('0', 64)],
			'ligne en tableau de tableaux' => ['items' => [[[1]]], 'marketSeal' => str_repeat('0', 64)],
			'règlements en booléen' => ['payments' => TRUE, 'marketSeal' => str_repeat('0', 64)],
			'remise en tableau' => ['discountPercent' => [0], 'marketSeal' => str_repeat('0', 64)],
		];

		foreach($cases as $case => $more) {

			try {

				$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(1, $more)));

				$this->assertEquals(400, $response['status'], $case.' : '.json_encode($response['body']));

			} catch(\Throwable $e) {
				$this->assertTrue(FALSE, $case.' lève '.get_class($e).' au lieu de répondre 400 : '.$e->getMessage());
			}

		}

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	public function testMarketOfTheBodyIsChecked(): void {

		$eSaleMarket = $this->openMarket();

		$missing = $this->callApi('POST', 'marketSale', body: $this->seal($eSaleMarket, $this->getInput(1)));
		$this->assertEquals(400, $missing['status'], json_encode($missing['body']));
		$this->assertEquals('missing_market', $missing['body'][0]['code'] ?? NULL);

		foreach(['nul' => NULL, 'à zéro' => 0, 'négatif' => -$eSaleMarket['id'], 'en texte' => 'marché', 'en tableau' => [$eSaleMarket['id']], 'en booléen' => TRUE] as $case => $market) {

			try {

				$response = $this->callApi('POST', 'marketSale', body: ['market' => $market] + $this->seal($eSaleMarket, $this->getInput(1)));

				$this->assertEquals(404, $response['status'], 'marché '.$case.' : '.json_encode($response['body']));

			} catch(\Throwable $e) {
				$this->assertTrue(FALSE, 'marché '.$case.' lève '.get_class($e).' au lieu de répondre 404 : '.$e->getMessage());
			}

		}

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Un nombre entouré d'espaces se lit rogné (\Filter::normalize()) : « 1 » vaut 1 pour la séquence comme pour
	 * l'attente. La chaîne signée n'en dépend pas, le sceau reprenant la séquence construite, entière, et le rejeu se
	 * jugeant sur cet entier : la même vente renvoyée sans les espaces reste un rejeu, sans vente de plus.
	 */
	public function testSpacedNumbersAreTrimmed(): void {

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['marketSequence' => ' 1', 'pending' => '2 ']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(1, $eSale['marketSequence']);
		$this->assertEquals(['sequence' => 1, 'pending' => 2], $this->getDevice($eSaleMarket)->extracts(['sequence', 'pending']));

		$eSaleReplayed = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['pending' => 2]));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSaleReplayed['replayed'], 'la même vente sans les espaces est un rejeu');
		$this->assertEquals($eSale['id'], $eSaleReplayed['id']);
		$this->assertEquals(['ventes' => 1, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket), 'l\'espace ne fabrique pas de vente de plus');

	}

	/**
	 * « 1 000 » se lit 1000, en séquence comme en attente : c'est la lecture que build() fait de tout entier posté
	 * (\Filter::normalize()), et la caisse n'en a pas d'autre, build() étant le seul point de validation, partagé
	 * avec l'API. Elle ne fausse rien : le sceau couvre l'entier construit, donc deux corps qui disent deux nombres
	 * ne partagent jamais un sceau, et « 1 000 » scellé pour 1000 est la vente 1000. Comme tout saut de séquence,
	 * elle pose son alerte.
	 */
	public function testThousandsSeparatorIsRead(): void {

		$eSaleMarket = $this->openMarket();

		$input = $this->seal($eSaleMarket, $this->getInput(1000, ['pending' => 1000]));
		$input['marketSequence'] = '1 000';
		$input['pending'] = '1 000';

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $input);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(1000, $eSale['marketSequence']);
		$this->assertEquals(['sequence' => 1000, 'pending' => 1000], $this->getDevice($eSaleMarket)->extracts(['sequence', 'pending']));
		$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), 'le sceau de 1000 vaut pour « 1 000 »');

		$eMarketDeviceAlert = MarketDeviceAlert::model()
			->select(['reason', 'sequenceExpected', 'sequenceReceived'])
			->whereMarket($eSaleMarket)
			->get();

		$this->assertEquals(
			['reason' => MarketDeviceAlert::SEQUENCE_GAP, 'sequenceExpected' => 1, 'sequenceReceived' => 1000],
			$eMarketDeviceAlert->extracts(['reason', 'sequenceExpected', 'sequenceReceived'])
		);

	}

	/**
	 * La remise et l'arrondi entrent dans la forme scellée tels que le corps les porte, sans passer par build()
	 * (MarketDeviceLib::buildContent()) : rognés, ils feraient sceller deux corps différents sous la même forme.
	 * Une remise entourée d'espaces se refuse donc avant le sceau, en `market.discount`, et ne finit jamais mise
	 * de côté en SEAL_INVALID : la vente reste sur l'appareil, qui la renvoie corrigée.
	 */
	public function testSpacedDiscountIsRefusedBeforeTheSeal(): void {

		$eSaleMarket = $this->openMarket();

		foreach(['discountPercent', 'discountValue'] as $property) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, [$property => ' 0']));

			$this->assertTrue($eSale->empty(), $property);
			$this->assertEquals([['selling', 'Sale::market.discount']], array_map(fn(array $fail): array => array_slice($fail, 0, 2), $fw->get()), $property.' : le seul refus, celui du contenu');
			$this->assertEquals(0, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->count(), $property.' : rien n\'est mis de côté');
			$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket), $property);

		}

	}

	public function testHighestSequenceIsAccepted(): void {

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($this->getSequenceMax()));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($this->getSequenceMax(), $eSale['marketSequence']);
		$this->assertEquals($this->getSequenceMax(), $this->getDevice($eSaleMarket)['sequence']);

		$eMarketDeviceAlert = MarketDeviceAlert::model()
			->select(['reason', 'sequenceExpected', 'sequenceReceived'])
			->whereMarket($eSaleMarket)
			->get();

		$this->assertEquals(
			['reason' => MarketDeviceAlert::SEQUENCE_GAP, 'sequenceExpected' => 1, 'sequenceReceived' => $this->getSequenceMax()],
			$eMarketDeviceAlert->extracts(['reason', 'sequenceExpected', 'sequenceReceived'])
		);

	}

	/**
	 * Un appareil arrivé à la plus haute séquence n'en a plus de suivante. Une vente restée dans sa file arrive
	 * encore après la clôture : elle est mise de côté sans que la séquence attendue, qui dépasse alors la borne de
	 * la colonne, ne fasse rien lever.
	 */
	public function testLateSaleAfterTheHighestSequenceIsSetAside(): void {

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();
		$this->sendFromDevice($eSaleMarket, $this->getInput($this->getSequenceMax()));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		// Le trou de la première vente, envoyée à la plus haute séquence
		$alerts = MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count();

		try {

			$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(7)));

			$this->assertEquals(202, $response['status'], json_encode($response['body']));
			$this->assertEquals(7, $response['body']['setAside']['marketSequence'] ?? NULL);

		} catch(\Throwable $e) {
			$this->assertTrue(FALSE, 'la vente en retard lève '.get_class($e).' : '.$e->getMessage());
		}

		$this->assertEquals($alerts, MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count(), 'une vente en retard ne lève rien');
		$this->assertEquals($this->getSequenceMax(), $this->getDevice($eSaleMarket)['sequence'], 'et ne fait pas reculer l\'appareil');

	}

	/**
	 * Une séquence sans clé d'appareil est un envoi d'appareil amputé de sa clé. Pris pour un encaissement
	 * en ligne, il ouvrirait une vente neuve à chaque renvoi, sans que rien ne les rapproche.
	 */
	public function testSequenceWithoutKeyIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		$input = $this->getInput(1);
		unset($input['key']);

		$cases = [
			'clé absente' => $input,
			'clé nulle' => $input + ['key' => NULL],
			'séquence seule' => ['marketSequence' => 1],
			'attente seule' => ['pending' => 0],
			'maillon seul' => ['marketChainHash' => MarketDeviceLib::chain(NULL, 1)],
			'heure seule' => ['soldAt' => \Clock::date().' 08:15:00'],
			'client seul' => ['customer' => 12],
		];

		foreach($cases as $case => $inputCase) {

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $inputCase);

			$this->assertTrue($eSale->empty(), $case.' : un champ d\'appareil sans clé n\'ouvre pas de vente');
			$this->assertTrue($fw->has('MarketDevice::key.required'), $case.' : '.json_encode($fw->get()));

		}

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $input));
		$this->assertEquals(400, $response['status'], json_encode($response['body']));

		// Le formulaire du web ne poste que le marché et le menu : il reste un encaissement en ligne
		$fw = new \FailWatch();
		$eSale = $this->sendFromDevice($eSaleMarket, ['id' => (string)$eSaleMarket['id'], 'menu' => '1', 'key' => NULL, 'soldAt' => NULL]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists());
		$this->assertEquals(['ventes' => 1, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	public function testKeyWithoutSequenceIsRefused(): void {

		$eSaleMarket = $this->openMarket();

		$input = $this->getInput(1);
		unset($input['marketSequence']);

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $input);

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('Sale::marketSequence.required'), json_encode($fw->get()));

		$fw = new \FailWatch();

		// La clé seule, comme un appareil qui n'enverrait que son identité
		$eSale = $this->sendFromDevice($eSaleMarket, ['key' => self::KEY]);

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->ko(), json_encode($fw->get()));

		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	/** Un champ vide ou absent vaut « rien d'envoyé » : l'appareil naît sans attente, la vente sans maillon. */
	public function testEmptyOptionalFieldsAreTakenAsAbsent(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, ['key' => self::KEY, 'marketSequence' => '1', 'marketChainHash' => '', 'soldAt' => \Clock::date().' 09:00:00']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(
			['marketSequence' => 1, 'marketChainHash' => NULL, 'soldAt' => \Clock::date().' 09:00:00'],
			Sale::model()->select(['marketSequence', 'marketChainHash', 'soldAt'])->whereId($eSale['id'])->get()->extracts(['marketSequence', 'marketChainHash', 'soldAt'])
		);

		$eMarketDevice = MarketDevice::model()
			->select(['pending', 'sequence', 'chainHash', 'user', 'structure'])
			->whereMarket($eSaleMarket)
			->get();

		$this->assertEquals(['pending' => 0, 'sequence' => 1, 'chainHash' => NULL], $eMarketDevice->extracts(['pending', 'sequence', 'chainHash']));
		$this->assertEquals($this->getAdmin()['id'], $eMarketDevice['user']['id'], 'l\'appareil est rattaché à celui qui a pris le service');
		$this->assertEquals($this->eStructure['id'], $eMarketDevice['structure']['id']);

		// L'heure fait exception : vide, elle est absente, et une vente sans heure est refusée
		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, ['key' => self::KEY, 'marketSequence' => '2', 'soldAt' => '']);

		$this->assertTrue($eSale->empty(), 'une heure vide ne rend pas de vente');
		$this->assertTrue($fw->has('Sale::soldAt.required'), json_encode($fw->get()));

		// L'attente aussi : vide, elle est refusée, seule son absence vaut 0
		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, ['key' => self::KEY, 'marketSequence' => '2', 'pending' => '', 'soldAt' => \Clock::date().' 09:00:00']);

		$this->assertTrue($eSale->empty(), 'une attente vide ne rend pas de vente');
		$this->assertTrue($fw->has('MarketDevice::pending.check'), json_encode($fw->get()));

	}

	/** L'heure gardée telle quelle ne vient que de `soldAt` : l'appareil n'a pas de champ pour l'écrire à part. */
	public function testSaleTimeAsSentOnlyComesFromSoldAt(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$eSaleMarket = $this->openMarket();

		$forged = \Clock::date().' 07:00:00';
		$ahead = \Clock::date().' 12:10:00';

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => NULL, 'marketSoldAt' => $forged]));

		$this->assertTrue($eSale->empty(), 'sans `soldAt`, l\'heure envoyée sous l\'autre nom ne le remplace pas');
		$this->assertTrue($fw->has('Sale::soldAt.required'), json_encode($fw->get()));

		$eSaleAhead = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => $ahead, 'marketSoldAt' => $forged]));

		$this->assertEquals($ahead, Sale::model()->whereId($eSaleAhead['id'])->getValue('marketSoldAt'), 'avec `soldAt`, c\'est lui qui est gardé');

	}

	public function testTwoInvalidFieldsAreBothReported(): void {

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		$this->sendFromDevice($eSaleMarket, $this->getInput(0, ['key' => 'appareil', 'soldAt' => 'ce matin', 'pending' => -1]));

		foreach(['MarketDevice::key.check', 'MarketDevice::pending.check', 'Sale::marketSequence.check', 'Sale::soldAt.check'] as $fail) {
			$this->assertTrue($fw->has($fail), $fail.' : '.json_encode(array_column($fw->get(), 1)));
		}

		$response = $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $this->getInput(0, ['key' => 'appareil'])));

		$this->assertEquals(400, $response['status']);
		$this->assertEquals(2, count($response['body']), 'les deux erreurs sont rendues : '.json_encode($response['body']));
		$this->assertEquals(['ventes' => 0, 'appareils' => 1, 'alertes' => 0], $this->countWritten($eSaleMarket));

	}

	/**
	 * Un marché de la veille : une heure du jour d'envoi, antérieure à l'envoi, est gardée, le poste encore ouvert
	 * ayant vendu après minuit (décidé le 2026-10-18).
	 */
	public function testSoldAtAfterTheMarketDayIsKept(): void {

		$date = \Clock::date();
		$yesterday = date('Y-m-d', strtotime($date.' - 1 DAY'));

		$this->setClock($date.' 12:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => $yesterday]);

		$this->takeService($eSaleMarket, self::KEY);

		foreach([1 => [$date.' 09:00:00', $date.' 09:00:00'], 2 => [$yesterday.' 09:00:00', $yesterday.' 09:00:00']] as $sequence => [$soldAt, $expected]) {

			$fw = new \FailWatch();
			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => $soldAt]));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertEquals($expected, $eSale['soldAt'], 'séquence '.$sequence);

		}

	}

	public function testSoldAtOfALeapDayIsKept(): void {

		$this->setClock('2028-02-29 12:00:00');

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => '2028-02-29 09:30:00']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals('2028-02-29 09:30:00', $eSale['soldAt']);

	}

	/** La borne est la journée du marché et l'heure d'envoi, à la seconde. */
	public function testSoldAtBoundsAreInclusiveToTheSecond(): void {

		$this->setClock(\Clock::date().' 12:00:00');

		$date = \Clock::date();
		$yesterday = date('Y-m-d', strtotime($date.' - 1 DAY'));
		$tomorrow = date('Y-m-d', strtotime($date.' + 1 DAY'));

		$eSaleMarket = $this->openMarket();

		$cases = [
			'première seconde de la journée' => [$date.' 00:00:00', $date.' 00:00:00'],
			'seconde de l\'envoi' => [$date.' 12:00:00', $date.' 12:00:00'],
			'seconde qui suit l\'envoi' => [$date.' 12:00:01', $date.' 12:00:00'],
			'dernière seconde de la veille' => [$yesterday.' 23:59:59', $date.' 12:00:00'],
			'première seconde du lendemain, à venir' => [$tomorrow.' 00:00:00', $date.' 12:00:00'],
			'dans dix ans' => ['2036-10-12 08:15:00', $date.' 12:00:00'],
			'29 février d\'une année bissextile, hors de la journée' => ['2028-02-29 08:15:00', $date.' 12:00:00'],
			'date nulle' => ['0000-00-00 00:00:00', NULL],
		];

		$sequence = 0;

		foreach($cases as $case => [$soldAt, $expected]) {

			$sequence++;

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => $soldAt]));

			if($expected === NULL) {
				$this->assertTrue($fw->has('Sale::soldAt.check'), $case.' : '.json_encode($fw->get()));
				$sequence--;
			} else {
				$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));
				$this->assertEquals($expected, $eSale['soldAt'] ?? NULL, $case);
			}

		}

	}

	/**
	 * Le jour du marché marque le début de la fenêtre, pas sa fin : la première seconde du lendemain d'un marché de
	 * la veille est gardée, la dernière seconde de l'avant-veille ne l'est pas.
	 */
	public function testSoldAtWindowStartsAtTheMarketDay(): void {

		$date = \Clock::date();
		$yesterday = date('Y-m-d', strtotime($date.' - 1 DAY'));
		$beforeYesterday = date('Y-m-d', strtotime($date.' - 2 DAY'));

		$this->setClock($date.' 12:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => $yesterday]);

		$this->takeService($eSaleMarket, self::KEY);

		$cases = [
			1 => [$yesterday.' 00:00:00', $yesterday.' 00:00:00'],
			2 => [$date.' 00:00:00', $date.' 00:00:00'],
			3 => [$beforeYesterday.' 23:59:59', $date.' 12:00:00'],
		];

		foreach($cases as $sequence => [$soldAt, $expected]) {

			$fw = new \FailWatch();
			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => $soldAt]));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertEquals($expected, $eSale['soldAt'], 'séquence '.$sequence);

		}

	}

	/** Une vente de nuit, à 1 h le lendemain du marché, envoyée à 9 h : elle garde 1 h, et se règle ce jour-là. */
	public function testSoldAtTheNightAfterTheMarketIsKept(): void {

		$this->setClock('2026-10-11 09:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);

		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();
		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => '2026-10-11 01:00:00']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(
			['soldAt' => '2026-10-11 01:00:00', 'marketSoldAt' => '2026-10-11 01:00:00'],
			Sale::model()->select(['soldAt', 'marketSoldAt'])->whereId($eSale['id'])->get()->extracts(['soldAt', 'marketSoldAt'])
		);

		$paidAt = \payment\Payment::model()
			->whereSale($eSale)
			->getColumn('paidAt');

		$this->assertEquals(['2026-10-11'], array_map(fn(string $value) => substr($value, 0, 10), $paidAt), 'le règlement est daté du jour où la vente a eu lieu');

	}

	/** Une heure à venir prend l'heure d'envoi, et l'heure envoyée reste telle quelle à côté. */
	public function testSoldAtInTheFutureFallsBackOnTheSendTime(): void {

		$this->setClock('2026-10-11 09:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);

		$this->takeService($eSaleMarket, self::KEY);

		foreach([1 => '2026-10-11 09:00:01', 2 => '2026-10-12 08:00:00'] as $sequence => $soldAt) {

			$fw = new \FailWatch();
			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => $soldAt]));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertEquals(
				['soldAt' => '2026-10-11 09:00:00', 'marketSoldAt' => $soldAt],
				Sale::model()->select(['soldAt', 'marketSoldAt'])->whereId($eSale['id'])->get()->extracts(['soldAt', 'marketSoldAt']),
				'séquence '.$sequence
			);

		}

	}

	/** Une heure antérieure au jour du marché prend l'heure d'envoi. */
	public function testSoldAtBeforeTheMarketDayFallsBackOnTheSendTime(): void {

		$this->setClock('2026-10-10 12:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);

		$this->takeService($eSaleMarket, self::KEY);

		$fw = new \FailWatch();
		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => '2026-10-09 23:59:59']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals('2026-10-10 12:00:00', $eSale['soldAt']);

	}

	/**
	 * L'heure où la vente a été commencée la nomme, l'heure du paiement reste à côté (glaçons du 23/10, lot R5). Elle
	 * part du jour du marché comme le paiement, et ne le dépasse jamais (réserve de la sécurité du 23/10) : hors de
	 * ces bornes, et absente d'un appareil qui ne l'envoie pas, elle prend l'heure du paiement.
	 */
	public function testCreatedAtIsBoundedByThePayment(): void {

		$this->setClock('2026-10-11 09:00:00');

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING, 'deliveredAt' => '2026-10-10']);

		$this->takeService($eSaleMarket, self::KEY);

		$cases = [
			'commencée avant le paiement' => ['2026-10-11 08:51:00', '2026-10-11 08:51:00'],
			'commencée la veille, jour du marché' => ['2026-10-10 18:30:00', '2026-10-10 18:30:00'],
			'au paiement' => ['2026-10-11 08:58:00', '2026-10-11 08:58:00'],
			'après le paiement' => ['2026-10-11 08:58:01', '2026-10-11 08:58:00'],
			'à venir' => ['2026-10-11 09:00:01', '2026-10-11 08:58:00'],
			'antérieure au jour du marché' => ['2026-10-09 23:59:59', '2026-10-11 08:58:00'],
			'absente' => [NULL, '2026-10-11 08:58:00'],
			'illisible' => ['ce matin', NULL],
		];

		$sequence = 0;

		foreach($cases as $case => [$createdAt, $expected]) {

			$sequence++;

			$fw = new \FailWatch();

			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => '2026-10-11 08:58:00', 'createdAt' => $createdAt]));

			if($expected === NULL) {
				$this->assertTrue($fw->has('Sale::createdAt.check'), $case.' : '.json_encode($fw->get()));
				$sequence--;
				continue;
			}

			$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));
			$this->assertEquals(
				['createdAt' => $expected, 'soldAt' => '2026-10-11 08:58:00'],
				Sale::model()->select(['createdAt', 'soldAt'])->whereId($eSale['id'])->get()->extracts(['createdAt', 'soldAt']),
				$case
			);

		}

	}

	/**
	 * L'heure de la vente n'est bornée ni par l'ouverture ni par la clôture du marché, seulement par sa journée :
	 * une vente encaissée avant que le marché soit créé garde l'heure de l'appareil. Après la clôture, l'envoi est
	 * mis de côté avec l'heure telle que l'appareil l'a envoyée.
	 */
	public function testSoldAtIsNotBoundedByOpeningNorClosing(): void {

		$date = \Clock::date();

		$this->setClock($date.' 10:00:00');

		$eSaleMarket = $this->openMarket();

		$fw = new \FailWatch();
		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, ['soldAt' => $date.' 07:00:00']));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals($date.' 07:00:00', $eSale['soldAt'], 'avant la création du marché, le même jour');

		$this->setClock($date.' 13:00:00');

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$this->setClock($date.' 15:00:00');

		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

		foreach([2 => $date.' 13:00:00', 3 => $date.' 14:00:00'] as $sequence => $soldAt) {

			$fw = new \FailWatch();
			$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput($sequence, ['soldAt' => $soldAt]));
			$this->assertTrue($fw->ok(), json_encode($fw->get()));
			$this->assertEquals($soldAt, $eSale['eMarketDeviceSetAside']['content']['soldAt'], 'à la seconde de la clôture, puis après elle');

		}

	}

}
?>
