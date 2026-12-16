<?php
namespace proof;

/**
 * Planche 14, G1-4 : le point des dettes compte les justificatifs d'achat qu'il ne peut pas proposer,
 * à rattacher, déposés depuis le début de l'exercice, sans date, ou datés dans l'exercice sans TTC.
 * Le compte se lit en écart, la structure du décor portant déjà ses propres justificatifs.
 *
 * Lancement : dev/test package=proof file=ProofsIncomplete
 */
class ProofsIncompleteTest extends ProofFixtureTest {

	public function testCountsWhatThePointCannotPropose(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$eFinancialYear = $this->getFinancialYear();
		$count = fn() => \financialYear\ClosingAccrualLib::countProofsIncomplete($eFinancialYear);

		$initial = $count();

		$eProof = $this->reload($this->depositOk());

		$this->assertEquals($initial + 1, $count(), 'un justificatif sans date est compté');

		$eProof = $this->correct($eProof, ['date'], ['date' => $eFinancialYear['startDate']]);

		$this->assertEquals($initial + 1, $count(), 'daté dans l\'exercice sans TTC, il l\'est encore');

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '42', 'currency' => 'EUR']);

		$this->assertEquals($initial, $count(), 'complété, le point le propose : il n\'est plus compté');

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['date'], ['date' => date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day'))]);

		$this->assertEquals($initial, $count(), 'daté hors de l\'exercice, il relève d\'un autre point');

		$eProof = $this->correct($eProof, ['direction'], ['direction' => Proof::OUT]);
		$eProof = $this->correct($eProof, ['date'], ['date' => '']);

		$this->assertEquals($initial, $count(), 'une vente n\'est pas une dette');

	}

	public function testAttachedProofIsNotCounted(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->connectAs(\structure\Role::FULL);

		$count = fn() => \financialYear\ClosingAccrualLib::countProofsIncomplete($this->getFinancialYear());

		$initial = $count();

		$eProof = $this->depositOk();
		$this->attachCashflow($eProof, $this->createBankCashflow(\bank\Cashflow::DEBIT, -42.0, 'Achat du décor'))->validate();

		$this->assertEquals($initial, $count(), 'un justificatif rattaché n\'est plus à rattacher');

	}

	/** La correction telle que la fiche la fait : `build()` puis `update()` sur ce qui a été construit. */
	private function correct(Proof $eProof, array $properties, array $input): Proof {

		$fw = new \FailWatch();

		$l = new \PropertyList();
		$eProof->build($properties, $input, $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('correction refusée : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

		return $this->reload($eProof);

	}

}
?>
