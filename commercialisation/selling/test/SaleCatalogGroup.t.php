<?php
namespace selling;

/**
 * « Nouvelle vente » ouverte depuis un catalogue : le menu « Nouvelle vente pour un groupe de clients » ne propose que
 * les groupes du type du catalogue. Un groupe de particuliers choisi depuis un catalogue pour les professionnels
 * rendait une 404, le client du groupe n'ayant pas le type du catalogue (SaleLib::fillForCreate()).
 *
 * Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=selling file=SaleCatalogGroup
 */
class SaleCatalogGroupTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testGroupMenuFollowsTheCatalogType(): void {

		$eCustomerGroupPrivate = $this->createGroup(CustomerGroup::PRIVATE);
		$eCustomerGroupPro = $this->createGroup(CustomerGroup::PRO);

		$eCatalogPro = $this->createCatalog(\catalog\Catalog::PRO);
		$eCatalogPrivate = $this->createCatalog(\catalog\Catalog::PRIVATE);

		$groups = $this->getGroupMenu(['catalog' => $eCatalogPro['id']]);
		$this->assertTrue(in_array($eCustomerGroupPro['id'], $groups), 'un catalogue pour les professionnels propose un groupe de professionnels');
		$this->assertFalse(in_array($eCustomerGroupPrivate['id'], $groups), 'et pas un groupe de particuliers');

		$groups = $this->getGroupMenu(['catalog' => $eCatalogPrivate['id']]);
		$this->assertTrue(in_array($eCustomerGroupPrivate['id'], $groups), 'un catalogue pour les particuliers propose un groupe de particuliers');
		$this->assertFalse(in_array($eCustomerGroupPro['id'], $groups), 'et pas un groupe de professionnels');

		$groups = $this->getGroupMenu([]);
		$this->assertTrue(in_array($eCustomerGroupPrivate['id'], $groups) and in_array($eCustomerGroupPro['id'], $groups), 'sans catalogue, le menu propose tous les groupes');

	}

	private function getGroupMenu(array $get): array {

		$eAction = $this->runRoute('selling/sale', 'createCollection', 'GET', ['structure' => $this->eStructure['id']] + $get);
		$this->assertTrue($eAction instanceof \ViewAction, 'le panneau s\'ouvre');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($eAction);

		return $data->cCustomerGroup->getIds();

	}

	private function createGroup(string $type): CustomerGroup {

		$eCustomerGroup = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'zz Groupe '.$type.' '.uniqid(),
			'type' => $type,
		]);

		CustomerGroupLib::create($eCustomerGroup);

		return $eCustomerGroup;

	}

	private function createCatalog(string $type): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'zz Catalogue '.$type.' '.uniqid(), 'type' => $type, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function runRoute(string $page, string $route, string $requestMethod, array $get, array $post = [], \stdClass $data = new \stdClass()): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = $get;
		$_POST = $post;
		$_REQUEST = $get + $post;

		try {
			\Page::execute([[$page, $route, [], NULL]], $data);
		} catch(\Action $eAction) {
			return $eAction;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('La page n\'a levé aucune action');

	}

}
?>
