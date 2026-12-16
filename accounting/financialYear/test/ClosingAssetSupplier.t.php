<?php
namespace financialYear;

/**
 * Le point des achats d'immobilisation chez un fournisseur courant ne garde que la dette encore due
 * à la clôture : le solde créditeur du 401 du tiers, ou du compte sans tiers, plafonné aux achats
 * d'immobilisation. Les valeurs attendues sont posées à la main, d'après les mouvements de chaque cas.
 *
 * Lancement : dev/test package=financialYear file=ClosingAssetSupplier
 */
class ClosingAssetSupplierTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	public function tearDown(): void {

		// Les tiers posés par un cas sont annulés avec sa transaction
		$this->thirdParties = [];

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Un tiers par cas, chaque achat nommé par sa description :
	 * - REGLE : 8 000 achetés, 8 000 réglés sans lettre, rien ne remonte ;
	 * - DU : 12 400 achetés, rien réglé, 12 400 remontent ;
	 * - PARTIEL : 12 400 achetés, 5 000 réglés, 7 400 restent dus ;
	 * - MELE : 6 000 d'immobilisation réglés, mais 900 de charge courante impayée sur le même 401 :
	 *   le solde du tiers est de 900, c'est lui qui remonte (biais accepté, comme pour les retards) ;
	 * - DEUX-ACHATS : deux achats du même tiers, 4 000 puis 3 000, 5 000 réglés : le tiers doit encore 2 000, attribués à l'achat le plus récent, le plus ancien est soldé, et le reste ne se compte pas deux fois ;
	 * - AVOIR : une ligne au 401 débit sur une immobilisation n'est pas une dette ;
	 * - SANS-TIERS-DU : 3 000 au 401 sans tiers, rien réglé, 3 000 remontent ;
	 * - SANS-TIERS-REGLE : 2 500 au compte 4011 sans tiers, réglés par une ligne sans tiers, rien ne remonte.
	 */
	public function testOnlyWhatIsStillDue(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$date = $eFinancialYear['startDate'];

		$this->createEntry($eFinancialYear, $date, 'REGLE', [['2154', \journal\Operation::DEBIT, 8000.00], ['401', \journal\Operation::CREDIT, 8000.00, 'regle']]);
		$this->createEntry($eFinancialYear, $date, 'REGLE-PAIEMENT', [['401', \journal\Operation::DEBIT, 8000.00, 'regle'], ['512', \journal\Operation::CREDIT, 8000.00]]);

		$this->createEntry($eFinancialYear, $date, 'DU', [['2154', \journal\Operation::DEBIT, 12400.00], ['401', \journal\Operation::CREDIT, 12400.00, 'du']]);

		$this->createEntry($eFinancialYear, $date, 'PARTIEL', [['2154', \journal\Operation::DEBIT, 12400.00], ['401', \journal\Operation::CREDIT, 12400.00, 'partiel']]);
		$this->createEntry($eFinancialYear, $date, 'PARTIEL-PAIEMENT', [['401', \journal\Operation::DEBIT, 5000.00, 'partiel'], ['512', \journal\Operation::CREDIT, 5000.00]]);

		$this->createEntry($eFinancialYear, $date, 'MELE', [['2154', \journal\Operation::DEBIT, 6000.00], ['401', \journal\Operation::CREDIT, 6000.00, 'mele']]);
		$this->createEntry($eFinancialYear, $date, 'MELE-PAIEMENT', [['401', \journal\Operation::DEBIT, 6000.00, 'mele'], ['512', \journal\Operation::CREDIT, 6000.00]]);
		$this->createEntry($eFinancialYear, $date, 'MELE-CHARGE', [['6061', \journal\Operation::DEBIT, 900.00], ['401', \journal\Operation::CREDIT, 900.00, 'mele']]);

		$this->createEntry($eFinancialYear, $date, 'DEUX-ACHATS-ANCIEN', [['2154', \journal\Operation::DEBIT, 4000.00], ['401', \journal\Operation::CREDIT, 4000.00, 'deux']]);
		$this->createEntry($eFinancialYear, $date, 'DEUX-ACHATS-RECENT', [['2154', \journal\Operation::DEBIT, 3000.00], ['401', \journal\Operation::CREDIT, 3000.00, 'deux']]);
		$this->createEntry($eFinancialYear, $date, 'DEUX-ACHATS-PAIEMENT', [['401', \journal\Operation::DEBIT, 5000.00, 'deux'], ['512', \journal\Operation::CREDIT, 5000.00]]);

		$this->createEntry($eFinancialYear, $date, 'AVOIR', [['2154', \journal\Operation::CREDIT, 700.00], ['401', \journal\Operation::DEBIT, 700.00, 'avoir']]);

		$this->createEntry($eFinancialYear, $date, 'SANS-TIERS-DU', [['2154', \journal\Operation::DEBIT, 3000.00], ['401', \journal\Operation::CREDIT, 3000.00]]);

		$this->createEntry($eFinancialYear, $date, 'SANS-TIERS-REGLE', [['2154', \journal\Operation::DEBIT, 2500.00], ['4011', \journal\Operation::CREDIT, 2500.00]]);
		$this->createEntry($eFinancialYear, $date, 'SANS-TIERS-REGLE-PAIEMENT', [['4011', \journal\Operation::DEBIT, 2500.00], ['512', \journal\Operation::CREDIT, 2500.00]]);

		$expected = [
			'DEUX-ACHATS-RECENT' => 2000.0,
			'DU' => 12400.0,
			'MELE' => 900.0,
			'PARTIEL' => 7400.0,
			'SANS-TIERS-DU' => 3000.0,
		];

		$this->eachRegimeAndType(function(string $label, string $accountingMode) use ($expected) {

			[, $checks] = $this->getChecks();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(FALSE, isset($checks['assetSupplier']), $label.' : pas de point au livre des recettes');
				return;
			}

			$due = [];

			foreach($checks['assetSupplier']['cOperationAssetSupplier'] as $eOperation) {
				$due[$eOperation['description']] = $eOperation['due'];
			}

			ksort($due);

			$this->assertEquals($expected, $due, $label.' : seule la dette encore due à la clôture remonte, pour son reste');
			$this->assertEquals([ClosingLib::STATUS_WATCH, TRUE], [$checks['assetSupplier']['status'], $checks['assetSupplier']['hasEditable']], $label.' : des écritures modifiables, le point demande un geste');

		});

	}

	/**
	 * Une écriture numérotée ne se modifie plus : si toutes celles que le point liste le sont, il ne
	 * demande aucun geste (information) ; une seule modifiable lui garde sa consigne.
	 */
	public function testNothingToAskWhenEveryEntryIsLocked(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$date = $eFinancialYear['startDate'];

		$hashOne = $this->createEntry($eFinancialYear, $date, 'VERROU-1', [['2154', \journal\Operation::DEBIT, 1000.00], ['401', \journal\Operation::CREDIT, 1000.00, 'verrou-un']]);
		$hashTwo = $this->createEntry($eFinancialYear, $date, 'VERROU-2', [['2154', \journal\Operation::DEBIT, 2000.00], ['401', \journal\Operation::CREDIT, 2000.00, 'verrou-deux']]);

		$this->lock($hashOne);

		$this->eachRegimeAndType(function(string $label, string $accountingMode) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			[, $checks] = $this->getChecks();

			$this->assertEquals([ClosingLib::STATUS_WATCH, TRUE, 2], [$checks['assetSupplier']['status'], $checks['assetSupplier']['hasEditable'], $checks['assetSupplier']['cOperationAssetSupplier']->count()], $label.' : une écriture modifiable sur deux garde la consigne');

		});

		$this->lock($hashTwo);

		$this->eachRegimeAndType(function(string $label, string $accountingMode) {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			[, $checks] = $this->getChecks();

			$this->assertEquals([ClosingLib::STATUS_INFO, FALSE, 2], [$checks['assetSupplier']['status'], $checks['assetSupplier']['hasEditable'], $checks['assetSupplier']['cOperationAssetSupplier']->count()], $label.' : toutes validées, le point ne demande plus rien');

		});

	}

	/** Les quatre régimes, et en comptabilité d'engagement les deux tenues (trésorerie et engagement). */
	private function eachRegimeAndType(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($scenario) {

			$this->setHasVat($hasVat);

			$types = ($accountingMode === FinancialYear::ACCOUNTING) ? [FinancialYear::ACCRUAL, FinancialYear::CASH] : [FinancialYear::CASH];

			foreach($types as $accountingType) {

				$this->setRegime($accountingMode);
				$this->setAccountingType($accountingType);

				$scenario($accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA'), $accountingMode);

			}

		});

	}

	private function getChecks(): array {

		$eFinancialYear = $this->getFinancialYear();

		$eStructure = $this->getStructureAccounting();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return [$data, $checks];

	}

	/** Numérote l'écriture : sa validation passe par une action que le test n'éprouve pas. */
	private function lock(string $hash): void {

		// Sans build() : la numérotation se pose à la validation de l'exercice, et ce cas ne lit que son effet sur acceptUpdate()
		\journal\Operation::model()
			->whereHash($hash)
			->update(['number' => 1]);

	}

	/**
	 * Une écriture d'OD sur des comptes ouverts au besoin. Le quatrième élément d'une ligne nomme son
	 * tiers, créé à la première mention.
	 */
	private function createEntry(FinancialYear $eFinancialYear, string $date, string $description, array $lines): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $line) {

			[$class, $type, $amount] = $line;
			$eThirdParty = isset($line[3]) ? $this->getNamedThirdParty($line[3]) : new \thirdParty\ThirdParty();

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
				'date' => $date,
				'paymentDate' => NULL,
				'description' => $description,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		return $hash;

	}

	/** @var array<string, \thirdParty\ThirdParty> */
	private array $thirdParties = [];

	private function getNamedThirdParty(string $name): \thirdParty\ThirdParty {

		if(isset($this->thirdParties[$name]) === FALSE) {

			$eThirdParty = new \thirdParty\ThirdParty();

			$fw = new \FailWatch();

			$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Fournisseur '.$name.' '.uniqid()]);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$this->thirdParties[$name] = $eThirdParty;

		}

		return $this->thirdParties[$name];

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		// Sans build() : il n'y vérifierait que la présence de la valeur, que le test pose toujours
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
