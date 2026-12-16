<?php
namespace payment;

class PaymentTransactionLib {

	use \Notifiable;

	private static bool $recalculate = TRUE;

	/**
	 * Vérification intégrale des données car le build() ne fait pas les vérifications métier
	 * Trop de comportements différents avec le paiement en ligne et la caisse enregistreuse
	 *
	 * `$origin` dit d'où viennent les règlements : `form` du formulaire des règlements, `api` de l'API publique, `reader`
	 * des règlements gardés par un envoi au TPE (`\sumup\ReaderCheckout.payments`), rejoués quand le TPE a payé, et
	 * NULL de ce que le code pose lui-même, comme l'import d'un ticket. Le formulaire et l'API rattachent une carte
	 * SumUp déclarée payée à sa transaction (`searchSumupTransaction()`). Le rejeu reprend celle choisie à l'envoi : il
	 * écrit sous le verrou de l'élément, et SumUp ne s'appelle jamais sous un verrou.
	 *
	 * `$readerPosition` désigne la carte SumUp que le TPE paie. Elle ne cherche pas de transaction, puisque c'est celle
	 * du TPE qui la paiera, et sa date est celle du paiement au TPE, que seul le rejeu connaît.
	 */
	public static function prepare(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, array $input, ?string $origin = NULL, ?int $readerPosition = NULL): \Collection {

		// L'API et le rejeu portent une liste de règlements, le formulaire un tableau par propriété indexé par position,
		// plus une ligne vide en dernier qui sert de gabarit au navigateur.
		if($origin === 'api' or $origin === 'reader') {

			// L'état complet voulu se dit, même vide (`[]`) : un corps qui ne le porte pas effacerait tous les règlements
			if(($input['payments'] ?? NULL) === NULL) {
				Payment::fail('payments.missing');
				return new \Collection();
			}

			$input = self::getInputByList($input['payments']);

		}

		$keys = ['id', 'method', 'status', 'amountIncludingVat', 'paidAt'];

		if(array_intersect($keys, array_keys($input)) !== $keys) {
			Payment::fail('unexpected');
			return new \Collection();
		}

		if($e instanceof \invoicing\Invoicing) {
			if($e['invoice']->notEmpty()) {
				$eStructure = $e['invoice']['structure'];
				$eCustomer = $e['invoice']['customer'];
			} else {
				$eStructure = \structure\Structure::getConnected();
				$eCustomer = new \selling\Customer();
			}
		} else {
			$eStructure = $e['structure'];
			$eCustomer = $e['customer'];
		}

		$eMethodOnline = MethodLib::getByFqn($eStructure, MethodLib::ONLINE_CARD);
		$methodsContract = ($e instanceof \selling\Sale) ? \amap\SaleLib::getPaymentMethodsAccepted($e) : NULL;

		// L'étape `passWallet` du moyen de chaque ligne lit le mode de règlement de l'offre de la vente, lu ici une fois pour toutes
		if($e instanceof \selling\Sale) {
			\pass\PaymentLib::fillPaymentMode(new \Collection([$e]));
		}
		$eMethodSumup = MethodLib::getByFqn($eStructure, MethodLib::SUMUP_CARD);

		// Une facture reçue ne se paie pas par SumUp
		$searchTransactions = (
			in_array($origin, ['form', 'api'], TRUE) and
			$e instanceof \invoicing\Invoicing === FALSE and
			TerminalLib::acceptTransactions($eStructure)
		);

		// Deux cartes SumUp du même montant et du même jour ne prennent pas la même transaction
		$externalIdsChosen = [];

		$cPaymentCurrent = PaymentTransactionLib::getAll($e, index: 'id');
		$cPaymentNew = new \Collection();

		$ids = array_slice($input['payment'], 0, -1, preserve_keys: TRUE);

		if(
			$readerPosition !== NULL and
			array_key_exists($readerPosition, $ids) === FALSE
		) {
			Payment::fail('unexpected');
			return new \Collection();
		}

		// Paiements soumis et paiement déjà enregistrés et payés
		$payments = count($ids) + $cPaymentCurrent
			->find(fn($ePaymentCurrent) => $ePaymentCurrent['closed'])
			->count();

		foreach($ids as $position => $id) {

			$isExisting = $cPaymentCurrent->offsetExists($id);

			$ePaymentNew = $isExisting ?
				$cPaymentCurrent[$id] :
				new Payment(['externalId' => NULL]);

			// Le formulaire ne poste pas un règlement qui ne se modifie plus (`getNotUpdatablePayment()`), qui reste tel
			// quel : seule l'API peut le renvoyer
			if(
				$isExisting and
				$ePaymentNew->acceptUpdate() === FALSE
			) {
				\Fail::log('Payment::notUpdatable', wrapper: 'payment['.$position.']');
				return new \Collection();
			}

			// Un règlement déjà payé, au TPE ou déclaré avant, le reste
			$isPaidAlready = (
				$isExisting and
				$ePaymentNew['status'] === Payment::PAID
			);

			// Un règlement en échec ne le devient que par le prestataire ou par `PaymentLib::unpay()` : seul celui qui l'est
			// déjà le reste
			$isFailedAlready = (
				$isExisting and
				$ePaymentNew['status'] === Payment::FAILED
			);

			$statusBefore = $isExisting ? $ePaymentNew['status'] : NULL;

			// Une carte SumUp déclarée payée avant que sa transaction ne soit exigée ne la cherche pas tant que rien ne change
			$paidBefore = $isPaidAlready ? [
				'method' => $ePaymentNew['method'],
				'amountIncludingVat' => $ePaymentNew['amountIncludingVat'],
				'paidAt' => $ePaymentNew['paidAt'],
			] : NULL;

			$ePaymentNew->merge([
				'structure' => $eStructure,
				'customer' => $eCustomer,
			]);

			if($e instanceof \selling\Sale) {
				$ePaymentNew['sale'] = $e;
				$ePaymentNew['source'] = Payment::SALE;
			} else if($e instanceof \selling\Invoice) {
				$ePaymentNew['invoice'] = $e;
				$ePaymentNew['source'] = Payment::INVOICE;
			} else if($e instanceof \invoicing\Invoicing) {
				$ePaymentNew['invoicing'] = $e;
				$ePaymentNew['invoice'] = $e['invoice'];
				$ePaymentNew['source'] = Payment::INVOICING;
			}

			$l = new \PropertyList()->setWrapper(fn(string $property) => $property.'['.$position.']');

			$method = var_filter($input['method'][$position] ?? NULL, '?int');

			// Un montant posté qui n'est pas un nombre (« abc », « 1e9 », un booléen ou un tableau de
			// l'API) se lirait 0, et la ligne sauterait comme un règlement sans montant : celui qu'elle
			// portait serait effacé sans un mot. Seule une case vide vaut « pas de montant ».
			$amountPosted = $input['amountIncludingVat'][$position] ?? NULL;

			if(
				$amountPosted !== NULL and
				$amountPosted !== '' and
				var_filter($amountPosted, '?float') === NULL
			) {
				Payment::fail('amountIncludingVat.check', wrapper: 'amountIncludingVat['.$position.']');
				return new \Collection();
			}

			$amount = var_filter($amountPosted, '?float', default: 0.0);
			$paidAt = var_filter($input['paidAt'][$position] ?? NULL, '?string');
			$transaction = var_filter($input['transaction'][$position] ?? NULL, '?string');

			if($paidAt > \Clock::date()) {
				\Fail::log('Payment::future');
				return new \Collection();
			}

			$fw = new \FailWatch();

			$eMethodBefore = $ePaymentNew->exists() ? $ePaymentNew['method'] : new Method();

			// Un règlement par carte en ligne n'est posé que par l'encaissement Stripe : ni une ligne neuve ni un autre mode ne
			// le deviennent. Refusé avant `build()`, qui le refuse aussi, pour dire au remboursement où se trouve le bouton
			if(
				$eMethodOnline->notEmpty() and
				$method === $eMethodOnline['id'] and
				$eMethodBefore->is($eMethodOnline) === FALSE
			) {

				if($amount < 0) {
					\Fail::log('Payment::method.onlineRefund', [$e instanceof \selling\Sale and OnlineRefundLib::isOffered($e)], wrapper: 'payment['.$position.']');
				} else {
					\Fail::log('Payment::method.online', [$e], wrapper: 'payment['.$position.']');
				}

				return new \Collection();

			}

			$ePaymentNew->build(['method'], [
				'method' => $method
			], $l);

			$fw->validate();

			// Un règlement déjà enregistré garde son moyen, comme il garde un moyen que la structure a
			// désactivé depuis : le panneau le lui propose encore (`PaymentTransactionUi::getUpdatePayment()`).
			if(
				$methodsContract !== NULL and
				$ePaymentNew['method']->is($eMethodBefore) === FALSE and
				in_array($ePaymentNew['method']['id'], $methodsContract, TRUE) === FALSE
			) {
				\Fail::log('Payment::method.contract', wrapper: 'payment['.$position.']');
				return new \Collection();
			}

			$ePaymentNew['position'] = $position;
			$ePaymentNew['transactions'] = [];

			if($position === $readerPosition) {

				// Seule une carte SumUp encore à payer part au TPE
				if(
					$ePaymentNew['method']->is($eMethodSumup) === FALSE or
					$isPaidAlready
				) {
					Payment::fail('unexpected');
					return new \Collection();
				}

				if(TerminalLib::checkAmount($amount, $position) === FALSE) {
					return new \Collection();
				}

				$ePaymentNew['status'] = Payment::PAID;
				$ePaymentNew->build(['amountIncludingVat', 'paidAt'], [
					'amountIncludingVat' => $amount,
					'paidAt' => ($origin === 'reader') ? $paidAt : \Clock::date()
				], $l);

				$cPaymentNew[] = $ePaymentNew;

				continue;

			}

			// Le formulaire poste la valeur de l'interrupteur, ou le statut enregistré qu'il n'a pas touché, et une
			// ligne neuve une valeur vide. Un autre statut se refuse : rangé non payé, il effacerait le montant
			$status = $input['status'][$position] ?? NULL;

			if(
				in_array($status, [NULL, '', Payment::PAID, Payment::NOT_PAID, Payment::FAILED], TRUE) === FALSE or
				($status === Payment::FAILED and $isFailedAlready === FALSE)
			) {
				Payment::fail('status.check', wrapper: 'status['.$position.']');
				return new \Collection();
			}

			// Plusieurs règlements sont tous payés, l'écran n'affichant plus leur statut (`payment.css`). Un règlement déjà en
			// échec, dont le statut enregistré est reposté tel quel, le reste
			if($status === Payment::FAILED) {
				$ePaymentNew['status'] = Payment::FAILED;
			} else if($payments > 1 or $status === Payment::PAID) {
				$ePaymentNew['status'] = Payment::PAID;
			} else {
				$ePaymentNew['status'] = Payment::NOT_PAID;
			}

			// Un règlement par carte en ligne que Stripe n'atteste pas encore (`acceptUpdate()`) revient tel qu'il est : le passer
			// payé ou en changer le montant dirait encaissé chez Stripe ce qui ne l'a pas été. Il change de mode ou se supprime
			if(
				$isExisting and
				$ePaymentNew['method']->is($eMethodOnline) and
				(
					$ePaymentNew['status'] !== $statusBefore or (
						$isPaidAlready and
						($paidAt === NULL or self::isPaidUnchanged($paidBefore, $ePaymentNew['method'], $amount, $paidAt) === FALSE)
					)
				)
			) {

				if($payments > 1 and $isPaidAlready === FALSE) {
					\Fail::log('Payment::method.onlineWaiting', wrapper: 'payment['.$position.']');
				} else {
					\Fail::log('Payment::method.online', [$e], wrapper: 'payment['.$position.']');
				}

				return new \Collection();

			}

			// Il doit y avoir un montant pour un règlement payé. Une ligne neuve sans montant n'est pas un
			// règlement et saute, mais un règlement enregistré qui perd le sien serait effacé avec elle :
			// il se refuse. Celui qu'une vente à 0 € a enregistré payé à 0 (`updatePaid()`) revient tel
			// quel du formulaire comme de l'API, et saute comme avant.
			if(
				$amount === 0.0 and
				$ePaymentNew['status'] === Payment::PAID
			) {

				if(
					$isExisting and
					($ePaymentNew['amountIncludingVat'] === NULL or round($ePaymentNew['amountIncludingVat'], 2) !== 0.0)
				) {
					Payment::fail('amountIncludingVat.empty', wrapper: 'amountIncludingVat['.$position.']');
					return new \Collection();
				}

				continue;

			}

			switch($ePaymentNew['status']) {

				case Payment::NOT_PAID :
					$ePaymentNew['amountIncludingVat'] = NULL;
					$ePaymentNew['paidAt'] = NULL;
					break;

				case Payment::PAID :
					$ePaymentNew->build(['amountIncludingVat', 'paidAt'], [
						'amountIncludingVat' => $amount,
						'paidAt'=> $paidAt
					], $l);
					break;

				// Un règlement refusé garde le montant enregistré par le prestataire ou par `PaymentLib::unpay()`, sans date :
				// le montant posté n'est pas lu
				case Payment::FAILED :
					$ePaymentNew['paidAt'] = NULL;
					break;

			}

			if(
				$ePaymentNew['status'] === Payment::PAID and
				$ePaymentNew['method']->is($eMethodSumup)
			) {

				if($origin === 'reader') {

					if($transaction !== NULL) {
						$ePaymentNew['externalId'] = $transaction;
					}

				} else if(
					$searchTransactions and
					$amount > 0.0 and
					$paidAt !== NULL and
					\util\DateLib::isValid($paidAt) and
					self::isPaidUnchanged($paidBefore, $ePaymentNew['method'], $amount, $paidAt) === FALSE
				) {
					self::searchSumupTransaction($eStructure, $ePaymentNew, $amount, $paidAt, $transaction, $externalIdsChosen, $origin);
				}

			}

			$cPaymentNew[] = $ePaymentNew;

		}

		$eSalePass = self::getPassSale($e);

		if(
			$eSalePass->notEmpty() and
			self::isPartial($eSalePass, $cPaymentNew, $cPaymentCurrent->find(fn(Payment $ePayment) => $ePayment->acceptReplace() === FALSE), self::getPaidElsewhere($e, $eSalePass))
		) {
			Payment::fail(self::getPassFail($eSalePass));
			return new \Collection();
		}

		return $cPaymentNew;

	}

	/**
	 * La garde de la vente (`\selling\Sale::acceptPaidAmount()`) sur les règlements du formulaire, avec ceux qu'il ne
	 * reposte pas et que `replaceCollection()` garde, faute de pouvoir les remplacer (`Payment::acceptReplace()`). Une ligne non payée compte aussi pour son montant : le rapprochement bancaire ou le
	 * cahier de caisse la passeraient payée tel quel (`updateCashflow()`).
	 */
	private static function isPartial(\selling\Sale $eSale, \Collection $cPaymentNew, \Collection $cPaymentKept, float $paidElsewhere): bool {

		$paid = $paidElsewhere;
		$planned = $paidElsewhere;

		foreach([$cPaymentNew, $cPaymentKept] as $cPayment) {
			foreach($cPayment as $ePayment) {

				switch($ePayment['status']) {

					case Payment::PAID :
						$paid += $ePayment['amountIncludingVat'];
						$planned += $ePayment['amountIncludingVat'];
						break;

					case Payment::NOT_PAID :
						$planned += $ePayment['amountIncludingVat'] ?? 0.0;
						break;

				}

			}
		}

		return ($eSale->acceptPaidAmount($paid) === FALSE or $eSale->acceptPaidAmount($planned) === FALSE);

	}

	/**
	 * La vente d'abonnement que l'élément règle, lue en base, ou une vente vide : la souscription, ou l'avoir d'une de ses
	 * livraisons (`\pass\PassLib::refund()`), chacun gardé par `\selling\Sale::acceptPaidAmount()`. Une souscription
	 * réglée est facturée (`\pass\PassLib`), et ses règlements passent alors sur sa facture, qui ne reprend qu'elle, puis
	 * sur sa facture électronique quand elle en a une (`\invoicing\InvoicingLib::afterCreate()`). Lue sous verrou
	 * (`$forUpdate`), elle sérialise les écritures de règlements de l'abonnement (`lockPassSubscription()`).
	 */
	public static function getPassSale(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $forUpdate = FALSE): \selling\Sale {

		$eSale = self::getSaleSettled($e, $forUpdate);

		if($eSale->empty()) {
			return new \selling\Sale();
		}

		$mSale = \selling\Sale::model()
			->select(['id', 'structure', 'pass', 'duplicateOf', 'priceIncludingVat'])
			->whereId($eSale);

		$eSale = $forUpdate ? $mSale->getForUpdate() : $mSale->get();

		if($eSale->empty() or $eSale['pass']->empty()) {
			return new \selling\Sale();
		}

		return $eSale;

	}

	// Le refus de la garde : la souscription est réglée par échéances entières, ou par la cagnotte à chaque livraison
	// faite, et l'avoir d'une livraison ne rend pas plus que son montant (`\pass\PaymentLib::acceptCreditNoteAmount()`)
	public static function getPassFail(\selling\Sale $eSalePass): string {

		if($eSalePass->isPassSubscription() === FALSE) {
			return 'passCreditNote';
		}

		\pass\PaymentLib::fillPaymentMode(new \Collection([$eSalePass]));

		return $eSalePass->isPassWallet() ? 'method.passWallet' : 'passPartial';

	}

	// La vente que règle l'élément, par sa facture quand il en est une, ou une vente vide
	public static function getSaleSettled(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $forUpdate = FALSE): \selling\Sale {

		$get = fn(\ModuleModel $m) => $forUpdate ? $m->getForUpdate() : $m->get();

		if($e instanceof \selling\Sale) {
			return $e;
		}

		if($e instanceof \invoicing\Invoicing) {

			$eInvoicing = $get(\invoicing\Invoicing::model()
				->select(['invoice'])
				->whereId($e));

			if($eInvoicing->empty() or $eInvoicing['invoice']->empty()) {
				return new \selling\Sale();
			}

			$eInvoice = $eInvoicing['invoice'];

		} else {
			$eInvoice = $e;
		}

		$eInvoice = $get(\selling\Invoice::model()
			->select(['sales'])
			->whereId($eInvoice));

		if($eInvoice->empty() or count($eInvoice['sales']) !== 1) {
			return new \selling\Sale();
		}

		return new \selling\Sale(['id' => first($eInvoice['sales'])]);

	}

	/**
	 * Ce que la souscription a de réglé hors de l'élément : la garde des échéances (`\pass\PaymentLib::acceptPaidAmount()`)
	 * se juge sur toute la vente, alors que la facture finale ne porte que le règlement qui la solde, ceux d'avant
	 * restant sur leur facture d'acompte. Chaque règlement garde sa vente (`associateDepositInvoice()`).
	 */
	private static function getPaidElsewhere(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \selling\Sale $eSale): float {

		if($e instanceof \selling\Sale) {
			return 0.0;
		}

		$ids = self::getAll($e, ['id'])->getIds();

		$paid = 0.0;

		foreach(Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereSale($eSale)
			->whereStatus(Payment::PAID)
			->getCollection() as $ePayment) {

			if(in_array($ePayment['id'], $ids, TRUE) === FALSE) {
				$paid += $ePayment['amountIncludingVat'];
			}

		}

		return round($paid, 2);

	}

	/**
	 * L'abonnement que règle l'élément, lu avant la transaction (`\pass\PassLib::getBySale()`), puis sa facture et sa
	 * vente, verrouillés dans cet ordre, celui de `\pass\PassLib::cancel()` et de `refundOverpaid()`, en premières
	 * lectures de la transaction. Sous REPEATABLE READ,
	 * la première lecture simple fixe l'instantané que liront toutes les suivantes : prise avant d'obtenir le verrou,
	 * elle laisserait le réglé d'avant l'écriture qu'on attendait. Pour une souscription, deux écritures de règlements
	 * simultanées, chacune une échéance, ne se jugent donc pas sur le même réglé (`acceptPaidWith()`), et la facture de
	 * chacune (`\pass\PassLib::invoiceOnPayment()`) voit celle de l'autre. Un appelant qui ouvre sa transaction avant de
	 * régler prend lui-même ce verrou en tête (`\bank\ReconciliationLib`, `\cash\TransactionLib::reconciliateWithElement()`),
	 * sans quoi la lecture du lien fixe l'instantané. Ceux qui tiennent déjà la pièce, le lien ou le règlement quand ils
	 * règlent le prennent aussi avant eux : `\sumup\ReaderCheckoutLib`, `\sumup\LinkLib::settle()` et les appelants de
	 * `\cash\TransactionLib::reconciliate()`.
	 */
	private static function lockPassSubscription(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \pass\Pass $ePass): void {

		if($ePass->notEmpty()) {
			\pass\PassLib::lock($ePass);
		}

		self::getPassSale($e, forUpdate: TRUE);

	}

	/**
	 * La garde de la souscription (`\selling\Sale::acceptPaidAmount()`) sur ce que l'élément aurait de réglé si `$cPayment`
	 * s'ajoutait à ses règlements, chacun remplaçant celui de même identifiant.
	 */
	private static function acceptPaidWith(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment): bool {

		$eSale = self::getPassSale($e);

		if($eSale->empty()) {
			return TRUE;
		}

		// Réglée par la cagnotte, la souscription ne reçoit que ses débits (`WalletLib::debitSale()`) : un règlement d'un autre
		// moyen, ou dont le moyen n'est pas encore choisi, est refusé, au cahier de caisse et au rapprochement bancaire qui
		// écrivent sans le formulaire et son étape `passWallet`, comme au lien de paiement et au TPE
		\pass\PaymentLib::fillPaymentMode(new \Collection([$eSale]));

		if($eSale->isPassWallet()) {

			$eMethodWallet = MethodLib::getByFqn($eSale['structure'], MethodLib::WALLET);

			if($cPayment->find(fn(Payment $ePayment) => $ePayment['method']->empty() or $ePayment['method']->is($eMethodWallet) === FALSE)->notEmpty()) {
				return FALSE;
			}

		}

		$replaced = [];

		foreach($cPayment as $ePayment) {
			if($ePayment->exists()) {
				$replaced[] = $ePayment['id'];
			}
		}

		$paid = self::getPaidElsewhere($e, $eSale);

		foreach(self::getAll($e, ['id', 'status', 'amountIncludingVat']) as $ePayment) {
			if(
				$ePayment['status'] === Payment::PAID and
				in_array($ePayment['id'], $replaced, TRUE) === FALSE
			) {
				$paid += $ePayment['amountIncludingVat'];
			}
		}

		foreach($cPayment as $ePayment) {
			if($ePayment['status'] === Payment::PAID) {
				$paid += $ePayment['amountIncludingVat'];
			}
		}

		return $eSale->acceptPaidAmount($paid);

	}

	/**
	 * Un montant de plus encaissé sur l'élément, que sa souscription d'abonnement accepte (`acceptPaidWith()`) : le lien
	 * de paiement et l'envoi au TPE le lisent avant de partir, le prestataire encaissant ensuite sans refus possible, et
	 * le cahier de caisse avant d'écrire le règlement d'un rapprochement. Sans `$eMethod`, le moyen n'est pas choisi : la
	 * souscription d'un abonnement réglé par la cagnotte, qui n'accepte que la cagnotte, le refuse.
	 */
	public static function acceptAmountAdded(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, float $amount, Method $eMethod = new Method()): bool {

		return self::acceptPaidWith($e, new \Collection([
			new Payment([
				'method' => $eMethod,
				'status' => Payment::PAID,
				'amountIncludingVat' => $amount,
			])
		]));

	}

	/**
	 * Un règlement existant, payé à ce montant ou au sien (`$amount` NULL), que sa vente accepte (`acceptPaidWith()`) : le
	 * rapprochement bancaire (`updateCashflow()`) et un justificatif à commission le lisent avant de l'écrire.
	 */
	public static function acceptPaidAmount(Payment $ePayment, ?float $amount = NULL): bool {

		$ePaymentRead = Payment::model()
			->select(['id', 'source', 'sale', 'invoice', 'invoicing', 'method', 'status', 'amountIncludingVat'])
			->whereId($ePayment)
			->get();

		if($ePaymentRead->empty()) {
			return TRUE;
		}

		$eElement = match($ePaymentRead['source']) {
			Payment::SALE => $ePaymentRead['sale'],
			Payment::INVOICE => $ePaymentRead['invoice'],
			Payment::INVOICING => $ePaymentRead['invoicing'],
			Payment::WALLET => new \selling\Sale(),
		};

		if($eElement->empty()) {
			return TRUE;
		}

		// Une ligne non payée peut ne porter aucun montant
		$amount ??= $ePaymentRead['amountIncludingVat'] ?? 0.0;

		// Un règlement déjà payé à ce montant ne change rien à sa vente
		if(
			$ePaymentRead['status'] === Payment::PAID and
			round($ePaymentRead['amountIncludingVat'], 2) === round($amount, 2)
		) {
			return TRUE;
		}

		return self::acceptPaidWith($eElement, new \Collection([
			new Payment([
				'id' => $ePaymentRead['id'],
				'method' => $ePaymentRead['method'],
				'status' => Payment::PAID,
				'amountIncludingVat' => $amount,
			])
		]));

	}

	/**
	 * La liste de l'API et du rejeu d'un envoi au TPE, dans la forme du formulaire.
	 */
	private static function getInputByList(array $list): array {

		$input = ['id' => [], 'payment' => [], 'method' => [], 'status' => [], 'amountIncludingVat' => [], 'paidAt' => [], 'transaction' => []];

		foreach(array_values($list) as $position => $payment) {

			$payment = (array)$payment;

			$input['id'][$position] = $payment['id'] ?? NULL;
			$input['payment'][$position] = $payment['id'] ?? '';
			$input['method'][$position] = $payment['method'] ?? NULL;
			$input['status'][$position] = $payment['status'] ?? NULL;
			$input['amountIncludingVat'][$position] = $payment['amountIncludingVat'] ?? NULL;
			$input['paidAt'][$position] = $payment['paidAt'] ?? NULL;
			$input['transaction'][$position] = $payment['transaction'] ?? NULL;

		}

		// Le gabarit que le formulaire poste en dernier et que `prepare()` écarte
		$input['payment'][] = '';

		return $input;

	}

	/**
	 * Les règlements préparés, dans la forme de la liste de l'API, que l'envoi au TPE garde pour son rejeu
	 * (`\sumup\ReaderCheckout.payments`) : ce qu'un rejeu doit retrouver, et rien de ce qu'il relit lui-même. `reader`
	 * désigne la carte que le TPE paie (`$readerPosition`).
	 */
	public static function getList(\Collection $cPayment, ?int $readerPosition = NULL): array {

		$list = [];

		foreach($cPayment as $ePayment) {

			$list[] = [
				'id' => $ePayment->exists() ? $ePayment['id'] : NULL,
				'method' => $ePayment['method']['id'],
				'status' => $ePayment['status'],
				'amountIncludingVat' => $ePayment['amountIncludingVat'],
				'paidAt' => $ePayment['paidAt'],
				'transaction' => $ePayment['externalId'],
				'reader' => ($ePayment['position'] === $readerPosition),
			];

		}

		return $list;

	}

	private static function isPaidUnchanged(?array $paidBefore, Method $eMethod, float $amount, string $paidAt): bool {

		return (
			$paidBefore !== NULL and
			$paidBefore['method']->is($eMethod) and
			round($paidBefore['amountIncludingVat'], 2) === round($amount, 2) and
			$paidBefore['paidAt'] === $paidAt
		);

	}

	/**
	 * Une carte SumUp déclarée payée se rattache à une transaction libre de son montant et de son jour
	 * (`TerminalLib::getFreeTransactions()`) : aucune la refuse, une seule s'y rattache d'office, et parmi plusieurs, celle
	 * postée par `transaction` quand elle en fait partie. Sinon, le formulaire propose le choix sur la ligne
	 * (`transactions`), et l'API nomme les identifiants à poster.
	 */
	private static function searchSumupTransaction(\structure\Structure $eStructure, Payment $ePayment, float $amount, string $paidAt, ?string $transaction, array &$externalIdsChosen, string $origin): void {

		$wrapper = 'payment['.$ePayment['position'].']';

		$transactions = TerminalLib::getFreeTransactions($eStructure, $amount, $paidAt);

		if($transactions === NULL) {
			\Fail::log('Payment::externalId.unreachable', wrapper: $wrapper);
			return;
		}

		$transactions = array_values(array_filter($transactions, fn(array $transaction) => in_array($transaction['paymentExternalId'], $externalIdsChosen, TRUE) === FALSE));

		$externalIds = array_column($transactions, 'paymentExternalId');

		if($externalIds === []) {
			\Fail::log('Payment::externalId.notFound', wrapper: $wrapper);
			return;
		}

		if(count($externalIds) === 1) {
			$externalId = $externalIds[0];
		} else if(in_array($transaction, $externalIds, TRUE)) {
			$externalId = $transaction;
		} else {

			$ePayment['transactions'] = $transactions;

			if($origin === 'api') {
				\Fail::log('Payment::externalId.chooseApi', [$externalIds], wrapper: $wrapper);
			} else {
				\Fail::log('Payment::externalId.choose', wrapper: $wrapper);
			}

			return;

		}

		$ePayment['externalId'] = $externalId;
		$externalIdsChosen[] = $externalId;

	}

	/**
	 * L'empreinte des règlements d'une vente ou d'une facture, que l'appelant lit avant `prepare()` et passe à
	 * `replaceCollection()`. Deux remplacements simultanés préparent chacun le leur sur le même état : le second,
	 * qui attend le verrou du premier, trouve l'état changé et se refuse au lieu d'effacer ce que le premier a écrit.
	 * Elle porte aussi ce qui fige un règlement (`Payment::acceptReplace()`), qu'un encaissement peut changer entre-temps.
	 * Relue dans la transaction qui écrit, l'empreinte se lit sous verrou (`$forUpdate`), pour rendre la dernière
	 * version validée et non l'instantané de la transaction.
	 */
	public static function getState(\selling\Sale|\selling\Invoice $e, bool $forUpdate = FALSE): string {

		Payment::model()
			->select(['id', 'method', 'status', 'amountIncludingVat', 'paidAt', 'updatable', 'locked', 'closed', 'externalId'])
			->whereSale($e, if: $e instanceof \selling\Sale)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->sort(['id' => SORT_ASC]);

		if($forUpdate) {
			Payment::model()->option('for-update');
		}

		$cPayment = Payment::model()->getCollection();

		$state = [];

		foreach($cPayment as $ePayment) {
			$state[] = $ePayment->extracts(['id', 'status', 'amountIncludingVat', 'paidAt', 'updatable', 'locked', 'closed', 'externalId']) + ['method' => $ePayment['method']['id']];
		}

		return hash('sha256', json_encode($state));

	}

	public static function getAll(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, ?array $selection = NULL, mixed $index = NULL): \Collection {

		$selection ??= Payment::getSelection();

		if($e instanceof \invoicing\Invoicing) {
			Payment::model()->whereStructure(\structure\Structure::getConnected());
		}

		return Payment::model()
			->select($selection)
			->whereSale($e, if: $e instanceof \selling\Sale)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
			->sort(['id' => SORT_ASC])
			->getCollection(index: $index);

	}

	public static function getAllByElements(\Collection $cInvoice, \Collection $cSale, \Collection $cInvoicing): \Collection {

		$selection = Payment::getSelection() + [
			'cashflow' => ['id', 'memo', 'amount', 'account' => ['accountNumber']],
			'methodWallet' => ['amount', 'source'],
		];

		if($cInvoice->empty()) {

			$cPaymentInvoice = new \Collection();

		} else {

			$cPaymentInvoice = Payment::model()
				->select($selection)
				->where(fn() => 'm1.invoice IN ('.join(', ', $cInvoice->getIds()).')', if: $cInvoice->notEmpty())
				->sort(['id' => SORT_ASC])
				->getCollection(index: ['invoice', 'id']);

		}

		if($cSale->empty()) {

			$cPaymentSale = new \Collection();

		} else {

			$cPaymentSale = Payment::model()
				->select($selection)
				->where(fn() => 'm1.sale IN ('.join(', ', $cSale->getIds()).')', if: $cSale->notEmpty())
				->sort(['id' => SORT_ASC])
				->getCollection(index: ['sale', 'id']);

		}

		if($cInvoicing->empty()) {

			$cPaymentInvoicing = new \Collection();

		} else {

			$cPaymentInvoicing = Payment::model()
				->select($selection)
				->whereStructure(\structure\Structure::getConnected())
				->where(fn() => 'm1.invoicing IN ('.join(', ', $cInvoicing->getIds()).')', if: $cInvoicing->notEmpty())
				->sort(['id' => SORT_ASC])
				->getCollection(index: ['invoicing', 'id']);

		}

		return new \Collection([
			Payment::INVOICE => $cPaymentInvoice,
			Payment::SALE => $cPaymentSale,
			Payment::INVOICING => $cPaymentInvoicing,
		]);

	}

	public static function getNotPaid(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): Payment {

		if($e instanceof \invoicing\Invoicing) {
			Payment::model()->whereStructure(\structure\Structure::getConnected());
		}

		return Payment::model()
			->select(Payment::getSelection())
			->whereSale($e, if: $e instanceof \selling\Sale)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
			->whereStatus(Payment::NOT_PAID)
			->get();

	}

	public static function getByMethod(\selling\Sale|\selling\Invoice $e, \payment\Method $eMethod): Payment {

		return Payment::model()
			->select(Payment::getSelection())
			->whereSale($e, if: $e instanceof \selling\Sale)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->whereMethod($eMethod)
			->sort(['createdAt' => SORT_DESC])
			->get();
	}

	public static function delegateBySale(): PaymentModel {

		return Payment::model()
			->select(Payment::getSelection() + PaymentMarketLib::selectSales() + OnlineRefundLib::selectCharge() + TerminalLib::selectCheckout())
			->sort(['id' => SORT_ASC])
			->delegateCollection('sale', 'id');

	}

	public static function delegateByInvoice(): PaymentModel {

		return Payment::model()
			->select(Payment::getSelection() + OnlineRefundLib::selectCharge() + TerminalLib::selectCheckout())
			->sort(['id' => SORT_ASC])
			->delegateCollection('invoice', 'id');

	}

	public static function delegateByFinalInvoice(): PaymentModel {

		return Payment::model()
			->select(Payment::getSelection() + OnlineRefundLib::selectCharge() + TerminalLib::selectCheckout())
			->sort(['id' => SORT_ASC])
			->delegateCollection('invoiceFinal', 'id');

	}

	public static function delegateByInvoicing(): PaymentModel {

		return Payment::model()
			->select(Payment::getSelection())
			->whereStructure(\structure\Structure::getConnected())
			->sort(['id' => SORT_ASC])
			->delegateCollection('invoicing', 'id');

	}

	/**
	 * Ajoute un paiement
	 * Si les modes de règlement sont fournis, ils doivent être garantis par une transaction
	 */
	public static function createForTransaction(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment): void {

		if($e instanceof \selling\Sale or $e instanceof \selling\Invoice) {

			$e->expects(['structure', 'customer']);

			$ePayment->merge([
				'customer' => $e['customer'],
				'structure' => $e['structure'],
			]);

		}

		if($e instanceof \selling\Sale) {

			$ePayment['sale'] = $e;
			$ePayment['source'] = Payment::SALE;

		} else if($e instanceof \selling\Invoice) {

			switch($e['profile']) {

				case \selling\Invoice::FINAL :

					$ePayment['invoice'] = $e;
					$ePayment['invoiceProfile'] = Payment::FINAL;
					$ePayment['invoiceFinal'] = $e;

					if(count($e['sales']) === 1) {
						$ePayment['sale'] = new \selling\Sale(['id' => first($e['sales'])]);
					} else {
						$ePayment['sale'] = new \selling\Sale();
					}

					break;

				case \selling\Invoice::DEPOSIT :
					throw new \UnsupportedException();

			}

			$ePayment['source'] = Payment::INVOICE;

		} else if($e instanceof \invoicing\Invoicing) {

			$eStructure = \structure\Structure::getConnected();

			$ePayment->merge([
				'customer' => $e['invoice']->notEmpty() ? $e['invoice']['customer'] : new \selling\Customer(),
				'structure' => $eStructure,
			]);

			$ePayment['invoicing'] = $e;
			$ePayment['source'] = Payment::INVOICING;

			// La vente de sa facture, comme la garde un règlement que l'envoi a porté sur la facture électronique
			// (`associateInvoicing()`) : un abonnement compte ses règlements et ses remboursements par elle
			// (`\pass\PaymentLib::getPaid()`, `getCreditNotes()`), quelle que soit la voie qui les note
			$ePayment['sale'] = self::getSaleSettled($e);

		}

		PaymentLib::create($ePayment);

	}

	public static function createCollectionForTransaction(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment): void {

		foreach($cPayment as $ePayment) {
			self::createForTransaction($e, $ePayment);
		}

	}

	/**
	 * `$state` est l'empreinte que l'appelant a lue avant `prepare()` (`getState()`) : relue sous le verrou de l'élément,
	 * une empreinte changée dit qu'un autre remplacement est passé entre-temps, et rien ne s'écrit.
	 */
	public static function replaceCollection(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment, array $updateAdditional = [], ?string $state = NULL): void {

		$cPayment->expects([
			'method', 'amountIncludingVat', 'status'
		]);

		if(
			$e instanceof \selling\Invoice and
			$e['profile'] === \selling\Invoice::DEPOSIT
		) {
			throw new \UnsupportedException();
		}

		if($e instanceof \invoicing\Invoicing) {
			$eStructure = \structure\Structure::getConnected();
		} else {
			$eStructure = $e['structure'];
		}

		$ePass = \pass\PassLib::getBySale(self::getSaleSettled($e, FALSE));

		Payment::model()->beginTransaction();

			self::lockPassSubscription($e, $ePass);

			if(
				$e instanceof \invoicing\Invoicing === FALSE and
				TerminalLib::checkNotSentByElement($e) === FALSE
			) {
				Payment::model()->commit();
				return;
			}

			if(
				$state !== NULL and
				self::getState($e, forUpdate: TRUE) !== $state
			) {
				Payment::fail('concurrent');
				Payment::model()->commit();
				return;
			}

			if(
				in_array('externalId', $updateAdditional, TRUE) and
				self::checkExternalIdsFree($eStructure, $cPayment) === FALSE
			) {
				Payment::model()->commit();
				return;
			}

			// On maintient une liste des paiements à mettre à jour
			$cPaymentCurrent = PaymentTransactionLib::getAll($e, index: 'id');
			$cPaymentToDelete = $cPaymentCurrent->find(fn($ePayment) => $ePayment->acceptReplace());

			// La garde de `prepare()` rejouée sous le verrou : un appelant sans `$state` a pu la juger sur des règlements
			// qu'un autre remplacement a changés depuis
			$eSalePass = self::getPassSale($e);

			if(
				$eSalePass->notEmpty() and
				self::isPartial($eSalePass, $cPayment, $cPaymentCurrent->find(fn(Payment $ePayment) => $ePayment->acceptReplace() === FALSE), self::getPaidElsewhere($e, $eSalePass))
			) {
				Payment::fail(self::getPassFail($eSalePass));
				Payment::model()->commit();
				return;
			}

			// L'écran et l'API, seuls à passer `$state`, ne défont pas un choix du trop-perçu que la comptabilité a déjà
			// écrit. Les autres appelants ne peuvent pas refuser : `OverpaidLib::reset()` laisse alors le choix figé
			if(
				$state !== NULL and
				$e instanceof \invoicing\Invoicing === FALSE and
				OverpaidLib::acceptPayments($e, $cPaymentCurrent->find(fn(Payment $ePayment) => $ePayment->acceptReplace() === FALSE), $cPayment) === FALSE
			) {
				Payment::fail('overpaidAllocationFrozen');
				Payment::model()->commit();
				return;
			}

			PaymentTransactionLib::withRecalculate(FALSE);

			if($cPayment->notEmpty()) {

					foreach($cPayment as $ePayment) {

						if($ePayment->exists()) {

							// Un règlement se juge tel que la base le porte, où `$cPaymentToDelete` l'a lu : `prepare()` peut
							// rattacher une carte SumUp déclarée payée à sa transaction, ce qui la fige une fois écrite
							if($cPaymentToDelete->offsetExists($ePayment['id']) === FALSE) {
								throw new \UnsupportedException();
							}

							// Propriétés nécessaires pour la mise à jour
							if($e instanceof \selling\Sale) {
								$ePayment['sale'] = $e;
							} else if($e instanceof \selling\Invoice) {
								$ePayment['invoice'] = $e;
							} else if($e instanceof \invoicing\Invoicing) {
								$ePayment['invoicing'] = $e;
								$ePayment['updatable'] = FALSE;
								$updateAdditional[] = 'updatable';
							}

							$cPaymentToDelete->offsetUnset($ePayment['id']);

							PaymentLib::update($ePayment, array_merge(['method', 'amountIncludingVat', 'status', 'paidAt'], $updateAdditional));

						} else {
							self::createForTransaction($e, $ePayment);
						}

						self::notify('paymentReplaced', $e, $ePayment);

					}

			}

			if($cPaymentToDelete->notEmpty()) {

				self::notify('paymentsRemoved', $eStructure, $e, $cPaymentToDelete);

				PaymentLib::deleteCollection($e, $cPaymentToDelete);

			}

			PaymentTransactionLib::withRecalculate(TRUE);

			PaymentTransactionLib::recalculate($e);

			self::notify('paymentsReplaced', $eStructure, $e);

		Payment::model()->commit();

	}

	/**
	 * Une transaction SumUp ne paie qu'un règlement (`externalId` est unique) : celle qu'un autre enregistrement a prise
	 * depuis la recherche de `prepare()` se refuse sur sa ligne, avant toute écriture. Les enregistrements d'une même
	 * structure passent un par un sous le verrou de son compte SumUp, pour que le second lise l'écriture du premier au
	 * lieu de buter sur l'index unique, ce qui lèverait une exception au milieu des écritures.
	 *
	 * Les règlements portent `externalId` quand l'appelant demande de l'écrire (`$updateAdditional`).
	 */
	private static function checkExternalIdsFree(\structure\Structure $eStructure, \Collection $cPayment): bool {

		$cPaymentExternal = $cPayment->find(fn(Payment $ePayment) => $ePayment['externalId'] !== NULL);

		if($cPaymentExternal->empty()) {
			return TRUE;
		}

		TerminalLib::lockAccount($eStructure);

		$paymentsWritten = $cPaymentExternal->find(fn(Payment $ePayment) => $ePayment->exists())->getIds();

		$externalIdsTaken = Payment::model()
			->whereExternalId('IN', $cPaymentExternal->getColumn('externalId'))
			->whereId('NOT IN', $paymentsWritten, if: $paymentsWritten !== [])
			->getColumn('externalId');

		foreach($cPaymentExternal as $ePayment) {

			if(in_array($ePayment['externalId'], $externalIdsTaken, TRUE)) {
				\Fail::log('Payment::externalId.notFound', wrapper: 'payment['.$ePayment['position'].']');
			}

		}

		return ($externalIdsTaken === []);

	}

	public static function updateCashflow(Payment $ePayment, \bank\Cashflow $eCashflow, bool $updatable = TRUE): void {

		$ePayment->expects(['closed', 'locked', 'cash', 'invoicing']);

		$ePayment['cashflow'] = $eCashflow;
		$properties = ['cashflow'];

		$ePayment->expects(['source', 'sale', 'invoice', 'invoicing']);

		$eElement = match($ePayment['source']) {
			Payment::SALE => $ePayment['sale'],
			Payment::INVOICE => $ePayment['invoice'],
			Payment::INVOICING => $ePayment['invoicing'],
			Payment::WALLET => new \selling\Sale(),
		};

		$ePass = $eElement->empty() ? new \pass\Pass() : \pass\PassLib::getBySale(self::getSaleSettled($eElement, FALSE));

		Payment::model()->beginTransaction();

		// `PaymentLib::update()` n'accepte d'écrire sur un règlement clos ou verrouillé que le seul
		// rattachement bancaire, et sort sans rien dire dès qu'une autre propriété l'accompagne :
		// une propriété de plus ici ferait donc perdre le rattachement lui-même.
		if($ePayment['closed'] === FALSE and $ePayment['locked'] === FALSE) {

			// Le verrou de la souscription, pris avant tout règlement, dans l'ordre de `replaceCollection()` : verrouiller
			// le règlement d'abord ferait attendre deux gestes l'un sur l'autre
			if($eElement->notEmpty()) {
				self::lockPassSubscription($eElement, $ePass);
			}

			// Le règlement passe payé à son montant : une ligne non payée d'une souscription d'abonnement ne la règle pas
			// en partie
			if(self::acceptPaidAmount($ePayment) === FALSE) {
				Payment::model()->commit();
				throw new \FailAction('payment\Payment::'.self::getPassFail(self::getPassSale($eElement)));
			}

			$ePayment['status'] = Payment::PAID;
			$properties[] = 'status';

			if($eCashflow->notEmpty()) {

				$ePayment['paidAt'] = $eCashflow['date'];
				$ePayment['updatable'] = FALSE;

				$properties[] = 'paidAt';
				$properties[] = 'updatable';

			} else if($ePayment['cash']->empty() and $ePayment['invoicing']->empty()) {

				// Le cahier de caisse (cash\TransactionLib) et la facture électronique (replaceCollection())
				// figent aussi le règlement, pour leur compte : détacher de la banque ne les libère pas
				$ePayment['updatable'] = $updatable;
				$properties[] = 'updatable';

			}

		}

		PaymentLib::update($ePayment, $properties);

		Payment::model()->commit();

	}

	/**
	 * Découpe le règlement payé d'une vente en autant de règlements du même mode que de montants, dans leur
	 * ordre : le premier reste le règlement lui-même, les suivants naissent à sa date. Leur somme est celle du
	 * règlement, la vente reste donc réglée de même. Une vente scellée se signe de nouveau, sa signature portant
	 * le montant de chaque règlement (`\selling\SaleLib::getSignatureData()`).
	 *
	 * L'appelant a relu le règlement sous verrou et l'a trouvé libre : ni rattaché, ni clos, ni verrouillé, ni
	 * écrit en comptabilité, ni transmis à la plateforme agréée.
	 *
	 * @param float[] $amounts
	 * @return \Collection Les règlements dans l'ordre des montants
	 */
	public static function split(\selling\Sale $eSale, Payment $ePayment, array $amounts): \Collection {

		$ePayment->expects(['source', 'sale', 'method', 'amountIncludingVat', 'status', 'paidAt', 'closed', 'locked', 'accountingHash', 'partnerId']);

		if(
			count($amounts) < 2 or
			min($amounts) <= 0.0 or
			round(array_sum($amounts), 2) !== round($ePayment['amountIncludingVat'], 2) or
			$ePayment['source'] !== Payment::SALE or
			$ePayment['sale']->is($eSale) === FALSE or
			$ePayment['status'] !== Payment::PAID or
			$ePayment->acceptReconciliate() === FALSE or
			$ePayment['closed'] or
			$ePayment['locked'] or
			$ePayment['accountingHash'] !== NULL or
			$ePayment['partnerId'] !== NULL
		) {
			throw new \UnsupportedException();
		}

		$cPayment = new \Collection();

		Payment::model()->beginTransaction();

			self::withRecalculate(FALSE);

				$ePayment['amountIncludingVat'] = round(array_shift($amounts), 2);
				PaymentLib::update($ePayment, ['amountIncludingVat']);

				$cPayment[] = $ePayment;

				foreach($amounts as $amount) {

					$ePaymentSplit = new Payment([
						'method' => $ePayment['method'],
						'amountIncludingVat' => round($amount, 2),
						'status' => Payment::PAID,
						'paidAt' => $ePayment['paidAt'],
					]);

					self::createForTransaction($eSale, $ePaymentSplit);

					$cPayment[] = $ePaymentSplit;

				}

			self::withRecalculate(TRUE);

			self::recalculate($eSale);

			if($eSale['secured']) {
				\selling\SaleLib::sign(\selling\SaleLib::getById($eSale['id']));
			}

		Payment::model()->commit();

		return $cPayment;

	}

	/**
	 * Ajoute des règlements, qui remplacent le règlement non payé de l'élément.
	 *
	 * Un règlement partiel d'une souscription d'abonnement est refusé (`acceptPaidWith()`), sauf quand le prestataire a
	 * déjà encaissé le montant de lui-même (`$collected`) : le paiement d'un lien (`LinkLib::paymentSucceed()`) et le
	 * rejeu d'une transaction du TPE (`\sumup\ReaderCheckoutLib`). Le refuser laisserait l'argent chez le prestataire
	 * sans règlement, et le webhook ou le rejeu reviendrait sans fin. Ces deux voies sont gardées en amont : le lien
	 * d'une souscription porte tout le reste dû (`Link::amountIncludingVat`), et le montant envoyé au TPE aussi, par le
	 * formulaire (`prepare()`) comme par le panneau « Encaisser au TPE » (`\sumup\ReaderCheckout::amount`). Le cahier
	 * de caisse n'en profite pas : c'est l'utilisateur qui y attribue une transaction à un document, et la refuser la
	 * laisse en attente (`\cash\TransactionLib::reconciliateWithElement()`).
	 */
	public static function addCollection(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment, bool $collected = FALSE): void {

		if($cPayment->empty()) {
			return;
		}

		$cPayment->expects([
			'method', 'amountIncludingVat', 'status'
		]);

		$ePass = \pass\PassLib::getBySale(self::getSaleSettled($e, FALSE));

		Payment::model()->beginTransaction();

			self::lockPassSubscription($e, $ePass);

			// Sous le verrou : deux ajouts simultanés, un lien et le cahier de caisse, se jugent chacun sur le réglé de l'autre
			if(
				$collected === FALSE and
				self::acceptPaidWith($e, $cPayment) === FALSE
			) {
				// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
				Payment::model()->commit();
				throw new \FailAction('payment\Payment::'.self::getPassFail(self::getPassSale($e)));
			}

			PaymentTransactionLib::withRecalculate(FALSE);

				$ePaymentNotPaid = self::getNotPaid($e);

				if($ePaymentNotPaid->notEmpty()) {
					PaymentLib::deleteInternal($ePaymentNotPaid);
				}

				foreach($cPayment as $ePayment) {
					self::createForTransaction($e, $ePayment);
				}

			PaymentTransactionLib::withRecalculate(TRUE);

			PaymentTransactionLib::recalculate($e);

		Payment::model()->commit();

	}

	public static function updateNotPaidMethod(\selling\Sale|\selling\Invoice $e, \payment\Method $eMethod): void {

		if($eMethod->acceptManualUpdate() === FALSE) {
			throw new \UnsupportedException();
		}

		if(
			$e['paymentStatus'] === \selling\Sale::PAID or
			$e['paymentStatus'] === \selling\Sale::PARTIAL_PAID or
			$e['paymentStatus'] === \selling\Sale::OVERPAID
		) {
			return;
		}

		if($e['paymentStatus'] === \selling\Sale::NEVER_PAID) {

			self::reset($e, NULL);

		} else {

			if($eMethod->empty()) {
				self::deleteAll($e);
			} else {

				$cPayment = new \Collection([
					new Payment([
						'method' => $eMethod,
						'status' => Payment::NOT_PAID,
						'paidAt' => NULL,
						'amountIncludingVat' => NULL,
					])
				]);

				self::replaceCollection($e, $cPayment);

			}

		}

	}

	/**
	 * « Marquer payé » sur une carte SumUp d'une structure reliée à SumUp cherche sa transaction comme le formulaire
	 * (`prepare()`), avant la transaction SQL de `updatePaid()` : SumUp ne fait attendre aucun verrou. Rend la
	 * transaction à rattacher, un tableau vide quand il n'y a rien à chercher, et NULL quand le règlement ne se marque
	 * pas payé : aucune transaction libre, ou plusieurs, entre lesquelles le formulaire des règlements fait choisir.
	 * La transaction se cherche au jour du paiement, aujourd'hui sauf quand le geste groupé en indique un autre.
	 */
	public static function searchPaid(\selling\Sale|\selling\Invoice $e, ?string $paidAt = NULL): ?array {

		$ePayment = self::getNotPaid($e);

		if(
			$ePayment->empty() or
			$ePayment['method']->empty() or
			$ePayment['method']['fqn'] !== MethodLib::SUMUP_CARD
		) {
			return [];
		}

		if(TerminalLib::acceptTransactions($e['structure']) === FALSE) {
			return [];
		}

		$e->model()
			->select('paymentAmount', 'priceIncludingVat')
			->get($e);

		$amount = round($e['priceIncludingVat'] - $e['paymentAmount'], 2);

		if($amount <= 0.0) {
			return [];
		}

		$transactions = TerminalLib::getFreeTransactions($e['structure'], $amount, $paidAt ?? \Clock::date());

		if($transactions === NULL) {
			$e::fail('paymentTerminalUnreachable', [$e]);
			return NULL;
		}

		if($transactions === []) {
			$e::fail('paymentTerminalNotFound', [$e]);
			return NULL;
		}

		if(count($transactions) > 1) {
			$e::fail('paymentTerminalChoose', [$e]);
			return NULL;
		}

		return $transactions[0];

	}

	/**
	 * `$transaction` est celle que `searchPaid()` a trouvée : le règlement relu sous le verrou doit toujours en avoir le
	 * montant, et elle ne doit pas avoir été prise entre-temps, sous le verrou du compte SumUp comme au formulaire
	 * (`checkExternalIdsFree()`). Le règlement est daté de `$paidAt`, aujourd'hui quand il n'est pas donné.
	 */
	public static function updatePaid(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, array $transaction = [], ?string $paidAt = NULL): void {

		$ePass = \pass\PassLib::getBySale(self::getSaleSettled($e, FALSE));

		Payment::model()->beginTransaction();

			self::lockPassSubscription($e, $ePass);

			if(
				$e instanceof \invoicing\Invoicing === FALSE and
				TerminalLib::checkNotSentByElement($e) === FALSE
			) {
				Payment::model()->commit();
				return;
			}

			$ePayment = self::getNotPaid($e);

			// Seul Stripe dit payée une carte en ligne (décidé le 2026-12-02), comme au formulaire des règlements (`prepare()`)
			if(
				$ePayment->notEmpty() and
				$ePayment['method']->notEmpty() and
				$ePayment['method']->isOnline()
			) {
				Payment::fail('method.online', [$e], wrapper: 'ids');
				Payment::model()->commit();
				return;
			}

			if($ePayment->notEmpty()) {

				$e->model()
					->select('paymentAmount', 'priceIncludingVat')
					->get($e);

				$ePayment['amountIncludingVat'] = ($e['priceIncludingVat'] - $e['paymentAmount']);
				$ePayment['status'] = Payment::PAID;
				$ePayment['paidAt'] = $paidAt ?? \Clock::date();

				$properties = ['amountIncludingVat', 'status', 'paidAt'];

				if($transaction !== []) {

					TerminalLib::lockAccount($e['structure']);

					if(
						$ePayment['method']['fqn'] !== MethodLib::SUMUP_CARD or
						round($ePayment['amountIncludingVat'], 2) !== round($transaction['amount'], 2) or
						Payment::model()
							->whereExternalId($transaction['paymentExternalId'])
							->exists()
					) {
						$e::fail('paymentTerminalNotFound', [$e]);
						Payment::model()->commit();
						return;
					}

					$ePayment['externalId'] = $transaction['paymentExternalId'];
					$properties[] = 'externalId';

				}

				if($e instanceof \selling\Sale) {
					$ePayment['sale'] = $e;
				} else if($e instanceof \selling\Invoice) {
					$ePayment['invoice'] = $e;
				} else if($e instanceof \invoicing\Invoicing) {
					$ePayment['invoicing'] = $e;
				}

				PaymentLib::update($ePayment, $properties);

			}

		Payment::model()->commit();

	}

	public static function updateNeverPaid(\selling\Sale|\selling\Invoice $e): void {

		Payment::model()->beginTransaction();

			if(TerminalLib::checkNotSentByElement($e) === FALSE) {
				Payment::model()->commit();
				return;
			}

			self::deleteAll($e, recalculate: FALSE);
			self::reset($e, \selling\Sale::NEVER_PAID);

		Payment::model()->commit();

	}

	public static function updateCustomer(\selling\Sale|\selling\Invoice $e, \selling\Customer $eCustomer): void {

		Payment::model()
			->whereSale($e, if: $e instanceof \selling\Sale)
			->whereInvoice($e, if: $e instanceof \selling\Invoice)
			->update([
				'customer' => $eCustomer,
			]);

	}

	public static function deleteAll(\selling\Sale|\selling\Invoice $e, bool $recalculate = TRUE): void {

		$e->expects(['id']);

		Payment::model()->beginTransaction();

			if(TerminalLib::checkNotSentByElement($e) === FALSE) {
				Payment::model()->commit();
				return;
			}

			// On expire toutes les sessions paiement en ligne
			$cPayment = self::getAll($e)->find(fn($ePayment) => $ePayment->acceptDelete());

			if($cPayment->empty()) {
				Payment::model()->commit();
				return;
			}

			PaymentTransactionLib::withRecalculate(FALSE);

			foreach($cPayment as $ePayment) {

				// Besoin de reporter les propriétés pour la suppression
				if($e instanceof \selling\Sale) {
					$ePayment['sale'] = $e;
				} else if($e instanceof \selling\Invoice) {
					$ePayment['invoice'] = $e;
				}


				if(
					$ePayment['status'] === Payment::NOT_PAID and
					$ePayment['onlineCheckoutId'] !== NULL
				) {
					PaymentOnlineLib::closeCheckout($ePayment);
				}

			}

			PaymentLib::deleteCollection($e, $cPayment);

			PaymentTransactionLib::withRecalculate(TRUE);

			if($recalculate) {
				PaymentTransactionLib::recalculate($e);
			}

		Payment::model()->commit();

	}

	public static function closeAll(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): void {

		$e->expects(['id']);

		Payment::model()->beginTransaction();

			PaymentTransactionLib::withRecalculate(FALSE);

			if($e instanceof \invoicing\Invoicing) {
				Payment::model()->whereStructure(\structure\Structure::getConnected());
			}

			Payment::model()
				->whereSale($e, if: $e instanceof \selling\Sale)
				->whereInvoice($e, if: $e instanceof \selling\Invoice)
				->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
				->update([
					'closed' => TRUE,
					'closedAt' => new \Sql('NOW()'),
				]);

			PaymentTransactionLib::withRecalculate(TRUE);

		Payment::model()->commit();

	}

	/**
	 * Enregistre le règlement d'une facture électronique que son émetteur annonce encaissée.
	 *
	 * Le moyen de paiement (BT-81) est facultatif dans la norme, y compris sur une facture réglée :
	 * sans lui, il n'y a pas de mode de règlement à écrire, et le paiement se saisit au rapprochement
	 * bancaire. Le paiement créé ne porte ni cashflow ni cash, il reste donc à rapprocher.
	 *
	 * Il porte ce que les règlements saisis doivent atteindre (`getRequiredAmount()`), contre quoi
	 * `recalculate()` les juge : sans l'acompte d'une facture reçue avec reste dû, et ce qu'une facture
	 * arrivée réglée déclare réglé plutôt que son net.
	 */
	public static function createFromInvoicing(\invoicing\Invoicing $eInvoicing, \structure\Structure $eStructure, string $methodFqn): bool {

		$eInvoicing->expects([
			'direction', 'priceIncludingVat', 'netPriceIncludingVat', 'amountDueForPayment', 'paymentDepositAmount', 'pdpPaidAt'
		]);

		// La facture peut déjà porter le règlement que son utilisateur a saisi : le sien fait foi. Le
		// règlement prévu à la réception, non payé, ne compte pas : addCollection() le remplace.
		// La structure borne la recherche : les factures sont numérotées par base, donc un même
		// invoicing.id désigne une facture différente dans chaque structure.
		$alreadyPaid = Payment::model()
			->whereStructure($eStructure)
			->whereInvoicing($eInvoicing)
			->whereStatus('!=', Payment::NOT_PAID)
			->count();

		if($alreadyPaid > 0) {
			return FALSE;
		}

		$eMethod = self::getMethodForInvoicing($eStructure, $methodFqn);

		if($eMethod->empty()) {
			return FALSE;
		}

		$ePayment = new Payment([
			'method' => $eMethod,
			'status' => Payment::PAID,
			'amountIncludingVat' => $eInvoicing->getRequiredAmount(),
			'paidAt' => $eInvoicing['pdpPaidAt'],
		]);

		self::addCollection($eInvoicing, new \Collection([$ePayment]));

		return TRUE;

	}

	/**
	 * Enregistre le moyen de paiement qu'une facture reçue annonce (BT-81), en règlement non payé.
	 * Rien n'est fait si la facture porte déjà un règlement, quel qu'il soit. Rend TRUE quand le règlement est écrit.
	 */
	public static function createNotPaidFromInvoicing(\invoicing\Invoicing $eInvoicing, \structure\Structure $eStructure, string $methodFqn): bool {

		$hasPayment = Payment::model()
			->whereStructure($eStructure)
			->whereInvoicing($eInvoicing)
			->exists();

		if($hasPayment) {
			return FALSE;
		}

		$eMethod = self::getMethodForInvoicing($eStructure, $methodFqn);

		if($eMethod->empty()) {
			return FALSE;
		}

		self::createForTransaction($eInvoicing, new Payment([
			'method' => $eMethod,
			'status' => Payment::NOT_PAID,
		]));

		return TRUE;

	}

	// Inactifs compris : la facture dit comment elle se règle, pas ce que la structure propose
	private static function getMethodForInvoicing(\structure\Structure $eStructure, string $methodFqn): Method {

		return MethodLib::getByStructure($eStructure, online: NULL, onlyActive: FALSE)
			->find(fn(Method $e) => $e['fqn'] === $methodFqn, limit: 1, default: new Method());

	}

	public static function associateInvoicing(\invoicing\Invoicing $eInvoicing): void {

		$eInvoicing->expects([
			'invoice'
		]);

		Payment::model()
			->whereInvoice($eInvoicing['invoice'])
			->update([
				'source' => Payment::INVOICING,
				'invoicing' => $eInvoicing
			]);

	}

	public static function associateFinalInvoice(\selling\Invoice $eInvoice): void {

		$eInvoice->expects([
			'sales',
			'cSale'
		]);

		$cSale = $eInvoice['cSale'];
		$nSale = $eInvoice['cSale']->count();

		if($nSale !== count($eInvoice['sales'])) {

			throw new \IntegrityException('Mismatch sale number', [
				'expected' => $nSale,
				'found' => count($eInvoice['sales']),
			]);

		}

		Payment::model()->beginTransaction();

			// On garde les paiements de la vente
			if($nSale === 1) {

				Payment::model()
					->whereSale('IN', $eInvoice['sales'])
					->whereSource(Payment::SALE)
					->update([
						'source' => Payment::INVOICE,
						'invoiceProfile' => Payment::FINAL,
						'invoice' => $eInvoice,
						'invoiceFinal' => $eInvoice
					]);

				Payment::model()
					->whereSale('IN', $eInvoice['sales'])
					->whereSource(Payment::INVOICE)
					->whereInvoiceProfile(Payment::DEPOSIT)
					->update([
						'invoiceFinal' => $eInvoice
					]);

				self::recalculate($eInvoice);

			}
			// On crée des paiements spécifiques à la facture
			else {

				$cPayment = $cSale->first()['cPayment'];

				if($cPayment->count() > 1) {
					throw new \IntegrityException('Only one payment expected', [
						'found' => $cPayment->count()
					]);
				}

				$cPayment->setColumn('customer', $eInvoice['customer']);

				$cPaymentCopy = new \Collection();

				foreach($cPayment as $ePayment) {
					$cPaymentCopy[] = $ePayment
						->getCopy(['method', 'status', 'amountIncludingVat', 'paidAt', 'closed', 'closedAt', 'methodWallet', 'updatable', 'cashflow'])
						->setVirtual(TRUE);
				}

				self::createCollectionForTransaction($eInvoice, $cPaymentCopy);

			}

		Payment::model()->commit();

	}

	public static function dissociateFinalInvoice(\selling\Invoice $eInvoice): void {

		$eInvoice->expects(['sales']);

		$nSale = count($eInvoice['sales']);

		Payment::model()->beginTransaction();

			if($nSale === 1) {

				Payment::model()
					->whereSale('IN', $eInvoice['sales'])
					->whereSource(Payment::INVOICE)
					->whereInvoiceProfile(Payment::FINAL)
					->update([
						'source' => Payment::SALE,
						'invoiceProfile' => NULL,
						'invoice' => new \selling\Invoice(),
						'invoiceFinal' => new \selling\Invoice(),
					]);

				Payment::model()
					->whereSale('IN', $eInvoice['sales'])
					->whereSource(Payment::INVOICE)
					->whereInvoiceProfile(Payment::DEPOSIT)
					->update([
						'invoiceFinal' => new \selling\Invoice(),
					]);

			} else {

				self::deleteAll($eInvoice, recalculate: FALSE);

			}

		Payment::model()->commit();
	}

	public static function associateDepositInvoice(\selling\Invoice $eInvoice): void {

		$eInvoice->expects([
			'depositPayment'
		]);

		Payment::model()
			->update($eInvoice['depositPayment'], [
				'source' => Payment::INVOICE,
				'invoiceProfile' => Payment::DEPOSIT,
				'invoice' => $eInvoice
			]);

		PaymentLib::close($eInvoice['depositPayment']);

		self::recalculate($eInvoice);

	}

	public static function dissociateDepositInvoice(\selling\Invoice $eInvoice): void {

		$eInvoice->expects([
			'depositPayment'
		]);

		Payment::model()
			->update($eInvoice['depositPayment'], [
				'source' => Payment::SALE,
				'invoiceProfile' => NULL,
				'invoice' => new \selling\Invoice()
			]);

	}

	/**
	 * Le reste à payer d'une vente ou d'une facture, calculé sans rien lire d'un prestataire. Celui d'une facture se
	 * lit net de ses acomptes, comme son état de paiement (`recalculate()`).
	 */
	public static function getOwedByElement(\selling\Sale|\selling\Invoice $eElement): float {

		// Une vente sans article n'a pas de prix, et rien à encaisser
		$required = ($eElement instanceof \selling\Invoice) ? $eElement['netPriceIncludingVat'] : ($eElement['priceIncludingVat'] ?? 0.0);

		return round($required - ($eElement['paymentAmount'] ?? 0.0), 2);

	}

	public static function withRecalculate(bool $recalculate): void {
		self::$recalculate = $recalculate;
	}

	public static function recalculate(\selling\Sale|\selling\Invoice|\payment\Wallet|\invoicing\Invoicing $e, ?\Collection $cPayment = NULL): void {

		if(self::$recalculate === FALSE) {
			return;
		}

		if($e instanceof \selling\Sale) {

			$e->expects([
				'profile',
				'secured', 'closed'
			]);

			\selling\Sale::model()
				->select('priceIncludingVat', 'paymentStatus', 'overpaidAllocation')
				->get($e);

			$requiredAmount = $e['priceIncludingVat'];

		} else if($e instanceof \selling\Invoice) {

			$e->expects([
				'profile', 'sales'
			]);

			\selling\Invoice::model()
				->select('netPriceIncludingVat', 'paymentStatus', 'overpaidAllocation')
				->get($e);

			$requiredAmount = $e['netPriceIncludingVat'];

		} else if($e instanceof \invoicing\Invoicing) {

			$e->expects([
				'invoice'
			]);

			\invoicing\Invoicing::model()
				->select('direction', 'priceIncludingVat', 'netPriceIncludingVat', 'amountDueForPayment', 'paymentDepositAmount', 'paymentStatus')
				->get($e);

			// Une facture reçue avec acompte est soldée par un règlement de son reste dû
			$requiredAmount = $e->getRequiredAmount();

		} else {
			return;
		}

		$cPayment ??= self::getAll($e);

		if($cPayment->empty()) {

			// Pas de mode de règlement, on replace la vente à l'état NULL
			if($e['paymentStatus'] !== NULL) {

				self::reset($e, NULL);

			}

			if($e instanceof \invoicing\Invoicing) {
				self::recalculateInvoiceByInvoicing($e);
			} else {
				self::recalculateOverpaid($e);
			}

			return;

		}

		$paidAmount = NULL;
		$paidAt = NULL;

		$paid = 0;
		$notPaid = 0;
		$failed = 0;

		foreach($cPayment as $ePayment) {

			switch($ePayment['status']) {

				case Payment::PAID :

					$paidAmount ??= 0.0;
					$paidAmount += $ePayment['amountIncludingVat'];

					$paidAt ??= $ePayment['paidAt'];
					$paidAt = max($ePayment['paidAt'], $paidAt);

					$paid++;
					break;

				case Payment::NOT_PAID :
					$notPaid++;
					break;

				case Payment::FAILED :
					$failed++;
					break;

			}

		}

		// Cas impossible sauf en cas de bug technique
		if(
			(
				$e instanceof \selling\Invoice or
				($e instanceof \selling\Sale and $e['profile'] !== \selling\Sale::SALE_MARKET)
			) and
			$notPaid >= 2
		) {
			throw new \Exception('Too many not paid payment methods for '.$e->getModule().' '.$e['id']);
		}

		if($paidAmount !== NULL) {
			$paidAmount = round($paidAmount, 2);
		}

		// Un avoir se règle en négatif : les montants se comparent dans le sens du document, et un avoir remboursé en
		// partie est payé partiellement, pas trop-perçu (même sens que `\preaccounting\RatioTransactionLib::isOverpaid()`)
		$sign = ($requiredAmount < 0.0) ? -1 : 1;

		if($paid === 0) {
			$e['paymentStatus'] = ($failed > 0) ? \selling\Sale::FAILED : \selling\Sale::NOT_PAID;
		} else if($paidAmount === 0.0 and $requiredAmount * $sign > 0) {
			$e['paymentStatus'] = \selling\Sale::NOT_PAID;
			$paidAmount = NULL;
			$paidAt = NULL;
		} else {

			if($paidAmount * $sign < $requiredAmount * $sign) {
				$e['paymentStatus'] = \selling\Sale::PARTIAL_PAID;
			} else if($paidAmount * $sign > $requiredAmount * $sign) {
				$e['paymentStatus'] = \selling\Sale::OVERPAID;
			} else {
				$e['paymentStatus'] = \selling\Sale::PAID;
			}

		}

		if(
			$failed > 0 and
			($paid > 0 or $notPaid > 0)
		) {

			PaymentLib::deleteFailed($e);

		}

		$e['paymentAmount'] = $paidAmount;
		$e['paidAt'] = $paidAt;

		$properties = ['paymentStatus', 'paymentAmount', 'paidAt'];

		if($e instanceof \selling\Sale) {
			\selling\SaleLib::update($e, $properties);
			self::recalculateOverpaid($e);
		} else if($e instanceof \selling\Invoice) {
			\selling\InvoiceLib::update($e, $properties);
			self::recalculateOverpaid($e);
		} else if($e instanceof \invoicing\Invoicing) {
			\invoicing\InvoicingLib::update($e, $properties);
			self::recalculateInvoiceByInvoicing($e);
		}

	}

	/**
	 * Un choix sur le trop-perçu que les règlements ont pu défaire : `OverpaidLib::reset()` le relit sous verrou et
	 * juge seul s'il l'est. Ce chemin ne refuse rien, les appelants qui le peuvent l'ont fait avant
	 * (`replaceCollection()`).
	 */
	private static function recalculateOverpaid(\selling\Sale|\selling\Invoice $e): void {

		if($e['overpaidAllocation'] !== NULL) {
			OverpaidLib::reset($e);
		}

	}

	/**
	 * Le règlement d'une facture transmise par la plateforme se saisit sur son Invoicing, mais la
	 * facture de vente reste la référence partout ailleurs — badge de retard, relances, en-tête des
	 * impayés, tous adossés à `selling\Invoice.paymentStatus`. Sans ce report, une facture réglée
	 * resterait indéfiniment « non payée » et en retard.
	 *
	 * Il n'y a rien à recopier : `build()` pose les deux références sur le règlement, la facture se
	 * recalcule donc à partir de ses propres règlements. Pas de récursion, le sens inverse
	 * (facture → invoicing) n'existe pas.
	 */
	protected static function recalculateInvoiceByInvoicing(\invoicing\Invoicing $e): void {

		$e->expects(['invoice']);

		if($e['invoice']->empty()) {
			return;
		}

		$eInvoice = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereId($e['invoice'])
			->get();

		if($eInvoice->empty()) {
			return;
		}

		self::recalculate($eInvoice);

	}

	public static function getRatios(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment): array {

		if($e instanceof \invoicing\Invoicing) {
			$eStructure = \structure\Structure::getConnected();
			// Le découpage par compte lit l'article de chaque ligne, qui demande la facture entière et non son seul id
			\preaccounting\InvoicingLib::attachItemsToLines(new \Collection([$e]));
		} else {
			$eStructure = $e['structure'];
		}
		$cAccount = self::getRatioAccounts($eStructure);
		if($e instanceof \invoicing\Invoicing) {
			$fecInvoicing = new \preaccounting\FecInvoicingLib($cAccount, cInvoicing: new \Collection([$e]));
			$itemsDeposit = $fecInvoicing->getDepositTakeover($e);
			$vatDeposit = $fecInvoicing->getDepositVat($e);
		} else {
			$itemsDeposit = [];
			$vatDeposit = 0.0;
		}

		$ratios = new \preaccounting\RatioTransactionLib($e, $cAccount, itemsDeposit: $itemsDeposit, vatDeposit: $vatDeposit);
		$ratioByPayment = $ratios->filterByPayment($ePayment);
		$overpayment = $ratios->getOverpayment();

		$amounts = [];

		foreach($ratioByPayment as $ratio) {

			$vatRate = (string)$ratio['vatRate'];

			$amounts[$vatRate] ??= [
				'amountExcludingVat' => 0.0,
				'vat' => 0.0
			];

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$amounts[$vatRate]['amountExcludingVat'] += $ratioByPayment['amountExcludingVat'];
				$amounts[$vatRate]['vat'] += $ratioByPayment['vat'];

			}

		}

		// Le règlement d'une facture électronique porte le signe de ses totaux dans les deux sens : un achat
		// sort de la caisse, et un avoir aux totaux positifs (type 381) rend ce que sa facture réclamait
		$sign = ($e instanceof \invoicing\Invoicing and $e->isBuyer() !== $e->isReversedEntry()) ? -1 : 1;

		// Le trop-perçu est celui du règlement et non d'un taux, et le cahier en fait une ligne par taux qui le porte
		$vatRateOverpayment = array_key_first($amounts);

		foreach($amounts as $vatRate => $amount) {

			$amounts[$vatRate]['amountExcludingVat'] = $sign * round($amount['amountExcludingVat'], 2);
			$amounts[$vatRate]['hasVat'] = $e['hasVat'];
			$amounts[$vatRate]['vat'] = $sign * round($amount['vat'], 2);
			$amounts[$vatRate]['vatRate'] = (float)$vatRate;
			$amounts[$vatRate]['amountIncludingVat'] = $sign * round($amount['amountExcludingVat'] + $amount['vat'], 2);
			$amounts[$vatRate]['overpayment'] = ($vatRate === $vatRateOverpayment) ? ($overpayment['splitByPayments'][$ePayment['id']] ?? NULL) : NULL;

		}

		return $amounts;

	}

	/**
	 * Le compte du pourboire de `$e` à chacun de ses taux, pour le règlement `$ePayment` : celui de la pièce de banque
	 * (`\preaccounting\RatioLib::getTipAccount()`), que le cahier reprend.
	 *
	 * @return array<string, string> Le compte, par taux
	 */
	public static function getTipAccounts(\selling\Sale|\selling\Invoice $e, Payment $ePayment, bool $isCashReceipts): array {

		// Au livre des recettes, la vente s'écrit au compte des ventes et non à celui de l'article : le pourboire le suit
		$ratios = new \preaccounting\RatioTransactionLib($e, self::getRatioAccounts($e['structure']), $isCashReceipts);

		$accounts = [];

		foreach(OverpaidLib::getTipByVat($e, 1.0) as ['vatRate' => $vatRate]) {
			$accounts[(string)$vatRate] = $ratios->getTipAccount($vatRate, $ePayment['id']);
		}

		return $accounts;

	}

	private static function getRatioAccounts(\structure\Structure $eStructure): \Collection {

		if($eStructure->conf(\structure\Feature::class)['hasFinancialYears']) {
			return \account\AccountLib::deferred($eStructure, \financialYear\FinancialYearLib::getLastFinancialYear());
		} else {
			return \company\GenericAccountLib::askAll(\company\CompanySetting::DEFAULT_PLAN);
		}

	}

	protected static function reset(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, ?string $paymentStatus): void {

		if($paymentStatus !== NULL and $paymentStatus !== \selling\Sale::NEVER_PAID) {
			throw new \UnsupportedException();
		}

		$e['paymentStatus'] = $paymentStatus;
		$e['paymentAmount'] = NULL;
		$e['paidAt'] = NULL;

		$properties = ['paymentStatus', 'paymentAmount', 'paidAt'];

		if($e instanceof \selling\Sale) {
			\selling\SaleLib::update($e, $properties);
		} else if($e instanceof \selling\Invoice) {
			\selling\InvoiceLib::update($e, $properties);
		} else if($e instanceof \invoicing\Invoicing) {
			\invoicing\InvoicingLib::update($e, $properties);
		}

	}

}
?>
