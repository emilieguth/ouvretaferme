<?php
namespace taxReturn;

/**
 * Le résultat fiscal de la société à l'impôt sur les sociétés au réel simplifié : la partie B du 2033-B, des lignes
 * 312 et 314 aux lignes 370 et 372, le cadre C du 2033-D qui fait la ligne 322 et le cadre II du 2033-D, les
 * déficits reportables. Les cases à renseigner et la précalculée 324 viennent de `Form2033_2026Lib`, ce qui suit se
 * calcule depuis elles.
 *
 * Le report en avant des déficits suit l'article 209 du CGI, I, troisième alinéa : le déficit antérieur s'impute
 * dans la limite de 1 000 000 €, majorée de 50 % du bénéfice qui excède ce montant. La majoration du quatrième
 * alinéa, réservée aux abandons de créances consentis dans une procédure collective ou une conciliation, n'est
 * pas calculée. Le déficit reporté en arrière cesse d'être reportable (article 220 quinquies du CGI, I) : il sort
 * des déficits à reporter par la ligne 372, et une seule fois.
 *
 * Deux formules sont déduites, la notice 2033-NOT-SD n'en donnant aucune : 372 = 354 − 356, du libellé de la
 * ligne équivalente du 2058-A (« déficit reportable en avant »), et 984 = 982 + 982 bis − 983, la notice disant
 * seulement « la fraction des déficits qui n'a pas pu être imputée ».
 */
class Result2033Lib {

	/**
	 * Le groupe des lignes du cadre C du 2033-D, les dotations aux provisions et charges à payer non déductibles. C'est
	 * un nom de groupe et non un numéro du Cerfa : un groupe qui porterait le code d'une case se confondrait avec elle à
	 * la vérification du code d'une saisie. Sa seule ligne pré-calculée est la part non déductible des dépréciations
	 * d'immobilisations, comme au cadre C du 2139-E.
	 */
	const PROVISIONS = 'provisions2033';

	const LINES = [
		self::PROVISIONS => [ResultLib::DEPRECIATION_NOT_DEDUCTIBLE],
	];

	const REINTEGRATIONS = ['316', '318', '322', '324', '330', '251'];
	const DEDUCTIONS = ['342', '350'];

	const DEFICIT_CEILING = 1000000;
	const CARRY_BACK_CEILING = 1000000;

	/**
	 * Les cases que fait varier chaque case à renseigner ou la ligne d'un groupe, dans l'ordre du formulaire. Tout
	 * ce qui compose le résultat avant imputation fait varier la suite entière ; 356 ne touche que 372 et ce qui
	 * en découle, 982 et 982 bis que l'imputation. Le total du cadre C (780) n'y est pas : il se redessine avec
	 * le cadre.
	 */
	const DEPENDENTS = [
		self::PROVISIONS => ['322', '352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'316' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'318' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'324' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'330' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'251' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'342' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'350' => ['352', '354', '360', '370', '372', '983', '984', '860', '870'],
		'356' => ['372', '860', '870'],
		'982' => ['360', '370', '983', '984', '870'],
		'982bis' => ['360', '370', '983', '984', '870'],
	];

	/**
	 * Les lignes du cadre C : la part non déductible des dotations aux dépréciations de l'exercice, puis les lignes
	 * libres.
	 *
	 * @param ?int $depreciation La part non déductible des dotations aux dépréciations (TaxReturnLib::getNonDeductibleDepreciation())
	 * @param array $lines Les lignes saisies du cadre C, telles que `EntryLib::getByFinancialYear()` les rend
	 */
	public static function getLines(?int $depreciation, array $lines): array {
		return ResultLib::getLines(self::PROVISIONS, [ResultLib::DEPRECIATION_NOT_DEDUCTIBLE => $depreciation], $lines, FALSE, FALSE);
	}

	/**
	 * Les cases calculées de la partie B et du cadre II, par code.
	 *
	 * @param array $values La valeur de chaque case du feuillet, saisies comprises, une case vide comptant pour zéro
	 * @param array $lines Les lignes du cadre C (getLines())
	 */
	public static function compute(array $values, array $lines): array {

		$cases = [];

		$result = (int)$values['310'];

		$cases['312'] = max($result, 0);
		$cases['314'] = max(-$result, 0);

		$cases['780'] = array_sum(array_map(fn($line) => (int)$line['value'], $lines));
		$cases['322'] = $cases['780'];

		$values = $cases + $values;

		$beforeDeficits = $result;

		foreach(self::REINTEGRATIONS as $code) {
			$beforeDeficits += (int)$values[$code];
		}

		foreach(self::DEDUCTIONS as $code) {
			$beforeDeficits -= (int)$values[$code];
		}

		$cases['352'] = max($beforeDeficits, 0);
		$cases['354'] = max(-$beforeDeficits, 0);

		$available = self::getDeficitAvailable($values);

		$cases['360'] = ($cases['352'] > 0) ? min($available, self::getDeficitCeiling($cases['352'])) : 0;

		$cases['370'] = $cases['352'] - $cases['360'];

		// Pas de plancher : un report en arrière plus grand que le déficit est une erreur de saisie, que
		// getCarryBackGap() signale au lieu de la masquer
		$cases['372'] = $cases['354'] - (int)$values['356'];

		$cases['983'] = $cases['360'];
		$cases['984'] = $available - $cases['983'];
		$cases['860'] = $cases['372'];
		$cases['870'] = $cases['984'] + $cases['860'];

		return $cases;

	}

	/**
	 * Les déficits antérieurs reportables : ceux restant à reporter au titre de l'exercice précédent (982) et ceux
	 * transférés de plein droit (982 bis), une case vide comptant pour zéro.
	 */
	public static function getDeficitAvailable(array $values): int {
		return (int)$values['982'] + (int)$values['982bis'];
	}

	/**
	 * Ce qu'un bénéfice peut absorber de déficits antérieurs : tout le bénéfice jusqu'au million, puis le million
	 * et la moitié de ce qui le dépasse (article 209 du CGI, I). La moitié s'arrondit à l'euro inférieur, pour ne
	 * jamais imputer plus que la limite.
	 */
	public static function getDeficitCeiling(int $profit): int {

		if($profit <= self::DEFICIT_CEILING) {
			return $profit;
		}

		return self::DEFICIT_CEILING + intdiv($profit - self::DEFICIT_CEILING, 2);

	}

	/**
	 * Le report en arrière qui dépasse ce que l'article 220 quinquies du CGI, I, admet au plus : le déficit de
	 * l'exercice, et 1 000 000 €. La limite tirée du bénéfice de l'exercice précédent ne se contrôle pas : elle n'en
	 * retient que la fraction non distribuée, hors bénéfice exonéré ou ayant donné lieu à un impôt payé au moyen de
	 * crédits d'impôt (même I, premier alinéa), et aucune case de la liasse ne porte ces fractions.
	 */
	public static function getCarryBackGap(int $carryBack, int $deficit): array {

		if(
			$carryBack > $deficit or
			$carryBack > self::CARRY_BACK_CEILING
		) {
			return ['value' => $carryBack, 'deficit' => $deficit, 'ceiling' => self::CARRY_BACK_CEILING];
		}

		return [];

	}

	/**
	 * Les cases que fait varier la saisie de celle-ci : elle-même et ce qu'elle compose, au 2033-E pour une saisie
	 * de la valeur ajoutée, au 2033-B sinon.
	 */
	public static function getDependents(string $code): array {

		if(array_key_exists($code, ValueAddedLib::DEPENDENTS)) {
			return ValueAddedLib::getDependents($code);
		}

		return array_merge([$code], self::DEPENDENTS[$code] ?? []);

	}

	/**
	 * Les cases que font varier les lignes d'un groupe.
	 */
	public static function getLineDependents(string $group): array {
		return self::DEPENDENTS[$group];
	}

}
?>
