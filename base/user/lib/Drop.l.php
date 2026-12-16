<?php
namespace user;

/**
 * Drop a user
 */
class DropLib {

	use \Notifiable;


	/**
	 * Envoie au compte le code qui confirme la demande de suppression (`MailCodeLib`), à la place d'une connexion
	 * récente : le code prouve que celui qui demande lit aussi la boite du compte.
	 */
	public static function sendCloseCode(User $eUser): MailCode {

		$eUser->expects(['id', 'email']);

		return MailCodeLib::open($eUser, MailCode::CLOSE, NULL, NULL, fn(string $code) => DropUi::getCodeMail($eUser, $code));

	}

	public static function getCloseCode(User $eUser): MailCode {
		return MailCodeLib::getPending($eUser, MailCode::CLOSE, NULL);
	}

	/**
	 * Demande la suppression du compte, sur le code reçu par e-mail. Le compte sort d'abord du planning de chaque
	 * structure où il l'est encore (décidé le 03/12) : une structure qui refuse le garde, et la demande ne s'écrit
	 * pas. Les sorties déjà jouées restent, et une annulation ne les défait pas.
	 *
	 * La demande ne s'écrit que sur un compte sans demande en cours : un second envoi ne la repousse pas, et ne se
	 * prend jamais pour une annulation.
	 */
	public static function requestClose(User $eUser, ?string $code): bool {

		$eUser->expects(['id', 'email']);

		$eMailCode = self::getCloseCode($eUser);

		if($eMailCode->empty()) {
			return MailCode::fail('expired');
		}

		if(MailCodeLib::verify($eMailCode, $code) === FALSE) {
			return FALSE;
		}

		$cStructureRefused = \hr\TeammateLib::leaveByUser($eUser);

		if($cStructureRefused->notEmpty()) {
			return User::fail('closePlanning', [$cStructureRefused]);
		}

		if(self::writeDeletedAt($eUser, User::model()->now('datetime', UserSetting::CLOSE_TIMEOUT.' DAY')) === FALSE) {
			return User::fail('closeRequested');
		}

		\session\SessionLib::set('userDeletedAt', $eUser['deletedAt']);

		if($eUser['email'] !== NULL) {
			self::notify('close', $eUser);
		}

		return TRUE;

	}

	/**
	 * Annule une demande de suppression en cours, sans code : elle ne détruit rien. Un e-mail le dit au compte, seule
	 * trace d'une annulation faite par quelqu'un d'autre qui tiendrait sa session.
	 */
	public static function cancelClose(User $eUser): bool {

		$eUser->expects(['id', 'email']);

		if(self::writeDeletedAt($eUser, NULL) === FALSE) {
			return User::fail('closeNotRequested');
		}

		\session\SessionLib::set('userDeletedAt', NULL);

		EmailLib::sendCloseCanceled($eUser);

		return TRUE;

	}

	/**
	 * Pose ou retire la demande, sur la seule ligne du compte et seulement si elle bascule : poser exige qu'aucune ne
	 * coure, retirer qu'une coure. Rien d'écrit rend faux, ce qui écarte un second onglet sans rien toucher.
	 */
	private static function writeDeletedAt(User $eUser, ?string $deletedAt): bool {

		$eUser['deletedAt'] = $deletedAt;

		$mUser = User::model()->select('deletedAt');

		if($deletedAt === NULL) {
			$mUser->whereDeletedAt('!=', NULL);
		} else {
			$mUser->whereDeletedAt(NULL);
		}

		$affected = $mUser->update($eUser);

		return ($affected > 0);

	}

	/**
	 * Close accounts
	 */
	public static function closeExpired() {

		$cUser = User::model()
			->select(['id', 'visibility'])
			->where('deletedAt IS NOT NULL AND deletedAt < NOW()')
			->whereStatus('!=', User::CLOSED)
			->recordset()
			->getCollection();

		foreach($cUser as $eUser) {

			// Remis au planning pendant le délai, le compte en sort comme à la demande ; une structure qui refuse le
			// garde ouvert jusqu'au passage suivant.
			if(\hr\TeammateLib::leaveByUser($eUser)->notEmpty()) {
				continue;
			}

			self::closeNow($eUser);

		}

	}

	/**
	 * Close now a user
	 * For admin purpose only
	 *
	 */
	public static function closeNow(User $eUser) {

		$eUser->expects(['id', 'visibility']);

		self::notify('dropClose', $eUser);

		User::model()->beginTransaction();

		User::model()
			->update($eUser, [
				'email' => NULL,
				'birthDate' => NULL,
				'sex' => NULL,
				'deletedAt' => new \Sql('NOW()'),
				'status' => User::CLOSED
			]);

		// Les sessions se ferment quelle que soit la visibilité : un compte privé peut en avoir une,
		// ouverte par une prise d'identité
		\session\SessionLib::killByUser($eUser);

		if($eUser['visibility'] === User::PUBLIC) {

			UserAuth::model()
				->whereUser($eUser)
				->update([
					'user' => NULL,
					'userArchive' => $eUser,
					'loginArchive' => new \Sql('login'),
					'login' => NULL,
				]);

			\api\AccessTokenLib::revokeOfficialByUsers([$eUser]);

		}

		User::model()->commit();

	}

	/**
	 * Delete a user from the database
	 *
	 */
	public static function delete(User $eUser) {

		self::notify('dropDelete', $eUser);

		TosLib::deleteByUser($eUser);

		UserAuth::model()
			->whereUser($eUser)
			->delete();

		User::model()->delete($eUser);

	}

}
?>
