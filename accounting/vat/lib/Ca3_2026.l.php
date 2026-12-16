<?php
namespace vat;

/**
 * Formulaire 3310-CA3-SD (n°10963*31) et son annexe 3310-A-SD (n°10960*36), millésime 2026.
 *
 * Formules transcrites de la notice 3310-NOT-CA3-SD (n°50449#29). Le corps de la CA3 ne bouge pas :
 * tout se joue sur l'annexe des taxes assimilées.
 *
 * Ce qui disparaît :
 *  - ligne 62, contribution sur la rente infra-marginale (4315), la période 4 ayant été soldée ;
 *  - ligne 66, majoration en Corse du transport aérien (4324) ;
 *  - ligne 115, taxe sur les recettes du réseau autoroutier concédé (4277) ;
 *  - lignes 111 à 113, CSG et CRDS sur les jeux (4283, 4284, 4285).
 *
 * Ce qui apparaît :
 *  - ligne 130, taxe sur les frais de gestion des petits colis en provenance de pays tiers (4340),
 *    2 € par article, pré-liquidée par la Douane et simplement reportée ici ;
 *  - ligne 65A, taxe sur les services de communications électroniques due au titre de 2026 en cas
 *    de cessation d'activité (4026).
 *
 * Ce qui change de forme :
 *  - lignes 59 à 60B : base ventilée entre abonnements et paiements à l'acte ;
 *  - ligne 65 : la taxe passe à un régime de solde puis d'acomptes, la case 4226 ne portant plus le
 *    produit direct de la base par le taux mais l'acompte restant dû ;
 *  - ligne 56A : deux jeux de colonnes, selon que l'on déclare le premier acompte ou les suivants ;
 *  - ligne 131 : la taxe sur certains services numériques se ventile en quatre composantes ;
 *  - cadre des accises : les majorations passent après les autres produits énergétiques.
 */
class Ca3_2026Lib extends Ca3_2025Lib {

	public static function getYear(): int {
		return 2026;
	}

	/**
	 * Ligne 125 - tarif de la contribution sur les boissons non alcooliques, en euros par
	 * hectolitre. Redéclaré et non hérité : le II 1° de l'article 1613 quater le fixe sans l'indexer,
	 * et un changement de la loi porté sur le millésime suivant ne doit pas recalculer cette
	 * déclaration-ci. Relu dans l'article au 13/08/2026, le 10960*36 ne l'imprimant plus.
	 */
	const NON_ALCOHOLIC_BEVERAGE_PRICE = 0.54;

	/**
	 * Lignes dont la base imposable se saisit en deux colonnes, a et b, dont le total porte le taux.
	 */
	const SPLIT_BASE_FIELDS = ['4229', '4228', '4298', '4299'];

	/**
	 * Annexe 3310-A : cases dont le montant vaut base × taux (en %).
	 */
	const ANNEX_RATES = [
		'4213' => 1, // ligne 47 - publicité diffusée au moyen de documents imprimés
		'4215' => 5, // ligne 48 - cession de droits audiovisuels sportifs
		// Le formulaire n'imprime plus le taux : il est fixé par l'article 235 ter XB du CGI,
		// soit 8 % au 13/08/2026
		'4334' => 8, // ligne 51 - réductions de capital
		'4330' => 1.8025, // ligne 58A - vidéogrammes
		'4331' => 15, // ligne 58B
		'4229' => 5.15, // ligne 59 - services d'accès à des contenus audiovisuels à la demande
		'4228' => 15, // ligne 60
		'4298' => 5.15, // ligne 60A - publicité sur ces mêmes services
		'4299' => 15, // ligne 60B
		'4217' => 0.75, // ligne 68 - formation réparation automobile
		'4252' => 0.0505, // ligne 83 - fonds de soutien collectivités
		'4268' => 11, // ligne 91 - métaux précieux
		'4270' => 6, // ligne 92 - bijoux et objets d'art
		'4269' => 0.5, // ligne 93 - CRDS métaux précieux
		'4271' => 0.5, // ligne 94 - CRDS bijoux
		'4256' => 20.2, // ligne 96 - paris hippiques État
		'4259' => 6.9, // ligne 97 - paris hippiques sécurité sociale
		'4255' => 12, // ligne 98 - paris hippiques depuis l'étranger
		'4336' => 20.2, // ligne 98A - paris hippiques sur épreuves passées
		'4309' => 33.7, // ligne 101A - paris sportifs en ligne, État
		'4311' => 10.6, // ligne 103A - paris sportifs en ligne, ANS
		'4306' => 27.9, // ligne 101B - paris sportifs en réseau physique, État
		'4308' => 6.6, // ligne 103B - paris sportifs en réseau physique, ANS
		'4258' => 1.8, // ligne 104 - jeux de cercle en ligne, État
		'4312' => 5.1, // ligne 107A - jeux Française des jeux, ANS
		'4337' => 15, // ligne 107D - publicités des opérateurs de jeux
	];

	/**
	 * Annexe 3310-A : toutes les cases de montant, sommées en ligne 29 (9979).
	 */
	const ANNEX_TAX_FIELDS = [
		'4213', '4215', '4238', '4220', '4334', '4207', '4328', '4329', '4330', '4331', '4332', '4333',
		'4229', '4228', '4298', '4299', '4314', '4206', '4226', '4026', '4325', '4217', '4239',
		'4326', '4236', '4243', '4244', '4252', '4253', '4254', '4247', '4248', '4249', '4250', '4273',
		'4274', '4321', '4268', '4270', '4269', '4271', '4272', '4256', '4259', '4255', '4336', '4266',
		'4267', '4309', '4310', '4311', '4306', '4307', '4308', '4258', '4261', '4312', '4290', '4304',
		'4337', '4303', '4323', '4313', '4335', '4291', '4294', '4296',
		'4295', '4293', '4322', '4340', '4301', '4300',
	];

	/**
	 * Accises sur les énergies : les majorations sont regroupées après les autres produits.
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

	/** Ligne 32 : le total à payer, que l'envoi aux impôts borne à neuf chiffres (contrôle 227). */
	const TOTAL_DUE_FIELD = '9992';

	/**
	 * Formulaires 3310CA3 et 3310A du cahier des charges EDI-TVA 2026. La table de l'annexe change au 01/03/2026, quand la
	 * ligne 130 y entre (`EDI_SINCE`) : les autres cases de l'écran portent le même code toute l'année.
	 */
	const EDI_FORM = '3310CA3';

	const EDI_CODES = [
		// Cadre A - opérations taxées et non taxées
		'0979' => ['CA', 'MOA', 'A1'],
		'0032' => ['DA', 'MOA', 'E1'],
		'0981' => ['CB', 'MOA', 'A2'],
		'0033' => ['DB', 'MOA', 'E2'],
		'0044' => ['KH', 'MOA', 'A3'],
		'0047' => ['DH', 'MOA', 'E3'],
		'0056' => ['DK', 'MOA', 'A4'],
		'0052' => ['KW', 'MOA', 'E4'],
		'0051' => ['KV', 'MOA', 'A5'],
		'0053' => ['KX', 'MOA', 'E5'],
		'0048' => ['CH', 'MOA', 'B1'],
		'0054' => ['KY', 'MOA', 'E6'],
		'0031' => ['CC', 'MOA', 'B2'],
		'0055' => ['KZ', 'MOA', 'F1'],
		'0030' => ['CF', 'MOA', 'B3'],
		'0034' => ['DC', 'MOA', 'F2'],
		'0040' => ['CG', 'MOA', 'B4'],
		'0029' => ['DF', 'MOA', 'F3'],
		'0036' => ['CE', 'MOA', 'B5'],
		'0049' => ['DJ', 'MOA', 'F4'],
		'0050' => ['LA', 'MOA', 'F5'],
		'0037' => ['DD', 'MOA', 'F6'],
		'0043' => ['DG', 'MOA', 'F7'],
		'0039' => ['DE', 'MOA', 'F8'],
		// Cadre B - TVA brute, base puis taxe
		'0207-base' => ['FP', 'MOA', '08'], '0207' => ['GP', 'MOA', '08'],
		'0105-base' => ['FB', 'MOA', '09'], '0105' => ['GB', 'MOA', '09'],
		'0151-base' => ['FR', 'MOA', '9B'], '0151' => ['GR', 'MOA', '9B'],
		'0201-base' => ['FM', 'MOA', '10'], '0201' => ['GM', 'MOA', '10'],
		'0100-base' => ['FN', 'MOA', '11'], '0100' => ['GN', 'MOA', '11'],
		'1120-base' => ['BQ', 'MOA', 'T1'], '1120' => ['CQ', 'MOA', 'T1'],
		'1110-base' => ['BP', 'MOA', 'T2'], '1110' => ['CP', 'MOA', 'T2'],
		'1090-base' => ['NN', 'MOA', 'TC'], '1090' => ['NP', 'MOA', 'TC'],
		'1081-base' => ['BS', 'MOA', 'T3'], '1081' => ['CS', 'MOA', 'T3'],
		'1050-base' => ['BF', 'MOA', 'T4'], '1050' => ['MC', 'MOA', 'T4'],
		'1040-base' => ['BE', 'MOA', 'T5'], '1040' => ['MA', 'MOA', 'T5'],
		'1010-base' => ['MF', 'MOA', 'T6'], '1010' => ['ME', 'MOA', 'T6'],
		'0990-base' => ['MG', 'MOA', 'T7'], '0990' => ['MD', 'MOA', 'T7'],
		'0900-base' => ['FC', 'MOA', '13'], '0900' => ['GC', 'MOA', '13'],
		'0208-base' => ['GS', 'MOA', 'P1'], '0208' => ['GT', 'MOA', 'P1'],
		'0152-base' => ['GU', 'MOA', 'P2'], '0152' => ['GV', 'MOA', 'P2'],
		'0210-base' => ['LB', 'MOA', 'I1'], '0210' => ['LC', 'MOA', 'I1'],
		'0211-base' => ['LD', 'MOA', 'I2'], '0211' => ['LE', 'MOA', 'I2'],
		'0212-base' => ['LF', 'MOA', 'I3'], '0212' => ['LG', 'MOA', 'I3'],
		'0213-base' => ['LH', 'MOA', 'I4'], '0213' => ['LJ', 'MOA', 'I4'],
		'0214-base' => ['LK', 'MOA', 'I5'], '0214' => ['LL', 'MOA', 'I5'],
		'0215-base' => ['LM', 'MOA', 'I6'], '0215' => ['LN', 'MOA', 'I6'],
		'0600' => ['GG', 'MOA', '15'], '0600-petrol' => ['GA', 'MOA', '15'], '0600-not-petrol' => ['LQ', 'MOA', '15'],
		'0602' => ['KS', 'MOA', '5B'],
		'16-number' => ['GH', 'MOA', '16'],
		'0035' => ['GJ', 'MOA', '17'],
		'0038' => ['GK', 'MOA', '18'],
		// Cadre B - TVA déductible
		'0703' => ['HA', 'MOA', '19'],
		'0702' => ['HB', 'MOA', '20'],
		'0059' => ['HC', 'MOA', '21'], '0059-petrol' => ['HK', 'MOA', '21'], '0059-not-petrol' => ['LP', 'MOA', '21'], '0059-other' => ['HH', 'MOA', '21'],
		'8001' => ['HD', 'MOA', '22'],
		'0603' => ['KU', 'MOA', '2C'],
		'22a' => ['HE', 'PCD', '22A'],
		'23-number' => ['HG', 'MOA', '23'],
		'0710' => ['HF', 'MOA', '24'],
		'0711' => ['HL', 'MOA', '2E'],
		'0705' => ['JA', 'MOA', '25'],
		'8900' => ['KA', 'MOA', 'TD'],
		// Cadre des accises : crédit constaté, imputé, reliquat, taxe due. Le dictionnaire répète pour les charbons majorés
		// les codes des gaz majorés ; XY à YB sont ceux de la table et des contrôles 53 et 69.
		'electricite' => ['NM', 'MOA', ''], 'X1' => ['MJ', 'MOA', 'X1'], 'Y1' => ['MP', 'MOA', 'Y1'], 'Z1' => ['NG', 'MOA', 'Z1'],
		'gaz' => ['NK', 'MOA', ''], 'X2' => ['MK', 'MOA', 'X2'], 'Y2' => ['MQ', 'MOA', 'Y2'], 'Z2' => ['NH', 'MOA', 'Z2'],
		'charbon' => ['NL', 'MOA', ''], 'X3' => ['ML', 'MOA', 'X3'], 'Y3' => ['MR', 'MOA', 'Y3'], 'Z3' => ['NJ', 'MOA', 'Z3'],
		'others' => ['NV', 'MOA', ''], 'XA' => ['NW', 'MOA', 'XA'], 'YA' => ['NX', 'MOA', 'YA'], 'ZB' => ['NY', 'MOA', 'ZB'],
		'electricite-majoration' => ['NZ', 'MOA', ''], 'M1' => ['XR', 'MOA', 'M1'], 'M4' => ['XS', 'MOA', 'M4'], 'M7' => ['XT', 'MOA', 'M7'],
		'gaz-majoration' => ['XU', 'MOA', ''], 'M2' => ['XV', 'MOA', 'M2'], 'M5' => ['XW', 'MOA', 'M5'], 'M8' => ['XX', 'MOA', 'M8'],
		'charbon-majoration' => ['XY', 'MOA', ''], 'M3' => ['XZ', 'MOA', 'M3'], 'M6' => ['YA', 'MOA', 'M6'], 'M9' => ['YB', 'MOA', 'M9'],
		'total' => ['NB', 'MOA', ''], 'X4' => ['MM', 'MOA', 'X4'], 'Y4' => ['MS', 'MOA', 'Y4'], 'Z4' => ['MX', 'MOA', 'Z4'],
		// Cadre C - résultat
		'8002' => ['JB', 'MOA', '26'],
		'8103' => ['MN', 'MOA', 'X5'],
		'8005' => ['KJ', 'MOA', 'AA'],
		'8901' => ['ND', 'MOA', '28'],
		'8003' => ['JC', 'MOA', '27'],
		'9979' => ['KB', 'MOA', '29'],
		'8113' => ['MT', 'MOA', 'Y5'],
		'8123' => ['NC', 'MOA', 'Z5'],
		'8114' => ['MH', 'MOA', 'Y6'],
		'9991' => ['KL', 'MOA', 'AB'],
		'9992' => ['KE', 'MOA', '32'],
	];

	const EDI_IGNORED = [
		'0010' => "case néant, servie par le message quand aucun montant ne part",
		'4310-base' => "base de la ligne 101A, transmise une seule fois",
		'4311-base' => "base de la ligne 101A, transmise une seule fois",
		'4307-base' => "base de la ligne 101B, transmise une seule fois",
		'4308-base' => "base de la ligne 101B, transmise une seule fois",
		'total-3310A' => "total de l'annexe, transmis par la ligne 29 de la CA3",
		'excise-over-imputation' => "repère de l'écran, sans case sur le formulaire",
		'unlined-disposal' => "repère de l'écran, sans case sur le formulaire",
		'unlined-in-kind' => "repère de l'écran, sans case sur le formulaire",
		'unlined-intracom' => "repère de l'écran, sans case sur le formulaire",
		'unlined-rate' => "repère de l'écran, sans case sur le formulaire",
		'0059-credit-notes' => "avoirs reportés en ligne 21, repère de la liquidation",
	];

	const EDI_ANNEX_FORM = '3310A';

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
		'4236' => ['KT', 'MOA', '76'],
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

	// AR n'entre dans la table de la 3310A qu'au 01/03/2026
	const EDI_SINCE = ['4340' => ['2026-03-01', '130']];

	const EDI_UNSUPPORTED = [
		// La ligne F9 ne se sert qu'en assujetti unique, que la DGFiP reconnaît à la case LS (contrôle 273) :
		// l'envoi ne déclare pas d'assujetti unique
		'0061' => 'F9',
		// Taxes dont les lignes se répètent par parc, par code ou par commune, et que la 3310A transmet par des tables
		// (TDT, COM) ou des répétitions que l'envoi ne produit pas. Aucune n'a de structure agricole pour redevable.
		'4244-label' => '81', '4244-amount' => '81', '4244' => '81',
		'4291-code' => '121', '4291-amount' => '121', '4291' => '121',
		'4293-code' => '128', '4293-quantity' => '128', '4293-amount' => '128', '4293' => '128',
		'4301-marketplace' => '132', '4301-relation' => '132', '4301-placement' => '132', '4301-transmission' => '132', '4301-turnover' => '132',
		'4301-siren' => '132', '4301-denomination' => '132', '4301-amount' => '132',
		// Le dictionnaire ne dit pas quel code répond aux cases a à e de la ligne 131, ni a à c de la ligne 133, du
		// formulaire 2026
		'4301-a' => '131', '4301-b' => '131', '4301-c' => '131', '4301-d' => '131', '4301-e' => '131', '4301-excess' => '131', '4301' => '131',
		'4300-a' => '133', '4300-b' => '133', '4300-c' => '133', '4300' => '133',
	];

	const EDI_TOTAL_MAXIMUM = 999999999;

	const EDI_PAIRED = [
		'0990' => ['0990-base', 'T7'], '0900' => ['0900-base', '13'], '0208' => ['0208-base', 'P1'], '0152' => ['0152-base', 'P2'],
		'4334' => ['4334-base', '51'], '4207' => ['4207-number', '55'], '4332' => ['4332-base', '58C'], '4333' => ['4333-base', '58D'],
		'4206' => ['4206-number', '64'], '4325' => ['4325-number', '67'], '4249' => ['4249-number', '87'], '4268' => ['4268-base', '91'],
		'4270' => ['4270-base', '92'], '4256' => ['4256-base', '96'], '4259' => ['4259-base', '97'], '4255' => ['4255-base', '98'],
		'4336' => ['4336-base', '98A'], '4258' => ['4258-base', '104'], '4261' => ['4261-base', '105'], '4312' => ['4312-base', '107A'],
		'4290' => ['4290-base', '107B'], '4337' => ['4337-base', '107D'],
		'4303-1a-tax' => ['4303-1a-number', '116'], '4303-1b-tax' => ['4303-1b-number', '116'], '4303-2a-tax' => ['4303-2a-number', '116'],
		'4303-2b-tax' => ['4303-2b-number', '116'], '4303-3-tax' => ['4303-3-number', '116'],
		'4294' => ['4294-number', '124'], '4296' => ['4296-number', '125'], '4295' => ['4295-number', '126'], '4322' => ['4322-base', '129'],
	];

	// La ligne 13, à l'ancien taux, n'est qu'au contrôle 111 : une taxe sans base n'y est pas rejetée
	const EDI_PAIRED_FROM_BASE = ['0900'];

	const EDI_RATIOS = [
		'0900' => ['0900-base', 2.1, 20.6, '13'],
		'0035' => ['0031', 2.1, 20, '17'],
	];

	const EDI_BASE_RATIOS = [
		'0208' => ['0208-base', 19, 21, 'P1'],
		'0152' => ['0152-base', 12, 14, 'P2'],
	];

	const EDI_REQUIRED = [
		'0031' => [['0035'], 'B2'],
		'0059-other' => [['0036'], '21'],
		'4323' => [['4323-1', '4323-2', '4323-3'], '117'],
		'4313' => [['4323-1', '4323-2', '4323-3'], '118'],
	];

	const EDI_AT_MOST = [
		['0600', ['0600-petrol', '0600-not-petrol'], '15'],
		['16-number', ['0035', '0038'], '16'],
		['0059', ['0059-petrol', '0059-not-petrol', '0059-other'], '21'],
		['23-number', ['0710'], '23'],
		['23-number', ['0711'], '23'],
		['0705', ['8002', '8005'], '25'],
		['4303-1a-number', ['4303-1a-sub-number'], '116'],
		['4303-1b-number', ['4303-1b-sub-number'], '116'],
		['4303-2a-number', ['4303-2a-sub-number'], '116'],
		['4303-2b-number', ['4303-2b-sub-number'], '116'],
		['4303-3-number', ['4303-3-sub-number'], '116'],
	];

	const EDI_EQUAL = [
		[
			['0979', '0981', '0044', '0031', '0030', '0040'],
			[
				'0207-base', '0105-base', '0151-base', '0201-base', '0100-base', '1120-base', '1110-base', '1090-base',
				'1081-base', '1050-base', '1040-base', '1010-base', '0990-base', '0900-base',
			],
			['A1', 'A2', 'A3', 'B2', 'B3', 'B4'],
			['08', '09', '9B', '10', '11', 'T1', 'T2', 'TC', 'T3', 'T4', 'T5', 'T6', 'T7', '13'],
		],
		[['0048'], ['0208-base', '0152-base'], ['B1'], ['P1', 'P2']],
		[['0056', '0051'], ['0210-base', '0211-base', '0212-base', '0213-base', '0214-base', '0215-base'], ['A4', 'A5'], ['I1', 'I2', 'I3', 'I4', 'I5', 'I6']],
	];

	const EDI_TOGETHER = [
		['4309-base', '4309', '4310', '4311'],
		['4306-base', '4306', '4307', '4308'],
		['4258-base', '4258', '4261'],
		['4323-1', '4323-2', '4323-3', '4323', '4313'],
		['4335-1', '4335-2', '4335-3', '4335-4', '4335-5', '4335'],
	];

	// Strictement sous 100 : le pourcentage sert à deux décimales (contrôle 116)
	const EDI_PERCENT = ['22a' => ['22A', 99.99]];

	const EDI_EXCISE_FIELDS = [
		'electricite', 'gaz', 'charbon', 'others', 'electricite-majoration', 'gaz-majoration', 'charbon-majoration', 'total',
		'X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3', 'X4', '8103',
		'Y1', 'Y2', 'Y3', 'YA', 'M4', 'M5', 'M6', 'Y4', '8113', '8114',
		'Z1', 'Z2', 'Z3', 'M7', 'M8', 'M9',
	];

	const EDI_EXCISE_ALONE = ['ZB' => ['Z4', '8123']];

	const EDI_EMPTY_CODE = 'KF';

	protected static function defineComputedFields(): array {

		// Les cases des lignes supprimées disparaissent d'elles-mêmes des taux redéfinis plus haut ;
		// celles que le millésime précédent listait à la main se retirent ici, 4315 comprise, que
		// deriveAnnex() ne produit plus depuis la disparition de la ligne 62
		$removed = ['p4-total', 'p4-contribution', '4315', '56a-c'];

		return array_merge(
			array_values(array_diff(parent::defineComputedFields(), $removed)),
			array_map(fn($field) => $field.'-base', self::SPLIT_BASE_FIELDS),
			[
				// Ligne 56A - premier acompte, puis acomptes suivants
				'56a-b', '56a-c1', '56a-d', '56a-c2',
				// Ligne 65 - solde 2025 puis acompte 2026
				'65-d', '65-f', '65-g', '65-deposit-b', '65-deposit-c', '65-deposit-d',
				// Ligne 65A - cessation d'activité
				'65a-c', '65a-d', '65a-f', '4026',
			]
		);

	}

	protected static function deriveAnnex(array $values, int $precision): array {

		// Lignes 59 à 60B : le total des deux colonnes est la base à laquelle s'applique le taux
		$bases = [];

		foreach(static::SPLIT_BASE_FIELDS as $field) {
			$bases[$field.'-base'] = self::sum($values, [$field.'-base-a', $field.'-base-b'], $precision);
		}

		$values = array_replace($values, $bases);

		$derived = parent::deriveAnnex($values, $precision);

		// Lignes supprimées par le millésime 2026
		unset($derived['p4-total'], $derived['p4-contribution'], $derived['4315'], $derived['56a-c']);

		// array_replace, et non +=, pour que les cases refondues écrasent bien celles du millésime
		// précédent : l'opérateur + garde la valeur de gauche
		$derived = array_replace(
			$derived,
			$bases,
			static::deriveInfrastructureDeposit($values, $derived, $precision),
			static::deriveElectronicCommunications($values, $precision),
			static::deriveDigitalServices($values, $precision)
		);

		// Le total de l'annexe est recalculé sur les cases du millésime, cases refondues comprises
		$derived['total-3310A'] = self::sum(array_replace($values, $derived), static::ANNEX_TAX_FIELDS, $precision);
		$derived['9979'] = $derived['total-3310A'];

		return $derived;

	}

	/**
	 * Ligne 56A - acompte de la taxe sur l'exploitation des infrastructures de transport.
	 *
	 * Le formulaire distingue le premier acompte de l'année, qui impute l'excédent et le solde de
	 * l'exercice précédent (colonnes a1 à d1), des deux suivants, qui n'imputent qu'un reliquat
	 * d'excédent (colonnes a2 à c2). Une déclaration ne sert que l'un des deux jeux ; la case 4328
	 * additionne donc sans risque ce que chacun laisse dû.
	 */
	protected static function deriveInfrastructureDeposit(array $values, array $derived, int $precision): array {

		$deposit = [];

		// Colonnes b1 et d1 : reports de la ligne 56
		$deposit['56a-b'] = $derived['56-d'] ?? 0.0;
		$deposit['56a-d'] = $derived['56-e'] ?? 0.0;

		// Les cases d'excédent et de reliquat portent un montant, jamais un nombre négatif : le
		// formulaire les libelle « si a – b < 0 », c'est-à-dire servies dans ce cas seulement. C'est
		// aussi la convention de la ligne 56, dont elles reprennent les colonnes.
		$first = round(self::get($values, '56a-a') - $deposit['56a-b'], $precision);
		$deposit['56a-c1'] = max(0.0, -$first); // reliquat d'excédent à imputer sur le prochain acompte

		$next = round(self::get($values, '56a-a2') - self::get($values, '56a-b2'), $precision);
		$deposit['56a-c2'] = max(0.0, -$next);

		$deposit['4328'] = round(
			max(0.0, $first + $deposit['56a-d']) + max(0.0, $next),
			$precision
		);

		return $deposit;

	}

	/**
	 * Lignes 65 et 65A - taxe sur les services de communications électroniques.
	 *
	 * Elle ne se déclare plus d'un bloc : la case 4226 porte l'acompte restant dû au titre de 2026,
	 * après imputation de l'excédent et du solde constatés sur 2025, et la ligne 65A n'est servie
	 * qu'en cas de cessation d'activité en cours d'année.
	 */
	protected static function deriveElectronicCommunications(array $values, int $precision): array {

		$derived = [];

		// Solde 2025 : seule la fraction au-delà de 5 millions d'euros est imposable
		$derived['65-c'] = round(
			max(0.0, self::get($values, '65-a') - self::get($values, '65-b') - 5000000),
			$precision
		);
		$derived['65-d'] = round($derived['65-c'] * 1.3 / 100, $precision);

		$balance = round($derived['65-d'] - self::get($values, '65-e'), $precision);
		$derived['65-f'] = max(0.0, -$balance); // excédent d'acompte, porté en montant
		$derived['65-g'] = max(0.0, $balance); // solde restant dû

		// Acompte 2026 : imputation de l'excédent (b) et report du solde 2025 (d)
		$derived['65-deposit-b'] = $derived['65-f'];
		$derived['65-deposit-d'] = $derived['65-g'];

		// Acompte restant dû : (a – b + d) si > 0
		$deposit = round(self::get($values, '65-deposit-a') - $derived['65-deposit-b'], $precision);
		$derived['65-deposit-c'] = max(0.0, -$deposit);
		$derived['4226'] = round(max(0.0, $deposit + $derived['65-deposit-d']), $precision);

		// Ligne 65A - taxe due au titre de 2026 en cas de cessation d'activité
		$derived['65a-c'] = round(
			max(0.0, self::get($values, '65a-a') - self::get($values, '65a-b') - 5000000),
			$precision
		);
		$derived['65a-d'] = round($derived['65a-c'] * 1.3 / 100, $precision);

		$balanceCessation = round($derived['65a-d'] - self::get($values, '65a-e'), $precision);
		$derived['65a-f'] = max(0.0, -$balanceCessation); // excédent à rembourser, porté en montant
		$derived['4026'] = max(0.0, $balanceCessation);

		return $derived;

	}

	/**
	 * Ligne 131 - taxe sur certains services numériques, désormais ventilée en quatre composantes.
	 */
	protected static function deriveDigitalServices(array $values, int $precision): array {

		$derived = [];

		$balance = round(
			self::sum($values, ['4301-a', '4301-b', '4301-c', '4301-d'], $precision) - self::get($values, '4301-e'),
			$precision
		);

		$derived['4301'] = max(0.0, $balance);
		$derived['4301-excess'] = max(0.0, -$balance); // excédent, porté en montant
		$derived['4300-b'] = $derived['4301-excess'];

		// Ligne 133 - acompte 2026, diminué de l'excédent constaté ligne 131
		$balanceDeposit = round(self::get($values, '4300-a') - $derived['4300-b'], $precision);
		$derived['4300'] = max(0.0, $balanceDeposit);
		$derived['4300-c'] = max(0.0, -$balanceDeposit);

		return $derived;

	}

}
?>
