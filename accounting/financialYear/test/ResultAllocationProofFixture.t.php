<?php
namespace financialYear;

/**
 * Le décor des tests du procès-verbal d'affectation chez une structure qui tient les justificatifs : l'exercice
 * ouvert du décor, l'enregistrement de l'affectation et le dépôt tels que la page les fait, et ce qu'ils laissent.
 * Abstraite, l'exécuteur la saute.
 */
abstract class ResultAllocationProofFixtureTest extends \proof\ProofFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	protected function eFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure du décor #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/**
	 * Enregistre l'affectation du résultat précédent, en entier au report à nouveau, ou en deux parts
	 * quand `$split` est vrai : deux enregistrements successifs donnent ainsi deux groupes différents.
	 */
	protected function record(bool $split = FALSE): string {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if(round($result, 2) === 0.0) {
			throw new \Exception('L\'exercice précédent de la structure du décor a un résultat nul');
		}

		$total = round(abs($result), 2);
		$retained = ($result >= 0) ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS;

		$parts = $split
			? [$retained => round($total - 100.0, 2), \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS => 100.0]
			: [$retained => $total];

		$cResultAllocation = new \Collection();

		foreach($parts as $accountLabel => $amount) {

			$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

			$cResultAllocation[$accountLabel] = new ResultAllocation([
				'financialYear' => $eFinancialYear,
				'accountLabel' => $accountLabel,
				'amount' => $amount,
			]);

		}

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, $cResultAllocation);

		return ResultAllocationLib::getHash($eFinancialYear);

	}

	/** Le dépôt tel que la page le fait chez une structure qui tient les justificatifs. */
	protected function depositAllocation(string $content, string $name = 'proces-verbal.pdf'): \FailWatch {

		$fw = new \FailWatch();

		$eProofFile = ResultAllocationLib::prepareProofFile($content);

		if($fw->ok()) {
			ResultAllocationLib::storeProof($this->eFinancialYear(), ResultAllocationLib::getProofOperation($this->eFinancialYear()), $eProofFile, $content, $name);
		}

		return $fw;

	}

	protected function countProofs(): int {
		return \proof\Proof::model()->whereStatus(\proof\Proof::ACTIVE)->count();
	}

	protected function countLinks(string $hash): int {
		return \proof\Operation::model()->whereHash($hash)->count();
	}

	protected function hasFile(): bool {
		return FileLib::getByType($this->eFinancialYear(), FileLib::TYPE_ALLOCATION)->notEmpty();
	}

	protected function countDetach(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_PROOF_DETACH)
			->count();

	}

}
?>
