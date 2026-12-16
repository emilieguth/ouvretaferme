<?php
namespace bank;

/**
 * Le relevé bancaire PDF, du dépôt aux opérations : la lecture est simulée par sa sortie (`$read` de
 * `StatementReadLib::treatByTask()`), tout le reste est celui du produit. Les cas limites cités (CL-nn)
 * sont ceux de la spécification du chantier import-bank-pdf.
 *
 * Lancement : dev/test package=bank file=StatementRead
 */
class StatementReadTest extends StatementReadFixtureTest {

	public function testDepositWaitsForReading(): void {

		$eImport = $this->deposit();

		$this->assertTrue($eImport->notEmpty(), 'le relevé est déposé');
		$this->assertEquals(Import::PROCESSING, $eImport['status'], 'il attend sa lecture');
		$this->assertEquals(Import::PDF, $eImport['source'], 'il porte sa source');
		$this->assertEquals(NULL, $eImport['startDate'], 'il ne couvre encore aucun jour');
		$this->assertEquals($this->pdfDeposited, ImportLib::getStatementContent($eImport), 'le PDF se relit tel qu\'il a été déposé');

	}

	public function testPhotoIsRefusedAtDeposit(): void {

		$filepath = tempnam(sys_get_temp_dir(), 'png');
		file_put_contents($filepath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

		$fw = new \FailWatch();

		$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $filepath, 'photo.png');

		unlink($filepath);

		$this->assertTrue($eImport->empty(), 'une photo ne crée pas d\'import (R-05)');
		$this->assertTrue($fw->has('Import::pdfFormat'), 'et le dit');

	}

	/** CL-06, CL-11 : deux lignes identiques le même jour, un solde de début débiteur. */
	public function testStatementIsImported(): void {

		[$from, $to] = $this->getPeriod();
		$day = $this->getDay(3);

		$eImport = $this->read($this->getReading(-50.0, 26.0, [
			$this->movement($day, NULL, "PRLV SEPA ASSURANCE\nREF 123", 12.0, NULL),
			$this->movement($day, NULL, "PRLV SEPA ASSURANCE\nREF 123", 12.0, NULL),
			$this->movement($this->getDay(5), $this->getDay(6), 'VIR RECU CLIENT', NULL, 100.0),
		]));

		$this->assertEquals(Import::FULL, $eImport['status'], 'le relevé contrôlé est importé en entier');
		$this->assertEquals($from.' 00:00:00', $eImport['startDate'], 'il couvre sa période, du premier jour');
		$this->assertEquals($to.' 23:59:59', $eImport['endDate'], 'au dernier');

		$cCashflow = $this->getCashflows($eImport);

		$this->assertEquals(3, $cCashflow->count(), 'les deux lignes identiques font deux opérations');
		$this->assertEquals(
			[$this->getFitid($eImport, $day, 1), $this->getFitid($eImport, $day, 2), $this->getFitid($eImport, $this->getDay(5), 1)],
			$cCashflow->getColumn('fitid'),
			'distinguées par leur rang dans la journée'
		);

		$eCashflowCredit = $cCashflow->find(fn(Cashflow $eCashflow) => $eCashflow['type'] === Cashflow::CREDIT)->first();

		$this->assertEquals($this->getDay(6), $eCashflowCredit['date'], 'la date est la date de valeur (R-09)');
		$this->assertEquals($this->getDay(5), $eCashflowCredit['bookingDate'], 'la date de comptabilisation est la date d\'opération');
		$this->assertEquals(100.0, (float)$eCashflowCredit['amount'], 'un crédit est positif');

		$eCashflowDebit = $cCashflow->find(fn(Cashflow $eCashflow) => $eCashflow['type'] === Cashflow::DEBIT)->first();

		$this->assertEquals(-12.0, (float)$eCashflowDebit['amount'], 'un débit est négatif');
		$this->assertEquals('PRLV SEPA ASSURANCE', $eCashflowDebit['name'], 'le nom est la première ligne du libellé (R-19)');
		$this->assertEquals('PRLV SEPA ASSURANCE REF 123', $eCashflowDebit['memo'], 'le mémo, le libellé entier');

	}

	/** CL-01 */
	public function testEmptyStatementCoversItsPeriod(): void {

		$eImport = $this->read($this->getReading(80.0, 80.0, []));

		$this->assertEquals(Import::NONE, $eImport['status'], 'rien de neuf');
		$this->assertTrue($eImport['startDate'] !== NULL, 'mais la période est couverte');

	}

	/** CL-13 : le contrôle est au centime, et le refus le dit en chiffres (R-13). */
	public function testCentGapIsRefused(): void {

		$eImport = $this->read($this->getReading(100.0, 87.99, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]));

		$this->assertEquals(Import::REFUSED, $eImport['status'], 'un centime d\'écart refuse le relevé');
		$this->assertEquals(Import::BALANCE, $eImport['refusal'], 'sur les soldes');
		$this->assertEquals(-1, $eImport['result']['gap'], 'l\'écart est d\'un centime');
		$this->assertEquals(10000, $eImport['result']['opening'], 'avec le solde de début lu');
		$this->assertEquals($this->getPeriod(), [$eImport['result']['from'], $eImport['result']['to']], 'et la période du relevé, où la chronologie le range (R2)');
		$this->assertEquals(NULL, $eImport['startDate'], 'un refus ne couvre aucun jour');
		$this->assertEquals(0, $this->getCashflows($eImport)->count(), 'et n\'importe rien');

	}

	/** CL-14 */
	public function testDebitReadAsCreditIsRefused(): void {

		$check = StatementReadLib::check($this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', NULL, 12.0),
		]), $this->getBankAccount());

		$this->assertEquals(Import::BALANCE, $check['refusal'], 'un débit lu en crédit fait échouer les soldes');
		$this->assertEquals(-2400, $check['details']['gap'], 'd\'un écart de deux fois le montant');

	}

	/** CL-15 */
	public function testCompensatedTotalsAreRefused(): void {

		$reading = $this->getReading(100.0, 100.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(3), NULL, 'REMISE CHEQUE', NULL, 12.0),
		]);
		$reading['releves'][0]['total_debits'] = 24.0;
		$reading['releves'][0]['total_credits'] = 24.0;

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(Import::TOTALS, $check['refusal'], 'les soldes passent, les totaux imprimés refusent');
		$this->assertEquals($this->getPeriod(), [$check['details']['from'], $check['details']['to']], 'le refus porte la période du relevé (R2)');

	}

	/** R-10c */
	public function testMovementInWrongColumnIsFlippedByPrintedTotals(): void {

		$reading = $this->getReading(100.0, 74.5, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(3), NULL, 'PRLV ASSURANCE', NULL, 20.0),
			$this->movement($this->getDay(4), NULL, 'REMISE CHEQUE', NULL, 6.5),
		]);
		$reading['releves'][0]['total_debits'] = 32.0;
		$reading['releves'][0]['total_credits'] = 6.5;

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(NULL, $check['refusal'], 'un débit lu en crédit, que le solde et les deux totaux désignent, est remis en débit');
		$this->assertEquals([-1200, -2000, 650], array_column($check['statements'][0]['movements'], 'amount'), 'seul le mouvement désigné change de colonne');

		$reading['releves'][0]['total_debits'] = NULL;
		$reading['releves'][0]['total_credits'] = NULL;

		$this->assertEquals(Import::BALANCE, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'sans totaux imprimés, le solde seul ne désigne pas le mouvement');

	}

	/** R-10c : un crédit lu en débit, au centime près, revient en crédit. */
	public function testCreditReadAsDebitIsFlipped(): void {

		$reading = $this->getReading(100.0, 108.37, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(3), NULL, 'VIR CLIENT', 20.37, NULL),
		]);
		$reading['releves'][0]['total_debits'] = 12.0;
		$reading['releves'][0]['total_credits'] = 20.37;

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(NULL, $check['refusal'], 'le crédit lu en débit est remis en crédit');
		$this->assertEquals([-1200, 2037], array_column($check['statements'][0]['movements'], 'amount'), 'au centime');

		$reading['releves'][0]['solde_fin'] = 108.38;

		$this->assertEquals(Import::BALANCE, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'des totaux qui ne s\'accordent pas aux soldes ne désignent rien');

	}

	/** R-10c */
	public function testAmbiguousFlipIsRefused(): void {

		$reading = $this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(3), NULL, 'CB EPICERIE', NULL, 20.0),
			$this->movement($this->getDay(4), NULL, 'VIR CLIENT', NULL, 20.0),
		]);
		$reading['releves'][0]['total_debits'] = 32.0;
		$reading['releves'][0]['total_credits'] = 20.0;

		$this->assertEquals(Import::BALANCE, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'deux mouvements qui conviennent ne disent pas lequel a été mal lu');

		$reading = $this->getReading(100.0, 74.5, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', NULL, 12.0),
			$this->movement($this->getDay(3), NULL, 'PRLV ASSURANCE', NULL, 20.0),
			$this->movement($this->getDay(4), NULL, 'REMISE CHEQUE', NULL, 6.5),
		]);
		$reading['releves'][0]['total_debits'] = 32.0;
		$reading['releves'][0]['total_credits'] = 6.5;

		$this->assertEquals(Import::BALANCE, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'deux mouvements mal lus ne se corrigent pas');

	}

	/** CL-18 */
	public function testMisreadYearIsRefused(): void {

		$reading = $this->getReading(100.0, 88.0, [
			$this->movement(date('Y-m-d', strtotime($this->getDay(2).' - 1 year')), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]);

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'une année mal lue sort de la période (R-12)');

	}

	/** CL-17, CL-22 : dates sans année, période à cheval sur deux années, valeur hors période. */
	public function testDatesWithoutYear(): void {

		$reading = [
			'releve' => TRUE,
			'carte' => FALSE,
			'devise' => 'EUR',
			'comptes' => [],
			'releves' => [[
				'iban' => NULL,
				'debut' => '2025-12-15',
				'fin' => '2026-01-14',
				'solde_debut' => 100.0,
				'solde_fin' => 70.0,
				'total_debits' => NULL,
				'total_credits' => NULL,
				'mouvements' => [
					$this->movement('31/12', '02/01', 'CB LIBRAIRIE', 10.0, NULL),
					$this->movement('05/01', NULL, 'CB PHARMACIE', 20.0, NULL),
				],
			]],
		];

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(NULL, $check['refusal'], 'le relevé se contrôle');
		$this->assertEquals('2025-12-31', $check['statements'][0]['movements'][0]['operation'], 'décembre prend l\'année du début');
		$this->assertEquals('2026-01-02', $check['statements'][0]['movements'][0]['value'], 'la valeur du 02/01 passe à l\'année suivante');
		$this->assertEquals('2026-01-05', $check['statements'][0]['movements'][1]['operation'], 'janvier prend l\'année de la fin');

	}

	/** Dates imprimées avec leur année et rendues telles quelles en JJ/MM/AAAA. */
	public function testDatesWithYearAsPrinted(): void {

		$reading = $this->getReadingBetween('2026-03-02', '2026-03-31', 100.0, [
			$this->movement('02/03/2026', '04/03/2026', 'CB LIBRAIRIE', 10.0, NULL),
			$this->movement('31.03.2026', '01.04.2026', 'CB PHARMACIE', 20.0, NULL),
		]);

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(NULL, $check['refusal'], 'le relevé se contrôle');
		$this->assertEquals('2026-03-02', $check['statements'][0]['movements'][0]['operation'], 'la date d\'opération en JJ/MM/AAAA se lit');
		$this->assertEquals('2026-03-04', $check['statements'][0]['movements'][0]['value'], 'la date de valeur en JJ/MM/AAAA se lit');
		$this->assertEquals('2026-03-31', $check['statements'][0]['movements'][1]['operation'], 'la date d\'opération en JJ.MM.AAAA se lit');
		$this->assertEquals('2026-04-01', $check['statements'][0]['movements'][1]['value'], 'la date de valeur en JJ.MM.AAAA sort de la période sans être refusée');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '02-03-2026';
		$reading['releves'][0]['mouvements'][0]['date_valeur'] = '04-03-2026';

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals('2026-03-02', $check['statements'][0]['movements'][0]['operation'], 'la date d\'opération en JJ-MM-AAAA se lit');
		$this->assertEquals('2026-03-04', $check['statements'][0]['movements'][0]['value'], 'la date de valeur en JJ-MM-AAAA se lit');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '02/03.2026';

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'deux séparateurs différents ne font pas une date');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '02/04/2026';

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'une date d\'opération avec année hors de la période est refusée, comme en AAAA-MM-JJ (R-12)');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '31/02/2026';

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'un 31 février est refusé');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '02/03/2026';
		$reading['releves'][0]['mouvements'][0]['date_valeur'] = '31/02/2026';

		$this->assertEquals(NULL, StatementReadLib::check($reading, $this->getBankAccount())['statements'][0]['movements'][0]['value'], 'une date de valeur impossible ne se lit pas');

	}

	/** Dates imprimées avec l'année sur deux chiffres (05.01.26), rendues telles quelles par la lecture. */
	public function testDatesWithShortYearAsPrinted(): void {

		$reading = $this->getReadingBetween('2025-12-31', '2026-01-31', 100.0, [
			$this->movement('05.01.26', '05.01.26', 'CB LIBRAIRIE', 10.0, NULL),
			$this->movement('14/01/26', '01/01/26', 'CB PHARMACIE', 20.0, NULL),
			$this->movement('31-12-25', '02-01-26', 'CB BOULANGERIE', 5.0, NULL),
		]);

		$check = StatementReadLib::check($reading, $this->getBankAccount());

		$this->assertEquals(NULL, $check['refusal'], 'le relevé se contrôle');
		$this->assertEquals('2026-01-05', $check['statements'][0]['movements'][0]['operation'], 'la date d\'opération en JJ.MM.AA se lit');
		$this->assertEquals('2026-01-05', $check['statements'][0]['movements'][0]['value'], 'la date de valeur en JJ.MM.AA se lit');
		$this->assertEquals('2026-01-14', $check['statements'][0]['movements'][1]['operation'], 'la date d\'opération en JJ/MM/AA se lit');
		$this->assertEquals('2026-01-01', $check['statements'][0]['movements'][1]['value'], 'la date de valeur en JJ/MM/AA se lit');
		$this->assertEquals('2025-12-31', $check['statements'][0]['movements'][2]['operation'], 'la date d\'opération en JJ-MM-AA se lit, sur l\'année du début');
		$this->assertEquals('2026-01-02', $check['statements'][0]['movements'][2]['value'], 'la date de valeur en JJ-MM-AA se lit');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '05.02.26';

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'une date d\'opération en JJ.MM.AA hors de la période est refusée (R-12)');

		$reading['releves'][0]['mouvements'][0]['date_operation'] = '05/01.26';

		$this->assertEquals(Import::PERIOD, StatementReadLib::check($reading, $this->getBankAccount())['refusal'], 'deux séparateurs différents ne font pas une date');

	}

	/** CL-39, R-15, devise, document qui n'est pas un relevé. */
	public function testRefusals(): void {

		$eBankAccount = $this->getBankAccount();
		$eBankAccount['iban'] = self::IBAN;

		$reading = $this->getReading(100.0, 100.0, []);
		$reading['releves'][0]['iban'] = 'FR76 1010 7001 0112 3456 7890 129';

		$check = StatementReadLib::check($reading, $eBankAccount);

		$this->assertEquals(Import::ACCOUNT, $check['refusal'], 'un autre IBAN refuse le relevé');
		$this->assertEquals(['ibanStart' => 'FR76', 'ibanEnd' => '0129'], $check['details'], 'et n\'en garde que de quoi le reconnaître');

		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 143';

		$this->assertEquals(NULL, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'le même IBAN, espaces compris, passe');

		$reading['comptes'] = [self::IBAN, self::IBAN_OTHER];

		$this->assertEquals(Import::SEVERAL_ACCOUNTS, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'deux comptes refusent le fichier');

		$reading['comptes'] = ['12345678901 43'];

		$this->assertEquals(NULL, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'le numéro de compte que porte l\'IBAN lu est le même compte');

		$reading['comptes'] = [];
		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 144';

		$this->assertEquals(NULL, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'un IBAN à clé fausse est mal lu, le relevé va au compte choisi (R-14)');

		$reading['comptes'] = ['FR76 3000 4000 0312 3456 7890 144', self::IBAN];
		$reading['releves'][0]['iban'] = self::IBAN;

		$this->assertEquals(NULL, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'un IBAN mal lu à côté du bon ne fait pas deux comptes');

		$reading['comptes'] = ['FR76 3000 4000 0312 3456 7890 154', self::IBAN];

		$this->assertEquals(NULL, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'à deux caractères du bon, c\'est encore une lecture fautive (CL-95)');

		$reading['comptes'] = ['FR76 1010 7001 0112 3456 7890 128', self::IBAN];

		$this->assertEquals(Import::SEVERAL_ACCOUNTS, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'un IBAN mal lu loin du bon est un second compte (CL-94)');

		$reading = $this->getReading(100.0, 100.0, []);
		$reading['devise'] = 'CHF';

		$this->assertEquals(Import::CURRENCY, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'un relevé en francs suisses est refusé');

		$reading['devise'] = NULL;
		$reading['releve'] = FALSE;

		$this->assertEquals(Import::NOT_STATEMENT, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'une facture n\'est pas un relevé');

	}

	/** R-04, CL-32, CL-33 : ce que Ghostscript compte ou n'ouvre pas est refusé au dépôt, avant la lecture. */
	public function testDepositRefusals(): void {

		$refusals = [
			'Import::pdfPages' => self::getPdf(\bank\BankSetting::IMPORT_PDF_PAGES_MAX + 1),
			'Import::pdfLocked' => self::getPdf(locked: TRUE),
			'Import::pdfUnreadable' => substr(self::getPdf(), 0, 60),
		];

		foreach($refusals as $fail => $content) {

			$filepath = tempnam(sys_get_temp_dir(), 'pdf');
			file_put_contents($filepath, $content);

			$fw = new \FailWatch();

			$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $filepath, 'releve.pdf');

			unlink($filepath);

			$this->assertTrue($eImport->empty() and $fw->has($fail), 'refusé au dépôt par '.$fail.', lu : '.json_encode($fw->get()));

		}

		$this->assertEquals(\bank\BankSetting::IMPORT_PDF_PAGES_MAX, ImportLib::countPages($this->writePdf(self::getPdf(\bank\BankSetting::IMPORT_PDF_PAGES_MAX))), 'le plafond lui-même passe');

	}

	/** Un relevé accepté donne au compte qui n'en a pas l'IBAN qu'il imprime ; un refus ne lui donne rien. */
	public function testStatementGivesItsIbanToTheAccount(): void {

		$getIban = fn(BankAccount $eBankAccount) => BankAccount::model()->whereId($eBankAccount)->getValue('iban');

		$eBankAccountRefused = self::createBankAccount();

		$reading = $this->getReadingRefused();
		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 143';

		$this->treat($this->deposit($eBankAccountRefused), fn() => $reading);

		$this->assertEquals(NULL, $getIban($eBankAccountRefused), 'un relevé refusé ne donne pas son IBAN');

		$eBankAccount = self::createBankAccount();

		$reading = $this->getReadingAccepted();
		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 144';

		$this->treat($this->deposit($eBankAccount), fn() => $reading);

		$this->assertEquals(NULL, $getIban($eBankAccount), 'un IBAN à clé fausse est mal lu et ne se pose pas');

		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 143';

		$this->treat($this->deposit($eBankAccount), fn() => $reading);

		$this->assertEquals(self::IBAN, $getIban($eBankAccount), 'un relevé accepté donne son IBAN, sans espace');

		// Les deux écritures du décor qui suivent passent sans build() ni BankAccountLib : seule la connexion à la banque
		// écrit son IBAN, et l'IBAN du compte ne s'efface pas à la fiche, ce que le décor défait pour repartir d'un
		// compte connecté qui n'en a pas
		BankAccount::model()->update($eBankAccount, ['iban' => NULL, 'enableBankingIban' => self::IBAN_OTHER]);

		$reading = $this->getReadingAccepted('CB AUTRE');
		$reading['releves'][0]['iban'] = self::IBAN;

		$eImport = $this->deposit($eBankAccount);
		$this->treat($eImport, fn() => $reading);

		$this->assertEquals(Import::ACCOUNT, ImportLib::getById($eImport['id'])['refusal'], 'l\'IBAN de la connexion refuse celui d\'un autre compte (R-14)');
		$this->assertEquals(NULL, $getIban($eBankAccount), 'qui ne se pose pas');

		BankAccount::model()->update($eBankAccount, ['enableBankingIban' => self::IBAN]);

		$this->treat($this->deposit($eBankAccount), fn() => $reading);

		$this->assertEquals(self::IBAN, $getIban($eBankAccount), 'celui de la connexion, lu sur le relevé, se pose');

		$eBankAccountSecond = self::createBankAccount();

		$this->treat($this->deposit($eBankAccountSecond), fn() => $reading);

		$this->assertEquals(NULL, $getIban($eBankAccountSecond), 'un IBAN qu\'un autre compte actif porte ne se pose pas une seconde fois');

	}

	/** Un fichier déjà importé sur le compte ne se relit pas, sauf après un refus ; un autre compte le reçoit. */
	public function testSameFileIsRefusedAtDeposit(): void {

		$pdf = self::getPdf();

		$eImportFirst = $this->deposit(pdf: $pdf);
		$fileHash = $eImportFirst['fileHash'];

		$this->assertEquals(sha1($this->pdfDeposited), $fileHash, 'le relevé déposé porte l\'empreinte de son contenu');

		$fw = new \FailWatch();

		$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $this->writePdf($this->pdfDeposited), 'releve-bis.pdf');

		$this->assertTrue($eImport->empty() and $fw->has('Import::pdfImported'), 'le même fichier est refusé au dépôt pendant sa lecture, lu : '.json_encode($fw->get()));

		foreach([Import::FULL, Import::PARTIAL, Import::NONE] as $status) {

			// Sans build() : `status` n'a pas de saisie, seule la lecture l'écrit
			Import::model()->update($eImportFirst, ['status' => $status]);

			$fw = new \FailWatch();

			$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $this->writePdf($this->pdfDeposited), 'releve-bis.pdf');

			$this->assertTrue($eImport->empty() and $fw->has('Import::pdfImported'), 'le même fichier est refusé au dépôt une fois lu '.$status);

		}

		$eImportOther = ImportLib::importStatement($this->eStructure, self::createBankAccount(), $this->writePdf($this->pdfDeposited), 'releve.pdf');

		$this->assertTrue($eImportOther->notEmpty(), 'un autre compte reçoit le même fichier');
		$this->hashes[] = $eImportOther['hash'];

		foreach([Import::REFUSED, Import::ERROR] as $status) {

			// Sans build() : `status` n'a pas de saisie, seule la lecture l'écrit
			Import::model()->update($eImportFirst, ['status' => $status]);

			$fw = new \FailWatch();

			$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $this->writePdf($this->pdfDeposited), 'releve.pdf');

			$this->assertTrue($eImport->notEmpty() and $fw->ok(), 'un relevé '.$status.' se redépose');
			$this->hashes[] = $eImport['hash'];

			// Sans Lib : le redépôt ne sert qu'à prouver l'acceptation, le cas suivant repart du seul premier dépôt
			Import::model()->delete($eImport);

		}

	}

	/** Le chemin entre dans une chaîne PostScript : un chemin qui porte une parenthèse ne se compte pas. */
	public function testPagesOfPathOutsideAlphabet(): void {

		$filepath = $this->writePdf(self::getPdf(2));
		$filepathOutside = $filepath.'(1)';

		copy($filepath, $filepathOutside);
		$this->filepaths[] = $filepathOutside;

		$this->assertEquals(2, ImportLib::countPages($filepath), 'le témoin se compte');
		$this->assertEquals(NULL, ImportLib::countPages($filepathOutside), 'le même PDF sous un chemin hors de l\'alphabet ne se compte pas');

	}

	/** CL-24, R-16 : sur les jours couverts par un OFX, un mouvement dont l'OFX porte l'équivalent est écarté et compté. */
	public function testDaysCoveredByOfxAreSkipped(): void {

		$eImportOfx = $this->importOfx($this->getDay(20), $this->getPeriod()[1], 'CB OFX', -10.0);

		$eImport = $this->read($this->getReading(100.0, 78.0, [
			$this->movement($this->getDay(5), NULL, 'CB AVANT', 12.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB COUVERT', 10.0, NULL),
		]));

		$this->assertEquals(Import::PARTIAL, $eImport['status'], 'en partie importé');
		$this->assertEquals(1, count($eImport['result']['imported']), 'le jour libre entre');
		$this->assertEquals(1, $eImport['result']['covered'], 'le jour couvert est compté');
		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(20), 'to' => $this->getDay(20)]]), $this->sortKeys($eImport['result']['coveredBy']), 'avec l\'import qui le couvre et les jours écartés (R-23)');
		$this->assertEquals([], $eImport['result']['frontier'], 'le 5 ne borde aucun import');
		$this->assertFalse($eImport->hasPending(), 'et rien n\'attend');
		$this->assertEquals([], ImportLib::getById($eImportOfx['id'])->getPendingByImport(), 'l\'OFX qui couvre ces jours n\'a rien à trancher');

	}

	/**
	 * Un prélèvement que le relevé inscrit le 20 avec une valeur au 10, et que l'OFX date du 20, est le même
	 * mouvement : il est écarté, sans attendre qu'on l'importe une seconde fois.
	 */
	public function testCoveredMovementWithEarlierValueDateIsSkipped(): void {

		$eImportOfx = $this->importOfx($this->getDay(20), $this->getPeriod()[1], 'PRLV OFX', -10.0);

		$eImport = $this->read($this->getReading(100.0, 78.0, [
			$this->movement($this->getDay(5), NULL, 'CB AVANT', 12.0, NULL),
			$this->movement($this->getDay(20), $this->getDay(10), 'PRLV COUVERT', 10.0, NULL),
		]));

		$this->assertFalse($eImport->hasPending(), 'rien n\'attend');
		$this->assertEquals(1, $eImport['result']['covered'], 'le prélèvement est écarté');
		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(20), 'to' => $this->getDay(20)]]), $this->sortKeys($eImport['result']['coveredBy']), 'avec l\'OFX qui couvre son jour');
		$this->assertEquals(1, $this->getCashflows($eImport)->count(), 'seul le jour libre devient une opération');

	}

	/** R-16d : sans équivalent, le mouvement d'un jour couvert attend, et il n'est pas une opération. */
	public function testCoveredMovementWithoutEquivalentWaits(): void {

		[$eImportOfx, $eImport, $fitid] = $this->readPending();

		$this->assertEquals(Import::PARTIAL, $eImport['status'], 'le relevé est partiel');
		$this->assertEquals(1, count($eImport['result']['imported']), 'le jour libre entre');
		$this->assertEquals(0, $eImport['result']['covered'], 'rien n\'est écarté');
		$this->assertEquals([$fitid], array_keys($eImport->getPending()), 'le mouvement du 20 attend');
		$this->assertEquals([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(20), 'to' => $this->getDay(20)]], $eImport->getPendingByImport(), 'avec l\'import qui couvre son jour');
		$this->assertEquals(1, $this->getCashflows($eImport)->count(), 'il n\'est pas une opération');
		$this->assertEquals(1, ImportLib::countPending($this->getBankAccount()), 'et la page des opérations le compte (R-16f)');

	}

	/** R-16d : importé, le mouvement en attente devient une opération du relevé. */
	public function testPendingMovementIsImported(): void {

		[, $eImport, $fitid] = $this->readPending();

		$matched = StatementReadLib::importPending($eImport, $this->eStructure, [$fitid]);

		$eImport = ImportLib::getById($eImport['id']);
		$cCashflow = $this->getCashflows($eImport);

		$this->assertEquals([], $matched, 'rien n\'est apparu entre-temps');
		$this->assertFalse($eImport->hasPending(), 'plus rien n\'attend');
		$this->assertEquals(Import::FULL, $eImport['status'], 'le relevé est total');
		$this->assertEquals(2, $cCashflow->count(), 'le mouvement est une opération');
		$this->assertEquals([-12.0, -10.0], $cCashflow->getColumn('amount'), 'à son rang dans le relevé');
		$this->assertEquals(0, ImportLib::countPending($this->getBankAccount()), 'la page des opérations ne le compte plus');

	}

	/** R-16d : ignoré, le mouvement en attente est compté avec les mouvements écartés. */
	public function testPendingMovementIsIgnored(): void {

		[$eImportOfx, $eImport, $fitid] = $this->readPending();

		StatementReadLib::ignorePending($eImport, [$fitid]);

		$eImport = ImportLib::getById($eImport['id']);

		$this->assertFalse($eImport->hasPending(), 'plus rien n\'attend');
		$this->assertEquals(Import::PARTIAL, $eImport['status'], 'le relevé reste partiel');
		$this->assertEquals(1, $eImport['result']['covered'], 'le mouvement est compté');
		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(20), 'to' => $this->getDay(20)]]), $this->sortKeys($eImport['result']['coveredBy']), 'avec l\'import qui couvre son jour');
		$this->assertEquals(1, $this->getCashflows($eImport)->count(), 'sans devenir une opération');

	}

	/** CL-89 : une opération équivalente apparue entre la lecture et le geste écarte le mouvement à l'import. */
	public function testPendingMovementWithNewEquivalentIsIgnored(): void {

		[$eImportOfx, $eImport, $fitid] = $this->readPending();

		$this->insertCashflow($eImportOfx, 'equivalent-'.uniqid(), $this->getDay(21), -10.0);

		$matched = StatementReadLib::importPending($eImport, $this->eStructure, [$fitid]);

		$eImport = ImportLib::getById($eImport['id']);

		$this->assertEquals([$fitid], array_keys($matched), 'le geste dit qu\'il l\'a écarté');
		$this->assertFalse($eImport->hasPending(), 'plus rien n\'attend');
		$this->assertEquals(1, $eImport['result']['covered'], 'il est compté avec les écartés');
		$this->assertEquals(1, $this->getCashflows($eImport)->count(), 'sans devenir une opération');

	}

	/** CL-89 : dans le panneau, la ligne écartée au geste garde son rang parmi celles qui attendent encore. */
	public function testMatchedMovementKeepsItsRank(): void {

		$eImportOfx = $this->importOfx($this->getDay(20), $this->getDay(25), 'CB OFX', -5.0);

		$eImport = $this->read($this->getReading(100.0, 71.0, [
			$this->movement($this->getDay(5), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB COUVERT', 10.0, NULL),
			$this->movement($this->getDay(22), NULL, 'CB TARDIVE', 7.0, NULL),
		]));

		$fitidFirst = $this->getFitid($eImport, $this->getDay(20), 1);
		$fitidSecond = $this->getFitid($eImport, $this->getDay(22), 1);

		$this->insertCashflow($eImportOfx, 'equivalent-'.uniqid(), $this->getDay(22), -7.0);

		$matched = StatementReadLib::importPending($eImport, $this->eStructure, [$fitidSecond]);

		$eImport = ImportLib::getById($eImport['id']);

		$this->assertEquals([$fitidSecond], array_keys($matched), 'le mouvement du 22 est écarté');
		$this->assertEquals([$fitidFirst], array_keys($eImport->getPending()), 'celui du 20 attend encore');
		$this->assertEquals([$fitidFirst, $fitidSecond], array_keys($eImport->getPending($matched)), 'et le panneau les range dans l\'ordre du relevé');

	}

	/** R-16b, CL-92 : le mouvement en attente d'un relevé n'hérite pas de l'identifiant d'un autre relevé qui a le même rang le même jour. */
	public function testPendingMovementOfOverlappingStatementIsImported(): void {

		$this->read($this->getReading(100.0, 90.0, [
			$this->movement($this->getDay(10), NULL, 'CB COMMUNE', 10.0, NULL),
		]));

		$eImport = $this->read($this->getReading(100.0, 85.0, [
			$this->movement($this->getDay(10), NULL, 'CB ABSENTE', 5.0, NULL),
			$this->movement($this->getDay(10), NULL, 'CB COMMUNE', 10.0, NULL),
		]));

		$pending = $eImport->getPending();

		$this->assertEquals(['CB ABSENTE'], array_column($pending, 'name'), 'le mouvement absent du premier relevé attend');

		$fw = new \FailWatch();

		StatementReadLib::importPending($eImport, $this->eStructure, array_keys($pending));

		$eImport = ImportLib::getById($eImport['id']);

		$this->assertFalse($fw->ko(), 'il s\'importe');
		$this->assertEquals([], $eImport->getPending(), 'il n\'attend plus');
		$this->assertEquals([-5.0], $this->getCashflows($eImport)->getColumn('amount'), 'et devient une opération du second relevé');

	}

	/** R-16e, CL-88 : un relevé qui repasse sur les jours d'un mouvement en attente l'apparie à lui. */
	public function testPendingOfAnotherStatementIsAnEquivalent(): void {

		[, $eImportFirst] = $this->readPending();

		$eImportSecond = $this->read($this->getReadingPending());

		$this->assertTrue($eImportFirst->hasPending(), 'le premier relevé attend');
		$this->assertFalse($eImportSecond->hasPending(), 'le second n\'attend rien');
		$this->assertEquals(Import::NONE, $eImportSecond['status'], 'et n\'importe rien');
		$this->assertEquals(2, $eImportSecond['result']['covered'], 'ses deux mouvements sont écartés');
		$this->assertEquals(1, ImportLib::countPending($this->getBankAccount()), 'le mouvement n\'attend qu\'une fois');

	}

	/** CL-81 : deux paiements identiques le même jour et un seul équivalent, l'un est apparié et l'autre attend. */
	public function testEquivalentsArePairedOneToOne(): void {

		$movement = ['date' => '2026-09-27', 'type' => Cashflow::DEBIT, 'amount' => -1200];

		$this->assertEquals(['a' => 7, 'b' => NULL], StatementReadLib::getEquivalents(['a' => $movement, 'b' => $movement], [7 => $movement]), 'un équivalent ne sert qu\'une fois');

	}

	/** CL-82 : le sens, le montant au centime et l'écart de date décident. */
	public function testEquivalentsNeedSameTypeAmountAndNearDate(): void {

		$movement = ['date' => '2026-09-27', 'type' => Cashflow::DEBIT, 'amount' => -1200];

		$this->assertEquals(['a' => NULL], StatementReadLib::getEquivalents(['a' => $movement], [
			1 => ['date' => '2026-09-27', 'type' => Cashflow::CREDIT, 'amount' => -1200],
			2 => ['date' => '2026-09-27', 'type' => Cashflow::DEBIT, 'amount' => -1201],
			3 => ['date' => '2026-10-01', 'type' => Cashflow::DEBIT, 'amount' => -1200],
		]), 'ni l\'autre sens, ni un centime d\'écart, ni quatre jours');

		$this->assertEquals(['a' => 4], StatementReadLib::getEquivalents(['a' => $movement], [
			4 => ['date' => '2026-09-30', 'type' => Cashflow::DEBIT, 'amount' => -1200],
		]), 'trois jours suffisent');

		$movementValued = ['date' => '2026-09-01', 'bookingDate' => '2026-09-10', 'type' => Cashflow::DEBIT, 'amount' => -1200];

		$this->assertEquals(['a' => 5], StatementReadLib::getEquivalents(['a' => $movementValued], [
			5 => ['date' => '2026-09-10', 'bookingDate' => '2026-09-10', 'type' => Cashflow::DEBIT, 'amount' => -1200],
		]), 'la date d\'opération apparie quand la date de valeur est loin');

		$this->assertEquals(['a' => 6], StatementReadLib::getEquivalents(['a' => $movementValued], [
			6 => ['date' => '2026-09-01', 'bookingDate' => NULL, 'type' => Cashflow::DEBIT, 'amount' => -1200],
		]), 'la date de valeur apparie une opération sans date d\'opération');

		$this->assertEquals(['a' => NULL], StatementReadLib::getEquivalents(['a' => $movementValued], [
			7 => ['date' => '2026-09-05', 'bookingDate' => '2026-09-05', 'type' => Cashflow::DEBIT, 'amount' => -1200],
		]), 'quatre jours de chaque date ne suffisent pas');

	}

	/**
	 * L'appariement par passes d'écart croissant : au plus proche dans l'ordre du relevé, le mouvement du 10
	 * prendrait l'opération du 12, la seule que celui du 13 peut apparier, et laisserait ce dernier en attente.
	 */
	public function testEquivalentsArePairedByIncreasingGap(): void {

		$this->assertEquals(['m10' => 'y', 'm13' => 'x'], StatementReadLib::getEquivalents([
			'm10' => ['date' => '2026-09-10', 'type' => Cashflow::DEBIT, 'amount' => -500],
			'm13' => ['date' => '2026-09-13', 'type' => Cashflow::DEBIT, 'amount' => -500],
		], [
			'x' => ['date' => '2026-09-12', 'type' => Cashflow::DEBIT, 'amount' => -500],
			'y' => ['date' => '2026-09-07', 'type' => Cashflow::DEBIT, 'amount' => -500],
		]), 'chacun trouve le sien');

		$this->assertEquals(['a' => 'first'], StatementReadLib::getEquivalents([
			'a' => ['date' => '2026-09-10', 'type' => Cashflow::DEBIT, 'amount' => -500],
		], [
			'first' => ['date' => '2026-09-11', 'type' => Cashflow::DEBIT, 'amount' => -500],
			'second' => ['date' => '2026-09-09', 'type' => Cashflow::DEBIT, 'amount' => -500],
		]), 'à écart égal, l\'ordre des candidats décide');

	}

	/**
	 * CL-25 : un mouvement importé la veille du début d'un import qui couvre est relevé, avec sa date de valeur,
	 * quand une opération du compte pourrait être la même. Les autres mouvements des jours frontières ne le sont
	 * pas, sans quoi deux relevés mensuels qui se suivent porteraient toujours l'avertissement.
	 */
	public function testFrontierDayIsListed(): void {

		$eImportOfx = $this->importOfx($this->getDay(20), $this->getDay(25), 'CB OFX', -10.0);

		$eImport = $this->read($this->getReading(100.0, 70.0, [
			$this->movement($this->getDay(5), NULL, 'CB AVANT', 6.0, NULL),
			$this->movement($this->getDay(19), $this->getDay(18), 'CB VEILLE', 10.0, NULL),
			$this->movement($this->getDay(19), NULL, 'CB VEILLE BIS', 4.0, NULL),
			$this->movement($this->getDay(26), NULL, 'CB LENDEMAIN', 10.0, NULL),
		]));

		$this->assertEquals(Import::FULL, $eImport['status'], 'aucun jour couvert, tout entre');
		$this->assertEquals($this->sortKeys([
			['day' => $this->getDay(19), 'import' => $eImportOfx['id'], 'side' => 'before', 'count' => 1, 'from' => $this->getDay(18), 'to' => $this->getDay(18)],
		]), $this->sortKeys($eImport['result']['frontier']), 'la veille de l\'OFX est relevée pour le seul mouvement du montant de l\'OFX, le lendemain est à plus de trois jours, le 5 ne borde rien');

	}

	/** CL-29 en séquence, R-23 : le même relevé déposé deux fois n'importe rien la seconde. */
	public function testSameStatementTwiceImportsNothing(): void {

		$reading = $this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]);

		$eImportFirst = $this->read($reading);
		$eImportSecond = $this->read($reading);

		$this->assertEquals(Import::FULL, $eImportFirst['status'], 'le premier entre');
		$this->assertEquals(Import::NONE, $eImportSecond['status'], 'le second n\'importe rien');
		$this->assertEquals([$eImportFirst['id']], array_column($eImportSecond['result']['coveredBy'], 'import'), 'et nomme le premier');

	}

	/** CL-51, R-24 : un refus ne couvre rien, le redépôt s'importe. */
	public function testRefusedThenRedeposited(): void {

		$movements = [$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL)];

		$eImportRefused = $this->read($this->getReading(100.0, 80.0, $movements));
		$eImport = $this->read($this->getReading(100.0, 88.0, $movements));

		$this->assertEquals(Import::REFUSED, $eImportRefused['status'], 'le premier est refusé');
		$this->assertEquals(Import::FULL, $eImport['status'], 'le redépôt s\'importe en entier');

	}

	/** CL-54, R-16c : un OFX qui arrive après un relevé écarte les jours du relevé. */
	public function testOfxAfterStatementSkipsItsDays(): void {

		$this->read($this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]));

		$eImportOfx = $this->importOfx($this->getDay(2), $this->getDay(2), 'CB BOULANGERIE', -12.0);

		$this->assertEquals(Import::NONE, $eImportOfx['status'], 'l\'OFX n\'importe rien du jour du relevé');
		$this->assertEquals(1, count($eImportOfx['result']['covered']), 'et compte ce qu\'il écarte');

	}

	/** CL-34 : au dernier essai, la lecture passe en interrompue et l'exception remonte à la file. */
	public function testLastTryInterrupts(): void {

		$eImport = $this->deposit();

		$thrown = FALSE;

		try {
			$this->treat($eImport, fn() => throw new \Exception('Lecture indisponible'), tries: \queue\QueueLib::TRIES - 1);
		} catch(\Exception) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, 'l\'échec remonte à la file');
		$this->assertEquals(Import::INTERRUPTED, ImportLib::getById($eImport['id'])['refusal'], 'la lecture est interrompue');

		$eImport = $this->deposit();

		try {
			$this->treat($eImport, fn() => throw new \Exception('Lecture indisponible'), tries: 0);
		} catch(\Exception) {
		}

		$this->assertEquals(Import::PROCESSING, ImportLib::getById($eImport['id'])['status'], 'avant le dernier essai, le relevé attend le suivant');

	}

	/** CL-36 : le compte supprimé pendant la lecture emporte l'import, la lecture n'écrit rien. */
	public function testAccountDeletedDuringReading(): void {

		$eBankAccount = BankFixtureTest::createBankAccount();
		$eImport = $this->deposit($eBankAccount);

		BankAccountLib::delete($eBankAccount);

		$this->treat($eImport, fn() => $this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]));

		$this->assertTrue(ImportLib::getById($eImport['id'])->empty(), 'l\'import est parti avec son compte');
		$this->assertEquals(0, Cashflow::model()->whereImport($eImport)->count(), 'aucune opération n\'est écrite');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eImport['hash']), 'le relevé est retiré du stockage');

	}

	/** CL-99, R-43 : le compte désactivé pendant la lecture refuse le relevé, rien n'est importé. */
	public function testAccountDeactivatedDuringReading(): void {

		$eImport = $this->deposit();

		$this->deactivate($this->getBankAccount());

		$this->treat($eImport, fn() => $this->getReading(100.0, 88.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]));

		$eImport = ImportLib::getById($eImport['id']);

		$this->assertEquals(Import::REFUSED, $eImport['status'], 'le relevé est refusé');
		$this->assertEquals(Import::INACTIVE_ACCOUNT, $eImport['refusal'], 'parce que le compte est désactivé');
		$this->assertEquals(0, Cashflow::model()->whereImport($eImport)->count(), 'aucune opération n\'est écrite');

	}

	/** CL-103, R-42 : un relevé reçu avant la désactivation se tranche encore, ce n'est pas une entrée nouvelle. */
	public function testPendingMovementOfDeactivatedAccountIsImported(): void {

		[, $eImport, $fitid] = $this->readPending();

		$this->deactivate($this->getBankAccount());

		$this->assertTrue(ImportLib::getById($eImport['id'])->acceptPending(), 'le relevé reste à trancher');

		StatementReadLib::importPending($eImport, $this->eStructure, [$fitid]);

		$this->assertEquals(2, $this->getCashflows(ImportLib::getById($eImport['id']))->count(), 'le mouvement en attente est une opération');

	}

	/** CL-52, R-21 : une ligne refusée se supprime, et son PDF avec elle. */
	public function testRefusedImportIsDeleted(): void {

		$eImport = $this->read($this->getReading(100.0, 80.0, [
			$this->movement($this->getDay(2), NULL, 'CB BOULANGERIE', 12.0, NULL),
		]));

		ImportLib::delete(new Import(['id' => $eImport['id']]));

		$this->assertTrue(ImportLib::getById($eImport['id'])->empty(), 'la ligne refusée est supprimée');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eImport['hash']), 'son relevé est retiré du stockage');

	}

	/** Un relevé en cours sans tâche qui le lira passe en interrompu au rattrapage, pas celui que la file attend. */
	public function testRescue(): void {

		$eImportWaiting = $this->deposit();

		$eImportOrphan = $this->deposit();

		\queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(StatementReadLib::TREAT)
			->whereElement($eImportOrphan['id'])
			->delete(); // Directement : la file n'expose aucune suppression, c'est la tâche purgée qu'il s'agit d'imiter

		StatementReadLib::rescueStructure($this->eStructure);

		$this->assertEquals(Import::PROCESSING, ImportLib::getById($eImportWaiting['id'])['status'], 'le relevé que la file lira attend');
		$this->assertEquals(Import::INTERRUPTED, ImportLib::getById($eImportOrphan['id'])['refusal'], 'l\'orphelin est interrompu');

	}

	/**
	 * La chronologie des imports (planche du lot 1, R2) : en tête ce qui ne se range à aucune période,
	 * puis les périodes du plus récent au plus ancien. Un refus de soldes se range sous le trou qu'il
	 * recoupe (G2, décidé le 2026-11-03) ; un import de la synchronisation sans nouveauté ne s'affiche pas
	 * mais couvre ses jours.
	 */
	public function testChronology(): void {

		$eImportOfx = $this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(1), $this->getDay(10));
		$this->createAccountImport(Import::ENABLE_BANKING, Import::NONE, $this->getDay(11), $this->getDay(11));
		$eImportBalance = $this->createAccountImport(Import::PDF, Import::REFUSED, NULL, NULL, Import::BALANCE, ['from' => $this->getDay(12), 'to' => $this->getDay(20)]);
		$eImportPdf = $this->createAccountImport(Import::PDF, Import::FULL, $this->getDay(21), $this->getDay(25));
		$eImportReading = $this->createAccountImport(Import::PDF, Import::PROCESSING);
		$eImportAccount = $this->createAccountImport(Import::PDF, Import::REFUSED, refusal: Import::ACCOUNT);
		$this->createAccountImport(Import::PDF, Import::ERROR);

		$chronology = ImportLib::getChronology($this->getBankAccount());

		$this->assertEquals([$eImportAccount['id'], $eImportReading['id']], $chronology['head']->getIds(), 'en tête, le refus d\'un autre compte puis le relevé en lecture, du plus récent au plus ancien ; l\'erreur nulle part');

		$periods = array_map(fn(array $period) => [$period['from'], $period['to'], $period['import']->empty() ? NULL : $period['import']['id'], $period['cImportRefused']->getIds()], $chronology['periods']);

		$expected = [
			[$this->getDay(21), $this->getDay(25), $eImportPdf['id'], []],
			[$this->getDay(12), $this->getDay(20), NULL, [$eImportBalance['id']]],
			[$this->getDay(1), $this->getDay(10), $eImportOfx['id'], []],
		];

		$start = ImportLib::getCoverageStart(new \Collection());

		if($start < $this->getDay(1)) {
			$expected[] = [$start, date('Y-m-d', strtotime($this->getDay(1).' - 1 day')), NULL, []];
		}

		$this->assertEquals($expected, $periods, 'le trou des jours 12 à 20 porte le refus de soldes, la synchronisation du jour 11 ne s\'affiche pas et ne laisse pas de trou');

	}

	/**
	 * Les trous dans la liste des opérations, page par page (G1). Deux cents opérations du jour 22
	 * remplissent la première page : le trou des jours 6 à 19 tombe à la limite des deux pages et se
	 * pose en tête de la seconde, devant la première opération plus ancienne (CL-62).
	 */
	public function testGapsByPage(): void {

		$this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(1), $this->getDay(5));
		$this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(20), $this->getDay(25));

		for($i = 0; $i < CashflowLib::PAGE_SIZE; $i++) {
			$this->createBankCashflow(Cashflow::CREDIT, 1.0, 'VIR DU JOUR 22', $this->getDay(22));
		}

		$eCashflowOld = $this->createBankCashflow(Cashflow::DEBIT, -1.0, 'CB DU JOUR 3', $this->getDay(3));

		$getGaps = function(int $page, array $filters = [], string $sort = 'date-') {
			$search = CashflowLib::getSearch($filters, $this->getBankAccount(), new \financialYear\FinancialYear(), new Import(), sort: $sort);
			[$cCashflow, , $nPage] = CashflowLib::getAll(clone $search, $page, FALSE);
			return CashflowLib::getGapsByPage($this->getBankAccount(), $search, $page, $nPage, $cCashflow);
		};

		$gap = ['from' => $this->getDay(6), 'to' => $this->getDay(19), 'declarable' => TRUE];

		$this->assertEquals(['before' => [], 'end' => []], $getGaps(0), 'la première page ne porte aucune opération plus ancienne que le trou, et n\'est pas la dernière');

		$gaps = $getGaps(1);

		$this->assertEquals([$gap], $gaps['before'][$eCashflowOld['id']] ?? [], 'le trou se pose en tête de la page plus ancienne, devant l\'opération du jour 3');

		$start = ImportLib::getCoverageStart(new \Collection());

		$this->assertEquals(
			($start < $this->getDay(1)) ? [['from' => $start, 'to' => date('Y-m-d', strtotime($this->getDay(1).' - 1 day')), 'declarable' => TRUE]] : [],
			$gaps['end'],
			'le trou d\'avant le premier relevé ferme la dernière page'
		);

		$this->assertEquals(['before' => [], 'end' => []], $getGaps(0, sort: 'amount-'), 'aucun trou dans une liste triée autrement que par date (R-30)');
		$this->assertEquals(['before' => [], 'end' => []], $getGaps(1, ['memo' => 'CB']), 'ni dans une liste filtrée (R-30)');
		$this->assertEquals(['before' => [], 'end' => []], $getGaps(3), 'ni sur une page au-delà de la dernière, qui n\'affiche aucune opération');

	}

	/** Le dépôt d'un fichier : le type se lit au contenu, pas au nom. */
	public function testDepositIsDispatchedByContent(): void {

		$eImport = $this->depositFile($this->pdf ??= self::getPdf(), 'releve.ofx');

		$this->assertTrue($eImport->notEmpty() and $eImport['source'] === Import::PDF, 'un PDF nommé .ofx part en lecture');
		$this->hashes[] = $eImport['hash'];

		$fw = new \FailWatch();

		$this->assertTrue($this->depositFile('Bonjour', 'releve.pdf')->empty() and $fw->has('Import::pdfFormat'), 'ni PDF ni OFX : refusé en nommant le fichier');

		$fw = new \FailWatch();

		$this->assertTrue($this->depositFile("OFXHEADER:100\n<OFX></OFX>", 'releve.ofx', 2)->empty() and $fw->has('Import::ofxBatch'), 'un OFX ne se dépose que seul');

	}

	/** R-03 : un compte ne porte pas plus de IMPORT_PDF_FILES_MAX relevés en lecture. */
	public function testReadingStatementsAreCapped(): void {

		for($i = 0; $i < BankSetting::IMPORT_PDF_FILES_MAX; $i++) {
			$this->createAccountImport(Import::PDF, Import::PROCESSING);
		}

		$this->assertEquals(BankSetting::IMPORT_PDF_FILES_MAX, ImportLib::countReading($this->getBankAccount()), 'le compte porte le plafond de relevés en lecture');

		$fw = new \FailWatch();

		$eImport = ImportLib::importStatement($this->eStructure, $this->getBankAccount(), $this->writePdf($this->pdf ??= self::getPdf()), 'releve.pdf');

		$this->assertTrue($eImport->empty() and $fw->has('Import::pdfFiles'), 'le relevé suivant attend que leur lecture finisse');

	}

	/**
	 * R-22 : l'écran supprime un relevé PDF lu ou refusé. Un OFX et une synchronisation n'y sont plus
	 * supprimables depuis le 2026-06-17 (20db215f8), et ne le redeviennent pas.
	 */
	public function testOnlyAStatementIsDeletableFromScreen(): void {

		foreach([Import::FULL, Import::PARTIAL, Import::NONE, Import::REFUSED] as $status) {
			$this->assertTrue(new Import(['source' => Import::PDF, 'status' => $status])->acceptDeleteStatement(), 'un relevé '.$status.' se supprime');
		}

		foreach([Import::PROCESSING, Import::ERROR] as $status) {
			$this->assertFalse(new Import(['source' => Import::PDF, 'status' => $status])->acceptDeleteStatement(), 'un relevé '.$status.' ne se supprime pas');
		}

		foreach([Import::OFX, Import::ENABLE_BANKING] as $source) {
			$this->assertFalse(new Import(['source' => $source, 'status' => Import::FULL])->acceptDeleteStatement(), 'un import '.$source.' ne se supprime pas depuis l\'écran');
		}

	}

	/** R-22, CL-86 : une opération rapprochée ou en écriture empêche de supprimer le relevé, jusque sous la transaction. */
	public function testLinkedCashflowBlocksStatementDelete(): void {

		$eImport = $this->read($this->getReading(100.0, 78.0, [
			$this->movement($this->getDay(5), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(6), NULL, 'CB LANDI', 10.0, NULL),
		]));

		$this->assertEquals(0, ImportLib::countCashflowLinked($eImport), 'rien n\'est encore rapproché');

		// Cashflow::status n'a pas de build() : l'affectation passe d'ordinaire par une écriture comptable, que le décor n'a pas à monter
		Cashflow::model()->update($this->getCashflows($eImport)->first(), ['status' => Cashflow::ALLOCATED]);

		$this->assertEquals(1, ImportLib::countCashflowLinked($eImport), 'l\'opération en écriture est comptée');

		$eCashflowCash = $this->getCashflows($eImport)->find(fn(Cashflow $eCashflow) => $eCashflow['amount'] === -10.0)->first();

		// Ni build() ni Lib : la ligne de caisse ne sert qu'à porter son rattachement, ni son cahier ni ses montants ne sont lus par la garde
		$eCash = new \cash\Cash([
			'register' => new \cash\Register(['id' => 1]),
			'date' => $this->getDay(6),
			'amountIncludingVat' => 10.0,
			'type' => \cash\Cash::DEBIT,
			'source' => \cash\Cash::BANK_CASHFLOW,
			'cashflow' => $eCashflowCash,
			'status' => \cash\Cash::DELETED,
		]);

		\cash\Cash::model()->insert($eCash);

		$this->assertEquals(1, ImportLib::countCashflowLinked($eImport), 'une ligne de caisse supprimée ne rattache plus l\'opération');

		\cash\Cash::model()->update($eCash, ['status' => \cash\Cash::VALID]);

		$this->assertEquals(2, ImportLib::countCashflowLinked($eImport), 'reprise dans un cahier de caisse, elle est comptée (R-22)');

		\cash\Cash::model()->update($eCash, ['status' => \cash\Cash::DELETED]);

		// Même dispense : le versement n'est là que pour son rattachement
		$eTransaction = new \cash\Transaction([
			'register' => new \cash\Register(['id' => 1]),
			'partner' => \cash\Transaction::SUMUP,
			'import' => new \cash\Import(['id' => 1]),
			'externalId' => 'statement-read-'.uniqid(),
			'date' => $this->getDay(6).' 12:00:00',
			'amount' => 10.0,
			'type' => \cash\Transaction::DEBIT,
			'cashflow' => $eCashflowCash,
			'status' => \cash\Transaction::RECONCILED,
		]);

		\cash\Transaction::model()->insert($eTransaction);

		$this->assertEquals(2, ImportLib::countCashflowLinked($eImport), 'rapprochée d\'un versement Stripe ou SumUp, elle l\'est aussi');
		$this->assertFalse(new Import(['source' => Import::PDF, 'status' => Import::FULL, 'nPaymentClosed' => 0, 'nCashflowLinked' => 1, 'dependents' => []])->acceptDelete(), 'et bloque la suppression');
		$this->assertTrue(new Import(['source' => Import::OFX, 'status' => Import::FULL, 'nPaymentClosed' => 0])->acceptDelete(), 'qui reste celle d\'origine pour un OFX');

		$refused = FALSE;

		try {
			ImportLib::delete($eImport);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le Lib recompte avant de supprimer');

	}

	/** R-22, CL-91 : un relevé dont un autre a écarté des mouvements comme déjà importés par lui ne se supprime qu'après lui. */
	public function testStatementCoveringAnotherIsNotDeleted(): void {

		$eImportFirst = $this->read($this->getReading(100.0, 90.0, [
			$this->movement($this->getDay(10), NULL, 'CB COMMUNE', 10.0, NULL),
		]));

		$eImportSecond = $this->read($this->getReading(100.0, 90.0, [
			$this->movement($this->getDay(10), NULL, 'CB COMMUNE', 10.0, NULL),
		]));

		$this->assertEquals([$eImportSecond['id']], ImportLib::getDependents(ImportLib::getById($eImportFirst['id'])), 'le second relevé s\'appuie sur le premier');

		$this->assertDeleteRefused($eImportFirst, 'le premier ne se supprime pas');

		ImportLib::delete(ImportLib::getById($eImportSecond['id']));

		$this->assertEquals([], ImportLib::getDependents(ImportLib::getById($eImportFirst['id'])), 'le second supprimé, plus rien ne s\'appuie sur le premier');

		ImportLib::delete(ImportLib::getById($eImportFirst['id']));

		$this->assertTrue(ImportLib::getById($eImportFirst['id'])->empty(), 'qui se supprime alors');

	}

	/** R-22, CL-91 : un mouvement en attente qui manque peut-être à un relevé retient aussi ce relevé. */
	public function testStatementAwaitedByAnotherIsNotDeleted(): void {

		$eImportFirst = $this->read($this->getReading(100.0, 90.0, [
			$this->movement($this->getDay(10), NULL, 'CB PREMIER', 10.0, NULL),
		]));

		$eImportSecond = $this->read($this->getReading(100.0, 95.0, [
			$this->movement($this->getDay(10), NULL, 'CB ABSENTE', 5.0, NULL),
		]));

		$this->assertEquals(1, count($eImportSecond->getPending()), 'le mouvement du second relevé attend');

		$cImport = new \Collection([ImportLib::getForChronology($this->getBankAccount(), $eImportFirst['id'])]);

		$this->assertEquals([$eImportSecond['id']], $cImport->first()['dependents'], 'la chronologie le voit');

		$this->assertDeleteRefused($eImportFirst, 'et le premier relevé ne se supprime pas');

	}

	private function assertDeleteRefused(Import $eImport, string $message): void {

		$refused = FALSE;

		try {
			ImportLib::delete(ImportLib::getById($eImport['id']));
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, $message);
		$this->assertTrue(ImportLib::getById($eImport['id'])->notEmpty(), $message.', il est toujours là');

	}

	/** R-22 : le relevé part avec ses opérations et ses mouvements en attente, et la confirmation les compte. */
	public function testStatementIsDeletedWithItsCashflows(): void {

		[, $eImport] = $this->readPending();

		ImportLib::fillStatementCounts(new \Collection([$eImport]));

		$this->assertEquals(1, $eImport['nCashflow'], 'une opération');
		$this->assertEquals(0, $eImport['nCashflowLinked'], 'aucune rapprochée');
		$this->assertEquals(0, $eImport['nProofDetached'], 'aucun justificatif');

		ImportLib::delete($eImport);

		$this->hashes = array_diff($this->hashes, [$eImport['hash']]);

		$this->assertTrue(ImportLib::getById($eImport['id'])->empty(), 'l\'import est supprimé');
		$this->assertEquals(0, $this->getCashflows($eImport)->count(), 'avec ses opérations');
		$this->assertEquals(0, ImportLib::countPending($this->getBankAccount()), 'et son mouvement en attente');

	}

	/** R-15b : un PDF qui porte un relevé par compte ne garde que celui du compte choisi. */
	public function testSeveralAccountsKeepTheChosenOne(): void {

		$eBankAccount = $this->getBankAccount();
		$eBankAccount['iban'] = self::IBAN;

		$readingAccount = $this->getReadingAccepted();
		$readingOther = $this->getReading(500.0, 520.0, [
			$this->movement($this->getDay(5), NULL, 'INTERETS LIVRET', NULL, 20.0),
		]);

		$reading = $readingAccount;
		$reading['comptes'] = [self::IBAN, self::IBAN_OTHER];
		$reading['releves'][0]['iban'] = 'FR76 3000 4000 0312 3456 7890 143';
		$reading['releves'][1] = ['iban' => self::IBAN_OTHER] + $readingOther['releves'][0];

		$check = StatementReadLib::check($reading, $eBankAccount);

		$this->assertEquals(NULL, $check['refusal'], 'le relevé du compte passe');
		$this->assertEquals(1, count($check['statements']), 'seul le relevé du compte est gardé');
		$this->assertEquals([-1200], array_column($check['statements'][0]['movements'], 'amount'), 'sans les mouvements de l\'autre compte');

		$readingNoIban = $reading;
		$readingNoIban['releves'][1]['iban'] = NULL;

		$this->assertEquals(Import::SEVERAL_ACCOUNTS, StatementReadLib::check($readingNoIban, $eBankAccount)['refusal'], 'un relevé qui ne nomme aucun compte ne dit pas à quel compte vont ses mouvements');

		$readingNumber = $reading;
		$readingNumber['comptes'] = ['123 456 789 01', '987 654 321 00'];
		$readingNumber['releves'][0]['iban'] = NULL;
		$readingNumber['releves'][0]['compte'] = '123 456 789 01';
		$readingNumber['releves'][1]['iban'] = NULL;
		$readingNumber['releves'][1]['compte'] = '987 654 321 00';

		$check = StatementReadLib::check($readingNumber, $eBankAccount);

		$this->assertEquals(NULL, $check['refusal'], 'une banque qui ne nomme ses relevés que par leur numéro de compte passe');
		$this->assertEquals([-1200], array_column($check['statements'][0]['movements'], 'amount'), 'le relevé gardé est celui dont l\'IBAN du compte contient le numéro');

		$readingNumber['releves'][0]['compte'] = '0003';

		$this->assertEquals(Import::SEVERAL_ACCOUNTS, StatementReadLib::check($readingNumber, $eBankAccount)['refusal'], 'un fragment trop court ne désigne pas le compte');

		$readingNone = $reading;
		$readingNone['releves'][0]['iban'] = 'FR76 1010 7001 0112 3456 7890 128';

		$this->assertTrue(StatementReadLib::check($readingNone, $eBankAccount)['refusal'] !== NULL, 'aucun relevé du compte choisi, rien n\'est gardé');

		$eBankAccount['iban'] = NULL;

		$this->assertEquals(Import::SEVERAL_ACCOUNTS, StatementReadLib::check($reading, $eBankAccount)['refusal'], 'un compte sans IBAN ne dit pas lequel garder');

	}

	/** R-01b, CL-109 : un relevé de carte est refusé pour ce qu'il est. */
	public function testCardStatementIsRefused(): void {

		$eImport = $this->read($this->getReadingCard());

		$this->assertEquals(Import::REFUSED, $eImport['status'], 'le relevé de carte est refusé');
		$this->assertEquals(Import::CARD_STATEMENT, $eImport['refusal'], 'avec le motif du relevé de carte');

	}

	/** R-01b, CL-110 : un relevé de compte qui détaille aussi les paiements par carte reste un relevé de compte. */
	public function testAccountStatementWithCardPaymentsIsImported(): void {

		$reading = $this->getReadingAccepted();
		$reading['carte'] = TRUE;

		$this->assertEquals(Import::FULL, $this->read($reading)['status'], 'le relevé est importé');

	}

	/** R-01c : un relevé de carte refusé comme « pas un relevé » avant R-01b est à relire. */
	public function testNotStatementBeforeIsToReread(): void {

		// Une lecture d'avant R-01b ne disait pas si le document était un relevé de carte : `check()` lit la clé, le décor la pose à faux
		$eImport = $this->readRefusedBefore(['carte' => FALSE] + $this->getReadingCard());
		$this->assertEquals(Import::NOT_STATEMENT, $eImport['refusal'], 'le décor est un refus « pas un relevé »');

		$this->assertEquals([$eImport['id']], StatementReadLib::getRefusedToReread($this->eStructure['id'])[$this->eStructure['id']], 'le refus « pas un relevé » est à relire');

	}

	/** R-06c : un refus de soldes d'avant R-06b est à relire. */
	public function testRefusedBeforeTextLayerIsToReread(): void {

		$eImport = $this->readRefusedBefore($this->getReadingRefused());

		$this->assertEquals([$eImport['id']], StatementReadLib::getRefusedToReread($this->eStructure['id'])[$this->eStructure['id']] ?? [], 'le refus est à relire');

	}

	/** R-06c : le refus d'un compte désactivé depuis garde son motif, ce compte ne recevant aucun dépôt (R-42). */
	public function testToRereadSkipsInactiveAccount(): void {

		$eImport = $this->readRefusedBefore($this->getReadingRefused());
		$this->assertEquals(Import::BALANCE, $eImport['refusal'], 'le décor est un refus de soldes');

		$eBankAccount = $this->getBankAccount();
		$eBankAccount['status'] = BankAccount::INACTIVE;
		BankAccountLib::update($eBankAccount, ['status']);

		$this->assertEquals([], StatementReadLib::getRefusedToReread($this->eStructure['id']), 'le refus d\'un compte désactivé n\'est pas à relire');

	}

	/** R-06c : un refus d'un autre motif, ou déjà lu selon R-06b, n'est pas à relire. */
	public function testToRereadSkipsOtherRefusals(): void {

		$readingAccount = $this->getReadingAccepted();
		$readingAccount['releves'][0]['iban'] = self::IBAN_OTHER;

		$eBankAccount = $this->getBankAccount();
		$eBankAccount['iban'] = self::IBAN;
		BankAccountLib::update($eBankAccount, ['iban']);

		$eImportAccount = $this->readRefusedBefore($readingAccount);
		$this->assertEquals(Import::ACCOUNT, $eImportAccount['refusal'], 'le décor est un refus de compte');

		$eImportRead = $this->read($this->getReadingRefused());
		$this->assertEquals(Import::BALANCE, $eImportRead['refusal'], 'le second décor est un refus de soldes');
		$this->assertTrue(array_key_exists('reading', $eImportRead['result']), 'le second décor porte la source de sa lecture');

		$this->assertEquals([], StatementReadLib::getRefusedToReread($this->eStructure['id']), 'ni le refus de compte, ni le refus déjà lu selon R-06b ne sont à relire');

	}

	/** CL-112, R-16g : deux relevés aux soldes enchaînés importent chacun leur part du jour de bord. */
	public function testChainedBoundaryIsImported(): void {
		$this->assertChainedBoundaryIsImported(FALSE);
	}

	/** CL-112, R-16g : de même quand le second relevé est déposé avant le premier. */
	public function testChainedBoundaryIsImportedInReverse(): void {
		$this->assertChainedBoundaryIsImported(TRUE);
	}

	private function assertChainedBoundaryIsImported(bool $reverse): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(5), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		$eImportBefore = $this->read($reverse ? $readingSecond : $readingFirst);
		$eImportAfter = $this->read($reverse ? $readingFirst : $readingSecond);

		$this->assertEquals(Import::FULL, $eImportBefore['status'], 'le relevé déposé d\'abord entre en entier');
		$this->assertEquals(Import::FULL, $eImportAfter['status'], 'l\'autre aussi, sans rien écarter du jour de bord');
		$this->assertEquals([], $eImportAfter['result']['coveredBy'], 'rien n\'est compté au voisin');
		$this->assertFalse($eImportAfter->hasPending(), 'et rien n\'attend');
		$this->assertEquals([$this->getDay(15)], $eImportAfter['result']['chained'], 'le relevé porte son jour de bord');
		$this->assertEquals([2, 2], [$this->getCashflows($eImportBefore)->count(), $this->getCashflows($eImportAfter)->count()], 'les mouvements des deux relevés sont des opérations');

	}

	/** CL-113 : un centime d'écart entre les soldes, et le voisin couvre de nouveau le jour de bord. */
	public function testUnchainedBoundaryIsCovered(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 4.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		], 0.01);

		$eImportFirst = $this->read($readingFirst);
		$eImportSecond = $this->read($readingSecond);

		$this->assertEquals(Import::PARTIAL, $eImportSecond['status'], 'le second relevé est partiel');
		$this->assertEquals([$this->getFitid($eImportSecond, $this->getDay(15), 1)], array_keys($eImportSecond->getPending()), 'son mouvement du 15 attend, le jour étant couvert par le premier');
		$this->assertEquals([$eImportFirst['id']], array_column($eImportSecond->getPending(), 'import'), 'qui est nommé');
		$this->assertEquals([], $eImportSecond['result']['chained'], 'aucun jour de bord ne s\'enchaîne');

	}

	/** CL-114 : un OFX qui couvre le jour de bord le couvre toujours, mais le mouvement ne s'apparie pas au voisin. */
	public function testChainedBoundaryCoveredByOfx(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(14), NULL, 'CB VEILLE', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB OFX', 4.0, NULL),
		]);

		$eImportOfx = $this->importOfx($this->getDay(15), $this->getDay(15), 'CB OFX', -4.0);
		$eImportFirst = $this->read($readingFirst);
		$eImportSecond = $this->read($readingSecond);

		$fitid = $this->getFitid($eImportSecond, $this->getDay(15), 1);

		$this->assertEquals(Import::PARTIAL, $eImportSecond['status'], 'le second relevé n\'importe rien de ce jour couvert');
		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(15), 'to' => $this->getDay(15)]]), $this->sortKeys($eImportSecond['result']['coveredBy']), 'le mouvement de l\'OFX est écarté contre lui');
		$this->assertEquals([$fitid], array_keys($eImportSecond->getPending()), 'celui de 10,00 € attend, sans s\'apparier à l\'opération de la veille du premier relevé');
		$this->assertEquals([$eImportOfx['id']], array_column($eImportSecond->getPending(), 'import'), 'à cause de l\'OFX');

		$matched = StatementReadLib::importPending($eImportSecond, $this->eStructure, [$fitid]);

		$this->assertEquals([], $matched, 'au geste non plus, le premier relevé ne fournit pas d\'équivalent');
		$this->assertEquals([-10.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'le mouvement est une opération');
		$this->assertEquals(1, $this->getCashflows($eImportFirst)->count(), 'à côté de celle du premier relevé');

	}

	/** CL-115 : le même montant le 15 dans le premier relevé et le 16 dans le second, les deux s'importent sans jour frontière. */
	public function testChainedNeighborIsNoFrontier(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
		], [
			$this->movement($this->getDay(16), NULL, 'CB LENDEMAIN', 10.0, NULL),
		]);

		$this->read($readingFirst);
		$eImportSecond = $this->read($readingSecond);

		$this->assertEquals(Import::FULL, $eImportSecond['status'], 'le second relevé entre en entier');
		$this->assertEquals([], $eImportSecond['result']['frontier'], 'sans jour frontière contre le premier');

	}

	/**
	 * CL-116, R-16h : la reprise importe le mouvement qui attendait au jour de bord, même avec une opération du
	 * même montant à deux jours, que seul un jour couvert ferait chercher.
	 */
	public function testChainedPendingIsImported(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 4.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		$this->assertTrue($eImportSecond->hasPending(), 'lu avant R-16g, le mouvement du 15 attend');
		$this->assertEquals([$eImportSecond['id']], StatementReadLib::getChainedPending($this->eStructure['id'])[$this->eStructure['id']], 'le relevé est à reprendre');

		$eImportSynchronization = $this->createAccountImport(Import::ENABLE_BANKING, Import::FULL, $this->getDay(29), $this->getDay(29));
		$this->insertCashflow($eImportSynchronization, 'synchro-'.uniqid(), $this->getDay(17), -4.0);

		$counts = StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals(['imported' => 1, 'pending' => 0], $counts, 'le mouvement est importé, rien n\'est remis à trancher');
		$this->assertFalse($eImportSecond->hasPending(), 'plus rien n\'attend');
		$this->assertEquals([-4.0, -6.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'il est une opération du relevé, à son rang');
		$this->assertEquals(Import::FULL, $eImportSecond['status'], 'le relevé est total, n\'ayant rien écarté');
		$this->assertEquals([], StatementReadLib::getChainedPending($this->eStructure['id']), 'et il n\'est plus à reprendre');

	}

	/**
	 * CL-117, R-16h : les mouvements du jour de bord écartés contre le voisin, qu'aucun autre import ne couvre,
	 * repassent tous à trancher sans chercher d'équivalent, même devant une opération du même montant le
	 * lendemain, et aucun ne s'importe. Ils ne nomment aucun import (R-16i), et le voisin redevient supprimable.
	 */
	public function testChainedCoveredIsPendingAgain(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB MATIN BIS', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB SOIR BIS', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[$eImportFirst, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		$this->assertEquals(2, $eImportSecond['result']['covered'], 'lu avant R-16g, les deux mouvements du 15 sont écartés contre le premier');

		$eImportSynchronization = $this->createAccountImport(Import::ENABLE_BANKING, Import::FULL, $this->getDay(29), $this->getDay(29));
		$this->insertCashflow($eImportSynchronization, 'synchro-'.uniqid(), $this->getDay(16), -10.0);

		$counts = StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals(['imported' => 0, 'pending' => 2], $counts, 'les deux repassent à trancher');
		$this->assertEquals([$this->getFitid($eImportSecond, $this->getDay(15), 1), $this->getFitid($eImportSecond, $this->getDay(15), 2)], array_keys($eImportSecond->getPending()), 'dans l\'ordre du relevé');
		$this->assertEquals([NULL, NULL], array_column($eImportSecond->getPending(), 'import'), 'sans nommer d\'import');
		$this->assertEquals([['import' => NULL, 'count' => 2, 'from' => $this->getDay(15), 'to' => $this->getDay(15)]], $eImportSecond->getPendingByImport(), 'en un seul groupe');
		$this->assertEquals([], ImportLib::getDependents(ImportLib::getById($eImportFirst['id'])), 'le relevé voisin ne retient plus le relevé');
		$this->assertEquals([], $eImportSecond['result']['coveredBy'], 'que le relevé ne compte plus');
		$this->assertEquals(Import::PARTIAL, $eImportSecond['status'], 'le relevé reste à trancher');
		$this->assertEquals([-6.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'sans que rien ne s\'importe');
		$this->assertEquals([], StatementReadLib::getChainedPending($this->eStructure['id']), 'et il n\'est plus à reprendre');

	}

	/**
	 * R-16i : ignorés à la main, les mouvements à trancher sans import se comptent à part, sans nommer
	 * d'import, et ne repassent pas à trancher quand le relevé est repris de nouveau.
	 */
	public function testChainedIgnoredWithoutImport(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB MATIN BIS', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB SOIR BIS', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);
		$fitids = array_keys($eImportSecond->getPending());

		$this->assertEquals(2, count($fitids), 'les deux mouvements du 15 sont à trancher');

		StatementReadLib::ignorePending($eImportSecond, [$fitids[0]]);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals([$fitids[0]], array_keys($eImportSecond->getIgnored()), 'l\'ignoré se compte à part');
		$this->assertEquals([], $eImportSecond['result']['coveredBy'], 'et non sous un import');
		$this->assertEquals([$fitids[1]], array_keys($eImportSecond->getPending()), 'l\'autre attend toujours');

		StatementReadLib::ignorePending($eImportSecond, [$fitids[1]]);
		StatementReadLib::importChained(ImportLib::getById($eImportSecond['id']), $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals($fitids, array_keys($eImportSecond->getIgnored()), 'repris de nouveau, les ignorés restent ignorés');
		$this->assertEquals([], $eImportSecond->getPending(), 'sans repasser à trancher');
		$this->assertEquals(Import::PARTIAL, $eImportSecond['status'], 'le relevé est partiel, ayant écarté des mouvements');
		$this->assertEquals([-6.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'et rien d\'autre ne s\'importe');

	}

	/**
	 * R-16i : un relevé repris avant R-16i par la reprise de `migration/2026-10-29-releves-jour-de-bord.md` garde
	 * ses mouvements à trancher sous le relevé voisin. detachChained() les en détache, et le relevé sort de la liste à reprendre.
	 */
	public function testChainedDetach(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB MATIN BIS', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB SOIR BIS', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[$eImportFirst, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		$this->assertEquals(0, StatementReadLib::detachChained(new Import(['id' => $eImportSecond['id']])), 'un relevé que la reprise de jour de bord n\'a pas repris ne se détache pas');

		StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$this->assertEquals([], StatementReadLib::getPendingOnNeighbor($this->eStructure['id']), 'repris depuis R-16i, aucun mouvement ne nomme le voisin');

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$result = $eImportSecond['result'];

		foreach(array_keys($result['pending']) as $fitid) {
			$result['pending'][$fitid]['import'] = $eImportFirst['id'];
		}

		// L'état qu'a écrit la reprise de jour de bord avant R-16i, et qu'aucun geste du produit ne fabrique plus : rien à valider par build()
		Import::model()->update($eImportSecond, ['result' => $result]);

		$this->assertEquals([$this->eStructure['id'] => [$eImportSecond['id']]], StatementReadLib::getPendingOnNeighbor($this->eStructure['id']), 'les mouvements remis sous le voisin sont à reprendre');
		$this->assertEquals([$eImportSecond['id']], ImportLib::getDependents(ImportLib::getById($eImportFirst['id'])), 'et retiennent le voisin');

		$this->assertEquals(2, StatementReadLib::detachChained(new Import(['id' => $eImportSecond['id']])), 'les deux se détachent');

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals([NULL, NULL], array_column($eImportSecond->getPending(), 'import'), 'sans nommer d\'import');
		$this->assertEquals([], ImportLib::getDependents(ImportLib::getById($eImportFirst['id'])), 'le voisin redevient supprimable');
		$this->assertEquals([], StatementReadLib::getPendingOnNeighbor($this->eStructure['id']), 'et le relevé n\'est plus à reprendre');
		$this->assertEquals(0, StatementReadLib::detachChained(new Import(['id' => $eImportSecond['id']])), 'rejoué, rien ne change');

	}

	/**
	 * R-16i : un relevé lu avant R-16g, que la reprise de jour de bord n'a pas encore repris, garde sous le voisin
	 * un mouvement du jour de bord sans équivalent. Ce relevé attend cette reprise, la seule qui le remette dans la
	 * bonne forme : detachChained() ne le touche pas.
	 */
	public function testChainedDetachSkipsUnchained(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 7.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[$eImportFirst, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		$this->assertEquals([$eImportFirst['id']], array_column($eImportSecond->getPending(), 'import'), 'lu avant R-16g, le mouvement du 15 attend sous le voisin');
		$this->assertEquals([], StatementReadLib::getPendingOnNeighbor($this->eStructure['id']), 'le relevé n\'est pas dans la liste à détacher');
		$this->assertEquals(0, StatementReadLib::detachChained(new Import(['id' => $eImportSecond['id']])), 'et ne se détache pas');
		$this->assertEquals([$eImportFirst['id']], array_column(ImportLib::getById($eImportSecond['id'])->getPending(), 'import'), 'son mouvement attend toujours sous le voisin');

	}

	/**
	 * R-16i : un OFX couvre après coup le jour d'un mouvement remis à trancher sans import. Importé devant son
	 * équivalent ou ignoré à la main, le mouvement se compte sous l'OFX, qui ne peut plus se supprimer (R-22).
	 */
	public function testChainedPendingCoveredAfterwards(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB MATIN BIS', 10.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(15), NULL, 'CB SOIR BIS', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		[, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);
		$fitids = array_keys($eImportSecond->getPending());

		$this->assertEquals([NULL, NULL], array_column($eImportSecond->getPending(), 'import'), 'les deux mouvements du 15 sont à trancher sans import');

		$eImportOfx = $this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(15), $this->getDay(15));
		$this->insertCashflow($eImportOfx, 'ofx-'.uniqid(), $this->getDay(15), -10.0);

		$this->assertEquals([$fitids[0]], array_keys(StatementReadLib::importPending($eImportSecond, $this->eStructure, [$fitids[0]])), 'importé, le premier trouve son équivalent dans l\'OFX');

		StatementReadLib::ignorePending(ImportLib::getById($eImportSecond['id']), [$fitids[1]]);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 2, 'from' => $this->getDay(15), 'to' => $this->getDay(15)]]), $this->sortKeys($eImportSecond['result']['coveredBy']), 'les deux se comptent sous l\'OFX');
		$this->assertEquals([], $eImportSecond->getIgnored(), 'aucun ne se compte à part');
		$this->assertEquals([$eImportSecond['id']], ImportLib::getDependents(ImportLib::getById($eImportOfx['id'])), 'et l\'OFX retient le relevé');

	}

	/**
	 * CL-118, R-16h : un OFX couvre aussi le jour de bord et porte l'équivalent du mouvement écarté contre le
	 * voisin. Le mouvement reste écarté, compté sous l'OFX et non plus sous le voisin.
	 */
	public function testChainedCoveredMovesToOtherImport(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 3.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		$eImportOfx = new Import();

		[$eImportFirst, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond, function() use(&$eImportOfx) {
			$eImportOfx = $this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(15), $this->getDay(15));
			$this->insertCashflow($eImportOfx, 'ofx-'.uniqid(), $this->getDay(15), -10.0);
		});

		$this->assertEquals([$eImportFirst['id']], array_column($eImportSecond['result']['coveredBy'], 'import'), 'lu avant R-16g, le mouvement du 15 est compté sous le voisin, qui couvrait le jour en premier');

		$counts = StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals(['imported' => 0, 'pending' => 0], $counts, 'rien ne s\'importe ni ne repasse à trancher');
		$this->assertEquals($this->sortKeys([['import' => $eImportOfx['id'], 'count' => 1, 'from' => $this->getDay(15), 'to' => $this->getDay(15)]]), $this->sortKeys($eImportSecond['result']['coveredBy']), 'le mouvement est compté sous l\'OFX qui porte son équivalent');
		$this->assertEquals([-6.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'sans opération de plus');
		$this->assertEquals([], StatementReadLib::getChainedPending($this->eStructure['id']), 'et il n\'est plus à reprendre');

	}

	/**
	 * CL-119, R-16h : un OFX déposé avant les deux relevés couvre le jour de bord, sans équivalent. Le mouvement
	 * que l'utilisateur avait ignoré à la main contre lui repasse à trancher : la donnée ne le distingue pas d'un
	 * mouvement écarté d'office.
	 */
	public function testChainedIgnoredIsPendingAgain(): void {

		[$readingFirst, $readingSecond] = $this->getReadingsChained([
			$this->movement($this->getDay(15), NULL, 'CB MATIN', 3.0, NULL),
		], [
			$this->movement($this->getDay(15), NULL, 'CB SOIR', 10.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB TARDIVE', 6.0, NULL),
		]);

		$eImportOfx = $this->createAccountImport(Import::OFX, Import::FULL, $this->getDay(15), $this->getDay(15));

		[, $eImportSecond] = $this->readChainedBefore($readingFirst, $readingSecond);

		$fitid = $this->getFitid($eImportSecond, $this->getDay(15), 1);

		$this->assertEquals([$fitid], array_keys($eImportSecond->getPending()), 'lu avant R-16g, le mouvement du 15 attend, sans équivalent');

		StatementReadLib::ignorePending($eImportSecond, [$fitid]);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals([$eImportOfx['id']], array_column($eImportSecond['result']['coveredBy'], 'import'), 'ignoré à la main, il est compté sous l\'OFX');

		$counts = StatementReadLib::importChained($eImportSecond, $this->eStructure);

		$eImportSecond = ImportLib::getById($eImportSecond['id']);

		$this->assertEquals(['imported' => 0, 'pending' => 1], $counts, 'il repasse à trancher');
		$this->assertEquals([$fitid], array_keys($eImportSecond->getPending()), 'lui seul');
		$this->assertEquals([$eImportOfx['id']], array_column($eImportSecond->getPending(), 'import'), 'rattaché à l\'OFX, qui couvre son jour');
		$this->assertEquals([], $eImportSecond['result']['coveredBy'], 'l\'OFX ne le compte plus');
		$this->assertEquals([-6.0], $this->getCashflows($eImportSecond)->getColumn('amount'), 'sans que rien ne s\'importe');

	}

	/**
	 * Deux relevés qui se suivent dans le mois, le premier du 1er au 15, le second du 15 au 28 : le jour de bord
	 * est le 15, et le solde de début du second reprend le solde de fin du premier, décalé de `$gap`.
	 *
	 * @return array{array, array}
	 */
	private function getReadingsChained(array $movementsFirst, array $movementsSecond, float $gap = 0.0): array {

		$readingFirst = $this->getReadingBetween($this->getDay(1), $this->getDay(15), 100.0, $movementsFirst);
		$readingSecond = $this->getReadingBetween($this->getDay(15), $this->getDay(28), $readingFirst['releves'][0]['solde_fin'] + $gap, $movementsSecond);

		return [$readingFirst, $readingSecond];

	}

	/** Un relevé sur une période du mois, dont le solde de fin tombe juste. */
	private function getReadingBetween(string $from, string $to, float $opening, array $movements): array {

		$closing = $opening + array_sum(array_column($movements, 'credit')) - array_sum(array_column($movements, 'debit'));

		$reading = $this->getReading($opening, round($closing, 2), $movements);
		$reading['releves'][0]['debut'] = $from;
		$reading['releves'][0]['fin'] = $to;

		return $reading;

	}

	/**
	 * Deux relevés enchaînés, le second lu comme avant R-16g : le temps de sa lecture, le premier garde un
	 * solde de fin décalé d'un centime, et couvre alors le jour de bord. Le second perd ensuite la marque de ses
	 * jours de bord, qu'un relevé lu avant R-16g ne porte pas. `$between` pose ce que le décor dépose entre les
	 * deux lectures : déposé avant le premier, un autre import couvrirait le jour de bord à sa place.
	 *
	 * @return array{Import, Import}
	 */
	private function readChainedBefore(array $readingFirst, array $readingSecond, ?\Closure $between = NULL): array {

		$eImportFirst = $this->read($readingFirst);

		if($between !== NULL) {
			$between();
		}

		$readingUnchained = $readingFirst;
		$readingUnchained['releves'][0]['solde_fin'] += 0.01;

		$this->writeRaw($eImportFirst, $readingUnchained);

		$eImportSecond = $this->read($readingSecond);

		$this->writeRaw($eImportFirst, $readingFirst);

		// Sans build() : `result` n'a pas de saisie, seule la lecture l'écrit, et le décor en retire la clé
		$eImportSecond['result'] = array_diff_key($eImportSecond['result'], ['chained' => TRUE]);
		Import::model()->update($eImportSecond, $eImportSecond->extracts(['result']));

		return [$eImportFirst, $eImportSecond];

	}

	/** Sans build() : `raw` n'a pas de saisie, seule la lecture l'écrit, et le décor la pose comme elle l'aurait rendue. */
	private function writeRaw(Import $eImport, array $reading): void {

		$eImport['raw'] = json_encode($reading, JSON_UNESCAPED_UNICODE);

		Import::model()->update($eImport, $eImport->extracts(['raw']));

	}

	/**
	 * Un relevé refusé comme avant R-06b : lu, puis privé de la source de sa lecture, que les refus d'avant
	 * ne portent pas. Écrit sans `build()` : `result` n'est pas une propriété que l'utilisateur poste.
	 */
	private function readRefusedBefore(array $reading): Import {

		$eImport = $this->read($reading);

		$this->assertEquals(Import::REFUSED, $eImport['status'], 'le décor est un relevé refusé');

		$eImport['result'] = array_diff_key($eImport['result'], ['reading' => TRUE]);

		Import::model()->update($eImport, $eImport->extracts(['result']));

		return $eImport;

	}

	/**
	 * Le décor des mouvements en attente : un OFX couvre du 20 au 25 et porte un débit de 5,00 € le 20 ; le
	 * relevé du mois porte un débit de 12,00 € le 5, qui entre, et un débit de 10,00 € le 20, sans équivalent.
	 *
	 * @return array{Import, Import, string} l'OFX, le relevé, l'identifiant du mouvement en attente
	 */
	private function readPending(): array {

		$eImportOfx = $this->importOfx($this->getDay(20), $this->getDay(25), 'CB OFX', -5.0);

		$eImport = $this->read($this->getReadingPending());

		return [$eImportOfx, $eImport, $this->getFitid($eImport, $this->getDay(20), 1)];

	}

	private function getFitid(Import $eImport, string $day, int $rank): string {
		return 'PDF-'.$eImport['id'].'-'.str_replace('-', '', $day).'-'.$rank;
	}

	private function getReadingPending(): array {

		return $this->getReading(100.0, 78.0, [
			$this->movement($this->getDay(5), NULL, 'CB BOULANGERIE', 12.0, NULL),
			$this->movement($this->getDay(20), NULL, 'CB COUVERT', 10.0, NULL),
		]);

	}

	/** Une opération écrite par le Lib comme un import l'écrit, pour faire apparaître un équivalent ou prendre un identifiant. */
	private function insertCashflow(Import $eImport, string $fitid, string $date, float $amount): void {

		CashflowLib::insertMultiple(new \Collection([new Cashflow([
			'date' => $date,
			'bookingDate' => $date,
			'type' => ($amount < 0) ? Cashflow::DEBIT : Cashflow::CREDIT,
			'amount' => $amount,
			'name' => 'CB TARDIVE',
			'memo' => 'CB TARDIVE',
			'fitid' => $fitid,
			'account' => $this->getBankAccount(),
			'import' => $eImport,
			'apiOrder' => 0,
		])]));

	}

	/**
	 * Une ligne d'import sur le compte du décor, posée par le Lib sans passer par un fichier : seuls
	 * comptent ici sa source, son statut et sa période.
	 */
	private function createAccountImport(string $source, string $status, ?string $from = NULL, ?string $to = NULL, ?string $refusal = NULL, array $result = []): Import {

		$eImport = new Import([
			'filename' => 'chronologie-'.uniqid().'.'.($source === Import::PDF ? 'pdf' : 'ofx'),
			'account' => $this->getBankAccount(),
			'source' => $source,
			'status' => $status,
			'refusal' => $refusal,
			'startDate' => ($from === NULL) ? NULL : $from.' 00:00:00',
			'endDate' => ($to === NULL) ? NULL : $to.' 23:59:59',
			'processedAt' => ($status === Import::PROCESSING) ? NULL : \Clock::datetime(),
			// Un relevé lu porte toujours ses mouvements écartés, même aucun, comme StatementReadLib::write() les pose
			'result' => ($source === Import::PDF and in_array($status, [Import::FULL, Import::PARTIAL, Import::NONE])) ? $result + ['coveredBy' => []] : $result,
		]);

		ImportLib::create($eImport);

		return $eImport;

	}

	/** Le fichier tel que `doImport` le reçoit dans `$_FILES`. */
	private function depositFile(string $content, string $filename, int $batch = 1): Import {

		$_FILES['statement'] = [
			'name' => $filename,
			'tmp_name' => $this->writePdf($content),
			'error' => UPLOAD_ERR_OK,
		];

		$eImport = ImportLib::importBankStatement($this->eStructure, $this->getBankAccount(), 'statement', $batch);

		unset($_FILES['statement']);

		return $eImport;

	}

	/**
	 * Sans `build()` : la désactivation d'un compte dont aucune opération n'est liée serait refusée
	 * (`BankAccount::status.transition`), et ces cas ne portent que sur la lecture du relevé.
	 */
	private function deactivate(BankAccount $eBankAccount): void {

		$eBankAccount = BankAccountLib::getById($eBankAccount['id']);
		$eBankAccount['status'] = BankAccount::INACTIVE;

		BankAccountLib::update($eBankAccount, ['status']);

	}

	private function treat(Import $eImport, \Closure $read, int $tries = 0): void {

		$eTask = new \queue\Task([
			'reference' => $this->eStructure['id'],
			'element' => $eImport['id'],
			'tries' => $tries,
		]);

		// La source de la lecture d'un PDF sans couche de texte, celui du décor
		StatementReadLib::treatByTask($eTask, fn() => [$read(), 'ocr']);

	}

	private function read(array $reading): Import {

		$eImport = $this->deposit();

		$this->treat($eImport, fn() => $reading);

		return ImportLib::getById($eImport['id']);

	}

	private function importOfx(string $from, string $to, string $name, float $amount): Import {

		$transaction = '
				<STMTTRN>
					<TRNTYPE>'.($amount < 0 ? 'DEBIT' : 'CREDIT').'
					<DTPOSTED>'.str_replace('-', '', $from).'
					<TRNAMT>'.number_format($amount, 2, '.', '').'
					<FITID>releve-ofx-'.uniqid().'
					<NAME>'.$name.'
				</STMTTRN>';

		$ofx = 'OFXHEADER:100
DATA:OFXSGML
VERSION:102
SECURITY:NONE
ENCODING:USASCII
CHARSET:1252
COMPRESSION:NONE
OLDFILEUID:NONE
NEWFILEUID:NONE

<OFX>
<BANKMSGSRSV1>
	<STMTTRNRS>
		<STMTRS>
			<CURDEF>EUR
			<BANKACCTFROM>
				<BANKID>99999
				<BRANCHID>00001
				<ACCTID>00000000001
				<ACCTTYPE>CHECKING
			</BANKACCTFROM>
			<BANKTRANLIST>
				<DTSTART>'.str_replace('-', '', $from).'000000
				<DTEND>'.str_replace('-', '', $to).'000000'.$transaction.'
			</BANKTRANLIST>
			<LEDGERBAL>
				<BALAMT>100.00
				<DTASOF>'.str_replace('-', '', $to).'
			</LEDGERBAL>
		</STMTRS>
	</STMTTRNRS>
</BANKMSGSRSV1>
</OFX>';

		$filepath = tempnam(sys_get_temp_dir(), 'ofx');
		file_put_contents($filepath, $ofx);

		new \FailWatch();

		$eImport = ImportLib::importFile($this->eStructure, $this->getBankAccount(), $filepath, 'releve.ofx');

		unlink($filepath);

		return ImportLib::getById($eImport['id']);

	}

	/** MySQL range les clés d'une colonne json par longueur : seul le contenu de chaque entrée se compare. */
	private function sortKeys(array $entries): array {

		return array_map(function(array $entry) {
			ksort($entry);
			return $entry;
		}, $entries);

	}

	private function getMediaStatus(string $hash): ?string {

		return \media\Media::model()
			->whereType('bank-statement')
			->whereHash($hash)
			->getValue('status');

	}

}
?>
