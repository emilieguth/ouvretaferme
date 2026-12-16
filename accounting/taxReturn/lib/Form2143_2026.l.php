<?php
namespace taxReturn;

/**
 * Formulaire 2143-SD de l'exploitant agricole au réel normal, feuillets 2144 (actif), 2145 (passif), 2146 et
 * 2146-bis (compte de résultat), Cerfa n° 15947*08, millésime 2026. La correspondance suit la planche validée
 * le 30/10/2026, points N43-1 à N43-26 : la proposition de chaque point, sauf N43-25, où la réponse de
 * l'expert l'emporte, et N43-21, la cession d'un reproducteur, que le registre des immobilisations déplace
 * (TRANSFERS). Les feuillets 2147 et 2148 se lisent sur les mouvements des comptes et sur le registre
 * (FixedAsset2143Lib).
 *
 * Elle part de celle de la 2139 (Form2139_2026Lib) et garde ses règles : le préfixe le plus long l'emporte,
 * un compte des classes 4 et 5 se range selon le sens de son propre solde, et un compte qu'aucune case ne
 * prend reste non classé. Le formulaire détaille ce que la 2139 regroupe : les stocks par cycle, les biens
 * vivants, les capitaux propres, les dettes et les charges de structure ont chacun leur ligne.
 *
 * Le Cerfa 2026 donne deux fois les codes CG et GZ (R7, la liasse l'affiche tel qu'il est) : CG est la
 * colonne 2 des valeurs mobilières de placement au 2144 et la ligne des autres charges sociales au 2146,
 * GZ les autres produits et la ligne des cotisations de l'exploitant. Une case se range sous un seul code
 * dans les tableaux du calcul : la seconde de chaque paire prend un préfixe, que TaxReturnUi::getCode()
 * retire à l'impression.
 */
class Form2143_2026Lib extends FormLib {

	/**
	 * Les autres charges sociales du 2146, que le Cerfa code CG comme une colonne du 2144.
	 */
	const OTHER_SOCIAL_CHARGES = '2146-CG';

	/**
	 * Les achats d'animaux reproducteurs, que le plan agricole range sous 604 et que GB compte avec eux (N43-20).
	 * GB ne vise que les animaux du stock (notice 2142-NOT-SD) : un reproducteur acheté se porte en charge en
	 * méthode simplifiée seulement, et s'immobilise sinon. La liasse ne sait pas laquelle la structure emploie, d'où
	 * une alerte et non un reclassement.
	 */
	const BREEDING_PURCHASES = '6041';

	/**
	 * Le solde des comptes 12, que le bilan ajoute au résultat de l'exercice (DI) : le résultat se calcule
	 * sur les comptes de gestion (R9), et un compte 12 ne porte en cours d'exercice que celui d'un exercice
	 * précédent pas encore affecté (N43-11). Ce n'est pas une case du formulaire.
	 */
	const RESULT_ACCOUNTS = 'result12';

	/**
	 * La correspondance. Les règles de la 2139 qui ne changent pas y sont reprises sous les codes de la 2143 :
	 * acomptes en 409 et 419 (K2, K3), rabais en déduction de ce qu'ils corrigent (K4, N43-18), 786 en
	 * financier (K8), 455 créditeur hors des emprunts (K10) sauf 4552, qui va en autres dettes financières
	 * (N43-15), 689, 789 et 79 avec les dotations et les reprises d'exploitation (K11).
	 *
	 * 109 a sa ligne (AA, N43-9) et ne se déduit plus du capital. 481 a la sienne (IE), sauf 4811, qui reste non
	 * classé, et 476 et 477 vont en écarts de conversion (N43-10). 4886 et 4887, les comptes de répartition
	 * périodique du plan comptable général, n'en ont aucune : la notice 2142-NOT-SD décrit CJ et DY par leur
	 * nature et ne les nomme pas, et le règlement ANC 2022-06 les solde à la fin de l'exercice. Un solde restant
	 * tombe dans les comptes non classés (audit du 08/12/2026, n° 2). La ligne CO de la 2139, les emprunts
	 * fonciers, devient une ligne de dettes (EE, N43-13).
	 *
	 * 7671 et 6671, cessions d'immobilisations financières, sont des produits et des charges financiers depuis
	 * le règlement ANC 2022-06 (réponse de l'expert à N43-25) : ils vont avec les autres produits et charges
	 * financiers, 76 et 66, sauf pour un exercice ouvert avant le 1er janvier 2025
	 * (ACCOUNTS_BEFORE_EXCEPTIONAL_CLASSES_CLOSED).
	 *
	 * 613 et 614 rejoignent les autres charges externes, faute de ligne (N43-20), et 691 a la sienne (HL,
	 * N43-24).
	 */
	const ACCOUNTS = [
		// 2144, actif immobilisé : brut et amortissements
		['AA', ['109']],
		['AB', ['201']],
		['AC', ['2801', '2901']],
		['AD', ['203', '205', '206', '207', '208']],
		['AE', ['280', '290']],
		['AF', ['232', '237']],
		['AG', ['2932']],
		['AH', ['211']],
		['AI', ['2811', '2911']],
		['AJ', ['212']],
		['AK', ['2812', '2912']],
		['AL', ['217']],
		['AM', ['2817', '2917']],
		['AN', ['213', '214']],
		['AO', ['2813', '2814', '2913', '2914']],
		['AP', ['215']],
		['AQ', ['2815', '2915']],
		['AR', ['218', '22']],
		['AS', ['2818', '282', '2918', '292']],
		['AT', ['241']],
		['AU', ['2841', '2941']],
		['AV', ['243']],
		['AW', ['2843', '2943']],
		['AX', ['246', '247']],
		['AY', ['2846', '2847', '2946', '2947']],
		['AZ', ['231', '234']],
		['BA', ['293']],
		['BB', ['238']],
		['BD', ['26']],
		['BE', ['296']],
		['BF', ['274']],
		['BG', ['2974']],
		['BH', ['27']],
		['BI', ['297']],
		// 2144, actif circulant : les stocks par cycle (N43-1 à N43-3)
		['BL', ['30', '31', '3111', '32', '36', '37', '38']],
		['BM', ['39']],
		['BN', ['3112', '3114']],
		['BP', ['3311']],
		['BR', ['3113', '3115']],
		['BT', ['33', '34']],
		['BU', ['393', '394']],
		['BV', ['35']],
		['BW', ['395']],
		['CA', ['491']],
		['CE', ['495', '496', '497']],
		['CF', ['50']],
		['CF', ['52'], \journal\Operation::DEBIT],
		['DR', ['52'], \journal\Operation::CREDIT],
		['CG', ['59']],
		['CH', ['53', '54']],
		['CJ', ['486']],
		['IE', ['481']],
		['CO', ['476']],
		// Classes 4 et 5 : les tiers, selon le sens du solde de chaque compte (N43-8, N43-14 à N43-16)
		['CD', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::DEBIT],
		['DX', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::CREDIT],
		['BX', ['409', '4091'], \journal\Operation::DEBIT],
		['CD', ['4096', '4097', '4098'], \journal\Operation::DEBIT],
		['DT', ['400', '401', '403', '408', '409', '4096', '4097', '4098'], \journal\Operation::CREDIT],
		['DW', ['404', '405', '4084'], \journal\Operation::CREDIT],
		['DU', ['402', '412', '472'], \journal\Operation::CREDIT],
		['BZ', ['410', '411', '413', '416', '418', '419'], \journal\Operation::DEBIT],
		['CB', ['402', '412', '472'], \journal\Operation::DEBIT],
		['DS', ['419', '4191'], \journal\Operation::CREDIT],
		['DX', ['4196', '4197', '4198'], \journal\Operation::CREDIT],
		['DV', ['42', '43', '44'], \journal\Operation::CREDIT],
		['DR', ['4552'], \journal\Operation::CREDIT],
		['CH', ['51', '58'], \journal\Operation::DEBIT],
		['DQ', ['51'], \journal\Operation::CREDIT],
		['DX', ['58'], \journal\Operation::CREDIT],
		// 2145, passif (N43-11 à N43-13)
		['DA', ['101', '102', '108']],
		['DB', ['104']],
		['DC', ['105', '107']],
		['DE', ['1063']],
		['DF', ['1064']],
		['DG', ['106']],
		['DH', ['11']],
		[self::RESULT_ACCOUNTS, ['12']],
		['DJ', ['13']],
		['DK', ['14']],
		['DM', ['151']],
		['DN', ['15']],
		['DP', ['164']],
		['EE', ['1641']],
		['DQ', ['519']],
		['DR', ['16', '17', '18']],
		// Les versements restant à effectuer sur titres non libérés naissent de l'acquisition d'une immobilisation
		// (PCG, art. 1212-26 pour le 269, PCG, art. 1212-27 pour le 279), comme une dette au 404 (PCG, art. 1212-26) :
		// ils vont avec les dettes sur immobilisations
		['DW', ['269', '279']],
		['DX', ['509']],
		['DY', ['487']],
		['EA', ['477']],
		// 2146, produits d'exploitation (N43-17 à N43-19, N43-21, N43-22)
		['FC', ['7011']],
		['FF', ['7012']],
		['FI', ['7013']],
		['FL', ['7014']],
		[TaxReturnLib::UNVENTILATED_SALES, ['701', '709']],
		['FO', ['702', '703', '704', '705', '706', '707', '708', '7092', '7094', '7095', '7096', '7097', '7098']],
		['FS', ['712']],
		['FT', ['71']],
		['FU', ['72']],
		['FV', ['73']],
		['FW', ['74']],
		['FX', ['781', '789', '79']],
		['GZ', ['747', '75']],
		// 2146, charges d'exploitation (N43-20, N43-23, N43-24)
		['FZ', ['601', '602', '607', '609', '6097']],
		['GA', ['603']],
		['GB', ['604', '60117', '6094']],
		['GC', ['605', '606', '608', '6095', '6096', '6098', '61', '62']],
		['GD', ['63']],
		['GE', ['641', '644', '648']],
		['GF', ['646']],
		[self::OTHER_SOCIAL_CHARGES, ['645', '647', '649']],
		['GH', ['681']],
		['GI', ['6816']],
		['GJ', ['6817']],
		['GK', ['6815', '689']],
		['GL', ['65']],
		['HL', ['691']],
		// 2146, financier (N43-25)
		['GO', ['761']],
		['GP', ['762', '763']],
		['GQ', ['76']],
		['GR', ['786', '796']],
		['GS', ['7673']],
		['GU', ['686']],
		['GV', ['66']],
		['GW', ['6673']],
		// 2146-bis, exceptionnel (N43-26)
		['HE', ['77', '787', '797']],
		['HJ', ['67', '687']],
	];

	/**
	 * Pour un exercice ouvert avant le 1er janvier 2025 (AccountSetting::EXCEPTIONAL_CLASSES_CLOSED_FROM), que le
	 * règlement ANC 2022-06 ne couvre pas, la cession d'une immobilisation financière est un produit et une charge
	 * exceptionnels, que la structure les ait écrits en 775 et 675 ou déjà en 7671 et 6671 (N43-25).
	 */
	const ACCOUNTS_BEFORE_EXCEPTIONAL_CLASSES_CLOSED = [
		['HE', ['7671']],
		['HJ', ['6671']],
	];

	const NOT_CLASSIFIED = [...TaxReturnLib::BOND_PREMIUM, '4811'];

	/**
	 * Les comptes non subdivisés qui ont une case sans que leur nature se lise sur eux, reconnus aux zéros de
	 * fin. Les amortissements et dépréciations sans nature de bien vont avec les autres immobilisations
	 * corporelles, comme à la 2139 (Y3). Un stock qui ne dit pas son cycle va en approvisionnements, en cycle
	 * court pour un en-cours, et sa dépréciation en approvisionnements (N43-2, N43-3). 767 et 667 non
	 * subdivisés vont avec les cessions de valeurs mobilières de placement, seules qu'ils portaient avant le
	 * règlement ANC 2022-06 (N43-25). Le contrôle `bare` demande chaque fois la ventilation.
	 */
	const BARE = [
		'28' => 'AS',
		'281' => 'AS',
		'284' => 'AS',
		'29' => 'AS',
		'291' => 'AS',
		'294' => 'AS',
		'30' => 'BL',
		'31' => 'BL',
		'311' => 'BL',
		'33' => 'BT',
		'331' => 'BT',
		'34' => 'BT',
		'36' => 'BL',
		'38' => 'BL',
		'39' => 'BM',
		'767' => 'GS',
		'667' => 'GW',
	];

	/**
	 * Les comptes d'impôt sur les bénéfices, qu'un exercice à l'impôt sur le revenu ne porte pas, comme à la
	 * 2139 (N43-24).
	 */
	const CORPORATE_TAX = ['695', '696', '697', '698', '699'];

	/**
	 * Les renvois du 2146-bis qu'on sait calculer : une partie d'une autre case, qui n'entre dans aucun total.
	 */
	const PARTS = [
		'HR' => ['741'],
		'HS' => ['755'],
		'HV' => ['644'],
		'HW' => ['655'],
		'HY' => ['766'],
		'HZ' => ['666'],
	];

	/**
	 * Les cessions d'animaux reproducteurs (HP, HQ, N43-21), que le registre des immobilisations dit seul : un compte
	 * ne dit pas si le bien cédé est un reproducteur. Le prix passe des autres produits aux ventes d'animaux, la
	 * valeur comptable des autres charges aux autres achats et charges externes, où le Cerfa les range (notice
	 * 2142-NOT-SD, HP et HQ), et chacun devient le « dont » de la ligne qui le reçoit.
	 */
	const TRANSFERS = [
		'HP' => ['GZ', 'FL'],
		'HQ' => ['GL', 'GC'],
	];

	const BREEDING_ASSETS = '241';

	/**
	 * Chaque vente du 2146, colonne Total, avec la colonne France, qui s'en déduit, et la colonne Exportation, qui se
	 * saisit : aucun compte ne dit qu'une vente part à l'étranger. La ligne des totaux additionne les deux autres.
	 */
	const SALES = [
		'FC' => ['FA', '2143-FB'],
		'FF' => ['FD', '2143-FE'],
		'FI' => ['FG', '2143-FH'],
		'FL' => ['FJ', '2143-FK'],
		'FO' => ['FM', '2143-FN'],
	];

	const SALES_TOTAL = ['FR', 'FP', 'FQ'];

	/**
	 * Le détail des produits et des charges sur exercices antérieurs du 2146-bis (13), que HU et HX annoncent.
	 */
	const PREVIOUS_PRODUCTS = '2143-13P';
	const PREVIOUS_CHARGES = '2143-13C';

	const TEXTS = [self::PREVIOUS_PRODUCTS, self::PREVIOUS_CHARGES];

	/**
	 * Le 2147, une ligne par case brute du 2144 : début d'exercice, réévaluation, acquisitions (cadre A), puis
	 * sorties, fin d'exercice et valeur d'origine des biens réévalués (cadre B). Les diminutions par virements de poste à
	 * poste du cadre B ont leurs codes, AA à AU, que le Cerfa n'imprime pas et que l'EDI transmet (FIXED_ASSETS_TRANSFERS).
	 */
	const FIXED_ASSETS = [
		'AB' => ['KA', 'KB', 'KC', 'MC', 'MD', 'ME'],
		'AD' => ['KD', 'KE', 'KF', 'MF', 'MG', 'MH'],
		'AF' => ['KG', 'KH', 'KI', 'MI', 'MJ', 'MK'],
		'AH' => ['KJ', 'KK', 'KL', 'ML', 'MN', 'MO'],
		'AJ' => ['KM', 'KN', 'KO', 'MP', 'MQ', 'MR'],
		'AL' => ['KP', 'KQ', 'KR', 'MS', 'MT', 'MU'],
		'AN' => ['KS', 'KT', 'KU', 'MV', 'MW', 'MX'],
		'AP' => ['KV', 'KW', 'KX', 'MY', 'MZ', 'NA'],
		'AR' => ['KY', 'KZ', 'LA', 'NB', 'NC', 'ND'],
		'AT' => ['LB', 'LC', 'LD', 'NE', 'NF', 'NG'],
		'AV' => ['LE', 'LF', 'LG', 'NH', 'NI', 'NJ'],
		'AX' => ['LH', 'LI', 'LJ', 'NK', 'NL', 'NM'],
		'AZ' => ['LK', 'LL', 'LM', 'NO', 'NP', 'NQ'],
		'BB' => ['LN', 'LO', 'LP', 'NR', 'NS', 'NT'],
		'BD' => ['LT', 'LU', 'LV', 'NX', 'NY', 'NZ'],
		'BF' => ['LW', 'LX', 'LY', 'OA', 'OB', 'OC'],
		'BH' => ['LZ', 'MA', 'MB', 'OD', 'OE', 'OF'],
	];

	/**
	 * Les immobilisations corporelles, que le 2147 totalise à part (TOTAL IV), et le total général.
	 */
	const FIXED_ASSETS_TANGIBLE = ['AH', 'AJ', 'AL', 'AN', 'AP', 'AR', 'AT', 'AV', 'AX', 'AZ', 'BB'];
	const FIXED_ASSETS_TANGIBLE_TOTAL = ['LQ', 'LR', 'LS', 'NU', 'NV', 'NW'];
	const FIXED_ASSETS_TOTAL = ['OG', 'OH', 'OJ', 'OK', 'OL', 'OM'];

	/**
	 * Ce qui se saisit au 2147 : la réévaluation pratiquée sur l'exercice (cadre A, colonne 2), qui sort des
	 * acquisitions, et les virements de poste à poste que le registre ne connaît pas (cadre B, colonne 1), qui sortent
	 * des sorties, sous le préfixe V et le code des sorties de leur ligne. La valeur d'origine des biens réévalués
	 * (cadre B, colonne 4) ne vaut que pour les réévaluations légales de 1959 et de 1976, dont aucun bien n'est plus
	 * porteur, et reste vide.
	 */
	const FIXED_ASSETS_REVALUATIONS = ['2143-KB', '2143-KE', '2143-KH', '2143-KK', '2143-KN', '2143-KQ', '2143-KT', '2143-KW', '2143-KZ', '2143-LC', '2143-LF', '2143-LI', '2143-LL', '2143-LO', '2143-LU', '2143-LX', '2143-MA'];
	const FIXED_ASSETS_TRANSFERS = ['2143-VMC', '2143-VMF', '2143-VMI', '2143-VML', '2143-VMP', '2143-VMS', '2143-VMV', '2143-VMY', '2143-VNB', '2143-VNE', '2143-VNH', '2143-VNK', '2143-VNO', '2143-VNR', '2143-VNX', '2143-VOA', '2143-VOD'];

	const ESTABLISHMENT = 'establishment';
	const FUND = 'fund';
	const LAND_DEVELOPMENT = 'landDevelopment';
	const BREEDING = 'breeding';
	const SERVICE = 'service';
	const PLANTATIONS = 'plantations';
	const PARTICIPATION_COSTS = 'participationCosts';

	/**
	 * Le 2148, cadre A : les comptes 28 par ligne, au préfixe le plus long. 28 nu et ce qui n'a pas de ligne vont avec
	 * les autres immobilisations corporelles, comme au 2144 (BARE). Les améliorations du fonds ne s'amortissent pas et
	 * n'ont pas de ligne : un 2817 y va aussi, et le contrôle `improvementsAmortized` le signale. Le fonds agricole
	 * (2071) s'amortit en 28071, le 8 s'insérant après le premier chiffre
	 * (AccountLabelLib::getAmortizationClassFromClass()), comme au cadre B qui le lit en 2071. 2807 amortit le fonds
	 * commercial, une autre immobilisation incorporelle.
	 */
	const AMORTIZATION_ACCOUNTS = [
		self::ESTABLISHMENT => ['2801'],
		self::FUND => ['28071'],
		ProvisionLib::INTANGIBLE => ['280'],
		ProvisionLib::LAND => ['2811'],
		self::LAND_DEVELOPMENT => ['2812'],
		ProvisionLib::BUILDINGS => ['2813', '2814'],
		ProvisionLib::TECHNICAL => ['2815'],
		ProvisionLib::OTHER_TANGIBLE => ['28'],
		self::BREEDING => ['2841'],
		self::SERVICE => ['2843'],
		self::PLANTATIONS => ['2846', '2847'],
	];

	const IMPROVEMENTS_AMORTIZATION = '2817';

	/**
	 * Le cadre A, quatre colonnes par ligne : début, dotations, diminutions, fin.
	 */
	const AMORTIZATIONS = [
		self::ESTABLISHMENT => ['PA', 'PB', 'PC', 'PD'],
		self::FUND => ['RA', 'RB', 'RC', 'RD'],
		ProvisionLib::INTANGIBLE => ['PE', 'PF', 'PG', 'PH'],
		ProvisionLib::LAND => ['PI', 'PJ', 'PK', 'PL'],
		self::LAND_DEVELOPMENT => ['PM', 'PN', 'PO', 'PQ'],
		ProvisionLib::BUILDINGS => ['PR', 'PS', 'PT', 'PU'],
		ProvisionLib::TECHNICAL => ['PV', 'PW', 'PX', 'PY'],
		ProvisionLib::OTHER_TANGIBLE => ['PZ', 'QA', 'QB', 'QC'],
		self::BREEDING => ['QD', 'QE', 'QF', 'QG'],
		self::SERVICE => ['QH', 'QI', 'QJ', 'QK'],
		self::PLANTATIONS => ['QL', 'QM', 'QN', 'QO'],
	];

	/**
	 * Les lignes du 2148 que reprend chaque case d'amortissements du 2144, et les cases qui les reçoivent : le fonds
	 * (28071) s'amortit sous 280, comme les autres incorporelles, et la ligne des autres corporelles compte les 2817, que
	 * le 2144 range en AM. Le contrôle `amortizationsClosing` compare les deux fins d'exercice (audit du 03/11/2026).
	 */
	const AMORTIZATIONS_BALANCE_SHEET = [
		'AC' => [[self::ESTABLISHMENT], ['AC']],
		'AE' => [[self::FUND, ProvisionLib::INTANGIBLE], ['AE']],
		'AI' => [[ProvisionLib::LAND], ['AI']],
		'AK' => [[self::LAND_DEVELOPMENT], ['AK']],
		'AO' => [[ProvisionLib::BUILDINGS], ['AO']],
		'AQ' => [[ProvisionLib::TECHNICAL], ['AQ']],
		'AS' => [[ProvisionLib::OTHER_TANGIBLE], ['AM', 'AS']],
		'AU' => [[self::BREEDING], ['AU']],
		'AW' => [[self::SERVICE], ['AW']],
		'AY' => [[self::PLANTATIONS], ['AY']],
	];

	/**
	 * Les sous-totaux du cadre A : les frais d'établissement avec le fonds (TOTAL I), les immobilisations corporelles
	 * (TOTAL III), puis le total général. Les autres immobilisations incorporelles sont seules au TOTAL II.
	 */
	const AMORTIZATIONS_SUBTOTALS = [
		'8A' => [self::ESTABLISHMENT, self::FUND],
		'QP' => [ProvisionLib::LAND, self::LAND_DEVELOPMENT, ProvisionLib::BUILDINGS, ProvisionLib::TECHNICAL, ProvisionLib::OTHER_TANGIBLE, self::BREEDING, self::SERVICE, self::PLANTATIONS],
	];

	const AMORTIZATIONS_SUBTOTAL_CODES = [
		'8A' => ['8A', '8B', '8C', '8D'],
		'QP' => ['QP', 'QR', 'QS', 'QT'],
	];

	const AMORTIZATIONS_TOTAL = ['UA', 'UB', 'UC', 'UD'];

	/**
	 * Le cadre B, les amortissements dérogatoires par nature du bien, au préfixe le plus long de son compte au
	 * registre.
	 */
	const EXCESS_CATEGORIES = [
		self::ESTABLISHMENT => ['201'],
		self::FUND => ['2071'],
		ProvisionLib::INTANGIBLE => ['20'],
		ProvisionLib::LAND => ['211'],
		self::LAND_DEVELOPMENT => ['212'],
		ProvisionLib::BUILDINGS => ['213', '214'],
		ProvisionLib::TECHNICAL => ['215'],
		ProvisionLib::OTHER_TANGIBLE => ['21', '22', '24'],
		self::BREEDING => ['241'],
		self::SERVICE => ['243'],
		self::PLANTATIONS => ['246', '247'],
		self::PARTICIPATION_COSTS => ['26', '27'],
	];

	/**
	 * Le cadre B, sept colonnes par ligne : dotations au différentiel de durée et autres, au mode dégressif, à
	 * l'amortissement fiscal exceptionnel, les reprises dans le même ordre, puis le mouvement net. Les frais
	 * d'acquisition de titres n'ont que la première, la quatrième et la septième.
	 *
	 * Le Cerfa 2026 donne deux fois G6, en dernière colonne des plantations et en première du TOTAL III, et redonne
	 * CI, l'amortissement des disponibilités au 2144 (R7) : la seconde de chaque paire prend un préfixe, que
	 * TaxReturnUi::getCode() retire à l'impression.
	 */
	const EXCESS = [
		self::ESTABLISHMENT => ['CS', 'CT', 'CU', 'CV', 'CW', 'CX', 'CY'],
		self::FUND => ['RS', 'RT', 'RU', 'RV', 'RW', 'RX', 'RY'],
		ProvisionLib::INTANGIBLE => ['CZ', '2148-CI', 'C2', 'C3', 'C4', 'C5', 'C6'],
		ProvisionLib::LAND => ['C7', 'C8', 'C9', 'D1', 'D2', 'D3', 'D4'],
		self::LAND_DEVELOPMENT => ['D5', 'D6', 'D7', 'D8', 'D9', 'EF', 'EG'],
		ProvisionLib::BUILDINGS => ['EH', 'EI', 'EJ', 'EK', 'EL', 'EM', 'EN'],
		ProvisionLib::TECHNICAL => ['EO', 'EP', 'EQ', 'ER', 'ES', 'ET', 'EU'],
		ProvisionLib::OTHER_TANGIBLE => ['EV', 'EW', 'EX', 'EY', 'EZ', 'E1', 'E2'],
		self::BREEDING => ['E3', 'E4', 'E5', 'E6', 'E7', 'E8', 'E9'],
		self::SERVICE => ['F1', 'F2', 'F3', 'F4', 'F5', 'F6', 'F7'],
		self::PLANTATIONS => ['F8', 'F9', 'G1', 'G2', 'G3', 'G4', 'G6'],
		self::PARTICIPATION_COSTS => ['JA', NULL, NULL, 'JB', NULL, NULL, 'JC'],
	];

	const EXCESS_SUBTOTALS = [
		'8E' => [self::ESTABLISHMENT, self::FUND],
		'2148-G6' => [ProvisionLib::LAND, self::LAND_DEVELOPMENT, ProvisionLib::BUILDINGS, ProvisionLib::TECHNICAL, ProvisionLib::OTHER_TANGIBLE, self::BREEDING, self::SERVICE, self::PLANTATIONS],
	];

	const EXCESS_SUBTOTAL_CODES = [
		'8E' => ['8E', '8F', '8G', '8H', '8I', '8J', '8K'],
		'2148-G6' => ['2148-G6', 'G7', 'G8', 'G9', 'H1', 'H2', 'H3'],
	];

	const EXCESS_TOTAL = ['JD', 'JE', 'JF', 'JG', 'JH', 'JI', 'JJ'];

	/**
	 * Les totaux non ventilés : les dotations, les reprises et le mouvement net. Le Cerfa écrit le dernier « JK + JL »,
	 * mais un mouvement net retranche les reprises des dotations, comme la septième colonne.
	 */
	const EXCESS_UNVENTILATED = ['JK', 'JL', 'JM'];

	/**
	 * Le cadre C : les frais d'émission d'emprunt à étaler, 481 hors 4811 comme en IE, dotations de l'exercice et
	 * montant net à la fin.
	 */
	const LOAN_COSTS = ['A3', 'A4'];
	const LOAN_COSTS_ACCOUNT = '481';
	const LOAN_COSTS_EXCLUDED = '4811';

	const INVESTMENT = 'investment';
	const LITIGATION = 'litigation';
	const GUARANTEES = 'guarantees';
	const FORWARD_MARKETS = 'forwardMarkets';
	const FINES = 'fines';
	const EXCHANGE_LOSSES = 'exchangeLosses';
	const PENSIONS = 'pensions';
	const TAXES = 'taxes';
	const RENEWAL = 'renewal';
	const MAINTENANCE = 'maintenance';
	const PAID_LEAVE = 'paidLeave';
	const DEPRECIATION_INTANGIBLE = 'depreciationIntangible';
	const DEPRECIATION_TANGIBLE = 'depreciationTangible';
	const DEPRECIATION_FINANCIAL = 'depreciationFinancial';

	/**
	 * Le 2149, les lignes dans l'ordre du formulaire et les comptes qui les remplissent, au préfixe le plus long comme
	 * au 2139-E (ProvisionLib::LINES), dont il reprend les clés des lignes qu'il partage : 145 aux dérogatoires avant
	 * 14, chaque provision pour risques et charges du plan comptable (règlement ANC 2022-06) à sa ligne avant 15, et
	 * une dépréciation d'immobilisation qui ne dit pas sa nature avec les corporelles, comme au 2144 (BARE).
	 *
	 * Les provisions pour investissement, pour pertes sur marchés à terme, pour charges sociales et fiscales sur congés
	 * à payer et la provision de l'article 73 A n'ont aucun compte à elles dans le plan : elles se saisissent
	 * (PROVISIONS_ENTERED).
	 */
	const PROVISION_ACCOUNTS = [
		self::INVESTMENT => [],
		ProvisionLib::EXCESS => ['145'],
		ProvisionLib::COWS => [],
		ProvisionLib::REGULATED => ['14'],
		self::LITIGATION => ['1511'],
		self::GUARANTEES => ['1512'],
		self::FORWARD_MARKETS => [],
		self::FINES => ['1514'],
		self::EXCHANGE_LOSSES => ['1515'],
		self::PENSIONS => ['1521'],
		self::TAXES => ['1523'],
		self::RENEWAL => ['1524'],
		self::MAINTENANCE => ['1525'],
		self::PAID_LEAVE => [],
		ProvisionLib::RISKS => ['15'],
		self::DEPRECIATION_INTANGIBLE => ['290'],
		self::DEPRECIATION_TANGIBLE => ['29', '291', '292', '293', '294'],
		self::DEPRECIATION_FINANCIAL => ['296', '297'],
		ProvisionLib::STOCKS => ['39'],
		ProvisionLib::CUSTOMERS => ['491'],
		ProvisionLib::OTHERS => ['49', '59'],
	];

	/**
	 * Le 2149, quatre colonnes par ligne : début, dotations, reprises, fin.
	 */
	const PROVISIONS = [
		self::INVESTMENT => ['2A', 'TA', 'TB', 'TC'],
		ProvisionLib::EXCESS => ['2C', 'TG', 'TH', 'TI'],
		ProvisionLib::COWS => ['5H', '5I', '5J', '5K'],
		ProvisionLib::REGULATED => ['2D', 'TJ', 'TK', 'TL'],
		self::LITIGATION => ['2F', '2G', '2H', '2I'],
		self::GUARANTEES => ['2J', '2K', '2L', '2M'],
		self::FORWARD_MARKETS => ['2N', '2P', '2Q', '2R'],
		self::FINES => ['2S', '2T', '2U', '2V'],
		self::EXCHANGE_LOSSES => ['2W', '2X', '2Y', '2Z'],
		self::PENSIONS => ['3A', '3B', '3C', '3D'],
		self::TAXES => ['3E', '3F', '3G', '3H'],
		self::RENEWAL => ['3I', '3J', '3K', '3L'],
		self::MAINTENANCE => ['A5', 'A6', 'A7', 'A8'],
		self::PAID_LEAVE => ['3R', '3S', '3T', '3U'],
		ProvisionLib::RISKS => ['3V', '3W', '3X', '3Y'],
		self::DEPRECIATION_INTANGIBLE => ['4A', '4B', '4C', '4D'],
		self::DEPRECIATION_TANGIBLE => ['4E', '4F', '4G', '4H'],
		self::DEPRECIATION_FINANCIAL => ['4I', '4J', '4K', '4L'],
		ProvisionLib::STOCKS => ['4M', '4N', '4P', '4Q'],
		ProvisionLib::CUSTOMERS => ['4R', '4S', '4T', '4U'],
		ProvisionLib::OTHERS => ['4V', '4W', '4X', '4Y'],
	];

	/**
	 * Les lignes saisies du 2149 et celle d'où chacune se retire. Une provision est comptabilisée : ce que porte une
	 * ligne saisie est déjà dans les comptes, aux autres provisions réglementées (14) ou aux autres provisions pour
	 * risques et charges (15), et le total reste celui des comptes et du bilan (ProvisionLib::withEntered()).
	 */
	const PROVISIONS_ENTERED = [
		self::INVESTMENT => ProvisionLib::REGULATED,
		ProvisionLib::COWS => ProvisionLib::REGULATED,
		self::FORWARD_MARKETS => ProvisionLib::RISKS,
		self::PAID_LEAVE => ProvisionLib::RISKS,
	];

	/**
	 * Les saisies des lignes de PROVISIONS_ENTERED, début, dotations et reprises, sous le préfixe du formulaire et le
	 * code de leur case : la fin s'en déduit.
	 */
	const PROVISIONS_ENTRIES = [
		'2143-2A', '2143-TA', '2143-TB',
		'2143-5H', '2143-5I', '2143-5J',
		'2143-2N', '2143-2P', '2143-2Q',
		'2143-3R', '2143-3S', '2143-3T',
	];

	/**
	 * Les sous-totaux du 2149 : les provisions réglementées (TOTAL I), pour risques et charges (TOTAL II) et pour
	 * dépréciation (TOTAL III), puis le total général.
	 */
	const PROVISIONS_SUBTOTALS = [
		'2E' => [self::INVESTMENT, ProvisionLib::EXCESS, ProvisionLib::COWS, ProvisionLib::REGULATED],
		'3Z' => [self::LITIGATION, self::GUARANTEES, self::FORWARD_MARKETS, self::FINES, self::EXCHANGE_LOSSES, self::PENSIONS, self::TAXES, self::RENEWAL, self::MAINTENANCE, self::PAID_LEAVE, ProvisionLib::RISKS],
		'4Z' => [self::DEPRECIATION_INTANGIBLE, self::DEPRECIATION_TANGIBLE, self::DEPRECIATION_FINANCIAL, ProvisionLib::STOCKS, ProvisionLib::CUSTOMERS, ProvisionLib::OTHERS],
	];

	const PROVISIONS_SUBTOTAL_CODES = [
		'2E' => ['2E', 'TM', 'TN', 'TO'],
		'3Z' => ['3Z', 'TP', 'TQ', 'TR'],
		'4Z' => ['4Z', 'TS', 'TT', 'TU'],
	];

	const PROVISIONS_TOTAL = ['5A', 'TV', 'TW', 'TX'];

	/**
	 * Les « dont » du total général, les dotations puis les reprises de l'exercice d'exploitation, financières et
	 * exceptionnelles, sur les comptes de provisions et de dépréciations de la liste des comptes du plan comptable
	 * général (règlement ANC 2022-06, article 1121-1). Les dotations aux amortissements et leurs reprises (6811, 6861,
	 * 6862, 6871, 7811) restent dehors : le 2149 ne porte que des provisions et des dépréciations.
	 */
	const PROVISIONS_DOTATIONS = [
		'5B' => ['6815', '6816', '6817'],
		'5D' => ['6865', '6866'],
		'5F' => ['6872', '6873', '6874', '6875', '6876'],
	];

	/**
	 * Le 781 nu (libellé 78100000, d'où le préfixe 7810) compte aussi au 5C : le plan générique agricole de Ouvretaferme
	 * (company\GenericAccount, accounting/company/company.yml:93) n'a pas de 7815, une reprise de provision pour risques
	 * et charges d'exploitation ne peut donc s'y écrire qu'en 781. L'article 1121-1 y range aussi d'autres reprises, mais
	 * celle d'une provision y est le cas courant.
	 */
	const PROVISIONS_RECOVERIES = [
		'5C' => ['7810', '7815', '7816', '7817'],
		'5E' => ['7865', '7866'],
		'5G' => ['7872', '7873', '7874', '7875', '7876'],
	];

	/**
	 * Les colonnes du 2152 que sert une cession, sous leur numéro sur l'imprimé : le cadre A jusqu'à la valeur
	 * résiduelle, le cadre B ensuite. Le 2152 n'a pas de code de case. La valeur nette réévaluée (3) ne vaut que pour
	 * les réévaluations légales de 1959 et de 1976, les autres amortissements (5) que pour la déduction pour
	 * investissement, et le cadre B reporte la nature (7) et la valeur résiduelle (8) du cadre A.
	 */
	const DISPOSAL_COLUMNS = [
		'gross' => 2,
		'amortization' => 4,
		'residual' => 6,
		'price' => 9,
		'result' => 10,
		'short' => 11,
		'long' => 12,
	];

	/**
	 * Les lignes 14 à 21 du 2152, « III · Autres éléments », et les colonnes que chacune sert : 11 au court terme, 12 au
	 * long terme. La ligne 20 se retranche.
	 */
	const DISPOSAL_LINES = [
		14 => ['short'],
		15 => ['short'],
		16 => ['short'],
		17 => ['short'],
		19 => ['long'],
		20 => ['long'],
		21 => ['short', 'long'],
	];

	const DISPOSAL_LINE_DEFERRED = 15;

	const DISPOSAL_LINE_RECOVERED = 19;

	const DISPOSAL_LINE_SUBTRACTED = 20;

	/**
	 * Les lignes de la 2150 et la case du 2144 ou du 2145 que chacune détaille : un compte va à la ligne de la case où le
	 * bilan le range, plus finement selon son préfixe le plus long, et le brut de la 2150 additionne donc exactement les
	 * cases qu'elle détaille (R5). Une case absente n'est ni une créance ni une dette à échéance : les avances et acomptes
	 * versés (BX) ou reçus (DS), les comptes courants des clients créditeurs (DU).
	 *
	 * La clé '' d'une case est sa ligne par défaut.
	 */
	const DEBTS_BY_CASE = [
		// Cadre A, créances
		'BF' => ['' => '6D'],
		'BH' => ['' => '6G', '267' => '6A', '268' => '6A', '2764' => '6D'],
		'BZ' => ['' => '6K', '416' => '6J'],
		'CB' => ['' => '6K'],
		'CD' => ['' => '6R', '42' => '6L', '43' => '6M', '445' => '6N', '442' => '6O', '443' => '6O', '444' => '6O', '446' => '6O', '447' => '6O', '441' => '6P', '448' => '6P', '45' => '6Q'],
		'CJ' => ['' => '6S'],
		// Cadre B, dettes
		// Les emprunts à court terme du plan agricole (1643, ANC 2020-04 art. 131-1) le sont dès l'origine
		'DP' => ['' => 'VD', '1643' => 'VC'],
		'EE' => ['' => 'VD'],
		'DQ' => ['' => 'VC'],
		// Aucun texte ne nomme les comptes de liaison (18) que lit DR dans l'état des échéances : ils vont par choix en VE,
		// pour que le brut de la 2150 égale les cases du bilan qu'elle détaille, et leur échéance, que rien ne fixe, suit le
		// défaut de toute ligne sans fiche
		'DR' => ['' => 'VE', '161' => 'VA', '163' => 'VB', '52' => 'VC'],
		'DT' => ['' => 'VF'],
		'DV' => ['' => 'VK', '42' => 'VG', '43' => 'VH', '445' => 'VJ'],
		'DW' => ['' => 'VL'],
		'DX' => ['' => 'VN', '45' => 'VM'],
		'DY' => ['' => 'VP'],
	];

	/**
	 * Le cadre A de la 2150, ses lignes dans l'ordre du Cerfa sous le code de leur brut, et les codes de ses totaux : le
	 * brut, à un an au plus, à plus d'un an.
	 */
	const RECEIVABLES = ['6A', '6D', '6G', '6J', '6K', '6L', '6M', '6N', '6O', '6P', '6Q', '6R', '6S'];

	const RECEIVABLES_TOTAL = ['6T', '6U', '6V'];

	/**
	 * Les créances de l'actif immobilisé, seules du cadre A à porter un code à un an au plus et à plus d'un an, et dont
	 * la part à un an au plus fait le renvoi CQ du 2144.
	 */
	const RECEIVABLES_FIXED = ['6A' => ['6B', '6C'], '6D' => ['6E', '6F'], '6G' => ['6H', '6I']];

	/**
	 * Le cadre B de la 2150, ses lignes dans l'ordre du Cerfa, et les codes de ses totaux : le brut et la part à un an
	 * au plus. Les colonnes de un à cinq ans et de plus de cinq ans n'ont pas de code, pas même au total.
	 */
	const DEBTS = ['VA', 'VB', 'VC', 'VD', 'VE', 'VF', 'VG', 'VH', 'VJ', 'VK', 'VL', 'VM', 'VN', 'VP'];

	const DEBTS_TOTAL = ['VQ', 'VR'];

	/**
	 * Les renvois de la 2150 que la comptabilité porte : les prêts accordés et remboursés de l'exercice, sur les
	 * comptes des prêts (6D), puis les emprunts souscrits et remboursés, sur les comptes d'emprunts. Les intérêts
	 * courus, qui ne sont ni souscrits ni remboursés, restent dehors.
	 */
	const DEBTS_LOANS_GRANTED = '6W';
	const DEBTS_LOANS_RECOVERED = '6X';
	const DEBTS_LOANS_ACCOUNTS = ['274', '2764'];

	const DEBTS_BORROWED = 'VS';
	const DEBTS_REPAID = 'VT';
	const DEBTS_BORROWINGS_ACCOUNTS = ['16', '17'];
	const DEBTS_BORROWINGS_EXCLUDED = ['1618', '1638', '1648', '1658', '1668', '1678', '1688'];

	/**
	 * Les parts au-delà d'un an de chaque ligne de la 2150, saisies sous le préfixe du formulaire, le code de la ligne et
	 * le numéro de la colonne : la colonne 3 du cadre A, puis les colonnes 3 et 4 du cadre B, dans l'ordre des lignes de
	 * RECEIVABLES et de DEBTS. La part à un an au plus s'en déduit. Les deux cadres sont séparés parce qu'une saisie ne redessine que le
	 * sien.
	 */
	const RECEIVABLES_ENTRIES = [
		'2143-6A3', '2143-6D3', '2143-6G3', '2143-6J3', '2143-6K3', '2143-6L3', '2143-6M3', '2143-6N3', '2143-6O3', '2143-6P3', '2143-6Q3', '2143-6R3', '2143-6S3',
	];

	const DEBTS_ENTRIES = [
		'2143-VA3', '2143-VA4', '2143-VB3', '2143-VB4', '2143-VC3', '2143-VC4', '2143-VD3', '2143-VD4', '2143-VE3', '2143-VE4', '2143-VF3', '2143-VF4', '2143-VG3', '2143-VG4',
		'2143-VH3', '2143-VH4', '2143-VJ3', '2143-VJ4', '2143-VK3', '2143-VK4', '2143-VL3', '2143-VL4', '2143-VM3', '2143-VM4', '2143-VN3', '2143-VN4', '2143-VP3', '2143-VP4',
	];

	/** Les renvois de la 2150 sur les associés personnes physiques, que la balance ne distingue pas. */
	const DEBTS_ASSOCIATES = ['2143-6Y', '2143-VU'];

	/** Les renvois du 2144 et du 2145 qui se lisent sur la 2150. */
	const RECEIVABLES_FIXED_SHORT = 'CQ';
	const RECEIVABLES_LONG = 'CR';
	const DEBTS_SHORT = 'EC';
	const DEBTS_LONG = 'ED';

	/**
	 * Les cases à renseigner, qu'aucun compte n'isole. Leurs lettres croisent celles de la 2139, et les saisies
	 * des deux formulaires vivent dans la même table : elles se rangent sous le préfixe du formulaire.
	 *
	 * L'amortissement du fonds (GG), les opérations de nature commerciale ou non commerciale (HT) et ce qui
	 * revient à des exercices antérieurs (HU, HX) ne se lisent sur aucun compte (N43-23, N43-26). Les
	 * cotisations obligatoires, Madelin et d'épargne retraite de l'exploitant détaillent GF sur la ligne que le
	 * Cerfa code GZ (N43-20). Viennent ensuite celles qu'aucun contrôle ne réclame (OPTIONAL).
	 */
	const TO_FILL = [
		'2143-GZ1', '2143-GZ2', '2143-GZ3', '2143-GG', '2143-HT', '2143-HU', '2143-HX',
		'2143-FB', '2143-FE', '2143-FH', '2143-FK', '2143-FN',
		...self::TEXTS,
		...self::FIXED_ASSETS_REVALUATIONS,
		...self::FIXED_ASSETS_TRANSFERS,
		...self::PROVISIONS_ENTRIES,
		...self::RECEIVABLES_ENTRIES,
		...self::DEBTS_ENTRIES,
		...self::DEBTS_ASSOCIATES,
	];

	/**
	 * Les cases à renseigner qui restent vides le plus souvent sans que rien ne manque : une vente à l'exportation, un
	 * détail des exercices antérieurs, une réévaluation, un virement de poste à poste, une provision qui n'a pas de
	 * compte au 2149, une échéance de la 2150, dont la valeur par défaut porte sa propre marque, un renvoi sur les
	 * associés personnes physiques.
	 */
	const OPTIONAL = [
		'2143-FB', '2143-FE', '2143-FH', '2143-FK', '2143-FN',
		...self::TEXTS,
		...self::FIXED_ASSETS_REVALUATIONS,
		...self::FIXED_ASSETS_TRANSFERS,
		...self::PROVISIONS_ENTRIES,
		...self::RECEIVABLES_ENTRIES,
		...self::DEBTS_ENTRIES,
		...self::DEBTS_ASSOCIATES,
	];

	/**
	 * Chaque renvoi avec la ligne dont il n'est qu'une partie, dans l'ordre du formulaire. Les ventes se lisent
	 * à la colonne du total.
	 */
	const PART_LINES = [
		'HP' => 'FL',
		'2143-HT' => 'FO',
		'HR' => 'FW',
		'HS' => 'GZ',
		'2143-HU' => 'FY',
		'HQ' => 'GC',
		'HV' => 'GE',
		'2143-GZ1' => 'GF',
		'2143-GZ2' => 'GF',
		'2143-GZ3' => 'GF',
		'2143-GG' => 'GH',
		'HW' => 'GL',
		'2143-HX' => 'GM',
		'HY' => 'GQ',
		'HZ' => 'GV',
	];

	const CREDIT = [
		'AC', 'AE', 'AG', 'AI', 'AK', 'AM', 'AO', 'AQ', 'AS', 'AU', 'AW', 'AY', 'BA', 'BC', 'BE', 'BG', 'BI',
		'BM', 'BO', 'BQ', 'BS', 'BU', 'BW', 'BY', 'CA', 'CC', 'CE', 'CG', 'CI', 'CK',
		'DA', 'DB', 'DC', 'DE', 'DF', 'DG', 'DH', self::RESULT_ACCOUNTS, 'DJ', 'DK', 'DM', 'DN',
		'DP', 'EE', 'DQ', 'DR', 'DS', 'DT', 'DU', 'DV', 'DW', 'DX', 'DY', 'EA',
		'FC', 'FF', 'FI', 'FL', 'HP', 'FO', TaxReturnLib::UNVENTILATED_SALES, 'FS', 'FT', 'FU', 'FV', 'FW', 'HR', 'FX', 'GZ', 'HS',
		'GO', 'GP', 'GQ', 'HY', 'GR', 'GS', 'HE', TaxReturnLib::ANCILLARY_RESULT,
	];

	/**
	 * Les cases totalisées, dans l'ordre du calcul.
	 *
	 * Le total général de l'actif compte le capital souscrit non appelé, que le capital du passif compte aussi :
	 * sans lui, un solde de 109 déséquilibrerait le bilan. FR additionne les ventes restées en 701 et 709 avec
	 * les ventes ventilées, comme EP à la 2139 (S5).
	 */
	const TOTALS = [
		'BJ' => ['AB' => 1, 'AD' => 1, 'AF' => 1, 'AH' => 1, 'AJ' => 1, 'AL' => 1, 'AN' => 1, 'AP' => 1, 'AR' => 1, 'AT' => 1, 'AV' => 1, 'AX' => 1, 'AZ' => 1, 'BB' => 1, 'BD' => 1, 'BF' => 1, 'BH' => 1],
		'BK' => ['AC' => 1, 'AE' => 1, 'AG' => 1, 'AI' => 1, 'AK' => 1, 'AM' => 1, 'AO' => 1, 'AQ' => 1, 'AS' => 1, 'AU' => 1, 'AW' => 1, 'AY' => 1, 'BA' => 1, 'BC' => 1, 'BE' => 1, 'BG' => 1, 'BI' => 1],
		'CL' => ['BL' => 1, 'BN' => 1, 'BP' => 1, 'BR' => 1, 'BT' => 1, 'BV' => 1, 'BX' => 1, 'BZ' => 1, 'CB' => 1, 'CD' => 1, 'CF' => 1, 'CH' => 1, 'CJ' => 1],
		'CM' => ['BM' => 1, 'BO' => 1, 'BQ' => 1, 'BS' => 1, 'BU' => 1, 'BW' => 1, 'BY' => 1, 'CA' => 1, 'CC' => 1, 'CE' => 1, 'CG' => 1, 'CI' => 1, 'CK' => 1],
		'CP' => ['AA' => 1, 'BJ' => 1, 'CL' => 1, 'IE' => 1, 'CO' => 1],
		'IA' => ['BK' => 1, 'CM' => 1],
		'FR' => ['FC' => 1, 'FF' => 1, 'FI' => 1, 'FL' => 1, 'FO' => 1, TaxReturnLib::UNVENTILATED_SALES => 1],
		'FY' => ['FR' => 1, 'FS' => 1, 'FT' => 1, 'FU' => 1, 'FV' => 1, 'FW' => 1, 'FX' => 1, 'GZ' => 1],
		'GM' => ['FZ' => 1, 'GA' => 1, 'GB' => 1, 'GC' => 1, 'GD' => 1, 'GE' => 1, 'GF' => 1, self::OTHER_SOCIAL_CHARGES => 1, 'GH' => 1, 'GI' => 1, 'GJ' => 1, 'GK' => 1, 'GL' => 1],
		'GN' => ['FY' => 1, 'GM' => -1],
		'GT' => ['GO' => 1, 'GP' => 1, 'GQ' => 1, 'GR' => 1, 'GS' => 1],
		'GX' => ['GU' => 1, 'GV' => 1, 'GW' => 1],
		'GY' => ['GT' => 1, 'GX' => -1],
		'HK' => ['HE' => 1, 'HJ' => -1],
		'HM' => ['FY' => 1, 'GT' => 1, 'HE' => 1],
		'HN' => ['GM' => 1, 'GX' => 1, 'HJ' => 1, 'HL' => 1],
		'HO' => ['HM' => 1, 'HN' => -1],
		// DI est le résultat de toute la structure, activité annexe déclarée à part comprise, comme CE à la 2139
		'DI' => ['HO' => 1, self::RESULT_ACCOUNTS => 1, TaxReturnLib::ANCILLARY_RESULT => 1],
		'DL' => ['DA' => 1, 'DB' => 1, 'DC' => 1, 'DE' => 1, 'DF' => 1, 'DG' => 1, 'DH' => 1, 'DI' => 1, 'DJ' => 1, 'DK' => 1],
		'DO' => ['DM' => 1, 'DN' => 1],
		'DZ' => ['DP' => 1, 'EE' => 1, 'DQ' => 1, 'DR' => 1, 'DS' => 1, 'DT' => 1, 'DU' => 1, 'DV' => 1, 'DW' => 1, 'DX' => 1, 'DY' => 1],
		'EB' => ['DL' => 1, 'DO' => 1, 'DZ' => 1, 'EA' => 1],
	];

	/**
	 * Chaque ligne de l'actif, du brut vers ses amortissements et provisions. Le capital souscrit non appelé,
	 * les frais d'émission d'emprunt et les écarts de conversion n'ont qu'une colonne.
	 */
	const DEPRECIATIONS = [
		'AB' => 'AC', 'AD' => 'AE', 'AF' => 'AG', 'AH' => 'AI', 'AJ' => 'AK', 'AL' => 'AM', 'AN' => 'AO', 'AP' => 'AQ',
		'AR' => 'AS', 'AT' => 'AU', 'AV' => 'AW', 'AX' => 'AY', 'AZ' => 'BA', 'BB' => 'BC', 'BD' => 'BE', 'BF' => 'BG',
		'BH' => 'BI', 'BJ' => 'BK',
		'BL' => 'BM', 'BN' => 'BO', 'BP' => 'BQ', 'BR' => 'BS', 'BT' => 'BU', 'BV' => 'BW', 'BX' => 'BY', 'BZ' => 'CA',
		'CB' => 'CC', 'CD' => 'CE', 'CF' => 'CG', 'CH' => 'CI', 'CJ' => 'CK', 'CL' => 'CM',
		'CP' => 'IA',
	];

	const TOTAL_ASSETS = 'CP';
	const TOTAL_LIABILITIES = 'EB';

	const LIAISON_CASE = 'DR';

	const CUSTOMERS = 'BZ';

	const UNVENTILATED_SALES = TaxReturnLib::UNVENTILATED_SALES;

	/**
	 * Les cases de la 2151 qui reprennent une case de la section B de la 2139 (ResultLib::compute()). Celles que la 2139
	 * fait saisir se saisissent ici sous le préfixe du formulaire, que Result2143Lib::getResultEntries() remet sous le
	 * code de la 2139 : la saisie nue d'une 2139 restée d'un autre régime ne compose pas la 2151.
	 *
	 * FO, les impôts et taxes non déductibles, n'a pas de case à la 2151 : la notice le range dans les réintégrations
	 * diverses (2142-NOT-SD, rubrique WO), où il s'écrit en ligne libre.
	 *
	 * La zone franche DOM porte au Cerfa le code KB, que la réévaluation des frais d'établissement du 2147 porte
	 * aussi : elle se range sous KB1, que TaxReturnUi::getCode() affiche KB, pour ne pas partager sa saisie.
	 */
	const RESULT = [
		'WA' => 'FK',
		'WB' => 'FM',
		'WF' => 'FN',
		'WQ' => 'FL',
		'WY' => 'FQ',
		'KB1' => 'JS',
		'A5' => 'HL',
	];

	/**
	 * Les groupes de lignes de la 2143 et celui de la 2139 dont ils tiennent la place dans ResultLib::compute() : FP et
	 * FR, sous un code propre, pour la même raison que les cases de RESULT. Le cadre C n'en a pas : le cadre II de la
	 * 2151-bis tient sa place, en cases (RESULT_PROVISIONS).
	 */
	const RESULT_GROUPS = [
		'2143-FP' => ResultLib::REINTEGRATIONS,
		'2143-FR' => ResultLib::DEDUCTIONS,
	];

	/**
	 * Les lignes de FP et de FR de la 2139 sous la case de la 2151 qui les porte. Les lignes libres vont aux lignes
	 * « à détailler sur feuillet séparé » (RESULT_FREE_LINES).
	 *
	 * Le sinistre indemnisé après l'exercice de la sortie se réintègre en WO et se déduit en WZ (BOI-BIC-PVMV-20-30-10
	 * § 380). La plus-value à court terme exonérée va en WZ, A2 ne visant que le long terme. La plus-value nette à long
	 * terme se répartit entre WT, WU, WV et A2 (RESULT_LONG_GAIN). La DEP sort des déductions : la 2151 la déduit
	 * après le résultat fiscal, en XP, et XB vaut donc FS augmenté de la DEP. La ligne des provisions non déductibles,
	 * qui reprend le cadre C, n'a pas de case : WJ reprend le cadre II (RESULT_NOT_DEDUCTIBLE).
	 */
	const RESULT_LINES = [
		ResultLib::REINTEGRATIONS => [
			ResultLib::LONG_LOSS => 'WM',
			ResultLib::SHORT_REPORTED => 'WN',
			ResultLib::DISPOSAL_DEFERRED => 'WO',
			ResultLib::LOSS_REINTEGRATED => 'WO',
			ResultLib::DEP_REPORTED => 'WO',
			ResultLib::OPERATOR_DEBIT => 'WO',
			ResultLib::ENTRY_RECEIVABLES => 'WO',
			ResultLib::GRANTS_LEFT => 'WO',
		],
		ResultLib::DEDUCTIONS => [
			ResultLib::SHORT_DEFERRED => 'WX',
			ResultLib::LOSS_DEDUCTED => 'WZ',
			ResultLib::REINTEGRATED_DEDUCTED => 'WZ',
			ResultLib::SHORT_EXEMPT => 'WZ',
			ResultLib::MICRO_GRANTS => 'WZ',
			ResultLib::DEP => 'XP',
		],
	];

	const RESULT_FREE_LINES = [
		ResultLib::REINTEGRATIONS => 'WO',
		ResultLib::DEDUCTIONS => 'WZ',
	];

	/**
	 * La plus-value nette à long terme se déduit entière, en quatre parts : WT est celle qui reste taxée à 12,8 %, une
	 * fois retirées les imputations sur les moins-values et les déficits antérieurs et l'exonération (2142-NOT-SD,
	 * rubrique WT). Les trois autres se saisissent.
	 */
	const RESULT_LONG_GAIN = 'WT';
	const RESULT_LONG_GAIN_PARTS = ['WU', 'WV', 'A2'];

	/**
	 * Le cadre II de la 2151-bis, une dotation et une reprise par ligne, saisies sauf celles de RESULT_DEPRECIATION,
	 * pré-calculées. YU, le total des dotations,
	 * se reporte en WJ, et YV, celui des reprises, en WS (2151-SD, lignes WJ et WS).
	 */
	const RESULT_PROVISIONS = [
		'7D' => '7E', '7F' => '7G', '7H' => '7I', '7J' => '7K', '7L' => '7M', '7N' => '7O',
		'7P' => '7Q', '7R' => '7S', '7T' => '7U', '7V' => '7W', '7X' => '7Y',
	];

	const RESULT_PROVISIONS_DOTATIONS = 'YU';
	const RESULT_PROVISIONS_RECOVERIES = 'YV';

	/**
	 * La première ligne en blanc des « autres provisions pour dépréciation » du cadre II porte la part non déductible
	 * des dépréciations d'immobilisations, pré-calculée comme la ligne du cadre C et la ligne de FR de la 2139
	 * (ResultLib::DEPRECIATION_NOT_DEDUCTIBLE, DEPRECIATION_RECOVERED) : sa dotation de l'exercice va ainsi en YU puis
	 * en WJ, et ses reprises en YV puis en WS. Sa nature s'écrit comme sur toute ligne en blanc.
	 */
	const RESULT_DEPRECIATION = '7N';

	/**
	 * Les lignes du cadre II que le Cerfa laisse en blanc pour que le déclarant y écrive la nature de la provision :
	 * elle se saisit en texte à côté de ses montants, comme le détail du renvoi (13) du 2146-bis (TEXTS).
	 */
	const RESULT_PROVISIONS_NATURES = [
		'7F' => '2143-7FN', '7H' => '2143-7HN', '7J' => '2143-7JN', '7N' => '2143-7NN', '7P' => '2143-7PN',
		'7R' => '2143-7RN', '7T' => '2143-7TN', '7V' => '2143-7VN', '7X' => '2143-7XN',
	];

	/**
	 * WJ reprend YU et se corrige comme un total : une provision passée hors du cadre II se saisit en WJ, qui garde le
	 * report qu'elle remplace.
	 */
	const RESULT_NOT_DEDUCTIBLE = 'WJ';

	/**
	 * La section V de la 2151, le montant de la déduction et la plus-value nette imposable de chaque ligne.
	 */
	const RESULT_DEDUCTIONS = [
		'XL' => 'XM',
		'XQ' => 'XR',
	];

	/**
	 * Les cases de la 2151 et de la 2151-bis qu'aucune ligne de la 2139 ne porte, saisies sous le préfixe du
	 * formulaire. Elles restent vides le plus souvent sans que rien ne manque : une situation propre (avantages
	 * personnels, société de personnes, comptes courants d'associés), les imputations d'une plus-value à long terme,
	 * les déductions pour investissement et pour aléas de la section V, que plus aucun exercice ne constitue, et le
	 * suivi des déficits nés avant 2004 au cadre I de la 2151-bis. L'abattement des jeunes agriculteurs (XJ) tient à la
	 * situation de chaque exploitant, que la comptabilité ne montre pas : il se saisit pour une entreprise individuelle,
	 * et reprend les fiches des associés pour une société.
	 */
	const RESULT_ENTRIES = [
		'2143-WD', '2143-WE', '2143-WG', '2143-WI', '2143-WK', '2143-WL', '2143-WR',
		'2143-WU', '2143-WV', '2143-A2',
		'2143-XJ', '2143-XL', '2143-XM', '2143-XQ', '2143-XR',
		'2143-UL', '2143-UM',
		'2143-7D', '2143-7E', '2143-7F', '2143-7G', '2143-7H', '2143-7I', '2143-7J', '2143-7K', '2143-7L', '2143-7M',
		'2143-7P', '2143-7Q', '2143-7R', '2143-7S', '2143-7T', '2143-7U', '2143-7V', '2143-7W', '2143-7X', '2143-7Y',
	];

	/**
	 * Les totaux de la 2151, qui se saisissent manuellement comme FS et FT, et ce qu'ils additionnent. A5 est un
	 * « dont » de WZ, il ne s'ajoute pas. XB et XC s'en déduisent : un seul des deux se remplit.
	 */
	const RESULT_TOTALS = [
		'WP' => ['WA', 'WB', 'WD', 'WE', 'WF', 'WG', 'WI', 'WJ', 'WK', 'WL', 'WM', 'WN', 'WO'],
		'XA' => ['WQ', 'WR', 'WS', 'WT', 'WU', 'WV', 'A2', 'WX', 'WY', 'KB1', 'WZ'],
	];

	const RESULT_PROFIT = 'XB';
	const RESULT_LOSS = 'XC';

	/**
	 * L'abattement des jeunes agriculteurs, saisi pour une entreprise individuelle et repris des fiches des associés
	 * pour une société (Result2143Lib::compute()), puis la DEP de la section IV.
	 */
	const RESULT_YOUNG_FARMER = 'XJ';
	const RESULT_DEP = 'XP';

	/**
	 * Le détail de trois lignes du 2146 à la 2151-ter, chacun vers la ligne que son total reprend (2151-ter-SD, ZK, ZU
	 * et ZX) et vers la case de ses autres comptes. Chaque compte de la ligne va à la case dont le début de numéro est
	 * le plus long (DETAILS_ACCOUNTS_*), et ce qu'aucune ne prend aux autres comptes : le détail additionne toujours son
	 * total, et un compte ne compte que dans la ligne où le 2146 le range. Les carburants non stockés (60614) sont ainsi
	 * en ZT avec le 6061, que le 2146 range en GC.
	 */
	const DETAILS = [
		'ZK' => ['line' => 'FZ', 'others' => 'ZJ'],
		'ZU' => ['line' => 'GC', 'others' => 'ZT'],
		'ZX' => ['line' => 'GD', 'others' => 'ZW'],
	];

	/**
	 * Au plan agricole (titre 5 du PCG), les approvisionnements du 6011 détaillent les achats. ZH, les produits de défense
	 * des animaux, se rapproche par le sens des produits vétérinaires (60115) ; la reproduction animale (60116) et les
	 * animaux (60117) vont aux autres comptes. ZI ne prend que les combustibles (60221) : le 6022 est celui du plan
	 * général, « Fournitures consommables », que le titre 5 ne redéfinit pas, et le reste en va à ZJ. ZO prend les deux
	 * comptes du foncier, fermages (6131) et charges locatives (6141), taxe foncière refacturée par le bailleur comprise,
	 * qui est une charge locative et non un impôt de la structure. ZP prend le reste du 613 et du 614. ZV ne prend que
	 * les taxes foncières (63512) : les autres impôts directs du 6351 vont en ZW.
	 *
	 * Au plan général et au plan associatif, le 601 n'a pas de subdivision : rien n'y sépare les semences des engrais,
	 * ZD à ZH restent vides et ces achats vont en ZJ. Les huiles et lubrifiants, que ces plans rangent au 6022 sans
	 * subdivision, y vont aussi, par choix : seuls les combustibles ont un compte que ZI peut prendre. Les fermages y sont
	 * aux locations immobilières (6132).
	 */
	const DETAILS_ACCOUNTS_AGRICULTURAL_PLAN = [
		'ZK' => ['ZD' => ['60111'], 'ZE' => ['60112'], 'ZF' => ['60113'], 'ZG' => ['60114'], 'ZH' => ['60115'], 'ZI' => ['60221']],
		'ZU' => ['ZL' => ['611'], 'ZM' => ['6122'], 'ZN' => ['6125'], 'ZO' => ['6131', '6141'], 'ZP' => ['613', '614'], 'ZQ' => ['621'], 'ZR' => ['622'], 'ZS' => ['623']],
		'ZX' => ['ZV' => ['63512']],
	];

	const DETAILS_ACCOUNTS_GENERAL_PLAN = [
		'ZK' => ['ZD' => [], 'ZE' => [], 'ZF' => [], 'ZG' => [], 'ZH' => [], 'ZI' => ['60221']],
		'ZU' => ['ZL' => ['611'], 'ZM' => ['6122'], 'ZN' => ['6125'], 'ZO' => ['6132'], 'ZP' => ['613', '614'], 'ZQ' => ['621'], 'ZR' => ['622'], 'ZS' => ['623']],
		'ZX' => ['ZV' => ['63512']],
	];

	/**
	 * La TVA collectée de la 2151-ter, qui se lit sur les déclarations de TVA comme GA de la 2139.
	 */
	const DETAILS_COLLECTED_VAT = '2143-ZY';

	/**
	 * Les sommes à réintégrer et à déduire du cadre des travailleurs indépendants, et la case de la section B de la 2139
	 * qu'elles reprennent (2151-ter-SD, SA et SB).
	 */
	const DETAILS_SOCIAL = [
		'SA' => 'HM',
		'SB' => 'HN',
	];

	/**
	 * Le revenu brut social de la 2151-ter, que Result2143Lib::compute() calcule sur la 2151 (2142-NOT-SD, SC et SD).
	 */
	const DETAILS_SOCIAL_INCOME = ['SC', 'SD'];

	/**
	 * Les cases saisies de la 2151-ter : les engagements, la TVA déductible, puis les renseignements divers. L'effectif
	 * moyen se saisit avec sa décimale, comme HA de la 2139, le taux d'intérêt servi aux associés en pourcentage à deux
	 * décimales, enregistré en centièmes de point, le nombre d'associés sans unité, et les superficies en hectares et
	 * ares, enregistrées en ares.
	 */
	const DETAILS_ENTRIES = [
		'2143-ZA', '2143-ZB', '2143-ZC',
		'2143-ZZ', '2143-UP',
		'2143-UQ', '2143-UR', '2143-UR1', '2143-UR2', '2143-US', '2143-UY',
		'2143-UT', '2143-UU', '2143-UV', '2143-UW', '2143-UX',
	];

	const DETAILS_WORKFORCE = '2143-UR';

	/**
	 * Les apprentis et les handicapés de l'effectif moyen, facultatifs, qui se saisissent avec sa décimale. Le Cerfa ne
	 * leur donne pas de code : ils se rangent sous UR1 et UR2, que TaxReturnUi::getCode() affiche UR, comme GZ1 à GZ3.
	 */
	const DETAILS_WORKFORCE_PARTS = ['2143-UR1', '2143-UR2'];
	const DETAILS_WORKFORCES = [self::DETAILS_WORKFORCE, ...self::DETAILS_WORKFORCE_PARTS];
	const DETAILS_RATE = '2143-US';
	const DETAILS_COUNT = '2143-UY';
	const DETAILS_AREAS = ['2143-UT', '2143-UU', '2143-UV', '2143-UW', '2143-UX'];

	/**
	 * La superficie totale, puis sa répartition : faire-valoir direct, mise à disposition par un associé, fermage et
	 * métayage, comme HC et HB, HD, HE et HF de la 2139.
	 */
	const DETAILS_AREA_TOTAL = '2143-UT';
	const DETAILS_AREA_SPLIT = ['2143-UU', '2143-UV', '2143-UW', '2143-UX'];

	/**
	 * Les cases saisies que toute structure au réel renseigne : la masse salariale, l'effectif, la superficie, et sa
	 * répartition, dont une seule réponse suffit, mise à disposition par un associé à part (comme HB de la 2139, R114).
	 * Les autres restent vides sans que rien ne manque.
	 */
	const DETAILS_TO_FILL = ['2143-UQ', '2143-UR', '2143-UT'];
	const DETAILS_SPLIT = ['2143-UU', '2143-UW', '2143-UX'];

	/**
	 * Le 2143-SD, pages 1 et 2. Comme à la 2139, le formulaire ne code pas ses cases : chacune prend le nom de sa
	 * ligne sous le préfixe du formulaire. Le cadre A identifie, le cadre B récapitule depuis la 2151 (XB ou XC en
	 * ligne 1, XJ et XP en ligne 3, XM à XR en ligne 7), puis viennent la comptabilité et ses intervenants, le cadre D
	 * des frais généraux et le cadre E.
	 */
	const DECLARATION_NAME = '2143-name';
	const DECLARATION_ADDRESS = '2143-address';
	const DECLARATION_OLD_ADDRESS = '2143-oldAddress';
	const DECLARATION_SITE = '2143-site';
	const DECLARATION_ACTIVITY = '2143-activity';
	const DECLARATION_SIRET = '2143-siret';
	const DECLARATION_START = '2143-start';
	const DECLARATION_END = '2143-end';

	const DECLARATION_RESULT_PROFIT = '2143-1-1';
	const DECLARATION_RESULT_LOSS = '2143-1-2';
	const DECLARATION_INCOME_GROSS = '2143-2a';
	const DECLARATION_INCOME_COSTS = '2143-2b';
	const DECLARATION_INCOME_NET = '2143-2c';
	const DECLARATION_INCOME_TAXED = '2143-2d';
	const DECLARATION_YOUNG_FARMER = '2143-3e';
	const DECLARATION_DEP = '2143-3l';
	const DECLARATION_TOTAL_PROFIT = '2143-4-1';
	const DECLARATION_TOTAL_LOSS = '2143-4-2';
	const DECLARATION_PROFIT = '2143-5g';
	const DECLARATION_LOSS = '2143-5h';
	const DECLARATION_SHORT_GAIN = '2143-5m';
	const DECLARATION_SHORT_LOSS = '2143-5n';
	const DECLARATION_DEFICIT = '2143-6k';

	const DECLARATION_LONG_EXEMPT = '2143-7exempt';
	const DECLARATION_LONG_EXEMPT_151 = '2143-7exempt151';
	const DECLARATION_SHORT_EXEMPT = '2143-7short';
	const DECLARATION_SHORT_EXEMPT_151 = '2143-7short151';
	const DECLARATION_LONG_GAIN = '2143-7long';
	const DECLARATION_LONG_DEFERRED = '2143-7deferred';
	const DECLARATION_INDIVIDUAL_GAIN = '2143-7individual';
	const DECLARATION_PATENTS = '2143-7bis';
	const DECLARATION_OVERSEAS_GAIN = '2143-8gain';
	const DECLARATION_OVERSEAS_PROFIT = '2143-8profit';
	const DECLARATION_OVERSEAS_CREDIT = '2143-9';
	const DECLARATION_MARGINAL_RATE = '2143-10';

	const DECLARATION_COMPUTERIZED = '2143-computerized';
	const DECLARATION_SOFTWARE = '2143-software';
	const DECLARATION_ECF = '2143-ecf';

	const DECLARATION_CONTACTS = [
		'2143-provider', '2143-providerAddress', '2143-providerPhone', '2143-providerEmail',
		'2143-accountant', '2143-accountantAddress', '2143-accountantPhone', '2143-accountantEmail',
		'2143-adviser', '2143-adviserAddress', '2143-adviserPhone', '2143-adviserEmail',
	];

	const DECLARATION_MEMBER_NAME = '2143-memberName';
	const DECLARATION_MEMBER_FORM = '2143-memberForm';
	const DECLARATION_MEMBER_ADDRESS = '2143-memberAddress';

	/**
	 * Le cadre D reprend le cadre G de la 2139 sous ses codes : mêmes comptes, mêmes seuils et mêmes alertes
	 * (DeclarationLib::GENERAL_EXPENSES), et un exercice ne dépose qu'une liasse, qui seule lit ces saisies. Ce sont
	 * les seules cases de la 2143 sans le préfixe du formulaire.
	 */
	const SHARED = [DeclarationLib::GIFTS, DeclarationLib::RECEPTIONS];

	/**
	 * Chaque case avec sa nature et sa sorte, dans l'ordre du formulaire, sur la forme de DeclarationLib::CASES. La
	 * ligne 1, c, e, l, k et les montants de la ligne 7 que la 2151 porte se recopient. La case à 12,80 % se corrige :
	 * une plus-value imposée sur un autre exercice que celui de sa réalisation (assurance, expropriation) ne se lit pas
	 * dans la comptabilité (2142-NOT-SD).
	 */
	const DECLARATION = [
		self::DECLARATION_NAME => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::DECLARATION_ADDRESS => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::DECLARATION_OLD_ADDRESS => [ResultLib::COPIED, DeclarationLib::TEXT],
		self::DECLARATION_SITE => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::DECLARATION_ACTIVITY => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::DECLARATION_SIRET => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		self::DECLARATION_START => [ResultLib::PRECOMPUTED, DeclarationLib::DATE],
		self::DECLARATION_END => [ResultLib::PRECOMPUTED, DeclarationLib::DATE],
		self::DECLARATION_RESULT_PROFIT => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_RESULT_LOSS => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_INCOME_GROSS => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_INCOME_COSTS => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_INCOME_NET => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_INCOME_TAXED => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_YOUNG_FARMER => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_DEP => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_TOTAL_PROFIT => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_TOTAL_LOSS => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_PROFIT => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_LOSS => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_SHORT_GAIN => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_SHORT_LOSS => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_DEFICIT => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_LONG_EXEMPT => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_LONG_EXEMPT_151 => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_SHORT_EXEMPT => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_SHORT_EXEMPT_151 => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_LONG_GAIN => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_LONG_DEFERRED => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_INDIVIDUAL_GAIN => [ResultLib::COPIED, DeclarationLib::AMOUNT],
		self::DECLARATION_PATENTS => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_OVERSEAS_GAIN => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_OVERSEAS_PROFIT => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_OVERSEAS_CREDIT => [ResultLib::ENTRY, DeclarationLib::CHECK],
		self::DECLARATION_MARGINAL_RATE => [ResultLib::ENTRY, DeclarationLib::AMOUNT],
		self::DECLARATION_COMPUTERIZED => [ResultLib::PRECOMPUTED, DeclarationLib::YES_NO],
		self::DECLARATION_SOFTWARE => [ResultLib::PRECOMPUTED, DeclarationLib::TEXT],
		'2143-provider' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-providerAddress' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-providerPhone' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-providerEmail' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-accountant' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-accountantAddress' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-accountantPhone' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-accountantEmail' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-adviser' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-adviserAddress' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-adviserPhone' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		'2143-adviserEmail' => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::DECLARATION_ECF => [ResultLib::ENTRY, DeclarationLib::CHECK],
		DeclarationLib::GIFTS => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		DeclarationLib::RECEPTIONS => [ResultLib::PRECOMPUTED, DeclarationLib::AMOUNT],
		self::DECLARATION_MEMBER_NAME => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::DECLARATION_MEMBER_FORM => [ResultLib::ENTRY, DeclarationLib::TEXT],
		self::DECLARATION_MEMBER_ADDRESS => [ResultLib::ENTRY, DeclarationLib::TEXT],
	];

	/**
	 * Les cases saisies qui restent vides sans marque, pour les raisons de DeclarationLib::OPTIONAL : l'adresse de
	 * l'exploitation, les revenus mobiliers, les « dont » et les parts différées de la ligne 7, les lignes 7 bis à
	 * 10, les intervenants et le cadre E.
	 */
	const DECLARATION_OPTIONAL = [
		self::DECLARATION_SITE,
		self::DECLARATION_INCOME_GROSS, self::DECLARATION_INCOME_COSTS, self::DECLARATION_INCOME_TAXED,
		self::DECLARATION_LONG_EXEMPT_151, self::DECLARATION_SHORT_EXEMPT_151, self::DECLARATION_LONG_DEFERRED,
		self::DECLARATION_PATENTS, self::DECLARATION_OVERSEAS_GAIN, self::DECLARATION_OVERSEAS_PROFIT, self::DECLARATION_MARGINAL_RATE,
		...self::DECLARATION_CONTACTS,
		self::DECLARATION_MEMBER_NAME, self::DECLARATION_MEMBER_FORM, self::DECLARATION_MEMBER_ADDRESS,
	];

	/**
	 * Les totaux qui se corrigent et s'affichent en écart quand leur saisie ne vaut plus la somme de leurs lignes,
	 * comme DeclarationLib::TOTALS.
	 */
	const DECLARATION_TOTALS = [self::DECLARATION_TOTAL_PROFIT, self::DECLARATION_TOTAL_LOSS, self::DECLARATION_PROFIT, self::DECLARATION_LOSS];

	/**
	 * Les « dont » de la ligne 7 du 2143-SD, sous la case dont ils ne sont qu'une partie : le « dont art. 151 septies A »
	 * des plus-values à long terme exonérées, qui recopient A2, et le « dont art. 151 septies, 151 septies A et
	 * 238 quindecies » des plus-values à court terme exonérées, qui recopient la part exonérée de WZ.
	 */
	const DECLARATION_PARTS = [
		self::DECLARATION_LONG_EXEMPT_151 => self::DECLARATION_LONG_EXEMPT,
		self::DECLARATION_SHORT_EXEMPT_151 => self::DECLARATION_SHORT_EXEMPT,
	];

	/**
	 * Ce qui revient d'un exercice à l'autre, avec la case de la 2139 qui le porte quand l'exercice précédent l'a
	 * déposée (AssociateLib::copyFromPrevious()) : l'activité et les intervenants.
	 */
	const COPIED_CASES = [
		self::DECLARATION_ACTIVITY => DeclarationLib::ACTIVITY,
		'2143-provider' => DeclarationLib::PROVIDER,
		'2143-providerAddress' => DeclarationLib::PROVIDER_ADDRESS,
		'2143-providerPhone' => DeclarationLib::PROVIDER_PHONE,
		'2143-providerEmail' => DeclarationLib::PROVIDER_EMAIL,
		'2143-accountant' => DeclarationLib::ACCOUNTANT,
		'2143-accountantAddress' => DeclarationLib::ACCOUNTANT_ADDRESS,
		'2143-accountantPhone' => DeclarationLib::ACCOUNTANT_PHONE,
		'2143-accountantEmail' => DeclarationLib::ACCOUNTANT_EMAIL,
		'2143-adviser' => DeclarationLib::ADVISER,
		'2143-adviserAddress' => DeclarationLib::ADVISER_ADDRESS,
		'2143-adviserPhone' => DeclarationLib::ADVISER_PHONE,
		'2143-adviserEmail' => DeclarationLib::ADVISER_EMAIL,
	];

	public static function isDeclarationCase(string $code): bool {
		return array_key_exists($code, self::DECLARATION);
	}

	public static function getDeclarationNature(string $code): string {
		return self::DECLARATION[$code][0];
	}

	public static function getDeclarationKind(string $code): string {
		return self::DECLARATION[$code][1];
	}

	/**
	 * Les cases du 2143-SD qui se saisissent sous le préfixe du formulaire : toutes, sauf celles qui se recopient et
	 * celles du cadre D, que la 2139 déclare (SHARED).
	 */
	public static function getDeclarationEntered(): array {

		return array_values(array_diff(
			array_keys(array_filter(self::DECLARATION, fn(array $case) => $case[0] !== ResultLib::COPIED)),
			self::SHARED
		));

	}

	/**
	 * Toutes les cases que la 2143 fait saisir sous son préfixe, une seule liste pour son écran, pour le refus de
	 * l'écran de la 2139 et pour TaxReturnLib::getEntered(). Le cadre D n'y est pas : ses codes sont ceux de la 2139
	 * (SHARED), que l'écran de la 2143 admet en plus.
	 */
	public static function getEntered(): array {

		return array_values(array_unique(array_merge(
			self::TO_FILL,
			self::getResultEntered(),
			array_values(self::RESULT_PROVISIONS_NATURES),
			self::getDetailsEntered(),
			self::getDeclarationEntered()
		)));

	}

	/**
	 * Une case que l'écran de la 2143 laisse saisir : les siennes, et celles du cadre D sous leur code de la 2139.
	 */
	public static function acceptCase(string $code): bool {

		return (
			in_array($code, self::SHARED, TRUE) or
			in_array($code, self::getEntered(), TRUE)
		);

	}

	/**
	 * Les cases de la 2151 qui se saisissent, sous le préfixe du formulaire : celles de RESULT_ENTRIES, celles qui
	 * reprennent une case saisie ou pré-calculée de la section B, et les totaux.
	 */
	public static function getResultEntered(): array {

		return array_merge(
			self::RESULT_ENTRIES,
			self::withPrefix(array_keys(array_filter(self::RESULT, fn(string $source) => ResultLib::getNature($source) !== ResultLib::COPIED))),
			self::withPrefix(array_merge([self::RESULT_NOT_DEDUCTIBLE], self::getResultDepreciation(), array_keys(self::RESULT_TOTALS), [self::RESULT_PROFIT, self::RESULT_LOSS]))
		);

	}

	/**
	 * Les cases de la 2151-ter qui se saisissent, sous le préfixe du formulaire : les cases saisies, la TVA collectée
	 * et le cadre des travailleurs indépendants, qui se corrigent.
	 */
	public static function getDetailsEntered(): array {
		return array_merge(self::DETAILS_ENTRIES, self::getDetailsPrecomputed());
	}

	/**
	 * Les cases de la 2151-ter qui se calculent et se corrigent : leur saisie garde le calcul qu'elle remplace (R67).
	 */
	public static function getDetailsPrecomputed(): array {
		return array_merge([self::DETAILS_COLLECTED_VAT], self::withPrefix([...array_keys(self::DETAILS_SOCIAL), ...self::DETAILS_SOCIAL_INCOME]));
	}

	/**
	 * Les cases de la 2151 qui se calculent et se corrigent : leur saisie garde le calcul qu'elle remplace (R67).
	 */
	public static function getResultPrecomputed(): array {

		return self::withPrefix(array_merge(
			array_keys(array_filter(self::RESULT, fn(string $source) => ResultLib::getNature($source) === ResultLib::PRECOMPUTED)),
			[self::RESULT_NOT_DEDUCTIBLE, self::RESULT_YOUNG_FARMER],
			self::getResultDepreciation(),
			array_keys(self::RESULT_TOTALS),
			[self::RESULT_PROFIT, self::RESULT_LOSS]
		));

	}

	/**
	 * La dotation et la reprise de la ligne du cadre II qui porte la part non déductible des dépréciations.
	 */
	public static function getResultDepreciation(): array {
		return [self::RESULT_DEPRECIATION, self::RESULT_PROVISIONS[self::RESULT_DEPRECIATION]];
	}

	private static function withPrefix(array $codes): array {
		return array_map(fn(string $code) => '2143-'.$code, $codes);
	}

	/**
	 * L'EDI-TDFC de la 2143 et de ses annexes (dictionnaire des données 2026, fixture dictionnaire2143.tsv). L'imprimé est
	 * celui du dictionnaire, pas le feuillet de l'écran : HK à HZ partent sur la 2146 bis, le cadre C sur la 2143 VER. La
	 * désignation, l'adresse, le SIRET et l'exercice sont ceux du F-IDENTIF. L'ancienne adresse (BE) part découpée depuis
	 * l'adresse figée de l'exercice précédent (TaxReturnLib::getOldAddress()).
	 *
	 * Seule la photo qui garde la naissance des associés se lit, depuis le format 3 : l'EDI l'exige de tout associé
	 * personne physique (contrôle 049, vol. IV TDFC, l. 8596). Le format 4 n'ajoute que la minoration de la provision
	 * de l'article 73 A, qu'aucune case ne porte.
	 */
	const EDI_PHOTO_VERSIONS = [3, 4];

	const EDI_OLD_ADDRESS = '2143-oldAddressNad';
	const EDI_OLD_ADDRESS_KEY = ['2143', self::EDI_OLD_ADDRESS];
	const EDI_BIRTH_KEYS = ['2143VER', 'natural-associate', 'natural-birthDate', 'natural-birthPlace'];
	const EDI_GENERAL_EXPENSES_YEAR = '2143VER-generalExpensesYear';
	const EDI_MEMBER = '2143VER-member';

	const EDI_DEPRECIATION_LABEL = 'Part non déductible des dépréciations d\'immobilisations';

	/**
	 * Les cases du 2144 qui n'ont pas de colonne d'amortissement : leur net est leur brut. Le capital souscrit non appelé
	 * (AA), les charges constatées d'avance (CO) et les frais d'émission d'emprunt (IE, JF et JG), ce dernier sur le 481
	 * hors 4811, comme à l'écran.
	 */
	const EDI_NET_AS_GROSS = ['AA', 'CO', 'IE'];

	/**
	 * Les lignes du cadre II de la 2151 bis que le dictionnaire répète, par famille de provisions (« pour risques »,
	 * « pour dépréciation », autres), avec leur dotation et leur reprise. Une ligne en blanc du Cerfa y part avec la
	 * nature saisie.
	 */
	const EDI_RESULT_PROVISIONS = [
		'risk' => ['7F', '7H', '7J'],
		'depreciation' => ['7N', '7P'],
		'charge' => ['7R', '7T', '7V', '7X'],
	];

	const EDI_CODES = [
		'2143' => [
			self::EDI_OLD_ADDRESS => ['BE', 'NAD', 12385],
			self::DECLARATION_ACTIVITY => ['AM', 'FTX', 12378, 1],
			self::DECLARATION_RESULT_PROFIT => ['CA', 'MOA', 12391],
			self::DECLARATION_RESULT_LOSS => ['CB', 'MOA', 12392],
			self::DECLARATION_INCOME_GROSS => ['CC', 'MOA', 12393],
			self::DECLARATION_INCOME_COSTS => ['CD', 'MOA', 12394],
			self::DECLARATION_INCOME_NET => ['CE', 'MOA', 12395],
			self::DECLARATION_INCOME_TAXED => ['CF', 'MOA', 12396],
			self::DECLARATION_YOUNG_FARMER => ['LN', 'MOA', 12437],
			self::DECLARATION_DEP => ['AC', 'MOA', 12444],
			self::DECLARATION_TOTAL_PROFIT => ['CK', 'MOA', 12397],
			self::DECLARATION_TOTAL_LOSS => ['CL', 'MOA', 12398],
			self::DECLARATION_PROFIT => ['LC', 'MOA', 12433],
			self::DECLARATION_LOSS => ['LD', 'MOA', 12434],
			self::DECLARATION_SHORT_GAIN => ['AA', 'MOA', 12370],
			self::DECLARATION_SHORT_LOSS => ['AB', 'MOA', 12371],
			self::DECLARATION_DEFICIT => ['CN', 'MOA', 12399],
			self::DECLARATION_LONG_EXEMPT => ['LP', 'MOA', 12438],
			self::DECLARATION_LONG_EXEMPT_151 => ['AK', 'MOA', 12462],
			self::DECLARATION_SHORT_EXEMPT => ['AQ', 'MOA', 12446],
			self::DECLARATION_SHORT_EXEMPT_151 => ['AP', 'MOA', 12447],
			self::DECLARATION_LONG_DEFERRED => ['KF', 'MOA', 12432],
			self::DECLARATION_LONG_GAIN => ['CP', 'MOA', 12400],
			self::DECLARATION_INDIVIDUAL_GAIN => ['CQ', 'MOA', 12401],
			self::DECLARATION_PATENTS => ['AR', 'MOA', 12450],
			self::DECLARATION_OVERSEAS_GAIN => ['MB', 'MOA', 12439],
			self::DECLARATION_OVERSEAS_PROFIT => ['MC', 'MOA', 12440],
			self::DECLARATION_OVERSEAS_CREDIT => ['MF', 'CCI', 12443, 'TBX'],
			self::DECLARATION_MARGINAL_RATE => ['AJ', 'MOA', 12448],
			self::DECLARATION_COMPUTERIZED => ['AD', 'CCI', 12445, 'TON'],
			self::DECLARATION_SOFTWARE => ['AE', 'FTX', 12449, 1],
			self::DECLARATION_ECF => ['AF', 'CCI', 12451, 'TBX'],
		],
		'2143VER' => [
			DeclarationLib::GIFTS => ['LA', 'MOA', 19358],
			DeclarationLib::RECEPTIONS => ['LB', 'MOA', 19359],
			self::EDI_GENERAL_EXPENSES_YEAR => ['LK', 'DTM', 19369, '602'],
			self::EDI_MEMBER => ['LC', 'NAD', 19360],
			'legal-associate' => ['AA', 'NAD', 19344],
			'legal-result' => ['AJ', 'MOA', 19354],
			'legal-income' => ['AK', 'MOA', 19355],
			'legal-credit' => ['AL', 'MOA', 19356],
			'legal-longGain' => ['AM', 'MOA', 19357],
			'natural-associate' => ['AW', 'NAD', 19371],
			'natural-birthDate' => ['AU', 'DTM', 19382, '102'],
			'natural-birthPlace' => ['AV', 'NAD', 19383, 'birth'],
			'natural-result' => ['AD', 'MOA', 19386],
			'natural-income' => ['AE', 'MOA', 19387],
			'natural-credit' => ['AF', 'MOA', 19388],
			'natural-longGain' => ['AG', 'MOA', 19389],
			'natural-manager' => ['AX', 'CCI', 19390, 'TBX'],
		],
		'2144' => [
			'AA' => ['AA', 'MOA', 12464],
			'AB' => ['AB', 'MOA', 12465],
			'AC' => ['AC', 'MOA', 12466],
			'AD' => ['AD', 'MOA', 12467],
			'AE' => ['AE', 'MOA', 12468],
			'AF' => ['AF', 'MOA', 12469],
			'AG' => ['AG', 'MOA', 12470],
			'AH' => ['AH', 'MOA', 12471],
			'AI' => ['AI', 'MOA', 12472],
			'AJ' => ['AJ', 'MOA', 12473],
			'AK' => ['AK', 'MOA', 12474],
			'AL' => ['AL', 'MOA', 12475],
			'AM' => ['AM', 'MOA', 12476],
			'AN' => ['AN', 'MOA', 12477],
			'AO' => ['AO', 'MOA', 12478],
			'AP' => ['AP', 'MOA', 12479],
			'AQ' => ['AQ', 'MOA', 12480],
			'AR' => ['AR', 'MOA', 12481],
			'AS' => ['AS', 'MOA', 12482],
			'AT' => ['AT', 'MOA', 12483],
			'AU' => ['AU', 'MOA', 12484],
			'AV' => ['AV', 'MOA', 12485],
			'AW' => ['AW', 'MOA', 12486],
			'AX' => ['AX', 'MOA', 12487],
			'AY' => ['AY', 'MOA', 12488],
			'AZ' => ['AZ', 'MOA', 12489],
			'BA' => ['BA', 'MOA', 12490],
			'BB' => ['BB', 'MOA', 12491],
			'BC' => ['BC', 'MOA', 12492],
			'BD' => ['BD', 'MOA', 12493],
			'BE' => ['BE', 'MOA', 12494],
			'BF' => ['BF', 'MOA', 12495],
			'BG' => ['BG', 'MOA', 12496],
			'BH' => ['BH', 'MOA', 12497],
			'BI' => ['BI', 'MOA', 12498],
			'BJ' => ['BJ', 'MOA', 12499],
			'BK' => ['BK', 'MOA', 12500],
			'BL' => ['BL', 'MOA', 12501],
			'BM' => ['BM', 'MOA', 12502],
			'BN' => ['BN', 'MOA', 12503],
			'BO' => ['BO', 'MOA', 12504],
			'BP' => ['BP', 'MOA', 12505],
			'BQ' => ['BQ', 'MOA', 12506],
			'BR' => ['BR', 'MOA', 12507],
			'BS' => ['BS', 'MOA', 12508],
			'BT' => ['BT', 'MOA', 12509],
			'BU' => ['BU', 'MOA', 12510],
			'BV' => ['BV', 'MOA', 12511],
			'BW' => ['BW', 'MOA', 12512],
			'BX' => ['BX', 'MOA', 12513],
			'BY' => ['BY', 'MOA', 12514],
			'BZ' => ['BZ', 'MOA', 12515],
			'CA' => ['CA', 'MOA', 12516],
			'CB' => ['CB', 'MOA', 12517],
			'CC' => ['CC', 'MOA', 12518],
			'CD' => ['CD', 'MOA', 12519],
			'CE' => ['CE', 'MOA', 12520],
			'CF' => ['CF', 'MOA', 12521],
			'CG' => ['CG', 'MOA', 12522],
			'CH' => ['CH', 'MOA', 12523],
			'CI' => ['CI', 'MOA', 12524],
			'CJ' => ['CJ', 'MOA', 12525],
			'CK' => ['CK', 'MOA', 12526],
			'CL' => ['CL', 'MOA', 12527],
			'CM' => ['CM', 'MOA', 12528],
			'CO' => ['CO', 'MOA', 12529],
			'CP' => ['CP', 'MOA', 12530],
			'CQ' => ['CQ', 'MOA', 12531],
			'CR' => ['CR', 'MOA', 12532],
			'IA' => ['JD', 'MOA', 12572],
			'AA/net' => ['EE', 'MOA', 12534],
			'AB/net' => ['EF', 'MOA', 12535],
			'AD/net' => ['EG', 'MOA', 12536],
			'AF/net' => ['EH', 'MOA', 12537],
			'AH/net' => ['EJ', 'MOA', 12538],
			'AJ/net' => ['EK', 'MOA', 12539],
			'AL/net' => ['EL', 'MOA', 12540],
			'AN/net' => ['EM', 'MOA', 12541],
			'AP/net' => ['EN', 'MOA', 12542],
			'AR/net' => ['EP', 'MOA', 12543],
			'AT/net' => ['EQ', 'MOA', 12544],
			'AV/net' => ['ER', 'MOA', 12545],
			'AX/net' => ['ES', 'MOA', 12546],
			'AZ/net' => ['ET', 'MOA', 12547],
			'BB/net' => ['EU', 'MOA', 12548],
			'BD/net' => ['EV', 'MOA', 12549],
			'BF/net' => ['EW', 'MOA', 12550],
			'BH/net' => ['EX', 'MOA', 12551],
			'BJ/net' => ['EY', 'MOA', 12552],
			'BL/net' => ['EZ', 'MOA', 12553],
			'BN/net' => ['FA', 'MOA', 12554],
			'BP/net' => ['FB', 'MOA', 12555],
			'BR/net' => ['FC', 'MOA', 12556],
			'BT/net' => ['FD', 'MOA', 12557],
			'BV/net' => ['FE', 'MOA', 12558],
			'BX/net' => ['FF', 'MOA', 12559],
			'BZ/net' => ['FG', 'MOA', 12560],
			'CB/net' => ['FH', 'MOA', 12561],
			'CD/net' => ['FJ', 'MOA', 12562],
			'CF/net' => ['FK', 'MOA', 12563],
			'CH/net' => ['FL', 'MOA', 12564],
			'CJ/net' => ['FM', 'MOA', 12565],
			'CL/net' => ['FN', 'MOA', 12566],
			'CO/net' => ['FQ', 'MOA', 12567],
			'CP/net' => ['FR', 'MOA', 12568],
			'IE' => ['JF', 'MOA', 12574],
			'IE/net' => ['JG', 'MOA', 12575],
		],
		'2145' => [
			'DA' => ['DA', 'MOA', 12577],
			'DB' => ['DB', 'MOA', 12578],
			'DC' => ['DC', 'MOA', 12579],
			'DE' => ['DE', 'MOA', 12580],
			'DF' => ['DF', 'MOA', 12581],
			'DG' => ['DG', 'MOA', 12582],
			'DH' => ['DH', 'MOA', 12583],
			'DI' => ['DI', 'MOA', 12584],
			'DJ' => ['DJ', 'MOA', 12585],
			'DK' => ['DK', 'MOA', 12586],
			'DL' => ['DL', 'MOA', 12587],
			'DM' => ['DM', 'MOA', 12588],
			'DN' => ['DN', 'MOA', 12589],
			'DO' => ['DO', 'MOA', 12590],
			'DP' => ['DP', 'MOA', 12591],
			'DQ' => ['DQ', 'MOA', 12592],
			'DR' => ['DR', 'MOA', 12593],
			'DS' => ['DS', 'MOA', 12594],
			'DT' => ['DT', 'MOA', 12595],
			'DU' => ['DU', 'MOA', 12596],
			'DV' => ['DV', 'MOA', 12597],
			'DW' => ['DW', 'MOA', 12598],
			'DX' => ['DX', 'MOA', 12599],
			'DY' => ['DY', 'MOA', 12600],
			'DZ' => ['DZ', 'MOA', 12601],
			'EA' => ['EA', 'MOA', 12602],
			'EB' => ['EB', 'MOA', 12603],
			'EC' => ['EC', 'MOA', 12604],
			'ED' => ['ED', 'MOA', 12605],
			'EE' => ['EE', 'MOA', 12606],
		],
		'2146' => [
			'FA' => ['FA', 'MOA', 12611],
			'2143-FB' => ['FB', 'MOA', 12612],
			'FC' => ['FC', 'MOA', 12613],
			'FD' => ['FD', 'MOA', 12614],
			'2143-FE' => ['FE', 'MOA', 12615],
			'FF' => ['FF', 'MOA', 12616],
			'FG' => ['FG', 'MOA', 12617],
			'2143-FH' => ['FH', 'MOA', 12618],
			'FI' => ['FI', 'MOA', 12619],
			'FJ' => ['FJ', 'MOA', 12620],
			'2143-FK' => ['FK', 'MOA', 12621],
			'FL' => ['FL', 'MOA', 12622],
			'FM' => ['FM', 'MOA', 12623],
			'2143-FN' => ['FN', 'MOA', 12624],
			'FO' => ['FO', 'MOA', 12625],
			'FP' => ['FP', 'MOA', 12626],
			'FQ' => ['FQ', 'MOA', 12627],
			'FR' => ['FR', 'MOA', 12628],
			'FS' => ['FS', 'MOA', 12629],
			'FT' => ['FT', 'MOA', 12630],
			'FU' => ['FU', 'MOA', 12631],
			'FV' => ['FV', 'MOA', 12632],
			'FW' => ['FW', 'MOA', 12633],
			'FX' => ['FX', 'MOA', 12634],
			'FY' => ['FY', 'MOA', 12635],
			'FZ' => ['FZ', 'MOA', 12636],
			'GA' => ['GA', 'MOA', 12637],
			'GB' => ['GB', 'MOA', 12638],
			'GC' => ['GC', 'MOA', 12639],
			'GD' => ['GD', 'MOA', 12640],
			'GE' => ['GE', 'MOA', 12641],
			'GF' => ['GF', 'MOA', 12642],
			self::OTHER_SOCIAL_CHARGES => ['GG', 'MOA', 12643],
			'GH' => ['GH', 'MOA', 12644],
			'GI' => ['GI', 'MOA', 12645],
			'GJ' => ['GJ', 'MOA', 12646],
			'GK' => ['GK', 'MOA', 12647],
			'GL' => ['GL', 'MOA', 12648],
			'GM' => ['GM', 'MOA', 12649],
			'GN' => ['GN', 'MOA', 12650],
			'GO' => ['GO', 'MOA', 12651],
			'GP' => ['GP', 'MOA', 12652],
			'GQ' => ['GQ', 'MOA', 12653],
			'GR' => ['GR', 'MOA', 12654],
			'GS' => ['GS', 'MOA', 12655],
			'GT' => ['GT', 'MOA', 12656],
			'GU' => ['GU', 'MOA', 12657],
			'GV' => ['GV', 'MOA', 12658],
			'GW' => ['GW', 'MOA', 12659],
			'GX' => ['GX', 'MOA', 12660],
			'GY' => ['GY', 'MOA', 12661],
			'GZ' => ['GZ', 'MOA', 12662],
			'2143-GZ1' => ['AV', 'MOA', 12664],
			'2143-GZ2' => ['AW', 'MOA', 12665],
			'2143-GZ3' => ['AX', 'MOA', 12666],
			'2143-GG' => ['AA', 'MOA', 12667],
		],
		'2146BIS' => [
			'HE' => ['HE', 'MOA', 19395],
			'HJ' => ['HJ', 'MOA', 19400],
			'HK' => ['HK', 'MOA', 19401],
			'HL' => ['HL', 'MOA', 19402],
			'HM' => ['HM', 'MOA', 19403],
			'HN' => ['HN', 'MOA', 19404],
			'HO' => ['HO', 'MOA', 19405],
			'HP' => ['HP', 'MOA', 19406],
			'HQ' => ['HQ', 'MOA', 19407],
			'HR' => ['HR', 'MOA', 19408],
			'HS' => ['HS', 'MOA', 19409],
			'2143-HT' => ['HT', 'MOA', 19410],
			'2143-HU' => ['HU', 'MOA', 19411],
			'HV' => ['HV', 'MOA', 19412],
			'HW' => ['HW', 'MOA', 19413],
			'2143-HX' => ['HX', 'MOA', 19414],
			'HY' => ['HY', 'MOA', 19415],
			'HZ' => ['HZ', 'MOA', 19416],
			'previous-label' => ['LG', 'FTX', 19418, 1],
			'previous-charge' => ['MG', 'MOA', 19420],
			'previous-product' => ['NG', 'MOA', 19422],
		],
		'2147' => [
			'KA' => ['KA', 'MOA', 12687],
			'KB' => ['KB', 'MOA', 12688],
			'KC' => ['KC', 'MOA', 12689],
			'MC' => ['MC', 'MOA', 12741],
			'MD' => ['MD', 'MOA', 12742],
			'2143-VMC' => ['AA', 'MOA', 12668],
			'KD' => ['KD', 'MOA', 12690],
			'KE' => ['KE', 'MOA', 12691],
			'KF' => ['KF', 'MOA', 12692],
			'MF' => ['MF', 'MOA', 12744],
			'MG' => ['MG', 'MOA', 12745],
			'2143-VMF' => ['AB', 'MOA', 12669],
			'KG' => ['KG', 'MOA', 12693],
			'KH' => ['KH', 'MOA', 12694],
			'KI' => ['KI', 'MOA', 12695],
			'MI' => ['MI', 'MOA', 12747],
			'MJ' => ['MJ', 'MOA', 12748],
			'2143-VMI' => ['AC', 'MOA', 12670],
			'KJ' => ['KJ', 'MOA', 12696],
			'KK' => ['KK', 'MOA', 12697],
			'KL' => ['KL', 'MOA', 12698],
			'ML' => ['ML', 'MOA', 12750],
			'MN' => ['MN', 'MOA', 12751],
			'2143-VML' => ['AD', 'MOA', 12671],
			'KM' => ['KM', 'MOA', 12699],
			'KN' => ['KN', 'MOA', 12700],
			'KO' => ['KO', 'MOA', 12701],
			'MP' => ['MP', 'MOA', 12753],
			'MQ' => ['MQ', 'MOA', 12754],
			'2143-VMP' => ['AE', 'MOA', 12672],
			'KP' => ['KP', 'MOA', 12702],
			'KQ' => ['KQ', 'MOA', 12703],
			'KR' => ['KR', 'MOA', 12704],
			'MS' => ['MS', 'MOA', 12756],
			'MT' => ['MT', 'MOA', 12757],
			'2143-VMS' => ['AF', 'MOA', 12673],
			'KS' => ['KS', 'MOA', 12705],
			'KT' => ['KT', 'MOA', 12706],
			'KU' => ['KU', 'MOA', 12707],
			'MV' => ['MV', 'MOA', 12759],
			'MW' => ['MW', 'MOA', 12760],
			'2143-VMV' => ['AG', 'MOA', 12674],
			'KV' => ['KV', 'MOA', 12708],
			'KW' => ['KW', 'MOA', 12709],
			'KX' => ['KX', 'MOA', 12710],
			'MY' => ['MY', 'MOA', 12762],
			'MZ' => ['MZ', 'MOA', 12763],
			'2143-VMY' => ['AH', 'MOA', 12675],
			'KY' => ['KY', 'MOA', 12711],
			'KZ' => ['KZ', 'MOA', 12712],
			'LA' => ['LA', 'MOA', 12713],
			'NB' => ['NB', 'MOA', 12765],
			'NC' => ['NC', 'MOA', 12766],
			'2143-VNB' => ['AJ', 'MOA', 12676],
			'LB' => ['LB', 'MOA', 12714],
			'LC' => ['LC', 'MOA', 12715],
			'LD' => ['LD', 'MOA', 12716],
			'NE' => ['NE', 'MOA', 12768],
			'NF' => ['NF', 'MOA', 12769],
			'2143-VNE' => ['AK', 'MOA', 12677],
			'LE' => ['LE', 'MOA', 12717],
			'LF' => ['LF', 'MOA', 12718],
			'LG' => ['LG', 'MOA', 12719],
			'NH' => ['NH', 'MOA', 12771],
			'NI' => ['NI', 'MOA', 12772],
			'2143-VNH' => ['AL', 'MOA', 12678],
			'LH' => ['LH', 'MOA', 12720],
			'LI' => ['LI', 'MOA', 12721],
			'LJ' => ['LJ', 'MOA', 12722],
			'NK' => ['NK', 'MOA', 12774],
			'NL' => ['NL', 'MOA', 12775],
			'2143-VNK' => ['AM', 'MOA', 12679],
			'LK' => ['LK', 'MOA', 12723],
			'LL' => ['LL', 'MOA', 12724],
			'LM' => ['LM', 'MOA', 12725],
			'NO' => ['NO', 'MOA', 12777],
			'NP' => ['NP', 'MOA', 12778],
			'2143-VNO' => ['AN', 'MOA', 12680],
			'LN' => ['LN', 'MOA', 12726],
			'LO' => ['LO', 'MOA', 12727],
			'LP' => ['LP', 'MOA', 12728],
			'NR' => ['NR', 'MOA', 12780],
			'NS' => ['NS', 'MOA', 12781],
			'2143-VNR' => ['AP', 'MOA', 12681],
			'LT' => ['LT', 'MOA', 12732],
			'LU' => ['LU', 'MOA', 12733],
			'LV' => ['LV', 'MOA', 12734],
			'NX' => ['NX', 'MOA', 12786],
			'NY' => ['NY', 'MOA', 12787],
			'2143-VNX' => ['AR', 'MOA', 12683],
			'LW' => ['LW', 'MOA', 12735],
			'LX' => ['LX', 'MOA', 12736],
			'LY' => ['LY', 'MOA', 12737],
			'OA' => ['OA', 'MOA', 12789],
			'OB' => ['OB', 'MOA', 12790],
			'2143-VOA' => ['AS', 'MOA', 12684],
			'LZ' => ['LZ', 'MOA', 12738],
			'MA' => ['MA', 'MOA', 12739],
			'MB' => ['MB', 'MOA', 12740],
			'OD' => ['OD', 'MOA', 12792],
			'OE' => ['OE', 'MOA', 12793],
			'2143-VOD' => ['AT', 'MOA', 12685],
			'LQ' => ['LQ', 'MOA', 12729],
			'LR' => ['LR', 'MOA', 12730],
			'LS' => ['LS', 'MOA', 12731],
			'NU' => ['NU', 'MOA', 12783],
			'NV' => ['NV', 'MOA', 12784],
			'OG' => ['OG', 'MOA', 12795],
			'OH' => ['OH', 'MOA', 12796],
			'OJ' => ['OJ', 'MOA', 12797],
			'OK' => ['OK', 'MOA', 12798],
			'OL' => ['OL', 'MOA', 12799],
			'transfers/tangible' => ['AQ', 'MOA', 12682],
			'transfers/total' => ['AU', 'MOA', 12686],
		],
		'2148' => [
			'PA' => ['PA', 'MOA', 12896],
			'PB' => ['PB', 'MOA', 12897],
			'PC' => ['PC', 'MOA', 12898],
			'PD' => ['PD', 'MOA', 12899],
			'RA' => ['AC', 'MOA', 12945],
			'RB' => ['AD', 'MOA', 12946],
			'RC' => ['AE', 'MOA', 12947],
			'RD' => ['AF', 'MOA', 12948],
			'8A' => ['AG', 'MOA', 12949],
			'8B' => ['AH', 'MOA', 12950],
			'8C' => ['AJ', 'MOA', 12951],
			'8D' => ['AK', 'MOA', 12952],
			'PE' => ['PE', 'MOA', 12900],
			'PF' => ['PF', 'MOA', 12901],
			'PG' => ['PG', 'MOA', 12902],
			'PH' => ['PH', 'MOA', 12903],
			'PI' => ['PI', 'MOA', 12904],
			'PJ' => ['PJ', 'MOA', 12905],
			'PK' => ['PK', 'MOA', 12906],
			'PL' => ['PL', 'MOA', 12907],
			'PM' => ['PM', 'MOA', 12908],
			'PN' => ['PN', 'MOA', 12909],
			'PO' => ['PO', 'MOA', 12910],
			'PQ' => ['PQ', 'MOA', 12911],
			'PR' => ['PR', 'MOA', 12912],
			'PS' => ['PS', 'MOA', 12913],
			'PT' => ['PT', 'MOA', 12914],
			'PU' => ['PU', 'MOA', 12915],
			'PV' => ['PV', 'MOA', 12916],
			'PW' => ['PW', 'MOA', 12917],
			'PX' => ['PX', 'MOA', 12918],
			'PY' => ['PY', 'MOA', 12919],
			'PZ' => ['PZ', 'MOA', 12920],
			'QA' => ['QA', 'MOA', 12921],
			'QB' => ['QB', 'MOA', 12922],
			'QC' => ['QC', 'MOA', 12923],
			'QD' => ['QD', 'MOA', 12924],
			'QE' => ['QE', 'MOA', 12925],
			'QF' => ['QF', 'MOA', 12926],
			'QG' => ['QG', 'MOA', 12927],
			'QH' => ['QH', 'MOA', 12928],
			'QI' => ['QI', 'MOA', 12929],
			'QJ' => ['QJ', 'MOA', 12930],
			'QK' => ['QK', 'MOA', 12931],
			'QL' => ['QL', 'MOA', 12932],
			'QM' => ['QM', 'MOA', 12933],
			'QN' => ['QN', 'MOA', 12934],
			'QO' => ['QO', 'MOA', 12935],
			'QP' => ['QP', 'MOA', 12936],
			'QR' => ['QR', 'MOA', 12937],
			'QS' => ['QS', 'MOA', 12938],
			'QT' => ['QT', 'MOA', 12939],
			'UA' => ['UA', 'MOA', 12940],
			'UB' => ['UB', 'MOA', 12941],
			'UC' => ['UC', 'MOA', 12942],
			'UD' => ['UD', 'MOA', 12943],
			'CS' => ['BA', 'MOA', 12802],
			'CT' => ['CA', 'MOA', 12822],
			'CU' => ['DA', 'MOA', 12834],
			'CV' => ['EA', 'MOA', 12846],
			'CW' => ['FA', 'MOA', 12859],
			'CX' => ['GA', 'MOA', 12871],
			'CY' => ['HA', 'MOA', 12883],
			'CZ' => ['BB', 'MOA', 12803],
			'2148-CI' => ['CB', 'MOA', 12823],
			'C2' => ['DB', 'MOA', 12835],
			'C3' => ['EB', 'MOA', 12847],
			'C4' => ['FB', 'MOA', 12860],
			'C5' => ['GB', 'MOA', 12872],
			'C6' => ['HB', 'MOA', 12884],
			'C7' => ['BC', 'MOA', 12804],
			'C8' => ['CC', 'MOA', 12824],
			'C9' => ['DC', 'MOA', 12836],
			'D1' => ['EC', 'MOA', 12848],
			'D2' => ['FC', 'MOA', 12861],
			'D3' => ['GC', 'MOA', 12873],
			'D4' => ['HC', 'MOA', 12885],
			'D5' => ['BD', 'MOA', 12805],
			'D6' => ['CD', 'MOA', 12825],
			'D7' => ['DD', 'MOA', 12837],
			'D8' => ['ED', 'MOA', 12849],
			'D9' => ['FD', 'MOA', 12862],
			'EF' => ['GD', 'MOA', 12874],
			'EG' => ['HD', 'MOA', 12886],
			'EH' => ['BE', 'MOA', 12806],
			'EI' => ['CE', 'MOA', 12826],
			'EJ' => ['DE', 'MOA', 12838],
			'EK' => ['EE', 'MOA', 12850],
			'EL' => ['FE', 'MOA', 12863],
			'EM' => ['GE', 'MOA', 12875],
			'EN' => ['HE', 'MOA', 12887],
			'EO' => ['BF', 'MOA', 12807],
			'EP' => ['CF', 'MOA', 12827],
			'EQ' => ['DF', 'MOA', 12839],
			'ER' => ['EF', 'MOA', 12851],
			'ES' => ['FF', 'MOA', 12864],
			'ET' => ['GF', 'MOA', 12876],
			'EU' => ['HF', 'MOA', 12888],
			'EV' => ['BG', 'MOA', 12808],
			'EW' => ['CG', 'MOA', 12828],
			'EX' => ['DG', 'MOA', 12840],
			'EY' => ['EG', 'MOA', 12852],
			'EZ' => ['FG', 'MOA', 12865],
			'E1' => ['GG', 'MOA', 12877],
			'E2' => ['HG', 'MOA', 12889],
			'E3' => ['BH', 'MOA', 12809],
			'E4' => ['CH', 'MOA', 12829],
			'E5' => ['DH', 'MOA', 12841],
			'E6' => ['EH', 'MOA', 12853],
			'E7' => ['FH', 'MOA', 12866],
			'E8' => ['GH', 'MOA', 12878],
			'E9' => ['HH', 'MOA', 12890],
			'F1' => ['BJ', 'MOA', 12810],
			'F2' => ['CJ', 'MOA', 12830],
			'F3' => ['DJ', 'MOA', 12842],
			'F4' => ['EJ', 'MOA', 12854],
			'F5' => ['FJ', 'MOA', 12867],
			'F6' => ['GJ', 'MOA', 12879],
			'F7' => ['HJ', 'MOA', 12891],
			'F8' => ['BK', 'MOA', 12811],
			'F9' => ['CK', 'MOA', 12831],
			'G1' => ['DK', 'MOA', 12843],
			'G2' => ['EK', 'MOA', 12855],
			'G3' => ['FK', 'MOA', 12868],
			'G4' => ['GK', 'MOA', 12880],
			'G6' => ['HK', 'MOA', 12892],
			'2148-G6' => ['BL', 'MOA', 12812],
			'G7' => ['CL', 'MOA', 12832],
			'G8' => ['DL', 'MOA', 12844],
			'G9' => ['EL', 'MOA', 12856],
			'H1' => ['FL', 'MOA', 12869],
			'H2' => ['GL', 'MOA', 12881],
			'H3' => ['HL', 'MOA', 12893],
			'JD' => ['BM', 'MOA', 12813],
			'JE' => ['CM', 'MOA', 12833],
			'JF' => ['DM', 'MOA', 12845],
			'JG' => ['EM', 'MOA', 12857],
			'JH' => ['FM', 'MOA', 12870],
			'JI' => ['GM', 'MOA', 12882],
			'JJ' => ['HM', 'MOA', 12894],
			'RS' => ['AL', 'MOA', 12953],
			'RT' => ['AM', 'MOA', 12954],
			'RU' => ['AN', 'MOA', 12955],
			'RV' => ['AP', 'MOA', 12956],
			'RW' => ['AQ', 'MOA', 12957],
			'RX' => ['AR', 'MOA', 12958],
			'RY' => ['AS', 'MOA', 12959],
			'8E' => ['AT', 'MOA', 12960],
			'8F' => ['AU', 'MOA', 12961],
			'8G' => ['AV', 'MOA', 12962],
			'8H' => ['AW', 'MOA', 12963],
			'8I' => ['AX', 'MOA', 12964],
			'8J' => ['AY', 'MOA', 12965],
			'8K' => ['AZ', 'MOA', 12966],
			'JA' => ['BV', 'MOA', 12821],
			'JB' => ['EV', 'MOA', 12858],
			'JC' => ['HV', 'MOA', 12895],
			'JK' => ['BN', 'MOA', 12814],
			'JL' => ['BP', 'MOA', 12815],
			'JM' => ['BQ', 'MOA', 12816],
			'A3' => ['BT', 'MOA', 12819],
			'A4' => ['BU', 'MOA', 12820],
		],
		'2149' => [
			'2A' => ['AA', 'MOA', 12967],
			'TA' => ['TA', 'MOA', 13068],
			'TB' => ['TB', 'MOA', 13069],
			'TC' => ['TC', 'MOA', 13070],
			'2C' => ['AC', 'MOA', 12968],
			'TG' => ['TG', 'MOA', 13071],
			'TH' => ['TH', 'MOA', 13072],
			'TI' => ['TI', 'MOA', 13073],
			'5H' => ['DL', 'MOA', 13090],
			'5I' => ['DM', 'MOA', 13091],
			'5J' => ['DN', 'MOA', 13092],
			'5K' => ['DP', 'MOA', 13093],
			'2D' => ['AD', 'MOA', 12969],
			'TJ' => ['TJ', 'MOA', 13074],
			'TK' => ['TK', 'MOA', 13075],
			'TL' => ['TL', 'MOA', 13076],
			'2E' => ['AE', 'MOA', 12970],
			'TM' => ['TM', 'MOA', 13077],
			'TN' => ['TN', 'MOA', 13078],
			'TO' => ['TO', 'MOA', 13079],
			'2F' => ['AF', 'MOA', 12971],
			'2G' => ['BB', 'MOA', 12990],
			'2H' => ['BX', 'MOA', 13009],
			'2I' => ['CT', 'MOA', 13028],
			'2J' => ['AG', 'MOA', 12972],
			'2K' => ['BC', 'MOA', 12991],
			'2L' => ['BY', 'MOA', 13010],
			'2M' => ['CU', 'MOA', 13029],
			'2N' => ['AH', 'MOA', 12973],
			'2P' => ['BD', 'MOA', 12992],
			'2Q' => ['BZ', 'MOA', 13011],
			'2R' => ['CV', 'MOA', 13030],
			'2S' => ['AJ', 'MOA', 12974],
			'2T' => ['BE', 'MOA', 12993],
			'2U' => ['CA', 'MOA', 13012],
			'2V' => ['CW', 'MOA', 13031],
			'2W' => ['AK', 'MOA', 12975],
			'2X' => ['BF', 'MOA', 12994],
			'2Y' => ['CB', 'MOA', 13013],
			'2Z' => ['CX', 'MOA', 13032],
			'3A' => ['AL', 'MOA', 12976],
			'3B' => ['BG', 'MOA', 12995],
			'3C' => ['CC', 'MOA', 13014],
			'3D' => ['CY', 'MOA', 13033],
			'3E' => ['AM', 'MOA', 12977],
			'3F' => ['BH', 'MOA', 12996],
			'3G' => ['CD', 'MOA', 13015],
			'3H' => ['CZ', 'MOA', 13034],
			'3I' => ['AN', 'MOA', 12978],
			'3J' => ['BJ', 'MOA', 12997],
			'3K' => ['CE', 'MOA', 13016],
			'3L' => ['DA', 'MOA', 13035],
			'A5' => ['HF', 'MOA', 13064],
			'A6' => ['HG', 'MOA', 13065],
			'A7' => ['HH', 'MOA', 13066],
			'A8' => ['HJ', 'MOA', 13067],
			'3R' => ['AQ', 'MOA', 12979],
			'3S' => ['BL', 'MOA', 12998],
			'3T' => ['CG', 'MOA', 13017],
			'3U' => ['DC', 'MOA', 13036],
			'3V' => ['AR', 'MOA', 12980],
			'3W' => ['BM', 'MOA', 12999],
			'3X' => ['CH', 'MOA', 13018],
			'3Y' => ['DD', 'MOA', 13037],
			'3Z' => ['AS', 'MOA', 12981],
			'TP' => ['TP', 'MOA', 13080],
			'TQ' => ['TQ', 'MOA', 13081],
			'TR' => ['TR', 'MOA', 13082],
			'4A' => ['AT', 'MOA', 12982],
			'4B' => ['BN', 'MOA', 13000],
			'4C' => ['CJ', 'MOA', 13019],
			'4D' => ['DE', 'MOA', 13038],
			'4E' => ['AU', 'MOA', 12983],
			'4F' => ['BP', 'MOA', 13001],
			'4G' => ['CK', 'MOA', 13020],
			'4H' => ['DF', 'MOA', 13039],
			'4I' => ['AV', 'MOA', 12984],
			'4J' => ['BQ', 'MOA', 13002],
			'4K' => ['CL', 'MOA', 13021],
			'4L' => ['DG', 'MOA', 13040],
			'4M' => ['AW', 'MOA', 12985],
			'4N' => ['BR', 'MOA', 13003],
			'4P' => ['CM', 'MOA', 13022],
			'4Q' => ['DH', 'MOA', 13041],
			'4R' => ['AX', 'MOA', 12986],
			'4S' => ['BS', 'MOA', 13004],
			'4T' => ['CN', 'MOA', 13023],
			'4U' => ['DJ', 'MOA', 13042],
			'4V' => ['AY', 'MOA', 12987],
			'4W' => ['BT', 'MOA', 13005],
			'4X' => ['CP', 'MOA', 13024],
			'4Y' => ['DK', 'MOA', 13043],
			'4Z' => ['AZ', 'MOA', 12988],
			'TS' => ['TS', 'MOA', 13083],
			'TT' => ['TT', 'MOA', 13084],
			'TU' => ['TU', 'MOA', 13085],
			'5A' => ['BA', 'MOA', 12989],
			'TV' => ['TV', 'MOA', 13086],
			'TW' => ['TW', 'MOA', 13087],
			'TX' => ['TX', 'MOA', 13088],
			'5B' => ['BU', 'MOA', 13006],
			'5C' => ['CQ', 'MOA', 13025],
			'5D' => ['BV', 'MOA', 13007],
			'5E' => ['CR', 'MOA', 13026],
			'5F' => ['BW', 'MOA', 13008],
			'5G' => ['CS', 'MOA', 13027],
		],
		'2150' => [
			'6A' => ['AA', 'MOA', 13094],
			'6D' => ['AB', 'MOA', 13095],
			'6G' => ['AC', 'MOA', 13096],
			'6J' => ['AD', 'MOA', 13097],
			'6K' => ['AE', 'MOA', 13098],
			'6L' => ['AF', 'MOA', 13099],
			'6M' => ['AG', 'MOA', 13100],
			'6N' => ['AH', 'MOA', 13101],
			'6O' => ['AJ', 'MOA', 13102],
			'6P' => ['AK', 'MOA', 13103],
			'6Q' => ['AL', 'MOA', 13104],
			'6R' => ['AM', 'MOA', 13105],
			'6S' => ['AN', 'MOA', 13106],
			'6T' => ['AP', 'MOA', 13107],
			'6B' => ['BA', 'MOA', 13111],
			'6C' => ['EA', 'MOA', 13139],
			'6E' => ['BB', 'MOA', 13112],
			'6F' => ['EB', 'MOA', 13140],
			'6H' => ['BC', 'MOA', 13113],
			'6I' => ['EC', 'MOA', 13141],
			'6J/short' => ['BD', 'MOA', 13114],
			'6J/long' => ['ED', 'MOA', 13142],
			'6K/short' => ['BE', 'MOA', 13115],
			'6K/long' => ['EF', 'MOA', 13143],
			'6L/short' => ['BF', 'MOA', 13116],
			'6L/long' => ['EG', 'MOA', 13144],
			'6M/short' => ['BG', 'MOA', 13117],
			'6M/long' => ['EH', 'MOA', 13145],
			'6N/short' => ['BH', 'MOA', 13118],
			'6N/long' => ['EJ', 'MOA', 13146],
			'6O/short' => ['BJ', 'MOA', 13119],
			'6O/long' => ['EK', 'MOA', 13147],
			'6P/short' => ['BK', 'MOA', 13120],
			'6P/long' => ['EL', 'MOA', 13148],
			'6Q/short' => ['BL', 'MOA', 13121],
			'6Q/long' => ['EM', 'MOA', 13149],
			'6R/short' => ['BM', 'MOA', 13122],
			'6R/long' => ['EN', 'MOA', 13150],
			'6S/short' => ['BN', 'MOA', 13123],
			'6S/long' => ['EP', 'MOA', 13151],
			'6U' => ['BP', 'MOA', 13124],
			'6V' => ['EQ', 'MOA', 13152],
			'6W' => ['AQ', 'MOA', 13108],
			'6X' => ['AR', 'MOA', 13109],
			'2143-6Y' => ['AS', 'MOA', 13110],
			'VA' => ['VA', 'MOA', 13183],
			'VA/short' => ['BQ', 'MOA', 13125],
			'VA/medium' => ['ER', 'MOA', 13153],
			'VA/long' => ['GA', 'MOA', 13168],
			'VB' => ['VB', 'MOA', 13184],
			'VB/short' => ['BR', 'MOA', 13126],
			'VB/medium' => ['ES', 'MOA', 13154],
			'VB/long' => ['GB', 'MOA', 13169],
			'VC' => ['VC', 'MOA', 13185],
			'VC/short' => ['BS', 'MOA', 13127],
			'VC/medium' => ['ET', 'MOA', 13155],
			'VC/long' => ['GC', 'MOA', 13170],
			'VD' => ['VD', 'MOA', 13186],
			'VD/short' => ['BT', 'MOA', 13128],
			'VD/medium' => ['EV', 'MOA', 13157],
			'VD/long' => ['GD', 'MOA', 13171],
			'VE' => ['VE', 'MOA', 13187],
			'VE/short' => ['BU', 'MOA', 13129],
			'VE/medium' => ['EU', 'MOA', 13156],
			'VE/long' => ['GE', 'MOA', 13172],
			'VF' => ['VF', 'MOA', 13188],
			'VF/short' => ['BV', 'MOA', 13130],
			'VF/medium' => ['EW', 'MOA', 13158],
			'VF/long' => ['GF', 'MOA', 13173],
			'VG' => ['VG', 'MOA', 13189],
			'VG/short' => ['BW', 'MOA', 13131],
			'VG/medium' => ['EX', 'MOA', 13159],
			'VG/long' => ['GG', 'MOA', 13174],
			'VH' => ['VH', 'MOA', 13190],
			'VH/short' => ['BX', 'MOA', 13132],
			'VH/medium' => ['EY', 'MOA', 13160],
			'VH/long' => ['GH', 'MOA', 13175],
			'VJ' => ['VJ', 'MOA', 13191],
			'VJ/short' => ['BY', 'MOA', 13133],
			'VJ/medium' => ['EZ', 'MOA', 13161],
			'VJ/long' => ['GJ', 'MOA', 13176],
			'VK' => ['VK', 'MOA', 13192],
			'VK/short' => ['BZ', 'MOA', 13134],
			'VK/medium' => ['FA', 'MOA', 13162],
			'VK/long' => ['GK', 'MOA', 13177],
			'VL' => ['VL', 'MOA', 13193],
			'VL/short' => ['DA', 'MOA', 13135],
			'VL/medium' => ['FB', 'MOA', 13163],
			'VL/long' => ['GL', 'MOA', 13178],
			'VM' => ['VM', 'MOA', 13194],
			'VM/short' => ['DB', 'MOA', 13136],
			'VM/medium' => ['FC', 'MOA', 13164],
			'VM/long' => ['GM', 'MOA', 13179],
			'VN' => ['VN', 'MOA', 13195],
			'VN/short' => ['DC', 'MOA', 13137],
			'VN/medium' => ['FD', 'MOA', 13165],
			'VN/long' => ['GN', 'MOA', 13180],
			'VP' => ['VP', 'MOA', 13196],
			'VP/short' => ['DD', 'MOA', 13138],
			'VP/medium' => ['FE', 'MOA', 13166],
			'VP/long' => ['GP', 'MOA', 13181],
			'VQ' => ['VQ', 'MOA', 13197],
			'VR' => ['VR', 'MOA', 13198],
			'debts/medium' => ['FF', 'MOA', 13167],
			'debts/long' => ['GQ', 'MOA', 13182],
			'VS' => ['VS', 'MOA', 13199],
			'VT' => ['VT', 'MOA', 13200],
			'2143-VU' => ['VU', 'MOA', 13201],
		],
		'2151' => [
			'2143-WA' => ['WA', 'MOA', 13211],
			'2143-WB' => ['WB', 'MOA', 13212],
			'2143-WD' => ['WD', 'MOA', 13213],
			'2143-WE' => ['WE', 'MOA', 13214],
			'2143-WF' => ['WF', 'MOA', 13215],
			'2143-WG' => ['WG', 'MOA', 13216],
			'2143-WJ' => ['WJ', 'MOA', 13218],
			'2143-WK' => ['WK', 'MOA', 13219],
			'2143-WL' => ['WL', 'MOA', 13220],
			'2143-WM' => ['WM', 'MOA', 13221],
			'2143-WN' => ['WN', 'MOA', 13222],
			'2143-WO' => ['WO', 'MOA', 13223],
			'2143-WP' => ['WP', 'MOA', 13224],
			'2143-WQ' => ['WQ', 'MOA', 13225],
			'2143-WR' => ['WR', 'MOA', 13226],
			'2143-WS' => ['WS', 'MOA', 13227],
			'2143-WT' => ['WT', 'MOA', 13228],
			'2143-WU' => ['WU', 'MOA', 13229],
			'2143-WV' => ['WV', 'MOA', 13230],
			'2143-WX' => ['WX', 'MOA', 13231],
			'2143-WZ' => ['WZ', 'MOA', 13232],
			'2143-XA' => ['XA', 'MOA', 13233],
			'2143-XB' => ['XB', 'MOA', 13234],
			'2143-XC' => ['XC', 'MOA', 13235],
			'2143-XJ' => ['XJ', 'MOA', 13236],
			'2143-XL' => ['XL', 'MOA', 13237],
			'2143-XM' => ['XM', 'MOA', 13238],
			'2143-XQ' => ['XQ', 'MOA', 13239],
			'2143-XR' => ['XR', 'MOA', 13240],
			'2143-XP' => ['XP', 'MOA', 13245],
			'2143-WI' => ['WH', 'MOA', 13217],
			'2143-A2' => ['XS', 'MOA', 13241],
			'2143-WY' => ['XT', 'MOA', 13242],
			'2143-KB1' => ['YC', 'MOA', 13244],
			'2143-A5' => ['AD', 'MOA', 13204],
			'reintegration-label' => ['BA', 'FTX', 13205, 1],
			'reintegration-value' => ['BB', 'MOA', 13206],
			'deduction-label' => ['CA', 'FTX', 13207, 1],
			'deduction-value' => ['CB', 'MOA', 13208],
		],
		'2151BIS' => [
			'2143-7D' => ['AM', 'MOA', 19494],
			'2143-7E' => ['BA', 'MOA', 19499],
			'2143-7L' => ['AR', 'MOA', 19496],
			'2143-7M' => ['BE', 'MOA', 19501],
			'2143-YU' => ['YU', 'MOA', 19510],
			'2143-YV' => ['YV', 'MOA', 19511],
			'2143-UL' => ['BJ', 'MOA', 19504],
			'2143-UM' => ['BK', 'MOA', 19505],
			'2143-UN' => ['BL', 'MOA', 19506],
			'risk-dotation' => ['AN', 'MOA', 19495],
			'risk-recovery' => ['BB', 'MOA', 19500],
			'risk-label' => ['CA', 'FTX', 19507, 1],
			'depreciation-dotation' => ['AS', 'MOA', 19497],
			'depreciation-recovery' => ['BF', 'MOA', 19502],
			'depreciation-label' => ['CD', 'FTX', 19508, 1],
			'charge-dotation' => ['AU', 'MOA', 19498],
			'charge-recovery' => ['BH', 'MOA', 19503],
			'charge-label' => ['CF', 'FTX', 19509, 1],
		],
		'2151TER' => [
			'2143-ZA' => ['ZA', 'MOA', 19526],
			'2143-ZB' => ['ZB', 'MOA', 19527],
			'2143-ZC' => ['ZC', 'MOA', 19528],
			'2143-ZD' => ['ZD', 'MOA', 19529],
			'2143-ZE' => ['ZE', 'MOA', 19530],
			'2143-ZF' => ['ZF', 'MOA', 19531],
			'2143-ZG' => ['ZG', 'MOA', 19532],
			'2143-ZH' => ['ZH', 'MOA', 19533],
			'2143-ZI' => ['ZI', 'MOA', 19534],
			'2143-ZJ' => ['ZJ', 'MOA', 19535],
			'2143-ZK' => ['ZK', 'MOA', 19536],
			'2143-ZL' => ['ZL', 'MOA', 19537],
			'2143-ZM' => ['ZM', 'MOA', 19538],
			'2143-ZN' => ['ZN', 'MOA', 19539],
			'2143-ZO' => ['ZO', 'MOA', 19540],
			'2143-ZP' => ['ZP', 'MOA', 19541],
			'2143-ZQ' => ['ZQ', 'MOA', 19542],
			'2143-ZR' => ['ZR', 'MOA', 19543],
			'2143-ZS' => ['ZS', 'MOA', 19544],
			'2143-ZT' => ['ZT', 'MOA', 19545],
			'2143-ZU' => ['ZU', 'MOA', 19546],
			'2143-ZV' => ['ZV', 'MOA', 19547],
			'2143-ZW' => ['ZW', 'MOA', 19548],
			'2143-ZX' => ['ZX', 'MOA', 19549],
			'2143-ZY' => ['ZY', 'MOA', 19550],
			'2143-ZZ' => ['ZZ', 'MOA', 19551],
			'2143-UP' => ['UP', 'MOA', 19515],
			'2143-UQ' => ['UQ', 'MOA', 19516],
			'2143-UR' => ['UR', 'QTY', 19517],
			'2143-US' => ['US', 'PCD', 19518],
			'2143-UT' => ['UT', 'QTY', 19519],
			'2143-UU' => ['UU', 'QTY', 19520],
			'2143-UV' => ['UV', 'QTY', 19521],
			'2143-UW' => ['UW', 'QTY', 19522],
			'2143-UX' => ['UX', 'QTY', 19523],
			'2143-UY' => ['UY', 'QTY', 19524],
			'2143-UR1' => ['AA', 'QTY', 19513],
			'2143-UR2' => ['AB', 'QTY', 19514],
			'2143-SA' => ['DP', 'MOA', 19552],
			'2143-SB' => ['DQ', 'MOA', 19553],
			'2143-SC' => ['DR', 'MOA', 19554],
			'2143-SD' => ['DS', 'MOA', 19555],
		],
		'2152' => [
			'disposal-description' => ['AD', 'FTX', 13248, 1],
			'disposal-gross' => ['BD', 'MOA', 13252],
			'disposal-amortization' => ['DD', 'MOA', 13264],
			'disposal-residual' => ['GD', 'MOA', 13282],
			'disposal-price' => ['CR', 'MOA', 13261],
			'disposal-result' => ['DR', 'MOA', 13267],
			'disposal-short' => ['ER', 'MOA', 13273],
			'disposal-long' => ['GS', 'MOA', 13286],
			'total-gross' => ['BM', 'MOA', 13253],
			'total-amortization' => ['DM', 'MOA', 13265],
			'total-residual' => ['GM', 'MOA', 13283],
			'total-price' => ['CZ', 'MOA', 13262],
			'total-result' => ['DZ', 'MOA', 13268],
			'total-short' => ['EZ', 'MOA', 13274],
			'total-long' => ['HA', 'MOA', 13287],
			'line-14' => ['FA', 'MOA', 13275],
			'line-15' => ['FB', 'MOA', 13276],
			'line-16' => ['FC', 'MOA', 13277],
			'line-17' => ['FD', 'MOA', 13278],
			'line-19' => ['HC', 'MOA', 13288],
			'line-20' => ['HD', 'MOA', 13289],
			'line-21-short' => ['FE', 'MOA', 13279],
			'line-21-long' => ['HE', 'MOA', 13290],
			'net-short' => ['FF', 'MOA', 13280],
			'net-long' => ['HF', 'MOA', 13291],
		],
		'2152BIS' => [],
		'2153' => [
			'legal-count' => ['GT', 'QTY', 13324],
			'legal-total' => ['GU', 'QTY', 13325],
			'natural-count' => ['GV', 'QTY', 13326],
			'natural-total' => ['GW', 'QTY', 13327],
			'legal-associate' => ['GA', 'NAD', 13311],
			'legal-shares' => ['GD', 'QTY', 13321],
			'legal-capitalShare' => ['GR', 'PCD', 13322],
			'natural-associate' => ['BA', 'NAD', 13296],
			'natural-shares' => ['BD', 'QTY', 13305],
			'natural-capitalShare' => ['BR', 'PCD', 13310],
			'natural-birthDate' => ['BE', 'DTM', 13306, '102'],
			'natural-birthPlace' => ['BG', 'NAD', 13307],
		],
		'2154' => [
			'subsidiary-count' => ['GT', 'QTY', 13340],
			'subsidiary' => ['GA', 'NAD', 13328],
			'subsidiary-share' => ['GR', 'PCD', 13338],
		],
	];

	const EDI_LINES = [
		'2143VER' => ['LC', 'AA', 'AJ', 'AK', 'AL', 'AM', 'AW', 'AU', 'AV', 'AD', 'AE', 'AF', 'AG', 'AX'],
		'2146BIS' => ['LG', 'MG', 'NG'],
		'2151' => ['BA', 'BB', 'CA', 'CB'],
		'2151BIS' => ['AN', 'BB', 'CA', 'AS', 'BF', 'CD', 'AU', 'BH', 'CF'],
		'2152' => ['AD', 'BD', 'DD', 'GD', 'CR', 'DR', 'ER', 'GS'],
		'2153' => ['GA', 'GD', 'GR', 'BA', 'BD', 'BR', 'BE', 'BG'],
		'2154' => ['GA', 'GR'],
	];

	const EDI_EMPTY_CODES = [
		'2143VER' => 'LL',
		'2144' => 'JE',
		'2145' => 'GP',
		'2146' => 'JS',
		'2146BIS' => 'NH',
		'2147' => 'PA',
		'2148' => 'UK',
		'2149' => 'TY',
		'2150' => 'VV',
		'2151' => 'YB',
		'2151BIS' => 'YX',
		'2151TER' => 'VA',
		'2152' => 'HG',
		'2152BIS' => 'HB',
		'2153' => 'GS',
		'2154' => 'GS',
	];

	/**
	 * Le bénéfice (CA) part à zéro quand ni lui ni le déficit (CB) n'a de montant : le contrôle 012 de l'EDI-TDFC exige un
	 * résultat de toute 2143 (vol. IV TDFC, l. 7684-7700).
	 */
	const EDI_ZERO_ALONE = [
		'2143' => [self::DECLARATION_RESULT_PROFIT => self::DECLARATION_RESULT_LOSS],
	];

	const EDI_IGNORED = [
		'2143' => [
			self::DECLARATION_NAME => 'la désignation du déclarant part au F-IDENTIF (AA)',
			self::DECLARATION_ADDRESS => 'l\'adresse du siège part au F-IDENTIF, et non ce texte',
			self::DECLARATION_OLD_ADDRESS => 'l\'ancienne adresse part découpée depuis l\'adresse figée (EDI_OLD_ADDRESS), et non ce texte',
			self::DECLARATION_SIRET => 'le SIRET part au F-IDENTIF',
			self::DECLARATION_START => 'le début de l\'exercice part au F-IDENTIF (CA)',
			self::DECLARATION_END => 'la fin de l\'exercice part au F-IDENTIF (CB)',
			self::DECLARATION_SITE => 'l\'adresse de l\'exploitation n\'a pas de donnée découpée que la saisie en texte puisse servir',
			'2143-provider' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-providerAddress' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-providerPhone' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-providerEmail' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-accountant' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-accountantAddress' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-accountantPhone' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-accountantEmail' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-adviser' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-adviserAddress' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-adviserPhone' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			'2143-adviserEmail' => 'les intervenants ne partent pas, faute de les saisir découpés en NAD',
			self::DECLARATION_MEMBER_NAME => 'la désignation du groupement part dans le NAD de LC (EDI_MEMBER)',
			self::DECLARATION_MEMBER_FORM => 'la forme du groupement part dans le NAD de LC (EDI_MEMBER)',
			self::DECLARATION_MEMBER_ADDRESS => 'l\'adresse du groupement se saisit en texte, que le NAD de LC ne sait pas découper',
		],
		'2145' => [
			TaxReturnLib::ANCILLARY_RESULT => 'le résultat de l\'activité annexe déclarée à part n\'est pas une case du Cerfa : le bilan le garde dans DI',
			self::RESULT_ACCOUNTS => 'le solde des comptes 12 n\'est pas une case du Cerfa : le bilan l\'ajoute au résultat de DI',
		],
		'2146' => [
			TaxReturnLib::UNVENTILATED_SALES => 'les ventes restées en 701 ne sont pas une case du Cerfa : elles comptent dans EP',
		],
		'2146BIS' => [
			self::PREVIOUS_PRODUCTS => 'le détail des produits sur exercices antérieurs part en LG et NG, une ligne avec son montant (previous-label)',
			self::PREVIOUS_CHARGES => 'le détail des charges sur exercices antérieurs part en LG et MG, une ligne avec son montant (previous-label)',
		],
		'2149' => [
			'2143-2A' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-TA' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-TB' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-5H' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-5I' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-5J' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-2N' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-2P' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-2Q' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-3R' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-3S' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
			'2143-3T' => 'la saisie fait la case de sa ligne au 2149, qui part sous son code',
		],
		'2150' => [
			'2143-6A3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6D3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6G3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6J3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6K3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6L3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6M3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6N3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6O3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6P3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6Q3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6R3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-6S3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VA3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VA4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VB3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VB4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VC3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VC4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VD3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VD4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VE3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VE4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VF3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VF4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VG3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VG4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VH3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VH4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VJ3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VJ4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VK3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VK4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VL3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VL4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VM3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VM4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VN3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VN4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VP3' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
			'2143-VP4' => 'la saisie fait la colonne de sa ligne à la 2150, qui part sous son code (getEdiDebts())',
		],
		'2151BIS' => [
			'2143-7F' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7G' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7H' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7I' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7J' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7K' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7N' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7O' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7P' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7Q' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7R' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7S' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7T' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7U' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7V' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7W' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7X' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
			'2143-7Y' => 'la dotation et la reprise partent sur une ligne répétée du cadre II, avec la nature (getEdiResultProvisions())',
		],
		'2147' => [
			'2143-KB' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KE' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KH' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KK' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KN' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KQ' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KT' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KW' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-KZ' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LC' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LF' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LI' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LL' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LO' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LU' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-LX' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'2143-MA' => 'la saisie fait la réévaluation de sa ligne au 2147, qui part sous son code',
			'ME' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MH' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MK' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MO' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MR' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MU' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'MX' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NA' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'ND' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NG' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NJ' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NM' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NQ' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NT' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NZ' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'OC' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'OF' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'NW' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
			'OM' => 'la valeur d\'origine des biens réévalués ne vaut que pour les réévaluations légales de 1959 et de 1976, et reste vide (FIXED_ASSETS_REVALUATIONS)',
		],
	];

	/**
	 * Les valeurs de la 2143 et de ses annexes, par imprimé EDI. Une case vaut ce que l'écran affiche, saisie ou calcul
	 * retenu (TaxReturnLib::getCaseValues2143()) : 7N et 7O partent donc corrigées quand elles l'ont été. Les codes que
	 * l'écran nomme autrement que le dictionnaire, les colonnes de la 2150 et les lignes répétées se lisent à part.
	 *
	 * Le cadre C et la 2153 ne se servent que par une société, le cadre D que par une entreprise individuelle.
	 */
	public static function getEdiValues(array $taxReturnData): array {

		$cases = TaxReturnLib::getCaseValues2143($taxReturnData);
		$isCompany = $taxReturnData['declaration']['isCompany'];

		$specific = [
			'2143' => self::getEdiDeclaration($taxReturnData['declaration']['cases']),
			'2143VER' => self::getEdiVerso($taxReturnData, $cases, $isCompany),
			'2144' => self::getEdiNets($taxReturnData['taxReturn']),
			'2146BIS' => self::getEdiPrevious($taxReturnData['toFill'], $cases),
			'2147' => self::getEdiTransfers($cases),
			'2150' => self::getEdiDebts($taxReturnData['debts']),
			'2151' => self::getEdiResultDetails($taxReturnData['result']['details']),
			'2151BIS' => self::getEdiResultProvisions($taxReturnData['result']['natures'], $cases),
			'2151TER' => self::getEdiDetails($taxReturnData['details']['cases']),
			'2152' => self::getEdiDisposals($taxReturnData['disposals']),
			'2153' => self::getEdiCapital($taxReturnData['capital'], [
				Associate::LEGAL => ['legal-count', 'legal-total'],
				Associate::NATURAL => ['natural-count', 'natural-total'],
			]),
			'2154' => self::getEdiSubsidiaries($taxReturnData['cSubsidiary']),
		];

		$values = [];

		foreach(self::EDI_CODES as $form => $codes) {

			$values[$form] = [];

			foreach($codes as $key => $definition) {

				if(array_key_exists($form, $specific) and array_key_exists($key, $specific[$form])) {
					$values[$form][$key] = $specific[$form][$key];
				} else {
					$values[$form][$key] = $cases[$key] ?? throw new \Exception('Key '.$key.' of form '.$form.' has no value');
				}

			}

		}

		if($isCompany === FALSE) {
			unset($values['2153']);
		}

		return $values;

	}

	/**
	 * Les cases de la 2143 qui ne sont pas des montants : le texte de l'activité et du logiciel, les cases à cocher en X,
	 * la comptabilité informatisée en OUI ou NON. L'ancienne adresse se pose à l'envoi.
	 */
	private static function getEdiDeclaration(array $declaration): array {

		return [
			self::EDI_OLD_ADDRESS => NULL,
			self::DECLARATION_ACTIVITY => $declaration[self::DECLARATION_ACTIVITY]['value'],
			self::DECLARATION_SOFTWARE => $declaration[self::DECLARATION_SOFTWARE]['value'],
			self::DECLARATION_OVERSEAS_CREDIT => self::getEdiCheck($declaration[self::DECLARATION_OVERSEAS_CREDIT]['value']),
			self::DECLARATION_ECF => self::getEdiCheck($declaration[self::DECLARATION_ECF]['value']),
			self::DECLARATION_COMPUTERIZED => match($declaration[self::DECLARATION_COMPUTERIZED]['value']) {
				1 => 'OUI',
				0 => 'NON',
				NULL => NULL,
			},
		];

	}

	private static function getEdiCheck(?int $value): ?string {
		return ($value === 1) ? 'X' : NULL;
	}

	/**
	 * La 2143 VER : les frais généraux du cadre D et l'année de l'exercice qu'ils concernent, choix qu'aucun texte
	 * n'impose, l'année de la clôture comme au cadre H de la 2065 bis ; le groupement du cadre E, sans adresse ; le
	 * cadre C, deux tableaux qui numérotent chacun leurs lignes depuis 1, les personnes morales en AA et les personnes
	 * physiques en AW, dans l'ordre de la liste des associés. Le dictionnaire 2026 les sépare (lignes 19344 à 19357 et
	 * 19371 à 19390, des colonnes distinctes, les frais généraux non répétés entre les deux), et l'indice d'une donnée
	 * répétée numérote les lignes de son tableau (vol. IV TDFC 2026.7, p. 55).
	 */
	private static function getEdiVerso(array $taxReturnData, array $cases, bool $isCompany): array {

		$declaration = $taxReturnData['declaration']['cases'];

		$values = [
			DeclarationLib::GIFTS => $isCompany ? NULL : $cases[DeclarationLib::GIFTS],
			DeclarationLib::RECEPTIONS => $isCompany ? NULL : $cases[DeclarationLib::RECEPTIONS],
			self::EDI_GENERAL_EXPENSES_YEAR => NULL,
			self::EDI_MEMBER => [],
		];

		// LK accompagne un montant de LA ou de LB, lu sur la case de la 2143-SD et arrondi comme il part : DeclarationLib
		// laisse NULL une case sans montant positif
		$hasGeneralExpenses = array_any(
			[DeclarationLib::GIFTS, DeclarationLib::RECEPTIONS],
			fn(string $code) => ($declaration[$code]['value'] !== NULL and (int)round($declaration[$code]['value']) !== 0)
		);

		if($isCompany === FALSE and $hasGeneralExpenses) {
			$values[self::EDI_GENERAL_EXPENSES_YEAR] = substr($taxReturnData['identity']['endDate'], 0, 4);
		}

		$memberName = $declaration[self::DECLARATION_MEMBER_NAME]['value'];

		if($memberName !== NULL and TdfcLib::clean($memberName) !== '') {
			$values[self::EDI_MEMBER][] = [
				'identifier' => NULL,
				'names' => [$memberName, '', $declaration[self::DECLARATION_MEMBER_FORM]['value'] ?? ''],
				'street1' => NULL,
				'street2' => NULL,
				'postcode' => NULL,
				'city' => NULL,
				'country' => new \user\Country(),
			];
		}

		$lines = array_fill_keys([
			'legal-associate', 'legal-result', 'legal-income', 'legal-credit', 'legal-longGain',
			'natural-associate', 'natural-birthDate', 'natural-birthPlace', 'natural-result', 'natural-income', 'natural-credit', 'natural-longGain', 'natural-manager',
		], []);

		if($isCompany) {

			foreach($taxReturnData['cAssociate'] as $eAssociate) {

				$type = $eAssociate['type'];
				$shares = $taxReturnData['shares']['associates'][$eAssociate['id']];

				foreach($lines as $key => $line) {
					if(str_starts_with($key, $type.'-')) {
						$lines[$key][] = NULL;
					}
				}

				$line = array_key_last($lines[$type.'-associate']);

				$lines[$type.'-associate'][$line] = match($type) {
					Associate::LEGAL => [
						'identifier' => $eAssociate['siren'],
						'names' => TdfcLib::getLegalNames($eAssociate['legalName'], $eAssociate['legalCategory']),
					],
					Associate::NATURAL => [
						'identifier' => NULL,
						'names' => [$eAssociate['lastName'], $eAssociate['usageName'] ?? '', TdfcLib::getTitle($eAssociate['title']), $eAssociate['firstNames'] ?? ''],
					],
				} + self::getEdiAddress($eAssociate);

				$lines[$type.'-result'][$line] = $shares[ShareLib::RESULT]['value'];
				$lines[$type.'-income'][$line] = $shares[ShareLib::INCOME]['value'];
				$lines[$type.'-credit'][$line] = $shares[ShareLib::CREDIT]['value'];
				$lines[$type.'-longGain'][$line] = $shares[ShareLib::LONG_GAIN]['value'];

				if($type === Associate::NATURAL) {
					$lines['natural-birthDate'][$line] = $eAssociate['birthDate'];
					$lines['natural-birthPlace'][$line] = self::getEdiBirthPlace($eAssociate);
					$lines['natural-manager'][$line] = ($eAssociate['quality'] === Associate::MANAGER) ? 'X' : NULL;
				}

			}

		}

		return $values + $lines;

	}

	/**
	 * Le net du 2144 sous la clé de son brut suivie de /net.
	 */
	private static function getEdiNets(array $taxReturn): array {

		$values = [];

		foreach($taxReturn['net'] as $code => $value) {
			$values[$code.'/net'] = $value;
		}

		foreach(self::EDI_NET_AS_GROSS as $code) {
			$values[$code.'/net'] = $taxReturn['cases'][$code];
		}

		return $values;

	}

	/**
	 * Le détail des produits et des charges sur exercices antérieurs du renvoi (13) de la 2146 bis : une ligne pour les
	 * produits, une pour les charges, chacune avec son texte, sans quoi elle ne part pas.
	 */
	private static function getEdiPrevious(array $toFill, array $cases): array {

		$values = [
			'previous-label' => [],
			'previous-product' => [],
			'previous-charge' => [],
		];

		foreach([self::PREVIOUS_PRODUCTS => ['previous-product', '2143-HU'], self::PREVIOUS_CHARGES => ['previous-charge', '2143-HX']] as $text => [$key, $amount]) {

			$label = $toFill[$text]['value'];

			if($label === NULL or TdfcLib::clean($label) === '') {
				continue;
			}

			$values['previous-label'][] = $label;
			$values['previous-product'][] = ($key === 'previous-product') ? $cases[$amount] : NULL;
			$values['previous-charge'][] = ($key === 'previous-charge') ? $cases[$amount] : NULL;

		}

		return $values;

	}

	/**
	 * Les diminutions par virements de poste à poste du 2147 (AA à AU) : la saisie de chaque ligne, puis le total des
	 * immobilisations corporelles et le total général, que l'écran ne calcule pas.
	 */
	private static function getEdiTransfers(array $cases): array {

		$transfers = array_combine(array_keys(self::FIXED_ASSETS), self::FIXED_ASSETS_TRANSFERS);

		return [
			'transfers/tangible' => array_sum(array_map(fn(string $code) => $cases[$transfers[$code]], self::FIXED_ASSETS_TANGIBLE)),
			'transfers/total' => array_sum(array_map(fn(string $key) => $cases[$key], self::FIXED_ASSETS_TRANSFERS)),
		];

	}

	/**
	 * Les colonnes de la 2150 sous la clé de leur ligne suivie de /short, /medium ou /long, et les totaux des dettes à
	 * plus d'un an, que le Cerfa n'imprime pas.
	 */
	private static function getEdiDebts(array $debts): array {

		$values = [];

		foreach([...self::RECEIVABLES, ...self::DEBTS] as $line) {

			$columns = in_array($line, self::DEBTS, TRUE) ? ['short', 'medium', 'long'] : ['short', 'long'];

			foreach($columns as $column) {
				$values[$line.'/'.$column] = $debts['rows'][$line][$column];
			}

		}

		$values['debts/medium'] = $debts['totals']['debts']['medium'];
		$values['debts/long'] = $debts['totals']['debts']['long'];

		return $values;

	}

	/**
	 * Le détail des réintégrations (WO) et des déductions (WZ) diverses de la 2151, une ligne chacune avec son libellé. Le
	 * résultat ne range sous un code que les lignes qui portent un montant (Result2143Lib::compute()).
	 */
	private static function getEdiResultDetails(array $details): array {

		$details += ['WO' => [], 'WZ' => []];

		return [
			'reintegration-label' => array_column($details['WO'], 'label'),
			'reintegration-value' => array_column($details['WO'], 'value'),
			'deduction-label' => array_column($details['WZ'], 'label'),
			'deduction-value' => array_column($details['WZ'], 'value'),
		];

	}

	/**
	 * Les lignes répétées du cadre II de la 2151 bis, celles qui portent une dotation ou une reprise. La ligne de la part
	 * non déductible des dépréciations (7N) part sous son libellé quand aucune nature n'est saisie.
	 */
	private static function getEdiResultProvisions(array $natures, array $cases): array {

		$values = [];

		foreach(self::EDI_RESULT_PROVISIONS as $family => $lines) {

			$values += [$family.'-dotation' => [], $family.'-recovery' => [], $family.'-label' => []];

			foreach($lines as $line) {

				$dotation = $cases['2143-'.$line];
				$recovery = $cases['2143-'.self::RESULT_PROVISIONS[$line]];

				if($dotation === 0 and $recovery === 0) {
					continue;
				}

				$label = $natures[$line];

				if($label === NULL and $line === self::RESULT_DEPRECIATION) {
					$label = self::EDI_DEPRECIATION_LABEL;
				}

				$values[$family.'-dotation'][] = $dotation;
				$values[$family.'-recovery'][] = $recovery;
				$values[$family.'-label'][] = $label;

			}

		}

		return $values;

	}

	/**
	 * Les cases de la 2151 ter qui ne sont pas des montants, dans leur unité : l'effectif avec sa décimale, le taux en
	 * pourcentage, les superficies en hectares.
	 */
	private static function getEdiDetails(array $details): array {

		$values = [
			'2143-UR' => $details['UR']['value'],
			'2143-UR1' => $details['UR1']['value'],
			'2143-UR2' => $details['UR2']['value'],
			self::DETAILS_RATE => ($details['US']['value'] === NULL) ? NULL : $details['US']['value'] / 100,
			self::DETAILS_COUNT => $details['UY']['value'],
		];

		foreach(self::DETAILS_AREAS as $key) {
			$value = $details[substr($key, 5)]['value'];
			$values[$key] = ($value === NULL) ? NULL : $value / 100;
		}

		return $values;

	}

	/**
	 * Le 2152, toutes les cessions au cadre des autres immobilisations : une ligne par cession, la ligne 13, les lignes
	 * 14 à 21 et la ligne 22.
	 */
	private static function getEdiDisposals(array $disposals): array {

		$values = ['disposal-description' => []];

		foreach(array_keys(self::DISPOSAL_COLUMNS) as $column) {
			$values['disposal-'.$column] = [];
			$values['total-'.$column] = $disposals['totals'][$column];
		}

		foreach($disposals['disposals'] as $row) {

			$values['disposal-description'][] = $row['disposal']['description'];

			foreach(array_keys(self::DISPOSAL_COLUMNS) as $column) {
				$values['disposal-'.$column][] = $row['cases'][$column];
			}

		}

		foreach(self::DISPOSAL_LINES as $line => $columns) {

			if($columns === ['short', 'long']) {
				$values['line-'.$line.'-short'] = $disposals['lines'][$line]['short'];
				$values['line-'.$line.'-long'] = $disposals['lines'][$line]['long'];
			} else {
				$values['line-'.$line] = $disposals['lines'][$line][$columns[0]];
			}

		}

		$values['net-short'] = $disposals['net']['short'];
		$values['net-long'] = $disposals['net']['long'];

		return $values;

	}

}
?>
