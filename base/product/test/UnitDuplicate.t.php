<?php
namespace product;

/**
 * La recopie du référentiel des unités se rejoue sur une structure qui a déjà les siennes : une copie retirée revient,
 * une copie présente n'est pas doublée, et une unité que la structure a créée sous le singulier d'une unité du
 * référentiel tient la place de la copie. C'est ce qui permet au bac à sable de garnir les structures de test créées
 * sans référentiel (`migration/2026-11-23-bac-a-sable-unites.php`).
 *
 * La structure F1 du décor porte le référentiel recopié. Toutes les écritures vivent dans une transaction annulée par
 * tearDown().
 *
 * Lancement : dev/test package=product file=UnitDuplicate
 */
class UnitDuplicateTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Unit::model();
	}

	public function testRemovedCopyComesBackAndPresentOnesAreNotDoubled(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($this->hasEveryReference($eStructure), 'F1 porte une copie de chaque unité du référentiel') === FALSE) {
			return;
		}

		$before = $this->countByFqn($eStructure);

		// Sans Lib : la copie du référentiel ne se retire par aucun chemin du produit, et c'est l'état éprouvé
		Unit::model()
			->whereStructure($eStructure)
			->whereFqn('kg')
			->delete();

		UnitLib::duplicateForStructure($eStructure);

		$this->assertEquals($before, $this->countByFqn($eStructure), 'le kg revient, et chaque autre unité reste seule');

		UnitLib::duplicateForStructure($eStructure);

		$this->assertEquals($before, $this->countByFqn($eStructure), 'rejouée, la recopie n\'ajoute rien');

	}

	public function testUnitOfTheStructureUnderTheSameSingularKeepsItsPlace(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($this->hasEveryReference($eStructure), 'F1 porte une copie de chaque unité du référentiel') === FALSE) {
			return;
		}

		$eUnitReference = Unit::model()
			->select(Unit::getSelection())
			->whereStructure(NULL)
			->whereFqn('bunch')
			->get();

		// Sans Lib : la copie du référentiel ne se retire par aucun chemin du produit
		Unit::model()
			->whereStructure($eStructure)
			->whereFqn('bunch')
			->delete();

		$eUnit = new Unit([
			'structure' => $eStructure,
			'fqn' => NULL,
		]);

		$fw = new \FailWatch();

		$eUnit->build(UnitLib::getPropertiesCreate(), [
			'singular' => $eUnitReference['singular'],
			'plural' => $eUnitReference['plural'],
			'short' => $eUnitReference['short'],
			'type' => Unit::INTEGER,
			'approximate' => FALSE,
		]);

		UnitLib::create($eUnit);

		if($this->assertTrue($fw->ok(), 'la structure crée sa propre unité au singulier de la botte') === FALSE) {
			return;
		}

		UnitLib::duplicateForStructure($eStructure);

		$cUnit = Unit::model()
			->select(['fqn'])
			->whereStructure($eStructure)
			->whereSingular($eUnitReference['singular'])
			->getCollection();

		$this->assertEquals(1, $cUnit->count(), 'la recopie saute la botte : une seule unité sous ce nom');
		$this->assertEquals(NULL, $cUnit->first()['fqn'], 'et c\'est celle de la structure');

	}

	private function hasEveryReference(\structure\Structure $eStructure): bool {

		if($eStructure->empty()) {
			return FALSE;
		}

		$references = Unit::model()
			->whereStructure(NULL)
			->getColumn('fqn');

		return (
			in_array('kg', $references, TRUE) and
			in_array('bunch', $references, TRUE) and
			array_diff($references, array_keys($this->countByFqn($eStructure))) === []
		);

	}

	/**
	 * Le nombre de lignes de la structure par fqn du référentiel.
	 */
	private function countByFqn(\structure\Structure $eStructure): array {

		$cUnit = Unit::model()
			->select([
				'fqn',
				'number' => new \Sql('COUNT(*)', 'int')
			])
			->whereStructure($eStructure)
			->whereFqn('!=', NULL)
			->group('fqn')
			->sort('fqn')
			->getCollection();

		$counts = [];

		foreach($cUnit as $eUnit) {
			$counts[$eUnit['fqn']] = $eUnit['number'];
		}

		return $counts;

	}

}
?>
