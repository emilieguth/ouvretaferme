<?php
namespace selling;

/**
 * La mise de côté, par son vendeur, d'une vente que le serveur a refusée et que l'appareil garde (chantier caisse, lot L4a).
 * `doSetAsideRefused` reçoit le corps de l'envoi refusé, tel quel, et le met de côté sous REFUSED après ce que
 * l'envoi exige, dans le même ordre : le service, son secret, son preneur, le sceau, la vente déjà reçue, la mise de
 * côté déjà gardée. Le gérant reprend la vente quand le marché vend, ou l'écarte.
 *
 * La vente refusée vient ici d'un marché ni en vente ni fini, le refus que ce geste vise. Les routes sont jouées par
 * le routeur, au nom du compte posé en ligne, avec la vente en json dans le champ `sale`, comme l'appareil la poste.
 *
 * Lancement : dev/test package=selling file=MarketDeviceSetAsideRefused
 */
class MarketDeviceSetAsideRefusedTest extends MarketDeviceFixtureTest {

	const KEY = '8f3b6d21-4c7a-4e9b-a1d5-2e6f8c0b4a97';
	const KEY_UNKNOWN = '1a2b3c4d-5e6f-4a7b-8c9d-0e1f2a3b4c5d';

	const SELLER = 'decor.f1.planning@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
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

	/** Un marché qui a vendu, le service de l'appareil pris, puis revenu à un état où il ne vend pas encore. */
	protected function openRefusingMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$this->setPreparationStatus($eSaleMarket, Sale::CONFIRMED);

		return [$eSaleMarket, $eMarketDevice];

	}

	protected function setPreparationStatus(Sale $eSaleMarket, string $preparationStatus): void {

		// Sans SaleLib::update() : le test pose directement l'état qu'il éprouve, un marché ni en vente ni fini, sans
		// rejouer les gestes qui y mènent, que d'autres paquets éprouvent
		Sale::model()->update($eSaleMarket, ['preparationStatus' => $preparationStatus]);

	}

	/** `$route` postée comme l'appareil la poste, et rendue par sa vue, sous la forme que l'appareil reçoit. */
	protected function post(string $route, Sale $eSaleMarket, array $sale, \user\User $eUser = new \user\User()): array {

		$action = $this->executePage($route, [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($sale),
		], $eUser->empty() ? $this->getAdmin() : $eUser);

		$this->assertTrue($action instanceof \ViewAction, $route.' rend toujours sa réponse : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get($route, $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		$output = $template->pushInstructions()->getOutput();

		return [
			'verdict' => $output['verdict'],
			'sale' => $output['sale'],
			'service' => $output['service'],
			'shown' => ($data->fw === NULL) ? [] : array_column($data->fw->get(), 1),
		];

	}

	protected function getSetAsides(Sale $eSaleMarket): \Collection {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereMarket($eSaleMarket)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	protected function getSequence(MarketDevice $eMarketDevice): int {

		return MarketDevice::model()
			->whereId($eMarketDevice)
			->getValue('sequence');

	}

	protected function resume(MarketDeviceSetAside $e): array {

		$fw = new \FailWatch();

		$eSale = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $e['id']]), \user\ConnectionLib::getOnline());

		return [$eSale, $fw];

	}

	/**
	 * Refusée à l'envoi, la vente se met de côté une fois : la mise de côté REFUSED attend le gérant, au nom du vendeur,
	 * signée ; la séquence avance, et le poste se rend de nouveau depuis l'appareil. La même demande renvoyée rend la
	 * même ligne.
	 */
	public function testRefusedSaleIsSetAsideOnce(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openRefusingMarket();

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->post('doSend', $eSaleMarket, $input);

		$this->assertEquals('show', $response['verdict'], json_encode($response));
		$this->assertEquals(['Sale::canNotSell'], $response['shown']);
		$this->assertEquals(0, $this->getSequence($eMarketDevice), 'un refus n\'avance pas la séquence');

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $input);

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(NULL, $response['sale']);
		$this->assertEquals(1, $response['service']['sequence'] ?? NULL, 'le service relu porte la séquence avancée');

		$cMarketDeviceSetAside = $this->getSetAsides($eSaleMarket);

		$this->assertEquals(1, $cMarketDeviceSetAside->count());

		$eMarketDeviceSetAside = $cMarketDeviceSetAside->first();

		$this->assertEquals(MarketDeviceSetAside::REFUSED, $eMarketDeviceSetAside['reason']);
		$this->assertEquals(MarketDeviceSetAside::WAITING, $eMarketDeviceSetAside['status']);
		$this->assertEquals($this->getAdmin()['id'], $eMarketDeviceSetAside['user']['id'], 'au nom du vendeur qui met de côté');
		$this->assertEquals(1, $eMarketDeviceSetAside['sequence']);

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $input);

		$this->assertEquals('setAside', $response['verdict'], 'renvoyée, la mise de côté rend la ligne gardée');
		$this->assertEquals(1, $this->getSetAsides($eSaleMarket)->count(), 'sans seconde ligne');
		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'ni aucune vente');

		$this->returnService($eMarketDevice, 1);

		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));
		$this->assertEquals([], \securing\SignatureControlLib::controlHmac($this->eStructure, \securing\Signature::MARKET_DEVICE_SET_ASIDE), 'la chaîne des mises de côté tient');

	}

	/** Le préfixe, étape du sceau : un sceau faux reste SEAL_INVALID, que rien ne reprend, sans avancer la séquence. */
	public function testSealInvalidStaysSealInvalid(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openRefusingMarket();

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1), str_repeat('ab', 32)));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();

		$this->assertEquals(MarketDeviceSetAside::SEAL_INVALID, $eMarketDeviceSetAside['reason'], 'jamais REFUSED');
		$this->assertEquals(0, $this->getSequence($eMarketDevice), 'la séquence n\'avance pas');

		$this->setPreparationStatus($eSaleMarket, Sale::SELLING);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), json_encode($fw->get()));
		$this->assertTrue($eSale->empty(), 'ne se reprend pas, même sur un marché qui vend');

	}

	/**
	 * Le préfixe, étape de la vente déjà reçue : la mise de côté d'une vente reçue rend cette vente, que l'appareil marque
	 * reçue, et n'écrit aucune ligne. Sans elle, une reprise ferait entrer la vente deux fois dans les totaux.
	 */
	public function testSaleAlreadyReceivedIsReturned(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->post('doSend', $eSaleMarket, $input);

		$this->assertEquals('received', $response['verdict'], json_encode($response));

		$saleId = $response['sale'];

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $input);

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertEquals($saleId, $response['sale'], 'sous l\'id de la vente reçue');
		$this->assertEquals(0, $this->getSetAsides($eSaleMarket)->count(), 'aucune ligne REFUSED');
		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count());

	}

	/**
	 * Le préfixe, étape de la mise de côté déjà gardée : une demande sous un numéro déjà mis de côté rend la ligne gardée,
	 * même quand le corps diffère, et n'en écrit pas de seconde.
	 */
	public function testSetAsideAlreadyKeptIsReturned(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->returnService($eMarketDevice, 0);

		$response = $this->post('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $this->getSetAsides($eSaleMarket)->first()['reason']);

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, ['soldAt' => \Clock::date().' 09:45:00'])));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));

		$cMarketDeviceSetAside = $this->getSetAsides($eSaleMarket);

		$this->assertEquals(1, $cMarketDeviceSetAside->count(), 'sans seconde ligne');
		$this->assertEquals(MarketDeviceSetAside::SERVICE_RETURNED, $cMarketDeviceSetAside->first()['reason'], 'la ligne gardée, pas une ligne REFUSED');

	}

	/**
	 * Le préfixe, étapes du service et de son preneur : la vente d'un autre vendeur se garde sur l'appareil sans rien
	 * écrire, et l'erreur se lit dans le bandeau du geste ; une clé sans service, ou un corps que build() refuse, se
	 * montrent dans l'écran de la vente, sans erreur jointe, et la vente reste sur l'appareil.
	 */
	public function testRefusalsBeforeTheSealWriteNothing(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY, NULL, \user\UserLib::getByEmail(self::SELLER));
		$this->setPreparationStatus($eSaleMarket, Sale::CONFIRMED);

		$cases = [
			'un autre vendeur' => [$this->seal($eSaleMarket, $this->getInput(1)), 'keep', ['MarketDevice::owner']],
			'une clé sans service' => [$this->seal($eSaleMarket, $this->getInput(1, ['key' => self::KEY_UNKNOWN])), 'show', []],
			'un numéro invalide' => [$this->seal($eSaleMarket, $this->getInput(0)), 'show', NULL],
		];

		foreach($cases as $case => [$input, $verdict, $shown]) {

			$response = $this->post('doSetAsideRefused', $eSaleMarket, $input);

			$this->assertEquals($verdict, $response['verdict'], $case.' : '.json_encode($response));

			if($shown !== NULL) {
				$this->assertEquals($shown, $response['shown'], $case);
			}

			$this->assertEquals(0, $this->getSetAsides($eSaleMarket)->count(), $case.' : aucune ligne');

		}

	}

	/** Un poste déjà rendu, celui d'un poste précédent : la ligne REFUSED s'écrit, et sa séquence signée ne bouge pas. */
	public function testReturnedServiceKeepsItsSequence(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openRefusingMarket();
		$this->returnService($eMarketDevice, 0);

		$response = $this->post('doSetAsideRefused', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals(MarketDeviceSetAside::REFUSED, $this->getSetAsides($eSaleMarket)->first()['reason']);
		$this->assertEquals(0, $this->getSequence($eMarketDevice));

	}

	/**
	 * M5 : un REFUSED se reprend une fois le marché en vente, jamais avant, ni dans une ferme école. La notification
	 * compte ce que le vendeur a mis de côté.
	 */
	public function testResumeWaitsForTheMarketToSell(): void {

		[$eSaleMarket] = $this->openRefusingMarket();

		$this->post('doSetAsideRefused', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));
		$this->post('doSetAsideRefused', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)));

		$cMarketDeviceSetAside = $this->getSetAsides($eSaleMarket);

		$eMarketDeviceSetAside = $cMarketDeviceSetAside->first();
		$eMarketDeviceSetAsideSchool = $cMarketDeviceSetAside->last();

		$eNotification = NotificationLib::describe(NotificationLib::MARKET_DEVICE_SET_ASIDE, $this->eStructure, $eSaleMarket['id']);

		$this->assertEquals(2, $eNotification['content']['sales']);
		$this->assertEquals(2, $eNotification['content']['refused'], 'la notification compte les ventes mises de côté par le vendeur');

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), 'un marché qui ne vend pas : '.json_encode($fw->get()));
		$this->assertTrue($eSale->empty());

		$this->setPreparationStatus($eSaleMarket, Sale::SELLING);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'la vente entre dans le marché qui vend');
		$this->assertEquals(MarketDeviceSetAside::RESUMED, MarketDeviceSetAside::model()->whereId($eMarketDeviceSetAside)->getValue('status'));

		$eStructure = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'producerType' => \structure\Structure::SCHOOL,
		]);

		try {

			// Sans build() : l'étape `producerType.type` refuse SCHOOL, qu'aucun formulaire ne propose parce qu'une ferme
			// école naît de la copie de sa source. C'est cet état que le test éprouve
			\structure\StructureLib::update($eStructure, ['producerType']);

			$this->forgetProducerType();

			[$eSale, $fw] = $this->resume($eMarketDeviceSetAsideSchool);

			$this->assertTrue($fw->has('Sale::market.write'), 'une ferme école : '.json_encode($fw->get()));
			$this->assertTrue($eSale->empty());

		} finally {
			$this->forgetProducerType();
		}

		$this->assertEquals(1, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'la seule vente reprise');

	}

	protected function forgetProducerType(): void {
		new \ReflectionProperty(\structure\Structure::class, 'producerType')->setValue(NULL, []);
	}

}
?>
