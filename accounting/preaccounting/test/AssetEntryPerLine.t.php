<?php
namespace preaccounting;

/**
 * Une écriture par bien à la génération des pièces d'une facture reçue (I1 du sujet « une
 * immobilisation depuis une ligne », bout 3).
 *
 * Chaque bien aura sa fiche, qui se crée depuis son écriture : deux tronçonneuses sur une facture
 * font donc deux écritures en 2154, chacune au libellé de sa ligne suivi du numéro de la facture, là
 * où l'export les fondait en une écriture au numéro de facture. Un groupe « un seul équipement »
 * (des lignes d'une même nature, sous le seuil chacune et au-delà ensemble) est un seul bien, et
 * reste une écriture, au libellé de sa première ligne. Rien ne change pour les charges, les
 * amortissements (28) ni le livre des recettes, qui n'écrit jamais en classe 2.
 *
 * Les montants du décor sont TTC à 20 % : une ligne de 1 200,00 vaut 1 000,00 HT, une de 720,00 vaut
 * 600,00 HT, une de 360,00 vaut 300,00 HT. Une structure non assujettie porte le TTC à l'immobilisation.
 *
 * Lancement : dev/test package=preaccounting file=AssetEntryPerLine
 */
class AssetEntryPerLineTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_SUPPLIES = '606';
	private const ACCOUNT_AMORTIZATION = '28154';
	private const ASSET_SUPPLIER = '404';

	/**
	 * Les quatre régimes sur une facture à deux biens, un groupe, deux charges et deux lignes
	 * d'amortissement : chaque bien son écriture, le reste fondu par compte comme avant.
	 */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			// Deux biens
			[$eInvoicing, ] = $this->createPurchase([
				[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
				[self::ACCOUNT_ASSET, 720.00, ['name' => 'Débroussailleuse']],
			], 1920.00);

			$fec = $this->generate($eInvoicing);
			$document = $this->linesOf($fec, $eInvoicing['id']);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [
					['Tronçonneuse · '.$eInvoicing['number'], $hasVat ? 1000.00 : 1200.00],
					['Débroussailleuse · '.$eInvoicing['number'], $hasVat ? 600.00 : 720.00],
				],
				\financialYear\FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expected, $this->assetEntriesOf($fec), $label.' : une écriture par bien, au libellé de sa ligne, et aucune au livre des recettes, qui écrit en charge');
			$this->assertEquals($isCashReceipts ? 0.0 : -1920.00, $this->sumFromClass($this->aggregateFec($document), self::ASSET_SUPPLIER), $label.' : le 404 porte le TTC des deux biens, au centime');

			// Un groupe « un seul équipement » : deux lignes de matériel à 300,00 HT, 600,00 HT ensemble
			[$eInvoicingSet, ] = $this->createPurchase([
				[self::ACCOUNT_ASSET, 360.00, ['name' => 'Bâti de la serre', 'dictionaryNature' => \company\NatureLib::MATERIEL_MACHINES]],
				[self::ACCOUNT_ASSET, 360.00, ['name' => 'Moteur d\'ouvrant', 'dictionaryNature' => \company\NatureLib::MATERIEL_MACHINES]],
			], NULL);

			$expectedSet = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [['Bâti de la serre · '.$eInvoicingSet['number'], $hasVat ? 600.00 : 720.00]],
				\financialYear\FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expectedSet, $this->assetEntriesOf($this->linesOf($this->generate($eInvoicingSet), $eInvoicingSet['id'])), $label.' : un groupe est un seul bien, au libellé de sa première ligne');

			// Deux charges du même compte, et deux lignes d'amortissement du même compte
			[$eInvoicingCharge, ] = $this->createPurchase([
				[self::ACCOUNT_PURCHASE, 120.00, ['name' => 'Ficelle']],
				[self::ACCOUNT_PURCHASE, 240.00, ['name' => 'Agrafes']],
				[self::ACCOUNT_AMORTIZATION, 120.00, ['name' => 'Reprise A']],
				[self::ACCOUNT_AMORTIZATION, 240.00, ['name' => 'Reprise B']],
			], 720.00);

			$fecCharge = $this->generate($eInvoicingCharge);

			$this->assertEquals(
				match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => [1, 1],
					// Le livre des recettes écrit toute la dépense en achats (`RatioTransactionLib::getAccountFromItem()`)
					\financialYear\FinancialYear::CASH_RECEIPTS => [1, 0],
				},
				[$this->countFromClass($fecCharge, '6'), $this->countFromClass($fecCharge, '28')],
				$label.' : les charges d\'un compte restent une écriture, les amortissements aussi'
			);
			$this->assertEquals([], $this->assetEntriesOf($fecCharge), $label.' : aucune écriture de bien sans ligne de bien');

		});

		// La structure connectée mémoïse son assujettissement au-delà de la transaction du test
		$this->setHasVat(TRUE);

	}

	/**
	 * Deux lignes de la même nature d'immobilisation, mises chacune à la main dans le même compte :
	 * rien ne les distingue d'un groupe écrit par l'étape des comptes, qui ne stocke pas le groupe
	 * (`PurchaseLib::chooseAccount()` écrit la nature de la proposition, comme la tête du groupe). Elles
	 * font une écriture, donc une fiche, que l'utilisateur scinde à la main (cas-limites, « Lignes mises
	 * à la main dans un même compte d'immobilisation »). Sous le seuil ensemble, ou sans nature, ou
	 * l'une au-delà seule, ce n'est pas un groupe : une écriture chacune.
	 */
	public function testHandSetLinesOfOneNature(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$machine = ['dictionaryNature' => \company\NatureLib::MATERIEL_MACHINES];

		$cases = [
			'au-delà du seuil ensemble' => [[360.00, 360.00], $machine, [['Meuleuse', 600.00]]],
			'sous le seuil ensemble' => [[240.00, 240.00], $machine, [['Meuleuse', 200.00], ['Perceuse', 200.00]]],
			'sans nature' => [[360.00, 360.00], [], [['Meuleuse', 300.00], ['Perceuse', 300.00]]],
			'l\'une au-delà seule' => [[1200.00, 360.00], $machine, [['Meuleuse', 1000.00], ['Perceuse', 300.00]]],
		];

		foreach($cases as $label => [[$first, $second], $properties, $expected]) {

			[$eInvoicing, ] = $this->createPurchase([
				[self::ACCOUNT_ASSET, $first, ['name' => 'Meuleuse'] + $properties],
				[self::ACCOUNT_ASSET, $second, ['name' => 'Perceuse'] + $properties],
			], NULL);

			$expectedEntries = array_map(fn(array $entry) => [$entry[0].' · '.$eInvoicing['number'], $entry[1]], $expected);

			$this->assertEquals($expectedEntries, $this->assetEntriesOf($this->linesOf($this->generate($eInvoicing), $eInvoicing['id'])), $label);

		}

	}

	/**
	 * Deux biens à 300,03 HT puis une charge à 100,00 HT : la TVA de chaque bien (60,01) ne fait pas
	 * celle du compte (120,01 sur 600,06). Le découpage par bien ne change aucun total par compte, en HT
	 * comme en TVA, et le 404 que la facture crédite est celui que son règlement solde, au centime.
	 */
	public function testAssetSplitKeepsAccountTotals(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		// 360,04 TTC font 300,03 HT, 120,00 TTC font 100,00 HT
		$lines = [
			[self::ACCOUNT_ASSET, 360.04, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 360.04, ['name' => 'Débroussailleuse']],
			[self::ACCOUNT_PURCHASE, 120.00, ['name' => 'Ficelle']],
		];

		[$eInvoicing, ] = $this->createPurchase($lines, NULL);

		$this->assertEquals($this->accountTotalsOf($eInvoicing, FALSE), $this->accountTotalsOf($eInvoicing, TRUE), 'chaque compte garde son HT et sa TVA, que ses biens soient découpés ou non');

		[$eInvoicingPaid, $ePayment] = $this->createPurchase($lines, 840.08);

		$fec = $this->generate($eInvoicingPaid);

		$this->assertEquals(2, count($this->assetEntriesOf($this->linesOf($fec, $eInvoicingPaid['id']))), 'la pièce de la facture porte les deux biens');
		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateFec(array_merge($this->linesOf($fec, $eInvoicingPaid['id']), $this->linesOf($fec, $ePayment['id']))), self::ASSET_SUPPLIER), 'le 404 est soldé au centime sur les deux pièces');

	}

	/**
	 * Trois biens du même compte qui s'annulent (100,10, 200,20 et −300,30 HT), venus après deux charges
	 * dont le redressement au taux laisse un centime de TVA au compte d'immobilisation : ce centime reste
	 * au compte, sans prorata entre des biens dont la somme est nulle, et le 404 se solde au centime.
	 */
	public function testCancellingAssetsKeepAccountTotals(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		// La ventilation de TVA porte 100,02 HT quand les lignes en font 100,00 : le redressement arrondit
		// les deux charges à 33,34 et 66,68, et le compte 2154, venu en dernier, reçoit le reste
		$lines = [
			[self::ACCOUNT_SUPPLIES, 40.00, ['name' => 'Ficelle', 'netPriceExcludingVat' => 33.33]],
			[self::ACCOUNT_PURCHASE, 80.00, ['name' => 'Semences', 'netPriceExcludingVat' => 66.67]],
			[self::ACCOUNT_ASSET, 120.12, ['name' => 'Tronçonneuse', 'netPriceExcludingVat' => 100.10]],
			[self::ACCOUNT_ASSET, 240.24, ['name' => 'Débroussailleuse', 'netPriceExcludingVat' => 200.20]],
			[self::ACCOUNT_ASSET, -360.36, ['name' => 'Reprise', 'netPriceExcludingVat' => -300.30]],
		];
		$properties = [
			'priceExcludingVat' => 100.02,
			'priceIncludingVat' => 120.02,
			'netPriceIncludingVat' => 120.02,
			'paymentAmount' => 120.02,
			'vat' => 20.00,
			'vatByRate' => [['vatRate' => 20.0, 'amount' => 100.02, 'vat' => 20.00]],
		];

		[$eInvoicing, ] = $this->createPurchase($lines, NULL, $properties);

		$this->assertEquals($this->accountTotalsOf($eInvoicing, FALSE), $this->accountTotalsOf($eInvoicing, TRUE), 'chaque compte garde son HT et sa TVA, que ses biens soient découpés ou non');

		[$eInvoicingPaid, $ePayment] = $this->createPurchase($lines, 120.02, $properties);

		$fec = $this->generate($eInvoicingPaid);

		$this->assertEquals(0.0, $this->sumFromClass($this->aggregateFec(array_merge($this->linesOf($fec, $eInvoicingPaid['id']), $this->linesOf($fec, $ePayment['id']))), self::ASSET_SUPPLIER), 'le 404 est soldé au centime sur les deux pièces');

	}

	/** Deux lignes de même nom sont un lot de biens identiques, suivi sur une fiche : une écriture. */
	public function testSameNameMakesOneEntry(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], NULL);

		$this->assertEquals([['Tronçonneuse · '.$eInvoicing['number'], 2000.00]], $this->assetEntriesOf($this->linesOf($this->generate($eInvoicing), $eInvoicing['id'])));

	}

	/**
	 * Le règlement de deux lignes de même nom, en trésorerie : leurs deux parts font une écriture du
	 * bien, et la TVA des deux vise cette écriture. Celle de la seconde visait la ligne fondue dans la
	 * première, que l'écran de la précomptabilité ne retrouvait pas, et l'import rattachait au bien la
	 * seule TVA de la première, sur le HT des deux, soit un taux de 10 %.
	 */
	public function testSameNamePaymentLinksVatToTheEntry(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[, $ePayment] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], 2400.00);

		$operations = ResumeLib::getPayments($this->getStructureAccounting(), 'invoicing', \Clock::date(), \Clock::date(), \invoicing\Invoicing::IN)
			->find(fn(\payment\Payment $e) => $e->is($ePayment))
			->first()['operations'];

		$numbers = array_column($operations, FecLib::FEC_COLUMN_NUMBER);
		$natures = array_values(array_filter(array_column($operations, FecLib::FEC_COLUMN_OPERATION_NATURE), fn($nature) => $nature !== NULL));

		$this->assertEquals(1, count($natures), 'une ligne de TVA, pour l\'écriture unique du bien');
		$this->assertEquals([TRUE], array_map(fn($nature) => in_array((int)$nature, $numbers, TRUE), $natures), 'la ligne de TVA vise une ligne de la pièce');

		$this->import($this->getPaymentMonth());

		$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $hash, 'règlement importé') === FALSE) {
			return;
		}

		$eOperationAsset = \journal\Operation::model()
			->select(['id', 'amount', 'vatRate'])
			->whereHash($hash)
			->whereAccountLabel('LIKE', self::ACCOUNT_ASSET.'%')
			->get();

		$cOperationVat = \journal\Operation::model()
			->select(['amount', 'operation'])
			->whereHash($hash)
			->whereOperation('!=', NULL)
			->getCollection();

		$this->assertEquals(2000.00, $eOperationAsset['amount'], 'une écriture du bien, pour le HT des deux lignes');
		$this->assertEquals(20.0, $eOperationAsset['vatRate'], 'le bien porte le taux de ses lignes');
		$this->assertEquals([[400.00, $eOperationAsset['id']]], $cOperationVat->makeArray(fn($e) => [$e['amount'], $e['operation']['id']]), 'la TVA des deux lignes, rattachée au bien');

	}

	/**
	 * En trésorerie, chaque règlement partiel a sa pièce, qui découpe par bien la part qu'il paie : à
	 * l'import, deux règlements de 960,00 sur une facture de 1 920,00 écrivent chacun la moitié de chaque
	 * bien, 500,00 et 300,00 HT.
	 */
	public function testCashPartialPaymentsSplitPerAsset(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicing, $ePaymentFirst] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 720.00, ['name' => 'Débroussailleuse']],
		], 960.00);
		[$eInvoicing, $ePaymentLast] = $this->addPayment($eInvoicing, 960.00);

		$this->import($this->getPaymentMonth());

		$tronconneuse = 'Tronçonneuse · '.$eInvoicing['number'];
		$debroussailleuse = 'Débroussailleuse · '.$eInvoicing['number'];

		foreach([$ePaymentFirst, $ePaymentLast] as $position => $ePayment) {

			$hash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			if($this->assertDiffer(NULL, $hash, 'règlement '.($position + 1).' : importé') === FALSE) {
				continue;
			}

			$this->assertEquals([[$tronconneuse, 500.00], [$debroussailleuse, 300.00]], $this->assetOperationsOf($hash), 'règlement '.($position + 1).' : la moitié de chaque bien');
			$this->assertEquals(0.0, round(array_sum($this->aggregateOperations($hash)), 2), 'règlement '.($position + 1).' : pièce équilibrée');

		}

	}

	/** Un avoir sur deux biens crédite chacun de son côté, et débite le 404 de leur TTC. */
	public function testCreditNoteOnTwoAssets(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 720.00, ['name' => 'Débroussailleuse']],
		], NULL, ['type' => 381]);

		$document = $this->linesOf($this->generate($eInvoicing), $eInvoicing['id']);

		$this->assertEquals([
			['Tronçonneuse · '.$eInvoicing['number'], -1000.00],
			['Débroussailleuse · '.$eInvoicing['number'], -600.00],
		], $this->assetEntriesOf($document), 'chaque bien est crédité de son HT');
		$this->assertEquals(1920.00, $this->sumFromClass($this->aggregateFec($document), self::ASSET_SUPPLIER), 'le 404 est débité du TTC des deux');

	}

	/**
	 * Un nom de ligne de 263 caractères, comme en porte une facture PayFit : le libellé est coupé à la
	 * borne de l'écriture (255), sur le nom et non sur le numéro, et l'import passe.
	 */
	public function testLongNameIsCutAndImported(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => str_repeat('é', 263)]],
		], NULL);

		// « ACH- » et neuf chiffres, puis « · » entre deux espaces : 16 caractères, il en reste 239 au nom
		$description = str_repeat('é', 239).' · '.$eInvoicing['number'];

		$this->assertEquals([[$description, 1000.00]], $this->assetEntriesOf($this->linesOf($this->generate($eInvoicing), $eInvoicing['id'])), 'le libellé exporté est coupé sur le nom');

		$this->import($this->getDocumentMonth());

		$hash = \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'];

		if($this->assertDiffer(NULL, $hash, 'la facture est importée') === FALSE) {
			return;
		}

		$this->assertEquals([[$description, 1000.00]], $this->assetOperationsOf($hash), 'l\'écriture importée porte le libellé coupé');

	}

	/** Une barre, une tabulation ou un saut de ligne dans le nom d'une ligne deviennent une espace dans le libellé. */
	public function testSeparatorsInNameBecomeSpaces(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => "Tronçonneuse|MS 261\tC-M\r\nréf. 1141"]],
		], NULL);

		$this->assertEquals([['Tronçonneuse MS 261 C-M réf. 1141 · '.$eInvoicing['number'], 1000.00]], $this->assetEntriesOf($this->linesOf($this->generate($eInvoicing), $eInvoicing['id'])));

	}

	/** Le HT et la TVA de chaque compte dans la ventilation de la facture à l'engagement, ses biens découpés ou non. */
	private function accountTotalsOf(\invoicing\Invoicing $eInvoicing, bool $splitAssets): array {

		$ratio = new RatioTransactionLib($eInvoicing, $this->getAccounts(), cPayment: new \Collection(), isAccrual: TRUE, splitAssets: $splitAssets);

		$byAccount = [];

		foreach($ratio->getByVat() as $byVat) {
			foreach($byVat['splitByPayments'] as $byPayment) {
				foreach($byPayment['splitByAccounts'] as $entry) {
					$byAccount[$entry['account']] ??= [0.0, 0.0];
					$byAccount[$entry['account']] = [round($byAccount[$entry['account']][0] + $entry['amountExcludingVat'], 2), round($byAccount[$entry['account']][1] + $entry['vat'], 2)];
				}
			}
		}

		return $byAccount;

	}

	/** Les lignes de bien d'une pièce (classe 2 hors 28), dans leur ordre, en libellé et solde signé. */
	private function assetEntriesOf(array $lines): array {

		$entries = [];

		foreach($lines as $line) {

			$accountLabel = $line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];

			if($accountLabel !== '' and \asset\AssetLib::isAsset($accountLabel)) {
				$entries[] = [$line[FecLib::FEC_COLUMN_DESCRIPTION], round($line[FecLib::FEC_COLUMN_DEBIT] - $line[FecLib::FEC_COLUMN_CREDIT], 2)];
			}

		}

		return $entries;

	}

	/** Les écritures de bien importées sous ce hash (classe 2 hors 28), dans leur ordre, en libellé et solde signé. */
	private function assetOperationsOf(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'description', 'amount', 'type'])
			->whereHash($hash)
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->sort(['id' => SORT_ASC])
			->getCollection();

		$entries = [];

		foreach($cOperation as $eOperation) {

			if(\asset\AssetLib::isAsset($eOperation['accountLabel'])) {
				$signed = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
				$entries[] = [$eOperation['description'], round($signed, 2)];
			}

		}

		return $entries;

	}

	/** Le nombre de lignes d'une pièce dont le compte part de cette classe. */
	private function countFromClass(array $lines, string $class): int {

		return count(array_filter($lines, fn(array $line) => \account\AccountLabelLib::isFromClass((string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], $class)));

	}

}
?>
