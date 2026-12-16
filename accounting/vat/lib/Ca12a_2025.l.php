<?php
namespace vat;

/**
 * Formulaire 3517-AGR-SD CA12A/CA12AE (n°10968*28), millésime 2025 — régime simplifié de l'agriculture
 * (CGI, art. 298 bis-I-1°).
 *
 * Formules transcrites du CERFA et de sa notice 3517-AGR-NOT-SD (n°50452#25).
 *
 * Il ne s'agit pas d'une variante du 3517-S : la structure diffère sur plusieurs points, ce qui
 * justifie une classe indépendante plutôt qu'un héritage.
 *  - un seul total de TVA brute (ligne 15) là où le 3517-S en a deux (16 puis 19), et pas de
 *    remboursements provisionnels (0983) ;
 *  - pas de déductions forfaitaires (0704) ni de sous-total : le total déductible est direct (21) ;
 *  - les acquisitions intracommunautaires ont leur propre ligne taxée (13 / 0031), base ET taxe, de
 *    même que les achats de prestations auprès d'un assujetti non établi en France (9C / 0044).
 *    Leur TVA ne se dilue donc pas dans la ligne du taux, contrairement au 3517-S ;
 *  - le crédit à reporter ne connaît pas d'imputation sur les acomptes (pas de ligne 8004).
 */
class Ca12a_2025Lib extends CerfaLib {

	public static function getType(): string {
		return Declaration::CA12A;
	}

	public static function getYear(): int {
		return 2025;
	}

	/**
	 * Taux de TVA → ligne du cadre I. Le 8,5 % et le 2,1 % des DOM (CGI, art. 296) ont leurs lignes
	 * 07 et 06.
	 *
	 * ⚠️ Le 1,75 % des DOM (CGI, art. 296 bis) en ligne 09 des taux particuliers est déduit : la
	 * notice 50452#25 ne dit rien des DOM, et c'est la ligne où la CA12 le range.
	 *
	 * Sans grille propre, la Guyane et Mayotte (CGI, art. 294) n'ont aucun taux à déclarer, un
	 * territoire d'outre-mer dont le régime n'est pas lu non plus, et une structure sans zone n'en a pas
	 * de connu : une écriture taxée y garde sa ligne métropolitaine plutôt que de sortir de la
	 * déclaration.
	 */
	public static function getTaxRates(?string $vatZone): array {

		return match($vatZone) {
			\product\ProductSetting::VAT_ZONE_DOM => [
				'8.5' => '0201', // ligne 07
				'2.1' => '0100', // ligne 06
				'1.75' => '0950', // ligne 09 - taux particuliers
			],
			\product\ProductSetting::VAT_ZONE_FR,
			\product\ProductSetting::VAT_ZONE_DOM_EXEMPT,
			\product\ProductSetting::VAT_ZONE_FR_UNKNOWN,
			\product\ProductSetting::VAT_ZONE_BE,
			NULL => [
				'20' => '0207', // ligne 04
				'10' => '0151', // ligne 5A
				'5.5' => '0105', // ligne 5C
				'2.1' => '0950', // ligne 09 - taux particuliers
			],
		};

	}

	/**
	 * Lignes 04 à 09 : la taxe se déclare en base × taux (décidé le 2026-11-15). Un 4457 qui s'en écarte est une écriture
	 * fausse, ou une taxe facturée au-delà du taux, due du seul fait de sa facturation (CGI, art. 283, 3) : l'écran le dit,
	 * et la liquidation ne le passe pas en produit tant que la déclaration ne le porte pas.
	 */
	const RATE_TAX_FIELDS = ['0207' => '04', '0151' => '5A', '0105' => '5C', '0100' => '06', '0201' => '07', '0950' => '09'];

	/**
	 * Ligne 15 : total de la TVA brute due, lignes 04 à 4B.
	 */
	const GROSS_TAX_FIELDS = [
		'0207', '0151', '0105', // France métropolitaine
		'0100', '0201', // DOM
		'0900', '0950', // autres taux
		'0210', '0211', '0212', '0213', '0214', '0215', // importations
		'0030', '0044', // achats d'énergie, prestations auprès d'un assujetti non établi en France
		'0970', '0980', '0981', // cessions d'immobilisations, livraisons à soi-même, autres
		'0031', // acquisitions intracommunautaires
		'0600', '0602', // lignes 14 et 4B
	];

	/**
	 * Ligne 21 : total de la TVA déductible, lignes 17 à 2B.
	 */
	const DEDUCTIBLE_FIELDS = ['0703', '0702', '0058', '0059', '0603'];

	/** Ligne 28, plafond de l'imputation du crédit d'accise. */
	const EXCISE_IMPUTATION_LIMIT_FIELD = '28-number';

	/** Ligne 40, total des taxes assimilées du cadre IV. */
	const ASSIMILATED_TAXES_FIELD = '40-number';

	/**
	 * Ligne 45, remboursement demandé. Le maximum est le solde excédentaire de la ligne 30, et non la ligne
	 * 44 : celle-ci ne compte le crédit qu'au-delà du minimum, que l'événement de la demande lève, et la
	 * demande doit rester ouverte pour qu'on puisse le déclarer.
	 */
	const REFUND_REQUESTED_FIELD = 'reimburse-d';
	const REFUND_MAXIMUM_FIELD = '0020';

	/** Ligne 43, excédent de versement. */
	const REFUND_EXCESS_FIELD = 'reimburse-b';

	/** Ligne 41, total à payer. */
	const TOTAL_DUE_FIELD = '9992';

	/** Ligne 38, crédit reporté sur la déclaration suivante. */
	const CARRIED_CREDIT_FIELD = '8003';

	/** Ligne 19, crédit reporté par la déclaration précédente. */
	const PREVIOUS_CREDIT_FIELD = '0058';

	/** Cadre VII, cases a à e (lignes 42 à 46). */
	const EDI_REFUND_FORM = CerfaLib::REFUND_3517DDR;
	const EDI_REFUND_CODES = ['reimburse-a' => 'AA', 'reimburse-b' => 'AB', 'reimburse-c' => 'AC', 'reimburse-d' => 'AD', 'reimburse-e' => 'AE'];

	/**
	 * Formulaire 3517BCA12A du cahier des charges EDI-TVA 2026, table de l'exercice clos au 31/12/2025 (NDOC 33/00). Elle
	 * vaut aussi pour la version du 01/06/2026, qui n'en retire que des codes que ce formulaire ne sert pas.
	 */
	const EDI_FORM = '3517BCA12A';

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
		'4236' => ['LM', 'MOA', '35C'],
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
		'total' => ['VK', 'MOA', ''], 'X4' => ['UV', 'MOA', 'X4'], 'Y4' => ['VA', 'MOA', 'Y4'], 'Z4' => ['VF', 'MOA', 'Z4'],
	];

	const EDI_IGNORED = [
		'total-taxes-assimilees' => "total du cadre IV, servi par la ligne 40",
		'reimburse-a' => "cadre VII, transmis par la demande de remboursement 3517DDR",
		'reimburse-b' => "cadre VII, transmis par la demande de remboursement 3517DDR",
		'reimburse-c' => "cadre VII, transmis par la demande de remboursement 3517DDR",
		'reimburse-d' => "cadre VII, transmis par la demande de remboursement 3517DDR",
		'reimburse-e' => "cadre VII, transmis par la demande de remboursement 3517DDR",
		'excise-over-imputation' => "repère de l'écran, sans case sur le formulaire",
		'0207-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0151-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0105-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0100-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0201-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0950-accounted' => "TVA collectée de la comptabilité, repère de l'écran et de la liquidation",
		'0059-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0207-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0151-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0105-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0100-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0201-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
		'0950-credit-notes' => "avoirs reportés en ligne 20, repère de la liquidation",
	];

	const EDI_PAIRED = [
		'0900' => ['0900-base', '08'], '0950' => ['0950-base', '09'], '0030' => ['0030-base', '9B'], '0044' => ['0044-base', '9C'],
		'0970' => ['0970-base', '10'], '0980' => ['0980-base', '11'], '0981' => ['0981-base', '12'], '0031' => ['0031-base', '13'],
		'4249' => ['4249-number', '53'], '4268' => ['4268-base', '57'], '4270' => ['4270-base', '58'],
		'4303-1a-tax' => ['4303-1a-number', '60A'], '4303-1b-tax' => ['4303-1b-number', '60A'], '4303-2a-tax' => ['4303-2a-number', '60A'],
		'4303-2b-tax' => ['4303-2b-number', '60A'], '4303-3-tax' => ['4303-3-number', '60A'],
		'4294' => ['4294-number', '66'], '4296' => ['4296-number', '67'], '4295' => ['4295-number', '68'],
	];

	const EDI_EXCISE_FIELDS = [
		'electricite', 'gaz', 'charbon', 'others', 'electricite-majoration', 'gaz-majoration', 'charbon-majoration', 'total',
		'X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3', 'X4', '8103',
		'Y1', 'Y2', 'Y3', 'YA', 'M4', 'M5', 'M6', 'Y4', '8113',
		'Z1', 'Z2', 'Z3', 'M7', 'M8', 'M9',
	];

	const EDI_EXCISE_ALONE = ['ZB' => ['Z4', '8123']];

	const EDI_TYPE_CODE = 'AE';
	const EDI_EMPTY_CODE = 'ND';
	const EDI_TOTAL_MAXIMUM = 999999;

	const EDI_RATIOS = [
		'0900' => ['0900-base', 2.1, 20.6, '08'],
		'0031' => ['0031-base', 2.1, 20, '13'],
	];

	const EDI_REQUIRED = [
		'0031-base' => [['0703', '0702', '0059'], '13'],
	];

	const EDI_TOGETHER = [
		['4335-1', '4335-2', '4335-3', '4335-4', '4335-5', '4335'],
	];

	const EDI_PERCENT = ['20A' => ['20A', 100]];

	/**
	 * Cadre IV : cases dont le montant vaut base × taux (en %). La liste est bien plus courte que
	 * celle des autres formulaires : le 3517-AGR ne reprend que les taxes qui concernent l'agriculture.
	 */
	const ANNEX_RATES = [
		'4213' => 1, // ligne 33 - publicité par documents imprimés
		'4268' => 11, // ligne 57 - métaux précieux
		'4270' => 6, // ligne 58 - bijoux et objets d'art
		'4269' => 0.5, // ligne 59 - CRDS métaux précieux
		'4271' => 0.5, // ligne 60 - CRDS bijoux
	];

	/**
	 * Cadre IV : cases dont le montant vaut quantité × tarif unitaire.
	 */
	const ANNEX_UNIT_PRICES = [
		'4250' => 125, // ligne 54 - agrément alimentation animale
	];

	/**
	 * Ligne 67 - tarif de la contribution sur les boissons non alcooliques applicable à ce
	 * millésime, en euros par hectolitre. Le 10968*28 ne l'imprime pas ; il vient du II 1° de
	 * l'article 1613 quater, qui le fixe sans l'indexer. Il est déclaré par millésime pour qu'un
	 * changement de la loi ne recalcule pas une déclaration passée.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Cadre IV : toutes les cases de montant, sommées ligne 40.
	 */
	const ANNEX_TAX_FIELDS = [
		'4220', // ligne 31 - taxe sur le chiffre d'affaires des exploitants agricoles
		'4213', '4326', '4314', '4236',
		'4253', '4254', '4247', '4248', '4249', '4250', // redevances sanitaires
		'4273', '4274', '4321', // phytosanitaire et produits phytopharmaceutiques
		'4268', '4270', '4269', '4271',
		'4303', '4323', '4313', '4335', // véhicules
		'4294', '4296', '4295', // boissons non alcooliques
	];

	/**
	 * Accises sur les énergies : crédit constaté → crédit imputé → reliquat.
	 * [case du crédit constaté, case du crédit imputé (X), case du reliquat (Y)]
	 *
	 * Les majorations d'accise (M1 à M9) existent bien sur le 3517-AGR : les tarifs pleins d'accise
	 * sur l'électricité, les gaz naturels et les charbons en comportent une depuis le 1er août 2025
	 * (CIBS, art. L. 312-37-1), suivie à part car elle finance les zones non interconnectées.
	 *
	 * Le 3517-AGR les place après le gazole non routier agricole, quand le 3517-S les intercale
	 * après chaque énergie — l'ordre d'affichage change, pas les totaux.
	 */
	const EXCISES = [
		['electricite', 'X1', 'Y1'],
		['gaz', 'X2', 'Y2'],
		['charbon', 'X3', 'Y3'],
		['others', 'XA', 'YA'],
		['electricite-majoration', 'M1', 'M4'],
		['gaz-majoration', 'M2', 'M5'],
		['charbon-majoration', 'M3', 'M6'],
	];

	/**
	 * Repère de chaque case pré-remplie sur le 3517-AGR : numéro de ligne et libellé.
	 */
	const COLLECTED_LINES = [
		'0037' => ['00', "Achats en franchise"],
		'0032' => ['01', "Exportations hors Union Européenne"],
		'0033' => ['02', "Autres opérations non imposables"],
		'0034' => ['03', "Livraisons intracommunautaires"],
		'0207' => ['04', "Taux normal 20 %"],
		'0151' => ['5A', "Taux réduit 10 %"],
		'0105' => ['5C', "Taux réduit 5,5 %"],
		'0950' => ['09', "Taux particuliers"],
		'0044' => ['9C', "Achats de prestations de services auprès d'un assujetti non établi en France"],
		'0970' => ['10', "Cessions d'immobilisations"],
		'0980' => ['11', "Livraisons à soi-même"],
		'0031' => ['13', "Acquisitions intracommunautaires"],
		'0703' => ['17', "Biens constituant des immobilisations"],
		'0702' => ['18', "Autres biens et services"],
		'0059' => ['20', "Omissions ou compléments de déductions"],
		'0058' => ['19', "Crédit antérieur non imputé et non remboursé"],
	];

	/**
	 * Ce que la déclaration dit des acomptes de l'année qui suit : la TVA due de la ligne 23, dont ils
	 * sont le cinquième (notice 3517-AGR-SD, page 1), et la base de leur dispense (CGI, art. 1693 bis I).
	 *
	 * La base de dispense est une lecture déduite : la TVA brute moins la ligne 18, sans les
	 * immobilisations (ligne 17) que le texte écarte, ni le crédit antérieur, les omissions et les
	 * excédents des lignes 19, 20 et 2B, qui viennent d'autres années. C'est la formule que la notice
	 * du 3517-S (ligne 57) et le CGI, art. 287, 3 donnent pour la même dispense du réel simplifié. La
	 * taxe des avoirs reportée en ligne 20 en est aussi retranchée, comme dit plus bas.
	 *
	 * Depuis que la ligne 14 reprend les avoirs de fournisseurs et que la ligne 17 est au brut, un avoir rattaché
	 * au 44562 fait monter la base de sa TVA, qu'il ne touchait pas quand il était retranché de la ligne 17. Aucun
	 * texte ne dit si cette TVA est de la taxe due ou de la taxe relative aux immobilisations (CGI, art. 1693 bis I,
	 * alinéa 3 ; notice 3517-AGR-SD, cadre III) : lecture déduite, dans le sens de moins de dispenses, comme le
	 * reversement d'une sortie d'immobilisation que la base compte déjà.
	 *
	 * La taxe des avoirs reportée de la ligne d'un taux à la ligne 20 (`CerfaLib::carryCreditNotes()`, sous
	 * `0059-credit-notes`) est retranchée de la base de dispense : ramener la ligne du taux à zéro monte d'autant la TVA
	 * brute de la ligne 15, et la base reste celle d'avant le report. Le report change la présentation, jamais la
	 * dispense (lecture déduite du CGI, art. 1693 bis I). Le cinquième de la ligne 23 ne bouge pas, la taxe nette étant
	 * la même.
	 */
	public static function getDepositBases(array $data): array {

		// Le `data` d'une déclaration enregistrée avant le report, ou saisie en mode expert, n'a pas la clé, et il n'est
		// jamais recalculé. Avant le report, la ligne 15 porte encore la ligne du taux négative ; en mode expert, rien ne dit
		// quelle part de la ligne 20 vient des avoirs. Dans les deux cas, rien n'est retranché
		return [
			'due' => (float)$data['8900'],
			'dueBeforeAssets' => max(0.0, round((float)$data['15-number'] - (float)$data['0702'] - (float)($data['0059-credit-notes'] ?? 0), 2)),
		];

	}

	protected static function defineComputedFields(): array {

		return array_merge(
			[
				// Cadres I à III
				'15-number', '21-number', '8900', '0705',
				'28-number', '29-number', '0020',
				// Cadres V et VI
				'36-number', '8003', '8901', '40-number', '9992',
				'Y1', 'Y2', 'Y3', 'YA', 'M4', 'M5', 'M6', 'total', 'X4', 'Y4', 'Z4', '8103', '8113', '8123',
				'excise-over-imputation',
				// Cadre VII
				'reimburse-a', 'reimburse-b', 'reimburse-c', 'reimburse-e', '8002',
				// Cadre IV
				'total-taxes-assimilees', '4321', '4303', '4296',
			],
			array_keys(static::ANNEX_RATES),
			array_keys(static::ANNEX_UNIT_PRICES)
		);

	}

	protected static function collect(array $context, int $precision): array {

		$values = [];

		// Cadre I - opérations non taxées
		$values['0037'] = round(self::raw($context, 'dutyFreePurchase'), $precision); // ligne 00
		$values['0032'] = round(self::raw($context, 'exportations'), $precision); // ligne 01
		$values['0033'] = round(self::raw($context, 'otherNonTaxable') + self::raw($context, 'nonTaxableSubsidies'), $precision); // ligne 02, primes et aides comprises (RawLib::nonTaxableSubsidies())
		$values['0034'] = round(self::raw($context, 'intracom'), $precision); // ligne 03

		// Cadre I - opérations taxées par taux
		// La taxe de la ligne se déclare en base × taux, et le 4457 du taux reste lisible à côté (RATE_TAX_FIELDS).
		// La TVA des cessions est isolée ligne 10, celle des retraits et de l'autoconsommation taxée ligne 11 :
		// la laisser aussi dans la ligne du taux la compterait deux fois dans le total de TVA brute
		foreach(static::getTaxRates($context['vatZone']) as $vatRate => $field) {
			$values[$field.'-base'] = round(
				self::base($context, $vatRate, $precision)
				- self::assetDisposalBaseAtRate($context, $vatRate)
				- self::assetWithdrawalJournalBaseAtRate($context, $vatRate)
				- self::selfConsumptionBaseAtRate($context, $vatRate),
				$precision
			);
			$values[$field.'-accounted'] = round(
				self::accountTaxUnder($context, \account\AccountSetting::VAT_SELL_CLASS_PREFIX, [], $precision, $vatRate)
				- self::assetDisposalTaxAtRate($context, $vatRate)
				- self::assetWithdrawalJournalTaxAtRate($context, $vatRate)
				- self::selfConsumptionTaxAtRate($context, $vatRate),
				$precision
			);
			$values[$field] = round($values[$field.'-base'] * (float)$vatRate / 100, $precision);
		}

		// Des avoirs qui dépassent les ventes d'un taux : la ligne revient à zéro et sa taxe, base × taux, va en ligne 20.
		// Le 3517-AGR n'a pas de ligne pour leur base, qui sort de la déclaration. Le 4457 du taux reste lisible tel quel
		// sous `<case>-accounted` : l'écart qu'il porte se mesure sur la ligne d'avant le report
		[$values] = self::carryCreditNotes($values, $context['vatZone'], $precision);

		// Lignes 13 et 9C - autoliquidation : base et taxe sur la même ligne, séparément pour les
		// acquisitions intracommunautaires de biens et pour les achats de prestations auprès d'un
		// assujetti non établi en France. Contrairement au 3517-S, rien ne se reporte dans la ligne
		// du taux.
		$values['0031-base'] = round(self::intracomBase($context, 'goods'), $precision);
		$values['0031'] = round(self::intracomTax($context, 'goods'), $precision);

		$values['0044-base'] = round(self::intracomBase($context, 'services'), $precision);
		$values['0044'] = round(self::intracomTax($context, 'services'), $precision);

		// Ligne 10 - cessions d'immobilisations : celles du journal, et l'apport en société de la fiche seule
		// d'un exercice au livre des recettes (décision 14), qu'aucune ligne de taux ne compte
		$values['0970-base'] = round(self::assetDisposalBase($context) + self::assetInKindSheetBase($context, \asset\Asset::CONTRIBUTION), $precision);
		$values['0970'] = round(self::assetDisposalTax($context) + self::assetInKindSheetTax($context, \asset\Asset::CONTRIBUTION), $precision);

		// Ligne 11 - livraisons à soi-même : le retrait d'un bien dans le patrimoine privé, au journal ou
		// sur la fiche seule d'un exercice au livre des recettes, et l'autoconsommation taxée. Un
		// préremplissage, la saisie le remplace.
		$values['0980-base'] = round(self::assetWithdrawalBase($context) + self::selfConsumptionBase($context), $precision);
		$values['0980'] = round(self::assetWithdrawalTax($context) + self::selfConsumptionTax($context), $precision);

		// Ligne 14 - TVA antérieurement déduite à reverser, avec celle des avoirs de fournisseurs
		$values['0600'] = self::vatReversalWithCredits($context, $precision);

		// Ligne 4B - sommes à ajouter : la TVA des ventes omises qu'une correction de cahier écrit dans la période. Un
		// préremplissage, la saisie le remplace, la case portant aussi d'autres régularisations
		$values['0602'] = round($context['cashLedgerSaleTax'], $precision);

		// Les lignes 17 et 18 sont au montant des factures : la TVA des avoirs, que la ligne 14 reprend, n'en est pas
		// retranchée (notice 3517-AGR-SD 2025, ligne 14), sans quoi elle serait comptée deux fois

		// Ligne 17 - TVA déductible sur immobilisations
		$values['0703'] = round(
			self::deductibleTaxUnder($context, \account\AccountSetting::VAT_ASSET_CLASS, [], $precision)
			+ self::deductibleTaxCreditUnder($context, \account\AccountSetting::VAT_ASSET_CLASS, []),
			$precision
		);

		// Ligne 18 - autres biens et services : tout le reste de la TVA déductible, TVA
		// intracommunautaire comprise. Les deux lignes partitionnent la classe 4456, sous-comptes
		// compris.
		$values['0702'] = round(
			self::deductibleTaxUnder($context, \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [\account\AccountSetting::VAT_ASSET_CLASS], $precision)
			+ self::deductibleTaxCreditUnder($context, \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [\account\AccountSetting::VAT_ASSET_CLASS]),
			$precision
		);

		// Ligne 20 - omissions de déduction : la TVA déductible des écritures rattrapées, encore dans son délai, et la
		// taxe des avoirs qui dépassent les ventes d'un taux
		$values['0059'] = round(self::caughtUpDeductible($context, $precision) + $values['0059-credit-notes'], $precision);

		// Ligne 19 - crédit antérieur non imputé et non remboursé
		$values['0058'] = round($context['previousCredit'] ?? 0, $precision);

		return $values;

	}

	/**
	 * La ligne 14 pré-remplie : la TVA antérieurement déduite à reverser des trois formulaires, et celle des avoirs
	 * de fournisseurs (`RawLib::getDeductibleTaxCredits()`) : la notice y range « les factures d’avoirs
	 * fournisseurs », quand la ligne 18 reçoit « la TVA déductible figurant sur les factures » (notice 3517-AGR-SD
	 * 2025, lignes 14 et 18). Le panneau de la ligne affiche le même montant (`/declaration-de-tva/detail`).
	 */
	public static function vatReversalWithCredits(array $context, int $precision): float {

		return round(
			(float)$context['vatReversal']
			+ self::deductibleTaxCreditUnder($context, \account\AccountSetting::VAT_BUY_CLASS_PREFIX, []),
			$precision
		);

	}

	protected static function derive(array $values, array $context, int $precision): array {

		$derived = static::deriveAnnex($values, $precision);
		$derived += static::deriveExcises($values + $derived, $precision);

		$all = array_replace($values, $derived);

		// Ligne 15 - total de la TVA brute due
		$derived['15-number'] = self::sum($all, static::GROSS_TAX_FIELDS, $precision);

		// Ligne 21 - total de la TVA déductible
		$derived['21-number'] = self::sum($all, static::DEDUCTIBLE_FIELDS, $precision);

		// Lignes 23 et 24 - TVA due ou crédit, exclusifs l'un de l'autre
		$balance = round($derived['15-number'] - $derived['21-number'], $precision);
		$derived['8900'] = max(0.0, $balance);
		$derived['0705'] = max(0.0, -$balance);

		// Lignes 28 et 29 - solde dû ou excédent de versement, après acomptes
		$deposits = self::get($all, '0018');
		$derived['28-number'] = max(0.0, round($derived['8900'] - ($derived['0705'] + $deposits), $precision));
		$derived['29-number'] = max(0.0, round($deposits - $derived['8900'], $precision));

		// Ligne 30 - solde excédentaire : lignes 24 + 29
		$derived['0020'] = round($derived['0705'] + $derived['29-number'], $precision);

		// Cadre VII - demande de remboursement
		$derived['reimburse-a'] = static::deriveRefundableCredit($derived['0705'], $context); // ligne 42
		$derived['reimburse-b'] = $derived['29-number']; // ligne 43
		$derived['reimburse-c'] = round($derived['reimburse-a'] + $derived['reimburse-b'], $precision); // ligne 44
		$derived['reimburse-e'] = round(max(0.0, $derived['reimburse-c'] - self::get($all, 'reimburse-d')), $precision); // ligne 46
		$derived['8002'] = self::get($all, 'reimburse-d'); // ligne 37

		// Ligne 36 - report du solde excédentaire
		$derived['36-number'] = $derived['0020'];

		// Ligne 38 - crédit à reporter sur la prochaine déclaration
		$derived['8003'] = round(max(0.0, $derived['36-number'] - $derived['8002']), $precision);

		// Ligne 39 - TVA nette due, après imputation du crédit d'accise
		$derived['8901'] = round(max(0.0, $derived['28-number'] - self::get($derived, '8103')), $precision);

		// Ligne 40 - taxes assimilées
		$derived['40-number'] = $derived['total-taxes-assimilees'];

		// Ligne 41 - total à payer
		$derived['9992'] = round($derived['8901'] + $derived['40-number'] + $derived['8123'], $precision);

		// Calculé en dernier : le plafond est la ligne 28, qui vient d'être servie
		$derived['excise-over-imputation'] = static::deriveExciseOverImputation($derived, $precision);

		return $derived;

	}

	protected static function deriveAnnex(array $values, int $precision): array {

		$derived = [];

		foreach(static::ANNEX_RATES as $field => $rate) {
			$derived[$field] = round(self::get($values, $field.'-base') * $rate / 100, $precision);
		}

		// Les lignes à tarif unitaire portent une quantité, pas une base en euros : leur colonne
		// s'appelle donc `-number`, comme toutes les autres quantités du formulaire
		foreach(static::ANNEX_UNIT_PRICES as $field => $price) {
			$derived[$field] = round(self::get($values, $field.'-number') * $price, $precision);
		}

		// Ligne 67 - boissons non alcooliques, tarif à l'hectolitre
		$derived['4296'] = round(self::get($values, '4296-number') * static::NON_ALCOHOLIC_BEVERAGE_PRICE, $precision);

		// Ligne 56A - produits phytopharmaceutiques, deux taux
		$derived['4321'] = round(
			self::get($values, '4321-a') * 0.9 / 100 + self::get($values, '4321-b') * 0.1 / 100,
			$precision
		);

		// Ligne 60A - taxe annuelle sur les véhicules lourds
		$derived['4303'] = self::sum(
			$values,
			['4303-1a-tax', '4303-1b-tax', '4303-2a-tax', '4303-2b-tax', '4303-3-tax'],
			$precision
		);

		$derived['total-taxes-assimilees'] = self::sum(
			array_replace($values, $derived),
			static::ANNEX_TAX_FIELDS,
			$precision
		);

		return $derived;

	}

	protected static function deriveExcises(array $values, int $precision): array {

		$derived = [];

		foreach(static::EXCISES as [$credit, $imputed, $remainder]) {
			$derived[$remainder] = round(self::get($values, $credit) - self::get($values, $imputed), $precision);
		}

		// La ligne TOTAL du cadre totalise ses quatre colonnes, celle des crédits constatés comprise :
		// le formulaire lui ouvre une case, sans lui donner de repère ni de code
		$derived['total'] = self::sum($values, array_column(static::EXCISES, 0), $precision);

		$derived['X4'] = self::sum($values, array_column(static::EXCISES, 1), $precision);
		$derived['Y4'] = self::sum($derived, array_column(static::EXCISES, 2), $precision);
		$derived['Z4'] = self::sum($values, ['Z1', 'Z2', 'Z3', 'ZB', 'M7', 'M8', 'M9'], $precision);

		$derived['8103'] = $derived['X4'];
		$derived['8113'] = $derived['Y4'];
		$derived['8123'] = $derived['Z4'];

		return $derived;

	}

}
?>
