<?php
namespace financialYear;

/**
 * Le point des charges et produits constatés d'avance qui passe son écriture d'un clic (bout 42 de
 * l'étude de l'engagement) : les lignes tirées des candidates, leur enregistrement dans le journal
 * extournable sous la lettre des reports, la mémoire du report posée sur les lignes du groupe, la
 * ligne saisie à la main qui vit sur son écriture d'origine, le point relu, puis l'ouverture de
 * l'exercice suivant qui contre-passe le groupe et la clôture d'après qui reporte encore la part
 * qui la déborde.
 *
 * Les pièces du décor FEC vivent dans la transaction de la méthode : un tour de régime lit celles
 * des tours précédents, et les lignes s'isolent par la pièce. Le report qui déborde demande deux
 * exercices qui se suivent : ils se créent en 1930 et 1931, et partent avec le test.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralEntry
 */
class ClosingDeferralEntryTest extends \preaccounting\FecFixtureTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	/**
	 * Une facture à cheval aux quatre régimes : la part des jours d'après en 486 au débit et sur le
	 * compte de charge au crédit, du HT pour qui déduit la TVA, du TTC sinon ; pas de point en
	 * trésorerie.
	 */
	public function testEntryLinesAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// 30 jours, dont 20 après la clôture
			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(-10),
				'periodStartDate' => $this->dayAfterEnd(-9),
				'periodEndDate' => $this->dayAfterEnd(20),
			]);

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $check, $label.' : pas de point en trésorerie');
				return;
			}

			$lines = array_values(array_filter($check['entry'], fn($line) => $line['document'] === $eInvoicing['number']));
			$part = round(($hasVat ? 100.00 : 120.00) * 20 / 30, 2);

			$this->assertEquals(
				[
					[\account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS), \journal\Operation::DEBIT, $part],
					[\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), \journal\Operation::CREDIT, $part],
				],
				array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $lines),
				$label.' : la part en charges constatées d\'avance au débit, sortie du compte de charge au crédit'
			);
			$this->assertEquals([$eInvoicing['seller']['id'], $eInvoicing['seller']['id']], [$lines[0]['eThirdParty']['id'], $lines[1]['eThirdParty']['id']], $label.' : le vendeur sur les deux lignes');
			$this->assertEquals(\account\AccountSetting::PREPAID_EXPENSE_CLASS, $lines[0]['eAccount']['class'], $label.' : le compte 486 du plan');
			$this->assertEquals([FALSE, NULL, ReconciliationLib::CHECK_DEFERRAL], [$check['isWritten'], $check['writtenHash'], $check['key']], $label.' : rien de passé');

		});

	}

	/**
	 * L'enregistrement d'une charge et d'un produit : le groupe dans le journal extournable sous la
	 * lettre des reports, un report par ligne de charge ou de produit du groupe, la pièce disparue
	 * relue depuis son report, le groupe qui se remplace et ses reports avec lui, puis le retrait.
	 */
	public function testWriteEntry(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eFinancialYear = $this->getFinancialYear();
		$purchase = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);
		$sale = \account\AccountLabelLib::pad(self::ACCOUNT_SALE);

		// 30 jours, dont 20 après la clôture : 66,67 € sur 100 € HT
		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
			'date' => $this->dayAfterEnd(-10),
			'periodStartDate' => $this->dayAfterEnd(-9),
			'periodEndDate' => $this->dayAfterEnd(20),
		]);

		// Une vente facturée dans l'exercice, livrée 10 jours après : 100 € HT entiers
		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(10)], withPayment: FALSE);
		$this->createInvoice($eSale);

		$check = $this->getCheck();

		$this->assertEquals([FALSE, NULL, 0, 2, [], 4, 166.67], [$check['isWritten'], $check['writtenHash'], $check['cOperationWritten']->count(), count($check['candidates']), $check['manualCandidates'], count($check['entry']), $check['amount']], 'deux candidates cochées, quatre lignes, 166,67 € à reporter, rien de passé');

		$this->write($check);

		$cReconciliation = ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL);
		$hash = ReconciliationLib::getEntryHash($cReconciliation);

		$this->assertEquals([1, NULL, \journal\JournalSetting::HASH_LETTER_DEFERRAL], [$cReconciliation->count(), $cReconciliation->first()['amount'], substr($hash, -1)], 'une seule ligne porteuse, sans montant, le hash sous la lettre des reports');

		$cOperation = \journal\OperationLib::getByHash($hash);
		$eJournalCode = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE);

		$this->assertEquals(4, $cOperation->count(), 'quatre écritures au journal');
		$this->assertEquals([$eJournalCode['id']], array_values(array_unique(array_map(fn($eOperation) => $eOperation['journalCode']['id'], $cOperation->getArrayCopy()))), 'toutes dans le journal extournable');
		$this->assertEquals([$eFinancialYear['endDate']], array_values(array_unique(array_column($cOperation->getArrayCopy(), 'date'))), 'datées du dernier jour');
		$this->assertEquals([TRUE, FALSE, FALSE], [$cOperation->first()->isWrittenByClosing(), $cOperation->first()->acceptUpdate(), $cOperation->first()->acceptDelete()], 'figées à la main');

		try {
			\journal\OperationLib::deleteByHash($hash);
			$this->assertTrue(FALSE, 'la suppression à la main est refusée');
		} catch(\NotExpectedAction) {
			$this->assertEquals(4, \journal\OperationLib::getByHash($hash)->count(), 'rien n\'a été supprimé');
		}

		// La mémoire du report : une ligne par compte reporté, sur la ligne du groupe qui le porte
		$cDeferral = \journal\DeferralLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(2, $cDeferral->count(), 'deux reports, un par ligne de charge ou de produit');

		$eDeferralCharge = $cDeferral->find(fn($eDeferral) => $eDeferral['type'] === \journal\Deferral::CHARGE)->first();
		$eDeferralProduct = $cDeferral->find(fn($eDeferral) => $eDeferral['type'] === \journal\Deferral::PRODUCT)->first();
		$eOperationCharge = $cOperation->find(fn($eOperation) => $eOperation['accountLabel'] === $purchase)->first();
		$eOperationProduct = $cOperation->find(fn($eOperation) => $eOperation['accountLabel'] === $sale)->first();

		$this->assertEquals(
			[\journal\Deferral::RECORDED, $eOperationCharge['id'], \journal\Operation::CREDIT, $this->dayAfterEnd(-9), $this->dayAfterEnd(20), 66.67, $eFinancialYear['id']],
			[$eDeferralCharge['status'], $eDeferralCharge['operation']['id'], $eDeferralCharge['operation']['type'], $eDeferralCharge['startDate'], $eDeferralCharge['endDate'], $eDeferralCharge['amount'], $eDeferralCharge['financialYear']['id']],
			'la charge sur la ligne de charge au crédit, la période de la facture, la part reportée'
		);
		$this->assertEquals(
			[$eOperationProduct['id'], \journal\Operation::DEBIT, $this->dayAfterEnd(10), $this->dayAfterEnd(10), 100.00],
			[$eDeferralProduct['operation']['id'], $eDeferralProduct['operation']['type'], $eDeferralProduct['startDate'], $eDeferralProduct['endDate'], $eDeferralProduct['amount']],
			'le produit sur la ligne de produit au débit, la livraison pour période, le HT entier'
		);
		$this->assertEquals(TRUE, $eDeferralCharge->acceptDelete(), 'posé sur une ligne de clôture, le report part avec son groupe');

		$check = $this->getCheck();

		$this->assertEquals([TRUE, $hash, 4, 166.67, FALSE, 0], [$check['isWritten'], $check['writtenHash'], $check['cOperationWritten']->count(), $check['amount'], $check['isDiverging'], $check['newCandidates']], 'le point relu porte le groupe, rien n\'a bougé');
		$this->assertEquals([TRUE, TRUE], array_column($check['candidates'], 'isChecked'), 'les deux pièces relues cochées');

		// La pièce disparue des écritures revient depuis son report, telle que le journal la porte
		\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayAfterEnd(1)]);

		$check = $this->getCheck();
		$written = array_values(array_filter($check['candidates'], fn($candidate) => $candidate['source'] === ClosingDeferralLib::SOURCE_DEFERRAL));

		$this->assertEquals([2, 1], [count($check['candidates']), count($written)], 'la vente et la facture relue du groupe');
		$this->assertEquals(
			[ClosingDeferralLib::FAMILY_CHARGE, $eDeferralCharge['id'], $eFinancialYear['id'], $eInvoicing['number'], NULL, NULL, 66.67, 66.67, [$purchase => 66.67], TRUE, FALSE],
			[$written[0]['family'], $written[0]['eDeferral']['id'], $written[0]['eDeferral']['financialYear']['id'], $written[0]['document'], $written[0]['daysDeferred'], $written[0]['daysTotal'], $written[0]['amountTotal'], $written[0]['amountExcludingVat'], $written[0]['accounts'], $written[0]['isChecked'], $written[0]['isNew']],
			'relue de son report de l\'exercice, la part pour hors taxes, sans prorata, cochée'
		);
		$this->assertEquals([4, FALSE], [count($check['entry']), $check['isDiverging']], 'l\'écriture proposée reste celle du groupe');

		\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayAfterEnd(-10)]);

		// Reprendre avec la facture seule : le groupe est remplacé, ses reports avec lui
		$check = $this->getCheck();
		$check['candidates'] = ClosingDeferralLib::applySelection($check['candidates'], ['cca-invoicing-'.$eInvoicing['id']]);
		$check = ClosingDeferralLib::getEntryData($check['candidates'], [], $check['cOperationWritten'], $this->getAccountPlan(), $eFinancialYear) + $check;

		$this->assertEquals([2, TRUE, 66.67, 166.67], [count($check['entry']), $check['isDiverging'], $check['checkedTotal'], $check['writtenTotal']], 'la sélection diverge du groupe passé');

		$this->write($check);

		$hashSecond = ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL));
		$cDeferralSecond = \journal\DeferralLib::getByFinancialYear($eFinancialYear);

		$this->assertDiffer($hash, $hashSecond, 'un nouveau groupe');
		$this->assertEquals([0, 2], [\journal\OperationLib::getByHash($hash)->count(), \journal\OperationLib::getByHash($hashSecond)->count()], 'l\'ancien retiré, le nouveau écrit');
		$this->assertEquals(FALSE, \journal\DeferralLib::getById($eDeferralCharge['id'])->exists(), 'l\'ancien report est parti avec son groupe');
		$this->assertEquals([1, \journal\Deferral::CHARGE, $hashSecond, 66.67], [$cDeferralSecond->count(), $cDeferralSecond->first()['type'], $cDeferralSecond->first()['operation']['hash'], $cDeferralSecond->first()['amount']], 'le report de la facture recréé sur le nouveau groupe, celui de la vente disparu');
		$this->assertEquals(1, \journal\JournalCode::model()->whereCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE)->count(), 'le journal n\'a été créé qu\'une fois');

		$check = $this->getCheck();
		$candidateSale = array_values(array_filter($check['candidates'], fn($candidate) => $candidate['source'] === ClosingDeferralLib::SOURCE_SALE))[0];

		$this->assertEquals([FALSE, FALSE, 66.67], [$candidateSale['isChecked'], $candidateSale['isNew'], $check['amount']], 'la vente relue décochée, pas neuve, le point dit ce qui est reporté');

		// Retirer : plus rien de coché, le groupe part, la mémoire aussi
		$check['candidates'] = ClosingDeferralLib::applySelection($check['candidates'], []);

		$this->write(ClosingDeferralLib::getEntryData($check['candidates'], [], $check['cOperationWritten'], $this->getAccountPlan(), $eFinancialYear) + $check);

		$this->assertEquals([NULL, 0, 0, 1], [
			ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL)),
			\journal\OperationLib::getByHash($hashSecond)->count(),
			\journal\DeferralLib::getByFinancialYear($eFinancialYear)->count(),
			ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL)->count(),
		], 'sans hash, sans écriture, sans report, la ligne porteuse reste');

	}

	/**
	 * La ligne saisie à la main : l'écriture choisie pose le début de période et la part, la ligne
	 * se construit par journal\Deferral et ses refus, puis elle s'écrit, son report vit sur l'écriture
	 * d'origine et elle revient complète au point relu.
	 */
	public function testManualRow(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eFinancialYear = $this->getFinancialYear();
		$purchase = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);

		$eOperation = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, 1200.00, 'F-TEST-CCA');
		$eOperationProduct = $this->createOperation(self::ACCOUNT_SALE, \journal\Operation::CREDIT, 300.00, 'FA-TEST-PCA');
		$eOperationAccrual = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, 130.00, 'FNP-TEST', \journal\JournalSetting::HASH_LETTER_ACCRUAL);

		// L'autocomplétion de la ligne, par la classe de la famille. La recherche par mot ne se
		// prouve pas ici : l'index FULLTEXT d'InnoDB ne voit une ligne qu'une fois sa transaction
		// validée, et le test vit dans la sienne.
		$cOperationCharge = \journal\OperationLib::getForDeferral('', $eFinancialYear, \account\AccountSetting::CHARGE_ACCOUNT_CLASS);
		$cOperationProduct = \journal\OperationLib::getForDeferral('', $eFinancialYear, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS);

		$this->assertEquals([TRUE, FALSE, FALSE], [$cOperationCharge->offsetExists($eOperation['id']), $cOperationCharge->offsetExists($eOperationProduct['id']), $cOperationCharge->offsetExists($eOperationAccrual['id'])], 'une charge constatée d\'avance ne propose que des écritures de charge, et jamais une écriture de la clôture');
		$this->assertEquals([FALSE, TRUE], [$cOperationProduct->offsetExists($eOperation['id']), $cOperationProduct->offsetExists($eOperationProduct['id'])], 'un produit constaté d\'avance, que des écritures de produit');

		$input = fn(array $values) => ['manual' => [3 => '1'], 'family' => [3 => ClosingDeferralLib::FAMILY_CHARGE], 'operation' => [3 => (string)$eOperation['id']]] + $values;

		// L'écriture choisie, rien d'autre : le début se pose à sa date, la part attend la fin
		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input([]), []);

		$this->assertEquals([3], array_keys($rows), 'la ligne garde son index');
		$this->assertEquals([$eOperation['id'], $eFinancialYear['startDate'], NULL, NULL, TRUE, FALSE], [$rows[3]['eOperation']['id'], $rows[3]['startDate'], $rows[3]['endDate'], $rows[3]['amount'], $rows[3]['isFilled'], $rows[3]['isComplete']], 'le début posé à la date de l\'écriture, complétée mais pas complète');
		$this->assertEquals([], ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: TRUE), 'en aperçu, une ligne incomplète attend');

		// La fin saisie : la part suit les jours d'après la clôture
		$endDate = $this->dayAfterEnd(30);
		$daysTotal = (int)round((strtotime($endDate) - strtotime($eFinancialYear['startDate'])) / 86400) + 1;
		$part = round(1200.00 * 30 / $daysTotal, 2);

		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input(['endDate' => [3 => $endDate]]), []);

		$this->assertEquals([$part, TRUE, TRUE], [$rows[3]['amount'], $rows[3]['isFilled'], $rows[3]['isComplete']], '30 jours sur '.$daysTotal.', la part calculée');

		// La ligne complétée pour cette écriture garde ce qui est saisi ; une autre écriture choisie à sa place fait tout repartir d'elle
		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input(['operationCompleted' => [3 => (string)$eOperation['id']], 'startDate' => [3 => $this->dayAfterEnd(-9)], 'endDate' => [3 => $endDate], 'amount' => [3 => '500']]), []);

		$this->assertEquals([$this->dayAfterEnd(-9), $endDate, 500.00, FALSE], [$rows[3]['startDate'], $rows[3]['endDate'], $rows[3]['amount'], $rows[3]['isFilled']], 'la même écriture, la saisie reste');

		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input(['operationCompleted' => [3 => (string)$eOperationProduct['id']], 'startDate' => [3 => $this->dayAfterEnd(-9)], 'endDate' => [3 => $endDate], 'amount' => [3 => '500']]), []);

		$this->assertEquals([$eFinancialYear['startDate'], NULL, NULL, TRUE, FALSE], [$rows[3]['startDate'], $rows[3]['endDate'], $rows[3]['amount'], $rows[3]['isFilled'], $rows[3]['isComplete']], 'une autre écriture à la place : le début repart de sa date, la fin et la part s\'effacent');

		// La ligne complète, à construire
		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input(['startDate' => [3 => $this->dayAfterEnd(-9)], 'endDate' => [3 => $endDate], 'amount' => [3 => '500']]), []);

		$this->assertEquals([$this->dayAfterEnd(-9), 500.00, FALSE], [$rows[3]['startDate'], $rows[3]['amount'], $rows[3]['isFilled']], 'ce qui est saisi n\'est pas recalculé');

		$fw = new \FailWatch();

		$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

		$this->assertTrue($fw->ok(), 'la ligne complète se construit');
		$this->assertEquals(1, count($manualCandidates), 'une candidate saisie');
		$this->assertEquals(
			[ClosingDeferralLib::FAMILY_CHARGE, ClosingDeferralLib::SOURCE_MANUAL, 'cca-manual-0', $eOperation['id'], 'F-TEST-CCA', $this->dayAfterEnd(-9), $endDate, NULL, 1200.00, 500.00, [$purchase => 500.00], TRUE],
			[$manualCandidates[0]['family'], $manualCandidates[0]['source'], $manualCandidates[0]['key'], $manualCandidates[0]['eOperation']['id'], $manualCandidates[0]['document'], $manualCandidates[0]['periodStartDate'], $manualCandidates[0]['periodEndDate'], $manualCandidates[0]['daysTotal'], $manualCandidates[0]['amountTotal'], $manualCandidates[0]['amountExcludingVat'], $manualCandidates[0]['accounts'], $manualCandidates[0]['isChecked']],
			'l\'écriture donne la pièce, le HT et le compte, la ligne sa période et sa part'
		);

		// Les refus, un par invariant du module
		$refusals = [
			['Deferral::amount.operation', $input(['endDate' => [3 => $endDate], 'amount' => [3 => '1200.01']]), 'une part au-delà du HT'],
			['Deferral::endDate.valid', $input(['endDate' => [3 => $eFinancialYear['endDate']]]), 'une période close avec l\'exercice'],
			['Deferral::endDate.after', $input(['startDate' => [3 => $this->dayAfterEnd(40)], 'endDate' => [3 => $endDate]]), 'une fin avant le début'],
			['Deferral::operation.deferrable', ['operation' => [3 => (string)$eOperationProduct['id']]] + $input(['endDate' => [3 => $endDate]]), 'une écriture de produit en charge'],
			['Deferral::operation.deferrable', ['operation' => [3 => (string)$eOperationAccrual['id']]] + $input(['endDate' => [3 => $endDate]]), 'une écriture passée par la clôture'],
			['Deferral::endDate.check', $input([]), 'sans fin de période'],
			['Reconciliation::deferralFamily', ['family' => []] + $input(['endDate' => [3 => $endDate]]), 'sans famille'],
		];

		foreach($refusals as [$failName, $values, $case]) {

			$fw = new \FailWatch();

			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $values, []), isPreview: FALSE);

			$this->assertEquals([TRUE, []], [$fw->has($failName), $manualCandidates], $case.' : '.$failName.', refusée à l\'enregistrement, sans candidate');

		}

		$rowsProduct = ClosingDeferralLib::getManualRows($eFinancialYear, ['manual' => [0 => '1'], 'family' => [0 => ClosingDeferralLib::FAMILY_PRODUCT], 'operation' => [0 => (string)$eOperationProduct['id']], 'endDate' => [0 => $endDate]], []);
		$fw = new \FailWatch();
		$this->assertEquals(1, count(ClosingDeferralLib::getManualCandidates($eFinancialYear, $rowsProduct, isPreview: FALSE)), 'le témoin : la même écriture de produit se reporte en produit');
		$this->assertTrue($fw->ok(), 'sans refus');

		// L'écriture et sa mémoire, sur l'écriture d'origine
		$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input(['endDate' => [3 => $endDate], 'amount' => [3 => '500']]), []);
		$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);
		$check = ClosingDeferralLib::getEntryData([], $manualCandidates, new \Collection(), $this->getAccountPlan(), $eFinancialYear) + $this->getCheck();
		$check['manualCandidates'] = $manualCandidates;

		$this->assertEquals(
			[[\account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS), \journal\Operation::DEBIT, 500.00, 'F-TEST-CCA'], [$purchase, \journal\Operation::CREDIT, 500.00, 'F-TEST-CCA']],
			array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount'], $line['document']], $check['entry']),
			'la part en 486, sortie du compte de l\'écriture, sous sa pièce'
		);

		$this->write($check);

		$hash = ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL));
		$cDeferral = \journal\DeferralLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(2, \journal\OperationLib::getByHash($hash)->count(), 'le groupe écrit');
		$this->assertEquals([1, $eOperation['id'], $eFinancialYear['startDate'], $endDate, 500.00, \journal\Deferral::RECORDED, FALSE], [$cDeferral->count(), $cDeferral->first()['operation']['id'], $cDeferral->first()['startDate'], $cDeferral->first()['endDate'], $cDeferral->first()['amount'], $cDeferral->first()['status'], $cDeferral->first()->acceptDelete()], 'le report sur l\'écriture d\'origine, qu\'il retient');

		try {
			\journal\OperationLib::deleteByHash($eOperation['hash']);
			$this->assertTrue(FALSE, 'l\'écriture d\'origine ne se supprime plus');
		} catch(\NotExpectedAction) {
			$this->assertEquals(TRUE, \journal\OperationLib::getById($eOperation['id'])->exists(), 'elle est intacte');
		}

		$check = $this->getCheck();

		$this->assertEquals([[], 1, TRUE, 500.00], [$check['candidates'], count($check['manualCandidates']), $check['isWritten'], $check['amount']], 'au point relu, aucune pièce, la ligne saisie revient');
		$this->assertEquals(
			[ClosingDeferralLib::SOURCE_MANUAL, $eOperation['id'], $eFinancialYear['startDate'], $endDate, 500.00, [$purchase => 500.00]],
			[$check['manualCandidates'][0]['source'], $check['manualCandidates'][0]['eOperation']['id'], $check['manualCandidates'][0]['periodStartDate'], $check['manualCandidates'][0]['periodEndDate'], $check['manualCandidates'][0]['amountExcludingVat'], $check['manualCandidates'][0]['accounts']],
			'complète, telle qu\'elle a été saisie'
		);
		$this->assertEquals([2, FALSE], [count($check['entry']), $check['isDiverging']], 'et l\'écriture proposée est celle du groupe');

		$this->assertEquals(FALSE, \journal\OperationLib::getForDeferral('', $eFinancialYear, \account\AccountSetting::CHARGE_ACCOUNT_CLASS)->offsetExists($eOperation['id']), 'l\'écriture qui porte un report ne se propose plus');

	}

	/**
	 * Une ligne saisie sur l'écriture d'une facture reçue que le point propose déjà reporterait la même
	 * charge deux fois au 486, par la facture et par la ligne : elle se refuse, et la part n'entre qu'une
	 * fois dans l'écriture (R5 de la spécification des reports d'abonnements). En trésorerie, ni la facture ni la
	 * ligne ne se proposent.
	 */
	public function testManualRowOnProposedInvoicing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$prepaid = \account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS);

			// 30 jours, dont 20 après la clôture
			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(-10),
				'periodStartDate' => $this->dayAfterEnd(-9),
				'periodEndDate' => $this->dayAfterEnd(20),
			]);

			// L'écriture de charge de la facture, rattachée comme l'import à l'engagement la rattache
			$amount = $hasVat ? 100.00 : 120.00;
			$eOperation = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $eOperation['hash']);

			$part = round($amount * 20 / 30, 2);

			$input = [
				'manual' => [0 => '1'],
				'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [0 => (string)$eOperation['id']],
				'startDate' => [0 => $this->dayAfterEnd(-9)],
				'endDate' => [0 => $this->dayAfterEnd(20)],
				'amount' => [0 => (string)$part],
			];

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input, [])], $label.' : ni point ni ligne saisie en trésorerie');
				return;
			}

			$candidates = array_values(array_filter($check['candidates'], fn($candidate) => $candidate['document'] === $eInvoicing['number']));

			$this->assertEquals([ClosingDeferralLib::SOURCE_INVOICING, $part], [$candidates[0]['source'] ?? NULL, $candidates[0]['amountExcludingVat'] ?? NULL], $label.' : la facture reçue proposée pour sa part');

			$fw = new \FailWatch();

			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input, $check['candidates']), isPreview: FALSE);

			$selected = ClosingDeferralLib::getSelected($check['candidates'], $manualCandidates);
			$debit = array_sum(array_column(array_filter(
				ClosingDeferralLib::getEntryLines($selected, $this->getAccountPlan(), $eFinancialYear),
				fn($line) => $line['document'] === $eInvoicing['number'] and $line['accountLabel'] === $prepaid
			), 'amount'));

			$this->assertEquals($part, round($debit, 2), $label.' : la part de la facture une seule fois au 486');
			$this->assertEquals([TRUE, []], [$fw->has('Reconciliation::deferralOperationProposed'), $manualCandidates], $label.' : la ligne saisie sur son écriture refusée, sans candidate');

			// La part laissée vide, comme l'écran la poste : rien ne reste à calculer, la ligne se refuse pour la même raison
			$fw = new \FailWatch();

			$rows = ClosingDeferralLib::getManualRows($eFinancialYear, ['amount' => [0 => '']] + $input, $check['candidates']);
			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

			$this->assertEquals([0.0, NULL, TRUE, FALSE, []], [$rows[0]['base'], $rows[0]['amount'], $fw->has('Reconciliation::deferralOperationProposed'), $fw->has('Deferral::amount.check'), $manualCandidates], $label.' : sans part saisie, le même refus, et aucune part calculée');

			// Le témoin : la même ligne sur une écriture qu'aucune facture proposée ne porte se construit
			$eOperationOther = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, 'F-TEST-AUTRE-'.$eInvoicing['number']);

			$fw = new \FailWatch();

			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, ['operation' => [0 => (string)$eOperationOther['id']]] + $input, $check['candidates']), isPreview: FALSE);

			$this->assertEquals([TRUE, 1], [$fw->ok(), count($manualCandidates)], $label.' : le témoin se construit');

		});

	}

	/**
	 * Une facture reçue décochée ne reporte rien : la ligne saisie sur son écriture porte la part que la structure
	 * mesure, la période du fournisseur ne se corrigeant pas dans le logiciel.
	 */
	public function testManualRowOnUncheckedInvoicing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$prepaid = \account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS);

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(-10),
				'periodStartDate' => $this->dayAfterEnd(-9),
				'periodEndDate' => $this->dayAfterEnd(20),
			]);

			$amount = $hasVat ? 100.00 : 120.00;
			$eOperation = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, $eInvoicing['number']);
			\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $eOperation['hash']);

			// La structure mesure 25 jours après la clôture là où la facture en dit 20
			$part = 40.00;

			$input = [
				'manual' => [0 => '1'],
				'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE],
				'operation' => [0 => (string)$eOperation['id']],
				'startDate' => [0 => $this->dayAfterEnd(-9)],
				'endDate' => [0 => $this->dayAfterEnd(25)],
				'amount' => [0 => (string)$part],
			];

			$check = $this->getCheck();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([[], []], [$check, ClosingDeferralLib::getManualRows($eFinancialYear, $input, [])], $label.' : ni point ni ligne saisie en trésorerie');
				return;
			}

			$candidates = ClosingDeferralLib::applySelection($check['candidates'], []);

			$fw = new \FailWatch();

			$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input, $candidates), isPreview: FALSE);

			$this->assertEquals([TRUE, 1], [$fw->ok(), count($manualCandidates)], $label.' : la facture décochée, la ligne saisie sur son écriture se construit');

			$debit = array_sum(array_column(array_filter(
				ClosingDeferralLib::getEntryLines(ClosingDeferralLib::getSelected($candidates, $manualCandidates), $this->getAccountPlan(), $eFinancialYear),
				fn($line) => $line['document'] === $eInvoicing['number'] and $line['accountLabel'] === $prepaid
			), 'amount'));

			$this->assertEquals($part, round($debit, 2), $label.' : le 486 ne porte que la part saisie');

			// Passée puis relue : la ligne saisie écrit le numéro de la pièce dans le groupe, la pièce reste décochée
			$this->writeFor($eFinancialYear, ClosingDeferralLib::getSelected($candidates, $manualCandidates));

			$check = $this->getCheck();
			$candidate = array_values(array_filter($check['candidates'], fn($candidate) => $candidate['document'] === $eInvoicing['number']))[0] ?? NULL;

			$debit = array_sum(array_column(array_filter(
				ClosingDeferralLib::getEntryLines(ClosingDeferralLib::getSelected($check['candidates'], $check['manualCandidates']), $this->getAccountPlan(), $eFinancialYear),
				fn($line) => $line['document'] === $eInvoicing['number'] and $line['accountLabel'] === $prepaid
			), 'amount'));

			$this->assertEquals([FALSE, 1, $part], [$candidate['isChecked'] ?? NULL, count($check['manualCandidates']), round($debit, 2)], $label.' : relue, la facture reste décochée, la ligne saisie revient, le 486 ne change pas');

			// Le groupe retiré, comme « Retirer les écritures » : le régime suivant part d'un exercice sans report passé
			$this->writeFor($eFinancialYear, []);

		});

	}

	/** Une vente facturée dans l'exercice et livrée après, entrée par sa facture : sa ligne de produit ne se saisit pas non plus. */
	public function testManualRowOnProposedSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(10)], withPayment: FALSE);
			$eInvoice = $this->createInvoice($eSale);

			$this->assertManualRowRefused($label, $accountingMode, $eInvoice, ClosingDeferralLib::SOURCE_SALE, $eSale);

			// L'import peut aussi poser son empreinte sur la vente elle-même (`preaccounting\ImportLib`)
			$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(10)], withPayment: FALSE);
			$eInvoice = $this->createInvoice($eSale);

			$this->assertManualRowRefused($label.', empreinte sur la vente', $accountingMode, $eInvoice, ClosingDeferralLib::SOURCE_SALE, $eSale, isHashOnSale: TRUE);

		});

	}

	/** Une souscription facturée dans l'exercice, 4 livraisons faites sur 10 : sa ligne de produit ne se saisit pas non plus. */
	public function testManualRowOnProposedPass(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eSale = $this->createPassSale(10, 4, $hasVat);
			$eInvoice = $this->createInvoice($eSale);

			$this->assertManualRowRefused($label, $accountingMode, $eInvoice, ClosingDeferralLib::SOURCE_PASS, $eSale);

		});

	}

	/**
	 * La ligne de produit de la facture d'une vente candidate, rattachée comme l'import à l'engagement la rattache, puis
	 * une ligne saisie sur elle pour la part de la candidate : le 487 ne la reçoit qu'une fois, et la ligne se refuse.
	 */
	private function assertManualRowRefused(string $label, string $accountingMode, \selling\Invoice $eInvoice, string $source, \selling\Sale $eSale, bool $isHashOnSale = FALSE): void {

		$eFinancialYear = $this->getFinancialYear();
		$check = $this->getCheck();

		if($accountingMode === FinancialYear::CASH_RECEIPTS) {
			$this->assertEquals([], $check, $label.' : pas de point au livre des recettes');
			return;
		}

		$find = fn(array $check) => array_values(array_filter($check['candidates'], fn($candidate) => $candidate['source'] === $source and $candidate['eSale']->is($eSale)));

		$candidates = $find($check);

		if($this->assertDecorPresent(count($candidates) === 1, $label.' : la vente proposée') === FALSE) {
			return;
		}

		$eOperation = $this->createOperation(self::ACCOUNT_SALE, \journal\Operation::CREDIT, $candidates[0]['amountTotal'], $candidates[0]['document']);
		if($isHashOnSale) {
			\selling\SaleLib::updateAccountingHash($eSale, $eOperation['hash']);
		} else {
			\selling\InvoiceLib::updateAccountingHash($eInvoice, $eOperation['hash']);
		}

		$check = $this->getCheck();
		$candidates = $find($check);

		$this->assertEquals(1, count($candidates), $label.' : la vente encore proposée, sa facture entrée au journal');

		$part = $candidates[0]['amountExcludingVat'];
		$deferred = \account\AccountLabelLib::pad(\account\AccountSetting::ACCRUED_EXPENSE_CLASS);

		$input = [
			'manual' => [0 => '1'],
			'family' => [0 => ClosingDeferralLib::FAMILY_PRODUCT],
			'operation' => [0 => (string)$eOperation['id']],
			'endDate' => [0 => $this->dayAfterEnd(20)],
			'amount' => [0 => (string)$part],
		];

		$fw = new \FailWatch();

		$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, ClosingDeferralLib::getManualRows($eFinancialYear, $input, $check['candidates']), isPreview: FALSE);

		$selected = ClosingDeferralLib::getSelected($check['candidates'], $manualCandidates);
		$credit = array_sum(array_column(array_filter(
			ClosingDeferralLib::getEntryLines($selected, $this->getAccountPlan(), $eFinancialYear),
			fn($line) => $line['document'] === $candidates[0]['document'] and $line['accountLabel'] === $deferred
		), 'amount'));

		$this->assertEquals($part, round($credit, 2), $label.' : la part de la vente une seule fois au 487');
		$this->assertEquals([TRUE, []], [$fw->has('Reconciliation::deferralOperationProposed'), $manualCandidates], $label.' : la ligne saisie sur son écriture refusée, sans candidate');

	}

	/**
	 * Clôture puis ouverture : le groupe passé en 1930 est contre-passé en 1931, aux OD de bilan, du
	 * côté opposé ; et la clôture de 1931 reporte encore la part de 1932, avec sa propre mémoire.
	 */
	public function testReversedAtOpeningThenRemainder(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$cFinancialYear = new \Collection();

		foreach([1930, 1931] as $year) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => FinancialYear::ACCRUAL,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			$cFinancialYear[$year] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		$eStructure = $this->getStructureAccounting();
		$purchase = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);

		// 731 jours du 1er juillet 1930 au 30 juin 1932, dont 547 après 1930 : 546 € reportés pour 408,57 €
		$candidate = [
			'family' => ClosingDeferralLib::FAMILY_CHARGE,
			'source' => ClosingDeferralLib::SOURCE_INVOICING,
			'id' => 1,
			'eInvoicing' => new \invoicing\Invoicing(['seller' => $this->getThirdParty()]),
			'eSale' => new \selling\Sale(),
			'eDeferral' => new \journal\Deferral(),
			'eOperation' => new \journal\Operation(),
			'name' => 'Coopérative du décor',
			'document' => 'F-1930-0007',
			'documentDate' => '1930-06-30',
			'deliveredAt' => NULL,
			'periodStartDate' => '1930-07-01',
			'periodEndDate' => '1932-06-30',
			'daysDeferred' => 547,
			'daysTotal' => 731,
			'periods' => NULL,
			'amountTotal' => 546.00,
			'amountExcludingVat' => 408.57,
			'accounts' => [$purchase => 408.57],
			'key' => 'cca-invoicing-1',
			'isChecked' => TRUE,
			'isNew' => FALSE,
		];

		$this->writeFor($cFinancialYear[1930], [$candidate]);

		$eJournalCode = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE);
		$cDeferral = \journal\DeferralLib::getByFinancialYear($cFinancialYear[1930]);

		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($cFinancialYear[1930])->whereJournalCode($eJournalCode)->count(), 'les deux écritures du report dans le journal extournable de 1930');
		$this->assertEquals([1, $purchase, \journal\Operation::CREDIT, '1930-07-01', '1932-06-30', 408.57], [$cDeferral->count(), $cDeferral->first()['operation']['accountLabel'], $cDeferral->first()['operation']['type'], $cDeferral->first()['startDate'], $cDeferral->first()['endDate'], $cDeferral->first()['amount']], 'la mémoire de 1930 sur sa ligne de charge');

		// La clôture numérote ses écritures avant d'ouvrir la suite
		\journal\OperationLib::setNumbers($cFinancialYear[1930]);

		OpeningLib::open($cFinancialYear[1930], $cFinancialYear[1931], [(string)$eJournalCode['id']]);

		$cOperationReversed = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'journalCode' => ['code']])
			->whereFinancialYear($cFinancialYear[1931])
			->where('description LIKE "%CCA F-1930-0007%"')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$this->assertEquals(
			[
				['48600000', \journal\Operation::CREDIT, 408.57],
				[$purchase, \journal\Operation::DEBIT, 408.57],
			],
			array_map(fn($eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount']], $cOperationReversed->getArrayCopy()),
			'les deux lignes sont contre-passées en 1931, du côté opposé : la charge revient'
		);
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_OD_BILAN], array_unique(array_map(fn($eOperation) => $eOperation['journalCode']['code'], $cOperationReversed->getArrayCopy())), 'aux OD de bilan');
		$this->assertTrue(FinancialYearLib::isBalanced($cFinancialYear[1931]), 'l\'exercice ouvert reste équilibré');

		// La clôture de 1931 : la part de 1932 se propose depuis le report, et s'écrit avec sa mémoire
		$candidates = ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1931], \account\AccountLib::deferred($eStructure, $cFinancialYear[1931]));
		$part = round(408.57 * 182 / 547, 2);

		$this->assertEquals([1, ClosingDeferralLib::SOURCE_DEFERRAL, $part], [count($candidates), $candidates[0]['source'], $candidates[0]['amountExcludingVat']], '182 jours de 1932 sur 547, depuis le report de 1930');

		$this->writeFor($cFinancialYear[1931], $candidates);

		$cDeferralNext = \journal\DeferralLib::getByFinancialYear($cFinancialYear[1931]);
		$eOperationNext = $cDeferralNext->first()['operation'];

		$this->assertEquals(2, \journal\Operation::model()->whereFinancialYear($cFinancialYear[1931])->whereJournalCode($eJournalCode)->count(), 'les deux écritures du report dans le journal extournable de 1931');
		$this->assertEquals([1, $purchase, \journal\Operation::CREDIT, $part, '1930-07-01', '1932-06-30', 'F-1930-0007'], [$cDeferralNext->count(), $eOperationNext['accountLabel'], $eOperationNext['type'], $cDeferralNext->first()['amount'], $cDeferralNext->first()['startDate'], $cDeferralNext->first()['endDate'], $eOperationNext['document']], 'la mémoire de 1931 : la part de 1932, la période et la pièce d\'origine');
		$this->assertEquals(1, \journal\DeferralLib::getByFinancialYear($cFinancialYear[1930])->count(), 'celle de 1930 n\'a pas bougé');

		\journal\Deferral::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		\journal\Operation::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		Reconciliation::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		FinancialYear::model()->whereId('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * La ligne saisie sur une charge dont le justificatif est un Factur-X prend sa période, début et fin, et la part en
	 * suit les jours d'après la clôture (R3 de la spécification des reports d'abonnements). Rien en trésorerie ni au
	 * livre des recettes, où aucune ligne ne se saisit. Une date postée reste, une période finie à la clôture ne se
	 * reprend pas, un avoir se reporte en négatif, et l'écriture d'une facture reçue n'en prend aucune.
	 *
	 * Les PDF sont écrits sur le disque comme au dépôt, et l'outil Factur-X est simulé : aucun appel à `node` ne part.
	 */
	public function testManualRowFromFacturx(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		\proof\StoredFileTest::record();

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				$eFinancialYear = $this->getFinancialYear();
				$prepaid = \account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS);

				$amount = $hasVat ? 100.00 : 120.00;
				$startDate = $this->dayAfterEnd(-9);
				$endDate = $this->dayAfterEnd(20);

				$xmls = [];
				$facturx = function(string $pdf) use(&$xmls): ?string {
					return $xmls[$pdf] ?? NULL;
				};

				$eOperation = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, 'FX-CCA-'.$label);
				$xmls[$this->attachPdf($eOperation)] = $this->getCii(380, $startDate, $endDate);

				$input = fn(\journal\Operation $eOperation, array $values = []) => ['manual' => [0 => '1'], 'family' => [0 => ClosingDeferralLib::FAMILY_CHARGE], 'operation' => [0 => (string)$eOperation['id']]] + $values;

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {
					$this->assertEquals([], ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperation), [], $facturx), $label.' : aucune ligne saisie au livre des recettes');
					return;
				}

				// 30 jours, dont 20 après la clôture
				$part = round($amount * 20 / 30, 2);

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperation), [], $facturx);

				$this->assertEquals([$startDate, $endDate, $part, TRUE, TRUE], [$rows[0]['startDate'], $rows[0]['endDate'], $rows[0]['amount'], $rows[0]['isFilled'], $rows[0]['isComplete']], $label.' : la période du Factur-X, début et fin, et la part de ses jours d\'après la clôture');

				// La même écriture postée sur trois lignes ne relit son Factur-X qu'une fois
				$reads = 0;
				$facturxCounted = function(string $pdf) use(&$xmls, &$reads): ?string {
					$reads++;
					return $xmls[$pdf] ?? NULL;
				};

				$rowsSame = ClosingDeferralLib::getManualRows($eFinancialYear, [
					'manual' => [0 => '1', 1 => '1', 2 => '1'],
					'family' => array_fill(0, 3, ClosingDeferralLib::FAMILY_CHARGE),
					'operation' => array_fill(0, 3, (string)$eOperation['id']),
				], [], $facturxCounted);

				$this->assertEquals([1, $endDate, $endDate], [$reads, $rowsSame[1]['endDate'], $rowsSame[2]['endDate']], $label.' : une écriture sur trois lignes, un seul Factur-X relu, et sa période sur chacune');

				$fw = new \FailWatch();

				$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);
				$debit = array_sum(array_column(array_filter(
					ClosingDeferralLib::getEntryLines($manualCandidates, $this->getAccountPlan(), $eFinancialYear),
					fn($line) => $line['accountLabel'] === $prepaid and $line['type'] === \journal\Operation::DEBIT
				), 'amount'));

				$this->assertEquals([TRUE, 1, $startDate, $endDate, $part], [$fw->ok(), count($manualCandidates), $manualCandidates[0]['periodStartDate'] ?? NULL, $manualCandidates[0]['periodEndDate'] ?? NULL, round($debit, 2)], $label.' : la ligne se construit, et sa part va au 486');

				// Les dates postées restent
				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperation, ['endDate' => [0 => $this->dayAfterEnd(10)]]), [], $facturx);

				$this->assertEquals([$eFinancialYear['startDate'], $this->dayAfterEnd(10)], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : une fin postée reste, et le début se pose à la date de l\'écriture');

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperation, ['startDate' => [0 => $this->dayAfterEnd(-4)]]), [], $facturx);

				$this->assertEquals([$this->dayAfterEnd(-4), NULL], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : un début posté reste, sans fin reprise');

				// Une autre écriture choisie à la place relit sa propre période
				$eOperationOther = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, 'FX-CCA-AUTRE-'.$label);
				$xmls[$this->attachPdf($eOperationOther)] = $this->getCii(380, $this->dayAfterEnd(1), $this->dayAfterEnd(30));

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationOther, ['operationCompleted' => [0 => (string)$eOperation['id']], 'startDate' => [0 => $startDate], 'endDate' => [0 => $endDate], 'amount' => [0 => (string)$part]]), [], $facturx);

				$this->assertEquals([$this->dayAfterEnd(1), $this->dayAfterEnd(30), $amount], [$rows[0]['startDate'], $rows[0]['endDate'], $rows[0]['amount']], $label.' : l\'écriture remplacée, la ligne prend la période de la nouvelle, entière après la clôture');

				// Une période finie à la clôture : rien n'en reste à venir
				$eOperationEnded = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, 'FX-CCA-FINIE-'.$label);
				$xmls[$this->attachPdf($eOperationEnded)] = $this->getCii(380, $this->dayAfterEnd(-30), $eFinancialYear['endDate']);

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationEnded), [], $facturx);

				$this->assertEquals([$eFinancialYear['startDate'], NULL], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : une période finie à la clôture ne se reprend pas');

				// Un avoir : la même période, la part en négatif
				$eOperationCredit = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::CREDIT, $amount, 'FX-CCA-AVOIR-'.$label);
				$xmls[$this->attachPdf($eOperationCredit)] = $this->getCii(381, $startDate, $endDate);

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationCredit), [], $facturx);
				$manualCandidates = ClosingDeferralLib::getManualCandidates($eFinancialYear, $rows, isPreview: FALSE);

				$this->assertEquals([$startDate, $endDate, $part, -$part], [$rows[0]['startDate'], $rows[0]['endDate'], $rows[0]['amount'], $manualCandidates[0]['amountExcludingVat'] ?? NULL], $label.' : un avoir prend la même période, et se reporte en négatif');

				// Une écriture de facture reçue : la facture se reporte elle-même
				$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
					'date' => $this->dayAfterEnd(-10),
					'periodStartDate' => $startDate,
					'periodEndDate' => $endDate,
				]);

				$eOperationInvoicing = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, $eInvoicing['number']);
				\invoicing\InvoicingLib::updateAccountingHash($eInvoicing, $eOperationInvoicing['hash']);
				$xmls[$this->attachPdf($eOperationInvoicing)] = $this->getCii(380, $startDate, $endDate);

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationInvoicing), [], $facturx);

				$this->assertEquals([$eFinancialYear['startDate'], NULL], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : l\'écriture d\'une facture reçue ne prend pas la période de son Factur-X');

				// Un produit ne prend pas de période : la règle ne vaut que pour un achat
				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, ['family' => [0 => ClosingDeferralLib::FAMILY_PRODUCT]] + $input($eOperation), [], $facturx);

				$this->assertEquals([$eFinancialYear['startDate'], NULL], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : en produit, aucune période reprise');

				// Un PDF simple n'en donne aucune
				$eOperationPdf = $this->createOperation(self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, $amount, 'FX-CCA-PDF-'.$label);
				$this->attachPdf($eOperationPdf);

				$rows = ClosingDeferralLib::getManualRows($eFinancialYear, $input($eOperationPdf), [], $facturx);

				$this->assertEquals([$eFinancialYear['startDate'], NULL], [$rows[0]['startDate'], $rows[0]['endDate']], $label.' : un PDF simple, le début à la date de l\'écriture');

				// La trésorerie complète ne saisit pas de ligne
				$this->setAccountingType(FinancialYear::CASH);

				$this->assertEquals([], ClosingDeferralLib::getManualRows($this->getFinancialYear(), $input($eOperation), [], $facturx), $label.' : aucune ligne saisie en trésorerie complète');

				$this->setAccountingType(FinancialYear::ACCRUAL);

			});

		} finally {
			\proof\StoredFileTest::clear();
		}

	}

	/** Un PDF écrit sur le disque comme au dépôt, et son justificatif rattaché au groupe de l'écriture. Rend le contenu du PDF. */
	private function attachPdf(\journal\Operation $eOperation): string {

		$pdf = '%PDF-1.4'."\n".'% justificatif '.bin2hex(random_bytes(16))."\n".'%%EOF';

		$eProof = new \proof\Proof([
			'fileName' => 'facture-decor-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => strlen($pdf),
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'invoicing' => new \invoicing\Invoicing(),
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `ProofLib::create()` ni `build()` : le dépôt pousse la lecture dans la file, que le cas ne joue pas ; seuls
		// comptent le fichier gardé et le rattachement
		\proof\Proof::model()->insert($eProof);

		$eFile = new \proof\File(['proof' => $eProof, 'content' => $pdf]);
		\proof\FileLib::prepare($eFile);
		\proof\FileLib::createFirst($eFile);

		$eProofOperation = new \proof\Operation(['proof' => $eProof, 'hash' => $eOperation['hash']]);
		\proof\OperationLib::create($eProofOperation); // Sans build(), qui vérifierait que le justificatif et le groupe se rattachent : les deux sont neufs.

		return $pdf;

	}

	/** Une facture d'achat CII de type `$type`, dont la seule période est celle de la facture (BG-14). */
	private function getCii(int $type, string $startDate, string $endDate): string {

		$format = fn(string $date) => str_replace('-', '', $date);

		return '<?xml version="1.0" encoding="UTF-8"?>
<rsm:CrossIndustryInvoice xmlns:rsm="'.\invoicing\CiiReadLib::RSM.'" xmlns:ram="'.\invoicing\CiiReadLib::RAM.'" xmlns:udt="'.\invoicing\CiiReadLib::UDT.'">
	<rsm:ExchangedDocument><ram:ID>FX-'.mt_rand(1, 999999).'</ram:ID><ram:TypeCode>'.$type.'</ram:TypeCode></rsm:ExchangedDocument>
	<rsm:SupplyChainTradeTransaction>
		<ram:ApplicableHeaderTradeSettlement>
			<ram:BillingSpecifiedPeriod><ram:StartDateTime><udt:DateTimeString format="102">'.$format($startDate).'</udt:DateTimeString></ram:StartDateTime><ram:EndDateTime><udt:DateTimeString format="102">'.$format($endDate).'</udt:DateTimeString></ram:EndDateTime></ram:BillingSpecifiedPeriod>
			<ram:SpecifiedTradeSettlementHeaderMonetarySummation><ram:GrandTotalAmount>120.00</ram:GrandTotalAmount></ram:SpecifiedTradeSettlementHeaderMonetarySummation>
		</ram:ApplicableHeaderTradeSettlement>
	</rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>';

	}

	/** Le point tel que l'écran de clôture le lit, vide en trésorerie où il n'existe pas. */
	private function getCheck(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		$checks = array_values(array_filter($checks, fn($check) => $check['key'] === ReconciliationLib::CHECK_DEFERRAL));

		return ($checks === []) ? [] : $checks[0];

	}

	private function getAccountPlan(): \Collection {

		return \account\AccountLib::deferred($this->getStructureAccounting(), $this->getFinancialYear());

	}

	/** Ce que fait l'action doWriteReconciliationEntry pour ce point. */
	private function write(array $check): void {

		$this->writeFor($this->getFinancialYear(), ClosingDeferralLib::getSelected($check['candidates'], $check['manualCandidates']));

	}

	private function writeFor(FinancialYear $eFinancialYear, array $selected): void {

		$cAccount = \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear);

		ClosingDeferralLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_DEFERRAL, ReconciliationLib::CHECK_DEFERRAL),
			$selected,
			ClosingDeferralLib::getEntryLines($selected, $cAccount, $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_DEFERRAL, $eFinancialYear)
		);

	}

	/** Une écriture d'origine de l'exercice, datée de son premier jour, sous une pièce qui l'isole. */
	private function createOperation(string $accountNumber, string $type, float $amount, string $document, string $hashLetter = \journal\JournalSetting::HASH_LETTER_WRITE): \journal\Operation {

		$eFinancialYear = $this->getFinancialYear();

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash($hashLetter),
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'TEST '.$document,
			'document' => $document,
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

		return \journal\OperationLib::getById($eOperation['id']);

	}

	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
