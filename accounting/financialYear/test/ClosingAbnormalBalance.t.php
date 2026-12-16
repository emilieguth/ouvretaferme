<?php
namespace financialYear;

/**
 * Le point des comptes fournisseurs et clients à l'envers ne demande un geste que si une écriture du
 * compte et du tiers en cause se modifie encore : une écriture numérotée est validée, et le point
 * passe pour information avec un conseil pour les prochaines saisies. Une ligne sans tiers se juge
 * sur son compte exact, jamais sur les écritures d'un tiers du même compte.
 *
 * Sur F1, exercice 2026 en clôture, sur des comptes 4017 et 4117 que F1 ne porte pas. Le point
 * n'existe pas au livre des recettes.
 *
 * Lancement : dev/test package=financialYear file=ClosingAbnormalBalance
 */
class ClosingAbnormalBalanceTest extends \account\AccountingTest {

	const SUPPLIER = '40170000';
	const CUSTOMER = '41170000';
	const NON_COLLECTIVE = '40810000';

	public function testLockedEntriesLeaveOnlyAdvice(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eThirdPartySupplier = $this->createThirdParty('Fournisseur');
		$eThirdPartyCustomer = $this->createThirdParty('Client');

		// Un fournisseur qui doit à la structure (débit), un client à qui elle doit (crédit)
		$hashSupplier = $this->createEntry($eFinancialYear, self::SUPPLIER, $eThirdPartySupplier, 90.0);
		$hashCustomer = $this->createEntry($eFinancialYear, self::CUSTOMER, $eThirdPartyCustomer, -40.0);

		$this->lock($hashSupplier);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$checks = $this->getChecks($eFinancialYear, $accountingMode, $hasVat);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(FALSE, isset($checks['abnormalBalance']), $label.'pas de point au livre des recettes');
				return;
			}

			$this->assertEquals(
				[ClosingLib::STATUS_WATCH, TRUE, [self::SUPPLIER => FALSE, self::CUSTOMER => TRUE]],
				$this->getState($checks['abnormalBalance']),
				$label.'le client garde une écriture modifiable : le point garde sa consigne'
			);

		});

		$this->lock($hashCustomer);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$checks = $this->getChecks($eFinancialYear, $accountingMode, $hasVat);

			$this->assertEquals(
				[ClosingLib::STATUS_INFO, FALSE, [self::SUPPLIER => FALSE, self::CUSTOMER => FALSE]],
				$this->getState($checks['abnormalBalance']),
				$accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : toutes les écritures sont validées, le point ne demande plus rien'
			);

		});

	}

	/** Un solde sans tiers se juge sur son compte exact : l'écriture modifiable d'un tiers du même compte ne le rend pas modifiable. */
	public function testAnEntryWithoutThirdPartyIsJudgedOnItsAccount(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eThirdParty = $this->createThirdParty('Autre tiers');

		$hashWithout = $this->createEntry($eFinancialYear, self::SUPPLIER, new \thirdParty\ThirdParty(), 60.0);
		$this->createEntry($eFinancialYear, self::SUPPLIER, $eThirdParty, -10.0);

		$this->lock($hashWithout);

		$checks = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE);

		$balances = [];

		foreach($checks['abnormalBalance']['balances'] as $balance) {
			if($balance['accountLabel'] === self::SUPPLIER) {
				$balances[$balance['eThirdParty']->empty() ? '' : 'tiers'] = $balance['hasEditable'];
			}
		}

		$this->assertEquals(['' => FALSE], array_intersect_key($balances, ['' => 1]), 'le solde sans tiers, validé, n\'est pas modifiable malgré l\'écriture modifiable du tiers sur le même compte');

		$this->assertEquals([ClosingLib::STATUS_INFO, FALSE], [$checks['abnormalBalance']['status'], $checks['abnormalBalance']['hasEditable']], 'validé, le solde sans tiers laisse le point en information');

	}

	/**
	 * Un compte non collectif (408) n'a qu'un solde, qui somme les écritures de tous les tiers : l'écriture
	 * modifiable d'un tiers le garde à vérifier, même quand l'écriture sans tiers est validée.
	 */
	public function testANonCollectiveAccountSumsEveryThirdParty(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eThirdParty = $this->createThirdParty('Facture non parvenue');

		$hashWithout = $this->createEntry($eFinancialYear, self::NON_COLLECTIVE, new \thirdParty\ThirdParty(), 80.0);
		$this->createEntry($eFinancialYear, self::NON_COLLECTIVE, $eThirdParty, -10.0);

		$this->lock($hashWithout);

		$checks = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE);

		$deposit = array_values(array_filter($checks['abnormalBalance']['balances'], fn(array $balance) => $balance['accountLabel'] === self::NON_COLLECTIVE));

		$this->assertEquals([[70.0, TRUE]], array_map(fn(array $balance) => [$balance['total'], $balance['hasEditable']], $deposit), 'le solde du 408 somme les deux écritures, dont une modifiable');
		$this->assertEquals([ClosingLib::STATUS_WATCH, TRUE], [$checks['abnormalBalance']['status'], $checks['abnormalBalance']['hasEditable']], 'l\'écriture modifiable avec tiers garde le point à vérifier');

	}

	/** Un à-nouveau modifiable ne cause pas le solde : seul, il laisse le point en information. */
	public function testAnEditableOpeningEntryDoesNotKeepTheWatch(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eThirdParty = $this->createThirdParty('Repris');

		$hashEntry = $this->createEntry($eFinancialYear, self::SUPPLIER, $eThirdParty, 30.0);
		$this->createEntry($eFinancialYear, self::SUPPLIER, $eThirdParty, 25.0, TRUE);

		$this->lock($hashEntry);

		$checks = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE);

		$this->assertEquals(
			[ClosingLib::STATUS_INFO, FALSE, [self::SUPPLIER => FALSE]],
			$this->getState($checks['abnormalBalance']),
			'l\'écriture validée et l\'à-nouveau modifiable : le point ne demande rien'
		);

	}

	private function getState(array $check): array {

		$editables = [];

		foreach($check['balances'] as $balance) {
			if(in_array($balance['accountLabel'], [self::SUPPLIER, self::CUSTOMER], TRUE)) {
				$editables[$balance['accountLabel']] = $balance['hasEditable'];
			}
		}

		ksort($editables);

		return [$check['status'], $check['hasEditable'], $editables];

	}

	private function getChecks(FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): array {

		$eFinancialYear = clone $eFinancialYear;
		$eFinancialYear['accountingMode'] = $accountingMode;

		$hasVatSaved = \structure\Structure::getConnected()->conf()['hasVat'];
		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		$data = ClosingLib::getChecksData($this->eStructure, $eFinancialYear);

		$checks = [];

		foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatSaved;

		return $checks;

	}

	/** Numérote l'écriture : sa validation passe par une action que le test n'éprouve pas. */
	private function lock(string $hash): void {

		// Sans build() : la numérotation se pose à la validation de l'exercice, et ce cas ne lit que son effet sur acceptUpdate()
		\journal\Operation::model()
			->whereHash($hash)
			->update(['number' => 1]);

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Solde envers '.$name.' '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, que uniqid() rend unique

		return $eThirdParty;

	}

	/** Une écriture d'une ligne sur le compte, débit moins crédit, au dixième jour de l'exercice. */
	private function createEntry(FinancialYear $eFinancialYear, string $accountLabel, \thirdParty\ThirdParty $eThirdParty, float $amount, bool $isOpening = FALSE): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		\journal\OperationLib::createCollection(new \Collection([new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'accountNumber' => substr($accountLabel, 0, 4),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty,
			'date' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 9 days')),
			'paymentDate' => NULL,
			'description' => 'Solde à l\'envers du décor',
			'document' => 'AB-'.uniqid(),
			'amount' => abs($amount),
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'vatRate' => 0.0,
			'isOpening' => $isOpening,
		])]));

		return $hash;

	}

}
