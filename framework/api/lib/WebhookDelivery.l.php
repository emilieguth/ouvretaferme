<?php
namespace api;

/**
 * Les envois : un message à porter à l'adresse d'un abonnement, et le résultat de ses essais.
 *
 * Un envoi part par la file (`QueueObserverLib`), une tâche par envoi, en trois temps que rien ne mêle :
 * `prepare()` relit tout ce qui autorise l'envoi et bâtit le message, `send()` le porte, `record()` écrit
 * ce qui en revient. Un essai qui en appelle un autre reporte la tâche (`\queue\TaskPostponed`), sans
 * compter d'essai de file : le rang de l'essai vit dans `tries` de l'envoi.
 *
 * Ni le corps envoyé, ni la réponse, ni l'adresse entière ne s'écrivent en base, au journal ou dans le
 * message d'une levée.
 */
class WebhookDeliveryLib extends WebhookDeliveryCrud {

	const ACTION = 'api.webhook-delivery';

	/** Les essais d'un envoi d'événement, le premier compris. */
	const TRIES = 8;

	/** Les minutes avant l'essai suivant, une valeur par essai déjà fait : 27 h 36 du premier au dernier. */
	const DELAYS = [1, 5, 30, 120, 300, 600, 600];

	/** La part de hasard d'un délai, en pourcentage, pour que les envois d'une panne ne reviennent pas ensemble. */
	const JITTER = 10;

	/** Les essais d'un défi ou d'un message d'essai, sur les premiers délais de `DELAYS` : 6 minutes. */
	const VERIFY_TRIES = 3;

	const TYPE_VERIFY = 'webhook.verify';
	const TYPE_TEST = 'webhook.test';

	/**
	 * Les numéros d'erreur de curl qui disent un défaut de TLS. PHP ne définit pas la constante des six
	 * derniers : 51 CURLE_PEER_FAILED_VERIFICATION, 66 CURLE_SSL_ENGINE_INITFAILED, 80 CURLE_SSL_SHUTDOWN_FAILED,
	 * 82 CURLE_SSL_CRL_BADFILE, 83 CURLE_SSL_ISSUER_ERROR, 91 CURLE_SSL_INVALIDCERTSTATUS.
	 */
	const CURL_TLS = [
		CURLE_SSL_CONNECT_ERROR,
		CURLE_SSL_ENGINE_NOTFOUND,
		CURLE_SSL_ENGINE_SETFAILED,
		CURLE_SSL_CERTPROBLEM,
		CURLE_SSL_CIPHER,
		CURLE_SSL_CACERT,
		CURLE_SSL_CACERT_BADFILE,
		CURLE_SSL_PINNEDPUBKEYNOTMATCH,
		51, 66, 80, 82, 83, 91
	];

	private static ?\Closure $transport = NULL;
	private static ?\Closure $transportDefault = NULL;
	private static ?array $ipsMachine = NULL;

	/**
	 * `fn(string $url, string $ip, array $headers, string $body): array`, la closure de
	 * `\util\CrawlLib::getPostRequest()`, qu'un test remplace pour ne rien envoyer. Rend le transport
	 * remplacé. Les adresses de la machine, lues une fois par processus, sont relues après : un test
	 * change l'hôte du produit.
	 */
	public static function setTransport(?\Closure $transport): ?\Closure {

		$transportPrevious = self::$transport;

		self::$transport = $transport;
		self::$ipsMachine = NULL;

		return $transportPrevious;

	}

	/**
	 * Un envoi en attente pour chaque abonnement que porte chaque événement (`cWebhook`), et les `messageId`
	 * écrits, par lesquels l'appelant relit les envois.
	 *
	 * ⚠️ Une seule instruction pour tous les événements d'un geste, et non une boucle sur `self::create()` : il
	 * n'existe ainsi jamais une partie des envois d'un geste. Rien ne passe par `build()` : chaque valeur vient du
	 * serveur, et la base ne contrôle ni la taille de `messageId`, tenue par `random_bytes()`, ni que `reference`
	 * est celle de l'abonnement, recopiée de l'événement que `WebhookEventLib::emitByElements()` a écrit sous la
	 * référence dont il a lu les abonnements. L'insertion ne pose aucun `id` sur les éléments : un envoi se relit
	 * par `messageId`.
	 */
	public static function createByEvents(\Collection $cWebhookEvent): array {

		$cWebhookDelivery = new \Collection();
		$messageIds = [];

		foreach($cWebhookEvent as $eWebhookEvent) {

			$eWebhookEvent->expects(['id', 'reference', 'cWebhook']);

			foreach($eWebhookEvent['cWebhook'] as $eWebhook) {

				$eWebhook->expects(['id']);

				$messageId = bin2hex(random_bytes(16));
				$messageIds[] = $messageId;

				$cWebhookDelivery[] = new WebhookDelivery([
					'webhook' => $eWebhook,
					'event' => $eWebhookEvent,
					'reference' => $eWebhookEvent['reference'],
					'kind' => WebhookDelivery::EVENT,
					'messageId' => $messageId,
					'status' => WebhookDelivery::PENDING,
					'nextTryAt' => \Clock::datetime()
				]);

			}

		}

		WebhookDelivery::model()->insert($cWebhookDelivery);

		return $messageIds;

	}

	/**
	 * Les envois d'événement encore en attente pour ces éléments d'une ressource, essayés ou non, avec le type et
	 * l'élément de leur événement, par id croissant. Lus sans verrou : `lockUntried()` relit ceux que l'appelant
	 * retient. L'élément n'est unique qu'avec la référence et la ressource, que l'index des événements porte avec
	 * lui.
	 */
	public static function getPendingByElements(int $reference, string $resource, array $elements): \Collection {

		if($elements === []) {
			return new \Collection();
		}

		return WebhookDelivery::model()
			->select(['id', 'webhook', 'kind', 'status', 'tries', 'createdAt'])
			->join(new WebhookEventModel()->select(['type', 'element']), 'm1.event = m2.id')
			->where('m1.kind', WebhookDelivery::EVENT)
			->where('m1.status', WebhookDelivery::PENDING)
			->where('m2.reference', $reference)
			->where('m2.resource', $resource)
			->where('m2.element', 'IN', $elements)
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Verrouille ces envois jusqu'à la fin de la transaction de l'appelant, et rend les ids de ceux qui attendent
	 * encore leur premier essai. La lecture est courante : elle voit l'essai qu'un runner a validé après
	 * l'instantané de l'appelant, que `getPendingByElements()` ne voit pas.
	 *
	 * ⚠️ Un envoi qu'un essai a écrit entre les deux reste verrouillé quand même, REPEATABLE READ gardant le verrou
	 * d'une ligne que son état écarte ensuite : l'écriture de l'essai suivant attend la fin du geste. L'appelant
	 * verrouille donc le plus tard possible, sans appel extérieur après.
	 *
	 * Des ids et non des éléments : l'appelant ne tient que ceux qu'il a retenus, et la relecture rend les ids que
	 * la tâche verrouille ensuite (`\queue\TaskLib::lockPendingByElements()`).
	 *
	 * @return int[]
	 */
	public static function lockUntried(array $ids): array {

		if($ids === []) {
			return [];
		}

		return WebhookDelivery::model()
			->select('id')
			->whereId('IN', $ids)
			->whereStatus(WebhookDelivery::PENDING)
			->whereTries(0)
			// Lue en entier ou par un autre index que la clé primaire, la requête verrouille chaque ligne lue, envois des
			// autres structures compris
			->option('index-force', ['id'])
			->option('for-update')
			->getColumn('id');

	}

	/**
	 * Le défi d'un abonnement qui vient de naitre, et sa tâche. S'appelle dans la transaction
	 * d'`WebhookLib::issue()`, qui a compté le plafond sous verrou.
	 */
	public static function createVerify(Webhook $eWebhook): void {

		self::createOutsideEvent($eWebhook, WebhookDelivery::VERIFY);

	}

	/**
	 * Un message d'essai, au corps fictif, vers un abonnement actif. FALSE sans rien écrire, avec le fail
	 * `changed`, pour un abonnement qui ne l'est plus : rien ne part vers une adresse qui n'a pas répondu
	 * à son défi.
	 *
	 * Le plafond est celui des défis, compté ici sans verrou : des essais simultanés peuvent le dépasser
	 * de quelques unités, chacun ayant compté avant l'écriture des autres.
	 */
	public static function createTest(Webhook $eWebhook): bool {

		$eWebhook->expects(['id', 'reference', 'url']);

		if(
			Webhook::model()
				->whereId($eWebhook['id'])
				->whereStatus(Webhook::ACTIVE)
				->exists() === FALSE
		) {
			Webhook::fail('changed');
			return FALSE;
		}

		if(WebhookLib::acceptChallenge($eWebhook['reference']) === FALSE) {
			return FALSE;
		}

		// Une installation scellée n'appelle personne : l'écran dirait parti un essai qui ne partira pas
		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return FALSE;
		}

		WebhookDelivery::model()->beginTransaction();

		self::createOutsideEvent($eWebhook, WebhookDelivery::TEST);

		WebhookDelivery::model()->commit();

		return TRUE;

	}

	/**
	 * Un défi ou un message d'essai, qui ne portent aucun événement, et sa tâche. `host` est l'hôte de
	 * l'adresse au moment de la demande : `prepare()` n'envoie rien si l'adresse a changé d'hôte depuis.
	 */
	private static function createOutsideEvent(Webhook $eWebhook, string $kind): void {

		$eWebhook->expects(['id', 'reference', 'url']);

		$e = new WebhookDelivery([
			'webhook' => $eWebhook,
			'event' => new WebhookEvent(),
			'reference' => $eWebhook['reference'],
			'kind' => $kind,
			'messageId' => bin2hex(random_bytes(16)),
			'host' => \util\CrawlLib::getHostOutside($eWebhook['url']),
			'status' => WebhookDelivery::PENDING,
			'nextTryAt' => \Clock::datetime()
		]);

		self::create($e);

		\queue\QueueLib::push($e['reference'], self::ACTION, $e['id']);

	}

	/**
	 * Les envois écrits sous ces `messageId`, avec ce que leur mise en file demande.
	 */
	public static function getByMessageIds(array $messageIds): \Collection {

		return WebhookDelivery::model()
			->select(['id', 'reference', 'messageId'])
			->whereMessageId('IN', $messageIds)
			->getCollection();

	}

	/**
	 * Les défis, les messages d'essai et les renvois demandés par une structure depuis une heure, quel que
	 * soit leur sort et que leur abonnement existe encore ou non (`deleteByWebhook()`). Un renvoi compte
	 * par la date de sa demande, un défi et un message d'essai par celle de leur création.
	 */
	public static function countChallengesByReference(int $reference): int {

		$since = date('Y-m-d H:i:s', \Clock::shift('-1 hour'));

		$challenges = WebhookDelivery::model()
			->whereReference($reference)
			->whereKind('IN', [WebhookDelivery::VERIFY, WebhookDelivery::TEST])
			->whereCreatedAt('>=', $since)
			->count();

		$resends = WebhookDelivery::model()
			->whereReference($reference)
			->whereResentAt('>=', $since)
			->count();

		return $challenges + $resends;

	}

	/**
	 * Un défi de l'abonnement attend-il encore son essai suivant.
	 */
	public static function hasVerifyPending(Webhook $eWebhook): bool {

		return WebhookDelivery::model()
			->whereWebhook($eWebhook)
			->whereKind(WebhookDelivery::VERIFY)
			->whereStatus(WebhookDelivery::PENDING)
			->exists();

	}

	/**
	 * Le dernier défi de chaque abonnement, par id d'abonnement : l'écran dit par lui qu'une vérification
	 * est en cours ou qu'elle a échoué, et l'admin ce qui l'a fait échouer. Un abonnement tire au plus
	 * `WEBHOOK_CHALLENGE_LIMIT_HOUR` défis par heure, gardés `WEBHOOK_RETENTION_DAYS` jours.
	 */
	public static function getLastVerifyByWebhooks(\Collection $cWebhook): \Collection {

		$cWebhookDelivery = WebhookDelivery::model()
			->select(['id', 'webhook', 'status', 'tries', 'code', 'error', 'sentAt', 'createdAt'])
			->whereWebhook('IN', $cWebhook)
			->whereKind(WebhookDelivery::VERIFY)
			->sort(['id' => SORT_DESC])
			->getCollection();

		$cWebhookDeliveryLast = new \Collection();

		foreach($cWebhookDelivery as $eWebhookDelivery) {

			if($cWebhookDeliveryLast->offsetExists($eWebhookDelivery['webhook']['id']) === FALSE) {
				$cWebhookDeliveryLast[$eWebhookDelivery['webhook']['id']] = $eWebhookDelivery;
			}

		}

		return $cWebhookDeliveryLast;

	}

	/**
	 * Pose sur chaque abonnement son dernier défi dans `eWebhookDeliveryVerify`, vide quand la purge l'a retiré :
	 * `Webhook::acceptVerify()` le lit, pour l'écran comme pour l'API.
	 */
	public static function fillLastVerify(\Collection $cWebhook): void {

		$cWebhookDeliveryVerify = self::getLastVerifyByWebhooks($cWebhook);

		foreach($cWebhook as $eWebhook) {
			$eWebhook['eWebhookDeliveryVerify'] = $cWebhookDeliveryVerify->offsetExists($eWebhook['id']) ? $cWebhookDeliveryVerify[$eWebhook['id']] : new WebhookDelivery();
		}

	}

	/**
	 * Une page des envois d'un abonnement, les plus récents d'abord, et leur nombre. Avec `$failed`, les
	 * seuls envois en échec définitif.
	 */
	public static function getByWebhook(Webhook $eWebhook, bool $failed, int $page, int $number): array {

		$cWebhookDelivery = WebhookDelivery::model()
			->select(WebhookDelivery::getSelectionScreen())
			->whereWebhook($eWebhook)
			->whereStatus(WebhookDelivery::FAILED, if: $failed)
			->option('count')
			->sort(['id' => SORT_DESC])
			->getCollection($page * $number, $number);

		return [$cWebhookDelivery, WebhookDelivery::model()->found()];

	}

	/**
	 * Une page des envois de toutes les structures, pour l'admin du site, les plus récents d'abord, et leur
	 * nombre. Chacun porte l'hôte de son abonnement (`hostShown`), celui de sa colonne `host` quand
	 * l'abonnement est supprimé (`webhookDeleted`). `host` garde les envois des abonnements dont l'hôte
	 * contient ce texte (`WebhookLib::getIdsByHost()`) : un défi ou un essai dont l'abonnement est supprimé
	 * n'en a plus, et ne se retrouve que par sa structure.
	 *
	 * Chaque filtre a son index. Sans filtre, la lecture suit la clé primaire, sur une table que la purge
	 * borne à `WEBHOOK_RETENTION_DAYS` jours.
	 */
	public static function getForAdmin(\Search $search, int $page, int $number): array {

		$reference = $search->get('reference');
		$webhookIds = ($search->get('host') === NULL) ? NULL : WebhookLib::getIdsByHost($search->get('host'), $reference);

		$select = WebhookDelivery::getSelectionScreen();
		$select[] = 'host';

		$cWebhookDelivery = WebhookDelivery::model()
			->select($select)
			->whereReference($reference, if: $reference !== NULL)
			->whereWebhook('IN', $webhookIds, if: $webhookIds !== NULL)
			->whereStatus($search->get('status'), if: $search->get('status') !== NULL)
			->option('count')
			->sort(['id' => SORT_DESC])
			->getCollection($page * $number, $number);

		$nWebhookDelivery = WebhookDelivery::model()->found();

		// Un abonnement supprimé laisse son id sur ses défis et ses essais : il se lit à part, pour savoir
		// lequel n'existe plus
		$cWebhook = Webhook::model()
			->select('id', 'url')
			->whereId('IN', array_unique($cWebhookDelivery->getColumnCollection('webhook')->getIds()))
			->getCollection(index: 'id');

		foreach($cWebhookDelivery as $eWebhookDelivery) {

			$webhookId = $eWebhookDelivery['webhook']['id'];

			$eWebhookDelivery['webhookDeleted'] = ($cWebhook->offsetExists($webhookId) === FALSE);
			$eWebhookDelivery['hostShown'] = $eWebhookDelivery['webhookDeleted'] ? $eWebhookDelivery['host'] : WebhookLib::getHostShown($cWebhook[$webhookId]);

		}

		return [$cWebhookDelivery, $nWebhookDelivery];

	}

	/**
	 * Un envoi de la structure, par son id. Vide pour l'id d'un envoi d'une autre structure.
	 */
	public static function getByIdAndReference(int $id, int $reference): WebhookDelivery {

		return WebhookDelivery::model()
			->select(WebhookDelivery::getSelectionScreen())
			->whereId($id)
			->whereReference($reference)
			->get();

	}

	/**
	 * Renvoie un envoi d'événement en échec définitif, à la demande de la structure : il repart pour
	 * `TRIES` essais, avec la ressource relue au premier. Le renvoi compte au plafond horaire de la
	 * structure, et un envoi ne se renvoie qu'une fois par heure (fail `resentRecently`). Lève `changed` quand
	 * l'abonnement n'est plus actif.
	 *
	 * L'envoi a été lu hors de la transaction, et seul un envoi en échec se renvoie : aucun essai ne
	 * l'écrit plus, ce qui garde l'ordre des verrous de `WebhookLib::lockByReference()`.
	 */
	public static function resend(WebhookDelivery $e): bool {

		$e->expects(['id', 'reference', 'webhook']);

		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return FALSE;
		}

		$resentBefore = WebhookDelivery::getResentBefore();

		WebhookDelivery::model()->beginTransaction();

		if(
			WebhookLib::hasStatusLocked(WebhookLib::lockByReference($e['reference']), $e['webhook'], Webhook::ACTIVE) === FALSE or
			WebhookLib::acceptChallenge($e['reference']) === FALSE
		) {
			WebhookDelivery::model()->commit();
			return FALSE;
		}

		// Un tableau de valeurs : la requête porte l'état lu, que l'élément ne borne pas. La réponse du dernier essai
		// part avec lui : la ligne repart de zéro, et l'écran la dirait encore refusée
		$resent = WebhookDelivery::model()
			->whereId($e['id'])
			->whereKind(WebhookDelivery::EVENT)
			->whereStatus(WebhookDelivery::FAILED)
			->or(
				fn() => $this->whereResentAt(NULL),
				fn() => $this->whereResentAt('<', $resentBefore)
			)
			->update([
				'status' => WebhookDelivery::PENDING,
				'tries' => 0,
				'nextTryAt' => \Clock::datetime(),
				'code' => NULL,
				'time' => NULL,
				'error' => NULL,
				'resentAt' => \Clock::datetime()
			]) > 0;

		if($resent) {
			\queue\QueueLib::push($e['reference'], self::ACTION, $e['id']);
		} else {
			WebhookDelivery::fail('resentRecently');
		}

		WebhookDelivery::model()->commit();

		return $resent;

	}

	/**
	 * Les envois partis vers un abonnement depuis une minute. Un envoi ne porte que la date de son dernier
	 * essai : deux essais du même envoi dans la minute comptent pour un.
	 */
	public static function countSentByWebhook(Webhook $eWebhook): int {

		return WebhookDelivery::model()
			->whereWebhook($eWebhook)
			->whereSentAt('>=', date('Y-m-d H:i:s', \Clock::shift('-1 minute')))
			->count();

	}

	/**
	 * Le consommateur de la file. Hors de toute transaction : la lecture de la ressource connecte la
	 * structure de la clé, ce qui valide une transaction ouverte (`\ApiRoute::read()`).
	 *
	 * ⚠️ La file rejoue la closure entière sur toute autre levée que son report, jusqu'à
	 * `\queue\QueueLib::TRIES` fois. Rien ne lève donc entre `send()` et la fin de `record()` sur ce que
	 * la réponse contient, sans quoi un destinataire recevrait le message à chaque rejeu. Une panne de la
	 * base dans `record()`, après un envoi parti, le fait repartir sous le même `webhook-id`, que le
	 * destinataire reconnait.
	 */
	public static function sendByTask(\queue\Task $eTask): void {

		$message = self::prepare($eTask);

		if($message === NULL) {
			return;
		}

		// Sans signature, rien ne part : l'essai échoue sans connexion
		$response = ($message['headers'] === NULL) ?
			['error' => WebhookDelivery::SECRET, 'code' => NULL, 'body' => '', 'time' => NULL] :
			self::send($message);

		$minutes = self::record($message['delivery'], $message['webhook'], $response);

		if($minutes !== NULL) {
			throw new \queue\TaskPostponed('Webhook delivery #'.$message['delivery']['id'].' is tried again', $minutes);
		}

	}

	/**
	 * Le message d'un envoi : `delivery`, `webhook`, `url`, `headers` (NULL quand le secret ne signe rien)
	 * et `body`. NULL quand l'envoi s'est clos sans partir, ou qu'un autre passage l'a déjà clos. Lève le
	 * report de la file quand l'abonnement est mis à l'écart ou a reçu son compte de la minute, sans
	 * rien écrire.
	 *
	 * Tout se relit en base, dans cet ordre, et rien d'une base de structure avant la lecture de la
	 * ressource : l'envoi, l'abonnement, la clé, l'égalité des `reference`, la mise à l'écart, le plafond,
	 * le corps, puis le secret, déchiffré en dernier et remis à `WebhookSignatureLib::getHeaders()` seule.
	 */
	public static function prepare(\queue\Task $eTask): ?array {

		$eTask->expects(['reference', 'element']);

		if($eTask['element'] === NULL) {
			return NULL;
		}

		$e = WebhookDelivery::model()
			->select(WebhookDelivery::getSelection())
			->whereId($eTask['element'])
			->whereStatus(WebhookDelivery::PENDING)
			->get();

		if($e->empty()) {
			return NULL;
		}

		// Relu par son id : l'élément de l'envoi désigne encore un abonnement supprimé depuis
		$eWebhook = Webhook::model()
			->select(['id', 'reference', 'token', 'url', 'version', 'secret', 'secretPrevious', 'secretPreviousUntil', 'challenge', 'status', 'postponedUntil'])
			->whereId($e['webhook']['id'])
			->get();

		if(self::isAwaited($e, $eWebhook) === FALSE) {
			self::close($e, WebhookDelivery::SKIPPED, WebhookDelivery::SUBSCRIPTION);
			return NULL;
		}

		$eAccessToken = AccessTokenLib::getById($eWebhook['token']['id'], [
			'tokenId', 'reference', 'revoked', 'expiryDateTime',
			'client' => ['isPersonal', 'isOfficial']
		]);

		// Un défi et un message d'essai ne lisent aucune ressource, mais ne partent pas plus sous une clé tombée
		if(
			$eAccessToken->empty() or
			$eAccessToken->acceptWebhook() === FALSE
		) {
			self::closeAndDisable($e, $eWebhook, Webhook::TOKEN);
			return NULL;
		}

		$eWebhookEvent = new WebhookEvent();

		$references = [
			'task' => $eTask['reference'],
			'delivery' => $e['reference'],
			'webhook' => $eWebhook['reference'],
			'token' => $eAccessToken['reference'],
		];

		if($e['kind'] === WebhookDelivery::EVENT) {

			$eWebhookEvent = WebhookEvent::model()
				->select(['id', 'reference', 'type', 'resource', 'element', 'createdAt'])
				->whereId($e['event']['id'])
				->get();

			// Un événement absent compte pour un écart : sans lui, l'envoi n'a plus rien à porter
			$references['event'] = $eWebhookEvent->empty() ? NULL : $eWebhookEvent['reference'];

		}

		// Avant toute lecture d'une structure : la lecture connecte celle de la clé, et un envoi rangé sous
		// une autre rendrait à un abonné la ressource de même numéro d'une structure qui n'est pas la sienne
		if(count(array_unique(array_map(fn(?int $reference): string => var_export($reference, TRUE), $references))) !== 1) {
			self::closeOnMismatch($e, $references);
			return NULL;
		}

		if(
			$eWebhook['postponedUntil'] !== NULL and
			$eWebhook['postponedUntil'] > \Clock::datetime()
		) {
			throw new \queue\TaskPostponed(
				'Webhook #'.$eWebhook['id'].' is set aside after timeouts',
				max(1, (int)ceil((strtotime($eWebhook['postponedUntil']) - \Clock::timestamp()) / 60))
			);
		}

		if(self::countSentByWebhook($eWebhook) >= ApiSetting::WEBHOOK_RATE_LIMIT_MINUTE) {
			throw new \queue\TaskPostponed('Webhook #'.$eWebhook['id'].' has reached its rate limit', 1);
		}

		try {

			$body = self::getBody($e, $eWebhook, $eWebhookEvent, $eAccessToken);

		} catch(\ApiException $exception) {

			self::closeOnRefusal($e, $eWebhook, $exception);
			return NULL;

		}

		$secret = ApiSetting::decryptWebhookSecret($eWebhook['secret']);
		$secretPrevious = NULL;

		// La fin de la double signature se juge ici, pas au passage de la purge qui vide le secret précédent
		if(
			$eWebhook['secretPrevious'] !== NULL and
			$eWebhook['secretPreviousUntil'] !== NULL and
			$eWebhook['secretPreviousUntil'] > \Clock::datetime()
		) {
			$secretPrevious = ApiSetting::decryptWebhookSecret($eWebhook['secretPrevious']);
		}

		$headers = ($secret === NULL) ? NULL : WebhookSignatureLib::getHeaders($e['messageId'], \Clock::timestamp(), $body, $secret, $secretPrevious);

		if($headers === NULL) {
			trigger_error('Webhook #'.$eWebhook['id'].' has an unreadable secret, delivery #'.$e['id'].' is not sent', E_USER_WARNING);
		} else {
			$headers['Content-Type'] = 'application/json';
		}

		return [
			'delivery' => $e,
			'webhook' => $eWebhook,
			'url' => $eWebhook['url'],
			'headers' => $headers,
			'body' => $body
		];

	}

	/**
	 * L'abonnement attend-il encore cet envoi : il existe, il est dans l'état où ce genre d'envoi part,
	 * et, pour un défi ou un message d'essai, son adresse a toujours l'hôte pour lequel ils ont été
	 * demandés. Un événement suit l'adresse du moment, que son défi a validée.
	 */
	private static function isAwaited(WebhookDelivery $e, Webhook $eWebhook): bool {

		if($eWebhook->empty()) {
			return FALSE;
		}

		if($e['kind'] === WebhookDelivery::EVENT) {
			return ($eWebhook['status'] === Webhook::ACTIVE);
		}

		if($e['host'] !== \util\CrawlLib::getHostOutside($eWebhook['url'])) {
			return FALSE;
		}

		return match($e['kind']) {
			WebhookDelivery::VERIFY => ($eWebhook['status'] === Webhook::PENDING and $eWebhook['challenge'] !== NULL),
			WebhookDelivery::TEST => ($eWebhook['status'] === Webhook::ACTIVE),
		};

	}

	/**
	 * Le corps d'un message, en JSON : `type`, `timestamp` et `data`. Un événement porte la ressource telle
	 * que sa route de lecture la rend à la clé de l'abonnement, relue à chaque essai. Un défi porte son
	 * jeton, un message d'essai aucune donnée de la structure. La date est celle de l'événement ou de la
	 * demande, la même à chaque essai.
	 */
	private static function getBody(WebhookDelivery $e, Webhook $eWebhook, WebhookEvent $eWebhookEvent, AccessToken $eAccessToken): string {

		[$type, $createdAt, $data] = match($e['kind']) {

			WebhookDelivery::EVENT => [
				$eWebhookEvent['type'],
				$eWebhookEvent['createdAt'],
				\ApiRoute::read($eWebhook['version'], $eWebhookEvent['resource'], $eWebhookEvent['element'], $eAccessToken, $e['reference'])
			],

			WebhookDelivery::VERIFY => [self::TYPE_VERIFY, $e['createdAt'], ['challenge' => $eWebhook['challenge']]],

			WebhookDelivery::TEST => [self::TYPE_TEST, $e['createdAt'], new \stdClass()],

		};

		$body = json_encode([
			'type' => $type,
			'timestamp' => date('c', strtotime($createdAt)),
			'data' => $data
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		if($body === FALSE) {
			throw new \Exception('The body of webhook delivery #'.$e['id'].' could not be encoded');
		}

		return $body;

	}

	/**
	 * Clôt un envoi qui ne part pas.
	 */
	private static function close(WebhookDelivery $e, string $status, string $error): bool {

		return self::write($e, [
			'status' => $status,
			'error' => $error,
			'nextTryAt' => NULL
		]);

	}

	/**
	 * La seule écriture d'un envoi après sa création, et dit si elle a écrit. La requête porte l'état et le
	 * rang lus : un autre passage qui a écrit entre-temps garde ce qu'il a écrit. D'où un tableau de
	 * valeurs : avec un élément, la condition ne porterait que son id.
	 */
	private static function write(WebhookDelivery $e, array $values): bool {

		return WebhookDelivery::model()
			->whereId($e['id'])
			->whereStatus(WebhookDelivery::PENDING)
			->whereTries($e['tries'])
			->update($values) > 0;

	}

	/**
	 * La clé ne lit plus pour cet abonnement, ou sa structure a perdu l'accès à l'API : l'envoi échoue et
	 * l'abonnement est coupé, ensemble. L'e-mail part après la validation.
	 */
	private static function closeAndDisable(WebhookDelivery $e, Webhook $eWebhook, string $reason): void {

		Webhook::model()->beginTransaction();

		$isDisabled = (
			self::close($e, WebhookDelivery::FAILED, WebhookDelivery::ACCESS) and
			WebhookLib::disable($eWebhook, $reason)
		);

		Webhook::model()->commit();

		if($isDisabled) {
			WebhookLib::mailDisabled($eWebhook, $reason);
		}

	}

	/**
	 * Les `reference` de l'envoi ne disent pas toutes la même structure : un défaut du logiciel, pas un
	 * état de l'intégrateur. Le journal n'en porte que les `reference`.
	 */
	private static function closeOnMismatch(WebhookDelivery $e, array $references): void {

		if(self::close($e, WebhookDelivery::FAILED, WebhookDelivery::STRUCTURE)) {
			trigger_error('Webhook delivery #'.$e['id'].' is closed on mismatched references: '.json_encode($references), E_USER_WARNING);
		}

	}

	/**
	 * Ce qu'un refus de la lecture fait de l'envoi, par son code. Une clé tombée ou un porteur sans droit
	 * coupe l'abonnement, une offre perdue aussi ; une ressource qui n'existe plus ou que la clé ne lit
	 * pas clôt l'envoi sans toucher à l'abonnement. Un refus sans code (`\ResourceApiException`) est celui
	 * d'un identifiant qui n'en est pas un, ou d'un module qui refuse la lecture par une FailAction : la
	 * relire donnerait le même refus. Tout autre refus remonte à la file, avant tout envoi.
	 */
	private static function closeOnRefusal(WebhookDelivery $e, Webhook $eWebhook, \ApiException $exception): void {

		$code = ($exception instanceof \ResourceApiException) ? NULL : $exception->getCode();

		match($code) {

			'invalid_token', 'user_not_allowed' => self::closeAndDisable($e, $eWebhook, Webhook::TOKEN),

			'subscription_required', 'structure_not_allowed' => self::closeAndDisable($e, $eWebhook, Webhook::FEATURE),

			'structure_mismatch' => self::closeOnMismatch($e, ['delivery' => $e['reference'], 'read' => NULL]),

			NULL, 'not_found', 'unexpected_data', 'scope_not_allowed', 'scope_not_open', 'route_not_allowed' => self::close($e, WebhookDelivery::SKIPPED, WebhookDelivery::ACCESS),

			default => throw $exception,

		};

	}

	/**
	 * Porte le message et rend ce qui en revient : `error`, la classe de l'échec ou NULL quand l'adresse
	 * a répondu, `code`, le code HTTP de la réponse, `body`, ses premiers octets, et `time`, la durée en
	 * secondes, résolution du nom comprise.
	 *
	 * L'adresse est jugée à chaque essai (`\util\CrawlLib::resolveOutside()`), et la connexion épinglée sur
	 * l'IP jugée. La durée se mesure à l'horloge de la machine : c'est un temps écoulé, pas une date.
	 */
	public static function send(array $message): array {

		$start = microtime(TRUE);

		$target = \util\CrawlLib::resolveOutside($message['url'], self::getIpsMachine());

		if($target['ip'] === NULL) {

			$time = microtime(TRUE) - $start;

			return [
				'error' => self::getResolveError($target['unknown'], $time),
				'code' => NULL,
				'body' => '',
				'time' => round($time, 3)
			];

		}

		$response = (self::getTransport())($message['url'], $target['ip'], $message['headers'], $message['body']);

		return [
			'error' => ($response['error'] === NULL) ? NULL : self::getCurlError($response['error']),
			'code' => ($response['error'] === NULL) ? $response['code'] : NULL,
			'body' => $response['body'],
			'time' => round(microtime(TRUE) - $start, 3)
		];

	}

	/**
	 * La classe d'une adresse où rien ne part : refusée, ou d'un nom qui ne se résout pas. Une recherche de
	 * nom en échec qui a pris le temps d'une connexion compte comme un délai dépassé, aucun délai ne
	 * bornant le résolveur. Publique pour les tests.
	 */
	public static function getResolveError(bool $unknown, float $time): string {

		if($unknown === FALSE) {
			return WebhookDelivery::ADDRESS;
		}

		return ($time >= \util\CrawlLib::POST_CONNECT_TIMEOUT) ? WebhookDelivery::TIMEOUT : WebhookDelivery::DNS;

	}

	/**
	 * La classe d'un numéro d'erreur de curl. Publique pour les tests.
	 */
	public static function getCurlError(int $error): string {

		if($error === CURLE_OPERATION_TIMEDOUT) {
			return WebhookDelivery::TIMEOUT;
		}

		return in_array($error, self::CURL_TLS, TRUE) ? WebhookDelivery::TLS : WebhookDelivery::CONNECT;

	}

	/**
	 * Un processus scellé ne lit pas les adresses de la machine : NULL, et tout envoi y est refusé.
	 */
	private static function getIpsMachine(): ?array {

		if(\util\CurlLib::isSealed()) {
			return NULL;
		}

		self::$ipsMachine ??= \util\CrawlLib::getIpsMachine();

		return self::$ipsMachine;

	}

	private static function getTransport(): \Closure {

		if(self::$transport !== NULL) {
			return self::$transport;
		}

		self::$transportDefault ??= \util\CrawlLib::getPostRequest('Lime-Webhooks (+'.\Lime::getUrl().')', self::getIpsMachine());

		return self::$transportDefault;

	}

	/**
	 * Écrit le résultat d'un essai et rend les minutes avant le suivant, ou NULL quand l'envoi est clos.
	 * `$e` et `$eWebhook` sont ceux que `prepare()` a relus, `$response` ce que `send()` a rendu.
	 *
	 * Une transaction de la seule base commune. Chaque écriture porte dans sa requête l'état qu'elle
	 * suppose, celle de l'envoi son rang : si un autre passage a écrit entre-temps, rien ne s'écrit ici,
	 * ni sur l'envoi ni sur l'abonnement. La clôture écrit toujours `error`, vide sur un succès.
	 *
	 * Un 2xx est un succès, toute autre réponse un échec, une redirection aussi. La réponse d'un défi
	 * doit renvoyer son jeton (`hasChallenge()`), faute de quoi l'essai échoue et l'abonnement reste en
	 * attente. Un 410 clôt l'envoi et coupe l'abonnement. L'abonnement est coupé pour échec continu sur
	 * le seul essai qui clôt un envoi en échec, quand la série dure depuis `WEBHOOK_FAILURE_DAYS` jours.
	 * Un secret illisible n'ouvre ni série ni coupure : le défaut est chez nous, pas à l'adresse.
	 *
	 * L'e-mail d'une coupure part après la validation. S'il lève, la file rejoue la tâche, que `prepare()`
	 * trouve close.
	 */
	public static function record(WebhookDelivery $e, Webhook $eWebhook, array $response): ?int {

		$e->expects(['id', 'kind', 'tries']);
		$eWebhook->expects(['id', 'reference', 'url', 'challenge']);

		$error = $response['error'];
		$code = $response['code'];

		$isSuccess = ($error === NULL and $code >= 200 and $code < 300);

		if(
			$isSuccess and
			$e['kind'] === WebhookDelivery::VERIFY and
			self::hasChallenge($response['body'], $eWebhook['challenge']) === FALSE
		) {
			$isSuccess = FALSE;
			$error = WebhookDelivery::CHALLENGE;
		}

		$tries = $e['tries'] + 1;
		$isGone = ($error === NULL and $code === 410);

		$triesMaximum = $e->getTriesMaximum();

		$minutes = (
			$isSuccess or
			$isGone or
			$tries >= $triesMaximum
		) ? NULL : self::getDelay($tries);

		if($isSuccess) {
			$status = WebhookDelivery::SUCCESS;
		} else if($minutes === NULL) {
			$status = WebhookDelivery::FAILED;
		} else {
			$status = WebhookDelivery::PENDING;
		}

		$values = [
			'status' => $status,
			'tries' => $tries,
			'nextTryAt' => ($minutes === NULL) ? NULL : date('Y-m-d H:i:s', \Clock::shift('+'.$minutes.' minutes')),
			'code' => $code,
			'time' => $response['time'],
			'error' => $error
		];

		// Seul un essai sans signature ne mesure aucune durée. Une adresse refusée en mesure une : l'essai
		// est daté et compte dans le plafond de la minute, bien qu'aucune connexion ne soit partie
		if($response['time'] !== NULL) {
			$values['sentAt'] = \Clock::datetime();
		}

		$disabledReason = NULL;

		Webhook::model()->beginTransaction();

		if(self::write($e, $values) === FALSE) {

			Webhook::model()->commit();

			return NULL;

		}

		if($isSuccess) {

			if($e['kind'] === WebhookDelivery::VERIFY) {
				WebhookLib::activate($eWebhook, $eWebhook['challenge']);
			} else {
				WebhookLib::recordSuccess($eWebhook);
			}

		} else {

			// Un défi reçu en 2xx sans son jeton est aussi une réponse de l'adresse
			if($error === WebhookDelivery::TIMEOUT) {
				WebhookLib::recordTimeout($eWebhook);
			} else if($response['error'] === NULL) {
				WebhookLib::recordAnswer($eWebhook);
			}

			if(
				$e['kind'] !== WebhookDelivery::VERIFY and
				$error !== WebhookDelivery::SECRET
			) {
				WebhookLib::recordFailure($eWebhook);
			}

			if($isGone) {

				if(WebhookLib::disable($eWebhook, Webhook::GONE)) {
					$disabledReason = Webhook::GONE;
				}

			} else if(
				$minutes === NULL and
				$error !== WebhookDelivery::SECRET
			) {

				if(WebhookLib::disable($eWebhook, Webhook::FAILURE, date('Y-m-d H:i:s', \Clock::shift('-'.ApiSetting::WEBHOOK_FAILURE_DAYS.' days')))) {
					$disabledReason = Webhook::FAILURE;
				}

			}

		}

		Webhook::model()->commit();

		if($disabledReason !== NULL) {
			WebhookLib::mailDisabled($eWebhook, $disabledReason);
		}

		return $minutes;

	}

	/**
	 * La réponse d'un défi renvoie-t-elle son jeton, en JSON sous la clé `challenge`. Ne lève sur aucune
	 * forme de réponse : un corps qui n'est pas du JSON, coupé à la taille lue, ou dont la clé porte autre
	 * chose qu'un texte, ne renvoie pas le jeton.
	 */
	private static function hasChallenge(string $body, ?string $challenge): bool {

		if($challenge === NULL) {
			return FALSE;
		}

		$answer = json_decode($body, TRUE);

		return (
			is_array($answer) and
			is_string($answer['challenge'] ?? NULL) and
			hash_equals($challenge, $answer['challenge'])
		);

	}

	/**
	 * Les minutes avant l'essai qui suit le `$tries`-ième, à `JITTER` pour cent près, une au moins.
	 */
	public static function getDelay(int $tries): int {

		return max(1, (int)round(self::DELAYS[$tries - 1] * (100 + random_int(-self::JITTER, self::JITTER)) / 100));

	}

	/**
	 * Les envois en attente dont l'essai est dû depuis plus d'un jour et qu'aucune tâche ne porte : ils ne
	 * partiront pas, personne ne les remettant en file (`WebhookEventLib::emit()`).
	 */
	public static function getOrphans(): \Collection {
		return self::getOverdue(FALSE);
	}

	/**
	 * Les envois en attente dont l'essai est dû depuis plus d'un jour et dont la tâche existe : un envoi
	 * en retard, que la file n'a pas servi.
	 */
	public static function getStuck(): \Collection {
		return self::getOverdue(TRUE);
	}

	/**
	 * La présence d'une tâche se lit par structure, comme la file range ses tâches. Lu une fois par nuit,
	 * sur l'index (`status`, `nextTryAt`).
	 */
	private static function getOverdue(bool $hasTask): \Collection {

		$cWebhookDelivery = WebhookDelivery::model()
			->select(['id', 'webhook', 'reference', 'kind', 'tries', 'nextTryAt'])
			->whereStatus(WebhookDelivery::PENDING)
			->whereNextTryAt('<', date('Y-m-d H:i:s', \Clock::shift('-1 day')))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$idsByReference = [];

		foreach($cWebhookDelivery as $eWebhookDelivery) {
			$idsByReference[$eWebhookDelivery['reference']][] = $eWebhookDelivery['id'];
		}

		$idsWithTask = [];

		foreach($idsByReference as $reference => $ids) {
			$idsWithTask = array_merge($idsWithTask, \queue\TaskLib::getByElements($reference, self::ACTION, $ids)->getColumn('element'));
		}

		return $cWebhookDelivery->find(fn(WebhookDelivery $eWebhookDelivery) => in_array($eWebhookDelivery['id'], $idsWithTask, TRUE) === $hasTask);

	}

	/**
	 * Les envois dont le dernier essai n'a pas pu être signé, le secret de leur abonnement ne se lisant
	 * pas. Aucun index ne porte `error` : la table se lit en entier, une fois par nuit, bornée par la purge.
	 */
	public static function getUnreadable(): \Collection {

		return WebhookDelivery::model()
			->select(['id', 'webhook', 'reference', 'kind', 'status', 'tries'])
			->whereError(WebhookDelivery::SECRET)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Retire les envois d'événements d'un abonnement qu'on supprime. Ses défis et ses tests restent
	 * jusqu'à la purge : le plafond horaire d'une structure les compte, et supprimer puis recréer un
	 * abonnement ne doit pas le remettre à zéro.
	 */
	public static function deleteByWebhook(Webhook $e): void {

		WebhookDelivery::model()
			->whereWebhook($e)
			->whereKind(WebhookDelivery::EVENT)
			->delete();

	}

	/**
	 * Retire les envois créés avant `$limit`, clos ou non. Aucun index ne porte `createdAt` : la purge de
	 * nuit lit la table en entier, une fois, et retire au plus les envois d'une journée, ceux que la veille
	 * a fait passer la borne.
	 */
	public static function clean(string $limit): void {

		WebhookDelivery::model()
			->whereCreatedAt('<', $limit)
			->delete();

	}

}
?>
