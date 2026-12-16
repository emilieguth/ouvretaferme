<?php
namespace structure;

/**
 * `DemoLeakLib` reconnaît-elle une donnée réelle à sa forme, sans prendre pour telle ce que la
 * démonstration écrit elle-même ?
 *
 * Les deux sens comptent autant : un motif qui manque laisse partir le dump, un motif trop large le
 * retient chaque nuit et finit ignoré. Les valeurs sont fabriquées, aucune n'est celle de quelqu'un.
 * La lecture de la base (`getLeaks()`) ne s'éprouve pas ici : elle se joue sur une démonstration
 * reconstruite, par `structure/cron/demo` en dev.
 *
 * Lancement : dev/test package=structure file=DemoLeak
 */
class DemoLeakTest extends \Test {

	public function testRealShapeIsFound(): void {

		$values = [
			'email' => 'Écrire à quelquun@domaine-reel.example pour commander',
			'phone' => 'Appeler le 06 00 00 00 00 avant de venir',
			'iban' => 'Virement sur FR00 0000 0000 0000 0000 0000 000',
			'siret' => 'SIRET 00000001000009',
			'stripe' => 'sk_live_'.str_repeat('a', 24),
		];

		foreach($values as $name => $value) {
			$this->assertEquals([$name], DemoLeakLib::getMatches($value), "le motif ".$name." reconnaît sa forme");
		}

		$this->assertEquals(['phone'], DemoLeakLib::getMatches('+33 6 00 00 00 00'), "un téléphone en +33 est reconnu");
		$this->assertEquals(['phone'], DemoLeakLib::getMatches('0600000000'), "un téléphone sans espace est reconnu");
		$this->assertEquals(['iban'], DemoLeakLib::getMatches('FR0000000000000000000000000'), "un IBAN sans espace est reconnu");
		$this->assertEquals(['email'], DemoLeakLib::getMatches('quelquun@ouvretaferme.org.domaine-reel.example'), "un domaine qui commence comme celui de la démonstration est reconnu");
		$this->assertEquals(['stripe'], DemoLeakLib::getMatches('whsec_'.str_repeat('a', 24)), "un secret de webhook est reconnu");

	}

	public function testDemoValueIsNotFound(): void {

		$values = [
			'demo@ouvretaferme.org' => "l'adresse de la structure de démonstration",
			'12@'.\Lime::getDomain() => "l'adresse d'un utilisateur anonymisé",
			'quelquun@example.org' => "une adresse du décor",
			'00000000100010' => "le SIRET de la structure de démonstration",
			'12345678901234' => "quatorze chiffres dont la clé de Luhn est fausse",
			'315143296_4945' => "l'adresse électronique de la structure de démonstration",
			'{"kg": 0.00000001000009}' => "un décimal",
			'a0600000000b00000001000009f' => "une empreinte",
			'Numéro compte 12' => "un compte bancaire anonymisé",
			'FA-20261114-1-' => "un préfixe de facture",
			'pk_test_court' => "un mot qui commence comme une clé",
		];

		foreach($values as $value => $what) {
			$this->assertEquals([], DemoLeakLib::getMatches((string)$value), $what." n'est pas une donnée réelle");
		}

	}

	/** La copie publique du dépôt n'a pas le package aid (`StructureSetting::hasAidPackage()`) : l'entrée n'y lit aucune table. */
	public function testPublicPackageStillExists(): void {

		$packages = array_keys(\Package::getList());

		foreach(DemoLeakLib::PACKAGES_PUBLIC as $package => $reason) {

			if($package === 'aid' and StructureSetting::hasAidPackage() === FALSE) {
				continue;
			}

			$this->assertTrue(in_array($package, $packages), "PACKAGES_PUBLIC : le package ".$package." n'existe plus");

		}

	}

}
?>
