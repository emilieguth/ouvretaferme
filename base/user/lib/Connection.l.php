<?php
namespace user;

/**
 * Handle authentication
 */
class ConnectionLib {

	use \Notifiable;

	private static $eUserOnline = NULL;

	/** Le compte en ligne a été connecté par un jeton de l'API, sous lequel le rôle de plateforme ne vaut pas (`isSuper()`). */
	private static bool $onlineByToken = FALSE;

	/** La borne d'un appel de l'API (`restrictToken()`). */
	private static ?array $restrictedStructures = NULL;
	private static ?array $restrictedScopes = NULL;

	/**
	 * Checks if a user is currently connected
	 *
	 * @throws Action A redirect action to /user/log:form if user is not connected
	 */
	public static function isLogged(): bool {

		return (self::getOnline()->empty() === FALSE);

	}

	/**
	 * Checks if a user is currently connected
	 *
	 * @throws Action A redirect action to /user/log:form if user is not connected
	 */
	public static function checkLogged(string $redirect = LIME_URL): void {

		if(self::isLogged() === FALSE) {
			throw new \RedirectAction(\Lime::getHostUrl().'/user/log:form?redirect='.urlencode($redirect));
		}

	}

	public static function loadSignUp(\StdClass $data): void {

		if(get_exists('invite')) {

			$data->eInvite = \structure\InviteLib::getByKey(GET('invite'));

			if($data->eInvite->isValid()) {

				$data->eUser['email'] = $data->eInvite['email'];

				if($data->eInvite['type'] === \structure\Invite::CUSTOMER) {
					$data->eUser['roleCustomer'] = TRUE;
				}

				\structure\InviteLib::prepareSignUp($data->eInvite, $data->eUser);

			} else {
				throw new \RedirectAction('/presentation/invitation');
			}

		} else {
			$data->eInvite = new \structure\Invite();
		}

	}

	/**
	 * Checks if a user is currently anonymous
	 *
	 * @throws Action A redirect action to / if user is not connected
	 */
	public static function isAnonymous(): bool {

		return self::getOnline()->empty();

	}

	/**
	 * Checks if a user is currently anonymous
	 *
	 * @throws Action A redirect action to / if user is not connected
	 */
	public static function checkAnonymous(): void {

		if(self::isAnonymous() === FALSE) {
			// La même suite que pour une connexion (`\main\OutsideLib`)
			\main\OutsideLib::open();
			throw new \RedirectAction(\main\OutsideLib::getReturn(GET('redirect', '?string')));
		}

	}

	/**
	 * `$byToken` à NULL garde l'état posé : un appel de l'API est servi par un jeton jusqu'au bout, et le code qui
	 * remet le compte en ligne après un détour (`StructureLib::keepConnection()`) ne lui rend pas le rôle de plateforme.
	 */
	public static function setOnline(User $eUser, ?bool $byToken = NULL): void {

		self::$eUserOnline = $eUser;

		if($byToken !== NULL) {
			self::$onlineByToken = $byToken;
		}

	}

	public static function isOnlineByToken(): bool {
		return self::$onlineByToken;
	}

	/**
	 * Le rôle de plateforme du compte en ligne, le seul point qui en juge : le compte est de l'équipe Ouvretaferme
	 * (`User::isSuperAccount()`), et aucun jeton de l'API ni aucune clé ne sert la requête (décidé le 2026-11-30).
	 * L'administration du site ne passe pas par l'API, et une personne de l'équipe qui autorise une application n'agit
	 * que dans les droits de son adhésion. Les deux marques d'un appel de l'API se lisent, le compte posé par un jeton
	 * (`setOnline(byToken: TRUE)`) et la borne de la requête (`restrictToken()`), pour que l'une tienne quand
	 * l'autre est levée.
	 */
	public static function isSuper(): bool {

		return (
			self::$onlineByToken === FALSE and
			self::$restrictedScopes === NULL and
			self::getOnline()->isSuperAccount()
		);

	}

	/**
	 * La garde d'une page de l'administration du site, qui s'inscrit au journal de l'administration à chaque requête
	 * acceptée (`AdminLogLib::record()`).
	 */
	public static function validateSuper(): bool {

		if(self::isSuper()) {
			AdminLogLib::record(self::getOnline());
			return TRUE;
		}

		throw new \DisabledPage('admin');

	}

	/**
	 * Borne la requête d'un appel de l'API à ce que son jeton désigne : les structures où une adhésion compte (NULL pour
	 * la route sans structure de la caisse, qui sert toutes celles de la personne), et ses scopes, auxquels le rôle de
	 * chaque adhésion est ramené (`\structure\MemberLib::getOnline()`). La borne vaut pour la requête et non pour un
	 * compte : `setOnline()` ne la touche pas, pour que le code qui remet le compte en ligne après un détour
	 * (`StructureLib::keepConnection()`) ne rende pas des droits que le jeton n'a pas. Seul `unrestrict()` la lève.
	 *
	 * @param ?int[] $structures
	 * @param string[] $scopes
	 */
	public static function restrictToken(?array $structures, array $scopes): void {

		self::$restrictedStructures = ($structures === NULL) ? NULL : array_values(array_map(intval(...), $structures));
		self::$restrictedScopes = array_values($scopes);

	}

	/** Pour les tests, qui jouent plusieurs appels dans un même processus. */
	public static function unrestrict(): void {

		self::$restrictedStructures = NULL;
		self::$restrictedScopes = NULL;

	}

	/**
	 * Les structures auxquelles la requête est bornée, par le jeton de l'API et par le formulaire signé d'une autre
	 * instance (`RemoteLoginLib::getRestrictedStructures()`), ou NULL quand rien ne la borne.
	 *
	 * @return ?int[]
	 */
	public static function getRestrictedStructures(): ?array {

		$structuresSession = RemoteLoginLib::getRestrictedStructures();

		if(self::$restrictedStructures === NULL) {
			return $structuresSession;
		}

		if($structuresSession === NULL) {
			return self::$restrictedStructures;
		}

		return array_values(array_intersect(self::$restrictedStructures, $structuresSession));

	}

	/**
	 * Les scopes du jeton de l'appel, ou NULL hors de l'API.
	 *
	 * @return ?string[]
	 */
	public static function getRestrictedScopes(): ?array {
		return self::$restrictedScopes;
	}

	/** Ce qui distingue une borne d'une autre, pour la clé d'une mémoïsation qui en dépend. */
	public static function getRestrictionKey(): string {

		$structures = self::getRestrictedStructures();

		return (($structures === NULL) ? '*' : implode(',', $structures)).'|'.(
			(self::$restrictedScopes === NULL) ? '*' : implode(',', self::$restrictedScopes)
		);

	}

	/**
	 * Returns the user currently connected
	 *
	 * @return array
	 */
	public static function getOnline(): User {

		if(self::$eUserOnline !== NULL) {
			return self::$eUserOnline;
		}

		try {

			self::$eUserOnline = self::getFromSession();

		} catch(\Exception $e) {

			if(self::autoLogIn()) {
				self::$eUserOnline = self::getFromSession();
			} else {
				self::$eUserOnline = new User();
			}

		}

		// Une prise d'identité ne vaut que tant que celui qui la tient est administrateur : retiré de la
		// liste, il perd la session au premier passage, et retrouve son compte par la connexion
		if(
			self::$eUserOnline->notEmpty() and
			self::isLoggedExternal() and
			new User(['id' => \session\SessionLib::get('userOld')])->isSuperAccount() === FALSE
		) {

			self::logOut(self::$eUserOnline, forgetDevice: FALSE);
			self::$eUserOnline = new User();

		}

		// La session d'un administrateur, ou celle qu'il tient sous emprunt, vue depuis un autre pays
		// que celui de sa connexion se ferme avant que la requête agisse sous ce compte
		if(
			self::$eUserOnline->notEmpty() and
			(self::isSuper() or self::isLoggedExternal())
		) {

			$countries = AdminWatchLib::watchSession();

			if($countries !== NULL) {

				$eUserAdmin = AdminWatchLib::getAdmin(self::$eUserOnline);

				AdminWatchLib::close(self::$eUserOnline, $eUserAdmin);
				self::$eUserOnline = new User();

				AdminWatchLib::alert($eUserAdmin, AdminWatchLib::SIGNAL_COUNTRY, $countries);

			}

		}

		if(
			self::$eUserOnline->empty() === FALSE and
			\session\SessionLib::isRegenerated() and
			self::isLoggedExternal() === FALSE
		) {

			User::model()->update(self::$eUserOnline, [
				'ping' => new \Sql('NOW()')
			]);

		}

		\main\MainSetting::$onlineUser = self::$eUserOnline;

		return self::$eUserOnline;

	}

	public static function isOnline(User $eUser): bool {

		$eUser->expects(['id']);

		$eUserOnline = self::getOnline();

		return (
			$eUserOnline->notEmpty() and
			$eUserOnline->is($eUser)
		);

	}

	protected static function getFromSession(): User {

		$eUser = new User(['id' => \session\SessionLib::get('user')]);

		// Un compte fermé ou suspendu depuis la connexion ne garde pas sa session, et la reconnexion
		// automatique qui suit le refuse aussi, `doLogIn()` ne connectant qu'un compte actif
		if(
			User::model()
				->select(User::getSelection())
				->get($eUser) === FALSE or
			$eUser['status'] !== User::ACTIVE
		) {

			self::logOut($eUser, forgetDevice: FALSE);

			throw new \Exception('User #'.$eUser['id'].' is not active');

		}

		return $eUser;

	}

	/**
	 * Autologs the user if he asked before and the cookie is valid
	 *
	 */
	public static function autoLogIn(): bool {

		// Le cookie est celui du navigateur : un onglet sans compte prendrait celui des autres onglets
		if(
			\session\SessionLib::isInitialized() === FALSE or
			\session\SessionLib::isTab()
		) {
			return FALSE;
		}

		$eUserAuto = self::getAutoLoginFromCookie();

		if($eUserAuto->empty() === FALSE) {

			// Deletes the old cookie from the DB if there is an old one
			self::deleteAutoLoginCookie($eUserAuto['id'], $eUserAuto['clearKey']);

			if(ChallengeLib::isRequired($eUserAuto['user'])) {
				return FALSE;
			}

			// Check if the user or his IP is currently banned
			if(
				BanLib::isBanned($eUserAuto['user'], getIp())
			) {

				return FALSE;

			} else {

				// Log user in
				if(self::doLogIn($eUserAuto['user'], Log::LOGIN_AUTO)) {

					UserAuth::model()
						->whereUser($eUserAuto['user'])
						->update([
							'loggedAt' => new \Sql('NOW()'),
						]);

					self::setAutoLoginCookie($eUserAuto['user'], $eUserAuto);

					return TRUE;

				}

			}

		}

		return FALSE;


	}

	/**
	 * La reconnexion automatique que porte le cookie de ce navigateur, retrouvée par l'empreinte de sa clé :
	 * l'identifiant seul, que le client écrit, ne désigne aucune ligne. L'élément porte la clé en clair
	 * (`clearKey`), qui sert à effacer la ligne et le cookie ensemble.
	 */
	public static function getAutoLoginFromCookie(): UserAuto {

		$cookie = COOKIE(\session\SessionLib::getCookieName('autologin'));

		if(strpos($cookie, '.') === FALSE) {
			return new UserAuto();
		}

		list($key, $id) = explode('.', $cookie);

		// La base ne garde que l'empreinte de la clé : le clair n'existe que dans le cookie
		$eUserAuto = UserAuto::model()
			->select([
				'user' => User::getSelection(),
				'id', 'createdAt', 'ip', 'device'
			])
			->whereKey(ChallengeLib::hashToken($key))
			->whereId($id)
			->whereStatus(UserAuto::ACTIVE)
			// La purge ne passe qu'à l'intervalle du cron : la date d'expiration fait foi ici
			->where('expiresAt > NOW()')
			->get();

		if($eUserAuto->notEmpty()) {
			$eUserAuto['clearKey'] = $key;
		}

		return $eUserAuto;

	}

	/**
	 * Sets the autologin cookie according to the user
	 * Generates a new key
	 *
	 * La ligne qui en remplace une autre reprend son début, son adresse et son appareil, nuls compris : une
	 * chaîne posée avant que ces colonnes existent ne sait pas d'où elle vient, et lui donner la date de sa
	 * première reconnexion ferait mentir « Depuis le » sur l'écran des sessions.
	 */
	protected static function setAutoLoginCookie(User $eUser, UserAuto $eUserAutoPrevious = new UserAuto()) {

		// Un cookie vaut pour tous les onglets du navigateur, pas pour celui qui se connecte
		if(\session\SessionLib::isTab()) {
			return;
		}

		$eUser->expects(['id']);

		// La clé ne s'écrit en base qu'hachée, comme le jeton du lien de connexion : une copie de la base ne
		// rouvre aucune session. Le clair part dans le cookie seul.
		$key = bin2hex(random_bytes(ChallengeLib::TOKEN_BYTES));

		$eUserAuto = new UserAuto([
			'user' => $eUser,
			'key' => ChallengeLib::hashToken($key),
			'expiresAt' => new \Sql('NOW() + INTERVAL 30 DAY')
		]);

		if($eUserAutoPrevious->notEmpty()) {
			$eUserAuto->merge($eUserAutoPrevious->extracts(['createdAt', 'ip', 'device']));
		} else {
			$eUserAuto['device'] = \util\DeviceLib::get();
		}

		$lifetime = 30;

		UserAuto::model()->insert($eUserAuto);

		self::writeAutoLoginCookie($key.'.'.$eUserAuto['id'], \Clock::machine() + 3600 * 24 * $lifetime);

	}

	/**
	 * Deletes the autologin cookie for the user who asked for disconnection
	 *
	 *
	 */
	protected static function deleteAutoLoginCookie(int $idUserAuto, string $key) {

		$eUserAuto = new UserAuto([
			'id' => $idUserAuto,
			'status' => UserAuto::DELETED
		]);

		UserAuto::model()
			->select('status')
			->whereId($eUserAuto['id'])
			->whereKey(ChallengeLib::hashToken($key))
			->update($eUserAuto);

		// Unsets the login auto if the user had one
		self::writeAutoLoginCookie(NULL, \Clock::machine() - 3600 * 24);

	}

	/**
	 * Pose le cookie de reconnexion, ou l'efface avec `NULL`, sous les mêmes attributs : un cookie que le
	 * navigateur ne reconnaît pas n'est pas remplacé.
	 *
	 * En CLI il n'y a pas de réponse HTTP à qui donner le cookie, et setcookie() lève un avertissement dès
	 * qu'une sortie a commencé, comme pour le cookie de confiance (`ChallengeLib::trust()`). Le tableau sert
	 * dans les deux cas : c'est lui que lisent `autoLogIn()` et `logOut()`.
	 */
	private static function writeAutoLoginCookie(?string $value, int $expires): void {

		$name = \session\SessionLib::getCookieName('autologin');

		if(\Route::getRequestedWith() !== 'cli') {

			setcookie($name, $value ?? '', [
				'expires' => $expires,
				'path' => '/',
				'domain' => \session\SessionLib::getCookieDomain(),
				'secure' => (\Lime::getProtocol() === 'https'),
				'httponly' => TRUE,
				'samesite' => \session\SessionLib::COOKIE_SAMESITE,
			]);

		}

		if($value === NULL) {
			unset($_COOKIE[$name]);
		} else {
			$_COOKIE[$name] = $value;
		}

	}

	/**
	 * Get redirect after login
	 */
	public static function getRedirectLogin(): ?string {

		$eUser = ConnectionLib::getOnline();

		if(
			User::model()
				->select(['email', 'verified', 'deletedAt', 'bounce'])
				->get($eUser) and
			$eUser['bounce'] === TRUE
		) {
			return \Lime::getHostUrl().'/user/update:email';
		}

		foreach(self::notify('logInRedirect') as $result) {

			if($result) {
				return $result;
			}

		}

		$defaultRedirect = self::getDefaultRedirect();

		if($defaultRedirect !== NULL) {

			if(str_contains($defaultRedirect, '?')) {
				$redirect = $defaultRedirect.'&';
			} else {
				$redirect = $defaultRedirect.'?';
			}
			$redirect .= self::getCustomRedirect($redirect);

		} else {

			$redirect = NULL;

		}

		return $redirect;

	}

	public static function getCustomRedirect(string $redirect): string {

		$redirect = self::notify('loginCustom', $redirect);

		if(empty($redirect)) {
			return '';
		}

		return first($redirect);

	}

	/**
	 * Get default redirection
	 */
	private static function getDefaultRedirect(): ?string {

		if(request_exists('redirect')) {

			$request = REQUEST('redirect');
			$request = \util\HttpUi::removeArgument($request, 'success');

			if(\main\OutsideLib::isInside($request) === FALSE) {
				return NULL;
			}

			if(str_starts_with($request, '/')) {
				return \Lime::getHostUrl().$request;
			}

			return $request;

		} else {
			return '/';
		}

	}

	/**
	 * Try to log a user in
	 * This method tries available auths
	 *
	 */
	public static function logIn(?string $login = NULL, ?string $password = NULL, array $options = []): bool {

		$fw = new \FailWatch();

		if(
			$login !== NULL and
			ThrottleLib::checkLogin($login) === FALSE
		) {
			LoginAttemptLib::fail($login, throttled: TRUE);
			return FALSE;
		}

		foreach(UserSetting::AUTH as $auth => $params) {

			if(is_string($params)) {
				$auth = $params;
				$params = [];
			}

			if($auth === UserAuth::BASIC and $login !== NULL and $password !== NULL) {
				$eUserAuth = self::logInBasic($login, $password);
			} else {
				$eUserAuth = new UserAuth();
			}

			if($eUserAuth->empty() === FALSE and $eUserAuth['user']->empty() === FALSE) {

				// Check user ban
				$eBan = BanLib::getByUser($eUserAuth['user'], getIp());

				if($eBan->empty() === FALSE) {

					// In case of specific login methods we store data to generate the good error message after redirection.
					if($auth !== UserAuth::BASIC) {
						\session\SessionLib::set('activeBanForUser', $eBan['id']);
					}

					return User::fail('connectionBanned', ['eBan' => $eBan]);

				}

				if(ChallengeLib::isRequired($eUserAuth['user'])) {

					if($login !== NULL) {
						ThrottleLib::succeedLogin($login);
						LoginAttemptLib::succeed($login, $eUserAuth['user']);
					}

					ChallengeLib::open(
						$eUserAuth['user'],
						($options['remember'] ?? FALSE) === TRUE,
						$options['redirect'] ?? NULL
					);

					return FALSE;

				}

				// Log user in
				if(self::doLogIn($eUserAuth['user'])) {

					// Update last log in date
					$eUserAuth['loggedAt'] = new \Sql('NOW()');

					UserAuth::model()
						->select('loggedAt')
						->update($eUserAuth);

					if(($options['remember'] ?? FALSE) === TRUE) {

						self::setAutoLoginCookie($eUserAuth['user']);

					}

					if($login !== NULL) {
						ThrottleLib::succeedLogin($login);
						LoginAttemptLib::succeed($login, $eUserAuth['user']);
					}

					return TRUE;

				}

			}

		}

		if($fw->ok()) {

			if($login !== NULL) {
				ThrottleLib::failLogin($login);
				LoginAttemptLib::fail($login, throttled: FALSE);
			}

			User::fail('connectionInvalid', [
				'login' => $login,
				'forgotten' => ($login !== NULL and ThrottleLib::isForgottenLogin($login)),
			]);

		}

		return FALSE;

	}

	/**
	 * Log user in for basic authentication
	 */
	protected static function logInBasic(string $login, string $password): UserAuth {

		$eUserAuth = UserAuth::model()
			->select([
				'id',
				'password',
				'user' => User::getSelection()
			])
			->whereType(UserAuth::BASIC)
			->whereLogin($login)
			->get();

		if(
			$eUserAuth->empty() or
			$eUserAuth['user']->empty() or // Account deleted
			password_verify($password, $eUserAuth['password']) === FALSE // Check user password
		) {
			return new UserAuth();
		}

		return $eUserAuth;

	}

	/**
	 * Log a user in without any check
	 */
	public static function logInUser(User $eUser, bool $remember = FALSE): bool {

		$eUser->expects(['id']);

		if(
			\Route::getRequestedWith() !== 'cli' and
			ChallengeLib::isRequired($eUser)
		) {
			return User::fail('connectionChallenge');
		}

		if(

			User::model()
				->select(User::getSelection())
				->whereStatus(User::ACTIVE)
				->get($eUser) === FALSE or

			self::doLogIn($eUser) === FALSE

		) {
			User::fail('connectionInvalid');
			return FALSE;
		} else {

			if($remember) {
				self::setAutoLoginCookie($eUser);
			}
			return TRUE;
		}

	}

	/**
	 * Database and session processes for user login
	 *
	 */
	protected static function doLogIn(User $eUser, string $type = Log::LOGIN): bool {

		$eUser->expects(['id']);
		$eUser->expects(['email', 'status', 'deletedAt', 'onlineToday']); // These properties must be initialized in SignUpLib::create()

		$loggedAt = User::model()->now();
		$isRegularLogin = ($type === Log::LOGIN or $type === Log::LOGIN_AUTO);

		if($isRegularLogin) {

			$affected = User::model()
				->whereStatus(User::ACTIVE)
				->update($eUser, [
					'loggedAt' => $loggedAt,
					'seen' => new \Sql('seen + 1'),
					'onlineToday' => TRUE,
					'ping' => $loggedAt
				]);

			// User is not valid
			if($affected === 0) {
				return FALSE;
			}

			// Log out connected user first
			try {

				$eUserOnline = new User(['id' => \session\SessionLib::get('user')]);

				self::logOut($eUserOnline);

			} catch(\Exception $e) {

			}

		}

		// L'identifiant de session change avec le niveau de privilège : celui qui a servi avant la
		// connexion a pu être choisi par un tiers, et le garder lui donnerait la session
		// authentifiée. Avant la trace, qui rend `Log.sid` par `SPECIAL(sid)` : journalisée avant,
		// elle nommerait l'identifiant que la régénération vient de détruire.
		\session\SessionLib::regenerate();

		LogLib::add($eUser, $type);

		// La reconnexion par cookie n'est pas un geste de la personne, qui ouvre la page qu'elle a demandée
		if($type !== Log::LOGIN_AUTO) {
			\main\OutsideLib::open();
		}

		\session\SessionLib::set('userLoggedAt', $loggedAt);
		\session\SessionLib::set('userDeletedAt', $eUser['deletedAt']);

		\session\SessionLib::set('user', $eUser['id']);

		if($eUser->isSuperAccount()) {
			AdminWatchLib::start();
		}

		if($isRegularLogin) {

			$firstTimeToday = ($eUser['onlineToday'] === FALSE);

			$firstTime = (
				$eUser['seniority'] === 1 and
				$firstTimeToday
			);

			self::notify('logIn', $eUser, $firstTime, $firstTimeToday);

		}

		self::$eUserOnline = NULL;

		return TRUE;

	}

	/**
	 * Logs $eUserAction into $eUser account
	 *
	 */
	public static function logInExternal(User $eUser, User $eUserAction): bool {

		$eUser->expects(['status']);

		$eUserOld = new User(['id' => \session\SessionLib::get('user')]);

		if(self::isLoggedExternal()) {
			return FALSE;
		}

		// `doLogIn()` ne relit le statut que pour une connexion ordinaire : sans ce refus, un compte fermé
		// ou suspendu se rouvrirait par la prise d'identité
		if($eUser['status'] !== User::ACTIVE) {
			return User::fail('loginExternal.inactive');
		}

		// First : logOut $eUserAction
		self::logOut($eUserAction, forgetDevice: FALSE);

		// Second : logIn $eUserAction as if it was $eUser
		self::doLogIn($eUser, Log::LOGIN_EXTERNAL);

		\session\SessionLib::set('userOld', $eUserOld['id']);

		// La session prend l'adresse de l'administrateur pour référence, `logOut()` venant de la vider
		AdminWatchLib::start();
		AdminWatchLib::countGesture($eUserAction, AdminWatchLib::GESTURE_LOGIN_EXTERNAL);

		// La session nomme les deux comptes : fermer les sessions de l'un ou de l'autre la ferme
		self::notify('logInExternal', $eUser, $eUserOld);

		return TRUE;

	}

	/**
	 * Logs out from the user's account and relogs in the good account
	 *
	 * @param bool
	 */
	public static function logOutExternal(): bool {

		try {
			$eUserOld = new User(['id' => \session\SessionLib::get('userOld')]);
		} catch(\Exception $e) {
			return FALSE;
		}

		$eUser = self::getOnline();

		// `getOnline()` a déjà fermé la session d'un emprunteur qui n'est plus administrateur
		if($eUser->empty()) {
			return TRUE;
		}

		// logs out from the previous account
		self::logOut($eUser, forgetDevice: FALSE);

		// Le compte en ligne se relit après le retour, qui peut ne rien rouvrir
		self::$eUserOnline = NULL;

		// Le compte retrouvé n'a redonné ni mot de passe ni code : banni depuis, ou devant un défi que
		// ce navigateur ne lève plus, il repasse par la connexion
		if(
			User::model()
				->select(User::getSelection())
				->get($eUserOld) and
			BanLib::isBanned($eUserOld, getIp()) === FALSE and
			ChallengeLib::isRequired($eUserOld) === FALSE
		) {

			// Second : logIn as the good user
			self::doLogIn($eUserOld, Log::LOGIN);

		}

		return TRUE;

	}

	/**
	 * Log a user out
	 *
	 */
	public static function logOut(User $eUser, bool $forgetDevice = TRUE): bool {

		$eUser->expects(['id']);

		LogLib::add($eUser, Log::LOGOUT);

		\session\SessionLib::clean();

		// Vider le contenu ne suffit pas : sans nouvel identifiant, celui qui vient de servir reste
		// valable jusqu'à `SessionLib::LIFETIME`, et se déconnecter ne reprendrait rien à qui l'a volé
		\session\SessionLib::regenerate();

		// Changer de compte dans un onglet effacerait la connexion automatique du navigateur entier
		if(
			$forgetDevice and
			\session\SessionLib::isTab() === FALSE
		) {

			$cookie = COOKIE(\session\SessionLib::getCookieName('autologin'));

			if(strpos($cookie, '.') !== FALSE) {

				list($key, $idUserAuto) = explode('.', $cookie);
				self::deleteAutoLoginCookie($idUserAuto, $key);
			}

		}

		self::notify('logOut', $eUser);

		return TRUE;

	}

	/**
	 * Is the connected user someone logged onto another account?
	 */
	public static function isLoggedExternal(): bool {
		return \session\SessionLib::exists('userOld');
	}

	/**
	 * Checks if the user is connected onto another account
	 */
	public static function checkLoginExternal(): ?array {

		if(self::isLoggedExternal() === FALSE) {
			return NULL;
		}

		$eUserAction = new User(['id' => \session\SessionLib::get('userOld')]);
		$eUser = self::getOnline();

		return [$eUser, $eUserAction];

	}

}
?>
