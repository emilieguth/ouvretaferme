<?php
namespace invoicing;

class EventLib extends EventCrud {

	/**
	 * Construit le bloc `reported_data` (MDG-43, MAPTTC/MNATTC) pour un événement fr:206
	 * à partir des lignes cochées comme approuvées, réparties par taux de TVA
	 * (la norme n'impose pas cette répartition pour fr:206, contrairement à fr:212,
	 * mais l'API SuperPDP exige un value_percent sur chaque entrée du bloc).
	 */
	public static function buildPartialApprovalReportedData(\Collection $cLine, array $approvedLineIds): array {

		$byKey = [];

		foreach($cLine as $eLine) {

			if($eLine->isAccountable() === FALSE) {
				continue;
			}

			$typeCode = in_array($eLine['id'], $approvedLineIds) ?
				InvoicingSetting::AMOUNT_APPROVED_INCLUDING_VAT :
				InvoicingSetting::AMOUNT_NOT_APPROVED_INCLUDING_VAT;

			$vatRate = $eLine['vatRate'] ?? 0.0;
			$key = $typeCode.'|'.$vatRate;

			$netIncludingVat = round($eLine['netPriceExcludingVat'] * (1 + $vatRate / 100), 2);

			$byKey[$key] ??= ['type_code' => $typeCode, 'vat_rate' => $vatRate, 'net_amount' => 0.0];
			$byKey[$key]['net_amount'] += $netIncludingVat;

		}

		$reportedData = [];

		foreach($byKey as $entry) {
			$reportedData[] = [
				'currency_code' => 'EUR',
				'amount' => $entry['net_amount'],
				'type_code' => $entry['type_code'],
				'value_percent' => $entry['vat_rate'],
			];
		}

		return $reportedData;

	}

	/**
	 * Normalise un bloc `reported_data` (MDG-43, API SuperPDP >= 1.28.0.beta) ou l'ancien
	 * bloc `amounts` (déprécié, conservé en lecture pour les events déjà enregistrés et les
	 * partenaires n'ayant pas encore basculé) en une liste uniforme ['type_code', 'net_amount'].
	 */
	public static function extractAmounts(array $detail): array {

		if(empty($detail['reported_data']) === FALSE) {
			return array_map(fn($entry) => [
				'type_code' => $entry['type_code'],
				'net_amount' => (float)($entry['amount'] ?? 0),
			], $detail['reported_data']);
		}

		return array_map(fn($entry) => [
			'type_code' => $entry['type_code'],
			'net_amount' => (float)$entry['net_amount'],
		], $detail['amounts'] ?? []);

	}

	/**
	 * Les montants de tous les blocs d'un événement, à la suite et sans les sommer : un bloc peut
	 * mêler plusieurs sens (cf. EventUi::getRelevantAmounts()), que seul le code de chaque montant distingue.
	 * Elle vit ici et non sur l'élément, comme Event::getEventNotes(), parce que extractAmounts() sert aussi
	 * à la synchronisation (SuperpdpSynchronizerLib).
	 */
	public static function extractEventAmounts(?array $details): array {

		$amounts = [];

		foreach(Event::getBlocks($details) as $detail) {
			array_push($amounts, ...self::extractAmounts($detail));
		}

		return $amounts;

	}

	/**
	 * Construit le bloc `notes` (MDG-39, MDT-126/G7.25) pour un commentaire expliquant
	 * un refus (fr:210) ou une suspension (fr:208)
	 * Différent des messages techniques générés par le PPF (irrecevabilité de flux, cf. EventUi::getNoteMessages()).
	 */
	public static function buildNote(string $content): array {

		return [[
			'contents' => [
				['content' => $content],
			],
		]];

	}

	public static function storeAttachment(array $file): array {

		if(empty($file['tmp_name']) or is_uploaded_file($file['tmp_name']) === FALSE) {
			throw new \FailAction('invoicing\Event::attachmentInvalid');
		}

		$content = file_get_contents($file['tmp_name']);

		$fileType = \media\UtilLib::detectFileType($content);

		if($fileType === NULL) {
			throw new \FailAction('invoicing\Event::attachmentInvalid');
		}

		$hash = NULL;

		if(new \media\InvoicingEventLib()->send(new OutgoingEvent(), $hash, $content, $fileType) === FALSE) {
			throw new \FailAction('invoicing\Event::attachmentInvalid');
		}

		return ['hash' => $hash, 'filename' => basename($file['name'] ?? 'attachment')];

	}

	public static function getAttachmentContent(Event $eEvent): ?string {

		if($eEvent['attachmentHash'] === NULL) {
			return NULL;
		}

		$path = \storage\DriverLib::directory().'/'.new \media\InvoicingEventUi()->getBasenameByHash($eEvent['attachmentHash']);

		return file_get_contents($path) ?: NULL;

	}

	public static function create(Event $e): void {

		Event::model()->beginTransaction();

			parent::create($e);

			$eInvoicing = InvoicingLib::getById($e['invoicing']['id']);

			switch($e['statusCode']) {

				case InvoicingSetting::STATUS_CASHED:
					if($eInvoicing->notEmpty()) {
						\selling\InvoiceLib::close($eInvoicing['invoice']);
					}
					\payment\PaymentTransactionLib::closeAll($eInvoicing);
					break;

			}

		Event::model()->commit();

	}

	public static function getLastByInvoicing(Invoicing $eInvoicing): Event {

		return Event::model()
			->select(Event::getSelection())
			->whereInvoicing($eInvoicing)
			->whereStatusCode('IN', InvoicingSetting::ALL_STATUSES)
			->sort(['partnerId' => SORT_DESC])
			->get();

	}

	public static function getByInvoicing(Invoicing $eInvoicing): \Collection {

		return Event::model()
			->select(Event::getSelection())
			->whereInvoicing($eInvoicing)
			->whereStatusCode('IN', InvoicingSetting::ALL_STATUSES)
			->getCollection();

	}

	public static function delegateByInvoicing(): EventModel {

		return Event::model()
			->select(Event::getSelection())
			->whereStatusCode('IN', InvoicingSetting::ALL_STATUSES)
			->sort(['partnerId' => SORT_DESC])
			->delegateCollection('invoicing', 'id');

	}

	public static function uncashPayments(Invoicing $eInvoicing, \Collection $cPayment): void {

		// Une facture refusée ou rejetée par la plateforme n'accepte plus d'événement d'encaissement :
		// l'annulation serait refusée, et l'exception empêcherait la suppression du règlement
		if($eInvoicing->acceptCashed() === FALSE) {
			return;
		}

		foreach($cPayment as $ePayment) {

			if($ePayment->acceptUncashInvoicing() === FALSE) {
				continue;
			}

			$cashedAt = self::getCashedDateByPayment($eInvoicing, $ePayment);

			$ratiosByVat = new \preaccounting\RatioTransactionLib(e: $eInvoicing, cPayment: new \Collection([$ePayment]))
				->filter($ePayment, new \payment\Method())
				->getByVat();

			$reportedData = [];

			foreach($ratiosByVat as $vatRate => $ratioByVat) {

				$paymentRatio = $ratioByVat['splitByPayments'][$ePayment['id']];

				$reportedData[] = [
					'currency_code' => 'EUR',
					'amount' => $paymentRatio['amountIncludingVat'] * -1,
					'type_code' => InvoicingSetting::AMOUNT_CASHED,
					'value_percent' => $vatRate,
					'date' => $cashedAt,
				];

			}

			\invoicing\InvoicingLib::addEvent($eInvoicing, \invoicing\InvoicingSetting::STATUS_CASHED, ['reported_data' => $reportedData]);

			// Note : pas de recalcul ni d'update de partnerId car le paiement sera ensuite supprimé par l'appelant
		}

	}


	/**
	 * Le jour de l'encaissement qu'une annulation retire : celui que la plateforme a reçu avec la déclaration d'origine,
	 * retrouvée par l'identifiant qu'elle a rendu (`partnerId` du règlement, `superpdpEventId` de la file). Le `paidAt`
	 * du règlement ne suffit pas : un rapprochement bancaire le réécrit au jour du mouvement après la déclaration
	 * (`PaymentTransactionLib::updateCashflow()`), et l'annulation retirerait alors un encaissement que la plateforme n'a
	 * jamais reçu à ce jour. Une déclaration partie sans jour, avant qu'elle en porte un, ou absente de la file, laisse
	 * le `paidAt`, seul jour connu.
	 */
	private static function getCashedDateByPayment(Invoicing $eInvoicing, \payment\Payment $ePayment): string {

		$ePayment->expects(['paidAt', 'partnerId']);

		$eOutgoingEvent = OutgoingEvent::model()
			->select(['options'])
			->whereInvoicing($eInvoicing)
			->whereSuperpdpEventId($ePayment['partnerId'])
			->whereStatusCode(InvoicingSetting::STATUS_CASHED)
			->whereStatus(OutgoingEvent::SENT)
			->get();

		if($eOutgoingEvent->notEmpty()) {

			$dates = array_filter(array_column($eOutgoingEvent['options']['reported_data'], 'date'));

			if($dates !== []) {
				return max($dates);
			}

		}

		return $ePayment['paidAt'];

	}

	/**
	 * @param bool $afterCommit L'encaissement ne part qu'au commit de l'appelant (`InvoicingLib::addEvent()`).
	 * @param bool $waitConnection Sans connexion valide, l'encaissement attend en file (`InvoicingLib::addEvent()`).
	 */
	public static function addCashEventByPayment(\payment\Payment $ePayment, \selling\Invoice|Invoicing $e, bool $afterCommit = FALSE, bool $waitConnection = FALSE): void {

		// Ce paiement a déjà été enregistré sur la PA
		if($ePayment['partnerId'] !== NULL) {
			return;
		}

		if($e instanceof Invoicing) {

			$eInvoicing = $e;

		} else {

			$cItems = new \Collection();
			$e['cSale'] = \selling\SaleLib::getByIds($e['sales']);
			foreach($e['cSale']->getColumnCollection('cItem') as $itemCollection) {
				$cItems->mergeCollection($itemCollection);
			}
			$e['cItem'] = $cItems;

			$eInvoicing = $e['invoicing'];

		}

		$eInvoicing = InvoicingLib::getById($eInvoicing);

		$reportedData = self::buildCashedReportedDataByPayment($ePayment, $e);

		\invoicing\InvoicingLib::addEvent($eInvoicing, \invoicing\InvoicingSetting::STATUS_CASHED, ['reported_data' => $reportedData], ePayment: $ePayment, afterCommit: $afterCommit, waitConnection: $waitConnection);

		\payment\PaymentTransactionLib::recalculate($eInvoicing);

	}

	/**
	 * L'encaissement d'un règlement qu'un tiers dit payé, webhook d'un prestataire de paiement ou cahier de caisse, où
	 * personne n'est là pour se reconnecter. Le paiement reçu s'enregistre toujours. Sans connexion valide à la
	 * plateforme, expirée ou injoignable, sa déclaration attend en file que la connexion revienne : un encaissement est
	 * une donnée à déclarer, qui ne se perd pas (CGI, ann. II, art. 242 nonies P, I). La déclaration ne part qu'au commit
	 * de l'appelant, qui peut encore défaire le règlement.
	 */
	public static function addCashEventByPaymentWithoutFail(\payment\Payment $ePayment, Invoicing $eInvoicing): void {

		if($eInvoicing->acceptCashed() === FALSE) {
			return;
		}

		self::addCashEventByPayment($ePayment, $eInvoicing, afterCommit: TRUE, waitConnection: TRUE);

	}

	/**
	 * Construit le bloc `reported_data` (MDT-207 MEN) pour l'encaissement d'un règlement (fr:212) :
	 * son montant réparti par taux de TVA depuis la ventilation du document. La norme refuse un
	 * encaissement sans répartition (BR-FR-CDV-14).
	 *
	 * Chaque montant porte le jour où le règlement a été reçu (MDT-219), donnée obligatoire de
	 * l'encaissement (CGI, ann. II, art. 242 nonies P, I, 3°) : sans elle, la plateforme le date du
	 * jour où l'événement lui parvient, qui peut venir bien après.
	 */
	public static function buildCashedReportedDataByPayment(\payment\Payment $ePayment, \selling\Invoice|Invoicing $e): array {

		$ePayment->expects(['paidAt']);

		$ratiosByVat = new \preaccounting\RatioTransactionLib(e: $e, cPayment: new \Collection([$ePayment]))->filter($ePayment, new \payment\Method())->getByVat();

		$reportedData = [];

		foreach($ratiosByVat as $vatRate => $ratioByVat) {

			$paymentRatio = $ratioByVat['splitByPayments'][$ePayment['id']];

			$reportedData[] = [
				'currency_code' => 'EUR',
				'amount' => $paymentRatio['amountIncludingVat'],
				'type_code' => InvoicingSetting::AMOUNT_CASHED,
				'value_percent' => $vatRate,
				'date' => $ePayment['paidAt'],
			];

		}

		return $reportedData;

	}

	/**
	 * Construit le bloc `reported_data` (MDT-207 MPA) pour un événement fr:211 : montant que
	 * l'acheteur déclare avoir envoyé, réparti par taux de TVA. Contrairement à fr:212 (MEN),
	 * ce montant n'est pas repris dans le calcul du statut de paiement de la facture
	 * (cf. SuperpdpSynchronizerLib::updateInvoicePdpPaymentStatus(), qui ne lit que STATUS_CASHED) —
	 * purement informatif, aucun rapprochement automatique avec le montant encaissé côté vendeur.
	 */
	public static function buildPaymentSentReportedData(\payment\Payment $ePayment, Invoicing $eInvoicing): array {

		$ratiosByVat = new \preaccounting\RatioTransactionLib(e: $eInvoicing, cPayment: new \Collection([$ePayment]))->filter($ePayment, new \payment\Method())->getByVat();

		$reportedData = [];

		foreach($ratiosByVat as $vatRate => $ratioByVat) {

			$paymentRatio = $ratioByVat['splitByPayments'][$ePayment['id']];

			$reportedData[] = [
				'currency_code' => 'EUR',
				'amount' => $paymentRatio['amountIncludingVat'],
				'type_code' => InvoicingSetting::AMOUNT_PAID,
				'value_percent' => $vatRate,
			];

		}

		return $reportedData;

	}

	/**
	 * Le règlement n'est pas rattaché à l'événement : OutgoingEventLib lui poserait le partnerId de
	 * l'envoi, et Payment::acceptUncashInvoicing() le prendrait alors pour un encaissement à annuler.
	 */
	public static function addPaymentSentEventByPayment(\payment\Payment $ePayment, Invoicing $eInvoicing): void {

		if($eInvoicing->acceptPaymentSent() === FALSE) {
			return;
		}

		$reportedData = self::buildPaymentSentReportedData($ePayment, $eInvoicing);

		InvoicingLib::addEvent($eInvoicing, InvoicingSetting::STATUS_PAYMENT_SENT, ['reported_data' => $reportedData]);

	}

}
