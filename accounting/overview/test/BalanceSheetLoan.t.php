<?php
namespace overview;

/**
 * Non-régression du bilan en VUE DÉTAILLÉE sur un emprunt (classe 16, passif « dettes »).
 *
 * Garde-fou du bug de signe des sous-lignes d'emprunt : la classe 1 porte déjà le facteur -1 du SQL
 * (getOperations ET getDetailData), il ne faut donc PAS réinverser les sous-classes en les basculant
 * en dettes, sinon la sous-ligne de détail ressort à l'opposé de sa ligne de synthèse.
 *
 * Sur F5, exercice 2026 ouvert sur l'à-nouveau de 2025 : chaque cas pose son emprunt, un déblocage de
 * 6 000 € puis un remboursement de 79,59 €, soit 5 920,41 € restant dû.
 *
 * Lancement : dev/test package=overview file=BalanceSheetLoan
 */
class BalanceSheetLoanTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const LOAN = 5920.41;

	/**
	 * Pour chaque ligne de synthèse (3 chiffres), la somme de ses sous-lignes de détail doit l'égaler.
	 * L'invariant tient quels que soient les signes des sous-comptes, mais un flip de signe artificiel
	 * le casse. fixedAssets est écarté : il vient du registre des immobilisations, pas du journal.
	 */
	public function testDetailSommeEgaleSynthese(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->createLoan($eFinancialYear, '16420405');

		[$data, ] = $this->getData($eFinancialYear, TRUE);

		$compared = [];

		foreach(['debts', 'provisions', 'currentAssets', 'equity'] as $category) {

			$sumDetails = [];

			foreach($data[$category] as $class => $line) {
				if(mb_strlen((string)$class) > 3) {
					$prefix = mb_substr((string)$class, 0, 3);
					$sumDetails[$prefix] = round(($sumDetails[$prefix] ?? 0) + $line['currentNet'], 2);
				}
			}

			foreach($sumDetails as $prefix => $sum) {
				if(isset($data[$category][$prefix]) === FALSE) {
					continue;
				}
				$summary = round($data[$category][$prefix]['currentNet'], 2);
				$this->assertEquals($summary, $sum, $category.' '.$prefix.' : somme des détails ('.$sum.') ≠ synthèse ('.$summary.')');
				$compared[] = $category.' '.$prefix;
			}

		}

		$this->assertTrue(in_array('debts 164', $compared), 'l\'emprunt posé fait partie des synthèses comparées, en dettes');

	}

	public function testEmpruntDetailEgaleSynthese(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->createLoan($eFinancialYear, '16420405');

		[$data, ] = $this->getData($eFinancialYear, TRUE);

		$this->assertEquals(self::LOAN, round($data['debts']['164']['currentNet'], 2), 'synthèse 164 : le restant dû, au passif');
		$this->assertEquals(self::LOAN, round($data['debts']['16420405']['currentNet'], 2), 'détail 16420405 : le restant dû, du même signe que sa synthèse');

		[$dataSummary, ] = $this->getData($eFinancialYear, FALSE);

		$this->assertEquals(self::LOAN, round($dataSummary['debts']['164']['currentNet'], 2), 'vue de synthèse : 164 porte le même restant dû');

	}

	public function testDeuxEmpruntsSAdditionnentEnSynthese(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->createLoan($eFinancialYear, '16420405');
		$this->createLoan($eFinancialYear, '16430000');

		[$data, ] = $this->getData($eFinancialYear, TRUE);

		$this->assertEquals(self::LOAN, round($data['debts']['16420405']['currentNet'], 2), 'détail 16420405');
		$this->assertEquals(self::LOAN, round($data['debts']['16430000']['currentNet'], 2), 'détail 16430000');
		$this->assertEquals(round(2 * self::LOAN, 2), round($data['debts']['164']['currentNet'], 2), 'synthèse 164 : la somme des deux emprunts');

	}

	public function testBilanSuitLEmprunt(): void {

		$eFinancialYear = $this->getFinancialYear();

		[$dataBefore, $totalsBefore] = $this->getData($eFinancialYear, TRUE);

		$this->createLoan($eFinancialYear, '16420405');

		[$dataAfter, $totalsAfter] = $this->getData($eFinancialYear, TRUE);

		$this->assertEquals(self::LOAN, round($totalsAfter['debts']['currentNet'] - $totalsBefore['debts']['currentNet'], 2), 'les dettes montent du restant dû');
		$this->assertEquals(self::LOAN, round($dataAfter['currentAssets']['512']['currentNet'] - $dataBefore['currentAssets']['512']['currentNet'], 2), 'la banque monte d\'autant');

		$actif = round($totalsAfter['fixedAssets']['currentNet'] + $totalsAfter['currentAssets']['currentNet'], 2);
		$passif = round($totalsAfter['equity']['currentNet'] + $totalsAfter['provisions']['currentNet'] + $totalsAfter['debts']['currentNet'], 2);

		$this->assertEquals($actif, $passif, 'bilan équilibré avec l\'emprunt (actif '.$actif.' == passif '.$passif.')');

	}

	private function getFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');

		$missing = array_filter(['1642', '1643', '512'], fn(string $class) => \account\AccountLib::askByClass($class, eFinancialYear: $eFinancialYear)->empty());

		if($missing !== []) {
			throw new \Exception('Comptes '.implode(', ', $missing).' absents du plan comptable de l\'exercice 2026 de la structure '.static::STRUCTURE);
		}

		$this->assertEquals(0, \journal\Operation::model()->whereFinancialYear($eFinancialYear)->where('accountLabel LIKE "164%"')->count(), 'aucun emprunt sur l\'exercice 2026 de la structure '.static::STRUCTURE.' avant le cas');

		return $eFinancialYear;

	}

	private function getData(\financialYear\FinancialYear $eFinancialYear, bool $isDetailed): array {

		return BalanceSheetLib::getData($eFinancialYear, new \financialYear\FinancialYear(), isDetailed: $isDetailed);

	}

	/**
	 * Le déblocage puis le remboursement, deux pièces en opérations diverses. Une écriture au premier
	 * jour de l'exercice en journal de bilan passerait pour un à-nouveau (`FinancialYearLib`).
	 */
	private function createLoan(\financialYear\FinancialYear $eFinancialYear, string $accountLabel): void {

		$this->createPiece($eFinancialYear, '2026-03-01', $accountLabel, \journal\Operation::CREDIT, 6000.0);
		$this->createPiece($eFinancialYear, '2026-04-01', $accountLabel, \journal\Operation::DEBIT, 79.59);

	}

	private function createPiece(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, string $loanType, float $amount): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$lines = [
			[mb_substr($accountLabel, 0, 4), $accountLabel, $loanType],
			['512', \account\AccountLabelLib::pad('512'), match($loanType) {
				\journal\Operation::CREDIT => \journal\Operation::DEBIT,
				\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			}],
		];

		foreach($lines as [$accountNumber, $label, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => $date,
				'accountNumber' => $accountNumber,
				'accountLabel' => $label,
				'journalCode' => $eJournalCode['id'],
				'hash' => $hash,
				'description' => 'Emprunt du décor ('.$accountLabel.')',
				'type' => $type,
				'amount' => $amount,
			]);

		}

	}

}
?>
