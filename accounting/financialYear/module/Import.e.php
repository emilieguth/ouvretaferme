<?php
namespace financialYear;

class Import extends ImportElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'financialYear' => FinancialYearElement::getSelection(),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCancel(): bool {

		return (
			in_array($this['status'], ImportLib::CANCELLABLE) and
			$this->isTaken() === FALSE
		);

	}

	/**
	 * Le rapprochement bancaire se relance sur un import terminé, seul à avoir écrit ses lignes de banque.
	 * ImportLib::requestAttach() le relit sous verrou.
	 */
	public function acceptAttach(): bool {

		return ($this['status'] === Import::DONE);

	}

	/**
	 * Seul un import terminé a des lignes à retirer. ImportLib::withdraw() relit son statut sous verrou, avec ce
	 * qui ferme le retrait.
	 */
	public function acceptWithdraw(): bool {

		return ($this['status'] === Import::DONE);

	}

	/**
	 * La file a pris la tâche de l'import (ImportLib::isTaskRunning()).
	 */
	public function isTaken(): bool {

		$cTask = \queue\TaskLib::getByElements(\structure\Structure::getConnected()['id'], ImportLib::TREAT, [$this['id']]);

		return (
			$cTask->offsetExists($this['id']) and
			ImportLib::isTaskRunning($cTask[$this['id']])
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('status')
			->replaceCheck(function(?string $status): bool {

				return ($status === Import::CANCELLED);

			})
			// Ici et non dans la validation de fec:doCancel, qui répondrait par une page introuvable : la
			// tâche a pu passer RUNNING entre l'affichage du bouton et le clic, et le refus se dit.
			->addAfterCheck('running', function(?string $status): bool {

				return ($this->isTaken() === FALSE);

			});

		$l->property('financialYearStatus')
			->addAfterCheck('balanced', function(?string $status): bool {

				return ($status !== Import::CLOSED or ImportLib::isBalanced($this));

			});

		$l->property('openingAction')
			->replaceCheck(function(?string $action): bool {

				return in_array($action, [Import::REPLACE, Import::SKIP], TRUE);

			});

	}
}
?>
