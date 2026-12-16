<?php
namespace loan;

/**
 * L'échéance d'un emprunt que paie une opération bancaire, reconnue à son montant et à sa date. Rien
 * n'est stocké entre l'opération et l'échéance (Q4) : la reconnaissance se refait à chaque lecture, sur
 * le tableau en vigueur, recalages compris.
 *
 * Une banque prélève l'échéance entière, ou le capital et les intérêts en deux débits, l'assurance
 * accompagnant l'un ou l'autre : chaque débit se juge sur son seul montant, sans réglage par banque ni
 * par emprunt. Une part ne se reconnaît que si sa part complémentaire est aussi débitée sur le compte, à
 * la même échéance : les intérêts d'un emprunt valent souvent quelques euros, autant que des frais
 * bancaires. Et il faut une seule correspondance sur tous les emprunts du compte, sinon rien.
 */
class DueLib {

	/** Les formes sous lesquelles une échéance se prélève. L'assurance seule n'en est pas une : une autre prime d'assurance du même montant s'y confondrait. */
	const TOTAL = 'total';
	const PRINCIPAL = 'principal';
	const INTEREST = 'interest';
	const PRINCIPAL_INSURANCE = 'principal-insurance';
	const INTEREST_INSURANCE = 'interest-insurance';

	/** Les jours d'écart admis entre la date d'une échéance et celle du débit qui la paie. */
	const WINDOW = 10;

	/**
	 * L'échéance que paie un débit, `['eLoan', 'due', 'part']` (l'emprunt, la ligne de son tableau et la forme
	 * reconnue), ou `[]`. `$amount` est ce qui reste à rapprocher du débit. Le livre des recettes n'a pas de
	 * compte d'emprunt (CL-12) : il ne reconnaît rien.
	 */
	public static function getByCashflow(\bank\Cashflow $eCashflow, float $amount, \financialYear\FinancialYear $eFinancialYear): array {

		if(
			$eCashflow['type'] !== \bank\Cashflow::DEBIT or
			$eCashflow['account']->empty() or
			LoanLib::acceptAccount($eFinancialYear) === FALSE
		) {
			return [];
		}

		$cLoan = self::getLoansByBankAccount($eCashflow['account']);

		if($cLoan->empty()) {
			return [];
		}

		$dues = self::getDues($cLoan, fn(array $row) => self::isInWindow($row['date'], $eCashflow['date']));

		// Le débit et sa part complémentaire tombent chacun à 10 jours au plus de l'échéance, donc à 20 jours l'un de l'autre
		$cCashflow = self::getDebits(
			$eCashflow['account'],
			date('Y-m-d', strtotime('-'.(2 * self::WINDOW).' days', strtotime($eCashflow['date']))),
			date('Y-m-d', strtotime('+'.(2 * self::WINDOW).' days', strtotime($eCashflow['date']))),
			$dues
		);

		return self::match($dues, $eCashflow['id'], $eCashflow['date'], self::toCents($amount), $cCashflow);

	}

	/** Pour la fiche, les débits rapprochés qui paient chaque échéance de l'emprunt, par position dans son tableau. */
	public static function getCashflowsByLoan(Loan $eLoan): array {

		$cashflows = [];

		foreach($eLoan['table'] as $row) {
			$cashflows[$row['position']] = new \Collection();
		}

		foreach(self::getAllocatedMatches($eLoan['bankAccount']) as ['eCashflow' => $eCashflow, 'match' => $match]) {
			if($match['eLoan']->is($eLoan)) {
				$cashflows[$match['due']['position']][] = $eCashflow;
			}
		}

		return $cashflows;

	}

	/**
	 * Pour la banque, l'emprunt que paie chaque débit rapproché du compte, par identifiant d'opération bancaire :
	 * la reconnaissance de la fiche, faite une fois pour le compte et non une fois par ligne de la liste.
	 */
	public static function getLoansByCashflow(\bank\BankAccount $eBankAccount): array {

		$loans = [];

		foreach(self::getAllocatedMatches($eBankAccount) as ['eCashflow' => $eCashflow, 'match' => $match]) {
			$loans[$eCashflow['id']] = $match['eLoan'];
		}

		return $loans;

	}

	/**
	 * Les débits rapprochés du compte et l'échéance que chacun paie, `[['eCashflow', 'match']]` : un débit rapproché
	 * est celui qui n'attend plus d'écriture, et il paie l'échéance que la règle de la proposition y reconnaît.
	 * L'unicité se juge comme à la proposition, sur tous les emprunts du compte. Seules les échéances passées, ou à
	 * moins de 10 jours, peuvent avoir été prélevées.
	 */
	private static function getAllocatedMatches(\bank\BankAccount $eBankAccount): array {

		$cLoan = self::getLoansByBankAccount($eBankAccount);

		$limit = date('Y-m-d', strtotime('+'.self::WINDOW.' days', strtotime(\Clock::date())));

		$dues = self::getDues($cLoan, fn(array $row) => ($row['date'] <= $limit));

		if($dues === []) {
			return [];
		}

		$dates = array_column($dues, 'date');

		$cCashflow = self::getDebits(
			$eBankAccount,
			date('Y-m-d', strtotime('-'.self::WINDOW.' days', strtotime(min($dates)))),
			date('Y-m-d', strtotime('+'.self::WINDOW.' days', strtotime(max($dates)))),
			$dues
		);

		$cCashflowAllocated = $cCashflow->find(fn(\bank\Cashflow $eCashflow) => $eCashflow['status'] === \bank\Cashflow::ALLOCATED);

		$matches = [];

		foreach($cCashflowAllocated as $eCashflow) {

			$match = self::match($dues, $eCashflow['id'], $eCashflow['date'], self::toCents(abs($eCashflow['amount'])), $cCashflow);

			if($match !== []) {
				$matches[] = ['eCashflow' => $eCashflow, 'match' => $match];
			}

		}

		return $matches;

	}

	/**
	 * La trame de l'échéance reconnue, en mémoire, rejouée par `\journal\PatternLib::replay()` comme une trame
	 * enregistrée : le capital sur le compte de l'emprunt, les intérêts sur le compte d'intérêts, l'assurance en
	 * 6168, toutes exonérées comme la trame livrée des intérêts d'emprunt, avec le tiers de l'emprunt. Le capital
	 * prend ce qui reste, ou les intérêts quand le capital est nul, et les autres lignes leur montant :
	 * `replay()` refuse une trame dont les montants fixes couvrent tout. Vide sans compte d'emprunt au plan.
	 */
	public static function getPattern(Loan $eLoan, array $due, string $part, \financialYear\FinancialYear $eFinancialYear): \journal\Pattern {

		$eAccountPrincipal = \account\AccountLib::getLongestPrefix($eLoan['accountLabel'], $eFinancialYear);

		if($eAccountPrincipal->empty()) {
			return new \journal\Pattern();
		}

		$accounts = [
			'principal' => [$eAccountPrincipal['class'], $eLoan['accountLabel']],
			'interest' => self::getInterestAccount($eLoan, $eFinancialYear),
			'insurance' => [\account\AccountSetting::CHARGE_PERSONAL_INSURANCE_ACCOUNT_CLASS, \account\AccountLabelLib::pad(\account\AccountSetting::CHARGE_PERSONAL_INSURANCE_ACCOUNT_CLASS)],
		];

		$amounts = [];

		foreach(self::getComponents($part) as $component) {
			if($due[$component] > 0.0) {
				$amounts[$component] = $due[$component];
			}
		}

		// Le capital vient avant les intérêts dans chaque forme : le premier des deux prend ce qui reste
		$remaining = array_key_first(array_intersect_key($amounts, ['principal' => TRUE, 'interest' => TRUE]));

		$ePattern = new \journal\Pattern([
			'id' => NULL,
			'name' => NULL,
			'document' => NULL,
			'privateShare' => NULL,
			'privateAccountNumber' => NULL,
			'privateAccountLabel' => NULL,
			'cPatternLine' => new \Collection(),
			'cPatternThirdParty' => new \Collection(),
		]);

		$position = 0;

		foreach($amounts as $component => $value) {

			if(count($amounts) === 1) {
				$amountMode = \journal\PatternLine::FULL;
			} else if($component === $remaining) {
				$amountMode = \journal\PatternLine::REMAINING;
			} else {
				$amountMode = \journal\PatternLine::FIXED_AMOUNT;
			}

			[$accountNumber, $accountLabel] = $accounts[$component];

			$ePattern['cPatternLine'][] = new \journal\PatternLine([
				'position' => $position++,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'description' => NULL,
				'type' => \journal\PatternLine::DEBIT,
				'amountMode' => $amountMode,
				'amountValue' => NULL,
				'amountFixed' => ($amountMode === \journal\PatternLine::FIXED_AMOUNT) ? $value : NULL,
				'vatRate' => NULL,
				'vatCoefficient' => NULL,
				'vatRule' => NULL,
			]);

		}

		if($eLoan['thirdParty']->notEmpty()) {
			$ePattern['cPatternThirdParty'][] = new \journal\PatternThirdParty(['pattern' => $ePattern, 'thirdParty' => $eLoan['thirdParty']]);
		}

		return $ePattern;

	}

	/** Les composantes de la ligne du tableau que paie chaque forme, dans l'ordre où la grille les montre. */
	private static function getComponents(string $part): array {

		return match($part) {
			self::TOTAL => ['principal', 'interest', 'insurance'],
			self::PRINCIPAL => ['principal'],
			self::INTEREST => ['interest'],
			self::PRINCIPAL_INSURANCE => ['principal', 'insurance'],
			self::INTEREST_INSURANCE => ['interest', 'insurance'],
		};

	}

	/**
	 * Le compte d'intérêts que la structure emploie déjà pour cet emprunt : le dernier compte d'intérêts
	 * d'emprunt écrit sur l'exercice dans une pièce qui porte aussi le compte de l'emprunt. À défaut, celui de
	 * la trame livrée des intérêts d'emprunt, 6612 puis 661. Rend `[accountNumber, accountLabel]`.
	 */
	private static function getInterestAccount(Loan $eLoan, \financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', '661%')
			->whereHash('IN', new \journal\OperationModel()
				->select('hash')
				->whereFinancialYear($eFinancialYear)
				->whereAccountLabel($eLoan['accountLabel'])
				->getSql()
			)
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		$eOperation = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isLoanInterest($eOperation['accountLabel'], $eFinancialYear['plan']), limit: 1);

		if($eOperation->notEmpty()) {

			$eAccount = \account\AccountLib::getLongestPrefix($eOperation['accountLabel'], $eFinancialYear);

			if($eAccount->notEmpty()) {
				return [$eAccount['class'], $eOperation['accountLabel']];
			}

		}

		foreach(['6612', '661'] as $class) {

			if(\account\AccountLib::askByClass($class, $eFinancialYear)->notEmpty()) {
				return [$class, \account\AccountLabelLib::pad($class)];
			}

		}

		// La ligne d'intérêts se rend malgré tout : `replay()` constate le compte manquant et ne propose rien
		return ['661', \account\AccountLabelLib::pad('661')];

	}

	/** Les emprunts signés que prélève un compte bancaire, chacun avec un compte d'emprunt. */
	private static function getLoansByBankAccount(\bank\BankAccount $eBankAccount): \Collection {

		return Loan::model()
			->select(LoanLib::getSelection())
			->whereStatus(Loan::SIGNED)
			->whereAccountLabel('!=', NULL)
			->whereBankAccount($eBankAccount)
			->getCollection();

	}

	/**
	 * Les échéances candidates des emprunts, que `$filter` retient sur leur ligne de tableau, chacune avec ses
	 * formes en centimes. Une échéance de différé total ne prélève que l'assurance : elle n'en a aucune, et son
	 * capital négatif dit les intérêts ajoutés au capital.
	 */
	private static function getDues(\Collection $cLoan, \Closure $filter): array {

		$dues = [];

		foreach($cLoan as $eLoan) {

			foreach(ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']) as $row) {

				if($filter($row) === FALSE or $row['principal'] < 0.0) {
					continue;
				}

				// Une forme qui ne prélève ni capital ni intérêts serait l'assurance seule
				$forms = [];

				if($row['principal'] + $row['interest'] > 0.0) {
					$forms[self::TOTAL] = self::toCents($row['total']);
				}

				if($row['principal'] > 0.0) {
					$forms[self::PRINCIPAL] = self::toCents($row['principal']);
				}

				if($row['interest'] > 0.0) {
					$forms[self::INTEREST] = self::toCents($row['interest']);
				}

				if($row['insurance'] > 0.0 and $row['principal'] > 0.0) {
					$forms[self::PRINCIPAL_INSURANCE] = self::toCents($row['principal'] + $row['insurance']);
				}

				if($row['insurance'] > 0.0 and $row['interest'] > 0.0) {
					$forms[self::INTEREST_INSURANCE] = self::toCents($row['interest'] + $row['insurance']);
				}

				// Une part qui vaut l'échéance entière s'efface devant elle : la grille serait la même
				$forms = array_filter($forms, fn(int $cents, string $part) => (
					$part === self::TOTAL or $cents !== $forms[self::TOTAL]
				), ARRAY_FILTER_USE_BOTH);

				$dues[] = $row + ['eLoan' => $eLoan, 'forms' => $forms];

			}

		}

		return $dues;

	}

	/**
	 * Les débits du compte entre deux dates dont le montant est une forme d'une échéance candidate, ou ce qui
	 * complète l'une de ses parts : le débit jugé et ses parts complémentaires possibles. Un débit supprimé ne
	 * paie rien.
	 */
	private static function getDebits(\bank\BankAccount $eBankAccount, string $startDate, string $endDate, array $dues): \Collection {

		$amounts = [];

		// Les formes, ce qui complète chaque part, et chaque part non nulle seule : l'assurance n'est pas une forme,
		// mais un débit d'assurance seule peut compléter une part (hasComplement())
		foreach($dues as $due) {

			// Un différé total ne prélève que l'assurance : il n'a aucune forme, et rien ne se cherche pour lui
			if($due['forms'] === []) {
				continue;
			}

			$values = array_values($due['forms']);

			foreach($due['forms'] as $part => $value) {
				if($part !== self::TOTAL) {
					$values[] = $due['forms'][self::TOTAL] - $value;
				}
			}

			foreach(self::getComponents(self::TOTAL) as $component) {
				$values[] = self::toCents($due[$component]);
			}

			foreach($values as $value) {
				if($value > 0) {
					$amounts[$value] = -$value / 100;
				}
			}

		}

		if($amounts === []) {
			return new \Collection();
		}

		return \bank\Cashflow::model()
			->select(['id', 'date', 'amount', 'status'])
			->whereAccount($eBankAccount)
			->whereType(\bank\Cashflow::DEBIT)
			->whereStatus('!=', \bank\Cashflow::DELETED)
			->whereDate('BETWEEN', new \Sql(\bank\Cashflow::model()->format($startDate).' AND '.\bank\Cashflow::model()->format($endDate)))
			->whereAmount('IN', array_values($amounts))
			->getCollection();

	}

	/**
	 * La correspondance unique entre un débit et les échéances candidates, ou `[]`. L'échéance entière se
	 * reconnaît seule ; une part demande un autre débit, rapproché ou non, du montant d'une de ses parts
	 * complémentaires dans la fenêtre de la même échéance, sauf quand cette part complémentaire est nulle.
	 */
	private static function match(array $dues, int $cashflowId, string $date, int $cents, \Collection $cCashflow): array {

		$cCashflowOther = $cCashflow->find(fn(\bank\Cashflow $eCashflow) => $eCashflow['id'] !== $cashflowId);

		$matches = [];

		foreach($dues as $due) {

			if(self::isInWindow($due['date'], $date) === FALSE) {
				continue;
			}

			foreach($due['forms'] as $part => $value) {

				if($value !== $cents) {
					continue;
				}

				if($part === self::TOTAL or self::hasComplement($due, $part, $cCashflowOther)) {
					$matches[] = ['eLoan' => $due['eLoan'], 'due' => array_diff_key($due, ['eLoan' => TRUE, 'forms' => TRUE]), 'part' => $part];
				}

			}

		}

		return (count($matches) === 1) ? $matches[0] : [];

	}

	/**
	 * Une part n'est proposée que si le reste de l'échéance, ce qu'elle ne porte pas, est débité à côté sur le même
	 * compte dans la fenêtre de l'échéance : en un seul débit, ou en un débit par part non nulle de ce reste, la
	 * banque qui prélève capital, intérêts et assurance séparément faisant trois débits. L'assurance seule compte
	 * alors comme part, sans être une forme proposée. Des intérêts dont l'assurance n'est pas prélevée restent ainsi
	 * sans proposition.
	 */
	private static function hasComplement(array $due, string $part, \Collection $cCashflowOther): bool {

		$amounts = [];

		foreach($cCashflowOther as $eCashflow) {
			if(self::isInWindow($due['date'], $eCashflow['date'])) {
				$amounts[] = self::toCents(abs($eCashflow['amount']));
			}
		}

		// Jamais nul : une part qui vaut l'échéance entière a disparu des formes (getDues())
		if(in_array($due['forms'][self::TOTAL] - $due['forms'][$part], $amounts, TRUE)) {
			return TRUE;
		}

		// Un débit ne paie qu'une part : celui qui est retenu sort de la liste, deux parts égales en demandent deux
		foreach(array_diff(self::getComponents(self::TOTAL), self::getComponents($part)) as $component) {

			$cents = self::toCents($due[$component]);

			if($cents === 0) {
				continue;
			}

			$key = array_search($cents, $amounts, TRUE);

			if($key === FALSE) {
				return FALSE;
			}

			unset($amounts[$key]);

		}

		return TRUE;

	}

	/** L'écart se compte en jours ronds : un changement d'heure entre les deux dates ôte ou ajoute une heure. */
	private static function isInWindow(string $dueDate, string $date): bool {
		return ((int)round(abs(strtotime($dueDate) - strtotime($date)) / 86400) <= self::WINDOW);
	}

	/** Le montant en centimes entiers, qui seuls se comparent au centime sans erreur de virgule flottante. */
	private static function toCents(float $amount): int {
		return (int)round($amount * 100);
	}

}
?>
