<?php
namespace financialYear;

class SelfConsumptionReversal extends SelfConsumptionReversalElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function properties(\PropertyList $l): void {

		// « J'ai déjà rendu cette TVA » ne porte ni montant ni date ; un montant saisi porte les deux, la date
		// étant celle de la déclaration qui le reprend.
		$l->property('amount')
			->addAfterCheck('empty', function(?float $amount, \PropertyList $l): bool {

				return ($l->isBuilt('status') === FALSE or $this['status'] !== SelfConsumptionReversal::ENTERED or $amount !== NULL);

			});

		$l->property('date')
			->addAfterCheck('empty', function(?string $date, \PropertyList $l): bool {

				return ($l->isBuilt('status') === FALSE or $this['status'] !== SelfConsumptionReversal::ENTERED or $date !== NULL);

			})
			->addAfterCheck('financialYear', function(?string $date): bool {

				$this['financialYear']->expects(['startDate', 'endDate']);

				return ($date === NULL or FinancialYearLib::isDateInFinancialYear($date, $this['financialYear']));

			});

	}

}
?>
