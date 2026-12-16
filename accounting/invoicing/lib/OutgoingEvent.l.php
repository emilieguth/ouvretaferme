<?php
namespace invoicing;

/**
 * File d'attente (outbox) des events sortants émis vers la PA.
 *
 * On persiste l'intention d'émission AVANT tout appel réseau : si l'envoi échoue, la ligne
 * reste en base et la file la rejoue. L'envoi initial reste synchrone (dispatch immédiat après
 * enqueue) pour garder l'UX actuelle ; l'outbox n'est qu'un filet.
 *
 * Un event ABANDONED (MAX_ATTEMPTS atteint) n'est plus renvoyé mais reste signalé : bandeau sur la
 * facture et alerte d'intégrité. Quand l'abandon est légitime, on le passe à IGNORED : rien ne le
 * cible plus, ni l'envoi (dispatch/retryPending filtrent WAITING/FAILED) ni les deux signalements
 * (qui filtrent ABANDONED). Ce classement est automatique, cf. IGNORABLE_ERRORS.
 */
class OutgoingEventLib extends OutgoingEventCrud {

	const RETRY = 'invoicing.event-retry';

	// Nombre maximal de tentatives avant abandon définitif
	const MAX_ATTEMPTS = 6;

	// Backoff : délai (en minutes) avant la prochaine tentative, indexé par nombre de tentatives déjà faites
	const BACKOFF_MINUTES = [2, 5, 10, 30, 60, 120];

	/**
	 * Fragments de message d'erreur qui rendent un abandon légitime : l'event ne pourra jamais aboutir
	 * et son échec est sans conséquence, la facture étant déjà dans l'état visé côté PA. Un abandon
	 * dont la dernière erreur contient l'un d'eux part en IGNORED plutôt qu'en ABANDONED.
	 *
	 * Ces messages sont du texte libre renvoyé par la PA (`message` de la réponse) : la comparaison
	 * porte sur un fragment, pas sur la phrase entière, pour encaisser une reformulation partielle.
	 * Liste empirique, à compléter au fil des abandons constatés.
	 *
	 * ⚠️ Un 400 n'est pas ignorable pour autant : « La facture liée est en cours de traitement.
	 * Réessayer plus tard » revient sous le même code et finit par passer (constaté), d'où le retry
	 * systématique de reschedule(). N'ajouter ici qu'un message dont l'échec est définitif.
	 */
	const IGNORABLE_ERRORS = [
		'possède déjà un statut final', // fr:212 rejoué sur une facture déjà encaissée côté PA
	];

	/**
	 * Le motif d'un événement qui attend que la structure se reconnecte à la plateforme, retenu dans `lastError` : il
	 * attend sans tentative comptée et sans date, et la reconnexion le renvoie (`scheduleRetry()`).
	 */
	const CONNECTION_MISSING = 'platform connection missing';

	/** Délai, en minutes, avant de redemander un jeton à une plateforme qui n'a pas répondu, sans compter de tentative. */
	const CONNECTION_UNREACHABLE_MINUTES = 60;

	/**
	 * @param ?int $partner Le partenaire de l'événement, celui de la connexion valide par défaut. Un événement mis en file
	 * sans connexion valide prend celui de sa facture, dont `acceptCashed()` a vérifié qu'il est celui de la structure.
	 */
	public static function save(Invoicing $eInvoicing, string $status, array $options = [], ?string $attachmentHash = NULL, ?string $attachmentFilename = NULL, \payment\Payment $ePayment = new \payment\Payment(), ?int $partner = NULL): OutgoingEvent {

		$eOutgoingEvent = new OutgoingEvent([
			'invoicing' => $eInvoicing,
			'partner' => $partner ?? PlatformLib::getValidPartner(),
			'invoicingPartnerId' => $eInvoicing['partnerId'],
			'statusCode' => $status,
			'payment' => $ePayment,
			'options' => $options,
			'attachmentHash' => $attachmentHash,
			'attachmentFilename' => $attachmentFilename,
			'status' => OutgoingEvent::WAITING,
			'attempts' => 0,
			'createdAt' => new \Sql('NOW()'),
		]);

		OutgoingEvent::model()->insert($eOutgoingEvent);

		return $eOutgoingEvent;

	}

	public static function dispatch(OutgoingEvent $eOutgoingEvent, \structure\Structure $eStructure): bool {

		$locked = OutgoingEvent::model()
			->whereId($eOutgoingEvent['id'])
			->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED])
			->update(['status' => OutgoingEvent::SENDING, 'lastTriedAt' => new \Sql('NOW()')]);

		if($locked === 0) {
			return FALSE;
		}

		$eInvoicing = InvoicingLib::getById($eOutgoingEvent['invoicing']);

		if($eInvoicing->empty()) {
			self::abandon($eOutgoingEvent, 'invoicing not found');
			return FALSE;
		}

		// Un encaissement attendu en file ne déclare plus un règlement supprimé ou repassé non payé entre-temps (décidé le
		// 10/12) : la suppression d'un règlement pas encore déclaré n'annonce aucune annulation (`EventLib::uncashPayments()`)
		if($eOutgoingEvent['payment']->notEmpty()) {

			$ePayment = \payment\PaymentLib::getById($eOutgoingEvent['payment']);

			if($ePayment->empty() or $ePayment['status'] !== \payment\Payment::PAID) {
				self::ignore($eOutgoingEvent, 'payment no longer paid');
				return FALSE;
			}

		}

		// La connexion se juge avant l'envoi, sans compter de tentative : expirée, l'événement attend que la structure se
		// reconnecte ; une plateforme qui ne répond pas au renouvellement du jeton se redemande plus tard. Seul un échec de
		// l'envoi lui-même compte, jusqu'à l'abandon
		if(PlatformLib::exists()) {

			try {
				$connected = PlatformLib::isConnected();
			} catch(PlatformUnreachableException $e) {
				self::postpone($eOutgoingEvent, $eStructure, mb_substr($e->getMessage(), 0, 250));
				return FALSE;
			}

			if($connected === FALSE) {
				self::wait($eOutgoingEvent, self::CONNECTION_MISSING);
				return FALSE;
			}

		}

		try {

			$result = PlatformLib::sendEvent(
				$eOutgoingEvent['invoicingPartnerId'],
				$eOutgoingEvent['statusCode'],
				$eOutgoingEvent['options'] ?? [],
				$eOutgoingEvent['attachmentHash'],
				$eOutgoingEvent['attachmentFilename']
			);

		} catch(PlatformMissingException $e) {

			// Aucun essai n'a eu lieu : l'event attend qu'une plateforme soit déclarée, sans compter de
			// tentative. Le message retenu dans lastError fait que l'alerte ne part qu'une fois par event.
			self::wait($eOutgoingEvent, $e->getMessage());
			return FALSE;

		} catch (\Throwable $e) {

			self::reschedule($eOutgoingEvent, $eStructure, mb_substr($e->getMessage(), 0, 250));
			return FALSE;

		}

		if($result['id'] !== NULL) {

			// Le statut en route se pose sur la facture avant que l'événement quitte la file : entre les deux
			// écritures, un geste qui relit la file et la facture sous verrou (`InvoicingLib::addEvent()`)
			// trouve l'un ou l'autre, jamais aucun des deux.
			PlatformLib::afterSendEvent($eInvoicing, $eOutgoingEvent['statusCode']);

			$eOutgoingEvent['status'] = OutgoingEvent::SENT;
			$eOutgoingEvent['superpdpEventId'] = $result['id'];
			$eOutgoingEvent['attempts'] = $eOutgoingEvent['attempts'] + 1;
			$eOutgoingEvent['lastError'] = NULL;
			$eOutgoingEvent['lastTriedAt'] = new \Sql('NOW()');
			$eOutgoingEvent['nextTryAt'] = NULL;

			self::update($eOutgoingEvent, ['status', 'superpdpEventId', 'attempts', 'lastError', 'lastTriedAt', 'nextTryAt']);

			if($eOutgoingEvent['payment']->notEmpty()) {

				// Relu en base : sur un event rejoué par la file, la propriété déléguée ne porte
				// que l'id, alors que PaymentLib::update() attend `closed`, `locked` et `method`.
				$ePayment = \payment\PaymentLib::getById($eOutgoingEvent['payment']);

				if($ePayment->notEmpty()) {
					$ePayment['partnerId'] = $eOutgoingEvent['superpdpEventId'];
					\payment\PaymentLib::update($ePayment, ['partnerId']);
				}

			}

			return TRUE;

		}

		$error = $result['message'] ?? ('http '.($result['httpCode'] ?? 'network'));

		// Tout échec est retenté jusqu'à MAX_ATTEMPTS puis abandonné : on ne cherche pas à distinguer
		// une erreur définitive d'une transitoire (ex. « facture liée en cours de traitement » renvoyée en 4xx).
		self::reschedule($eOutgoingEvent, $eStructure, $error);

		return FALSE;

	}

	public static function delegateByInvoicing(): OutgoingEventModel {

		return OutgoingEvent::model()
			->select(OutgoingEvent::getSelection())
			->whereStatus(OutgoingEvent::ABANDONED)
			->delegateCollection('invoicing', 'id');

	}

	/** Les événements d'une facture qui n'ont pas fini leur envoi (`Invoicing::isStatusUnderway()`). */
	public static function delegatePendingByInvoicing(): OutgoingEventModel {

		return self::wherePending(OutgoingEvent::model())
			->select(['id', 'statusCode', 'status'])
			->delegateCollection('invoicing', 'id');

	}

	/**
	 * Les mêmes, lus sous verrou dans la transaction de l'appelant : une lecture simple rendrait
	 * l'instantané de sa première lecture, d'avant l'événement qu'un geste posté en même temps vient
	 * de mettre en file.
	 */
	public static function getPendingByInvoicingForUpdate(Invoicing $eInvoicing): \Collection {

		return self::wherePending(OutgoingEvent::model())
			->select(['id', 'statusCode', 'status'])
			->whereInvoicing($eInvoicing)
			->option('for-update')
			->getCollection(index: 'id');

	}

	/**
	 * Le règlement porte-t-il déjà un événement en file, en cours d'envoi ou envoyé ? Lu sous verrou dans la transaction
	 * de l'appelant, comme `getPendingByInvoicingForUpdate()`.
	 */
	public static function existsByPaymentForUpdate(Invoicing $eInvoicing, \payment\Payment $ePayment): bool {

		return OutgoingEvent::model()
			->select('id')
			->whereInvoicing($eInvoicing)
			->wherePayment($ePayment)
			->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED, OutgoingEvent::SENDING, OutgoingEvent::SENT])
			->option('for-update')
			->getCollection()
			->notEmpty();

	}

	/** L'événement que `save()` vient de mettre en file sans connexion valide attend la reconnexion, sans tentative comptée. */
	public static function waitConnection(OutgoingEvent $eOutgoingEvent): void {

		// Sans trigger_error() : une connexion expirée est un état de la structure, que la liste des ventes lui dit
		// (`countCashedWaitingConnection()`), pas une erreur du logiciel
		$eOutgoingEvent['lastError'] = self::CONNECTION_MISSING;

		self::update($eOutgoingEvent, ['lastError']);

	}

	/**
	 * Un événement n'a pas fini son envoi s'il attend en file, s'il attend une nouvelle tentative, ou
	 * s'il est parti depuis moins de SENDING_DELAY. Au-delà, un événement resté SENDING a été laissé par
	 * un processus mort ou par un `afterSendEvent()` qui a levé : rien ne le reprend, et il ne ferme plus
	 * le geste de son statut, comme l'envoi d'une facture cesse d'être dit en cours passé le même délai
	 * (`InvoicingLib::fillSending()`). `dispatch()` date le départ dans `lastTriedAt`.
	 */
	private static function wherePending(OutgoingEventModel $mOutgoingEvent): OutgoingEventModel {

		return $mOutgoingEvent->or(
			fn() => $this->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED]),
			fn() => $this
				->whereStatus(OutgoingEvent::SENDING)
				->whereLastTriedAt('>', new \Sql('NOW() - INTERVAL '.InvoicingSetting::SENDING_DELAY.' SECOND'))
		);

	}

	/**
	 * Revient au plus proche nextTryAt tant qu'il reste des events à rejouer, puis resynchronise pour
	 * rapatrier les events envoyés. Un event WAITING créé pendant le tour n'a pas de nextTryAt : il
	 * est dû tout de suite.
	 */
	public static function retryByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Sans plateforme, rien ne part : la tâche se reporterait sans fin sur des events qui attendent.
		if(PlatformLib::exists() === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		// La file sert ses tâches depuis un processus d'une heure, dont le cache garderait le partenaire
		// qu'une reconnexion a invalidé depuis.
		PlatformLib::forget($eStructure);

		self::retryPending($eStructure);

		PlatformLib::synchronizeWithValidToken($eStructure);

		// Un événement qui attend la reconnexion ne fait pas revenir la tâche : la reconnexion la repose (`scheduleRetry()`)
		$minutes = OutgoingEvent::model()
			->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED])
			->where('attempts < '.self::MAX_ATTEMPTS)
			->where('(lastError IS NULL OR lastError != '.OutgoingEvent::model()->format(self::CONNECTION_MISSING).')')
			->getValue(new \Sql('CEIL(TIMESTAMPDIFF(SECOND, NOW(), MIN(IFNULL(nextTryAt, NOW()))) / 60)', 'int'));

		if($minutes !== NULL) {
			throw new \queue\TaskPostponed('events left to retry', max(1, $minutes));
		}

	}

	/**
	 * Pose la tâche qui rejoue la file de la structure connectée, s'il reste un événement à envoyer. Appelée quand la
	 * connexion à la plateforme redevient valide, à la reconnexion comme au renouvellement du jeton, et par un événement
	 * mis en file sans connexion valide.
	 */
	public static function scheduleRetry(\structure\Structure $eStructure): void {

		$waiting = OutgoingEvent::model()
			->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED])
			->where('attempts < '.self::MAX_ATTEMPTS)
			->exists();

		if($waiting) {
			\queue\QueueLib::push($eStructure['id'], self::RETRY, $eStructure['id']);
		}

	}

	/**
	 * Le nombre de règlements dont l'encaissement (fr:212) attend en file que la structure se reconnecte à la plateforme.
	 * Il y reste jusqu'à la reconnexion, même passé la borne de report de la file : rien ne l'abandonne sans le dire.
	 */
	public static function countCashedWaitingConnection(): int {

		return OutgoingEvent::model()
			->whereStatusCode(InvoicingSetting::STATUS_CASHED)
			->whereStatus(OutgoingEvent::WAITING)
			->whereLastError(self::CONNECTION_MISSING)
			->where('payment IS NOT NULL')
			->count();

	}

	/**
	 * Le nombre de règlements dont l'encaissement (fr:212) attend en file une nouvelle tentative, après un envoi qui n'a
	 * pas abouti ou une plateforme qui n'a pas répondu (`reschedule()`, `postpone()`). La file le reporte sans fin tant que
	 * la plateforme ne répond pas, au-delà de la borne de report de ses tâches : il se compte pour ne jamais attendre
	 * sans que la structure le voie.
	 */
	public static function countCashedRetrying(): int {

		return OutgoingEvent::model()
			->whereStatusCode(InvoicingSetting::STATUS_CASHED)
			->whereStatus(OutgoingEvent::FAILED)
			->where('payment IS NOT NULL')
			->count();

	}

	/**
	 * Rejoue les events en attente dont l'heure de nouvelle tentative est passée.
	 */
	public static function retryPending(\structure\Structure $eStructure): void {

		$cOutgoingEvent = OutgoingEvent::model()
			->select(OutgoingEvent::getSelection())
			->whereStatus('IN', [OutgoingEvent::WAITING, OutgoingEvent::FAILED])
			->where('attempts < '.self::MAX_ATTEMPTS)
			->where('(nextTryAt IS NULL OR nextTryAt <= NOW())')
			->sort(['nextTryAt' => SORT_ASC])
			->getCollection();

		foreach($cOutgoingEvent as $eOutgoingEvent) {

			if(self::dispatch($eOutgoingEvent, $eStructure)) {

				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_INVOICING_EVENT_SENT, [
					'invoicing' => InvoicingLib::getById($eOutgoingEvent['invoicing']),
					'status' => $eOutgoingEvent['statusCode'],
					'level' => \securing\Log::SYSTEM,
				]);

			}

		}

	}

	private static function reschedule(OutgoingEvent $eOutgoingEvent, \structure\Structure $eStructure, ?string $error): void {

		$attempts = $eOutgoingEvent['attempts'] + 1;

		if($attempts >= self::MAX_ATTEMPTS) {
			self::abandon($eOutgoingEvent, $error);
			return;
		}

		$backoff = self::BACKOFF_MINUTES;
		$minutes = $backoff[$attempts - 1] ?? $backoff[count($backoff) - 1];

		$eOutgoingEvent['status'] = OutgoingEvent::FAILED;
		$eOutgoingEvent['attempts'] = $attempts;
		$eOutgoingEvent['lastError'] = $error;
		$eOutgoingEvent['lastTriedAt'] = new \Sql('NOW()');
		$eOutgoingEvent['nextTryAt'] = new \Sql('DATE_ADD(NOW(), INTERVAL '.(int)$minutes.' MINUTE)');

		self::update($eOutgoingEvent, ['status', 'attempts', 'lastError', 'lastTriedAt', 'nextTryAt']);

		\queue\QueueLib::push($eStructure['id'], self::RETRY, $eStructure['id']);

	}

	/**
	 * Reporte l'événement sans compter de tentative : la plateforme n'a pas répondu au renouvellement du jeton, rien n'est
	 * parti. La file le reprend à l'heure dite, et la tâche se reporte avec lui, au plus la borne de la file (`QueueLib::DAYS`).
	 */
	private static function postpone(OutgoingEvent $eOutgoingEvent, \structure\Structure $eStructure, string $error): void {

		$eOutgoingEvent['status'] = OutgoingEvent::FAILED;
		$eOutgoingEvent['lastError'] = $error;
		$eOutgoingEvent['lastTriedAt'] = new \Sql('NOW()');
		$eOutgoingEvent['nextTryAt'] = new \Sql('DATE_ADD(NOW(), INTERVAL '.self::CONNECTION_UNREACHABLE_MINUTES.' MINUTE)');

		self::update($eOutgoingEvent, ['status', 'lastError', 'lastTriedAt', 'nextTryAt']);

		\queue\QueueLib::push($eStructure['id'], self::RETRY, $eStructure['id']);

	}

	private static function wait(OutgoingEvent $eOutgoingEvent, string $error): void {

		if($eOutgoingEvent['lastError'] !== $error) {
			trigger_error('Outgoing event '.$eOutgoingEvent['id'].' waits: '.$error);
		}

		$eOutgoingEvent['status'] = OutgoingEvent::WAITING;
		$eOutgoingEvent['lastError'] = $error;

		self::update($eOutgoingEvent, ['status', 'lastError']);

	}

	/** L'événement n'a plus lieu de partir : rien ne le renvoie ni ne le signale. */
	private static function ignore(OutgoingEvent $eOutgoingEvent, string $error): void {

		$eOutgoingEvent['status'] = OutgoingEvent::IGNORED;
		$eOutgoingEvent['lastError'] = $error;
		$eOutgoingEvent['nextTryAt'] = NULL;

		self::update($eOutgoingEvent, ['status', 'lastError', 'nextTryAt']);

	}

	private static function abandon(OutgoingEvent $eOutgoingEvent, ?string $error): void {

		$eOutgoingEvent['status'] = self::isIgnorable($error) ? OutgoingEvent::IGNORED : OutgoingEvent::ABANDONED;
		$eOutgoingEvent['attempts'] = $eOutgoingEvent['attempts'] + 1;
		$eOutgoingEvent['lastError'] = $error;
		$eOutgoingEvent['lastTriedAt'] = new \Sql('NOW()');
		$eOutgoingEvent['nextTryAt'] = NULL;

		self::update($eOutgoingEvent, ['status', 'attempts', 'lastError', 'lastTriedAt', 'nextTryAt']);

	}

	/**
	 * L'erreur qui a mené à l'abandon fait-elle partie des échecs connus et sans conséquence ?
	 */
	private static function isIgnorable(?string $error): bool {

		if($error === NULL) {
			return FALSE;
		}

		foreach(self::IGNORABLE_ERRORS as $ignorableError) {

			if(mb_stripos($error, $ignorableError) !== FALSE) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
