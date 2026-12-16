<?php
namespace selling;

class InvoiceLib extends InvoiceCrud {

	use \Notifiable;

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Invoice $e) {

			switch($e['profile']) {

				case Invoice::FINAL :
					return array_merge(['sales', 'date', 'dueDate'], $e->getElectronicAddressProperties(), ['paymentCondition', 'header', 'footer', 'status']);

				case Invoice::DEPOSIT :
					return array_merge(['date'], $e->getElectronicAddressProperties(), ['header', 'footer', 'status']);

			}


		};
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['comment'];
	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		Invoice::model()
			->whereCustomer($eCustomerFrom)
			->whereStructure($eCustomerFrom['structure'])
			->update(['customer' => $eCustomerTo]);

	}

	/**
	 * L'état que la colonne Règlement d'une liste de factures, ou la fiche d'une facture, dit à la place de celui de la
	 * facture (`paymentStatusShown`), comme pour les ventes (`SaleLib::fillPaymentStatusShown()`) : Déduit pour la
	 * facture d'un avoir de livraisons d'abonnement déduit de ce que doit la souscription, ou Remboursé en partie chiffré
	 * (`refundedShown`) quand une part en est déjà rendue, À rembourser pour une autre facture d'avoir sans règlement,
	 * Soldée (`Sale::SETTLED`) pour la finale d'un abonnement que ses avoirs soldent, avec le réglé, le déduit et les
	 * avoirs (`settledShown`, `\pass\PaymentLib::getFinalsSettled()`), Trop-perçu (`Sale::OVERPAID`) pour la finale que
	 * ses avoirs couvrent au-delà de ce qu'elle doit, chiffré comme sur la fiche de l'abonnement (`overpaidShown`),
	 * `NULL` quand la facture dit le sien. La recherche retient la finale soldée sous Soldée (`SaleLib::SEARCH_SETTLED`),
	 * et la finale à trop-perçu sous Trop-perçu, ni l'une ni l'autre sous Payé, Payé partiellement ou Non payé.
	 */
	public static function fillPaymentStatusShown(\Collection $cInvoice): void {

		$cInvoiceCredit = $cInvoice->find(fn(Invoice $eInvoice) => (
			$eInvoice['priceIncludingVat'] < 0.0 and
			in_array($eInvoice['paymentStatus'], [NULL, Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED], TRUE)
		));

		$cSaleCredit = $cInvoiceCredit->empty() ? new \Collection() : Sale::model()
			->select(['id', 'duplicateOf'])
			->whereInvoice('IN', $cInvoiceCredit)
			->wherePass('!=', NULL)
			->getCollection();

		$cSaleDeducted = \pass\PaymentLib::getCreditNotesDeducted($cSaleCredit);
		$deducted = self::getIdsDeducted($cSaleDeducted);
		$credits = $cInvoiceCredit->getIds();

		// Ce qui est déjà rendu de chaque avoir déduit, facturé à part (`\pass\PassLib::refund()`)
		$refunded = [];

		foreach($cSaleDeducted as $eSaleDeducted) {
			if($eSaleDeducted['invoice']->notEmpty()) {
				$refunded[$eSaleDeducted['invoice']['id']] = $eSaleDeducted['refunded'];
			}
		}

		['settled' => $settled, 'overpaid' => $overpaid] = self::getFinalsShown($cInvoice);

		foreach($cInvoice as $eInvoice) {

			$eInvoice['refundedShown'] = NULL;
			$eInvoice['settledShown'] = NULL;
			$eInvoice['overpaidShown'] = NULL;

			if(array_key_exists($eInvoice['id'], $settled)) {

				$eInvoice['paymentStatusShown'] = Sale::SETTLED;
				$eInvoice['settledShown'] = $settled[$eInvoice['id']];

			} else if(array_key_exists($eInvoice['id'], $overpaid)) {

				$eInvoice['paymentStatusShown'] = Sale::OVERPAID;
				$eInvoice['overpaidShown'] = $overpaid[$eInvoice['id']];

			} else if(in_array($eInvoice['id'], $deducted, TRUE)) {

				if($refunded[$eInvoice['id']] > 0.0) {
					$eInvoice['paymentStatusShown'] = Invoice::PARTIAL_PAID;
					$eInvoice['refundedShown'] = $refunded[$eInvoice['id']];
				} else {
					$eInvoice['paymentStatusShown'] = Sale::DEDUCTED;
				}

			} else if(
				in_array($eInvoice['id'], $credits, TRUE) and
				in_array($eInvoice['paymentStatus'], [NULL, Invoice::NOT_PAID], TRUE)
			) {
				$eInvoice['paymentStatusShown'] = Invoice::NOT_PAID;
			} else {
				$eInvoice['paymentStatusShown'] = NULL;
			}

		}

	}

	/**
	 * Parmi des factures, les finales d'abonnement que leurs avoirs soldent (`\pass\PaymentLib::getFinalsSettled()`),
	 * indexées par facture : le réglé, le déduit, les numéros des avoirs et le jour qui la solde. Une finale réglée en
	 * entier n'y est pas, ni une facture qui regroupe d'autres ventes, dont elle attend aussi le règlement. En base, la
	 * finale soldée garde l'état de ses règlements : ce calcul dit à l'écran qu'elle n'attend plus rien
	 * (`fillPaymentStatusShown()`). Les requêtes le disent par `\pass\PaymentLib::applyFinalsSettled()`.
	 *
	 * @return array<int, array{paid: float, deducted: float, creditNotes: list<string>, settledAt: ?string}>
	 */
	public static function getSettled(\Collection $cInvoice): array {
		return self::getFinalsShown($cInvoice)['settled'];
	}

	/**
	 * Parmi des factures, ce que `\pass\PaymentLib::getFinalsSettled()` dit des finales d'abonnement, indexé par facture :
	 * les soldées (`getSettled()`) et celles à trop-perçu, avec ce qui reste à rendre au client.
	 *
	 * @return array{settled: array<int, array{paid: float, deducted: float, creditNotes: list<string>, settledAt: ?string}>, overpaid: array<int, float>}
	 */
	private static function getFinalsShown(\Collection $cInvoice): array {

		$cInvoiceFinal = $cInvoice->find(fn(Invoice $eInvoice) => (
			$eInvoice['priceIncludingVat'] > 0.0 and
			count($eInvoice['sales']) === 1
		));

		if($cInvoiceFinal->empty()) {
			return ['settled' => [], 'overpaid' => []];
		}

		$cSaleFinal = Sale::model()
			->select(['id', 'structure', 'invoice' => ['paymentStatus', 'paidAt'], 'priceIncludingVat'])
			->whereInvoice('IN', $cInvoiceFinal)
			->wherePass('!=', NULL)
			->whereDuplicateOf(NULL)
			->getCollection(index: 'id');

		$finals = \pass\PaymentLib::getFinalsSettled($cSaleFinal);
		$shown = ['settled' => [], 'overpaid' => []];

		foreach(['settled', 'overpaid'] as $type) {
			foreach($finals[$type] as $saleId => $values) {
				$shown[$type][$cSaleFinal[$saleId]['invoice']['id']] = $values;
			}
		}

		return $shown;

	}

	/**
	 * Si la facture est la finale d'un abonnement que ses avoirs couvrent (`\pass\PaymentLib::getFinalsCovered()`) :
	 * rien n'y reste à encaisser, et elle ne se relance pas (`reminder()`, la route `invoice/{id}/remind` de l'API).
	 */
	public static function isFinalCovered(Invoice $eInvoice): bool {
		return \pass\PaymentLib::getFinalsCovered(new \Collection([$eInvoice['id'] => $eInvoice]))->notEmpty();
	}

	// Les factures d'avoirs de livraisons d'abonnement déduits de ce que doit la souscription
	// (`\pass\PaymentLib::getCreditNotesDeducted()`), chacun facturé à part (`\pass\PassLib::refund()`)
	private static function getIdsDeducted(\Collection $cSaleDeducted): array {

		return $cSaleDeducted
			->getColumnCollection('invoice')
			->find(fn(Invoice $eInvoice) => $eInvoice->notEmpty())
			->getIds();

	}

	public static function getByStructure(\structure\Structure $eStructure, int $page = 0, \Search $search = new \Search()): array {

		// Les factures d'avoirs déduits de ce que doit une souscription ne rendent rien au client : Déduit les retient
		// seules, À rembourser les écarte, et Remboursé ne retient que les avoirs dont l'argent est rendu. Elles se lisent
		// avant que la liste pose ses conditions sur le modèle de la facture, que les calculs de l'abonnement requêtent aussi.
		$invoicesDeducted = in_array($search->get('paymentStatus'), [SaleLib::SEARCH_DEDUCTED, SaleLib::SEARCH_TO_REFUND], TRUE) ?
			self::getIdsDeducted(\pass\PaymentLib::getCreditNotesDeductedByStructure($eStructure)) :
			[];

		if($search->get('customer')) {
			$cCustomer = CustomerLib::getFromQuery($search->get('customer'), $eStructure, destination: Customer::INDIVIDUAL);
			Invoice::model()->whereCustomer('IN', $cCustomer);
		}

		$search->validateSort(['id', 'customer', 'date', 'priceExcludingVat'], 'id-');

		$number = 100;

		// Une page lue de l'adresse va de 0 à PHP_INT_MAX, que la multiplication changerait en float : au-delà de la
		// dernière page, la liste est vide de toute façon
		$position = max(0, min($page, intdiv(PHP_INT_MAX, $number))) * $number;

		if($search->get('paymentStatus')) {

			// Une facture d'avoir rend de l'argent au client, elle n'en attend aucun : Payé, Non payé et Payé partiellement ne
			// retiennent que des factures, comme sur la liste des ventes (`SaleLib::getByStructure()`), Remboursé, À
			// rembourser et Déduit que des factures d'avoir
			// La finale d'un abonnement que ses avoirs couvrent n'attend plus rien, quel que soit l'état de ses règlements :
			// ni Non payé ni Payé partiellement ne la retiennent, Soldée retient celle qui n'a pas de trop-perçu à rendre, et
			// Trop-perçu celle qui en a un, que Payé ne retient plus
			if($search->get('paymentStatus') === Invoice::NOT_PAID) {
				Invoice::model()
					->or(
						fn() => $this->wherePaymentStatus(NULL),
						fn() => $this->wherePaymentStatus(Invoice::NOT_PAID)
					)
					->wherePriceIncludingVat('>=', 0.0);
				\pass\PaymentLib::applyFinalsNotCovered(Invoice::model(), 'm');
			} else if($search->get('paymentStatus') === Invoice::PARTIAL_PAID) {
				Invoice::model()
					->wherePaymentStatus(Invoice::PARTIAL_PAID)
					->wherePriceIncludingVat('>=', 0.0);
				\pass\PaymentLib::applyFinalsNotCovered(Invoice::model(), 'm');
			} else if($search->get('paymentStatus') === Invoice::PAID) {
				Invoice::model()
					->wherePaymentStatus(Invoice::PAID)
					->wherePriceIncludingVat('>=', 0.0);
				\pass\PaymentLib::applyFinalsNotOverpaid(Invoice::model(), 'm');
			} else if($search->get('paymentStatus') === Invoice::OVERPAID) {
				// Les autres factures à trop-perçu le sont en base
				Invoice::model()->or(
					fn() => $this->wherePaymentStatus(Invoice::OVERPAID),
					function() {
						$this
							->or(
								fn() => $this->wherePaymentStatus(NULL),
								fn() => $this->wherePaymentStatus('!=', Invoice::NEVER_PAID)
							)
							->wherePriceIncludingVat('>', 0.0);
						\pass\PaymentLib::applyFinalsOverpaid($this, 'm');
					}
				);
			} else if($search->get('paymentStatus') === SaleLib::SEARCH_SETTLED) {
				Invoice::model()
					->or(
						fn() => $this->wherePaymentStatus(NULL),
						fn() => $this->wherePaymentStatus('IN', [Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED])
					)
					->wherePriceIncludingVat('>', 0.0);
				\pass\PaymentLib::applyFinalsSettled(Invoice::model(), 'm');
			} else if($search->get('paymentStatus') === SaleLib::SEARCH_REFUNDED) {
				Invoice::model()
					->wherePaymentStatus(Invoice::PAID)
					->wherePriceIncludingVat('<', 0.0);
			} else if($search->get('paymentStatus') === SaleLib::SEARCH_DEDUCTED) {
				// Sans avoir déduit, la liste vide du IN ne retient aucune facture
				Invoice::model()->whereId('IN', $invoicesDeducted);
			} else if($search->get('paymentStatus') === SaleLib::SEARCH_TO_REFUND) {
				Invoice::model()
					->or(
						fn() => $this->wherePaymentStatus(NULL),
						fn() => $this->wherePaymentStatus('IN', [Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED])
					)
					->wherePriceIncludingVat('<', 0.0)
					->whereId('NOT IN', $invoicesDeducted, if: $invoicesDeducted !== []);
			} else {
				Invoice::model()->wherePaymentStatus($search->get('paymentStatus'));
			}

		}

		if($search->get('awaiting') or $search->get('overdue')) {

			self::applyAwaitingPayment(Invoice::model());

			if($search->get('overdue')) {
				Invoice::model()->whereDueDate('<', \Clock::date());
			}

		}

		if($search->get('toSend')) {
			self::applyToSend(Invoice::model());
		}

		// Un montant tapé se retrouve à l'euro près, et sans son signe : on cherche une facture ou un avoir par la
		// somme lue sur un relevé, arrondie.
		$amount = $search->get('amount');

		if($amount !== NULL) {
			Invoice::model()->or(
				fn() => $this
					->wherePriceIncludingVat('>=', $amount - 1)
					->wherePriceIncludingVat('<=', $amount + 1),
				fn() => $this
					->wherePriceIncludingVat('>=', -$amount - 1)
					->wherePriceIncludingVat('<=', -$amount + 1)
			);
		}

		$amountMin = $search->get('amountMin');

		if($amountMin !== NULL) {
			Invoice::model()->or(
				fn() => $this->wherePriceIncludingVat('>', $amountMin),
				fn() => $this->wherePriceIncludingVat('<', -$amountMin)
			);
		}

		$amountMax = $search->get('amountMax');

		if($amountMax !== NULL) {
			Invoice::model()
				->wherePriceIncludingVat('<', $amountMax)
				->wherePriceIncludingVat('>', -$amountMax);
		}

		if($search->get('reminder')) {

			$eConfiguration = $eStructure->conf(Configuration::class);

			match($search->get('reminder')) {
				Invoice::REMINDER_NONE => self::applyUnreminded(Invoice::model(), $eConfiguration),
				Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND, Invoice::REMINDER_ANY => self::applyReminder(Invoice::model(), $eConfiguration, $search->get('reminder'))
			};

		}

		$cInvoice = Invoice::model()
			->select(Invoice::getSelection())
			->option('count')
			->whereId('=', $search->get('invoice'), if: $search->get('invoice'))
			->whereId('IN', fn() => explode(',', $search->get('ids')), if: $search->get('ids'))
			->whereNumber('LIKE', '%'.$search->get('name').'%', if: $search->get('name'))
			->whereStructure($eStructure)
			->whereStatus('LIKE', $search->get('status'), if: $search->get('status'))
			->whereDate('LIKE', '%'.$search->get('date').'%', if: $search->get('date'))
			->whereDate('>=', $search->get('from'), if: $search->get('from'))
			->whereDate('<=', $search->get('to'), if: $search->get('to'))
			->sort($search->buildSort())
			->getCollection($position, $number);

		return [$cInvoice, Invoice::model()->found()];

	}

	/**
	 * Les factures à relancer : émises, sans règlement, échues depuis la veille au moins, et qui
	 * attendent leur première relance, ou leur deuxième quand la structure la permet et que la première
	 * date du délai réglé. Un avoir ne se relance pas, et une facture réglée en partie non plus, la
	 * relance annonçant le montant entier. `$reminder` borne la requête à une file, `REMINDER_ANY` les
	 * réunit. `Invoice::getPendingReminder()` en est le pendant sur un élément.
	 *
	 * Ce qui reste à encaisser est le critère de `applyAwaitingPayment()`, finale couverte écartée comprise, et la
	 * relance n'y ajoute que sa file (`applyReminderQueue()`). Comme `applyAwaitingPayment()`, elle se pose sur une
	 * requête de tête.
	 */
	public static function applyReminder(InvoiceModel $mInvoice, Configuration $eConfiguration, string $reminder = Invoice::REMINDER_ANY): void {

		self::applyAwaitingPayment($mInvoice);
		self::applyReminderQueue($mInvoice, $eConfiguration, $reminder);

	}

	// La file de relance d'une facture qui reste à encaisser : sans règlement, échue, et la relance `$reminder` à faire.
	// Elle ne nomme que les colonnes de la facture, pour qu'une requête qui la cite (`applyUnreminded()`) n'en reçoive
	// aucune sous-requête corrélée à la facture de tête
	private static function applyReminderQueue(InvoiceModel $mInvoice, Configuration $eConfiguration, string $reminder): void {

		$days = $eConfiguration['invoiceSecondReminderDays'];

		$mInvoice
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus(Invoice::NOT_PAID)
			)
			->whereDueDate('<', \Clock::date());

		if($reminder === Invoice::REMINDER_FIRST) {
			$mInvoice->whereRemindedAt(NULL);
			return;
		}

		// Sans délai réglé, aucune facture n'attend de deuxième relance : sa file est vide, pas absente.
		if($days === NULL) {

			if($reminder === Invoice::REMINDER_SECOND) {
				$mInvoice->where('FALSE');
			} else {
				$mInvoice->whereRemindedAt(NULL);
			}

			return;

		}

		$secondReminderDay = self::getSecondReminderDay($days);

		if($reminder === Invoice::REMINDER_SECOND) {
			$mInvoice
				->whereSecondRemindedAt(NULL)
				->whereRemindedAt('<=', $secondReminderDay);
		} else {
			$mInvoice->or(
				fn() => $this->whereRemindedAt(NULL),
				fn() => $this
					->whereSecondRemindedAt(NULL)
					->whereRemindedAt('<=', $secondReminderDay)
			);
		}

	}

	/**
	 * Les factures échues qui attendent un règlement et qu'aucune file de relance ne prend : une
	 * première relance faite sans deuxième à venir, ou un règlement partiel, que la relance ne couvre
	 * pas. Aucune relance ne les fait donc sortir : seuls le règlement pointé ou le délai de deuxième
	 * relance, qui les rend à `applyReminder()`, le font.
	 *
	 * La file de relance est citée et non recopiée. La citation part de `new InvoiceModel()` : elle
	 * vise le même module que la requête qu'elle filtre.
	 */
	public static function applyUnreminded(InvoiceModel $mInvoice, Configuration $eConfiguration): void {

		// La citation ne porte que la file (`applyReminderQueue()`), jamais `applyReminder()` : la condition de la finale
		// couverte (`\pass\PaymentLib::applyFinalsNotCovered()`) nomme la facture par `m1`, qui désignerait dans la
		// citation la facture de tête et non la facture citée. Ce qui reste à encaisser, finale couverte écartée, est déjà
		// posé sur la requête de tête par `applyAwaitingPayment()`.
		$mInvoiceReminder = new InvoiceModel();
		self::applyReminderQueue($mInvoiceReminder, $eConfiguration, Invoice::REMINDER_ANY);

		self::applyAwaitingPayment($mInvoice);

		$mInvoice
			->whereDueDate('<', \Clock::date())
			->where('NOT '.$mInvoiceReminder->whereId(new \Sql('m1.id'))->existsSql());

	}

	/** Le dernier jour où une première relance laisse place à la deuxième, au délai `$days`. */
	public static function getSecondReminderDay(int $days): string {
		return date('Y-m-d', \Clock::shift('- '.$days.' days'));
	}

	/**
	 * ⚠️ `paymentStatus` est **nullable**, et l'état non renseigné vaut impayé : la colonne ne se remplit
	 * qu'à l'arrivée d'un règlement, donc une facture émise que personne n'a jamais pointée n'a rien
	 * encaissé. Un règlement échoué (`FAILED`) n'a rien encaissé non plus : la somme reste due entière.
	 * `Invoice::isAwaitingPayment()` en est le pendant sur un élément.
	 *
	 * La finale d'un abonnement que ses avoirs couvrent garde en base l'état de ses règlements, mais rien n'y reste à
	 * encaisser : elle n'en fait pas partie (`\pass\PaymentLib::applyFinalsNotCovered()`), et c'est le seul écart avec
	 * `Invoice::isAwaitingPayment()`, qui ne lit que la facture. Se pose sur une requête de tête, jamais sur une requête
	 * citée par une autre.
	 */
	public static function applyAwaitingPayment(InvoiceModel $mInvoice): void {

		$mInvoice
			->or(
				fn() => $this->wherePaymentStatus(NULL),
				fn() => $this->wherePaymentStatus('IN', [Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED])
			)
			->whereStatus(Invoice::GENERATED)
			// Un avoir ne s'encaisse pas : le produit le reconnaît au signe du montant (`InvoiceUi::getTitle()`).
			->wherePriceIncludingVat('>', 0);

		// La requête de tête nomme sa table de factures `m1`
		\pass\PaymentLib::applyFinalsNotCovered($mInvoice, 'm');

	}

	/** Les factures qui partent encore par e-mail, le pendant de `Invoice::acceptSendEmail()`. */
	public static function applyToSend(InvoiceModel $mInvoice): void {

		$mInvoice
			->whereStatus(Invoice::GENERATED)
			->whereEmailedAt(NULL)
			->or(
				fn() => $this->whereClosed(FALSE),
				fn() => $this->whereInvoicing('!=', NULL)
			);

	}

	/**
	 * La date d'émission à partir de laquelle la tuile du reste à régler compte, celle du bloc des impayés de
	 * l'accueil.
	 */
	public static function getFiguresFrom(): string {
		return date('Y-m-d', \Clock::shift('- '.DashboardLib::UNPAID_MONTHS.' months'));
	}

	/**
	 * Les chiffres des tuiles de la liste des factures, sur toute la structure et jamais sur une recherche :
	 * pour chaque tuile, le nombre de factures et leur reste à régler. Un montant à régler est le reste dû et non
	 * le montant facturé, comme à l'accueil (`DashboardLib::getUnpaid()`).
	 *
	 * `from` est le premier jour compté par les factures en attente de règlement, que leur tuile porte dans son lien.
	 *
	 * @return array{awaiting: int, due: float, first: int, firstDue: float, second: int, secondDue: float, from: string}
	 */
	public static function getFigures(\structure\Structure $eStructure): array {

		$from = self::getFiguresFrom();
		$remaining = new \Sql('COALESCE(SUM(priceIncludingVat - COALESCE(paymentAmount, 0)), 0)', 'float');

		$mInvoiceDue = Invoice::model();
		self::applyAwaitingPayment($mInvoiceDue);

		$eInvoiceDue = $mInvoiceDue
			->select([
				'awaiting' => new \Sql('COUNT(*)', 'int'),
				'due' => $remaining
			])
			->whereStructure($eStructure)
			->whereDate('>=', $from)
			->get();

		$figures = [
			'awaiting' => $eInvoiceDue['awaiting'],
			'due' => $eInvoiceDue['due'],
			'from' => $from
		];

		foreach([Invoice::REMINDER_FIRST, Invoice::REMINDER_SECOND] as $reminder) {

			$mInvoiceReminder = Invoice::model()->whereStructure($eStructure);
			self::applyReminder($mInvoiceReminder, $eStructure->conf(Configuration::class), $reminder);

			$eInvoiceReminder = $mInvoiceReminder
				->select([
					'number' => new \Sql('COUNT(*)', 'int'),
					'due' => $remaining
				])
				->get();

			$figures[$reminder] = $eInvoiceReminder['number'];
			$figures[$reminder.'Due'] = $eInvoiceReminder['due'];

		}

		return $figures;

	}

	public static function getDepositsByInvoice(Invoice $eInvoice): \Collection {

		$eInvoice->expects(['deposits']);

		if($eInvoice['deposits'] === []) {
			return new \Collection();
		}

		return Invoice::model()
			->select(InvoiceElement::getSelection() + [
				'cPayment' => \payment\PaymentTransactionLib::delegateByInvoice(),
			])
			->whereDepositOf($eInvoice)
			->sort([
				'number' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * Les factures qu'un avoir corrige, pour la référence BT-25 / BT-26 de son document électronique.
	 *
	 * Un avoir est fait de ventes clonées, dont chacune désigne son originale par `duplicateOf`
	 * (SaleLib::getClone()) : la facture corrigée est celle de cette vente-là. Plusieurs ventes d'un
	 * même avoir peuvent venir d'une seule facture, qui n'est alors citée qu'une fois.
	 */
	public static function getCorrectedByCreditNote(Invoice $eInvoice): \Collection {

		$eInvoice->expects(['id', 'sales', 'creditNoteOf']);

		// L'avoir d'une facture d'acompte n'a pas de vente clonée : il nomme lui-même l'acompte qu'il corrige
		if($eInvoice['creditNoteOf']->notEmpty()) {

			return Invoice::model()
				->select(['id', 'number', 'date'])
				->whereId($eInvoice['creditNoteOf'])
				->getCollection(index: 'id');

		}

		return self::getCorrectedBySales($eInvoice['sales'], $eInvoice);

	}

	/**
	 * Même chose depuis des ventes seules, pour l'écran de création qui prévient avant que la
	 * facture n'existe.
	 */
	public static function getCorrectedBySales(array $saleIds, Invoice $eInvoiceExclude = new Invoice()): \Collection {

		if($saleIds === []) {
			return new \Collection();
		}

		// Les ventes se relisent plutôt que de venir de l'appelant : la liste des factures appelle
		// aussi cette méthode, et elle n'y charge pas les ventes.
		$saleIds = array_filter(
			Sale::model()
				->select(['id', 'duplicateOf'])
				->whereId('IN', $saleIds)
				->getCollection()
				->getColumnCollection('duplicateOf')
				->getIds()
		);

		if($saleIds === []) {
			return new \Collection();
		}

		$cInvoice = new \Collection();

		$cSale = Sale::model()
			->select(['id', 'invoice' => ['number', 'date', 'status']])
			->whereId('IN', $saleIds)
			->getCollection();

		foreach($cSale as $eSale) {

			// L'avoir peut porter la même facture que sa vente d'origine quand les deux ont été
			// facturés ensemble : un document ne se référence pas lui-même. Un proforma n'a pas de
			// valeur légale, aucun avoir ne le corrige.
			if(
				$eSale['invoice']->empty() or
				$eSale['invoice']['status'] === Invoice::DRAFT or
				($eInvoiceExclude->notEmpty() and $eSale['invoice']->is($eInvoiceExclude))
			) {
				continue;
			}

			$cInvoice[$eSale['invoice']['id']] = $eSale['invoice'];

		}

		return $cInvoice->sort(['number' => SORT_ASC]);

	}

	/**
	 * Les factures que le PDF d'un avoir cite : celles que corrigent ses ventes négatives, qui ont un numéro et ne sont pas
	 * elles-mêmes des avoirs. Une vente positive facturée avec l'avoir peut être la copie d'une autre vente, dont elle ne
	 * corrige pas la facture. L'avoir copié d'un avoir désigne ce dernier, que la phrase du PDF nommerait facture (décidé
	 * le 2026-12-10).
	 */
	public static function getCorrectedForPdf(Invoice $eInvoice): \Collection {

		$eInvoice->expects(['cSale']);

		if($eInvoice->isCreditNote() === FALSE) {
			return new \Collection();
		}

		$cInvoice = self::getCorrectedBySales($eInvoice['cSale']->find(fn(Sale $eSale) => $eSale->isCreditNote())->getIds(), $eInvoice);

		if($cInvoice->empty()) {
			return new \Collection();
		}

		return Invoice::model()
			->select(['id', 'number', 'date'])
			->whereId('IN', $cInvoice)
			->whereNumber('!=', NULL)
			->wherePriceExcludingVat('>=', 0.0)
			->sort(['number' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Si l'avoir d'un abonnement attend encore le numéro de la facture qu'il corrige. La passe génère les deux, et le
	 * prend une fois sa facture numérotée. Un avoir ordinaire n'attend pas : la passe ne reprend pas une facture restée à
	 * générer tout de suite (`Invoice::NOW`), et il attendrait sans fin.
	 */
	public static function isWaitingCorrected(Invoice $eInvoice): bool {

		return (
			$eInvoice->isPassSubscription() and
			$eInvoice->isCreditNote() and
			self::getCorrectedByCreditNote($eInvoice)->contains(fn(Invoice $eInvoiceCorrected) => $eInvoiceCorrected['number'] === NULL)
		);

	}

	public static function getDepositsBySale(Sale $eSale): \Collection {

		return Invoice::model()
			->select(Invoice::getSelection())
			->whereDepositSale($eSale)
			->whereStatus(Invoice::GENERATED)
			->sort([
				'number' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * Combien de factures attendent chaque relance, en une requête : une facture jamais relancée
	 * attend la première, une facture relancée que le critère retient attend la deuxième.
	 *
	 * @return array{first: int, second: int}
	 */
	public static function countReminder(\structure\Structure $eStructure): array {

		$mInvoice = Invoice::model()->whereStructure($eStructure);

		self::applyReminder($mInvoice, $eStructure->conf(Configuration::class));

		$eInvoice = $mInvoice
			->select([
				Invoice::REMINDER_FIRST => new \Sql('COALESCE(SUM(remindedAt IS NULL), 0)', 'int'),
				Invoice::REMINDER_SECOND => new \Sql('COALESCE(SUM(remindedAt IS NOT NULL), 0)', 'int')
			])
			->get();

		return [
			Invoice::REMINDER_FIRST => $eInvoice[Invoice::REMINDER_FIRST],
			Invoice::REMINDER_SECOND => $eInvoice[Invoice::REMINDER_SECOND]
		];

	}

	public static function getLastDate(\structure\Structure $eStructure): ?string {

		return Invoice::model()
			->whereStructure($eStructure)
			->getValue(new \Sql('MAX(date)'));

	}

	public static function getNew(\structure\Structure $eStructure, string $profile): Invoice {

		$lastDate = \selling\InvoiceLib::getLastDate($eStructure);

		$eConfiguration = $eStructure->conf(Configuration::class);

		return new \selling\Invoice([
			'profile' => $profile,
			'structure' => $eStructure,
			'paymentCondition' => $eConfiguration['invoicePaymentCondition'],
			'header' => $eConfiguration['invoiceHeader'],
			'footer' => $eConfiguration['invoiceFooter'],
			'customerElectronicAddress' => NULL,
			'structureElectronicAddress' => NULL,
			'creditNoteOf' => new Invoice(),
			'lastDate' => $lastDate,
			'date' => max(\Clock::date(), $lastDate)
		]);

	}

	public static function getByCustomer(Customer $eCustomer, bool $withDraft = TRUE): \Collection {

		return Invoice::model()
			->select(Invoice::getSelection())
			->whereCustomer($eCustomer)
			->whereStatus('!=', Invoice::DRAFT, if: $withDraft === FALSE)
			->sort(['id' => SORT_DESC])
			->getCollection();

	}

	public static function getByCustomers(\Collection $cCustomer, ?int $limit = NULL, int $offset = 0, bool $withDraft = TRUE): \Collection {

		return Invoice::model()
			->select(Invoice::getSelection())
			->whereCustomer('IN', $cCustomer)
			->whereStatus('!=', Invoice::DRAFT, if: $withDraft === FALSE)
			->sort(['id' => SORT_DESC])
			->getCollection($offset, $limit);

	}

	/**
	 * Le nombre de factures d'un client hors brouillons, par structure.
	 */
	public static function countByCustomers(\Collection $cCustomer): array {

		if($cCustomer->empty()) {
			return [];
		}

		return Invoice::model()
			->select([
				'structure',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereCustomer('IN', $cCustomer)
			->whereStatus('!=', Invoice::DRAFT)
			->group('structure')
			->getCollection()
			->getColumn('count', 'structure');

	}

	public static function existsQualifiedSales(\structure\Structure $eStructure): bool {

		return Sale::model()
			->whereStructure($eStructure)
			->wherePreparationStatus(Sale::DELIVERED)
			->whereProfile('!=', Sale::MARKET)
			->whereMarketParent(NULL)
			->exists();

	}

	/**
	 * Les factures de la structure qui attendent une relance, `REMINDER_FIRST` ou `REMINDER_SECOND`, sur le filtre de
	 * leur tuile (`getFigures()`), toutes pages de la liste comprises. `reminderCollection()` les trie de nouveau une à
	 * une.
	 */
	public static function getForReminder(\structure\Structure $eStructure, string $reminder): \Collection {

		$mInvoice = Invoice::model()->whereStructure($eStructure);
		self::applyReminder($mInvoice, $eStructure->conf(Configuration::class), $reminder);

		return $mInvoice
			->select(Invoice::getSelection())
			->getCollection();

	}

	/**
	 * Un geste de la barre relance une file, `REMINDER_FIRST` ou `REMINDER_SECOND`, et la barre ne poste
	 * que les factures qui l'attendent. Le serveur ne s'y fie pas : une facture a pu être relancée
	 * entre-temps depuis un autre onglet, et le POST se forge. Seules celles qui attendent encore cette
	 * relance partent, les autres sont ignorées, et le geste n'échoue que si aucune ne reste.
	 *
	 * @return \Collection les factures relancées
	 */
	public static function reminderCollection(\structure\Structure $eStructure, \Collection $cInvoice, string $reminder): \Collection {

		// La finale d'un abonnement que ses avoirs couvrent n'attend plus rien, quel que soit l'état de ses règlements
		$cInvoiceCovered = \pass\PaymentLib::getFinalsCovered($cInvoice);

		$cInvoiceReminder = $cInvoice->find(fn(Invoice $eInvoice) => (
			$cInvoiceCovered->offsetExists($eInvoice['id']) === FALSE and
			$eInvoice->getPendingReminder() === $reminder
		));

		if($cInvoiceReminder->empty()) {
			Invoice::fail(match($reminder) {
				Invoice::REMINDER_FIRST => 'noReminderFirst',
				Invoice::REMINDER_SECOND => 'noReminderSecond'
			});
			return $cInvoiceReminder;
		}

		foreach($cInvoiceReminder as $eInvoice) {
			self::reminder($eStructure, $eInvoice);
		}

		return $cInvoiceReminder;

	}

	public static function reminder(\structure\Structure $eStructure, Invoice $eInvoice): void {

		$eStructure->expects([
			'name',
		]);

		if(\structure\StructureLib::checkInstalled($eStructure) === FALSE) {
			return;
		}

		$eInvoice->expects([
			'customer' => ['email']
		]);

		$eCustomer = $eInvoice['customer'];
		$customerEmails = $eCustomer->getDocumentEmails(Pdf::INVOICE);

		if($customerEmails === []) {
			Pdf::fail('noCustomerEmail');
			return;
		}

		$ePdfContent = $eInvoice['content'];

		if(PdfContent::model()
			->select('hash')
			->get($ePdfContent) === FALSE) {
			Invoice::fail('fileEmpty');
			return;
		}

		if($eInvoice->acceptReminder() === FALSE) {
			Invoice::fail('fileAlreadyReminder');
			return;
		}

		// `acceptReminder()` ne lit que la facture, et la finale couverte garde en base l'état de ses règlements
		if(self::isFinalCovered($eInvoice)) {
			Invoice::fail('reminderCovered');
			return;
		}

		$cSale = SaleLib::getByInvoice($eInvoice);

		$isSecond = ($eInvoice['remindedAt'] !== NULL);

		if($isSecond) {

			// La deuxième relance a un texte par défaut pour chaque public, et un professionnel le reçoit
			// sans retomber sur l'e-mail des particuliers.
			$customize = match($eInvoice['taxes']) {
				Invoice::EXCLUDING => \mail\Customize::SALE_REMINDER_SECOND_PRO,
				Invoice::INCLUDING => \mail\Customize::SALE_REMINDER_SECOND_PRIVATE
			};
			$template = \mail\CustomizeLib::getTemplateByStructure($eStructure, $customize);

		} else {

			$template = NULL;

			if($eInvoice['taxes'] === Invoice::EXCLUDING) {
				$customize = \mail\Customize::SALE_REMINDER_PRO;
				$template = \mail\CustomizeLib::getTemplateByStructure($eStructure, $customize);
			}

			if($template === NULL) {
				$customize = \mail\Customize::SALE_REMINDER_PRIVATE;
				$template = \mail\CustomizeLib::getTemplateByStructure($eStructure, $customize);
			}

		}

		$content = new PdfUi()->getReminderMail($eStructure, $eInvoice, $cSale, $customize, $template);

		$pdf = PdfLib::getContentByPdf($ePdfContent);

		// Un message par adresse, pour qu'aucun destinataire ne voie les autres
		foreach($customerEmails as $customerEmail) {

			new \mail\SendLib()
				->setStructure($eStructure)
				->setCustomer($eCustomer)
				->setFromName($eStructure['name'])
				->setTo($customerEmail)
				->setReplyTo($eStructure['legalEmail'])
				->setContent(...$content)
				->addAttachment($pdf, $eInvoice['number'].'.pdf', 'application/pdf')
				->send();

		}

		$property = $isSecond ? 'secondRemindedAt' : 'remindedAt';

		$eInvoice[$property] = \Clock::date();

		Invoice::model()->update($eInvoice, $eInvoice->extracts([$property]));

	}

	public static function createCollection(\Collection $c): void {

		foreach($c as $e) {
			self::create($e);
		}

	}

	public static function create(Invoice $e): void {

		$e->expects([
			'structure',
			'customer' => ['electronicAddress'],
			'customerElectronicAddress',
			'date', 'paymentCondition',
			'status'
		]);

		if($e['status'] === Invoice::GENERATED) {
			throw new \UnsupportedException();
		}

		Invoice::model()->beginTransaction();

			// Une demande de remboursement posée sur un avoir depuis `build()` se relit sous verrou, avant toute autre lecture :
			// `claim()` verrouille l'avoir, l'un attend l'autre. Seul, l'avoir remboursé se facture une fois Stripe d'accord
			if($e['profile'] === Invoice::FINAL) {

				$cSaleInvoiceable = \payment\OnlineRefundLib::excludeRequested($e['cSale'], pendingOnly: ($e['cSale']->count() === 1), lock: TRUE);

				if($cSaleInvoiceable->count() !== $e['cSale']->count()) {
					// Rien n'est écrit : `commit()` ferme ce niveau, quand `rollBack()` déferait aussi la transaction d'un appelant
					Invoice::model()->commit();
					throw new \NotExpectedAction('Stripe refund requested on a sale of the invoice');
				}

			}

			$e['document'] = NULL;

			$e['generation'] = match($e['status']) {
				Invoice::DRAFT => NULL,
				Invoice::CONFIRMED => $e['generation'] ?? Invoice::WAITING,
			};

			$e['createdAt'] = Invoice::model()->now(); // Besoin de la date pour pouvoir envoyer le PDF par e-mail dans la foulée

			$e['nature'] = NULL;
			$e['organic'] = FALSE;
			$e['conversion'] = FALSE;

			switch($e['profile']) {

				case Invoice::FINAL :

					self::createFinal($e);
					break;

				case Invoice::DEPOSIT :
					self::createDeposit($e);
					break;

			}

			if(
				$e['customerElectronicAddress'] !== NULL and
				$e['customer']['electronicAddress'] === NULL
			) {

				$e['customer']['electronicAddress'] = $e['customerElectronicAddress'];
				CustomerLib::update($e['customer'], ['electronicAddress']);

			}

			if($e['structure']->conf(\structure\Feature::class)['hasInvoices'] === FALSE) {

				\structure\FeatureLib::updateFeature($e['structure'], 'hasInvoices', TRUE);

			}

			HistoryLib::createByElement($e, 'invoice-created');

		Invoice::model()->commit();

		if($e['generation'] === Invoice::NOW) {

			$e['customer'] = CustomerLib::getById($e['customer']['id']);
			$e['structure'] = \structure\StructureLib::getById($e['structure']['id']);

			self::generate($e);

		}

	}

	public static function createDeposit(Invoice $e): void {

		$e->expects([
			'depositSale', 'depositPayment', 'creditNoteOf',
		]);

		$eSale = $e['depositSale'];

		if($e['creditNoteOf']->empty()) {
			self::fillDepositForCreate($e, $eSale);
		} else {
			self::fillDepositCreditNoteForCreate($e, $eSale);
		}

		parent::create($e);

		\payment\PaymentTransactionLib::associateDepositInvoice($e);

		SaleLib::secure($eSale);

	}

	/**
	 * L'avoir d'une facture d'acompte, qui rend l'acompte encaissé : une facture d'acompte refuse tout règlement, seul
	 * un avoir qui la cite (`creditNoteOf`, BT-25) porte le remboursement. Le remboursement, de `$ePaymentRefund` (mode
	 * et date), est écrit sur la vente puis repris par l'avoir (`associateDepositInvoice()`), comme l'acompte l'a été.
	 * L'avoir est daté de `$date`, et porte `$comment` en commentaire interne, celui de la page de la facture.
	 *
	 * Sous le verrou de la vente : un acompte n'a qu'un avoir non annulé.
	 */
	public static function createDepositCreditNote(Invoice $eInvoiceDeposit, \payment\Payment $ePaymentRefund, string $date, ?string $comment = NULL): void {

		$eInvoiceDeposit->expects(['structure', 'customer', 'depositSale', 'priceIncludingVat']);
		$ePaymentRefund->expects(['method', 'paidAt']);

		Sale::model()->beginTransaction();

			$eSale = Sale::model()
				->select(Sale::getSelection())
				->whereId($eInvoiceDeposit['depositSale'])
				->getForUpdate();

			$lastDate = self::getLastDate($eInvoiceDeposit['structure']);

			if(
				Invoice::model()
					->whereCreditNoteOf($eInvoiceDeposit)
					->whereStatus('!=', Invoice::CANCELED)
					->exists() or
				($lastDate !== NULL and $date < $lastDate)
			) {
				Sale::model()->commit();
				throw new \NotExpectedAction('Deposit invoice #'.$eInvoiceDeposit['id'].' already credited or dated before the last invoice');
			}

			$ePaymentRefund->merge([
				'structure' => $eInvoiceDeposit['structure'],
				'amountIncludingVat' => -$eInvoiceDeposit['priceIncludingVat'],
				'status' => \payment\Payment::PAID,
			]);

			\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([$ePaymentRefund]));

			$e = self::getNew($eInvoiceDeposit['structure'], Invoice::DEPOSIT)->merge([
				'customer' => CustomerLib::getById($eInvoiceDeposit['customer']['id']),
				'generation' => Invoice::WAITING,
				'depositSale' => $eSale,
				'depositPayment' => $ePaymentRefund,
				'creditNoteOf' => $eInvoiceDeposit,
			]);

			$properties = array_merge(array_values(array_diff(self::getPropertiesCreate()($e), ['header', 'footer'])), ['comment']);

			$fw = new \FailWatch();

			$e->build($properties, [
				'date' => $date,
				'status' => Invoice::CONFIRMED,
				'comment' => $comment,
			]);

			$fw->validate(onKo: fn() => Sale::model()->rollBack());

			self::create($e);

		Sale::model()->commit();

	}

	public static function fillDepositForCreate(Invoice $e, Sale $eSale): void {

		$e['cSale'] = new \Collection([$eSale]);
		$e['sales'] = [$eSale['id']];

		$e['nature'] = $eSale['nature'];

		$e['taxes'] = $eSale['taxes'];
		$e['hasVat'] = $eSale['hasVat'];

		$eSale['cItem'] = \selling\ItemLib::getBySale($eSale);

		self::fillVatMentions($e, new \Collection([$eSale]));


		$ratios = new \preaccounting\RatioTransactionLib($eSale)->filterByPayment($e['depositPayment']);

		$vatByRate = [];

		$priceExcludingVat = 0.0;
		$priceIncludingVat = 0.0;

		// Calcul de la somme de TVA sur les différentes ventes
		$totalVat = 0.0;

		foreach($ratios as ['splitByPayments' => $splitByPayments, 'vatRate' => $vatRate]) {

			[
				'vat' => $vat,
				'amountIncludingVat' => $amountIncludingVat,
				'amountExcludingVat' => $amountExcludingVat
			] = $splitByPayments[$e['depositPayment']['id']];

			$vatByRate[] = [
				'vatRate' => $vatRate,
				'vat' => $vat,
				'amount' => match($e['taxes']) {
					Invoice::INCLUDING => $amountIncludingVat,
					Invoice::EXCLUDING => $amountExcludingVat,
				},
				'amountIncludingVat' => $amountIncludingVat,
				'amountExcludingVat' => $amountExcludingVat
			];

			$totalVat += $vat;
			$priceExcludingVat += $amountExcludingVat;
			$priceIncludingVat += $amountIncludingVat;

		}

		$totalVat = round($totalVat, 2);
		$priceExcludingVat = round($priceExcludingVat, 2);
		$priceIncludingVat = round($priceIncludingVat, 2);

		$e->merge([
			'vatByRate' => $vatByRate,
			'vat' => $totalVat,
			'priceExcludingVat' => $priceExcludingVat,
			'priceIncludingVat' => $priceIncludingVat,
			'netPriceIncludingVat' => $priceIncludingVat,
		]);

	}

	/**
	 * L'avoir d'une facture d'acompte, son miroir négatif : chaque taux, son HT, sa TVA et son TTC de signe contraire,
	 * l'acompte rendu étant celui qui a été facturé (BOI-TVA-DED-40-10-20, § 80). Le règlement de remboursement qu'il
	 * porte n'est pas réparti comme l'acompte par `filterByPayment()` : il rend exactement ce que l'acompte a encaissé.
	 */
	private static function fillDepositCreditNoteForCreate(Invoice $e, Sale $eSale): void {

		$eInvoiceDeposit = Invoice::model()
			->select(['nature', 'taxes', 'hasVat', 'vatByRate', 'vat', 'priceExcludingVat', 'priceIncludingVat', 'mentionAutoliquidation', 'mentionArticle293', 'mentionArticle262', 'mentionArticle259', 'mentionCashChargeability', 'mentionDebitsOption'])
			->whereId($e['creditNoteOf'])
			->get();

		$e['cSale'] = new \Collection([$eSale]);
		$e['sales'] = [$eSale['id']];

		$vatByRate = [];

		foreach($eInvoiceDeposit['vatByRate'] as $rate) {

			foreach(['vat', 'amount', 'amountIncludingVat', 'amountExcludingVat'] as $key) {
				$rate[$key] = -$rate[$key];
			}

			$vatByRate[] = $rate;

		}

		$e->merge([
			'nature' => $eInvoiceDeposit['nature'],
			'taxes' => $eInvoiceDeposit['taxes'],
			'hasVat' => $eInvoiceDeposit['hasVat'],
			'mentionAutoliquidation' => $eInvoiceDeposit['mentionAutoliquidation'],
			'mentionArticle293' => $eInvoiceDeposit['mentionArticle293'],
			'mentionArticle262' => $eInvoiceDeposit['mentionArticle262'],
			'mentionArticle259' => $eInvoiceDeposit['mentionArticle259'],
			'mentionCashChargeability' => $eInvoiceDeposit['mentionCashChargeability'],
			'mentionDebitsOption' => $eInvoiceDeposit['mentionDebitsOption'],
			'vatByRate' => $vatByRate,
			'vat' => -$eInvoiceDeposit['vat'],
			'priceExcludingVat' => -$eInvoiceDeposit['priceExcludingVat'],
			'priceIncludingVat' => -$eInvoiceDeposit['priceIncludingVat'],
			'netPriceIncludingVat' => -$eInvoiceDeposit['priceIncludingVat'],
		]);

	}

	public static function createFinal(Invoice $e): void {

		$e->expects([
			'cSale', 'sales',
		]);

		$cSale = $e['cSale'];

		// On supprime les éventuels brouillons de factures d'acomptes
		self::handleDepositsBeforeCreate($e);

		// Relues ici quel que soit l'appelant : les totaux d'une facture pro sont la somme des lignes telles
		// qu'elles partiront dans la facture électronique
		SaleLib::fillItems($cSale);

		self::fillFinalForCreate($e, $cSale);

		// La vente déjà écrite à l'engagement, seule dans sa facture (`Invoice::sales.accounted`), donne sa pièce à la
		// facture : l'import ne l'écrit pas une seconde fois, et ses règlements se lettrent avec elle. Au livre des
		// recettes la pièce est celle du règlement, qui passe sur la facture avec son empreinte (`associateFinalInvoice()`).
		// Relue sous verrou dans la transaction : un import passé depuis le `build()` a pu la poser
		$e['accountingHash'] = ($cSale->count() === 1) ?
			Sale::model()
				->whereId($cSale->first()['id'])
				->option('for-update')
				->getValue('accountingHash') :
			NULL;

		parent::create($e);

		\payment\PaymentTransactionLib::associateFinalInvoice($e);

		foreach($e['cSale'] as $eSale) {
			SaleLib::associateInvoice($eSale, $e);
		}

		self::handleDepositsAfterCreate($e);

		self::notify('invoiceCreated', $e);

	}

	protected static function handleDepositsAfterCreate(Invoice $e): void {

		Invoice::model()
			->whereId('IN', $e['deposits'])
			->update([
				'depositOf' => $e
			]);

	}

	protected static function handleDepositsBeforeCreate(Invoice $e): void {

		$e->expects(['cSale']);

		$e['deposits'] = [];

		if($e['cSale']->count() > 1) {

			$e['paymentDepositAmount'] = NULL;
			return;

		}

		$depositAmount = 0.0;

		$cInvoiceDeposit = Invoice::model()
			->select(InvoiceElement::getSelection())
			->whereDepositSale('IN', $e['cSale'])
			->whereStatus('!=', Invoice::CANCELED)
			->getCollection();

		foreach($cInvoiceDeposit as $eInvoiceDeposit) {

			if($eInvoiceDeposit['status'] === Invoice::CONFIRMED) {
				throw new \UnsupportedException();
			}

			// On supprime les factures en brouillon, sauf celles d'un abonnement, qui ne s'effacent jamais
			// (`generateFail()` ne les remet pas au brouillon)
			if($eInvoiceDeposit['status'] === Invoice::DRAFT) {

				if($e['cSale']->first()->isPassSubscription()) {
					throw new \UnsupportedException();
				}

				self::delete($eInvoiceDeposit);

			} else {

				$e['deposits'][] = $eInvoiceDeposit['id'];
				$depositAmount = round($depositAmount + $eInvoiceDeposit['priceIncludingVat'], 2);

				self::close($eInvoiceDeposit);

			}

		}

		if($e['deposits']) {
			$e['paymentDepositAmount'] = $depositAmount;
		} else {
			$e['paymentDepositAmount'] = NULL;
		}

	}

	public static function fillFinalForCreate(Invoice $e, \Collection $cSale): void {

		$e->expects([
			'deposits',
			'paymentDepositAmount',
			'customer' => ['type'],
		]);

		$e['taxes'] = $cSale->first()['taxes'];
		$e['hasVat'] = $cSale->first()['hasVat'];

		self::fillVatMentions($e, $cSale);

		foreach($cSale as $eSale) {

			if($eSale['organic']) {
				$e['organic'] = TRUE;
			}

			if($eSale['conversion']) {
				$e['conversion'] = TRUE;
			}

			if($eSale['nature'] === Sale::GOOD) {
				$e['nature'] = ($e['nature'] === Sale::SERVICE) ? Invoice::MIXED : Invoice::GOOD;
			} else if($eSale['nature'] === Sale::SERVICE) {
				$e['nature'] = ($e['nature'] === Sale::GOOD) ? Invoice::MIXED : Invoice::SERVICE;
			} else {
				$e['nature'] = Invoice::MIXED;
			}

			\payment\LinkLib::deleteByElement($eSale);

		}

		// La vente d'un abonnement, seule dans sa facture, partage elle-même sa base et sa taxe, quel que soit le client :
		// ses avoirs prennent chacun celles de leur cumul, et ensemble celles de la souscription
		// (`\pass\PassLib::getCreditNoteVat()`). Recalculée sur son seul montant ou sur ses lignes, la taxe d'un avoir ne
		// fermerait plus celle de la facture qu'il corrige
		if(
			$cSale->count() === 1 and
			$cSale->first()['pass']->notEmpty()
		) {
			$e->merge(self::getTotalsBySale($cSale->first()));
		} else {
			$e->merge(match($e['customer']['type']) {
				Customer::PRO => self::getTotalsByLines($cSale, $e['taxes']),
				Customer::PRIVATE => self::getTotalsBySales($cSale, $e['taxes']),
			});
		}

		if($e['paymentDepositAmount'] !== NULL) {
			$e['netPriceIncludingVat'] = round($e['priceIncludingVat'] - $e['paymentDepositAmount'], 2);
		} else {
			$e['netPriceIncludingVat'] = $e['priceIncludingVat'];
		}

	}

	/**
	 * Les totaux d'une facture adressée à un professionnel, calculés comme EN 16931 les recalcule à la réception
	 * de la facture électronique : la base de chaque taux est la somme des montants hors taxes des lignes,
	 * arrondis au centime comme ils partent (BT-131, BR-S-08), la TVA est cette base multipliée par le taux puis
	 * arrondie (BR-S-09), le total toutes taxes comprises est la base augmentée de la TVA (BR-CO-15). Une
	 * facture saisie toutes taxes comprises peut ainsi s'écarter d'un centime de la somme de ses ventes : la
	 * plateforme refuse toute autre arithmétique (décidé le 2026-10-30).
	 */
	public static function getTotalsByLines(\Collection $cSale, string $taxes): array {

		$bases = [];

		foreach($cSale as $eSale) {

			$eSale->expects(['cItem']);

			foreach($eSale['cItem'] as $eItem) {
				$bases[(string)$eItem['vatRate']] ??= 0.0;
				$bases[(string)$eItem['vatRate']] += round($eItem['netPriceExcludingVat'], 2);
			}

		}

		$vatByRate = [];
		$totalVat = 0.0;
		$priceExcludingVat = 0.0;

		foreach($bases as $vatRate => $base) {

			$base = round($base, 2);
			$vat = round($base * (float)$vatRate / 100, 2);

			$vatByRate[] = [
				'vatRate' => (float)$vatRate,
				'amount' => match($taxes) {
					Invoice::INCLUDING => round($base + $vat, 2),
					Invoice::EXCLUDING => $base,
				},
				'vat' => $vat
			];

			$totalVat += $vat;
			$priceExcludingVat += $base;

		}

		$totalVat = round($totalVat, 2);
		$priceExcludingVat = round($priceExcludingVat, 2);

		return [
			'vatByRate' => $vatByRate,
			'vat' => $totalVat,
			'priceExcludingVat' => $priceExcludingVat,
			'priceIncludingVat' => round($priceExcludingVat + $totalVat, 2),
		];

	}

	// Les totaux d'une facture d'une seule vente, ceux que la vente porte, taux par taux
	private static function getTotalsBySale(Sale $eSale): array {

		return [
			'vatByRate' => array_map(fn(array $vatByRate) => [
				'vatRate' => $vatByRate['vatRate'],
				'amount' => $vatByRate['amount'],
				'vat' => $vatByRate['vat'],
			], $eSale['vatByRate']),
			'vat' => $eSale['vat'],
			'priceExcludingVat' => $eSale['priceExcludingVat'],
			'priceIncludingVat' => $eSale['priceIncludingVat'],
		];

	}

	/**
	 * Les totaux d'une facture adressée à un particulier, qui ne part sur aucune plateforme : le total toutes
	 * taxes comprises d'une saisie toutes taxes comprises reste celui des ventes, que le client a souvent déjà
	 * réglées.
	 */
	private static function getTotalsBySales(\Collection $cSale, string $taxes): array {

		$vatByRate = [];
		$rates = [];

		$priceExcludingVat = 0.0;
		$priceIncludingVat = 0.0;

		foreach($cSale as $eSale) {

			if($eSale['vatByRate']) {

				foreach($eSale['vatByRate'] as ['vatRate' => $vatRate, 'amount' => $amount]) {

					if(array_key_exists((string)$vatRate, $rates) === FALSE) {
						$rates[(string)$vatRate] = count($vatByRate);
					}

					$key = $rates[(string)$vatRate];

					$vatByRate[$key] ??= [
						'vatRate' => $vatRate,
						'amount' => 0.0
					];

					$vatByRate[$key]['amount'] += $amount;

				}

			}

			$priceExcludingVat += $eSale['priceExcludingVat'];
			$priceIncludingVat += $eSale['priceIncludingVat'];

		}

		$totalVat = 0.0;

		array_walk($vatByRate, function(&$entry) use($taxes, &$totalVat) {

			$entry['amount'] = round($entry['amount'], 2);

			$entry['vat'] = match($taxes) {
				Invoice::INCLUDING => \util\AmountUi::vatFromIncluding($entry['amount'], $entry['vatRate']),
				Invoice::EXCLUDING => \util\AmountUi::vatFromExcluding($entry['amount'], $entry['vatRate']),
			};

			$totalVat += $entry['vat'];

		});

		$totalVat = round($totalVat, 2);

		return [
			'vatByRate' => $vatByRate,
			'vat' => $totalVat,
			'priceExcludingVat' => match($taxes) {
				Invoice::INCLUDING => $priceIncludingVat - $totalVat,
				Invoice::EXCLUDING => $priceExcludingVat,
			},
			'priceIncludingVat' => match($taxes) {
				Invoice::INCLUDING => $priceIncludingVat,
				Invoice::EXCLUDING => $priceExcludingVat + $totalVat,
			},
		];

	}

	protected static function fillVatMentions(Invoice $e, \Collection $cSale): void {

		if($e['hasVat'] === FALSE) {

			$e['mentionArticle293'] = $e['structure']->conf(Configuration::class)['invoiceVatArticle293'];

			if($e['mentionArticle293'] === FALSE) {

				$cItem = new \Collection();

				foreach($cSale as $eSale) {
					$cItem->mergeCollection($eSale['cItem']);
				}

				$e['mentionAutoliquidation'] = $cItem->contains(fn($eItem) => in_array($eItem['vatCode'], [Item::AE, Item::K]));

				$e['mentionArticle262'] = $cItem->contains(fn($eItem) => (
					$eItem['vatCode'] === Item::G and
					in_array($eItem['nature'], [Item::GOOD, Item::SILENT])
				));

				$e['mentionArticle259'] = $cItem->contains(fn($eItem) => (
					$eItem['vatCode'] === Item::G and
					in_array($eItem['nature'], [Item::SERVICE])
				));

			}

			$e['mentionDebitsOption'] = FALSE;

		} else {
			$e['mentionCashChargeability'] = self::isCashChargeable($e, $cSale);
			$e['mentionDebitsOption'] = self::isDebitsOption($e, $cSale);
		}

	}

	protected static function isCashChargeable(Invoice $e, \Collection $cSale): bool {

		// Les exercices et les comptes se lisent dans la base de la structure, que seule la structure connectée ouvre, et Structure::getConnected() lève une exception sans elle ; sans comptabilité, aucun exercice ne dit le régime
		if(
			\structure\Structure::isConnected($e['structure']) === FALSE or
			$e['structure']->hasAccounting() === FALSE
		) {
			return FALSE;
		}

		$eStructure = \structure\Structure::getConnected();

		if(
			\account\Account::isAncillaryWritable() === FALSE or
			$eStructure->conf(\account\Configuration::class)['ancillaryTaxOfficeInformedAt'] === NULL
		) {
			return FALSE;
		}

		// Le régime et les catégories des comptes se lisent sur le même exercice, celui dont la facture suit le
		// régime de TVA (`getFinancialYearForVat()`)
		$eFinancialYear = self::getFinancialYearForVat($e['date'], \financialYear\FinancialYearLib::getAll());

		if(
			$eFinancialYear->empty() or
			$eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']) !== \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE
		) {
			return FALSE;
		}

		$classesByCategory = \account\AccountLib::getClassesByIncomeCategory($eFinancialYear);

		$classes = array_merge(
			$classesByCategory[\account\Account::COMMERCIAL_SALES] ?? [],
			$classesByCategory[\account\Account::COMMERCIAL_FURNISHED] ?? [],
			$classesByCategory[\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED] ?? [],
			$classesByCategory[\account\Account::COMMERCIAL_SERVICES] ?? [],
		);

		if($classes === []) {
			return FALSE;
		}

		// Un article d'abonnement se juge sur le compte de chacun de ses produits (`Item::getAccountShares()`) : la facture
		// vend chacun d'eux (BOI-TVA-SECT-80-10-20-30, § 310)
		foreach($cSale as $eSale) {

			if($eSale['cItem']->contains(fn($eItem) => (
				$eItem['nature'] === Item::GOOD and
				array_any($eItem->getAccountShares(1.0), fn(array $share) => in_array($share[0], $classes, TRUE))
			))) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Ce que `isDebitsOptionMentioned()` lit hors de la facture : l'option déclarée par la structure, le
	 * régime de TVA à la date de la facture (`getVatSystemAt()`) et la présence d'un service parmi ses lignes.
	 */
	protected static function isDebitsOption(Invoice $e, \Collection $cSale): bool {

		// Le régime se lit dans la base de la structure, que seule la structure connectée ouvre : sans elle, ou sans
		// comptabilité, il n'est pas connu
		if(
			\structure\Structure::isConnected($e['structure']) and
			$e['structure']->hasAccounting()
		) {
			$vatSystem = self::getVatSystemAt($e['date'], \financialYear\FinancialYearLib::getAll());
		} else {
			$vatSystem = NULL;
		}

		$hasService = $cSale->contains(fn($eSale) => $eSale['cItem']->contains(fn($eItem) => $eItem['nature'] === Item::SERVICE));

		return self::isDebitsOptionMentioned($e['structure']->conf()['vatDebitsOption'], $vatSystem, $hasService);

	}

	/**
	 * Le régime de TVA à une date : celui de l'exercice que rend `getFinancialYearForVat()`, ou celui que son
	 * régime fiscal propose tant qu'il ne l'a pas déclaré (`FinancialYear::getVatSystemOrProposed()`).
	 *
	 * NULL quand aucun exercice ne commence avant la date, et quand le régime fiscal de l'exercice retenu ne
	 * propose pas de régime de TVA.
	 */
	public static function getVatSystemAt(string $date, \Collection $cFinancialYear): ?string {

		$eFinancialYear = self::getFinancialYearForVat($date, $cFinancialYear);

		if($eFinancialYear->empty()) {
			return NULL;
		}

		return $eFinancialYear->getVatSystemOrProposed($eFinancialYear['vatFrequency']);

	}

	/**
	 * L'exercice dont une facture suit le régime de TVA : le dernier qui commence le jour de sa date ou avant,
	 * qu'il la couvre ou non. Une facture se crée souvent avant l'exercice qui la portera, et elle se tient alors
	 * au régime du dernier exercice connu, qui reste le sien tant que la structure n'en a pas déclaré d'autre
	 * (décidé le 2026-11-05). `FinancialYearLib::getFinancialYearForDateOrLast()` ne convient pas : une date
	 * tombée entre deux exercices y prend le dernier exercice plutôt que celui qui la précède, et une date
	 * antérieure au premier exercice y prend un régime que la structure n'avait pas encore.
	 *
	 * Vide quand aucun exercice ne commence avant la date.
	 */
	public static function getFinancialYearForVat(string $date, \Collection $cFinancialYear): \financialYear\FinancialYear {

		$eFinancialYearLast = new \financialYear\FinancialYear();

		foreach($cFinancialYear as $eFinancialYear) {

			if(
				$eFinancialYear['startDate'] <= $date and
				($eFinancialYearLast->empty() or $eFinancialYear['startDate'] > $eFinancialYearLast['startDate'])
			) {
				$eFinancialYearLast = $eFinancialYear;
			}

		}

		return $eFinancialYearLast;

	}

	/**
	 * La mention « Option pour le paiement de la TVA d'après les débits » et le code BT-8 de la facture
	 * électronique (3 en UBL, 5 en CII), que le PDF, l'UBL et le Factur-X lisent sur la facture. Le code
	 * se pose une fois par document : il ne distingue pas les lignes d'une même facture.
	 *
	 * Avec l'option, il vaut pour toute facture du régime général, biens seuls compris (règle G1.43 de
	 * l'annexe 7 des spécifications externes DGFiP, « l'option [...] l'emporte sur l'ensemble des
	 * factures émises »). Au régime simplifié agricole, la TVA des ventes est exigible à l'encaissement
	 * (CGI 298 bis, I, 2°), et l'option n'y a de prise que sur les prestations de services, que le 4° du
	 * même article laisse au droit commun (CGI 269, 2, c) : le code ne s'y pose que si un service figure.
	 *
	 * Le service l'emporte sur la mention des encaissements (décidé le 2026-11-05) : sur une facture qui
	 * porte des biens exigibles à l'encaissement et un service, chaque mention vaut pour sa part, et celle
	 * de l'option est due par le prestataire qui a opté (article 242 nonies A de l'annexe II au CGI,
	 * 11° bis), sans exception pour une facture mixte. La mention des encaissements n'a donc pas à entrer
	 * dans la décision : elle n'existe qu'au régime simplifié agricole, où la présence d'un service décide
	 * déjà.
	 *
	 * Un régime inconnu se lit comme le régime général : facture créée sans la structure connectée, structure
	 * sans comptabilité, date antérieure à tout exercice, ou exercice dont ni le régime de TVA ni le régime
	 * fiscal ne le disent (`getVatSystemAt()`).
	 */
	public static function isDebitsOptionMentioned(bool $vatDebitsOption, ?string $vatSystem, bool $hasService): bool {

		if($vatDebitsOption === FALSE) {
			return FALSE;
		}

		if($vatSystem === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE) {
			return $hasService;
		}

		return TRUE;

	}

	public static function updateEmailed(Invoice $e): bool {

		Invoice::model()->beginTransaction();

			if(
				Invoice::model()
					->whereStatus(Invoice::GENERATED)
					->update($e, [
						'emailedAt' => new \Sql('NOW()')
					]) === 0
			) {

				Invoice::model()->commit();
				return FALSE;

			}

			self::close($e);

		Invoice::model()->commit();

		return TRUE;

	}

	/**
	 * La date et l'échéance ne sont pas reprises : le formulaire les recalcule selon la règle de la structure,
	 * qui a donné celles de la facture annulée. Les conditions de paiement reprises restent celles du vendeur, sur un
	 * avoir aussi, ce que le formulaire lit dans `eInvoiceCanceled`.
	 */
	public static function prepareFromCanceled(Invoice $e, Invoice $eInvoiceCanceled): void {

		$e['paymentCondition'] = $eInvoiceCanceled['paymentCondition'];
		$e['header'] = $eInvoiceCanceled['header'];
		$e['footer'] = $eInvoiceCanceled['footer'];
		$e['eInvoiceCanceled'] = $eInvoiceCanceled;

	}

	public static function updateStatus(Invoice $e, string $newStatus): void {

		self::updateStatusCollection(new \Collection([$e['id'] => $e]), $newStatus);

	}

	/**
	 * Une facture en attente au TPE ne s'annule pas, et elle fait refuser tout le lot : les autres factures restent
	 * telles que l'écran les montre, et le vendeur renvoie le même lot sans celle que le refus nomme.
	 */
	public static function updateStatusCollection(\Collection $c, string $newStatus): void {

		Invoice::model()->beginTransaction();

			$refused = FALSE;

			if($newStatus === Invoice::CANCELED) {
				foreach($c as $e) {
					// Le trop-perçu versé en cagnotte se reprend avec l'annulation, ou la refuse
					if(
						\payment\TerminalLib::checkNotSentByElement($e) === FALSE or
						\payment\OverpaidLib::checkCancel($e) === FALSE
					) {
						$refused = TRUE;
					}
				}
			}

			if($refused === FALSE) {

				foreach($c as $e) {

					if($e['status'] === $newStatus) {
						continue;
					}

					if($newStatus === Invoice::CANCELED) {
						\payment\OverpaidLib::cancel($e);
					}

					$e['oldStatus'] = $e['status'];
					$e['status'] = $newStatus;

					self::update($e, ['status']);

				}

			}

		Invoice::model()->commit();

	}

	/**
	 * Pose sur cette facture le lien vers le groupe d'écritures qui vient de l'importer à l'engagement,
	 * la pièce de la facture à sa date ; ses règlements gardent leur propre empreinte.
	 *
	 * Le retour en arrière ne passe pas par ici : c'est OperationLib::replaceAccountingHash() qui
	 * dénoue les sept tables d'un même geste quand le groupe disparaît. N'emprunte pas update(), qui
	 * arbitre le statut et la génération, deux règles qu'un marqueur de suivi ne met pas en jeu.
	 */
	public static function updateAccountingHash(Invoice $e, string $hash): void {

		$e['accountingHash'] = $hash;

		Invoice::model()
			->select(['accountingHash'])
			->update($e);

		HistoryLib::createByElement($e, 'invoice-accounted');

	}

	public static function update(Invoice $e, array $properties): void {

		Invoice::model()->beginTransaction();

			if(in_array('status', $properties)) {

				$e->expects(['oldStatus']);

				if($e['status'] !== $e['oldStatus']) {

					if($e['status'] === Invoice::CONFIRMED) {
						$e['generation'] = Invoice::WAITING;
						$properties[] = 'generation';
					}

				} else {
					array_delete($properties, 'status');
				}

			}

			parent::update($e, $properties);

			if(in_array('status', $properties)) {

				switch($e['status']) {

					case Invoice::CANCELED :

						self::dissociateThirdParty($e);

						\payment\LinkLib::deleteByElement($e);

						self::notify('invoiceCanceled', $e);

						HistoryLib::createByElement($e, 'invoice-canceled');

						break;

				}

				if($e['profile'] === Invoice::DEPOSIT) {
					SaleLib::recalculateDeposit($e['depositSale']);
				}

			}

		Invoice::model()->commit();

	}

	public static function dissociateThirdParty(Invoice $e): void {

		switch($e['profile']) {

			case Invoice::FINAL :
				SaleLib::dissociateInvoice($e);
				\payment\PaymentTransactionLib::dissociateFinalInvoice($e);
				break;

			case Invoice::DEPOSIT :
				\payment\PaymentTransactionLib::dissociateDepositInvoice($e);
				break;

		}

	}

	public static function close(Invoice $eInvoice): void {

		$eInvoice->expects(['closed']);

		if($eInvoice['closed']) {
			return;
		}

		$eInvoice['closed'] = TRUE;
		$eInvoice['closedAt'] = Invoice::model()->now();
		$eInvoice['closedBy'] = \user\ConnectionLib::getOnline();

		Invoice::model()
			->select(['closed', 'closedAt', 'closedBy'])
			->whereClosed(FALSE)
			->update($eInvoice);

	}

	public static function regenerate(Invoice $e): void {

		$affected = Invoice::model()
			->whereGeneration('IN', [Invoice::FAIL, Invoice::SUCCESS])
			->update($e, [
				'generation' => Invoice::NOW
			]);

		if($affected) {
			self::generate($e);
		}

	}

	public static function generateWaiting() {

		// Seule la liste se lit sur tout le parc, et chaque facture se relit puis se génère sous sa structure
		// (`runInStructure()`). La structure s'ouvre migrée, la génération lisant sa base de structure
		// (`updateElectronicAddresses()`)
		$cInvoiceWaiting = Invoice::model()
			->select(['id', 'structure' => ['id', 'version']])
			->whereGeneration(Invoice::WAITING)
			->getCollection();

		// Une facture qui échoue ne prive pas les suivantes de leur tour, ni une structure dont la base attend une
		// migration jouée ailleurs (`MigrateLib::live()`, appelée à l'ouverture)
		foreach($cInvoiceWaiting as $eInvoiceWaiting) {

			try {

				\structure\StructureLib::runInStructure($eInvoiceWaiting['structure'], migrate: TRUE, closure: fn() => self::generateWaitingOne($eInvoiceWaiting));

			}
			catch(\Throwable $exception) {

				// Une transaction laissée ouverte par l'échec engloberait les factures suivantes
				Invoice::model()->rollBack();

				// L'échec peut aussi venir de la facture finale que la génération d'un acompte crée (`generate()`)
				trigger_error('Invoice #'.$eInvoiceWaiting['id'].' not generated, or its final invoice not created: '.$exception->getMessage(), E_USER_WARNING);

			}

		}

	}

	/**
	 * Le tour d'une facture en attente, sous sa structure. L'avoir d'un abonnement dont la facture n'a pas encore son
	 * numéro reste en attente, et la passe suivante le reprend (`isWaitingCorrected()`).
	 */
	public static function generateWaitingOne(Invoice $eInvoiceWaiting): void {

		$eInvoice = Invoice::model()
			->select(Invoice::getSelection())
			->whereGeneration(Invoice::WAITING)
			->whereId($eInvoiceWaiting['id'])
			->get();

		if(
			$eInvoice->empty() or
			self::isWaitingCorrected($eInvoice)
		) {
			return;
		}

		$eInvoice['cSale'] = SaleLib::getByIds($eInvoice['sales']);

		self::generate($eInvoice);

	}

	public static function generateFail() {

		// Si la génération dure depuis plus d'une heure c'est que ça a planté
		$cInvoice = Invoice::model()
			->select(['id', 'structure'])
			->whereStatus(Invoice::CONFIRMED)
			->whereGeneration(Invoice::PROCESSING)
			->whereGenerationAt('<', new \Sql('NOW() - INTERVAL 1 HOUR'))
			->getCollection();

		foreach($cInvoice as $eInvoice) {

			\structure\StructureLib::runInStructure($eInvoice['structure'], migrate: FALSE, closure: function() use($eInvoice) {

				$eInvoice = Invoice::model()
					->select(Invoice::getSelection())
					->whereStatus(Invoice::CONFIRMED)
					->whereGeneration(Invoice::PROCESSING)
					->whereId($eInvoice['id'])
					->get();

				if($eInvoice->empty()) {
					return;
				}

				self::failGeneration($eInvoice);

				// Remise en attente, elle ne montre pas son échec, et l'avoir qui la corrige attend avec elle. Une génération
				// n'arrive ici qu'après une heure : le message ne se répète pas plus vite
				if($eInvoice->isPassSubscription()) {
					trigger_error('Invoice #'.$eInvoice['id'].' of a subscription still processing after one hour, back to waiting', E_USER_WARNING);
				}

			});

		}

	}

	/**
	 * Une facture d'abonnement repart en attente, et la passe la génère de nouveau : au brouillon, la facture finale
	 * effacerait l'acompte que son règlement porte (`handleDepositsBeforeCreate()`). Les autres reviennent au brouillon,
	 * d'où « Valider » les remet en génération.
	 */
	public static function failGeneration(Invoice $e): void {

		if($e->isPassSubscription()) {

			Invoice::model()->update($e, [
				'generation' => Invoice::WAITING
			]);

		} else {

			Invoice::model()->update($e, [
				'generation' => Invoice::FAIL,
				'status' => Invoice::DRAFT
			]);

		}

	}

	public static function generate(Invoice $e): void {

		$e->expects([
			'cSale'
		]);

		$e->merge([
			'createdAt' => Invoice::model()->now(),
			'emailedAt' => NULL
		]);

		if(Invoice::model()
			->whereGeneration('IN', [Invoice::NOW, Invoice::WAITING])
			->update($e, [
				'generation' => Invoice::PROCESSING,
				'generationAt' => \Clock::datetime()
			]) === 0) {
			return;
		}

		self::associateDocument($e);
		self::updateElectronicAddresses($e);

		$ePdfContent = \selling\PdfLib::generateDocument(InvoicingLib::buildFacturx($e, self::build($e)));

		Invoice::model()->beginTransaction();

			$e['customer'] = CustomerLib::getById($e['customer']['id']);
			$e['content'] = $ePdfContent;

			$e['oldStatus'] = $e['status'];
			$e['status'] = Invoice::GENERATED;

			$e['generation'] = Invoice::SUCCESS;

			self::update($e, ['content', 'createdAt', 'emailedAt', 'status', 'generation']);

		Invoice::model()->commit();

		// La facture finale d'une souscription attend que ses acomptes soient générés (`\pass\PassLib::invoiceOnPayment()`).
		// Une facture générée depuis `create()` porte les seules propriétés de sa création, où une facture de vente n'a pas
		// de `depositSale`
		if(($e['depositSale'] ?? new Sale())->notEmpty()) {
			\pass\PassLib::invoiceAfterDeposit($e['depositSale']);
		}

	}

	/**
	 * Les adresses se figent sur la facture à sa génération : le PDF, son XML Factur-X et l'envoi à la
	 * plateforme lisent ensuite les mêmes valeurs, sans rouvrir la base de la structure, où vivent
	 * l'adresse PDP par défaut et le tiers, ni rappeler l'annuaire.
	 */
	public static function updateElectronicAddresses(Invoice $e): void {

		$e->expects(['structure' => ['version']]);

		if($e['structure']->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($e['structure']);

		$eInvoice = self::getById($e['id'], [
			'id', 'structure', 'customerElectronicAddress', 'structureElectronicAddress',
			'customer' => ['siret', 'electronicAddress', 'thirdParty' => \thirdParty\ThirdPartyElement::getSelection()]
		]);

		$properties = [];

		if($eInvoice['customerElectronicAddress'] === NULL) {
			$eInvoice['customerElectronicAddress'] = $eInvoice->getCustomerElectronicAddress();
			$properties[] = 'customerElectronicAddress';
		}

		if($eInvoice['structureElectronicAddress'] === NULL) {
			$eInvoice['structureElectronicAddress'] = $eInvoice->getStructureElectronicAddress() ?: NULL;
			$properties[] = 'structureElectronicAddress';
		}

		if($properties) {
			Invoice::model()
				->select($properties)
				->update($eInvoice);
		}

	}

	public static function build(Invoice $e): string {

		return PdfLib::build('/selling/pdf:getInvoice?id='.$e['id']);

	}

	/**
	 * Les PDF de factures déjà générées, réunis dans un fichier .zip dont le chemin est rendu. Les PDF y sont copiés depuis
	 * le stockage sans passer par la mémoire, chacun sous le nom que `$names` donne à sa facture par son id. Rend NULL sur
	 * un refus, posé par `Invoice::fail()`.
	 */
	public static function buildZip(\Collection $cInvoice, array $names): ?string {

		if($cInvoice->count() > SellingSetting::INVOICE_DOWNLOAD) {
			Invoice::fail('invoices.download');
			return NULL;
		}

		$cPdfContent = PdfContent::model()
			->select(['id', 'hash'])
			->whereId('IN', $cInvoice->getColumnCollection('content')->getIds())
			->getCollection(index: 'id');

		$files = [];

		foreach($cInvoice as $eInvoice) {

			$hash = $cPdfContent[$eInvoice['content']['id']]['hash'];
			$path = ($hash === NULL) ? NULL : \storage\DriverLib::directory().'/'.new \media\PdfContentUi()->getBasenameByHash($hash);

			if($path === NULL or is_file($path) === FALSE) {
				Invoice::fail('pdfMissing', [$eInvoice]);
				return NULL;
			}

			// Le nom vient du client, que la structure saisit : un séparateur y ferait un dossier, un `..` en sortirait à
			// l'extraction, un octet nul arrête PharData, et l'extracteur de Windows refuse `:*?"<>|`. Deux factures d'un
			// même nom ne s'écrasent pas.
			$name = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]/', '-', $names[$eInvoice['id']]);

			if(isset($files[$name])) {
				$name = substr($name, 0, -4).'-'.$eInvoice['id'].'.pdf';
			}

			$files[$name] = $path;

		}

		// PharData n'écrit qu'un nom en .zip : même réservation et même effacement que `ArchiveLib::buildZip()`
		$base = tempnam(sys_get_temp_dir(), 'selling-invoice');
		$file = $base.'.zip';

		register_shutdown_function(function() use($base, $file) {

			foreach([$base, $file] as $path) {
				if(is_file($path)) {
					unlink($path);
				}
			}

		});

		$umask = umask(0077);

		try {

			$archive = new \PharData($file);
			$archive->startBuffering();

			foreach($files as $name => $path) {
				$archive->addFile($path, $name);
			}

			$archive->stopBuffering();

			unset($archive);

		} finally {
			umask($umask);
		}

		return $file;

	}

	public static function associateInvoicing(\invoicing\Invoicing $eInvoicing): void {

		$eInvoicing->expects(['invoice']);

		$eInvoice = $eInvoicing['invoice'];

		if($eInvoice->empty()) {
			return;
		}

		Invoice::model()->update($eInvoice, [
			'invoicing' => $eInvoicing
		]);

		self::close($eInvoice);

	}

	public static function associateDocument(Invoice $eInvoice): void {

		Invoice::model()->beginTransaction();

			Invoice::model()
				->select('document')
				->get($eInvoice);

			if($eInvoice['document'] === NULL) {

				$eInvoice['document'] = ConfigurationLib::getNextDocumentInvoices($eInvoice['structure']);
				$eInvoice['number'] = $eInvoice->calculateNumber($eInvoice['structure']);

				Invoice::model()
					->select('document', 'number')
					->update($eInvoice);

			}

		Invoice::model()->commit();

	}

	public static function buildCollectionForInvoice(\structure\Structure $eStructure, Invoice $eInvoiceBase, array $sales): \Collection {

		$cInvoice = new \Collection();

		$structureElectronicAddress = NULL;

		if(
			Invoice::isElectronicAddressMandatory() and
			$eStructure->isFrance()
		) {

			if($eStructure->conf(\structure\Feature::class)['hasPdp']) {
				\structure\StructureLib::connectDatabase($eStructure);
			}

			$structureElectronicAddress = new Invoice(['structureElectronicAddress' => NULL, 'structure' => $eStructure])->getStructureElectronicAddress();

		}

		foreach($sales as $list) {

			$ids = explode(',', $list);

			// Get customer based on the first ID
			// Une vente d'une autre structure se refuse comme introuvable, comme une vente sans client
			$eCustomer = Sale::model()
				->select([
					'customer' => CustomerElement::getSelection()
				])
				->whereId(first($ids))
				->whereStructure($eStructure)
				->getValue('customer', new Customer())
				->validate('acceptInvoice');

			$eCustomer->validateInvoiceErrors();

			$fw = new \FailWatch();

			foreach($eCustomer->getElectronicInvoiceErrors($eStructure) as $error) {
				\Fail::log($error, [$eCustomer]);
			}

			if($structureElectronicAddress === '' and $eCustomer->isElectronicInvoicing($eStructure)) {
				Invoice::fail('structureElectronicAddress.empty');
			}

			$fw->validate();

			$eInvoice = (clone $eInvoiceBase);
			$eInvoice['customer'] = $eCustomer;
			$eInvoice['structure'] = $eStructure;
			$eInvoice['profile'] = Invoice::FINAL;
			$eInvoice['customerElectronicAddress'] = NULL;
			$eInvoice['structureElectronicAddress'] = NULL;

			$eInvoice->build(['sales'], ['sales' => $ids]);

			// L'échéance du formulaire est commune à toutes les factures du mois et vise les factures ordinaires : une facture
			// d'avoir, qui ne demande aucun règlement, part sans échéance, même saisie (décidé le 2026-11-30). L'échéance n'est
			// pas reconstruite avec les ventes : l'étape `dueDate.credit` refuserait l'échéance vide d'une facture ordinaire,
			// que la facturation mensuelle accepte. Les conditions de paiement, communes elles aussi, suivent la même règle
			// (décidé le 2026-12-10)
			if($eInvoice['cSale']->sum('priceExcludingVat') < 0) {
				$eInvoice['dueDate'] = NULL;
				$eInvoice['paymentCondition'] = NULL;
			}

			$cInvoice[] = $eInvoice;

		}

		return $cInvoice;

	}

	public static function delete(Invoice $e): void {

		$e->expects(['id']);

		Invoice::model()->beginTransaction();

			if(Invoice::model()
				->select(['profile', 'structure', 'content', 'sales'])
				->get($e)) {

				if($e->acceptDelete() === FALSE) {
					throw new \UnsupportedException();
				}

				if($e['content']->notEmpty()) {
					PdfContent::model()->delete($e['content']);
				}

				self::dissociateThirdParty($e);

				if($e['profile'] === Invoice::DEPOSIT) {
					SaleLib::recalculateDeposit($e['depositSale']);
				}

				self::notify('invoiceDeleted', $e);

				Invoice::model()->delete($e);

			}

		Invoice::model()->commit();

	}

	public static function deleteCollection(\Collection $cInvoice): void {

		foreach($cInvoice as $eInvoice) {
			self::delete($eInvoice);
		}

	}

	public static function sendInvoicingCollection(\Collection $cInvoice): void {

		$eStructure = $cInvoice->first()['structure'];

		if(\structure\StructureLib::checkInstalled($eStructure) === FALSE) {
			return;
		}

		// La connexion à la plateforme est celle de la structure ouverte
		\structure\StructureLib::connectDatabase($eStructure);

		if(\invoicing\PlatformLib::isConnected() === FALSE) {
			\Fail::log('invoicing\Event::expiredSend');
			return;
		}

		\invoicing\PlatformLib::checkAddresses();

		// On resynchronise les factures AVANT (au cas où une ait été envoyée depuis la plateforme), en attendant les webhook
		\invoicing\PlatformLib::synchronize($eStructure, TRUE);

		foreach($cInvoice as $eInvoice) {

			// Même règle que doSendInvoicing : sans elle, l'envoi groupé ouvrait Chorus Pro alors que
			// l'envoi unitaire le refuse. Les autres factures du lot partent quand même.
			if(\invoicing\PlatformLib::isPublicBeforeOpening($eInvoice->getCustomerElectronicAddress())) {
				\Fail::log('selling\Invoice::chorusProNotActive');
				continue;
			}

			\invoicing\PlatformLib::send($eInvoice);

		}

		\invoicing\PlatformLib::synchronizeWithoutFail($eStructure);

	}

}
?>
