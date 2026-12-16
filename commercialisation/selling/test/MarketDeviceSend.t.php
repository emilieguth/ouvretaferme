<?php
namespace selling;

/**
 * L'envoi d'une vente et le rendu du poste par la session de l'appareil, sans clé d'API (chantier caisse, lot L3c).
 * `doSend` reçoit la vente par le Lib de l'API et rend toujours sa réponse, un verdict décidé ici et le service
 * relu : `received`, `setAside`, `keep` pour un refus qui laisse la vente sur l'appareil, `show` pour un refus qu'il
 * affiche. `doReturn` ne rend un poste que sous le sceau de l'appareil qui l'a pris.
 *
 * Les routes sont jouées par le routeur, au nom du compte posé en ligne, avec le corps tel que l'appareil le poste :
 * la vente en json dans le champ `sale`. Le contenu des ventes, leur sceau et leurs mises de côté sont éprouvés par
 * l'API dans `MarketDeviceSale`, la prise et le rendu en session dans `MarketDeviceSession`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceSend
 */
class MarketDeviceSendTest extends MarketDeviceFixtureTest {

	const KEY = '3e8a1c57-9b2d-4f6e-8a0c-5d7b9e1f3a24';
	const KEY_OTHER = '6b0d2f84-1a3c-4e5f-9b7d-8c2e4a6f0b13';

	const SELLER = 'decor.f1.planning@example.org';

	// Les adhésions que withdrawSellingRole() pose sous chaque route, executePage() oubliant les rôles mémorisés avant
	// elle, ou null
	private ?array $cMemberOnline = NULL;

	/** Retire à `$eUser` le rôle de vente de la structure pour les routes jouées ensuite, jusqu'à la remise de `$cMemberOnline` à null. */
	protected function withdrawSellingRole(\user\User $eUser): void {

		$this->cMemberOnline = [
			$eUser['id'] => new \Collection([
				$this->eStructure['id'] => new \structure\Member([
					'id' => 1,
					'role' => new \structure\Role(['admin' => FALSE, 'selling' => FALSE]),
				]),
			]),
		];

	}

	protected function forgetMemoization(): void {

		parent::forgetMemoization();

		if($this->cMemberOnline !== NULL) {
			new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline')->setValue(NULL, $this->cMemberOnline);
		}

	}

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	protected function getInput(int $sequence, array $input = []): array {

		return $input + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		];

	}

	protected function countSales(Sale $eSaleMarket): int {
		return Sale::model()->whereMarketParent($eSaleMarket)->count();
	}

	protected function getDevice(MarketDevice $eMarketDevice): MarketDevice {

		return MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereId($eMarketDevice)
			->get();

	}

	/**
	 * `doSend` posté comme l'appareil le poste, la vente en json, et rendu par sa vue : la réponse est ce que
	 * l'appareil lit (`verdict`, `service`), et les refus que la page lui confie. Une vente qui n'est pas un tableau
	 * se poste telle quelle, pour éprouver un corps que l'appareil n'aurait pas écrit.
	 */
	protected function send(Sale $eSaleMarket, mixed $sale, \user\User $eUser): array {

		$action = $this->executePage('doSend', [
			'market' => $eSaleMarket['id'],
			'sale' => is_string($sale) ? $sale : json_encode($sale),
		], $eUser);

		$this->assertTrue($action instanceof \ViewAction, 'doSend rend toujours sa réponse : '.get_class($action));

		return $this->render($action);

	}

	/** La réponse de la vue `doSend` et les refus que la page a posés, sous la forme que l'appareil reçoit. */
	protected function render(\ViewAction $action): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get('doSend', $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		$output = $template->pushInstructions()->getOutput();

		return [
			'verdict' => $output['verdict'],
			'sale' => $output['sale'],
			'disconnected' => $output['disconnected'],
			'denied' => $output['denied'],
			'service' => $output['service'],
			'point' => $output['point'],
			'selling' => $output['selling'],
			'shown' => ($data->fw === NULL) ? [] : array_column($data->fw->get(), 1),
			'instructions' => array_key_exists('__instructions', $output),
		];

	}

	/** Le sceau du rendu tel que l'appareil le pose, sous le secret de la prise du décor ou sous `$secret`. */
	protected function sealReturn(MarketDevice $eMarketDevice, int $sequence, ?string $secret = NULL): string {
		return MarketDeviceLib::sealReturn($secret ?? $this->getSecret($eMarketDevice['key']), $eMarketDevice, $sequence);
	}

	protected function returnSealed(MarketDevice $eMarketDevice, array $input, string $seal): \FailWatch {

		$fw = new \FailWatch();

		MarketDeviceLib::writeOrFail(fn() => MarketDeviceLib::returnServiceSealed($eMarketDevice, $input + ['pending' => 0], $seal, $this->getAdmin()));

		return $fw;

	}

	/**
	 * Une vente annulée sur le poste de caisse (lot R16) est reçue annulée : elle avance la chaîne et garde son numéro
	 * et son sceau, et ses règlements restent à payer, hors des totaux et du pointage. Son total n'a pas à valoir
	 * celui de ses règlements, et un renvoi rend la même vente.
	 */
	public function testCanceledSaleIsReceivedCanceled(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$input = $this->seal($eSaleMarket, $this->getInput(1, [
			'canceled' => TRUE,
			'payments' => [['method' => $this->getMethod()['id'], 'amount' => 100]],
		]));

		$response = $this->send($eSaleMarket, $input, $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertEquals([], $response['shown']);
		$this->assertFalse($response['point'], 'une vente annulée ne demande aucun pointage');
		$this->assertEquals(1, $response['service']['sequence'] ?? NULL, 'la chaîne avance');

		$eSale = Sale::model()
			->select(['id', 'preparationStatus', 'marketSequence', 'marketSeal', 'priceIncludingVat'])
			->whereMarketParent($eSaleMarket)
			->get();

		$this->assertEquals($response['sale'], $eSale['id']);
		$this->assertEquals(Sale::CANCELED, $eSale['preparationStatus']);
		$this->assertEquals(1, $eSale['marketSequence'], 'le numéro reste sur la vente');
		$this->assertEquals($input['marketSeal'], $eSale['marketSeal'], 'le sceau aussi');
		$this->assertEquals(3.0, $eSale['priceIncludingVat'], 'le total n\'est pas comparé à celui des règlements');

		$cPayment = \payment\Payment::model()
			->select(['amountIncludingVat', 'status'])
			->whereSale($eSale)
			->getCollection();

		$this->assertEquals([1.0], $cPayment->getColumn('amountIncludingVat'), 'le règlement scellé est gardé');
		$this->assertEquals([\payment\Payment::NOT_PAID], $cPayment->getColumn('status'), 'sans être payé');

		$eSaleMarketRead = Sale::model()
			->select(['priceIncludingVat', 'marketSales'])
			->whereId($eSaleMarket['id'])
			->get();

		$this->assertEquals([0.0, 0], [$eSaleMarketRead['priceIncludingVat'], $eSaleMarketRead['marketSales']], 'le marché ne la compte pas');

		$response = $this->send($eSaleMarket, $input, $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], 'renvoyée, elle rend la vente reçue');
		$this->assertEquals($eSale['id'], $response['sale']);
		$this->assertEquals(1, $this->countSales($eSaleMarket));
		$this->assertEquals(1, $this->getDevice($eMarketDevice)['sequence']);

	}

	/**
	 * Une annulation ne vaut que `true`, et ne porte pas de carte : une carte payée au TPE ne s'annule pas. Le refus
	 * s'affiche, rien n'est écrit et la chaîne n'avance pas.
	 */
	public function testCanceledIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$cases = [
			'faux' => ['canceled' => FALSE],
			'zéro' => ['canceled' => 0],
			'chaîne' => ['canceled' => '1'],
			'null' => ['canceled' => NULL],
			'avec une carte' => ['canceled' => TRUE, 'payments' => [['method' => $this->getMethod()['id'], 'amount' => 300, 'checkout' => 5]]],
		];

		foreach($cases as $case => $input) {

			$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, $input)), $this->getAdmin());

			$this->assertEquals('show', $response['verdict'], $case.' : '.json_encode($response));
			$this->assertEquals(['Sale::market.canceled'], $response['shown'], $case);

		}

		$this->assertEquals(0, $this->countSales($eSaleMarket));
		$this->assertEquals(0, $this->getDevice($eMarketDevice)['sequence']);

	}

	/** Les lignes d'une vente annulée se comparent comme celles d'une vente payée : sans elles, rien ne prouve la vente. */
	public function testCanceledLinesAreCompared(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, [
			'canceled' => TRUE,
			'items' => [[
				'parent' => $eItemParent['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 40000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
		])), $this->getAdmin());

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(MarketDeviceSetAside::MISMATCH, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->getValue('reason'));
		$this->assertEquals(0, $this->countSales($eSaleMarket));

	}

	/**
	 * K1, C1 et S1 : un corps illisible, un scalaire, une liste ou une clé qui n'est pas une chaîne ne passent plus
	 * pour un encaissement en ligne, sur un marché qui vend, où `createFromMarket()` écrirait la vente.
	 */
	public function testBodyWithoutKeyIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$this->assertDecorPresent(Sale::model()->whereId($eSaleMarket)->getValue('preparationStatus') === Sale::SELLING, 'un marché qui vend');

		$cases = [
			'corps illisible' => '{"key":',
			'entier' => '5',
			'chaîne' => '"5"',
			'liste vide' => '[]',
			'objet vide' => '{}',
			'clé entière' => ['key' => 5] + $this->getInput(1),
			'clé en tableau' => ['key' => ['x']] + $this->getInput(1),
		];

		foreach($cases as $case => $sale) {

			try {
				$response = $this->send($eSaleMarket, $sale, $this->getAdmin());
			} catch(\Throwable $exception) {
				$this->assertFail($case.' lève '.get_class($exception).' : '.$exception->getMessage());
				continue;
			}

			$this->assertEquals('show', $response['verdict'], $case);
			$this->assertEquals(['MarketDevice::key.required'], $response['shown'], $case);
			$this->assertTrue($response['instructions'], $case.' : le refus part avec la réponse');

		}

		$this->assertEquals(0, $this->countSales($eSaleMarket), 'aucune vente écrite');

		// La porte se juge sur le même marché : sans elle, le corps vide passe pour un encaissement en ligne
		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, [], $this->getAdmin(), acceptDeviceEngaged: TRUE);

		$this->assertTrue($fw->ok() and $eSale->exists(), 'le Lib de l\'API écrit une vente sur un corps vide : '.json_encode($fw->get()));

	}

	/** Les champs postés en formulaire, et non en json, ne sont pas une vente de l'appareil. */
	public function testFormFieldsAreRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$action = $this->executePage('doSend', [
			'market' => $eSaleMarket['id'],
			'sale' => $this->seal($eSaleMarket, $this->getInput(1)),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));

		$response = $this->render($action);

		$this->assertEquals(['MarketDevice::key.required'], $response['shown']);
		$this->assertEquals(0, $this->countSales($eSaleMarket));

	}

	/**
	 * Une vente scellée est reçue sous son service, que la réponse rend relu avec l'id de la vente ; renvoyée, elle
	 * rend la même vente, sous le même id (G3) ; un sceau faux la met de côté, sans id, hors des ventes du marché ; la vente d'un service pris par un autre compte reçoit `keep`, qui la laisse sur l'appareil.
	 */
	public function testSaleIsReceivedByTheSession(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->send($eSaleMarket, $input, $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertFalse($response['disconnected'], 'une vente reçue ne suspend pas la file');
		$this->assertEquals([], $response['shown']);
		$this->assertEquals(1, $response['service']['sequence'] ?? NULL, 'le service relu porte la vente reçue');
		$this->assertEquals(MarketDevice::OPEN, $response['service']['status'] ?? NULL);
		$this->assertTrue(array_key_exists('secret', $response['service']) === FALSE, 'jamais le secret');
		$this->assertFalse($response['point'], 'sans compte SumUp, aucun pointage à demander');

		$saleId = Sale::model()->whereMarketParent($eSaleMarket)->getValue('id');

		$this->assertEquals($saleId, $response['sale'], 'la réponse porte l\'id de la vente reçue');

		$response = $this->send($eSaleMarket, $input, $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], 'renvoyée, elle rend la vente reçue');
		$this->assertEquals($saleId, $response['sale'], 'sous le même id');
		$this->assertEquals(1, $this->countSales($eSaleMarket), 'sans seconde vente');

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2), str_repeat('ab', 32)), $this->getAdmin());

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(NULL, $response['sale'], 'une vente mise de côté n\'a pas d\'id');
		$this->assertEquals(1, $this->countSales($eSaleMarket), 'ni de place parmi les ventes du marché');
		$this->assertEquals(MarketDeviceSetAside::SEAL_INVALID, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->getValue('reason'));

		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, \user\UserLib::getByEmail(self::SELLER));

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, ['key' => self::KEY_OTHER])), $this->getAdmin());

		$this->assertEquals('keep', $response['verdict'], json_encode($response));
		$this->assertEquals(NULL, $response['sale']);
		$this->assertFalse($response['disconnected'], 'un autre compte garde la vente sans suspendre la file jusqu\'à une reconnexion');
		$this->assertEquals([], $response['shown'], 'un refus que l\'appareil garde ne s\'affiche pas');
		$this->assertEquals(1, $this->countSales($eSaleMarket));

	}

	/**
	 * La réponse dit si le marché vend encore pour l'appareil, comme la lecture du service : clôturé depuis un autre
	 * appareil, la vente envoyée ensuite est mise de côté et la réponse le dit au poste, qui relit sa page
	 * (SellingMarketDevice.leaveSelling()). Sans session, le marché n'est pas lu et la réponse n'en dit rien.
	 */
	public function testSendSaysWhenTheMarketNoLongerSells(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)), $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertTrue($response['selling'], 'le marché vend');

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)), $this->getAdmin());

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(MarketDeviceSetAside::AFTER_CLOSE, MarketDeviceSetAside::model()->whereMarket($eSaleMarket)->getValue('reason'));
		$this->assertFalse($response['selling'], 'la réponse dit au poste que le marché ne vend plus');

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(3)), new \user\User());

		$this->assertEquals(NULL, $response['selling'], 'sans session, rien n\'est dit du marché');

	}

	/** La vente déjà encaissée ne se refuse pas pour son client : la caisse la reçoit anonyme, sans rien afficher. */
	public function testSaleWithAnInactiveCustomerIsReceived(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eCustomer = $this->createCustomerIndividual();
		$this->disableCustomer($eCustomer);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, ['customer' => $eCustomer['id']])), $this->getAdmin());

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertEquals([], $response['shown']);

		$cSale = Sale::model()
			->select(['customer'])
			->whereMarketParent($eSaleMarket)
			->getCollection();

		$this->assertEquals(1, $cSale->count());
		$this->assertTrue($cSale->first()['customer']->empty(), 'la vente est anonyme');

	}

	/**
	 * K2 : une session perdue n'est pas renvoyée vers la page de connexion, que l'ajax suivrait hors de la caisse.
	 * L'envoi garde sa vente et affiche le refus ; les relectures de la caisse refusent, la lecture du service en le
	 * disant à l'appareil (testServiceWithoutSessionSaysDisconnected()).
	 */
	public function testLostSessionIsRefusedWithoutRedirect(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)), new \user\User());

		$this->assertEquals('keep', $response['verdict']);
		$this->assertTrue($response['disconnected'], 'la file attend la reconnexion, que l\'appareil lit sur ce champ');
		$this->assertEquals(['MarketDevice::disconnected'], $response['shown'], 'le refus s\'affiche, la vente reste');
		$this->assertEquals(0, $this->countSales($eSaleMarket));

		foreach(['marketCancel' => ['market' => $eSaleMarket['id']]] as $route => $input) {

			$action = $this->executePage($route, $input, new \user\User(), 'GET');

			$this->assertTrue($action instanceof \FailAction, $route.' : '.get_class($action));
			$this->assertEquals(['MarketDevice::disconnected'], array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get(), 1), $route);

		}

		$this->assertEquals(0, $this->getDevice($eMarketDevice)['sequence']);

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)), $this->getUser());

		$this->assertEquals(['keep', TRUE, []], [$response['verdict'], $response['denied'], $response['shown']], 'un compte hors de la structure est refusé avant le Lib, d\'un refus qui ne dit rien du marché');
		$this->assertEquals([NULL, NULL], [$response['service'], $response['selling']]);
		$this->assertEquals(0, $this->countSales($eSaleMarket));

	}

	/**
	 * Glaçon du 2026-11-23 : un vendeur passé à un rôle sans les ventes pendant que son poste est ouvert recevait le
	 * refus brut de la page, que l'appareil ne lisait pas : sa vente restait en file sous « Hors ligne », et il
	 * continuait d'encaisser. L'envoi garde la vente et le dit par `denied`, sans bandeau, comme la lecture du service
	 * et le partage. Le rôle rendu, la même vente entre.
	 */
	public function testLostRoleKeepsTheSaleAndSaysIt(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$sale = $this->seal($eSaleMarket, $this->getInput(1));
		$eUser = $this->getAdmin();

		$this->withdrawSellingRole($eUser);

		try {

			$response = $this->send($eSaleMarket, $sale, $eUser);
			$service = $this->executePage('service', ['market' => $eSaleMarket['id'], 'key' => self::KEY], $eUser, 'GET');
			$share = $this->executePage('doShareDrafts', ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'drafts' => json_encode([])], $eUser);

		} finally {
			$this->cMemberOnline = NULL;
		}

		$this->assertEquals(['keep', TRUE, FALSE, []], [$response['verdict'], $response['denied'], $response['disconnected'], $response['shown']], 'la vente reste sur l\'appareil, qui lit le rôle retiré sans bandeau');
		$this->assertEquals(0, $this->countSales($eSaleMarket));
		$this->assertEquals(0, $this->getDevice($eMarketDevice)['sequence'], 'rien n\'avance sur le poste');

		foreach(['service' => $service, 'doShareDrafts' => $share] as $route => $action) {
			$this->assertTrue($action instanceof \JsonAction, $route.' : '.get_class($action));
			$this->assertEquals(['denied' => TRUE], ($action instanceof \JsonAction) ? new \ReflectionProperty(\JsonAction::class, 'data')->getValue($action) : NULL, $route.' : le rôle retiré, sans rien du poste');
		}

		$response = $this->send($eSaleMarket, $sale, $eUser);

		$this->assertEquals(['received', FALSE], [$response['verdict'], $response['denied']], 'le rôle rendu, la même vente entre');
		$this->assertEquals(1, $this->countSales($eSaleMarket));

	}

	/**
	 * Glaçon du 2026-11-23 : le ticket imprimé, la demande de ticket par e-mail et le remplacement d'un mode de
	 * règlement, postés par un vendeur dont le rôle est retiré, recevaient le refus brut de la page. L'appareil gardait
	 * l'acte sans savoir pourquoi, et tenait le remplacement pour refusé à jamais sur ce 403. Chaque acte reste sur
	 * l'appareil (`keep`) et le dit par `denied`, comme l'envoi d'une vente, sans rien écrire.
	 */
	public function testLostRoleKeepsEachActAndSaysIt(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eUser = $this->getAdmin();

		$acts = [
			'doTicket' => ['sequence' => 1, 'ticketSeal' => str_repeat('ab', 32)],
			'doTicketEmail' => ['sequence' => 1, 'requestedAt' => \Clock::date().' 09:31:00', 'email' => 'zztest.ticket@example.org'],
			'doReplacePayment' => ['sequence' => 1, 'from' => 1, 'to' => 2, 'replacedAt' => \Clock::date().' 09:32:00', 'replaceSeal' => str_repeat('cd', 32)],
		];

		$this->withdrawSellingRole($eUser);

		$responses = [];

		try {

			foreach($acts as $route => $input) {

				$action = $this->executePage($route, ['market' => $eSaleMarket['id'], 'key' => self::KEY] + $input, $eUser);

				$this->assertTrue($action instanceof \ViewAction, $route.' rend sa réponse : '.get_class($action));

				$responses[$route] = ($action instanceof \ViewAction) ? $this->renderAct($route, $action) : [];

			}

		} finally {
			$this->cMemberOnline = NULL;
		}

		foreach($responses as $route => $response) {
			$this->assertEquals(['keep', TRUE, FALSE], [$response['verdict'] ?? NULL, $response['denied'] ?? NULL, $response['disconnected'] ?? NULL], $route.' : l\'acte reste sur l\'appareil, qui lit le rôle retiré');
		}

		$this->assertEquals(0, $this->getDevice($eMarketDevice)['sequence'], 'rien n\'avance sur le poste');

	}

	/**
	 * Glaçon du 2026-11-23 : la relecture des postes d'un écran sans poste ouvert et le pointage demandé quand la file se
	 * vide, lus ou postés par un vendeur dont le rôle est retiré, recevaient le refus brut de la page, que l'écran
	 * montrait en bandeau à chaque relecture. Chacun le dit par `denied`, comme la lecture du service, sans rien du
	 * marché.
	 */
	public function testLostRoleSaysItOnTheWatchAndThePoint(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);
		$eUser = $this->getAdmin();

		$this->withdrawSellingRole($eUser);

		try {

			$actions = [
				'shared' => $this->executePage('shared', ['market' => $eSaleMarket['id']], $eUser, 'GET'),
				'doPointAfterPaid' => $this->executePage('doPointAfterPaid', ['market' => $eSaleMarket['id'], 'key' => self::KEY], $eUser),
			];

		} finally {
			$this->cMemberOnline = NULL;
		}

		foreach($actions as $route => $action) {
			$this->assertTrue($action instanceof \JsonAction, $route.' : '.get_class($action));
			$this->assertEquals(['denied' => TRUE], ($action instanceof \JsonAction) ? new \ReflectionProperty(\JsonAction::class, 'data')->getValue($action) : NULL, $route.' : le rôle retiré, sans rien du marché');
		}

	}


	/**
	 * C5 : chaque refus que l'API rend en 409 ou en 403, et le plafond des mises de côté, se gardent sur l'appareil,
	 * qui renvoie la vente telle quelle ; tout autre refus s'affiche. `createOnline` n'arrive pas d'un appareil,
	 * dont l'envoi porte toujours sa clé.
	 */
	public function testVerdictOfEachRefusal(): void {

		$cases = [
			'MarketDevice::retry' => 'keep',
			'Sale::market.create' => 'keep',
			'MarketDevice::owner' => 'keep',
			'MarketDevice::disconnected' => 'keep',
			'MarketDeviceSetAside::limitReached' => 'keep',
			'Sale::market.createOnline' => 'show',
			'Sale::canNotSell' => 'show',
			'Sale::market.write' => 'show',
			'MarketDevice::service.required' => 'show',
			'MarketDevice::unsealed' => 'show',
			'MarketDevice::key.required' => 'show',
			'Sale::market.items' => 'show',
		];

		foreach($cases as $fail => $verdict) {

			$fw = new \FailWatch();

			[$class, $name] = explode('::', $fail);
			('\\selling\\'.$class)::fail($name);

			$this->assertEquals($verdict, MarketDeviceLib::getSendVerdict($fw, new Sale()), $fail);

		}

		$fw = new \FailWatch();

		$this->assertEquals('received', MarketDeviceLib::getSendVerdict($fw, new Sale(['id' => 1])));
		$this->assertEquals('setAside', MarketDeviceLib::getSendVerdict($fw, new Sale()));

	}

	/**
	 * C2 et K3 : le rendu ne vaut que sous le sceau du service, de sa clé, de son id et de la séquence postée. Un
	 * sceau de vente, celui d'un autre service, ou un service sans secret ne rendent rien, et le poste reste ouvert.
	 */
	public function testReturnIsRefusedWithoutItsSeal(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$this->sendFromDevice($eSaleMarket, $this->getInput(1));

		$cases = [
			'sans sceau' => [1, ''],
			'sceau d\'une vente' => [1, $this->seal($eSaleMarket, $this->getInput(1))['marketSeal']],
			'sceau d\'une autre clé' => [1, $this->sealReturn($eMarketDeviceOther, 1, $this->getSecret(self::KEY))],
			'sceau d\'un autre service' => [1, $this->sealReturn(new MarketDevice(['id' => $eMarketDeviceOther['id'], 'key' => self::KEY]), 1)],
			'signé 1, posté 0' => [0, $this->sealReturn($eMarketDevice, 1)],
		];

		foreach($cases as $case => [$sequence, $seal]) {

			$fw = $this->returnSealed($eMarketDevice, ['sequence' => $sequence], $seal);

			$this->assertEquals(['MarketDevice::returnSeal'], array_column($fw->get(), 1), $case);
			$this->assertEquals(MarketDevice::OPEN, $this->getDevice($eMarketDevice)['status'], $case.' : le poste reste ouvert');

		}

		$fw = $this->returnSealed($eMarketDevice, ['sequence' => 1], $this->sealReturn($eMarketDevice, 1));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(MarketDevice::RETURNED, $this->getDevice($eMarketDevice)['status']);
		$this->assertEquals($this->getAdmin()['id'], $this->getDevice($eMarketDevice)['returnedBy']['id']);

		$fw = $this->returnSealed($eMarketDevice, ['sequence' => 1], $this->sealReturn($eMarketDevice, 1));

		$this->assertTrue($fw->ok() and $eMarketDevice['replayed'], 'rejoué, le rendu rend la ligne');

		// Écrit hors du Lib : la prise exige un secret depuis le lot L2b, et seul un service plus ancien n'en a pas
		MarketDevice::model()->update($eMarketDeviceOther, ['secret' => NULL]);

		$fw = $this->returnSealed($eMarketDeviceOther, ['sequence' => 0], $this->sealReturn($eMarketDeviceOther, 0));

		$this->assertEquals(['MarketDevice::returnSeal'], array_column($fw->get(), 1), 'un service sans secret ne se rend que déclaré fermé');
		$this->assertEquals(MarketDevice::OPEN, $this->getDevice($eMarketDeviceOther)['status']);

	}

	/** S2 : la route `doReturn` elle-même refuse un rendu sans sceau ou sous un sceau faux, sans rien écrire. */
	public function testReturnRouteChecksTheSeal(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		foreach(['sans sceau' => [], 'sceau faux' => ['seal' => $this->sealReturn($eMarketDevice, 0, str_repeat('ab', 32))]] as $case => $input) {

			$action = $this->executePage('doReturn', ['id' => $eMarketDevice['id'], 'sequence' => 0, 'pending' => 0] + $input, $this->getAdmin());

			$this->assertTrue($action instanceof \FailAction, $case.' : '.get_class($action));
			$this->assertEquals(['MarketDevice::returnSeal'], array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get(), 1), $case);

			$eMarketDeviceRead = $this->getDevice($eMarketDevice);

			$this->assertEquals(MarketDevice::OPEN, $eMarketDeviceRead['status'], $case);
			$this->assertTrue($eMarketDeviceRead['returnedBy']->empty(), $case.' : rien d\'écrit');

		}

		$action = $this->executePage('doReturn', ['id' => $eMarketDevice['id'], 'sequence' => 0, 'pending' => 0, 'seal' => $this->sealReturn($eMarketDevice, 0)], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));
		$this->assertEquals(MarketDevice::RETURNED, $this->getDevice($eMarketDevice)['status'], 'sous son sceau, la route rend le poste');

		$response = $this->renderReturn($action);

		$this->assertFalse($response['disconnected']);
		$this->assertEquals(MarketDevice::RETURNED, $response['service']['status'] ?? NULL, 'la réponse porte le service rendu');
		$this->assertTrue(array_key_exists('secret', $response['service']) === FALSE, 'jamais le secret');

	}

	/**
	 * Lot R13b : la lecture du service sous une session perdue répond `disconnected`, que l'appareil garde et que sa
	 * marque montre (sans l'offre, la caisse ne paie plus jusqu'à la reconnexion). Aucune erreur : la lecture revient à
	 * chaque geste, et son bandeau avec elle. La réponse est la même pour un marché qui n'existe pas, et ne dit donc rien
	 * de l'existence d'un marché.
	 */
	public function testServiceWithoutSessionSaysDisconnected(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$output = $this->readServiceWithoutSession($eSaleMarket['id']);

		$this->assertEquals(['disconnected' => TRUE], $output, 'la session perdue se dit, sans erreur et sans rien du poste');
		$this->assertEquals($output, $this->readServiceWithoutSession((int)Sale::model()->getValue(new \Sql('MAX(id)', 'int')) + 1000), 'un marché qui n\'existe pas répond pareil');

	}

	/** La réponse de `service` sans session, sous la forme que l'appareil reçoit. */
	protected function readServiceWithoutSession(int $market): array {

		$action = $this->executePage('service', ['market' => $market, 'key' => self::KEY], new \user\User(), 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'sans session, la réponse que l\'appareil lit : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get('service', $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return $template->pushInstructions()->getOutput();

	}

	/**
	 * Une session perdue n'est pas un refus du rendu : `doReturn`, que l'appareil poste de lui-même à la reprise,
	 * répond `disconnected` et affiche la session à rétablir, sans la redirection vers la connexion que l'ajax
	 * suivrait hors de la caisse, et sans rien écrire. Un compte hors de la structure reste refusé par `canReturn`, d'un
	 * refus lisible qui ne dit rien du poste (MarketDeviceCut).
	 */
	public function testReturnWithoutSessionWaitsForTheReconnection(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$input = ['id' => $eMarketDevice['id'], 'sequence' => 0, 'pending' => 0, 'seal' => $this->sealReturn($eMarketDevice, 0)];

		$action = $this->executePage('doReturn', $input, new \user\User());

		$this->assertTrue($action instanceof \ViewAction, 'sans session, la réponse que l\'appareil lit : '.get_class($action));

		$response = $this->renderReturn($action);

		$this->assertTrue($response['disconnected'], 'le rendu attend la reconnexion');
		$this->assertEquals(['MarketDevice::returnDisconnected'], $response['shown'], 'la session à rétablir s\'affiche, sans parler de ventes que la file vide n\'a plus');
		$this->assertTrue($response['instructions']);
		$this->assertTrue(array_key_exists('service', $response) === FALSE, 'sans service, qui ne s\'est pas lu');
		$this->assertEquals(MarketDevice::OPEN, $this->getDevice($eMarketDevice)['status'], 'rien n\'est rendu');

		$action = $this->executePage('doReturn', $input, $this->getUser());

		$this->assertTrue($action instanceof \ViewAction, 'un compte hors de la structure est refusé : '.get_class($action));
		$this->assertEquals(['MarketDevice::returnDenied'], $this->renderReturn($action)['shown']);
		$this->assertEquals(MarketDevice::OPEN, $this->getDevice($eMarketDevice)['status']);

	}

	/** La réponse de la vue `doReturn`, sous la forme que l'appareil reçoit, et les refus que la page lui a confiés. */
	protected function renderReturn(\ViewAction $action): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get('doReturn', $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		$output = $template->pushInstructions()->getOutput();

		return array_intersect_key($output, ['disconnected' => TRUE, 'service' => TRUE]) + [
			'shown' => ($data->disconnected or $data->denied) ? array_column($data->fw->get(), 1) : [],
			'instructions' => array_key_exists('__instructions', $output),
		];

	}

	/**
	 * C6 : une ligne dont le Lib diviserait par zéro pour déduire sa quantité ou son prix unitaire est refusée comme
	 * contenu, sans exception ; la gratuité sous un montant verrouillé ne divise rien et reste une vente.
	 */
	public function testZeroDivisorIsRefused(): void {

		$eSaleMarket = $this->openMarket();
		$this->takeService($eSaleMarket, self::KEY);

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$cases = [
			'prix unitaire nul sous la quantité' => [Item::NUMBER, 10000, 0, 300],
			'quantité nulle sous le prix unitaire' => [Item::UNIT_PRICE, 0, 30000, 300],
		];

		foreach($cases as $case => [$locked, $number, $unitPrice, $price]) {

			$fw = new \FailWatch();

			try {
				$this->sendFromDevice($eSaleMarket, $this->getInput(1, [
					'items' => [['parent' => $eItemParent['id'], 'locked' => $locked, 'number' => $number, 'unitPrice' => $unitPrice, 'unitPriceInitial' => NULL, 'price' => $price, 'packaging' => NULL]],
				]));
			} catch(\Throwable $exception) {
				$this->assertFail($case.' lève '.get_class($exception).' : '.$exception->getMessage());
				continue;
			}

			$this->assertTrue($fw->has('Sale::market.items'), $case.' : '.json_encode($fw->get()));

		}

		$this->assertEquals(0, $this->countSales($eSaleMarket));

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, $this->getInput(1, [
			'items' => [['parent' => $eItemParent['id'], 'locked' => Item::PRICE, 'number' => 10000, 'unitPrice' => 0, 'unitPriceInitial' => NULL, 'price' => 0, 'packaging' => NULL]],
		]));

		$this->assertTrue($fw->has('Sale::market.items') === FALSE, 'la gratuité est un contenu : '.json_encode($fw->get()));
		$this->assertTrue($fw->ok() and $eSale->exists(), 'et une vente : '.json_encode($fw->get()));

	}

	/** Les maillons des ventes reçues par la session, de sa mise de côté et de son rendu scellé se contrôlent justes. */
	public function testSignaturesControlAfterTheSession(): void {

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$chainHash = NULL;

		for($sequence = 1; $sequence <= 10; $sequence++) {

			$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput($sequence, ['marketChainHash' => $chainHash])), $this->getAdmin());

			$this->assertEquals('received', $response['verdict'], 'vente '.$sequence.' : '.json_encode($response));

			$chainHash = $response['service']['chainHash'];

		}

		$response = $this->send($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(11, ['marketChainHash' => $chainHash]), str_repeat('ab', 32)), $this->getAdmin());

		$this->assertEquals('setAside', $response['verdict']);

		// La vente mise de côté n'avance pas le service : il se rend sur la dernière vente reçue
		$fw = $this->returnSealed($eMarketDevice, ['sequence' => 10], $this->sealReturn($eMarketDevice, 10));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(10, $this->countSales($eSaleMarket));
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure), 'la mise de côté se contrôle juste');
		$this->assertEquals([], MarketDeviceLib::controlSignatures($this->eStructure), 'chaque maillon du service se contrôle juste');

	}

}
?>
