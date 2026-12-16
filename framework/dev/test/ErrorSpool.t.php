<?php
namespace dev;

/**
 * Une erreur que la base ne peut pas recevoir se garde dans un fichier, et rejoint le journal au
 * passage du cron, à la date où elle a eu lieu.
 *
 * Le 2026-11-03, MySQL ne démarrant pas après un changement de disque en production, chaque page
 * affichait des erreurs fatales et aucune n'était enregistrée. La table de `Error` est renommée le
 * temps d'un passage, le MySQL de dev étant partagé entre toutes les sessions.
 *
 * Lancement : dev/test package=dev file=ErrorSpool
 */
class ErrorSpoolTest extends \Test {

	/**
	 * Un fichier illisible ne bloque pas le cron, et une erreur expirée ne rentre pas au journal :
	 * clean() effacerait tout ce qui la précède par id.
	 */
	public function testAFileThatCannotBeReplayedIsDropped(): void {

		$this->resetCount();

		$this->setClock('2026-11-03 22:07:00');

		$messageExpired = 'ErrorSpoolTest '.bin2hex(random_bytes(8));
		$this->handleOnMissingTable(new \Exception($messageExpired));
		$fileExpired = $this->getFiles($messageExpired)[0];

		$this->setClock('2026-12-20 08:00:00');

		$message = 'ErrorSpoolTest '.bin2hex(random_bytes(8));
		$this->handleOnMissingTable(new \Exception($message));

		$fileBroken = DevSetting::ERROR_SPOOL_DIRECTORY.'/000000000000-broken';
		file_put_contents($fileBroken, substr(serialize(['tronqué']), 0, 5));

		$this->replayOnly([$fileBroken, $fileExpired, ...$this->getFiles($message)]);

		$this->assertFalse(file_exists($fileBroken), 'le fichier illisible est abandonné');
		$this->assertFalse(file_exists($fileExpired), 'le fichier expiré aussi');
		$this->assertEquals(0, Error::model()->whereMessage($messageExpired)->count(), 'sans rentrer au journal');

		$eError = Error::model()
			->select(['id'])
			->whereMessage($message)
			->get();

		$this->assertTrue($eError->notEmpty(), 'et le fichier suivant passe');

		$this->deleteError($eError);

	}

	public function testAnErrorTheDatabaseRefusesIsKeptThenReplayed(): void {

		$this->resetCount();

		$this->setClock('2026-11-03 22:07:00');

		$message = 'ErrorSpoolTest '.bin2hex(random_bytes(8));

		$e = new \Exception($message);

		$this->handleOnMissingTable($e);
		$this->handleOnMissingTable($e);

		$files = $this->getFiles($message);

		$this->assertEquals(1, count($files), 'deux fois la même erreur dans la minute ne font qu\'un fichier');
		$this->assertEquals(0, Error::model()->whereMessage($message)->count(), 'rien n\'est entré en base pendant la panne');

		$this->replayOnly($files);

		$cError = Error::model()
			->select(['id', 'createdAt'])
			->whereMessage($message)
			->getCollection();

		$this->assertEquals(1, $cError->count(), 'l\'erreur rejoint le journal');
		$this->assertEquals('2026-11-03 22:07:00', $cError->first()['createdAt'], 'à la date où elle a eu lieu');
		$this->assertTrue(ErrorTrace::model()->whereError($cError->first())->count() > 0, 'avec sa trace');
		$this->assertFalse(file_exists($files[0]), 'et son fichier disparait');

		$this->deleteError($cError->first());

	}

	/**
	 * Le cas de la production : la base ne répond plus, et chercher l'utilisateur connecté par son
	 * cookie de reconnexion automatique lève dans le gestionnaire d'erreurs lui-même.
	 */
	public function testTheHandlerSurvivesADatabaseThatDoesNotAnswer(): void {

		$this->resetCount();

		$message = 'ErrorSpoolTest '.bin2hex(random_bytes(8));

		$servers = new \ReflectionProperty(\Database::class, 'servers');
		$serversBefore = $servers->getValue();

		$online = new \ReflectionProperty(\user\ConnectionLib::class, 'eUserOnline');
		$onlineBefore = $online->getValue();

		$cookie = \session\SessionLib::getCookieName('autologin');
		$cookieBefore = $_COOKIE[$cookie] ?? NULL;

		$connections = new \ReflectionProperty(\ModuleModel::class, 'db');
		$connectionsBefore = $connections->getValue();

		// Le domaine .invalid ne se résout jamais, et un modèle réutilise toute connexion déjà ouverte
		$servers->setValue(NULL, array_map(fn(array $server) => ['host' => 'base-absente.invalid'] + $server, $serversBefore));
		$connections->setValue(NULL, []);
		$online->setValue(NULL, NULL);
		$_COOKIE[$cookie] = 'cle.1';

		try {
			ErrorPhpLib::handleException(new \Exception($message));
		}
		finally {

			$servers->setValue(NULL, $serversBefore);
			$connections->setValue(NULL, $connectionsBefore);
			$online->setValue(NULL, $onlineBefore);

			if($cookieBefore === NULL) {
				unset($_COOKIE[$cookie]);
			} else {
				$_COOKIE[$cookie] = $cookieBefore;
			}

		}

		$files = $this->getFiles($message);

		$this->assertEquals(1, count($files), 'l\'erreur est gardée, le gestionnaire n\'ayant pas levé');

		$this->replayOnly($files);

		$eError = Error::model()
			->select(['id'])
			->whereMessage($message)
			->get();

		$this->assertTrue($eError->notEmpty(), 'et elle rejoint le journal au retour de la base');

		$this->deleteError($eError);

	}

	/**
	 * Une adresse de provenance plus longue que sa colonne fait refuser l'erreur par la base, puis par le cron qui la
	 * rejoue avec la même adresse : elle n'entrait jamais au journal.
	 */
	public function testALongRefererDoesNotLoseTheError(): void {

		$this->resetCount();

		$referer = 'https://www.ouvretaferme.org/é?ids='.str_repeat('12,', 200);

		$refererBefore = $_SERVER['HTTP_REFERER'] ?? NULL;
		$_SERVER['HTTP_REFERER'] = $referer;

		$messageError = 'ErrorSpoolTest '.bin2hex(random_bytes(8));
		$messageException = 'ErrorSpoolTest '.bin2hex(random_bytes(8));

		try {
			ErrorPhpLib::handleError(Error::PHP, E_WARNING, $messageError, __FILE__, __LINE__);
			ErrorPhpLib::handleException(new \Exception($messageException));
		}
		finally {

			if($refererBefore === NULL) {
				unset($_SERVER['HTTP_REFERER']);
			} else {
				$_SERVER['HTTP_REFERER'] = $refererBefore;
			}

		}

		foreach(['une erreur PHP' => $messageError, 'une exception' => $messageException] as $label => $message) {

			$files = $this->getFiles($message);

			$this->assertEquals(0, count($files), $label.' entre au journal sans passer par un fichier');

			array_map(unlink(...), $files);

			$eError = Error::model()
				->select(['id', 'referer'])
				->whereMessage($message)
				->get();

			$this->assertTrue($eError->notEmpty(), $label.' est au journal');

			if($eError->notEmpty()) {
				$this->assertEquals(mb_substr($referer, 0, 255), $eError['referer'], $label.' garde le début de l\'adresse');
				$this->deleteError($eError);
			}

		}

	}

	/**
	 * Le journal n'a pas de Lib d'écriture par erreur, et la ligne d'un test n'a rien à y faire.
	 */
	private function deleteError(Error $eError): void {

		ErrorTrace::model()->whereError($eError)->delete();
		ErrorParameter::model()->whereError($eError)->delete();
		Error::model()->delete($eError);

	}

	/**
	 * Le plafond d'erreurs par page compte tout le processus, qu'une passe partage entre ses classes.
	 */
	private function resetCount(): void {
		new \ReflectionProperty(ErrorPhpLib::class, 'count')->setValue(NULL, 0);
	}

	private function handleOnMissingTable(\Throwable $e): void {

		$table = new \ReflectionProperty(Error::model(), 'table');
		$tableBefore = $table->getValue(Error::model());
		$table->setValue(Error::model(), $tableBefore.'Absent');

		try {
			ErrorPhpLib::handleException($e);
		}
		finally {
			$table->setValue(Error::model(), $tableBefore);
		}

	}

	private function getFiles(string $message): array {

		return array_values(array_filter(
			glob(DevSetting::ERROR_SPOOL_DIRECTORY.'/*'),
			fn(string $file) => str_contains(file_get_contents($file), $message)
		));

	}

	/**
	 * Le dossier appartient à tout le poste : les fichiers d'une autre passe restent à leur place.
	 */
	private function replayOnly(array $files): void {

		$others = array_diff(glob(DevSetting::ERROR_SPOOL_DIRECTORY.'/*'), $files);
		$aside = sys_get_temp_dir().'/error-spool-'.bin2hex(random_bytes(6));

		mkdir($aside, 0700);
		array_map(fn(string $file) => rename($file, $aside.'/'.basename($file)), $others);

		try {
			ErrorPhpLib::replaySpool();
		}
		finally {
			array_map(fn(string $file) => rename($file, DevSetting::ERROR_SPOOL_DIRECTORY.'/'.basename($file)), glob($aside.'/*'));
			rmdir($aside);
		}

	}

}
?>
