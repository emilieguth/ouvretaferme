<?php
namespace selling;

/**
 * La vente en cours qu'un poste de caisse a payée ou annulée quitte la liste partagée dès que le serveur reçoit la
 * vente, sans attendre le partage suivant du poste, qu'une coupure du réseau peut retarder longtemps : la même vente
 * se lisait sinon à la fois en cours et payée sur les autres écrans. L'envoi désigne la vente en cours d'où il sort
 * par `draft`, hors de la forme scellée.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDraftSold
 */
class MarketDeviceDraftSoldTest extends MarketDeviceDraftFixtureTest {

	/** L'envoi de la vente `$sequence` du poste de clé `$key`, sortie de la vente en cours `$draft` quand elle est donnée. */
	protected function getInput(string $key, int $sequence, ?int $draft, array $more = []): array {

		return $more + [
			'key' => $key,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => '2026-10-30 11:54:00',
			'createdAt' => '2026-10-30 11:52:08',
		] + (($draft === NULL) ? [] : ['draft' => $draft]);

	}

	protected function receive(Sale $eSaleMarket, array $input, bool $acceptCanceled = FALSE): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, $input), $this->getAdmin(), acceptCanceled: $acceptCanceled);

		$this->assertTrue($fw->ok(), 'la vente passe : '.json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'la vente est reçue');

		return $eSale;

	}

	/** Les ventes en cours que les autres écrans lisent, par poste et id de l'appareil, `T` pour une vente qui part par transfert. */
	protected function getShared(Sale $eSaleMarket): array {

		$shared = [];

		foreach(MarketDeviceDraftLib::getSharedByMarket(SaleLib::getById($eSaleMarket['id'])) as $eMarketDeviceDraft) {
			$draft = MarketDeviceDraft::model()->whereId($eMarketDeviceDraft)->getValue('draft');
			$shared[] = $eMarketDeviceDraft['marketDevice']['id'].':'.($draft ?? 'T');
		}

		sort($shared);

		return $shared;

	}

	public function testPaidDraftLeavesTheList(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceOther = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1), $this->getDraft($eSaleMarket, 2)]);
		$this->share($eMarketDeviceOther, [$this->getDraft($eSaleMarket, 1)]);

		// La vente 1 est payée et reçue, puis le réseau tombe : le poste ne partage plus rien
		$this->receive($eSaleMarket, $this->getInput(self::KEY, 1, 1));

		$this->assertEquals([2 => 1], $this->getRevisions($eMarketDevice), 'la vente payée quitte la liste du poste, l\'autre reste');
		$this->assertEquals([$eMarketDevice['id'].':2', $eMarketDeviceOther['id'].':1'], $this->getShared($eSaleMarket), 'les autres écrans ne la lisent plus en cours, et la vente de même id d\'un autre poste reste');

		// Le partage suivant du poste, qui ne la porte plus, ne la recrée pas
		$shared = $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 2)]);

		$this->assertEquals([2 => 1], $shared['shared']);
		$this->assertEquals([2 => 1], $this->getRevisions($eMarketDevice));

		// Le renvoi de la vente déjà reçue, réponse perdue, ne touche plus rien
		$this->receive($eSaleMarket, $this->getInput(self::KEY, 1, 1));

		$this->assertEquals([2 => 1], $this->getRevisions($eMarketDevice));

	}

	public function testEmptyDraftIsNotShared(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1), $this->getDraft($eSaleMarket, 2)]);

		$this->receive($eSaleMarket, $this->getInput(self::KEY, 1, 1));

		// « Nouvelle vente », pas encore de ligne, envoyée par un appareil d'avant le lot : elle ne se partage pas, et le
		// partage passe pour les autres
		$this->setClock('2026-10-30 11:55:00');

		$shared = $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 2), $this->getDraft($eSaleMarket, 3, 1, ['total' => 0, 'items' => []])]);

		$this->assertEquals([2 => 1], $shared['shared'], 'la vente sans ligne ne se partage pas, les autres si');
		$this->assertEquals([2 => 1], $this->getRevisions($eMarketDevice));
		$this->assertEquals('2026-10-30 11:55:00', MarketDevice::model()->whereId($eMarketDevice)->getValue('signaledAt'), 'et le poste donne signe de vie');

		// La vente 2 vidée de ses lignes quitte la liste, comme une vente absente
		$shared = $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 2, 2, ['total' => 0, 'items' => []])]);

		$this->assertEquals([], $shared['shared']);
		$this->assertEquals([], $this->getRevisions($eMarketDevice));

	}

	public function testCanceledDraftLeavesTheList(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		$eSale = $this->receive($eSaleMarket, $this->getInput(self::KEY, 1, 1, ['canceled' => TRUE]), acceptCanceled: TRUE);

		$this->assertEquals(Sale::CANCELED, SaleLib::getById($eSale['id'])['preparationStatus'], 'la vente est reçue annulée');
		$this->assertEquals([], $this->getRevisions($eMarketDevice), 'la vente annulée quitte la liste');

	}

	public function testSendWithoutDraftKeepsTheList(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		// Un appareil d'une version qui ne désigne pas sa vente en cours, ou l'avoir d'une correction, qui n'en sort pas :
		// la liste attend le partage suivant
		$this->receive($eSaleMarket, $this->getInput(self::KEY, 1, NULL));

		$this->assertEquals([1 => 1], $this->getRevisions($eMarketDevice));

	}

	public function testDraftFormIsRefused(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);

		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 1)]);

		$fw = new \FailWatch();

		$eSale = MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, $this->getInput(self::KEY, 1, 0)), $this->getAdmin());

		$this->assertTrue($eSale->empty(), 'un id d\'appareil hors de sa forme refuse l\'envoi');
		$this->assertTrue($fw->has('MarketDeviceDraft::draft.check'), json_encode($fw->get()));
		$this->assertEquals([1 => 1], $this->getRevisions($eMarketDevice), 'et ne touche à rien');

	}

	public function testTransferredDraftStays(): void {

		$this->setClock('2026-10-30 11:53:00');

		$eSaleMarket = $this->openMarket();
		$eMarketDevice = $this->takeDevice($eSaleMarket, self::KEY);
		$eMarketDeviceTarget = $this->takeDevice($eSaleMarket, self::KEY_OTHER);

		$this->share($eMarketDeviceTarget, [$this->getDraft($eSaleMarket, 1)]);
		$this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 5)]);

		$fw = new \FailWatch();
		$eMarketDeviceDraft = MarketDeviceDraftLib::transfer($eMarketDevice, $eMarketDeviceTarget, $this->getDraft($eSaleMarket, 5));
		$this->assertTrue($fw->ok(), 'le transfert passe : '.json_encode($fw->get()));

		// Le destinataire paie sa vente 1 avant d'avoir pris la vente transférée, qui reste à prendre
		$this->receive($eSaleMarket, $this->getInput(self::KEY_OTHER, 1, 1));

		$this->assertEquals([$eMarketDeviceTarget['id'].':T'], $this->getShared($eSaleMarket), 'la vente transférée reste lisible');

		// Il la prend sous son id 7, puis la paie : sa ligne garde la pierre tombale du transfert, et ne se lit plus
		$this->share($eMarketDeviceTarget, [$this->getDraft($eSaleMarket, 7, 1, ['transfer' => $eMarketDeviceDraft['id']])]);

		$this->assertEquals([$eMarketDeviceTarget['id'].':7'], $this->getShared($eSaleMarket));

		$this->receive($eSaleMarket, $this->getInput(self::KEY_OTHER, 2, 7));

		$this->assertEquals([], $this->getShared($eSaleMarket), 'la vente payée ne se lit plus');
		$this->assertEquals(1, MarketDeviceDraft::model()->whereId($eMarketDeviceDraft)->whereDraft(NULL)->whereTransferredFrom($eMarketDevice)->count(), 'la pierre tombale reste');

		// Le poste qui l'a donnée la partage encore, faute d'avoir lu la réponse : elle ne revient pas
		$shared = $this->share($eMarketDevice, [$this->getDraft($eSaleMarket, 5)]);

		$this->assertEquals([5], $shared['transferred']);
		$this->assertEquals([], $this->getShared($eSaleMarket));

	}

}
?>
