<?php
namespace quotation;

/**
 * Là où l'identité légale ne se règle pas sur place (`\structure\StructureSetting::$legalOpen`, le bac à sable, décidé
 * le 2026-11-21), l'étape identité de la mercuriale ne demande ni n'écrit le code postal ni le SIRET : chaque
 * structure y porte l'identité fictive que le canal de la production lui donne, qui ne se remplace pas par une vraie.
 *
 * `SuggestionLib::getIdentity()` rend la liste des propriétés que l'étape demande, et `updateIdentity()` n'écrit
 * qu'elle. Le réglage est posé par main/Lime.s.php au démarrage du bac à sable : le test le ferme lui-même.
 *
 * Non joué ici : la route doUpdateIdentity et les deux écrans qui montrent le formulaire (suggestion, result), qui
 * lisent la même liste.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=quotation file=IdentityClosed
 */
class IdentityClosedTest extends \dev\TransactionTest {

	const IDENTITY = [
		'legalPostcode' => '63450',
		'siret' => '00000003400017',
	];

	private bool $legalOpenInitial;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Structure::model();
	}

	public function setUp(): void {

		$this->legalOpenInitial = \structure\StructureSetting::$legalOpen;

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\StructureSetting::$legalOpen = $this->legalOpenInitial;

	}

	public function testClosedAsksNothing(): void {

		$eStructure = $this->getStructureWithoutIdentity();

		if($eStructure->empty()) {
			return;
		}

		$this->assertEquals(['legalPostcode', 'siret'], SuggestionLib::getIdentity($eStructure), 'témoin : ouvert, l\'étape demande le code postal et le SIRET');

		\structure\StructureSetting::$legalOpen = FALSE;

		$this->assertEquals([], SuggestionLib::getIdentity($eStructure), 'fermé, l\'étape ne demande rien');

	}

	public function testClosedWritesNothing(): void {

		$eStructure = $this->getStructureWithoutIdentity();

		if($eStructure->empty()) {
			return;
		}

		\structure\StructureSetting::$legalOpen = FALSE;

		SuggestionLib::updateIdentity(clone $eStructure, self::IDENTITY);

		$this->assertEquals(['legalPostcode' => NULL, 'siret' => NULL], $this->readIdentity($eStructure), 'fermé, l\'envoi laisse le code postal et le SIRET tels quels');

		\structure\StructureSetting::$legalOpen = TRUE;

		SuggestionLib::updateIdentity(clone $eStructure, self::IDENTITY);

		$this->assertEquals(self::IDENTITY, $this->readIdentity($eStructure), 'témoin : ouvert, l\'envoi les écrit');

	}

	/**
	 * F1 du décor, française et sans prix saisi, sans code postal ni SIRET. Sans Lib ni `build()`, qui refuseraient le
	 * vide sur une structure en France : le test pose l'état qu'il éprouve, que la transaction du cas annule.
	 */
	private function getStructureWithoutIdentity(): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure F1') === FALSE) {
			return new \structure\Structure();
		}

		if($this->assertDecorPresent(SuggestionLib::hasDeclared($eStructure) === FALSE, 'F1 n\'a jamais saisi de prix, à qui le SIRET se demande') === FALSE) {
			return new \structure\Structure();
		}

		\structure\Structure::model()->update($eStructure, [
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => NULL,
			'siret' => NULL,
		]);

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	private function readIdentity(\structure\Structure $eStructure): array {

		return \structure\Structure::model()
			->select(array_keys(self::IDENTITY))
			->whereId($eStructure)
			->get()
			->extracts(array_keys(self::IDENTITY));

	}

}
?>
