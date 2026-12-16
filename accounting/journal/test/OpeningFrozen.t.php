<?php
namespace journal;

/**
 * Un à-nouveau repris de la clôture garde son montant et son compte : le bilan d'ouverture correspond au bilan de
 * clôture de l'exercice précédent (PCG, art. 112-2). Le formulaire complet ne s'ouvre pas sur lui, par l'adresse
 * directe non plus, et un envoi forgé ne l'enregistre pas (`Operation::acceptUpdate()`, relu sous verrou par
 * `OperationLib::prepareOperations()`). Son libellé, sa pièce et son tiers, qui ne changent aucun solde, se
 * corrigent sur sa page jusqu'à sa validation (`Operation::acceptUpdateQuick()`).
 *
 * Les à-nouveaux que la structure saisit à la main, quand aucun exercice ne précède dans OTF, se modifient comme
 * une écriture, et une écriture de l'exercice reprise d'un FEC aussi.
 *
 * Les pages sont exécutées pour de vrai (`\Page::execute`). `operation:doUpdate` ne l'est pas : son refus annule
 * la transaction, et le décor du test avec elle. Son enregistrement se joue par `prepareOperations()`.
 *
 * Décor : F5, exercice 2026 ouvert, son régime et l'assujettissement posés tour à tour dans la transaction.
 *
 * Lancement : dev/test package=journal file=OpeningFrozen
 */
class OpeningFrozenTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Le rattachement seul fige la ligne : le refus ne lit pas la déclaration. */
	const DECLARATION = 999999999;

	public function testOnlyCarriedOpeningsAreFrozen(): void {

		$cases = [
			'à-nouveaux calculés' => [JournalSetting::HASH_LETTER_RETAINED, TRUE, FALSE],
			'contre-passation de l\'ouverture' => [JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED, FALSE, FALSE],
			'affectation du résultat' => [JournalSetting::HASH_LETTER_ALLOCATION.JournalSetting::HASH_LETTER_RETAINED, FALSE, FALSE],
			'à-nouveaux d\'un FEC' => [JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, FALSE],
			'à-nouveaux saisis à la main' => [JournalSetting::HASH_LETTER_WRITE, FALSE, TRUE],
			'écriture de l\'exercice reprise d\'un FEC' => [JournalSetting::HASH_LETTER_FEC_IMPORT, FALSE, TRUE],
		];

		$this->eachDecor(function(string $label, \financialYear\FinancialYear $eFinancialYear) use ($cases) {

			foreach($cases as $name => [$hashLetter, $isOpening, $isUpdatable]) {

				$case = $label.', '.$name.' : ';

				$eOperation = $this->createOpening($eFinancialYear, $hashLetter, $isOpening);

				$this->assertEquals($isUpdatable ? \ViewAction::class : \NotExpectedAction::class, $this->executePage('GET', 'journal/operation:update', ['id' => $eOperation['id']]), $case.'l\'adresse directe du formulaire');

				$fw = new \FailWatch();

				$cOperation = OperationLib::prepareOperations($this->eStructure, $this->getInput($eOperation, 777.0), 'update', manualFrom: CashReceiptsBookLib::FROM_JOURNAL);

				$this->assertEquals([$isUpdatable, $isUpdatable === FALSE], [$cOperation->notEmpty(), $fw->has('Operation::notUpdatable')], $case.'l\'envoi du formulaire '.$fw);
				$this->assertEquals($isUpdatable ? 777.0 : 500.0, Operation::model()->whereId($eOperation['id'])->getValue('amount'), $case.'le montant en base');

				foreach(['description' => 'Libellé précisé', 'document' => 'AN-2026'] as $property => $value) {

					$this->executePage('POST', '@module/journal/Operation/doQuick', ['id' => $eOperation['id'], 'property' => $property, $property => $value]);

					$this->assertEquals($value, Operation::model()->whereId($eOperation['id'])->getValue($property), $case.$property.' se corrige sur la page de l\'écriture');

				}

				$this->assertEquals(\ViewAction::class, $this->executePage('POST', '@module/journal/Operation/quick', ['id' => $eOperation['id'], 'property' => 'thirdParty']), $case.'le tiers s\'y choisit');
				$this->assertEquals(3, $this->countQuick($eOperation), $case.'la page propose les trois');

			}

		});

	}

	/** Validé, déclaré ou dans un exercice clos, un à-nouveau ne change plus en rien. */
	public function testAFrozenOpeningKeepsItsDescription(): void {

		$this->eachDecor(function(string $label, \financialYear\FinancialYear $eFinancialYear) {

			$freezes = [
				'validé' => fn(Operation $eOperation) => Operation::model()->whereId($eOperation['id'])->update(['number' => 990001]),
				'déclaré' => fn(Operation $eOperation) => Operation::model()->whereId($eOperation['id'])->update(['vatDeclaration' => self::DECLARATION]),
				'exercice clos' => fn() => $this->setStatus($eFinancialYear, \financialYear\FinancialYear::CLOSE),
			];

			foreach([JournalSetting::HASH_LETTER_RETAINED, JournalSetting::HASH_LETTER_FEC_IMPORT] as $hashLetter) {

				foreach($freezes as $name => $freeze) {

					$case = $label.', lettre '.$hashLetter.', '.$name.' : ';

					$eOperation = $this->createOpening($eFinancialYear, $hashLetter, TRUE);
					$freeze($eOperation);

					$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', '@module/journal/Operation/doQuick', ['id' => $eOperation['id'], 'property' => 'description', 'description' => 'Libellé précisé']), $case.'le libellé est refusé');
					$this->assertEquals($eOperation['description'], Operation::model()->whereId($eOperation['id'])->getValue('description'), $case.'et ne bouge pas en base');
					$this->assertEquals(0, $this->countQuick($eOperation), $case.'la page n\'en propose rien');

					$this->setStatus($eFinancialYear, \financialYear\FinancialYear::OPEN);

				}

			}

		});

	}

	private function eachDecor(\Closure $scenario): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->acceptAdd() and JournalCodeLib::getForBilan()->notEmpty(), 'l\'exercice 2026 ouvert de F5 et un journal de bilan') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $scenario) {

			// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear['id'])
				->update([
					'accountingMode' => $accountingMode,
					'accountingType' => \financialYear\FinancialYear::CASH,
				]);

			$eFinancialYear['accountingMode'] = $accountingMode;
			$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);
			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

			$scenario($accountingMode.($hasVat ? ', assujettie' : ', non assujettie'), $eFinancialYear);

		});

	}

	private function setStatus(\financialYear\FinancialYear $eFinancialYear, string $status): void {

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['status' => $status]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Une ligne de capital au premier jour, dans un journal de bilan, comme la posent l'ouverture, un FEC ou la saisie. */
	private function createOpening(\financialYear\FinancialYear $eFinancialYear, string $hashLetter, bool $isOpening): Operation {

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '101',
			'accountLabel' => \account\AccountLabelLib::pad('101'),
			'journalCode' => JournalCodeLib::getForBilan()->first()['id'],
			'hash' => OperationLib::generateHash($hashLetter),
			'description' => 'À-nouveau du décor',
			'type' => Operation::CREDIT,
			'amount' => 500.0,
		]);

		Operation::model()
			->whereId($eOperation['id'])
			->update(['isOpening' => $isOpening]);

		return OperationLib::getByHash($eOperation['hash'])->first();

	}

	/** Ce que poste le formulaire de modification, pour cette seule ligne. */
	private function getInput(Operation $eOperation, float $amount): array {

		return [
			'financialYear' => $eOperation['financialYear']['id'],
			'hash' => $eOperation['hash'],
			'journalCode' => $eOperation['journalCode']['id'],
			'id' => [$eOperation['id']],
			'date' => [$eOperation['date']],
			'accountNumber' => [$eOperation['accountNumber']],
			'accountLabel' => [$eOperation['accountLabel']],
			'description' => [$eOperation['description']],
			'type' => [$eOperation['type']],
			'amount' => [$amount],
			'vatValue' => [0.0],
		];

	}

	/** Les champs que la page de l'écriture laisse corriger sur place. */
	private function countQuick(Operation $eOperation): int {
		return $this->asOwner(fn() => substr_count(new OperationReadUi()->getSummary(OperationLib::getByHash($eOperation['hash'])->first()), 'Lime.Quick.start'));
	}

	private function asOwner(\Closure $closure): mixed {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::DECOR[static::STRUCTURE]['owner'])->get());

		try {
			return $closure();
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function executePage(string $method, string $path, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = array_map(strval(...), $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		[$_GET, $_POST] = ($method === 'POST') ? [[], $input] : [$input, []];
		$_REQUEST = $input + ['structure' => (string)static::STRUCTURE];

		try {
			$this->asOwner(fn() => \Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass()));
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
