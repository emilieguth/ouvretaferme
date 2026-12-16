<?php
namespace pass;

class PassLib extends PassCrud {

	private static int $failDepth = 0;

	/**
	 * Les ventes d'abonnement de chaque structure, avec ce que `getAccountProducts()` en lit (`getSaleForAccount()`),
	 * vidées par `clearCache()`.
	 */
	private static array $cSaleForAccountByStructure = [];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['customer', 'startAt', 'price'];
	}

	/**
	 * Les abonnements du client à l'offre qui courent encore (`Pass::isRunning()`) : un abonnement à qui il ne reste
	 * qu'une livraison se renouvelle sans être un doublon.
	 */
	public static function countRunningByCustomer(Offer $eOffer, \selling\Customer $eCustomer): int {

		return self::getActiveWithCounts($eOffer)
			->whereCustomer($eCustomer)
			->getCollection()
			->find(fn(Pass $e) => $e->isRunning())
			->count();

	}

	// Les clients du lot déjà abonnés à l'offre, que le panneau du groupe annote sans les proposer.
	public static function getRunningCustomers(Offer $eOffer): \Collection {

		return self::getActiveWithCounts($eOffer)
			->select(['customer'])
			->getCollection()
			->find(fn(Pass $e) => $e->isRunning())
			->getColumnCollection('customer');

	}

	// Les abonnements actifs de l'offre, avec leurs livraisons à faire et faites comptées
	private static function getActiveWithCounts(Offer $eOffer): PassModel {

		$count = fn(string $status) => Delivery::model()
			->whereStatus($status)
			->group('pass')
			->delegateProperty('pass', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0);

		return Pass::model()
			->select([
				'id', 'status',
				'planned' => $count(Delivery::PLANNED),
				'done' => $count(Delivery::DONE),
			])
			->whereOffer($eOffer)
			->whereStatus(Pass::ACTIVE);

	}

	/**
	 * Ce que `Pass::acceptRenew()` lit : les livraisons à faire et faites, la dernière date des livraisons non
	 * annulées, un abonnement plus récent du même client sur l'offre, et les premières livraisons du carnet suivant.
	 * Pose aussi les abonnements voisins du même client sur l'offre, dans l'ordre de souscription, que la fiche lie :
	 * `ePassPrevious` et `ePassNext`, résiliés compris, et ce que « Remettre à livrer » lit sur un abonnement résilié
	 * (`fillUndoCanceled()`).
	 */
	public static function fillRenew(Pass $e): void {

		$e->expects(['id', 'offer', 'customer']);

		$cDelivery = Delivery::model()
			->select(['id', 'status', 'doneAt', 'position'])
			->wherePass($e)
			->whereStatus('!=', Delivery::CANCELED)
			->getCollection();

		$e['planned'] = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED)->count();
		$e['done'] = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE)->count();

		$e['lastDate'] = self::getLastDate($e);

		$cPass = Pass::model()
			->select(['id', 'status', 'createdAt'])
			->whereOffer($e['offer'])
			->whereCustomer($e['customer'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cPassBefore = $cPass->find(fn(Pass $ePass) => $ePass['id'] < $e['id']);
		$cPassAfter = $cPass->find(fn(Pass $ePass) => $ePass['id'] > $e['id']);

		$e['ePassPrevious'] = $cPassBefore->empty() ? new Pass() : $cPassBefore->last();
		$e['ePassNext'] = $cPassAfter->empty() ? new Pass() : $cPassAfter->first();

		// Un carnet résilié ne renouvelle pas celui d'avant, qui reste à renouveler (`Pass::acceptRenew()`)
		$e['renewed'] = $cPassAfter->find(fn(Pass $ePass) => $ePass['status'] !== Pass::CANCELED)->notEmpty();

		$e['renewStarts'] = OfferLib::getStarts($e['offer'], $e['lastDate']);

		self::fillUndoCanceled($e, $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE));

	}

	/**
	 * Ce que `Delivery::acceptUndo()` lit sur chacun des abonnements de `$cPass`, comme `fillRenew()` le pose sur un
	 * seul : les livraisons à faire `planned` et faites `done`, `renewed`, un abonnement plus récent du même client
	 * sur l'offre, non résilié, et ce que la remise d'un résilié lit (`fillUndoCanceled()`). Deux lectures quel que soit
	 * le nombre d'abonnements, pour la liste d'une date, et celles du réglé d'un résilié que le geste laisse ouvert.
	 */
	public static function fillRenewedByPasses(\Collection $cPass): void {

		if($cPass->empty()) {
			return;
		}

		$cPass->expects(['offer', 'customer']);

		$cDelivery = Delivery::model()
			->select(['id', 'pass', 'status', 'doneAt', 'position'])
			->wherePass('IN', $cPass)
			->whereStatus('!=', Delivery::CANCELED)
			->getCollection();

		$cPassOther = Pass::model()
			->select(['id', 'offer', 'customer'])
			->whereOffer('IN', $cPass->getColumnCollection('offer'))
			->whereCustomer('IN', $cPass->getColumnCollection('customer'))
			->whereStatus('!=', Pass::CANCELED)
			->getCollection();

		foreach($cPass as $ePass) {

			$ePass['planned'] = 0;
			$ePass['done'] = 0;

			// Un carnet résilié ne renouvelle pas celui d'avant (`fillRenew()`)
			$ePass['renewed'] = $cPassOther->find(fn(Pass $ePassOther) => (
				$ePassOther['id'] > $ePass['id'] and
				$ePassOther['offer']->is($ePass['offer']) and
				$ePassOther['customer']->is($ePass['customer'])
			))->notEmpty();

		}

		$byPass = [];

		foreach($cDelivery as $eDelivery) {

			$ePass = $cPass[$eDelivery['pass']['id']];

			match($eDelivery['status']) {
				Delivery::PLANNED => $ePass['planned']++,
				Delivery::DONE => $ePass['done']++
			};

			if($eDelivery['status'] === Delivery::DONE) {
				$byPass[$ePass['id']] ??= new \Collection();
				$byPass[$ePass['id']][$eDelivery['id']] = $eDelivery;
			}

		}

		foreach($cPass as $ePass) {
			self::fillUndoCanceled($ePass, $byPass[$ePass['id']] ?? new \Collection());
		}

	}

	/**
	 * Ce que `Delivery::acceptUndoCanceled()` lit sur l'abonnement `$e`, de ses livraisons faites `$cDeliveryDone` :
	 * `eDeliveryLastDone`, la dernière faite, la plus grande `doneAt` et, à égalité, la plus grande `position` ; et
	 * `paidAcceptedActive`, le réglé net de la souscription admis par la règle d'un abonnement en cours, comme s'il était
	 * déjà remis (`PaymentLib::getPaidAmountAccepted()`). Ce réglé ne se lit que sur un abonnement résilié hors cagnotte
	 * dont la dernière livraison faite suit la résiliation, sans carnet suivant pris, pour un client particulier : la
	 * cagnotte rend la part par `refundWallet()` sans garde de règlement, et ailleurs le geste est fermé ou relève
	 * d'`acceptUndoState()`. Sous la transaction de `DeliveryLib::undo()`, les règlements se relisent verrouillés.
	 */
	private static function fillUndoCanceled(Pass $e, \Collection $cDeliveryDone): void {

		$e->expects(['status', 'renewed']);

		$eDeliveryLast = new Delivery();

		foreach($cDeliveryDone as $eDelivery) {

			if(
				$eDeliveryLast->empty() or
				$eDelivery['doneAt'] > $eDeliveryLast['doneAt'] or
				($eDelivery['doneAt'] === $eDeliveryLast['doneAt'] and $eDelivery['position'] > $eDeliveryLast['position'])
			) {
				$eDeliveryLast = $eDelivery;
			}

		}

		$e['eDeliveryLastDone'] = $eDeliveryLast;
		$e['paidAcceptedActive'] = TRUE;

		if($e['status'] !== Pass::CANCELED) {
			return;
		}

		$e->expects(['structure', 'canceledAt', 'offer' => ['paymentMode'], 'customer' => ['type'], 'sale' => ['priceIncludingVat']]);

		if($e['offer']->isWallet()) {
			return;
		}

		if(
			$e['canceledAt'] === NULL or
			$eDeliveryLast->empty() or
			$e['canceledAt'] >= $eDeliveryLast['doneAt'] or
			$e['renewed'] or
			$e['customer']->isPrivate() === FALSE
		) {
			$e['paidAcceptedActive'] = FALSE;
			return;
		}

		// La somme des règlements payés, comme `invoiceOnPayment()` la passe à la règle : celle-ci ajoute elle-même ce que
		// les avoirs ont rendu, que `PaymentLib::getPaid()` compterait une seconde fois
		$mPayment = \payment\Payment::model()
			->whereStructure($e['structure'])
			->whereSale($e['sale'])
			->whereStatus(\payment\Payment::PAID);

		if(Pass::model()->inTransaction()) {
			$mPayment->option('for-update');
		}

		$paid = (float)$mPayment->getValue(new \Sql('SUM(amountIncludingVat)', 'float'));

		$eSale = clone $e['sale'];
		$eSale['pass'] = $e;

		$e['paidAcceptedActive'] = PaymentLib::getPaidAmountAccepted($eSale, Pass::ACTIVE)($paid);

	}

	// La dernière date des livraisons non annulées d'un abonnement, relue sous le verrou de l'offre par `subscribe()`
	public static function getLastDate(Pass $e): ?string {

		return Delivery::model()
			->select(['last' => new \Sql('MAX(date)')])
			->wherePass($e)
			->whereStatus('!=', Delivery::CANCELED)
			->get()['last'] ?? NULL;

	}

	// Les abonnés en cours de chaque offre, avec ce qu'il leur reste à livrer.
	public static function getByOffers(\Collection $cOffer): \Collection {

		if($cOffer->empty()) {
			return new \Collection();
		}

		return Pass::model()
			->select(Pass::getSelection() + [
				'planned' => Delivery::model()
					->whereStatus(Delivery::PLANNED)
					->group('pass')
					->delegateProperty('pass', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0),
				'next' => Delivery::model()
					->whereStatus(Delivery::PLANNED)
					->group('pass')
					->delegateProperty('pass', new \Sql('MIN(date)'), fn($value) => $value),
			])
			->whereOffer('IN', $cOffer)
			->whereStatus(Pass::ACTIVE)
			->sort(['createdAt' => SORT_ASC])
			->getCollection(NULL, NULL, ['offer', 'id']);

	}

	/**
	 * Le filtre « Reste dû » de la console : les offres `$cOffer` ne gardent que leurs abonnés en cours `$ccPass` qui ont
	 * un reste dû (`PaymentLib::fillLate()`), et une offre sans aucun ne se garde pas. Les terminés et résiliés de la
	 * structure qui en ont un viennent à part, ceux qui ont une échéance en retard d'abord, puis du plus dû au moins dû.
	 * Les uns et les autres passent par une seule lecture du reste dû, que la console sans filtre ne fait que sur les
	 * abonnés en cours.
	 *
	 * @return array{0: \Collection, 1: \Collection, 2: \Collection, 3: float} les offres, leurs abonnés, les terminés et
	 * résiliés, et le reste dû de tous
	 */
	public static function getOwed(\structure\Structure $eStructure, \Collection $cOffer, \Collection $ccPass): array {

		$cPassEnded = Pass::model()
			->select(Pass::getSelection())
			->whereStructure($eStructure)
			->whereStatus('IN', [Pass::CLOSED, Pass::CANCELED])
			->getCollection(index: 'id');

		$ccPassAll = new \Collection();

		foreach($ccPass as $cPass) {
			$ccPassAll[] = $cPass;
		}

		$ccPassAll[] = $cPassEnded;

		PaymentLib::fillLate($ccPassAll);

		$ccPassOwed = new \Collection();
		$owed = 0.0;

		foreach($ccPass as $offerId => $cPass) {

			$cPassOwed = $cPass->find(fn(Pass $e) => $e['owed'] > 0.0);

			if($cPassOwed->notEmpty()) {
				$ccPassOwed[$offerId] = $cPassOwed;
				$owed += $cPassOwed->sum('owed');
			}

		}

		$cPassEndedOwed = $cPassEnded
			->find(fn(Pass $e) => $e['owed'] > 0.0)
			->sort(fn(Pass $a, Pass $b) => [$a['paymentLate'] === NULL, $b['owed'], $a['customer']->getName()] <=> [$b['paymentLate'] === NULL, $a['owed'], $b['customer']->getName()]);

		$owed += $cPassEndedOwed->sum('owed');

		return [
			$cOffer->find(fn(Offer $e) => $ccPassOwed->offsetExists($e['id'])),
			$ccPassOwed,
			$cPassEndedOwed,
			round($owed, 2),
		];

	}

	/**
	 * Une livraison à faire restée sur une date que son offre a fermée, que la console signale (`nextClosed`, la plus
	 * proche, ou NULL) : fermer la date déplace les livraisons qui y tombent (`DeliveryLib::closeDate()`), et une
	 * livraison qui y reste est à annuler. Elle ne compte plus comme prochaine livraison (`next`), qui passe à la
	 * suivante, ou à NULL. Une requête sur les seuls abonnés des offres qui ont fermé une date.
	 */
	public static function fillNextClosed(\Collection $cOffer, \Collection $ccPass): void {

		$cPassClosed = new \Collection();

		foreach($ccPass as $offerId => $cPass) {

			foreach($cPass as $ePass) {

				$ePass['nextClosed'] = NULL;

				if($cOffer[$offerId]->getClosedDates() !== []) {
					$cPassClosed[$ePass['id']] = $ePass;
				}

			}

		}

		if($cPassClosed->empty()) {
			return;
		}

		$cDelivery = Delivery::model()
			->select(['pass', 'date'])
			->wherePass('IN', $cPassClosed)
			->whereStatus(Delivery::PLANNED)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$next = [];

		foreach($cDelivery as $eDelivery) {

			$ePass = $cPassClosed[$eDelivery['pass']['id']];

			if($cOffer[$ePass['offer']['id']]->isClosedDate($eDelivery['date'])) {
				if($ePass['nextClosed'] === NULL) {
					$ePass['nextClosed'] = $eDelivery['date'];
				}
			} else {
				$next[$ePass['id']] ??= $eDelivery['date'];
			}

		}

		foreach($cPassClosed as $ePass) {
			if($ePass['nextClosed'] !== NULL) {
				$ePass['next'] = $next[$ePass['id']] ?? NULL;
			}
		}

	}

	/**
	 * L'abonnement d'une liste de ventes, sous `ePassSource` : celui que souscrit une vente de souscription, et celui
	 * qu'une vente de livraison livre. La liste des ventes y lit le nom de l'offre, et ce que doit encore la souscription
	 * qui règle une livraison (`PaymentLib::fillSettledByPasses()`). Aucune requête quand la liste n'a aucune vente
	 * d'abonnement.
	 */
	public static function fillBySales(\Collection $cSale): void {

		$select = ['id', 'structure', 'status', 'offer' => ['name', 'paymentMode'], 'sale' => ['document', 'priceIncludingVat', 'paymentStatus', 'invoice']];

		$cSalePass = $cSale->find(fn(\selling\Sale $eSale) => $eSale->isPass());
		// La souscription et son avoir portent leur abonnement, dont `\selling\Sale::acceptManualPayment()` lit le mode de règlement
		$cSaleWithPass = $cSale->find(fn(\selling\Sale $eSale) => $eSale['pass']->notEmpty());

		$cDelivery = $cSalePass->empty() ? new \Collection() : Delivery::model()
			->select(['sale', 'pass'])
			->whereSale('IN', $cSalePass)
			->getCollection(index: 'sale');

		// Une requête pour les abonnements livrés et souscrits, un abonnement pouvant être les deux dans la même liste
		$passes = array_merge(
			$cDelivery->getColumnCollection('pass')->getIds(),
			$cSaleWithPass->getColumnCollection('pass')->getIds()
		);

		$cPass = ($passes === []) ? new \Collection() : Pass::model()
			->select($select)
			->whereId('IN', array_unique($passes))
			->getCollection(index: 'id');

		PaymentLib::setPaymentMode($cSaleWithPass, $cPass);

		foreach($cSale as $eSale) {

			if($cDelivery->offsetExists($eSale['id'])) {
				$eSale['ePassSource'] = $cPass[$cDelivery[$eSale['id']]['pass']['id']];
			} else if($eSale->isPassSubscription()) {
				$eSale['ePassSource'] = $cPass[$eSale['pass']['id']];
			} else {
				$eSale['ePassSource'] = new Pass();
			}

		}

		PaymentLib::fillSettledByPasses($cPass);

	}

	/**
	 * L'état de l'abonnement que souscrit chaque vente d'une liste de commandes vue par son client, sous `ePassStatus`, un
	 * abonnement vide pour toute autre vente : la colonne de l'état y dit celui de l'abonnement, que la souscription,
	 * livrée le jour où elle est prise, ne dit pas. Une requête pour toute la liste, aucune sans souscription d'une
	 * structure ouverte aux abonnements.
	 */
	public static function fillStatusBySales(\Collection $cSale): void {

		$cSaleSubscription = $cSale->find(fn(\selling\Sale $eSale) => (
			$eSale->isPassSubscription() and
			PassSetting::isActive($eSale['structure'])
		));

		$cPass = $cSaleSubscription->empty() ? new \Collection() : Pass::model()
			->select(['id', 'status'])
			->whereId('IN', $cSaleSubscription->getColumnCollection('pass'))
			->getCollection(index: 'id');

		// Un avoir porte l'abonnement qu'il rembourse, et une structure hors des abonnements le sien : ni l'un ni l'autre
		// ne dit son état
		foreach($cSale as $eSale) {
			$eSale['ePassStatus'] = ($eSale->isPassSubscription() and $cPass->offsetExists($eSale['pass']['id'])) ? $cPass[$eSale['pass']['id']] : new Pass();
		}

	}

	// Ce que la commande d'un client lit de l'abonnement qu'une livraison ou un avoir lui rattache : le nom de l'offre, et
	// la vente de souscription, que le lien n'ouvre que si le client y a accès (`\selling\Sale::acceptAccess()`)
	public static function getCustomerSelection(): array {
		return ['id', 'customer', 'offer' => ['name'], 'sale' => ['preparationStatus']];
	}

	/**
	 * L'abonnement d'un avoir, pour la commande de son client. Un avoir n'a pas de livraison : il porte son abonnement,
	 * qui ne se montre pas s'il n'est pas celui du client de l'avoir.
	 */
	public static function getForCustomerCreditNote(\selling\Sale $eSale): Pass {

		$ePass = self::getById($eSale['pass']['id'], self::getCustomerSelection());

		if($ePass->empty() or $ePass['customer']->is($eSale['customer']) === FALSE) {
			return new Pass();
		}

		return $ePass;

	}

	// La vente de la souscription, pour la fiche : son montant, et ce que sa zone de règlement lit pour dire ses
	// règlements et savoir s'ils se changent encore (`\payment\PaymentTransactionUi::getPaymentBox()`), sur la vente,
	// sa facture ou sa facture électronique.
	public static function fillPayment(Pass $e): void {

		\selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->get($e['sale']);

		$eInvoice = $e['sale']['invoice'];

		if($eInvoice->notEmpty() and $eInvoice['invoicing']->notEmpty()) {
			// Le chargeur connecte la base de la structure (`\invoicing\InvoicingLib::delegate()`)
			$eInvoice['structure'] = $e['structure'];
			$eInvoice['invoicing?']($eInvoice);
		}

	}

	/**
	 * Les livraisons de la fiche d'un abonnement et de sa commande côté client : toutes, annulées comprises et chacune
	 * avec son avoir (`PaymentLib::fillCreditNotes()`, sur les avoirs `$cSaleCredit` que l'appelant a lus), les prévues,
	 * les faites, la prochaine d'un nombre de livraisons, la dernière à faire, celle à marquer (`eDeliveryDue`) et l'état
	 * de chaque jour du calendrier d'une offre à dates.
	 * Sans `$rankCanceled`, les annulées restent sans rang (`DeliveryLib::getByPass()`). `cDeliveryCanceledWithPass` porte
	 * les livraisons que la résiliation a annulées (`getCanceledWithPass()`).
	 */
	public static function fillDeliveries(Pass $e, \Collection $cSaleCredit, bool $rankCanceled = TRUE): void {

		$e->expects(['status', 'canceledAt', 'offer' => ['type'], 'sale']);

		$e['cDelivery'] = DeliveryLib::getByPass($e, canceled: TRUE, rankCanceled: $rankCanceled);

		PaymentLib::fillCreditNotes($e, $cSaleCredit, $e['cDelivery']);

		$e['cDeliveryCanceledWithPass'] = self::getCanceledWithPass($e);

		$e['cDeliveryPlanned'] = $e['cDelivery']->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED);
		$e['cDeliveryDone'] = $e['cDelivery']->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE);

		// D'un nombre de livraisons, la prochaine est la première à faire : sans date, `getByPass()` les range par
		// position, et celle qu'on a remise à livrer revient avant les autres
		$e['eDeliveryNext'] = ($e['offer']->isCount() and $e['cDeliveryPlanned']->notEmpty()) ?
			$e['cDeliveryPlanned']->first() :
			new Delivery();

		// La dernière livraison à faire, où finit un abonnement résilié à une livraison à venir (`cancel()`)
		$e['eDeliveryLast'] = $e['cDeliveryPlanned']->notEmpty() ? $e['cDeliveryPlanned']->last() : new Delivery();

		// La livraison que la tête de la fiche donne à marquer : celle d'un nombre de livraisons, ou la plus ancienne dont
		// la date est venue, `getByPass()` les rangeant par date
		$cDeliveryDue = $e['cDeliveryPlanned']->find(fn(Delivery $eDelivery) => $eDelivery->isDue());

		if($e['offer']->isCount()) {
			$e['eDeliveryDue'] = $e['eDeliveryNext'];
		} else {
			$e['eDeliveryDue'] = $cDeliveryDue->notEmpty() ? $cDeliveryDue->first() : new Delivery();
		}

		$e['calendar'] = $e['offer']->isCount() ?
			[] :
			DeliveryLib::getCalendar($e['cDelivery']->find(fn(Delivery $eDelivery) => $eDelivery['status'] !== Delivery::CANCELED));

	}

	/**
	 * Les livraisons qu'a annulées la résiliation d'un abonnement `fillCreditNotes()` passé, à distinguer de celles
	 * annulées à l'unité avant elle, dès la résiliation, y compris quand l'abonnement court jusqu'à sa dernière livraison
	 * prise (`canceledAt`, `updateStatus()`). Les premières partagent l'avoir de la résiliation quand elle en a un. Sans
	 * avoir partagé, ce sont les annulées sans avoir qui suivent la dernière livraison faite ou à faire : la résiliation
	 * annule toutes les livraisons après la dernière prise, et une annulée à l'unité d'un abonnement facturé a son propre
	 * avoir. Aucune donnée ne marque une livraison annulée par la résiliation, d'où deux limites sans avoir, réglé par la
	 * cagnotte : une livraison annulée à l'unité placée après la dernière prise rejoint celles de la résiliation, et
	 * d'un nombre de livraisons, une livraison remise à livrer avant une faite puis annulée par la résiliation garde sa
	 * rangée.
	 */
	public static function getCanceledWithPass(Pass $e): \Collection {

		$e->expects(['canceledAt', 'offer' => ['type'], 'cDelivery', 'creditNoteCanceled']);

		if($e['canceledAt'] === NULL) {
			return new \Collection();
		}

		if($e['creditNoteCanceled']->notEmpty()) {
			return $e['cDelivery']->find(fn(Delivery $eDelivery) => (
				$eDelivery['status'] === Delivery::CANCELED and
				$eDelivery['creditNote']->is($e['creditNoteCanceled'])
			));
		}

		// Une offre à dates se lit dans l'ordre de `cDelivery`, celui où `cancel()` compte la dernière prise, et une
		// livraison décalée y prend sa nouvelle place. D'un nombre de livraisons, cet ordre range les faites, seules
		// datées, avant toutes les autres, et une annulée à l'unité y suivrait toujours la dernière faite : l'ordre des
		// positions, celui où les livraisons se font à l'écran, la laisse à sa place
		$cDeliveryOrdered = $e['offer']->isCount() ?
			(clone $e['cDelivery'])->sort('position') :
			$e['cDelivery'];

		$cDeliveryCanceled = new \Collection();

		foreach($cDeliveryOrdered as $eDelivery) {

			if($eDelivery['status'] !== Delivery::CANCELED) {
				$cDeliveryCanceled = new \Collection();
			} else if($eDelivery['creditNote']->empty()) {
				$cDeliveryCanceled[$eDelivery['id']] = $eDelivery;
			}

		}

		return $cDeliveryCanceled;

	}

	public static function getProducts(Pass $e): \Collection {

		return PassProduct::model()
			->select(PassProduct::getSelection() + [
				// L'unité, pour le contenu écrit avec ses quantités (`DeliveryUi::getContent()`)
				'product' => \product\ProductElement::getSelection() + ['unit' => \product\Unit::getSelection()]
			])
			->wherePass($e)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Le taux auquel une vente porte chaque produit du contenu, par position dans `$cPassProduct` : le taux figé à la
	 * souscription, ou zéro quand la vente est sans TVA, comme `\selling\ItemLib::prepareVatRate()` l'écrit sur ses
	 * articles. Le taux figé est celui du produit, que la structure soit assujettie ou non (`buildProducts()`) : il ne se
	 * lit jamais seul pour dire ce qu'une pièce taxe.
	 *
	 * @return list<float>
	 */
	public static function getProductVatRates(bool $hasVat, \Collection $cPassProduct): array {
		return array_map(fn(float $vatRate) => $hasVat ? $vatRate : 0.0, array_values($cPassProduct->getColumn('vatRate')));
	}

	/**
	 * La part du prix de l'abonnement qui revient à chaque produit sur toutes ses livraisons, au prorata de la valeur
	 * du contenu figée à la souscription, au centime inférieur, le dernier produit prenant le reste : arrondies au plus
	 * près, les parts des premiers pourraient dépasser le prix et laisser au dernier une part négative. Les lignes de la souscription, une par
	 * taux, en sont la somme, et chaque vente de livraison en reçoit une part (`DeliveryLib::buildSale()`).
	 *
	 * Les avoirs se rejouent à partir de ces parts : leur arrondi se fige avec la règle de `getCreditNoteAmounts()`.
	 */
	public static function getTotals(Pass $e, \Collection $cPassProduct): array {

		$e->expects(['price']);

		$value = 0.0;

		foreach($cPassProduct as $ePassProduct) {
			$value += $ePassProduct['unitPrice'] * $ePassProduct['number'];
		}

		$totals = [];
		$rest = $e['price'];
		$last = $cPassProduct->count() - 1;

		foreach(array_values($cPassProduct->getArrayCopy()) as $position => $ePassProduct) {

			if($position === $last) {
				$total = $rest;
			} else if($value > 0.0) {
				$total = floor(round($e['price'] * $ePassProduct['unitPrice'] * $ePassProduct['number'] * 100 / $value, 6)) / 100;
			} else {
				$total = floor(round($e['price'] * 100 / $cPassProduct->count(), 6)) / 100;
			}

			$rest = round($rest - $total, 2);
			$totals[] = $total;

		}

		return $totals;

	}

	/**
	 * Ce que la facture d'acompte, son avoir et la finale d'une souscription désignent : chaque produit de l'abonnement,
	 * sa quantité sur toutes les livraisons, son prix unitaire et son montant hors taxes, et son taux (CGI, annexe II,
	 * art. 242 nonies A, I, 8°), puis les dates de livraison déterminées (10°). La vente de la souscription ne porte
	 * qu'une ligne par taux au nom de l'offre (`buildSale()`) : le détail se calcule ici, sans la changer, donc sans
	 * toucher aux écritures qu'elle produit.
	 *
	 * Le montant hors taxes d'un produit est celui de `getProductAmounts()`. Le prix unitaire garde 4 décimales, pour
	 * que quantité × prix retombe sur le montant. Un produit que la vente partage entre deux taux a une ligne par taux,
	 * qui se partagent sa quantité comme son prix. `rank` est le rang du produit dans l'abonnement, le même sur ses deux
	 * lignes.
	 *
	 * `$eSale` est la vente de la souscription, avec sa ventilation par taux (`vatByRate`), que le contenu rend aussi :
	 * c'est celle de la commande entière.
	 *
	 * Les avoirs se rejouent à partir de ces montants et de ces prix : leur arrondi se fige avec la règle de
	 * `getCreditNoteAmounts()`, sans quoi un avoir émis ne redonnerait plus ses lignes.
	 */
	public static function getInvoiceContent(\selling\Sale $eSale): array {

		$eSale->expects(['pass', 'vatByRate']);

		$ePass = Pass::model()
			->select([
				'id', 'price', 'deliveries',
				'offer' => ['name', 'type']
			])
			->whereId($eSale['pass'])
			->get();

		$cPassProduct = self::getProducts($ePass);
		$products = array_values($cPassProduct->getArrayCopy());

		$lines = [];

		foreach(self::getProductAmounts($ePass, $cPassProduct, $eSale['vatByRate']) as ['position' => $position, 'vatRate' => $vatRate, 'amount' => $amount, 'quantity' => $quantity]) {

			$ePassProduct = $products[$position];

			if($quantity === 0.0) {
				throw new \IntegrityException('Vat rate '.$vatRate.' carried by vatByRate has no quantity to invoice', ['sale' => $eSale['id'], 'amount' => $amount]);
			}

			$lines[] = [
				'name' => $ePassProduct['name'],
				'unit' => $ePassProduct['product']['unit'],
				'quantity' => $quantity,
				'unitPrice' => round($amount / $quantity, 4),
				'amount' => $amount,
				'vatRate' => $vatRate,
				'rank' => $position + 1,
			];

		}

		// Une offre à dates fixe toutes les siennes au contrat, un carnet date chaque livraison quand elle est faite
		$cDelivery = Delivery::model()
			->select(['date', 'status'])
			->wherePass($ePass)
			->whereDate('!=', NULL)
			->sort(['date' => SORT_ASC, 'position' => SORT_ASC])
			->getCollection();

		return [
			'eOffer' => $ePass['offer'],
			'deliveries' => $ePass['deliveries'],
			'dates' => $cDelivery->getColumn('date'),
			'datesDone' => $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE)->getColumn('date'),
			'datesCanceled' => $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::CANCELED)->getColumn('date'),
			'lines' => $lines,
			'amount' => round(array_sum(array_column($eSale['vatByRate'], 'amountExcludingVat')), 2),
			'vatByRate' => $eSale['vatByRate'],
		];

	}

	/**
	 * Le montant hors taxes de chaque produit de la souscription à chaque taux où sa vente le porte, dans l'ordre des
	 * produits puis des taux : celui de la facture finale (`getInvoiceContent()`), dont chaque avoir rend une part
	 * (`getCreditNoteContent()`). C'est la part du hors taxes de ce taux dans `$vatByRate`, la ventilation de la vente de
	 * la souscription, au prorata du prix que le produit y prend (`getProductParts()`), au centime inférieur, le dernier
	 * produit du taux prenant le reste : la somme des produits d'un taux retombe au centime sur le hors taxes de ce taux,
	 * celui que la facture taxe (BOI-TVA-DECLA-30-20-20-10, § 220), et arrondies au plus près, les parts des premiers
	 * pourraient dépasser ce hors taxes et laisser au dernier, un produit sans prix par exemple, un montant négatif.
	 *
	 * `quantity` est ce que la ligne prend de la quantité du produit sur toutes les livraisons (`getPartQuantities()`).
	 *
	 * @return list<array{position: int, vatRate: float, amount: float, quantity: float}>
	 */
	public static function getProductAmounts(Pass $e, \Collection $cPassProduct, array $vatByRate): array {

		$amountsByRate = [];

		foreach($vatByRate as ['vatRate' => $vatRate, 'amountExcludingVat' => $amountExcludingVat]) {
			$amountsByRate[(string)(float)$vatRate] = $amountExcludingVat;
		}

		$parts = self::getProductParts($e, $cPassProduct, $vatByRate);

		$positionsByRate = [];

		foreach($parts as $position => $partsProduct) {
			foreach($partsProduct as $rate => $part) {
				$positionsByRate[$rate][] = $position;
			}
		}

		$amounts = [];

		foreach($positionsByRate as $rate => $positions) {

			$partRate = array_sum(array_map(fn(int $position) => $parts[$position][$rate], $positions));
			$rest = $amountsByRate[$rate];
			$last = end($positions);

			foreach($positions as $position) {

				if($position === $last) {
					$amount = $rest;
				} else if($partRate !== 0) {
					$amount = floor(round($parts[$position][$rate] * $amountsByRate[$rate] * 100 / $partRate, 6)) / 100;
				} else {
					$amount = 0.0;
				}

				$rest = round($rest - $amount, 2);
				$amounts[$position][$rate] = $amount;

			}

		}

		$lines = [];

		foreach(self::getPartQuantities($e, $cPassProduct, $parts) as $position => $quantities) {
			foreach($quantities as $rate => $quantity) {

				$lines[] = [
					'position' => $position,
					'vatRate' => (float)$rate,
					'amount' => $amounts[$position][$rate],
					'quantity' => $quantity,
				];

			}
		}

		return $lines;

	}

	/**
	 * Ce que la vente de la souscription porte du prix de chaque produit à chaque taux, en centimes, par position dans
	 * `$cPassProduct` puis par taux, le plus bas d'abord. Un produit a un seul taux, celui qu'il a figé ou zéro sous une
	 * vente sans TVA, sauf quand la vente facture une partie de ses livraisons avec la TVA et l'autre sans : ce que la
	 * ventilation `$vatByRate` ne porte pas à son taux est alors à zéro, et les produits d'un même taux se partagent cet
	 * écart au prorata de leur part du prix (`getTotals()`), par différence des cumuls au centime inférieur.
	 *
	 * Une vente sans ligne à zéro ne partage rien, même quand sa ventilation s'écarte du prix de l'abonnement.
	 *
	 * L'écart se lit sur les montants, seule trace du partage : aucune colonne ne dit quelles livraisons sont sans TVA. Un
	 * centime d'arrondi y ressemble donc à une livraison, et un produit d'un autre taux paraitrait en partie sans TVA. Une
	 * part trop petite pour avoir une quantité n'est pas une livraison : le produit reste entier à son autre taux, et le
	 * montant du taux, que `getProductAmounts()` répartit en entier, va aux produits qui le portent vraiment. Sans aucun
	 * autre produit à ce taux, la part reste, et `getInvoiceContent()` refuse la facture au lieu de perdre son montant.
	 *
	 * @return list<non-empty-array<string, int>>
	 */
	private static function getProductParts(Pass $e, \Collection $cPassProduct, array $vatByRate): array {

		$getCents = fn(float $amount): int => (int)round($amount * 100);

		$totals = array_map($getCents, self::getTotals($e, $cPassProduct));
		$amountsByRate = [];

		foreach($vatByRate as ['vatRate' => $vatRate, 'amount' => $amount]) {
			$amountsByRate[(string)(float)$vatRate] = $getCents($amount);
		}

		$positionsByRate = [];

		foreach(array_values($cPassProduct->getArrayCopy()) as $position => $ePassProduct) {
			$positionsByRate[(string)(float)$ePassProduct['vatRate']][] = $position;
		}

		$parts = [];

		foreach($positionsByRate as $rate => $positions) {

			$isCharged = array_key_exists($rate, $amountsByRate);
			$totalRate = array_sum(array_map(fn(int $position) => $totals[$position], $positions));
			$exempt = array_key_exists('0', $amountsByRate) ? max(0, $totalRate - ($isCharged ? $amountsByRate[$rate] : 0)) : 0;

			$cumulated = 0;

			foreach($positions as $position) {

				$exemptBefore = ($totalRate === 0) ? 0 : intdiv($cumulated * $exempt, $totalRate);
				$cumulated += $totals[$position];
				$exemptProduct = ($totalRate === 0) ? 0 : intdiv($cumulated * $exempt, $totalRate) - $exemptBefore;

				if($isCharged === FALSE) {
					$parts[$position] = ['0' => $totals[$position]];
				} else if($exemptProduct === 0 or (float)$rate === 0.0) {
					$parts[$position] = [$rate => $totals[$position]];
				} else if($exemptProduct === $totals[$position]) {
					$parts[$position] = ['0' => $exemptProduct];
				} else {
					$parts[$position] = ['0' => $exemptProduct, $rate => $totals[$position] - $exemptProduct];
				}

			}

		}

		ksort($parts);

		$quantities = self::getPartQuantities($e, $cPassProduct, $parts);
		$ratesWithQuantity = [];

		foreach($quantities as $quantitiesProduct) {
			$ratesWithQuantity += array_filter($quantitiesProduct, fn(float $quantity) => $quantity > 0.0);
		}

		foreach($parts as $position => $partsProduct) {

			$partsKept = array_filter($partsProduct, fn(int|string $rate) => (
				$quantities[$position][$rate] > 0.0 or
				array_key_exists($rate, $ratesWithQuantity) === FALSE
			), ARRAY_FILTER_USE_KEY);

			if(count($partsKept) < count($partsProduct)) {
				$parts[$position] = [array_key_first($partsKept) => $totals[$position]];
			}

		}

		return $parts;

	}

	/**
	 * La quantité de chaque produit sur toutes ses livraisons, partagée entre ses taux comme son prix (`$parts`), par
	 * différence des cumuls arrondis : les quantités des deux lignes d'un produit refont la sienne.
	 *
	 * @param list<non-empty-array<string, int>> $parts
	 * @return list<non-empty-array<string, float>>
	 */
	private static function getPartQuantities(Pass $e, \Collection $cPassProduct, array $parts): array {

		$e->expects(['deliveries']);

		$quantities = [];

		foreach(array_values($cPassProduct->getArrayCopy()) as $position => $ePassProduct) {

			$quantityProduct = round($ePassProduct['number'] * $e['deliveries'], 2);
			$total = array_sum($parts[$position]);

			$cumulated = 0;
			$quantityBefore = 0.0;

			foreach($parts[$position] as $rate => $part) {

				$cumulated += $part;
				$quantityCumulated = ($total === 0) ? $quantityProduct : round($quantityProduct * ($cumulated / $total), 2);

				$quantities[$position][$rate] = round($quantityCumulated - $quantityBefore, 2);
				$quantityBefore = $quantityCumulated;

			}

		}

		return $quantities;

	}

	/**
	 * Les lignes du XML de la facture finale (BG-25) : une par produit et par livraison, dans l'ordre des produits du PDF
	 * puis des livraisons. Quantité, prix unitaire et taux sont ceux de `getInvoiceContent()`, dont la quantité et le
	 * montant se partagent entre les livraisons (`getDeliveryAmounts()`) : le XML et le PDF disent la même facture.
	 *
	 * `id` (BT-126) est `<article>-<rang du produit>-<position>`, unique dans la facture. L'article est celui de la vente
	 * au taux de la ligne, que la comptabilité relit pour son compte (`\invoicing\Line::getItemIdentifier()`). Un produit
	 * partagé entre deux taux a une ligne à chacun pour chaque livraison, dont la quantité garde 4 décimales, celles du
	 * XML : à deux, quantité × prix s'écarterait de son montant.
	 *
	 * `$issuedAt` est l'instant de l'émission, `NULL` pour une facture qui n'est pas émise (`Delivery::getInvoiceDate()`).
	 *
	 * @return list<array{id: string, eItem: \selling\Item, name: string, unit: \product\Unit, quantity: float, unitPrice: float, amount: float, vatRate: float, date: ?string, note: ?string}>
	 */
	public static function getInvoiceLines(\selling\Sale $eSale, ?string $issuedAt): array {

		$eSale->expects(['pass', 'cItem']);

		$content = self::getInvoiceContent($eSale);

		$cDelivery = Delivery::model()
			->select([
				'position', 'status', 'date', 'doneAt',
				'creditNote' => ['createdAt']
			])
			->wherePass($eSale['pass'])
			->sort(['position' => SORT_ASC])
			->getCollection();

		$dates = [];

		foreach($cDelivery as $eDelivery) {
			$eDelivery['pass'] = new Pass(['offer' => $content['eOffer']]);
			$dates[$eDelivery['position']] = $eDelivery->getInvoiceDate($issuedAt);
		}

		$items = [];

		foreach($eSale['cItem'] as $eItem) {
			$items[(string)(float)$eItem['vatRate']] = $eItem;
		}

		$lines = [];

		foreach($content['lines'] as $line) {

			$eItem = $items[(string)$line['vatRate']];

			foreach(self::getDeliveryAmounts($line['amount'], $content['deliveries']) as $position => $amount) {

				$lines[] = [
					'id' => $eItem['id'].'-'.$line['rank'].'-'.$position,
					'eItem' => $eItem,
					'quantity' => round($line['quantity'] / $content['deliveries'], 4),
					'amount' => $amount,
					'vatRate' => $eItem['vatRate'],
					'date' => $dates[$position],
					'note' => NULL,
				] + $line;

			}

		}

		return $lines;

	}

	/**
	 * Le montant hors taxes d'un produit de la facture finale, partagé entre les livraisons, par position. Chacune prend la
	 * différence entre le cumul arrondi jusqu'à elle et celui d'avant : la somme retombe sur `$amount`, et les centimes
	 * d'écart se répandent au fil des livraisons, au lieu de s'amasser sur la dernière comme dans l'échéancier
	 * (`DeliveryLib::getShares()`). Chaque part reste ainsi à un centime au plus de `$amount` divisé par le nombre de
	 * livraisons. Quantité × prix unitaire peut s'en écarter davantage : le prix, à quatre décimales, porte un arrondi que
	 * la quantité multiplie (0,02 € pour 750 unités par livraison). Le calcul se fait en centimes entiers.
	 *
	 * @return array<int, float>
	 */
	public static function getDeliveryAmounts(float $amount, int $deliveries): array {

		$cents = (int)round($amount * 100);

		$getCumulated = fn(int $position): int => intdiv(2 * $cents * $position + $deliveries, 2 * $deliveries);

		$amounts = [];

		for($position = 1; $position <= $deliveries; $position++) {
			$amounts[$position] = round(($getCumulated($position) - $getCumulated($position - 1)) / 100, 2);
		}

		return $amounts;

	}

	/**
	 * Ce que désigne l'avoir de livraisons annulées (`refund()`) : les produits qu'il retire, en quantités et en montants
	 * négatifs, sous la forme de `getInvoiceContent()`, et ces livraisons, `cDeliveryCanceled`, dans l'ordre de leurs
	 * dates. L'avoir est une facture, qui porte les mêmes mentions que celle qu'il corrige (CGI, art. 289, I, 5) ; sa
	 * vente n'a qu'une ligne par taux, au nom de l'offre. Un taux que l'avoir ne rend pas n'a pas de ligne.
	 *
	 * Le prix unitaire est celui de la facture finale tant que quantité × prix tombe à un centime au plus du montant du
	 * produit. Au-delà, la ligne ne se recalculerait plus, et le prix est celui que l'avoir rend (décidé le 2026-12-10).
	 *
	 * Les avoirs d'avant sont ceux de la même souscription, dans l'ordre de leurs ventes, que le verrou de l'abonnement
	 * fait se suivre : ni leur numéro ni leur date ne le donnent.
	 */
	public static function getCreditNoteContent(\selling\Sale $eSale): array {

		$eSale->expects(['id', 'pass', 'duplicateOf', 'vatByRate']);

		$eSaleSubscription = \selling\Sale::model()
			->select(['pass', 'vatByRate'])
			->whereId($eSale['duplicateOf'])
			->get();

		$cSaleCredit = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->select(['id', 'vatByRate'])
			->whereDuplicateOf($eSale['duplicateOf'])
			->wherePass($eSale['pass'])
			->whereId('<=', $eSale['id'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cDelivery = Delivery::model()
			->select(['id', 'position', 'date', 'dateInitial'])
			->wherePass($eSale['pass'])
			->whereCreditNote($eSale)
			->sort(['date' => SORT_ASC, 'position' => SORT_ASC])
			->getCollection();

		$content = self::getInvoiceContent($eSaleSubscription);
		$amounts = self::getCreditNoteProductAmounts($content['lines'], $eSaleSubscription['vatByRate'], $eSale['vatByRate'], $cSaleCredit);

		$lines = [];

		foreach($content['lines'] as $position => $line) {

			if(isset($amounts[$position]) === FALSE) {
				continue;
			}

			$amount = $amounts[$position];
			$quantity = round($line['quantity'] / $content['deliveries'] * $cDelivery->count(), 2);

			// Le rang du produit, repris de la finale, son hors taxes et sa quantité par livraison sur elle : le XML désigne ses
			// lignes, que le rang compte sans sauter le taux que l'avoir ne rend pas (`getCreditNoteLines()`)
			$lines[] = [
				'quantity' => -1 * $quantity,
				'unitPrice' => (round(abs($quantity * $line['unitPrice'] - $amount), 6) <= 0.01) ? $line['unitPrice'] : round($amount / $quantity, 4),
				'amount' => -1 * $amount,
				'amountFinal' => $line['amount'],
				'quantityDelivery' => round($line['quantity'] / $content['deliveries'], 2),
			] + $line;

		}

		return [
			'lines' => $lines,
			'amount' => round(array_sum(array_column($eSale['vatByRate'], 'amountExcludingVat')), 2),
			'vatByRate' => $eSale['vatByRate'],
			'cDeliveryCanceled' => $cDelivery,
		] + $content;

	}

	/**
	 * Les lignes du XML de l'avoir de livraisons annulées (BG-25) : une par produit qu'il retire et par livraison, celles de
	 * la finale qu'il corrige, au signe près (`getInvoiceLines()`), dans l'ordre des produits du PDF puis des positions.
	 * `id` (BT-126) est celui de la ligne de la finale, `<article de l'avoir au taux du produit>-<rang du produit sur la
	 * finale>-<position>` : l'avoir et la ligne qu'il retire se répondent, et la comptabilité relit le compte du produit
	 * par ce rang (`\invoicing\Line::getItemRank()`).
	 *
	 * Nom, prix unitaire et taux sont ceux du PDF de l'avoir (`getCreditNoteContent()`), la quantité celle de la finale par
	 * livraison, et le montant du produit se partage entre ses livraisons (`getCreditNoteDeliveryAmounts()`) : la somme
	 * des lignes d'un taux est la base de l'avoir à ce taux. Quantité et montant portent le signe de la vente, prix positif.
	 *
	 * Aucune date : l'avoir ne constate aucune livraison, et une période affirmerait qu'elle a eu lieu. La note de la ligne
	 * (BT-127) désigne la livraison annulée (avis du 2026-12-10, CGI, annexe II, art. 242 nonies A, I, 8°).
	 *
	 * @return list<array{id: string, eItem: \selling\Item, name: string, unit: \product\Unit, quantity: float, unitPrice: float, amount: float, vatRate: float, date: NULL, note: string}>
	 */
	public static function getCreditNoteLines(\selling\Sale $eSale): array {

		$eSale->expects(['cItem']);

		$content = self::getCreditNoteContent($eSale);

		$deliveries = [];

		foreach($content['cDeliveryCanceled'] as $eDelivery) {
			$deliveries[$eDelivery['position']] = $eDelivery;
		}

		ksort($deliveries);

		$items = [];

		foreach($eSale['cItem'] as $eItem) {
			$items[(string)(float)$eItem['vatRate']] = $eItem;
		}

		$lines = [];

		foreach($content['lines'] as $line) {

			$eItem = $items[(string)$line['vatRate']];
			$weights = array_intersect_key(self::getDeliveryAmounts($line['amountFinal'], $content['deliveries']), $deliveries);

			foreach(self::getCreditNoteDeliveryAmounts(-1 * $line['amount'], $weights) as $position => $amount) {

				$lines[] = [
					'id' => $eItem['id'].'-'.$line['rank'].'-'.$position,
					'eItem' => $eItem,
					'quantity' => -1 * $line['quantityDelivery'],
					'amount' => -1 * $amount,
					'vatRate' => $eItem['vatRate'],
					'date' => NULL,
					'note' => InvoiceUi::getDeliveryCanceledNote($deliveries[$position]),
				] + $line;

			}

		}

		return $lines;

	}

	/**
	 * Le hors taxes `$amount` qu'un avoir retire à un produit, partagé entre ses livraisons au prorata de `$weights`, ce
	 * que la finale porte du produit pour chacune (`getDeliveryAmounts()`), par position : chacune au centime inférieur,
	 * puis un centime de plus à celles dont le reste est le plus fort, à égalité la première position. Tous poids nuls,
	 * la dernière prend tout. La somme retombe sur `$amount`. Le calcul se fait en centimes entiers, sans division
	 * flottante (règle 4 de l'avoir, décidée le 2026-12-10).
	 *
	 * @param non-empty-array<int, float> $weights
	 * @return array<int, float>
	 */
	public static function getCreditNoteDeliveryAmounts(float $amount, array $weights): array {

		ksort($weights);

		$cents = (int)round($amount * 100);
		$weights = array_map(fn(float $weight): int => (int)round($weight * 100), $weights);
		$total = array_sum($weights);

		if($total === 0) {

			$shares = array_map(fn(int $weight) => 0, $weights);
			$shares[array_key_last($shares)] = $cents;

		} else {

			$shares = array_map(fn(int $weight) => intdiv($cents * $weight, $total), $weights);
			$remainders = array_map(fn(int $weight) => ($cents * $weight) % $total, $weights);

			// Le tri est stable : à égalité, la première position passe avant
			arsort($remainders);

			foreach(array_slice(array_keys($remainders), 0, $cents - array_sum($shares)) as $position) {
				$shares[$position]++;
			}

		}

		return array_map(fn(int $share) => round($share / 100, 2), $shares);

	}

	/**
	 * Le hors taxes que l'avoir de ventilation `$vatByRate` retire à chaque produit de la souscription, sous les clés de
	 * `$lines`, pour chacun de ses taux (`getCreditNoteAmounts()`). `$lines` porte le hors taxes (`amount`) et le taux
	 * (`vatRate`) de chaque ligne de la facture finale, `$vatByRateSubscription` la ventilation de la souscription, et
	 * `$cSaleCredit` ses avoirs jusqu'à celui-ci compris, du plus ancien au plus récent, avec la leur. Le contenu de
	 * l'avoir (`getCreditNoteContent()`) et ses comptes (`getAccountProducts()`) en partent tous deux.
	 *
	 * @param array<int, array{amount: float, vatRate: float}> $lines
	 * @return array<int, float>
	 */
	public static function getCreditNoteProductAmounts(array $lines, array $vatByRateSubscription, array $vatByRate, \Collection $cSaleCredit): array {

		$getRate = fn(array $vatByRates, float $vatRate): ?array => array_find($vatByRates, fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);

		$amounts = [];

		foreach($vatByRate as $vatByRateCurrent) {

			$vatRate = (float)$vatByRateCurrent['vatRate'];
			$creditNotes = [];

			foreach($cSaleCredit as $eSaleCredit) {

				$vatByRateCredit = $getRate($eSaleCredit['vatByRate'], $vatRate);

				if($vatByRateCredit !== NULL) {
					$creditNotes[] = [
						'amountExcludingVat' => -1 * $vatByRateCredit['amountExcludingVat'],
						'amount' => -1 * $vatByRateCredit['amount'],
					];
				}

			}

			$amounts += self::getCreditNoteAmounts(
				array_map(fn(array $line) => $line['amount'], array_filter($lines, fn(array $line) => $line['vatRate'] === $vatRate)),
				$getRate($vatByRateSubscription, $vatRate)['amount'],
				$creditNotes
			);

		}

		return $amounts;

	}

	/**
	 * Les produits du contenu de l'abonnement que l'article d'une souscription ou de l'un de ses avoirs porte, ceux de
	 * son taux, par position dans le contenu, celle que le rang de BT-126 compte à partir de un (`getInvoiceLines()`).
	 * Chacun vient avec le hors taxes que la pièce lui donne : celui de la facture finale pour la souscription
	 * (`getProductAmounts()`), celui que l'avoir retire pour un avoir (`getCreditNoteProductAmounts()`), la même règle
	 * que les lignes de la pièce. Rien pour l'article d'une autre vente de l'abonnement.
	 *
	 * La vente se lit parmi celles de la structure, que `getSaleForAccount()` lit en une fois pour tous les articles.
	 *
	 * @return array<int, array{0: \product\Product, 1: float}>
	 */
	public static function getAccountProducts(\selling\Item $eItem): array {

		$eItem->expects(['sale', 'vatRate']);

		$eSale = self::getSaleForAccount($eItem['sale']);

		$ePass = $eSale['pass'];

		if($ePass->empty()) {
			return [];
		}

		$cPassProduct = $ePass['cPassProduct'];

		if($eSale->is($ePass['sale'])) {

			$lines = self::getProductAmounts($ePass, $cPassProduct, $eSale['vatByRate']);
			$amounts = array_column($lines, 'amount');

		} else if(
			$eSale['duplicateOf']->notEmpty() and
			$eSale['duplicateOf']['cSaleCredit']->offsetExists($eSale['id'])
		) {

			$vatByRateSubscription = $eSale['duplicateOf']['vatByRate'];

			$lines = self::getProductAmounts($ePass, $cPassProduct, $vatByRateSubscription);

			// Les avoirs d'avant sont ceux de la même souscription et du même abonnement, comme ceux que lit `getCreditNoteContent()`
			$cSaleCredit = $eSale['duplicateOf']['cSaleCredit']->find(fn(\selling\Sale $eSaleCredit) => (
				$eSaleCredit['pass']->is($ePass) and
				$eSaleCredit['id'] <= $eSale['id']
			));

			$amounts = self::getCreditNoteProductAmounts($lines, $vatByRateSubscription, $eSale['vatByRate'], $cSaleCredit);

		} else {
			return [];
		}

		$vatRate = (float)$eItem['vatRate'];
		$productsFrozen = array_values($cPassProduct->getArrayCopy());
		$products = [];

		foreach($lines as $key => $line) {

			if(
				$line['vatRate'] === $vatRate and
				array_key_exists($key, $amounts)
			) {
				$products[$line['position']] = [$productsFrozen[$line['position']]['product'], $amounts[$key]];
			}

		}

		return $products;

	}

	/**
	 * Oublie les ventes d'abonnement lues pour leurs comptes, ce que fait l'écriture d'un compte de produit
	 * (`\product\ProductLib::update()`), qu'une réponse peut relire aussitôt.
	 */
	public static function clearCache(): void {
		self::$cSaleForAccountByStructure = [];
	}

	/**
	 * La vente d'abonnement `$eSale` avec ce que `getAccountProducts()` en lit, parmi celles de la structure connectée
	 * que la première demande lit toutes, en cinq requêtes : un export, une liste ou les débits d'une cagnotte en
	 * demandent une par article, et le nombre de requêtes ne suit pas celui des pièces. Une vente que cette lecture
	 * n'a pas vue, née après elle, se lit seule. Un avoir ne compte que les avoirs qui le précèdent : celui qui naît
	 * après une lecture ne change rien à ce qu'elle rend.
	 */
	private static function getSaleForAccount(\selling\Sale $eSale): \selling\Sale {

		$eStructure = \structure\Structure::getConnected();

		self::$cSaleForAccountByStructure[$eStructure['id']] ??= self::getSalesForAccount($eStructure);

		$cSale = self::$cSaleForAccountByStructure[$eStructure['id']];

		if($cSale->offsetExists($eSale['id']) === FALSE) {

			$cSale[$eSale['id']] = \selling\Sale::model()
				->select(self::selectSaleForAccount())
				->whereId($eSale)
				->get();

		}

		return $cSale[$eSale['id']];

	}

	/**
	 * Les ventes d'abonnement de la structure, les souscriptions et leurs avoirs, désignées par ses abonnements : aucun
	 * index de `sellingSale` ne porte `pass`, et la structure seule y parcourt toutes ses ventes. Les identifiants
	 * donnés en liste laissent l'optimiseur unir la clé primaire et l'index de `duplicateOf`.
	 */
	private static function getSalesForAccount(\structure\Structure $eStructure): \Collection {

		$saleIds = Pass::model()
			->whereStructure($eStructure)
			->getColumn('sale')
			->getIds();

		if($saleIds === []) {
			return new \Collection();
		}

		return \selling\Sale::model()
			->select(self::selectSaleForAccount())
			->whereStructure($eStructure)
			->where('m1.pass IS NOT NULL')
			->or(
				fn() => $this->whereId('IN', $saleIds),
				fn() => $this->whereDuplicateOf('IN', $saleIds)
			)
			->getCollection(index: 'id');

	}

	/**
	 * La vente d'un article, son abonnement, son contenu figé avec le compte de chaque produit, et la souscription
	 * qu'un avoir duplique avec ses avoirs, lus par elle, que l'index de `duplicateOf` sert. Fabriquée à chaque appel : les modèles
	 * délégués ne servent qu'à une requête.
	 */
	private static function selectSaleForAccount(): array {

		return [
			'id', 'vatByRate',
			'duplicateOf' => [
				'vatByRate',
				'cSaleCredit' => \selling\SaleLib::whereCreditNote(new \selling\SaleModel(), 'm')
					->select(['id', 'pass', 'vatByRate'])
					->sort(['id' => SORT_ASC])
					->delegateCollection('duplicateOf', 'id'),
			],
			'pass' => [
				'price', 'deliveries', 'sale',
				'cPassProduct' => new PassProductModel()
					->select([
						'id', 'number', 'unitPrice', 'vatRate',
						'product' => ['profile', 'proAccountNumber', 'privateAccountNumber', 'variantOf' => ['proAccountNumber', 'privateAccountNumber']],
					])
					->sort(['id' => SORT_ASC])
					->delegateCollection('pass', 'id'),
			],
		];

	}

	/**
	 * Le hors taxes que le dernier des avoirs `$creditNotes` retire à chaque produit d'un taux, sous les clés de `$amounts`,
	 * ce que la facture finale en porte. Seule lecture de ce partage, en centimes entiers :
	 * 1. chaque produit reçoit sa part de l'avoir, au prorata de la finale, au centime inférieur. Les centimes restants
	 *    vont, un par produit, à ceux dont la part ne tombait pas juste et à qui il manque le plus au cumul des avoirs ;
	 * 2. l'avoir qui solde le taux donne à chacun ce qui lui manque au cumul, au centime inférieur et jamais moins que
	 *    zéro, puis les centimes restants à qui il manque le plus. Si ces montants dépassent l'avoir, la règle 1 s'applique ;
	 * 3. l'avoir qui solde est celui où le montant des avoirs, lui compris, atteint celui de la souscription,
	 *    `$amountSubscription`, sous les taxes de la vente, toutes taxes comprises pour un particulier, hors taxes pour un
	 *    professionnel. Ni l'état des livraisons ni celui de l'abonnement, qui changent, ne se lisent.
	 * À égalité, le premier produit passe avant.
	 *
	 * Les avoirs d'un contrat annulé en entier rendent le hors taxes de la finale (`getCreditNoteVat()`) : chaque produit
	 * revient à sa part de la finale. Un avoir émis avant cette règle a pu porter une base arrondie sur la sienne seule,
	 * et la somme différer de quelques centimes : chaque produit revient alors à sa part du hors taxes que les avoirs portent.
	 *
	 * Rien n'est enregistré, chaque avoir se rejoue depuis le premier : la règle ne change plus une fois un avoir émis, qui
	 * ne redonnerait plus ses montants (décidé le 2026-12-10).
	 *
	 * @param array<int, float> $amounts
	 * @param non-empty-list<array{amountExcludingVat: float, amount: float}> $creditNotes Du plus ancien à celui qu'on
	 * veut, en positif
	 * @return array<int, float>
	 */
	public static function getCreditNoteAmounts(array $amounts, float $amountSubscription, array $creditNotes): array {

		$getCents = fn(float $amount): int => (int)round($amount * 100);

		$amounts = array_map($getCents, $amounts);
		$total = array_sum($amounts);

		// Ce que les avoirs déjà rejoués ont retiré
		$removed = array_map(fn(int $amount) => 0, $amounts);
		$removedAmount = 0;

		foreach($creditNotes as $creditNote) {

			$base = $getCents($creditNote['amountExcludingVat']);
			$cumulated = array_sum($removed) + $base;
			$removedAmount += $getCents($creditNote['amount']);

			$shares = array_map(fn(int $amount) => intdiv($amount * $base, $total), $amounts);
			$candidates = array_filter($amounts, fn(int $amount) => ($amount * $base) % $total !== 0);

			if($removedAmount === $getCents($amountSubscription)) {

				$missing = [];

				foreach($amounts as $key => $amount) {
					$missing[$key] = max(0, intdiv($amount * $cumulated, $total) - $removed[$key]);
				}

				if(array_sum($missing) <= $base) {
					$shares = $missing;
					$candidates = $amounts;
				}

			}

			// Ce qui manque encore à chacun au cumul, multiplié par `$total` pour rester entier
			$gaps = [];

			foreach($candidates as $key => $amount) {
				$gaps[$key] = $amount * $cumulated - ($removed[$key] + $shares[$key]) * $total;
			}

			// Le tri est stable : à égalité, le premier produit passe avant
			arsort($gaps);

			foreach(array_slice(array_keys($gaps), 0, $base - array_sum($shares)) as $key) {
				$shares[$key]++;
			}

			foreach($shares as $key => $share) {
				$removed[$key] += $share;
			}

		}

		return array_map(fn(int $share) => round($share / 100, 2), $shares);

	}

	/**
	 * Le contenu de l'offre figé à la souscription, au prix particulier et au taux d'aujourd'hui : un changement de
	 * prix au catalogue ne touche pas un abonnement déjà souscrit. Le taux est celui du produit, même chez une structure
	 * non assujettie : l'absence de TVA se lit sur chaque vente (`getProductVatRates()`), et un zéro figé ici ne se
	 * distinguerait plus d'un produit à taux nul le jour où la structure devient assujettie.
	 *
	 * Un produit du contenu sorti du catalogue reste dans l'offre jusqu'à ce que le producteur le décoche, sans prix
	 * particulier peut-être : il est figé à zéro et ne compte pas dans la valeur du contenu qui répartit le prix
	 * (`getTotals()`), comme le panneau « Modifier l'abonnement ».
	 */
	public static function buildProducts(Pass $e): \Collection {

		$e->expects(['structure', 'offer' => ['cOfferProduct']]);

		$hasVat = $e['structure']->hasVat();
		$vatRates = \product\ProductSetting::getVatRates($e['structure']);

		$cPassProduct = new \Collection();

		foreach($e['offer']['cOfferProduct'] as $eOfferProduct) {

			$eProduct = $eOfferProduct['product'];

			// `getVatRate()` rend zéro à une structure non assujettie, et refuse à une assujettie un code absent de sa zone
			$vatRate = $hasVat ? \product\ProductSetting::getVatRate($e['structure'], $eProduct['vat']) : ($vatRates[$eProduct['vat']] ?? NULL);

			$cPassProduct[] = new PassProduct([
				'structure' => $e['structure'],
				'product' => $eProduct,
				'name' => $eProduct->getName(withPrincipal: TRUE),
				'number' => $eOfferProduct['number'],
				'unitPrice' => ($eProduct['privatePrice'] === NULL) ? 0.0 : $eProduct['privatePrice'],
				'vatRate' => $vatRate ?? 0.0,
			]);

		}

		return $cPassProduct;

	}

	/**
	 * La vente de la souscription, livrée du jour : une ligne par taux sur le produit de l'offre, la somme des parts
	 * des produits de ce taux (`getTotals()`), et une seule à zéro sous une vente sans TVA (`getProductVatRates()`).
	 * `$input` l'emporte sur la livraison du jour.
	 */
	private static function buildSale(Pass $e, \Collection $cPassProduct, array $input = []): \selling\Sale {

		$eStructure = $e['structure'];
		$eProduct = \product\ProductLib::getById($e['offer']['product']['id'], \product\Product::getSelection());

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'customer' => $e['customer'],
			'profile' => \selling\Sale::SALE,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), $input + [
			'customer' => $e['customer']['id'],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => \selling\Sale::DELIVERED,
		], new \PropertyList('create'));

		$fw->validate();

		// Le prix de l'abonnement est celui de l'offre : la remise du client ne s'y applique pas
		$eSale['discountPercent'] = 0;

		$rates = [];

		foreach(self::getProductVatRates($eSale['hasVat'], $cPassProduct) as $position => $vatRate) {
			$key = (string)$vatRate;
			$rates[$key] = round(($rates[$key] ?? 0.0) + $e['totals'][$position], 2);
		}

		$eSale['cItemCreate'] = new \Collection();

		foreach($rates as $rate => $amount) {

			$eSale['cItemCreate'][] = new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'name' => $eProduct['name'],
				'product' => $eProduct,
				'unitPrice' => $amount,
				'unitPriceInitial' => NULL,
				'number' => 1,
				'vatRate' => (float)$rate,
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
				'discountable' => FALSE,
			]);

		}

		return $eSale;

	}

	/**
	 * Le moyen et la date d'un règlement noté à la souscription, facultatifs : sans moyen, la vente reste à régler et
	 * n'a pas encore de facture (`invoiceOnPayment()`). La facture d'un règlement noté prend sa date, que la
	 * numérotation n'admet pas avant celle de la dernière facture de la structure : ici la date se refuse et se corrige
	 * dans le même formulaire, alors qu'un règlement noté après coup prend la date de la dernière facture
	 * (`invoiceOnPayment()`).
	 */
	public static function buildPayment(Pass $e, array $input): void {

		$e->expects(['structure', 'offer' => ['paymentMode']]);

		// Réglé par la cagnotte, l'abonnement n'a ni échéance ni règlement à la souscription : chaque livraison faite
		// débite sa part (`debitWallet()`), et un envoi qui en porte n'y change rien
		if($e['offer']->isWallet()) {
			$e['payments'] = 1;
			$e['method'] = new \payment\Method();
			$e['paidAt'] = NULL;
			return;
		}

		// Le nombre d'échéances, borné par les livraisons dans `subscribe()`, qui les connaît
		$e['payments'] = (int)($input['payments'] ?? 1);

		$methodId = (int)($input['method'] ?? 0);

		if($methodId === 0) {
			$e['method'] = new \payment\Method();
			$e['paidAt'] = NULL;
			return;
		}

		// Les modes que le panneau propose, ceux d'un client sans cagnotte : la cagnotte ne règle pas un abonnement.
		$cMethod = \payment\MethodLib::getForManualPayment($e['structure'], new \selling\Customer());

		if($cMethod->offsetExists($methodId) === FALSE) {
			Pass::fail('method.check');
			return;
		}

		$e['method'] = $cMethod[$methodId];

		$paidAt = $input['paidAt'] ?? NULL;

		if(
			is_string($paidAt) === FALSE or
			\util\DateLib::isValid($paidAt) === FALSE or
			$paidAt > \Clock::date()
		) {
			Pass::fail('paidAt.check');
			return;
		}

		$lastDate = \selling\InvoiceLib::getLastDate($e['structure']);

		if(
			$lastDate !== NULL and
			$paidAt < $lastDate
		) {
			Pass::fail('paidAt.invoice', ['date' => $lastDate]);
			return;
		}

		$e['paidAt'] = $paidAt;

	}

	/**
	 * Ce que la souscription écrit, tout construit avant la transaction : la vente livrée du jour, son règlement si un
	 * moyen est posté, l'abonnement, son contenu figé, ses livraisons, et la facture de la vente quand le règlement est
	 * noté. Sans règlement, la facture attend qu'il le soit (`invoiceOnPayment()`) : la TVA d'un bien payé d'avance est
	 * exigible à l'encaissement (CGI, art. 269, 2, a). Réglé en plusieurs fois, l'abonnement reçoit ses échéances
	 * (`PaymentLib::build()`), et le mode noté règle la première, que sa facture d'acompte suit (`invoiceOnPayment()`).
	 *
	 * La facture se construit dans la transaction, la vente devant exister. Refusée, elle ne défait ni l'abonné ni son
	 * règlement : l'argent est reçu, et la facture suit la règle de `invoiceOnPayment()`.
	 */
	public static function subscribe(Pass $e): void {

		$e->expects(['structure', 'offer' => ['product', 'cOfferProduct'], 'customer', 'startAt', 'price', 'method', 'paidAt', 'payments']);

		$dates = $e['offer']->isCount() ? [] : OfferLib::getDates($e['offer'], $e['startAt']);
		$e['deliveries'] = $e['offer']->isCount() ? $e['offer']['deliveries'] : count($dates);

		$cPassProduct = self::buildProducts($e);
		$e['totals'] = self::getTotals($e, $cPassProduct);

		$eSale = self::buildSale($e, $cPassProduct);

		Pass::model()->beginTransaction();

			// Un second envoi du même ajout relit l'offre verrouillée et trouve l'abonné du premier. Une date fermée entre la
			// construction et le verrou (`DeliveryLib::closeDate()`) est relue ici : le nombre de livraisons ne change
			// pas, leurs dates si.
			$eOfferLocked = Offer::model()
				->select(['closedDates', 'paymentMode'])
				->whereId($e['offer'])
				->getForUpdate();

			$e['offer']['closedDates'] = $eOfferLocked['closedDates'];

			$fw = new \FailWatch();

			// Le règlement a été construit sur le mode lu avant le verrou : un changement de mode passé entre-temps, que
			// seule une offre sans abonné accepte, ferait naître la souscription sur l'ancien
			if($eOfferLocked['paymentMode'] !== $e['offer']['paymentMode']) {
				Pass::fail('offer.paymentMode');
			}

			if(self::countRunningByCustomer($e['offer'], $e['customer']) > 0) {
				Pass::fail('customer.duplicate');
			}

			if($e['offer']->isCount() === FALSE) {

				// Le carnet renouvelé (`from`) a pu recevoir, d'un décalage, une livraison après la première du carnet neuf
				$ePassFrom = $e->getFrom();

				if(
					$e['offer']->isClosedDate($e['startAt']) or
					(
						$ePassFrom->notEmpty() and
						$e['startAt'] <= self::getLastDate($ePassFrom)
					)
				) {
					Pass::fail('startAt.offered');
				} else {
					$dates = OfferLib::getDates($e['offer'], $e['startAt']);
				}

			}

			if(
				$e['payments'] < 1 or
				$e['payments'] > PaymentLib::getMax($e['deliveries'], $e['price'])
			) {
				Pass::fail('payments.check');
			}

			// Rien n'est encore écrit : la transaction se referme sans défaire celle d'un appelant
			$fw->validate(onKo: fn() => Pass::model()->commit());

			// Chaque livraison faite débite la cagnotte du client (`debitWallet()`) : celle d'un client qui n'en a pas s'active
			// à zéro avec l'abonnement, pour qu'un crédit puisse la régler (`\payment\WalletLib::enable()`)
			if($eOfferLocked['paymentMode'] === Offer::WALLET) {

				$eCustomer = \selling\Customer::model()
					->select(['id', 'structure', 'wallet'])
					->whereId($e['customer'])
					->getForUpdate();

				if($eCustomer->acceptWallet() === FALSE) {
					\payment\WalletLib::enable($eCustomer, 0.0);
				}

			}

			\selling\SaleLib::create($eSale);

			$e['cPayment'] = PaymentLib::build($e, $e['payments'], $dates);

			// Le règlement est noté avant que la vente ne porte son abonnement (`updatePass()`) : `invoiceOnPayment()`, appelé
			// par la vente réglée, l'ignore alors, et la facture est créée plus bas, une seule fois, dans cette transaction
			if(
				$e['method']->notEmpty() and
				$e['cPayment']->empty()
			) {

				\selling\Sale::model()
					->select(['paymentStatus'])
					->get($eSale);

				\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, $e['method']);
				\payment\PaymentTransactionLib::updatePaid($eSale, [], $e['paidAt']);

			}

			$e['sale'] = $eSale;

			self::createOnSale($e, $eSale, $cPassProduct, $dates);

			foreach($e['cPayment'] as $ePayment) {
				$ePayment['pass'] = $e;
				PaymentLib::create($ePayment);
			}

			if($e['method']->notEmpty()) {

				if($e['cPayment']->empty()) {

					$eInvoice = self::buildInvoiceOrRefuse($eSale, 'history', self::getNewInvoice($e['structure'], $e['customer']), new \PropertyList('create', 'pass'), fn(\selling\Invoice $eInvoice, \PropertyList $l) => self::buildFinal($eInvoice, $eSale, $e['paidAt'], $l));

					if($eInvoice->notEmpty()) {
						\selling\InvoiceLib::create($eInvoice);
					}

				} else {

					// La vente porte déjà son abonnement et ses échéances : la garde de la souscription accepte la première
					\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
						new \payment\Payment([
							'structure' => $e['structure'],
							'method' => $e['method'],
							'amountIncludingVat' => $e['cPayment']->first()['amount'],
							'status' => \payment\Payment::PAID,
							'paidAt' => $e['paidAt'],
						])
					]));

				}

			}

		Pass::model()->commit();

	}

	/**
	 * L'abonnement d'une vente, ou un abonnement vide, lu sans verrou : le lien d'une vente à son abonnement ne change
	 * jamais. Un geste qui touche la vente le lit avant d'ouvrir sa transaction, pour que le verrou de l'abonnement
	 * (`lock()`) en soit la première lecture : sous REPEATABLE READ, la première lecture simple fixe l'instantané que
	 * liront toutes les suivantes.
	 */
	public static function getBySale(\selling\Sale $eSale): Pass {

		if($eSale->empty()) {
			return new Pass();
		}

		$eSaleRead = \selling\Sale::model()
			->select(['pass'])
			->whereId($eSale)
			->get();

		if($eSaleRead->empty()) {
			return new Pass();
		}

		return $eSaleRead['pass'];

	}

	// La souscription d'une offre réglée par la cagnotte (`Offer::isWallet()`)
	private static function isWalletBySale(\selling\Sale $eSale): bool {

		return Pass::model()
			->join(Offer::model(), 'm1.offer = m2.id')
			->where('m1.sale', $eSale)
			->where('m2.paymentMode', Offer::WALLET)
			->exists();

	}

	/**
	 * Débite de la cagnotte du client la part des livraisons faites d'un abonnement réglé par elle, que la cagnotte n'a
	 * pas encore réglée : le prix des positions faites (`DeliveryLib::getCumulatedByPositions()`), lu comme la clôture
	 * le lit (`DeliveryLib::getSharesAt()`), moins le réglé de la souscription. Une livraison annulée sort du décompte
	 * sans décaler la part des suivantes. Appelé à chaque livraison faite (`DeliveryLib::done()`) et à chaque crédit de
	 * la cagnotte (`PaymentObserverLib::walletCreated()`). Rend vrai quand une part est débitée.
	 *
	 * Le réglé et les livraisons faites se relisent en lectures verrouillantes, après la fiche puis l'abonnement : sous
	 * REPEATABLE READ, une lecture simple reverrait l'instantané d'avant une livraison validée, et la même part partirait
	 * deux fois. Rien n'est débité quand la part est nulle, après un règlement noté à la main. Une livraison remise à
	 * livrer a rendu sa part (`DeliveryLib::undo()`), qu'elle redébite refaite. Un solde libre qui ne couvre pas toutes
	 * les parts dues en règle autant de parts entières qu'il peut, les plus anciennes : les autres restent dues, et le
	 * prochain crédit les rattrape.
	 * Le règlement est daté du jour réel, jamais de la livraison.
	 */
	public static function debitWallet(Pass $e): bool {

		$e->expects(['id', 'customer']);

		Pass::model()->beginTransaction();

			\selling\Customer::model()
				->select('id')
				->whereId($e['customer'])
				->getForUpdate();

			$ePass = Pass::model()
				->select(['id', 'sale', 'customer', 'price', 'deliveries', 'status', 'offer' => ['paymentMode']])
				->whereId($e)
				->getForUpdate();

			if(
				$ePass->empty() or
				$ePass['offer']->isWallet() === FALSE
			) {
				Pass::model()->commit();
				return FALSE;
			}

			$positions = Delivery::model()
				->wherePass($ePass)
				->whereStatus(Delivery::DONE)
				->sort(['position' => SORT_ASC])
				->option('for-update')
				->getColumn('position');

			$paid = \payment\Payment::model()
				->select(['id', 'amountIncludingVat'])
				->whereSale($ePass['sale'])
				->whereStatus(\payment\Payment::PAID)
				->option('for-update')
				->getCollection()
				->sum('amountIncludingVat');

			$ePass['sale']['customer'] = $ePass['customer'];

			// Par parts entières, de toutes les parts dues à la plus ancienne : un solde qui ne les couvre pas toutes
			// règle celles qu'il couvre, et les autres attendent le prochain crédit
			$debited = FALSE;

			for($number = count($positions); $number > 0 and $debited === FALSE; $number--) {

				$part = round(DeliveryLib::getCumulatedByPositions($ePass, array_slice($positions, 0, $number)) - $paid, 2);

				if($part <= 0.0) {
					break;
				}

				$debited = \payment\WalletLib::debitSale($ePass['sale'], $part, TRUE);

			}

		Pass::model()->commit();

		return $debited;

	}

	/**
	 * Ce que la cagnotte a réglé au-delà des parts des livraisons faites : la part d'une livraison qui n'est plus faite.
	 * « Remettre à livrer » la rend tout de suite (`DeliveryLib::undo()`), et il n'en reste que sur une livraison remise à
	 * livrer avant que ce geste la rende.
	 *
	 * @param list<int> $positionsDone
	 */
	public static function getWalletOverpaid(Pass $e, array $positionsDone, float $paid): float {
		return max(0.0, round($paid - DeliveryLib::getCumulatedByPositions($e, $positionsDone), 2));
	}

	/**
	 * Rend à la cagnotte ce qu'elle a réglé au-delà des livraisons faites d'un abonnement réglé par elle
	 * (`getWalletOverpaid()`) : à « Remettre à livrer » (`DeliveryLib::undo()`), qui rend la part de la livraison, que
	 * `DeliveryLib::done()` redébite quand elle est refaite ; et à l'annulation d'une livraison (`DeliveryLib::cancel()`)
	 * ou à la résiliation (`cancel()`), qui rendent la part d'une livraison remise à livrer avant que le geste la rende.
	 * Un règlement par la cagnotte est clos, il ne se supprime pas : le recrédit est un second règlement par la cagnotte,
	 * de l'opposé de l'excédent, comme pour une vente de distribution de l'AMAP (`\amap\SaleLib::refundWallet()`). Le
	 * réglé revient aux parts des livraisons faites, un palier que la souscription accepte (`PaymentLib::getStepsByPass()`).
	 *
	 * Sous le verrou de la fiche puis de l'abonnement, pris par l'appelant dans l'ordre du débit : le réglé et les
	 * livraisons faites se relisent en lectures verrouillantes, comme dans `debitWallet()`.
	 */
	public static function refundWallet(Pass $e): void {

		$e->expects(['sale', 'price', 'deliveries', 'offer' => ['paymentMode']]);

		if($e['offer']->isWallet() === FALSE) {
			return;
		}

		$positions = Delivery::model()
			->wherePass($e)
			->whereStatus(Delivery::DONE)
			->option('for-update')
			->getColumn('position');

		$paid = \payment\Payment::model()
			->select(['id', 'amountIncludingVat'])
			->whereSale($e['sale'])
			->whereStatus(\payment\Payment::PAID)
			->option('for-update')
			->getCollection()
			->sum('amountIncludingVat');

		$overpaid = self::getWalletOverpaid($e, $positions, $paid);

		if($overpaid === 0.0) {
			return;
		}

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($e['sale'])
			->getForUpdate();

		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::WALLET),
				'amountIncludingVat' => -1 * $overpaid,
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date()
			])
		]));

	}

	/**
	 * Réserve l'e-mail de cagnotte basse (`PaymentLib::emailWalletLowByStructure()`) : la date d'envoi ne s'écrit que si
	 * elle n'a pas bougé depuis la lecture de l'abonnement, et une seconde passe qui croise la première ne le renvoie pas.
	 */
	public static function reserveWalletEmail(Pass $e): bool {

		$e->expects(['id', 'walletEmailedAt']);

		$ePass = new Pass([
			'id' => $e['id'],
			'walletEmailedAt' => \Clock::datetime(),
		]);

		return (Pass::model()
			->select(['walletEmailedAt'])
			->whereWalletEmailedAt($e['walletEmailedAt'])
			->update($ePass) === 1);

	}

	/**
	 * Le verrou d'un abonnement, pris avant celui de ses factures et de ses ventes, dans l'ordre des gestes de
	 * l'abonnement (`cancel()`, `refundOverpaid()`, `DeliveryLib`).
	 */
	public static function lock(Pass $e): void {

		Pass::model()
			->select('id')
			->whereId($e)
			->getForUpdate();

	}

	/**
	 * L'adresse où le client d'un abonnement écrit à la structure (`contactEmail`) : pour une souscription en boutique,
	 * celle où répond la confirmation de sa commande (`\shop\SaleLib::getStructureEmail()`), l'adresse de la boutique
	 * ou à défaut l'adresse légale ; sinon l'adresse légale de la structure, que toute structure déclare et où répondent
	 * les e-mails d'échéance et de cagnotte (`PaymentLib::send()`).
	 */
	public static function fillContact(Pass $e, \selling\Sale $eSale): void {

		$eSale->expects(['shop', 'structure' => ['legalEmail']]);

		$e['contactEmail'] = $eSale['shop']->notEmpty() ?
			\shop\SaleLib::getStructureEmail($eSale) :
			$eSale['structure']['legalEmail'];

	}

	/**
	 * Ce que la carte de l'abonnement lit pour s'enregistrer (`Pass::acceptCard()`) et pour se dire : `cPaymentCard`, les
	 * échéances à venir et non réglées, que l'accord liste avec leur montant ; `cardProcessing`, un débit en cours ;
	 * `cardUnlinked`, la structure sans connexion qui débite une carte ; `cardChargesPending`, le nom du prestataire
	 * qui ne l'autorise pas à encaisser, que l'échéancier dit sous un débit non abouti, ou NULL ; `cardStoppedFailed`,
	 * la carte retirée après deux refus de suite. Les échéances viennent de `PaymentLib::fill()`, posé ici sur l'abonnement.
	 */
	public static function fillCard(Pass $e): void {

		$e->expects(['structure', 'sale', 'price', 'cardExternalId', 'cardConsentAt', 'cardStoppedAt']);

		PaymentLib::fill($e);

		// Le jour du débit de chaque échéance non réglée que la carte prendra, et le prochain, comme le débit les choisit
		// (`Payment::acceptCardDebit()`) : jamais tentée, sans e-mail parti, qui se règle alors comme il le dit, à venir
		// ou due depuis l'accord, les précédentes réglées ou débitées avant elle, et sans lien de paiement actif sur la
		// vente. Une carte enregistrée après le débit du matin ne règle l'échéance du jour que le lendemain. Les autres
		// restent à régler, sans date de débit
		$e['cardNextAt'] = NULL;

		$consentDate = ($e['cardExternalId'] !== NULL and $e['cardStoppedAt'] === NULL) ? substr($e['cardConsentAt'], 0, 10) : \Clock::date();

		$e['cardLink'] = \payment\Link::model()
			->select(['url', 'validUntil'])
			->whereStructure($e['structure'])
			->whereSale($e['sale'])
			->whereStatus(\payment\Link::ACTIVE)
			->get();

		$debitable = $e['cardLink']->empty();

		foreach($e['cPayment'] as $ePayment) {

			$ePayment['cardDebitAt'] = NULL;

			if($ePayment['paid']) {
				continue;
			}

			if(
				$debitable and
				$ePayment['card'] === NULL and
				$ePayment['emailedAt'] === NULL and
				$ePayment['dueAt'] >= $consentDate
			) {
				$ePayment['cardDebitAt'] = PaymentLib::getCardDebitDate($ePayment['dueAt']);
			} else {
				// Une échéance que la carte ne prend pas retient les suivantes, que le débit ne prend qu'après elle
				$debitable = FALSE;
			}

			if(
				$e['cardNextAt'] === NULL and
				$ePayment['cardDebitAt'] !== NULL
			) {
				$e['cardNextAt'] = $ePayment['cardDebitAt'];
			}

		}

		$e['cPaymentCard'] = $e['cPayment']->find(fn(Payment $ePayment) => (
			$ePayment['paid'] === FALSE and
			$ePayment['dueAt'] >= \Clock::date()
		));

		// Le dernier débit refusé d'une échéance qui reste à régler, que la commande du client dit avec le lien de repli
		$cPaymentRefused = $e['cPayment']->find(fn(Payment $ePayment) => (
			$ePayment['paid'] === FALSE and
			$ePayment['card'] === Payment::FAILED
		));

		$e['cardRefused'] = $cPaymentRefused->empty() ? new Payment() : $cPaymentRefused->last();

		$e['cardProcessing'] = ($e['cPayment']->find(fn(Payment $ePayment) => $ePayment['card'] === Payment::PROCESSING)->notEmpty());
		$e['cardUnlinked'] = PassCardLib::isUnlinked($e['structure']);
		$e['cardChargesPending'] = PassCardLib::isChargesPending($e['structure']) ? PassCardLib::getProviderName() : NULL;

		$cPaymentTried = $e['cPayment']->find(fn(Payment $ePayment) => (
			$ePayment['card'] !== NULL and
			$e['cardStoppedAt'] !== NULL and
			$ePayment['cardAt'] <= $e['cardStoppedAt']
		));

		// Les deux dernières tentatives avant le retrait
		$refusals = [];

		foreach($cPaymentTried as $ePayment) {
			$refusals[] = PaymentLib::isCardRefused($ePayment);
		}

		$e['cardStoppedFailed'] = (array_slice($refusals, -2) === [TRUE, TRUE]);

	}

	/**
	 * Enregistre la carte que le SetupIntent `$externalId` porte, que le prestataire a déjà relue
	 * (`PassCardLib::readSetup()`). L'accord se date de cet instant, et seules les échéances de ce jour ou après se
	 * débitent (`Payment::acceptCardDebit()`).
	 *
	 * Une carte déjà enregistrée se remplace en trois temps, pour qu'aucun débit ne parte sur une carte qu'on détache :
	 * sous le verrou, l'accord rejoué puis l'ancienne carte retirée (`stopCard()`), que le débit du matin écarte alors ;
	 * hors transaction, son retrait chez le prestataire (`forgetCard()`), qui vide son identifiant ; sous le verrou,
	 * l'accord rejoué et la nouvelle carte posée. Un retrait qui échoue laisse l'ancienne carte retirée et refuse la
	 * nouvelle : la passe de nuit reprend le retrait (`forgetCards()`).
	 */
	public static function saveCard(Pass $e, string $externalId): void {

		$replaced = self::lockCard($e, function(Pass $ePass) {

			if($ePass->hasCard() === FALSE) {
				return FALSE;
			}

			self::stopCard($ePass);
			return TRUE;

		});

		if($replaced === NULL) {
			return;
		}

		if(
			$replaced and
			self::forgetCard($e) === FALSE
		) {
			Pass::fail('card.stopping');
			return;
		}

		self::lockCard($e, function(Pass $ePass) use($externalId) {

			$ePass['cardExternalId'] = $externalId;
			$ePass['cardConsentAt'] = \Clock::datetime();
			$ePass['cardStoppedAt'] = NULL;

			self::update($ePass, ['cardExternalId', 'cardConsentAt', 'cardStoppedAt']);

			\selling\HistoryLib::createByElement($ePass['sale'], 'pass-card-saved');

			return TRUE;

		});

	}

	/**
	 * L'abonnement relu sous son verrou, `Pass::acceptCard()` rejoué, puis `$write`, dans une transaction. Rend ce que
	 * rend `$write`, ou NULL quand l'accord est refusé, posé par `fail()`.
	 */
	private static function lockCard(Pass $e, \Closure $write): ?bool {

		Pass::model()->beginTransaction();

		try {

			self::lock($e);

			$ePass = self::getById($e['id'], Pass::getSelection());

			self::fillCard($ePass);

			if($ePass->acceptCard() === FALSE) {
				Pass::model()->commit();
				Pass::fail('card.refused');
				return NULL;
			}

			$result = $write($ePass);

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return $result;

	}

	/**
	 * Demande au client, par e-mail, d'enregistrer sa carte sur la page de la carte (`PassUi::urlCard()`), et
	 * l'historique de la vente le dit. Sous le verrou de l'abonnement, une demande par jour : deux clics n'envoient
	 * qu'un e-mail. Un refus ne suit aucune écriture, il valide la transaction au lieu de la défaire.
	 */
	public static function requestCard(Pass $e): void {

		$fw = new \FailWatch();

		self::lockCard($e, function(Pass $ePass) {

			if($ePass->hasCard()) {
				Pass::fail('card.refused');
				return;
			}

			$emails = $ePass['customer']->getDocumentEmails(\selling\Pdf::INVOICE);

			if($emails === []) {
				\selling\Pdf::fail('noCustomerEmail');
				return;
			}

			if(self::isCardRequestedToday($ePass)) {
				Pass::fail('cardRequested.today');
				return;
			}

			\selling\HistoryLib::createByElement(\selling\SaleLib::getById($ePass['sale']['id']), 'pass-card-requested');

			PaymentLib::send($ePass, MailUi::getCardRequestMail($ePass), $emails);

		});

		$fw->validate();

	}

	// Une demande de carte par jour (`requestCard()`), que la fiche dit à la place du bouton
	public static function isCardRequestedToday(Pass $e): bool {

		$e->expects(['sale']);

		return \selling\History::model()
			->whereSale($e['sale'])
			->whereEvent(\selling\Event::model()->select('id')->whereFqn('pass-card-requested')->get())
			->whereDate('>=', \Clock::date().' 00:00:00')
			->exists();

	}

	/**
	 * Retire la carte de l'abonnement : plus aucune échéance ne se débite, un débit en cours libère sa part au lieu de
	 * la débiter (code monétaire et financier, art. L133-7), et l'historique de la vente le dit. Sous le verrou, dans la transaction de
	 * l'appelant s'il en a une (la résiliation) : rien ne part chez le prestataire ici, c'est `forgetCard()` qui le
	 * fait, après. Rend vrai quand une carte était posée. `$ifCanceled` vrai, la carte ne se retire que d'un abonnement
	 * encore résilié, relu sous le verrou : la passe de nuit l'a lu résilié sans verrou, et une livraison remise à livrer
	 * entre-temps l'a rendu en cours (`updateStatus()`), dont la carte reste.
	 */
	public static function stopCard(Pass $e, bool $ifCanceled = FALSE): bool {

		Pass::model()->beginTransaction();

		try {

			self::lock($e);

			$ePass = Pass::model()
				->select(['id', 'structure', 'status', 'sale' => ['structure'], 'cardExternalId', 'cardStoppedAt'])
				->whereId($e)
				->get();

			if(
				$ePass->hasCard() === FALSE or
				($ifCanceled and $ePass['status'] !== Pass::CANCELED)
			) {
				Pass::model()->commit();
				return FALSE;
			}

			$ePass['cardStoppedAt'] = \Clock::datetime();

			self::update($ePass, ['cardStoppedAt']);

			\selling\HistoryLib::createByElement($ePass['sale'], 'pass-card-removed');

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * Retire chez le prestataire une carte retirée de l'abonnement (`stopCard()`), hors de toute transaction, puis en
	 * vide l'identifiant et l'accord sous le verrou. Tant qu'une échéance est en cours de débit, la carte reste : la
	 * reprise du débit en a besoin. Un retrait différé ou échoué garde l'identifiant, et la passe de nuit le reprend
	 * (`forgetCards()`). Rend vrai quand plus aucune carte n'attend son retrait.
	 */
	public static function forgetCard(Pass $e): bool {

		$ePass = Pass::model()
			->select(['id', 'structure', 'sale', 'cardExternalId', 'cardStoppedAt'])
			->whereId($e)
			->get();

		if($ePass->hasCardStopping() === FALSE) {
			return TRUE;
		}

		if(
			Payment::model()
				->wherePass($ePass)
				->whereCard(Payment::PROCESSING)
				->exists() or
			PassCardLib::getProvider() === NULL
		) {
			return FALSE;
		}

		try {
			$forgotten = PassCardLib::forget($ePass);
		}
		catch(\Throwable $exception) {
			trigger_error('Card of pass #'.$ePass['id'].' not forgotten: '.$exception->getMessage(), E_USER_WARNING);
			return FALSE;
		}

		if($forgotten === FALSE) {
			return FALSE;
		}

		Pass::model()->beginTransaction();

		try {

			self::lock($ePass);

			$ePassLocked = Pass::model()
				->select(['id', 'cardExternalId', 'cardStoppedAt'])
				->whereId($ePass)
				->get();

			// Une nouvelle carte posée entre-temps n'est pas celle qu'on vient de retirer
			if(
				$ePassLocked['cardExternalId'] === $ePass['cardExternalId'] and
				$ePassLocked['cardStoppedAt'] !== NULL
			) {

				$ePassLocked['cardExternalId'] = NULL;
				$ePassLocked['cardConsentAt'] = NULL;

				self::update($ePassLocked, ['cardExternalId', 'cardConsentAt']);

			}

		}
		catch(\Throwable $exception) {
			Pass::model()->rollBack();
			throw $exception;
		}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * La passe de nuit des cartes (`pass/cron/payment:cardCustomers`), pour les structures où le package est ouvert :
	 * la carte d'un abonnement résilié ou dont toutes les échéances sont réglées est retirée, puis chaque carte retirée
	 * l'est chez le prestataire. Un abonnement qui échoue ne prive pas les suivants de leur tour.
	 */
	public static function forgetCards(): void {

		if(PassSetting::$structures === []) {
			return;
		}

		$cPass = Pass::model()
			->select(['id', 'structure', 'sale', 'price', 'status', 'cardExternalId', 'cardStoppedAt'])
			->whereStructure('IN', PassSetting::$structures)
			->whereCardExternalId('!=', NULL)
			->getCollection();

		foreach($cPass as $ePass) {

			try {

				if($ePass->hasCard()) {

					PaymentLib::fill($ePass);

					$unpaid = $ePass['cPayment']->find(fn(Payment $ePayment) => $ePayment['paid'] === FALSE)->notEmpty();

					// Une échéance non réglée : seul le statut résilié, lu sans verrou, fait entrer l'abonnement ici
					if(
						$ePass['status'] === Pass::CANCELED or
						$unpaid === FALSE
					) {
						self::stopCard($ePass, ifCanceled: $unpaid);
					}

				}

				self::forgetCard($ePass);

			}
			catch(\Throwable $exception) {
				trigger_error('Card of pass #'.$ePass['id'].' not swept: '.$exception->getMessage(), E_USER_WARNING);
			}

		}

	}

	/**
	 * Les factures d'une souscription réglée après coup, émises quand sa vente change d'état de paiement
	 * (`SaleLib::update()`, qui ne l'appelle que pour une souscription). Tant qu'elle n'est pas soldée, chaque règlement
	 * payé reçoit sa facture d'acompte, du montant encaissé (CGI, art. 269, 2, a ; BOI-TVA-BASE-20-10, § 65) ; le
	 * règlement qui la solde reçoit la facture finale, qui reprend les acomptes (`InvoiceLib::createFinal()`). La
	 * facture d'acompte n'emprunte pas le geste manuel (`Sale::acceptGenerateDepositInvoice()`), qu'une souscription
	 * n'ouvre pas : seul ce chemin la crée. Une vente déjà facturée, ou déjà reprise en comptabilité sans facture
	 * (`accountingHash`), n'est pas touchée : elle y serait comptée deux fois.
	 *
	 * La vente se relit sous verrou : deux règlements notés ensemble, par le panneau de règlement et par le
	 * rapprochement bancaire, ne font qu'une facture chacun.
	 *
	 * La facture finale attend que les acomptes de la vente soient générés, la finale ne reprenant qu'un acompte
	 * généré (`InvoiceLib::handleDepositsBeforeCreate()`). Le règlement qui solde est validé sans elle, et la
	 * génération du dernier acompte la crée (`invoiceAfterDeposit()`) : un PDF qui échoue ne refuse jamais un
	 * règlement, noté par un geste comme par un webhook.
	 *
	 * Un règlement noté après coup à une date antérieure à la dernière facture de la structure prend la date de cette
	 * facture, que la numérotation n'admet pas plus tôt. C'est un choix : refuser ici bloquerait l'encaissement dans le
	 * panneau de règlement de la vente, alors qu'à l'ajout la date se corrige dans le même formulaire
	 * (`buildPayment()`). À l'engagement aux débits, la TVA suit la date de la facture et peut alors passer sur la
	 * période suivante celle de l'encaissement.
	 *
	 * Une facture refusée par `build()` ne défait pas le règlement qui l'appelle, l'argent étant reçu, par un lien de
	 * paiement, le lecteur SumUp, le panneau ou le rapprochement : `$refused` dit ce que devient le refus
	 * (`buildInvoiceOrRefuse()`).
	 *
	 * L'appelant qui écrit le règlement tient déjà l'abonnement (`lock()`), pris avant la vente comme dans `cancel()` :
	 * la relecture de l'abonnement ici n'en est que la reprise.
	 */
	public static function invoiceOnPayment(\selling\Sale $eSale, string $refused = 'history'): void {

		if(in_array($eSale['paymentStatus'], [\selling\Sale::PARTIAL_PAID, \selling\Sale::PAID, \selling\Sale::OVERPAID], TRUE) === FALSE) {
			return;
		}

		// Une part débitée de la cagnotte n'a ni acompte ni facture : l'écriture de la cagnotte la porte
		// (`\preaccounting\FecWalletLib`). Le mode se lit sans verrou, il ne change plus une fois l'offre souscrite.
		if(self::isWalletBySale($eSale)) {
			return;
		}

		$eSaleRead = \selling\Sale::model()
			->select(['id', 'structure', 'customer', 'invoice', 'accountingHash', 'paidAt', 'paymentStatus', 'pass'])
			->whereId($eSale)
			->getForUpdate();

		// Relu sous verrou : une lecture simple rendrait l'instantané de la transaction, d'avant une résiliation validée
		$eSaleRead['pass'] = Pass::model()
			->select(['status'])
			->whereId($eSaleRead['pass'])
			->getForUpdate();

		// Ce qu'un abonnement résilié reçoit encore est une somme à rendre, pas un acompte (`PaymentLib::getOverpaid()`)
		if(
			$eSaleRead['invoice']->notEmpty() or
			$eSaleRead['accountingHash'] !== NULL or
			$eSaleRead['pass']['status'] === Pass::CANCELED
		) {
			return;
		}

		$eStructure = \structure\StructureLib::getById($eSaleRead['structure']['id']);

		if($eSaleRead['paymentStatus'] === \selling\Sale::PARTIAL_PAID) {
			self::invoiceDeposits($eStructure, $eSaleRead, $refused);
			return;
		}

		$hasDepositWaiting = \selling\Invoice::model()
			->whereDepositSale($eSaleRead)
			->whereStatus('IN', [\selling\Invoice::DRAFT, \selling\Invoice::CONFIRMED])
			->option('for-update')
			->exists();

		if($hasDepositWaiting) {
			return;
		}

		$eInvoice = self::buildInvoiceOrRefuse($eSaleRead, $refused, self::getNewInvoice($eStructure, $eSaleRead['customer']), new \PropertyList('create', 'pass'), fn(\selling\Invoice $eInvoice, \PropertyList $l) => self::buildFinal($eInvoice, $eSaleRead, self::getInvoiceDate($eStructure, $eSaleRead['paidAt']), $l));

		if($eInvoice->notEmpty()) {
			\selling\InvoiceLib::create($eInvoice);
		}

	}

	/**
	 * La facture finale d'une souscription soldée pendant qu'un de ses acomptes attendait sa génération, appelée quand
	 * un acompte vient d'être généré (`InvoiceLib::generate()`), par le geste, par la passe des factures ou par
	 * « Valider ». Une facture d'acompte d'une vente qui n'est pas une souscription n'est pas touchée.
	 */
	public static function invoiceAfterDeposit(\selling\Sale $eSale): void {

		self::invoiceRetry($eSale, 'history', FALSE);

	}

	/**
	 * Les factures qui manquent à une souscription, reprises sous le verrou de l'abonnement puis de la vente, dans sa
	 * propre transaction : deux reprises simultanées, par la tâche horaire et par le geste de la fiche, attendent l'une
	 * l'autre, et la seconde trouve la facture de la première (`invoiceOnPayment()`). `$partial` admet une vente réglée en
	 * partie, dont les acomptes refusés sont repris ; sans lui, une vente qui n'est pas soldée n'attend aucune finale.
	 */
	private static function invoiceRetry(\selling\Sale $eSale, string $refused, bool $partial): void {

		$ePass = self::getBySale($eSale);

		if($ePass->empty()) {
			return;
		}

		\selling\Sale::model()->beginTransaction();

		try {

			// L'abonnement se verrouille avant la vente, dans l'ordre de `cancel()` et des règlements
			// (`\payment\PaymentTransactionLib::lockPassSubscription()`)
			self::lock($ePass);

			$eSaleRead = \selling\Sale::model()
				->select(['id', 'pass', 'duplicateOf', 'paymentStatus'])
				->whereId($eSale)
				->getForUpdate();

			if(
				$eSaleRead->isPassSubscription() and
				($partial or $eSaleRead['paymentStatus'] !== \selling\Sale::PARTIAL_PAID)
			) {
				self::invoiceOnPayment($eSaleRead, $refused);
			}

		}
		catch(\Throwable $exception) {

			// L'échec ne laisse aucune transaction ouverte à l'appelant, qui reçoit l'exception
			\selling\Sale::model()->rollBack();
			throw $exception;

		}

		\selling\Sale::model()->commit();

	}

	/**
	 * Les factures qu'une souscription n'a pas reçues, reprises par une tâche horaire (`pass/cron/invoice`), là où la
	 * passe des factures tourne toutes les deux secondes : une facture qui échoue toujours n'y laisse qu'un warning par
	 * heure. Deux cas, chacun retenté pendant 24 heures, puis le producteur l'émet depuis la fiche (`invoiceByHand()`) :
	 * - la finale d'une vente soldée, créée à la génération du dernier acompte, qui a échoué (`invoiceAfterDeposit()`) ;
	 *   la vente est retenue sur la génération de l'acompte (`generationAt`), et seulement soldée : un acompte réglé
	 *   normalement ne fait pas repasser une vente réglée en partie ;
	 * - la facture refusée à un règlement, finale ou acompte, que l'historique de la vente note
	 *   (`pass-invoice-missing`, `sellingHistory.date`) ; la reprise ne le note pas de nouveau, sans quoi un refus qui
	 *   dure serait retenté sans fin.
	 */
	public static function invoiceMissing(): void {

		$since = date('Y-m-d H:i:s', \Clock::shift('-1 day'));

		$cSale = \selling\Sale::model()
			->select(['id', 'paymentStatus'])
			->whereStructure('IN', PassSetting::$structures)
			->wherePass('!=', NULL)
			->wherePaymentStatus('IN', [\selling\Sale::PARTIAL_PAID, \selling\Sale::PAID, \selling\Sale::OVERPAID])
			->whereInvoice(NULL)
			->whereAccountingHash(NULL)
			->getCollection(index: 'id');

		if($cSale->empty()) {
			return;
		}

		$cSaleSettled = $cSale->find(fn(\selling\Sale $eSale) => $eSale['paymentStatus'] !== \selling\Sale::PARTIAL_PAID);

		$saleIds = array_unique(array_merge(
			$cSaleSettled->empty() ? [] : \selling\Invoice::model()
				->whereDepositSale('IN', $cSaleSettled)
				->whereStatus(\selling\Invoice::GENERATED)
				->whereGenerationAt('>=', $since)
				->getColumn('depositSale')
				->getIds(),
			\selling\History::model()
				->whereSale('IN', $cSale)
				->whereEvent(\selling\Event::model()->select('id')->whereFqn('pass-invoice-missing')->get())
				->whereDate('>=', $since)
				->getColumn('sale')
				->getIds()
		));

		// Une facture qui échoue ne prive pas les suivantes de leur tour
		foreach($saleIds as $saleId) {

			try {
				self::invoiceRetry($cSale[$saleId], 'log', TRUE);
			}
			catch(\Throwable $exception) {
				trigger_error('Invoice of sale #'.$saleId.' not created: '.$exception->getMessage(), E_USER_WARNING);
			}

		}

	}

	/**
	 * La facture qui manque à une souscription non résiliée, sans facture ni reprise en comptabilité : la finale d'une
	 * vente soldée dont aucun acompte n'attend sa génération, ou l'acompte d'un règlement payé qu'aucune facture ne
	 * porte encore (`invoiceDeposits()`). Lue par la fiche et par `Pass::acceptInvoice()`. Quand elle manque,
	 * `invoiceRefusal` porte la cause du dernier refus écrite à l'historique, `NULL` sans cause.
	 */
	public static function fillInvoiceMissing(Pass $e): void {

		$e->expects(['status', 'offer' => ['paymentMode'], 'sale' => ['invoice', 'paymentStatus']]);

		$eSale = $e['sale'];

		if(
			$e['offer']->isWallet() or
			$e['status'] === Pass::CANCELED or
			$eSale->empty() or
			in_array($eSale['paymentStatus'], [\selling\Sale::PARTIAL_PAID, \selling\Sale::PAID, \selling\Sale::OVERPAID], TRUE) === FALSE or
			$eSale['invoice']->notEmpty() or
			\selling\Sale::model()
				->whereId($eSale)
				->whereAccountingHash(NULL)
				->exists() === FALSE
		) {
			$e['invoiceMissing'] = FALSE;
			return;
		}

		if($eSale['paymentStatus'] === \selling\Sale::PARTIAL_PAID) {

			// Le filtre de `invoiceDeposits()` et de `\payment\Payment::acceptDeposit()`
			$e['invoiceMissing'] = \payment\Payment::model()
				->whereSale($eSale)
				->whereSource(\payment\Payment::SALE)
				->whereStatus(\payment\Payment::PAID)
				->whereAmountIncludingVat('>', 0.0)
				->whereAccountingHash(NULL)
				->exists();

		} else {

			$e['invoiceMissing'] = (
				\selling\Invoice::model()
					->whereDepositSale($eSale)
					->whereStatus('IN', [\selling\Invoice::DRAFT, \selling\Invoice::CONFIRMED])
					->exists() === FALSE
			);

		}

		// La cause du dernier refus, que `buildInvoiceOrRefuse()` a écrite à l'historique de la vente
		if($e['invoiceMissing']) {

			$e['invoiceRefusal'] = \selling\History::model()
				->select('comment')
				->join(\selling\Event::model(), 'm1.event = m2.id')
				->where('m1.sale', $eSale)
				->where('m2.fqn', 'pass-invoice-missing')
				->sort(new \Sql('m1.id DESC'))
				->get()['comment'] ?? NULL;

		}

	}

	/**
	 * La facture émise par le producteur depuis la fiche, quand la tâche horaire a cessé de la retenter
	 * (`invoiceMissing()`). Le refus de `build()` remonte au geste, pour que le producteur lise sa cause.
	 */
	public static function invoiceByHand(Pass $e): void {

		$e->expects(['status', 'sale', 'offer' => ['paymentMode']]);

		self::invoiceRetry($e['sale'], 'fail', TRUE);

		$ePassRead = new Pass([
			'status' => $e['status'],
			'offer' => $e['offer'],
			'sale' => \selling\Sale::model()
				->select(['invoice', 'paymentStatus'])
				->whereId($e['sale'])
				->get(),
		]);

		self::fillInvoiceMissing($ePassRead);

		if($ePassRead['invoiceMissing']) {
			Pass::fail('invoice.missing');
		}

	}

	/**
	 * Une facture d'acompte par règlement payé que la souscription n'a pas encore facturé, celui-ci gardant sa vente
	 * (`\payment\PaymentTransactionLib::associateDepositInvoice()`). Elle est générée dès que la transaction du geste
	 * est validée, comme une facture d'acompte de vente générée par `InvoiceLib::create()` après son propre commit
	 * (`selling/lib/Invoice.l.php:742-750`) : le PDF ne se rend pas sous les verrous du geste, et son échec ne défait pas
	 * le règlement. Pas plus tard, par la passe des factures : le règlement qui solde peut suivre de peu, et la facture
	 * finale attend alors la génération (`invoiceOnPayment()`).
	 */
	private static function invoiceDeposits(\structure\Structure $eStructure, \selling\Sale $eSale, string $refused): void {

		$cPayment = \payment\Payment::model()
			->select(['id', 'source', 'status', 'amountIncludingVat', 'paidAt', 'accountingHash'])
			->whereSale($eSale)
			->whereSource(\payment\Payment::SALE)
			->whereStatus(\payment\Payment::PAID)
			->sort(['paidAt' => SORT_ASC, 'id' => SORT_ASC])
			->option('for-update')
			->getCollection();

		if($cPayment->empty()) {
			return;
		}

		$eSaleDeposit = \selling\SaleLib::getById($eSale['id']);
		$eCustomer = \selling\CustomerLib::getById($eSale['customer']['id']);

		foreach($cPayment as $ePayment) {

			// Un règlement déjà repris en comptabilité y est compté : une facture d'acompte le compterait deux fois
			if(
				$ePayment->acceptDeposit() === FALSE or
				$ePayment['accountingHash'] !== NULL
			) {
				continue;
			}

			$eInvoice = \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::DEPOSIT)->merge([
				'customer' => $eCustomer,
				'generation' => \selling\Invoice::WAITING,
				'depositSale' => $eSaleDeposit,
				'depositPayment' => $ePayment,
			]);

			$properties = array_values(array_diff(\selling\InvoiceLib::getPropertiesCreate()($eInvoice), ['header', 'footer']));

			// Un acompte refusé laisse son règlement en source vente, que la reprise retrouve
			$eInvoice = self::buildInvoiceOrRefuse($eSale, $refused, $eInvoice, new \PropertyList(), function(\selling\Invoice $eInvoice, \PropertyList $l) use($properties, $eStructure, $ePayment): void {

				$eInvoice->build($properties, [
					'date' => self::getInvoiceDate($eStructure, $ePayment['paidAt']),
					'status' => \selling\Invoice::CONFIRMED,
				], $l);

			});

			if($eInvoice->empty()) {
				continue;
			}

			\selling\InvoiceLib::create($eInvoice);

			// Rien n'en sort en exception : le règlement est déjà validé, et une exception ferait échouer le geste
			// (`Module::afterCommit()`), puis rejouer un webhook de lien déjà encaissé
			\selling\Invoice::model()->afterCommit('pass-deposit-'.$eInvoice['id'], function() use($eInvoice) {

				try {

					$eInvoice['customer'] = \selling\CustomerLib::getById($eInvoice['customer']['id']);
					$eInvoice['structure'] = \structure\StructureLib::getById($eInvoice['structure']['id']);

					\selling\InvoiceLib::generate($eInvoice);

				}
				catch(\Throwable $exception) {
					trigger_error('Deposit invoice #'.$eInvoice['id'].' not generated: '.$exception->getMessage(), E_USER_WARNING);
				}

			});

		}

	}

	private static function getInvoiceDate(\structure\Structure $eStructure, string $paidAt): string {

		$lastDate = \selling\InvoiceLib::getLastDate($eStructure);

		return ($lastDate !== NULL and $paidAt < $lastDate) ? $lastDate : $paidAt;

	}

	/**
	 * La facture de la souscription, validée à la date du règlement comme la cotisation d'une AMAP réglée au bureau :
	 * les conditions de paiement, l'en-tête et le pied restent ceux de la configuration de la structure.
	 */
	private static function buildInvoice(\structure\Structure $eStructure, \selling\Customer $eCustomer, \selling\Sale $eSale, string $date): \selling\Invoice {

		$eInvoice = self::getNewInvoice($eStructure, $eCustomer);

		self::buildFinal($eInvoice, $eSale, $date, new \PropertyList('create', 'pass'));

		return $eInvoice;

	}

	private static function getNewInvoice(\structure\Structure $eStructure, \selling\Customer $eCustomer): \selling\Invoice {

		return \selling\InvoiceLib::getNew($eStructure, \selling\Invoice::FINAL)->merge([
			'customer' => \selling\CustomerLib::getById($eCustomer['id']),
		]);

	}

	private static function buildFinal(\selling\Invoice $eInvoice, \selling\Sale $eSale, string $date, \PropertyList $l): void {

		$properties = array_values(array_diff(\selling\InvoiceLib::getPropertiesCreate()($eInvoice), ['paymentCondition', 'header', 'footer']));

		$eInvoice->build($properties, [
			'sales' => [$eSale['id']],
			'date' => $date,
			'dueDate' => $date,
			'status' => \selling\Invoice::CONFIRMED,
		], $l);

		$eInvoice['generation'] = \selling\Invoice::WAITING;

	}

	/**
	 * La facture `$eInvoice` que `$build` construit dans `$l`, ou une facture vide quand `build()` la refuse. `$refused` dit
	 * ce que devient le refus :
	 * - `fail` le lève au geste, pour que le producteur lise la cause (`invoiceByHand()`), et `invoiceRetry()`, qui a
	 *   ouvert la transaction, la défait ;
	 * - `history` garde le règlement qui appelle, l'argent étant reçu, et pose « Facture d'abonnement non émise » à
	 *   l'historique de la vente, avec le message du refus, d'où la tâche horaire compte ses 24 heures (`invoiceMissing()`) ;
	 * - `log`, celui de la tâche horaire, garde le règlement sans reposer l'historique.
	 * Le refus est journalisé par un warning dans les deux derniers cas. Il sort de `build()` en exception (`failThrows()`)
	 * et non par un `FailWatch` : `Fail::log()` compte un refus pour tous les `FailWatch` vivants, et celui du geste qui
	 * règle (panneau, rapprochement) échouerait sur la facture alors que le règlement est gardé. La levée prend aussi le
	 * refus que `build()` ne note pas dans `$l`, celui de l'annuaire de la facturation électronique injoignable
	 * (`selling\Invoice::properties()`, `PlatformUnreachableException`), qu'une coupure par `Fail::disable()` taisait en
	 * laissant écrire la facture. `Fail::log()` lit la coupure avant la levée : sous un `Fail::disable()` ouvert par un
	 * appelant (aucun aujourd'hui), la levée se tait, `$l` relue en second rattrape les refus de propriété, pas celui de
	 * l'annuaire, et la facture s'écrit.
	 */
	private static function buildInvoiceOrRefuse(\selling\Sale $eSale, string $refused, \selling\Invoice $eInvoice, \PropertyList $l, \Closure $build): \selling\Invoice {

		if($refused === 'fail') {

			$fw = new \FailWatch();

			$build($eInvoice, $l);

			$fw->validate();

			return $eInvoice;

		}

		$failName = NULL;

		try {
			self::failThrows(fn() => $build($eInvoice, $l));
		}
		catch(\Exception $exception) {

			// `Fail::bazooka()` lève une `\Exception` nue dont le message est le nom du refus, toute autre remonte
			if(
				$exception::class !== \Exception::class or
				preg_match('/^([a-z][a-zA-Z0-9]*\\\\)?[A-Z][a-zA-Z0-9]*::[a-zA-Z0-9.]+$/', $exception->getMessage()) === 0
			) {
				throw $exception;
			}

			$failName = $exception->getMessage();

		}

		if($failName === NULL and $l->getInvalid() === []) {
			return $eInvoice;
		}

		trigger_error('Invoice of pass sale #'.$eSale['id'].' refused: '.($failName ?? implode(', ', $l->getInvalidMessages())), E_USER_WARNING);

		if($refused === 'history') {
			\selling\HistoryLib::createByElement($eSale, 'pass-invoice-missing', $failName === NULL ? NULL : self::getRefusalMessage($eInvoice, $failName));
		}

		return new \selling\Invoice();

	}

	/**
	 * Le message du refus, celui que le geste afficherait, pour l'historique de la vente. Un refus de propriété arrive à
	 * `Fail::log()` avec la facture en premier argument (`\Element::build()`), que `date.past` lit pour dire la date de la
	 * dernière facture ; la levée ne garde que le nom du refus, la facture est donc redonnée ici. Sans namespace, le nom
	 * est celui d'un refus du module de la facture. Le texte est gardé sans balise, l'historique l'échappant à l'affichage.
	 */
	private static function getRefusalMessage(\selling\Invoice $eInvoice, string $failName): ?string {

		if(str_contains($failName, '\\')) {
			[$package, $failName] = explode('\\', $failName, 2);
		} else {
			$package = strstr($eInvoice->getModule(), '\\', TRUE);
		}

		// Sans entrée dans l'alerte, `getMessage()` rend NULL, et l'entrée reste sans commentaire
		return html_entity_decode(strip_tags(new \FailWatch()->getMessage($package, $failName, [$eInvoice]) ?? '')) ?: NULL;

	}

	/**
	 * Exécute `$callback` en levant au premier refus, sans l'écrire dans la pile des fails (`Fail::bazooka()`). Seule la
	 * sortie de la première coupure rend la main à `Fail::dove()`, d'où le compteur, qu'une coupure imbriquée ne rouvre
	 * pas trop tôt. Forme de `\pdp\SuperpdpLib::withoutFail()`.
	 */
	private static function failThrows(\Closure $callback): mixed {

		if(self::$failDepth++ === 0) {
			\Fail::bazooka();
		}

		try {
			return $callback();
		} finally {

			if(--self::$failDepth === 0) {
				\Fail::dove();
			}

		}

	}

	/**
	 * Ce que le panneau « Résilier » propose et annonce, sur un abonnement dont les échéances sont lues
	 * (`PaymentLib::fill()`). `planned`, les livraisons à faire ; `done`, les faites ; `refunded`, ce que rendraient les
	 * avoirs d'acompte d'un arrêt sans livraison prise. `cCancelEnd`, les « Dernière livraison prise » proposées
	 * (`getCancelEnds()`), chacune avec `effects`, ce que la résiliation ferait (`getCancelEffects()`) ; `cancelEnd`,
	 * la première, choisie d'avance.
	 */
	public static function fillCancel(Pass $e): void {

		$e->expects(['price', 'sale', 'cPayment', 'offer' => ['paymentMode']]);

		$eSale = \selling\Sale::model()
			->select(['id', 'structure', 'invoice', 'priceIncludingVat'])
			->whereId($e['sale'])
			->get();

		// Les livraisons comptées comme `cancel()` les compte, sans les annulées : le panneau nomme chaque livraison par le
		// rang que le client lit sur sa commande
		$cDelivery = DeliveryLib::getByPass($e);

		$cDeliveryPlanned = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED);

		$e['planned'] = $cDeliveryPlanned->count();
		$cDeliveryDone = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE);

		$e['done'] = $cDeliveryDone->count();
		$e['positionsDone'] = $cDeliveryDone->getColumn('position');
		$cInvoiceRefunded = ($e['done'] === 0 and $e['offer']->isWallet() === FALSE) ? self::getDepositsRefunded($eSale) : new \Collection();
		$e['refunded'] = $cInvoiceRefunded->sum('priceIncludingVat');
		$e['refundedDeposits'] = $cInvoiceRefunded->count();
		$e['cCancelEnd'] = self::getCancelEnds($cDelivery);
		$e['cancelEnd'] = $e['cCancelEnd']->empty() ? 0 : $e['cCancelEnd']->first()['id'];

		if($cDeliveryPlanned->empty()) {
			return;
		}

		$due = ($eSale['invoice']->empty()) ? $eSale['priceIncludingVat'] : PaymentLib::getDue($e, $eSale);
		$paid = PaymentLib::getPaid($eSale);

		// L'écart qu'un avoir ancien a laissé, que l'avoir de chaque résiliation proposée retient (`getRefundRates()`)
		$e['refundGap'] = self::getRefundGap($e);

		foreach($e['cCancelEnd'] as $eDeliveryEnd) {

			$cDeliveryCanceled = $cDeliveryPlanned->find(fn(Delivery $eDelivery) => $eDelivery['rank'] > $eDeliveryEnd['rank']);

			$eDeliveryEnd['effects'] = self::getCancelEffects($e, $eSale, $cDeliveryCanceled, $cDeliveryPlanned->count() - $cDeliveryCanceled->count(), $due, $paid);

		}

	}

	/**
	 * Les « Dernière livraison prise » d'une résiliation, sur les livraisons d'un abonné dans l'ordre de leurs rangs
	 * (`DeliveryLib::getByPass()`), indexées par leur identifiant : la dernière faite, ou une livraison vide de rang 0
	 * quand aucune ne l'est, puis chaque livraison à faire sauf la dernière, que choisir reviendrait à ne rien résilier.
	 * Une livraison faite ne se retire pas par la résiliation : « Remettre à livrer » d'abord.
	 */
	private static function getCancelEnds(\Collection $cDelivery): \Collection {

		$cDeliveryDone = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);
		$cDeliveryPlanned = $cDelivery->find(fn(Delivery $e) => $e['status'] === Delivery::PLANNED);

		$cDeliveryEnd = new \Collection();

		if($cDeliveryPlanned->empty()) {
			return $cDeliveryEnd;
		}

		$eDeliveryDone = $cDeliveryDone->empty() ? new Delivery(['id' => 0, 'rank' => 0]) : $cDeliveryDone->last();
		$cDeliveryEnd[$eDeliveryDone['id']] = $eDeliveryDone;

		$eDeliveryLast = $cDeliveryPlanned->last();

		foreach($cDeliveryPlanned as $eDelivery) {
			if($eDelivery->is($eDeliveryLast) === FALSE) {
				$cDeliveryEnd[$eDelivery['id']] = $eDelivery;
			}
		}

		return $cDeliveryEnd;

	}

	/**
	 * Ce que ferait la résiliation qui annule `$cDeliveryCanceled` et en laisse `$kept`
	 * à faire, comme `cancel()` :
	 * `credit`, l'avoir de leur prix, ou rien quand aucune livraison n'est prise et que la souscription n'a pas sa
	 * finale, ses acomptes étant alors rendus ; `cPaymentRemoved` et `paymentsRemoved`, les échéances pas encore payées
	 * que `PaymentLib::truncate()` retirerait ou réduirait (`paymentsReduced`), et de combien, une échéance payée
	 * restant en place (`PaymentLib::getTruncationTarget()`) ; `overpaid`, ce que le
	 * client a réglé au-delà de ce qu'il devra, à lui rendre (`PaymentLib::getOverpaid()`).
	 */
	private static function getCancelEffects(Pass $e, \selling\Sale $eSale, \Collection $cDeliveryCanceled, int $kept, float $due, float $paid): array {

		$taken = ($e['done'] > 0 or $kept > 0 or $eSale['invoice']->notEmpty());

		// Réglée par la cagnotte : ni avoir, ni échéance retirée, ni trop-perçu (`cancel()`). Les parts des livraisons faites
		// que la cagnotte n'a pas encore couvertes restent dues, et le prochain crédit les débite (`PaymentObserverLib::walletCreated()`) ;
		// `walletRefunded`, ce que la cagnotte a réglé au-delà des livraisons faites, lui revient (`refundWallet()`)
		if($e['offer']->isWallet()) {

			return [
				'taken' => $taken,
				'kept' => $kept,
				'cDeliveryCanceled' => $cDeliveryCanceled,
				'credit' => 0.0,
				'cPaymentRemoved' => new \Collection(),
				'paymentsRemoved' => 0.0,
				'paymentsReduced' => FALSE,
				'overpaid' => 0.0,
				'walletDue' => max(0.0, round(DeliveryLib::getCumulatedByPositions($e, $e['positionsDone']) - $paid, 2)),
				'walletRefunded' => self::getWalletOverpaid($e, $e['positionsDone'], $paid),
			];

		}

		$credit = 0.0;

		if($taken) {

			$credit = round(array_sum(self::getRefundRates($e, $cDeliveryCanceled, $e['refundGap'])), 2);

			$dueAfter = round($due - $credit, 2);

		} else {
			$dueAfter = 0.0;
		}

		// La même passe que `PaymentLib::truncate()`, sans écrire. Sans livraison prise, les avoirs d'acompte rendent
		// leur montant sur la souscription avant la troncature, et le reçu qu'elle garde en est baissé
		if($e['cPayment']->empty()) {
			$received = NULL;
		} else {
			$received = $taken ? $e['paymentPaid'] : max(0.0, round($e['paymentPaid'] - $e['refunded'], 2));
		}

		$truncation = PaymentLib::getTruncation($e['cPayment'], PaymentLib::getTruncationTarget($e['price'], $dueAfter, $received));

		return [
			'taken' => $taken,
			'kept' => $kept,
			'cDeliveryCanceled' => $cDeliveryCanceled,
			'credit' => $credit,
			'cPaymentRemoved' => $truncation['cPaymentUnpaid'],
			'paymentsRemoved' => $truncation['unpaid'],
			'paymentsReduced' => $truncation['reduced'],
			'overpaid' => $taken ? max(0.0, round($paid - $dueAfter, 2)) : 0.0,
		];

	}

	/**
	 * Les factures d'acompte que rendent les avoirs d'une résiliation sans livraison prise, quand la souscription n'a
	 * pas sa finale. Sinon la finale reprend les acomptes, et l'avoir des livraisons annulées la
	 * corrige (`refund()`).
	 */
	private static function getDepositsRefunded(\selling\Sale $eSale): \Collection {

		if($eSale['invoice']->notEmpty()) {
			return new \Collection();
		}

		return self::getDepositsToCredit($eSale);

	}

	// Les factures d'acompte de la souscription qu'aucun avoir d'acompte ne corrige encore, entières pour en écrire l'avoir
	private static function getDepositsToCredit(\selling\Sale $eSale, ?array $properties = NULL): \Collection {

		return \selling\Invoice::model()
			->select($properties ?? \selling\Invoice::getSelection())
			->whereDepositSale($eSale)
			->whereCreditNoteOf(NULL)
			->whereStatus(\selling\Invoice::GENERATED)
			->where('NOT '.new \selling\InvoiceModel()
				->where('s1.creditNoteOf', new \Sql('m1.id'))
				->where('s1.status', '!=', \selling\Invoice::CANCELED)
				->existsSql())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	// Une facture d'acompte de la souscription attend encore sa génération : la finale ou un avoir la compteraient avant elle
	private static function hasDepositWaiting(\selling\Sale $eSale): bool {

		return \selling\Invoice::model()
			->whereDepositSale($eSale)
			->whereStatus('IN', [\selling\Invoice::DRAFT, \selling\Invoice::CONFIRMED])
			->exists();

	}

	/**
	 * « Annuler un règlement » : les factures d'acompte dont le règlement, noté à la main, peut encore être annulé
	 * (chèque revenu impayé, saisie fausse), dans `cInvoiceDepositCancel`, indexées par ce règlement (`depositPayment`),
	 * chacune avec `cPaymentDue`, les échéances qui redeviendraient à régler. L'abonnement a ses échéances lues
	 * (`PaymentLib::fill()`).
	 */
	public static function fillDepositsToCancel(Pass $e): void {

		$e->expects(['status', 'canceledAt', 'sale', 'cPayment']);

		$eSale = \selling\Sale::model()
			->select(['id', 'structure', 'pass', 'duplicateOf', 'invoice', 'priceIncludingVat'])
			->whereId($e['sale'])
			->get();

		// La fiche n'en montre que le numéro, le montant et le règlement
		$cInvoice = self::getDepositsToCancel($e, $eSale, ['id', 'number', 'priceIncludingVat', 'depositPayment']);

		foreach($cInvoice as $eInvoice) {

			$eInvoice['cPaymentDue'] = new \Collection();

			// `PaymentLib::fill()` ne pose le reçu qu'avec des échéances : sans elles, aucune ne redevient à régler
			if($e['cPayment']->empty()) {
				continue;
			}

			// Le reçu sans cet acompte, sur les échéances dans leur ordre, comme `PaymentLib::fill()` les dit réglées
			$received = round($e['paymentPaid'] - $eInvoice['priceIncludingVat'], 2);
			$due = 0.0;

			foreach($e['cPayment'] as $ePayment) {

				$due = round($due + $ePayment['amount'], 2);

				if(
					$ePayment['paid'] and
					$received < $due
				) {
					$eInvoice['cPaymentDue'][] = $ePayment;
				}

			}

		}

		$e['cInvoiceDepositCancel'] = $cInvoice;

	}

	/**
	 * Les factures d'acompte de la souscription qu'aucun avoir ne corrige encore, indexées par leur règlement, avec
	 * celui-ci. Aucune sur un abonnement résilié, dont la résiliation a rendu ou gardé les acomptes, sur une
	 * souscription qui a sa finale, que l'avoir seul d'un acompte laisserait fausse (CGI, art. 283, 4), ou dont un
	 * acompte attend sa génération (`hasDepositWaiting()`). Écartés : un règlement que le prestataire atteste
	 * (`isExternallyLinked()`), qui se rembourse chez lui, et un acompte dont le retrait laisserait un réglé que la
	 * souscription refuse (`\payment\PaymentTransactionLib::acceptAmountAdded()`, la garde même d'`addCollection()`).
	 * Les factures portent `$properties`, entières par défaut.
	 */
	private static function getDepositsToCancel(Pass $ePass, \selling\Sale $eSale, ?array $properties = NULL): \Collection {

		if(
			$ePass['status'] === Pass::CANCELED or
			$ePass['canceledAt'] !== NULL or
			$eSale['invoice']->notEmpty() or
			self::hasDepositWaiting($eSale)
		) {
			return new \Collection();
		}

		$cInvoiceDeposit = self::getDepositsToCredit($eSale, $properties);

		if($cInvoiceDeposit->empty()) {
			return new \Collection();
		}

		$cPayment = \payment\Payment::model()
			->select(['id', 'method' => ['fqn', 'name'], 'amountIncludingVat', 'paidAt', 'externalId', 'status'])
			->whereId('IN', $cInvoiceDeposit->getColumnCollection('depositPayment'))
			->getCollection(index: 'id');

		// La garde d'`addCollection()` (`\payment\PaymentTransactionLib::acceptAmountAdded()`) sur le réglé de la vente
		// moins chaque acompte, lue une fois pour tous
		$paid = (float)\payment\Payment::model()
			->whereStructure($eSale['structure'])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getValue(new \Sql('SUM(amountIncludingVat)', 'float'));

		$accept = PaymentLib::getPaidAmountAccepted($eSale);

		$cInvoice = new \Collection();

		foreach($cInvoiceDeposit as $eInvoiceDeposit) {

			$ePayment = $cPayment[$eInvoiceDeposit['depositPayment']['id']] ?? new \payment\Payment();

			if(
				$ePayment->empty() or
				$ePayment['status'] !== \payment\Payment::PAID or
				$ePayment['method']->empty() or
				$ePayment->isExternallyLinked() or
				$accept(round($paid - $eInvoiceDeposit['priceIncludingVat'], 2)) === FALSE
			) {
				continue;
			}

			$eInvoiceDeposit['depositPayment'] = $ePayment;

			$cInvoice[$ePayment['id']] = $eInvoiceDeposit;

		}

		return $cInvoice;

	}

	/**
	 * « Annuler un règlement » noté sur la souscription, `$ePayment`, l'un de ceux de `fillDepositsToCancel()` : l'avoir
	 * de sa facture d'acompte, daté du jour, porte un règlement négatif du même montant au mode du règlement annulé,
	 * noté le même jour, et `$comment` en commentaire. Aucun argent n'est rendu au client, l'avoir annule la facture
	 * d'acompte (CGI, art. 283, 3 ; TVA retirée sur la période du geste). Les échéances ne
	 * changent pas : celle que le règlement couvrait redevient à régler (`PaymentLib::fill()`).
	 *
	 * Verrous dans l'ordre de `cancel()` : l'abonnement, puis la vente, sous lesquels la liste se relit. Rend FALSE, le
	 * refus levé, quand le règlement n'est plus de ceux qui s'annulent : déjà annulé, abonnement résilié entretemps.
	 */
	public static function cancelPayment(Pass $e, \payment\Payment $ePayment, ?string $comment): bool {

		$date = \Clock::date();

		Pass::model()->beginTransaction();

			$ePass = Pass::model()
				->select(Pass::getSelection())
				->whereId($e)
				->getForUpdate();

			$eSale = \selling\Sale::model()
				->select(['id', 'structure', 'pass', 'duplicateOf', 'invoice', 'priceIncludingVat'])
				->whereId($ePass['sale'])
				->getForUpdate();

			$cInvoice = self::getDepositsToCancel($ePass, $eSale);

			if($cInvoice->offsetExists($ePayment['id']) === FALSE) {
				Pass::model()->commit();
				Pass::fail('cancelPayment');
				return FALSE;
			}

			$eInvoiceDeposit = $cInvoice[$ePayment['id']];

			\selling\InvoiceLib::createDepositCreditNote($eInvoiceDeposit, new \payment\Payment([
				'structure' => $ePass['structure'],
				'method' => $eInvoiceDeposit['depositPayment']['method'],
				'paidAt' => $date,
			]), $date, $comment);

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * « Résilier » après la livraison `cancelEnd`, la « Dernière livraison prise » (`getCancelEnds()`) : la dernière
	 * faite, ou une livraison à faire, qui reste alors à livrer avec celles d'avant elle. Les livraisons à faire d'après
	 * sont annulées, et le client remboursé de ce qu'il ne recevra pas, selon ce que la souscription a déjà facturé :
	 * - une livraison prise, faite ou laissée à faire, ou la facture finale émise : la finale, émise du jour si elle
	 *   manque, puis l'avoir des livraisons annulées (`refund()`), daté du même jour. Ce que le client a réglé
	 *   au-delà devient un trop-perçu (`PaymentLib::getOverpaid()`) ;
	 * - aucune livraison prise, des acomptes encaissés : l'avoir de chaque facture d'acompte et son remboursement, noté
	 *   le même jour, avec le mode de `$ePaymentRefund` : la TVA de l'acompte reste due jusqu'au remboursement
	 *   (CGI, art. 272, 1 ; BOI-TVA-DED-40-10-20, § 30). La vente de la souscription est annulée ;
	 * - rien de pris ni de facturé : la vente est annulée.
	 * L'abonnement est résilié tout de suite, ou à sa dernière livraison prise (`updateStatus()`) quand il en reste à
	 * faire. Les échéances sont ramenées à ce qui reste dû, et le lien de paiement de la souscription retiré.
	 *
	 * Verrous dans l'ordre de `DeliveryLib` : la fiche en cagnotte, l'abonnement, puis la vente. Rend FALSE, le refus
	 * levé, quand l'abonnement n'a plus rien à résilier, que la dernière livraison prise n'est pas l'une de celles
	 * proposées, que le mode du remboursement manque, ou qu'un acompte attend encore sa génération : la finale ou
	 * l'avoir le compteraient avant lui (`\selling\InvoiceLib::handleDepositsBeforeCreate()`).
	 */
	public static function cancel(Pass $e, \payment\Payment $ePaymentRefund = new \payment\Payment()): bool {

		$e->expects(['canceledReason', 'cancelEnd']);

		$date = \Clock::date();

		// Le mode se lit sans verrou, il ne change plus une fois l'offre souscrite
		$ePassWallet = Pass::model()
			->select(['customer', 'offer' => ['paymentMode']])
			->whereId($e)
			->get();

		Pass::model()->beginTransaction();

			// Réglé par la cagnotte, la fiche avant l'abonnement, l'ordre du débit (`debitWallet()`) : le recrédit de ce
			// qu'elle a réglé au-delà des livraisons faites l'écrit (`refundWallet()`)
			if($ePassWallet['offer']->isWallet()) {

				\selling\Customer::model()
					->select('id')
					->whereId($ePassWallet['customer'])
					->getForUpdate();

			}

			$ePass = Pass::model()
				->select(Pass::getSelection())
				->whereId($e)
				->getForUpdate();

			$eSale = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereId($ePass['sale'])
				->getForUpdate();

			$cDelivery = DeliveryLib::getByPass($ePass);

			$cDeliveryPlanned = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED);
			$cDeliveryDone = $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::DONE);

			$ePass['planned'] = $cDeliveryPlanned->count();

			if($ePass->acceptCancel() === FALSE) {
				Pass::model()->commit();
				Pass::fail('cancel');
				return FALSE;
			}

			$cDeliveryEnd = self::getCancelEnds($cDelivery);

			if($cDeliveryEnd->offsetExists($e['cancelEnd']) === FALSE) {
				Pass::model()->commit();
				Pass::fail('cancelEnd.check');
				return FALSE;
			}

			$endRank = $cDeliveryEnd[$e['cancelEnd']]['rank'];

			if(self::hasDepositWaiting($eSale)) {
				Pass::model()->commit();
				Pass::fail('cancel.depositWaiting');
				return FALSE;
			}

			$cDeliveryCanceled = $cDeliveryPlanned->find(fn(Delivery $eDelivery) => $eDelivery['rank'] > $endRank);
			$kept = $cDeliveryPlanned->count() - $cDeliveryCanceled->count();

			$taken = (
				$eSale['invoice']->notEmpty() or
				$cDeliveryDone->notEmpty() or
				$kept > 0
			);

			// Réglée par la cagnotte, la souscription n'a ni facture ni acompte : chaque livraison faite a débité sa part,
			// acquise, et les livraisons annulées n'ont rien coûté, donc rien à facturer. Ce que la cagnotte a réglé
			// au-delà des livraisons faites lui revient (`refundWallet()`)
			$isWallet = $ePass['offer']->isWallet();

			$refunded = ($taken or $isWallet) ? 0.0 : self::getDepositsRefunded($eSale)->sum('priceIncludingVat');

			if(
				$refunded > 0.0 and
				$ePaymentRefund->empty()
			) {
				Pass::model()->commit();
				Pass::fail('cancel.refund');
				return FALSE;
			}

			// Résilié d'abord, quand rien ne reste à livrer : les règlements écrits ensuite se jugent sur ce qui reste dû
			// (`PaymentLib::acceptPaidAmount()`), et aucun ne reçoit plus de facture d'acompte (`invoiceOnPayment()`).
			// Avec des livraisons laissées à faire, l'abonnement court jusqu'à la dernière, sa finale émise.
			$ePass->merge([
				'status' => ($kept > 0) ? Pass::ACTIVE : Pass::CANCELED,
				'canceledAt' => new \Sql('NOW()'),
				'canceledBy' => \user\ConnectionLib::getOnline(),
				'canceledReason' => $e['canceledReason'],
			]);

			Pass::model()
				->select(['status', 'canceledAt', 'canceledBy', 'canceledReason'])
				->update($ePass);

			if($isWallet) {

				$eSaleCreditNote = new \selling\Sale();

				if($taken === FALSE) {
					\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED);
				}

			} else if($taken) {

				if($eSale['invoice']->empty()) {

					$fw = new \FailWatch();

					$eInvoice = self::buildInvoice($ePass['structure'], $eSale['customer'], $eSale, $date);

					$fw->validate(onKo: fn() => Pass::model()->rollBack());

					\selling\InvoiceLib::create($eInvoice);

				}

				$eSaleCreditNote = self::refund($ePass, $cDeliveryCanceled, $date);

			} else {

				$eSaleCreditNote = new \selling\Sale();

				foreach(self::getDepositsToCredit($eSale) as $eInvoiceDeposit) {

					\selling\InvoiceLib::createDepositCreditNote($eInvoiceDeposit, new \payment\Payment([
						'structure' => $ePass['structure'],
						'method' => $ePaymentRefund['method'],
						'paidAt' => $ePaymentRefund['paidAt'],
					]), $date);

				}

				// Relue après les remboursements : l'annulation recalcule l'état de paiement depuis le réglé de la vente
				// (`SaleLib::recalculatePayment()`), qui vient de changer
				$eSale = \selling\Sale::model()
					->select(\selling\Sale::getSelection())
					->whereId($eSale)
					->get();

				\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED);

			}

			foreach($cDeliveryCanceled as $eDelivery) {
				DeliveryLib::cancelPlanned($eDelivery, $eSaleCreditNote);
			}

			// Le réglé revient aux parts des livraisons faites
			if($isWallet) {
				self::refundWallet($ePass);
			}

			// Réglée par la cagnotte, la souscription n'a qu'une échéance, que la fiche ne lit pas (`PaymentLib::getStepsByPass()`)
			if($isWallet === FALSE) {

				$eSaleDue = \selling\Sale::model()
					->select(['id', 'invoice', 'priceIncludingVat'])
					->whereId($eSale)
					->get();

				PaymentLib::truncate($ePass, PaymentLib::getDue($ePass, $eSaleDue));

				// La carte ne débite plus rien ; son retrait chez le prestataire part de la passe de nuit (`forgetCards()`),
				// jamais de cette transaction
				self::stopCard($ePass);

				// L'avoir des livraisons annulées réduit ce que doit la finale : un lien créé avant lui ferait payer ce que
				// l'avoir couvre, et une finale soldée n'en reçoit plus (`\selling\Invoice::acceptUpdatePaymentUnsettled()`).
				// Sans avoir, le vendeur crée un autre lien sur ce qui reste dû
				if($eSaleDue['invoice']->notEmpty()) {
					\payment\LinkLib::deleteByElement(\selling\InvoiceLib::getById($eSaleDue['invoice']['id']));
				}

			}

			\payment\LinkLib::deleteByElement($eSale);

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * Ce que rend l'avoir de livraisons annulées à chaque taux, comme la souscription (`buildSale()`) : la somme de
	 * leurs parts (`DeliveryLib::getSharesSold()`), corrigée de l'écart de la souscription (`getRefundGap()`). Un
	 * avoir émis sous un autre partage a pu rendre quelques centimes de plus que la part d'aujourd'hui : le suivant
	 * les retient, et le prix rendu à un taux ne dépasse jamais celui facturé. Quelques centimes de moins : le
	 * dernier, après lequel aucune livraison ne reste à faire, les rend. Le partage de ce prix entre base et taxe est
	 * celui de `getCreditNoteVat()`.
	 */
	public static function getRefundRates(Pass $e, \Collection $cDelivery, array $gap): array {

		$e['cPassProduct'] ??= self::getProducts($e);

		$totals = self::getTotals($e, $e['cPassProduct']);

		$rates = [];

		foreach($cDelivery as $eDelivery) {

			$eDelivery['pass'] = $e;

			foreach(DeliveryLib::getSharesSold($eDelivery, $totals) as $position => $share) {
				$key = (string)$gap['vatRates'][$position];
				$rates[$key] = round(($rates[$key] ?? 0.0) + $share, 2);
			}

		}

		// Sans livraison qui reste à faire après elles, l'avoir rend tout l'écart et solde la souscription
		$planned = array_diff($gap['planned'], $cDelivery->getIds());

		foreach($rates as $key => $amount) {
			// Un taux sans ligne à la souscription, dont le total était nul, n'a pas d'écart
			$amountGap = $gap['rates'][$key] ?? 0.0;
			$rates[$key] = max(0.0, round($amount + ($planned === [] ? $amountGap : min(0.0, $amountGap)), 2));
		}

		return array_filter($rates, fn(float $amount) => $amount > 0.0);

	}

	/**
	 * L'écart de la souscription à chaque taux, `rates`, indexé comme `getRefundRates()` : ce que porte sa vente, moins ses
	 * avoirs non annulés (`\selling\SaleLib::whereCreditNote()`) et les parts de ses livraisons faites ou à faire.
	 * Nul quand chaque avoir a rendu la part d'aujourd'hui, négatif d'autant qu'un avoir ancien a rendu en plus. Avec
	 * `vatRates`, le taux auquel la souscription porte chaque produit (`getProductVatRates()`), et `planned`, les
	 * livraisons qui restent à faire.
	 */
	public static function getRefundGap(Pass $e): array {

		$e->expects(['sale']);

		$sales = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->whereDuplicateOf($e['sale'])
			->wherePass($e)
			->getColumn('id');

		$sales[] = $e['sale']['id'];

		$cItem = \selling\Item::model()
			->select([
				'vatRate',
				'total' => new \Sql('SUM(price)', 'float')
			])
			->whereSale('IN', $sales)
			->group(['vatRate'])
			->getCollection();

		$gap = [];

		foreach($cItem as $eItem) {
			$gap[(string)(float)$eItem['vatRate']] = round($eItem['total'], 2);
		}

		$e['cPassProduct'] ??= self::getProducts($e);

		$totals = self::getTotals($e, $e['cPassProduct']);

		$hasVat = \selling\Sale::model()
			->select('hasVat')
			->whereId($e['sale'])
			->get()['hasVat'];

		$vatRates = self::getProductVatRates($hasVat, $e['cPassProduct']);

		$cDelivery = DeliveryLib::getByPass($e);

		foreach($cDelivery as $eDelivery) {
			foreach(DeliveryLib::getSharesSold($eDelivery, $totals) as $position => $share) {
				$key = (string)$vatRates[$position];
				$gap[$key] = round(($gap[$key] ?? 0.0) - $share, 2);
			}
		}

		return [
			'rates' => $gap,
			'vatRates' => $vatRates,
			'planned' => $cDelivery->find(fn(Delivery $eDelivery) => $eDelivery['status'] === Delivery::PLANNED)->getIds(),
		];

	}

	/**
	 * La taxe de l'avoir d'abonnement `$vatByRate` à chacun de ses taux, en positif, indexée comme `getRefundRates()`.
	 * `$vatByRateSubscription` est la ventilation de la souscription qu'il corrige, `$vatByRates` celles des avoirs qui le
	 * précèdent, telles que les ventes les portent, en négatif. Les montants s'entendent sous les taxes de la souscription
	 * (`amount`), toutes taxes comprises ou hors taxes, à chaque taux pris seul :
	 * - toutes taxes comprises, l'avoir reçoit la base de son montant cumulé, lui compris, ramenée hors taxes et arrondie
	 *   au centime, moins les bases des avoirs d'avant ; sa taxe est son montant moins cette base ;
	 * - hors taxes, sa base est son montant, et sa taxe la taxe de son montant cumulé, arrondie au centime, moins celles
	 *   des avoirs d'avant ;
	 * - l'avoir dont le cumul atteint le montant de la souscription prend comme cumul la base et la taxe de celle-ci.
	 * Les avoirs mis ensemble rendent donc la base et la taxe de la facture qu'ils corrigent (CGI, art. 272 et 283),
	 * et le dernier la ferme au centime. Le montant de chaque avoir ne change pas, toutes taxes comprises.
	 *
	 * Chaque avoir reste une facture dont la taxe correspond à sa base (CGI, annexe II, art. 242 nonies A, I, 11°), à un
	 * centime près : la base exacte d'un montant toutes taxes comprises n'est pas un montant en centimes, et aucun texte
	 * ne fixe l'ordre de l'arrondi. Ce centime d'écart à base × taux est le seul que la règle admet.
	 *
	 * Ni la base ni la taxe d'un avoir ne changent de signe : l'arrondi du cumul croît avec lui, de moins que le montant
	 * qui s'y ajoute. Rien ne se lit en base ; un avoir se rejoue depuis les ventes d'avant, qui ne bougent plus.
	 *
	 * @param list<array> $vatByRates
	 * @return array<string, float>
	 */
	public static function getCreditNoteVat(string $taxes, array $vatByRateSubscription, array $vatByRates, array $vatByRate): array {

		$getCents = fn(float $amount): int => (int)round($amount * 100);

		$vats = [];

		foreach($vatByRate as $vatByRateCurrent) {

			$vatRate = (float)$vatByRateCurrent['vatRate'];

			$subscription = array_find($vatByRateSubscription, fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);

			$amount = -1 * $getCents($vatByRateCurrent['amount']);
			$cumulated = $amount;
			$excludingVat = 0;
			$vat = 0;

			foreach($vatByRates as $vatByRatesBefore) {

				$before = array_find($vatByRatesBefore, fn(array $vatByRate) => (float)$vatByRate['vatRate'] === $vatRate);

				if($before !== NULL) {
					$cumulated -= $getCents($before['amount']);
					$excludingVat -= $getCents($before['amountExcludingVat']);
					$vat -= $getCents($before['vat']);
				}

			}

			$isLast = ($cumulated === $getCents($subscription['amount']));

			$vatCents = match($taxes) {
				\selling\Sale::INCLUDING => $amount - (($isLast ? $getCents($subscription['amountExcludingVat']) : (int)round($cumulated * 100 / (100 + $vatRate))) - $excludingVat),
				\selling\Sale::EXCLUDING => ($isLast ? $getCents($subscription['vat']) : (int)round($cumulated * $vatRate / 100)) - $vat
			};

			$vats[(string)$vatRate] = round($vatCents / 100, 2);

		}

		return $vats;

	}

	/**
	 * Pose sur l'avoir d'abonnement `$eSale` la taxe de `getCreditNoteVat()` à chacun de ses taux, lue de la souscription
	 * qu'il corrige et des avoirs qui le précèdent, dans l'ordre de leurs ventes. Ses articles, dont le prix est fermé
	 * (`\selling\Item::PRICE`), gardent ce partage : rien ne recalcule leurs prix nets ensuite. Un taux déjà juste n'est
	 * pas réécrit.
	 */
	public static function updateCreditNoteVat(\selling\Sale $eSale): void {

		$eSale->expects(['id', 'taxes', 'duplicateOf', 'pass', 'vatByRate']);

		$eSaleSubscription = \selling\Sale::model()
			->select(['vatByRate'])
			->whereId($eSale['duplicateOf'])
			->get();

		$cSaleCredit = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->select(['vatByRate'])
			->whereDuplicateOf($eSale['duplicateOf'])
			->wherePass($eSale['pass'])
			->whereId('<', $eSale['id'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$vats = self::getCreditNoteVat($eSale['taxes'], $eSaleSubscription['vatByRate'], array_values($cSaleCredit->getColumn('vatByRate')), $eSale['vatByRate']);

		$vatsChanged = array_filter($vats, fn(float $vat, string $vatRate) => round(-1 * array_find($eSale['vatByRate'], fn(array $vatByRate) => (string)(float)$vatByRate['vatRate'] === $vatRate)['vat'], 2) !== $vat, ARRAY_FILTER_USE_BOTH);

		if($vatsChanged === []) {
			return;
		}

		$vatByItem = [];

		$cItem = \selling\Item::model()
			->select(['id', 'vatRate'])
			->whereSale($eSale)
			->getCollection();

		foreach($cItem as $eItem) {

			$vatRate = (string)(float)$eItem['vatRate'];

			if(array_key_exists($vatRate, $vatsChanged)) {
				$vatByItem[$eItem['id']] = -1 * $vatsChanged[$vatRate];
			}

		}

		// Le recalcul de la vente, qui suit l'écriture de ses articles, la lit tout entière
		\selling\ItemLib::updateNetPricingFromVat(\selling\SaleLib::getById($eSale['id']), $vatByItem);

	}

	/**
	 * L'avoir qui rend au client le prix de livraisons annulées, la somme de leurs parts (`DeliveryLib::getSharesSold()`)
	 * en une ligne par taux comme la souscription (`buildSale()`), et sa facture, datée de `$date`. Il corrige la vente
	 * de la souscription (`duplicateOf`) et porte l'abonnement : `\selling\Sale::hasPass()` le ferme aux routes de la
	 * vente. Appelé sous le verrou de l'abonnement et de sa vente, que la facture finale a reçue.
	 */
	public static function refund(Pass $e, \Collection $cDelivery, string $date): \selling\Sale {

		$e->expects(['structure', 'customer', 'sale', 'price', 'deliveries', 'offer' => ['product']]);

		$eStructure = \structure\StructureLib::getById($e['structure']['id']);
		$eProduct = \product\ProductLib::getById($e['offer']['product']['id'], \product\Product::getSelection());

		$rates = self::getRefundRates($e, $cDelivery, self::getRefundGap($e));

		// Rien à rendre, quand un avoir ancien a déjà rendu la part de ces livraisons, ou que l'abonnement n'a aucun
		// produit : elles s'annulent sans avoir
		if($rates === []) {
			return new \selling\Sale();
		}

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'customer' => $e['customer'],
			'profile' => \selling\Sale::SALE,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $e['customer']['id'],
			'deliveredAt' => $date,
			'preparationStatus' => \selling\Sale::DELIVERED,
		], new \PropertyList('create'));

		$fw->validate(onKo: fn() => Pass::model()->rollBack());

		// La souscription n'a ni remise ni frais de livraison (`buildSale()`) : son avoir n'en reprend pas
		$eSale->merge([
			'duplicateOf' => $e['sale'],
			'pass' => $e,
			'discountPercent' => 0,
			'discountValue' => 0.0,
			'shipping' => NULL,
			'shippingVatRate' => NULL,
			'cItemCreate' => new \Collection(),
		]);

		// L'avoir corrige la vente de la souscription sous son régime, et non sous celui que le client ou la structure ont
		// pris depuis : son type et ses taxes, d'où se lisent ses prix, son assujettissement et son application de la TVA,
		// d'où se lit le code de ses articles. L'avoir ordinaire, copie de la vente qu'il corrige, les tient d'elle
		// (`\selling\SaleLib::getClone()`). Ses articles se calculent avant qu'il s'écrive
		// (`\selling\SaleLib::acceptCreditNoteRemaining()`)
		$properties = ['type', 'taxes', 'hasVat', 'vatApplication'];

		$eSale->merge(\selling\Sale::model()
			->select($properties)
			->whereId($e['sale'])
			->get()
			->extracts($properties));

		foreach($rates as $rate => $amount) {

			$eSale['cItemCreate'][] = new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'name' => $eProduct['name'],
				'product' => $eProduct,
				'unitPrice' => $amount,
				'unitPriceInitial' => NULL,
				'number' => 1,
				'price' => NULL,
				'vatRate' => (float)$rate,
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'locked' => \selling\Item::PRICE,
				'packaging' => NULL,
				'discountable' => FALSE,
			]);

		}

		$fw = new \FailWatch();

		\selling\SaleLib::creditNote($eSale);

		$fw->validate(onKo: fn() => Pass::model()->rollBack());

		// `creditNote()` ne lève pas sur un refus : il referme sa transaction sans rien écrire
		if($eSale->exists() === FALSE) {
			Pass::model()->rollBack();
			throw new \Exception('Credit note of pass #'.$e['id'].' not created');
		}

		// La ventilation de l'avoir naît du recalcul de sa vente, que `creditNote()` ne rend pas : la règle la relit en base,
		// et la facture relit d'elle-même la vente que la règle a réécrite (`buildFinal()`)
		$eSaleCredit = \selling\Sale::model()
			->select(['id', 'taxes', 'duplicateOf', 'pass', 'vatByRate'])
			->whereId($eSale['id'])
			->get();

		self::updateCreditNoteVat($eSaleCredit);

		$fw = new \FailWatch();

		$eInvoice = self::buildInvoice($eStructure, $e['customer'], $eSale, $date);

		$fw->validate(onKo: fn() => Pass::model()->rollBack());

		// Un avoir ne demande aucun règlement au client (décidé le 2026-12-10)
		$eInvoice->merge([
			'dueDate' => NULL,
			'paymentCondition' => NULL,
		]);

		\selling\InvoiceLib::create($eInvoice);

		return $eSale;

	}

	/**
	 * « Noter le remboursement » du trop-perçu, l'abonnement résilié ou en cours : des règlements négatifs dont la somme
	 * est le trop-perçu relu sous les verrous, avec le mode et la date de `$ePayment`. Le remboursement est noté sur les
	 * factures d'avoir des livraisons qui le fondent, du plus ancien au plus récent, chacune à concurrence de ce qui n'y
	 * est pas encore rendu. Ce qu'aucun avoir ne fonde, un encaissement arrivé après la
	 * résiliation, est rendu sur la pièce qui l'a reçu : la facture finale quand elle existe, sinon la vente.
	 * Rend FALSE, le refus levé, quand il ne reste rien à rembourser.
	 */
	public static function refundOverpaid(Pass $e, \payment\Payment $ePayment): bool {

		$ePayment->expects(['method', 'paidAt']);

		Pass::model()->beginTransaction();

		try {

			$ePass = Pass::model()
				->select(Pass::getSelection())
				->whereId($e)
				->getForUpdate();

			$eSale = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereId($ePass['sale'])
				->getForUpdate();

			$ePass['overpaid'] = PaymentLib::getOverpaid($ePass, $eSale);

			if($ePass->acceptRefund() === FALSE) {
				Pass::model()->commit();
				Pass::fail('refund');
				return FALSE;
			}

			$remaining = $ePass['overpaid'];

			foreach(PaymentLib::getCreditNotesRefund($eSale, $ePass['overpaid']) as $eSaleCredit) {

				if($eSaleCredit['refund'] <= 0.0) {
					continue;
				}

				self::addRefund(\selling\InvoiceLib::getById($eSaleCredit['invoice']['id']), $ePass, $ePayment, $eSaleCredit['refund']);
				$remaining = round($remaining - $eSaleCredit['refund'], 2);

			}

			if($remaining > 0.0) {

				$eElement = $eSale['invoice']->notEmpty() ?
					\selling\InvoiceLib::getById($eSale['invoice']['id']) :
					$eSale;

				self::addRefund($eElement, $ePass, $ePayment, $remaining);

			}

		}
		catch(\Throwable $exception) {

			// Un remboursement noté sur une partie des pièces seulement ne reste pas, et l'appelant reçoit l'exception sans
			// transaction ouverte
			Pass::model()->rollBack();
			throw $exception;

		}

		Pass::model()->commit();

		return TRUE;

	}

	private static function addRefund(\selling\Sale|\selling\Invoice $eElement, Pass $ePass, \payment\Payment $ePayment, float $amount): void {

		$ePaymentRefund = new \payment\Payment([
			'method' => $ePayment['method'],
			'paidAt' => $ePayment['paidAt'],
			'structure' => $ePass['structure'],
			'amountIncludingVat' => -$amount,
			'status' => \payment\Payment::PAID,
		]);

		if(
			$eElement instanceof \selling\Invoice and
			$eElement['invoicing']->notEmpty()
		) {

			// Une facture envoyée à la plateforme agréée porte ses règlements par sa facture électronique
			// (`PaymentTransactionLib::associateInvoicing()`), comme un rapprochement y pose le sien (`\bank\ReconciliationLib::create()`),
			// et y déclare le remboursement en encaissement négatif (fr:212). La déclaration ne part qu'au commit de
			// `refundOverpaid()` : une pièce suivante qui échoue défait tout le remboursement, déclarations comprises
			$eInvoicing = \invoicing\InvoicingLib::getById($eElement['invoicing']);

			$ePaymentRefund['invoicing'] = $eInvoicing;
			$ePaymentRefund['invoice'] = $eElement;
			\payment\PaymentTransactionLib::addCollection($eInvoicing, new \Collection([$ePaymentRefund]));

			if($eInvoicing->acceptCashed()) {
				\invoicing\EventLib::addCashEventByPayment($ePaymentRefund, $eInvoicing, afterCommit: TRUE);
			}

		} else {

			// Une facture qui n'est pas encore à la plateforme emporte à son envoi tous ses règlements, remboursement compris
			\payment\PaymentTransactionLib::addCollection($eElement, new \Collection([$ePaymentRefund]));

		}

	}

	/**
	 * Résilié sans motif par l'annulation de sa dernière livraison à faire, aucune n'ayant été faite (`DeliveryLib::cancel()`) :
	 * `updateStatus()` le dit ensuite résilié, et non terminé. Sous le verrou de l'abonnement.
	 */
	public static function updateCanceled(Pass $e): void {

		$e->merge([
			'canceledAt' => new \Sql('NOW()'),
			'canceledBy' => \user\ConnectionLib::getOnline(),
		]);

		Pass::model()
			->select(['canceledAt', 'canceledBy'])
			->update($e);

	}

	/**
	 * Un abonnement n'a plus de livraison à faire : il passe à terminé, ou à résilié quand sa résiliation attendait sa
	 * dernière livraison prise (`cancel()`), et revient en cours si l'une est remise à livrer. Résilié, il ne revient en
	 * cours que par `DeliveryLib::undo()`, seul appelant à passer `$undo`, que `Delivery::acceptUndoCanceled()` n'ouvre
	 * que sur la livraison dont le marquage l'a clos ; `canceledAt` reste, et la livraison refaite le ramène à résilié.
	 */
	public static function updateStatus(Pass $e, bool $undo = FALSE): void {

		$planned = Delivery::model()
			->wherePass($e)
			->whereStatus(Delivery::PLANNED)
			->count();

		if($planned > 0) {
			$status = Pass::ACTIVE;
		} else {

			$canceled = Pass::model()
				->whereId($e)
				->whereCanceledAt('!=', NULL)
				->exists();

			$status = $canceled ? Pass::CANCELED : Pass::CLOSED;

		}

		// Seule la remise rouvre un résilié : marquer livrée une livraison qu'il garde ne le fait pas revenir en cours
		// (`DeliveryLib::done()`)
		Pass::model()
			->whereStatus('IN', match($status) {
				Pass::ACTIVE => $undo ? [Pass::ACTIVE, Pass::CLOSED, Pass::CANCELED] : [Pass::ACTIVE, Pass::CLOSED],
				Pass::CLOSED, Pass::CANCELED => [Pass::ACTIVE, Pass::CLOSED]
			})
			->update($e, ['status' => $status]);

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		Pass::model()
			->whereCustomer($eCustomerFrom)
			->whereStructure($eCustomerFrom['structure'])
			->update(['customer' => $eCustomerTo]);

	}

	// Un abonnement en cours ferme l'interrupteur des abonnements : ce qui est souscrit se sert jusqu'au bout.
	public static function hasActive(\structure\Structure $eStructure): bool {

		return Pass::model()
			->whereStructure($eStructure)
			->whereStatus(Pass::ACTIVE)
			->exists();

	}

	/**
	 * Un abonnement du client a encore des livraisons à faire. Le statut le dit, résiliation comprise : `cancel()` laisse
	 * en cours l'abonnement qui garde des livraisons, `updateStatus()` ne le clôt qu'à la dernière et le rouvre quand une
	 * livraison est remise à livrer, résilié compris. Terminé ou résilié, il n'est donc pas lu ici :
	 * `Delivery::acceptUndo()` refuse de le rouvrir pour un client devenu pro.
	 */
	public static function hasActiveByCustomer(\selling\Customer $eCustomer): bool {

		return Pass::model()
			->whereCustomer($eCustomer)
			->whereStatus(Pass::ACTIVE)
			->exists();

	}

	/**
	 * Les clients de la liste dont la cagnotte règle encore un abonnement, qui ne se désactive donc pas
	 * (`\payment\WalletLib::disable()`) : abonnés à une offre réglée par la cagnotte, ils y ont un abonnement qui a encore
	 * des livraisons à faire, au sens de `hasActiveByCustomer()`, ou qui, clos ou résilié, doit encore des parts, le prix
	 * des livraisons faites dépassant le réglé de la souscription, comme dans `debitWallet()`. Les clients de la liste sont
	 * ceux d'une seule structure, qui borne les abonnements et les règlements.
	 *
	 * @return int[] leurs identifiants
	 */
	public static function getCustomersWalletHeld(\Collection $cCustomer): array {

		if($cCustomer->empty()) {
			return [];
		}

		$eStructure = $cCustomer->first()['structure'];

		$cPass = Pass::model()
			->select(['id', 'customer', 'sale', 'price', 'deliveries', 'status'])
			->whereStructure($eStructure)
			->whereCustomer('IN', $cCustomer)
			->whereOffer('IN', new OfferModel()
				->select('id')
				->whereStructure($eStructure)
				->wherePaymentMode(Offer::WALLET)
				->getSql())
			->getCollection();

		$cPassEnded = $cPass->find(fn(Pass $ePass) => $ePass['status'] !== Pass::ACTIVE);

		$paid = $cPassEnded->empty() ? [] : \payment\Payment::model()
			->select(['sale', 'total' => new \Sql('SUM(amountIncludingVat)', 'float')])
			->whereStructure($eStructure)
			->whereSale('IN', $cPassEnded->getColumnCollection('sale'))
			->whereStatus(\payment\Payment::PAID)
			->group('sale')
			->getCollection(index: 'sale')
			->makeArray(fn(\payment\Payment $ePayment) => round($ePayment['total'], 2), preserveKeys: TRUE);

		// Les positions faites de chaque abonnement clos ou résilié, dont les parts se lisent comme au débit
		$positionsDone = [];

		if($cPassEnded->notEmpty()) {

			foreach(Delivery::model()
				->select(['pass', 'position'])
				->whereStructure($eStructure)
				->wherePass('IN', $cPassEnded)
				->whereStatus(Delivery::DONE)
				->sort(['position' => SORT_ASC])
				->getCollection() as $eDelivery) {
				$positionsDone[$eDelivery['pass']['id']][] = $eDelivery['position'];
			}

		}

		$customers = [];

		foreach($cPass as $ePass) {

			if(
				$ePass['status'] === Pass::ACTIVE or
				round(DeliveryLib::getCumulatedByPositions($ePass, $positionsDone[$ePass['id']] ?? []) - ($paid[$ePass['sale']['id']] ?? 0.0), 2) > 0.0
			) {
				$customers[] = $ePass['customer']['id'];
			}

		}

		return array_values(array_unique($customers));

	}

	public static function isWalletHeldByCustomer(\selling\Customer $eCustomer): bool {
		return (self::getCustomersWalletHeld(new \Collection([$eCustomer])) !== []);
	}

	/**
	 * `passWalletHeld` sur chaque client de la liste (`getCustomersWalletHeld()`) : ce que lit
	 * `\selling\Customer::acceptDisableWalletPass()` pour offrir ou non « Désactiver la cagnotte ».
	 */
	public static function fillWalletHeld(\Collection $cCustomer): void {

		$customers = self::getCustomersWalletHeld($cCustomer);

		foreach($cCustomer as $eCustomer) {
			$eCustomer['passWalletHeld'] = in_array($eCustomer['id'], $customers);
		}

	}

	/**
	 * Un abonnement qui contient le produit a encore des livraisons à faire, au sens de `hasActiveByCustomer()`.
	 */
	public static function hasActiveByProduct(\product\Product $eProduct): bool {

		$eProduct->expects(['structure']);

		return PassProduct::model()
			->join(Pass::model(), 'm1.pass = m2.id')
			->where('m1.structure', $eProduct['structure'])
			->where('m1.product', $eProduct)
			->where('m2.status', Pass::ACTIVE)
			->exists();

	}

	/**
	 * La souscription en ligne d'un client à une offre vendue par une boutique : la vente au panier, sans date de la
	 * boutique, que la carte paie (`createCardPayment()`) et dont l'avis de paiement fait naître l'abonnement
	 * (`subscribeFromSale()`). Le client n'en a qu'une par offre (`getBasket()`).
	 */
	public static function getBasket(Offer $eOffer, \shop\Shop $eShop, \selling\Customer $eCustomer): \selling\Sale {

		if($eCustomer->empty()) {
			return new \selling\Sale();
		}

		return self::whereFromShop($eOffer, $eShop, $eCustomer)
			->wherePreparationStatus(\selling\Sale::BASKET)
			->get();

	}

	// La dernière souscription en ligne du client à l'offre `$offer` de la structure de la boutique, au panier ou payée,
	// et avec `$withCanceled` annulée
	public static function getLastFromShop(int $offer, \shop\Shop $eShop, \selling\Customer $eCustomer, bool $withCanceled = FALSE): \selling\Sale {

		$eOffer = Offer::model()
			->select(['id', 'structure', 'product'])
			->whereId($offer)
			->whereStructure($eShop['structure'])
			->get();

		if(
			$eOffer->empty() or
			$eCustomer->empty()
		) {
			return new \selling\Sale();
		}

		return self::whereFromShop($eOffer, $eShop, $eCustomer)
			->wherePreparationStatus('IN', $withCanceled ?
				[\selling\Sale::BASKET, \selling\Sale::CONFIRMED, \selling\Sale::DELIVERED, \selling\Sale::CANCELED] :
				[\selling\Sale::BASKET, \selling\Sale::CONFIRMED, \selling\Sale::DELIVERED])
			->get();

	}

	// Les ventes de la boutique sans date qui portent le produit de l'offre, la dernière d'abord
	private static function whereFromShop(Offer $eOffer, \shop\Shop $eShop, \selling\Customer $eCustomer): \selling\SaleModel {

		$eOffer->expects(['structure', 'product']);

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereStructure($eOffer['structure'])
			->whereShop($eShop)
			->whereShopDate(NULL)
			->whereCustomer($eCustomer)
			->where(new \selling\ItemModel()
				->where('s1.sale', new \Sql('m1.id'))
				->where('s1.product', $eOffer['product'])
				->existsSql())
			->sort(['id' => SORT_DESC]);

	}

	/**
	 * Le panier de la souscription en ligne, `$e` construit avec son offre, son client et sa première livraison. Un
	 * second envoi annule le panier en cours du client pour cette offre, sous son verrou, et rend une vente vide quand une
	 * page de carte ouverte sur lui a été payée : l'avis fera naître l'abonnement.
	 */
	public static function createBasket(Pass $e, \shop\Shop $eShop, \shop\Point $ePoint, \user\User $eUser): \selling\Sale {

		$e->expects(['structure', 'offer' => ['product', 'cOfferProduct'], 'customer', 'startAt']);

		$dates = $e['offer']->isCount() ? [] : OfferLib::getDates($e['offer'], $e['startAt']);
		$e['deliveries'] = $e['offer']->isCount() ? $e['offer']['deliveries'] : count($dates);
		$e['price'] = OfferLib::getProratedPrice($e['offer'], $e['deliveries']);

		$cPassProduct = self::buildProducts($e);
		$e['totals'] = self::getTotals($e, $cPassProduct);

		// Au panier, la vente est datée de la première livraison choisie, que `Pass::build()` a déjà prise parmi les
		// dates de l'offre : le sens qu'a `deliveredAt` sur un panier de la boutique. Le statut BASKET, que `build()`
		// refuse à une création, se pose ensuite avec la boutique, comme `\shop\SaleLib::createForShop()`
		$eSale = self::buildSale($e, $cPassProduct, [
			'deliveredAt' => $e['startAt'] ?? \Clock::date(),
		]);

		$eSale->merge([
			'shop' => $eShop,
			'shopDate' => new \shop\Date(),
			'shopShared' => FALSE,
			'shopPoint' => $ePoint,
			'preparationStatus' => \selling\Sale::BASKET,
		]);

		$properties = [];

		if(
			$ePoint->empty() or
			$ePoint['type'] === \shop\Point::HOME
		) {
			$eUser->copyDeliveryAddress($eSale, $properties);
		}

		\selling\Sale::model()->beginTransaction();

			try {

				// Le verrou de la fiche client sérialise deux envois simultanés : le second relit le panier du premier
				\selling\Customer::model()
					->select(['id'])
					->whereId($e['customer'])
					->getForUpdate();

				$eSaleBasket = self::getBasket($e['offer'], $eShop, $e['customer']);

				if($eSaleBasket->notEmpty()) {

					// Le verrou et la relecture de `\shop\SaleLib::createPaymentLocked()` : une page payée garde la vente
					$eSaleLocked = \selling\Sale::model()
						->select(['preparationStatus', 'paymentStatus'])
						->whereId($eSaleBasket)
						->getForUpdate();

					if($eSaleLocked['preparationStatus'] === \selling\Sale::BASKET) {

						if(
							$eSaleLocked['paymentStatus'] === \selling\Sale::PAID or
							\shop\SaleLib::releasePayments($eSaleBasket) === FALSE
						) {
							\selling\Sale::model()->commit();
							return new \selling\Sale();
						}

						\selling\SaleLib::updatePreparationStatus($eSaleBasket, \selling\Sale::CANCELED);

					}

				}

				\selling\SaleLib::create($eSale);

			} catch(\Throwable $exception) {

				\selling\Sale::model()->rollBack();

				throw $exception;

			}

		\selling\Sale::model()->commit();

		return $eSale;

	}

	/**
	 * La page de carte Stripe du panier de la souscription en ligne, au type `pass` que lit `ShopObserverLib::salePaid()`.
	 * Ni la cagnotte ni un autre mode : le client souscrit par la seule carte, et le serveur fixe le prestataire. Rend
	 * NULL quand la vente a quitté le panier ou qu'une page ouverte sur elle a été payée.
	 */
	public static function createCardPayment(\selling\Sale $eSale, string $successUrl, string $cancelUrl): ?string {

		// Un refus de Stripe marqué pendant la transaction s'annule avec elle, et se marque de nouveau après
		return \payment\PartnerLib::keepRefusal($eSale['structure'], \payment\Link::STRIPE, function() use($eSale, $successUrl, $cancelUrl): ?string {

			\selling\Sale::model()->beginTransaction();

			try {

				$eSaleLocked = \selling\Sale::model()
					->select(['preparationStatus', 'paymentStatus'])
					->whereId($eSale)
					->getForUpdate();

				if(
					$eSaleLocked['preparationStatus'] !== \selling\Sale::BASKET or
					$eSaleLocked['paymentStatus'] === \selling\Sale::PAID or
					\shop\SaleLib::releasePayments($eSale) === FALSE
				) {
					\selling\Sale::model()->commit();
					return NULL;
				}

				$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);

				$url = \shop\SaleLib::createCardCheckout($eSale, $successUrl, $cancelUrl, 'pass');

			} catch(\Throwable $exception) {

				\selling\Sale::model()->rollBack();

				throw $exception;

			}

			\selling\Sale::model()->commit();

			return $url;

		});

	}

	/**
	 * Le client renonce à sa souscription en ligne : la vente au panier s'annule, sauf si une page de carte ouverte sur
	 * elle a été payée. FALSE dans ce cas, l'avis fera naître l'abonnement.
	 */
	public static function cancelBasket(\selling\Sale $eSale): bool {

		\selling\Sale::model()->beginTransaction();

			$eSaleLocked = \selling\Sale::model()
				->select(['preparationStatus', 'paymentStatus'])
				->whereId($eSale)
				->getForUpdate();

			if($eSaleLocked['preparationStatus'] !== \selling\Sale::BASKET) {
				\selling\Sale::model()->commit();
				return ($eSaleLocked['preparationStatus'] !== \selling\Sale::CONFIRMED);
			}

			if(
				$eSaleLocked['paymentStatus'] === \selling\Sale::PAID or
				\shop\SaleLib::releasePayments($eSale) === FALSE
			) {
				\selling\Sale::model()->commit();
				return FALSE;
			}

			\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED);

		\selling\Sale::model()->commit();

		return TRUE;

	}

	/**
	 * Les souscriptions en ligne d'un utilisateur qui attendent leur paiement, pour son espace client, chacune avec son
	 * offre `eOffer`. Une vente au panier expire une heure après le dernier geste (`\shop\SaleLib::cancelExpired()`) et
	 * quitte alors la liste.
	 */
	public static function getBasketsByUser(\user\User $eUser): \Collection {
		return self::getBaskets($eUser, new \selling\Sale());
	}

	// La souscription en attente `$eSale`, si elle est bien celle d'une fiche de l'utilisateur
	public static function getBasketByUser(\user\User $eUser, \selling\Sale $eSale): \selling\Sale {

		if($eSale->empty()) {
			return new \selling\Sale();
		}

		return self::getBaskets($eUser, $eSale)->first() ?? new \selling\Sale();

	}

	/**
	 * Les ventes au panier des fiches de particulier de l'utilisateur, sans date de boutique, dont le premier article
	 * porte le produit d'une offre de la structure : la vente que paie la souscription en ligne (`subscribeFromSale()`),
	 * qu'aucun panier ordinaire de la boutique n'imite. Seules restent celles des structures où le package est ouvert,
	 * que leur page de paiement sert.
	 */
	private static function getBaskets(\user\User $eUser, \selling\Sale $eSale): \Collection {

		if($eUser->empty()) {
			return new \Collection();
		}

		$cSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale, if: $eSale->notEmpty())
			->whereCustomer('IN', \selling\Customer::model()
				->select('id')
				->whereUser($eUser)
				->whereType(\selling\Customer::PRIVATE)
				->getSql())
			->wherePreparationStatus(\selling\Sale::BASKET)
			->whereShop('!=', NULL)
			->whereShopDate(NULL)
			->sort(['id' => SORT_DESC])
			->getCollection(index: 'id')
			->find(fn(\selling\Sale $eSale) => PassSetting::isActive($eSale['structure']));

		if($cSale->empty()) {
			return $cSale;
		}

		$cItem = \selling\Item::model()
			->select(['sale', 'product'])
			->whereSale('IN', $cSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$products = [];

		foreach($cItem as $eItem) {
			$products[$eItem['sale']['id']] ??= $eItem['product']['id'];
		}

		$cSale = $cSale->find(fn(\selling\Sale $eSale) => array_key_exists($eSale['id'], $products));

		$cOffer = Offer::model()
			->select(['id', 'structure', 'name', 'type', 'product'])
			->whereProduct('IN', array_values($products))
			->getCollection();

		foreach($cSale as $eSale) {

			$eSale['eOffer'] = $cOffer->find(fn(Offer $eOffer) => (
				$eOffer['structure']->is($eSale['structure']) and
				$eOffer['product']['id'] === $products[$eSale['id']]
			), limit: 1, default: new Offer());

		}

		return $cSale->find(fn(\selling\Sale $eSale) => $eSale['eOffer']->notEmpty());

	}

	/**
	 * L'abonnement, ses produits et ses livraisons, posés sur la vente qui le porte : la fin commune de la souscription
	 * par le producteur (`subscribe()`) et de la souscription en ligne (`subscribeFromSale()`), dans leur transaction.
	 */
	private static function createOnSale(Pass $e, \selling\Sale $eSale, \Collection $cPassProduct, array $dates): void {

		parent::create($e);

		\selling\SaleLib::updatePass($eSale, $e);

		foreach($cPassProduct as $ePassProduct) {
			$ePassProduct['pass'] = $e;
			PassProductLib::create($ePassProduct);
		}

		for($position = 1; $position <= $e['deliveries']; $position++) {

			$date = $dates[$position - 1] ?? NULL;

			DeliveryLib::create(new Delivery([
				'pass' => $e,
				'structure' => $e['structure'],
				'position' => $position,
				'date' => $date,
				'dateInitial' => $date,
			]));

		}

	}

	/**
	 * L'abonnement que fait naître le paiement par carte d'une souscription en ligne, sous le verrou de la vente que tient
	 * `\shop\SaleLib::paymentSucceeded()`. L'argent est reçu : rien ne refuse plus le client (aucun `Pass::fail()`). Une
	 * date fermée depuis le panier passe à la livraison ouverte suivante (`OfferLib::getDates()`), un abonnement déjà
	 * en cours pour ce client se trace sans arrêter le second. Une vente qui n'a pas la forme d'une souscription en ligne,
	 * ou dont le règlement ne couvre pas le prix, ne fait rien naître et se signale : l'avis a pu être réécrit.
	 *
	 * Le prix, les lignes et la facture sont ceux de la vente payée. La première livraison est la date que la vente porte
	 * depuis le panier, lue avant que la vente passe livrée du jour.
	 *
	 * Rend l'abonnement né, vide quand rien ne naît : seul un abonnement né prévient la structure
	 * (`ShopObserverLib::salePaid()`).
	 */
	public static function subscribeFromSale(\selling\Sale $eSale): Pass {

		$eSale = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

		$cItem = \selling\ItemLib::getBySale($eSale);

		$paid = round(\payment\PaymentTransactionLib::getAll($eSale)
			->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::PAID)
			->sum('amountIncludingVat'), 2);

		$eOffer = $cItem->empty() ? new Offer() : Offer::model()
			->select(Offer::getSelection() + [
				'cOfferProduct' => OfferProduct::model()
					->select(OfferProduct::getSelection() + [
						'product' => \product\Product::getSelection()
					])
					->delegateCollection('offer', 'id')
			])
			->whereStructure($eSale['structure'])
			->whereProduct($cItem->first()['product'])
			->get();

		if(
			$eSale['shop']->empty() or
			$eSale['shopDate']->notEmpty() or
			$eSale['pass']->notEmpty() or
			$eSale['paymentStatus'] !== \selling\Sale::PAID or
			$eOffer->empty() or
			$eOffer->isWallet() or
			$cItem->find(fn(\selling\Item $eItem) => $eItem['product']->is($eOffer['product']) === FALSE)->notEmpty() or
			$paid !== round($eSale['priceIncludingVat'], 2)
		) {
			trigger_error('Sale #'.$eSale['id'].' paid as a pass without a pass to create', E_USER_WARNING);
			return new Pass();
		}

		$e = new Pass([
			'structure' => $eSale['structure'],
			'offer' => $eOffer,
			'customer' => $eSale['customer'],
			'sale' => $eSale,
			'price' => $eSale['priceIncludingVat'],
			'payments' => 1,
		]);

		if($eOffer->isCount()) {
			$dates = [];
			$e['startAt'] = NULL;
			$e['deliveries'] = $eOffer['deliveries'];
		} else {
			$dates = OfferLib::getDates($eOffer, $eSale['deliveredAt']);
			$e['startAt'] = $dates[0] ?? $eSale['deliveredAt'];
			$e['deliveries'] = count($dates);
		}

		if($e['deliveries'] === 0) {
			trigger_error('Sale #'.$eSale['id'].' paid as a pass without a delivery left', E_USER_WARNING);
			return new Pass();
		}

		if(self::countRunningByCustomer($eOffer, $eSale['customer']) > 0) {
			trigger_error('Sale #'.$eSale['id'].' subscribes customer #'.$eSale['customer']['id'].' twice to offer #'.$eOffer['id'], E_USER_NOTICE);
		}

		$cPassProduct = self::buildProducts($e);

		Pass::model()->beginTransaction();

			$eSale['preparationStatus'] = \selling\Sale::DELIVERED;
			$eSale['deliveredAt'] = \Clock::date();

			\selling\SaleLib::update($eSale, ['preparationStatus', 'deliveredAt']);

			self::createOnSale($e, $eSale, $cPassProduct, $dates);

			$eInvoice = self::buildInvoiceOrRefuse($eSale, 'history', self::getNewInvoice($e['structure'], $e['customer']), new \PropertyList('create', 'pass'), fn(\selling\Invoice $eInvoice, \PropertyList $l) => self::buildFinal($eInvoice, $eSale, \Clock::date(), $l));

			if($eInvoice->notEmpty()) {
				\selling\InvoiceLib::create($eInvoice);
			}

		Pass::model()->commit();

		return $e;

	}

	/**
	 * Les abonnements d'un utilisateur chez tous ses producteurs, pour son espace client, chacun avec son décompte
	 * (`fillNext()`).
	 */
	public static function getByUser(\user\User $eUser): \Collection {

		$cPass = Pass::model()
			->select([
				'id', 'structure' => ['name', 'logo'],
				'offer' => ['name'], 'sale', 'deliveries', 'status'
			])
			->whereCustomer('IN', \selling\Customer::model()
				->select('id')
				->whereUser($eUser)
				->whereType(\selling\Customer::PRIVATE)
				->getSql())
			->sort(['createdAt' => SORT_DESC])
			->getCollection(index: 'id');

		if($cPass->empty()) {
			return $cPass;
		}

		self::fillNext($cPass);

		return $cPass;

	}

	/**
	 * Le décompte de chaque abonnement de `$cPass`, indexé par identifiant, pour l'espace client et la commande côté
	 * client : la date de sa prochaine livraison à venir `nextDate`, son rang `nextRank`, la date de sa dernière livraison
	 * `lastDate`, le nombre de livraisons `total`, de livraisons faites `done` et de livraisons à faire `left`, dont
	 * `late` aux dates passées (`Delivery::isLate()`) : une livraison que le producteur n'a pas marquée livrée reste due.
	 * Les livraisons annulées ne comptent pas, comme sur la feuille de distribution.
	 */
	public static function fillNext(\Collection $cPass): void {

		$cDelivery = Delivery::model()
			->select(['pass', 'date', 'status'])
			->wherePass('IN', $cPass)
			->whereStatus('!=', Delivery::CANCELED)
			->sort(['pass' => SORT_ASC, new \Sql('date IS NULL'), 'date' => SORT_ASC, 'position' => SORT_ASC])
			->getCollection();

		foreach($cPass as $ePass) {
			$ePass['total'] = 0;
			$ePass['done'] = 0;
			$ePass['left'] = 0;
			$ePass['late'] = 0;
			$ePass['nextDate'] = NULL;
			$ePass['nextRank'] = NULL;
			$ePass['lastDate'] = NULL;
		}

		foreach($cDelivery as $eDelivery) {

			$ePass = $cPass[$eDelivery['pass']['id']];
			$ePass['total']++;

			if($eDelivery['status'] === Delivery::DONE) {
				$ePass['done']++;
			} else {

				$ePass['left']++;

				// La prochaine livraison est à venir : une date passée que le producteur n'a pas marquée livrée ne l'est plus
				if($eDelivery->isLate()) {
					$ePass['late']++;
				} else if($ePass['nextRank'] === NULL) {
					$ePass['nextDate'] = $eDelivery['date'];
					$ePass['nextRank'] = $ePass['total'];
				}

			}

			$ePass['lastDate'] = $eDelivery['date'];

		}

	}

}
?>
