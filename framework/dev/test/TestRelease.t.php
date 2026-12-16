<?php
namespace dev;

/**
 * Le lanceur rend chaque méthode responsable de l'état où elle laisse le processus : une méthode qui le laisse en
 * ajax ou avec une session PHP ouverte échoue sous son nom, et le processus est remis en ligne de commande sans
 * session. Sans cela, session_start() et les gardes réservées aux tests levaient dans les classes suivantes, loin de
 * la méthode fautive.
 *
 * Lancement : dev/test package=dev file=TestRelease
 */
class TestReleaseTest extends \Test {

	public function testADirtyMethodFailsAndTheProcessIsReleased(): void {

		$probe = new TestReleaseProbe();

		new \ReflectionProperty(\Route::class, 'requestedWith')->setValue(NULL, 'ajax');
		session_start();

		$this->release($probe);

		$this->assertEquals(1, $probe->getKo(), 'la méthode sonde échoue');
		$this->assertEquals('cli', \Route::getRequestedWith(), 'le processus revient en ligne de commande');
		$this->assertEquals(PHP_SESSION_NONE, session_status(), 'la session est refermée');

	}

	public function testACleanMethodPasses(): void {

		$probe = new TestReleaseProbe();

		$this->release($probe);

		$this->assertEquals(0, $probe->getKo());

	}

	private function release(TestReleaseProbe $probe): void {
		new \ReflectionMethod(TestLib::class, 'releaseRequest')->invoke(NULL, $probe, 'testProbe');
	}

}

/** La classe dont le lanceur juge la méthode, hors de la passe. */
class TestReleaseProbe extends \Test {

	public function testProbe(): void {
	}

}
?>
