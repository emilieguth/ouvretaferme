<?php
namespace selling;

/**
 * L'archive montre la vente et son avoir, reliés, et tout ce que le poste a mis de côté : la correction ne retire rien de
 * ce qui a été encaissé (chantier caisse, lot corriger-b).
 *
 * Lancement : dev/test package=selling file=MarketDeviceCorrectArchive
 */
class MarketDeviceCorrectArchiveTest extends MarketDeviceCorrectFixtureTest {

	const SECTION_TRANSACTIONS = 'TRANSACTIONS';
	const SECTION_SET_ASIDE = 'VENTES MISES DE CÔTÉ';

	/**
	 * L'archive couvre toute la structure sur sa période, et un écran de la caisse éprouvé sur le décor y laisse ses
	 * lignes du jour : le test se joue un jour que le décor n'a pas vécu, et chaque ligne lue vient de lui.
	 */
	protected function openMarket(): array {

		$this->setClock('2020-03-11 08:00:00');

		return parent::openMarket();

	}

	/** Les lignes d'un tableau de l'archive, chaque ligne indexée par le titre de ses colonnes. */
	protected function getSection(string $section): array {

		$output = ArchiveLib::getCsv(new Archive([
			'structure' => $this->eStructure,
			'from' => \Clock::date(),
			'to' => \Clock::date(),
		]));

		$rows = [];
		$columns = NULL;
		$inside = FALSE;

		foreach($output as $line) {

			if(count($line) === 1) {
				$inside = ($line[0] === '*** '.$section.' ***');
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

			$this->assertEquals(count($columns), count($line), 'la ligne a autant de cellules que le tableau a de colonnes');

			$rows[] = array_combine($columns, $line);

		}

		return $rows;

	}

	protected function getTransaction(Sale $eSale): array {

		$reference = ArchiveUi::getSaleReference(SaleLib::getById($eSale['id']));
		$row = array_find($this->getSection(self::SECTION_TRANSACTIONS), fn(array $row) => $row['Référence'] === $reference);

		$this->assertTrue($row !== NULL, $reference.' figure à l\'archive');

		return $row ?? [];

	}

	protected function close(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $sequence): void {

		$this->returnService($eMarketDevice, $sequence);

		$fw = new \FailWatch();

		MarketLib::close(SaleLib::getById($eSaleMarket['id']));

		$this->assertTrue($fw->ok(), 'le marché se clôt : '.json_encode($fw->get()));

	}

	public function testSaleAndCorrectionAreBothArchivedAndLinked(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2));
		$eSaleNew = $this->receive($eSaleMarket, 3);

		$this->close($eSaleMarket, $eMarketDevice, 3);

		$eSale = SaleLib::getById($eSale['id']);
		$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

		// Sans le Lib : le nom d'un compte du décor, retouché dans la transaction du test pour porter ce qu'une page encode
		\user\User::model()->update($this->getAdmin(), ['firstName' => 'Jean & Marie', 'lastName' => 'O\'Neil']);

		$rowOrigin = $this->getTransaction($eSale);
		$rowCredit = $this->getTransaction($eSaleCredit);
		$rowNew = $this->getTransaction($eSaleNew);

		$this->assertEquals('Vente', $rowOrigin['Type d\'opération'], 'l\'origine reste une vente');
		$this->assertEquals(SaleUi::p('preparationStatus')->values[Sale::DELIVERED], $rowOrigin['État de la transaction'], 'jamais annulée en base');
		$this->assertEquals(NULL, $rowOrigin['Référence d\'origine']);

		$this->assertEquals('Avoir', $rowCredit['Type d\'opération']);
		$this->assertEquals(ArchiveUi::getSaleReference($eSale), $rowCredit['Référence d\'origine'], 'l\'avoir cite sa vente');
		$this->assertEquals(ArchiveUi::getSaleReference($eSaleMarket), $rowCredit['Marché d\'origine'], 'et son marché');
		$this->assertEquals(2, $rowCredit['Numéro de suite']);
		$this->assertEquals($eMarketDevice['id'], $rowCredit['Numéro de caisse']);
		$this->assertEquals('Jean & Marie O\'Neil', $rowCredit['Porteur du service'], 'le porteur du service, en clair');
		$this->assertEquals(\Clock::date().' 09:30:00', $rowCredit['Heure de l\'appareil']);
		$this->assertTrue($rowCredit['Heure de réception'] !== NULL);

		$this->assertEquals('Vente', $rowNew['Type d\'opération'], 'la neuve est une vente ordinaire');
		$this->assertEquals(NULL, $rowNew['Référence d\'origine'], 'sans lien en base');

	}

	/** Ni un duplicata, à total positif, ni un total négatif sans origine ne sont des avoirs. */
	public function testOnlyACreditNoteWithItsOriginIsACreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$eSaleDuplicate = $this->receive($eSaleMarket, 2);
		$eSaleNegative = $this->receive($eSaleMarket, 3);

		// Sans le Lib : le décor ne veut que le lien et le signe, et build() n'a rien à y vérifier
		Sale::model()->update($eSaleDuplicate, ['duplicateOf' => $eSale]);
		Sale::model()->update($eSaleNegative, ['priceIncludingVat' => -3.0]);

		foreach([$eSaleDuplicate, $eSaleNegative] as $eSaleRead) {

			$row = $this->getTransaction($eSaleRead);

			$this->assertEquals('Vente', $row['Type d\'opération']);
			$this->assertEquals(NULL, $row['Référence d\'origine']);

		}

	}

	public function testOnlineSaleLeavesTheDeviceColumnsEmpty(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		// Une vente sans clé sur un marché à poste, que seule l'API y écrit
		$eSaleOnline = MarketLib::createFromMarket(SaleLib::getById($eSaleMarket['id']), acceptDeviceEngaged: TRUE);

		$this->close($eSaleMarket, $eMarketDevice, 0);

		$row = $this->getTransaction($eSaleOnline);

		foreach(['Référence d\'origine', 'Marché d\'origine', 'Numéro de caisse', 'Numéro de suite', 'Heure de l\'appareil', 'Heure de réception', 'Porteur du service'] as $column) {
			$this->assertEquals(NULL, $row[$column], $column.' reste vide hors poste');
		}

	}

	public function testResumedSaleReadsItsNumberOnItsSetAside(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$input = $this->getInput(1);
		$input['marketSeal'] = 'b'.str_repeat('0', 63);

		$this->receive($eSaleMarket, 1);

		// Le numéro 1 déjà reçu, sous un autre envoi : mise de côté reprenable
		$fw = new \FailWatch();

		$eSaleSetAside = $this->send($eSaleMarket, $this->getInput(1, ['soldAt' => \Clock::date().' 09:05:00']));

		$this->assertTrue($fw->ok(), 'l\'envoi est mis de côté : '.json_encode($fw->get()));

		$eMarketDeviceSetAside = $eSaleSetAside['eMarketDeviceSetAside'];

		// Sans le Lib : la réception est l'heure de l'écriture, qu'aucun envoi ne choisit ; postérieure à la vente, elle ne la borne pas
		MarketDeviceSetAside::model()->whereId($eMarketDeviceSetAside['id'])->update(['createdAt' => \Clock::date().' 12:00:00']);

		$eSaleResumed = MarketLib::resumeFromMarket(MarketDeviceSetAside::model()->select(MarketDeviceSetAside::getSelection())->whereId($eMarketDeviceSetAside['id'])->get(), $this->getAdmin());

		$this->assertTrue($eSaleResumed->exists(), 'la reprise fait naitre une vente');

		$this->close($eSaleMarket, $eMarketDevice, 1);

		$row = $this->getTransaction($eSaleResumed);

		$this->assertEquals(1, $row['Numéro de suite'], 'le numéro du ticket, gardé par la mise de côté');
		$this->assertEquals(\Clock::date().' 12:00:00', $row['Heure de réception'], 'la réception aussi');

		$rows = $this->getSection(self::SECTION_SET_ASIDE);

		$this->assertEquals(ArchiveUi::getSaleReference(SaleLib::getById($eSaleResumed['id'])), $rows[0]['Référence de la vente reprise'], 'la section nomme la reprise');
		$this->assertEquals('Ajoutée au marché', $rows[0]['État']);

	}

	public function testSetAsideSection(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->send($eSaleMarket, $this->getCorrection($eSale, 2));
		$this->send($eSaleMarket, $this->getCorrection($eSale, 3));

		$eItem = Item::model()->select('name', 'vatRate', 'parent')->whereSale($eSale)->get();
		$eItemParent = Item::model()->select('name', 'vatRate')->whereId($eItem['parent'])->get();

		// Sans le Lib : la ligne d'une autre structure ne se fabrique pas depuis celle-ci
		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => new \structure\Structure(['id' => $this->eStructure['id'] + 1]),
			'market' => $eSaleMarket,
			'marketDevice' => MarketDevice::model()->select('id')->whereMarket($eSaleMarket)->get(),
			'sequence' => 9,
			'reason' => MarketDeviceSetAside::AFTER_CLOSE,
			'content' => ['key' => self::KEY, 'sequence' => 9, 'chainHash' => NULL, 'soldAt' => \Clock::date().' 09:00:00'],
			'sha256' => str_repeat('c', 64),
			'user' => $this->getAdmin(),
		]);

		$this->inStructure($eMarketDeviceSetAside['structure'], fn() => MarketDeviceSetAside::model()->insert($eMarketDeviceSetAside));

		$rows = $this->getSection(self::SECTION_SET_ASIDE);

		$this->assertEquals(1, count($rows), 'le second avoir est à l\'archive, seul de la structure');
		$this->assertEquals(MarketDeviceSetAsideUi::p('reason')->values[MarketDeviceSetAside::CORRECTION_REFUSED], $rows[0]['Motif']);
		$this->assertEquals('En attente', $rows[0]['État']);
		$this->assertEquals(1, $rows[0]['Numéro de suite d\'origine'], 'le numéro corrigé');
		$this->assertEquals(\util\TextUi::csvNumber(-3.0), $rows[0]['Montant TTC']);
		$this->assertTrue(str_contains($rows[0]['Lignes'], $eItemParent['name']), 'le libellé est relu sur l\'article du marché');
		$this->assertTrue(str_contains($rows[0]['Règlements'], $this->getMethod()['name']), 'le mode est nommé');

	}

	/** Écrits sans le Lib : la mise de côté d'avant le détail des envois et un article perdu ne se fabriquent plus. */
	public function testHeaderOnlyAndUnknownItemStayEmpty(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'marketDevice' => $eMarketDevice,
			'sequence' => 7,
			'reason' => MarketDeviceSetAside::AFTER_CLOSE,
			'content' => ['key' => self::KEY, 'sequence' => 7, 'chainHash' => NULL, 'soldAt' => \Clock::date().' 09:00:00'],
			'sha256' => str_repeat('a', 64),
			'user' => $this->getAdmin(),
		]);

		MarketDeviceSetAside::model()->insert($eMarketDeviceSetAside);

		$eMarketDeviceSetAside = new MarketDeviceSetAside([
			'structure' => $this->eStructure,
			'market' => $eSaleMarket,
			'marketDevice' => $eMarketDevice,
			'sequence' => 8,
			'reason' => MarketDeviceSetAside::ITEM_UNKNOWN,
			'content' => [
				'key' => self::KEY,
				'sequence' => 8,
				'chainHash' => NULL,
				'soldAt' => \Clock::date().' 09:00:00',
				'items' => [['parent' => 999999999, 'number' => 10000, 'packaging' => NULL, 'price' => 300]],
				'payments' => [['method' => $this->getMethod()['id'], 'amount' => 300]],
			],
			'sha256' => str_repeat('b', 64),
			'user' => $this->getAdmin(),
		]);

		MarketDeviceSetAside::model()->insert($eMarketDeviceSetAside);

		$rows = $this->getSection(self::SECTION_SET_ASIDE);

		$this->assertEquals([NULL, NULL, NULL], [$rows[0]['Montant TTC'], $rows[0]['Règlements'], $rows[0]['Lignes']], 'en-tête seul : vides, pas à 0');
		$this->assertEquals('Article 999999999, , quantité 1, montant 3, TVA ', $rows[1]['Lignes'], 'article inconnu : libellé et taux vides');

	}

	/** Un numéro d'article ne dit le libellé que s'il désigne un article du marché, et jamais sur un article perdu. */
	public function testItemIsReadOnlyOnItsMarket(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$eItem = Item::model()->select('id', 'parent')->whereSale($eSale)->get();

		$cases = [
			[MarketDeviceSetAside::ITEM_UNKNOWN, $eItem['parent']['id'], str_repeat('d', 64)],
			[MarketDeviceSetAside::MISMATCH, $eItem['id'], str_repeat('e', 64)],
		];

		foreach($cases as $position => [$reason, $parent, $sha256]) {

			// Sans le Lib : ces deux contenus ne se fabriquent qu'en lisant un article que l'envoi refuse
			$eMarketDeviceSetAside = new MarketDeviceSetAside([
				'structure' => $this->eStructure,
				'market' => $eSaleMarket,
				'marketDevice' => $eMarketDevice,
				'sequence' => 8 + $position,
				'reason' => $reason,
				'content' => [
					'key' => self::KEY,
					'sequence' => 8 + $position,
					'chainHash' => NULL,
					'soldAt' => \Clock::date().' 09:00:00',
					'items' => [['parent' => $parent, 'number' => 10000, 'packaging' => NULL, 'price' => 300]],
					'payments' => [['method' => $this->getMethod()['id'], 'amount' => 300]],
				],
				'sha256' => $sha256,
				'user' => $this->getAdmin(),
			]);

			MarketDeviceSetAside::model()->insert($eMarketDeviceSetAside);

		}

		$rows = $this->getSection(self::SECTION_SET_ASIDE);

		$this->assertEquals(2, count($rows));
		$this->assertEquals('Article '.$eItem['parent']['id'].', , quantité 1, montant 3, TVA ', $rows[0]['Lignes'], 'article perdu');
		$this->assertEquals('Article '.$eItem['id'].', , quantité 1, montant 3, TVA ', $rows[1]['Lignes'], 'article d\'une autre vente');

	}

	public function testNoticeNamesTheFourTables(): void {

		$eArchive = new Archive(['id' => 1, 'from' => \Clock::date(), 'to' => \Clock::date(), 'createdAt' => \Clock::date().' 10:00:00', 'sha256' => str_repeat('a', 64)]);

		$notice = new ArchiveUi()->getNotice($eArchive, \securing\Signature::INTACT);

		$this->assertTrue(str_contains($notice, '*** '.self::SECTION_SET_ASIDE.' ***'), 'le quatrième tableau est décrit à l\'administration');

	}

}
?>
