<?php
namespace payment;

class PaymentOnlineLib {

	const CHECKOUT_PAID = 'paid';
	const CHECKOUT_UNVERIFIED = 'unverified';

	const CHECKOUT_CACHE_DELAY = 30;
	const CHECKOUT_UNVERIFIED_CACHE_DELAY = 10;

	/**
	 * Stripe ne garantit pas l'ordre de livraison des événements : un échec ou une annulation peut arriver après le
	 * succès du même paiement. Un règlement payé ne repasse donc jamais en échec.
	 */
	public static function failByPaymentIntentId(\selling\Sale $eSale, string $paymentIntentId): bool {

		\payment\Payment::model()->beginTransaction();

			// Un règlement passé à un autre mode garde l'identifiant de sa page : l'échec chez Stripe ne le concerne plus
			$affected = Payment::model()
				->whereSale($eSale)
				->whereExternalId($paymentIntentId)
				->whereStatus('IN', [Payment::NOT_PAID, Payment::FAILED])
				->whereMethod(MethodLib::getByFqn($eSale['structure'], MethodLib::ONLINE_CARD))
				->update([
					'status' => \payment\Payment::FAILED
				]);

			if($affected > 0) {
				PaymentTransactionLib::recalculate($eSale);
			}

		\payment\Payment::model()->commit();

		return ($affected > 0);

	}

	/**
	 * Le règlement payé d'une part de commande collective que le dénouement a rendue au client (arbitrage 12 de
	 * L4-suites) : la vente du producteur redevient non payée. Seul le dénouement en décide, jamais un événement de
	 * Stripe, qui garde la règle de `failByPaymentIntentId()`. Un règlement déjà rapproché en banque ou passé en
	 * comptabilité ne change pas, la fonction rend alors FALSE.
	 */
	public static function unpayByPaymentIntentId(\selling\Sale $eSale, string $paymentIntentId): bool {

		\payment\Payment::model()->beginTransaction();

			$ePayment = Payment::model()
				->select(Payment::getSelection())
				->whereSale($eSale)
				->whereExternalId($paymentIntentId)
				->whereStatus(Payment::PAID)
				->whereCashflow(NULL)
				->whereAccountingHash(NULL)
				->getForUpdate();

			if($ePayment->notEmpty()) {
				PaymentLib::unpay($ePayment);
				PaymentTransactionLib::recalculate($eSale);
			}

		\payment\Payment::model()->commit();

		return $ePayment->notEmpty();

	}

	public static function payByPaymentIntentId(\selling\Sale $eSale, string $paymentIntentId, float $amount): bool {

		$ePayment = Payment::model()
			->select(Payment::getSelection())
			->whereSale($eSale)
			->whereExternalId($paymentIntentId)
			->whereStatus('IN', [Payment::NOT_PAID, Payment::FAILED])
			->get();

		if($ePayment->empty()) {
			return FALSE;
		}

		// Un règlement qui attendait Stripe a pu changer de mode en gardant sa page, que le client a payée ensuite : le
		// régler dirait encaissé par ce mode ce que Stripe a reçu. Le paiement reçu n'est jamais écarté sans un avertissement
		if($ePayment['method']['fqn'] !== MethodLib::ONLINE_CARD) {
			trigger_error('Stripe payment intent '.$paymentIntentId.' paid on sale #'.$eSale['id'].' whose payment #'.$ePayment['id'].' is no longer an online card, payment not recorded', E_USER_WARNING);
			return FALSE;
		}

		\payment\Payment::model()->beginTransaction();

			$isInvoicing = self::prepareInvoicing($eSale, $ePayment);

			$ePayment->merge([
				'sale' => $eSale,
				'status' => Payment::PAID,
				'amountIncludingVat' => $amount,
				'paidAt' => \Clock::date()
			]);

			PaymentLib::update($ePayment, ['status', 'amountIncludingVat', 'paidAt']);

			PaymentLib::close($ePayment);

			if($isInvoicing) {
				\invoicing\EventLib::addCashEventByPaymentWithoutFail($ePayment, $ePayment['invoicing']);
			}

		\payment\Payment::model()->commit();

		return TRUE;

	}

	/**
	 * Le règlement d'une vente facturée puis envoyée à la plateforme agréée est passé sur sa facture électronique
	 * (`PaymentTransactionLib::associateInvoicing()`), qui se relit entière : `PaymentLib::update()` la recalcule, et le
	 * paiement reçu s'y déclare encaissé, comme celui d'un lien (`LinkLib::paymentSucceed()`). Elle vit dans la base de la
	 * structure de la vente, que seule la structure connectée garantit : la part d'une commande collective se règle aussi
	 * depuis une autre structure (`SharedPaymentLib::settle()`).
	 *
	 * @return bool le règlement est celui d'une facture électronique, posée sur lui
	 */
	private static function prepareInvoicing(\selling\Sale $eSale, Payment $ePayment): bool {

		if(
			$ePayment['source'] !== Payment::INVOICING or
			\structure\Structure::isConnected($eSale['structure']) === FALSE
		) {
			return FALSE;
		}

		$ePayment['invoicing'] = \invoicing\InvoicingLib::getById($ePayment['invoicing']);

		return TRUE;

	}

	/**
	 * Le paiement que Stripe a encaissé sur la page d'un règlement passé depuis à un autre mode : il s'ajoute à la vente
	 * comme une carte en ligne payée, verrouillée comme tout paiement Stripe encaissé (`Payment::isStripeCollected()`) et
	 * remboursable (décidé le 2026-12-02 et le 2026-12-04).
	 *
	 * Le règlement abandonné rend la page et le paiement Stripe, uniques en base, au règlement neuf. Non payé, il est
	 * retiré, et la vente est réglée par Stripe seul. Payé, ou clos ou verrouillé (`PaymentLib::deleteInternal()` le
	 * refuserait), il reste, avec le mode, le montant et le statut que la structure a choisis : la vente passe en
	 * trop-perçu et la structure rend l'argent elle-même.
	 *
	 * Relu sous le verrou de la vente que pose l'appelant : un avis livré deux fois ne trouve plus, la seconde fois, de
	 * règlement abandonné qui porte la page, et la fonction rend FALSE.
	 */
	public static function payAbandoned(\selling\Sale $eSale, Payment $ePaymentAbandoned, string $paymentIntentId, float $amount): bool {

		$ePaymentAbandoned->expects(['onlineCheckoutId']);

		if($ePaymentAbandoned['onlineCheckoutId'] === NULL) {
			return FALSE;
		}

		$eMethodOnline = MethodLib::getByFqn($eSale['structure'], MethodLib::ONLINE_CARD);

		\payment\Payment::model()->beginTransaction();

			$ePayment = Payment::model()
				->select(Payment::getSelection())
				->whereId($ePaymentAbandoned)
				->whereSale($eSale)
				->whereOnlineCheckoutId($ePaymentAbandoned['onlineCheckoutId'])
				->whereMethod('!=', $eMethodOnline)
				->getForUpdate();

			if($ePayment->empty()) {
				\payment\Payment::model()->commit();
				return FALSE;
			}

			if(
				$ePayment['status'] !== Payment::PAID and
				$ePayment['closed'] === FALSE and
				$ePayment['locked'] === FALSE
			) {
				PaymentLib::delete($ePayment);
			} else {
				PaymentLib::dissociateOnline($ePayment);
			}

			$ePaymentStripe = new Payment([
				'method' => $eMethodOnline,
				'status' => Payment::PAID,
				'amountIncludingVat' => $amount,
				'paidAt' => \Clock::date(),
				'onlineCheckoutId' => $ePaymentAbandoned['onlineCheckoutId'],
				'externalId' => $paymentIntentId,
			]);

			PaymentTransactionLib::createForTransaction($eSale, $ePaymentStripe);

			PaymentLib::close($ePaymentStripe);

		\payment\Payment::model()->commit();

		return TRUE;

	}

	/**
	 * Le règlement en attente d'une page de paiement SumUp, identifié par la page : SumUp n'en donne la transaction
	 * qu'au paiement, qui devient alors son `externalId`.
	 */
	public static function payByCheckoutId(\selling\Sale $eSale, string $checkoutId, string $transactionId, float $amount): bool {

		$ePayment = Payment::model()
			->select(Payment::getSelection())
			->whereSale($eSale)
			->whereOnlineCheckoutId($checkoutId)
			->whereStatus('IN', [Payment::NOT_PAID, Payment::FAILED])
			->get();

		if($ePayment->empty()) {
			return FALSE;
		}

		\payment\Payment::model()->beginTransaction();

			$isInvoicing = self::prepareInvoicing($eSale, $ePayment);

			$ePayment->merge([
				'sale' => $eSale,
				'status' => Payment::PAID,
				'amountIncludingVat' => $amount,
				'paidAt' => \Clock::date(),
				'externalId' => $transactionId,
			]);

			PaymentLib::update($ePayment, ['status', 'amountIncludingVat', 'paidAt', 'externalId']);

			PaymentLib::close($ePayment);

			if($isInvoicing) {
				\invoicing\EventLib::addCashEventByPaymentWithoutFail($ePayment, $ePayment['invoicing']);
			}

		\payment\Payment::model()->commit();

		return TRUE;

	}

	/**
	 * Le paiement que le prestataire a créé pour une page, relevé sur le règlement de la structure qui l'a ouverte, tant
	 * qu'il est une carte en ligne : un règlement passé depuis à un autre mode garde sa page, et le paiement Stripe ne
	 * lui appartient plus (`payByPaymentIntentId()`).
	 */
	public static function associateCheckoutExternalId(\structure\Structure $eStructure, string $checkoutId, string $externalId): void {

		Payment::model()
			->whereStructure($eStructure)
			->whereOnlineCheckoutId($checkoutId)
			->whereMethod(MethodLib::getByFqn($eStructure, MethodLib::ONLINE_CARD))
			->update([
				'externalId' => $externalId
			]);

	}

	/**
	 * Ferme chez son prestataire la page de paiement d'un règlement en attente. Le prestataire se lit sur le moyen
	 * du règlement, jamais sur celui de la boutique, qui a pu changer depuis l'ouverture de la page. Tout autre moyen
	 * que `sumup-card` part chez Stripe, seul prestataire avant SumUp : un règlement ouvert par Stripe a pu changer de
	 * moyen depuis, en gardant sa page. Une page qui ne se ferme pas, payée ou non, n'empêche pas la suppression du
	 * règlement, sauf sur une installation qui ne déclare plus le prestataire (`PartnerLib::closeCheckout()`).
	 */
	public static function closeCheckout(Payment $ePayment): void {

		$partner = match($ePayment['method']['fqn']) {
			MethodLib::SUMUP_CARD => Link::SUMUP,
			default => Link::STRIPE
		};

		PartnerLib::closeCheckout($ePayment, $partner);

	}

	/**
	 * Ferme la page de paiement d'un règlement en attente ouverte hors de SumUp (`Payment::isStripeCheckoutWaiting()`),
	 * et rend FALSE quand elle ne se ferme pas parce qu'elle a été payée : le règlement attend alors l'avis du
	 * prestataire et ne doit pas être supprimé. Lève `PartnerCheckoutUnknownException` quand le prestataire ne dit pas
	 * si elle a été payée.
	 */
	public static function expireCheckout(Payment $ePayment): bool {

		return PartnerLib::expireCheckout($ePayment, Link::STRIPE);

	}

	/**
	 * L'état de la page de paiement que la commande attend, relu sans la fermer : `CHECKOUT_PAID` quand elle
	 * est payée et que l'avis n'est pas arrivé, `CHECKOUT_UNVERIFIED` quand le prestataire ne le dit pas, NULL sinon.
	 * NULL est l'échec d'aujourd'hui : page ouverte ou expirée, connexion perdue, page que la connexion ne connaît plus.
	 *
	 * Le client qui revient du prestataire recharge sa confirmation : l'état lu se garde quelques secondes par
	 * règlement, pour que ces rechargements ne consomment pas la limite de débit de la connexion. L'état inconnu se
	 * garde moins longtemps, c'est lui qu'on revient vérifier, mais il se garde aussi : un prestataire muet sur une
	 * limite de débit le rend à chaque rechargement.
	 *
	 * La durée se juge sur l'heure de lecture gardée avec l'état, et non sur la seule expiration de Redis, pour que
	 * `\Clock` la gouverne.
	 */
	public static function getWaitingCheckoutStatus(\selling\Sale $eSale): ?string {

		$eSale->expects(['cPayment']);

		$cPayment = $eSale['cPayment']->find(fn(Payment $ePayment) => $ePayment->isStripeCheckoutWaiting());

		if($cPayment->empty()) {
			return NULL;
		}

		// Les règlements d'une vente se rangent par identifiant (`PaymentTransactionLib::delegateBySale()`) : le dernier
		// est la dernière page ouverte
		$ePayment = $cPayment->last();

		$cacheKey = 'payment-stripe-checkout-'.$ePayment['structure']['id'].'-'.$ePayment['id'];

		$cached = \Cache::redis()->get($cacheKey);

		if(
			is_array($cached) and
			$cached['checkoutId'] === $ePayment['onlineCheckoutId'] and
			\Clock::timestamp() - $cached['readAt'] < self::getCheckoutCacheDelay($cached['status'])
		) {
			return $cached['status'];
		}

		$status = PartnerLib::getCheckoutStatus($ePayment, Link::STRIPE);

		\Cache::redis()->set($cacheKey, [
			'checkoutId' => $ePayment['onlineCheckoutId'],
			'status' => $status,
			'readAt' => \Clock::timestamp()
		], self::getCheckoutCacheDelay($status));

		return $status;

	}

	private static function getCheckoutCacheDelay(?string $status): int {

		return match($status) {
			self::CHECKOUT_UNVERIFIED => self::CHECKOUT_UNVERIFIED_CACHE_DELAY,
			self::CHECKOUT_PAID, NULL => self::CHECKOUT_CACHE_DELAY
		};

	}

	/**
	 * La page de paiement SumUp en attente de la commande, ou NULL. Le client qui revient de SumUp ne rapporte pas
	 * l'identifiant de la page : il se lit sur le règlement qu'elle a ouvert.
	 */
	public static function getWaitingSumupCheckoutId(\selling\Sale $eSale): ?string {

		$eMethod = MethodLib::getByFqn($eSale['structure'], MethodLib::SUMUP_CARD);

		if($eMethod->empty()) {
			return NULL;
		}

		$ePayment = Payment::model()
			->select(['onlineCheckoutId'])
			->whereSale($eSale)
			->whereMethod($eMethod)
			->whereStatus(Payment::NOT_PAID)
			->whereOnlineCheckoutId('!=', NULL)
			->sort(['id' => SORT_DESC])
			->get();

		return $ePayment->empty() ? NULL : $ePayment['onlineCheckoutId'];

	}

	public static function isPaidByCheckoutId(\selling\Sale $eSale, string $checkoutId): bool {

		return Payment::model()
			->whereSale($eSale)
			->whereOnlineCheckoutId($checkoutId)
			->whereStatus(Payment::PAID)
			->exists();

	}

	/**
	 * L'état de la page de carte de la vente, NULL sans page : payée, ou ouverte sans que l'avis d'un paiement soit
	 * arrivé, refusée comprise, la page restant payable (`isStripeCheckoutWaiting()`).
	 */
	public static function getCheckoutStatusBySale(\selling\Sale $eSale): ?string {

		$cPayment = Payment::model()
			->select('status')
			->whereSale($eSale)
			->whereOnlineCheckoutId('!=', NULL)
			->getCollection();

		if($cPayment->empty()) {
			return NULL;
		}

		return $cPayment->find(fn(Payment $ePayment) => $ePayment['status'] === Payment::PAID)->notEmpty() ? Payment::PAID : Payment::NOT_PAID;

	}

}
?>
