<?php
namespace selling;

/**
 * Le contrôle des réponses des routes de la caisse (chantier caisse, lot R9) : `executePage()` rejoue l'action que la
 * route lève comme la page la joue, et l'appareil ne doit lire qu'un json. `Page::execute()` lève l'action sans
 * l'exécuter : sans ce rejeu, une sortie de la vue ou un json que `json_encode()` refuse échapperaient au contrôle,
 * et l'appareil prendrait la réponse pour une coupure.
 *
 * Ce qui est éprouvé : le contrôle voit l'encodage refusé et la sortie d'une vue, laisse passer une vue qui ne rend
 * que son json, ne rejoue pas un refus, que la page d'erreur rend, et ne juge pas une page en html.
 *
 * Lancement : dev/test package=selling file=MarketDeviceAnswer
 */
class MarketDeviceAnswerTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** Une vue du rendu de l'appareil, posée sous un nom qu'aucune vue de la caisse ne porte. */
	protected function createViewAction(string $name, \Closure $callback): \ViewAction {
		return new \ViewAction(new \stdClass(), view: new \AdaptativeView($name, $callback));
	}

	public function testUnreadableAnswersAreSeen(): void {

		// Un octet qui n'est pas de l'UTF-8 : json_encode() rend FALSE, qui s'écrit en chaîne vide
		$this->assertEquals('', $this->getAnswerUnreadable(new \JsonAction(['customer' => "\xB1"])), 'l\'encodage refusé se voit');

		$action = $this->createViewAction('marketDeviceAnswerOutput', function($data, \AjaxTemplate $t) {
			echo 'sortie';
			$t->push('ok', TRUE);
		});

		$this->assertTrue(str_starts_with((string)$this->getAnswerUnreadable($action), 'sortie'), 'la sortie de la vue se voit devant son json');

	}

	public function testReadableAnswersPass(): void {

		$this->assertEquals(NULL, $this->getAnswerUnreadable(new \JsonAction(['customer' => 'Anatole Vernier'])));

		$action = $this->createViewAction('marketDeviceAnswerJson', function($data, \AjaxTemplate $t) {
			$t->push('ok', TRUE);
		});

		$this->assertEquals(NULL, $this->getAnswerUnreadable($action), 'une vue qui ne rend que son json passe');

		$this->assertEquals(NULL, $this->getAnswerUnreadable(new \NotExistsAction('selling\MarketDevice')), 'un refus ne se rejoue pas');

		$action = new \ViewAction(new \stdClass(), view: new \HtmlView('marketDeviceAnswerHtml', function($data, \HtmlTemplate $t) {
			return '<p>Ticket</p>';
		}));

		$this->assertEquals(NULL, $this->getAnswerUnreadable($action), 'une page en html ne se juge pas comme un json');

	}

}
?>
