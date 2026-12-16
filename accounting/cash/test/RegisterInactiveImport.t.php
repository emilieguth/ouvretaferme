<?php
namespace cash;

/**
 * Une opération validée d'un cahier désactivé, qui n'est pas encore en comptabilité, n'y entre plus (décidé le
 * 2026-11-24, `CashLib::whereForAccounting()`). Elle reste dans le cahier avec sa signature, mais l'import ne la
 * propose plus, ne l'écrit plus, la clôture ne la réclame plus et la montre seulement, le livre des recettes ne
 * l'attend plus. Celle déjà importée reste en comptabilité. La synthèse de l'import ne liste plus le cahier, même
 * par ses opérations importées. La réactivation rend la première à l'import et le cahier à la synthèse.
 *
 * Le correctif du 27/09/2026 faisait l'inverse : la synthèse de l'import relisait les cahiers désactivés pour 239
 * lignes d'un cahier Stripe désactivé à la succession de son compte. Le parcours de reprise d'un cahier relié dit
 * désormais d'importer avant de désactiver (`RegisterUi::getBalanceMismatch()`).
 *
 * Lancement : dev/test package=cash file=RegisterInactiveImport
 */
class RegisterInactiveImportTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testInactiveRegisterLeavesAccounting(): void {

		$eFinancialYear = $this->getFinancialYearCurrent();

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert qui couvre le jour du test') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';
			$date = $eFinancialYear['startDate'];

			$eRegister = $this->createRegisterOpen(100.0, hasAccounts: TRUE);

			$eCashImported = $this->createValid($eRegister, $date, Cash::CREDIT, 7.0);
			$this->setImported($eCashImported);

			$this->createValid($eRegister, $date, Cash::CREDIT, 12.5);
			$this->createValid($eRegister, $date, Cash::DEBIT, 3.25);

			// Un second cahier sans aucune opération importée : la synthèse ne le liste que par ce qui reste à importer.
			// Son propre moyen et sans compte, deux cahiers actifs ne partageant ni l'un ni l'autre
			$eRegisterPending = $this->createRegisterOpen(50.0, $this->createMethod());
			$this->createValid($eRegisterPending, $date, Cash::CREDIT, 4.0);

			$this->assertEquals(2, $this->getTodo($eFinancialYear, $eRegister, $date), $label.'actif, le cahier a deux opérations à importer');
			$this->assertEquals(1, $this->getTodo($eFinancialYear, $eRegisterPending, $date), $label.'et le second une');
			// Le menu du cahier ne compte les opérations à importer qu'au livre des recettes (`RegisterLib::whereToImport()`)
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);
			$this->assertEquals($isCashReceipts ? 2 : 0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, $label.'et le menu du cahier les compte au livre des recettes');

			// Le second d'abord : le journal relu plus bas est celui du premier
			$eRegisterPending['status'] = Register::INACTIVE;
			RegisterLib::update($eRegisterPending, ['status']);

			$eRegister['status'] = Register::INACTIVE;
			RegisterLib::update($eRegister, ['status']);

			// La synthèse ne montre aucun cahier désactivé, ni comme source d'un mois, ni dans sa liste de cahiers,
			// même par une opération déjà importée, qui reste en comptabilité
			$this->assertEquals(NULL, $this->getTodo($eFinancialYear, $eRegister, $date), $label.'désactivé, le cahier qui a une opération importée n\'est plus dans la synthèse');
			$this->assertEquals(NULL, $this->getTodo($eFinancialYear, $eRegisterPending, $date), $label.'ni celui qui n\'a que des opérations non importées');
			$this->assertFalse($this->getSummaryRegisters($eFinancialYear)->offsetExists($eRegister['id']), $label.'la liste des cahiers de la synthèse n\'a pas le premier');
			$this->assertFalse($this->getSummaryRegisters($eFinancialYear)->offsetExists($eRegisterPending['id']), $label.'ni le second');
			$this->assertEquals(1, Cash::model()->whereRegister($eRegister)->whereAccountingHash('!=', NULL)->count(), $label.'l\'opération importée garde son empreinte');
			$this->assertEquals(0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, $label.'et du compte du menu');

			// Le nombre par sens est ce sur quoi l'écran et le journal accordent chaque montant
			// (`RegisterUi::getNotImportedAmounts()`), qui ne rend que du texte : c'est lui que le cas éprouve
			$this->assertEquals(
				['nCash' => 2, 'credit' => 12.5, 'nCredit' => 1, 'debit' => 3.25, 'nDebit' => 1, 'nValid' => 3],
				CashLib::getNotImportedTotals($eRegister),
				$label.'deux opérations restent hors de la comptabilité, une par sens, l\'importée n\'en est pas'
			);

			$this->assertEquals(0, CashLib::countWaitingAccountingImport($eFinancialYear['startDate'], $eFinancialYear['endDate'])->find(fn($eCash) => $eCash['register']->is($eRegister))->count(), $label.'la clôture ne les réclame plus');

			$cCashInactive = CashLib::countWaitingAccountingImport($eFinancialYear['startDate'], $eFinancialYear['endDate'], Register::INACTIVE)->find(fn($eCash) => $eCash['register']->is($eRegister));
			$this->assertEquals(1, $cCashInactive->count(), $label.'elle les montre par cahier désactivé');
			$this->assertEquals(2, (int)$cCashInactive->first()['operations'], $label.'avec leur nombre');

			$this->assertEquals(
				1,
				\cash\CashLib::whereForAccounting(Cash::model())->whereRegister($eRegister)->whereStatus(Cash::VALID)->whereSource('!=', Cash::INITIAL)->count(),
				$label.'la seule opération du cahier que la comptabilité reprend est l\'importée'
			);

			$this->import($date, $eRegister);

			$this->assertEquals(2, Cash::model()->whereRegister($eRegister)->whereStatus(Cash::VALID)->whereSource('!=', Cash::INITIAL)->whereAccountingHash(NULL)->count(), $label.'l\'import du mois ne les écrit pas');

			$eLog = $this->getLastLog(\securing\LogSetting::EVENT_CASH_REGISTER_DEACTIVATE);

			$this->assertEquals($eRegister['id'], $eLog['data']['register']['id'] ?? NULL, $label.'la désactivation est au journal');
			$this->assertEquals([2, 12.5, 1, 3.25, 1, 3], [$eLog['data']['nCash'], $eLog['data']['credit'], $eLog['data']['nCredit'], $eLog['data']['debit'], $eLog['data']['nDebit'], $eLog['data']['nValid']], $label.'avec le nombre et le montant, par sens, de ce qu\'elle sort de la comptabilité');
			$this->assertEquals(\securing\LogSetting::LOG_RETENTION_LEGAL, \securing\LogSetting::EVENTS[\securing\LogSetting::EVENT_CASH_REGISTER_DEACTIVATE][2], $label.'gardé dix ans');

			$eRegister = RegisterLib::getById($eRegister['id']);
			$this->assertTrue($eRegister->acceptReactivate(), $label.'aucun règlement n\'est pris ailleurs, le cahier se réactive');

			$eRegister['status'] = Register::ACTIVE;
			RegisterLib::update($eRegister, ['status']);

			$this->assertEquals(2, $this->getTodo($eFinancialYear, $eRegister, $date), $label.'réactivé, ses deux opérations sont de nouveau à importer');
			$this->assertEquals($eRegister['id'], $this->getLastLog(\securing\LogSetting::EVENT_CASH_REGISTER_REACTIVATE)['data']['register']['id'] ?? NULL, $label.'et la réactivation est au journal');

			$eRegisterPending = RegisterLib::getById($eRegisterPending['id']);
			$eRegisterPending['status'] = Register::ACTIVE;
			RegisterLib::update($eRegisterPending, ['status']);

			$this->assertEquals(1, $this->getTodo($eFinancialYear, $eRegisterPending, $date), $label.'réactivé, le second est de nouveau dans la synthèse, avec son opération à importer');
			$this->assertTrue($this->getSummaryRegisters($eFinancialYear)->offsetExists($eRegisterPending['id']), $label.'et dans sa liste de cahiers');

		});

	}

	private function createValid(Register $eRegister, string $date, string $type, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $type === Cash::CREDIT ? Cash::SELL_MANUAL : Cash::BUY_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'account' => new \account\Account(),
		]);

		CashLib::create($eCash);
		CashLib::validateUntilDate($eRegister, $date);

		return $eCash;

	}

	private function setImported(Cash $eCash): void {

		// Sans build() ni import : le cas pose une opération déjà en comptabilité, dont seule l'empreinte compte ici
		Cash::model()
			->whereId($eCash['id'])
			->update(['accountingHash' => str_repeat('a', 20)]);

	}

	private function getLastLog(string $event): \securing\Log {

		return \securing\Log::model()
			->select(['data'])
			->whereEvent($event)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function getFinancialYearCurrent(): \financialYear\FinancialYear {

		return \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->where('startDate', '<=', \Clock::date())
			->where('endDate', '>=', \Clock::date())
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->get();

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : le test éprouve les quatre régimes sur le même exercice, dont l'écran refuserait
		// de changer la tenue dès qu'il porte des écritures
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Comme la page d'import de la précomptabilité. */
	private function import(string $from, Register $eRegister): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getFinancialYearForDate($from, new \Collection());

		\preaccounting\ImportLib::do($eStructure, 'cash', substr($from, 0, 7).'-01', RegisterLib::getById($eRegister['id']));

	}

	/** Le nombre d'opérations à importer que la synthèse attribue au cahier, au mois de $date, ou NULL s'il n'y figure pas. */
	private function getTodo(\financialYear\FinancialYear $eFinancialYear, Register $eRegister, string $date): ?int {

		$summary = $this->getSummary($eFinancialYear);

		$source = array_find(
			$summary['months'][substr($date, 0, 7)]['sources'] ?? [],
			fn($source) => ($source['type'] === 'cash' and $source['eRegister']->is($eRegister))
		);

		return ($source === NULL) ? NULL : $source['todo'];

	}

	/** Les cahiers que la synthèse rend avec ses mois. */
	private function getSummaryRegisters(\financialYear\FinancialYear $eFinancialYear): \Collection {
		return $this->getSummary($eFinancialYear)['cRegister'];
	}

	private function getSummary(\financialYear\FinancialYear $eFinancialYear): array {

		// La page pose les exercices sur la structure avant tout appel (`CompanyLib::load()`), et la
		// synthèse les lit, à l'engagement pour dater ce qui peut entrer, et l'exercice courant pour juger
		// les comptes de ce qui manque : le décor fait de même.
		$this->eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		return \preaccounting\ResumeLib::getImportSummary($this->eStructure, $this->eStructure['eFinancialYear']);

	}

}
?>
