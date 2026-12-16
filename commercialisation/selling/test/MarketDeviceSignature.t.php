<?php
namespace selling;

/**
 * Les deux sources signées de la caisse hors ligne (chantier caisse, lot L2a) : le service d'un appareil
 * (`MARKET_DEVICE`, à la prise et au rendu) et l'envoi mis de côté (`MARKET_DEVICE_SET_ASIDE`). Chacune tient sa
 * propre chaîne, et le contrôle voit une ligne retouchée hors du Lib.
 *
 * La donnée signée d'un service ouvert ne bouge pas pendant que sa séquence avance (`MarketDeviceService`), et le
 * contenu retouché d'une mise de côté se voit à son empreinte (`MarketDeviceSetAside`).
 *
 * Lancement : dev/test package=selling file=MarketDeviceSignature
 */
class MarketDeviceSignatureTest extends MarketDeviceFixtureTest {

	const KEY = '8d9e0f1a-2b3c-4d5e-af60-718293a4b5c6';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Les maillons d'une source, dans l'ordre de la chaîne. */
	protected function getChain(string $source): \Collection {

		return \securing\Signature::model()
			->select(['id', 'reference', 'hmac', 'hmacChained'])
			->whereSource($source)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	protected function setAside(Sale $eSaleMarket, int $sequence): MarketDeviceSetAside {

		$fw = new \FailWatch();

		$eSale = $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::datetime(),
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $eSale['eMarketDeviceSetAside'];

	}

	protected function closedMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		return [SaleLib::getById($eSaleMarket['id']), $eMarketDevice];

	}

	public function testEachSourceHasItsOwnChain(): void {

		$cSignatureDevice = $this->getChain(\securing\Signature::MARKET_DEVICE);
		$cSignatureSetAside = $this->getChain(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

		$hmacDevice = $cSignatureDevice->empty() ? NULL : $cSignatureDevice->last()['hmac'];
		$hmacSetAside = $cSignatureSetAside->empty() ? NULL : $cSignatureSetAside->last()['hmac'];

		[$eSaleMarket, $eMarketDevice] = $this->closedMarket();

		// Lue après la clôture, qui signe le marché
		$sales = $this->getChain(\securing\Signature::SALE)->count();

		$eMarketDeviceSetAside = $this->setAside($eSaleMarket, 1);

		$this->returnService($eMarketDevice, 1);

		$cSignatureDeviceAfter = $this->getChain(\securing\Signature::MARKET_DEVICE);
		$cSignatureSetAsideAfter = $this->getChain(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

		$cSignatureTaken = $cSignatureDeviceAfter->find(fn($eSignature) => $eSignature['reference'] === $eMarketDevice['id']);

		$hmacs = [];
		$hmacsChained = [];

		foreach($cSignatureTaken as $eSignature) {
			$hmacs[] = $eSignature['hmac'];
			$hmacsChained[] = $eSignature['hmacChained'];
		}

		$this->assertEquals(3, count($hmacs), 'la prise, le constat de clôture et le rendu');
		$this->assertEquals($hmacDevice, $hmacsChained[0], 'la prise chaîne sur le dernier maillon des services');
		$this->assertEquals($hmacs[0], $hmacsChained[1], 'le constat sur la prise');
		$this->assertEquals($hmacs[1], $hmacsChained[2], 'le rendu sur le constat');

		$eSignatureSetAside = $cSignatureSetAsideAfter->last();

		$this->assertEquals($eMarketDeviceSetAside['id'], $eSignatureSetAside['reference']);
		$this->assertEquals($hmacSetAside, $eSignatureSetAside['hmacChained'], 'la mise de côté chaîne sur le dernier maillon des mises de côté, pas sur celui du service');

		$this->assertEquals($sales, $this->getChain(\securing\Signature::SALE)->count(), 'la chaîne des ventes ne bouge pas');

	}

	/** La première signature d'une source part de rien : la table vidée de cette source dans la transaction du test. */
	public function testFirstSignatureOfAnEmptySourceIsChainedOnNothing(): void {

		// Sans le Lib : un maillon ne se retire jamais, et c'est la source vide, celle de toute structure avant sa
		// première mise de côté, que le cas éprouve. La transaction du test rend les lignes retirées
		\securing\Signature::model()
			->whereSource(\securing\Signature::MARKET_DEVICE_SET_ASIDE)
			->delete();

		[$eSaleMarket] = $this->closedMarket();

		$this->setAside($eSaleMarket, 1);

		$cSignature = $this->getChain(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

		$this->assertEquals(1, $cSignature->count());
		$this->assertEquals(NULL, $cSignature->first()['hmacChained']);

		$this->setAside($eSaleMarket, 2);

		$cSignature = $this->getChain(\securing\Signature::MARKET_DEVICE_SET_ASIDE);

		$this->assertEquals($cSignature->first()['hmac'], $cSignature->last()['hmacChained'], 'la seconde chaîne sur la première');

	}

	/** Le contrôle d'un service voit un état, une séquence ou une heure de rendu retouchés hors du Lib. */
	public function testControlSeesATamperedService(): void {

		[, $eMarketDevice] = $this->closedMarket();

		$this->returnService($eMarketDevice, 0);

		// Borné à ce service : la structure de test porte aussi ceux que d'autres tests ou décors ont laissés
		$this->assertEquals([], $this->controlService($eMarketDevice));

		$cases = [
			'rouvert' => ['status' => MarketDevice::OPEN],
			'séquence avancée' => ['sequence' => 4],
			'heure de rendu déplacée' => ['returnedAt' => '2001-01-01 12:00:00'],
		];

		foreach($cases as $case => $values) {

			$valuesBefore = MarketDevice::model()
				->select(array_keys($values))
				->whereId($eMarketDevice)
				->get()
				->extracts(array_keys($values));

			// Sans le Lib : la retouche faite hors de lui est ce que le contrôle doit voir
			MarketDevice::model()->whereId($eMarketDevice)->update($values);

			$this->assertEquals([$eMarketDevice['id']], array_keys($this->controlService($eMarketDevice)), $case);

			MarketDevice::model()->whereId($eMarketDevice)->update($valuesBefore);

		}

		$this->assertEquals([], $this->controlService($eMarketDevice), 'le service remis en état se contrôle juste');

	}

	private function controlService(MarketDevice $eMarketDevice): array {
		return array_intersect_key(MarketDeviceLib::controlSignatures($this->eStructure), [$eMarketDevice['id'] => TRUE]);
	}

}
?>
