<?php
namespace cash;

class TransactionLib extends TransactionCrud {

	/**
	 * L'import d'un cahier relié à un prestataire du registre (`PartnerLib`) : la fenêtre part de la fin du dernier
	 * import réussi, ou d'un an en arrière, jamais avant ce que le cahier peut recevoir. `$fromDate` force le point de
	 * départ, pour la liaison.
	 *
	 * Le compte se relit avant l'import : un cahier qui lit le compte d'une autre structure s'arrête sans rien écrire.
	 * Sans prestataire déclaré, l'import finit en erreur, jamais avec zéro mouvement importé.
	 */
	public static function importFrom(Register $eRegister, string $partner, bool $automatic = FALSE, ?string $fromDate = NULL): Import {

		$eRegister->expects(['stripe', 'sumup', 'sumupFromDate', 'closedAt', 'createdAt']);

		if($eRegister->getPartner() !== $partner) {
			throw new \NotExpectedAction('Register #'.$eRegister['id'].' is not linked to '.$partner);
		}

		if(PartnerLib::getProvider($partner) !== NULL) {
			PartnerLib::checkLinked($eRegister, $partner);
		}

		if($fromDate === NULL) {

			$eImportLast = ImportLib::getLastImport($eRegister, $partner);

			$fromDate = $eImportLast->empty() ? date('Y-m-d 00:00:00', \Clock::shift('-1 year')) : $eImportLast['endDate'];
			$fromDate = max($fromDate, RegisterLib::getImportMinimumDate($eRegister).' 00:00:00');

		}

		$toDate = \Clock::datetime();

		$eImport = new Import([
			'register' => $eRegister,
			'partner' => $partner,
			'startDate' => $fromDate,
			'endDate' => $toDate,
			'result' => [],
			'raw' => NULL,
			'rawPayouts' => NULL,
			'status' => Import::PROCESSING,
			'automatic' => $automatic,
		]);

		ImportLib::create($eImport);

		try {

			$result = PartnerLib::import($eRegister, $eImport, $fromDate, $toDate, $partner);

			$result['balance'] = PartnerLib::getBalance($eRegister, $partner);
			$result['reprise'] = RepriseLib::getAtImport($eRegister, fn(string $date) => PartnerLib::getBalanceAt($eRegister, $date, $partner));

			$status = self::getImportStatus($result);

		} catch(\Exception $e) {

			\Fail::log('cash\\Transaction::importFrom', [
				'partner' => $partner,
				'message' => $e->getMessage(),
				'network' => \util\CurlLib::isNetworkError($e),
			]);
			$result = [];
			$status = Import::ERROR;

		}

		ImportLib::finish($eImport, $result, $status);

		return $eImport;

	}

	/**
	 * Le corps commun des imports Stripe et SumUp, en deux temps : créer et rapprocher les familles de
	 * mouvements du compte, puis en tirer les lignes du brouillard.
	 *
	 * Chaque mouvement est isolé dans sa propre transaction : celui qui échoue est journalisé, défait
	 * en entier, et n'emporte pas les suivants. L'import ressort alors en ERROR, statut que
	 * `ImportLib::getLastImport()` écarte : la fenêtre est rejouée au passage suivant, où tout ce qui
	 * a déjà été écrit ressort en déjà importé. Rien n'est donc perdu, ni retraité en double.
	 *
	 * Les deux passes finales, elles, ne dépendent pas de la fenêtre — elles balaient le cahier et
	 * se rattrapent d'un import sur l'autre, donc leurs échecs ne changent pas le statut.
	 *
	 * Une famille donnée par une `\Closure` se lit à son tour, après l'écriture des familles qui la précèdent : elle
	 * peut chercher dans le cahier ce qu'elles viennent d'y mettre.
	 */
	public static function importFamilies(Register $eRegister, array $families): array {

		$result = ['imported' => [], 'alreadyImported' => [], 'failed' => []];

		foreach($families as [$movements, $create]) {

			if($movements instanceof \Closure) {
				$movements = $movements();
			}

			foreach($movements as $movement) {

				if(self::getByExternalId($eRegister, $movement['id'])->notEmpty()) {
					$result['alreadyImported'][] = $movement['id'];
					continue;
				}

				$written = self::runIsolated(
					'cash\Transaction::importFamilies',
					['externalId' => $movement['id']],
					fn() => $create($movement)
				);

				if($written) {
					$result['imported'][] = $movement['id'];
				} else {
					$result['failed'][] = $movement['id'];
				}

			}

		}

		// L'ordre compte : rapprocher d'abord ce qui peut l'être, rattacher ensuite le brouillard
		// existant, écrire enfin ce qui manque encore. Les remboursements viennent après les charges,
		// dont ils tirent la vente d'origine sur laquelle chercher l'avoir. Les versements passent
		// avant le brouillard : ils y cherchent un mouvement bancaire encore libre, là où
		// `attachExistingCash()` reprend ceux dont une ligne de caisse a déjà consommé le mouvement.
		$result['reconciled'] = self::reconciliateWaitingByPayment($eRegister, $result['imported']) + self::reconciliateWaitingBySameDay($eRegister) + self::reconciliateWaitingBySum($eRegister);
		$result['refunded'] = self::reconciliateWaitingRefunds($eRegister);
		$result['payoutReconciled'] = self::reconciliateWaitingPayouts($eRegister) + self::reconciliateManualPayouts($eRegister);
		$result['attached'] = self::attachExistingCash($eRegister);
		$result['cashed'] = self::importReconciledInCash($eRegister);

		return $result;

	}

	/**
	 * Les transactions restées en attente dont le règlement existe désormais.
	 *
	 * À l'import d'une charge, le règlement n'est pas toujours là : un webhook Stripe qui échoue puis
	 * se rejoue, un règlement saisi après coup, une reprise d'historique. La charge, elle, ne repasse
	 * jamais — les imports suivants la voient déjà connue et ne rejouent pas la recherche. Sans cette
	 * passe, la transaction attendrait indéfiniment un rapprochement manuel.
	 *
	 * L'identifiant du règlement chez le partenaire (`payment_intent` de Stripe, transaction SumUp que le
	 * pointage d'un marché mémorise) est conservé sur la transaction précisément pour ça : c'est un
	 * identifiant exact, le rapprochement se fait donc sans rien demander à l'utilisateur.
	 *
	 * Passé quelques mois, une transaction qui n'a toujours pas trouvé son règlement ne le trouvera
	 * plus : elle est écartée, sans quoi chaque import traînerait indéfiniment la même interrogation.
	 * Elle reste rapprochable à la main depuis le cahier. La charge d'une souscription que l'import vient d'écrire
	 * (`$externalIdsImported`) ne l'est pas : `createFromCharge()` la laisse à cette passe quel que soit son âge.
	 *
	 * L'abonnement du règlement se lit avant la transaction de chaque couple, que `reconciliate()` ouvre en le
	 * verrouillant.
	 */
	public static function reconciliateWaitingByPayment(Register $eRegister, array $externalIdsImported = []): int {

		$reconciled = 0;

		foreach(self::getWaitingMemorizedPairs($eRegister, $externalIdsImported) as [$eTransaction, $ePayment]) {

			// Le pointage d'un marché mémorise l'identifiant pendant la vente : sans cette attente de la clôture,
			// `runIsolated()` journaliserait le refus de `reconciliate()` à chaque import
			if(self::isOpenMarketSale($ePayment['sale'])) {
				continue;
			}

			$ePass = self::getPassByPayment($ePayment);

			// La ligne de caisse suit dans la passe d'après, comme pour tout rapprochement
			$written = self::runIsolated(
				'cash\Transaction::reconciliateWaitingByPayment',
				['transaction' => $eTransaction['id']],
				fn() => self::reconciliate($eTransaction, $ePayment, ePass: $ePass)
			);

			if($written) {
				$reconciled++;
			}

		}

		return $reconciled;

	}

	/**
	 * Les transactions en attente qu'un règlement désigne par l'identifiant du partenaire, avec ce règlement.
	 * Un règlement qu'une autre transaction porte déjà n'en fait pas partie : il vit en base commune et la
	 * transaction qui le porte dans celle de la structure, ce qu'aucune condition sur le règlement ne peut lire.
	 */
	public static function getWaitingMemorizedPairs(Register $eRegister, array $externalIdsImported = []): array {

		$dateMin = date('Y-m-d H:i:s', \Clock::shift('- '.CashSetting::PARTNER_RECONCILIATION_DELAY));

		$mTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->wherePaymentExternalId('!=', NULL);

		if($externalIdsImported === []) {
			$mTransaction->whereDate('>', $dateMin);
		} else {
			$mTransaction->or(
				fn() => $this->whereDate('>', $dateMin),
				fn() => $this->whereExternalId('IN', $externalIdsImported),
			);
		}

		$cTransaction = $mTransaction
			->sort(['date' => SORT_ASC])
			->getCollection();

		$cPayment = self::excludeReconciliated(self::getPaymentsByExternalId($cTransaction->getColumn('paymentExternalId'), [
			'sale' => ['profile', 'marketParent' => ['closed']],
		]));

		$pairs = [];

		foreach($cTransaction as $eTransaction) {

			if($cPayment->offsetExists($eTransaction['paymentExternalId']) === FALSE) {
				continue;
			}

			$ePayment = $cPayment[$eTransaction['paymentExternalId']];

			// Passé le délai, seule se reprend la charge d'une souscription que l'import Stripe vient d'écrire en attente
			// (`createFromCharge()`) : toute autre transaction garde sa borne, celles d'un premier import comprises
			if(
				$eTransaction['date'] <= $dateMin and (
					$eTransaction['partner'] !== Transaction::STRIPE or
					self::getPassByPayment($ePayment)->empty()
				)
			) {
				continue;
			}

			$pairs[] = [$eTransaction, $ePayment];

		}

		return $pairs;

	}

	/**
	 * Un paiement SumUp dont aucun règlement ne porte l'identifiant n'a aucune référence à sa vente : les
	 * couples sont tous formés avant la première écriture, par `getWaitingSameDayPairs()`, puis écrits un à un.
	 * Un couple dont l'écriture échoue garde sa transaction en attente sans que son règlement soit proposé à une autre.
	 */
	public static function reconciliateWaitingBySameDay(Register $eRegister): int {

		$reconciled = 0;

		foreach(self::getWaitingSameDayPairs($eRegister) as [$eTransaction, $ePayment]) {

			$ePass = self::getPassByPayment($ePayment);

			$written = self::runIsolated(
				'cash\Transaction::reconciliateWaitingBySameDay',
				['transaction' => $eTransaction['id']],
				function() use ($eTransaction, $ePayment, $ePass) {

					self::reconciliate($eTransaction, $ePayment, ePass: $ePass);

					if(in_array($eTransaction['reconciliation'], CashSetting::RECONCILIATIONS_CANCELABLE, TRUE)) {
						self::update($eTransaction, ['reconciliation']);
					}

				}
			);

			if($written) {
				$reconciled++;
			}

		}

		return $reconciled;

	}

	/**
	 * Les couples que le rapprochement automatique écrirait, formés tous avant la première écriture : ce que
	 * la première passe attribue ne concourt plus à la seconde, que son écriture réussisse ou non.
	 *
	 * Les transactions en attente s'accumulent quand le terminal sert hors de Ouvretaferme : les
	 * règlements candidats sont donc lus en une fois pour toutes, puis appariés en mémoire.
	 */
	public static function getWaitingSameDayPairs(Register $eRegister): array {

		$cTransaction = self::excludeMemorized(self::getWaitingPartnerCredits($eRegister));

		if($cTransaction->empty()) {
			return [];
		}

		['pairs' => $pairs, 'transactionsTime' => $transactionsTime, 'transactionsCard' => $transactionsCard] = self::pairByMethods(
			$cTransaction,
			$eRegister['paymentMethod'],
			self::getCardFallbackMethod($eRegister->getPartner()),
			$eRegister->getPartner()
		);

		$pairs = self::excludeCanceled($pairs, $eRegister);

		foreach($pairs as [$eTransaction]) {

			if(in_array($eTransaction['id'], $transactionsCard, TRUE)) {
				$eTransaction['reconciliation'] = Transaction::CARD;
			} else if(in_array($eTransaction['id'], $transactionsTime, TRUE)) {
				$eTransaction['reconciliation'] = Transaction::TIME;
			}

		}

		return $pairs;

	}

	/**
	 * Une vente saisie en une fois, un ticket Z importé ou une journée ressaisie le lendemain, porte un seul
	 * règlement carte là où le terminal SumUp a passé une transaction par client : aucune passe ne l'apparie,
	 * aucun montant ne correspond. Quand les crédits libres du jour font exactement son montant, le règlement
	 * est découpé en un règlement par transaction, chacun avec l'identifiant SumUp de la sienne, et les couples
	 * se rapprochent aussitôt sous la marque `SUM`, qui les rend annulables en un geste (`cancelSum()`).
	 *
	 * Le découpage d'une vente s'écrit en entier ou pas du tout : une moitié de règlements découpés ne se
	 * rapprocherait plus de rien.
	 */
	public static function reconciliateWaitingBySum(Register $eRegister): int {

		$reconciled = 0;

		foreach(self::getWaitingSumPairs($eRegister) as [$ePayment, $cTransaction]) {

			$ePass = self::getPassByPayment($ePayment);

			$written = self::runIsolated(
				'cash\Transaction::reconciliateWaitingBySum',
				['payment' => $ePayment['id']],
				fn() => self::reconciliateBySum($ePayment, $cTransaction, $ePass)
			);

			if($written) {
				$reconciled += $cTransaction->count();
			}

		}

		return $reconciled;

	}

	/**
	 * Les règlements que `reconciliateWaitingBySum()` découperait, chacun avec les transactions qui le paient. Rien ne
	 * s'écrit.
	 *
	 * Un jour se découpe quand tout ce qui pourrait en brouiller la lecture est absent : les crédits libres du jour
	 * sont au moins deux et font au centime le montant d'un seul règlement candidat, aucun autre règlement du jour
	 * n'a le montant de l'un d'eux, et aucun marché du jour n'est encore ouvert. Une somme partielle n'est jamais
	 * cherchée : plusieurs sous-ensembles peuvent faire le même montant, et le découpage désignerait alors des
	 * transactions au hasard.
	 *
	 * Les crédits libres sont ceux qu'aucune passe n'attribue : ni un identifiant mémorisé, ni un couple du même jour,
	 * qui l'emporte (`getWaitingSameDayPairs()`), ni une transaction dont l'utilisateur a annulé le rapprochement.
	 *
	 * @return array<int, array{0: \payment\Payment, 1: \Collection}>
	 */
	public static function getWaitingSumPairs(Register $eRegister): array {

		if($eRegister->getPartner() !== Import::SUMUP) {
			return [];
		}

		$cTransaction = self::excludeMemorized(self::getWaitingPartnerCredits($eRegister))
			->find(fn($eTransaction) => (
				$eTransaction['reconciliation'] !== Transaction::CANCELED and
				$eTransaction['paymentExternalId'] !== NULL
			));

		$byDay = self::getSumCreditsByDay($cTransaction);

		if($byDay === []) {
			return [];
		}

		$cMethod = new \Collection(array_values(array_filter(
			[$eRegister['paymentMethod'], self::getCardFallbackMethod(Import::SUMUP)],
			fn(\payment\Method $eMethod) => $eMethod->notEmpty()
		)));

		if($cMethod->empty()) {
			return [];
		}

		// Les marchés ouverts sont lus aussi : leurs ventes de caisse attendent la clôture, et leurs transactions sont
		// peut-être parmi les crédits du jour
		$cPayment = self::excludeReconciliated(self::getReconciliablePaymentModel(Import::SUMUP, $cMethod, withOpenMarkets: TRUE)
			->where(self::getPaymentDaysCondition(array_keys($byDay)))
			->getCollection());

		$candidates = self::getSumCandidates($byDay, $cPayment);

		if($candidates === []) {
			return [];
		}

		// Lus seulement quand un jour se découperait : un couple du même jour l'emporte, et ses transactions sortent
		// de la somme du jour
		$transactionsPaired = array_map(fn(array $pair) => $pair[0]['id'], self::getWaitingSameDayPairs($eRegister));

		if($transactionsPaired !== []) {
			$byDay = self::getSumCreditsByDay($cTransaction->find(fn($eTransaction) => in_array($eTransaction['id'], $transactionsPaired, TRUE) === FALSE));
			$candidates = self::getSumCandidates($byDay, $cPayment);
		}

		return array_map(fn(string $day) => [$candidates[$day], new \Collection($byDay[$day])], array_keys($candidates));

	}

	/**
	 * @return array<string, Transaction[]> les jours d'au moins deux crédits, une seule transaction relevant de la
	 * passe du même jour
	 */
	private static function getSumCreditsByDay(\Collection $cTransaction): array {

		$byDay = [];

		foreach($cTransaction as $eTransaction) {
			$byDay[substr($eTransaction['date'], 0, 10)][$eTransaction['id']] = $eTransaction;
		}

		return array_filter($byDay, fn(array $transactions) => count($transactions) >= 2);

	}

	/**
	 * @param array<string, Transaction[]> $byDay
	 * @return array<string, \payment\Payment> le règlement à découper, par jour
	 */
	private static function getSumCandidates(array $byDay, \Collection $cPayment): array {

		$candidates = [];

		foreach($byDay as $day => $transactions) {

			$sum = round(array_sum(array_map(fn(Transaction $eTransaction) => $eTransaction['amount'], $transactions)), 2);
			$amounts = array_map(fn(Transaction $eTransaction) => round($eTransaction['amount'], 2), $transactions);

			$cPaymentDay = $cPayment->find(fn($ePayment) => in_array($day, self::getPaymentDays($ePayment), TRUE));

			if($cPaymentDay->find(fn($ePayment) => self::isOpenMarketSale($ePayment['sale']))->notEmpty()) {
				continue;
			}

			// Un moyen de paiement choisi sur une vente pas encore payée est un règlement sans montant
			// (`PaymentTransactionLib::updateNotPaidMethod()`) : ni le règlement à découper, ni celui d'une transaction
			$cPaymentDay = $cPaymentDay->find(fn($ePayment) => $ePayment['amountIncludingVat'] !== NULL);

			$cPaymentCandidate = $cPaymentDay->find(fn($ePayment) => (
				round($ePayment['amountIncludingVat'], 2) === $sum and
				self::acceptSum($ePayment)
			));

			if($cPaymentCandidate->count() !== 1) {
				continue;
			}

			$ePaymentCandidate = $cPaymentCandidate->first();

			// Un autre règlement du montant d'une des transactions pourrait en être le vrai : la somme juste ne
			// suffirait plus à dire que toutes paient le candidat
			$cPaymentDoubt = $cPaymentDay->find(fn($ePayment) => (
				$ePayment->is($ePaymentCandidate) === FALSE and
				in_array(round($ePayment['amountIncludingVat'], 2), $amounts, TRUE)
			));

			if($cPaymentDoubt->notEmpty()) {
				continue;
			}

			$candidates[$day] = $ePaymentCandidate;

		}

		return $candidates;

	}

	/**
	 * Le règlement se remplace (`acceptReplace()`) et sa vente change encore de règlements (`acceptUpdatePayment()`),
	 * qui écarte une vente facturée, close ou annulée : le découpage passe par le même remplacement que le formulaire
	 * des règlements, et n'ouvre rien qu'il ferme.
	 */
	private static function acceptSum(\payment\Payment $ePayment): bool {

		return (
			$ePayment['status'] === \payment\Payment::PAID and
			$ePayment['sale']->notEmpty() and
			$ePayment['sale']->isSale() and
			$ePayment['sale']->acceptUpdatePayment() and
			$ePayment->acceptReplace()
		);

	}

	/**
	 * Les autres règlements de la vente sont repassés tels quels, sans quoi `replaceCollection()` les supprimerait.
	 * Ceux qu'il ne remplace pas restent sans y figurer.
	 */
	private static function reconciliateBySum(\payment\Payment $ePayment, \Collection $cTransaction, \pass\Pass $ePass): void {

		// L'abonnement de la vente, lu avant la transaction, avant le règlement : `replaceCollection()` le verrouille avant
		// la vente et ses règlements (`\payment\PaymentTransactionLib::lockPassSubscription()`)
		if($ePass->notEmpty()) {
			\pass\PassLib::lock($ePass);
		}

		// Relu sous verrou : le formulaire des règlements ou l'import d'un ticket peut l'avoir remplacé depuis la lecture
		$ePaymentLocked = \payment\Payment::model()
			->select(['id', 'amountIncludingVat', 'externalId', 'cash', 'status'])
			->whereId($ePayment['id'])
			->option('for-update')
			->get();

		if(
			$ePaymentLocked->empty() or
			$ePaymentLocked['externalId'] !== NULL or
			$ePaymentLocked['cash']->notEmpty() or
			$ePaymentLocked['status'] !== \payment\Payment::PAID or
			$ePaymentLocked['amountIncludingVat'] !== $ePayment['amountIncludingVat']
		) {
			throw new \NotExpectedAction('Payment #'.$ePayment['id'].' changed before being split');
		}

		$cTransactionLocked = Transaction::model()
			->select(Transaction::getSelection())
			->whereId('IN', $cTransaction)
			->whereStatus(Transaction::WAITING)
			->option('for-update')
			->getCollection();

		if($cTransactionLocked->count() !== $cTransaction->count()) {
			throw new \NotExpectedAction('Transactions of payment #'.$ePayment['id'].' changed before being split');
		}

		$eSale = \selling\SaleLib::getById($ePayment['sale']['id']);

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale, index: 'id')
			->find(fn($ePaymentSale) => (
				$ePaymentSale->is($ePayment) === FALSE and
				$ePaymentSale->acceptReplace()
			));

		$pairs = [];

		foreach($cTransactionLocked as $eTransaction) {

			$ePaymentSplit = new \payment\Payment([
				'method' => $ePayment['method'],
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => $eTransaction['amount'],
				'paidAt' => substr($eTransaction['date'], 0, 10),
				'externalId' => $eTransaction['paymentExternalId'],
			]);

			$cPayment[] = $ePaymentSplit;
			$pairs[] = [$eTransaction, $ePaymentSplit];

		}

		\payment\PaymentTransactionLib::replaceCollection($eSale, $cPayment, ['externalId']);

		// `replaceCollection()` rend la main sans rien écrire pendant un envoi au TPE ou sur un identifiant déjà pris
		foreach($pairs as [, $ePaymentSplit]) {
			if($ePaymentSplit->exists() === FALSE) {
				throw new \NotExpectedAction('Payment #'.$ePayment['id'].' could not be split');
			}
		}

		foreach($pairs as [$eTransaction, $ePaymentSplit]) {

			self::reconciliate($eTransaction, $ePaymentSplit);

			$eTransaction['reconciliation'] = Transaction::SUM;

			self::update($eTransaction, ['reconciliation']);

		}

	}

	/**
	 * Le pendant de `getWaitingSameDayPairs()` pour le pointage d'un marché (`\sumup\PointingLib`) :
	 * les mêmes exclusions et les mêmes passes, sur des transactions que le pointage construit en mémoire à
	 * partir du compte SumUp, et sans attendre la clôture des marchés. Rien ne s'écrit.
	 *
	 * Ce que le cahier sait déjà passe devant les passes, comme un lien mémorisé : `reconciliate()` n'écrit
	 * pas l'identifiant SumUp sur le règlement, donc une vente déjà rapprochée ne se reconnaît qu'à la
	 * transaction du cahier qui la porte.
	 *
	 * Un marché se pointe aussi dans une structure sans comptabilité, dont la base n'a pas de table
	 * `cashTransaction` : toute lecture du cahier sur ce chemin se garde par `hasAccounting`.
	 *
	 * @return array{pairs: array, cTransactionFree: \Collection, transactionsTime: int[], transactionsCard: int[], transactionsWithCandidate: int[], paymentsCarried: array<int, string>, paymentsReconciliable: int[]}
	 */
	public static function getMarketSameDayPairs(\Collection $cPaymentMarket, \Collection $cTransaction): array {

		$cTransactionCarrier = self::getByPayments($cPaymentMarket);
		$cTransactionWritten = self::getByExternalIds($cTransaction->getColumn('paymentExternalId'));

		foreach($cTransaction as $eTransaction) {

			if($cTransactionWritten->offsetExists($eTransaction['paymentExternalId'])) {
				$eTransaction['reconciliation'] = $cTransactionWritten[$eTransaction['paymentExternalId']]['reconciliation'];
			}

		}

		$cTransaction = self::excludeMemorized($cTransaction->find(fn($eTransaction) => (
			$cTransactionWritten->offsetExists($eTransaction['paymentExternalId']) === FALSE or
			$cTransactionWritten[$eTransaction['paymentExternalId']]['status'] === Transaction::WAITING
		)));

		$eStructure = \structure\Structure::getConnected();
		$eMethodSumup = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::SUMUP_CARD);
		$eMethodCard = self::getCardFallbackMethod(Import::SUMUP);

		[
			'pairs' => $pairs,
			'transactionsTime' => $transactionsTime,
			'transactionsCard' => $transactionsCard,
			'transactionsWithCandidate' => $transactionsWithCandidate,
		] = self::pairByMethods($cTransaction, $eMethodSumup, $eMethodCard, Import::SUMUP, withOpenMarkets: TRUE);

		$pairs = self::excludeCanceled($pairs);

		$transactionsPaired = array_map(fn(array $pair) => $pair[0]['id'], $pairs);

		$cMethod = new \Collection();

		foreach([$eMethodSumup, $eMethodCard] as $eMethod) {
			if($eMethod->notEmpty()) {
				$cMethod[] = $eMethod;
			}
		}

		$paymentsReconciliable = [];

		if($cMethod->notEmpty() and $cPaymentMarket->notEmpty()) {

			$paymentsReconciliable = self::excludeReconciliated(self::getMarketSalePaymentModel(Import::SUMUP, $cMethod, withOpenMarkets: TRUE)
				->where('m1.id', 'IN', $cPaymentMarket)
				->getCollection())->getIds();

		}

		$paymentsCarried = [];

		foreach($cTransactionCarrier as $eTransaction) {
			$paymentsCarried[$eTransaction['payment']['id']] = $eTransaction['externalId'];
		}

		return [
			'pairs' => $pairs,
			'cTransactionFree' => $cTransaction->find(fn($eTransaction) => in_array($eTransaction['id'], $transactionsPaired, TRUE) === FALSE),
			'transactionsTime' => $transactionsTime,
			'transactionsCard' => $transactionsCard,
			'transactionsWithCandidate' => $transactionsWithCandidate,
			'paymentsCarried' => $paymentsCarried,
			'paymentsReconciliable' => $paymentsReconciliable,
		];

	}

	private static function getByPayments(\Collection $cPayment): \Collection {

		if($cPayment->empty() or \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return new \Collection();
		}

		return Transaction::model()
			->select(['id', 'payment', 'externalId'])
			->wherePayment('IN', $cPayment)
			->getCollection();

	}

	/**
	 * Bornée par les cahiers de la structure : `externalId` n'a d'index que derrière `register`.
	 * Deux cahiers peuvent porter le même paiement SumUp, l'identifiant n'étant unique que par cahier :
	 * le tri fait gagner la ligne rapprochée dans l'index.
	 */
	private static function getByExternalIds(array $externalIds): \Collection {

		if($externalIds === [] or \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return new \Collection();
		}

		return Transaction::model()
			->select(['id', 'externalId', 'status', 'reconciliation'])
			->whereRegister('IN', Register::model()->select('id')->getCollection())
			->wherePartner(Transaction::SUMUP)
			->whereExternalId('IN', $externalIds)
			->sort(['status' => SORT_ASC])
			->getCollection(index: 'externalId');

	}

	/**
	 * Le mode SumUp puis le repli carte, pour le cahier comme pour le pointage d'un marché : les deux ne
	 * diffèrent que par `$withOpenMarkets`.
	 *
	 * Rien ne s'écrit ici sur les transactions : `excludeCanceled()` lit leur `reconciliation` après coup, et
	 * une marque posée avant elle laisserait passer un couple annulé à la main.
	 *
	 * @return array{pairs: array, transactionsTime: int[], transactionsCard: int[], transactionsWithCandidate: int[]}
	 */
	private static function pairByMethods(\Collection $cTransaction, \payment\Method $eMethodSumup, \payment\Method $eMethodCard, ?string $partner, bool $withOpenMarkets = FALSE): array {

		$pairs = [];
		$transactionsTime = [];
		$transactionsWithCandidate = [];

		if($eMethodSumup->notEmpty() and $cTransaction->notEmpty()) {
			['pairs' => $pairs, 'transactionsTime' => $transactionsTime, 'transactionsWithCandidate' => $transactionsWithCandidate] = self::getSameDayPairs($cTransaction, $eMethodSumup, $partner, $withOpenMarkets);
		}

		// Le repli ne couple que les transactions sans règlement SumUp resté libre à leur jour et à leur montant :
		// un règlement carte ne l'emporte jamais sur un règlement SumUp, même quand celui-ci reste dans le doute.
		// Celles qui restent dans le doute y concourent pourtant, comme dans `getSameDayTimePairs()` : elles gardent
		// une vente carte proche d'elles hors de portée d'une voisine plus lointaine.
		// Lu avant `excludeCanceled()` : un couple écarté à la main garde sa transaction hors du repli.
		$transactionsPaired = array_map(fn(array $pair) => $pair[0]['id'], $pairs);
		$cTransactionCard = $cTransaction->find(fn($eTransaction) => in_array($eTransaction['id'], $transactionsPaired, TRUE) === FALSE);

		// Un couple carte porte sa propre marque, au montant exact comme à l'heure : il reste annulable depuis la
		// pile, là où un couple SumUp au montant exact ne l'est pas (planche du lot 1, 2a, décidé le 19/09)
		$transactionsCard = [];
		$transactionsWithCandidateCard = [];

		if($eMethodCard->notEmpty() and $cTransactionCard->notEmpty()) {

			['pairs' => $pairsCard, 'transactionsWithCandidate' => $transactionsWithCandidateCard] = self::getSameDayPairs($cTransactionCard, $eMethodCard, $partner, $withOpenMarkets);

			foreach($pairsCard as $pair) {

				if(in_array($pair[0]['id'], $transactionsWithCandidate, TRUE) === FALSE) {
					$pairs[] = $pair;
					$transactionsCard[] = $pair[0]['id'];
				}

			}

		}

		return [
			'pairs' => $pairs,
			'transactionsTime' => $transactionsTime,
			'transactionsCard' => $transactionsCard,
			'transactionsWithCandidate' => array_values(array_unique(array_merge($transactionsWithCandidate, $transactionsWithCandidateCard))),
		];

	}

	/**
	 * Un tour des deux passes, exacte puis horaire, sur les règlements d'un seul mode.
	 *
	 * @return array{pairs: array, transactionsTime: int[], transactionsWithCandidate: int[]}
	 */
	private static function getSameDayPairs(\Collection $cTransaction, \payment\Method $eMethod, ?string $partner, bool $withOpenMarkets): array {

		$cPayment = self::getSameDayPayments($partner, $eMethod, $cTransaction, $withOpenMarkets);

		$dates = array_values(array_unique(array_map(fn($date) => substr($date, 0, 10), $cTransaction->getColumn('date'))));

		$cPaymentMarketSale = self::excludeReconciliated(self::getMarketSalePaymentModel($partner, new \Collection([$eMethod]), $withOpenMarkets)
			->where(self::getPaymentDaysCondition($dates))
			->getCollection());

		$paymentsMarketSale = $cPaymentMarketSale->getIds();

		$pairs = self::getSameDayExactPairs($cTransaction, $cPayment, $paymentsMarketSale);

		$transactionsTaken = array_map(fn(array $pair) => $pair[0]['id'], $pairs);
		$paymentsTaken = array_map(fn(array $pair) => $pair[1]['id'], $pairs);

		$cTransactionRemaining = $cTransaction->find(fn($eTransaction) => in_array($eTransaction['id'], $transactionsTaken, TRUE) === FALSE);

		$transactionsTime = [];

		if($cTransactionRemaining->notEmpty()) {

			$cPaymentOther = $cPayment->find(fn($ePayment) => (
				in_array($ePayment['id'], $paymentsMarketSale, TRUE) === FALSE and
				in_array($ePayment['id'], $paymentsTaken, TRUE) === FALSE
			));

			$cPaymentMarketSaleRemaining = $cPaymentMarketSale->find(fn($ePayment) => in_array($ePayment['id'], $paymentsTaken, TRUE) === FALSE);

			$transactionsById = [];

			foreach($cTransactionRemaining as $eTransaction) {
				$transactionsById[$eTransaction['id']] = $eTransaction;
			}

			foreach(self::getSameDayTimePairs($cTransactionRemaining, $cPaymentMarketSaleRemaining, $cPaymentOther, self::getSameDayGapMax()) as $transactionId => $ePayment) {
				$pairs[] = [$transactionsById[$transactionId], $ePayment];
				$transactionsTime[] = $transactionId;
				$paymentsTaken[] = $ePayment['id'];
			}

		}

		$transactionsWithCandidate = self::getTransactionsWithCandidate(
			$cTransaction,
			$cPayment->find(fn($ePayment) => in_array($ePayment['id'], $paymentsTaken, TRUE) === FALSE),
			$cPaymentMarketSale->find(fn($ePayment) => in_array($ePayment['id'], $paymentsTaken, TRUE) === FALSE)
		);

		return ['pairs' => $pairs, 'transactionsTime' => $transactionsTime, 'transactionsWithCandidate' => $transactionsWithCandidate];

	}

	/**
	 * Les transactions qu'au moins un règlement resté libre après les deux passes pourrait payer : même jour, et
	 * même montant ou, pour une vente de caisse, montant dans l'écart admis par la passe horaire. Un règlement
	 * déjà attribué à une voisine ne laisse aucun doute sur une transaction.
	 */
	private static function getTransactionsWithCandidate(\Collection $cTransaction, \Collection $cPayment, \Collection $cPaymentMarketSale): array {

		$keys = [];

		foreach($cPayment as $ePayment) {
			foreach(self::getPaymentDays($ePayment) as $day) {
				$keys[self::getSameDayKey($day, $ePayment['amountIncludingVat'])] = TRUE;
			}
		}

		$gapMax = self::getSameDayGapMax();
		$transactions = [];

		foreach($cTransaction as $eTransaction) {

			$day = substr($eTransaction['date'], 0, 10);

			if(isset($keys[self::getSameDayKey($day, $eTransaction['amount'])])) {
				$transactions[] = $eTransaction['id'];
				continue;
			}

			foreach($cPaymentMarketSale as $ePayment) {

				if(self::isSameDayCandidate($eTransaction, $ePayment, $gapMax)) {
					$transactions[] = $eTransaction['id'];
					break;
				}

			}

		}

		return $transactions;

	}

	public static function getPaymentsWithCandidate(\Collection $cPayment, \Collection $cTransaction): array {

		return array_keys(self::getTransactionCandidates($cPayment, $cTransaction));

	}

	/**
	 * @return array<int, Transaction[]> id de règlement vers ses transactions candidates, sans les règlements qui n'en ont aucune
	 */
	public static function getTransactionCandidates(\Collection $cPayment, \Collection $cTransaction): array {

		$gapMax = self::getSameDayGapMax();
		$candidates = [];

		foreach($cPayment as $ePayment) {

			foreach($cTransaction as $eTransaction) {

				if(self::isSameDayCandidate($eTransaction, $ePayment, $gapMax)) {
					$candidates[$ePayment['id']][] = $eTransaction;
				}

			}

		}

		return $candidates;

	}

	private static function isSameDayCandidate(Transaction $eTransaction, \payment\Payment $ePayment, float $gapMax): bool {

		return (
			in_array(substr($eTransaction['date'], 0, 10), self::getPaymentDays($ePayment), TRUE) and
			round(abs($eTransaction['amount'] - $ePayment['amountIncludingVat']), 2) <= $gapMax
		);

	}

	/**
	 * Une transaction dont l'utilisateur a annulé le rapprochement, et la vente qu'il a écartée, ne se
	 * rapprochent plus qu'à la main. Le couple qui les porte tombe après les deux passes, et non ses éléments
	 * avant : ils y maintiennent le doute, sans quoi une voisine du même montant prendrait leur place.
	 */
	private static function excludeCanceled(array $pairs, Register $eRegister = new Register()): array {

		$paymentsCanceled = self::getCanceledPaymentIds($eRegister, array_map(fn(array $pair) => $pair[1]['id'], $pairs));

		return array_values(array_filter($pairs, fn(array $pair) => (
			$pair[0]['reconciliation'] !== Transaction::CANCELED and
			in_array($pair[1]['id'], $paymentsCanceled, TRUE) === FALSE
		)));

	}

	private static function getCanceledPaymentIds(Register $eRegister, array $payments): array {

		if($payments === [] or \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return [];
		}

		return Transaction::model()
			->select(['canceledPayment'])
			->whereRegister($eRegister, if: $eRegister->notEmpty())
			->whereCanceledPayment('IN', $payments)
			->getCollection()
			->getColumnCollection('canceledPayment')
			->getIds();

	}

	/**
	 * Les rapprochements par l'heure ou en « Carte bancaire » encore annulables, chacun avec le règlement de la
	 * vente qui lui est rapprochée, lu en seconde requête sur la base commune. Une transaction dont le règlement ne revient
	 * pas est écartée : sans lui, il n'y a rien à rendre à la caisse.
	 */
	public static function getAutomaticReconciled(Register $eRegister): \Collection {

		$transactions = self::getAutomaticReconciledIds($eRegister);

		if($transactions === []) {
			return new \Collection();
		}

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereId('IN', $transactions)
			->sort(['date' => SORT_DESC])
			->getCollection();

		$cPayment = \payment\Payment::model()
			->select([
				'id', 'amountIncludingVat', 'createdAt', 'method',
				'sale' => ['id', 'profile', 'document', 'priceExcludingVat', 'preparationStatus', 'compositionEndAt', 'deliveredAt']
			])
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $cTransaction->getColumnCollection('payment'))
			->getCollection(index: 'id');

		$cTransaction = $cTransaction->find(fn($eTransaction) => $cPayment->offsetExists($eTransaction['payment']['id']));

		foreach($cTransaction as $eTransaction) {

			$eTransaction['payment'] = $cPayment[$eTransaction['payment']['id']];
			$eTransaction['gap'] = round($eTransaction->getSignedAmount() - $eTransaction['payment']['amountIncludingVat'], 2);

		}

		return $cTransaction;

	}

	/**
	 * Une ligne sortie du brouillard est entrée dans la comptabilité : le rapprochement qui l'a écrite ne
	 * s'annule plus.
	 */
	private static function getAutomaticReconciledIds(Register $eRegister): array {

		return Transaction::model()
			->select(['id'])
			->join(Cash::model(), 'm1.id = m2.transaction AND m2.register = '.$eRegister['id'].' AND m2.status NOT IN ('.Cash::model()->format(Cash::DRAFT).', '.Cash::model()->format(Cash::DELETED).')', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.register', $eRegister)
			->where('m1.status', Transaction::RECONCILED)
			// Une transaction d'un groupe ne paie qu'une part de son règlement : l'écart se lirait contre le règlement entier
			->where('m1.reconciliation', 'IN', array_values(array_diff(CashSetting::RECONCILIATIONS_CANCELABLE, [Transaction::GROUP])))
			->getCollection()
			->getIds();

	}

	/**
	 * Annule un rapprochement par l'heure ou en « Carte bancaire » : ses lignes du brouillard sont supprimées,
	 * le règlement de la vente revient en attente, et la transaction avec lui, qui ne se rapprochera plus
	 * qu'à la main. Un rapprochement par la somme se défait avec tout son découpage (`cancelSum()`), un rapprochement
	 * de plusieurs transactions avec toutes (`cancelGroup()`).
	 *
	 * `CashLib::delete()` est appelé sans passer par `acceptDelete()`, qui refuse les lignes d'un cahier lié
	 * pour ne pas laisser une transaction rapprochée sans ligne : ici, elle revient en attente.
	 */
	public static function cancelReconciliation(Transaction $e): void {

		Transaction::model()->beginTransaction();

			// Relu dans la transaction : une validation du brouillard depuis l'affichage fige le rapprochement,
			// et `CashLib::delete()` ne supprimerait alors qu'une partie des lignes
			Transaction::model()
				->select('status', 'reconciliation', 'payment', 'register')
				->get($e);

			$cCash = Cash::model()
				->select(Cash::getSelection())
				->whereRegister($e['register'])
				->whereTransaction($e)
				->whereStatus('!=', Cash::DELETED)
				->getCollection();

			$e['cCash'] = $cCash;

			if($e->acceptCancelReconciliation() === FALSE) {
				Transaction::model()->rollBack();
				throw new \NotExpectedAction('Transaction #'.$e['id'].' reconciliation cannot be canceled');
			}

			if($e['reconciliation'] === Transaction::GROUP) {

				$cTransactionGroup = self::getGroupCancelable($e);

				// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
				if($cTransactionGroup->empty()) {
					Transaction::model()->commit();
					throw new \NotExpectedAction('Transaction #'.$e['id'].' group reconciliation cannot be canceled');
				}

				try {
					self::cancelGroup($cTransactionGroup);
				} catch(\Exception $exception) {
					Transaction::model()->rollBack();
					throw $exception;
				}

				Transaction::model()->commit();

				return;

			}

			if($e['reconciliation'] === Transaction::SUM) {

				try {
					self::cancelSum($e);
				} catch(\Exception $exception) {
					Transaction::model()->rollBack();
					throw $exception;
				}

				Transaction::model()->commit();

				return;

			}

			if($cCash->notEmpty()) {
				CashLib::delete($cCash->first());
			}

			$e['canceledPayment'] = $e['payment'];
			$e['payment'] = NULL;
			$e['source'] = NULL;
			$e['sale'] = NULL;
			$e['status'] = Transaction::WAITING;
			$e['reconciliation'] = Transaction::CANCELED;

			self::update($e, ['canceledPayment', 'payment', 'source', 'sale', 'status', 'reconciliation']);

		Transaction::model()->commit();

	}

	/**
	 * Annule le découpage d'un règlement par la somme (`reconciliateWaitingBySum()`) : toutes les transactions du
	 * découpage reviennent en attente, et la vente retrouve un seul règlement du même montant à leur place. Défaire une
	 * seule transaction laisserait un règlement de quelques euros que rien ne distingue d'une vente saisie ainsi.
	 *
	 * Le règlement recréé est celui que les transactions ont écarté (`canceledPayment`) : ni lui ni elles ne se
	 * rapprochent plus qu'à la main.
	 */
	private static function cancelSum(Transaction $e): void {

		$ePayment = \payment\Payment::model()
			->select(['sale'])
			->whereId($e['payment'])
			->get();

		if($ePayment->empty() or $ePayment['sale']->empty()) {
			throw new \NotExpectedAction('Transaction #'.$e['id'].' has no sale to give its payment back to');
		}

		$eSale = \selling\SaleLib::getById($ePayment['sale']['id']);

		$cPaymentSale = \payment\PaymentTransactionLib::getAll($eSale, index: 'id');

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($e['register'])
			->whereStatus(Transaction::RECONCILED)
			->whereReconciliation(Transaction::SUM)
			->wherePayment('IN', $cPaymentSale)
			->option('for-update')
			->getCollection();

		$cCash = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($e['register'])
			->whereTransaction('IN', $cTransaction)
			->whereStatus('!=', Cash::DELETED)
			->getCollection();

		$cPaymentSplit = new \Collection();

		foreach($cTransaction as $eTransaction) {

			$eTransaction['cCash'] = $cCash->find(fn($eCash) => $eCash['transaction']->is($eTransaction));

			$ePaymentSplit = $cPaymentSale[$eTransaction['payment']['id']];

			if($eTransaction->acceptCancelSum($ePaymentSplit) === FALSE) {
				throw new \NotExpectedAction('Transaction #'.$eTransaction['id'].' reconciliation cannot be canceled');
			}

			$cPaymentSplit[$ePaymentSplit['id']] = $ePaymentSplit;

		}

		foreach($cTransaction as $eTransaction) {

			if($eTransaction['cCash']->notEmpty()) {
				CashLib::delete($eTransaction['cCash']->first());
			}

			$eTransaction['payment'] = NULL;
			$eTransaction['source'] = NULL;
			$eTransaction['sale'] = NULL;
			$eTransaction['status'] = Transaction::WAITING;
			$eTransaction['reconciliation'] = Transaction::CANCELED;

			self::update($eTransaction, ['payment', 'source', 'sale', 'status', 'reconciliation']);

		}

		// Un règlement qui porte un identifiant SumUp ne se remplace pas (`Payment::acceptReplace()`) : il le perd
		// d'abord, pour que `replaceCollection()` le retire
		foreach($cPaymentSplit as $ePaymentSplit) {
			\payment\PaymentLib::dissociateExternalId($ePaymentSplit);
		}

		$ePaymentSplitFirst = $cPaymentSplit->first();

		$ePaymentTotal = new \payment\Payment([
			'method' => $ePaymentSplitFirst['method'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => round($cPaymentSplit->sum('amountIncludingVat'), 2),
			'paidAt' => $ePaymentSplitFirst['paidAt'],
			'externalId' => NULL,
		]);

		$cPayment = $cPaymentSale->find(fn($ePaymentSale) => (
			$cPaymentSplit->offsetExists($ePaymentSale['id']) === FALSE and
			$ePaymentSale->acceptReplace()
		));

		$cPayment[] = $ePaymentTotal;

		\payment\PaymentTransactionLib::replaceCollection($eSale, $cPayment);

		// `replaceCollection()` garde sans rien dire un règlement qu'elle ne peut pas remplacer : la vente serait alors
		// payée deux fois, par ce qui reste du découpage et par le règlement recréé
		$cPaymentLeft = \payment\PaymentTransactionLib::getAll($eSale, index: 'id');

		if(
			$ePaymentTotal->exists() === FALSE or
			$cPaymentSplit->find(fn($ePaymentSplit) => $cPaymentLeft->offsetExists($ePaymentSplit['id']))->notEmpty()
		) {
			throw new \NotExpectedAction('Sale #'.$eSale['id'].' could not get its payment back');
		}

		foreach($cTransaction as $eTransaction) {

			$eTransaction['canceledPayment'] = $ePaymentTotal;

			self::update($eTransaction, ['canceledPayment']);

		}

	}

	/**
	 * Les transactions du groupe de `$e`, relues sous verrou avec leurs lignes, vide si l'une d'elles a une ligne sortie du
	 * brouillard : le groupe ne s'annule qu'en entier.
	 */
	private static function getGroupCancelable(Transaction $e): \Collection {

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($e['register'])
			->whereStatus(Transaction::RECONCILED)
			->whereReconciliation(Transaction::GROUP)
			->wherePayment($e['payment'])
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		$cCash = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($e['register'])
			->whereTransaction('IN', $cTransaction)
			->whereStatus('!=', Cash::DELETED)
			->getCollection();

		foreach($cTransaction as $eTransaction) {

			$eTransaction['cCash'] = $cCash->find(fn($eCash) => $eCash['transaction']->is($eTransaction));

			if($eTransaction->acceptCancelReconciliation() === FALSE) {
				return new \Collection();
			}

		}

		return $cTransaction;

	}

	/**
	 * Annule un rapprochement de plusieurs transactions (`reconciliateGroup()`), depuis n'importe laquelle : toutes
	 * reviennent en attente et ne se rapprochent plus du règlement qu'à la main (`canceledPayment`). Leurs lignes du
	 * brouillard, la vente, l'écart et les frais, sont supprimées, et la suppression de la ligne de la vente remet le
	 * règlement en attente (`CashLib::restoreLinked()`). Défaire une seule transaction laisserait la vente portée par
	 * une somme qui ne la paie plus.
	 */
	private static function cancelGroup(\Collection $cTransaction): void {

		foreach($cTransaction as $eTransaction) {

			if($eTransaction['cCash']->notEmpty()) {
				CashLib::delete($eTransaction['cCash']->first());
			}

			$eTransaction['canceledPayment'] = $eTransaction['payment'];
			$eTransaction['payment'] = NULL;
			$eTransaction['source'] = NULL;
			$eTransaction['sale'] = NULL;
			$eTransaction['status'] = Transaction::WAITING;
			$eTransaction['reconciliation'] = Transaction::CANCELED;

			self::update($eTransaction, ['canceledPayment', 'payment', 'source', 'sale', 'status', 'reconciliation']);

		}

	}

	public static function getWaitingPartnerCredits(Register $eRegister): \Collection {

		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereType(Transaction::CREDIT)
			->whereSource(NULL)
			->whereDate('>', date('Y-m-d H:i:s', \Clock::shift('- '.CashSetting::PARTNER_RECONCILIATION_DELAY)))
			->sort(['date' => SORT_ASC])
			->getCollection();

	}

	public static function getSameDayGapMax(): float {
		return min(CashSetting::PARTNER_RECONCILIATION_GAP_MAX, (float)\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']);
	}

	/**
	 * Une vente « carte en ligne » porte l'identifiant Stripe de son paiement : un montant différent ne la désigne pas.
	 */
	public static function getManualGapMax(?string $partner, \payment\Method $eMethod): float {

		return match($partner) {
			Import::SUMUP => CashSetting::PARTNER_MANUAL_GAP_MAX,
			Import::STRIPE => $eMethod->is(self::getCardFallbackMethod($partner)) ? CashSetting::PARTNER_MANUAL_GAP_MAX : 0.0,
			NULL => 0.0,
		};

	}

	/**
	 * Le mode « Carte bancaire », où cherche une transaction qu'aucun règlement du mode du cahier ne paie : le
	 * vendeur ne peut pas choisir le mode d'un partenaire à la main, et le rapprochement ne réécrit jamais le mode
	 * d'un règlement.
	 * Un mode désactivé sert encore de repli (décidé le 21/09) : une structure qui passe à SumUp désactive
	 * souvent son ancien mode carte, et ce sont justement ses ventes d'avant la bascule que le cahier reprend.
	 */
	private static function getCardFallbackMethod(?string $partner): \payment\Method {

		if($partner === NULL) {
			return new \payment\Method();
		}

		return \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CARD);

	}

	/**
	 * Le règlement d'une vente de caisse que le marché n'a pas vue payée et livrée compte pour l'unicité, mais
	 * ne se rapproche jamais sans intervention : c'est un panier abandonné, que `reconciliate()` passerait payé.
	 */
	private static function getSameDayExactPairs(\Collection $cTransaction, \Collection $cPayment, array $paymentsMarketSale): array {

		$transactions = [];

		foreach($cTransaction as $eTransaction) {
			$transactions[self::getSameDayKey(substr($eTransaction['date'], 0, 10), $eTransaction['amount'])][] = $eTransaction;
		}

		$payments = [];

		foreach($cPayment as $ePayment) {
			foreach(self::getPaymentDays($ePayment) as $day) {
				$payments[self::getSameDayKey($day, $ePayment['amountIncludingVat'])][] = $ePayment;
			}
		}

		$pairs = [];

		foreach($transactions as $key => $list) {

			if(count($list) !== 1 or count($payments[$key] ?? []) !== 1) {
				continue;
			}

			$ePayment = $payments[$key][0];

			if(
				$ePayment['sale']->notEmpty() and
				$ePayment['sale']->isMarketSale() and
				in_array($ePayment['id'], $paymentsMarketSale, TRUE) === FALSE
			) {
				continue;
			}

			$pairs[] = [$list[0], $ePayment];

		}

		// Un règlement seul de son montant à sa date de paiement et à sa date de livraison irait à deux transactions
		$payments = array_count_values(array_map(fn(array $pair) => $pair[1]['id'], $pairs));

		return array_values(array_filter($pairs, fn(array $pair) => $payments[$pair[1]['id']] === 1));

	}

	/**
	 * Apparie à l'heure des paiements SumUp et des ventes de caisse du même jour, sans aucun doute.
	 *
	 * La marge se mesure sur tous les candidats du jour dans l'écart de montant, y compris ceux au-delà de
	 * `PARTNER_RECONCILIATION_TIME_MAX` : une vente à 290 s n'est pas sûre quand une autre attend à 301 s. Une
	 * vente hors de l'écart de montant ne concourt pas : son montant la départage déjà.
	 *
	 * Une transaction écartée parce qu'un autre règlement du jour porte son montant exact concourt tout de
	 * même pour les ventes proches d'elle : sans quoi une transaction voisine prendrait la vente qui lui
	 * revient peut-être.
	 *
	 * @return array [id de transaction => Payment]
	 */
	public static function getSameDayTimePairs(\Collection $cTransaction, \Collection $cPaymentMarketSale, \Collection $cPaymentOther, float $gapMax): array {

		$doubts = [];

		foreach($cPaymentOther as $ePayment) {
			foreach(self::getPaymentDays($ePayment) as $day) {
				$doubts[self::getSameDayKey($day, $ePayment['amountIncludingVat'])] = TRUE;
			}
		}

		$delaysByTransaction = [];
		$delaysByPayment = [];
		$paymentsById = [];

		foreach($cTransaction as $eTransaction) {

			$time = strtotime($eTransaction['date']);

			foreach($cPaymentMarketSale as $ePayment) {

				if(self::isSameDayCandidate($eTransaction, $ePayment, $gapMax) === FALSE) {
					continue;
				}

				$delay = abs(strtotime($ePayment['createdAt']) - $time);

				$delaysByTransaction[$eTransaction['id']][$ePayment['id']] = $delay;
				$delaysByPayment[$ePayment['id']][$eTransaction['id']] = $delay;
				$paymentsById[$ePayment['id']] = $ePayment;

			}

		}

		$pairs = [];

		foreach($cTransaction as $eTransaction) {

			if(
				isset($delaysByTransaction[$eTransaction['id']]) === FALSE or
				isset($doubts[self::getSameDayKey(substr($eTransaction['date'], 0, 10), $eTransaction['amount'])])
			) {
				continue;
			}

			$paymentId = self::getClosestWithMargin($delaysByTransaction[$eTransaction['id']]);

			if(
				$paymentId !== NULL and
				self::getClosestWithMargin($delaysByPayment[$paymentId]) === $eTransaction['id']
			) {
				$pairs[$eTransaction['id']] = $paymentsById[$paymentId];
			}

		}

		return $pairs;

	}

	private static function getClosestWithMargin(array $delays): ?int {

		asort($delays);

		$closest = array_key_first($delays);
		$next = array_slice($delays, 1, 1, TRUE);

		if(
			$delays[$closest] > CashSetting::PARTNER_RECONCILIATION_TIME_MAX or
			($next !== [] and current($next) - $delays[$closest] < CashSetting::PARTNER_RECONCILIATION_TIME_MARGIN)
		) {
			return NULL;
		}

		return $closest;

	}

	/**
	 * Les remboursements restés en attente dont l'avoir existe désormais.
	 *
	 * Symétrique de `reconciliateWaitingByPayment()`, qui ne prend que les charges : un remboursement
	 * ne porte pas de payment_intent, et sa résolution ne joue qu'une fois, à son import. L'avoir, lui,
	 * est presque toujours créé après — au moment où l'utilisateur voit le cahier le réclamer.
	 *
	 * `reconciliateRefundByCreditNote()` couvre déjà l'avoir créé depuis l'écran de la vente ; cette
	 * passe reprend tous les autres chemins, dont l'avoir importé ou saisi ailleurs. Elle reprend de même le
	 * remboursement d'une recharge de cagnotte, dont le débit s'écrit à la relecture des remboursements SumUp.
	 *
	 * Un remboursement sans parent n'a pas de charge d'origine, donc aucune vente sur laquelle
	 * chercher : il n'y a rien à rejouer pour lui.
	 */
	public static function reconciliateWaitingRefunds(Register $eRegister): int {

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereType(Transaction::DEBIT)
			// Un débit du grand livre (frais, litige, à classer) porte aussi un parent sans être un remboursement
			->whereSource(NULL)
			->whereParent('!=', NULL)
			->sort(['date' => SORT_ASC])
			->getCollection();

		$reconciled = 0;

		foreach($cTransaction as $eTransaction) {

			$eTransactionOrigin = self::getById($eTransaction['parent']['id']);

			$reconciliated = FALSE;

			// La ligne de caisse suit dans la passe d'après, comme pour tout rapprochement
			$written = self::runIsolated(
				'cash\Transaction::reconciliateWaitingRefunds',
				['transaction' => $eTransaction['id']],
				function() use ($eTransaction, $eTransactionOrigin, &$reconciliated) {
					$reconciliated = self::reconciliateRefund($eTransaction, $eTransactionOrigin);
				}
			);

			if($written and $reconciliated) {
				$reconciled++;
			}

		}

		return $reconciled;

	}

	/**
	 * Les versements restés en attente dont le mouvement bancaire existe désormais.
	 *
	 * Symétrique de `reconciliateWaitingByPayment()` pour les versements : leur rapprochement ne joue
	 * qu'une fois, à leur import (`createFromPayout()`), et un versement déjà connu n'est jamais
	 * rejoué — les imports suivants le voient en déjà importé. Or le mouvement bancaire arrive souvent
	 * après : la banque met quelques jours à le publier, et l'import qui l'apporte ne touche pas au
	 * cahier de caisse. Sans cette passe, le versement attendrait un rapprochement manuel.
	 *
	 * Même prudence qu'à l'import : on ne rapproche que lorsqu'un seul mouvement bancaire convient,
	 * sinon on laisse l'utilisateur trancher depuis le cahier.
	 */
	public static function reconciliateWaitingPayouts(Register $eRegister): int {

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereSource(Transaction::BANK_CASHFLOW)
			->whereCashflow(NULL)
			->sort(['date' => SORT_ASC])
			->getCollection();

		$reconciled = 0;

		foreach($cTransaction as $eTransaction) {

			$reconciliated = FALSE;

			// La ligne de caisse suit dans la passe d'après, comme pour tout rapprochement
			$written = self::runIsolated(
				'cash\Transaction::reconciliateWaitingPayouts',
				['transaction' => $eTransaction['id']],
				function() use ($eTransaction, &$reconciliated) {
					$reconciliated = self::reconciliatePayoutByCashflow($eTransaction);
				}
			);

			if($written and $reconciliated) {
				$reconciled++;
			}

		}

		return $reconciled;

	}

	/**
	 * Les versements soldés par une saisie à la main dont le mouvement bancaire est désormais libre.
	 *
	 * Un versement qui ne trouve pas son mouvement (pas encore publié par la banque, ou déjà rapproché
	 * d'une ligne d'un autre cahier) se solde à la main par une ligne BANK_MANUAL, sans mouvement.
	 * Quand le mouvement arrive ou se libère, `reconciliateWaitingPayouts()` ne le voit pas, le
	 * versement n'étant plus en attente : il restait proposé comme un versement absent du cahier, et
	 * l'y importer écrivait le versement une seconde fois (cahiers SumUp de deux structures, les 23
	 * et 24/09/2026).
	 *
	 * Même prudence qu'à l'import : on ne rattache que lorsqu'un seul mouvement convient.
	 */
	public static function reconciliateManualPayouts(Register $eRegister): int {

		$reconciled = 0;

		foreach(self::getManualPayoutsReconciliable($eRegister) as $eCash) {

			$written = self::runIsolated(
				'cash\Transaction::reconciliateManualPayouts',
				['cash' => $eCash['id']],
				fn() => SuggestionLib::associateExisting($eCash, $eCash['eCashflowCandidate'])
			);

			if($written) {
				$reconciled++;
			}

		}

		return $reconciled;

	}

	/**
	 * Les lignes saisies à la main pour solder un versement auxquelles un seul mouvement bancaire
	 * correspond, posé sous `eCashflowCandidate`.
	 */
	public static function getManualPayoutsReconciliable(Register $eRegister): \Collection {

		$select = Cash::getSelection();
		$select['transaction'] = ['type', 'amount', 'date'];

		$cCash = Cash::model()
			->select($select)
			->join(Transaction::model(), 'm1.transaction = m2.id')
			->where('m1.register', $eRegister)
			->where('m1.source', Cash::BANK_MANUAL)
			->where('m1.cashflow', NULL)
			->where('m1.status', '!=', Cash::DELETED)
			->where('m2.cashflow', NULL)
			->sort(['m1.date' => SORT_ASC])
			->getCollection();

		foreach($cCash as $eCash) {

			$cCashflow = self::getCashflowsForPayout($eCash['transaction']);

			$eCash['eCashflowCandidate'] = ($cCashflow->count() === 1) ? $cCashflow->first() : new \bank\Cashflow();

		}

		return $cCash->find(fn($eCash) => $eCash['eCashflowCandidate']->notEmpty());

	}

	/**
	 * Borne une lecture des versements aux versements soldés à la main : rapprochés, puisqu'une ligne
	 * de caisse les porte, et sans mouvement bancaire.
	 */
	public static function applyManualPayout(TransactionModel $mTransaction, Register $eRegister): TransactionModel {

		return $mTransaction
			->whereRegister($eRegister)
			->whereSource(Transaction::BANK_CASHFLOW)
			->whereStatus(Transaction::RECONCILED)
			->whereCashflow(NULL);

	}

	/**
	 * Les versements soldés à la main auxquels ce mouvement bancaire peut correspondre.
	 */
	public static function getManualPayoutsByCashflow(Register $eRegister, \bank\Cashflow $eCashflow): \Collection {

		return self::applyPayoutCashflow(self::applyManualPayout(Transaction::model(), $eRegister), $eCashflow)
			->select(Transaction::getSelection())
			->getCollection();

	}

	/**
	 * Les versements qu'un mouvement bancaire peut porter : du sens inverse au sien et du même montant, autour de sa
	 * date (cf. `getCashflowsForPayout()`).
	 */
	private static function applyPayoutCashflow(TransactionModel $mTransaction, \bank\Cashflow $eCashflow): TransactionModel {

		return $mTransaction
			->whereType(match($eCashflow['type']) {
				\bank\Cashflow::CREDIT => Transaction::DEBIT,
				\bank\Cashflow::DEBIT => Transaction::CREDIT,
			})
			->whereAmount(abs((float)$eCashflow['amount']))
			->where('DATE(date) BETWEEN SUBDATE("'.$eCashflow['date'].'", INTERVAL '.CashSetting::PAYOUT_BANK_DAYS.' DAY) AND ADDDATE("'.$eCashflow['date'].'", INTERVAL '.CashSetting::PAYOUT_BANK_DAYS.' DAY)');

	}

	/**
	 * Pose sur un versement soldé à la main le mouvement bancaire que sa ligne de caisse vient de rejoindre.
	 */
	public static function attachCashflow(Transaction $e, \bank\Cashflow $eCashflow): void {

		$e['cashflow'] = $eCashflow;

		self::update($e, ['cashflow']);

	}

	/**
	 * PARTIAL dit « il restait des mouvements déjà connus », ERROR « la fenêtre est à rejouer ».
	 */
	private static function getImportStatus(array $result): string {

		return match(TRUE) {
			$result['failed'] !== [] => Import::ERROR,
			count($result['imported']) === 0 and count($result['alreadyImported']) === 0 => Import::NONE,
			count($result['alreadyImported']) > 0 => Import::PARTIAL,
			default => Import::FULL,
		};

	}

	public static function getByExternalId(Register $eRegister, string $externalId): Transaction {

		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereExternalId($externalId)
			->get();

	}

	/**
	 * Combien de transactions appellent une décision.
	 *
	 * Distinct de `getWaiting()`, qui rejoue pour chacune la résolution du rapprochement : ce
	 * décompte s'affiche sur toutes les pages du cahier, la liste seulement quand elle est dépliée.
	 */
	public static function countWaiting(Register $eRegister): int {

		return Transaction::model()
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->count();

	}

	/**
	 * Date de la plus ancienne transaction encore en attente, NULL s'il n'y en a pas : elle borne
	 * les clôtures possibles, une période close n'acceptant plus aucune écriture.
	 */
	public static function getWaitingDate(Register $eRegister): ?string {

		$eTransaction = Transaction::model()
			->select(['date'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->sort(['date' => SORT_ASC])
			->get();

		return $eTransaction->empty() ? NULL : substr($eTransaction['date'], 0, 10);

	}

	/**
	 * Transactions qui appellent une décision : aucune vente n'a pu être identifiée automatiquement.
	 * Celles dont le document a été identifié sont déjà dans le brouillard, il n'y a rien à en dire.
	 */
	public static function getWaiting(Register $eRegister, array $transactions = []): \Collection {

		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereId('IN', $transactions, if: $transactions !== [])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->sort(['date' => SORT_DESC])
			->getCollection();

		$documents = self::getReconciliableDocumentAmounts($cTransaction->find(fn($eTransaction) => $eTransaction->isFundsMovement() === FALSE));

		$cPaymentMemorized = self::getPaymentsMemorized($cTransaction);
		$cPaymentRequest = self::getRefundRequests($cTransaction);

		foreach($cTransaction as $eTransaction) {

			$eTransaction['ePaymentMemorized'] = ($eTransaction['paymentExternalId'] !== NULL and $cPaymentMemorized->offsetExists($eTransaction['paymentExternalId'])) ?
				$cPaymentMemorized[$eTransaction['paymentExternalId']] :
				new \payment\Payment();
			$eTransaction['eSaleWaitingCreditNote'] = self::getSaleWaitingCreditNote($eTransaction);

			$cPayment = $eTransaction->isFundsMovement() ? new \Collection() : self::getPaymentCandidates($eTransaction, $eTransaction['ePaymentMemorized']);

			$eTransaction['cPaymentCandidate'] = $cPayment;

			$partial = self::getReconciliableMode($eTransaction, $cPayment, $documents);

			$eTransaction['reconciliable'] = ($partial !== NULL);
			$eTransaction['reconciliablePartial'] = ($partial === TRUE);
			$eTransaction['ePaymentProposed'] = self::getProposedPayment($eTransaction, $cPayment, $documents, $cPaymentRequest);

		}

		return $cTransaction;

	}

	/**
	 * Les transactions encore en attente qu'une clôture au $date enfermerait.
	 *
	 * Une période close n'accepte plus aucune écriture : leur montant manquerait définitivement au
	 * cahier, qui s'écarterait du solde réel du compte Stripe sans plus aucun moyen de le corriger.
	 * La clôture leur est donc subordonnée.
	 */
	public static function countWaitingUntil(Register $eRegister, string $date): int {

		// Une transaction est datée à la seconde, la clôture au jour : tout ce qui précède le
		// lendemain de la clôture est dedans
		return Transaction::model()
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereDate('<', date('Y-m-d', strtotime($date.' + 1 DAY')))
			->count();

	}

	/**
	 * Sous quel angle cette transaction a-t-elle quelque chose à se voir proposer : NULL s'il n'y a
	 * rien, FALSE pour un document du montant exact, TRUE pour un règlement partiel. Sans candidat,
	 * le rapprochement manuel n'ouvrirait qu'un écran vide, et l'entrée est masquée dans le cahier.
	 *
	 * Les deux modes sont explorés, le partiel n'étant pas un sur-ensemble de l'exact : un document
	 * déjà réglé en partie n'apparaît que dans le second. Ouvrir l'écran sur le mode qui a trouvé
	 * évite à l'utilisateur de découvrir une liste vide et de deviner qu'une case la remplirait.
	 *
	 * Rien à chercher pour un versement, qui se rapproche d'un mouvement bancaire par son propre
	 * écran, ni pour un transfert, qui n'a aucun document derrière lui.
	 *
	 * Un avoir à créer, lui, n'exclut rien : le remboursement a pu être enregistré autrement, par un
	 * règlement négatif posé sur la vente d'origine, et ce règlement attend d'être rapproché. Les deux
	 * issues cohabitent dans le cahier, c'est à l'utilisateur de choisir la sienne.
	 */
	private static function getReconciliableMode(Transaction $e, \Collection $cPayment, array $documents): ?bool {

		if($e->isFundsMovement()) {
			return NULL;
		}

		// Le `or` court-circuite : un règlement trouvé épargne les trois requêtes sur les documents
		if(
			$cPayment->notEmpty() or
			(self::hasReconciliableDocument($e, $documents) and self::getElementCandidates($e, $e['ePaymentMemorized'], $cPayment, withDead: TRUE)->notEmpty())
		) {
			return FALSE;
		}

		// Un règlement porte un montant figé : le mode partiel ne cherche que des documents
		if(
			$e->acceptPartial() and
			self::hasReconciliableDocument($e, $documents, TRUE) and
			self::getElementCandidates($e, $e['ePaymentMemorized'], new \Collection(), TRUE, withDead: TRUE)->notEmpty()
		) {
			return TRUE;
		}

		return NULL;

	}

	/**
	 * Le règlement de vente que le cahier propose de rapprocher d'un clic : seul candidat du rapprochement
	 * manuel dans le mode du cahier, ou à défaut seul candidat de tout mode, payé, et du jour de la
	 * transaction par sa date de paiement ou par la livraison de la vente.
	 * Un montant égal trouvé un autre jour ne désigne pas une vente, il reste à choisir dans le panneau.
	 * `getProposableIds()` recopie ses deux issues : une condition ajoutée ici qui en ouvre une troisième s'y reporte.
	 */
	private static function getProposedPayment(Transaction $e, \Collection $cPayment, array $documents, \Collection $cPaymentRequest): \payment\Payment {

		$cPaymentRegister = $cPayment->find(fn($ePayment) => $ePayment['method']->is($e['register']['paymentMethod']));
		$cPaymentCandidate = $cPaymentRegister->notEmpty() ? $cPaymentRegister : $cPayment;

		if(
			$cPaymentCandidate->count() !== 1 or
			$cPaymentCandidate->first()['sale']->empty() or
			// Un identifiant exact désigne sa vente sans le secours du jour ni du statut du règlement
			($e['ePaymentMemorized']->empty() and (
				$cPaymentCandidate->first()['status'] !== \payment\Payment::PAID or
				in_array(substr($e['date'], 0, 10), self::getPaymentDays($cPaymentCandidate->first()), TRUE) === FALSE
			)) or
			// L'import rapproche seul le remboursement d'une demande : le proposer à un autre avoir lui ferait prendre sa place
			self::isRefundRequested($e, $cPaymentRequest) or
			(self::hasReconciliableDocument($e, $documents) and self::getElementCandidates($e, $e['ePaymentMemorized'], $cPayment)->notEmpty())
		) {
			return new \payment\Payment();
		}

		$ePayment = $cPaymentCandidate->first();
		$ePayment['gapBeyond'] = (abs($ePayment['gap']) > (float)\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']);

		return $ePayment;

	}

	/**
	 * Pré-filtre de `getReconciliableElements()`, qui reste l'arbitre : les montants qu'un document
	 * de la période attend exactement, et les deux plafonds dont dépend un règlement partiel, lus
	 * une fois pour toute la liste plutôt que trois requêtes par transaction (687 transactions en
	 * attente sur un cahier du parc au 20/09/2026, sur une table de ventes qu'aucun index ne couvre
	 * par le montant).
	 *
	 * Il est volontairement plus large que ce qu'il évite, et doit le rester : sa fenêtre couvre
	 * celles de toutes les transactions, l'exclusion des documents déjà portés par un règlement
	 * candidat n'y est pas reprise, et un document y entre sous ses deux signes, une facture
	 * électronique étant stockée en positif, avoir compris.
	 */
	private static function getReconciliableDocumentAmounts(\Collection $cTransaction): array {

		$documents = ['amounts' => [], 'priceMax' => 0.0, 'remainingMax' => 0.0];

		if($cTransaction->empty()) {
			return $documents;
		}

		$amounts = [];

		foreach($cTransaction as $eTransaction) {
			$amount = $eTransaction->getSignedAmount();
			$amounts[] = $amount;
			$amounts[] = -$amount;
		}

		$dates = $cTransaction->getColumn('date');

		$dateMin = new \Sql('SUBDATE("'.substr(min($dates), 0, 10).'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH)');
		$dateMax = new \Sql('ADDDATE("'.substr(max($dates), 0, 10).'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH)');

		$eStructure = \structure\Structure::getConnected();

		// Une requête est consommée par sa lecture et le modèle est un singleton : chaque famille se
		// redemande plutôt que de se garder pour ses deux lectures
		$models = [
			// `invoice IS NULL` n'est pas repris : son index, croisé avec celui du profil, fait choisir
			// à MySQL une intersection qui lit 4 478 lignes là où la seule fenêtre de dates en lit
			// 4 005 (48 ms contre 7 le 20/09/2026). L'arbitre le pose, lui
			fn() => \selling\Sale::model()
				->whereStructure($eStructure)
				->whereProfile(\selling\Sale::SALE)
				->wherePreparationStatus('IN', CashSetting::SALE_STATUSES)
				->whereDeliveredAt('>=', $dateMin)
				->whereDeliveredAt('<=', $dateMax),
			fn() => \selling\Invoice::model()
				->whereStructure($eStructure)
				->whereStatus(\selling\Invoice::GENERATED)
				->whereInvoicing(NULL)
				->whereDate('>=', $dateMin)
				->whereDate('<=', $dateMax),
			fn() => \invoicing\Invoicing::model()
				->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
				->whereVisible(TRUE)
				->whereDate('>=', $dateMin)
				->whereDate('<=', $dateMax),
		];

		$acceptPartial = $cTransaction->find(fn($eTransaction) => $eTransaction->acceptPartial())->notEmpty();

		foreach($models as $model) {

			$cDocument = $model()
				->select(['id', 'priceIncludingVat'])
				->wherePaymentAmount(NULL)
				->wherePriceIncludingVat('IN', $amounts)
				->getCollection();

			foreach($cDocument as $eDocument) {

				$price = (float)$eDocument['priceIncludingVat'];

				$documents['amounts'][self::getAmountKey($price)] = TRUE;
				$documents['amounts'][self::getAmountKey(-$price)] = TRUE;

			}

			if($acceptPartial === FALSE) {
				continue;
			}

			$eDocumentMax = $model()
				->select([
					'priceMax' => new \Sql('MAX(priceIncludingVat)', 'float'),
					'remainingMax' => new \Sql('MAX(priceIncludingVat - COALESCE(paymentAmount, 0))', 'float'),
				])
				->get();

			$documents['priceMax'] = max($documents['priceMax'], (float)$eDocumentMax['priceMax']);
			$documents['remainingMax'] = max($documents['remainingMax'], (float)$eDocumentMax['remainingMax']);

		}

		return $documents;

	}

	/**
	 * Répond sans requête, à partir de `getReconciliableDocumentAmounts()`.
	 */
	private static function hasReconciliableDocument(Transaction $e, array $documents, bool $partial = FALSE): bool {

		$amount = $e->getSignedAmount();

		// getReconciliableElements() ramène le mode partiel à l'exact sur un montant négatif
		if($partial and $amount > 0) {
			return ($documents['priceMax'] > $amount and $documents['remainingMax'] >= $amount);
		}

		return isset($documents['amounts'][self::getAmountKey($amount)]);

	}

	/**
	 * Un montant en centimes, les clés d'un tableau PHP tronquant un flottant en entier.
	 */
	public static function getAmountKey(float $amount): int {
		return (int)round($amount * 100);
	}

	/**
	 * Parmi les transactions de `getWaiting()`, celles dont la proposition d'un clic se prend sans
	 * choisir : un même règlement proposé à deux transactions n'en règle qu'une, et c'est à
	 * l'utilisateur de dire laquelle (décidé le 19/09). Un rapprochement annulé, par sa transaction ou
	 * par sa vente, ne se reprend qu'à la main ; comme pour `excludeCanceled()`, il tombe après le
	 * comptage et non avant, sa transaction y maintenant le doute sur un règlement qu'elle partage.
	 */
	public static function getProposedExclusive(Register $eRegister, \Collection $cTransaction): \Collection {

		$cTransactionProposed = $cTransaction->find(fn($eTransaction) => (
			$eTransaction['eSaleWaitingCreditNote']->empty() and
			$eTransaction['ePaymentProposed']->notEmpty()
		));

		$proposals = [];

		foreach($cTransactionProposed as $eTransaction) {
			$payment = $eTransaction['ePaymentProposed']['id'];
			$proposals[$payment] = ($proposals[$payment] ?? 0) + 1;
		}

		$paymentsCanceled = self::getCanceledPaymentIds($eRegister, array_keys($proposals));

		return $cTransactionProposed->find(fn($eTransaction) => (
			$proposals[$eTransaction['ePaymentProposed']['id']] === 1 and
			$eTransaction['reconciliation'] !== Transaction::CANCELED and
			in_array($eTransaction['ePaymentProposed']['id'], $paymentsCanceled, TRUE) === FALSE
		));

	}

	/**
	 * Ce que « Confirmer les propositions » rapproche : les propositions exclusives dont l'écart ne dépasse
	 * pas le seuil de la structure, jugées sur toute la file. `getWaiting()` cherche les candidats de chaque
	 * transaction une à une : il ne reçoit que celles que `getProposableIds()` retient, sans requête par transaction.
	 */
	public static function getConfirmable(Register $eRegister): \Collection {

		$transactions = self::getProposableIds($eRegister);

		// `getWaiting()` lit toute la file sur une liste vide
		if($transactions === []) {
			return new \Collection();
		}

		return self::getProposedExclusive($eRegister, self::getWaiting($eRegister, $transactions))
			->find(fn($eTransaction) => $eTransaction['ePaymentProposed']['gapBeyond'] === FALSE);

	}

	/**
	 * Les transactions en attente qui peuvent recevoir une proposition de `getProposedPayment()`, dont
	 * elle recopie les deux issues : un règlement promis, ou un règlement payé qui répond le jour de la
	 * transaction à son montant, à l'écart de `getManualGapMax()` près. C'est un sur-ensemble exact :
	 * toute transaction qui propose un règlement en fait partie, et l'exclusivité s'y juge donc comme sur
	 * toute la file. Les deux méthodes vont ensemble, `SumupReconciliateProposed` vérifie qu'elles
	 * rendent les mêmes propositions.
	 */
	public static function getProposableIds(Register $eRegister): array {

		$cTransaction = Transaction::model()
			->select(['id', 'date', 'amount', 'type', 'partner', 'source', 'paymentExternalId'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->getCollection()
			->find(fn($eTransaction) => $eTransaction->isFundsMovement() === FALSE);

		if($cTransaction->empty()) {
			return [];
		}

		$externalIds = self::getPaymentsMemorized($cTransaction)->getColumn('externalId');

		$days = array_values(array_unique(array_map(fn($date) => substr($date, 0, 10), $cTransaction->getColumn('date'))));

		$cPayment = self::getReconciliablePaymentModel($eRegister->getPartner(), self::getReconciliableMethods($eRegister['paymentMethod'], $eRegister->getPartner()))
			->where('m1.status', \payment\Payment::PAID)
			->where(self::getPaymentDaysCondition($days))
			->getCollection();

		$amountsByDay = [];

		foreach($cPayment as $ePayment) {
			foreach(self::getPaymentDays($ePayment) as $day) {
				$amountsByDay[$day][] = [
					'amount' => self::getAmountKey($ePayment['amountIncludingVat']),
					'gap' => self::getAmountKey(self::getManualGapMax($eRegister->getPartner(), $ePayment['method'])),
				];
			}
		}

		$transactions = [];

		foreach($cTransaction as $eTransaction) {

			$amount = self::getAmountKey($eTransaction->getSignedAmount());

			if(
				in_array($eTransaction['paymentExternalId'], $externalIds, TRUE) or
				array_any($amountsByDay[substr($eTransaction['date'], 0, 10)] ?? [], fn($payment) => abs($payment['amount'] - $amount) <= $payment['gap'])
			) {
				$transactions[] = $eTransaction['id'];
			}

		}

		return $transactions;

	}

	/**
	 * Les transactions en attente du cahier qu'un des règlements décrits pourrait payer : l'un de ses jours, et son
	 * montant à son écart près, au signe près. Le jour et le montant sont croisés sur toute la liste, c'est donc un
	 * sur-ensemble, que l'appelant affine s'il en a besoin. La lecture est bornée par les règlements, jamais par les
	 * transactions en attente, qui s'accumulent quand le terminal sert hors de Ouvretaferme.
	 *
	 * @param array<array{days: string[], amount: float, gap: float}> $payments
	 */
	public static function getWaitingFacing(Register $eRegister, array $payments, array $externalIds = [], ?string $from = NULL): \Collection {

		$conditions = [];

		$byGap = [];

		foreach($payments as $payment) {
			$gap = number_format($payment['gap'], 2, '.', '');
			$byGap[$gap] ??= ['days' => [], 'amounts' => []];
			$byGap[$gap]['days'] = array_merge($byGap[$gap]['days'], $payment['days']);
			$byGap[$gap]['amounts'][] = round(abs($payment['amount']), 2);
		}

		foreach($byGap as $gap => ['days' => $days, 'amounts' => $amounts]) {

			$days = implode(', ', array_map(fn($day) => Transaction::model()->format($day), array_values(array_unique($days))));
			$amounts = implode(' OR ', array_map(fn($amount) => 'ABS(ABS(m1.amount) - '.Transaction::model()->format($amount).') <= '.Transaction::model()->format((float)$gap), array_values(array_unique($amounts))));

			$conditions[] = fn() => $this->where('DATE(m1.date) IN ('.$days.') AND ('.$amounts.')');

		}

		if($externalIds !== []) {
			$conditions[] = fn() => $this->wherePaymentExternalId('IN', $externalIds);
		}

		if($conditions === []) {
			return new \Collection();
		}

		return Transaction::model()
			->select(['id', 'date', 'amount'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereDate('>=', $from, if: $from !== NULL)
			->or(...$conditions)
			->sort(['date' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les transactions déjà rapprochées du cahier tombées l'un des jours donnés, pour l'un des montants donnés, au
	 * signe près. Comme `getWaitingFacing()`, le jour et le montant sont croisés sur toute la liste : l'appelant
	 * retrouve lui-même les paires.
	 *
	 * @param string[] $days
	 * @param float[] $amounts
	 */
	public static function getReconciledFacing(Register $eRegister, array $days, array $amounts): \Collection {

		if($days === [] or $amounts === []) {
			return new \Collection();
		}

		return Transaction::model()
			->select(['id', 'date', 'amount', 'type', 'payment'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::RECONCILED)
			->where('DATE(m1.date) IN ('.implode(', ', array_map(fn($day) => Transaction::model()->format($day), array_values(array_unique($days)))).')')
			->whereAmount('IN', array_values(array_unique(array_map(fn($amount) => round(abs($amount), 2), $amounts))))
			->wherePayment('!=', NULL)
			->sort(['date' => SORT_ASC])
			->getCollection();

	}

	/**
	 * « Confirmer les propositions » : chaque proposition de `getConfirmable()` est prise comme le ferait son bouton, relue
	 * en base au moment du geste plutôt que reçue de l'écran, qui a pu vieillir entre-temps. Chaque
	 * rapprochement s'écrit isolément, puis sa ligne de caisse à part, comme le bouton l'écrit après
	 * lui : une ligne ratée ne défait pas le rapprochement, `importReconciledInCash()` la rattrape.
	 *
	 * @param int $waiting Le nombre de propositions laissées proposées faute de connexion à la plateforme agréée
	 * (`getHeldWithoutConnection()`), que le message dit à côté des rapprochements faits.
	 */
	public static function reconciliateProposed(Register $eRegister, ?int &$waiting = NULL): int {

		$cTransaction = self::getConfirmable($eRegister);

		$transactionsWaiting = self::getHeldWithoutConnection($cTransaction);
		$waiting = count($transactionsWaiting);

		$reconciled = 0;

		foreach($cTransaction as $eTransaction) {

			if(in_array($eTransaction['id'], $transactionsWaiting, TRUE)) {
				continue;
			}

			$ePass = self::getPassByPayment($eTransaction['ePaymentProposed']);

			$written = self::runIsolated(
				'cash\Transaction::reconciliateProposed',
				['transaction' => $eTransaction['id']],
				fn() => self::reconciliate($eTransaction, $eTransaction['ePaymentProposed'], ePass: $ePass, manual: TRUE)
			);

			if($written === FALSE) {
				continue;
			}

			$reconciled++;

			self::runIsolated(
				'cash\Transaction::importInCash',
				['transaction' => $eTransaction['id']],
				fn() => self::importInCash($eTransaction)
			);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_TRANSACTION_RECONCILIATE, $eTransaction);

		}

		return $reconciled;

	}

	/**
	 * Confirmer les propositions est un geste fait à la main, comme le bouton d'une seule (`reconciliate()`, `$manual`) :
	 * une proposition qui constate payé le règlement d'une facture électronique s'y déclare encaissée, ce qui demande une
	 * connexion valide à la plateforme agréée. Sans elle, ces propositions restent proposées et les autres se rapprochent :
	 * la personne se reconnecte, puis confirme celles qui restent (décidé le 2026-12-10).
	 *
	 * `acceptCashed()` se juge sur ses seules colonnes, lues en une requête pour toutes les propositions : la relecture
	 * entière de chaque facture électronique revient à `reconciliate()`, qui la recalcule.
	 *
	 * @return int[] Les transactions laissées proposées, aucune quand la connexion est valide.
	 */
	private static function getHeldWithoutConnection(\Collection $cTransaction): array {

		$invoicings = [];

		foreach($cTransaction as $eTransaction) {

			$ePayment = $eTransaction['ePaymentProposed'];

			if(
				$ePayment['source'] === \payment\Payment::INVOICING and
				$ePayment['status'] !== \payment\Payment::PAID
			) {
				$invoicings[$eTransaction['id']] = $ePayment['invoicing']['id'];
			}

		}

		if($invoicings === []) {
			return [];
		}

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'direction', 'pdpStatus', 'status', 'partner'])
			->whereId('IN', array_values(array_unique($invoicings)))
			->getCollection(index: 'id');

		// Une facture électronique introuvable ne se déclare pas : son rapprochement échoue seul dans la boucle, sans
		// retenir les autres propositions
		$transactions = array_keys(array_filter($invoicings, fn(int $invoicing): bool => (
			$cInvoicing->offsetExists($invoicing) and
			$cInvoicing[$invoicing]->acceptCashed()
		)));

		if($transactions === []) {
			return [];
		}

		try {
			$connected = \invoicing\PlatformLib::isConnected();
		} catch(\invoicing\PlatformUnreachableException) {
			$connected = FALSE;
		}

		return $connected ? [] : $transactions;

	}

	/**
	 * Candidats à un rapprochement manuel : les règlements en ligne du même moyen de paiement
	 * qui n'ont pas pu être appariés automatiquement, faute de payment_intent enregistré, puis sur un
	 * cahier SumUp ceux du mode carte.
	 * Le statut NOT_PAID est accepté : le webhook Stripe a pu ne jamais aboutir.
	 *
	 * Le règlement d'une vente que le cahier n'écrira pas — un brouillon, typiquement — est écarté :
	 * rapproché, il rendrait la transaction irréversiblement rapprochée sans jamais produire de ligne.
	 */
	public static function getReconciliablePayments(Transaction $e, bool $partial = FALSE): \Collection {

		return self::getPaymentCandidates($e, self::getPaymentMemorized($e), $partial);

	}

	/**
	 * Le règlement promis arrive en argument : `getWaiting()` le lit en une fois pour tout le cahier.
	 */
	private static function getPaymentCandidates(Transaction $e, \payment\Payment $ePaymentMemorized, bool $partial = FALSE): \Collection {

		$e->expects(['register' => ['paymentMethod'], 'date', 'amount', 'type']);

		// Un règlement porte un montant figé : il ne peut pas être le règlement partiel d'un document
		if($partial) {
			return new \Collection();
		}

		if($ePaymentMemorized->notEmpty()) {
			return self::getMemorizedCandidates($e, $ePaymentMemorized);
		}

		$cMethod = self::getReconciliableMethods($e['register']['paymentMethod'], $e['register']->getPartner());

		$date = substr($e['date'], 0, 10);

		$cPayment = self::getReconciliablePaymentModel($e['register']->getPartner(), $cMethod)
			->where('m1.amountIncludingVat', $e->getSignedAmount())
			->where('m2.priceIncludingVat', '<', 0, if: $e->isRefund())
			->where('COALESCE(m1.paidAt, m2.deliveredAt) BETWEEN SUBDATE("'.$date.'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH) AND ADDDATE("'.$date.'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH)')
			->sort(new \Sql('ABS(DATEDIFF(COALESCE(m1.paidAt, m2.deliveredAt), "'.$date.'"))'))
			->getCollection();

		$partner = $e['register']->getPartner();
		$cMethodGap = $cMethod->find(fn($eMethod) => self::getManualGapMax($partner, $eMethod) > 0.0);

		if($cMethodGap->notEmpty() and $e->isRefund() === FALSE) {

			// Sans filtre de montant, la tolérance du montant exact (règlement non payé, vente annulée) ferait
			// remonter les paniers abandonnés du marché
			$cPayment->mergeCollection(self::getMarketSalePaymentModel($partner, $cMethodGap)
				->where(self::getPaymentDaysCondition([$date]))
				->where('m1.amountIncludingVat', '!=', $e->getSignedAmount())
				->where('ABS(m1.amountIncludingVat - '.\payment\Payment::model()->format($e->getSignedAmount()).') <= '.\payment\Payment::model()->format(CashSetting::PARTNER_MANUAL_GAP_MAX))
				->getCollection());

		}

		foreach($cPayment as $ePayment) {
			$ePayment['gap'] = round($e->getSignedAmount() - $ePayment['amountIncludingVat'], 2);
		}

		// Parmi les ventes de caisse du jour, la plus probable d'abord : le mode du cahier, le plus petit écart, puis l'heure la plus proche
		if($partner !== NULL) {

			$time = strtotime($e['date']);
			$isOther = fn(\payment\Payment $ePayment) => ($ePayment['method']->is($e['register']['paymentMethod']) === FALSE);

			$cPayment->sort(fn($ePayment1, $ePayment2) => (
				[$isOther($ePayment1), abs($ePayment1['gap']), abs(strtotime($ePayment1['createdAt']) - $time)] <=>
				[$isOther($ePayment2), abs($ePayment2['gap']), abs(strtotime($ePayment2['createdAt']) - $time)]
			));

		}

		return self::excludeReconciliated($cPayment);

	}

	public static function getReconciliableMethods(\payment\Method $eMethod, ?string $partner): \Collection {

		$cMethod = new \Collection([$eMethod]);

		$eMethodCard = self::getCardFallbackMethod($partner);

		if($eMethodCard->notEmpty()) {
			$cMethod[] = $eMethodCard;
		}

		return $cMethod;

	}

	/**
	 * Le jour du premier règlement qu'un cahier du mode donné pourrait rapprocher à partir de $from, NULL s'il
	 * n'y en a aucun. Les marchés ouverts comptent : leurs ventes se rapprocheront à la clôture.
	 */
	public static function getFirstReconciliableDate(\payment\Method $eMethod, string $partner, string $from): ?string {

		$ePayment = self::getReconciliablePaymentModel($partner, self::getReconciliableMethods($eMethod, $partner), withOpenMarkets: TRUE)
			->where('COALESCE(m1.paidAt, m2.deliveredAt) >= '.\payment\Payment::model()->format($from))
			->sort(new \Sql('COALESCE(m1.paidAt, m2.deliveredAt) ASC'))
			->get();

		if($ePayment->empty()) {
			return NULL;
		}

		return $ePayment['paidAt'] ?? $ePayment['sale']['deliveredAt'];

	}

	/**
	 * Les règlements candidats de toutes les transactions données à la fois, bornés à leurs jours et
	 * à leurs montants.
	 */
	private static function getSameDayPayments(?string $partner, \payment\Method $eMethod, \Collection $cTransaction, bool $withOpenMarkets): \Collection {

		$dates = array_values(array_unique(array_map(fn($date) => substr($date, 0, 10), $cTransaction->getColumn('date'))));
		$amounts = array_values(array_unique($cTransaction->getColumn('amount')));

		$cPayment = self::getReconciliablePaymentModel($partner, new \Collection([$eMethod]), $withOpenMarkets)
			->where('m1.amountIncludingVat', 'IN', $amounts)
			->where(self::getPaymentDaysCondition($dates))
			->getCollection();

		return self::excludeReconciliated($cPayment);

	}

	private static function getSameDayKey(string $date, float $amount): string {
		return $date.'|'.number_format($amount, 2, '.', '');
	}

	/**
	 * Un règlement répond au jour où il a été payé comme à celui où sa vente a été livrée :
	 * `PaymentMarketLib::pay()` date une vente de caisse du jour où elle est encaissée, qui peut suivre
	 * de plusieurs jours le marché où le terminal a débité le client.
	 */
	public static function getPaymentDays(\payment\Payment $ePayment): array {

		$days = [$ePayment['paidAt']];

		if($ePayment['sale']->notEmpty()) {
			$days[] = $ePayment['sale']['deliveredAt'];
		}

		return array_values(array_unique(array_filter($days)));

	}

	private static function getPaymentDaysCondition(array $dates): string {

		$list = implode(', ', array_map(fn($date) => \payment\Payment::model()->format($date), $dates));

		return '(m1.paidAt IN ('.$list.') OR m2.deliveredAt IN ('.$list.'))';

	}

	private static function getMarketSalePaymentModel(?string $partner, \Collection $cMethod, bool $withOpenMarkets = FALSE): \ModuleModel {

		return self::getReconciliablePaymentModel($partner, $cMethod, $withOpenMarkets)
			->where('m2.profile', \selling\Sale::SALE_MARKET)
			->where('m2.preparationStatus', \selling\Sale::DELIVERED)
			->where('m1.status', \payment\Payment::PAID);

	}

	private static function getReconciliablePaymentModel(?string $partner, \Collection $cMethod, bool $withOpenMarkets = FALSE): \ModuleModel {

		$mPayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection() + [
				'sale' => \selling\Sale::getSelection(),
			])
			->join(\selling\Sale::model(), 'm1.sale = m2.id', 'LEFT');

		return \payment\PaymentMarketLib::joinMarketHandled($mPayment)
			->where('m1.structure', \structure\Structure::getConnected())
			->where('m1.method', 'IN', $cMethod)
			// Une vente de caisse ne se rapproche qu'une fois son marché clos, qui fige ses règlements :
			// son propre `closed` passe à vrai dès le ticket imprimé, marché encore ouvert.
			// Le pointage n'écrit rien, donc n'attend pas : il compte les ventes de tous les marchés ouverts, que le
			// cahier verra toutes une fois clos, et non du seul marché pointé, qui sortirait « trouvé » à tort
			->where('m2.id IS NULL OR m2.profile != '.\selling\Sale::model()->format(\selling\Sale::SALE_MARKET).' OR m3.closed = 1', if: $withOpenMarkets === FALSE)
			->where('m1.externalId', NULL)
			// Une demande de remboursement ne se rapproche que du remboursement qu'elle a obtenu, et `reconciliate()` la refuserait
			->where('m1.onlineCheckoutId IS NULL OR m1.onlineCheckoutId NOT LIKE '.\payment\Payment::model()->format(\payment\Payment::REFUND_KEY_PREFIX.'%'))
			->where('m1.status', 'IN', [\payment\Payment::PAID, \payment\Payment::NOT_PAID])
			->where('m1.cash', NULL)
			// Un règlement écarté du cahier ne s'y écrirait jamais : rapproché, sa transaction resterait sans ligne
			->where('m1.cashStatus', \payment\Payment::WAITING)
			->where('m1.accountingHash', NULL)
			->where('m1.cashflow', NULL)
			->where('m1.wallet', NULL)
			->or(
				fn() => $this->where('m1.sale', NULL),
				fn() => $this->where('m2.preparationStatus', 'IN', CashSetting::SALE_STATUSES_PARTNER),
			)
			// Une transaction paie une vente de caisse, jamais le règlement groupé de son marché
			->where('m1.sale IS NULL OR m2.profile != '.\selling\Sale::model()->format(\selling\Sale::MARKET), if: $partner !== NULL);

	}

	/**
	 * Retire d'une liste de règlements ceux qu'une transaction du cahier porte déjà, la transaction
	 * donnée exceptée.
	 *
	 * Le règlement vit dans la base commune et la transaction dans celle de la structure : pas
	 * d'anti-jointure possible, les transactions se lisent sur la liste déjà bornée des candidats.
	 */
	private static function excludeReconciliated(\Collection $cPayment, Transaction $eTransactionExcluded = new Transaction()): \Collection {

		if($cPayment->empty() or \structure\Structure::getConnected()->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return $cPayment;
		}

		$mTransaction = Transaction::model()
			->wherePayment('IN', $cPayment);

		if($eTransactionExcluded->notEmpty()) {
			$mTransaction->whereId('!=', $eTransactionExcluded['id']);
		}

		$payments = $mTransaction
			->getColumn('payment')
			->getIds();

		return $cPayment->find(fn($ePayment) => in_array($ePayment['id'], $payments, TRUE) === FALSE);

	}

	public static function countReconciledByPayments(array $payments): int {

		if($payments === []) {
			return 0;
		}

		// Plusieurs transactions rapprochées d'un même règlement le comptent une fois (`reconciliateGroup()`)
		return Transaction::model()
			->select(['payments' => new \Sql('COUNT(DISTINCT m1.payment)', 'int')])
			->wherePayment('IN', $payments)
			->whereStatus(Transaction::RECONCILED)
			->get()['payments'];

	}

	private static function isOpenMarketPayment(\payment\Payment $ePayment): bool {

		if($ePayment->empty() or $ePayment['sale']->empty()) {
			return FALSE;
		}

		return self::isOpenMarketSale(\selling\SaleLib::getById($ePayment['sale']['id'], ['profile', 'marketParent' => ['closed']]));

	}

	private static function isOpenMarketSale(\selling\Sale $eSale): bool {

		return (
			$eSale->notEmpty() and
			$eSale['profile'] === \selling\Sale::SALE_MARKET and
			$eSale['marketParent']['closed'] === FALSE
		);

	}

	/**
	 * Le règlement posté pour un rapprochement manuel, s'il fait partie de ceux que le panneau propose.
	 * L'identifiant vient du POST : sans ce contrôle, n'importe quel règlement, d'une autre structure
	 * compris, serait rapproché.
	 */
	public static function getReconciliablePayment(Transaction $e, int $payment, bool $partial): \payment\Payment {

		return self::getReconciliablePayments($e, $partial)
			->find(fn($ePayment) => $ePayment['id'] === $payment, limit: 1, default: new \payment\Payment());

	}

	/**
	 * Le document posté pour un rapprochement manuel, s'il fait partie de ceux que le panneau propose.
	 * Le rapprochement crée un règlement sur ce document : sans ce contrôle, un POST en créerait un sur
	 * une vente d'une autre structure (`PaymentTransactionLib::createForTransaction()` recopie la
	 * structure du document).
	 */
	public static function getReconciliableElement(Transaction $e, string $source, int $element, bool $partial): \Element {

		$class = match($source) {
			Cash::SELL_SALE => \selling\Sale::class,
			Cash::SELL_INVOICE => \selling\Invoice::class,
			Cash::INVOICING => \invoicing\Invoicing::class,
		};

		$cPayment = self::getReconciliablePayments($e, $partial);

		return self::getReconciliableElements($e, $cPayment, $partial)
			->find(fn($eElement) => ($eElement instanceof $class and $eElement['id'] === $element), limit: 1, default: new $class());

	}

	/**
	 * Documents du montant exact sur lesquels aucun règlement n'a encore été enregistré :
	 * le rapprochement créera le règlement manquant.
	 *
	 * Les factures électroniques rejetées ou refusées en font partie : l'utilisateur les choisit ici à
	 * la main, et rapprochées, elles entrent en comptabilité avec leur règlement.
	 */
	public static function getReconciliableElements(Transaction $e, \Collection $cPayment, bool $partial = FALSE): \Collection {

		return self::getElementCandidates($e, self::getPaymentMemorized($e), $cPayment, $partial, withDead: TRUE);

	}

	/**
	 * @param $withDead Avec les factures électroniques rejetées ou refusées : pour ce que l'utilisateur
	 * choisit à la main, jamais pour ce qui arbitre une proposition d'un clic.
	 */
	private static function getElementCandidates(Transaction $e, \payment\Payment $ePaymentMemorized, \Collection $cPayment, bool $partial = FALSE, bool $withDead = FALSE): \Collection {

		$e->expects(['date', 'amount', 'type']);

		// Une transaction promise ne se rapproche que de son règlement : lui créer un règlement sur un autre
		// document laisserait le sien identifié à vie, hors de toutes les listes du cahier
		if($ePaymentMemorized->notEmpty()) {
			return new \Collection();
		}

		// Un remboursement se rapproche avec un avoir, du montant négatif exact : le solde restant
		// à régler n'a pas de sens ici, le mode partiel est écarté
		$amount = $e->getSignedAmount();
		$partial = ($partial and $amount > 0);

		// Un document déjà porteur d'un règlement est proposé via ce règlement, pas en double
		$excluded = ['sale' => [], 'invoice' => [], 'invoicing' => []];

		foreach($cPayment as $ePayment) {
			foreach($excluded as $key => $ids) {
				if($ePayment[$key]->notEmpty()) {
					$excluded[$key][] = $ePayment[$key]['id'];
				}
			}
		}

		$date = substr($e['date'], 0, 10);
		$dateMin = new \Sql('SUBDATE("'.$date.'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH)');
		$dateMax = new \Sql('ADDDATE("'.$date.'", INTERVAL '.CashSetting::PARTNER_DELAY_RECONCILIATION.' MONTH)');

		$eStructure = \structure\Structure::getConnected();

		$cElement = new \Collection();

		$cElement->mergeCollection(\selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($eStructure)
			->wherePaymentAmount(NULL, if: $partial === FALSE)
			->wherePriceIncludingVat($amount, if: $partial === FALSE)
			->where('priceIncludingVat > '.$amount, if: $partial)
			->where('(priceIncludingVat - COALESCE(paymentAmount, 0)) >= '.$amount, if: $partial)
			->whereProfile(\selling\Sale::SALE)
			// Une souscription d'abonnement est réglée pour son montant entier (`\selling\Sale::acceptPaidAmount()`)
			->wherePass(NULL, if: $partial)
			// Celle d'un abonnement réglé par la cagnotte ne reçoit que ses débits (`\payment\PaymentTransactionLib::acceptAmountAdded()`)
			->where('(m1.pass IS NULL OR NOT '.\preaccounting\SaleLib::getPassWalletSql('m1.pass').')', if: $partial === FALSE)
			->wherePreparationStatus('IN', CashSetting::SALE_STATUSES)
			->whereInvoice(NULL)
			->whereId('NOT IN', $excluded['sale'], if: $excluded['sale'] !== [])
			->whereDeliveredAt('>=', $dateMin)
			->whereDeliveredAt('<=', $dateMax)
			->sort(['deliveredAt' => SORT_DESC])
			->getCollection()
		);

		$cElement->mergeCollection(\selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereStructure($eStructure)
			->wherePaymentAmount(NULL, if: $partial === FALSE)
			->wherePriceIncludingVat($amount, if: $partial === FALSE)
			->where('priceIncludingVat > '.$amount, if: $partial)
			->where('(priceIncludingVat - COALESCE(paymentAmount, 0)) >= '.$amount, if: $partial)
			->whereStatus(\selling\Invoice::GENERATED)
			->whereInvoicing(NULL)
			->whereId('NOT IN', $excluded['invoice'], if: $excluded['invoice'] !== [])
			->whereDate('>=', $dateMin)
			->whereDate('<=', $dateMax)
			->sort(['date' => SORT_DESC])
			->getCollection()
		);

		// Une facture électronique est stockée en positif, avoir compris : c'est le type qui
		// porte le sens, pas le montant
		if($withDead === FALSE) {
			\invoicing\InvoicingLib::whereAlive(\invoicing\Invoicing::model());
		}

		$cElement->mergeCollection(\invoicing\Invoicing::model()
			->select(\invoicing\Invoicing::getSelection())
			->wherePaymentAmount(NULL, if: $partial === FALSE)
			->wherePriceIncludingVat(abs($amount), if: $partial === FALSE)
			->where('priceIncludingVat > '.$amount, if: $partial)
			->where('(priceIncludingVat - COALESCE(paymentAmount, 0)) >= '.$amount, if: $partial)
			->whereType('IN', \invoicing\InvoicingSetting::CREDIT_NOTE_TYPE_CODES, if: $amount < 0)
			->whereType('NOT IN', \invoicing\InvoicingSetting::CREDIT_NOTE_TYPE_CODES, if: $amount > 0)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->whereVisible(TRUE)
			->whereId('NOT IN', $excluded['invoicing'], if: $excluded['invoicing'] !== [])
			->whereDate('>=', $dateMin)
			->whereDate('<=', $dateMax)
			->sort(['date' => SORT_DESC])
			->getCollection()
		);

		// La demande de remboursement d'un avoir n'est pas candidate, donc n'a pas exclu plus haut l'avoir ni sa facture
		if($amount < 0) {
			$cElement = \payment\OnlineRefundLib::excludeRequested($cElement, pendingOnly: FALSE);
		}

		// Les trois familles arrivent triées chacune de son côté : sans ce tri commun, l'ordre de la
		// liste serait celui des `mergeCollection()`, et les documents proches de la transaction se
		// retrouveraient dispersés au milieu de plusieurs mois de candidats du même montant
		$timestamp = strtotime($date);

		return $cElement->sort(fn($eElement1, $eElement2) => (
			abs(strtotime(self::getElementDate($eElement1)) - $timestamp)
			<=>
			abs(strtotime(self::getElementDate($eElement2)) - $timestamp)
		));

	}

	/**
	 * La date à laquelle un document rapprochable est censé avoir été payé, celle que le cahier
	 * affiche et sur laquelle il se compare à la transaction.
	 */
	private static function getElementDate(\Element $eElement): string {

		return match(TRUE) {
			$eElement instanceof \selling\Sale => $eElement['deliveredAt'],
			$eElement instanceof \selling\Invoice, $eElement instanceof \invoicing\Invoicing => $eElement['date'],
		};

	}

	/**
	 * Les candidats d'un rapprochement de plusieurs transactions avec un seul règlement : une vente encaissée en une
	 * fois à la caisse d'un marché, quand le terminal a passé une transaction par client (une structure, 16/08/2026 :
	 * 15 transactions Stripe pour 363,50 €, une vente de caisse réglée 365 € en carte). Aucune passe ne les apparie,
	 * aucun montant ne correspond, et le marché clos ne laisse plus découper son règlement (`acceptSum()`).
	 *
	 * Les transactions sont les crédits en attente du même jour et du même cahier, `$e` comprise, hors de celles qu'un
	 * règlement s'est promises (`excludeMemorized()`). Les règlements sont ceux des ventes de caisse d'un marché clos
	 * du même jour, du mode du cahier ou de la carte de repli, qu'aucune transaction ne porte encore, et dont le montant
	 * couvre `$e` et au moins une autre transaction, à l'écart admis d'une vente de caisse près.
	 *
	 * @return array{0: \Collection, 1: \Collection} les règlements puis les transactions, vides tous deux s'il n'y a rien
	 * à rapprocher
	 */
	public static function getGroupCandidates(Transaction $e): array {

		if($e->acceptReconciliateGroup() === FALSE) {
			return [new \Collection(), new \Collection()];
		}

		$day = substr($e['date'], 0, 10);

		$cTransaction = self::excludeMemorized(self::getGroupTransactions($e['register'], [$day]));

		$cTransactionOther = $cTransaction->find(fn($eTransaction) => $eTransaction->is($e) === FALSE);

		if(
			$cTransactionOther->empty() or
			$cTransactionOther->count() === $cTransaction->count()
		) {
			return [new \Collection(), new \Collection()];
		}

		$amountMin = round($e['amount'] + min($cTransactionOther->getColumn('amount')), 2);

		$cPayment = self::getGroupPayments($e['register'], [$day])
			->find(fn($ePayment) => self::getGroupAmountMax($ePayment) >= $amountMin);

		if($cPayment->empty()) {
			return [new \Collection(), new \Collection()];
		}

		return [$cPayment, $cTransaction];

	}

	/**
	 * Les règlements de vente de caisse que des transactions en attente des jours donnés peuvent payer ensemble, par la
	 * règle de `getGroupCandidates()` lue pour tous les jours à la fois : la file « À traiter » en fait une ligne chacun.
	 * Chaque règlement porte le jour du groupe (`groupDay`), les transactions de ce jour dont `getGroupCandidates()`
	 * retient ce règlement (`groupTransactions`, leurs identifiants, `getGroupCovered()`) et la première d'entre elles,
	 * qui ouvre le panneau (`eTransactionGroup`) : le panneau part toujours d'une transaction, cochée d'office, et les
	 * droits et verrous du rapprochement restent les siens.
	 *
	 * Le coût ne dépend ni du nombre de jours ni du nombre de règlements : une lecture sans règlement, douze avec, treize
	 * au premier appel du processus (mesuré le 14/12/2026 par `\Database::getQueryCount()`, pour 1 et 5 jours, 1 et 2
	 * règlements). Les règlements, leur vente, son client et son marché, ceux qu'une transaction porte déjà, puis les
	 * transactions des jours et leurs règlements mémorisés.
	 *
	 * @param string[] $days
	 */
	public static function getGroupPaymentsByDays(Register $eRegister, array $days): \Collection {

		$days = array_values(array_unique($days));

		if($days === []) {
			return new \Collection();
		}

		$cPayment = self::getGroupPayments($eRegister, $days);

		if($cPayment->empty()) {
			return new \Collection();
		}

		$byDay = [];

		foreach(self::excludeMemorized(self::getGroupTransactions($eRegister, $days)) as $eTransaction) {
			$byDay[substr($eTransaction['date'], 0, 10)][] = $eTransaction;
		}

		$cPaymentGroup = new \Collection();

		foreach($cPayment as $ePayment) {

			foreach(self::getPaymentDays($ePayment) as $day) {

				if(count($byDay[$day] ?? []) < 2) {
					continue;
				}

				$transactionsCovered = self::getGroupCovered($byDay[$day], self::getGroupAmountMax($ePayment));

				if($transactionsCovered !== []) {

					$ePayment['groupDay'] = $day;
					$ePayment['groupTransactions'] = array_map(fn(Transaction $eTransaction) => $eTransaction['id'], $transactionsCovered);
					$ePayment['eTransactionGroup'] = $transactionsCovered[0];

					$cPaymentGroup[$ePayment['id']] = $ePayment;
					break;

				}

			}

		}

		return $cPaymentGroup;

	}

	/**
	 * Les transactions du jour, par heure, qui se groupent avec la plus petite autre sans dépasser `$amountMax` : la
	 * condition de `getGroupCandidates()` pour chacune, celles dont le panneau proposerait le règlement. Aucune, ou au
	 * moins deux : la plus petite autre d'une transaction retenue l'est aussi.
	 *
	 * @param Transaction[] $transactions les transactions du jour, deux au moins
	 * @return Transaction[]
	 */
	private static function getGroupCovered(array $transactions, float $amountMax): array {

		$amounts = array_map(fn(Transaction $eTransaction) => (float)$eTransaction['amount'], $transactions);
		sort($amounts);

		return array_values(array_filter($transactions, function(Transaction $eTransaction) use($amounts, $amountMax) {

			// Les deux plus petits montants du jour le disent, le sien retiré une fois
			$amountOtherMin = (round($amounts[0], 2) === round($eTransaction['amount'], 2)) ? $amounts[1] : $amounts[0];

			return (round($eTransaction['amount'] + $amountOtherMin, 2) <= $amountMax);

		}));

	}

	private static function getGroupTransactions(Register $eRegister, array $days): \Collection {

		sort($days);

		// Une seule plage du premier au dernier jour, puis les jours demandés : les jours d'entre eux ne comptent pas
		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::WAITING)
			->whereType(Transaction::CREDIT)
			->whereSource(NULL)
			->whereDate('BETWEEN', [$days[0].' 00:00:00', $days[array_key_last($days)].' 23:59:59'])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection()
			->find(fn(Transaction $eTransaction) => in_array(substr($eTransaction['date'], 0, 10), $days, TRUE));

	}

	/**
	 * Le mode du cahier puis la carte de repli, comme le rapprochement manuel d'une seule transaction
	 * (`getReconciliableMethods()`) : le rapprochement ne réécrit jamais le mode d'un règlement.
	 */
	private static function getGroupPayments(Register $eRegister, array $days): \Collection {

		$partner = $eRegister->getPartner();

		return self::excludeReconciliated(self::getMarketSalePaymentModel($partner, self::getReconciliableMethods($eRegister['paymentMethod'], $partner))
			->where(self::getPaymentDaysCondition($days))
			->sort(['m1.id' => SORT_ASC])
			->getCollection());

	}

	/**
	 * La somme que les transactions d'un groupe peuvent atteindre : le règlement et l'écart admis d'une vente de caisse,
	 * comme pour une seule transaction (`getManualGapMax()`). En deçà, l'écart va au compte que son montant désigne
	 * (`SuggestionLib::importCreateGap()`).
	 */
	private static function getGroupAmountMax(\payment\Payment $ePayment): float {
		return round($ePayment['amountIncludingVat'] + CashSetting::PARTNER_MANUAL_GAP_MAX, 2);
	}

	/**
	 * L'écart d'un groupe, au signe de celui d'une seule transaction (`getPaymentCandidates()`) : ce que les transactions
	 * ont versé de plus que le règlement, négatif quand elles versent moins.
	 */
	public static function getGroupGap(\payment\Payment $ePayment, \Collection $cTransaction): float {
		return round($cTransaction->sum('amount') - $ePayment['amountIncludingVat'], 2);
	}

	/**
	 * Au moins deux transactions, et pas plus que le règlement et l'écart admis : au-delà, elles paient autre chose que lui.
	 */
	public static function acceptGroup(\payment\Payment $ePayment, \Collection $cTransaction): bool {

		return (
			$cTransaction->count() >= 2 and
			round($cTransaction->sum('amount'), 2) <= self::getGroupAmountMax($ePayment)
		);

	}

	/**
	 * Au livre des recettes, la vente s'écrit au montant du règlement et l'écart négatif part en dépense, qui ne réduit pas
	 * les recettes retenues (CGI, art. 64 bis, I : les sommes encaissées) : la recette dépasserait l'encaissé de tout
	 * l'écart. Il ne va donc pas au-delà de l'écart maximum réglé par la structure. En comptabilité, l'écart au-delà va au
	 * compte d'attente, que la structure solde (`AccountLib::getGapAccountNumber()`).
	 */
	public static function acceptGroupGap(\payment\Payment $ePayment, \Collection $cTransaction, bool $isCashReceipts): bool {

		return (
			$isCashReceipts === FALSE or
			self::getGroupGap($ePayment, $cTransaction) >= -self::getGroupGapMax()
		);

	}

	public static function getGroupGapMax(): float {
		return (float)\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];
	}

	/**
	 * Rapproche du règlement choisi les transactions cochées, qui le paient ensemble : chacune porte le règlement et la
	 * marque `GROUP`, et la première importée portera au cahier la ligne de la vente, l'écart et ses frais, les autres
	 * leurs frais (`SuggestionLib::import()`). La vente et le règlement restent tels que la clôture du marché les a figés.
	 *
	 * Le règlement et les transactions postés se cherchent parmi les candidats du panneau (`getGroupCandidates()`), la
	 * transaction du panneau comprise, puis se relisent sous verrou dans la transaction qui écrit, comme le découpage par
	 * la somme (`reconciliateBySum()`).
	 *
	 * @param int[] $transactions
	 * @return Transaction la tête du groupe, la première importée
	 */
	public static function reconciliateGroup(Transaction $e, int $payment, array $transactions): Transaction {

		[$cPaymentCandidate, $cTransactionCandidate] = self::getGroupCandidates($e);

		$ePayment = $cPaymentCandidate->find(fn($ePayment) => $ePayment['id'] === $payment, limit: 1, default: new \payment\Payment());

		$transactions = array_values(array_unique(array_merge([$e['id']], $transactions)));

		$cTransaction = $cTransactionCandidate->find(fn($eTransaction) => in_array($eTransaction['id'], $transactions, TRUE));

		if($ePayment->empty() or $cTransaction->count() !== count($transactions)) {
			throw new \NotExpectedAction('Transaction #'.$e['id'].' cannot be grouped with the posted payment and transactions');
		}

		if(self::acceptGroup($ePayment, $cTransaction) === FALSE) {
			throw new \FailAction('cash\Transaction::group');
		}

		$isCashReceipts = RegisterLib::isCashReceiptsByDate($e['register'], substr($e['date'], 0, 10));

		if(self::acceptGroupGap($ePayment, $cTransaction, $isCashReceipts) === FALSE) {
			throw new \FailAction('cash\Transaction::groupGap', ['gap' => abs(self::getGroupGap($ePayment, $cTransaction)), 'max' => self::getGroupGapMax()]);
		}

		$ePass = self::getPassByPayment($ePayment);

		Transaction::model()->beginTransaction();

		try {

			if($ePass->notEmpty()) {
				\pass\PassLib::lock($ePass);
			}

			// Relu sous verrou : une autre transaction, un import ou le formulaire des règlements peut l'avoir pris depuis la lecture
			$ePaymentLocked = \payment\Payment::model()
				->select(['id', 'amountIncludingVat', 'externalId', 'cash', 'cashStatus', 'status'])
				->whereId($ePayment['id'])
				->option('for-update')
				->get();

			if(
				$ePaymentLocked->empty() or
				$ePaymentLocked['externalId'] !== NULL or
				$ePaymentLocked['cash']->notEmpty() or
				$ePaymentLocked['cashStatus'] !== \payment\Payment::WAITING or
				$ePaymentLocked['status'] !== \payment\Payment::PAID or
				$ePaymentLocked['amountIncludingVat'] !== $ePayment['amountIncludingVat']
			) {
				throw new \NotExpectedAction('Payment #'.$ePayment['id'].' changed before being grouped');
			}

			$cTransactionTaken = Transaction::model()
				->select('id')
				->wherePayment($ePayment)
				->option('for-update')
				->getCollection();

			$cTransactionLocked = Transaction::model()
				->select(Transaction::getSelection())
				->whereId('IN', $cTransaction)
				->whereRegister($e['register'])
				->whereStatus(Transaction::WAITING)
				->whereType(Transaction::CREDIT)
				->whereSource(NULL)
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection();

			if(
				$cTransactionTaken->notEmpty() or
				$cTransactionLocked->count() !== $cTransaction->count() or
				self::acceptGroup($ePaymentLocked, $cTransactionLocked) === FALSE or
				self::acceptGroupGap($ePaymentLocked, $cTransactionLocked, $isCashReceipts) === FALSE
			) {
				throw new \NotExpectedAction('Payment #'.$ePayment['id'].' or its transactions changed before being grouped');
			}

			foreach($cTransactionLocked as $eTransaction) {

				self::reconciliate($eTransaction, $ePayment, manual: TRUE);

				$eTransaction['reconciliation'] = Transaction::GROUP;

				self::update($eTransaction, ['reconciliation']);

			}

		} catch(\Throwable $exception) {
			Transaction::model()->rollBack();
			throw $exception;
		}

		Transaction::model()->commit();

		return $cTransactionLocked->first();

	}

	/**
	 * Les transactions qui paient la ligne de la transaction donnée : elle seule, ou tout son groupe
	 * (`reconciliateGroup()`), dans l'ordre de leur import.
	 */
	public static function getPaying(Transaction $e): \Collection {

		$e->expects(['register', 'payment', 'reconciliation']);

		if($e['reconciliation'] !== Transaction::GROUP) {
			return new \Collection([$e]);
		}

		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($e['register'])
			->wherePayment($e['payment'])
			->whereStatus(Transaction::RECONCILED)
			->whereReconciliation(Transaction::GROUP)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Rapprochement avec un document sans règlement : le règlement est créé au passage.
	 * Reprend les effets de bord de bank\ReconciliationLib::create() (statut du document,
	 * événements PDP pour une facture électronique), sans rattachement à une opération bancaire.
	 */
	public static function reconciliateWithElement(Transaction $e, string $source, \Element $eElement): void {

		$e->expects(['register' => ['paymentMethod']]);

		$amount = ($e['type'] === Transaction::DEBIT ? -1 : 1) * $e['amount'];

		// Le document est celui que l'utilisateur choisit, ou l'avoir d'un remboursement. Un règlement que l'abonnement refuse,
		// une échéance partielle de la souscription ou un remboursement qui dépasse l'avoir d'une livraison, l'est avant toute
		// écriture, et la transaction reste en attente au cahier
		if(\payment\PaymentTransactionLib::acceptAmountAdded($eElement, $amount) === FALSE) {
			throw new \FailAction('payment\Payment::'.\payment\PaymentTransactionLib::getPassFail(\payment\PaymentTransactionLib::getPassSale($eElement)));
		}

		// L'abonnement que règle le document, lu avant la transaction et verrouillé en première lecture : sous
		// REPEATABLE READ, la première lecture simple fixe l'instantané que liront les règlements
		// (`\payment\PaymentTransactionLib::lockPassSubscription()`).
		// L'import des remboursements ouvre sa transaction avant (`runIsolated()`) et lit l'avoir sans ce verrou :
		// un refus n'y retient aucun argent, déjà rendu par le prestataire, et laisse la transaction en attente
		// (décidé le 2026-11-30)
		$ePass = \pass\PassLib::getBySale(\payment\PaymentTransactionLib::getSaleSettled($eElement));

		Transaction::model()->beginTransaction();

			if($ePass->notEmpty()) {
				\pass\PassLib::lock($ePass);
			}

			// Le règlement créé ici remplace celui qui n'est pas payé, donc effacerait la demande de remboursement. Relue sous
			// verrou avant toute autre lecture : `claim()` verrouille l'avoir avant de poser la sienne
			if(
				$e['type'] === Transaction::DEBIT and
				\payment\OnlineRefundLib::excludeRequested(new \Collection([$eElement]), pendingOnly: FALSE, lock: TRUE)->empty()
			) {
				// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
				Transaction::model()->commit();
				throw new \NotExpectedAction(get_class($eElement).' #'.$eElement['id'].' carries a refund request');
			}

			$ePayment = new \payment\Payment([
				'structure' => \structure\Structure::getConnected(),
				'method' => $e['register']['paymentMethod'],
				'amountIncludingVat' => $amount,
				'status' => \payment\Payment::PAID,
				'updatable' => FALSE,
				'paidAt' => substr($e['date'], 0, 10),
			]);

			$eElement->validate('acceptReconciliate');

			switch($source) {

				case Cash::SELL_SALE :
				case Cash::SELL_INVOICE :

					\payment\PaymentTransactionLib::addCollection($eElement, new \Collection([$ePayment]));
					\payment\LinkLib::deleteOverpaidByElement($eElement, Transaction::model());
					break;

				case Cash::INVOICING :

					$ePayment['invoicing'] = $eElement;
					$ePayment['invoice'] = $eElement['invoice'];

					\payment\PaymentTransactionLib::addCollection($eElement, new \Collection([$ePayment]));

					self::declareManually(function() use($ePayment, $eElement) {

						if($eElement->acceptCashed()) {
							\invoicing\EventLib::addCashEventByPayment($ePayment, $eElement);
						}

						\invoicing\EventLib::addPaymentSentEventByPayment($ePayment, $eElement);

					});

					break;

			}

			self::reconciliate($e, $ePayment, $source, $eElement);

		Transaction::model()->commit();

	}

	/**
	 * Rapprochement de la transaction avec un paiement, puis écriture immédiate dans le brouillard.
	 *
	 * L'écriture dans le brouillard ne se fait pas ici mais juste après, par `importInCash()` : c'est
	 * une conséquence du rapprochement, pas une condition. La confondre avec lui reviendrait à
	 * refuser un fait que Stripe ne redonnera pas — l'argent a bougé — parce que sa contrepartie
	 * comptable a échoué.
	 *
	 * @param bool $manual Rapproché depuis la page, par une personne qui peut se reconnecter à la plateforme agréée.
	 * @param bool $alone Le règlement ne paie que cette transaction : relu sous verrou, il est refusé si une autre le porte
	 * déjà, un groupe validé entre la lecture du panneau et l'envoi (`reconciliateGroup()`) ou un autre rapprochement.
	 */
	public static function reconciliate(Transaction $e, \payment\Payment $ePayment, ?string $source = NULL, ?\Element $eElement = NULL, \pass\Pass $ePass = new \pass\Pass(), bool $manual = FALSE, bool $alone = FALSE): void {

		$e->expects(['status', 'date']);

		if($e['status'] !== Transaction::WAITING) {
			throw new \NotExpectedAction('Transaction #'.$e['id'].' is not waiting');
		}

		// Le document rapproché est mémorisé ici : la ligne de caisse le recopiera tel quel. Il se lit sur le règlement
		// seul, avant la transaction, d'où le refus d'une source inconnue sort sans rien laisser ouvert
		if($source === NULL) {

			$source = match($ePayment['source']) {
				\payment\Payment::SALE => Transaction::SELL_SALE,
				\payment\Payment::INVOICE => Transaction::SELL_INVOICE,
				\payment\Payment::INVOICING => Transaction::INVOICING,
				// Une cagnotte rechargée par carte est un encaissement Stripe ou SumUp comme un autre
				\payment\Payment::WALLET => Transaction::WALLET,
				default => throw new \NotExpectedAction('Payment #'.$ePayment['id'].' has an unsupported source'),
			};

			$eElement = match($source) {
				Transaction::SELL_SALE => $ePayment['sale'],
				Transaction::SELL_INVOICE => $ePayment['invoice'],
				Transaction::INVOICING => $ePayment['invoicing'],
				Transaction::WALLET => $ePayment['wallet'],
			};

		}

		// Un règlement passé à PAID écrit sa vente, puis demande son abonnement (`\pass\PassLib::invoiceOnPayment()`), qu'une
		// résiliation verrouille avant la vente (`\pass\PassLib::cancel()`). L'abonnement, que l'appelant lit avant d'ouvrir
		// une transaction (`getPassByPayment()`), se verrouille donc ici en première lecture : sous REPEATABLE READ, la
		// première lecture simple fixe l'instantané que liront les règlements
		Transaction::model()->beginTransaction();

		if($ePass->notEmpty()) {
			\pass\PassLib::lock($ePass);
		}

		// Les refus n'ont rien écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un
		// appelant qui rattrape le refus
		if(self::isOpenMarketPayment($ePayment)) {
			Transaction::model()->commit();
			throw new \NotExpectedAction('Payment #'.$ePayment['id'].' belongs to a market that is not closed');
		}

		// Le règlement puis les transactions qui le portent, dans l'ordre de `reconciliateGroup()`
		if($alone) {

			\payment\Payment::model()
				->select('id')
				->whereId($ePayment['id'])
				->option('for-update')
				->get();

			$cTransactionTaken = Transaction::model()
				->select('id')
				->wherePayment($ePayment)
				->whereId('!=', $e['id'])
				->option('for-update')
				->getCollection();

			if($cTransactionTaken->notEmpty()) {
				Transaction::model()->commit();
				throw new \NotExpectedAction('Payment #'.$ePayment['id'].' is already carried by transaction #'.$cTransactionTaken->first()['id']);
			}

		}

		// Une demande de remboursement n'est payée que par le remboursement que Stripe lui a donné
		if(
			self::isRefundRequest($ePayment) and
			$ePayment['externalId'] !== $e['externalId']
		) {
			Transaction::model()->commit();
			throw new \NotExpectedAction('Payment #'.$ePayment['id'].' is the request of another refund than transaction #'.$e['id']);
		}

		// Une exception d'une écriture défait ce que le rapprochement a commencé : sous `runIsolated()` comme depuis la page,
		// qui l'appelle hors de toute transaction (forme de `\pass\PassLib::lockCard()`)
		try {

			// Un règlement encore en attente est constaté payé par la transaction, à sa date : c'est
			// justement le cas que le rapprochement vient réparer, le webhook Stripe n'ayant jamais abouti.
			// Sans ça il reste invisible du brouillard — `SuggestionLib::import()` n'écrit que les
			// règlements payés — et le document continue de s'afficher comme non réglé.
			if($ePayment['status'] !== \payment\Payment::PAID) {

				// Le règlement d'une facture électronique se relit entier : `PaymentLib::update()` la recalcule, et sa
				// connexion décide de l'encaissement
				if($source === Transaction::INVOICING) {
					$eElement = \invoicing\InvoicingLib::getById($ePayment['invoicing']);
					$ePayment['invoicing'] = $eElement;
				}

				$ePayment['status'] = \payment\Payment::PAID;
				$ePayment['paidAt'] = substr($e['date'], 0, 10);
				$ePayment['updatable'] = FALSE;

				\payment\PaymentLib::update($ePayment, ['status', 'paidAt', 'updatable']);

				// Payé ici, il se déclare encaissé ici, comme le règlement que le cahier crée (`reconciliateWithElement()`). Rapproché
				// à la main, il attend une connexion valide : la personne qui rapproche peut se reconnecter, et le refus
				// (`invoicing\Event::expired`) garde le règlement en attente plutôt que de le dire payé sans déclaration. Les passes
				// de l'import rapprochent sans personne pour se reconnecter : l'argent reçu y est un fait, que la connexion
				// manquante n'arrête pas (décidé le 2026-12-10)
				if($source === Transaction::INVOICING) {

					if($manual === FALSE) {
						\invoicing\EventLib::addCashEventByPaymentWithoutFail($ePayment, $eElement);
					} else if($eElement->acceptCashed()) {
						self::declareManually(fn() => \invoicing\EventLib::addCashEventByPayment($ePayment, $eElement, afterCommit: TRUE));
					}

				}

			}

			$e['payment'] = $ePayment;
			$e['source'] = $source;
			$e['sale'] = $source === Transaction::SELL_SALE ? $eElement : NULL;
			$e['invoice'] = $source === Transaction::SELL_INVOICE ? $eElement : NULL;
			$e['invoicing'] = $source === Transaction::INVOICING ? $eElement : NULL;
			$e['wallet'] = $source === Transaction::WALLET ? $eElement : NULL;
			$e['status'] = Transaction::RECONCILED;

			self::update($e, ['payment', 'source', 'sale', 'invoice', 'invoicing', 'wallet', 'status']);

		}
		catch(\Throwable $exception) {
			Transaction::model()->rollBack();
			throw $exception;
		}

		Transaction::model()->commit();

	}

	/**
	 * Une déclaration faite à la main refuse le geste quand la plateforme agréée ne répond pas, avec le message d'une
	 * connexion expirée : la personne ne peut que réessayer ou se reconnecter. Sans quoi la panne lui arriverait en erreur
	 * non traduite.
	 */
	private static function declareManually(\Closure $declare): void {

		try {
			$declare();
		} catch(\invoicing\PlatformUnreachableException) {
			throw new \FailAction('invoicing\Event::expired');
		}

	}

	/**
	 * L'abonnement que règle le règlement, ou un abonnement vide, lu sans verrou : l'appelant de `reconciliate()` le lit
	 * avant d'ouvrir une transaction, pour que son verrou en soit la première lecture. Un règlement de cagnotte ne
	 * règle aucune vente.
	 */
	public static function getPassByPayment(\payment\Payment $ePayment): \pass\Pass {

		$ePayment->expects(['source']);

		if($ePayment['source'] === \payment\Payment::WALLET) {
			return new \pass\Pass();
		}

		return \pass\PassLib::getBySale(\payment\PaymentTransactionLib::getSaleSettled($ePayment->getElement()));

	}

	/**
	 * Étape 2 : la ligne du brouillard, écrite dans la foulée du rapprochement.
	 *
	 * Une transaction rapprochée n'a plus rien à décider : sa ligne de caisse est exactement celle
	 * que l'utilisateur obtenait en important la suggestion, frais compris. Le cahier ne connaît
	 * donc plus que deux états — les transactions rapprochées, dans le brouillard, et celles qui
	 * attendent encore un document, affichées en tête du cahier.
	 *
	 * À appeler hors de la transaction du rapprochement, et jamais à l'intérieur : le retour arrière
	 * d'une écriture ratée emporterait le rapprochement avec elle, faute de savepoints. Un oubli se
	 * paie d'une ligne écrite au prochain import, `importReconciledInCash()` faisant le rattrapage.
	 *
	 * Rend un élément vide quand la source n'est plus disponible — déjà consommée par une ligne de
	 * caisse, ignorée, document annulé : `SuggestionLib::import()` s'abstient alors, exactement
	 * comme le bouton d'import manuel.
	 */
	public static function importInCash(Transaction $e): Cash {

		$e->expects(['register', 'source']);

		// Un transfert se solde par une saisie, qui porte déjà sa ligne
		if($e->isTransfer()) {
			return new Cash();
		} else if($e['source'] === Transaction::FEE) {
			return self::importFeeInCash($e);
		} else if($e['source'] === Transaction::DISPUTE) {
			return self::importDisputeInCash($e);
		} else if($e['source'] === Transaction::REFUND_FAILURE) {
			return self::importRefundFailureInCash($e);
		}

		$source = match($e['source']) {
			Transaction::SELL_SALE => Cash::SELL_SALE,
			Transaction::SELL_INVOICE => Cash::SELL_INVOICE,
			Transaction::INVOICING => Cash::INVOICING,
			Transaction::WALLET => Cash::WALLET,
			Transaction::BANK_CASHFLOW => Cash::BANK_CASHFLOW,
		};

		// Un versement est porté par son mouvement bancaire, tout le reste par son règlement
		$eReference = ($source === Cash::BANK_CASHFLOW) ? $e['cashflow'] : $e['payment'];

		$eCash = $eReference->empty() ? new Cash() : SuggestionLib::import($e['register'], $source, $eReference['id']);

		return $eCash;

	}

	/**
	 * Des frais que Stripe prélève à part, hors de tout paiement : la ligne porte le mouvement entier, au compte de frais.
	 */
	private static function importFeeInCash(Transaction $e): Cash {

		$eRegister = RegisterLib::getById($e['register']['id']);
		$amount = $e->getSignedAmount() - ($e['fee'] ?? 0.0);
		$date = $eRegister->getImportDate(substr($e['date'], 0, 10));

		return self::createFeeCash($e, $amount, $eRegister, $date, TransactionUi::getLedgerFeeText($e));

	}

	/**
	 * Les fonds qu'un litige retient ou rend passent par le 416 : la créance n'est plus encaissée tant que le litige
	 * dure, et les deux lignes se soldent quand il est gagné. Perdu, le 416 reste à la structure, qui le passe en perte
	 * ou réclame au client. La ligne nomme le client et la vente contestés, mais le 416 sort au FEC en compte général,
	 * sans suivi par client. Sans TVA, comme toute somme due par un tiers. Les frais de
	 * contestation suivent sur leur propre ligne, débitée à l'ouverture et créditée quand Stripe les rend.
	 */
	private static function importDisputeInCash(Transaction $e): Cash {

		$ePayment = self::getPaymentByIntentId($e['paymentExternalId']);

		if($ePayment->empty()) {
			throw new \NotExpectedAction('Transaction #'.$e['id'].' has lost its disputed payment');
		}

		$eSale = $ePayment['sale']->empty() ? new \selling\Sale() : \selling\SaleLib::getById($ePayment['sale']['id']);

		$eRegister = RegisterLib::getById($e['register']['id']);

		$eCash = new Cash([
			'register' => $eRegister,
			'transaction' => $e,
			'customer' => $ePayment['customer'],
			'sale' => $eSale,
			'date' => substr($e['date'], 0, 10),
			'amountIncludingVat' => $e['amount'],
			// Posé explicitement : `createWithVat()` laisse ces champs tels quels dès que la structure est assujettie
			'amountExcludingVat' => $e['amount'],
			'vat' => 0.0,
			'vatRate' => 0.0,
			'type' => $e->getCashType(),
			'source' => Cash::OTHER,
			'description' => TransactionUi::getDisputeText($e, $eSale),
			'accountNumber' => $eRegister['hasAccounts'] ? \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS : NULL,
		]);

		SuggestionLib::importCreate($eCash);

		// La date suit celle de la ligne au 416, qu'une clôture a pu reporter
		if($e['fee'] !== NULL) {
			self::createFeeCash($e, -$e['fee'], $eRegister, $eCash['date'], TransactionUi::getDisputeFeeText($e, $eSale));
		}

		return $eCash;

	}

	/**
	 * Le retour d'un remboursement échoué annule les lignes du remboursement, une par taux de TVA et le trop-perçu
	 * compris : chacune est reprise au sens inverse, sur la même vente, le même client et la même TVA. Sans règlement,
	 * celui de l'avoir restant porté par le remboursement. Tant que ces lignes manquent, rien ne s'écrit et l'import
	 * suivant réessaie.
	 */
	private static function importRefundFailureInCash(Transaction $e): Cash {

		$cCashRefund = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($e['register'])
			->whereTransaction($e['parent'])
			->whereStatus('!=', Cash::DELETED)
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cCashRefund->empty()) {
			return new Cash();
		}

		$eRegister = RegisterLib::getById($e['register']['id']);
		$date = $eRegister->getImportDate(substr($e['date'], 0, 10));

		foreach($cCashRefund as $eCashRefund) {

			$eCash = new Cash($eCashRefund->extracts([
				'source', 'hasVat', 'amountIncludingVat', 'amountExcludingVat', 'vat', 'vatRate', 'accountNumber',
				'invoice', 'invoicing', 'sale', 'customer', 'thirdParty', 'wallet', 'description'
			]) + [
				'register' => $eRegister,
				'transaction' => $e,
				'date' => $date,
				'type' => match($eCashRefund['type']) {
					Cash::DEBIT => Cash::CREDIT,
					Cash::CREDIT => Cash::DEBIT,
				},
			]);

			CashLib::create($eCash);

		}

		return $eCash;

	}

	/**
	 * L'écriture dans le brouillard de tout ce qui est rapproché et ne s'y trouve pas encore.
	 *
	 * C'est la seconde moitié de l'import : la première crée et rapproche les transactions, celle-ci
	 * en tire les lignes de caisse. Les séparer est ce qui rend l'import réparable — une écriture qui
	 * échoue laisse le rapprochement en place, et sera reprise ici au passage suivant, sans dépendre
	 * de la fenêtre de dates. C'est aussi ce qui fait passer au nouveau fonctionnement les
	 * transactions rapprochées du temps où l'écriture attendait un clic dans le bloc de suggestions.
	 *
	 * Un échec ne remonte donc pas jusqu'au statut de l'import : il n'y a rien à rejouer.
	 */
	public static function importReconciledInCash(Register $eRegister): int {

		// Une ligne née d'un import porte toujours sa transaction : son absence signe le retard
		$transactionsInCash = Cash::model()
			->select(['transaction'])
			->whereRegister($eRegister)
			->whereTransaction('!=', NULL)
			->whereStatus('!=', Cash::DELETED)
			->getCollection()
			->getColumnCollection('transaction')
			->getIds();

		$cTransaction = self::getGroupHeads($eRegister, Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::RECONCILED)
			->whereId('NOT IN', $transactionsInCash, if: $transactionsInCash !== [])
			->sort(['date' => SORT_ASC])
			->getCollection(), $transactionsInCash);

		$imported = 0;

		foreach($cTransaction as $eTransaction) {

			$eCash = new Cash();

			$written = self::runIsolated(
				'cash\Transaction::importReconciledInCash',
				['transaction' => $eTransaction['id']],
				function() use ($eTransaction, &$eCash) {
					$eCash = self::importInCash($eTransaction);
				}
			);

			if($written and $eCash->notEmpty()) {
				$imported++;
			}

		}

		return $imported;

	}

	/**
	 * Une transaction d'un groupe n'a pas de ligne de vente à elle : la tête du groupe porte celle de la vente pour toutes,
	 * et les frais de chacune (`SuggestionLib::import()`). Les autres se ramènent à leur tête, qui ne s'importe qu'une fois,
	 * et pas du tout quand sa ligne est déjà écrite : une transaction SumUp n'a pas de frais, donc jamais de ligne à elle.
	 */
	private static function getGroupHeads(Register $eRegister, \Collection $cTransaction, array $transactionsInCash): \Collection {

		$payments = $cTransaction
			->find(fn($eTransaction) => $eTransaction['reconciliation'] === Transaction::GROUP)
			->getColumnCollection('payment')
			->getIds();

		if($payments === []) {
			return $cTransaction;
		}

		$heads = [];

		$cTransactionGroup = Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Transaction::RECONCILED)
			->whereReconciliation(Transaction::GROUP)
			->wherePayment('IN', $payments)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cTransactionGroup as $eTransaction) {
			$heads[$eTransaction['payment']['id']] ??= $eTransaction;
		}

		$cTransactionHead = new \Collection();

		foreach($cTransaction as $eTransaction) {

			if($eTransaction['reconciliation'] === Transaction::GROUP) {
				$eTransaction = $heads[$eTransaction['payment']['id']];
			}

			if(
				in_array($eTransaction['id'], $transactionsInCash, TRUE) === FALSE and
				$cTransactionHead->offsetExists($eTransaction['id']) === FALSE
			) {
				$cTransactionHead[$eTransaction['id']] = $eTransaction;
			}

		}

		return $cTransactionHead;

	}

	/**
	 * Remet en attente une transaction soldée par une écriture manuelle dont la ligne vient d'être
	 * supprimée. Sans document ni règlement derrière elle, rien d'autre ne la ferait réapparaître.
	 * Un transfert et un mouvement à classer aussi (`isRestoredWaiting()`) : ils se traitent ensuite à
	 * la main comme n'importe quel mouvement sans document, et `importReconciledInCash()` ne réécrit
	 * pas leur ligne.
	 *
	 * Une transaction rapprochée d'un document est laissée telle quelle : c'est son règlement qui
	 * repasse en attente, et la suggestion correspondante qui revient dans le cahier.
	 */
	public static function restore(Transaction $e): void {

		Transaction::model()
			->select('status', 'source')
			->get($e);

		if(
			$e->empty() or
			$e['status'] !== Transaction::RECONCILED or
			($e['source'] !== NULL and $e->isRestoredWaiting() === FALSE)
		) {
			return;
		}

		$e['status'] = Transaction::WAITING;

		self::update($e, ['status']);

	}

	/**
	 * Solde une transaction par une écriture saisie à la main, faute de document à lui rapprocher.
	 *
	 * Appelée depuis `CashLib::create()` pour toute ligne qui porte une transaction : celles qui
	 * naissent d'un rapprochement documentaire l'ont déjà soldée et ressortent aussitôt, tout comme
	 * la ligne de frais que cette méthode crée elle-même.
	 */
	public static function reconciliateWithCash(Transaction $e, Cash $eCash): void {

		Transaction::model()
			->select('status', 'fee', 'register', 'partner', 'date')
			->get($e);

		if($e->empty() or $e['status'] !== Transaction::WAITING) {
			return;
		}

		Transaction::model()->beginTransaction();

			$e['status'] = Transaction::RECONCILED;

			self::update($e, ['status']);

			// Après le passage en RECONCILED : la ligne de frais repasse par CashLib::create(),
			// qui rappellerait cette méthode sans fin si la transaction était encore en attente
			self::createFee($e, $eCash);

		Transaction::model()->commit();

	}

	/**
	 * Ce que les remboursements Stripe d'un règlement ont rendu sans avoir : ceux qu'une écriture saisie à la main solde
	 * (`reconciliateWithCash()`), sous la transaction de la charge que le règlement porte. Un remboursement rapproché
	 * d'un avoir prend la source de son document, un litige porte la sienne : seul un remboursement garde une source vide.
	 * Un remboursement dont Stripe a rendu le montant sort déjà du cumul de la charge, comme tout remboursement échoué :
	 * il n'a plus rien à en retirer. Son retour se rattache à lui (`prepareRefundFailure()`), seul enfant qu'un
	 * remboursement puisse porter, à classer ou rapproché selon que le remboursement l'était à son import.
	 * Seule une écriture sans TVA dispense de l'avoir : celle qui en porte récupère la taxe du remboursement, ce que le
	 * CGI (art. 272, 1) subordonne à la rectification de la facture, et l'avoir reste réclamé.
	 */
	public static function getRefundedManually(\payment\Payment $ePayment): float {

		$sqlCharge = new TransactionModel()
			->select('id')
			->wherePartner(Transaction::STRIPE)
			->wherePayment($ePayment)
			->getSql();

		$sqlCash = new CashModel()
			->whereTransaction(new \Sql('m1.id'))
			->whereSource(Cash::OTHER)
			->where('vat IS NULL OR vat = 0')
			->existsSql();

		$sqlFailure = new TransactionModel()
			->whereParent(new \Sql('m1.id'))
			->existsSql();

		return Transaction::model()
			->select(['refunded' => new \Sql('COALESCE(SUM(m1.amount), 0)', 'float')])
			->whereParent('IN', $sqlCharge)
			->whereType(Transaction::DEBIT)
			->whereSource(NULL)
			->whereStatus(Transaction::RECONCILED)
			->where($sqlCash)
			->where('NOT '.$sqlFailure)
			->get()['refunded'];

	}

	public static function getByCashflow(Register $eRegister, \bank\Cashflow $eCashflow): Transaction {

		if($eCashflow->empty()) {
			return new Transaction();
		}

		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereCashflow($eCashflow)
			->whereStatus(Transaction::RECONCILED)
			->get();

	}

	public static function getByPayment(Register $eRegister, \payment\Payment $ePayment): Transaction {

		if($ePayment->empty()) {
			return new Transaction();
		}

		// Plusieurs transactions d'un groupe portent le même règlement : la première importée en est la tête (`reconciliateGroup()`)
		return Transaction::model()
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->wherePayment($ePayment)
			->whereStatus(Transaction::RECONCILED)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Étape 3 : les frais, à côté de la ligne qui vient d'être écrite. Stripe les retient sur chaque
	 * vente, SumUp sur chaque versement.
	 *
	 * C'est un achat de service à un fournisseur comme un autre (compte de frais du cahier, à
	 * défaut celui de la tenue) : la ligne est un BUY_MANUAL, ce qui la rend reprise telle quelle
	 * par la génération FEC. Seul `transaction` la rattache à sa ligne, ce qui les fera supprimer
	 * ensemble.
	 */
	public static function createFee(Transaction $eTransaction, Cash $eCashSale, ?string $date = NULL): void {

		if($eTransaction['fee'] === NULL) {
			return;
		}

		// La ligne de vente porte déjà la référence du document rapproché (« Vente n°553 »)
		self::createFeeCash($eTransaction, -$eTransaction['fee'], $eCashSale['register'], $date ?? $eCashSale['date'], TransactionUi::getFeeText($eTransaction, $eCashSale['description'] ?? NULL, $eCashSale['date']));

	}

	/**
	 * Une ligne de frais au tiers du partenaire, débitée pour un montant négatif, créditée pour des frais rendus.
	 */
	private static function createFeeCash(Transaction $eTransaction, float $amount, Register $eRegister, string $date, string $description): Cash {

		if(self::hasFeeCash($eTransaction) or round($amount, 2) === 0.0) {
			return new Cash();
		}

		$accountNumber = $eRegister->getFeeAccountNumber($date);

		$eCashFee = new Cash([
			'register' => $eRegister,
			'transaction' => $eTransaction,
			'thirdParty' => \thirdParty\ThirdPartyLib::getOrCreateByName(CashSetting::getThirdPartyName($eTransaction['partner']), $accountNumber),
			'date' => $date,
			'amountIncludingVat' => abs($amount),
			// Pas de TVA sur des frais bancaires : posé explicitement, `createWithVat()` laisse ces
			// champs tels quels dès que la structure est assujettie
			'amountExcludingVat' => abs($amount),
			'vat' => 0.0,
			'vatRate' => 0.0,
			'type' => ($amount < 0) ? Cash::DEBIT : Cash::CREDIT,
			'source' => Cash::BUY_MANUAL,
			'description' => $description,
			'accountNumber' => $accountNumber,
		]);

		CashLib::create($eCashFee);

		return $eCashFee;

	}

	/**
	 * Une vente peut donner plusieurs lignes (taux de TVA, surpaiement) : ses frais restent uniques.
	 * Une ligne supprimée ne compte pas, sinon un ré-import ne la recréerait jamais.
	 */
	private static function hasFeeCash(Transaction $eTransaction): bool {

		return Cash::model()
			->whereTransaction($eTransaction)
			->whereSource(Cash::BUY_MANUAL)
			->whereStatus('!=', Cash::DELETED)
			->exists();

	}

	public static function createFromCharge(Register $eRegister, Import $eImport, array $charge): void {

		$paymentExternalId = $charge['payment_intent'] ?? NULL;

		// Le payment_intent est un identifiant exact : rien à faire valider, la transaction descend directement
		// dans le brouillard du cahier
		$ePayment = self::getPaymentByIntentId($paymentExternalId);

		$e = new Transaction([
			'register' => $eRegister,
			'partner' => Transaction::STRIPE,
			'import' => $eImport,
			'externalId' => $charge['id'],
			// Conservé même une fois le règlement trouvé : c'est par lui que le rattrapage
			// retrouvera celui qui n'existait pas encore au moment de cet import
			'paymentExternalId' => $paymentExternalId,
			// Clé du mouvement dans le grand livre Stripe : seul moyen de rattacher
			// la transaction à son payout (GET /v1/balance_transactions?payout=…)
			'balanceId' => $charge['balance_transaction']['id'] ?? NULL,
			'date' => date('Y-m-d H:i:s', $charge['created']),
			'amount' => $charge['amount'] / 100,
			'fee' => isset($charge['balance_transaction']['fee']) ? $charge['balance_transaction']['fee'] / 100 : NULL,
			'type' => Transaction::CREDIT,
			'description' => $charge['description'],
			'status' => Transaction::WAITING,
		]);

		self::create($e);

		// Le rapprochement passe par reconciliate() plutôt que de poser le règlement à la main :
		// c'est lui qui renseigne aussi le document rapproché, sans quoi un remboursement ultérieur
		// serait incapable de remonter à la vente d'origine.
		// Celui d'une souscription attend la passe qui suit l'écriture des mouvements (`reconciliateWaitingByPayment()`,
		// dans `importFamilies()`) : l'abonnement se verrouille avant toute lecture de la vente et de ses règlements
		// (`reconciliate()`), et la transaction de ce mouvement, déjà ouverte (`runIsolated()`), a fixé son instantané à
		// la lecture du règlement
		if(
			$ePayment->notEmpty() and
			self::getPassByPayment($ePayment)->empty()
		) {
			self::reconciliate($e, $ePayment);
		}

	}

	/**
	 * Un remboursement n'est pas une charge négative : il porte l'identifiant de la charge d'origine,
	 * dont la transaction sait à quel document elle est rattachée. Sa balance_transaction ne porte
	 * aucun frais, Stripe ne restituant pas les siens.
	 */
	public static function createFromRefund(Register $eRegister, Import $eImport, array $refund): void {

		$eTransactionOrigin = self::getByExternalId($eRegister, $refund['charge'] ?? '');

		$e = new Transaction([
			'register' => $eRegister,
			'partner' => Transaction::STRIPE,
			'import' => $eImport,
			'parent' => $eTransactionOrigin->notEmpty() ? $eTransactionOrigin : NULL,
			'externalId' => $refund['id'],
			'balanceId' => $refund['balance_transaction']['id'] ?? NULL,
			'date' => date('Y-m-d H:i:s', $refund['created']),
			'amount' => $refund['amount'] / 100,
			'fee' => NULL,
			'type' => Transaction::DEBIT,
			// Stripe ne décrit pas les remboursements : le libellé est porté par l'UI
			'description' => NULL,
			'status' => Transaction::WAITING,
		]);

		self::create($e);

		self::reconciliateRefund($e, $eTransactionOrigin);

	}

	/**
	 * Rapproche un remboursement de ce que `getRefundElement()` lui trouve. Sans avoir, il n'y a rien à faire : la
	 * transaction reste en attente et le cahier réclame sa création.
	 *
	 * Rend FALSE quand rien n'a été rapproché, ce qui n'est pas un échec : c'est l'état normal d'un
	 * remboursement dont l'avoir n'existe pas encore.
	 *
	 * @param $eSaleCreditNote Le seul avoir à rapprocher, s'il est donné.
	 */
	public static function reconciliateRefund(Transaction $e, Transaction $eTransactionOrigin, \selling\Sale $eSaleCreditNote = new \selling\Sale()): bool {

		// Une recharge de cagnotte n'a pas de vente, donc pas d'avoir : son remboursement se rapproche du débit de la
		// cagnotte qui porte son identifiant
		if(
			$eTransactionOrigin->notEmpty() and
			$eTransactionOrigin['source'] === Transaction::WALLET
		) {

			if($eSaleCreditNote->notEmpty()) {
				return FALSE;
			}

			$ePayment = self::getRefundWalletPayment($e, $eTransactionOrigin);

			if($ePayment->empty()) {
				return FALSE;
			}

			self::reconciliate($e, $ePayment);

			return TRUE;

		}

		$eElement = self::getRefundElement($e, $eTransactionOrigin);

		if($eElement->empty()) {
			return FALSE;
		}

		$eSaleFound = ($eElement instanceof \payment\Payment) ? $eElement['sale'] : $eElement;

		if(
			$eSaleCreditNote->notEmpty() and
			$eSaleFound->is($eSaleCreditNote) === FALSE
		) {
			return FALSE;
		}

		if($eElement instanceof \payment\Payment) {
			self::reconciliate($e, $eElement);
		} else {
			self::reconciliateWithElement($e, Cash::SELL_SALE, $eElement);
		}

		return TRUE;

	}

	/**
	 * Ce qu'un remboursement rapproche : le règlement qui porte son identifiant, sinon l'avoir sans règlement, sinon le
	 * règlement que l'avoir porte déjà (en rattacher un second au même document compterait le remboursement deux fois).
	 * Élément vide quand il n'y a rien à rapprocher.
	 *
	 * Un remboursement s'enregistre par un avoir, pas en diminuant la vente : c'est le document rapproché qui donne à la
	 * ligne de caisse ses produits et leurs comptes. L'avoir les porte au négatif, exactement ce qui a été remboursé ; la
	 * vente d'origine, elle, ne contient plus que ce qui reste, et le remboursement s'y répartirait au prorata d'articles
	 * qui n'y sont pour rien.
	 *
	 * Tant qu'une demande de ce montant attend son identifiant dans la structure (`\stripe\RefundLib`), ce
	 * remboursement est peut-être le sien : le donner à un autre avoir réglerait un avoir que Stripe n'a pas remboursé. La
	 * transaction attend que l'identifiant soit posé, et l'import suivant la reprend.
	 *
	 * Un avoir annulé ne rembourse plus rien : ni lui ni son règlement, resté payé, ne se rapprochent.
	 */
	private static function getRefundElement(Transaction $e, Transaction $eTransactionOrigin): \Element {

		$cSaleCreditNote = \selling\SaleLib::getCreditNotes(self::getSalesByTransaction($eTransactionOrigin))
			->find(fn(\selling\Sale $eSaleCreditNote) => $eSaleCreditNote['preparationStatus'] !== \selling\Sale::CANCELED);
		$cPayment = self::getRefundPayments($e, $cSaleCreditNote);

		$cPaymentExact = $cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['externalId'] === $e['externalId']);

		if($cPaymentExact->notEmpty()) {
			$cPayment = $cPaymentExact;
		} else {

			// L'identifiant porté par un avoir d'une autre vente ne désigne rien ici, et aucun autre avoir ne prend sa place
			if(self::isRefundRequested($e, self::getRefundRequests(new \Collection([$e])))) {
				return new \payment\Payment();
			}

			$eSaleCreditNote = self::getCreditNoteToReconciliate($e, $cSaleCreditNote);

			if($eSaleCreditNote->notEmpty()) {
				return $eSaleCreditNote;
			}

			$cPayment = $cPayment->find(fn(\payment\Payment $ePayment) => self::isRefundRequest($ePayment) === FALSE);

		}

		$cPayment = self::excludeReconciliated($cPayment, $e);

		if($cPayment->count() !== 1) {
			return new \payment\Payment();
		}

		// `reconciliate()` passe à PAID un règlement non payé, ce qui recalcule et peut sécuriser la vente entière
		$ePayment = $cPayment->first();
		$ePayment['sale'] = \selling\SaleLib::getById($ePayment['sale']['id']);

		return $ePayment;

	}

	/**
	 * Le débit de cagnotte qu'un remboursement rapproche : le règlement qui porte son identifiant, comme une demande de
	 * remboursement porte celui que Stripe lui a donné, pris sur la cagnotte que la recharge d'origine a créditée.
	 * Élément vide quand il n'existe pas encore, le débit s'écrivant à la relecture des remboursements
	 * (`\sumup\ReaderCheckoutLib::refund()`) : la transaction attend, et `reconciliateWaitingRefunds()` la reprend.
	 *
	 * Le débit ne rend jamais plus que la recharge n'a crédité, ni plus que la transaction n'a remboursé : le
	 * pourboire remboursé avec la carte reste à la ligne d'écart de la transaction.
	 */
	private static function getRefundWalletPayment(Transaction $e, Transaction $eTransactionOrigin): \payment\Payment {

		$e->expects(['register' => ['paymentMethod', 'stripe', 'sumup']]);

		if(
			$eTransactionOrigin['status'] !== Transaction::RECONCILED or
			$eTransactionOrigin['payment']->empty() or
			$e['externalId'] === NULL
		) {
			return new \payment\Payment();
		}

		$ePaymentOrigin = \payment\PaymentLib::getById($eTransactionOrigin['payment']['id']);

		$select = \payment\Payment::getSelection();
		$select['wallet'] = ['source'];

		$cPayment = \payment\Payment::model()
			->select($select)
			->whereStructure(\structure\Structure::getConnected())
			->whereSource(\payment\Payment::WALLET)
			->whereExternalId($e['externalId'])
			->whereCustomer($ePaymentOrigin['customer'])
			->whereStatus(\payment\Payment::PAID)
			->whereMethod('IN', self::getReconciliableMethods($e['register']['paymentMethod'], $e['register']->getPartner()))
			->getCollection()
			->find(fn(\payment\Payment $ePayment) => $ePayment['wallet']['source'] === \payment\Wallet::OUT_PAYMENT);

		$cPayment = self::excludeReconciliated($cPayment, $e);

		if($cPayment->count() !== 1) {
			return new \payment\Payment();
		}

		$ePayment = $cPayment->first();
		$debit = round(-1 * $ePayment['amountIncludingVat'], 2);

		// Les remboursements déjà rapprochés de la même recharge ont rendu leur part de la cagnotte
		$payments = Transaction::model()
			->whereParent($eTransactionOrigin)
			->whereSource(Transaction::WALLET)
			->whereStatus(Transaction::RECONCILED)
			->whereId('!=', $e['id'])
			->getColumn('payment')
			->getIds();

		$debited = ($payments === []) ? 0.0 : round(-1 * \payment\Payment::model()
			->whereId('IN', $payments)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float')), 2);

		if(
			$debit <= 0.0 or
			$debit > round((float)$e['amount'], 2) or
			round($debited + $debit, 2) > round($ePaymentOrigin['amountIncludingVat'], 2)
		) {
			return new \payment\Payment();
		}

		return $ePayment;

	}

	/**
	 * Les règlements du montant remboursé que portent ces avoirs, au moyen du cahier ou par la carte bancaire générique,
	 * comme la proposition à la main du même cahier (`getReconciliableMethods()`, décidé le 2026-11-27) : un avoir réglé
	 * par virement ou en espèces a rendu l'argent autrement, et le remboursement qu'on importe ne peut pas être le sien.
	 */
	private static function getRefundPayments(Transaction $e, \Collection $cSaleCreditNote): \Collection {

		$e->expects(['register' => ['paymentMethod', 'stripe', 'sumup']]);

		if($cSaleCreditNote->empty()) {
			return new \Collection();
		}

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->where('m1.structure', \structure\Structure::getConnected())
			->where('m1.sale', 'IN', $cSaleCreditNote->getIds())
			->where('m1.amountIncludingVat', -1 * $e['amount'])
			->where('m1.method', 'IN', self::getReconciliableMethods($e['register']['paymentMethod'], $e['register']->getPartner()))
			->getCollection();

	}

	/** Le règlement est une demande de remboursement envoyée à Stripe depuis Ouvretaferme. */
	private static function isRefundRequest(\payment\Payment $ePayment): bool {
		// `reconciliateWithElement()` construit son règlement sans cette propriété
		return str_starts_with($ePayment['onlineCheckoutId'] ?? '', \payment\Payment::REFUND_KEY_PREFIX);
	}

	/** Une demande payée sans identifiant n'attend plus rien : la reprise horaire ne relit que les demandes non payées. */
	private static function isRefundRequestPending(\payment\Payment $ePayment): bool {

		return (
			self::isRefundRequest($ePayment) and
			$ePayment['externalId'] === NULL and
			$ePayment['status'] === \payment\Payment::NOT_PAID
		);

	}

	/**
	 * Les règlements de la structure dont un remboursement Stripe est, ou peut être, celui : celui qui porte son
	 * identifiant, et les demandes de son montant qui attendent le leur. Cherchés sans passer par la charge d'origine,
	 * que le cahier peut ne pas connaître ou tenir d'une autre vente. La limite est voulue : tant que Stripe n'a pas
	 * répondu à une demande, tout remboursement Stripe de son montant reste à l'écart dans la structure, quelle que
	 * soit la vente qu'il rembourse.
	 */
	private static function getRefundRequests(\Collection $cTransaction): \Collection {

		$cTransactionRefund = $cTransaction->find(fn(Transaction $e) => $e['partner'] === Transaction::STRIPE and $e->isRefund());

		if($cTransactionRefund->empty()) {
			return new \Collection();
		}

		// Les demandes en attente d'abord : lue après, une demande acceptée entre les deux lectures échapperait aux deux
		$cPayment = \payment\Payment::model()
			->select(['id', 'onlineCheckoutId', 'externalId', 'status', 'amountIncludingVat'])
			->whereStructure(\structure\Structure::getConnected())
			->whereOnlineCheckoutId('LIKE', \payment\Payment::REFUND_KEY_PREFIX.'%')
			->whereExternalId(NULL)
			->whereStatus(\payment\Payment::NOT_PAID)
			->getCollection();

		return $cPayment->mergeCollection(
			\payment\Payment::model()
				->select(['id', 'onlineCheckoutId', 'externalId', 'status', 'amountIncludingVat'])
				->whereStructure(\structure\Structure::getConnected())
				->whereExternalId('IN', $cTransactionRefund->getColumn('externalId'))
				->getCollection()
		);

	}

	/** Le remboursement est, ou peut être, celui d'une demande de `getRefundRequests()`. */
	private static function isRefundRequested(Transaction $e, \Collection $cPaymentRequest): bool {

		return (
			$e['partner'] === Transaction::STRIPE and
			$e->isRefund() and
			$cPaymentRequest->contains(fn(\payment\Payment $ePayment) => (
				$ePayment['externalId'] === $e['externalId'] or
				(self::isRefundRequestPending($ePayment) and self::getAmountKey($ePayment['amountIncludingVat']) === self::getAmountKey($e->getSignedAmount()))
			))
		);

	}

	/**
	 * Un versement vide le solde Stripe vers le compte bancaire. Le cahier a deux sorties d'argent —
	 * le remboursement, qui rend l'argent au client, et le versement, qui le transfère en banque — mais
	 * seul le second a une contrepartie sur le relevé bancaire.
	 *
	 * Il est daté de son arrivée en banque (arrival_date) et non de sa création, pour tomber sur la
	 * même date que le mouvement bancaire auquel il sera rapproché.
	 */
	public static function createFromPayout(Register $eRegister, Import $eImport, array $payout): void {

		$e = new Transaction([
			'register' => $eRegister,
			'partner' => Transaction::STRIPE,
			'import' => $eImport,
			'externalId' => $payout['id'],
			'balanceId' => $payout['balance_transaction']['id'] ?? NULL,
			'date' => date('Y-m-d H:i:s', $payout['arrival_date']),
			'amount' => $payout['amount'] / 100,
			'fee' => NULL,
			'type' => Transaction::DEBIT,
			'source' => Transaction::BANK_CASHFLOW,
			// Stripe ne décrit pas les versements : le libellé est porté par l'UI
			'description' => NULL,
			'status' => Transaction::WAITING,
		]);

		self::create($e);

		self::reconciliatePayoutByCashflow($e);

	}

	/**
	 * Un transfert de la plateforme vers un compte Express, ou sa reprise, lu dans le grand livre
	 * (`StripeLib::getTransfers()`). Il n'a aucun document derrière lui : il attend une saisie.
	 */
	public static function createFromTransfer(Register $eRegister, Import $eImport, array $balanceTransaction): void {

		$date = date('Y-m-d H:i:s', $balanceTransaction['created']);

		$e = new Transaction([
			'register' => $eRegister,
			'partner' => Transaction::STRIPE,
			'import' => $eImport,
			'externalId' => $balanceTransaction['id'],
			'balanceId' => $balanceTransaction['id'],
			'date' => $date,
			'amount' => abs($balanceTransaction['amount']) / 100,
			'fee' => NULL,
			'type' => ($balanceTransaction['amount'] < 0) ? Transaction::DEBIT : Transaction::CREDIT,
			'source' => Transaction::TRANSFER,
			'description' => NULL,
			'status' => Transaction::WAITING,
		]);

		self::create($e);

	}

	/**
	 * Un mouvement du grand livre qu'aucune autre liste ne lit, rangé par sa catégorie comptable chez Stripe, plus fine
	 * que son type (un litige est un `adjustment`). Des frais à part naissent rapprochés, leur ligne s'écrit avec celles
	 * des ventes. Un litige l'est aussi quand le règlement contesté est retrouvé. Tout le reste, catégorie inconnue
	 * comprise, attend d'être classé à la main, avec le libellé que Stripe lui donne.
	 *
	 * L'état d'un litige arrive déjà traduit par le prestataire, NULL hors litige.
	 */
	public static function createFromLedger(Register $eRegister, Import $eImport, array $balanceTransaction, ?string $disputeStatus): void {

		$e = new Transaction([
			'register' => $eRegister,
			'partner' => Transaction::STRIPE,
			'import' => $eImport,
			'externalId' => $balanceTransaction['id'],
			'balanceId' => $balanceTransaction['id'],
			'date' => date('Y-m-d H:i:s', $balanceTransaction['created']),
			'amount' => abs($balanceTransaction['amount']) / 100,
			// Négatifs quand Stripe rend des frais, comme ceux d'un litige gagné
			'fee' => ($balanceTransaction['fee'] === 0) ? NULL : $balanceTransaction['fee'] / 100,
			'type' => ($balanceTransaction['amount'] < 0) ? Transaction::DEBIT : Transaction::CREDIT,
			'source' => Transaction::UNCLASSIFIED,
			'description' => $balanceTransaction['description'],
			'status' => Transaction::WAITING,
		]);

		$category = $balanceTransaction['reporting_category'];

		if($category === 'fee') {

			$e['source'] = Transaction::FEE;
			$e['status'] = Transaction::RECONCILED;

		} else if(in_array($category, ['dispute', 'dispute_reversal'], TRUE) and is_array($balanceTransaction['source'])) {

			self::prepareDispute($e, $balanceTransaction['source'], $disputeStatus);

		} else if($category === 'refund_failure' and is_array($balanceTransaction['source'])) {

			self::prepareRefundFailure($e, $balanceTransaction['source']);

		}

		self::create($e);

	}

	/**
	 * Les fonds retenus se rattachent au règlement contesté par l'identifiant du paiement que porte le litige, et à la
	 * charge quand elle est importée. Les fonds rendus reprennent des fonds retenus du même litige leur paiement et leur
	 * charge : ils ont la même charge pour parent, et c'est l'identifiant du litige qui relie les deux mouvements. Sans
	 * règlement retrouvé, le mouvement reste à classer.
	 *
	 * Le règlement n'est pas posé sur la transaction : il est déjà celui de la charge, et le cahier tient pour acquis
	 * qu'un règlement n'est porté que par une transaction (`getByPayment()`, `excludeReconciliated()`).
	 */
	private static function prepareDispute(Transaction $e, array $dispute, ?string $disputeStatus): void {

		$e['dispute'] = $dispute['id'];

		if($e['type'] === Transaction::DEBIT) {

			$eTransactionCharge = self::getByExternalId($e['register'], $dispute['charge']);

			$e['parent'] = $eTransactionCharge->empty() ? NULL : $eTransactionCharge;
			$paymentIntentId = $dispute['payment_intent'] ?? ($eTransactionCharge->empty() ? NULL : $eTransactionCharge['paymentExternalId']);

		} else {

			$eTransactionWithheld = Transaction::model()
				->select(['parent', 'paymentExternalId'])
				->whereRegister($e['register'])
				->whereDispute($dispute['id'])
				->whereSource(Transaction::DISPUTE)
				->whereType(Transaction::DEBIT)
				->get();

			$e['parent'] = $eTransactionWithheld->empty() ? NULL : $eTransactionWithheld['parent'];
			$paymentIntentId = $eTransactionWithheld->empty() ? NULL : $eTransactionWithheld['paymentExternalId'];

		}

		// Posé sur un mouvement resté en attente, l'identifiant le ferait rapprocher comme une vente
		if(self::getPaymentByIntentId($paymentIntentId)->empty()) {
			return;
		}

		$e['source'] = Transaction::DISPUTE;
		$e['disputeStatus'] = match($e['type']) {
			Transaction::DEBIT => $disputeStatus,
			Transaction::CREDIT => NULL,
		};
		$e['paymentExternalId'] = $paymentIntentId;
		$e['status'] = Transaction::RECONCILED;

	}

	/**
	 * Un remboursement qui échoue rend son montant au solde Stripe : le retour se rattache au remboursement dont la source
	 * porte l'identifiant `re_…`. Il ne s'écrit seul que si le remboursement a trouvé son avoir, dont il reprend les
	 * lignes à l'envers ; sinon il reste à classer, le lien au remboursement gardé pour un rattrapage.
	 */
	private static function prepareRefundFailure(Transaction $e, array $refund): void {

		$eTransactionRefund = self::getByExternalId($e['register'], $refund['id']);

		if($eTransactionRefund->empty()) {
			return;
		}

		$e['parent'] = $eTransactionRefund;

		if($eTransactionRefund['status'] !== Transaction::RECONCILED) {
			return;
		}

		$e['source'] = Transaction::REFUND_FAILURE;
		$e['status'] = Transaction::RECONCILED;

	}

	/**
	 * Les ventes derrière une transaction rapprochée. Un avoir n'existe qu'au niveau de la vente
	 * (`selling\Sale.duplicateOf`) : facture et facture électronique n'ont pas de lien équivalent,
	 * il faut donc redescendre jusqu'aux ventes qu'elles regroupent.
	 */
	private static function getSalesByTransaction(Transaction $e): \Collection {

		if($e->empty()) {
			return new \Collection();
		}

		switch($e['source']) {

			case Transaction::SELL_SALE :
				return $e['sale']->empty() ? new \Collection() : new \Collection([\selling\SaleLib::getById($e['sale']['id'])]);

			case Transaction::SELL_INVOICE :
				$eInvoice = \selling\InvoiceLib::getById($e['invoice']);
				break;

			case Transaction::INVOICING :
				$eInvoice = \invoicing\InvoicingLib::getById($e['invoicing'])['invoice'] ?? new \selling\Invoice();
				break;

			default :
				return new \Collection();

		}

		if($eInvoice->empty()) {
			return new \Collection();
		}

		return \selling\SaleLib::getByIds($eInvoice['sales']);

	}

	/**
	 * L'avoir qu'attend un remboursement : celui, parmi les avoirs des ventes d'origine, du montant remboursé,
	 * qu'aucune autre transaction ne revendique déjà.
	 *
	 * Le rapprochement se fait toujours au niveau de la vente, même quand la charge d'origine était
	 * réglée par facture : le règlement suit ensuite tout seul si l'avoir est facturé
	 * (`PaymentTransactionLib::associateFinalInvoice()`/`associateInvoicing()` repointent la ligne).
	 */
	private static function getCreditNoteToReconciliate(Transaction $e, \Collection $cSaleCreditNote): \selling\Sale {

		$cSaleCreditNote = $cSaleCreditNote->find(fn(\selling\Sale $eSaleCreditNote) => self::getAmountKey($eSaleCreditNote['priceIncludingVat']) === self::getAmountKey(-1 * $e['amount']));

		if($cSaleCreditNote->empty()) {
			return new \selling\Sale();
		}

		$saleTaken = Transaction::model()
			->select(['sale'])
			->whereRegister($e['register'])
			->whereSale('IN', $cSaleCreditNote->getIds())
			->whereId('!=', $e['id'])
			->getCollection()
			->getColumnCollection('sale')
			->getIds();

		foreach($cSaleCreditNote as $eSaleCreditNote) {

			if(in_array($eSaleCreditNote['id'], $saleTaken)) {
				continue;
			}

			// Un avoir déjà remboursé l'a été par un autre chemin — typiquement un cahier alimenté
			// à la main avant d'être relié à Stripe. Le rapprocher créerait un second règlement sur
			// le même document. Les montants sont négatifs : « déjà réglé » se lit paiements <= total.
			if(($eSaleCreditNote['paymentAmount'] ?? 0) <= $eSaleCreditNote['priceIncludingVat']) {
				continue;
			}

			// Un règlement non payé laisse `paymentAmount` nul : sans ce saut, l'avoir remboursé depuis Ouvretaferme
			// paraîtrait non réglé et recevrait un second règlement, en plus de celui de sa demande.
			if($eSaleCreditNote->isOnlineRefundSent()) {
				continue;
			}

			return $eSaleCreditNote;

		}

		return new \selling\Sale();

	}

	/**
	 * La vente sur laquelle l'utilisateur doit créer un avoir pour que le remboursement soit
	 * rapprochable. Élément vide dès qu'il n'y a rien à demander : transaction qui n'est pas un
	 * remboursement, charge d'origine inconnue ou non rapprochée, vente d'un marché clôturé, avoir
	 * déjà présent.
	 */
	public static function getSaleWaitingCreditNote(Transaction $e): \selling\Sale {

		if($e->isRefund() === FALSE or $e['status'] !== Transaction::WAITING) {
			return new \selling\Sale();
		}

		$eTransactionOrigin = $e['parent']->notEmpty() ? self::getById($e['parent']['id']) : new Transaction();

		$cSaleOrigin = self::getSalesByTransaction($eTransactionOrigin);

		// Une facture qui regroupe plusieurs ventes ne désigne aucune vente à créditer en
		// particulier : le rapprochement manuel prend le relais
		if($cSaleOrigin->count() !== 1) {
			return new \selling\Sale();
		}

		$eSaleOrigin = $cSaleOrigin->first();

		// Un avoir est refusé sur une vente d'un marché clôturé (`Sale::validateMarketParentNotClosed()`) : le réclamer
		// mènerait à ce refus, et c'est la saisie manuelle du cahier qui prend le relais
		if($eSaleOrigin->isMarketSale()) {

			$eSaleOrigin['marketParent']->expects(['closed']);

			if($eSaleOrigin['marketParent']['closed']) {
				return new \selling\Sale();
			}

		}

		$amount = $e['amount'];

		// Un avoir de ce montant existe déjà sur la vente : soit il est rapprochable et la transaction
		// ne serait pas restée en attente, soit il a déjà été remboursé autrement. Dans les deux cas
		// en réclamer un second ferait compter le remboursement deux fois. Un avoir annulé, lui, ne
		// rembourse rien et ne se rapproche pas (`getRefundElement()`) : la ligne réclame le sien.
		$cSaleCreditNote = \selling\SaleLib::getCreditNotes($cSaleOrigin, $amount)
			->find(fn(\selling\Sale $eSaleCreditNote) => $eSaleCreditNote['preparationStatus'] !== \selling\Sale::CANCELED);

		if($cSaleCreditNote->notEmpty()) {
			return new \selling\Sale();
		}

		return $eSaleOrigin;

	}

	/**
	 * L'avoir vient d'être créé : le remboursement Stripe qui l'attendait, s'il a déjà été importé,
	 * est rapproché dans la foulée.
	 */
	public static function reconciliateRefundByCreditNote(\selling\Sale $eSaleCreditNote): void {

		$eSaleCreditNote->expects(['duplicateOf', 'priceIncludingVat']);

		if($eSaleCreditNote['duplicateOf']->empty()) {
			return;
		}

		// Les remboursements en attente sont peu nombreux : on repasse par la résolution de l'import
		// plutôt que d'écrire le chemin inverse (vente → facture → facture électronique → transaction)
		$cTransaction = Transaction::model()
			->select(Transaction::getSelection())
			->whereParent('!=', NULL)
			->whereType(Transaction::DEBIT)
			->whereStatus(Transaction::WAITING)
			// Un débit du grand livre (frais, litige, à classer) porte aussi un parent sans être un remboursement
			->whereSource(NULL)
			->whereAmount(-1 * $eSaleCreditNote['priceIncludingVat'])
			->sort(['date' => SORT_ASC])
			->getCollection();

		foreach($cTransaction as $eTransaction) {

			$eTransactionOrigin = self::getById($eTransaction['parent']['id']);

			if(self::reconciliateRefund($eTransaction, $eTransactionOrigin, $eSaleCreditNote) === FALSE) {
				continue;
			}

			// Hors de la transaction que `reconciliateWithElement()` ou `reconciliate()` vient de fermer
			self::importInCash($eTransaction);

			return;

		}

	}

	/**
	 * Rattache aux transactions qui viennent d'être importées les opérations déjà présentes au cahier.
	 * Relier un cahier déjà alimenté laisserait sinon ses lignes sans lien vers le partenaire : les
	 * ventes n'auraient jamais leur ligne de frais, et les versements resteraient en attente d'un
	 * mouvement bancaire que la ligne de caisse a déjà consommé.
	 *
	 * Une vente validée reste hors de portée. Un versement validé se rattache : la banque publie souvent
	 * le virement avant que le partenaire ne déclare le versement, et la ligne entrée depuis la banque a
	 * pu être validée entre les deux (versement SumUp de 446,15 € du 07/12/2026, resté en attente sans
	 * ses 4,06 € de frais). Seul le lien s'écrit sur la ligne validée, que la signature ne couvre pas
	 * (`CashLib::getSignatureData()`), et la ligne de frais prend le premier jour encore ouvert.
	 *
	 * Une opération par transaction : les lignes sont indépendantes, celle qui échoue est défaite
	 * seule et laisse les autres se rattacher.
	 */
	public static function attachExistingCash(Register $eRegister): int {

		$attached = 0;

		// Encaissements : le règlement fait le lien, la ligne de frais suit
		$cCashPayment = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($eRegister)
			->whereStatus(Cash::DRAFT)
			->whereTransaction(NULL)
			->wherePayment('!=', NULL)
			->getCollection();

		foreach($cCashPayment as $eCash) {

			$eTransaction = self::getByPayment($eRegister, $eCash['payment']);

			if($eTransaction->empty()) {
				continue;
			}

			$attached += (int)self::runIsolated('cash\Transaction::attachExistingCash', ['cash' => $eCash['id']], function() use ($eCash, $eTransaction) {

				$eCash['transaction'] = $eTransaction;
				CashLib::update($eCash, ['transaction']);

				self::createFee($eTransaction, $eCash);

			});

		}

		// Versements : la ligne de caisse porte déjà le mouvement bancaire, on remonte au versement.
		// Une ligne validée ne se relit que si un versement attend son mouvement : sans quoi chaque import
		// relirait toutes les lignes bancaires validées du cahier, qui ne se rattacheront jamais
		$hasPayoutWaiting = Transaction::model()
			->whereRegister($eRegister)
			->whereSource(Transaction::BANK_CASHFLOW)
			->whereStatus(Transaction::WAITING)
			->whereCashflow(NULL)
			->exists();

		$cCashCashflow = Cash::model()
			->select(Cash::getSelection())
			->whereRegister($eRegister)
			->whereStatus('IN', $hasPayoutWaiting ? [Cash::DRAFT, Cash::VALID] : [Cash::DRAFT])
			->whereTransaction(NULL)
			->whereSource(Cash::BANK_CASHFLOW)
			->whereCashflow('!=', NULL)
			->getCollection();

		foreach($cCashCashflow as $eCash) {

			$eCashflow = \bank\CashflowLib::getById($eCash['cashflow']);

			$linked = FALSE;

			$written = self::runIsolated('cash\Transaction::attachExistingCash', ['cash' => $eCash['id']], function() use ($eRegister, $eCash, $eCashflow, &$linked) {

				$eTransaction = self::reconciliateCashflowWithPayout($eRegister, $eCashflow);

				if($eTransaction->empty()) {
					return;
				}

				$eCash['transaction'] = $eTransaction;

				if($eCash['status'] === Cash::DRAFT) {

					// Le même tiers que celui dont `SuggestionLib::import()` dote la ligne qu'il écrit
					// lui-même : un versement rattaché après coup doit donner la même écriture
					$eCash['thirdParty'] = \thirdParty\ThirdPartyLib::getOrCreateByName(CashSetting::getThirdPartyName($eTransaction['partner']));

					CashLib::update($eCash, ['transaction', 'thirdParty']);

				} else {
					CashLib::update($eCash, ['transaction']);
				}

				// La clôture se relit dans l'écriture : la ligne validée peut porter un jour clos depuis
				self::createFee($eTransaction, $eCash, RegisterLib::getById($eRegister['id'])->getImportDate($eCash['date']));

				$linked = TRUE;

			});

			if($written and $linked) {
				$attached++;
			}

		}

		return $attached;

	}

	/**
	 * Exécute une écriture isolément : si elle échoue, elle est défaite en entier et l'échec est
	 * journalisé, sans interrompre la boucle qui l'appelle.
	 *
	 * Le retour arrière est aussi ce qui referme les niveaux de transaction restés ouverts sur le
	 * chemin de l'exception. Sans lui, tout ce que l'import écrirait ensuite resterait suspendu à un
	 * commit qui ne viendrait jamais, et disparaîtrait à la fin de la requête.
	 *
	 * Sous la transaction d'un appelant, l'écriture ne s'isole pas : le cadriciel n'a pas de point de
	 * sauvegarde, et le retour arrière emporterait aussi tout ce que l'appelant a écrit, puis laisserait
	 * ses écritures suivantes partir hors transaction (`rollBack()`, `framework/core/Module.php`).
	 * L'exception lui remonte alors, et la décision avec.
	 */
	public static function runIsolated(string $context, array $log, \Closure $write): bool {

		$isolated = (Transaction::model()->inTransaction() === FALSE);

		try {

			Transaction::model()->beginTransaction();

				$write();

			Transaction::model()->commit();

			return TRUE;

		} catch(\Exception $e) {

			if($isolated === FALSE) {

				// Rend son étage à l'appelant sans rien valider : commit() ne s'adresse à la base qu'au dernier
				Transaction::model()->commit();

				throw $e;

			}

			Transaction::model()->rollBack();

			$eStructure = \structure\Structure::getConnected();

			// Une Action du cadriciel n'a pas de message : sa classe est ce qui distingue un refus d'un autre
			$message = get_class($e).($e->getMessage() !== '' ? ' '.$e->getMessage() : '');

			\Fail::log($context, $log + ['message' => $message]);
			trigger_error(
				$context.' failed'.
				($eStructure->notEmpty() ? ' for structure #'.$eStructure['id'] : '').
				' ('.json_encode($log).'): '.$message
			);

			return FALSE;

		}

	}

	/**
	 * La transaction Stripe que porte un mouvement bancaire, rapprochée si elle ne l'est pas encore.
	 *
	 * Un versement rapproché se reconnaît à son mouvement bancaire ; celui qui attend encore ne porte
	 * rien, et n'est reconnaissable qu'à son montant et à sa date. Le rapprochement a donc sa place
	 * ici : le mouvement qu'une ligne de caisse vient de consommer est écarté de
	 * `getCashflowsToReconciliate()`, et le versement resté en attente n'est plus rapprochable depuis
	 * l'écran.
	 *
	 * Écrit dans la transaction de son appelant, à qui reste le lien depuis la ligne de caisse : les
	 * deux vont ensemble, et un retour arrière qui garderait le rapprochement laisserait un versement
	 * rapproché qu'aucune ligne du cahier ne porte.
	 */
	public static function reconciliateCashflowWithPayout(Register $eRegister, \bank\Cashflow $eCashflow): Transaction {

		$eTransaction = self::getByCashflow($eRegister, $eCashflow);

		if($eTransaction->notEmpty()) {
			return $eTransaction;
		}

		$eTransaction = self::getPayoutByCashflow($eRegister, $eCashflow);

		if($eTransaction->empty()) {
			return new Transaction();
		}

		self::reconciliateWithCashflow($eTransaction, $eCashflow);

		return $eTransaction;

	}

	/**
	 * Le versement correspondant à un mouvement bancaire déjà consommé par une ligne de caisse.
	 * On ne peut pas passer par getCashflowsToReconciliate() ici : ce mouvement est justement déjà
	 * rapproché, donc écarté de la recherche habituelle. Élément vide dès qu'il y a une ambiguïté.
	 */
	private static function getPayoutByCashflow(Register $eRegister, \bank\Cashflow $eCashflow): Transaction {

		if($eCashflow->empty()) {
			return new Transaction();
		}

		$cTransaction = self::applyPayoutCashflow(Transaction::model(), $eCashflow)
			->select(Transaction::getSelection())
			->whereRegister($eRegister)
			->whereSource(Transaction::BANK_CASHFLOW)
			->whereStatus(Transaction::WAITING)
			->whereCashflow(NULL)
			->getCollection();

		return $cTransaction->count() === 1 ? $cTransaction->first() : new Transaction();

	}

	/**
	 * Les mouvements bancaires susceptibles de correspondre à un versement : même montant, crédités
	 * sur un compte de la structure autour de la date d'arrivée annoncée par Stripe. Aucun filtre sur
	 * le compte bancaire, la structure pouvant en avoir plusieurs et Stripe ne permettant pas de les
	 * identifier de façon fiable (le `destination` ne porte que les 4 derniers chiffres).
	 */
	public static function getCashflowsToReconciliate(Transaction $e): \Collection {

		if($e->acceptReconciliateCashflow() === FALSE) {
			return new \Collection();
		}

		return self::getCashflowsForPayout($e);

	}

	/**
	 * Les mouvements bancaires que le panneau propose de rattacher à un versement : ceux du rapprochement automatique,
	 * et aussi ceux arrivés plus tard que `CashSetting::PAYOUT_BANK_DAYS` jours. Le panneau s'ouvre surtout passé ce
	 * délai, quand le rapprochement automatique n'a rien trouvé, et une banque peut publier un virement en retard.
	 */
	public static function getCashflowsToReconciliateLate(Transaction $e): \Collection {

		if($e->acceptReconciliateCashflow() === FALSE) {
			return new \Collection();
		}

		return self::getCashflowsForPayout($e, late: TRUE);

	}

	/**
	 * Un versement arrive en crédit sur le compte bancaire, un remboursement payé par le Compte pro en part en débit
	 * (`Transaction::isPaidByAccount()`). Le mouvement bancaire porte le montant signé du point de vue du compte,
	 * l'inverse de celui du cahier.
	 */
	private static function getCashflowsForPayout(Transaction $e, bool $late = FALSE): \Collection {

		$e->expects(['type', 'amount', 'date']);

		$date = substr($e['date'], 0, 10);
		$days = CashSetting::PAYOUT_BANK_DAYS;

		return \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->join(Transaction::model(), 'm1.id = m2.cashflow', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.type', self::getPayoutCashflowType($e))
			->where('m1.status', \bank\Cashflow::WAITING)
			->where('m1.reconciliationStatus', NULL)
			->where('m1.amount', -1 * $e->getSignedAmount())
			->where('m1.date BETWEEN SUBDATE("'.$date.'", INTERVAL '.$days.' DAY) AND ADDDATE("'.$date.'", INTERVAL '.$days.' DAY)', if: $late === FALSE)
			->where('m1.date', '>=', $e->getPayoutBankFrom(), if: $late)
			->sort(['m1.date' => SORT_ASC])
			->getCollection();

	}

	private static function getPayoutCashflowType(Transaction $e): string {

		return match($e['type']) {
			Transaction::DEBIT => \bank\Cashflow::CREDIT,
			Transaction::CREDIT => \bank\Cashflow::DEBIT,
		};

	}

	/**
	 * Rapproche un versement d'un mouvement bancaire. Sa ligne de caisse est écrite ensuite, par
	 * `importInCash()`, pour les mêmes raisons que sur un encaissement.
	 */
	public static function reconciliateWithCashflow(Transaction $e, \bank\Cashflow $eCashflow): void {

		$e->expects(['status', 'type', 'amount']);
		$eCashflow->expects(['type', 'amount']);

		if($e->acceptReconciliateCashflow() === FALSE) {
			throw new \NotExpectedAction('Transaction #'.$e['id'].' is not a waiting payout');
		}

		if($eCashflow['type'] !== self::getPayoutCashflowType($e) or (float)$eCashflow['amount'] !== -1 * $e->getSignedAmount()) {
			throw new \NotExpectedAction('Cashflow #'.$eCashflow['id'].' does not match payout #'.$e['id']);
		}

		$e['cashflow'] = $eCashflow;
		$e['status'] = Transaction::RECONCILED;

		self::update($e, ['cashflow', 'status']);

	}

	/**
	 * Rapprochement automatique à l'import, uniquement lorsqu'un seul mouvement bancaire convient :
	 * plusieurs comptes peuvent porter un crédit identique le même jour, et se tromper de compte
	 * fausserait durablement le rapprochement.
	 */
	public static function reconciliatePayoutByCashflow(Transaction $e): bool {

		$cCashflow = self::getCashflowsToReconciliate($e);

		if($cCashflow->count() !== 1) {
			return FALSE;
		}

		self::reconciliateWithCashflow($e, $cCashflow->first());

		return TRUE;

	}

	/**
	 * Le règlement qui porte l'identifiant du partenaire, payment_intent de Stripe ou transaction SumUp :
	 * c'est un identifiant exact, il n'y a rien à faire arbitrer par l'utilisateur.
	 */
	private static function getPaymentByIntentId(?string $paymentIntentId): \payment\Payment {

		if($paymentIntentId === NULL or $paymentIntentId === '') {
			return new \payment\Payment();
		}

		$cPayment = self::getPaymentsByExternalId([$paymentIntentId]);

		return $cPayment->empty() ? new \payment\Payment() : $cPayment->first();

	}

	private static function getPaymentsByExternalId(array $externalIds, array $selection = []): \Collection {

		if($externalIds === []) {
			return new \Collection();
		}

		// `reconciliate()` constate payé un règlement encore en attente, et `PaymentLib::update()` recalcule alors
		// le document par `PaymentTransactionLib::recalculate()`, qui exige ces propriétés
		$selection['sale'] = array_merge(['profile', 'secured', 'closed'], $selection['sale'] ?? []);
		$selection['invoice'] = array_merge(['profile', 'sales'], $selection['invoice'] ?? []);
		$selection['invoicing'] = array_merge(['invoice'], $selection['invoicing'] ?? []);

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection() + $selection)
			->whereStructure(\structure\Structure::getConnected())
			->whereExternalId('IN', $externalIds)
			->whereSource('IN', [\payment\Payment::SALE, \payment\Payment::INVOICE, \payment\Payment::INVOICING, \payment\Payment::WALLET])
			->getCollection(index: 'externalId');

	}

	/**
	 * Le règlement que le pointage d'un marché a promis à une transaction SumUp en attente, vide s'il n'y en a pas.
	 *
	 * Un couple posé par le pointage ne se défait pas depuis le cahier (décidé le 21/09/2026) : sa transaction ne
	 * se voit proposer que lui, une fois son marché clos, et ne se solde pas par une écriture à la main. Seule
	 * la vente le défait, en redevenant non payée (`\payment\PaymentMarketLib::unpay()`).
	 */
	public static function getPaymentMemorized(Transaction $e): \payment\Payment {

		$cPayment = self::getPaymentsMemorized(new \Collection([$e]));

		return $cPayment->empty() ? new \payment\Payment() : $cPayment->first();

	}

	/**
	 * Réservé à SumUp : l'identifiant d'un remboursement Stripe est celui de sa charge, dont le règlement ne
	 * le paie pas.
	 */
	private static function getPaymentsMemorized(\Collection $cTransaction): \Collection {

		$cTransaction->expects(['partner', 'paymentExternalId']);

		$externalIds = $cTransaction
			->find(fn($eTransaction) => (
				$eTransaction['partner'] === Transaction::SUMUP and
				$eTransaction['paymentExternalId'] !== NULL
			))
			->getColumn('paymentExternalId');

		$selectionSale = \selling\Sale::getSelection();
		$selectionSale['marketParent'][] = 'closed';

		$cPayment = self::excludeReconciliated(self::getPaymentsByExternalId($externalIds, ['sale' => $selectionSale]));

		foreach($cPayment as $ePayment) {
			$ePayment['isMarketOpen'] = self::isOpenMarketSale($ePayment['sale']);
		}

		return $cPayment;

	}

	/**
	 * Ce que le cahier propose pour une transaction promise : son règlement seul, et rien tant que son marché
	 * est ouvert, `reconciliate()` refusant un règlement que la clôture n'a pas figé.
	 */
	private static function getMemorizedCandidates(Transaction $e, \payment\Payment $ePaymentMemorized): \Collection {

		if($ePaymentMemorized['isMarketOpen']) {
			return new \Collection();
		}

		$ePaymentMemorized['gap'] = round($e->getSignedAmount() - $ePaymentMemorized['amountIncludingVat'], 2);

		return new \Collection([$ePaymentMemorized]);

	}

	/**
	 * Une transaction dont un règlement porte l'identifiant lui est promise : tant que son marché est ouvert,
	 * les passes du même jour la donneraient à un autre règlement du même montant.
	 */
	private static function excludeMemorized(\Collection $cTransaction): \Collection {

		$externalIds = array_values(array_filter($cTransaction->getColumn('paymentExternalId'), fn($externalId) => $externalId !== NULL));

		$cPayment = self::getPaymentsByExternalId($externalIds);

		return $cTransaction->find(fn($eTransaction) => (
			$eTransaction['paymentExternalId'] === NULL or
			$cPayment->offsetExists($eTransaction['paymentExternalId']) === FALSE
		));

	}

}
?>
