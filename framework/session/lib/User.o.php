<?php
namespace session;

class UserObserverLib {

	public static function logIn(\user\User $eUser) {

		$sid = session_id();

		Session::model()
			->whereSid($sid)
			->update([
				'user' => $eUser
			]);

	}

	/**
	 * Une prise d'identité : la session sert le compte emprunté, et garde le compte qui l'emprunte
	 * pour que `SessionLib::killByUser()` la trouve par l'un comme par l'autre.
	 */
	public static function logInExternal(\user\User $eUser, \user\User $eUserOld) {

		Session::model()
			->whereSid(session_id())
			->update([
				'user' => $eUser,
				'userOld' => $eUserOld
			]);

	}

	public static function logOut(\user\User $eUser) {

		$sid = session_id();

		Session::model()
			->whereSid($sid)
			->update([
				'user' => NULL,
				'userOld' => NULL
			]);

	}

}
?>
