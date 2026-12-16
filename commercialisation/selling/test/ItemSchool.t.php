<?php
namespace selling;

/**
 * Un article d'une vente de ferme école ne se supprime ni ne se modifie, par le web comme par l'API,
 * et l'API n'en ajoute pas.
 *
 * Une ferme école se lit de tout compte connecté : `Structure::canSelling()` passe par `canSchool()`,
 * et la suppression d'un article ne posait pas d'autre question que ce droit. Le refus tient dans
 * `Item::acceptWrite()`, qui consulte l'état de la structure comme `Sale::acceptWrite()` : c'est un
 * `accept*`, donc la page et l'API le posent toutes les deux.
 *
 * Sur l'élément et par l'API, le refus est précédé de son pendant accepté sur la même ligne, avant
 * que la structure ne devienne une ferme école : un contrôle qui refuse tout ne prouve rien. La page
 * n'a que le refus, son pendant accepté supprimerait l'article qu'elle doit ensuite refuser.
 *
 * Décor : la structure des tests d'API, posée en ferme école dans la transaction du test et
 * rendue avec elle. Une vraie ferme école n'a aucun administrateur, donc aucun jeton d'API.
 *
 * Lancement : dev/test package=selling file=ItemSchool
 */
class ItemSchoolTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetProducerType();

	}

	/** Un article d'une vente que rien d'autre ne fige : brouillon, sans facture, hors marché. */
	private function createItemWritable(): Item {

		$eSale = $this->createSale(properties: ['preparationStatus' => Sale::DRAFT]);

		return ItemLib::getById($this->createItem($eSale)->first()['id']);

	}

	private function setSchool(): void {

		$eStructure = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'producerType' => \structure\Structure::SCHOOL,
		]);

		// Sans build() : l'étape `producerType.type` refuse SCHOOL, qu'aucun formulaire ne propose
		// parce qu'une ferme école naît de la copie de sa source. C'est cet état que le test éprouve.
		\structure\StructureLib::update($eStructure, ['producerType']);

		$this->forgetProducerType();

	}

	/**
	 * La catégorie d'une structure est retenue par processus (`Structure::producerType()`), hors de la
	 * transaction : sans purge, le passage en ferme école lirait la catégorie retenue avant lui, et
	 * après l'annulation la structure du décor resterait une ferme école pour les tests qui suivent.
	 */
	private function forgetProducerType(): void {
		new \ReflectionProperty(\structure\Structure::class, 'producerType')->setValue(NULL, []);
	}

	/** `doDelete` de la page des articles, ou `doDeleteCollection` de sa barre de sélection, joué comme sa requête ajax. Rend l'action levée. */
	private function deleteByPage(Item $eItem, string $page = 'selling/item:doDelete'): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		$input = ($page === 'selling/item:doDelete') ? ['id' => $eItem['id']] : ['ids' => [$eItem['id']]];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	public function testSchoolItemRefusesWrite(): void {

		$eItem = $this->createItemWritable();

		$this->assertTrue($eItem->acceptUpdate(), 'ferme ordinaire : l\'article se modifie');
		$this->assertTrue($eItem->acceptDelete(), 'ferme ordinaire : l\'article se supprime');

		$this->setSchool();

		$eItem = ItemLib::getById($eItem['id']);

		$this->assertFalse($eItem->acceptUpdate(), 'ferme école : l\'article ne se modifie pas');
		$this->assertFalse($eItem->acceptDelete(), 'ferme école : l\'article ne se supprime pas');

	}

	public function testSchoolItemDeleteRefusedByPage(): void {

		$eItem = $this->createItemWritable();

		$this->setSchool();

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($eItem));
		$this->assertTrue(ItemLib::getById($eItem['id'])->notEmpty(), 'l\'article est toujours là');

	}

	public function testSchoolItemDeleteCollectionRefusedByPage(): void {

		$eItem = $this->createItemWritable();

		$this->setSchool();

		$this->assertEquals('NotExpectedAction', $this->deleteByPage($eItem, 'selling/item:doDeleteCollection'));
		$this->assertTrue(ItemLib::getById($eItem['id'])->notEmpty(), 'l\'article est toujours là');

	}

	public function testSchoolItemWriteRefusedByApi(): void {

		$eItem = $this->createItemWritable();

		$accepted = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 2
		], get: ['id' => $eItem['id']]);

		$this->assertEquals(200, $accepted['status'], 'ferme ordinaire : '.json_encode($accepted['body']));

		$this->setSchool();

		$update = $this->callApi('PUT', 'saleItem/{id}', body: [
			'properties' => ['number'],
			'number' => 3
		], get: ['id' => $eItem['id']]);

		$this->assertEquals(412, $update['status'], json_encode($update['body']));
		$this->assertEquals('accept_update', $update['body'][0]['code'] ?? NULL);

		$delete = $this->callApi('DELETE', 'saleItem/{id}', get: ['id' => $eItem['id']]);

		$this->assertEquals(412, $delete['status'], json_encode($delete['body']));
		$this->assertEquals('accept_delete', $delete['body'][0]['code'] ?? NULL);

		$this->assertTrue(ItemLib::getById($eItem['id'])->notEmpty(), 'l\'article est toujours là');

		$create = $this->callApi('POST', 'saleItem', body: [
			'sale' => $eItem['sale']['id'],
			'product' => NULL,
			'nature' => Item::SERVICE,
			'number' => 1
		]);

		$this->assertEquals(412, $create['status'], json_encode($create['body']));
		$this->assertEquals('accept_create', $create['body'][0]['code'] ?? NULL);

	}

}
?>
