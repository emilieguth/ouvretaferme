<?php
namespace design;

/**
 * Qui lit le design system sous /design : l'équipe, la communauté le lisant dans Construire.
 *
 * La garde reçoit l'environnement : en dev tout est ouvert, et un test, qui tourne en dev, ne prouverait rien
 * en lisant `LIME_ENV`. Les comptes sont montés en mémoire, rien ne s'écrit.
 *
 * Lancement : dev/test package=design file=DesignAccess
 */
class DesignAccessTest extends \Test {

	const MEMBER = 1;
	const TEAM = 2;

	public function testProduction(): void {

		$eUserEmpty = new \user\User();
		$eUser = new \user\User(['id' => self::MEMBER]);
		$eUserTeam = new \user\User(['id' => self::TEAM]);

		$this->assertFalse(DesignLib::canRead(ENV_PROD, $eUserEmpty, FALSE, [self::TEAM]), 'en production, un visiteur sans compte ne lit pas la page');
		$this->assertFalse(DesignLib::canRead(ENV_PROD, $eUser, FALSE, [self::TEAM]), 'un compte hors de l\'équipe ne la lit pas');
		$this->assertTrue(DesignLib::canRead(ENV_PROD, $eUserTeam, FALSE, [self::TEAM]), 'un compte de la liste la lit');
		$this->assertTrue(DesignLib::canRead(ENV_PROD, $eUser, TRUE, [self::TEAM]), 'un super-administrateur la lit');
		$this->assertFalse(DesignLib::canRead(ENV_PROD, $eUserTeam, FALSE, []), 'la liste vide de la copie publique n\'ouvre rien');
		$this->assertFalse(DesignLib::canRead(ENV_PROD, $eUserEmpty, FALSE, [NULL]), 'un visiteur sans compte n\'est jamais de la liste');
		$this->assertFalse(DesignLib::canRead(ENV_PROD, $eUserEmpty, TRUE, []), 'un visiteur sans compte reste dehors, même déclaré super');

	}

	public function testSandbox(): void {

		$eUserTeam = new \user\User(['id' => self::TEAM]);

		$this->assertFalse(DesignLib::canRead(ENV_SANDBOX, $eUserTeam, FALSE, [self::TEAM]), 'au bac à sable, un compte de la liste ne désigne pas la même personne et reste dehors');
		$this->assertTrue(DesignLib::canRead(ENV_SANDBOX, $eUserTeam, TRUE, []), 'au bac à sable, un super-administrateur la lit');

	}

	public function testDev(): void {

		$this->assertTrue(DesignLib::canRead(ENV_DEV, new \user\User(), FALSE, []), 'en dev, elle est ouverte sans compte');

	}

}
?>
