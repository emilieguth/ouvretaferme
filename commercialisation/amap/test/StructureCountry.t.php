<?php
namespace amap;

/**
 * Le pays d'une AMAP, choisi à sa création et jamais redemandé.
 *
 * `/demarrer/amap` fait choisir le pays dans le même formulaire que le nom : la confirmation que le
 * Profil demande ensuite aux structures dont le pays n'a jamais été confirmé n'a plus rien à
 * apprendre d'une AMAP. `StructureLib::create()` pose donc le pays vérifié à la création d'une AMAP.
 *
 * Ce qui s'y prouve : une AMAP créée par le chemin de `/demarrer/amap` porte un pays vérifié, ce
 * que le Profil lit (`Structure::isVerifiedCountry()`) pour rendre le paramétrage au lieu de la
 * confirmation, et une structure productrice créée par le même chemin n'en porte pas, la règle
 * s'arrêtant à l'AMAP. La vue n'est pas rendue ici : elle déclare `DynamicTemplate`, et son nom
 * `update` est déjà pris dans le registre des vues quand le package tourne en entier.
 *
 * Décor : une AMAP propre au fichier, semée une fois hors transaction par `seedStructure()` puis
 * retrouvée par son nom. Le contrôle porte sur ce que `StructureLib::create()` a écrit à son semis :
 * une AMAP semée avant la règle garde un pays non vérifié, et le contrôle le dit.
 *
 * Lancement : dev/test package=amap file=StructureCountry
 */
class StructureCountryTest extends AmapFixtureTest {

	const NAME_AMAP_COUNTRY = 'zzTest AMAP au pays choisi';

	private int $amapCountry;

	private ?string $seedCountryFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapCountry = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_COUNTRY, $this->getUser(self::USER))['id'];
		} catch(\Throwable $e) {
			$this->seedCountryFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	public function testAmapCountryIsVerifiedAtCreation(): void {

		if($this->assertCountrySeed() === FALSE) {
			return;
		}

		$this->assertTrue($this->getStructure($this->amapCountry)['verifiedCountry'], 'le pays choisi à la création de l\'AMAP n\'est pas vérifié');
		$this->assertTrue($this->getStructure($this->amapCountry)->isVerifiedCountry(), 'le Profil de l\'AMAP redemanderait le pays');

		$this->assertFalse($this->getStructure($this->producer)['verifiedCountry'], 'une structure productrice reçoit aussi un pays vérifié à sa création');

	}

	private function assertCountrySeed(): bool {

		if($this->assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->seedCountryFailure !== NULL) {
			$this->assertFail('semis de l\'AMAP refusé : '.$this->seedCountryFailure);
			return FALSE;
		}

		return TRUE;

	}

}
?>
