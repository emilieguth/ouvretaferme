<?php
namespace dev;

/**
 * La trace d'une erreur ne s'affiche à l'écran qu'en dev, ou dans un terminal.
 *
 * La trace porte les chemins du serveur, et tout environnement autre que la dev peut être ouvert au
 * public, la démonstration comprise.
 *
 * Lancement : dev/test package=dev file=ErrorDisplay
 */
class ErrorDisplayTest extends \Test {

	public function testOnlyTheDevShowsTheTraceOnAPage(): void {

		$this->assertTrue(ErrorPhpLib::isDebug(ENV_DEV, 'http'), 'la dev montre la trace');
		$this->assertFalse(ErrorPhpLib::isDebug(ENV_PROD, 'http'), 'la production ne la montre pas');
		$this->assertFalse(ErrorPhpLib::isDebug('demo', 'http'), 'la démonstration ne la montre pas');
		$this->assertFalse(ErrorPhpLib::isDebug('demo', 'ajax'), 'ni sur une requête ajax');

	}

	public function testATerminalAlwaysShowsTheTrace(): void {

		$this->assertTrue(ErrorPhpLib::isDebug(ENV_PROD, 'cli'), 'un script lancé en production la montre dans le terminal');
		$this->assertTrue(ErrorPhpLib::isDebug('demo', 'cli'), 'la nuit de la démonstration aussi');

	}

}
?>
