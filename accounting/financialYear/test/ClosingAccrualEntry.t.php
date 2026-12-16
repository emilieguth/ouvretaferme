<?php
namespace financialYear;

/**
 * Les écritures de FNP et de FAE que la clôture passe d'un clic (bout 39c de l'étude de l'engagement) :
 * les lignes tirées des candidates, leur enregistrement dans le journal extournable, la ligne qui en
 * garde le hash, le point relu, puis l'ouverture de l'exercice suivant qui les contre-passe.
 *
 * Les pièces du décor FEC vivent dans la transaction de la méthode : un tour de régime lit celles
 * des tours précédents, et les lignes s'isolent par le libellé, qui porte le numéro de la pièce.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualEntry
 */
class ClosingAccrualEntryTest extends \preaccounting\FecFixtureTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	/**
	 * Une FNP aux quatre régimes : trois lignes pour qui déduit la TVA, deux sinon, rien en
	 * trésorerie où il n'y a pas de candidate.
	 */
	public function testEntryLinesAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(6),
				'periodStartDate' => $this->dayAfterEnd(-30),
				'periodEndDate' => $this->dayAfterEnd(-1),
			]);

			$lines = $this->getEntryLines();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $lines, $label.' : aucune ligne en trésorerie');
				return;
			}

			$lines = array_values(array_filter($lines, fn($line) => $line['description'] === 'FNP '.$eInvoicing['number']));
			$vat = $hasVat ? 20.00 : 0.0;

			$expected = [
				[\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), \journal\Operation::DEBIT, 120.00 - $vat],
				[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS), \journal\Operation::CREDIT, 120.00],
			];

			if($hasVat) {
				array_splice($expected, 1, 0, [[\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS), \journal\Operation::DEBIT, $vat]]);
			}

			$this->assertEquals($expected, array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $lines), $label.' : la charge au débit, la TVA à payer pour qui la déduit, le fournisseur au crédit pour le TTC');
			$this->assertEquals($eInvoicing['number'], $lines[0]['document'], $label.' : la pièce est la facture');
			$this->assertEquals([$eInvoicing['seller']['id'], $eInvoicing['seller']['id']], [$lines[0]['eThirdParty']['id'], end($lines)['eThirdParty']['id']], $label.' : le vendeur sur la charge et sur le fournisseur');
			$this->assertEquals(\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), $lines[0]['eAccount']['class'].str_repeat('0', 5), $label.' : le compte du plan retrouvé par son numéro');

			if($hasVat) {
				$this->assertTrue($lines[1]['eThirdParty']->empty(), $label.' : pas de tiers sur la TVA');
			}

		});

	}

	/**
	 * Une facture à cheval sur la clôture porte sa part dans le libellé ; un avoir s'écrit du côté
	 * opposé, en valeur absolue.
	 */
	public function testProrataAndCreditNote(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingIn(310.00, 20.0, [
			'date' => $this->dayAfterEnd(6),
			'periodStartDate' => $this->dayAfterEnd(-15),
			'periodEndDate' => $this->dayAfterEnd(15),
		]);

		$lines = $this->getEntryLines();

		$this->assertEquals(3, count($lines), 'trois lignes');
		$this->assertEquals('FNP '.$eInvoicing['number'].', part '.FinancialYearUi::getYear($this->getFinancialYear()), $lines[0]['description'], 'le libellé dit la part');
		$this->assertEquals(round($lines[0]['amount'] + $lines[1]['amount'], 2), $lines[2]['amount'], 'et l\'écriture est équilibrée au centime');

		$eInvoicingCreditNote = $this->createInvoicingIn(60.00, 20.0, [
			'date' => $this->dayAfterEnd(8),
			'periodStartDate' => $this->dayAfterEnd(-30),
			'periodEndDate' => $this->dayAfterEnd(-1),
			'type' => 381,
		]);

		$lines = array_values(array_filter($this->getEntryLines(), fn($line) => $line['description'] === 'FNP '.$eInvoicingCreditNote['number']));

		$this->assertEquals(
			[[\journal\Operation::CREDIT, 50.00], [\journal\Operation::CREDIT, 10.00], [\journal\Operation::DEBIT, 60.00]],
			array_map(fn($line) => [$line['type'], $line['amount']], $lines),
			'l\'avoir crédite la charge et la TVA, débite le fournisseur'
		);

	}

	/**
	 * Les FAE d'un même client font une écriture : le client au débit pour le TTC des ventes, le
	 * produit et la TVA au crédit, les deux factures dans la pièce. Une vente seule se nomme par sa
	 * facture et sa livraison.
	 */
	public function testCustomerSalesAreGrouped(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(7)]);

		$lines = $this->getEntryLines();

		$this->assertEquals(3, count($lines), 'une vente, trois lignes');
		$this->assertEquals(
			[
				[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS), \journal\Operation::DEBIT, 110.00],
				[\account\AccountLabelLib::pad(self::ACCOUNT_SALE), \journal\Operation::CREDIT, 100.00],
				[\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS), \journal\Operation::CREDIT, 10.00],
			],
			array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $lines),
			'le client au débit pour le TTC, le produit et la TVA à établir au crédit'
		);
		$this->assertEquals('FAE '.$eInvoice['number'].' livrée le '.\util\DateUi::numeric($this->dayAfterEnd(-10), \util\DateUi::DATE), $lines[0]['description'], 'la vente seule se nomme par sa facture');
		$this->assertEquals([$eInvoice['number'], $eSale['customer']['name']], [$lines[0]['document'], $lines[0]['name']], 'la pièce et le nom du client');

		$eSaleSecond = $this->createSaleWithItems([[55.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-3)], withPayment: FALSE);
		$eInvoiceSecond = $this->createInvoice($eSaleSecond);
		\selling\Invoice::model()->update($eInvoiceSecond, ['date' => $this->dayAfterEnd(9)]);

		$lines = $this->getEntryLines();

		$this->assertEquals(3, count($lines), 'deux ventes du même client, toujours trois lignes');
		$this->assertEquals([165.00, 150.00, 15.00], array_column($lines, 'amount'), 'les montants s\'ajoutent');
		$this->assertEquals('FAE ventes livrées en '.FinancialYearUi::getYear($this->getFinancialYear()), $lines[0]['description'], 'le libellé parle des ventes de l\'exercice');
		$this->assertEquals($eInvoice['number'].', '.$eInvoiceSecond['number'], $lines[0]['document'], 'la pièce cite les deux factures');

	}

	/**
	 * L'enregistrement : le journal extournable créé une fois, le hash lettré, une pièce sur chaque
	 * écriture, une seule ligne porteuse, le point relu comme passé. Puis un second clic qui remplace
	 * le groupe, et le journal qu'on ne recrée pas.
	 */
	public function testWriteEntry(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$this->assertTrue(\journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE)->empty(), 'le décor n\'a pas de journal extournable');

		$this->createInvoicingIn(120.00, 20.0, [
			'date' => $this->dayAfterEnd(6),
			'periodStartDate' => $this->dayAfterEnd(-30),
			'periodEndDate' => $this->dayAfterEnd(-1),
		]);

		$missingBefore = \journal\OperationLib::countMissingDocuments($this->eStructure, $eFinancialYear);
		$check = $this->getCheck();

		$this->assertEquals([FALSE, NULL, 0, TRUE], [$check['isWritten'], $check['writtenHash'], $check['cOperationWritten']->count(), $check['eJournalCode']->empty()], 'rien de passé, pas de journal');
		$this->assertEquals(3, count($check['entry']), 'trois lignes proposées');

		$this->write($check);

		$eJournalCode = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE);

		$this->assertEquals([TRUE, FALSE, TRUE], [$eJournalCode['isReversable'], $eJournalCode['isCustom'], $eJournalCode['isDisplayed']], 'le journal est créé extournable, affiché, et non personnalisé');

		$cReconciliation = ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL);
		$hash = ReconciliationLib::getEntryHash($cReconciliation);

		$this->assertEquals(1, $cReconciliation->count(), 'une seule ligne porteuse');
		$this->assertEquals(NULL, $cReconciliation->first()['amount'], 'sans montant');
		$this->assertEquals(\journal\JournalSetting::HASH_LETTER_ACCRUAL, substr($hash, -1), 'le hash porte la lettre des FNP et FAE');

		$cOperation = \journal\OperationLib::getByHash($hash);

		$this->assertEquals(3, $cOperation->count(), 'trois écritures au journal');
		$this->assertEquals([$eJournalCode['id']], array_values(array_unique(array_map(fn($eOperation) => $eOperation['journalCode']['id'], $cOperation->getArrayCopy()))), 'toutes dans le journal extournable');
		$this->assertEquals(0, $cOperation->find(fn($eOperation) => $eOperation['document'] === NULL)->count(), 'chacune avec une pièce');
		$this->assertEquals($missingBefore, \journal\OperationLib::countMissingDocuments($this->eStructure, $eFinancialYear), 'le point « pièce manquante » n\'a pas bougé');
		$this->assertEquals([$eFinancialYear['endDate']], array_values(array_unique(array_column($cOperation->getArrayCopy(), 'date'))), 'datées du dernier jour');

		// Le groupe ne se retouche qu'en passant par la clôture, qui le relit par son hash
		$eOperationWritten = $cOperation->first();

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], [$eOperationWritten->isWrittenByClosing(), $eOperationWritten->acceptUpdate(), $eOperationWritten->acceptWrite(), $eOperationWritten->acceptDelete()], 'une écriture passée par la clôture ne se modifie ni ne se supprime à la main');
		$this->assertEquals([TRUE, FALSE], [
			new \journal\Operation(['hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RECONCILIATION)])->isWrittenByClosing(),
			new \journal\Operation(['hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE)])->isWrittenByClosing(),
		], 'les régularisations de la clôture sont figées de même, une saisie ordinaire ne l\'est pas');

		try {
			\journal\OperationLib::deleteByHash($hash);
			$this->assertTrue(FALSE, 'la suppression à la main est refusée');
		} catch(\NotExpectedAction) {
			$this->assertEquals(3, \journal\OperationLib::getByHash($hash)->count(), 'rien n\'a été supprimé');
		}

		try {
			\journal\OperationLib::deleteClosingEntry(\journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE));
			$this->assertTrue(FALSE, 'la suppression réservée refuse un hash ordinaire');
		} catch(\Exception $e) {
			$this->assertTrue(str_starts_with($e->getMessage(), 'Not a closing entry hash'), 'le garde nomme le refus');
		}

		$check = $this->getCheck();

		$this->assertEquals([TRUE, $hash, 3, $eJournalCode['id']], [$check['isWritten'], $check['writtenHash'], $check['cOperationWritten']->count(), $check['eJournalCode']['id']], 'le point relu porte le groupe et le journal');

		// Reprendre : le groupe est remplacé, le journal reste
		$this->write($check);

		$hashSecond = ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL));

		$this->assertDiffer($hash, $hashSecond, 'un nouveau groupe');
		$this->assertEquals(0, \journal\OperationLib::getByHash($hash)->count(), 'l\'ancien est retiré');
		$this->assertEquals(3, \journal\OperationLib::getByHash($hashSecond)->count(), 'le nouveau écrit');
		$this->assertEquals(1, \journal\JournalCode::model()->whereCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE)->count(), 'le journal n\'a été créé qu\'une fois');
		$this->assertEquals(1, ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL)->count(), 'toujours une seule ligne porteuse');

	}

	/**
	 * Clôture puis ouverture : le groupe passé dans le journal extournable est contre-passé dans
	 * l'exercice suivant, aux OD de bilan, ligne pour ligne et du côté opposé.
	 *
	 * Deux exercices anciens sont créés pour cela, comme dans OpeningReversalTenue : l'exercice du
	 * décor a un successeur qui n'existe pas et n'a pas à exister pour les autres tests.
	 */
	public function testReversedAtOpening(): void {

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
		$cAccount = \account\AccountLib::deferred($eStructure, $cFinancialYear[1930]);

		$lines = ClosingAccrualLib::getEntryLines([[
			'family' => ClosingAccrualLib::FAMILY_SUPPLIER,
			'source' => ClosingAccrualLib::SOURCE_INVOICING,
			'id' => 1,
			'eInvoicing' => new \invoicing\Invoicing(['seller' => $this->getThirdParty()]),
			'eSale' => new \selling\Sale(),
			'eCash' => new \cash\Cash(),
			'name' => 'Coopérative du décor',
			'document' => 'F-1931-0001',
			'documentDate' => '1931-01-06',
			'deliveredAt' => NULL,
			'periodStartDate' => '1930-12-01',
			'periodEndDate' => '1930-12-31',
			'daysInYear' => 31,
			'daysTotal' => 31,
			'amountExcludingVat' => 100.00,
			'vat' => 20.00,
			'amountIncludingVat' => 120.00,
			'accounts' => [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 100.00, 'vat' => 20.00]],
			'counterpartLabel' => '40800000',
			'vatLabels' => [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => '44586000'],
		]], $cAccount, $cFinancialYear[1930]);

		ReconciliationLib::writeEntry(
			$cFinancialYear[1930],
			ReconciliationLib::getEntryHolder($cFinancialYear[1930], ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$lines,
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $cFinancialYear[1930])
		);

		$eJournalCode = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_REVERSABLE);

		$this->assertEquals(3, \journal\Operation::model()->whereFinancialYear($cFinancialYear[1930])->whereJournalCode($eJournalCode)->count(), 'les trois écritures de FNP dans le journal extournable de 1930');

		// La clôture numérote ses écritures avant d'ouvrir la suite
		\journal\OperationLib::setNumbers($cFinancialYear[1930]);

		OpeningLib::open($cFinancialYear[1930], $cFinancialYear[1931], [(string)$eJournalCode['id']]);

		$cOperationReversed = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'journalCode' => ['code']])
			->whereFinancialYear($cFinancialYear[1931])
			->where('description LIKE "%FNP F-1931-0001%"')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$this->assertEquals(
			[
				['40800000', \journal\Operation::DEBIT, 120.00],
				['44586000', \journal\Operation::CREDIT, 20.00],
				['60700000', \journal\Operation::CREDIT, 100.00],
			],
			array_map(fn($eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount']], $cOperationReversed->getArrayCopy()),
			'les trois lignes sont contre-passées en 1931, du côté opposé'
		);
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_OD_BILAN], array_unique(array_map(fn($eOperation) => $eOperation['journalCode']['code'], $cOperationReversed->getArrayCopy())), 'aux OD de bilan');
		$this->assertTrue(FinancialYearLib::isBalanced($cFinancialYear[1931]), 'l\'exercice ouvert reste équilibré');

		\journal\Operation::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		Reconciliation::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		FinancialYear::model()->whereId('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le choix de l'utilisateur (bout 39e) : une sélection par clés, une ligne saisie construite par
	 * `journal\Operation`, ce que le groupe passé redit au retour, la pièce née après lui, et la
	 * sélection qui ne le redonne plus.
	 */
	public function testSelectionManualAndReadBack(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
		$eThirdParty = \thirdParty\ThirdPartyLib::getById($this->getThirdParty()['id'], ['id', 'name']);

		$period = ['periodStartDate' => $this->dayAfterEnd(-30), 'periodEndDate' => $this->dayAfterEnd(-1), 'createdAt' => date('Y-m-d H:i:s', time() - 120)];

		$eInvoicingFirst = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(6)] + $period);
		$eInvoicingSecond = $this->createInvoicingIn(60.00, 20.0, ['date' => $this->dayAfterEnd(7)] + $period);

		$candidates = ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, $cAccount);
		$keyFirst = ClosingAccrualLib::FAMILY_SUPPLIER.'-'.ClosingAccrualLib::SOURCE_INVOICING.'-'.$eInvoicingFirst['id'];
		$keySecond = ClosingAccrualLib::FAMILY_SUPPLIER.'-'.ClosingAccrualLib::SOURCE_INVOICING.'-'.$eInvoicingSecond['id'];

		$this->assertEquals([TRUE, TRUE], [in_array($keyFirst, array_column($candidates, 'key'), TRUE), in_array($keySecond, array_column($candidates, 'key'), TRUE)], 'chaque candidate porte sa clé');
		$this->assertEquals([[TRUE], [FALSE]], [array_unique(array_column($candidates, 'isChecked')), array_unique(array_column($candidates, 'isNew'))], 'tout coché, rien de neuf à la lecture');

		// La sélection : la première seule
		$selected = ClosingAccrualLib::applySelection($candidates, [$keyFirst]);
		$byKey = array_column($selected, 'isChecked', 'key');

		$this->assertEquals([TRUE, FALSE], [$byKey[$keyFirst], $byKey[$keySecond]], 'cochée si sa clé est postée');

		$data = ClosingAccrualLib::getEntryData($selected, [], new \Collection(), $cAccount, $eFinancialYear);

		$this->assertEquals([3, 120.00, 120.00, 0.0, FALSE, 0], [count($data['entry']), $data['amount'], $data['checkedTotal'], $data['writtenTotal'], $data['isDiverging'], $data['newCandidates']], 'trois lignes pour la seule cochée, le montant est ce qui est coché');
		$this->assertEquals('FNP '.$eInvoicingFirst['number'], $data['entry'][0]['description'], 'celles de la première');

		// La ligne saisie, construite par journal\Operation
		$input = [
			'manual' => [4 => '1'],
			'family' => [4 => ClosingAccrualLib::FAMILY_SUPPLIER],
			'thirdParty' => [4 => $eThirdParty['id']],
			'document' => [4 => 'Carburant décembre'],
			'accountNumber' => [4 => self::ACCOUNT_PURCHASE],
			'amount' => [4 => '50'],
			'vat' => [4 => '10'],
		];

		$fw = new \FailWatch();
		$manualCandidates = ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, TRUE, $selected, $input);

		$this->assertTrue($fw->ok(), 'la ligne est acceptée');
		$this->assertEquals(1, count($manualCandidates), 'une candidate saisie');
		$this->assertEquals(
			[ClosingAccrualLib::SOURCE_MANUAL, ClosingAccrualLib::FAMILY_SUPPLIER, 'fnp-manual-0', $eThirdParty['id'], $eThirdParty['name'], 'Carburant décembre', 60.00, [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 50.00, 'vat' => 10.00]], TRUE],
			[$manualCandidates[0]['source'], $manualCandidates[0]['family'], $manualCandidates[0]['key'], $manualCandidates[0]['eThirdParty']['id'], $manualCandidates[0]['name'], $manualCandidates[0]['document'], $manualCandidates[0]['amountIncludingVat'], $manualCandidates[0]['accounts'], $manualCandidates[0]['eAccount']->notEmpty()],
			'avec son tiers, son libellé, son compte paddé et ses montants'
		);

		$this->assertEquals(0.0, ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, FALSE, $selected, $input)[0]['vat'], 'sans assujettissement, la TVA saisie vaut zéro');

		$fw = new \FailWatch();
		$refused = ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, TRUE, $selected, [
			'manual' => [0 => '1', 1 => '1', 2 => '1', 3 => '1', 4 => '1'],
			'family' => [0 => ClosingAccrualLib::FAMILY_SUPPLIER, 2 => ClosingAccrualLib::FAMILY_SUPPLIER, 3 => ClosingAccrualLib::FAMILY_SUPPLIER, 4 => ClosingAccrualLib::FAMILY_SUPPLIER],
			'thirdParty' => [1 => $eThirdParty['id'], 2 => $eThirdParty['id'], 3 => $eThirdParty['id'], 4 => 0],
			'document' => [0 => 'A', 1 => 'B', 2 => 'C', 3 => 'D', 4 => 'E'],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE, 1 => self::ACCOUNT_PURCHASE, 2 => '9999', 3 => self::ACCOUNT_PURCHASE, 4 => self::ACCOUNT_PURCHASE],
			'amount' => [0 => '10', 1 => '10', 2 => '10', 3 => '-10', 4 => '10'],
		]);

		$this->assertEquals([], $refused, 'aucune ligne refusée ne rend de candidate');
		$this->assertEquals(['Operation::thirdParty.check', 'Reconciliation::manualFamily', 'Operation::accountNumber.notExists', 'Reconciliation::manualAmountNegative', 'Operation::thirdParty.unknown'], array_column($fw->get(), 1), 'le tiers non posté, la famille absente, le compte inconnu, le montant négatif, le tiers qui n\'existe pas');
		$this->assertEquals(['thirdParty[0]', NULL, 'accountNumber[2]', 'amount[3]', 'thirdParty[4]'], array_column($fw->get(), 3), 'chaque refus s\'accroche à sa cellule, sauf la famille que l\'écran ne montre pas');

		// Une saisie sous le numéro d'une pièce proposée, même décochée, la constaterait deux fois
		$fw = new \FailWatch();
		$refused = ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, TRUE, $selected, ['document' => [4 => $eInvoicingSecond['number']]] + $input);

		$this->assertEquals([[], ['Reconciliation::manualDocumentProposed'], ['document[4]']], [$refused, array_column($fw->get(), 1), array_column($fw->get(), 3)], 'le numéro de la seconde pièce, décochée, est refusé sur sa cellule');

		// Un compte laissé vide se refuse comme tel, et non comme un compte absent du plan (G3-11)
		$fw = new \FailWatch();
		$refused = ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, TRUE, $selected, ['accountNumber' => [4 => '']] + $input);

		$this->assertEquals([[], ['Reconciliation::manualAccount'], ['accountNumber[4]']], [$refused, array_column($fw->get(), 1), array_column($fw->get(), 3)], 'le compte vide est refusé sur sa cellule, par son propre message');

		$data = ClosingAccrualLib::getEntryData($selected, $manualCandidates, new \Collection(), $cAccount, $eFinancialYear);

		$this->assertEquals(6, count($data['entry']), 'la cochée et la saisie, six lignes');
		$this->assertEquals(
			[
				[\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), \journal\Operation::DEBIT, 50.00, $eThirdParty['id']],
				[\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS), \journal\Operation::DEBIT, 10.00, NULL],
				[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS), \journal\Operation::CREDIT, 60.00, $eThirdParty['id']],
			],
			array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount'], $line['eThirdParty']->empty() ? NULL : $line['eThirdParty']['id']], array_slice($data['entry'], 3)),
			'la saisie s\'écrit comme une facture reçue'
		);
		$this->assertEquals(['FNP Carburant décembre', 'Carburant décembre'], [$data['entry'][3]['description'], $data['entry'][3]['document']], 'sous son libellé, qui est sa pièce');
		$this->assertEquals(180.00, $data['checkedTotal'], 'le total coché ajoute les deux');

		// L'enregistrement, puis la relecture depuis le groupe
		$check = $this->getCheck();
		$check['entry'] = $data['entry'];
		$this->write($check);

		$check = $this->getCheck();
		$byKey = array_column($check['candidates'], NULL, 'key');

		$this->assertEquals([TRUE, FALSE, FALSE, FALSE], [$byKey[$keyFirst]['isChecked'], $byKey[$keyFirst]['isNew'], $byKey[$keySecond]['isChecked'], $byKey[$keySecond]['isNew']], 'la pièce du groupe se relit cochée, l\'autre décochée, sans être neuve');
		$this->assertEquals(1, count($check['manualCandidates']), 'la ligne saisie revient du groupe');
		$this->assertEquals(
			[ClosingAccrualLib::SOURCE_MANUAL, ClosingAccrualLib::FAMILY_SUPPLIER, $eThirdParty['id'], 'Carburant décembre', 50.00, 10.00, [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 50.00, 'vat' => 10.00]], TRUE],
			[$check['manualCandidates'][0]['source'], $check['manualCandidates'][0]['family'], $check['manualCandidates'][0]['eThirdParty']['id'], $check['manualCandidates'][0]['document'], $check['manualCandidates'][0]['amountExcludingVat'], $check['manualCandidates'][0]['vat'], $check['manualCandidates'][0]['accounts'], $check['manualCandidates'][0]['eAccount']->notEmpty()],
			'avec son tiers, son libellé, son compte et ses montants'
		);
		$this->assertEquals([TRUE, 180.00, 180.00, 180.00, FALSE, 0, 6], [$check['isWritten'], $check['amount'], $check['checkedTotal'], $check['writtenTotal'], $check['isDiverging'], $check['newCandidates'], count($check['entry'])], 'le montant est ce qui est passé, la sélection le redonne');
		$this->assertEquals(
			array_values(array_map(fn($eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount']], $check['cOperationWritten']->getArrayCopy())),
			array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $check['entry']),
			'ligne pour ligne'
		);

		// Une pièce née après le groupe
		$eInvoicingNew = $this->createInvoicingIn(240.00, 20.0, ['date' => $this->dayAfterEnd(8), 'createdAt' => date('Y-m-d H:i:s', time() + 120)] + $period);
		$keyNew = ClosingAccrualLib::FAMILY_SUPPLIER.'-'.ClosingAccrualLib::SOURCE_INVOICING.'-'.$eInvoicingNew['id'];

		$check = $this->getCheck();
		$byKey = array_column($check['candidates'], NULL, 'key');

		$this->assertEquals([FALSE, TRUE, 1, FALSE, 180.00], [$byKey[$keyNew]['isChecked'], $byKey[$keyNew]['isNew'], $check['newCandidates'], $check['isDiverging'], $check['amount']], 'décochée et neuve, comptée à part, le groupe ne diverge pas pour autant');

		// La sélection qui ne redonne plus le groupe
		$data = ClosingAccrualLib::getEntryData(ClosingAccrualLib::applySelection($check['candidates'], [$keyFirst, $keyNew]), $check['manualCandidates'], $check['cOperationWritten'], $cAccount, $eFinancialYear);

		$this->assertEquals([TRUE, 420.00, 180.00, 180.00, 9], [$data['isDiverging'], $data['checkedTotal'], $data['writtenTotal'], $data['amount'], count($data['entry'])], 'cocher la neuve fait diverger, le montant reste ce qui est passé');

		$data = ClosingAccrualLib::getEntryData(ClosingAccrualLib::applySelection($check['candidates'], []), [], $check['cOperationWritten'], $cAccount, $eFinancialYear);

		$this->assertEquals([TRUE, 0.0, []], [$data['isDiverging'], $data['checkedTotal'], $data['entry']], 'tout décocher diverge et ne propose rien : reprendre retirera le groupe');

	}

	/**
	 * Le groupe passé relu sans base : une écriture à deux comptes de charge revient sur deux lignes
	 * saisies sous le même libellé, la TVA partagée au prorata et le reste sur la dernière, et ces
	 * deux lignes redonnent la même écriture. Une FAE se reconnaît à sa contrepartie. Une candidate
	 * se reconnaît dans une ligne qui cite plusieurs pièces.
	 */
	public function testReadBackFromOperations(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
		$eThirdParty = new \thirdParty\ThirdParty(['id' => $this->getThirdParty()['id'], 'name' => 'Tiers du décor']);

		$operation = fn(string $accountLabel, string $type, float $amount, string $document, bool $withThirdParty = FALSE) => new \journal\Operation([
			'accountLabel' => $accountLabel,
			'type' => $type,
			'amount' => $amount,
			'document' => $document,
			'thirdParty' => $withThirdParty ? $eThirdParty : new \thirdParty\ThirdParty(),
			'createdAt' => '2026-09-22 10:00:00',
		]);

		$cOperationWritten = new \Collection([
			$operation('60700000', \journal\Operation::DEBIT, 100.00, 'Divers', TRUE),
			$operation('60600000', \journal\Operation::DEBIT, 50.00, 'Divers'),
			$operation('44586000', \journal\Operation::DEBIT, 29.99, 'Divers'),
			$operation('40800000', \journal\Operation::CREDIT, 179.99, 'Divers', TRUE),
			$operation('41810000', \journal\Operation::DEBIT, 110.00, 'Prestation', TRUE),
			$operation('70600000', \journal\Operation::CREDIT, 100.00, 'Prestation'),
			$operation('44587000', \journal\Operation::CREDIT, 10.00, 'Prestation'),
			$operation('41810000', \journal\Operation::DEBIT, 33.00, 'FA-1, FA-2', TRUE),
			$operation('70600000', \journal\Operation::CREDIT, 33.00, 'FA-1, FA-2'),
		]);

		$candidate = fn(string $document, string $createdAt) => [
			'family' => ClosingAccrualLib::FAMILY_CUSTOMER,
			'source' => ClosingAccrualLib::SOURCE_SALE,
			'id' => 1,
			'key' => 'fae-sale-1',
			'isAccountMissing' => FALSE,
			'isChecked' => TRUE,
			'isNew' => FALSE,
			'eInvoicing' => new \invoicing\Invoicing(),
			'eInvoice' => new \selling\Invoice(),
			'eSale' => new \selling\Sale(['invoice' => new \selling\Invoice(['createdAt' => $createdAt])]),
			'eCash' => new \cash\Cash(),
			'name' => 'Client',
			'document' => $document,
			'documentDate' => '2027-01-06',
			'deliveredAt' => '2026-12-10',
			'periodStartDate' => NULL,
			'periodEndDate' => NULL,
			'daysInYear' => NULL,
			'daysTotal' => NULL,
			'amountExcludingVat' => 30.00,
			'vat' => 3.00,
			'amountIncludingVat' => 33.00,
			'accounts' => ['70600000' => ['amountExcludingVat' => 30.00, 'vat' => 3.00]],
			'counterpartLabel' => '41810000',
			'vatLabels' => ['70600000' => '44587000'],
		];

		$candidates = ClosingAccrualLib::applyWritten([$candidate('FA-2', '2026-09-22 09:00:00'), $candidate('FA-9', '2026-09-22 09:00:00'), $candidate('FA-10', '2026-09-22 11:00:00')], $cOperationWritten);

		$this->assertEquals([[TRUE, FALSE], [FALSE, FALSE], [FALSE, TRUE]], array_map(fn($candidate) => [$candidate['isChecked'], $candidate['isNew']], $candidates), 'citée dans une ligne à deux pièces, cochée ; absente, décochée ; absente et née après, neuve');
		$this->assertEquals([[TRUE, FALSE]], array_map(fn($candidate) => [$candidate['isChecked'], $candidate['isNew']], ClosingAccrualLib::applyWritten([$candidate('FA-9', '2026-09-22 11:00:00')], new \Collection())), 'rien de passé, tout reste coché');

		$manualCandidates = ClosingAccrualLib::getCandidatesFromWritten($candidates, $cOperationWritten, $cAccount);

		$this->assertEquals(
			[
				[ClosingAccrualLib::FAMILY_SUPPLIER, 'Divers', '60700000', 100.00, 19.99, $eThirdParty['id']],
				[ClosingAccrualLib::FAMILY_SUPPLIER, 'Divers', '60600000', 50.00, 10.00, $eThirdParty['id']],
				[ClosingAccrualLib::FAMILY_CUSTOMER, 'Prestation', '70600000', 100.00, 10.00, $eThirdParty['id']],
			],
			array_map(fn($candidate) => [$candidate['family'], $candidate['document'], (string)array_key_first($candidate['accounts']), $candidate['amountExcludingVat'], $candidate['vat'], $candidate['eThirdParty']['id']], $manualCandidates),
			'deux lignes saisies pour l\'écriture à deux comptes, la TVA au prorata et le reste sur la dernière, une FAE, rien pour la ligne que la candidate réclame'
		);
		$this->assertEquals(['fnp-manual-0', 'fnp-manual-1', 'fae-manual-2'], array_column($manualCandidates, 'key'), 'chacune sa clé');

		$lines = ClosingAccrualLib::getEntryLines($manualCandidates, $cAccount, $eFinancialYear);

		$this->assertEquals(
			[
				['60700000', \journal\Operation::DEBIT, 100.00, 'FNP Divers'],
				['60600000', \journal\Operation::DEBIT, 50.00, 'FNP Divers'],
				['44586000', \journal\Operation::DEBIT, 29.99, 'FNP Divers'],
				['40800000', \journal\Operation::CREDIT, 179.99, 'FNP Divers'],
				['41810000', \journal\Operation::DEBIT, 110.00, 'FAE Prestation'],
				['70600000', \journal\Operation::CREDIT, 100.00, 'FAE Prestation'],
				['44587000', \journal\Operation::CREDIT, 10.00, 'FAE Prestation'],
			],
			array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount'], $line['description']], $lines),
			'et elles redonnent les écritures relues, la FNP à deux comptes en une seule'
		);

	}

	private function getCheck(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		return array_values(array_filter($checks, fn($check) => $check['key'] === 'accrual'))[0];

	}

	private function getEntryLines(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		return ClosingAccrualLib::getEntryLines(ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, $cAccount), $cAccount, $eFinancialYear);

	}

	/** Ce que fait l'action doWriteReconciliationEntry pour ce point. */
	private function write(array $check): void {

		$eFinancialYear = $this->getFinancialYear();

		ReconciliationLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$check['entry'],
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
		);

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
