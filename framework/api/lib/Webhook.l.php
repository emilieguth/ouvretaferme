<?php
namespace api;

/**
 * Les abonnements d'une structure aux webhooks de l'API : une adresse, les types d'événements qu'elle
 * reçoit, et la clé personnelle dont les droits relisent la ressource à l'envoi.
 */
class WebhookLib extends WebhookCrud {

	use \Notifiable;

	private static array $types = [];
	private static ?array $catalog = NULL;

	/**
	 * La porte par laquelle un test déclare ses types, à côté des observateurs `getWebhookTypes`, dans la
	 * même forme `[type => ressource]`. La mémoire du catalogue repart de zéro : un type déclaré après la
	 * première lecture y entre.
	 */
	public static function autoload(\Closure $types): void {

		self::$types[] = $types;
		self::$catalog = NULL;

	}

	/**
	 * Le catalogue : pour chaque type d'événement que les packages déclarent, la ressource que son message
	 * porte, sous le nom de sa route de lecture (`sale` pour `sale/{id}`). Un type n'envoie qu'une ressource :
	 * l'enveloppe d'un message ne la nomme pas.
	 *
	 * Aucune route n'est chargée ici, la page des clés et chaque émission lisant le catalogue : qu'une
	 * ressource déclarée ait une route de lecture est tenu par un test (`WebhookTest::testCatalogIsReadable()`).
	 *
	 * ⚠️ Un nom tient dans la colonne `type` de l'événement, et une ressource dans sa colonne `resource`. Le
	 * schéma en donne les bornes, mais les colonnes, des `varchar(255)`, ne les tiennent pas, et
	 * `WebhookEventLib::emit()` écrit sans `build()`.
	 *
	 * @return array<string, string>
	 */
	public static function getTypes(): array {

		if(self::$catalog !== NULL) {
			return self::$catalog;
		}

		[, $lengthType] = WebhookEvent::model()->getPropertyRange('type');
		[, $lengthResource] = WebhookEvent::model()->getPropertyRange('resource');

		// Publié seulement entier : un refus laisserait sinon une carte partielle, que les lectures
		// suivantes prendraient pour le catalogue.
		$catalog = [];

		$declarations = self::notify('getWebhookTypes');

		foreach(self::$types as $types) {
			$declarations[] = $types();
		}

		foreach($declarations as $declaration) {

			foreach($declaration as $type => $resource) {

				if(array_key_exists($type, $catalog)) {
					throw new \Exception('Webhook type '.$type.' is declared twice');
				}

				if(mb_strlen($type) > $lengthType) {
					throw new \Exception('Webhook type '.$type.' exceeds '.$lengthType.' characters, the size of the column that stores it');
				}

				if(mb_strlen($resource) > $lengthResource) {
					throw new \Exception('Resource '.$resource.' of webhook type '.$type.' exceeds '.$lengthResource.' characters, the size of the column that stores it');
				}

				$catalog[$type] = $resource;

			}

		}

		self::$catalog = $catalog;

		return self::$catalog;

	}

	/**
	 * Le scope de lecture que chaque type du catalogue demande à la clé d'un abonnement : celui de la route
	 * de lecture de sa ressource, sous `$version`, la version que l'abonnement porte ou portera.
	 *
	 * Charge les routes de l'API (`\ApiRoute::getReadScope()`), d'où son usage borné à la souscription, son
	 * panneau compris : ni la page des clés ni l'émission ne l'appellent.
	 *
	 * @return array<string, string>
	 */
	public static function getTypeScopes(string $version): array {

		return array_map(fn(string $resource): string => \ApiRoute::getReadScope($version, $resource), self::getTypes());

	}

	/**
	 * Parmi `$types`, des types du catalogue, ceux que les scopes d'une clé ne lisent pas sous `$version`,
	 * chacun avec le scope de lecture qui lui manque. Le panneau de souscription ferme ces types dès le choix
	 * de la clé, et `build()` les refuse (`Webhook::token.scope`).
	 *
	 * @return array<string, string>
	 */
	public static function getTypesUnreadable(array $types, array $scopes, string $version): array {

		$typeScopes = self::getTypeScopes($version);
		$typesUnreadable = [];

		foreach($types as $type) {

			if(ApiSetting::hasScope($scopes, $typeScopes[$type]) === FALSE) {
				$typesUnreadable[$type] = $typeScopes[$type];
			}

		}

		return $typesUnreadable;

	}

	#[\Override]
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['url', 'types', 'token'];
	}

	/**
	 * Les abonnements d'une structure, pour son écran, par id. Ni secret ni défi dans la sélection : ce
	 * qu'elle ne charge pas ne sort pas par l'écran.
	 */
	public static function getByReference(int $reference): \Collection {

		return Webhook::model()
			->select(Webhook::getSelectionScreen())
			->whereReference($reference)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Un abonnement de la structure, par son id, dans la sélection de `getByReference()`. Vide pour l'id
	 * d'un abonnement d'une autre structure.
	 */
	public static function getByIdAndReference(int $id, int $reference): Webhook {

		return Webhook::model()
			->select(Webhook::getSelectionScreen())
			->whereId($id)
			->whereReference($reference)
			->get();

	}

	/**
	 * Une page des abonnements de toutes les structures, pour l'admin du site, et leur nombre. Ni secret ni
	 * défi dans la sélection, comme pour l'écran d'une structure. Ceux qui appellent un geste viennent
	 * d'abord : en échec, coupés, en attente, puis actifs et suspendus. `status` est un état de la base ou
	 * `failing`, un abonnement actif en échec (`Webhook::isFailing()`), qu'`active` écarte alors.
	 *
	 * Seule `reference` porte un index : sans elle, la table se lit en entier, bornée à `WEBHOOK_LIMIT`
	 * abonnements par structure.
	 */
	public static function getForAdmin(\Search $search, int $page, int $number): array {

		$status = $search->get('status');
		$failingBefore = Webhook::getFailingBefore();

		$cWebhook = Webhook::model()
			->select(Webhook::getSelectionScreen())
			->whereReference($search->get('reference'), if: $search->get('reference') !== NULL)
			->whereStatus(($status === 'failing') ? Webhook::ACTIVE : $status, if: $status !== NULL)
			->whereFailingSince('<=', $failingBefore, if: $status === 'failing')
			->or(
				fn() => $this->whereFailingSince(NULL),
				fn() => $this->whereFailingSince('>', $failingBefore),
				if: $status === Webhook::ACTIVE
			)
			->option('count')
			->sort(new \Sql('(m1.status = \''.Webhook::ACTIVE.'\' AND m1.failingSince IS NOT NULL AND m1.failingSince <= \''.$failingBefore.'\') DESC, FIELD(m1.status, \''.Webhook::DISABLED.'\', \''.Webhook::PENDING.'\', \''.Webhook::ACTIVE.'\', \''.Webhook::PAUSED.'\'), m1.id DESC'))
			->getCollection($page * $number, $number);

		$nWebhook = Webhook::model()->found();

		foreach($cWebhook as $eWebhook) {
			$eWebhook['hostShown'] = self::getHostShown($eWebhook);
		}

		return [$cWebhook, $nWebhook];

	}

	/**
	 * L'hôte qu'un écran montre d'une adresse, comme l'écran d'une structure le lit, NULL pour une adresse
	 * illisible.
	 */
	public static function getHostShown(Webhook $e): ?string {

		$e->expects(['url']);

		$address = \util\CrawlLib::getHostAndPath($e['url']);

		return ($address === NULL) ? NULL : $address['host'];

	}

	/**
	 * Les ids des abonnements dont l'hôte contient ce texte, sans égard à la casse, pour la recherche des
	 * envois de l'admin. Le `LIKE` ne fait que réduire la lecture aux adresses qui contiennent ce texte : il
	 * touche aussi le chemin et les paramètres, qui valent souvent un secret, et c'est l'hôte lu en PHP qui
	 * décide. La colonne compare en binaire, d'où `LOWER()`.
	 *
	 * @return int[]
	 */
	public static function getIdsByHost(string $host, ?int $reference): array {

		$cWebhook = Webhook::model()
			->select('id', 'url')
			->whereReference($reference, if: $reference !== NULL)
			->where(new \Sql('LOWER(m1.url)'), 'LIKE', '%'.mb_strtolower($host).'%')
			->getCollection();

		$host = mb_strtolower($host);
		$ids = [];

		foreach($cWebhook as $eWebhook) {

			$hostShown = self::getHostShown($eWebhook);

			if($hostShown !== NULL and str_contains(mb_strtolower($hostShown), $host)) {
				$ids[] = $eWebhook['id'];
			}

		}

		return $ids;

	}

	/**
	 * Lit sous verrou les abonnements d'une structure, en tête de la transaction d'un geste qui en crée un
	 * ou tire un défi, un message ou un renvoi : la limite d'abonnements et le plafond horaire se comptent
	 * ensuite sans qu'un autre geste de la même structure compte en même temps. Rend l'état de chacun, la
	 * raison de sa coupure et sa clé, relus sous le verrou, par id.
	 *
	 * ⚠️ L'ordre des verrous est l'abonnement, puis l'envoi. `WebhookDeliveryLib::record()` tient l'envoi
	 * puis l'abonnement sans former de cycle avec un renvoi : `WebhookDeliveryLib::resend()` ne vise qu'un
	 * envoi en échec, qu'aucun essai n'écrit plus (mesuré à deux connexions le 2026-11-22).
	 *
	 * ⚠️ Sur une référence sans abonnement, `FOR UPDATE` ne prend qu'un verrou d'intervalle, que deux
	 * connexions tiennent ensemble : deux `issue()` simultanés peuvent alors s'interbloquer, et l'un lève
	 * `DeadLockException` sans rien écrire (8 tours sur 20, deux `issue()` lancés à la même microseconde,
	 * mesure du 2026-11-22). La levée est laissée telle quelle, décidé le 2026-11-22 : `Ajax.Query` bloque
	 * déjà le double envoi d'un formulaire, il reste deux onglets ou deux administrateurs dans la même seconde.
	 */
	public static function lockByReference(int $reference): \Collection {

		return Webhook::model()
			->select(['id', 'status', 'disabledReason', 'token'])
			->whereReference($reference)
			->option('for-update')
			->getCollection(index: 'id');

	}

	/**
	 * L'abonnement relu sous le verrou de `lockByReference()` est-il encore dans cet état ; sinon le
	 * fail `changed`, qui demande de relire l'abonnement.
	 */
	public static function hasStatusLocked(\Collection $cWebhookLocked, Webhook $e, string $status): bool {

		if(
			$cWebhookLocked->offsetExists($e['id']) and
			$cWebhookLocked[$e['id']]['status'] === $status
		) {
			return TRUE;
		}

		Webhook::fail('changed');
		return FALSE;

	}

	/**
	 * Fermée : un abonnement nait par `issue()`, qui tient la limite, chiffre le secret et tire le défi.
	 * La porte héritée, qu'un `doCreate()` ou l'API générique appelleraient seule, contournerait les trois
	 * (même forme que `StructureLib::delete()`, `base/structure/lib/Structure.l.php`).
	 */
	#[\Override]
	public static function create(Webhook $e): void {

		throw new \UnsupportedException();

	}

	/**
	 * Enregistre l'abonnement construit par `build()` sur `getPropertiesCreate()`, `reference` posée par
	 * l'appelant, avec son défi et la tâche qui l'envoie, et rend son secret de signature en clair : c'est
	 * la seule fois, la base n'en garde que le chiffré. NULL sur un refus.
	 *
	 * La limite compte les abonnements de la structure dans leurs quatre états, relus sous verrou dans la
	 * transaction : une seconde création attend la première et compte son abonnement, hors du premier
	 * abonnement d'une structure (`lockByReference()`). Le plafond des défis se compte sous le même verrou.
	 * Chaque refus referme la transaction.
	 */
	public static function issue(Webhook $e): ?string {

		$e->expects(['reference', 'url', 'types', 'token']);

		// Une installation scellée n'appelle personne : un abonnement n'y recevrait jamais son défi.
		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return NULL;
		}

		$secret = WebhookSignatureLib::SECRET_PREFIX.base64_encode(random_bytes(WebhookSignatureLib::SECRET_SIZE));

		$e['secret'] = ApiSetting::encryptWebhookSecret($secret);
		$e['challenge'] = bin2hex(random_bytes(32));
		$e['version'] = ApiSetting::getVersionLatest();
		$e['status'] = Webhook::PENDING;
		$e['statusAt'] = \Clock::datetime();

		Webhook::model()->beginTransaction();

		if(self::lockByReference($e['reference'])->count() >= ApiSetting::WEBHOOK_LIMIT) {

			Webhook::model()->commit();

			Webhook::fail('limit');
			return NULL;

		}

		if(WebhookDeliveryLib::countChallengesByReference($e['reference']) >= ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR) {

			Webhook::model()->commit();

			Webhook::fail('challengeLimit');
			return NULL;

		}

		parent::create($e);

		WebhookDeliveryLib::createVerify($e);

		Webhook::model()->commit();

		return $secret;

	}

	/**
	 * L'adresse a renvoyé le jeton de son défi : l'abonnement devient actif. La requête porte l'état et
	 * le jeton lus, pour qu'un défi d'avant un changement d'adresse n'active pas la nouvelle. Les colonnes
	 * s'écrivent ici, sans `update()`, qui ne borne rien.
	 */
	public static function activate(Webhook $e, string $challenge): bool {

		return Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::PENDING)
			->whereChallenge($challenge)
			->update([
				'status' => Webhook::ACTIVE,
				'statusAt' => \Clock::datetime(),
				'challenge' => NULL,
				'timeouts' => 0,
				'updatedAt' => \Clock::datetime()
			]) > 0;

	}

	/**
	 * Relance la vérification d'un abonnement en attente dont aucun défi n'est en cours : un jeton neuf,
	 * et un défi, compté au plafond horaire de la structure. Le secret ne change pas. Dit si le défi est
	 * parti, et lève `changed` quand l'abonnement n'est plus en attente ou qu'un défi est déjà en cours.
	 */
	public static function verify(Webhook $e): bool {

		$e->expects(['id', 'reference', 'url']);

		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return FALSE;
		}

		Webhook::model()->beginTransaction();

		if(
			self::hasStatusLocked(self::lockByReference($e['reference']), $e, Webhook::PENDING) === FALSE or
			self::acceptChallenge($e['reference']) === FALSE
		) {
			Webhook::model()->commit();
			return FALSE;
		}

		if(WebhookDeliveryLib::hasVerifyPending($e)) {

			Webhook::model()->commit();

			Webhook::fail('changed');
			return FALSE;

		}

		$e['challenge'] = bin2hex(random_bytes(32));

		Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::PENDING)
			->update([
				'challenge' => $e['challenge'],
				'timeouts' => 0,
				'postponedUntil' => NULL,
				'updatedAt' => \Clock::datetime()
			]);

		WebhookDeliveryLib::createVerify($e);

		Webhook::model()->commit();

		return TRUE;

	}

	/**
	 * Réactive un abonnement coupé : il repart en attente, avec un jeton neuf et un défi compté au plafond
	 * horaire, et la série d'échecs effacée. Le secret ne change pas. `$e['token']` est la clé qu'il
	 * portera, la sienne ou celle que l'appelant a construite par `build()` : elle est rejugée sous le
	 * verrou, une clé pouvant tomber entre l'écran et le geste. Un abonnement coupé pour sa clé ne repart
	 * pas sous elle, même redevenue valable : la raison et la clé enregistrées sont relues sous le même
	 * verrou, l'écran ayant pu lire une autre coupure.
	 */
	public static function enable(Webhook $e): bool {

		$e->expects(['id', 'reference', 'url', 'token']);

		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return FALSE;
		}

		Webhook::model()->beginTransaction();

		$cWebhookLocked = self::lockByReference($e['reference']);

		if(
			self::hasStatusLocked($cWebhookLocked, $e, Webhook::DISABLED) === FALSE or
			self::acceptChallenge($e['reference']) === FALSE
		) {
			Webhook::model()->commit();
			return FALSE;
		}

		$eWebhookLocked = $cWebhookLocked[$e['id']];

		$eAccessToken = AccessTokenLib::getById($e['token']['id'], [
			'reference', 'revoked', 'expiryDateTime',
			'client' => ['isPersonal', 'isOfficial']
		]);

		if(
			$eAccessToken->empty() or
			$eAccessToken['reference'] !== $e['reference'] or
			$eAccessToken->acceptWebhook() === FALSE or
			(
				$eWebhookLocked['disabledReason'] === Webhook::TOKEN and
				$eWebhookLocked['token']->is($e['token'])
			)
		) {

			Webhook::model()->commit();

			Webhook::fail('token.check');
			return FALSE;

		}

		$e['challenge'] = bin2hex(random_bytes(32));

		Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::DISABLED)
			->update([
				'token' => $e['token'],
				'challenge' => $e['challenge'],
				'status' => Webhook::PENDING,
				'statusAt' => \Clock::datetime(),
				'disabledReason' => NULL,
				'failingSince' => NULL,
				'timeouts' => 0,
				'postponedUntil' => NULL,
				'updatedAt' => \Clock::datetime()
			]);

		WebhookDeliveryLib::createVerify($e);

		Webhook::model()->commit();

		return TRUE;

	}

	/**
	 * Le plafond horaire des défis, des messages d'essai et des renvois de la structure, compté sous le
	 * verrou de `lockByReference()` ; sinon le fail `challengeLimit`.
	 */
	public static function acceptChallenge(int $reference): bool {

		if(WebhookDeliveryLib::countChallengesByReference($reference) < ApiSetting::WEBHOOK_CHALLENGE_LIMIT_HOUR) {
			return TRUE;
		}

		Webhook::fail('challengeLimit');
		return FALSE;

	}

	/**
	 * Suspend un abonnement actif : aucun événement ne lui part plus, et ceux qui surviennent pendant la
	 * suspension ne lui partiront pas. Lève `changed` quand il n'est plus actif.
	 */
	public static function pause(Webhook $e): bool {

		return self::move($e, Webhook::ACTIVE, [
			'status' => Webhook::PAUSED
		]);

	}

	/**
	 * Reprend un abonnement suspendu. La série d'échecs d'avant la suspension et la mise à l'écart pour
	 * délais dépassés repartent de zéro : l'adresse n'a reçu aucun message pendant la suspension. Lève
	 * `changed` quand il n'est plus suspendu.
	 */
	public static function resume(Webhook $e): bool {

		// Une installation scellée n'appelle personne : les événements d'un abonnement repris n'y partiraient pas
		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return FALSE;
		}

		return self::move($e, Webhook::PAUSED, [
			'status' => Webhook::ACTIVE,
			'failingSince' => NULL,
			'timeouts' => 0,
			'postponedUntil' => NULL
		]);

	}

	/**
	 * Fait passer un abonnement d'un état à un autre, la requête portant l'état lu. Un tableau de valeurs :
	 * avec un élément, la condition ne porterait que son id.
	 */
	private static function move(Webhook $e, string $status, array $values): bool {

		$moved = Webhook::model()
			->whereId($e['id'])
			->whereStatus($status)
			->update($values + [
				'statusAt' => \Clock::datetime(),
				'updatedAt' => \Clock::datetime()
			]) > 0;

		if($moved === FALSE) {
			Webhook::fail('changed');
		}

		return $moved;

	}

	/**
	 * Coupe un abonnement, et dit si cet appel l'a coupé : un abonnement déjà coupé garde sa raison.
	 *
	 * Avec `$failingBefore`, la coupure pour échec continu : elle ne vaut que pour un abonnement actif dont
	 * la série d'échecs a commencé avant cette date, la requête le portant pour qu'un succès écrit par un
	 * autre passage depuis la lecture l'empêche. Les colonnes s'écrivent ici, sans `update()`, qui ne borne
	 * rien.
	 */
	public static function disable(Webhook $e, string $reason, ?string $failingBefore = NULL): bool {

		return Webhook::model()
			->whereId($e['id'])
			->whereStatus('IN', [Webhook::PENDING, Webhook::ACTIVE, Webhook::PAUSED], if: $failingBefore === NULL)
			->whereStatus(Webhook::ACTIVE, if: $failingBefore !== NULL)
			->whereFailingSince('<=', $failingBefore, if: $failingBefore !== NULL)
			->update([
				'status' => Webhook::DISABLED,
				'statusAt' => \Clock::datetime(),
				'disabledReason' => $reason,
				'updatedAt' => \Clock::datetime()
			]) > 0;

	}

	/**
	 * Les quatre écritures qu'un essai fait sur son abonnement (`WebhookDeliveryLib::record()`), chacune
	 * bornée dans sa requête à l'état qu'elle suppose, d'où un tableau de valeurs : avec un élément, la
	 * condition ne porterait que son id.
	 *
	 * Un message reçu ferme la série d'échecs.
	 */
	public static function recordSuccess(Webhook $e): void {

		Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::ACTIVE)
			->update([
				'failingSince' => NULL,
				'lastSuccessAt' => \Clock::datetime(),
				'timeouts' => 0
			]);

	}

	/**
	 * Le premier échec ouvre la série, les suivants n'en changent pas la date.
	 */
	public static function recordFailure(Webhook $e): void {

		Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::ACTIVE)
			->whereFailingSince(NULL)
			->update([
				'failingSince' => \Clock::datetime()
			]);

	}

	/**
	 * Un délai dépassé de plus. Au `WEBHOOK_TIMEOUTS`-ième de suite, rien ne se connecte plus à l'adresse
	 * pendant `WEBHOOK_POSTPONE_MINUTES` minutes, et chaque délai dépassé ensuite repousse d'autant. Le
	 * compte s'arrête au seuil.
	 */
	public static function recordTimeout(Webhook $e): void {

		Webhook::model()
			->whereId($e['id'])
			->whereStatus('IN', [Webhook::PENDING, Webhook::ACTIVE])
			->whereTimeouts('<', ApiSetting::WEBHOOK_TIMEOUTS)
			->update([
				'timeouts' => new \Sql('timeouts + 1')
			]);

		Webhook::model()
			->whereId($e['id'])
			->whereStatus('IN', [Webhook::PENDING, Webhook::ACTIVE])
			->whereTimeouts('>=', ApiSetting::WEBHOOK_TIMEOUTS)
			->update([
				'postponedUntil' => date('Y-m-d H:i:s', \Clock::shift('+'.ApiSetting::WEBHOOK_POSTPONE_MINUTES.' minutes'))
			]);

	}

	/**
	 * L'adresse a répondu sans que le message soit reçu : les délais dépassés ne sont plus de suite.
	 */
	public static function recordAnswer(Webhook $e): void {

		Webhook::model()
			->whereId($e['id'])
			->whereStatus('IN', [Webhook::PENDING, Webhook::ACTIVE])
			->whereTimeouts('>', 0)
			->update([
				'timeouts' => 0
			]);

	}

	/**
	 * Prévient les administrateurs de la structure que son abonnement est coupé. Après la validation de
	 * la coupure, jamais dans sa transaction : un e-mail parti ne s'annule pas.
	 */
	public static function mailDisabled(Webhook $e, string $reason): void {

		$e->expects(['reference', 'url']);

		self::mail($e['reference'], new WebhookUi()->getDisabledMail(self::getHost($e), $reason));

	}

	private static function mail(int $reference, array $format): void {

		foreach(ApiSetting::getWebhookAdminEmails($reference) as $email) {
			ApiSetting::mail($email, $format);
		}

	}

	/**
	 * L'hôte d'un abonnement, seule part de son adresse qu'un e-mail porte : le chemin et les paramètres
	 * d'une adresse de webhook valent souvent un secret.
	 */
	private static function getHost(Webhook $e): string {
		return \util\CrawlLib::getHostOutside($e['url']) ?? '';
	}

	/**
	 * Coupe les abonnements dont la clé est révoquée, expirée ou supprimée, sans attendre qu'un envoi le
	 * découvre, et prévient leurs administrateurs. La table se lit en entier, une fois par nuit, bornée à
	 * `WEBHOOK_LIMIT` lignes par structure.
	 */
	public static function disableByToken(): void {

		$cWebhook = self::getLive();

		$cAccessToken = AccessToken::model()
			->select([
				'id', 'revoked', 'expiryDateTime',
				'client' => ['isPersonal', 'isOfficial']
			])
			->whereId('IN', $cWebhook->getColumnCollection('token'))
			->getCollection(index: 'id');

		foreach($cWebhook as $eWebhook) {

			if(
				$cAccessToken->offsetExists($eWebhook['token']['id']) and
				$cAccessToken[$eWebhook['token']['id']]->acceptWebhook()
			) {
				continue;
			}

			if(self::disable($eWebhook, Webhook::TOKEN)) {
				self::mailDisabled($eWebhook, Webhook::TOKEN);
			}

		}

	}

	/**
	 * Prévient les administrateurs d'un abonnement en échec depuis `WEBHOOK_FAILING_NOTICE_DAYS` jours :
	 * une série ouverte depuis ce nombre de jours, à un jour près, pour un passage par nuit. Une nuit sans
	 * passage saute l'e-mail de ses abonnements. L'écran dit l'abonnement en échec au même seuil
	 * (`Webhook::isFailing()`).
	 */
	public static function mailFailing(): void {

		$cWebhook = Webhook::model()
			->select(['id', 'reference', 'url', 'failingSince'])
			->whereStatus(Webhook::ACTIVE)
			->whereFailingSince('<=', date('Y-m-d H:i:s', \Clock::shift('-'.ApiSetting::WEBHOOK_FAILING_NOTICE_DAYS.' days')))
			->whereFailingSince('>', date('Y-m-d H:i:s', \Clock::shift('-'.(ApiSetting::WEBHOOK_FAILING_NOTICE_DAYS + 1).' days')))
			->getCollection();

		foreach($cWebhook as $eWebhook) {
			self::mail($eWebhook['reference'], new WebhookUi()->getFailingMail(self::getHost($eWebhook), $eWebhook['failingSince']));
		}

	}

	/**
	 * Prévient, `WEBHOOK_TOKEN_NOTICE_DAYS` jours avant, que la clé d'abonnements expire : un e-mail par
	 * clé, qui nomme les hôtes de ses abonnements. La fenêtre est d'un jour, pour un passage par nuit.
	 */
	public static function mailTokenExpiring(): void {

		$cWebhook = self::getLive();

		$cAccessToken = AccessToken::model()
			->select(['id', 'reference', 'name', 'expiryDateTime'])
			->whereId('IN', $cWebhook->getColumnCollection('token'))
			->whereRevoked(FALSE)
			->whereExpiryDateTime('>', date('Y-m-d H:i:s', \Clock::shift('+'.(ApiSetting::WEBHOOK_TOKEN_NOTICE_DAYS - 1).' days')))
			->whereExpiryDateTime('<=', date('Y-m-d H:i:s', \Clock::shift('+'.ApiSetting::WEBHOOK_TOKEN_NOTICE_DAYS.' days')))
			->getCollection(index: 'id');

		$hostsByToken = [];

		foreach($cWebhook as $eWebhook) {

			// L'e-mail part à la structure de la clé : un abonnement rangé sous une autre n'y est pas nommé
			if(
				$cAccessToken->offsetExists($eWebhook['token']['id']) and
				$cAccessToken[$eWebhook['token']['id']]['reference'] === $eWebhook['reference']
			) {
				$hostsByToken[$eWebhook['token']['id']][] = self::getHost($eWebhook);
			}

		}

		foreach($hostsByToken as $tokenId => $hosts) {

			$eAccessToken = $cAccessToken[$tokenId];

			self::mail($eAccessToken['reference'], new WebhookUi()->getTokenExpiringMail($eAccessToken['name'], $eAccessToken['expiryDateTime'], array_values(array_unique($hosts))));

		}

	}

	/**
	 * Les abonnements que rien n'a coupé, avec leur clé.
	 */
	private static function getLive(): \Collection {

		return Webhook::model()
			->select(['id', 'reference', 'url', 'token'])
			->whereStatus('IN', [Webhook::PENDING, Webhook::ACTIVE, Webhook::PAUSED])
			->getCollection();

	}

	/**
	 * Les abonnements d'une structure à qui un événement peut partir. Ni secret ni défi dans la
	 * sélection : l'émission n'en a pas l'usage, et ce qu'elle ne charge pas ne sort pas par elle. Relu à
	 * chaque appel, un processus pouvant servir plusieurs structures.
	 */
	public static function getActiveByReference(int $reference): \Collection {

		return Webhook::model()
			->select(['id', 'reference', 'types'])
			->whereReference($reference)
			->whereStatus(Webhook::ACTIVE)
			->getCollection();

	}

	/**
	 * Remplace le secret de signature d'un abonnement actif et rend le nouveau en clair, une seule fois.
	 * L'ancien signe encore pendant `WEBHOOK_ROTATION_HOURS`, le temps pour l'intégrateur de poser le
	 * nouveau sans perdre un message. NULL sur un refus : le fail `rotation` tant que l'ancien signe
	 * encore, une seconde rotation lui retirant ce délai, et `changed` quand l'abonnement n'est plus actif.
	 *
	 * L'ancien secret se recopie dans la requête qui écrit, jamais depuis l'élément : c'est celui de la
	 * base que l'intégrateur a posé.
	 */
	public static function rotate(Webhook $e): ?string {

		$e->expects(['id']);

		// Une installation scellée, comme le bac à sable, copie les abonnements de la production sans rien leur
		// envoyer : le secret qu'elle montrerait, posé sur le serveur d'en face, ferait refuser ceux de la production
		if(\util\CurlLib::isSealed()) {
			Webhook::fail('sealed');
			return NULL;
		}

		$secret = WebhookSignatureLib::SECRET_PREFIX.base64_encode(random_bytes(WebhookSignatureLib::SECRET_SIZE));

		// MySQL écrit les colonnes dans l'ordre : `secretPrevious` reçoit le secret d'avant, puis `secret` le neuf
		$rotated = Webhook::model()
			->whereId($e['id'])
			->whereStatus(Webhook::ACTIVE)
			->or(
				fn() => $this->whereSecretPreviousUntil(NULL),
				fn() => $this->whereSecretPreviousUntil('<=', \Clock::datetime())
			)
			->update([
				'secretPrevious' => new \Sql('secret'),
				'secretPreviousUntil' => date('Y-m-d H:i:s', \Clock::shift('+'.ApiSetting::WEBHOOK_ROTATION_HOURS.' hours')),
				'secret' => ApiSetting::encryptWebhookSecret($secret),
				'updatedAt' => \Clock::datetime()
			]) > 0;

		if($rotated) {
			return $secret;
		}

		$eWebhook = Webhook::model()
			->select(['status', 'secretPreviousUntil'])
			->whereId($e['id'])
			->get();

		if(
			$eWebhook->notEmpty() and
			$eWebhook['status'] === Webhook::ACTIVE
		) {
			Webhook::fail('rotation');
		} else {
			Webhook::fail('changed');
		}

		return NULL;

	}

	/**
	 * Fermée : un abonnement change d'adresse, d'événements ou de clé par des gestes qui ne sont pas
	 * encore écrits, chacun avec ce qu'il remet en jeu (le défi d'une adresse neuve). La porte héritée
	 * écrirait n'importe quelle colonne sans rien rejuger.
	 */
	#[\Override]
	public static function update(Webhook $e, array $properties): void {

		throw new \UnsupportedException();

	}

	#[\Override]
	public static function updateCollection(\Collection $c, Webhook $e, array $properties): void {

		throw new \UnsupportedException();

	}

	#[\Override]
	public static function delete(Webhook $e): void {

		Webhook::model()->beginTransaction();

		WebhookDeliveryLib::deleteByWebhook($e);

		parent::delete($e);

		Webhook::model()->commit();

	}

	/**
	 * Vide les secrets précédents dont la double signature est finie. Aucun index ne porte
	 * `secretPreviousUntil` : la table se lit en entier, bornée à `WEBHOOK_LIMIT` lignes par structure, et
	 * un passage vide au plus les secrets des rotations de la veille.
	 */
	public static function clean(): void {

		// Une écriture de masse garde un tableau de valeurs : avec un élément, la condition porterait son id.
		Webhook::model()
			->whereSecretPreviousUntil('<', \Clock::datetime())
			->update([
				'secretPrevious' => NULL,
				'secretPreviousUntil' => NULL
			]);

	}

}
?>
