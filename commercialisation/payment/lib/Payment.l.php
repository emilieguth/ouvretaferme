<?php
namespace payment;

class PaymentLib extends PaymentCrud {

	use \Notifiable;

	/**
	 * Un règlement SumUp passé par une page de paiement hébergée est en ligne, alors que son moyen ne l'est pas :
	 * `sumup-card` sert aussi au TPE des marchés, dont la caisse lit `online` sur le moyen.
	 */
	public static function isOnline(\Collection $cPayment, ?string $status = NULL): bool {

		if($cPayment->empty()) {
			return FALSE;
		}

		foreach($cPayment as $ePayment) {
			if(
				(
					$ePayment['method']->isOnline() or
					($ePayment['method']['fqn'] === MethodLib::SUMUP_CARD and $ePayment['onlineCheckoutId'] !== NULL)
				) and
				($status === NULL or $ePayment['status'] === $status)
			) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Ajoute un mode de règlement
	 * Si les modes de règlement sont fournis, ils doivent être garantis par une transaction
	 */
	public static function create(Payment $e): void {

		$e->expects([
			'source',
			'customer', 'structure',
			'method' => ['fqn', 'name'],
			'status'
		]);

		switch($e['source']) {

			case Payment::SALE :

				$e->expects([
					'sale' => ['profile']
				]);

				if(
					$e['sale']->isMarketSale() === FALSE and
					$e['sale']->isMarket() === FALSE and
					$e['sale']->isSale() === FALSE
				) {
					throw new \UnsupportedException();
				}

				break;

			case Payment::INVOICE :
				$e->expects(['invoice']);
				break;

			case Payment::INVOICING :
				$e->expects(['invoicing']);
				break;

			case Payment::WALLET :
				if($e['method']['fqn'] === \payment\MethodLib::WALLET) {
					throw new \UnsupportedException();
				}
				break;

		}

		if(
			$e->isVirtual() === FALSE and
			$e['method']->acceptCustomer($e['customer']) === FALSE
		) {
			throw new \UnsupportedException();
		}

		if($e->offsetExists('closed')) {

			$e->expects([
				'closedAt'
			]);
		}

		Payment::model()->beginTransaction();

			$e->add([
				'updatable' => TRUE,
			]);

			$e->merge([
				'methodName' => $e['method']['name'],
			]);

			if($e['status'] === Payment::NOT_PAID) {

				$e['paidAt'] = NULL;
				$e['amountIncludingVat'] ??= NULL;

				if($e['updatable'] === FALSE) {
					throw new \UnsupportedException();
				}

			} else {

				$e->expects(['amountIncludingVat', 'paidAt']);

			}

			parent::create($e);

			if($e->isVirtual() === FALSE) {

				if($e['method']['fqn'] === \payment\MethodLib::WALLET) {
					self::writeWallet($e);
				}

			}

			PaymentTransactionLib::recalculate($e->getElement());

		Payment::model()->commit();

	}

	public static function writeWallet(Payment $e): void {

		if($e['status'] === Payment::PAID) {

			self::close($e);

			$eWallet = \payment\WalletLib::createFromPayment($e);
			Payment::model()->update($e, ['methodWallet' => $eWallet]);

		}

	}

	public static function ignoreAccounting(Payment $e): void {

		$e['accountingIgnoredAt'] = Payment::model()->now();

		Payment::model()->update($e, $e->extracts(['accountingIgnoredAt']));

	}

	public static function update(Payment $e, array $properties): void {

		$e->expects(['closed', 'locked']);

		if(
			($e['closed'] or $e['locked']) and
			$properties !== ['cashflow'] and
			$properties !== ['partnerId']
		) {
			return;
		}

		// Le montant parti au TPE est celui que la carte paiera, alors que `updatable` ne tombe qu'à l'encaissement :
		// c'est l'envoi en attente qui le fige. La réussite de l'envoi pose le statut, elle passe donc
		if(
			array_intersect($properties, ['method', 'amountIncludingVat']) !== [] and
			array_intersect($properties, ['status', 'updatable']) === [] and
			TerminalLib::isSentByPayment($e)
		) {
			Payment::fail('sentToReader');
			return;
		}

		if(array_diff($properties, ['method', 'amountIncludingVat', 'status', 'paidAt', 'externalId', 'cashflow', 'updatable', 'partnerId']) !== []) {
			throw new \UnsupportedException();
		}

		if(in_array('method', $properties)) {

			$e->expects(['customer']);

			\selling\Customer::model()
				->select('wallet')
				->get($e['customer']);

			if($e['method']->acceptCustomer($e['customer']) === FALSE) {
				throw new \UnsupportedException();
			}

			$e['method']->expects(['name']);

			$e['methodName'] = $e['method']['name'];
			$properties[] = 'methodName';

		}

		if(
			array_intersect($properties, ['status', 'paidAt']) !== [] and (
				($e['status'] === Payment::PAID and $e['paidAt'] === NULL) or
				($e['status'] !== Payment::PAID and $e['paidAt'] !== NULL)
			)
		) {
			throw new \UnsupportedException('Payment #'.$e['id'].' cannot be updated');
		}

		Payment::model()->beginTransaction();

			// La remise en attente lit l'ancien moyen : elle s'écrit donc avant lui et à part, MySQL
			// affectant les colonnes d'un même SET de gauche à droite
			if(in_array('method', $properties)) {

				Payment::model()
					->whereId($e['id'])
					->whereCashStatus(Payment::IGNORED)
					->whereMethod('!=', $e['method'])
					->update([
						'cashStatus' => Payment::WAITING
					]);

			}

			parent::update($e, $properties);

			// Un règlement clos a déjà écrit son débit (`writeWallet()` le clôt) et ne reçoit plus que son rattachement
			// bancaire : le réécrire débiterait la cagnotte à chaque rapprochement et à chaque annulation
			if(
				$e['closed'] === FALSE and
				$e['method']['fqn'] === \payment\MethodLib::WALLET
			) {
				self::writeWallet($e);
			}

			if(array_intersect($properties, ['amountIncludingVat', 'status', 'paidAt']) !== []) {
				PaymentTransactionLib::recalculate($e->getElement());
			}

		Payment::model()->commit();

	}

	/**
	 * Corrige la date d'un règlement de cagnotte déjà noté, que `update()` ne réécrit plus une fois clos. Rien d'autre ne
	 * change : le montant et le moyen ont écrit le solde de la cagnotte. La ligne de cagnotte garde son `createdAt`,
	 * l'heure où le solde a été écrit, qui ordonne les soldes successifs du client et range la ligne dans le mois de son
	 * import en comptabilité.
	 *
	 * La structure n'est pas bornée ici, le règlement se relisant par son seul identifiant : l'appelant l'atteint par un
	 * élément qu'il a lui-même validé, jamais par un identifiant posté.
	 *
	 * L'état se relit sous verrou : un rapprochement ou un import comptable passé entre la question de l'appelant et
	 * l'écriture ferme la correction.
	 */
	public static function updatePaidAt(Payment $e, array $input): bool {

		$e->expects(['id']);

		Payment::model()->beginTransaction();

			$ePaymentLocked = Payment::model()
				->select(Payment::getSelection())
				->whereId($e)
				->getForUpdate();

			if(
				$ePaymentLocked->empty() or
				$ePaymentLocked->acceptUpdatePaidAt() === FALSE
			) {
				Payment::model()->commit();
				Payment::fail('paidAt.notUpdatable');
				return FALSE;
			}

			// `ok()` et non `validate()` : celui-ci lèverait dans la transaction ouverte, dont le compteur resterait à 1
			// sans que le COMMIT parte. L'appelant conclut par le sien
			$fw = new \FailWatch();

			$ePaymentLocked->build(['paidAt'], $input);

			if($fw->ok()) {
				parent::update($ePaymentLocked, ['paidAt']);
				$e['paidAt'] = $ePaymentLocked['paidAt'];
			}

		Payment::model()->commit();

		return $fw->ok();

	}

	public static function lock(Payment $ePayment): void {

		$ePayment['locked'] = TRUE;

		Payment::model()
			->select('locked')
			->whereClosed(FALSE)
			->update($ePayment);

	}

	public static function unlock(Payment $ePayment): void {

		$ePayment['locked'] = FALSE;

		Payment::model()
			->select('locked')
			->whereClosed(FALSE)
			->update($ePayment);

	}

	public static function associateExternalId(Payment $ePayment, string $externalId): bool {

		try {

			$affected = Payment::model()
				->whereId($ePayment)
				->whereExternalId(NULL)
				->whereStatus(Payment::PAID)
				->whereCash(NULL)
				->whereCashStatus(Payment::WAITING)
				->update(['externalId' => $externalId]);

		} catch(\DuplicateException) {
			return FALSE;
		}

		if($affected === 0) {
			return FALSE;
		}

		$ePayment['externalId'] = $externalId;

		return TRUE;

	}

	public static function associateRefund(Payment $ePayment, string $refundId): void {

		$ePayment['externalId'] = $refundId;

		Payment::model()
			->select('externalId')
			->whereExternalId(NULL)
			->update($ePayment);

	}

	public static function dissociateExternalId(Payment $ePayment): void {

		$ePayment['externalId'] = NULL;

		Payment::model()
			->select('externalId')
			->update($ePayment);

	}

	/**
	 * Le règlement qu'une structure a passé à un autre mode rend sa page Stripe et le paiement Stripe au règlement qui
	 * constate l'argent reçu (`PaymentOnlineLib::payAbandoned()`) : les deux colonnes sont uniques en base. L'écriture
	 * se fait par l'id, y compris sur un règlement clos ou verrouillé, que `update()` laisserait tel quel.
	 */
	public static function dissociateOnline(Payment $ePayment): void {

		$ePayment->expects(['id']);

		$ePayment->merge([
			'onlineCheckoutId' => NULL,
			'externalId' => NULL,
		]);

		Payment::model()
			->select(['onlineCheckoutId', 'externalId'])
			->update($ePayment);

	}

	public static function close(Payment $ePayment): void {

		// L'écriture est bornée par l'id de l'élément et par `whereClosed()` : sans id, elle clôturerait chaque règlement
		// ouvert de la table
		$ePayment->expects(['id']);

		self::fillClose($ePayment);

		Payment::model()
			->select(['closed', 'closedAt'])
			->whereClosed(FALSE)
			->update($ePayment);

	}

	/**
	 * Un règlement payé et clos repasse en échec : seul le dénouement d'une commande collective en décide
	 * (`PaymentOnlineLib::unpayByPaymentIntentId()`), le client étant remboursé. `update()` refuserait la ligne close.
	 */
	public static function unpay(Payment $ePayment): void {

		// L'écriture est bornée par l'id de l'élément et par `whereStatus()` : sans id, elle passerait en échec chaque
		// règlement payé de la table
		$ePayment->expects(['id']);

		$ePayment->merge([
			'status' => Payment::FAILED,
			'paidAt' => NULL,
			'closed' => FALSE,
			'closedAt' => NULL
		]);

		Payment::model()
			->select(['status', 'paidAt', 'closed', 'closedAt'])
			->whereStatus(Payment::PAID)
			->update($ePayment);

	}

	public static function fillClose(Payment $ePayment): void {

		$ePayment['closed'] = TRUE;
		$ePayment['closedAt'] = Payment::model()->now();

	}

	public static function delete(Payment $e): void {

		$e->expects(['id', 'closed']);

		Payment::model()->beginTransaction();

			switch($e['source']) {

				case Payment::SALE :
					\selling\Sale::model()
						->select(\selling\SaleElement::getSelection())
						->get($e['sale']);
					break;

				case Payment::INVOICE :
					\selling\Invoice::model()
						->select(\selling\InvoiceElement::getSelection())
						->get($e['invoice']);
					break;

				case Payment::INVOICING :
					$e['structure'] = \structure\StructureLib::getById($e['structure']);
					\structure\StructureLib::connectDatabase($e['structure']);
					\invoicing\Invoicing::model()
						->select(\invoicing\Invoicing::getSelection())
						->get($e['invoicing']);
					break;

				case Payment::WALLET :
					throw new \UnsupportedException();

			}

			self::deleteInternal($e);

			self::notify('paymentDeleted', $e);

			PaymentTransactionLib::recalculate($e->getElement());

			self::notify('paymentDeletedRecalculated', $e);

		Payment::model()->commit();

	}

	public static function deleteInternal(Payment $e): void {

		$e->expects(['id', 'closed', 'locked']);

		if($e['closed'] or $e['locked']) {
			throw new \UnsupportedException();
		}

		OnlineRefundLib::deleteByPayment($e);

		parent::delete($e);

	}

	public static function deleteCollection(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment): void {

		Payment::model()->beginTransaction();

			foreach($cPayment as $ePayment) {
				self::deleteInternal($ePayment);
			}

			PaymentTransactionLib::recalculate($e);

		Payment::model()->commit();


	}

	/**
	 * La clôture d'une vente clôt aussi ses règlements échoués (`PaymentTransactionLib::closeAll()`), que
	 * `deleteInternal()` refuserait : ils partent donc par une suppression de masse.
	 */
	public static function deleteFailed(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): void {

		Payment::model()->beginTransaction();

			$cPayment = new PaymentModel()
				->select(['id'])
				->whereStructure(\structure\Structure::getConnected(), if: $e instanceof \invoicing\Invoicing)
				->whereSale($e, if: $e instanceof \selling\Sale)
				->whereInvoice($e, if: $e instanceof \selling\Invoice)
				->whereInvoicing($e, if: $e instanceof \invoicing\Invoicing)
				->whereStatus(Payment::FAILED)
				// Un règlement rapproché d'une opération bancaire ou passé en comptabilité est une trace que
				// d'autres écritures citent : son échec ne l'efface pas.
				->whereCashflow(NULL)
				->whereAccountingHash(NULL)
				->getCollection();

			if($cPayment->notEmpty()) {
				Payment::model()
					->whereId('IN', $cPayment)
					->delete();
			}

		Payment::model()->commit();


	}

}
?>
