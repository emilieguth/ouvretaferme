<?php
namespace taxReturn;

/**
 * Le résultat fiscal de la 2033 (Result2033Lib) : la section B du 2033-B et le cadre II du 2033-D, depuis des cases
 * posées à la main. Fonction pure, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033Result
 */
class Form2033ResultTest extends \Test {

	/** Le résultat comptable se reporte dans sa colonne, réintégrations et déductions font le résultat avant imputation. */
	public function testBeforeDeficits(): void {

		$cases = Result2033Lib::compute($this->values(['310' => 40000, '316' => 1000, '318' => 2000, '324' => 3000, '330' => 4000, '251' => 500, '342' => 6000, '350' => 1500]), [
			['value' => 700],
			['value' => 300],
		]);

		$this->assertEquals([40000, 0], [$cases['312'], $cases['314']], 'un bénéfice comptable en 312');
		$this->assertEquals([1000, 1000], [$cases['780'], $cases['322']], 'le cadre C fait 780, reporté en 322');
		$this->assertEquals(40000 + 1000 + 2000 + 1000 + 3000 + 4000 + 500 - 6000 - 1500, $cases['352'], '352 additionne les réintégrations et retranche les déductions');
		$this->assertEquals(0, $cases['354'], 'pas de déficit');

		$cases = Result2033Lib::compute($this->values(['310' => -12000, '316' => 2000]), []);

		$this->assertEquals([0, 12000], [$cases['312'], $cases['314']], 'un déficit comptable en 314');
		$this->assertEquals([0, 10000], [$cases['352'], $cases['354']], 'les réintégrations réduisent le déficit fiscal');
		$this->assertEquals([0, 0], [$cases['780'], $cases['322']], 'un cadre C vide vaut zéro');

	}

	/**
	 * Une dépréciation de 20 € dont 8 € non déductibles (BOI-BIC-PROV-40-10-10 § 430) : l'exercice de la dotation, les
	 * 8 € font une ligne pré-calculée du cadre C, donc 780 et 322 ; l'exercice de la reprise, ils se déduisent en 350,
	 * avec les divers que les cessions y déduisent.
	 */
	public function testNonDeductibleDepreciation(): void {

		$amount = 20;
		$deductible = 12;
		$nonDeductible = $amount - $deductible;

		$lines = Result2033Lib::getLines($nonDeductible, [['id' => 1, 'key' => NULL, 'label' => 'Provision pour litige', 'value' => 700, 'computed' => NULL]]);

		$this->assertEquals([[ResultLib::DEPRECIATION_NOT_DEDUCTIBLE, $nonDeductible], [NULL, 700]], array_map(fn($line) => [$line['key'], $line['value']], $lines), 'la ligne pré-calculée, puis la ligne libre');

		$cases = Result2033Lib::compute($this->values(['310' => 10000]), $lines);

		$this->assertEquals([700 + $nonDeductible, 700 + $nonDeductible, 10000 + 700 + $nonDeductible], [$cases['780'], $cases['322'], $cases['352']], '780, reporté en 322, réintégré');

		$this->assertEquals([], Result2033Lib::getLines(NULL, []), 'sans part non déductible, aucune ligne');

		$noDisposal = ['cases' => ['599' => 0], 'participationShare' => 0, 'deferred' => 0, 'lossReintegrated' => 0, 'lossDeducted' => 1000];
		$noExcess = ['reintegrated' => NULL, 'deducted' => NULL, 'assets' => []];

		$precomputed = FixedAsset2033Lib::getPrecomputed($noDisposal, $noExcess, ['dotation' => NULL, 'recovery' => $nonDeductible]);

		$this->assertEquals(1000 + $nonDeductible, $precomputed['350'], 'la reprise s\'ajoute en 350 aux divers des cessions');

		$cases = Result2033Lib::compute($this->values(['310' => 10000, '350' => $precomputed['350']]), []);

		$this->assertEquals(10000 - 1000 - $nonDeductible, $cases['352'], 'et se déduit du résultat fiscal');

	}

	/** Les « dont » de 330 et de 350 et la part de loyers dispensée ne s'ajoutent pas une seconde fois. */
	public function testPartsAreNotAdded(): void {

		$cases = Result2033Lib::compute($this->values(['310' => 10000, '330' => 3000, '247' => 1000, '248' => 500, '350' => 2000, '346' => 2000, '249' => 800]), []);

		$this->assertEquals(10000 + 3000 - 2000, $cases['352'], 'seules les lignes comptent');

		$values = $this->values(['251' => 500, '249' => 800]);

		$this->assertEquals(['249' => ['value' => 800, 'line' => '251', 'lineValue' => 500, 'isAmount' => TRUE]], ResultLib::getPartsGaps(['249' => Form2033_2026Lib::PART_LINES['249']], $values), 'la part de loyers dispensée ne dépasse pas la fraction de loyers qu\'elle détaille');
		$this->assertEquals(['657' => ['value' => 4, 'line' => '376', 'lineValue' => 0, 'isAmount' => FALSE]], ResultLib::getPartsGaps(['657' => Form2033_2026Lib::PART_LINES['657']], $this->values(['657' => 4, '376' => NULL]), Form2033_2026Lib::COUNTS), 'un effectif se dit effectif, son écart ne se chiffre pas en euros');

	}

	/** 360 impute les déficits antérieurs sur tout le bénéfice jusqu'au million, puis sur la moitié de ce qui le dépasse. */
	public function testDeficitCeiling(): void {

		$this->assertEquals(400000, Result2033Lib::getDeficitCeiling(400000), 'sous le million, tout le bénéfice');
		$this->assertEquals(1000000, Result2033Lib::getDeficitCeiling(1000000), 'au million, le million');
		$this->assertEquals(1000000 + 500000, Result2033Lib::getDeficitCeiling(2000000), 'au-delà, la moitié de l\'excédent s\'ajoute');
		$this->assertEquals(1000000, Result2033Lib::getDeficitCeiling(1000001), 'la moitié d\'un euro s\'arrondit à l\'euro inférieur');

		$cases = Result2033Lib::compute($this->values(['310' => 300000, '982' => 100000, '982bis' => 50000]), []);

		$this->assertEquals(150000, $cases['360'], 'des déficits plus petits que le bénéfice s\'imputent en entier');
		$this->assertEquals(150000, $cases['370'], '370 est le bénéfice après imputation');
		$this->assertEquals([150000, 0], [$cases['983'], $cases['984']], 'tout est imputé, rien ne reste');
		$this->assertEquals(0, $cases['870'], 'plus rien à reporter');

		$cases = Result2033Lib::compute($this->values(['310' => 300000, '982' => 500000]), []);

		$this->assertEquals(300000, $cases['360'], 'sous le million, l\'imputation s\'arrête au bénéfice');
		$this->assertEquals([0, 0], [$cases['370'], $cases['372']], 'le résultat après imputation est nul');
		$this->assertEquals([300000, 200000], [$cases['983'], $cases['984']], 'le reste demeure reportable');
		$this->assertEquals(200000, $cases['870'], 'et se reporte');

		$cases = Result2033Lib::compute($this->values(['310' => 3000000, '982' => 5000000]), []);

		$this->assertEquals(2000000, $cases['360'], 'au-delà du million, un million et la moitié des deux millions qui le dépassent');
		$this->assertEquals(1000000, $cases['370'], 'le reste du bénéfice est imposé');
		$this->assertEquals(3000000, $cases['984'], 'et le reste des déficits se reporte');

	}

	/** Un exercice en déficit n'impute rien, et son déficit rejoint ceux à reporter, moins ce qui est reporté en arrière. */
	public function testDeficitOfTheYear(): void {

		$cases = Result2033Lib::compute($this->values(['310' => -20000, '982' => 30000]), []);

		$this->assertEquals(0, $cases['360'], 'rien ne s\'impute sur un déficit');
		$this->assertEquals([0, 20000], [$cases['370'], $cases['372']], 'le déficit après imputation');
		$this->assertEquals([0, 30000, 20000, 50000], [$cases['983'], $cases['984'], $cases['860'], $cases['870']], '870 additionne les déficits reportables et celui de l\'exercice');

		$cases = Result2033Lib::compute($this->values(['310' => -20000, '982' => 30000, '356' => 5000]), []);

		$this->assertEquals(15000, $cases['372'], 'le report en arrière sort de 372');
		$this->assertEquals(15000, $cases['860'], '860 reprend 372');
		$this->assertEquals(45000, $cases['870'], 'et 870 ne le retranche pas une seconde fois');

	}

	/** Un premier exercice n'a aucun déficit antérieur : 982 vide vaut zéro. */
	public function testFirstYear(): void {

		$cases = Result2033Lib::compute($this->values(['310' => 8000]), []);

		$this->assertEquals([0, 8000, 0, 0, 0], [$cases['360'], $cases['370'], $cases['983'], $cases['984'], $cases['870']], 'rien à imputer ni à reporter');

	}

	/** Le report en arrière ne dépasse ni le déficit de l'exercice ni le million. */
	public function testCarryBackGap(): void {

		$this->assertEquals([], Result2033Lib::getCarryBackGap(0, 0), 'pas de report, pas d\'écart');
		$this->assertEquals([], Result2033Lib::getCarryBackGap(20000, 20000), 'tout le déficit');
		$this->assertEquals(20001, Result2033Lib::getCarryBackGap(20001, 20000)['value'] ?? NULL, 'plus que le déficit');
		$this->assertEquals([], Result2033Lib::getCarryBackGap(1000000, 3000000), 'le million');
		$this->assertEquals(1000001, Result2033Lib::getCarryBackGap(1000001, 3000000)['value'] ?? NULL, 'plus que le million');

	}

	/** 324 réintègre l'impôt sur les bénéfices et ses suppléments, jamais l'intégration fiscale ni le report en arrière. */
	public function testCorporateTaxIsReintegrated(): void {

		$computed = TaxReturnLib::getPrecomputed([
			'69500000' => 3000.4,
			'69600000' => 500.0,
			'69800000' => 200.0,
			'69900000' => -400.0,
			'63500000' => 900.0,
		], TRUE, Form2033_2026Lib::class);

		$this->assertEquals(3500, $computed['324'], '695 et 696, sans 698, 699 ni les impôts et taxes déductibles');
		$this->assertEquals(0, TaxReturnLib::getPrecomputed([], TRUE, Form2033_2026Lib::class)['324'], 'sans impôt sur les bénéfices, zéro');

		$case = ResultLib::getPrecomputedEntries($computed, [])['324'];

		$this->assertEquals([3500, FALSE, FALSE], [$case['value'], $case['isManual'], $case['isToFill']], 'la case porte son calcul sans demander de saisie');

		$cases = Result2033Lib::compute($this->values(['310' => 10000, '324' => $case['value']]), []);

		$this->assertEquals(13500, $cases['352'], 'et se réintègre au résultat fiscal');

	}

	/** Une case saisie fait varier les cases qu'elle compose, et seulement elles. */
	public function testDependents(): void {

		$this->assertEquals(['356', '372', '860', '870'], Result2033Lib::getDependents('356'), '356 ne touche que le déficit');
		$this->assertEquals(['247'], Result2033Lib::getDependents('247'), 'un « dont » ne compose rien');
		$this->assertEquals(TRUE, in_array('322', Result2033Lib::getLineDependents(Result2033Lib::PROVISIONS), TRUE), 'les lignes du cadre C font 322');

		foreach(Result2033Lib::DEPENDENTS as $code => $dependents) {
			$this->assertEquals([], array_diff($dependents, array_keys(Result2033Lib::compute($this->values([]), []))), $code.' ne fait varier que des cases calculées');
		}

	}

	/**
	 * Toutes les cases que lit le calcul, vides sauf celles qu'on pose, comme une case à renseigner jamais saisie.
	 */
	private function values(array $values): array {

		$cases = array_fill_keys(['310', '316', '318', '324', '330', '247', '248', '251', '249', '342', '350', '346', '356', '982', '982bis', '982ter'], NULL);

		return array_replace($cases, $values);

	}

}
?>
