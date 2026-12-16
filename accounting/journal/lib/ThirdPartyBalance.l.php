<?php
namespace journal;

/**
 * Les comptes de tiers en lecture (bout 21 de l'étude de l'engagement) : ce que chaque client doit
 * et ce qui est dû à chaque fournisseur, à une date, et depuis quand.
 *
 * Deux lectures d'une même somme. Les soldes disent les mouvements du tiers jusqu'à la date et ce
 * qui en reste, colonne pour colonne comme la balance générale. L'ancienneté ventile ce même reste
 * par retard : elle ne regarde que les lignes ouvertes à la date, celles qui n'ont pas de lettre, la
 * lettre d'un groupe partiel, ou une lettre posée après. Un groupe lettré se solde à zéro par
 * construction (`LetteringLib`), donc la somme des tranches est le solde.
 *
 * Derrière `FinancialYear::isAccrualEnabled()`, comme tout l'engagement : en trésorerie les comptes
 * 411 et 401 ne portent que ce qu'une reprise de cabinet y a laissé, et aucune lettre.
 *
 * Les écritures d'un tiers se lisent sur le modèle du grand livre, avec leur échéance et leur lettre :
 * c'est la seule lecture possible côté fournisseurs, qui n'ont pas de fiche ailleurs. La pièce d'une
 * écriture née d'une vente, d'une facture ou d'une facture électronique mène à ce document.
 *
 * Rien n'est écrit ici. Le lettrage à la main est le bout 22.
 */
class ThirdPartyBalanceLib {

	const CUSTOMER = 'customer';
	const SUPPLIER = 'supplier';

	const VIEW_BALANCE = 'balance';
	const VIEW_AGED = 'aged';
	const VIEW_BOOK = 'book';

	/** Les bornes hautes des tranches de retard, en jours. Zéro et moins : non échu. Au-delà de la dernière : la tranche ouverte. */
	const AGES = [0, 30, 60, 90];

	/**
	 * Les comptes collectifs de chaque côté. Les fournisseurs en ont deux (D12) : une facture reçue tout
	 * entière en immobilisations crédite le 404, et le tiers se lit alors sur ses deux comptes.
	 */
	const ACCOUNT_CLASSES = [
		self::CUSTOMER => [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS],
		self::SUPPLIER => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES,
	];

	/** La condition qui retient les écritures de ces comptes collectifs et de leurs subdivisions, parenthésée pour se composer avec les autres. */
	public static function getClassesCondition(array $classes): string {

		$conditions = array_map(fn(string $class) => 'accountLabel LIKE '.Operation::model()->format($class.'%'), $classes);

		return '('.implode(' OR ', $conditions).')';

	}

	/**
	 * La date à laquelle l'état se lit : le jour même, ramené dans l'exercice. Une date demandée hors
	 * de l'exercice n'est pas retenue, l'écran se lisant par exercice comme la balance. Arrêté à la
	 * clôture, l'état lit toutes les écritures de l'exercice, même datées après elle, comme la balance.
	 */
	public static function getSituationDate(\financialYear\FinancialYear $eFinancialYear, ?string $date): string {

		$default = min(max(\Clock::date(), $eFinancialYear['startDate']), $eFinancialYear['endDate']);

		if(
			$date === NULL or
			\util\DateLib::isValid($date) === FALSE or
			$date < $eFinancialYear['startDate'] or
			$date > $eFinancialYear['endDate']
		) {
			return $default;
		}

		return $date;

	}

	/**
	 * Les dates d'arrêté que la recherche propose : chaque fin de mois déjà écoulée de l'exercice.
	 * La recherche propose des choix, elle ne saisit pas de date.
	 *
	 * @return string[]
	 */
	public static function getSituationChoices(\financialYear\FinancialYear $eFinancialYear): array {

		$last = self::getSituationDate($eFinancialYear, NULL);
		$choices = [];

		$month = date('Y-m-01', strtotime($eFinancialYear['startDate']));

		while($month <= $last) {

			$end = min(date('Y-m-t', strtotime($month)), $eFinancialYear['endDate']);

			if($end < $last) {
				$choices[] = $end;
			}

			$month = date('Y-m-01', strtotime($month.' + 1 MONTH'));

		}

		return array_reverse($choices);

	}

	/**
	 * Une ligne par tiers, triée par nom. Chaque ligne porte :
	 * - `key` : ce qui la désigne dans l'adresse ;
	 * - `eThirdParty` : le tiers, vide quand la ligne n'est reconnue que par son compte ;
	 * - `name` : le nom du tiers, à défaut l'intitulé du compte, à défaut NULL ;
	 * - `accounts` : les comptes que ses écritures portent ;
	 * - `sources` : les couples de compte et de tiers porté par la ligne qui la composent, par
	 *   lesquels ses écritures se relisent ;
	 * - `debit`, `credit` : ses mouvements jusqu'à la date ;
	 * - `balanceDebit`, `balanceCredit` : son solde, rangé dans sa colonne comme à la balance générale ;
	 * - `balance` : ce qui reste dû, positif dans le sens normal du compte (le client doit, la
	 *   structure doit au fournisseur) ;
	 * - `ages` : ce même reste par tranche, quand l'ancienneté est demandée.
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear, string $side, string $date, bool $withAges): array {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return [];
		}

		$classes = self::ACCOUNT_CLASSES[$side];

		$cOperation = Operation::model()
			->select([
				'accountLabel',
				'thirdParty' => ['name'],
				'debit' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(type = "'.Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->where(self::getClassesCondition($classes))
			->whereDate('<=', $date, if: $date < $eFinancialYear['endDate'])
			->group(['accountLabel', 'thirdParty'])
			->getCollection();

		$accountLabels = array_values(array_unique($cOperation->getColumn('accountLabel')));

		$cThirdPartyByAccount = self::getThirdPartiesByAccount($side, $accountLabels);
		$accountNames = self::getAccountNames($classes, $accountLabels);

		$rows = [];

		foreach($cOperation as $eOperation) {

			$eThirdParty = self::recognize($eOperation, $cThirdPartyByAccount);
			$key = self::getKey($eOperation, $eThirdParty);

			$rows[$key] ??= [
				'key' => $key,
				'eThirdParty' => $eThirdParty,
				'name' => $eThirdParty->notEmpty() ? $eThirdParty['name'] : ($accountNames[$eOperation['accountLabel']] ?? NULL),
				'accounts' => [],
				'sources' => [],
				'debit' => 0.0,
				'credit' => 0.0,
				'ages' => array_fill(0, count(self::AGES) + 1, 0.0),
			];

			$rows[$key]['accounts'][] = $eOperation['accountLabel'];
			$rows[$key]['sources'][] = [
				'accountLabel' => $eOperation['accountLabel'],
				'eThirdParty' => $eOperation['thirdParty'],
			];
			$rows[$key]['debit'] += $eOperation['debit'];
			$rows[$key]['credit'] += $eOperation['credit'];

		}

		if($withAges) {

			foreach(self::getAges($eFinancialYear, $side, $date, $cThirdPartyByAccount) as $key => $ages) {

				// Une ligne ouverte appartient toujours à un tiers que la première lecture a vu : les
				// deux requêtes portent les mêmes bornes.
				$rows[$key]['ages'] = $ages;

			}

		}

		foreach($rows as $key => $row) {

			$accounts = array_values(array_unique($row['accounts']));
			sort($accounts);

			$rows[$key]['accounts'] = $accounts;
			$rows[$key]['debit'] = round($row['debit'], 2);
			$rows[$key]['credit'] = round($row['credit'], 2);

			$balance = round($row['debit'] - $row['credit'], 2);

			$rows[$key]['balanceDebit'] = max($balance, 0.0);
			$rows[$key]['balanceCredit'] = max(-1 * $balance, 0.0);
			$rows[$key]['balance'] = self::sign($side, $balance);

		}

		uasort($rows, fn(array $a, array $b) => \L::getCollator()->compare($a['name'] ?? $a['accounts'][0], $b['name'] ?? $b['accounts'][0]));

		return $rows;

	}

	/**
	 * Les côtés où le tiers a une ligne dans `getByFinancialYear()` à la date par défaut de l'écran, avec
	 * la clé qui l'y désigne, fournisseur puis client. La fiche du tiers n'offre ainsi que des comptes où
	 * l'écran le trouve : une clé absente des lignes y retombe sur la liste.
	 *
	 * Les écritures se reconnaissent comme dans `recognize()` : par le tiers qu'elles portent, ou, sans
	 * tiers, par le numéro de compte de la fiche de leur côté.
	 *
	 * @return array<string, string>
	 */
	public static function getKeysByThirdParty(\financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdParty): array {

		if($eFinancialYear->acceptThirdPartyBalance() === FALSE) {
			return [];
		}

		$accountLabels = [
			self::SUPPLIER => $eThirdParty['supplierAccountNumber'],
			self::CUSTOMER => $eThirdParty['customerAccountNumber'],
		];

		$date = self::getSituationDate($eFinancialYear, NULL);

		$cOperation = Operation::model()
			->select(['accountLabel', 'thirdParty'])
			->whereFinancialYear($eFinancialYear)
			->where(self::getClassesCondition(array_merge(...array_values(self::ACCOUNT_CLASSES))))
			->whereDate('<=', $date, if: $date < $eFinancialYear['endDate'])
			->or(
				fn() => $this->whereThirdParty($eThirdParty),
				fn() => $this
					->whereThirdParty(NULL)
					->whereAccountLabel('IN', array_values(array_filter($accountLabels)))
			)
			->group(['accountLabel', 'thirdParty'])
			->getCollection();

		$keys = [];

		foreach($cOperation as $eOperation) {

			$side = self::getSide($eOperation['accountLabel']);

			if(
				$eOperation['thirdParty']->empty() and
				$eOperation['accountLabel'] !== $accountLabels[$side]
			) {
				continue;
			}

			$keys[$side] = self::getKey($eOperation, $eThirdParty);

		}

		// Dans l'ordre de `$accountLabels`, celui des deux comptes sur la fiche.
		return array_intersect_key(array_replace($accountLabels, $keys), $keys);

	}

	/**
	 * Ce qui reste dû au fournisseur sur ses comptes 401 et 404, sur tous les exercices ouverts, à-nouveaux
	 * compris : le crédit moins le débit, sur les lignes d'`applySupplierLines()`. L'écriture en cours
	 * d'enregistrement, déjà en base dans sa transaction, se retire par son `hash`.
	 */
	public static function getSupplierBalance(\thirdParty\ThirdParty $eThirdParty, array $accountLabels, string $hashExcluded): float {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->empty()) {
			return 0.0;
		}

		$mOperation = self::applySupplierLines(Operation::model(), $eThirdParty, $accountLabels, $cFinancialYear)
			->whereHash('!=', $hashExcluded);

		return self::getNetCredit($mOperation);

	}

	/**
	 * Ce que les lignes sans tiers des comptes collectifs 401 et 404 laissent au crédit sur tous les exercices
	 * ouverts, souvent des à-nouveaux de tête que l'ouverture n'a pas détaillés par tiers, net de ce que les
	 * fournisseurs débiteurs en ont déjà pris. Le reliquat couvre ce que la dette d'un fournisseur ne couvre
	 * pas, et ne couvre qu'une fois : sans le retirer de ce que les règlements orphelins passés ont consommé,
	 * le même crédit couvrirait chaque nouveau règlement. La mesure des règlements orphelins
	 * (`journal/configure/bankSupplierAuditAi`) consomme le même reliquat (décidé le 2026-11-09).
	 */
	public static function getSupplierCollectiveBalance(string $hashExcluded): float {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->empty()) {
			return 0.0;
		}

		$mOperation = self::applyOpenings(Operation::model(), $cFinancialYear)
			->whereFinancialYear('IN', $cFinancialYear)
			->whereThirdParty(NULL)
			->whereAccountLabel('IN', self::getSupplierAccountLabelsCollective())
			->whereHash('!=', $hashExcluded);

		$collective = self::getNetCredit($mOperation);

		$cOperationDebtor = self::applyOpenings(Operation::model(), $cFinancialYear)
			->select([
				'thirdParty',
				'debtor' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereThirdParty('!=', NULL)
			->where(self::getClassesCondition(self::ACCOUNT_CLASSES[self::SUPPLIER]))
			->whereHash('!=', $hashExcluded)
			->group('thirdParty')
			->having('debtor > 0')
			->getCollection();

		return round($collective - $cOperationDebtor->sum('debtor'), 2);

	}

	/**
	 * Les lignes 401 et 404 qui portent la dette du fournisseur sur les exercices ouverts : celles de son tiers,
	 * et celles sans tiers d'un sous-compte propre, le sien ou celui de la saisie, car un à-nouveau repris d'un
	 * cabinet y porte souvent la dette sans nommer le fournisseur. Jamais celles du compte collectif, où le même
	 * reliquat couvrirait tous les fournisseurs à la fois. Le solde et la recherche d'une facture ouverte
	 * (`BankLib::getOpenInvoice()`) les lisent ainsi tous deux, pour juger la même dette.
	 */
	public static function applySupplierLines(OperationModel $mOperation, \thirdParty\ThirdParty $eThirdParty, array $accountLabels, \Collection $cFinancialYear): OperationModel {

		$accountLabelsOwn = self::getSupplierAccountLabelsOwn($eThirdParty, $accountLabels);

		$conditions = [];

		if($eThirdParty->notEmpty()) {
			$conditions[] = 'thirdParty = '.$eThirdParty['id'];
		}

		if($accountLabelsOwn !== []) {
			$conditions[] = '(thirdParty IS NULL AND accountLabel IN ('.implode(', ', array_map(fn(string $accountLabel) => Operation::model()->format($accountLabel), $accountLabelsOwn)).'))';
		}

		// Ni tiers ni sous-compte propre : aucune ligne n'est la dette de ce fournisseur plutôt que d'un autre
		if($conditions === []) {
			$conditions[] = 'FALSE';
		}

		return self::applyOpenings($mOperation, $cFinancialYear)
			->whereFinancialYear('IN', $cFinancialYear)
			->where(self::getClassesCondition(self::ACCOUNT_CLASSES[self::SUPPLIER]))
			->where('('.implode(' OR ', $conditions).')');

	}

	// Les à-nouveaux d'un exercice dont le précédent est encore ouvert reportent des lignes que la somme lit déjà
	private static function applyOpenings(OperationModel $mOperation, \Collection $cFinancialYear): OperationModel {

		$financialYearsReported = [];

		foreach($cFinancialYear as $eFinancialYear) {

			$previousEndDate = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));

			if($cFinancialYear->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] === $previousEndDate)->notEmpty()) {
				$financialYearsReported[] = $eFinancialYear['id'];
			}

		}

		if($financialYearsReported !== []) {
			$mOperation->where('NOT (isOpening = 1 AND financialYear IN ('.implode(', ', $financialYearsReported).'))');
		}

		return $mOperation;

	}

	// Les sous-comptes propres du fournisseur : le sien, et ceux de la saisie qui ne sont pas le compte collectif
	private static function getSupplierAccountLabelsOwn(\thirdParty\ThirdParty $eThirdParty, array $accountLabels): array {

		if($eThirdParty->notEmpty()) {

			$eThirdParty->expects(['supplierAccountNumber']);

			if($eThirdParty['supplierAccountNumber'] !== NULL) {
				$accountLabels[] = $eThirdParty['supplierAccountNumber'];
			}

		}

		return array_values(array_diff(array_unique($accountLabels), self::getSupplierAccountLabelsCollective()));

	}

	private static function getSupplierAccountLabelsCollective(): array {
		return array_map(fn(string $class) => \account\AccountLabelLib::pad($class), self::ACCOUNT_CLASSES[self::SUPPLIER]);
	}

	private static function getNetCredit(OperationModel $mOperation): float {

		$eOperation = $mOperation
			->select([
				'debit' => new \Sql('COALESCE(SUM(IF(type = "'.Operation::DEBIT.'", amount, 0)), 0)', 'float'),
				'credit' => new \Sql('COALESCE(SUM(IF(type = "'.Operation::CREDIT.'", amount, 0)), 0)', 'float'),
			])
			->get();

		return round($eOperation['credit'] - $eOperation['debit'], 2);

	}

	/**
	 * Ce qui reste dû par tranche de retard, pour chaque tiers qui a des lignes ouvertes à la date.
	 *
	 * Le retard part de l'échéance du document, à défaut de la date de la pièce : un règlement ou un
	 * avoir non lettré se range donc à sa propre date. Un à-nouveau part de sa date de pièce, celle
	 * de la ligne qu'il reporte (bout 34), et non du premier jour de l'exercice qui le date.
	 *
	 * @return array<string, float[]>
	 */
	private static function getAges(\financialYear\FinancialYear $eFinancialYear, string $side, string $date, \Collection $cThirdPartyByAccount): array {

		$cOperation = Operation::model()
			->select(['id', 'accountLabel', 'thirdParty' => ['name'], 'date', 'documentDate', 'isOpening', 'hash', 'amount', 'type'])
			->whereFinancialYear($eFinancialYear)
			->where(self::getClassesCondition(self::ACCOUNT_CLASSES[$side]))
			->whereDate('<=', $date, if: $date < $eFinancialYear['endDate'])
			->where('letteredAt IS NULL OR letteredAt > '.Operation::model()->format($date))
			->getCollection();

		$dueDates = self::getDueDates(array_values(array_unique(array_filter($cOperation->getColumn('hash')))));

		$ages = [];

		foreach($cOperation as $eOperation) {

			$key = self::getKey($eOperation, self::recognize($eOperation, $cThirdPartyByAccount));

			$ages[$key] ??= array_fill(0, count(self::AGES) + 1, 0.0);

			$amount = match($eOperation['type']) {
				Operation::DEBIT => $eOperation['amount'],
				Operation::CREDIT => -1 * $eOperation['amount'],
			};

			if($eOperation['isOpening']) {
				$from = $eOperation['documentDate'] ?? $eOperation['date'];
			} else {
				$from = $dueDates[$eOperation['hash']] ?? $eOperation['date'];
			}

			$ages[$key][self::getAge($from, $date)] += self::sign($side, $amount);

		}

		return array_map(fn(array $values) => array_map(fn(float $value) => round($value, 2), $values), $ages);

	}

	/** Le rang de la tranche d'une ligne : 0 pour non échu, puis une par borne de `AGES`, la dernière ouverte. */
	public static function getAge(string $from, string $date): int {

		$days = (int)round((strtotime($date) - strtotime($from)) / 86400);

		foreach(self::AGES as $position => $limit) {
			if($days <= $limit) {
				return $position;
			}
		}

		return count(self::AGES);

	}

	/**
	 * Le document dont chaque groupe d'écritures est la pièce, par empreinte : la vente, la facture de
	 * vente ou la facture électronique, avec son échéance quand il en porte une.
	 *
	 * L'empreinte se cherche d'abord sur le document, puis sur son règlement. Un document importé avec
	 * son règlement en une seule pièce ne porte pas d'empreinte : c'est son règlement qui la porte, et
	 * la pièce de règlement d'un document importé à l'engagement est dans le même cas. Les deux
	 * remontent ainsi au document qu'ils soldent, avec son échéance.
	 *
	 * Des lectures séparées, et jamais une jointure : la vente, sa facture et leur règlement vivent
	 * dans la base commune, où une empreinte n'est propre qu'à sa structure. La facture électronique
	 * vit dans la base de la structure.
	 *
	 * @return array<string, array{eSale: \selling\Sale, eInvoice: \selling\Invoice, eInvoicing: \invoicing\Invoicing, dueDate: ?string}>
	 */
	private static function getDocuments(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$documents = [];
		$empty = self::getDocumentEmpty();

		$cSale = \selling\Sale::model()
			->select(['id', 'document', 'accountingHash'])
			->whereStructure(\structure\Structure::getConnected())
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		foreach($cSale as $eSale) {
			$documents[$eSale['accountingHash']] = ['eSale' => $eSale] + $empty;
		}

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'number', 'accountingHash', 'dueDate'])
			->whereStructure(\structure\Structure::getConnected())
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		foreach($cInvoice as $eInvoice) {
			$documents[$eInvoice['accountingHash']] = ['eInvoice' => $eInvoice, 'dueDate' => $eInvoice['dueDate']] + ($documents[$eInvoice['accountingHash']] ?? $empty);
		}

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'accountingHash', 'paymentDueDate'])
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {
			$documents[$eInvoicing['accountingHash']] = ['eInvoicing' => $eInvoicing, 'dueDate' => $eInvoicing['paymentDueDate']] + ($documents[$eInvoicing['accountingHash']] ?? $empty);
		}

		return $documents + self::getDocumentsByPayment(array_values(array_diff($hashes, array_keys($documents))));

	}

	/**
	 * Le document que solde le règlement dont chaque groupe d'écritures est la pièce, par empreinte.
	 *
	 * @return array<string, array{eSale: \selling\Sale, eInvoice: \selling\Invoice, eInvoicing: \invoicing\Invoicing, dueDate: ?string}>
	 */
	private static function getDocumentsByPayment(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(['id', 'accountingHash', 'sale' => ['document'], 'invoice' => ['number', 'dueDate'], 'invoicing'])
			->whereStructure(\structure\Structure::getConnected())
			->whereAccountingHash('IN', $hashes)
			->sort(['id' => SORT_ASC])
			->getCollection();

		// La facture électronique vit dans la base de la structure : elle se relit par ses identifiants.
		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'paymentDueDate'])
			->whereId('IN', $cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['invoicing']->notEmpty())->getColumnCollection('invoicing')->getIds())
			->getCollection(NULL, NULL, 'id');

		$documents = [];

		foreach($cPayment as $ePayment) {

			// Plusieurs règlements d'une même pièce soldent le même document : le premier suffit.
			if(array_key_exists($ePayment['accountingHash'], $documents)) {
				continue;
			}

			$document = self::getDocumentEmpty();

			if($ePayment['sale']->notEmpty()) {
				$document['eSale'] = $ePayment['sale'];
			}

			if($ePayment['invoice']->notEmpty()) {
				$document['eInvoice'] = $ePayment['invoice'];
				$document['dueDate'] = $ePayment['invoice']['dueDate'];
			}

			if($ePayment['invoicing']->notEmpty() and $cInvoicing->offsetExists($ePayment['invoicing']['id'])) {
				$document['eInvoicing'] = $cInvoicing[$ePayment['invoicing']['id']];
				$document['dueDate'] = $document['eInvoicing']['paymentDueDate'];
			}

			$documents[$ePayment['accountingHash']] = $document;

		}

		return $documents;

	}

	/** Une écriture qui n'est la pièce d'aucun document : saisie à la main, reprise d'un cabinet, règlement. */
	private static function getDocumentEmpty(): array {

		return [
			'eSale' => new \selling\Sale(),
			'eInvoice' => new \selling\Invoice(),
			'eInvoicing' => new \invoicing\Invoicing(),
			'dueDate' => NULL,
		];

	}

	/**
	 * L'échéance des documents qui en portent une, par empreinte.
	 *
	 * @return array<string, string>
	 */
	private static function getDueDates(array $hashes): array {

		return array_filter(array_map(fn(array $document) => $document['dueDate'], self::getDocuments($hashes)));

	}

	/**
	 * Les écritures d'un tiers à la date, rangées par compte puis par date comme au grand livre. Sans
	 * les écritures lettrées, il ne reste que les lignes ouvertes : un groupe lettré se soldant à zéro,
	 * le solde est le même dans les deux lectures.
	 *
	 * Les écritures se relisent par les couples de compte et de tiers qui composent la ligne du tiers,
	 * pour que cette lecture et son solde dans la liste ne puissent pas diverger.
	 *
	 * Chaque écriture porte :
	 * - `eOperation` ;
	 * - `eSale`, `eInvoice`, `eInvoicing` : la vente, la facture ou la facture électronique dont elle
	 *   est la pièce, vides sinon ;
	 * - `dueDate` : l'échéance de ce document ;
	 * - `lettering` : sa lettre, si elle est posée à la date, ou celle de son groupe partiel à la date
 *   du jour, la date où ce groupe a été posé n'étant pas gardée ;
	 * - `debit`, `credit` : son montant dans sa colonne, l'autre à NULL ;
	 * - `amount` : ce même montant, positif quand il augmente ce qui reste dû ;
	 * - `balance` : le solde progressif du compte, positif dans le sens normal du compte.
	 *
	 * Le livre porte aussi `count`, `debit`, `credit`, le solde rangé dans sa colonne (`balanceDebit`,
	 * `balanceCredit`), `balance` (ce que le tiers doit, ou ce qui lui est dû, tous comptes confondus), `hasLettered`, vrai dès qu'une écriture est lettrée à la date,
	 * affichée ou non, `letterings` (par lettre affichée, le nombre de ses écritures, la date du lettrage et, pour un groupe partiel, `due`, ce qui en reste dû, négatif quand il a été réglé en trop), `hasOpen`, vrai dès qu'une écriture affichée est ouverte, que chaque compte porte aussi pour les siennes, et `hasPartial`, vrai dès qu'une écriture affichée porte une lettre partielle.
	 */
	public static function getOperations(\financialYear\FinancialYear $eFinancialYear, string $side, array $row, string $date, bool $withLettered): array {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return self::getBookEmpty();
		}

		$cOperation = Operation::model()
			->select(self::getBookSelection())
			->whereFinancialYear($eFinancialYear)
			->whereDate('<=', $date, if: $date < $eFinancialYear['endDate'])
			->where(self::getSourcesCondition($row))
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$documents = self::getDocuments(array_values(array_unique(array_filter($cOperation->getColumn('hash')))));
		$accountNames = self::getAccountNames(self::ACCOUNT_CLASSES[$side], $row['accounts'], withCollective: TRUE);

		return self::buildBook($eFinancialYear, $side, $cOperation, $documents, $accountNames, $date, $withLettered);

	}

	/**
	 * Le grand livre des tiers : le livre de chaque tiers de `$rows`, tel que `getOperations()` le rend,
	 * par clé et dans l'ordre de la liste. Une seule lecture des écritures du côté, chacune rendue à
	 * son tiers comme `getByFinancialYear()` l'y range, et non une lecture par tiers : un côté peut en
	 * compter plusieurs centaines.
	 *
	 * Un tiers dont tout est lettré à la date garde son livre, vide d'écritures quand les lettrées sont
	 * écartées : c'est lui qui dit qu'il en reste à montrer.
	 *
	 * @return array<string, array>
	 */
	public static function getBooks(\financialYear\FinancialYear $eFinancialYear, string $side, array $rows, string $date, bool $withLettered): array {

		if($eFinancialYear->isAccrualEnabled() === FALSE or $rows === []) {
			return [];
		}

		$classes = self::ACCOUNT_CLASSES[$side];

		$cOperationAll = Operation::model()
			->select(self::getBookSelection() + ['thirdParty' => ['name']])
			->whereFinancialYear($eFinancialYear)
			->where(self::getClassesCondition($classes))
			->whereDate('<=', $date, if: $date < $eFinancialYear['endDate'])
			->sort(['accountLabel' => SORT_ASC, 'date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$accountLabels = array_values(array_unique($cOperationAll->getColumn('accountLabel')));

		$cThirdPartyByAccount = self::getThirdPartiesByAccount($side, $accountLabels);
		$accountNames = self::getAccountNames($classes, $accountLabels, withCollective: TRUE);

		$operations = [];
		$hashes = [];

		foreach($cOperationAll as $eOperation) {

			$key = self::getKey($eOperation, self::recognize($eOperation, $cThirdPartyByAccount));

			$operations[$key] ??= new \Collection();
			$operations[$key][] = $eOperation;

			if($eOperation['hash'] !== NULL) {
				$hashes[$eOperation['hash']] = TRUE;
			}

		}

		$documents = self::getDocuments(array_keys($hashes));

		$books = [];

		foreach($rows as $key => $row) {

			if(array_key_exists($key, $operations) === FALSE) {
				continue;
			}

			$books[$key] = self::buildBook($eFinancialYear, $side, $operations[$key], $documents, $accountNames, $date, $withLettered);

		}

		return $books;

	}

	/**
	 * Ce que les livres affichés totalisent, le pied du grand livre des tiers : les mouvements, le
	 * solde rangé dans sa colonne et dans le sens normal du côté.
	 */
	public static function getBooksTotals(string $side, array $books): array {

		$debit = round(array_sum(array_column($books, 'debit')), 2);
		$credit = round(array_sum(array_column($books, 'credit')), 2);
		$balance = round($debit - $credit, 2);

		return [
			'debit' => $debit,
			'credit' => $credit,
			'balanceDebit' => max($balance, 0.0),
			'balanceCredit' => max(-1 * $balance, 0.0),
			'balance' => self::sign($side, $balance),
		];

	}

	private static function getBookSelection(): array {
		return ['id', 'accountLabel', 'date', 'document', 'description', 'hash', 'amount', 'type', 'lettering', 'letteredAt'];
	}

	private static function getBookEmpty(): array {

		return [
			'accounts' => [],
			'count' => 0,
			'hasLettered' => FALSE,
			'hasOpen' => FALSE,
			'hasPartial' => FALSE,
			'letterings' => [],
			'debit' => 0.0,
			'credit' => 0.0,
			'balanceDebit' => 0.0,
			'balanceCredit' => 0.0,
			'balance' => 0.0,
		];

	}

	/** Le livre d'un tiers depuis ses écritures, rangées par compte puis par date (`getOperations()`). */
	private static function buildBook(\financialYear\FinancialYear $eFinancialYear, string $side, \Collection $cOperation, array $documents, array $accountNames, string $date, bool $withLettered): array {

		$book = self::getBookEmpty();

		$isToday = ($date === self::getSituationDate($eFinancialYear, NULL));

		foreach($cOperation as $eOperation) {

			$isLettered = ($eOperation['letteredAt'] !== NULL and $eOperation['letteredAt'] <= $date);
			$isPartial = ($isToday and $eOperation['lettering'] !== NULL and $eOperation['letteredAt'] === NULL);

			if($isLettered) {

				$book['hasLettered'] = TRUE;

				if($withLettered === FALSE) {
					continue;
				}

				$book['letterings'][$eOperation['lettering']] ??= ['count' => 0, 'letteredAt' => $eOperation['letteredAt']];
				$book['letterings'][$eOperation['lettering']]['count']++;

			}

			$accountLabel = $eOperation['accountLabel'];

			$book['accounts'][$accountLabel] ??= [
				'accountLabel' => $accountLabel,
				'name' => $accountNames[$accountLabel] ?? NULL,
				'lines' => [],
				'hasOpen' => FALSE,
				'balance' => 0.0,
			];

			// La lettre portée par la ligne décide, et non celle que la date d'arrêté laisse voir : une
			// écriture lettrée après la date se lit ouverte, mais ne se relettre pas.
			if($eOperation['letteredAt'] === NULL) {
				$book['hasOpen'] = TRUE;
				$book['accounts'][$accountLabel]['hasOpen'] = TRUE;
			}

			[$debit, $credit] = match($eOperation['type']) {
				Operation::DEBIT => [$eOperation['amount'], NULL],
				Operation::CREDIT => [NULL, $eOperation['amount']],
			};

			$amount = self::sign($side, ($debit ?? 0.0) - ($credit ?? 0.0));
			$balance = round($book['accounts'][$accountLabel]['balance'] + $amount, 2) + 0.0;

			if($isPartial) {

				$book['hasPartial'] = TRUE;

				$book['letterings'][$eOperation['lettering']] ??= ['count' => 0, 'letteredAt' => NULL, 'due' => 0.0];
				$book['letterings'][$eOperation['lettering']]['count']++;
				$book['letterings'][$eOperation['lettering']]['due'] = round($book['letterings'][$eOperation['lettering']]['due'] + $amount, 2);

			}

			$document = $documents[$eOperation['hash']] ?? self::getDocumentEmpty();

			$book['accounts'][$accountLabel]['balance'] = $balance;
			$book['accounts'][$accountLabel]['lines'][] = [
				'eOperation' => $eOperation,
				'eSale' => $document['eSale'],
				'eInvoice' => $document['eInvoice'],
				'eInvoicing' => $document['eInvoicing'],
				'dueDate' => $document['dueDate'],
				'lettering' => ($isLettered or $isPartial) ? $eOperation['lettering'] : NULL,
				'amount' => $amount,
				'debit' => $debit,
				'credit' => $credit,
				'balance' => $balance,
			];

			$book['count']++;
			$book['debit'] += $debit ?? 0.0;
			$book['credit'] += $credit ?? 0.0;

		}

		$book['debit'] = round($book['debit'], 2);
		$book['credit'] = round($book['credit'], 2);

		$balance = round($book['debit'] - $book['credit'], 2);

		$book['balanceDebit'] = max($balance, 0.0);
		$book['balanceCredit'] = max(-1 * $balance, 0.0);
		$book['balance'] = self::sign($side, $balance);

		return $book;

	}

	/**
	 * Les écritures ouvertes de ce tiers, sans lettre ou d'un groupe partiel, parmi celles désignées :
	 * ce que le lettrage manuel (bout 22) a le droit de réunir. Un identifiant posté qui n'est pas une écriture
	 * ouverte du tiers ne revient pas, et c'est à cet écart que `LetteringLib::letter()` refuse.
	 */
	public static function getOpenOperations(\financialYear\FinancialYear $eFinancialYear, array $row, array $ids): \Collection {

		if($ids === [] or $eFinancialYear->isAccrualEnabled() === FALSE) {
			return new \Collection();
		}

		return Operation::model()
			->select(['id', 'accountLabel', 'date', 'amount', 'type', 'lettering'])
			->whereFinancialYear($eFinancialYear)
			->whereId('IN', $ids)
			->whereLetteredAt(NULL)
			->where(self::getSourcesCondition($row))
			->getCollection();

	}

	/** Les écritures de ce tiers qui portent cette lettre : vide quand la lettre appartient à un autre tiers. */
	public static function getLetteredOperations(\financialYear\FinancialYear $eFinancialYear, array $row, string $lettering): \Collection {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return new \Collection();
		}

		return Operation::model()
			->select(['id', 'lettering'])
			->whereFinancialYear($eFinancialYear)
			->whereLettering($lettering)
			->where(self::getSourcesCondition($row))
			->getCollection();

	}

	/**
	 * Pose sur chaque opération bancaire ce que la colonne de lettrage de la liste affiche (arbitré le
	 * 05/10/2026) :
	 * - `hasThirdPartyLine` : une de ses écritures porte une ligne de tiers d'un exercice à l'engagement,
	 *   ce qui fait paraître la colonne sur la page ;
	 * - `letterings` : un groupe par lettre de ses lignes de tiers, dans l'ordre des lettres, avec ce que
	 *   le menu de l'écran des comptes de tiers en dit (`count`, `letteredAt`, `due` pour un groupe
	 *   partiel, signé comme `getOperations()`), le tiers (`name`) et de quoi ouvrir son compte
	 *   (`side`, `key`, `eFinancialYear`) ;
	 * - `unletteredAmount` : le solde de ses lignes de tiers sans lettre, en valeur absolue, la part d'un
	 *   virement restée hors du groupe après la coupe d'un trop-perçu, que le relevé PDF écrit déjà.
	 *
	 * Une passe bornée pour toute la page, jamais une requête par opération : la lettre des lignes de
	 * tiers liées, toutes les lignes des groupes qu'elles portent, qui dépassent l'opération (la facture,
	 * les autres règlements), puis les fiches qui reconnaissent un compte sans tiers, une requête par
	 * côté. Le lien d'une opération porte chacune de ses lignes, celle de tiers comprise
	 * (`OperationCashflow::getSelection()`).
	 *
	 * Un groupe se désigne par l'exercice, le compte et la lettre : la suite des lettres est celle de
	 * l'exercice, mais une reprise de cabinet garde les siennes, qui peuvent se répéter d'un compte à
	 * l'autre.
	 */
	public static function attachLetterings(\Collection $cCashflow): void {

		$operationIds = [];

		foreach($cCashflow as $eCashflow) {

			$eCashflow['hasThirdPartyLine'] = FALSE;
			$eCashflow['letterings'] = [];
			$eCashflow['unletteredAmount'] = 0.0;

			foreach($eCashflow['cOperationCashflow'] as $eOperationCashflow) {

				$eOperation = $eOperationCashflow['operation'];

				if(
					$eOperation['financialYear']->isAccrualEnabled() and
					\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)
				) {
					$eCashflow['hasThirdPartyLine'] = TRUE;
					$operationIds[] = $eOperation['id'];
				}

			}

		}

		if($operationIds === []) {
			return;
		}

		$cOperation = Operation::model()
			->select(['id', 'accountLabel', 'amount', 'type', 'lettering', 'letteredAt', 'financialYear', 'thirdParty' => ['name']])
			->whereId('IN', array_unique($operationIds))
			->getCollection(index: 'id');

		$described = self::describeLetterings($cOperation->find(fn(Operation $eOperation) => $eOperation['lettering'] !== NULL));

		foreach($cCashflow as $eCashflow) {

			$letterings = [];
			$unletteredAmount = 0.0;

			foreach($eCashflow['cOperationCashflow'] as $eOperationCashflow) {

				$operationId = $eOperationCashflow['operation']['id'];

				if($cOperation->offsetExists($operationId) === FALSE) {
					continue;
				}

				$eOperation = $cOperation[$operationId];

				if($eOperation['lettering'] === NULL) {
					$unletteredAmount += match($eOperation['type']) {
						Operation::DEBIT => $eOperation['amount'],
						Operation::CREDIT => -1 * $eOperation['amount'],
					};
					continue;
				}

				$group = self::getLetteringGroupKey($eOperation);
				$letterings[$group] ??= $described[$group];

			}

			usort($letterings, fn(array $first, array $second) => [strlen($first['lettering']), strtoupper($first['lettering'])] <=> [strlen($second['lettering']), strtoupper($second['lettering'])]);

			$eCashflow['letterings'] = $letterings;
			$eCashflow['unletteredAmount'] = round(abs($unletteredAmount), 2);

		}

	}

	/**
	 * Ce que le menu d'une lettre dit de chaque groupe que portent ces écritures lettrées, rangé par
	 * `getLetteringGroupKey()` : `count`, `letteredAt` et `due` (`getLetteringGroups()`), la lettre
	 * (`lettering`), le tiers (`name`) et de quoi ouvrir son compte (`side`, `key`, `eFinancialYear`).
	 * Partagé par la liste des opérations bancaires et le grand livre, pour qu'une lettre se décrive
	 * pareil sur les deux écrans.
	 *
	 * Les écritures portent `accountLabel`, `amount`, `type`, `lettering`, `letteredAt`,
	 * `financialYear` et `thirdParty` avec son nom.
	 *
	 * @return array<string, array>
	 */
	public static function describeLetterings(\Collection $cOperationLettered): array {

		$groups = self::getLetteringGroups($cOperationLettered);
		$thirdParties = self::recognizeByAccount($cOperationLettered);

		$letterings = [];

		foreach($cOperationLettered as $eOperation) {

			$group = self::getLetteringGroupKey($eOperation);

			if(array_key_exists($group, $letterings)) {
				continue;
			}

			$side = self::getSide($eOperation['accountLabel']);
			$eThirdParty = self::recognize($eOperation, $thirdParties[$side]);

			$letterings[$group] = $groups[$group] + [
				'lettering' => $eOperation['lettering'],
				'name' => $eThirdParty->empty() ? $eOperation['accountLabel'] : $eThirdParty['name'],
				'side' => $side,
				'key' => self::getKey($eOperation, $eThirdParty),
				'eFinancialYear' => $eOperation['financialYear'],
			];

		}

		return $letterings;

	}

	/**
	 * Toutes les lignes des groupes que portent ces écritures, réunies par groupe : leur nombre, la date
	 * du lettrage, et pour un groupe partiel ce qui en reste dû, signé du côté du compte.
	 *
	 * @return array<string, array{count: int, letteredAt: ?string, due: float}>
	 */
	private static function getLetteringGroups(\Collection $cOperationLettered): array {

		if($cOperationLettered->empty()) {
			return [];
		}

		$cOperationGroup = Operation::model()
			->select(['accountLabel', 'amount', 'type', 'lettering', 'letteredAt', 'financialYear'])
			->whereFinancialYear('IN', array_unique($cOperationLettered->getColumnCollection('financialYear')->getIds()))
			->whereLettering('IN', array_values(array_unique($cOperationLettered->getColumn('lettering'))))
			->getCollection();

		$groups = [];

		foreach($cOperationGroup as $eOperation) {

			$group = self::getLetteringGroupKey($eOperation);

			$groups[$group] ??= ['count' => 0, 'letteredAt' => $eOperation['letteredAt'], 'due' => 0.0];
			$groups[$group]['count']++;

			$amount = match($eOperation['type']) {
				Operation::DEBIT => $eOperation['amount'],
				Operation::CREDIT => -1 * $eOperation['amount'],
			};

			$groups[$group]['due'] = round($groups[$group]['due'] + self::sign(self::getSide($eOperation['accountLabel']), $amount), 2);

		}

		return $groups;

	}

	public static function getLetteringGroupKey(Operation $eOperation): string {
		return $eOperation['financialYear']['id'].'|'.$eOperation['accountLabel'].'|'.$eOperation['lettering'];
	}

	/** Le côté de l'écran des comptes de tiers qui montre ce compte. */
	private static function getSide(string $accountLabel): string {

		return \account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) ? self::CUSTOMER : self::SUPPLIER;

	}

	/**
	 * Les tiers dont la fiche porte le compte d'une ligne sans tiers, par côté puis par compte, que
	 * `recognize()` attend : une reprise de cabinet désigne ses tiers par le compte seulement.
	 *
	 * @return array<string, \Collection>
	 */
	private static function recognizeByAccount(\Collection $cOperationLettered): array {

		$accountLabels = [self::CUSTOMER => [], self::SUPPLIER => []];

		foreach($cOperationLettered as $eOperation) {

			if($eOperation['thirdParty']->empty()) {
				$accountLabels[self::getSide($eOperation['accountLabel'])][] = $eOperation['accountLabel'];
			}

		}

		return [
			self::CUSTOMER => self::getThirdPartiesByAccount(self::CUSTOMER, array_values(array_unique($accountLabels[self::CUSTOMER]))),
			self::SUPPLIER => self::getThirdPartiesByAccount(self::SUPPLIER, array_values(array_unique($accountLabels[self::SUPPLIER]))),
		];

	}

	/**
	 * Un tiers est la réunion de couples de compte et de tiers porté par la ligne (`sources`) : la
	 * condition les énumère, parenthésée pour se composer avec les autres conditions de la requête.
	 */
	private static function getSourcesCondition(array $row): string {

		$conditions = [];

		foreach($row['sources'] as $source) {

			$conditions[] = '('.
				'accountLabel = '.Operation::model()->format($source['accountLabel']).' AND '.
				($source['eThirdParty']->empty() ? 'thirdParty IS NULL' : 'thirdParty = '.$source['eThirdParty']['id']).
			')';

		}

		return '('.implode(' OR ', $conditions).')';

	}

	/**
	 * Le tiers d'une ligne : celui qu'elle porte, sinon celui dont la fiche porte son numéro de compte.
	 * Une comptabilité reprise d'un cabinet désigne ses tiers par le compte et ne pose aucun tiers sur
	 * la ligne (97 % des lignes de 401 et 411 mesurées le 20/09/2026).
	 */
	private static function recognize(Operation $eOperation, \Collection $cThirdPartyByAccount): \thirdParty\ThirdParty {

		if($eOperation['thirdParty']->notEmpty()) {
			return $eOperation['thirdParty'];
		}

		if($cThirdPartyByAccount->offsetExists($eOperation['accountLabel'])) {
			return $cThirdPartyByAccount[$eOperation['accountLabel']];
		}

		return new \thirdParty\ThirdParty();

	}

	public static function getKey(Operation $eOperation, \thirdParty\ThirdParty $eThirdParty): string {

		if($eThirdParty->notEmpty()) {
			return 'thirdParty-'.$eThirdParty['id'];
		}

		return 'account-'.$eOperation['accountLabel'];

	}

	/** Les tiers dont la fiche porte un de ces numéros de compte, du côté regardé, rangés par numéro. */
	private static function getThirdPartiesByAccount(string $side, array $accountLabels): \Collection {

		if($accountLabels === []) {
			return new \Collection();
		}

		$property = match($side) {
			self::CUSTOMER => 'customerAccountNumber',
			self::SUPPLIER => 'supplierAccountNumber',
		};

		return \thirdParty\ThirdParty::model()
			->select(['id', 'name', $property])
			->where($property, 'IN', $accountLabels)
			->getCollection(index: $property);

	}

	/**
	 * L'intitulé des comptes que le plan de la structure détaille sous le compte collectif. Le compte
	 * collectif lui-même ne nomme personne.
	 *
	 * @return array<string, string>
	 */
	private static function getAccountNames(array $classes, array $accountLabels, bool $withCollective = FALSE): array {

		$cAccount = \account\Account::model()
			->select(['class', 'description'])
			->where('('.implode(' OR ', array_map(fn(string $class) => 'class LIKE '.\account\Account::model()->format($class.'%'), $classes)).')')
			->getCollection();

		$names = [];

		foreach($accountLabels as $accountLabel) {

			$trimmed = rtrim($accountLabel, '0');

			if(in_array($trimmed, $classes, TRUE) and $withCollective === FALSE) {
				continue;
			}

			$cAccountFound = $cAccount->find(fn(\account\Account $eAccount) => rtrim($eAccount['class'], '0') === $trimmed);

			if($cAccountFound->empty() and $withCollective) {
				$cAccountFound = $cAccount->find(fn(\account\Account $eAccount) => in_array(rtrim($eAccount['class'], '0'), $classes, TRUE) and str_starts_with($trimmed, rtrim($eAccount['class'], '0')));
			}

			if($cAccountFound->notEmpty()) {
				$names[$accountLabel] = $cAccountFound->first()['description'];
			}

		}

		return $names;

	}

	/**
	 * Le client de vente de chaque tiers, par identifiant de tiers : c'est côté vente que se lisent ses
	 * factures et que se font les relances. Un tiers relié à plusieurs clients rend le plus ancien.
	 */
	public static function getCustomers(array $rows): \Collection {

		$cThirdParty = new \Collection();

		foreach($rows as $row) {
			if($row['eThirdParty']->notEmpty()) {
				$cThirdParty[] = $row['eThirdParty'];
			}
		}

		if($cThirdParty->empty()) {
			return new \Collection();
		}

		$cCustomer = \selling\Customer::model()
			->select(['id', 'thirdParty'])
			->whereStructure(\structure\Structure::getConnected())
			->whereThirdParty('IN', $cThirdParty)
			->sort(['id' => SORT_DESC])
			->getCollection();

		$cCustomerByThirdParty = new \Collection();

		foreach($cCustomer as $eCustomer) {
			$cCustomerByThirdParty[$eCustomer['thirdParty']['id']] = $eCustomer;
		}

		return $cCustomerByThirdParty;

	}

	/** Un tiers est soldé quand il ne reste rien, dans aucun sens. */
	public static function isSettled(array $row): bool {
		return $row['balance'] === 0.0;
	}

	/**
	 * Les tiers soldés ne se demandent que dans la lecture des soldes, où ils servent à recouper le
	 * compte collectif. L'ancienneté dit qui doit quoi et depuis quand : un tiers soldé n'y doit rien,
	 * et ses lignes non lettrées s'y rangeraient une à une en montants qui s'annulent d'une tranche
	 * à l'autre (720,00 en retard de plus de 90 jours pour un client qui a tout réglé).
	 */
	public static function acceptSettled(string $view): bool {
		return $view === self::VIEW_BALANCE;
	}

	/** Les lignes que la liste montre : un tiers soldé ne s'affiche que si on le demande. */
	public static function applyFilters(array $rows, bool $withSettled): array {

		if($withSettled) {
			return $rows;
		}

		return array_filter($rows, fn(array $row) => self::isSettled($row) === FALSE);

	}

	public static function getTotals(array $rows): array {

		$totals = [
			'debit' => 0.0,
			'credit' => 0.0,
			'balanceDebit' => 0.0,
			'balanceCredit' => 0.0,
			'balance' => 0.0,
			'ages' => array_fill(0, count(self::AGES) + 1, 0.0),
		];

		foreach($rows as $row) {

			$totals['debit'] += $row['debit'];
			$totals['credit'] += $row['credit'];
			$totals['balanceDebit'] += $row['balanceDebit'];
			$totals['balanceCredit'] += $row['balanceCredit'];
			$totals['balance'] += $row['balance'];

			foreach($row['ages'] as $position => $value) {
				$totals['ages'][$position] += $value;
			}

		}

		foreach(['debit', 'credit', 'balanceDebit', 'balanceCredit', 'balance'] as $total) {
			$totals[$total] = round($totals[$total], 2);
		}

		$totals['ages'] = array_map(fn(float $value) => round($value, 2), $totals['ages']);

		return $totals;

	}

	/** Le nombre de jours au-delà duquel une ligne ouverte tombe dans la dernière tranche, celle qui n'a pas de borne. */
	public static function getOverdueDays(): int {
		return self::AGES[array_key_last(self::AGES)];
	}

	/**
	 * Les tiers dont une somme reste due au-delà de la dernière tranche, pour la clôture (bout 38) :
	 * clients puis fournisseurs, chacun dans l'ordre de sa liste. Un tiers soldé n'y est pas, comme à
	 * l'ancienneté, même si ses lignes ouvertes se rangent dans des tranches qui s'annulent. La ligne
	 * garde ce que la clôture montre et signe : le tiers, son côté, ses comptes, son solde et ce qui
	 * dépasse. Rien ne se lit porte close, comme pour la balance dont ces lignes sortent.
	 */
	public static function getOverdue(\financialYear\FinancialYear $eFinancialYear, string $date): array {

		$position = count(self::AGES);
		$rows = [];

		foreach([self::CUSTOMER, self::SUPPLIER] as $side) {

			foreach(self::getByFinancialYear($eFinancialYear, $side, $date, TRUE) as $row) {

				if(self::isSettled($row) or $row['ages'][$position] === 0.0) {
					continue;
				}

				$rows[] = [
					'key' => $row['key'],
					'side' => $side,
					'eThirdParty' => $row['eThirdParty'],
					'name' => $row['name'],
					'accounts' => $row['accounts'],
					'balance' => $row['balance'],
					'overdue' => $row['ages'][$position],
				];

			}

		}

		return $rows;

	}

	private static function sign(string $side, float $amount): float {

		// L'addition ramène le zéro négatif d'un fournisseur soldé à zéro : le solde est une valeur de calcul que
		// d'autres Lib reçoivent, et un -0.0 s'écrit « -0 » dès qu'il est converti en texte ((string), json_encode).
		return match($side) {
			self::CUSTOMER => $amount,
			self::SUPPLIER => -1 * $amount,
		} + 0.0;

	}

}
?>
