<?php
namespace financialYear;

/**
 * Le point des comptes fournisseurs et clients à l'envers ne retient un solde de tiers que s'il a
 * bougé dans l'exercice clôturé ou dans le précédent : sa dernière écriture hors à-nouveau, à défaut
 * l'à-nouveau par tiers qui l'a fait entrer. Un solde sans tiers reste toujours.
 *
 * Sur F1 : 2024 et 2025 clos, 2026 en clôture. Le décor vit sur des comptes 4017 et 4117 que F1 ne
 * porte pas, et chaque exercice les ouvre par un à-nouveau sans tiers qui reporte les soldes par tiers,
 * comme le fait la trésorerie : sans lui, getThirdPartyBalances() remettrait ces soldes à zéro, et un
 * solde ancien disparaîtrait du point pour une autre raison que celle qui est éprouvée ici.
 *
 * Lancement : dev/test package=financialYear file=ClosingFrozenBalance
 */
class ClosingFrozenBalanceTest extends \account\AccountingTest {

	const SUPPLIER = '40170000';
	const CUSTOMER = '41170000';

	public function testOnlyRecentThirdPartiesAreListed(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$eThirdPartyOld = $this->createThirdParty('Ancien');
		$eThirdPartyOpeningOld = $this->createThirdParty('Repris ancien');
		$eThirdPartyCustomerOld = $this->createThirdParty('Client ancien');
		$eThirdPartyPrevious = $this->createThirdParty('Précédent');
		$eThirdPartyOpeningPrevious = $this->createThirdParty('Repris précédent');
		$eThirdPartyCurrent = $this->createThirdParty('Courant');

		$cOperation = new \Collection();

		// 2024 : premier exercice de F1, un à-nouveau par tiers comme en pose une reprise de cabinet
		$cOperation->append($this->operation($eFinancialYear2024, self::SUPPLIER, $eThirdPartyOpeningOld, 20.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2024, self::SUPPLIER, $eThirdPartyOld, 100.0, FALSE));
		$cOperation->append($this->operation($eFinancialYear2024, self::SUPPLIER, new \thirdParty\ThirdParty(), 40.0, FALSE));
		$cOperation->append($this->operation($eFinancialYear2024, self::CUSTOMER, $eThirdPartyCustomerOld, -10.0, FALSE));

		// 2025 : le report sans tiers de 2024 (20 + 100 + 40 au 4017, -10 au 4117), un à-nouveau par tiers et un mouvement
		$cOperation->append($this->operation($eFinancialYear2025, self::SUPPLIER, new \thirdParty\ThirdParty(), 160.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2025, self::CUSTOMER, new \thirdParty\ThirdParty(), -10.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2025, self::SUPPLIER, $eThirdPartyOpeningPrevious, 15.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2025, self::SUPPLIER, $eThirdPartyPrevious, 50.0, FALSE));

		// 2026 : le report sans tiers de 2025 (160 + 15 + 50 au 4017, -10 au 4117) et un mouvement
		$cOperation->append($this->operation($eFinancialYear2026, self::SUPPLIER, new \thirdParty\ThirdParty(), 225.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2026, self::CUSTOMER, new \thirdParty\ThirdParty(), -10.0, TRUE));
		$cOperation->append($this->operation($eFinancialYear2026, self::SUPPLIER, $eThirdPartyCurrent, 30.0, FALSE));

		// Par createCollection(), le chemin des générateurs : 2024 et 2025 sont clos, `create()` les refuserait,
		// et build() ne construit pas `isOpening`, que seule l'ouverture pose
		\journal\OperationLib::createCollection($cOperation);

		$lasts = [];

		foreach(\overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear2026) as $eOperation) {
			if(in_array($eOperation['accountLabel'], [self::SUPPLIER, self::CUSTOMER])) {
				$lasts[$eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['id']] = [$eOperation['amount'], $eOperation['eFinancialYearLast']->empty() ? NULL : $eOperation['eFinancialYearLast']['id']];
			}
		}

		// L'ordre de la collection n'est pas le sujet : les deux côtés se rangent par tiers
		ksort($lasts);

		$expected = [
			'' => [40.0, $eFinancialYear2024['id']],
			$eThirdPartyOld['id'] => [100.0, $eFinancialYear2024['id']],
			$eThirdPartyOpeningOld['id'] => [20.0, $eFinancialYear2024['id']],
			$eThirdPartyCustomerOld['id'] => [-10.0, $eFinancialYear2024['id']],
			$eThirdPartyPrevious['id'] => [50.0, $eFinancialYear2025['id']],
			$eThirdPartyOpeningPrevious['id'] => [15.0, $eFinancialYear2025['id']],
			$eThirdPartyCurrent['id'] => [30.0, $eFinancialYear2026['id']],
		];
		ksort($expected);

		$this->assertEquals(
			$expected,
			$lasts,
			'chaque solde porte l\'exercice où il a bougé pour la dernière fois, l\'à-nouveau par tiers tenant lieu de mouvement'
		);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear2026, $eThirdPartyCurrent, $eThirdPartyPrevious, $eThirdPartyOpeningPrevious) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eFinancialYear = clone $eFinancialYear2026;
			$eFinancialYear['accountingMode'] = $accountingMode;

			$hasVatSaved = \structure\Structure::getConnected()->conf()['hasVat'];
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

			$data = ClosingLib::getChecksData($this->eStructure, $eFinancialYear);

			$checks = [];

			foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data) as $check) {
				$checks[$check['key']] = $check;
			}

			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatSaved;

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([NULL, FALSE], [$data['abnormalBalances'], isset($checks['abnormalBalance'])], $label.'le point n\'existe pas au livre des recettes');
				return;
			}

			$this->assertEquals([2, 1], [$checks['abnormalBalance']['frozenSuppliers'], $checks['abnormalBalance']['frozenCustomers']], $label.'les soldes de 2024 écartés se comptent par côté : deux fournisseurs, un client');

			$balances = array_values(array_filter($checks['abnormalBalance']['balances'], fn(array $balance) => in_array($balance['accountLabel'], [self::SUPPLIER, self::CUSTOMER])));

			// L'ordre du point : le compte, puis le nom du tiers, la ligne sans tiers en tête
			$this->assertEquals(
				[
					[self::SUPPLIER, '', 40.0],
					[self::SUPPLIER, $eThirdPartyCurrent['name'], 30.0],
					[self::SUPPLIER, $eThirdPartyPrevious['name'], 50.0],
					[self::SUPPLIER, $eThirdPartyOpeningPrevious['name'], 15.0],
				],
				array_map(fn(array $balance) => [$balance['accountLabel'], $balance['eThirdParty']['name'] ?? '', $balance['total']], $balances),
				$label.'les tiers de 2025 et 2026 et la ligne sans tiers restent, ceux de 2024 sortent, client compris'
			);

		});

	}

	/**
	 * Un solde à l'envers qui n'a pas bougé depuis deux exercices ne laisse rien au point : s'il est le
	 * seul, le point est conforme, comme sans solde à l'envers.
	 */
	public function testOnlyFrozenBalancesLeaveThePointConform(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$eThirdPartyOld = $this->createThirdParty('Seul ancien');

		$withoutFrozen = $this->getAbnormalBalance($eFinancialYear2026);

		\journal\OperationLib::createCollection(new \Collection([
			$this->operation($eFinancialYear2024, self::SUPPLIER, $eThirdPartyOld, 75.0, FALSE),
			$this->operation($eFinancialYear2025, self::SUPPLIER, new \thirdParty\ThirdParty(), 75.0, TRUE),
			$this->operation($eFinancialYear2026, self::SUPPLIER, new \thirdParty\ThirdParty(), 75.0, TRUE),
		]));

		$this->assertEquals(
			[75.0],
			\overview\BalanceSheetLib::getSupplierCustomerBalances($eFinancialYear2026)
				->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->notEmpty() and $eOperation['thirdParty']->is($eThirdPartyOld))
				->getColumn('amount'),
			'le solde de 2024 est bien reporté jusqu\'à la clôture de 2026, et à l\'envers'
		);

		$this->assertEquals($withoutFrozen, $this->getAbnormalBalance($eFinancialYear2026), 'le point est celui d\'avant le solde figé, statut et comptes compris');

	}

	/**
	 * À l'engagement, chaque exercice reprend les écritures ouvertes de chacun par un à-nouveau par tiers
	 * (OpeningLib::applyThirdPartyDetail()) : un tiers qui n'a bougé qu'en 2024 reste figé en 2026 malgré
	 * les à-nouveaux de 2025 et 2026, l'à-nouveau ne datant pas un mouvement.
	 */
	public function testAThirdPartyReopenedEachYearStaysFrozen(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$eThirdParty = $this->createThirdParty('Repris chaque année');

		\journal\OperationLib::createCollection(new \Collection([
			$this->operation($eFinancialYear2024, self::SUPPLIER, $eThirdParty, 80.0, FALSE),
			$this->operation($eFinancialYear2025, self::SUPPLIER, $eThirdParty, 80.0, TRUE),
			$this->operation($eFinancialYear2026, self::SUPPLIER, $eThirdParty, 80.0, TRUE),
		]));

		$check = $this->getAbnormalCheck($eFinancialYear2026);

		$this->assertEquals(
			[[], 1],
			[
				array_values(array_filter($check['balances'], fn(array $balance) => $balance['eThirdParty']->notEmpty() and $balance['eThirdParty']->is($eThirdParty))),
				$check['frozenSuppliers']
			],
			'le tiers mouvementé en 2024 et repris par un à-nouveau chaque année sort du point et se compte parmi les figés'
		);

	}

	/**
	 * Le point de clôture ignore les soldes figés, la revue non : C-SOLDE-3 et E-SOLDE-3 restent à
	 * vérifier tant qu'il en reste de leur côté, et redeviennent conformes sans eux.
	 */
	public function testTheReviewKeepsFrozenBalancesToVerify(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$eStructure = \structure\Structure::getConnected();

		$questions = ReviewLib::getQuestions($eStructure, $eFinancialYear2026);
		$questions = ['C-SOLDE-3' => $questions['C-SOLDE-3'], 'E-SOLDE-3' => $questions['E-SOLDE-3']];

		$states = fn() => array_map(fn(array $state) => $state['state'], ReviewLib::getStates($eStructure, $eFinancialYear2026, $questions));

		$this->assertEquals(
			['C-SOLDE-3' => ReviewLib::STATE_SOFTWARE, 'E-SOLDE-3' => ReviewLib::STATE_SOFTWARE],
			$states(),
			'sans solde à l\'envers, ni figé : les deux questions sont conformes comme avant'
		);

		$eThirdParty = $this->createThirdParty('Seul fournisseur figé');

		\journal\OperationLib::createCollection(new \Collection([
			$this->operation($eFinancialYear2024, self::SUPPLIER, $eThirdParty, 75.0, FALSE),
			$this->operation($eFinancialYear2025, self::SUPPLIER, new \thirdParty\ThirdParty(), 75.0, TRUE),
			$this->operation($eFinancialYear2026, self::SUPPLIER, new \thirdParty\ThirdParty(), 75.0, TRUE),
		]));

		$this->assertEquals([ClosingLib::STATUS_OK, 0, 0, 0], $this->getAbnormalBalance($eFinancialYear2026), 'le point de clôture ne retient pas le fournisseur figé');

		$this->assertEquals(
			['C-SOLDE-3' => ReviewLib::STATE_WATCH, 'E-SOLDE-3' => ReviewLib::STATE_SOFTWARE],
			$states(),
			'le solde figé reste à vérifier côté fournisseurs seulement'
		);

	}

	private function getAbnormalCheck(FinancialYear $eFinancialYear): array {

		$data = ClosingLib::getChecksData($this->eStructure, $eFinancialYear);

		foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data) as $check) {
			if($check['key'] === 'abnormalBalance') {
				return $check;
			}
		}

		return [];

	}

	private function getAbnormalBalance(FinancialYear $eFinancialYear): array {

		$data = ClosingLib::getChecksData($this->eStructure, $eFinancialYear);

		foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data) as $check) {
			if($check['key'] === 'abnormalBalance') {
				return [$check['status'], $check['suppliers'], $check['customers'], count($check['balances'])];
			}
		}

		return [];

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Solde figé '.$name.' '.uniqid()]);
		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, que uniqid() rend unique

		return $eThirdParty;

	}

	/** Une ligne d'un exercice, débit moins crédit, au premier jour pour un à-nouveau et au dixième sinon. */
	private function operation(FinancialYear $eFinancialYear, string $accountLabel, \thirdParty\ThirdParty $eThirdParty, float $amount, bool $isOpening): \journal\Operation {

		return new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => substr($accountLabel, 0, 4),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty,
			'date' => date('Y-m-d', strtotime($eFinancialYear['startDate'].($isOpening ? '' : ' + 9 days'))),
			'paymentDate' => NULL,
			'description' => 'Solde figé du décor',
			'document' => 'SF-'.uniqid(),
			'amount' => abs($amount),
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'vatRate' => 0.0,
			'isOpening' => $isOpening,
		]);

	}

}
