<?php
namespace asset;

/**
 * Une ligne de charge imputée à un bien, pour en connaître le coût d'usage (chantier pieces-justificatives,
 * lot frais-immo). Le frais ne change ni la valeur du bien ni son plan (F-02), et ne fige pas l'écriture (F-05) :
 * c'est une information de gestion.
 */
class Expense extends ExpenseElement {

	public static function getSelection(): array {

		return [
			'operation' => ExpenseLib::getOperationSelection(),
			'asset' => ExpenseLib::getAssetSelection(),
		] + parent::getSelection();

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/** Le livre des recettes n'a pas d'écriture de charge détaillée, donc aucun frais à imputer (F-12). */
	public function acceptCreate(): bool {

		$this->expects(['asset']);

		return (
			$this['asset']->acceptExpense() and
			\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() === FALSE
		);

	}

	public static function properties(\PropertyList $l): void {

		// Un identifiant posté n'arrive qu'avec son id : les deux étapes relisent ce que les suivantes demandent
		$l->property('asset')
			->addAfterCheck('eligible', function(Asset &$eAsset): bool {

				$eAsset = ExpenseLib::getAsset($eAsset);

				return ($eAsset->notEmpty() and $eAsset->acceptExpense());

			});

		$l->property('operation')
			->addAfterCheck('eligible', function(\journal\Operation &$eOperation): bool {

				$eOperation = ExpenseLib::getOperation($eOperation);

				return ($eOperation->notEmpty() and $eOperation->acceptExpense());

			})
			->addAfterCheck('date', function(\journal\Operation $eOperation, \PropertyList $l): bool {

				$l->skipIfNotBuilt('asset');

				return $this['asset']->acceptExpenseDate($eOperation['date']);

			});

		$l->property('amount')
			// Un frais va dans le sens de sa ligne : un avoir fait baisser le coût, une dépense ne le fait jamais (FI-06, FI-08)
			->addAfterCheck('sign', function(float $amount, \PropertyList $l): bool {

				// Un frais modifié a déjà sa ligne, lue par getSelection() ; un frais neuf la reçoit de l'étape d'au-dessus
				if($this->exists() === FALSE) {
					$l->skipIfNotBuilt('operation');
				}

				$expected = $this['operation']->getExpenseAmount();

				return ($amount !== 0.0 and ($amount > 0) === ($expected > 0));

			});

	}

}
?>
