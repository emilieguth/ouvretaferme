<?php
namespace overview;

/**
 * Le bilan d'ouverture, sur ce que l'ouverture écrit au journal des OD de bilan sous un même groupe.
 *
 * Le bilan d'ouverture est l'état des comptes au premier jour : les à-nouveaux, report à nouveau
 * compris. Les extournes que l'ouverture écrit dans le même groupe sont déjà des mouvements du nouvel
 * exercice, et leur contrepartie en charge ou en produit n'entre pas au bilan : les lire déséquilibrait
 * le bilan d'ouverture de six exercices du parc (mesure du 07/10/2026, 157,83 € sur le 445 d'une structure).
 * À l'inverse, le report à nouveau (110 ou 119) était écarté, héritage du temps où l'ouverture écrivait
 * aussi l'affectation du résultat dans ce groupe : neuf exercices du parc s'en trouvaient déséquilibrés
 * du montant exact du report.
 *
 * Structure de référence #7, exercice 2026 ouvert. Les écritures sont posées dans la transaction du
 * harnais, et le test mesure ce qu'elles changent au bilan d'ouverture déjà présent.
 *
 * Lancement : dev/test package=overview file=OpeningBalanceReversal
 */
class OpeningBalanceReversalTest extends \account\AccountingTest {

	private \financialYear\FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		$this->eFinancialYear = \financialYear\FinancialYearLib::getByDate('2026-06-30');

		if($this->eFinancialYear->empty()) {
			throw new \Exception('La structure de référence doit porter 2026.');
		}

	}

	public function testOpeningBalanceReadsRetainedEarningsAndIgnoresReversals(): void {

		[, $totalsBefore] = BalanceSheetLib::getData($this->eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		$this->insertOperations($hash, isOpening: TRUE, lines: [
			['51200000', \journal\Operation::DEBIT, 1000.00],
			['11000000', \journal\Operation::CREDIT, 1000.00],
		]);

		$this->insertOperations($hash, isOpening: FALSE, lines: [
			['61600000', \journal\Operation::DEBIT, 743.00],
			['48600000', \journal\Operation::CREDIT, 743.00],
		]);

		[, $totalsAfter] = BalanceSheetLib::getData($this->eFinancialYear, new \financialYear\FinancialYear(), isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$this->assertEquals(1000.00, $this->getAssets($totalsAfter) - $this->getAssets($totalsBefore), 'l\'actif ne gagne que la banque à-nouveau, pas l\'extourne de la charge constatée d\'avance');
		$this->assertEquals(1000.00, round($totalsAfter['equity']['currentNet'] - $totalsBefore['equity']['currentNet'], 2), 'le report à nouveau entre aux capitaux propres');
		$this->assertEquals(1000.00, $this->getLiabilities($totalsAfter) - $this->getLiabilities($totalsBefore), 'le passif ne gagne que le report à nouveau');

	}

	private function insertOperations(string $hash, bool $isOpening, array $lines): void {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		foreach($lines as [$accountLabel, $type, $amount]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $this->eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountLabel,
				'accountLabel' => $accountLabel,
				'date' => $this->eFinancialYear['startDate'],
				'description' => 'Ouverture',
				'document' => 'OUV-2026',
				'documentDate' => $this->eFinancialYear['startDate'],
				'amount' => $amount,
				'type' => $type,
				'isOpening' => $isOpening,
				'hash' => $hash,
			]);

			// Hors de build() : isOpening et le hash du groupe d'ouverture ne se postent pas, seul OpeningLib::open() les pose, et le décor reproduit ce qu'il écrit.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function getAssets(array $totals): float {
		return round($totals['fixedAssets']['currentNet'] + $totals['currentAssets']['currentNet'], 2);
	}

	private function getLiabilities(array $totals): float {
		return round($totals['equity']['currentNet'] + $totals['provisions']['currentNet'] + $totals['debts']['currentNet'], 2);
	}

}
?>
