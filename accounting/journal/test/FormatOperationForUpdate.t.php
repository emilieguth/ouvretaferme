<?php
namespace journal;

/**
 * Le formulaire de modification n'affiche que les lignes que l'utilisateur a saisies : une écriture de
 * TVA est portée par son écriture d'origine, quel que soit l'ordre des identifiants du groupe.
 *
 * Une saisie insère la TVA après sa ligne, mais une reprise peut l'avoir insérée avant. Affichée comme
 * une ligne, elle postait son identifiant, et la modification réécrivait sur elle l'écriture d'origine,
 * qui gardait un lien vers une ligne de TVA effacée : c'est ce que relève le contrôle d'intégrité
 * de la TVA (vat\DevObserverLib::checkVatRules()).
 *
 * Lancement : dev/test package=journal file=FormatOperationForUpdate
 */
class FormatOperationForUpdateTest extends \Test {

	public function testVatBeforeItsOperationIsNotALine(): void {

		$cOperationFormatted = new OperationWriteUi()->formatOperationForUpdate(new \bank\Cashflow(), $this->group(vatId: 10, chargeId: 12));

		$this->assertEquals([11, 12], $this->getIds($cOperationFormatted), 'la TVA n\'est pas une ligne du formulaire');
		$this->assertEquals(10, $this->getCharge($cOperationFormatted)['vatOperation']['id'], 'elle reste portée par sa ligne d\'origine');

	}

	public function testVatAfterItsOperationIsNotALine(): void {

		$cOperationFormatted = new OperationWriteUi()->formatOperationForUpdate(new \bank\Cashflow(), $this->group(vatId: 12, chargeId: 10));

		$this->assertEquals([10, 11], $this->getIds($cOperationFormatted), 'la TVA n\'est pas une ligne du formulaire');
		$this->assertEquals(12, $this->getCharge($cOperationFormatted)['vatOperation']['id'], 'elle reste portée par sa ligne d\'origine');

	}

	private function getIds(\Collection $cOperation): array {

		$ids = $cOperation->getColumn('id');
		sort($ids);

		return $ids;

	}

	private function getCharge(\Collection $cOperation): Operation {

		return $cOperation->find(fn($eOperation) => $eOperation['accountNumber'] === '613', limit: 1, default: new Operation());

	}

	/** Une charge, sa TVA et le fournisseur, triés par identifiant comme getByHash() les rend. */
	private function group(int $vatId, int $chargeId): \Collection {

		$cOperation = new \Collection([
			$vatId => new Operation(['id' => $vatId, 'accountNumber' => '44566', 'accountLabel' => '44566000', 'amount' => 20.00, 'operation' => new Operation(['id' => $chargeId])]),
			11 => new Operation(['id' => 11, 'accountNumber' => '401', 'accountLabel' => '40100000', 'amount' => 120.00, 'operation' => new Operation()]),
			$chargeId => new Operation(['id' => $chargeId, 'accountNumber' => '613', 'accountLabel' => '61300000', 'amount' => 100.00, 'operation' => new Operation()]),
		]);

		$cOperation->sort('id');

		return $cOperation;

	}

}
