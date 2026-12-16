<?php
namespace api;

class ApiSetting extends \Settings {

	const VERSIONS = [
		'0.1beta'
	];

	const RATE_LIMIT_SECOND = 8;
	const RATE_LIMIT_MINUTE = 200;
	const RATE_LIMIT_DAY = 500;

	/* Le plafond d'un jeton officiel, par personne (`RateLimitLib::validateAccessToken()`). L'application officielle
	   envoie une opération par appel : au retour du réseau, jusqu'à 180 opérations d'affilée, et 4 appels pour se
	   rouvrir, d'où 300 par minute (×1,6). Le jour suit le record d'une structure, 242 opérations, multiplié par 8. */
	const RATE_LIMIT_USER_SECOND = 10;
	const RATE_LIMIT_USER_MINUTE = 300;
	const RATE_LIMIT_USER_DAY = 2000;

	const IS_API_ACTIVE = TRUE;

	/* L'écriture s'ouvre après la lecture, et d'abord aux seules références que l'application désigne
	   (ApiInternalData::acceptScope()). Fermée, elle refuse tout scope *:write à l'appel, ce qui vaut
	   aussi pour un jeton émis avant la fermeture : ses scopes sont relus dans le jeton signé. */
	const IS_API_WRITE_ACTIVE = (LIME_ENV === ENV_DEV);

	/* Durées de conservation du journal des appels API, appliquées par le cron api/cron/clean. Le
	   corps d'une réponse réussie s'efface avant sa ligne : mesuré le 02/10/2026 sur le journal d'une
	   seule structure, 23,8 Ko en moyenne contre 144 octets pour un corps d'erreur, que le
	   diagnostic garde aussi longtemps que la ligne qui le porte. */
	const LOG_RETENTION_DAYS = 14;
	const LOG_BODY_RETENTION_HOURS = 24;

	/* Webhooks. Un envoi et son événement se gardent `WEBHOOK_RETENTION_DAYS` jours, purgés par le cron
	   api/cron/clean. Une structure tient au plus `WEBHOOK_LIMIT` abonnements, tous états confondus. Après
	   une rotation, le secret précédent signe encore `WEBHOOK_ROTATION_HOURS` heures. */
	const WEBHOOK_RETENTION_DAYS = 14;
	const WEBHOOK_LIMIT = 20;
	const WEBHOOK_ROTATION_HOURS = 24;

	/* L'envoi. Un abonnement reçoit au plus `WEBHOOK_RATE_LIMIT_MINUTE` messages par minute, l'excédent
	   attend la minute suivante. Une structure demande au plus `WEBHOOK_CHALLENGE_LIMIT_HOUR` défis et
	   messages d'essai par heure, tous hôtes confondus. Après `WEBHOOK_TIMEOUTS` délais dépassés de suite,
	   rien ne se connecte à l'adresse pendant `WEBHOOK_POSTPONE_MINUTES` minutes. Un abonnement en échec
	   depuis `WEBHOOK_FAILURE_DAYS` jours est coupé, et ses administrateurs sont prévenus
	   `WEBHOOK_TOKEN_NOTICE_DAYS` jours avant l'expiration de sa clé. Une série d'échecs ouverte depuis
	   `WEBHOOK_FAILING_NOTICE_DAYS` jours fait partir l'e-mail aux administrateurs et dit l'abonnement en
	   échec à l'écran. Valeurs estimées (décidé le 2026-11-22), aucun envoi n'étant encore parti. */
	const WEBHOOK_RATE_LIMIT_MINUTE = 60;
	const WEBHOOK_CHALLENGE_LIMIT_HOUR = 5;
	const WEBHOOK_TIMEOUTS = 3;
	const WEBHOOK_POSTPONE_MINUTES = 30;
	const WEBHOOK_FAILURE_DAYS = 5;
	const WEBHOOK_FAILING_NOTICE_DAYS = 1;
	const WEBHOOK_TOKEN_NOTICE_DAYS = 30;

	/* Utilisé pour identifier les accès API sans OAuth */
	const PERSONAL_CLIENT_ID = 'personal-access';

	/* Scopes proposés pour les clés API personnelles : cinq domaines en lecture et en écriture, et deux usages
	   que la page des clés propose seuls. Les justificatifs (décidé le 2026-11-03) : une clé qui dépose des
	   pièces sans rien lire de la comptabilité, leur écriture étant leur dépôt. Les abonnements aux webhooks
	   (décidé le 2026-11-25) : une clé n'y lit et n'y écrit que les siens, et seule une clé personnelle en
	   tient (`AccessToken::acceptWebhook()`), donc l'usage n'est d'aucun client OAuth. */
	const PERSONAL_SCOPE_NAMES = [
		'general:read', 'general:write',
		'general.webhooks:read', 'general.webhooks:write',
		'production:read', 'production:write',
		'commercialisation:read', 'commercialisation:write',
		'accounting:read', 'accounting:write',
		'accounting.proof:read', 'accounting.proof:write',
		'learning:read', 'learning:write',
	];

	/* Scopes d'usage, plus étroits qu'un domaine, que seul un client OAuth peut porter : la page des clés
	   ne propose que les domaines (`Structure::getApiScopes()`). Un scope d'usage s'écrit
	   `<domaine>.<usage>:<mode>`, et le scope du domaine dans le même mode ouvre aussi ses routes
	   (`getDomainScope()`). `production.reference` n'a pas de `:write` : ses ressources sont des référentiels
	   communs à toutes les structures, qu'aucune structure n'écrit, et `learning.session` non plus : l'API ne fait
	   que lire les dates et leurs inscriptions, qui se programment et se remplissent à l'écran. Pas plus que
	   `accounting.invoicing` et `accounting.vat` : les factures électroniques arrivent de la plateforme agréée et
	   partent des ventes, les déclarations se remplissent à l'écran. */
	const OAUTH_SCOPE_NAMES = [
		'general.structure:read', 'general.structure:write',
		'general.team:read', 'general.team:write',
		'general.hr:read', 'general.hr:write',
		'general.notes:read', 'general.notes:write',
		'production.parcel:read', 'production.parcel:write',
		'production.equipment:read', 'production.equipment:write',
		'production.crops:read', 'production.crops:write',
		'production.tasks:read', 'production.tasks:write',
		'production.library:read', 'production.library:write',
		'production.sequence:read', 'production.sequence:write',
		'production.reference:read',
		'commercialisation.products:read', 'commercialisation.products:write',
		'commercialisation.customers:read', 'commercialisation.customers:write',
		'commercialisation.sales:read', 'commercialisation.sales:write',
		'commercialisation.market:read', 'commercialisation.market:write',
		'commercialisation.shops:read', 'commercialisation.shops:write',
		'accounting.entries:read', 'accounting.entries:write',
		'accounting.bank:read', 'accounting.bank:write',
		'accounting.cash:read', 'accounting.cash:write',
		'accounting.invoicing:read',
		'accounting.asset:read', 'accounting.asset:write',
		'accounting.vat:read',
		'learning.course:read', 'learning.course:write',
		'learning.session:read',
	];

	/* Les anciens noms d'un scope renommé, qui ouvrent encore les routes du nouveau. Les scopes d'une clé ou d'un
	   jeton sont ceux du jeton signé, que rien ne renomme : `proof:*` est devenu `accounting.proof:*` le
	   2026-11-05, et une clé personnelle émise avant vit un an. Un client OAuth ne peut plus le demander à
	   l'autorisation (`ServerLib`), il le garde au renouvellement jusqu'à ce que l'admin le lui retire. La
	   table se vide quand plus aucun jeton ni aucun client ne porte d'ancien nom. */
	const SCOPE_NAMES_RENAMED = [
		'proof:read' => 'accounting.proof:read',
		'proof:write' => 'accounting.proof:write',
	];

	/* Un bloc court s'ouvre par défaut, au-delà il attend un clic : sous ce nombre de lignes, les phrases de
	   l'écran de consentement se lisent dépliées, comme chaque domaine des droits d'une demande d'accès. Même seuil que CashSetting::SUMMARY_OPEN_LIMIT, sans que le
	   cadriciel dépende de accounting/. */
	const CONSENT_OPEN_LIMIT = 5;

	public static string $encryptionKey = '';

	/**
	 * En dev, le jeton de chaque appel, à la place d'OAuth (`getDevAccessToken()`) : celui d'un poste dans son
	 * secret.c.php, celui d'un test dans son décor.
	 */
	public static ?\Closure $devAccessToken = NULL;

	/**
	 * La dernière version de l'API (`VERSIONS`), celle qu'un abonnement neuf porte et sous laquelle ses
	 * ressources se relisent à l'envoi.
	 */
	public static function getVersionLatest(): string {
		return self::VERSIONS[array_key_last(self::VERSIONS)];
	}

	/**
	 * Celui d'un poste est écrit dans son secret.c.php, que git ne suit pas et que le dépôt ne peut donc pas compléter :
	 * ce qu'il ne dit pas vaut pour une clé personnelle de la structure, valable, que lisent `AccessToken::isOfficial()`
	 * et `AccessToken::acceptWebhook()`. Une propriété qu'il pose, ou que pose le décor d'un test, est gardée.
	 */
	public static function getDevAccessToken(): AccessToken {

		$eAccessToken = (self::$devAccessToken)();

		$eAccessToken->add([
			'client' => new Client(),
			'revoked' => FALSE,
			'expiryDateTime' => '9999-12-31 23:59:59'
		]);

		$eAccessToken['client']->add([
			'isOfficial' => FALSE,
			'isPersonal' => TRUE
		]);

		return $eAccessToken;

	}

	/**
	 * Les scopes que porte le jeton de dev à la place de `PERSONAL_SCOPE_NAMES`, pour qu'un test
	 * éprouve une clé limitée à quelques domaines. Lu par la seule branche du jeton de dev
	 * (`ApiRoute::getAuthorization()`, `LIME_ENV === ENV_DEV`), et nulle part ailleurs : une lecture
	 * hors de cette branche ferait d'une propriété de test une porte de la production.
	 */
	public static ?array $devScopes = NULL;

	/**
	 * Qui porte le jeton de dev pour cette référence.
	 *
	 * L'API refuse une clé dont le porteur n'a plus le droit d'administrer sa référence : le décor des
	 * tests doit donc en nommer un, et ce droit est une notion de l'application, pas du cadriciel.
	 */
	public static ?\Closure $devAccessTokenUser = NULL;

	/* pour résoudre la structure liée à la clé API */
	private static ?\Closure $referenceContextResolver = NULL;
	private static ?\Closure $referenceResolver = NULL;
	private static ?\Closure $dayLimitResolver = NULL;
	private static int $rateLimitFactor = 1;

	/* ce que la réponse de /api/oauth/token dit de la référence du jeton */
	private static ?\Closure $tokenParamsResolver = NULL;

	/* les scopes qu'une autorisation montre et accorde à la référence */
	private static ?\Closure $referenceScopesResolver = NULL;

	/* les textes de l'écran de connexion d'une application officielle */
	private static ?\Closure $officialTextsResolver = NULL;

	/* les adresses e-mail de qui administre une référence, à qui écrire au sujet de ses webhooks */
	private static ?\Closure $webhookAdminEmailsResolver = NULL;

	/* le nom de chaque référence, pour l'admin du site */
	private static ?\Closure $referenceNamesResolver = NULL;

	public static function setReferenceContextResolver(\Closure $resolver): void {
		self::$referenceContextResolver = $resolver;
	}

	public static function setReferenceResolver(\Closure $resolver): void {
		self::$referenceResolver = $resolver;
	}

	public static function setDayLimitResolver(\Closure $resolver): void {
		self::$dayLimitResolver = $resolver;
	}

	/**
	 * Le facteur des plafonds par minute et par jour d'une structure, que l'application pose selon son installation.
	 * La seconde reste celle de `RATE_LIMIT_SECOND` partout (décidé le 2026-11-20), et le plafond d'un jeton officiel
	 * reste celui de `RATE_LIMIT_USER_*`.
	 */
	public static function setRateLimitFactor(int $factor): void {
		self::$rateLimitFactor = $factor;
	}

	public static function getMinuteLimit(): int {
		return self::RATE_LIMIT_MINUTE * self::$rateLimitFactor;
	}

	/**
	 * `PHP_INT_MAX`, le plafond d'une structure qui n'en a pas, ne se multiplie pas : le produit déborderait en
	 * flottant, que le type de retour refuse.
	 */
	public static function getDayLimit(int $reference): int {

		$limit = (self::$dayLimitResolver === NULL) ? self::RATE_LIMIT_DAY : (self::$dayLimitResolver)($reference);

		return ($limit === PHP_INT_MAX) ? PHP_INT_MAX : $limit * self::$rateLimitFactor;

	}

	public static function setTokenParamsResolver(\Closure $resolver): void {
		self::$tokenParamsResolver = $resolver;
	}

	public static function getTokenParams(int $reference): array {
		return (self::$tokenParamsResolver === NULL) ? [] : (self::$tokenParamsResolver)($reference);
	}

	public static function setReferenceScopesResolver(\Closure $resolver): void {
		self::$referenceScopesResolver = $resolver;
	}

	/**
	 * Les scopes demandés que l'écran de consentement montre et que le code reçoit pour cette référence. Ce qu'une
	 * référence peut recevoir est une notion de l'application : sans résolveur, toute la demande. L'appel garde sa
	 * propre porte (`ApiInternalData::acceptScope()`).
	 *
	 * @param string[] $names
	 * @return string[]
	 */
	public static function getReferenceScopes(int $reference, array $names): array {
		return (self::$referenceScopesResolver === NULL) ? $names : (self::$referenceScopesResolver)($reference, $names);
	}

	public static function setWebhookAdminEmailsResolver(\Closure $resolver): void {
		self::$webhookAdminEmailsResolver = $resolver;
	}

	/**
	 * Les adresses à qui écrire quand un abonnement aux webhooks de la référence échoue, est coupé, ou que sa
	 * clé va expirer. Qui administre une référence est une notion de l'application : sans résolveur, personne.
	 */
	public static function getWebhookAdminEmails(int $reference): array {
		return (self::$webhookAdminEmailsResolver === NULL) ? [] : (self::$webhookAdminEmailsResolver)($reference);
	}

	/**
	 * `fn(array $references): array`, le nom de chaque référence, par référence. Rend le hook qu'il
	 * remplace, qu'un test remet en place.
	 */
	public static function setReferenceNamesResolver(?\Closure $resolver): ?\Closure {

		$resolverPrevious = self::$referenceNamesResolver;
		self::$referenceNamesResolver = $resolver;

		return $resolverPrevious;

	}

	/**
	 * Le nom de chaque référence, en une lecture pour toute une page de l'admin. Ce qui nomme une référence
	 * est une notion de l'application : sans résolveur, aucun nom, et l'écran montre la référence seule.
	 *
	 * @param int[] $references
	 * @return array<int, string>
	 */
	public static function getReferenceNames(array $references): array {
		return (self::$referenceNamesResolver === NULL or $references === []) ? [] : (self::$referenceNamesResolver)($references);
	}

	public static function setOfficialTextsResolver(\Closure $resolver): void {
		self::$officialTextsResolver = $resolver;
	}

	/**
	 * Les textes de l'écran de connexion d'une application officielle, que seule l'application sait dire :
	 * `title` pour l'onglet, `heading` et `text` en HTML (`text` vide pour aucune phrase), `submit` pour le bouton.
	 * NULL pour un client qu'elle ne nomme pas, que l'écran désigne par son nom (`AuthorizeUi::official()`).
	 */
	public static function getOfficialTexts(string $clientId, \user\User $eUser): ?array {
		return (self::$officialTextsResolver === NULL) ? NULL : (self::$officialTextsResolver)($clientId, $eUser);
	}

	/* Le cadriciel n'envoie rien lui-même : l'application branche un hook par canal pour les demandes d'accès
	   (`ClientRequestLib`, `ClientRequestMessageLib`), et sans lui rien ne part. `$format` porte les arguments
	   nommés du gabarit d'e-mail de l'application. Chaque setter rend le hook qu'il remplace, qu'un test remet
	   en place. */
	private static ?\Closure $mailer = NULL;
	private static ?\Closure $teamMailer = NULL;
	private static ?\Closure $discordNotifier = NULL;

	/**
	 * `fn(string $to, array $format)`, un e-mail au demandeur.
	 */
	public static function setMailer(?\Closure $mailer): ?\Closure {

		$mailerPrevious = self::$mailer;
		self::$mailer = $mailer;

		return $mailerPrevious;

	}

	public static function mail(string $to, array $format): void {

		if(self::$mailer !== NULL) {
			(self::$mailer)($to, $format);
		}

	}

	/**
	 * `fn(array $format)`, un e-mail à l'équipe.
	 */
	public static function setTeamMailer(?\Closure $teamMailer): ?\Closure {

		$teamMailerPrevious = self::$teamMailer;
		self::$teamMailer = $teamMailer;

		return $teamMailerPrevious;

	}

	public static function mailTeam(array $format): void {

		if(self::$teamMailer !== NULL) {
			(self::$teamMailer)($format);
		}

	}

	/**
	 * `fn(string $discord)`, une ligne pour le salon de l'équipe.
	 */
	public static function setDiscordNotifier(?\Closure $discordNotifier): ?\Closure {

		$discordNotifierPrevious = self::$discordNotifier;
		self::$discordNotifier = $discordNotifier;

		return $discordNotifierPrevious;

	}

	public static function notifyDiscord(string $discord): void {

		if(self::$discordNotifier !== NULL) {
			(self::$discordNotifier)($discord);
		}

	}

	/* Le secret de signature d'un abonnement ne s'écrit jamais en clair : l'application branche le chiffrement
	   et le déchiffrement, le cadriciel ne tenant aucune clé. Chaque setter rend le hook qu'il remplace, qu'un
	   test remet en place. */
	private static ?\Closure $webhookEncrypter = NULL;
	private static ?\Closure $webhookDecrypter = NULL;

	/**
	 * `fn(string $secret): string`, le secret chiffré.
	 */
	public static function setWebhookEncrypter(?\Closure $encrypter): ?\Closure {

		$encrypterPrevious = self::$webhookEncrypter;
		self::$webhookEncrypter = $encrypter;

		return $encrypterPrevious;

	}

	/**
	 * `fn(string $encrypted): ?string`, le secret en clair, ou NULL quand le chiffré ne se lit pas. Un
	 * chiffrement sans code d'authentification peut aussi rendre une suite illisible : la forme du secret
	 * se contrôle à l'usage, dans `WebhookSignatureLib`, qui la refuse (`getKey()`).
	 */
	public static function setWebhookDecrypter(?\Closure $decrypter): ?\Closure {

		$decrypterPrevious = self::$webhookDecrypter;
		self::$webhookDecrypter = $decrypter;

		return $decrypterPrevious;

	}

	/**
	 * Lève sans hook, ou si le hook rend le clair ou une chaine vide : rien ne s'enregistre alors, plutôt
	 * qu'un secret lisible en base.
	 */
	public static function encryptWebhookSecret(#[\SensitiveParameter] string $secret): string {

		if(self::$webhookEncrypter === NULL) {
			throw new \Exception('ApiSetting::$webhookEncrypter is not configured');
		}

		$encrypted = (self::$webhookEncrypter)($secret);

		if($encrypted === '' or $encrypted === $secret) {
			throw new \Exception('ApiSetting::$webhookEncrypter did not encrypt the secret');
		}

		return $encrypted;

	}

	/**
	 * NULL quand le hook n'est pas branché, lève ou ne lit pas le chiffré : l'appelant n'envoie rien, et
	 * ne distingue pas ces cas. Un chiffré altéré peut aussi rendre une suite illisible plutôt que NULL :
	 * le secret ne sert donc qu'à travers `WebhookSignatureLib`, qui la refuse (`getKey()`). Une levée du
	 * hook part au journal d'erreurs sous un message fixe. Le chiffré est masqué des traces comme le
	 * clair : qui lit le journal n'a pas à tenir de quoi essayer une clé.
	 */
	public static function decryptWebhookSecret(#[\SensitiveParameter] string $encrypted): ?string {

		if(self::$webhookDecrypter === NULL) {
			trigger_error('ApiSetting::$webhookDecrypter is not configured', E_USER_WARNING);
			return NULL;
		}

		try {
			return (self::$webhookDecrypter)($encrypted);
		} catch(\Throwable $throwable) {
			trigger_error('Webhook secret could not be decrypted ('.get_class($throwable).')', E_USER_WARNING);
			return NULL;
		}

	}

	public static function resolveReferenceContext(\stdClass $data): void {

		if(self::$referenceContextResolver === NULL) {
			throw new \Exception('ApiSetting::$referenceContextResolver is not configured');
		}

		(self::$referenceContextResolver)($data);

	}

	public static function getReference(): int {

		if(self::$referenceResolver === NULL) {
			throw new \Exception('ApiSetting::$referenceResolver is not configured');
		}

		return (self::$referenceResolver)();

	}

	/**
	 * Le scope de domaine qui englobe un scope d'usage, dans le même mode : `production:read` pour
	 * `production.parcel:read`. Un scope de domaine se rend tel quel. L'englobement ne va que dans ce
	 * sens : un scope d'usage n'ouvre jamais une route du domaine.
	 */
	public static function getDomainScope(string $scope): string {

		if(str_contains($scope, '.') === FALSE) {
			return $scope;
		}

		return strtok($scope, '.').substr($scope, strrpos($scope, ':'));

	}

	/**
	 * Les scopes dont l'un suffit à ouvrir une route : le sien, celui de son domaine, et ses anciens noms
	 * (`SCOPE_NAMES_RENAMED`), lus sur le scope exact pour qu'un ancien nom n'ouvre jamais un autre usage.
	 *
	 * @return string[]
	 */
	public static function getEnclosingScopes(string $scope): array {

		return array_values(array_unique([$scope, self::getDomainScope($scope), ...array_keys(self::SCOPE_NAMES_RENAMED, $scope, TRUE)]));

	}

	/**
	 * Ces scopes portent-ils celui-ci, ou un scope qui l'englobe (`getEnclosingScopes()`) ? Sur les scopes d'un
	 * jeton pendant un appel (`ApiInternalData::hasScope()`), ou sur ceux d'une clé lue hors de tout appel.
	 *
	 * @param string[] $scopes
	 */
	public static function hasScope(array $scopes, string $scope): bool {

		return array_any(self::getEnclosingScopes($scope), fn(string $scopeEnclosing) => in_array($scopeEnclosing, $scopes, TRUE));

	}

	/**
	 * Les scopes portés sous leur nom d'aujourd'hui (`getNamesRenamed()`), avec les usages de la page des clés
	 * que leur domaine ouvre : ce à quoi une clé ou un jeton donne accès, pour les écrans qui le disent. Une clé
	 * `accounting:read` lit les justificatifs, sa carte le dit.
	 *
	 * @param string[] $names
	 * @return string[]
	 */
	public static function getNamesWithEnclosed(array $names): array {

		$names = self::getNamesRenamed($names);

		foreach(self::PERSONAL_SCOPE_NAMES as $name) {
			if(in_array(self::getDomainScope($name), $names, TRUE)) {
				$names[] = $name;
			}
		}

		return array_values(array_unique($names));

	}

	/**
	 * Les scopes portés, chaque ancien nom remplacé par celui d'aujourd'hui (`SCOPE_NAMES_RENAMED`).
	 *
	 * @param string[] $names
	 * @return string[]
	 */
	public static function getNamesRenamed(array $names): array {

		return array_values(array_unique(array_map(fn(string $name) => self::SCOPE_NAMES_RENAMED[$name] ?? $name, $names)));

	}

	/**
	 * Les scopes à montrer sur l'écran de consentement : la ligne la plus large de chaque domaine. Un scope
	 * s'efface quand un autre nom demandé est le scope de son domaine, son jumeau `:write` ou le scope de
	 * domaine de ce jumeau : celui-là l'ouvre déjà, le jumeau `:read` d'un `:write` étant ajouté à l'émission
	 * (`ScopeLib::getNamesWithRead()`).
	 *
	 * Les justificatifs suivent la règle commune depuis qu'ils sont un usage de la comptabilité : la phrase de
	 * `accounting:read` et `accounting:write` dit ce que la leur dit, leur ligne s'efface sous elle.
	 *
	 * @param string[] $names
	 * @return string[]
	 */
	public static function getNamesWidest(array $names): array {

		$names = array_values(array_unique($names));

		return array_values(array_filter($names, function(string $name) use ($names) {

			$widers = [self::getDomainScope($name)];

			if(str_ends_with($name, ':read')) {
				$nameWrite = substr($name, 0, -strlen(':read')).':write';
				$widers[] = $nameWrite;
				$widers[] = self::getDomainScope($nameWrite);
			}

			return (array_intersect(array_diff($widers, [$name]), $names) === []);

		}));

	}

	/**
	 * Tous les scopes rangés sous leur domaine, dans l'ordre de la page des clés : les domaines suivent
	 * `PERSONAL_SCOPE_NAMES`, chaque usage de `OAUTH_SCOPE_NAMES` vient après les scopes de son domaine, et un
	 * ancien nom (`SCOPE_NAMES_RENAMED`) en dernier, sous le domaine de son nom d'aujourd'hui : l'écran d'admin
	 * le montre tant qu'un client le porte, pour qu'il se retire en connaissance de cause.
	 *
	 * @return array<string, string[]>
	 */
	public static function getNamesGrouped(): array {

		$namesGrouped = [];

		foreach([...self::PERSONAL_SCOPE_NAMES, ...self::OAUTH_SCOPE_NAMES, ...array_keys(self::SCOPE_NAMES_RENAMED)] as $name) {
			$namesGrouped[strtok(self::SCOPE_NAMES_RENAMED[$name] ?? $name, '.:')][] = $name;
		}

		return $namesGrouped;

	}

	/**
	 * @param string[] $names
	 * @return string[]
	 */
	public static function getNamesSorted(array $names): array {

		return array_values(array_intersect(array_merge(...array_values(self::getNamesGrouped())), $names));

	}

	public static function isScopeOpen(string $scope, bool $writeActive): bool {
		return ($writeActive or str_ends_with($scope, ':write') === FALSE);
	}

	public static function getPrivateKeyPath(): string {
		return __DIR__.'/private.pem';
	}

	public static function getPublicKeyPath(): string {
		return __DIR__.'/public.pem';
	}

}
