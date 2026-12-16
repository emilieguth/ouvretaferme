<?php
namespace selling;

class HistoryLib extends HistoryCrud {

	/**
	 * Les retraits d'un geste comptable sur une facture, et le geste qu'ils défont. Un geste fait sur la vente avant
	 * sa facture ne s'écrit pas sur la facture (décidé le 2026-11-28), son retrait non plus
	 * (`isUndoingSaleGesture()`).
	 */
	const UNDOING = [
		'invoice-bank-unreconciled' => 'invoice-bank-reconciled',
		'invoice-cash-unreconciled' => 'invoice-cash-reconciled',
		'invoice-payment-unaccounted' => 'invoice-payment-accounted',
	];

	/**
	 * L'historique d'une vente ne garde que ses propres lignes : une ligne de facture peut désigner une vente
	 * (`createByElement()`, `$eSaleLinked`) sans en faire partie.
	 */
	public static function delegateBySale(): HistoryModel {

		return History::model()
			->select(History::getSelection())
			->whereSource(History::SALE)
			->sort(['id' => SORT_DESC])
			->delegateCollection('sale', 'id');

	}

	/**
	 * L'historique d'une facture se lit par date, puis par ordre d'écriture : la reprise de son historique
	 * comptable écrit après coup des lignes datées du geste d'origine (`preaccounting\InvoiceHistoryLib`).
	 */
	public static function delegateByInvoice(): HistoryModel {

		return History::model()
			->select(History::getSelection())
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC])
			->delegateCollection('invoice', 'id');

	}

	public static function getBySale(Sale $eSale): \Collection {

		return History::model()
			->select(History::getSelection())
			->whereSale($eSale)
			->whereSource(History::SALE)
			->sort(['id' => SORT_DESC])
			->getCollection();

	}

	/**
	 * La vente qu'une ligne désigne vient avec son montant, que la ligne d'un avoir affiche, et le règlement par son
	 * seul id : la facture porte déjà ses règlements (`Invoice::getSelection()`), où la ligne d'un rapprochement ou
	 * d'un passage en comptabilité trouve ce qui mène à l'opération ou aux écritures (`HistoryUi::getEventUrl()`).
	 */
	public static function getByInvoice(Invoice $eInvoice): \Collection {

		$select = History::getSelection();
		$select['sale'] = ['priceIncludingVat'];
		$select[] = 'payment';

		return History::model()
			->select($select)
			->whereInvoice($eInvoice)
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Le dernier de ces événements que porte l'historique de la vente, `NULL` si elle n'en porte aucun : un
	 * fait durable, qu'un retour d'état ne défait pas (une commande confirmée, remise au panier le temps de
	 * changer de règlement, garde sa confirmation pour dernier fait).
	 */
	public static function getLastFqnBySale(Sale $eSale, array $fqns): ?string {

		return History::model()
			->select(['fqn' => new \Sql('m2.fqn')])
			->join(Event::model(), 'm1.event = m2.id')
			->where('m1.sale', $eSale)
			->where('m2.fqn', 'IN', $fqns)
			->sort(new \Sql('m1.id DESC'))
			->get()['fqn'] ?? NULL;

	}

	public static function existsByPayment(\payment\Payment $ePayment, string $fqn): bool {

		return History::model()
			->join(Event::model(), 'm1.event = m2.id')
			->where('m1.payment', $ePayment)
			->where('m2.fqn', $fqn)
			->exists();

	}

	/**
	 * Le dernier envoi du ticket de la vente de caisse `$eSale` par e-mail (`MarketLib::sendTicket()`), dont la date est
	 * l'heure de l'envoi, ou un élément vide. L'adresse ne s'y écrit pas : elle ne se montre que jusqu'à l'envoi.
	 */
	public static function getTicketSentBySale(Sale $eSale): History {

		$eEvent = Event::model()
			->select('id')
			->whereFqn('sale-ticket-sent')
			->get();

		return History::model()
			->select(['date'])
			->whereSale($eSale)
			->whereEvent($eEvent)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Tous les remplacements de mode des règlements de la vente de caisse `$eSale`, une collection par id de règlement,
	 * dans l'ordre des gestes : le commentaire porte le nom du mode remplacé, la date l'heure du geste, `user` l'auteur
	 * et `marketDevice` le poste qui l'ont fait.
	 */
	public static function getPaymentMethodReplacedBySale(Sale $eSale): \Collection {

		$eEvent = Event::model()
			->select('id')
			->whereFqn('payment-method-replaced')
			->get();

		return History::model()
			->select(['payment', 'comment', 'date', 'user', 'marketDevice'])
			->whereSale($eSale)
			->whereEvent($eEvent)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['payment', NULL]);

	}

	/**
	 * Le dernier remplacement de mode de chaque règlement de ces ventes de caisse, par id de règlement : son commentaire
	 * porte le nom du mode remplacé et sa date l'heure du geste (`\payment\PaymentMarketLib::replaceMethod()`).
	 */
	public static function getPaymentMethodReplacedBySales(\Collection $cSale): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		$eEvent = Event::model()
			->select('id')
			->whereFqn('payment-method-replaced')
			->get();

		return History::model()
			->select(['payment', 'comment', 'date'])
			->whereSale('IN', $cSale)
			->whereEvent($eEvent)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'payment');

	}

	/**
	 * Parmi ces ventes, les ids de celles enregistrées depuis le panneau de clôture à partir de la copie d'une vente
	 * restée sur un poste de caisse (`MarketLib::recordFromMarketDeviceDraft()`).
	 */
	public static function getSalesRecordedAtClose(\Collection $cSale): array {

		if($cSale->empty()) {
			return [];
		}

		$eEvent = Event::model()
			->select('id')
			->whereFqn('sale-recorded-at-close')
			->get();

		return History::model()
			->whereSale('IN', $cSale)
			->whereEvent($eEvent)
			->getColumn('sale')
			->getIds();

	}

	/**
	 * `$eUser` signe la ligne à la place du compte connecté, quand il n'est pas vide. `$date` date l'événement à
	 * l'heure où il a eu lieu, quand elle n'est pas celle de son écriture : un acte qu'un poste de caisse a fait hors
	 * ligne arrive plus tard. `$eSaleLinked` est la vente que désigne une ligne de facture, sans que la ligne entre dans
	 * l'historique de cette vente : `sale` dit alors à quelle vente renvoie l'événement, `source` à qui il appartient.
	 */
	public static function createByElement(Sale|Invoice $eElement, string $fqn, ?string $comment = NULL, \payment\Payment $ePayment = new \payment\Payment(), \user\User $eUser = new \user\User(), ?string $date = NULL, MarketDevice $eMarketDevice = new MarketDevice(), Sale $eSaleLinked = new Sale()): void {

		$eElement->expects(['structure']);

		if(
			$eElement instanceof Invoice and
			array_key_exists($fqn, self::UNDOING) and
			self::isUndoingSaleGesture($eElement, self::UNDOING[$fqn], $ePayment)
		) {
			return;
		}

		$eEvent = Event::model()
			->select('id')
			->whereFqn($fqn)
			->get();

		if($eEvent->empty()) {
			throw new \Exception(s("Unknown event '".encode($fqn)."'"));
		}

		$e = new History([
			'structure' => $eElement['structure'],
			'event' => $eEvent,
			'payment' => $ePayment,
			'marketDevice' => $eMarketDevice,
			'comment' => $comment
		]);

		if($eUser->notEmpty()) {
			$e['user'] = $eUser;
		}

		if($date !== NULL) {
			$e['date'] = $date;
		}

		if($eElement instanceof Sale) {
			$e['sale'] = $eElement;
			$e['source'] = History::SALE;
		} else {
			$e['invoice'] = $eElement;
			$e['source'] = History::INVOICE;
			$e['sale'] = $eSaleLinked;
		}

		History::model()->insert($e);

	}

	/**
	 * Le retrait que `$ePayment` défait sur `$eInvoice` n'a pas de pose sur la facture : aucune ligne de `$fqnDone`
	 * pour ce règlement. C'est le cas d'un geste fait sur la vente avant sa facture, que la facture a repris avec ses
	 * règlements sans l'écrire (décidé le 2026-11-28). Le règlement se compare par sa ligne et non par sa date :
	 * le geste qui le défait peut l'avoir supprimé (`bank\ReconciliationLib::releasePayment()`). Un retrait sans
	 * règlement se compare à toute pose de la facture.
	 */
	private static function isUndoingSaleGesture(Invoice $eInvoice, string $fqnDone, \payment\Payment $ePayment): bool {

		$mHistory = History::model()
			->join(Event::model(), 'm1.event = m2.id')
			->where('m1.structure', $eInvoice['structure'])
			->where('m1.invoice', $eInvoice)
			->where('m2.fqn', $fqnDone);

		if($ePayment->notEmpty()) {
			$mHistory->where('m1.payment', $ePayment);
		}

		return $mHistory->exists() === FALSE;

	}

	/**
	 * Une vente supprimée ne laisse dans l'historique d'aucune facture une ligne qui la désigne : son lien et son
	 * montant ne mèneraient plus nulle part.
	 */
	public static function deleteBySaleLinked(Sale $eSale): void {

		History::model()
			->whereSource(History::INVOICE)
			->whereSale($eSale)
			->delete();

	}

	/**
	 * Une ligne de `$fqn` par facture que ces règlements règlent. Un geste comptable touche souvent plusieurs
	 * règlements d'une même facture à la fois (une pièce, un cahier vidé) et la facture n'en garde qu'une ligne,
	 * signée du règlement de plus petit id. Un retrait est signé du plus petit règlement dont la facture porte la
	 * pose, que `createByElement()` cherche pour ce règlement : un règlement de la vente, sans pose, ne le cache pas.
	 * Un règlement sans facture n'écrit rien. Chaque règlement porte `structure` et `invoice`.
	 */
	public static function createByPayments(\Collection $cPayment, string $fqn, \user\User $eUser = new \user\User(), ?string $date = NULL): void {

		$paymentsByInvoice = [];

		foreach($cPayment as $ePayment) {
			if($ePayment['invoice']->notEmpty()) {
				$paymentsByInvoice[$ePayment['invoice']['id']][$ePayment['id']] = $ePayment;
			}
		}

		$posed = array_key_exists($fqn, self::UNDOING) ? self::getPosedPayments($paymentsByInvoice, self::UNDOING[$fqn]) : [];

		foreach($paymentsByInvoice as $invoiceId => $payments) {

			ksort($payments);

			$paymentsPosed = array_intersect_key($payments, $posed[$invoiceId] ?? []);
			$ePayment = ($paymentsPosed === []) ? reset($payments) : reset($paymentsPosed);

			self::createByElement(new Invoice(['id' => $invoiceId, 'structure' => $ePayment['structure']]), $fqn, ePayment: $ePayment, eUser: $eUser, date: $date);

		}

	}

	/**
	 * Parmi ces règlements, rangés par facture, ceux dont la facture porte une ligne de `$fqnDone`, `facture => [règlement => TRUE]`.
	 */
	private static function getPosedPayments(array $paymentsByInvoice, string $fqnDone): array {

		$posed = [];

		foreach(array_chunk(array_keys($paymentsByInvoice), 1000) as $invoiceIds) {

			$ePaymentFirst = reset($paymentsByInvoice[$invoiceIds[0]]);
			$paymentIds = array_merge(...array_map(fn(int $invoiceId) => array_keys($paymentsByInvoice[$invoiceId]), $invoiceIds));

			$cHistory = History::model()
				->select(['invoice', 'payment'])
				->join(Event::model(), 'm1.event = m2.id')
				->where('m1.structure', $ePaymentFirst['structure'])
				->where('m1.invoice', 'IN', $invoiceIds)
				->where('m1.payment', 'IN', $paymentIds)
				->where('m2.fqn', $fqnDone)
				->getCollection();

			foreach($cHistory as $eHistory) {
				$posed[$eHistory['invoice']['id']][$eHistory['payment']['id']] = TRUE;
			}

		}

		return $posed;

	}

	/**
	 * Les règlements de la base commune que `$mPayment` désigne et qui règlent une facture, avec ce que
	 * `createByPayments()` attend : lus avant l'écriture de masse qui les détache, que rien ne relit ensuite.
	 */
	public static function getPaymentsWithInvoice(\payment\PaymentModel $mPayment): \Collection {

		return $mPayment
			->select(['id', 'structure', 'invoice'])
			->whereInvoice('!=', NULL)
			->getCollection();

	}

}
?>
