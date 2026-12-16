<?php
namespace projection;

/**
 * Les sources qui préremplissent les lignes d'un prévisionnel, sans table : chacune se lit à chaque
 * affichage. Une source rend `source` (sa clé, que `ProjectionLine.source` retient), `amount` sur les
 * douze mois et `months`, le nombre de mois qu'elle couvre, plus ce que l'écran dit d'elle.
 *
 * Le secteur production et les ventes vivent dans la base commune, la comptabilité dans celle de la
 * structure : chaque source se lit par sa propre requête, et rien ne joint les deux bases.
 */
class SourceLib {

	const FORECAST = 'forecast';
	const SERIES = 'series';
	const SALES = 'sales';
	const ACCOUNTING = 'accounting';
	const AMORTIZATION = 'amortization';
	const DEDICATED_FUNDS = 'dedicated-funds';
	const LOANS = 'loans';
	const OPENING_BALANCE = 'opening-balance';
	const OPENING_PROJECTION = 'opening-projection';
	const OWNER_BANK = 'owner-bank';
	const VAT_PREVIOUS = 'vat-previous';
	const VAT_PREVIOUS_COMPUTED = 'vat-previous-computed';
	const VAT_PREVIOUS_PROJECTION = 'vat-previous-projection';

	/**
	 * Le total à payer d'une CA3 (ligne 32) ou d'une CA12A (ligne 41), la même case sur les deux, lu par elle et
	 * non par `TOTAL_DUE_FIELD` : dans une classe de formulaire, celle-ci commande le paiement et le contrôle de
	 * l'envoi, alors que le prévisionnel ne fait que lire le total, quel que soit le millésime.
	 */
	const DECLARATION_TOTAL_DUE_FIELD = '9992';

	/** L'ordre dans lequel une ligne essaie ses sources : la première disponible la préremplit. */
	public static function getKeys(string $line): array {

		if((ProjectionSetting::getDescription($line)['source'] ?? TRUE) === FALSE) {
			return [];
		}

		return match($line) {
			ProjectionLine::SALES => [self::FORECAST, self::SERIES, self::SALES, self::ACCOUNTING],
			ProjectionLine::DEPRECIATION => [self::AMORTIZATION, self::ACCOUNTING],
			ProjectionLine::DEDICATED_FUNDS_USE => [self::DEDICATED_FUNDS, self::ACCOUNTING],
			ProjectionLine::FINANCIAL_EXPENSES => [self::LOANS, self::ACCOUNTING],
			ProjectionLine::OPENING_BALANCE => [self::OPENING_PROJECTION, self::OPENING_BALANCE],
			ProjectionLine::OPERATOR_DRAWINGS, ProjectionLine::OPERATOR_CONTRIBUTIONS => [self::OWNER_BANK],
			ProjectionLine::VAT_PREVIOUS => [self::VAT_PREVIOUS, self::VAT_PREVIOUS_PROJECTION, self::VAT_PREVIOUS_COMPUTED],
			default => [self::ACCOUNTING]
		};

	}

	/**
	 * Les sources disponibles de chaque ligne du résultat et de la trésorerie, dans leur ordre, d'après ce
	 * que `ProjectionLib::prepare()` a déjà lu une fois pour toutes les lignes.
	 *
	 * @return array Par ligne, la liste de ses sources.
	 */
	public static function getByLines(Projection $eProjection): array {

		$eProjection->expects(['lines', 'forecastSource', 'seriesSource', 'salesSource', 'referenceTotals', 'reference', 'amortizationSource', 'dedicatedFundsSource', 'loansSource', 'openingBalanceSource', 'openingProjectionSource', 'ownerBankSource', 'vatPreviousSource', 'vatPreviousComputedSource', 'vatPreviousProjectionSource']);

		$sources = [];

		foreach([...$eProjection['lines'], ...array_keys(ProjectionSetting::TREASURY_LINES)] as $line) {

			$sources[$line] = [];

			foreach(self::getKeys($line) as $key) {

				$source = match($key) {
					self::FORECAST => $eProjection['forecastSource'],
					self::SERIES => $eProjection['seriesSource'],
					self::SALES => $eProjection['salesSource'],
					self::ACCOUNTING => ($eProjection['referenceTotals'] === NULL) ? NULL : [
						'source' => self::ACCOUNTING,
						'amount' => $eProjection['referenceTotals'][$line],
						'months' => $eProjection['reference']['months'],
					],
					self::AMORTIZATION => $eProjection['amortizationSource'],
					self::DEDICATED_FUNDS => $eProjection['dedicatedFundsSource'],
					self::LOANS => $eProjection['loansSource'],
					self::OPENING_BALANCE => $eProjection['openingBalanceSource'],
					self::OPENING_PROJECTION => $eProjection['openingProjectionSource'],
					self::OWNER_BANK => ($eProjection['ownerBankSource'] === NULL) ? NULL : $eProjection['ownerBankSource'][$line],
					self::VAT_PREVIOUS => $eProjection['vatPreviousSource'],
					self::VAT_PREVIOUS_COMPUTED => $eProjection['vatPreviousComputedSource'],
					self::VAT_PREVIOUS_PROJECTION => $eProjection['vatPreviousProjectionSource'],
				};

				if($source !== NULL) {
					$sources[$line][$key] = $source;
				}

			}

		}

		return $sources;

	}

	/**
	 * Le prévisionnel des ventes de la saison : la somme de ce que chaque espèce doit rapporter, à
	 * la quantité prévue, 0 pour une espèce sans quantité. Lu tel qu'il est enregistré, sans créer
	 * les lignes que l'écran de production ajoute à son ouverture. NULL sans aucune ligne pour la saison,
	 * ou quand le total vaut zéro : un prévisionnel qui ne porte que des prix, ou que des quantités, ne
	 * prévoit aucune vente, et la ligne passe à la source suivante (décision du 2026-10-20). Une structure
	 * qui ne prévoit vraiment aucune vente saisit 0 € sur la ligne. Une ligne retirée de la saison ne compte
	 * pas, comme dans les totaux de l'écran.
	 */
	public static function getForecast(\structure\Structure $eStructure, int $season, float $privateVatRate): ?array {

		$cForecast = \plant\ForecastLib::getReadOnlyByStructure($eStructure, $season, ['plant', 'unit', 'quantity', 'privatePrice', 'privatePart', 'proPrice', 'proPart']);

		if($cForecast->empty()) {
			return NULL;
		}

		$amount = 0.0;

		foreach($cForecast as $cForecastUnit) {
			foreach($cForecastUnit as $eForecast) {
				if($eForecast['quantity'] !== NULL) {
					$amount += $eForecast->getSales($eForecast['quantity'], $privateVatRate);
				}
			}
		}

		if(round($amount, 2) === 0.0) {
			return NULL;
		}

		return [
			'source' => self::FORECAST,
			'amount' => round($amount, 2),
			'months' => ProjectionSetting::MONTHS,
			'season' => $season,
		];

	}

	/**
	 * La TVA de la période close avant le début et versée pendant le prévisionnel, d'après sa déclaration
	 * enregistrée quand les bornes sont les siennes : la dette à payer (ligne 32 de la CA3, 41 de la CA12A),
	 * sinon le solde excédentaire (ligne 25 de la CA3, 30 de la CA12A), en négatif. NULL sans déclaration de
	 * cette période. Le total d'une CA12A est déjà net des acomptes versés (ligne 25).
	 *
	 * Porte aussi ce que la déclaration a décidé : `due`, le total à payer, `refunded`, le remboursement
	 * demandé, et `carried`, le report sur la suivante, le solde excédentaire étant la somme des deux.
	 */
	public static function getVatPrevious(\vat\Declaration $eDeclaration, array $previous): ?array {

		if(
			$eDeclaration->empty() or
			in_array($eDeclaration['cerfa'], [\vat\Declaration::CA3, \vat\Declaration::CA12A], TRUE) === FALSE or
			$eDeclaration['from'] !== $previous['from'] or
			$eDeclaration['to'] !== $previous['to']
		) {
			return NULL;
		}

		$data = $eDeclaration['data'];
		$cerfaClass = $eDeclaration->getCerfaClass();

		return [
			'source' => self::VAT_PREVIOUS,
			'amount' => round((float)$data[self::DECLARATION_TOTAL_DUE_FIELD] - (float)$data[$cerfaClass::REFUND_MAXIMUM_FIELD], 2),
			'months' => 0,
			'due' => (float)$data[self::DECLARATION_TOTAL_DUE_FIELD],
			'refunded' => (float)$data[$cerfaClass::REFUND_REQUESTED_FIELD],
			'carried' => (float)$data[$cerfaClass::CARRIED_CREDIT_FIELD],
			'eDeclaration' => $eDeclaration,
		];

	}

	/**
	 * Le solde d'ouverture d'une période enchaînée : la fin du prévisionnel précédent, préparé par
	 * `ProjectionLib::preparePrevious()`, recalée sur le réalisé quand sa comptabilité a des mois finis (décidé le
	 * 2026-11-01). `isActual` dit laquelle des deux.
	 */
	public static function getOpeningProjection(Projection $eProjectionPrevious): array {

		$eProjectionPrevious->expects(['treasury']);

		$isActual = ($eProjectionPrevious['treasury']['actual'] !== NULL);

		return [
			'source' => self::OPENING_PROJECTION,
			'amount' => $isActual ? $eProjectionPrevious['treasury']['actual']['end'] : $eProjectionPrevious['treasury']['end'],
			'months' => ProjectionSetting::MONTHS,
			'startDate' => $eProjectionPrevious['startDate'],
			'endDate' => $eProjectionPrevious['endDate'],
			'isActual' => $isActual,
		];

	}

	/**
	 * La TVA de la période close avant le début, d'après ce que le prévisionnel précédent en laisse à régler après
	 * sa fin (son `after`), sur le même calcul que son solde de fin, recalé quand il l'est. NULL quand aucune de ses
	 * périodes n'est `$previous`, un régime ou une fréquence qui changent n'ayant pas les mêmes périodes. Une
	 * période qui ne laisse rien à régler rend une source à zéro : le prévisionnel précédent le dit. Un prévisionnel
	 * qui ne commence pas sur une période de TVA en calcule encore une après `$previous`, à cheval sur le début de la
	 * suivante : `$previous` n'est alors pas sa dernière.
	 *
	 * Porte, comme une déclaration enregistrée, ce qui en est décidé (`TreasuryLib::getVatDecision()`) :
	 * `settlements`, la dette, l'excédent et le crédit remboursé chacun à son mois, `carried`, le crédit reporté
	 * sur la période suivante, et `deposits`, les acomptes qui restent à verser, ['AAAA-MM' => montant]. Le montant
	 * est la dette moins ce qui revient, net des acomptes comme le total d'une CA12A.
	 *
	 * @param array $previous `vat.previous` de la période enchaînée
	 */
	public static function getVatPreviousProjection(Projection $eProjectionPrevious, array $previous): ?array {

		$eProjectionPrevious->expects(['treasury']);

		$treasury = $eProjectionPrevious['treasury']['actual'] ?? $eProjectionPrevious['treasury'];
		$vatPayments = $treasury['vatPayments'];

		$period = ['from' => $previous['from'], 'to' => $previous['to']];

		if($vatPayments === NULL or in_array($period, $vatPayments['periods'], TRUE) === FALSE) {
			return NULL;
		}

		$settlements = [];
		$deposits = [];

		foreach($vatPayments['after'] as $after) {

			if($after['from'] !== $previous['from'] or $after['to'] !== $previous['to']) {
				continue;
			}

			if($after['type'] === 'deposit') {
				$deposits[$after['month']] = -$after['amount'];
			} else {
				$settlements[] = [$after['month'], $after['amount'], $after['type']];
			}

		}

		// `carried` est le report de la dernière période : celui d'une période suivie d'une autre s'y impute déjà
		$carried = ($vatPayments['carried'] !== NULL and end($vatPayments['periods']) === $period) ? $vatPayments['carried']['amount'] : 0.0;

		return [
			'source' => self::VAT_PREVIOUS_PROJECTION,
			'amount' => round(-array_sum(array_column($settlements, 1)) - $carried, 2),
			'months' => 0,
			'settlements' => $settlements,
			'carried' => $carried,
			'deposits' => $deposits,
			'startDate' => $eProjectionPrevious['startDate'],
			'endDate' => $eProjectionPrevious['endDate'],
		];

	}

	/**
	 * Le taux de TVA de chaque ligne dans l'exercice de référence : la TVA rattachée à ses comptes (4456 et
	 * 4457, par l'écriture qui la porte) sur leur montant hors taxes. NULL quand la ligne n'a pas de montant,
	 * pas de TVA rattachée, ou un taux qui n'en est pas un.
	 *
	 * @param array $vatByAccount [compte de l'écriture => TVA signée, au débit], `OperationLib::getVatByAccount()`
	 */
	public static function getReferenceVatRates(array $vatByAccount, array $partition, array $referenceTotals, array $lines): array {

		$vatByLine = [];

		foreach($vatByAccount as $accountLabel => $vat) {

			// Une immobilisation ou un tiers porte aussi de la TVA, qui ne fait aucune ligne du résultat
			if(in_array(substr((string)$accountLabel, 0, 1), ProjectionSetting::CLASSES, TRUE) === FALSE) {
				continue;
			}

			$line = ProjectionLib::getLineForAccount((string)$accountLabel, $partition);
			$vatByLine[$line] = ($vatByLine[$line] ?? 0.0) + $vat;

		}

		$rates = array_fill_keys($lines, NULL);

		foreach($vatByLine as $line => $vat) {

			$total = $referenceTotals[$line];

			if(array_key_exists($line, $rates) === FALSE or round($total, 2) === 0.0) {
				continue;
			}

			// La TVA d'une vente est au crédit, celle d'un achat au débit
			$signed = ProjectionSetting::LINES[$line]['product'] ? -$vat : $vat;
			$rate = round($signed / $total * 100, 2);

			if($rate > 0 and $rate <= 100) {
				$rates[$line] = $rate;
			}

		}

		return $rates;

	}

	/**
	 * Le total planifié de la saison : ce que rapporte la récolte que les séries gardent au plan, aux prix
	 * et aux parts du prévisionnel des ventes, comme le « Plan de culture » de son écran. Une série
	 * clôturée n'y compte que pour sa récolte déjà faite, ses semaines de récolte passées (décidé le
	 * 2026-12-01). Lu sans rien créer : une culture dont l'espèce n'a pas encore de ligne au prévisionnel
	 * n'a pas de prix et ne compte pas, là où l'écran de production lui crée sa ligne à l'ouverture. NULL
	 * sans prévisionnel ou sans culture pour la saison, ou quand le total vaut zéro. Des cultures qui ne
	 * rapportent rien, sans prix ou sans récolte gardée au plan, ne prévoient aucune vente, et la ligne
	 * passe à la source suivante. Une ligne retirée de la saison n'a pas de prix ici, et ses cultures
	 * ne comptent pas.
	 */
	public static function getSeries(\structure\Structure $eStructure, int $season, float $privateVatRate): ?array {

		$ccForecast = \plant\ForecastLib::getReadOnlyByStructure($eStructure, $season, ['plant', 'unit', 'privatePrice', 'privatePart', 'proPrice', 'proPart']);

		if($ccForecast->empty()) {
			return NULL;
		}

		$cccCultivation = \series\CultivationLib::getForForecast($eStructure, $season);

		if($cccCultivation->empty()) {
			return NULL;
		}

		$amount = 0.0;

		foreach($ccForecast as $plant => $cForecast) {

			foreach($cForecast as $unit => $eForecast) {

				if($cccCultivation->offsetExists($plant) and $cccCultivation[$plant]->offsetExists($unit)) {
					$amount += $eForecast->getSales(\plant\ForecastLib::calculateHarvestKept($cccCultivation[$plant][$unit]), $privateVatRate);
				}

			}

		}

		if(round($amount, 2) === 0.0) {
			return NULL;
		}

		return [
			'source' => self::SERIES,
			'amount' => round($amount, 2),
			'months' => ProjectionSetting::MONTHS,
			'season' => $season,
		];

	}

	/** Les ventes livrées des douze derniers mois révolus. */
	public static function getSales(\structure\Structure $eStructure, array $window): ?array {

		$turnover = \selling\AnalyzeLib::getStructureTurnoverBetween($eStructure, $window['startDate'], $window['endDate']);

		if($turnover === NULL) {
			return NULL;
		}

		return [
			'source' => self::SALES,
			'amount' => $turnover,
			'months' => ProjectionSetting::MONTHS,
		];

	}

	/**
	 * Les comptes de classe 7 que portent les articles vendus sur la période de référence : ils
	 * restent des ventes, quel que soit leur compte, et ne se comptent pas une seconde fois ailleurs.
	 */
	public static function getSalesAccounts(\structure\Structure $eStructure, array $reference): array {

		$accounts = \selling\AnalyzeLib::getStructureAccountNumbersBetween($eStructure, $reference['startDate'], $reference['endDate']);

		return array_values(array_filter($accounts, fn(string $account) => \account\AccountLabelLib::isFromClass($account, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS)));

	}

	/**
	 * Le solde de chaque compte de charge ou de produit sur la période de référence : l'exercice clos qu'elle
	 * est, ou ses mois lus par date d'écriture. Vide sans référence.
	 */
	public static function getReferenceOperations(array $reference): \Collection {

		if($reference['eFinancialYear']->notEmpty()) {
			return \journal\OperationLib::getTotalsByAccount($reference['eFinancialYear'], ProjectionSetting::CLASSES);
		} else if($reference['months'] > 0) {
			return \journal\OperationLib::getTotalsByAccountBetween($reference['startDate'], $reference['endDate'], ProjectionSetting::CLASSES);
		} else {
			return new \Collection();
		}

	}

	/**
	 * Le réalisé de la période de référence, ligne par ligne, produits en crédit moins débit et charges
	 * en débit moins crédit. NULL quand la référence ne porte aucune écriture de charge ni de produit :
	 * une comptabilité vide n'est pas une source à zéro.
	 *
	 * @param \Collection $cOperation Les soldes de la référence (`getReferenceOperations()`)
	 * @param array $partition Le préfixe de compte vers sa ligne (`ProjectionLib::getPartition()`)
	 */
	public static function getReferenceTotals(\Collection $cOperation, array $partition): ?array {

		if($cOperation->empty()) {
			return NULL;
		}

		// Toutes les lignes, y compris celles qu'un plan vide de ses comptes et qui valent alors zéro
		$totals = array_fill_keys(array_keys(ProjectionSetting::LINES), 0.0);

		foreach($cOperation as $eOperation) {

			$line = ProjectionLib::getLineForAccount($eOperation['accountLabel'], $partition);
			$sign = ProjectionSetting::LINES[$line]['product'] ? -1 : 1;

			$totals[$line] = round($totals[$line] + $sign * $eOperation['total'], 2);

		}

		return $totals;

	}

	/**
	 * Le solde de chaque compte de charge ou de produit de la référence, mois par mois, en une requête :
	 * l'exercice clos qu'elle est, ou ses mois lus par date d'écriture sur les exercices qui la recoupent.
	 * Le mois est celui de la date d'écriture dans les deux régimes : la date du paiement en trésorerie,
	 * celle de la facture à l'engagement (CL-40). Vide sans référence.
	 *
	 * @param \Collection $cFinancialYearReference Les exercices que la référence recoupe
	 * @return array [accountLabel => ['AAAA-MM' => total]]
	 */
	public static function getReferenceMonths(array $reference, \Collection $cFinancialYearReference): array {

		if($reference['eFinancialYear']->notEmpty()) {
			return \journal\OperationLib::getTotalsByAccountAndMonth($reference['eFinancialYear'], ProjectionSetting::CLASSES);
		} else if($reference['months'] > 0) {
			return \journal\OperationLib::getTotalsByAccountAndMonthBetween($reference['startDate'], $reference['endDate'], ProjectionSetting::CLASSES, $cFinancialYearReference);
		} else {
			return [];
		}

	}

	/**
	 * Ce que chaque ligne a fait chaque mois civil de la référence, dans le sens de `getReferenceTotals()`,
	 * et à part les charges financières hors intérêts des emprunts, que l'échéancier ne porte pas
	 * (`getFinancialExpensesOutsideLoans()`). Un mois sans écriture vaut zéro.
	 *
	 * @param array $operationsByMonth Les soldes mois par mois (`getReferenceMonths()`)
	 * @param array $partition Le préfixe de compte vers sa ligne (`ProjectionLib::getPartition()`)
	 * @return array Les clés `lines`, ligne vers [1..12 => montant], et `financialExpensesOutsideLoans`, [1..12 => montant].
	 */
	public static function getReferenceProfiles(array $operationsByMonth, array $partition, string $plan): array {

		$empty = array_fill(1, 12, 0.0);

		$lines = array_fill_keys(array_keys(ProjectionSetting::LINES), $empty);
		$financialExpensesOutsideLoans = $empty;

		foreach($operationsByMonth as $accountLabel => $months) {

			$line = ProjectionLib::getLineForAccount((string)$accountLabel, $partition);
			$sign = ProjectionSetting::LINES[$line]['product'] ? -1 : 1;

			$isFinancialExpenseOutsideLoans = (
				$line === ProjectionLine::FINANCIAL_EXPENSES and
				\account\AccountLabelLib::isLoanInterest((string)$accountLabel, $plan) === FALSE
			);

			foreach($months as $month => $total) {

				$calendarMonth = (int)substr($month, 5, 2);

				$lines[$line][$calendarMonth] += $sign * $total;

				if($isFinancialExpenseOutsideLoans) {
					$financialExpensesOutsideLoans[$calendarMonth] += $total;
				}

			}

		}

		return [
			'lines' => $lines,
			'financialExpensesOutsideLoans' => $financialExpensesOutsideLoans,
		];

	}

	/**
	 * Ce que les ventes livrées des douze derniers mois révolus ont fait chaque mois civil, et les mois
	 * qu'elles couvrent : depuis la première vente quand elle tombe dans la fenêtre, puisqu'un mois d'avant
	 * Ouvretaferme n'est pas un mois sans vente (CL-04). NULL sans vente livrée.
	 *
	 * @return array Les clés `amounts`, [1..12 => montant], et `covered`, les mois civils couverts.
	 */
	public static function getSalesProfile(\structure\Structure $eStructure, array $window): ?array {

		$turnover = \selling\AnalyzeLib::getStructureTurnoverByMonthBetween($eStructure, $window['startDate'], $window['endDate']);

		if($turnover['firstDate'] === NULL) {
			return NULL;
		}

		$amounts = array_fill(1, 12, 0.0);

		foreach($turnover['months'] as $month => $value) {
			$amounts[(int)substr($month, 5, 2)] += $value;
		}

		return [
			'amounts' => $amounts,
			'covered' => ProjectionLib::getCovered($turnover['firstDate'], $window['endDate']),
		];

	}

	/**
	 * La simulation des amortissements sur les douze mois, quand ils coïncident avec un exercice : celui
	 * qui existe, ou celui qui suit le dernier, que la simulation fabrique. Sur un exercice d'une autre
	 * durée, la simulation dirait la dotation d'un autre nombre de mois, et rien ne se proratise. Au
	 * livre des recettes, aucune dotation ne s'enregistre.
	 */
	public static function getAmortization(\Collection $cFinancialYear, string $startDate, string $endDate): ?array {

		$eFinancialYearPeriod = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['startDate'] === $startDate, limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYearPeriod->notEmpty()) {

			if($eFinancialYearPeriod['endDate'] !== $endDate or $eFinancialYearPeriod->isCashReceipts()) {
				return NULL;
			}

			$projection = \asset\AmortizationLib::getProjection($eFinancialYearPeriod, 1, $eFinancialYearPeriod['endDate']);
			$index = 0;

		} else {

			$eFinancialYearLast = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] === ProjectionLib::getEve($startDate), limit: 1, default: new \financialYear\FinancialYear());

			if($eFinancialYearLast->empty() or $eFinancialYearLast->isCashReceipts()) {
				return NULL;
			}

			$projection = \asset\AmortizationLib::getProjection($eFinancialYearLast, 2, $eFinancialYearLast['endDate']);
			$index = 1;

		}

		$eFinancialYearSimulated = $projection['periods'][$index];

		if($eFinancialYearSimulated['startDate'] !== $startDate or $eFinancialYearSimulated['endDate'] !== $endDate) {
			return NULL;
		}

		return [
			'source' => self::AMORTIZATION,
			'amount' => round($projection['totals'][$index], 2),
			'months' => ProjectionSetting::MONTHS,
			'eFinancialYear' => $eFinancialYearSimulated,
		];

	}

	/**
	 * Le solde créditeur des fonds dédiés à la veille du prévisionnel, sur l'exercice qui contient cette
	 * veille, à-nouveaux compris : l'à-nouveau reporte le solde d'un exercice au suivant, si bien que
	 * sommer plusieurs exercices le compterait plusieurs fois. Un solde débiteur ou nul donne zéro.
	 */
	public static function getDedicatedFunds(\Collection $cFinancialYear, string $startDate): ?array {

		$eve = ProjectionLib::getEve($startDate);

		$eFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= $eve and $e['endDate'] >= $eve), limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$cOperation = \journal\OperationLib::getTotalsByAccount($eFinancialYear, [ProjectionSetting::DEDICATED_FUNDS_CLASS], $eve);
		$balance = -1 * $cOperation->sum('total');

		return [
			'source' => self::DEDICATED_FUNDS,
			'amount' => ($balance > 0) ? round($balance, 2) : 0.0,
			'months' => ProjectionSetting::MONTHS,
			'date' => $eve,
		];

	}

	/**
	 * Les intérêts des échéances datées dans les douze mois, tous emprunts confondus, envisagés compris (Q3),
	 * plus le reste des charges financières, tiré de la référence (Q2, « Échéancier + autres 66 ») : le
	 * tableau d'amortissement ne porte ni les agios ni les escomptes. `byMonth` garde ce que les emprunts
	 * font chaque mois, que la trésorerie lira. NULL sans emprunt saisi ; des emprunts sans échéance dans la
	 * période donnent une source à zéro, prise telle quelle (CL-06).
	 *
	 * @param array|null $accounting Le reste des charges financières (`getFinancialExpensesOutsideLoans()`)
	 */
	public static function getLoans(\Collection $cLoan, string $startDate, string $endDate, ?array $accounting): ?array {

		if($cLoan->empty()) {
			return NULL;
		}

		$byMonth = \loan\ScheduleLib::getByMonths($cLoan, $startDate, $endDate);
		$interest = round(array_sum(array_column($byMonth, 'interest')), 2);

		return [
			'source' => self::LOANS,
			'amount' => ($accounting === NULL) ? $interest : round($interest + $accounting['amount'], 2),
			// L'échéancier couvre toujours la période, la part comptable seulement les mois de sa référence : la ligne le signale comme les autres
			'months' => ($accounting === NULL) ? ProjectionSetting::MONTHS : min(ProjectionSetting::MONTHS, $accounting['months']),
			'interest' => $interest,
			'accounting' => $accounting,
			'byMonth' => $byMonth,
		];

	}

	/**
	 * Les charges financières de la référence hors intérêts des emprunts, d'après le plan qui les a écrites :
	 * les comptes d'intérêts sont ceux que le tableau d'amortissement remplace
	 * (`AccountLabelLib::isLoanInterest()`). Rendues comme la source comptable, NULL sans référence.
	 *
	 * @param \Collection $cOperation Les soldes de la référence (`getReferenceOperations()`)
	 * @param array $partition Le préfixe de compte vers sa ligne (`ProjectionLib::getPartition()`)
	 */
	public static function getFinancialExpensesOutsideLoans(\Collection $cOperation, array $partition, array $reference, string $plan): ?array {

		if($cOperation->empty()) {
			return NULL;
		}

		$amount = 0.0;

		foreach($cOperation as $eOperation) {

			$accountLabel = $eOperation['accountLabel'];

			if(ProjectionLib::getLineForAccount($accountLabel, $partition) !== ProjectionLine::FINANCIAL_EXPENSES) {
				continue;
			}

			if(\account\AccountLabelLib::isLoanInterest($accountLabel, $plan) === FALSE) {
				$amount += $eOperation['total'];
			}

		}

		return [
			'source' => self::ACCOUNTING,
			'amount' => round($amount, 2),
			'months' => $reference['months'],
		];

	}

	/**
	 * La comptabilité porte-t-elle des emprunts : un solde créditeur des 164 à la veille du prévisionnel
	 * (`getBalanceAtEve()`). Seul le fait se lit (CL-02) : un solde ne dit ni le taux ni les échéances, aucun
	 * montant ne s'en déduit.
	 *
	 * @param array|null $balanceYears Les exercices de la veille (`getBalanceYears()`)
	 */
	public static function hasLoansInAccounting(?array $balanceYears): bool {

		$balance = self::getBalanceAtEve($balanceYears, [\account\AccountSetting::BANK_LOANS_CLASS]);

		return ($balance !== NULL and round(-1 * $balance['amount'], 2) > 0);

	}

	/**
	 * Ce que la structure a en banque et en caisse à la veille du prévisionnel (R27), lu comme un solde de
	 * comptes de trésorerie, découvert compris (CL-29). Un premier exercice tenu dans OTF n'a pas de veille à
	 * lire : quand il ouvre la période, ses à-nouveaux en banque sont l'ouverture. NULL sans l'un ni l'autre :
	 * le solde se saisit alors (CL-26, CL-27).
	 *
	 * @param array|null $balanceYears Les exercices de la veille (`getBalanceYears()`)
	 */
	public static function getOpeningBalance(\Collection $cFinancialYear, string $startDate, ?array $balanceYears): ?array {

		$balance = self::getBalanceAtEve($balanceYears, \overview\AnalysisLib::TREASURY_ACCOUNTS);

		if($balance === NULL or $balance['operations'] === 0) {

			$eFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['startDate'] === $startDate, limit: 1, default: new \financialYear\FinancialYear());
			$amount = $eFinancialYear->empty() ? NULL : \journal\OperationLib::getOpeningTreasury($eFinancialYear);

			if($amount === NULL) {
				return NULL;
			}

			$balance = ['amount' => $amount, 'date' => ProjectionLib::getEve($startDate)];

		}

		return [
			'source' => self::OPENING_BALANCE,
			'amount' => $balance['amount'],
			'months' => ProjectionSetting::MONTHS,
			'date' => $balance['date'],
		];

	}

	/**
	 * Les exercices sur lesquels se lit un solde à la veille du prévisionnel : celui qui contient cette veille,
	 * à-nouveaux compris, ou le dernier qui la précède. Une veille à venir se lit à aujourd'hui, sur l'exercice
	 * qui contient aujourd'hui (CL-28, CL-56).
	 *
	 * Un exercice sans à-nouveaux (le précédent n'est pas encore clos, ou l'a été sans report) ne porte que
	 * les mouvements de l'année : le solde de fin de l'exercice précédent s'y ajoute, comme l'aurait fait le
	 * report. Les à-nouveaux se cherchent ici une fois, pour tous les soldes de la même veille.
	 *
	 * @return array|null Les clés `eFinancialYear`, `date`, le jour du solde, et `eFinancialYearPrevious`,
	 * l'exercice dont la fin s'ajoute, vide quand aucun ne précède ou que les à-nouveaux portent déjà sa fin. NULL sans exercice qui
	 * contient ou précède la veille, ou aujourd'hui quand la veille est à venir.
	 */
	public static function getBalanceYears(\Collection $cFinancialYear, string $startDate): ?array {

		// Une veille à venir se lit à aujourd'hui, y compris quand elle tombe dans un exercice déjà ouvert qui commence après aujourd'hui (CL-56)
		$day = min(ProjectionLib::getEve($startDate), \Clock::date());

		// Les exercices viennent du plus récent au plus ancien : le premier qui commence avant ce jour le contient ou le précède
		$eFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['startDate'] <= $day, limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$eFinancialYearPrevious = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] < $eFinancialYear['startDate'], limit: 1, default: new \financialYear\FinancialYear());

		// Les à-nouveaux se cherchent dans l'exercice qu'ils ouvrent : sans cette borne, leur date seule, qui
		// n'est pas indexée, fait parcourir toutes les écritures de la structure
		if(
			$eFinancialYearPrevious->notEmpty() and
			\journal\OperationLib::applyOpening(\journal\Operation::model()->whereFinancialYear($eFinancialYear), $eFinancialYear)->exists()
		) {
			$eFinancialYearPrevious = new \financialYear\FinancialYear();
		}

		return [
			'eFinancialYear' => $eFinancialYear,
			'date' => min($day, $eFinancialYear['endDate']),
			'eFinancialYearPrevious' => $eFinancialYearPrevious,
		];

	}

	/**
	 * Le solde, débit moins crédit, des comptes de ces classes à la veille du prévisionnel, sur les exercices
	 * de `getBalanceYears()` : la date rendue est celle du solde.
	 *
	 * @param array|null $balanceYears Les exercices de la veille (`getBalanceYears()`)
	 * @return array|null Les clés `amount`, `date` et `operations`, le nombre de lignes lues. NULL sans
	 * exercice à lire.
	 */
	public static function getBalanceAtEve(?array $balanceYears, array $classes): ?array {

		if($balanceYears === NULL) {
			return NULL;
		}

		$cOperation = \journal\OperationLib::getTotalsByAccount($balanceYears['eFinancialYear'], $classes, $balanceYears['date']);

		$amount = $cOperation->sum('total');
		$operations = $cOperation->sum('operations');

		if($balanceYears['eFinancialYearPrevious']->notEmpty()) {

			$cOperationPrevious = \journal\OperationLib::getTotalsByAccount($balanceYears['eFinancialYearPrevious'], $classes);

			$amount += $cOperationPrevious->sum('total');
			$operations += $cOperationPrevious->sum('operations');

		}

		return [
			'amount' => round($amount, 2),
			'date' => $balanceYears['date'],
			'operations' => $operations,
		];

	}

	/**
	 * Ce que l'exploitant et les associés ont prélevé et apporté par la banque sur la période de référence
	 * (R31, CL-35), une source par ligne : le montant et ce qu'il fait chaque mois civil, que la ligne prend
	 * pour profil. Le net des comptes 108 et 455 ne s'emploie pas : il compte la part privée des charges et
	 * ce que l'exploitant paie de sa poche, qui ne passent pas par la banque. NULL sans référence.
	 *
	 * Une ligne sans aucune écriture n'a pas de source, comme le solde d'ouverture sans écriture (CL-27) : la
	 * référence ne dit rien de ce sens, elle ne dit pas zéro, et les prélèvements d'une structure
	 * individuelle restent alors à saisir (R31).
	 *
	 * Une rémunération passée en 644 ou 646 contre le 455 sort déjà de la banque par sa ligne du résultat
	 * (CL-55) : les prélèvements en retirent ce qu'elle a porté au 455, pour ne pas compter deux fois la
	 * même somme quand le 455 est ensuite payé par la banque.
	 *
	 * @param \Collection $cFinancialYearReference Les exercices que la référence recoupe
	 * @return array|null Par ligne, sa source et `profile`, [1..12 => montant], ou NULL pour une ligne sans écriture.
	 */
	public static function getOwnerBank(array $reference, \Collection $cFinancialYearReference): ?array {

		if($reference['months'] === 0) {
			return NULL;
		}

		$totals = \journal\OperationLib::getOwnerBankByMonthBetween($reference['startDate'], $reference['endDate'], $cFinancialYearReference);

		$sources = [];

		foreach([ProjectionLine::OPERATOR_DRAWINGS => \journal\Operation::DEBIT, ProjectionLine::OPERATOR_CONTRIBUTIONS => \journal\Operation::CREDIT] as $line => $type) {

			if($totals[$type] === []) {
				$sources[$line] = NULL;
				continue;
			}

			$profile = array_fill(1, 12, 0.0);

			foreach($totals[$type] as $month => $total) {
				$profile[(int)substr($month, 5, 2)] += $total;
			}

			$amount = round(array_sum($profile), 2);

			// La référence ne dit pas quelle part de la rémunération portée au 455 a été payée : elle se retire en entier, sans rendre la ligne négative
			if($line === ProjectionLine::OPERATOR_DRAWINGS) {
				$remuneration = \journal\OperationLib::getAssociateRemunerationBetween($reference['startDate'], $reference['endDate'], $cFinancialYearReference, ProjectionSetting::LINES[ProjectionLine::OPERATOR_REMUNERATION]['prefixes']);
				$amount = max(round($amount - $remuneration, 2), 0.0);
			}

			$sources[$line] = [
				'source' => self::OWNER_BANK,
				'amount' => $amount,
				'months' => $reference['months'],
				'profile' => $profile,
			];

		}

		return $sources;

	}

}
?>
