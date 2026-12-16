<?php
namespace vat;

/**
 * Formulaire 3310-CA3-SD et son annexe 3310-A-SD, millésime 2027, transcrits du cahier des charges EDI-TVA 2027 : CA3
 * en version NDOC 41/00 (cartouche du 26/10/2026), annexe en version 64/00 (cartouche du 02/11/2026). Les numéros Cerfa
 * du papier ne sont pas publiés au 2026-11-23.
 *
 * Ce qui disparaît :
 *  - ligne 76 de l'annexe, contribution due par les gestionnaires des réseaux publics d'électricité (4236, KT).
 *
 * Ce qui apparaît :
 *  - cadre des consommateurs d'énergie : le crédit des produits pétroliers des transporteurs routiers et des taxis se
 *    déclare brut (A), diminué de l'avance perçue l'année d'avant par les taxis (B, case 8000) ; c'est le net (C) qui
 *    s'impute ou se rembourse. La ligne gagne une taxe due (ZA, 8124), et une ligne des autres usages des produits
 *    pétroliers porte un reliquat à rembourser (WA, 8116) ou une taxe due (WB, 8126) ;
 *  - ligne 56B de l'annexe : le taux d'imposition est saisi (AX), il n'est plus fixé à 4,6 % ;
 *  - lignes 127 et 127B de l'annexe : contribution sur les produits transformés préemballés contenant des sucres et
 *    additifs, en quantités et en montant. C'est la contribution que le projet de loi de financement de la sécurité
 *    sociale pour 2027, non voté au 2026-11-23, prévoit sur les produits transformés sucrés.
 *
 * Les cadres A, B et C des fournisseurs d'énergie et leurs reports (V5, R7, R8) ne sont pas repris : ils ne portent que
 * l'accise sur les produits pétroliers et assimilés et la CPSSP, qu'une structure qui déclare sur Ouvretaferme ne
 * collecte pas. L'électricité et le gaz qu'elle produit et vend se déclarent sur le formulaire 2040-TIC, pas sur la CA3.
 * La ligne 32 ne change donc pas de calcul.
 *
 * Le report des avoirs qui dépassent les ventes d'un taux en ligne 21, avec leur base en B5 et le détail HH, vient de
 * `Ca3_2025Lib::collect()`, par héritage : la notice de ce millésime n'est pas publiée au 2026-12-01, et la règle est
 * lue dans celles de 2025 et 2026 (50449#28 et #29).
 */
class Ca3_2027Lib extends Ca3_2026Lib {

	public static function getYear(): int {
		return 2027;
	}

	/**
	 * Ligne 125 - tarif du II 1° de l'article 1613 quater du CGI, fixé par la loi et non indexé : l'indexation du II n'est
	 * écrite qu'au 2°, pour les édulcorants.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Annexe 3310-A : la ligne 76 sort, les lignes 127 et 127B entrent.
	 */
	const ANNEX_TAX_FIELDS = [
		'4213', '4215', '4238', '4220', '4334', '4207', '4328', '4329', '4330', '4331', '4332', '4333',
		'4229', '4228', '4298', '4299', '4314', '4206', '4226', '4026', '4325', '4217', '4239',
		'4326', '4243', '4244', '4252', '4253', '4254', '4247', '4248', '4249', '4250', '4273',
		'4274', '4321', '4268', '4270', '4269', '4271', '4272', '4256', '4259', '4255', '4336', '4266',
		'4267', '4309', '4310', '4311', '4306', '4307', '4308', '4258', '4261', '4312', '4290', '4304',
		'4337', '4303', '4323', '4313', '4335', '4291', '4294', '4296', '127', '127b',
		'4295', '4293', '4322', '4340', '4301', '4300',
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

	const EDI_CODES = parent::EDI_CODES + [
		// Cadre des accises : crédit brut (NV, hérité), avance des taxis, crédit net, puis les cases nouvelles des
		// transporteurs routiers et taxis (ZA) et des autres usages (WA, WB). Dictionnaire 3310CA3 2027, NDOC 41/00.
		'others-advance' => ['VS', 'MOA', 'AT'], 'others-net' => ['VT', 'MOA', ''],
		'ZA' => ['VP', 'MOA', 'ZA'], 'WA' => ['VQ', 'MOA', 'WA'], 'WB' => ['VR', 'MOA', 'WB'],
	];

	/**
	 * Table 3310A 2027 : celle de 2026 sans la ligne 76 (KT). Les codes neufs (AX, BX, CX, EW, EP, FN) sont refusés à
	 * l'envoi (`EDI_UNSUPPORTED`).
	 */
	const EDI_ANNEX_CODES = [
		'4213-base' => ['ND', 'MOA', '47'], '4213' => ['FA', 'MOA', '47'],
		'4215-base' => ['NE', 'MOA', '48'], '4215' => ['FB', 'MOA', '48'],
		'4238' => ['JF', 'MOA', '49'],
		'4220' => ['HE', 'MOA', '50'],
		'4334-base' => ['DY', 'MOA', '51'], '4334' => ['ZG', 'MOA', '51'],
		'4207-number' => ['NF', 'QTY', '55'], '4207' => ['FJ', 'MOA', '55'],
		'56-a' => ['DM', 'MOA', '56'], '56-b' => ['DN', 'MOA', '56'], '56-c' => ['ZF', 'MOA', '56'], '56-d' => ['DP', 'MOA', '56'], '56-e' => ['DQ', 'MOA', '56'],
		'56a-a' => ['AN', 'MOA', '56A'], '56a-b' => ['DS', 'MOA', '56A'], '56a-c1' => ['BU', 'MOA', '56A'], '56a-d' => ['DT', 'MOA', '56A'],
		'56a-a2' => ['CU', 'MOA', '56A'], '56a-b2' => ['EL', 'MOA', '56A'], '56a-c2' => ['FK', 'MOA', '56A'], '4328' => ['DU', 'MOA', '56A'],
		'56b-a' => ['AD', 'MOA', '56B'], '56b-b' => ['AE', 'MOA', '56B'], '56b-c' => ['AF', 'MOA', '56B'], '56b-d' => ['AG', 'MOA', '56B'], '4329' => ['AJ', 'MOA', '56B'],
		'4330-base' => ['DC', 'MOA', '58A'], '4330' => ['DD', 'MOA', '58A'],
		'4331-base' => ['DE', 'MOA', '58B'], '4331' => ['DF', 'MOA', '58B'],
		'4332-base' => ['DH', 'MOA', '58C'], '4332' => ['DJ', 'MOA', '58C'],
		'4333-base' => ['DK', 'MOA', '58D'], '4333' => ['DL', 'MOA', '58D'],
		'4229-base-a' => ['AQ', 'MOA', '59'], '4229-base-b' => ['AW', 'MOA', '59'], '4229-base' => ['BW', 'MOA', '59'], '4229' => ['KJ', 'MOA', '59'],
		'4228-base-a' => ['CW', 'MOA', '60'], '4228-base-b' => ['EN', 'MOA', '60'], '4228-base' => ['EV', 'MOA', '60'], '4228' => ['KL', 'MOA', '60'],
		'4298-base-a' => ['JU', 'MOA', '60A'], '4298-base-b' => ['SR', 'MOA', '60A'], '4298-base' => ['ZU', 'MOA', '60A'], '4298' => ['PP', 'MOA', '60A'],
		'4299-base-a' => ['AP', 'MOA', '60B'], '4299-base-b' => ['AV', 'MOA', '60B'], '4299-base' => ['BV', 'MOA', '60B'], '4299' => ['PR', 'MOA', '60B'],
		'4314' => ['TY', 'MOA', '61'],
		'4206-number' => ['MM', 'QTY', '64'], '4206' => ['FT', 'MOA', '64'],
		'65-a' => ['ZP', 'MOA', '65'], '65-b' => ['ZN', 'MOA', '65'], '65-c' => ['EF', 'MOA', '65'], '65-d' => ['EG', 'MOA', '65'],
		'65-e' => ['ZQ', 'MOA', '65'], '65-f' => ['AK', 'MOA', '65'], '65-g' => ['EH', 'MOA', '65'],
		'65-deposit-a' => ['SN', 'MOA', '65'], '65-deposit-b' => ['ZR', 'MOA', '65'], '65-deposit-c' => ['AL', 'MOA', '65'], '65-deposit-d' => ['EJ', 'MOA', '65'],
		'4226' => ['KG', 'MOA', '65'],
		'65a-a' => ['SP', 'MOA', '65A'], '65a-b' => ['ZS', 'MOA', '65A'], '65a-c' => ['AM', 'MOA', '65A'], '65a-d' => ['CT', 'MOA', '65A'],
		'65a-e' => ['EK', 'MOA', '65A'], '65a-f' => ['SQ', 'MOA', '65A'], '4026' => ['ZT', 'MOA', '65A'],
		'4325-number' => ['UA', 'QTY', '67'], '4325' => ['UC', 'MOA', '67'],
		'4217-base' => ['MP', 'MOA', '68'], '4217' => ['HI', 'MOA', '68'],
		'4239' => ['JG', 'MOA', '69'],
		'4326' => ['UD', 'MOA', '70'],
		'4243' => ['JL', 'MOA', '80'],
		'4252-base' => ['NP', 'MOA', '83'], '4252' => ['JP', 'MOA', '83'],
		'4253' => ['JQ', 'MOA', '84A'],
		'4254' => ['JR', 'MOA', '84B'],
		'4247' => ['KX', 'MOA', '85'],
		'4248' => ['KY', 'MOA', '86'],
		'4249-number' => ['PE', 'QTY', '87'], '4249' => ['KZ', 'MOA', '87'],
		'4250-number' => ['PF', 'QTY', '88'], '4250' => ['LA', 'MOA', '88'],
		'4273' => ['LC', 'MOA', '89'],
		'4274' => ['LD', 'MOA', '90'],
		'4321-a' => ['SX', 'MOA', '90A'], '4321-b' => ['SY', 'MOA', '90A'], '4321' => ['SZ', 'MOA', '90A'],
		'4268-base' => ['MD', 'MOA', '91'], '4268' => ['LE', 'MOA', '91'],
		'4270-base' => ['ME', 'MOA', '92'], '4270' => ['LF', 'MOA', '92'],
		'4269-base' => ['MF', 'MOA', '93'], '4269' => ['LG', 'MOA', '93'],
		'4271-base' => ['MG', 'MOA', '94'], '4271' => ['LH', 'MOA', '94'],
		'4272' => ['LJ', 'MOA', '95'],
		'4256-base' => ['MQ', 'MOA', '96'], '4256' => ['LK', 'MOA', '96'],
		'4259-base' => ['MZ', 'MOA', '97'], '4259' => ['LL', 'MOA', '97'],
		'4255-base' => ['NA', 'MOA', '98'], '4255' => ['LM', 'MOA', '98'],
		'4336-base' => ['ZM', 'MOA', '98A'], '4336' => ['ED', 'MOA', '98A'],
		'4266' => ['LN', 'MOA', '99'],
		'4267' => ['LP', 'MOA', '100'],
		'4309-base' => ['RF', 'MOA', '101A'], '4309' => ['QZ', 'MOA', '101A'],
		'4310' => ['RA', 'MOA', '102A'],
		'4311' => ['RB', 'MOA', '103A'],
		'4306-base' => ['RG', 'MOA', '101B'], '4306' => ['RC', 'MOA', '101B'],
		'4307' => ['RD', 'MOA', '102B'],
		'4308' => ['RE', 'MOA', '103B'],
		'4258-base' => ['MS', 'MOA', '104'], '4258' => ['LT', 'MOA', '104'],
		'4261-base' => ['EC', 'MOA', '105'], '4261' => ['LU', 'MOA', '105'],
		'4312-base' => ['RJ', 'MOA', '107A'], '4312' => ['RH', 'MOA', '107A'],
		'4290-base' => ['PG', 'MOA', '107B'], '4290' => ['NC', 'MOA', '107B'],
		'4304' => ['SJ', 'MOA', '107C'],
		'4337-base' => ['EB', 'MOA', '107D'], '4337' => ['ZK', 'MOA', '107D'],
		// Ligne 116 - nombre de véhicules, dont rail-route, et taxe, par catégorie
		'4303-1a-number' => ['RT', 'QTY', '116'], '4303-1a-sub-number' => ['RY', 'QTY', '116'], '4303-1a-tax' => ['SD', 'MOA', '116'],
		'4303-1b-number' => ['RU', 'QTY', '116'], '4303-1b-sub-number' => ['RZ', 'QTY', '116'], '4303-1b-tax' => ['SE', 'MOA', '116'],
		'4303-2a-number' => ['RV', 'QTY', '116'], '4303-2a-sub-number' => ['SA', 'QTY', '116'], '4303-2a-tax' => ['SF', 'MOA', '116'],
		'4303-2b-number' => ['RW', 'QTY', '116'], '4303-2b-sub-number' => ['SB', 'QTY', '116'], '4303-2b-tax' => ['SG', 'MOA', '116'],
		'4303-3-number' => ['RX', 'QTY', '116'], '4303-3-sub-number' => ['SC', 'QTY', '116'], '4303-3-tax' => ['SH', 'MOA', '116'],
		'4303' => ['RS', 'MOA', '116'],
		'4323' => ['SL', 'MOA', '117'],
		'4323-1' => ['TF', 'QTY', '117'], '4323-2' => ['TG', 'QTY', '117'], '4323-3' => ['TH', 'QTY', '117'], '4323-4' => ['TJ', 'QTY', '117'], '4323-5' => ['TK', 'QTY', '117'],
		'4313' => ['SM', 'MOA', '118'], '4313-number' => ['TX', 'QTY', '118'],
		'4335' => ['ZL', 'MOA', '119'],
		'4335-1' => ['CV', 'QTY', '119'], '4335-2' => ['EM', 'QTY', '119'], '4335-3' => ['FL', 'QTY', '119'], '4335-4' => ['SS', 'QTY', '119'], '4335-5' => ['ZV', 'QTY', '119'],
		'4294-number' => ['PW', 'QTY', '124'], '4294' => ['PU', 'MOA', '124'],
		'4296-number' => ['PY', 'QTY', '125'], '4296' => ['PX', 'MOA', '125'],
		'4295-number' => ['QA', 'QTY', '126'], '4295' => ['PZ', 'MOA', '126'],
		'4322-base' => ['TD', 'MOA', '129'], '4322' => ['TE', 'MOA', '129'],
		'4340' => ['AR', 'MOA', '130'],
	];

	// La table 2027 de la 3310A porte AR dès le 01/01/2027
	const EDI_SINCE = [];

	const EDI_UNSUPPORTED = parent::EDI_UNSUPPORTED + [
		// Le taux de la ligne 56B se sert en MOA (AX), que le cahier ne dit pas comment écrire pour un pourcentage
		'56b-rate' => '56B',
		// Lignes neuves dont aucun envoi n'a pu être éprouvé : le cahier 2027 ne publie pas de table d'autotest
		'127-1-number' => '127', '127-2-number' => '127', '127' => '127',
		'127b-number' => '127B', '127b' => '127B',
	];

	const EDI_EXCISE_FIELDS = [
		'electricite', 'gaz', 'charbon', 'others', 'others-advance', 'others-net',
		'electricite-majoration', 'gaz-majoration', 'charbon-majoration', 'total',
		'X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3', 'X4', '8103',
		'Y1', 'Y2', 'Y3', 'YA', 'WA', 'M4', 'M5', 'M6', 'Y4', '8113', '8114',
		'Z1', 'Z2', 'Z3', 'ZA', 'WB', 'M7', 'M8', 'M9',
	];

	protected static function defineComputedFields(): array {

		return array_merge(
			parent::defineComputedFields(),
			['others-net']
		);

	}

	protected static function deriveAnnex(array $values, int $precision): array {

		$derived = parent::deriveAnnex($values, $precision);

		// Ligne 56B - la taxe due porte le taux saisi, et non plus 4,6 %
		$derived['56b-b'] = round(self::get($values, '56b-a') * self::get($values, '56b-rate') / 100, $precision);
		$balance = round($derived['56b-b'] - self::get($values, '56b-c'), $precision);
		$derived['56b-d'] = max(0.0, -$balance);
		$derived['4329'] = max(0.0, $balance);

		$derived['total-3310A'] = self::sum(array_replace($values, $derived), static::ANNEX_TAX_FIELDS, $precision);
		$derived['9979'] = $derived['total-3310A'];

		return $derived;

	}

	/**
	 * Cadre des consommateurs d'énergie. Le crédit net des transporteurs routiers et taxis est (A - B) s'il est positif ;
	 * WA entre au total des reliquats, ZA et WB à celui des taxes dues (formules imprimées au verso du 3310-CA3-SD 2027).
	 */
	protected static function deriveExcises(array $values, int $precision): array {

		$net = round(max(0.0, self::get($values, 'others') - self::get($values, 'others-advance')), $precision);
		$values['others-net'] = $net;

		$derived = ['others-net' => $net] + parent::deriveExcises($values, $precision);

		$derived['Y4'] = round($derived['Y4'] + self::get($values, 'WA'), $precision);
		$derived['Z4'] = round($derived['Z4'] + self::sum($values, ['ZA', 'WB'], $precision), $precision);

		$derived['8113'] = (self::get($values, '8114') > 0) ? 0.0 : $derived['Y4'];
		$derived['8123'] = $derived['Z4'];

		return $derived;

	}

}
?>
