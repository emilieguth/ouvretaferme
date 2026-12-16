<?php
namespace quotation;

/**
 * Le titre de filière des deux tableaux de la page des régions (`RegionUi`).
 *
 * La comparaison de deux zones et la matrice rangent leurs cotations par filière, et chaque
 * groupe s'ouvre sur le nom de sa filière. Le 17/09/2026, ce titre lisait encore la variable
 * de l'ancienne boucle sur les libellés d'enum : « Undefined variable $label » en production
 * sur `/ferme/<id>/releves-de-prix/regions/AUV`, et des titres vides.
 *
 * Test purement unitaire : les filières, les cotations et les lignes sont construites à la
 * main. Les deux méthodes sont privées et appelées par réflexion, parce que leurs appelants
 * publics (`getArea()`, `get()`) posent d'abord les filtres et la carte, qui n'ont rien à
 * voir avec le titre.
 *
 * Lancement : dev/test package=quotation file=RegionSectorTitle
 */
class RegionSectorTitleTest extends \Test {

	/**
	 * Un nom qui porte une esperluette : le titre doit l'échapper, comme ceux de
	 * « Les prix du moment ».
	 */
	private const SECTOR_NAME = 'Fruits & légumes';

	private function sectors(): \Collection {

		return new \Collection([
			1 => new Sector(['id' => 1, 'name' => self::SECTOR_NAME]),
			2 => new Sector(['id' => 2, 'name' => 'Viande']),
		]);

	}

	private function quotation(int $id, int $sector): Quotation {

		return new Quotation([
			'id' => $id,
			'name' => 'Cotation '.$id,
			'sector' => new Sector(['id' => $sector]),
			'plant' => new \plant\Plant(),
			'unit' => new \product\Unit(['singular' => 'kg', 'short' => 'kg']),
		]);

	}

	private function filters(): array {
		return ['type' => Reference::PRIVATE, 'organic' => 'all', 'area' => 'AUV'];
	}

	private function call(string $method, array $arguments): string {

		$reflection = new \ReflectionMethod(RegionUi::class, $method);

		return $reflection->invokeArgs(new RegionUi(), $arguments);

	}

	/**
	 * La comparaison de deux zones : une filière qui a des lignes a son titre, celle qui
	 * n'en a pas n'en a pas.
	 */
	public function testComparisonTitlesNameTheSector(): void {

		$line = fn(int $id) => [
			'eQuotation' => $this->quotation($id, 1),
			'gap' => 0.12,
			'first' => 3.4,
			'firstConfidence' => 3,
			'second' => 3.0,
			'secondConfidence' => 3,
		];

		$duel = [
			'gap' => 0.12,
			'below' => 0,
			'above' => 2,
			'quotations' => 2,
			'lines' => [$line(10), $line(11)],
		];

		$html = $this->call('getComparison', [new \structure\Structure(['id' => 1, 'type' => \structure\Structure::PRODUCER]), $this->filters(), ['community' => NULL, 'communityArea' => NULL], $duel, 'AUV', QuotationSetting::COUNTRY_SPLIT, $this->sectors()]);

		$this->assertTrue(str_contains($html, 'Fruits &amp; légumes') and str_contains($html, 'Fruits & légumes') === FALSE, 'le titre porte le nom échappé de la filière qui a des lignes');
		$this->assertFalse(str_contains($html, 'Viande'), 'et celle qui n\'en a pas n\'a pas de titre');

	}

	/**
	 * La matrice : même titre, même règle.
	 */
	public function testMatrixTitlesNameTheSector(): void {

		$comparison = [
			'cQuotation' => new \Collection([
				20 => $this->quotation(20, 2),
			]),
			'areas' => [
				'AUV' => ['area' => 'AUV', 'short' => 'AUV', 'name' => 'Auvergne', 'respondents' => 4],
			],
			'country' => [20 => 10.0],
			'prices' => ['AUV' => [20 => 11.0]],
			'confidences' => [QuotationSetting::COUNTRY_SPLIT => [20 => 3], 'AUV' => [20 => 2]],
			'community' => NULL,
			'communityArea' => NULL,
		];

		$html = $this->call('getMatrix', [$comparison, $this->filters(), new \structure\Structure(['id' => 1]), $this->sectors()]);

		$this->assertTrue(str_contains($html, 'Viande'), 'le titre porte le nom de la filière qui a des cotations');
		$this->assertFalse(str_contains($html, 'Fruits'), 'et celle qui n\'en a pas n\'a pas de titre');

	}

}
