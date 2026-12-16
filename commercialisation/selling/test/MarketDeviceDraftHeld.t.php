<?php
namespace selling;

/**
 * Les ventes en cours qui retiennent la clôture d'une caisse et la fermeture d'un poste (chantier caisse, lot
 * cloture-recuperer) : celles qu'un poste de caisse qui partage encore tient ou va recevoir, sans carte passée au
 * TPE. Une vente partie sur un autre appareil se reconnait à sa pierre tombale, qui vit chez un autre poste.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDraftHeld
 */
class MarketDeviceDraftHeldTest extends MarketDeviceDraftFixtureTest {

	/** Les ventes retenues du marché, relu comme la page le lit. */
	protected function getHeld(Sale $eSaleMarket): \Collection {
		return MarketDeviceDraftLib::getHeldByMarket(SaleLib::getById($eSaleMarket['id']));
	}

	/** Les ids que l'appareil a donnés aux ventes de la collection, `NULL` pour une vente qui n'est pas encore prise. */
	protected function getDrafts(\Collection $cMarketDeviceDraft): array {

		$drafts = [];

		// getColumn() saute une valeur nulle
		foreach($cMarketDeviceDraft as $eMarketDeviceDraft) {
			$drafts[] = $eMarketDeviceDraft['draft'];
		}

		return $drafts;

	}

	public function testHeldLeavesOutCardsAndRecorded(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$method = $this->getMethod()['id'];

		$this->share($eMarketDevice, [
			$this->getDraft($eSaleMarket, 1, more: ['createdAt' => '2026-10-30 11:40:00']),
			$this->getDraft($eSaleMarket, 2, more: ['createdAt' => '2026-10-30 11:41:00', 'payments' => [['method' => $method, 'amount' => 300, 'checkout' => 12]]]),
			$this->getDraft($eSaleMarket, 3, more: ['createdAt' => '2026-10-30 11:42:00', 'payments' => [['method' => $method, 'amount' => 100]]]),
			$this->getDraft($eSaleMarket, 4, more: ['createdAt' => '2026-10-30 11:43:00']),
		]);

		// Un poste qui répond retient aussi ses ventes, mais aucun autre appareil ne les lui prend
		$cMarketDeviceDraft = $this->getHeld($eSaleMarket);

		$this->assertEquals([1, 3, 4], $this->getDrafts($cMarketDeviceDraft), 'sans la vente à carte, les plus anciennes d\'abord');
		$this->assertEquals([FALSE, FALSE, FALSE], array_values($cMarketDeviceDraft->getColumn('stale')));
		$this->assertEquals([1, 1, 1], array_values($cMarketDeviceDraft->getColumn('articles')));
		$this->assertFalse($cMarketDeviceDraft->first()->acceptPull(), 'le poste qui répond termine sa vente');

		$this->setClock($this->getSilentTime());

		// La vente 4 est enregistrée depuis la clôture : sa ligne reste, pierre tombale sans `draft`
		$eMarketDeviceDraftRecorded = $cMarketDeviceDraft->find(fn(MarketDeviceDraft $e) => $e['draft'] === 4)->first();

		$this->assertEquals(NULL, MarketDeviceDraftLib::lockForRecording($eMarketDevice, $eMarketDeviceDraftRecorded));
		MarketDeviceDraftLib::closeRecorded($eMarketDevice, $eMarketDeviceDraftRecorded);

		$cMarketDeviceDraft = $this->getHeld($eSaleMarket);

		$this->assertEquals([1, 3], $this->getDrafts($cMarketDeviceDraft), 'sans la vente enregistrée');
		$this->assertEquals([TRUE, TRUE], array_values($cMarketDeviceDraft->getColumn('stale')));
		$this->assertTrue($cMarketDeviceDraft->first()->acceptPull(), 'le poste muet laisse prendre sa vente');

		$this->assertEquals($cMarketDeviceDraft->getIds(), MarketDeviceDraftLib::getHeldByMarketDevice($eMarketDevice)->getIds(), 'les mêmes ventes retiennent la fermeture du poste');

	}

	public function testHeldCountsATransferOnItsWay(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceTarget = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDeviceTarget, []);
		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		$fw = new \FailWatch();

		$eMarketDeviceDraft = MarketDeviceDraftLib::transfer($eMarketDevice, $eMarketDeviceTarget, $this->getDraft($eSaleMarket, 1));

		$this->assertTrue($fw->ok(), 'le transfert passe : '.json_encode($fw->get()));

		// La vente n'a plus d'id sur aucun appareil tant que le destinataire ne l'a pas prise
		$cMarketDeviceDraft = $this->getHeld($eSaleMarket);

		$this->assertEquals([$eMarketDeviceDraft['id']], $cMarketDeviceDraft->getIds(), 'la vente en transit retient la clôture');
		$this->assertEquals([NULL], $this->getDrafts($cMarketDeviceDraft));
		$this->assertTrue($cMarketDeviceDraft->first()['marketDevice']->is($eMarketDeviceTarget), 'sur le poste qui la reçoit');

		$this->assertEquals([$eMarketDeviceDraft['id']], MarketDeviceDraftLib::getHeldByMarketDevice($eMarketDeviceTarget)->getIds());
		$this->assertEquals([], MarketDeviceDraftLib::getHeldByMarketDevice($eMarketDevice)->getIds(), 'le poste qui a donné ne retient plus rien');

		// Prise par le destinataire, elle reste retenue, sous l'id qu'il lui donne
		$draft = MarketDeviceDraftLib::getDeviceDraft($this->share($eMarketDeviceTarget, [])['cMarketDeviceDraftReceived']->first());

		$this->share($eMarketDeviceTarget, [['id' => 7] + $draft]);

		$cMarketDeviceDraft = $this->getHeld($eSaleMarket);

		$this->assertEquals([$eMarketDeviceDraft['id']], $cMarketDeviceDraft->getIds());
		$this->assertEquals([7], $this->getDrafts($cMarketDeviceDraft));

	}

	public function testHeldLeavesOutAClosedOrLostDevice(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);
		$this->share($eMarketDeviceOther, [$this->getDraft($eSaleMarket, 2)]);

		$this->setClock($this->getSilentTime());

		$eMarketDeviceDraft = $this->getHeld($eSaleMarket)->find(fn(MarketDeviceDraft $e) => $e['marketDevice']->is($eMarketDevice))->first();

		$this->assertEquals([1, 2], $this->getDrafts($this->getHeld($eSaleMarket)));
		$this->assertTrue($eMarketDeviceDraft->acceptPull());

		// Le produit efface les ventes en cours d'un poste dans la transaction qui le clôt ou le déclare perdu
		// (MarketDeviceDraftLib::deleteByMarketDevice()) : un poste qui ne partage plus et garde une ligne ne se
		// fabrique que par une écriture directe, celle de la clôture avant sa purge
		foreach(['closedAt', 'lostAt'] as $property) {

			$eMarketDevice[$property] = MarketDevice::model()->now();
			MarketDeviceLib::update($eMarketDevice, [$property]);

			$this->assertEquals([2], $this->getDrafts($this->getHeld($eSaleMarket)), $property.' : le poste ne retient plus la clôture');

			$eMarketDeviceDraft['marketDevice'][$property] = $eMarketDevice[$property];

			$this->assertFalse($eMarketDeviceDraft->acceptPull(), $property.' : rien ne se prend à ce poste');

			$eMarketDevice[$property] = NULL;
			MarketDeviceLib::update($eMarketDevice, [$property]);

			$eMarketDeviceDraft['marketDevice'][$property] = NULL;

		}

		$this->assertEquals([1, 2], $this->getDrafts($this->getHeld($eSaleMarket)), 'le poste remis d\'aplomb retient de nouveau');

	}

	public function testTakenOnlyByAnotherDevice(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceTarget = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDeviceTarget, []);
		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1), $this->getDraft($eSaleMarket, 2), $this->getDraft($eSaleMarket, 3)]);

		$fw = new \FailWatch();

		MarketDeviceDraftLib::transfer($eMarketDevice, $eMarketDeviceTarget, $this->getDraft($eSaleMarket, 1));

		$this->assertTrue($fw->ok(), 'le transfert passe : '.json_encode($fw->get()));

		$this->setClock($this->getSilentTime());

		// La vente 2 est enregistrée depuis la clôture : sa pierre tombale désigne son propre poste
		$eMarketDeviceDraftRecorded = $this->getHeld($eSaleMarket)->find(fn(MarketDeviceDraft $e) => $e['draft'] === 2)->first();

		$this->assertEquals(NULL, MarketDeviceDraftLib::lockForRecording($eMarketDevice, $eMarketDeviceDraftRecorded));
		MarketDeviceDraftLib::closeRecorded($eMarketDevice, $eMarketDeviceDraftRecorded);

		$this->assertTrue(MarketDeviceDraftLib::isTaken($eMarketDevice, 1), 'la vente transférée vit chez un autre poste');
		$this->assertTrue(MarketDeviceDraftLib::isRecorded($eMarketDevice, 2), 'la vente enregistrée est restée au sien');
		$this->assertFalse(MarketDeviceDraftLib::isTaken($eMarketDevice, 2), 'une vente enregistrée n\'est pas partie');
		$this->assertFalse(MarketDeviceDraftLib::isTaken($eMarketDevice, 3), 'une vente que le poste tient n\'est pas partie');
		$this->assertFalse(MarketDeviceDraftLib::isTaken($eMarketDeviceTarget, 1), 'le poste qui reçoit n\'a rien donné');

	}

}
?>
