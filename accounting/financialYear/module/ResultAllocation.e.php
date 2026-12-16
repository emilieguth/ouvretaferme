<?php
namespace financialYear;

class ResultAllocation extends ResultAllocationElement {

	/**
	 * L'affectation appartient à son exercice, comme l'inventaire : c'est lui qui décide si elle
	 * peut encore s'écrire.
	 */
	public function canRead(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->canRead();

	}

	public function acceptWrite(): bool {

		$this->expects(['financialYear']);

		return $this['financialYear']->acceptAllocation();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('accountLabel')
			// L'autocomplétion rend une classe de plan comptable, les écritures veulent un compte à
			// huit chiffres. Normaliser avant de vérifier, sinon la vérification porte sur une forme
			// et l'écriture sur une autre.
			->addAfterCast('pad', function(mixed &$accountLabel): bool {

				$accountLabel = \account\AccountLabelLib::pad((string)$accountLabel);

				return TRUE;

			})
			->addAfterCheck('destination', function(string $accountLabel): bool {

				return ResultAllocationLib::isDestination($accountLabel);

			});

		$l->property('amount')
			// Zéro est refusé, et ce n'est pas la borne du schéma qui le dit : une part nulle n'est
			// pas une affectation, c'est une ligne qu'on aurait dû retirer. La laisser passer ferait
			// écrire deux écritures de 0,00 € dans le journal.
			->addAfterCheck('positive', function(float $amount): bool {

				return (round($amount, 2) > 0);

			});

	}

}
?>
