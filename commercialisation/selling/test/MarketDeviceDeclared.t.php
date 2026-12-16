<?php
namespace selling;

/**
 * Le gérant devant une vente que le téléphone a déclarée sans pouvoir la sceller (chantier caisse, lot S2) : mise de
 * côté sans numéro, et sans poste quand le serveur n'en connait aucun, elle s'ajoute au marché ou en est laissée
 * hors comme toute mise de côté, se montre dans la liste des postes de caisse avec son motif, et entre dans
 * l'archive. Les routes de l'API sont éprouvées dans `MarketSaleUnsealed`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceDeclared
 */
class MarketDeviceDeclaredTest extends MarketMobileFixtureTest {

	const KEY = '8d3f1a6c-2b9e-4c7d-a5f8-1e4b7c0d3a92';

	protected function openMarket(): Sale {
		return $this->createMarket(['preparationStatus' => Sale::SELLING]);
	}

	/** La vente déclarée, à 3 € réglée par le premier moyen de la caisse sauf `$more`, au nom de `$eUser`. */
	protected function declare(Sale $eSaleMarket, \user\User $eUser, array $more = []): MarketDeviceSetAside {

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$fw = new \FailWatch();

		$eMarketDeviceSetAside = MarketLib::declareFromMarket($eSaleMarket, $more + [
			'key' => bin2hex(random_bytes(16)),
			'reason' => MarketDeviceSetAside::SERVICE_UNANSWERED,
			'soldAt' => \Clock::date().' 10:00:00',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $eItemParent['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'payments' => [[
				'method' => $this->getMethod()['id'],
				'amount' => 300,
			]],
			'total' => 300,
		], $eUser);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $this->reload($eMarketDeviceSetAside);

	}

	protected function reload(MarketDeviceSetAside $e): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection() + ['market' => ['profile', 'preparationStatus']])
			->whereId($e)
			->get();

	}

	protected function resume(MarketDeviceSetAside $e): array {

		$fw = new \FailWatch();

		$eSale = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $e['id']]), $this->getAdmin());

		return [$eSale, $fw];

	}

	protected function getResumed(Sale $eSale): Sale {

		return Sale::model()
			->select(['preparationStatus', 'paymentStatus', 'priceIncludingVat', 'marketDevice', 'marketSequence', 'marketSeal', 'marketSoldAt', 'createdBy'])
			->whereId($eSale)
			->get();

	}

	public function testResumeWithoutDevice(): void {

		$eSaleMarket = $this->openMarket();
		$eUserSeller = $this->getSeller(self::SELLER);

		$eMarketDeviceSetAside = $this->declare($eSaleMarket, $eUserSeller);

		$this->assertTrue($eMarketDeviceSetAside->acceptResume(), 'le gérant peut l\'ajouter au marché');

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eSale->exists(), 'la vente est créée');

		$eSaleResumed = $this->getResumed($eSale);

		$this->assertEquals([Sale::DELIVERED, Sale::PAID, 3.0], [$eSaleResumed['preparationStatus'], $eSaleResumed['paymentStatus'], $eSaleResumed['priceIncludingVat']]);
		$this->assertTrue($eSaleResumed['marketDevice']->empty(), 'elle ne compte dans aucun poste');
		$this->assertEquals([NULL, NULL], [$eSaleResumed['marketSequence'], $eSaleResumed['marketSeal']], 'ni numéro ni sceau');
		$this->assertEquals(\Clock::date().' 10:00:00', $eSaleResumed['marketSoldAt'], 'l\'heure du téléphone');
		$this->assertEquals($eUserSeller['id'], $eSaleResumed['createdBy']['id'], 'au nom de qui l\'a déclarée');

		$eMarketDeviceSetAsideResumed = $this->reload($eMarketDeviceSetAside);

		$this->assertEquals([MarketDeviceSetAside::RESUMED, $eSale['id'], $this->getAdmin()['id']], [$eMarketDeviceSetAsideResumed['status'], $eMarketDeviceSetAsideResumed['sale']['id'], $eMarketDeviceSetAsideResumed['handledBy']['id']]);
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));
		$this->assertEquals([], \securing\SignatureControlLib::controlHmac($this->eStructure, \securing\Signature::MARKET_DEVICE_SET_ASIDE));

		// L'archive relit la vente reprise sans numéro de suite à elle
		$this->assertEquals(MarketDeviceSetAside::model()->whereId($eMarketDeviceSetAside)->getValue('sale')['id'], $eSale['id']);
		$this->assertTrue(MarketDeviceSetAsideLib::getBySale($eSaleResumed)->empty());

	}

	public function testResumeWithDevice(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$eMarketDeviceSetAside = $this->declare($eSaleMarket, $this->getAdmin(), ['reason' => MarketDeviceSetAside::SECRET_MISSING, 'marketDevice' => $eMarketDevice['id']]);

		$this->assertEquals($eMarketDevice['id'], $eMarketDeviceSetAside['marketDevice']['id']);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAside);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eSaleResumed = $this->getResumed($eSale);

		$this->assertEquals($eMarketDevice['id'], $eSaleResumed['marketDevice']['id'], 'la vente porte le poste');
		$this->assertEquals(NULL, $eSaleResumed['marketSequence']);
		$this->assertTrue(MarketDeviceSetAsideLib::getBySale(SaleLib::getById($eSale['id']))->empty(), 'aucun numéro de suite à rendre à l\'archive');
		$this->assertEquals([], MarketDeviceSetAsideLib::getResumedByMarketDevice($eMarketDevice), 'le poste ne la compte pas parmi ses envois repris');

		// Le poste avance toujours par ses envois scellés
		$sent = $this->sendFromDevice($eSaleMarket, [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:10:00',
		]);

		$this->assertTrue($sent->exists(), 'la vente suivante du poste est reçue');
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	public function testResumeRefusals(): void {

		$eSaleMarket = $this->openMarket();

		$eMarketDeviceSetAsideFree = $this->declare($eSaleMarket, $this->getAdmin(), ['payments' => [], 'total' => 0]);

		$this->assertFalse($eMarketDeviceSetAsideFree->acceptResume(), 'une vente sans règlement ne se propose pas à la reprise');
		$this->assertTrue($eMarketDeviceSetAsideFree->acceptDismiss(), 'elle se laisse hors du marché');

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAsideFree);

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), 'et qui la poste quand même est refusé : '.json_encode($fw->get()));

		$eCustomer = $this->createCustomerIndividual();
		$eCustomer['structure'] = $this->eStructure;
		\payment\WalletLib::enable($eCustomer, 10.0);

		$eMarketDeviceSetAsideWallet = $this->declare($eSaleMarket, $this->getAdmin(), [
			'customer' => $eCustomer['id'],
			'payments' => [['method' => \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::WALLET)['id'], 'amount' => 300]],
		]);

		$this->assertFalse($eMarketDeviceSetAsideWallet->acceptResume(), 'une vente réglée par la cagnotte ne se propose pas à la reprise');

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAsideWallet);

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), 'et qui la poste quand même est refusé : '.json_encode($fw->get()));
		$this->assertEquals(10.0, CustomerLib::getById($eCustomer['id'])['wallet'], 'la cagnotte n\'est pas débitée');

		$eMarketDeviceSetAsideTotal = $this->declare($eSaleMarket, $this->getAdmin(), ['total' => 5000]);

		$this->assertFalse($eMarketDeviceSetAsideTotal->acceptResume(), 'un total vu de 50 € pour 3 € réglés ne se propose pas à la reprise');
		$this->assertTrue(
			MarketDeviceSetAsideLib::getSha256($eMarketDeviceSetAsideTotal['content']) !== MarketDeviceSetAsideLib::getSha256(['total' => 300] + $eMarketDeviceSetAsideTotal['content']),
			'le total que le gérant voit entre dans l\'empreinte : retouché hors du Lib, la vente ne se reprend plus'
		);

		[$eSale, $fw] = $this->resume($eMarketDeviceSetAsideTotal);

		$this->assertTrue($eSale->empty());
		$this->assertTrue($fw->has('MarketDeviceSetAside::resume'), 'et qui la poste quand même est refusé : '.json_encode($fw->get()));

		$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'aucune vente');

		$eMarketDeviceSetAside = $this->declare($eSaleMarket, $this->getAdmin());

		$close = $this->closeFromApi($eSaleMarket);
		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$eMarketDeviceSetAside = $this->reload($eMarketDeviceSetAside);
		$eMarketDeviceSetAside['eSaleTaken'] = new Sale();
		$eMarketDeviceSetAside['checkoutLost'] = FALSE;

		$this->assertFalse($eMarketDeviceSetAside->acceptResume(), 'sur un marché clôturé');

		$eMarketDeviceSetAside['reason'] = MarketDeviceSetAside::UNSEALED_DONE;
		$eMarketDeviceSetAside['market']['preparationStatus'] = Sale::SELLING;

		$this->assertFalse($eMarketDeviceSetAside->acceptResume(), 'une vente déjà comptée par sa déclaration');

	}

	public function testDismissWithoutDevice(): void {

		$eSaleMarket = $this->openMarket();

		// La donnée signée d'une mise de côté sans poste se lit sans lever, à la création comme à l'issue
		$warnings = [];

		set_error_handler(function(int $code, string $message) use (&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		}, E_WARNING | E_NOTICE);

		try {

			$eMarketDeviceSetAside = $this->declare($eSaleMarket, $this->getAdmin());

			$fw = new \FailWatch();

			MarketDeviceSetAsideLib::dismiss($this->reload($eMarketDeviceSetAside), $this->getAdmin());

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals(MarketDeviceSetAside::DISMISSED, $this->reload($eMarketDeviceSetAside)['status']);
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure));

	}

	public function testScreenAndArchive(): void {

		$this->setClock(\Clock::date().' 09:12:00');

		$eSaleMarket = $this->openMarket();

		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		$this->setClock(\Clock::date().' 11:00:00');

		$this->declare($eSaleMarket, $this->getAdmin(), ['reason' => MarketDeviceSetAside::SECRET_MISSING, 'marketDevice' => $eMarketDevice['id'], 'total' => -200, 'payments' => []]);
		$this->declare($eSaleMarket, $this->getAdmin(), ['payments' => [], 'total' => 0]);

		$warnings = [];

		set_error_handler(function(int $code, string $message) use (&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		}, E_WARNING | E_NOTICE | E_USER_WARNING);

		try {

			$cMarketDeviceSetAside = MarketDeviceSetAsideLib::getWaitingByMarket($eSaleMarket);
			new MarketDeviceUi()->getSetAside($cMarketDeviceSetAside);

			$output = ArchiveLib::getCsv(new Archive([
				'structure' => $this->eStructure,
				'from' => \Clock::date(),
				'to' => \Clock::date(),
			]));

		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'sans poste ni numéro, rien ne lève');

		$this->assertEquals(2, $cMarketDeviceSetAside->count());

		$secret = s("Le téléphone ne reconnait plus son poste de caisse");
		$unanswered = s("Ouverture du poste jamais reçue");

		$amounts = $cMarketDeviceSetAside->getColumn('amount');
		sort($amounts);

		$this->assertEquals([-2.0, 0.0], $amounts, 'le total que le vendeur a vu, d\'une consigne rendue comme d\'une vente sans règlement');
		$accepted = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {
			$accepted[] = $eMarketDeviceSetAside->acceptResume();
		}

		$this->assertEquals([FALSE, FALSE], $accepted, 'sans règlement, aucune des deux ne se propose à la reprise');

		$rows = [];
		$columns = NULL;
		$inside = FALSE;

		foreach($output as $line) {

			if(count($line) === 1) {
				$inside = ($line[0] === '*** '.s("VENTES MISES DE CÔTÉ").' ***');
				$columns = NULL;
				continue;
			}

			if($inside === FALSE) {
				continue;
			}

			if($columns === NULL) {
				$columns = $line;
				continue;
			}

			$rows[] = array_combine($columns, $line);

		}

		$rowsDeclared = array_values(array_filter($rows, fn(array $row) => $row[s("Numéro de suite")] === NULL));

		$this->assertEquals(2, count($rowsDeclared), 'les deux ventes déclarées sont archivées');
		$this->assertEquals([$eMarketDevice['id'], NULL], array_column($rowsDeclared, s("Numéro de caisse")), 'avec leur poste quand le serveur le connait');
		$this->assertEquals([$secret, $unanswered], array_column($rowsDeclared, s("Motif")));

	}

}
?>
