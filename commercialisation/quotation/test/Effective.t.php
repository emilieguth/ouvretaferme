<?php
namespace quotation;

/**
 * L'effectif publié d'un arrêté : qui compte, et à quelle condition la cotation
 * se publie (`quotation\ReferenceLib::aggregate()` et `push()`).
 *
 * C'est le chiffre que l'écran affiche à côté du prix, et celui que le seuil de
 * publication compare à MINIMUM. Il a longtemps valu `max(déclarantes, vendeuses)`,
 * ce qui perdait toute structure présente d'un seul côté : mesuré sur l'arrêté du
 * 21/08/2026, 11 251 affichés pour 14 089 réelles, et 146 cotations sur 153
 * sous-estimées. Il vaut désormais l'union.
 *
 * Test unitaire : `aggregate()` et `push()` sont privées et ne lisent pas la base,
 * le test les atteint par réflexion comme AggregationTest.
 *
 * Lancement : dev/test package=quotation file=Effective
 */
class EffectiveTest extends \Test {

	/** Hors référentiel, donc sans saison : voir getRow(). */
	private const QUOTATION = 999999999;

	private function call(string $method, array $arguments) {

		$reflection = new \ReflectionMethod(ReferenceLib::class, $method);

		return $reflection->invokeArgs(NULL, $arguments);

	}

	/**
	 * Une ligne de `getDaily()`, réduite à ce que l'agrégation lit.
	 */
	private function getRow(int $structureId, ?float $productPrice, ?float $itemPrice, ?float $forecastPrice = NULL): array {

		return [
			'eStructure' => new \structure\Structure(['id' => $structureId]),
			// Un identifiant qui n'existe pas : sa saison est alors vide, donc toute
			// l'année, et l'effectif se mesure sans dépendre du calendrier réel d'une
			// cotation de la base.
			'quotation' => self::QUOTATION,
			'type' => Suggestion::PRIVATE,
			'areas' => [[Reference::COUNTRY, 'FR']],
			'organic' => NULL,
			'membership' => FALSE,
			'active' => FALSE,
			'productPrice' => $productPrice,
			'productAge' => ($productPrice === NULL) ? NULL : 10,
			'itemPrice' => $itemPrice,
			'itemQuantity' => ($itemPrice === NULL) ? NULL : 100.0,
			'forecastPrice' => $forecastPrice,
		];

	}

	private function aggregate(array $rows): array {

		$stats = ['farms' => count($rows), 'rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

		$cReference = $this->call('aggregate', ['2026-08-21', $rows, &$stats]);

		$structures = [];

		foreach($cReference as $eReference) {
			$structures[] = (int)$eReference['structures'];
		}

		return ['stats' => $stats, 'structures' => $structures];

	}

	/**
	 * Le cas qui a motivé le changement : deux populations disjointes.
	 *
	 * Vingt structures déclarent, vingt autres vendent, aucune ne fait les deux.
	 * `max()` en annonçait vingt ; il y a bien quarante avis.
	 */
	public function testDisjointPopulationsAddUp(): void {

		$rows = [];

		for($index = 1; $index <= 20; $index++) {
			$rows['d'.$index] = $this->getRow($index, 3.00, NULL);
		}

		for($index = 21; $index <= 40; $index++) {
			$rows['v'.$index] = $this->getRow($index, NULL, 3.20);
		}

		$result = $this->aggregate($rows);

		$this->assertEquals([40], $result['structures'], "vingt déclarantes et vingt vendeuses distinctes font quarante");

	}

	/**
	 * Une structure qui déclare **et** vend reste un seul avis.
	 *
	 * C'est ce que `max()` faisait bien, et que l'union ne doit pas défaire : la
	 * somme des deux compteurs serait tout aussi fausse, dans l'autre sens.
	 */
	public function testTheSameStructureCountsOnce(): void {

		$rows = [];

		for($index = 1; $index <= 25; $index++) {
			$rows['x'.$index] = $this->getRow($index, 3.00, 3.20);
		}

		$result = $this->aggregate($rows);

		$this->assertEquals([25], $result['structures'], "vingt-cinq structures qui déclarent et vendent restent vingt-cinq");

	}

	/**
	 * Le prévisionnel ne remplit pas le seuil.
	 *
	 * Il ne publie jamais seul ; le laisser gonfler l'effectif reviendrait à lui
	 * faire ouvrir la publication d'une cotation qu'il n'a pas le droit de porter.
	 */
	public function testForecastDoesNotFillTheThreshold(): void {

		$rows = [];

		// Dix-neuf avis réels, un de moins que MINIMUM.
		for($index = 1; $index <= 19; $index++) {
			$rows['d'.$index] = $this->getRow($index, 3.00, NULL);
		}

		// Et cinq structures qui n'ont qu'un prévisionnel.
		for($index = 20; $index <= 24; $index++) {
			$rows['f'.$index] = $this->getRow($index, NULL, NULL, 3.10);
		}

		$result = $this->aggregate($rows);

		$this->assertEquals([], $result['structures'], "dix-neuf avis réels ne publient pas, même avec cinq prévisionnels");
		$this->assertEquals(1, $result['stats']['dropped'], "la cotation est écartée");

		// La vingtième structure réelle, elle, ouvre la publication.
		$rows['d20'] = $this->getRow(20, 3.00, NULL);

		$result = $this->aggregate($rows);

		$this->assertEquals([20], $result['structures'], "vingt avis réels publient");

	}

	/**
	 * Un tarif reconstitué compte comme un avis, et son absence d'âge ne pollue
	 * pas la moyenne des âges.
	 */
	public function testCatalogPriceCountsWithoutAge(): void {

		$rows = [];

		for($index = 1; $index <= 10; $index++) {
			$rows['d'.$index] = $this->getRow($index, 3.00, NULL);
		}

		// Dix lignes de prix catalogue : un prix déclaré, mais sans âge.
		for($index = 11; $index <= 20; $index++) {
			$row = $this->getRow($index, 3.20, NULL);
			$row['productAge'] = NULL;
			$rows['c'.$index] = $row;
		}

		$stats = ['farms' => count($rows), 'rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

		$cReference = $this->call('aggregate', ['2026-08-21', $rows, &$stats]);

		$eReference = $cReference->first();

		$this->assertEquals(20, (int)$eReference['structures'], "les tarifs reconstitués comptent dans l'effectif");
		$this->assertEquals(10, (int)$eReference['productAge'], "l'âge moyen ne retient que les prix qui en ont un");

	}

	/**
	 * Hors saison, rien ne se publie, quel que soit l'effectif.
	 *
	 * Un prix saisi vaut `QuotationSetting::VALIDITY_MONTHS` mois et un tarif de catalogue
	 * ne s'efface jamais : une cotation de printemps gardait donc en août des dizaines de
	 * déclarantes pour deux vendeuses. Mesuré le 21/08/2026, quand un prix valait deux
	 * mois : 30 des 183 cotations nationales.
	 */
	public function testOutOfSeasonPublishesNothing(): void {

		$rows = [];

		for($index = 1; $index <= 40; $index++) {
			$rows['d'.$index] = $this->getRow($index, 3.00, NULL);
		}

		// La cotation du test n'a pas de saison : elle publie toute l'année.
		$this->assertEquals([40], $this->aggregate($rows)['structures'], "sans saison declaree, la cotation publie");

		// La même série sur une cotation de printemps, un 21 août.
		$reflection = new \ReflectionMethod(ReferenceLib::class, 'isInSeason');

		$this->assertFalse($reflection->invokeArgs(NULL, [self::QUOTATION, 8, [self::QUOTATION => [4, 5, 6, 7]]]), "aout n'est pas dans une saison avril-juillet");
		$this->assertTrue($reflection->invokeArgs(NULL, [self::QUOTATION, 5, [self::QUOTATION => [4, 5, 6, 7]]]), "mai est dans une saison avril-juillet");
		$this->assertTrue($reflection->invokeArgs(NULL, [self::QUOTATION, 8, [self::QUOTATION => []]]), "une saison vide vaut toute l'annee");
		$this->assertTrue($reflection->invokeArgs(NULL, [self::QUOTATION, 8, []]), "une cotation inconnue vaut toute l'annee");

	}

}
?>
