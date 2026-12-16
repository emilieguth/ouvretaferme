<?php
namespace taxReturn;

/**
 * Formulaire 2139-SD de l'exploitant agricole au réel simplifié, feuillets 2139-A et 2139-B, millésime
 * 2026. La correspondance suit l'annexe de la spécification, v2 du 24/09/2026.
 */
class Form2139_2026Lib extends FormLib {

	/**
	 * La correspondance : pour chaque case, les débuts de numéro qui l'alimentent, et le sens de
	 * solde exigé (R6) quand le compte peut aller à l'actif comme au passif. Annexe de la
	 * spécification, v2 du 24/09/2026.
	 *
	 * 481 n'est dans aucune case (K5) : il est déclaré à part, dans NOT_CLASSIFIED, pour que le
	 * préfixe 48 ne l'attrape pas. La notice 2139-NOT-SD n'a aucune rubrique pour les frais d'émission d'emprunt.
	 *
	 * 4886 et 4887, les comptes de répartition périodique du plan comptable général, ne sont dans aucune case non
	 * plus : la notice décrit BN par sa nature, des achats dont la fourniture viendra plus tard, ne décrit pas CM, et
	 * ne nomme pas ces comptes, que le règlement ANC 2022-06 solde à la fin de l'exercice. Un solde restant tombe
	 * dans les comptes non classés, avec leur alerte (audit du 08/12/2026, n° 2).
	 *
	 * Les comptes globaux 400 et 410, que le plan agricole écrit 40000000 et 41000000, vont avec les
	 * fournisseurs et les clients. 497 et 691 n'avaient pas de case et bloquaient le dépôt par un
	 * bilan déséquilibré : 497 va avec les autres dépréciations de créances, 691 avec les autres
	 * charges, faute de ligne de participation au 2139-B. 609 et 709 non subdivisés vont avec les
	 * achats et les ventes qu'ils minorent, comme 6091 et 7091 (audit du 14/10/2026, cases tranchées
	 * ensuite).
	 *
	 * Les fonds dédiés et les transferts de charges n'ont pas de ligne au 2139-B (K11, arbitrage
	 * du 19/10/2026) : 789 va en EN avec les reprises du 781, et 689 en EZ avec les dotations
	 * du 681, par symétrie, aucun texte ne lui donnant de case. Les 79 vont en EN, sauf 796 et 797,
	 * que leur préfixe plus long garde en FE et FF.
	 */
	const ACCOUNTS = [
		// 2139-A, actif : brut et amortissements
		['AA', ['201']],
		['AB', ['2801', '2901']],
		['AC', ['203', '205', '206', '207', '208', '232', '237']],
		['AD', ['280', '290']],
		['AE', ['211', '212']],
		['AF', ['2811', '2812', '2911', '2912']],
		['AG', ['217']],
		['AH', ['2817', '2917']],
		['AJ', ['213', '214']],
		['AK', ['2813', '2814', '2913', '2914']],
		['AL', ['215']],
		['AM', ['2815', '2915']],
		['AN', ['246']],
		['AP', ['2846', '2946']],
		['AQ', ['218', '22', '241', '243', '247']],
		['AR', ['2818', '282', '2841', '2843', '2847', '2918', '292', '2941', '2943', '2947']],
		['AS', ['231', '234', '238']],
		['AT', ['293']],
		['AU', ['26', '27']],
		['AV', ['296', '297']],
		['AY', ['30', '31', '32', '33', '34', '35', '36', '37', '38']],
		['AZ', ['39']],
		['BG', ['50']],
		['BG', ['52'], \journal\Operation::DEBIT],
		['CS', ['52'], \journal\Operation::CREDIT],
		['BH', ['59']],
		['BJ', ['53', '54']],
		['BD', ['491']],
		['BF', ['495', '496', '497']],
		['BN', ['486']],
		// Classes 4 et 5 : les tiers, selon le sens du solde de chaque compte
		['BE', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::DEBIT],
		['CL', ['40', '41', '42', '43', '44', '45', '46', '47'], \journal\Operation::CREDIT],
		['BA', ['409', '4091'], \journal\Operation::DEBIT],
		['BE', ['4096', '4097', '4098'], \journal\Operation::DEBIT],
		['CK', ['400', '401', '402', '403', '404', '405', '408', '409', '4096', '4097', '4098'], \journal\Operation::CREDIT],
		['BC', ['410', '411', '412', '413', '416', '418', '419'], \journal\Operation::DEBIT],
		['CJ', ['419', '4191'], \journal\Operation::CREDIT],
		['CL', ['4196', '4197', '4198'], \journal\Operation::CREDIT],
		['BJ', ['51', '58'], \journal\Operation::DEBIT],
		['CR', ['51'], \journal\Operation::CREDIT],
		['CL', ['58'], \journal\Operation::CREDIT],
		// 2139-A, passif
		['CA', ['101', '102', '108', '109']],
		['CB', ['105', '107']],
		['CC', ['104', '106', '11', '12']],
		['CF', ['13', '14']],
		['CH', ['15']],
		['CR', ['519']],
		['CS', ['16', '17', '18']],
		['CL', ['269', '279', '509']],
		['CM', ['487']],
		// 2139-B, produits
		['EA', ['7011']],
		['EB', ['7012']],
		['EC', ['7013']],
		['ED', ['7014']],
		[TaxReturnLib::UNVENTILATED_SALES, ['701', '709']],
		['EE', ['702', '703', '704', '705', '706', '707', '708', '7092', '7094', '7095', '7096', '7097', '7098']],
		['EF', ['712']],
		['EG', ['71']],
		['EH', ['72']],
		['EJ', ['73']],
		['EL', ['74']],
		['EN', ['75', '781', '789', '79']],
		// 2139-B, charges
		['EQ', ['601', '602', '607', '609', '6097']],
		['ER', ['604', '60117', '6094']],
		['ES', ['605', '606', '608', '6095', '6096', '6098', '61', '62']],
		['ET', ['603']],
		['EU', ['613', '614']],
		['EV', ['63']],
		['EX', ['641', '644', '648']],
		['EY', ['646']],
		['DG', ['645', '647', '649']],
		['EZ', ['681', '689']],
		['FB', ['65', '691']],
		// 2139-B, financier et exceptionnel
		['FE', ['76', '786', '796']],
		['FF', ['77', '787', '797']],
		['FG', ['66', '686']],
		['FH', ['67', '687']],
	];

	const NOT_CLASSIFIED = [...TaxReturnLib::BOND_PREMIUM, '481'];

	/**
	 * Les comptes non subdivisés qui ont une case sans que leur nature se lise sur eux, reconnus aux
	 * zéros de fin comme dans le plan (28100000 est 281). Les amortissements et dépréciations sans
	 * nature de bien vont en AR, avec les autres immobilisations corporelles, et le contrôle `bare`
	 * demande la ventilation (Y3, arbitrage du 29/09/2026).
	 *
	 * 28 et 29 globaux y vont aussi. 28000000 peut être 280 comme 28 : les zéros ne départagent pas
	 * les deux, et seule la ventilation que demande `bare` dit à quelle case va le solde (audit du
	 * 14/10/2026).
	 */
	const BARE = [
		'28' => 'AR',
		'281' => 'AR',
		'284' => 'AR',
		'29' => 'AR',
		'291' => 'AR',
		'294' => 'AR',
	];

	/**
	 * Les comptes d'impôt sur les bénéfices, qu'un exercice à l'impôt sur le revenu ne porte pas : 691,
	 * participation des salariés, est une charge déductible et n'en est pas (Y20, arbitrage
	 * du 29/09/2026) : il va en FB, dans ACCOUNTS. Leur solde bloque le dépôt, par le contrôle
	 * `corporateTax`.
	 */
	const CORPORATE_TAX = ['695', '696', '697', '698', '699'];

	/**
	 * Les cases « dont » qu'on sait calculer (R11) : une partie d'une autre case, qui n'entre dans
	 * aucun total. Elles relisent les comptes quel que soit leur sens.
	 */
	const PARTS = [
		'CD' => ['11', '12'],
		'CT' => ['13'],
		'EK' => ['741'],
		'EM' => ['755'],
		'EW' => ['644'],
		'HJ' => ['6815', '6816', '6817'],
		'FA' => ['655'],
		'DJ' => ['7673'],
		'DK' => ['6673'],
	];

	/**
	 * Les cases « dont » qu'alimente aussi un compte non subdivisé d'un plan antérieur à l'ANC 2022-06,
	 * où 767 portait les seules cessions de valeurs mobilières. Depuis, 7671 porte les immobilisations
	 * financières cédées, et seul 7673 répond à la case (relecture du 29/09/2026, e9). Le plan agricole
	 * libelle encore 767 en valeurs mobilières, alors que 667 y porte les cessions d'éléments
	 * financiers en général : 667 nu reste en FG sans entrer dans DK (audit du 14/10/2026).
	 */
	const PARTS_BARE = [
		'DJ' => '767',
	];

	/**
	 * Chaque « dont » du 2139-A et de la section A du 2139-B avec la ligne dont il n'est qu'une partie, dans
	 * l'ordre du formulaire. Calculé, saisi ou saisi par-dessus son calcul (R66), il peut dépasser sa ligne,
	 * ce que signale l'écart `parts` avec HK et HL de la section B (R78).
	 */
	const PART_LINES = [
		TaxReturnLib::PAID_CAPITAL => 'CA',
		'CD' => 'CC',
		'CT' => 'CF',
		'CO' => 'CS',
		'EK' => 'EL',
		'EM' => 'EN',
		'EO' => 'EV',
		'EW' => 'EX',
		'DH' => 'EY',
		'DL' => 'EY',
		'DM' => 'EY',
		'HJ' => 'EZ',
		'HI' => 'EZ',
		'FA' => 'FB',
		'DJ' => 'FE',
		'DK' => 'FG',
	];

	/**
	 * Les cases à renseigner (R11) : aucun compte du plan ne les isole, elles restent vides et
	 * marquées. EF n'en fait plus partie depuis K9 : les comptes 712 existent dans tous les plans
	 * agricoles depuis le 24/09/2026.
	 */
	const TO_FILL = ['EO', 'DH', 'DL', 'DM', 'HI'];

	/**
	 * Les cases « dont » pré-calculées au solde de leurs comptes, et modifiables (R11) : une structure
	 * dont les emprunts fonciers ne sont pas en 1641 saisit CO (Y4, arbitrage du 29/09/2026).
	 * Elles se saisissent en ligne comme les cases à renseigner, dont elles partagent la clé `toFill`
	 * des données : les photos des liasses déposées la portent (DepositLib::getFromPhoto()).
	 */
	const PRECOMPUTED = [
		'CO' => ['1641'],
		TaxReturnLib::PAID_CAPITAL => ['101', '109', '4562'],
	];

	/**
	 * Les cases dont le montant se lit au crédit : passif, produits et amortissements, qui portent
	 * leurs soldes créditeurs en positif. Les autres se lisent au débit.
	 */
	const CREDIT = [
		'AB', 'AD', 'AF', 'AH', 'AK', 'AM', 'AP', 'AR', 'AT', 'AV', 'AZ', 'BB', 'BD', 'BF', 'BH', 'BK', 'BO',
		'CA', TaxReturnLib::PAID_CAPITAL, 'CB', 'CC', 'CD', 'CF', 'CT', 'CH', 'CR', 'CS', 'CO', 'CJ', 'CK', 'CL', 'CM',
		'EA', 'EB', 'EC', 'ED', 'EE', TaxReturnLib::UNVENTILATED_SALES, 'EF', 'EG', 'EH', 'EJ', 'EL', 'EK', 'EN', 'EM',
		'FE', 'DJ', 'FF', TaxReturnLib::ANCILLARY_RESULT,
	];

	/**
	 * Les cases totalisées (R18), avec le signe de chacune des cases qu'elles additionnent. L'ordre
	 * est celui du calcul : une case totalisée ne cite que des cases déjà calculées au-dessus d'elle.
	 */
	const TOTALS = [
		'AW' => ['AA' => 1, 'AC' => 1, 'AE' => 1, 'AG' => 1, 'AJ' => 1, 'AL' => 1, 'AN' => 1, 'AQ' => 1, 'AS' => 1, 'AU' => 1],
		'AX' => ['AB' => 1, 'AD' => 1, 'AF' => 1, 'AH' => 1, 'AK' => 1, 'AM' => 1, 'AP' => 1, 'AR' => 1, 'AT' => 1, 'AV' => 1],
		'BP' => ['AY' => 1, 'BA' => 1, 'BC' => 1, 'BE' => 1, 'BG' => 1, 'BJ' => 1, 'BN' => 1],
		'BQ' => ['AZ' => 1, 'BB' => 1, 'BD' => 1, 'BF' => 1, 'BH' => 1, 'BK' => 1, 'BO' => 1],
		'BR' => ['AW' => 1, 'BP' => 1],
		'BS' => ['AX' => 1, 'BQ' => 1],
		'EP' => ['EA' => 1, 'EB' => 1, 'EC' => 1, 'ED' => 1, 'EE' => 1, TaxReturnLib::UNVENTILATED_SALES => 1, 'EF' => 1, 'EG' => 1, 'EH' => 1, 'EJ' => 1, 'EL' => 1, 'EN' => 1],
		'FC' => ['EQ' => 1, 'ER' => 1, 'ES' => 1, 'ET' => 1, 'EU' => 1, 'EV' => 1, 'EX' => 1, 'EY' => 1, 'DG' => 1, 'EZ' => 1, 'FB' => 1],
		'FD' => ['EP' => 1, 'FC' => -1],
		'FJ' => ['FD' => 1, 'FE' => 1, 'FF' => 1, 'FG' => -1, 'FH' => -1],
		// CE est le résultat de l'exercice, jamais lu dans un compte 12 (R9), et celui de toute la structure
		// quand le 2139-B ne compte pas l'activité annexe
		'CE' => ['FJ' => 1, TaxReturnLib::ANCILLARY_RESULT => 1],
		'CG' => ['CA' => 1, 'CB' => 1, 'CC' => 1, 'CE' => 1, 'CF' => 1],
		'CN' => ['CR' => 1, 'CS' => 1, 'CJ' => 1, 'CK' => 1, 'CL' => 1, 'CM' => 1],
		'CP' => ['CG' => 1, 'CH' => 1, 'CN' => 1],
	];

	/**
	 * Chaque ligne de l'actif, du brut vers ses amortissements et provisions : le net n'est pas une
	 * case du formulaire, il se calcule sur les cases arrondies.
	 */
	const DEPRECIATIONS = [
		'AA' => 'AB', 'AC' => 'AD', 'AE' => 'AF', 'AG' => 'AH', 'AJ' => 'AK', 'AL' => 'AM', 'AN' => 'AP',
		'AQ' => 'AR', 'AS' => 'AT', 'AU' => 'AV', 'AW' => 'AX',
		'AY' => 'AZ', 'BA' => 'BB', 'BC' => 'BD', 'BE' => 'BF', 'BG' => 'BH', 'BJ' => 'BK', 'BN' => 'BO',
		'BP' => 'BQ', 'BR' => 'BS',
	];

	const TOTAL_ASSETS = 'BR';
	const TOTAL_LIABILITIES = 'CP';

	const LIAISON_CASE = 'CS';

	const CUSTOMERS = 'BC';

	const UNVENTILATED_SALES = TaxReturnLib::UNVENTILATED_SALES;

}
?>
