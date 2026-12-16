<?php

namespace user;

/**
 * Handle features relative to user and mail sending
 */
class EmailLib {

	/**
	 * Return true if the user has verified his last specified mail address and false otherwise.
	 */
	public static function isVerified(User $eUser): bool {

		$eUser->expects(['email', 'verified']);

		return (
			$eUser['email'] !== NULL and
			$eUser['verified'] === TRUE
		);

	}

	/**
	 * Sends the account closing confirmation mail
	 */
	public static function sendClose(User $eUser) {

		$eUser->expects(['id', 'email']);

		if($eUser['email'] === NULL) {
			return FALSE;
		}

		$content = UserUi::getCloseMail($eUser);

		\main\MailLib::getInstance()
			->setFromName(UserUi::getAccountBrand($eUser))
			->setTo($eUser['email'])
			->setContent(...$content)
			->send();
	}

	public static function sendCloseCanceled(User $eUser): void {

		$eUser->expects(['id', 'email']);

		if($eUser['email'] === NULL) {
			return;
		}

		\main\MailLib::getInstance()
			->setFromName(UserUi::getAccountBrand($eUser))
			->setTo($eUser['email'])
			->setContent(...DropUi::getCanceledMail($eUser))
			->send();

	}

	/**
	 * Send the hash to the user's by email.
	 */
	public static function sendSignUp(User $eUser) {

		$eUser->expects(['id', 'email']);

		if($eUser['email'] === NULL) {
			return FALSE;
		}

		$content = UserUi::getSignUpMail($eUser);

		\main\MailLib::getInstance()
			->setFromName(UserUi::getAccountBrand($eUser))
			->setTo($eUser['email'])
			->setContent(...$content)
			->send();

	}

	/**
	 * Send the hash to the user's by email to verify the address.
	 */
	public static function sendVerify(
		User $eUser,
		bool $change
	) {

		$eUser->expects(['id', 'email']);

		$hash = self::computeHash($eUser);

		$content = UserUi::getVerifyMail($eUser, $hash, $change);

		\main\MailLib::getInstance()
			->setFromName(UserUi::getAccountBrand($eUser))
			->setTo($eUser['email'])
			->setContent(...$content)
			->send();

	}

	/**
	 * Verify that the $actualHash match this specific $eUser.
	 */
	public static function validate(string $actualHash) {

		$eUser = self::getByHash($actualHash);

		if($eUser->empty()) {
			return User::fail('invalidHash');
		}

		if(ConnectionLib::isLogged()) {

			$eUserLogged = ConnectionLib::getOnline();

			if($eUser->is($eUserLogged) === FALSE) {
				return User::fail('hashConnectedWrongAccount');
			}

		}


		// Swith the user as verified
		$eUser['verified'] = TRUE;

		\user\User::model()
			->select('verified')
			->update($eUser);

	}

	/**
	 * Le lien de vérification d'une adresse, signé et borné à l'adresse de l'envoi.
	 *
	 * Signé et non chiffré : `CryptLib::encrypt()` est un AES-CBC sans authentification dont l'IV voyage
	 * en clair, donc le premier bloc d'un lien se réécrit sans connaître le secret. L'adresse n'entre pas
	 * dans le lien mais sous la forme d'un condensé, un lien de vérification voyageant en clair dans une
	 * chaîne de requête. Le préfixe le borne à cet usage, le secret `user` servant aussi à la référence
	 * d'une commande de boutique.
	 */
	public static function computeHash(User $eUser): string {

		$eUser->expects(['id', 'email']); // Mail can be null

		return \main\CryptLib::sign('userEmail:'.$eUser['id'].':'.\main\CryptLib::digest((string)$eUser['email'], 'user'), 'user');

	}

	/**
	 * L'utilisateur que ce lien désigne, vide si l'adresse a changé depuis l'envoi.
	 *
	 * Un lien chiffré, envoyé avant la signature, reçoit le refus d'un lien invalide, et son destinataire en
	 * redemande un depuis son compte. Le repli qui l'acceptait se forgeait sur l'IV d'un jeton `user` dont on
	 * connaît le clair, et un compte vérifiait ainsi une adresse posée sur lui sans la détenir.
	 */
	private static function getByHash(string $hash): User {

		$data = \main\CryptLib::verify($hash, 'user');

		if($data === NULL) {
			return new User();
		}

		$parts = explode(':', $data);

		if(
			count($parts) !== 3 or
			$parts[0] !== 'userEmail' or
			ctype_digit($parts[1]) === FALSE
		) {
			return new User();
		}

		$eUser = UserLib::getById((int)$parts[1], ['id', 'email']);

		if(
			$eUser->empty() or
			hash_equals(\main\CryptLib::digest((string)$eUser['email'], 'user'), $parts[2]) === FALSE
		) {
			return new User();
		}

		return $eUser;

	}

}
?>
