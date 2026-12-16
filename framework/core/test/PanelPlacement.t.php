<?php
namespace core;

/**
 * La place qu'un panneau déclare à sa construction (`new \Panel(placement: …)`) et l'attribut qui la porte au client,
 * `data-panel-placement`, que Lime.Panel.anchor() lit pour ouvrir la fenêtre sous son lien au bureau.
 */
class PanelPlacementTest extends \Test {

	public function testUnknownPlacement() {

		try {
			new \Panel(id: 'panel-test', placement: 'bottom-start');
			$this->assertFail('une place inconnue doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'Panel placement \'bottom-start\' does not exist');
		}

	}

	public function testDefaultPlacement() {

		$this->assertEquals('center', $this->getPlacement(new \Panel(id: 'panel-test')), 'centré par défaut');

	}

	public function testDeclaredPlacement() {

		$this->assertEquals('bottom-end', $this->getPlacement(new \Panel(id: 'panel-test', placement: \Panel::BOTTOM_END)), 'sous son lien');

	}

	private function getPlacement(\Panel $panel): string {

		return $panel->export()[1][0][1][0]['attributes']['data-panel-placement'];

	}

}
