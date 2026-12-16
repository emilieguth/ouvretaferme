<?php
namespace quotation;

/**
 * Le nombre de prix d'une ferme que le gestionnaire lit dans les participants d'une collecte
 * (`CommunityLib::countPrices()`) : ceux qui entrent dans l'arrêté de la date, comme celui que
 * la ferme lit sur sa page. Une cotation mise en pause n'y compte plus.
 *
 * Décor : `CommunityDecorTest`, un réseau où le membre a rattaché trois fermes.
 *
 * Lancement : dev/test package=quotation file=CommunityPrices
 */
class CommunityPricesTest extends CommunityDecorTest {

	public function testPausedQuotationLeavesTheCount(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];

		$cQuotation = $this->getQuotationsBaseActive(2);

		$today = \Clock::date();

		// La veille du jour où une pause prise aujourd'hui prend effet (`PauseLib::getStartsAt()`).
		$before = \Clock::now()
			->modify('-'.(QuotationSetting::REFERENCE_DELAY + 1).' day')
			->format('Y-m-d');

		foreach($cQuotation as $eQuotation) {

			// Sans `build()`, qui vérifierait le prix posté : le décor pose un prix que la saisie
			// accepterait, et rien n'est posté ici.
			SuggestionLib::create(new Suggestion([
				'structure' => $first,
				'quotation' => $eQuotation,
				'type' => Suggestion::PRIVATE,
				'startsAt' => $before,
				'endsAt' => $today,
				'price' => 10.0,
			]));

		}

		$cStructure = new \Collection([$first['id'] => $first]);

		$this->assertEquals(2, CommunityLib::countPrices('structure', $cStructure, $today, $this->eStructureNetwork)[$first['id']], 'le témoin : deux prix ouverts');

		PauseLib::setPaused($first, $cQuotation->first(), TRUE);

		$this->assertEquals(1, CommunityLib::countPrices('structure', $cStructure, $today, $this->eStructureNetwork)[$first['id']], 'la cotation en pause ne compte plus');
		$this->assertEquals(1, CommunityLib::countPrices('structure', $cStructure, $today)[$first['id']], 'ni sans réseau');

		$this->assertEquals(2, CommunityLib::countPrices('structure', $cStructure, $before, $this->eStructureNetwork)[$first['id']], 'la veille de sa prise d\'effet, la cotation en pause compte encore');

	}

}
?>
