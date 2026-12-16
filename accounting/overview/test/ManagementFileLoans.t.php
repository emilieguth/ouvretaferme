<?php
namespace overview;

/**
 * L'état des emprunts de « L'endettement » (R92), la phrase des comptes d'emprunt sans emprunt saisi (R99) et la
 * porte du module (R98), tels que `ManagementFileLib::getLoanStatement()` les prépare et que `computePages()` les
 * pose sur les pages de l'endettement et des amortissements.
 *
 * Le jour du décor est le 23/10/2026, dans l'exercice du 01/01 au 31/12/2026 de la structure hôte, ce que chaque cas
 * vérifie avant de s'en servir. Les emprunts sont à 0 % pour que chaque capital restant dû se compte de tête :
 * - 24 000 € en 24 mensualités de 1 000 € à partir du 15/01/2026 : 12 payées au 31/12/2026, 12 000 € restent dus,
 *   dernière échéance le 15/12/2027 ;
 * - 6 000 € sans compte, en 12 mensualités de 500 € à partir du 15/07/2026 : 6 payées, 3 000 € restent dus, dernière
 *   échéance le 15/06/2027 (CL-104) ;
 * - 1 200 € débloqués le 31/12/2026, 12 mensualités de 100 € à partir du 15/01/2027 : rien de payé, 1 200 € restent
 *   dus, dernière échéance le 15/12/2027 (CL-73) ;
 * - une seule échéance de 3 000 € le 31/12/2026 : rien ne reste dû, l'emprunt n'est pas dans l'état (CL-74) ;
 * - débloqué le 01/01/2027 : dette de l'exercice suivant, absent ;
 * - envisagé : absent.
 * Total de l'état : 12 000 + 3 000 + 1 200 = 16 200 €.
 *
 * Le solde regardé sans emprunt saisi est celui des seuls comptes d'emprunts, 164 et 168 hors intérêts courus,
 * à-nouveaux compris, créditeur compté positif, et rien quand il est nul à l'euro (R99).
 *
 * L'état ne paraît qu'à qui peut lire les emprunts (`Loan::canRead()`), ce que la page pose (`testReadRight()`).
 *
 * Lancement : dev/test package=overview file=ManagementFileLoans
 */
class ManagementFileLoansTest extends \preaccounting\FecFixtureTest {

	/** Un compte d'emprunt que la structure hôte ne mouvemente pas, comme `\loan\GapTest`. */
	const ACCOUNT = '16470000';

	const START_DATE = '2026-01-01';
	const END_DATE = '2026-12-31';

	/**
	 * Deux emprunts à compte, un sans compte, et trois qui ne sont pas dans l'état : la collection, l'ordre de
	 * déblocage, le capital restant dû et la dernière échéance de chacun, le total. Une écriture au 164 prouve que le
	 * solde des comptes n'est pas lu quand un emprunt est saisi.
	 */
	public function testStatement(): void {

		if($this->start() === FALSE) {
			return;
		}

		$eLoanTractor = $this->createLoan();
		$eLoanGreenhouse = $this->createLoan([
			'name' => 'Prêt serre',
			'accountLabel' => '',
			'capital' => '6000',
			'releasedAt' => '2026-07-01',
			'firstDueAt' => '2026-07-15',
			'dues' => '12',
		]);
		$eLoanClosing = $this->createLoan([
			'name' => 'Prêt débloqué à la clôture',
			'capital' => '1200',
			'releasedAt' => self::END_DATE,
			'firstDueAt' => '2027-01-15',
			'dues' => '12',
		]);
		$this->createLoan([
			'name' => 'Prêt éteint à la clôture',
			'capital' => '3000',
			'firstDueAt' => self::END_DATE,
			'dues' => '1',
		]);
		$this->createLoan([
			'name' => 'Prêt débloqué le lendemain',
			'releasedAt' => '2027-01-01',
			'firstDueAt' => '2027-01-15',
		]);
		$this->createLoan([
			'name' => 'Prêt envisagé',
			'status' => \loan\Loan::PLANNED,
		]);

		$this->eachAccountingRegime(function(string $label) use($eLoanTractor, $eLoanGreenhouse, $eLoanClosing) {

			$this->write('emprunt', [['164', 'credit', 5000.0], ['512', 'debit', 5000.0]]);

			$statement = ManagementFileLib::getLoanStatement($this->getFinancialYear());

			$this->assertEquals([$eLoanTractor['id'], $eLoanGreenhouse['id'], $eLoanClosing['id']], array_keys($statement['loans']), $label.' : trois emprunts, par date de déblocage');
			$this->assertEquals($statement['cLoan']->getIds(), array_keys($statement['loans']), $label.' : la collection et les lignes portent les mêmes emprunts');

			$this->assertEquals([12000.0, 3000.0, 1200.0], array_map(fn(array $loan) => round($loan['remaining'], 2), array_values($statement['loans'])), $label.' : capital restant dû au 31/12/2026');
			$this->assertEquals(['2027-12-15', '2027-06-15', '2027-12-15'], array_column($statement['loans'], 'lastDueAt'), $label.' : dernière échéance');

			$this->assertEquals(16200.0, $statement['remaining'], $label.' : total du capital restant dû');
			$this->assertTrue($statement['hasWithoutAccount'], $label.' : un emprunt sans compte');
			$this->assertEquals(NULL, $statement['accountsBalance'], $label.' : le solde des comptes n\'est pas lu quand un emprunt est saisi');

		});

	}

	/** Les emprunts tous rattachés à un compte : aucun emprunt sans compte à dire (R97). */
	public function testAllWithAccount(): void {

		if($this->start() === FALSE) {
			return;
		}

		$this->createLoan();

		$statement = ManagementFileLib::getLoanStatement($this->getFinancialYear());

		$this->assertEquals(12000.0, $statement['remaining'], 'total d\'un seul emprunt');
		$this->assertFalse($statement['hasWithoutAccount'], 'aucun emprunt sans compte');

	}

	/**
	 * Aucun emprunt saisi : le solde de clôture des comptes d'emprunt, ou rien (R99, CL-67, CL-68).
	 * - rien d'écrit : rien ;
	 * - 5 000 au crédit du 164 : 5 000 ;
	 * - 5 000 au crédit du 164 puis remboursés : soldé, rien ;
	 * - 2 000 au crédit du 168 : 2 000 ;
	 * - 2 000 au crédit du 167, du 165 ou du 1675 seul : rien, aucun n'est un compte d'emprunts ;
	 * - 300 au débit du 169 seul, ou 50 au crédit du 1688 seul : rien, ni l'un ni l'autre ne porte de capital ;
	 * - 0,40 au crédit du 164 : nul à l'euro, rien ;
	 * - 5 000 en à-nouveau au 164, 2 000 au 168, et les 165, 167, 169 et 1688 : 7 000, les à-nouveaux comptés.
	 */
	public function testAccountsBalance(): void {

		if($this->start() === FALSE) {
			return;
		}

		$this->eachAccountingRegime(function(string $label) {

			$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : comptes d\'emprunt sans écriture');

			$this->write('emprunt', [['164', 'credit', 5000.0], ['512', 'debit', 5000.0]]);
			$this->assertEquals(5000.0, $this->getAccountsBalance(), $label.' : 164 créditeur');

			$this->write('remboursement', [['164', 'debit', 5000.0], ['512', 'credit', 5000.0]]);
			$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : 164 soldé');

			$this->deleteOperations();
			$this->write('emprunt', [['168', 'credit', 2000.0], ['512', 'debit', 2000.0]]);
			$this->assertEquals(2000.0, $this->getAccountsBalance(), $label.' : 168 créditeur');

			foreach(['167', '165', '1675'] as $class) {
				$this->deleteOperations();
				$this->write('avance', [[$class, 'credit', 2000.0], ['512', 'debit', 2000.0]]);
				$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : '.$class.' seul');
			}

			$this->deleteOperations();
			$this->write('prime', [['169', 'debit', 300.0], ['512', 'credit', 300.0]]);
			$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : 169 seul');

			$this->deleteOperations();
			$this->write('intérêts courus', [['1688', 'credit', 50.0], ['661', 'debit', 50.0]]);
			$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : 1688 seul');

			$this->deleteOperations();
			$this->write('reliquat', [['164', 'credit', 0.40], ['512', 'debit', 0.40]]);
			$this->assertEquals(NULL, $this->getAccountsBalance(), $label.' : 0,40 € nul à l\'euro');

			$this->deleteOperations();
			$this->write('à-nouveau', [['164', 'credit', 5000.0, TRUE], ['512', 'debit', 5000.0, TRUE]], opening: TRUE);
			$this->write('emprunt', [['168', 'credit', 2000.0], ['512', 'debit', 2000.0]]);
			$this->write('avance', [['165', 'credit', 400.0], ['167', 'credit', 600.0], ['512', 'debit', 1000.0]]);
			$this->write('prime', [['169', 'debit', 300.0], ['512', 'credit', 300.0]]);
			$this->write('intérêts courus', [['1688', 'credit', 50.0], ['661', 'debit', 50.0]]);
			$this->assertEquals(7000.0, $this->getAccountsBalance(), $label.' : à-nouveau du 164 et 168, sans le 165, le 167, le 169 ni le 1688');

		});

	}

	/**
	 * Les pages de l'endettement et des amortissements portent l'état, les autres rien ; le livre des recettes, qui
	 * n'a pas ces pages, rien non plus.
	 */
	public function testPages(): void {

		if($this->start() === FALSE) {
			return;
		}

		$eLoan = $this->createLoan();

		$pages = [ManagementFileLib::PAGE_YEAR, ManagementFileLib::PAGE_BALANCE, ManagementFileLib::PAGE_DEBT, ManagementFileLib::PAGE_PROJECTION, ManagementFileLib::PAGE_THRESHOLD];
		$managementFile = ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), $pages, TRUE);

		foreach([ManagementFileLib::PAGE_DEBT, ManagementFileLib::PAGE_PROJECTION] as $page) {
			$this->assertEquals([$eLoan['id']], array_keys($managementFile[$page]['loanStatement']['loans']), $page.' : l\'emprunt dans l\'état');
			$this->assertEquals(12000.0, $managementFile[$page]['loanStatement']['remaining'], $page.' : total');
		}

		foreach([ManagementFileLib::PAGE_YEAR, ManagementFileLib::PAGE_BALANCE, ManagementFileLib::PAGE_THRESHOLD] as $page) {
			$this->assertTrue(array_key_exists('loanStatement', $managementFile[$page]), $page.' : la clé est posée');
			$this->assertEquals(NULL, $managementFile[$page]['loanStatement'], $page.' : aucun état');
		}

		$managementFile = ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), $pages);

		foreach($pages as $page) {
			$this->assertEquals(NULL, $managementFile[$page]['loanStatement'], $page.', sans le droit de lire les emprunts : aucun état');
		}

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$managementFile = ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), ManagementFileLib::PAGES_CASH_RECEIPTS, TRUE);

		foreach(ManagementFileLib::PAGES_CASH_RECEIPTS as $page) {
			$this->assertTrue(array_key_exists('loanStatement', $managementFile[$page]), 'livre des recettes, '.$page.' : la clé est posée');
			$this->assertEquals(NULL, $managementFile[$page]['loanStatement'], 'livre des recettes, '.$page.' : aucun état');
		}

	}

	/**
	 * Le rendu de « L'endettement » : sans état (module fermé, R98) la page est celle sans emprunt ni solde
	 * (CL-67), octet pour octet, même quand un emprunt est saisi ; avec l'état, le nom de l'emprunt est échappé
	 * (CL-117), contrat que l'œil ne voit pas.
	 */
	public function testRender(): void {

		if($this->start() === FALSE) {
			return;
		}

		$name = 'Prêt <atelier> & « séchoir » d\'été n°2, 2026-2036';

		$eStructure = \structure\Structure::getConnected();
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$managementFileEmpty = $this->computeDebt();
		$this->assertEquals(NULL, $managementFileEmpty['loanStatement']['accountsBalance'], 'aucun emprunt et des comptes soldés');

		$html = $this->display($eStructure, $managementFileEmpty);
		$this->assertEquals($html, $this->display($eStructure, ['loanStatement' => NULL] + $managementFileEmpty), 'module fermé, la page sans emprunt ni solde');

		$this->createLoan(['name' => $name]);

		$managementFile = $this->computeDebt();
		$htmlLoan = $this->display($eStructure, $managementFile);

		$this->assertTrue(str_contains($htmlLoan, encode($name)), 'le nom échappé');
		$this->assertFalse(str_contains($htmlLoan, '<atelier>'), 'jamais le nom brut');

		$managementFile['loanStatement'] = NULL;
		$this->assertEquals($html, $this->display($eStructure, $managementFile), 'module fermé, emprunt saisi : la page sans emprunt ni solde');

	}

	/**
	 * Sans emprunt saisi, 17 000 € au crédit du 164 (R99) : le PDF, que la structure peut remettre à sa banque, ne
	 * garde que le solde, sans l'invitation ni le bouton de saisie (recette du 22/11/2026).
	 */
	public function testAccountsBalancePdf(): void {

		if($this->start() === FALSE) {
			return;
		}

		$this->write('emprunt', [['164', 'credit', 17000.0], ['512', 'debit', 17000.0]]);

		$eFinancialYear = $this->getFinancialYear();

		$eStructure = \structure\Structure::getConnected();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$pages = ManagementFileLib::getPages($eFinancialYear);
		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, $pages, TRUE);

		$this->assertEquals(17000.0, $managementFile[ManagementFileLib::PAGE_DEBT]['loanStatement']['accountsBalance'], 'aucun emprunt et 17 000 € au 164');

		$balance = s("Vos comptes d'emprunt indiquent {amount} à la clôture.", ['amount' => \util\TextUi::money(17000.0, precision: 0)]);
		$invitation = s("Saisissez vos emprunts pour voir le capital restant dû et les annuités à venir.");

		$pdf = new ManagementFileUi()->getPdf($eStructure, $eFinancialYear, $pages, $managementFile, []);
		$this->assertTrue(str_contains($pdf, $balance.'</div>'), 'PDF : le solde seul');
		$this->assertFalse(str_contains($pdf, $invitation), 'PDF : jamais l\'invitation à saisir');
		$this->assertFalse(str_contains($pdf, '/loan/:create'), 'PDF : jamais le bouton de saisie');

	}

	/**
	 * Le taux d'un emprunt recalé est celui qui court à la clôture, comme sur la fiche de l'emprunt
	 * (`LoanLib::prepareRead()`), et non celui du contrat : 2 % au contrat, 3 % depuis le recalage du 15/06/2026,
	 * et le recalage du 15/03/2027 n'y entre pas.
	 */
	public function testRate(): void {

		if($this->start() === FALSE) {
			return;
		}

		$eLoan = $this->createLoan(['rate' => '2']);
		$eLoanContract = $this->createLoan(['name' => 'Prêt sans recalage', 'rate' => '2.125']);

		$this->realign($eLoan, ['date' => '2026-06-15', 'capital' => '15000', 'rate' => '3']);
		$this->realign($eLoan, ['date' => '2027-03-15', 'capital' => '9000', 'rate' => '4']);

		$statement = ManagementFileLib::getLoanStatement($this->getFinancialYear());

		$this->assertEquals(2.0, $statement['loans'][$eLoan['id']]['eLoan']['rate'], 'le contrat garde son taux');
		$this->assertEquals(3.0, $statement['loans'][$eLoan['id']]['rate'], 'le taux recalé qui court à la clôture');
		$this->assertEquals(2.125, $statement['loans'][$eLoanContract['id']]['rate'], 'sans recalage, le taux du contrat');

	}

	/**
	 * Le total somme les capitaux exacts, comme les autres totaux du dossier (`compute()`), puis
	 * s'affiche à l'euro : deux emprunts de 1 001 € en deux mensualités, la première payée au 15/12/2026, doivent
	 * chacun 500,50 €, affichés 501 €, et le total vaut 1 001 €, pas la somme des lignes affichées.
	 */
	public function testTotalOfExactLines(): void {

		if($this->start() === FALSE) {
			return;
		}

		foreach(['Prêt de 1 001 €', 'Second prêt de 1 001 €'] as $name) {
			$this->createLoan([
				'name' => $name,
				'capital' => '1001',
				'releasedAt' => '2026-12-01',
				'firstDueAt' => '2026-12-15',
				'dues' => '2',
			]);
		}

		$statement = ManagementFileLib::getLoanStatement($this->getFinancialYear());

		$this->assertEquals([500.5, 500.5], array_map(fn(array $loan) => round($loan['remaining'], 2), array_values($statement['loans'])), 'chaque emprunt doit 500,50 €');
		$this->assertEquals(1001.0, $statement['remaining'], 'le total des capitaux exacts');

	}

	/**
	 * L'état ne paraît qu'à qui peut lire les emprunts (`Loan::canRead()`) : un membre qui n'a que l'analyse de la
	 * comptabilité ouvre le dossier sans l'état, comme si le module était fermé ; l'administrateur le voit. La page
	 * est jouée par `\Page::execute()` sur l'exercice 2025 clos, comme `\loan\OverviewScheduleTest`.
	 */
	public function testReadRight(): void {

		if($this->start() === FALSE) {
			return;
		}

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a son exercice 2025 clos') === FALSE) {
			return;
		}

		$eLoan = $this->createLoan(['releasedAt' => '2025-01-01', 'firstDueAt' => '2025-01-15']);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, $dataView), 'administrateur : le dossier s\'ouvre');
		$this->assertEquals([$eLoan['id']], array_keys($dataView->managementFile['loanStatement']['loans'] ?? []), 'administrateur : l\'état des emprunts');

		\structure\MemberLib::clearCache();
		\structure\MemberLib::getOnline()[$this->eStructure['id']]['role'] = new \structure\Role([
			'admin' => FALSE,
			'accounting' => \structure\Role::DENIED,
			'accountingAnalyze' => TRUE,
			'selling' => FALSE,
			'planning' => \structure\Role::DENIED,
			'productionAnalyze' => FALSE,
			'productionObserve' => FALSE,
			'commercialisationAnalyze' => FALSE,
		]);

		$this->assertFalse(new \loan\Loan()->canRead(), 'analyse seule : les emprunts ne se lisent pas');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage($eFinancialYear, $dataView), 'analyse seule : le dossier s\'ouvre');
		$this->assertEquals(NULL, $dataView->managementFile['loanStatement'], 'analyse seule : aucun état, la page d\'un module fermé');
		$this->assertFalse($dataView->loanCreate, 'analyse seule : aucun bouton de saisie');

		\structure\MemberLib::clearCache();

	}

	/**
	 * Le jour du décor, l'exercice qui le porte du 01/01 au 31/12/2026, sans écriture, ni emprunt saisi dans la
	 * structure hôte. L'administrateur est en ligne : un emprunt porte `createdBy`.
	 */
	private function start(): bool {

		$this->setClock('2026-10-23 12:00:00');
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();

		if(
			$this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear['startDate'] === self::START_DATE and $eFinancialYear['endDate'] === self::END_DATE, 'un exercice du 01/01 au 31/12/2026') === FALSE or
			$this->assertDecorPresent(\loan\LoanLib::getAll()->empty(), 'aucun emprunt saisi') === FALSE
		) {
			return FALSE;
		}

		$this->deleteOperations();

		return TRUE;

	}

	/**
	 * Les trois régimes à la partie double (§ 7) : engagement et trésorerie, assujettie ou non. Le livre des
	 * recettes n'a pas de compte 16 ; il est éprouvé par `testPages()`. Chaque tour repart d'un exercice sans écriture.
	 */
	private function eachAccountingRegime(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($scenario) {

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

				$this->setRegime($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);
				$this->deleteOperations();

				$scenario($accountingType.($hasVat ? ', assujettie' : ', non assujettie'));

			}

		});

	}

	/** Sans le Lib : le cas repart d'un exercice vide, ce que le produit ne fait que par la remise à zéro de toute la comptabilité ; le rollback rend les écritures. */
	private function deleteOperations(): void {
		\journal\Operation::model()->whereFinancialYear($this->getFinancialYear())->delete();
	}

	/**
	 * L'assujettissement du jour écrit sans `build()`, comme `ManagementFileDaysTest::setHasVat()` : l'état des
	 * emprunts ne dépend pas de la TVA, le cas le vérifie dans les deux, sans formulaire de configuration à valider.
	 */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

	}

	/** Un emprunt par le formulaire de création, `build()` puis `LoanLib::create()`, comme `\loan\GapTest`. */
	private function createLoan(array $input = []): \loan\Loan {

		$eLoan = new \loan\Loan(['eFinancialYear' => \loan\LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(\loan\LoanLib::getPropertiesCreate()($eLoan), $input + [
			'name' => 'Prêt tracteur',
			'status' => \loan\Loan::SIGNED,
			'accountLabel' => self::ACCOUNT,
			'capital' => '24000',
			'releasedAt' => self::START_DATE,
			'firstDueAt' => '2026-01-15',
			'frequency' => \loan\Loan::MONTHLY,
			'dues' => '24',
			'rate' => '0',
			'method' => \loan\Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		\loan\LoanLib::create($eLoan);

		return $eLoan;

	}

	/** Un recalage posté comme le formulaire le poste, comme `\loan\LoanTest::realign()`. */
	private function realign(\loan\Loan $eLoan, array $input): void {

		$eRealignment = new \loan\Realignment(['id' => NULL]);
		$eRealignment['loan'] = \loan\LoanLib::getById($eLoan['id']);

		$fw = new \FailWatch();

		$eRealignment->build(\loan\RealignmentLib::getPropertiesCreate(), $input + ['date' => '', 'capital' => '', 'rate' => '', 'dues' => '']);

		$this->assertTrue($fw->ok(), 'le recalage s\'enregistre sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		\loan\RealignmentLib::create($eRealignment);

	}

	/** La page « L'endettement » du dossier de gestion, jouée comme `\loan\OverviewScheduleTest::executePage()`. */
	private function executePage(\financialYear\FinancialYear $eFinancialYear, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$request = ['view' => 'dossier-de-gestion', 'page' => ManagementFileLib::PAGE_DEBT, 'financialYear' => (string)$eFinancialYear['id'], 'structure' => (string)$this->eStructure['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		ob_start();

		try {
			\Page::execute([['overview/index', '/@/etats-financiers/{view}', [], NULL]], new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function getAccountsBalance(): ?float {
		return ManagementFileLib::getLoanStatement($this->getFinancialYear())['accountsBalance'];
	}

	private function computeDebt(): array {
		return ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), [ManagementFileLib::PAGE_DEBT], TRUE)[ManagementFileLib::PAGE_DEBT];
	}

	private function display(\structure\Structure $eStructure, array $managementFile): string {
		return new ManagementFileUi()->display($eStructure, $managementFile, ManagementFileLib::PAGES, ManagementFileLib::PAGE_DEBT, FALSE);
	}

	/**
	 * L'écriture sous un seul hash, au jour du décor, comme `ManagementFileDaysTest::write()` ; une écriture
	 * d'ouverture se date du premier jour de l'exercice sous la lettre des à-nouveaux. Une ligne dont le quatrième
	 * élément est vrai est une ligne du report des soldes.
	 */
	private function write(string $name, array $lines, bool $opening = FALSE): void {

		$eFinancialYear = $this->getFinancialYear();

		$date = $opening ? $eFinancialYear['startDate'] : \Clock::date();
		$hash = \journal\OperationLib::generateHash($opening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $line) {

			[$class, $type, $amount] = $line;

			$this->openAccount($class, 'Compte '.$class.' du décor');

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'TEST '.$name,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => match($type) {
					'debit' => \journal\Operation::DEBIT,
					'credit' => \journal\Operation::CREDIT,
				},
				'vatRate' => 0,
			]);

			if($line[3] ?? FALSE) {
				// Sans build() : seul le report des soldes de l'ouverture pose `isOpening`, aucun formulaire ne le porte ; le rollback le défait
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

	}

}
?>
