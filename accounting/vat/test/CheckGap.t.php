<?php
namespace vat;

/**
 * Les lignes de l'onglet « Contrôle » de la déclaration de TVA (VatLib::getCheckRows()).
 *
 * L'écart entre la TVA calculée sur les ventes et la TVA collectée au 44571 se juge en valeur absolue : une
 * TVA collectée qui manque de plusieurs euros est une forte incohérence, comme une TVA collectée en trop. Sans
 * valeur absolue, toute TVA collectée inférieure à la calculée, même de plusieurs centaines d'euros, passait
 * pour une différence faible.
 *
 * Test unitaire, sans base de données : le contrôle se monte en tableau, comme VatLib::getForCheck() le rend.
 *
 * Lancement : dev/test package=vat file=CheckGap
 */
class CheckGapTest extends \Test {

	/**
	 * @param array $rates Pour chaque taux, [TVA calculée, TVA collectée]
	 */
	private function check(array $rates): array {

		$check = ['sales' => [], 'taxes' => [], 'deposits' => []];

		foreach($rates as $vatRate => [$calculated, $collected]) {

			$key = (string)$vatRate;

			$check['sales'][$key] = ['vatRate' => (float)$vatRate, 'amount' => round($calculated * 100 / (float)$vatRate, 2), 'tax' => $calculated];

			if($collected !== NULL) {
				$check['taxes'][\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT][$key] = ['amount' => $collected];
			}

		}

		return $check;

	}

	public function testGapIsAbsolute(): void {

		$cases = [
			'TVA collectée égale' => [100.0, 100.0, VatSetting::GAP_NONE],
			'égale à l\'euro près' => [100.2, 99.8, VatSetting::GAP_NONE],
			'TVA collectée plus faible d\'un euro' => [100.0, 99.0, VatSetting::GAP_SMALL],
			'TVA collectée plus forte d\'un euro' => [100.0, 101.0, VatSetting::GAP_SMALL],
			'TVA collectée plus faible de cinq euros' => [100.0, 95.0, VatSetting::GAP_LARGE],
			'TVA collectée plus forte de cinq euros' => [100.0, 105.0, VatSetting::GAP_LARGE],
			'TVA collectée plus forte de 400 euros' => [100.0, 500.0, VatSetting::GAP_LARGE],
			'aucune TVA collectée' => [100.0, NULL, VatSetting::GAP_LARGE],
		];

		foreach($cases as $label => [$calculated, $collected, $expected]) {

			$rows = VatLib::getCheckRows($this->check(['20' => [$calculated, $collected]]));

			$this->assertEquals($expected, $rows['rates']['20']['gap'], $label.' : niveau du taux');
			$this->assertEquals($expected, $rows['total']['gap'], $label.' : niveau du total, un seul taux');
			$this->assertEquals($expected !== VatSetting::GAP_NONE, $rows['hasIncoherence'], $label.' : incohérence signalée');

		}

	}

	/** Un écart sur un taux, compensé par l'écart inverse d'un autre, reste une incohérence. */
	public function testGapCompensatedOnTotal(): void {

		$rows = VatLib::getCheckRows($this->check([
			'20' => [100.0, 110.0],
			'5.5' => [50.0, 40.0],
		]));

		$this->assertEquals(VatSetting::GAP_LARGE, $rows['rates']['20']['gap'], 'le taux de 20 % porte 10 € de trop');
		$this->assertEquals(VatSetting::GAP_LARGE, $rows['rates']['5.5']['gap'], 'le taux de 5,5 % porte 10 € de moins');
		$this->assertEquals(150.0, $rows['total']['calculated'], 'total calculé');
		$this->assertEquals(150.0, $rows['total']['collected'], 'total collecté');
		$this->assertEquals(VatSetting::GAP_NONE, $rows['total']['gap'], 'les deux écarts se compensent sur le total');
		$this->assertTrue($rows['hasIncoherence'], 'un taux en écart suffit à signaler l\'incohérence');

	}

	/** La différence ne se dit faible que si aucun taux ne porte un fort écart, même quand le total n'en porte qu'un faible. */
	public function testSmallGapOnly(): void {

		$rows = VatLib::getCheckRows($this->check(['20' => [100.0, 101.0]]));
		$this->assertTrue($rows['hasSmallGapOnly'], 'un euro de trop sur un seul taux');

		$rows = VatLib::getCheckRows($this->check([
			'20' => [100.0, 110.0],
			'5.5' => [50.0, 41.0],
		]));

		$this->assertEquals(VatSetting::GAP_SMALL, $rows['total']['gap'], 'un euro d\'écart sur le total');
		$this->assertFalse($rows['hasSmallGapOnly'], 'le taux de 20 % porte 10 € de trop');

	}

	public function testNoSales(): void {

		$rows = VatLib::getCheckRows($this->check([]));

		$this->assertEquals([], $rows['rates'], 'aucune vente, aucune ligne');
		$this->assertEquals(0.0, $rows['total']['calculated'], 'rien de calculé');
		$this->assertFalse($rows['hasIncoherence'], 'rien à signaler');

	}

}
?>
