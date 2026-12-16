<?php
namespace journal;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Un à-nouveau repris de la clôture ne se rattache pas à une opération bancaire (`OperationLib::validateAttach()`) : le
 * rattachement changeait la lettre, la date de règlement et le tiers de toute l'ouverture, et la rendait modifiable,
 * alors qu'elle est le bilan de clôture du précédent (PCG, art. 112-2). Son règlement est une écriture de l'exercice,
 * saisie depuis la banque.
 *
 * Restent ouverts les reports saisis à la main et le lien sans contrepartie d'un import FEC (`FecAttachLib`), qui laisse
 * la lettre en place. L'engagement ferme tout rattachement, et le dit comme avant.
 *
 * Les pages sont rejouées pour de vrai (`PageReplayFixture`), sur l'exercice choisi en mémoire : le passer dans
 * l'adresse l'enregistrerait dans Redis comme l'exercice affiché du compte du décor, que la transaction ne remet pas.
 *
 * Décor : F5, exercice ouvert du jour, son régime et l'assujettissement posés tour à tour dans la transaction. Les cas
 * de contre-passation posent leurs deux exercices à des années lointaines, comme `OpeningReversalSwitch`.
 *
 * Lancement : dev/test package=journal file=OpeningAttach
 */
class OpeningAttachTest extends \bank\BankFixtureTest {

	use \structure\PageReplayFixture;

	const STRUCTURE = \structure\FixtureLib::F5;

	private const ROUTES = ['bank/cashflow', 'journal/operations'];

	private const OPENINGS = [
		'à-nouveaux calculés' => [JournalSetting::HASH_LETTER_RETAINED, TRUE, NULL],
		'à-nouveaux calculés et validés' => [JournalSetting::HASH_LETTER_RETAINED, TRUE, 990001],
		'contre-passation de l\'ouverture' => [JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED, FALSE, NULL],
		'affectation du résultat' => [JournalSetting::HASH_LETTER_ALLOCATION.JournalSetting::HASH_LETTER_RETAINED, FALSE, NULL],
		'à-nouveaux d\'un FEC' => [JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, NULL],
		'à-nouveaux d\'un FEC, validés' => [JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, 990001],
	];

	public function testACarriedOpeningIsNotAttached(): void {

		if($this->requireOpeningDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($this->getFinancialYear(), $accountingMode, \financialYear\FinancialYear::CASH, $hasVat);

			foreach(self::OPENINGS as $name => [$hashLetter, $isOpening, $number]) {

				foreach([TRUE, FALSE] as $withBank) {

					foreach(self::ROUTES as $route) {

						$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', '.$name.($withBank ? ' avec banque' : ' sans banque').', '.$route.' : ';

						$cOperation = $this->createOpening($hashLetter, $isOpening, $number, $withBank);
						$before = $this->readState($cOperation);

						[$thrown, $eCashflow] = $this->attach($route, $cOperation);

						$this->assertEquals(['Operation::attach.opening'], $this->getFails($thrown), $label.'le refus dit l\'à-nouveau et rien d\'autre, '.$this->describeThrown($thrown));
						$this->assertEquals($before, $this->readState($cOperation), $label.'aucune ligne ne change');
						$this->assertEquals(\bank\Cashflow::WAITING, \bank\CashflowLib::getById($eCashflow['id'])['status'], $label.'l\'opération bancaire reste à traiter');
						$this->assertFalse(OperationLib::acceptAttach(new \Collection([$eCashflow]), OperationLib::getByHash($cOperation->first()['hash'])), $label.'et le panneau ne promet rien');

					}

				}

			}

		});

	}

	/** Un seul à-nouveau parmi les écritures choisies suffit : le rattachement les réunirait sous un même groupe. */
	public function testAnOpeningAmongOtherEntriesIsNotAttached(): void {

		if($this->requireOpeningDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($this->getFinancialYear(), $accountingMode, \financialYear\FinancialYear::CASH, $hasVat);

			$cOperationManual = $this->createOpening(JournalSetting::HASH_LETTER_WRITE, FALSE, NULL, FALSE);
			$cOperationCarried = $this->createOpening(JournalSetting::HASH_LETTER_RETAINED, TRUE, NULL, FALSE);

			foreach(self::ROUTES as $route) {

				[$thrown] = $this->attach($route, $cOperationManual, $cOperationCarried);

				$this->assertEquals(['Operation::attach.opening'], $this->getFails($thrown), $accountingMode.', '.$route.' : refusé, '.$this->describeThrown($thrown));

			}

		});

	}

	/** Le report qu'une structure saisit elle-même et l'écriture de l'exercice reprise d'un FEC se rattachent comme avant. */
	public function testOtherEntriesAreStillAttached(): void {

		if($this->requireOpeningDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($this->getFinancialYear(), $accountingMode, \financialYear\FinancialYear::CASH, $hasVat);

			foreach([
				'report saisi, marqué à-nouveau' => [JournalSetting::HASH_LETTER_WRITE, TRUE],
				'report saisi' => [JournalSetting::HASH_LETTER_WRITE, FALSE],
				'écriture de l\'exercice reprise d\'un FEC' => [JournalSetting::HASH_LETTER_FEC_IMPORT, FALSE],
			] as $name => [$hashLetter, $isOpening]) {

				foreach(self::ROUTES as $route) {

					$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', '.$name.', '.$route.' : ';

					$cOperation = $this->createOpening($hashLetter, $isOpening, NULL, FALSE);

					[$thrown, $eCashflow] = $this->attach($route, $cOperation);

					$this->assertTrue($thrown instanceof \ReloadAction, $label.'accepté, '.$this->describeThrown($thrown));
					$this->assertEquals(JournalSetting::HASH_LETTER_ATTACH, mb_substr(OperationLib::getById($cOperation->first()['id'])['hash'], -1), $label.'le groupe prend la lettre du rattachement');
					$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], $label.'l\'opération bancaire est traitée');

				}

			}

		});

	}

	/** Le lien sans contrepartie d'un import FEC ne passe pas par la garde : il laisse la lettre, donc l'à-nouveau figé. */
	public function testALinkWithoutCounterpartStaysOpen(): void {

		if($this->requireOpeningDecor() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {

			$this->setRegime($this->getFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, $accountingType, TRUE);

			$cOperation = $this->createOpening(JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, NULL, TRUE);
			$hash = $cOperation->first()['hash'];
			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 320.0, 'Lien sans contrepartie');

			\bank\CashflowLib::attach($eCashflow, OperationLib::getOperationsForAttach($cOperation->getIds()), new \thirdParty\ThirdParty(), createBankOperation: FALSE);

			$this->assertEquals(\bank\Cashflow::ALLOCATED, \bank\CashflowLib::getById($eCashflow['id'])['status'], $accountingType.' : l\'opération est liée');
			$this->assertEquals($cOperation->count(), OperationLib::getByHash($hash)->count(), $accountingType.' : sous le même groupe, sans ligne de plus');
			$this->assertFalse(OperationLib::getById($cOperation->first()['id'])->acceptUpdate(), $accountingType.' : et l\'à-nouveau reste figé');

		}

	}

	/** L'engagement refuse déjà tout rattachement : sa réponse ne change pas. */
	public function testAccrualKeepsItsRefusal(): void {

		if($this->requireOpeningDecor() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$this->setRegime($this->getFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL, $hasVat);

			foreach([JournalSetting::HASH_LETTER_RETAINED, JournalSetting::HASH_LETTER_FEC_IMPORT] as $hashLetter) {

				foreach(self::ROUTES as $route) {

					$label = 'engagement, lettre '.$hashLetter.', '.$route.' : ';

					$cOperation = $this->createOpening($hashLetter, TRUE, NULL, FALSE);
					$before = $this->readState($cOperation);

					[$thrown] = $this->attach($route, $cOperation);

					$this->assertTrue($thrown instanceof \NotExpectedAction, $label.'refusé comme avant, '.$this->describeThrown($thrown));
					$this->assertEquals($before, $this->readState($cOperation), $label.'aucune ligne ne change');

				}

			}

			[$thrown] = $this->attach('journal/operations', $this->createOpening(JournalSetting::HASH_LETTER_RETAINED, TRUE, NULL, TRUE));

			$this->assertEquals(['Operation::attach.bankAccount'], $this->getFails($thrown), 'engagement, avec la banque : le même message qu\'avant, '.$this->describeThrown($thrown));

		}

	}

	/**
	 * Pourquoi le message ne nomme aucun compte. En trésorerie, l'ouverture contre-passe la créance constatée à la
	 * clôture (`OpeningLib::getReversableData()`) : le compte du client est déjà à zéro, et le règlement va au produit,
	 * que la contre-passation a repris. La vente, comptée à la clôture, l'est alors une fois sur les deux exercices.
	 * Saisi au 411, le même règlement laisse le client créditeur et la vente disparaît.
	 */
	public function testTheSettlementAfterAReversalGoesToTheProduct(): void {

		$year = 1970;

		foreach([TRUE, FALSE] as $hasVat) {

			foreach([['7011', 0.0, TRUE], ['411', -120.0, FALSE]] as [$class, $receivable, $isSaleCounted]) {

				// Non assujettie, la vente est au montant encaissé
				$excludingVat = $hasVat ? 100.0 : 120.0;
				$label = ($hasVat ? 'assujettie' : 'non assujettie').', règlement au '.$class.' : ';

				[$eFinancialYearPrevious, $eFinancialYear] = $this->openAfterAReceivable($year, $hasVat, $excludingVat);

				$this->assertEquals(0.0, $this->getBalance('411', $eFinancialYear), $label.'l\'ouverture laisse le client à zéro, à-nouveau et contre-passation compensés');

				$cOperationOpening = Operation::model()
					->select(['id', 'hash'])
					->whereFinancialYear($eFinancialYear)
					->whereIsOpening(TRUE)
					->getCollection();

				[$thrown] = $this->attach('bank/cashflow', $cOperationOpening);

				$this->assertEquals(['Operation::attach.opening'], $this->getFails($thrown), $label.'l\'à-nouveau que l\'ouverture a écrit ne se rattache pas, '.$this->describeThrown($thrown));

				$thrown = $this->allocate($eFinancialYear, $class, $isSaleCounted ? $excludingVat : 120.0);

				$this->assertTrue($thrown instanceof \ReloadAction, $label.'la saisie depuis la banque est enregistrée, '.$this->describeThrown($thrown));
				$this->assertEquals(120.0, $this->getBalance('512', $eFinancialYear), $label.'la banque reçoit le règlement');
				$this->assertEquals($receivable, $this->getBalance('411', $eFinancialYear), $label.'le solde du client');
				$this->assertEquals($isSaleCounted ? $excludingVat : 0.0, -1 * $this->getBalance('701', $eFinancialYearPrevious, $eFinancialYear) + 0.0, $label.'la vente comptée sur les deux exercices');

				$year += 4;

			}

		}

	}

	private function requireOpeningDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount('411') and
			$this->requireAccount('401') and
			$this->requireAccount('101') and
			$this->requireAccount('7011') and
			$this->assertDecorPresent(JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD_BILAN)['isBilan'], 'le journal des OD de bilan de F5')
		);

	}

	/**
	 * Un exercice de trésorerie qui a constaté une créance de 120 à sa clôture, au groupe qu'elle écrit, puis l'exercice
	 * suivant ouvert par le produit.
	 *
	 * @return \financialYear\FinancialYear[] l'exercice clos, l'exercice ouvert
	 */
	private function openAfterAReceivable(int $year, bool $hasVat, float $excludingVat): array {

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		$financialYears = [];

		foreach([$year, $year + 1] as $y) {

			$financialYears[] = \financialYear\FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $y.'-01-01',
				'endDate' => $y.'-12-31',
				'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
				'accountingType' => \financialYear\FinancialYear::CASH,
				'plan' => \financialYear\FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
			], origin: 'onboarding');

		}

		$eJournalCode = $this->once('journalReversable', function() {

			$eJournalCode = new JournalCode();
			$eJournalCode->build(JournalCodeLib::getPropertiesCreate(), ['code' => 'ZRV', 'name' => 'Extourne du test', 'isReversable' => TRUE]);

			JournalCodeLib::create($eJournalCode);

			return $eJournalCode;

		});

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_ACCRUAL);

		$lines = [['411', Operation::DEBIT, 120.0], ['7011', Operation::CREDIT, $excludingVat]];

		if($hasVat) {
			$lines[] = ['44587', Operation::CREDIT, 20.0];
		}

		foreach($lines as [$class, $type, $amount]) {

			OperationLib::createFromValues([
				'financialYear' => $financialYears[0]['id'],
				'date' => $year.'-12-31',
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'journalCode' => $eJournalCode['id'],
				'hash' => $hash,
				'description' => 'Créance constatée à la clôture',
				'document' => 'CREANCE-'.$year,
				'type' => $type,
				'amount' => $amount,
			]);

		}

		\financialYear\OpeningLib::open($financialYears[0], $financialYears[1], [(string)$eJournalCode['id']]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return $financialYears;

	}

	/** Le règlement saisi depuis la banque, TVA comprise quand le compte est hors taxe. */
	private function allocate(\financialYear\FinancialYear $eFinancialYear, string $class, float $amount): \Throwable {

		$date = mb_substr($eFinancialYear['startDate'], 0, 4).'-02-10';
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 120.0, 'Règlement du client', $date);
		$vat = round(120.0 - $amount, 2);

		return $this->replay('bank/cashflow', 'doAllocate', $eFinancialYear, [
			'id' => (string)$eCashflow['id'],
			'financialYear' => (string)$eFinancialYear['id'],
			'cashflow' => (string)$eCashflow['id'],
			'journalCode' => (string)$this->getJournalCode(120.0)['id'],
			'paymentMethod' => (string)$this->getMethod()['id'],
			'paymentDate' => $date,
			'date' => [$date],
			'accountNumber' => [$class],
			'accountLabel' => [\account\AccountLabelLib::pad($class)],
			'description' => ['Règlement du client'],
			'document' => [''],
			'thirdParty' => [''],
			'type' => [Operation::CREDIT],
			'amount' => [(string)$amount],
			'vatRate' => [$vat > 0.0 ? '20' : '0'],
			'vatValue' => [(string)$vat],
		]);

	}

	/** Le solde débiteur d'une classe sur les exercices donnés. */
	private function getBalance(string $class, \financialYear\FinancialYear ...$financialYears): float {

		return round(Operation::model()
			->select(['balance' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, -amount))', 'float')])
			->whereFinancialYear('IN', array_map(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['id'], $financialYears))
			->whereAccountLabel('LIKE', $class.'%')
			->get()['balance'] ?? 0.0, 2);

	}

	/** @return array [ce que la page a levé, l'opération bancaire] */
	private function attach(string $route, \Collection ...$cOperationGroups): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getById(OperationLib::getById($cOperationGroups[0]->first()['id'])['financialYear']['id']);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 300.0, 'Virement du rattachement', $eFinancialYear->isCurrent() ? '' : mb_substr($eFinancialYear['startDate'], 0, 4).'-02-01');

		$input = [
			'thirdParty' => (string)$this->getAttachThirdParty()['id'],
			'operations' => array_map(fn(\Collection $cOperation) => (string)$cOperation->first()['id'], $cOperationGroups),
		];

		$input += match($route) {
			'bank/cashflow' => ['id' => (string)$eCashflow['id']],
			'journal/operations' => ['cashflow' => [(string)$eCashflow['id']]],
		};

		return [$this->replay($route, 'doAttach', $eFinancialYear, $input), $eCashflow];

	}

	/** Rejoue une page par le propriétaire du décor, sur l'exercice donné, choisi en mémoire seulement. */
	private function replay(string $request, string $name, \financialYear\FinancialYear $eFinancialYear, array $input): \Throwable {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::DECOR[static::STRUCTURE]['owner'])
			->get();

		$viewsCached = new \ReflectionProperty(\structure\MemberLib::class, 'viewsCached');
		$viewsCachedInitial = $viewsCached->getValue();
		$viewsCached->setValue(NULL, ['structure-member-view-'.static::STRUCTURE.'-'.$eUser['id'] => ['viewAccountingYear' => $eFinancialYear['id']]] + $viewsCachedInitial);

		$depth = $this->getTransactionDepth();

		try {
			return $this->replayPage($request, $name, 'POST', $eUser, $input + ['structure' => (string)static::STRUCTURE]);
		} finally {

			$viewsCached->setValue(NULL, $viewsCachedInitial);

			// `CashflowLib::attachOperations()` ouvre sa transaction avant le refus de l'engagement : la requête finit là,
			// le test referme ce niveau sans toucher à la sienne
			while($this->getTransactionDepth() > $depth) {
				Operation::model()->commit();
			}

		}

	}

	private function getTransactionDepth(): int {
		return array_sum(array_column(\ModuleModel::getTransactionStates(), 'stack'));
	}

	private function getFails(\Throwable $thrown): array {
		return ($thrown instanceof \FailAction) ? array_column($thrown->getFailWatch()->get(), 1) : [];
	}

	/** Ce qu'un rattachement changerait sur chaque ligne. */
	private function readState(\Collection $cOperation): array {

		return Operation::model()
			->select(['id', 'hash', 'paymentDate', 'thirdParty', 'accountLabel', 'amount'])
			->whereId('IN', $cOperation->getIds())
			->sort('id')
			->getCollection()
			->makeArray(fn(Operation $eOperation) => [$eOperation['id'], $eOperation['hash'], $eOperation['paymentDate'], $eOperation['thirdParty']->empty(), $eOperation['accountLabel'], $eOperation['amount']]);

	}

	/** Une ouverture équilibrée au premier jour, au journal de bilan, sous la lettre voulue. */
	private function createOpening(string $hashLetter, bool $isOpening, ?int $number, bool $withBank): \Collection {

		$eFinancialYear = $this->getFinancialYear();
		$hash = OperationLib::generateHash($hashLetter);

		$lines = [
			['411', Operation::DEBIT, 300.0],
			['401', Operation::CREDIT, 120.0],
			['101', Operation::CREDIT, $withBank ? 500.0 : 180.0],
		];

		if($withBank) {
			$lines[] = [\account\AccountSetting::BANK_ACCOUNT_CLASS, Operation::DEBIT, 320.0];
		}

		foreach($lines as [$class, $type, $amount]) {

			OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => $eFinancialYear['startDate'],
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD_BILAN)['id'],
				'hash' => $hash,
				'description' => 'À-nouveau du décor',
				'type' => $type,
				'amount' => $amount,
			]);

		}

		Operation::model()
			->whereHash($hash)
			->update(['isOpening' => $isOpening, 'number' => $number]);

		return OperationLib::getByHash($hash);

	}

	private function getAttachThirdParty(): \thirdParty\ThirdParty {

		return $this->once('attachThirdParty', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du rattachement '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, string $accountingType, bool $hasVat): void {

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => $accountingMode, 'accountingType' => $accountingType]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

}
?>
