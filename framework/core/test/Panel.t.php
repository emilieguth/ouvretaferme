<?php
namespace core;

/**
 * La largeur qu'un panneau déclare à sa construction (`new \Panel(width: …)`) et l'attribut qui la porte au client,
 * `data-panel-width`, que lime.css lit pour borner la fenêtre au bureau.
 */
class PanelTest extends \Test {

	public function testUnknownWidth() {

		try {
			new \Panel(id: 'panel-test', width: 'narrow');
			$this->assertFail('une largeur inconnue doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'Panel width \'narrow\' does not exist');
		}

	}

	public function testDefaultWidth() {

		$this->assertEquals('large', $this->getWidth(new \Panel(id: 'panel-test')), 'large par défaut');

	}

	public function testDeclaredWidth() {

		$this->assertEquals('short', $this->getWidth(new \Panel(id: 'panel-test', width: \Panel::SHORT)), 'court');
		$this->assertEquals('record', $this->getWidth(new \Panel(id: 'panel-test', width: \Panel::RECORD)), 'fiche');

	}

	private function getWidth(\Panel $panel): string {

		return $panel->export()[1][0][1][0]['attributes']['data-panel-width'];

	}

}
