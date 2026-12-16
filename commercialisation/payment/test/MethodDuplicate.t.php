<?php
namespace payment;

/**
 * La recopie du référentiel des moyens de paiement se rejoue sur une structure qui a déjà les siens : une copie retirée
 * revient, une copie présente n'est pas doublée, même renommée par la structure. C'est ce qui permet au bac à sable de
 * garnir les structures de test créées sans référentiel
 * (`commercialisation/payment/migration/2026-11-23-bac-a-sable-moyens-de-paiement.php`).
 *
 * La structure F1 du décor porte le référentiel recopié. Toutes les écritures vivent dans une transaction annulée par
 * tearDown().
 *
 * Lancement : dev/test package=payment file=MethodDuplicate
 */
class MethodDuplicateTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Method::model();
	}

	public function testRemovedCopyComesBackAndPresentOnesAreNotDoubled(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($this->hasEveryReference($eStructure), 'F1 porte une copie de chaque moyen du référentiel') === FALSE) {
			return;
		}

		$before = $this->countByFqn($eStructure);

		// Sans Lib : la copie du référentiel ne se retire par aucun chemin du produit, et c'est l'état éprouvé
		Method::model()
			->whereStructure($eStructure)
			->whereFqn(MethodLib::CASH)
			->delete();

		MethodLib::duplicateForStructure($eStructure);

		$this->assertEquals($before, $this->countByFqn($eStructure), 'les espèces reviennent, et chaque autre moyen reste seul');
		$this->assertTrue(MethodLib::getByFqn($eStructure, MethodLib::CASH)->notEmpty(), 'et la lecture des moyens de la structure les voit');

		MethodLib::duplicateForStructure($eStructure);

		$this->assertEquals($before, $this->countByFqn($eStructure), 'rejouée, la recopie n\'ajoute rien');

	}

	public function testRenamedCopyIsKept(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($this->hasEveryReference($eStructure), 'F1 porte une copie de chaque moyen du référentiel') === FALSE) {
			return;
		}

		$eMethod = Method::model()
			->select(Method::getSelection())
			->whereStructure($eStructure)
			->whereFqn(MethodLib::CHECK)
			->get();

		// Sans Lib ni `build()` : le nom d'un moyen du référentiel ne se saisit pas (`MethodLib::getPropertiesUpdate()`),
		// et une structure plus ancienne que la règle peut en porter un autre
		Method::model()->update($eMethod, ['name' => 'zzTest chèque renommé']);

		MethodLib::duplicateForStructure($eStructure);

		$cMethod = Method::model()
			->select(['name'])
			->whereStructure($eStructure)
			->whereFqn(MethodLib::CHECK)
			->getCollection();

		$this->assertEquals(1, $cMethod->count(), 'le chèque n\'est pas recopié une seconde fois');
		$this->assertEquals('zzTest chèque renommé', $cMethod->first()['name'], 'et garde le nom que la structure lui a donné');

	}

	private function hasEveryReference(\structure\Structure $eStructure): bool {

		if($eStructure->empty()) {
			return FALSE;
		}

		$references = Method::model()
			->whereStructure(NULL)
			->whereFqn('!=', NULL)
			->getColumn('fqn');

		return (
			in_array(MethodLib::CASH, $references, TRUE) and
			in_array(MethodLib::CHECK, $references, TRUE) and
			array_diff($references, array_keys($this->countByFqn($eStructure))) === []
		);

	}

	/**
	 * Le nombre de lignes de la structure par fqn du référentiel.
	 */
	private function countByFqn(\structure\Structure $eStructure): array {

		$cMethod = Method::model()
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

		foreach($cMethod as $eMethod) {
			$counts[$eMethod['fqn']] = $eMethod['number'];
		}

		return $counts;

	}

}
?>
