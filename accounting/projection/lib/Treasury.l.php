<?php
namespace projection;

/**
 * La trésorerie du prévisionnel, mois par mois (lot 3). Elle se calcule à la lecture, comme le résultat dont
 * elle reprend les lignes qui passent en banque : seuls le solde d'ouverture, les flux qui ne font pas le
 * résultat (apports, prélèvements, subventions d'investissement) et la TVA d'avant la période se saisissent.
 * Ses lignes restent hors taxes ; la TVA d'une CA3 ou d'une CA12A y entre par deux rangs à part. Les
 * investissements prévus (R32) y sortent, hors du résultat.
 */
class TreasuryLib {

	/**
	 * Les rangs de l'onglet Trésorerie, dans l'ordre de la planche : en banque au début, ce qui rentre, ce
	 * qui sort, en banque à la fin. Chaque mois finit sur ce qu'il avait au début, plus ce qui rentre, moins
	 * ce qui sort (R30), et le premier commence sur le solde d'ouverture, zéro tant qu'il n'est pas saisi.
	 *
	 * Une ligne hors banque n'y entre jamais (R7, CL-31). Une ligne de flux qui vaut zéro sur l'année sans
	 * avoir été saisie ne s'y montre pas, sauf celles que l'écran demande (`ProjectionLib::isAsked()`). Les
	 * échéances des emprunts sortent capital et intérêts compris (CL-33), et les intérêts quittent alors les
	 * charges financières, qui n'en gardent que le reste (R29, CL-32).
	 *
	 * Pour une CA3 ou une CA12A (`vat.isComputed`), deux rangs signés suivent ce qui sort : la TVA des flux du mois et ce
	 * qui est versé à l'État ou remboursé par lui (`getVatPayments()`). Les totaux de ce qui rentre et de ce
	 * qui sort restent hors taxes, les soldes, le mois le plus bas et les barres comptent la TVA.
	 *
	 * Pose `treasury` : `rows`, chacun avec `type` (opening, line, released, loans, investments, in, out,
	 * vatFlows, vatPayments, closing), sa
	 * ligne pour un rang de ligne, `months` ['AAAA-MM' => montant] et `value`, et sur les charges
	 * financières `isOutsideLoans` quand l'échéancier en a retiré les intérêts ; `startByMonth`,
	 * `endByMonth`, `negativeMonths`, `lowest` (le premier mois au plus bas, ['month', 'amount'], NULL quand il ne passe pas sous la fin de période), `bars`
	 * (l'échelle et la part de chaque mois au-dessus ou au-dessous de zéro) et la largeur des montants.
	 */
	public static function prepare(Projection $eProjection): void {

		$eProjection->expects(['months', 'cProjectionLine', 'cProjectionLineTreasury', 'loansSource', 'investmentsByMonth']);

		$months = $eProjection['months'];
		$cProjectionLineTreasury = $eProjection['cProjectionLineTreasury'];
		$byMonth = ($eProjection['loansSource'] === NULL) ? NULL : $eProjection['loansSource']['byMonth'];

		$eProjectionLineOpening = $cProjectionLineTreasury[ProjectionLine::OPENING_BALANCE];

		$rowsIn = [];
		$rowsOut = [];

		foreach($eProjection['cProjectionLine'] as $eProjectionLine) {

			if($eProjectionLine['bank'] === FALSE) {
				continue;
			}

			$lineMonths = $eProjectionLine['months'];

			if(
				$eProjectionLine['line'] === ProjectionLine::FINANCIAL_EXPENSES and
				$byMonth !== NULL and
				$lineMonths !== NULL
			) {
				$lineMonths = array_map(fn(string $month) => round($lineMonths[$month] - $byMonth[$month]['interest'], 2), array_combine($months, $months));
			}

			$row = self::getLineRow($eProjection, $eProjectionLine, $lineMonths);

			if($row === NULL) {
				continue;
			}

			$row['isOutsideLoans'] = ($eProjectionLine['line'] === ProjectionLine::FINANCIAL_EXPENSES and $byMonth !== NULL);

			if($eProjectionLine['product']) {
				$rowsIn[] = $row;
			} else {
				$rowsOut[] = $row;
			}

		}

		if($byMonth !== NULL) {
			$rowsIn[] = self::getComputedRow('released', array_map(fn(string $month) => $byMonth[$month]['released'], array_combine($months, $months)));
		}

		foreach([ProjectionLine::OPERATOR_CONTRIBUTIONS, ProjectionLine::INVESTMENT_GRANTS] as $line) {
			$rowsIn[] = self::getLineRow($eProjection, $cProjectionLineTreasury[$line], $cProjectionLineTreasury[$line]['months']);
		}

		if($byMonth !== NULL) {
			$rowsOut[] = self::getComputedRow('loans', array_map(fn(string $month) => round($byMonth[$month]['interest'] + $byMonth[$month]['principal'], 2), array_combine($months, $months)));
		}

		$rowsOut[] = self::getLineRow($eProjection, $cProjectionLineTreasury[ProjectionLine::OPERATOR_DRAWINGS], $cProjectionLineTreasury[ProjectionLine::OPERATOR_DRAWINGS]['months']);
		$rowsOut[] = self::getComputedRow('investments', $eProjection['investmentsByMonth']);

		$rowsIn = array_values(array_filter($rowsIn, fn(?array $row) => $row !== NULL));
		$rowsOut = array_values(array_filter($rowsOut, fn(?array $row) => $row !== NULL));

		$in = self::sum($rowsIn, $months);
		$out = self::sum($rowsOut, $months);

		$rowsVat = [];
		$vatPayments = NULL;

		if($eProjection['vat']['isComputed']) {

			$vatFlows = self::getVatFlows($eProjection);
			$vatPayments = self::getVatPayments($eProjection, $vatFlows);

			$rowsVat[] = self::getComputedRow('vatFlows', $vatFlows);
			$rowsVat[] = self::getComputedRow('vatPayments', $vatPayments['months']);

		}

		$vat = self::sum($rowsVat, $months);

		$startByMonth = [];
		$endByMonth = [];
		$running = $eProjectionLineOpening['value'] ?? 0.0;

		foreach($months as $month) {
			$startByMonth[$month] = round($running, 2);
			$running += $in[$month] - $out[$month] + $vat[$month];
			$endByMonth[$month] = round($running, 2);
		}

		$rows = [
			['type' => 'opening', 'eProjectionLine' => $eProjectionLineOpening, 'months' => $startByMonth, 'value' => $eProjectionLineOpening['value']],
			...$rowsIn,
			self::getComputedRow('in', $in),
			...$rowsOut,
			self::getComputedRow('out', $out),
			...$rowsVat,
			self::getComputedRow('closing', $endByMonth),
		];

		$lowest = NULL;

		foreach($endByMonth as $month => $amount) {

			if($lowest === NULL or round($amount) < round($lowest['amount'])) {
				$lowest = ['month' => $month, 'amount' => $amount];
			}

		}

		// Un plus bas qui ne descend pas sous la fin de période n'apprend rien qu'elle ne dise, comme celui d'un prévisionnel vide
		if(round($lowest['amount']) >= round($endByMonth[end($months)])) {
			$lowest = NULL;
		}

		$values = [];

		foreach($rows as $row) {
			$values = array_merge($values, array_values($row['months']), [$row['value'] ?? 0.0]);
		}

		$monthsWidth = ProjectionLib::getAmountsWidth($values);

		$eProjection['treasury'] = [
			'rows' => $rows,
			'startByMonth' => $startByMonth,
			'endByMonth' => $endByMonth,
			'end' => $endByMonth[end($months)],
			'negativeMonths' => array_keys(array_filter($endByMonth, fn(float $amount) => round($amount) < 0)),
			'lowest' => $lowest,
			'bars' => self::getBars($endByMonth),
			'monthsWidth' => $monthsWidth,
			'isMonthsWide' => ($monthsWidth > ProjectionSetting::MONTHS_AMOUNT_WIDTH),
			'vatPayments' => $vatPayments,
		];

	}

	/**
	 * Le réalisé en face du prévu (R33) : chaque mois fini montre ce que la banque et la caisse ont vu passer,
	 * rangé dans les rangs du prévu, et le solde des mois qui restent repart du solde réel du dernier mois fini
	 * avec les flux prévus (recalage, CL-08). Le prévu (`rows`, `endByMonth`, `end`, `lowest`, `bars`) ne change
	 * pas : le réalisé se pose à côté, dans `treasury['actual']`, calculé sur `actualSource` (`getActualSource()`).
	 *
	 * Le premier mois part du solde des livres (`openingBalanceSource`), et non du solde saisi : un écart entre
	 * les deux entre dans l'écart de fin (CL-76). Sans solde des livres, il part du solde saisi, le seul chiffre
	 * qu'on ait. « Autres mouvements » prend ce que la banque a vu passer sans qu'un rang le prévoie, si bien que
	 * le solde réel est celui de la banque.
	 *
	 * Pose `treasury['currentMonth']`, le mois en cours quand la période le contient et que la structure tient sa
	 * comptabilité, et `treasury['actual']`, NULL sans mois fini : `months` (les mois finis), `monthsPlanned` (ceux
	 * qui restent au prévu, dont toujours le mois en cours, qui n'est pas fini), `lastClosed`, `endReal` (en banque à
	 * la fin du dernier mois fini, le jour `endRealDate`), `endGap` (son écart au prévu), `rows` (les rangs du prévu,
	 * plus ceux que le réalisé ajoute, le réalisé sur les mois finis et le prévu ensuite, chacun avec son `cumul`),
	 * `drivers` (« Ce qui a le plus pesé »), `startByMonth`, `endByMonth`, `end` (la fin de période recalée), `lowest`
	 * (le plus bas d'ici la fin, NULL s'il ne descend pas sous `endReal` ou s'il tombe au dernier mois, où il est
	 * `end`), `bars` (chaque mois avec `isFuture`), la largeur des montants et `vatPayments`, ce qui part à l'État
	 * ou en revient recalculé sur les flux de TVA du réalisé, de la forme de `getVatPayments()` (NULL sans TVA
	 * calculée).
	 */
	public static function prepareActual(Projection $eProjection): void {

		$eProjection->expects(['hasAccounting', 'months', 'treasury', 'openingBalanceSource', 'actualSource']);

		$currentMonth = substr(\Clock::date(), 0, 7);

		$eProjection['treasury']['currentMonth'] = ($eProjection['hasAccounting'] and in_array($currentMonth, $eProjection['months'], TRUE)) ? $currentMonth : NULL;

		$actualSource = $eProjection['actualSource'];

		$eProjection['treasury']['actual'] = ($actualSource === NULL) ? NULL : self::getActual($eProjection, $actualSource['closed'], $actualSource['effects'], $actualSource['bank']);

	}

	/**
	 * Ce que la banque et la caisse ont vu passer pendant les mois finis de la période, pour `prepareActual()`.
	 * Un mois est fini quand il précède le mois en cours, qu'un exercice le couvre et que la banque a une écriture
	 * ce mois-là ou après : des livres arrêtés en juin laissent juillet au prévu (CL-77).
	 *
	 * Chaque contrepartie d'une écriture de banque va dans son rang par son compte (`ACTUAL_PREFIXES`). Un
	 * règlement de tiers lettré se remplace par les comptes de sa facture (`LetteringLib::getSettledCounterparts()`),
	 * à l'engagement seulement, le lettrage n'existant pas en trésorerie.
	 *
	 * @param array $partition Le préfixe de compte vers sa ligne, dans le plan de la période
	 * @return array|null `closed` (les mois finis), `effects` ([rang => ['AAAA-MM' => effet sur le solde]]) et
	 * `bank` (['AAAA-MM' => mouvement net de la banque et de la caisse]). NULL sans comptabilité, quand la période
	 * commence au mois en cours ou après, sans exercice qui la recoupe, ou sans mois fini.
	 */
	public static function getActualSource(Projection $eProjection, \Collection $cFinancialYear, array $partition): ?array {

		$eProjection->expects(['hasAccounting', 'months', 'startDate', 'endDate', 'loansSource']);

		$months = $eProjection['months'];
		$currentMonth = substr(\Clock::date(), 0, 7);

		if($eProjection['hasAccounting'] === FALSE or $months[0] >= $currentMonth) {
			return NULL;
		}

		$cFinancialYearPeriod = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= $eProjection['endDate'] and $e['endDate'] >= $eProjection['startDate']));

		if($cFinancialYearPeriod->empty()) {
			return NULL;
		}

		$cOperation = \journal\OperationLib::getTreasuryCounterpartsByMonthBetween(
			$eProjection['startDate'],
			min($eProjection['endDate'], ProjectionLib::getEve($currentMonth.'-01')),
			$cFinancialYearPeriod,
			$cFinancialYearPeriod->find(fn(\financialYear\FinancialYear $e) => $e->isAccrualEnabled())
		);

		$bank = array_fill_keys($months, 0.0);
		$groups = [];

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \overview\AnalysisLib::TREASURY_ACCOUNTS)) {
				$bank[$eOperation['month']] += $eOperation->getSignedAmount();
			} else if($eOperation['settledLettering'] !== NULL) {
				$key = \journal\LetteringLib::getGroupKey($eOperation['settledFinancialYear'], $eOperation['settledLettering'], $eOperation['accountLabel'], $eOperation['settledThirdParty']);
				$groups[$key] = [
					'financialYear' => $eOperation['settledFinancialYear'],
					'lettering' => $eOperation['settledLettering'],
				];
			}

		}

		$closed = self::getClosedMonths($months, $currentMonth, $cFinancialYearPeriod, $cOperation);

		if($closed === []) {
			return NULL;
		}

		$settled = \journal\LetteringLib::getSettledCounterparts($cFinancialYearPeriod, $groups);

		$effects = [];

		foreach($cOperation as $eOperation) {

			if(in_array($eOperation['month'], $closed, TRUE) === FALSE) {
				continue;
			}

			$effect = -1 * $eOperation->getSignedAmount();

			$key = ($eOperation['settledLettering'] === NULL) ? NULL : \journal\LetteringLib::getGroupKey($eOperation['settledFinancialYear'], $eOperation['settledLettering'], $eOperation['accountLabel'], $eOperation['settledThirdParty']);

			if($key !== NULL and array_key_exists($key, $settled)) {
				foreach($settled[$key] as $accountLabel => $share) {
					self::addEffect($effects, $eProjection, $partition, (string)$accountLabel, FALSE, $eOperation['month'], $effect * $share);
				}
			} else {
				self::addEffect($effects, $eProjection, $partition, $eOperation['accountLabel'], $eOperation['isLoan'], $eOperation['month'], $effect);
			}

		}

		return [
			'closed' => $closed,
			'effects' => $effects,
			'bank' => $bank,
		];

	}

	/**
	 * Les mois finis, du premier de la période au dernier qui précède le mois en cours, qu'un exercice couvre
	 * et qui ne vient pas après la dernière écriture en banque de la période (CL-77). Vide sans aucune.
	 */
	private static function getClosedMonths(array $months, string $currentMonth, \Collection $cFinancialYearPeriod, \Collection $cOperation): array {

		$lastMonth = NULL;

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \overview\AnalysisLib::TREASURY_ACCOUNTS)) {
				$lastMonth = max($lastMonth ?? $eOperation['month'], $eOperation['month']);
			}

		}

		if($lastMonth === NULL) {
			return [];
		}

		$closed = [];

		foreach($months as $month) {

			$isCovered = $cFinancialYearPeriod->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= $month.'-01' and substr($e['endDate'], 0, 7) >= $month), limit: 1, default: new \financialYear\FinancialYear())->notEmpty();

			// Les mois finis se suivent depuis le début : le solde réel d'un mois se lit sur celui d'avant
			if($month >= $currentMonth or $month > $lastMonth or $isCovered === FALSE) {
				break;
			}

			$closed[] = $month;

		}

		return $closed;

	}

	/**
	 * Ce qu'une contrepartie de la banque fait au solde, ajouté au rang où le réalisé la range : la ligne du
	 * résultat d'une charge ou d'un produit qui passe en banque, sinon « Autres mouvements » comme tout ce que
	 * le prévisionnel ne prévoit pas. Les intérêts payés avec une échéance d'emprunt vont dans l'échéance quand
	 * le prévu a l'échéancier, pour se comparer à lui (`prepare()`), et dans les charges financières sinon.
	 *
	 * @param float $effect Positif quand la banque reçoit
	 */
	private static function addEffect(array &$effects, Projection $eProjection, array $partition, string $accountLabel, bool $isLoan, string $month, float $effect): void {

		$rowKey = match(self::getActualKind($accountLabel)) {
			'line' => self::getActualLine($eProjection, $partition, $accountLabel, $isLoan),
			'loan' => ($effect > 0) ? 'released' : 'loans',
			'owner' => ($effect > 0) ? ProjectionLine::OPERATOR_CONTRIBUTIONS : ProjectionLine::OPERATOR_DRAWINGS,
			'grant' => ProjectionLine::INVESTMENT_GRANTS,
			'investments' => 'investments',
			'vatFlows' => 'vatFlows',
			'vatPayments' => 'vatPayments',
			'internal' => NULL,
			'others' => 'others',
		};

		if($rowKey === NULL or $rowKey === 'others') {
			return;
		}

		$effects[$rowKey][$month] = ($effects[$rowKey][$month] ?? 0.0) + $effect;

	}

	/** Le rang d'un compte de charge ou de produit, `others` pour une ligne qui ne passe pas en banque (R7). */
	private static function getActualLine(Projection $eProjection, array $partition, string $accountLabel, bool $isLoan): string {

		if($isLoan and $eProjection['loansSource'] !== NULL) {
			return 'loans';
		}

		$line = ProjectionLib::getLineForAccount($accountLabel, $partition);

		return ProjectionSetting::getDescription($line)['bank'] ? $line : 'others';

	}

	/** Le type de rang d'un compte, par son plus long préfixe dans `ACTUAL_PREFIXES`. */
	private static function getActualKind(string $accountLabel): string {

		for($length = strlen($accountLabel); $length > 0; $length--) {

			$prefix = substr($accountLabel, 0, $length);

			if(array_key_exists($prefix, ProjectionSetting::ACTUAL_PREFIXES)) {
				return ProjectionSetting::ACTUAL_PREFIXES[$prefix];
			}

		}

		throw new \Exception('Account '.$accountLabel.' has no class');

	}

	/**
	 * Les rangs du réalisé dans l'ordre du prévu, chacun avec le réalisé de ses mois finis et le prévu des
	 * autres : ceux du prévu, puis ceux qu'il n'a pas et que le réalisé remplit, à leur place dans ce qui
	 * rentre ou ce qui sort, puis « Autres mouvements ». Les soldes suivent la banque sur les mois finis et les
	 * flux prévus ensuite. « Autres mouvements » est, chaque mois fini, la banque moins les rangs montrés :
	 * l'écart d'une écriture déséquilibrée y tombe, jamais dans le solde.
	 *
	 * Ce qui part à l'État ou en revient sur les mois à venir se recalcule sur les flux de TVA mêlés, le réel des
	 * mois finis et le prévu des autres : une période se règle sur ce qu'elle a vraiment encaissé et payé, et un
	 * crédit réel se reporte au lieu du versement que le prévu attendait. Une période dont le mois de règlement est
	 * fini garde le réel de la banque, versement fait ou non. Pour une CA12A, l'annuelle retranche les acomptes
	 * recalculés, et non ceux réellement versés sur les mois finis.
	 *
	 * @param array $effects [rang => ['AAAA-MM' => effet sur le solde]]
	 * @param array $bank ['AAAA-MM' => mouvement net de la banque et de la caisse]
	 */
	private static function getActual(Projection $eProjection, array $closed, array $effects, array $bank): array {

		$months = $eProjection['months'];
		$treasury = $eProjection['treasury'];
		$isClosed = array_fill_keys($closed, TRUE);

		$rowsPlan = [];

		foreach($treasury['rows'] as $row) {
			$rowsPlan[($row['type'] === 'line') ? $row['eProjectionLine']['line'] : $row['type']] = $row;
		}

		$keysIn = [];
		$keysOut = [];

		foreach($eProjection['cProjectionLine'] as $line => $eProjectionLine) {

			if($eProjectionLine['bank']) {

				if($eProjectionLine['product']) {
					$keysIn[] = $line;
				} else {
					$keysOut[] = $line;
				}

			}

		}

		$sections = [
			'in' => [...$keysIn, 'released', ProjectionLine::OPERATOR_CONTRIBUTIONS, ProjectionLine::INVESTMENT_GRANTS],
			'out' => [...$keysOut, 'loans', ProjectionLine::OPERATOR_DRAWINGS, 'investments'],
			'vat' => ['vatFlows', 'vatPayments'],
		];

		$vatPayments = NULL;

		if($eProjection['vat']['isComputed']) {

			$vatFlows = [];

			foreach($months as $month) {
				$vatFlows[$month] = array_key_exists($month, $isClosed) ? round($effects['vatFlows'][$month] ?? 0.0, 2) : $rowsPlan['vatFlows']['months'][$month];
			}

			$vatPayments = self::getVatPayments($eProjection, $vatFlows);

		}

		$rowsBySection = [];

		foreach($sections as $section => $keys) {

			$rowsBySection[$section] = [];

			foreach($keys as $key) {

				$rowPlan = $rowsPlan[$key] ?? NULL;

				// Ce qui sort se lit en positif, comme au prévu, et la TVA reste signée
				$sign = ($section === 'out') ? -1 : 1;
				$actual = array_map(fn(string $month) => round($sign * ($effects[$key][$month] ?? 0.0), 2), $closed);

				if($rowPlan === NULL and array_filter($actual, fn(float $amount) => round($amount) !== 0.0) === []) {
					continue;
				}

				// Le cumul compare toujours au prévu d'origine, seuls les mois à venir prennent le versement recalculé
				$rowNext = ($key === 'vatPayments' and $vatPayments !== NULL) ? ['months' => $vatPayments['months']] + $rowPlan : $rowPlan;

				$rowsBySection[$section][] = self::addCumul(
					self::getActualRow($eProjection, $key, $rowNext, array_combine($closed, $actual), $isClosed),
					($rowPlan === NULL) ? NULL : $rowPlan['months'],
					$isClosed,
					isGoodWhenUp: ($section !== 'out')
				);

			}

		}

		$in = self::sum($rowsBySection['in'], $months);
		$out = self::sum($rowsBySection['out'], $months);
		$vat = self::sum($rowsBySection['vat'], $months);

		$others = [];

		foreach($months as $month) {
			$others[$month] = array_key_exists($month, $isClosed) ? round($bank[$month] - $in[$month] + $out[$month] - $vat[$month], 2) : 0.0;
		}

		$opening = ($eProjection['openingBalanceSource'] === NULL) ? ($treasury['rows'][0]['value'] ?? 0.0) : $eProjection['openingBalanceSource']['amount'];

		$startByMonth = [];
		$endByMonth = [];
		$running = $opening;

		foreach($months as $month) {

			$startByMonth[$month] = round($running, 2);

			if(array_key_exists($month, $isClosed)) {
				$running += $bank[$month];
			} else {
				$running += $in[$month] - $out[$month] + $vat[$month];
			}

			$endByMonth[$month] = round($running, 2);

		}

		// « Autres mouvements » n'est pas un rang du prévu : comme ceux que le réalisé ajoute, il ne se montre que
		// s'il porte un montant
		$rowsOthers = (array_filter($others, fn(float $value) => $value !== 0.0) === []) ? [] : [self::addCumul(self::getComputedRow('others', $others), NULL, $isClosed, isGoodWhenUp: TRUE)];

		$lastClosed = end($closed);
		$endReal = $endByMonth[$lastClosed];
		$monthsPlanned = array_values(array_diff($months, $closed));

		$rows = [
			[
				'type' => 'opening',
				'eProjectionLine' => $treasury['rows'][0]['eProjectionLine'],
				'months' => $startByMonth,
				'value' => $startByMonth[$months[0]],
				'cumul' => self::getCumul($startByMonth[$months[0]], $treasury['startByMonth'][$months[0]], $startByMonth[$monthsPlanned[0]], isGoodWhenUp: TRUE),
			],
			...$rowsBySection['in'],
			self::addCumulTotal(self::getComputedRow('in', $in), $rowsBySection['in'], $isClosed, isGoodWhenUp: TRUE),
			...$rowsBySection['out'],
			self::addCumulTotal(self::getComputedRow('out', $out), $rowsBySection['out'], $isClosed, isGoodWhenUp: FALSE),
			...$rowsBySection['vat'],
			...$rowsOthers,
			self::getComputedRow('closing', $endByMonth) + [
				'cumul' => self::getCumul($endReal, $treasury['endByMonth'][$lastClosed], $endByMonth[end($months)], isGoodWhenUp: TRUE),
			],
		];

		$lowest = NULL;

		foreach($endByMonth as $month => $amount) {

			if(array_key_exists($month, $isClosed) === FALSE and ($lowest === NULL or round($amount) < round($lowest['amount']))) {
				$lowest = ['month' => $month, 'amount' => $amount];
			}

		}

		// Un plus bas à venir au-dessus de la banque du dernier mois fini, ou atteint au dernier mois de la
		// période, n'apprend rien que l'un des deux soldes de la tête ne dise
		if($lowest !== NULL and (round($lowest['amount']) >= round($endReal) or $lowest['month'] === end($months))) {
			$lowest = NULL;
		}

		$bars = self::getBars($endByMonth);

		foreach($bars['months'] as $month => $bar) {
			$bars['months'][$month]['isFuture'] = (array_key_exists($month, $isClosed) === FALSE);
		}

		$values = [];

		foreach($rows as $row) {
			$values = array_merge($values, array_values($row['months']), [$row['value'] ?? 0.0]);
		}

		$monthsWidth = ProjectionLib::getAmountsWidth($values);

		return [
			'months' => $closed,
			'monthsPlanned' => $monthsPlanned,
			'lastClosed' => $lastClosed,
			'endRealDate' => ProjectionLib::getEve(ProjectionLib::shiftMonths($lastClosed.'-01', 1)),
			'endReal' => $endReal,
			'endGap' => round($endReal - $treasury['endByMonth'][$lastClosed], 2),
			'rows' => $rows,
			'drivers' => self::getDrivers([...$rowsBySection['in'], ...$rowsBySection['out']]),
			'startByMonth' => $startByMonth,
			'endByMonth' => $endByMonth,
			'end' => $endByMonth[end($months)],
			'lowest' => $lowest,
			'bars' => $bars,
			'monthsWidth' => $monthsWidth,
			'isMonthsWide' => ($monthsWidth > ProjectionSetting::MONTHS_AMOUNT_WIDTH),
			'vatPayments' => $vatPayments,
		];

	}

	/**
	 * Le cumul d'un rang à la fin du dernier mois fini, que la vue annuelle montre : le réalisé et le prévu depuis
	 * le début de la période, leur écart, puis le prévu des mois qui restent. L'année reste `value`. Une ligne
	 * à estimer n'a pas de reste, et son prévu vaut zéro comme celui d'un rang que le prévu n'a pas, puisque
	 * le solde prévu ne la compte pas : son réalisé est tout entier un écart au solde.
	 *
	 * @param array|null $monthsPlan Le prévu du rang par mois, NULL pour un rang que le prévu n'a pas
	 */
	private static function addCumul(array $row, ?array $monthsPlan, array $isClosed, bool $isGoodWhenUp): array {

		$isEstimated = ($row['value'] === NULL);

		$actual = 0.0;
		$plan = 0.0;
		$remaining = 0.0;

		foreach($row['months'] as $month => $amount) {

			if(array_key_exists($month, $isClosed)) {
				$actual += $amount;
				$plan += ($monthsPlan === NULL or $isEstimated) ? 0.0 : $monthsPlan[$month];
			} else {
				$remaining += $amount;
			}

		}

		$row['cumul'] = self::getCumul($actual, $plan, $isEstimated ? NULL : $remaining, $isGoodWhenUp);

		return $row;

	}

	/**
	 * Le cumul de ce qui rentre ou de ce qui sort. Son prévu se somme sur les lignes et non sur le total du
	 * prévu, pour que l'écart du total soit la somme des écarts des lignes.
	 */
	private static function addCumulTotal(array $row, array $rowsSection, array $isClosed, bool $isGoodWhenUp): array {

		$row = self::addCumul($row, NULL, $isClosed, $isGoodWhenUp);

		$plan = array_sum(array_map(fn(array $rowSection) => $rowSection['cumul']['plan'], $rowsSection));

		$row['cumul'] = self::getCumul($row['cumul']['actual'], $plan, $row['cumul']['remaining'], $isGoodWhenUp);

		return $row;

	}

	/**
	 * Un cumul : `actual`, `plan`, `gap` (l'écart dans le sens métier, celui de `ProjectionLib::getVariation()` : nul
	 * sur deux montants égaux à l'euro, NULL sur une ligne à zéro des deux côtés), `remaining` (NULL pour une ligne
	 * à estimer) et `effect`, ce que l'écart fait au solde.
	 *
	 * @param bool $isGoodWhenUp Plus d'entrées est une bonne nouvelle, plus de sorties non ; un solde ou un rang
	 * signé se lit comme une entrée
	 */
	private static function getCumul(float $actual, float $plan, ?float $remaining, bool $isGoodWhenUp): array {

		return [
			'actual' => round($actual, 2),
			'plan' => round($plan, 2),
			'gap' => ProjectionLib::getVariation($actual, $plan, $isGoodWhenUp, inAmount: TRUE),
			'remaining' => ($remaining === NULL) ? NULL : round($remaining, 2),
			'effect' => round(($actual - $plan) * ($isGoodWhenUp ? 1 : -1), 2),
		];

	}

	/**
	 * « Ce qui a le plus pesé » (R33) : les lignes de ce qui rentre et de ce qui sort dont l'écart cumulé a le
	 * plus changé le solde, dans un sens comme dans l'autre, la plus lourde en tête. La TVA et « Autres
	 * mouvements » n'en sont pas : aucune ligne du prévu ne les porte. Une ligne en est quand son écart n'est pas
	 * nul à l'euro près : une ligne égale au prévu ne pèse rien.
	 */
	private static function getDrivers(array $rows): array {

		$rows = array_filter($rows, fn(array $row) => $row['cumul']['gap'] !== NULL and $row['cumul']['gap']['good'] !== NULL);

		usort($rows, fn(array $row1, array $row2) => abs($row2['cumul']['effect']) <=> abs($row1['cumul']['effect']));

		return array_slice($rows, 0, ProjectionSetting::ACTUAL_DRIVERS);

	}

	/**
	 * Un rang du réalisé : le réalisé de ses mois finis, le prévu des autres. Un rang que le prévu n'a pas vaut
	 * zéro sur les mois à venir ; une ligne à estimer garde sa valeur vide, son montant prévu manquant toujours.
	 */
	private static function getActualRow(Projection $eProjection, string $key, ?array $rowPlan, array $actual, array $isClosed): array {

		$months = [];

		foreach($eProjection['months'] as $month) {
			$months[$month] = array_key_exists($month, $isClosed) ? $actual[$month] : ($rowPlan['months'][$month] ?? 0.0);
		}

		if($rowPlan !== NULL) {
			$row = $rowPlan;
		} else if(in_array($key, ['released', 'loans', 'investments', 'vatFlows', 'vatPayments'], TRUE)) {
			$row = ['type' => $key, 'eProjectionLine' => new ProjectionLine(), 'value' => 0.0];
		} else {
			$row = [
				'type' => 'line',
				'eProjectionLine' => $eProjection['cProjectionLine']->offsetExists($key) ? $eProjection['cProjectionLine'][$key] : $eProjection['cProjectionLineTreasury'][$key],
				'value' => 0.0,
				'isOutsideLoans' => ($key === ProjectionLine::FINANCIAL_EXPENSES and $eProjection['loansSource'] !== NULL),
			];
		}

		$row['months'] = $months;

		if($row['value'] !== NULL) {
			$row['value'] = round(array_sum($months), 2);
		}

		return $row;

	}

	/**
	 * La TVA de chaque mois (R14, R16, R19) : celle des lignes de produit qui passent en banque, moins celle des
	 * lignes de charge, chacune à son taux, et moins celle des investissements (R32). Les lignes de trésorerie
	 * n'en portent pas, et un mois où la structure n'est pas redevable vaut zéro.
	 *
	 * @return array ['AAAA-MM' => montant], positif quand la TVA encaissée dépasse celle payée
	 */
	public static function getVatFlows(Projection $eProjection): array {

		$eProjection->expects(['investmentVat']);

		// La TVA des investissements ne se pose que dans un mois redevable (`ProjectionLib::prepareInvestments()`)
		$flows = array_map(fn(float $vat) => 0.0 - $vat, $eProjection['investmentVat']);

		foreach($eProjection['cProjectionLine'] as $eProjectionLine) {

			if($eProjectionLine['vatRateValue'] === NULL or $eProjectionLine['months'] === NULL) {
				continue;
			}

			$sign = $eProjectionLine['product'] ? 1 : -1;

			foreach($eProjectionLine['months'] as $month => $amount) {
				if($eProjection['vat']['hasVatMonths'][$month]) {
					$flows[$month] += $sign * $amount * $eProjectionLine['vatRateValue'] / 100;
				}
			}

		}

		return array_map(fn(float $amount) => round($amount, 2), $flows);

	}

	/**
	 * Ce qui part à l'État ou en revient (R20 à R25). Les périodes se suivent, la première étant celle d'avant le
	 * début quand elle se verse pendant le prévisionnel (`VAT_PREVIOUS`) : les périodes de la fréquence pour une
	 * CA3 (`getVatPeriods()`), les années pour une CA12A (`getVatYears()`). Chacune additionne les flux de ses
	 * mois et ce que la précédente a reporté, et une période à cheval sur le début ne compte que les mois du
	 * prévisionnel. Une année sort ses acomptes à leur mois, et les retire de son annuelle.
	 *
	 * Une dette sort au mois limite. Ce qui revient rentre le mois qui suit, en deux parts comme sur le
	 * 3517-AGR (lignes 24 et 29) : l'excédent d'acomptes, restitué sans seuil, et le crédit, remboursé quand
	 * l'hypothèse le rembourse et qu'il atteint le seuil (`VatLib::getRefundMinimum()`), reporté sinon.
	 *
	 * La période d'avant le début suit ce qui en a été décidé (`getVatDecision()`) : sa déclaration enregistrée,
	 * remboursement demandé ou report, ou ce que le prévisionnel précédent en laisse à régler après sa fin. L'hypothèse
	 * du crédit ne vaut que pour ce qui reste à décider. Une saisie ou un calcul de cette ligne n'a pas de décision et
	 * suit l'hypothèse.
	 *
	 * @return array `months` ['AAAA-MM' => montant signé, positif quand il rentre], `carried` (le crédit
	 * reporté au-delà de la fin, ['amount', 'month'], ou NULL), `after` (ce qui se règle après la fin,
	 * [['from', 'to', 'month', 'amount', 'type']], `type` valant deposit, due, excess ou credit), `periods`
	 * (['from', 'to'] de chaque période calculée, dans l'ordre) et `partial` (['from', 'to'] des mois laissés
	 * de côté, ou NULL)
	 */
	public static function getVatPayments(Projection $eProjection, array $vatFlows): array {

		$vat = $eProjection['vat'];
		$startMonth = substr($eProjection['startDate'], 0, 7);
		$endMonth = substr($eProjection['endDate'], 0, 7);

		$payments = array_fill_keys($eProjection['months'], 0.0);
		$after = [];
		$partial = NULL;
		$carry = 0.0;

		$periods = [];

		if($vat['previous'] !== NULL) {

			$eProjectionLinePrevious = $eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS];

			$decision = self::getVatDecision($eProjectionLinePrevious, $vat['previous']);

			$periods[] = $vat['previous'] + [
				'amount' => $eProjectionLinePrevious['value'] ?? 0.0,
				'deposits' => ($decision === NULL or $decision['deposits'] === NULL) ? [] : $decision['deposits'],
				'decision' => $decision,
				'isPrevious' => TRUE,
			];

		}

		if($vat['cerfa'] === \vat\Declaration::CA12A) {
			$periods = self::getVatYears($eProjection, $vatFlows, $periods);
		} else {
			$periods = [...$periods, ...self::getVatPeriods($eProjection, $vatFlows)];
		}

		foreach($periods as $period) {

			if($period['from'] < $eProjection['startDate'] and $period['isPrevious'] === FALSE) {
				$partial = ['from' => $period['from'], 'to' => ProjectionLib::getEve($eProjection['startDate'])];
			}

		}

		$periodsDone = [];
		$lastTo = NULL;

		foreach($periods as $period) {

			$periodsDone[] = ['from' => $period['from'], 'to' => $period['to']];
			$lastTo = $period['to'];
			$refundMonth = substr(ProjectionLib::shiftMonths($period['limit'].'-01', 1), 0, 7);

			// Chaque période règle au plus ses acomptes, une dette à son mois limite et un remboursement le mois qui suit
			$settlements = [];

			foreach($period['deposits'] as $month => $deposit) {

				// Un acompte versé avant le début est déjà parti : il ne compte que dans l'annuelle
				if($month >= $startMonth) {
					$settlements[] = [$month, -$deposit, 'deposit'];
				}

			}

			$deposits = array_sum($period['deposits']);

			if($period['decision'] !== NULL) {

				foreach($period['decision']['settlements'] as $settlement) {
					$settlements[] = $settlement;
				}

				$carry = -$period['decision']['carried'];

			} else {

				// La TVA de la période, avant ses acomptes : la ligne d'avant le début en est déjà nette
				$tax = round($period['isPrevious'] ? $period['amount'] + $deposits : $period['amount'], 2);
				$tax = round($tax + $carry, 2);
				$carry = 0.0;

				$balance = round($tax - $deposits, 2);

				if($balance > 0) {
					$settlements[] = [$period['limit'], -$balance, 'due'];
				} else {

					$excess = round(max(0.0, $deposits - max(0.0, $tax)), 2);
					$credit = round(max(0.0, -$tax), 2);

					// L'excédent de versement est intégralement restitué (notice 3517-AGR-SD, ligne 43)
					if($excess > 0) {
						$settlements[] = [$refundMonth, $excess, 'excess'];
					}

					if(
						$credit > 0 and
						$vat['credit'] === Projection::REFUND and
						$credit >= \vat\VatLib::getRefundMinimum($vat['cerfa'], $period['to'])
					) {
						$settlements[] = [$refundMonth, $credit, 'credit'];
					} else {
						$carry = -$credit;
					}

				}

			}

			foreach($settlements as [$month, $value, $type]) {

				if(round($value, 2) === 0.0) {
					continue;
				}

				if($month >= $startMonth and $month <= $endMonth) {
					$payments[$month] += $value;
				} else {
					$after[] = ['from' => $period['from'], 'to' => $period['to'], 'month' => $month, 'amount' => $value, 'type' => $type];
				}

			}

		}

		return [
			'months' => array_map(fn(float $amount) => round($amount, 2), $payments),
			'carried' => ($carry < 0) ? ['amount' => -$carry, 'month' => substr($lastTo, 0, 7)] : NULL,
			'after' => $after,
			'periods' => $periodsDone,
			'partial' => $partial,
		];

	}

	/**
	 * Ce qui a été décidé de la période d'avant le début, NULL quand la ligne est saisie ou calculée : les règlements
	 * `settlements` ([['AAAA-MM', montant signé, type]]), le crédit reporté sur la suivante `carried`, et `deposits`,
	 * les acomptes de la période ['AAAA-MM' => montant] quand la décision les connaît, NULL quand ils s'estiment.
	 *
	 * Une déclaration enregistrée règle sa dette au mois limite et son remboursement le mois qui suit ; son total
	 * est net des acomptes, mais ceux qui restent à verser après le début s'estiment comme sans elle. Le
	 * prévisionnel précédent a calculé tous les acomptes de son année : les siens remplacent l'estimation, vides
	 * compris (CL-64).
	 */
	private static function getVatDecision(ProjectionLine $eProjectionLinePrevious, array $previous): ?array {

		$source = ($eProjectionLinePrevious['isEntered'] or $eProjectionLinePrevious['chosen'] === NULL) ? NULL : $eProjectionLinePrevious['chosen'];

		if($source === NULL) {
			return NULL;
		}

		return match($source['source']) {
			SourceLib::VAT_PREVIOUS => [
				'settlements' => [
					[$previous['limit'], -$source['due'], 'due'],
					[substr(ProjectionLib::shiftMonths($previous['limit'].'-01', 1), 0, 7), $source['refunded'], 'credit'],
				],
				'carried' => $source['carried'],
				'deposits' => NULL,
			],
			SourceLib::VAT_PREVIOUS_PROJECTION => [
				'settlements' => $source['settlements'],
				'carried' => $source['carried'],
				'deposits' => $source['deposits'],
			],
			SourceLib::VAT_PREVIOUS_COMPUTED => NULL,
		};

	}

	/** Les périodes d'une CA3 dans le prévisionnel, chacune avec la TVA des flux de ses mois. */
	private static function getVatPeriods(Projection $eProjection, array $vatFlows): array {

		$vat = $eProjection['vat'];

		$periods = [];

		foreach(\vat\VatLib::splitByFrequency($vat['frequency'], $eProjection['startDate'], $eProjection['endDate']) as [$from, $to]) {

			// Ce que la TVA des flux compte en positif est dû à l'État
			$periods[] = [
				'from' => $from,
				'to' => $to,
				'limit' => \vat\VatLib::getLimitMonth($vat['system'], $vat['frequency'], $to),
				'amount' => self::sumVatFlows($vatFlows, $from, $to),
				'deposits' => [],
				'decision' => NULL,
				'isPrevious' => FALSE,
			];

		}

		return $periods;

	}

	/**
	 * Les années d'une CA12A, après celle d'avant le début : la TVA des flux de leurs mois dans la période, et les
	 * acomptes qu'elles retirent de leur annuelle. Ceux de l'année d'avant le début sont tous retirés de la ligne
	 * qui la porte ; ceux d'une année de la période le sont à partir du début, les mois d'avant n'étant pas
	 * comptés (CL-59).
	 *
	 * Un acompte vaut le montant de son année, la TVA de son trimestre la première année (CGI, art. 1693 bis
	 * II), ou un cinquième de la TVA des flux de l'année d'avant quand elle chevauche la période. Celle-ci
	 * se juge pour la dispense avant déduction de la TVA des investissements (art. 1693 bis I, CL-71,
	 * `VatLib::getAgriculturalDeposit()`). Celui qu'on ne connaît pas ne sort pas.
	 *
	 * @param array $periods La période d'avant le début quand elle se verse pendant le prévisionnel
	 */
	private static function getVatYears(Projection $eProjection, array $vatFlows, array $periods): array {

		$vat = $eProjection['vat'];
		$startMonth = substr($eProjection['startDate'], 0, 7);

		$amounts = [];

		foreach($vat['years'] as $position => $year) {

			$amounts[$position] = self::sumVatFlows($vatFlows, $year['from'], $year['to']);

			$deposits = [];

			foreach($year['depositMonths'] as $quarter => $month) {

				$deposits[$month] = match($year['depositType']) {
					'amount' => $year['deposit'],
					'firstYear' => self::getQuarterDeposit($vatFlows, $year['from'], $quarter),
					'flows' => \vat\VatLib::getAgriculturalDeposit($amounts[$position - 1], round($amounts[$position - 1] + self::sumVatFlows($eProjection['investmentVat'], $vat['years'][$position - 1]['from'], $vat['years'][$position - 1]['to']), 2)),
					'unknown' => 0.0,
				};

			}

			// L'année d'avant le début ne se règle que par sa ligne, dont le mois limite suit tous ses acomptes :
			// sans ligne, aucun ne tombe dans la période. Une décision qui connaît ses acomptes les a déjà posés
			if($position === 0) {

				if($periods !== [] and ($periods[0]['decision'] === NULL or $periods[0]['decision']['deposits'] === NULL)) {
					$periods[0]['deposits'] = $deposits;
				}

				continue;

			}

			$periods[] = $year + [
				'amount' => $amounts[$position],
				'deposits' => array_filter($deposits, fn(string $month) => $month >= $startMonth, ARRAY_FILTER_USE_KEY),
				'decision' => NULL,
				'isPrevious' => FALSE,
			];

		}

		return $periods;

	}

	/**
	 * Un acompte de la première année : la TVA des flux de son trimestre quand elle est due, zéro hors de la
	 * période, que le prévisionnel ne voit pas.
	 */
	private static function getQuarterDeposit(array $vatFlows, string $from, int $quarter): float {

		$quarterFrom = ProjectionLib::shiftMonths(substr($from, 0, 8).'01', $quarter * 3);

		$quarters = \vat\VatLib::splitByFrequency(\financialYear\FinancialYear::QUARTERLY, $quarterFrom, $quarterFrom);

		return max(0.0, self::sumVatFlows($vatFlows, $quarters[0][0], $quarters[0][1]));

	}

	/** La TVA des flux des mois de la période entre deux dates. */
	private static function sumVatFlows(array $vatFlows, string $from, string $to): float {

		$amount = 0.0;

		foreach($vatFlows as $month => $flow) {
			if($month >= substr($from, 0, 7) and $month <= substr($to, 0, 7)) {
				$amount += $flow;
			}
		}

		return round($amount, 2);

	}

	/**
	 * Le rang d'une ligne, ou NULL quand elle vaut zéro sur l'année sans avoir été saisie et que l'écran ne
	 * la demande pas. Une ligne à estimer reste : son montant manque, il ne vaut pas zéro.
	 */
	private static function getLineRow(Projection $eProjection, ProjectionLine $eProjectionLine, ?array $months): ?array {

		if(
			$eProjectionLine['value'] !== NULL and
			round($eProjectionLine['value']) === 0.0 and
			$eProjectionLine['isEntered'] === FALSE and
			ProjectionLib::isAsked($eProjection, $eProjectionLine['line']) === FALSE
		) {
			return NULL;
		}

		$months ??= array_fill_keys($eProjection['months'], 0.0);

		return [
			'type' => 'line',
			'eProjectionLine' => $eProjectionLine,
			'months' => $months,
			'value' => ($eProjectionLine['value'] === NULL) ? NULL : round(array_sum($months), 2),
			'isOutsideLoans' => FALSE,
		];

	}

	/** Un rang calculé, qui vaut la somme de ses mois sauf le solde de fin, qui vaut son dernier mois. */
	private static function getComputedRow(string $type, array $months): ?array {

		if(
			in_array($type, ['released', 'loans', 'investments']) and
			array_filter($months, fn(float $amount) => round($amount) !== 0.0) === []
		) {
			return NULL;
		}

		return [
			'type' => $type,
			'eProjectionLine' => new ProjectionLine(),
			'months' => $months,
			'value' => ($type === 'closing') ? end($months) : round(array_sum($months), 2),
		];

	}

	private static function sum(array $rows, array $months): array {

		$total = array_fill_keys($months, 0.0);

		foreach($rows as $row) {
			foreach($row['months'] as $month => $amount) {
				$total[$month] += $amount;
			}
		}

		return array_map(fn(float $amount) => round($amount, 2), $total);

	}

	/**
	 * Le solde de fin de chaque mois en barres signées (`util-bars-signed`), à l'échelle du mois le plus
	 * éloigné de zéro, la même pour les deux sens.
	 */
	private static function getBars(array $endByMonth): array {

		$max = max(array_map(abs(...), $endByMonth));

		$bars = [];

		foreach($endByMonth as $month => $amount) {
			$bars[$month] = [
				'up' => ($max > 0 and $amount > 0) ? round($amount / $max, 2) : 0.0,
				'down' => ($max > 0 and $amount < 0) ? round(-$amount / $max, 2) : 0.0,
			];
		}

		return [
			'max' => $max,
			'months' => $bars,
		];

	}

}
?>
