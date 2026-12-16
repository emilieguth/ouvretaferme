<?php
namespace external;

/**
 * Un groupe n'importe pas de ventes (décidé le 2026-11-26) : aucun n'en a montré le besoin, et la garde se
 * retire le jour où l'un d'eux le signale. `ExternalSetting::isEnabled()` le ferme, et avec lui
 * `acceptStructure()`, les pages du dépôt et celle des ventes à importer, l'offre prise ou non.
 *
 * Décor : la structure des tests d'import (`ImportFixtureTest`), qui a l'offre, reclassée en groupe dans la
 * transaction de la méthode.
 *
 * Lancement : dev/test package=external file=ImportCommunity
 */
class ImportCommunityTest extends ImportFixtureTest {

	public function testClosedToCommunity(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent(ExternalSetting::acceptStructure($eStructure), 'la structure des tests importe ses ventes') === FALSE) {
			return;
		}

		$eStructureCommunity = clone $eStructure;
		$eStructureCommunity['type'] = \structure\Structure::COMMUNITY;

		$this->assertFalse(ExternalSetting::isEnabled($eStructureCommunity), 'un groupe voit l\'import');
		$this->assertFalse(ExternalSetting::acceptStructure($eStructureCommunity), 'un groupe dépose un document, l\'offre prise');

	}

	public function testPagesRefusedToCommunity(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent(ExternalSetting::acceptStructure($eStructure), 'la structure des tests importe ses ventes') === FALSE) {
			return;
		}

		$this->assertEquals(\ViewAction::class, $this->executePage('external/waiting', '/@/ventes-a-importer', ['structure' => $eStructure['id']]), 'la structure ouvre la page des ventes à importer');
		$this->assertEquals(\ViewAction::class, $this->executePage('external/document', 'create', ['structure' => $eStructure['id']]), 'et le dépôt d\'un document');

		$eStructure['type'] = \structure\Structure::COMMUNITY;

		// Écrit sans `build()`, que le type de structure ne traverse pas : il se pose à la création, et la transaction de la méthode l'annule.
		\structure\StructureLib::update($eStructure, ['type']);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('external/waiting', '/@/ventes-a-importer', ['structure' => $eStructure['id']]), 'reclassée en groupe, la page des ventes à importer lui est refusée');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('external/document', 'create', ['structure' => $eStructure['id']]), 'et le dépôt d\'un document');

	}

	/**
	 * La classe de l'action que lève la page `$route`, lancée en GET avec `$request` pour seuls paramètres,
	 * forme de `WaitingTest::executePage()`.
	 */
	private function executePage(string $page, string $route, array $request): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		$request = array_map(strval(...), $request);
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();
			\Page::execute([[$page, $route, [], NULL]], $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
