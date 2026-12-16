<?php
namespace preaccounting;

/**
 * Le nom du tiers d'une facture électronique proposée au rapprochement mène à la liste des tiers filtrée
 * sur son nom. Une facture électronique peut n'avoir aucun tiers en face, seller et buyer étant
 * nullables : son tiers s'appelle alors « Anonyme » et n'a pas de lien. La page des rapprochements levait
 * sur ce cas (relevé en production le 19/11 : « Undefined array key "name" », puis ThirdPartyUi::url()
 * appelé avec un nom nul).
 *
 * Tout se rend en mémoire, sans base.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateCounterpart
 */
class ReconciliateCounterpartTest extends \Test {

	private ?\structure\Structure $eStructureConnectedInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eStructureConnectedInitial = self::getStructureConnected()->getValue();

		\structure\Structure::setConnected(new \structure\Structure([
			'id' => 910102,
			'type' => \structure\Structure::PRODUCER,
		]));

	}

	/** La structure connectée est une propriété de processus, que le rollback n'annule pas. */
	public function tearDown(): void {

		self::getStructureConnected()->setValue(NULL, $this->eStructureConnectedInitial);

		parent::tearDown();

	}

	private static function getStructureConnected(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\Structure::class, 'eStructureConnected');

	}

	public function testInvoicingWithoutCounterpartHasNoLink(): void {

		$parts = $this->getParts(new \thirdParty\ThirdParty());

		$this->assertTrue($parts['customer']->empty(), 'la facture n\'a pas de tiers en face');
		$this->assertEquals(NULL, $parts['customerUrl'], 'aucun lien vers un tiers');
		$this->assertEquals('Anonyme', $parts['customer']->getName(), 'le tiers s\'appelle Anonyme');

	}

	public function testInvoicingWithCounterpartLinksToThirdParties(): void {

		$parts = $this->getParts(new \thirdParty\ThirdParty(['id' => 42, 'name' => 'Tiers de ReconciliateCounterpart']));

		$this->assertEquals(\thirdParty\ThirdPartyUi::url(\structure\Structure::getConnected(), 'Tiers de ReconciliateCounterpart'), $parts['customerUrl'], 'la liste des tiers filtrée sur son nom');

	}

	/** Une facture d'achat reçue, dont le vendeur est le tiers donné. */
	private function getParts(\thirdParty\ThirdParty $eThirdParty): array {

		$eSuggestion = new Suggestion([
			'invoice' => new \selling\Invoice(),
			'source' => \payment\Payment::INVOICING,
			'invoicing' => new \invoicing\Invoicing([
				'id' => 910102,
				'direction' => \invoicing\Invoicing::IN,
				'type' => NULL,
				'profile' => \invoicing\Invoicing::FINAL,
				'number' => 'F-910102',
				'date' => '2026-11-19',
				'seller' => $eThirdParty,
				'buyer' => new \thirdParty\ThirdParty(),
			]),
		]);

		return new class extends ReconciliateUi {
			public function parts(Suggestion $eSuggestion): array {
				return $this->getPreaccountingParts($eSuggestion);
			}
		}->parts($eSuggestion);

	}

}
