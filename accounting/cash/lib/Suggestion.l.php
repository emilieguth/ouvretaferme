<?php
namespace cash;

class SuggestionLib {

	/**
	 * Un cahier Stripe non relié n'accepte plus rien : ni saisie manuelle, ni import de suggestion.
	 * Sans son compte il ne verrait jamais les frais prélevés et dériverait du solde réel.
	 */
	protected static function isSuspended(Register $eRegister): bool {
		return $eRegister->isStripeUnlinked();
	}

	/**
	 * Un cahier alimenté par un partenaire ne suggère rien : relié, l'import écrit lui-même dans le
	 * brouillard tout ce qu'il a su rapprocher, et le reste s'affiche en transactions à rapprocher ;
	 * Stripe pas encore relié, il est suspendu. Dans les deux cas il n'y a aucune décision à proposer.
	 *
	 * Seul `getForSaleWithoutTransaction()` échappe à la règle : c'est justement ce que l'import
	 * n'a pas retrouvé chez le partenaire, et que rien d'autre ne signalerait.
	 */
	protected static function hasSuggestions(Register $eRegister): bool {
		return ($eRegister->isFedByPartner() === FALSE);
	}

	protected static function getPartnerPayments(Register $eRegister): ?array {

		if($eRegister->isLinked() === FALSE) {
			return NULL;
		}

		return Transaction::model()
			->select(['payment'])
			->whereRegister($eRegister)
			->whereStatus(Transaction::RECONCILED)
			->getCollection()
			->getColumnCollection('payment')
			->getIds();

	}

	public static function getForCashflow(Register $eRegister, string $registerStartDate, string $registerCloseDate): \Collection {

		if(self::hasSuggestions($eRegister) === FALSE) {
			return new \Collection();
		}

		$eMethod = $eRegister['paymentMethod'];

		$schemes = \bank\MethodLib::getSchemesByFqn($eMethod['fqn']);

		if(empty($schemes)) {
			return new \Collection();
		}

		$memoLikeWhereFunctions = [];
		foreach($schemes as $scheme) {
			$memoLikeWhereFunctions[] = fn() => $this->whereMemo('LIKE', $scheme);
		}

		return self::getWaiting(Cash::BANK_CASHFLOW, $registerCloseDate)
			->whereDate('>=', $registerStartDate)
			->whereType(\bank\Cashflow::CREDIT, if: $eMethod['fqn'] !== \payment\MethodLib::CASH)
			->or(...$memoLikeWhereFunctions)
			->getCollection();

	}

	/**
	 * Le sens que prend en caisse un mouvement bancaire : ce qui entre en banque sort de la caisse,
	 * et réciproquement.
	 */
	public static function getCashType(\bank\Cashflow $eCashflow): string {

		return match($eCashflow['type']) {
			\bank\Cashflow::CREDIT => Cash::DEBIT,
			\bank\Cashflow::DEBIT => Cash::CREDIT,
		};

	}

	/**
	 * Cash déjà saisis manuellement (BANK_MANUAL, non rapprochés, non supprimés) dont le montant et le sens
	 * correspondent à ce Cashflow, tous registres de la structure confondus. Une ligne supprimée reste en
	 * base : rapprochée, elle laisserait l'opération bancaire liée à une ligne qu'aucun cahier ne montre.
	 */
	public static function getCashForCashflow(\bank\Cashflow $eCashflow): \Collection {

		$type = self::getCashType($eCashflow);

		return Cash::model()
			->select(Cash::getSelection())
			->whereSource(Cash::BANK_MANUAL)
			->whereCashflow(NULL)
			->whereStatus('!=', Cash::DELETED)
			->whereType($type)
			->sort(['date' => SORT_DESC])
			->getCollection()
			->find(fn($eCash) => self::isCompatibleForReconciliation($eCash, $eCashflow));

	}

	/**
	 * Pose sur chaque suggestion bancaire les lignes de caisse déjà saisies à la main qui lui
	 * correspondent, sous la clé `cCashMatch`.
	 *
	 * Une saisie manuelle n'est rattachée à aucun mouvement bancaire : le mouvement continue donc
	 * d'être proposé à l'import alors que sa contrepartie figure déjà au cahier, et l'importer
	 * l'y ferait entrer une seconde fois. Le cahier a besoin de le savoir pour proposer le
	 * rapprochement plutôt que l'import.
	 *
	 * Le critère est celui de `isCompatibleForReconciliation()` : la suggestion porte déjà le sens
	 * pris en caisse et le montant restant à rapprocher, relire le mouvement n'apprendrait rien.
	 */
	public static function fillCashMatch(\Collection $cSuggestion): void {

		if($cSuggestion->empty()) {
			return;
		}

		$cCash = Cash::model()
			->select(Cash::getSelection())
			->whereSource(Cash::BANK_MANUAL)
			->whereCashflow(NULL)
			->whereStatus('!=', Cash::DELETED)
			->sort(['date' => SORT_DESC])
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {

			$eSuggestion['cCashMatch'] = $cCash->find(fn($eCash) => (
				$eCash['type'] === $eSuggestion['type'] and
				abs($eCash['amountIncludingVat'] - $eSuggestion['amountIncludingVat']) < 0.01
			));

		}

	}

	private static function isCompatibleForReconciliation(Cash $eCash, \bank\Cashflow $eCashflow): bool {

		return (
			$eCash['type'] === self::getCashType($eCashflow) and
			abs($eCash['amountIncludingVat'] - abs($eCashflow->getReconciliationMissing())) < 0.01
		);

	}

	public static function getForInvoice(Register $eRegister, string $registerStartDate, string $registerCloseDate): \Collection {

		if(self::hasSuggestions($eRegister) === FALSE) {
			return new \Collection();
		}

		return self::getWaiting(Cash::SELL_INVOICE, $registerCloseDate)
			->where('m1.method', 'IN', RegisterLib::getPaymentMethodIds($eRegister))
			->where('m1.paidAt', '>=', $registerStartDate)
			->getCollection();

	}

	public static function getForInvoicing(Register $eRegister, string $registerStartDate, string $registerCloseDate): \Collection {

		if(self::hasSuggestions($eRegister) === FALSE) {
			return new \Collection();
		}

		return self::getWaiting(Cash::INVOICING, $registerCloseDate)
			->where('m1.method', 'IN', RegisterLib::getPaymentMethodIds($eRegister))
			->where('m1.paidAt', '>=', $registerStartDate)
			->getCollection();

	}

	public static function getForSale(Register $eRegister, string $registerStartDate, string $dateAfter): \Collection {

		if(self::hasSuggestions($eRegister) === FALSE) {
			return new \Collection();
		}

		$cSuggestion = self::getWaiting(Cash::SELL_SALE, $dateAfter, eRegister: $eRegister)
			->where('m1.paidAt', '>=', $registerStartDate)
			->getCollection();

		self::fillMarketCustomer($cSuggestion);
		self::fillDeliveryFinancialYear($cSuggestion);

		return $cSuggestion;

	}

	/**
	 * Le cahier écrit une vente à la date de son paiement. Une vente livrée sur un exercice et payée sur un autre y
	 * entre donc dans l'exercice du paiement : c'est juste quand elle a été payée plus tard, et c'est un double compte
	 * quand l'exercice de la livraison a déjà reçu ce paiement, d'une vente marquée payée à la mauvaise date (structure
	 * 92, ventes de 2025 marquées payées en juillet 2026). `eFinancialYearDelivery` porte l'exercice de la livraison
	 * quand il n'est pas celui du paiement, pour que l'écran le signale avant l'import.
	 */
	private static function fillDeliveryFinancialYear(\Collection $cSuggestion): void {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		foreach($cSuggestion as $eSuggestion) {

			$eSuggestion['eFinancialYearDelivery'] = new \financialYear\FinancialYear();

			if($cFinancialYear->empty()) {
				continue;
			}

			$eFinancialYearDelivery = \financialYear\FinancialYearLib::getFinancialYearForDate($eSuggestion['sale']['deliveredAt'], $cFinancialYear);
			$eFinancialYearPayment = \financialYear\FinancialYearLib::getFinancialYearForDate($eSuggestion['date'], $cFinancialYear);

			if(
				$eFinancialYearDelivery->notEmpty() and
				$eFinancialYearDelivery->is($eFinancialYearPayment) === FALSE
			) {
				$eSuggestion['eFinancialYearDelivery'] = $eFinancialYearDelivery;
			}

		}

	}

	/**
	 * Les ventes que le cahier carte laisse aux cahiers reliés (`applyAwaiting()`), rangées sous le cahier qui
	 * les retient. Chacune porte ce qui la retient : les transactions en attente qui lui font face, le nombre
	 * de ventes de caisse retenues pour un total de marché, ou rien quand seul l'import suivant peut la prendre.
	 * `transactionsFrom` et `transactionsTo` bornent leurs jours : une vente se cherche le jour de son paiement
	 * et celui de sa livraison, ses transactions peuvent donc tomber sur deux jours. `untilClose` compte celles que la clôture au $closeDate enfermerait.
	 */
	public static function getAwaitingForSale(Register $eRegister, string $registerStartDate, ?string $closeDate): \Collection {

		$cRegisterAwaiting = new \Collection();

		if(
			self::hasSuggestions($eRegister) === FALSE or
			$eRegister['paymentMethod']->is(\payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CARD)) === FALSE
		) {
			return $cRegisterAwaiting;
		}

		$awaiting = self::getAwaiting();

		if($awaiting['before'] === NULL and $awaiting['payments'] === []) {
			return $cRegisterAwaiting;
		}

		$cSuggestion = self::getSaleByCashStatus(\payment\Payment::WAITING, $eRegister['closedAt'], FALSE, $eRegister, $awaiting)
			->where('m1.paidAt', '>=', $registerStartDate)
			->sort(['m1.paidAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

		self::fillMarketCustomer($cSuggestion);
		self::fillDeliveryFinancialYear($cSuggestion);

		foreach($cSuggestion as $eSuggestion) {

			$reason = $awaiting['reasons'][$eSuggestion['reference']] ?? [
				'eRegister' => $awaiting['registerBefore'],
				'cTransaction' => new \Collection(),
				'sales' => 0,
			];

			$days = array_map(fn($eTransaction) => substr($eTransaction['date'], 0, 10), $reason['cTransaction']->getArrayCopy());

			$eSuggestion['cTransactionAwaiting'] = $reason['cTransaction'];
			$eSuggestion['transactionsFrom'] = ($days === []) ? NULL : min($days);
			$eSuggestion['transactionsTo'] = ($days === []) ? NULL : max($days);
			$eSuggestion['salesAwaiting'] = $reason['sales'];

			$eRegisterAwaiting = $reason['eRegister'];

			if($cRegisterAwaiting->offsetExists($eRegisterAwaiting['id']) === FALSE) {
				$eRegisterAwaiting['cSuggestionAwaiting'] = new \Collection();
				$cRegisterAwaiting[$eRegisterAwaiting['id']] = $eRegisterAwaiting;
			}

			$eRegisterAwaiting['cSuggestionAwaiting']->append($eSuggestion);

		}

		foreach($cRegisterAwaiting as $eRegisterAwaiting) {
			$eRegisterAwaiting['untilClose'] = ($closeDate === NULL) ? 0 : self::countUntilClose([$eRegisterAwaiting['cSuggestionAwaiting']], $closeDate);
		}

		return $cRegisterAwaiting;

	}

	private static function fillMarketCustomer(\Collection $cSuggestion): void {

		$cSaleMarket = \selling\SaleLib::getByIds($cSuggestion->getColumnCollection('sale')->getColumnCollection('marketParent'), ['id', 'customer' => \selling\CustomerElement::getSelection()], index: 'id');

		foreach($cSuggestion as $eSuggestion) {
			if($eSuggestion['sale']->isMarketSale()) {
				$eSuggestion['customer'] = $cSaleMarket[$eSuggestion['sale']['marketParent']['id']]['customer'];
			}
		}

	}

	/**
	 * Les ventes réglées par carte dont l'import n'a retrouvé aucune transaction chez Stripe.
	 *
	 * Sans cette liste elles seraient invisibles : absentes du brouillard faute d'import, absentes
	 * des transactions à rapprocher faute de transaction tout court. Leur montant manquerait au
	 * cahier sans que rien ne le signale.
	 *
	 * Le filtre sur les règlements déjà rapprochés fait double emploi avec `cashStatus` dans le cas
	 * courant, l'import posant les deux ensemble ; il n'attrape que le rapprochement dont l'écriture
	 * a échoué, qu'il ne faut pas présenter comme une vente inconnue de Stripe.
	 *
	 * Bornées d'un côté par la première date disponible du cahier — rien ne peut plus entrer avant —
	 * et de l'autre par la fin de la dernière fenêtre importée : une vente réglée après elle n'a pas
	 * encore pu trouver sa transaction, et la signaler reprocherait à l'utilisateur un délai qui
	 * n'est pas le sien.
	 *
	 * Cette seconde borne suit l'import et non l'horloge : elle reste juste si le cron change
	 * d'heure ou de fréquence, et elle se referme d'elle-même quand la synchronisation est en panne,
	 * cas où le bandeau d'état porte déjà l'alerte.
	 */
	public static function getForSaleWithoutTransaction(Register $eRegister, string $registerStartDate, string $registerCloseDate, string $cashStatus = \payment\Payment::WAITING): \Collection {

		$payments = self::getPartnerPayments($eRegister);

		// Cahier non relié : aucune transaction n'est attendue, il n'y a rien à signaler
		if($payments === NULL) {
			return new \Collection();
		}

		// Aucune fenêtre acquise — jamais importé, ou tous les imports en échec : rien n'aurait pu
		// être retrouvé, donc rien à reprocher
		$eImportLast = ImportLib::getLastImport($eRegister, $eRegister->getPartner());

		if($eImportLast->empty()) {
			return new \Collection();
		}

		// La borne se prend au jour, pas à l'heure : `payment.paidAt` est une date sans heure, donc
		// un règlement du jour de l'import y vaut minuit et passerait pour antérieur à une fenêtre
		// close le matin même. Une vente n'est donc signalée qu'à partir du lendemain de l'import
		// qui aurait dû la couvrir — celui-ci englobe forcément la journée entière de la veille.
		$importDate = substr($eImportLast['endDate'], 0, 10);

		$cSuggestion = self::getSaleByCashStatus($cashStatus, $registerCloseDate, $eRegister->isFedByPartner(), $eRegister)
			->where('m1.method', $eRegister['paymentMethod'])
			->where('m1.paidAt', '>=', $registerStartDate)
			->where('m1.paidAt', '>=', $registerCloseDate, if: $cashStatus === \payment\Payment::IGNORED)
			->where('m1.paidAt', '<', $importDate)
			->where('m1.id', 'NOT IN', $payments, if: $payments !== [])
			->getCollection();

		self::fillMarketCustomer($cSuggestion);
		self::fillDeliveryFinancialYear($cSuggestion);

		return $cSuggestion;

	}

	/**
	 * Ce mouvement bancaire porte-t-il la marque d'un versement du compte de ce cahier ?
	 *
	 * Le libellé est le seul critère disponible, Stripe n'identifiant le compte destinataire que par
	 * ses quatre derniers chiffres. C'est la lecture en PHP des motifs que `getForCashflowWithoutCash()`
	 * passe en SQL : les deux disent donc la même chose, l'une pour lister, l'autre pour trancher un
	 * mouvement précis.
	 */
	private static function isPartnerCashflow(Register $eRegister, \bank\Cashflow $eCashflow): bool {

		$eRegister->expects(['paymentMethod' => ['fqn']]);

		if($eCashflow->empty() or $eCashflow['type'] !== \bank\Cashflow::CREDIT) {
			return FALSE;
		}

		$memo = $eCashflow['memo'] ?? '';
		$payoutSchemes = self::getPayoutSchemes($eRegister);

		return (
			in_array($eRegister['paymentMethod']['fqn'], \bank\MethodLib::getFqnsByText($memo)) and
			($payoutSchemes === [] or \bank\MethodLib::isTextMatchingSchemes($memo, $payoutSchemes))
		);

	}

	/**
	 * Les motifs qui distinguent un versement du partenaire d'un autre mouvement dont le libellé le nomme, vide
	 * quand le nom du partenaire suffit.
	 */
	private static function getPayoutSchemes(Register $eRegister): array {
		return CashSetting::PAYOUT_SCHEMES[$eRegister['paymentMethod']['fqn']] ?? [];
	}

	/**
	 * Ce cahier relié accepte-t-il ce mouvement bancaire ?
	 *
	 * Les deux mêmes conditions que celles qu'`import()` oppose à un cahier Stripe, posées avant de
	 * proposer le geste plutôt qu'au moment de l'écrire : les tenir ici évite qu'un écran offre ce que
	 * l'écriture refusera.
	 */
	public static function acceptCashflow(Register $eRegister, \bank\Cashflow $eCashflow): bool {

		return (
			self::isSuspended($eRegister) === FALSE and
			self::isPartnerCashflow($eRegister, $eCashflow)
		);

	}

	/**
	 * Une ligne de banque que le cahier Stripe relié de la structure prend : un versement, qui ne dit pas quelle vente il
	 * paie. Elle se rapproche par ce cahier, jamais d'une vente ni d'une facture, quel que soit le mode du règlement
	 * (décidé le 2026-12-04). Sans cahier Stripe relié, elle n'a pas d'autre chemin et se rapproche comme une autre ligne.
	 *
	 * Le cahier se relit à chaque appel, jamais gardé en mémoire : sa liaison peut changer dans le même processus.
	 */
	public static function isStripePayout(\bank\Cashflow $eCashflow): bool {

		return self::isStripePayoutByRegister(self::getStripeRegister(), $eCashflow);

	}

	/** `isStripePayout()` avec le cahier déjà lu, pour une liste (`attachStripePayout()`) ou un calcul en série. */
	public static function isStripePayoutByRegister(Register $eRegister, \bank\Cashflow $eCashflow): bool {

		return (
			$eRegister->notEmpty() and
			self::acceptCashflow($eRegister, $eCashflow)
		);

	}

	/** Le cahier actif du mode carte bancaire par Stripe de la structure connectée, vide si elle n'en a pas. */
	public static function getStripeRegister(): Register {

		$eMethod = \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::ONLINE_CARD);

		if($eMethod->empty()) {
			return new Register();
		}

		return RegisterLib::getByPaymentMethod($eMethod);

	}

	/**
	 * Pose `isStripePayout` sur chaque ligne, que lit `\bank\Cashflow::acceptReconciliateDocument()`, en une seule
	 * lecture du cahier.
	 */
	public static function attachStripePayout(\Collection $cCashflow): void {

		$eRegister = self::getStripeRegister();

		foreach($cCashflow as $eCashflow) {
			$eCashflow['isStripePayout'] = self::isStripePayoutByRegister($eRegister, $eCashflow);
		}

	}

	/**
	 * Les mouvements bancaires qui portent un versement du compte Stripe et que rien ne rend au cahier :
	 * ni transaction rapprochée, ni ligne de caisse.
	 *
	 * C'est le pendant bancaire de `getForSaleWithoutTransaction()`, et le seul signal qui ne demande
	 * rien à Stripe : le versement est là, sur le compte en banque, et le cahier l'ignore. Un cahier
	 * relié ne présente aucune autre suggestion bancaire (`hasSuggestions()`).
	 *
	 * Le libellé est le seul critère disponible : Stripe n'identifie le compte destinataire que par
	 * ses quatre derniers chiffres. Les motifs sont ceux qui servent déjà à reconnaître un moyen de
	 * paiement dans un libellé bancaire, pas une seconde liste à tenir à jour.
	 *
	 * Bornée au début du cahier : rien ne peut entrer avant, et les versements antérieurs relèvent
	 * de la reprise, pas d'un oubli.
	 */
	public static function getForCashflowWithoutCash(Register $eRegister, string $registerStartDate): \Collection {

		$eRegister->expects(['paymentMethod' => ['fqn']]);

		if($eRegister->isLinked() === FALSE) {
			return new \Collection();
		}

		$schemes = \bank\MethodLib::getSchemesByFqn($eRegister['paymentMethod']['fqn']);

		if($schemes === []) {
			return new \Collection();
		}

		$memoLikeWhereFunctions = [];

		foreach($schemes as $scheme) {
			$memoLikeWhereFunctions[] = fn() => $this->where('m1.memo', 'LIKE', $scheme);
		}

		$payoutLikeWhereFunctions = [];

		foreach(self::getPayoutSchemes($eRegister) as $scheme) {
			$payoutLikeWhereFunctions[] = fn() => $this->where('m1.memo', 'LIKE', $scheme);
		}

		// Un versement soldé à la main ne porte pas son mouvement : il est au cahier quand même, et
		// se reconnaît aux critères du rapprochement automatique, même montant à cinq jours près
		$mTransactionManual = TransactionLib::applyManualPayout(new TransactionModel(), $eRegister)
			->where('s1.amount', new \Sql('m1.amount'))
			->where('DATE(s1.date) BETWEEN SUBDATE(m1.date, INTERVAL 5 DAY) AND ADDDATE(m1.date, INTERVAL 5 DAY)');

		return \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->join(Transaction::model(), 'm1.id = m2.cashflow', 'LEFT')
			->join(Cash::model(), 'm1.id = m3.cashflow AND m3.status != '.Cash::model()->format(Cash::DELETED), 'LEFT')
			->where('m2.id IS NULL')
			->where('m3.id IS NULL')
			->where('NOT '.$mTransactionManual->existsSql())
			->where('m1.type', \bank\Cashflow::CREDIT)
			->where('m1.status', '!=', \bank\Cashflow::DELETED)
			->where('m1.cashStatus', '!=', \bank\Cashflow::IGNORED)
			->where('m1.date', '>=', $registerStartDate)
			->or(...$memoLikeWhereFunctions)
			->or(...$payoutLikeWhereFunctions, if: $payoutLikeWhereFunctions !== [])
			->sort(['m1.date' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Une cagnotte rechargée par carte en ligne est un encaissement Stripe ou SumUp : l'argent arrive bien sur
	 * le compte, le cahier doit le constater. Sur un cahier relié, c'est l'import qui s'en charge,
	 * comme pour les ventes.
	 */
	public static function getForWallet(Register $eRegister, string $registerStartDate, string $registerCloseDate): \Collection {

		if(self::hasSuggestions($eRegister) === FALSE) {
			return new \Collection();
		}

		return self::getWaiting(Cash::WALLET, $registerCloseDate)
			->whereMethod('IN', RegisterLib::getPaymentMethodIds($eRegister))
			->where('m1.paidAt', '>=', $registerStartDate)
			->getCollection();

	}

	/**
	 * Toutes les suggestions d'un cahier, indexées par origine.
	 *
	 * Les cinq origines se chargent toujours ensemble, et le rapprochement des mouvements bancaires
	 * va avec : les séparer laissait à chaque appelant le soin de ne rien oublier.
	 */
	public static function getAllForRegister(Register $eRegister, string $registerStartDate): array {

		$cSuggestionAll = [
			Cash::BANK_CASHFLOW => self::getForCashflow($eRegister, $registerStartDate, $eRegister['closedAt']),
			Cash::INVOICING => self::getForInvoicing($eRegister, $registerStartDate, $eRegister['closedAt']),
			Cash::SELL_INVOICE => self::getForInvoice($eRegister, $registerStartDate, $eRegister['closedAt']),
			Cash::SELL_SALE => self::getForSale($eRegister, $registerStartDate, $eRegister['closedAt']),
			Cash::WALLET => self::getForWallet($eRegister, $registerStartDate, $eRegister['closedAt']),
		];

		self::fillCashMatch($cSuggestionAll[Cash::BANK_CASHFLOW]);

		return $cSuggestionAll;

	}

	/**
	 * Combien de suggestions une clôture au $closeDate laisserait derrière elle.
	 *
	 * Aucune n'est perdue, mais `importCreate()` redate au lendemain de la clôture tout ce qui
	 * tombe dans la période close : une vente du 6 août importée après une clôture au 21 entre au
	 * cahier le 22, à une date qui n'est pas la sienne. C'est ce que la carte de clôture annonce.
	 *
	 * Celles qui ont déjà une contrepartie saisie au cahier ne comptent pas : leur montant y est,
	 * il reste à les rapprocher, et `Cash::acceptReconcile()` le permet encore après la clôture.
	 */
	public static function countUntilClose(array $cSuggestionAll, string $closeDate): int {

		return self::getUntilClose($cSuggestionAll, $closeDate)->count();

	}

	/**
	 * Les suggestions que `countUntilClose()` compte, toutes origines dans une seule liste, de la plus ancienne à la
	 * plus récente : le panneau de validation les montre, et « Importer et valider » les importe.
	 */
	public static function getUntilClose(array $cSuggestionAll, string $closeDate): \Collection {

		$cSuggestionUntilClose = new \Collection();

		foreach(self::filterUntilClose($cSuggestionAll, $closeDate) as $cSuggestion) {
			$cSuggestionUntilClose->mergeCollection($cSuggestion);
		}

		return $cSuggestionUntilClose->sort([
			'date' => SORT_ASC,
			'reference' => SORT_ASC
		]);

	}

	/**
	 * Les suggestions que `getUntilClose()` rend, gardées par origine : le panneau d'import ouvert depuis le titre d'un
	 * mois montre ce que son bouton compte, rangé comme le panneau entier.
	 */
	public static function filterUntilClose(array $cSuggestionAll, string $closeDate): array {

		return array_map(fn(\Collection $cSuggestion) => $cSuggestion->find(fn($eSuggestion) => (
			$eSuggestion['date'] <= $closeDate and
			self::isOutside($eSuggestion)
		)), $cSuggestionAll);

	}

	/**
	 * Pose sur chaque suggestion la commission que son import écrira en plus d'elle (`cardFee`, NULL sans commission) :
	 * la ligne de frais d'une remise carte (`importCreateCardFee()`), lue par la même fonction que l'import.
	 */
	public static function fillCardFee(Register $eRegister, \Collection $cSuggestion): void {

		foreach($cSuggestion as $eSuggestion) {
			$eSuggestion['cardFee'] = NULL;
		}

		if($eRegister->acceptCardFee() === FALSE) {
			return;
		}

		$cSuggestionBank = $cSuggestion->find(fn($eSuggestion) => $eSuggestion['source'] === Cash::BANK_CASHFLOW);

		if($cSuggestionBank->empty()) {
			return;
		}

		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'type', 'amount', 'memo'])
			->whereId('IN', $cSuggestionBank->getColumn('reference'))
			->getCollection(index: 'id');

		foreach($cSuggestionBank as $eSuggestion) {
			$eSuggestion['cardFee'] = self::getCardFeeOnEntry($eRegister, $eSuggestion['type'], $eSuggestion['amountIncludingVat'], $cCashflow[$eSuggestion['reference']]);
		}

		// Comme `getCardFeeImported()` : une opération déjà entrée au cahier, supprimée comprise, n'a plus de commission
		$cSuggestionFee = $cSuggestionBank->find(fn($eSuggestion) => $eSuggestion['cardFee'] !== NULL);

		if($cSuggestionFee->empty()) {
			return;
		}

		$entered = Cash::model()
			->select('cashflow')
			->whereCashflow('IN', $cSuggestionFee->getColumn('reference'))
			->getColumn('cashflow')
			->getIds();

		foreach($cSuggestionFee as $eSuggestion) {

			if(in_array($eSuggestion['reference'], $entered)) {
				$eSuggestion['cardFee'] = NULL;
			}

		}

	}

	/**
	 * Importe des suggestions au cahier une à une, par `import()` comme « Importer dans le cahier » : une vente de
	 * marché s'y éclate en ses ventes, un mouvement bancaire y est rapproché. Les refus d'une ligne vont au
	 * FailWatch de l'appelant, et la transaction est la sienne.
	 */
	public static function importCollection(Register $eRegister, \Collection $cSuggestion): int {

		$nSuggestion = 0;

		foreach($cSuggestion as $eSuggestion) {
			if(self::import($eRegister, $eSuggestion['source'], $eSuggestion['reference'])->notEmpty()) {
				$nSuggestion++;
			}
		}

		if($nSuggestion > 0) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_IMPORT, ['register' => $eRegister, 'nSuggestion' => $nSuggestion]);
		}

		return $nSuggestion;

	}

	/**
	 * Les mêmes suggestions que `countUntilClose()`, comptées par mois pour la liste des mois : la tuile dit combien
	 * précèdent la validation proposée, la liste dit à quel mois chacune manque. Chaque mois de `$months` a son compte,
	 * zéro compris.
	 */
	public static function countByMonth(array $cSuggestionAll, array $months): array {

		$counts = array_fill_keys($months, 0);

		foreach($cSuggestionAll as $cSuggestion) {

			foreach($cSuggestion as $eSuggestion) {

				$month = mb_substr($eSuggestion['date'], 0, 7);

				if(array_key_exists($month, $counts) and self::isOutside($eSuggestion)) {
					$counts[$month]++;
				}

			}

		}

		return $counts;

	}

	/**
	 * Une suggestion manque-t-elle au cahier ? Celle qui a déjà une contrepartie saisie n'y manque pas : son montant y
	 * est, il reste à la rapprocher. Seules les suggestions bancaires portent `cCashMatch` (`fillCashMatch()`).
	 */
	private static function isOutside(\Element $eSuggestion): bool {

		return ($eSuggestion['cCashMatch'] ?? new \Collection())->empty();

	}

	/**
	 * Combien d'opérations la tuile « À importer » annonce, toutes origines confondues, avant comme après la
	 * clôture : le panneau qu'elle ouvre les montre toutes. Ce qui porte déjà une contrepartie au cahier y
	 * figure et compte donc ici, à la différence de `countUntilClose()`.
	 */
	public static function countAll(array $cSuggestionAll): int {

		return array_sum(array_map(fn(\Collection $cSuggestion) => $cSuggestion->count(), $cSuggestionAll));

	}

	/**
	 * Garde les suggestions datées jusqu'à `$until` compris, NULL pour ne pas borner : les gestes de masse d'un panneau
	 * borné (`?bound`, `index.p.php`) portent sur ce qu'il montre, et non sur tout le cahier.
	 */
	private static function filterUntil(\Collection $cSuggestion, ?string $until): void {

		if($until !== NULL) {
			$cSuggestion->filter(fn($e) => mb_substr($e['date'], 0, 10) <= $until);
		}

	}

	public static function ignoreByMethod(Register $eRegister, string $registerStartDate, string $registerCloseDate, string $filter, ?string $until = NULL): void {

		$nSuggestion = 0;

		Cash::model()->beginTransaction();

			$cCashflow = self::getForCashflow($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cCashflow->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cCashflow->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cCashflow, $until);

			if($cCashflow->notEmpty()) {

				\bank\Cashflow::model()
					->whereId('IN', $cCashflow->getColumn('reference'))
					->update([
						'cashStatus' => \payment\Payment::IGNORED
					]);

				$nSuggestion += $cCashflow->count();

			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForInvoice($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			if($cPayment->notEmpty()) {

				\payment\Payment::model()
					->whereId('IN', $cPayment->getColumn('reference'))
					->update([
						'cashStatus' => \payment\Payment::IGNORED
					]);

				$nSuggestion += $cPayment->count();

			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForSale($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			if($cPayment->notEmpty()) {

				\payment\Payment::model()
					->whereId('IN', $cPayment->getColumn('reference'))
					->update([
						'cashStatus' => \payment\Payment::IGNORED
					]);

				$nSuggestion += $cPayment->count();

			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForWallet($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			if($cPayment->notEmpty()) {

				\payment\Payment::model()
					->whereId('IN', $cPayment->getColumn('reference'))
					->update([
						'cashStatus' => \payment\Payment::IGNORED
					]);

				$nSuggestion += $cPayment->count();

			}

		Cash::model()->commit();

		if($nSuggestion > 0) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_IGNORE, [
				'register' => $eRegister,
				'nSuggestion' => $nSuggestion,
			]);

		}

	}

	public static function importByMethod(Register $eRegister, string $registerStartDate, string $registerCloseDate, string $filter, ?string $until = NULL): void {

		$nSuggestion = 0;

		Cash::model()->beginTransaction();

			$cCashflow = self::getForCashflow($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cCashflow->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cCashflow->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cCashflow, $until);

			// Une contrepartie déjà saisie à la main : l'importer la ferait figurer deux fois au
			// cahier. La suggestion reste affichée, avec le rapprochement à faire.
			self::fillCashMatch($cCashflow);

			$cCashflow->filter(fn($e) => $e['cCashMatch']->empty());

			foreach($cCashflow as $eCashflow) {
				if(self::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['reference'])->notEmpty()) {
					$nSuggestion++;
				}
			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForInvoice($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			foreach($cPayment as $ePayment) {
				if(self::import($eRegister, Cash::SELL_INVOICE, $ePayment['reference'])->notEmpty()) {
					$nSuggestion++;
				}
			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForSale($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			foreach($cPayment as $ePayment) {
				if(self::import($eRegister, Cash::SELL_SALE, $ePayment['reference'])->notEmpty()) {
					$nSuggestion++;
				}
			}

		Cash::model()->commit();

		Cash::model()->beginTransaction();

			$cPayment = self::getForWallet($eRegister, $registerStartDate, $registerCloseDate);

			if($filter === 'suggestions') {
				$cPayment->filter(fn($e) => $e['isAfter'] === TRUE);
			} else {
				$cPayment->filter(fn($e) => $e['isAfter'] === FALSE);
			}

			self::filterUntil($cPayment, $until);

			foreach($cPayment as $ePayment) {
				if(self::import($eRegister, Cash::WALLET, $ePayment['reference'])->notEmpty()) {
					$nSuggestion++;
				}
			}

		Cash::model()->commit();

		if($nSuggestion > 0) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_IMPORT, ['register' => $eRegister, 'nSuggestion' => $nSuggestion]);
		}

	}

	public static function import(Register $eRegister, string $source, int $reference, ?float $amount = NULL): Cash {

		// Le masquage des suggestions ne suffit pas : le POST reste contournable
		if(self::isSuspended($eRegister)) {
			throw new \NotExpectedAction('Register #'.$eRegister['id'].' is a Stripe register waiting to be linked');
		}

		// Un cahier relié n'accepte de la banque que ce qui porte la marque d'un versement de son
		// compte. `CashLib::create()` laisse désormais passer une ligne bancaire sans transaction ;
		// c'est ici que se vérifie le critère, et le POST est contournable — y faire entrer un
		// encaissement quelconque décalerait le cahier du compte. Un mouvement déjà rapproché d'un
		// versement déclaré par le partenaire en porte la preuve, quel que soit son libellé, et
		// n'appartient à aucun versement soldé à la main.
		if(
			$source === Cash::BANK_CASHFLOW and
			$eRegister->isFedByPartner()
		) {

			$eCashflow = \bank\CashflowLib::getById($reference);

			if(TransactionLib::getByCashflow($eRegister, $eCashflow)->empty()) {

				if(self::isPartnerCashflow($eRegister, $eCashflow) === FALSE) {
					throw new \NotExpectedAction('Cashflow #'.$reference.' is not a partner payout for register #'.$eRegister['id']);
				}

				if(TransactionLib::getManualPayoutsByCashflow($eRegister, $eCashflow)->notEmpty()) {
					throw new \FailAction('cash\Cash::importPayoutManual');
				}

			}

		}


		if($source === Cash::SELL_SALE) {

			$ePaymentGroup = self::getGroupReplacedBySales($reference);

			if($ePaymentGroup->notEmpty()) {

				if($eRegister->isFedByPartner()) {
					throw new \FailAction('cash\Cash::importSumupMarketLinked');
				}

				$eCash = new Cash();

				Cash::model()->beginTransaction();

					foreach(self::getSalePaymentsInsteadOfGroup($ePaymentGroup) as $payment) {

						$eCashSale = self::import($eRegister, Cash::SELL_SALE, $payment);

						if($eCashSale->notEmpty()) {
							$eCash = $eCashSale;
						}

					}

				Cash::model()->commit();

				return $eCash;

			}

		}

		// Ignorer un mouvement ne le retire que des suggestions du cahier : la banque ne montre pas ce choix
		// et continue d'offrir l'import, qui revient dessus. Sans cela, la lecture ci-dessous l'écarte et
		// l'import se conclut sur un succès sans rien écrire.
		if($source === Cash::BANK_CASHFLOW) {
			\bank\CashflowLib::restoreCashStatus($reference);
		}

		$eCashImport = self::getWaiting($source, $eRegister['closedAt'], $source === Cash::SELL_SALE and $eRegister->isFedByPartner(), $eRegister)
			->where('m1.id', $reference)
			->get();

		// Source déjà consommée par une ligne de caisse, ignorée ou devenue inéligible : rien à écrire.
		// La lecture précède l'ouverture de la transaction, sans quoi ce retour la laisserait ouverte.
		if($eCashImport->empty()) {
			return new Cash();
		}

		// `CashLib::create()` refuse à un cahier relié toute écriture sans transaction du partenaire
		if(
			$eRegister->isFedByPartner() and
			$eCashImport->offsetExists('payment') and
			TransactionLib::getByPayment($eRegister, $eCashImport['payment'])->empty()
		) {
			throw new \FailAction('cash\Cash::importWithoutTransaction');
		}

		if(
			$source === Cash::INVOICING and
			$eCashImport['invoicing']->isBuyer() and
			\financialYear\HasVatLib::check(\structure\Structure::getConnected(), \financialYear\FinancialYearLib::getByDate($eCashImport['date'])) === FALSE
		) {
			return new Cash();
		}

		Cash::model()->beginTransaction();

			$eCash = new Cash([
				'register' => $eRegister,
			]);

			$eCash->merge($eCashImport);

			if($source === Cash::SELL_SALE and $eCash['sale']->isMarketSale()) {
				$eCash['customer'] = \selling\SaleLib::getById($eCash['sale']['marketParent']['id'], ['customer' => \selling\CustomerElement::getSelection()])['customer'];
			}

			// La suggestion ne porte le mouvement bancaire que par son id, et le versement s'y reconnaît
			// à son montant, sa date et son sens
			$eCashflow = $eCash->offsetExists('cashflow')
				? \bank\CashflowLib::getById($eCash['cashflow'])
				: new \bank\Cashflow();

			// Une opération Stripe : la ligne hérite du lien vers la transaction, et les frais suivront.
			// Un encaissement est porté par son règlement, un versement par son mouvement bancaire.
			$eTransaction = match(TRUE) {
				$eCash->offsetExists('payment') => TransactionLib::getByPayment($eRegister, $eCash['payment']),
				$eCashflow->notEmpty() => TransactionLib::reconciliateCashflowWithPayout($eRegister, $eCashflow),
				default => new Transaction(),
			};

			// Plusieurs transactions d'un groupe paient ensemble la ligne de leur tête (`TransactionLib::reconciliateGroup()`)
			$cTransactionPaying = $eTransaction->notEmpty() ? TransactionLib::getPaying($eTransaction) : new \Collection();

			if($eTransaction->notEmpty()) {

				$eCash['transaction'] = $eTransaction;

				if($eTransaction->isPayout()) {
					$eCash['thirdParty'] = \thirdParty\ThirdPartyLib::getOrCreateByName(CashSetting::getThirdPartyName($eTransaction['partner']));
				} else {
					// Le cahier suit le compte du partenaire : une vente de caisse porte le jour où elle a été encaissée dans Ouvretaferme, pas celui du marché
					$eCash['date'] = substr($eTransaction['date'], 0, 10);
				}

			}

			// L'exercice de la journée, lu une fois pour toutes ses lignes : il choisit le compte d'un écart
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($eRegister->getImportDate($eCash['date']));

			switch($source) {

				case Cash::INVOICING :

					$ePayment = \payment\PaymentLib::getById($eCash['payment']);

					$eInvoicing = \invoicing\InvoicingLib::getById($eCash['invoicing']);

					self::importCreateFromRatios($eCash, $eInvoicing, $ePayment, $eFinancialYear);

					\payment\PaymentLib::lock($ePayment);

					break;

				case Cash::SELL_INVOICE :

					$ePayment = \payment\PaymentLib::getById($eCash['payment']);

					$eInvoice = \selling\InvoiceLib::getById($eCash['invoice']);

					$eInvoice['cSale'] = \selling\SaleLib::getByIds($eInvoice['sales']);
					$eInvoice['cItem'] = \selling\ItemLib::getBySales($eInvoice['cSale']);

					self::importCreateFromRatios($eCash, $eInvoice, $ePayment, $eFinancialYear);

					\payment\PaymentLib::lock($ePayment);

					break;

				case Cash::SELL_SALE :

					$ePayment = \payment\PaymentLib::getById($eCash['payment']);

					$eSale = \selling\SaleLib::getById($eCash['sale']);
					$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);

					self::importCreateFromRatios($eCash, $eSale, $ePayment, $eFinancialYear);

					if(
						$eTransaction->notEmpty() and
						$eSale->isMarketSale()
					) {
						self::importCreateGap($eCash, $eSale['hasVat'], round($cTransactionPaying->sum(fn($eTransactionPaying) => $eTransactionPaying->getSignedAmount()) - $ePayment['amountIncludingVat'], 2), $eFinancialYear);
					}

					\payment\PaymentLib::lock($ePayment);

					break;

				case Cash::WALLET :

					$ePayment = \payment\PaymentLib::getById($eCash['payment']);

					// L'écart part de la ligne avant son écriture, qui lui donne un id
					$eCashGap = clone $eCash;

					self::importCreate($eCash);

					// La cagnotte garde le montant envoyé au TPE, et le pourboire ajouté par le client n'est pas à lui
					if($eTransaction->notEmpty()) {
						self::importCreateGap($eCashGap, NULL, round($eTransaction->getSignedAmount() - $ePayment['amountIncludingVat'], 2), $eFinancialYear);
					}

					break;

				case Cash::BANK_CASHFLOW :

					// Le montant est affiché (+) que ça soit débit ou crédit dans la banque
					// => Si c'est un débit, il faut donc inverser le sens du montant
					// => Si le montant est négatif, l'utilisateur veut l'inverse de ce qui était prévu
					if($amount !== NULL) {

						if(
							($eCashflow['type'] === \bank\Cashflow::CREDIT and $amount > $eCashflow->getReconciliationMissing()) or
							($eCashflow['type'] === \bank\Cashflow::DEBIT and -1 * $amount < $eCashflow->getReconciliationMissing())
						) {

							// Aucune écriture n'a encore eu lieu : on referme le niveau de transaction
							// ouvert plus haut, un retour sec le laisserait ouvert jusqu'à la fin de la requête
							Cash::model()->commit();

							\Fail::log('Cash::amountTooMuch');

							return new Cash();

						}

						if($amount < 0) {

							switch($eCash['type']) {

								case Cash::DEBIT:
									$eCash['type'] = Cash::CREDIT;
									break;

								case Cash::CREDIT:
									$eCash['type'] = Cash::DEBIT;
									$eCash['amount'] = -1 * $amount;
									break;

							}

						} else {

							if($eCash['type'] === Cash::DEBIT) {
								$eCash['amount'] = -1 * $amount;
							}

						}
						$eCash['amountIncludingVat'] = abs($amount);
					}
					$eCash['cashflow'] = $eCashflow;

					// Lue avant que la ligne de la remise ne s'écrive : elle compte parmi les lignes qui ont
					// déjà porté l'opération
					$cardFee = self::getCardFeeImported($eRegister, $eCash, $eCashflow, $eTransaction);

					self::importCreate($eCash);

					if($cardFee !== NULL) {
						self::importCreateCardFee($eCash, $cardFee);
					}
					break;

			}

			foreach($cTransactionPaying as $eTransactionPaying) {
				TransactionLib::createFee($eTransactionPaying, $eCash);
			}

		Cash::model()->commit();

		return $eCash;

	}

	public static function importCreateFromRatios(Cash $eCash, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \payment\Payment $ePayment, \financialYear\FinancialYear $eFinancialYear): void {

		$eCash['date'] = $eCash['register']->getImportDate($eCash['date']);

		if($eCash['source'] === Cash::SELL_SALE and $eCash['sale']['profile'] === \selling\Sale::MARKET) {
			$amounts = \payment\PaymentMarketLib::getRatios($e, $ePayment);
		} else {
			$amounts = \payment\PaymentTransactionLib::getRatios($e, $ePayment);
		}

		$isIncoming = ($e instanceof \invoicing\Invoicing === FALSE or $e->isIncomingFlow());

		\selling\Sale::model()->beginTransaction();

		// Le choix du trop-perçu se lit sous le verrou de la pièce, dans la transaction qui écrit sa ligne : la ligne le
		// fige (`\payment\OverpaidLib::hasPaymentAccounted()`), et un choix fait entre-temps s'écrit tel qu'il est
		$eElementOverpaid = ($e instanceof \invoicing\Invoicing) ?
			new \selling\Sale() :
			$e->model()
				->select(array_merge(['id', 'overpaidAllocation', 'overpaidAllocationAmount', 'hasVat', 'taxes', 'vatByRate', 'paymentAmount', 'priceIncludingVat'], ($e instanceof \selling\Invoice) ? ['netPriceIncludingVat'] : []))
				->whereId($e)
				->getForUpdate();

		// Le pourboire va au compte que la pièce de banque lui donne : une ligne qui porte son compte ne se recalcule pas
		// d'après le règlement entier au journal (`preaccounting\FecCashLib::generateSellingLines()`), qui la compterait
		// une fois par ligne
		$tipAccounts = ($eElementOverpaid->notEmpty() and $eElementOverpaid['overpaidAllocation'] === \selling\Sale::TIP) ?
			\payment\PaymentTransactionLib::getTipAccounts($e, $ePayment, $eFinancialYear->isCashReceipts()) :
			[];

		foreach($amounts as $amount) {

			if($amount['amountIncludingVat'] > 0) {
				$amount['type'] = Cash::CREDIT;
				$multiplier = 1;
			} else {
				$amount['type'] = Cash::DEBIT;
				$multiplier = -1;
			}

			$amount['amountIncludingVat'] *= $multiplier;
			$amount['amountExcludingVat'] *= $multiplier;
			$amount['vat'] *= $multiplier;

			// Un remboursement qui rend seulement la somme choisie ne vend rien : sa ligne serait à zéro, à chaque taux
			if($amount['amountIncludingVat'] !== 0.0 or $ePayment['amountIncludingVat'] > 0.0) {
				self::importCreate((clone $eCash)->merge($amount));
			}

			if($amount['overpayment']) {

				$amount['overpayment'] = self::importCreateOverpaidAllocation($eCash, $eElementOverpaid, $ePayment, $amount['overpayment'], $tipAccounts);

			}

			if($amount['overpayment']) {

				$amount['type'] = $isIncoming ? Cash::CREDIT : Cash::DEBIT;
				$amount['amountIncludingVat'] = $amount['overpayment'];
				$amount['amountExcludingVat'] = $amount['overpayment'];
				$amount['vat'] = 0;
				$amount['vatRate'] = 0.0;
				$amount['accountNumber'] = \account\AccountLib::getGapAccountNumber($amount['overpayment'], $isIncoming ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, $eFinancialYear);

				$eCashCreate = (clone $eCash)->merge($amount);

				self::importCreate($eCashCreate);

			}

		}

		\selling\Sale::model()->commit();

	}

	/**
	 * Ce que la structure a choisi pour le trop-perçu de la pièce (`\payment\OverpaidLib`) prend sa part de celui du
	 * règlement : un pourboire en une ligne par taux, avec sa TVA, un versement en cagnotte ou une somme à rendre sur
	 * leur compte. Un remboursement reprend ce qu'il rend de la somme choisie (`importCreateOverpaidRefund()`).
	 * Rend le reste, que l'écart automatique porte.
	 */
	private static function importCreateOverpaidAllocation(Cash $eCash, \selling\Sale|\selling\Invoice $eElementOverpaid, \payment\Payment $ePayment, float $overpayment, array $tipAccounts): float {

		if(
			$eElementOverpaid->empty() or
			$eElementOverpaid['overpaidAllocation'] === NULL or
			$eElementOverpaid['overpaidAllocation'] === \selling\Sale::GAP
		) {
			return $overpayment;
		}

		if($overpayment < 0.0) {
			return self::importCreateOverpaidRefund($eCash, $eElementOverpaid, $ePayment, $overpayment, $tipAccounts);
		}

		// Le règlement prend du choix ce que l'ordre des règlements lui laisse, comme par la banque
		$allocatedByPayment = \payment\OverpaidLib::getAllocatedByPayment($eElementOverpaid, \payment\PaymentTransactionLib::getAll($eElementOverpaid, ['id', 'status', 'amountIncludingVat']));

		$allocated = round(min($overpayment, $allocatedByPayment[$ePayment['id']] ?? 0.0), 2);

		if($allocated === 0.0) {
			return $overpayment;
		}

		if($eElementOverpaid['overpaidAllocation'] === \selling\Sale::TIP) {

			foreach(\payment\OverpaidLib::getTipByVat($eElementOverpaid, $allocated) as $tip) {

				self::importCreate((clone $eCash)->merge([
					'type' => Cash::CREDIT,
					'hasVat' => $eElementOverpaid['hasVat'],
					'vatRate' => $tip['vatRate'],
					'amountIncludingVat' => $tip['amountIncludingVat'],
					'amountExcludingVat' => $tip['amountExcludingVat'],
					'vat' => $tip['vat'],
					'accountNumber' => $tipAccounts[(string)$tip['vatRate']],
				]));

			}

		} else {

			self::importCreate((clone $eCash)->merge([
				'type' => Cash::CREDIT,
				'hasVat' => $eElementOverpaid['hasVat'],
				'vatRate' => 0.0,
				'amountIncludingVat' => $allocated,
				'amountExcludingVat' => $allocated,
				'vat' => 0.0,
				'accountNumber' => self::getOverpaidAccountNumber($eElementOverpaid),
			]));

		}

		return round($overpayment - $allocated, 2);

	}

	/**
	 * Le remboursement de la somme choisie sort de la caisse en reprenant ce que le choix a crédité : le pourboire et sa
	 * TVA, une ligne par taux, ou le compte de la cagnotte ou de la somme à rendre. Il en reprend sa part, celle que
	 * `\payment\OverpaidLib::getRefundedByPayment()` lui donne dans la limite du montant choisi. Rend le reste, que
	 * l'écart automatique porte.
	 */
	private static function importCreateOverpaidRefund(Cash $eCash, \selling\Sale|\selling\Invoice $eElementOverpaid, \payment\Payment $ePayment, float $overpayment, array $tipAccounts): float {

		$refundedByPayment = \payment\OverpaidLib::getRefundedByPayment($eElementOverpaid, \payment\PaymentTransactionLib::getAll($eElementOverpaid));

		if(array_key_exists($ePayment['id'], $refundedByPayment) === FALSE) {
			return $overpayment;
		}

		$refunded = round(min(-$overpayment, $refundedByPayment[$ePayment['id']]), 2);

		if($eElementOverpaid['overpaidAllocation'] === \selling\Sale::TIP) {

			foreach(\payment\OverpaidLib::getTipByVat($eElementOverpaid, $refunded) as $tip) {

				self::importCreate((clone $eCash)->merge([
					'type' => Cash::DEBIT,
					'hasVat' => $eElementOverpaid['hasVat'],
					'vatRate' => $tip['vatRate'],
					'amountIncludingVat' => $tip['amountIncludingVat'],
					'amountExcludingVat' => $tip['amountExcludingVat'],
					'vat' => $tip['vat'],
					'accountNumber' => $tipAccounts[(string)$tip['vatRate']],
				]));

			}

		} else {

			self::importCreate((clone $eCash)->merge([
				'type' => Cash::DEBIT,
				'hasVat' => $eElementOverpaid['hasVat'],
				'vatRate' => 0.0,
				'amountIncludingVat' => $refunded,
				'amountExcludingVat' => $refunded,
				'vat' => 0.0,
				'accountNumber' => self::getOverpaidAccountNumber($eElementOverpaid),
			]));

		}

		return round($overpayment + $refunded, 2);

	}

	/** Le compte que crédite un trop-perçu versé en cagnotte ou choisi « à rendre ». */
	private static function getOverpaidAccountNumber(\selling\Sale|\selling\Invoice $eElementOverpaid): string {

		$eStructure = \structure\Structure::getConnected();

		$accountNumber = match($eElementOverpaid['overpaidAllocation']) {
			\selling\Sale::WALLET => $eStructure->conf(\selling\Configuration::class)['walletCustomerAccountNumber'],
			\selling\Sale::REFUND => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPOSIT_CLASS,
		};

		// Le compte des cagnottes est un réglage facultatif. Une ligne de vente sans compte serait lue au journal comme
		// la vente elle-même (`preaccounting\FecCashLib::generate()`) : rien ne s'écrit, la vente entre au cahier une
		// fois le compte renseigné. Le refus défait la transaction de l'import, ouverte sur la base commune et sur celle
		// de la structure.
		if($accountNumber === NULL) {

			\selling\Sale::model()->rollBack();
			Cash::model()->rollBack();

			throw new \FailAction('cash\Cash::importOverpaidWallet', ['eStructure' => $eStructure]);

		}

		return $accountNumber;

	}

	/**
	 * La ligne qui porte l'écart entre une transaction SumUp et la vente de caisse ou la cagnotte qui lui est
	 * rapprochée : le règlement reste à son montant, figé par la clôture du marché ou par le crédit de la cagnotte, et
	 * le cahier suit le compte. Le libellé dit un écart de règlement et jamais une remise : la cause n'est pas connue,
	 * et une remise se porterait sur la vente elle-même (avis de droit du lot remise-ecart, 14/12/2026).
	 */
	private static function importCreateGap(Cash $eCash, ?bool $hasVat, float $gap, \financialYear\FinancialYear $eFinancialYear): void {

		if($gap === 0.0) {
			return;
		}

		$eCashGap = (clone $eCash)->merge([
			'type' => ($gap > 0) ? Cash::CREDIT : Cash::DEBIT,
			'description' => TransactionUi::getGapText($eCash['description']),
			'amountIncludingVat' => abs($gap),
			'amountExcludingVat' => abs($gap),
			'hasVat' => $hasVat,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'accountNumber' => \account\AccountLib::getGapAccountNumber(abs($gap), ($gap > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, $eFinancialYear),
		]);

		self::importCreate($eCashGap);

	}

	/**
	 * La commission d'une remise carte que la banque crédite nette et dont le libellé donne le détail
	 * (« Brut 73,20e - com 0,28e »), sur un cahier carte tenu à la main. Rien quand l'opération n'entre
	 * pas en entier, puisque le brut et la commission décrivent le crédit entier.
	 *
	 * Une opération ne reçoit sa commission qu'à sa première entrée dans un cahier : toute ligne de caisse
	 * qui l'a déjà portée, supprimée comprise, l'écarte. C'est ce qui empêche de doubler une commission.
	 * Une opération entrée avant que la commission ne soit créée d'office a la sienne saisie à la main ou
	 * jamais, et une ligne de remise supprimée laisse au cahier la ligne de frais, que rien ne relie à elle :
	 * l'entrée suivante de la même opération n'en crée pas une seconde.
	 */
	private static function getCardFeeImported(Register $eRegister, Cash $eCash, \bank\Cashflow $eCashflow, Transaction $eTransaction): ?float {

		if($eTransaction->notEmpty()) {
			return NULL;
		}

		$fee = self::getCardFeeOnEntry($eRegister, $eCash['type'], $eCash['amountIncludingVat'], $eCashflow);

		if(
			$fee === NULL or
			Cash::model()->whereCashflow($eCashflow)->exists()
		) {
			return NULL;
		}

		return $fee;

	}

	/**
	 * La commission que `getCardFeeImported()` donne à une ligne de $type et de $amountIncludingVat entrée depuis
	 * $eCashflow, avant d'écarter une opération déjà entrée au cahier, hors opération d'un partenaire, qu'un cahier
	 * carte tenu à la main ne porte pas. La lit aussi `fillCardFee()`, pour que la validation annoncée après l'import
	 * compte la ligne de frais que l'import écrira.
	 */
	private static function getCardFeeOnEntry(Register $eRegister, string $type, float $amountIncludingVat, \bank\Cashflow $eCashflow): ?float {

		if(
			$eRegister->acceptCardFee() === FALSE or
			$eCashflow['type'] !== \bank\Cashflow::CREDIT or
			$type !== Cash::DEBIT or
			round($amountIncludingVat, 2) !== round($eCashflow['amount'], 2)
		) {
			return NULL;
		}

		return self::getCardFee($eCashflow['memo'], $eCashflow['amount']);

	}

	/**
	 * La commission que le libellé d'une remise carte donne, « Brut 1 026,52e - com 3,90e », si le brut moins la
	 * commission tombe au centime sur le montant crédité. Le millier se sépare par une espace, simple, insécable ou fine (`\Filter::THOUSANDS_SEPARATORS`).
	 */
	public static function getCardFee(?string $memo, float $amount): ?float {

		if($memo === NULL) {
			return NULL;
		}

		$number = '(\d{1,3}(?:['.\Filter::THOUSANDS_SEPARATORS.']\d{3})+(?:,\d{1,2})?|\d+(?:,\d{1,2})?)';

		if(preg_match('/brut\s+'.$number.'\s*e?\s*-\s*com\s+'.$number.'/iu', $memo, $match) !== 1) {
			return NULL;
		}

		$toFloat = function(string $value): float {
			\Filter::normalize('float', $value);
			return round((float)$value, 2);
		};

		$gross = $toFloat($match[1]);
		$fee = $toFloat($match[2]);

		if(
			$fee <= 0.0 or
			round($gross - $fee, 2) !== round($amount, 2)
		) {
			return NULL;
		}

		return $fee;

	}

	/**
	 * Comme les frais d'un partenaire (`TransactionLib::createFeeCash()`) : une sortie sans TVA sur le compte de frais
	 * du cahier, à défaut celui de la tenue. Sans tiers, comme les commissions que les structures saisissent.
	 */
	private static function importCreateCardFee(Cash $eCashRemittance, float $fee): void {

		$eRegister = $eCashRemittance['register'];
		$date = $eCashRemittance['date'];

		$accountNumber = $eRegister->getFeeAccountNumber($date);

		$eCashFee = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'amountIncludingVat' => $fee,
			// Pas de TVA sur une commission bancaire : posé explicitement, `createWithVat()` laisse ces
			// champs tels quels dès que la structure est assujettie
			'amountExcludingVat' => $fee,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'type' => Cash::DEBIT,
			'source' => Cash::BUY_MANUAL,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'description' => TransactionUi::getCardFeeText($date),
			'accountNumber' => $accountNumber,
		]);

		CashLib::create($eCashFee);

	}

	public static function importCreate(Cash $eCash): void {

		$eCash['date'] = $eCash['register']->getImportDate($eCash['date']);

		CashLib::create($eCash);

		switch($eCash['source']) {

			case Cash::BANK_CASHFLOW :
				\bank\CashflowLib::associateCash($eCash['cashflow'], $eCash);

				break;

			case Cash::INVOICING :
			case Cash::SELL_INVOICE :
			case Cash::SELL_SALE :
			case Cash::WALLET :

				\payment\Payment::model()->update($eCash['payment'], [
					'cash' => $eCash,
					'register' => $eCash['register'],
					'cashStatus' => \payment\Payment::VALID
				]);

				\selling\HistoryLib::createByPayments(\selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()->whereId($eCash['payment'])), 'invoice-cash-reconciled');

				break;

		}

	}

	public static function associateExisting(Cash $eCash, \bank\Cashflow $eCashflow): void {

		$eCash->expects(['transaction', 'accountingHash']);

		if($eCash->acceptReconcile() === FALSE or $eCashflow->acceptReconciliate() === FALSE) {
			throw new \Exception('Cash or Cashflow is not eligible for reconciliation');
		}

		if(self::isCompatibleForReconciliation($eCash, $eCashflow) === FALSE) {
			throw new \Exception('Cash and Cashflow are not compatible');
		}

		Cash::model()->beginTransaction();

			CashLib::reconcile($eCash, $eCashflow);

			// Une ligne saisie à la main ne porte de transaction que pour solder un versement
			// (`Transaction::getCashSource()`). C'est au versement que se lit son mouvement bancaire :
			// sans lui, `getForCashflowWithoutCash()` continuerait de réclamer ce mouvement.
			if($eCash['transaction']->notEmpty()) {
				TransactionLib::attachCashflow($eCash['transaction'], $eCashflow);
			}

			\bank\CashflowLib::associateCash($eCashflow, $eCash);

			\proof\CashLib::moveToCashflow($eCash, $eCashflow);

			// Le cash était déjà intégré en comptabilité avant ce rapprochement : ses écritures passent à l'opération bancaire
			if($eCash['accountingHash'] !== NULL) {
				\bank\ReconciliationLib::setImportedByCash($eCash, $eCashflow, $eCash['accountingHash']);
				\bank\CashflowLib::attachAccountedCash($eCashflow, $eCash);
			}

		Cash::model()->commit();

	}

	/**
	 * Le règlement groupé de marché que ses ventes de caisse remplacent, vide quand le règlement n'en est
	 * pas un ou se traite en entier. Deux cas : le groupé SumUp, jamais proposé, ses ventes de caisse
	 * s'importent une à une (`getWaiting()`) ; et le groupé d'un marché déjà éclaté sur son mode
	 * (`PaymentMarketLib::isMarketSplit()`), qu'importer en entier doublerait ce qui est déjà au cahier
	 * ou rapproché en banque.
	 */
	private static function getGroupReplacedBySales(int $reference): \payment\Payment {

		$ePayment = \payment\Payment::model()
			->select(['id', 'method' => ['fqn'], 'sale' => ['id', 'profile']])
			->whereId($reference)
			->whereStructure(\structure\Structure::getConnected())
			->get();

		if(
			$ePayment->empty() or
			$ePayment['method']->empty() or
			$ePayment['sale']->empty() or
			$ePayment['sale']['profile'] !== \selling\Sale::MARKET
		) {
			return new \payment\Payment();
		}

		if(
			$ePayment['method']['fqn'] !== \payment\MethodLib::SUMUP_CARD and
			\payment\PaymentMarketLib::isMarketSplit($ePayment['sale'], $ePayment['method']) === FALSE
		) {
			return new \payment\Payment();
		}

		return $ePayment;

	}

	/**
	 * Les règlements des ventes de caisse qui remplacent un groupé (`getGroupReplacedBySales()`). Seules
	 * les ventes de caisse livrées, encore en attente et sans mouvement bancaire sont rendues, un
	 * rapprochement en banque laissant `cashStatus` en attente ; `import()` relit de toute façon chacune
	 * par `getWaiting()`, qui porte les autres conditions.
	 */
	private static function getSalePaymentsInsteadOfGroup(\payment\Payment $ePaymentGroup): array {

		return \payment\Payment::model()
			->select('id')
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $ePaymentGroup['sale'])
			->where('m2.preparationStatus', \selling\Sale::DELIVERED)
			->where('m1.method', $ePaymentGroup['method'])
			->where('m1.cashStatus', \payment\Payment::WAITING)
			->where('m1.cashflow', NULL)
			->where('m1.structure', \structure\Structure::getConnected())
			->getCollection()
			->getIds();

	}

	public static function ignore(string $source, int $reference): void {

		if($source === Cash::SELL_SALE and self::isAwaiting($reference)) {
			throw new \FailAction('cash\Cash::ignoreAwaiting');
		}

		// Un groupé que ses ventes de caisse remplacent ne s'ignore pas en entier : l'ignorer écarterait
		// d'un coup toutes les ventes de caisse de son mode (`PaymentMarketLib::joinMarketHandled()`),
		// qui s'ignorent une à une
		if($source === Cash::SELL_SALE) {

			$ePaymentGroup = self::getGroupReplacedBySales($reference);

			if($ePaymentGroup->notEmpty()) {
				throw new \FailAction(($ePaymentGroup['method']['fqn'] === \payment\MethodLib::SUMUP_CARD) ? 'cash\Cash::ignoreSumupMarket' : 'cash\Cash::ignoreSplitMarket');
			}

		}

		$mSuggestion = self::getModule($source)
			->whereId($reference)
			->where('m1.cashStatus', \payment\Payment::WAITING);

		// Quatre des cinq sources lisent `payment\Payment`, qui vit dans la base commune : l'identifiant
		// posté y désigne aussi bien le règlement d'une autre structure. `bank\Cashflow` vit dans la base
		// de la structure connectée et ne porte pas de colonne `structure`.
		if($source !== Cash::BANK_CASHFLOW) {
			$mSuggestion->whereStructure(\structure\Structure::getConnected());
		}

		$ignored = $mSuggestion
			->update([
				'cashStatus' => \payment\Payment::IGNORED
			]);

		if($ignored > 0) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_IGNORE, [
				'register' => new Register(),
				'nSuggestion' => $ignored,
			]);

		}

	}

	/**
	 * Une vente ne reprend que depuis la pile des ventes écartées du cahier : un règlement groupé de
	 * marché que ses ventes de caisse remplacent reste écarté, sans quoi ces ventes se rouvriraient
	 * toutes (`PaymentMarketLib::getHandledCondition()`).
	 */
	public static function restore(Register $eRegister, int $reference): void {

		$startDate = CashLib::getInitialByRegister($eRegister)['date'];

		$cSuggestion = self::getForSaleWithoutTransaction($eRegister, $startDate, $eRegister['closedAt'], \payment\Payment::IGNORED)
			->find(fn($eSuggestion) => $eSuggestion['reference'] === $reference);

		if($cSuggestion->empty()) {
			return;
		}

		\payment\Payment::model()
			->whereId($reference)
			->whereStructure(\structure\Structure::getConnected())
			->whereCashStatus(\payment\Payment::IGNORED)
			->update([
				'cashStatus' => \payment\Payment::WAITING
			]);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_RESTORE, [
			'register' => $eRegister,
		]);

	}

	/**
	 * Défait `ignore()` sur la ligne qu'il a écartée, depuis la pastille qui le confirme ou depuis le
	 * marché dont le groupé est ignoré. Un règlement parti en comptabilité pendant qu'il était écarté
	 * le reste : importé ensuite au cahier, son encaissement entrerait deux fois en comptabilité.
	 */
	public static function cancelIgnore(string $source, int $reference): void {

		$mSuggestion = self::getModule($source)
			->whereId($reference)
			->where('m1.cashStatus', \payment\Payment::IGNORED);

		// Même borne que `ignore()`, pour la même raison : seul `bank\Cashflow` vit dans la base de la
		// structure connectée
		if($source !== Cash::BANK_CASHFLOW) {
			$mSuggestion
				->whereStructure(\structure\Structure::getConnected())
				->where('m1.accountingHash', NULL);
		}

		$restored = $mSuggestion
			->update([
				'cashStatus' => \payment\Payment::WAITING
			]);

		if($restored > 0) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_SUGGESTION_RESTORE, [
				'register' => new Register(),
			]);

		}

	}

	/**
	 * $acceptCanceled : un encaissement en ligne a bien eu lieu même si la vente est annulée ensuite.
	 * L'opération doit alors entrer dans le cahier, avec ses frais, et c'est l'avoir importé qui la
	 * neutralise. Sans ça le règlement resterait indéfiniment hors du cahier et le solde serait faux.
	 *
	 * $eRegister : le cahier qui lit les ventes, dont il borne le mode, ou dont l'import écrit ce que son
	 * rapprochement a choisi s'il est relié.
	 */
	protected static function getWaiting(string $source, ?string $registerCloseDate, bool $acceptCanceled = FALSE, Register $eRegister = new Register()): \ModuleModel {

		switch($source) {

			case Cash::BANK_CASHFLOW :

				return self::getModule($source)
					->select([
						'reference' => new \Sql('m1.id', 'int'),
						'cashflow' => fn($e) => new \bank\Cashflow(['id' => $e['reference']]),
						'date',
						'source' => fn() => Cash::BANK_CASHFLOW,
						'type' => fn($e) => match($e['type']) {
							\bank\Cashflow::CREDIT => Cash::DEBIT,
							\bank\Cashflow::DEBIT => Cash::CREDIT,
						},
						'isAfter' => fn($e) => ($registerCloseDate === NULL or $e['date'] >= $registerCloseDate),
						'amount' => fn($e) => \bank\CashflowLib::getReconciliationMissing($e['reference']),
						'amountIncludingVat' => fn($e) => abs(\bank\CashflowLib::getReconciliationMissing($e['reference'])),
						'description' => new \Sql('memo'),
						'customer' => fn() => new \selling\Customer(),
						'method' => fn() => new \payment\Method(),
						'cReconciliation' => new \bank\ReconciliationModel()
							->select(\bank\Reconciliation::getSelection())
							->delegateCollection('cashflow', propertyParent: 'reference'),
					])
					->whereCashStatus('!=', \bank\Cashflow::IGNORED)
					->or(
						fn() => $this->whereReconciliationStatus(NULL),
						fn() => $this->whereReconciliationStatus(\bank\Cashflow::PARTIAL),
					)
					->whereStatus(\bank\Cashflow::WAITING)
				;

			case Cash::INVOICING :

				$eStructure = \structure\Structure::getConnected();
				\structure\StructureLib::connectDatabase($eStructure);

				// La facture électronique vit dans la base de la structure et le règlement dans la base
				// commune : les factures des seuls règlements en attente de caisse se lisent d'abord, ce
				// qui borne la liste au retard du cahier et non à l'historique, puis le règlement se
				// borne à celles encore vivantes. L'encaissement (fr:212) n'est pas une clôture ici : il
				// est la conséquence du règlement que le cahier attend.
				$invoicingIds = new \payment\PaymentModel()
					->whereStructure($eStructure)
					->whereSource(\payment\Payment::INVOICING)
					->whereStatus(\payment\Payment::PAID)
					->whereCashStatus(\payment\Payment::WAITING)
					->whereInvoicing('!=', NULL)
					->getColumn('invoicing')
					->getIds();

				if($invoicingIds !== []) {

					$invoicingIds = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
						->whereId('IN', $invoicingIds)
						->where('priceIncludingVat != 0.0')
						->getColumn('id');

				}

				return self::getModule(Cash::INVOICING)
					->select([
						'reference' => new \Sql('m1.id', 'int'),
						'payment' => fn($e) => new \payment\Payment(['id' => $e['reference']]),
						'method' => ['name'],
						'type' => fn($e) => $e['invoicing']->isIncomingFlow() ? Cash::CREDIT : Cash::DEBIT,
						'amountIncludingVat' => fn($e) => abs($e['amountIncludingVat']),
						'date' => new \Sql('m1.paidAt'),
						'isAfter' => fn($e) => ($registerCloseDate === NULL or $e['date'] >= $registerCloseDate),
						'invoicing' => \invoicing\InvoicingElement::getSelection(),
						'source' => fn() => Cash::INVOICING,
						'description' => fn($e) => \invoicing\InvoicingUi::getName($e['invoicing']),
						'thirdParty' => fn($e) => \thirdParty\ThirdPartyLib::getById(\invoicing\InvoicingUi::getThirdPartyCounterpart($e['invoicing'])['id'])
					])
					->where('m1.invoicing', 'IN', $invoicingIds)
					->where('m1.cashStatus', \payment\Payment::WAITING)
					->where('m1.structure', $eStructure)
					->where('m1.source', \payment\Payment::INVOICING);


			case Cash::SELL_INVOICE :

				$eStructure = \structure\Structure::getConnected();

				return self::getModule(Cash::SELL_INVOICE)
					->join(\selling\Invoice::model()
						->select([
							'customer' => \selling\CustomerElement::getSelection(),
						]), 'm1.invoice = m2.id')
					->select([
						'reference' => new \Sql('m1.id', 'int'),
						'payment' => fn($e) => new \payment\Payment(['id' => $e['reference']]),
						'method' => ['name'],
						'type' => fn($e) => ($e['amountIncludingVat'] > 0) ? Cash::CREDIT : Cash::DEBIT, // Vérifier avant la ligne amountIncludingVat
						'amountIncludingVat' => fn($e) => abs($e['amountIncludingVat']),
						'date' => new \Sql('m1.paidAt'),
						'isAfter' => fn($e) => ($registerCloseDate === NULL or $e['date'] >= $registerCloseDate),
						'invoice' => \selling\InvoiceElement::getSelection(),
						'source' => fn() => Cash::SELL_INVOICE,
						'description' => fn($e) => \selling\InvoiceUi::getName($e['invoice'])
					])
					->where('m2.status', \selling\Invoice::GENERATED)
					->where('m1.cashStatus', \payment\Payment::WAITING)
					->where('m1.structure', $eStructure)
					->where('m1.source', \payment\Payment::INVOICE)
					->where('m2.invoicing', NULL)
					->where('m2.priceIncludingVat != 0.0');

			case Cash::SELL_SALE :
				return self::getSaleByCashStatus(\payment\Payment::WAITING, $registerCloseDate, $acceptCanceled, $eRegister);

			case Cash::WALLET :

				$eStructure = \structure\Structure::getConnected();

				return self::getModule(Cash::WALLET)
					->join(\payment\Wallet::model()->select([
						'customer' => \selling\CustomerElement::getSelection(),
					]), 'm1.wallet = m2.id')
					->select([
						'reference' => new \Sql('m1.id', 'int'),
						'payment' => fn($e) => new \payment\Payment(['id' => $e['reference']]),
						'method' => ['name'],
						'date' => new \Sql('m1.paidAt'),
						'isAfter' => fn($e) => ($registerCloseDate === NULL or $e['date'] >= $registerCloseDate),
						'wallet' => \payment\WalletElement::getSelection(),
						'source' => fn() => Cash::WALLET,
						'type' => fn($e) => match($e['wallet']['source']) {
							\payment\Wallet::IN_PAYMENT => Cash::CREDIT,
							\payment\Wallet::OUT_PAYMENT => Cash::DEBIT
						},
						'amountIncludingVat' => fn($e) => abs($e['amountIncludingVat']),
						'description' => fn($e) => \payment\WalletUi::getText($e['wallet']['source'])
					])
					->where('m1.cashStatus', \payment\Payment::WAITING)
					->where('m1.structure', $eStructure)
					->where('m2.source', 'IN', \payment\PaymentSetting::WALLET_SOURCE_PAYMENTS);

		}

	}

	/**
	 * Le cahier carte laisse à un cahier relié les règlements carte que celui-ci peut encore prendre : sans
	 * quoi le même encaissement s'écrirait deux fois, par le cahier carte puis par l'import du partenaire.
	 */
	private static function applyAwaiting(\ModuleModel $mPayment, Register $eRegister, ?array $awaiting): void {

		if($eRegister['paymentMethod']->is(\payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CARD)) === FALSE) {
			return;
		}

		// Seul un règlement « Carte bancaire » peut être pris par l'import d'un cahier relié : la borne ne retient
		// jamais un règlement d'un mode que le cahier reçoit (`RegisterMethodLib`), qu'aucun import ne prendra.
		// Les règlements de `payments` sont tous « Carte bancaire » (`getAwaiting()`)
		$method = (int)$eRegister['paymentMethod']['id'];

		if($awaiting === NULL) {

			['before' => $before, 'payments' => $payments] = self::getAwaiting();

			$mPayment
				->where('(m1.method != '.$method.' OR m1.paidAt < '.\payment\Payment::model()->format($before).')', if: $before !== NULL)
				->where('m1.id', 'NOT IN', $payments, if: $payments !== []);

			return;

		}

		// Le contraire exact de la lecture du cahier : ce qu'elle écarte, et rien d'autre
		$conditions = [];

		if($awaiting['before'] !== NULL) {
			$conditions[] = 'm1.paidAt >= '.\payment\Payment::model()->format($awaiting['before']);
		}

		if($awaiting['payments'] !== []) {
			$conditions[] = 'm1.id IN ('.implode(', ', $awaiting['payments']).')';
		}

		$mPayment->where(($conditions === []) ? '0' : '(m1.method = '.$method.' AND ('.implode(' OR ', $conditions).'))');

	}

	private static function isAwaiting(int $reference): bool {

		$ePayment = \payment\Payment::model()
			->select(['id', 'paidAt', 'method'])
			->whereId($reference)
			->whereStructure(\structure\Structure::getConnected())
			->get();

		if(
			$ePayment->empty() or
			$ePayment['method']->is(\payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CARD)) === FALSE
		) {
			return FALSE;
		}

		['before' => $before, 'payments' => $payments] = self::getAwaiting();

		return (
			($before !== NULL and $ePayment['paidAt'] >= $before) or
			in_array($ePayment['id'], $payments, TRUE)
		);

	}

	/**
	 * Ce que les cahiers reliés actifs de la structure peuvent encore prendre parmi les règlements carte :
	 * - `before` : tout règlement payé depuis ce jour, que l'import suivant d'un des cahiers peut encore
	 *   rapprocher. C'est le plus ancien de leurs derniers imports, pour qu'un règlement reste retenu
	 *   tant qu'un seul cahier peut le prendre : à la 7, un cahier Stripe et un cahier SumUp. Un
	 *   cahier jamais importé ne retient rien, sans quoi le cahier carte attendrait pour toujours ; un
	 *   cahier dont le dernier import réussi date de plus de `PARTNER_IMPORT_STALE_DELAY` non plus, sa
	 *   connexion étant perdue (décidé le 25/09/2026). `registerBefore` est le cahier qui fixe cette borne.
	 * - `payments` : les règlements plus anciens qui répondent, le même jour et à l'écart près, à une
	 *   transaction en attente d'un cahier relié, donc que sa file peut proposer. Sur-ensemble de ce
	 *   que la file propose, borné comme elle par `PARTNER_RECONCILIATION_DELAY`, et par la date de reprise
	 *   (`RepriseLib`) quand l'import en a posé une : ce qui la précède ne se rapprochera plus. Le groupé carte
	 *   d'un marché est retenu dès qu'une de ses ventes de caisse l'est, les deux ne pouvant pas partir
	 *   chacun de son côté (`PaymentMarketLib::getSplitCondition()`).
	 * - `reasons` : pour chacun de ces règlements, le cahier qui le retient, les transactions en attente qui
	 *   lui font face et, pour un groupé de marché, le nombre de ses ventes de caisse retenues.
	 *
	 * @return array{before: ?string, registerBefore: Register, payments: int[], reasons: array<int, array{eRegister: Register, cTransaction: \Collection, sales: int}>}
	 */
	private static function getAwaiting(): array {

		$eStructure = \structure\Structure::getConnected();
		$eMethodCard = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CARD);

		$stale = date('Y-m-d H:i:s', \Clock::shift('- '.CashSetting::PARTNER_IMPORT_STALE_DELAY));

		$imports = [];

		foreach(RegisterLib::getActive()->find(fn($eRegister) => $eRegister->isLinked()) as $eRegister) {

			$eImportLast = ImportLib::getLastImport($eRegister, $eRegister->getPartner());

			if($eImportLast->notEmpty() and $eImportLast['endDate'] >= $stale) {
				$imports[] = [$eRegister, $eImportLast];
			}

		}

		$none = ['before' => NULL, 'registerBefore' => new Register(), 'payments' => [], 'reasons' => []];

		if($imports === [] or $eMethodCard->empty()) {
			return $none;
		}

		usort($imports, fn($first, $second) => strcmp($first[1]['endDate'], $second[1]['endDate']));

		// Même borne au jour que `getForSaleWithoutTransaction()` : `payment.paidAt` est une date sans heure
		$before = substr($imports[0][1]['endDate'], 0, 10);
		$registerBefore = $imports[0][0];

		$from = date('Y-m-d', \Clock::shift('- '.CashSetting::PARTNER_RECONCILIATION_DELAY));

		// Modèles neufs : `applyAwaiting()` tourne pendant que l'appelant construit sa requête sur `Payment::model()`
		$mPayment = new \payment\PaymentModel()
			->select([
				'id', 'amountIncludingVat', 'paidAt',
				'sale' => ['profile', 'marketParent', 'deliveredAt']
			])
			->join(new \selling\SaleModel(), 'm1.sale = m2.id');

		$cPayment = \payment\PaymentMarketLib::joinMarketHandled($mPayment)
			->where('m1.structure', $eStructure)
			->where('m1.method', $eMethodCard)
			->where('m1.cashStatus', \payment\Payment::WAITING)
			->where('m1.paidAt', '<', $before)
			->where('m1.paidAt >= '.\payment\Payment::model()->format($from).' OR m2.deliveredAt >= '.\payment\Payment::model()->format($from))
			->where('m2.profile', 'IN', [\selling\Sale::SALE, \selling\Sale::SALE_MARKET])
			->getCollection();

		if($cPayment->empty()) {
			return ['registerBefore' => $registerBefore, 'before' => $before] + $none;
		}

		$payments = [];

		foreach($cPayment as $ePayment) {
			$payments[$ePayment['id']] = [
				'days' => TransactionLib::getPaymentDays($ePayment),
				'amount' => $ePayment['amountIncludingVat'],
			];
		}

		$reasons = [];

		foreach($imports as [$eRegister, $eImportLast]) {

			$gap = TransactionLib::getManualGapMax($eRegister->getPartner(), $eMethodCard);
			$reprise = $eImportLast['result']['reprise']['date'] ?? NULL;

			$transactionsByDay = [];

			foreach(TransactionLib::getWaitingFacing(
				$eRegister,
				array_map(fn($payment) => $payment + ['gap' => $gap], array_values($payments)),
				from: ($reprise === NULL) ? $from : max($from, $reprise)
			) as $eTransaction) {
				$transactionsByDay[substr($eTransaction['date'], 0, 10)][] = $eTransaction;
			}

			foreach($payments as $paymentId => ['days' => $days, 'amount' => $amount]) {
				foreach($days as $day) {
					foreach($transactionsByDay[$day] ?? [] as $eTransaction) {
						// En centimes, comme la file (`getProposableIds()`) : en flottants, 1,14 contre 2,14 dépasse 1,00
						if(abs(TransactionLib::getAmountKey(abs($amount)) - TransactionLib::getAmountKey(abs($eTransaction['amount']))) <= TransactionLib::getAmountKey($gap)) {
							$reasons[$paymentId] ??= ['eRegister' => $eRegister, 'cTransaction' => new \Collection(), 'sales' => 0];
							$reasons[$paymentId]['cTransaction'][$eTransaction['id']] = $eTransaction;
						}
					}
				}
			}

		}

		$markets = [];

		foreach($cPayment as $ePayment) {
			if(isset($reasons[$ePayment['id']]) and $ePayment['sale']['profile'] === \selling\Sale::SALE_MARKET) {
				$markets[$ePayment['sale']['marketParent']['id']][] = $reasons[$ePayment['id']]['eRegister'];
			}
		}

		if($markets !== []) {

			$cPaymentGroup = new \payment\PaymentModel()
				->select(['id', 'sale'])
				->whereStructure($eStructure)
				->whereSale('IN', array_keys($markets))
				->whereMethod($eMethodCard)
				->whereCashStatus(\payment\Payment::WAITING)
				->getCollection();

			foreach($cPaymentGroup as $ePaymentGroup) {

				$registers = $markets[$ePaymentGroup['sale']['id']];

				$reasons[$ePaymentGroup['id']] ??= ['eRegister' => $registers[0], 'cTransaction' => new \Collection(), 'sales' => 0];
				$reasons[$ePaymentGroup['id']]['sales'] = count($registers);

			}

		}

		return ['before' => $before, 'registerBefore' => $registerBefore, 'payments' => array_keys($reasons), 'reasons' => $reasons];

	}

	private static function getSaleByCashStatus(string $cashStatus, ?string $registerCloseDate, bool $acceptCanceled, Register $eRegister, ?array $awaiting = NULL): \ModuleModel {

		$eStructure = \structure\Structure::getConnected();
		$eMethodSumup = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::SUMUP_CARD);

		$mPayment = self::getModule(Cash::SELL_SALE)
			->join(\selling\Sale::model()->select([
				'customer' => \selling\CustomerElement::getSelection(),
			]), 'm1.sale = m2.id')
			->select([
				'reference' => new \Sql('m1.id', 'int'),
				'payment' => fn($e) => new \payment\Payment(['id' => $e['reference']]),
				'method' => ['name'],
				'date' => new \Sql('m1.paidAt'),
				'isAfter' => fn($e) => ($registerCloseDate === NULL or $e['date'] >= $registerCloseDate),
				'sale' => \selling\SaleElement::getSelection(),
				'source' => fn() => Cash::SELL_SALE,
				'type' => fn($e) => ($e['amountIncludingVat'] > 0) ? Cash::CREDIT : Cash::DEBIT, // Vérifier avant la ligne amountIncludingVat
				'amountIncludingVat' => fn($e) => abs($e['amountIncludingVat']),
				'description' => fn($e) => \selling\SaleUi::getName($e['sale'])
			])
			->where('m1.cashStatus', $cashStatus)
			->where('NOT '.\payment\PaymentMarketLib::getTakenCondition('m1'))
			->where('m1.structure', $eStructure)
			->where('m2.preparationStatus', 'IN', $acceptCanceled ? CashSetting::SALE_STATUSES_PARTNER : CashSetting::SALE_STATUSES)
			->where('m2.invoice', NULL)
			// Un marché se ventile par ses ventes de caisse (`PaymentMarketLib::getRatios()`), jamais par son
			// total : un marché à 0 € qui corrige un mode de règlement par un autre a deux règlements à écrire
			->where('m2.priceIncludingVat != 0.0 OR m2.profile = '.\selling\Sale::model()->format(\selling\Sale::MARKET));

		if($eRegister->isFedByPartner() === FALSE) {
			$mPayment->where('m1.method', 'IN', RegisterLib::getPaymentMethodIds($eRegister));
			self::applyAwaiting($mPayment, $eRegister, $awaiting);
		}

		// Le mode SumUp s'importe vente de caisse par vente de caisse, jamais par le règlement groupé du
		// marché : la vente de caisse attend la clôture de son marché, qui seule fige ses règlements.
		$format = fn(string $value) => \selling\Sale::model()->format($value);

		$sale = 'm2.profile = '.$format(\selling\Sale::SALE);

		// Un cahier relié écrit la vente de caisse que son import a rapprochée, quel que soit son mode et que
		// le groupé de son marché soit éclaté ou non : le rapprochement l'a déjà jugée
		if($eRegister->isFedByPartner()) {

			$market = 'm2.profile = '.$format(\selling\Sale::MARKET);

			if($eMethodSumup->notEmpty()) {
				$market .= ' AND m1.method != '.$eMethodSumup['id'];
			}

			return \payment\PaymentMarketLib::joinMarketHandled($mPayment)
				->where($sale.' OR ('.$market.') OR (m2.profile = '.$format(\selling\Sale::SALE_MARKET).' AND m3.closed = 1)');

		}

		if($eRegister['paymentMethod']->is($eMethodSumup)) {
			return \payment\PaymentMarketLib::joinMarketHandled($mPayment)
				->where($sale.' OR (m2.profile = '.$format(\selling\Sale::SALE_MARKET).' AND m3.closed = 1)');
		}

		// Un marché s'éclate par couple (marché, mode) : chaque mode que le cahier reçoit garde sa condition, bornée à ses
		// règlements, sans quoi le marché éclaté pour un mode montrerait aussi les ventes de caisse de l'autre
		$split = array_map(
			fn(int $method) => '(m1.method = '.$method.' AND ('.\payment\PaymentMarketLib::getSplitCondition($eStructure, new \payment\Method(['id' => $method])).'))',
			RegisterLib::getPaymentMethodIds($eRegister)
		);

		return \payment\PaymentMarketLib::joinMarketHandled($mPayment)
			->where($sale.' OR (('.implode(' OR ', $split).') AND (m3.id IS NULL OR m3.closed = 1))');

	}

	/**
	 * Un règlement rapproché d'une opération bancaire est déjà écrit par la banque, comme la banque ne
	 * propose pas un règlement que tient un cahier (`ReconciliationLib`, `whereCash(NULL)`) : le prendre
	 * aussi au cahier écrirait deux fois le même encaissement.
	 */
	protected static function getModule(string $source): \ModuleModel {

		switch($source) {

			case Cash::BANK_CASHFLOW :
				return \bank\Cashflow::model()
					->where('m1.status', '!=', \bank\Cashflow::DELETED);

			case Cash::SELL_INVOICE :
				return \payment\Payment::model()
					->where('m1.status', \payment\Payment::PAID)
					->where('m1.source', \payment\Payment::INVOICE)
					->where('m1.cashflow', NULL);

			case Cash::INVOICING :
				return \payment\Payment::model()
					->where('m1.status', \payment\Payment::PAID)
					->where('m1.source', \payment\Payment::INVOICING)
					->where('m1.cashflow', NULL);

			case Cash::SELL_SALE :
				return \payment\Payment::model()
					->where('m1.status', \payment\Payment::PAID)
					->where('m1.source', \payment\Payment::SALE)
					->where('m1.cashflow', NULL);

			case Cash::WALLET :
				return \payment\Payment::model()
					->where('m1.status', \payment\Payment::PAID)
					->where('m1.source', \payment\Payment::WALLET)
					->where('m1.cashflow', NULL);

		}


	}

}
?>
