<?php
namespace journal;

/**
 * Des à-nouveaux sont acquis dès qu'une seule de leurs lignes, sur quelque compte que ce soit, ne peut plus être
 * retirée : validée, prise par une déclaration de TVA, importée d'un FEC, ou calculée puis figée. Le retrait est
 * refusé et l'exercice n'est pas rouvert aux à-nouveaux calculés, l'exercice précédent ouvert puis clos
 * (`OperationLib::isOpeningKept()`).
 *
 * Lancement : dev/test package=journal file=OpeningKept
 */
class OpeningKeptTest extends \account\AccountingTest {

	const ACCOUNT_CASH = '531';
	const ACCOUNT_CONTRA = '467';

	/** Le rattachement seul fige la ligne : le refus ne lit pas la déclaration. */
	const DECLARATION = 999999999;

	public function testKept(): void {

		$this->playScenario('une ligne numérotée sur le 531', JournalSetting::HASH_LETTER_WRITE, FALSE, TRUE, fn($eFinancialYear) => $this->updateOpening($eFinancialYear, self::ACCOUNT_CASH, ['number' => 990001]));
		$this->playScenario('une ligne numérotée sur le seul compte de contrepartie', JournalSetting::HASH_LETTER_WRITE, FALSE, TRUE, fn($eFinancialYear) => $this->updateOpening($eFinancialYear, self::ACCOUNT_CONTRA, ['number' => 990001]));
		$this->playScenario('une ligne prise par une déclaration de TVA', JournalSetting::HASH_LETTER_WRITE, FALSE, TRUE, fn($eFinancialYear) => $this->updateOpening($eFinancialYear, self::ACCOUNT_CONTRA, ['vatDeclaration' => self::DECLARATION]));
		$this->playScenario('un FEC', JournalSetting::HASH_LETTER_FEC_IMPORT, TRUE, TRUE, fn($eFinancialYear) => NULL);
		$this->playScenario('une ligne calculée, prise par une déclaration de TVA', JournalSetting::HASH_LETTER_RETAINED, TRUE, TRUE, fn($eFinancialYear) => $this->updateOpening($eFinancialYear, self::ACCOUNT_CONTRA, ['vatDeclaration' => self::DECLARATION]));
		$this->playScenario('une ligne calculée puis numérotée', JournalSetting::HASH_LETTER_RETAINED, TRUE, TRUE, fn($eFinancialYear) => $this->updateOpening($eFinancialYear, self::ACCOUNT_CASH, ['number' => 990001]));

	}

	public function testNotKept(): void {

		$this->playScenario('des à-nouveaux saisis et libres', JournalSetting::HASH_LETTER_WRITE, FALSE, FALSE, fn($eFinancialYear) => NULL);
		$this->playScenario('des à-nouveaux calculés, sans numéro', JournalSetting::HASH_LETTER_RETAINED, TRUE, FALSE, fn($eFinancialYear) => NULL);

		// Une ligne du premier jour qui n'est pas un à-nouveau ne ferme rien
		$this->playScenario('des à-nouveaux libres et une écriture numérotée d\'un autre journal', JournalSetting::HASH_LETTER_WRITE, FALSE, FALSE, function(\financialYear\FinancialYear $eFinancialYear) {

			$this->writeLines($eFinancialYear, JournalSetting::HASH_LETTER_WRITE, FALSE, JournalSetting::JOURNAL_CODE_OD);

			Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereJournalCode(JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD))
				->update(['number' => 990002]);

		});

	}

	private function playScenario(string $name, string $letter, bool $isOpening, bool $isKept, \Closure $update): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($name, $letter, $isOpening, $isKept, $update) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', '.$name.' : ';

			$eFinancialYearPrevious = $this->findFinancialYearByYear('2026');
			$eFinancialYear = $this->findFinancialYearByYear('2027');

			if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty() and $eFinancialYear->notEmpty(), 'les exercices 2026 et 2027 de F1') === FALSE) {
				return;
			}

			// Sans build() : l'écran refuserait le régime d'un exercice écrit, et le cas éprouve les quatre
			\financialYear\FinancialYear::model()
				->whereId('IN', [$eFinancialYearPrevious['id'], $eFinancialYear['id']])
				->update(['accountingMode' => $accountingMode, 'status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$hash = $this->writeLines($eFinancialYear, $letter, $isOpening);
			$update($eFinancialYear);

			foreach([FALSE, TRUE] as $isPreviousClosed) {

				$labelPrevious = $label.($isPreviousClosed ? 'précédent clos, ' : 'précédent ouvert, ');

				if($isPreviousClosed) {
					\financialYear\FinancialYear::model()
						->whereId($eFinancialYearPrevious['id'])
						->update(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYearPrevious['endDate']]);
				}

				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
				\financialYear\FinancialYearLib::recalculateHasOpeningBalance($eFinancialYear);

				$this->assertEquals($isKept, OperationLib::isOpeningKept($eFinancialYear), $labelPrevious.'acquis ou non');
				$this->assertEquals($isKept, OperationLib::isOpeningKept($eFinancialYear, lock: TRUE), $labelPrevious.'et de même sous verrou');
				$this->assertFalse($eFinancialYear->acceptOpen(), $labelPrevious.'l\'ouverture ne se refait pas par-dessus');

				if($isKept) {
					$this->assertWriteRefused(fn() => OperationLib::deleteByHash($hash), $labelPrevious.'le retrait est refusé');
				}

			}

			if($isKept === FALSE) {

				// Ceux du report sont retirés par l'import d'un FEC qui les remplace, les autres par l'écran
				if($letter === JournalSetting::HASH_LETTER_RETAINED) {
					OperationLib::deleteOpening($eFinancialYear);
				} else {
					OperationLib::deleteByHash($hash);
				}

				\financialYear\FinancialYearLib::deleteCache($this->eStructure);

				$eFinancialYear = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
				\financialYear\FinancialYearLib::recalculateHasOpeningBalance($eFinancialYear);

				$this->assertEquals($accountingMode === \financialYear\FinancialYear::ACCOUNTING, $eFinancialYear->acceptOpen(), $label.'retirés, l\'ouverture est à faire en comptabilité complète');

			}

			Operation::model()->whereFinancialYear($eFinancialYear)->delete();

		});

	}

	/** Une pièce équilibrée au premier jour. Sans build() : le décor pose ce que la saisie, un FEC ou le report ont écrit. */
	private function writeLines(\financialYear\FinancialYear $eFinancialYear, string $letter, bool $isOpening, string $journalCode = JournalSetting::JOURNAL_CODE_OD_BILAN): string {

		$hash = OperationLib::generateHash($letter);

		foreach([self::ACCOUNT_CASH => Operation::DEBIT, self::ACCOUNT_CONTRA => Operation::CREDIT] as $accountNumber => $type) {

			$eOperation = new Operation([
				'financialYear' => $eFinancialYear,
				'date' => $eFinancialYear['startDate'],
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => JournalCodeLib::askByCode($journalCode),
				'hash' => $hash,
				'description' => 'Ligne du décor',
				'type' => $type,
				'amount' => 110.0,
				'vatRate' => 0.0,
				'isOpening' => $isOpening,
				'thirdParty' => new \thirdParty\ThirdParty(),
				'paymentMethod' => new \payment\Method(),
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	private function updateOpening(\financialYear\FinancialYear $eFinancialYear, string $accountNumber, array $values): void {

		OperationLib::applyOpening(Operation::model()->whereFinancialYear($eFinancialYear), $eFinancialYear)
			->whereAccountLabel(\account\AccountLabelLib::pad($accountNumber))
			->update($values);

	}

}
?>
