<?php
namespace quotation;

/**
 * Sur une installation où aucune structure ne se crée sur place (`\structure\StructureSetting::$createOpen`, décidé
 * le 2026-11-17), l'inscription par la mercuriale ne crée pas la structure décrite au tunnel :
 * `ContributeLib::createForSignUp()` l'écrit par `StructureLib::create()`, sans passer par `Structure::acceptCreate()`.
 *
 * Le réglage est posé au démarrage de l'installation : le test le ferme lui-même. Le témoin ouvert s'arrête au
 * refus du nom, qui prouve que la porte est passée sans qu'une structure et sa base soient créées ; la création
 * menée au bout est jouée par `structure/ProducerTypeChoice`.
 *
 * Non joué ici : la connexion qui suit une inscription (`UserObserverLib::logIn()`), et le démarrage sous
 * l'environnement du bac à sable.
 *
 * Lancement : dev/test package=quotation file=CreateClosed
 */
class CreateClosedTest extends \Test {

	private bool $createOpenInitial;

	public function setUp(): void {

		$this->createOpenInitial = \structure\StructureSetting::$createOpen;

		ContributeLib::clear();

	}

	public function tearDown(): void {

		ContributeLib::clear();

		\structure\StructureSetting::$createOpen = $this->createOpenInitial;

	}

	public function testClosedSignUpCreatesNothing(): void {

		// Un compte qui n'est pas lu en base : `createForSignUp()` n'en prend que le courriel avant de construire.
		$eUser = new \user\User(['id' => 0, 'email' => 'mercuriale.ferme@example.org']);

		// Un nom vide, que `build()` refuse : la structure n'est jamais écrite, porte ouverte ou non.
		ContributeLib::update([
			'structure' => [
				'name' => '',
				'legalCountry' => \user\UserSetting::FR,
				'organic' => \structure\Structure::NO,
			],
			'prices' => ['0_zztest' => 1.5],
		]);

		$count = \structure\Structure::model()->count();

		$fw = new \FailWatch();

		$eStructure = ContributeLib::createForSignUp($eUser);

		$this->assertEquals([TRUE, TRUE], [$eStructure->empty(), $fw->ko()], 'témoin : ouvert, la porte est passée et la structure est construite, son nom refusé');

		\structure\StructureSetting::$createOpen = FALSE;

		$fw = new \FailWatch();

		$eStructure = ContributeLib::createForSignUp($eUser);

		$this->assertEquals([TRUE, FALSE], [$eStructure->empty(), $fw->ko()], 'fermé, rien n\'est construit');
		$this->assertEquals('', ContributeLib::get()['structure']['name'] ?? NULL, 'la contribution reste en session');
		$this->assertEquals($count, \structure\Structure::model()->count(), 'aucune structure n\'est écrite');

	}

}
?>
