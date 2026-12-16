<?php
namespace cash;

/**
 * Le solde des cahiers de caisse face à celui de leur compte au grand livre (décidé le
 * 2026-12-16). La page du cahier et le point `cashLedger` de la clôture le lisent par ce seul calcul : ce que la page
 * signale est ce que la clôture signale.
 *
 * Les deux côtés se lisent dans l'exercice que la clôture regarde en premier, à la dernière date de validation :
 * - le cahier, toutes ses opérations validées jusqu'à cette date, solde initial compris, sauf celles de l'exercice qui
 *   attendent leur import : elles n'ont pas encore d'écriture, et le point cash de la clôture les réclame déjà ;
 * - le compte, ses lignes de l'exercice jusqu'à la même date, à-nouveaux compris.
 *
 * Un compte que plusieurs cahiers tiennent se compare entier, sur la somme de ses cahiers, désactivés compris : le
 * compte porte leur somme, et la part d'un seul cahier ne se lit pas dans des à-nouveaux.
 *
 * L'écart se décompose exactement en causes (`getCauses()`), relevées sur 72 comptes de caisse de la base de dev le
 * 2026-12-16, chacun décomposé sans reste.
 */
class LedgerGapLib {

	// L'ordre où l'écart d'ouverture se répartit, puis le reste de l'écart
	const OPENING_CLOSED = 'opening-closed';
	const OPENING_OTHER_ACCOUNT = 'opening-other-account';
	const OPENING_OMITTED = 'opening-omitted';
	const OPENING_MISSING = 'opening-missing';
	const OPENING_DIFFERENT = 'opening-different';
	const INITIAL = 'initial';
	const CHANGED = 'changed';
	const DELETED = 'deleted';
	const ELSEWHERE = 'elsewhere';
	const MANUAL = 'manual';
	const BANK = 'bank';
	const OUTSIDE = 'outside';
	const UNEXPLAINED = 'unexplained';

	// L'origine des espèces que la comptabilité de l'exercice clos n'a pas, choisie par la structure dans l'écriture de correction
	const ORIGIN_SALE = 'sale';
	const ORIGIN_CONTRIBUTION = 'contribution';
	const ORIGIN_OTHER = 'other';

	// Une vente omise d'un exercice clos se corrige au résultat de l'exercice où l'omission est constatée, en produit
	// exceptionnel (PCG art. 122-6 et définition de la classe 7)
	const SALE_CLASS = '778';

	/**
	 * L'exercice où les cahiers se comparent : l'exercice ouvert le plus ancien tenu en comptabilité complète, celui que
	 * la clôture regarde en premier. Au livre des recettes, la caisse n'a pas de compte à comparer. Vide sans exercice.
	 */
	public static function getFinancialYear(): \financialYear\FinancialYear {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()
			->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE);

		if($cFinancialYear->empty()) {
			return new \financialYear\FinancialYear();
		}

		return $cFinancialYear->last();

	}

	/**
	 * La comparaison du compte de `$eRegister`, NULL quand il n'y a rien à comparer : un cahier hors d'un compte de
	 * caisse, sans opération validée, ou sans exercice ouvert en comptabilité complète.
	 */
	public static function getByRegister(Register $eRegister): ?array {

		if(Register::isCashAccountNumber($eRegister['accountNumber']) === FALSE) {
			return NULL;
		}

		$eFinancialYear = self::getFinancialYear();

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$accountLabel = \account\AccountLabelLib::pad($eRegister['accountNumber']);

		$cRegisterAccount = RegisterLib::getAll()->find(fn(Register $eRegisterAccount) => (
			Register::isCashAccountNumber($eRegisterAccount['accountNumber']) and
			\account\AccountLabelLib::pad($eRegisterAccount['accountNumber']) === $accountLabel
		));

		return self::compare($accountLabel, $cRegisterAccount, $eFinancialYear);

	}

	/**
	 * Les comparaisons de chaque compte de caisse que tient un cahier de `$cRegister`, écart nul compris, dans l'ordre
	 * des comptes.
	 *
	 * @return list<array> les comparaisons de `compare()`
	 */
	public static function getByFinancialYear(\Collection $cRegister, \financialYear\FinancialYear $eFinancialYear): array {

		$cRegisterByAccount = [];

		foreach($cRegister as $eRegister) {

			if(Register::isCashAccountNumber($eRegister['accountNumber'])) {
				$cRegisterByAccount[\account\AccountLabelLib::pad($eRegister['accountNumber'])] ??= new \Collection();
				$cRegisterByAccount[\account\AccountLabelLib::pad($eRegister['accountNumber'])][$eRegister['id']] = $eRegister;
			}

		}

		ksort($cRegisterByAccount);

		$comparisons = [];

		foreach($cRegisterByAccount as $accountLabel => $cRegisterAccount) {

			$comparison = self::compare((string)$accountLabel, $cRegisterAccount, $eFinancialYear);

			if($comparison !== NULL) {
				$comparisons[] = $comparison;
			}

		}

		return $comparisons;

	}

	/**
	 * La date de la comparaison : la dernière date de validation de chaque cahier actif du compte, la plus ancienne
	 * d'entre elles, bornée à l'exercice. Une opération validée porte une date validée même quand `closedAt` la précède
	 * (`CashLib::validateUntilDate()` le laisse la veille de la dernière ligne). Sans cahier actif, celles des cahiers
	 * désactivés, qui n'écrivent plus.
	 */
	private static function getDate(\Collection $cRegisterAccount, array $lastDates, \financialYear\FinancialYear $eFinancialYear): string {

		$cRegisterActive = $cRegisterAccount->find(fn(Register $eRegister) => $eRegister['status'] === Register::ACTIVE);

		if($cRegisterActive->empty()) {
			$cRegisterActive = $cRegisterAccount;
		}

		$dates = [];

		foreach($cRegisterActive as $eRegister) {

			$datesRegister = array_filter([$eRegister['closedAt'], $lastDates[$eRegister['id']] ?? NULL], fn(?string $date) => $date !== NULL);

			if($datesRegister !== []) {
				$dates[] = max($datesRegister);
			}

		}

		$date = ($dates === []) ? $eFinancialYear['startDate'] : min($dates);

		return min(max($date, $eFinancialYear['startDate']), $eFinancialYear['endDate']);

	}

	/**
	 * @return array{accountLabel: string, cRegister: \Collection, isShared: bool, date: string, registers: array<int, float>, register: float, journal: float, pending: float, gap: float}|null
	 * `registers` le solde comparé de chaque cahier, `register` leur somme, `pending` ce que leurs opérations en attente
	 * d'import laissent hors de la comparaison, `gap` le cahier moins le compte. NULL quand aucun cahier du compte n'a
	 * d'opération validée.
	 */
	private static function compare(string $accountLabel, \Collection $cRegisterAccount, \financialYear\FinancialYear $eFinancialYear): ?array {

		$cCashLast = Cash::model()
			->select([
				'register',
				'last' => new \Sql('MAX(date)', 'string'),
			])
			->whereRegister('IN', $cRegisterAccount)
			->whereStatus(Cash::VALID)
			->group('register')
			->getCollection();

		if($cCashLast->empty()) {
			return NULL;
		}

		$lastDates = [];

		foreach($cCashLast as $eCash) {
			$lastDates[$eCash['register']['id']] = $eCash['last'];
		}

		$date = self::getDate($cRegisterAccount, $lastDates, $eFinancialYear);

		$totals = self::sumByRegister(
			Cash::model()
				->whereRegister('IN', $cRegisterAccount)
				->whereStatus(Cash::VALID)
				->whereDate('<=', $date)
		);

		$pendings = self::sumByRegister(
			self::wherePending(Cash::model(), $cRegisterAccount, $eFinancialYear['startDate'], $date)
		);

		$registers = [];

		foreach($cRegisterAccount as $eRegister) {
			$registers[$eRegister['id']] = round(($totals[$eRegister['id']] ?? 0.0) - ($pendings[$eRegister['id']] ?? 0.0), 2);
		}

		$register = round(array_sum($registers), 2);

		$journal = round(self::whereJournal($eFinancialYear, $accountLabel, $date)
			->getValue(self::getJournalSum()), 2);

		return [
			'accountLabel' => $accountLabel,
			'cRegister' => $cRegisterAccount,
			'isShared' => ($cRegisterAccount->count() > 1),
			'date' => $date,
			'registers' => $registers,
			'register' => $register,
			'journal' => $journal,
			'pending' => round(array_sum($pendings), 2),
			'gap' => round($register - $journal, 2),
		];

	}

	public static function isGap(array $comparison): bool {
		return (abs($comparison['gap']) >= 0.005);
	}

	/**
	 * Les causes de l'écart, la plus grosse en tête, dont la somme fait l'écart. Chaque cause porte son type, son
	 * montant dans le sens de l'écart (le cahier moins le compte) et ce que son texte et son geste lisent.
	 *
	 * L'écart d'ouverture (le cahier au premier jour, solde initial de ce jour compris, face aux à-nouveaux) se répartit
	 * d'abord sur les autres comptes de caisse qu'aucun cahier ne tient et qui ont des à-nouveaux, puis sur les
	 * opérations de l'exercice précédent qu'aucun import n'a écrites. Le reste dépend de l'origine des à-nouveaux : repris
	 * d'un exercice tenu dans Ouvretaferme (`RegisterLib::isOpeningFromClosing()`), ils ne bougent pas et l'erreur se
	 * corrige dans l'exercice en cours (PCG art. 112-2 et 122-6) ; sinon le report à nouveau se saisit, ou le solde
	 * initial se corrige.
	 *
	 * @return list<array{type: string, amount: float}>
	 */
	public static function getCauses(array $comparison, \financialYear\FinancialYear $eFinancialYear): array {

		$cRegisterAccount = $comparison['cRegister'];
		$accountLabel = $comparison['accountLabel'];
		$date = $comparison['date'];
		$startDate = $eFinancialYear['startDate'];

		$causes = [];

		$isOpeningFromClosing = RegisterLib::isOpeningFromClosing($eFinancialYear);
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		// L'ouverture
		$registerOpening = round(array_sum(self::sumByRegister(
			Cash::model()
				->whereRegister('IN', $cRegisterAccount)
				->whereStatus(Cash::VALID)
				->where('m1.date < '.Cash::model()->format($startDate).' OR (m1.date = '.Cash::model()->format($startDate).' AND m1.source IN ('.Cash::model()->format(Cash::INITIAL).', '.Cash::model()->format(Cash::INITIAL_CORRECTION).'))')
		)), 2);

		// Une écriture de correction compte avec les à-nouveaux : elle corrige l'ouverture sans les toucher (PCG art. 112-2)
		$journalOpening = round(\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($accountLabel)
			->where('m1.isOpening = 1 OR '.self::getCorrectionSql())
			->getValue(self::getJournalSum()), 2);

		$remaining = round($registerOpening - $journalOpening, 2);

		if(self::isAmount($remaining)) {

			foreach(self::getOtherAccountsOpening($eFinancialYear) as $accountLabelOther => $amount) {

				if(self::fits($amount, $remaining)) {
					$causes[] = ['type' => self::OPENING_OTHER_ACCOUNT, 'amount' => $amount, 'accountLabel' => (string)$accountLabelOther];
					$remaining = round($remaining - $amount, 2);
				}

			}

			if($isOpeningFromClosing and $eFinancialYearPrevious->notEmpty()) {

				$omitted = self::getOmitted($cRegisterAccount, $eFinancialYearPrevious, $startDate);

				if($omitted !== NULL and self::fits($omitted['amount'], $remaining)) {
					$causes[] = ['type' => self::OPENING_OMITTED, 'eFinancialYear' => $eFinancialYearPrevious] + $omitted;
					$remaining = round($remaining - $omitted['amount'], 2);
				}

			}

			if(self::isAmount($remaining)) {

				if($isOpeningFromClosing) {
					$causes[] = ['type' => self::OPENING_CLOSED, 'amount' => $remaining, 'date' => $startDate, 'eFinancialYear' => $eFinancialYearPrevious];
				} else if(self::isAmount($journalOpening) === FALSE) {
					$causes[] = ['type' => self::OPENING_MISSING, 'amount' => $remaining, 'date' => $startDate];
				} else {
					$causes[] = ['type' => self::OPENING_DIFFERENT, 'amount' => $remaining, 'date' => $startDate, 'register' => $registerOpening, 'journal' => $journalOpening];
				}

			}

		}

		// Le solde initial daté dans l'exercice, qu'aucun import n'écrit
		$eCashInitial = Cash::model()
			->select([
				'amount' => CashLib::getSignedSum(),
				'first' => new \Sql('MIN(date)', 'string'),
				'registers' => new \Sql('COUNT(DISTINCT register)', 'int'),
				'register' => new \Sql('MIN(register)', 'int'),
			])
			->whereRegister('IN', $cRegisterAccount)
			->whereStatus(Cash::VALID)
			->whereSource('IN', CashSetting::SOURCES_OUTSIDE_ACCOUNTING)
			->whereDate('>', $startDate)
			->whereDate('<=', $date)
			->get();

		if(self::isAmount($eCashInitial['amount'])) {
			$causes[] = [
				'type' => self::INITIAL,
				'amount' => round($eCashInitial['amount'], 2),
				'date' => $eCashInitial['first'],
				'eRegister' => ($eCashInitial['registers'] === 1) ? $cRegisterAccount[$eCashInitial['register']] : new Register(),
			];
		}

		// Les opérations importées face aux lignes du compte qui portent leur hash
		$cCashImported = Cash::model()
			->select([
				'accountingHash',
				'amount' => CashLib::getSignedSum(),
				'cash' => new \Sql('MIN(id)', 'int'),
				'register' => new \Sql('MIN(register)', 'int'),
			])
			->whereRegister('IN', $cRegisterAccount)
			->whereStatus(Cash::VALID)
			->whereDate('>=', $startDate)
			->whereDate('<=', $date)
			->where('m1.accountingHash IS NOT NULL')
			->group('accountingHash')
			->getCollection(index: 'accountingHash');

		$cOperationByHash = \journal\Operation::model()
			->select([
				'hash',
				'amount' => self::getJournalSum(),
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($accountLabel)
			->whereDate('<=', $date)
			->whereIsOpening(FALSE)
			->where('m1.hash IS NOT NULL')
			->where('NOT ('.self::getCorrectionSql().')')
			->group('hash')
			->getCollection(index: 'hash');

		$journalByHash = [];

		foreach($cOperationByHash as $eOperation) {
			$journalByHash[$eOperation['hash']] = $eOperation['amount'];
		}

		$hashesMissing = array_values(array_diff(array_keys($cCashImported->getArrayCopy()), array_keys($journalByHash)));

		$hashesElsewhere = ($hashesMissing === []) ? [] : \journal\Operation::model()
			->select(['hash'])
			->whereHash('IN', $hashesMissing)
			->group('hash')
			->getCollection()
			->getColumn('hash');

		$imported = [
			self::CHANGED => ['amount' => 0.0, 'hashes' => []],
			self::DELETED => ['amount' => 0.0, 'cash' => [], 'register' => []],
			self::ELSEWHERE => ['amount' => 0.0, 'hashes' => []],
		];

		foreach($cCashImported as $hash => $eCash) {

			if(array_key_exists($hash, $journalByHash)) {
				$type = self::CHANGED;
				$amount = round($eCash['amount'] - $journalByHash[$hash], 2);
			} else {
				$type = in_array($hash, $hashesElsewhere, TRUE) ? self::ELSEWHERE : self::DELETED;
				$amount = round($eCash['amount'], 2);
			}

			if(self::isAmount($amount) === FALSE) {
				continue;
			}

			$imported[$type]['amount'] = round($imported[$type]['amount'] + $amount, 2);

			if($type === self::DELETED) {
				$imported[$type]['cash'][] = $eCash['cash'];
				$imported[$type]['register'][] = $eCash['register'];
			} else {
				$imported[$type]['hashes'][] = $hash;
			}

		}

		foreach($imported as $type => $cause) {

			if(self::isAmount($cause['amount'])) {

				if($type === self::DELETED) {
					// Le geste mène à l'opération quand il n'y en a qu'une
					$cause['eCash'] = (count($cause['cash']) === 1) ? new Cash(['id' => $cause['cash'][0], 'register' => $cRegisterAccount[$cause['register'][0]]]) : new Cash();
					unset($cause['cash'], $cause['register']);
				}

				$causes[] = ['type' => $type] + $cause;

			}

		}

		// Les lignes du compte qui ne viennent d'aucune opération des cahiers dans la période : saisies à la main, passées
		// depuis la banque, ou venues d'une opération des cahiers datée hors de la période
		$hashesForeign = array_values(array_diff(array_keys($journalByHash), array_keys($cCashImported->getArrayCopy())));

		$hashesOutside = ($hashesForeign === []) ? [] : Cash::model()
			->select(['accountingHash'])
			->whereRegister('IN', $cRegisterAccount)
			->whereAccountingHash('IN', $hashesForeign)
			->group('accountingHash')
			->getCollection()
			->getColumn('accountingHash');

		$mOperationCashflow = new \journal\OperationCashflowModel()
			->whereOperation(new \Sql('m1.id'));

		$cOperationForeign = \journal\Operation::model()
			->select([
				'hash',
				'amount' => new \Sql('IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount)', 'float'),
				'isBank' => new \Sql($mOperationCashflow->existsSql(), 'bool'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($accountLabel)
			->whereDate('<=', $date)
			->whereIsOpening(FALSE)
			->where('m1.hash IS NULL OR NOT ('.self::getCorrectionSql().')')
			->where('m1.hash IS NULL'.($hashesForeign === [] ? '' : ' OR m1.hash IN ('.implode(', ', array_map(fn(string $hash) => \journal\Operation::model()->format($hash), $hashesForeign)).')'))
			->getCollection();

		$foreign = [
			self::OUTSIDE => ['amount' => 0.0, 'number' => 0],
			self::BANK => ['amount' => 0.0, 'number' => 0],
			self::MANUAL => ['amount' => 0.0, 'number' => 0],
		];

		foreach($cOperationForeign as $eOperation) {

			if($eOperation['hash'] !== NULL and in_array($eOperation['hash'], $hashesOutside, TRUE)) {
				$type = self::OUTSIDE;
			} else if($eOperation['isBank']) {
				$type = self::BANK;
			} else {
				$type = self::MANUAL;
			}

			// Une ligne du compte en plus fait un cahier en moins
			$foreign[$type]['amount'] = round($foreign[$type]['amount'] - $eOperation['amount'], 2);
			$foreign[$type]['number']++;

		}

		foreach($foreign as $type => $cause) {

			if(self::isAmount($cause['amount'])) {
				$causes[] = ['type' => $type] + $cause;
			}

		}

		// La décomposition est exacte sur les 72 comptes du relevé : un reste dirait une cause que ce calcul ne connaît pas
		$unexplained = round($comparison['gap'] - array_sum(array_column($causes, 'amount')), 2);

		if(self::isAmount($unexplained)) {
			$causes[] = ['type' => self::UNEXPLAINED, 'amount' => $unexplained];
		}

		usort($causes, fn(array $causeA, array $causeB) => abs($causeB['amount']) <=> abs($causeA['amount']));

		return $causes;

	}

	/**
	 * L'écriture qui corrige une cause de l'écart du compte de `$eRegister`, relue sur la base à chaque appel : le
	 * formulaire la préremplit, et l'enregistrement la relit avant de tirer son hash (`prepareCorrection()`). NULL quand
	 * la cause n'est plus là, ou qu'elle n'a pas d'écriture : le premier jour après un exercice clos et les opérations
	 * omises quand le cahier a plus que le compte, et l'autre compte de caisse d'un compte que plusieurs cahiers tiennent
	 * (un cahier seul se paramètre sur ce compte, `LedgerGapUi::getCauseAction()`). NULL aussi quand l'exercice n'a plus
	 * de jour ouvert.
	 *
	 * L'écriture est datée du premier jour que rien n'a figé (`getCorrectionDate()`), et sa survenance est la date
	 * réelle quand elle la précède (PCG art. 1031-4) : le dernier jour où le cahier a écrit des opérations omises, la fin
	 * de l'exercice clos pour un solde du premier jour qu'il n'a pas.
	 *
	 * @return array{type: string, amount: float, date: string, occurredAt: ?string, accountLabel: string, otherAccountLabel: ?string, eRegister: Register, eRegisterOrigin: Register, eFinancialYear: \financialYear\FinancialYear, eFinancialYearPrevious: \financialYear\FinancialYear, origins: list<string>, contributionClass: ?string, hasVatSale: bool, hasVat: bool, vatCerfa: ?string, omittedFrom: ?string, omittedTo: ?string, omittedMonths: list<string>, vatCerfaSale: ?string}|null
	 */
	public static function getCorrection(Register $eRegister, string $type, ?string $otherAccountLabel): ?array {

		if(in_array($type, [self::OPENING_CLOSED, self::OPENING_OMITTED, self::OPENING_OTHER_ACCOUNT], TRUE) === FALSE) {
			return NULL;
		}

		$comparison = self::getByRegister($eRegister);

		if($comparison === NULL or self::isGap($comparison) === FALSE) {
			return NULL;
		}

		$eFinancialYear = self::getFinancialYear();

		$causes = array_values(array_filter(self::getCauses($comparison, $eFinancialYear), fn(array $cause) => (
			$cause['type'] === $type and
			($type !== self::OPENING_OTHER_ACCOUNT or $cause['accountLabel'] === $otherAccountLabel)
		)));

		if($causes === [] or self::acceptCorrection($comparison, $causes[0], $eFinancialYear) === FALSE) {
			return NULL;
		}

		$cause = $causes[0];
		$date = self::getCorrectionDate($eFinancialYear);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$occurredAt = match($type) {
			self::OPENING_OMITTED => $cause['last'],
			self::OPENING_CLOSED => $eFinancialYearPrevious->empty() ? NULL : $eFinancialYearPrevious['endDate'],
			self::OPENING_OTHER_ACCOUNT => NULL,
		};

		$contributionClass = self::getContributionClass($eFinancialYear);

		if($type === self::OPENING_OTHER_ACCOUNT) {
			$origins = [];
		} else {
			$origins = array_values(array_filter([self::ORIGIN_SALE, ($contributionClass === NULL) ? NULL : self::ORIGIN_CONTRIBUTION, self::ORIGIN_OTHER]));
		}

		$eStructure = \structure\Structure::getConnected();

		return [
			'type' => $type,
			'amount' => $cause['amount'],
			'date' => $date,
			'occurredAt' => ($occurredAt !== NULL and $occurredAt < $date) ? $occurredAt : NULL,
			// Les jours où le cahier a écrit les opérations omises, seules dates réelles que l'on connaisse ; le solde du
			// premier jour n'en a pas
			'omittedFrom' => ($type === self::OPENING_OMITTED) ? $cause['first'] : NULL,
			'omittedTo' => ($type === self::OPENING_OMITTED) ? $cause['last'] : NULL,
			'omittedMonths' => ($type === self::OPENING_OMITTED) ? $cause['months'] : [],
			// Le formulaire et la fréquence de l'exercice des ventes, qui nomment les déclarations qu'elles touchent
			// (notice 3310-CA3-SD 2026, ligne 5B ; notice 3517-AGR-SD 2025, ligne 4B)
			'vatCerfaSale' => \vat\DeclarationLib::getCerfa($eFinancialYearPrevious),
			'accountLabel' => $comparison['accountLabel'],
			'otherAccountLabel' => ($type === self::OPENING_OTHER_ACCOUNT) ? $otherAccountLabel : NULL,
			'eRegister' => $eRegister,
			// Le cahier d'où viennent les espèces, celui des opérations omises quand elles n'en viennent que d'un
			'eRegisterOrigin' => ($type === self::OPENING_OMITTED and $cause['eRegister']->notEmpty()) ? $cause['eRegister'] : $eRegister,
			'eFinancialYear' => $eFinancialYear,
			'eFinancialYearPrevious' => $eFinancialYearPrevious,
			'origins' => $origins,
			'contributionClass' => $contributionClass,
			// La TVA d'une vente est due à la date de la vente (CGI art. 269), la redevabilité se lit donc avant l'ouverture
			'hasVatSale' => \structure\ConfigurationLib::getHasVatByDate($eStructure, date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'))),
			'hasVat' => \structure\ConfigurationLib::getHasVatByDate($eStructure, $date),
			// Le formulaire de la déclaration qui préremplit la TVA d'une vente omise sur sa ligne des insuffisances
			// (`vat\VatLib::getCashLedgerSaleTax()`)
			'vatCerfa' => \vat\DeclarationLib::getCerfa($eFinancialYear),
		];

	}

	/**
	 * Cette cause a-t-elle son écriture de correction (`getCorrection()`) ? Le cahier qui a plus que le compte au premier
	 * jour d'un exercice qui suit un exercice clos, ou par des opérations omises ; un autre compte de caisse quand
	 * plusieurs cahiers tiennent le compte ; et un exercice qui reçoit encore des écritures à un jour que rien n'a figé.
	 */
	public static function acceptCorrection(array $comparison, array $cause, \financialYear\FinancialYear $eFinancialYear): bool {

		$accepted = match($cause['type']) {
			self::OPENING_CLOSED, self::OPENING_OMITTED => ($cause['amount'] > 0),
			self::OPENING_OTHER_ACCOUNT => $comparison['isShared'],
			default => FALSE,
		};

		return (
			$accepted and
			$eFinancialYear->acceptAdd() and
			self::getCorrectionDate($eFinancialYear) !== NULL
		);

	}

	/**
	 * Le premier jour de l'exercice qu'aucune écriture validée ni aucune déclaration de TVA déposée n'a figé, NULL quand
	 * il n'en reste plus (PCG art. 1031-4). Les à-nouveaux, validés à l'ouverture, ne figent pas leur premier jour.
	 */
	public static function getCorrectionDate(\financialYear\FinancialYear $eFinancialYear): ?string {

		$frozen = [];

		$frozen[] = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereNumber('!=', NULL)
			->whereIsOpening(FALSE)
			->getValue(new \Sql('MAX(date)', 'string'));

		$frozen[] = \vat\Declaration::model()
			->whereStatus('!=', \vat\Declaration::DRAFT)
			->whereFrom('<=', $eFinancialYear['endDate'])
			->whereTo('>=', $eFinancialYear['startDate'])
			->getValue(new \Sql('MAX(`to`)', 'string'));

		$frozen = array_filter($frozen, fn(?string $date) => $date !== NULL);

		$date = ($frozen === []) ? $eFinancialYear['startDate'] : max($eFinancialYear['startDate'], date('Y-m-d', strtotime(max($frozen).' + 1 day')));

		return ($date <= $eFinancialYear['endDate']) ? $date : NULL;

	}

	/**
	 * Le compte d'un apport selon la forme de l'exercice (`Cash::getPrivateAccount()`) : le 108 de l'exploitant, le 455
	 * d'un associé de société, la société créée de fait comprise (PCG art. 1211-10 et 1214-45, Code civil, art. 1873).
	 * NULL pour une forme qui n'est ni l'une ni l'autre, et pour un exercice au plan du secteur non lucratif, qui donne au
	 * 108 et au 455 un autre sens, quelle que soit la forme de l'association.
	 */
	public static function getContributionClass(\financialYear\FinancialYear $eFinancialYear): ?string {

		return new Cash()->getPrivateAccount($eFinancialYear);

	}

	/**
	 * Les lignes préremplies de l'écriture de correction : le compte du cahier, puis sa contrepartie selon l'origine. Pour
	 * une structure redevable à la date de la vente, la ligne d'une vente omise porte la règle de la TVA collectée et
	 * aucun taux, que la structure saisit et que le formulaire montre à 0 en attendant : rien dans le cahier ne le donne,
	 * et la TVA est celle de la vente (CGI art. 269). Un apport à une société prend le compte de l'associé quand
	 * elle n'en a qu'un, la structure le choisit sinon.
	 */
	public static function getCorrectionOperations(array $correction, ?string $origin): \Collection {

		$eFinancialYear = $correction['eFinancialYear'];
		$amount = abs($correction['amount']);
		$typeRegister = ($correction['amount'] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$typeOther = ($typeRegister === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		$line = function(\account\Account $eAccount, ?string $accountLabel, string $type, ?float $vatRate) use ($correction, $eFinancialYear, $amount): \journal\Operation {

			return new \journal\Operation([
				'hasOwnDescription' => FALSE,
				'account' => $eAccount,
				'accountNumber' => $eAccount->empty() ? NULL : $eAccount['class'],
				'accountLabel' => $accountLabel,
				'description' => NULL,
				'type' => $type,
				'amount' => $amount,
				'date' => $correction['date'],
				'financialYear' => $eFinancialYear,
				'thirdParty' => new \thirdParty\ThirdParty(),
				'document' => NULL,
				'vatRate' => $vatRate,
				'vatAmount' => ($vatRate === NULL) ? NULL : 0.0,
				// Le taux à saisir est celui d'une vente, dont la TVA est collectée
				'vatRule' => ($vatRate === NULL) ? \journal\Operation::VAT_STD_COLLECTED : NULL,
			]);

		};

		$cOperation = new \Collection();
		$cOperation[] = $line(\account\AccountLib::getLongestPrefix($correction['accountLabel'], $eFinancialYear), $correction['accountLabel'], $typeRegister, 0.0);

		if($correction['type'] === self::OPENING_OTHER_ACCOUNT) {
			$cOperation[] = $line(\account\AccountLib::getLongestPrefix($correction['otherAccountLabel'], $eFinancialYear), $correction['otherAccountLabel'], $typeOther, 0.0);
			return $cOperation;
		}

		switch($origin) {

			case self::ORIGIN_SALE :
				$eAccount = \account\AccountLib::getLongestPrefix(self::SALE_CLASS, $eFinancialYear);
				$vatRate = ($correction['hasVatSale'] and $correction['hasVat']) ? NULL : 0.0;
				$cOperation[] = $line($eAccount, $eAccount->empty() ? NULL : \account\AccountLabelLib::pad($eAccount['class']), $typeOther, $vatRate);
				break;

			case self::ORIGIN_CONTRIBUTION :

				if($correction['contributionClass'] === \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS) {
					$cAccountAssociate = \account\AccountLib::getAssociates($eFinancialYear);
					$eAccount = ($cAccountAssociate->count() === 1) ? $cAccountAssociate->first() : new \account\Account();
				} else {
					$eAccount = \account\AccountLib::getLongestPrefix((string)$correction['contributionClass'], $eFinancialYear);
				}

				$cOperation[] = $line($eAccount, $eAccount->empty() ? NULL : \account\AccountLabelLib::pad($eAccount['class']), $typeOther, 0.0);
				break;

			default :
				$cOperation[] = $line(new \account\Account(), NULL, $typeOther, 0.0);
				break;

		}

		return $cOperation;

	}

	/**
	 * L'entrée postée pour l'écriture de correction, rendue au serveur : l'exercice comparé, et toutes ses lignes à la
	 * date de la correction. Ce que les lignes portent sur le compte des cahiers se juge sur le groupe écrit
	 * (`checkCorrectionAmounts()`).
	 */
	public static function prepareCorrection(array $correction, array $input): array {

		$input['financialYear'] = $correction['eFinancialYear']['id'];

		foreach(array_keys(var_filter($input['amount'] ?? [], 'array')) as $index) {
			$input['date'][$index] = $correction['date'];
		}

		return $input;

	}

	/**
	 * Le montant signé, au débit, que les lignes de `$cOperation` portent sur le compte de chaque cahier actif. Une ligne
	 * qu'un cahier a écrite y compte aussi : seule la correction passe ici, et aucun cahier ne l'a écrite.
	 *
	 * @return array<string, float> par compte
	 */
	public static function getRegisterAmounts(\Collection $cOperation): array {

		$cOperationEntry = new \Collection();

		foreach($cOperation as $key => $eOperation) {
			$cOperationEntry[$key] = new \journal\Operation(['accountLabel' => $eOperation['accountLabel'], 'hash' => NULL]);
		}

		$amounts = [];

		foreach(array_keys(RegisterLib::getHoldersForEntries($cOperationEntry)) as $key) {

			$eOperation = $cOperation[$key];
			$amount = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];

			$amounts[$eOperation['accountLabel']] = round(($amounts[$eOperation['accountLabel']] ?? 0.0) + $amount, 2);

		}

		return $amounts;

	}

	/**
	 * La correction d'un cahier écrite (`$cOperation`) porte-t-elle sur le compte des cahiers actifs ce que le serveur
	 * attend (`$expected`, par compte) ? Un compte de cahier en plus refuse `cashLedger.register`, un montant différent
	 * `cashLedger.amount` : le hash de correction ouvre la saisie sur le compte de tous les cahiers
	 * (`Operation::accountLabel.register`), et seul ce contrôle borne ce qu'il y laisse passer.
	 */
	public static function checkCorrectionAmounts(\Collection $cOperation, array $expected): void {

		$amounts = self::getRegisterAmounts($cOperation);

		if(array_diff_key($amounts, $expected) !== []) {
			\journal\Operation::fail('cashLedger.register');
			return;
		}

		foreach($expected as $accountLabel => $amount) {

			if(round(($amounts[$accountLabel] ?? 0.0) - $amount, 2) !== 0.0) {
				\journal\Operation::fail('cashLedger.amount');
				return;
			}

		}

	}

	/**
	 * Les à-nouveaux des comptes de caisse qu'aucun cahier ne tient, désactivé compris, avec ce que les écritures de
	 * correction en ont déjà passé sur le compte d'un cahier.
	 *
	 * @return array<string, float> par compte
	 */
	private static function getOtherAccountsOpening(\financialYear\FinancialYear $eFinancialYear): array {

		$accountLabelsHeld = [];

		foreach(RegisterLib::getAll() as $eRegister) {

			if(Register::isCashAccountNumber($eRegister['accountNumber'])) {
				$accountLabelsHeld[] = \account\AccountLabelLib::pad($eRegister['accountNumber']);
			}

		}

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'amount' => self::getJournalSum(),
			])
			->whereFinancialYear($eFinancialYear)
			->where('m1.isOpening = 1 OR '.self::getCorrectionSql())
			->whereAccountLabel('LIKE', \account\AccountSetting::CASH_ACCOUNT_CLASS.'%')
			->whereAccountLabel('NOT IN', $accountLabelsHeld, if: $accountLabelsHeld !== [])
			->group('accountLabel')
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		$amounts = [];

		foreach($cOperation as $eOperation) {

			if(self::isAmount($eOperation['amount'])) {
				$amounts[$eOperation['accountLabel']] = round($eOperation['amount'], 2);
			}

		}

		return $amounts;

	}

	/**
	 * Les opérations validées des cahiers dans l'exercice précédent qu'aucun import n'a écrites, hors solde initial.
	 *
	 * @return array{amount: float, first: string, last: string, months: list<string>, eRegister: Register}|null `months` les
	 * mois où elles tombent, en AAAA-MM, `eRegister` vide quand elles
	 * viennent de plusieurs cahiers
	 */
	private static function getOmitted(\Collection $cRegisterAccount, \financialYear\FinancialYear $eFinancialYearPrevious, string $startDate): ?array {

		$eCash = Cash::model()
			->select([
				'amount' => CashLib::getSignedSum(),
				'first' => new \Sql('MIN(date)', 'string'),
				'last' => new \Sql('MAX(date)', 'string'),
				'months' => new \Sql('GROUP_CONCAT(DISTINCT DATE_FORMAT(date, "%Y-%m") ORDER BY date)', 'string'),
				'registers' => new \Sql('COUNT(DISTINCT register)', 'int'),
				'register' => new \Sql('MIN(register)', 'int'),
			])
			->whereRegister('IN', $cRegisterAccount)
			->whereStatus(Cash::VALID)
			->whereSource('NOT IN', CashSetting::SOURCES_OUTSIDE_ACCOUNTING)
			->whereDate('>=', $eFinancialYearPrevious['startDate'])
			->whereDate('<', $startDate)
			->where('m1.accountingHash IS NULL')
			->get();

		if(self::isAmount($eCash['amount']) === FALSE) {
			return NULL;
		}

		return [
			'amount' => round($eCash['amount'], 2),
			'first' => $eCash['first'],
			'last' => $eCash['last'],
			'months' => explode(',', $eCash['months']),
			'eRegister' => ($eCash['registers'] === 1) ? $cRegisterAccount[$eCash['register']] : new Register(),
		];

	}

	/** Les opérations validées de l'exercice qui attendent leur import, jusqu'à `$date`. */
	private static function wherePending(CashModel $mCash, \Collection $cRegister, string $startDate, string $date): CashModel {

		return $mCash
			->whereRegister('IN', $cRegister)
			->whereStatus(Cash::VALID)
			->whereSource('NOT IN', CashSetting::SOURCES_OUTSIDE_ACCOUNTING)
			->whereDate('>=', $startDate)
			->whereDate('<=', $date)
			->where('m1.accountingHash IS NULL');

	}

	/** @return array<int, float> par id de cahier, sans ceux qui n'ont pas de ligne */
	private static function sumByRegister(CashModel $mCash): array {

		$cCash = $mCash
			->select([
				'register',
				'amount' => CashLib::getSignedSum(),
			])
			->group('register')
			->getCollection();

		$amounts = [];

		foreach($cCash as $eCash) {
			$amounts[$eCash['register']['id']] = round($eCash['amount'], 2);
		}

		return $amounts;

	}

	/**
	 * Les lignes du compte jusqu'à la date de la comparaison, et l'écriture de correction à toute date de l'exercice : elle
	 * corrige l'ouverture, et sa date, le premier jour que rien n'a figé (`getCorrectionDate()`), peut suivre celle-ci.
	 */
	private static function whereJournal(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, string $date): \journal\OperationModel {

		return \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel($accountLabel)
			->where('m1.date <= '.\journal\Operation::model()->format($date).' OR '.self::getCorrectionSql());

	}

	/** Les lignes d'une écriture de correction (`JournalSetting::HASH_LETTER_CASH_LEDGER`), en condition SQL. */
	private static function getCorrectionSql(): string {
		return \journal\OperationLib::getCashLedgerHashSql();
	}

	private static function getJournalSum(): \Sql {
		return new \Sql('COALESCE(SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount)), 0)', 'float');
	}

	private static function isAmount(float $amount): bool {
		return (abs($amount) >= 0.005);
	}

	/** Un montant explique une part de l'écart quand il va dans son sens sans le dépasser. */
	private static function fits(float $amount, float $remaining): bool {

		return (
			self::isAmount($amount) and
			($amount > 0) === ($remaining > 0) and
			abs($amount) <= abs($remaining) + 0.005
		);

	}

}
?>
