<?php
namespace main;

/**
 * Sur la démo, la bande du bac à sable, en pervenche, dit où l'on est et en fait sortir (décidé le 2026-11-28) :
 * posée par `MainSetting::$demoBand` sur une page vue connecté, elle mène à `MainSetting::DEMO_EXIT`. Les boutons
 * « Quitter la démo » des barres sont partis avec elle, ce que tient `DemoExitSentinel`.
 *
 * Le réglage est posé par l'installation (main/Lime.s.php), que la dev n'est pas : le test l'ouvre lui-même.
 *
 * Non joué ici : le démarrage sous l'environnement de la démo et le rendu de la bande, vus dans Chrome.
 *
 * Lancement : dev/test package=main file=DemoBand
 */
class DemoBandTest extends \Test {

	const USER = 'decor.sans.structure@example.org';

	private bool $demoBandInitial;

	public function setUp(): void {

		$this->demoBandInitial = MainSetting::$demoBand;

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		MainSetting::$demoBand = $this->demoBandInitial;

	}

	public function testBandOnlyOnDemo(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertFalse($this->demoBandInitial, 'hors de la démo, aucune page ne porte la bande');

		$lime = file_get_contents(LIME_DIRECTORY.'/main/Lime.s.php');
		$block = substr($lime, strpos($lime, 'if(OTF_DEMO) {'));
		$block = substr($block, 0, strpos($block, "\n}\n"));

		// Une ligne entière, qu'un commentaire posé devant ne laisse pas passer
		$this->assertEquals(1, preg_match('/^\t\\\\main\\\\MainSetting::\$demoBand = TRUE;$/m', $block), 'la démo porte la bande');

	}

	public function testBandOnlyWhenLogged(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		$hasBand = new \ReflectionMethod(\RootTemplate::class, 'hasDemoBand');
		$template = new \RootTemplate();

		MainSetting::$demoBand = TRUE;

		$template->setData((object)['eUserOnline' => new \user\User()]);
		$this->assertFalse($hasBand->invoke($template), 'une page servie sans session ne porte pas la bande');

		$template->setData((object)['eUserOnline' => $eUser]);
		$this->assertTrue($hasBand->invoke($template), 'une page vue connecté la porte');

		MainSetting::$demoBand = FALSE;
		$this->assertFalse($hasBand->invoke($template), 'hors de la démo, même connecté, aucune bande');

	}

	public function testBandLeadsOutOfDemo(): void {

		$eUser = $this->getUser();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::USER.' du décor') === FALSE) {
			return;
		}

		$getBand = new \ReflectionMethod(\RootTemplate::class, 'getDemoBand');
		$template = new \RootTemplate();
		$template->setData((object)['eUserOnline' => $eUser]);

		MainSetting::$demoBand = TRUE;

		// La seule sortie de la démo : son lien doit mener au site de production
		$this->assertEquals(1, substr_count($getBand->invoke($template), 'href="'.MainSetting::DEMO_EXIT.'"'), 'le bouton de la bande mène à la production');

		MainSetting::$demoBand = FALSE;
		$this->assertEquals('', $getBand->invoke($template), 'hors de la démo, rien n\'est rendu');

	}

	private function getUser(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::USER)
			->get();

	}

}
?>
