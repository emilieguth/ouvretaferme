<?php
namespace pass;

/**
 * Les échéances d'un abonnement réglé en plusieurs fois. Une échéance n'a aucun lien vers un règlement : elle est réglée
 * quand les règlements payés de la souscription couvrent les échéances jusqu'à elle (`fill()`).
 */
class PaymentLib extends PaymentCrud {

	// La durée du lien de paiement qui remplace un débit refusé (`fallBackCard()`)
	const CARD_LINK_DAYS = 30;

	// L'heure du débit du matin, celle de `pass/cron/payment:card` dans les crontabs
	const CARD_HOUR = '07:00';

	// L'heure de l'e-mail du jour de l'échéance, celle de `pass/cron/payment:due` dans les crontabs
	const DUE_HOUR = '08:00';

	// Une échéance tombe un jour de livraison et vaut au moins un centime : il n'y en a pas plus que de livraisons ni que de centimes
	public static function getMax(int $deliveries, float $price): int {
		return min($deliveries, Payment::model()->getPropertyRange('position')[1], (int)round($price * 100));
	}

	/**
	 * Le prix découpé en `$number` échéances au centime inférieur, la dernière prenant le reste, comme les parts de vente
	 * des livraisons (`DeliveryLib::getShares()`). L'échéance de rang `i` tombe le jour de la livraison de rang
	 * `floor((i - 1) × livraisons / échéances) + 1` : 6 livraisons en 3 fois, aux livraisons 1, 3 et 5. Une offre sans
	 * date (COUNT) prend une échéance par mois depuis le jour de l'ajout, au même quantième, ramené au dernier jour d'un
	 * mois plus court. Un abonnement réglé en une fois n'a aucune échéance.
	 *
	 * @param array $dates Les dates des livraisons, vides sur une offre COUNT
	 * @param string|null $from Le jour de la 1re échéance d'une offre COUNT, celui de l'ajout quand il est vide :
	 * la reprise des échéances (`restore()`) le relit sur l'échéance qui reste
	 */
	public static function build(Pass $e, int $number, array $dates, ?string $from = NULL): \Collection {

		$e->expects(['structure', 'price', 'deliveries']);

		$cPayment = new \Collection();

		if($number <= 1) {
			return $cPayment;
		}

		$amount = floor(round($e['price'] * 100 / $number, 6)) / 100;
		$rest = round($e['price'] - $amount * ($number - 1), 2);

		for($position = 1; $position <= $number; $position++) {

			$dueAt = ($dates === []) ?
				self::getMonthly($from ?? \Clock::date(), $position - 1) :
				$dates[intdiv(($position - 1) * $e['deliveries'], $number)];

			$cPayment[] = new Payment([
				'structure' => $e['structure'],
				'position' => $position,
				'dueAt' => $dueAt,
				'amount' => ($position === $number) ? $rest : $amount,
			]);

		}

		return $cPayment;

	}

	private static function getMonthly(string $from, int $months): string {

		$date = new \DateTimeImmutable($from);
		$month = new \DateTimeImmutable($date->format('Y-m-01'))->modify('+'.$months.' month');

		$day = min((int)$date->format('d'), (int)$month->format('t'));

		return $month->format('Y-m-').sprintf('%02d', $day);

	}

	public static function getByPass(Pass $e): \Collection {

		return Payment::model()
			->select(PaymentElement::getSelection())
			->wherePass($e)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'position');

	}

	/**
	 * Les échéances de l'abonnement, chacune avec `paid` et `paidAt` : elle est réglée quand le total des règlements
	 * payés de la souscription couvre les échéances jusqu'à elle, comme le retard (`fillLate()`), et prend la date du
	 * règlement qui l'a couverte sans que le cumul, dans l'ordre des dates, repasse ensuite dessous : un acompte annulé
	 * (`PassLib::cancelPayment()`), règlement négatif, rend son échéance à régler, et celui qui la règle de nouveau
	 * lui donne sa date. Les règlements se lisent sur la vente seule, comme son montant réglé
	 * (`\payment\PaymentTransactionLib::recalculate()`) : un règlement repris par une facture d'acompte ou par la facture
	 * finale garde sa vente, le lire aussi sur la facture le compterait deux fois. La structure de l'abonnement les
	 * borne aussi : la vente d'un abonnement n'a de règlements que de sa structure, et rien ne doit en compter d'autres.
	 */
	public static function fill(Pass $e): void {

		$e->expects(['structure', 'sale', 'price']);

		$e['cPayment'] = self::getByPass($e);

		if($e['cPayment']->empty()) {
			return;
		}

		$cPaymentPaid = \payment\Payment::model()
			->select(['amountIncludingVat', 'paidAt'])
			->whereStructure($e['structure'])
			->whereSale($e['sale'])
			->whereStatus(\payment\Payment::PAID)
			->sort(['paidAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$paid = [];
		$total = 0.0;

		foreach($cPaymentPaid as $ePaymentPaid) {
			$total = round($total + $ePaymentPaid['amountIncludingVat'], 2);
			$paid[] = [$total, $ePaymentPaid['paidAt']];
		}

		$due = 0.0;

		foreach($e['cPayment'] as $ePayment) {

			$due = round($due + $ePayment['amount'], 2);

			// L'échéance lit le statut et la structure de son abonnement pour dire sa relance (`Payment::getPendingReminder()`)
			$ePayment['pass'] = $e;

			$ePayment['paid'] = ($total >= $due);
			$ePayment['paidAt'] = NULL;
			$ePayment['late'] = ($ePayment['paid'] === FALSE and $ePayment['dueAt'] < \Clock::date());

			if($ePayment['paid']) {

				foreach(array_reverse($paid) as [$covered, $paidAt]) {

					if($covered < $due) {
						break;
					}

					$ePayment['paidAt'] = $paidAt;

				}

			}

		}

		$e['paymentPaid'] = $total;
		$e['paymentTotal'] = $due;
		$e['paymentRemaining'] = round($e['price'] - $total, 2);

		// Ce que les échéances demandent encore, que le client lit sous son échéancier : une livraison annulée avec son
		// avoir ou une résiliation les ramène au dû (`truncate()`), quand le prix reste celui de la souscription
		$e['paymentLeft'] = max(0.0, round($due - $total, 2));

	}

	/**
	 * L'e-mail du jour de l'échéance, le matin (`pass/cron/payment`), pour les structures où le package est ouvert
	 * (`PassSetting::$structures`). Il ne part que le jour même, son texte disant que l'échéance tombe aujourd'hui.
	 *
	 * @return int le nombre d'échéances dont l'e-mail est parti
	 */
	public static function emailDue(): int {

		$sent = 0;

		foreach(PassSetting::$structures as $structureId) {

			$eStructure = \structure\StructureLib::getById($structureId);

			if($eStructure->notEmpty()) {
				$sent += self::emailDueByStructure($eStructure);
			}

		}

		return $sent;

	}

	/**
	 * Les échéances du jour de la structure, d'un abonnement en cours ou terminé : une offre COUNT a des échéances
	 * mensuelles après sa dernière livraison. Une échéance déjà couverte par les règlements n'en reçoit pas, donc jamais
	 * la 1re réglée à l'ajout. Une échéance qui échoue ne prive pas les suivantes de leur tour.
	 */
	public static function emailDueByStructure(\structure\Structure $eStructure): int {

		$cPass = Pass::model()
			->select(Pass::getSelection())
			->whereId('IN', new PaymentModel()
				->select('pass')
				->whereStructure($eStructure)
				->whereDueAt('IN', [\Clock::date(), self::getYesterday()])
				->whereEmailedAt(NULL)
				->getSql())
			->whereStatus('IN', [Pass::ACTIVE, Pass::CLOSED])
			->getCollection();

		$sent = 0;

		foreach($cPass as $ePass) {

			try {
				self::fill($ePass);
			}
			catch(\Throwable $exception) {
				trigger_error('Due emails of pass #'.$ePass['id'].' not read: '.$exception->getMessage(), E_USER_WARNING);
				continue;
			}

			foreach($ePass['cPayment'] as $ePayment) {

				// Une échéance débitée ce matin sur la carte reçoit son e-mail, qui dit le montant débité. Celle que la carte
				// débite encore, ou débitera demain matin, reçoit le sien de l'issue du débit (`emailCardResult()`)
				if(
					(
						$ePayment['dueAt'] !== \Clock::date() and
						self::isCardEmailDropped($ePass, $ePayment) === FALSE
					) or
					$ePayment['emailedAt'] !== NULL or
					($ePayment['paid'] and $ePayment['card'] !== Payment::PAID) or
					self::isCardEmailHeld($ePass, $ePayment)
				) {
					continue;
				}

				$ePayment['cardDebited'] = self::getCardDebited($ePayment);

				try {

					if(self::emailPayment($ePass, $ePayment)) {
						$sent++;
					}

				}
				catch(\Throwable $exception) {
					trigger_error('Due email of pass payment #'.$ePayment['id'].' not sent: '.$exception->getMessage(), E_USER_WARNING);
				}

			}

		}

		return $sent;

	}

	/**
	 * L'e-mail de cagnotte basse, le matin (`pass/cron/wallet:low`), pour les structures où le package est ouvert
	 * (`PassSetting::$structures`).
	 *
	 * @return int le nombre d'abonnements dont l'e-mail est parti
	 */
	public static function emailWalletLow(): int {

		$sent = 0;

		foreach(PassSetting::$structures as $structureId) {

			$eStructure = \structure\StructureLib::getById($structureId);

			if($eStructure->notEmpty()) {
				$sent += self::emailWalletLowByStructure($eStructure);
			}

		}

		return $sent;

	}

	/**
	 * Les abonnements en cours d'une offre réglée par la cagnotte dont le solde libre ne couvre plus les parts dues et
	 * les deux prochaines livraisons (`fillWalletLow()`). L'e-mail part une fois, puis un crédit de la cagnotte le réarme :
	 * il repart quand le dernier crédit est postérieur au dernier envoi. Un abonnement qui échoue ne prive pas les
	 * suivants de leur tour.
	 */
	public static function emailWalletLowByStructure(\structure\Structure $eStructure): int {

		$cPass = Pass::model()
			->select(Pass::getSelection())
			->whereStructure($eStructure)
			->whereOffer('IN', new OfferModel()
				->select('id')
				->whereStructure($eStructure)
				->wherePaymentMode(Offer::WALLET)
				->getSql())
			->whereStatus(Pass::ACTIVE)
			->getCollection();

		$sent = 0;

		foreach($cPass as $ePass) {

			try {

				if($ePass->acceptWalletEmail() === FALSE) {
					continue;
				}

				self::fillWalletLow($ePass);

				if(
					$ePass['walletMissing'] > 0.0 and
					self::emailWallet($ePass)
				) {
					$sent++;
				}

			}
			catch(\Throwable $exception) {
				trigger_error('Wallet low email of pass #'.$ePass['id'].' not sent: '.$exception->getMessage(), E_USER_WARNING);
			}

		}

		return $sent;

	}

	/**
	 * Ce que la cagnotte doit couvrir : les parts des livraisons faites que la cagnotte n'a pas réglées, puis les parts
	 * des deux prochaines livraisons à faire, chacune dans `cDeliveryWallet` avec son montant (`walletAmount`) et son
	 * état (`walletDue`). `walletBalance` est le solde de la cagnotte, `walletMissing` ce qui manque à son solde libre de la cagnotte, net de ce que les autres
	 * usages y retiennent (`\payment\WalletLib::getReserved()`), et `walletRefill` dit si le client peut la recharger
	 * par carte, depuis son compte. `walletPublic` dit si la structure montre le solde à ses clients : éteint, l'e-mail
	 * le tait.
	 */
	public static function fillWalletLow(Pass $ePass): void {

		$ePass->expects(['structure', 'sale', 'price', 'deliveries', 'customer' => ['wallet', 'user']]);

		$cDelivery = DeliveryLib::getByPass($ePass);

		$cDeliveryDone = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE);
		$cDeliveryNext = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED, limit: 2);

		$paid = \payment\Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereSale($ePass['sale'])
			->whereStatus(\payment\Payment::PAID)
			->getCollection()
			->sum('amountIncludingVat');

		$cDeliveryWallet = new \Collection();

		// Les parts dans l'ordre du débit, faites puis à faire, chacune celle de sa position (`PassLib::debitWallet()`)
		$positions = [];

		foreach($cDeliveryDone as $eDelivery) {

			$positions[] = $eDelivery['position'];

			$share = DeliveryLib::getCumulatedByPositions($ePass, [$eDelivery['position']]);
			$unpaid = round(min($share, DeliveryLib::getCumulatedByPositions($ePass, $positions) - $paid), 2);

			if($unpaid > 0.0) {
				$eDelivery['walletAmount'] = $unpaid;
				$eDelivery['walletDue'] = TRUE;
				$cDeliveryWallet[$eDelivery['id']] = $eDelivery;
			}

		}

		foreach($cDeliveryNext as $eDelivery) {

			$positions[] = $eDelivery['position'];

			$eDelivery['walletAmount'] = DeliveryLib::getCumulatedByPositions($ePass, [$eDelivery['position']]);
			$eDelivery['walletDue'] = FALSE;
			$cDeliveryWallet[$eDelivery['id']] = $eDelivery;

		}

		$eCustomer = $ePass['customer'];
		$eCustomer['structure'] = $ePass['structure'];

		$needed = max(0.0, DeliveryLib::getCumulatedByPositions($ePass, $positions) - $paid);
		// Une fiche sans cagnotte ouverte n'a rien pour régler ses parts
		$balance = ($eCustomer['wallet'] === NULL) ? 0.0 : $eCustomer['wallet'];
		$available = $balance - \payment\WalletLib::getReserved($eCustomer);

		$ePass['cDeliveryWallet'] = $cDeliveryWallet;
		$ePass['walletBalance'] = $balance;
		$ePass['walletPublic'] = $ePass['structure']->conf(\selling\Configuration::class)['walletPublic'];
		$ePass['walletMissing'] = round(max(0.0, $needed - $available), 2);
		$ePass['walletRefill'] = (
			$eCustomer['user']->notEmpty() and
			$eCustomer->acceptPublicWalletOnline()
		);

	}

	/**
	 * Ce que le client d'un abonnement en cours réglé par la cagnotte lit sur la commande de sa souscription, à partir de ce que
	 * la page a déjà lu (`PassLib::fillDeliveries()`, les règlements de la vente `$eSale`) : la part d'une livraison
	 * `walletShare`, ou NULL quand la dernière prend un reste et que les parts diffèrent, le nombre de livraisons faites
	 * que la cagnotte a réglées en entier `walletDone`, dans l'ordre du débit (`PassLib::debitWallet()`), et son solde
	 * `walletBalance`, que la structure choisit de montrer à ses clients (`walletPublic`), NULL sinon.
	 *
	 * Une livraison faite reste due quand le solde libre de la cagnotte ne couvre pas sa part entière, et le prochain
	 * crédit la règle (`PaymentObserverLib::walletCreated()`) : `walletDue` compte ces livraisons, `walletLeft` dit ce
	 * qu'elles demandent, `walletShort` que le solde libre ne couvre pas la plus ancienne, et `walletRefill` que le client qui lit peut
	 * recharger sa cagnotte par carte depuis son compte, la porte de `/payment/wallet:refill`.
	 */
	public static function fillWalletCustomer(Pass $ePass, \selling\Sale $eSale): void {

		$ePass->expects(['price', 'deliveries', 'cDelivery', 'cDeliveryDone']);
		$eSale->expects(['cPayment', 'structure', 'customer' => ['wallet', 'user']]);

		$shares = [];

		foreach($ePass['cDelivery'] as $eDelivery) {
			if($eDelivery['status'] !== Delivery::CANCELED) {
				$shares[] = DeliveryLib::getCumulatedByPositions($ePass, [$eDelivery['position']]);
			}
		}

		$paid = $eSale['cPayment']
			->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID)
			->sum('amountIncludingVat');

		$positions = $ePass['cDeliveryDone']->getColumn('position');
		sort($positions);

		$done = 0;

		foreach($positions as $index => $position) {
			if(round(DeliveryLib::getCumulatedByPositions($ePass, array_slice($positions, 0, $index + 1)) - $paid, 2) <= 0.0) {
				$done++;
			}
		}

		$ePass['walletShare'] = (count(array_unique($shares)) === 1) ? $shares[0] : NULL;
		$ePass['walletDone'] = $done;
		$ePass['walletPublic'] = $eSale['structure']->conf(\selling\Configuration::class)['walletPublic'];
		// Une fiche sans cagnotte ouverte n'a rien à débiter, comme dans l'e-mail de cagnotte basse (`fillWalletLow()`)
		$balance = ($eSale['customer']['wallet'] === NULL) ? 0.0 : $eSale['customer']['wallet'];

		$ePass['walletBalance'] = $ePass['walletPublic'] ? $balance : NULL;

		$ePass['walletDue'] = count($positions) - $done;
		$ePass['walletLeft'] = round(max(0.0, DeliveryLib::getCumulatedByPositions($ePass, $positions) - $paid), 2);
		$ePass['walletShort'] = FALSE;
		$ePass['walletRefill'] = FALSE;

		if($ePass['walletDue'] > 0) {

			$eCustomer = $eSale['customer'];
			$eCustomer['structure'] = $eSale['structure'];

			// Le débit va par parts entières, de la plus ancienne : la cagnotte ne règle rien tant que son solde libre
			// ne couvre pas ce que demande la première livraison due
			$first = round(DeliveryLib::getCumulatedByPositions($ePass, array_slice($positions, 0, $done + 1)) - $paid, 2);

			$ePass['walletShort'] = (round($balance - \payment\WalletLib::getReserved($eCustomer), 2) < $first);
			$ePass['walletRefill'] = (
				$eCustomer->canPublic() and
				$eCustomer->acceptPublicWalletOnline()
			);

		}

	}

	/**
	 * L'e-mail de cagnotte basse, réservé avant l'envoi comme celui d'une échéance (`emailPayment()`) : la réservation ne
	 * passe que si la date d'envoi n'a pas bougé depuis la lecture, et un échec d'envoi la défait.
	 */
	private static function emailWallet(Pass $ePass): bool {

		$emails = $ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE);

		if($emails === []) {
			return FALSE;
		}

		// Ce qui reste à livrer, que l'e-mail dit, se lit avant la réservation de l'envoi
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		Pass::model()->beginTransaction();

		try {

			if(PassLib::reserveWalletEmail($ePass) === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			self::send($ePass, MailUi::getWalletLowMail($ePass), $emails);

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * L'e-mail du jour de l'échéance attend l'issue du débit : la carte le tient en cours ou illisible, ou le retentera
	 * demain matin, enregistrée pour cette échéance, que ce soit après le débit du matin ou après un débit libéré. Un
	 * débit que le lendemain refuse encore (`Payment::acceptCardDebit()`) envoie l'e-mail à son tour
	 * (`emailCardResult()`), un jour plus tard ; une carte retirée d'ici là, le lendemain à 08:00 (`isCardEmailDropped()`).
	 * Le client ne reçoit jamais « à régler » pour une échéance que sa carte débite ensuite.
	 */
	private static function isCardEmailHeld(Pass $ePass, Payment $ePayment): bool {

		return (
			in_array($ePayment['card'], [Payment::PROCESSING, Payment::UNKNOWN], TRUE) or
			(
				$ePayment['card'] === NULL and
				$ePass->hasCard() and
				$ePayment['dueAt'] >= substr($ePass['cardConsentAt'], 0, 10)
			)
		);

	}

	/**
	 * L'échéance d'hier dont l'e-mail attendait le débit de ce matin (`isCardEmailHeld()`), et dont la carte a été
	 * retirée après le débit d'hier : aucun débit ne vient, l'e-mail ordinaire part ce matin.
	 */
	private static function isCardEmailDropped(Pass $ePass, Payment $ePayment): bool {

		return (
			$ePayment['dueAt'] === self::getYesterday() and
			$ePayment['card'] === NULL and
			$ePass['cardStoppedAt'] !== NULL and
			$ePass['cardStoppedAt'] >= $ePayment['dueAt'].' '.self::CARD_HOUR
		);

	}

	private static function getYesterday(): string {
		return date('Y-m-d', strtotime(\Clock::date().' - 1 day'));
	}

	// Le montant que la carte a débité, que l'e-mail de l'échéance dit
	private static function getCardDebited(Payment $ePayment): ?float {

		if($ePayment['card'] !== Payment::PAID) {
			return NULL;
		}

		return (float)\payment\Payment::model()
			->whereId($ePayment['cardPayment'])
			->whereStructure($ePayment['structure'])
			->getValue('amountIncludingVat');

	}

	/**
	 * L'e-mail d'une échéance dont le débit se tranche après l'e-mail du jour (`DUE_HOUR`), qui l'a laissée à son issue
	 * (`isCardEmailHeld()`) : débitée, il dit le montant ; libérée sans autre débit à venir, ou encore illisible après la
	 * reprise de nuit (`$retried`), c'est l'e-mail ordinaire et son lien. Un débit qui devient illisible attend cette
	 * reprise, qui le tranche le plus souvent en refus, avec son propre e-mail. Un débit encore en cours attend son issue, une échéance libérée dont la carte reste
	 * enregistrée attend le débit du lendemain, et un refus a son propre e-mail (`fallBackCard()`). Avant l'heure de
	 * l'e-mail du jour, celui-ci s'en charge.
	 */
	private static function emailCardResult(Payment $e, string $outcome, bool $retried): void {

		$ePass = PassLib::getById($e['pass']['id'], Pass::getSelection());

		if($ePass->empty()) {
			return;
		}

		self::fill($ePass);

		$ePayment = $ePass['cPayment']->find(fn(Payment $ePaymentPass) => $ePaymentPass->is($e))->first() ?? new Payment();

		if(
			$ePayment->empty() or
			$ePayment['emailedAt'] !== NULL or
			$ePayment['dueAt'] > \Clock::date() or
			($ePayment['dueAt'] === \Clock::date() and substr(\Clock::datetime(), 11, 5) < self::DUE_HOUR) or
			in_array($ePass['status'], [Pass::ACTIVE, Pass::CLOSED], TRUE) === FALSE
		) {
			return;
		}

		$send = match($ePayment['card']) {
			Payment::PAID => TRUE,
			Payment::UNKNOWN => $retried,
			Payment::PROCESSING, Payment::FAILED => FALSE,
			NULL => (
				$ePayment['paid'] === FALSE and
				($outcome !== PassCardLib::RELEASED or $ePass->hasCard() === FALSE)
			),
		};

		if($send === FALSE) {
			return;
		}

		$ePayment['cardDebited'] = self::getCardDebited($ePayment);

		self::emailPayment($ePass, $ePayment);

	}

	/**
	 * L'e-mail d'une échéance, réservé avant l'envoi comme la relance des impayés d'une AMAP
	 * (`\amap\DistributionLib::reserveUnpaidEmail()`) : une seconde passe qui croise la première ne le renvoie pas.
	 * L'envoi n'écrit que l'e-mail en attente (`\mail\SendLib`), dans la même transaction : un échec défait aussi la
	 * réservation, et l'échéance repart à la passe suivante du jour.
	 */
	private static function emailPayment(Pass $ePass, Payment $ePayment): bool {

		$emails = $ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE);

		if($emails === []) {
			return FALSE;
		}

		// Ce qui reste à livrer, que l'e-mail dit, se lit avant la réservation de l'envoi
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		Payment::model()->beginTransaction();

		try {

			$ePayment['emailedAt'] = \Clock::datetime();

			if(Payment::model()
				->select(['emailedAt'])
				->whereEmailedAt(NULL)
				->update($ePayment) !== 1) {
				Payment::model()->commit();
				return FALSE;
			}

			self::send($ePass, MailUi::getDueMail($ePass, $ePayment, $ePayment['cardDebited']), $emails);

		}
		catch(\Throwable $exception) {
			Payment::model()->rollBack();
			throw $exception;
		}

		Payment::model()->commit();

		return TRUE;

	}

	/**
	 * La relance d'une échéance passée et non réglée, envoyée par le producteur depuis la fiche, la 1re puis la 2e
	 * (`Payment::getPendingReminder()`), jamais celle que la carte du client va débiter (`Payment::acceptRemind()`). La
	 * vente de la souscription se relit sous verrou, comme chez chaque écrivain de ses règlements : un règlement noté
	 * en même temps est vu avant de relancer. La date de la relance se réserve avant l'envoi : deux clics ne font
	 * partir qu'une relance. Un refus ne suit aucune écriture : il valide la
	 * transaction, qui ne fait que lever le verrou, au lieu de la défaire, ce qui viderait aussi celle de l'appelant.
	 */
	public static function remind(Payment $ePayment): void {

		$ePayment->expects(['id', 'pass', 'position']);

		\selling\Sale::model()->beginTransaction();

		// Une lecture qui lève défait la transaction, qui ne porte encore que le verrou de la vente
		try {

			$ePass = PassLib::getById($ePayment['pass']['id'], Pass::getSelection());

			\selling\Sale::model()
				->select(['id'])
				->whereId($ePass['sale'])
				->getForUpdate();

			PassLib::fillCard($ePass);

			$ePaymentRead = $ePass['cPayment'][$ePayment['position']];

			$reminder = $ePaymentRead->acceptRemind() ? $ePaymentRead->getPendingReminder() : NULL;
			$emails = $ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE);

		}
		catch(\Throwable $exception) {
			\selling\Sale::model()->rollBack();
			throw $exception;
		}

		$fw = new \FailWatch();

		if($reminder === NULL) {
			Payment::fail('noReminder');
		} else if($emails === []) {
			\selling\Pdf::fail('noCustomerEmail');
		}

		$fw->validate(onKo: fn() => \selling\Sale::model()->commit());

		$property = match($reminder) {
			\selling\Invoice::REMINDER_FIRST => 'remindedAt',
			\selling\Invoice::REMINDER_SECOND => 'secondRemindedAt',
		};

		$ePaymentRead[$property] = \Clock::date();

		$mPayment = Payment::model()->select([$property]);

		if($reminder === \selling\Invoice::REMINDER_FIRST) {
			$mPayment->whereRemindedAt(NULL);
		} else {
			$mPayment->whereSecondRemindedAt(NULL);
		}

		if($mPayment->update($ePaymentRead) !== 1) {
			Payment::fail('noReminder');
		}

		$fw->validate(onKo: fn() => \selling\Sale::model()->commit());

		try {
			self::send($ePass, MailUi::getReminderMail($ePass, $ePaymentRead, $reminder), $emails);
		}
		catch(\Throwable $exception) {
			\selling\Sale::model()->rollBack();
			throw $exception;
		}

		\selling\Sale::model()->commit();

	}

	// Un message par adresse, pour qu'aucun destinataire ne voie les autres, comme la relance d'une facture
	public static function send(Pass $ePass, array $content, array $emails): void {

		$eStructure = $ePass['structure'];

		foreach($emails as $email) {

			new \mail\SendLib()
				->setStructure($eStructure)
				->setCustomer($ePass['customer'])
				->setFromName($eStructure['name'])
				->setTo($email)
				->setReplyTo($eStructure['legalEmail'])
				->setContent(...$content)
				->send();

		}

	}

	/**
	 * Ce que les abonnés de la console et de la liste de préparation doivent déjà, chacun sous deux propriétés.
	 * `paymentLate` : la date de la première échéance passée que les règlements payés de la souscription ne couvrent
	 * pas, comme sur la fiche (`fill()`), NULL quand aucune ne l'est. `owed` : le reste dû, ce qu'il doit des seules
	 * échéances passées, une échéance à venir n'étant pas encore une dette ; réglé en une fois, il doit tout son reste
	 * depuis la souscription, et jamais plus que le reste de sa fiche (`getSettledRemaining()`).
	 *
	 * Deux requêtes pour toute la liste, sur les seuls abonnés qui doivent encore quelque chose
	 * (`fillSettledByPasses()`, posé sur chacun pour sa rangée) : un abonnement soldé ne doit rien, même si sa vente
	 * reste « Payée partiellement ». Les échéances à venir se lisent aussi : sans elles, un abonné réglé en une fois ne
	 * se distinguerait pas de celui dont aucune échéance n'est encore passée.
	 */
	public static function fillLate(\Collection $ccPass): void {

		$cPassAll = new \Collection();

		foreach($ccPass as $cPass) {
			$cPassAll->mergeCollection($cPass, reindex: FALSE);
		}

		self::fillSettledByPasses($cPassAll);

		$cPassUnpaid = new \Collection();

		foreach($cPassAll as $ePass) {

			$ePass['paymentLate'] = NULL;
			$ePass['owed'] = 0.0;

			if($ePass['isSettled'] === FALSE) {
				$cPassUnpaid[$ePass['id']] = $ePass;
			}

		}

		if($cPassUnpaid->empty()) {
			return;
		}

		$ccPayment = Payment::model()
			->select(['pass', 'position', 'dueAt', 'amount'])
			->wherePass('IN', $cPassUnpaid)
			->sort(['position' => SORT_ASC])
			->getCollection(NULL, NULL, ['pass', 'position']);

		$today = \Clock::date();

		// La console est celle d'une seule structure, qui borne les règlements comme dans `fill()`
		$paid = ($ccPayment->empty()) ? [] : \payment\Payment::model()
			->select(['sale', 'total' => new \Sql('SUM(amountIncludingVat)', 'float')])
			->whereStructure($cPassUnpaid->first()['structure'])
			->whereSale('IN', $cPassUnpaid->getColumnCollection('sale'))
			->whereStatus(\payment\Payment::PAID)
			->group('sale')
			->getCollection(index: 'sale')
			->makeArray(fn(\payment\Payment $ePayment) => round($ePayment['total'], 2), preserveKeys: TRUE);

		foreach($cPassUnpaid as $passId => $ePass) {

			if($ccPayment->offsetExists($passId) === FALSE) {
				$ePass['owed'] = $ePass->getSettledRemaining();
				continue;
			}

			$covered = $paid[$ePass['sale']['id']] ?? 0.0;
			$due = 0.0;

			foreach($ccPayment[$passId] as $ePayment) {

				if($ePayment['dueAt'] >= $today) {
					break;
				}

				$due = round($due + $ePayment['amount'], 2);

				if(
					$ePass['paymentLate'] === NULL and
					$covered < $due
				) {
					$ePass['paymentLate'] = $ePayment['dueAt'];
				}

			}

			// Réglé en avance sur ses échéances, il ne doit rien. Les échéances ne suivent le réglé qu'à la troncature
			// (`truncate()`), qui les garde au reçu quand il dépasse le dû : un règlement retiré ensuite laisse des
			// échéances plus hautes que ce qu'il doit, que borne le reste de sa fiche
			$ePass['owed'] = max(0.0, min($ePass->getSettledRemaining(), round($due - $covered, 2)));

		}

	}

	/**
	 * Le montant que le panneau de règlement de la souscription propose : ce qui manque pour couvrir la première échéance
	 * non réglée (`getNextPayment()`). NULL pour une vente qui n'est pas une souscription en plusieurs fois, ou dont
	 * toutes les échéances sont réglées.
	 */
	public static function getNext(\selling\Sale $eSale): ?float {

		$ePayment = self::getNextPayment($eSale);

		return $ePayment->empty() ? NULL : $ePayment['amountLeft'];

	}

	/**
	 * La première échéance non réglée d'une souscription en plusieurs fois, qui est aussi la plus en retard puisque les
	 * échéances se couvrent dans l'ordre, avec `amountLeft`, ce qui manque pour la couvrir : le panneau de règlement
	 * ouvert depuis la fiche la nomme et propose ce montant. Vide pour une vente qui n'est pas une souscription en
	 * plusieurs fois, ou dont toutes les échéances sont réglées.
	 */
	public static function getNextPayment(\selling\Sale $eSale): Payment {

		$eSale->expects(['pass', 'duplicateOf']);

		if($eSale->isPassSubscription() === FALSE) {
			return new Payment();
		}

		$eSale->expects(['structure', 'priceIncludingVat']);

		$ePass = new Pass([
			'id' => $eSale['pass']['id'],
			'structure' => $eSale['structure'],
			'sale' => $eSale,
			'price' => $eSale['priceIncludingVat'],
		]);

		self::fill($ePass);

		$due = 0.0;

		foreach($ePass['cPayment'] as $ePayment) {

			$due = round($due + $ePayment['amount'], 2);

			if($ePayment['paid'] === FALSE) {

				$ePayment['amountLeft'] = round($due - $ePass['paymentPaid'], 2);

				return $ePayment;

			}

		}

		return new Payment();

	}

	/**
	 * Le réglé qui couvre chaque échéance d'une souscription en plusieurs fois, dans l'ordre : le panneau de règlement en
	 * tire le montant d'un règlement ajouté, celui qui mène le total renseigné à l'échéance suivante. Vide pour une vente
	 * qui n'est pas une souscription en plusieurs fois.
	 */
	public static function getSteps(\selling\Sale $eSale): array {

		$eSale->expects(['pass', 'duplicateOf']);

		if($eSale->isPassSubscription() === FALSE) {
			return [];
		}

		return self::getStepsByPass($eSale['pass']);

	}

	/**
	 * Les marches de réglé d'une souscription : le cumul des parts de ses livraisons sur une offre réglée par la cagnotte
	 * (`DeliveryLib::getCumulatedByPositions()`), que la cagnotte seule débite (`\selling\Sale::acceptManualPayment()`),
	 * et le cumul de ses échéances sinon. Les parts se cumulent dans l'ordre où `PassLib::debitWallet()` les débite, les
	 * livraisons faites puis celles à faire, chacune par position : chaque débit tombe sur une marche, une livraison
	 * annulée comprise.
	 */
	private static function getStepsByPass(Pass $ePass): array {

		$ePassRead = Pass::model()
			->select(['id', 'price', 'deliveries', 'offer' => ['paymentMode']])
			->whereId($ePass)
			->get();

		if($ePassRead->notEmpty() and $ePassRead['offer']->isWallet()) {

			$cDelivery = Delivery::model()
				->select(['position', 'status'])
				->wherePass($ePassRead)
				->whereStatus('IN', [Delivery::DONE, Delivery::PLANNED])
				->sort(['position' => SORT_ASC])
				->getCollection();

			$positions = array_merge(
				$cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE)->getColumn('position'),
				$cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED)->getColumn('position')
			);

			$steps = [];

			for($number = 1; $number <= count($positions); $number++) {
				$steps[] = DeliveryLib::getCumulatedByPositions($ePassRead, array_slice($positions, 0, $number));
			}

			return $steps;

		}

		$steps = [];
		$due = 0.0;

		foreach(Payment::model()
			->select(['amount'])
			->wherePass($ePass)
			->sort(['position' => SORT_ASC])
			->getColumn('amount') as $amount) {

			$due = round($due + $amount, 2);
			$steps[] = $due;

		}

		return $steps;

	}

	/**
	 * Ce que doit le client d'un abonnement résilié. Sans facture finale, la somme de ses factures d'acompte, dont les
	 * avoirs d'acompte retranchent ce qui est rendu (`\selling\InvoiceLib::createDepositCreditNote()`) ; avec elle, la
	 * souscription moins ses avoirs de livraisons (`PassLib::refund()`).
	 */
	public static function getDue(Pass $e, \selling\Sale $eSale): float {

		$eSale->expects(['id', 'invoice', 'priceIncludingVat']);

		if($eSale['invoice']->empty()) {

			$due = \selling\Invoice::model()
				->whereDepositSale($eSale)
				->whereStatus('!=', \selling\Invoice::CANCELED)
				->getValue(new \Sql('SUM(priceIncludingVat)', 'float'));

			return round($due ?? 0.0, 2);

		}

		$credited = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->whereDuplicateOf($eSale)
			->wherePass($e)
			->getValue(new \Sql('SUM(m1.priceIncludingVat)', 'float'));

		return round($eSale['priceIncludingVat'] + ($credited ?? 0.0), 2);

	}

	/**
	 * Ce que la fiche dit du réglé, rapporté au dû (`settledPaid`, `settledDue`), et si elle le lit après l'avoir
	 * (`credited`). Résilié, ou en cours avec une finale qui porte l'avoir des livraisons annulées, c'est le réglé net des
	 * remboursements sur le dû après l'avoir, les montants de la tête (`getPaid()`, `getDue()`) : le réglé de la
	 * souscription sur son prix compterait l'acompte rendu, et un dû que la résiliation a réduit. Sinon, le réglé sur le
	 * prix : sans avoir de livraison, aucun remboursement n'est noté hors de la souscription, et ce réglé est aussi celui
	 * des échéances (`fill()`). En cours, seule la finale porte l'avoir : avant elle, le dû ne compte que les acomptes.
	 *
	 * L'état de règlement de la fiche (`settledStatus`) est celui de l'abonnement quand il a un trop-perçu : la pièce
	 * qui porte les règlements n'en est qu'une part, et dirait « Payé partiellement » d'une vente dont l'acompte a été
	 * rendu. C'est aussi le sien quand ses avoirs couvrent la finale (`isFinalCovered()`) : la finale garde son état
	 * en base, « Payé partiellement » ou « Non payé », et l'abonnement est payé (`finalCovered`). Sans rien de réglé, il
	 * n'y a pas de paiement à dire, et la fiche n'en dit aucun. Sinon, c'est celui de la pièce (`NULL`). La fiche lue après l'avoir
	 * (`credited`) chiffre le trop-perçu dans sa tête, net des avoirs, et la pièce ne le chiffre pas une seconde fois.
	 *
	 * `isSettled` dit si l'abonnement ne doit plus rien. Après l'avoir, la vente reste « Payée partiellement » d'une
	 * échéance que la résiliation a retirée : seul ce que l'abonnement doit encore en juge.
	 */
	public static function fillSettled(Pass $e, \selling\Sale $eSale): void {

		$e->expects(['status', 'paid', 'due', 'overpaid']);

		$eSale->expects(['invoice', 'priceIncludingVat']);

		$e['finalCovered'] = self::isFinalCovered($eSale, $e['paid'], $e['due']);

		if($e['overpaid'] > 0) {
			$e['settledStatus'] = \selling\Sale::OVERPAID;
		} else if(
			$e['finalCovered'] and
			$e['paid'] > 0.0
		) {
			$e['settledStatus'] = \selling\Sale::PAID;
		} else {
			$e['settledStatus'] = NULL;
		}

		$e['credited'] = (
			$e['status'] === Pass::CANCELED or
			(
				$eSale['invoice']->notEmpty() and
				$e['due'] < $eSale['priceIncludingVat']
			)
		);

		if($e['credited']) {
			$e['settledPaid'] = $e['paid'];
			$e['settledDue'] = $e['due'];
			$e['isSettled'] = ($e['paid'] >= $e['due']);
		} else {
			$e['settledPaid'] = $e['paid'];
			$e['settledDue'] = $eSale['priceIncludingVat'];
			$e['isSettled'] = $e->isPaid();
		}

	}

	/**
	 * Ce que dit la fiche du règlement (`fillSettled()`), posé sur chaque abonnement d'une liste : la console, la feuille
	 * de distribution, son export, la vente de livraison et la liste des ventes. Quatre requêtes quel que soit le nombre
	 * d'abonnements, aucune sur une liste vide. Un même abonnement peut y venir plusieurs fois, une par livraison : chacun
	 * reçoit les mêmes valeurs.
	 */
	public static function fillSettledByPasses(\Collection $cPass): void {

		$cPass->expects(['structure', 'status', 'sale' => ['invoice', 'priceIncludingVat', 'paymentStatus']]);

		if($cPass->empty()) {
			return;
		}

		$cSale = new \Collection();

		foreach($cPass as $ePass) {
			$cSale[$ePass['sale']['id']] = $ePass['sale'];
		}

		$ccSaleCredit = self::getCreditNotesBySales($cSale);
		$settled = self::getSettledBySales($cSale, $ccSaleCredit, $cPass->getColumnCollection('structure'));

		foreach($cPass as $ePass) {

			['paid' => $paid, 'due' => $due] = $settled[$ePass['sale']['id']];

			$ePass['paid'] = $paid;
			$ePass['due'] = $due;
			$ePass['overpaid'] = self::getOverpaidFrom($ePass['status'], $ePass['sale'], $paid, $due);

			self::fillSettled($ePass, $ePass['sale']);

		}

	}

	/**
	 * Ce que le client a réglé au-delà de ce qu'il doit, à lui rendre : après une résiliation, ou une livraison annulée
	 * sur un abonnement qui court. Sans facture finale, ce qu'il doit est ce que ses acomptes ont facturé.
	 *
	 * Un abonnement qui court n'a de trop-perçu qu'avec sa finale, seule à porter ce qu'il doit : sans elle, un
	 * acompte en attente de génération ou une vente reprise en comptabilité (`invoiceOnPayment()`) laissent ses
	 * acomptes en dessous du réglé, sans rien à rendre. Hors cagnotte, une livraison ne s'annule d'ailleurs que
	 * facturée (`Delivery::acceptCancel()`).
	 *
	 * `$cSaleCredit` porte les avoirs de livraisons déjà lus (`getCreditNotes()`), transmis à `getPaid()`.
	 */
	public static function getOverpaid(Pass $e, \selling\Sale $eSale, ?\Collection $cSaleCredit = NULL): float {

		$e->expects(['status']);
		$eSale->expects(['invoice']);

		if($e['status'] !== Pass::CANCELED and $eSale['invoice']->empty()) {
			return 0.0;
		}

		return max(0.0, round(self::getPaid($eSale, $cSaleCredit) - self::getDue($e, $eSale), 2));

	}

	/**
	 * Si les avoirs de livraisons couvrent la finale de la souscription : ils ont ramené le dû sous le prix, et le réglé
	 * net des remboursements (`getPaid()`) atteint ce dû (`getDue()`). La finale garde son état de règlement en base,
	 * qui dit l'argent reçu sur elle : la facture électronique, les filtres du rapprochement bancaire et le recalcul des
	 * règlements (`\payment\PaymentTransactionLib::recalculate()`) le lisent, et une compensation par les avoirs y
	 * serait fausse. Rien n'y reste pourtant à encaisser. Sans avoir, la finale est une facture comme une autre et son
	 * état dit ce qu'elle attend.
	 */
	public static function isFinalCovered(\selling\Sale $eSale, float $paid, float $due): bool {

		$eSale->expects(['invoice', 'priceIncludingVat']);

		return (
			$eSale['invoice']->notEmpty() and
			$due < $eSale['priceIncludingVat'] and
			$paid >= $due
		);

	}

	/**
	 * Les finales que leurs avoirs couvrent (`isFinalCovered()`) parmi des factures, quelles qu'elles soient, indexées
	 * par leur identifiant. Une facture qui porte une autre vente que la souscription n'est jamais couverte : elle
	 * attend aussi le règlement de cette vente, comme pour `\selling\InvoiceLib::getSettled()`. Une facture hors
	 * abonnement ne coûte que la première requête. `applyFinalsNotCovered()` en est le pendant dans une requête.
	 */
	public static function getFinalsCovered(\Collection $cInvoice): \Collection {

		if($cInvoice->empty()) {
			return new \Collection();
		}

		$cSale = \selling\Sale::model()
			->select(['id', 'structure', 'pass', 'invoice', 'priceIncludingVat', 'duplicateOf'])
			->whereInvoice('IN', $cInvoice)
			->getCollection();

		$sales = [];

		foreach($cSale as $eSale) {
			$sales[$eSale['invoice']['id']] = ($sales[$eSale['invoice']['id']] ?? 0) + 1;
		}

		$cInvoiceCovered = new \Collection();

		foreach($cSale as $eSale) {

			if(
				$sales[$eSale['invoice']['id']] === 1 and
				$eSale['pass']->notEmpty() and
				$eSale['duplicateOf']->empty() and
				self::isFinalCovered($eSale, self::getPaid($eSale), self::getDue($eSale['pass'], $eSale))
			) {
				$cInvoiceCovered[$eSale['invoice']['id']] = $eSale['invoice'];
			}

		}

		return $cInvoiceCovered;

	}

	/**
	 * Écarte d'une requête sur les factures la finale que ses avoirs couvrent (`getFinalsCovered()`) : la relance, les
	 * tuiles, la recherche et la notification d'échéance n'ont rien à y encaisser, quel que soit l'état que ses
	 * règlements lui laissent en base.
	 *
	 * Se pose sur une requête de tête, dont `$alias` nomme la table des factures (`m` pour `m1`) : ses propres
	 * sous-requêtes prennent les préfixes `s`, `t` et `u`, qu'une requête citée par une autre occupe déjà.
	 */
	public static function applyFinalsNotCovered(\selling\InvoiceModel $mInvoice, string $alias): void {
		$mInvoice->where('NOT '.self::getFinalCoveredSql(self::getFinalId($alias), 'covered'));
	}

	/**
	 * Ne retient d'une requête sur les factures que la finale que ses avoirs soldent (`getFinalsSettled()`) : couverte,
	 * le réglé net égal au dû, sans trop-perçu à rendre. Même alias et même place que `applyFinalsNotCovered()`.
	 */
	public static function applyFinalsSettled(\selling\InvoiceModel $mInvoice, string $alias): void {
		$mInvoice->where(self::getFinalCoveredSql(self::getFinalId($alias), 'settled'));
	}

	/**
	 * Ne retient d'une requête sur les factures que la finale à trop-perçu (`getFinalsSettled()`) : couverte, le réglé
	 * net au-delà du dû. Même alias et même place que `applyFinalsNotCovered()`. Une finale qui ne sera pas payée n'est
	 * pas à trop-perçu, et la requête l'écarte elle-même par l'état de la facture.
	 */
	public static function applyFinalsOverpaid(\selling\InvoiceModel $mInvoice, string $alias): void {
		$mInvoice->where(self::getFinalCoveredSql(self::getFinalId($alias), 'overpaid'));
	}

	/** Écarte d'une requête sur les factures la finale à trop-perçu, le pendant de `applyFinalsOverpaid()`. */
	public static function applyFinalsNotOverpaid(\selling\InvoiceModel $mInvoice, string $alias): void {
		$mInvoice->where('NOT '.self::getFinalCoveredSql(self::getFinalId($alias), 'overpaid'));
	}

	/**
	 * Écarte d'une requête sur les ventes la souscription dont la finale est couverte (`applyFinalsNotCovered()`) : la
	 * liste des ventes la dit Soldée ou Trop-perçu (`\selling\SaleLib::fillPaymentStatusShown()`), et aucune valeur de
	 * recherche qui attend un règlement ne la retient. Se pose sur la requête de tête, sur la vente `m1`.
	 *
	 * La finale couverte ne porte que sa souscription : sur une requête de ventes, c'est la vente `m1` elle-même. Une
	 * vente sans abonnement n'en est donc jamais une, et le dire d'abord épargne la règle à chacune des autres ventes.
	 */
	public static function applySubscriptionsNotCovered(\selling\SaleModel $mSale): void {

		$covered = self::getFinalCoveredSql('m1.invoice', 'covered');

		$mSale->or(
			fn() => $this->wherePass(NULL),
			fn() => $this->where('NOT '.$covered)
		);

	}

	/**
	 * Ne retient d'une requête sur les ventes que la souscription dont la finale est à trop-perçu
	 * (`applyFinalsOverpaid()`). Même place que `applySubscriptionsNotCovered()`.
	 */
	public static function applySubscriptionsOverpaid(\selling\SaleModel $mSale): void {

		$mSale
			->wherePass('!=', NULL)
			->where(self::getFinalCoveredSql('m1.invoice', 'overpaid'));

	}

	/**
	 * Ne retient d'une requête sur les ventes que la souscription dont la finale est soldée (`applyFinalsSettled()`).
	 * Même place que `applySubscriptionsNotCovered()`.
	 */
	public static function applySubscriptionsSettled(\selling\SaleModel $mSale): void {

		$mSale
			->wherePass('!=', NULL)
			->where(self::getFinalCoveredSql('m1.invoice', 'settled'));

	}

	/** Écarte d'une requête sur les ventes la souscription dont la finale est à trop-perçu, même place. */
	public static function applySubscriptionsNotOverpaid(\selling\SaleModel $mSale): void {

		$overpaid = self::getFinalCoveredSql('m1.invoice', 'overpaid');

		$mSale->or(
			fn() => $this->wherePass(NULL),
			fn() => $this->where('NOT '.$overpaid)
		);

	}

	// La facture de la requête de tête que `$alias` nomme
	private static function getFinalId(string $alias): string {

		return match($alias) {
			'm' => 'm1.id'
		};

	}

	/**
	 * `isFinalCovered()` écrit en SQL, sur la facture `$invoiceId` de la requête de tête, elle-même (`m1.id`) ou celle
	 * d'une vente (`m1.invoice`) : elle ne porte qu'une vente, une souscription d'abonnement dont les avoirs de
	 * livraisons ramènent le dû sous le prix, et que le réglé net des remboursements notés sur ses avoirs atteint
	 * (`covered`), égale (`settled`) ou dépasse (`overpaid`). Chaque somme suit sa lecture en PHP, pour que les deux
	 * écritures de la règle rendent la même chose :
	 * - les avoirs du dû sont ceux du même abonnement, comme `getDue()` (`wherePass()`) ;
	 * - le réglé de la souscription est borné par sa structure, comme `getPaid()` ;
	 * - les remboursements sont ceux des avoirs de tout abonnement, chacun borné par la structure de l'avoir et compté
	 *   jusqu'au montant de l'avoir, comme `getCreditNotes()` et `getRefundedOnCreditNotes()`.
	 * Les montants sont des décimaux, et les sommes en base restent exactes sans arrondi.
	 */
	private static function getFinalCoveredSql(string $invoiceId, string $rule): \Sql {

		// La colonne et l'opérateur se choisissent parmi des littéraux : une chaîne reçue ne compose jamais ce SQL
		$invoiceId = match($invoiceId) {
			'm1.id', 'm1.invoice' => new \Sql($invoiceId)
		};

		$comparison = match($rule) {
			'covered' => '>=',
			'settled' => '=',
			'overpaid' => '>'
		};

		$credited = \selling\SaleLib::whereCreditNote(new \selling\SaleModel(), 't')
			->select(['credited' => new \Sql('COALESCE(SUM(t1.priceIncludingVat), 0)')])
			->whereDuplicateOf(new \Sql('s1.id'))
			->wherePass(new \Sql('s1.pass'))
			->getSql('t');

		$paid = new \payment\PaymentModel()
			->select(['paid' => new \Sql('COALESCE(SUM(t1.amountIncludingVat), 0)')])
			->whereSale(new \Sql('s1.id'))
			->whereStructure(new \Sql('s1.structure'))
			->whereStatus(\payment\Payment::PAID)
			->getSql('t');

		$paidOnCreditNote = new \payment\PaymentModel()
			->select(['paid' => new \Sql('COALESCE(SUM(u1.amountIncludingVat), 0)')])
			->whereSale(new \Sql('t1.id'))
			->whereStructure(new \Sql('t1.structure'))
			->whereStatus(\payment\Payment::PAID)
			->getSql('u');

		$refunded = \selling\SaleLib::whereCreditNote(new \selling\SaleModel(), 't')
			->select(['refunded' => new \Sql('COALESCE(SUM(LEAST(GREATEST(0, -'.$paidOnCreditNote.'), -t1.priceIncludingVat)), 0)')])
			->whereDuplicateOf(new \Sql('s1.id'))
			->wherePass('!=', NULL)
			->getSql('t');

		$other = new \selling\SaleModel()
			->whereInvoice($invoiceId)
			->whereId('!=', new \Sql('s1.id'))
			->existsSql('t');

		return new \selling\SaleModel()
			->whereInvoice($invoiceId)
			->wherePass('!=', NULL)
			->whereDuplicateOf(NULL)
			->where('NOT '.$other)
			->where($credited.' < 0')
			->where($paid.' - '.$refunded.' '.$comparison.' s1.priceIncludingVat + '.$credited)
			->existsSql('s');

	}

	/**
	 * Parmi des souscriptions facturées, celles dont la finale est soldée (`settled`) : ses avoirs de livraisons la
	 * couvrent (`isFinalCovered()`) et déduisent ce que les règlements n'en ont pas payé. Indexé par souscription : le
	 * réglé net des remboursements (`paid`), ce que les avoirs déduisent du prix de la finale (`deducted`), les numéros
	 * des factures de ces avoirs (`creditNotes`) et le jour où elle l'est devenue (`settledAt`), le plus tardif du
	 * dernier règlement de la finale et des factures des avoirs. Tant que l'une de ces factures attend sa génération, ni
	 * les numéros ni le jour ne se disent. Une finale réglée en entier par ses règlements n'y est pas : aucun avoir n'y
	 * déduit rien. Une finale qui n'attend plus de règlement en base, Payé ou Ne sera pas payée, non plus.
	 *
	 * Une finale couverte dont le réglé dépasse le dû attend que le surplus soit rendu : elle est à trop-perçu
	 * (`overpaid`), chiffré comme sur la fiche de l'abonnement (`getOverpaid()`), sauf quand elle ne sera pas payée.
	 *
	 * L'avoir rectifie la facture, il ne la paie pas (CGI, art. 289, I, 5) : la finale garde en base l'état de ses
	 * règlements, et cette lecture ne sert que ce qu'un écran en dit. Quatre requêtes quel que soit le nombre de
	 * souscriptions, aucune sans vente facturée.
	 *
	 * @return array{settled: array<int, array{paid: float, deducted: float, creditNotes: list<string>, settledAt: ?string}>, overpaid: array<int, float>}
	 */
	public static function getFinalsSettled(\Collection $cSale): array {

		$cSale->expects(['id', 'structure', 'invoice', 'priceIncludingVat']);

		$cSaleInvoiced = $cSale->find(fn(\selling\Sale $eSale) => $eSale['invoice']->notEmpty());

		if($cSaleInvoiced->empty()) {
			return ['settled' => [], 'overpaid' => []];
		}

		$ccSaleCredit = self::getCreditNotesBySales($cSaleInvoiced);
		$paidDue = self::getSettledBySales($cSaleInvoiced, $ccSaleCredit, $cSaleInvoiced->getColumnCollection('structure'));

		return self::getFinalsSettledFrom($cSaleInvoiced, $ccSaleCredit, $paidDue);

	}

	/**
	 * Ce que `getFinalsSettled()` dit d'une finale soldée, pour une souscription dont l'appelant a déjà lu les avoirs de
	 * livraisons (`getCreditNotes()`), le réglé (`getPaid()`) et le dû (`getDue()`), comme la fiche de l'abonnement : une
	 * requête, celle des numéros d'avoirs, et aucune quand la finale n'est pas soldée. `NULL` dit qu'elle ne l'est pas.
	 *
	 * @return ?array{paid: float, deducted: float, creditNotes: list<string>, settledAt: ?string}
	 */
	public static function getFinalSettled(\selling\Sale $eSale, \Collection $cSaleCredit, float $paid, float $due): ?array {

		$eSale->expects(['id', 'invoice', 'priceIncludingVat']);

		if($eSale['invoice']->empty()) {
			return NULL;
		}

		$finals = self::getFinalsSettledFrom(
			new \Collection([$eSale['id'] => $eSale]),
			new \Collection([$eSale['id'] => $cSaleCredit]),
			[$eSale['id'] => ['paid' => $paid, 'due' => $due]]
		);

		return $finals['settled'][$eSale['id']] ?? NULL;

	}

	// La règle de `getFinalsSettled()` sur des avoirs, un réglé et un dû déjà lus, par souscription facturée
	private static function getFinalsSettledFrom(\Collection $cSaleInvoiced, \Collection $ccSaleCredit, array $paidDue): array {

		$settled = [];
		$overpaid = [];
		$paidAt = [];
		$cInvoiceCredit = new \Collection();

		foreach($cSaleInvoiced as $eSale) {

			$eSale['invoice']->expects(['paymentStatus', 'paidAt']);

			['paid' => $paid, 'due' => $due] = $paidDue[$eSale['id']];

			if(
				self::isFinalCovered($eSale, $paid, $due) === FALSE or
				$eSale['invoice']['paymentStatus'] === \selling\Invoice::NEVER_PAID
			) {
				continue;
			}

			// Un trop-perçu attend d'être rendu : la finale n'est pas soldée
			if(round($paid - $due, 2) > 0.0) {
				$overpaid[$eSale['id']] = round($paid - $due, 2);
				continue;
			}

			$deducted = round($eSale['priceIncludingVat'] - $paid, 2);

			// Payée en base, la finale le dit elle-même, et une finale que ses règlements paient en entier n'a rien de déduit
			if(
				in_array($eSale['invoice']['paymentStatus'], [NULL, \selling\Invoice::NOT_PAID, \selling\Invoice::PARTIAL_PAID, \selling\Invoice::FAILED], TRUE) === FALSE or
				$deducted <= 0.0
			) {
				continue;
			}

			$settled[$eSale['id']] = ['paid' => $paid, 'deducted' => $deducted, 'creditNotes' => [], 'settledAt' => NULL];
			$paidAt[$eSale['id']] = $eSale['invoice']['paidAt'];

			foreach($ccSaleCredit[$eSale['id']] as $eSaleCredit) {
				if($eSaleCredit['invoice']->notEmpty()) {
					$cInvoiceCredit[$eSaleCredit['invoice']['id']] = $eSaleCredit['invoice'];
				}
			}

		}

		if($settled === []) {
			return ['settled' => [], 'overpaid' => $overpaid];
		}

		$cInvoiceCreditRead = $cInvoiceCredit->empty() ? new \Collection() : \selling\Invoice::model()
			->select(['id', 'number', 'date'])
			->whereId('IN', $cInvoiceCredit)
			->getCollection(index: 'id');

		foreach($settled as $saleId => $values) {

			$creditNotes = [];
			$dates = [$paidAt[$saleId]];

			foreach($ccSaleCredit[$saleId] as $eSaleCredit) {

				$eInvoiceCredit = $eSaleCredit['invoice']->notEmpty() ? ($cInvoiceCreditRead[$eSaleCredit['invoice']['id']] ?? new \selling\Invoice()) : new \selling\Invoice();

				$creditNotes[] = $eInvoiceCredit->empty() ? NULL : $eInvoiceCredit['number'];
				$dates[] = $eInvoiceCredit->empty() ? NULL : $eInvoiceCredit['date'];

			}

			// Un avoir sans numéro attend sa génération, ou sa facture n'est plus en base : la liste se nomme entière ou pas
			// du tout, et le jour qui solde la finale ne se dit pas tant que celui de l'avoir manque
			if(in_array(NULL, $creditNotes, TRUE)) {
				continue;
			}

			$settled[$saleId]['creditNotes'] = $creditNotes;
			$settled[$saleId]['settledAt'] = max(array_filter($dates, fn(?string $date) => $date !== NULL));

		}

		return ['settled' => $settled, 'overpaid' => $overpaid];

	}

	/**
	 * Ce que le client a réglé sur la souscription, remboursements déduits : ceux de la souscription et ceux notés sur
	 * ses avoirs de livraisons (`PassLib::refundOverpaid()`).
	 *
	 * `$cSaleCredit` porte ces avoirs quand l'appelant les a déjà lus (`getCreditNotes()`) ; `NULL` les relit, une
	 * collection vide voulant dire que la souscription n'en a aucun.
	 */
	public static function getPaid(\selling\Sale $eSale, ?\Collection $cSaleCredit = NULL): float {

		$eSale->expects(['structure']);

		// Comme dans `fill()` : la vente d'un abonnement n'a de règlements que de sa structure, rien ne doit en compter d'autres
		$paid = \payment\Payment::model()
			->whereStructure($eSale['structure'])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float'));

		return round(($paid ?? 0.0) + self::getRefundedOnCreditNotes($cSaleCredit ?? self::getCreditNotes($eSale)), 2);

	}

	// Les remboursements notés sur les avoirs de livraisons d'une souscription (`getCreditNotes()`), en négatif, chacun
	// compté jusqu'au montant de son avoir : au-delà, il ne rend rien que l'avoir fonde (`acceptCreditNoteAmount()`)
	public static function getRefundedOnCreditNotes(\Collection $cSaleCredit): float {

		$refunded = 0.0;

		foreach($cSaleCredit as $eSaleCredit) {
			$refunded += min($eSaleCredit['refunded'], abs($eSaleCredit['priceIncludingVat']));
		}

		return round(-$refunded, 2);

	}

	/**
	 * Le réglé que l'avoir d'une livraison annulée accepte (`\selling\Sale::acceptPaidAmount()`) : un remboursement noté
	 * sur lui, par « Noter le remboursement » (`PassLib::refundOverpaid()`) comme par le panneau de sa facture, ne rend
	 * pas plus que son montant, et un réglé positif n'a pas de sens sur un avoir.
	 */
	public static function acceptCreditNoteAmount(\selling\Sale $eSaleCredit, float $amount): bool {

		$eSaleCredit->expects(['priceIncludingVat']);

		$amount = round($amount, 2);
		$price = round($eSaleCredit['priceIncludingVat'], 2);

		return ($amount >= $price and $amount <= 0.0);

	}

	/**
	 * Les avoirs de livraisons de la souscription (`PassLib::refund()`), du plus ancien au plus récent, chacun avec sa
	 * facture et `refundable`, ce qui n'y est pas encore rendu au client.
	 */
	public static function getCreditNotes(\selling\Sale $eSale): \Collection {

		return self::getCreditNotesBySales(new \Collection([$eSale['id'] => $eSale]))[$eSale['id']];

	}

	// Les avoirs de livraisons de chaque souscription (`getCreditNotes()`), indexés par souscription, en deux requêtes
	// quel que soit leur nombre
	private static function getCreditNotesBySales(\Collection $cSale): \Collection {

		$ccSaleCredit = new \Collection()->setDepth(2);

		foreach($cSale as $eSale) {
			$ccSaleCredit[$eSale['id']] = new \Collection();
		}

		if($cSale->empty()) {
			return $ccSaleCredit;
		}

		$cSaleCredit = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->select(['id', 'structure', 'priceIncludingVat', 'invoice', 'duplicateOf'])
			->whereDuplicateOf('IN', $cSale)
			->wherePass('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cSaleCredit->empty()) {
			return $ccSaleCredit;
		}

		$cPaymentRefunded = \payment\Payment::model()
			->select(['sale', 'refunded' => new \Sql('SUM(amountIncludingVat)', 'float')])
			->whereStructure('IN', $cSaleCredit->getColumnCollection('structure'))
			->whereSale('IN', $cSaleCredit->getIds())
			->whereStatus(\payment\Payment::PAID)
			->group('sale')
			->getCollection(index: 'sale');

		foreach($cSaleCredit as $eSaleCredit) {

			$paid = $cPaymentRefunded->offsetExists($eSaleCredit['id']) ? $cPaymentRefunded[$eSaleCredit['id']]['refunded'] : 0.0;
			$eSaleCredit['refundable'] = max(0.0, round($paid - $eSaleCredit['priceIncludingVat'], 2));
			$eSaleCredit['refunded'] = max(0.0, round(-$paid, 2));

			$ccSaleCredit[$eSaleCredit['duplicateOf']['id']][$eSaleCredit['id']] = $eSaleCredit;

		}

		return $ccSaleCredit;

	}

	/**
	 * Les avoirs de livraisons de la souscription (`getCreditNotes()`), chacun avec `refund`, la part du trop-perçu que
	 * « Noter le remboursement » (`PassLib::refundOverpaid()`) note sur lui.
	 */
	public static function getCreditNotesRefund(\selling\Sale $eSale, float $overpaid): \Collection {

		$cSaleCredit = self::getCreditNotes($eSale);

		self::fillRefund($cSaleCredit, $overpaid);

		return $cSaleCredit;

	}

	// Répartit le trop-perçu sur les avoirs d'une souscription (`refund`), du plus ancien au plus récent, chacun à
	// concurrence de ce qui n'y est pas encore rendu
	private static function fillRefund(\Collection $cSaleCredit, float $overpaid): void {

		$remaining = $overpaid;

		foreach($cSaleCredit as $eSaleCredit) {
			$eSaleCredit['refund'] = max(0.0, min($remaining, $eSaleCredit['refundable']));
			$remaining = round($remaining - $eSaleCredit['refund'], 2);
		}

	}

	/**
	 * Le trop-perçu de chaque souscription (`getOverpaid()`), indexé par son identifiant, en lectures groupées : le réglé
	 * (`getPaid()`) et le dû (`getDue()`) de chacune, sur ses avoirs de livraisons (`getCreditNotesBySales()`). Chaque
	 * vente porte `pass` avec son état.
	 */
	private static function getOverpaidBySales(\Collection $cSale, \Collection $ccSaleCredit): array {

		$settled = self::getSettledBySales($cSale, $ccSaleCredit, $cSale->getColumnCollection('structure'));
		$overpaid = [];

		// Les appelants passent des ventes indexées ou non par leur identifiant : la boucle part de la collection
		foreach($cSale as $eSale) {
			['paid' => $paid, 'due' => $due] = $settled[$eSale['id']];
			$overpaid[$eSale['id']] = self::getOverpaidFrom($eSale['pass']['status'], $eSale, $paid, $due);
		}

		return $overpaid;

	}

	// La règle de `getOverpaid()` sur un réglé et un dû déjà lus
	private static function getOverpaidFrom(string $status, \selling\Sale $eSale, float $paid, float $due): float {

		if($status !== Pass::CANCELED and $eSale['invoice']->empty()) {
			return 0.0;
		}

		return max(0.0, round($paid - $due, 2));

	}

	/**
	 * Le réglé (`getPaid()`) et le dû (`getDue()`) de chaque souscription, indexés par son identifiant, en deux
	 * requêtes sur ses avoirs de livraisons déjà lus (`getCreditNotesBySales()`). Les règlements sont bornés par les
	 * structures des abonnements, comme dans `fill()`.
	 *
	 * @return array<int, array{paid: float, due: float}>
	 */
	private static function getSettledBySales(\Collection $cSale, \Collection $ccSaleCredit, \Collection $cStructure): array {

		$cPayment = \payment\Payment::model()
			->select(['sale', 'paid' => new \Sql('SUM(amountIncludingVat)', 'float')])
			->whereStructure('IN', $cStructure)
			->whereSale('IN', $cSale)
			->whereStatus(\payment\Payment::PAID)
			->group('sale')
			->getCollection(index: 'sale');

		$cSaleDeposit = $cSale->find(fn(\selling\Sale $eSale) => $eSale['invoice']->empty());

		$cInvoiceDeposit = $cSaleDeposit->empty() ? new \Collection() : \selling\Invoice::model()
			->select(['depositSale', 'due' => new \Sql('SUM(priceIncludingVat)', 'float')])
			->whereDepositSale('IN', $cSaleDeposit)
			->whereStatus('!=', \selling\Invoice::CANCELED)
			->group('depositSale')
			->getCollection(index: 'depositSale');

		$settled = [];

		foreach($cSale as $eSale) {

			$cSaleCredit = $ccSaleCredit[$eSale['id']];

			$paid = round(($cPayment->offsetExists($eSale['id']) ? $cPayment[$eSale['id']]['paid'] : 0.0) + self::getRefundedOnCreditNotes($cSaleCredit), 2);

			if($eSale['invoice']->empty()) {
				$due = round($cInvoiceDeposit->offsetExists($eSale['id']) ? $cInvoiceDeposit[$eSale['id']]['due'] : 0.0, 2);
			} else {
				$due = round($eSale['priceIncludingVat'] + array_sum($cSaleCredit->getColumn('priceIncludingVat')), 2);
			}

			$settled[$eSale['id']] = ['paid' => $paid, 'due' => $due];

		}

		return $settled;

	}

	/**
	 * Parmi des avoirs de livraisons, ceux qui ne sont pas encore rendus et que le trop-perçu de leur abonnement ne
	 * rembourse pas (`getCreditNotesRefund()`), indexés par leur identifiant. Un tel avoir ne rend pas d'argent au
	 * client : il est déduit de ce que doit la souscription, que la finale le compense (`isFinalCovered()`) ou qu'il
	 * reste à la régler.
	 */
	public static function getCreditNotesDeducted(\Collection $cSaleCredit): \Collection {

		if($cSaleCredit->empty()) {
			return new \Collection();
		}

		$cSale = \selling\Sale::model()
			->select(['id', 'structure', 'invoice', 'priceIncludingVat', 'pass' => ['status']])
			->whereId('IN', $cSaleCredit->getColumnCollection('duplicateOf'))
			->wherePass('!=', NULL)
			->getCollection();

		$credits = $cSaleCredit->getIds();

		return self::getCreditNotesDeductedBySales($cSale)->find(fn(\selling\Sale $eSaleCredit) => in_array($eSaleCredit['id'], $credits, TRUE));

	}

	/**
	 * Les avoirs de livraisons d'une structure que le trop-perçu ne rembourse pas (`getCreditNotesDeducted()`). Les
	 * souscriptions se lisent depuis les abonnements, que la structure borne par index.
	 */
	public static function getCreditNotesDeductedByStructure(\structure\Structure $eStructure): \Collection {

		$cSalePass = Pass::model()
			->whereStructure($eStructure)
			->getColumn('sale');

		if($cSalePass->empty()) {
			return new \Collection();
		}

		$cSale = \selling\Sale::model()
			->select(['id', 'structure', 'invoice', 'priceIncludingVat', 'pass' => ['status']])
			->whereId('IN', $cSalePass)
			->wherePass('!=', NULL)
			->getCollection();

		return self::getCreditNotesDeductedBySales($cSale);

	}

	// Les avoirs déduits (`getCreditNotesDeducted()`) des souscriptions données, en un nombre de requêtes qui ne dépend
	// pas de leur nombre
	private static function getCreditNotesDeductedBySales(\Collection $cSale): \Collection {

		$cSaleCreditDeducted = new \Collection();

		if($cSale->empty()) {
			return $cSaleCreditDeducted;
		}

		$ccSaleCredit = self::getCreditNotesBySales($cSale);
		$overpaid = self::getOverpaidBySales($cSale, $ccSaleCredit);

		foreach($ccSaleCredit as $saleId => $cSaleCredit) {

			self::fillRefund($cSaleCredit, $overpaid[$saleId]);

			foreach($cSaleCredit as $eSaleCredit) {

				if(
					$eSaleCredit['refundable'] > 0.0 and
					$eSaleCredit['refund'] <= 0.0
				) {
					$cSaleCreditDeducted[$eSaleCredit['id']] = $eSaleCredit;
				}

			}

		}

		return $cSaleCreditDeducted;

	}

	/**
	 * Ce que la fiche dit des avoirs de livraisons : leur nombre, ce qui est remboursé de chacun, et l'avoir qui porte
	 * plusieurs livraisons, celui d'une résiliation, que la fiche dit une fois, à la résiliation. Celui d'une résiliation
	 * qui n'annule qu'une livraison reste sur sa rangée. Les avoirs sont ceux de `getCreditNotes()`, que la fiche lit une
	 * fois pour la tête et pour eux.
	 */
	public static function fillCreditNotes(Pass $e, \Collection $cSaleCredit, \Collection $cDelivery): void {

		$e['creditNotes'] = $cSaleCredit->count();
		$e['creditNoteCanceled'] = new \selling\Sale();

		$cDeliveryCredited = $cDelivery->find(fn(Delivery $eDelivery) => (
			$eDelivery['status'] === Delivery::CANCELED and
			$eDelivery['creditNote']->notEmpty()
		));

		$deliveries = array_count_values($cDeliveryCredited->getColumnCollection('creditNote')->getIds());

		foreach($cDeliveryCredited as $eDelivery) {

			$eSaleCreditNote = $eDelivery['creditNote'];
			$eSaleCreditNote['refunded'] = $cSaleCredit->offsetExists($eSaleCreditNote['id']) ? $cSaleCredit[$eSaleCreditNote['id']]['refunded'] : 0.0;
			$eSaleCreditNote['shared'] = ($deliveries[$eSaleCreditNote['id']] > 1);

			if($eSaleCreditNote['shared']) {
				$e['creditNoteCanceled'] = $eSaleCreditNote;
			}

		}

	}

	/**
	 * Ce que valent les échéances après une résiliation ou une livraison annulée (`truncate()`) : ce que l'abonnement
	 * doit encore, sans descendre sous ce que la souscription a reçu (`paymentPaid` de `fill()`), ni monter au-dessus
	 * du prix. Une échéance que les règlements couvrent n'est donc ni retirée ni réduite : elle reste la trace de ce qui
	 * a été réglé, et un remboursement noté sur la souscription baisse ce reçu, donc la cible.
	 *
	 * @param float|null $paid Le reçu de la souscription, NULL quand l'abonnement n'a pas d'échéance : rien n'est à
	 * garder et la cible est le dû
	 */
	public static function getTruncationTarget(float $price, float $due, ?float $paid): float {

		if($paid === NULL) {
			return $due;
		}

		return round(min($price, max($due, $paid)), 2);

	}

	/**
	 * Ce que ramener les échéances `$cPayment`, lues par `fill()`, à `$target` (`getTruncationTarget()`) en ferait, sans rien
	 * écrire : en partant de la dernière, retirées tant qu'elles dépassent, la suivante réduite du reste.
	 * `truncate()` l'écrit, le panneau « Résilier » l'annonce (`PassLib::getCancelEffects()`).
	 *
	 * @return array{amounts: array<int, float>, removed: float, cPaymentUnpaid: \Collection, unpaid: float, reduced: bool}
	 * `amounts`, le montant d'après de chaque échéance touchée par sa position, zéro quand elle est retirée ;
	 * `removed`, le montant ôté ; `cPaymentUnpaid` et `unpaid`, les échéances touchées que les règlements ne couvraient
	 * pas et ce qui leur est ôté ; `reduced`, si la première d'entre elles est réduite et non retirée.
	 */
	public static function getTruncation(\Collection $cPayment, float $target): array {

		$excess = round($cPayment->sum('amount') - $target, 2);

		$amounts = [];
		$removed = 0.0;
		$cPaymentUnpaid = new \Collection();
		$unpaid = 0.0;
		$reduced = FALSE;

		foreach($cPayment->reverse() as $ePayment) {

			if($excess <= 0.0) {
				break;
			}

			$amount = min($ePayment['amount'], $excess);
			$excess = round($excess - $amount, 2);

			$amounts[$ePayment['position']] = round($ePayment['amount'] - $amount, 2);
			$removed = round($removed + $amount, 2);

			if($ePayment['paid'] === FALSE) {
				$cPaymentUnpaid[] = $ePayment;
				$unpaid = round($unpaid + $amount, 2);
				$reduced = ($amount < $ePayment['amount']);
			}

		}

		return [
			'amounts' => $amounts,
			'removed' => $removed,
			'cPaymentUnpaid' => $cPaymentUnpaid,
			'unpaid' => $unpaid,
			'reduced' => $reduced,
		];

	}

	/**
	 * Une échéance ne s'ajoute pas et ne monte pas sur un abonnement dont la carte débite les échéances
	 * (`Payment::acceptUpdateAmount()`). Les appelants sont la souscription, sur un abonnement né sans carte, et la reprise
	 * des échéances (`restore()`) : un refus y est un défaut, il lève.
	 */
	public static function create(Payment $e): void {

		$e->expects(['pass', 'amount']);

		self::checkAmount($e, 0.0);

		parent::create($e);

	}

	public static function update(Payment $e, array $properties): void {

		if(in_array('amount', $properties, TRUE)) {

			$e->expects(['pass']);

			self::checkAmount($e, (float)Payment::model()
				->whereId($e)
				->getValue('amount'));

		}

		parent::update($e, $properties);

	}

	// Sur une copie : l'abonnement relu ne porte que la carte, l'élément de l'appelant garde le sien
	private static function checkAmount(Payment $e, float $amountBefore): void {

		$ePaymentChecked = new Payment([
			'amount' => $e['amount'],
			'amountBefore' => $amountBefore,
			'pass' => Pass::model()
				->select(['cardExternalId', 'cardStoppedAt'])
				->whereId($e['pass'])
				->get()
		]);

		if($ePaymentChecked->acceptUpdateAmount() === FALSE) {
			throw new \Exception('Amount of pass payment rises on pass #'.$e['pass']['id'].' whose card is registered');
		}

	}

	/**
	 * Les échéances d'un abonnement résilié, ou dont une livraison est annulée, ramenées à min(prix, max(dû, reçu))
	 * (`getTruncationTarget()`). Appelé sous le verrou de l'abonnement. Les échéances se relisent sur une copie de
	 * l'abonnement, que les écritures ne rendent pas : l'appelant qui en a lu les relit.
	 *
	 * Une échéance que la carte est en train de débiter n'est pas retirée : elle garde la trace du débit, que la reprise
	 * tranche (`PassCardLib::debit()`, `resume()`). Elle prend son montant d'après, nul compris, et la part réservée se
	 * libère au lieu de se débiter, puis l'échéance nulle se retire (`concludeCard()`).
	 */
	public static function truncate(Pass $e, float $due): void {

		$ePass = new Pass($e->extracts(['id', 'structure', 'sale', 'price']));

		self::fill($ePass);

		$paid = $ePass['cPayment']->empty() ? NULL : $ePass['paymentPaid'];

		$truncation = self::getTruncation($ePass['cPayment'], self::getTruncationTarget($ePass['price'], $due, $paid));

		foreach($truncation['amounts'] as $position => $amount) {

			$ePayment = $ePass['cPayment'][$position];

			if(
				$amount === 0.0 and
				$ePayment['card'] !== Payment::PROCESSING
			) {
				self::delete($ePayment);
			} else {
				$ePayment['amount'] = $amount;
				self::update($ePayment, ['amount']);
			}

		}

	}

	/**
	 * La reprise d'un abonnement dont une résiliation ou une livraison annulée a retiré ou réduit des échéances réglées,
	 * quand la troncature ramenait les échéances au dû sans regarder le reçu. L'abonnement est abimé quand ses échéances
	 * font moins que le reçu de la souscription, borné au prix (`isDamaged()`), la sélection de
	 * `commercialisation/pass/migration/2026-12-02-abonnement-echeances-reglees.php`.
	 *
	 * Sous le verrou de l'abonnement, le test est refait et la reprise sort sans écrire s'il ne l'est plus. Sinon les
	 * échéances de la souscription sont refaites par `build()` : celles qui restent reprennent leur montant et gardent
	 * leur date et leurs envois, celles qui manquent sont insérées, à la date de leur livraison (offre DATES) ou au mois
	 * de la 1re (offre COUNT). La cible de la troncature d'aujourd'hui (`truncate()`) s'applique ensuite.
	 *
	 * @return bool TRUE quand les échéances ont été reprises
	 */
	public static function restore(Pass $e): bool {

		Pass::model()->beginTransaction();

		try {

			$ePass = Pass::model()
				->select(['id', 'structure', 'offer' => ['type'], 'sale', 'price', 'deliveries', 'payments', 'createdAt'])
				->whereId($e)
				->getForUpdate();

			$cPayment = self::getByPass($ePass);

			if(self::isDamaged($ePass, $cPayment) === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			// Les échéances suivent les dates de la souscription : une livraison décalée compte à sa date d'origine
			$dates = $ePass['offer']->isCount() ? [] : Delivery::model()
				->select(['date', 'dateInitial'])
				->wherePass($ePass)
				->sort(['position' => SORT_ASC])
				->getCollection()
				->makeArray(fn(Delivery $eDelivery) => $eDelivery['dateInitial'] ?? $eDelivery['date']);

			// Une échéance d'offre COUNT tombe un mois après la précédente : la 1re, toujours la dernière retirée, dit le jour
			$from = $cPayment->offsetExists(1) ? $cPayment[1]['dueAt'] : substr($ePass['createdAt'], 0, 10);

			foreach(self::build($ePass, $ePass['payments'], $dates, $from) as $ePaymentBuilt) {

				$position = $ePaymentBuilt['position'];

				if($cPayment->offsetExists($position) === FALSE) {
					$ePaymentBuilt['pass'] = $ePass;
					self::create($ePaymentBuilt);
				} else if($cPayment[$position]['amount'] !== $ePaymentBuilt['amount']) {
					$cPayment[$position]['amount'] = $ePaymentBuilt['amount'];
					self::update($cPayment[$position], ['amount']);
				}

			}

			$eSale = \selling\Sale::model()
				->select(['id', 'invoice', 'priceIncludingVat'])
				->whereId($ePass['sale'])
				->get();

			self::truncate($ePass, self::getDue($ePass, $eSale));

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return TRUE;

	}

	// Réglé en plusieurs fois, l'abonnement a des échéances qui font moins que le reçu de sa souscription, borné au prix
	private static function isDamaged(Pass $ePass, \Collection $cPayment): bool {

		if($ePass['payments'] <= 1) {
			return FALSE;
		}

		$paid = \payment\Payment::model()
			->whereStructure($ePass['structure'])
			->whereSale($ePass['sale'])
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float'));

		return (round($cPayment->sum('amount'), 2) < round(min($ePass['price'], $paid ?? 0.0), 2));

	}

	/**
	 * Le mode de règlement de l'offre de chaque vente d'abonnement, ce que lit `\selling\Sale::isPassWallet()`, en une
	 * lecture pour toute la liste, avant qu'un écran, l'export comptable ou une étape de règlement ne le lise vente par vente.
	 * Une vente sans abonnement n'en demande pas.
	 */
	public static function fillPaymentMode(\Collection $cSale): void {

		$cSale->expects(['pass']);

		$cSalePass = $cSale->find(fn(\selling\Sale $eSale) => $eSale['pass']->notEmpty());

		if($cSalePass->empty()) {
			return;
		}

		$cPass = Pass::model()
			->select(['id', 'offer' => ['paymentMode']])
			->whereId('IN', $cSalePass->getColumnCollection('pass'))
			->getCollection(index: 'id');

		self::setPaymentMode($cSalePass, $cPass);

	}

	/**
	 * Pose sur l'abonnement de chaque vente le mode de règlement de son offre, lu dans `$cPass` : la lecture de
	 * `fillPaymentMode()`, ou celle des abonnements de la liste des ventes (`PassLib::fillBySales()`).
	 */
	public static function setPaymentMode(\Collection $cSale, \Collection $cPass): void {

		foreach($cSale as $eSale) {

			if($eSale['pass']->empty()) {
				continue;
			}

			$eOffer = $cPass[$eSale['pass']['id']]['offer'];

			// Une offre que la sélection de la vente charge déjà garde ses autres colonnes, le mode s'y ajoute
			if($eSale['pass']->offsetExists('offer')) {
				$eSale['pass']['offer']['paymentMode'] = $eOffer['paymentMode'];
			} else {
				$eSale['pass']['offer'] = $eOffer;
			}

		}

	}

	/**
	 * Le jour où la carte débitera une échéance qui n'a pas encore été tentée : le matin de sa date, ou le prochain
	 * matin quand sa date est passée ou que le débit du jour est passé (`CARD_HOUR`).
	 */
	public static function getCardDebitDate(string $dueAt): string {

		if($dueAt > \Clock::date()) {
			return $dueAt;
		}

		if(substr(\Clock::datetime(), 11, 5) < self::CARD_HOUR) {
			return \Clock::date();
		}

		return date('Y-m-d', strtotime(\Clock::date().' + 1 day'));

	}

	/**
	 * Les échéances que la carte débite ce matin dans la structure (`pass/cron/payment:card`) : dues, jamais tentées, sur
	 * un abonnement dont la carte est enregistrée. Une ligne n'est qu'une candidate, le reste se juge sous le verrou de
	 * l'abonnement (`Payment::acceptCardDebit()`). Une carte enregistrée pendant la passe (`$startedAt`) attend la
	 * suivante : l'accord lui a promis le débit du lendemain (`getCardDebitDate()`).
	 */
	public static function getCardDue(\structure\Structure $eStructure, string $startedAt): \Collection {

		return Payment::model()
			->select(['id', 'pass', 'structure', 'position'])
			->whereStructure($eStructure)
			->whereDueAt('<=', \Clock::date())
			->whereCard(NULL)
			->whereEmailedAt(NULL)
			->wherePass('IN', new PassModel()
				->select('id')
				->whereStructure($eStructure)
				->whereStatus('IN', [Pass::ACTIVE, Pass::CLOSED])
				->whereCardExternalId('!=', NULL)
				->whereCardStoppedAt(NULL)
				->whereCardConsentAt('<', $startedAt)
				->getSql())
			->sort(['pass' => SORT_ASC, 'position' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les débits à reprendre dans la structure (`pass/cron/payment:cardResume` pour ceux restés en cours,
	 * `cardCustomers` pour les illisibles, dont la part se cherche chaque nuit).
	 */
	public static function getCardPending(\structure\Structure $eStructure, string $card): \Collection {

		return Payment::model()
			->select(['id', 'pass', 'structure', 'position'])
			->whereStructure($eStructure)
			->whereCard($card)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * L'échéance relue sous le verrou de son abonnement puis de la vente de souscription, premières lectures de la
	 * transaction de l'appelant, dans l'ordre des autres écrivains de ses règlements (`PassLib::lock()`) : sous
	 * REPEATABLE READ, la première lecture fixe l'instantané, qui voit alors un règlement, une résiliation ou un retrait
	 * validés pendant l'attente. Elle porte son abonnement, `paid` et `late` (`fill()`), et ce que le débit lit :
	 * `previousPaid`, les précédentes réglées ; `cardAmount`, ce qui manque au réglé pour la couvrir, jamais plus que
	 * son montant puisque les précédentes le sont ; `saleLinked`, un lien de paiement actif sur la vente. Vide quand
	 * l'échéance n'existe plus.
	 */
	public static function lockCard(Payment $e): Payment {

		$e->expects(['pass']);

		PassLib::lock($e['pass']);

		$ePass = Pass::model()
			->select(['id', 'structure', 'customer', 'sale', 'price', 'status', 'cardExternalId', 'cardConsentAt', 'cardStoppedAt', 'offer' => ['name', 'paymentMode']])
			->whereId($e['pass'])
			->get();

		if($ePass->empty()) {
			return new Payment();
		}

		\selling\Sale::model()
			->select(['id'])
			->whereId($ePass['sale'])
			->getForUpdate();

		self::fill($ePass);

		$ePaymentLocked = $ePass['cPayment']->find(fn(Payment $ePayment) => $ePayment->is($e))->first() ?? new Payment();

		if($ePaymentLocked->empty()) {
			return $ePaymentLocked;
		}

		$due = 0.0;
		$previousPaid = TRUE;

		foreach($ePass['cPayment'] as $ePayment) {

			$due = round($due + $ePayment['amount'], 2);

			if($ePayment->is($ePaymentLocked)) {
				break;
			}

			$previousPaid = ($previousPaid and $ePayment['paid']);

		}

		$ePaymentLocked['previousPaid'] = $previousPaid;
		$ePaymentLocked['cardAmount'] = max(0.0, round($due - $ePass['paymentPaid'], 2));
		$ePaymentLocked['saleLinked'] = \payment\Link::model()
			->whereStructure($ePass['structure'])
			->whereSale($ePass['sale'])
			->whereStatus(\payment\Link::ACTIVE)
			->exists();

		return $ePaymentLocked;

	}

	/**
	 * Le premier temps du débit : sous le verrou, l'échéance relue passe en cours, une seule fois, avec l'heure qui
	 * borne sa reprise. Rend l'échéance relue, son abonnement et `cardAmount` compris, ou une échéance vide quand elle
	 * n'est plus à débiter.
	 */
	public static function startCard(Payment $e): Payment {

		Pass::model()->beginTransaction();

		try {

			$ePaymentLocked = self::lockCard($e);

			if(
				$ePaymentLocked->empty() or
				$ePaymentLocked->acceptCardDebit() === FALSE
			) {
				Pass::model()->commit();
				return new Payment();
			}

			$ePaymentLocked['card'] = Payment::PROCESSING;
			$ePaymentLocked['cardAt'] = \Clock::datetime();
			$ePaymentLocked['cardFailure'] = NULL;

			self::update($ePaymentLocked, ['card', 'cardAt', 'cardFailure']);

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return $ePaymentLocked;

	}

	/**
	 * Le débit en cours ne se débite plus, sa part réservée se libère : l'échéance n'existe plus, n'est plus en cours,
	 * ne doit plus le montant réservé (une résiliation, un règlement noté pendant le débit), ou le client a retiré sa
	 * carte pendant le débit (code monétaire et financier, art. L133-7). Lu sur l'échéance relue sous le verrou (`lockCard()`).
	 */
	public static function isCardReleased(Payment $ePaymentLocked, float $amount): bool {

		return (
			$ePaymentLocked->empty() or
			$ePaymentLocked['card'] !== Payment::PROCESSING or
			$ePaymentLocked['pass']['cardStoppedAt'] !== NULL or
			$ePaymentLocked['paid'] or
			$ePaymentLocked['cardAmount'] !== $amount
		);

	}

	/**
	 * L'issue d'un débit, sous le verrou de l'appelant (`lockCard()`) : payé ou refusé, avec sa raison ; illisible ; ou
	 * libéré sans rien débiter, et l'échéance redevient à débiter, ou se retire quand une résiliation l'a ramenée à rien
	 * (`truncate()`). Le règlement que le débit a écrit reste à l'appelant.
	 */
	public static function concludeCard(Payment $ePaymentLocked, string $outcome, ?string $failure = NULL): void {

		if($ePaymentLocked->empty()) {
			return;
		}

		switch($outcome) {

			case PassCardLib::PAID :
				$ePaymentLocked['card'] = Payment::PAID;
				self::update($ePaymentLocked, ['card']);
				break;

			case PassCardLib::FAILED :
				$ePaymentLocked['card'] = Payment::FAILED;
				$ePaymentLocked['cardFailure'] = $failure ?? Payment::OTHER;
				self::update($ePaymentLocked, ['card', 'cardFailure']);
				break;

			case PassCardLib::UNKNOWN :
				$ePaymentLocked['card'] = Payment::UNKNOWN;
				self::update($ePaymentLocked, ['card']);
				break;

			case PassCardLib::RELEASED :

				if($ePaymentLocked['amount'] === 0.0) {
					self::delete($ePaymentLocked);
				} else {
					$ePaymentLocked['card'] = NULL;
					$ePaymentLocked['cardAt'] = NULL;
					$ePaymentLocked['cardPayment'] = new \payment\Payment();
					self::update($ePaymentLocked, ['card', 'cardAt', 'cardPayment']);
				}

				break;

			default :
				throw new \Exception('Unexpected card outcome '.$outcome);

		}

	}

	/**
	 * Le débit du matin (`pass/cron/payment:card`), avant l'e-mail de l'échéance, structure par structure, dans sa base :
	 * le règlement que le débit écrit y facture l'acompte. Une échéance qui échoue ne prive pas les suivantes de leur
	 * tour, et un refus mène au repli (`fallBackCard()`). Sans prestataire, rien ne se débite.
	 *
	 * @return int le nombre d'échéances débitées
	 */
	public static function debitCards(): int {

		if(PassCardLib::getProvider() === NULL) {
			return 0;
		}

		$debited = 0;

		// La date que l'accord annonce bascule à CARD_HOUR pile (`getCardDebitDate()`) : une carte enregistrée entre cette
		// heure et le départ de la passe attend le lendemain, comme il le lui dit
		$startedAt = min(\Clock::datetime(), \Clock::date().' '.self::CARD_HOUR.':00');

		foreach(self::getCardStructures() as $eStructure) {

			$debited += \structure\StructureLib::runInStructure($eStructure, migrate: FALSE, closure: function() use($eStructure, $startedAt): int {

				$debited = 0;

				foreach(self::getCardDue($eStructure, $startedAt) as $ePayment) {

					try {

						$outcome = PassCardLib::debit($ePayment);

						if($outcome === PassCardLib::PAID) {
							$debited++;
						}

						self::followCard($ePayment, $outcome);

					}
					catch(\Throwable $exception) {
						trigger_error('Card debit of pass payment #'.$ePayment['id'].' failed: '.$exception->getMessage(), E_USER_WARNING);
					}

				}

				return $debited;

			});

		}

		return $debited;

	}

	/**
	 * Les débits restés en cours, chaque heure, ou illisibles, chaque nuit, repris par le prestataire
	 * (`PassCardLib::resume()`), structure par structure, dans sa base.
	 */
	public static function resumeCards(string $card): void {

		if(PassCardLib::getProvider() === NULL) {
			return;
		}

		foreach(self::getCardStructures() as $eStructure) {

			\structure\StructureLib::runInStructure($eStructure, migrate: FALSE, closure: function() use($eStructure, $card): void {

				foreach(self::getCardPending($eStructure, $card) as $ePayment) {

					try {
						self::followCard($ePayment, PassCardLib::resume($ePayment), $card === Payment::UNKNOWN);
					}
					catch(\Throwable $exception) {
						trigger_error('Card debit of pass payment #'.$ePayment['id'].' not resumed: '.$exception->getMessage(), E_USER_WARNING);
					}

				}

			});

		}

	}

	// Les structures où les abonnements sont ouverts
	private static function getCardStructures(): \Collection {

		if(PassSetting::$structures === []) {
			return new \Collection();
		}

		return \structure\StructureLib::getByIds(PassSetting::$structures);

	}

	// Après l'issue, hors de toute transaction : le repli d'un refus, le producteur prévenu d'un débit illisible, et
	// l'e-mail de l'échéance quand celui du jour l'a laissé à l'issue
	private static function followCard(Payment $ePayment, string $outcome, bool $retried = FALSE): void {

		match($outcome) {
			PassCardLib::FAILED => self::fallBackCard($ePayment),
			PassCardLib::UNKNOWN => NotificationLib::cardFailed($ePayment),
			PassCardLib::PAID, PassCardLib::RELEASED, PassCardLib::WAITING, PassCardLib::SKIPPED => NULL,
		};

		if($outcome !== PassCardLib::FAILED) {
			self::emailCardResult($ePayment, $outcome, $retried);
		}

	}

	/**
	 * Le repli d'un débit refusé : un lien de paiement de la vente, au montant de l'échéance, quand un prestataire de
	 * lien la sert, et l'e-mail d'échec au client, qui réserve l'e-mail du jour de l'échéance ; le producteur prévenu.
	 * Au second refus de suite sur la même carte, la carte est retirée, et l'e-mail le dit.
	 */
	public static function fallBackCard(Payment $e): void {

		$ePass = PassLib::getById($e['pass']['id'], Pass::getSelection());

		self::fill($ePass);

		$ePayment = $ePass['cPayment']->find(fn(Payment $ePaymentPass) => $ePaymentPass->is($e))->first() ?? new Payment();

		if(
			$ePayment->empty() or
			$ePayment['card'] !== Payment::FAILED
		) {
			return;
		}

		NotificationLib::cardFailed($ePayment);

		$stopped = FALSE;

		if(self::isCardFailedTwice($ePass, $ePayment)) {
			$stopped = PassLib::stopCard($ePass);
		}

		$eLink = new \payment\Link();

		if(
			$ePayment['paid'] === FALSE and
			\payment\LinkLib::getPartners($ePass['structure']) !== []
		) {

			// Ce qui manque pour couvrir l'échéance refusée, comme le panneau de règlement le propose (`getNext()`) : le
			// lien d'une échéance entière tombe sur une marche que la souscription accepte
			$amount = round($ePass['cPayment']
				->find(fn(Payment $ePaymentPass) => $ePaymentPass['position'] <= $ePayment['position'])
				->sum('amount') - $ePass['paymentPaid'], 2);

			if($amount > 0.0) {

				\payment\LinkLib::deleteByElement($ePass['sale']);

				$eLink = new \payment\Link([
					'source' => \payment\Link::SALE,
					'partner' => first(\payment\LinkLib::getPartners($ePass['structure'])),
					'sale' => \selling\SaleLib::getById($ePass['sale']['id']),
					'amountIncludingVat' => $amount,
					'validUntil' => date('Y-m-d', \Clock::shift('NOW + '.self::CARD_LINK_DAYS.' DAYS')),
				]);

				try {
					\payment\LinkLib::create($eLink);
				}
				catch(\Exception $exception) {
					trigger_error('Payment link not created for pass payment #'.$ePayment['id'].': '.$exception->getMessage(), E_USER_WARNING);
					$eLink = new \payment\Link();
				}

			}

		}

		if($stopped) {
			PassLib::forgetCard($ePass);
		}

		self::emailCardFailed($ePass, $ePayment, $eLink, $stopped);

	}

	/**
	 * Le second refus de suite de la même carte : cette échéance et la dernière tentée avant elle depuis l'accord sont
	 * refusées par la banque. Un prestataire injoignable n'est pas un refus de la carte.
	 */
	private static function isCardFailedTwice(Pass $ePass, Payment $ePayment): bool {

		if(self::isCardRefused($ePayment) === FALSE) {
			return FALSE;
		}

		$cPaymentTried = $ePass['cPayment']->find(fn(Payment $ePaymentPass) => (
			$ePaymentPass['position'] < $ePayment['position'] and
			$ePaymentPass['card'] !== NULL and
			$ePass['cardConsentAt'] !== NULL and
			$ePaymentPass['cardAt'] >= $ePass['cardConsentAt']
		));

		return (
			$cPaymentTried->notEmpty() and
			self::isCardRefused($cPaymentTried->last())
		);

	}

	public static function isCardRefused(Payment $ePayment): bool {

		return (
			$ePayment['card'] === Payment::FAILED and
			$ePayment['cardFailure'] !== Payment::UNREACHABLE
		);

	}

	/**
	 * L'e-mail d'un débit refusé, qui réserve celui du jour de l'échéance (`emailedAt`) : le client ne reçoit pas, une
	 * heure après, un e-mail qui ne parle pas du refus. Comme `emailPayment()`, l'envoi n'écrit que l'e-mail en attente.
	 */
	private static function emailCardFailed(Pass $ePass, Payment $ePayment, \payment\Link $eLink, bool $stopped): void {

		$emails = $ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE);

		if($emails === []) {
			return;
		}

		Payment::model()->beginTransaction();

		try {

			$ePayment['emailedAt'] = \Clock::datetime();

			// Un e-mail déjà parti pour cette échéance, l'ordinaire d'un débit resté illisible, n'en appelle pas un second
			if(Payment::model()
				->select(['emailedAt'])
				->whereEmailedAt(NULL)
				->update($ePayment) !== 1) {
				Payment::model()->commit();
				return;
			}

			self::send($ePass, MailUi::getCardFailedMail($ePass, $ePayment, $eLink, $stopped), $emails);

		}
		catch(\Throwable $exception) {
			Payment::model()->rollBack();
			throw $exception;
		}

		Payment::model()->commit();

	}

	/**
	 * Le montant réglé qu'une souscription en plusieurs fois accepte : rien, la somme des échéances jusqu'à l'une d'elles,
	 * ou plus que le prix. Un acompte porte exactement le montant encaissé (CGI, art. 269, 2, a ; BOI-TVA-BASE-20-10,
	 * § 65), et une échéance réglée en partie ne saurait dire laquelle des suivantes l'est. Une souscription sans
	 * échéance est réglée pour son montant entier, comme à S1.
	 */
	public static function acceptPaidAmount(\selling\Sale $eSale, float $amount): bool {

		return self::getPaidAmountAccepted($eSale)($amount);

	}

	/**
	 * La garde d'`acceptPaidAmount()`, lue une fois pour plusieurs montants : « Annuler un règlement » la pose sur
	 * chaque acompte de la fiche (`PassLib::fillDepositsToCancel()`), où chaque appel relirait l'abonnement, la vente,
	 * ses avoirs et ses échéances. `$status` est le statut d'abonnement à juger, celui relu par défaut : la remise d'un
	 * résilié juge son réglé comme s'il était déjà remis en cours (`PassLib::fillUndoCanceled()`).
	 */
	public static function getPaidAmountAccepted(\selling\Sale $eSale, ?string $status = NULL): \Closure {

		$eSale->expects(['pass', 'priceIncludingVat']);

		// Résilié, l'abonnement n'attend plus d'échéance : le réglé reste entre zéro et ce qui reste dû (`getDue()`), un
		// remboursement ne rendant que l'excédent. Ce qu'un prestataire encaisse après coup reste un trop-perçu
		// (`\payment\PaymentTransactionLib::addCollection()`, `$collected`).
		// Relu sous verrou, celui que le règlement a pris avant la vente (`PassLib::lock()`) : une lecture simple
		// rendrait l'instantané de la transaction, d'avant une résiliation validée. Hors transaction, la garde est jouée
		// avant l'écriture qu'elle annonce (`\payment\PaymentTransactionLib::prepare()`, le cahier de caisse, le lien de
		// paiement, le terminal SumUp, le justificatif) et il n'y a pas de verrou à prendre. L'écriture qui la rejoue le fait
		// sous verrou (`replaceCollection()`, `addCollection()`)
		Pass::model()
			->select(['id', 'status', 'price', 'deliveries', 'offer' => ['paymentMode']])
			->whereId($eSale['pass']);

		$ePass = Pass::model()->inTransaction() ? Pass::model()->getForUpdate() : Pass::model()->get();

		$status ??= $ePass['status'];

		$eSaleDue = \selling\Sale::model()
			->select(['id', 'invoice', 'priceIncludingVat'])
			->whereId($eSale)
			->get();

		// Réglé par la cagnotte, sans facture ni avoir : résilié, il ne doit plus que les parts de ses livraisons faites
		if(
			$status === Pass::CANCELED and
			$ePass['offer']->isWallet()
		) {

			$due = DeliveryLib::getCumulatedByPositions($ePass, Delivery::model()
				->wherePass($ePass)
				->whereStatus(Delivery::DONE)
				->getColumn('position'));

		} else {
			$due = self::getDue($ePass, $eSaleDue);
		}

		// Le réglé se juge net de ce que les avoirs de livraisons ont déjà rendu (`getPaid()`, `PassLib::refundOverpaid()`)
		$refunded = self::getRefundedOnCreditNotes(self::getCreditNotes($eSaleDue));

		// Les échéances ne se lisent que pour un montant qui ne se juge pas sans elles, une fois
		$steps = NULL;

		return function(float $amount) use ($eSale, $status, $eSaleDue, $due, $refunded, &$steps): bool {

			$amount = round(round($amount, 2) + $refunded, 2);

			if($status === Pass::CANCELED) {
				return ($amount >= 0.0 and $amount <= $due);
			}

			// En cours, le remboursement du trop-perçu d'une livraison annulée ramène le réglé à ce qui reste dû sur la
			// finale (`PassLib::refundOverpaid()`, `getOverpaid()`)
			if(
				$amount === 0.0 or
				($amount === $due and $eSaleDue['invoice']->notEmpty()) or
				$amount >= round($eSale['priceIncludingVat'], 2)
			) {
				return TRUE;
			}

			$steps ??= self::getStepsByPass($eSale['pass']);

			return in_array($amount, $steps, TRUE);

		};

	}

}
?>
