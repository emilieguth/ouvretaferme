<?php
namespace quotation;

/**
 * Les répondants d'un arrêté (`quotation\ReferenceLib::buildRespondents()`) : qui
 * compte, sur quelles zones, et avec quelles cotations.
 *
 * C'est l'assise du nombre de répondants affiché sur les résultats, et du seuil
 * d'ouverture des départements. La règle est courte, une déclaration ou une
 * vente compte et un prévisionnel seul non, mais c'est elle que les écrans
 * appliquaient jusque-là en parcourant le détail par structure ; elle doit rendre
 * exactement le même monde.
 *
 * Test unitaire : `buildRespondents()` est privée et ne lit pas la base, le test
 * l'atteint par réflexion comme AggregationTest.
 *
 * Lancement : dev/test package=quotation file=Respondent
 */
class RespondentTest extends \Test {

	private function build(array $rows): array {

		$reflection = new \ReflectionMethod(ReferenceLib::class, 'buildRespondents');

		$respondents = [];

		foreach($reflection->invokeArgs(NULL, ['2026-09-03', $rows]) as $eRespondent) {

			$respondents[] = [
				'structure' => $eRespondent['structure']['id'],
				'response' => $eRespondent['response']->empty() ? NULL : $eRespondent['response']['id'],
				'type' => $eRespondent['type'],
				'level' => $eRespondent['level'],
				'area' => $eRespondent['area'],
				'organic' => $eRespondent['organic'],
				'quotations' => $eRespondent['quotations'],
			];

		}

		return $respondents;

	}

	/**
	 * Une ligne de `getDaily()`, réduite à ce que la construction lit.
	 */
	private function getRow(int $structureId, int $quotationId, ?float $productPrice, ?float $itemPrice, ?float $forecastPrice = NULL, string $type = Suggestion::PRIVATE, array $areas = [[Reference::COUNTRY, 'FR']], ?string $organic = NULL): array {

		return [
			'eStructure' => new \structure\Structure(['id' => $structureId]),
			// Une ligne du détail porte une ferme **ou** une réponse sans compte, jamais
			// les deux ni aucune : `buildRespondents()` le vérifie et lève sinon.
			'eResponse' => new Response(),
			'quotation' => $quotationId,
			'type' => $type,
			'areas' => $areas,
			'organic' => $organic,
			'membership' => FALSE,
			'active' => FALSE,
			'productPrice' => $productPrice,
			'itemPrice' => $itemPrice,
			'itemQuantity' => ($itemPrice === NULL) ? NULL : 100.0,
			'forecastPrice' => $forecastPrice,
		];

	}

	/**
	 * Une déclaration compte, une vente compte, un prévisionnel seul ne compte pas,
	 * et une structure sans prix n'apparaît pas.
	 */
	public function testOnlyPublishablePricesCount(): void {

		$respondents = $this->build([
			$this->getRow(1, 10, 2.5, NULL),
			$this->getRow(2, 10, NULL, 3.0),
			$this->getRow(3, 10, NULL, NULL, 2.0),
			$this->getRow(4, 10, NULL, NULL),
		]);

		$this->assertEquals([1, 2], array_column($respondents, 'structure'), 'déclaration et vente comptent, prévisionnel et vide non');

	}

	/**
	 * Une structure fait une ligne par zone et par circuit, jamais une par cotation :
	 * ses cotations s'y rangent, triées, pour que l'intersection avec un tableau
	 * filtré ne dépende pas de l'ordre de lecture.
	 */
	public function testOneLinePerStructureAreaAndType(): void {

		$areas = [[Reference::COUNTRY, 'FR'], [Reference::REGION, 'AUV'], [Reference::DEPARTMENT, '63']];

		$respondents = $this->build([
			$this->getRow(1, 30, 2.5, NULL, areas: $areas),
			$this->getRow(1, 10, 1.0, NULL, areas: $areas),
			$this->getRow(1, 20, NULL, 4.0, areas: $areas),
			$this->getRow(1, 10, 1.2, NULL, type: Suggestion::PRO, areas: $areas),
		]);

		$this->assertEquals(6, count($respondents), 'trois zones pour deux circuits');

		$private = array_values(array_filter($respondents, fn(array $respondent) => $respondent['type'] === Suggestion::PRIVATE));

		$this->assertEquals(['FR', 'AUV', '63'], array_column($private, 'area'), 'une ligne par zone');
		$this->assertEquals([10, 20, 30], $private[0]['quotations'], 'les cotations triées');

		$pro = array_values(array_filter($respondents, fn(array $respondent) => $respondent['type'] === Suggestion::PRO));

		$this->assertEquals([10], $pro[0]['quotations'], 'le circuit pro ne porte que sa cotation');

	}

	/**
	 * Le mode de production est celui de la structure, il voyage avec la ligne :
	 * c'est lui que le filtre bio du bandeau lit.
	 */
	public function testOrganicTravelsWithTheLine(): void {

		$respondents = $this->build([
			$this->getRow(1, 10, 2.5, NULL, organic: Reference::YES),
			$this->getRow(2, 10, 2.5, NULL, organic: Reference::NO),
			$this->getRow(3, 10, 2.5, NULL),
		]);

		$this->assertEquals([Reference::YES, Reference::NO, NULL], array_column($respondents, 'organic'), 'le mode de la structure, ou rien');

	}

}
?>
