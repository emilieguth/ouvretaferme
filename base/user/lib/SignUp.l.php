<?php
namespace user;

/**
 * Handle user signup and profile edition
 */
class SignUpLib {

	use \Notifiable;

	/**
	 * Un autre hôte qui porte des comptes ne sert pas forcément toutes les inscriptions, et refuse alors celles qu'il
	 * ne sert pas. Les observateurs appartiennent au code de la commercialisation, que l'export public retire.
	 */
	public static function validateHost(string $page): void {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			self::notify('validateHost', $page);
		}

	}

	/**
	 * Refuse d'écrire un mot de passe sur une installation qui n'en tient aucun (`UserSetting::$passwordOpen`).
	 * Appelée par chaque méthode qui écrit un `UserAuth::BASIC`, seules à le faire : aucune page n'a à y penser.
	 */
	public static function checkPasswordOpen(): bool {

		if(UserSetting::$passwordOpen === FALSE) {
			User::fail('sandbox.closed');
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Check if terms of service have been accepted
	 */
	public static function checkTos(array $input) {

		$tos = var_filter($input['tos'] ?? NULL, 'bool');

		if(UserSetting::TOS_URL !== NULL and $tos === FALSE) {
			User::fail('tos.accepted');
		}

	}

	public static function createBasic(User $eUser, array $input): void {

		$fw = new \FailWatch();

		// Avant la lecture du formulaire : une inscription fermée répond par son refus, pas par les erreurs de saisie.
		self::checkPasswordOpen();

		$fw->validate();

		self::match(UserAuth::BASIC, $eUser, $input);
		self::matchBasicPassword('create', $eUser, $input);
		self::checkTos($input);

		$fw->validate();

		ThrottleLib::checkSignUp();

		$fw->validate();

		self::create($eUser, FALSE);

		$fw->validate();

		TosLib::acceptOnSignUp($eUser);

	}

	/**
	 * Check if a user can be created with basic authentication using the given input
	 * - email: user[email] *
	 */
	public static function match(string $auth, User $eUser, array $input, array $additionalProperties = []): bool {

		$eUser->add([
			'visibility' => User::PUBLIC,
			'auth' => new UserAuth()
		]);

		$fw = new \FailWatch;

		$eUser->build(['type'], $input);

		if($fw->ko()) {
			return FALSE;
		}

		$properties = [
			'email', 'firstName', 'lastName', 'legalName',
			'deliveryCountry', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity'
		];

		if($eUser['type'] === User::PRO) {
			$properties = array_merge($properties, [
				'invoiceCountry', 'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity',
				'siret'
			]);
		}

		$properties = array_merge($properties, $additionalProperties);

		$eUser->build($properties, $input);

		if($eUser->offsetExists('id') === FALSE) {

			self::notify('signUpCheck', $auth, $eUser, $input);

		}

		if($fw->ok()) {

			$eUser['auth']['type'] = $auth;
			$eUser['auth']['login'] = $eUser['email'];

			if($eUser['type'] === User::PRIVATE) {
				$eUser['invoiceCountry'] = $eUser['deliveryCountry'];
			}

			return TRUE;

		} else {
			return FALSE;
		}

	}

	/**
	 * Check if a password is valid using the given input
	 * - password/passwordBis : userAuth[password] *
	 */
	public static function matchBasicPassword(string $action, User $eUser, array $input) {

		if($action === 'update') {

			$eUser['auth'] = self::getBasicAuth($eUser);

			// The user might come from social connection
			if($eUser['auth']->empty()) {

				self::match('update', $eUser, $input);

				if(UserAuth::model()->whereLogin($eUser['email'])->whereType(UserAuth::BASIC)->exists()) {
					User::fail('email.duplicate');
					return;
				}

				$eUser['auth'] = new UserAuth([
					'user' => $eUser,
					'type' => UserAuth::BASIC,
					'login' => $eUser['email']
				]);

			} else {

				// Rogné comme la connexion rogne la saisie (`POST()`)
				$passwordOld = $input['passwordOld'] ?? NULL;

				self::checkCurrentPassword($eUser['auth'], is_string($passwordOld) ? trim($passwordOld) : NULL);

			}

		}

		$l = new \PropertyList();

		// Le mot de passe, sa confirmation et l'ancien se rognent tous comme la connexion rogne la saisie (`POST()`, `trim()`
		// sans les blancs Unicode) : un condensat posé d'un autre rognage refuserait ensuite la saisie qui l'a créé
		$l->property('password')
			->replaceCast(function(mixed &$password): bool {

				$password = is_string($password) ? trim($password) : NULL;

				return TRUE;

			})
			->addAfterCheck('length', function($password) {
				return (
					$password !== NULL and
					strlen($password) >= UserSetting::PASSWORD_SIZE_MIN
				);
			})
			->addAfterCheck('hash', function(&$password) {

				// Valid password, we hash it
				$password = password_hash($password, PASSWORD_DEFAULT);

				return TRUE;

			})
			->addAfterCheck('match', function($password, \PropertyList $l) {

				if(array_key_exists('passwordBis', $l->input)) {
					return (
						is_string($l->input['passwordBis']) and
						password_verify(trim($l->input['passwordBis']), $password)
					);
				} else {
					// Sometimes we don't ask for a bis password
					return TRUE;
				}

			});


		$eUser['auth']->build(['password'], $input, $l);

	}

	public static function getBasicAuth(User $eUser): UserAuth {

		return UserAuth::model()
			->select('id', 'password')
			->whereType(UserAuth::BASIC)
			->whereUser($eUser)
			->get();

	}

	/**
	 * A user proves they know their current password before a sensitive change (password, e-mail)
	 */
	public static function checkCurrentPassword(UserAuth $eUserAuth, ?string $password): bool {

		$eUserAuth->expects(['password']);

		if(
			$password === NULL or
			password_verify($password, $eUserAuth['password']) === FALSE
		) {
			return UserAuth::fail('passwordOld.invalid');
		}

		return TRUE;

	}

	/**
	 * Create a new user in the database.
	 */
	public static function create(\Element $eUser, bool $verifiedByDefault = TRUE) {

		$eUser->expects(['auth', 'visibility', 'deliveryCountry']);

		if($eUser['auth']['type'] === UserAuth::BASIC and self::checkPasswordOpen() === FALSE) {
			return FALSE;
		}

		// Required by doLogIn() for log in just after create
		$eUser['status'] = User::ACTIVE;
		$eUser['deletedAt'] = NULL;
		$eUser['seniority'] = 1;
		$eUser['verified'] = $verifiedByDefault;
		$eUser['onlineToday'] = FALSE;

		// L'e-mail de bienvenue part par l'observateur de `signUpCreate`. Une porte qui envoie le
		// sien après la création pose FALSE avant d'appeler.
		$eUser->add([
			'sendMail' => TRUE
		]);

		// We check if this IP is banned before creating the account
		$eBan = BanLib::getByIp(getIp());

		if($eBan->empty() === FALSE) {

			// In case of specific registration methods we store data to generate the good error message after redirection.
			if($eUser['auth']['type'] !== UserAuth::BASIC) {
				\session\SessionLib::set('activeBanForUser', $eBan['id']);
			}

			return User::fail('signUpBanned', ['eBan' => $eBan]);
		}

		try {

			User::model()->beginTransaction();

			// Add user
			User::model()->insert($eUser);

			try {

				// Add user authentication
				$eUser['auth']['user'] = $eUser;
				UserAuth::model()->insert($eUser['auth']);

				$fw = new \FailWatch;

				self::notify('signUpCreate', $eUser);

				if($fw->ko()) {

					User::model()->rollBack();

					self::notify('dropDelete', $eUser);

					return FALSE;

				} else {
					User::model()->commit();
				}

			}
			catch(\DuplicateException $e) { // UserAuth.login

				User::model()->rollBack();

				return User::fail('email.duplicate');

			}

		}
		catch(\DuplicateException $e) { // User.email

			User::model()->rollBack();

			$eUserCheck = User::model()
				->select('id', 'email')
				->whereEmail($eUser['email'])
				->get();

			if($eUserCheck->empty() === FALSE) {

				$cUserAuth = UserAuth::model()
					->select('user', 'type')
					->whereUser($eUserCheck)
					->getCollection(NULL, NULL, 'type');

				if($cUserAuth->offsetExists(UserAuth::BASIC)) {
					User::fail('email.signUpDuplicate');
					return FALSE;
				}

			}

			User::fail('email.duplicate');
			return FALSE;

		}

		return TRUE;

	}

	/**
	 * Checks if a user can update its email/password
	 */
	public static function canUpdate(User $eUser): array {

		if($eUser->empty()) {

			return [
				'email' => FALSE,
				'drop' => FALSE,
				'password' => FALSE,
				'hasPassword' => FALSE,
				'cUserAuth' => new \Collection()
			];

		}

		$cUserAuth = UserAuth::model()
			->select('type')
			->whereUser($eUser)
			->getCollection(NULL, NULL, 'type');

		$values = [
			// Là où le compte ne se règle pas sur place, sa suppression ne se demande plus. Celle qui court s'annule
			// encore depuis la bannière du gabarit (`Base.php`) : sinon le compte partirait à l'échéance sans retour.
			'drop' => (UserSetting::$accountOpen or $eUser['deletedAt'] !== NULL),
			'email' => UserSetting::$emailOpen,
			'password' => UserSetting::$passwordOpen,
			'hasPassword' => $cUserAuth->offsetExists(UserAuth::BASIC),
			'cUserAuth' => $cUserAuth
		];

		self::notify('canUpdate', $eUser, $cUserAuth, $values);

		return $values;

	}

	/**
	 * Update email of an existing user.
	 */
	public static function updateEmail(User $eUser, bool $verified = FALSE): bool {

		$eUser->expects(['id', 'email']);

		if(UserSetting::$emailOpen === FALSE) {
			return User::fail('sandbox.email');
		}

		$changed = FALSE;

		try {

			User::model()->beginTransaction();

			// Update email
			if(User::model()
				->select('email')
				->update($eUser) > 0) {

				$changed = TRUE;

				// In case email has change we re init the verified flag
				$eUser['verified'] = $verified;
				$eUser['bounce'] = FALSE;

				User::model()
					->select('verified', 'bounce')
					->update($eUser);

				// La confiance des navigateurs reste (`ChallengeLib::revoke()`) : après une adresse mal saisie, un
				// administrateur sans mobile ne recevrait plus aucun code
				ChallengeLib::revokePending($eUser);

				// Update basic auth
				UserAuth::model()
					->whereUser($eUser)
					->whereType(UserAuth::BASIC)
					->update(['login' => $eUser['email']]);

				// Une session ou une reconnexion ouverte ailleurs survivrait au changement d'adresse,
				// qui est le premier geste de qui reprend son compte
				self::deleteAutoLogIn($eUser);

				// Les liens déjà envoyés sont dans l'ancienne boite. Dans la transaction : annulée, elle garde
				// l'ancienne adresse, et les liens restent valables avec elle
				LoginLinkLib::revoke($eUser);
				UserLib::cleanForgottenPasswordHashByUser($eUser);

				\session\SessionLib::killByUser($eUser, session_id());

				$eUserOnline = ConnectionLib::getOnline();

				if(
					$eUserOnline->notEmpty() and
					$eUserOnline->is($eUser)
				) {

					\session\SessionLib::set('user', $eUser['id']);

				}

				if($eUser['verified'] === FALSE) {
					$change = TRUE;
					self::notify('sendVerifyEmail', $eUser, $change);
				}

				$properties = ['email'];
				self::notify('update', $eUser, $properties);

			}

			User::model()->commit();

		} catch(\DuplicateException $e) { // User.email

			User::model()->rollBack();

			return User::fail('email.duplicate');

		}

		// L'adresse d'un autre compte changée par un administrateur se compte une fois validée : la
		// surveillance peut envoyer un SMS, qui ne doit pas partir pendant que la ligne est verrouillée
		if($changed) {

			$eUserOnline = ConnectionLib::getOnline();

			if(
				ConnectionLib::isSuper() and
				$eUserOnline->is($eUser) === FALSE
			) {
				AdminWatchLib::countGesture($eUserOnline, AdminWatchLib::GESTURE_EMAIL);
			}

		}

		return TRUE;

	}

	/**
	 * Retire les reconnexions automatiques du compte : toutes, la seule `$eUserAuto`, ou toutes sauf
	 * `$eUserAutoKept`, celle du navigateur qui demande (écran « Mes sessions », `UserSessionLib`).
	 */
	public static function deleteAutoLogIn(User $eUser, UserAuto $eUserAuto = new UserAuto(), UserAuto $eUserAutoKept = new UserAuto()): void {

		UserAuto::model()
			->whereUser($eUser)
			->whereId($eUserAuto, if: $eUserAuto->notEmpty())
			->whereId('!=', $eUserAutoKept, if: $eUserAutoKept->notEmpty())
			->delete();

	}

	/**
	 * Save a new password, and close every other session opened on the account
	 *
	 * `$token` est le jeton de mot de passe oublié qui autorise l'écriture. Il se consomme dans l'écriture
	 * elle-même : servi, révoqué ou expiré, il n'écrit rien.
	 */
	public static function updatePassword(User $eUser, ?string $token = NULL): bool {

		$eUser->expects(['id', 'auth' => ['password']]);

		if(self::checkPasswordOpen() === FALSE) {
			return FALSE;
		}

		if(
			$token === NULL and
			UserAuth::model()
				->whereUser($eUser)
				->whereType(UserAuth::BASIC)
				->exists() === FALSE
		) {

			UserAuth::model()->insert($eUser['auth']);
			self::updateEmail($eUser);

		} else {

			if($token !== NULL) {
				UserAuth::model()
					->wherePasswordHash(ChallengeLib::hashToken($token))
					->where('hashExpirationDate > NOW()');
			}

			// Un tableau de valeurs : l'écriture est bornée par le compte et le jeton, pas par l'identifiant de l'authentification
			$affected = UserAuth::model()
				->whereUser($eUser)
				->whereType(UserAuth::BASIC)
				->update([
					'password' => $eUser['auth']['password'],
					'passwordHash' => NULL,
					'hashExpirationDate' => NULL
				]);

			if($token !== NULL and $affected === 0) {
				return User::fail('invalidLinkForgot');
			}

		}

		// Les défis se ferment avant ce qu'un défi réussi accorde
		ChallengeLib::revokePending($eUser);

		self::deleteAutoLogIn($eUser);

		ChallengeLib::revoke($eUser);

		// Un lien de connexion déjà envoyé ouvrirait encore le compte
		LoginLinkLib::revoke($eUser);

		\session\SessionLib::killByUser($eUser, session_id());
		\api\AccessTokenLib::revokeOfficialByUsers([$eUser]);

		return TRUE;

	}

	/**
	 * Create a password for a user
	 */
	public static function createPassword(User $eUser): bool {

		$eUser->expects(['auth' => ['password']]);

		if(self::checkPasswordOpen() === FALSE) {
			return FALSE;
		}

		$eUserAuth = $eUser['auth'];
		$eUserAuth['user'] = $eUser;
		$eUserAuth['type'] = UserAuth::BASIC;

		try {
			UserAuth::model()->insert($eUserAuth);
		} catch(\DuplicateException) {
			self::updatePassword($eUser);
		}

		return TRUE;

	}

}
?>
