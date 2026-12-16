<?php
namespace catalog;

/**
 * Le disponible d'une offre appelle `DateManage` au focus et au blur (shop/static/js/manage.js). Le champ charge
 * ce script lui-même, par son describer : la page d'un catalogue et la liste des offres d'une livraison l'ouvrent
 * en modification rapide sans passer par l'écran d'ajout de produits, et sans le script chaque focus levait
 * « DateManage is not defined ».
 */
class OfferAvailableScriptTest extends \Test {

	public function testTheFieldLoadsItsScript() {

		$script = \Asset::getJsPath('shop', 'manage.js');

		// Vide la liste des scripts déjà demandés, pour ne relire que ceux du champ
		\Asset::getJs();
		$field = new \util\FormUi()->dynamicField($this->getOffer(), 'available');

		$this->assertTrue(str_contains($field, 'DateManage.checkAvailableFocusIn(this)'), 'contrôle : le champ appelle DateManage');
		$this->assertTrue(array_key_exists($script, \Asset::getJs()), 'le champ du disponible charge manage.js');

		\Asset::getJs();
		new \util\FormUi()->quick($this->getOffer(), 'available');

		$this->assertTrue(array_key_exists($script, \Asset::getJs()), 'la modification rapide du disponible charge manage.js');

	}

	private function getOffer(): Offer {

		return new Offer([
			'id' => 1,
			'type' => Offer::PRIVATE,
			'packaging' => 1.0,
			'available' => NULL,
			'product' => new \product\Product([
				'id' => 1,
				'name' => 'Pommes',
				'variety' => NULL,
				'frozen' => FALSE,
				'variants' => 0,
				'unit' => new \product\Unit(),
			]),
		]);

	}

}
