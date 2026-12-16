<?php
namespace financialYear;

Class ImportLib extends ImportCrud {

	// Écart maximal, en points, entre le rapport TVA / HT d'une écriture importée et un taux de TVA légal
	const VAT_RATE_TOLERANCE = 0.5;

	// Longueur en deçà de laquelle on ne cherche plus de parent à un compte du FEC dans le plan : à 3
	// chiffres on est encore sur un compte du PCG (531, 401, 601), à 2 on ne parle plus que d'une classe.
	// Rattacher d'office un compte à sa classe serait trop grossier pour être décidé sans l'utilisateur,
	// qui se voit alors demander la correspondance.
	const ACCOUNT_MATCH_MIN_LENGTH = 3;

	const TREAT = 'financialYear.fec-import';
	const ATTACH = 'financialYear.fec-attach';

	// Les statuts d'un import qui ne porte encore aucune écriture. IN_PROGRESS et FEEDBACK_TO_TREAT en sont :
	// chaque passage de statut de treatImport() est conditionné à celui d'avant, et son écriture relit WAITING
	// sous verrou, donc une annulation écrite pendant que la file les traite les arrête sans rien défaire.
	const CANCELLABLE = [Import::FEEDBACK_REQUESTED, Import::CREATED, Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT];

	// Les statuts d'un import lancé qui n'est pas encore écrit : la page montre son avancement (getProgress())
	const PROGRESS = [Import::CREATED, Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT];

	// Les phases de l'avancement, dans l'ordre où l'import les traverse (getPhase())
	const PHASE_WAITING = 'waiting';
	const PHASE_READING = 'reading';
	const PHASE_WRITING = 'writing';
	const PHASE_DONE = 'done';

	// Les phases d'un import que la file fait encore avancer : la page le sonde
	const PHASES_PROGRESSING = [self::PHASE_WAITING, self::PHASE_READING, self::PHASE_WRITING];

	// Hors de la suite : un traitement arrêté, et un import qui attend une confirmation de l'utilisateur
	const PHASE_STOPPED = 'stopped';
	const PHASE_CONFIRMATION = 'confirmation';

	// Un import ouvert cache le formulaire de dépôt : sans geste de l'utilisateur pendant ce délai, il est annulé
	const ABANDON_DAYS = 10;

	const DONE_DAYS = 7;

	/**
	 * Les colonnes du fichier qu'une écriture peut ne pas garder, comptées dans `rules['ecarts']` par treatImport() :
	 * la lettre hors engagement ouvert, le compte auxiliaire sans compte de tiers composé (extractThirdParties()),
	 * le montant en devise et le mode de règlement, que l'écriture ne porte pas (extractPaymentMode()).
	 */
	const LEFT_OUT = ['lettres', 'auxiliaires', 'devises', 'reglements'];

	const PROBLEMS_LIMIT = 10;

	public static function getPropertiesCreate(?string $origin = NULL): array {

		return [];

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return ['financialYearStatus', 'openingAction'];

	}

	/**
	 * L'annulation s'écrit depuis les statuts d'un import sans écriture (CANCELLABLE), le retrait d'un import
	 * terminé (WITHDRAWN) depuis DONE seulement, par withdraw().
	 */
	public static function update(Import $e, array $properties): void {

		Import::model()->beginTransaction();

		// L'exercice se verrouille avant l'import, dans l'ordre de treatImport() : l'annulation écrit aussi
		// l'exercice (updateFinancialYearStatusOnCancel()), et deux verrous pris dans l'ordre inverse
		// l'un de l'autre se croiseraient en interblocage.
		if(in_array('status', $properties)) {

			$eFinancialYear = Import::model()->select('financialYear')->whereId($e['id'])->get()['financialYear'];

			if($eFinancialYear->notEmpty()) {
				FinancialYear::model()
					->whereId($eFinancialYear)
					->getForUpdate();
			}

		}

		// Le statut se relit sous verrou : la file qui écrit l'import tient ce verrou de sa dernière lecture
		// du statut jusqu'à DONE (treatImport()), et une annulation acceptée juste avant doit y trouver DONE.
		$statusBefore = in_array('status', $properties) ? Import::model()->select('status')->whereId($e['id'])->option('for-update')->get()['status'] : NULL;

		// Un import se retire terminé et seulement terminé : ses lignes partent avant, dans withdraw()
		if(
			$statusBefore !== NULL and (
				($e['status'] === Import::CANCELLED and in_array($statusBefore, self::CANCELLABLE) === FALSE) or
				($e['status'] === Import::WITHDRAWN and $statusBefore !== Import::DONE)
			)
		) {
			Import::model()->commit();
			Import::fail('status.notCancellable');
			return;
		}

		parent::update($e, $properties);

		if(
			$statusBefore !== NULL and
			$statusBefore !== Import::DONE
		) {
			self::updateFinancialYearStatusOnCancel($e);
		}

		Import::model()->commit();

	}

	/**
	 * L'exercice a-t-il été importé de bout en bout ?
	 *
	 * Le statut « terminé » d'un import ne dit que la réussite du traitement. La couverture se lit
	 * sur les dates du fichier, et il en faut un qui aille du premier au dernier jour — les
	 * opérations de clôture d'un cabinet étant datées du dernier jour, un fichier complet s'y rend.
	 * Plusieurs imports peuvent se succéder sur un même exercice, il suffit que l'un couvre tout.
	 */
	public static function isFullyImported(FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		return Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->whereStartDate('<=', $eFinancialYear['startDate'])
			->whereEndDate('>=', $eFinancialYear['endDate'])
			->exists();

	}

	/**
	 * L'exercice porte-t-il des écritures reprises d'un fichier FEC ? Seul l'import écrit la lettre de ses groupes
	 * (`JournalSetting::HASH_LETTER_FEC_IMPORT`, treatImport()), et le tirage d'un hash ne la pose jamais seul : tout
	 * groupe du produit reçoit la lettre de ce qui l'écrit (`OperationLib::generateHash()`). Les à-nouveaux ne comptent
	 * pas : ceux d'un fichier disent ce que l'exercice d'avant a laissé, pas la tenue de celui-ci.
	 */
	public static function hasImportedOperations(FinancialYear $eFinancialYear): bool {

		return \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
			->exists();

	}

	public static function getAll(): \Collection {

		return Import::model()
			->select(Import::getSelection())
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	public static function getLastDone(): \Collection {

		$lastCreatedAt = Import::model()->getValue(new \Sql('MAX(createdAt)'));

		if($lastCreatedAt === NULL) {
			return new \Collection();
		}

		$select = Import::getSelection();
		$select['financialYear'] = ['startDate', 'endDate', 'status', 'hasOpeningBalance'];

		$cImport = Import::model()
			->select($select)
			->whereStatus(Import::DONE)
			// Un import traité dans la seconde de son dépôt porte le même horodatage
			->whereUpdatedAt('>=', $lastCreatedAt)
			->whereUpdatedAt('>=', new \Sql('NOW() - INTERVAL '.self::DONE_DAYS.' DAY'))
			->sort(['startDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cFinancialYear = new \Collection();
		$journals = [];
		$numbers = [];

		foreach($cImport as $eImport) {

			// Le lot écrit ses changements de numéro sur chacun de ses imports : une banque s'y compte une fois
			foreach($eImport['rules']['numeros'] ?? [] as $number) {
				$numbers[$number['bankAccount']] = $number;
			}

			$eFinancialYear = $eImport['financialYear'];
			$id = $eFinancialYear['id'];

			if($cFinancialYear->offsetExists($id) === FALSE) {
				$eFinancialYear->add(['files' => 0, 'linesWritten' => 0, 'doneAt' => $eImport['updatedAt'], 'attached' => NULL, 'leftOut' => array_fill_keys(self::LEFT_OUT, 0), 'numbers' => []]);
				$cFinancialYear[$id] = $eFinancialYear;
				$journals[$id] = [];
			}

			$eImport['lines'] = self::countLines($eImport['content']);
			$eImport['opening'] = self::countOpening($eImport['content'], self::extractDelimiter($eImport['content']), $cFinancialYear[$id]['startDate']);

			$cFinancialYear[$id]['files'] = $cFinancialYear[$id]['files'] + 1;
			$cFinancialYear[$id]['linesWritten'] = $cFinancialYear[$id]['linesWritten'] + self::countLinesWritten($eImport);
			$cFinancialYear[$id]['doneAt'] = max($cFinancialYear[$id]['doneAt'], $eImport['updatedAt']);

			// Le rapprochement écrit ses comptes sur l'import que sa tâche a servi : les rapprochées s'additionnent
			// d'un import à l'autre. NULL tant qu'aucun n'a tourné.
			$rapprochement = $eImport['rules']['rapprochement'] ?? [];

			if(array_key_exists('rapprochees', $rapprochement)) {
				$cFinancialYear[$id]['attached'] = ($cFinancialYear[$id]['attached'] ?? 0) + $rapprochement['rapprochees'];
			}

			// Un import traité avant ces comptes n'en porte aucun
			$leftOut = $cFinancialYear[$id]['leftOut'];

			foreach(self::LEFT_OUT as $key) {
				$leftOut[$key] += $eImport['rules']['ecarts'][$key] ?? 0;
			}

			$cFinancialYear[$id]['leftOut'] = $leftOut;

			foreach($eImport['rules']['journaux'] as $code => $rule) {
				$journals[$id][self::getRuleKey((string)$code, $rule['label'])] = TRUE;
			}

		}

		foreach($journals as $id => $keys) {
			$cFinancialYear[$id]['journals'] = count($keys);
		}

		// Le changement de numéro vaut pour le lot, il se dit une fois, sur l'exercice le plus récent
		if($numbers !== []) {

			foreach($numbers as $id => $number) {
				$numbers[$id]['eBankAccount'] = \bank\BankAccountLib::getById($id);
			}

			$cFinancialYear->last()['numbers'] = array_values($numbers);

		}

		return $cFinancialYear;

	}

	/**
	 * Ce que la page « Finir la reprise » montre d'un exercice importé, deck par deck : les contrôles du fichier,
	 * le rapprochement bancaire, l'exercice suivant (d'un exercice clos seulement), les immobilisations, les tiers,
	 * les journaux et les comptes. L'exercice vient de l'élément de la page, jamais d'un millésime de la requête.
	 *
	 * @return array{eImport: Import, withdrawal: array, sections: array, bank: array, eFinancialYearNext: FinancialYear, assets: array, thirdParties: array, journals: int, accounts: int}
	 */
	public static function getFinish(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$cImport = Import::model()
			->select(Import::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->sort(['id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		if($cImport->empty()) {
			return [];
		}

		$journals = [];
		$accounts = [];
		$attached = 0;

		foreach($cImport as $eImport) {

			foreach($eImport['rules']['journaux'] as $code => $rule) {
				$journals[self::getRuleKey((string)$code, $rule['label'])] = TRUE;
			}

			foreach($eImport['rules']['comptes'] as $number => $rule) {
				$accounts[(string)$number] = TRUE;
			}

			// Absent tant que la tâche n'a pas servi cet import
			$attached += $eImport['rules']['rapprochement']['rapprochees'] ?? 0;

		}

		// Le geste n'est offert qu'à qui gère la comptabilité : pour les autres, rien à lire. Il retire le dernier
		// import terminé, et dit combien d'autres restent à l'exercice.
		$withdrawal = $eStructure->canManageAccounting() ? self::getWithdrawal($cImport->first(), $eFinancialYear) : [];

		if($withdrawal !== []) {
			$withdrawal['importsOther'] = $cImport->count() - 1;
		}

		return [
			'eImport' => $cImport->first(),
			'withdrawal' => $withdrawal,
			'sections' => FecVerifyLib::verifyFinancialYear($eStructure, $eFinancialYear),
			'bank' => self::getFinishBank($eStructure, $eFinancialYear, $attached),
			'eFinancialYearNext' => $eFinancialYear->isClosed() ? FinancialYearLib::getNextFinancialYear($eFinancialYear) : new FinancialYear(),
			'assets' => self::getFinishAssets($eFinancialYear),
			'thirdParties' => self::getFinishThirdParties($eFinancialYear),
			'journals' => count($journals),
			'accounts' => count($accounts),
		];

	}

	/**
	 * Les couples que le rapprochement écrirait (match(), comme la tâche), ceux qu'il laisse à égalité, et les
	 * opérations bancaires de la période qui n'ont pas d'écriture dans le fichier. Tant qu'une tâche ATTACH
	 * attend ou tourne, le rapprochement est en cours et le geste ne se repropose pas.
	 */
	private static function getFinishBank(\structure\Structure $eStructure, FinancialYear $eFinancialYear, int $attached): array {

		$running = self::isAttachRunning($eStructure, $eFinancialYear, [\queue\Task::PENDING, \queue\Task::RUNNING]);

		$matching = \bank\FecAttachLib::match($eFinancialYear);

		// Les opérations à égalité se désignent par leurs identifiants : la page y mène, parmi les opérations bancaires
		$ties = array_keys(array_filter($matching['matched'], fn(array $match) => $match['tie']));

		return [
			'running' => $running,
			'attached' => $attached,
			'matched' => count($matching['matched']) - count($ties),
			'ties' => $ties,
			'unmatched' => count($matching['unmatched']),
		];

	}

	/**
	 * Les opérations bancaires que le rapprochement laisse à égalité, chacune avec les écritures entre lesquelles
	 * choisir (match(), comme la tâche), pour le panneau de la page « Finir la reprise ». Chaque écriture porte les
	 * comptes des autres lignes de sa pièce, avec leur libellé : deux écritures de même montant ne diffèrent souvent
	 * que par leur contrepartie. L'import est le dernier terminé de l'exercice, celui que le geste désigne.
	 */
	public static function getTies(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$eImport = Import::model()
			->select(['id'])
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->sort(['id' => SORT_DESC])
			->get();

		if($eImport->empty()) {
			return [];
		}

		$matching = \bank\FecAttachLib::match($eFinancialYear);

		$ties = array_values(array_filter($matching['matched'], fn(array $match) => $match['tie']));

		$cCashflow = new \Collection();
		$cOperationChoice = new \Collection();
		$accounts = [];

		foreach($ties as $tie) {

			$cCashflow[$tie['eCashflow']['id']] = $tie['eCashflow'];

			foreach($tie['choices'] as $eOperation) {
				$cOperationChoice[$eOperation['id']] = $eOperation;
				$accounts[$eOperation['hash']] = [];
			}

		}

		\bank\MemoLib::attach($eStructure, $cCashflow);

		// Les pièces des écritures possibles, lues une fois chacune

		if($cOperationChoice->notEmpty()) {

			$cOperationCounterpart = \journal\Operation::model()
				->select(['hash', 'accountLabel'])
				->whereHash('IN', $cOperationChoice->getColumn('hash'))
				->whereId('NOT IN', $cOperationChoice->getIds())
				->sort(['id' => SORT_ASC])
				->getCollection();

			foreach($cOperationCounterpart as $eOperationCounterpart) {
				$accounts[$eOperationCounterpart['hash']][$eOperationCounterpart['accountLabel']] = TRUE;
			}

		}

		$labels = \account\AccountLib::getLabels($eStructure, $eFinancialYear);

		foreach($cOperationChoice as $eOperation) {

			$eOperation['counterparts'] = array_map(fn($accountLabel) => [
				'account' => (string)$accountLabel,
				'label' => \account\AccountLib::findLabel($labels, (string)$accountLabel),
			], array_keys($accounts[$eOperation['hash']]));

		}

		return [
			'eImport' => $eImport,
			'running' => self::isAttachRunning($eStructure, $eFinancialYear, [\queue\Task::PENDING, \queue\Task::RUNNING]),
			'ties' => array_map(fn(array $tie) => [
				'eCashflow' => $tie['eCashflow'],
				'choices' => self::sortTieChoices($tie['choices']),
			], $ties),
		];

	}

	/**
	 * Les écritures possibles d'une opération dans l'ordre où l'écran les lit, par date puis par pièce : match() les
	 * rend l'écart le plus faible d'abord, et à écart égal dans un ordre qu'aucune donnée ne fixe.
	 *
	 * @param list<\journal\Operation> $choices
	 * @return list<\journal\Operation>
	 */
	private static function sortTieChoices(array $choices): array {

		usort($choices, fn(\journal\Operation $eOperationA, \journal\Operation $eOperationB) => [$eOperationA['date'], $eOperationA['document'], $eOperationA['id']] <=> [$eOperationB['date'], $eOperationB['document'], $eOperationB['id']]);

		return $choices;

	}

	/**
	 * Une tâche ATTACH de l'exercice dans l'un des statuts donnés.
	 */
	private static function isAttachRunning(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $statuses = [\queue\Task::RUNNING]): bool {

		$cTask = \queue\TaskLib::getByElements($eStructure['id'], self::ATTACH, [$eFinancialYear['id']]);

		return (
			$cTask->offsetExists($eFinancialYear['id']) and
			in_array($cTask[$eFinancialYear['id']]['status'], $statuses, TRUE)
		);

	}

	/**
	 * Les comptes d'immobilisations (classes 20 à 27) que l'exercice porte, face aux fiches du registre en service
	 * ou acquises au plus tard à la clôture de l'exercice : une fiche d'un exercice suivant n'en couvre aucun compte.
	 */
	private static function getFinishAssets(FinancialYear $eFinancialYear): array {

		$accounts = \journal\Operation::model()
			->select(['accountLabel'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', '2%')
			->group('accountLabel')
			->getColumn('accountLabel');

		$accounts = array_filter($accounts, fn(string $accountLabel) => in_array(mb_substr($accountLabel, 1, 1), ['0', '1', '2', '3', '4', '5', '6', '7'], TRUE));

		return [
			'accounts' => count($accounts),
			'assets' => \asset\Asset::model()
				->whereIsGrant(FALSE)
				->where('IFNULL(startDate, acquisitionDate) <= '.\asset\Asset::model()->format($eFinancialYear['endDate']))
				->count(),
		];

	}

	/**
	 * Les tiers que les lignes de l'exercice portent, et le nombre de ces lignes. L'exercice et non les imports :
	 * une ligne importée avant la colonne import ne porte pas son import (journal.yml).
	 */
	private static function getFinishThirdParties(FinancialYear $eFinancialYear): array {

		$eOperation = \journal\Operation::model()
			->select([
				'thirdParties' => new \Sql('COUNT(DISTINCT thirdParty)', 'int'),
				'lines' => new \Sql('COUNT(*)', 'int'),
			])
			->whereFinancialYear($eFinancialYear)
			->where('thirdParty IS NOT NULL')
			->get();

		return [
			'thirdParties' => $eOperation['thirdParties'],
			'lines' => $eOperation['lines'],
		];

	}

	/**
	 * Relance le rapprochement bancaire d'un import terminé, depuis la page « Finir la reprise » : une opération
	 * arrivée après l'étape Banque, caisse, ou un second import de l'exercice que la tâche n'a pas vu. L'import
	 * et son exercice se relisent en base sous verrou, dans l'ordre de treatImport() (exercice, puis import) :
	 * l'exercice que porte l'élément de la page est celui de la structure, pas celui de l'import. La tâche se
	 * pousse dans la même transaction que la demande, pour qu'un import retiré entre-temps ne la laisse pas.
	 */
	public static function requestAttach(\structure\Structure $eStructure, Import $e): void {

		Import::model()->beginTransaction();

			$eFinancialYear = Import::model()->select('financialYear')->whereId($e)->get()['financialYear'];

			if($eFinancialYear->notEmpty()) {
				$eFinancialYear = FinancialYear::model()
					->select(['id', 'accountingMode'])
					->whereId($eFinancialYear)
					->getForUpdate();
			}

			$eImportLocked = Import::model()
				->select(['rules'])
				->whereId($e)
				->whereStatus(Import::DONE)
				->option('for-update')
				->get();

			if(
				$eFinancialYear->empty() or
				$eFinancialYear->isCashReceipts() or
				$eImportLocked->empty()
			) {
				Import::model()->commit();
				Import::fail('attach.notDone');
				return;
			}

			// Une tâche qui tourne n'est pas remise en file (TaskLib::upsert()) et a peut-être déjà apparié : la
			// demande attend qu'elle ait rendu, l'écran retirant le geste pendant ce temps
			if(self::isAttachRunning($eStructure, $eFinancialYear)) {
				Import::model()->commit();
				Import::fail('attach.running');
				return;
			}

			$rules = $eImportLocked['rules'];
			$rules['rapprochement']['demande'] = TRUE;

			// Dans la transaction ouverte ici, comme attachByTask() : update() en ouvrirait une seconde et relirait le statut
			Import::model()->update($e, ['rules' => $rules]);

			\queue\QueueLib::push($eStructure['id'], self::ATTACH, $eFinancialYear['id'], ['import' => $e['id']]);

		Import::model()->commit();

	}

	/**
	 * Rapproche une opération bancaire laissée à égalité de l'écriture que la structure a choisie, depuis la page
	 * « Finir la reprise ». Les gardes de requestAttach(), dans le même ordre de verrous, puis match() rejoué dans
	 * la transaction : le couple n'est écrit que s'il est l'un des choix que match() rend pour cette opération, et
	 * à partir des éléments que match() a lus, jamais de ceux de la requête. Une tâche de rapprochement qui
	 * tourne a pu prendre la ligne : la demande attend qu'elle ait rendu.
	 *
	 * Le choix peut départager une opération voisine, à égalité avant lui, que match() rejoué après lui rend alors
	 * sûre : elle est rapprochée dans le même geste du couple que match() retient, sans quoi elle quitterait le
	 * panneau sans l'être (décidé le 2026-11-30). Sûre veut dire que tout appariement au moins aussi bon contient
	 * ce couple, et non qu'il ne lui reste qu'une écriture : elle peut en garder d'autres, qu'un appariement moins
	 * bon lui donnerait. Seules sont rapprochées les opérations à égalité avant le choix et sûres après : un couple
	 * déjà sûr avant reste à la tâche.
	 *
	 * @return \Collection les opérations rapprochées, celle du choix d'abord ; vide sur un refus
	 */
	public static function attachTie(\structure\Structure $eStructure, Import $e, int $cashflowId, int $operationId): \Collection {

		$cCashflowAttached = new \Collection();

		// Lu avant la transaction : sa première lecture simple fige l'instantané que match() relit, qui doit donc venir
		// après le verrou de l'exercice, sans quoi une ligne liée par une demande concurrente y paraîtrait encore libre
		$eFinancialYear = Import::model()->select('financialYear')->whereId($e)->get()['financialYear'];

		Import::model()->beginTransaction();

			if($eFinancialYear->notEmpty()) {
				$eFinancialYear = FinancialYear::model()
					->select(FinancialYear::getSelection())
					->whereId($eFinancialYear)
					->getForUpdate();
			}

			$eImportLocked = Import::model()
				->select(['rules'])
				->whereId($e)
				->whereStatus(Import::DONE)
				->option('for-update')
				->get();

			if(
				$eFinancialYear->empty() or
				$eFinancialYear->isCashReceipts() or
				$eImportLocked->empty()
			) {
				Import::model()->commit();
				Import::fail('attachTie.notDone');
				return $cCashflowAttached;
			}

			if(self::isAttachRunning($eStructure, $eFinancialYear)) {
				Import::model()->commit();
				Import::fail('attach.running');
				return $cCashflowAttached;
			}

			$matching = \bank\FecAttachLib::match($eFinancialYear);

			// L'opération et la ligne postées ne servent qu'à désigner un choix de match(), et un couple sûr n'en a aucun
			$eOperationChosen = new \journal\Operation(['id' => $operationId]);
			$eOperationChoice = new \journal\Operation();

			if(array_key_exists($cashflowId, $matching['matched'])) {

				$match = $matching['matched'][$cashflowId];

				foreach($match['choices'] as $eOperation) {
					if($eOperation->is($eOperationChosen)) {
						$eOperationChoice = $eOperation;
					}
				}

			}

			if($eOperationChoice->empty()) {
				Import::model()->commit();
				Import::fail('attachTie.choice');
				return $cCashflowAttached;
			}

			$attached = \bank\FecAttachLib::attach([
				'matched' => [[
					'eCashflow' => $match['eCashflow'],
					'eOperation' => $eOperationChoice,
				]],
			]);

			if($attached === 0) {
				Import::model()->commit();
				Import::fail('attachTie.choice');
				return $cCashflowAttached;
			}

			$cCashflowAttached[$match['eCashflow']['id']] = $match['eCashflow'];

			// Relu dans la transaction, qui voit le lien qu'elle vient d'écrire
			$matchingAfter = \bank\FecAttachLib::match($eFinancialYear);

			$matchedNeighbour = array_filter(
				$matchingAfter['matched'],
				fn(array $matchAfter, int $cashflowNeighbourId) => (
					$matchAfter['tie'] === FALSE and
					array_key_exists($cashflowNeighbourId, $matching['matched']) and
					$matching['matched'][$cashflowNeighbourId]['tie']
				),
				ARRAY_FILTER_USE_BOTH
			);

			// Un couple par appel, pour ne nommer que les opérations écrites : attach() saute une ligne retirée entre-temps
			foreach($matchedNeighbour as $matchNeighbour) {

				if(\bank\FecAttachLib::attach(['matched' => [$matchNeighbour]]) === 1) {
					$attached++;
					$cCashflowAttached[$matchNeighbour['eCashflow']['id']] = $matchNeighbour['eCashflow'];
				}

			}

			$rules = $eImportLocked['rules'];
			$rules['rapprochement']['rapprochees'] = ($rules['rapprochement']['rapprochees'] ?? 0) + $attached;

			// Dans la transaction ouverte ici, comme requestAttach()
			Import::model()->update($e, ['rules' => $rules]);

		Import::model()->commit();

		return $cCashflowAttached;

	}

	/**
	 * Les lignes qu'un import a écrites, par leur colonne `import` : aucune pour un import écrit avant elle, que
	 * seul le script de reprise retire (`RepriseLib::withdraw()`).
	 */
	public static function getOperations(Import $e): \Collection {

		return \journal\Operation::model()
			->select(['id', 'hash'])
			->whereImport($e)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Ce que la page « Finir la reprise » dit du retrait d'un import terminé : rien sur un exercice clôturé ou au
	 * livre des recettes, ni pour un import sans ligne à son id ; sinon le nombre de lignes et d'opérations
	 * bancaires qu'il défait, et ce qui le refuse. Ne fait que lire : la page est un GET.
	 *
	 * @return array{operations: int, cashflows: int, refusals: array<string, int>}|array{}
	 */
	public static function getWithdrawal(Import $e, FinancialYear $eFinancialYear): array {

		if(self::isWithdrawClosed($eFinancialYear)) {
			return [];
		}

		$cOperation = self::getOperations($e);

		if($cOperation->empty()) {
			return [];
		}

		$cCashflow = self::getWithdrawCashflows($cOperation);

		return [
			'operations' => $cOperation->count(),
			'cashflows' => $cCashflow->count(),
			'refusals' => self::getWithdrawRefusals($e, $eFinancialYear, FinancialYearLib::getNextFinancialYear($eFinancialYear), $cOperation, $cCashflow),
		];

	}

	/**
	 * Ce qui ferme le retrait d'un import, chaque raison avec son nombre (décidé le 2026-11-29) :
	 * - closed : l'exercice n'accepte plus d'écriture, ou a été clôturé dans OTF puis rouvert (`closeDate` reste), ou
	 *   se tient au livre des recettes, qui n'a pas de retrait ;
	 * - nextOpening : l'exercice suivant a ses à-nouveaux, qui partent du bilan de celui-ci (art. 112-2 du PCG) ;
	 * - numberedAfter : une écriture hors de l'import, celles d'un autre import comprises, porte un numéro au-delà du
	 *   plus petit de l'import. Le retrait laisserait un trou dans la suite des numéros de l'exercice, que le FEC
	 *   exporte (LPF, art. A47 A-1 ; BOI-CF-IOR-60-40-20 § 40) ;
	 * - numberedSince : OTF a numéroté une ligne de l'import arrivée sans numéro, et le retrait supprimerait un
	 *   enregistrement que OTF a validé (PCG, art. 1031-3). Seuls deux chemins écrivent une date dans `validatedAt` :
	 *   l'import, qui y recopie la ValidDate du fichier, une date donc à minuit (`FecLib::toDate()`), et la
	 *   numérotation de OTF, qui y écrit l'heure où elle numérote (`OperationLib::numberHashes()`), toujours après la
	 *   création de l'import. Une ligne numérotée validée à la création de l'import ou après compte donc, y compris
	 *   une ValidDate du fichier postérieure à son dépôt, que rien ne distingue d'une numérotation de OTF à minuit :
	 *   le doute ferme le retrait. Ni le fichier ni la trace du verrouillage ne lèvent ce doute, aucun des deux ne
	 *   désignant les lignes numérotées ;
	 * - openingReplaced : l'import a remplacé les à-nouveaux de l'exercice, que le retrait ne rendrait pas ;
	 * - asset, deferral, linked, vatDeclaration, proof : une ligne de l'import porte une fiche, une charge ou un
	 *   produit constaté d'avance, une écriture liée hors de l'import, une déclaration de TVA, un justificatif. Un envoi
	 *   de la déclaration la lui rattache dès son départ, et seul son rejet la libère
	 *   (`\vat\DeclarationLib::attachOperations()`) : la déclaration peut être déposée ou seulement envoyée ;
	 * - groupShared : un groupe de l'import porte une ligne écrite depuis, contrepartie de banque comprise ;
	 * - cashflowShared : une opération bancaire est rapprochée d'une ligne de l'import et d'une autre ;
	 * - lettering : une lettre relie une ligne de l'import à une ligne qui n'en est pas ; une lettre interne part
	 *   avec ses lignes ;
	 * - taxReturn : la liasse de l'exercice est déposée ;
	 * - fecExported : un FEC de l'exercice est sorti de OTF, comme pour la remise à zéro (décidé le 2026-12-01,
	 *   `\company\ResetLib::fillRefusals()`). Le fichier exporté a pu servir de livre qui fait foi, et le retrait
	 *   l'écarterait de la comptabilité. Le fichier à plat de la page (`fec:download`, zones séparées par « | ») et
	 *   celui de l'API (`GET financialYear/{id}/fec`) laissent chacun leur trace au journal de sécurité. L'export CSV
	 *   (`fec:downloadCsv`) n'en laisse pas et ne ferme donc pas le retrait : il sépare ses zones par une virgule
	 *   (`CsvAction`), n'a pas la forme du fichier que l'administration reçoit (LPF A47 A-1, VI) et sert de vue de
	 *   tableur (décidé le 2026-12-01). La trace est relue sous verrou par withdraw() (`$lock`) : une
	 *   lecture verrouillante voit la dernière trace validée, et une génération qui s'achève pendant le retrait attend
	 *   sa fin pour laisser la sienne. La génération lit ses lignes hors de toute transaction et n'écrit sa trace
	 *   qu'après : une génération qui a lu ses lignes avant le retrait et laisse sa trace après lui exporte les lignes
	 *   retirées sans que le retrait la refuse, fenêtre que la remise à zéro laisse ouverte de la même façon ;
	 * - archived : une archive de l'exercice est gardée dans OTF, quels que soient ses documents (décidé le
	 *   2026-12-01). Le contenu d'un document est figé à sa création (`ArchiveDocumentLib::create()`), et même le plan
	 *   comptable porte les numéros de tiers que les écritures mouvementent : après le retrait, l'archive garderait ce
	 *   que le journal n'a plus. La garde compte les archives et non leurs documents, une archive dont aucun document
	 *   n'est accepté par l'exercice étant gardée sans document. Aucune page ne supprime une archive seule : la remise à
	 *   zéro vide les archives avec les imports, et `mergeFinancialYears` est un script ponctuel. withdraw() relit les
	 *   archives après le verrou de l'exercice, que `ArchiveLib::create()` prend avant d'écrire l'archive : une archive
	 *   commencée avant le retrait le fait attendre sa validation, puis le ferme, et une archive commencée après attend
	 *   la fin du retrait, puis ne lit plus les lignes retirées ;
	 * - accounted : une vente, une facture, un règlement, un portefeuille, une ligne de caisse, un rapprochement ou
	 *   une facture électronique désigne un groupe de l'import.
	 *
	 * @param \Collection $cOperation lignes de l'import, avec leur hash
	 * @param \Collection $cCashflow opérations bancaires rapprochées de ces lignes (getWithdrawCashflows())
	 * @param bool $lock lu dans la transaction du retrait, après le verrou de l'exercice
	 * @return array<string, int>
	 */
	public static function getWithdrawRefusals(Import $e, FinancialYear $eFinancialYear, FinancialYear $eFinancialYearNext, \Collection $cOperation, \Collection $cCashflow, bool $lock = FALSE, bool $closedByImport = FALSE): array {

		// Un exercice qu'un import a déposé clos, sans clôture par OTF, ne ferme que la suppression de l'exercice
		// (RepriseLib::delete(), `$closedByImport`) : ses autres raisons se lisent comme sur un exercice ouvert
		if(self::isWithdrawClosed($eFinancialYear) and ($closedByImport === FALSE or $eFinancialYear->isCashReceipts())) {
			return ['closed' => 1];
		}

		$ids = $cOperation->getIds();
		$hashes = array_values(array_unique($cOperation->getColumn('hash')));

		$cOperationRead = \journal\Operation::model()
			->select(['id', 'hash', 'lettering', 'vatDeclaration', 'number', 'validatedAt'])
			->whereId('IN', $ids)
			->getCollection();

		$letterings = array_values(array_unique(array_filter($cOperationRead->getColumn('lettering'), fn(?string $lettering) => $lettering !== NULL)));

		$eImportRead = Import::model()
			->select(['openingAction', 'createdAt'])
			->whereId($e)
			->get();

		$numbers = array_filter($cOperationRead->getColumn('number'), fn(?int $number) => $number !== NULL);

		$eStructure = \structure\Structure::getConnected();

		$mLog = $lock ? \securing\Log::model()->option('for-update') : \securing\Log::model();
		$mArchive = $lock ? Archive::model()->option('for-update') : Archive::model();

		$refusals = [
			'nextOpening' => $eFinancialYearNext->notEmpty() ? (int)(FinancialYearLib::hasOpeningOperations($eFinancialYearNext) or \journal\OperationLib::countOpeningCalculated($eFinancialYearNext) > 0) : 0,
			'openingReplaced' => (int)($eImportRead['openingAction'] === Import::REPLACE),
			'numberedAfter' => ($numbers === []) ? 0 : \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereNumber('>', min($numbers))
				->whereId('NOT IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT hash)', 'int')),
			'numberedSince' => count(array_unique($cOperationRead
				->find(fn(\journal\Operation $eOperation) => ($eOperation['number'] !== NULL and $eOperation['validatedAt'] !== NULL and $eOperation['validatedAt'] >= $eImportRead['createdAt']))
				->getColumn('hash'))),
			'asset' => \journal\OperationAsset::model()
				->whereOperation('IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT operation)', 'int')),
			'deferral' => \journal\Deferral::model()
				->whereOperation('IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT operation)', 'int')),
			'groupShared' => \journal\Operation::model()
				->whereHash('IN', $hashes)
				->whereId('NOT IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT hash)', 'int')),
			'cashflowShared' => $cCashflow->empty() ? 0 : \journal\OperationCashflow::model()
				->whereCashflow('IN', $cCashflow)
				->whereOperation('NOT IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT cashflow)', 'int')),
			'lettering' => ($letterings === []) ? 0 : \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereLettering('IN', $letterings)
				->whereId('NOT IN', $ids)
				->getValue(new \Sql('COUNT(DISTINCT lettering)', 'int')),
			'linked' => \journal\Operation::model()
				->whereOperation('IN', $ids)
				->whereId('NOT IN', $ids)
				->count(),
			'vatDeclaration' => $cOperationRead->find(fn(\journal\Operation $eOperation) => $eOperation['vatDeclaration']->notEmpty())->count(),
			'taxReturn' => (int)\taxReturn\DepositLib::getCurrent($eFinancialYear)->notEmpty(),
			'fecExported' => (int)$mLog
				->whereEvent(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION)
				->where('JSON_EXTRACT(data, "$.financialYear.id") = '.(int)$eFinancialYear['id'])
				->exists(),
			'archived' => $mArchive
				->whereFinancialYear($eFinancialYear)
				->count(),
			'proof' => \proof\Operation::model()
				->whereHash('IN', $hashes)
				->getValue(new \Sql('COUNT(DISTINCT hash)', 'int')),
			// Base de la structure, puis base commune bornée par la structure, sans jointure de l'une à l'autre
			'accounted' => (
				\cash\Cash::model()->whereAccountingHash('IN', $hashes)->count() +
				\bank\Reconciliation::model()->whereAccountingHash('IN', $hashes)->count() +
				\invoicing\Invoicing::model()->whereAccountingHash('IN', $hashes)->count() +
				\payment\Payment::model()->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->count() +
				\payment\Wallet::model()->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->count() +
				\selling\Invoice::model()->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->count() +
				\selling\Sale::model()->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->count()
			),
		];

		return array_filter($refusals, fn(int $count) => $count > 0);

	}

	/**
	 * Les raisons qui restent quand l'appelant lève `numberedSince` (withdraw(), `$numberedLifted`).
	 */
	public static function getWithdrawRefusalsLifted(array $refusals, array $numberedLifted): array {
		return ($numberedLifted === []) ? $refusals : array_diff_key($refusals, ['numberedSince' => TRUE]);
	}

	/**
	 * La raison `closed` de getWithdrawRefusals(), à part pour que la page la lise avant toute requête : sur un
	 * exercice clos ou au livre des recettes, elle ne montre rien du retrait. Le livre des recettes se lit sur
	 * l'exercice de l'import, et non sur celui que la page affiche.
	 */
	private static function isWithdrawClosed(FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear['status'] !== FinancialYear::OPEN or $eFinancialYear['closeDate'] !== NULL or $eFinancialYear->isCashReceipts());
	}

	/**
	 * Les opérations bancaires rapprochées d'une ligne de l'import.
	 */
	public static function getWithdrawCashflows(\Collection $cOperation): \Collection {

		if($cOperation->empty()) {
			return new \Collection();
		}

		$cashflowIds = \journal\OperationCashflow::model()
			->whereOperation('IN', $cOperation->getIds())
			->getColumn(new \Sql('DISTINCT cashflow', 'int'));

		return ($cashflowIds === []) ? new \Collection() : \bank\Cashflow::model()
			->select('id')
			->whereId('IN', $cashflowIds)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Retire un import terminé de son exercice ouvert, depuis la page « Finir la reprise » ou le script de reprise :
	 * ses lignes et leurs frais partent, les opérations bancaires qu'elles rapprochaient redeviennent à rapprocher,
	 * l'import passe retiré (WITHDRAWN), distinct d'un import abandonné avant sa fin (CANCELLED). L'exercice reste
	 * ouvert, vide de ces lignes (décidé le 29/11), et garde les tiers, les journaux et les comptes que l'import a
	 * créés.
	 *
	 * Les lignes se relisent sous verrou, par l'exercice, la lettre des groupes importés et la colonne `import`, ou
	 * la fenêtre de l'import pour une ligne écrite avant elle : la collection de l'appelant ne sert qu'à vérifier que
	 * ce qu'il a montré est ce qui part. Un écart, comme toute
	 * raison de getWithdrawRefusals() apparue depuis, rend `withdraw.refused` sans rien écrire.
	 *
	 * `$numberedLifted` lève la seule raison `numberedSince`, pour le script qui supprime un exercice ouvert dont
	 * toutes les écritures validées viennent d'un FEC importé (RepriseLib::delete()), jamais pour la page. Il
	 * porte ce que le journal du retrait garde des numéros et des dates de validation effacés.
	 *
	 * @param \Collection $cOperationShown les lignes que l'appelant a lues avant la transaction
	 * Le même script passe `$closedByImport` sur un exercice que l'import a déposé clos, sans clôture par OTF.
	 *
	 * @param array $numberedLifted la trace des écritures validées dans le fichier, vide hors de ce script
	 * @return int le nombre de lignes retirées, 0 sur un refus
	 */
	public static function withdraw(Import $e, \Collection $cOperationShown, array $numberedLifted = [], bool $closedByImport = FALSE): int {

		$fw = new \FailWatch();

		// Hors de build() : fec:doCancel ne reçoit que CANCELLED, et seul ce retrait écrit WITHDRAWN
		$e['status'] = Import::WITHDRAWN;

		// Lus avant la transaction : sa première lecture simple fige l'instantané, qui doit venir après les verrous
		$eFinancialYear = Import::model()->select('financialYear')->whereId($e)->get()['financialYear'];

		if($eFinancialYear->empty()) {
			Import::fail('withdraw.refused');
			return 0;
		}

		$eFinancialYear = FinancialYearLib::getById($eFinancialYear['id']);
		$eFinancialYearNext = FinancialYearLib::getNextFinancialYear($eFinancialYear);

		Import::model()->beginTransaction();

			// Par id croissant, comme lockOpenFinancialYears() : un exercice antérieur créé par une reprise porte un
			// id plus grand que le suivant, et l'ordre des dates croiserait celui de la clôture.
			// Le verrou du suivant sérialise un import qui y écrirait des à-nouveaux (writeImport() le prend). Une
			// ouverture par OTF n'a pas besoin de ce verrou : elle exige celui-ci clos (FinancialYear::acceptOpen(),
			// doOpen), et sa clôture le verrouille avant d'écrire (ClosingLib::closeFinancialYear()), donc attend la fin
			// du retrait.
			$cFinancialYearLocked = FinancialYear::model()
				->select(FinancialYear::getSelection())
				->whereId('IN', $eFinancialYearNext->empty() ? [$eFinancialYear['id']] : [$eFinancialYear['id'], $eFinancialYearNext['id']])
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

			$eImportLocked = Import::model()
				->select(['id', 'status', 'createdAt', 'updatedAt'])
				->whereId($e)
				->whereStatus(Import::DONE)
				->option('for-update')
				->get();

			// Une ligne écrite avant la colonne `import` (22/11) n'a que la fenêtre de son import, celle que lit le
			// script de reprise : aucune ligne d'un import plus récent n'y tombe, toutes portant leur import.
			$cOperation = $eImportLocked->empty() ? new \Collection() : \journal\Operation::model()
				->select(['id', 'hash'])
				->whereFinancialYear($eFinancialYear)
				->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT)
				->or(
					fn() => $this->whereImport($e),
					fn() => $this
						->whereImport(NULL)
						->whereCreatedAt('>=', $eImportLocked['createdAt'])
						->whereCreatedAt('<=', $eImportLocked['updatedAt']),
				)
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

			$idsShown = $cOperationShown->getIds();
			$idsLocked = $cOperation->getIds();

			sort($idsShown);
			sort($idsLocked);

			// Relue dans la transaction, comme les lignes, et non reprise de la page : une seule lecture, pour que la
			// liste que la garde `cashflowShared` juge soit celle que release() libère
			$cCashflow = self::getWithdrawCashflows($cOperation);

			if(
				$cFinancialYearLocked->offsetExists($eFinancialYear['id']) === FALSE or
				// Un exercice suivant créé depuis la lecture n'est pas verrouillé
				FinancialYearLib::getNextFinancialYear($eFinancialYear)->is($eFinancialYearNext) === FALSE or
				$eImportLocked->empty() or
				$cOperation->empty() or
				$idsShown !== $idsLocked or
				self::getWithdrawRefusalsLifted(self::getWithdrawRefusals($e, $cFinancialYearLocked[$eFinancialYear['id']], $eFinancialYearNext, $cOperation, $cCashflow, lock: TRUE, closedByImport: $closedByImport), $numberedLifted) !== []
			) {
				Import::model()->commit();
				Import::fail('withdraw.refused');
				return 0;
			}

			$eFinancialYear = $cFinancialYearLocked[$eFinancialYear['id']];

			// Un justificatif rattaché ferme le retrait : restent les propositions et les marques qui
			// désignent un groupe par son hash, qui partent ou se marquent supprimés comme pour tout groupe supprimé
			// (OperationLib::replaceAccountingHash()). Lus d'abord, pour ne passer que sur les groupes désignés.
			$hashes = array_values(array_unique($cOperation->getColumn('hash')));

			$hashesDesignated = array_unique(array_merge(
				\proof\Suggestion::model()->whereSource(\proof\Suggestion::OPERATION)->whereHash('IN', $hashes)->getColumn('hash'),
				\proof\OperationMissing::model()->whereHash('IN', $hashes)->getColumn('hash'),
			));

			foreach($hashesDesignated as $hash) {
				\proof\SuggestionLib::replaceHash($hash, NULL);
				\proof\OperationMissingLib::replaceHash($hash, NULL);
			}

			\journal\OperationLib::deleteImported($cOperation);

			// Après les lignes et leurs rapprochements : les propositions recalculées lisent le reste à rapprocher sur
			// les rapprochements qui restent (Cashflow::getReconciliationMissing())
			\bank\CashflowLib::release($cCashflow);

			self::update($e, ['status']);

			$fw->validate(onKo: fn() => Import::model()->rollBack());

			FinancialYearLib::recalculateHasOpeningBalance($eFinancialYear);

			DocumentLib::cleanBilanCache($eFinancialYear);

		Import::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT_WITHDRAW, [
			'import' => $e,
			'nOperation' => $cOperation->count(),
			'nCashflow' => $cCashflow->count(),
			'numberedLifted' => ($numberedLifted === []) ? NULL : $numberedLifted,
		]);

		FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		return $cOperation->count();

	}

	public static function deleteWithoutFinancialYear(): void {

		$cImport = Import::model()
			->select('id')
			->whereFinancialYear(NULL)
			->whereStatus(Import::FEEDBACK_REQUESTED)
			->getCollection();

		foreach($cImport as $eImport) {
			self::delete($eImport);
		}

	}

	public static function cancelAll(FinancialYear $eFinancialYear): void {

		Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus('IN', [Import::WAITING, Import::FEEDBACK_REQUESTED, Import::FEEDBACK_TO_TREAT, Import::CREATED, Import::IN_PROGRESS])
			->update(['status' => Import::CANCELLED]);

	}

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		return Import::model()
			->select(Import::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	public static function updateRuleValue(Import $eImport, array $input): void {

		switch($input['type']) {
			case 'comptes':
				if(empty($input['value']) or isset($eImport['rules'][$input['type']][$input['key']]) === FALSE) {
					return;
				}

				$key = \account\AccountLabelLib::pad(preg_replace('/[^0-9.]+/', '', $input['key']));
				if(\account\AccountLabelLib::isFromClass($key, $input['value']) === FALSE) {
					\Fail::log('Import::accountNotCorresponding');
					return;
				}

				$eImport['rules'][$input['type']][$input['key']]['account'] = $input['value'];
				break;

			case 'journaux':
				$eJournalCode = \journal\JournalCodeLib::ask((int)$input['value']);

				if($eJournalCode->empty()) {
					return;
				}

				$eImport['rules'][$input['type']][$input['key']]['journalCode'] = $eJournalCode->extracts(['id']);
				break;

			case 'paiements':
				$eMethod = \payment\MethodLib::getById($input['value']);

				if($eMethod->empty()) {
					return;
				}

				$eImport['rules'][$input['type']][$input['key']]['payment'] = $eMethod->extracts(['id']);

				break;
		}

		Import::model()->update($eImport, ['rules' => $eImport['rules']]);

	}

	/**
	 * Une règle se lit par count() : elle porte un élément tant qu'elle n'a pas été relue, et le
	 * tableau que le JSON en a tiré une fois relue en base.
	 */
	public static function isImportable(array $rules): bool {

		return (
			array_find($rules['journaux'], fn($journal) => count($journal['journalCode']) === 0) === NULL and
			array_find($rules['comptes'], fn($compte) => $compte['account'] === NULL) === NULL and
			array_find($rules['paiements'], fn($paiement) => count($paiement['payment']) === 0) === NULL
		);

	}

	public static function validateRules(Import $eImport): bool {

		$update['updatedAt'] = new \Sql('NOW()');

		$isImportable = self::isImportable($eImport['rules']);

		$update['status'] = $isImportable ? Import::FEEDBACK_TO_TREAT : Import::FEEDBACK_REQUESTED;

		$update['rules'] = $eImport['rules'];

		Import::model()->update($eImport, $update);

		return ($isImportable === FALSE);

	}

	public static function read(\structure\Structure $eStructure, Import $e, string $filename, string $content): array {

		$problems = self::readFormat($e, $filename, $content);

		if($problems !== []) {
			return $problems;
		}

		if(self::isInternal($eStructure, $e['content'], $e['delimiter'])) {
			self::addProblem($problems, 'content.internal');
			return $problems;
		}

		$date = self::extractFirstDate($e['content'], $e['delimiter']);

		if($date === NULL) {
			self::addProblem($problems, 'content.empty');
			return $problems;
		}

		[$eFinancialYear, $eFinancialYearPlan] = self::getTarget($date);

		if($eFinancialYear->empty()) {
			self::addProblem($problems, 'content.hole', [$date]);
			return $problems;
		}

		if($eFinancialYear->exists() and $eFinancialYear->isClosed()) {
			self::addProblem($problems, 'content.closed', [$eFinancialYear]);
			return $problems;
		}

		$e['financialYear'] = $eFinancialYear->exists() ? $eFinancialYear : new FinancialYear();

		if(self::isDuplicate($e['financialYear'], $e['content'])) {
			self::addProblem($problems, 'content.duplicate');
			return $problems;
		}

		$datesOutside = self::extractDatesOutside($e['content'], $e['delimiter'], $eFinancialYear);

		if($datesOutside !== []) {
			self::addProblem($problems, 'content.outside', [count($datesOutside), min($datesOutside), max($datesOutside), $eFinancialYear]);
			return $problems;
		}

		// Ce que treatImport() écrit doit s'équilibrer, avec ou sans les à-nouveaux du fichier, qu'il écarte
		// quand l'exercice a déjà les siens (Import::SKIP) : le total du fichier et celui de ses à-nouveaux
		// sont donc nuls tous les deux. Les lignes hors de l'exercice sont refusées juste au-dessus, et
		// treatImport() écrit toutes les autres. Le contrôle reste dans une variable jusqu'au rangement des
		// règles, que extractRules() remplace.
		$balance = self::extractBalance($e['content'], $e['delimiter'], $eFinancialYear['startDate']);

		if($balance['total']['net'] !== 0.0) {

			// Ce que l'arrondi de chaque ligne fait de l'écart : rien, tout quand les montants bruts
			// s'équilibrent, et sinon il le change, en plus ou en moins, sans en être la seule cause.
			$gapRaw = round($balance['total']['debit'] - $balance['total']['credit'], 2);

			if($gapRaw === $balance['total']['net']) {
				$rounding = NULL;
			} else if($gapRaw === 0.0) {
				$rounding = 'all';
			} else {
				$rounding = 'some';
			}

			self::addProblem($problems, 'content.unbalanced', [
				$balance['total'],
				array_slice($balance['unbalanced'], 0, self::PROBLEMS_LIMIT),
				count($balance['unbalanced']),
				$rounding,
			]);

		}

		if($balance['opening']['net'] !== 0.0) {
			self::addProblem($problems, 'content.unbalancedOpening', [$balance['opening'], $eFinancialYear['startDate']]);
		}

		if($problems !== []) {
			return $problems;
		}

		// Les à-nouveaux en place se comptent, ils ne se lisent pas sur hasOpeningBalance : l'ouverture
		// d'un premier exercice, qui n'a rien à reprendre, le pose sans écrire une ligne
		// (OpeningLib::open()), et le fichier perdait alors les siens face à des à-nouveaux absents.
		$opening = self::countOpening($e['content'], $e['delimiter'], $eFinancialYear['startDate']);

		$e['warningOpening'] = (
			$eFinancialYear->exists() and
			FinancialYearLib::hasOpeningOperations($eFinancialYear) and
			$opening > 0
		);

		// Les à-nouveaux du fichier s'écartent devant ceux de l'exercice quand OTF ne peut pas les retirer
		// (getLot(), Import::SKIP) : un fichier qui n'apporte qu'eux n'écrirait aucune ligne.
		if(
			$e['warningOpening'] and
			self::isOpeningReplaceable($eFinancialYear) === FALSE and
			$opening === self::countLines($e['content'])
		) {
			self::addProblem($problems, 'content.openingOnly', [$eFinancialYear]);
			return $problems;
		}

		// Contrôle de cohérence de la reprise des amortissements (contrôle B) : si le FEC porte des
		// à-nouveau sur les comptes 28x ou 139, on vérifie qu'ils concordent, PAR COMPTE, avec le cumul
		// déclaré sur les fiches d'immo (Σ economicAmortization). Un écart s'affiche à l'étape « Importer »
		// sans bloquer l'import.
		$fecByClass = self::extractANouveauAmortizationByClass($e['content'], $eFinancialYear['startDate']);

		$e['warningResume'] = ($fecByClass !== [] and \asset\AssetLib::getResumeDiscrepancies($fecByClass) !== []);

		// La période que le fichier couvre réellement.
		[$e['startDate'], $e['endDate']] = self::extractPeriod($e['content'], $eFinancialYear['startDate']);

		$e['rules'] = self::extractRules($eStructure, $e, $eFinancialYearPlan);
		$e['rules']['controles'] = self::formatControls($balance['unbalanced'], $balance['entries']);
		$e['rules']['banque'] = ['lignes' => self::countBankLines($e['content'], $e['delimiter'], $eFinancialYear['startDate'])];
		$e['status'] = Import::FEEDBACK_REQUESTED;
		$e['financialYearStatus'] = NULL;

		return $problems;

	}

	public static function readFormat(Import $e, string $filename, string $content): array {

		$e['filename'] = $filename;
		$e['content'] = self::convertEncoding($content);
		$e['delimiter'] = self::extractDelimiter($e['content']);

		$problems = [];

		if(self::isExport($e['filename'], $e['content'])) {
			self::addProblem($problems, 'content.export');
			return $problems;
		}

		if($e['delimiter'] === NULL) {
			self::addProblem($problems, 'header.incorrect');
			return $problems;
		}

		return self::checkFormat($e['content'], $e['delimiter']);

	}

	public static function create(Import $e): void {

		Import::model()->beginTransaction();

		parent::create($e);

		Import::model()->commit();

	}

	public static function isOpeningReplaceable(FinancialYear $eFinancialYear): bool {

		return (
			\journal\OperationLib::countOpeningCalculated($eFinancialYear) > 0 and
			\journal\OperationLib::isOpeningDeletable($eFinancialYear)
		);

	}

	public static function getLot(): \Collection {

		$cImport = Import::model()
			->select(Import::getSelection())
			->whereStatus(Import::FEEDBACK_REQUESTED)
			->sort(['startDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($cImport->empty()) {
			return $cImport;
		}

		$cFinancialYear = FinancialYearLib::getAll();
		$operations = \journal\OperationLib::countByFinancialYears($cFinancialYear);

		$starts = $cFinancialYear->getColumn('startDate');

		foreach(self::getLotFinancialYears($cImport) as $financialYear) {
			$starts[] = $financialYear['dates']['startDate'];
		}

		$openingQuestions = [];

		foreach($cImport as $eImport) {

			$delimiter = self::extractDelimiter($eImport['content']);

			// Un fichier déposé avant le 22/11/2026 n'a pas ses contrôles dans ses règles, read() ne les
			// calculant pas encore : sans eux, il partirait sans que ses questions soient posées. Un fichier
			// déposé avant le 23/11/2026 n'y a pas le nombre de ses écritures. Ni l'un ni l'autre n'est passé
			// par le refus d'un total déséquilibré, et ce repli ne refuse rien : il n'a pas de voie pour le
			// dire. Le premier n'est pas passé non plus par les refus de checkFormat() (date d'écriture vide,
			// montant, sens), sur des lignes que extractBalance() ne sait pas lire : il garde alors des
			// contrôles vides, comme avant le lot, et ces lignes restent à treatImport().
			if(isset($eImport['rules']['controles']['ecritures']) === FALSE) {

				if(self::checkFormat($eImport['content'], $delimiter) === []) {
					$balance = self::extractBalance($eImport['content'], $delimiter);
					$eImport['rules']['controles'] = self::formatControls($balance['unbalanced'], $balance['entries']);
				} else {
					$eImport['rules']['controles'] = self::formatControls([], NULL);
				}

			}

			// Un fichier déposé avant l'étape Tiers n'a pas le relevé des libellés de ses tiers, qu'elle lit
			// dans ses règles comme les autres étapes. Le relevé ne refuse rien.
			if(isset($eImport['rules']['libellesTiers']) === FALSE) {
				$eImport['rules']['libellesTiers'] = self::extractThirdPartyLabels($eImport['content']);
			}

			if($eImport['financialYear']->notEmpty()) {
				$eFinancialYearTarget = $eImport['financialYear'];
				$eFinancialYearPlan = $eImport['financialYear'];
			} else {
				[$eFinancialYearTarget, $eFinancialYearPlan] = self::getTarget(self::extractFirstDate($eImport['content'], $delimiter));
			}

			$eImport['eFinancialYearTarget'] = $eFinancialYearTarget;
			$eImport['eFinancialYearPlan'] = $eFinancialYearPlan;

			// Un fichier déposé avant l'étape Banque, caisse n'a pas le relevé de ses lignes de banque, que
			// le dépôt fait sur l'exercice visé. Le relevé ne refuse rien.
			if(isset($eImport['rules']['banque']) === FALSE) {
				$eImport['rules']['banque'] = ['lignes' => $eFinancialYearTarget->empty() ? 0 : self::countBankLines($eImport['content'], $delimiter, $eFinancialYearTarget['startDate'])];
			}
			$eImport['isCreated'] = ($eFinancialYearTarget->notEmpty() and $eFinancialYearTarget->exists() === FALSE);
			$eImport['lines'] = self::countLines($eImport['content']);
			$eImport['isBalanced'] = self::isBalanced($eImport);
			$eImport['opening'] = $eFinancialYearTarget->empty() ? 0 : self::countOpening($eImport['content'], $delimiter, $eFinancialYearTarget['startDate']);
			$eImport['hasStatusQuestion'] = (
				$eImport['isCreated'] or
				($eFinancialYearTarget->exists() and array_key_exists($eFinancialYearTarget['id'], $operations) === FALSE)
			);
			$eImport['hasOpeningQuestion'] = (
				$eImport['warningOpening'] and
				$eFinancialYearTarget->exists() and
				in_array($eFinancialYearTarget['startDate'], $openingQuestions) === FALSE and
				self::isOpeningReplaceable($eFinancialYearTarget)
			);

			if($eImport['hasOpeningQuestion']) {
				$openingQuestions[] = $eFinancialYearTarget['startDate'];
			}

			if($eImport['warningOpening'] and $eImport['hasOpeningQuestion'] === FALSE) {
				$eImport['openingAction'] = Import::SKIP;
			}

			$eImport['resumeDiscrepancies'] = ($eImport['warningResume'] and $eFinancialYearTarget->notEmpty()) ?
				\asset\AssetLib::getResumeDiscrepancies(self::extractANouveauAmortizationByClass($eImport['content'], $eFinancialYearTarget['startDate'])) :
				[];

			$eImport['financialYearStatusProposed'] = NULL;

			if($eImport['hasStatusQuestion'] === FALSE) {
				continue;
			}

			$isComplete = ($eImport['endDate'] === $eFinancialYearTarget['endDate']);

			if($eImport['opening'] > 0 and $isComplete === FALSE) {
				$eImport['financialYearStatusProposed'] = Import::OPEN;
			} else if(
				$isComplete and
				$eImport['isBalanced'] and
				in_array(date('Y-m-d', strtotime($eFinancialYearTarget['endDate'].' +1 day')), $starts, TRUE)
			) {
				$eImport['financialYearStatusProposed'] = Import::CLOSED;
			}

		}

		$targets = [];

		foreach($cImport as $eImport) {
			if($eImport['eFinancialYearTarget']->notEmpty()) {
				$targets[] = $eImport['eFinancialYearTarget']['startDate'];
			}
		}

		$targets = array_count_values($targets);

		foreach($cImport as $eImport) {
			$eImport['isFinancialYearShared'] = ($eImport['eFinancialYearTarget']->notEmpty() and $targets[$eImport['eFinancialYearTarget']['startDate']] > 1);
		}

		return $cImport;

	}

	public static function getLotContext(\structure\Structure $eStructure, array $input): array {

		$cImport = self::getLot();

		$eStructure->expects(['siret']);

		foreach($cImport as $eImport) {
			$eImport['siren'] = self::getSirenOther($eStructure, $eImport['filename']);
		}

		$journals = self::getLotJournals($cImport);
		$accounts = self::getLotAccounts($eStructure, $cImport);
		$payments = self::getLotPayments($cImport);
		$thirdParties = self::getLotThirdParties($cImport);
		$bank = self::getLotBank($cImport);
		$bankAccounts = self::getLotBankAccounts($cImport);
		$hasVat = self::getLotHasVat($eStructure, $cImport);
		$gaec = self::getLotGaec($cImport, $input);
		$isHasVatWritable = HasVatLib::isWritable($eStructure);

		$openings = [];

		foreach($cImport as $eImport) {
			if($eImport['hasOpeningQuestion']) {
				$openings[] = $eImport['eFinancialYearTarget']['startDate'];
			}
		}

		$openingFiles = 0;
		$hasHole = FALSE;

		foreach($cImport as $eImport) {

			if($eImport['eFinancialYearTarget']->empty()) {
				$hasHole = TRUE;
			} else if($eImport['warningOpening'] and in_array($eImport['eFinancialYearTarget']['startDate'], $openings)) {
				$openingFiles++;
			}

		}

		$isLaunchable = ($hasVat === [] or $isHasVatWritable);

		return [
			'cImport' => $cImport,
			'steps' => self::getLotSteps($cImport, $journals, $accounts, $payments, $thirdParties['groups'], $bank, $hasVat, $gaec, $isLaunchable, $bankAccounts),
			'journals' => $journals,
			'accounts' => $accounts,
			'payments' => $payments,
			'thirdParties' => $thirdParties,
			'bank' => $bank,
			'bankAccounts' => $bankAccounts,
			'bankAccountsChanged' => self::getLotBankAccountsChanged($bankAccounts, $input),
			'bankClasses' => self::getLotBankClasses($cImport),
			'created' => self::getLotCreated($cImport),
			'hasVat' => $hasVat,
			'gaec' => $gaec,
			'isHasVatWritable' => $isHasVatWritable,
			'isLaunchable' => $isLaunchable,
			'openingFiles' => $openingFiles,
			'hasHole' => $hasHole,
			'rules' => self::countLotRules($cImport),
			'figures' => self::getLotFigures($eStructure, $cImport),
			'answers' => self::getLotAnswers($cImport, $journals, $accounts, $payments, $thirdParties['groups'], $hasVat, $input),
			'cJournalCode' => \journal\JournalCodeLib::deferred(),
			'cMethod' => \payment\MethodLib::getByStructure($eStructure, FALSE),
			// L'étape où le tunnel s'ouvre, quand ce n'est pas celle qui suit le dépôt (isBankStepAppeared())
			'stepOpened' => NULL,
		];

	}

	/**
	 * Les étapes du parcours qui ont une question à poser au lot, entre Déposer et Importer. L'étape
	 * Exercices a la TVA, ce que l'exercice d'un GAEC ne dit pas encore, la clôture, les à-nouveaux, un
	 * écart de reprise d'amortissement, ou le refus d'y répondre faute de droits.
	 *
	 * @param array $thirdParties les groupes de getLotThirdParties()
	 * @param array $bank les exercices de getLotBank()
	 * @return list<string> parmi exercises, journals, accounts, thirdParties et bank, dans l'ordre du parcours
	 */
	public static function getLotSteps(\Collection $cImport, array $journals, array $accounts, array $payments, array $thirdParties, array $bank, array $hasVat, array $gaec, bool $isLaunchable, array $bankAccounts = []): array {

		if($cImport->empty()) {
			return [];
		}

		$steps = [];

		if(
			$hasVat !== [] or
			$gaec !== [] or
			$isLaunchable === FALSE or
			$cImport->find(fn($eImport) => (
				$eImport['hasStatusQuestion'] or
				$eImport['hasOpeningQuestion'] or
				$eImport['resumeDiscrepancies'] !== []
			))->notEmpty()
		) {
			$steps[] = 'exercises';
		}

		if($journals !== []) {
			$steps[] = 'journals';
		}

		if($accounts !== [] or $payments !== []) {
			$steps[] = 'accounts';
		}

		if($thirdParties !== []) {
			$steps[] = 'thirdParties';
		}

		if($bank !== [] or $bankAccounts !== []) {
			$steps[] = 'bank';
		}

		return $steps;

	}

	/**
	 * Le SIREN par lequel commence le nom du fichier, quand ce n'est pas celui de la structure.
	 */
	public static function getSirenOther(\structure\Structure $eStructure, string $filename): ?string {

		if(
			$eStructure->siren() === NULL or
			preg_match('/^([0-9]{9})/', $filename, $match) === 0 or
			$match[1] === $eStructure->siren()
		) {
			return NULL;
		}

		return $match[1];

	}

	/**
	 * En avant du plus ancien au plus récent, en arrière du plus récent au plus ancien :
	 * FinancialYearLib::create() duplique le plan comptable de l'exercice précédent, qui doit donc exister.
	 */
	public static function getLotFinancialYears(\Collection $cImport): array {

		$cFinancialYear = FinancialYearLib::getAll();

		if($cFinancialYear->empty()) {
			return [];
		}

		$eFinancialYearLast = $cFinancialYear->first();
		$eFinancialYearFirst = $cFinancialYear->last();

		$forward = [];
		$backward = [];

		foreach($cImport as $eImport) {

			if($eImport['financialYear']->notEmpty()) {
				continue;
			}

			foreach(FinancialYearLib::getMissingDates(self::extractFirstDate($eImport['content'], self::extractDelimiter($eImport['content']))) ?? [] as $dates) {

				if($dates['startDate'] > $eFinancialYearLast['endDate']) {
					$forward[$dates['startDate']] = $dates;
				} else {
					$backward[$dates['startDate']] = $dates;
				}

			}

		}

		ksort($forward);
		krsort($backward);

		return array_merge(
			array_map(fn($dates) => ['dates' => $dates, 'eFinancialYearNeighbour' => $eFinancialYearLast], array_values($forward)),
			array_map(fn($dates) => ['dates' => $dates, 'eFinancialYearNeighbour' => $eFinancialYearFirst], array_values($backward))
		);

	}

	public static function getLotCreated(\Collection $cImport): array {

		$created = [];

		foreach(self::getLotFinancialYears($cImport) as $financialYear) {
			$created[$financialYear['dates']['startDate']] = new FinancialYear($financialYear['dates']);
		}

		ksort($created);

		return $created;

	}

	public static function getLotHasVat(\structure\Structure $eStructure, \Collection $cImport): array {

		return array_filter(
			self::getLotCreated($cImport),
			fn(FinancialYear $eFinancialYear) => FinancialYearLib::isHasVatMissing($eStructure, $eFinancialYear)
		);

	}

	public static function getLotGaec(\Collection $cImport, array $input): array {

		$gaec = [];

		foreach(self::getLotFinancialYears($cImport) as $financialYear) {

			$eFinancialYearNeighbour = $financialYear['eFinancialYearNeighbour'];
			$missing = FinancialYearLib::getGaecMissing($eFinancialYearNeighbour);

			if($missing === []) {
				continue;
			}

			$startDate = $financialYear['dates']['startDate'];

			$gaec[$startDate] = new FinancialYear($financialYear['dates'] + [
				'legalCategory' => $eFinancialYearNeighbour['legalCategory'],
				'gaecFormat' => self::getAnswer($input, 'gaecFormat', $startDate),
				'associates' => self::getAnswer($input, 'associates', $startDate),
				'missing' => $missing,
			]);

		}

		return $gaec;

	}

	/**
	 * La clé d'une question du lot : un même code et un même libellé dans plusieurs fichiers ne se
	 * posent qu'une fois, et un même code sous deux libellés se pose deux fois.
	 */
	public static function getRuleKey(string $code, string $label): string {

		return substr(md5($code."\n".$label), 0, 8);

	}

	public static function getLotJournals(\Collection $cImport): array {

		$journals = [];

		foreach($cImport as $eImport) {

			foreach($eImport['rules']['journaux'] as $code => $rule) {

				if(count($rule['journalCode']) > 0) {
					continue;
				}

				$key = self::getRuleKey((string)$code, $rule['label']);

				$journals[$key] ??= ['code' => (string)$code, 'label' => $rule['label'], 'lines' => 0];
				$journals[$key]['lines'] += $rule['lines'] ?? 0;

			}

		}

		uasort($journals, fn($journal1, $journal2) => $journal2['lines'] <=> $journal1['lines']);

		$codes = array_map(fn($code) => mb_strtoupper($code), \journal\JournalCodeLib::deferred()->getColumn('code'));

		foreach($journals as $key => $journal) {
			$journals[$key]['codeCreated'] = self::getJournalCodeCreated($journal['code'], $codes);
			$codes[] = mb_strtoupper($journals[$key]['codeCreated']);
		}

		return $journals;

	}

	public static function getJournalCodeCreated(string $code, array $codes): string {

		[$min, $max] = \journal\JournalCode::model()->getPropertyRange('code');

		if(mb_strlen($code) < $min) {
			$code = str_pad('J'.$code, $min, '0');
		}

		$code = mb_substr($code, 0, $max);
		$base = mb_substr($code, 0, $max - 1);

		for($suffix = 1; in_array(mb_strtoupper($code), $codes, TRUE) and $suffix <= 9; $suffix++) {
			$code = $base.$suffix;
		}

		return $code;

	}

	public static function getLotAccounts(\structure\Structure $eStructure, \Collection $cImport): array {

		$accounts = [];

		foreach($cImport as $eImport) {

			$cAccount = \account\AccountLib::deferred($eStructure, $eImport['eFinancialYearPlan']);

			foreach($eImport['rules']['comptes'] as $number => $rule) {

				if($rule['account'] !== NULL) {
					continue;
				}

				$root = substr((string)$number, 0, 2);

				$accounts[self::getRuleKey((string)$number, $rule['label'])] ??= [
					'number' => (string)$number,
					'label' => $rule['label'],
					'eAccount' => $cAccount->offsetExists($root) ? $cAccount[$root] : new \account\Account(),
				];

			}

		}

		uasort($accounts, fn($account1, $account2) => strcmp($account1['number'], $account2['number']));

		return $accounts;

	}

	public static function getLotPayments(\Collection $cImport): array {

		$payments = [];

		foreach($cImport as $eImport) {

			foreach($eImport['rules']['paiements'] as $mode => $rule) {

				if(count($rule['payment']) > 0) {
					continue;
				}

				$payments[self::getRuleKey((string)$mode, $rule['label'])] ??= ['label' => $rule['label']];

			}

		}

		return $payments;

	}

	/**
	 * Le nom de tiers que porte une ligne de 401 ou de 411 : son CompAuxLib, sinon son CompAuxNum, sinon
	 * le libellé du sous-compte quand le cabinet en ouvre un par tiers, comme Isacompta. Le collectif
	 * seul (401, 41100000) ne nomme personne. Les autres comptes ne reçoivent pas de tiers à l'import.
	 */
	public static function getThirdPartyLabel(string $compteNum, string $compteLib, string $compAuxNum, string $compAuxLib): ?string {

		$prefix = array_find(
			[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS],
			fn(string $prefix) => str_starts_with($compteNum, $prefix)
		);

		if($prefix === NULL) {
			return NULL;
		}

		foreach([$compAuxLib, $compAuxNum] as $value) {
			if(trim($value) !== '') {
				return trim($value);
			}
		}

		if(
			trim(mb_substr($compteNum, mb_strlen($prefix)), '0') !== '' and
			trim($compteLib) !== ''
		) {
			return trim($compteLib);
		}

		return NULL;

	}

	/**
	 * Un libellé qui ne nomme personne : sans mot retenu par ThirdPartyLib::normalizeName(), comme un
	 * CompAuxNum fait de chiffres, ou fait seulement de mots de FinancialYearSetting::IMPORT_THIRD_PARTY_GENERIC_WORDS.
	 */
	public static function isThirdPartyGeneric(string $label): bool {

		$words = \thirdParty\ThirdPartyLib::normalizeName($label);

		return array_all($words, fn(string $word) => in_array($word, FinancialYearSetting::IMPORT_THIRD_PARTY_GENERIC_WORDS, TRUE));

	}

	/**
	 * Le groupe d'un libellé à l'étape Tiers : les libellés aux mêmes mots, ou aux mêmes lettres une
	 * fois leurs mots collés, et aux mêmes nombres, se posent en une question (getThirdPartyNameKey()).
	 * Un libellé sans mot retenu ne se groupe qu'avec lui-même, à la collation près de l'index du nom.
	 */
	private static function getThirdPartyGroupKey(string $label): string {

		$nameKey = self::getThirdPartyNameKey($label);

		return ($nameKey !== '') ?
			self::getRuleKey('tiers', $nameKey) :
			self::getRuleKey('libelle', \thirdParty\CsvLib::getCollationKey($label));

	}

	/**
	 * La clé d'un nom à l'étape Tiers : celle de ThirdPartyLib::getNameKey(), où un chiffre vaut une
	 * espace, suivie des nombres du nom dans leur ordre. « Coop 1 » et « Coop 2 » y nomment deux tiers, et
	 * un libellé ne se rapproche pas d'un tiers existant qui n'a pas ses nombres : à l'écran, un
	 * rattachement proposé à tort passerait inaperçu parmi des centaines de groupes. La reprise en ligne
	 * de commande garde getNameKey() seule. Vide pour un nom sans mot retenu, tout en chiffres compris.
	 */
	private static function getThirdPartyNameKey(string $name): string {

		$nameKey = \thirdParty\ThirdPartyLib::getNameKey($name);

		if($nameKey === '') {
			return '';
		}

		preg_match_all('/\d+/', $name, $numbers);

		return implode(' ', [$nameKey, ...$numbers[0]]);

	}

	/**
	 * Les libellés de tiers des lignes de 401 et de 411 d'un fichier, avec leurs lignes par côté. Les
	 * lignes qui portent un CompAuxNum se comptent aussi à part : à l'engagement, elles ont déjà leur
	 * tiers par extractThirdParties(), et l'étape ne les pose pas. Les à-nouveaux se comptent comme les
	 * autres lignes, et prennent comme elles le tiers de leur libellé.
	 *
	 * @return array<string, array{fournisseur: int, client: int, auxiliaire: array{fournisseur: int, client: int}}>
	 */
	private static function extractThirdPartyLabels(string $content): array {

		$lines = self::getContentLines($content);
		$header = array_shift($lines);
		$delimiter = self::extractDelimiter($content);
		$headerCols = explode($delimiter, $header);
		$headerModel = self::extractModel($headerCols);

		$labels = [];

		foreach($lines as $line) {

			[, , , , $compteNum, $compteLib, $compAuxNum, $compAuxLib] = self::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			$label = self::getThirdPartyLabel((string)$compteNum, (string)$compteLib, (string)$compAuxNum, (string)$compAuxLib);

			if($label === NULL) {
				continue;
			}

			$side = str_starts_with((string)$compteNum, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) ? 'fournisseur' : 'client';

			$labels[$label] ??= ['fournisseur' => 0, 'client' => 0, 'auxiliaire' => ['fournisseur' => 0, 'client' => 0]];
			$labels[$label][$side]++;

			if($compAuxNum !== '') {
				$labels[$label]['auxiliaire'][$side]++;
			}

		}

		return $labels;

	}

	/**
	 * Les questions de l'étape Tiers, une par groupe de libellés (getThirdPartyGroupKey()), celles qui
	 * portent le plus de lignes d'abord, puis dans l'ordre du nom, pour un ordre que la structure lit et
	 * qui ne change pas d'un affichage à l'autre. Au-delà de FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX, les groupes ne sont pas
	 * posés et leurs lignes s'importent sans tiers : `hidden` compte leurs libellés.
	 *
	 * Un groupe se propose de rattacher au tiers existant du même nom à la collation près, que l'index
	 * UNIQUE du nom interdirait de créer (`isSameName`), sinon à celui qui a les mêmes mots et les mêmes
	 * nombres (getThirdPartyNameKey()), la création restant offerte. Le rapprochement s'arrête là :
	 * COOP DU VAL ne rejoint pas COOPERATIVE VAL.
	 *
	 * @return array{groups: array<string, array{name: string, labels: list<string>, supplier: int, customer: int, lines: int, isGeneric: bool, isSameName: bool, eThirdParty: \thirdParty\ThirdParty}>, hidden: int}
	 */
	public static function getLotThirdParties(\Collection $cImport): array {

		$groups = [];

		foreach($cImport as $eImport) {

			$eFinancialYearPlan = $eImport['eFinancialYearPlan'];
			$isAccrual = ($eFinancialYearPlan->notEmpty() and $eFinancialYearPlan['accountingType'] === FinancialYear::ACCRUAL);

			foreach($eImport['rules']['libellesTiers'] as $label => $count) {

				$label = (string)$label;

				$supplier = $count['fournisseur'] - ($isAccrual ? $count['auxiliaire']['fournisseur'] : 0);
				$customer = $count['client'] - ($isAccrual ? $count['auxiliaire']['client'] : 0);

				if($supplier + $customer === 0) {
					continue;
				}

				$key = self::getThirdPartyGroupKey($label);

				$groups[$key] ??= ['labels' => [], 'supplier' => 0, 'customer' => 0, 'lines' => 0];
				$groups[$key]['labels'][$label] = ($groups[$key]['labels'][$label] ?? 0) + $supplier + $customer;
				$groups[$key]['supplier'] += $supplier;
				$groups[$key]['customer'] += $customer;
				$groups[$key]['lines'] += $supplier + $customer;

			}

		}

		[, $nameMax] = \thirdParty\ThirdParty::model()->getPropertyRange('name');

		foreach($groups as $key => $group) {

			// Le libellé qui porte le plus de lignes nomme le groupe, le premier dans l'ordre à égalité
			$labels = $group['labels'];
			uksort($labels, fn($label1, $label2) => ($labels[$label2] <=> $labels[$label1]) ?: strcmp((string)$label1, (string)$label2));

			$name = (string)array_key_first($labels);

			if($nameMax !== NULL) {
				$name = trim(mb_substr($name, 0, $nameMax));
			}

			$groups[$key]['name'] = $name;
			$groups[$key]['labels'] = array_map(strval(...), array_keys($labels));

		}

		// À égalité de lignes, l'ordre du nom, celui que lit la structure, puis la clé, qui départage deux
		// noms égaux à la collation près. Une clé faite de chiffres devient un entier en clé de tableau :
		// elle se compare en texte.
		uksort($groups, fn($key1, $key2) => (
			($groups[$key2]['lines'] <=> $groups[$key1]['lines']) ?:
			strcmp(\thirdParty\CsvLib::getCollationKey($groups[$key1]['name']), \thirdParty\CsvLib::getCollationKey($groups[$key2]['name'])) ?:
			strcmp((string)$key1, (string)$key2)
		));

		$hidden = array_sum(array_map(fn(array $group) => count($group['labels']), array_slice($groups, FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX)));
		$groups = array_slice($groups, 0, FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX, TRUE);

		if($groups === []) {
			return ['groups' => [], 'hidden' => $hidden];
		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$byCollation = [];
		$byNameKey = [];

		foreach($cThirdParty as $eThirdParty) {
			$byCollation[\thirdParty\CsvLib::getCollationKey($eThirdParty['name'])] ??= $eThirdParty;
			$byNameKey[self::getThirdPartyNameKey($eThirdParty['name'])] ??= $eThirdParty;
		}

		unset($byNameKey['']);

		foreach($groups as $key => $group) {

			$name = $group['name'];

			$eThirdPartySameName = $byCollation[\thirdParty\CsvLib::getCollationKey($name)] ?? new \thirdParty\ThirdParty();

			$groups[$key] = [
				'name' => $name,
				'labels' => $group['labels'],
				'supplier' => $group['supplier'],
				'customer' => $group['customer'],
				'lines' => $group['lines'],
				'isGeneric' => self::isThirdPartyGeneric($name),
				'isSameName' => $eThirdPartySameName->notEmpty(),
				'eThirdParty' => $eThirdPartySameName->notEmpty() ? $eThirdPartySameName : ($byNameKey[self::getThirdPartyNameKey($name)] ?? new \thirdParty\ThirdParty()),
			];

		}

		return ['groups' => $groups, 'hidden' => $hidden];

	}

	/**
	 * Ce que l'étape Banque, caisse met en regard, par exercice visé : les opérations bancaires en attente
	 * datées dans l'exercice, et les lignes de banque hors à-nouveaux qui y restent sans lien, celles des
	 * fichiers du lot et celles d'un import FEC déjà écrit. Ce sont les bornes de \bank\FecAttachLib::match(),
	 * qui ne rapproche pas pour autant chacune d'elles : les nombres ne disent pas combien le seront. Un
	 * exercice sans l'une ou l'autre n'a rien à rapprocher, et n'est pas rendu.
	 *
	 * @return array<string, array{eFinancialYear: FinancialYear, waiting: int, lines: int}> par date de début de l'exercice
	 */
	public static function getLotBank(\Collection $cImport): array {

		$bank = [];

		foreach($cImport as $eImport) {

			$eFinancialYear = $eImport['eFinancialYearTarget'];

			if($eFinancialYear->empty()) {
				continue;
			}

			$bank[$eFinancialYear['startDate']] ??= ['eFinancialYear' => $eFinancialYear, 'waiting' => 0, 'lines' => 0];
			$bank[$eFinancialYear['startDate']]['lines'] += $eImport['rules']['banque']['lignes'];

		}

		foreach($bank as $startDate => $financialYear) {

			$eFinancialYear = $financialYear['eFinancialYear'];

			// Parcourt toute la table des opérations de la structure, faute d'index sur la date seule (l'index
			// sur le compte et la date ne sert pas sans compte) : la table est celle d'une seule structure, lue
			// une fois par exercice du lot, comme FecAttachLib::match() la lit à l'écriture
			$bank[$startDate]['waiting'] = new \bank\CashflowModel()
				->join(\journal\OperationCashflow::model(), 'm1.id = m2.cashflow', 'LEFT')
				->where('m2.cashflow IS NULL')
				->where('m1.status', \bank\Cashflow::WAITING)
				->where('m1.date', '>=', $eFinancialYear['startDate'])
				->where('m1.date', '<=', $eFinancialYear['endDate'])
				->count();

			if($eFinancialYear->exists()) {

				$bank[$startDate]['lines'] += new \journal\OperationModel()
					->join(\journal\OperationCashflow::model(), 'm1.id = m2.operation', 'LEFT')
					->where('m2.operation IS NULL')
					->where('m1.financialYear', $eFinancialYear['id'])
					->where('m1.hash LIKE \'%'.\journal\JournalSetting::HASH_LETTER_FEC_IMPORT.'\'')
					->where('m1.accountLabel', 'LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
					->where('m1.isOpening', FALSE)
					->count();

			}

		}

		return array_filter($bank, fn(array $financialYear) => ($financialYear['waiting'] > 0 and $financialYear['lines'] > 0));

	}

	/**
	 * Les comptes de banque que les FEC du lot portent, à leur classe (5121 pour 51210000), hors du 512 qui
	 * regroupe les banques.
	 *
	 * @return list<string>
	 */
	public static function getLotBankClasses(\Collection $cImport): array {

		$classes = [];

		foreach($cImport as $eImport) {
			foreach(array_keys($eImport['rules']['comptes']) as $number) {
				if(str_starts_with((string)$number, \account\AccountSetting::BANK_ACCOUNT_CLASS)) {
					$classes[\bank\BankAccountLib::getClass((string)$number)] = TRUE;
				}
			}
		}

		unset($classes[\account\AccountSetting::BANK_ACCOUNT_CLASS]);

		$classes = array_map(strval(...), array_keys($classes));
		sort($classes, SORT_STRING);

		return $classes;

	}

	/**
	 * Le numéro de chaque compte bancaire face aux comptes de banque des FEC (getLotBankClasses()), quand l'un
	 * d'eux n'est porté par aucune banque : l'import le propose à la banque dont le numéro n'est pas dans les FEC,
	 * sans quoi son solde et celui des FEC resteraient sur deux comptes (PCG, art. 1215-51). Un compte des FEC
	 * libre face à une seule banque sans le sien est recommandé ; plusieurs se choisissent. Une banque dont une
	 * écriture est validée garde son numéro (BankAccount::acceptUpdateAccountNumber()), les autres emportent
	 * leurs écritures sur le nouveau (BankAccountLib::getOperationsMoved()). Rien à proposer, rien n'est rendu.
	 *
	 * @return list<array{eBankAccount: \bank\BankAccount, fec: ?string, choices: list<string>, recommended: ?string, accept: bool, reason: ?string, moved: int, movedBalance: float}>
	 */
	public static function getLotBankAccounts(\Collection $cImport): array {

		$classes = self::getLotBankClasses($cImport);

		if($classes === []) {
			return [];
		}

		$cBankAccount = \bank\BankAccount::model()
			->select(['id', 'description', 'accountNumber'])
			->whereStatus(\bank\BankAccount::ACTIVE)
			->whereAccountNumber('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$classesTaken = array_map(fn(string $accountNumber) => \bank\BankAccountLib::getClass($accountNumber), $cBankAccount->getColumn('accountNumber'));
		$classesFree = array_values(array_diff($classes, $classesTaken));
		$cBankAccountOther = $cBankAccount->find(fn(\bank\BankAccount $eBankAccount) => in_array(\bank\BankAccountLib::getClass($eBankAccount['accountNumber']), $classes, TRUE) === FALSE);

		if($classesFree === [] or $cBankAccountOther->empty()) {
			return [];
		}

		$recommended = ($cBankAccountOther->count() === 1 and count($classesFree) === 1) ? $classesFree[0] : NULL;

		$rows = [];

		foreach($cBankAccount as $eBankAccount) {

			$class = \bank\BankAccountLib::getClass($eBankAccount['accountNumber']);
			$isOther = in_array($class, $classes, TRUE) === FALSE;

			$cOperationMoved = $isOther ? \bank\BankAccountLib::getOperationsMoved($eBankAccount, $eBankAccount['accountNumber']) : new \Collection();

			// Une autre banque sur la même classe : leurs écritures saisies sans rattachement, à-nouveaux compris, ne se
			// séparent pas, la banque garde son numéro
			if($isOther === FALSE) {
				$reason = NULL;
			} else if(count(array_keys($classesTaken, $class, TRUE)) > 1) {
				$reason = 'shared';
			} else if($eBankAccount->acceptUpdateAccountNumber() === FALSE) {
				$reason = 'validated';
			} else {
				$reason = NULL;
			}

			$rows[] = [
				'eBankAccount' => $eBankAccount,
				'fec' => $isOther ? $recommended : $class,
				'choices' => $isOther ? $classesFree : [],
				'recommended' => ($isOther and $reason === NULL) ? $recommended : NULL,
				'accept' => ($isOther and $reason === NULL),
				'reason' => $reason,
				'moved' => $cOperationMoved->count(),
				'movedBalance' => round($cOperationMoved->sum(fn(\journal\Operation $eOperation) => ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']), 2),
			];

		}

		return $rows;

	}

	/**
	 * Les numéros choisis à l'étape Banque, caisse : un compte des FEC proposé à la banque, ou rien pour qu'elle garde
	 * le sien. Deux banques ne prennent pas le même compte.
	 *
	 * @param array $bankAccounts les lignes de getLotBankAccounts()
	 * @return array<int, string> le numéro choisi par banque, celles qui gardent le leur absentes
	 */
	public static function buildLotBankAccounts(array $bankAccounts, array $input): array {

		$choices = [];

		foreach(self::getLotBankAccountsAnswered($bankAccounts, $input) as $id => $value) {

			if($value === NULL or in_array($value, array_find($bankAccounts, fn(array $bankAccount) => $bankAccount['eBankAccount']['id'] === $id)['choices'], TRUE) === FALSE) {
				\Fail::log('Import::bankAccountNumber.check', wrapper: 'bankAccountNumber['.$id.']');
				continue;
			}

			if(in_array($value, $choices, TRUE)) {
				\Fail::log('Import::bankAccountNumber.duplicate', wrapper: 'bankAccountNumber['.$id.']');
				continue;
			}

			$choices[$id] = $value;

		}

		return $choices;

	}

	/**
	 * La réponse de chaque banque dont le numéro peut changer, la recommandation tant que rien n'est envoyé : un
	 * numéro, NULL pour une valeur forgée, absente pour une banque qui garde le sien.
	 *
	 * @return array<int, ?string>
	 */
	private static function getLotBankAccountsAnswered(array $bankAccounts, array $input): array {

		$posted = (isset($input['bankAccountNumber']) and is_array($input['bankAccountNumber'])) ? $input['bankAccountNumber'] : [];

		$answers = [];

		foreach($bankAccounts as $bankAccount) {

			if($bankAccount['accept'] === FALSE) {
				continue;
			}

			$id = $bankAccount['eBankAccount']['id'];
			$value = array_key_exists($id, $posted) ? $posted[$id] : ($bankAccount['recommended'] ?? '');
			$value = is_scalar($value) ? (string)$value : NULL;

			if($value !== '') {
				$answers[$id] = $value;
			}

		}

		return $answers;

	}

	/**
	 * Les changements de numéro que la pesée annonce, ceux de buildLotBankAccounts() sans les refus.
	 *
	 * @return list<array{eBankAccount: \bank\BankAccount, class: string, moved: int}>
	 */
	public static function getLotBankAccountsChanged(array $bankAccounts, array $input): array {

		$changed = [];

		foreach(self::getLotBankAccountsAnswered($bankAccounts, $input) as $id => $value) {

			$bankAccount = array_find($bankAccounts, fn(array $bankAccount) => $bankAccount['eBankAccount']['id'] === $id);

			if(in_array($value, $bankAccount['choices'], TRUE)) {
				$changed[] = ['eBankAccount' => $bankAccount['eBankAccount'], 'class' => $value, 'moved' => $bankAccount['moved']];
			}

		}

		return $changed;

	}

	public static function countLotRules(\Collection $cImport): array {

		$journals = [];
		$accounts = [];

		foreach($cImport as $eImport) {
			$journals += array_flip(array_map(strval(...), array_keys($eImport['rules']['journaux'])));
			$accounts += array_flip(array_map(strval(...), array_keys($eImport['rules']['comptes'])));
		}

		return ['journals' => count($journals), 'accounts' => count($accounts)];

	}

	/**
	 * Les chiffres de l'étape Déposer, sur le lot entier : les exercices visés, les écritures et les
	 * lignes, et les contrôles passés par tous les fichiers. Les journaux se comptent par countLotRules().
	 * Le SIREN ne se dit vérifié que si le nom de chaque fichier commence par celui de la structure,
	 * getSirenOther() ne distinguant pas un nom sans SIREN d'un nom qui porte le bon.
	 *
	 * @return array{financialYears: list<FinancialYear>, entries: ?int, lines: int, isBalanced: bool, isEntriesBalanced: bool, isSirenChecked: bool}
	 */
	public static function getLotFigures(\structure\Structure $eStructure, \Collection $cImport): array {

		$financialYears = [];
		$entries = 0;
		$lines = 0;
		$isBalanced = TRUE;
		$isEntriesBalanced = TRUE;
		$isSirenChecked = ($eStructure->siren() !== NULL and $cImport->notEmpty());

		foreach($cImport as $eImport) {

			$eFinancialYearTarget = $eImport['eFinancialYearTarget'];

			if($eFinancialYearTarget->notEmpty()) {
				$financialYears[$eFinancialYearTarget['startDate']] = $eFinancialYearTarget;
			}

			$entries = ($entries === NULL or $eImport['rules']['controles']['ecritures'] === NULL) ? NULL : $entries + $eImport['rules']['controles']['ecritures'];
			$lines += $eImport['lines'];

			if($eImport['isBalanced'] === FALSE) {
				$isBalanced = FALSE;
			}

			if($eImport['rules']['controles']['desequilibrees']['count'] > 0) {
				$isEntriesBalanced = FALSE;
			}

			if($isSirenChecked and str_starts_with($eImport['filename'], $eStructure->siren()) === FALSE) {
				$isSirenChecked = FALSE;
			}

		}

		ksort($financialYears);

		return [
			'financialYears' => array_values($financialYears),
			'entries' => $entries,
			'lines' => $lines,
			'isBalanced' => $isBalanced,
			'isEntriesBalanced' => $isEntriesBalanced,
			'isSirenChecked' => $isSirenChecked,
		];

	}

	/**
	 * Une réponse d'une autre forme qu'une valeur par clé vient d'un POST forgé : elle se lit comme absente.
	 */
	private static function getAnswer(array $input, string $name, string $key): ?string {

		$values = $input[$name] ?? [];
		$value = is_array($values) ? ($values[$key] ?? NULL) : NULL;

		return is_scalar($value) ? (string)$value : NULL;

	}

	/**
	 * Le « oui » ou le « non » posté à une question du dépôt, NULL sans réponse. La réponse n'est
	 * gardée que dans le formulaire, comme celle de la TVA : après un rechargement, elle se redemande.
	 */
	private static function getControlAnswer(array $input, string $name, Import $eImport): ?bool {

		return match(self::getAnswer($input, $name, (string)$eImport['id'])) {
			'1' => TRUE,
			'0' => FALSE,
			default => NULL,
		};

	}

	/**
	 * Le « oui » ou le « non » posté à la question de l'étape Banque, caisse, une seule pour tout le lot.
	 * NULL sans réponse, et pour une réponse d'une autre forme, qui vient d'un POST forgé.
	 */
	private static function getBankAnswer(array $input): ?bool {

		$value = $input['rapprochement'] ?? NULL;

		return match(is_scalar($value) ? (string)$value : NULL) {
			'1' => TRUE,
			'0' => FALSE,
			default => NULL,
		};

	}

	/**
	 * Un fichier aux écritures déséquilibrées, ou au SIREN d'une autre structure, ne part qu'avec le
	 * « oui » de la structure. Le « non » retire le fichier du lot (fec:doCancel) : un « non » posté
	 * vient donc d'un formulaire resté ouvert, et se refuse comme une question sans réponse.
	 */
	public static function buildLotControls(\structure\Structure $eStructure, \Collection $cImport, array $input): void {

		$eStructure->expects(['siret']);

		foreach($cImport as $eImport) {

			if(
				$eImport['rules']['controles']['desequilibrees']['count'] > 0 and
				self::getControlAnswer($input, 'unbalanced', $eImport) !== TRUE
			) {
				\Fail::log('Import::unbalanced.check', wrapper: 'unbalanced['.$eImport['id'].']');
			}

			if(
				self::getSirenOther($eStructure, $eImport['filename']) !== NULL and
				self::getControlAnswer($input, 'siren', $eImport) !== TRUE
			) {
				\Fail::log('Import::siren.check', wrapper: 'siren['.$eImport['id'].']');
			}

		}

	}

	public static function getLotAnswers(\Collection $cImport, array $journals, array $accounts, array $payments, array $thirdParties, array $hasVat, array $input): array {

		$answers = [
			'journals' => [],
			'accounts' => [],
			'payments' => [],
			'thirdParties' => [],
			'thirdPartiesAttached' => [],
			'hasVat' => [],
			'journalsCreated' => [],
			'journalsChosen' => TRUE,
			'accountsChosen' => TRUE,
			'financialYearStatus' => [],
			'openingAction' => [],
			'cImportClosed' => new \Collection(),
			'cImportOpened' => new \Collection(),
			'unbalanced' => [],
			'siren' => [],
			// Le rapprochement est proposé d'avance : la structure qui a importé sa banque l'attend
			'bank' => self::getBankAnswer($input) ?? TRUE,
			// La pesée ne dit le rapprochement qu'une fois la question vue : le « oui » posé d'avance part
			// avec chaque envoi du formulaire, dès le dépôt des fichiers
			'bankReached' => (($input['rapprochementAtteint'] ?? NULL) === '1'),
			// Le numéro choisi pour chaque compte bancaire, celui que l'étape recommande tant que rien n'est envoyé
			'bankAccounts' => (isset($input['bankAccountNumber']) and is_array($input['bankAccountNumber'])) ? $input['bankAccountNumber'] : NULL,
		];

		foreach($cImport as $eImport) {

			$eImport->expects(['siren']);

			if($eImport['rules']['controles']['desequilibrees']['count'] > 0) {
				$answers['unbalanced'][$eImport['id']] = self::getControlAnswer($input, 'unbalanced', $eImport);
			}

			if($eImport['siren'] !== NULL) {
				$answers['siren'][$eImport['id']] = self::getControlAnswer($input, 'siren', $eImport);
			}

		}

		$answers['controlsAnswered'] = array_all([...$answers['unbalanced'], ...$answers['siren']], fn(?bool $answer) => $answer === TRUE);

		foreach($journals as $key => $journal) {

			$answers['journals'][$key] = self::getAnswer($input, 'journaux', $key) ?? '';

			if($answers['journals'][$key] === 'create') {
				$answers['journalsCreated'][] = $key;
			} else if($answers['journals'][$key] === '') {
				$answers['journalsChosen'] = FALSE;
			}

		}

		foreach($accounts as $key => $account) {

			$answers['accounts'][$key] = self::getAnswer($input, 'comptes', $key) ?? ($account['eAccount']->empty() ? '' : $account['eAccount']['class']);

			if($answers['accounts'][$key] === '') {
				$answers['accountsChosen'] = FALSE;
			}

		}

		foreach($payments as $key => $payment) {
			$answers['payments'][$key] = self::getAnswer($input, 'paiements', $key) ?? '';
		}

		[$answers['thirdParties'], $answers['thirdPartiesAttached']] = self::getLotThirdPartyAnswers($thirdParties, $input);

		foreach($hasVat as $startDate => $eFinancialYear) {
			$answers['hasVat'][$startDate] = match(self::getAnswer($input, 'hasVat', $startDate)) {
				'1' => TRUE,
				'0' => FALSE,
				default => NULL,
			};
		}

		$proposed = [];

		foreach($cImport as $eImport) {
			if($eImport['hasStatusQuestion']) {
				$proposed[$eImport['eFinancialYearTarget']['startDate']][] = $eImport['financialYearStatusProposed'];
			}
		}

		foreach($proposed as $startDate => $values) {

			$values = array_values(array_unique(array_filter($values, fn($value) => $value !== NULL)));

			$status = self::getAnswer($input, 'financialYearStatus', $startDate) ?? ((count($values) === 1) ? $values[0] : NULL);

			$answers['financialYearStatus'][$startDate] = in_array($status, [Import::OPEN, Import::CLOSED], TRUE) ? $status : NULL;

		}

		foreach($cImport as $eImport) {

			if($eImport['hasOpeningQuestion'] === FALSE) {
				continue;
			}

			$startDate = $eImport['eFinancialYearTarget']['startDate'];
			$action = self::getAnswer($input, 'openingAction', $startDate);

			$answers['openingAction'][$startDate] = in_array($action, [Import::REPLACE, Import::SKIP], TRUE) ? $action : Import::REPLACE;
			$eImport['openingAction'] = $answers['openingAction'][$startDate];

		}

		foreach($cImport as $eImport) {
			$eImport['linesWritten'] = self::countLinesWritten($eImport);
		}

		foreach($cImport as $eImport) {

			if($eImport['hasStatusQuestion'] === FALSE) {
				continue;
			}

			$startDate = $eImport['eFinancialYearTarget']['startDate'];

			if($answers['financialYearStatus'][$startDate] === Import::CLOSED) {
				$answers['cImportClosed'][$startDate] = $eImport;
			} else if(
				$answers['financialYearStatus'][$startDate] === Import::OPEN and
				($answers['cImportOpened']->offsetExists($startDate) === FALSE or $eImport['opening'] > 0)
			) {
				$answers['cImportOpened'][$startDate] = $eImport;
			}

		}

		return $answers;

	}

	/**
	 * La réponse de chaque groupe de l'étape Tiers, postée ou proposée, et le tiers choisi pour un
	 * rattachement, relu dans la base de la structure. Un tiers du même nom ne laisse pas créer : sa
	 * réponse proposée est le rattachement. Un tiers aux mêmes mots sous un autre nom n'est que proposé
	 * dans le champ de rattachement, la création restant la réponse proposée, comme pour tout libellé qui
	 * nomme quelqu'un ; un libellé qui ne nomme personne se propose sans tiers.
	 *
	 * @return array{0: array<string, string>, 1: array<string, \thirdParty\ThirdParty>}
	 */
	private static function getLotThirdPartyAnswers(array $thirdParties, array $input): array {

		$answers = [];
		$attached = self::getLotThirdPartiesAttached($thirdParties, $input);

		foreach($thirdParties as $key => $group) {

			$answer = self::getAnswer($input, 'tiers', $key);

			if($answer !== NULL) {
				$answers[$key] = $answer;
			} else if($group['isSameName']) {
				$answers[$key] = 'attach';
			} else if($group['isGeneric']) {
				$answers[$key] = 'none';
			} else {
				$answers[$key] = 'create';
			}

			$attached[$key] ??= $group['eThirdParty'];

		}

		return [$answers, $attached];

	}

	/**
	 * Les tiers postés dans les champs de rattachement, lus en une fois dans la base de la structure :
	 * un id d'ailleurs ou disparu n'y est pas.
	 *
	 * @return array<string, \thirdParty\ThirdParty>
	 */
	private static function getLotThirdPartiesAttached(array $thirdParties, array $input): array {

		$ids = [];

		foreach($thirdParties as $key => $group) {

			$value = self::getAnswer($input, 'tiersExistant', $key) ?? '';

			if(ctype_digit($value)) {
				$ids[$key] = (int)$value;
			}

		}

		if($ids === []) {
			return [];
		}

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', array_values(array_unique($ids)))
			->getCollection(index: 'id');

		$attached = [];

		foreach($ids as $key => $id) {
			if($cThirdParty->offsetExists($id)) {
				$attached[$key] = $cThirdParty[$id];
			}
		}

		return $attached;

	}

	public static function countLinesWritten(Import $eImport): int {

		$eImport->expects(['lines', 'opening', 'openingAction']);

		return ($eImport['openingAction'] === Import::SKIP) ? $eImport['lines'] - $eImport['opening'] : $eImport['lines'];

	}

	/**
	 * Rien ne s'écrit ici : une FailAction levée dans la transaction de importLot() ne l'annulerait pas.
	 */
	public static function buildLot(\structure\Structure $eStructure, \Collection $cImport, array $input): array {

		$journals = self::getLotJournals($cImport);
		$accounts = self::getLotAccounts($eStructure, $cImport);
		$payments = self::getLotPayments($cImport);
		$thirdParties = self::getLotThirdParties($cImport);
		$bank = self::getLotBank($cImport);
		$bankAccounts = self::getLotBankAccounts($cImport);
		$hasVat = self::getLotHasVat($eStructure, $cImport);

		self::buildLotControls($eStructure, $cImport, $input);

		[$cJournalCodeCreated, $journalChoices] = self::buildLotJournals($journals, $input);
		$accountChoices = self::buildLotAccounts($accounts, $input);
		$paymentChoices = self::buildLotPayments($eStructure, $payments, $input);
		$thirdPartyChoices = self::buildLotThirdParties($thirdParties['groups'], $input);
		$isBankAttached = self::buildLotBank($bank, $input);
		$bankAccountChoices = self::buildLotBankAccounts($bankAccounts, $input);

		foreach($cImport as $eImport) {

			$cAccount = \account\AccountLib::deferred($eStructure, $eImport['eFinancialYearPlan']);

			foreach($eImport['rules']['journaux'] as $code => $rule) {
				$key = self::getRuleKey((string)$code, $rule['label']);
				if(array_key_exists($key, $journalChoices)) {
					$eImport['rules']['journaux'][$code]['journalCode'] = $journalChoices[$key];
				}
			}

			foreach($eImport['rules']['comptes'] as $number => $rule) {

				$key = self::getRuleKey((string)$number, $rule['label']);

				if(array_key_exists($key, $accountChoices) === FALSE) {
					continue;
				}

				if($cAccount->offsetExists($accountChoices[$key]) === FALSE) {
					\Fail::log('Import::account.check', wrapper: 'comptes['.$key.']');
					continue;
				}

				$eImport['rules']['comptes'][$number]['account'] = $accountChoices[$key];

			}

			// Les lignes du compte de banque des FEC qu'une banque prend vont sur ce compte, que importLot() pose au plan
			// s'il n'y est pas : un plan qui s'arrête à 512 y aurait rangé 51210000
			foreach($eImport['rules']['comptes'] as $number => $rule) {
				if(
					str_starts_with((string)$number, \account\AccountSetting::BANK_ACCOUNT_CLASS) and
					in_array(\bank\BankAccountLib::getClass((string)$number), $bankAccountChoices, TRUE)
				) {
					$eImport['rules']['comptes'][$number]['account'] = \bank\BankAccountLib::getClass((string)$number);
				}
			}

			foreach($eImport['rules']['paiements'] as $mode => $rule) {
				$key = self::getRuleKey((string)$mode, $rule['label']);
				if(array_key_exists($key, $paymentChoices)) {
					$eImport['rules']['paiements'][$mode]['payment'] = $paymentChoices[$key]->extracts(['id']);
				}
			}

			// Chaque libellé reçoit sa réponse, NULL pour un libellé sans tiers : la clé dit à
			// attachLabelThirdParties() que le fichier est passé par l'étape.
			foreach($eImport['rules']['libellesTiers'] as $label => $rule) {
				$eImport['rules']['libellesTiers'][$label]['tiers'] = $thirdPartyChoices[self::getThirdPartyGroupKey((string)$label)] ?? NULL;
			}

			// La réponse du lot, sur les seuls fichiers d'un exercice que l'étape a montré : writeImport() la lit
			// sur le dernier fichier écrit de l'exercice.
			$eImport['rules']['rapprochement'] = [
				'demande' => (
					$isBankAttached and
					$eImport['eFinancialYearTarget']->notEmpty() and
					array_key_exists($eImport['eFinancialYearTarget']['startDate'], $bank)
				),
			];

		}

		[$cFinancialYear, $cConfiguration] = self::buildLotExercises($eStructure, $cImport, $hasVat, $input);

		return [
			'cJournalCode' => $cJournalCodeCreated,
			'cFinancialYear' => $cFinancialYear,
			'cConfiguration' => $cConfiguration,
			'steps' => self::getLotSteps($cImport, $journals, $accounts, $payments, $thirdParties['groups'], $bank, $hasVat, self::getLotGaec($cImport, $input), ($hasVat === [] or HasVatLib::isWritable($eStructure)), $bankAccounts),
			'bankAccounts' => $bankAccountChoices,
		];

	}

	/**
	 * Les réponses de l'étape Exercices : l'exercice de chaque fichier, son état après l'import et ses
	 * à-nouveaux, les exercices à créer et la TVA de chacun. Le lancement les vérifie avec le reste du
	 * lot, « Continuer » à l'étape (fec:checkStep), pour refuser une réponse oubliée sur son champ.
	 *
	 * Rien ne s'écrit ici, comme dans buildLot().
	 */
	public static function buildLotExercises(\structure\Structure $eStructure, \Collection $cImport, array $hasVat, array $input): array {

		foreach($cImport as $eImport) {

			if($eImport['eFinancialYearTarget']->empty()) {
				\Fail::log('Import::financialYear.hole', [$eImport['filename']]);
			}

			if($eImport['hasStatusQuestion']) {
				$eImport->buildIndex(['financialYearStatus'], $input, $eImport['eFinancialYearTarget']['startDate']);
			} else {
				$eImport['financialYearStatus'] = Import::OPEN;
			}

			if($eImport['hasOpeningQuestion']) {
				$eImport->buildIndex(['openingAction'], $input, $eImport['eFinancialYearTarget']['startDate']);
			}

		}

		$cFinancialYear = new \Collection();

		foreach(self::getLotFinancialYears($cImport) as $financialYear) {

			$startDate = $financialYear['dates']['startDate'];
			$missing = FinancialYearLib::getGaecMissing($financialYear['eFinancialYearNeighbour']);

			$values = [];

			foreach($missing as $property) {
				$values[$property] = self::getAnswer($input, $property, $startDate);
			}

			$l = new \PropertyList()->setWrapper(fn(string $property) => in_array($property, $missing) ? $property.'['.$startDate.']' : $property);

			$cFinancialYear[$startDate] = FinancialYearLib::buildFromNeighbour($eStructure, $financialYear['eFinancialYearNeighbour'], $financialYear['dates'], $values, $l);

		}

		$cConfiguration = new \Collection();

		if(HasVatLib::isWritable($eStructure)) {

			$eConfigurationStructure = $eStructure->conf();

			foreach($hasVat as $startDate => $eFinancialYear) {

				$eConfiguration = new \structure\Configuration([
					'id' => $eConfigurationStructure['id'],
					'structure' => $eStructure,
					'hasVat' => $eConfigurationStructure['hasVat'],
				]);

				$eConfiguration->buildIndex(['hasVat'], $input, $startDate);

				$cConfiguration[$startDate] = $eConfiguration;

			}

		}

		$financialYears = [];

		foreach($cFinancialYear as $startDate => $eFinancialYear) {
			$financialYears[$startDate] = $eFinancialYear;
		}

		foreach($cImport as $eImport) {

			if(
				$eImport['isCreated'] === FALSE and
				$eImport['eFinancialYearTarget']->notEmpty()
			) {
				$financialYears[$eImport['eFinancialYearTarget']['startDate']] = $eImport['eFinancialYearTarget'];
			}

		}

		foreach($financialYears as $startDate => $eFinancialYear) {

			if($cConfiguration->offsetExists($startDate) === FALSE) {
				HasVatLib::check($eStructure, $eFinancialYear);
			}

		}

		return [$cFinancialYear, $cConfiguration];

	}

	public static function buildLotJournals(array $journals, array $input): array {

		$cJournalCodeCreated = new \Collection();

		foreach($journals as $key => $journal) {

			if((self::getAnswer($input, 'journaux', $key) ?? '') !== 'create') {
				continue;
			}

			$wrapper = 'journaux['.$key.']';

			$eJournalCode = new \journal\JournalCode();
			$eJournalCode->build(['name', 'code'], ['name' => $journal['label'], 'code' => $journal['codeCreated']], new \PropertyList()->setWrapper(fn() => $wrapper));
			$cJournalCodeCreated[$key] = $eJournalCode;

		}

		$cJournalCode = \journal\JournalCodeLib::deferred();
		$journalChoices = [];

		foreach($journals as $key => $journal) {

			$value = self::getAnswer($input, 'journaux', $key) ?? '';

			if($value === 'create') {
				$journalChoices[$key] = $cJournalCodeCreated[$key];
			} else if(str_starts_with($value, 'create:') and $cJournalCodeCreated->offsetExists(substr($value, 7))) {
				$journalChoices[$key] = $cJournalCodeCreated[substr($value, 7)];
			} else if(ctype_digit($value) and $cJournalCode->offsetExists((int)$value)) {
				$journalChoices[$key] = $cJournalCode[(int)$value];
			} else {
				\Fail::log('Import::journal.check', wrapper: 'journaux['.$key.']');
			}

		}

		return [$cJournalCodeCreated, $journalChoices];

	}

	public static function buildLotAccounts(array $accounts, array $input): array {

		$accountChoices = [];

		foreach($accounts as $key => $account) {

			$value = self::getAnswer($input, 'comptes', $key) ?? '';

			if($value === '') {
				\Fail::log('Import::account.check', wrapper: 'comptes['.$key.']');
			} else if(\account\AccountLabelLib::isFromClass(preg_replace('/[^0-9.]+/', '', $account['number']), $value) === FALSE) {
				\Fail::log('Import::accountNotCorresponding', wrapper: 'comptes['.$key.']');
			} else {
				$accountChoices[$key] = $value;
			}

		}

		return $accountChoices;

	}

	public static function buildLotPayments(\structure\Structure $eStructure, array $payments, array $input): array {

		$cMethod = \payment\MethodLib::getByStructure($eStructure, FALSE);
		$paymentChoices = [];

		foreach($payments as $key => $payment) {

			$value = self::getAnswer($input, 'paiements', $key) ?? '';

			if(ctype_digit($value) and $cMethod->offsetExists((int)$value)) {
				$paymentChoices[$key] = $cMethod[(int)$value];
			} else {
				\Fail::log('Import::payment.check', wrapper: 'paiements['.$key.']');
			}

		}

		return $paymentChoices;

	}

	/**
	 * Les réponses de l'étape Tiers, groupe par groupe du serveur : une clé postée qui n'en désigne
	 * aucun n'est pas lue. « Créer » bâtit le nom proposé, que la structure ne saisit pas : il est déjà
	 * coupé à la longueur du nom (getLotThirdParties()), et un nom refusé l'est ici, au lancement,
	 * plutôt que dans la file. Rien ne s'écrit, comme dans buildLot().
	 *
	 * @return array<string, array{nom: string, id: ?int}> par groupe rattaché ou créé
	 */
	public static function buildLotThirdParties(array $thirdParties, array $input): array {

		$attached = self::getLotThirdPartiesAttached($thirdParties, $input);
		$choices = [];

		foreach($thirdParties as $key => $group) {

			$value = self::getAnswer($input, 'tiers', $key) ?? '';

			if($value === 'attach') {

				if(isset($attached[$key])) {
					$choices[$key] = ['nom' => $attached[$key]['name'], 'id' => $attached[$key]['id']];
				} else {
					\Fail::log('Import::thirdParty.attach', wrapper: 'tiersExistant['.$key.']');
				}

			} else if($value === 'create' and $group['isSameName'] === FALSE) {

				// build() ne fait que juger le nom, déjà coupé et sans espace autour : un refus fait échouer
				// tout le lancement, et le nom gardé est celui du groupe. Son contrôle `duplicate` lit la base
				// une fois par groupe, sur l'index UNIQUE du nom : il est gardé parce que build() est le seul
				// juge du nom, et qu'un tiers du même nom a pu naître depuis l'affichage de l'étape. Les groupes
				// sont bornés par FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX.
				$eThirdParty = new \thirdParty\ThirdParty();
				$eThirdParty->build(['name'], ['name' => $group['name']], new \PropertyList()->setWrapper(fn() => 'tiers['.$key.']'));

				$choices[$key] = ['nom' => $group['name'], 'id' => NULL];

			} else if($value !== 'none') {
				\Fail::log('Import::thirdParty.check', wrapper: 'tiers['.$key.']');
			}

		}

		return $choices;

	}

	/**
	 * L'étape Banque, caisse est recalculée à l'envoi : quand elle apparaît après l'affichage du tunnel,
	 * par une opération bancaire arrivée en attente ou un exercice créé dans un autre onglet, le
	 * formulaire envoyé n'a pas sa question. Le lancement rouvre alors le tunnel sur elle, sans message,
	 * au lieu de la refuser (décidé le 2026-11-24).
	 *
	 * @param array $bank les exercices de getLotBank()
	 */
	public static function isBankStepAppeared(array $bank, array $input): bool {

		return (
			$bank !== [] and
			array_key_exists('rapprochement', $input) === FALSE
		);

	}

	/**
	 * La réponse de l'étape Banque, caisse. Un lot sans l'étape ne demande rien. Le formulaire porte
	 * toujours l'un des deux choix : une réponse absente ou d'une autre forme est refusée, et rien n'est
	 * écrit, comme dans buildLot(). Le refus n'a pas de texte dans AlertUi (décidé le 2026-11-24) : sur
	 * l'étape affichée, « oui » est posé d'avance, et seul un envoi forgé l'atteint. Une étape apparue
	 * après l'affichage ne passe pas par ici (isBankStepAppeared()).
	 *
	 * @param array $bank les exercices de getLotBank()
	 */
	public static function buildLotBank(array $bank, array $input): bool {

		if($bank === []) {
			return FALSE;
		}

		$answer = self::getBankAnswer($input);

		if($answer === NULL) {
			\Fail::log('Import::bank.check', wrapper: 'rapprochement');
			return FALSE;
		}

		return $answer;

	}

	/**
	 * @param list<string> $steps les étapes que le lot a eues (getLotSteps()), que l'avancement marque faites
	 */
	/**
	 * @param array<int, string> $bankAccounts le numéro que chaque banque prend (buildLotBankAccounts())
	 */
	public static function importLot(\Collection $cImport, \Collection $cJournalCode, \Collection $cFinancialYear, \Collection $cConfiguration = new \Collection(), array $steps = [], array $bankAccounts = []): void {

		Import::model()->beginTransaction();

			// getLot() a lu le lot hors transaction. Deux « Importer » envoyés ensemble depuis deux onglets
			// l'ont lu tous deux, et chacun créerait les exercices et les journaux : le lot se relit donc
			// sous verrou, et le second envoi, qui attend le premier, ne trouve plus ses fichiers en attente
			// de réponse. Rien n'est encore écrit dans la transaction, commit() ne fait que rendre le verrou.
			$nImportLocked = Import::model()
				->select('id')
				->whereId('IN', $cImport->getIds())
				->whereStatus(Import::FEEDBACK_REQUESTED)
				->option('for-update')
				->getCollection()
				->count();

			if($nImportLocked !== $cImport->count()) {
				Import::model()->commit();
				throw new \FailAction('financialYear\Import::lot.changed');
			}

			foreach($cConfiguration as $startDate => $eConfiguration) {
				\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $startDate, $cFinancialYear[$startDate]['endDate']);
			}

			// Avant les exercices que le lot crée, qui reprennent le plan avec le compte de la banque, et avant les
			// écritures des FEC : la banque emporte les siennes sur ce compte (BankAccountLib::update())
			// Ce que l'écran de fin d'import dira de chaque banque qui change de numéro (getLastDone())
			$numbers = [];

			if($bankAccounts !== []) {

				$eFinancialYearLast = FinancialYearLib::getLastOpen();

				foreach($bankAccounts as $bankAccountId => $class) {

					$eBankAccount = \bank\BankAccount::model()
						->select(\bank\BankAccount::getSelection())
						->whereId($bankAccountId)
						->get();

					\bank\BankAccountLib::createAccountClass($eBankAccount, $class, $eFinancialYearLast);

					$numbers[] = [
						'bankAccount' => $eBankAccount['id'],
						'before' => $eBankAccount['accountNumber'],
						'after' => $class,
						'moved' => \bank\BankAccountLib::getOperationsMoved($eBankAccount, $eBankAccount['accountNumber'])->count(),
					];

					$eBankAccount['accountNumber'] = $class;

					\bank\BankAccountLib::update($eBankAccount, ['accountNumber']);

				}

			}

			foreach($cJournalCode as $eJournalCode) {
				\journal\JournalCodeLib::create($eJournalCode);
			}

			foreach($cFinancialYear as $eFinancialYear) {
				FinancialYearLib::create($eFinancialYear);
			}

			$importIds = $cImport->getIds();

			foreach($cImport as $eImport) {

				foreach($eImport['rules']['journaux'] as $code => $rule) {
					if($rule['journalCode'] instanceof \journal\JournalCode) {
						$eImport['rules']['journaux'][$code]['journalCode'] = $rule['journalCode']->extracts(['id']);
					}
				}

				$eImport['rules']['numeros'] = $numbers;

				// Ce que l'avancement relit à chaque sonde sans charger le fichier (getProgress())
				$eImport['rules']['lancement'] = [
					'etapes' => $steps,
					'lot' => $importIds,
					'lignes' => $eImport['lines'],
				];

				$eImport['financialYear'] = $eImport['isCreated'] ? $cFinancialYear[$eImport['eFinancialYearTarget']['startDate']] : $eImport['eFinancialYearTarget'];

				$eImport['status'] = Import::WAITING;

				if($eImport['warningResume']) {
					$eImport['warningResumeAction'] = TRUE;
				}

				$eImport['updatedAt'] = new \Sql('NOW()');

				Import::model()
					->select(['rules', 'financialYear', 'financialYearStatus', 'openingAction', 'warningResumeAction', 'status', 'updatedAt'])
					->update($eImport);

			}

		Import::model()->commit();

	}

	public static function getTarget(string $date): array {

		$eFinancialYear = FinancialYearLib::getByDate($date);

		if($eFinancialYear->notEmpty()) {
			return [$eFinancialYear, $eFinancialYear];
		}

		$missing = FinancialYearLib::getMissingDates($date);

		if($missing === NULL or $missing === []) {
			return [new FinancialYear(), new FinancialYear()];
		}

		$cFinancialYear = FinancialYearLib::getAll();
		$eFinancialYearNeighbour = ($date > $cFinancialYear->first()['endDate']) ? $cFinancialYear->first() : $cFinancialYear->last();

		$dates = array_find($missing, fn($dates) => $date >= $dates['startDate'] and $date <= $dates['endDate']);

		return [new FinancialYear($dates), $eFinancialYearNeighbour];

	}

	private static function addProblem(array &$problems, string $code, array $arguments = []): void {

		$problems[$code] ??= ['count' => 0, 'items' => []];
		$problems[$code]['count']++;

		if(count($problems[$code]['items']) < self::PROBLEMS_LIMIT) {
			$problems[$code]['items'][] = $arguments;
		}

	}

	private static function convertEncoding(string $content): string {

		$encoding = mb_detect_encoding($content, ['UTF-8', 'UTF-16', 'ISO-8859-1']);

		if(in_array($encoding, ['UTF-16', 'ISO-8859-1'])) {
			$content = iconv($encoding, 'UTF-8', $content);
		}

		// Un fichier peut être globalement en UTF-8 et porter quelques octets orphelins : un logiciel
		// qui tronque ses libellés en octets coupe au milieu d'un caractère accentué. mb_detect_encoding()
		// le donne alors pour de l'UTF-8, la conversion ci-dessus ne s'applique pas, et c'est MySQL qui
		// refuse la colonne `content` — l'import meurt sur une erreur SQL qui ne dit rien du fichier.
		// Vu sur un FEC de 2022 dont deux libellés s'arrêtaient sur le premier octet d'un « è ».
		if(mb_check_encoding($content, 'UTF-8') === FALSE) {
			$content = iconv('UTF-8', 'UTF-8//IGNORE', $content);
		}

		// Un accent encodé deux fois en UTF-8 s'écrit « Ã© » pour « é » : c'est ce que sort LAURUX. Il se
		// ramène paire par paire, parce que le même fichier coupe ses libellés à longueur fixe et laisse
		// des « Ã » orphelins, qui rendraient invalide une conversion du fichier entier. Aucun texte
		// français n'écrit « Ã » ni « Â » devant un caractère de U+0080 à U+00BF.
		$content = preg_replace_callback(
			'/[\x{C2}\x{C3}][\x{80}-\x{BF}]/u',
			fn(array $match) => mb_convert_encoding($match[0], 'ISO-8859-1', 'UTF-8'),
			$content
		);

		return $content;

	}

	public static function extractFirstDate(string $content, string $delimiter): ?string {

		$lines = self::getContentLines($content);
		array_shift($lines);

		$first = NULL;

		foreach($lines as $line) {

			$value = trim(explode($delimiter, $line)[\preaccounting\FecLib::FEC_COLUMN_DATE] ?? '');

			if($value === '') {
				continue;
			}

			$date = substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);

			if($first === NULL or $date < $first) {
				$first = $date;
			}

		}

		return $first;

	}

	public static function countOpening(string $content, string $delimiter, string $firstDay): int {

		$lines = self::getContentLines($content);
		array_shift($lines);

		return count(array_filter($lines, fn($line) => self::isANouveau(explode($delimiter, $line), $firstDay)));

	}

	/**
	 * Les lignes de banque d'un fichier, hors à-nouveaux : celles que le rapprochement peut lier à une
	 * opération bancaire de l'exercice. Un à-nouveau de banque porte un solde, pas un mouvement.
	 */
	public static function countBankLines(string $content, string $delimiter, string $firstDay): int {

		$count = 0;

		foreach(self::extractLines($content, $delimiter) as $line) {

			if(
				str_starts_with($line[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::BANK_ACCOUNT_CLASS) and
				self::isANouveau($line, $firstDay) === FALSE
			) {
				$count++;
			}

		}

		return $count;

	}

	public static function countLines(string $content): int {

		$lines = self::getContentLines($content);
		array_shift($lines);

		return count(array_filter($lines, fn($line) => trim($line) !== ''));

	}

	/**
	 * Le total du fichier, jugé comme celui du dépôt (extractBalance()). Il ne forme pas les écritures, que
	 * leur date sépare : getLot() l'appelle aussi sur un fichier d'avant le refus d'une date vide.
	 */
	public static function isBalanced(Import $e): bool {

		$net = 0.0;

		foreach(self::extractLines($e['content'], self::extractDelimiter($e['content'])) as $cols) {
			$net += self::getNet($cols);
		}

		return (round($net, 2) === 0.0);

	}

	/**
	 * Le montant qu'une ligne du fichier écrit, débit moins crédit arrondi au centime, comme treatImport()
	 * forme celui de chaque opération.
	 */
	private static function getNet(array $cols): float {

		return round($cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT] - $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT], 2);

	}

	/**
	 * Les colonnes se résolvent une fois par fichier, extractLineElements() les résolvant à chaque ligne
	 * (1,5 s pour un FEC de 20 000 lignes). Le compte reste tel que le fichier l'écrit, sans le pad() de
	 * extractLineElements() : ramené à huit caractères, un compte à dix chiffres ne se rapproche plus de
	 * celui d'un tableau d'immobilisations.
	 *
	 * @return \Generator<array<int, string|float>>
	 */
	public static function extractLines(string $content, string $delimiter): \Generator {

		$lines = self::getContentLines($content);
		$headerCols = explode($delimiter, array_shift($lines));
		$headerModel = self::extractModel($headerCols);

		$indexes = [
			\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE,
			\preaccounting\FecLib::FEC_COLUMN_JOURNAL_TEXT,
			\preaccounting\FecLib::FEC_COLUMN_NUMBER,
			\preaccounting\FecLib::FEC_COLUMN_DATE,
			\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL,
			\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION,
			\preaccounting\FecLib::FEC_COLUMN_DEBIT,
			\preaccounting\FecLib::FEC_COLUMN_CREDIT,
		];

		$columns = [];

		foreach($indexes as $index) {
			$columns[$index] = self::findCol($index, $headerCols, $headerModel);
		}

		$toFloat = fn(string $amount) => (float)str_replace(',', '.', self::normalizeAmount($amount));

		foreach($lines as $line) {

			if(trim($line) === '') {
				continue;
			}

			$cols = explode($delimiter, $line);

			$read = fn(int $index) => trim(($columns[$index] === NULL) ? '' : ($cols[$columns[$index]] ?? ''));

			$first = $toFloat($read(\preaccounting\FecLib::FEC_COLUMN_DEBIT));
			$second = $read(\preaccounting\FecLib::FEC_COLUMN_CREDIT);

			[$debit, $credit] = match($headerModel) {
				FecLib::HEADER_MODEL_DEBIT_CREDIT => [$first, $toFloat($second)],
				FecLib::HEADER_MODEL_MONTANT_SENS => in_array(mb_strtoupper($second), FecLib::HEADER_SENS_CREDIT, TRUE) ? [0.0, $first] : [$first, 0.0],
			};

			yield [
				\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE => $read(\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE),
				\preaccounting\FecLib::FEC_COLUMN_JOURNAL_TEXT => $read(\preaccounting\FecLib::FEC_COLUMN_JOURNAL_TEXT),
				\preaccounting\FecLib::FEC_COLUMN_NUMBER => $read(\preaccounting\FecLib::FEC_COLUMN_NUMBER),
				\preaccounting\FecLib::FEC_COLUMN_DATE => $read(\preaccounting\FecLib::FEC_COLUMN_DATE),
				\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL => $read(\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL),
				\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION => $read(\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION),
				\preaccounting\FecLib::FEC_COLUMN_DEBIT => $debit,
				\preaccounting\FecLib::FEC_COLUMN_CREDIT => $credit,
			];

		}

	}

	/**
	 * L'écriture à laquelle appartient une ligne du fichier, que treatImport() traduit en un hash. Un
	 * cabinet peut numéroter par journal, donc le numéro seul réunit des écritures de journaux
	 * différents ; un FEC provisoire peut n'en porter aucun, et c'est alors la date qui les sépare.
	 *
	 * Le contrôle du dépôt (extractBalance()) et celui de la reprise, qui regroupe les lignes en
	 * base par hash (FecVerifyLib::verifyEntries()), ne comptent les mêmes écritures que tant que cette
	 * méthode est la seule à former la clé.
	 */
	public static function getEntryKey(string $journalCode, string $number, string $date): string {

		return $journalCode.'|'.$number.($number === '' ? '|'.$date : '');

	}

	/**
	 * L'équilibre du fichier, en un passage sur ses lignes : ses écritures dont le débit et le crédit
	 * diffèrent, dans l'ordre du fichier, le nombre de ses écritures, et deux totaux, celui du fichier et
	 * celui de ses à-nouveaux au premier jour $firstDay de l'exercice visé (isANouveau()).
	 *
	 * Le net d'un total se forme ligne par ligne, arrondi au centime, comme treatImport() écrit chaque
	 * ligne : c'est lui qui décide, parce que ce sont ces montants que la comptabilité recevra. Un fichier
	 * à trois décimales (0,005 et 0,005 au débit, 0,01 au crédit) est juste en montants bruts et écrit
	 * 0,01 d'écart. Le débit et le crédit d'une écriture et d'un total restent les sommes brutes, au
	 * centime, celles que le logiciel d'origine affiche.
	 *
	 * La date passe au format de la base avant de former la clé d'une écriture, comme dans treatImport() :
	 * read(), et getLot() pour un fichier déposé avant le contrôle, ne l'appellent qu'après checkFormat(),
	 * qui refuse une date d'écriture vide ou mal formée.
	 *
	 * @return array{
	 *   unbalanced: list<array{journal: string, number: string, date: string, debit: float, credit: float}>,
	 *   entries: int,
	 *   total: array{debit: float, credit: float, net: float},
	 *   opening: array{debit: float, credit: float, net: float}
	 * }
	 */
	public static function extractBalance(string $content, string $delimiter, ?string $firstDay = NULL): array {

		$entries = [];
		$totals = [
			'total' => ['debit' => 0.0, 'credit' => 0.0, 'net' => 0.0],
			'opening' => ['debit' => 0.0, 'credit' => 0.0, 'net' => 0.0],
		];

		foreach(self::extractLines($content, $delimiter) as $cols) {

			$journal = $cols[\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE];
			$number = $cols[\preaccounting\FecLib::FEC_COLUMN_NUMBER];
			$date = \preaccounting\FecLib::toDate($cols[\preaccounting\FecLib::FEC_COLUMN_DATE]);
			$debit = $cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT];
			$credit = $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT];

			$key = self::getEntryKey($journal, $number, $date);

			$entries[$key] ??= ['journal' => $journal, 'number' => $number, 'date' => $date, 'debit' => 0.0, 'credit' => 0.0];
			$entries[$key]['debit'] += $debit;
			$entries[$key]['credit'] += $credit;

			$scopes = ($firstDay !== NULL and self::isANouveau($cols, $firstDay)) ? ['total', 'opening'] : ['total'];

			foreach($scopes as $scope) {
				$totals[$scope]['debit'] += $debit;
				$totals[$scope]['credit'] += $credit;
				$totals[$scope]['net'] += self::getNet($cols);
			}

		}

		$unbalanced = [];

		foreach($entries as $entry) {

			if(round($entry['debit'] - $entry['credit'], 2) !== 0.0) {

				$entry['debit'] = round($entry['debit'], 2);
				$entry['credit'] = round($entry['credit'], 2);

				$unbalanced[] = $entry;

			}

		}

		foreach($totals as $scope => $total) {
			$totals[$scope] = array_map(fn(float $amount) => round($amount, 2), $total);
		}

		return [
			'unbalanced' => $unbalanced,
			'entries' => count($entries),
		] + $totals;

	}

	/**
	 * Les contrôles du dépôt rangés dans les règles de l'import : le contenu ne change plus après read(),
	 * ils se calculent donc une fois. Les écritures déséquilibrées demandent une réponse à la structure,
	 * et seules les premières sont détaillées, comme les problèmes d'un fichier refusé. Le nombre
	 * d'écritures sert aux chiffres de l'étape Déposer ; NULL pour un fichier que le repli de getLot()
	 * ne sait pas lire.
	 */
	private static function formatControls(array $unbalanced, ?int $entries): array {

		return [
			'desequilibrees' => [
				'count' => count($unbalanced),
				'items' => array_slice($unbalanced, 0, self::PROBLEMS_LIMIT),
			],
			'ecritures' => $entries,
		];

	}

	/**
	 * Un export de OTF ne s'importe pas comme un FEC : ses ventes passent en comptabilité par
	 * « Importer les ventes », qui les marque, là où l'import FEC les doublerait sans que rien ne les
	 * relie à leur source. FecLib::getFilename() nomme l'export hors exercice clos d'un horodatage à
	 * 14 chiffres, et FecLib::getHeader() a écrit MontantDevise|IDevise jusqu'au 30/09/2026.
	 */
	public static function isExport(string $filename, string $content): bool {

		return (
			preg_match('/^(\d{9})?FEC\d{14}(\D|$)/', $filename) === 1 or
			preg_match('/MontantDevise.IDevise/', first(self::getContentLines($content))) === 1
		);

	}

	/**
	 * Article A. 47 A-1 du LPF : seules les premières colonnes sont imposées, dans l'ordre, celles qui
	 * suivent sont libres (VII 1°), et un montant se signe au premier ou au dernier caractère (XII 2°).
	 */
	public static function checkFormat(string $content, string $delimiter): array {

		$problems = [];

		if(in_array($delimiter, ["\t", '|'], TRUE) === FALSE) {
			self::addProblem($problems, 'content.delimiter');
			return $problems;
		}

		$lines = self::getContentLines($content);
		array_shift($lines);

		$columns = self::getHeaderColumns($content, $delimiter);

		$mandatory = self::getMandatoryColumns($columns);

		$expected = match(self::extractModel($mandatory)) {
			FecLib::HEADER_MODEL_DEBIT_CREDIT => FecLib::getHeader(FALSE),
			FecLib::HEADER_MODEL_MONTANT_SENS => FecLib::getOtherHeader(FALSE),
		};

		foreach($mandatory as $position => $column) {

			if($column !== $expected[$position]) {
				self::addProblem($problems, 'header.column', [$position + 1, $column, $expected[$position]]);
			}

		}

		if(count($mandatory) < count($expected)) {
			self::addProblem($problems, 'header.count', [count($columns), count($expected)]);
		}

		if($problems !== []) {
			return $problems;
		}

		$dates = array_intersect($columns, FecLib::HEADER_DATES);
		$amounts = array_intersect($columns, FecLib::HEADER_AMOUNTS);
		$sens = array_search('Sens', $mandatory, TRUE);

		foreach($lines as $index => $line) {

			if(trim($line) === '') {
				continue;
			}

			// Une ligne peut s'arrêter avant l'en-tête : un logiciel n'écrit pas toujours les zones vides de queue.
			$values = array_pad(explode($delimiter, $line), count($columns), '');
			$number = $index + 2;

			foreach($dates as $position => $name) {

				$value = trim($values[$position]);

				// Les autres dates sont vides quand l'écriture n'a pas de pièce, de lettrage ou de validation,
				// mais une ligne sans date d'écriture ne peut pas être écrite dans un exercice.
				if($value === '' and $name === 'EcritureDate') {
					self::addProblem($problems, 'content.dateEmpty', [$number]);
					continue;
				}

				if(
					$value !== '' and (
						preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $match) !== 1 or
						checkdate((int)$match[2], (int)$match[3], (int)$match[1]) === FALSE
					)
				) {
					self::addProblem($problems, 'content.date', [$number, $name, $value]);
				}

			}

			foreach($amounts as $position => $name) {

				$value = trim($values[$position]);

				if($value !== '' and preg_match('/^([+-]?\d+(,\d+)?|\d+(,\d+)?[+-])$/', $value) !== 1) {
					self::addProblem($problems, 'content.amount', [$number, $name, $value]);
				}

			}

			if(
				$sens !== FALSE and
				in_array(trim($values[$sens]), FecLib::HEADER_SENS_VALUES, TRUE) === FALSE
			) {
				self::addProblem($problems, 'content.sens', [$number, trim($values[$sens])]);
			}

		}

		return $problems;

	}

	/**
	 * La période réellement couverte par un FEC.
	 *
	 * Un import peut n'apporter qu'une partie de l'exercice — mesuré sur la copie de production :
	 * trois structures avec un import abouti, couvrant respectivement un, trois et onze mois d'un
	 * exercice de douze. Le statut « terminé » dit que le traitement a réussi, pas que le fichier
	 * portait l'année entière, et rien d'autre ne le disait.
	 *
	 * Les à-nouveaux sont écartés : datés du premier jour, ils feraient croire à une couverture
	 * démarrant à l'ouverture alors qu'ils ne font que reporter le passé. Un fichier qui ne porte que
	 * des à-nouveaux, le bilan d'ouverture qu'un cabinet remet avant toute autre saisie, couvre alors ce
	 * seul premier jour $firstDay, où treatImport() les écrit : read() l'accepte, et l'écran qui dit ce
	 * que l'import écrira lit sa période.
	 *
	 * Rend [NULL, NULL] si le fichier est illisible ou ne porte aucune écriture datée.
	 *
	 * @return array{0: ?string, 1: ?string} première et dernière date, au format Y-m-d
	 */
	public static function extractPeriod(string $content, string $firstDay): array {

		$delimiter = self::extractDelimiter($content);

		if($delimiter === NULL) {
			return [NULL, NULL];
		}

		$min = NULL;
		$max = NULL;
		$hasOpening = FALSE;
		$isHeader = TRUE;

		foreach(self::getContentLines($content) as $line) {

			if($isHeader) {
				$isHeader = FALSE;
				continue;
			}

			if(trim($line) === '') {
				continue;
			}

			$cols = explode($delimiter, $line);

			if(count($cols) <= \preaccounting\FecLib::FEC_COLUMN_DATE) {
				continue;
			}

			if(self::isANouveau($cols, $firstDay)) {
				$hasOpening = TRUE;
				continue;
			}

			$raw = trim((string)($cols[\preaccounting\FecLib::FEC_COLUMN_DATE] ?? ''));

			if($raw === '') {
				continue;
			}

			$time = strtotime($raw);

			// Une date que strtotime ne sait pas lire rendrait FALSE, que date() daterait de 1970 et
			// qui écraserait le minimum réel.
			if($time === FALSE) {
				continue;
			}

			$date = date('Y-m-d', $time);

			if($min === NULL or $date < $min) {
				$min = $date;
			}

			if($max === NULL or $date > $max) {
				$max = $date;
			}

		}

		if($min === NULL and $hasOpening) {
			return [$firstDay, $firstDay];
		}

		return [$min, $max];

	}

	/**
	 * Plusieurs imports peuvent légitimement se succéder sur un même exercice, un FEC pouvant n'en
	 * couvrir qu'une partie. Mais réimporter le MÊME fichier double silencieusement toutes ses
	 * écritures : une reprise rejouée par mégarde a produit 2 510 lignes là où le fichier en portait
	 * 1 255. La comparaison porte sur le contenu et non sur le nom, un cabinet qui régénère un FEC
	 * corrigé gardant le même nom de fichier. Elle vaut aussi contre un import que la file n'a pas
	 * encore écrit, ou qui attend l'utilisateur : il écrira ses lignes plus tard. Un import annulé,
	 * refusé ou retiré ne laisse aucune écriture, et son fichier se redépose.
	 *
	 * Un exercice vide désigne celui qui reste à créer : le même contenu portant les mêmes dates, les
	 * imports sans exercice qui le portent visent le même.
	 */
	public static function isDuplicate(FinancialYear $eFinancialYear, string $content): bool {

		return Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereContent($content)
			->whereStatus('NOT IN', [Import::CANCELLED, Import::REFUSED_INTERNAL, Import::WITHDRAWN])
			->exists();

	}

	/**
	 * Les dates des lignes hors de l'exercice, à-nouveaux compris : treatImport() écarte ces lignes
	 * une à une, et le fichier s'importerait amputé sans que rien ne le dise.
	 *
	 * @return list<string> une date par ligne, au format Y-m-d
	 */
	public static function extractDatesOutside(string $content, string $delimiter, FinancialYear $eFinancialYear): array {

		$lines = self::getContentLines($content);
		array_shift($lines);

		$dates = [];

		foreach($lines as $line) {

			$value = trim(explode($delimiter, $line)[\preaccounting\FecLib::FEC_COLUMN_DATE] ?? '');

			if($value === '') {
				continue;
			}

			$date = substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);

			if(FinancialYearLib::isDateInFinancialYear($date, $eFinancialYear) === FALSE) {
				$dates[] = $date;
			}

		}

		return $dates;

	}

	public static function isANouveau(array $line, string $firstDay): bool {

		if(date('Y-m-d', strtotime($line[\preaccounting\FecLib::FEC_COLUMN_DATE] ?? '')) !== $firstDay) {
			return FALSE;
		}

		// Vérification sur les codes journaux habituels d'à nouveau
		$journalCode = mb_strtoupper(trim((string)($line[\preaccounting\FecLib::FEC_COLUMN_JOURNAL_CODE] ?? '')));
		$openingJournalCodes = ['AN', 'ANO', 'ANOU', 'ANOUV', 'ONV', 'OUV', 'RAN', 'BIL', 'ODB'];

		if(in_array($journalCode, $openingJournalCodes, TRUE)) {
			return TRUE;
		}

		// Libellé du journal
		$journalText = mb_strtolower(trim((string)($line[\preaccounting\FecLib::FEC_COLUMN_JOURNAL_TEXT] ?? '')));

		foreach(['nouveau', 'bilan', 'ouverture', 'report'] as $pattern) {
			if($journalText !== '' and str_contains($journalText, $pattern)) {
				return TRUE;
			}
		}

		// Autre piste : chercher dans les colonnes de texte libre (mais risque de faux positif)
		/*$freeTextColumns = [
			$line[\preaccounting\FecLib::FEC_COLUMN_NUMBER] ?? '',
			$line[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT] ?? '',
			$line[\preaccounting\FecLib::FEC_COLUMN_DESCRIPTION] ?? '',
		];

		foreach($freeTextColumns as $column) {
			if(str_contains(mb_strtolower(trim((string)$column)), 'nouveau')) {
				return TRUE;
			}
		}*/

		return FALSE;

	}

	/**
	 * Cumul repris des comptes 28x et 139 présents dans l'à-nouveau du FEC, agrégé PAR CLASSE
	 * normalisée (AssetLib::getResumeAmount()). Sert au contrôle de réconciliation de la reprise des
	 * amortissements (contrôle B), avant que le FEC ne soit comptabilisé.
	 *
	 * @return array<string,float>
	 */
	public static function extractANouveauAmortizationByClass(string $content, string $firstDay): array {

		$delimiter = self::extractDelimiter($content);

		if($delimiter === NULL) {
			return [];
		}

		$byClass = [];

		foreach(self::extractLines($content, $delimiter) as $cols) {

			if(self::isANouveau($cols, $firstDay) === FALSE) {
				continue;
			}

			$account = $cols[\preaccounting\FecLib::FEC_COLUMN_ACCOUNT_LABEL];
			$debit = $cols[\preaccounting\FecLib::FEC_COLUMN_DEBIT];
			$credit = $cols[\preaccounting\FecLib::FEC_COLUMN_CREDIT];

			$amount = \asset\AssetLib::getResumeAmount($account, $debit, $credit);

			if($amount === NULL) {
				continue;
			}

			$class = \asset\AssetLib::normalizeAmortizationClass($account);
			$byClass[$class] = round(($byClass[$class] ?? 0) + $amount, 2);
		}

		return $byClass;
	}

	/**
	 * Découpe le contenu du FEC en lignes, en-tête compris.
	 *
	 * Un simple trim() sur le contenu entier n'irait pas : il emporterait aussi les tabulations
	 * terminales de la dernière ligne, dont les dernières colonnes (DateRglt, ModeRglt, NatOp) sont
	 * vides dans la plupart des FEC. La ligne se retrouve alors plus courte que l'en-tête et ces
	 * colonnes sont lues à un index qui n'existe pas.
	 */
	public static function getContentLines(string $content): array {

		$lines = preg_split('/\r\n|\r|\n/', $content);

		// Seules les lignes vides de queue sont écartées : une ligne vide au milieu du fichier
		// relève d'un fichier abîmé, autant qu'elle reste visible.
		while($lines !== [] and trim(end($lines)) === '') {
			array_pop($lines);
		}

		return $lines;

	}

	/**
	 * Un nom de colonne qui ne diffère de la norme que par la casse prend l'écriture de la norme :
	 * LAURUX écrit Journallib, credit et MontantDevise. La lecture des lignes ignore déjà la casse
	 * (findCol()), le contrôle du format et isInternal() comparent aux noms de la norme.
	 * Le BOM et le séparateur en fin de ligne n'ajoutent aucune zone : ISACOMPTA écrit les deux.
	 */
	public static function getHeaderColumns(string $content, string $delimiter): array {

		$header = preg_replace('/^\xEF\xBB\xBF/', '', first(self::getContentLines($content)) ?? '');
		$columns = array_map(fn($column) => trim($column), explode($delimiter, $header));

		if(end($columns) === '') {
			array_pop($columns);
		}

		$names = array_unique(array_merge(FecLib::getHeader(TRUE), FecLib::getOtherHeader(TRUE)));
		$standard = array_combine(array_map(mb_strtolower(...), $names), $names);

		return array_map(fn($column) => $standard[mb_strtolower($column)] ?? $column, $columns);

	}

	public static function getMandatoryColumns(array $columns): array {
		return array_slice($columns, 0, count(FecLib::getHeader(FALSE)));
	}

	public static function normalizeAmount(string $value): string {

		$value = trim($value);

		if(preg_match('/^(\d+(,\d+)?)([+-])$/', $value, $match) === 1) {
			return ($match[3] === '-' ? '-' : '').$match[1];
		}

		return $value;

	}

	public static function extractModel(array $header): string {

		$header = array_map(fn($col) => mb_strtolower(trim($col)), self::getMandatoryColumns($header));

		if(in_array('sens', $header)  and in_array('montant', $header)) {
			return FecLib::HEADER_MODEL_MONTANT_SENS;
		}

		return FecLib::HEADER_MODEL_DEBIT_CREDIT;
	}

	/**
	 * Le séparateur se lit entre les deux premières colonnes de l'en-tête, quelle que soit la façon
	 * dont elles sont écrites : guillemets, espaces ou casse. Le séparateur seul se juge ici, les noms
	 * de colonnes se jugent dans checkFormat(), qui nomme alors la colonne fautive. Exiger la forme
	 * exacte ici faisait refuser un fichier séparé par | avec le message du séparateur.
	 */
	public static function extractDelimiter(string $content): ?string {

		$header = preg_replace('/^\xEF\xBB\xBF/', '', first(self::getContentLines($content)) ?? '');

		if(preg_match('/journalcode["\' ]*([^"\' a-z0-9])["\' ]*journallib/i', $header, $matches) !== 1) {
			return NULL;
		}

		return $matches[1];
	}

	public static function findCol(int $headerIndex, array $cols, string $headerModel): ?int {

		if($headerModel === FecLib::HEADER_MODEL_DEBIT_CREDIT) {
			$header = FecLib::getHeader(TRUE);
		} else {
			$header = FecLib::getOtherHeader(TRUE);
		}
		$headerModel = array_map(fn($head) => mb_strtolower($head), $header);
		$cols = array_map(fn($head) => mb_strtolower(rtrim(trim($head))), $cols);
		$index = 0;
		$headerCol = $headerModel[$headerIndex];
		foreach($cols as $col) {
			if(str_contains($col, $headerCol)) {
				return $index;
			}
			$index++;
		}
		return NULL;
	}

	/**
	 * Les imports lancés et pas encore écrits, chacun avec sa phase (`phase`), son nombre de lignes et
	 * `cancellable`, puis les imports déjà écrits de leur lot, qui montrent la phase « Terminé » jusqu'à
	 * l'écriture du dernier. Les tâches se lisent pour les seuls ids lus dans la base de la structure.
	 *
	 * Le contenu du fichier ne se lit qu'à défaut : la page sonde toutes les deux secondes, et le nombre
	 * de lignes est posé au lancement (importLot()).
	 */
	public static function getProgress(\structure\Structure $eStructure): \Collection {

		$cImportProgress = Import::model()
			->select(['id', 'rules'])
			->whereStatus('IN', self::PROGRESS)
			->getCollection(NULL, NULL, 'id');

		if($cImportProgress->empty()) {
			return $cImportProgress;
		}

		$ids = $cImportProgress->getIds();

		// `lancement` n'est posé que par importLot() : un import repris en ligne de commande, ou lancé avant
		// que l'avancement ne le lise, n'en porte pas, et se lit alors sans lot et depuis son contenu.
		foreach($cImportProgress as $eImport) {

			$lancement = $eImport['rules']['lancement'] ?? NULL;

			if($lancement !== NULL) {
				$ids = array_merge($ids, $lancement['lot']);
			}

		}

		// Un import du lot écrit entre les deux lectures reste : il est DONE, comme ses voisins déjà écrits.
		$cImport = Import::model()
			->select(array_filter(Import::getSelection(), fn($property) => $property !== 'content'))
			->whereId('IN', array_unique($ids))
			->whereStatus('IN', array_merge(self::PROGRESS, [Import::DONE]))
			->sort(['startDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$cTask = \queue\TaskLib::getByElements($eStructure['id'], self::TREAT, $cImport->getIds());

		foreach($cImport as $eImport) {

			$eTask = $cTask->offsetExists($eImport['id']) ? $cTask[$eImport['id']] : new \queue\Task();
			$isWriting = (self::isTaskRunning($eTask) and \Cache::redis()->exists(self::getWritingKey($eStructure, $eImport)));

			$eImport['phase'] = self::getPhase($eImport, $eTask, $isWriting);
			$eImport['cancellable'] = (in_array($eImport['status'], self::CANCELLABLE) and self::isTaskRunning($eTask) === FALSE);

			$hasResumeDiscrepancies = (
				$eImport['phase'] === self::PHASE_CONFIRMATION and
				$eImport['warningResume'] and
				$eImport['warningResumeAction'] === NULL
			);

			$lancement = $eImport['rules']['lancement'] ?? NULL;

			$content = (
				$hasResumeDiscrepancies or
				$lancement === NULL
			) ? Import::model()->select('content')->whereId($eImport['id'])->get()['content'] : NULL;

			$eImport['lines'] = ($lancement === NULL) ? self::countLines($content) : $lancement['lignes'];

			// Les écarts de reprise d'amortissement, que l'utilisateur voit tant qu'il n'a pas dit quoi en
			// faire. Ils se lisent au premier jour de l'exercice que le dépôt a visé (read()), qui n'existe
			// pas encore quand l'import doit le créer. Le séparateur se relit dans le contenu, la colonne
			// revenant vide pour une tabulation (getLot()).
			if($hasResumeDiscrepancies) {

				$delimiter = self::extractDelimiter($content);

				if($eImport['financialYear']->notEmpty()) {
					$eFinancialYearTarget = $eImport['financialYear'];
				} else if($delimiter === NULL) {
					$eFinancialYearTarget = new FinancialYear();
				} else {
					$eFinancialYearTarget = self::getTarget(self::extractFirstDate($content, $delimiter))[0];
				}

				$eImport['resumeDiscrepancies'] = $eFinancialYearTarget->empty() ? [] : \asset\AssetLib::getResumeDiscrepancies(
					self::extractANouveauAmortizationByClass($content, $eFinancialYearTarget['startDate'])
				);

			}

		}

		return $cImport;

	}

	public static function isProgressing(\Collection $cImport): bool {

		return $cImport->find(fn($eImport) => in_array($eImport['phase'], self::PHASES_PROGRESSING))->notEmpty();

	}

	/**
	 * Une tâche RUNNING est celle d'une file qui a déjà lu l'import et l'écrit peut-être : un import WAITING
	 * le reste pendant toute la lecture du fichier (treatImport()).
	 */
	public static function isTaskRunning(\queue\Task $eTask): bool {

		return ($eTask->notEmpty() and $eTask['status'] === \queue\Task::RUNNING);

	}

	/**
	 * La phase d'un import, lue dans son statut et dans sa tâche de file. Un import resté en attente sans
	 * tâche à servir, ou à tâche FAILED, est arrêté : rien ne le reprendra. IN_PROGRESS ne dure que le temps
	 * de l'extraction des règles, sous une tâche RUNNING ; sans elle, c'est un traitement mort en route,
	 * que treatByTask() reporte jusqu'à l'abandon. NULL pour un import qui n'a pas d'avancement : celui du
	 * parcours, qui attend ses réponses, et ceux qui en sont sortis.
	 *
	 * @param bool $isWriting la clé de getWritingKey(), posée pendant la transaction de treatImport()
	 */
	public static function getPhase(Import $eImport, \queue\Task $eTask, bool $isWriting): ?string {

		return match($eImport['status']) {

			Import::CREATED, Import::WAITING, Import::FEEDBACK_TO_TREAT => self::isWaitingConfirmation($eImport) ?
				self::PHASE_CONFIRMATION :
				match($eTask->empty() ? NULL : $eTask['status']) {
					\queue\Task::PENDING => self::PHASE_WAITING,
					\queue\Task::RUNNING => $isWriting ? self::PHASE_WRITING : self::PHASE_READING,
					\queue\Task::FAILED, NULL => self::PHASE_STOPPED,
				},

			Import::IN_PROGRESS => self::isTaskRunning($eTask) ? self::PHASE_READING : self::PHASE_STOPPED,

			Import::DONE => self::PHASE_DONE,

			Import::FEEDBACK_REQUESTED, Import::CANCELLED, Import::REFUSED_INTERNAL, Import::WITHDRAWN => NULL,

		};

	}

	/**
	 * Un import lancé avant que ses questions ne se posent dans le parcours attend que l'utilisateur
	 * confirme quoi faire de ses à-nouveaux en doublon, puis de son écart de reprise d'amortissement.
	 */
	public static function isWaitingConfirmation(Import $eImport): bool {

		return (
			($eImport['warningOpening'] === TRUE and $eImport['openingAction'] === NULL and $eImport['warningOpeningAction'] !== TRUE) or
			($eImport['warningResume'] === TRUE and $eImport['warningResumeAction'] !== TRUE)
		);

	}

	public static function findAccount(\Collection $cAccount, string $account, string $accountLib, \Collection $cImport): ?string {

		// On regarde dans les imports précédents
		if($cImport->notEmpty()) {

			foreach($cImport as $eImport) {

				if(isset($eImport['rules']['comptes'][$account]) === FALSE) {
					continue;
				}

				// Les imports antérieurs à la bascule sur les numéros de compte stockent un id d'\account\Account
				// ({"account": {"id": 174}}) et non son numéro. Ces ids ont tous été régénérés depuis :
				// la règle ne désigne plus rien et on la traite comme absente, plutôt que de renvoyer un
				// tableau là où un numéro est attendu (TypeError qui laissait l'import bloqué en cours).
				if(
					is_string($eImport['rules']['comptes'][$account]['account'] ?? NULL) and
					$eImport['rules']['comptes'][$account]['label'] === $accountLib
				) {

					return $eImport['rules']['comptes'][$account]['account'];

				}
			}
		}

		// On remonte la hiérarchie du plan jusqu'à tomber sur un compte qui existe. Le FEC est presque
		// toujours plus détaillé que le plan : 5311000000 « CAISSE » pour un plan qui s'arrête à 531,
		// 6413100000 « REMUN THOMAS » pour un plan qui s'arrête à 6413, 401VERTYS pour un plan qui
		// s'arrête à 401. Ne retirer que les zéros terminaux ne suffit donc pas, il faut pouvoir
		// franchir un chiffre significatif.
		for($length = mb_strlen($account); $length >= self::ACCOUNT_MATCH_MIN_LENGTH; $length--) {

			$currentAccount = mb_substr($account, 0, $length);
			$eAccountFound = $cAccount->find(fn($e) => $e['class'] === $currentAccount, limit: 1, default: new \account\Account());
			if($eAccountFound->notEmpty()) {
				return $eAccountFound['class'];
			}

		}

		return NULL;

	}

	public static function findJournal(\Collection $cJournalCode, string $code, string $journalLib, \Collection $cImport): \journal\JournalCode {

		if($cImport->notEmpty()) {

			foreach($cImport as $eImport) {

				if(isset($eImport['rules']['journaux'][$code]) === FALSE) {
					continue;
				}

				if(
					$eImport['rules']['journaux'][$code]['label'] === $journalLib and
					isset($eImport['rules']['journaux'][$code]['journalCode']['id'])
				) {

					return \journal\JournalCodeLib::ask($eImport['rules']['journaux'][$code]['journalCode']['id']);

				}
			}
		}

		$cJournalCodeFiltered = $cJournalCode->find(fn($e) => $e['code'] === $code);

		if($cJournalCodeFiltered->empty()) {
			return new \journal\JournalCode();
		}

		return new \journal\JournalCode($cJournalCodeFiltered->first()->extracts(['id']));

	}

	/**
	 * Le séparateur se lit une fois par fichier, par l'appelant, avec extractDelimiter() : le relire ici
	 * redécoupait tout le contenu à chaque ligne, et la lecture d'un fichier croissait comme le carré
	 * de son nombre de lignes (mesuré le 2026-11-22 : 12 à 13 s sur 13 à 14 pour un fichier de 20 000 lignes).
	 */
	public static function extractLineElements(string $delimiter, string $line, array $headerCols, string $headerModel): array {

		$allElements = explode($delimiter, $line);

		if($headerModel === FecLib::HEADER_MODEL_DEBIT_CREDIT) {
			$header = FecLib::getHeader(FALSE);
		} else {
			$header = FecLib::getOtherHeader(FALSE);
		}

		$lineElements = [];

		// Une ligne peut compter moins de colonnes que l'en-tête : les colonnes de queue vides d'une
		// ligne (DateRglt, ModeRglt, NatOp) disparaissent dès que le contenu passe par un trim(), ce que
		// le framework fait sur toute propriété texte à l'hydratation. On lit donc à vide plutôt que sur
		// un index inexistant. Un logiciel à champs de longueur fixe complète chaque valeur par des
		// espaces (LAURUX écrit « 108000␣␣ ») : sans trim(), le compte, le libellé et la pièce entrent en
		// base avec leur bourrage, et le compte n'est plus ramené à huit chiffres par pad().
		$read = fn(int $headerIndex) => trim($allElements[self::findCol($headerIndex, $headerCols, $headerModel) ?? ''] ?? '');

		$amount = NULL;
		for($headerIndex = 0; $headerIndex < count($header); $headerIndex++) {

			if(mb_strtolower($header[$headerIndex]) === FecLib::HEADER_COL_MONTANT) {
				$amount = self::normalizeAmount($read($headerIndex));
			} else if(mb_strtolower($header[$headerIndex]) === FecLib::HEADER_COL_SENS) {
				if(in_array(mb_strtoupper(trim($read($headerIndex))), FecLib::HEADER_SENS_CREDIT, TRUE)) {
					$debit = '0,00';
					$credit = $amount;
				} else {
					$debit = $amount;
					$credit = '0,00';
				}
				$lineElements[$headerIndex - 1] = $debit;
				$lineElements[$headerIndex] = $credit;
			} else if(mb_strtolower($header[$headerIndex]) === FecLib::HEADER_COL_COMPTE_NUM) {
				$lineElements[] = \account\AccountLabelLib::pad(trim($read($headerIndex), '0'));
			} else if(in_array($header[$headerIndex], FecLib::HEADER_AMOUNTS, TRUE)) {
				$lineElements[] = self::normalizeAmount($read($headerIndex));
			} else {
				$lineElements[] = $read($headerIndex);
			}
		}

		// S'il manque des colonnes on les rajoute à NULL
		for($i = count($lineElements); $i < 21; $i++) {

			$lineElements[] = NULL;

		}

		return $lineElements;
	}

	/**
	 * Un fichier dont une ligne porte le numéro, la date et le montant hors taxes d'une facture ou d'une
	 * vente de la structure vient de OTF, même renommé : isExport() ne reconnaît que le nom d'origine.
	 * Mesuré le 30/09/2026 sur les 78 imports de la dev : les deux exports de OTF, chacun d'une structure, aucun
	 * des 76 FEC de cabinet.
	 *
	 * Les factures et les ventes de la période se lisent en deux requêtes et se comparent ici : une
	 * requête par ligne coûtait 5,7 s sur un FEC de 20 000 lignes, trop pour un contrôle au dépôt.
	 * Le contenu a passé checkFormat() : l'en-tête est celui de la norme, les dates et les montants aussi.
	 */
	public static function isInternal(\structure\Structure $eStructure, string $content, string $delimiter): bool {

		$lines = self::getContentLines($content);
		array_shift($lines);

		$columns = self::getHeaderColumns($content, $delimiter);
		$mandatory = self::getMandatoryColumns($columns);

		$positionPiece = array_search('PieceRef', $mandatory, TRUE);
		$positionDate = array_search('EcritureDate', $mandatory, TRUE);
		$positionSens = array_search('Sens', $mandatory, TRUE);
		$positionCredit = ($positionSens === FALSE) ? array_search('Credit', $mandatory, TRUE) : array_search('Montant', $mandatory, TRUE);

		$keys = [];

		foreach($lines as $line) {

			if(trim($line) === '') {
				continue;
			}

			$values = array_map(fn($value) => trim($value), array_pad(explode($delimiter, $line), count($columns), ''));

			if(
				$positionSens !== FALSE and
				in_array(mb_strtoupper($values[$positionSens]), FecLib::HEADER_SENS_CREDIT, TRUE) === FALSE
			) {
				continue;
			}

			$credit = (float)str_replace(',', '.', self::normalizeAmount($values[$positionCredit]));

			if($values[$positionPiece] === '' or $values[$positionDate] === '' or $credit === 0.0) {
				continue;
			}

			$date = substr($values[$positionDate], 0, 4).'-'.substr($values[$positionDate], 4, 2).'-'.substr($values[$positionDate], 6, 2);

			$keys[self::getInternalKey($values[$positionPiece], $date, $credit)] = $date;

		}

		if($keys === []) {
			return FALSE;
		}

		$from = min($keys);
		$to = max($keys);

		$cInvoice = \selling\Invoice::model()
			->select(['number', 'date', 'priceExcludingVat'])
			->whereStructure($eStructure)
			->whereDate('>=', $from)
			->whereDate('<=', $to)
			->getCollection();

		foreach($cInvoice as $eInvoice) {
			if(isset($keys[self::getInternalKey((string)$eInvoice['number'], $eInvoice['date'], (float)$eInvoice['priceExcludingVat'])])) {
				return TRUE;
			}
		}

		$cSale = \selling\Sale::model()
			->select(['document', 'deliveredAt', 'priceExcludingVat'])
			->whereStructure($eStructure)
			->whereDeliveredAt('>=', $from)
			->whereDeliveredAt('<=', $to)
			->whereDocument('!=', NULL)
			->getCollection();

		foreach($cSale as $eSale) {
			if(isset($keys[self::getInternalKey((string)$eSale['document'], $eSale['deliveredAt'], (float)$eSale['priceExcludingVat'])])) {
				return TRUE;
			}
		}

		return FALSE;

	}

	private static function getInternalKey(string $piece, string $date, float $amount): string {
		return $piece.'|'.$date.'|'.number_format($amount, 2, '.', '');
	}

	public static function extractRules(\structure\Structure $eStructure, Import $eImport, FinancialYear $eFinancialYearPlan): array {

		// Va se baser sur d'autres imports s'il en existe
		$cImport = Import::model()
			->select('rules')
			->whereId('!=', $eImport['id'] ?? NULL, if: $eImport->exists())
			->whereStatus(Import::DONE)
			->getCollection();

		$contentArray = self::getContentLines($eImport['content']);
		// On récupère les colonnes
		$header = array_shift($contentArray);
		$delimiter = self::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = self::extractModel($headerCols);

		$lines = $contentArray;
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYearPlan);
		$cJournalCode = \journal\JournalCodeLib::deferred();

		$journaux = [];
		$comptes = [];
		$paiements = [];

		foreach($lines as $line) {

			[
				$journalCode, $journalLib,
				$ecritureNum, $ecritureDate,
				$compteNum, $compteLib,
				$compAuxNum, $compAuxLib,
				$pieceRef, $pieceDate,
				$ecritureLib,
				$debit, $credit,
				$ecritureLet, $dateLet, $validDate,
				$montantDevise, $IDDevise,
				$dateRglt, $modeRglt, $natOp
			] = self::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			if($journalCode and $journalLib) {
				$journaux[$journalCode] ??= ['journalCode' => self::findJournal($cJournalCode, $journalCode, $journalLib, $cImport), 'label' => $journalLib, 'lines' => 0];
				$journaux[$journalCode]['lines']++;
			}

			if($compteNum and $compteLib) {
				$accountNumber = self::findAccount($cAccount, (string)$compteNum, $compteLib, $cImport);
				$comptes[$compteNum] = ['account' => $accountNumber, 'label' => $compteLib];
			}

			if($modeRglt) {
				$paiements[$modeRglt] = ['payment' => new \payment\Method(), 'label' => $modeRglt];
			}
		}

		return [
			'journaux' => $journaux,
			'comptes' => $comptes,
			'paiements' => $paiements,
			'libellesTiers' => self::extractThirdPartyLabels($eImport['content']),
		];
	}

	/**
	 * Le compte de chaque tiers d'un FEC, par compte collectif puis par code auxiliaire. Le numéro prend
	 * une forme que `ThirdParty::supplierAccountNumber.format` accepte, le collectif et cinq caractères
	 * (ABCONS → 401ABCON), et un code déjà repris garde le sien d'un exercice à l'autre.
	 *
	 * Un tiers ne porte qu'un numéro par collectif, et un cabinet peut en donner deux codes : 0AMA00 et
	 * 0GROUP pour GROUPAMA dans un même FEC d'une structure, 0AJP00 puis AJPIMM pour AJP IMMOBILIER d'un
	 * exercice à l'autre. Un code dont le libellé est déjà celui d'un tiers numéroté reprend donc ce
	 * numéro.
	 *
	 * @return array<string, array<string, array{account: string, label: string}>>
	 */
	public static function extractThirdParties(Import $eImport): array {

		// Les numéros de compte des tiers ne servent qu'en comptabilité à l'engagement
		if($eImport['financialYear']['accountingType'] !== FinancialYear::ACCRUAL) {
			return [];
		}

		$prefixes = array_values(\thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES);

		$cImport = Import::model()
			->select('rules')
			->whereId('!=', $eImport['id'])
			->whereStatus(Import::DONE)
			->getCollection();

		$tiersPrevious = [];
		$accountByLabel = [];
		$taken = [];

		// Un import antérieur à la composition des comptes de tiers n'en porte aucune règle
		foreach($cImport as $eImportPrevious) {
			foreach($eImportPrevious['rules']['tiers'] ?? [] as $prefix => $codes) {
				foreach($codes as $code => $rule) {
					$tiersPrevious[(string)$prefix][(string)$code] = $rule;
					$accountByLabel[(string)$prefix][self::getThirdPartyLabelKey($rule['label'])] = $rule['account'];
					$taken[$rule['account']] = TRUE;
				}
			}
		}

		$contentArray = self::getContentLines($eImport['content']);
		$header = array_shift($contentArray);
		$delimiter = self::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = self::extractModel($headerCols);

		$tiers = [];

		foreach($contentArray as $line) {

			[
				, ,
				, ,
				$compteNum, ,
				$compAuxNum, $compAuxLib
			] = self::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			if($compAuxNum === '') {
				continue;
			}

			$prefix = array_find($prefixes, fn($prefix) => str_starts_with($compteNum, $prefix));

			if($prefix === NULL or isset($tiers[$prefix][$compAuxNum])) {
				continue;
			}

			if(isset($tiersPrevious[$prefix][$compAuxNum])) {
				$tiers[$prefix][$compAuxNum] = $tiersPrevious[$prefix][$compAuxNum];
				continue;
			}

			$label = trim($compAuxLib) === '' ? $compAuxNum : trim($compAuxLib);
			$labelKey = self::getThirdPartyLabelKey($label);

			$accountNumber = $accountByLabel[$prefix][$labelKey] ?? self::getThirdPartyAccountNumberByName($prefix, $label);

			if($accountNumber === NULL) {
				$accountNumber = self::getThirdPartyAccountNumberFree($prefix, $compAuxNum, $taken);
				$taken[$accountNumber] = TRUE;
			}

			$accountByLabel[$prefix][$labelKey] = $accountNumber;

			$tiers[$prefix][$compAuxNum] = [
				'account' => $accountNumber,
				'label' => $label,
			];

		}

		return $tiers;

	}

	// ThirdParty::name est unique sous une collation insensible à la casse
	private static function getThirdPartyLabelKey(string $label): string {
		return mb_strtolower(trim($label));
	}

	private static function getThirdPartyAccountNumberByName(string $prefix, string $label): ?string {

		$property = array_search($prefix, \thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES, TRUE);

		$eThirdParty = \thirdParty\ThirdParty::model()
			->select([$property])
			->whereName($label)
			->where($property, '!=', NULL)
			->get();

		return $eThirdParty->empty() ? NULL : $eThirdParty[$property];

	}

	/**
	 * Un numéro porté par un tiers ou par un compte du plan, y compris un compte plus court que le journal
	 * complète par des 0, serait refusé par `ThirdParty::supplierAccountNumber.taken`, et un numéro qui en
	 * commence ou en prolonge un autre par `extends` : deux codes qui se rejoignent à cinq caractères se
	 * départagent par un chiffre final (0FERM0 → 4010FERM, 0FERMA → 4010FER1).
	 *
	 * Un cabinet peut écrire ses codes avec leur collectif devant (411CANON) : le collectif ne se répète pas, et
	 * le numéro reste celui du cabinet (411CANON, et non 411411CA).
	 */
	private static function getThirdPartyAccountNumberFree(string $prefix, string $compAuxNum, array $taken): string {

		$code = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($compAuxNum));

		if(str_starts_with($code, $prefix) and mb_strlen($code) > mb_strlen($prefix)) {
			$code = mb_substr($code, mb_strlen($prefix));
		}

		$code = str_pad(mb_substr($code, 0, 5), 5, '0');

		$isTaken = fn(string $accountNumber) => (
			isset($taken[$accountNumber]) or
			\thirdParty\ThirdPartyLib::isAccountNumberTaken($accountNumber) or
			\thirdParty\ThirdPartyLib::isAccountNumberOverlapping($accountNumber) or
			\account\Account::model()->whereClass('IN', \thirdParty\ThirdParty::getClassesCompletedTo($accountNumber))->exists()
		);

		$candidates = [$prefix.$code];

		for($suffix = 1; $suffix <= 999; $suffix++) {
			$candidates[] = $prefix.mb_substr($code, 0, 5 - mb_strlen((string)$suffix)).$suffix;
		}

		foreach($candidates as $accountNumber) {
			if($isTaken($accountNumber) === FALSE) {
				return $accountNumber;
			}
		}

		throw new \Exception('No free third party account number for '.$prefix.' '.$compAuxNum);

	}

	/**
	 * Une ligne qui porte un montant dans une devise nommée autre que l'euro. Un montant sans code de devise ne compte
	 * pas : un logiciel peut y recopier le montant en euros, et chaque ligne du fichier se dirait alors perdue.
	 */
	public static function isForeignCurrency(string $amount, string $currency): bool {

		\Filter::normalize('float', $amount);

		return (
			round((float)$amount, 2) !== 0.0 and
			$currency !== '' and
			mb_strtoupper($currency) !== 'EUR'
		);

	}

	/**
	 * Le mode de règlement d'une ligne, que extractLineElements() ne lit pas : il lit l'en-tête sans les colonnes de
	 * règlement (FecLib::getHeader(FALSE)), et rend ModeRglt à NULL sur toute ligne.
	 */
	public static function extractPaymentMode(string $delimiter, string $line, array $headerCols, string $headerModel): string {

		$header = match($headerModel) {
			FecLib::HEADER_MODEL_DEBIT_CREDIT => FecLib::getHeader(TRUE),
			FecLib::HEADER_MODEL_MONTANT_SENS => FecLib::getOtherHeader(TRUE),
		};
		$column = self::findCol(array_search('ModeRglt', $header, TRUE), $headerCols, $headerModel);

		if($column === NULL) {
			return '';
		}

		// Les colonnes de queue vides d'une ligne peuvent manquer, comme dans extractLineElements()
		return trim(explode($delimiter, $line)[$column] ?? '');

	}

	public static function getThirdPartyAccountNumber(array $tiers, string $compteNum, string $compAuxNum): ?string {

		foreach($tiers as $prefix => $codes) {

			if(str_starts_with($compteNum, (string)$prefix) and isset($codes[$compAuxNum])) {
				return $codes[$compAuxNum]['account'];
			}

		}

		return NULL;

	}

	/**
	 * @return \Collection<\thirdParty\ThirdParty> indexée par numéro de compte
	 */
	public static function createThirdParties(array $tiers): \Collection {

		$cThirdParty = new \Collection();

		foreach($tiers as $prefix => $codes) {

			$property = array_search((string)$prefix, \thirdParty\ThirdParty::ACCOUNT_NUMBER_PREFIXES, TRUE);

			foreach($codes as $rule) {

				$accountNumber = $rule['account'];

				$eThirdParty = \thirdParty\ThirdParty::model()
					->select(['id', 'name', $property])
					->where($property, $accountNumber)
					->get();

				if($eThirdParty->notEmpty()) {
					$cThirdParty[$accountNumber] = $eThirdParty;
					continue;
				}

				$eThirdParty = \thirdParty\ThirdParty::model()
					->select(['id', 'name', $property])
					->whereName($rule['label'])
					->get();

				// ThirdParty::supplierAccountNumber.prefix pose le collectif devant ce qu'il reçoit
				$input = [$property => mb_substr($accountNumber, mb_strlen((string)$prefix))];

				$fw = new \FailWatch();

				// Un homonyme numéroté de ce côté a prêté son numéro dans extractThirdParties(), et vient d'être trouvé par lui
				if($eThirdParty->notEmpty()) {

					$eThirdParty->build([$property], $input);
					$fw->validate();

					\thirdParty\ThirdPartyLib::update($eThirdParty, [$property]);

				} else {

					$eThirdParty = new \thirdParty\ThirdParty();
					$eThirdParty->build(['name', $property], $input + ['name' => $rule['label']]);
					$fw->validate();

					\thirdParty\ThirdPartyLib::create($eThirdParty);

				}

				$cThirdParty[$accountNumber] = $eThirdParty;

			}

		}

		return $cThirdParty;

	}

	public static function queueTreatment(\structure\Structure $eStructure, Import $eImport): void {

		\queue\QueueLib::push($eStructure['id'], self::TREAT, $eImport['id']);

	}

	/**
	 * Un import qui attend l'utilisateur garde sa tâche, reportée à ABANDON_DAYS jours après son
	 * dernier geste : chaque geste qui le débloque (règles validées, avertissement confirmé) la ramène
	 * aussitôt en file, et sans geste l'import est annulé à l'échéance. Un import resté IN_PROGRESS
	 * est celui d'un traitement mort en route, que treatImport() ne reprend jamais : l'écran offre de
	 * l'annuler dès que sa tâche ne tourne plus, et l'échéance l'annule sinon.
	 */
	public static function treatByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		// Le processus de la file sert des tâches pendant une heure, et garde en mémoire les exercices et les
		// journaux d'une structure lus pour l'une d'elles. Ceux que le lancement d'un lot a créés depuis, dans
		// la requête de l'utilisateur, lui resteraient inconnus : OperationLib::createCollection() refuserait
		// chaque écriture d'un exercice créé, et les lignes d'un journal créé seraient écrites sans journal.
		FinancialYearLib::deleteCache($eStructure);
		\journal\JournalCodeLib::clearCache();

		$eImport = self::getById($eTask['element']);

		if($eImport->empty()) {
			return;
		}

		$status = $eImport['status'];

		try {
			self::treatImport($eStructure, $eImport);
		} catch(\Throwable $e) {

			// L'écriture est annulée d'abord, sinon la remise en état partirait avec elle dans le rollBack() de la file.
			Import::model()->rollBack();

			self::restoreStatus($eImport, $status);

			throw $e;

		}

		$eImport = self::getById($eImport['id']);

		if(in_array($eImport['status'], [Import::CREATED, Import::FEEDBACK_REQUESTED, Import::IN_PROGRESS]) === FALSE) {
			return;
		}

		$remaining = strtotime($eImport['updatedAt']) + self::ABANDON_DAYS * 86400 - \Clock::timestamp();

		if($remaining > 0) {
			throw new \queue\TaskPostponed('FEC import waiting for its user', (int)ceil($remaining / 60));
		}

		// Conditionnée à l'état lu : un geste de l'utilisateur arrivé entre la lecture et l'écriture
		// déplace updatedAt, et l'import qu'il vient de reprendre n'est pas annulé.
		Import::model()->beginTransaction();

		Import::model()
			->whereStatus($eImport['status'])
			->whereUpdatedAt($eImport['updatedAt'])
			->update($eImport, ['status' => Import::CANCELLED, 'updatedAt' => new \Sql('NOW()')]);

		self::updateFinancialYearStatusOnCancel($eImport);

		Import::model()->commit();

	}

	/**
	 * Le rapprochement qu'un import FEC a demandé (writeImport()), une fois écrit le dernier fichier de son
	 * exercice. La tâche porte l'exercice et l'import qui l'a poussée, dont elle relit la réponse : un
	 * autre lot du même exercice a pu répondre autrement. Une tâche en cours ne se repousse pas
	 * (\queue\TaskLib::upsert()) : un import du même exercice écrit pendant qu'elle tourne laisse ses
	 * lignes en attente.
	 *
	 * Les couples à égalité restent en attente : rien ne dit laquelle des écritures est la bonne. Une ligne
	 * liée entre-temps lève (\bank\FecAttachLib::attach()) : la file rejoue la tâche, et match() ne reprend
	 * que ce qui est encore sans lien. Ce que l'essai qui aboutit a rapproché, et les égalités laissées,
	 * s'ajoutent à la réponse dans les règles de l'import.
	 */
	public static function attachByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		$eImport = self::getById($eTask['payload']['import']);

		if(
			$eImport->empty() or
			$eImport['status'] !== Import::DONE or
			$eImport['rules']['rapprochement']['demande'] !== TRUE
		) {
			return;
		}

		$eFinancialYear = FinancialYearLib::getById($eImport['financialYear']['id']);

		$matching = \bank\FecAttachLib::match($eFinancialYear);

		$ties = count(array_filter($matching['matched'], fn(array $match) => $match['tie']));
		$matching['matched'] = array_filter($matching['matched'], fn(array $match) => $match['tie'] === FALSE);

		$attached = \bank\FecAttachLib::attach($matching);

		// Les règles se relisent sous verrou : celles de la lecture du haut ont pu changer depuis.
		Import::model()->beginTransaction();

			$eImportLocked = Import::model()
				->select(['rules'])
				->whereId($eImport)
				->whereStatus(Import::DONE)
				->option('for-update')
				->get();

			if($eImportLocked->notEmpty()) {

				$rules = $eImportLocked['rules'];
				// Un second passage, relancé depuis la page « Finir la reprise », ajoute ses couples à ceux du
				// premier ; le compte n'existe pas avant le premier passage (buildLot() ne pose que la demande)
				$rules['rapprochement']['rapprochees'] = ($rules['rapprochement']['rapprochees'] ?? 0) + $attached;
				$rules['rapprochement']['egalites'] = $ties;

				Import::model()->update($eImport, ['rules' => $rules]);

			}

		Import::model()->commit();

	}

	/**
	 * Remet l'import au statut que la file a lu, après une exception de treatImport(). Celui-ci passe
	 * l'import à IN_PROGRESS puis à WAITING hors de sa transaction, et ressort de IN_PROGRESS sans rien
	 * faire : sans remise en état, aucun essai ne le reprendrait.
	 *
	 * Après le rollBack() de la file, treatImport() a laissé l'import dans l'un de ces statuts :
	 * - celui qu'elle a lu, quand l'exception précède le passage à IN_PROGRESS : rien à remettre ;
	 * - IN_PROGRESS, quand elle vient de l'extraction des règles ;
	 * - WAITING, quand elle vient de la lecture des lignes ou de la transaction, que le rollBack() défait ;
	 * - DONE, quand elle vient d'après le commit() (documents d'ouverture régénérés, contenus retirés,
	 *   cache vidé) : l'import est écrit, le remettre en attente le ferait réécrire en double ;
	 * - CANCELLED, quand une annulation est arrivée entre-temps : elle reste.
	 * Les deux statuts que treatImport() pose hors transaction sont les seuls à remettre. FEEDBACK_REQUESTED,
	 * posé aussi hors transaction, est toujours suivi d'un retour sans exception.
	 */
	private static function restoreStatus(Import $eImport, string $status): void {

		Import::model()
			->whereStatus('IN', [Import::IN_PROGRESS, Import::WAITING])
			->update($eImport, ['status' => $status]);

	}

	public static function treatImport(\structure\Structure $eStructure, Import $eImport): bool {

		// La file peut servir une tâche longtemps après son geste : un import déjà écrit y serait
		// réécrit en entier, en double.
		if(
			$eImport->empty() or
			in_array($eImport['status'], [Import::DONE, Import::CANCELLED, Import::REFUSED_INTERNAL, Import::WITHDRAWN])
		) {
			return TRUE;
		}

		// Traitement en cours ou alors en attente de correction de l'utilisateur
		if(
			in_array($eImport['status'], [Import::IN_PROGRESS, Import::FEEDBACK_REQUESTED]) or
			// Ou en attente d'une confirmation de ce qu'il faut faire à cause d'écritures d'à-nouveau redondantes,
			// pour un import lancé avant que la question ne se pose dans le parcours,
			// ou sur l'écart de reprise d'amortissement (contrôle B, après warningOpening)
			self::isWaitingConfirmation($eImport)
		) {
			return FALSE;
		}

		// On bloque les accès concurrents à cet import. Chaque passage de statut est conditionné à celui que
		// l'import avait juste avant : une annulation acceptée avant que la file prenne la tâche peut arriver
		// en base après la lecture de l'import, et une écriture sans condition l'effacerait.
		$oldStatus = $eImport['status'];
		$eImport['status'] = Import::IN_PROGRESS;

		if(Import::model()->whereStatus($oldStatus)->update($eImport, $eImport->extracts(['status'])) === 0) {
			return FALSE;
		}

		// On commence le traitement
		$eImport['updatedAt'] = new \Sql('NOW()');
		$properties = ['updatedAt'];

		if(empty($eImport['rules'])) {

			// Des règles vides sur un import déjà avancé n'ont rien à revérifier : il n'y a qu'à les
			// extraire. Sans ça isImportable() lit `rules['journaux']` sur un tableau vide et lève une
			// TypeError, qui laisse l'import bloqué en IN_PROGRESS — statut dont treatImport() ressort
			// immédiatement, donc plus aucune reprise n'est possible. Un import CREATED porte les
			// règles que l'utilisateur a choisies au lancement : les réextraire les effacerait.
			$eImport['rules'] = self::extractRules($eStructure, $eImport, $eImport['financialYear']);
			$properties[] = 'rules';

		}

		$isImportable = self::isImportable($eImport['rules']);

		$eImport['status'] = $isImportable ? Import::WAITING : Import::FEEDBACK_REQUESTED;
		$properties[] = 'status';

		if(Import::model()->whereStatus(Import::IN_PROGRESS)->update($eImport, $eImport->extracts($properties)) === 0) {
			return FALSE;
		}

		if($isImportable === FALSE) {
			return FALSE;
		}

		// Import créé et importable ou alors import dont les règles ont été validées par l'utilisateur
		// => On procède à l'import

		$hasOpening = FALSE;
		$eFinancialYear = $eImport['financialYear'];
		$cOperation = new \Collection();

		$contentArray = self::getContentLines($eImport['content']);
		// On récupère les colonnes
		$header = array_shift($contentArray); // Supprime la 1ère ligne
		$delimiter = self::extractDelimiter($eImport['content']);
		$headerCols = explode($delimiter, $header);
		$headerModel = self::extractModel($headerCols);
		$lines = $contentArray;

		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);
		$cMethod = \payment\MethodLib::getByStructure($eStructure, FALSE);

		$eImport['rules']['tiers'] = self::extractThirdParties($eImport);

		$update = ['status' => Import::DONE, 'updatedAt' => new \Sql('NOW()'), 'rules' => $eImport['rules']];
		$numberHash = [];
		$isNumberOverflow = FALSE;
		$linesFec = [];

		// Ce que le fichier porte et qu'aucune écriture ne garde, ligne par ligne, pour le résultat de l'import (getLastDone())
		$leftOut = array_fill_keys(self::LEFT_OUT, 0);
		$isLettered = $eFinancialYear->isAccrualEnabled();

		foreach($lines as $line) {

			$cols = self::extractLineElements($delimiter, $line, $headerCols, $headerModel);

			[
				$journalCode, $journalLib,
				$ecritureNum, $ecritureDate,
				$compteNum, $compteLib,
				$compAuxNum, $compAuxLib,
				$pieceRef, $pieceDate,
				$ecritureLib,
				$debit, $credit,
				$ecritureLet, $dateLet, $validDate,
				$montantDevise, $IDDevise,
				$dateRglt, $modeRglt, $natOp
			] = $cols;

			$ecritureDate = \preaccounting\FecLib::toDate($ecritureDate);

			if(FinancialYearLib::isDateInFinancialYear($ecritureDate, $eFinancialYear) === FALSE) {
				continue;
			}

			$eAccount = $cAccount[$eImport['rules']['comptes'][$compteNum]['account']] ?? new \account\Account();
			if(
				$eAccount->notEmpty() and
				\account\AccountLabelLib::isFromClass($compteNum, $eAccount['class']) === FALSE and
				\account\AccountLabelLib::isFromClass(preg_replace('/[^0-9.]+/', '', $compteNum), $eAccount['class']) === FALSE
			) {
				throw new \Exception('Consistency issue between FEC account and account class for import #'.$eImport['id'].' and structure '.$eStructure['id']);
			}

			if($eAccount->empty()) { // Le compte a été perdu => on repart en configuration
				$eImport['rules']['comptes'][$compteNum] = ['account' => NULL, 'label' => $compteLib];
				// Conditionné comme les autres passages de statut : une annulation acceptée pendant la lecture reste.
				Import::model()
					->whereStatus(Import::WAITING)
					->update($eImport, ['status' => Import::FEEDBACK_REQUESTED, 'rules' => $eImport['rules']]);
				return FALSE;
			}

			$number = preg_replace('/[a-zA-Z]/', '', $ecritureNum);

			if($number !== '' and (int)$number > (int)\Filter::MAX_INT32_UNSIGNED) {
				$isNumberOverflow = TRUE;
			}

			// Toutes les lignes d'à-nouveau sont marquées, pas seulement la première écriture :
			// le journal de bilan du 1er jour peut en compter plusieurs.
			$isOpening = self::isANouveau($cols, $eFinancialYear['startDate']);

			if($isOpening and $eImport['openingAction'] === Import::SKIP) {
				continue;
			}

			if($isOpening) {
				$hasOpening = TRUE;
			}

			if(isset($eImport['rules']['journaux'][$journalCode]['journalCode']['id'])) {
				$eJournalCode = \journal\JournalCodeLib::ask($eImport['rules']['journaux'][$journalCode]['journalCode']['id']);
			} else {
				$eJournalCode = new \journal\JournalCode();
			}

			if(
				isset($eImport['rules']['paiements'][$modeRglt ?? '']['payment']['id']) and
				$cMethod->offsetExists($eImport['rules']['paiements'][$modeRglt]['payment']['id'])
			) {

				$eMethod = $cMethod->offsetGet($eImport['rules']['paiements'][$modeRglt]['payment']['id']);

			} else {

				$eMethod = new \payment\Method();

			}

			$thirdPartyAccountNumber = self::getThirdPartyAccountNumber($eImport['rules']['tiers'], $compteNum, $compAuxNum);

			$leftOut['lettres'] += (int)($ecritureLet !== '' and $isLettered === FALSE);
			$leftOut['auxiliaires'] += (int)($compAuxNum !== '' and $thirdPartyAccountNumber === NULL);
			$leftOut['devises'] += (int)self::isForeignCurrency($montantDevise, $IDDevise);
			$leftOut['reglements'] += (int)(self::extractPaymentMode($delimiter, $line, $headerCols, $headerModel) !== '');

			$debit = (float)str_replace(',', '.', $debit);
			$credit = (float)str_replace(',', '.', $credit);

			// Un montant négatif exprime le sens opposé (un débit de -10 est un crédit de 10) :
			// c'est le net qui porte le sens réel de la ligne.
			$amount = round($debit - $credit, 2);

			$numberKey = self::getEntryKey($journalCode, $ecritureNum, $ecritureDate);

			if(isset($numberHash[$numberKey]) === FALSE) {
				$numberHash[$numberKey] = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
			}
			$hash = $numberHash[$numberKey];

			$eOperation = new \journal\Operation([
				'hash' => $hash,
				'number' => $number !== '' ? $number :  NULL,
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => $thirdPartyAccountNumber ?? $compteNum,
				'date' => $ecritureDate, // Déjà convertie (pour check FinancialYear)
				'description' => $ecritureLib,
				'document' => $pieceRef,
				'documentDate' => \preaccounting\FecLib::toDate($pieceDate),
				'amount' => abs($amount),
				'type' => $amount >= 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'isOpening' => $isOpening,
				'vatRule' => \account\AccountLib::getVatRule($eStructure, $eAccount, $eFinancialYear, $ecritureDate),
				'paymentDate' => $dateRglt ? \preaccounting\FecLib::toDate($dateRglt) : NULL,
				'paymentMethod' => $eMethod,
				'validatedAt' => empty($validDate) ? NULL : \preaccounting\FecLib::toDate($validDate),
				'lettering' => NULL,
				'letteredAt' => NULL,
				'import' => $eImport,
			]);
			$cOperation->append($eOperation);

			$linesFec[] = [
				'eOperation' => $eOperation,
				'lettering' => trim($ecritureLet),
				'letteredAt' => trim($dateLet) === '' ? NULL : \preaccounting\FecLib::toDate($dateLet),
				'group' => $compteNum.'|'.$compAuxNum,
				'thirdPartyLabel' => self::getThirdPartyLabel((string)$compteNum, (string)$compteLib, (string)$compAuxNum, (string)$compAuxLib),
			];

		}

		$update['rules']['ecarts'] = $leftOut;

		$isOpeningReplaced = (
			$eImport['openingAction'] === Import::REPLACE and
			\journal\OperationLib::countOpeningCalculated($eFinancialYear) > 0
		);

		// À relever avant regenerateAll(), qui remplace les documents et perd la référence à leurs contenus.
		$contentIds = $isOpeningReplaced ? DocumentLib::getContentIds($eFinancialYear) : [];

		// La clé dit à l'avancement que la lecture est finie (getPhase()). Elle tombe d'elle-même au bout
		// du délai après lequel la file rend une tâche abandonnée, si le processus meurt avant de l'effacer.
		\Cache::redis()->set(self::getWritingKey($eStructure, $eImport), 1, \queue\QueueLib::EXPIRE);

		try {
			$isWritten = self::writeImport($eStructure, $eImport, $eFinancialYear, $update, $cOperation, $linesFec, $numberHash, $hasOpening, $isOpeningReplaced, $isNumberOverflow);
		} finally {
			\Cache::redis()->delete(self::getWritingKey($eStructure, $eImport));
		}

		if($isWritten === FALSE) {
			return FALSE;
		}

		// Après la transaction, comme CsvLib::importThirdParties() : les tiers sont acquis, et un rapprochement
		// qui échoue n'en défait aucun
		if($eImport['cThirdPartyCreated']->notEmpty() and $eStructure->conf(\structure\Feature::class)['hasAccounting']) {
			\proof\MatchLib::pushCreatedThirdParties($eStructure, $eImport['cThirdPartyCreated']);
		}

		// clean() supprime des fichiers, qu'une transaction annulée ne rendrait pas.
		if($isOpeningReplaced) {

			DocumentLib::regenerateAll($eStructure, $eFinancialYear, [DocumentLib::OPENING, DocumentLib::OPENING_DETAILED]);
			DocumentLib::clean($contentIds);

			FinancialYearLib::deleteCache($eStructure);

		}

		return TRUE;

	}

	public static function getWritingKey(\structure\Structure $eStructure, Import $eImport): string {
		return 'financialYear-import-writing-'.$eStructure['id'].'-'.$eImport['id'];
	}

	/**
	 * La transaction de treatImport(), qui écrit l'import d'un seul bloc. Rend FALSE quand l'import n'est
	 * plus en attente sous verrou, sans rien avoir écrit.
	 */
	private static function writeImport(\structure\Structure $eStructure, Import $eImport, FinancialYear $eFinancialYear, array $update, \Collection $cOperation, array $linesFec, array $numberHash, bool $hasOpening, bool $isOpeningReplaced, bool $isNumberOverflow): bool {

		Import::model()->beginTransaction();

			// La ligne de l'exercice se verrouille avant toute autre écriture, dans l'ordre de la numérotation de OTF
			// (OperationLib::lockWhere()) : la suppression de l'ouverture tient déjà des écritures, et une validation
			// qui tiendrait l'exercice en attendant ces écritures croiserait l'import. Une validation ou un second
			// import qui numérotent en même temps attendent donc la fin de celui-ci.
			FinancialYear::model()
				->whereId($eFinancialYear)
				->getForUpdate();

			// L'import est resté WAITING pendant toute la lecture du fichier, statut que l'annulation accepte
			// tant que la file n'a pas pris sa tâche : son statut se relit sous verrou. Rien n'est encore écrit
			// dans la transaction, commit() ne fait que rendre les verrous.
			$eImportLocked = Import::model()
				->select(['status'])
				->whereId($eImport)
				->option('for-update')
				->get();

			if($eImportLocked['status'] !== Import::WAITING) {
				Import::model()->commit();
				return FALSE;
			}

			Import::model()->update($eImport, $update);

			if($isOpeningReplaced) {
				\journal\OperationLib::deleteOpening($eFinancialYear);
			}

			// Un numéro d'écriture ne désigne qu'une écriture dans l'exercice. Le cabinet peut numéroter par journal,
			// ou retomber sur les numéros d'un premier import ou de OTF ; il peut aussi numéroter au-delà de ce que
			// porte la colonne (la 373 écrit AAAAMM suivi d'une séquence, 20250400006). Dans les deux cas, toutes les
			// écritures numérotées du fichier prennent un numéro de OTF, plutôt qu'un mélange des deux suites.
			if($isNumberOverflow or self::hasNumberCollision($eFinancialYear, $cOperation)) {
				self::renumber($eFinancialYear, $cOperation);
			}

			$cThirdParty = self::createThirdParties($eImport['rules']['tiers']);

			foreach($cOperation as $eOperation) {
				$eOperation['thirdParty'] = $cThirdParty->offsetExists($eOperation['accountLabel']) ? $cThirdParty[$eOperation['accountLabel']] : new \thirdParty\ThirdParty();
			}

			// Les lignes de 401 et de 411 restées sans tiers reçoivent celui de l'étape Tiers
			$eImport['cThirdPartyCreated'] = self::attachLabelThirdParties($eImport, $linesFec);

			if($eFinancialYear->isAccrualEnabled()) {
				\journal\LetteringLib::prepareFromFec($eFinancialYear, $linesFec);
			}

			\journal\OperationLib::createCollection($cOperation);

			// Si le FEC portait des à-nouveau (journal de bilan au 1er jour), l'exercice est ouvert.
			if($hasOpening) {
				FinancialYearLib::saveHasOpeningBalance($eFinancialYear);
			}

			// On va ensuite regarder si on peut grouper les écritures de TVA avec leur copine
			self::matchVatOperations($eStructure, $eFinancialYear, array_values($numberHash));

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_IMPORT, $eFinancialYear);

			// Les fichiers d'un même exercice portent la même réponse, et la file ne garantit pas leur
			// ordre : seul le dernier traité l'applique, sinon les suivants écriraient dans un exercice clos.
			if(self::isLastOfFinancialYear($eFinancialYear, $eImport)) {

				self::updateFinancialYearStatus($eImport, $eFinancialYear);

				// Une fois par exercice, ses écritures toutes écrites, et dans la transaction : un import défait ne
				// laisse pas sa tâche. Un import d'avant l'étape Banque, caisse, une reprise et des règles réextraites
				// par treatImport() ne portent pas la réponse, et ne demandent rien.
				if(($eImport['rules']['rapprochement']['demande'] ?? FALSE) === TRUE) {
					\queue\QueueLib::push($eStructure['id'], self::ATTACH, $eFinancialYear['id'], ['import' => $eImport['id']]);
				}

			}

			DocumentLib::cleanBilanCache($eFinancialYear);

		Import::model()->commit();

		return TRUE;

	}

	/**
	 * Donne aux lignes de 401 et de 411 sans tiers par CompAuxNum le tiers que l'étape Tiers a choisi pour
	 * leur libellé (buildLot()). Ajoute au tiers les rôles de ses lignes.
	 *
	 * Un à-nouveau prend le tiers de son libellé comme toute autre ligne, sans lire l'exercice précédent :
	 * le bilan solde ces comptes par compte et par tiers (BalanceSheetLib::getThirdPartyBalances()), et
	 * l'à-nouveau doit porter le tiers des lignes de l'exercice qui le règlent, sans quoi une dette réglée
	 * se lit en deux soldes de sens opposés. À l'engagement, le lien de LetteringLib::getOpeningKey() vers
	 * une ligne d'origine sans tiers, ou d'un autre tiers, ne tient donc pas.
	 *
	 * Un fichier qui n'est pas passé par l'étape ne porte la réponse d'aucun libellé et ne reçoit rien :
	 * import d'avant l'étape, reprise en ligne de commande (RepriseLib, qui classe ses tiers elle-même),
	 * règles réextraites par treatImport().
	 *
	 * @return \Collection<\thirdParty\ThirdParty> les tiers créés
	 */
	private static function attachLabelThirdParties(Import $eImport, array $linesFec): \Collection {

		$cThirdPartyCreated = new \Collection();

		$answers = [];
		$isAnswered = FALSE;

		foreach($eImport['rules']['libellesTiers'] ?? [] as $label => $rule) {

			if(array_key_exists('tiers', $rule)) {
				$isAnswered = TRUE;
			}

			if(($rule['tiers'] ?? NULL) !== NULL) {
				$answers[(string)$label] = $rule['tiers'];
			}

		}

		if($isAnswered === FALSE) {
			return $cThirdPartyCreated;
		}

		$resolved = [];
		$roles = [];

		foreach($linesFec as $lineFec) {

			$eOperation = $lineFec['eOperation'];
			$label = $lineFec['thirdPartyLabel'];

			if($label === NULL or $eOperation['thirdParty']->notEmpty()) {
				continue;
			}

			if(isset($answers[$label]) === FALSE) {
				continue;
			}

			$answer = $answers[$label];
			$eThirdParty = $resolved[($answer['id'] ?? '').'|'.$answer['nom']] ??= self::getLabelThirdParty($answer, $cThirdPartyCreated);

			if($eThirdParty->empty()) {
				continue;
			}

			$eOperation['thirdParty'] = $eThirdParty;

			$role = str_starts_with($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) ? 'supplier' : 'customer';
			$roles[$eThirdParty['id']] ??= ['supplier' => 0, 'customer' => 0];
			$roles[$eThirdParty['id']][$role]++;

		}

		// Un verrou et une écriture par tiers touché : addRoles() ajoute aux compteurs de rôles relus sous
		// verrou, et deux écritures en même temps sur le même tiers ne perdent ainsi aucun de leurs
		// comptes. Les tiers touchés sont ceux des groupes de l'étape, bornés par
		// FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX.
		foreach($roles as $id => $counts) {
			\thirdParty\ThirdPartyLib::addRoles(new \thirdParty\ThirdParty(['id' => $id]), $counts);
		}

		return $cThirdPartyCreated;

	}

	/**
	 * Le tiers d'une réponse de l'étape Tiers. Un tiers rattaché se relit par son id dans la base de la
	 * structure ; disparu depuis le lancement, il se cherche par son nom, puis se crée. Le nom a été validé
	 * au lancement (buildLotThirdParties()) : un refus ici ne viendrait que d'une règle du schéma changée
	 * depuis, et laisse le groupe sans tiers plutôt que d'arrêter l'import d'écritures déjà vérifiées.
	 *
	 * Deux fichiers du même lot, traités ensemble par deux processus de la file, peuvent créer le même
	 * nom. Le second heurte l'index UNIQUE du nom : treatByTask() annule son écriture et rend son statut,
	 * la file relance la tâche (QueueLib::TRIES, QueueLib::DELAYS), et l'essai suivant trouve le tiers par
	 * son nom. Une lecture sous verrou ne l'éviterait pas : sur un nom absent, elle ne verrouille qu'un
	 * intervalle que les deux lectures partagent.
	 *
	 * Les lectures et la création se font une réponse à la fois : le tiers a pu naître depuis le lancement,
	 * par un autre fichier du lot ou par la structure, et seule une lecture juste avant la création le
	 * trouve ; la création passe par ThirdPartyLib::create(), un tiers par appel. La lecture par le nom suit
	 * son index UNIQUE. L'appelant ne résout chaque réponse qu'une fois, et les réponses sont bornées par
	 * FinancialYearSetting::IMPORT_THIRD_PARTY_GROUPS_MAX.
	 */
	private static function getLabelThirdParty(array $answer, \Collection $cThirdPartyCreated): \thirdParty\ThirdParty {

		if($answer['id'] !== NULL) {

			$eThirdParty = \thirdParty\ThirdPartyLib::getById((int)$answer['id'], ['id', 'name']);

			if($eThirdParty->notEmpty()) {
				return $eThirdParty;
			}

		}

		$eThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereName((string)$answer['nom'])
			->get();

		if($eThirdParty->notEmpty()) {
			return $eThirdParty;
		}

		if(\thirdParty\ThirdParty::model()->check('name', (string)$answer['nom']) === FALSE) {
			return new \thirdParty\ThirdParty();
		}

		$fw = new \FailWatch();

		$eThirdParty = new \thirdParty\ThirdParty();
		$eThirdParty->build(['name'], ['name' => (string)$answer['nom']]);
		$fw->validate();

		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		$cThirdPartyCreated[] = $eThirdParty;

		return $eThirdParty;

	}

	/**
	 * Deux écritures du fichier sous le même numéro, ou un numéro qu'une écriture de l'exercice porte déjà.
	 * Les lettres du numéro sont déjà retirées, donc VT001 et AC001 se rencontrent sur 1.
	 */
	private static function hasNumberCollision(FinancialYear $eFinancialYear, \Collection $cOperation): bool {

		$hashByNumber = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['number'] === NULL) {
				continue;
			}

			$number = (int)$eOperation['number'];

			if(isset($hashByNumber[$number]) and $hashByNumber[$number] !== $eOperation['hash']) {
				return TRUE;
			}

			$hashByNumber[$number] = $eOperation['hash'];

		}

		return \journal\OperationLib::hasNumbers($eFinancialYear, array_keys($hashByNumber), lock: TRUE);

	}

	/**
	 * Numérote les écritures du fichier à la suite de l'exercice, dans l'ordre des dates, puis du fichier à date
	 * égale, comme si OTF les avait validées lui-même (décidé le 18/10/2026). Le numéro du cabinet se
	 * perd ; sa pièce, dans `document`, reste pour retrouver l'écriture chez lui.
	 */
	private static function renumber(FinancialYear $eFinancialYear, \Collection $cOperation): void {

		$dateByHash = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['number'] !== NULL) {
				$dateByHash[$eOperation['hash']] ??= $eOperation['date'];
			}

		}

		// Le tri de PHP est stable : à date égale, l'ordre du fichier reste
		asort($dateByHash, SORT_STRING);

		$number = \journal\OperationLib::getLastValidationNumber($eFinancialYear, lock: TRUE);

		$numberByHash = [];

		foreach(array_keys($dateByHash) as $hash) {
			$numberByHash[$hash] = ++$number;
		}

		foreach($cOperation as $eOperation) {

			if($eOperation['number'] !== NULL) {
				$eOperation['number'] = $numberByHash[$eOperation['hash']];
			}

		}

	}

	private static function isLastOfFinancialYear(FinancialYear $eFinancialYear, Import $eImport): bool {

		$isPending = Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereId('!=', $eImport['id'])
			->whereStatus('IN', [Import::CREATED, Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_TO_TREAT])
			->exists();

		$isWaitingAnswer = Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereId('!=', $eImport['id'])
			->whereStatus(Import::FEEDBACK_REQUESTED)
			->whereFinancialYearStatus('!=', NULL)
			->exists();

		return ($isPending === FALSE and $isWaitingAnswer === FALSE);

	}

	private static function updateFinancialYearStatus(Import $eImport, FinancialYear $eFinancialYear): void {

		$update = [];

		if($eImport['financialYearStatus'] === Import::CLOSED) {

			// Un exercice déséquilibré ne peut pas être clôturé : il reste ouvert pour
			// que l'écart soit traité, comme le ferait ClosingLib::closeFinancialYear().
			if(\journal\TrialBalanceLib::isBalanced($eFinancialYear)) {

				$update['status'] = FinancialYear::CLOSE;
				$update['closeDate'] = new \Sql('NOW()');

				$propertiesIdentity = FinancialYearLib::prepareIdentity(\structure\Structure::getConnected(), $eFinancialYear);
				$update += $eFinancialYear->extracts($propertiesIdentity);

			} else {

				$update['status'] = FinancialYear::OPEN;
				$update['openDate'] = new \Sql('NOW()');

				trigger_error("FEC import #".$eImport['id']." (structure #".\structure\Structure::getConnected()['id']."): financial year #".$eFinancialYear['id']." is not balanced, left open instead of closed");

			}

		} else if($eImport['financialYearStatus'] === Import::OPEN) {

			$update['status'] = FinancialYear::OPEN;
			$update['openDate'] = new \Sql('NOW()');

		}

		if(count($update) > 0) {

			FinancialYear::model()->update($eFinancialYear, $update);

		}

	}

	private static function updateFinancialYearStatusOnCancel(Import $eImport): void {

		$eImport = self::getById($eImport['id']);

		if(
			$eImport['status'] !== Import::CANCELLED or
			$eImport['financialYearStatus'] === NULL or
			$eImport['financialYear']->empty()
		) {
			return;
		}

		$eFinancialYear = FinancialYearLib::getById($eImport['financialYear']['id']);

		if(
			$eFinancialYear['status'] !== FinancialYear::OPEN or
			($eImport['financialYearStatus'] === Import::OPEN and $eFinancialYear['openDate'] !== NULL)
		) {
			return;
		}

		$isWritten = Import::model()
			->whereFinancialYear($eFinancialYear)
			->whereStatus(Import::DONE)
			->exists();

		if(
			$isWritten and
			self::isLastOfFinancialYear($eFinancialYear, $eImport)
		) {
			self::updateFinancialYearStatus($eImport, $eFinancialYear);
			DocumentLib::cleanBilanCache($eFinancialYear);
		}

	}

	/**
	 * Taux de TVA d'une écriture de produit ou de charge importée, à partir du rapport entre l'écriture de
	 * TVA qui l'accompagne et son montant HT. Appelé en dernier recours, quand aucun taux légal ne
	 * reproduit le montant de TVA (cf. findVatOrigin()).
	 *
	 * Passé le taux légal le plus élevé, le rapport ne décrit plus une TVA : c'est que la base HT n'est
	 * pas celle qu'on croit. Une TVA partiellement déductible descend sous le taux légal, elle ne le
	 * dépasse jamais. Le cas courant est une base éclatée entre plusieurs comptes dont un seul est soumis
	 * (8,54 € de TVA valant 20 % de 36,84 + 5,85 donnent 145,98 % rapportés à la seule ligne à 5,85), ou
	 * une TVA calculée sur le TTC dans le FEC d'origine. Aucun taux n'est alors rendu : l'écriture reste
	 * sans taux, visible comme telle, plutôt que d'emporter un taux faux dans la déclaration.
	 */
	public static function getVatRateFromAmounts(\structure\Structure $eStructure, float $vatAmount, float $amountExcludingVat): ?float {

		if($vatAmount <= 0 or $amountExcludingVat <= 0) {
			return NULL;
		}

		// La borne se pose sur le taux retenu, pas sur le rapport : un rapport de 20,30 % relève encore
		// de l'arrondi et redevient 20 %, quand 25 % reste 25 % et se voit écarté.
		$vatRate = self::getLegalVatRate($eStructure, $vatAmount / $amountExcludingVat * 100);

		if($vatRate > \product\ProductSetting::getVatRateMax($eStructure)) {
			return NULL;
		}

		return $vatRate;

	}

	/**
	 * Ramène un rapport TVA / HT au taux légal dont il est le plus proche, quand l'écart relève de
	 * l'arrondi.
	 *
	 * Les deux montants du FEC sont déjà arrondis au centime : sur de petits montants, ou quand la TVA
	 * d'une facture est ventilée sur plusieurs comptes, le rapport tombe à côté du taux légal (5,47 % au
	 * lieu de 5,50 %). À moins de self::VAT_RATE_TOLERANCE points d'un taux légal, on rend donc ce taux
	 * légal et non le rapport brut, sans quoi chaque écriture ouvre sa propre ligne dans la déclaration
	 * de TVA. Au-delà, l'écart ne relève plus de l'arrondi (TVA partiellement déductible sur le carburant
	 * par exemple) : on garde le taux réel plutôt que d'inventer un taux légal.
	 *
	 * Le taux 0 est écarté du rapprochement : une écriture de TVA non nulle ne relève jamais d'un taux de
	 * 0 %, et l'y ramener ferait disparaître le montant de la déclaration.
	 */
	public static function getLegalVatRate(\structure\Structure $eStructure, float $vatRate): float {

		$legalVatRate = (float)\vat\VatLib::getClosestVatRate($eStructure, $vatRate);

		if($legalVatRate === 0.0 or abs($vatRate - $legalVatRate) >= self::VAT_RATE_TOLERANCE) {
			return round($vatRate, 2);
		}

		return $legalVatRate;

	}

	/**
	 * Cette ligne d'écriture est-elle une ligne de TVA à rattacher à sa contrepartie HT ?
	 *
	 * Toute la TVA déductible et toute la TVA collectée, sous-comptes compris. S'en tenir aux trois
	 * comptes attendus — 44566, 44571, 44562 — laissait sans contrepartie un 44573 ou un 44575, qui
	 * restait donc hors de la déclaration : \vat\VatLib::getForCheck() écarte les lignes de TVA non
	 * rattachées, faute de savoir à quel taux les ranger, et c'est l'écriture rattachée qui le porte.
	 *
	 * Le crédit de TVA à reporter est écarté : ce n'est pas la taxe d'une opération mais le report
	 * d'une déclaration sur la suivante, et il n'a aucune contrepartie HT à trouver.
	 */
	public static function isVatOperationToMatch(string $accountLabel): bool {

		if(\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::VAT_CREDIT_CLASS)) {
			return FALSE;
		}

		return (
			\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::VAT_BUY_CLASS_PREFIX)
			or \account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::VAT_SELL_CLASS_PREFIX)
		);

	}

	/**
	 * Rattache chaque ligne de TVA des écritures qu'un import vient d'écrire à sa contrepartie HT, et
	 * reporte sur celle-ci le compte, le taux et la règle de TVA que ce rattachement révèle.
	 *
	 * Seules ces écritures sont relues : l'exercice porte aussi des saisies et des imports précédents,
	 * qu'un nouvel appariement réécrirait selon le code du jour. Dans ces écritures, une ligne de TVA déjà
	 * rattachée garde sa contrepartie, qui sort des candidates : rejouées, elles ne rattachent que ce qui
	 * restait sans contrepartie.
	 *
	 * La règle de la ligne HT a été déduite de la nature de son compte (\account\AccountLib::getVatRule()), une
	 * heuristique qui se trompe dès que le cabinet a passé de la TVA là où elle n'était pas attendue :
	 * frais bancaires 627, réputés hors TVA, ou immobilisation de classe 2, dont le compte ne dit pas le
	 * sens. Le compte de TVA en face, lui, le dit sans ambiguïté — c'est donc lui qui tranche, comme
	 * dans \preaccounting\ImportLib::createOperations(). Sans quoi les deux lignes d'un même couple
	 * repartent avec des règles contradictoires (\vat\DevObserverLib::checkVatRules()).
	 */
	public static function matchVatOperations(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $hashes): void {

		$ccOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'hash', 'type', 'amount', 'vatRate', 'vatRule', 'accountNumber', 'description', 'operation'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('IN', $hashes)
			->getCollection(index: ['hash', 'id']);

		$vatRates = \product\ProductSetting::getVatRates($eStructure);

		// Le plan une fois pour toutes : la contrepartie se reconnaît à ce que son compte désigne un
		// compte de TVA, en remontant la hiérarchie des classes quand le compte lui-même n'en porte
		// pas — un import crée un 70111 nu sous un 7011 qui, lui, désigne le 44571.
		$vatClasses = \account\AccountLib::getVatClasses();

		foreach($ccOperation as $cOperation) {

			// Une ligne de HT ne porte qu'un taux : dès qu'elle a trouvé sa ligne de TVA, elle sort
			// des candidates, sans quoi une seconde ligne de TVA de la même écriture viendrait
			// écraser le taux de la première.
			$matched = [];
			$linked = [];

			foreach($cOperation as $eOperation) {
				if(self::isVatOperationToMatch($eOperation['accountLabel']) and $eOperation['operation']->notEmpty()) {
					$linked[$eOperation['id']] = TRUE;
					$matched[$eOperation['operation']['id']] = TRUE;
				}
			}

			// Deux passes, parce que l'appariement est glouton : une ligne de TVA sans contrepartie
			// possible (sa charge est sur un compte de taxe 634, que le plan dit hors TVA) prend, faute
			// de mieux, une ligne HT dont la vraie TVA vient plus loin dans l'écriture, et celle-ci
			// reste orpheline. Les couples au libellé identique se posent donc d'abord, et les lignes
			// de TVA restantes ne se servent qu'ensuite, dans ce qui n'est pas pris.
			foreach([TRUE, FALSE] as $requireDescription) {

				foreach($cOperation as $eOperation) {

					if(
						self::isVatOperationToMatch($eOperation['accountLabel']) === FALSE or
						isset($linked[$eOperation['id']])
					) {
						continue;
					}

					// On cherche la copine
					$cOperationOrigin = $cOperation->find(fn($e) => (
						\account\AccountLib::getVatClassForClass((string)$e['accountNumber'], $vatClasses) !== NULL and
						isset($matched[$e['id']]) === FALSE and
						$e['type'] === $eOperation['type'] and
						\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::VAT_CLASS) === FALSE
					));

					[$eOperationOrigin, $vatRate] = self::findVatOrigin($eStructure, $cOperationOrigin, $eOperation, $vatRates);

					if($eOperationOrigin === NULL or $eOperationOrigin->empty()) {
						continue;
					}

					if($requireDescription and ($eOperationOrigin['description'] === NULL or $eOperationOrigin['description'] !== $eOperation['description'])) {
						continue;
					}

					$matched[$eOperationOrigin['id']] = TRUE;
					$linked[$eOperation['id']] = TRUE;

					\journal\Operation::model()->update($eOperation, ['operation' => $eOperationOrigin]);

					$properties = ['vatAccountNumber', 'vatRate'];

					$eOperationOrigin['vatAccountNumber'] = $eOperation['accountNumber'];
					$eOperationOrigin['vatRate'] = $vatRate;

					// La ligne de TVA ne tranche que si elle porte une règle : certains imports ne la
					// posent pas, et elle effacerait alors celle que le compte de la ligne HT a permis
					// de déduire.
					if($eOperation['vatRule'] !== NULL) {
						$eOperationOrigin['vatRule'] = $eOperation['vatRule'];
						$properties[] = 'vatRule';
					}

					\journal\Operation::model()->update($eOperationOrigin, $eOperationOrigin->extracts($properties));

				}

			}

		}

	}

	/**
	 * Contrepartie HT d'une ligne de TVA importée, et taux qui les relie.
	 *
	 * Le taux qui reproduit le montant de TVA au centime prime toujours sur le rapport brut, même quand
	 * une seule contrepartie est possible : sur de petits montants l'arrondi pèse plus lourd que la
	 * tolérance (0,12 € de base et 0,02 € de TVA donnent un rapport de 16,67 %, alors que 20 % reproduit
	 * bien les 0,02 €).
	 *
	 * Faute de couple exact, le rapport brut ne reprend la main que si la contrepartie ne fait aucun
	 * doute, et dans la limite du plausible (cf. getVatRateFromAmounts()). Avec plusieurs candidates il
	 * ne départage rien : sur une facture à plusieurs taux, le rapport d'une ligne de TVA à un HT qui
	 * n'est pas le sien tombe souvent à portée d'un taux légal (41,88 / 2 136,00 = 1,96 %, soit 2,10 % à
	 * 0,14 point près) et la ligne partait alors sur la mauvaise contrepartie. Mieux vaut une écriture
	 * sans taux, que l'utilisateur verra vide, qu'un taux faux qui se propagerait à la déclaration.
	 *
	 * @return array{0: ?\journal\Operation, 1: float}
	 */
	public static function findVatOrigin(\structure\Structure $eStructure, \Collection $cOperationOrigin, \journal\Operation $eOperation, array $vatRates): array {

		[$eOperationOrigin, $vatRate] = self::findVatOriginByRate($cOperationOrigin, $eOperation, $vatRates);

		if($eOperationOrigin !== NULL or $cOperationOrigin->count() !== 1) {
			return [$eOperationOrigin, $vatRate];
		}

		$eOperationOrigin = $cOperationOrigin->first();
		$vatRate = self::getVatRateFromAmounts($eStructure, $eOperation['amount'], $eOperationOrigin['amount']);

		if($vatRate === NULL) {
			return [NULL, 0.0];
		}

		return [$eOperationOrigin, $vatRate];

	}

	/**
	 * Couple (contrepartie, taux légal) qui reproduit le montant de TVA au centime, le meilleur de tous
	 * s'il y en a plusieurs.
	 *
	 * Le centime de tolérance laisse plusieurs taux reproduire le même montant dès que les sommes sont
	 * petites (0,12 € de base donnent 0,01 € à 5,50 % comme à 10 %, pour 0,02 € attendus) : on retient
	 * donc le meilleur couple et non le premier trouvé.
	 *
	 * Entre plusieurs contreparties qui reproduisent le montant, le rapport réel ne départage pas : sur
	 * une vente de marché à trente produits, 0,26 € de TVA valent 5,5 % d'un pâté à 4,74 € comme 2,1 %
	 * d'une farine à 12,32 €, et le second rapport est le plus proche de son taux. La ligne de TVA
	 * partait alors sur la farine, étiquetée d'un taux que le dossier n'emploie jamais, et la TVA de la
	 * farine restait orpheline (mesuré sur une structure : 890 lignes sur six exercices). Ce qui désigne la
	 * bonne contrepartie, c'est le libellé, que le cabinet recopie d'une ligne à l'autre du même produit,
	 * puis la proximité dans l'écriture, la TVA suivant son HT. Le rapport réel ne tranche qu'en dernier,
	 * entre deux taux d'une même contrepartie.
	 *
	 * @return array{0: ?\journal\Operation, 1: float}
	 */
	public static function findVatOriginByRate(\Collection $cOperationOrigin, \journal\Operation $eOperation, array $vatRates): array {

		// À montant nul, n'importe quel taux reproduit n'importe quel HT : il n'y a rien à apparier.
		if($eOperation['amount'] <= 0) {
			return [NULL, 0.0];
		}

		$eOperationFound = NULL;
		$vatRateFound = 0.0;
		$bestRank = NULL;

		foreach($cOperationOrigin as $eOperationOrigin) {

			if($eOperationOrigin['amount'] <= 0) {
				continue;
			}

			$realVatRate = $eOperation['amount'] / $eOperationOrigin['amount'] * 100;
			$sameDescription = ($eOperationOrigin['description'] !== NULL and $eOperationOrigin['description'] === $eOperation['description']);
			$distance = abs($eOperationOrigin['id'] - $eOperation['id']);

			foreach($vatRates as $vatRate) {

				if($vatRate <= 0) {
					continue;
				}

				// Les deux montants du FEC sont arrondis au centime, l'arrondi du produit peut donc tomber
				// d'un centime à côté de la ligne de TVA telle qu'elle a été écrite.
				$gap = round(abs(round($eOperationOrigin['amount'] * $vatRate / 100, 2) - $eOperation['amount']), 2);

				if($gap > 0.01) {
					continue;
				}

				$rank = [$sameDescription ? 0 : 1, $gap, $distance, abs($realVatRate - $vatRate)];

				if($bestRank !== NULL and $rank >= $bestRank) {
					continue;
				}

				$eOperationFound = $eOperationOrigin;
				$vatRateFound = (float)$vatRate;
				$bestRank = $rank;

			}

		}

		return [$eOperationFound, $vatRateFound];

	}

	public static function getImports(): \Collection {

		$cImport = Import::model()
			->select(Import::getSelection())
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

		foreach($cImport as $eImport) {
			$eImport['lines'] = self::countLines($eImport['content']);
		}

		return $cImport;

	}

	public static function confirmWarningOpening(Import $eImport, bool $value): void {

		if($eImport['warningOpening'] === FALSE or in_array($eImport['status'], [Import::CREATED, Import::FEEDBACK_REQUESTED]) === FALSE) {
			return;
		}

		if($value) {

			Import::model()
				->whereStatus('IN', [Import::CREATED, Import::FEEDBACK_REQUESTED])
				->update($eImport, ['warningOpeningAction' => TRUE]);

		} else {

			// Par la garde de update() : une annulation n'efface pas un import que la file vient d'écrire
			$eImport['warningOpeningAction'] = FALSE;
			$eImport['status'] = Import::CANCELLED;

			self::update($eImport, ['warningOpeningAction', 'status']);

		}

	}

	public static function confirmWarningResume(Import $eImport, bool $value): void {

		if($eImport['warningResume'] === FALSE or in_array($eImport['status'], [Import::CREATED, Import::FEEDBACK_REQUESTED]) === FALSE) {
			return;
		}

		if($value) {

			Import::model()
				->whereStatus('IN', [Import::CREATED, Import::FEEDBACK_REQUESTED])
				->update($eImport, ['warningResumeAction' => TRUE]);

		} else {

			// Par la garde de update() : une annulation n'efface pas un import que la file vient d'écrire
			$eImport['warningResumeAction'] = FALSE;
			$eImport['status'] = Import::CANCELLED;

			self::update($eImport, ['warningResumeAction', 'status']);

		}

	}
}
