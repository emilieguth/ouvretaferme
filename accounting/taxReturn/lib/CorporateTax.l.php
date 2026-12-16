<?php
namespace taxReturn;

/**
 * L'impôt sur les sociétés de l'exercice, tel que le liquide le relevé de solde 2572, et les acomptes de l'exercice
 * suivant, que verse le relevé 2571. Rien n'y lit la base ni l'heure : la liasse lui donne le résultat fiscal du
 * 2033-B, les dates de l'exercice, les associés et ce que la comptabilité porte d'acomptes versés.
 *
 * Le taux normal est de 25 %, et le bénéfice imposable s'arrondit à l'euro le plus proche (article 219 du CGI, I,
 * premier et deuxième alinéas). Le taux réduit de 15 % s'applique dans la limite de 42 500 € de bénéfice par
 * période de douze mois, à trois conditions qui se lisent toutes (même article, I, b) : un chiffre d'affaires
 * ramené à douze mois d'au plus 10 000 000 €, un capital entièrement libéré, et un capital détenu pour 75 % au moins
 * par des personnes physiques, en droits de vote comme en droits aux bénéfices (BOI-IS-LIQ-20-10 § 200). Une
 * société de personnes associée ne compte pas comme une personne physique (même BOI, § 180), et une société
 * associée qui remplirait elle-même ces conditions ne se lit pas dans la liasse : elle ne compte pas non plus.
 * Une condition qui tombe fait passer tout le bénéfice à 25 %.
 *
 * L'entrepreneur individuel qui a opté pour l'impôt sur les sociétés est assimilé à une EURL ou à une EARL dont il
 * tient lieu d'associé unique, et l'actif qu'il y transfère vaut apport (article 1655 sexies du CGI, 1 et 4). Son
 * capital est donc détenu à 100 % par une personne physique et entièrement libéré : seul le chiffre d'affaires se
 * lit (déduit de l'assimilation, aucun texte ne nommant l'entreprise individuelle au I b de l'article 219).
 *
 * La contribution sociale de 3,3 % n'est pas calculée : elle porte sur l'impôt diminué d'un abattement de
 * 763 000 € par période de douze mois (article 235 ter ZC du CGI, I), donc sur un bénéfice de plus de 3 M€.
 */
class CorporateTaxLib {

	const REDUCED_RATE = 0.15;
	const NORMAL_RATE = 0.25;

	const REDUCED_CEILING = 42500;
	const TURNOVER_CEILING = 10000000;
	const NATURAL_THRESHOLD = 75.0;

	/**
	 * Aucun acompte n'est dû quand l'impôt de référence n'excède pas 3 000 € (article 359 de l'annexe III au CGI, 3,
	 * cité par BOI-IS-DECLA-20-10 § 360).
	 */
	const INSTALMENT_THRESHOLD = 3000;

	/**
	 * Les cases du feuillet, préfixées pour ne se confondre avec aucune case du Cerfa. Les acomptes versés se
	 * pré-calculent et les crédits imputés se saisissent : ce sont des codes de saisie, et un code de saisie tient en
	 * vingt caractères.
	 */
	const REDUCED_BASE = 'corporateTax-reducedBase';
	const REDUCED = 'corporateTax-reduced';
	const NORMAL_BASE = 'corporateTax-normalBase';
	const NORMAL = 'corporateTax-normal';
	const TOTAL = 'corporateTax-total';
	const PAID = 'corporateTax-paid';
	const CREDITS = 'corporateTax-credits';
	const BALANCE = 'corporateTax-balance';
	const EXCESS = 'corporateTax-excess';

	const CASES = [self::REDUCED_BASE, self::REDUCED, self::NORMAL_BASE, self::NORMAL, self::TOTAL, self::PAID, self::CREDITS, self::BALANCE, self::EXCESS];

	const ENTERED = [self::PAID, self::CREDITS];

	/**
	 * Le compte de l'État où se versent les acomptes et le solde, le compte de charge de l'impôt, et ceux du capital
	 * souscrit non encore versé, dont un solde dit le capital non libéré : 1014 au plan agricole et 4562 au plan
	 * général portent le capital appelé non versé, comme 1012.
	 */
	const STATE_ACCOUNT = '444';
	const CHARGE_ACCOUNT = '695';
	const UNPAID_CAPITAL = [\account\AccountSetting::SHAREHOLDERS_UNCALLED_CAPITAL_CLASS, \account\AccountSetting::CAPITAL_UNCALLED_CLASS, '1012', '1014', '4562'];

	/**
	 * Ce qui empêche de calculer l'impôt, que le feuillet dit à la place d'un montant qu'on ne saurait pas justifier.
	 */
	const CALENDAR_YEAR = 'calendarYear';
	const ASSOCIATES_MISSING = 'associatesMissing';
	const SHARES_OVER = 'sharesOver';
	const SHARES_INCOMPLETE = 'sharesIncomplete';

	/**
	 * Ce qui fait qu'aucun acompte n'est dû pour l'exercice suivant.
	 */
	const NO_PROFIT = 'noProfit';
	const BELOW_THRESHOLD = 'belowThreshold';

	/**
	 * Ce sur quoi se calcule le premier acompte quand il échoit avant la déclaration de l'exercice : l'impôt de
	 * l'exercice précédent, rien après un exercice à l'impôt sur le revenu, ou un impôt que la comptabilité ne
	 * connaît pas.
	 */
	const FIRST_PREVIOUS = 'previous';
	const FIRST_INCOME_TAX = 'incomeTax';
	const FIRST_UNKNOWN = 'unknown';

	/**
	 * L'impôt de l'exercice, son solde et les acomptes de l'exercice suivant.
	 *
	 * Sans associé, ou avec des parts qui ne disent pas si les personnes physiques atteignent 75 %, le taux ne se
	 * connaît pas et l'impôt ne se calcule pas. Une base nulle n'a pas besoin du taux : son impôt est de zéro. Des parts
	 * incomplètes qui permettent pourtant le calcul le disent par isSharesIncomplete, la saisie restant à finir.
	 *
	 * @param int $profit Le bénéfice imposable de l'exercice après imputation des déficits (370 du 2033-B)
	 * @param int $turnover Le chiffre d'affaires du 2033-B ramené à douze mois
	 * @param bool $isCompany L'exercice est celui d'une société, et non d'un entrepreneur individuel à l'IS
	 * @param bool $isPaidUp Le capital est entièrement libéré
	 * @param int $paid Les acomptes versés pendant l'exercice
	 * @param int $credits Les crédits d'impôt imputés sur le solde
	 * @param int|null $annualPrevious L'impôt de l'exercice précédent avant crédits, ramené à douze mois, quand la liasse
	 * de cet exercice l'a calculé
	 * @param bool $isPreviousIncomeTax L'exercice précédent relevait de l'impôt sur le revenu
	 * @param array{startDate: string, endDate: string}|null $previous Les dates de l'exercice précédent, quand il existe
	 * dans OTF, que la note du premier acompte nomme quand rien ne dit s'il était à l'IS ; douze mois à défaut
	 */
	public static function compute(int $profit, string $startDate, string $endDate, int $turnover, bool $isCompany, bool $isPaidUp, \Collection $cAssociate, int $paid, int $credits, ?int $annualPrevious, bool $isPreviousIncomeTax, ?array $previous): array {

		$months = TaxReturnLib::getProratedMonths($startDate, $endDate);
		$ceiling = (int)round(self::REDUCED_CEILING * $months / 12);

		$shares = self::getNaturalShares($cAssociate);

		$conditions = [
			'turnover' => ($turnover <= self::TURNOVER_CEILING),
			'paidUp' => ($isCompany === FALSE or $isPaidUp),
			'natural' => (
				$isCompany === FALSE or (
					$shares['capitalShare'] >= self::NATURAL_THRESHOLD and
					$shares['profitShare'] >= self::NATURAL_THRESHOLD
				)
			),
		];

		$gaps = ShareLib::getSumGaps($cAssociate);
		$reasons = self::getReasons($profit, $startDate, $endDate, $isCompany, $cAssociate, $gaps, $shares);

		$corporateTax = [
			'isComputed' => ($reasons === []),
			'reasons' => $reasons,
			'isSharesIncomplete' => ($cAssociate->notEmpty() and array_filter($gaps) !== []),
			'months' => $months,
			'ceiling' => $ceiling,
			'turnover' => $turnover,
			'shares' => array_map(fn(float $share) => ['value' => $share, 'isMet' => ($share >= self::NATURAL_THRESHOLD)], $shares),
			'conditions' => $conditions,
			'isReduced' => (in_array(FALSE, $conditions, TRUE) === FALSE),
			'cases' => [
				self::REDUCED_BASE => NULL,
				self::REDUCED => NULL,
				self::NORMAL_BASE => NULL,
				self::NORMAL => NULL,
				self::TOTAL => NULL,
				self::PAID => $paid,
				self::CREDITS => $credits,
				self::BALANCE => NULL,
				self::EXCESS => NULL,
			],
			'annual' => NULL,
			'deadline' => self::getDeadline($endDate),
			'previous' => $previous ?? \financialYear\FinancialYearLib::getPreviousFinancialYearDates(new \financialYear\FinancialYear(['startDate' => $startDate])),
			'next' => self::getNext($endDate),
			'instalments' => NULL,
		];

		if($corporateTax['isComputed'] === FALSE) {
			return $corporateTax;
		}

		$reducedBase = $corporateTax['isReduced'] ? min($profit, $ceiling) : 0;
		$normalBase = $profit - $reducedBase;

		$reduced = (int)round($reducedBase * self::REDUCED_RATE);
		$normal = (int)round($normalBase * self::NORMAL_RATE);
		$total = $reduced + $normal;

		// Des acomptes et des crédits plus grands que l'impôt ne font pas un solde négatif : le relevé de solde 2572
		// porte le montant restant à payer et l'excédent constaté dans deux cadres, chacun en positif
		$balance = $total - $credits - $paid;

		$corporateTax['cases'] = [
			self::REDUCED_BASE => $reducedBase,
			self::REDUCED => $reduced,
			self::NORMAL_BASE => $normalBase,
			self::NORMAL => $normal,
			self::TOTAL => $total,
			self::PAID => $paid,
			self::CREDITS => $credits,
			self::BALANCE => max($balance, 0),
			self::EXCESS => max(-$balance, 0),
		];

		$corporateTax['annual'] = (int)round($total * 12 / $months);
		$corporateTax['instalments'] = self::getInstalments($profit, $corporateTax['annual'], $endDate, $annualPrevious, $isPreviousIncomeTax);

		return $corporateTax;

	}

	/**
	 * Le capital est entièrement libéré quand aucun compte de capital souscrit non versé n'a de solde.
	 *
	 * @param array<string, float> $balances Les soldes de TaxReturnLib::getBalances()
	 */
	public static function isPaidUp(array $balances): bool {

		foreach($balances as $accountLabel => $balance) {
			foreach(self::UNPAID_CAPITAL as $class) {
				if(str_starts_with((string)$accountLabel, $class)) {
					return FALSE;
				}
			}
		}

		return TRUE;

	}

	/**
	 * Les soldes du capital porté au 101 sans subdivision, qui ne dit pas s'il est appelé et versé : le capital y est
	 * réputé libéré par isPaidUp(), ce que l'alerte demande de vérifier.
	 *
	 * @param array<string, float> $balances Les soldes de TaxReturnLib::getBalances()
	 * @return list<string> Les comptes
	 */
	public static function getCapitalUnsubdivided(array $balances): array {

		$accounts = [];

		foreach($balances as $accountLabel => $balance) {

			if(rtrim((string)$accountLabel, '0') === (string)\account\AccountSetting::CAPITAL_CLASS) {
				$accounts[] = (string)$accountLabel;
			}

		}

		return $accounts;

	}

	/**
	 * Les associés personnes morales quand les personnes physiques seules n'atteignent pas le seuil de 75 % en capital
	 * et en droits aux bénéfices, et qu'avec eux tous elles l'atteignent. Une société associée compte comme une personne
	 * physique si elle remplit elle-même les conditions du taux réduit, quel que soit le nombre de ces sociétés
	 * (article 219 du CGI, I, b), ce que la liasse ne lit pas. Rien quand l'impôt n'est pas calculé, dont les parts ne
	 * sont pas sûres, ni quand une autre condition manque, le seuil atteint ne rendant alors pas le taux réduit.
	 *
	 * @param array $corporateTax L'impôt de compute()
	 * @return list<Associate>
	 */
	public static function getLegalReachingThreshold(array $corporateTax, \Collection $cAssociate): array {

		if(
			$corporateTax['isComputed'] === FALSE or
			$corporateTax['conditions']['natural'] or
			$corporateTax['conditions']['turnover'] === FALSE or
			$corporateTax['conditions']['paidUp'] === FALSE
		) {
			return [];
		}

		$associates = [];
		$capitalShare = $corporateTax['shares']['capitalShare']['value'];
		$profitShare = $corporateTax['shares']['profitShare']['value'];

		foreach($cAssociate as $eAssociate) {

			if($eAssociate['type'] === Associate::LEGAL) {
				$associates[] = $eAssociate;
				$capitalShare += $eAssociate['capitalShare'];
				$profitShare += $eAssociate['profitShare'];
			}

		}

		if(
			round($capitalShare, 2) >= self::NATURAL_THRESHOLD and
			round($profitShare, 2) >= self::NATURAL_THRESHOLD
		) {
			return $associates;
		} else {
			return [];
		}

	}

	/**
	 * L'écart entre l'impôt comptabilisé en 695 et l'impôt calculé avant crédits, à partir d'un euro. Un 695 vide ne
	 * dit pas un oubli : l'impôt se comptabilise souvent à la liquidation, après la liasse.
	 *
	 * @param array<string, float> $balances Les soldes de TaxReturnLib::getBalances()
	 */
	public static function getBookedGap(array $balances, array $corporateTax): array {

		if($corporateTax['isComputed'] === FALSE) {
			return [];
		}

		$balancesBooked = array_filter($balances, fn($accountLabel) => str_starts_with((string)$accountLabel, self::CHARGE_ACCOUNT), ARRAY_FILTER_USE_KEY);

		if($balancesBooked === []) {
			return [];
		}

		$booked = (int)round(array_sum($balancesBooked));
		$total = $corporateTax['cases'][self::TOTAL];

		if($booked === $total) {
			return [];
		}

		return ['booked' => $booked, 'computed' => $total];

	}

	/**
	 * La part du capital et des droits aux bénéfices que détiennent les associés personnes physiques.
	 *
	 * @return array{capitalShare: float, profitShare: float}
	 */
	private static function getNaturalShares(\Collection $cAssociate): array {

		$shares = ['capitalShare' => 0.0, 'profitShare' => 0.0];

		foreach($cAssociate as $eAssociate) {

			if($eAssociate['type'] === Associate::NATURAL) {
				$shares['capitalShare'] += $eAssociate['capitalShare'];
				$shares['profitShare'] += $eAssociate['profitShare'];
			}

		}

		// Des pourcentages à deux décimales : leur somme se compare au centième, comme ShareLib::getSumGaps()
		return array_map(fn(float $share) => round($share, 2), $shares);

	}

	/**
	 * Ce qui empêche de calculer l'impôt.
	 *
	 * Des parts dont la somme dépasse 100 % sont fausses. En dessous de 100 %, il manque des associés, qui peuvent
	 * être des personnes physiques : le taux ne se connaît que si celles qui sont saisies atteignent déjà 75 % dans
	 * les deux colonnes, ou si une colonne complète montre qu'elles ne les atteignent pas, ce qui exclut le taux réduit
	 * quoi que dise l'autre.
	 *
	 * @param array<string, array> $gaps Les écarts de ShareLib::getSumGaps()
	 * @param array{capitalShare: float, profitShare: float} $shares Les parts des personnes physiques
	 */
	private static function getReasons(int $profit, string $startDate, string $endDate, bool $isCompany, \Collection $cAssociate, array $gaps, array $shares): array {

		$reasons = [];

		if(self::isSinglePeriod($startDate, $endDate) === FALSE) {
			$reasons[] = self::CALENDAR_YEAR;
		}

		// Une base nulle n'a pas besoin du taux, et l'entrepreneur individuel tient lieu d'associé unique
		if(
			$profit === 0 or
			$isCompany === FALSE
		) {
			return $reasons;
		}

		if($cAssociate->empty()) {
			$reasons[] = self::ASSOCIATES_MISSING;
			return $reasons;
		}

		$isOver = FALSE;
		$isIncomplete = FALSE;
		$isExcluded = FALSE;
		$isReached = TRUE;

		foreach($gaps as $property => $gap) {

			if($gap === []) {
				$isExcluded = ($isExcluded or $shares[$property] < self::NATURAL_THRESHOLD);
			} else if($gap['sum'] > 100.0) {
				$isOver = TRUE;
			} else {
				$isIncomplete = TRUE;
			}

			$isReached = ($isReached and $shares[$property] >= self::NATURAL_THRESHOLD);

		}

		if($isOver) {
			$reasons[] = self::SHARES_OVER;
		} else if($isIncomplete and $isReached === FALSE and $isExcluded === FALSE) {
			$reasons[] = self::SHARES_INCOMPLETE;
		}

		return $reasons;

	}

	/**
	 * L'exercice forme une seule période d'imposition quand chaque année civile qu'il couvre porte un bilan (article
	 * 37 du CGI, premier alinéa). Une société existante a clos son exercice précédent la veille du début de
	 * celui-ci, donc dans l'année du début, sauf quand il commence un 1er janvier. Une société nouvelle déclare en une
	 * seule période jusqu'à la clôture de son premier exercice, au plus tard le 31 décembre de l'année qui suit sa
	 * création (article 209 du CGI, I, deuxième alinéa).
	 *
	 * Reste une année sans bilan dans deux cas. L'exercice couvre trois années civiles ou plus. Ou bien il commence
	 * un 1er janvier et finit l'année suivante : une société existante arrête alors son résultat au 31 décembre, avec
	 * sa propre liasse et son propre plafond (article 37 du CGI, deuxième alinéa, et BOI-IS-LIQ-20-20 § 60), alors
	 * qu'une société nouvelle n'a qu'une période, et rien dans la comptabilité ne dit laquelle des deux elle est.
	 */
	private static function isSinglePeriod(string $startDate, string $endDate): bool {

		$years = (int)substr($endDate, 0, 4) - (int)substr($startDate, 0, 4);

		return match($years) {
			0 => TRUE,
			1 => (substr($startDate, 5) !== '01-01'),
			default => FALSE,
		};

	}

	/**
	 * La date limite du solde : le 15 du quatrième mois qui suit la clôture, et le 15 mai pour une clôture au 31
	 * décembre (article 1668 du CGI, 2).
	 */
	public static function getDeadline(string $endDate): string {

		$end = new \DateTimeImmutable($endDate);

		if(substr($endDate, 5) === '12-31') {
			return ((int)$end->format('Y') + 1).'-05-15';
		}

		return $end->modify('first day of +4 months')->format('Y-m-15');

	}

	/**
	 * L'exercice suivant, de douze mois, sur lequel les acomptes se versent.
	 *
	 * @return array{startDate: string, endDate: string}
	 */
	private static function getNext(string $endDate): array {

		$start = new \DateTimeImmutable($endDate)->modify('+1 day');

		return [
			'startDate' => $start->format('Y-m-d'),
			'endDate' => $start->modify('+1 year -1 day')->format('Y-m-d'),
		];

	}

	/**
	 * Les quatre acomptes de l'exercice suivant, à supposer qu'il dure douze mois.
	 *
	 * Ils se versent les 15 mars, 15 juin, 15 septembre et 15 décembre (article 1668 du CGI, 1), le premier à
	 * l'échéance que la date de clôture fixe (BOI-IS-DECLA-20-10 § 60). Chacun vaut le quart de l'impôt de
	 * l'exercice avant crédits, ramené à douze mois (même BOI, § 60 et 110), arrondi à l'euro le plus proche.
	 *
	 * Le premier se calcule sur l'exercice précédent quand le délai de déclaration de celui-ci n'est pas expiré à son
	 * échéance, et le deuxième le régularise (même BOI, § 50 et 120) : ce qui a été versé au premier se retranche de
	 * la moitié de l'impôt, puis des trois quarts s'il la dépasse, et ainsi de suite. Un premier acompte nul, après
	 * un exercice précédent sans impôt, se verse donc avec le deuxième (même BOI, § 130). La dispense s'apprécie à
	 * chaque échéance, sur l'exercice qui la fonde (même BOI, § 370) : un impôt précédent qui n'excède pas 3 000 €
	 * dispense du premier, que le deuxième régularise.
	 *
	 * Après un exercice à l'impôt sur le revenu, l'exercice est le premier à l'impôt sur les sociétés : le premier
	 * acompte ne se verse pas et le deuxième vaut la moitié de l'impôt (BOI-IS-DECLA-20-30 § 10), ce que la
	 * régularisation rend à partir d'un premier acompte nul. Sans l'impôt de l'exercice précédent, le premier acompte
	 * ne se connaît pas, ni donc le deuxième quand l'exercice en doit.
	 *
	 * Chaque acompte a son impôt de référence (article 359 de l'annexe III au CGI, 1 et 3) : un exercice sans
	 * bénéfice, ou dont l'impôt n'excède pas 3 000 €, dispense des trois derniers, jamais d'un premier dû sur
	 * l'exercice précédent, dont la régularisation ne reprend rien. Ce premier acompte se déduit alors du solde, ce
	 * que dit une raison posée sur des acomptes dus. Sans bénéfice, c'est-à-dire en déficit ou avec un bénéfice que
	 * les déficits reportés absorbent (BOI-IS-DECLA-20-30 § 30), la société peut aussi ne pas le verser (même BOI,
	 * § 40) : c'est la raison NO_PROFIT.
	 */
	private static function getInstalments(int $profit, int $annual, string $endDate, ?int $annualPrevious, bool $isPreviousIncomeTax): array {

		if($profit === 0) {
			$reason = self::NO_PROFIT;
		} else if($annual <= self::INSTALMENT_THRESHOLD) {
			$reason = self::BELOW_THRESHOLD;
		} else {
			$reason = NULL;
		}

		$quarter = ($reason === NULL) ? (int)round($annual / 4) : 0;
		$dates = self::getInstalmentDates($endDate);

		$amounts = [$quarter, $quarter, $quarter, $quarter];

		// L'acompte qui échoit le jour même où expire le délai de déclaration se calcule encore sur l'exercice
		// précédent : l'article 359 de l'annexe III régularise l'acompte échu jusqu'à cette expiration comprise
		if($dates[0] <= self::getDeclarationLowerBound($endDate)) {

			if($isPreviousIncomeTax) {
				$first = self::FIRST_INCOME_TAX;
				$amounts[0] = 0;
			} else if($annualPrevious === NULL) {
				$first = self::FIRST_UNKNOWN;
				$amounts[0] = NULL;
			} else {
				$first = self::FIRST_PREVIOUS;
				$amounts[0] = ($annualPrevious <= self::INSTALMENT_THRESHOLD) ? 0 : (int)round($annualPrevious / 4);
			}

			if($first === self::FIRST_UNKNOWN) {
				$amounts[1] = ($reason === NULL) ? NULL : 0;
			} else {

				$paid = $amounts[0];

				for($index = 1; $index < 4; $index++) {
					$amounts[$index] = max(0, $quarter * ($index + 1) - $paid);
					$paid += $amounts[$index];
				}

			}

		} else {
			$first = NULL;
		}

		if($reason !== NULL and $amounts[0] === 0) {
			return ['isDue' => FALSE, 'reason' => $reason];
		}

		return [
			'isDue' => TRUE,
			'reason' => $reason,
			'quarter' => $quarter,
			'half' => (int)round($annual / 2),
			'first' => $first,
			'list' => array_map(fn(string $date, ?int $amount) => ['date' => $date, 'amount' => $amount], $dates, $amounts),
		];

	}

	/**
	 * Les échéances des quatre acomptes, dans l'ordre que fixe la clôture (article 360 bis de l'annexe III au CGI, et
	 * BOI-IS-DECLA-20-10 § 60) : du 20 novembre au 19 février, le premier tombe le 15 mars, du 20 février au 19 mai
	 * le 15 juin, du 20 mai au 19 août le 15 septembre, du 20 août au 19 novembre le 15 décembre. Le tableau ne fixe
	 * que les dates : l'exercice qui sert de base à chacune se lit à l'article 359, 1, de la même annexe.
	 */
	private static function getInstalmentDates(string $endDate): array {

		$day = (int)str_replace('-', '', substr($endDate, 5));

		if($day >= 1120 or $day <= 219) {
			$month = 3;
		} else if($day <= 519) {
			$month = 6;
		} else if($day <= 819) {
			$month = 9;
		} else {
			$month = 12;
		}

		$first = new \DateTimeImmutable(substr($endDate, 0, 4).'-'.sprintf('%02d', $month).'-15');

		if($first->format('Y-m-d') <= $endDate) {
			$first = $first->modify('+1 year');
		}

		return array_map(fn(int $index) => $first->modify('+'.($index * 3).' months')->format('Y-m-d'), [0, 1, 2, 3]);

	}

	/**
	 * Une date avant laquelle le délai de déclaration de l'exercice n'est pas expiré : trois mois après la clôture
	 * (article 223 du CGI, 1), le dernier jour du mois pour une clôture en fin de mois. Pour une clôture au 31
	 * décembre, la déclaration est due le deuxième jour ouvré qui suit le 1er mai : le 1er mai suffit, aucune
	 * échéance d'acompte ne tombant au début de mai.
	 */
	private static function getDeclarationLowerBound(string $endDate): string {

		$end = new \DateTimeImmutable($endDate);

		if(substr($endDate, 5) === '12-31') {
			return ((int)$end->format('Y') + 1).'-05-01';
		}

		$month = $end->modify('first day of +3 months');

		$day = ($end->format('d') === $end->format('t')) ? (int)$month->format('t') : min((int)$end->format('d'), (int)$month->format('t'));

		return $month->format('Y-m-').sprintf('%02d', $day);

	}

}
?>
