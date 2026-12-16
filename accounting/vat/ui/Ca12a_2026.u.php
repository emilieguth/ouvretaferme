<?php
namespace vat;

/**
 * Rendu du 3517-AGR-SD CA12A/CA12AE de l'exercice 2026 (cf. Ca12a_2026Lib pour le calcul et les sources). La ligne 35C
 * sort, et le cadre V ventile les produits pétroliers comme la CA3 2027.
 */
class Ca12a_2026Ui extends Ca12a_2025Ui {

	protected function getElectricityNetworks(): string {

		return '';

	}

	protected function getExciseRows(): string {

		$h = $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseOthersLines();
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);

		return $h;

	}

	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'YA', 'WA', 'M4', 'M5', 'M6'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'ZA', 'WB', 'ZB', 'M7', 'M8', 'M9'], 'Z5'],
		]);

	}

}
?>
