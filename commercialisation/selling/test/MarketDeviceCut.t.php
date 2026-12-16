<?php
namespace selling;

/**
 * La coupure du drapeau de la caisse sur appareil (chantier caisse, lot L3f) : la prise, la grille et les
 * encaissements de l'appareil s'arrêtent, la lecture du poste, l'envoi de sa file et son rendu restent ouverts
 * jusqu'au dernier poste rendu.
 *
 * La coupure est globale (`SellingSetting::setMarketDeviceActive()`, décidé le 2026-11-16) : un poste se prend sur
 * un marché de F2 avant elle, puis chaque route se joue sous elle (`readUnderCut()`), ce qui est l'état d'un marché
 * dont un poste est resté ouvert le jour de la coupure. Les
 * routes sont jouées par le routeur, au nom du compte posé en ligne. Le mode vidange de l'écran de la caisse, et la
 * page Postes de caisse où mène sa marque, sont éprouvés avec les pages de la caisse, dans `MarketDeviceShellPage`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceCut
 */
class MarketDeviceCutTest extends MarketDeviceFixtureTest {

	const KEY = '5d2e8f13-7a4b-4c9e-8d1f-2b6a0c3e9f47';

	const SELLER = 'decor.f1.planning@example.org';
	const ADMIN_FOREIGN = 'decor.f2.admin@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Un marché de F2 en vente, et son gérant, ou NULL quand le décor ne les porte pas. Ses postes se prennent avant la coupure. */
	protected function openMarketForeign(): ?array {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$eUserForeign = \user\UserLib::getByEmail(self::ADMIN_FOREIGN);

		if($this->assertDecorPresent($eStructureForeign->notEmpty() and $eUserForeign->notEmpty(), 'la structure '.\structure\FixtureLib::F2.' et '.self::ADMIN_FOREIGN) === FALSE) {
			return NULL;
		}

		$eSaleMarket = $this->createMarket([
			'structure' => $eStructureForeign,
			'preparationStatus' => Sale::SELLING,
		]);

		$this->assertTrue($eSaleMarket->acceptMarketDeviceSession(), 'sans coupure, le marché s\'ouvre à l\'appareil');
		$this->assertFalse($this->readUnderCut(fn() => $eSaleMarket->acceptMarketDeviceSession()), 'la coupure le ferme');

		return [$eSaleMarket, $eUserForeign];

	}

	protected function getFails(\Action $action): array {
		return array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->get(), 1);
	}

	protected function getData(\ViewAction $action): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
	}

	/** Le refus du drapeau, tel que `validate()` le lève sur `acceptMarketDeviceSession()`. */
	protected function isFlagRefusal(\Action $action): bool {
		return ($action instanceof \NotExpectedAction);
	}

	/**
	 * F2 de la sécurité : la prise, la grille, le chargement et le paiement différé restent sous drapeau. Sous drapeau,
	 * chaque route passe le drapeau et tombe sur la suite de ses contrôles, hors drapeau elle s'arrête au drapeau.
	 */
	public function testTakeAndSalesStayBehindTheFlag(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$routes = fn(Sale $eSaleMarket) => [
			'load' => ['GET', ['market' => $eSaleMarket['id']]],
			'grid' => ['GET', ['market' => $eSaleMarket['id'], 'customer' => 0]],
			'doTake' => ['POST', ['market' => $eSaleMarket['id'], 'key' => self::KEY, 'secret' => $this->getSecret(self::KEY)]],
			'doSendNotPaid' => ['POST', ['market' => $eSaleMarket['id'], 'sale' => json_encode([])]],
		];

		foreach($routes($eSaleMarket) as $route => [$method, $input]) {

			$action = $this->executePage($route, $input, $this->getAdmin(), $method);

			$this->assertFalse($this->isFlagRefusal($action), 'sous drapeau, '.$route.' passe le drapeau : '.get_class($action));

		}

		$foreign = $this->openMarketForeign();

		if($foreign === NULL) {
			return;
		}

		[$eSaleMarketForeign, $eUserForeign] = $foreign;

		foreach($routes($eSaleMarketForeign) as $route => [$method, $input]) {

			$action = $this->readUnderCut(fn() => $this->executePage($route, $input, $eUserForeign, $method));

			$this->assertTrue($this->isFlagRefusal($action), 'coupée, '.$route.' est refusée : '.get_class($action));

		}

		$this->assertEquals(0, MarketDevice::model()->whereMarket($eSaleMarketForeign)->count(), 'aucun poste n\'est pris sous la coupure');

	}

	/** Sous la coupure, `service` rend encore le poste pris avant elle, et dit que le marché ne vend plus pour l'appareil. */
	public function testServiceIsReadOutsideTheFlag(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$action = $this->executePage('service', ['market' => $eSaleMarket['id'], 'key' => self::KEY], $this->getAdmin(), 'GET');
		$json = new \ReflectionProperty(\JsonAction::class, 'data')->getValue($action);

		$this->assertTrue($json['selling'], 'sous drapeau, le marché vend');

		$foreign = $this->openMarketForeign();

		if($foreign === NULL) {
			return;
		}

		[$eSaleMarketForeign, $eUserForeign] = $foreign;

		$this->takeService($eSaleMarketForeign, self::KEY, eUser: $eUserForeign);

		$action = $this->readUnderCut(fn() => $this->executePage('service', ['market' => $eSaleMarketForeign['id'], 'key' => self::KEY], $eUserForeign, 'GET'));

		$this->assertTrue($action instanceof \JsonAction, 'coupée, le poste se lit : '.get_class($action));

		$json = new \ReflectionProperty(\JsonAction::class, 'data')->getValue($action);

		$this->assertEquals(['service', 'selling', 'resumed'], array_keys($json), 'rien d\'autre que le service, la vente et les reprises du poste');
		$this->assertEquals(MarketDevice::OPEN, $json['service']['status'] ?? NULL, 'le poste ouvert');
		$this->assertFalse(array_key_exists('secret', $json['service']), 'jamais le secret');
		$this->assertFalse($json['selling'], 'coupée, le marché ne vend plus pour l\'appareil');

	}

	/**
	 * `doSend` sous la coupure va jusqu'au Lib, qui garde ses refus : sans poste, `service.required`, sous le poste d'un
	 * autre, `owner`. La réception d'une vente, que le drapeau ne regarde pas, est éprouvée dans `MarketDeviceSend`.
	 */
	public function testQueueIsReceivedOutsideTheFlag(): void {

		$foreign = $this->openMarketForeign();

		if($foreign === NULL) {
			return;
		}

		[$eSaleMarketForeign, $eUserForeign] = $foreign;

		$input = [
			'market' => $eSaleMarketForeign['id'],
			'sale' => json_encode($this->seal($eSaleMarketForeign, ['key' => self::KEY, 'pending' => 0, 'marketSequence' => 1, 'marketChainHash' => NULL, 'soldAt' => \Clock::date().' 09:30:00'])),
		];

		$fw = new \FailWatch();

		$action = $this->readUnderCut(fn() => $this->executePage('doSend', $input, $eUserForeign));

		$this->assertTrue($action instanceof \ViewAction, 'coupée, l\'envoi rend sa réponse : '.get_class($action));
		$this->assertTrue($fw->has('MarketDevice::service.required'), 'sans poste, le Lib refuse : '.json_encode($fw->get()));

		$this->takeService($eSaleMarketForeign, self::KEY, eUser: $this->getAdmin());

		$fw = new \FailWatch();

		$this->readUnderCut(fn() => $this->executePage('doSend', $input, $eUserForeign));

		$this->assertTrue($fw->has('MarketDevice::owner'), 'sous le poste d\'un autre, le Lib refuse : '.json_encode($fw->get()));
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarketForeign)->count(), 'aucune vente reçue');

	}

	/** Le rendu scellé par l'appareil et le rendu déclaré par le gérant passent sous la coupure, pour des postes pris avant elle. */
	public function testReturnIsReceivedOutsideTheFlag(): void {

		$foreign = $this->openMarketForeign();

		if($foreign === NULL) {
			return;
		}

		[$eSaleMarketForeign, $eUserForeign] = $foreign;

		$eMarketDevice = $this->takeService($eSaleMarketForeign, self::KEY, eUser: $eUserForeign);

		$action = $this->readUnderCut(fn() => $this->executePage('doReturn', [
			'id' => $eMarketDevice['id'],
			'sequence' => 0,
			'pending' => 0,
			'seal' => MarketDeviceLib::sealReturn($this->getSecret(self::KEY), $eMarketDevice, 0),
		], $eUserForeign));

		$this->assertTrue($action instanceof \ViewAction, 'coupée, l\'appareil rend son poste : '.get_class($action));
		$this->assertEquals(MarketDevice::RETURNED, MarketDevice::model()->whereId($eMarketDevice)->getValue('status'));

		$eMarketDeviceOther = $this->takeService($eSaleMarketForeign, '9a7c5e31-2b4d-4f6a-8c0e-1d3f5b7a9c2e', eUser: $eUserForeign);

		$action = $this->readUnderCut(fn() => $this->executePage('doDeclareReturned', ['id' => $eMarketDeviceOther['id'], 'sequence' => 0, 'origin' => 'settings'], $eUserForeign));

		$this->assertTrue($action instanceof \ViewAction, 'coupée, le gérant déclare le poste fermé : '.get_class($action));
		$this->assertEquals(MarketDevice::RETURNED, MarketDevice::model()->whereId($eMarketDeviceOther)->getValue('status'));

	}

	/**
	 * F1 de la sécurité : le preneur qui a perdu le rôle de vente reçoit un refus lisible, qui ne porte ni service ni
	 * état, et rien ne s'écrit. Un id inconnu reste introuvable, et non refusé.
	 */
	public function testReturnDeniedIsReadable(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		// Le membre du planning du décor n'a pas le rôle de vente : il tient le poste pris quand il l'avait
		$eUserSeller = \user\UserLib::getByEmail(self::SELLER);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY, eUser: $eUserSeller);

		$action = $this->executePage('doReturn', [
			'id' => $eMarketDevice['id'],
			'sequence' => 0,
			'pending' => 0,
			'seal' => MarketDeviceLib::sealReturn($this->getSecret(self::KEY), $eMarketDevice, 0),
		], $eUserSeller);

		$this->assertTrue($action instanceof \ViewAction, 'le refus se lit : '.get_class($action));

		$data = $this->getData($action);

		$this->assertTrue($data->denied);
		$this->assertFalse($data->disconnected);
		$this->assertEquals(['MarketDevice::returnDenied'], array_column($data->fw->get(), 1));

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$template = new \AjaxTemplate();
		$view = \View::get('doReturn', $action);
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);
		$output = $template->pushInstructions()->getOutput();

		$this->assertFalse(array_key_exists('service', $output), 'la réponse ne porte pas le service');

		$eMarketDeviceRead = MarketDevice::model()
			->select(['status', 'returnedAt', 'returnedBy', 'sequence'])
			->whereId($eMarketDevice)
			->get();

		$this->assertEquals(MarketDevice::OPEN, $eMarketDeviceRead['status'], 'le poste reste ouvert');
		$this->assertEquals(NULL, $eMarketDeviceRead['returnedAt'], 'rien n\'est écrit');
		$this->assertTrue($eMarketDeviceRead['returnedBy']->empty());
		$this->assertEquals(0, $eMarketDeviceRead['sequence']);

		$action = $this->executePage('doReturn', ['id' => 999999999, 'sequence' => 0, 'pending' => 0, 'seal' => ''], $eUserSeller);

		$this->assertTrue($action instanceof \NotExistsAction, 'un id inconnu reste introuvable : '.get_class($action));

	}

}
