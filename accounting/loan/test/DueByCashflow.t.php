<?php
namespace loan;

/**
 * L'échéance d'emprunt reconnue dans un débit bancaire (lot 2 du prévisionnel, bout 6b) : les cinq formes
 * d'un prélèvement, l'appariement d'une part avec sa part complémentaire, l'unicité sur tous les emprunts du
 * compte, la trame qui en sort, le panneau qui la propose et la fiche qui montre le débit rapproché.
 *
 * Les montants se lisent sur le tableau de chaque emprunt (`ScheduleLib::computeTable()`), éprouvé à part
 * par Schedule : un débit du décor vaut une forme de la ligne qu'il paie, au centime.
 *
 * Lancement : dev/test package=loan file=DueByCashflow
 */
class DueByCashflowTest extends \account\AccountingTest {

	/** L'échéance éprouvée, au jour figé du test. */
	const DUE_DATE = '2026-10-15';

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;

	private \bank\BankAccount $eBankAccount;
	private \thirdParty\ThirdParty $eThirdParty;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		$this->setClock('2026-10-22 12:00:00');

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);

		$this->eBankAccount = $this->createBankAccount('Compte des prélèvements');
		$this->eThirdParty = $this->createThirdParty('Banque des emprunts '.uniqid());

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		parent::tearDown();

	}

	/** L'échéance entière, sous chaque régime : reconnue en comptabilité, jamais au livre des recettes. */
	public function testTheWholeDue(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$eCashflow = $this->createCashflow(self::DUE_DATE, -$due['total']);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eLoan, $due, $eCashflow) {

			$this->setAccountingMode($accountingMode);
			$this->setHasVat($hasVat);

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$match = DueLib::getByCashflow($eCashflow, $due['total'], $this->getFinancialYear());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $match, $regime.' : le livre des recettes n\'a pas de compte d\'emprunt, rien n\'est reconnu');
				return;
			}

			$this->assertEquals([$eLoan['id'], $due['position'], DueLib::TOTAL], $this->summarize($match), $regime.' : l\'échéance entière');

			$cOperation = $this->replay($match, $eCashflow, $due['total']);

			$this->assertEquals([
				['16400000', $due['principal']],
				['66120000', $due['interest']],
			], $this->flatten($cOperation), $regime.' : le capital sur le compte de l\'emprunt, les intérêts en 6612, l\'assurance nulle sautée');
			$this->assertEquals($due['total'], round($cOperation->sum('amount'), 2), $regime.' : la grille égale le débit');
			$this->assertEquals([$this->eThirdParty['id']], array_unique($cOperation->makeArray(fn($eOperation) => $eOperation['thirdParty']['id'])), $regime.' : avec le tiers de l\'emprunt');

		});

	}

	/** Capital et intérêts en deux débits : chacun reçoit sa part, et ne la reçoit pas seul. */
	public function testTheSeparateParts(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$eCashflowPrincipal = $this->createCashflow('2026-10-14', -$due['principal']);

		$this->assertEquals([], $this->match($eCashflowPrincipal, $due['principal']), 'le capital sans les intérêts débités n\'est pas reconnu');

		$eCashflowInterest = $this->createCashflow('2026-10-16', -$due['interest']);

		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::PRINCIPAL], $this->summarize($this->match($eCashflowPrincipal, $due['principal'])), 'le capital, une fois les intérêts débités');
		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::INTEREST], $this->summarize($this->match($eCashflowInterest, $due['interest'])), 'les intérêts, le capital débité');

		$this->assertEquals([['16400000', $due['principal']]], $this->flatten($this->replay($this->match($eCashflowPrincipal, $due['principal']), $eCashflowPrincipal, $due['principal'])), 'une ligne de capital égale au débit');
		$this->assertEquals([['66120000', $due['interest']]], $this->flatten($this->replay($this->match($eCashflowInterest, $due['interest']), $eCashflowInterest, $due['interest'])), 'une ligne d\'intérêts égale au débit');

		// Sans build() : le débit est seulement retiré, comme le fait la suppression d'un import
		\bank\Cashflow::model()->update($eCashflowInterest, ['status' => \bank\Cashflow::DELETED]);

		$this->assertEquals([], $this->match($eCashflowPrincipal, $due['principal']), 'un débit supprimé n\'apparie plus rien');

	}

	/** L'assurance accompagne le capital, puis les intérêts, et jamais seule. */
	public function testTheInsurance(): void {

		$eLoan = $this->create(['insurance' => '12.5']);
		$due = $this->getDue($eLoan);

		$withPrincipal = round($due['principal'] + $due['insurance'], 2);
		$withInterest = round($due['interest'] + $due['insurance'], 2);

		$eCashflowPrincipal = $this->createCashflow(self::DUE_DATE, -$withPrincipal);
		$eCashflowInterest = $this->createCashflow(self::DUE_DATE, -$due['interest']);

		$match = $this->match($eCashflowPrincipal, $withPrincipal);
		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::PRINCIPAL_INSURANCE], $this->summarize($match), 'le capital avec l\'assurance');
		$this->assertEquals([['16400000', $due['principal']], ['61680000', 12.5]], $this->flatten($this->replay($match, $eCashflowPrincipal, $withPrincipal)), 'l\'assurance en 6168, le capital prend le reste');
		$this->assertEquals(DueLib::INTEREST, $this->match($eCashflowInterest, $due['interest'])['part'], 'les intérêts appariés au capital avec l\'assurance');

		$eLoanOther = $this->create(['insurance' => '12.5', 'bankAccount' => $this->createBankAccount('Autre compte')['id']]);

		$eCashflowPrincipalOther = $this->createCashflow(self::DUE_DATE, -$due['principal'], $eLoanOther['bankAccount']);
		$eCashflowInterestOther = $this->createCashflow(self::DUE_DATE, -$withInterest, $eLoanOther['bankAccount']);

		$match = $this->match($eCashflowInterestOther, $withInterest);
		$this->assertEquals([$eLoanOther['id'], $due['position'], DueLib::INTEREST_INSURANCE], $this->summarize($match), 'les intérêts avec l\'assurance');
		$this->assertEquals([['66120000', $due['interest']], ['61680000', 12.5]], $this->flatten($this->replay($match, $eCashflowInterestOther, $withInterest)), 'l\'assurance en 6168, les intérêts prennent le reste');
		$this->assertEquals(DueLib::PRINCIPAL, $this->match($eCashflowPrincipalOther, $due['principal'])['part'], 'le capital apparié aux intérêts avec l\'assurance');

		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -12.5), 12.5), 'l\'assurance seule n\'est jamais reconnue');

	}

	/** Dix jours au plus entre l'échéance et le débit. */
	public function testTheWindow(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$this->assertEquals(DueLib::TOTAL, $this->match($this->createCashflow('2026-10-25', -$due['total']), $due['total'])['part'], 'dix jours après');
		$this->assertEquals(DueLib::TOTAL, $this->match($this->createCashflow('2026-10-05', -$due['total']), $due['total'])['part'], 'dix jours avant');
		$this->assertEquals([], $this->match($this->createCashflow('2026-10-26', -$due['total']), $due['total']), 'onze jours après, rien');
		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -round($due['total'] - 0.01, 2)), round($due['total'] - 0.01, 2)), 'un centime d\'écart, rien (CL-22)');

	}

	/** La part complémentaire se cherche dans la fenêtre de l'échéance, jusqu'à vingt jours du débit jugé. */
	public function testTheComplementWindow(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$eCashflowPrincipal = $this->createCashflow('2026-10-14', -$due['principal']);
		$this->createCashflow('2026-10-27', -$due['interest']);

		$this->assertEquals([], $this->match($eCashflowPrincipal, $due['principal']), 'les intérêts débités douze jours après l\'échéance ne la complètent pas');

		$eLoanFar = $this->create(['name' => 'Prêt aux deux bords', 'bankAccount' => $this->createBankAccount('Compte aux deux bords')['id']]);
		$dueFar = $this->getDue($eLoanFar);

		$eCashflowPrincipalFar = $this->createCashflow('2026-10-05', -$dueFar['principal'], $eLoanFar['bankAccount']);
		$this->createCashflow('2026-10-25', -$dueFar['interest'], $eLoanFar['bankAccount']);

		$this->assertEquals([$eLoanFar['id'], $dueFar['position'], DueLib::PRINCIPAL], $this->summarize($this->match($eCashflowPrincipalFar, $dueFar['principal'])), 'le capital dix jours avant, les intérêts dix jours après, vingt jours entre les deux débits');

	}

	/** Capital, intérêts et assurance en trois débits : chaque part se reconnaît une fois les deux autres débitées. */
	public function testTheThreeDebits(): void {

		$eLoan = $this->create(['insurance' => '12.5']);
		$due = $this->getDue($eLoan);

		$eCashflowPrincipal = $this->createCashflow(self::DUE_DATE, -$due['principal']);
		$eCashflowInterest = $this->createCashflow(self::DUE_DATE, -$due['interest']);

		$this->assertEquals([], $this->match($eCashflowPrincipal, $due['principal']), 'le capital, les intérêts débités sans l\'assurance, rien');

		$this->createCashflow('2026-10-16', -12.5);

		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::PRINCIPAL], $this->summarize($this->match($eCashflowPrincipal, $due['principal'])), 'le capital, intérêts et assurance débités chacun à part');
		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::INTEREST], $this->summarize($this->match($eCashflowInterest, $due['interest'])), 'les intérêts, capital et assurance débités chacun à part');
		$this->assertEquals([['16400000', $due['principal']]], $this->flatten($this->replay($this->match($eCashflowPrincipal, $due['principal']), $eCashflowPrincipal, $due['principal'])), 'le capital seul, l\'assurance restant à son débit');

		$eLoanTwin = $this->create(['name' => 'Prêt aux parts égales', 'insurance' => (string)$due['interest'], 'bankAccount' => $this->createBankAccount('Compte aux parts égales')['id']]);
		$dueTwin = $this->getDue($eLoanTwin);

		$this->assertEquals($dueTwin['interest'], $dueTwin['insurance'], 'le décor : une assurance égale aux intérêts');

		$eCashflowPrincipalTwin = $this->createCashflow(self::DUE_DATE, -$dueTwin['principal'], $eLoanTwin['bankAccount']);
		$this->createCashflow(self::DUE_DATE, -$dueTwin['interest'], $eLoanTwin['bankAccount']);

		$this->assertEquals([], $this->match($eCashflowPrincipalTwin, $dueTwin['principal']), 'un seul débit pour deux parts égales, rien');

		$this->createCashflow(self::DUE_DATE, -$dueTwin['insurance'], $eLoanTwin['bankAccount']);

		$this->assertEquals(DueLib::PRINCIPAL, $this->match($eCashflowPrincipalTwin, $dueTwin['principal'])['part'], 'deux débits pour deux parts égales');

	}

	/** En différé partiel, les intérêts seuls attendent l'assurance qui les accompagne. */
	public function testThePartialDeferralInsurance(): void {

		$eLoan = $this->create(['releasedAt' => '2026-08-01', 'firstDueAt' => '2026-09-15', 'deferral' => '6', 'deferralType' => Loan::PARTIAL, 'insurance' => '8']);
		$due = $this->getDue($eLoan);

		$this->assertEquals(0.0, $due['principal'], 'le décor : une échéance de différé partiel');

		$eCashflowInterest = $this->createCashflow(self::DUE_DATE, -$due['interest']);

		$this->assertEquals([], $this->match($eCashflowInterest, $due['interest']), 'les intérêts sans l\'assurance débitée, rien');

		$this->createCashflow(self::DUE_DATE, -8.0);

		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::INTEREST], $this->summarize($this->match($eCashflowInterest, $due['interest'])), 'les intérêts, l\'assurance débitée à côté');

	}

	/** Deux correspondances sur le compte, rien. */
	public function testTheCollisions(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		// Les intérêts de l'un égaux au capital de l'autre : un capital constant de cent échéances
		$eLoanOther = $this->create([
			'name' => 'Prêt matériel',
			'capital' => (string)round($due['interest'] * 100, 2),
			'releasedAt' => '2026-09-01',
			'firstDueAt' => self::DUE_DATE,
			'dues' => '100',
			'rate' => '3',
			'method' => Loan::CONSTANT_PRINCIPAL,
		]);
		$dueOther = $this->getDue($eLoanOther);

		$this->assertEquals($due['interest'], $dueOther['principal'], 'le décor : le capital de l\'un vaut les intérêts de l\'autre');

		$this->createCashflow(self::DUE_DATE, -$due['principal']);
		$this->createCashflow(self::DUE_DATE, -$dueOther['interest']);
		$eCashflow = $this->createCashflow(self::DUE_DATE, -$due['interest']);

		$this->assertEquals([], $this->match($eCashflow, $due['interest']), 'intérêts de l\'un ou capital de l\'autre, rien');

		$eLoanTwin = $this->create();
		$eCashflowTotal = $this->createCashflow(self::DUE_DATE, -$due['total']);

		$this->assertEquals([], $this->match($eCashflowTotal, $due['total']), 'deux emprunts identiques, rien');

		Loan::model()->update($eLoanTwin, ['bankAccount' => $this->createBankAccount('Compte du jumeau')]);

		$this->assertEquals($eLoan['id'], $this->match($eCashflowTotal, $due['total'])['eLoan']['id'], 'le jumeau prélevé ailleurs, l\'emprunt du compte');

	}

	/**
	 * Les trois prêts d'une structure, aux parts prélevées à part vers le 15 (mesure du 2026-10-26) : des intérêts de
	 * quelques centimes, qu'aucun débit isolé du même montant ne doit prendre pour une part.
	 */
	public function testTheSmallInterests(): void {

		$cLoan = new \Collection([
			$this->create(['name' => 'Prêt A', 'capital' => '1200', 'dues' => '12', 'rate' => '0.5', 'releasedAt' => '2026-06-01', 'firstDueAt' => '2026-07-15']),
			$this->create(['name' => 'Prêt B', 'capital' => '4800', 'dues' => '36', 'rate' => '1.8', 'releasedAt' => '2026-06-01', 'firstDueAt' => '2026-07-15']),
			$this->create(['name' => 'Prêt C', 'capital' => '9000', 'dues' => '48', 'rate' => '1.6', 'releasedAt' => '2026-06-01', 'firstDueAt' => '2026-07-15']),
		]);

		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -$this->getDue($cLoan->first())['interest']), $this->getDue($cLoan->first())['interest']), 'les intérêts du prêt A, débités seuls comme des frais, rien');

		$cashflows = [];

		foreach($cLoan as $eLoan) {

			$due = $this->getDue($eLoan);

			$cashflows[] = [$eLoan, DueLib::PRINCIPAL, $this->createCashflow(self::DUE_DATE, -$due['principal']), $due['principal']];
			$cashflows[] = [$eLoan, DueLib::INTEREST, $this->createCashflow(self::DUE_DATE, -$due['interest']), $due['interest']];

		}

		foreach($cashflows as [$eLoan, $part, $eCashflow, $amount]) {

			$match = $this->match($eCashflow, $amount);

			$this->assertEquals([$eLoan['id'], $part], ($match === []) ? [] : [$match['eLoan']['id'], $match['part']], $eLoan['name'].', '.$part);

		}

	}

	/** Un capital nul ne demande pas d'appariement, et le solde se paie en une fois. */
	public function testTheDeferralAndTheSettlement(): void {

		$eLoan = $this->create(['releasedAt' => '2026-08-01', 'firstDueAt' => '2026-09-15', 'deferral' => '6', 'deferralType' => Loan::PARTIAL]);
		$due = $this->getDue($eLoan);

		$this->assertEquals(0.0, $due['principal'], 'le décor : une échéance de différé partiel');

		$eCashflow = $this->createCashflow(self::DUE_DATE, -$due['interest']);
		$match = $this->match($eCashflow, $due['interest']);

		$this->assertEquals(DueLib::TOTAL, $match['part'], 'les intérêts seuls sont l\'échéance entière');
		$this->assertEquals([['66120000', $due['interest']]], $this->flatten($this->replay($match, $eCashflow, $due['interest'])), 'une ligne d\'intérêts');

		$eLoanTotal = $this->create(['name' => 'Prêt différé', 'releasedAt' => '2026-08-01', 'firstDueAt' => '2026-09-15', 'deferral' => '6', 'deferralType' => Loan::TOTAL, 'insurance' => '8']);

		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -8.0), 8.0), 'un différé total ne prélève que l\'assurance : rien');

		$eLoanSettled = LoanLib::getById($this->create(['name' => 'Prêt soldé', 'bankAccount' => $this->createBankAccount('Compte du solde')['id']])['id']);
		// Sans build() : le solde passe par sa propre action, éprouvée par Loan ; le cas n'éprouve que sa ligne
		Loan::model()->update($eLoanSettled, ['endedAt' => '2026-10-20']);

		$table = ScheduleLib::computeTable(LoanLib::getById($eLoanSettled['id']), new \Collection());
		$settlement = $table[array_key_last($table)];

		$eCashflowSettled = $this->createCashflow('2026-10-20', -$settlement['total'], $eLoanSettled['bankAccount']);
		$match = $this->match($eCashflowSettled, $settlement['total']);

		$this->assertTrue($settlement['settlement'], 'le décor : la ligne de solde');
		$this->assertEquals(DueLib::TOTAL, $match['part'], 'le solde, l\'échéance entière');
		$this->assertEquals([['16400000', $settlement['total']]], $this->flatten($this->replay($match, $eCashflowSettled, $settlement['total'])), 'tout au capital');

		$this->assertEquals(LoanLib::getById($eLoanTotal['id'])['id'], $eLoanTotal['id'], 'le différé total reste un emprunt du compte');

	}

	/** Ce qui ne propose jamais rien. */
	public function testTheExclusions(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, $due['total']), $due['total']), 'un crédit');

		Loan::model()->update($eLoan, ['status' => Loan::PLANNED]);
		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -$due['total']), $due['total']), 'un emprunt envisagé');

		$eLoanOther = $this->create(['bankAccount' => '']);
		$this->assertEquals([], $this->match($this->createCashflow(self::DUE_DATE, -$this->getDue($eLoanOther)['total']), $due['total']), 'un emprunt sans compte des prélèvements');

	}

	/**
	 * Q4 : le compte d'intérêts déjà employé pour cet emprunt sur l'exercice, dans une pièce qui porte son
	 * compte de capital ; à défaut, celui de la trame livrée.
	 */
	public function testTheInterestAccount(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);
		$eFinancialYear = $this->getFinancialYear();

		$this->assertEquals('66120000', $this->getPatternLabels($eLoan, $due)[1], 'la trame livrée, sans écriture');

		$hash = \journal\OperationLib::generateHash();

		foreach([['16400000', '164'], ['66110000', '6611']] as [$accountLabel, $accountNumber]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'account' => \account\AccountLib::askByClass($accountNumber, $eFinancialYear),
				'accountLabel' => $accountLabel,
				'date' => '2026-09-15',
				'description' => 'Échéance de septembre',
				'type' => \journal\Operation::DEBIT,
				'amount' => 10.0,
			]);

			// Sans build() : l'écriture n'est que le décor d'une pièce passée, que le cas lit sans l'écrire
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		$this->assertEquals('66110000', $this->getPatternLabels($eLoan, $due)[1], 'le 6611 déjà écrit avec le 164');

	}

	/**
	 * Le panneau prérempli, le justificatif qui passe devant quand on le demande, puis l'enregistrement de la
	 * grille par `doAllocate`, inchangé, et la fiche qui montre le débit rapproché.
	 */
	public function testThePanel(): void {

		$eLoan = $this->create();
		$due = $this->getDue($eLoan);

		$eCashflow = $this->createCashflow(self::DUE_DATE, -$due['total']);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'bank/cashflow:allocate', ['id' => $eCashflow['id']], $dataView), 'le panneau s\'ouvre');
		$this->assertEquals([$eLoan['id'], $due['position'], DueLib::TOTAL], $this->summarize($dataView->loanDue), 'il propose l\'échéance');
		$this->assertEquals([['16400000', $due['principal']], ['66120000', $due['interest']]], $this->flatten($dataView->cPatternOperation), 'la grille de l\'échéance');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'bank/cashflow:allocate', ['id' => $eCashflow['id'], 'proof' => 'used'], $dataView), 'le justificatif demandé');
		$this->assertEquals([], $dataView->loanDue, 'passe devant l\'échéance');

		$this->assertEquals(\ViewAction::class, $this->executePage('GET', 'bank/cashflow:allocate', ['id' => $eCashflow['id']], $dataView), 'le panneau rouvert');

		$cOperation = $dataView->cPatternOperation;
		$eMethod = \bank\BankFixtureTest::createTransferMethod($this->eStructure);

		$input = [
			'id' => $eCashflow['id'],
			'financialYear' => $this->getFinancialYear()['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
		];

		$index = 0;

		foreach($cOperation as $eOperation) {

			$input['date'][$index] = $eCashflow['date'];
			$input['accountNumber'][$index] = $eOperation['accountNumber'];
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['description'][$index] = $eOperation['description'];
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = $eOperation['thirdParty']['id'];
			$input['type'][$index] = $eOperation['type'];
			$input['amount'][$index] = $eOperation['amount'];
			$input['vatRate'][$index] = '0';
			$input['vatValue'][$index] = '0';

			$index++;

		}

		$result = $this->executePage('POST', 'bank/cashflow:doAllocate', $input);

		$this->assertEquals(\ReloadAction::class, $result, 'la grille s\'enregistre');

		$cOperationWritten = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereId('IN', new \journal\OperationCashflowModel()->select('operation')->whereCashflow($eCashflow)->getSql())
			->getCollection();

		$balance = round($cOperationWritten->sum(fn($eOperation) => ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']), 2);

		$this->assertEquals(0.0, $balance, 'des écritures équilibrées');
		$this->assertEquals(3, $cOperationWritten->count(), 'le capital, les intérêts et la banque');

		$eLoanRead = LoanLib::getById($eLoan['id']);
		LoanLib::prepareRead($eLoanRead, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		$cCashflow = new \Collection();

		foreach($eLoanRead['years'] as $values) {
			foreach($values['rows'] as $row) {
				if($row['position'] === $due['position']) {
					$cCashflow = $row['cCashflow'];
				}
			}
		}

		$this->assertEquals([$eCashflow['id']], $cCashflow->getIds(), 'la fiche montre le débit rapproché sur son échéance');

	}

	private function create(array $input = []): Loan {

		$input += [
			'name' => 'Prêt principal',
			'status' => Loan::SIGNED,
			'accountLabel' => '164',
			'bankAccount' => (string)$this->eBankAccount['id'],
			'thirdParty' => (string)$this->eThirdParty['id'],
			'capital' => '20000',
			'releasedAt' => '2024-03-01',
			'firstDueAt' => '2024-04-15',
			'frequency' => Loan::MONTHLY,
			'dues' => '96',
			'rate' => '4.5',
			'method' => Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		];

		$fw = new \FailWatch();

		$eLoan = new Loan(['eFinancialYear' => LoanLib::getFinancialYear(\structure\Structure::getConnected())]);
		$eLoan->build(LoanLib::getPropertiesCreate()($eLoan), $input);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus ('.implode(', ', array_column($fw->get(), 1)).')');

		LoanLib::create($eLoan);

		return LoanLib::getById($eLoan['id']);

	}

	/** La ligne du tableau à l'échéance éprouvée. */
	private function getDue(Loan $eLoan): array {

		foreach(ScheduleLib::computeTable(LoanLib::getById($eLoan['id']), new \Collection()) as $row) {
			if($row['date'] === self::DUE_DATE) {
				return $row;
			}
		}

		throw new \Exception('Aucune échéance au '.self::DUE_DATE);

	}

	private function match(\bank\Cashflow $eCashflow, float $amount): array {
		return DueLib::getByCashflow(\bank\CashflowLib::getById($eCashflow['id']), $amount, $this->getFinancialYear());
	}

	private function summarize(array $match): array {
		return ($match === []) ? [] : [$match['eLoan']['id'], $match['due']['position'], $match['part']];
	}

	private function replay(array $match, \bank\Cashflow $eCashflow, float $amount): \Collection {

		return \journal\PatternLib::replay(
			DueLib::getPattern($match['eLoan'], $match['due'], $match['part'], $this->getFinancialYear()),
			$amount,
			'PRLV ECHEANCE PRET',
			$eCashflow['date'],
			$this->getFinancialYear()
		);

	}

	private function flatten(\Collection $cOperation): array {
		return array_values($cOperation->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['accountLabel'], $eOperation['amount']]));
	}

	private function getPatternLabels(Loan $eLoan, array $due): array {
		return array_values(DueLib::getPattern($eLoan, $due, DueLib::TOTAL, $this->getFinancialYear())['cPatternLine']->getColumn('accountLabel'));
	}

	private function getFinancialYear(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(self::DUE_DATE);
	}

	private function setAccountingMode(string $accountingMode): void {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			// Sans build() : le régime d'un exercice ne se change pas par un formulaire, le test pose le cas qu'il éprouve
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode]);
		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	private function setHasVat(bool $hasVat): void {

		// Sans `build()`, qui demanderait le reste des réglages de TVA : seul compte ici l'assujettissement
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function createBankAccount(string $description): \bank\BankAccount {

		$eBankAccount = new \bank\BankAccount([
			'description' => $description.' '.uniqid(),
			'status' => \bank\BankAccount::ACTIVE,
			'accountNumber' => '512',
		]);

		// Sans build() : le compte n'est que le décor du cas
		\bank\BankAccountLib::create($eBankAccount);

		return $eBankAccount;

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name]);

		// Sans build() : il ne vérifierait que le nom, requis et unique, que le cas choisit hors du décor
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createCashflow(string $date, float $amount, \bank\BankAccount $eBankAccount = new \bank\BankAccount()): \bank\Cashflow {

		$eBankAccount = $eBankAccount->empty() ? $this->eBankAccount : $eBankAccount;

		$eCashflow = new \bank\Cashflow([
			'date' => $date,
			'bookingDate' => $date,
			'type' => ($amount >= 0) ? \bank\Cashflow::CREDIT : \bank\Cashflow::DEBIT,
			'amount' => $amount,
			'memo' => 'PRLV ECHEANCE PRET',
			'fitid' => 'TEST-'.uniqid(),
			'account' => $eBankAccount,
			'import' => \bank\BankFixtureTest::createImport($eBankAccount),
		]);

		// Sans build() : une opération bancaire naît d'un import, jamais d'un formulaire
		\bank\CashflowLib::create($eCashflow);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	/** La requête jouée par `\Page::execute()`, comme `LoanTest::executePage()`. */
	private function executePage(string $method, string $path, array $input, \stdClass &$dataView = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$cast = function(mixed $value) use (&$cast): array|string {
			return is_array($value) ? array_map($cast, $value) : (string)$value;
		};
		$request = array_map($cast, $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $request];
		}
		$_REQUEST = $request;

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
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

}
?>
