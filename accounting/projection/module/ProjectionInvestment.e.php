<?php
namespace projection;

/**
 * Un investissement se lit et s'écrit comme son prévisionnel : par les administrateurs, sur les deux
 * périodes ouvertes à l'écriture. `projection` porte les réglages du prévisionnel
 * (`ProjectionLib::prepareSettings()`), dont il lit les taux de la zone.
 */
class ProjectionInvestment extends ProjectionInvestmentElement {

	public function canRead(): bool {

		$this->expects(['projection']);

		return $this['projection']->canRead();

	}

	public function acceptWrite(): bool {

		$this->expects(['projection']);

		return $this['projection']->acceptUpdate();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('vatRate')
			->addAfterCheck('rate', function(float $vatRate): bool {

				$this['projection']->expects(['vatRates']);

				return in_array($vatRate, $this['projection']['vatRates'], TRUE);

			});

	}

}
?>
