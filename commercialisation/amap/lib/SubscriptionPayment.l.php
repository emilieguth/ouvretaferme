<?php
namespace amap;

/**
 * Les échéances d'une souscription : les dates auxquelles l'adhérent règle.
 *
 * Les dates viennent du contrat (`Contract.paymentDates`). Celles qui sont déjà passées au moment
 * de la pose ne se posent pas (RB4), ni celles d'avant le premier panier servi : l'adhérent règle à
 * partir du moment où il reçoit (`getDueDates()`). Un contrat sans date, ou dont toutes les dates
 * sont passées, donne une échéance unique au jour de la pose (RB4, RB6).
 *
 * Une souscription réglée par la cagnotte ou sur facture n'en reçoit aucune
 * (`Contract::createsPayments()`) : chaque distribution livrée se débite sur la cagnotte, que
 * l'adhérent recharge, ou entre dans la facture de son mois ou de sa livraison.
 *
 * Le montant de chaque échéance est écrit (`amount`) : la fiche et le document d'engagement le
 * lisent tel quel. Il suit pourtant le montant de la souscription (RB2), qui bouge sans que la
 * souscription s'écrive : chaque geste qui le fait bouger appelle `recalculateBySubscriptions()`
 * après son écriture, et le montant se repartage sur les échéances.
 *
 * Sous l'échéancier, le producteur note réglée l'échéance qu'il a reçue (`pay()`), ce qui crédite
 * la cagnotte de la fiche du même montant (`payCollection()`). Une
 * échéance réglée est une somme que l'adhérent a versée : aucun geste ne la retire ni ne change son
 * montant. Une échéance passée et non réglée garde aussi le sien, auquel l'adhérent a été appelé,
 * tant que le dû le couvre, et le partage ne porte plus que sur les échéances à venir
 * (`fillAmounts()`).
 */
class SubscriptionPaymentLib extends SubscriptionPaymentCrud {

	/**
	 * Les modes du reste dû (`getDueByProducer()`), dans l'ordre où l'historique les lit (`nextAt`),
	 * et les seules valeurs que l'onglet Règlements accepte dans son adresse (`getModeFilter()`).
	 */
	public const DUE_MODES = ['sale', 'invoice', 'scheduled', 'wallet'];

	/**
	 * Le montant sous lequel la dernière échéance à venir fait abandonner le plan (`splitByPlan()`) :
	 * une dernière échéance de quelques centimes est un défaut que le producteur et l'adhérent voient
	 * tous les deux sur l'échéancier.
	 */
	private const PLAN_LAST_MIN = 1.0;

	public static function getBySubscription(Subscription $eSubscription): \Collection {

		$eSubscription->expects(['id']);

		return SubscriptionPayment::model()
			->select(['id', 'position', 'dueAt', 'postponedFrom', 'amount', 'amountCalled', 'paidAt', 'checkReceivedAt'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les échéances que l'accueil de l'adhérent liste sous « Le règlement », tous contrats réunis et dans l'ordre
	 * des dates : celles des souscriptions dont la fiche liste l'échéancier (`isListed()`), et qui demandent un
	 * montant, comme `findDue()`, réglées ou non. Chacune porte sa souscription, qui la nomme. Le montant barré
	 * d'une échéance qu'une date annulée a fait baisser reste sur la fiche de la souscription, qui dit pourquoi.
	 */
	public static function getDueBySubscriptions(\Collection $cSubscription): \Collection {

		$cSubscriptionListed = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription->isEngaged() and self::isListed($eSubscription));

		if($cSubscriptionListed->empty()) {
			return new \Collection();
		}

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'subscription', 'dueAt', 'postponedFrom', 'amount', 'paidAt', 'checkReceivedAt', 'checkReceivedBy', 'wallet' => ['payment' => ['method']]])
			->whereSubscription('IN', $cSubscriptionListed)
			->whereAmount('>', 0)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$eSubscriptionPayment['subscription'] = $cSubscriptionListed[$eSubscriptionPayment['subscription']['id']];
		}

		return $cSubscriptionPayment;

	}

	/**
	 * Les rangs de « Le règlement » dans Mon espace, sur les échéances de `getDueBySubscriptions()` : chacune
	 * avec l'état de son chèque (`fillChecks()`), et pour chaque échéance reportée et à régler, un second rang
	 * à sa date d'origine, qui porte `postponedTo`, la date du report, et ne se compte nulle part ailleurs.
	 * Dans l'ordre des dates que les rangs affichent.
	 */
	public static function getSpaceRows(\Collection $cSubscriptionPayment): \Collection {

		if($cSubscriptionPayment->empty()) {
			return new \Collection();
		}

		$cContract = Contract::model()
			->select(['id', 'paymentMethods', 'paymentMethodDefault', 'producer' => ['producer']])
			->whereId('IN', array_values(array_unique($cSubscriptionPayment->getColumnCollection('subscription')->getColumnCollection('contract')->getIds())))
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eContract = $eSubscriptionPayment['subscription']['contract'];

			foreach(['paymentMethods', 'paymentMethodDefault', 'producer'] as $property) {
				$eContract[$property] = $cContract[$eContract['id']][$property];
			}

		}

		self::fillChecks($cSubscriptionPayment);

		$rows = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eSubscriptionPayment['postponedTo'] = NULL;
			$rows[] = [$eSubscriptionPayment['dueAt'], $eSubscriptionPayment];

			if($eSubscriptionPayment['postponedFrom'] !== NULL and $eSubscriptionPayment['paidAt'] === NULL) {

				$eSubscriptionPaymentPostponed = clone $eSubscriptionPayment;
				$eSubscriptionPaymentPostponed['postponedTo'] = $eSubscriptionPayment['dueAt'];

				$rows[] = [$eSubscriptionPayment['postponedFrom'], $eSubscriptionPaymentPostponed];

			}

		}

		usort($rows, fn(array $row1, array $row2) => ($row1[0] <=> $row2[0]) ?: ($row1[1]['id'] <=> $row2[1]['id']));

		return new \Collection(array_column($rows, 1));

	}

	/**
	 * Ce que la tuile Règlements du tableau de bord dit des échéances de l'onglet (`getDueBySubscriptions()`), parmi
	 * celles qui restent à régler : le retard, somme des échéances passées et date de la plus ancienne, sinon la
	 * prochaine date et sa somme, puis les deux échéances qui suivent. `state` vaut `late`, `next` ou `none`.
	 */
	public static function getHome(\Collection $cSubscriptionPayment): array {

		$today = \Clock::date();

		$cSubscriptionPaymentUnpaid = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL);

		$cSubscriptionPaymentLate = $cSubscriptionPaymentUnpaid->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] < $today);
		$cSubscriptionPaymentUpcoming = $cSubscriptionPaymentUnpaid->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] >= $today);

		if($cSubscriptionPaymentLate->notEmpty()) {

			return [
				'state' => 'late',
				'amount' => $cSubscriptionPaymentLate->sum('amount'),
				'date' => $cSubscriptionPaymentLate->first()['dueAt'],
				'cSubscriptionPaymentAfter' => $cSubscriptionPaymentUpcoming->find(limit: 2)
			];

		}

		if($cSubscriptionPaymentUpcoming->notEmpty()) {

			$date = $cSubscriptionPaymentUpcoming->first()['dueAt'];

			return [
				'state' => 'next',
				'amount' => $cSubscriptionPaymentUpcoming->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] === $date)->sum('amount'),
				'date' => $date,
				'cSubscriptionPaymentAfter' => $cSubscriptionPaymentUpcoming->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] > $date, limit: 2)
			];

		}

		return [
			'state' => 'none',
			'amount' => 0.0,
			'date' => NULL,
			'cSubscriptionPaymentAfter' => new \Collection()
		];

	}

	/**
	 * L'échéance qu'un geste du producteur note réglée, remet à régler ou redate, lue avec ce que
	 * `canPay()` et `acceptPay()` interrogent, sa date, qui situe son rang dans l'onglet, et la date de
	 * réception de sa ligne de cagnotte, que la feuille de modification rapide corrige.
	 */
	public static function getForPay(int $id): SubscriptionPayment {

		$selection = self::getForPaySelection();
		$selection['wallet']['payment'][] = 'paidAt';

		return SubscriptionPayment::model()
			->select($selection)
			->whereId($id)
			->get();

	}

	/**
	 * Les échéances cochées pour « Marquer réglées ». Depuis l'onglet, sans `$dueAt`, les seules arrivées,
	 * au plus tard aujourd'hui : le lot ne règle que ce que l'onglet demande (`cSubscriptionPaymentDue`),
	 * et une échéance à venir glissée parmi les cases n'y entre pas. Depuis la page d'une échéance,
	 * celles de sa date `$dueAt` seulement, à venir comprise : un chèque reçu d'avance s'y note avec
	 * les autres de sa date. Le geste un par un, `getForPay()`, ne regarde pas la date.
	 */
	public static function getForPayByIds(array $ids, ?string $dueAt = NULL): \Collection {

		return SubscriptionPayment::model()
			->select(self::getForPaySelection())
			->whereId('IN', $ids)
			->whereDueAt('<=', \Clock::date(), if: $dueAt === NULL)
			->whereDueAt($dueAt, if: $dueAt !== NULL)
			->getCollection();

	}

	private static function getForPaySelection(): array {

		return [
			'id', 'dueAt', 'postponedFrom', 'paidAt', 'amount', 'checkReceivedAt', 'checkReceivedBy',
			'wallet' => ['amount', 'customer' => ['structure'], 'payment' => ['source', 'status', 'closed', 'method', 'methodName', 'externalId', 'onlineCheckoutId', 'cashflow', 'accountingHash', 'cash', 'partnerId']],
			'subscription' => [
				'status', 'paymentMode', 'invoicing',
				'customerProducer' => ['structure'],
				'contract' => ['paymentMode', 'invoicing', 'paymentMethods', 'paymentMethodDefault', 'producer' => ['producer']]
			]
		];

	}

	/**
	 * Les moyens auxquels le producteur peut noter cette échéance réglée : ceux qu'un crédit noté à la
	 * main accepte (`getMethods()`), bornés aux moyens du contrat. Un contrat qui n'en nomme aucun,
	 * passé à l'échéancier depuis un mode qui ne les demandait pas, les accepte tous : sans quoi
	 * aucune de ses échéances ne pourrait être notée.
	 */
	public static function getMethodsByPay(SubscriptionPayment $e): \Collection {

		$e->expects(['subscription' => ['contract' => ['paymentMethods', 'producer' => ['producer']]]]);

		$eContract = $e['subscription']['contract'];

		return self::getMethodsByContract(self::getMethods($eContract['producer']['producer']), $eContract);

	}

	/** Les moyens de `$cMethod` que le contrat accepte, comme `getMethodsByPay()`. */
	public static function getMethodsByContract(\Collection $cMethod, Contract $eContract): \Collection {

		$eContract->expects(['paymentMethods']);

		return $cMethod->find(fn(\payment\Method $eMethod) => (
			$eContract['paymentMethods'] === [] or
			in_array($eMethod['id'], $eContract['paymentMethods'], TRUE)
		));

	}

	/**
	 * Le producteur a reçu l'échéance, au moyen `$method`, le jour `$paidAt` (aujourd'hui pour `NULL`),
	 * que porte le règlement de la ligne de cagnotte. Sans moyen, celui que le contrat note sans
	 * demander (`ContractLib::getPaymentMethodDefault()`) : l'interrupteur de l'onglet n'en poste pas.
	 * La note garde le moment du geste et son auteur, qui ne se postent pas.
	 */
	public static function pay(SubscriptionPayment $e, ?int $method, ?string $paidAt = NULL): void {
		self::payCollection(new \Collection([$e['id'] => $e]), $method, $paidAt, byDefault: ($method === NULL));
	}

	/**
	 * Noter réglées des échéances de l'échéancier, au moyen `$method`, en une transaction : chacune
	 * crédite la cagnotte de sa fiche de son montant (`WalletLib::prepareCreditBySchedule()`), et le
	 * lot passe entier ou pas du tout.
	 *
	 * Le moyen se juge pour chaque échéance (`getMethodsByPay()`) : un lot peut mêler deux contrats,
	 * et le formulaire ne borne rien. Sous `$byDefault`, sans `$method`, chaque échéance prend le moyen
	 * par défaut de son contrat parmi les siens, relu sous les verrous comme le reste. La date de
	 * réception `$paidAt`, aujourd'hui pour `NULL`, se juge avec le règlement de chaque ligne
	 * (`WalletLib::prepareCreditBySchedule()`).
	 *
	 * ⚠️ Les fiches se verrouillent d'abord, puis les échéances, dans l'ordre des identifiants, et
	 * `acceptPay()` se rejuge derrière ces verrous, mode effectif compris : une dérogation ou un
	 * changement de mode validé entre l'affichage et le geste ferait sinon créditer une échéance sortie
	 * de l'échéancier (`SubscriptionLib::update()`, `ContractLib::update()`). Toutes les lignes de
	 * cagnotte se construisent avant la première écriture, pour qu'un refus n'en laisse aucune.
	 *
	 * La note s'écrit avant le crédit : le crédit règle les ventes qui attendaient
	 * (`SaleLib::debitWalletByCustomer()`), et l'enveloppe de l'échéancier doit déjà la compter. La
	 * référence `wallet` s'écrit après, une fois la ligne créée.
	 */
	public static function payCollection(\Collection $cSubscriptionPayment, ?int $method, ?string $paidAt = NULL, bool $byDefault = FALSE): void {

		$fw = new \FailWatch();

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay($cSubscriptionPayment);

			// Chaque refus tombe avant la première écriture : `commit()` referme la transaction et lâche
			// les verrous, et `rollBack()` viderait la pile de l'appelant.
			if(
				$cSubscriptionPaymentLocked->count() !== $cSubscriptionPayment->count() or
				$cSubscriptionPaymentLocked->contains(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->acceptPay() === FALSE)
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::payCollection', ['count' => $cSubscriptionPayment->count()]);
			}

			$cWallet = new \Collection();

			foreach($cSubscriptionPaymentLocked as $id => $eSubscriptionPayment) {

				$cMethod = self::getMethodsByPay($eSubscriptionPayment);

				if($byDefault and $method === NULL) {
					$eMethod = ContractLib::getPaymentMethodDefault($eSubscriptionPayment['subscription']['contract'], $cMethod);
				} else if($method !== NULL and $cMethod->offsetExists($method)) {
					$eMethod = $cMethod[$method];
				} else {
					$eMethod = new \payment\Method();
				}

				if($eMethod->empty()) {
					SubscriptionPayment::fail('method.check');
					break;
				}

				$cWallet[$id] = WalletLib::prepareCreditBySchedule($eSubscriptionPayment, $eMethod, $paidAt);

				// Le premier refus se dit une fois : la date de réception, la même pour tout le lot, lèverait
				// sinon un message par échéance.
				$fw->validate(onKo: fn() => SubscriptionPayment::model()->commit());

			}

			$fw->validate(onKo: fn() => SubscriptionPayment::model()->commit());

			foreach($cSubscriptionPaymentLocked as $id => $eSubscriptionPayment) {

				$eSubscriptionPayment['paidAt'] = \Clock::datetime();
				$eSubscriptionPayment['paidBy'] = \user\ConnectionLib::getOnline();

				self::update($eSubscriptionPayment, ['paidAt', 'paidBy']);

				WalletLib::createBySchedule($cWallet[$id]);

				$eSubscriptionPayment['wallet'] = $cWallet[$id];

				self::update($eSubscriptionPayment, ['wallet']);

			}

		SubscriptionPayment::model()->commit();

	}

	/**
	 * L'échéance de nouveau à régler : la note s'efface, et la cagnotte rend ce que la note lui a
	 * versé (`WalletLib::prepareDebitBySchedule()`), au moyen et au montant de la ligne qu'elle a
	 * écrite. Une échéance notée avant que la note crédite n'a pas de ligne, et ne perd que sa date.
	 *
	 * Sous les mêmes verrous que la note (`payCollection()`), `acceptUnpay()` rejugé derrière eux.
	 */
	public static function unpay(SubscriptionPayment $e): void {

		$fw = new \FailWatch();

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay(new \Collection([$e['id'] => $e]));

			// Comme la note : chaque refus tombe avant la première écriture.
			if(
				$cSubscriptionPaymentLocked->empty() or
				$cSubscriptionPaymentLocked->first()->acceptUnpay() === FALSE
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::unpay');
			}

			$eSubscriptionPaymentLocked = $cSubscriptionPaymentLocked->first();

			$eWallet = $eSubscriptionPaymentLocked['wallet']->empty()
				? new \payment\Wallet()
				: WalletLib::prepareDebitBySchedule($eSubscriptionPaymentLocked['wallet']);

			$fw->validate(onKo: fn() => SubscriptionPayment::model()->commit());

			$eSubscriptionPaymentLocked['paidAt'] = NULL;
			$eSubscriptionPaymentLocked['paidBy'] = new \user\User();
			$eSubscriptionPaymentLocked['wallet'] = new \payment\Wallet();

			self::update($eSubscriptionPaymentLocked, ['paidAt', 'paidBy', 'wallet']);

			if($eWallet->notEmpty()) {
				WalletLib::createBySchedule($eWallet);
			}

		SubscriptionPayment::model()->commit();

	}

	/**
	 * La date de réception `receivedAt`, que la saisie rapide de l'onglet corrige, n'est pas une colonne
	 * de l'échéance : elle s'écrit sur le règlement de sa ligne de cagnotte (`redate()`).
	 */
	public static function update(SubscriptionPayment $e, array $properties): void {

		if(in_array('receivedAt', $properties, TRUE)) {

			self::redate($e, $e['receivedAt']);

			$properties = array_values(array_diff($properties, ['receivedAt']));

			if($properties === []) {
				return;
			}

		}

		parent::update($e, $properties);

	}

	/**
	 * Corrige la date de réception d'une échéance réglée, que porte le règlement de sa ligne de
	 * cagnotte, et rien d'autre : ni le moment du geste (`paidAt` de l'échéance), ni la cagnotte, dont le
	 * solde ne change pas. Sous les verrous de la note (`payCollection()`), `acceptRedate()` se rejuge
	 * derrière eux, et `\payment\PaymentLib::updatePaidAt()` juge la date et rejuge le règlement sous
	 * son propre verrou ; un refus s'inscrit dans le `FailWatch` de l'appelant.
	 */
	public static function redate(SubscriptionPayment $e, ?string $receivedAt): void {

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay(new \Collection([$e['id'] => $e]));

			if(
				$cSubscriptionPaymentLocked->empty() or
				$cSubscriptionPaymentLocked->first()->acceptRedate() === FALSE
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::redate');
			}

			\payment\PaymentLib::updatePaidAt($cSubscriptionPaymentLocked->first()['wallet']['payment'], ['paidAt' => $receivedAt]);

		SubscriptionPayment::model()->commit();

	}

	/**
	 * Le chèque de ces échéances reçu aujourd'hui par le compte connecté, avant que le producteur le
	 * dépose. Sous les verrous de la note (`payCollection()`), `acceptReceiveCheck()` rejugé derrière
	 * eux : une échéance réglée entre l'affichage et le geste refuse le lot entier.
	 */
	public static function receiveChecks(\Collection $cSubscriptionPayment): void {

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay($cSubscriptionPayment);

			if(
				$cSubscriptionPaymentLocked->count() !== $cSubscriptionPayment->count() or
				$cSubscriptionPaymentLocked->contains(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment->acceptReceiveCheck() === FALSE)
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::receiveCheck');
			}

			foreach($cSubscriptionPaymentLocked as $eSubscriptionPayment) {

				$eSubscriptionPayment['checkReceivedAt'] = \Clock::date();
				$eSubscriptionPayment['checkReceivedBy'] = \user\ConnectionLib::getOnline();

				self::update($eSubscriptionPayment, ['checkReceivedAt', 'checkReceivedBy']);

			}

		SubscriptionPayment::model()->commit();

	}

	public static function unreceiveCheck(SubscriptionPayment $e): void {

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay(new \Collection([$e['id'] => $e]));

			if(
				$cSubscriptionPaymentLocked->empty() or
				$cSubscriptionPaymentLocked->first()->acceptUnreceiveCheck() === FALSE
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::unreceiveCheck');
			}

			$eSubscriptionPaymentLocked = $cSubscriptionPaymentLocked->first();
			$eSubscriptionPaymentLocked['checkReceivedAt'] = NULL;
			$eSubscriptionPaymentLocked['checkReceivedBy'] = new \user\User();

			self::update($eSubscriptionPaymentLocked, ['checkReceivedAt', 'checkReceivedBy']);

		SubscriptionPayment::model()->commit();

	}

	/**
	 * Les échéances d'une souscription dont le chèque reste à remettre, que « Chèques reçus » note
	 * ensemble : celles que le groupe « Chèques à remettre » compte (`getChecksByProducer()`).
	 */
	public static function getChecksToReceive(Subscription $eSubscription): \Collection {

		$eSubscription->expects(['id']);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(self::getForPaySelection())
			->whereSubscription($eSubscription)
			->wherePaidAt(NULL)
			->whereCheckReceivedAt(NULL)
			->whereAmount('>', 0)
			->getCollection(NULL, NULL, 'id');

		self::fillChecks($cSubscriptionPayment);

		return $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['checkExpected'] and $eSubscriptionPayment->acceptReceiveCheck());

	}

	/**
	 * L'échéance suivante à régler de la souscription, qui reçoit un report : la première après celle-ci
	 * qui demande un montant. `NULL` sur la dernière, qui ne se reporte pas.
	 */
	public static function getPostponeAt(SubscriptionPayment $e): ?string {

		$e->expects(['subscription', 'dueAt']);

		$dates = SubscriptionPayment::model()
			->whereSubscription($e['subscription'])
			->whereDueAt('>', $e['dueAt'])
			->wherePaidAt(NULL)
			->whereAmount('>', 0)
			->sort(['dueAt' => SORT_ASC])
			->getColumn('dueAt');

		return $dates === [] ? NULL : $dates[0];

	}

	/**
	 * Reporter l'échéance sur la suivante à régler de sa souscription (`getPostponeAt()`) : sa date
	 * devient celle du report, et `postponedFrom` garde la sienne, pour le dire et pour l'annuler. Ce qui
	 * lit la date d'une échéance, le retard de l'onglet, le rappel des règlements, le bilan, la lit donc
	 * au jour du report sans rien savoir de lui. Le montant ne change pas (`isAmountFixed()`).
	 */
	public static function postpone(SubscriptionPayment $e): void {

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay(new \Collection([$e['id'] => $e]));

			$eSubscriptionPaymentLocked = $cSubscriptionPaymentLocked->empty() ? new SubscriptionPayment() : $cSubscriptionPaymentLocked->first();

			$postponeAt = $eSubscriptionPaymentLocked->empty() ? NULL : self::getPostponeAt($eSubscriptionPaymentLocked);

			if(
				$postponeAt === NULL or
				$eSubscriptionPaymentLocked->acceptPostpone() === FALSE
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::postpone');
			}

			$eSubscriptionPaymentLocked['postponedFrom'] = $eSubscriptionPaymentLocked['dueAt'];
			$eSubscriptionPaymentLocked['dueAt'] = $postponeAt;

			self::update($eSubscriptionPaymentLocked, ['dueAt', 'postponedFrom']);

		SubscriptionPayment::model()->commit();

	}

	public static function unpostpone(SubscriptionPayment $e): void {

		SubscriptionPayment::model()->beginTransaction();

			$cSubscriptionPaymentLocked = self::lockForPay(new \Collection([$e['id'] => $e]));

			if(
				$cSubscriptionPaymentLocked->empty() or
				$cSubscriptionPaymentLocked->first()->acceptUnpostpone() === FALSE
			) {
				SubscriptionPayment::model()->commit();
				throw new \FailAction('amap\SubscriptionPayment::unpostpone');
			}

			$eSubscriptionPaymentLocked = $cSubscriptionPaymentLocked->first();
			$eSubscriptionPaymentLocked['dueAt'] = $eSubscriptionPaymentLocked['postponedFrom'];
			$eSubscriptionPaymentLocked['postponedFrom'] = NULL;

			self::update($eSubscriptionPaymentLocked, ['dueAt', 'postponedFrom']);

		SubscriptionPayment::model()->commit();

	}

	/**
	 * Pose sur chaque échéance ce que disent les états de son chèque :
	 * - `checkExpected`, vrai quand elle attend un chèque : réglée, au chèque ; à régler, quand le
	 *   moyen par défaut de son contrat est le chèque (`ContractLib::getPaymentMethodDefault()`), seul
	 *   moyen qu'une échéance à régler connaisse ;
	 * - `eMethod`, le moyen de son règlement, ou celui qu'elle attend, vide quand elle n'en a pas ;
	 * - `checkReceivedByReferent`, vrai quand le compte qui a noté le chèque reçu est référent du
	 *   producteur, que l'écran dit « par le référent » plutôt que « par le producteur ».
	 * Chaque échéance porte son contrat (`paymentMethods`, `paymentMethodDefault`, `producer`).
	 */
	public static function fillChecks(\Collection $cSubscriptionPayment): void {

		$cMethodByStructure = [];
		$eMethodCheckByStructure = [];
		$users = [];
		$producers = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eContract = $eSubscriptionPayment['subscription']['contract'];
			$eStructure = $eContract['producer']['producer'];

			$cMethodByStructure[$eStructure['id']] ??= self::getMethods($eStructure);
			$eMethodCheckByStructure[$eStructure['id']] ??= \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

			if($eSubscriptionPayment['paidAt'] !== NULL) {
				$eMethod = $eSubscriptionPayment['wallet']->empty() ? new \payment\Method() : $eSubscriptionPayment['wallet']['payment']['method'];
			} else {
				$eMethod = ContractLib::getPaymentMethodDefault($eContract, self::getMethodsByContract($cMethodByStructure[$eStructure['id']], $eContract));
			}

			$eSubscriptionPayment['eMethod'] = $eMethod;
			$eSubscriptionPayment['checkExpected'] = ($eMethod->notEmpty() and $eMethod->is($eMethodCheckByStructure[$eStructure['id']]));
			$eSubscriptionPayment['checkReceivedByReferent'] = FALSE;

			if($eSubscriptionPayment['checkReceivedBy']->notEmpty()) {
				$users[] = $eSubscriptionPayment['checkReceivedBy']['id'];
				$producers[] = $eContract['producer']['id'];
			}

		}

		if($users === []) {
			return;
		}

		$referents = Referent::model()
			->select(['producer', 'user'])
			->whereProducer('IN', array_values(array_unique($producers)))
			->whereUser('IN', array_values(array_unique($users)))
			->getCollection()
			->makeArray(fn(Referent $eReferent) => $eReferent['producer']['id'].'-'.$eReferent['user']['id']);

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			if($eSubscriptionPayment['checkReceivedBy']->notEmpty()) {
				$eSubscriptionPayment['checkReceivedByReferent'] = in_array($eSubscriptionPayment['subscription']['contract']['producer']['id'].'-'.$eSubscriptionPayment['checkReceivedBy']['id'], $referents, TRUE);
			}
		}

	}

	/**
	 * Les échéances qu'une recharge en ligne de cette fiche règle, dans l'ordre où elle les règle :
	 * celles de ses souscriptions qu'`acceptPay()` admet, arrivées, d'un montant, la plus ancienne en
	 * tête. Toutes les souscriptions de l'échéancier de la fiche sont réunies, la recharge créditant
	 * la cagnotte de la fiche et non celle d'un contrat. Une échéance à venir attend sa date : la
	 * recharge que l'adhérent ferait pour sa cagnotte libre ne règle d'avance aucune échéance.
	 *
	 * Sous `$forUpdate`, la fiche verrouillée avant par l'appelant, les souscriptions de la fiche puis
	 * leurs contrats se relisent verrouillés, et les échéances ensuite, dans l'ordre des identifiants
	 * comme `lockForPay()`. Le statut et le mode effectif se jugent sur cette relecture : la sélection
	 * imbriquée des échéances ne verrouille pas, et lirait la souscription et le contrat tels qu'ils
	 * étaient à la première lecture de la transaction, avant qu'un changement de mode validé pendant
	 * l'attente de la fiche ne les sorte de l'échéancier.
	 */
	public static function getForRefill(\selling\Customer $eCustomer, bool $forUpdate): \Collection {

		$selection = self::getForPaySelection();
		$selection['subscription']['contract'][] = 'name';

		$mSubscriptionPayment = SubscriptionPayment::model()
			->select($selection)
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereCustomerProducer($eCustomer)
				->getSql())
			->wherePaidAt(NULL)
			->whereDueAt('<=', \Clock::date())
			->sort(['id' => SORT_ASC]);

		$cSubscriptionPayment = $forUpdate ?
			self::getForRefillLocked($eCustomer, $mSubscriptionPayment) :
			$mSubscriptionPayment->getCollection(NULL, NULL, 'id');

		return $cSubscriptionPayment
			->find(fn(SubscriptionPayment $eSubscriptionPayment) => (
				$eSubscriptionPayment['amount'] > 0.0 and
				$eSubscriptionPayment->acceptPay()
			))
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC]);

	}

	/**
	 * Les échéances de `getForRefill()` sous verrou, leurs souscriptions et leurs contrats remplacés
	 * par leur relecture verrouillée, la seule qui voie un changement de mode validé depuis le début
	 * de la transaction.
	 */
	private static function getForRefillLocked(\selling\Customer $eCustomer, SubscriptionPaymentModel $mSubscriptionPayment): \Collection {

		$cSubscription = Subscription::model()
			->select(['id', 'status', 'paymentMode', 'invoicing', 'contract'])
			->whereCustomerProducer($eCustomer)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		if($cSubscription->empty()) {
			return new \Collection();
		}

		$cContract = Contract::model()
			->select(['id', 'paymentMode', 'invoicing'])
			->whereId('IN', $cSubscription->getColumnCollection('contract'))
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		$cSubscriptionPayment = $mSubscriptionPayment
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eSubscription = $eSubscriptionPayment['subscription'];
			$eSubscriptionLocked = $cSubscription[$eSubscription['id']];
			$eContractLocked = $cContract[$eSubscriptionLocked['contract']['id']];

			$eSubscription['status'] = $eSubscriptionLocked['status'];
			$eSubscription['paymentMode'] = $eSubscriptionLocked['paymentMode'];
			$eSubscription['invoicing'] = $eSubscriptionLocked['invoicing'];
			$eSubscription['contract']['paymentMode'] = $eContractLocked['paymentMode'];
			$eSubscription['contract']['invoicing'] = $eContractLocked['invoicing'];

		}

		return $cSubscriptionPayment;

	}

	/**
	 * Une recharge en ligne de la cagnotte règle les échéances arrivées de la fiche
	 * (`getForRefill()`), de la plus ancienne à la plus récente, tant que le montant crédité les
	 * couvre en entier ; la première qu'il ne couvre plus arrête tout, et le reste demeure au solde
	 * libre. Les montants se comparent en centimes entiers : en flottants, 76,67 € et 76,66 €
	 * dépassent 153,33 €.
	 *
	 * Seule une recharge en ligne compte, reconnue à la session de paiement du prestataire sur son
	 * règlement (`onlineCheckoutId`) : le crédit d'une note (`payCollection()`) passe aussi par ici, et
	 * noterait sinon une seconde échéance avec un argent déjà compté, comme « Créditer » en noterait
	 * une avec un chèque que le producteur n'a pas noté.
	 *
	 * Elle tourne dans la transaction du retour du prestataire, après l'écriture protégée de
	 * `\payment\WalletLib::create()`, qui a verrouillé la fiche : rien n'y lève ni n'annule, sans quoi le paiement que le prestataire a
	 * encaissé disparaîtrait avec la note. La note n'a pas d'auteur (`paidBy`), le retour arrivant
	 * aussi sans session, et sa référence `wallet` la ferme à `acceptUnpay()`.
	 */
	public static function payByRefill(\payment\Wallet $eWallet): void {

		if(
			$eWallet['source'] !== \payment\Wallet::IN_PAYMENT or
			($eWallet['payment']['onlineCheckoutId'] ?? NULL) === NULL
		) {
			return;
		}

		$credited = (int)round($eWallet['amount'] * 100);
		$noted = 0;

		foreach(self::getForRefill($eWallet['customer'], TRUE) as $eSubscriptionPayment) {

			$noted += (int)round($eSubscriptionPayment['amount'] * 100);

			if($noted > $credited) {
				break;
			}

			$eSubscriptionPayment['paidAt'] = \Clock::datetime();
			$eSubscriptionPayment['paidBy'] = new \user\User();
			$eSubscriptionPayment['wallet'] = $eWallet;

			self::update($eSubscriptionPayment, ['paidAt', 'paidBy', 'wallet']);

		}

	}

	/**
	 * Un changement de mode ferait-il entrer dans l'échéancier ou en sortir une de ces souscriptions
	 * qui a une échéance notée réglée ? `$getPaymentMode` rend son mode effectif après le changement.
	 * La note a crédité la cagnotte (`payCollection()`) : sortie de l'échéancier, l'échéance ne
	 * s'annulerait plus et son crédit resterait au solde libre. Entrer dans l'échéancier avec une
	 * échéance déjà notée y ferait compter une note qui n'a rien crédité (`WalletLib::getEnvelopesByCustomers()`).
	 *
	 * Sous `$forUpdate`, l'écriture du mode (`ContractLib::update()`, `SubscriptionLib::update()`) se
	 * rejuge derrière les verrous de la note, dans son ordre : les souscriptions, puis leurs fiches,
	 * puis leurs échéances. Une note validée entre l'affichage et l'écriture est ainsi vue.
	 */
	public static function hasPaidByModeChange(SubscriptionModel $mSubscription, \Closure $getPaymentMode, bool $forUpdate): bool {

		$mSubscription
			->select(['id', 'customerProducer', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->sort(['id' => SORT_ASC]);

		if($forUpdate) {
			$mSubscription->option('for-update');
		}

		$cSubscription = $mSubscription
			->getCollection(NULL, NULL, 'id')
			->find(fn(Subscription $eSubscription) => Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0]) !== Contract::isScheduleMode($getPaymentMode($eSubscription)));

		if($cSubscription->empty()) {
			return FALSE;
		}

		$mSubscriptionPayment = SubscriptionPayment::model()
			->select('paidAt')
			->whereSubscription('IN', $cSubscription)
			->sort(['id' => SORT_ASC]);

		if($forUpdate) {

			\selling\Customer::model()
				->select('id')
				->whereId('IN', array_values(array_unique($cSubscription->getColumnCollection('customerProducer')->getIds())))
				->sort(['id' => SORT_ASC])
				->option('for-update')
				->getCollection();

			$mSubscriptionPayment->option('for-update');

		}

		return $mSubscriptionPayment
			->getCollection()
			->contains(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] !== NULL);

	}

	/**
	 * Les fiches de ces échéances verrouillées, puis les échéances elles-mêmes, relues avec ce que
	 * `acceptPay()` et `acceptUnpay()` interrogent. La fiche porte la cagnotte que la note crédite : le
	 * débit des ventes (`SaleLib::debitWalletByCustomer()`) la prend aussi, et lit l'enveloppe derrière
	 * elle.
	 *
	 * Les fiches se lisent sur les échéances reçues, lues avant la transaction par
	 * `getForPaySelection()` : une souscription ne change pas de fiche, et une lecture simple avant le
	 * premier verrou figerait la vue de la transaction (`getForUpdate()`).
	 *
	 * Le verrou des fiches sérialise aussi l'écriture du mode, qui le prend avant d'écrire
	 * (`hasPaidByModeChange()`) : la souscription et le contrat se lisent donc sans verrou.
	 */
	private static function lockForPay(\Collection $cSubscriptionPayment): \Collection {

		$customers = $cSubscriptionPayment
			->getColumnCollection('subscription')
			->getColumnCollection('customerProducer')
			->getIds();

		\selling\Customer::model()
			->select('id')
			->whereId('IN', array_values(array_unique($customers)))
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		return SubscriptionPayment::model()
			->select(self::getForPaySelection())
			->whereId('IN', $cSubscriptionPayment)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les échéances que le producteur a notées réglées, repliées sous leur date dans le tableau
	 * Échéances de l'onglet (`getModesByProducer()`), la dernière notée en tête. Elles se lisent avec
	 * ce qu'`acceptUnpay()` interroge, pour la roue qui annule, et la date de réception que porte le
	 * règlement de leur ligne de cagnotte (`wallet`).
	 */
	public static function getPaidByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id']);

		$selection = self::getForPaySelection();
		$selection['wallet']['payment'][] = 'paidAt';
		$selection['subscription']['customer'] = ['firstName', 'lastName', 'name'];
		$selection['subscription']['contract'][] = 'name';

		return SubscriptionPayment::model()
			->select($selection)
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereContract('IN', new ContractModel()->select('id')->whereProducer($eProducer)->getSql('t'))
				->getSql())
			->wherePaidAt('!=', NULL)
			->sort(['paidAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	/** La somme de ces échéances notées réglées, en tête de la page d'une échéance (`getDateFigures()`). */
	public static function getAmountPaid(\Collection $cSubscriptionPaymentPaid): float {
		return SubscriptionLib::getAmountSum(...array_values($cSubscriptionPaymentPaid->getColumn('amount')));
	}

	/**
	 * Les échéances du rattachement à la date `$date`, pour la page de cette échéance : celles des
	 * contrats du rattachement qui demandent un montant, réglées ou à régler (`isOnDatePage()`). Elles
	 * se lisent avec ce que `assertPay()` et `assertUnpay()` interrogent, et la date de réception que
	 * porte le règlement de la ligne de cagnotte (`wallet`). Celles à régler d'abord, puis par adhérent.
	 *
	 * Sous `$withPostponed`, aussi celles reportées depuis cette date sur une échéance suivante
	 * (`postpone()`), que la page dit « Reportée au » sans les compter : la date du report les porte.
	 */
	public static function getByDate(Producer $eProducer, string $date, bool $withPostponed = FALSE): \Collection {

		$cSubscription = self::getSubscriptionsForDates($eProducer);

		if($cSubscription->empty()) {
			return new \Collection();
		}

		$selection = self::getForPaySelection();
		$selection['wallet']['payment'][] = 'paidAt';
		$selection['subscription']['customer'] = ['firstName', 'lastName', 'name'];
		$selection['subscription']['contract'][] = 'name';

		$collator = \L::getCollator(TRUE);

		return SubscriptionPayment::model()
			->select($selection)
			->whereSubscription('IN', $cSubscription)
			->whereDueAt($date, if: $withPostponed === FALSE)
			->or(
				fn() => $this->whereDueAt($date),
				fn() => $this->wherePostponedFrom($date),
				if: $withPostponed
			)
			->whereAmount('>', 0)
			->getCollection(NULL, NULL, 'id')
			->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isOnDatePage($eSubscriptionPayment))
			->sort(fn(SubscriptionPayment $e1, SubscriptionPayment $e2) => (
				(($e1['paidAt'] !== NULL) <=> ($e2['paidAt'] !== NULL)) ?:
				$collator->compare($e1['subscription']['customer']->getName(), $e2['subscription']['customer']->getName()) ?:
				($e1['id'] <=> $e2['id'])
			));

	}

	/**
	 * Les dates d'échéance du rattachement, dans l'ordre, chacune avec le nombre de ses échéances
	 * (`count`) et de celles réglées (`paid`), sur la population de la page d'une échéance
	 * (`getByDate()`) : le menu « Voir une échéance » n'ouvre que des pages qui existent.
	 * `withYear` dit qu'elle tombe une autre année que celle d'aujourd'hui.
	 *
	 * @return array<string, array{count: int, paid: int, withYear: bool}>
	 */
	public static function getDatesByProducer(Producer $eProducer): array {

		$cSubscription = self::getSubscriptionsForDates($eProducer);

		if($cSubscription->empty()) {
			return [];
		}

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select([
				'dueAt', 'paidAt',
				'subscription' => ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]
			])
			->whereSubscription('IN', $cSubscription)
			->whereAmount('>', 0)
			->sort(['dueAt' => SORT_ASC])
			->getCollection()
			->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isOnDatePage($eSubscriptionPayment));

		$today = \Clock::date();
		$dates = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$dates[$eSubscriptionPayment['dueAt']] ??= [
				'count' => 0,
				'paid' => 0,
				'withYear' => DistributionLib::isOutsideYear($eSubscriptionPayment['dueAt'], $today)
			];

			$dates[$eSubscriptionPayment['dueAt']]['count']++;

			if($eSubscriptionPayment['paidAt'] !== NULL) {
				$dates[$eSubscriptionPayment['dueAt']]['paid']++;
			}

		}

		return $dates;

	}

	/**
	 * La date que « Imprimer le pointage » imprime depuis l'onglet, parmi celles de
	 * `getDatesByProducer()` : la dernière arrivée, celle dont le producteur reçoit les règlements,
	 * à défaut la première à venir. `NULL` sans échéance.
	 *
	 * @param array<string, array{count: int, paid: int, withYear: bool}> $dates
	 */
	public static function getPdfDate(array $dates): ?string {

		$today = \Clock::date();

		$arrived = array_filter(array_keys($dates), fn(string $date) => $date <= $today);

		if($arrived !== []) {
			return max($arrived);
		}

		return array_key_first($dates);

	}

	/**
	 * Les souscriptions dont la page d'une échéance lit les échéances : celles des contrats du
	 * rattachement, comme l'onglet Règlements (`SubscriptionLib::selectByProducer()`). Ce sont elles
	 * qui bornent la date de l'adresse au rattachement.
	 */
	private static function getSubscriptionsForDates(Producer $eProducer): \Collection {

		$eProducer->expects(['id']);

		return SubscriptionLib::selectByProducer($eProducer)
			->select('id')
			->getCollection();

	}

	/**
	 * Une échéance réglée paraît sur la page de sa date quel que soit le mode, puisque l'argent a été
	 * reçu. Une échéance à régler n'y paraît que sous l'échéancier, seul mode où elle se note réglée :
	 * ailleurs, c'est la vente ou la facture qui reste due (`getDueByProducer()`).
	 */
	private static function isOnDatePage(SubscriptionPayment $eSubscriptionPayment): bool {

		return (
			$eSubscriptionPayment['paidAt'] !== NULL or
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscriptionPayment['subscription'])[0])
		);

	}

	/**
	 * Les échéances réglées, puis celles à régler, dans l'ordre de `$cSubscriptionPayment`.
	 *
	 * @return array{\Collection, \Collection}
	 */
	public static function splitByPaid(\Collection $cSubscriptionPayment): array {

		return [
			$cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] !== NULL),
			$cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL)
		];

	}

	/**
	 * Les chiffres de la page d'une échéance, lus sur ses échéances (`getByDate()`) : ce qui reste à
	 * régler et ce qui est réglé, en nombre et en somme ; `late`, les jours de retard d'une date passée
	 * qui garde une échéance à régler, zéro sinon ; `contracts`, le nombre de contrats de la date, qui
	 * décide si le contrat se dit sous chaque adhérent.
	 *
	 * Ce qui reste à régler se dit aussi par l'état du chèque, que la page lit quand elle ne montre que
	 * les chèques : `received` et `remaining`, les chèques reçus et ceux à remettre, en somme et en nombre
	 * (`receivedCount`, `remainingCount`), et `postponed`, les échéances reportées depuis cette date, que
	 * les autres chiffres ne comptent pas, avec `postponedAt`, la date du report quand elles l'ont toutes.
	 *
	 * @return array{due: float, dueCount: int, paid: float, paidCount: int, late: int, contracts: int, received: float, receivedCount: int, remaining: float, remainingCount: int, postponed: float, postponedCount: int, postponedAt: ?string}
	 */
	public static function getDateFigures(\Collection $cSubscriptionPayment, string $date): array {

		$cSubscriptionPaymentPostponed = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] !== $date);
		$cSubscriptionPaymentDated = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] === $date);

		[$cSubscriptionPaymentPaid, $cSubscriptionPaymentDue] = self::splitByPaid($cSubscriptionPaymentDated);

		$cSubscriptionPaymentReceived = $cSubscriptionPaymentDue->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['checkReceivedAt'] !== NULL);
		$cSubscriptionPaymentRemaining = $cSubscriptionPaymentDue->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['checkReceivedAt'] === NULL);

		$today = \Clock::date();

		$late = ($cSubscriptionPaymentDue->notEmpty() and $date < $today)
			? (int)new \DateTime($date)->diff(new \DateTime($today))->days
			: 0;

		$contracts = $cSubscriptionPayment->getColumnCollection('subscription')->getColumnCollection('contract')->getIds();
		$postponedAt = array_values(array_unique($cSubscriptionPaymentPostponed->getColumn('dueAt')));

		$sum = fn(\Collection $c) => SubscriptionLib::getAmountSum(...array_values($c->getColumn('amount')));

		return [
			'due' => $sum($cSubscriptionPaymentDue),
			'dueCount' => $cSubscriptionPaymentDue->count(),
			'paid' => self::getAmountPaid($cSubscriptionPaymentPaid),
			'paidCount' => $cSubscriptionPaymentPaid->count(),
			'late' => $late,
			'contracts' => count(array_unique($contracts)),
			'received' => $sum($cSubscriptionPaymentReceived),
			'receivedCount' => $cSubscriptionPaymentReceived->count(),
			'remaining' => $sum($cSubscriptionPaymentRemaining),
			'remainingCount' => $cSubscriptionPaymentRemaining->count(),
			'postponed' => $sum($cSubscriptionPaymentPostponed),
			'postponedCount' => $cSubscriptionPaymentPostponed->count(),
			'postponedAt' => (count($postponedAt) === 1) ? $postponedAt[0] : NULL
		];

	}

	/**
	 * Le filtre par moyen de la page d'une échéance et de son pointage imprimé : les moyens de la date
	 * (`getDateMethods()`), le moyen demandé parmi eux, vide sous « Toutes » comme pour un moyen que la
	 * date ne connait pas, et les échéances de ce moyen. Rend `[$cMethod, $eMethod, $cSubscriptionPayment]`.
	 */
	public static function filterByMethod(Producer $eProducer, \Collection $cSubscriptionPayment, ?int $method): array {

		self::fillMethodsByProducer($eProducer, $cSubscriptionPayment);
		self::fillChecks($cSubscriptionPayment);

		$cMethod = self::getDateMethods($eProducer, $cSubscriptionPayment);
		$eMethod = $cMethod->get($method, new \payment\Method());

		$cSubscriptionPaymentFiltered = $eMethod->empty()
			? $cSubscriptionPayment
			: $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['eMethod']->is($eMethod));

		return [$cMethod, $eMethod, $cSubscriptionPaymentFiltered];

	}

	/**
	 * Les moyens des échéances de la page d'une échéance, pour son filtre : celui de leur règlement, ou
	 * celui qu'elles attendent (`fillChecks()`), parmi les moyens du producteur
	 * (`fillMethodsByProducer()`), chacun avec `count`, son nombre d'échéances. Une échéance réglée à un
	 * moyen que le producteur n'offre plus ne compte que sous « Toutes ».
	 */
	public static function getDateMethods(Producer $eProducer, \Collection $cSubscriptionPayment): \Collection {

		$eProducer->expects(['cPaymentMethodPay']);

		$counts = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eMethod = $eSubscriptionPayment['eMethod'];

			if($eMethod->notEmpty()) {
				$counts[$eMethod['id']] ??= 0;
				$counts[$eMethod['id']]++;
			}

		}

		$cMethod = $eProducer['cPaymentMethodPay']->find(fn(\payment\Method $eMethod) => array_key_exists($eMethod['id'], $counts));

		foreach($cMethod as $eMethod) {
			$eMethod['count'] = $counts[$eMethod['id']];
		}

		return $cMethod;

	}

	/**
	 * Les moyens que chacune de ces échéances accepte (`getMethodsByPay()`), pour le panneau de
	 * « Marquer réglées » : le lot se note à un seul moyen, que `payCollection()` rejuge sur chacune.
	 */
	public static function getMethodsByPayCollection(\Collection $cSubscriptionPayment): \Collection {

		$cMethod = NULL;

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$cMethodPay = self::getMethodsByPay($eSubscriptionPayment);

			$cMethod = ($cMethod === NULL)
				? $cMethodPay
				: $cMethod->find(fn(\payment\Method $eMethod) => $cMethodPay->offsetExists($eMethod['id']));

		}

		return $cMethod ?? new \Collection();

	}

	/**
	 * Le moyen que le panneau de « Marquer réglées » coche d'avance, parmi `$cMethod`, ceux que toutes
	 * les échéances acceptent (`getMethodsByPayCollection()`) : le moyen par défaut de leurs contrats
	 * (`ContractLib::getPaymentMethodDefault()`) quand il est le même pour toutes, sinon le seul moyen
	 * proposé, sinon aucun. Deux contrats aux défauts différents laissent le producteur choisir.
	 */
	public static function getMethodDefaultByPayCollection(\Collection $cSubscriptionPayment, \Collection $cMethod): \payment\Method {

		$eMethodDefault = NULL;

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eMethod = ContractLib::getPaymentMethodDefault($eSubscriptionPayment['subscription']['contract'], self::getMethodsByPay($eSubscriptionPayment));

			if($eMethodDefault === NULL) {
				$eMethodDefault = $eMethod;
			} else if($eMethodDefault->is($eMethod) === FALSE) {
				$eMethodDefault = new \payment\Method();
			}

		}

		if($eMethodDefault !== NULL and $eMethodDefault->notEmpty() and $cMethod->offsetExists($eMethodDefault['id'])) {
			return $cMethod[$eMethodDefault['id']];
		}

		return ($cMethod->count() === 1) ? $cMethod->first() : new \payment\Method();

	}

	/**
	 * Parmi les échéances d'une souscription, celles que la fiche et le document d'engagement
	 * montrent : celles qui demandent un montant. Une échéance que la déduction de toutes les dates a
	 * ramenée à zéro reste en base, où elle reprend un montant si un geste fait remonter celui de la
	 * souscription, et rien ne se demande pour zéro (arbitrage du 10/10).
	 */
	public static function findDue(\Collection $cSubscriptionPayment): \Collection {

		return $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['amount'] > 0);

	}

	/**
	 * Les moyens qu'un crédit de cagnotte noté à la main accepte : ceux de la structure productrice
	 * qu'un crédit de cagnotte accepte (`MethodLib::getForWallet()`, actifs et hors cagnotte), sans les
	 * moyens en ligne. Un paiement en ligne naît de la transaction du prestataire, jamais d'une
	 * saisie : un règlement noté « en ligne » dirait qu'il est passé par un chemin qu'il n'a pas pris.
	 * Ni l'effet de commerce, que l'AMAP n'accepte pas.
	 */
	public static function getMethods(\structure\Structure $eStructure): \Collection {

		return \payment\MethodLib::getForWallet($eStructure)->find(fn(\payment\Method $eMethod) => (
			$eMethod->isOnline() === FALSE and
			self::isMethodAccepted($eMethod)
		));

	}

	/**
	 * Le moyen qu'une AMAP accepte, pour un contrat, un crédit de cagnotte ou une adhésion. L'effet de
	 * commerce est un règlement entre professionnels : un adhérent ne paie jamais ainsi.
	 */
	public static function isMethodAccepted(\payment\Method $eMethod): bool {

		return $eMethod['fqn'] !== \payment\MethodLib::BILL_EXCHANGE;

	}

	/**
	 * Une souscription a un échéancier quand elle se règle par l'échéancier, selon son mode effectif,
	 * et que son contrat pose des échéances (`Contract::hasPaymentSchedule()`). La cagnotte libre se
	 * débite à chaque distribution livrée et ne connaît pas d'échéance, ni le règlement à chaque
	 * distribution, ni la facture.
	 *
	 * Sur un contrat sans échéances, l'unique échéance tombe au jour de la signature et porte le
	 * montant de la saison, que la fiche donne déjà en tête : la lister ne dirait rien de plus que la
	 * phrase du mode.
	 */
	public static function isScheduled(Subscription $eSubscription): bool {

		$eSubscription->expects(['contract' => ['paymentMode', 'paymentDates']]);

		return (
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0]) and
			$eSubscription['contract']->hasPaymentSchedule()
		);

	}

	/**
	 * La fiche de la souscription liste ses échéances quand elle a un échéancier (`isScheduled()`), et
	 * sous le mode de l'échéancier même quand il n'y en a qu'une : chaque ligne y dit si le producteur
	 * l'a notée réglée, ce que la phrase du mode ne dit pas.
	 */
	public static function isListed(Subscription $eSubscription): bool {

		return (
			self::isScheduled($eSubscription) or
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0])
		);

	}

	/**
	 * Ce que chaque adhérent doit au producteur sur les contrats de ce rattachement, en deux parts :
	 * ce qui est à encaisser, sur ce qui est déjà livré ou arrivé, et ce qui reste à venir sur la saison.
	 * L'onglet Règlements (`getCustomersByProducer()`) et l'historique d'un adhérent
	 * (`getUpcomingByCustomer()`) le lisent ici. Le mode se lit sur chaque souscription
	 * (`SubscriptionLib::getPaymentMode()`).
	 *
	 * À encaisser, par pièce :
	 * - `sale`, réglé à chaque distribution : les ventes livrées au plus tard aujourd'hui qui restent à
	 *   régler, en entier sans règlement, pour ce qui en reste dû réglées en partie
	 *   (`SaleLib::getOwedBySubscriptions()`, que le bilan du contrat lit aussi) ;
	 * - `invoice`, sur facture : les factures émises qui restent à régler, de la même façon, un brouillon
	 *   ne se réglant pas ;
	 * - `scheduled`, par l'échéancier : les échéances arrivées que le producteur n'a pas notées réglées
	 *   (`pay()`) ;
	 * - `wallet`, par la cagnotte : ce que le solde ne couvre pas des ventes livrées impayées
	 *   (`walletOwed`), compté sur toute la fiche (décision du 19/10).
	 * Seules les lignes de l'AMAP comptent, et une pièce qui en porte plusieurs, d'une ou de deux
	 * souscriptions de l'adhérent, se dit une fois avec leur somme (`owed`).
	 *
	 * À venir, par mode (`dueAmounts`) :
	 * - `sale` et `invoice` : ce qui reste à livrer, plus, sur facture, les livraisons qu'aucune facture
	 *   émise ne porte encore, puisque rien ne s'encaisse avant la facture (décision du 18/10) ;
	 * - `scheduled` : les échéances à venir ;
	 * - `wallet`, par la cagnotte : ce qui manque au solde pour la fin de la saison (`missingSeason`,
	 *   `WalletLib::fillCoverageByCustomers()`), moins ce qui est déjà à encaisser.
	 *
	 * Ce qui reste à livrer se compte comme il se facturera. Réglé date par date, chaque vente porte
	 * le prix d'une distribution au centime (`amountDistributionShown`), et le reste est ce prix fois
	 * les distributions facturées que la souscription n'a pas encore livrées. Réglé sur la saison, sur
	 * facture, c'est le montant de la souscription au centime, celui des échéances
	 * (`getAmountPlanned()`), moins ce qu'elle a livré. Une commande par date n'a pas de prix de la
	 * distribution et suit la seconde forme. Le livré s'arrête avant aujourd'hui
	 * (`SubscriptionDistributionLib::fillDeliveredBySubscriptions()`) : une ligne livrée aujourd'hui y
	 * compte encore, et son prix en sort ici, pour qu'elle ne se compte qu'une fois, à encaisser.
	 * La cagnotte se débite aussi date par date, et ses montants le sont déjà.
	 * Le montant d'une ligne de vente est celui que la facture porterait, remise déduite
	 * (`netPriceIncludingVat`), et seule la ligne de la souscription compte : une vente réunit les
	 * contrats d'un même producteur à une date.
	 *
	 * Rend une fiche par adhérent du rattachement, indexée par identifiant et dans l'ordre des
	 * souscriptions : `$eCustomerOnly` la borne à une fiche, pour qui n'en lit qu'une. Chaque fiche porte
	 * `cSubscription`, ses souscriptions, dont la première mène à l'adhérent, et `contractNames`, le nom de
	 * ses contrats ; pour l'encaissement `cSaleOwed` et `cInvoiceOwed`, ses pièces à régler indexées par
	 * identifiant, chacune avec son `owed`, `saleOwed`, la somme des ventes, `eDistributionSheet`, la
	 * distribution de la dernière vente, dont la feuille règle aussi les précédentes de toutes ses
	 * souscriptions réglées à la distribution, par la même population, le reste d'une vente réglée en
	 * partie compris (`SaleLib::fillSheetSales()`), `cSubscriptionPayment`, ses échéances arrivées,
	 * `walletOwed`, et `cashTotal` ; `cSubscriptionPaymentUpcoming`, ses échéances à venir sous
	 * l'échéancier, dans l'ordre des dates ; pour l'à venir `dueAmounts`, `dueTotal` et `dueScheduledAt`, la
	 * prochaine échéance de chaque mode, `NULL` sans échéance posée. Les échéances se lisent sous tout
	 * mode qui en pose (`isScheduled()`), mais ne font le montant que sous l'échéancier.
	 *
	 * Chaque fiche porte aussi `toInvoice`, ce que valent ses livraisons sur facture dont l'écran de
	 * facturation propose la vente (`getSalesToInvoice()`), et `toInvoiceDates`, leurs dates de livraison
	 * par contrat et par rythme, puis `scheduledNextAt`, la prochaine échéance à venir par mode, que
	 * `dueScheduledAt` ne garde que pour un mode qui a encore un montant. Chaque souscription porte son
	 * mode effectif (`paymentModeEffective`, `invoicingEffective`), et `pending`, vrai quand elle a une
	 * pièce à régler, une échéance arrivée ou une livraison à facturer.
	 */
	private static function getDueByProducer(Producer $eProducer, \selling\Customer $eCustomerOnly = new \selling\Customer()): \Collection {

		$today = \Clock::date();

		$cSubscription = SubscriptionLib::selectByProducer($eProducer)
			->select([
				'id', 'status', 'endAt', 'shopPoint', 'unitPrice', 'number', 'paymentMode', 'invoicing',
				'customer' => ['firstName', 'lastName', 'name', 'status'],
				'customerProducer' => ['type', 'destination', 'firstName', 'lastName', 'name'],
				'contract' => ['name', 'producer' => ['producer'], 'profile', 'absence', 'paymentMode', 'invoicing', 'paymentDates', 'paymentMethods', 'paymentMethodDefault']
			])
			->whereCustomerProducer($eCustomerOnly, if: $eCustomerOnly->notEmpty())
			->getCollection(NULL, NULL, 'id');

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillDeliveredBySubscriptions($cSubscription);

		$cCustomer = new \Collection();
		$amounts = [];
		$cSubscriptionDelivering = new \Collection();
		$cSubscriptionScheduled = new \Collection();

		foreach($cSubscription as $eSubscription) {

			$customer = $eSubscription['customerProducer']['id'];

			if($cCustomer->offsetExists($customer) === FALSE) {

				$eCustomer = $eSubscription['customerProducer'];
				$eCustomer['cSubscription'] = new \Collection();
				$eCustomer['cSaleOwed'] = new \Collection();
				$eCustomer['cInvoiceOwed'] = new \Collection();
				$eCustomer['cSubscriptionPayment'] = new \Collection();
				$eCustomer['cSubscriptionPaymentUpcoming'] = new \Collection();
				$eCustomer['walletOwed'] = 0.0;
				$eCustomer['toInvoice'] = 0.0;
				$eCustomer['toInvoiceDates'] = [];

				$cCustomer[$customer] = $eCustomer;
				$amounts[$customer] = array_fill_keys(self::DUE_MODES, 0.0);

			}

			$cCustomer[$customer]['cSubscription'][$eSubscription['id']] = $eSubscription;

			[$eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']] = SubscriptionLib::getPaymentMode($eSubscription);
			$eSubscription['pending'] = FALSE;

			$eSubscription['dueMode'] = match($eSubscription['paymentModeEffective']) {
				Contract::SALE => 'sale',
				Contract::INVOICE => 'invoice',
				Contract::SCHEDULE => 'scheduled',
				Contract::WALLET => 'wallet'
			};

			if($eSubscription['dueMode'] === 'sale' and $eSubscription['amountDistribution'] !== NULL) {
				$eSubscription['dueAmount'] = SubscriptionLib::getAmountByDistributions($eSubscription['amountDistributionShown'], $eSubscription['billedDistributions'] - $eSubscription['delivered']);
				$cSubscriptionDelivering[$eSubscription['id']] = $eSubscription;
			} else if($eSubscription['dueMode'] === 'sale' or $eSubscription['dueMode'] === 'invoice') {
				$eSubscription['dueAmount'] = SubscriptionLib::getAmountSum(self::getAmountPlanned($eSubscription['amount']), -$eSubscription['deliveredAmount']);
				$cSubscriptionDelivering[$eSubscription['id']] = $eSubscription;
			} else {
				$eSubscription['dueAmount'] = 0.0;
			}

			// Les échéances se lisent sous tout mode qui en pose, pour leur date ; elles ne font le
			// montant que sous l'échéancier, plus bas.
			if($eSubscription['dueMode'] === 'scheduled' or self::isScheduled($eSubscription)) {
				$cSubscriptionScheduled[$eSubscription['id']] = $eSubscription;
			}

		}

		$cItemOwed = SaleLib::getOwedBySubscriptions($cSubscriptionDelivering);
		$salesToInvoice = self::getSalesToInvoice($eProducer, $cItemOwed);

		foreach($cItemOwed as $eItem) {

			$eSubscription = $cSubscription[$eItem['subscription']['id']];

			// Une ligne livrée aujourd'hui compte encore en entier dans le reste à livrer, qui s'arrête
			// avant aujourd'hui : son prix en sort, et ce qu'elle doit se compte comme celui des autres.
			if($eItem['deliveredAt'] === $today) {
				$eSubscription['dueAmount'] = SubscriptionLib::getAmountSum($eSubscription['dueAmount'], -$eItem['netPriceIncludingVat']);
			}

			// Sur facture, une livraison qu'aucune facture émise ne porte reste à venir en entier. Elle n'est
			// à facturer que si l'écran de facturation propose sa vente (`getSalesToInvoice()`).
			if($eItem['ePayer']->empty()) {

				$eSubscription['dueAmount'] = SubscriptionLib::getAmountSum($eSubscription['dueAmount'], $eItem['netPriceIncludingVat']);

				if(isset($salesToInvoice[$eItem['sale']['id']])) {

					$eCustomer = $cCustomer[$eSubscription['customerProducer']['id']];
					$eCustomer['toInvoice'] = SubscriptionLib::getAmountSum($eCustomer['toInvoice'], $eItem['netPriceIncludingVat']);
					$eCustomer['toInvoiceDates'][$eSubscription['contract']['id']][$eSubscription['invoicingEffective']][] = $eItem['deliveredAt'];

					$eSubscription['pending'] = TRUE;

				}

				continue;

			}

			if($eItem['owed'] !== NULL) {
				self::addOwed($cCustomer[$eSubscription['customerProducer']['id']], $eItem['ePayer'], $eSubscription, $eItem['owed']);
				$eSubscription['pending'] = TRUE;
			}

		}

		$scheduledNextAt = [];

		if($cSubscriptionScheduled->notEmpty()) {

			$cSubscriptionPayment = SubscriptionPayment::model()
				->select(['id', 'subscription', 'dueAt', 'postponedFrom', 'amount', 'paidAt', 'checkReceivedAt', 'checkReceivedBy'])
				->whereSubscription('IN', $cSubscriptionScheduled)
				->wherePaidAt(NULL)
				->whereAmount('>', 0)
				->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection();

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {

				$eSubscription = $cSubscription[$eSubscriptionPayment['subscription']['id']];
				$mode = $eSubscription['dueMode'];

				// Seule une échéance de l'échéancier se note réglée : sous les autres modes,
				// une échéance passée ne dit plus rien, et c'est la vente ou la facture qui reste due.
				if($mode !== 'scheduled' and $eSubscriptionPayment['dueAt'] < $today) {
					continue;
				}

				$customer = $eSubscription['customerProducer']['id'];

				// Sous l'échéancier, une échéance arrivée est à encaisser, où le producteur la coche.
				if($mode === 'scheduled' and $eSubscriptionPayment['dueAt'] <= $today) {
					$eSubscriptionPayment['subscription'] = $eSubscription;
					$cCustomer[$customer]['cSubscriptionPayment'][$eSubscriptionPayment['id']] = $eSubscriptionPayment;
					$eSubscription['pending'] = TRUE;
					continue;
				}

				// À la distribution ou sur facture, ce qui est dû est la vente ou la facture elle-même :
				// l'échéance n'en donne que la date, et son montant compterait la même somme deux fois.
				if($mode === 'scheduled') {
					$eSubscription['dueAmount'] = SubscriptionLib::getAmountSum($eSubscription['dueAmount'], $eSubscriptionPayment['amount']);
					$eSubscriptionPayment['subscription'] = $eSubscription;
					$cCustomer[$customer]['cSubscriptionPaymentUpcoming'][$eSubscriptionPayment['id']] = $eSubscriptionPayment;
				}

				$scheduledNextAt[$customer][$mode] ??= $eSubscriptionPayment['dueAt'];

			}

		}

		foreach($cSubscription as $eSubscription) {
			$customer = $eSubscription['customerProducer']['id'];
			$amounts[$customer][$eSubscription['dueMode']] = SubscriptionLib::getAmountSum($amounts[$customer][$eSubscription['dueMode']], $eSubscription['dueAmount']);
		}

		foreach($eProducer['cCustomerWallet'] as $customer => $eCustomerWallet) {

			// Le solde libre règle d'abord le déjà livré : ce qu'il n'en couvre pas est à encaisser, le reste
			// du manque jusqu'à la fin des contrats est à venir. Les ventes de l'échéancier n'y sont pas, ses échéances
			// arrivées étant déjà à encaisser.
			if($cCustomer->offsetExists($customer)) {
				$cCustomer[$customer]['walletOwed'] = $eCustomerWallet['owed'];
				$amounts[$customer]['wallet'] = round($eCustomerWallet['missingSeason'] - $cCustomer[$customer]['walletOwed'], 2);
			}

		}

		// La feuille de la dernière vente à régler de chaque adhérent : une distribution par date (UNIQUE).
		$shopDates = [];

		foreach($cCustomer as $customer => $eCustomer) {

			$eCustomer['dueAmounts'] = array_filter($amounts[$customer], fn(float $amount) => $amount > 0.0);
			$eCustomer['dueTotal'] = SubscriptionLib::getAmountSum(...array_values($amounts[$customer]));
			$eCustomer['scheduledNextAt'] = ($scheduledNextAt[$customer] ?? []) + array_fill_keys(self::DUE_MODES, NULL);
			$eCustomer['dueScheduledAt'] = array_intersect_key($eCustomer['scheduledNextAt'], $eCustomer['dueAmounts']);
			$eCustomer['contractNames'] = array_values(array_unique($eCustomer['cSubscription']->makeArray(fn(Subscription $eSubscription) => $eSubscription['contract']['name'])));

			$eCustomer['cSaleOwed']->sort(['shopDate' => ['deliveryDate']]);
			$eCustomer['saleOwed'] = SubscriptionLib::getAmountSum(...array_values($eCustomer['cSaleOwed']->getColumn('owed')));
			$eCustomer['cashTotal'] = SubscriptionLib::getAmountSum(
				$eCustomer['saleOwed'],
				$eCustomer['walletOwed'],
				...array_values($eCustomer['cInvoiceOwed']->getColumn('owed')),
				...array_values($eCustomer['cSubscriptionPayment']->getColumn('amount'))
			);

			if($eCustomer['cSaleOwed']->notEmpty()) {
				$shopDates[] = $eCustomer['cSaleOwed']->last()['shopDate']['id'];
			}

		}

		$cDistribution = ($shopDates === []) ? new \Collection() : Distribution::model()
			->select(['id', 'shopDate'])
			->whereShopDate('IN', $shopDates)
			->getCollection(NULL, NULL, 'shopDate');

		foreach($cCustomer as $eCustomer) {
			$eCustomer['eDistributionSheet'] = $eCustomer['cSaleOwed']->empty() ? new Distribution() : $cDistribution[$eCustomer['cSaleOwed']->last()['shopDate']['id']];
		}

		return $cCustomer;

	}

	/**
	 * Les ventes de ces lignes que l'écran de facturation propose, en clé (`SaleLib::getInvoiceableBySales()`).
	 * La règle est celle de la facturation, qui la tient seule : elle écarte aussi une
	 * vente passée en comptabilité, une vente importée ou celle d'un client collectif, et une livraison
	 * qu'elle ne propose pas n'aurait aucune période à facturer. Seules les lignes qu'aucune facture
	 * émise ne porte (`ePayer` vide) peuvent être à facturer.
	 */
	private static function getSalesToInvoice(Producer $eProducer, \Collection $cItem): array {

		$sales = [];

		foreach($cItem as $eItem) {

			if($eItem['ePayer']->empty()) {
				$sales[$eItem['sale']['id']] = $eItem['sale']['id'];
			}

		}

		return SaleLib::getInvoiceableBySales($eProducer['producer'], array_values($sales));

	}

	/**
	 * Le mode que l'onglet Règlements montre, lu dans l'adresse, donc de n'importe qui : une valeur de
	 * `DUE_MODES` que le rattachement a (`getModesByProducer()`). Sans elle, l'onglet s'ouvre là où le
	 * producteur a à faire : le premier mode qui a un rang en retard, sinon le premier qui a un rang à
	 * régler (un groupe qui montre ses rangs et n'est pas à venir), sinon le premier de ses modes.
	 * `NULL` quand il n'en a aucun.
	 */
	public static function getModeFilter(?string $mode, array $modes): ?string {

		if(in_array($mode, self::DUE_MODES, TRUE) and array_key_exists($mode, $modes)) {
			return $mode;
		}

		return (
			array_find_key($modes, fn(array $content) => $content['late'] > 0) ??
			array_find_key($modes, fn(array $content) => array_any($content['groups'], fn(array $group) => ($group['rows'] !== [] and $group['quiet'] === FALSE))) ??
			array_key_first($modes)
		);

	}

	/**
	 * Le menu « Marquer réglée » des échéances : les moyens du producteur (`cPaymentMethodPay`), et
	 * sur chaque échéance ceux que son contrat accepte (`methods`), lus une fois pour toutes
	 * (`getMethodsByPay()` les relit au geste).
	 */
	public static function fillMethodsByProducer(Producer $eProducer, \Collection $cSubscriptionPayment): void {

		$eProducer->expects(['producer']);

		$eProducer['cPaymentMethodPay'] = self::getMethods($eProducer['producer']);

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$eSubscriptionPayment['methods'] = self::getMethodsByContract($eProducer['cPaymentMethodPay'], $eSubscriptionPayment['subscription']['contract'])->getIds();
		}

	}

	/**
	 * Les tableaux de l'onglet Règlements, un par mode de règlement du rattachement, dans l'ordre de son
	 * rail : `scheduled` (les échéances), `invoice` (sur facture), `wallet` (la cagnotte) et `sale` (à
	 * chaque distribution). Un mode paraît quand un contrat du rattachement le pose
	 * (`getModesByContracts()`) ou qu'un rang le porte, dérogation comprise. Au bureau
	 * (`$forCollective`), la cagnotte seule, qui ne lit ni les ventes, ni les factures, ni les échéances
	 * du producteur. Le rattachement porte ses cagnottes (`WalletLib::fillByProducer()`).
	 *
	 * Chaque mode porte `late`, le nombre de ses rangs en retard que le rail compte, et `groups`, ses
	 * groupes dans l'ordre de l'écran, chacun avec :
	 * - `type`, ce qu'il range, `alert` quand il est en retard, `lateDays` ses jours de retard quand il
	 *   est daté, et `quiet` quand il est à venir ;
	 * - `total`, ce qui reste à recevoir sur ses rangs, `NULL` quand il n'en dit pas ;
	 * - `rows`, ses rangs montrés, et `fold`, ceux repliés sous lui ;
	 * - `withContract`, vrai quand ses rangs n'ont pas tous les mêmes contrats, que chaque rang nomme
	 *   alors, et `contract`, les contrats de tous ses rangs quand le mode en a plusieurs, que sa tête dit
	 *   (`fillContracts()`).
	 * Ce que chaque mode ajoute est dit à sa lecture.
	 */
	public static function getModesByProducer(Producer $eProducer, bool $forCollective): array {

		$eProducer->expects(['id', 'producer', 'wallet', 'invoiced', 'cCustomerWallet']);

		if($forCollective) {
			return $eProducer['wallet'] ? ['wallet' => self::getWalletMode($eProducer)] : [];
		}

		$cCustomer = self::getCustomersByProducer($eProducer, FALSE);

		$modes = [
			'scheduled' => self::getScheduledMode($eProducer, $cCustomer),
			'invoice' => self::getInvoiceMode($eProducer, $cCustomer),
			'wallet' => self::getWalletMode($eProducer),
			'sale' => self::getSaleMode($eProducer, $cCustomer)
		];

		$modesContract = self::getModesByContracts($eProducer);

		return array_filter($modes, fn(array $mode, string $name) => ($mode['groups'] !== [] or in_array($name, $modesContract, TRUE)), ARRAY_FILTER_USE_BOTH);

	}

	/**
	 * Le groupe de la date `$date` dans le tableau Échéances de l'onglet (`getScheduledMode()`), tel que
	 * le rechargement le dessinerait, pour redessiner son titre et un de ses rangs après un geste. Une
	 * date passée entièrement réglée garde son groupe, sans retard : le rang qui vient d'être noté
	 * reste sous elle jusqu'au rechargement. Avec lui, le groupe « Chèques à remettre », que le geste
	 * change dès que l'échéance attend un chèque.
	 *
	 * @return array{0: array, 1: array} le groupe, puis celui des chèques (`getChecks()`)
	 */
	public static function getScheduledGroup(Producer $eProducer, string $date): array {

		$eProducer->expects(['id', 'producer', 'wallet', 'invoiced', 'cCustomerWallet']);

		$mode = self::getScheduledMode($eProducer, self::getCustomersByProducer($eProducer, FALSE), $date);

		return [array_find($mode['groups'], fn(array $group) => $group['date'] === $date), $mode['checks']];

	}

	/**
	 * Les modes que les contrats du rattachement posent, brouillons exceptés, en valeurs de
	 * `DUE_MODES` : ceux de leur fiche, puis la cagnotte et la facture d'une dérogation, que le
	 * rattachement a déjà lues (`wallet`, `invoiced`).
	 */
	private static function getModesByContracts(Producer $eProducer): array {

		$modes = array_map(fn(string $paymentMode) => match($paymentMode) {
			Contract::SALE => 'sale',
			Contract::INVOICE => 'invoice',
			Contract::SCHEDULE => 'scheduled',
			Contract::WALLET => 'wallet'
		}, Contract::model()
			->whereProducer($eProducer)
			->whereStatus('!=', Contract::DRAFT)
			->getColumn('paymentMode'));

		if($eProducer['wallet']) {
			$modes[] = 'wallet';
		}

		if($eProducer['invoiced']) {
			$modes[] = 'invoice';
		}

		return array_values(array_unique($modes));

	}

	/**
	 * Les échéances, un groupe par date : chaque date passée ou du jour qui garde une échéance à régler
	 * (`cSubscriptionPaymentDue`), en retard quand elle est passée, puis la prochaine date à venir
	 * (`cSubscriptionPaymentUpcoming`), repliée. Sous chaque date, les échéances réglées de la même date
	 * se replient (`getPaidByProducer()`), et la prochaine date replie aussi celles à régler. Une date
	 * passée entièrement réglée ne fait pas de groupe. Chaque groupe porte aussi `date`, `withYear`, et
	 * `paid`, le nombre de ses échéances réglées, et chaque échéance à régler ses moyens
	 * (`fillMethodsByProducer()`).
	 */
	private static function getScheduledMode(Producer $eProducer, \Collection $cCustomer, ?string $dateKept = NULL): array {

		$today = \Clock::date();

		$cSubscriptionPaymentDue = new \Collection();
		$cSubscriptionPaymentUpcoming = new \Collection();

		// Par identifiant d'échéance, que les fiches gardent en clé : la prochaine date s'ajoute ensuite aux
		// échéances arrivées sans en recouvrir une.
		foreach($cCustomer as $eCustomer) {
			$cSubscriptionPaymentDue->mergeCollection($eCustomer['cSubscriptionPaymentDue'], reindex: FALSE);
			$cSubscriptionPaymentUpcoming->mergeCollection($eCustomer['cSubscriptionPaymentUpcoming'], reindex: FALSE);
		}

		$nextAt = $cSubscriptionPaymentUpcoming->empty() ? NULL : min($cSubscriptionPaymentUpcoming->getColumn('dueAt'));

		$unpaidByDate = [];

		foreach($cSubscriptionPaymentDue as $eSubscriptionPayment) {
			$unpaidByDate[$eSubscriptionPayment['dueAt']][] = $eSubscriptionPayment;
		}

		foreach($cSubscriptionPaymentUpcoming as $eSubscriptionPayment) {
			if($eSubscriptionPayment['dueAt'] === $nextAt) {
				$unpaidByDate[$nextAt][] = $eSubscriptionPayment;
			}
		}

		if($dateKept !== NULL) {
			$unpaidByDate[$dateKept] ??= [];
		}

		// Toutes les échéances à régler, à venir comprises : un adhérent remet souvent ses chèques de la
		// saison d'un coup, et le groupe « Chèques à remettre » les compte tous.
		$cSubscriptionPaymentUnpaid = new \Collection();
		$cSubscriptionPaymentUnpaid->mergeCollection($cSubscriptionPaymentDue, reindex: FALSE);
		$cSubscriptionPaymentUnpaid->mergeCollection($cSubscriptionPaymentUpcoming, reindex: FALSE);

		self::fillChecks($cSubscriptionPaymentUnpaid);
		self::fillPostponeAt($cSubscriptionPaymentUnpaid, $cSubscriptionPaymentUnpaid);

		$checks = self::getChecks($cSubscriptionPaymentUnpaid);

		if($unpaidByDate === []) {
			return ['late' => 0, 'groups' => [], 'checks' => $checks];
		}

		ksort($unpaidByDate);

		$paidByDate = [];

		foreach(self::getPaidByProducer($eProducer) as $eSubscriptionPayment) {
			if(array_key_exists($eSubscriptionPayment['dueAt'], $unpaidByDate)) {
				$paidByDate[$eSubscriptionPayment['dueAt']][] = $eSubscriptionPayment;
			}
		}

		$collator = \L::getCollator(TRUE);
		$sort = fn(SubscriptionPayment $e1, SubscriptionPayment $e2) => $collator->compare($e1['subscription']['customer']->getName(), $e2['subscription']['customer']->getName()) ?: ($e1['id'] <=> $e2['id']);

		$groups = [];
		$late = 0;

		foreach($unpaidByDate as $date => $unpaid) {

			$quiet = ($date > $today);
			$alert = ($date < $today and $unpaid !== []);
			$paid = $paidByDate[$date] ?? [];

			usort($unpaid, $sort);
			usort($paid, $sort);

			if($alert) {
				$late += count($unpaid);
			}

			$groups[] = [
				'type' => 'date',
				'date' => $date,
				'withYear' => DistributionLib::isOutsideYear($date, $today),
				'alert' => $alert,
				'lateDays' => $alert ? self::getLateDays($date) : 0,
				'quiet' => $quiet,
				'total' => SubscriptionLib::getAmountSum(...array_map(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['amount'], $unpaid)),
				'rows' => $quiet ? [] : $unpaid,
				'fold' => $quiet ? [...$unpaid, ...$paid] : $paid,
				'paid' => count($paid)
			];

		}

		self::fillMethodsByProducer($eProducer, $cSubscriptionPaymentDue->appendCollection($cSubscriptionPaymentUpcoming->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['dueAt'] === $nextAt, clone: FALSE)));

		return [
			'late' => $late,
			'groups' => self::fillContracts($groups, fn(SubscriptionPayment $eSubscriptionPayment) => [$eSubscriptionPayment['subscription']['contract']]),
			'checks' => $checks
		];

	}

	/** Le groupe « Chèques à remettre » de l'onglet du rattachement, tel que l'onglet le lit (`getChecks()`). */
	public static function getChecksByProducer(Producer $eProducer): array {

		$eProducer->expects(['id', 'producer', 'cCustomerWallet']);

		return self::getScheduledMode($eProducer, self::getCustomersByProducer($eProducer, FALSE))['checks'];

	}

	/**
	 * « Relancer » du groupe « Chèques à remettre » : un e-mail à chaque adhérent du groupe, qui liste ses
	 * chèques à remettre contrat par contrat, depuis le collectif, la réponse allant au producteur. Une
	 * fiche sans adresse ne reçoit rien. Une souscription relancée aujourd'hui est sautée, et l'adhérent
	 * dont toutes les souscriptions le sont est compté à part : le compte rendu dit les deux nombres,
	 * comme `SubscriptionLib::remindRenewals()`. Rend `[relancés, sautés]`.
	 *
	 * ⚠️ Les souscriptions se relisent sous verrou avant d'écrire leur date de relance : deux clics
	 * simultanés ne relancent chaque adhérent qu'une fois, le second lisant la date du premier.
	 */
	public static function remindChecks(Producer $eProducer): array {

		$rows = self::getChecksByProducer($eProducer)['rows'];

		if($rows === []) {
			return [0, 0];
		}

		$rowsByCustomer = [];
		$skipped = [];

		Subscription::model()->beginTransaction();

			$cSubscription = Subscription::model()
				->select([
					'id', 'checksRemindedAt',
					'customer' => ['email'],
					'contract' => ['name', 'paymentCheckOrder', 'producer' => [
						'amap' => \structure\StructureElement::getSelection(),
						'producer' => \structure\StructureElement::getSelection()
					]]
				])
				->whereId('IN', array_map(fn(array $row) => $row['eSubscription']['id'], $rows))
				->option('for-update')
				->getCollection(NULL, NULL, 'id');

			foreach($rows as $row) {

				$eSubscription = $cSubscription[$row['eSubscription']['id']];
				$customer = $row['eSubscription']['customer']['id'];

				if($eSubscription['customer']['email'] === NULL) {
					continue;
				}

				if($eSubscription->isChecksRemindedToday()) {
					$skipped[$customer] = TRUE;
					continue;
				}

				$row['eSubscription'] = $eSubscription;
				$rowsByCustomer[$customer][] = $row;

				SubscriptionLib::updateChecksReminded($eSubscription);

			}

		Subscription::model()->commit();

		foreach($rowsByCustomer as $rowsReminded) {

			$eSubscription = $rowsReminded[0]['eSubscription'];

			new \mail\SendLib()
				->setStructure($eSubscription['contract']['producer']['amap'])
				->setFromName($eSubscription['contract']['producer']['amap']['name'])
				->setTo($eSubscription['customer']['email'])
				->setReplyTo($eSubscription['contract']['producer']['producer']['legalEmail'])
				->setContent(...MailUi::getCheckRemindMail($rowsReminded))
				->send();

		}

		return [count($rowsByCustomer), count(array_diff_key($skipped, $rowsByCustomer))];

	}

	/**
	 * Pose sur chaque échéance de `$cSubscriptionPayment` `postponeAt`, la date de l'échéance suivante à
	 * régler de sa souscription parmi `$cSubscriptionPaymentUnpaid`, que « Reporter au » nomme, `NULL` sur
	 * la dernière. `$cSubscriptionPaymentUnpaid` porte toutes les échéances à régler de ces souscriptions,
	 * comme le geste les relit (`getPostponeAt()`) : l'onglet les a déjà toutes, la page d'une échéance
	 * les lit (`fillPostponeAtByDate()`).
	 */
	public static function fillPostponeAt(\Collection $cSubscriptionPayment, \Collection $cSubscriptionPaymentUnpaid): void {

		$datesBySubscription = [];

		foreach($cSubscriptionPaymentUnpaid as $eSubscriptionPayment) {
			if($eSubscriptionPayment['paidAt'] === NULL and $eSubscriptionPayment['amount'] > 0) {
				$datesBySubscription[$eSubscriptionPayment['subscription']['id']][] = $eSubscriptionPayment['dueAt'];
			}
		}

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$dates = array_filter($datesBySubscription[$eSubscriptionPayment['subscription']['id']] ?? [], fn(string $date) => $date > $eSubscriptionPayment['dueAt']);

			$eSubscriptionPayment['postponeAt'] = ($dates === []) ? NULL : min($dates);

		}

	}

	public static function fillPostponeAtByDate(\Collection $cSubscriptionPayment): void {

		if($cSubscriptionPayment->empty()) {
			return;
		}

		$cSubscriptionPaymentUnpaid = SubscriptionPayment::model()
			->select(['subscription', 'dueAt', 'amount', 'paidAt'])
			->whereSubscription('IN', array_values(array_unique($cSubscriptionPayment->getColumnCollection('subscription')->getIds())))
			->wherePaidAt(NULL)
			->whereAmount('>', 0)
			->getCollection();

		self::fillPostponeAt($cSubscriptionPayment, $cSubscriptionPaymentUnpaid);

	}

	/**
	 * Le groupe « Chèques à remettre » de l'onglet : une ligne par souscription qui attend encore un
	 * chèque (`checkExpected`, `fillChecks()`), avec `remaining`, ses échéances dont le chèque reste à
	 * remettre, `received`, celles dont le chèque est reçu, et `amount`, la somme des premières. Les lignes
	 * se rangent par nom d'adhérent. `total` est la somme du groupe, `customers` le nombre d'adhérents
	 * que « Relancer » écrit.
	 *
	 * @return array{rows: list<array{eSubscription: Subscription, remaining: int, received: int, amount: float}>, total: float, customers: int}
	 */
	public static function getChecks(\Collection $cSubscriptionPayment): array {

		$rows = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if(
				$eSubscriptionPayment['paidAt'] !== NULL or
				$eSubscriptionPayment['checkExpected'] === FALSE or
				$eSubscriptionPayment['amount'] <= 0
			) {
				continue;
			}

			$eSubscription = $eSubscriptionPayment['subscription'];

			$rows[$eSubscription['id']] ??= ['eSubscription' => $eSubscription, 'remaining' => 0, 'received' => 0, 'amount' => 0.0];

			if($eSubscriptionPayment['checkReceivedAt'] === NULL) {
				$rows[$eSubscription['id']]['remaining']++;
				$rows[$eSubscription['id']]['amount'] = SubscriptionLib::getAmountSum($rows[$eSubscription['id']]['amount'], $eSubscriptionPayment['amount']);
			} else {
				$rows[$eSubscription['id']]['received']++;
			}

		}

		$rows = array_values(array_filter($rows, fn(array $row) => $row['remaining'] > 0));

		$collator = \L::getCollator(TRUE);
		usort($rows, fn(array $row1, array $row2) => $collator->compare($row1['eSubscription']['customer']->getName(), $row2['eSubscription']['customer']->getName()) ?: ($row1['eSubscription']['id'] <=> $row2['eSubscription']['id']));

		return [
			'rows' => $rows,
			'total' => SubscriptionLib::getAmountSum(...array_map(fn(array $row) => $row['amount'], $rows)),
			'customers' => count(array_unique(array_map(fn(array $row) => $row['eSubscription']['customerProducer']['id'], $rows)))
		];

	}

	/**
	 * Sur facture, les livraisons de chaque mois par souscription et par facture
	 * (`SaleLib::getInvoicedByProducer()`), en quatre groupes :
	 * - `late`, les factures émises qui restent à régler après leur échéance (`dueDate`) ;
	 * - `toInvoice`, les livraisons qu'aucune facture émise ne porte, avec `periods`, les périodes à
	 *   facturer des adhérents du groupe (`invoicePeriods` de `getCustomersByProducer()`), une fois
	 *   chacune, vides pour qui ne peut pas facturer ;
	 * - `upcoming`, les factures émises qui restent à régler avant leur échéance, ou sans échéance ;
	 * - `closed`, repliées, les factures qui ne sont pas à régler (`SaleLib::isOwed()`), payées, qui ne
	 *   le seront jamais ou d'avoir, et les factures annulées, avec `folded`, leur nombre par sorte :
	 *   payées (`paid`), annulées ou jamais payées (`canceled`) et avoirs (`creditNote`).
	 * Chaque rang porte `pay`, vrai quand sa facture se marque payée (`\selling\Invoice::acceptPayPayment()`).
	 */
	private static function getInvoiceMode(Producer $eProducer, \Collection $cCustomer): array {

		$today = \Clock::date();
		$rows = $eProducer['invoiced'] ? SaleLib::getInvoicedByProducer($eProducer) : [];

		// Comme `Invoice::canWrite()`, que les routes du règlement et de la facturation exigent.
		$canWrite = $eProducer['producer']->canManage();

		$byType = array_fill_keys(['late', 'toInvoice', 'upcoming', 'closed'], []);

		foreach($rows as $row) {

			$eInvoice = $row['eInvoice'];

			if($eInvoice->empty() or $eInvoice['status'] === \selling\Invoice::DRAFT) {
				$type = 'toInvoice';
			} else if(
				$eInvoice['status'] === \selling\Invoice::CANCELED or
				SaleLib::isOwed($eInvoice) === FALSE
			) {
				$type = 'closed';
			} else if($eInvoice['dueDate'] !== NULL and $eInvoice['dueDate'] < $today) {
				$type = 'late';
			} else {
				$type = 'upcoming';
			}

			$row['pay'] = (in_array($type, ['late', 'upcoming'], TRUE) and $canWrite and $eInvoice->acceptPayPayment());

			$byType[$type][] = $row;

		}

		$groups = [];

		foreach($byType as $type => $rowsType) {

			if($rowsType === []) {
				continue;
			}

			$closed = ($type === 'closed');

			$group = [
				'type' => $type,
				'alert' => ($type === 'late'),
				'lateDays' => 0,
				'quiet' => ($type === 'upcoming'),
				'total' => $closed ? NULL : round(array_sum(array_column($rowsType, 'amount')), 2),
				'rows' => $closed ? [] : $rowsType,
				'fold' => $closed ? $rowsType : []
			];

			if($type === 'toInvoice') {
				$group['periods'] = $canWrite ? self::getInvoicePeriodsByRows($eProducer, $cCustomer, $rowsType) : [];
			}

			if($closed) {

				$group['folded'] = ['paid' => 0, 'canceled' => 0, 'creditNote' => 0];

				// Une facture d'avoir annulée est d'abord annulée, et une facture qui ne sera jamais payée se range
				// avec les annulées, comme le repli le disait avant de compter les avoirs.
				foreach($rowsType as $row) {

					$eInvoice = $row['eInvoice'];

					if($eInvoice['status'] === \selling\Invoice::CANCELED) {
						$group['folded']['canceled']++;
					} else if($eInvoice->isCreditNote()) {
						$group['folded']['creditNote']++;
					} else if($eInvoice['paymentStatus'] === \selling\Invoice::NEVER_PAID) {
						$group['folded']['canceled']++;
					} else {
						$group['folded']['paid']++;
					}

				}

			}

			$groups[] = $group;

		}

		return [
			'late' => count($byType['late']),
			'groups' => self::fillContracts($groups, fn(array $row) => [$row['eSubscription']['contract']])
		];

	}

	/**
	 * Les périodes à facturer des adhérents de ces rangs (`invoicePeriods`), une fois chacune : facturer
	 * une période facture tous les adhérents de son contrat. Le contrat de chaque période porte le
	 * rattachement, dont l'adresse de facturation lit la structure (`ContractUi::urlInvoice()`).
	 */
	private static function getInvoicePeriodsByRows(Producer $eProducer, \Collection $cCustomer, array $rows): array {

		$periods = [];

		foreach($rows as $row) {

			$customer = $row['eSubscription']['customerProducer']['id'];

			if($cCustomer->offsetExists($customer) === FALSE) {
				continue;
			}

			foreach($cCustomer[$customer]['invoicePeriods'] as $period) {
				$period['eContract']['producer'] = $eProducer;
				$periods[$period['eContract']['id'].'-'.$period['period']] = $period;
			}

		}

		return array_values($periods);

	}

	/**
	 * La cagnotte, une ligne par cagnotte du rattachement (`cCustomerWallet`), en quatre groupes :
	 * - `late`, celles dont le solde libre ne règle pas les ventes déjà livrées, la règle de `walletOwed`
	 *   (`getDueByProducer()`), ou dont le solde est négatif ;
	 * - `toCredit`, celles qui ne règlent pas leur prochaine distribution (`due`) ;
	 * - `toReturn`, le solde positif d'un ancien adhérent ;
	 * - `nothing`, les autres, sans montant.
	 * Chaque rang porte la cagnotte (`eCustomer`), `amount`, ce qui lui manque, ou ce qui reste à rendre,
	 * `NULL` sans rien à régler, et `gauge`, la part de sa jauge que le solde remplit (`done`) et celle
	 * qui manque (`missing`), en pourcentages, pour `late` et `toCredit` seulement : sans manque, une jauge
	 * pleine ne dirait rien.
	 */
	private static function getWalletMode(Producer $eProducer): array {

		$byType = array_fill_keys(['late', 'toCredit', 'toReturn', 'nothing'], []);

		foreach($eProducer['cCustomerWallet'] as $eCustomer) {

			if($eCustomer['unpaid'] > $eCustomer['balanceFree'] or $eCustomer['balance'] < 0.0) {
				$type = 'late';
				$amount = max($eCustomer['missing'], -$eCustomer['balance']);
			} else if($eCustomer['retired'] and $eCustomer['balance'] > 0.0) {
				$type = 'toReturn';
				$amount = $eCustomer['balance'];
			} else if($eCustomer['due']) {
				$type = 'toCredit';
				$amount = $eCustomer['missing'];
			} else {
				$type = 'nothing';
				$amount = NULL;
			}

			$byType[$type][] = [
				'eCustomer' => $eCustomer,
				'amount' => $amount,
				'gauge' => in_array($type, ['late', 'toCredit'], TRUE) ? self::getWalletGauge($eCustomer['balance'], $amount) : NULL
			];

		}

		$groups = [];

		foreach($byType as $type => $rowsType) {

			if($rowsType === []) {
				continue;
			}

			$groups[] = [
				'type' => $type,
				'alert' => ($type === 'late'),
				'lateDays' => 0,
				'quiet' => ($type === 'nothing'),
				'total' => ($type === 'nothing') ? NULL : round(array_sum(array_column($rowsType, 'amount')), 2),
				'rows' => $rowsType,
				'fold' => []
			];

		}

		return [
			'late' => count($byType['late']),
			'groups' => self::fillContracts($groups, fn(array $row) => $row['eCustomer']['cSubscription']->makeArray(fn(Subscription $eSubscription) => $eSubscription['contract']))
		];

	}

	/**
	 * La jauge d'une cagnotte : le solde en part pleine, ce qui lui manque en part hachurée. Un solde
	 * nul ou négatif ne remplit rien, et une cagnotte vide à qui rien ne manque n'a pas de jauge.
	 *
	 * @return array{done: float, missing: float}|null en pourcentages de la jauge
	 */
	private static function getWalletGauge(float $balance, float $missing): ?array {

		$done = max(0.0, $balance);

		if($done + $missing <= 0.0) {
			return NULL;
		}

		$donePercent = round($done / ($done + $missing) * 100, 2);

		return ['done' => $donePercent, 'missing' => round(100 - $donePercent, 2)];

	}

	/**
	 * À chaque distribution, un groupe par distribution, dans l'ordre des dates : d'abord celles déjà
	 * livrées qui gardent une vente à régler (`cSaleOwed`), en retard quand elles sont passées, puis la
	 * prochaine de chaque souscription qui court, repliée (`SaleLib::getNextSalesBySubscriptions()`).
	 * Chaque groupe porte sa distribution (`eDistribution`), dont la feuille règle ses ventes, et chaque
	 * rang l'adhérent (`eCustomer`), la souscription de la vente (`eSubscription`), la première quand
	 * elle en réunit plusieurs, la vente
	 * (`eSale`), ce qu'elle doit (`amount`) et `pay`, vrai quand elle se marque payée
	 * (`\selling\Sale::acceptPayPayment()`).
	 */
	private static function getSaleMode(Producer $eProducer, \Collection $cCustomer): array {

		$today = \Clock::date();

		$byShopDate = [];
		$cSubscriptionNext = new \Collection();

		foreach($cCustomer as $eCustomer) {

			$cSubscriptionSale = $eCustomer['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription['dueMode'] === 'sale', clone: FALSE);

			if($cSubscriptionSale->empty()) {
				continue;
			}

			foreach($eCustomer['cSaleOwed'] as $eSale) {

				$byShopDate[$eSale['shopDate']['id']] ??= ['date' => $eSale['shopDate']['deliveryDate'], 'quiet' => FALSE, 'eDistribution' => new Distribution(), 'rows' => []];
				$byShopDate[$eSale['shopDate']['id']]['rows'][] = [
					'eCustomer' => $eCustomer,
					'eSubscription' => $eSale['cSubscriptionOwed']->first(),
					'eSale' => $eSale,
					'amount' => $eSale['owed']
				];

			}

			// La prochaine distribution n'est posée que sur les souscriptions qui courent (`getCustomersForProducer()`).
			$cSubscriptionNext->mergeCollection($cSubscriptionSale->find(fn(Subscription $eSubscription) => (
				$eSubscription->offsetExists('eDistributionNext') and
				$eSubscription['eDistributionNext']->notEmpty()
			), clone: FALSE), reindex: FALSE);

		}

		foreach(SaleLib::getNextSalesBySubscriptions($cSubscriptionNext) as ['eSale' => $eSale, 'cSubscription' => $cSubscription, 'amount' => $amount]) {

			$eSubscription = $cSubscription->first();
			$eDistribution = $eSubscription['eDistributionNext'];

			$byShopDate[$eDistribution['shopDate']['id']] ??= ['date' => $eDistribution['shopDate']['deliveryDate'], 'quiet' => TRUE, 'eDistribution' => $eDistribution, 'rows' => []];
			$byShopDate[$eDistribution['shopDate']['id']]['rows'][] = [
				'eCustomer' => $cCustomer[$eSubscription['customerProducer']['id']],
				'eSubscription' => $eSubscription,
				'eSale' => $eSale,
				'amount' => $amount
			];

		}

		if($byShopDate === []) {
			return ['late' => 0, 'groups' => []];
		}

		// Une distribution par date (UNIQUE) : la feuille d'une vente due se lit par sa date.
		$cDistribution = Distribution::model()
			->select(['id', 'shopDate'])
			->whereShopDate('IN', array_keys($byShopDate))
			->getCollection(NULL, NULL, 'shopDate');

		$sales = [];

		foreach($byShopDate as $rowsDate) {
			foreach($rowsDate['rows'] as $row) {
				$sales[] = $row['eSale']['id'];
			}
		}

		$cSalePay = \selling\Sale::model()
			->select(['id', 'profile', 'preparationStatus', 'closed', 'invoice', 'paymentStatus', 'cPayment' => \payment\PaymentTransactionLib::delegateBySale()])
			->whereId('IN', $sales)
			->getCollection(NULL, NULL, 'id');

		// Comme `Sale::canWrite()`, que la route du règlement exige.
		$canPay = $eProducer['producer']->canWriteSelling();

		uasort($byShopDate, fn(array $date1, array $date2) => $date1['date'] <=> $date2['date']);

		$collator = \L::getCollator(TRUE);

		$groups = [];
		$late = 0;

		foreach($byShopDate as $shopDate => $rowsDate) {

			$alert = ($rowsDate['quiet'] === FALSE and $rowsDate['date'] < $today);

			$rows = array_map(function(array $row) use($cSalePay, $canPay) {
				$row['pay'] = ($canPay and $cSalePay->offsetExists($row['eSale']['id']) and $cSalePay[$row['eSale']['id']]->acceptPayPayment());
				return $row;
			}, $rowsDate['rows']);

			usort($rows, fn(array $row1, array $row2) => $collator->compare($row1['eCustomer']->getName(), $row2['eCustomer']->getName()) ?: ($row1['eSale']['id'] <=> $row2['eSale']['id']));

			if($alert) {
				$late += count($rows);
			}

			$groups[] = [
				'type' => 'date',
				'date' => $rowsDate['date'],
				'withYear' => DistributionLib::isOutsideYear($rowsDate['date'], $today),
				'eDistribution' => $rowsDate['quiet'] ? $rowsDate['eDistribution'] : ($cDistribution[$shopDate] ?? new Distribution()),
				'alert' => $alert,
				'lateDays' => $alert ? self::getLateDays($rowsDate['date']) : 0,
				'quiet' => $rowsDate['quiet'],
				'total' => round(array_sum(array_column($rows, 'amount')), 2),
				'rows' => $rowsDate['quiet'] ? [] : $rows,
				'fold' => $rowsDate['quiet'] ? $rows : []
			];

		}

		return [
			'late' => $late,
			'groups' => self::fillContracts($groups, fn(array $row) => [$row['eSubscription']['contract']])
		];

	}

	/**
	 * Les contrats des rangs de chaque groupe (`$getContracts` les lit sur un rang, un seul hors de la
	 * cagnotte, qui règle tous ceux de l'adhérent) : sur chaque rang quand les rangs du groupe n'ont pas
	 * tous les mêmes (`withContract`), en tête du groupe quand ils les ont tous et que le mode en a
	 * plusieurs (`contract`). Un mode dont tous les rangs ont les mêmes contrats ne les dit pas.
	 */
	private static function fillContracts(array $groups, \Closure $getContracts): array {

		$namesByGroup = [];
		$names = [];

		foreach($groups as $key => $group) {

			$namesByGroup[$key] = [];

			foreach([$group['rows'], $group['fold']] as $rows) {
				foreach($rows as $row) {

					$contracts = [];

					foreach($getContracts($row) as $eContract) {
						$contracts[$eContract['id']] = $eContract['name'];
					}

					$namesByGroup[$key][implode(',', array_keys($contracts))] = implode(', ', $contracts);

				}
			}

			$names += $namesByGroup[$key];

		}

		foreach($groups as $key => $group) {
			$groups[$key]['withContract'] = (count($namesByGroup[$key]) > 1);
			$groups[$key]['contract'] = (count($names) > 1 and count($namesByGroup[$key]) === 1) ? current($namesByGroup[$key]) : NULL;
		}

		return $groups;

	}

	/** Les jours écoulés depuis cette date passée. */
	private static function getLateDays(string $date): int {
		return (int)new \DateTime($date)->diff(new \DateTime(\Clock::date()))->days;
	}

	/**
	 * Les lignes du tableau de l'onglet Règlements, une fiche `\selling\Customer` par adhérent, rangées
	 * par nom. Le rattachement porte ses cagnottes (`WalletLib::fillByProducer()`), que la lecture ne
	 * relance pas : la page du bureau les a déjà lues pour chaque producteur
	 * (`WalletLib::getProducersByAmap()`).
	 *
	 * Côté producteur, la population est celle de `getDueByProducer()`, gardée quand l'adhérent a une
	 * souscription signée qui court, quelque chose à demander, à facturer ou à rendre, ou une cagnotte
	 * du rattachement (`cCustomerWallet`). Au bureau (`$forCollective`), les cagnottes seules : il ne lit
	 * ni les ventes, ni les factures, ni les échéances du producteur. Une exception, hors de cet onglet :
	 * le panneau qui refuse la fermeture de l'AMAP (`CloseLib::fillProducersServing()`) lui dit, pour
	 * chaque adhérent, ce qui la retient encore, échéances, cagnotte à recharger et montants à régler,
	 * sans les ventes ni les factures d'un contrat qui court.
	 *
	 * Chaque fiche porte :
	 * - `cSubscription`, ses souscriptions qui courent ou qui ont quelque chose à régler, chacune avec
	 *   son contrat et son mode effectif (`paymentModeEffective`, `invoicingEffective`, `dueMode`),
	 *   rangées par nom de contrat ;
	 * - `eCustomerWallet`, sa cagnotte chez le producteur et ce que son solde couvre
	 *   (`WalletLib::fillCoverageByCustomers()`), vide sans cagnotte, et `balance`, son solde, `NULL`
	 *   sans cagnotte ;
	 * - `ask`, ce qui est à demander : les ventes livrées et les factures émises qui restent à régler
	 *   (`cSaleOwed`, `cInvoiceOwed`), les échéances arrivées sous l'échéancier
	 *   (`cSubscriptionPaymentDue`, exactement celles-là), et ce qui manque à une cagnotte qui ne règle
	 *   pas sa prochaine distribution (`missing` quand `due`) ; `askLate`, les jours de retard de la plus
	 *   ancienne de ces pièces échue avant aujourd'hui, `NULL` sans retard ; `askNext`, la date pour
	 *   laquelle la cagnotte manque, `NULL` quand ce qui manque est déjà livré ou sans manque ;
	 * - `toInvoice`, ce que valent ses livraisons sur facture dont l'écran de facturation propose la vente, et
	 *   `invoicePeriods`, les périodes du menu « Facturer » de leur contrat qui en contiennent une ;
	 * - `toReturn`, le solde positif d'une cagnotte d'un ancien adhérent, et `retired`, vrai quand
	 *   l'adhérent a quitté l'AMAP ;
	 * - `eDistributionSheet`, la feuille de sa dernière vente à régler (`getDueByProducer()`) ;
	 * - `nextAt`, par mode de ses souscriptions, la prochaine date : la prochaine distribution à la
	 *   distribution, la prochaine échéance à venir sous l'échéancier, `NULL` sinon.
	 */
	public static function getCustomersByProducer(Producer $eProducer, bool $forCollective): \Collection {

		$eProducer->expects(['id', 'producer', 'cCustomerWallet']);

		$cCustomer = $forCollective ? self::getCustomersForCollective($eProducer) : self::getCustomersForProducer($eProducer);

		foreach($cCustomer as $eCustomer) {
			self::fillAsk($eCustomer);
		}

		$cCustomer = $cCustomer->find(fn(\selling\Customer $eCustomer) => (
			$eCustomer['eCustomerWallet']->notEmpty() or
			$eCustomer['ask'] > 0.0 or
			$eCustomer['toInvoice'] > 0.0 or
			$eCustomer['cSubscription']->contains(fn(Subscription $eSubscription) => self::isRunning($eSubscription))
		));

		$collator = \L::getCollator(TRUE);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['cSubscription']->sort(fn(Subscription $e1, Subscription $e2) => $collator->compare($e1['contract']['name'], $e2['contract']['name']) ?: ($e1['id'] <=> $e2['id']));
		}

		return $cCustomer->sort(fn(\selling\Customer $e1, \selling\Customer $e2) => $collator->compare($e1->getName(), $e2->getName()) ?: ($e1['id'] <=> $e2['id']));

	}

	/** Une souscription signée dont la période n'est pas finie. */
	private static function isRunning(Subscription $eSubscription): bool {
		return ($eSubscription['status'] === Subscription::SIGNED and $eSubscription['endAt'] >= \Clock::date());
	}

	/**
	 * Les lignes du producteur : ce que chaque adhérent doit (`getDueByProducer()`), sa cagnotte, les
	 * périodes à facturer et la prochaine distribution.
	 */
	private static function getCustomersForProducer(Producer $eProducer): \Collection {

		$cCustomer = self::getDueByProducer($eProducer);
		$cSubscriptionSale = new \Collection();

		foreach($cCustomer as $customer => $eCustomer) {

			$eCustomerWallet = $eProducer['cCustomerWallet']->offsetExists($customer) ? $eProducer['cCustomerWallet'][$customer] : new \selling\Customer();

			$eCustomer['cSubscription'] = $eCustomer['cSubscription']->find(fn(Subscription $eSubscription) => (
				self::isRunning($eSubscription) or
				$eSubscription['pending'] or
				($eCustomerWallet->notEmpty() and $eCustomerWallet['cSubscription']->offsetExists($eSubscription['id']))
			));

			$eCustomer['eCustomerWallet'] = $eCustomerWallet;
			$eCustomer['retired'] = $eCustomerWallet->notEmpty()
				? $eCustomerWallet['retired']
				: ($eCustomer['cSubscription']->notEmpty() and $eCustomer['cSubscription']->first()['customer']['status'] === \selling\Customer::INACTIVE);
			$eCustomer['cSubscriptionPaymentDue'] = $eCustomer['cSubscriptionPayment'];

			// Sans clone : la prochaine distribution se pose sur les souscriptions de la fiche.
			$cSubscriptionSale->mergeCollection($eCustomer['cSubscription']->find(fn(Subscription $eSubscription) => ($eSubscription['dueMode'] === 'sale' and self::isRunning($eSubscription)), clone: FALSE), reindex: FALSE);

		}

		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscriptionSale);

		$periods = self::getInvoicePeriodsByProducer($eProducer, $cCustomer);

		foreach($cCustomer as $eCustomer) {

			$eCustomer['invoicePeriods'] = self::findInvoicePeriods($periods, $eCustomer['toInvoiceDates']);

			// Dans l'ordre de `DUE_MODES`, celui où l'écran dit les modes.
			$nextAt = array_intersect_key(array_fill_keys(self::DUE_MODES, NULL), array_flip($eCustomer['cSubscription']->getColumn('dueMode')));

			foreach($eCustomer['cSubscription'] as $eSubscription) {

				$date = match($eSubscription['dueMode']) {
					'sale' => ($cSubscriptionSale->offsetExists($eSubscription['id']) and $eSubscription['eDistributionNext']->notEmpty()) ? $eSubscription['eDistributionNext']['shopDate']['deliveryDate'] : NULL,
					'scheduled' => $eCustomer['scheduledNextAt']['scheduled'],
					'invoice', 'wallet' => NULL
				};

				if($date !== NULL and ($nextAt[$eSubscription['dueMode']] === NULL or $date < $nextAt[$eSubscription['dueMode']])) {
					$nextAt[$eSubscription['dueMode']] = $date;
				}

			}

			$eCustomer['nextAt'] = $nextAt;

		}

		return $cCustomer;

	}

	/**
	 * Les lignes du bureau : une par cagnotte du rattachement, avec ses seules souscriptions en cagnotte,
	 * sans pièce du producteur.
	 */
	private static function getCustomersForCollective(Producer $eProducer): \Collection {

		$cCustomer = new \Collection();

		foreach($eProducer['cCustomerWallet'] as $customer => $eCustomerWallet) {

			// Des copies : le mode se pose sur la ligne, pas sur la cagnotte que le rattachement garde.
			$cSubscription = $eCustomerWallet['cSubscription']->find();

			foreach($cSubscription as $eSubscription) {
				[$eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']] = SubscriptionLib::getPaymentMode($eSubscription);
				$eSubscription['dueMode'] = 'wallet';
			}

			$cCustomer[$customer] = new \selling\Customer([
				'id' => $eCustomerWallet['id'],
				'name' => $eCustomerWallet['name'],
				'cSubscription' => $cSubscription,
				'eCustomerWallet' => $eCustomerWallet,
				'retired' => $eCustomerWallet['retired'],
				'cSaleOwed' => new \Collection(),
				'cInvoiceOwed' => new \Collection(),
				'cSubscriptionPaymentDue' => new \Collection(),
				'eDistributionSheet' => new Distribution(),
				'toInvoice' => 0.0,
				'invoicePeriods' => [],
				'nextAt' => ['wallet' => NULL]
			]);

		}

		return $cCustomer;

	}

	/**
	 * Ce qui est à demander à l'adhérent, posé sur sa fiche avec son retard et sa date, puis son solde
	 * et ce qui reste à rendre (`getCustomersByProducer()`).
	 */
	private static function fillAsk(\selling\Customer $eCustomer): void {

		$today = \Clock::date();
		$eCustomerWallet = $eCustomer['eCustomerWallet'];

		$walletAsk = ($eCustomerWallet->notEmpty() and $eCustomerWallet['due']) ? $eCustomerWallet['missing'] : 0.0;

		$eCustomer['balance'] = $eCustomerWallet->empty() ? NULL : $eCustomerWallet['balance'];
		$eCustomer['toReturn'] = ($eCustomer['retired'] and $eCustomer['balance'] > 0.0) ? $eCustomer['balance'] : 0.0;

		$eCustomer['ask'] = SubscriptionLib::getAmountSum(
			$walletAsk,
			...array_values($eCustomer['cSaleOwed']->getColumn('owed')),
			...array_values($eCustomer['cInvoiceOwed']->getColumn('owed')),
			...array_values($eCustomer['cSubscriptionPaymentDue']->getColumn('amount'))
		);

		$eCustomer['askNext'] = ($walletAsk > 0.0) ? $eCustomerWallet['uncoveredAt'] : NULL;

		// Une vente est due le jour de sa livraison, une facture à son échéance quand elle en porte une, une
		// échéance à sa date.
		$dates = array_merge(
			array_values($eCustomer['cSaleOwed']->getColumn('deliveredAt')),
			array_values(array_filter($eCustomer['cInvoiceOwed']->getColumn('dueDate'), fn(?string $date) => $date !== NULL)),
			array_values($eCustomer['cSubscriptionPaymentDue']->getColumn('dueAt'))
		);

		$late = array_filter($dates, fn(string $date) => $date < $today);

		$eCustomer['askLate'] = ($late === []) ? NULL : (int)round((strtotime($today) - strtotime(min($late))) / 86400);

	}

	/**
	 * Les périodes que le menu « Facturer » de la fiche de chaque contrat propose, pour les contrats dont
	 * un adhérent a une livraison à facturer : le chemin de la fiche du contrat (`page/contract.p.php`),
	 * sans recalcul. Chaque période porte son contrat (`eContract`) et sa clé (`period`), qui voyage dans
	 * l'adresse de l'écran de facturation (`ContractUi::urlInvoice()`).
	 *
	 * @return array<int, array<string, array>> par identifiant de contrat, puis par clé de période
	 */
	private static function getInvoicePeriodsByProducer(Producer $eProducer, \Collection $cCustomer): array {

		$contracts = [];

		foreach($cCustomer as $eCustomer) {
			$contracts = array_merge($contracts, array_keys($eCustomer['toInvoiceDates']));
		}

		if($contracts === []) {
			return [];
		}

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereId('IN', array_unique($contracts))
			->getCollection(NULL, NULL, 'id');

		$periodsByContract = [];

		foreach($cContract as $eContract) {

			$periodsByContract[$eContract['id']] = [];

			$invoiced = SubscriptionLib::getInvoicedByContract($eContract);
			$periods = ContractLib::getInvoicePeriods($eContract, $invoiced);

			if($periods === []) {
				continue;
			}

			foreach(SaleLib::getInvoicePeriodsWithSales($eProducer['producer'], $invoiced, $periods) as $period => $values) {
				$periodsByContract[$eContract['id']][$period] = ['eContract' => $eContract, 'period' => $period] + $values;
			}

		}

		return $periodsByContract;

	}

	/**
	 * Parmi les périodes à facturer, celles de son rythme qui contiennent une livraison à facturer de
	 * l'adhérent : facturer une période facture tous les adhérents du contrat, et la ligne ne propose que
	 * celles qui le concernent.
	 *
	 * @param array<int, array<string, string[]>> $toInvoiceDates par contrat, puis par rythme
	 */
	private static function findInvoicePeriods(array $periodsByContract, array $toInvoiceDates): array {

		$periods = [];

		foreach($toInvoiceDates as $contract => $datesByInvoicing) {

			foreach($periodsByContract[$contract] as $values) {

				// Les périodes du contrat suivent le rythme de chacun de ses adhérents, et une dérogation
				// donne à celui-ci un rythme que les autres n'ont pas : une période d'un autre rythme ne
				// porte aucune de ses livraisons.
				foreach($datesByInvoicing[$values['invoicing']] ?? [] as $date) {

					if($date >= $values['start'] and $date <= $values['end']) {
						$periods[] = $values;
						break;
					}

				}

			}

		}

		return $periods;

	}

	/**
	 * Le reste à venir de chaque souscription de l'adhérent sur ce rattachement, pour l'en-tête
	 * « À venir » de son historique, un rang par contrat : par la cagnotte, ce que ses dates à venir lui
	 * prendront (`upcomingBySubscription`, `WalletLib::fillCoverageByCustomers()`), aux autres modes son
	 * `dueAmount` (`getDueByProducer()`). Seules les souscriptions qui ont encore un montant à venir,
	 * rangées par nom de contrat, chacune avec son contrat et son mode (`dueMode`). Le rattachement porte
	 * ses cagnottes (`WalletLib::fillByProducer()`).
	 *
	 * ⚠️ Une lecture du producteur : elle rend aussi ce qui reste dû sur ses ventes, ses factures et ses
	 * échéances, que le bureau ne lit pas (B1, comme `getCustomersByProducer()` au bureau). Un appelant du
	 * bureau ne garde que `dueMode` à `wallet`.
	 *
	 * @return array<int, array{eSubscription: Subscription, amount: float}> par identifiant de souscription
	 */
	public static function getUpcomingByCustomer(Producer $eProducer, \selling\Customer $eCustomer): array {

		$eProducer->expects(['id', 'producer', 'cCustomerWallet']);
		$eCustomer->expects(['id']);

		$cCustomer = self::getDueByProducer($eProducer, $eCustomer);

		if($cCustomer->offsetExists($eCustomer['id']) === FALSE) {
			return [];
		}

		$eCustomerWallet = $eProducer['cCustomerWallet']->offsetExists($eCustomer['id']) ? $eProducer['cCustomerWallet'][$eCustomer['id']] : new \selling\Customer();

		$collator = \L::getCollator(TRUE);

		$cSubscription = $cCustomer[$eCustomer['id']]['cSubscription']
			->sort(fn(Subscription $e1, Subscription $e2) => $collator->compare($e1['contract']['name'], $e2['contract']['name']) ?: ($e1['id'] <=> $e2['id']));

		$upcoming = [];

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['dueMode'] === 'wallet') {
				$amount = $eCustomerWallet->empty() ? 0.0 : $eCustomerWallet['upcomingBySubscription'][$eSubscription['id']];
			} else {
				$amount = $eSubscription['dueAmount'];
			}

			if($amount > 0.0) {
				$upcoming[$eSubscription['id']] = ['eSubscription' => $eSubscription, 'amount' => $amount];
			}

		}

		return $upcoming;

	}

	/**
	 * Les échéances que le producteur a notées réglées pour cet adhérent, sur les contrats de ce
	 * rattachement, la dernière notée en tête : les lignes « Échéance réglée » de son historique. Elles se
	 * lisent avec ce qu'`acceptUnpay()` interroge, pour la roue qui annule, et avec qui les a notées
	 * (`paidBy`).
	 *
	 * ⚠️ Une lecture du producteur : une échéance se note réglée chez lui, et
	 * `paidBy` nomme son équipe. Le bureau ne lit pas ses échéances (B1) et ne l'appelle pas.
	 */
	public static function getPaidByCustomer(Producer $eProducer, \selling\Customer $eCustomer): \Collection {

		$eProducer->expects(['id']);
		$eCustomer->expects(['id']);

		$selection = self::getForPaySelection();
		$selection['paidBy'] = ['firstName', 'lastName', 'vignette'];
		$selection['subscription']['contract'][] = 'name';

		return SubscriptionPayment::model()
			->select($selection)
			->whereSubscription('IN', new SubscriptionModel()
				->select('id')
				->whereContract('IN', new ContractModel()->select('id')->whereProducer($eProducer)->getSql('t'))
				->whereCustomerProducer($eCustomer)
				->getSql())
			->wherePaidAt('!=', NULL)
			->sort(['paidAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Ajoute à l'adhérent ce qu'une ligne de l'AMAP doit sur sa vente ou sa facture. La pièce entre une
	 * fois dans `cSaleOwed` ou `cInvoiceOwed`, ses lignes y additionnent leur `owed`, et
	 * `cSubscriptionOwed` garde les souscriptions de ces lignes, que l'onglet Règlements nomme.
	 */
	private static function addOwed(\selling\Customer $eCustomer, \selling\Sale|\selling\Invoice $ePayer, Subscription $eSubscription, float $amount): void {

		$property = ($ePayer instanceof \selling\Sale) ? 'cSaleOwed' : 'cInvoiceOwed';

		if($eCustomer[$property]->offsetExists($ePayer['id']) === FALSE) {
			$ePayer['owed'] = 0.0;
			$ePayer['cSubscriptionOwed'] = new \Collection();
			$eCustomer[$property][$ePayer['id']] = $ePayer;
		}

		$eCustomer[$property][$ePayer['id']]['owed'] = SubscriptionLib::getAmountSum($eCustomer[$property][$ePayer['id']]['owed'], $amount);
		$eCustomer[$property][$ePayer['id']]['cSubscriptionOwed'][$eSubscription['id']] = $eSubscription;

	}

	/**
	 * Ce que chaque ligne de l'AMAP d'une vente ou d'une facture réglée en partie doit encore. La pièce
	 * peut porter d'autres lignes que celles de l'AMAP, qui gardent leur part de ce qui reste dû
	 * (`\payment\PaymentTransactionLib::getOwedByElement()`) : celles de l'AMAP prennent la leur au prorata de
	 * leur montant, arrondie une fois pour toutes, puis partagée entre elles le reste d'arrondi sur la
	 * dernière (`splitByShares()`), pour que leur somme retombe au centime. Lu par
	 * `SaleLib::getOwedBySubscriptions()`.
	 *
	 * @return array<int, float> ce que chaque ligne doit encore, par identifiant de ligne
	 */
	public static function getOwedByItems(\selling\Sale|\selling\Invoice $ePayer, \Collection $cItem): array {

		$amounts = $cItem->getColumn('netPriceIncludingVat', 'id');
		$amountsTotal = SubscriptionLib::getAmountSum(...array_values($amounts));

		$owed = \payment\PaymentTransactionLib::getOwedByElement($ePayer);
		$required = round($owed + $ePayer['paymentAmount'], 2);

		// Des lignes à 0 € n'ont rien à partager, et le partage au prorata diviserait par leur somme.
		if($amountsTotal === 0.0) {
			return array_fill_keys(array_keys($amounts), 0.0);
		}

		return self::splitByShares(round($amountsTotal * $owed / $required, 2), $amounts);

	}

	/**
	 * Les dates à poser au jour `$on`, toujours une au moins : une souscription sans échéance serait
	 * une souscription que personne ne règle. Une date d'avant `$on` ne se pose pas (RB4). `$on` vaut
	 * aujourd'hui, pour la pose comme pour l'annonce.
	 *
	 * `$fromServed` (`isDueFromServed()`) retire aussi les dates d'avant le premier panier servi : un
	 * adhérent qui arrive en avril ne règle rien en novembre (glaçon C). Sans date à partir de là, la
	 * dernière date porte tout tant qu'elle ne précède pas `$on`, et `$on` ensuite.
	 *
	 * `$paymentMode` est le mode effectif de la souscription (`getScheduleDates()`).
	 *
	 * @param array<string, int|float> $served les dates servies et leur poids (`SubscriptionDistributionLib::fillServedBySubscriptions()`)
	 */
	public static function getDueDates(Contract $eContract, string $paymentMode, array $served, bool $fromServed, string $on): array {

		$paymentDates = self::getScheduleDates($eContract, $paymentMode);

		$from = ($fromServed and $served !== []) ? max($on, array_key_first($served)) : $on;

		$dueDates = array_values(array_filter($paymentDates, fn(string $paymentDate) => ($paymentDate >= $from)));

		if($dueDates !== []) {
			return $dueDates;
		}

		$paymentLast = ($paymentDates === []) ? NULL : max($paymentDates);

		return [($paymentLast !== NULL and $paymentLast >= $on) ? $paymentLast : $on];

	}

	/**
	 * Les dates que garde le nombre de règlements choisi (`Subscription::paymentCount`) : les premières
	 * de `$dueDates`, qui partent déjà du début de la souscription (`isDueFromServed()`), autant qu'il
	 * en manque aux échéances gardées (`$datesKept`) pour faire ce nombre. Une souscription en 3 fois
	 * n'en porte jamais 4, ni après une repose, ni après un changement de formule.
	 *
	 * Le nombre ne se lit que sous l'échéancier, selon le mode effectif : une dérogation vers un autre
	 * mode le garde en base sans le lire. Il ne se relit pas contre les nombres
	 * du contrat, et un nombre que le producteur a décoché depuis reste celui de la souscription.
	 * `NULL` garde toutes les dates.
	 *
	 * @param string[] $dueDates les dates à poser, rangées (`getDueDates()`)
	 * @param string[] $datesKept les dates des échéances que la souscription garde
	 */
	public static function getDueDatesCounted(array $dueDates, string $paymentMode, ?int $paymentCount, array $datesKept = []): array {

		if(
			$paymentCount === NULL or
			Contract::isScheduleMode($paymentMode) === FALSE
		) {
			return $dueDates;
		}

		$missing = $paymentCount - count(array_diff($datesKept, $dueDates));

		return array_slice($dueDates, 0, max(0, $missing));

	}

	/**
	 * Les dates que la pose écrit pour cette souscription (`createBySubscription()`).
	 *
	 * `$eSubscription` porte `startAt`, `paymentCount` et ses dates servies
	 * (`SubscriptionDistributionLib::fillServedBySubscriptions()`). `$paymentMode` est son mode
	 * effectif, et `$datesKept` les dates des échéances qu'elle garde (`getDueDatesCounted()`).
	 */
	public static function getDueDatesBySubscription(Contract $eContract, Subscription $eSubscription, string $paymentMode, array $datesKept = []): array {

		$eSubscription->expects(['startAt', 'paymentCount', 'served']);

		$dueDates = self::getDueDates($eContract, $paymentMode, $eSubscription['served'], self::isDueFromServed($eContract, $eSubscription['startAt']), \Clock::date());

		return self::getDueDatesCounted($dueDates, $paymentMode, $eSubscription['paymentCount'], $datesKept);

	}

	/**
	 * Les dates que le contrat donne à une souscription réglée selon `$paymentMode`, son mode effectif,
	 * avant que `getDueDates()` n'en retire les passées. Sous l'échéancier, les échéances du contrat
	 * (`Contract::hasPaymentSchedule()`). Aucune sinon : un contrat sans échéance se règle au jour de la
	 * pose (RB6).
	 */
	public static function getScheduleDates(Contract $eContract, string $paymentMode): array {

		$eContract->expects(['paymentMode', 'paymentDates']);

		if(
			Contract::isScheduleMode($paymentMode) and
			$eContract->hasPaymentSchedule()
		) {
			return $eContract['paymentDates'];
		}

		return [];

	}

	/**
	 * Le calendrier qu'une souscription réglée ainsi reçoit du contrat, `NULL` sous les modes qui ne
	 * posent aucune échéance (`Contract::createsPayments()`). Le contrat (`ContractLib::update()`) et
	 * la dérogation d'une souscription (`SubscriptionLib::update()`) le comparent avant et après leur
	 * écriture : un calendrier qui change repose les échéances, un calendrier égal ne fait que
	 * repartager les montants.
	 */
	public static function getSchedule(Contract $eContract, string $paymentMode): ?array {

		if(Contract::createsPayments($paymentMode) === FALSE) {
			return NULL;
		}

		return self::getScheduleDates($eContract, $paymentMode);

	}

	/**
	 * Les échéances d'une souscription partent-elles de son premier panier servi (`getDueDates()`) ?
	 *
	 * Oui pour un adhérent arrivé après le début du contrat : les dates d'avant son arrivée règlent des
	 * paniers qu'il ne reçoit pas. Non pour celui qui commence avec le contrat : les dates que le
	 * producteur pose avant la première distribution sont un règlement d'avance, que l'adhérent doit
	 * comme les autres.
	 */
	public static function isDueFromServed(Contract $eContract, string $startAt): bool {

		$eContract->expects(['startAt']);

		return ($startAt > $eContract['startAt']);

	}

	/**
	 * L'échéancier qu'une souscription signée aujourd'hui recevrait, avant qu'elle existe : ce que le
	 * formulaire annonce sous « Mon règlement » (G10-15). Un montant par date de `getDueDates()`,
	 * partagé à l'euro et au minimum par échéance (`splitByEuro()`), comme `fillAmounts()` le partagera
	 * à la signature. Vide hors de l'échéancier et sur un contrat sans dates : il n'y a alors pas
	 * d'échéancier à annoncer.
	 *
	 * `$paymentCount` est le nombre de règlements de la souscription construite
	 * (`getDueDatesCounted()`), `NULL` pour toutes les dates.
	 *
	 * `$amount` vaut `NULL` tant qu'aucune formule n'est choisie : les dates s'annoncent quand même.
	 * Le partage ne s'écrit qu'ici : à chaque geste, le formulaire redemande cet échéancier au serveur
	 * (`subscription:planned`), le navigateur n'arrondissant pas un demi-centime comme `round()`.
	 *
	 * `$served` porte les dates que le formulaire retient, et leur poids
	 * (`SubscriptionLib::prepareServed()`), et `$startAt` le début de la souscription, `NULL` pour une
	 * souscription qui commence avec le contrat. Sans dates, l'échéancier part d'aujourd'hui à parts
	 * égales.
	 *
	 * @return array<string, ?float> le montant de chaque échéance, par date
	 */
	public static function getPlanned(Contract $eContract, ?float $amount, array $served = [], ?string $startAt = NULL, ?int $paymentCount = NULL): array {

		$eContract->expects(['startAt', 'paymentMode', 'paymentDates']);

		if($eContract->asksPaymentDates() === FALSE or $eContract['paymentDates'] === NULL) {
			return [];
		}

		$dueDates = self::getDueDates($eContract, $eContract['paymentMode'], $served, self::isDueFromServed($eContract, $startAt ?? $eContract['startAt']), \Clock::date());
		$dueDates = self::getDueDatesCounted($dueDates, $eContract['paymentMode'], $paymentCount);

		if($amount === NULL) {
			return array_fill_keys($dueDates, NULL);
		}

		$planned = self::splitByEuro(self::getAmountPlanned($amount), $dueDates, $eContract->getPaymentMin());

		// Les dernières dates restent à 0 € quand le montant ne leur laisse pas un euro chacune, et la
		// fiche les cache (`findDue()`) : l'annonce aussi, en gardant la première, qui porte tout.
		return array_slice($planned, 0, max(1, count(array_filter($planned, fn(float $due) => $due > 0.0))), TRUE);

	}

	/**
	 * Les cartes du nombre de règlements (`SubscriptionUi::getPaymentCountChoices()`), une par nombre
	 * réel d'échéances : `payments`, le nombre d'échéances de l'échéancier que `getPlanned()` annonce,
	 * `counts`, les nombres proposés qui y mènent, la plus petite et la plus grande échéance, égales
	 * quand toutes valent le même, `NULL` aux deux tant qu'aucun montant ne se chiffre, et `about`,
	 * vrai quand la plus grande ne dépasse la plus petite que de centimes : la carte dit alors un
	 * montant approché, et sinon les deux montants, une dernière qui porte des euros de plus ne se
	 * disant pas « environ » (23,99 € en 12 font onze échéances de 1 € et une de 12,99 €).
	 *
	 * Le minimum par échéance (`Contract::getPaymentMin()`) peut donner le même échéancier à deux
	 * nombres proposés : ils font une seule carte, rangée sous le plus petit (ce qu'elle poste est dans
	 * `SubscriptionUi::getPaymentCountChoices()`), et le partage du serveur rend le même échéancier
	 * pour l'un ou l'autre (décidé le 2026-11-25,
	 * planche amap-b25-minimum). Une seule entrée ne se choisit pas, et la phrase du règlement dit son
	 * nombre réel. Vide quand le contrat ne propose aucun nombre.
	 *
	 * @return array<int, array{payments: int, counts: int[], min: ?float, max: ?float, about: bool}> par plus petit nombre proposé de chaque carte
	 */
	public static function getPlannedByCount(Contract $eContract, ?float $amount, array $served = [], ?string $startAt = NULL): array {

		$eContract->expects(['paymentCounts']);

		if($eContract->asksPaymentCounts() === FALSE or $eContract['paymentCounts'] === NULL) {
			return [];
		}

		$byPayments = [];

		// Les nombres sont rangés à l'écriture (`Contract::paymentCounts.integers`) : le premier d'une carte
		// est son plus petit.
		foreach($eContract['paymentCounts'] as $paymentCount) {

			$planned = self::getPlanned($eContract, $amount, $served, $startAt, $paymentCount);
			$payments = count($planned);

			if(array_key_exists($payments, $byPayments)) {
				$byPayments[$payments]['counts'][] = $paymentCount;
				continue;
			}

			$amounts = array_filter($planned, fn(?float $due) => $due !== NULL);
			$min = ($amounts === []) ? NULL : min($amounts);
			$max = ($amounts === []) ? NULL : max($amounts);

			$byPayments[$payments] = [
				'payments' => $payments,
				'counts' => [$paymentCount],
				'min' => $min,
				'max' => $max,
				'about' => ($min !== $max and round($max - $min, 2) < 1.0)
			];

		}

		$byCount = [];

		foreach($byPayments as $planned) {
			$byCount[$planned['counts'][0]] = $planned;
		}

		return $byCount;

	}

	/**
	 * Le montant qu'une souscription signée aujourd'hui devrait, au centime comme `getAmountDue()` le
	 * pose à la signature : c'est lui que `getPlanned()` partage, et lui que le formulaire de
	 * l'adhérent annonce à côté de l'échéancier. Un prix au millième partagé tel quel décalerait d'un
	 * centime la première et la dernière échéance. `NULL` sans formule choisie.
	 */
	public static function getAmountPlanned(?float $amount): ?float {
		return ($amount === NULL) ? NULL : round($amount, 2);
	}

	/**
	 * Le prix d'une distribution tel que le mode de règlement le fait payer. Réglée date par date, à
	 * la distribution, par la cagnotte ou par l'échéancier, dont la cagnotte débite chaque vente, chaque
	 * date se paie au centime, celui de sa ligne de vente : le contrat est la somme de ces dates, et 47
	 * distributions à 3,335 € valent 47 × 3,34 € = 156,98 €. Réglé sur facture, le contrat se paie d'un
	 * bloc : le prix garde sa précision, et seul le total s'arrondit (`getAmountPlanned()`), à 156,75 €.
	 *
	 * Un panier reporté ne fait pas de ligne à lui : la date qui l'accueille le sert sur la ligne de la
	 * souscription, de quantité 2 (`SaleLib::aggregateCustomers()`). C'est pourquoi cette ligne porte
	 * le prix unitaire de `getUnitPricePaid()`, et non celui de la souscription.
	 *
	 * La saison, ses dates, les conditions du contrat et le changement de formule passent par ici
	 * plutôt que de composer `SubscriptionLib::getAmountDistribution()` eux-mêmes : deux compositions
	 * ne se répondent que jusqu'à ce que l'une change d'arrondi.
	 */
	public static function getAmountDistributionPaid(string $paymentMode, ?float $unitPrice, float $number): float {

		$amountDistribution = SubscriptionLib::getAmountDistribution($unitPrice, $number);

		return match($paymentMode) {
			Contract::SALE, Contract::WALLET, Contract::SCHEDULE => self::getAmountPlanned($amountDistribution),
			Contract::INVOICE => $amountDistribution
		};

	}

	/**
	 * Le prix unitaire que porte la ligne de vente d'une date : le prix payé d'une date
	 * (`getAmountDistributionPaid()`) divisé par la quantité de la souscription, à la précision du
	 * prix unitaire d'une ligne de vente (`selling\Item::unitPrice`).
	 *
	 * La ligne réunit sur une seule quantité le panier de la date et ceux qu'un report y amène (R-29),
	 * et `selling` arrondit son prix une seule fois, sur le produit (`\selling\Item::calcPrice()`).
	 * Au prix de la souscription, deux paniers à 3,335 € y vaudraient 6,67 €, quand la saison compte
	 * deux dates à 3,34 € : au prix payé d'une date, la ligne vaut 6,68 €, autant que ses dates.
	 *
	 * Le quotient s'arrondit au dix-millième, et la vente d'une date tombe alors juste au centime :
	 * l'arrondi écarte le prix unitaire d'au plus 0,00005 €, donc le prix d'une ligne de moins de
	 * 100 unités d'au plus 0,005 €, ce qui laisse `round()` sur le centime que comptent ses dates. À
	 * 2,80 kg × 1,33 €, la date se paie 3,72 € et la ligne porte 1,3286 € : 3,72 € la date, 7,44 € avec
	 * un report (arbitrage du 15/10, G11-03c). Réglée sur facture, la souscription garde son prix, que
	 * `getAmountDistributionPaid()` n'arrondit pas.
	 *
	 * Limite connue, admise par le même arbitrage : par la cagnotte, une commande par date garde le prix
	 * de ses cases (`SaleLib::aggregateCustomers()`), et une case reçue en report peut s'écarter d'un
	 * centime de ses dates sur la ligne qui l'additionne à celle de la date. Sous l'échéancier, chaque
	 * case a sa ligne, arrondie seule comme le montant qui la compte
	 * (`SubscriptionDistributionProductLib::getAmountByPaymentMode()`).
	 *
	 * Le calcul se fait en entiers, aux échelles des deux schémas, pour la raison de
	 * `SubscriptionLib::getAmountDistribution()`.
	 */
	public static function getUnitPricePaid(string $paymentMode, ?float $unitPrice, float $number): ?float {

		if($unitPrice === NULL) {
			return NULL;
		}

		return match($paymentMode) {
			Contract::SALE, Contract::WALLET, Contract::SCHEDULE => self::divideAmountPaid($unitPrice, $number),
			Contract::INVOICE => $unitPrice
		};

	}

	/**
	 * Le prix payé d'une date, au centime, divisé par la quantité : `$cents × $scaleUnitPrice ×
	 * $scaleNumber` sur `100 × $numberScaled` donne le quotient à l'échelle du prix unitaire, arrondi
	 * au plus proche.
	 */
	private static function divideAmountPaid(float $unitPrice, float $number): float {

		$scaleUnitPrice = 10 ** \selling\Item::model()->getPropertyDecimal('unitPrice');
		$scaleNumber = 10 ** Subscription::model()->getPropertyDecimal('number');

		$cents = (int)round(self::getAmountDistributionPaid(Contract::SALE, $unitPrice, $number) * 100);
		$numberScaled = (int)round($number * $scaleNumber);

		return round($cents * $scaleUnitPrice * $scaleNumber / (100 * $numberScaled)) / $scaleUnitPrice;

	}

	/**
	 * La pose, puis le montant de chaque échéance. ⚠️ Une boucle sur `self::create()` et non un
	 * `insert()` de collection : c'est dans le Lib que vivent les règles du module, pour un lot comme
	 * pour une ligne.
	 *
	 * Une échéance que la souscription porte déjà ne se repose pas : c'est celle qu'un changement de
	 * formule a gardée (`SubscriptionRequestLib::sign()`), à sa date. Elle garde aussi sa position, et
	 * une échéance nouvelle se reconnaît à sa date et prend la première position libre.
	 *
	 * Une souscription réglée par la cagnotte ou sur facture, selon son mode effectif, dérogation
	 * comprise, ne reçoit aucune échéance (`Contract::createsPayments()`).
	 */
	public static function createBySubscription(Subscription $eSubscription, Contract $eContract): void {

		$eSubscription->expects(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]);
		$eContract->expects(['startAt', 'paymentMode', 'paymentDates']);

		$paymentMode = SubscriptionLib::getPaymentMode($eSubscription)[0];

		if(Contract::createsPayments($paymentMode) === FALSE) {
			return;
		}

		// Les échéances se calent sur les dates servies, lues sur les lignes de la souscription : ses
		// dates s'écrivent toujours avant ses échéances. Le début se relit avec elles, pour que les
		// échéances reposent sur une seule écriture, celle que la base tient, quel que soit le chemin
		// qui les pose (création, signature, changement de formule, dates du contrat).
		$eSubscriptionServed = Subscription::model()
			->select(['id', 'startAt', 'paymentCount'])
			->whereId($eSubscription)
			->get();

		SubscriptionDistributionLib::fillServedBySubscriptions(new \Collection([$eSubscriptionServed]));

		$cSubscriptionPaymentKept = SubscriptionPayment::model()
			->select(['dueAt', 'position'])
			->whereSubscription($eSubscription)
			->getCollection();

		$datesKept = $cSubscriptionPaymentKept->getColumn('dueAt');
		$positionsKept = $cSubscriptionPaymentKept->getColumn('position');

		$dueDates = self::getDueDatesBySubscription($eContract, $eSubscriptionServed, $paymentMode, $datesKept);

		$position = 0;

		foreach(array_diff($dueDates, $datesKept) as $dueAt) {

			do {
				$position++;
			} while(in_array($position, $positionsKept, TRUE));

			self::create(new SubscriptionPayment([
				'subscription' => $eSubscription,
				'position' => $position,
				'dueAt' => $dueAt
			]));

		}

		self::recalculateBySubscriptions(new \Collection([$eSubscription]));

	}

	/**
	 * La pose refaite : à la signature, un brouillon a pu attendre assez longtemps pour que des
	 * dates soient passées, et ces dates ne doivent pas rester dues. Une échéance réglée reste à sa
	 * date, que la pose ne reprend pas (`createBySubscription()`), comme une échéance marquée que le
	 * changement de formule vient de lui passer (`moveMarkedBySubscription()`).
	 */
	public static function synchronizeBySubscription(Subscription $eSubscription, Contract $eContract): void {

		Subscription::model()->beginTransaction();

			self::deleteUnpaidBySubscription($eSubscription, keepMarked: TRUE);
			self::createBySubscription($eSubscription, $eContract);

		Subscription::model()->commit();

	}

	/**
	 * La pose refaite sur une souscription signée dont le calendrier change : celui du contrat
	 * (`synchronizeByContract()`) ou le sien par une dérogation du bureau (`SubscriptionLib::update()`).
	 * Seules les échéances à venir non
	 * réglées sont reprises : une échéance passée et non réglée reste à sa date (arbitrage du
	 * 19/10), l'adhérent ayant été appelé à la régler à cette date. Une échéance à venir que le
	 * producteur a marquée reste aussi, à sa date et à son montant (`isMarked()`), comme au changement
	 * du nombre d'échéances (`changeCount()`), et la pose se fait autour d'elle. Sous un mode qui ne
	 * pose aucune échéance, la cagnotte ou la facture, rien de la souscription ne reste à régler par
	 * échéance, et elle sort comme les autres.
	 */
	public static function synchronizeUpcomingBySubscription(Subscription $eSubscription, Contract $eContract): void {

		$eSubscription->expects(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]);

		$keepMarked = Contract::createsPayments(SubscriptionLib::getPaymentMode($eSubscription)[0]);

		Subscription::model()->beginTransaction();

			$cSubscriptionPayment = SubscriptionPayment::model()
				->select(['id', 'dueAt', 'postponedFrom', 'checkReceivedAt'])
				->whereSubscription($eSubscription)
				->wherePaidAt(NULL)
				->whereDueAt('>=', \Clock::date())
				->getCollection();

			foreach($cSubscriptionPayment as $eSubscriptionPayment) {

				if($keepMarked and self::isMarked($eSubscriptionPayment)) {
					continue;
				}

				self::delete($eSubscriptionPayment);

			}

			self::createBySubscription($eSubscription, $eContract);

		Subscription::model()->commit();

	}

	/**
	 * Ce que deviendrait l'échéancier d'une souscription signée à chaque nombre de règlements que le
	 * contrat propose (`changeCount()`), pour les cartes du panneau « Changer de règlement » :
	 * `current`, le nombre d'échéances qui demandent un montant aujourd'hui (`findDue()`), et
	 * `cSubscriptionPayment`, ces échéances ; `amount`, ce que la souscription doit, `paid`, ce qu'elle
	 * a réglé, `remaining`, l'écart ; et par nombre proposé, `kept`, les échéances gardées, `keptPaid`,
	 * vrai quand elles sont toutes réglées, `payments`, les échéances nouvelles qui demandent un montant,
	 * `min` et `max`, la plus petite et la plus grande, `about`, vrai quand elles ne diffèrent que de
	 * centimes (comme `getPlannedByCount()`), et `cSubscriptionPayment`, l'échéancier d'après, vide
	 * quand le nombre ne laisse aucune échéance au reste dû. Vide quand la souscription ne change pas de
	 * nombre (`Subscription::acceptUpdatePaymentCount()`), et pour celle qu'un changement de formule a
	 * remplacée, qui ne règle plus que ce qu'elle a réglé (`getForAmounts()`).
	 *
	 * @return array{current: int, cSubscriptionPayment: \Collection, amount: float, paid: float, remaining: float, counts: array<int, array{kept: int, keptPaid: bool, payments: int, min: ?float, max: ?float, about: bool, cSubscriptionPayment: \Collection}>}|array{}
	 */
	public static function getCountChanges(Subscription $eSubscription): array {

		if(
			$eSubscription->acceptUpdatePaymentCount() === FALSE or
			Subscription::model()->whereId($eSubscription)->where(SubscriptionRequestLib::getReplacedSql())->exists()
		) {
			return [];
		}

		[$cSubscriptionPayment, $amountDue, $dates] = self::getForCount($eSubscription);

		$cSubscriptionPaymentKept = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isAmountFixed($eSubscriptionPayment));
		$cSubscriptionPaymentPaid = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] !== NULL);

		$counts = [];

		foreach($eSubscription['contract']['paymentCounts'] as $paymentCount) {

			$cSubscriptionPaymentNew = self::findDue(self::getCountPlanned($eSubscription, $cSubscriptionPaymentKept, $dates, $amountDue, $paymentCount));

			$cSubscriptionPaymentCounted = new \Collection();

			if($cSubscriptionPaymentNew->notEmpty()) {

				foreach([...$cSubscriptionPaymentKept->getArrayCopy(), ...$cSubscriptionPaymentNew->getArrayCopy()] as $eSubscriptionPaymentCounted) {
					$eSubscriptionPaymentCounted['amountBefore'] = $eSubscriptionPaymentCounted['amount'];
					$cSubscriptionPaymentCounted[] = $eSubscriptionPaymentCounted;
				}

				$cSubscriptionPaymentCounted->sort(['dueAt' => SORT_ASC]);

			}

			$amounts = $cSubscriptionPaymentNew->getColumn('amount');
			$min = ($amounts === []) ? NULL : min($amounts);
			$max = ($amounts === []) ? NULL : max($amounts);

			$counts[$paymentCount] = [
				'kept' => $cSubscriptionPaymentKept->count(),
				'keptPaid' => ($cSubscriptionPaymentPaid->count() === $cSubscriptionPaymentKept->count()),
				'payments' => $cSubscriptionPaymentNew->count(),
				'min' => $min,
				'max' => $max,
				'about' => ($min !== $max and round($max - $min, 2) < 1.0),
				'cSubscriptionPayment' => $cSubscriptionPaymentCounted
			];

		}

		$cSubscriptionPaymentCurrent = self::findDue($cSubscriptionPayment);

		foreach($cSubscriptionPaymentCurrent as $eSubscriptionPaymentCurrent) {
			$eSubscriptionPaymentCurrent['amountBefore'] = $eSubscriptionPaymentCurrent['amount'];
		}

		$amountPaid = $cSubscriptionPaymentPaid->sum('amount');

		return [
			'current' => $cSubscriptionPaymentCurrent->count(),
			'cSubscriptionPayment' => $cSubscriptionPaymentCurrent,
			'amount' => $amountDue,
			'paid' => $amountPaid,
			'remaining' => max(0.0, round(SubscriptionLib::getAmountSum($amountDue, -$amountPaid), 2)),
			'counts' => $counts
		];

	}

	/**
	 * Le producteur change le nombre d'échéances d'une souscription signée (`Subscription::paymentCount`),
	 * dans la transaction de `SubscriptionLib::update()`, avant que le nombre ne s'écrive. Les échéances
	 * réglées et passées restent telles quelles (`isAmountFixed()`) et comptent dans le nombre ; les
	 * autres sortent, et ce qui reste dû se partage à l'euro sur les premières dates à venir du contrat
	 * (`getCountPlanned()`), dont le partage tient ensuite aux recalculs (`getPlanKeys()`). Aucun
	 * e-mail : l'adhérent lit son échéancier dans son espace.
	 *
	 * Rend faux, sans rien écrire, quand le nombre ne laisserait aucune échéance au reste dû, jugé sur
	 * les échéances relues sous verrou : une note validée depuis l'affichage compte.
	 */
	public static function changeCount(Subscription $eSubscription): bool {

		$eSubscription->expects(['id', 'paymentCount', 'startAt', 'contract' => ['startAt', 'paymentMode', 'paymentDates', 'paymentMin']]);

		SubscriptionPayment::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->option('for-update')
			->getCollection();

		[$cSubscriptionPayment, $amountDue, $dates] = self::getForCount($eSubscription);

		if($cSubscriptionPayment->count() === $eSubscription['paymentCount']) {
			return TRUE;
		}

		$cSubscriptionPaymentKept = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isAmountFixed($eSubscriptionPayment));
		$cSubscriptionPaymentNew = self::getCountPlanned($eSubscription, $cSubscriptionPaymentKept, $dates, $amountDue, $eSubscription['paymentCount']);

		// Le même jugement que la carte (`getCountChanges()`) : des échéances nouvelles toutes à 0 € ne
		// portent rien du reste dû.
		if(self::findDue($cSubscriptionPaymentNew)->empty()) {
			return FALSE;
		}

		$positionsKept = $cSubscriptionPaymentKept->getColumn('position');

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if($cSubscriptionPaymentKept->offsetExists($eSubscriptionPayment['id']) === FALSE) {
				self::delete($eSubscriptionPayment);
			}

		}

		$position = 0;

		foreach($cSubscriptionPaymentNew as $eSubscriptionPaymentNew) {

			do {
				$position++;
			} while(in_array($position, $positionsKept, TRUE));

			$eSubscriptionPaymentNew['position'] = $position;

			self::create($eSubscriptionPaymentNew);

		}

		self::recalculateBySubscriptions(new \Collection([$eSubscription]));

		return TRUE;

	}

	/**
	 * Ce que le changement du nombre d'échéances lit : les échéances de la souscription, rangées par
	 * date, ce qu'elle doit, report d'un changement de formule compris (`getAmountDue()`), et les dates
	 * à venir du contrat qui ne portent pas déjà une échéance gardée, celles que la pose prendrait
	 * (`getDueDates()`).
	 *
	 * @return array{\Collection, float, string[]}
	 */
	private static function getForCount(Subscription $eSubscription): array {

		$eContract = $eSubscription['contract'];

		[$cSubscriptionRead, $cSubscriptionPaymentRead, $carried] = self::getForAmounts(new \Collection([$eSubscription['id'] => $eSubscription]));

		$cSubscriptionPayment = $cSubscriptionPaymentRead->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['subscription']->is($eSubscription));

		$eSubscriptionServed = new Subscription(['id' => $eSubscription['id'], 'startAt' => $eSubscription['startAt']]);
		SubscriptionDistributionLib::fillServedBySubscriptions(new \Collection([$eSubscriptionServed]));

		$dueDates = self::getDueDates($eContract, Contract::SCHEDULE, $eSubscriptionServed['served'], self::isDueFromServed($eContract, $eSubscription['startAt']), \Clock::date());

		$datesKept = $cSubscriptionPayment
			->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isAmountFixed($eSubscriptionPayment))
			->getColumn('dueAt');

		return [
			$cSubscriptionPayment,
			self::getAmountDue($cSubscriptionRead[$eSubscription['id']], $carried[$eSubscription['id']]),
			array_values(array_diff($dueDates, $datesKept))
		];

	}

	/**
	 * Les échéances nouvelles d'un échéancier en `$paymentCount` fois, sans rien écrire : autant qu'il
	 * en manque aux gardées, sur les premières `$dates`, et ce qui reste dû après les gardées partagé
	 * entre elles à l'euro, au minimum du contrat (`splitByEuro()`). 600 € dont deux échéances réglées
	 * à 50 € font, en 6 fois, quatre échéances de 125 €. Vide quand le nombre ne dépasse pas celui des
	 * gardées : aucune échéance ne porterait le reste dû.
	 *
	 * `amountCalled` vaut le montant posé : c'est lui que `getPlanKeys()` reconnaît ensuite.
	 */
	private static function getCountPlanned(Subscription $eSubscription, \Collection $cSubscriptionPaymentKept, array $dates, float $amountDue, int $paymentCount): \Collection {

		$datesNew = array_slice($dates, 0, max(0, $paymentCount - $cSubscriptionPaymentKept->count()));

		if($datesNew === []) {
			return new \Collection();
		}

		$amountRemaining = max(0.0, round(SubscriptionLib::getAmountSum($amountDue, -$cSubscriptionPaymentKept->sum('amount')), 2));

		$cSubscriptionPayment = new \Collection();

		foreach(self::splitByEuro($amountRemaining, $datesNew, $eSubscription['contract']->getPaymentMin()) as $dueAt => $amount) {

			$cSubscriptionPayment[] = new SubscriptionPayment([
				'subscription' => $eSubscription,
				'dueAt' => $dueAt,
				'amount' => $amount,
				'amountCalled' => $amount,
				'paidAt' => NULL
			]);

		}

		return $cSubscriptionPayment;

	}

	/**
	 * Le producteur a changé ce qui fait le calendrier des échéances (`ContractLib::update()`) : chaque
	 * souscription qui en dépend encore, et dont le calendrier change (`getSchedule()`), est reposée.
	 * Le calendrier se juge souscription par souscription, sur son mode effectif : une dérogation
	 * garde le sien quand le mode du contrat change. Une souscription dont le calendrier ne change pas
	 * garde ses échéances, et celle qui est reposée garde ses échéances passées
	 * (`synchronizeUpcomingBySubscription()`).
	 *
	 * Une souscription résiliée garde ce que sa résiliation lui a laissé, sa borne ayant déjà décidé de
	 * ce qu'elle règle.
	 *
	 * `$eContractBefore` porte, lus en base avant l'écriture, `paymentDates`, `paymentMode` et
	 * `invoicing`.
	 */
	public static function synchronizeByContract(Contract $eContract, Contract $eContractBefore): void {

		$eContract->expects(['id']);
		$eContractBefore->expects(['paymentDates', 'paymentMode', 'invoicing']);

		// Relu et non attendu : la pose lit les dates d'échéance, qu'un changement de mode seul ne
		// poste pas.
		$eContract = ContractLib::getById($eContract['id'], ['id', 'startAt', 'paymentDates', 'paymentMode', 'invoicing']);

		// Les deux souscriptions d'un changement de formule gardent leurs échéances : la signature a
		// reporté sur la nouvelle ce que l'ancienne devait encore (`getForAmounts()`), et les reposer
		// sur le calendrier du contrat effacerait ce que la signature a convenu avec le producteur.
		$cSubscription = Subscription::model()
			->select(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])
			->whereContract($eContract)
			->whereStatus('!=', Subscription::CANCELED)
			->where('NOT '.SubscriptionRequestLib::getReplacedSql())
			->where('NOT '.SubscriptionRequestLib::getReplacingSql())
			->getCollection();

		Subscription::model()->beginTransaction();

			foreach($cSubscription as $eSubscription) {

				$eSubscriptionBefore = new Subscription([
					'paymentMode' => $eSubscription['paymentMode'],
					'invoicing' => $eSubscription['invoicing'],
					'contract' => $eContractBefore
				]);

				$scheduleBefore = self::getSchedule($eContractBefore, SubscriptionLib::getPaymentMode($eSubscriptionBefore)[0]);
				$schedule = self::getSchedule($eContract, SubscriptionLib::getPaymentMode($eSubscription)[0]);

				if($schedule !== $scheduleBefore) {
					self::synchronizeUpcomingBySubscription($eSubscription, $eContract);
				}

			}

		Subscription::model()->commit();

	}

	/**
	 * Lues puis supprimées une par une par leur Lib, comme les dates de la souscription
	 * (`SubscriptionDistributionLib::deleteBySubscription()`).
	 */
	public static function deleteBySubscription(Subscription $eSubscription): void {

		$eSubscription->expects(['id']);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			self::delete($eSubscriptionPayment);
		}

	}

	/**
	 * Les échéances qui restent à régler, lues puis supprimées une par une comme toutes
	 * (`deleteBySubscription()`). Un changement de formule signé les retire de l'ancienne
	 * souscription, qui ne garde que ce qu'elle a réglé (`getForAmounts()`), après avoir passé les
	 * marquées à la nouvelle (`moveMarkedBySubscription()`), et la résiliation à vide de toute
	 * souscription. `$keepMarked` garde celles que le producteur a marquées (`isMarked()`), pour la
	 * pose refaite de la nouvelle souscription qui vient de les recevoir (`synchronizeBySubscription()`).
	 */
	public static function deleteUnpaidBySubscription(Subscription $eSubscription, bool $keepMarked = FALSE): void {

		$eSubscription->expects(['id']);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'dueAt', 'postponedFrom', 'checkReceivedAt'])
			->whereSubscription($eSubscription)
			->wherePaidAt(NULL)
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if($keepMarked and self::isMarked($eSubscriptionPayment)) {
				continue;
			}

			self::delete($eSubscriptionPayment);

		}

	}

	/**
	 * Au changement de formule signé (`SubscriptionRequestLib::sign()`), les échéances non réglées que
	 * le producteur a marquées passent de l'ancienne souscription à la nouvelle, à leur date, à leur
	 * montant et avec leur marque : le chèque reçu reste dans les mains du producteur pour la même
	 * saison, et la pose de la nouvelle se fait autour d'elles (`createBySubscription()`). Chacune
	 * prend une position libre de la nouvelle. Une nouvelle souscription réglée par la cagnotte ou sur
	 * facture ne porte aucune échéance (`Contract::createsPayments()`) : les marquées sortent alors
	 * avec les autres.
	 */
	public static function moveMarkedBySubscription(Subscription $eSubscriptionFrom, Subscription $eSubscriptionNew): void {

		$eSubscriptionNew->expects(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'dueAt', 'postponedFrom', 'checkReceivedAt'])
			->whereSubscription($eSubscriptionFrom)
			->wherePaidAt(NULL)
			->getCollection()
			->find(fn(SubscriptionPayment $eSubscriptionPayment) => self::isMarked($eSubscriptionPayment));

		$move = Contract::createsPayments(SubscriptionLib::getPaymentMode($eSubscriptionNew)[0]);

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if($move === FALSE) {
				self::delete($eSubscriptionPayment);
				continue;
			}

			$eSubscriptionPayment['subscription'] = $eSubscriptionNew;
			$eSubscriptionPayment['position'] = self::getPositionNext($eSubscriptionNew);

			SubscriptionPayment::model()
				->select(['subscription', 'position'])
				->update($eSubscriptionPayment);

		}

	}

	/**
	 * La résiliation (RB3) : les échéances après la borne sortent, sauf celles qui sont déjà réglées.
	 * Quand aucune échéance ne reste pour porter le montant des distributions prises (`getAmountDue()`,
	 * sur le montant recalculé après la borne), il se règle au jour même. Un montant nul n'en pose
	 * aucune, ni une souscription d'un mode sans échéance (`Contract::createsPayments()`). Quand il ne
	 * reste que des échéances réglées ou passées, le recalcul pose celle du reste dû
	 * (`createRemaining()`).
	 *
	 * ⚠️ Les distributions après la borne doivent être sorties avant l'appel
	 * (`SubscriptionDistributionLib::deleteAfterBySubscription()`) : le montant recalculé ne compte
	 * que celles qui restent.
	 */
	public static function deleteAfterBySubscription(Subscription $eSubscription, string $untilAt): void {

		$eSubscription->expects(['id']);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDueAt('>', $untilAt)
			->wherePaidAt(NULL)
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			self::delete($eSubscriptionPayment);
		}

		[$cSubscriptionRead, $cSubscriptionPaymentRead, $carried] = self::getForAmounts(new \Collection([$eSubscription['id'] => $eSubscription]));

		$cSubscriptionPayment = $cSubscriptionPaymentRead->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['subscription']->is($eSubscription));

		if(
			Contract::createsPayments(SubscriptionLib::getPaymentMode($cSubscriptionRead[$eSubscription['id']])[0]) and
			$cSubscriptionPayment->empty() and
			self::getAmountDue($cSubscriptionRead[$eSubscription['id']], $carried[$eSubscription['id']]) > 0
		) {

			self::create(new SubscriptionPayment([
				'subscription' => $eSubscription,
				'position' => self::getPositionNext($eSubscription),
				'dueAt' => \Clock::date()
			]));

		}

		self::recalculateBySubscriptions(new \Collection([$eSubscription]));

	}

	/**
	 * La position qui suit toutes celles de la souscription, que l'unique `(subscription, position)`
	 * interdit de reprendre.
	 */
	private static function getPositionNext(Subscription $eSubscription): int {

		$positions = SubscriptionPayment::model()
			->whereSubscription($eSubscription)
			->getColumn('position');

		return max([0, ...$positions]) + 1;

	}

	/**
	 * Le montant écrit sur chaque échéance de ces souscriptions, repartagé depuis le montant de la
	 * souscription (`fillAmounts()`). Seules les lignes qui changent s'écrivent.
	 *
	 * Le montant d'une souscription bouge sans qu'elle s'écrive : absences, formule, quantités
	 * commandées, dates du contrat, distributions annulées, résiliation. Chacun de ces gestes appelle
	 * cette méthode après son écriture et dans sa transaction, sans quoi l'échéance garderait le
	 * montant d'avant, que la fiche lirait sans rien lever.
	 *
	 * Les souscriptions qu'un changement de formule signé relie se recalculent ensemble
	 * (`getForAmounts()`) : un geste sur l'une change ce que l'autre doit.
	 */
	public static function recalculateBySubscriptions(\Collection $cSubscription): void {

		if($cSubscription->empty()) {
			return;
		}

		[$cSubscription, $cSubscriptionPayment, $carried] = self::getForAmounts($cSubscription);

		self::createRemaining($cSubscription, $cSubscriptionPayment, $carried);

		foreach(self::getChanged($cSubscription, $cSubscriptionPayment, $carried) as $eSubscriptionPayment) {
			self::update($eSubscriptionPayment, ['amount', 'amountCalled']);
		}

	}

	/**
	 * Une échéance non réglée pour le reste dû d'une souscription qui n'a plus d'échéance à venir non
	 * réglée : le partage ne porte jamais une échéance réglée au-delà de ce qui a été versé, ni une
	 * échéance passée au-delà du montant auquel elle a été appelée (`isAmountFixed()`), donc un
	 * montant qui monte au-dessus d'eux, ou une résiliation qui ne laisse que celles-là, n'aurait
	 * plus rien pour le porter. Elle se règle au jour même, comme celle de la résiliation
	 * (`deleteAfterBySubscription()`), et s'ajoute à `$cSubscriptionPayment` pour que le partage qui
	 * suit lui écrive son montant.
	 *
	 * Ce qui reste se compte sur les montants d'appel des échéances passées et non sur leur montant
	 * écrit : celles qu'une baisse du dû a ramenées remontent d'abord à leur montant d'appel
	 * (`fillAmounts()`), et compter le montant ramené poserait une échéance pour ce qu'elles portent
	 * déjà.
	 *
	 * Une souscription sans aucune échéance n'est pas de son ressort : elle n'en a jamais reçu
	 * (cagnotte, brouillon, montant nul à la pose), ou la résiliation lui en pose une. Celle qu'un
	 * changement de formule remplace ne doit plus que ce qu'elle a réglé (`getForAmounts()`), et
	 * n'en reçoit donc aucune.
	 */
	private static function createRemaining(\Collection $cSubscription, \Collection $cSubscriptionPayment, array $carried): void {

		foreach($cSubscription as $eSubscription) {

			if(Contract::createsPayments(SubscriptionLib::getPaymentMode($eSubscription)[0]) === FALSE) {
				continue;
			}

			$cSubscriptionPaymentOwn = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['subscription']->is($eSubscription));

			if(
				$cSubscriptionPaymentOwn->empty() or
				$cSubscriptionPaymentOwn->contains(fn(SubscriptionPayment $eSubscriptionPayment) => self::isAmountFixed($eSubscriptionPayment) === FALSE)
			) {
				continue;
			}

			$amountFixed = $cSubscriptionPaymentOwn->sum(fn(SubscriptionPayment $eSubscriptionPayment) => ($eSubscriptionPayment['paidAt'] !== NULL) ? $eSubscriptionPayment['amount'] : $eSubscriptionPayment['amountCalled']);

			$amountRemaining = round(SubscriptionLib::getAmountSum(self::getAmountDue($eSubscription, $carried[$eSubscription['id']]), -$amountFixed), 2);

			if($amountRemaining <= 0) {
				continue;
			}

			$eSubscriptionPayment = new SubscriptionPayment([
				'subscription' => $eSubscription,
				'position' => self::getPositionNext($eSubscription),
				'dueAt' => \Clock::date(),
				'amount' => NULL,
				'paidAt' => NULL
			]);

			self::create($eSubscriptionPayment);

			$cSubscriptionPayment[$eSubscriptionPayment['id']] = $eSubscriptionPayment;

		}

	}

	/**
	 * Les échéances de ces souscriptions dont le montant écrit ou le montant d'appel n'est plus celui
	 * du partage, sans rien écrire : `amount` porte le montant repartagé, `amountWritten` celui de la
	 * base, égal à `amount` quand seul le montant d'appel change. C'est ce que
	 * `recalculateBySubscriptions()` écrit, et ce qu'une reprise imprime avant de l'écrire, à une
	 * différence près : sans écriture, l'échéance du reste dû (`createRemaining()`) n'est pas posée,
	 * et une souscription dont toutes les échéances sont réglées n'y paraît pas.
	 */
	public static function getChangedBySubscriptions(\Collection $cSubscription): \Collection {

		if($cSubscription->empty()) {
			return new \Collection();
		}

		return self::getChanged(...self::getForAmounts($cSubscription));

	}

	private static function getChanged(\Collection $cSubscription, \Collection $cSubscriptionPayment, array $carried): \Collection {

		$cSubscriptionPaymentChanged = new \Collection();

		foreach($cSubscription as $eSubscription) {

			// `find()` clone chaque élément : le partage se pose sur les copies, et les montants écrits
			// restent sur les originaux pour la comparaison.
			$cSubscriptionPaymentShared = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['subscription']->is($eSubscription));

			self::fillAmounts($eSubscription, $cSubscriptionPaymentShared, $carried[$eSubscription['id']]);

			foreach($cSubscriptionPaymentShared as $id => $eSubscriptionPaymentShared) {

				if(
					$cSubscriptionPayment[$id]['amount'] !== $eSubscriptionPaymentShared['amount'] or
					$cSubscriptionPayment[$id]['amountCalled'] !== $eSubscriptionPaymentShared['amountCalled']
				) {
					$eSubscriptionPaymentShared['amountWritten'] = $cSubscriptionPayment[$id]['amount'];
					$cSubscriptionPaymentChanged[$id] = $eSubscriptionPaymentShared;
				}

			}

		}

		return $cSubscriptionPaymentChanged;

	}

	/**
	 * Ce que le partage lit, pour ces souscriptions et celles qu'un changement de formule signé leur
	 * relie, de proche en proche (`SubscriptionRequestLib::getSignedBySubscriptions()`) : les
	 * souscriptions et leur montant, leurs échéances, et pour chacune ce qu'un changement lui
	 * reporte.
	 *
	 * Un changement signé clôt l'ancienne souscription et reporte son montant sur la nouvelle
	 * (arbitrage du 11/10, H4) : l'ancienne perd ses échéances à la signature, et la nouvelle
	 * règle les paniers d'avant le changement avec les siens. L'ancienne garde ses échéances réglées
	 * (`deleteUnpaidBySubscription()`), et ne reporte que ce qu'elles ne couvrent pas. Les changements se suivent dans l'ordre
	 * où ils ont été demandés, une nouvelle souscription pouvant être à son tour remplacée.
	 *
	 * @return array{\Collection, \Collection, array<int, float>} les souscriptions, leurs échéances, et
	 * par souscription le montant reporté
	 */
	private static function getForAmounts(\Collection $cSubscription): array {

		$cSubscriptionRequest = SubscriptionRequestLib::getSignedBySubscriptions($cSubscription);

		$ids = $cSubscription->getIds();

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {
			$ids[] = $eSubscriptionRequest['subscription']['id'];
			$ids[] = $eSubscriptionRequest['subscriptionNew']['id'];
		}

		$cSubscription = Subscription::model()
			->select([
				'id', 'unitPrice', 'number', 'paymentMode', 'invoicing',
				'contract' => ['profile', 'absence', 'paymentDates', 'paymentMode', 'invoicing', 'paymentMin']
			])
			->whereId('IN', array_unique($ids))
			->getCollection(NULL, NULL, 'id');

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'subscription', 'position', 'dueAt', 'postponedFrom', 'amount', 'amountCalled', 'paidAt', 'checkReceivedAt'])
			->whereSubscription('IN', $cSubscription)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$carriedIn = [];
		$carriedOut = [];
		$paid = [];

		foreach($cSubscription as $id => $eSubscription) {
			$carriedIn[$id] = 0.0;
			$carriedOut[$id] = 0.0;
			$paid[$id] = 0.0;
		}

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			if($eSubscriptionPayment['paidAt'] !== NULL) {
				$id = $eSubscriptionPayment['subscription']['id'];
				$paid[$id] = SubscriptionLib::getAmountSum($paid[$id], $eSubscriptionPayment['amount']);
			}

		}

		foreach($cSubscriptionRequest as $eSubscriptionRequest) {

			$idFrom = $eSubscriptionRequest['subscription']['id'];
			$idNew = $eSubscriptionRequest['subscriptionNew']['id'];

			$carriedOut[$idFrom] = round(SubscriptionLib::getAmountSum($cSubscription[$idFrom]['amount'], $carriedIn[$idFrom], -$paid[$idFrom]), 2);
			$carriedIn[$idNew] += $carriedOut[$idFrom];

		}

		$carried = [];

		foreach($cSubscription as $id => $eSubscription) {
			$carried[$id] = round(SubscriptionLib::getAmountSum($carriedIn[$id], -$carriedOut[$id]), 2);
		}

		return [$cSubscription, $cSubscriptionPayment, $carried];

	}

	/**
	 * Les souscriptions engagées sur ces distributions : une distribution annulée, ou qu'un producteur
	 * cesse de tenir, sort du contrat, et le montant de chacune bouge. Celles dont un panier y est
	 * reporté aussi : l'annulation le fait suivre à la distribution suivante de son contrat, ou le
	 * déduit quand il n'y en a plus (`SubscriptionDistributionLib::postponeHosted()`).
	 */
	public static function recalculateByDistributions(\Collection $cDistribution): void {

		if($cDistribution->empty()) {
			return;
		}

		self::recalculateBySubscriptions(
			SubscriptionDistribution::model()
				->or(
					fn() => $this->whereDistribution('IN', $cDistribution),
					fn() => $this->wherePostponedTo('IN', $cDistribution)
				)
				->getColumn('subscription')
		);

	}

	/**
	 * Toutes les souscriptions d'un contrat dont un réglage du montant change : régime d'absence,
	 * période, mode de règlement.
	 */
	public static function recalculateByContract(Contract $eContract): void {

		$eContract->expects(['id']);

		self::recalculateBySubscriptions(
			Subscription::model()
				->select(['id'])
				->whereContract($eContract)
				->getCollection()
		);

	}

	/**
	 * Le partage du montant d'une souscription entre ses échéances, posé sur `amount` sans rien écrire
	 * (`recalculateBySubscriptions()` l'écrit), et sur `amountCalled` pour les échéances à venir.
	 *
	 * Chaque échéance pèse autant. Les centimes que le partage laisse vont sur la dernière échéance,
	 * pour que la somme vaille exactement le montant. Sous l'échéancier, les échéances à venir prennent
	 * leur montant du plan de l'échéancier entier, au minimum par échéance du contrat (`splitByPlan()`,
	 * `Contract::getPaymentMin()`), lu sur le contrat comme l'échéancier annoncé (`getPlanned()`) le
	 * lit : un minimum passé par l'appelant pourrait manquer à l'un des deux, et l'écrit ne serait plus
	 * l'annoncé.
	 *
	 * Ce qu'un changement de formule reporte d'une souscription remplacée (`$amountCarried`,
	 * `getForAmounts()`) entre dans le montant dû et se partage aux mêmes poids : il règle des paniers
	 * déjà servis, qu'aucune période de la nouvelle ne compte, et rien ne désigne l'une de ses
	 * échéances plutôt qu'une autre pour le porter.
	 *
	 * Une échéance réglée garde son montant, que l'adhérent a versé, et une échéance passée celui
	 * auquel il a été appelé (`amountCalled`, `isAmountFixed()`), tant que le dû le couvre ; au-delà,
	 * les échéances passées y sont ramenées en partant de la plus récente. La baisse se recalcule à
	 * chaque partage depuis le montant d'appel, jamais depuis le montant déjà ramené : c'est ce qui la
	 * défait quand le dû remonte, le montant ramené ne disant plus jusqu'où remonter. Le reste dû se
	 * partage sur les échéances à venir. Quand il n'en reste aucune, le recalcul a déjà posé une échéance
	 * pour ce qui reste dû (`createRemaining()`), et il ne reste rien à partager.
	 *
	 * La collection est celle de `getBySubscription()` ou de `getForAmounts()`, rangée par date puis
	 * par identifiant : à date égale, c'est l'identifiant qui dit laquelle est ramenée d'abord.
	 */
	public static function fillAmounts(Subscription $eSubscription, \Collection $cSubscriptionPayment, float $amountCarried = 0.0): void {

		$eSubscription->expects(['amount', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing', 'paymentMin']]);

		if($cSubscriptionPayment->empty()) {
			return;
		}

		$cSubscriptionPayment->expects(['amountCalled']);

		$shares = array_fill_keys($cSubscriptionPayment->getIds(), 1);

		$cSubscriptionPaymentPaid = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] !== NULL);
		$cSubscriptionPaymentPast = $cSubscriptionPayment->find(fn(SubscriptionPayment $eSubscriptionPayment) => $eSubscriptionPayment['paidAt'] === NULL and self::isAmountFixed($eSubscriptionPayment));

		// Une échéance ne porte jamais un remboursement : quand l'adhérent a versé plus que ce qu'il doit
		// (prix baissé ou paniers retirés après un règlement), les échéances non réglées tombent à zéro
		// et le trop-versé reste l'écart entre le réglé et le dû de la souscription.
		$amountDue = max(0.0, round(SubscriptionLib::getAmountSum(self::getAmountDue($eSubscription, $amountCarried), -$cSubscriptionPaymentPaid->sum('amount')), 2));

		// Les échéances passées gardent leur montant d'appel tant que le dû les couvre. Au-delà, elles sont ramenées
		// au dû en partant de la plus récente (arbitrage du 19/10) : l'adhérent n'est jamais appelé à
		// plus que ce qu'il doit, et les plus anciennes, auxquelles il a été appelé d'abord, bougent en dernier.
		$amountExceeding = round(SubscriptionLib::getAmountSum($cSubscriptionPaymentPast->sum('amountCalled'), -$amountDue), 2);

		foreach($cSubscriptionPaymentPast->getIds() as $id) {
			$cSubscriptionPayment[$id]['amount'] = $cSubscriptionPayment[$id]['amountCalled'];
		}

		foreach(array_reverse($cSubscriptionPaymentPast->getIds()) as $id) {

			if($amountExceeding <= 0.0) {
				break;
			}

			$amountCut = min($cSubscriptionPayment[$id]['amount'], $amountExceeding);

			$cSubscriptionPayment[$id]['amount'] = round(SubscriptionLib::getAmountSum($cSubscriptionPayment[$id]['amount'], -$amountCut), 2);
			$amountExceeding = round(SubscriptionLib::getAmountSum($amountExceeding, -$amountCut), 2);

		}

		$sharesUpcoming = array_diff_key($shares, array_flip([...$cSubscriptionPaymentPaid->getIds(), ...$cSubscriptionPaymentPast->getIds()]));

		if($sharesUpcoming === []) {
			return;
		}

		$amountPast = SubscriptionLib::getAmountSum(...array_map(fn(int $id) => $cSubscriptionPayment[$id]['amount'], $cSubscriptionPaymentPast->getIds()));
		$amountUpcoming = round(SubscriptionLib::getAmountSum($amountDue, -$amountPast), 2);

		if(Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0])) {

			$keys = array_keys($shares);
			$minimum = $eSubscription['contract']->getPaymentMin();

			$keysPlan = self::getPlanKeys($cSubscriptionPayment, $keys, array_keys($sharesUpcoming), $minimum);
			$amountBefore = SubscriptionLib::getAmountSum(...array_map(fn(int $id) => $cSubscriptionPayment[$id]['amount'], array_diff($keys, $keysPlan)));

			$amountsUpcoming = self::splitByPlan(round(SubscriptionLib::getAmountSum(self::getAmountDue($eSubscription, $amountCarried), -$amountBefore), 2), $amountUpcoming, $keysPlan, array_keys($sharesUpcoming), $minimum);

		} else {
			$amountsUpcoming = self::splitByShares($amountUpcoming, $sharesUpcoming);
		}

		foreach($amountsUpcoming as $id => $amount) {
			$cSubscriptionPayment[$id]['amount'] = $amount;
			$cSubscriptionPayment[$id]['amountCalled'] = $amount;
		}

	}

	/**
	 * Le partage ne repose pas le montant d'une échéance réglée, que l'adhérent a versé, ni celui d'une
	 * échéance passée, à laquelle il a été appelé à sa date pour ce montant (arbitrage du
	 * 19/10) : ce qui change ensuite se reporte sur les échéances à venir. Seul un dû qui tombe sous les
	 * échéances passées non réglées les touche encore, pour les y ramener, puis pour les rendre à leur
	 * montant d'appel quand il remonte (`fillAmounts()`). Une échéance du jour est encore à venir,
	 * comme pour la repose (`synchronizeUpcomingBySubscription()`).
	 */
	private static function isAmountFixed(SubscriptionPayment $eSubscriptionPayment): bool {

		$today = \Clock::date();

		return (
			$eSubscriptionPayment['paidAt'] !== NULL or
			$eSubscriptionPayment['dueAt'] < $today or
			self::isMarked($eSubscriptionPayment)
		);

	}

	/**
	 * Une échéance qu'un geste du producteur tient à son montant, réglée ou non : un chèque reçu est
	 * écrit pour le montant de son échéance, qui le garde jusqu'au dépôt, et une échéance reportée
	 * depuis une date passée a été appelée à cette date pour le montant d'alors (`postpone()`). Une
	 * repose du calendrier la garde comme le partage (`synchronizeUpcomingBySubscription()`,
	 * `deleteUnpaidBySubscription()`).
	 */
	private static function isMarked(SubscriptionPayment $eSubscriptionPayment): bool {

		return (
			$eSubscriptionPayment['checkReceivedAt'] !== NULL or
			($eSubscriptionPayment['postponedFrom'] !== NULL and $eSubscriptionPayment['postponedFrom'] < \Clock::date())
		);

	}

	/**
	 * Ce que chaque échéance annonçait avant qu'une date annulée ne fasse baisser le montant de la
	 * souscription (G10-12), posé sur `amountBefore` sans rien écrire : le même partage que
	 * `fillAmounts()`, sur le montant d'avant (`SubscriptionDistributionLib::fillWithdrawn()`). Rejoué
	 * et non gardé en base : le partage ne dépend que du montant et des dates, donc l'ancien montant
	 * d'une échéance se retrouve sans avoir été écrit.
	 *
	 * Une souscription née d'un changement de formule règle aussi le reste dû de l'ancienne : ce que
	 * les dates perdues de l'ancienne ont retiré de ce report lui est rendu
	 * (`SubscriptionDistributionLib::fillWithdrawnReplaced()`), le montant de la souscription ne
	 * bougeant pas.
	 *
	 * La collection est celle de `getBySubscription()`, entière : une échéance ramenée à zéro garde sa
	 * part du partage. Sans retrait, chaque échéance annonçait ce qu'elle annonce.
	 */
	public static function fillAmountsBefore(Subscription $eSubscription, \Collection $cSubscriptionPayment): void {

		$eSubscription->expects(['id', 'amountShown', 'amountBefore', 'amountWithdrawnReplaced']);

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$eSubscriptionPayment['amountBefore'] = $eSubscriptionPayment['amount'];
		}

		if(
			$cSubscriptionPayment->empty() or (
				$eSubscription['amountBefore'] <= $eSubscription['amountShown'] and
				$eSubscription['amountWithdrawnReplaced'] <= 0
			)
		) {
			return;
		}

		[$cSubscriptionRead, , $carried] = self::getForAmounts(new \Collection([$eSubscription['id'] => $eSubscription]));

		$eSubscriptionBefore = $cSubscriptionRead[$eSubscription['id']];
		$eSubscriptionBefore['amount'] = $eSubscription['amountBefore'];

		$amountCarried = $carried[$eSubscription['id']];

		// `find()` clone chaque échéance : le partage d'avant se pose sur les copies, et les montants
		// d'aujourd'hui restent sur celles que la fiche affiche.
		$cSubscriptionPaymentBefore = $cSubscriptionPayment->find(fn() => TRUE);

		self::fillAmounts($eSubscriptionBefore, $cSubscriptionPaymentBefore, round(SubscriptionLib::getAmountSum($amountCarried, $eSubscription['amountWithdrawnReplaced']), 2));

		foreach($cSubscriptionPaymentBefore as $id => $eSubscriptionPaymentBefore) {
			$cSubscriptionPayment[$id]['amountBefore'] = $eSubscriptionPaymentBefore['amount'];
		}

	}

	/**
	 * Ce que valent les échéances à venir sous l'échéancier, quand certaines sont déjà réglées ou
	 * passées. Le plan se calcule sur l'échéancier entier (`$keys`, toutes les échéances de la
	 * souscription) et sur tout ce qu'elle doit (`$amountDue`), par `splitByEuro()` : chaque échéance à
	 * venir prend son montant du plan, et la dernière à venir qui en porte un prend l'écart, ce qui
	 * reste dû (`$amountUpcoming`) moins les autres à venir. Rejoué date après date sans que le dû
	 * change, il rend les mêmes montants : 186 € en 4 font 46, 46, 46 et 48 €, et encore 46 et 48 € une
	 * fois les deux premières réglées.
	 *
	 * Quand le dû change après des règlements, le plan se recalcule sur le dû nouveau : 186 € ramenés à
	 * 170,50 € après deux échéances réglées à 46 € laissent 42 puis 36,50 €. Un ancien échéancier réglé
	 * à 47 et 47 € laisse 46 et 46 €.
	 *
	 * Le plan part des échéances que `getPlanKeys()` désigne, et non toujours de la première : un
	 * échéancier dont les montants écrits forment un partage à l'euro à partir d'une échéance plus loin
	 * se recalcule à partir d'elle quand le dû change, et peut alors se partager à un euro près
	 * autrement qu'avant le 08/12/2026. 153,33, 153 et 153,67 €, la première réglée, puis un dû qui
	 * bouge, laissaient 155 et 158,97 €, et laissent 156 et 157,97 €. Sans mouvement du dû, aucun
	 * montant ne change.
	 *
	 * Le plan ne tient plus quand l'écart laisserait la dernière sous un euro (`PLAN_LAST_MIN`, le dû
	 * baisse de presque une échéance ou plus), ou quand aucune échéance à venir ne porte de montant du
	 * plan (plus de dates réglées ou passées que le plan n'en charge) : ce qui reste se partage alors
	 * seul (`splitByEuro()` sur les échéances à venir). 186 € ramenés à 122,01 € après deux échéances
	 * réglées à 46 € laissent 15 et 15,01 €, et non 30 € et 1 centime. Une seule échéance à venir porte
	 * toujours tout ce qui reste.
	 *
	 * @param array<int, int|string> $keys les clés de toutes les échéances, rangées par date
	 * @param array<int, int|string> $keysUpcoming les clés des échéances à venir, rangées par date
	 * @return array<int|string, float> un montant par clé à venir
	 */
	private static function splitByPlan(float $amountDue, float $amountUpcoming, array $keys, array $keysUpcoming, ?int $minimum): array {

		$planned = self::splitByEuro($amountDue, $keys, $minimum);

		$keysCarrying = array_values(array_filter($keysUpcoming, fn(int|string $key) => $planned[$key] > 0.0));

		if($keysCarrying === []) {
			return self::splitByEuro($amountUpcoming, $keysUpcoming, $minimum);
		}

		$lastKey = $keysCarrying[array_key_last($keysCarrying)];

		$amounts = [];
		$amountPosed = 0.0;

		foreach($keysUpcoming as $key) {

			if($key === $lastKey) {
				$amounts[$key] = round(SubscriptionLib::getAmountSum($amountUpcoming, -$amountPosed), 2);
			} else {
				$amounts[$key] = $planned[$key];
				$amountPosed = SubscriptionLib::getAmountSum($amountPosed, $planned[$key]);
			}

		}

		if($amounts[$lastKey] < self::PLAN_LAST_MIN and count($keysUpcoming) > 1) {
			return self::splitByEuro($amountUpcoming, $keysUpcoming, $minimum);
		}

		return $amounts;

	}

	/**
	 * Les échéances sur lesquelles se calcule le plan de `splitByPlan()`, rangées par date : celles
	 * d'une position de `$keys` à la fin, quand leurs montants écrits forment exactement le partage à
	 * l'euro de leur somme (`splitByEuro()`), la position la plus petite d'abord, au plus tard la
	 * première échéance à venir ; toutes sans un tel point. Un montant écrit est celui qu'une échéance
	 * réglée a versé, et celui auquel les autres sont appelées (`amountCalled`).
	 *
	 * Un changement du nombre d'échéances (`changeCount()`) partage ce qui reste dû sur ses échéances
	 * nouvelles : 600 € en 12, deux réglées à 50 €, puis en 6 fois, font quatre échéances de 125 €. Le
	 * plan de l'échéancier entier en ferait 100, 100, 100 et 200 € au recalcul suivant. Le plan part donc
	 * de la première nouvelle, que ses montants désignent, et les 125 € tiennent jusqu'au bout, réglées
	 * une à une. Un échéancier que rien n'a changé forme le partage de sa somme dès la première échéance,
	 * et le plan part d'elle, comme avant.
	 *
	 * Une échéance réglée d'avance, ou dont le chèque est reçu, peut se trouver parmi les nouvelles :
	 * 600 € en 12, la première et la cinquième réglées à 50 €, puis en 6 fois, font 50, 125, 125, 125,
	 * 50 et 125 €. Son montant ne vient pas du partage, et aucune position ne le retrouve tant qu'elle y
	 * entre : quand aucune ne le retrouve, la recherche reprend sans les échéances au montant fixé qui
	 * suivent la première à venir (`isAmountFixed()`), comptées alors avant le plan.
	 *
	 * @param array<int, int> $keys les clés de toutes les échéances, rangées par date
	 * @param array<int, int> $keysUpcoming les clés des échéances à venir, rangées par date
	 * @return array<int, int> les clés du plan, rangées par date
	 */
	private static function getPlanKeys(\Collection $cSubscriptionPayment, array $keys, array $keysUpcoming, ?int $minimum): array {

		$written = [];

		foreach($keys as $key) {
			$amount = ($cSubscriptionPayment[$key]['paidAt'] !== NULL) ? $cSubscriptionPayment[$key]['amount'] : $cSubscriptionPayment[$key]['amountCalled'];
			$written[$key] = ($amount === NULL) ? NULL : (int)round($amount * 100);
		}

		$startLast = array_search($keysUpcoming[0], $keys, TRUE);

		$keysAhead = array_values(array_filter(
			array_slice($keys, $startLast + 1),
			fn(int $key) => self::isAmountFixed($cSubscriptionPayment[$key])
		));

		foreach(($keysAhead === []) ? [[]] : [[], $keysAhead] as $keysOut) {

			for($start = 0; $start <= $startLast; $start++) {

				$writtenPlan = array_diff_key(array_slice($written, $start, NULL, TRUE), array_flip($keysOut));

				if(in_array(NULL, $writtenPlan, TRUE)) {
					continue;
				}

				$planned = array_map(fn(float $amount) => (int)round($amount * 100), self::splitByEuro(array_sum($writtenPlan) / 100, array_keys($writtenPlan), $minimum));

				if($planned === $writtenPlan) {
					return array_keys($writtenPlan);
				}

			}

		}

		return $keys;

	}

	/**
	 * Le partage d'un montant sous l'échéancier, à l'euro : `k` échéances portent un montant, autant
	 * que le minimum par échéance entre de fois dans les euros entiers sans dépasser le nombre
	 * d'échéances, et au moins une. Chacune vaut l'euro inférieur du partage, et la dernière qui porte
	 * un montant prend l'écart, euros et centimes. 186 € en 4 font 46, 46, 46 et 48 € ; 100 € en 3 font
	 * 33, 33 et 34 € ; 437,85 € en 6 font cinq fois 72 € puis 77,85 € ; 701 € en 3 au minimum de 250 €
	 * font 350 et 351 €. La dernière vaut donc au moins les autres. Les dates d'après restent à 0 €,
	 * comme celles qu'un nombre de règlements laisse de côté (`getDueDatesCounted()`), et un montant
	 * sous le minimum est réglé en une seule échéance, sans refus.
	 *
	 * `$minimum` est celui du contrat (`Contract::getPaymentMin()`), `NULL` sans minimum, et ramené à
	 * 1 € dessous : une échéance qui porte un montant en porte au moins un euro, et le partage ne divise
	 * jamais par zéro, même sur une valeur écrite hors de `build()`.
	 *
	 * Rejoué sur ce qui reste dû après qu'une échéance est réglée ou passée, ce partage ne rend pas
	 * toujours les mêmes montants (186 € en 4, deux réglées à 46 €, laissent 94 € en 2, soit 47 et
	 * 47 €) : l'échéancier écrit passe par `splitByPlan()`.
	 *
	 * @param array<int, int|string> $keys les clés des échéances, rangées par date
	 * @return array<int|string, float> un montant par clé
	 */
	private static function splitByEuro(float $amount, array $keys, ?int $minimum): array {

		if($keys === []) {
			return [];
		}

		$cents = (int)round($amount * 100);
		$euros = intdiv($cents, 100);

		$carriers = min(count($keys), max(1, intdiv($euros, max(1, $minimum ?? 1))));
		$each = intdiv($euros, $carriers);

		$amounts = [];

		foreach(array_values($keys) as $position => $key) {

			if($position >= $carriers) {
				$amountCents = 0;
			} else if($position === $carriers - 1) {
				$amountCents = $cents - $each * 100 * ($carriers - 1);
			} else {
				$amountCents = $each * 100;
			}

			$amounts[$key] = round($amountCents / 100, 2);

		}

		return $amounts;

	}

	/**
	 * Le partage d'un montant au prorata des parts, chaque montant arrondi au centime et le dernier
	 * prenant l'écart, hors de l'échéancier (`splitByEuro()`).
	 *
	 * @param array<int|string, int|float> $shares les parts, dans l'ordre
	 * @return array<int|string, float> un montant par part, sous la même clé
	 */
	private static function splitByShares(float $amount, array $shares): array {

		$lastKey = array_key_last($shares);
		$sharesTotal = array_sum($shares);
		$amountPosed = 0.0;

		$amounts = [];

		foreach($shares as $key => $share) {

			if($key === $lastKey) {
				$amounts[$key] = round($amount - $amountPosed, 2);
			} else {
				$amounts[$key] = round($amount * $share / $sharesTotal, 2);
				$amountPosed += $amounts[$key];
			}

		}

		return $amounts;

	}

	/**
	 * Ce qui reste dû sur une souscription : son montant, plus ce qu'un changement de formule signé
	 * lui reporte (`getForAmounts()`). Le partage (`fillAmounts()`) le répartit sur les échéances, et
	 * la résiliation (`deleteAfterBySubscription()`) le pose au jour même quand il n'en reste aucune.
	 * Un report négatif ne fait jamais descendre le reste sous zéro.
	 */
	private static function getAmountDue(Subscription $eSubscription, float $amountCarried = 0.0): float {

		$eSubscription->expects(['amount']);

		return max(0.0, round(SubscriptionLib::getAmountSum($eSubscription['amount'], $amountCarried), 2));

	}

}
?>
