<?php
namespace session;

/**
 * Une écriture de session faite en ligne de commande crée `$_SESSION` pour le reste du processus : la classe de test
 * suivante, qui joue une requête HTTP sans session, en hériterait. La passe de tests appelle `SessionLib::reset()`
 * avant chaque classe (`dev/test`, `dev/apiTest`).
 *
 * Lancement : dev/test package=session file=SessionReset
 */
class SessionResetTest extends \Test {

	public function testAWrittenSessionIsGone(): void {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();

		SessionLib::set('sessionResetTest', 1);

		try {

			$requestedWith->setValue(NULL, 'http');
			$this->assertEquals(TRUE, SessionLib::isInitialized(), 'témoin : l\'écriture a laissé une session au processus');

			$requestedWith->setValue(NULL, $requestedWithInitial);
			SessionLib::reset();

			$requestedWith->setValue(NULL, 'http');
			$this->assertEquals(FALSE, SessionLib::isInitialized(), 'le processus n\'a plus de session');

		} finally {
			$requestedWith->setValue(NULL, $requestedWithInitial);
		}

	}

	public function testOnlyATestResets(): void {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();

		$message = NULL;

		try {

			$requestedWith->setValue(NULL, 'http');
			SessionLib::reset();

		} catch(\Exception $e) {
			$message = $e->getMessage();
		} finally {
			$requestedWith->setValue(NULL, $requestedWithInitial);
		}

		$this->assertEquals('Session can only be reset by a test', $message, 'une requête HTTP ne retire pas la session');

	}

	public function testTheTestRunResetsBeforeEachClass(): void {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();

		SessionLib::set('sessionResetTest', 1);

		// Les remises à zéro de la passe qui tourne, celles que `dev/test` a enregistrées
		\dev\TestLib::reset(\dev\TestLib::FILE);

		try {

			$requestedWith->setValue(NULL, 'http');
			$this->assertEquals(FALSE, SessionLib::isInitialized(), 'la passe retire la session avant chaque classe');

		} finally {
			$requestedWith->setValue(NULL, $requestedWithInitial);
		}

		// `dev/apiTest` enregistre les siennes à part, et ne se joue pas depuis `dev/test`
		$this->assertEquals(
			1,
			substr_count(file_get_contents(LIME_DIRECTORY.'/framework/dev/page/apiTest.p.php'), '\session\SessionLib::reset()'),
			'dev/apiTest enregistre la même remise à zéro'
		);

	}

}
