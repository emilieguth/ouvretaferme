<?php
namespace session;

/**
 * Une session tuée hors du web, par le cron qui ferme un compte (`DropLib::closeNow()`), doit aussi
 * disparaître de Redis : les requêtes web y lisent la session avant la base, et la clé restée la
 * gardait ouverte jusqu'à son expiration.
 *
 * Lancement : dev/test package=session file=SessionKill
 * Écrit une ligne de session, annulée par la transaction, et une clé `session-<sid>` dans le Redis de
 * dev, que le test efface.
 */
class SessionKillTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SessionModel();
	}

	public function testKillWithoutCacheForgetsRedis(): void {

		// Le cache d'un processus en ligne de commande, qui ne passe pas par l'ouverture de page
		SessionLib::setCache(new \EmptyCache());

		$sid = SessionLib::createSid();
		$key = 'session-'.$sid;

		// Insertion directe : SessionLib n'ouvre une session que sous session_start(), absent en ligne de
		// commande, et un identifiant tiré par createSid() n'a rien qu'une validation pourrait refuser
		$eSession = new Session([
			'sid' => $sid,
			'content' => '',
		]);

		Session::model()->insert($eSession);

		// La clé que la requête web a posée en lisant la session
		\Cache::redis()->set($key, '', SessionLib::REGENERATION);

		try {

			SessionLib::kill($sid);

			$this->assertFalse(\Cache::redis()->get($key), 'la clé Redis survit au kill()');
			$this->assertFalse(Session::model()->whereSid($sid)->exists(), 'la ligne survit au kill()');

		} finally {
			\Cache::redis()->delete($key);
		}

	}

	/**
	 * Une session de prise d'identité sert le compte emprunté (`user`) pour le compte d'un
	 * administrateur (`userOld`) : fermer les sessions de l'un ou de l'autre la ferme.
	 */
	public function testKillByUserFindsTheBorrowingSession(): void {

		SessionLib::setCache(new \EmptyCache());

		[$eUserBorrowed, $eUserAdmin, $eUserOther] = $this->getUsers();

		$sid = $this->insertSession($eUserBorrowed, $eUserAdmin);
		SessionLib::killByUser($eUserOther);
		$this->assertTrue(Session::model()->whereSid($sid)->exists(), 'un compte étranger à la session ne la ferme pas');

		SessionLib::killByUser($eUserAdmin);
		$this->assertFalse(Session::model()->whereSid($sid)->exists(), 'le compte qui emprunte ferme la session');

		$sid = $this->insertSession($eUserBorrowed, $eUserAdmin);
		SessionLib::killByUser($eUserBorrowed);
		$this->assertFalse(Session::model()->whereSid($sid)->exists(), 'le compte emprunté ferme la session');

	}

	public function testKillByUserSparesTheGivenSid(): void {

		SessionLib::setCache(new \EmptyCache());

		[$eUserBorrowed, $eUserAdmin] = $this->getUsers();

		$sid = $this->insertSession($eUserBorrowed, $eUserAdmin);
		$sidOther = $this->insertSession($eUserBorrowed, $eUserAdmin);

		SessionLib::killByUser($eUserAdmin, $sid);
		$this->assertTrue(Session::model()->whereSid($sid)->exists(), 'la session épargnée survit par userOld');
		$this->assertFalse(Session::model()->whereSid($sidOther)->exists());

		$sidOther = $this->insertSession($eUserBorrowed, $eUserAdmin);

		SessionLib::killByUser($eUserBorrowed, $sid);
		$this->assertTrue(Session::model()->whereSid($sid)->exists(), 'la session épargnée survit par user');
		$this->assertFalse(Session::model()->whereSid($sidOther)->exists());

	}

	public function testKillByUsersFindsTheBorrowingSession(): void {

		SessionLib::setCache(new \EmptyCache());

		[$eUserBorrowed, $eUserAdmin, $eUserOther] = $this->getUsers();

		$sid = $this->insertSession($eUserBorrowed, $eUserAdmin);
		SessionLib::killByUsers([$eUserOther['id']]);
		$this->assertTrue(Session::model()->whereSid($sid)->exists());

		SessionLib::killByUsers([$eUserOther['id'], $eUserAdmin['id']]);
		$this->assertFalse(Session::model()->whereSid($sid)->exists(), 'par userOld');

		$sid = $this->insertSession($eUserBorrowed, $eUserAdmin);
		SessionLib::killByUsers([$eUserBorrowed['id']]);
		$this->assertFalse(Session::model()->whereSid($sid)->exists(), 'par user');

	}

	/**
	 * Trois numéros de compte au-delà de tout compte réel : la table des sessions ne porte aucune
	 * contrainte vers celle des comptes, et aucune session vivante ne peut les nommer.
	 */
	private function getUsers(): array {

		return [
			new \user\User(['id' => 4294000001]),
			new \user\User(['id' => 4294000002]),
			new \user\User(['id' => 4294000003]),
		];

	}

	// Insertion directe, comme plus haut : SessionLib n'ouvre une session que sous session_start()
	private function insertSession(\user\User $eUser, \user\User $eUserOld): string {

		$sid = SessionLib::createSid();

		$eSession = new Session([
			'sid' => $sid,
			'content' => '',
			'user' => $eUser,
			'userOld' => $eUserOld,
		]);

		Session::model()->insert($eSession);

		return $sid;

	}

}
?>
