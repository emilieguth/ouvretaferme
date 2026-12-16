<?php
namespace preaccounting;

/**
 * Les gestes d'une proposition sur la page des rapprochements, que la table pose en boutons, la feuille en cases
 * et le glissé d'une carte sur son plateau (`ReconciliateUi::getSwipeGestures()`). Le plateau ne garde que
 * « Ignorer » puis « Rapprocher », au bord, et seulement s'ils se jouent : une facture sans mode de règlement ne
 * se rapproche pas (`Suggestion::acceptReconciliate()`), et « Corriger » reste à la feuille, qui porte la pièce.
 * « Rapprocher » d'une facture se confirme, comme son bouton.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateGestures
 */
class ReconciliateGesturesTest extends \Test {

	private function getUi(): ReconciliateUi {

		return new class extends ReconciliateUi {

			public function gestures(\structure\Structure $eStructure, Suggestion $eSuggestion): array {
				return $this->getPreaccountingGestures($eStructure, $eSuggestion);
			}

			public function swipe(array $gestures): array {
				return $this->getSwipeGestures($gestures);
			}

		};

	}

	// Le règlement d'une facture de vente, en attente, avec ou sans mode
	private function getSuggestion(bool $withMethod, string $status = Suggestion::WAITING): Suggestion {

		return new Suggestion([
			'id' => 1,
			'status' => $status,
			'source' => Suggestion::INVOICE,
			'invoicing' => new \invoicing\Invoicing(),
			// Un mode hors ligne : la carte en ligne ne se rapproche pas (`Suggestion::acceptReconciliate()`)
			'paymentMethod' => $withMethod ? new \payment\Method(['id' => 1, 'online' => FALSE]) : new \payment\Method(),
		]);

	}

	/** [clés du plateau dans l'ordre, « Rapprocher » confirmé] pour chaque facture */
	public function testInvoice(): void {

		$eStructure = new \structure\Structure(['id' => 1]);
		$ui = $this->getUi();

		$cases = [
			'une facture avec son mode' => [$this->getSuggestion(TRUE), [['reject', 'accept'], TRUE]],
			'une facture sans mode' => [$this->getSuggestion(FALSE), [['reject'], NULL]],
		];

		foreach($cases as $case => [$eSuggestion, [$keys, $confirmed]]) {

			$swipe = $ui->swipe($ui->gestures($eStructure, $eSuggestion));

			$this->assertEquals($keys, array_keys($swipe), $case.', le plateau ne porte pas les bons gestes');
			$this->assertTrue(isset($swipe['reject']['attributes']['data-confirm']), $case.', « Ignorer » se confirme');

			if($confirmed !== NULL) {
				$this->assertEquals($confirmed, isset($swipe['accept']['attributes']['data-confirm']), $case.', « Rapprocher » se confirme');
			}

		}

	}

	/** Les gestes d'un justificatif, que `\proof\ProofUi::getSuggestionGestures()` range sous les mêmes clés */
	public function testProof(): void {

		$ui = $this->getUi();

		$gesture = fn(bool $disabled) => ['label' => '', 'icon' => '', 'disabled' => $disabled, 'attributes' => []];

		$cases = [
			'les trois gestes' => [['accept' => $gesture(FALSE), 'reject' => $gesture(FALSE), 'correct' => $gesture(FALSE)], ['reject', 'accept']],
			'sans « Corriger »' => [['accept' => $gesture(FALSE), 'reject' => $gesture(FALSE)], ['reject', 'accept']],
			'« Rapprocher » désactivé' => [['accept' => $gesture(TRUE), 'reject' => $gesture(FALSE), 'correct' => $gesture(FALSE)], ['reject']],
		];

		foreach($cases as $case => [$gestures, $keys]) {
			$this->assertEquals($keys, array_keys($ui->swipe($gestures)), $case.', le plateau ne porte pas les bons gestes');
		}

	}

}
