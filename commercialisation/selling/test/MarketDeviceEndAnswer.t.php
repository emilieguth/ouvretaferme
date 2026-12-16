<?php
namespace selling;

/**
 * La réponse d'un poste fermé ou déclaré perdu depuis un autre écran, quand un autre poste reste ouvert sur le marché :
 * la vue rend alors la liste des postes ouverts, et lit le type du marché que la route a chargé. Elle ne rend rien
 * d'autre quand plus aucun poste n'est ouvert, d'où le second poste de chaque cas.
 *
 * `executePage()` rejoue la vue après la route : une vue qui lève fait échouer le cas.
 *
 * Lancement : dev/test package=selling file=MarketDeviceEndAnswer
 */
class MarketDeviceEndAnswerTest extends MarketDeviceFixtureTest {

	const KEY = '3c1a7e52-9b4d-4f08-a6c3-5e2d8f1b7a90';
	const KEY_OTHER = '6d4f2a81-0c7e-4b39-8e15-9a3c6b2f0d74';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	/** Le service tel que les routes de la page le chargent, celui de la trace : le marché y porte son type. */
	protected function getElement(MarketDevice $eMarketDevice): MarketDevice {
		return MarketDeviceLib::getByIdForWrite($eMarketDevice['id']);
	}

	/** La liste qui échouait, rendue sur ce que l'élément porte après le rendu. */
	protected function renderOpen(MarketDevice $eMarketDevice): void {

		$eSaleMarket = $eMarketDevice['market'];
		$eSaleMarket['structure'] = $eMarketDevice['structure'];
		MarketLib::applyDeviceChoice(new \Collection([$eSaleMarket]));

		$cMarketDeviceOpen = MarketDeviceLib::getOpenNotLostByMarket($eSaleMarket);
		\payment\TerminalLib::applyToMarket($eSaleMarket, $cMarketDeviceOpen);

		new MarketDeviceUi()->getOpen($eSaleMarket, $cMarketDeviceOpen);

	}

	/** Le geste ordinaire, sans aucune course : le poste se ferme, sa réponse se rend, la liste garde l'autre poste. */
	public function testDeclaredReturnRendersWithAnotherOpenDevice(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$action = $this->executePage('doDeclareReturned', ['id' => $eMarketDevice['id'], 'sequence' => 0, 'origin' => 'settings'], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));
		$this->assertEquals(MarketDevice::RETURNED, MarketDevice::model()->whereId($eMarketDevice)->getValue('status'));
		$this->assertEquals(MarketDevice::OPEN, MarketDevice::model()->whereId($eMarketDeviceOther)->getValue('status'));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eMarketDeviceOther['id']], $data->cMarketDeviceOpen->getIds(), 'la liste rendue garde l\'autre poste');

	}

	/** Déclarer un poste perdu passe par la même relecture sous verrou et rend la même liste. */
	public function testDeclaredLostRendersWithAnotherOpenDevice(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']), [$eMarketDevice['id'], $eMarketDeviceOther['id']]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$action = $this->executePage('doDeclareLost', ['id' => $eMarketDevice['id']], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, get_class($action));
		$this->assertTrue(MarketDevice::model()->whereId($eMarketDevice)->getValue('lostAt') !== NULL);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eMarketDeviceOther['id']], $data->cMarketDeviceOpen->getIds(), 'la liste rendue garde l\'autre poste');

	}

	/**
	 * Le rejeu : la route a lu le poste ouvert et passé acceptReturn(), un autre rendu a été validé avant la relecture
	 * sous verrou. Il ne se rejoue pas par la route, qui refuse un poste déjà fermé : `$e` est ici ce qu'elle tenait. Le
	 * service se rend tel quel, sans second maillon, et l'auteur du premier rendu reste.
	 */
	public function testConcurrentReturnKeepsTheFirstAndStillRenders(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->takeService($eSaleMarket, self::KEY_OTHER);

		$eMarketDeviceRead = $this->getElement($eMarketDevice);

		$this->assertTrue($eMarketDeviceRead->acceptReturn(), 'la route a lu le poste ouvert');

		$eUserFirst = $this->getAdmin();

		$this->returnService($eMarketDevice, 0);

		$eMarketDeviceReturned = MarketDevice::model()
			->select(['returnedAt', 'returnedBy', 'lastSeenAt'])
			->whereId($eMarketDevice)
			->get();

		$signatures = \securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE)
			->whereReference($eMarketDevice['id'])
			->count();

		$fw = new \FailWatch();

		MarketDeviceLib::returnService($eMarketDeviceRead, ['sequence' => 0, 'pending' => 0], new \user\User(['id' => $eUserFirst['id'] + 1]));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertTrue($eMarketDeviceRead['replayed'], 'le rendu second est un rejeu');
		$this->assertEquals(MarketDevice::RETURNED, $eMarketDeviceRead['status'], 'l\'élément porte l\'état de la ligne');
		$this->assertEquals($eUserFirst['id'], $eMarketDeviceRead['returnedBy']['id'], 'l\'élément porte l\'auteur du premier rendu');

		$eMarketDeviceAfter = MarketDevice::model()
			->select(['returnedAt', 'returnedBy', 'lastSeenAt'])
			->whereId($eMarketDevice)
			->get();

		$this->assertEquals($eMarketDeviceReturned['returnedAt'], $eMarketDeviceAfter['returnedAt'], 'un rejeu n\'écrit rien');
		$this->assertEquals($eMarketDeviceReturned['returnedBy']['id'], $eMarketDeviceAfter['returnedBy']['id'], 'un rejeu n\'écrit rien');
		$this->assertEquals($eMarketDeviceReturned['lastSeenAt'], $eMarketDeviceAfter['lastSeenAt'], 'un rejeu n\'écrit rien');

		$this->assertEquals($signatures, \securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE)
			->whereReference($eMarketDevice['id'])
			->count(), 'un rejeu ne signe aucun second maillon');

		$this->renderOpen($eMarketDeviceRead);

	}

	/** Le rendu par l'appareil relit la même ligne : sa réponse garde les colonnes que l'appareil lit, sans le marché. */
	public function testDeviceReturnAnswersTheSession(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);
		$this->takeService($eSaleMarket, self::KEY_OTHER);

		$input = [
			'id' => $eMarketDevice['id'],
			'sequence' => 0,
			'pending' => 0,
			'seal' => MarketDeviceLib::sealReturn($this->getSecret(self::KEY), $eMarketDevice, 0),
		];

		foreach([FALSE, TRUE] as $replayed) {

			$action = $this->executePage('doReturn', $input, $this->getAdmin());

			$this->assertTrue($action instanceof \ViewAction, get_class($action));

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals($replayed, $data->e['replayed'], 'le rendu renvoyé est un rejeu');
			$this->assertEquals(MarketDevice::RETURNED, $data->e['status']);

		}

	}

}
?>
