<?php
namespace toolbox;

/**
 * Une installation tirée de la copie publique reçoit le référentiel de fertilisation par
 * `migration/2026-12-13-toolbox-fertilisation-de-depart.php`, que `data/upgrade` joue : sans lui, le calculateur
 * des besoins en fertilisation n'y proposerait ni espèce ni matière.
 *
 * Ce qui s'y prouve :
 * 1. sur des tables vides, le script se dit à jouer, pose le référentiel du fichier figé, tel que le script de la
 *    production le pose, puis se dit joué, et un second passage n'ajoute rien ;
 * 2. une seule table vide parmi les quatre suffit à le faire jouer, et il repose alors tout le référentiel ;
 * 3. sur des tables pleines, il se dit joué et ne réécrit rien.
 *
 * Le référentiel se retire dans la transaction de `TransactionTest`, annulée après chaque méthode ; celle de
 * `FertilizationLib::seedReference()` s'y imbrique, et son commit ne part pas.
 *
 * Lancement : dev/test package=toolbox file=FertilizationSeed
 */
class FertilizationSeedTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \reference\ToolboxFertilizationCropModel();
	}

	public function testEmptyTablesAreSeeded(): void {

		$before = $this->getReference();

		$this->deleteReference();

		$script = $this->getScript();

		$this->assertFalse($script->check(), 'un référentiel vide est à semer');

		$script->run();

		$this->assertTrue($script->check(), 'semé, le référentiel se dit joué');
		$this->assertEquals($this->getCounts(), array_map(count(...), $this->getReference()), 'le semis pose chaque ligne du fichier figé');
		$this->assertEquals($before, $this->getReference(), 'le semis pose le référentiel que le script de la production a posé');

		$script->run();

		$this->assertEquals($this->getCounts(), array_map(count(...), $this->getReference()), 'un second passage n\'ajoute rien');

	}

	public function testOneEmptyTableReseedsAll(): void {

		$before = $this->getReference();

		foreach(\reference\ToolboxFertilizationMaterial::model()->select(['id'])->getCollection() as $eToolboxFertilizationMaterial) {
			\reference\ToolboxFertilizationMaterialLib::delete($eToolboxFertilizationMaterial);
		}

		$script = $this->getScript();

		$this->assertFalse($script->check(), 'un référentiel sans matière est à semer');

		$script->run();

		$this->assertTrue($script->check(), 'resemé, le référentiel se dit joué');
		$this->assertEquals($before, $this->getReference(), 'le référentiel se repose en entier');

	}

	public function testFilledTablesAreNotRewritten(): void {

		$ids = \reference\ToolboxFertilizationCrop::model()->select(['id'])->getColumn('id');

		$script = $this->getScript();

		$this->assertTrue($script->check(), 'un référentiel plein se dit joué');

		$script->run();

		$this->assertEquals($ids, \reference\ToolboxFertilizationCrop::model()->select(['id'])->getColumn('id'), 'aucune ligne n\'est réécrite');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	private function getScript(): \data\UpgradeLib {
		return require LIME_DIRECTORY.'/migration/2026-12-13-toolbox-fertilisation-de-depart.php';
	}

	// Les rendements avant les cultures qu'ils citent, les cultures et les matières avant les sources qu'elles citent.
	private function deleteReference(): void {

		foreach(\reference\ToolboxFertilizationYield::model()->select(['id'])->getCollection() as $eToolboxFertilizationYield) {
			\reference\ToolboxFertilizationYieldLib::delete($eToolboxFertilizationYield);
		}

		foreach(\reference\ToolboxFertilizationCrop::model()->select(['id'])->getCollection() as $eToolboxFertilizationCrop) {
			\reference\ToolboxFertilizationCropLib::delete($eToolboxFertilizationCrop);
		}

		foreach(\reference\ToolboxFertilizationMaterial::model()->select(['id'])->getCollection() as $eToolboxFertilizationMaterial) {
			\reference\ToolboxFertilizationMaterialLib::delete($eToolboxFertilizationMaterial);
		}

		foreach(\reference\ToolboxFertilizationSource::model()->select(['id'])->getCollection() as $eToolboxFertilizationSource) {
			\reference\ToolboxFertilizationSourceLib::delete($eToolboxFertilizationSource);
		}

	}

	/**
	 * Le nombre de lignes de chaque table que le fichier figé décrit.
	 */
	private function getCounts(): array {

		$reference = FertilizationLib::getReference();

		return [
			'sources' => count($reference['sources']),
			'crops' => count($reference['crops']),
			'yields' => array_sum(array_map(fn(array $crop) => count($crop[3]), $reference['crops'])),
			'materials' => count($reference['materials']),
		];

	}

	/**
	 * Le référentiel en base, sans ses ids, qui changent à chaque pose : chaque ligne se nomme par ce qu'elle
	 * désigne (le fqn de l'espèce, le libellé de la source).
	 */
	private function getReference(): array {

		$source = fn(\reference\ToolboxFertilizationSource $e) => $e->empty() ? NULL : $e['name'];

		$sources = \reference\ToolboxFertilizationSource::model()
			->select(['name', 'url'])
			->sort(['name' => SORT_ASC])
			->getCollection()
			->makeArray(fn($e) => [$e['name'], $e['url']]);

		$crops = \reference\ToolboxFertilizationCrop::model()
			->select([
				'exportedNitrogen', 'exportedPhosphate', 'exportedPotash',
				'plant' => ['fqn'],
				'exportedNitrogenSource' => ['name'],
				'exportedPhosphateSource' => ['name'],
				'exportedPotashSource' => ['name'],
			])
			->getCollection()
			->makeArray(fn($e) => [$e['plant']['fqn'], $e['exportedNitrogen'], $e['exportedPhosphate'], $e['exportedPotash'], $source($e['exportedNitrogenSource']), $source($e['exportedPhosphateSource']), $source($e['exportedPotashSource'])]);

		$yields = \reference\ToolboxFertilizationYield::model()
			->select([
				'name', 'yield', 'nitrogen', 'phosphate', 'potash', 'position',
				'crop' => ['plant' => ['fqn']],
				'source' => ['name'],
			])
			->getCollection()
			->makeArray(fn($e) => [$e['crop']['plant']['fqn'], $e['position'], $e['name'], $e['yield'], $e['nitrogen'], $e['phosphate'], $e['potash'], $source($e['source'])]);

		$materials = \reference\ToolboxFertilizationMaterial::model()
			->select(['name', 'nitrogen', 'phosphate', 'potash', 'availableNitrogen', 'availablePhosphate', 'position', 'source' => ['name']])
			->getCollection()
			->makeArray(fn($e) => [$e['position'], $e['name'], $e['nitrogen'], $e['phosphate'], $e['potash'], $e['availableNitrogen'], $e['availablePhosphate'], $source($e['source'])]);

		sort($crops);
		sort($yields);
		sort($materials);

		return [
			'sources' => $sources,
			'crops' => $crops,
			'yields' => $yields,
			'materials' => $materials,
		];

	}

}
?>
