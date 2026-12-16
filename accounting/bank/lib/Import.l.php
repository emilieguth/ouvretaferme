<?php
namespace bank;

class ImportLib extends ImportCrud {

	use \Notifiable;

	/** Les années qui ont un onglet sur la page des imports, les plus récentes qui ont un import. */
	const TIMELINE_YEARS = 3;

	/** Au-delà, la tête de la page des imports range ce qui reste à faire par nature (piste N, décidée le 2026-11-03). */
	const TIMELINE_TODO_CARDS = 2;

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['account'];
	}

	public static function getWaitingImports(): \Collection {

		$cImport = Import::model()
			->select(Import::getSelection())
			->whereAccount(NULL)
			->sort(['processedAt' => SORT_DESC])
			->getCollection();

		return $cImport->find(fn($e) => count(($e['result']['imported']) ?? []) > 0);

	}

	public static function getLastImport(): Import {

		return Import::model()
			->select(Import::getSelection())
			->sort(['processedAt' => SORT_DESC])
			->get();
	}

	public static function getLastByAccount(BankAccount $eBankAccount, ?string $source = NULL): Import {

		if($eBankAccount->empty()) {
			return new Import();
		}

		return Import::model()
			->select(Import::getSelection())
			->whereAccount($eBankAccount)
			->whereSource($source, if: $source !== NULL)
			->sort(['processedAt' => SORT_DESC])
			->get();

	}

	public static function getCoverageStart(\Collection $cImport): ?string {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		return self::getCoverageStartFrom(
			$cFinancialYear->empty() ? NULL : min($cFinancialYear->getColumn('startDate')),
			$cImport,
			\structure\Structure::getConnected()->producerType() === \structure\Structure::TRAINING
		);

	}

	/**
	 * Une ferme de formation n'a pas de relevé pour les mois qui précèdent le premier qu'on lui fait
	 * importer : sa couverture commence à ce premier import, et un trou entre deux imports reste un trou
	 * (R-26, CL-93).
	 */
	public static function getCoverageStartFrom(?string $start, \Collection $cImport, bool $fromFirstImport): ?string {

		if($start === NULL or $fromFirstImport === FALSE) {
			return $start;
		}

		$starts = [];

		foreach($cImport as $eImport) {
			if($eImport->isCovering() and $eImport['startDate'] !== NULL) {
				$starts[] = substr($eImport['startDate'], 0, 10);
			}
		}

		return ($starts === []) ? $start : max($start, min($starts));

	}

	/**
	 * Un compte désactivé ne reçoit plus aucun import (R-42) : un trou n'y serait jamais comblé. Le statut
	 * se relit pour que la règle vaille pour tout appelant, quelle que soit la sélection de son compte.
	 */
	private static function isCoverable(BankAccount $eBankAccount): bool {

		return BankAccount::model()
			->whereId($eBankAccount)
			->whereStatus(BankAccount::INACTIVE)
			->exists() === FALSE;

	}

	public static function getGapsByAccount(BankAccount $eBankAccount, EmptyPeriod $eEmptyPeriodExcluded = new EmptyPeriod()): array {

		if(self::isCoverable($eBankAccount) === FALSE) {
			return [];
		}

		$cImport = Import::model()
			->select(['id', 'startDate', 'endDate', 'status', 'refusal', 'result'])
			->whereAccount($eBankAccount)
			->whereStatus('IN', [Import::PARTIAL, Import::FULL, Import::NONE, Import::REFUSED])
			->getCollection();

		$cEmptyPeriod = EmptyPeriodLib::getByAccount($eBankAccount)
			->find(fn(EmptyPeriod $eEmptyPeriod) => $eEmptyPeriod->is($eEmptyPeriodExcluded) === FALSE);

		return self::getGapsDeclarable($cImport, $cEmptyPeriod, self::getCoverageStart($cImport));

	}

	public static function getGapsDeclarable(\Collection $cImport, \Collection $cEmptyPeriod, ?string $from): array {

		if($from === NULL) {
			return [];
		}

		$periodsRefused = [];

		foreach($cImport as $eImport) {

			$periodRefused = $eImport->getRefusedPeriod();

			if($periodRefused !== NULL) {
				$periodsRefused[] = $periodRefused;
			}

		}

		$gaps = self::getGaps($cImport, $from, $cEmptyPeriod);

		foreach($gaps as $key => $gap) {
			$gaps[$key]['declarable'] = array_any($periodsRefused, fn(array $period) => $period['from'] <= $gap['to'] and $gap['from'] <= $period['to']) === FALSE;
		}

		return $gaps;

	}

	/**
	 * Un import NONE couvre sa période comme un FULL : la source a été lue et les opérations étaient déjà
	 * en base. Un refus, une lecture en cours ou une erreur n'ont rien lu.
	 */
	public static function getGaps(\Collection $cImport, ?string $from = NULL, \Collection $cEmptyPeriod = new \Collection()): array {

		$periods = [];

		foreach($cImport as $eImport) {

			if($eImport->isCovering() and $eImport['startDate'] !== NULL) {
				$periods[] = [substr($eImport['startDate'], 0, 10), substr($eImport['endDate'], 0, 10)];
			}

		}

		if($periods === []) {
			return [];
		}

		foreach($cEmptyPeriod as $eEmptyPeriod) {
			$periods[] = [$eEmptyPeriod['startDate'], $eEmptyPeriod['endDate']];
		}

		sort($periods);

		$gaps = [];
		$coveredUntil = ($from === NULL) ? NULL : date('Y-m-d', strtotime($from.' - 1 day'));

		foreach($periods as [$startDate, $endDate]) {

			if(
				$coveredUntil !== NULL and
				$startDate > date('Y-m-d', strtotime($coveredUntil.' + 1 day'))
			) {
				$gaps[] = [
					'from' => date('Y-m-d', strtotime($coveredUntil.' + 1 day')),
					'to' => date('Y-m-d', strtotime($startDate.' - 1 day')),
				];
			}

			if($coveredUntil === NULL or $endDate > $coveredUntil) {
				$coveredUntil = $endDate;
			}

		}

		return $gaps;

	}

	private static function getSelectionChronology(): array {
		return ['id', 'account', 'filename', 'startDate', 'endDate', 'result', 'status', 'refusal', 'source', 'hash', 'automatic', 'createdAt', 'processedAt'];
	}

	public static function getChronology(BankAccount $eBankAccount): array {

		$cImport = Import::model()
			->select(self::getSelectionChronology())
			->whereAccount($eBankAccount)
			->whereStatus('!=', Import::ERROR)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		self::fillStatementCounts($cImport);

		$cImportHead = new \Collection();
		$periods = [];
		$periodsRefused = [];

		foreach($cImport as $eImport) {

			if($eImport['status'] === Import::REFUSED) {

				$periodRefused = $eImport->getRefusedPeriod();

				if($periodRefused !== NULL) {
					$periodsRefused[] = $periodRefused + ['import' => $eImport, 'emptyPeriod' => new EmptyPeriod(), 'cImportRefused' => new \Collection()];
				} else {
					$cImportHead->append($eImport);
				}

			} else if($eImport['status'] === Import::PROCESSING) {

				if($eImport['source'] === Import::PDF) {
					$cImportHead->append($eImport);
				}

			} else if($eImport['status'] !== Import::NONE or $eImport['source'] !== Import::ENABLE_BANKING) {
				$periods[] = ['from' => substr($eImport['startDate'], 0, 10), 'to' => substr($eImport['endDate'], 0, 10), 'import' => $eImport, 'emptyPeriod' => new EmptyPeriod(), 'cImportRefused' => new \Collection()];
			}

		}

		$cEmptyPeriod = EmptyPeriodLib::getByAccount($eBankAccount);

		foreach($cEmptyPeriod as $eEmptyPeriod) {
			$periods[] = ['from' => $eEmptyPeriod['startDate'], 'to' => $eEmptyPeriod['endDate'], 'import' => new Import(), 'emptyPeriod' => $eEmptyPeriod, 'cImportRefused' => new \Collection()];
		}

		$gaps = self::isCoverable($eBankAccount) ? self::getGapsDeclarable($cImport, $cEmptyPeriod, self::getCoverageStart($cImport)) : [];

		// Le trou reste entier et porte les refus de soldes qui le recoupent : la cause d'un trou se lit
		// avec lui, et une seule chose reste à faire (G2, décidé le 2026-11-03). Un refus qui recoupe deux
		// trous se range sous chacun ; un refus qui n'en recoupe aucun garde sa propre période.
		$refusedUnderGap = [];

		foreach($gaps as $gap) {

			$cImportRefused = new \Collection();

			foreach($periodsRefused as $position => $periodRefused) {

				if($periodRefused['from'] <= $gap['to'] and $gap['from'] <= $periodRefused['to']) {
					$cImportRefused->append($periodRefused['import']);
					$refusedUnderGap[$position] = TRUE;
				}

			}

			$periods[] = $gap + [
				'days' => (int)round((strtotime($gap['to']) - strtotime($gap['from'])) / 86400) + 1,
				'import' => new Import(),
				'emptyPeriod' => new EmptyPeriod(),
				'cImportRefused' => $cImportRefused,
			];

		}

		foreach($periodsRefused as $position => $periodRefused) {

			if(isset($refusedUnderGap[$position]) === FALSE) {
				$periods[] = $periodRefused;
			}

		}

		$sortKey = fn(array $period) => [$period['to'], $period['from'], $period['import']->empty() ? 0 : $period['import']['id']];

		usort($periods, fn(array $period1, array $period2) => $sortKey($period2) <=> $sortKey($period1));

		return [
			'head' => $cImportHead,
			'periods' => $periods,
		];

	}

	public static function getForChronology(BankAccount $eBankAccount, int $id): Import {

		$eImport = Import::model()
			->select(self::getSelectionChronology())
			->whereAccount($eBankAccount)
			->whereId($id)
			->get();

		if($eImport->notEmpty()) {
			self::fillStatementCounts(new \Collection([$eImport]));
		}

		return $eImport;

	}

	/**
	 * La chronologie rangée pour la page des imports, sans requête : ce qui attend un geste, toutes années
	 * confondues, puis les trois dernières années qui ont un import, et dans chacune les mois et leurs lignes.
	 *
	 * Un trou se découpe au mois et chaque morceau dit s'il continue avant ou après lui, mais compte une seule
	 * fois par année et une seule fois en tête : c'est une seule chose à faire. Un import se montre entier dans
	 * chaque mois qu'il touche. Un mois sans ligne reste neutre, y compris après le dernier import (R-29) :
	 * rien n'y dit que le compte est à jour.
	 */
	public static function getTimeline(array $chronology, string $today): array {

		$years = [];
		$lastDay = NULL;

		foreach($chronology['periods'] as $period) {

			if($period['import']->empty()) {
				continue;
			}

			for($year = (int)substr($period['from'], 0, 4); $year <= (int)substr($period['to'], 0, 4); $year++) {
				$years[$year] = [];
			}

			if($period['import']->isCovering()) {
				$lastDay = max($lastDay ?? $period['to'], $period['to']);
			}

		}

		krsort($years);
		$years = array_slice($years, 0, self::TIMELINE_YEARS, preserve_keys: TRUE);

		foreach(array_keys($years) as $year) {

			$months = [];

			for($month = 1; $month <= 12; $month++) {
				$months[$year.'-'.sprintf('%02d', $month)] = ['state' => 'none', 'count' => 0, 'rows' => []];
			}

			$years[$year] = ['count' => 0, 'month' => NULL, 'months' => $months];

		}

		$todo = [];

		foreach($chronology['periods'] as $period) {

			$isGap = ($period['import']->empty() and $period['emptyPeriod']->empty());
			$isTodo = ($isGap or ($period['import']->notEmpty() and $period['import']->isTodo()));

			if($isTodo) {
				$todo[] = $period;
			}

			$yearsTouched = [];

			for($month = substr($period['from'], 0, 7); $month <= substr($period['to'], 0, 7); $month = date('Y-m', strtotime($month.'-01 + 1 month'))) {

				$year = (int)substr($month, 0, 4);

				if(isset($years[$year]) === FALSE) {
					continue;
				}

				$yearsTouched[$year] = TRUE;

				$monthStart = $month.'-01';
				$monthEnd = date('Y-m-t', strtotime($monthStart));

				$years[$year]['months'][$month]['rows'][] = [
					'from' => $isGap ? max($period['from'], $monthStart) : $period['from'],
					'to' => $isGap ? min($period['to'], $monthEnd) : $period['to'],
					'isBefore' => ($isGap and $period['from'] < $monthStart),
					'isAfter' => ($isGap and $period['to'] > $monthEnd),
					'isTodo' => $isTodo,
					'period' => $period,
				];

				if($isTodo) {
					$years[$year]['months'][$month]['count']++;
				}

			}

			if($isTodo) {
				foreach(array_keys($yearsTouched) as $year) {
					$years[$year]['count']++;
				}
			}

		}

		$cImportReading = new \Collection();

		foreach($chronology['head'] as $eImport) {

			if($eImport->isTodo()) {
				$todo[] = ['from' => NULL, 'to' => NULL, 'import' => $eImport, 'emptyPeriod' => new EmptyPeriod(), 'cImportRefused' => new \Collection()];
			} else {
				$cImportReading->append($eImport);
			}

		}

		$monthToday = substr($today, 0, 7);
		$monthDefault = NULL;

		foreach($years as $year => $yearData) {

			$monthTodo = NULL;
			$monthFilled = NULL;

			foreach($yearData['months'] as $month => $monthData) {

				if($monthData['count'] > 0) {
					$state = 'todo';
					$monthTodo = $month;
				} else if($monthData['rows'] !== []) {
					$state = 'done';
					$monthFilled = $month;
				} else {
					$state = 'none';
				}

				$years[$year]['months'][$month]['state'] = $state;

			}

			$years[$year]['month'] = $monthTodo ?? (($year === (int)substr($today, 0, 4)) ? $monthToday : ($monthFilled ?? $year.'-12'));

			if($monthTodo !== NULL) {
				$monthDefault = max($monthDefault ?? $monthTodo, $monthTodo);
			}

		}

		if($monthDefault === NULL and $years !== []) {
			$monthDefault = $years[array_key_first($years)]['month'];
		}

		return [
			'todo' => $todo,
			'natures' => (count($todo) > self::TIMELINE_TODO_CARDS) ? self::getTodoNatures($todo) : [],
			'cImportReading' => $cImportReading,
			'years' => $years,
			'month' => $monthDefault,
			'lastDay' => $lastDay,
		];

	}

	/**
	 * Ce qui reste à faire rangé par nature, dans l'ordre où la tête les montre, avec ce que chacune compte
	 * en tout : les jours d'un trou, les mouvements d'un relevé à trancher ou à vérifier, les relevés refusés.
	 * Un trou porte ses refus (G2) et reste un trou.
	 */
	public static function getTodoNatures(array $todo): array {

		$natures = [];

		foreach(['gap', 'pending', 'frontier', 'refused'] as $nature) {
			$natures[$nature] = ['periods' => [], 'total' => 0];
		}

		foreach($todo as $period) {

			$eImport = $period['import'];

			if($eImport->empty()) {
				$nature = 'gap';
				$value = $period['days'];
			} else if($eImport['status'] === Import::REFUSED) {
				$nature = 'refused';
				$value = 1;
			} else if($eImport->acceptPending()) {
				$nature = 'pending';
				$value = count($eImport->getPending());
			} else {
				$nature = 'frontier';
				$value = $eImport->countFrontier();
			}

			$natures[$nature]['periods'][] = $period;
			$natures[$nature]['total'] += $value;

		}

		return array_filter($natures, fn(array $nature) => $nature['periods'] !== []);

	}

	/** Le mois demandé s'il est dans une année affichée, le mois par défaut de la page sinon. */
	public static function getTimelineMonth(array $timeline, ?string $month): ?string {

		if($month !== NULL and preg_match('/^[0-9]{4}-[0-9]{2}$/', $month) === 1) {

			$year = (int)substr($month, 0, 4);

			if(isset($timeline['years'][$year]['months'][$month])) {
				return $month;
			}

		}

		return $timeline['month'];

	}

	/**
	 * La dernière synchronisation du compte et l'état de sa connexion à la banque, que la tête de la page des
	 * imports dit, comme celle des opérations.
	 */
	public static function fillConnection(BankAccount $eBankAccount): void {

		$eBankAccount['eImportSync'] = self::getLastByAccount($eBankAccount, Import::ENABLE_BANKING);
		$eBankAccount['isEnableBankingMute'] = BankAccountLib::isConnectionMute($eBankAccount, $eBankAccount['eImportSync']);
		$eBankAccount['isEnableBankingAccessValid'] = BankAccountLib::isAccessValid($eBankAccount);

	}

	public static function getReadingByIds(BankAccount $eBankAccount, array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		return Import::model()
			->select(self::getSelectionChronology())
			->whereAccount($eBankAccount)
			->whereId('IN', $ids)
			->whereSource(Import::PDF)
			->whereStatus(Import::PROCESSING)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	public static function countReading(BankAccount $eBankAccount): int {

		return Import::model()
			->whereAccount($eBankAccount)
			->whereSource(Import::PDF)
			->whereStatus(Import::PROCESSING)
			->count();

	}

	public static function getPendingAround(BankAccount $eBankAccount, string $from, string $to, Import $eImportExcluded = new Import()): \Collection {

		return Import::model()
			->select(['id', 'result'])
			->whereAccount($eBankAccount)
			->whereId('!=', $eImportExcluded, if: $eImportExcluded->notEmpty())
			->whereSource(Import::PDF)
			->whereStatus(Import::PARTIAL)
			->whereStartDate('<=', $to.' 23:59:59')
			->whereEndDate('>=', $from.' 00:00:00')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public static function countPending(BankAccount $eBankAccount): int {

		$cImport = Import::model()
			->select(['id', 'result'])
			->whereAccount($eBankAccount)
			->whereSource(Import::PDF)
			->whereStatus(Import::PARTIAL)
			->getCollection();

		return array_sum($cImport->makeArray(fn(Import $eImport) => count($eImport->getPending())));

	}

	public static function getLonely(\financialYear\FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYear->notEmpty()) {
			Import::model()
				->whereStartDate('<=', $eFinancialYear['endDate'].' 00:00:00')
				->whereEndDate('>=', $eFinancialYear['startDate'].' 23:59:59');
		}
		return Import::model()
			->select(Import::getSelection())
			->whereAccount(NULL)
			->whereStatus('!=', Import::NONE)
			->sort(['startDate' => SORT_ASC])
			->getCollection();
	}

	public static function importBankStatement(\structure\Structure $eStructure, BankAccount $eBankAccount, string $field = 'ofx', int $batch = 1): Import {

		if(($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			\Fail::log('Import::ofxMissing', wrapper: $field);
			return new Import();
		}

		$filepath = $_FILES[$field]['tmp_name'];
		$filename = $_FILES[$field]['name'];

		if(\help\FileLib::isPdf(file_get_contents($filepath, length: 8))) {
			return self::importStatement($eStructure, $eBankAccount, $filepath, $filename, $field);
		}

		if(\bank\OfxParserLib::isOfx($filepath) === FALSE) {
			\Fail::log('Import::pdfFormat', [$filename], $field);
			return new Import();
		}

		if($batch > 1) {
			\Fail::log('Import::ofxBatch', [$filename], $field);
			return new Import();
		}

		return self::importFile($eStructure, $eBankAccount, $filepath, $filename, $field);

	}

	public static function importFile(\structure\Structure $eStructure, BankAccount $eBankAccount, string $filepath, string $filename, ?string $field = NULL): Import {

		// Vérification de la taille (max 1 Mo)
		if(filesize($filepath) > 1024 * 1024) {
			\Fail::log('Import::ofxSize', wrapper: $field);
			return new Import();
		}

		Cashflow::model()->beginTransaction();

		// Relu sous verrou : le compte a pu être désactivé depuis le contrôle de la page (R-42)
		$eBankAccountLocked = BankAccount::model()
			->select('status')
			->whereId($eBankAccount)
			->getForUpdate();

		// Rien n'est encore écrit : un rollBack() annulerait aussi la transaction de l'appelant
		if($eBankAccountLocked->acceptImport() === FALSE) {

			\Fail::log('Import::account.active', wrapper: $field);
			Cashflow::model()->commit();
			return new Import();

		}

		if(\bank\OfxParserLib::isOfx($filepath) === FALSE) {

			\Fail::log('Import::ofxFormat', wrapper: $field);
			Cashflow::model()->rollBack();
			return new Import();

		}

		try {

			$ofx = \bank\OfxParserLib::extractFile($filepath);

			$bankAccountInfo = OfxParserLib::extractAccount($ofx, $field);
			if(empty($bankAccountInfo)) {
				Cashflow::model()->rollBack();
				return new Import();
			}

			[$bankId, $accountId] = $bankAccountInfo;

			if(
				($eBankAccount['bankId'] !== NULL and $eBankAccount['bankId'] !== $bankId) or
				($eBankAccount['accountId'] !== NULL and $eBankAccount['accountId'] !== $accountId)
			) {
				// Le fichier d'un autre compte ne se verse pas dans celui-ci : sans compte, la page ouvre le choix du compte.
				$eBankAccount = new BankAccount();
			}

			$import = \bank\OfxParserLib::extractImport($ofx, $field);
			if(empty($import)) {
				Cashflow::model()->rollBack();
				return new Import();
			}

			$content = trim(file_get_contents($filepath));

			// L'en-tête OFX déclare explicitement le charset (ex: CHARSET:1252)
			// mb_detect_encoding est non fiable (retourne UTF-8 en mode non-strict)
			if(!mb_check_encoding($content, 'UTF-8')) {
				preg_match('/^CHARSET:(\S+)/m', $content, $m);
				$charset = match($m[1] ?? '') {
					'8859-1', 'ISO-8859-1' => 'ISO-8859-1',
					default                => 'Windows-1252',
				};
				$content = mb_convert_encoding($content, 'UTF-8', $charset);
			}

			$eImport = new Import([
				'filename' => $filename,
				'account' => $eBankAccount,
				'startDate' => $import['startDate'],
				'endDate' => $import['endDate'],
				'result' => [],
				'status' => ImportElement::PROCESSING,
				'bankId' => $bankId,
				'accountId' => $accountId,
				'ofx' => $content,
			]);

			Import::model()->insert($eImport);

			[$cCashflow, $fitidUndated, $fitidCovered] = \bank\OfxParserLib::extractOperations($ofx, $eBankAccount, $eImport);
			$result = \bank\CashflowLib::insertMultiple($cCashflow) + ['undated' => $fitidUndated, 'covered' => $fitidCovered];

			if(count($result['imported']) === 0) {

				if($ofx->getElementsByTagName('stmttrn')->length === 0) {
					\Fail::log('Import::ofxEmpty', wrapper: $field);
				} else {
					\Fail::log('Import::nothingImported', wrapper: $field);
				}

				$status = ImportElement::NONE;

			} else if(count($result['alreadyImported']) > 0 or count($result['undated']) > 0 or count($result['covered']) > 0) {
				$status = ImportElement::PARTIAL;
			} else {
				$status = ImportElement::FULL;
			}

			// Le fichier est celui du compte, même quand ses mouvements y sont déjà : il lui donne son IBAN. Le fichier
			// d'un autre compte attend le sien, et ne donne rien à celui-ci
			if($eBankAccount->notEmpty()) {
				BankAccountLib::updateIbanRead($eBankAccount, OfxParserLib::extractIban($ofx));
			}

		} catch (\Exception $e) {

			trigger_error('OFX import failed: '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());

			\Fail::log('Import::ofxError', wrapper: $field);
			$status = ImportElement::ERROR;
			$result = [];

		}

		if(isset($eImport)) {

			$eImport['result'] = $result;
			$eImport['status'] = $status;
			$eImport['processedAt'] = new \Sql('NOW()');

			Import::model()->update($eImport, $eImport->extracts(['result', 'status', 'processedAt']));

		}

		Cashflow::model()->commit();

		if(isset($cCashflow)) {
			self::afterImport($eStructure, $eImport['account'], $cCashflow, $result['imported'] ?? []);
		}

		return $eImport ?? new Import();

	}

	public static function afterImport(\structure\Structure $eStructure, BankAccount $eBankAccount, \Collection $cCashflow, array $fitidsImported): void {

		EmptyPeriodLib::deleteCovered($eBankAccount);

		if($fitidsImported === []) {
			return;
		}

		$period = CashflowLib::getImportedPeriod($cCashflow, $fitidsImported);

		if($period !== []) {
			\financialYear\FinancialYearLib::createUntilDate($period['to']);
		}

		$cCashflowImported = CashflowLib::getByFitids($eBankAccount, $fitidsImported);

		self::notify('cashflowImported', $eStructure, $cCashflowImported);

	}

	public static function importStatement(\structure\Structure $eStructure, BankAccount $eBankAccount, string $filepath, string $filename, ?string $field = NULL): Import {

		if($eStructure->acceptRealService() === FALSE) {
			\Fail::log('Import::pdfRealService', [$filename], $field);
			return new Import();
		}

		if($eStructure->acceptRealAccounting() === FALSE) {
			\Fail::log('Import::pdfTest', [$filename], $field);
			return new Import();
		}

		if(filesize($filepath) > BankSetting::IMPORT_PDF_SIZE_MAX) {
			\Fail::log('Import::pdfSize', [filesize($filepath)], $field);
			return new Import();
		}

		$content = file_get_contents($filepath);

		if(\help\FileLib::isPdf($content) === FALSE) {
			\Fail::log('Import::pdfFormat', [$filename], $field);
			return new Import();
		}

		if(\proof\FileLib::isLocked($content)) {
			\Fail::log('Import::pdfLocked', [$filename], $field);
			return new Import();
		}

		// Un relevé déjà déposé sur le compte ne se relit pas : sa lecture se paie de nouveau pour aucune opération
		// de plus. Un relevé refusé ou en erreur se redépose, quel que soit le refus : une lecture peut se tromper,
		// et un compte se réactiver.
		$fileHash = sha1($content);

		$isImported = Import::model()
			->whereAccount($eBankAccount)
			->whereFileHash($fileHash)
			->whereStatus('NOT IN', [Import::REFUSED, Import::ERROR])
			->exists();

		if($isImported) {
			\Fail::log('Import::pdfImported', [$filename], $field);
			return new Import();
		}

		$pages = self::countPages($filepath);

		if($pages === NULL) {
			\Fail::log('Import::pdfUnreadable', [$filename], $field);
			return new Import();
		}

		if($pages > BankSetting::IMPORT_PDF_PAGES_MAX) {
			\Fail::log('Import::pdfPages', [$filename], $field);
			return new Import();
		}

		if(self::countReading($eBankAccount) >= BankSetting::IMPORT_PDF_FILES_MAX) {
			\Fail::log('Import::pdfFiles', [$filename], $field);
			return new Import();
		}

		$hash = NULL;

		// Sans lecture sur l'installation, aucune tâche ne part : elle lèverait à chaque essai. Le relevé naît
		// interrompu, comme au dernier essai d'une lecture qui lève (`StatementReadLib::treatByTask()`).
		$hasReader = ReaderLib::exists();

		Import::model()->beginTransaction();

			new \media\BankStatementLib()->send(new Import(), $hash, $content, 'pdf');

			$eImport = new Import([
				'filename' => $filename,
				'account' => $eBankAccount,
				'startDate' => NULL,
				'endDate' => NULL,
				'result' => [],
				'status' => $hasReader ? Import::PROCESSING : Import::REFUSED,
				'refusal' => $hasReader ? NULL : Import::INTERRUPTED,
				'bankId' => NULL,
				'accountId' => NULL,
				'ofx' => NULL,
				'source' => Import::PDF,
				'hash' => $hash,
				'fileHash' => $fileHash,
				'processedAt' => $hasReader ? NULL : new \Sql('NOW()'),
			]);

			Import::model()->insert($eImport);

			if($hasReader) {
				\queue\QueueLib::push($eStructure['id'], StatementReadLib::TREAT, $eImport['id']);
			}

		Import::model()->commit();

		return $eImport;

	}

	public static function countPages(string $filepath): ?int {

		// Le chemin entre dans une chaîne PostScript, où une parenthèse ou une barre oblique inverse le ferait sortir de la chaîne.
		if(preg_match('/^\/[A-Za-z0-9\/._-]+$/', $filepath) !== 1) {
			return NULL;
		}

		// `runpdfbegin` lit le fichier lui-même : `-dSAFER` le lui interdit sans `--permit-file-read`.
		// Un fichier que Ghostscript n'ouvre pas rend 0 page, avec un code de sortie nul.
		$output = \media\GhostscriptLib::run(['-q', '-dNODISPLAY', '-dSAFER', '--permit-file-read='.$filepath, '-c', '('.$filepath.') (r) file runpdfbegin pdfpagecount = quit'], BankSetting::IMPORT_PDF_PAGES_TIMEOUT, 32);

		$pages = ($output === NULL) ? '' : trim($output['output']);

		return (ctype_digit($pages) and (int)$pages > 0) ? (int)$pages : NULL;

	}

	public static function getStatementPath(Import $eImport): ?string {

		$eImport->expects(['hash']);

		if($eImport['hash'] === NULL) {
			return NULL;
		}

		$path = \storage\DriverLib::directory().'/'.new \media\BankStatementUi()->getBasenameByHash($eImport['hash']);

		return is_file($path) ? $path : NULL;

	}

	public static function getStatementContent(Import $eImport): ?string {

		$path = self::getStatementPath($eImport);

		if($path === NULL) {
			return NULL;
		}

		$content = file_get_contents($path);

		return ($content === FALSE or $content === '') ? NULL : $content;

	}

	public static function getStatementText(Import $eImport): ?string {

		$content = self::getStatementContent($eImport);

		if($content === NULL) {
			return NULL;
		}

		$output = \media\GhostscriptLib::getText($content, BankSetting::IMPORT_PDF_TEXT_TIMEOUT, BankSetting::IMPORT_PDF_TEXT_LENGTH);

		// Un texte coupé, par sa borne ou par le délai, peut avoir perdu des mouvements ou le solde, et gs en échec n'a rendu
		// qu'un début ou son message d'erreur : il ne se lit pas, l'OCR lit le PDF.
		if($output === NULL or $output['cut'] or $output['code'] !== 0) {
			return NULL;
		}

		return (trim($output['output']) !== '') ? $output['output'] : NULL;

	}

	public static function getCovered(BankAccount $eBankAccount, Import $eImportExcluded = new Import()): array {

		return self::getPeriods($eBankAccount, $eImportExcluded, NULL);

	}

	public static function getStatementCovered(BankAccount $eBankAccount): array {

		return self::getPeriods($eBankAccount, new Import(), Import::PDF);

	}

	public static function getSynchronizationCovered(BankAccount $eBankAccount): array {

		return self::getPeriods($eBankAccount, new Import(), Import::ENABLE_BANKING);

	}

	private static function getPeriods(BankAccount $eBankAccount, Import $eImportExcluded, ?string $source): array {

		if($eBankAccount->empty()) {
			return [];
		}

		$cImport = Import::model()
			->select(['id', 'source', 'startDate', 'endDate'])
			->whereAccount($eBankAccount)
			->whereId('!=', $eImportExcluded, if: $eImportExcluded->notEmpty())
			->whereSource($source, if: $source !== NULL)
			->whereStatus('IN', [Import::FULL, Import::PARTIAL, Import::NONE])
			->whereStartDate('!=', NULL)
			// Le premier import qui couvre un jour l'emporte sur les suivants : l'ordre se dit, il ne tient pas à l'index que lit MySQL
			->sort(['id' => SORT_ASC])
			->getCollection();

		$periods = [];

		foreach($cImport as $eImport) {
			$periods[] = [
				'from' => substr($eImport['startDate'], 0, 10),
				'to' => substr($eImport['endDate'], 0, 10),
				'import' => $eImport['id'],
				'source' => $eImport['source'],
			];
		}

		return $periods;

	}

	/**
	 * L'import qui couvre un jour, hors de ceux qu'on écarte : un relevé PDF ne couvre pas le jour de bord
	 * d'un relevé dont les soldes s'enchaînent aux siens (R-16g).
	 *
	 * @param int[] $importsExcluded
	 */
	public static function getCovering(string $day, array $periods, array $importsExcluded = []): ?int {

		$day = substr($day, 0, 10);

		foreach($periods as $period) {

			if(
				$period['from'] <= $day and $day <= $period['to'] and
				in_array($period['import'], $importsExcluded, TRUE) === FALSE
			) {
				return $period['import'];
			}

		}

		return NULL;

	}

	public static function update(Import $e, array $properties): void {

		if(!array_delete($properties, 'account') or count($properties) !== 0) {
			return;
		}

		Import::model()->beginTransaction();

			// Le compte puis l'import, comme delete() : un import concurrent dans ce compte ou un second envoi du
			// choix écrirait un FITID entre leur lecture et le changement de compte.
			$eBankAccountLocked = BankAccount::model()
				->select('status')
				->whereId($e['account'])
				->getForUpdate();

			$eImportLocked = Import::model()
				->select(['account', 'status', 'result'])
				->whereId($e)
				->getForUpdate();

			$e['status'] = $eImportLocked['status'];
			$e['result'] = $eImportLocked['result'];

			// Rien n'est encore écrit : un rollBack() annulerait aussi la transaction de l'appelant
			if($eImportLocked['account']->notEmpty()) {
				Import::model()->commit();
				throw new \NotExpectedAction('Import #'.$e['id'].' already has an account');
			}

			// `build()` a lu le statut avant le verrou : le compte a pu être désactivé depuis (R-42)
			if($eBankAccountLocked->acceptImport() === FALSE) {
				Import::model()->commit();
				\Fail::log('Import::account.active');
				return;
			}

			// Choisir le compte revient à importer dans ce compte : ce qu'il couvre déjà s'écarte comme à l'import
			// (OfxParserLib::extractOperations(), CashflowLib::insertMultiple()), dans le même ordre. Les jours
			// synchronisés sans rien compter, les jours d'un relevé en les comptant (R-16c), puis les FITID que le
			// compte porte déjà, le compte et le FITID étant uniques ensemble.
			$cCashflow = Cashflow::model()
				->select(['id', 'fitid', 'date'])
				->whereImport($e)
				->whereStatus(Cashflow::WAITING)
				->getCollection();

			$fitidsPresent = $cCashflow->empty() ? [] : Cashflow::model()
				->whereAccount($e['account'])
				->whereFitid('IN', $cCashflow->getColumn('fitid'))
				->getColumn('fitid');

			$periodsSynchronization = self::getSynchronizationCovered($e['account']);
			$periodsStatement = self::getStatementCovered($e['account']);

			$cCashflowDiscarded = new \Collection();
			$fitidsCovered = [];
			$fitidsAlreadyImported = [];

			foreach($cCashflow as $eCashflow) {

				if(self::getCovering($eCashflow['date'], $periodsSynchronization) !== NULL) {
					$cCashflowDiscarded->append($eCashflow);
				} else if(self::getCovering($eCashflow['date'], $periodsStatement) !== NULL) {
					$fitidsCovered[] = $eCashflow['fitid'];
					$cCashflowDiscarded->append($eCashflow);
				} else if(in_array($eCashflow['fitid'], $fitidsPresent, TRUE)) {
					$fitidsAlreadyImported[] = $eCashflow['fitid'];
					$cCashflowDiscarded->append($eCashflow);
				}

			}

			if($cCashflowDiscarded->notEmpty()) {

				ReconciliationLib::deleteByCashflow($cCashflowDiscarded);
				AnnotationLib::deleteByCashflow($cCashflowDiscarded);
				\preaccounting\SuggestionLib::deleteByCashflow($cCashflowDiscarded);
				\proof\CashflowLib::deleteByCashflow($cCashflowDiscarded);

				Cashflow::model()
					->whereId('IN', $cCashflowDiscarded)
					->delete();

				// Les imports antérieurs aux mouvements sans date et aux jours de relevé ne portent pas ces clés.
				$result = $e['result'];
				$result['imported'] = array_values(array_diff($result['imported'], $cCashflowDiscarded->getColumn('fitid')));
				$result['covered'] = array_merge($result['covered'] ?? [], $fitidsCovered);
				$result['alreadyImported'] = array_merge($result['alreadyImported'], $fitidsAlreadyImported);

				$e['result'] = $result;

				if($result['imported'] === []) {
					$e['status'] = Import::NONE;
				} else if($result['alreadyImported'] !== [] or ($result['undated'] ?? []) !== [] or $result['covered'] !== []) {
					$e['status'] = Import::PARTIAL;
				}

			}

			parent::update($e, ['account', 'status', 'result']);

			Cashflow::model()
				->whereImport($e)
				->update(['account' => $e['account']]);

		Import::model()->commit();
	}

	/**
	 * Reprise de rapprochement en attente
	 */
	public static function checkForReconciliation(\structure\Structure $eStructure): void {

		$nImportWaiting = Import::model()
			->whereAccount('!=', NULL)
			->whereReconciliation(Import::WAITING)
			->count();

		if($nImportWaiting === 0) {
			return;
		}

		\preaccounting\SuggestionLib::queueCalculation($eStructure);

	}

	/**
	 * Deux requêtes et jamais une jointure : bankReconciliation vit dans la base de la structure et
	 * payment dans la base commune, où l'id d'un règlement n'est unique que borné par la structure.
	 */
	public static function countPaymentClosed(Import $e): int {

		$cPayment = Reconciliation::model()
			->whereCashflow('IN', Cashflow::model()->select('id')->whereImport($e)->getSql())
			->wherePayment('!=', NULL)
			->getColumn('payment');

		if($cPayment->empty()) {
			return 0;
		}

		return \payment\Payment::model()
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $cPayment->getIds())
			->whereClosed(TRUE)
			->count();

	}

	public static function countCashflowLinked(Import $e): int {

		return CashflowLib::whereLinked(Cashflow::model())
			->whereImport($e)
			->count();

	}

	/** @return list<int> les relevés qui s'appuient sur l'import */
	public static function getDependents(Import $e): array {

		$dependents = self::getDependentsByImport([$e['account']['id']]);

		return $dependents[$e['id']] ?? [];

	}

	/**
	 * Les relevés qui s'appuient sur un import (R-22, CL-91) : un mouvement écarté comme déjà importé par
	 * lui, ou en attente parce qu'il lui manque peut-être. Supprimer l'import ferait disparaître le premier
	 * sans laisser de trou dans la chronologie, et écarter ou importer le second écrirait un import supprimé
	 * parmi les écartés de l'autre relevé.
	 *
	 * @return array<int, list<int>> par import, les relevés qui s'appuient sur lui
	 */
	private static function getDependentsByImport(array $accounts): array {

		$cImport = Import::model()
			->select(['id', 'result'])
			->whereAccount('IN', $accounts)
			->whereSource(Import::PDF)
			->whereStatus('IN', [Import::FULL, Import::PARTIAL, Import::NONE])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$dependents = [];

		foreach($cImport as $eImport) {

			$imports = array_merge(
				array_column($eImport['result']['coveredBy'], 'import'),
				array_filter(array_column($eImport->getPending(), 'import'))
			);

			foreach(array_unique($imports) as $import) {
				$dependents[$import][] = $eImport['id'];
			}

		}

		return $dependents;

	}

	public static function fillStatementCounts(\Collection $cImport): void {

		$imports = [];

		foreach($cImport as $eImport) {
			if($eImport->acceptDeleteStatement() and $eImport['status'] !== Import::REFUSED) {
				$imports[] = $eImport['id'];
			}
		}

		if($imports === []) {
			return;
		}

		$accounts = [];

		foreach($cImport as $eImport) {
			$accounts[] = $eImport['account']['id'];
		}

		$dependents = self::getDependentsByImport(array_unique($accounts));
		$cashflows = self::countByImport(Cashflow::model(), $imports);
		$cashflowsLinked = self::countByImport(CashflowLib::whereLinked(Cashflow::model()), $imports);

		$proofs = \proof\Cashflow::model()
			->select(['import' => new \Sql('m2.import', 'int'), 'count' => new \Sql('COUNT(DISTINCT m1.proof)', 'int')])
			->join(Cashflow::model(), 'm1.cashflow = m2.id')
			->where('m2.import', 'IN', $imports)
			->group(new \Sql('m2.import'))
			->getCollection()
			->makeArray(function(\proof\Cashflow $eProofCashflow, &$key) {
				$key = $eProofCashflow['import'];
				return $eProofCashflow['count'];
			});

		foreach($cImport as $eImport) {

			if(in_array($eImport['id'], $imports) === FALSE) {
				continue;
			}

			$eImport['nCashflow'] = $cashflows[$eImport['id']] ?? 0;
			$eImport['nCashflowLinked'] = $cashflowsLinked[$eImport['id']] ?? 0;
			$eImport['dependents'] = $dependents[$eImport['id']] ?? [];
			$eImport['nProofDetached'] = $proofs[$eImport['id']] ?? 0;

		}

	}

	private static function countByImport(CashflowModel $mCashflow, array $imports): array {

		return $mCashflow
			->select(['import', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereImport('IN', $imports)
			->group('import')
			->getCollection()
			->makeArray(function(Cashflow $eCashflow, &$key) {
				$key = $eCashflow['import']['id'];
				return $eCashflow['count'];
			});

	}

	public static function delete(Import $e): void {

		Import::model()
			->select(['account'])
			->get($e);

		Import::model()->beginTransaction();

			// Le compte puis l'import, dans l'ordre de l'écriture d'un relevé : un relevé qui conclut entre le
			// contrôle et la suppression s'appuierait sur un import disparu (CL-91). Un OFX dont le compte
			// n'a pas été lu n'en a pas, et aucun relevé ne peut s'appuyer sur lui.
			if($e['account']->notEmpty()) {
				BankAccount::model()
					->whereId($e['account'])
					->getForUpdate();
			}

			$eImportLocked = Import::model()
				->select(['source', 'status'])
				->whereId($e)
				->getForUpdate();

			$e['source'] = $eImportLocked['source'];
			$e['status'] = $eImportLocked['status'];

			$e['nPaymentClosed'] = self::countPaymentClosed($e);
			$e['nCashflowLinked'] = self::countCashflowLinked($e);
			$e['dependents'] = ($e['source'] === Import::PDF) ? self::getDependents($e) : [];

			// Rien n'est encore écrit : un rollBack() annulerait aussi la transaction de l'appelant
			if($e->acceptDelete() === FALSE) {
				Import::model()->commit();
				throw new \NotExpectedAction('Import #'.$e['id'].' holds a closed payment, a linked cashflow or a dependent statement');
			}

			$hash = Import::model()
				->whereId($e)
				->getValue('hash');

			parent::delete($e);

			$cCashflow = Cashflow::model()
				->select('id')
				->whereImport($e)
				->getCollection();

			ReconciliationLib::deleteByCashflow($cCashflow);
			AnnotationLib::deleteByCashflow($cCashflow);
			\preaccounting\SuggestionLib::deleteByCashflow($cCashflow);
			\proof\CashflowLib::deleteByCashflow($cCashflow);

			Cashflow::model()->whereImport($e)->delete();

			if($hash !== NULL) {
				new \media\BankStatementLib()->deleteByHash($hash);
			}

		Import::model()->commit();

		\media\BankStatementLib::deleteFiles();

	}

	/**
	 * Le résultat d'un relevé importé ne garde que sa forme (`\structure\DemoLib::getJsonShape()`) : chaque
	 * liste que l'écran compte garde son nombre d'éléments, sans le libellé, le montant, l'identifiant du
	 * mouvement ni les chiffres de l'IBAN lus au relevé. Restent les comptes, les dates et le rang d'un
	 * mouvement, qui rangent la liste, et le relevé qu'il cite, ligne de la démonstration.
	 */
	public static function anonymizeDemo(): void {

		foreach(Import::model()
			->select('id', 'result')
			->getCollection() as $eImport) {

			$eImport['result'] = \structure\DemoLib::getJsonShape($eImport['result'], ['unidentified', 'covered', 'count', 'apiOrder', 'import']);

			Import::model()
				->select('result')
				->update($eImport);

		}

	}

}
?>
