<?php
namespace projection;

/**
 * Le décor commun des tests du prévisionnel, sur F1 : exercices 2024 et 2025 clos, 2026 et 2027 ouverts,
 * si bien que la période de 2026 a pour référence l'exercice clos de 2025. Les écritures que posent les
 * cas s'ajoutent à celles du décor : un cas mesure donc l'écart qu'elles font, jamais un total.
 *
 * Le résultat (`ProjectionTest`) et la trésorerie (`TreasuryTest`) posent les mêmes écritures, les mêmes
 * emprunts et passent par la même page : ce qui les pose vit ici, une fois.
 */
abstract class ProjectionFixtureTest extends \account\AccountingTest {

	const START = '2026-01-01';

	private \structure\Structure $eStructureInitial;
	private \user\User $eUserInitial;

	/**
	 * La redevabilité se lit sur la structure entière (légale, pays), que le décor connecte sans ces
	 * colonnes. `conf()` garde la structure qui l'a demandée la première : son mémo repart avec elle.
	 * `createdBy` du prévisionnel est lu sur l'utilisateur connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$this->eStructureInitial = \structure\Structure::getConnected();

		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));
		\structure\ConfigurationLib::forgetAll();

	}

	public function tearDown(): void {

		\structure\ConfigurationLib::forgetAll();
		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/** Le jour d'où l'on regarde : la période de 2026 est celle qui contient aujourd'hui. */
	protected function today(): void {
		$this->setClock('2026-10-19 12:00:00');
	}

	protected function prepare(string $startDate = self::START): Projection {

		$eProjection = ProjectionLib::getByStartDate($startDate);
		ProjectionLib::prepare(\structure\Structure::getConnected(), $eProjection);

		return $eProjection;

	}

	protected function setHasVat(?bool $hasVat): void {

		$eStructure = \structure\Structure::getConnected();

		// Sans build() : `hasVat` à NULL est l'état « pas encore répondu », qu'aucun formulaire ne fabrique
		\structure\Configuration::model()->whereStructure($eStructure)->update(['hasVat' => $hasVat]);
		$eStructure->conf()['hasVat'] = $hasVat;

	}

	/**
	 * Sans build() : le régime et le plan d'un exercice ne se changent dans le produit qu'à son ouverture,
	 * et les cas veulent les quatre combinaisons sur les mêmes exercices du décor.
	 */
	protected function setFinancialYears(array $values): void {

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			\financialYear\FinancialYear::model()->update($eFinancialYear, $values);
		}

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	protected function financialYear2025(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2025');
	}

	/** Une écriture équilibrée sur un compte de charge ou de produit, contre la banque. */
	protected function write(\financialYear\FinancialYear $eFinancialYear, string $class, string $type, float $amount, ?string $date = NULL): void {

		$counterpart = ($type === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		$this->operations($eFinancialYear, [
			[$class, $type, $amount],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, $counterpart, $amount],
		], $date);

	}

	/**
	 * Sans OperationLib ni build() : la référence est un exercice clos, où le Lib refuse à raison toute
	 * écriture, et le cas veut exactement ces comptes, ces sens et ces montants.
	 *
	 * @param array<array{0: string, 1: string, 2: float}> $lines
	 */
	protected function operations(\financialYear\FinancialYear $eFinancialYear, array $lines, ?string $date = NULL): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		foreach($lines as [$class, $type, $amount]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date ?? $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'Décor du prévisionnel',
				'amount' => $amount,
				'type' => $type,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/** Les emprunts que les essais en dev ont pu saisir sur F1 s'effacent dans la transaction : chaque cas part sans emprunt. */
	protected function deleteLoans(): void {

		foreach(\loan\LoanLib::getAll() as $eLoan) {
			\loan\LoanLib::delete($eLoan);
		}

	}

	/**
	 * Un emprunt saisi comme le formulaire le poste, sans compte d'emprunt : par défaut 12 000 € à 1,2 % en
	 * capital constant sur douze mensualités, débloqué le 15/01/2026. Chaque échéance rembourse 1 000 € et
	 * porte un intérêt de capital restant dû × 1,2 % / 12 (spec, règles 7 et 8), de 12 € à la première à 1 €
	 * à la dernière, le 15/01/2027 : 77 € sur 2026, 12 + 11 + … + 2.
	 */
	protected function createLoan(array $input = []): \loan\Loan {

		$eLoan = new \loan\Loan([
			'eFinancialYear' => \loan\LoanLib::getFinancialYear(\structure\Structure::getConnected()),
		]);

		$fw = new \FailWatch();

		$eLoan->build(\loan\LoanLib::getPropertiesCreate()($eLoan), $input + [
			'name' => 'Prêt matériel',
			'status' => \loan\Loan::SIGNED,
			'accountLabel' => '',
			'capital' => '12000',
			'releasedAt' => '2026-01-15',
			'firstDueAt' => '2026-02-15',
			'frequency' => \loan\Loan::MONTHLY,
			'dues' => '12',
			'rate' => '1.2',
			'method' => \loan\Loan::CONSTANT_PRINCIPAL,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), 'l\'emprunt se saisit ('.implode(', ', array_column($fw->get(), 1)).')');

		\loan\LoanLib::create($eLoan);

		return $eLoan;

	}

	/**
	 * Exécute la route comme le navigateur, sous l'administrateur de F1, et rend la classe de ce qu'elle
	 * lève. Modèle : `accounting/account/test/AncillaryRoute.t.php`.
	 */
	protected function executePage(string $method, string $path, array $input, \stdClass &$dataView = new \stdClass()): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = array_map(fn($value) => is_array($value) ? array_map(strval(...), $value) : (string)$value, $input);
		$request = $input + ['structure' => (string)static::STRUCTURE];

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
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
