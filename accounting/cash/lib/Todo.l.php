<?php
namespace cash;

/**
 * La file « À traiter » d'un cahier relié : ce que le partenaire de paiement a vu et que le cahier ne
 * rend pas encore, et l'inverse. Quatre sources, présentées dans une seule liste, du plus ancien au plus
 * récent :
 * - les transactions en attente de rapprochement (`Transaction`) ;
 * - les ventes réglées par le moyen du cahier sans transaction en face (`\payment\Payment`, suggestion
 *   de `SuggestionLib::getForSaleWithoutTransaction()`) ;
 * - les règlements de vente de caisse que plusieurs transactions en attente peuvent payer ensemble
 *   (`\payment\Payment`, `getGroups()`), que `isSuggestion` sépare des précédents ;
 * - les virements du partenaire vus au relevé bancaire sans versement en face (`\bank\Cashflow`).
 */
class TodoLib {

	// Le geste qu'une ligne attend (`getGesture()`), dans l'ordre où le titre du mois les nomme
	const RECONCILE = 'reconcile';
	const ATTACH = 'attach';
	const ENTER = 'enter';
	const CHECK = 'check';
	const WAIT = 'wait';

	const GESTURES = [self::RECONCILE, self::ATTACH, self::ENTER, self::CHECK, self::WAIT];

	/**
	 * Une page de la file, avec son nombre total de lignes et de pages.
	 *
	 * Enrichir une transaction (chercher ses règlements et documents candidats) coûte une série de
	 * requêtes par ligne : 5,6 s pour les 711 transactions du cahier le plus chargé du parc au
	 * 24/09/2026. La file se trie et se coupe donc sur les seules dates, et seules les transactions de la
	 * page sont enrichies, plus celles dont dépend le retrait des ventes déjà proposées (R2). Une
	 * transaction enrichie coûte environ 32 ms, et chaque geste recharge la file : la page est de
	 * `CashSetting::TODO_PAGE` lignes, gardée courte sur décision du 24/09/2026.
	 *
	 * Une page hors bornes (adresse retouchée, file raccourcie depuis) sert la plus proche, et la page
	 * servie est rendue pour que l'écran numérote celle qu'il montre.
	 *
	 * `$closeDate` compte les lignes datées jusqu'à la clôture proposée, sur les mêmes lignes que la file :
	 * la carte et les lignes qu'elle met en évidence ne peuvent donc pas annoncer deux nombres différents
	 * (décision A du 24/09/2026, toutes natures de ligne comprises).
	 *
	 * Le jour de la plus ancienne ligne de la file (`$todoFrom`, NULL si elle est vide) se lit sur ces mêmes lignes, ventes
	 * déjà proposées retirées : le bouton « Aller au prochain mois à valider » (`CashLib::getMonthNext()`) mène au mois
	 * que la file retient, celui où la tuile « À valider » dit qu'elle attend son traitement.
	 *
	 * Sur ces mêmes lignes, sans enrichir aucune transaction, le cahier reçoit ce que la frise et le titre du mois disent :
	 * - `todoByMonth`, le nombre de lignes de chaque mois (`countByMonth()`), la file entière ;
	 * - `todoGestures`, les lignes datées jusqu'à `$boundDate` par geste attendu (`countByGesture()`), que le bouton du
	 *   mois nomme et que les tuiles de la tête lisent pour leur annotation, zéro partout sans borne.
	 *
	 * `$bound` coupe la file à `$boundDate`, après ces comptes : le panneau ouvert depuis le titre d'un mois ou une tuile
	 * montre les lignes que leur nombre compte.
	 *
	 * @return array [\Collection $cElement, int $nTodo, int $nPage, int $page, int $nTodoUntilClose, ?string $todoFrom]
	 */
	public static function getByRegister(Register $eRegister, \Collection $cSaleWithoutTransaction, \Collection $cCashflowWithoutCash, int $page, ?string $closeDate = NULL, ?string $boundDate = NULL, bool $bound = FALSE): array {

		// La source et le sens suffisent à nommer le geste d'une transaction (`getGesture()`), et le statut à dire si elle se
		// groupe avec d'autres (`Transaction::acceptReconciliateGroup()`)
		$cTransactionLight = Transaction::model()
			->select(['id', 'date', 'status', 'source', 'type'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->getCollection(index: 'id');

		// R2 : une vente proposée à une transaction en attente n'est pas une vente sans transaction, elle
		// est déjà dans la file, en face de sa transaction
		$cTransactionEnriched = self::getFacing($eRegister, $cSaleWithoutTransaction);

		$paymentsProposed = [];

		foreach($cTransactionEnriched as $eTransaction) {
			$ePaymentFace = self::getProposed($eTransaction);
			if($ePaymentFace->notEmpty()) {
				$paymentsProposed[] = $ePaymentFace['id'];
			}
		}

		$cSaleWithoutTransactionRemaining = $cSaleWithoutTransaction->find(fn($eSuggestion) => in_array($eSuggestion['reference'], $paymentsProposed, TRUE) === FALSE);

		[$cPaymentGroup, $paymentsGroupByTransaction] = self::getGroups($eRegister, $cTransactionLight, $cSaleWithoutTransactionRemaining, $paymentsProposed);

		$lines = [];

		foreach($cTransactionLight as $eTransaction) {
			$lines[] = [$eTransaction['date'], $eTransaction];
		}

		foreach($cSaleWithoutTransactionRemaining as $eSuggestion) {
			$lines[] = [$eSuggestion['date'], $eSuggestion];
		}

		foreach($cCashflowWithoutCash as $eCashflow) {
			$lines[] = [$eCashflow['date'], $eCashflow];
		}

		foreach($cPaymentGroup as $ePayment) {
			$lines[] = [$ePayment['groupDay'], $ePayment];
		}

		// Un jour sans heure (vente, relevé bancaire) se range avant les transactions datées à la
		// seconde du même jour ; à date égale, l'ordre d'arrivée départage
		usort($lines, fn($line1, $line2) => strcmp($line1[0], $line2[0]));

		// Ce que la file compte (`isCounted()`) : les tuiles, la frise, le titre du mois, la carte de clôture
		$linesCounted = array_values(array_filter($lines, fn($line) => self::isCounted($line[1])));

		// Une transaction est datée à la seconde, une vente ou un relevé au jour : les bornes se comparent au jour
		$nTodoUntilClose = ($closeDate === NULL) ? 0 : count(array_filter($linesCounted, fn($line) => substr($line[0], 0, 10) <= $closeDate));

		$linesBound = ($boundDate === NULL) ? [] : array_values(array_filter($lines, fn($line) => substr($line[0], 0, 10) <= $boundDate));
		$linesCountedBound = array_values(array_filter($linesBound, fn($line) => self::isCounted($line[1])));

		$eRegister['todoByMonth'] = self::countByMonth($linesCounted);
		$eRegister['todoGestures'] = self::countByGesture($linesCountedBound);
		$eRegister['todoGesturesAll'] = self::countByGesture($linesCounted);

		// Les tuiles et le menu comptent toute la file, quelle que soit la borne du panneau ouvert
		$eRegister['todo'] = count($linesCounted);

		if($bound) {
			$lines = $linesBound;
		}

		$eRegister['todoPayoutsRecent'] = count(array_filter($lines, fn($line) => ($line[1] instanceof Transaction and $line[1]->isPayoutRecent())));
		$eRegister['payoutBank'] = self::getPayoutBank(\structure\Structure::getConnected(), $eRegister['todoPayoutsRecent']);

		$nTodo = count($lines);
		$todoFrom = ($lines === []) ? NULL : substr($lines[0][0], 0, 10);
		$nPage = (int)ceil($nTodo / CashSetting::TODO_PAGE);
		$page = min(max(0, $page), max(0, $nPage - 1));

		$lines = array_slice($lines, $page * CashSetting::TODO_PAGE, CashSetting::TODO_PAGE);

		$transactionsMissing = [];

		foreach($lines as [, $eElement]) {
			if($eElement instanceof Transaction and $cTransactionEnriched->offsetExists($eElement['id']) === FALSE) {
				$transactionsMissing[] = $eElement['id'];
			}
		}

		// `getWaiting()` lit toutes les transactions sur une liste vide : une page qui n'en porte pas ne
		// l'appelle pas
		if($transactionsMissing !== []) {
			$cTransactionEnriched->mergeCollection(self::enrich($eRegister, $transactionsMissing), reindex: FALSE);
		}

		$salesByDay = [];

		foreach($cSaleWithoutTransactionRemaining as $eSuggestion) {
			$day = substr($eSuggestion['date'], 0, 10);
			$salesByDay[$day] = ($salesByDay[$day] ?? 0) + 1;
		}

		$cElement = new \Collection();

		$cSaleOnPage = new \Collection();

		foreach($lines as [, $eElement]) {
			if($eElement instanceof \payment\Payment and $eElement['isSuggestion']) {
				$cSaleOnPage[] = $eElement;
			}
		}

		self::fillSales($eRegister, $cSaleOnPage, $cTransactionEnriched);

		foreach($lines as [, $eElement]) {

			if($eElement instanceof Transaction) {

				// Les transactions en attente sont lues deux fois : un import ou un autre onglet peut en avoir
				// rapproché une entre les deux, et elle n'est alors plus à traiter
				if($cTransactionEnriched->offsetExists($eElement['id']) === FALSE) {
					continue;
				}

				$eElement = $cTransactionEnriched[$eElement['id']];
				$eElement['ePaymentFace'] = self::getProposed($eElement);
				$eElement['salesWithoutTransactionSameDay'] = $salesByDay[substr($eElement['date'], 0, 10)] ?? 0;
				$eElement['ePaymentGroup'] = $paymentsGroupByTransaction[$eElement['id']] ?? new \payment\Payment();

				// Ce que la file propose pour une transaction s'écrit à sa date, comme le panneau de rapprochement :
				// le texte de l'écart et les mots de la ligne en parlent le régime, le cahier garde celui du jour
				$eElement['isCashReceipts'] = RegisterLib::isCashReceiptsByDate($eRegister, substr($eElement['date'], 0, 10));

			}

			$cElement[] = $eElement;

		}

		return [$cElement, $nTodo, $nPage, $page, $nTodoUntilClose, $todoFrom];

	}

	// Ce que la file propose pour aller chercher en banque un versement récent (`getPayoutBank()`)
	const BANK_REFRESH = 'refresh';
	const BANK_RECONNECT = 'reconnect';
	const BANK_IMPORT = 'import';

	/**
	 * Le geste qui rapporte de la banque le mouvement d'un versement récent, et les comptes qu'il touche, tous et non
	 * un seul : le rapprochement cherche le mouvement sur chaque compte (`TransactionLib::getCashflowsToReconciliate()`).
	 * - BANK_REFRESH : les comptes actifs connectés à la banque dont la connexion répond, aux conditions du bouton
	 *   « Actualiser » de la banque (`\account\HeaderUi::getMoreItems()`), chacun avec sa dernière synchronisation ;
	 * - BANK_RECONNECT : sans compte qui réponde, les comptes connectés dont l'accès est à renouveler ou qui ne
	 *   répondent plus, comme l'écran des opérations (`\bank\CashflowUi::getConnection()`) ;
	 * - BANK_IMPORT : sans connexion, les comptes actifs, dont un relevé s'importe.
	 *
	 * `action` est NULL sans versement récent, sans compte actif, et pour qui ne gère pas la comptabilité. Rien ne
	 * s'actualise à l'ouverture de la file, chaque actualisation interrogeant la banque (décidé le 2026-12-08).
	 *
	 * @return array{action: ?string, cBankAccount: \Collection}
	 */
	public static function getPayoutBank(\structure\Structure $eStructure, int $payouts): array {

		$none = ['action' => NULL, 'cBankAccount' => new \Collection()];

		if(
			$payouts === 0 or
			$eStructure->canManageAccounting() === FALSE
		) {
			return $none;
		}

		// Sans index sur le statut : une structure tient quelques comptes bancaires, la lecture balaie la table entière sans coût
		$cBankAccount = \bank\BankAccount::model()
			->select(\bank\BankAccount::getSelection())
			->whereStatus(\bank\BankAccount::ACTIVE)
			->sort(['accountNumber' => SORT_ASC])
			->getCollection(index: 'id');

		if($cBankAccount->empty()) {
			return $none;
		}

		if(
			\bank\AggregatorLib::exists() and
			$eStructure->conf(\structure\Feature::class)['hasEnableBanking']
		) {

			$cBankAccountConnected = $cBankAccount->find(fn($eBankAccount) => $eBankAccount->acceptRefreshEnableBanking());

			foreach($cBankAccountConnected as $eBankAccount) {
				// Une ligne par synchronisation, lue une fois par compte connecté, sans index sur `account` : une structure en connecte un ou deux
				\bank\ImportLib::fillConnection($eBankAccount);
			}

			$cBankAccountRefresh = $cBankAccountConnected->find(fn($eBankAccount) => ($eBankAccount['isEnableBankingAccessValid'] and $eBankAccount['isEnableBankingMute'] === FALSE));

			if($cBankAccountRefresh->notEmpty()) {
				return ['action' => self::BANK_REFRESH, 'cBankAccount' => $cBankAccountRefresh];
			}

			if($cBankAccountConnected->notEmpty()) {
				return ['action' => self::BANK_RECONNECT, 'cBankAccount' => $cBankAccountConnected];
			}

		}

		return ['action' => self::BANK_IMPORT, 'cBankAccount' => $cBankAccount];

	}

	/**
	 * La ligne d'une vente de caisse que plusieurs transactions paient ensemble (`getGroups()`) ne compte pas : ce sont
	 * ses transactions qui attendent, chacune comptée, et la ligne n'ouvre que leur geste. Elle s'affiche et se pagine
	 * avec les autres.
	 */
	private static function isCounted(\Element $eElement): bool {
		return (($eElement instanceof \payment\Payment) === FALSE or $eElement['isSuggestion']);
	}

	/**
	 * Les lignes de la file par mois, `['2026-11' => 4]`. Un mois sans ligne n'a pas de clé.
	 *
	 * @param array $lines [date, élément] de la file
	 */
	public static function countByMonth(array $lines): array {

		$counts = [];

		foreach($lines as [$date]) {

			$month = substr($date, 0, 7);

			if(array_key_exists($month, $counts) === FALSE) {
				$counts[$month] = 0;
			}

			$counts[$month]++;

		}

		return $counts;

	}

	/**
	 * Les lignes de la file par geste attendu, chaque geste de `GESTURES` présent, zéro compris, dans son ordre.
	 *
	 * @param array $lines [date, élément] de la file
	 */
	public static function countByGesture(array $lines): array {

		$counts = array_fill_keys(self::GESTURES, 0);

		foreach($lines as [, $eElement]) {
			$counts[self::getGesture($eElement)]++;
		}

		return $counts;

	}

	/**
	 * Le geste qu'une ligne de la file attend, nommé comme le bouton principal de sa ligne (`TodoUi`) et lu sur les seules
	 * colonnes de la file légère : distinguer une proposition à confirmer d'une vente à choisir, ou un remboursement qui
	 * attend son avoir, demanderait d'enrichir chaque transaction, d'où « à rapprocher » pour tous.
	 * - un paiement ou un remboursement se rapproche d'une vente ou d'une facture ;
	 * - un versement attend son mouvement bancaire `CashSetting::PAYOUT_BANK_DAYS` jours, puis s'y rattache, et le
	 *   virement vu en banque se rattache à son versement ;
	 * - un transfert, des frais, un litige, un mouvement non reconnu se saisissent à la main ;
	 * - une vente sans transaction se vérifie.
	 * La ligne d'une vente de caisse que plusieurs transactions paient ensemble n'arrive pas ici (`isCounted()`).
	 */
	public static function getGesture(\Element $eElement): string {

		if($eElement instanceof Transaction) {

			if($eElement->isPayoutRecent()) {
				return self::WAIT;
			} else if($eElement->isPayout()) {
				return self::ATTACH;
			} else if($eElement->isFundsMovement()) {
				return self::ENTER;
			} else {
				return self::RECONCILE;
			}

		} else if($eElement instanceof \payment\Payment) {
			return self::CHECK;
		} else {
			return self::ATTACH;
		}

	}

	/**
	 * Les règlements de vente de caisse que plusieurs transactions en attente peuvent payer ensemble
	 * (`TransactionLib::getGroupPaymentsByDays()`), chacun une ligne de la file, qui ouvre le rapprochement de ces
	 * transactions. Un règlement que la file porte déjà comme vente sans transaction n'a pas de seconde ligne : sa
	 * ligne reçoit la transaction qui ouvre le panneau. Chaque vente sans transaction porte donc `eTransactionGroup`,
	 * vide quand aucun groupe ne la paie, et `isSuggestion` sépare les deux sortes de lignes.
	 *
	 * Un règlement déjà proposé en face d'une transaction (`$paymentsProposed`) n'a pas de ligne, comme la vente sans
	 * transaction qu'il retire de la file (R2).
	 *
	 * Les jours sont ceux de toute la file et non de la page : la ligne se range à son jour, sur la page où il tombe,
	 * même quand ses transactions passent sur la suivante. Elle ne compte pas (`isCounted()`).
	 *
	 * Chaque transaction d'un groupe renvoie à la ligne de sa vente (`$paymentsByTransaction`), qu'elle nomme à la place
	 * d'une vente du jour à choisir : la ligne de la vente est son geste. Un jour à plusieurs règlements renvoie au
	 * premier.
	 *
	 * @param int[] $paymentsProposed
	 * @return array{0: \Collection, 1: array<int, \payment\Payment>} les règlements qui n'ont pas déjà leur ligne, puis la
	 * ligne de chaque transaction d'un groupe, par son identifiant
	 */
	private static function getGroups(Register $eRegister, \Collection $cTransactionLight, \Collection $cSaleWithoutTransaction, array $paymentsProposed): array {

		$days = [];

		foreach($cTransactionLight as $eTransaction) {
			if($eTransaction->acceptReconciliateGroup()) {
				$days[] = substr($eTransaction['date'], 0, 10);
			}
		}

		$cPaymentGroup = TransactionLib::getGroupPaymentsByDays($eRegister, $days)
			->find(fn($ePayment) => in_array($ePayment['id'], $paymentsProposed, TRUE) === FALSE);

		$paymentsByTransaction = [];

		foreach($cSaleWithoutTransaction as $eSuggestion) {

			$eSuggestion['isSuggestion'] = TRUE;
			$eSuggestion['eTransactionGroup'] = new Transaction();

			if($cPaymentGroup->offsetExists($eSuggestion['reference'])) {

				$ePaymentGroup = $cPaymentGroup[$eSuggestion['reference']];

				$eSuggestion['eTransactionGroup'] = $ePaymentGroup['eTransactionGroup'];
				$eSuggestion['groupTransactions'] = $ePaymentGroup['groupTransactions'];

				$cPaymentGroup->offsetUnset($eSuggestion['reference']);

				$paymentsByTransaction += array_fill_keys($eSuggestion['groupTransactions'], $eSuggestion);

			}

		}

		foreach($cPaymentGroup as $ePayment) {
			$ePayment['isSuggestion'] = FALSE;
			$paymentsByTransaction += array_fill_keys($ePayment['groupTransactions'], $ePayment);
		}

		return [$cPaymentGroup, $paymentsByTransaction];

	}

	/**
	 * Les transactions en attente qui peuvent recevoir l'une des ventes données, enrichies comme la file les montre :
	 * chacune porte ses règlements candidats (`cPaymentCandidate`), ceux-là mêmes que le rapprochement manuel
	 * acceptera. La file et le panneau « Choisir la transaction » passent tous deux par ici, pour que le nombre
	 * annoncé sur une vente et la liste du panneau ne puissent pas diverger.
	 */
	public static function getFacing(Register $eRegister, \Collection $cSaleWithoutTransaction): \Collection {

		return self::enrich($eRegister, self::getProposalCandidates($eRegister, $cSaleWithoutTransaction));

	}

	/**
	 * « Choisir la transaction » depuis une vente de la file : la vente telle que la file la lit, et les transactions
	 * en attente qui acceptent son règlement, chacune avec l'écart qu'elle laisserait. Un règlement que la file ne
	 * porte plus (rapproché, écarté depuis un autre onglet) n'a aucune transaction à proposer.
	 *
	 * @return array [\payment\Payment $eSuggestion, \Collection $cTransaction]
	 */
	public static function getFacingByPayment(Register $eRegister, \payment\Payment $ePayment): array {

		$eSuggestion = SuggestionLib::getForSaleWithoutTransaction($eRegister, CashLib::getInitialByRegister($eRegister)['date'], $eRegister['closedAt'])
			->find(fn($eSuggestion) => $eSuggestion['reference'] === $ePayment['id'], limit: 1, default: new \payment\Payment());

		if($eSuggestion->empty()) {
			return [new \payment\Payment(), new \Collection()];
		}

		$amount = self::getSignedAmount($eSuggestion);
		$gapMax = (float)\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		$gapFacing = TransactionLib::getManualGapMax($eRegister->getPartner(), $eRegister['paymentMethod']);

		$cTransaction = self::getFacing($eRegister, new \Collection([$eSuggestion]))
			->find(fn($eTransaction) => self::isFacing($eTransaction, $eSuggestion, $gapFacing));

		foreach($cTransaction as $eTransaction) {
			$eTransaction['gap'] = round($eTransaction->getSignedAmount() - $amount, 2);
			$eTransaction['gapBeyond'] = (abs($eTransaction['gap']) > $gapMax);
		}

		return [$eSuggestion, $cTransaction->sort('date')];

	}

	/**
	 * Ce que la ligne d'une vente sans transaction dit d'elle (planche 1, section 6, lignes 8 à 11), posé sur les
	 * seules ventes de la page :
	 * - `isBeforePartner` : la vente précède le début de la liaison (`partnerFrom`), aucune transaction ne peut donc
	 *   lui répondre ;
	 * - `eTransactionReconciled`, `ePaymentReconciled`, `eCashReconciled` : une transaction du même jour et du même
	 *   montant, déjà rapprochée d'un autre règlement, et sa ligne au cahier si elle y est déjà écrite
	 *   (`TransactionLib::importInCash()` peut ne passer que plus tard) ;
	 * - `nTransactionFacing` : les transactions en attente qui acceptent ce règlement et lui font face (`isFacing()`),
	 *   celles-là mêmes que le panneau « Choisir la transaction » liste.
	 * Trois lectures, jamais une par ligne : les transactions rapprochées, leurs règlements dans la base commune,
	 * puis leurs lignes au cahier.
	 */
	private static function fillSales(Register $eRegister, \Collection $cSale, \Collection $cTransactionFacing): void {

		if($cSale->empty()) {
			return;
		}

		$partnerFrom = self::getPartnerFrom($eRegister);

		$days = [];
		$amounts = [];

		foreach($cSale as $eSuggestion) {
			$days = array_merge($days, self::getSaleDays($eSuggestion));
			$amounts[] = $eSuggestion['amountIncludingVat'];
		}

		$cTransactionReconciled = TransactionLib::getReconciledFacing($eRegister, $days, $amounts);

		$cPaymentReconciled = new \Collection();
		$cCashReconciled = new \Collection();

		if($cTransactionReconciled->notEmpty()) {

			$cPaymentReconciled = \payment\Payment::model()
				->select(['id', 'sale' => \selling\SaleElement::getSelection()])
				->whereStructure(\structure\Structure::getConnected())
				->whereId('IN', $cTransactionReconciled->getColumnCollection('payment')->getIds())
				->getCollection(index: 'id');

			foreach(Cash::model()
				->select(['id', 'register', 'date', 'position', 'transaction'])
				->whereRegister($eRegister)
				->whereTransaction('IN', $cTransactionReconciled->getIds())
				->getCollection() as $eCash) {
				$cCashReconciled[$eCash['transaction']['id']] = $eCash;
			}

		}

		$gapFacing = TransactionLib::getManualGapMax($eRegister->getPartner(), $eRegister['paymentMethod']);

		foreach($cSale as $eSuggestion) {

			$eSuggestion['isBeforePartner'] = ($partnerFrom !== NULL and substr($eSuggestion['date'], 0, 10) < $partnerFrom);
			$eSuggestion['partnerFrom'] = $partnerFrom;
			$eSuggestion['nTransactionFacing'] = $cTransactionFacing->find(fn($eTransaction) => self::isFacing($eTransaction, $eSuggestion, $gapFacing))->count();

			$eSuggestion['eTransactionReconciled'] = new Transaction();
			$eSuggestion['ePaymentReconciled'] = new \payment\Payment();
			$eSuggestion['eCashReconciled'] = new Cash();

			$saleDays = self::getSaleDays($eSuggestion);
			$amount = TransactionLib::getAmountKey(self::getSignedAmount($eSuggestion));

			foreach($cTransactionReconciled as $eTransaction) {

				if(
					in_array(substr($eTransaction['date'], 0, 10), $saleDays, TRUE) and
					TransactionLib::getAmountKey($eTransaction->getSignedAmount()) === $amount and
					$cPaymentReconciled->offsetExists($eTransaction['payment']['id'])
				) {

					$eSuggestion['eTransactionReconciled'] = $eTransaction;
					$eSuggestion['ePaymentReconciled'] = $cPaymentReconciled[$eTransaction['payment']['id']];
					$eSuggestion['eCashReconciled'] = $cCashReconciled->offsetExists($eTransaction['id']) ? $cCashReconciled[$eTransaction['id']] : new Cash();
					break;

				}

			}

		}

	}

	/**
	 * Une transaction en attente fait face à une vente quand elle accepte son règlement (`cPaymentCandidate`) et
	 * qu'elle tombe l'un de ses jours à l'écart admis près, ou qu'elle porte l'identifiant mémorisé de ce règlement :
	 * la condition de `TransactionLib::getWaitingFacing()`, rejouée pour une seule vente. Sans elle, une vente
	 * compterait une transaction qui ne l'accepte qu'au montant exact dans les six mois
	 * (`TransactionLib::getPaymentCandidates()`), que le panneau ne liste pas.
	 */
	private static function isFacing(Transaction $eTransaction, \payment\Payment $eSuggestion, float $gap): bool {

		if(in_array($eSuggestion['reference'], $eTransaction['cPaymentCandidate']->getIds(), TRUE) === FALSE) {
			return FALSE;
		}

		if($eTransaction['paymentExternalId'] !== NULL and $eTransaction['paymentExternalId'] === $eSuggestion['externalId']) {
			return TRUE;
		}

		return (
			in_array(substr($eTransaction['date'], 0, 10), self::getSaleDays($eSuggestion), TRUE) and
			round(abs(abs($eTransaction['amount']) - $eSuggestion['amountIncludingVat']), 2) <= $gap
		);

	}

	/**
	 * Le jour depuis lequel le partenaire alimente le cahier : la date de liaison pour SumUp, le début du premier
	 * import pour Stripe, qui ne la garde pas.
	 */
	private static function getPartnerFrom(Register $eRegister): ?string {

		$eRegister->expects(['sumupFromDate']);

		if($eRegister->isSumupLinked()) {
			return $eRegister['sumupFromDate'];
		}

		$eImport = ImportLib::getFirst($eRegister, Import::STRIPE);

		return $eImport->empty() ? NULL : substr($eImport['startDate'], 0, 10);

	}

	/**
	 * Le montant d'une vente de la file au signe de sa transaction : la suggestion porte sa valeur absolue et son sens.
	 */
	private static function getSignedAmount(\payment\Payment $eSuggestion): float {

		return match($eSuggestion['type']) {
			Cash::CREDIT => $eSuggestion['amountIncludingVat'],
			Cash::DEBIT => -$eSuggestion['amountIncludingVat'],
		};

	}

	/**
	 * Les jours où un règlement répond : celui de son paiement, et celui de la livraison de sa vente.
	 */
	private static function getSaleDays(\payment\Payment $eSuggestion): array {

		return array_values(array_filter([substr($eSuggestion['date'], 0, 10), $eSuggestion['sale']['deliveredAt']]));

	}

	/**
	 * La vente que la file met en face d'une transaction, comme le faisait la liste des transactions :
	 * aucune tant qu'un avoir est attendu, le remboursement ayant alors sa propre issue.
	 */
	private static function getProposed(Transaction $eTransaction): \payment\Payment {

		$eTransaction->expects(['eSaleWaitingCreditNote', 'ePaymentProposed']);

		return $eTransaction['eSaleWaitingCreditNote']->empty() ? $eTransaction['ePaymentProposed'] : new \payment\Payment();

	}

	/**
	 * Les transactions qui peuvent se voir proposer une vente de la liste, sur-ensemble de ce que
	 * `TransactionLib::getProposedPayment()` peut rendre :
	 * - celles qui portent l'identifiant de son règlement (mémorisé), proposé quels que soient le jour et
	 *   le montant ;
	 * - les autres les jours où ce règlement répond, par son paiement ou par la livraison de sa vente
	 *   (`TransactionLib::getPaymentDays()`), et au montant d'une vente, à l'écart de
	 *   `TransactionLib::getManualGapMax()` près (écart admis d'une vente de marché). Le signe est laissé de côté, qui ne ferait que
	 *   retirer des lignes d'un sur-ensemble.
	 * L'ensemble est borné par les ventes sans transaction, jamais par les transactions en attente. Chaque vente y
	 * reçoit l'identifiant mémorisé de son règlement (`externalId`), que `isFacing()` relit.
	 */
	private static function getProposalCandidates(Register $eRegister, \Collection $cSaleWithoutTransaction): array {

		if($cSaleWithoutTransaction->empty()) {
			return [];
		}

		$externalIds = \payment\Payment::model()
			->select(['id', 'externalId'])
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $cSaleWithoutTransaction->getColumn('reference'))
			->whereExternalId('!=', NULL)
			->getCollection(index: 'id')
			->makeArray(fn($ePayment) => $ePayment['externalId'], preserveKeys: TRUE);

		$gap = TransactionLib::getManualGapMax($eRegister->getPartner(), $eRegister['paymentMethod']);

		$payments = [];

		foreach($cSaleWithoutTransaction as $eSuggestion) {
			$eSuggestion['externalId'] = $externalIds[$eSuggestion['reference']] ?? NULL;
			$payments[] = [
				'days' => self::getSaleDays($eSuggestion),
				'amount' => $eSuggestion['amountIncludingVat'],
				'gap' => $gap,
			];
		}

		return TransactionLib::getWaitingFacing($eRegister, $payments, array_values($externalIds))->getIds();

	}

	private static function enrich(Register $eRegister, array $transactions): \Collection {

		if($transactions === []) {
			return new \Collection();
		}

		$cTransaction = new \Collection();

		foreach(TransactionLib::getWaiting($eRegister, $transactions) as $eTransaction) {
			$cTransaction[$eTransaction['id']] = $eTransaction;
		}

		return $cTransaction;

	}

}
?>
