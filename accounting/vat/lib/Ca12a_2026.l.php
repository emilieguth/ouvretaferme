<?php
namespace vat;

/**
 * Formulaire 3517-AGR-SD CA12A/CA12AE, millésime 2026, celui de l'exercice clos au 31/12/2026, transcrit du cahier des
 * charges EDI-TVA 2027 (version NDOC 34/00, cartouche du 02/11/2026). Le numéro Cerfa du papier n'est pas publié au
 * 2026-11-23.
 *
 * Ce qui disparaît : la ligne 35C, contribution due par les gestionnaires des réseaux publics d'électricité (4236, LM).
 *
 * Ce qui apparaît, au cadre V, comme sur la CA3 2027 (`Ca3_2027Lib`) : le crédit des transporteurs routiers et des taxis
 * se déclare brut, diminué de l'avance des taxis, et s'impute net ; la ligne gagne une taxe due (ZA), et les autres
 * usages des produits pétroliers un reliquat (WA) ou une taxe due (WB). Les cadres des fournisseurs d'énergie ne sont
 * pas repris : ils ne portent que l'accise sur les produits pétroliers et assimilés et la CPSSP, qu'une structure qui
 * déclare sur Ouvretaferme ne collecte pas.
 *
 * Le report des avoirs qui dépassent les ventes d'un taux en ligne 20 vient de `Ca12a_2025Lib::collect()`, par
 * héritage : la notice de ce millésime n'est pas publiée au 2026-12-01, et la règle est lue dans la notice 50452#25.
 */
class Ca12a_2026Lib extends Ca12a_2025Lib {

	public static function getYear(): int {
		return 2026;
	}

	/**
	 * Ligne 67 - tarif du II 1° de l'article 1613 quater du CGI pour 2026, l'année de l'exercice, fixé par la loi et non
	 * indexé : l'indexation du II n'est écrite qu'au 2°, pour les édulcorants.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Table 3517BCA12A de l'exercice clos au 31/12/2026 (NDOC 34/00) : celle de 2025 sans la ligne 35C (LM).
	 */
	const EDI_CODES = [
		// Cadre I - opérations non taxées
		'0037' => ['DA', 'MOA', '00'],
		'0032' => ['DB', 'MOA', '01'],
		'0033' => ['DC', 'MOA', '02'],
		'0034' => ['DD', 'MOA', '03'],
		'0047' => ['DF', 'MOA', '2A'],
		'0029' => ['DY', 'MOA', '3B'],
		'0052' => ['PF', 'MOA', '3C'],
		'0055' => ['PG', 'MOA', '3D'],
		// Cadre I - opérations taxées, base puis taxe
		'0207-base' => ['DK', 'MOA', '04'], '0207' => ['EK', 'MOA', '04'],
		'0151-base' => ['DQ', 'MOA', '5A'], '0151' => ['EQ', 'MOA', '5A'],
		'0105-base' => ['DE', 'MOA', '5C'], '0105' => ['EE', 'MOA', '5C'],
		'0100-base' => ['DU', 'MOA', '06'], '0100' => ['EU', 'MOA', '06'],
		'0201-base' => ['DV', 'MOA', '07'], '0201' => ['EV', 'MOA', '07'],
		'0900-base' => ['DH', 'MOA', '08'], '0900' => ['EH', 'MOA', '08'],
		'0950-base' => ['DJ', 'MOA', '09'], '0950' => ['EJ', 'MOA', '09'],
		'0210-base' => ['PH', 'MOA', 'I1'], '0210' => ['PJ', 'MOA', 'I1'],
		'0211-base' => ['SQ', 'MOA', 'I2'], '0211' => ['SR', 'MOA', 'I2'],
		'0212-base' => ['SS', 'MOA', 'I3'], '0212' => ['ST', 'MOA', 'I3'],
		'0213-base' => ['SU', 'MOA', 'I4'], '0213' => ['SV', 'MOA', 'I4'],
		'0214-base' => ['SW', 'MOA', 'I5'], '0214' => ['SX', 'MOA', 'I5'],
		'0215-base' => ['SY', 'MOA', 'I6'], '0215' => ['SZ', 'MOA', 'I6'],
		'0030-base' => ['DZ', 'MOA', '9B'], '0030' => ['EZ', 'MOA', '9B'],
		'0044-base' => ['DR', 'MOA', '9C'], '0044' => ['DS', 'MOA', '9C'],
		'0970-base' => ['DL', 'MOA', '10'], '0970' => ['EL', 'MOA', '10'],
		'0980-base' => ['DM', 'MOA', '11'], '0980' => ['EM', 'MOA', '11'],
		'0981-base' => ['DN', 'MOA', '12'], '0981' => ['EN', 'MOA', '12'],
		'0031-base' => ['DP', 'MOA', '13'], '0031' => ['EP', 'MOA', '13'],
		'0600' => ['ER', 'MOA', '14'],
		'0602' => ['RC', 'MOA', '4B'],
		'15-number' => ['ES', 'MOA', '15'],
		// Cadres II et III - TVA déductible et résultat
		'0703' => ['FA', 'MOA', '17'],
		'0702' => ['FB', 'MOA', '18'],
		'0058' => ['FC', 'MOA', '19'],
		'0059' => ['FD', 'MOA', '20'],
		'20A' => ['FG', 'PCD', '20A'],
		'0603' => ['RD', 'MOA', '2B'],
		'21-number' => ['FF', 'MOA', '21'],
		'8900' => ['GA', 'MOA', '23'],
		'0705' => ['GB', 'MOA', '24'],
		'0018' => ['HA', 'MOA', '25'],
		'28-number' => ['JA', 'MOA', '28'],
		'29-number' => ['JB', 'MOA', '29'],
		'0020' => ['JC', 'MOA', '30'],
		// Cadre IV - taxes assimilées
		'4220' => ['LF', 'MOA', '31'],
		'4213-base' => ['SJ', 'MOA', '33'], '4213' => ['LC', 'MOA', '33'],
		'4326' => ['UR', 'MOA', '34'],
		'4314' => ['UQ', 'MOA', '35'],
		'4253' => ['RM', 'MOA', '50A'],
		'4254' => ['RN', 'MOA', '50B'],
		'4247' => ['RG', 'MOA', '51'],
		'4248' => ['RH', 'MOA', '52'],
		'4249-number' => ['SL', 'QTY', '53'], '4249' => ['RJ', 'MOA', '53'],
		'4250-number' => ['SM', 'QTY', '54'], '4250' => ['RK', 'MOA', '54'],
		'4273' => ['RP', 'MOA', '55'],
		'4274' => ['RQ', 'MOA', '56'],
		'4321-a' => ['TK', 'MOA', '56A'], '4321-b' => ['TL', 'MOA', '56A'], '4321' => ['TM', 'MOA', '56A'],
		'4268-base' => ['SH', 'MOA', '57'], '4268' => ['RR', 'MOA', '57'],
		'4270-base' => ['SK', 'MOA', '58'], '4270' => ['RS', 'MOA', '58'],
		'4269-base' => ['SC', 'MOA', '59'], '4269' => ['RT', 'MOA', '59'],
		'4271-base' => ['SD', 'MOA', '60'], '4271' => ['RU', 'MOA', '60'],
		'4303-1a-number' => ['NQ', 'QTY', '60A'], '4303-1a-sub-number' => ['NV', 'QTY', '60A'], '4303-1a-tax' => ['PA', 'MOA', '60A'],
		'4303-1b-number' => ['NR', 'QTY', '60A'], '4303-1b-sub-number' => ['NW', 'QTY', '60A'], '4303-1b-tax' => ['PB', 'MOA', '60A'],
		'4303-2a-number' => ['NS', 'QTY', '60A'], '4303-2a-sub-number' => ['NX', 'QTY', '60A'], '4303-2a-tax' => ['PC', 'MOA', '60A'],
		'4303-2b-number' => ['NT', 'QTY', '60A'], '4303-2b-sub-number' => ['NY', 'QTY', '60A'], '4303-2b-tax' => ['PD', 'MOA', '60A'],
		'4303-3-number' => ['NU', 'QTY', '60A'], '4303-3-sub-number' => ['NZ', 'QTY', '60A'], '4303-3-tax' => ['PE', 'MOA', '60A'],
		'4303' => ['NP', 'MOA', '60A'],
		'4323' => ['TA', 'MOA', '60B'],
		'4323-1' => ['TR', 'QTY', '60B'], '4323-2' => ['TS', 'QTY', '60B'], '4323-3' => ['TT', 'QTY', '60B'], '4323-4' => ['TU', 'QTY', '60B'], '4323-5' => ['TV', 'QTY', '60B'],
		'4313' => ['TB', 'MOA', '60C'], '4313-number' => ['UP', 'QTY', '60C'],
		'4335' => ['YR', 'MOA', '60D'],
		'4335-1' => ['ZP', 'QTY', '60D'], '4335-2' => ['GN', 'QTY', '60D'], '4335-3' => ['YD', 'QTY', '60D'], '4335-4' => ['YX', 'QTY', '60D'], '4335-5' => ['ZQ', 'QTY', '60D'],
		'4294-number' => ['TW', 'QTY', '66'], '4294' => ['TZ', 'MOA', '66'],
		'4296-number' => ['TX', 'QTY', '67'], '4296' => ['UA', 'MOA', '67'],
		'4295-number' => ['TY', 'QTY', '68'], '4295' => ['UB', 'MOA', '68'],
		// Récapitulation
		'40-number' => ['NB', 'MOA', '40'],
		'36-number' => ['MA', 'MOA', '36'],
		'8002' => ['MB', 'MOA', '37'],
		'8003' => ['MC', 'MOA', '38'],
		'8901' => ['NA', 'MOA', '39'],
		'9992' => ['NC', 'MOA', '41'],
		'8103' => ['UW', 'MOA', 'X5'],
		'8113' => ['VB', 'MOA', 'Y5'],
		'8123' => ['VL', 'MOA', 'Z5'],
		// Cadre V - accises : crédit constaté, imputé, reliquat, taxe due. Le code YA est la majoration M2, la ligne YA
		// porte XP.
		'electricite' => ['WP', 'MOA', ''], 'X1' => ['US', 'MOA', 'X1'], 'Y1' => ['UX', 'MOA', 'Y1'], 'Z1' => ['WW', 'MOA', 'Z1'],
		'gaz' => ['WQ', 'MOA', ''], 'X2' => ['UT', 'MOA', 'X2'], 'Y2' => ['UY', 'MOA', 'Y2'], 'Z2' => ['WT', 'MOA', 'Z2'],
		'charbon' => ['WR', 'MOA', ''], 'X3' => ['UU', 'MOA', 'X3'], 'Y3' => ['UZ', 'MOA', 'Y3'], 'Z3' => ['WU', 'MOA', 'Z3'],
		'others' => ['XM', 'MOA', ''], 'XA' => ['XN', 'MOA', 'XA'], 'YA' => ['XP', 'MOA', 'YA'],
		'ZB' => ['XQ', 'MOA', 'ZB'],
		'electricite-majoration' => ['XY', 'MOA', ''], 'M1' => ['YW', 'MOA', 'M1'], 'M4' => ['XZ', 'MOA', 'M4'], 'M7' => ['YS', 'MOA', 'M7'],
		'gaz-majoration' => ['ZL', 'MOA', ''], 'M2' => ['YA', 'MOA', 'M2'], 'M5' => ['YU', 'MOA', 'M5'], 'M8' => ['ZM', 'MOA', 'M8'],
		'charbon-majoration' => ['YB', 'MOA', ''], 'M3' => ['YV', 'MOA', 'M3'], 'M6' => ['ZN', 'MOA', 'M6'], 'M9' => ['GM', 'MOA', 'M9'],
		// Lignes du cadre V nouvelles en 2026 : avance des taxis et crédit net, taxe due des transporteurs routiers et
		// taxis, reliquat et taxe due des autres usages (dictionnaire 3517BCA12A, NDOC 34/00)
		'others-advance' => ['WY', 'MOA', ''], 'others-net' => ['YF', 'MOA', ''],
		'ZA' => ['GQ', 'MOA', 'ZA'], 'WA' => ['YE', 'MOA', 'WA'], 'WB' => ['YY', 'MOA', 'WB'],
		'total' => ['VK', 'MOA', ''], 'X4' => ['UV', 'MOA', 'X4'], 'Y4' => ['VA', 'MOA', 'Y4'], 'Z4' => ['VF', 'MOA', 'Z4'],
	];

	const EDI_EXCISE_FIELDS = [
		'electricite', 'gaz', 'charbon', 'others', 'others-advance', 'others-net',
		'electricite-majoration', 'gaz-majoration', 'charbon-majoration', 'total',
		'X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3', 'X4', '8103',
		'Y1', 'Y2', 'Y3', 'YA', 'WA', 'M4', 'M5', 'M6', 'Y4', '8113',
		'Z1', 'Z2', 'Z3', 'ZA', 'WB', 'M7', 'M8', 'M9',
	];

	/**
	 * Cadre IV : la ligne 35C sort.
	 */
	const ANNEX_TAX_FIELDS = [
		'4220', // ligne 31 - taxe sur le chiffre d'affaires des exploitants agricoles
		'4213', '4326', '4314',
		'4253', '4254', '4247', '4248', '4249', '4250', // redevances sanitaires
		'4273', '4274', '4321', // phytosanitaire et produits phytopharmaceutiques
		'4268', '4270', '4269', '4271',
		'4303', '4323', '4313', '4335', // véhicules
		'4294', '4296', '4295', // boissons non alcooliques
	];

	/**
	 * Accises sur les énergies : la ligne des transporteurs routiers et des taxis impute et rembourse son crédit net.
	 */
	const EXCISES = [
		['electricite', 'X1', 'Y1'],
		['gaz', 'X2', 'Y2'],
		['charbon', 'X3', 'Y3'],
		['others-net', 'XA', 'YA'],
		['electricite-majoration', 'M1', 'M4'],
		['gaz-majoration', 'M2', 'M5'],
		['charbon-majoration', 'M3', 'M6'],
	];

	protected static function defineComputedFields(): array {

		return array_merge(
			parent::defineComputedFields(),
			['others-net']
		);

	}

	/**
	 * Le crédit net des transporteurs routiers et des taxis est (A - B) s'il est positif ; WA entre au total des
	 * reliquats, ZA et WB à celui des taxes dues, comme sur la CA3 2027.
	 */
	protected static function deriveExcises(array $values, int $precision): array {

		$net = round(max(0.0, self::get($values, 'others') - self::get($values, 'others-advance')), $precision);
		$values['others-net'] = $net;

		$derived = ['others-net' => $net] + parent::deriveExcises($values, $precision);

		$derived['Y4'] = round($derived['Y4'] + self::get($values, 'WA'), $precision);
		$derived['Z4'] = round($derived['Z4'] + self::sum($values, ['ZA', 'WB'], $precision), $precision);

		$derived['8113'] = $derived['Y4'];
		$derived['8123'] = $derived['Z4'];

		return $derived;

	}

}
?>
