<?php
namespace work;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une structure neuve recopie les interventions et les catégories du package `reference`, et les
 * catégories de chaque copie sont celles de la structure, jamais celles du référentiel.
 *
 * Lancement : dev/test package=work file=ActionDuplicate
 */
class ActionDuplicateTest extends WorkFixtureTest {

	use \structure\StructureConnectionFixture;

	public function testCopies(): void {

		// Une structure sans aucune intervention : l'identifiant suit le plus grand de la base, et
		// la transaction emporte les copies.
		$eStructure = new \structure\Structure([
			'id' => \structure\Structure::model()->select(['id' => new \Sql('MAX(id)', 'int')])->get()['id'] + 1000,
		]);

		$cWorkAction = \reference\WorkActionLib::getAll();
		$cWorkCategory = \reference\WorkCategoryLib::getAll();

		$this->assertTrue($cWorkAction->notEmpty(), 'le référentiel porte des interventions');
		$this->assertTrue($cWorkCategory->notEmpty(), 'et des catégories');

		// La structure fictive n'a pas de base : posée ouverte sur celle du décor, elle y reçoit ses copies, comme la
		// création d'une structure ouvre la sienne avant de les y écrire (`StructureLib::createDatabase()`).
		[$cCategoryCopy, $cActionCopy] = $this->asConnected($eStructure, function() use($eStructure) {

			ActionLib::duplicateForStructure($eStructure);

			$cCategoryCopy = Category::model()
				->select(['id', 'fqn', 'name', 'position'])
				->whereStructure($eStructure)
				->getCollection(index: 'id');

			$cActionCopy = Action::model()
				->select(['name', 'fqn', 'categories'])
				->whereStructure($eStructure)
				->getCollection();

			return [$cCategoryCopy, $cActionCopy];

		});

		$this->assertEquals($cWorkCategory->count(), $cCategoryCopy->count(), 'une copie par catégorie du référentiel');
		$this->assertEquals($cWorkAction->count(), $cActionCopy->count(), 'une copie par intervention du référentiel');

		$fqnsByCategory = [];

		foreach($cCategoryCopy as $eCategory) {
			$fqnsByCategory[$eCategory['id']] = $eCategory['fqn'];
		}

		$fqnsByWorkCategory = [];

		foreach($cWorkCategory as $eWorkCategory) {
			$fqnsByWorkCategory[$eWorkCategory['id']] = $eWorkCategory['fqn'];
		}

		$expected = [];

		foreach($cWorkAction as $eWorkAction) {
			$expected[$eWorkAction['name']] = array_map(fn(int $category) => $fqnsByWorkCategory[$category], $eWorkAction['categories']);
		}

		$found = [];

		foreach($cActionCopy as $eAction) {
			$found[$eAction['name']] = array_map(fn(int $category) => $fqnsByCategory[$category], $eAction['categories']);
		}

		ksort($expected);
		ksort($found);

		$this->assertEquals($expected, $found, 'chaque copie vise les catégories de la structure');

	}

}
?>
