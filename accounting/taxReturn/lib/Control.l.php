<?php
namespace taxReturn;

/**
 * Les contrôles de la liasse (R110 à R116) : chaque écart des incréments 1 à 4 devient un contrôle
 * bloquant ou une alerte, et un seul. Rien n'est corrigé ici, chaque contrôle dit où regarder (R115).
 */
class ControlLib {

	const BLOCKING = 'blocking';
	const ALERT = 'alert';

	/**
	 * La liste fermée de R110, dans l'ordre d'affichage, bloquants d'abord. Le code d'un contrôle qui
	 * reprend un écart est la clé de cet écart dans `TaxReturnLib::getData()['gaps']` : le test
	 * `ControlGap` refuse un écart que cette liste ne classe pas.
	 */
	const CONTROLS = [
		'result' => self::BLOCKING,
		'associate' => self::BLOCKING,
		'associateSiren' => self::BLOCKING,
		'siret' => self::BLOCKING,
		'uncomputed' => self::BLOCKING,
		'unpriced' => self::BLOCKING,
		'undated' => self::BLOCKING,
		'balance' => self::BLOCKING,
		'bondPremium' => self::BLOCKING,
		'corporateTax' => self::BLOCKING,
		'youngFarmer' => self::BLOCKING,
		// BOI-BA-BASE-30-45-20 § 60 et § 170 : la DEP ne crée ni n'accroît jamais un déficit
		'dep' => self::BLOCKING,
		'sharesYoungFarmerExcess' => self::BLOCKING,
		'cashAccounting' => self::BLOCKING,
		'balanceRounding' => self::ALERT,
		'associateSirenMissing' => self::ALERT,
		'associateBornAbroad' => self::ALERT,
		'cashAccountingUnclosed' => self::ALERT,
		'cessationDate' => self::ALERT,
		'cessationPeriod' => self::ALERT,
		'sales' => self::ALERT,
		'cropAdvances' => self::ALERT,
		'unclassified' => self::ALERT,
		'bare' => self::ALERT,
		'chargeTransfer' => self::ALERT,
		'liaison' => self::ALERT,
		'register' => self::ALERT,
		'grantsAccounts' => self::ALERT,
		'depLeft' => self::ALERT,
		'dotations' => self::ALERT,
		'titleProvisions' => self::ALERT,
		'disposals' => self::ALERT,
		'disposalNature' => self::ALERT,
		'disposalDeferred' => self::ALERT,
		'disposalStartReal' => self::ALERT,
		'disposalIndemnityDeposited' => self::ALERT,
		'priceIncrease' => self::ALERT,
		'cows' => self::ALERT,
		// Une alerte : que l'exploitant soit partie à un engagement contractuel pluriannuel de vente, qui écarte la
		// minoration de CGI 73 A, I, seul le déclarant le sait
		'cowsReduction' => self::ALERT,
		'cowsCeiling' => self::ALERT,
		// Une alerte, comme les autres écarts de la provision de l'article 73 A : la dotation saisie hors de la période du III
		// reste au déclarant, qui la retire
		'cowsClosed' => self::ALERT,
		// Une alerte : que l'exploitant ait pratiqué la déduction de l'article 70 de la loi de finances pour 2024, exclusive
		// de la provision (CGI 73 A, III), seul le déclarant le sait
		'cowsDeduction' => self::ALERT,
		// Une alerte et non un blocage : le plafond de CGI 73 I-1 dépend du nombre d'associés exploitants, que le déclarant
		// est seul à connaître, et le plafond pluriannuel comme les minimis se jugent sur plusieurs exercices et d'autres aides
		'depCeiling' => self::ALERT,
		'excess' => self::ALERT,
		'totals' => self::ALERT,
		'declarationTotals' => self::ALERT,
		'parts' => self::ALERT,
		'carryBack' => self::ALERT,
		'valueAddedDisposals' => self::ALERT,
		'amortizationUnmatched' => self::ALERT,
		'disposalTitles' => self::ALERT,
		'disposalTitlesUnread' => self::ALERT,
		'participationUndated' => self::ALERT,
		'compensationCredit' => self::ALERT,
		'replacementIncome' => self::ALERT,
		'penalties' => self::ALERT,
		'youngFarmerAncillary' => self::ALERT,
		'areas' => self::ALERT,
		'generalExpenses' => self::ALERT,
		'travelExpenses' => self::ALERT,
		'sharesProfitShare' => self::ALERT,
		'sharesCapitalShare' => self::ALERT,
		'sharesResult' => self::ALERT,
		'sharesCompensation' => self::ALERT,
		'sharesInterest' => self::ALERT,
		'sharesGaec' => self::ALERT,
		'sharesCorporateTax' => self::ALERT,
		'associatesMissing' => self::ALERT,
		'subsidiaryMissing' => self::ALERT,
		'corporateTaxUncomputed' => self::ALERT,
		'capitalUnsubdivided' => self::ALERT,
		'naturalSharesLegal' => self::ALERT,
		'breedingPurchases' => self::ALERT,
		'breedingUnpriced' => self::ALERT,
		'breedingShort' => self::ALERT,
		'exportExceeds' => self::ALERT,
		'fixedAssetsExceeds' => self::ALERT,
		'fixedAssetsClosing' => self::ALERT,
		'provisionsExceeds' => self::ALERT,
		'debtsExceeds' => self::ALERT,
		'loanExceeds' => self::ALERT,
		'debtsBeyondGap' => self::ALERT,
		'amortizationsClosing' => self::ALERT,
		'longGainExceeds' => self::ALERT,
		'exceptionalExceeds' => self::ALERT,
		'provisionsNature' => self::ALERT,
		'detailsOthers' => self::ALERT,
		'detailsWorkforce' => self::ALERT,
		'declarationParts' => self::ALERT,
		'detailsAreas' => self::ALERT,
		'improvementsAmortized' => self::ALERT,
		'toFill' => self::ALERT,
		'changed' => self::ALERT,
	];

	/**
	 * Ce qui fonde chaque contrôle bloquant : le contrôle du cahier des charges EDI-TDFC qui rejetterait la
	 * liasse (volume IV, millésime 2026), ou NULL pour une règle du produit, qui garde la justesse d'un montant
	 * qu'aucun contrôle de la DGFiP ne vérifie. La page d'aide en parle comme de « ce que l'administration
	 * rejetterait, ou ce qui rendrait la liasse fausse à coup sûr » : cette liste dit lequel des deux.
	 * `ControlSentinel` refuse un bloquant qui n'y figure pas.
	 */
	const BLOCKING_BASIS = [
		'result' => '012',
		'associate' => '049',
		'associateSiren' => NULL,
		'siret' => '07B, 08B',
		'uncomputed' => NULL,
		'unpriced' => NULL,
		'undated' => NULL,
		'balance' => NULL,
		'bondPremium' => NULL,
		'corporateTax' => NULL,
		'youngFarmer' => NULL,
		'dep' => NULL,
		'sharesYoungFarmerExcess' => NULL,
		'cashAccounting' => NULL,
	];

	/**
	 * La base des bloquants que la 2143 émet, sous la même règle que BLOCKING_BASIS : aucun volume du cahier des
	 * charges EDI-TDFC de la 2143 n'a été lu, chacun vaut donc NULL. `ControlSentinel` vérifie que les clés sont
	 * exactement les bloquants de CONTROLS moins FORM_2143_WITHOUT.
	 */
	const BLOCKING_BASIS_2143 = [
		'result' => NULL,
		'associate' => NULL,
		'associateSiren' => NULL,
		'siret' => NULL,
		'uncomputed' => NULL,
		'unpriced' => NULL,
		'undated' => NULL,
		'balance' => NULL,
		'bondPremium' => NULL,
		'corporateTax' => NULL,
		'youngFarmer' => NULL,
		'dep' => NULL,
		'sharesYoungFarmerExcess' => NULL,
		'cashAccounting' => NULL,
	];

	/**
	 * Les contrôles nés d'un écart (CONTROLS moins WITHOUT_GAP) que la 2143 n'émet pas, avec leur raison.
	 * `ControlGap` refuse un contrôle de cet ensemble qui ne soit ni une clé de `TaxReturnLib::getData2143()['gaps']`
	 * ni dans cette liste, ou qui soit les deux.
	 */
	const FORM_2143_WITHOUT = [
		// L'écart des dotations du 2148 est `amortizationUnmatched`
		'dotations' => 'dotations de la 2148, comparées par amortizationUnmatched',
		// Une saisie qui dépasse sa ligne du 2149 est `provisionsExceeds`
		'cows' => 'provision pour vaches au 2149, comparée par provisionsExceeds',
		// La 2151-ter a son propre total des superficies
		'areas' => 'superficies de la 2151-ter, comparées par detailsAreas',
		// Le report en arrière d'un déficit n'existe qu'à l'impôt sur les sociétés
		'carryBack' => 'report en arrière, impôt sur les sociétés seulement',
		// La 2143 n'a pas de tableau de la valeur ajoutée
		'valueAddedDisposals' => 'valeur ajoutée du 2033-E',
		// La lecture des titres est propre au cadre III du 2033-C, la 2152 lit les cessions comme la 2139
		'disposalTitles' => 'titres du cadre III du 2033-C',
		'disposalTitlesUnread' => 'titres du cadre III du 2033-C',
		'participationUndated' => 'titres du cadre III du 2033-C',
	];

	/**
	 * Les contrôles qui ne reprennent aucun écart des incréments 1 à 4, avec leur raison.
	 */
	const WITHOUT_GAP = [
		// R111.1 : le contrôle 012 de la DGFiP, que les incréments 1 à 4 ne posaient pas
		'result' => 'aucun résultat, contrôle 012',
		// R111.2 : le contrôle 049, sur les fiches d'associés enregistrées
		'associate' => 'associé personne physique incomplet, contrôle 049',
		// R111.3 : une clé fausse est une erreur de saisie certaine, sur une fiche enregistrée avant son refus à la saisie
		'associateSiren' => 'SIREN d\'associé à clé fausse',
		// R111.4 : les contrôles 07B et 08B de l'identification rejettent le message entier (volume IV du
		// cahier des charges EDI-TDFC 2026), les contrôles 030 et 031 ne visant pas la 2139
		'siret' => 'SIRET absent ou à clé fausse, contrôles 07B et 08B',
		// R114 : aucun contrôle de la DGFiP n'exige le SIREN d'un associé sur la 2139-Ter, qu'une société
		// étrangère ou en cours d'immatriculation n'a pas
		'associateSirenMissing' => 'SIREN d\'associé absent',
		// Y13, R111.2 : le contrôle 049 demande le département de naissance, dont la convention pour une naissance
		// hors de France n'est pas lue
		'associateBornAbroad' => 'associé né hors de France, département de naissance vide',
		// R111.5 : GA marquée à renseigner et restée vide, que la liasse signalait par sa seule marque
		'uncomputed' => 'GA non calculée et non saisie',
		// R113 : le même écart que `balance`, quand les montants exacts sont équilibrés
		'balanceRounding' => 'écart de balance dû aux seuls arrondis',
		// R111.8 : les créances et les dettes se constatent à la clôture (article 74, a du CGI), le résultat
		// d'avant n'est pas celui que la liasse déclare ; R20 n'en faisait qu'un bandeau des notices
		'cashAccounting' => 'tenue de trésorerie sur un exercice ouvert',
		// Y14, R111.8 : la date de fin passée, la structure peut saisir ses créances et ses dettes sans clore dans OTF
		'cashAccountingUnclosed' => 'tenue de trésorerie sur un exercice terminé mais non clos',
		// B10, Y18 : une date saisie au cadre A, que les incréments 1 à 4 ne confrontaient pas à l'exercice
		'cessationDate' => 'date de cessation hors de l\'exercice',
		// Audit du 14/10/2026, n° 10 : un exercice se clôt au dernier jour d'un mois, la période imprimée dépasse alors
		// la cessation, ce que le contrôle 013B tolère quand la date de cessation est transmise
		'cessationPeriod' => 'cessation avant la date de fin de l\'exercice',
		// B9, E10 : une qualité de l'associé, que les incréments 1 à 4 ne regardaient pas
		'sharesCorporateTax' => 'part d\'un associé personne morale, peut-être passible de l\'impôt sur les sociétés',
		// R4 du lot 2065 : un 2033-F vide, que le taux réduit de l'impôt sur les sociétés attend (article 219 du CGI)
		'associatesMissing' => 'société sans associé au 2033-F',
		// Audit du 03/11/2026, n° 6 : le cadre C1 de la 2065 reste vide quand l'impôt ne se calcule pas
		'corporateTaxUncomputed' => 'impôt sur les sociétés non calculé sur un bénéfice',
		// Audit du 03/11/2026, n° 5 : un 101 nu ne dit pas si le capital est libéré (article 219 du CGI, I, b)
		'capitalUnsubdivided' => 'capital au 101 non subdivisé sous le taux réduit',
		// Audit du 03/11/2026, n° 8 : une société associée qui remplit elle-même les conditions compte (même article)
		'naturalSharesLegal' => 'associés personnes morales qui feraient atteindre le seuil de 75 %',
		// R14 : une marque sur la case, pas un écart
		'toFill' => 'case à renseigner restée vide',
		// R68 : la carte des calculs changés, calculée à part des écarts
		'changed' => 'case saisie dont le calcul a changé',
	];

	/**
	 * Les contrôles d'une liasse calculée par `TaxReturnLib::getData()`, dans l'ordre de CONTROLS.
	 * Chacun porte `code`, `level`, la case qu'il vise (`case`, NULL pour un cadre), la ligne ou le sens
	 * d'un écart (`key`), l'associé (`associate`), le montant à droite de la ligne (`amount`, NULL sans
	 * montant) et l'écart lui-même (`gap`), dont l'UI tire sa phrase.
	 */
	public static function get(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {

		$gaps = $taxReturnData['gaps'];
		$isCompany = $taxReturnData['declaration']['isCompany'];

		$controls = [];

		$resultCases = $taxReturnData['result']['cases'];
		$declarationCases = $taxReturnData['declaration']['cases'];

		// R111.1, R112 : un résultat nul s'écrit 0 en FS, donc seule une liasse sans aucun des trois est rejetée.
		// Une liasse sans écriture laisse les trois vides (CL-144) et tombe ici ; un résultat saisi à la main la
		// fait passer, le contrôle 012 ne regardant que la présence du résultat (CL-168, dossier repris)
		if(
			$resultCases['FS']['value'] === NULL and
			$resultCases['FT']['value'] === NULL and
			$declarationCases[DeclarationLib::RESULT_PROFIT]['value'] === NULL
		) {
			$controls[] = self::control('result', case: 'FS');
		}

		$cAssociateWithoutSiren = new \Collection();
		$cAssociateBornAbroad = new \Collection();

		// R94 : les associés d'une entreprise individuelle restent enregistrés sans compter
		if($isCompany) {

			foreach($taxReturnData['cAssociate'] as $eAssociate) {

				if($eAssociate->isNatural()) {

					$missing = self::getAssociateMissing($eAssociate);

					if($missing !== []) {
						$controls[] = self::control('associate', associate: $eAssociate, gap: $missing);
					} else if($eAssociate['birthCountry']->isFrance() === FALSE) {
						// Y13 : la convention TDFC d'une naissance hors de France n'est pas lue, le département reste vide sans « 99 »
						$cAssociateBornAbroad[] = $eAssociate;
					}

				} else if($eAssociate['siren'] === NULL) {
					// I13, R111.3 : une personne morale établie hors de France n'a pas de SIREN
					if($eAssociate['country']->isFrance()) {
						$cAssociateWithoutSiren[] = $eAssociate;
					}
				} else if(TaxReturnLib::checkSirenKey($eAssociate['siren']) === FALSE) {
					$controls[] = self::control('associateSiren', associate: $eAssociate, gap: $eAssociate['siren']);
				}

			}

		}

		$siret = $declarationCases[DeclarationLib::SIRET]['value'];

		if(
			$siret === NULL or
			TaxReturnLib::checkSiretKey($siret) === FALSE
		) {
			$controls[] = self::control('siret', case: DeclarationLib::SIRET, gap: $siret);
		}

		// R111.5, R75 : sans déclarations qui couvrent l'exercice, GA se renseigne à la main
		if($resultCases['GA']['isToFill']) {
			$controls[] = self::control('uncomputed', case: 'GA', gap: $taxReturnData['collectedVat']['missing']);
		}

		if($gaps['unpriced'] !== 0) {
			$controls[] = self::control('unpriced', gap: $gaps['unpriced']);
		}

		if($gaps['undated'] !== 0) {
			$controls[] = self::control('undated', gap: $gaps['undated']);
		}

		if($gaps['balance'] !== []) {

			// R111.6, R113 : seul un écart que les montants exacts n'ont pas est un arrondi, un compte mal rangé bloque même sous 0,50 € par case.
			// Un écart que des comptes hors de toute case expliquent mène à ces comptes, la case qui les attend ne se devinant pas
			$controls[] = self::control(
				$gaps['balance']['isRounding'] ? 'balanceRounding' : 'balance',
				case: ($gaps['balance']['accounts'] === []) ? 'CP' : NULL,
				amount: $gaps['balance']['difference'],
				gap: $gaps['balance']
			);

		}

		if($gaps['bondPremium'] !== []) {
			$controls[] = self::control('bondPremium', amount: self::getAmount($gaps['bondPremium']), gap: $gaps['bondPremium']);
		}

		if($gaps['corporateTax'] !== []) {
			$controls[] = self::control('corporateTax', amount: self::getAmount($gaps['corporateTax']), gap: $gaps['corporateTax']);
		}

		// R111.8, R20, Y14 : les créances et les dettes d'une tenue de trésorerie ne se constatent qu'à la clôture.
		// Avant la date de fin, le dépôt est refusé (Deposit::acceptCreate()) : le contrôle 018 n'admet un dépôt anticipé
		// que déclaré provisoire, ce que le produit ne propose pas. Après, la structure peut saisir ses créances et ses
		// dettes à la date de clôture et déposer sans avoir clos dans OTF.
		if(
			$eFinancialYear->isClosed() === FALSE and
			$eFinancialYear->isCashAccounting()
		) {
			$controls[] = self::control(($eFinancialYear['endDate'] > \Clock::date()) ? 'cashAccounting' : 'cashAccountingUnclosed', case: Form2139_2026Lib::CUSTOMERS);
		}

		foreach($cAssociateWithoutSiren as $eAssociate) {
			$controls[] = self::control('associateSirenMissing', associate: $eAssociate);
		}

		foreach($cAssociateBornAbroad as $eAssociate) {
			$controls[] = self::control('associateBornAbroad', associate: $eAssociate);
		}

		// B10, Y18 : la saisie reste libre et l'alerte ne bloque pas (décidé le 05/10/2026). Une date masquée,
		// sous la case décochée ou sans motif, vaut NULL dans les cases calculées et ne lève donc rien
		$cessationDate = $declarationCases[DeclarationLib::CESSATION_DATE]['value'];

		if(
			$cessationDate !== NULL and
			($cessationDate < $eFinancialYear['startDate'] or $cessationDate > $eFinancialYear['endDate'])
		) {
			$controls[] = self::control('cessationDate', case: DeclarationLib::CESSATION_DATE, gap: [
				'date' => $cessationDate,
				'start' => $eFinancialYear['startDate'],
				'end' => $eFinancialYear['endDate'],
			]);
		} else if(
			$cessationDate !== NULL and
			$cessationDate < $eFinancialYear['endDate']
		) {
			$controls[] = self::control('cessationPeriod', case: DeclarationLib::CESSATION_DATE, gap: [
				'date' => $cessationDate,
				'end' => $eFinancialYear['endDate'],
				'monthEnd' => date('Y-m-t', strtotime($cessationDate)),
			]);
		}

		if($gaps['sales'] !== 0) {
			$controls[] = self::control('sales', case: 'EP', amount: $gaps['sales'], gap: $gaps['sales']);
		}

		if($gaps['cropAdvances'] !== []) {
			$controls[] = self::control('cropAdvances', case: 'ET', amount: (int)round(abs($gaps['cropAdvances']['amount'])), gap: $gaps['cropAdvances']);
		}

		if($gaps['unclassified'] !== []) {
			$controls[] = self::control('unclassified', amount: self::getAmount($gaps['unclassified']), gap: $gaps['unclassified']);
		}

		if($gaps['bare'] !== []) {
			$controls[] = self::control('bare', case: first($gaps['bare']), gap: array_map(strval(...), array_keys($gaps['bare'])));
		}

		// Une alerte par case, chacune ancrée sous la sienne : 796 en FE, 797 en FF, les autres 79 en EN
		if($eFinancialYear['startDate'] >= TaxReturnLib::CHARGE_TRANSFER_FROM) {

			foreach(array_unique($gaps['chargeTransfer']) as $case) {
				$controls[] = self::control('chargeTransfer', case: $case, gap: array_map(strval(...), array_keys($gaps['chargeTransfer'], $case, TRUE)));
			}

		}

		if($gaps['liaison'] !== []) {
			$controls[] = self::control('liaison', case: 'CS', amount: self::getAmount($gaps['liaison']), gap: $gaps['liaison']);
		}

		if($gaps['register'] !== []) {
			$controls[] = self::control('register', amount: (int)round($gaps['register']['amount']), gap: $gaps['register']);
		}

		// 38 sexdecies OD de l'annexe III du CGI et BOI-BA-BASE-30-45-30 § 60 : le dernier exercice au réel avant le micro-BA
		if($gaps['grantsAccounts'] !== []) {
			$controls[] = self::control('grantsAccounts', case: 'FP', amount: (int)round(abs($gaps['grantsAccounts']['difference'])), gap: $gaps['grantsAccounts']);
		}

		if($gaps['depLeft']) {
			$controls[] = self::control('depLeft', case: 'FP', gap: $eFinancialYear['endDate']);
		}

		if($gaps['dotations'] !== []) {
			$controls[] = self::control('dotations', amount: $gaps['dotations']['difference'], gap: $gaps['dotations']);
		}

		foreach($gaps['titleProvisions'] as $key => $provision) {
			$controls[] = self::control('titleProvisions', key: $key, amount: $provision['difference'], gap: $provision);
		}

		if($gaps['disposals'] !== []) {
			$controls[] = self::control('disposals', amount: (int)round($gaps['disposals']['amount']), gap: $gaps['disposals']);
		}

		if($gaps['disposalNature'] !== []) {
			$controls[] = self::control('disposalNature', gap: $gaps['disposalNature']);
		}

		if($gaps['disposalDeferred'] !== []) {
			$controls[] = self::control('disposalDeferred', amount: $gaps['disposalDeferred']['amount'], gap: $gaps['disposalDeferred']);
		}

		foreach($gaps['disposalStartReal'] as $disposal) {
			$controls[] = self::control('disposalStartReal', gap: $disposal);
		}

		foreach($gaps['disposalIndemnityDeposited'] as $disposal) {
			$controls[] = self::control('disposalIndemnityDeposited', gap: $disposal);
		}

		if($gaps['priceIncrease'] !== []) {
			$controls[] = self::control('priceIncrease', gap: $gaps['priceIncrease']);
		}

		if($gaps['cows'] !== []) {
			$controls[] = self::control('cows', gap: $gaps['cows']);
		}

		if($gaps['cowsReduction'] !== []) {
			$controls[] = self::control('cowsReduction', gap: $gaps['cowsReduction']);
		}

		if($gaps['cowsCeiling'] !== []) {
			$controls[] = self::control('cowsCeiling', amount: $gaps['cowsCeiling']['dotation'] - $gaps['cowsCeiling']['reducedCeiling'], gap: $gaps['cowsCeiling']);
		}

		if($gaps['cowsClosed'] !== []) {
			$controls[] = self::control('cowsClosed', amount: $gaps['cowsClosed']['dotation'], gap: $gaps['cowsClosed']);
		}

		if($gaps['cowsDeduction'] !== []) {
			$controls[] = self::control('cowsDeduction', gap: $gaps['cowsDeduction']);
		}

		foreach($gaps['excess'] as $key => $excess) {
			$controls[] = self::control('excess', key: $key, amount: $excess['difference'], gap: $excess);
		}

		foreach($gaps['totals'] as $code => $case) {

			if(ResultLib::getOpposite($code) !== NULL) {
				$fiscal = $taxReturnData['result']['fiscal'];
				$controls[] = self::control('totals', case: $code, amount: ResultLib::getResultGap($code, (int)$case['value'], $fiscal), gap: $case + ['fiscal' => $fiscal]);
			} else {
				$controls[] = self::control('totals', case: $code, amount: abs((int)$case['value'] - (int)$case['computed']), gap: $case);
			}

		}

		foreach($gaps['declarationTotals'] as $code => $case) {
			$controls[] = self::control('declarationTotals', case: $code, amount: abs((int)$case['value'] - (int)$case['computed']), gap: $case);
		}

		foreach($gaps['parts'] as $code => $gap) {
			$controls[] = self::control('parts', case: $code, amount: $gap['value'] - $gap['lineValue'], gap: $gap);
		}

		if($gaps['compensationCredit'] !== []) {
			$controls[] = self::control('compensationCredit', case: 'FM', amount: $gaps['compensationCredit']['amount'], gap: $gaps['compensationCredit']);
		}

		if($gaps['replacementIncome'] !== []) {
			$controls[] = self::control('replacementIncome', case: 'HN', amount: $gaps['replacementIncome']['amount'], gap: $gaps['replacementIncome']);
		}

		if($gaps['penalties'] !== []) {
			$controls[] = self::control('penalties', case: 'FP', amount: $gaps['penalties']['amount'], gap: $gaps['penalties']);
		}

		if($gaps['areas'] !== []) {
			$controls[] = self::control('areas', case: 'HC', gap: $gaps['areas']);
		}

		if($gaps['dep'] !== []) {
			$controls[] = self::control('dep', case: DeclarationLib::DEP, amount: $gaps['dep']['dep'] - $gaps['dep']['before'], gap: $gaps['dep']);
		}

		if($gaps['depCeiling'] !== []) {
			$controls[] = self::control('depCeiling', case: DeclarationLib::DEP, amount: $gaps['depCeiling']['dep'] - $gaps['depCeiling']['ceiling'], gap: $gaps['depCeiling']);
		}

		if($gaps['youngFarmer'] !== []) {
			$controls[] = self::control('youngFarmer', case: DeclarationLib::YOUNG_FARMER, amount: $gaps['youngFarmer']['allowance'] - max($gaps['youngFarmer']['before'], 0), gap: $gaps['youngFarmer']);
		}

		if($gaps['youngFarmerAncillary'] !== []) {
			$controls[] = self::control('youngFarmerAncillary', case: DeclarationLib::YOUNG_FARMER, gap: $gaps['youngFarmerAncillary']);
		}

		array_push($controls, ...self::getGeneralExpensesControls($gaps));
		array_push($controls, ...self::getSharesControls($gaps, $taxReturnData['cAssociate'], $isCompany, 'FM', 'FP'));

		foreach(self::getToFill($taxReturnData) as $code) {
			$controls[] = self::control('toFill', case: $code);
		}

		foreach($taxReturnData['changed'] as $changed) {
			// Y8 : un calcul vide aujourd'hui ne montre pas de montant, la phrase dit qu'il ne donne plus rien
			$isAmount = self::isAmount($changed['code']);
			$amount = ($isAmount and $changed['to'] !== NULL) ? (int)$changed['to'] : NULL;
			$controls[] = self::control('changed', case: $changed['code'], key: $changed['key'], associate: $changed['associate'], amount: $amount, gap: $changed + ['isAmount' => $isAmount]);
		}

		return $controls;

	}

	/**
	 * Les contrôles d'une liasse 2033 calculée par `TaxReturnLib::getData2033()`, de la même forme que get() et dans
	 * l'ordre de CONTROLS. La 2033 n'a ni déclaration ni section B : il reste le SIRET de la 2065, ce que dit la
	 * correspondance des comptes, le registre des immobilisations contre les comptes 145 et 2, les parts des associés
	 * du 2033-F, ce que le calcul de l'impôt sur les sociétés ne lit pas, et les cases à renseigner. L'impôt sur les sociétés a sa case (306), CORPORATE_TAX
	 * ne bloque donc rien (CL-06).
	 *
	 * Un 106 non subdivisé et un amortissement non ventilé ne vont pas dans la même case : chacun a son alerte,
	 * ancrée sous la sienne (S33-11).
	 *
	 * @param class-string<FormLib> $formClass
	 */
	public static function getForm2033(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData, string $formClass): array {

		$gaps = $taxReturnData['gaps'];

		$controls = [];

		// Les contrôles 07B et 08B de l'identification rejettent la 2065 comme la 2139 (audit du 03/11/2026, n° 7)
		$siret = $taxReturnData['form2065']['cases'][Form2065_2026Lib::SIRET]['value'];

		if(
			$siret === NULL or
			TaxReturnLib::checkSiretKey($siret) === FALSE
		) {
			$controls[] = self::control('siret', case: Form2065_2026Lib::SIRET, gap: $siret);
		}

		if($gaps['balance'] !== []) {

			$controls[] = self::control(
				$gaps['balance']['isRounding'] ? 'balanceRounding' : 'balance',
				case: ($gaps['balance']['accounts'] === []) ? $formClass::TOTAL_LIABILITIES : NULL,
				amount: $gaps['balance']['difference'],
				gap: $gaps['balance']
			);

		}

		if($gaps['bondPremium'] !== []) {
			$controls[] = self::control('bondPremium', amount: self::getAmount($gaps['bondPremium']), gap: $gaps['bondPremium']);
		}

		// R111.8 : les créances et les dettes d'une tenue de trésorerie ne se constatent qu'à la clôture, comme à la 2139
		if(
			$eFinancialYear->isClosed() === FALSE and
			$eFinancialYear->isCashAccounting()
		) {
			$controls[] = self::control(($eFinancialYear['endDate'] > \Clock::date()) ? 'cashAccounting' : 'cashAccountingUnclosed', case: $formClass::CUSTOMERS);
		}

		if($gaps['unclassified'] !== []) {
			$controls[] = self::control('unclassified', amount: self::getAmount($gaps['unclassified']), gap: $gaps['unclassified']);
		}

		foreach(array_unique($gaps['bare']) as $case) {
			$controls[] = self::control('bare', case: $case, gap: array_map(strval(...), array_keys($gaps['bare'], $case, TRUE)));
		}

		if($gaps['liaison'] !== []) {
			$controls[] = self::control('liaison', case: $formClass::LIAISON_CASE, amount: self::getAmount($gaps['liaison']), gap: $gaps['liaison']);
		}

		if($gaps['register'] !== []) {
			$controls[] = self::control('register', amount: (int)round($gaps['register']['amount']), gap: $gaps['register']);
		}

		foreach($gaps['excess'] as $key => $excess) {
			$controls[] = self::control('excess', key: $key, amount: $excess['difference'], gap: $excess);
		}

		foreach($gaps['amortizationUnmatched'] as $case => $difference) {
			$controls[] = self::control('amortizationUnmatched', case: (string)$case, amount: $difference, gap: $difference);
		}

		// Un écart d'effectif ne se chiffre pas en euros
		foreach($gaps['parts'] as $code => $gap) {
			$controls[] = self::control('parts', case: (string)$code, amount: $gap['isAmount'] ? $gap['value'] - $gap['lineValue'] : NULL, gap: $gap);
		}

		if($gaps['carryBack'] !== []) {
			$controls[] = self::control('carryBack', case: '356', gap: $gaps['carryBack']);
		}

		if($gaps['valueAddedDisposals'] !== []) {
			$controls[] = self::control('valueAddedDisposals', case: '119', amount: $gaps['valueAddedDisposals']['value'] - $gaps['valueAddedDisposals']['gain'], gap: $gaps['valueAddedDisposals']);
		}

		if($gaps['unpriced'] !== 0) {
			$controls[] = self::control('unpriced', gap: $gaps['unpriced']);
		}

		if($gaps['disposals'] !== []) {
			$controls[] = self::control('disposals', amount: (int)round($gaps['disposals']['amount']), gap: $gaps['disposals']);
		}

		if($gaps['participationUndated'] !== 0) {
			$controls[] = self::control('participationUndated', gap: $gaps['participationUndated']);
		}

		if($gaps['disposalTitles'] !== []) {
			$controls[] = self::control('disposalTitles', amount: (int)round($gaps['disposalTitles']['amount']), gap: $gaps['disposalTitles']);
		}

		if($gaps['disposalTitlesUnread'] !== 0) {
			$controls[] = self::control('disposalTitlesUnread', gap: $gaps['disposalTitlesUnread']);
		}

		// Une entreprise individuelle à l'impôt sur les sociétés ne sert ni le 2033-F ni le 2033-G (notice 2033 de 2026)
		if($taxReturnData['isCompany']) {

			if($taxReturnData['cAssociate']->empty()) {
				$controls[] = self::control('associatesMissing');
			} else {
				array_push($controls, ...self::getSharesSumControls($gaps));
			}

			// L'obligation de déclarer les filiales est à l'article 38 de l'annexe III du CGI, le seuil de 10 % dans la notice
			if($gaps['subsidiaryMissing'] !== []) {
				$controls[] = self::control('subsidiaryMissing', amount: self::getAmount($gaps['subsidiaryMissing']), gap: $gaps['subsidiaryMissing']);
			}

		}

		array_push($controls, ...self::getCorporateTaxControls($taxReturnData));

		foreach($taxReturnData['toFill'] as $code => $case) {
			if($case['isToFill']) {
				$controls[] = self::control('toFill', case: (string)$code);
			}
		}

		return $controls;

	}

	/**
	 * Ce que la 2033 ne dit pas de l'impôt sur les sociétés. Un bénéfice dont l'impôt ne se calcule pas laisse C1 vide
	 * à la 2065. Le taux réduit demande un capital entièrement libéré, qu'un 101 non subdivisé ne dit pas, et il compte
	 * une société associée qui remplit elle-même les conditions, que la liasse ne lit pas (article 219 du CGI, I, b).
	 */
	private static function getCorporateTaxControls(array $taxReturnData): array {

		$corporateTax = $taxReturnData['corporateTax'];
		$controls = [];

		if(
			$corporateTax['isComputed'] === FALSE and
			(int)$taxReturnData['taxReturn']['cases'][Form2033_2026Lib::PROFIT] > 0
		) {
			$controls[] = self::control('corporateTaxUncomputed', case: Form2065_2026Lib::NORMAL_BASE, gap: first($corporateTax['reasons']));
		}

		// Une entreprise individuelle n'a ni capital ni associés à lire, et le taux réduit ne change rien à un déficit
		if(
			$taxReturnData['isCompany'] === FALSE or
			(int)$taxReturnData['taxReturn']['cases'][Form2033_2026Lib::PROFIT] <= 0
		) {
			return $controls;
		}

		if($corporateTax['isReduced']) {

			$accounts = CorporateTaxLib::getCapitalUnsubdivided($taxReturnData['balances']);

			if($accounts !== []) {
				$controls[] = self::control('capitalUnsubdivided', gap: $accounts);
			}

		}

		$associates = CorporateTaxLib::getLegalReachingThreshold($corporateTax, $taxReturnData['cAssociate']);

		if($associates !== []) {
			$controls[] = self::control('naturalSharesLegal', gap: array_map(fn(Associate $eAssociate) => $eAssociate['legalName'], $associates));
		}

		return $controls;

	}

	/**
	 * Les contrôles d'une 2143 calculée par `TaxReturnLib::getData2143()`, de la même forme que get() et dans l'ordre
	 * de CONTROLS. Ses feuillets 2144 à 2146-bis ne disent que ce que dit la correspondance des comptes, le registre
	 * des immobilisations contre les comptes 2 et les cases à renseigner. Comme à la 2139, l'impôt sur les sociétés
	 * n'a aucune case et bloque. La 2151 dit, comme la section B, ses totaux saisis qui ne valent plus leur calcul,
	 * les parts saisies qui dépassent ce qu'elles divisent, et les lignes en blanc du cadre II de la 2151-bis qui portent
	 * un montant sans sa nature (Result2143Lib::getGaps()).
	 */
	public static function getForm2143(\financialYear\FinancialYear $eFinancialYear, array $taxReturnData): array {

		$gaps = $taxReturnData['gaps'];
		$declarationCases = $taxReturnData['declaration']['cases'];

		$controls = [];

		// Le contrôle 012, comme à la 2139 (R111.1, R112) : un résultat nul s'écrit 0 en XB, donc seule une liasse sans
		// XB, sans XC et sans résultat en ligne 1 du 2143-SD, qui les recopie et se saisit à la main (CL-168), est rejetée
		if(
			$taxReturnData['result']['cases'][Form2143_2026Lib::RESULT_PROFIT]['value'] === NULL and
			$taxReturnData['result']['cases'][Form2143_2026Lib::RESULT_LOSS]['value'] === NULL and
			$declarationCases[Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'] === NULL
		) {
			$controls[] = self::control('result', case: '2143-'.Form2143_2026Lib::RESULT_PROFIT);
		}

		// Les fiches du cadre C et de la 2153, comme celles de la 2139 (R111.2, R111.3), sans la naissance
		if($taxReturnData['declaration']['isCompany']) {

			foreach($taxReturnData['cAssociate'] as $eAssociate) {

				if($eAssociate->isNatural()) {

					$missing = self::getAssociateMissing($eAssociate, FALSE);

					if($missing !== []) {
						$controls[] = self::control('associate', associate: $eAssociate, gap: $missing);
					}

				} else if($eAssociate['siren'] === NULL) {
					if($eAssociate['country']->isFrance()) {
						$controls[] = self::control('associateSirenMissing', associate: $eAssociate);
					}
				} else if(TaxReturnLib::checkSirenKey($eAssociate['siren']) === FALSE) {
					$controls[] = self::control('associateSiren', associate: $eAssociate, gap: $eAssociate['siren']);
				}

			}

		}

		// Les contrôles 07B et 08B de l'identification, comme à la 2139 (R111.4)
		$siret = $declarationCases[Form2143_2026Lib::DECLARATION_SIRET]['value'];

		if(
			$siret === NULL or
			TaxReturnLib::checkSiretKey($siret) === FALSE
		) {
			$controls[] = self::control('siret', case: Form2143_2026Lib::DECLARATION_SIRET, gap: $siret);
		}

		// R111.5, R75 : ZY tient à la 2151-ter la place de GA, et se renseigne à la main sans déclarations qui couvrent l'exercice
		if($taxReturnData['details']['cases'][Details2143Lib::getCode(Form2143_2026Lib::DETAILS_COLLECTED_VAT)]['isToFill']) {
			$controls[] = self::control('uncomputed', case: Form2143_2026Lib::DETAILS_COLLECTED_VAT, gap: $taxReturnData['collectedVat']['missing']);
		}

		if($gaps['balance'] !== []) {

			$controls[] = self::control(
				$gaps['balance']['isRounding'] ? 'balanceRounding' : 'balance',
				case: ($gaps['balance']['accounts'] === []) ? Form2143_2026Lib::TOTAL_LIABILITIES : NULL,
				amount: $gaps['balance']['difference'],
				gap: $gaps['balance']
			);

		}

		if($gaps['bondPremium'] !== []) {
			$controls[] = self::control('bondPremium', amount: self::getAmount($gaps['bondPremium']), gap: $gaps['bondPremium']);
		}

		if($gaps['corporateTax'] !== []) {
			$controls[] = self::control('corporateTax', amount: self::getAmount($gaps['corporateTax']), gap: $gaps['corporateTax']);
		}

		// R111.8 : les créances et les dettes d'une tenue de trésorerie ne se constatent qu'à la clôture, comme à la 2139
		if(
			$eFinancialYear->isClosed() === FALSE and
			$eFinancialYear->isCashAccounting()
		) {
			$controls[] = self::control(($eFinancialYear['endDate'] > \Clock::date()) ? 'cashAccounting' : 'cashAccountingUnclosed', case: Form2143_2026Lib::CUSTOMERS);
		}

		if($gaps['sales'] !== 0) {
			$controls[] = self::control('sales', case: 'FR', amount: $gaps['sales'], gap: $gaps['sales']);
		}

		// Le 603 va en GA de la 2146, que l'inventaire des avances aux cultures fait varier
		if($gaps['cropAdvances'] !== []) {
			$controls[] = self::control('cropAdvances', case: 'GA', amount: (int)round(abs($gaps['cropAdvances']['amount'])), gap: $gaps['cropAdvances']);
		}

		if($gaps['unclassified'] !== []) {
			$controls[] = self::control('unclassified', amount: self::getAmount($gaps['unclassified']), gap: $gaps['unclassified']);
		}

		foreach(array_unique($gaps['bare']) as $case) {
			$controls[] = self::control('bare', case: $case, gap: array_map(strval(...), array_keys($gaps['bare'], $case, TRUE)));
		}

		// Une alerte par case, chacune ancrée sous la sienne, sous la même porte de date qu'à la 2139
		if($eFinancialYear['startDate'] >= TaxReturnLib::CHARGE_TRANSFER_FROM) {

			foreach(array_unique($gaps['chargeTransfer']) as $case) {
				$controls[] = self::control('chargeTransfer', case: (string)$case, gap: array_map(strval(...), array_keys($gaps['chargeTransfer'], $case, TRUE)));
			}

		}

		if($gaps['liaison'] !== []) {
			$controls[] = self::control('liaison', case: Form2143_2026Lib::LIAISON_CASE, amount: self::getAmount($gaps['liaison']), gap: $gaps['liaison']);
		}

		if($gaps['register'] !== []) {
			$controls[] = self::control('register', amount: (int)round($gaps['register']['amount']), gap: $gaps['register']);
		}

		// 38 sexdecies OD de l'annexe III du CGI et BOI-BA-BASE-30-45-30 § 60 : le dernier exercice au réel avant le micro-BA
		if($gaps['grantsAccounts'] !== []) {
			$controls[] = self::control('grantsAccounts', case: '2143-WO', amount: (int)round(abs($gaps['grantsAccounts']['difference'])), gap: $gaps['grantsAccounts']);
		}

		if($gaps['depLeft']) {
			$controls[] = self::control('depLeft', case: '2143-WO', gap: $eFinancialYear['endDate']);
		}

		foreach($gaps['parts'] as $code => $gap) {
			$controls[] = self::control('parts', case: (string)$code, amount: $gap['value'] - $gap['lineValue'], gap: $gap);
		}

		// Q10 : GB ne vise que les animaux du stock, l'alerte ne bloque pas
		if($gaps['breedingPurchases'] !== []) {
			$controls[] = self::control('breedingPurchases', case: 'GB', amount: self::getAmount($gaps['breedingPurchases']), gap: $gaps['breedingPurchases']);
		}

		if($gaps['unpriced'] !== 0) {
			$controls[] = self::control('unpriced', gap: $gaps['unpriced']);
		}

		if($gaps['undated'] !== 0) {
			$controls[] = self::control('undated', gap: $gaps['undated']);
		}

		// La 6866 va en 5D de la 2149, la 7866 en 5E
		foreach($gaps['titleProvisions'] as $key => $provision) {
			$controls[] = self::control('titleProvisions', case: match($key) {
				FixedAssetLib::PROVISION_DOTATION => '5D',
				FixedAssetLib::PROVISION_RECOVERY => '5E',
			}, key: $key, amount: $provision['difference'], gap: $provision);
		}

		if($gaps['disposals'] !== []) {
			$controls[] = self::control('disposals', amount: (int)round($gaps['disposals']['amount']), gap: $gaps['disposals']);
		}

		if($gaps['disposalNature'] !== []) {
			$controls[] = self::control('disposalNature', gap: $gaps['disposalNature']);
		}

		if($gaps['disposalDeferred'] !== []) {
			$controls[] = self::control('disposalDeferred', amount: $gaps['disposalDeferred']['amount'], gap: $gaps['disposalDeferred']);
		}

		foreach($gaps['disposalStartReal'] as $disposal) {
			$controls[] = self::control('disposalStartReal', gap: $disposal);
		}

		foreach($gaps['disposalIndemnityDeposited'] as $disposal) {
			$controls[] = self::control('disposalIndemnityDeposited', gap: $disposal);
		}

		// La vente reste en GZ et en GL : la liasse est juste, seul HP la manque
		if($gaps['breedingUnpriced'] !== []) {
			$controls[] = self::control('breedingUnpriced', case: 'HP', gap: $gaps['breedingUnpriced']);
		}

		foreach($gaps['breedingShort'] as $case => $short) {
			$controls[] = self::control('breedingShort', case: (string)$case, amount: $short['registry'] - $short['moved'], gap: $short);
		}

		foreach($gaps['exportExceeds'] as $case) {
			$controls[] = self::control('exportExceeds', case: (string)$case, amount: $taxReturnData['sales'][$case]['export'] - $taxReturnData['sales'][$case]['total'], gap: $taxReturnData['sales'][$case]);
		}

		foreach($gaps['fixedAssetsExceeds'] as $case => $exceed) {
			$controls[] = self::control('fixedAssetsExceeds', case: (string)$case, amount: $exceed['entered'] - $exceed['available'], gap: $exceed);
		}

		// L'écart se signale sur la fin d'exercice du 2147, que le 2144 devrait reprendre
		foreach($gaps['fixedAssetsClosing'] as $gross => $gap) {
			$controls[] = self::control('fixedAssetsClosing', case: Form2143_2026Lib::FIXED_ASSETS[$gross][4], amount: abs($gap['fixedAssets'] - $gap['balanceSheet']), gap: $gap + ['gross' => (string)$gross]);
		}

		// L'écart se signale sur la case du 2144, que le 2148 devrait expliquer
		foreach($gaps['amortizationsClosing'] as $case => $gap) {
			$controls[] = self::control('amortizationsClosing', case: (string)$case, amount: abs($gap['amortizations'] - $gap['balanceSheet']), gap: $gap);
		}

		foreach($gaps['amortizationUnmatched'] as $case => $difference) {
			$controls[] = self::control('amortizationUnmatched', case: (string)$case, amount: $difference, gap: $difference);
		}

		if($gaps['improvementsAmortized'] !== []) {
			$controls[] = self::control('improvementsAmortized', case: Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::OTHER_TANGIBLE][3], gap: $gaps['improvementsAmortized']);
		}

		foreach($gaps['excess'] as $key => $excess) {
			$controls[] = self::control('excess', key: $key, amount: $excess['difference'], gap: $excess);
		}

		if($gaps['priceIncrease'] !== []) {
			$controls[] = self::control('priceIncrease', case: Form2143_2026Lib::PROVISIONS[ProvisionLib::REGULATED][0], gap: $gaps['priceIncrease']);
		}

		foreach($gaps['provisionsExceeds'] as $case => $exceed) {
			$controls[] = self::control('provisionsExceeds', case: (string)$case, amount: $exceed['entered'] - $exceed['available'], gap: $exceed);
		}

		if($gaps['cowsReduction'] !== []) {
			$controls[] = self::control('cowsReduction', case: Form2143_2026Lib::PROVISIONS[ProvisionLib::COWS][1], gap: $gaps['cowsReduction']);
		}

		if($gaps['cowsCeiling'] !== []) {
			$controls[] = self::control('cowsCeiling', case: Form2143_2026Lib::PROVISIONS[ProvisionLib::COWS][1], amount: $gaps['cowsCeiling']['dotation'] - $gaps['cowsCeiling']['reducedCeiling'], gap: $gaps['cowsCeiling']);
		}

		if($gaps['cowsClosed'] !== []) {
			$controls[] = self::control('cowsClosed', case: Form2143_2026Lib::PROVISIONS[ProvisionLib::COWS][1], amount: $gaps['cowsClosed']['dotation'], gap: $gaps['cowsClosed']);
		}

		if($gaps['cowsDeduction'] !== []) {
			$controls[] = self::control('cowsDeduction', case: Form2143_2026Lib::PROVISIONS[ProvisionLib::COWS][1], gap: $gaps['cowsDeduction']);
		}

		foreach($gaps['debtsExceeds'] as $line => $exceed) {
			$controls[] = self::control('debtsExceeds', case: (string)$line, amount: $exceed['beyond'] - $exceed['gross'] + $exceed['covered'], gap: $exceed);
		}

		foreach($gaps['loanExceeds'] as $accountLabel => $exceed) {
			$controls[] = self::control('loanExceeds', case: $exceed['line'], amount: (int)round($exceed['remaining'] - $exceed['balance']), gap: $exceed + ['account' => (string)$accountLabel]);
		}

		if($gaps['debtsBeyondGap'] !== []) {
			$controls[] = self::control('debtsBeyondGap', case: Form2143_2026Lib::DEBTS_LONG, amount: $gaps['debtsBeyondGap']['computed'] - $gaps['debtsBeyondGap']['entered'], gap: $gaps['debtsBeyondGap']);
		}

		foreach($gaps['totals'] as $code => $case) {

			$code = '2143-'.$code;

			if(ResultLib::getOpposite($code) !== NULL) {
				$controls[] = self::control('totals', case: $code, amount: ResultLib::getResultGap($code, (int)$case['value'], $case['fiscal']), gap: $case);
			} else {
				$controls[] = self::control('totals', case: $code, amount: abs((int)$case['value'] - (int)$case['computed']), gap: $case);
			}

		}

		if($gaps['longGainExceeds'] !== []) {
			$controls[] = self::control('longGainExceeds', case: '2143-'.Form2143_2026Lib::RESULT_LONG_GAIN, amount: $gaps['longGainExceeds']['parts'] - (int)$gaps['longGainExceeds']['gain'], gap: $gaps['longGainExceeds']);
		}

		if($gaps['exceptionalExceeds'] !== []) {
			$controls[] = self::control('exceptionalExceeds', case: '2143-A5', amount: (int)$gaps['exceptionalExceeds']['value'] - (int)$gaps['exceptionalExceeds']['line'], gap: $gaps['exceptionalExceeds']);
		}

		foreach($gaps['provisionsNature'] as $line => $value) {
			$controls[] = self::control('provisionsNature', case: '2143-'.$line, amount: (int)$value, gap: ['line' => (string)$line, 'value' => $value]);
		}

		foreach($gaps['detailsOthers'] as $code => $gap) {
			$controls[] = self::control('detailsOthers', case: '2143-'.$code, amount: -$gap['value'], gap: $gap);
		}

		foreach($gaps['detailsWorkforce'] as $code => $gap) {
			$controls[] = self::control('detailsWorkforce', case: $code, gap: $gap);
		}

		if($gaps['detailsAreas'] !== []) {
			$controls[] = self::control('detailsAreas', case: Form2143_2026Lib::DETAILS_AREA_TOTAL, gap: $gaps['detailsAreas']);
		}

		foreach($gaps['declarationTotals'] as $code => $case) {
			$controls[] = self::control('declarationTotals', case: $code, amount: abs((int)$case['value'] - (int)$case['computed']), gap: $case);
		}

		foreach($gaps['declarationParts'] as $code => $gap) {
			$controls[] = self::control('declarationParts', case: $code, amount: $gap['value'] - $gap['line'], gap: $gap);
		}

		// WB tient la place de FM, SB celle de HN
		if($gaps['compensationCredit'] !== []) {
			$controls[] = self::control('compensationCredit', case: '2143-WB', amount: $gaps['compensationCredit']['amount'], gap: $gaps['compensationCredit']);
		}

		if($gaps['replacementIncome'] !== []) {
			$controls[] = self::control('replacementIncome', case: '2143-SB', amount: $gaps['replacementIncome']['amount'], gap: $gaps['replacementIncome']);
		}

		if($gaps['penalties'] !== []) {
			$controls[] = self::control('penalties', case: '2143-WK', amount: $gaps['penalties']['amount'], gap: $gaps['penalties']);
		}

		if($gaps['dep'] !== []) {
			$controls[] = self::control('dep', case: Form2143_2026Lib::DECLARATION_DEP, amount: $gaps['dep']['dep'] - $gaps['dep']['before'], gap: $gaps['dep']);
		}

		if($gaps['depCeiling'] !== []) {
			$controls[] = self::control('depCeiling', case: Form2143_2026Lib::DECLARATION_DEP, amount: $gaps['depCeiling']['dep'] - $gaps['depCeiling']['ceiling'], gap: $gaps['depCeiling']);
		}

		if($gaps['youngFarmer'] !== []) {
			$controls[] = self::control('youngFarmer', case: Form2143_2026Lib::DECLARATION_YOUNG_FARMER, amount: $gaps['youngFarmer']['allowance'] - max($gaps['youngFarmer']['before'], 0), gap: $gaps['youngFarmer']);
		}

		if($gaps['youngFarmerAncillary'] !== []) {
			$controls[] = self::control('youngFarmerAncillary', case: Form2143_2026Lib::DECLARATION_YOUNG_FARMER, gap: $gaps['youngFarmerAncillary']);
		}

		// La 2154 s'ouvre aussi à l'entreprise individuelle, l'obligation de déclarer ses filiales ne dépendant pas de la forme
		if($gaps['subsidiaryMissing'] !== []) {
			$controls[] = self::control('subsidiaryMissing', amount: self::getAmount($gaps['subsidiaryMissing']), gap: $gaps['subsidiaryMissing']);
		}

		// Le cadre D d'une entreprise individuelle, sur les règles du cadre G de la 2139 (Form2143_2026Lib::SHARED)
		array_push($controls, ...self::getGeneralExpensesControls($gaps));
		array_push($controls, ...self::getSharesControls($gaps, $taxReturnData['cAssociate'], $taxReturnData['declaration']['isCompany'], '2143-WB', '2143-WO'));

		foreach($taxReturnData['toFill'] as $code => $case) {
			if($case['isToFill']) {
				$controls[] = self::control('toFill', case: (string)$code);
			}
		}

		// R114 : la répartition de la superficie attend une seule réponse, que UU porte pour les trois, comme HD à la 2139.
		// ZY a son contrôle bloquant, `uncomputed`, qui ne se compte pas deux fois
		$skipped = [...array_slice(Form2143_2026Lib::DETAILS_SPLIT, 1), Form2143_2026Lib::DETAILS_COLLECTED_VAT];

		foreach($taxReturnData['details']['cases'] as $code => $case) {
			if(
				in_array('2143-'.$code, $skipped, TRUE) === FALSE and
				$case['isToFill']
			) {
				$controls[] = self::control('toFill', case: '2143-'.$code);
			}
		}

		foreach($taxReturnData['declaration']['cases'] as $code => $case) {
			if($case['isToFill']) {
				$controls[] = self::control('toFill', case: $code);
			}
		}

		foreach($taxReturnData['changed'] as $changed) {
			$isAmount = self::isAmount($changed['code']);
			$amount = ($isAmount and $changed['to'] !== NULL) ? (int)$changed['to'] : NULL;
			$controls[] = self::control('changed', case: $changed['code'], key: $changed['key'], associate: $changed['associate'], amount: $amount, gap: $changed + ['isAmount' => $isAmount]);
		}

		return $controls;

	}

	/**
	 * Les contrôles qui bloquent le dépôt, que la carte de la synthèse annonce seuls (décidé
	 * le 27/09/2026 : les alertes se lisent dans la liasse).
	 */
	public static function countBlocking(array $controls): int {
		return count(array_filter($controls, fn($control) => $control['level'] === self::BLOCKING));
	}

	public static function hasBlocking(array $controls): bool {
		return (self::countBlocking($controls) > 0);
	}

	/**
	 * Le deck des cases à renseigner s'ouvre d'office sous le seuil des piles de la caisse, convention
	 * du 20/09/2026 : un bloc court s'ouvre, un bloc long se replie pour ne pas repousser les
	 * feuillets.
	 */
	public static function isToFillOpen(array $controls): bool {
		return (count(array_filter($controls, fn($control) => $control['code'] === 'toFill')) < \cash\CashSetting::SUMMARY_OPEN_LIMIT);
	}

	/**
	 * Les seuils du cadre G de la 2139 et du cadre D de la 2143, et les frais de voyage qu'ils laissent hors de leurs
	 * cases.
	 */
	private static function getGeneralExpensesControls(array $gaps): array {

		$controls = [];

		foreach($gaps['generalExpenses'] as $code => $gap) {
			$controls[] = self::control('generalExpenses', case: $code, amount: $gap['computed'], gap: $gap);
		}

		if($gaps['travelExpenses'] !== []) {
			$controls[] = self::control('travelExpenses', case: DeclarationLib::RECEPTIONS, amount: $gaps['travelExpenses']['travels'], gap: $gaps['travelExpenses']);
		}

		return $controls;

	}

	/**
	 * La répartition entre les associés, au cadre F de la 2139 comme au cadre C de la 2143 : seules changent les cases
	 * des rémunérations statutaires et des intérêts des comptes courants que les parts doivent retrouver.
	 */
	private static function getSharesControls(array $gaps, \Collection $cAssociate, bool $isCompany, string $compensationCase, string $interestCase): array {

		$controls = self::getSharesSumControls($gaps);

		if($gaps['sharesResult'] !== []) {
			$controls[] = self::control('sharesResult', amount: abs($gaps['sharesResult']['total'] - $gaps['sharesResult']['base']), gap: $gaps['sharesResult']);
		}

		if($gaps['sharesCompensation'] !== []) {
			$controls[] = self::control('sharesCompensation', case: $compensationCase, amount: abs($gaps['sharesCompensation']['compensations'] - $gaps['sharesCompensation']['fm']), gap: $gaps['sharesCompensation']);
		}

		if($gaps['sharesInterest'] !== []) {
			$controls[] = self::control('sharesInterest', case: $interestCase, amount: $gaps['sharesInterest']['interests'], gap: $gaps['sharesInterest']);
		}

		foreach($gaps['sharesYoungFarmerExcess'] as $associate => $gap) {
			$controls[] = self::control('sharesYoungFarmerExcess', associate: $cAssociate[$associate], amount: $gap['allowance'] - max($gap['before'], 0), gap: $gap);
		}

		if($gaps['sharesGaec'] !== []) {
			$controls[] = self::control('sharesGaec', gap: $gaps['sharesGaec']);
		}

		// B9, E10 : la part d'un associé passible de l'impôt sur les sociétés se redétermine selon les règles de cet
		// impôt (article 238 bis K, I du CGI ; BOI-BIC-BASE-10-20-10-20210512 § 110 et § 180). Aucune donnée ne dit si
		// une personne morale y est soumise, et sa catégorie juridique ne le dit pas non plus (une société civile est à
		// l'impôt sur le revenu sauf option, une SARL peut opter pour lui) : l'alerte vise donc toute personne morale,
		// quitte à s'afficher pour une société à l'impôt sur le revenu, plutôt que de manquer celle qui y est soumise (Y11)
		if($isCompany) {

			foreach($cAssociate as $eAssociate) {

				if($eAssociate->isNatural() === FALSE) {
					$controls[] = self::control('sharesCorporateTax', associate: $eAssociate);
				}

			}

		}

		return $controls;

	}

	/**
	 * Les droits dans les bénéfices et les parts du capital qui ne font pas 100 %, sur les trois liasses.
	 */
	private static function getSharesSumControls(array $gaps): array {

		$controls = [];

		if($gaps['sharesProfitShare'] !== []) {
			$controls[] = self::control('sharesProfitShare', gap: $gaps['sharesProfitShare']);
		}

		if($gaps['sharesCapitalShare'] !== []) {
			$controls[] = self::control('sharesCapitalShare', gap: $gaps['sharesCapitalShare']);
		}

		return $controls;

	}

	/**
	 * R111.2, contrôle 049 : ce qui manque à un associé personne physique, dans l'ordre de sa fiche. Le
	 * département n'est demandé que pour une naissance en France, comme dans la fiche. La liasse 2143 ne la réclame pas :
	 * le Cerfa du cadre C ne l'imprime pas, et une liasse déposée à la main s'en passe. Seul l'envoi aux impôts la
	 * demande (contrôle 049), et la page d'envoi le dit (TaxReturnMessageLib::getCheck()).
	 */
	public static function getAssociateMissing(Associate $eAssociate, bool $isBirthAsked = TRUE): array {

		$missing = [];

		foreach(['lastName', 'firstNames'] as $property) {
			if($eAssociate[$property] === NULL) {
				$missing[] = $property;
			}
		}

		if($isBirthAsked === FALSE) {
			return $missing;
		}

		foreach(['birthDate', 'birthCity'] as $property) {
			if($eAssociate[$property] === NULL) {
				$missing[] = $property;
			}
		}

		if($eAssociate['birthCountry']->empty()) {
			$missing[] = 'birthCountry';
		} else if(
			$eAssociate['birthCountry']->isFrance() and
			$eAssociate['birthDepartment'] === NULL
		) {
			$missing[] = 'birthDepartment';
		}

		return $missing;

	}

	/**
	 * Les cases marquées « à renseigner » restées vides (R14), dans l'ordre des onglets : bilan et compte de
	 * résultat, section B, puis page 1, les parts des associés n'en ayant plus aucune (R114). GA en est
	 * retirée, elle bloque (R111.5).
	 */
	protected static function getToFill(array $taxReturnData): array {

		$toFill = [];

		foreach($taxReturnData['toFill'] as $code => $case) {
			if($case['isToFill']) {
				$toFill[] = $code;
			}
		}

		// R114 : la répartition de la superficie attend une seule réponse, que HD porte pour les trois
		$skipped = ['GA', ...array_slice(ResultLib::SPLIT, 1)];

		foreach($taxReturnData['result']['cases'] as $code => $case) {
			if(
				in_array($code, $skipped, TRUE) === FALSE and
				$case['isToFill']
			) {
				$toFill[] = $code;
			}
		}

		foreach($taxReturnData['declaration']['cases'] as $code => $case) {
			if($case['isToFill']) {
				$toFill[] = $code;
			}
		}

		return $toFill;

	}

	/**
	 * Le montant d'une liste de comptes, à droite de la ligne : plusieurs comptes de sens différents ne
	 * s'additionnent pas en un montant qui dirait quelque chose.
	 */
	protected static function getAmount(array $balances): ?int {
		return (count($balances) === 1) ? (int)round(abs(first($balances))) : NULL;
	}

	/**
	 * Un calcul changé ne se montre en euros à droite de la ligne que pour un montant : une surface, un
	 * effectif ou un texte se lisent dans la phrase.
	 */
	protected static function isAmount(string $code): bool {

		if(array_key_exists($code, DeclarationLib::CASES)) {
			return (DeclarationLib::CASES[$code][1] === DeclarationLib::AMOUNT);
		}

		if(Form2143_2026Lib::isDeclarationCase($code)) {
			return (Form2143_2026Lib::getDeclarationKind($code) === DeclarationLib::AMOUNT);
		}

		return (in_array($code, [...ResultLib::AREAS, ResultLib::WORKFORCE, ResultLib::VAT_LIABILITY], TRUE) === FALSE);

	}

	private static function control(string $code, ?string $case = NULL, ?string $key = NULL, Associate $associate = new Associate(), ?int $amount = NULL, mixed $gap = NULL): array {

		return [
			'code' => $code,
			'level' => self::CONTROLS[$code],
			'case' => $case,
			'key' => $key,
			'associate' => $associate,
			'amount' => $amount,
			'gap' => $gap,
		];

	}

}
?>
