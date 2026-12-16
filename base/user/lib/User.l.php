<?php
namespace user;

/**
 * User basic functions
 */
class UserLib extends UserCrud {

	use \Notifiable;

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function(User $e) {
			$properties = match($e['type']) {
				User::PRIVATE => ['firstName', 'lastName', 'phone', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry', 'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'invoiceCountry'],
				User::PRO => ['firstName', 'lastName', 'legalName', 'phone', 'birthDate', 'sex', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry', 'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'invoiceCountry', 'siret'],
			};

			// Un champ désactivé n'est pas posté : construit, le numéro d'un administrateur serait lu comme vidé
			if($e->isSuperAccount()) {
				$properties = array_values(array_diff($properties, ['phone']));
			}

			return $properties;

		};
	}

	public static function count(): int {

		return \Cache::redis()->query('user-count', function() {

			return User::model()
				->whereStatus(User::ACTIVE)
				->count();

		}, 86400);

	}

	public static function getByEmail(string $email, array $properties = []): User {

		return User::model()
			->select($properties ?: User::getSelection())
			->whereEmail($email)
			->get();

	}

	public static function getAdmins(): \Collection {

		return User::model()
			->select(User::getSelection())
			->whereId('IN', UserSetting::$admin)
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	public static function getFromQuery(string $query, ?array $properties = []): \Collection {

		if(strpos($query, '#') === 0 and ctype_digit(substr($query, 1))) {

			\user\User::model()->whereId(substr($query, 1));

		} else {

			\user\User::model()->where('
				IF(firstName IS NULL, lastName, CONCAT(firstName, " ", lastName)) LIKE '.\user\User::model()->format('%'.$query.'%').' OR
				email = '.\user\User::model()->format($query).'
			');

		}

		return \user\User::model()
			->select($properties ?: User::getSelection())
			->whereVisibility(User::PUBLIC)
			->whereStatus(\user\User::ACTIVE)
			->getCollection(0, 20);

	}

	/**
	 * Triggers the email verification send
	 */
	public static function triggerSendVerifyEmail(User $eUser, bool $change) {
		self::notify('sendVerifyEmail', $eUser, $change);
	}

	/**
	 * Return the last known IP of a user by searching the login logs.
	 */
	public static function getLastKnownIp(User $eUser) {

		$eUser->expects(['id']);

		return Log::model()->select('ip')
			->whereUser($eUser)
			->whereAction(Log::LOGIN)
			->sort(['createdAt' => SORT_DESC])
			->getValue('ip');

	}

	/**
	 * Get all user which login actions were on the same $ip address.
	 * /!\ This method is slow and requests all the log tables /!\
	 */
	public static function getByIp(string $ip): array {

		$cLog = Log::model()
			->select(['uniqUser' => new \Sql('DISTINCT(user)')])
			->whereAction(Log::LOGIN)
			->whereIp($ip)
			->getCollection(NULL, NULL, 'uniqUser');

		return $cLog->getColumn('uniqUser');
	}

	/**
	 * Count all user which login actions were on the same $ip address.
	 * /!\ This method is slow and requests all the log tables /!\
	 */
	public static function countByIp(string $ip): int {

		return count(self::getByIp($ip));

	}

	/**
	 * Checks that the email can be used to reset the password
	 */
	public static function checkForgottenPasswordLink(string $email, int $expires = 1): ?UserAuth {

		// 1. check the email is a basic auth
		// Les rôles décident de la marque et des adresses du courriel (UserUi::getAccountBrand()).
		$eUser = User::model()
			->select('id', 'email', 'status', 'roleProducer', 'roleConsultant', 'roleTeacher')
			->whereEmail($email)
			->get();

		// Une adresse inconnue ne se signale pas : le refus dirait à qui la tente qu'aucun compte ne la porte
		if($eUser->empty()) {
			return NULL;
		}

		// Un administrateur ne retrouve pas son mot de passe par sa boite : elle suffirait à ouvrir
		// son compte. Le refus se tait comme pour une adresse inconnue.
		if($eUser->isSuperAccount()) {
			return NULL;
		}

		$cUserAuth = UserAuth::model()
			->select('id', 'user', 'type')
			->whereUser($eUser)
			->getCollection(NULL, NULL, 'type');

		if($cUserAuth->count() === 0) {
			return NULL;
		}

		foreach([UserAuth::BASIC] as $type) {

			if(isset($cUserAuth[$type])) {

				if($type === UserAuth::BASIC) {

					// 2. generate the hash
					// Le jeton ne s'écrit en base qu'haché, comme celui du lien de connexion. L'élément porte le
					// clair, `clearToken`, pour le courriel ou l'écran qui le donne
					$token = bin2hex(random_bytes(ChallengeLib::TOKEN_BYTES));

					$eUserAuth = new UserAuth([
						'hashExpirationDate' => new \Sql('NOW() + INTERVAL '.$expires.' DAY'),
						'passwordHash' => ChallengeLib::hashToken($token),
						'user' => $eUser
					]);

					$eUserAuth['clearToken'] = $token;

					return $eUserAuth;

				}
			}

		}


	}

	/**
	 * Sets the hash, the expiration date of the hash and sends the email
	 */
	public static function sendForgottenPasswordLink(UserAuth $eUserAuth): bool {

		if(self::updateForgottenPasswordLink($eUserAuth)) {

			$eLoginLink = LoginLinkLib::open($eUserAuth['user']);

			$content = UserUi::getForgottenPasswordMail(
				$eUserAuth['clearToken'],
				$eUserAuth['user'],
				$eLoginLink->empty() ? NULL : $eLoginLink['clearToken']
			);

			\main\MailLib::getInstance()
				->setFromName(UserUi::getAccountBrand($eUserAuth['user']))
				->setTo($eUserAuth['user']['email'])
				->setContent(...$content)
				->send();

			return TRUE;
		} else {
			return FALSE;
		}

	}

	/**
	 * Sets the hash, the expiration date of the hash and sends the email
	 */
	public static function updateForgottenPasswordLink(UserAuth $eUserAuth): bool {

		return UserAuth::model()
			->select('passwordHash', 'hashExpirationDate')
			->whereType(UserAuth::BASIC)
			->whereUser($eUserAuth['user'])
			->update($eUserAuth) > 0;

	}

	/**
	 * Deletes old password hashes
	 *
	 */
	public static function cleanForgottenPasswordHash(): int {

		return UserAuth::model()
			->whereType(UserAuth::BASIC)
			->where('hashExpirationDate < NOW()')
			->update('passwordHash = NULL, hashExpirationDate = NULL');

	}

	/**
	 * Deletes old password hashes
	 *
	 */
	public static function cleanForgottenPasswordHashByUser(User $eUser): int {

		return UserAuth::model()
			->whereUser($eUser)
			->where('hashExpirationDate >= NOW()')
			->whereType(UserAuth::BASIC)
			->update('passwordHash = NULL, hashExpirationDate = NULL');

	}

	/**
	 * Checks that the user has this hash
	 */
	public static function getUserByHashAndEmail(string $hash, string $email): User {

		$eUser = User::model()
			->select('id', 'email')
			->whereEmail($email)
			->get();

		if($eUser->empty()) {
			User::fail('internal');
			return new User();
		}

		// Un lien émis avant que le compte devienne administrateur ne vaut plus
		if($eUser->isSuperAccount()) {
			User::fail('invalidLinkForgot');
			return new User();
		}

		$eUserAuth = UserAuth::model()
			->select('id')
			->whereUser($eUser)
			->whereType(UserAuth::BASIC)
			->wherePasswordHash(ChallengeLib::hashToken($hash))
			->where('hashExpirationDate > NOW()')
			->get();

		if($eUserAuth->empty()) {
			User::fail('invalidLinkForgot');
			return new User();
		}

		$eUser['auth'] = $eUserAuth;

		return $eUser;

	}


	/**
	 * Update seniority of users
	 */
	public static function updateSeniority(): void {

		User::model()
			->whereOnlineToday(TRUE)
			->update([
				'onlineToday' => FALSE,
				'seniority' => new \Sql('seniority + 1')
			]);
	}

	public static function getNew(): User {

		return new User([
			'invoiceCountry' => \user\UserLib::getDefaultCountry(),
			'roleCustomer' => FALSE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

	}

	public static function create(User $e, bool $verifiedByDefault = TRUE): void {

		$e->expects(['firstName', 'lastName', 'email', 'visibility']);

		$e['verified'] = $verifiedByDefault;

		if(
			$e['roleCustomer'] === FALSE and
			$e['roleProducer'] === FALSE and
			$e['roleConsultant'] === FALSE and
			$e['roleTeacher'] === FALSE
		) {
			throw new \UnsupportedException();
		}

		try {
			User::model()->insert($e);
		}
		catch(\DuplicateException) { // User.email

			User::fail('email.duplicate');

		}

	}

	/**
	 * Gets the country for the user for the sign up
	 *
	 * @return array
	 */
	public static function getDefaultCountry(): Country {
		return new GeoliteLib()->getCountry();
	}

	/**
	 * Update an existing user profile
	 *
	 */
	public static function update(User $e, array $properties): void {

		$e->expects(['id']);

		// Special case for e-mail
		$email = array_search('email', $properties);

		if($email !== FALSE) {

			unset($properties[$email]);
			SignUpLib::updateEmail($e, TRUE);

		}

		if(
			in_array('deliveryCountry', $properties) and
			$e->hasInvoiceAddress() === FALSE
		) {

			$e['invoiceCountry'] = $e['deliveryCountry'];
			$properties[] = 'invoiceCountry';

		}

		array_delete($properties, 'deliveryAddressMandatory');

		if($properties) {

			// Lues avant l'écriture : une adresse vide ne dit pas seule si la personne vient de la retirer
			$eUserBefore = User::model()
				->select(['deliveryCity', 'invoiceCity'])
				->whereId($e['id'])
				->get();

			$affected = User::model()
				->select($properties)
				->update($e);

			if($affected > 0) {
				self::notify('update', $e, $properties, $eUserBefore);
			}

		}

	}

	public static function delete(User $e): void {
		throw new \Exception('Not implemented yet');
	}

	public function getDailyUsersStats(): array {

		return User::model()
			->select([
				'producer' => new \Sql('SUM(roleProducer)', 'int'),
				'teacher' => new \Sql('SUM(roleTeacher)', 'int'),
				'consultant' => new \Sql('SUM(roleConsultant)', 'int'),
			])
			->wherePing('>=', new \Sql('CONCAT(CURDATE(), " 00:00:00")'))
			->whereVisibility(User::PUBLIC)
			->get()
			->getArrayCopy();

	}

	public function getActiveUsersStats(int $days = 30): array {

		return User::model()
			->select([
				'producer' => new \Sql('SUM(roleProducer)', 'int'),
				'teacher' => new \Sql('SUM(roleTeacher)', 'int'),
				'consultant' => new \Sql('SUM(roleConsultant)', 'int'),
			])
			->wherePing('>=', new \Sql('NOW() - INTERVAL '.$days.' DAY'))
			->whereVisibility(User::PUBLIC)
			->get()
			->getArrayCopy();

	}

}
?>
