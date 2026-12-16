<?php
namespace amap;

/**
 * Le jour de distribution, choisi dans le formulaire de création de l'AMAP : `StructureLib::buildCreate()`
 * le fait construire par `ConfigurationLib::buildForStructure()` sur la configuration de l'AMAP, que
 * `createStructure` écrit ensuite.
 *
 * Ce qui s'y prouve :
 * 1. sans jour, ou avec un jour inconnu, la création s'arrête au formulaire, sur le champ du jour ;
 * 2. le refus du jour et ceux de la structure arrivent ensemble, dans le même `FailWatch` ;
 * 3. un jour posté se construit sur la configuration de l'AMAP, et rien ne se construit pour une autre
 *    structure.
 *
 * Aucune création ne va jusqu'au bout : le `CREATE DATABASE` de `StructureLib::create()` validerait
 * la transaction de la méthode (même raison que `FlagTest::testCreateOn()`). L'écriture du jour se
 * voit dans Chrome, en créant une AMAP.
 *
 * Lancement : dev/test package=amap file=AmapCreateDay
 */
class AmapCreateDayTest extends AmapFixtureTest {

	public function testCreateWithoutDayIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$input = [
			'type' => \structure\Structure::AMAP,
			'name' => 'zzTest AMAP sans jour',
			'legalEmail' => 'amap-sans-jour@example.org',
			'legalCountry' => \user\UserSetting::COUNTRY_FRANCE[0]
		];

		$this->assertEquals(
			[\FailAction::class, 'Configuration::day.required'],
			$this->executePage('structure/structure:doCreate', $input),
			'une AMAP se crée sans jour de distribution'
		);

		$this->assertEquals(
			[\FailAction::class, 'Configuration::day.check'],
			$this->executePage('structure/structure:doCreate', $input + ['day' => 'someday']),
			'une AMAP se crée avec un jour inconnu'
		);

		$fail = $this->executePage('structure/structure:doCreate', ['type' => \structure\Structure::AMAP]);

		$this->assertEquals(\FailAction::class, $fail[0], 'une AMAP sans nom ni jour se crée');
		$this->assertTrue(str_contains($fail[1], 'Configuration::day.required') and str_contains($fail[1], 'Structure::'), 'le refus du jour n\'arrive pas avec ceux de la structure : '.$fail[1]);

	}

	public function testDayIsBuiltForAmapOnly(): void {

		$eStructureAmap = new \structure\Structure(['type' => \structure\Structure::AMAP]);

		\structure\StructureLib::buildCreate($eStructureAmap, ['day' => Configuration::TUESDAY]);

		$this->assertEquals(Configuration::TUESDAY, $eStructureAmap['eConfigurationAmap']['day'], 'le jour posté n\'est pas sur la configuration de l\'AMAP');

		$eStructureProducer = new \structure\Structure(['type' => \structure\Structure::PRODUCER]);

		\structure\StructureLib::buildCreate($eStructureProducer, ['day' => Configuration::TUESDAY]);

		$this->assertFalse($eStructureProducer->offsetExists('eConfigurationAmap'), 'un jour de distribution se construit pour un producteur');

	}

}
?>
