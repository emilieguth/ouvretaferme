<?php
namespace quotation;

/**
 * Le noyau de calcul d'un arrêté de relevés : déciles, moyenne écrêtée, prix
 * constaté pondéré par les volumes (`quotation\ReferenceLib`).
 *
 * Test purement unitaire : aucune base, les séries de prix sont écrites à la main.
 * Les trois fonctions sont privées — elles ne sont appelées que depuis
 * `computeDay()`, qui lit la base — et le test les atteint par réflexion. C'est
 * assumé : ce sont elles qui décident du prix publié, et les couvrir à travers
 * `computeDay()` demanderait de fabriquer une base entière pour vérifier une
 * moyenne.
 *
 * Lancement : dev/test package=quotation file=Aggregation
 */
class AggregationTest extends \Test {

	private function call(string $method, array $arguments) {

		$reflection = new \ReflectionMethod(ReferenceLib::class, $method);

		return $reflection->invokeArgs(NULL, $arguments);

	}

	private function percentile(array $prices, float $rank): float {

		sort($prices);

		return $this->call('percentile', [$prices, $rank]);

	}

	/**
	 * Les déciles se lisent par rang, jamais par interpolation : la valeur rendue
	 * est toujours une valeur de la série, sauf la médiane d'un effectif pair.
	 */
	public function testPercentileReadsRanks(): void {

		$this->assertEquals(1.0, $this->percentile([1, 2, 3, 4, 5], 0.10), 'p10 de 1..5');
		$this->assertEquals(3.0, $this->percentile([1, 2, 3, 4, 5], 0.50), 'médiane de 1..5');
		$this->assertEquals(5.0, $this->percentile([1, 2, 3, 4, 5], 0.90), 'p90 de 1..5');

		$this->assertEquals(2.0, $this->percentile([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], 0.10), 'p10 de 1..11');
		$this->assertEquals(6.0, $this->percentile([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], 0.50), 'médiane de 1..11');
		$this->assertEquals(10.0, $this->percentile([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], 0.90), 'p90 de 1..11');

	}

	/**
	 * L'effectif pair est le seul cas interpolé, et seulement pour la médiane :
	 * c'est la définition de la médiane, alors que les déciles restent des rangs.
	 */
	public function testMedianAveragesTheTwoMiddleValuesOnEvenCounts(): void {

		$this->assertEquals(2.5, $this->percentile([1, 2, 3, 4], 0.50), 'médiane de 1..4');
		$this->assertEquals(15.0, $this->percentile([10, 20], 0.50), 'médiane de deux valeurs');

		// Les déciles du même effectif pair, eux, tombent sur des valeurs réelles.
		$this->assertEquals(1.0, $this->percentile([1, 2, 3, 4], 0.10), 'p10 de 1..4');
		$this->assertEquals(4.0, $this->percentile([1, 2, 3, 4], 0.90), 'p90 de 1..4');

	}

	/**
	 * Cas limite : une seule valeur. Les trois rangs la rendent, et rien n'est
	 * écrêté — c'est la situation d'une cotation qu'une seule structure alimente.
	 */
	public function testPercentileOnSingleValue(): void {

		$this->assertEquals(7.0, $this->percentile([7], 0.10));
		$this->assertEquals(7.0, $this->percentile([7], 0.50));
		$this->assertEquals(7.0, $this->percentile([7], 0.90));

	}

	/**
	 * La moyenne écrêtée écarte ce qui sort de la fourchette interdécile. Sur une
	 * série fournie, une saisie au décuple ne pèse plus rien.
	 */
	public function testTrimmedMeanDropsOutliersOnRichSeries(): void {

		$prices = array_fill(0, 20, 10.0);
		$prices[] = 500.0;

		[$mean, $median, $low, $high] = $this->call('getTrimmedMean', [$prices]);

		$this->assertEquals(10.0, $mean, 'la valeur au cinquantuple ne déplace pas la moyenne');
		$this->assertEquals(10.0, $median);
		$this->assertEquals(10.0, $low);
		$this->assertEquals(10.0, $high);

	}

	/**
	 * ⚠️ La contrepartie, documentée dans le Lib et vérifiée ici : sous une dizaine
	 * de valeurs les déciles ne coupent presque rien. Ce test protège une limite
	 * connue, il ne décrit pas un comportement souhaitable — si l'écrêtage devient
	 * un jour robuste sur les séries maigres, c'est ce test-là qu'il faudra changer,
	 * et c'est le signal qu'on veut.
	 */
	public function testTrimmedMeanCannotProtectShortSeries(): void {

		[$mean] = $this->call('getTrimmedMean', [[10.0, 10.0, 500.0]]);

		$this->assertEquals(173.33, $mean, 'trois valeurs : aucun écrêtage possible');

		// Le seuil de publication lui-même n'y suffit pas : à cinq valeurs, le rang du
		// p90 vaut round(0.9 × 4) = 4, c'est-à-dire la dernière — l'aberration est donc
		// une borne, et se retient elle-même.
		[$meanFive] = $this->call('getTrimmedMean', [[10.0, 10.0, 10.0, 10.0, 500.0]]);

		$this->assertEquals(108.0, $meanFive, 'à cinq valeurs, l\'aberration est encore dans la fourchette');

		// La bascule est à sept : round(0.9 × 6) = 5, le p90 quitte enfin la dernière
		// place. C'est le premier effectif où une saisie fautive isolée est écartée.
		[$meanSix] = $this->call('getTrimmedMean', [[10.0, 10.0, 10.0, 10.0, 10.0, 500.0]]);
		[$meanSeven] = $this->call('getTrimmedMean', [[10.0, 10.0, 10.0, 10.0, 10.0, 10.0, 500.0]]);

		$this->assertEquals(91.67, $meanSix, 'à six valeurs, toujours pas');
		$this->assertEquals(10.0, $meanSeven, 'à sept valeurs, l\'aberration sort enfin');

	}

	/**
	 * Le prix constaté est une moyenne pondérée par les volumes : mille kilos ne
	 * valent pas un kilo. C'est ce qui le distingue du déclaré, où chaque structure
	 * a une voix.
	 */
	public function testObservedWeightsByVolume(): void {

		[$price, $quantity] = $this->call('getObserved', [[[10.0, 1.0], [12.0, 9.0]]]);

		$this->assertEquals(11.8, round($price, 2), 'la structure au gros volume tire le prix vers elle');
		$this->assertEquals(10.0, $quantity);

	}

	/**
	 * Mais les **bornes** se calculent sur les prix par structure, une voix chacune :
	 * sans ça, une seule structure à gros volume fixerait la fourchette censée
	 * l'encadrer.
	 */
	public function testObservedBoundsIgnoreVolume(): void {

		$items = [[10.0, 1.0], [11.0, 1.0], [12.0, 1.0], [13.0, 1.0], [90.0, 100000.0]];

		[$price, $quantity, $median, $low, $high] = $this->call('getObserved', [$items]);

		$this->assertEquals(12.0, $median, 'la médiane est celle des cinq prix, pas des volumes');
		$this->assertEquals(10.0, $low);
		$this->assertEquals(90.0, $high, 'p90 sur cinq valeurs tombe sur la dernière : elle reste dedans');

		// Le volume énorme compte donc, mais parce qu'il est **dans** la fourchette,
		// pas parce qu'il l'a fixée. Un sixième prix aberrant serait, lui, écarté.
		$this->assertTrue($price > 89.0, 'retenue, la structure au gros volume domine la moyenne');

	}

	/**
	 * Un volume nul ou négatif ne participe pas : c'est une ligne sans matière, et
	 * la diviser ferait apparaître un prix qui ne repose sur rien.
	 */
	public function testObservedIgnoresEmptyVolumes(): void {

		[$price, $quantity] = $this->call('getObserved', [[[10.0, 0.0], [12.0, 5.0]]]);

		$this->assertEquals(12.0, $price);
		$this->assertEquals(5.0, $quantity);

		[$priceNegative] = $this->call('getObserved', [[[10.0, -3.0], [12.0, 5.0]]]);

		$this->assertEquals(12.0, $priceNegative, 'un volume négatif est écarté comme un volume nul');

	}

	/**
	 * Deux états vides, et ils ne se confondent pas avec un prix de zéro : aucune
	 * ligne d'un côté, des lignes sans volume de l'autre. Les deux rendent NULL,
	 * c'est-à-dire « pas de prix constaté », et non « prix nul ».
	 */
	public function testObservedReturnsNullWhenNothingCanBeComputed(): void {

		$this->assertEquals([NULL, 0.0, NULL, NULL, NULL], $this->call('getObserved', [[]]), 'aucune ligne');

		$this->assertEquals(
			[NULL, 0.0, NULL, NULL, NULL],
			$this->call('getObserved', [[[10.0, 0.0], [12.0, 0.0]]]),
			'des lignes, mais aucun volume'
		);

	}

	/**
	 * Le mélange déclaré/constaté suit le nombre de fermes derrière chaque source.
	 *
	 * C'est le cas réel qui a motivé la pondération : le poireau du 13/08/2026,
	 * 3,72 € affichés par 214 fermes contre 6,01 € encaissés par 5. À moyenne
	 * simple les relevés de prix publiaient 4,86 €, 39 % au-dessus du relevé FRAB de la
	 * même saison.
	 */
	public function testBlendedFollowsStructureCounts(): void {

		$price = $this->call('getBlended', [[[3.72, 214], [6.01, 5]]]);

		$this->assertEquals(3.77, round($price, 2), 'cinq ventes ne déplacent pas 214 tarifs');
		$this->assertTrue($price < 4.86, 'et surtout pas jusqu\'à la moyenne simple');

		$this->assertEquals(
			4.865,
			round($this->call('getBlended', [[[3.72, 100], [6.01, 100]]]), 3),
			'à effectifs égaux, on retrouve la moyenne simple'
		);

	}

	/**
	 * Une source sans prix, ou sans personne derrière, ne compte pas — et si les
	 * deux manquent, la ligne ne se publie pas du tout.
	 */
	public function testBlendedIgnoresEmptySources(): void {

		$this->assertEquals(6.01, $this->call('getBlended', [[[NULL, 214], [6.01, 5]]]), 'un tarif absent laisse le constaté seul');
		$this->assertEquals(3.72, $this->call('getBlended', [[[3.72, 214], [6.01, 0]]]), 'un constaté sans ferme ne pèse rien');

		$this->assertEquals(NULL, $this->call('getBlended', [[[NULL, 0], [NULL, 0]]]), 'aucune source');
		$this->assertEquals(NULL, $this->call('getBlended', [[]]), 'pas même de source');

	}

	/**
	 * Le filtre par ratio comble ce que l'écrêtage ne sait pas faire : il ne dépend pas
	 * de l'effectif. Sur la série maigre du test précédent, l'aberration sort dès trois
	 * valeurs, là où les déciles ne la retiraient qu'à sept.
	 */
	public function testRatioCatchesWhatTrimmingCannot(): void {

		$prices = [10.0, 10.0, 10.0, 10.0, 100.0];

		[$raw] = $this->call('getTrimmedMean', [$prices]);

		$this->assertEquals(28.0, $raw, 'à cinq valeurs, les déciles ne coupent rien');

		$this->assertEquals([10.0, 10.0, 10.0, 10.0], $this->call('applyRatio', [$prices, 3.0, 3.0]), 'la valeur au décuple sort');

		[$mean] = $this->call('getTrimmedMean', [$this->call('applyRatio', [$prices, 3.0, 3.0])]);

		$this->assertEquals(10.0, $mean, 'et le prix publié cesse de la porter');

		// Le filtre éteint ne touche à rien : c'est l'état d'un groupe qui ne l'a pas
		// allumé, et celui de tout ce qui n'est pas un groupe avant que les constantes
		// n'existent.
		$this->assertEquals($prices, $this->call('applyRatio', [$prices, NULL, NULL]), 'aucun facteur, aucun retrait');

	}

	/**
	 * Il coupe des deux côtés, et le bas compte autant que le haut : un prix au dixième
	 * de la moyenne est une faute d'unité comme un prix au décuple, et le retirer fait
	 * **monter** le prix publié.
	 */
	public function testRatioCutsBothSides(): void {

		$prices = [0.40, 2.0, 2.0, 2.0, 2.0];

		$this->assertEquals([2.0, 2.0, 2.0, 2.0], $this->call('applyRatio', [$prices, 3.0, 3.0]), 'le prix trop bas sort');

		// Le repère est la moyenne de la série **brute** (1,68 €), jamais celle de ce qui
		// reste : la recalculer à chaque retrait ferait dépendre le résultat de l'ordre.
		$this->assertEquals([0.40, 2.0, 2.0, 2.0, 2.0], $this->call('applyRatio', [$prices, 3.0, 4.2]), 'à 4,2 la borne basse passe sous 0,40 €');

	}

	/**
	 * ⚠️ Un filtre qui n'en laisserait pas la majorité ne retire rien. Deux cas, et le
	 * second est celui qui a fait ajouter la règle.
	 */
	public function testRatioKeepsEverythingRatherThanTheTail(): void {

		// Un, la série entièrement écartée : moyenne 3,25, bornes 1,083 et 9,75, les
		// quatre valeurs sont dehors. Sans repli, getTrimmedMean() diviserait par zéro.
		$empty = [1.0, 1.0, 1.0, 10.0];

		$this->assertEquals($empty, $this->call('applyRatio', [$empty, 3.0, 3.0]), 'la série entière est rendue telle quelle');

		[$mean] = $this->call('getTrimmedMean', [$this->call('applyRatio', [$empty, 3.0, 3.0])]);

		$this->assertEquals(3.25, $mean, 'et le calcul aboutit au lieu de lever');

		// Deux, le filtre inversé : moyenne 173,33, borne basse 57,78, la valeur au
		// cinquantuple survit et ce sont les deux prix normaux qui sortent. Rendre la
		// queue publierait 500 € comme prix de marché.
		$inverted = [10.0, 10.0, 500.0];

		$this->assertEquals([500.0], array_values(array_filter($inverted, fn($price) => $price >= 173.33 / 3 and $price <= 173.33 * 3)), 'le filtre nu garde bien la seule aberration');
		$this->assertEquals($inverted, $this->call('applyRatio', [$inverted, 3.0, 3.0]), 'le repli le rend inerte');

	}

	/**
	 * Les bornes d'écrêtage sont désormais des paramètres. Sans argument, ce sont celles
	 * de la mercuriale générale, et les appels d'avant ce lot rendent la même chose.
	 */
	public function testTrimmingBoundsAreParameters(): void {

		$prices = array_merge([1.0], array_fill(0, 8, 10.0), [100.0]);

		[$defaults] = $this->call('getTrimmedMean', [$prices]);
		[$explicit] = $this->call('getTrimmedMean', [$prices, QuotationSetting::TRIM_SHARE_LOW, QuotationSetting::TRIM_SHARE_HIGH]);

		$this->assertEquals($defaults, $explicit, 'les défauts sont les constantes du général');

		// À 0 % de chaque côté, plus rien n'est écarté : c'est la borne basse du schéma,
		// et le prix redevient la moyenne brute.
		[$none] = $this->call('getTrimmedMean', [$prices, 0, 0]);

		$this->assertEquals(round(array_sum($prices) / count($prices), 2), $none, 'aucun écrêtage');

		// À 40 % de chaque côté, la borne haute du schéma : la série se réduit à son coeur.
		[$tight] = $this->call('getTrimmedMean', [$prices, 40, 40]);

		$this->assertEquals(10.0, $tight, 'les deux extrêmes sortent');

	}

	/**
	 * Le prévisionnel reçoit le même filtre que le déclaré, et c'est **sous**
	 * MIN_FORECASTS que cela compte : au-dessus, trimForecasts() a déjà borné la série
	 * autour de sa médiane nationale, et le ratio n'y trouve plus rien.
	 */
	public function testRatioIsTheOnlyForecastFilterOnShortSeries(): void {

		// Cinq valeurs : bien moins que MIN_FORECASTS, donc trimForecasts() renonce.
		$forecasts = array_merge(array_fill(0, 4, 2.0), [20.0]);

		$this->assertTrue(count($forecasts) < ReferenceLib::MIN_FORECASTS, 'la série est bien sous le seuil de l\'écrêtage amont');

		[$raw] = $this->call('getTrimmedMean', [$forecasts]);
		[$filtered] = $this->call('getTrimmedMean', [$this->call('applyRatio', [$forecasts, 3.0, 3.0])]);

		$this->assertEquals(5.6, $raw, 'l\'écrêtage seul laisse passer le prévisionnel au décuple');
		$this->assertEquals(2.0, $filtered, 'le ratio le sort');

		// Au-dessus du seuil, trimForecasts() borne à la médiane ± FORECAST_BAND, soit
		// ± 50 % : ce qui lui survit ne peut plus valoir trois fois la moyenne.
		$wide = array_merge(array_fill(0, 10, 2.0), [3.0]);

		$this->assertEquals($wide, $this->call('applyRatio', [$wide, 3.0, 3.0]), 'sur une série déjà bornée, le ratio est inerte');

	}

}
?>
