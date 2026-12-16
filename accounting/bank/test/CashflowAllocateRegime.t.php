<?php
namespace bank;

/**
 * Le panneau de rattachement d'une opération bancaire écrit dans l'année de l'opération et en parle le régime,
 * quelle que soit l'année que la page affiche (`->applyElement()` de `bank/page/cashflow.p.php`, par
 * `CashflowLib::getFinancialYear()`), y compris quand les deux années ne sont pas tenues de la même façon.
 * Une année affichée en trésorerie n'ouvre pas une opération hors d'elle : la page répond qu'elle n'existe pas.
 *
 * `CashflowFinancialYear` éprouve le choix de l'année sur des exercices en mémoire ; ce cas éprouve la route, qui
 * le fait avant `allocate`, `doAllocate` et `attach`.
 *
 * F5 porte 2026 et 2027 ouverts. Le régime et la tenue se posent sur les deux par une écriture directe : le cas
 * éprouve le choix de l'année, pas les contrôles croisés du changement de régime que `FinancialYearLib::update()`
 * ferait tourner.
 *
 * Lancement : dev/test package=bank file=CashflowAllocateRegime
 */
class CashflowAllocateRegimeTest extends BankFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const ADMIN = 'decor.f5.admin@example.org';

	public function testTheYearOfTheCashflowGivesTheRegime(): void {

		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');
		$eFinancialYear2027 = $this->findFinancialYearByYear('2027');

		if($this->assertDecorPresent($eFinancialYear2026->notEmpty() and $eFinancialYear2027->notEmpty(), 'les exercices 2026 et 2027 de F5') === FALSE) {
			return;
		}

		$eCashflow2026 = $this->createBankCashflow(Cashflow::DEBIT, -42.0, 'Décor du régime 2026', '2026-12-28');
		$eCashflow2027 = $this->createBankCashflow(Cashflow::DEBIT, -42.0, 'Décor du régime 2027', '2027-01-04');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear2026, $eFinancialYear2027, $eCashflow2026, $eCashflow2027) {

			$accountingModeOther = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::CASH_RECEIPTS,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::ACCOUNTING,
			};

			// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			// La porte de la page lit la tenue (`accountingType`), que la comptabilité complète laisse choisir
			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' '.$accountingType.($hasVat ? ', assujettie' : ', non assujettie');

				$this->setRegime($eFinancialYear2026, $accountingMode, $accountingType);
				$this->setRegime($eFinancialYear2027, $accountingModeOther, match($accountingModeOther) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				});

				$this->assertAllocate($label.', 2026 affiché, opération de 2027', $eFinancialYear2026, $eCashflow2027, $eFinancialYear2027, $accountingType === \financialYear\FinancialYear::CASH);

				// L'autre sens : 2027, affiché, est tenu à l'engagement s'il est en comptabilité complète, en trésorerie au livre
				$this->assertAllocate($label.', 2027 affiché, opération de 2026', $eFinancialYear2027, $eCashflow2026, $eFinancialYear2026, $accountingModeOther === \financialYear\FinancialYear::CASH_RECEIPTS);

			}

		});

	}

	private function assertAllocate(string $label, \financialYear\FinancialYear $eFinancialYearViewed, Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYearExpected, bool $refused): void {

		$dataView = new \stdClass();
		$action = $this->executeAllocate($eCashflow, $eFinancialYearViewed, $dataView);

		if($refused) {
			$this->assertEquals(\NotExistsAction::class, $action, $label.' : l\'année affichée en trésorerie n\'ouvre pas l\'opération');
			return;
		}

		$this->assertEquals(\ViewAction::class, $action, $label.' : le panneau s\'ouvre');

		$eFinancialYear = $dataView->eStructure['eFinancialYear'];

		$this->assertEquals($eFinancialYearExpected['id'], $eFinancialYear['id'], $label.' : le panneau reçoit l\'année de l\'opération');
		$this->assertEquals($eFinancialYearExpected['accountingMode'] === \financialYear\FinancialYear::CASH_RECEIPTS, $eFinancialYear->isCashReceipts(), $label.' : et en parle le régime');

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, string $accountingType): void {

		// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => $accountingType,
			]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur de F5, et rend la classe de ce qu'elle
	 * lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executeAllocate(Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYearViewed, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(self::ADMIN)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), l'année affichée et la page lisent GET()
		$request = [
			'structure' => (string)static::STRUCTURE,
			'id' => (string)$eCashflow['id'],
			'financialYear' => (string)$eFinancialYearViewed['id'],
		];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'bank/cashflow:allocate'), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
