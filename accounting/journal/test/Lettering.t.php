<?php
namespace journal;

/**
 * Un lettrage sûr, et qui sort au FEC (bout 19 de l'étude de la comptabilité à l'engagement).
 *
 * Une lettre constate qu'un compte de tiers est soldé. Elle n'a de valeur que si quatre choses
 * tiennent en même temps, et c'est ce que ce fichier éprouve :
 *  - elle réunit les lignes d'un seul compte et d'un seul tiers, qui se soldent à zéro (D4) : un
 *    411 et un 401 de même montant ne se lettrent pas ensemble, deux tiers non plus. Un groupe qui
 *    ne se solde pas encore porte sa lettre en minuscules (lettrage partiel, arbitré le 04/10/2026) ;
 *  - une lettre soldée porte sa date, une lettre partielle n'en porte pas, et une date ne va jamais
 *    sans lettre. Aucune des deux colonnes n'est construite par `build()` : la paire est tenue par
 *    `LetteringLib`, seul à les écrire, et relue ici sur tout l'exercice après chaque geste ;
 *  - elle tombe dès que son groupe d'écritures est réécrit : modification sur place (montant,
 *    libellé, ligne retirée), changement groupé du tiers. La suppression délettrait déjà
 *    (`ImportAccrual`) ;
 *  - elle sort aux colonnes EcritureLet et DateLet du FEC de l'exercice.
 *
 * Le lettrage ne dépend pas de l'assujettissement à la TVA, une ligne de tiers étant toujours
 * TTC : ce qui est parcouru ici, c'est la tenue (engagement, trésorerie), seule lue par la porte.
 *
 * Lancement : dev/test package=journal file=Lettering
 */
class LetteringTest extends \bank\BankFixtureTest {

	const ACCOUNT_CUSTOMER = '411';
	const LABEL_CUSTOMER = '41100000';

	const ACCOUNT_SUPPLIER = '401';
	const LABEL_SUPPLIER = '40100000';

	/**
	 * Un compte qui n'est pas de tiers, pour la contrepartie saisie au formulaire. Pas 701 : une
	 * structure qui ventile ses ventes ne le saisit pas au journal (`SaleBreakdownLib::isRefusedForJournal()`).
	 */
	const ACCOUNT_PRODUCT = '706';
	const LABEL_PRODUCT = '70600000';

	public function testSettledLinesOfOneThirdPartyAreLettered(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, day: 1);
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 120.00, $eThirdParty, day: 3);

		$letterings = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]);

		$this->assertEquals(1, count($letterings), 'un compte, un tiers, un solde nul : une lettre');

		$lines = $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment]));

		$this->assertEquals(
			[first($letterings).'@'.$this->getDate(3), first($letterings).'@'.$this->getDate(3)],
			$lines,
			'les deux lignes portent la même lettre, datée de la dernière ligne du groupe : '.implode(', ', $lines)
		);

		$eLog = $this->getLastLog(\securing\LogSetting::EVENT_OPERATION_LETTER_AUTO);

		$this->assertEquals($letterings, $eLog['data']['letterings'], 'le lettrage automatique laisse sa lettre au journal');
		$this->assertEquals(\securing\Log::SYSTEM, $eLog['level'], 'au niveau du système, aucun utilisateur ne l\'a posée');

		$this->assertEquals([], LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]), 'une ligne déjà lettrée n\'est pas relettrée');
		$this->assertEquals($eLog['id'], $this->getLastLog(\securing\LogSetting::EVENT_OPERATION_LETTER_AUTO)['id'], 'un appel qui ne lettre rien n\'écrit rien au journal');

		$this->assertLetteringsAreSound();

	}

	/**
	 * Un règlement partiel pose une lettre partielle, sans date ; le règlement suivant, importé avec la pièce de sa facture,
	 * retrouve le groupe de sa facture et le solde sous la même lettre, en majuscules.
	 */
	public function testUnsettledLinesGetAPartialLetterUntilSettled(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, day: 1);
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdParty, day: 3);

		$letterings = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]);

		$this->assertEquals(1, count($letterings), 'un règlement partiel pose une lettre');
		$this->assertTrue(LetteringLib::isPartial(first($letterings)), 'en minuscules');
		$this->assertEquals([first($letterings).'@', first($letterings).'@'], $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment])), 'sans date sur les deux lignes');

		$this->assertLetteringsAreSound();

		$eOperationBalance = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 20.00, $eThirdParty, day: 6);

		// Comme l'import, qui passe la pièce du document avec celles de ses règlements (`ImportLib::getSettlementHashes()`).
		$this->assertEquals([strtoupper(first($letterings))], LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationBalance['hash']]), 'le solde importé passe le groupe en majuscules, sous la même lettre, premier règlement compris');
		$this->assertEquals(
			array_fill(0, 3, strtoupper(first($letterings)).'@'.$this->getDate(6)),
			$this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment, $eOperationBalance])),
			'les trois lignes sont lettrées, datées du règlement qui solde'
		);

		$this->assertLetteringsAreSound();

	}

	/** Une facture seule, ou des règlements seuls, n'ont rien à réunir : pas de lettre partielle. */
	public function testOneSidedLinesStayUnlettered(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, day: 1);
		$eOperationInvoiceOther = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 80.00, $eThirdParty, day: 2);

		$this->assertEquals([], LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationInvoiceOther['hash']]), 'deux factures ne se lettrent pas ensemble');
		$this->assertEquals(['@', '@'], $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationInvoiceOther])), 'ni lettre ni date');

	}

	/**
	 * Un trop-perçu à l'import : le règlement est coupé dans sa pièce, la part qui solde la facture
	 * prend la lettre, le reste demeure ouvert, relié à la même opération bancaire et au même import FEC :
	 * la ligne neuve est une part de la ligne importée.
	 */
	public function testOverpaymentIsSplitAndStaysLinkedToTheBank(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, day: 1);
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 160.00, $eThirdParty, day: 3);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 160.00, 'Virement du décor du lettrage');

		// Pas de build() : le lien se pose ici comme le rapprochement le poserait, aucun formulaire ne l'écrit.
		$eOperationCashflow = new OperationCashflow([
			'operation' => $eOperationPayment,
			'cashflow' => $eCashflow,
			'hash' => $eOperationPayment['hash'],
		]);

		OperationCashflow::model()->insert($eOperationCashflow);

		// Pas de build() : le lien à l'import n'est écrit que par l'import lui-même, aucun formulaire ne le pose.
		$eImport = new \financialYear\Import([
			'financialYear' => $this->getFinancialYear(),
			'filename' => 'zzLetteringAi.txt',
			'status' => \financialYear\Import::DONE,
			'content' => '',
			'rules' => [],
			'createdBy' => new \user\User(['id' => 1]),
		]);

		\financialYear\Import::model()->insert($eImport);

		Operation::model()->update($eOperationPayment, ['import' => $eImport]);

		$letterings = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]);

		$this->assertEquals(1, count($letterings), 'une lettre');
		$this->assertFalse(LetteringLib::isPartial(first($letterings)), 'en majuscules : la facture est réglée');

		$cOperationPiece = Operation::model()
			->select(['id', 'amount', 'type', 'accountLabel', 'thirdParty', 'lettering', 'letteredAt', 'import'])
			->whereHash($eOperationPayment['hash'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		[$eOperationKept, $eOperationExcess] = array_values($cOperationPiece->getArrayCopy());

		$this->assertEquals([2, 160.00], [$cOperationPiece->count(), $cOperationPiece->sum('amount')], 'la pièce porte deux lignes, dont la somme est le règlement d\'origine');
		$this->assertEquals([100.00, first($letterings).'@'.$this->getDate(3)], [$eOperationKept['amount'], $eOperationKept['lettering'].'@'.$eOperationKept['letteredAt']], 'la ligne d\'origine solde la facture');
		$this->assertEquals([60.00, Operation::CREDIT, self::LABEL_CUSTOMER, $eThirdParty['id'], '@'], [$eOperationExcess['amount'], $eOperationExcess['type'], $eOperationExcess['accountLabel'], $eOperationExcess['thirdParty']['id'], $eOperationExcess['lettering'].'@'.$eOperationExcess['letteredAt']], 'la ligne neuve porte le trop-perçu, ouverte, sur le même compte et le même tiers');

		$this->assertEquals([$eImport['id'], $eImport['id']], [$eOperationKept['import']['id'], $eOperationExcess['import']['id']], 'les deux lignes restent celles de l\'import');

		$this->assertEquals(
			[$eOperationKept['id'], $eOperationExcess['id']],
			OperationCashflow::model()->select(['operation'])->whereCashflow($eCashflow)->sort(['operation' => SORT_ASC])->getColumn('operation')->getIds(),
			'les deux lignes restent reliées à l\'opération bancaire'
		);

		$this->assertLetteringsAreSound();

	}

	/**
	 * Le défaut que ce bout retire : la somme se faisait sur toutes les lignes de tiers des groupes,
	 * 411 et 401 confondus, tous tiers confondus.
	 */
	public function testTwoAccountsNeverShareALetter(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationCustomer = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, day: 1);
		$eOperationSupplier = $this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 100.00, $eThirdParty, day: 2);

		$this->assertEquals([], LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationCustomer['hash'], $eOperationSupplier['hash']]), 'une créance et une dette du même tiers restent dues toutes les deux : aucune lettre');
		$this->assertEquals(['@', '@'], $this->getLetterings(new \Collection([$eOperationCustomer, $eOperationSupplier])), 'ni lettre ni date');

	}

	public function testTwoThirdPartiesNeverShareALetter(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, day: 1);
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdPartyOther, day: 2);

		$this->assertEquals([], LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]), 'le règlement d\'un tiers ne solde pas la facture d\'un autre');
		$this->assertEquals(['@', '@'], $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment])), 'ni lettre ni date');

	}

	/** Deux soldes dans le même appel reçoivent deux lettres qui se suivent, chacune sur son compte. */
	public function testEachSettledGroupGetsItsOwnLetter(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();

		$cOperation = new \Collection([
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, day: 1),
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdParty, day: 2),
			$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 40.00, $eThirdPartyOther, day: 3),
			$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::DEBIT, 40.00, $eThirdPartyOther, day: 4),
			$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 15.00, $eThirdParty, day: 5),
		]);

		$letterings = LetteringLib::letterSettled($this->getFinancialYear(), $cOperation->getColumn('hash'));

		$this->assertEquals(2, count($letterings), 'deux soldes, deux lettres : '.implode(', ', $letterings));
		$this->assertEquals(LetteringLib::increment($letterings[0]), $letterings[1], 'qui se suivent');

		$this->assertEquals(
			[$letterings[0].'@'.$this->getDate(2), $letterings[0].'@'.$this->getDate(2), $letterings[1].'@'.$this->getDate(4), $letterings[1].'@'.$this->getDate(4), '@'],
			$this->getLetterings($cOperation),
			'chaque solde porte sa lettre et sa date, la dette restée due n\'en porte pas'
		);

		$this->assertLetteringsAreSound();

	}

	/** La porte : la tenue de l'exercice décide, et en trésorerie rien ne se lettre. */
	public function testCashAccountingNeverLetters(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::ACCRUAL => 1, \financialYear\FinancialYear::CASH => 0] as $accountingType => $expected) {

			$this->setAccountingType($accountingType);

			[$eThirdParty] = $this->getThirdParties();

			$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 60.00, $eThirdParty, day: 1);
			$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 60.00, $eThirdParty, day: 2);

			$letterings = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]);

			$this->assertEquals($expected, count($letterings), 'tenue '.$accountingType.' : '.$expected.' lettre posée');

		}

	}

	/**
	 * Une pièce importée reste modifiable tant qu'elle n'est pas numérotée (`Operation::acceptWrite()`),
	 * et la modification sur place garde la ligne : sans délettrage, une créance passée de 100 à 250
	 * resterait lettrée avec un règlement de 100.
	 */
	public function testUpdatingAGroupInPlaceUnlettersIt(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([
			'montant changé' => ['amount' => 250.00, 'description' => 'TEST créance'],
			'libellé seul corrigé' => ['amount' => 100.00, 'description' => 'TEST créance corrigée'],
		] as $label => $values) {

			[$eOperationInvoice, $eOperationPayment] = $this->createLetteredPair();

			$input = $this->buildInput($eOperationInvoice);
			$input['amount'][0] = $values['amount'];
			$input['description'][0] = $values['description'];

			$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

			$this->assertTrue($cOperation->notEmpty(), $label.' : la modification est acceptée');

			$eOperationUpdated = OperationLib::getById($eOperationInvoice['id']);

			$this->assertTrue($eOperationUpdated->exists(), $label.' : la ligne a été réécrite sur place, pas recréée');
			$this->assertEquals($values['amount'], (float)$eOperationUpdated['amount'], $label.' : au montant saisi');
			$this->assertEquals(['@', '@'], $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment])), $label.' : la lettre tombe sur la ligne réécrite et sur le règlement qui la partageait');

			$this->assertLetteringsAreSound();

		}

	}

	private function getLastLog(string $event): \securing\Log {

		return \securing\Log::model()
			->select(['id', 'data', 'level'])
			->whereEvent($event)
			->sort(['id' => SORT_DESC])
			->get();

	}

		/** Une ligne retirée du formulaire est supprimée sur place : sa lettre tombe avec elle, chez ses voisines aussi. */
	public function testRemovingALetteredLineUnlettersItsGroup(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eOperationInvoice, $eOperationPayment] = $this->createLetteredPair(withSecondLine: TRUE);

		$eOperationKept = Operation::model()
			->select(Operation::getSelection())
			->whereHash($eOperationInvoice['hash'])
			->whereId('!=', $eOperationInvoice['id'])
			->get();

		$lettering = OperationLib::getById($eOperationPayment['id'])['lettering'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $this->buildInput($eOperationKept), 'update');

		$this->assertTrue($cOperation->notEmpty(), 'la modification est acceptée');
		$this->assertFalse(OperationLib::getById($eOperationInvoice['id'])->exists(), 'la ligne de tiers retirée du formulaire est supprimée');
		$this->assertTrue(OperationLib::getById($eOperationKept['id'])->exists(), 'l\'autre est gardée sur place');
		$this->assertEquals(['@'], $this->getLetterings(new \Collection([$eOperationPayment])), 'le règlement qui partageait sa lettre est délettré');

		$eLog = $this->getLastLog(\securing\LogSetting::EVENT_OPERATION_UNLETTER_AUTO);

		$this->assertEquals([$lettering], $eLog['data']['letterings'], 'le délettrage par effet de bord laisse la lettre au journal');
		$this->assertEquals(2, $eLog['data']['nOperation'], 'avec le nombre de lignes délettrées');

		$this->assertLetteringsAreSound();

	}

	/** La mise à jour groupée ne change pas le hash : seul un tiers qui change défait le solde constaté. */
	public function testBatchUpdateUnlettersOnThirdPartyOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[, $eThirdPartyOther] = $this->getThirdParties();

		[$eOperationInvoice, $eOperationPayment] = $this->createLetteredPair();
		$letterings = $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment]));

		OperationLib::updateByHash(new \Collection([$eOperationInvoice]), ['description'], ['description' => 'TEST libellé groupé']);

		$this->assertEquals('TEST libellé groupé', OperationLib::getById($eOperationInvoice['id'])['description'], 'le libellé groupé est écrit');
		$this->assertEquals($letterings, $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment])), 'un libellé ne touche pas au solde : la lettre reste');

		OperationLib::updateByHash(new \Collection([$eOperationInvoice]), ['thirdParty'], ['thirdParty' => $eThirdPartyOther['id']]);

		$this->assertEquals($eThirdPartyOther['id'], OperationLib::getById($eOperationInvoice['id'])['thirdParty']['id'], 'le tiers groupé est écrit');
		$this->assertEquals(['@', '@'], $this->getLetterings(new \Collection([$eOperationInvoice, $eOperationPayment])), 'la créance a changé de tiers : la lettre tombe des deux côtés');

		$this->assertLetteringsAreSound();

	}

	/** Les colonnes 14 et 15 du FEC de l'exercice, vides en dur jusqu'ici. */
	public function testFecCarriesLetterAndDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		[$eOperationInvoice, $eOperationPayment] = $this->createLetteredPair();
		$eOperationOpen = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 33.00, $eThirdParty, day: 5);

		$eOperationPartialInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 50.00, $eThirdParty, day: 6);
		$eOperationPartialPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 20.00, $eThirdParty, day: 7);

		$letteringsPartial = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationPartialInvoice['hash'], $eOperationPartialPayment['hash']]);

		$this->assertTrue(LetteringLib::isPartial(first($letteringsPartial)), 'le témoin : un groupe partiel est posé');

		$lettering = OperationLib::getById($eOperationInvoice['id'])['lettering'];

		$fecData = \financialYear\FecLib::generate($this->getFinancialYear());

		$headers = array_shift($fecData);
		$columnLettering = array_search('EcritureLet', $headers);
		$columnLetteredAt = array_search('DateLet', $headers);
		$columnDocument = array_search('PieceRef', $headers);

		$this->assertEquals([13, 14], [$columnLettering, $columnLetteredAt], 'EcritureLet et DateLet sont les colonnes 14 et 15 du fichier');

		$linesByDocument = [];
		foreach($fecData as $line) {
			$linesByDocument[$line[$columnDocument]] = [$line[$columnLettering], $line[$columnLetteredAt]];
		}

		$letteredAt = date('Ymd', strtotime($this->getDate(3)));

		$this->assertEquals([$lettering, $letteredAt], $linesByDocument[$eOperationInvoice['document']], 'la créance lettrée sort avec sa lettre et sa date au format AAAAMMJJ');
		$this->assertEquals([$lettering, $letteredAt], $linesByDocument[$eOperationPayment['document']], 'son règlement aussi');
		$this->assertEquals(['', ''], $linesByDocument[$eOperationOpen['document']], 'une créance ouverte sort avec les deux colonnes vides');
		$this->assertEquals(['', ''], $linesByDocument[$eOperationPartialInvoice['document']], 'une créance d\'un groupe partiel aussi : la norme ne connaît pas de lettre sans date');
		$this->assertEquals(['', ''], $linesByDocument[$eOperationPartialPayment['document']], 'son règlement de même');

		$unpaired = array_filter($fecData, fn($line) => ($line[$columnLettering] === '') !== ($line[$columnLetteredAt] === ''));

		$this->assertEquals(0, count($unpaired), 'aucune ligne du fichier ne porte une lettre sans date ni une date sans lettre, ce que FecCheck refuse');

	}

	private function requireDecor(): bool {

		if(
			$this->requireAccount(self::ACCOUNT_CUSTOMER) === FALSE or
			$this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE or
			$this->requireAccount(self::ACCOUNT_PRODUCT) === FALSE or
			$this->assertEquals(2, count($this->getThirdParties()), 'deux tiers sont posés') === FALSE
		) {
			return FALSE;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return $this->assertTrue($this->getFinancialYear()->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur l\'exercice du décor');

	}

	/**
	 * La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que la
	 * porte lit. En tableau, l'élément portant un id que `getUpdateCondition()` ajouterait à la
	 * condition ; l'élément du décor est mis à jour lui aussi, `letterSettled()` le recevant tel quel.
	 */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** @return \thirdParty\ThirdParty[] */
	private function getThirdParties(): array {

		return $this->once('thirdParties', fn() => [
			HistoryFixtureTest::thirdParty('Premier tiers du décor'),
			HistoryFixtureTest::thirdParty('Second tiers du décor'),
		]);

	}

	private function getDate(int $day): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' + '.($day - 1).' day'));

	}

	/** Une ligne seule dans son groupe d'écritures, telle qu'une pièce importée la pose sur un compte de tiers. */
	private function createLine(string $accountNumber, string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, int $day): Operation {

		$document = 'TEST-LET-'.uniqid();

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty['id'],
			'date' => $this->getDate($day),
			'paymentDate' => NULL,
			'description' => 'TEST lettrage',
			'document' => $document,
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

		return OperationLib::getById($eOperation['id']);

	}

	/**
	 * Une créance de 100 saisie par le formulaire, donc modifiable sur place, lettrée avec son règlement
	 * du troisième jour. Avec une seconde ligne, le groupe de la créance porte aussi son produit.
	 *
	 * @return Operation[]
	 */
	private function createLetteredPair(bool $withSecondLine = FALSE): array {

		[$eThirdParty] = $this->getThirdParties();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$document = 'TEST-LET-'.uniqid();

		$input = [
			'financialYear' => $this->getFinancialYear()['id'],
			'date' => [0 => $this->getDate(1)],
			'accountNumber' => [0 => self::ACCOUNT_CUSTOMER],
			'accountLabel' => [0 => self::LABEL_CUSTOMER],
			'description' => [0 => 'TEST créance'],
			'document' => [0 => $document],
			'thirdParty' => [0 => $eThirdParty['id']],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		];

		if($withSecondLine) {

			foreach([
				'date' => $this->getDate(1), 'accountNumber' => self::ACCOUNT_PRODUCT, 'accountLabel' => self::LABEL_PRODUCT,
				'description' => 'TEST produit', 'document' => $document, 'thirdParty' => $eThirdParty['id'],
				'type' => Operation::CREDIT, 'amount' => 100.00, 'vatRate' => 0.0, 'vatValue' => 0.0,
			] as $property => $value) {
				$input[$property][1] = $value;
			}

		}

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de la créance a échoué');
		}

		$eOperationInvoice = OperationLib::getById($cOperation->first()['id']);
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdParty, day: 3);

		$letterings = LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']]);

		if(count($letterings) !== 1) {
			throw new \Exception('Le décor n\'a pas pu lettrer la créance et son règlement');
		}

		return [$eOperationInvoice, $eOperationPayment];

	}

	/** Le POST du formulaire de modification pour une ligne du groupe, et elle seule. */
	private function buildInput(Operation $eOperation): array {

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		return [
			'hash' => $eOperation['hash'],
			'financialYear' => $eOperation['financialYear']['id'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => $eOperation['accountNumber']],
			'accountLabel' => [0 => $eOperation['accountLabel']],
			'description' => [0 => $eOperation['description']],
			'document' => [0 => $eOperation['document']],
			'thirdParty' => [0 => $eOperation['thirdParty']['id']],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => (float)$eOperation['amount']],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		];

	}

	/**
	 * La lettre et sa date de chaque ligne, relues en base, dans l'ordre reçu : « AA@2026-01-03 », et
	 * « @ » pour une ligne sans lettre ni date.
	 *
	 * @return string[]
	 */
	private function getLetterings(\Collection $cOperation): array {

		$letterings = [];

		foreach($cOperation as $eOperation) {

			$eOperationRead = Operation::model()
				->select(['id', 'lettering', 'letteredAt'])
				->whereId($eOperation['id'])
				->get();

			$letterings[] = $eOperationRead['lettering'].'@'.$eOperationRead['letteredAt'];

		}

		return $letterings;

	}

	/**
	 * L'invariant du lettrage, relu sur tout l'exercice et non sur les seules lignes du cas : une
	 * lettre en majuscules porte sa date, une lettre en minuscules n'en porte pas, aucune date sans
	 * lettre ; chaque lettre sur un compte et un tiers, et une lettre soldée sur un solde nul.
	 */
	private function assertLetteringsAreSound(): void {

		$eFinancialYear = $this->getFinancialYear();

		$unpaired = Operation::model()
			->whereFinancialYear($eFinancialYear)
			->where('IF(lettering IS NULL, letteredAt IS NOT NULL, (lettering = UPPER(lettering)) != (letteredAt IS NOT NULL))')
			->count();

		$this->assertEquals(0, $unpaired, 'aucune ligne de l\'exercice ne porte une lettre soldée sans sa date, une lettre partielle avec une date, ni une date sans lettre');

		$cOperation = Operation::model()
			->select([
				'lettering',
				'accounts' => new \Sql('COUNT(DISTINCT accountLabel)', 'int'),
				'thirdParties' => new \Sql('COUNT(DISTINCT IFNULL(thirdParty, 0))', 'int'),
				'dates' => new \Sql('COUNT(DISTINCT letteredAt)', 'int'),
				'balance' => new \Sql('ROUND(SUM(IF(type = "debit", amount, -amount)), 2)', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereLettering('!=', NULL)
			->group('lettering')
			->getCollection();

		$unsound = [];

		foreach($cOperation as $eOperation) {

			$isSettled = (LetteringLib::isPartial($eOperation['lettering']) === FALSE);

			if($eOperation['accounts'] !== 1 or $eOperation['thirdParties'] !== 1 or $eOperation['dates'] !== ($isSettled ? 1 : 0) or ($isSettled and $eOperation['balance'] !== 0.0)) {
				$unsound[] = $eOperation['lettering'].' ('.$eOperation['accounts'].' comptes, '.$eOperation['thirdParties'].' tiers, '.$eOperation['dates'].' dates, solde '.$eOperation['balance'].')';
			}

		}

		$this->assertEquals([], $unsound, 'chaque lettre de l\'exercice tient sur un compte et un tiers, une lettre soldée sur une date et un solde nul : '.implode(' · ', $unsound));

	}

}
?>
