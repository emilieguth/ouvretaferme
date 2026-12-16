<?php
namespace communication;

/**
 * Gestion des comptes Discord selon les offres des structures
 *
 * On rejoint le serveur par le lien de sa structure (DiscordInvitation). Qui peut s'en servir et qui
 * perd l'accès se décide dans le paquet subscription, qui porte les offres.
 *
 * Le serveur est celui de Ouvretaferme, qui a aussi des salons publics : une offre ne donne pas le
 * serveur mais un rôle, posé à l'entrée par le lien et retiré à la fin de l'offre : Gestion et Pilotage
 * donnent celui du salon comptabilité. Personne n'est exclu du serveur.
 *
 * Avant d'activer CommunicationSetting::DISCORD_INVITATION :
 * - Ajouter dans secret.c.php :
 *      - CommunicationSetting::$crypt (clé 'discord')
 *      - les credentials CommunicationSetting::$discord, dont guildId et roleIdAccounting (comptabilité)
 * - Préparer le serveur :
 *      - créer le rôle de la comptabilité, et rendre son salon invisible à @everyone et visible pour ce rôle
 *      - inviter le bot avec les permissions « Créer une invitation » et « Gérer les rôles » :
 *      https://discord.com/oauth2/authorize?client_id=1529542391248191651&permissions=268435457&integration_type=0&scope=bot
 *      - placer le rôle du bot au-dessus de ce rôle, sans quoi Discord refuse de le poser
 *      Note : Le clientId/clientSecret/botToken et les redirect URIs restent valables tels quels (pas liés à un serveur)
 *
 */
class DiscordAccessLib extends DiscordAccessCrud {

	const API_URL = 'https://discord.com/api/v10/';
	const OAUTH_AUTHORIZE_URL = 'https://discord.com/api/oauth2/authorize';
	const OAUTH_TOKEN_URL = 'https://discord.com/api/v10/oauth2/token';
	const SCOPE = 'identify guilds.join';

	const UNKNOWN_MEMBER = 10007;

	const ROLES = [DiscordAccess::ACCOUNTING];

	public static function getByUser(\user\User $eUser, string $role): DiscordAccess {

		return DiscordAccess::model()
			->select(DiscordAccess::getSelection())
			->whereUser($eUser)
			->whereRole($role)
			->get();

	}

	public static function getJoinedRoles(\user\User $eUser): array {

		return DiscordAccess::model()
			->select('role')
			->whereUser($eUser)
			->whereStatus(DiscordAccess::JOINED)
			->getColumn('role');

	}

	public static function getJoined(): \Collection {

		return DiscordAccess::model()
			->select(DiscordAccess::getSelection())
			->whereStatus(DiscordAccess::JOINED)
			->getCollection();

	}

	public static function getAuthorizeUrl(DiscordInvitation $eDiscordInvitation, \user\User $eUser, string $role): string {

		$params = [
			'client_id' => CommunicationSetting::$discord['clientId'],
			'redirect_uri' => self::getRedirectionUri(),
			'response_type' => 'code',
			'scope' => self::SCOPE,
			'state' => self::getState($eDiscordInvitation, $eUser, $role),
			'prompt' => 'consent',
		];

		return self::OAUTH_AUTHORIZE_URL.'?'.http_build_query($params);

	}

	/**
	 * Le `state` de l'aller, signé (`CryptLib::sign()`) et valable `CommunicationSetting::DISCORD_STATE_LIFETIME`.
	 *
	 * Discord renvoie sur le domaine principal avec le `code` de qui vient d'autoriser : un `state`
	 * falsifiable laissait rejoindre le serveur par le lien d'une autre structure, sous le nom d'un
	 * autre, ou avec un rôle que son offre n'ouvre pas. Le droit, lui, est déjà pesé à l'aller, qui
	 * n'émet ce `state` qu'au membre connecté d'une structure dont l'offre ouvre ce rôle.
	 */
	public static function getState(DiscordInvitation $eDiscordInvitation, \user\User $eUser, string $role, ?int $time = NULL): string {

		return \main\CryptLib::sign('discord:'.$eDiscordInvitation['id'].':'.$eUser['id'].':'.$role.':'.($time ?? \Clock::timestamp()), 'discord');

	}

	/**
	 * @return array{DiscordInvitation, \user\User, ?string} deux éléments vides et aucun rôle si le `state` est refusé
	 */
	public static function getByState(string $state): array {

		$refused = [new DiscordInvitation(), new \user\User(), NULL];

		$data = \main\CryptLib::verify($state, 'discord');

		if($data === NULL) {
			return $refused;
		}

		$parts = explode(':', $data);

		if(
			count($parts) !== 5 or
			$parts[0] !== 'discord' or
			ctype_digit($parts[1]) === FALSE or
			ctype_digit($parts[2]) === FALSE or
			in_array($parts[3], self::ROLES, TRUE) === FALSE or
			ctype_digit($parts[4]) === FALSE or
			(int)$parts[4] < \Clock::timestamp() - CommunicationSetting::DISCORD_STATE_LIFETIME
		) {
			return $refused;
		}

		$eDiscordInvitation = DiscordInvitationLib::getById((int)$parts[1]);
		$eUser = \user\UserLib::getById((int)$parts[2]);

		if($eDiscordInvitation->empty() or $eUser->empty()) {
			return $refused;
		}

		return [$eDiscordInvitation, $eUser, $parts[3]];

	}

	private static function getRedirectionUri(): string {

		if(LIME_ENV === ENV_DEV) {
			return 'http://www.dev-ouvretaferme.org/discord';
		}

		return 'https://www.ouvretaferme.org/discord';

	}

	// Le salon où mène un rôle déjà posé.
	public static function getChannelUrl(string $role): string {

		return match($role) {
			DiscordAccess::ACCOUNTING => \main\MainSetting::URL_DISCORD_ACCOUNTING,
		};

	}

	/**
	 * Callback OAuth2 : échange le code contre un token, identifie la personne, l'ajoute au serveur si elle n'y est pas
	 * et lui pose le rôle que le `state` nomme
	 */
	public static function handleCallback(string $code, string $state): DiscordAccess {

		[$eDiscordInvitation, $eUser, $role] = self::getByState($state);

		if($eDiscordInvitation->empty()) {
			\Fail::log('DiscordAccess::invalidState');
			return new DiscordAccess();
		}

		$token = self::exchangeCode($code);

		if($token === NULL) {
			\Fail::log('DiscordAccess::exchangeFailed');
			return new DiscordAccess();
		}

		$discordUser = self::getDiscordUser($token['access_token']);

		if($discordUser === NULL) {
			\Fail::log('DiscordAccess::identifyFailed');
			return new DiscordAccess();
		}

		$eDiscordAccess = self::getByUser($eUser, $role);

		// Le retrait quotidien ne connaît que le compte de la ligne : un compte remplacé garderait le rôle.
		if(
			$eDiscordAccess->acceptRevoke() and
			$eDiscordAccess['discordId'] !== $discordUser['id'] and
			self::removeRole($eDiscordAccess['discordId'], $role) === FALSE
		) {
			\Fail::log('DiscordAccess::previousRoleFailed');
			return new DiscordAccess();
		}

		if(
			self::joinGuild($token['access_token'], $discordUser['id']) === FALSE or
			self::addRole($discordUser['id'], $role) === FALSE
		) {
			\Fail::log('DiscordAccess::joinFailed');
			return new DiscordAccess();
		}

		if($eDiscordAccess->empty()) {

			$eDiscordAccess = new DiscordAccess([
				'user' => $eUser,
				'structure' => $eDiscordInvitation['structure'],
				'role' => $role,
				'discordId' => $discordUser['id'],
				'joinedAt' => new \Sql('NOW()'),
			]);

			self::create($eDiscordAccess);

		} else {

			$eDiscordAccess['structure'] = $eDiscordInvitation['structure'];
			$eDiscordAccess['discordId'] = $discordUser['id'];
			// Un jeton déjà écrit ouvrirait encore n'importe quel serveur du bot au nom de la personne.
			$eDiscordAccess['refreshToken'] = NULL;
			$eDiscordAccess['status'] = DiscordAccess::JOINED;
			$eDiscordAccess['joinedAt'] = new \Sql('NOW()');
			$eDiscordAccess['revokedAt'] = NULL;

			self::update($eDiscordAccess, ['structure', 'discordId', 'refreshToken', 'status', 'joinedAt', 'revokedAt']);

		}

		return $eDiscordAccess;

	}

	/**
	 * Coupe l'accès : retire le rôle de la ligne, la personne reste sur le serveur et garde son autre rôle. À appeler
	 * quand elle n'est plus éligible (cf. vérification côté appelant de tous les Member de l'utilisateur avant d'invoquer cette méthode)
	 */
	public static function revoke(DiscordAccess $eDiscordAccess): void {

		if($eDiscordAccess->acceptRevoke() === FALSE) {
			return;
		}

		if(self::removeRole($eDiscordAccess['discordId'], $eDiscordAccess['role']) === FALSE) {
			return;
		}

		$eDiscordAccess['status'] = DiscordAccess::REVOKED;
		$eDiscordAccess['revokedAt'] = new \Sql('NOW()');

		self::update($eDiscordAccess, ['status', 'revokedAt']);

	}

	private static function exchangeCode(string $code): ?array {

		return self::requestToken([
			'grant_type' => 'authorization_code',
			'code' => $code,
			'redirect_uri' => self::getRedirectionUri(),
			'client_id' => CommunicationSetting::$discord['clientId'],
			'client_secret' => CommunicationSetting::$discord['clientSecret'],
		]);

	}

	private static function requestToken(array $body): ?array {

		$options = [
			CURLOPT_HTTPHEADER => [
				'Content-Type: application/x-www-form-urlencoded',
			],
			CURLOPT_RETURNTRANSFER => TRUE,
		];

		$curl = new \util\CurlLib();

		try {
			$result = $curl->exec(self::OAUTH_TOKEN_URL, http_build_query($body), 'POST', $options);
		} catch(\Exception $e) {
			trigger_error('Unable to reach Discord token endpoint. Message: '.$e->getMessage());
			return NULL;
		}

		$data = json_decode($result, TRUE);

		if(isset($data['access_token']) === FALSE or isset($data['refresh_token']) === FALSE) {
			return NULL;
		}

		return $data;

	}

	private static function getDiscordUser(string $accessToken): ?array {

		$options = [
			CURLOPT_HTTPHEADER => [
				'Authorization: Bearer '.$accessToken,
			],
			CURLOPT_RETURNTRANSFER => TRUE,
		];

		$curl = new \util\CurlLib();

		try {

			$result = $curl->exec(self::API_URL.'users/@me', [], 'GET', $options);

		} catch(\Exception $e) {

			trigger_error('Unable to reach Discord users/@me. Message: '.$e->getMessage());
			return NULL;

		}

		$data = json_decode($result, TRUE);

		return isset($data['id']) ? $data : NULL;

	}

	// PUT avec un corps JSON : CurlLib ne gère nativement que POST/DELETE, d'où le mode 'POST' + CUSTOMREQUEST en override
	private static function joinGuild(string $userAccessToken, string $discordUserId): bool {

		$options = [
			CURLOPT_HTTPHEADER => [
				'Authorization: Bot '.CommunicationSetting::$discord['botToken'],
				'Content-Type: application/json',
			],
			CURLOPT_CUSTOMREQUEST => 'PUT',
			CURLOPT_RETURNTRANSFER => TRUE,
		];

		$url = self::API_URL.'guilds/'.CommunicationSetting::$discord['guildId'].'/members/'.$discordUserId;

		$curl = new \util\CurlLib();

		try {

			$curl->exec($url, json_encode(['access_token' => $userAccessToken]), 'POST', $options);

		} catch(\Exception $e) {

			trigger_error('Unable to join Discord guild. Message: '.$e->getMessage());
			return FALSE;

		}

		$httpCode = $curl->getLastInfos()['httpCode'] ?? 0;

		// 201 = ajouté au serveur, 204 = déjà membre
		return in_array($httpCode, [201, 204]);

	}

	/**
	 * Discord rend 404 pour un membre qui a quitté le serveur (le retrait est alors acquis), mais aussi pour un rôle
	 * ou un serveur inconnus : seul le code d'erreur les distingue.
	 */
	public static function isRoleRemoved(int $httpCode, string $content): bool {

		if($httpCode === 204) {
			return TRUE;
		}

		if($httpCode !== 404) {
			return FALSE;
		}

		$data = json_decode($content, TRUE);

		return (is_array($data) and ($data['code'] ?? NULL) === self::UNKNOWN_MEMBER);

	}

	private static function getRoleUrl(string $discordUserId, string $role): string {

		$roleId = match($role) {
			DiscordAccess::ACCOUNTING => CommunicationSetting::$discord['roleIdAccounting'],
		};

		return self::API_URL.'guilds/'.CommunicationSetting::$discord['guildId'].'/members/'.$discordUserId.'/roles/'.$roleId;

	}

	// PUT sans corps : le mode 'POST' pose un Content-Length à 0, sans lequel Discord répond 411
	private static function addRole(string $discordUserId, string $role): bool {

		$options = [
			CURLOPT_HTTPHEADER => [
				'Authorization: Bot '.CommunicationSetting::$discord['botToken'],
			],
			CURLOPT_CUSTOMREQUEST => 'PUT',
			CURLOPT_RETURNTRANSFER => TRUE,
		];

		$curl = new \util\CurlLib();

		try {

			$curl->exec(self::getRoleUrl($discordUserId, $role), '', 'POST', $options);

		} catch(\Exception $e) {

			trigger_error('Unable to add Discord role. Message: '.$e->getMessage());
			return FALSE;

		}

		$httpCode = $curl->getLastInfos()['httpCode'] ?? 0;

		if($httpCode !== 204) {
			trigger_error('Unable to add Discord role '.$role.' to member #'.$discordUserId.'. HTTP code: '.$httpCode);
			return FALSE;
		}

		return TRUE;

	}

	private static function removeRole(string $discordUserId, string $role): bool {

		$options = [
			CURLOPT_HTTPHEADER => [
				'Authorization: Bot '.CommunicationSetting::$discord['botToken'],
			],
			CURLOPT_RETURNTRANSFER => TRUE,
		];

		$curl = new \util\CurlLib();

		try {

			$content = $curl->exec(self::getRoleUrl($discordUserId, $role), [], 'DELETE', $options);

		} catch(\Exception $e) {

			trigger_error('Unable to remove Discord role. Message: '.$e->getMessage());
			return FALSE;

		}

		$httpCode = $curl->getLastInfos()['httpCode'] ?? 0;

		if(self::isRoleRemoved($httpCode, $content) === FALSE) {
			trigger_error('Unable to remove Discord role '.$role.' from member #'.$discordUserId.'. HTTP code: '.$httpCode);
			return FALSE;
		}

		return TRUE;

	}

}
