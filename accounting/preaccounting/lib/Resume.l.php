<?php
namespace preaccounting;

/**
 * Classe qui récupère toutes les données pour la synthèse des opérations à importer mois par mois
 * Cagnotte : ventes et invoice captées par payments / le reste dans wallet
 */
Class ResumeLib {

	// BT-151 : le seul code qui ouvre la TVA déductible standard. Trois lignes sur 852 en portent un
	// autre, toutes exonérées — plancher mesuré, aucun achat intracommunautaire n'ayant encore transité.
	const VAT_CODE_STANDARD = 'S';

	// Ce qui empêche d'importer un cahier de caisse, par ordre de priorité d'affichage
	const BLOCKED_ACCOUNT_NUMBER = 'accountNumber';
	const BLOCKED_ACCOUNTS = 'accounts';
	const BLOCKED_NOT_CLOSED = 'notClosed';

	// La source des factures reçues. `invoicing` nomme déjà le stade électronique des factures émises,
	// replié sur `invoice` par ImportLib::normalizeSaleType() : le même mot aurait deux sens.
	const SOURCE_PURCHASE = 'purchase';

	// État d'un mois de l'exercice vis-à-vis de l'import
	const MONTH_TODO = 'todo';
	const MONTH_PENDING = 'pending';
	const MONTH_DONE = 'done';
	const MONTH_NONE = 'none';

	// Pourquoi l'écran d'import n'a rien à importer. Une constante par écran rendu, pour que la
	// situation se décide ici et nulle part ailleurs.
	const EMPTY_NO_ACTIVITY = 'no-activity';
	const EMPTY_OTHER_YEAR = 'other-year';
	const EMPTY_NOTHING = 'nothing';
	const EMPTY_CASH_DRAFT = 'cash-draft';
	const EMPTY_BANK_NO_MOVEMENT = 'bank-no-movement';
	const EMPTY_BANK_UNRECONCILED = 'bank-unreconciled';
	const EMPTY_NO_TRACE = 'no-trace';

	/**
	 * Synthèse de l'import en comptabilité, mois par mois et source par source, pour tout l'exercice.
	 *
	 * Les sources d'un mois sont toujours dans le même ordre métier (factures émises, ventes, cahiers
	 * de caisse, autoconsommation, cagnottes, factures reçues, opérations bancaires) et gardent celles
	 * qui n'ont rien à importer : c'est à l'affichage de les replier, la synthèse dit seulement ce qui
	 * existe. L'ordre est celui où l'import du mois les écrit. Les opérations bancaires viennent après
	 * tout le reste : elles s'arrêtent à la première refusée (`BankLib::import()`), et un refus n'empêche
	 * ainsi aucune autre source d'entrer.
	 *
	 * `todo` compte ce que le bouton importe ; `remaining` compte en plus les opérations bancaires désactivées, qui
	 * demandent un geste à l'écran de la banque. C'est `remaining` qui dit si un mois, ou l'exercice, est fini. Les
	 * opérations bancaires non proposées, sans écriture, sont comptées à part (`unproposed`) à titre d'information :
	 * elles ne retiennent pas le mois.
	 */
	public static function getImportSummary(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		// L'exercice se passe en argument pour interroger un autre que celui qu'affiche la structure,
		// plutôt que de le poser sur l'élément le temps de l'appel : une lecture ne mute pas ce qu'on lui
		// confie. Même forme que hasImportablePayments().
		$eFinancialYear = $eFinancialYear->empty() ? $eStructure['eFinancialYear'] : $eFinancialYear;
		$dates = PreaccountingLib::extractMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']);
		$isAccrual = $eFinancialYear->isAccrualEnabled();

		// Les règlements de l'exercice se comptent ici source par source, et chaque comptage commence par
		// les mêmes lectures : elles se font une fois pour toutes
		$firstDate = first($dates).'-01';
		$lastDate = self::getLastDate($dates);

		$saleExclusions = self::getSaleExclusions($eStructure, $firstDate, $lastDate);

		// Une seule ligne pour les factures de vente : le type `invoice` compte les deux stades
		// depuis la fusion, et un règlement n'en occupe qu'un — `payment.source` est un enum à
		// valeur unique, donc rien à dédoublonner ici.
		$cPaymentInvoice = self::countNotImportedPayments($eStructure, $dates, 'invoice', \invoicing\Invoicing::OUT, accrual: $isAccrual, saleExclusions: $saleExclusions);
		$cPaymentInvoiceImported = self::countImportedPayments($eStructure, $dates, 'invoice', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions);

		$cPaymentSale = self::countNotImportedPayments($eStructure, $dates, 'sale', \invoicing\Invoicing::OUT, accrual: $isAccrual, saleExclusions: $saleExclusions);
		$cPaymentSaleImported = self::countImportedPayments($eStructure, $dates, 'sale', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions);

		// Une facture reçue est une facture électronique dans l'autre sens : `invoicing` y garde son sens
		// de stade, et les exclusions de vente ne la concernent pas
		$cPaymentPurchase = self::countNotImportedPayments($eStructure, $dates, 'invoicing', \invoicing\Invoicing::IN, accrual: $isAccrual);
		$cPaymentPurchaseImported = self::countImportedPayments($eStructure, $dates, 'invoicing', \invoicing\Invoicing::IN);

		// À l'engagement, une source compte aussi ses documents, et parmi ses règlements ceux qui
		// attendent encore leur pièce de tiers
		if($isAccrual) {

			$cPaymentInvoiceAll = self::countNotImportedPayments($eStructure, $dates, 'invoice', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions);
			$cPaymentSaleAll = self::countNotImportedPayments($eStructure, $dates, 'sale', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions);
			$cPaymentPurchaseAll = self::countNotImportedPayments($eStructure, $dates, 'invoicing', \invoicing\Invoicing::IN);

			$waitingInvoice = self::getWaitingDocumentMonths($eStructure, $dates, 'invoice', \invoicing\Invoicing::OUT, $cPaymentInvoice, $cPaymentInvoiceAll, $saleExclusions);
			$waitingSale = self::getWaitingDocumentMonths($eStructure, $dates, 'sale', \invoicing\Invoicing::OUT, $cPaymentSale, $cPaymentSaleAll, $saleExclusions);
			$waitingPurchase = self::getWaitingDocumentMonths($eStructure, $dates, 'invoicing', \invoicing\Invoicing::IN, $cPaymentPurchase, $cPaymentPurchaseAll);

			$cInvoice = InvoiceLib::countForAccrualImport($eStructure, $dates, imported: FALSE);
			$cInvoiceImported = InvoiceLib::countForAccrualImport($eStructure, $dates, imported: TRUE);
			$invoicings = InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::OUT, imported: FALSE);
			$invoicingsImported = InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::OUT, imported: TRUE);
			$invoicingsPurchase = InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::IN, imported: FALSE);
			$invoicingsPurchaseImported = InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::IN, imported: TRUE);
			$cSale = SaleLib::countForAccrualImport($eStructure, $dates, imported: FALSE);
			$cSaleImported = SaleLib::countForAccrualImport($eStructure, $dates, imported: TRUE);
			$saleLimit = substr(SaleLib::getAccrualImportLimit(), 0, 7);

			// Un règlement antérieur au mois de son document s'importe avec lui : il compte au mois du document
			$documents = self::getAccrualDocuments($eStructure, $firstDate, $lastDate);

			$advancePayments = [
				'invoice' => self::getAdvancePaymentsByMonth($eStructure, $firstDate, $lastDate, 'invoice', \invoicing\Invoicing::OUT, $documents['invoice'], $saleExclusions),
				'sale' => self::getAdvancePaymentsByMonth($eStructure, $firstDate, $lastDate, 'sale', \invoicing\Invoicing::OUT, $documents['sale'], $saleExclusions),
				self::SOURCE_PURCHASE => self::getAdvancePaymentsByMonth($eStructure, $firstDate, $lastDate, 'invoicing', \invoicing\Invoicing::IN, $documents[self::SOURCE_PURCHASE]),
			];

		} else {
			$documents = [];
			$advancePayments = [];
		}

		// La synthèse ne montre aucun cahier désactivé (décidé le 2026-11-24) : il n'a plus rien à importer
		// (`CashLib::whereForAccounting()`), et ce qu'il a déjà importé reste en comptabilité sans y figurer
		$cRegisterActive = \cash\RegisterLib::getActive();
		$cCash = self::countNotImportedCash($cRegisterActive, $dates);
		$cCashImported = self::countImportedCash($cRegisterActive, $dates);

		// Seuls les cahiers de caisse qui ont des opérations sur l'exercice concernent l'import
		$cRegister = $cRegisterActive->find(fn($eRegister) => (
			in_array($eRegister['id'], $cCash->getColumnCollection('register')->getIds()) or
			in_array($eRegister['id'], $cCashImported->getColumnCollection('register')->getIds())
		));

		// Les cagnottes se comptent en deux fois : les opérations de wallet et les paiements par wallet
		// Le mois de chaque cagnotte, celui où l'écran et l'import la prennent
		$walletMonths = WalletLib::getMonthsForPeriod($eStructure, $firstDate, $lastDate);

		$cWallet = self::countNotImportedWallet($eStructure, $walletMonths);
		$cWalletImported = self::countImportedWallet($eStructure, $walletMonths);

		self::addImportCounts($cWallet, self::countNotImportedPayments($eStructure, $dates, 'wallet', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions));
		self::addImportCounts($cWalletImported, self::countImportedPayments($eStructure, $dates, 'wallet', \invoicing\Invoicing::OUT, saleExclusions: $saleExclusions));

		// Les ventes livrées sans règlement, à régulariser
		$cSaleUnpaid = self::countUnpaidSales($eStructure, $dates);

		// Une source qui n'a jamais rien eu sur l'exercice n'a pas à occuper une ligne tous les mois
		$hasWallet = ($cWallet->notEmpty() or $cWalletImported->notEmpty());

		$bankCounts = BankLib::countByMonth($eStructure, $firstDate, $lastDate);
		$hasBank = ($bankCounts !== []);

		$isCashReceipts = $eFinancialYear->isCashReceipts();

		// Paiements sans aucun chemin vers le livre journal
		$cPaymentPending = self::countPendingPayments($eStructure, $dates, $saleExclusions);

		$incomplete = self::countIncomplete($eStructure, $dates, $isAccrual, $saleExclusions, $documents, $advancePayments, $walletMonths);

		$months = [];
		$todo = 0;
		$remaining = 0;
		$todoSale = 0;
		$imported = 0;
		$blocked = 0;
		$incompleteCount = 0;
		$ready = 0;
		$pending = 0;
		$pendingCount = 0;
		$monthsTodo = 0;

		foreach($dates as $date) {

			$sources = [];

			if($isAccrual) {

				$sources[] = self::buildAccrualImportSource(
					'invoice',
					documents: ['todo' => ($cInvoice[$date]['count'] ?? 0) + $invoicings[$date], 'imported' => ($cInvoiceImported[$date]['count'] ?? 0) + $invoicingsImported[$date]],
					payments: self::buildAccrualPayments($cPaymentInvoice[$date]['count'] ?? 0, count($advancePayments['invoice'][$date] ?? []), $cPaymentInvoiceAll[$date]['count'] ?? 0, $cPaymentInvoiceImported[$date]['count'] ?? 0, $waitingInvoice[$date] ?? []),
				);

				// Les ventes d'un mois non échu attendent le mois suivant (D6)
				$saleTodo = $cSale[$date]['count'] ?? 0;
				$saleLater = ($date >= $saleLimit) ? $saleTodo : 0;

				$sources[] = self::buildAccrualImportSource(
					'sale',
					documents: ['todo' => $saleTodo - $saleLater, 'imported' => $cSaleImported[$date]['count'] ?? 0],
					payments: self::buildAccrualPayments($cPaymentSale[$date]['count'] ?? 0, count($advancePayments['sale'][$date] ?? []), $cPaymentSaleAll[$date]['count'] ?? 0, $cPaymentSaleImported[$date]['count'] ?? 0, $waitingSale[$date] ?? []),
					later: $saleLater,
				);

			} else {

				$sources[] = self::buildImportSource('invoice', $cPaymentInvoice[$date]['count'] ?? 0, $cPaymentInvoiceImported[$date]['count'] ?? 0);
				$sources[] = self::buildImportSource('sale', $cPaymentSale[$date]['count'] ?? 0, $cPaymentSaleImported[$date]['count'] ?? 0);

			}

			foreach($cRegister as $eRegister) {

				$source = self::buildImportSource('cash', $cCash[$eRegister['id']][$date]['count'] ?? 0, $cCashImported[$eRegister['id']][$date]['count'] ?? 0);
				$source['eRegister'] = $eRegister;
				$source['blocked'] = self::getRegisterBlocked($eRegister, $source['todo'], $isCashReceipts, $firstDate);

				$sources[] = $source;

			}

			if($hasWallet) {
				$sources[] = self::buildImportSource('wallet', $cWallet[$date]['count'] ?? 0, $cWalletImported[$date]['count'] ?? 0);
			}

			if($isAccrual) {

				$sourcePurchase = self::buildAccrualImportSource(
					self::SOURCE_PURCHASE,
					documents: ['todo' => $invoicingsPurchase[$date], 'imported' => $invoicingsPurchaseImported[$date]],
					payments: self::buildAccrualPayments($cPaymentPurchase[$date]['count'] ?? 0, count($advancePayments[self::SOURCE_PURCHASE][$date] ?? []), $cPaymentPurchaseAll[$date]['count'] ?? 0, $cPaymentPurchaseImported[$date]['count'] ?? 0, $waitingPurchase[$date] ?? []),
				);

			} else {
				$sourcePurchase = self::buildImportSource(self::SOURCE_PURCHASE, $cPaymentPurchase[$date]['count'] ?? 0, $cPaymentPurchaseImported[$date]['count'] ?? 0);
			}

			$sources[] = $sourcePurchase;

			// La source ne compte à importer que les opérations prêtes : une désactivée ou une non proposée attend
			// un geste à l'écran de la banque, que le bouton du mois ne fait pas
			$sourceBank = self::buildImportSource('bank', $bankCounts[$date]['ready'] ?? 0, $bankCounts[$date]['imported'] ?? 0);
			$sourceBank['declined'] = $bankCounts[$date]['declined'] ?? 0;
			$sourceBank['unproposed'] = $bankCounts[$date]['unproposed'] ?? 0;
			$sourceBank['unproposedIds'] = $bankCounts[$date]['unproposedIds'] ?? [];

			if($hasBank) {
				$sources[] = $sourceBank;
			}

			// Ce que le bouton du mois annonce : ce qu'une raison connue au chargement n'arrête pas. Une
			// raison qui ne se voit qu'à la génération peut encore en écarter une partie. Un cahier bloqué
			// dit son blocage, qui arrête toutes ses opérations, et non ce qui manque à chacune
			foreach($sources as $key => $source) {
				$incompleteSource = ($source['type'] === 'cash') ? ($incomplete['cash'][$source['eRegister']['id']] ?? []) : ($incomplete[$source['type']] ?? []);
				$sources[$key]['incomplete'] = ($source['blocked'] === NULL and array_key_exists($date, $incompleteSource)) ? $incompleteSource[$date] : ['documents' => 0, 'operations' => 0, 'payments' => 0];
				$sources[$key]['ready'] = ($source['blocked'] === NULL) ? $source['todo'] - $sources[$key]['incomplete']['operations'] : 0;
			}

			$monthTodo = array_sum(array_column($sources, 'todo'));
			$monthImported = array_sum(array_column($sources, 'imported'));
			$monthLater = array_sum(array_column($sources, 'later'));
			$monthWaiting = array_sum(array_map(fn($source) => $source['payments'] === NULL ? 0 : $source['payments']['waiting'], $sources));
			$monthBlocked = array_sum(array_map(fn($source) => $source['blocked'] === NULL ? 0 : $source['todo'], $sources));
			$monthIncomplete = array_sum(array_map(fn($source) => $source['incomplete']['operations'], $sources));
			$monthReady = array_sum(array_column($sources, 'ready'));
			$monthDeclined = array_sum(array_column($sources, 'declined'));
			$monthUnproposed = array_sum(array_column($sources, 'unproposed'));
			$monthRemaining = $monthTodo + $monthDeclined;

			// Un mois en cours a le droit d'avoir des ventes pas encore réglées ni passées en caisse
			if($date < \Clock::month()) {
				$monthPending = self::buildPending($date, $cPaymentPending, $cSaleUnpaid);
			} else {
				$monthPending = ['cases' => [], 'count' => 0];
			}

			$months[$date] = [
				'date' => $date,
				'state' => match(TRUE) {
					$monthRemaining > 0 => self::MONTH_TODO,
					$monthPending['count'] > 0 => self::MONTH_PENDING,
					$monthImported > 0 => self::MONTH_DONE,
					default => self::MONTH_NONE,
				},
				'future' => ($date > \Clock::month()),
				'current' => ($date === \Clock::month()),
				'sources' => $sources,
				'todo' => $monthTodo,
				'remaining' => $monthRemaining,
				'imported' => $monthImported,
				'total' => $monthRemaining + $monthImported,
				'later' => $monthLater,
				'waiting' => $monthWaiting,
				'blocked' => $monthBlocked,
				'incomplete' => $monthIncomplete,
				'ready' => $monthReady,
				'declined' => $monthDeclined,
				'unproposed' => $monthUnproposed,
				'unproposedIds' => $sourceBank['unproposedIds'],
				'pending' => $monthPending,
				'accrual' => $isAccrual,
			];

			$todo += $monthTodo;
			$remaining += $monthRemaining;
			$todoSale += $monthTodo - $sourcePurchase['todo'] - $sourceBank['todo'];
			$imported += $monthImported;
			$blocked += $monthBlocked;
			$incompleteCount += $monthIncomplete;
			$ready += $monthReady;
			$pendingCount += $monthPending['count'];
			$monthsTodo += ($monthTodo > 0) ? 1 : 0;

		}

		return [
			'months' => $months,
			'todo' => $todo,
			'remaining' => $remaining,
			'todoSale' => $todoSale,
			'imported' => $imported,
			'total' => $remaining + $imported,
			'blocked' => $blocked,
			'incomplete' => $incompleteCount,
			'ready' => $ready,
			'pendingCount' => $pendingCount,
			'monthsTodo' => $monthsTodo,
			'cRegister' => $cRegister,
			'accrual' => $isAccrual,
		];

	}

	/**
	 * Les comptes ne servent qu'à importer : une structure qui a tout importé et n'attend aucun règlement
	 * n'a rien à paramétrer. Les factures reçues et les opérations bancaires n'y comptent pas, les comptes
	 * des catégories de produits ne les touchent pas.
	 */
	public static function hasSaleToImport(array $summary): bool {

		return ($summary['todoSale'] > 0 or $summary['pendingCount'] > 0);

	}

	// Ce qu'un mois porte à régulariser : les paiements sans trace et les ventes sans règlement
	private static function buildPending(string $date, \Collection $cPaymentPending, \Collection $cSaleUnpaid): array {

		$count = ($cPaymentPending[$date]['count'] ?? 0) + ($cSaleUnpaid[$date]['count'] ?? 0);

		return [
			'count' => $count,
		];

	}

	/**
	 * ⚠️ Le critère n'est pas « certaines lignes sont réglées » mais « les lignes ne portent pas toutes
	 * le même compte » — NULL compris. Un couple entièrement réglé à deux comptes différents est tout
	 * aussi indivisible : le rang n'en montrerait qu'un et son geste écrirait sur les deux.
	 *
	 * ⚠️ « Pas de compte » se lit ici comme dans le filtre qui alimente la liste : par la véracité,
	 * `Line::getAccountNumber()` faisant `if($this['accountNumber'])`. Deux notions différentes
	 * feraient d'une ligne que le filtre tient pour vide un second compte pour la clé.
	 */
	private static function isCoupleMixed(array $cLineCouple): bool {

		$accountNumbers = [];

		foreach($cLineCouple as $eLine) {
			$accountNumbers[$eLine['accountNumber'] ?: ''] = TRUE;
		}

		return (count($accountNumbers) > 1);

	}

	/**
	 * Un compte qui dépend du montant de la ligne, au-delà du seuil ou dans un groupe, fait de chacune des
	 * lignes de l'article un rang.
	 */
	private static function isCoupleSplit(array $couple, array $proposals): bool {

		if(count($couple) < 2) {
			return FALSE;
		}

		foreach($couple as $eRow) {

			$proposal = self::getNatureProposal($eRow, $proposals);

			if($proposal !== NULL and $proposal['split']) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les propositions par nature des lignes de ces factures, par id de ligne, dans le plan de l'exercice
	 * et parmi les comptes qu'il ouvre.
	 */
	private static function getNatureProposals(\structure\Structure $eStructure, \Collection $cInvoicing): array {

		return \company\NatureLib::getProposals(
			$eStructure,
			$eStructure['eFinancialYear']['plan'],
			$cInvoicing,
			self::getOpenedAccounts($eStructure, $eStructure['eFinancialYear'])
		);

	}

	/**
	 * La proposition d'un rang est celle de sa ligne : les lignes d'un rang partagent leur article, donc
	 * leur nature, et un rang n'en réunit plusieurs que si aucun compte ne dépend du montant de la ligne. Un
	 * article vendu, ou dont le vendeur n'a pas de SIREN, n'a pas de nature à proposer.
	 *
	 * La règle d'un rang est en bêta la nature que la structure a retenue pour l'article.
	 */
	private static function applyNatureProposal(\Element $eRow, array $proposals): void {

		$eRow['proposal'] = self::getNatureProposal($eRow, $proposals);
		$eRow['hasRule'] = ($eRow['proposal'] !== NULL and $eRow['proposal']['retained']);
		$eRow['isNature'] = TRUE;

	}

	/**
	 * ⚠️ Les propositions sont indexées par id de ligne de facture électronique : un article vendu de même
	 * identifiant, sur une liste qui mêle les deux, n'y a rien à lire.
	 */
	private static function getNatureProposal(\Element $eRow, array $proposals): ?array {

		return ($eRow instanceof \invoicing\Line and isset($proposals[$eRow['id']]))
			? $proposals[$eRow['id']]
			: NULL;

	}

	/**
	 * Une ligne seule, remise dans l'état où la liste l'affiche.
	 *
	 * Après un geste, l'écran ne réécrit que la cellule touchée : recharger toute la liste ferait
	 * disparaître la ligne — elle porte désormais un compte et sort de `getMissingAccounts()` — alors
	 * que son annotation doit rester tant que l'écran est ouvert.
	 */
	public static function reloadMissingAccount(\structure\Structure $eStructure, \invoicing\Line $eLine): \invoicing\Line {

		// Relue en base : le lot du couple s'écrit d'un seul UPDATE, qui ne repasse par aucun des objets
		// que l'appelant tient.
		$eLineReloaded = \invoicing\Line::model()
			->select(\invoicing\Line::getSelection())
			->whereId($eLine['id'])
			->get();

		if($eLineReloaded->empty()) {
			return new \invoicing\Line();
		}

		$isNature = \company\CompanySetting::isNatureActive($eStructure);

		$properties = [
			'id', 'number', 'date', 'direction', 'type', 'profile',
			// Les deux rôles : applyMissingAccountRow() lit celui d'en face, et une facture
			// autofacturée l'échange. Et `visible` avec eux : la même liste de colonnes qu'en tête de
			// getMissingAccounts(), les deux construisant le même rang.
			'visible',
			'seller' => ['id', 'siren', 'name', 'legalName'],
			'buyer' => ['id', 'siren', 'name', 'legalName'],
		];

		// La proposition par nature se lit sur toutes les lignes de la facture : un groupe ou un seuil
		// se décident sur les lignes voisines de même nature
		if($isNature) {
			$properties['cLine'] = \invoicing\LineLib::delegateByInvoicing();
		}

		$eInvoicing = \invoicing\Invoicing::model()
			->select($properties)
			->whereId($eLineReloaded['invoicing'])
			->get();

		$eLineReloaded['invoicing'] = $eInvoicing;
		$eLineReloaded['isPurchase'] = $eInvoicing->isBuyer();

		// La ligne est son propre couple ici, et c'est voulu : elle porte désormais un compte, donc elle
		// est sortie de la liste des manquants avec les siennes. La recorriger est un geste de ligne.
		self::applyMissingAccountRow(
			$eLineReloaded,
			[$eInvoicing['id'] => $eInvoicing],
			[],
			[self::getCoupleKey($eLineReloaded) => $eLineReloaded]
		);

		if($isNature) {

			$cInvoicing = new \Collection();
			$cInvoicing[$eInvoicing['id']] = $eInvoicing;

			self::applyNatureProposal($eLineReloaded, self::getNatureProposals($eStructure, $cInvoicing));

		}

		return $eLineReloaded;

	}

	/**
	 * Ce qu'un rang de la liste des comptes manquants porte au-delà de la ligne elle-même : le tiers
	 * en face, les factures où le couple apparaît, les lignes que son geste écrira, et la règle
	 * déjà apprise.
	 *
	 * Posé ici pour la liste comme pour le rang seul relu après un geste : deux constructeurs pour la
	 * même forme de rang divergeraient.
	 *
	 * ⚠️ Le tri des factures se fait en PHP et non dans la requête : getPayments() trie sur la date du
	 * **paiement**, et `invoicing` étant un élément délégué chargé à part, sa date n'est pas triable de
	 * là. Sans ce tri, l'ordre affiché serait celui de l'itération des paiements, qui n'a aucun sens
	 * pour un lecteur.
	 */
	private static function applyMissingAccountRow(\Element $eRow, array $cInvoicing, array $cInvoice, array $cLineCouple): void {

		// Le tiers en face, et non le vendeur : sur une vente le vendeur est la structure elle-même, et
		// un rang qui l'afficherait nommerait le lecteur au lieu de son client. La règle du rôle vit
		// dans InvoicingUi::getThirdPartyCounterpart(), que cinq Libs appellent déjà.
		//
		// Un rang de facture classique n'a aucune facture électronique en face, donc aucun tiers : sa
		// clé est le libellé seul, il traverse tous les clients du mois, et c'est l'écran qui le dit.
		$eRow['eThirdParty'] = ($cInvoicing === [])
			? new \thirdParty\ThirdParty()
			: \invoicing\InvoicingUi::getThirdPartyCounterpart(reset($cInvoicing));

		uasort($cInvoicing, fn($eInvoicingFirst, $eInvoicingSecond) => $eInvoicingFirst['date'] <=> $eInvoicingSecond['date']);

		$eRow['cInvoicing'] = new \Collection($cInvoicing);
		// Les deux natures de facture sont posées ici, et non par l'appelant : cette méthode donne sa
		// forme au rang, et un chemin de construction qui en omettrait une obligerait ses lecteurs à
		// savoir lequel a construit le rang.
		$eRow['cInvoice'] = new \Collection($cInvoice);
		$eRow['cLineCouple'] = new \Collection($cLineCouple);
		// Les défauts, la proposition par nature ne se calculant que pour sa bêta : applyNatureProposal() les
		// remplace, et sans eux chaque lecteur d'un rang devrait se garder d'une clé absente.
		$eRow['hasRule'] = FALSE;
		$eRow['proposal'] = NULL;
		// Les deux propositions n'ont pas la même forme, et l'état d'un rang se lit sur celle qu'il porte
		$eRow['isNature'] = FALSE;

		// Les objets d'origine, sous la seule forme que la colonne « Vu dans » lit. Ici et non chez
		// l'appelant, pour la même raison que les deux collections ci-dessus.
		//
		// ⚠️ Les deux index sont clés par `getReferentKey()` à l'accumulation, donc le `+` ne peut pas
		// en perdre un : sous des identifiants nus, une facture et une facture électronique de même id
		// se seraient écrasées **avant** que applyReferents() ne les sépare.
		self::applyReferents($eRow, $cInvoicing + $cInvoice);

	}

	/**
	 * L'identifiant d'un couple dans un rang, préfixé de sa nature.
	 *
	 * ⚠️ Le préfixe n'est pas une commodité de lecture. Un `invoicing\Line` vit dans la base de la
	 * structure et un `selling\Item` dans la base commune : rien n'empêche les deux d'y porter le
	 * même identifiant, et une liste qui les mêlerait sous des identifiants nus apparierait le
	 * mauvais rang sans rien signaler. Les plages actuelles ne se recouvrent pas, ce qui rend le
	 * défaut invisible en dev — raison de plus pour que le préfixe ne se simplifie jamais.
	 */
	public static function getCoupleKey(\Element $eElement): string {

		return ($eElement instanceof \invoicing\Line ? 'line' : 'item').'-'.$eElement['id'];

	}

	/**
	 * La clé d'un rang de la liste des comptes manquants, préfixée de sa nature.
	 *
	 * ⚠️ Troisième étage du même mécanisme que getCoupleKey() et getReferentKey(), et le seul dont la
	 * collision ne vienne pas de deux bases mais d'une **étiquette composite** : un rang électronique
	 * s'identifie par `<tiers>|<libellé>|<cible>`, un rang classique par son seul libellé. Un article
	 * nommé exactement `123456789|Foo|product` produirait donc la chaîne d'un rang électronique, et
	 * `Collection::offsetSet()` écraserait l'un par l'autre sans rien dire. Le séparateur n'est
	 * réservé nulle part : 37 libellés du parc sur 1 606 714 en contiennent déjà un.
	 *
	 * Le préfixe de nature suffit à fermer le cas, les deux familles ne pouvant plus produire la même
	 * chaîne quelle que soit la valeur du libellé.
	 */
	public static function getRowKey(\Element $eElement, string $key): string {

		return ($eElement instanceof \invoicing\Line ? 'line' : 'item').'-'.$key;

	}

	/**
	 * L'espèce d'un objet d'origine : ce dont le rang vient, et ce qui décide du lien à poser.
	 *
	 * L'espèce est portée par chaque objet et non par le rang : un rang de cagnotte peut mêler une
	 * vente et une facture (`:1396-1399`), et le nommer d'une seule espèce en renierait la moitié.
	 */
	public static function getReferentSpecies(\Element $eElement): string {

		if($eElement instanceof \invoicing\Invoicing) {
			return 'invoicing';
		}

		if($eElement instanceof \selling\Invoice) {
			return 'invoice';
		}

		return 'sale';

	}

	/**
	 * L'identifiant d'un objet d'origine dans un rang, préfixé de son espèce.
	 *
	 * ⚠️ Même correction que getCoupleKey(), un étage plus haut et pour la même raison : une
	 * `selling\Invoice` vit dans `ouvretaferme` et une `invoicing\Invoicing` dans la base de la
	 * structure, et une `selling\Sale` partage la base de la première — trois séquences
	 * d'auto-incrément indépendantes, donc l'identifiant 42 peut désigner les trois. Un décompte qui
	 * les mêlerait sous des identifiants nus en confondrait deux et afficherait « + 3 autres » là où
	 * il en faut 4, sans rien signaler.
	 *
	 * ⚠️ Et le contrôle d'une paire ne vaut pas pour les autres : chacune se prouve séparément.
	 */
	public static function getReferentKey(\Element $eElement): string {

		return self::getReferentSpecies($eElement).'-'.$eElement['id'];

	}

	/**
	 * Les objets d'où un rang vient, posés sous une seule collection ordonnée.
	 *
	 * ⚠️ L'ordre n'exprime **aucune intention** : il n'y a pas de tri, seulement une garantie. Sans
	 * lui, l'ordre serait celui de l'accumulation, issue d'un `getCollection()` sans `sort()`, et
	 * MySQL n'en garantit aucun sans `ORDER BY` — les trois objets nommés changeraient d'un affichage
	 * à l'autre, et personne ne retrouverait la facture qu'il vient de repérer. La stabilité se
	 * produit, elle ne se déclare pas.
	 *
	 * L'espèce la moins nombreuse vient en tête : quand un rang en mêle deux, cela garantit qu'elle
	 * soit nommée plutôt que noyée dans le « + N autres ». Le reste n'est mixte que si les deux
	 * espèces dépassent le seuil.
	 */
	public static function applyReferents(\Element $eRow, array $elements): void {

		$bySpecies = [];

		foreach($elements as $eElement) {
			$bySpecies[self::getReferentSpecies($eElement)][self::getReferentKey($eElement)] = $eElement;
		}

		// À cardinalité égale, le nom de l'espèce départage : sans lui l'ordre reposerait sur la
		// stabilité de `uasort` et sur l'ordre de rencontre, c'est-à-dire sur une garantie qu'on ne
		// contrôle pas. La stabilité se produit, elle ne se déclare pas.
		uksort($bySpecies, fn($first, $second) => [count($bySpecies[$first]), $first] <=> [count($bySpecies[$second]), $second]);

		$ordered = [];

		foreach($bySpecies as $speciesElements) {

			ksort($speciesElements);

			foreach($speciesElements as $key => $eElement) {
				$ordered[$key] = $eElement;
			}

		}

		$eRow['cReferent'] = new \Collection($ordered);

	}

	/** Le compte d'une vente s'écrit sur le produit. */
	const TARGET_PRODUCT = 'product';
	/** L'article n'a pas de produit : il porte le compte lui-même. */
	const TARGET_ITEM = 'item';
	/** Aucun article derrière la ligne — facture reçue de l'extérieur, acompte, BT-126 non résoluble. */
	const TARGET_LINE = 'line';

	/**
	 * Où s'écrit le compte d'une ligne de vente, au plus haut niveau que la cascade sait relire.
	 *
	 * ⚠️ Le produit et non l'article : `Item::getAccountNumber()` lit l'article, **puis** le produit
	 * selon `Item.type`, puis la catégorie, puis le compte privé pour une vente pro
	 * (`selling/module/Item.e.php:156-194`). Écrire sur l'article fige la valeur sur chaque vente
	 * passée du même libellé ; l'écrire sur le produit la pose une fois et la laisse se corriger au
	 * même endroit. Le parc le dit aussi : 12 077 produits portent un compte contre 1,9 % des articles.
	 */
	public static function getSaleAccountTarget(\invoicing\Line $eLine): string {

		if($eLine['eItem']->empty()) {
			return self::TARGET_LINE;
		}

		return $eLine['eItem']['product']->empty() ? self::TARGET_ITEM : self::TARGET_PRODUCT;

	}

	/**
	 * Les rangs découpés en suites, pour que chaque suite tienne dans un `tbody` et porte un `rowspan`.
	 *
	 * La clé vient de l'appelant parce que les deux écrans ne groupent pas la même chose : les achats
	 * par facture, les ventes par client. Le découpage, lui, est le même et reste ici — deux copies en
	 * divergeraient.
	 *
	 * ⚠️ Des suites **consécutives** et non un index : le rowspan exige des rangs contigus, et une
	 * suite calculée sur l'ordre rendu le garantit quel que soit l'ordre que la liste porte.
	 *
	 * @return array<int, list<\invoicing\Line>>
	 */
	public static function groupConsecutive(\Collection $cLine, \Closure $key): array {

		$places = [];
		$keyPrevious = NULL;

		foreach($cLine as $eLine) {

			$keyLine = $key($eLine);

			if($keyLine !== $keyPrevious) {
				$places[] = [];
			}

			$places[array_key_last($places)][] = $eLine;
			$keyPrevious = $keyLine;

		}

		return $places;

	}

	/**
	 * Ce qui empêche d'importer, et de quoi nommer le geste qui le débloque.
	 *
	 * Ne s'appelle que lorsque le sommaire est vide : les structures qui ont quelque chose à importer
	 * n'ont pas à payer un travail dont l'écran ne fera rien.
	 *
	 * ⚠️ Le cahier passe avant la banque. Les deux situations coexistent chez 6 des 194 structures à
	 * écran vide, et c'est le cahier qui nomme un mois, donc la plus petite chose vraie ; le valider
	 * suffit à débloquer l'import, là où rapprocher une banque est un travail sans fin propre.
	 *
	 * ⚠️ La borne d'exercice s'applique au **travail à faire** — brouillon de caisse, mouvements à
	 * rapprocher — et jamais à l'existence de la chose. « Ce compte ne contient aucun mouvement » parle
	 * du compte : le borner ferait dire à huit structures qu'elles n'en ont aucun quand la plus chargée
	 * en porte 248, leur propre écran bancaire les contredisant à un clic de là.
	 *
	 * @return array{reason: string, eRegister?: \cash\Register, month?: ?string,
	 *               single?: bool, eBankAccount?: \bank\BankAccount, pendingMonth?: ?string,
	 *               eFinancialYearElsewhere?: \financialYear\FinancialYear, accrual?: bool}
	 */
	public static function getEmptyReason(\structure\Structure $eStructure, array $summary): array {

		$eStructure->expects(['cFinancialYear', 'eFinancialYear']);

		// L'écran sans vente décrit le chemin d'une vente vers la comptabilité, qui n'est pas le même
		// à l'engagement.
		if($eStructure->conf(\structure\Feature::class)['hasSales'] === FALSE) {
			return [
				'reason' => self::EMPTY_NO_ACTIVITY,
				'accrual' => $eStructure['eFinancialYear']->isAccrualEnabled(),
			];
		}

		$eFinancialYear = $eStructure['eFinancialYear'];

		$cCashDraft = \cash\Cash::model()
			->select([
				'register',
				'firstDate' => new \Sql('MIN(m1.date)', 'string'),
				'months' => new \Sql('COUNT(DISTINCT SUBSTRING(m1.date, 1, 7))', 'int'),
			])
			->whereStatus(\cash\Cash::DRAFT)
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			->group(['register'])
			->getCollection();

		if($cCashDraft->notEmpty()) {

			$eCashDraft = $cCashDraft->first();

			$named = ($cCashDraft->count() === 1);

			return [
				'reason' => self::EMPTY_CASH_DRAFT,
				'eRegister' => ($cCashDraft->count() === 1) ? $eCashDraft['register'] : new \cash\Register(),
				'month' => $named ? mb_substr($eCashDraft['firstDate'], 0, 7) : NULL,
				'single' => ($named and $eCashDraft['months'] === 1),
			];

		}

		if(
			\bank\BankAccount::model()
				->whereStatus(\bank\BankAccount::ACTIVE)
				->exists() === FALSE)
		{
			return ['reason' => self::EMPTY_NO_TRACE, 'eBankAccount' => new \bank\BankAccount()];
		}

		if(
			\bank\Cashflow::model()
				->whereStatus('!=', \bank\Cashflow::DELETED)
				->exists() === FALSE
		) {

			$eBankAccount = \bank\BankAccountLib::getDefaultAccount();

			// Le compte voyage avec la raison : la trace qui manque n'est plus un compte à ajouter, ce
			// sont les opérations de celui-ci.
			if($eBankAccount['enableBankingAccessValidUntil'] === NULL) {
				return ['reason' => self::EMPTY_NO_TRACE, 'eBankAccount' => $eBankAccount];
			}

			return ['reason' => self::EMPTY_BANK_NO_MOVEMENT, 'eBankAccount' => $eBankAccount];

		}

		if(
			\bank\Cashflow::model()
				->whereStatus('!=', \bank\Cashflow::DELETED)
				->whereReconciliationStatus(NULL)
				->whereDate('>=', $eFinancialYear['startDate'])
				->whereDate('<=', $eFinancialYear['endDate'])
				->exists() === FALSE
		) {

			$eFinancialYearElsewhere = self::getFinancialYearWithMaterial($eStructure);

			if($eFinancialYearElsewhere->notEmpty()) {
				return ['reason' => self::EMPTY_OTHER_YEAR, 'eFinancialYearElsewhere' => $eFinancialYearElsewhere];
			}

			return ['reason' => self::EMPTY_NOTHING];

		}

		return [
			'reason' => self::EMPTY_BANK_UNRECONCILED,
			'pendingMonth' => self::getFirstPendingMonth($summary),
		];

	}

	/**
	 * Un autre exercice de la structure qui, lui, a quelque chose à importer — vide s'il n'y en a pas.
	 *
	 * L'écran s'ouvre sur l'exercice le plus récent, que personne n'a choisi : une structure qui n'a
	 * pas fini d'importer le précédent avant l'ouverture du suivant s'entend donc dire qu'elle n'a
	 * rien à importer, alors que son travail est à un exercice de là. Le cas se renouvelle à chaque
	 * ouverture d'exercice ; le compter un jour donné le ferait paraître marginal alors qu'il est
	 * cyclique.
	 *
	 * L'exercice n'est rendu que s'il porte réellement de quoi importer : un lien qui n'aboutit pas
	 * vaut moins que pas de lien. Donc `todo` et non `total`, qui compte aussi le déjà importé, et
	 * les seuls exercices ouverts — on n'importe pas dans un exercice clos, et l'écran d'arrivée n'y
	 * rendrait qu'un bandeau de clôture.
	 *
	 * Ce filtre borne aussi le coût : la boucle rappelle getImportSummary(), qui pèse une vingtaine de
	 * requêtes, et un exercice ouvert de plus est l'exception — une structure n'en ouvre un second que
	 * le temps de terminer le précédent.
	 */
	private static function getFinancialYearWithMaterial(\structure\Structure $eStructure): \financialYear\FinancialYear {

		foreach($eStructure['cFinancialYear'] as $eFinancialYear) {

			if(
				$eFinancialYear['id'] === $eStructure['eFinancialYear']['id']
				or $eFinancialYear['status'] !== \financialYear\FinancialYear::OPEN
			) {
				continue;
			}

			if(self::getImportSummary($eStructure, $eFinancialYear)['todo'] > 0) {
				return $eFinancialYear;
			}

		}

		return new \financialYear\FinancialYear();

	}

	/**
	 * Le plus ancien mois échu qui a des règlements sans trace, ou NULL s'il n'y en a aucun.
	 *
	 * L'écran des règlements sans trace refuse un mois nul, absent du sommaire ou non échu
	 * (getPendingPeriod()) : le bouton ne se rend donc que si un mois éligible existe, sans quoi il
	 * mènerait à une erreur. 21 exercices ouverts du parc commencent ce mois-ci ou plus tard.
	 */
	private static function getFirstPendingMonth(array $summary): ?string {

		foreach($summary['months'] as $month => $data) {

			if($month < \Clock::month() and $data['pending']['count'] > 0) {
				return $month;
			}

		}

		return NULL;

	}

	/**
	 * Les factures électroniques que portent les règlements encaissés d'une structure, sur une
	 * période si elle est donnée.
	 *
	 * C'est la liste à examiner dans la base de la structure avant de filtrer les règlements : elle
	 * est bornée par la période de l'écran, là où lire les factures à écarter depuis leur table
	 * chargerait tout l'historique des achats ou des ventes.
	 */
	private static function getCarriedInvoicingIds(\structure\Structure $eStructure, ?string $from, ?string $to): array {

		$mPayment = new \payment\PaymentModel();

		return $mPayment
			->whereStructure($eStructure)
			->whereSource(\payment\Payment::INVOICING)
			->whereStatus(\payment\Payment::PAID)
			->whereInvoicing('!=', NULL)
			->where(fn() => 'paidAt BETWEEN '.$mPayment->format($from).' AND '.$mPayment->format($to), if: $from !== NULL and $to !== NULL)
			->getColumn('invoicing')
			->getIds();

	}

	/**
	 * Ce que les filtres des règlements de vente d'une période lisent avant de filtrer : les factures
	 * électroniques que portent les règlements, celles que filterPayments() écarte des ventes, et les
	 * marchés éclatés. Le tout ne dépend que de la structure et de la période, et se passe à chaque
	 * filtre (`$saleExclusions`) quand un appelant en lit plusieurs sur la même : un filtre qui ne le reçoit
	 * pas fait ses lectures lui-même.
	 *
	 * @return array{invoicingsCarried: int[], invoicingsExcluded: int[], split: array{groups: int[], remaining: int[]}}
	 */
	private static function getSaleExclusions(\structure\Structure $eStructure, string $from, string $to): array {

		$invoicingsCarried = self::getCarriedInvoicingIds($eStructure, $from, $to);

		return [
			'invoicingsCarried' => $invoicingsCarried,
			'invoicingsExcluded' => InvoicingLib::getExcludedIds($invoicingsCarried, \invoicing\Invoicing::OUT, TRUE),
			'split' => \payment\PaymentMarketLib::getSplit($eStructure, $from, $to),
		];

	}

	// Les filtres communs aux paiements sans trace : encaissés, sans flux bancaire rapproché, sans
	// opération de caisse, sans cagnotte, pas écartés du cahier de caisse, pas ignorés
	private static function filterPendingPayments(\structure\Structure $eStructure, string $from, string $to, array $saleExclusions = []): \payment\PaymentModel {

		// L'écran ne liste que les ventes. Un paiement sans facture électronique n'est ni un achat
		// ni une vente et reste sur l'écran : c'est l'immense majorité des lignes. La borne vit
		// sur le filtre commun pour que countPendingPayments() compte ce que la liste montre.
		// La facture électronique vit dans la base de la structure et le règlement dans la base
		// commune : les achats s'écartent par liste d'identifiants, jamais par jointure.
		$invoicingsCarried = ($saleExclusions === []) ? self::getCarriedInvoicingIds($eStructure, $from, $to) : $saleExclusions['invoicingsCarried'];
		$invoicingsExcluded = InvoicingLib::getExcludedIds($invoicingsCarried, \invoicing\Invoicing::OUT, FALSE);

		$split = ($saleExclusions === []) ? \payment\PaymentMarketLib::getSplit($eStructure, $from, $to) : $saleExclusions['split'];

		return \payment\Payment::model()
			->join(\selling\Sale::model(), 'm1.sale = m2.id', 'LEFT')
			// Le marché avant le client : un ON ne lit que les tables jointes avant lui
			->join(new \selling\SaleModel(), 'm2.marketParent = m3.id', 'LEFT')
			->join(\selling\Customer::model(), 'COALESCE(m2.customer, m3.customer, m1.customer) = m4.id AND m4.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->join(new \payment\MethodModel(), 'm1.method = m5.id AND m5.fqn = '.\payment\Method::model()->format(\payment\MethodLib::WALLET), 'LEFT')
			// La ligne « Cagnotte » d'un marché additionne les règlements par cagnotte de ses ventes, qui
			// portent seuls le lien vers la cagnotte et passent en comptabilité par elle : elle ne
			// dit aucun encaissement, et aucun cahier ni relevé ne pourrait la reprendre.
			->where('m5.id IS NULL OR m2.profile != '.\selling\Sale::model()->format(\selling\Sale::MARKET))
			->or(
				fn() => $this->where('m1.invoicing IS NULL'),
				fn() => $this->where('m1.invoicing', 'NOT IN', $invoicingsExcluded),
				if: $invoicingsExcluded !== [],
			)
			->where('m4.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.status = "'.\payment\Payment::PAID.'"')
			->where('m1.cashflow IS NULL')
			->where('m1.cash IS NULL')
			->where('m1.methodWallet IS NULL')
			->where('m1.cashStatus != "'.\payment\Payment::IGNORED.'"')
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m2.id IS NULL OR (m2.invoice IS NULL AND (m2.profile != "'.\selling\Sale::SALE_MARKET.'"'.($split['remaining'] === [] ? '' : ' OR m1.id IN ('.implode(', ', $split['remaining']).')').'))')
			// Les statuts de filterPayments() : le règlement d'une vente annulée n'entre ni au journal ni au
			// cahier (`CashSetting::SALE_STATUSES`), l'écran ne proposerait qu'un import qui ne trouve rien
			->where('m2.id IS NULL OR m2.preparationStatus IN ("'.join('", "', [\selling\Sale::CONFIRMED, \selling\Sale::SELLING, \selling\Sale::PREPARED, \selling\Sale::DELIVERED]).'")')
			->where('m1.id', 'NOT IN', $split['groups'], if: $split['groups'] !== [])
			// Une vente de caisse d'un marché éclaté appartient à la période de son marché, pas à celle de son
			// règlement : réglée le 1er pour un marché du 31, elle ne serait sinon d'aucune période
			->where('m1.paidAt BETWEEN '.\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to).($split['remaining'] === [] ? '' : ' OR m1.id IN ('.implode(', ', $split['remaining']).')'));

	}

	// Les filtres communs aux ventes sans règlement : aux particuliers, livrées, non facturées, sans
	// paiement encaissé. Les ventes aux professionnels attendent leur facture, qui portera le
	// règlement ; une vente déclarée « ne sera pas payée » ou ignorée est un choix qu'on ne redemande pas.
	// Un client ignoré emporte toutes ses ventes, passées comme à venir : anti-join plutôt qu'un
	// NOT IN, la liste des clients ignorés n'ayant aucune raison de rester courte.
	//
	// Le client déclaré en autoconsommation sort aussi ses ventes de ce jeu : elles ne sont pas des ventes
	// à régulariser, leur valeur est saisie au point de clôture « Autoconsommation »
	// (`financialYear\ClosingSelfConsumptionLib`). Le client ne se joint que s'il sort la vente du jeu,
	// ignoré ou déclaré : un client absent de la jointure désigne la vente ordinaire.
	//
	// L'index imposé est la plage de dates de la structure, que toutes les variantes du filtre bornent. Sur la
	// plage d'un exercice, MySQL lui préfère sinon le croisement de [structure, profile] avec les index
	// d'`invoice` et d'`accountingHash`, deux colonnes que IS NULL laisse presque entières.
	private static function filterUnpaidSales(\structure\Structure $eStructure, string $from, string $to): \selling\SaleModel {

		return \selling\Sale::model()
			->option('index-force', ['structure', 'deliveredAt'])
			->join(\payment\Payment::model(), 'm1.id = m2.sale AND m2.status = "'.\payment\Payment::PAID.'"', 'LEFT')
			->join(\selling\Customer::model(), 'm1.customer = m3.id AND (m3.accountingIgnoredAt IS NOT NULL OR m3.accountingNature IS NOT NULL)', 'LEFT')
			->where(self::getUnpaidSaleCondition())
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus = "'.\selling\Sale::DELIVERED.'"')
			->where('m1.profile = "'.\selling\Sale::SALE.'"')
			->where('m1.type = "'.\selling\Sale::PRIVATE.'"')
			->where('m1.invoice IS NULL')
			->where('m1.paymentStatus IS NULL OR m1.paymentStatus != "'.\selling\Sale::NEVER_PAID.'"')
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m2.id IS NULL')
			// Une souscription réglée par la cagnotte, livrée dès la souscription, n'attend aucun règlement d'elle-même : chaque
			// livraison faite en débite la part (`\pass\PassLib::debitWallet()`), et la part livrée non débitée se constate à la
			// clôture (`\financialYear\ClosingAccrualLib::getPassSales()`)
			->where('(m1.pass IS NULL OR NOT '.SaleLib::getPassWalletSql('m1.pass').')')
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($from).' AND '.\selling\Sale::model()->format($to));

	}

	// La vente ordinaire, que la régularisation reprend : aucun client, ou un client ni ignoré ni déclaré
	private static function getUnpaidSaleCondition(): string {

		return 'm3.id IS NULL';

	}

	// La période de l'écran des règlements sans trace : toujours un mois échu de l'exercice
	public static function getPendingPeriod(?string $month, array $summary): array {

		if($month === NULL or array_key_exists($month, $summary['months']) === FALSE or $month >= \Clock::month()) {
			throw new \NotExistsAction();
		}

		return [$month.'-01', date('Y-m-t', strtotime($month.'-01'))];

	}

	/**
	 * La borne haute d'une liste de mois, au dernier jour réel du dernier d'entre eux.
	 *
	 * Un « -31 » posé sur un mois plus court ne lève rien : MySQL écarte la date impossible et la
	 * comparaison ne rend aucune ligne, donc le mois entier disparaissait des compteurs de la frise.
	 */
	private static function getLastDate(array $dates): string {

		return date('Y-m-t', strtotime(last($dates).'-01'));

	}

	public static function getPendingPayments(\structure\Structure $eStructure, string $from, string $to): \Collection {

		return self::filterPendingPayments($eStructure, $from, $to)
			->select([
				// `methodName` avec `method` : l'instantané que le règlement porte survit au retrait de la
				// méthode chez la structure, ce que l'élément délégué ne fait pas.
				// `structure`, `status`, `cashflow` et `cash` : le lien de rapprochement de la ligne les lit (`Payment::canWrite()`, `acceptReconciliateSplit()`)
				'id', 'structure', 'source', 'status', 'paidAt', 'amountIncludingVat', 'methodName', 'cashflow', 'cash',
				'method' => ['id', 'name', 'fqn'],
				'sale' => [
					'id', 'document', 'deliveredAt', 'profile',
					'customer' => ['id', 'name', 'type', 'destination', 'accountingIgnoredAt'],
					'marketParent' => ['customer' => ['id', 'name', 'type', 'destination', 'accountingIgnoredAt']],
				],
				'invoice' => ['id', 'number', 'date', 'customer' => ['id', 'name', 'type', 'destination', 'accountingIgnoredAt']],
				// Le filtre ne borne pas la source : un règlement de cagnotte ou de facture
				// électronique arrive ici comme les autres, et l'écran doit pouvoir le nommer.
				'wallet' => ['id', 'customer' => ['id', 'name', 'type', 'destination', 'accountingIgnoredAt']],
				'invoicing' => \invoicing\InvoicingElement::getSelection(),
			])
			->sort(['m1_paidAt' => SORT_ASC, 'm1_id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le règlement annoncé d'une vente sans trace, indexé par vente.
	 *
	 * ⚠️ Sans borne sur le statut, et c'est tout l'objet : `filterUnpaidSales()` écarte une vente dès
	 * qu'un règlement `PAID` la couvre, donc ce qui reste ici est au mieux un règlement annoncé et
	 * jamais encaissé. Il porte pourtant son moyen de paiement, que l'écran taisait en annonçant
	 * « aucun règlement » — mesuré le 2026-09-08 sur l'exercice ouvert de la structure 7 : 45 ventes
	 * sans trace, 45 avec un moyen déclaré.
	 *
	 * `cashflow` et `cash` vides : un règlement déjà rattaché à un mouvement ou à un cahier n'a plus
	 * de rapprochement à offrir, et l'écran ne le proposerait que pour le voir refusé
	 * (`Payment::acceptReconciliate()`).
	 */
	public static function getPaymentsBySale(\Collection $cSale): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		return \payment\Payment::model()
			->select([
				// `structure`, `source`, `cashflow`, `cash` et `wallet` : le lien de rapprochement de la ligne les lit (`Payment::canWrite()`, `acceptReconciliateSplit()`)
				'id', 'structure', 'source', 'sale', 'status', 'paidAt', 'amountIncludingVat', 'methodName', 'cashflow', 'cash', 'wallet',
				'method' => ['id', 'name', 'fqn'],
			])
			->whereSale('IN', $cSale)
			->whereCashflow(NULL)
			->whereCash(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'sale');

	}

	public static function getUnpaidSales(\structure\Structure $eStructure, string $from, string $to): \Collection {

		return self::filterUnpaidSales($eStructure, $from, $to)
			->select([
				'id', 'document', 'deliveredAt', 'priceIncludingVat', 'paymentStatus', 'preparationStatus', 'invoice', 'accountingIgnoredAt',
				// Le libellé de l'état d'une souscription d'abonnement (`SaleUi::getPreparationStatusLabel()`)
				'pass', 'duplicateOf',
				'customer' => ['id', 'name', 'type', 'destination', 'accountingIgnoredAt'],
			])
			->sort(['m1_deliveredAt' => SORT_ASC, 'm1_id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * @param $saleExclusions Les lectures de getSaleExclusions() sur la même période, si l'appelant les a déjà faites
	 */
	public static function countPendingPayments(\structure\Structure $eStructure, array $dates, array $saleExclusions = []): \Collection {

		return self::filterPendingPayments($eStructure, first($dates).'-01', self::getLastDate($dates), $saleExclusions)
			->select([
				// Même mois que la liste : une vente de caisse restante appartient à la période de son marché
				'month' => new \Sql('SUBSTRING(IF(m2.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE_MARKET).', m3.deliveredAt, m1.paidAt), 1, 7)', 'string'),
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group(['m1_month'])
			->getCollection(index: ['month']);

	}

	// Les ventes livrées sans règlement de la synthèse, par mois
	public static function countUnpaidSales(\structure\Structure $eStructure, array $dates): \Collection {

		return self::filterUnpaidSales($eStructure, first($dates).'-01', self::getLastDate($dates))
			->select([
				'month' => new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)', 'string'),
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group(['m1_month'])
			->getCollection(index: ['month']);

	}

	/**
	 * Les documents que l'écran d'un mois propose d'importer : aucun en trésorerie, ceux de getDocuments()
	 * à l'engagement, bornés à l'exercice comme dans ImportLib::do().
	 */
	public static function getMonthDocuments(\structure\Structure $eStructure, string $type, string $from, string $to, string $direction): \Collection {

		$eFinancialYear = $eStructure['eFinancialYear'];

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return new \Collection();
		}

		return self::getDocuments($eStructure, $type, max($from, $eFinancialYear['startDate']), min($to, $eFinancialYear['endDate']), $direction);

	}

	/**
	 * Les documents qu'un import à l'engagement écrit avant les règlements du mois : factures et factures
	 * électroniques de vente pour 'invoice', factures électroniques dans le sens demandé pour 'invoicing',
	 * ventes sans document pour 'sale'. Chaque document porte sa seule pièce de tiers (['operations']) :
	 * ses règlements entrent un à un par getPayments(), chacun le mois de son mouvement.
	 */
	public static function getDocuments(\structure\Structure $eStructure, string $type, string $from, string $to, string $direction): \Collection {

		$eStructure->expects(['cFinancialYear', 'eFinancialYear']);

		$cAccount = \account\AccountLib::deferred($eStructure, $eStructure['eFinancialYear']);

		$cDocument = new \Collection();

		if($type === 'sale') {

			$cSale = SaleLib::getForAccrualImport($eStructure, $from, $to);

			if($cSale->notEmpty()) {
				[$fec, ] = new FecSaleLib($cAccount, eStructure: $eStructure, forImport: TRUE, cSale: $cSale)->generate();
				$cDocument->mergeCollection(self::attachDocumentOperations($cSale, $fec));
			}

			return $cDocument;

		}

		if($type === 'invoice') {

			$cInvoice = InvoiceLib::getForAccrualImport($eStructure, $from, $to);

			if($cInvoice->notEmpty()) {
				[$fec, ] = new FecInvoiceLib($cAccount, eStructure: $eStructure, forImport: TRUE, cInvoice: $cInvoice)->generate();
				$cDocument->mergeCollection(self::attachDocumentOperations($cInvoice, $fec));
			}

		}

		$cInvoicing = InvoicingLib::getForAccrualImport($eStructure, $from, $to, $direction);

		if($cInvoicing->notEmpty()) {
			[$fec, ] = new FecInvoicingLib($cAccount, cInvoicing: $cInvoicing, forImport: TRUE)->generate();
			$cDocument->mergeCollection(self::attachDocumentOperations($cInvoicing, $fec));
		}

		return $cDocument;

	}

	/** Les lignes d'un seul générateur : deux documents de classes différentes peuvent porter le même id */
	private static function attachDocumentOperations(\Collection $cDocument, array $fec): \Collection {

		foreach($cDocument as $eDocument) {

			$eDocument['operations'] = FecLib::sortOperations(
				array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $eDocument['id'])
			);
			$eDocument['missing'] = ['reasons' => [], 'cItem' => new \Collection()];

		}

		return $cDocument;

	}

	private static function buildImportSource(string $type, int $todo, int $imported): array {

		return [
			'type' => $type,
			'eRegister' => new \cash\Register(),
			'todo' => $todo,
			'imported' => $imported,
			'total' => $todo + $imported,
			'blocked' => NULL,
			'documents' => NULL,
			'payments' => NULL,
			'later' => 0,
			'declined' => 0,
			'unproposed' => 0,
		];

	}

	/**
	 * Une source à l'engagement compte ses documents et ses règlements ; ce qu'elle a à importer est
	 * la somme des deux. Un règlement qui attend encore la pièce de tiers de son document n'y compte
	 * pas. Ce qui attend un mois échu (les ventes sans facture du mois en cours, D6) va dans `later`.
	 */
	private static function buildAccrualImportSource(string $type, array $documents, array $payments, int $later = 0): array {

		$source = self::buildImportSource($type, $documents['todo'] + $payments['todo'], $documents['imported'] + $payments['imported']);
		$source['documents'] = $documents;
		$source['payments'] = $payments;
		$source['later'] = $later;

		return $source;

	}

	/**
	 * @param $ready les règlements du mois prêts à s'importer, $all tous ceux du mois : l'écart attend
	 * @param $advance les règlements d'autres mois que le lot reprend avec leur document
	 * @param $waitingMonths les mois des documents que les règlements en attente attendent, dans l'ordre
	 */
	private static function buildAccrualPayments(int $ready, int $advance, int $all, int $imported, array $waitingMonths): array {

		return [
			'todo' => $ready + $advance,
			'waiting' => $all - $ready,
			'waitingMonths' => $waitingMonths,
			'imported' => $imported,
		];

	}

	/**
	 * À l'engagement, par mois de règlement, les mois des documents que ses règlements attendent : ceux
	 * que countNotImportedPayments() compte sans le filtre des règlements prêts, moins ceux qu'il compte
	 * avec. Deux comptes égaux disent qu'aucun n'attend, sans relire les règlements.
	 *
	 * @return array<string, string[]>
	 */
	private static function getWaitingDocumentMonths(\structure\Structure $eStructure, array $dates, string $type, string $direction, \Collection $cPaymentReady, \Collection $cPaymentAll, array $saleExclusions = []): array {

		if($cPaymentReady->sum('count') === $cPaymentAll->sum('count')) {
			return [];
		}

		$from = first($dates).'-01';
		$to = self::getLastDate($dates);
		$period = 'm1.paidAt BETWEEN '.\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to);

		$ready = self::filterNotImportedPayments($eStructure, $from, $to, $type, $direction, TRUE, $saleExclusions)
			->option('index-ignore', ['accountingHash'])
			->select(['id'])
			->where($period)
			->getColumn('id');

		$cPayment = self::filterNotImportedPayments($eStructure, $from, $to, $type, $direction, FALSE, $saleExclusions)
			->option('index-ignore', ['accountingHash'])
			->select([
				'source', 'paidAt',
				'invoice' => ['date'],
				'invoicing' => ['date'],
				'sale' => ['deliveredAt'],
			])
			->where($period)
			->where('m1.id', 'NOT IN', $ready, if: $ready !== [])
			->getCollection();

		$months = [];

		foreach($cPayment as $ePayment) {

			$date = match($ePayment['source']) {
				\payment\Payment::INVOICE => $ePayment['invoice']['date'],
				\payment\Payment::INVOICING => $ePayment['invoicing']['date'],
				\payment\Payment::SALE => $ePayment['sale']['deliveredAt'],
			};

			$months[substr($ePayment['paidAt'], 0, 7)][substr($date, 0, 7)] = TRUE;

		}

		foreach($months as $month => $documentMonths) {
			ksort($documentMonths);
			$months[$month] = array_keys($documentMonths);
		}

		return $months;

	}

	/**
	 * À l'engagement, par source, les documents que les lots des mois de la période écrivent avant leurs
	 * règlements, lus par les mêmes fonctions que getDocuments() : une vente du mois non échu n'y est pas,
	 * elle attend (D6).
	 *
	 * @return array<string, \Collection>
	 */
	private static function getAccrualDocuments(\structure\Structure $eStructure, string $from, string $to): array {

		$documents = [
			'invoice' => InvoiceLib::getForAccrualImport($eStructure, $from, $to, ['id', 'date']),
			'sale' => SaleLib::getForAccrualImport($eStructure, $from, $to, ['id', 'deliveredAt']),
			self::SOURCE_PURCHASE => InvoicingLib::getForAccrualImport($eStructure, $from, $to, \invoicing\Invoicing::IN, ['id', 'date', 'accountingHash']),
		];

		$documents['invoice']->mergeCollection(InvoicingLib::getForAccrualImport($eStructure, $from, $to, \invoicing\Invoicing::OUT, ['id', 'date', 'accountingHash']));

		return $documents;

	}

	/**
	 * Ce qui empêche d'importer les opérations d'un cahier de caisse, s'il y en a à importer.
	 */
	private static function getRegisterBlocked(\cash\Register $eRegister, int $todo, bool $isCashReceipts, string $firstDate): ?string {

		if($todo === 0) {
			return NULL;
		}

		return match(TRUE) {
			($isCashReceipts === FALSE and $eRegister['accountNumber'] === NULL) => self::BLOCKED_ACCOUNT_NUMBER,
			($isCashReceipts === FALSE and $eRegister['hasAccounts'] === FALSE) => self::BLOCKED_ACCOUNTS,
			($eRegister['closedAt'] < $firstDate) => self::BLOCKED_NOT_CLOSED,
			default => NULL,
		};

	}

	/**
	 * Cumule dans $cElementTarget, mois par mois, les compteurs d'une seconde collection.
	 */
	private static function addImportCounts(\Collection $cElementTarget, \Collection $cElementSource): void {

		foreach($cElementSource as $month => $eElementSource) {

			if($cElementTarget->offsetExists($month)) {
				$cElementTarget[$month]['count'] += $eElementSource['count'];
			} else {
				$cElementTarget[$month] = $eElementSource;
			}

		}

	}

	/**
	 * Les opérations de cagnotte à importer, par mois : celui où l'écran et l'import les prennent. Une
	 * cagnotte dont le rapprochement est déjà importé n'en est plus une.
	 *
	 * @param $months WalletLib::getMonthsForPeriod() sur la période à compter
	 */
	public static function countNotImportedWallet(\structure\Structure $eStructure, array $months): \Collection {

		$walletIdsImported = WalletLib::getReconciliatedIds(array_keys($months), imported: TRUE);

		$cWallet = self::filterWallets($eStructure, array_keys($months))
			->select(['id'])
			->where('m1.id', 'NOT IN', $walletIdsImported, if: $walletIdsImported !== [])
			->where(new \Sql('m1.accountingHash IS NULL'))
			->getCollection();

		return self::countWalletsByMonth($cWallet, $months);

	}

	/**
	 * @param $months WalletLib::getMonthsForPeriod() sur la période à compter
	 */
	public static function countImportedWallet(\structure\Structure $eStructure, array $months): \Collection {

		$cWallet = self::filterWallets($eStructure, array_keys($months))
			->select(['id'])
			->where(new \Sql('m1.accountingHash IS NOT NULL'))
			->getCollection();

		return self::countWalletsByMonth($cWallet, $months);

	}

	/** Les mêmes compteurs que countPaymentsByMonth(), pour les cagnottes : `count` par mois */
	private static function countWalletsByMonth(\Collection $cWallet, array $months): \Collection {

		$cWalletCount = new \Collection();

		foreach($cWallet as $eWallet) {

			$month = $months[$eWallet['id']];

			if($cWalletCount->offsetExists($month)) {
				$cWalletCount[$month]['count']++;
			} else {
				$cWalletCount[$month] = new \payment\Wallet(['month' => $month, 'count' => 1]);
			}

		}

		return $cWalletCount;

	}

	public static function getWallets(\structure\Structure $eStructure, string $from, string $to): \Collection {

		$cAccount = \account\AccountLib::deferred($eStructure, $eStructure['eFinancialYear']);

		$cWallet = self::filterWallets($eStructure, WalletLib::getIdsForPeriod($eStructure, $from, $to))
			->select(\payment\Wallet::getSelection() + [
				'cashflow' => \bank\Cashflow::getSelection(),
				'customer' => \selling\Customer::getSelection(),
				'payment' => \payment\Payment::getSelection(),
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'customer' => ['legalName', 'name', 'type']
				],
				'sale' => ['document', 'deliveredAt', 'priceIncludingVat', 'customer' => ['legalName', 'name', 'type']],
				'reconciliation' => \bank\Reconciliation::model()
					->select(\bank\Reconciliation::getSelection())
					->delegateElement('wallet',)
			])
			->where('m1.accountingHash IS NULL')
			->getCollection();

		[$fec, ] = new FecWalletLib($eStructure, $cAccount, TRUE, $cWallet)->generate();

		// Rattacher les opérations aux wallets
		foreach($cWallet as &$eWallet) {

			$eWallet['operations'] = self::filterOperations($fec, $eWallet);
			$eWallet['missing'] = ['reasons' => [], 'cItem' => new \Collection()];
			$eWallet['date'] = $eWallet['payment']['paidAt'] ?? mb_substr($eWallet['createdAt'], 0, 10);

		}

		return $cWallet;
	}

	/** Parmi des cagnottes données, celles dont les opérations s'importent */
	public static function filterWallets(\structure\Structure $eStructure, array $walletIds): \payment\WalletModel {

		return \payment\Wallet::model()
			->whereStructure($eStructure)
			->or(
				fn() => $this->where(new \Sql('m1.source IN ("'.join('", "', [\payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_MANUAL, \payment\Wallet::OUT_MANUAL]).'")')),
				fn() => $this
					->where('m1.cashflow', '!=', NULL)
					->where('m1.source', 'IN', [\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT]),
			)
			->where('m1.id', 'IN', $walletIds)
		;

	}

	public static function countNotImportedCash(\Collection $cRegister, array $dates): \Collection {

		return self::filterCash($cRegister, $dates)
			->select(['month' => new \Sql('SUBSTRING(m1.date, 1, 7)', 'string'), 'status',  'register' => ['id', 'accountNumber'], 'count' => new \Sql('COUNT(*)', 'int')])
			->where(new \Sql('m1.accountingHash IS NULL'))
			->group(['register', 'month', 'status'])
			->getCollection(index: ['register', 'month']);

	}

	public static function countImportedCash(\Collection $cRegister, array $dates): \Collection {

		return self::filterCash($cRegister, $dates)
			->select(['month' => new \Sql('SUBSTRING(m1.date, 1, 7)', 'string'), 'status',  'register' => ['id', 'accountNumber'], 'count' => new \Sql('COUNT(*)', 'int')])
			->where(new \Sql('m1.accountingHash IS NOT NULL'))
			->group(['register', 'month', 'status'])
			->getCollection(index: ['register', 'month']);
	}

	public static function getCash(\structure\Structure $eStructure, \cash\Register $eRegister, string $from, bool $forImport): \Collection {

		$eStructure->expects(['cFinancialYear', 'eFinancialYear']);

		$cAccount = \account\AccountLib::deferred($eStructure, $eStructure['eFinancialYear']);

		$cCash = self::filterCash(new \Collection([$eRegister]), [mb_substr($from, 0, 7)])
			->select(\cash\CashElement::getSelection() + [
				'customer' => \selling\CustomerElement::getSelection(),
				'payment' => \payment\PaymentElement::getSelection(),
				'cashflow' => ['id', 'amount', 'account' => ['accountNumber', 'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')]],
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'cSale' => new \selling\SaleModel()
						->select(\selling\SaleElement::getSelection() + ['cItem' => self::selectSaleItems(), 'customer' => \selling\CustomerElement::getSelection()])
						->delegateCollection('invoice'),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\PaymentElement::getSelection() + ['cashflow' => ['id', 'amount', 'account' => ['accountNumber']]])
						->whereStatus(\payment\Payment::PAID)
						->delegateCollection('invoice'),
				],
				'sale' => \selling\SaleElement::getSelection() + [
					'cItem' => self::selectSaleItems(),
					'customer' => \selling\CustomerElement::getSelection(),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\PaymentElement::getSelection() + ['cashflow' => ['id', 'amount', 'account' => ['accountNumber']]])
						->whereStatus(\payment\Payment::PAID)
						->delegateCollection('sale'),
				],
				'invoicing' => InvoicingLib::getExportSelection(),
				'wallet' => \payment\WalletElement::getSelection() + ['customer' => \selling\CustomerElement::getSelection()],
				'register' => \cash\RegisterElement::getSelection()
			])
			->where('m1.accountingHash IS NULL')
			->sort(['date' => SORT_DESC])
			->option('count')
			->getCollection(NULL, NULL, 'id')
		;

		if($cCash->empty()) {
			return new \Collection();
		}

		$cRegister = \cash\RegisterLib::getAll();

		// À l'import, le cahier relu sous verrou par `ImportLib::do()` donne son compte : une lecture simple pourrait
		// rendre celui d'avant un changement de compte
		if($forImport) {
			$cRegister[$eRegister['id']] = $eRegister;
		}

		$search = new \Search([
			'cRegister' => $cRegister,
			// Un cahier peut porter un moyen de règlement désactivé depuis : sans lui, la ligne FEC
			// perd son nom de règlement et generateLines() casse. ImportLib::do() le charge déjà ainsi.
			'cMethod' => \payment\MethodLib::getByStructure($eStructure, NULL, FALSE),
		]);

		$fecCashLib = new FecCashLib($cAccount, eStructure: $eStructure, search: $search, cCash: $cCash, forImport: $forImport);

		[$fec, ] = $fecCashLib->generate();
		$missingByCash = $fecCashLib->getMissingByCash();

		// Rattacher les opérations aux invoices
		foreach($cCash as &$eCash) {

			$eCash['operations'] = self::filterOperations($fec, $eCash);
			$eCash['missing'] = $missingByCash[$eCash['id']] ?? ['reasons' => [], 'cItem' => new \Collection()];

		}

		return $cCash;

	}

	/**
	 * ⚠️ Indexé par libellé et non par identifiant : c'est la liste que l'étape affiche, et un mois
	 * de marché bloque des milliers d'articles pour quelques dizaines de noms. L'écriture, elle,
	 * repart de tous les articles du libellé — SaleAccountLib::getCashItems() les relit ici même.
	 */
	public static function getMissingCashItems(\Collection $cCash): \Collection {

		$cItemMissing = new \Collection();

		$cSaleByName = [];

		foreach($cCash as $eCash) {

			// Pour le cahier, le référent est **toujours** une vente : `FecCashLib::addMissingItems()`
			// n'est appelé que sur une ligne de vente avec vente ou de facture avec facture
			// (`FecCash.l.php:177-180`), donc une ligne sans origine ne produit aucun article et
			// n'atteint jamais ce rang. Les lignes de facture passent par les ventes de la facture.
			if($eCash['sale']->notEmpty()) {
				$cSale = [$eCash['sale']];
			} else if($eCash['invoice']->notEmpty()) {
				$cSale = $eCash['invoice']['cSale'];
			} else {
				$cSale = [];
			}

			foreach($eCash['missing']['cItem'] as $eItem) {

				$cItemMissing->offsetSet($eItem['name'], $eItem);

				$cSaleByName[$eItem['name']] ??= [];

				foreach($cSale as $eSale) {
					$cSaleByName[$eItem['name']][self::getReferentKey($eSale)] = $eSale;
				}

			}

		}

		foreach($cItemMissing as $name => $eItem) {
			self::applyReferents($eItem, $cSaleByName[$name]);
		}

		return $cItemMissing;

	}

	private static function filterCash(\Collection $cRegister, array $dates): \cash\CashModel {

		// Une opération d'un cahier désactivé n'entre plus en comptabilité, mais celle déjà importée y reste
		return \cash\CashLib::whereForAccounting(\cash\Cash::model())
			->where('m1.date LIKE "'.join('%" OR m1.date LIKE "', $dates).'%"')
			->where('m1.register IN ('.join(', ', $cRegister->getIds()).')', if: $cRegister->count() > 0)
			->where('m1.source NOT IN ("'.join('", "', \cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING).'")')
			->where(new \Sql('m1.status = "'.\cash\Cash::VALID.'"'))
		;

	}

	/**
	 * @param $accrual Ne compter que les règlements prêts à s'importer à l'engagement (filterAccrualReadyPayments())
	 * @param $saleExclusions Les lectures de getSaleExclusions() sur la même période, si l'appelant les a déjà faites
	 */
	public static function countNotImportedPayments(\structure\Structure $eStructure, array $dates, string $type, ?string $direction, bool $accrual = FALSE, array $saleExclusions = []): \Collection {

		$from = first($dates).'-01';
		$to = self::getLastDate($dates);

		return self::countPaymentsByMonth(self::filterNotImportedPayments($eStructure, $from, $to, $type, $direction, $accrual, $saleExclusions), $dates, $from, $to);

	}

	private static function filterNotImportedPayments(\structure\Structure $eStructure, string $from, string $to, string $type, ?string $direction, bool $accrual, array $saleExclusions): \payment\PaymentModel {

		$mPayment = self::filterPayments($eStructure, $type, FALSE, $direction, $from, $to, $saleExclusions);

		if($accrual) {
			self::filterAccrualReadyPayments($eStructure, $type, $from, $to, $saleExclusions);
		}

		return $mPayment;

	}

	/**
	 * Les opérations de chaque source et de chaque mois que l'import laissera de côté parce qu'un article
	 * vendu ou une ligne de facture électronique n'a pas de compte, et les documents en cause.
	 *
	 * C'est ce que l'écran d'une source pose par ImportLib::applyIgnoredReasons(), IGNORED_MISSING_ACCOUNT
	 * sur l'opération, ou IGNORED_DOCUMENT_BLOCKED sur le règlement que son document du même lot fait
	 * attendre, mais sans générer une écriture : l'écran le calcule pour un mois, la synthèse le doit pour
	 * tout l'exercice au chargement. Les opérations sont celles que la synthèse compte à importer, lues
	 * par les mêmes filtres. Le compte se décide toujours par Item::hasAccountNumber() et
	 * Line::hasAccountNumber() : les requêtes n'écartent que ce qui en a un à coup sûr.
	 *
	 * À l'engagement, un règlement n'écrit pas les articles d'un document dont la pièce est déjà écrite :
	 * seul un document qui ne l'est pas le retient, qu'il soit dans le lot du mois ou que le règlement
	 * l'écrive lui-même (une vente de marché, un document antérieur à toute pièce).
	 *
	 * @param $documents getAccrualDocuments(), vide en trésorerie
	 * @param $advancePayments par source, getAdvancePaymentsByMonth(), vide en trésorerie
	 * @param $walletMonths WalletLib::getMonthsForPeriod() sur la période
	 * @return array<string, array> par source puis par mois, et pour les cahiers par cahier puis par mois
	 */
	private static function countIncomplete(\structure\Structure $eStructure, array $dates, bool $isAccrual, array $saleExclusions, array $documents, array $advancePayments, array $walletMonths): array {

		$from = first($dates).'-01';
		$to = self::getLastDate($dates);

		// Chaque opération, avec sa source, son mois et la clé de son document (getReferentKey())
		$operations = [];

		// Un exercice tenu au livre des recettes range toute opération au même compte : rien n'y manque. Un
		// règlement y entre par l'exercice de sa date de paiement (FecPaymentLib::getReferenceDate())
		$cFinancialYearCashReceipts = $eStructure['cFinancialYear']->find(fn($eFinancialYear) => $eFinancialYear->isCashReceipts());

		// Les filtres de la synthèse, source par source : les cagnottes s'y comptent sans le filtre des
		// règlements prêts, à l'engagement aussi, et les exclusions de vente ne concernent pas les achats
		$payments = [
			'invoice' => ['invoice', \invoicing\Invoicing::OUT, $isAccrual, $saleExclusions],
			'sale' => ['sale', \invoicing\Invoicing::OUT, $isAccrual, $saleExclusions],
			'wallet' => ['wallet', \invoicing\Invoicing::OUT, FALSE, $saleExclusions],
			self::SOURCE_PURCHASE => ['invoicing', \invoicing\Invoicing::IN, $isAccrual, []],
		];

		foreach($payments as $source => [$type, $direction, $accrual, $exclusions]) {

			$cPayment = self::filterNotImportedPayments($eStructure, $from, $to, $type, $direction, $accrual, $exclusions)
				->option('index-ignore', ['accountingHash'])
				->select(['source', 'sale', 'invoice', 'invoicing', 'paidAt'])
				->where('m1.paidAt BETWEEN '.\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to))
				->getCollection();

			foreach($cPayment as $ePayment) {

				if($cFinancialYearCashReceipts->find(fn($eFinancialYear) => $ePayment['paidAt'] >= $eFinancialYear['startDate'] and $ePayment['paidAt'] <= $eFinancialYear['endDate'])->notEmpty()) {
					continue;
				}

				$operations[] = [
					'source' => $source,
					'month' => substr($ePayment['paidAt'], 0, 7),
					'document' => self::getReferentKey(self::getPaymentDocument($ePayment)),
					'isPayment' => TRUE,
				];

			}

		}

		// À l'engagement, les documents que le mois écrit, et les règlements d'avance qu'il reprend avec eux
		foreach($documents as $source => $cDocument) {
			foreach($cDocument as $eDocument) {
				$operations[] = [
					'source' => $source,
					'month' => substr(FecLib::getDocumentDate($eDocument), 0, 7),
					'document' => self::getReferentKey($eDocument),
					'isPayment' => FALSE,
				];
			}
		}

		foreach($advancePayments as $source => $months) {
			foreach($months as $month => $payments) {
				foreach($payments as $ePayment) {
					$operations[] = [
						'source' => $source,
						'month' => $month,
						'document' => self::getReferentKey(self::getPaymentDocument($ePayment)),
						'isPayment' => TRUE,
					];
				}
			}
		}

		// Les opérations de caisse que Cash::acceptAccountingImport() refusera : une vente ou une facture se
		// juge sur son document, comme ses règlements, le reste par acceptAccountingImport(). La requête
		// n'écarte que ce qui porte un compte et dont le refus ne tient qu'à ce compte : un mouvement
		// bancaire se juge aussi sur le compte de son opération, une cagnotte sur les réglages de la structure
		$cCash = self::filterCash(new \Collection(), $dates)
			->select([
				'id', 'source', 'type', 'date', 'accountNumber', 'vatRate', 'accountingHash',
				'register' => ['accountNumber', 'paymentMethod'],
				'sale' => ['invoice', 'profile'],
				'invoice',
				'cashflow' => ['account' => ['accountNumber']],
				'wallet' => ['source'],
			])
			->where('m1.accountingHash IS NULL')
			->where('m1.source != "'.\cash\Cash::INVOICING.'"')
			->where('m1.source IN ("'.\cash\Cash::SELL_SALE.'", "'.\cash\Cash::SELL_INVOICE.'", "'.\cash\Cash::BANK_MANUAL.'", "'.\cash\Cash::BANK_CASHFLOW.'", "'.\cash\Cash::WALLET.'") OR m1.accountNumber IS NULL')
			->getCollection();

		$cashDocuments = [];

		foreach($cCash as $eCash) {

			$eDocument = match($eCash['source']) {
				\cash\Cash::SELL_SALE => $eCash['sale']['invoice']->notEmpty() ? $eCash['sale']['invoice'] : $eCash['sale'],
				\cash\Cash::SELL_INVOICE => $eCash['invoice'],
				default => NULL,
			};

			if($eDocument !== NULL) {
				$cashDocuments[$eCash['id']] = self::getReferentKey($eDocument);
			}

		}

		$referents = [];

		foreach(array_merge(array_column($operations, 'document'), $cashDocuments) as $document) {
			[$species, $id] = explode('-', $document);
			$referents[$species][$id] = (int)$id;
		}

		// La pièce de chaque document sans compte, écrite ou non, sous la clé de getReferentKey()
		$documentsMissing = self::getSalesWithoutAccount($eStructure, $referents['sale'] ?? [], $referents['invoice'] ?? []) + self::getInvoicingsWithoutAccount($referents['invoicing'] ?? []);

		$marketsMissing = self::getMarketsWithoutAccount($eStructure, $cCash
			->find(fn($eCash) => $eCash['source'] === \cash\Cash::SELL_SALE and $eCash['sale']->notEmpty() and $eCash['sale']['profile'] === \selling\Sale::MARKET)
			->getColumnCollection('sale')
			->getIds());

		$counts = [];

		foreach($operations as $operation) {

			$document = $operation['document'];

			if(array_key_exists($document, $documentsMissing) === FALSE) {
				continue;
			}

			if($isAccrual and $operation['isPayment'] and $operation['source'] !== 'wallet' and $documentsMissing[$document]) {
				continue;
			}

			$counts[$operation['source']][$operation['month']] ??= ['documents' => [], 'operations' => 0, 'payments' => 0];
			$counts[$operation['source']][$operation['month']]['documents'][$document] = TRUE;
			$counts[$operation['source']][$operation['month']]['operations']++;

			if($operation['isPayment']) {
				$counts[$operation['source']][$operation['month']]['payments']++;
			}

		}

		$counts = array_map(fn($months) => array_map(fn($count) => ['documents' => count($count['documents'])] + $count, $months), $counts);

		// L'import écrit une opération de cagnotte sur le compte des réglages de la structure, jamais sur ceux
		// des articles : son refus vient de l'écriture que l'import générera, comme à l'écran de la source, au
		// mois où l'écran la prend
		foreach(self::getWallets($eStructure, $from, $to) as $eWallet) {

			$month = $walletMonths[$eWallet['id']];

			if(in_array($month, $dates, TRUE) and ImportLib::getIgnoredReason($eWallet) === ImportLib::IGNORED_MISSING_ACCOUNT) {
				$counts['wallet'][$month] ??= ['documents' => 0, 'operations' => 0, 'payments' => 0];
				$counts['wallet'][$month]['documents']++;
				$counts['wallet'][$month]['operations']++;
			}

		}

		// Un cahier compte par cahier : une opération y est un document. Une ligne de marché se juge aussi sur
		// les articles de ses ventes de caisse au taux de la ligne, réglées par le moyen du cahier, que l'import
		// écrit ; un trop-perçu porte son compte et s'écrit comme une saisie
		foreach($cCash as $eCash) {

			$isMissing = array_key_exists($eCash['id'], $cashDocuments)
				? array_key_exists($cashDocuments[$eCash['id']], $documentsMissing)
				: ($eCash->acceptAccountingImport() === FALSE);

			if(
				$isMissing === FALSE and
				$eCash['source'] === \cash\Cash::SELL_SALE and
				$eCash['accountNumber'] === NULL and
				$eCash['sale']->notEmpty() and
				$eCash['sale']['profile'] === \selling\Sale::MARKET
			) {
				$isMissing = isset($marketsMissing[$eCash['sale']['id']][$eCash['register']['paymentMethod']['id']][self::getMarketVatKey($eCash['vatRate'])]);
			}

			if($isMissing) {
				$month = substr($eCash['date'], 0, 7);
				$counts['cash'][$eCash['register']['id']][$month] ??= ['documents' => 0, 'operations' => 0, 'payments' => 0];
				$counts['cash'][$eCash['register']['id']][$month]['documents']++;
				$counts['cash'][$eCash['register']['id']][$month]['operations']++;
			}

		}

		return $counts;

	}

	// Le document dont un règlement écrit les articles : sa source le désigne, sauf pour une cagnotte, qui
	// le lit dans le même ordre que getMissingAccounts()
	private static function getPaymentDocument(\payment\Payment $ePayment): \selling\Invoice|\invoicing\Invoicing|\selling\Sale {

		if($ePayment['source'] === \payment\Payment::WALLET) {

			if($ePayment['invoice']->notEmpty()) {
				return $ePayment['invoice'];
			} else if($ePayment['sale']->notEmpty()) {
				return $ePayment['sale'];
			} else {
				return $ePayment['invoicing'];
			}

		}

		return match($ePayment['source']) {
			\payment\Payment::INVOICE => $ePayment['invoice'],
			\payment\Payment::INVOICING => $ePayment['invoicing'],
			\payment\Payment::SALE => $ePayment['sale'],
		};

	}

	/**
	 * Parmi des ventes et des factures, celles dont un article n'a pas de compte, sous la clé de
	 * getReferentKey(), avec pour valeur le fait que leur pièce est déjà écrite.
	 */
	private static function getSalesWithoutAccount(\structure\Structure $eStructure, array $saleIds, array $invoiceIds): array {

		if($invoiceIds !== []) {
			$saleIds = array_merge($saleIds, \selling\Sale::model()
				->whereInvoice('IN', $invoiceIds)
				->getColumn('id'));
		}

		$documents = [];

		foreach(self::getItemsWithoutAccount($eStructure, $saleIds) as $eItem) {

			$eSale = $eItem['sale'];

			if($eSale['invoice']->notEmpty()) {
				$documents[self::getReferentKey($eSale['invoice'])] = ($eSale['invoice']['accountingHash'] !== NULL);
			} else {
				$documents[self::getReferentKey($eSale)] = ($eSale['accountingHash'] !== NULL);
			}

		}

		return $documents;

	}

	/**
	 * Parmi des marchés, ceux dont une vente de caisse livrée porte un article sans compte, par moyen de
	 * règlement de cette vente et par taux de l'article : l'import d'une ligne de marché au cahier écrit,
	 * au taux de la ligne, les articles des ventes réglées par le moyen du cahier
	 * (`FecCashLib::generateMarketLines()`), pas ceux du marché.
	 *
	 * @return array<int, array<int, array<string, true>>> par marché, par moyen de règlement, puis par taux
	 */
	private static function getMarketsWithoutAccount(\structure\Structure $eStructure, array $marketIds): array {

		if($marketIds === []) {
			return [];
		}

		$cSale = \selling\Sale::model()
			->select(['id', 'marketParent'])
			->whereStructure($eStructure)
			->whereMarketParent('IN', $marketIds)
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->getCollection(index: 'id');

		$rates = [];

		foreach(self::getItemsWithoutAccount($eStructure, $cSale->getIds()) as $eItem) {
			$rates[$eItem['sale']['id']][self::getMarketVatKey($eItem['vatRate'])] = TRUE;
		}

		if($rates === []) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(['sale', 'method'])
			->whereSale('IN', array_keys($rates))
			->getCollection();

		$markets = [];

		foreach($cPayment as $ePayment) {

			$saleId = $ePayment['sale']['id'];
			$marketId = $cSale[$saleId]['marketParent']['id'];
			$methodId = $ePayment['method']['id'];

			$markets[$marketId][$methodId] ??= [];
			$markets[$marketId][$methodId] += $rates[$saleId];

		}

		return $markets;

	}

	/** Le taux d'une ligne du cahier et celui d'un article se comparent ainsi, l'un décimal et l'autre flottant. */
	private static function getMarketVatKey(?float $vatRate): string {

		return (string)(float)$vatRate;

	}

	/**
	 * Les articles de ces ventes qui n'ont pas de compte. La requête n'écarte que les articles dont le compte
	 * est sûr : le leur, un produit d'expédition, un profil que la configuration munit d'un compte
	 * particulier, ou le compte particulier du produit qui porte les comptes, sur lequel le pro retombe.
	 * Item::hasAccountNumber() tranche le reste.
	 */
	private static function getItemsWithoutAccount(\structure\Structure $eStructure, array $saleIds): \Collection {

		if($saleIds === []) {
			return new \Collection();
		}

		$profilesWithAccount = \product\Product::getProfilesByAccounting(array_keys(array_filter(
			$eStructure->conf(\account\Configuration::class)['profileAccountNumber'] ?? [],
			fn($accounts) => (bool)($accounts['privateAccountNumber'] ?? NULL)
		)));
		$profilesWithAccount[] = \product\Product::SHIPPING;

		// Ce que lit Item::hasAccountNumber(), et la pièce du document
		return \selling\Item::model()
			->select([
				'structure', 'type', 'deliveredAt', 'accountNumber', 'vatRate',
				'sale' => ['accountingHash', 'invoice' => ['accountingHash']],
				'product' => [
					'profile', 'proAccountNumber', 'privateAccountNumber',
					'variantOf' => ['proAccountNumber', 'privateAccountNumber'],
				],
			])
			->join(\product\Product::model(), 'm1.product = m2.id', 'LEFT')
			->join(new \product\ProductModel(), 'm2.variantOf = m3.id', 'LEFT')
			->where('m1.sale', 'IN', array_unique($saleIds))
			->where('m1.ingredientOf IS NULL')
			->where('m1.accountNumber IS NULL OR m1.accountNumber = ""')
			// Un article sans produit n'a pas de profil, et NOT IN sur NULL écarterait la ligne
			->where('m2.profile IS NULL OR m2.profile NOT IN ('.implode(', ', array_map(fn($profile) => \product\Product::model()->format($profile), $profilesWithAccount)).')')
			->where('IF(m2.variantOf IS NULL, m2.privateAccountNumber, m3.privateAccountNumber) IS NULL OR IF(m2.variantOf IS NULL, m2.privateAccountNumber, m3.privateAccountNumber) = ""')
			->getCollection()
			->find(fn($eItem) => $eItem->hasAccountNumber() === FALSE);

	}

	/**
	 * Parmi des factures électroniques, celles dont une ligne n'a pas de compte, sous la clé de
	 * getReferentKey(), avec pour valeur le fait que leur pièce est déjà écrite. La requête n'écarte que
	 * les lignes qui portent leur compte, Line::hasAccountNumber() tranche le reste.
	 */
	private static function getInvoicingsWithoutAccount(array $invoicingIds): array {

		if($invoicingIds === []) {
			return [];
		}

		$cInvoicing = \invoicing\Invoicing::model()
			->select([
				'id', 'profile', 'accountingHash',
				'invoice' => ['sales'],
				'cLine' => \invoicing\Line::model()
					->select(['id', 'identifier', 'subtype', 'accountNumber', 'netPriceExcludingVat'])
					->where('accountNumber IS NULL OR accountNumber = ""')
					->delegateCollection('invoicing', 'id'),
			])
			->whereId('IN', $invoicingIds)
			->getCollection();

		InvoicingLib::attachItemsToLines($cInvoicing);

		$documents = [];

		foreach($cInvoicing as $eInvoicing) {

			$cLineMissing = $eInvoicing['cLine']->find(fn($eLine) => $eLine->acceptUpdateAccountNumber() and $eLine->hasAccountNumber() === FALSE);

			if($cLineMissing->notEmpty()) {
				$documents[self::getReferentKey($eInvoicing)] = ($eInvoicing['accountingHash'] !== NULL);
			}

		}

		return $documents;

	}

	/**
	 * Le nombre de règlements de chaque mois de la liste, sur un filtre de filterPayments().
	 *
	 * La plage de la liste borne la lecture à l'index [structure, paidAt], et le HAVING garde ensuite les
	 * seuls mois de la liste, dont la plage n'est que l'enveloppe. L'index d'`accountingHash` est écarté
	 * parce que `accountingHash IS NULL` désigne presque toute la table : MySQL le croise sinon avec celui
	 * de `structure`, et lit tout l'historique de la structure au lieu de la plage.
	 *
	 * ⚠️ `index-ignore` nomme l'index d'après son rang dans le .yml, comme `index-force`, et sur `payment`
	 * les noms en base ne suivent plus ce rang après le cinquième : un nom absent fait échouer la requête,
	 * un nom présent mais faux vise un autre index sans rien signaler. D'où écarter `accountingHash`
	 * (rang 5, `payment_index_5` en base) plutôt qu'imposer `[structure, paidAt]` (rang 7,
	 * `payment_index_8` en base).
	 */
	private static function countPaymentsByMonth(\payment\PaymentModel $mPayment, array $dates, string $from, string $to): \Collection {

		return $mPayment
			->option('index-ignore', ['accountingHash'])
			->select(['month' => new \Sql('SUBSTRING(m1.paidAt, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->where('m1.paidAt BETWEEN '.$mPayment->format($from).' AND '.$mPayment->format($to))
			->group(['m1_month'])
			->having('m1_month LIKE "'.join('%" OR m1_month LIKE "', $dates).'%"')
			->getCollection(index: ['month']);

	}

	/**
	 * À l'engagement, un règlement ne s'importe qu'après la pièce de tiers de son document : elle est
	 * déjà écrite, ou s'écrit dans le même lot que lui, celui du mois du règlement, ou ne s'écrira
	 * jamais, le document étant antérieur à tout exercice qui accepte encore une pièce
	 * (FecLib::getAccrualImportStart()). Les autres attendent (ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
	 * et ceux dont le document part dans le lot d'un mois suivant comptent à ce mois
	 * (getAdvancePaymentsByMonth()).
	 * Un document antérieur sans empreinte, daté d'un exercice tenu en trésorerie encore ouvert, fait
	 * attendre la clôture de cet exercice (ImportLib::IGNORED_FINANCIAL_YEAR_OPEN). Les jointures sont celles de filterPayments() : m3 la facture, m4 la vente. La facture
	 * électronique vit dans la base de la structure : ce qu'elle attend se pose par liste
	 * d'identifiants, jamais par jointure.
	 */
	private static function filterAccrualReadyPayments(\structure\Structure $eStructure, string $type, string $from, string $to, array $saleExclusions = []): void {

		$eStructure->expects(['cFinancialYear']);

		$start = FecLib::getAccrualImportStart($eStructure['cFinancialYear']);

		if($start === NULL) {
			return;
		}

		$month = 'SUBSTRING(m1.paidAt, 1, 7)';
		$startFormatted = \payment\Payment::model()->format($start);

		$periods = FecPaymentLib::getAwaitedClosingPeriods($eStructure['cFinancialYear']);
		$notAwaited = fn(string $date) => ($periods === [])
			? ''
			: ' AND NOT ('.implode(' OR ', array_map(fn(array $period) => $date.' BETWEEN '.\payment\Payment::model()->format($period[0]).' AND '.\payment\Payment::model()->format($period[1]), $periods)).')';

		// Un acompte n'attend aucune pièce (FecPaymentLib::isAdvancePayment()) : son document est daté après l'exercice de la
		// période, et aucune livraison ne tombe dans cet exercice
		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($to, $eStructure['cFinancialYear']);
		$advanceEnd = ($eFinancialYear->notEmpty() and $eFinancialYear->isAccrualEnabled() and $eFinancialYear->acceptAdd()) ? $eFinancialYear['endDate'] : NULL;
		$advanceEndFormatted = ($advanceEnd === NULL) ? NULL : \payment\Payment::model()->format($advanceEnd);

		// Un règlement entre dans l'exercice de son mouvement bancaire (FecPaymentLib::getPaymentDate()) : rapproché d'un
		// mouvement daté après l'exercice, il n'en est pas l'acompte. Le mouvement vit dans la base de la structure, le
		// règlement dans la base commune : deux requêtes, bornées aux règlements de la période
		$cashflowIds = ($advanceEnd === NULL) ? [] : new \payment\PaymentModel()
			->select(['cashflow'])
			->whereStructure($eStructure)
			->whereCashflow('!=', NULL)
			->wherePaidAt('BETWEEN', [$from, $to])
			->getColumn('cashflow')
			->getIds();

		$cashflowsLate = ($cashflowIds === []) ? [] : \bank\Cashflow::model()
			->whereId('IN', $cashflowIds)
			->whereDate('>', $advanceEnd)
			->getColumn('id');

		$advanceCashflow = ($cashflowsLate === []) ? '' : ' AND (m1.cashflow IS NULL OR m1.cashflow NOT IN ('.implode(', ', $cashflowsLate).'))';

		// Le document daté d'un exercice qui ne tient pas l'engagement n'est pas un acompte : sa pièce ne le reprendrait pas
		$periodsOutside = [];

		if($advanceEnd !== NULL) {
			foreach($eStructure['cFinancialYear'] as $eFinancialYearOther) {
				if($eFinancialYearOther['startDate'] > $advanceEnd and $eFinancialYearOther->isAccrualEnabled() === FALSE) {
					$periodsOutside[] = [$eFinancialYearOther['startDate'], $eFinancialYearOther['endDate']];
				}
			}
		}

		$advanceOutside = fn(string $date) => implode('', array_map(fn(array $period) => ' AND ('.$date.' < '.\payment\Payment::model()->format($period[0]).' OR '.$date.' > '.\payment\Payment::model()->format($period[1]).')', $periodsOutside));

		// La dernière livraison d'une facture tombe après l'exercice, ou aucune de ses ventes n'est livrée (FecPaymentLib::fillInvoicesDelivery())
		$invoiceDelivery = '('.new \selling\SaleModel()->where('s1.invoice = m3.id')->whereDeliveredAt('>', $advanceEnd)->existsSql().' OR NOT '.new \selling\SaleModel()->where('s1.invoice = m3.id')->whereDeliveredAt('!=', NULL)->existsSql().')';
		$invoiceAdvance = ($advanceEnd === NULL) ? '' : ' OR (m3.accountingHash IS NULL AND m3.profile = "'.\selling\Invoice::FINAL.'" AND m3.date > '.$advanceEndFormatted.$advanceOutside('m3.date').$advanceCashflow.' AND '.$invoiceDelivery.')';
		$saleAdvance = ($advanceEnd === NULL) ? '' : ' OR (m4.accountingHash IS NULL AND m4.profile NOT IN ("'.\selling\Sale::MARKET.'", "'.\selling\Sale::SALE_MARKET.'") AND m4.deliveredAt > '.$advanceEndFormatted.$advanceOutside('m4.deliveredAt').$advanceCashflow.')';

		$invoiceReady = fn() => 'm1.source = "'.\payment\Payment::INVOICE.'" AND (m3.accountingHash IS NOT NULL OR SUBSTRING(m3.date, 1, 7) = '.$month.' OR (m3.date < '.$startFormatted.$notAwaited('m3.date').')'.$invoiceAdvance.')';

		// Une vente d'un mois non échu ne s'écrit pas encore (D6). Un marché n'attend aucune pièce
		// (FecLib::isSpotSale()).
		$saleReady = fn() => 'm1.source = "'.\payment\Payment::SALE.'" AND (m4.profile IN ("'.\selling\Sale::MARKET.'", "'.\selling\Sale::SALE_MARKET.'") OR m4.accountingHash IS NOT NULL OR (SUBSTRING(m4.deliveredAt, 1, 7) = '.$month.' AND m4.deliveredAt < '.\payment\Payment::model()->format(SaleLib::getAccrualImportLimit()).') OR (m4.deliveredAt < '.$startFormatted.$notAwaited('m4.deliveredAt').')'.$saleAdvance.')';

		$invoicingReady = function() use ($eStructure, $from, $to, $saleExclusions, $month, $start, $periods, $advanceEnd, $cashflowsLate) {

			$invoicingsCarried = ($saleExclusions === []) ? self::getCarriedInvoicingIds($eStructure, $from, $to) : $saleExclusions['invoicingsCarried'];
			$idsAdvance = ($advanceEnd === NULL) ? [] : InvoicingLib::getAdvanceIds($invoicingsCarried, $advanceEnd, $eStructure['cFinancialYear']);
			$idsByMonth = InvoicingLib::getNotImportedIdsByMonth(array_values(array_diff($invoicingsCarried, $idsAdvance)), $start);
			$idsAwaiting = InvoicingLib::getAwaitingClosingIds(array_values(array_diff($invoicingsCarried, $idsAdvance)), $periods);

			// Rapproché d'un mouvement daté après l'exercice, le règlement d'une facture électronique à venir n'en est pas
			// l'acompte et attend sa pièce, comme celui d'une facture
			$source = 'm1.source = "'.\payment\Payment::INVOICING.'"';

			if($idsAdvance !== [] and $cashflowsLate !== []) {
				$source .= ' AND NOT (m1.invoicing IN ('.implode(', ', $idsAdvance).') AND m1.cashflow IN ('.implode(', ', $cashflowsLate).'))';
			}

			if($idsByMonth === [] and $idsAwaiting === []) {
				return $source;
			}

			$conditions = ['m1.invoicing NOT IN ('.implode(', ', array_merge($idsAwaiting, ...array_values($idsByMonth))).')'];

			foreach($idsByMonth as $invoicingMonth => $ids) {
				$conditions[] = '('.$month.' = "'.$invoicingMonth.'" AND m1.invoicing IN ('.implode(', ', $ids).'))';
			}

			return $source.' AND ('.implode(' OR ', $conditions).')';

		};

		\payment\Payment::model()->where(match($type) {
			'invoice' => '('.$invoiceReady().') OR ('.$invoicingReady().')',
			'invoicing' => $invoicingReady(),
			'sale' => $saleReady(),
		});

	}

	/**
	 * @param $saleExclusions Les lectures de getSaleExclusions() sur la même période, si l'appelant les a déjà faites
	 */
	public static function countImportedPayments(\structure\Structure $eStructure, array $dates, string $type, ?string $direction, array $saleExclusions = []): \Collection {

		$from = first($dates).'-01';
		$to = self::getLastDate($dates);

		return self::countPaymentsByMonth(self::filterPayments($eStructure, $type, TRUE, $direction, $from, $to, $saleExclusions), $dates, $from, $to);

	}

	private static function getOpenedAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->empty()) {
			return [];
		}

		$opened = [];

		foreach(\account\AccountLib::deferred($eStructure, $eFinancialYear) as $eAccount) {

			if($eAccount['status'] === \account\Account::ACTIVE) {
				$opened[$eAccount['class']] = TRUE;
			}

		}

		return $opened;

	}

	/**
	 * @param $withSettled inclut les lignes qui portent déjà un compte. L'écran des achats en a besoin :
	 * il masque les réglées par un filtre que l'utilisateur allume, plutôt que de les retirer de sa
	 * liste — un tableau qui escamote ce qu'il va écrire ne se relit pas avant l'import. Le défaut est
	 * FALSE parce que les quatre autres appelants comptent ce qui reste à faire.
	 */
	public static function getMissingAccounts(\structure\Structure $eStructure, string $type, string $from, string $to, ?string $direction, bool $withSettled = FALSE): \Collection {

		$eStructure->expects(['cFinancialYear', 'eFinancialYear']);

		// Le stade du règlement, qui décide de la branche : chargé pour tout le monde plutôt que lu
		// sous une garde, une propriété absente de la sélection étant une sélection à corriger.
		$properties = ['source'];

		// `invoice` porte les deux stades depuis la fusion, donc il lui faut les deux sélections :
		// c'est la source du règlement qui décidera, règlement par règlement, laquelle sert.
		if($type === 'invoicing' or $type === 'invoice' or $type === 'wallet') {

			$properties['invoicing'] = self::selectReferentInvoicing();

		}

		if($type === 'invoice' or $type === 'wallet') {

			$properties['invoice'] = self::selectReferentInvoice();

		}

		if($type === 'sale' or $type === 'wallet') {

			$properties['sale'] = self::selectReferentSale();

		}

		$cPayment = self::filterPayments($eStructure, $type, FALSE, $direction, $from, $to)
			->select($properties)
			->where('m1.paidAt BETWEEN '.\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to))
			->getCollection();

		// À l'engagement, le mois écrit ses documents avant leurs règlements, et leurs articles demandent
		// les mêmes comptes : chaque document entre dans la boucle sous la forme du règlement qui le
		// porterait, elle ne lit d'un règlement que sa source et son document.
		if($eStructure['eFinancialYear']->isAccrualEnabled()) {
			$cPayment->mergeCollection(self::getDocumentsAsPayments($eStructure, $type, $from, $to, $direction));
		}

		if($cPayment->empty()) {
			return new \Collection();
		}

		// Pré-chargement batch des items des lignes d'invoicing (évite le N+1 dans getAccountNumber) + injection du parent
		if($type === 'invoicing' or $type === 'invoice' or $type === 'wallet') {
			$cInvoicingLine = new \Collection();
			foreach($cPayment as $ePayment) {
				if($ePayment['invoicing']->notEmpty()) {
					$cInvoicingLine[] = $ePayment['invoicing'];
				}
			}
			InvoicingLib::attachItemsToLines($cInvoicingLine);
		}

		$cItemMissing = new \Collection();

		// Les factures et les couples de chaque rang, dédoublonnés par identifiant, en attendant
		// d'être posés. `$couplesByKey` porte les deux natures, d'où sa clé préfixée.
		$cInvoicingByKey = [];
		$cInvoiceByKey = [];
		$cSaleByKey = [];
		$couplesByKey = [];

		foreach($cPayment as $ePayment) {

			// ⚠️ Le stade se lit dans `payment.source`, jamais dans l'ordre des éléments non vides :
			// 15 des 17 règlements électroniques portent aussi la facture OTF dont ils viennent, et
			// une branche « invoice d'abord » les enverrait tous vers les articles vendus, laissant
			// leurs lignes sans rang pendant que la génération FEC continue de les produire.
			// `payment.source` est un enum à valeur unique posé d'après la classe de l'objet.
			$isInvoicingPayment = ($ePayment['source'] === \payment\Payment::INVOICING);

			if(($type === 'invoice' and $isInvoicingPayment === FALSE) or ($type === 'wallet' and $ePayment['invoice']->notEmpty())) {

				foreach($ePayment['invoice']['cSale'] as $eSale) {
					foreach($eSale['cItem'] as $eItem) {

						if($eItem->hasAccountNumber()) {
							continue;
						}

						$eItem['isPurchase'] = FALSE;

						// ⚠️ Les couples s'accumulent, ils ne s'écrasent pas. `offsetSet($name, …)` sous
						// une clé de libellé ne garde qu'un article par nom ; la route par libellé
						// rattrapait les autres en les re-résolvant côté serveur
						// (`selling/page/item.p.php:204`), la route par identifiants ne les rattrape
						// plus. Sans cette accumulation, un rang n'écrirait qu'une partie de ce qu'il
						// montre — 62 % des rangs de la population mesurée.
						$key = self::getRowKey($eItem, $eItem['name']);

						$couplesByKey[$key] ??= [];
						$couplesByKey[$key][self::getCoupleKey($eItem)] = $eItem;

						$cInvoiceByKey[$key] ??= [];
						$cInvoiceByKey[$key][self::getReferentKey($ePayment['invoice'])] = $ePayment['invoice'];

						$cInvoicingByKey[$key] ??= [];
						$cSaleByKey[$key] ??= [];

						$cItemMissing->offsetSet($key, $eItem);

					}
				}

			} else if($type === 'sale' or ($type === 'wallet' and $ePayment['sale']->notEmpty())) {

				foreach($ePayment['sale']['cItem'] as $eItem) {
					if($eItem->hasAccountNumber() === FALSE) {
						$eItem['isPurchase'] = FALSE;
						$key = self::getRowKey($eItem, $eItem['name']);

						$cSaleByKey[$key] ??= [];
						$cSaleByKey[$key][self::getReferentKey($ePayment['sale'])] = $ePayment['sale'];

						$cInvoiceByKey[$key] ??= [];
						$cInvoicingByKey[$key] ??= [];

						$cItemMissing->offsetSet($key, $eItem);
					}
				}

			} else if($type === 'invoicing' or ($type === 'invoice' and $isInvoicingPayment) or ($type === 'wallet' and $ePayment['invoicing']->notEmpty())) {

				// isBuyer() et non direction : c'est le rôle commercial qui commande, et une facture
				// autofacturée l'inverse — reçue, elle est une vente ; émise, un achat. La règle vit
				// dans Invoicing::isSeller() et dans InvoicingLib::applyDirection() pour sa forme SQL ;
				// elle n'est pas réécrite ici.
				//
				// ⚠️ Cas latent : le parc ne porte aujourd'hui aucune facture autofacturée, les 466 bases
				// n'ont que des types 380. Cette branche est juste par lecture du modèle, jamais éprouvée
				// sur une facture réelle.
				$isPurchase = $ePayment['invoicing']->isBuyer();

				$eThirdPartyCounterpart = \invoicing\InvoicingUi::getThirdPartyCounterpart($ePayment['invoicing']);

				// Le SIREN identifie le tiers d'un rang, et une clé sans lui confond deux tiers : le
				// dictionnaire des articles écarte pour cette raison une ligne sans SIREN
				// (`company\DictionaryItemLib::prepareByInvoicing()`).
				// Ici le rang doit rester affiché, donc le tiers prend le relais plutôt que la ligne d'être
				// écartée. Le préfixe empêche un identifiant de tiers de valoir un SIREN.
				//
				// Il n'y a pas de troisième repli de même nature : le SIREN identifie, l'identifiant
				// identifie, un tiers absent n'a aucune identité de contrepartie. Ses rangs se
				// rejoignent donc, et la colonne client vide est le bon symptôme — un repli par facture
				// rendrait l'écran plausible sans qu'on sache mieux qui est le client.
				$sirenCounterpart = \company\DictionaryItemLib::getSiren((string)($eThirdPartyCounterpart['siren'] ?? ''));
				$keyCounterpart = $sirenCounterpart ?: 'thirdParty-'.($eThirdPartyCounterpart->notEmpty() ? $eThirdPartyCounterpart['id'] : 'absent');

				foreach($ePayment['invoicing']['cLine'] as $eLine) {

					if($eLine->acceptUpdateAccountNumber() === FALSE) {
						continue;
					}

					if($withSettled === FALSE and $eLine->hasAccountNumber()) {
						continue;
					}

					$eLine['isPurchase'] = $isPurchase;

					$eLine['eItem'] = $eLine->getItem();

					$key = self::getRowKey($eLine, $isPurchase
						? $keyCounterpart.'|'.\company\DictionaryItemLib::getItemKey($eLine['name'])
						: $keyCounterpart.'|'.$eLine['name'].'|'.self::getSaleAccountTarget($eLine));

					$cInvoicingByKey[$key] ??= [];
					$cInvoicingByKey[$key][self::getReferentKey($ePayment['invoicing'])] = $ePayment['invoicing'];

					$couplesByKey[$key] ??= [];
					$couplesByKey[$key][self::getCoupleKey($eLine)] = $eLine;

					$cInvoiceByKey[$key] ??= [];
					$cSaleByKey[$key] ??= [];

					$cItemMissing->offsetSet($key, $eLine);

				}

			}

		}

		// La proposition par nature, réservée à sa bêta, se calcule avant que les rangs se forment : c'est
		// elle qui dit si un article tient dans un seul rang. Les factures émises n'en reçoivent pas,
		// NatureLib::getProposals() ne retenant que les achats.
		$isNature = (
			($type === 'invoicing' or $type === 'invoice')
			and \company\CompanySetting::isNatureActive($eStructure)
		);

		$proposals = NULL;

		if($isNature) {

			$cInvoicing = new \Collection();

			foreach($cInvoicingByKey as $invoicings) {
				foreach($invoicings as $eInvoicing) {
					$cInvoicing[$eInvoicing['id']] = $eInvoicing;
				}
			}

			$proposals = self::getNatureProposals($eStructure, $cInvoicing);

		}

		if($type === 'invoicing' or $type === 'invoice') {

			$cItemMissingRow = new \Collection();

			foreach($cItemMissing as $key => $eLine) {

				$cLineKey = $couplesByKey[$key];

				// Le dédoublement est commandé par withSettled et non par le sens : sans lui, toute ligne
				// de la liste a un compte vide, donc le couple ne peut pas être mixte et le test rendrait
				// toujours FALSE. C'est la présence des lignes réglées qui rend un rang indivisible, quel
				// que soit l'écran qui la demande.
				//
				// Sous les natures, un compte qui dépend du montant de la ligne (le seuil, le groupe) le rend
				// indivisible aussi : il vaut pour une ligne, et le geste posé sur le rang l'écrirait sur toutes.
				if(
					($withSettled and self::isCoupleMixed($cLineKey)) or
					($proposals !== NULL and self::isCoupleSplit($cLineKey, $proposals))
				) {

					// ⚠️ Un couple dont une partie des lignes porte déjà un compte ne tient pas dans un rang :
					// le rang prendrait l'état d'une seule d'entre elles, et le geste posé dessus écrirait sur
					// toutes les autres. Il se dédouble, une ligne par rang, chacune ne portant qu'elle-même —
					// c'est ce qui rend la portée du geste égale à ce que le rang montre.
					foreach($cLineKey as $coupleKey => $eLineRow) {

						// La clé porte l'espèce partout où ces listes sont lues : indexée ici par
						// l'identifiant nu, la facture ne se retrouvait pas et le rang recevait un
						// référent NULL.
						$referentKey = self::getReferentKey($eLineRow['invoicing']);

						self::applyMissingAccountRow(
							$eLineRow,
							[$referentKey => $cInvoicingByKey[$key][$referentKey]],
							$cInvoiceByKey[$key],
							[$coupleKey => $eLineRow]
						);

						if($proposals !== NULL) {
							self::applyNatureProposal($eLineRow, $proposals);
						}

						$cItemMissingRow->offsetSet($key.'|'.$coupleKey, $eLineRow);

					}

					continue;

				}

				self::applyMissingAccountRow($eLine, $cInvoicingByKey[$key], $cInvoiceByKey[$key], $cLineKey);

				if($proposals !== NULL) {
					self::applyNatureProposal($eLine, $proposals);
				}

				$cItemMissingRow->offsetSet($key, $eLine);

			}

			$cItemMissing = $cItemMissingRow;

			// L'ordre d'affichage est une propriété de la liste, pas de son rendu : tiers, puis facture,
			// puis article — c'est ce qui permet à l'écran de grouper par un filet plutôt que par un
			// intertitre. Collection::sort() repose sur uasort et préserve les clés, donc les couples.
			//
			// ⚠️ La présence d'un tiers vient en premier, avant son nom : un rang de facture classique
			// n'en a pas, et les regrouper sur un nom vide les mêlerait à un tiers réel sans libellé.
			// FALSE trie avant TRUE, donc ces rangs forment un bloc contigu en tête, ce dont
			// groupConsecutive() a besoin pour n'en faire qu'un seul groupe.
			$cItemMissing->sort(fn($eItemFirst, $eItemSecond) => [
				$eItemFirst['eThirdParty']->notEmpty(), $eItemFirst['eThirdParty']->getInvoiceName(), $eItemFirst['cInvoicing']->first()['date'] ?? '', $eItemFirst['name'],
			] <=> [
				$eItemSecond['eThirdParty']->notEmpty(), $eItemSecond['eThirdParty']->getInvoiceName(), $eItemSecond['cInvoicing']->first()['date'] ?? '', $eItemSecond['name'],
			]);

		}

		if($type === 'sale' or $type === 'wallet') {

			foreach($cItemMissing as $key => $eRow) {
				self::applyReferents($eRow, $cSaleByKey[$key] + $cInvoiceByKey[$key]);
			}

		}

		return $cItemMissing;

	}

	public static function getPayments(\structure\Structure $eStructure, string $type, string $from, string $to, ?string $direction): \Collection {

		return self::selectPayments($eStructure, $type, $from, $to, $direction);

	}

	/**
	 * Les règlements que l'import d'un mois écrit : ceux du mois, précédés à l'engagement des règlements
	 * antérieurs de ses documents, qui attendaient leur pièce de tiers (ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED).
	 */
	public static function getMonthPayments(\structure\Structure $eStructure, string $type, \Collection $cDocument, string $from, string $to, ?string $direction): \Collection {

		return self::getAdvancePayments($eStructure, $type, $cDocument, $from, $direction)
			->mergeCollection(self::getPayments($eStructure, $type, $from, $to, $direction));

	}

	/** Bornés à l'exercice comme les documents : un règlement d'un exercice antérieur ne s'écrit pas dans celui-ci */
	private static function getAdvancePayments(\structure\Structure $eStructure, string $type, \Collection $cDocument, string $from, ?string $direction): \Collection {

		$eStructure->expects(['eFinancialYear']);

		$to = date('Y-m-d', strtotime($from.' - 1 DAY'));
		$condition = self::getDocumentPaymentCondition($cDocument);

		if($condition === NULL or $to < $eStructure['eFinancialYear']['startDate']) {
			return new \Collection();
		}

		return self::selectPayments($eStructure, $type, $eStructure['eFinancialYear']['startDate'], $to, $direction, $condition);

	}

	/**
	 * À l'engagement, par mois de document, les règlements que l'import de ce mois reprend avec leur document
	 * (getAdvancePayments()) : la synthèse les compte là, et non au mois de leur règlement, où ils attendent.
	 * Les documents sont ceux que les lots des mois de l'exercice écrivent (getAccrualDocuments()), et chaque
	 * règlement se lit par la même condition que l'écran, puis se garde s'il précède le mois de son document.
	 *
	 * @return array<string, list<\payment\Payment>>
	 */
	private static function getAdvancePaymentsByMonth(\structure\Structure $eStructure, string $from, string $to, string $type, string $direction, \Collection $cDocument, array $saleExclusions = []): array {

		$condition = self::getDocumentPaymentCondition($cDocument);

		if($condition === NULL) {
			return [];
		}

		$cPayment = self::filterNotImportedPayments($eStructure, $from, $to, $type, $direction, FALSE, $saleExclusions)
			->option('index-ignore', ['accountingHash'])
			->select(['source', 'sale', 'invoice', 'invoicing', 'paidAt'])
			->where('m1.paidAt', 'BETWEEN', [$from, $to])
			->where($condition)
			->getCollection();

		$documentMonths = [];

		foreach($cDocument as $eDocument) {
			$documentMonths[self::getReferentKey($eDocument)] = substr(FecLib::getDocumentDate($eDocument), 0, 7);
		}

		$months = [];

		foreach($cPayment as $ePayment) {

			$month = $documentMonths[self::getReferentKey(self::getPaymentDocument($ePayment))];

			if($ePayment['paidAt'] < $month.'-01') {
				$months[$month][] = $ePayment;
			}

		}

		return $months;

	}

	/** Les règlements des documents donnés, chacun par la référence de sa source, NULL sans document */
	private static function getDocumentPaymentCondition(\Collection $cDocument): ?string {

		$conditions = [];

		foreach([
			[\selling\Invoice::class, \payment\Payment::INVOICE, 'invoice'],
			[\invoicing\Invoicing::class, \payment\Payment::INVOICING, 'invoicing'],
			[\selling\Sale::class, \payment\Payment::SALE, 'sale'],
		] as [$class, $source, $property]) {

			$ids = $cDocument->find(fn($eDocument) => $eDocument::class === $class)->getIds();

			if($ids !== []) {
				$conditions[] = '(m1.source = "'.$source.'" AND m1.'.$property.' IN ('.implode(', ', $ids).'))';
			}

		}

		return ($conditions === []) ? NULL : implode(' OR ', $conditions);

	}

	public static function getPaymentSelection(): array {

		$properties = \payment\Payment::getSelection() + ['cashflow' => \bank\Cashflow::getSelection(),
			'methodWallet' => \payment\Wallet::getSelection() + ['customer' => ['name', 'type', 'destination']],
			'reconciliation' => \bank\Reconciliation::model()
				->select(\bank\Reconciliation::getSelection())
				->delegateElement('payment')
		];

		$properties['invoice'] = \selling\InvoiceElement::getSelection() + [
			'customer' => ['legalName', 'name', 'type', 'destination', 'thirdParty'],
			'cSale' => \selling\Sale::model()
				->select([
					'id', 'shipping', 'shippingVatRate', 'structure',
					'cItem' => self::selectSaleItems()
				])
				->delegateCollection('invoice'),
			'cPayment' => new \payment\PaymentModel()
				->select(\payment\Payment::getSelection())
				->delegateCollection('invoice', 'id')
		];
		$properties['invoicing'] = \invoicing\Invoicing::getSelection();
		$properties['sale'] = \selling\SaleElement::getSelection() + [
			// Les colonnes de la nature comptable : le règlement d'une vente en autoconsommation crédite sa contrepartie
			'customer' => ['legalName', 'name', 'type', 'destination', 'document', 'thirdParty', 'accountingNature', 'accountingIgnoredAt', 'accountingAccountNumber'],
			'marketParent' => ['customer' => ['name', 'type', 'destination', 'document', 'thirdParty']],
			'cItem' => self::selectSaleItems(),
			'cPayment' => new \payment\PaymentModel()
				->select(\payment\Payment::getSelection())
				->delegateCollection('sale', 'id')
		];

		return $properties;

	}

	private static function selectPayments(\structure\Structure $eStructure, string $type, string $from, string $to, ?string $direction, ?string $documentCondition = NULL): \Collection {

		$eStructure->expects(['cFinancialYear', 'eFinancialYear']);

		$cAccount = \account\AccountLib::deferred($eStructure, $eStructure['eFinancialYear']);

		$properties = self::getPaymentSelection();

		$cPayment = self::filterPayments($eStructure, $type, FALSE, $direction, $from, $to)
			->select($properties)
			->where('m1.paidAt BETWEEN '.\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to))
			->where($documentCondition, if: $documentCondition !== NULL)
			->sort(['m1_paidAt' => SORT_ASC])
			->getCollection();

		if($cPayment->empty()) {
			return new \Collection();
		}

		$fecPaymentLib = new FecPaymentLib($cAccount, $cPayment);

		[$fec, ] = $fecPaymentLib->generate();
		$missingByPayment = $fecPaymentLib->getMissingByPayment();

		$isAccrual = $eStructure['eFinancialYear']->isAccrualEnabled();

		// Rattacher les opérations
		foreach($cPayment as $ePayment) {

			$ePayment['operations'] = self::filterOperations($fec, $ePayment);
			$ePayment['missing'] = [
				'reasons' => array_key_exists($ePayment['id'], $missingByPayment) ? [$missingByPayment[$ePayment['id']]] : [],
				'cItem' => new \Collection(),
			];
			$ePayment['accountingGap'] = $ePayment->getAccountingGap();
			// L'écran dit qu'un acompte entre au 4191 ou au 409, et jusqu'à quand une livraison en ferait un produit ou une charge
			$ePayment['advanceEndDate'] = FecPaymentLib::isAdvancePayment($ePayment, $eStructure['cFinancialYear'])
				? \financialYear\FinancialYearLib::getFinancialYearForDate(FecPaymentLib::getPaymentDate($ePayment), $eStructure['cFinancialYear'])['endDate']
				: NULL;
			$ePayment['advanceDocumentDate'] = ($ePayment['advanceEndDate'] === NULL) ? NULL : FecLib::getDocumentDate($ePayment->getElement());
			// Sans écart à écrire, le tiers porte ce qui reste dû, et l'écran le dit (D9) ; un acompte ne doit rien à un tiers
			$ePayment['remaining'] = ($isAccrual and $ePayment['accountingGap'] === 0.0 and $ePayment['advanceEndDate'] === NULL) ? $ePayment->getAccountingRemaining() : 0.0;
			// Partiel quand le document attend encore, tous ses règlements comptés : une vente payée moitié en
			// espèces, moitié par carte, est soldée, même si chacun de ses règlements n'en porte qu'une part
			$ePayment['partial'] = ($ePayment->getAccountingRemaining() > 0.0);

		}

		return $cPayment;

	}

	/**
	 * @param $direction Le rôle commercial de l'écran : OUT pour les ventes, IN pour les achats, NULL
	 *                  pour les deux.
	 *
	 * ⚠️ `$direction` n'a pas de valeur par défaut, et c'est la leçon d'un trou : c'est la donnée la
	 * plus structurante de la méthode, et un défaut la rendait invisible à ses appelants — l'import
	 * des achats a hérité du sens des ventes sans que rien ne le signale. NULL dit explicitement
	 * « les deux sens », ce dont le bandeau bancaire a besoin.
	 * @param $from, $to La période que l'appelant posera ensuite sur `paidAt` : elle borne ici la lecture
	 *                   des factures électroniques, sans elle c'est tout l'historique qui est lu.
	 * @param $saleExclusions Les lectures de getSaleExclusions() sur la même période, qui écartent les factures
	 *                    électroniques des ventes : elles ne se passent qu'avec `$direction` à OUT.
	 */
	private static function filterPayments(\structure\Structure $eStructure, string $type, bool $imported, ?string $direction, ?string $from = NULL, ?string $to = NULL, array $saleExclusions = []): \payment\PaymentModel {

		switch($type) {

			// Tout paiement rapproché d'un mouvement bancaire, quelle que soit sa source : le
			// default laisse invoicing de côté, et le bandeau de l'écran banque (lot fil) doit
			// les voir tous.
			case 'cashflow':
				\payment\Payment::model()
					->where('m1.cashflow IS NOT NULL');
				break;

			case 'wallet':
				\payment\Payment::model()
					->where('m1.methodWallet', '!=', NULL)
					->where('m5.source', 'IN', [\payment\Wallet::OUT_SALE, \payment\Wallet::OUT_INVOICE])
				;
				break;

			// Facture de vente, électronique ou non : les deux stades d'une même facture sont une
			// seule source à l'écran des ventes. `invoicing` garde son sens de stade électronique,
			// que l'écran des achats passe avec direction = IN.
			//
			// ⚠️ La clause de source ne se retire jamais : `payment.source` porte aussi WALLET, que
			// le match de ImportLib::importPayment() ne connaît pas — il lèverait une
			// UnhandledMatchError au milieu d'une transaction ouverte.
			case 'invoice':
				\payment\Payment::model()
					->where('m1.cashflow IS NOT NULL')
					->where('m1.source', 'IN', [\payment\Payment::INVOICE, \payment\Payment::INVOICING]);
				break;

			case 'invoicing':
				\payment\Payment::model()
					->where('m1.cashflow IS NOT NULL')
					->where('m1.source = "'.\payment\Payment::INVOICING.'"');
				break;

			case 'sale':
				if($saleExclusions !== []) {
					$places = $saleExclusions['split']['groups'];
				} else if($from !== NULL and $to !== NULL) {
					$places = \payment\PaymentMarketLib::getSplit($eStructure, $from, $to)['groups'];
				} else {
					$places = [];
				}
				\payment\Payment::model()
					->where('m1.cashflow IS NOT NULL')
					->where('m1.source = "'.\payment\Payment::SALE.'"')
					->where('m1.id', 'NOT IN', $places, if: $places !== []);
				break;

			default:
				\payment\Payment::model()
					->where('m1.cashflow IS NOT NULL')
					->or(
						fn() => $this->where('m1.source', 'IN', [\payment\Payment::INVOICE, \payment\Payment::SALE]),
						fn() => $this
							->where('m1.methodWallet', '!=', NULL)
							->where('m5.source', 'IN', [\payment\Wallet::OUT_SALE, \payment\Wallet::OUT_INVOICE]),
					);
				break;
		}

		// Chaque écran ne montre que son rôle. La borne vit ici et non dans la page parce que
		// ImportLib::do() emprunte le même filtre : posée plus haut, elle laisserait importer ce que
		// l'écran n'affiche plus.
		//
		// ⚠️ Le « pas de facture électronique » ne va qu'aux ventes, et il y est portant : c'est
		// l'immense majorité de leurs lignes. Côté achats il n'a pas lieu d'être — un paiement sans
		// facture reçue n'est pas un achat identifiable, et la même clause y ferait entrer tout le
		// reste. Deux écrans, deux réponses au même NULL.
		//
		// La facture électronique vit dans la base de la structure et le règlement dans la base
		// commune : elle s'écarte par liste d'identifiants, jamais par jointure.
		$invoicingsExcluded = ($saleExclusions === []) ? InvoicingLib::getExcludedIds(self::getCarriedInvoicingIds($eStructure, $from, $to), $direction, TRUE) : $saleExclusions['invoicingsExcluded'];

		if($direction === \invoicing\Invoicing::IN) {

			\payment\Payment::model()
				->where('m1.invoicing IS NOT NULL')
				->where('m1.invoicing', 'NOT IN', $invoicingsExcluded, if: $invoicingsExcluded !== []);

		} else {

			\payment\Payment::model()
				->or(
					fn() => $this->where('m1.invoicing IS NULL'),
					fn() => $this->where('m1.invoicing', 'NOT IN', $invoicingsExcluded),
					if: $invoicingsExcluded !== [],
				);

		}

		return \payment\Payment::model()
			->join(\selling\Customer::model(), 'm1.customer = m2.id', 'LEFT')
			->join(\selling\Invoice::model(), 'm1.invoice = m3.id', 'LEFT')
			->join(\selling\Sale::model(), 'm1.sale = m4.id', 'LEFT')
			->join(\payment\Wallet::model(), 'm1.methodWallet = m5.id', 'LEFT')
			->join(\payment\Wallet::model(), 'm1.wallet = m6.id', 'LEFT')
			->where('m3.id IS NOT NULL OR m4.invoice IS NULL') // Soit c'est une facture, soit c'est une vente non rattachée à une facture
			->where('m1.structure = '.$eStructure['id'])
			->where('m3.id IS NULL OR m3.status IN ("'.join('", "', [\selling\Invoice::CONFIRMED, \selling\Invoice::GENERATED]).'")')
			->where('m4.id IS NULL OR m4.preparationStatus IN ("'.join('", "', [\selling\Sale::CONFIRMED, \selling\Sale::SELLING, \selling\Sale::PREPARED, \selling\Sale::DELIVERED]).'")')
			->where('m1.status = '.\payment\Payment::model()->format(\payment\Payment::PAID))
			->where('m1.cash IS NULL')
			->where('m1.accountingHash IS NOT NULL', if: $imported)
			->where('m1.accountingHash IS NULL', if: $imported === FALSE)
		;

	}

	/**
	 * Un import a-t-il déjà eu lieu ? Le marqueur est celui de la synthèse elle-même : un paiement
	 * rapproché d'un mouvement ET importé (accountingHash posé), sans borne de date. Une
	 * affectation faite à la main écrit une liaison mais pas de hash, elle ne compte pas.
	 * Deux exists() bornés plutôt que getImportSummary() (14 requêtes) : le bandeau de l'écran
	 * banque interroge toute structure qui n'a jamais importé, le cas majoritaire.
	 */
	public static function hasImportedPayments(\structure\Structure $eStructure): bool {

		return self::filterPayments($eStructure, 'cashflow', imported: TRUE, direction: NULL)->exists();

	}

	/**
	 * Les documents d'un exercice à l'engagement qui attendent encore leur pièce de tiers, comptés comme
	 * la synthèse de l'import les compte (getImportSummary()). Clos sans elle, un document perd sa
	 * créance ou sa dette (FecLib::acceptAccrualImport()), et son règlement porterait le produit ou la
	 * charge dans l'exercice suivant : la clôture avertit tant qu'il en reste, sans refuser, un document
	 * déjà saisi à la main ne devant pas s'importer (point accrualImport de
	 * financialYear\ClosingLib::getChecks()).
	 */
	public static function countAccrualDocumentsToImport(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): int {

		$dates = PreaccountingLib::extractMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']);

		return (
			(int)InvoiceLib::countForAccrualImport($eStructure, $dates, imported: FALSE)->sum('count')
			+ (int)SaleLib::countForAccrualImport($eStructure, $dates, imported: FALSE)->sum('count')
			+ array_sum(InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::OUT, imported: FALSE))
			+ array_sum(InvoicingLib::countForAccrualImport($eStructure, $dates, \invoicing\Invoicing::IN, imported: FALSE))
		);

	}

	/**
	 * Les débits de la cagnotte d'un exercice qui portent la part d'un abonnement (`FecPaymentLib::isPassWalletShare()`)
	 * et que l'import n'a pas encore écrits. Hors du livre des recettes, la clôture constate au 4181 la part livrée
	 * qu'aucun débit importé ne porte (`\financialYear\ClosingAccrualLib::getPassDebited()`), et l'ouverture suivante
	 * l'extourne : un débit laissé hors de l'exercice clos n'y entre plus (`ImportLib::importPayment()`), et sa part ne
	 * reviendrait jamais en produit. La clôture le compte comme un document à importer (point accrualImport de
	 * `\financialYear\ClosingLib::getChecks()`).
	 */
	public static function countPassWalletDebitsToImport(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): int {

		return self::filterPayments($eStructure, 'wallet', imported: FALSE, direction: NULL, from: $eFinancialYear['startDate'], to: $eFinancialYear['endDate'])
			->where('m1.paidAt BETWEEN "'.$eFinancialYear['startDate'].'" AND "'.$eFinancialYear['endDate'].' 23:59:59"')
			->where('m1.source = '.\payment\Payment::model()->format(\payment\Payment::SALE))
			->where(SaleLib::getPassWalletSql('m4.pass'))
			->count();

	}

	/** Des paiements rapprochés restent à importer sur cet exercice. */
	public static function hasImportablePayments(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): bool {

		return self::filterPayments($eStructure, 'cashflow', imported: FALSE, direction: NULL, from: $eFinancialYear['startDate'], to: $eFinancialYear['endDate'])
			->where('m1.paidAt BETWEEN "'.$eFinancialYear['startDate'].'" AND "'.$eFinancialYear['endDate'].' 23:59:59"')
			->exists();

	}

	private static function filterOperations(array $extraction, \payment\Payment|\payment\Wallet|\cash\Cash $eElement) {

		$operations = array_filter($extraction, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $eElement['id']);

		return FecLib::sortOperations($operations);

	}

	public static function selectSaleItems(): \selling\ItemModel {

		return new \selling\ItemModel()
			->select(self::itemPropertiesSelect())
			->whereIngredientOf(NULL)
			->delegateCollection('sale');

	}

	/**
	 * Les trois sélections des objets que la colonne « Vu dans » nomme.
	 *
	 * Elles sont nommées plutôt qu'écrites sur place parce qu'elles portent une contrainte que rien
	 * ne rappelle au lecteur de getMissingAccounts() : le rendu appelle assertRead() sur chacun de
	 * ces objets, donc toute propriété attendue par son canRead()/acceptRead() doit y figurer, y
	 * compris au second niveau. Une omission ne se voit pas à la lecture, elle rend un 500.
	 * ReferentColumnTest construit ses objets à partir de ces méthodes, et casse quand l'une
	 * d'elles cesse de couvrir ce que le rendu déréférence.
	 */
	/**
	 * Les documents qu'un import à l'engagement écrit sur la période, portés chacun par un règlement
	 * construit pour l'occasion, avec les sélections que les rangs des comptes manquants lisent.
	 * Bornés à l'exercice comme dans ImportLib::do().
	 */
	private static function getDocumentsAsPayments(\structure\Structure $eStructure, string $type, string $from, string $to, ?string $direction): \Collection {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$from = max($from, $eFinancialYear['startDate']);
		$to = min($to, $eFinancialYear['endDate']);

		$cPayment = new \Collection();

		// Le document à gauche : `+` garde la clé de gauche, et le délégué vide ne doit pas l'emporter
		$build = fn(string $source, array $properties) => $cPayment[] = new \payment\Payment($properties + [
			'source' => $source,
			'invoice' => new \selling\Invoice(),
			'invoicing' => new \invoicing\Invoicing(),
			'sale' => new \selling\Sale(),
		]);

		if($type === 'invoice') {

			foreach(InvoiceLib::getForAccrualImport($eStructure, $from, $to, self::selectReferentInvoice()) as $eInvoice) {
				$build(\payment\Payment::INVOICE, ['invoice' => $eInvoice]);
			}

		}

		if($type === 'invoice' or $type === 'invoicing') {

			// La sélection référente sert sous un règlement, où la clé étrangère porte l'identifiant ;
			// en tête de requête, sa collection de lignes le demande
			foreach(InvoicingLib::getForAccrualImport($eStructure, $from, $to, $direction, ['id', ...self::selectReferentInvoicing()]) as $eInvoicing) {
				$build(\payment\Payment::INVOICING, ['invoicing' => $eInvoicing]);
			}

		}

		if($type === 'sale') {

			foreach(SaleLib::getForAccrualImport($eStructure, $from, $to, self::selectReferentSale()) as $eSale) {
				$build(\payment\Payment::SALE, ['sale' => $eSale]);
			}

		}

		return $cPayment;

	}

	public static function selectReferentInvoicing(): array {

		return [
			// invoice.sales + profile requis par invoicing\Line::getAccountNumber() pour re-lier la ligne à son selling\Item
			'profile',
			'invoice' => ['id', 'sales'],
			// Cette liste porte les deux rôles. Seuls les achats reçoivent une proposition de compte
			// d'achat ; sur une vente, le vendeur est la structure elle-même. Le rôle ne se lit pas
			// dans direction seule : une facture autofacturée inverse les rôles (BT-3).
			'direction', 'type',
			// Le SIREN du vendeur est la moitié de la clé d'un article, celle du dictionnaire des natures
			'seller' => ['id', 'siren', 'name', 'legalName'],
			// L'acheteur pour l'autre rôle : c'est lui que le rang d'une vente nomme
			'buyer' => ['id', 'siren', 'name', 'legalName'],
			// La liste des factures d'un couple les nomme, les ordonne et décide si elle peut y mener :
			// trois colonnes de plus sur un élément déjà sélectionné, donc aucune requête
			// supplémentaire. `visible` porte acceptRead() — une facture masquée rendrait un 404.
			'number', 'date', 'visible',
			'cLine' => \invoicing\LineLib::delegateByInvoicing(),
		];

	}

	public static function selectReferentInvoice(): array {

		return [
			'id', 'number', 'status', 'structure',
			'cSale' => \selling\Sale::model()
				->select(['id', 'cItem' => self::selectSaleItems()])
				->delegateCollection('invoice')
		];

	}

	public static function selectReferentSale(): array {

		return [
			'id', 'document', 'structure', 'shop' => ['structure', 'shared'], 'shopShared',
			'cItem' => self::selectSaleItems(),
		];

	}

	// Étroite à dessein : un export FEC d'exercice hydrate des dizaines de milliers d'items, chaque
	// colonne inutile s'y paie autant de fois. Le produit ne sert qu'à Item::getAccountNumber().
	public static function itemPropertiesSelect(): array {
		return [
			'id', 'name', 'sale', 'structure', 'type', 'deliveredAt',
			'netPriceIncludingVat', 'netPriceExcludingVat', 'vatRate',
			'accountNumber', 'ingredientOf',
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'product' => [
				'id', 'profile', 'vat', 'status', 'proAccountNumber', 'privateAccountNumber',
				'proAccount?' => fn($e) => \account\Account::delegate($e, 'proAccountNumber'),
				'privateAccount?' => fn($e) => \account\Account::delegate($e, 'privateAccountNumber'),
				'variantOf' => ['status', 'proAccountNumber', 'privateAccountNumber'],
			]
		];
	}

}
