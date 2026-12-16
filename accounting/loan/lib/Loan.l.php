<?php
namespace loan;

class LoanLib extends LoanCrud {

	const PROPERTIES = ['capital', 'releasedAt', 'firstDueAt', 'frequency', 'dues', 'rate', 'method', 'deferral', 'deferralType', 'insurance', 'fees', 'knownAt', 'knownCapital'];

	/** Le compte des prélèvements et la banque suivent le compte d'emprunt : ils ne servent qu'à la comptabilité (C5). */
	const PROPERTIES_ACCOUNT = ['accountLabel', 'bankAccount', 'thirdParty'];

	/**
	 * Le compte d'emprunt ne se choisit qu'en comptabilité, et pas au livre des recettes, qui n'a pas de
	 * sous-compte de classe 1 (CL-12). Un envisagé se crée ou reste envisagé à la création seulement :
	 * il devient signé par son propre geste.
	 *
	 * L'exercice vient de l'emprunt (`eFinancialYear`, posé par la page qui l'a déjà lu) : `ModulePage` ne
	 * passe que l'élément à ces closures. Il les lie aussi à la page, où `self::` la désignerait, d'où `LoanLib::`.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {
		return fn(Loan $e) => array_merge(
			['name', 'status'],
			LoanLib::acceptAccount($e['eFinancialYear']) ? LoanLib::PROPERTIES_ACCOUNT : [],
			LoanLib::PROPERTIES
		);
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return fn(Loan $e) => array_merge(
			['name'],
			LoanLib::acceptAccount($e['eFinancialYear']) ? LoanLib::PROPERTIES_ACCOUNT : [],
			LoanLib::PROPERTIES
		);
	}

	/** L'exercice du jour, ou le dernier, d'où se décide le compte d'emprunt ; vide sans comptabilité. */
	public static function getFinancialYear(\structure\Structure $eStructure): \financialYear\FinancialYear {

		if($eStructure->usesAccounting() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(\Clock::date());

	}

	public static function acceptAccount(\financialYear\FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts() === FALSE);
	}

	public static function getSelection(): array {

		$selectionRealignment = Realignment::getSelection();
		$selectionRealignment['reading'] = ['filename', 'hash', 'proof'];

		// Le compte des prélèvements vit dans une table de la comptabilité, absente sans elle : il se lit à part
		// (`prepareRead()`, `prepareForm()`), quand la structure la tient
		return [
			'thirdParty' => ['name'],
		] + Loan::getSelection() + [
			'cRealignment' => new RealignmentModel()
				->select($selectionRealignment)
				->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
				->delegateCollection('loan'),
		];

	}

	/** Par date de déblocage : `prepareList()` les range ensuite par état. */
	public static function getAll(): \Collection {

		return Loan::model()
			->select(self::getSelection())
			->sort(['releasedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function getById(mixed $id, array $properties = []): Loan {
		return parent::getById($id, $properties ?: self::getSelection());
	}

	/**
	 * Les emprunts rattachés à un compte, sous chaque numéro par lequel un écran de la comptabilité peut nommer
	 * ce compte : les préfixes de son numéro complet, de trois chiffres jusqu'au numéro lui-même. `164` au bilan,
	 * `1641` à la liasse ou à la balance, `16410000` au livre journal tombent ainsi sur une clé. Un préfixe complété
	 * de zéros n'en est pas une : `16400000` est un autre compte que `16410000`. Le compte d'un emprunt n'est jamais
	 * un 1688 ni un 169 (`Loan::accountLabel.loan`).
	 *
	 * @return \Collection[]
	 */
	public static function getByAccounts(): array {

		$loans = [];

		foreach(self::getWithAccount() as $eLoan) {

			for($length = 3; $length <= mb_strlen($eLoan['accountLabel']); $length++) {

				$class = mb_substr($eLoan['accountLabel'], 0, $length);

				$loans[$class] ??= new \Collection();
				$loans[$class][$eLoan['id']] = $eLoan;

			}

		}

		return $loans;

	}

	/** Les emprunts rattachés à un compte, quel que soit leur statut. */
	public static function getWithAccount(): \Collection {

		return Loan::model()
			->select(['id', 'name', 'status', 'accountLabel'])
			->whereAccountLabel('!=', NULL)
			->sort(['releasedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/** Les emprunts que la comptabilité porte : signés, et rattachés à un compte. */
	public static function getSignedWithAccount(): \Collection {

		return Loan::model()
			->select(self::getSelection())
			->whereStatus(Loan::SIGNED)
			->whereAccountLabel('!=', NULL)
			->sort(['releasedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Un emprunt saisi depuis le document de la banque garde sa lecture, et avec elle son fichier, qui
	 * rejoint les justificatifs quand la structure les tient (`ReadingLib::storeProof()`). `eReading` est
	 * posé par la page qui l'a relu, et vide pour un emprunt saisi à la main.
	 */
	public static function create(Loan $e): void {

		$e['eReading'] ??= new Reading();

		Loan::model()->beginTransaction();

			parent::create($e);

			if(
				$e['eReading']->notEmpty() and
				ReadingLib::attach($e['eReading'], $e)
			) {
				ReadingLib::storeProof($e['eReading']);
			}

		Loan::model()->commit();

		\media\LoanDocumentLib::deleteFiles();

	}

	/**
	 * Ce que le formulaire propose pour les prélèvements et la banque, en comptabilité seulement : les comptes
	 * bancaires actifs, et celui que l'emprunt porte déjà s'il a été désactivé depuis (`Loan::bankAccount.unknown`).
	 * Un emprunt neuf prend le compte et la banque lus sur le document de la banque, sinon le compte quand la
	 * structure n'en a qu'un (C4). Un envisagé n'a pas encore de prélèvements : rien ne lui propose de compte,
	 * qui se choisit une fois le contrat signé.
	 */
	public static function prepareForm(Loan $e, bool $acceptAccount): void {

		$e['bankAccountRead'] = FALSE;
		$e['thirdPartyRead'] = FALSE;

		if($acceptAccount === FALSE) {
			return;
		}

		$cBankAccount = \bank\BankAccountLib::getList()->find(fn(\bank\BankAccount $eBankAccount) => (
			$eBankAccount['status'] === \bank\BankAccount::ACTIVE or
			($e['bankAccount']->notEmpty() and $eBankAccount->is($e['bankAccount']))
		));

		$e['cBankAccount'] = $cBankAccount;

		if($e->exists()) {
			return;
		}

		// Une lecture faite avant le 2026-10-26 ne relevait ni le compte ni la banque
		$values = (($e['eReading']->notEmpty() and $e['eReading']->isRead()) ? $e['eReading']['values'] : []) + ['bankAccount' => NULL, 'thirdParty' => NULL];

		if($e->isPlanned()) {
			$e['bankAccount'] = new \bank\BankAccount();
		} else if($values['bankAccount'] !== NULL and $cBankAccount->offsetExists($values['bankAccount'])) {
			$e['bankAccount'] = $cBankAccount[$values['bankAccount']];
			$e['bankAccountRead'] = TRUE;
		} else if($cBankAccount->count() === 1) {
			$e['bankAccount'] = $cBankAccount->first();
		}

		if($values['thirdParty'] !== NULL) {
			$e['thirdParty'] = \thirdParty\ThirdPartyLib::getById($values['thirdParty']);
			$e['thirdPartyRead'] = $e['thirdParty']->notEmpty();
		}

	}

	public static function update(Loan $e, array $properties): void {

		$e['updatedAt'] = Loan::model()->now();
		$properties[] = 'updatedAt';

		parent::update($e, $properties);

	}

	/**
	 * Un emprunt part avec ses recalages et les lectures de ses documents, dont les fichiers quittent le
	 * disque une fois la transaction validée (`ReadingLib::delete()`).
	 */
	public static function delete(Loan $e): void {

		$e->expects(['id']);

		Loan::model()->beginTransaction();

			RealignmentLib::deleteByLoan($e);
			ReadingLib::deleteByLoan($e);

			parent::delete($e);

		Loan::model()->commit();

		\media\LoanDocumentLib::deleteFiles();

	}

	/** Un compte bancaire supprimé quitte les emprunts dont il recevait les prélèvements. */
	public static function detachBankAccount(\bank\BankAccount $eBankAccount): void {

		$cLoan = Loan::model()
			->select('id')
			->whereBankAccount($eBankAccount)
			->getCollection();

		self::detach($cLoan, 'bankAccount', new \bank\BankAccount());

	}

	/** La remise à zéro de la comptabilité efface tous les comptes bancaires, et garde les emprunts. */
	public static function detachBankAccounts(): void {

		$cLoan = Loan::model()
			->select('id')
			->whereBankAccount('!=', NULL)
			->getCollection();

		self::detach($cLoan, 'bankAccount', new \bank\BankAccount());

	}

	/** Un tiers supprimé n'est plus la banque d'aucun emprunt. */
	public static function detachThirdParty(\thirdParty\ThirdParty $eThirdParty): void {

		$cLoan = Loan::model()
			->select('id')
			->whereThirdParty($eThirdParty)
			->getCollection();

		self::detach($cLoan, 'thirdParty', new \thirdParty\ThirdParty());

	}

	private static function detach(\Collection $cLoan, string $property, \Element $eElementEmpty): void {

		foreach($cLoan as $eLoan) {

			$eLoan[$property] = $eElementEmpty;

			self::update($eLoan, [$property]);

		}

	}

	public static function sign(Loan $e): void {

		$e['status'] = Loan::SIGNED;

		self::update($e, ['status']);

	}

	/**
	 * Le tableau de chaque emprunt et ce que la liste en montre, à la date du jour : le capital restant dû,
	 * la prochaine échéance, la place de l'emprunt sur la frise des années. Rend le total restant dû et la
	 * frise, qui couvre toutes les années des emprunts et l'année en cours.
	 */
	public static function prepareList(\Collection $cLoan): array {

		$today = \Clock::date();

		foreach($cLoan as $eLoan) {
			self::prepare($eLoan, $today);
		}

		// Les emprunts en cours d'abord, puis ceux à débloquer, les envisagés, et ceux qui sont remboursés
		$cLoan->sort(fn(Loan $eLoan1, Loan $eLoan2) => (
			array_search($eLoan1['state'], LoanSetting::STATES) <=> array_search($eLoan2['state'], LoanSetting::STATES) ?:
			strcmp($eLoan1['releasedAt'], $eLoan2['releasedAt'])
		));

		$startYear = (int)substr($today, 0, 4);
		$endYear = $startYear;
		$remaining = 0.0;

		foreach($cLoan as $eLoan) {

			$startYear = min($startYear, (int)substr($eLoan['releasedAt'], 0, 4));
			$endYear = max($endYear, (int)substr($eLoan['lastDueAt'], 0, 4));

			if($eLoan['state'] === LoanSetting::STATE_RUNNING) {
				$remaining += $eLoan['remaining'];
			}

		}

		// Le rail se pose depuis le déblocage : sa longueur jusqu'à la dernière échéance, et la part écoulée
		foreach($cLoan as $eLoan) {

			$start = self::getTimelinePosition($eLoan['releasedAt'], $startYear, $endYear);
			$end = self::getTimelinePosition($eLoan['lastDueAt'], $startYear, $endYear);
			$now = self::getTimelinePosition(min($today, $eLoan['lastDueAt']), $startYear, $endYear);

			$eLoan['timeline'] = [
				'start' => $start,
				'end' => $end,
				'right' => round(100 - $end, 2),
				'width' => round($end - $start, 2),
				'elapsed' => round(max($now - $start, 0), 2),
			];

		}

		return [
			'remaining' => round($remaining, 2),
			'today' => self::getTimelinePosition($today, $startYear, $endYear),
			'years' => self::getTimelineYears($startYear, $endYear, (int)substr($today, 0, 4)),
			'currentYear' => (int)substr($today, 0, 4),
		];

	}

	/**
	 * La fiche : le tableau par année, l'année en cours ouverte, ou la plus proche quand l'emprunt n'y court
	 * pas, et avec elle chaque année où un recalage repart : sa ligne dit pourquoi les échéances changent.
	 */
	public static function prepareRead(Loan $eLoan, \financialYear\FinancialYear $eFinancialYear): void {

		$today = \Clock::date();

		self::prepare($eLoan, $today);

		// Chaque recalage se juge sur l'emprunt entier, pour savoir s'il est le dernier et se modifie encore
		foreach($eLoan['cRealignment'] as $eRealignment) {
			$eRealignment['loan'] = $eLoan;
		}

		if($eLoan['accountLabel'] !== NULL and self::acceptAccount($eFinancialYear)) {
			$eLoan['eAccount'] = \account\AccountLib::getLongestPrefix($eLoan['accountLabel'], $eFinancialYear);
		} else {
			$eLoan['eAccount'] = new \account\Account();
		}

		if($eLoan['bankAccount']->notEmpty() and self::acceptAccount($eFinancialYear)) {
			$eLoan['bankAccount'] = \bank\BankAccountLib::getById($eLoan['bankAccount']['id']);
		}

		$eLoan['gap'] = self::getGap($eLoan, $eFinancialYear);
		$eLoan['eReading'] = ReadingLib::getByLoan($eLoan);

		self::prepareDocuments($eLoan);

		$years = ScheduleLib::groupByYear($eLoan, $eLoan['table']);

		// Avec un écart, le tableau s'ouvre sur l'année comparée au compte, celle où se lit le capital de la carte (E2)
		$openYear = ($eLoan['gap'] === NULL) ? (int)substr($today, 0, 4) : (int)substr($eLoan['gap']['eFinancialYear']['endDate'], 0, 4);

		$openYears = [min(max($openYear, array_key_first($years)), array_key_last($years))];

		// Les débits qui paient chaque échéance, sur un emprunt signé dont la comptabilité connaît le compte bancaire
		if(
			$eLoan->isPlanned() === FALSE and
			$eLoan['accountLabel'] !== NULL and
			$eLoan['bankAccount']->notEmpty() and
			self::acceptAccount($eFinancialYear)
		) {
			$cashflows = DueLib::getCashflowsByLoan($eLoan);
		} else {
			$cashflows = [];

			foreach($eLoan['table'] as $row) {
				$cashflows[$row['position']] = new \Collection();
			}
		}

		foreach($years as $year => $values) {
			foreach($values['rows'] as $position => $row) {

				$years[$year]['rows'][$position]['isFuture'] = ($row['date'] > $today);
				$years[$year]['rows'][$position]['cCashflow'] = $cashflows[$row['position']];

				if($row['realigned'] !== [] and $row['realigned']['eRealignment']->notEmpty()) {
					$openYears[] = $year;
				}

			}
		}

		$eLoan['years'] = $years;
		$eLoan['openYears'] = array_values(array_unique($openYears));
		$eLoan['currentRate'] = ScheduleLib::getRateAt($eLoan, $eLoan['cRealignment'], $today);

		// La fiche se lit sur le tableau en vigueur, recalé ou soldé : ses échéances, et non celles du contrat
		$dueDates = array_column(array_filter($eLoan['table'], fn(array $row) => ($row['settlement'] === FALSE)), 'date');

		$eLoan['scheduledDues'] = count($dueDates);
		$eLoan['scheduledFirstAt'] = ($dueDates === []) ? NULL : $dueDates[array_key_first($dueDates)];
		$eLoan['scheduledLastAt'] = ($dueDates === []) ? NULL : $dueDates[array_key_last($dueDates)];

	}

	/**
	 * Les documents de la fiche, le contrat et celui de chaque recalage. Un document passé aux justificatifs
	 * peut en être retiré depuis eux, mis à la corbeille ou effacé à la fin de sa conservation : il ne se
	 * propose alors plus, plutôt qu'en lien mort. Les justificatifs se lisent en une seule requête, et
	 * seulement s'il y en a.
	 */
	private static function prepareDocuments(Loan $eLoan): void {

		$cRealignment = $eLoan['cRealignment'];

		$proofIds = [];

		foreach([$eLoan['eReading'], ...$cRealignment->getColumn('reading')] as $eReading) {
			if($eReading->notEmpty() and $eReading['proof']->notEmpty()) {
				$proofIds[] = $eReading['proof']['id'];
			}
		}

		// Sans les justificatifs, leurs tables manquent : un document qui y est passé ne s'ouvre plus
		if($proofIds !== [] and LoanSetting::acceptProof(\structure\Structure::getConnected())) {
			$cProof = \proof\ProofLib::getByIds($proofIds, ['id', 'status', 'erasedAt', ...\proof\Proof::getNameSelection()], index: 'id');
		} else {
			$cProof = new \Collection();
		}

		$isAvailable = fn(Reading $eReading): bool => (
			$eReading['proof']->empty() or (
				$cProof->offsetExists($eReading['proof']['id']) and
				$cProof[$eReading['proof']['id']]['status'] === \proof\Proof::ACTIVE and
				$cProof[$eReading['proof']['id']]['erasedAt'] === NULL
			)
		);

		// Le justificatif lu remplace son délégué, pour que la fiche le nomme comme les justificatifs le nomment
		$prepare = function(Reading $eReading) use($cProof, $isAvailable): Reading {

			if($eReading->empty()) {
				return $eReading;
			}

			if($isAvailable($eReading) === FALSE) {
				return new Reading();
			}

			if($eReading['proof']->notEmpty()) {
				$eReading['proof'] = $cProof[$eReading['proof']['id']];
			}

			return $eReading;

		};

		$eLoan['eReading'] = $prepare($eLoan['eReading']);

		foreach($cRealignment as $eRealignment) {
			$eRealignment['reading'] = $prepare($eRealignment['reading']);
		}

	}

	/**
	 * L'écart de la fiche, entre les tableaux et le compte de l'emprunt au dernier jour du dernier exercice clos
	 * (spec, règle 12) : NULL quand il n'y a rien à comparer ou que les deux se rejoignent au centime. Un
	 * envisagé n'est jamais comparé à la comptabilité (Q3), et le livre des recettes n'a pas de compte 16.
	 * L'écart est celui du compte entier, avec tous les emprunts signés qui y sont rattachés (CL-14).
	 */
	private static function getGap(Loan $eLoan, \financialYear\FinancialYear $eFinancialYear): ?array {

		if(
			$eLoan->isPlanned() or
			$eLoan['accountLabel'] === NULL or
			self::acceptAccount($eFinancialYear) === FALSE
		) {
			return NULL;
		}

		// `getAll()` range les exercices du plus récent au plus ancien : le premier clos est le dernier clos
		$eFinancialYearClosed = \financialYear\FinancialYearLib::getAll()->find(fn($e) => $e->isClosed(), limit: 1, default: new \financialYear\FinancialYear());

		if(self::acceptAccount($eFinancialYearClosed) === FALSE) {
			return NULL;
		}

		$cLoan = Loan::model()
			->select(self::getSelection())
			->whereStatus(Loan::SIGNED)
			->whereAccountLabel($eLoan['accountLabel'])
			->getCollection();

		$gap = self::getGapsByAccount($cLoan, $eFinancialYearClosed)[$eLoan['accountLabel']];

		if($gap['gap'] === 0.0) {
			return NULL;
		}

		return $gap + ['eFinancialYear' => $eFinancialYearClosed];

	}

	/**
	 * Par compte d'emprunt, le capital restant dû selon les tableaux des emprunts de `$cLoan` à la date, recalages
	 * et solde compris, avec les emprunts du compte et la date, qu'un chiffre affiché porte avec lui. Rien n'y est
	 * lu de la comptabilité.
	 */
	public static function getRemainingByAccount(\Collection $cLoan, string $date): array {

		$remainings = [];

		foreach($cLoan as $eLoan) {

			$remaining = ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']), $date);

			$remainings[$eLoan['accountLabel']] ??= ['accountLabel' => $eLoan['accountLabel'], 'cLoan' => new \Collection(), 'remaining' => 0.0, 'date' => $date];
			$remainings[$eLoan['accountLabel']]['cLoan'][$eLoan['id']] = $eLoan;
			$remainings[$eLoan['accountLabel']]['remaining'] += $remaining;

		}

		foreach($remainings as $accountLabel => $remaining) {
			$remainings[$accountLabel]['remaining'] = round($remaining['remaining'], 2);
		}

		return $remainings;

	}

	/**
	 * Les emprunts signés qui comptent à une date de clôture : débloqués au plus tard ce jour-là, et dont le tableau
	 * doit encore quelque chose ce jour-là. Un emprunt débloqué après la clôture n'est pas une dette de l'exercice,
	 * et un emprunt soldé n'en est plus une : le bilan, les points de clôture et la revue s'arrêtent tous à cette
	 * borne. Avec `$withAccount`, seulement ceux que la comptabilité porte, rattachés à un compte.
	 */
	public static function getRunningAt(string $date, bool $withAccount): \Collection {

		return self::getReleasedBy($date, $withAccount)->find(fn(Loan $eLoan) => ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']), $date) > 0.0);

	}

	/**
	 * Les emprunts signés qui ont couru pendant l'exercice : débloqués au plus tard à sa clôture, et qui devaient
	 * encore quelque chose à son ouverture ou ont été débloqués pendant lui. Un emprunt soldé en cours d'exercice
	 * en est, ses intérêts de l'année sont au 661 : c'est la borne des intérêts de l'exercice, quand le capital
	 * restant dû garde celle de `getRunningAt()`. La veille de l'ouverture, et non l'ouverture : l'échéance du
	 * premier jour est de l'exercice.
	 */
	public static function getRunningDuring(string $startDate, string $endDate, bool $withAccount): \Collection {

		$dayBefore = date('Y-m-d', strtotime($startDate.' -1 day'));

		return self::getReleasedBy($endDate, $withAccount)->find(fn(Loan $eLoan) => (
			$eLoan['releasedAt'] >= $startDate or
			ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']), $dayBefore) > 0.0
		));

	}

	/** Les emprunts signés débloqués au plus tard à la date, par date de déblocage. */
	private static function getReleasedBy(string $date, bool $withAccount): \Collection {

		return Loan::model()
			->select(self::getSelection())
			->whereStatus(Loan::SIGNED)
			->whereAccountLabel('!=', NULL, if: $withAccount)
			->whereReleasedAt('<=', $date)
			->sort(['releasedAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Ce que disent les échéanciers des emprunts que la comptabilité porte, pour la clôture de l'exercice : le
	 * capital restant dû au dernier jour, des emprunts qui courent encore ce jour-là (`cLoan`), et les intérêts des
	 * échéances de l'exercice, des emprunts qui ont couru pendant lui (`cLoanInterest`). Un tableau vide quand aucun
	 * emprunt n'a couru pendant l'exercice.
	 */
	public static function getClosingSchedule(\financialYear\FinancialYear $eFinancialYear): array {

		$cLoanInterest = self::getRunningDuring($eFinancialYear['startDate'], $eFinancialYear['endDate'], TRUE);

		if($cLoanInterest->empty()) {
			return [];
		}

		$cLoan = self::getRunningAt($eFinancialYear['endDate'], TRUE);

		return [
			'cLoan' => $cLoan,
			'remaining' => self::getRemainingTotalAt($cLoan, $eFinancialYear['endDate']),
			'cLoanInterest' => $cLoanInterest,
			'interest' => self::getInterestBetween($cLoanInterest, $eFinancialYear['startDate'], $eFinancialYear['endDate']),
			'date' => $eFinancialYear['endDate'],
		];

	}

	/** Le capital que les tableaux des emprunts de `$cLoan` doivent encore à la date, recalages et solde compris. */
	public static function getRemainingTotalAt(\Collection $cLoan, string $date): float {

		return round(array_sum($cLoan->makeArray(fn(Loan $eLoan) => ScheduleLib::getRemainingAt($eLoan, ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']), $date))), 2);

	}

	/**
	 * Les intérêts des échéances de `$cLoan` datées de `$startDate` à `$endDate`. Les bornes sont celles d'un
	 * exercice, qui ne suit pas toujours l'année civile : les années de `ScheduleLib::groupByYear()` ne s'y
	 * appliquent donc pas.
	 */
	public static function getInterestBetween(\Collection $cLoan, string $startDate, string $endDate): float {

		$interest = 0.0;

		foreach($cLoan as $eLoan) {
			foreach(ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']) as $row) {
				if($row['date'] >= $startDate and $row['date'] <= $endDate) {
					$interest += $row['interest'];
				}
			}
		}

		return round($interest, 2);

	}

	/**
	 * Le capital des emprunts que la comptabilité porte à la clôture qui reste dû au-delà d'un an après elle :
	 * celui que doit encore chaque emprunt après les échéances des douze mois qui la suivent. Un tableau vide quand
	 * aucun emprunt ne compte à la clôture.
	 */
	public static function getRemainingBeyondOneYear(\financialYear\FinancialYear $eFinancialYear): array {

		$cLoan = self::getRunningAt($eFinancialYear['endDate'], TRUE);

		if($cLoan->empty()) {
			return [];
		}

		// Un an à partir du lendemain de la clôture, et non de la clôture : un exercice clos le 29 février finit
		// son année suivante le 28, quand « +1 year » le mènerait au 1er mars. Le lendemain se calcule à part,
		// `strtotime()` additionnant entre elles les unités d'une même expression avant de les appliquer.
		$nextDay = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));
		$date = date('Y-m-d', strtotime($nextDay.' +1 year -1 day'));

		return [
			'cLoan' => $cLoan,
			'remaining' => self::getRemainingTotalAt($cLoan, $date),
			'date' => $date,
		];

	}

	/** Les emprunts signés qui courent à `$date`, avec ou sans compte, chacun avec ses intérêts courus ce jour-là (`accruedInterest`). */
	public static function getAccruedInterestAt(string $date): \Collection {

		$cLoan = self::getRunningAt($date, FALSE);

		foreach($cLoan as $eLoan) {
			$eLoan['accruedInterest'] = ScheduleLib::getAccruedInterestAt($eLoan, ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']), $date);
		}

		return $cLoan;

	}

	/**
	 * Par compte d'emprunt, le capital restant dû selon les tableaux des emprunts de `$cLoan` au dernier jour de
	 * l'exercice contre le solde créditeur du compte à ce jour. Le solde se lit sur l'exercice seul : son à-nouveau
	 * y compte une fois, quand la somme de plusieurs exercices le compterait autant de fois qu'il y en a. Un compte
	 * sans écriture sur l'exercice a un solde nul. Chaque compte porte ses emprunts, que la carte nomme.
	 */
	public static function getGapsByAccount(\Collection $cLoan, \financialYear\FinancialYear $eFinancialYear): array {

		$gaps = array_map(fn(array $remaining) => $remaining + ['balance' => 0.0], self::getRemainingByAccount($cLoan, $eFinancialYear['endDate']));

		if($gaps === []) {
			return [];
		}

		// Les numéros de compte sont tous de même longueur (`AccountLabelLib::pad()`) : la classe ne rend que le compte lui-même
		foreach(\journal\OperationLib::getTotalsByAccount($eFinancialYear, array_keys($gaps)) as $eOperation) {
			$gaps[$eOperation['accountLabel']]['balance'] = -$eOperation['total'];
		}

		foreach($gaps as $accountLabel => $gap) {

			$gaps[$accountLabel]['balance'] = round($gap['balance'], 2);
			$gaps[$accountLabel]['gap'] = round($gap['balance'] - $gap['remaining'], 2);

		}

		return $gaps;

	}

	private static function prepare(Loan $eLoan, string $today): void {

		$table = ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']);

		$eLoan['table'] = $table;
		$eLoan['lastDueAt'] = $table[array_key_last($table)]['date'];
		$eLoan['remaining'] = ScheduleLib::getRemainingAt($eLoan, $table, $today);
		$eLoan['next'] = ScheduleLib::getNextAfter($table, $today);
		$eLoan['payment'] = ScheduleLib::getContractPayment($eLoan);

		if($eLoan->isPlanned()) {
			$eLoan['state'] = LoanSetting::STATE_PLANNED;
		} else if($today < $eLoan['releasedAt']) {
			$eLoan['state'] = LoanSetting::STATE_UPCOMING;
		} else if($eLoan['next'] === []) {
			$eLoan['state'] = LoanSetting::STATE_REPAID;
		} else {
			$eLoan['state'] = LoanSetting::STATE_RUNNING;
		}

	}

	/** La place d'une date sur la frise, en pour cent : chaque année y occupe une case de même largeur. */
	private static function getTimelinePosition(string $date, int $startYear, int $endYear): float {

		$year = (int)substr($date, 0, 4);
		$days = (int)date('L', mktime(0, 0, 0, 1, 1, $year)) ? 366 : 365;
		$day = (int)date('z', strtotime($date));

		return round(($year - $startYear + $day / $days) / ($endYear + 1 - $startYear) * 100, 2);

	}

	/**
	 * Les années de la frise, et celles qui s'écrivent : la première, la dernière, l'année en cours, puis
	 * une sur deux, ou moins quand la frise est longue. Une année collée à une année toujours écrite
	 * s'efface, sans quoi les deux millésimes se touchent à 360 px.
	 */
	private static function getTimelineYears(int $startYear, int $endYear, int $currentYear): array {

		$always = [$startYear, $currentYear, $endYear];
		$step = max(2, (int)ceil(($endYear - $startYear + 1) / 6));

		$years = [];

		for($year = $startYear; $year <= $endYear; $year++) {

			$isNearAlways = FALSE;

			foreach($always as $bound) {
				if(abs($year - $bound) === 1) {
					$isNearAlways = TRUE;
				}
			}

			$years[$year] = (in_array($year, $always) or (($year - $startYear) % $step === 0 and $isNearAlways === FALSE));

		}

		return $years;

	}

}
?>
