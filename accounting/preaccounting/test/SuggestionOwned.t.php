<?php
namespace preaccounting;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * `build()` ne fait que lire : les deux modes de règlement sont empruntés à deux structures du décor, F1 et F2,
 * sans rien y écrire, et monter deux structures avec leurs modes coûterait plus que ce que le test prouve.
 */
class SuggestionOwnedTest extends \Test {

	use \structure\StructureConnectionFixture;

	public function testPaymentMethodOwned(): void {

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);
		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$getMethod = fn(\structure\Structure $e): \payment\Method => \payment\Method::model()
			->select(['id', 'structure'])
			->whereStructure($e)
			->sort(['id' => SORT_ASC])
			->get();

		$eMethod = $getMethod($eStructure);
		$eMethodOther = $getMethod($eStructureOther);

		if($this->assertDecorPresent($eMethod->notEmpty() and $eMethodOther->notEmpty(), 'un mode de règlement de F1 et un de F2') === FALSE) {
			return;
		}

		$build = function(array $input): array {

			$fw = new \FailWatch();

			// Une facture de vente : l'étape `purchase`, qui suit, lit le document de la proposition
			new Suggestion(['source' => Suggestion::INVOICE, 'invoicing' => new \invoicing\Invoicing()])->build(['paymentMethod'], $input, new \PropertyList('update'));

			return array_column($fw->get(), 1);

		};

		// Sous F1 : l'étape `owned` juge le mode sur les modes de la structure ouverte
		$this->asConnected($eStructure, function() use($build, $eMethod, $eMethodOther) {
			$this->assertEquals([], $build(['paymentMethod' => $eMethod['id']]), 'un mode de règlement de la structure est refusé');
			$this->assertEquals([], $build(['paymentMethod' => '']), 'l\'absence de mode de règlement est refusée');
			$this->assertEquals(['Suggestion::paymentMethod.owned'], $build(['paymentMethod' => $eMethodOther['id']]), 'un mode de règlement d\'une autre structure est accepté');
		});

	}

}
?>
