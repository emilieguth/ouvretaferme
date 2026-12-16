<?php
namespace pass;

/**
 * Le package n'est ouvert qu'aux structures de `PassSetting::STRUCTURES` (`PassSetting::isActive()`). Hors de la
 * liste, la console, une action et l'interrupteur de la fonctionnalité sont refusés. Le décor F1 n'y est pas.
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=Active
 */
class ActiveTest extends PassFixtureTest {

	public function testActive(): void {

		$this->assertFalse(PassSetting::isActive($this->eStructure), 'F1 est hors de la liste');
		$this->assertFalse(PassSetting::isActive(new \structure\Structure()), 'une structure vide n\'est jamais ouverte');

		// La copie publique vide la liste (`#[\ClosedSource]`) : personne n'y est ouvert, et il n'y a pas de structure ouverte à éprouver
		if(PassSetting::STRUCTURES === []) {
			$this->assertFalse(PassSetting::isActive(new \structure\Structure(['id' => $this->eStructure['id'] + 1])), 'liste vide, une autre structure n\'est pas ouverte non plus');
			return;
		}

		$this->assertTrue(PassSetting::isActive(new \structure\Structure(['id' => PassSetting::STRUCTURES[0]])), 'la structure de la liste est ouverte');

	}

	public function testConsoleRefused(): void {

		$action = $this->runPage('pass/index', '/ferme/{id}/abonnements', 'GET', ['id' => (string)$this->eStructure['id']]);

		$this->assertTrue($action instanceof \NotExistsAction, 'la console d\'une structure fermée n\'existe pas');

	}

	public function testActionRefused(): void {

		$offers = Offer::model()->whereStructure($this->eStructure)->count();

		$action = $this->runPage('pass/offer', 'doCreate', 'POST', [
			'structure' => (string)$this->eStructure['id'],
			'name' => 'Panier refusé',
			'type' => Offer::DATES,
			'deliveries' => '6',
			'frequency' => Offer::W1,
			'weekday' => '2',
			'price' => '30',
		]);

		$this->assertTrue($action instanceof \NotExistsAction, 'l\'action d\'une structure fermée n\'existe pas');
		$this->assertEquals($offers, Offer::model()->whereStructure($this->eStructure)->count(), 'aucune offre n\'est écrite');

	}

	public function testSwitchRefused(): void {

		$this->assertTrue($this->refusesContracts($this->eStructure, TRUE), 'allumer est refusé hors de la liste');
		$this->assertFalse($this->refusesContracts($this->eStructure, FALSE), 'éteindre n\'est jamais refusé par la liste');

		// La copie publique vide la liste : allumer n'y est permis nulle part, ce que F1 vient d'éprouver
		if(PassSetting::STRUCTURES === []) {
			$this->assertFalse(PassSetting::isActive(new \structure\Structure(['id' => $this->eStructure['id'] + 1])), 'liste vide, allumer ne s\'ouvre à aucune autre structure');
			return;
		}

		$eStructureActive = \structure\StructureLib::getById(PassSetting::STRUCTURES[0]);

		$this->assertFalse($this->refusesContracts($eStructureActive, TRUE), 'allumer est permis dans la liste');

	}

	// L'interrupteur tel que `feature:doUpdateContracts` le construit : refuse-t-il pour la liste ?
	private function refusesContracts(\structure\Structure $eStructure, bool $value): bool {

		$eFeature = new \structure\Feature([
			'structure' => $eStructure,
		]);

		$fw = new \FailWatch();

		$eFeature->build(['hasContracts'], ['hasContracts' => $value ? '1' : '0']);

		return $fw->has('Feature::hasContracts.open');

	}

}
?>
