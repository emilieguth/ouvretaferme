<?php
namespace quotation;

/**
 * Les cas limites du calcul d'un arrêté : les séries vides, les séries d'une
 * seule valeur, les seuils, et le prévisionnel qui ne doit jamais porter seul.
 *
 * `Aggregation` couvre le comportement nominal des mêmes fonctions. Celui-ci ne
 * regarde que les bords, là où une division par zéro, un `NULL` mal propagé ou un
 * seuil pris à l'envers ne se voient sur aucun écran : la ligne est simplement
 * absente, ou pire, publiée sur un échantillon qui ne l'autorisait pas.
 *
 * Test purement unitaire : aucune base.
 *
 * Lancement : dev/test package=quotation file=Boundaries
 */
class BoundariesTest extends \Test {

	/**
	 * Le calcul vit dans des méthodes privées : ce sont elles qui décident, et les
	 * éprouver par leur seul appelant demanderait une base entière.
	 */
	private function call(string $method, array $arguments) {

		$reflection = new \ReflectionMethod(ReferenceLib::class, $method);

		return $reflection->invokeArgs(NULL, $arguments);

	}

	/**
	 * Aucune source : le mélange rend NULL, et l'appelant écarte la ligne.
	 *
	 * Rendre 0 serait le pire des résultats — un prix nul est un prix, il
	 * s'afficherait et il fausserait toutes les moyennes qui le liraient.
	 */
	public function testBlendedReturnsNullWhenNothingIsUsable(): void {

		$this->assertEquals(NULL, $this->call('getBlended', [[]]), 'aucune source');
		$this->assertEquals(NULL, $this->call('getBlended', [[[NULL, 0], [NULL, 0]]]), 'deux sources vides');
		$this->assertEquals(NULL, $this->call('getBlended', [[[3.40, 0]]]), 'un prix sans structure derrière ne compte pas');
		$this->assertEquals(NULL, $this->call('getBlended', [[[3.40, -2]]]), 'un effectif négatif non plus');

	}

	/**
	 * Une source unique passe telle quelle : le mélange ne doit pas la déformer.
	 */
	public function testBlendedKeepsASingleSourceIntact(): void {

		$this->assertEquals(3.40, $this->call('getBlended', [[[3.40, 12]]]));
		$this->assertEquals(3.40, $this->call('getBlended', [[[3.40, 12], [NULL, 8]]]), 'l\'autre source absente ne pèse pas');

	}

	/**
	 * La pondération suit les effectifs, et c'est tout l'objet du mélange : une
	 * source portée par trois fermes ne pèse pas comme une portée par deux cents.
	 *
	 * C'est la correction du poireau : la moyenne simple d'avant le publiait à
	 * 4,86 € quand le relevé externe donnait 3,50 €.
	 */
	public function testBlendedFollowsTheStructureCounts(): void {

		$price = $this->call('getBlended', [[[10.0, 1], [2.0, 99]]]);

		$this->assertTrue($price < 2.1, 'la source nombreuse commande, le prix rendu vaut '.$price);

		// Et à effectifs égaux, on retombe sur la moyenne simple.
		$this->assertEquals(6.0, $this->call('getBlended', [[[10.0, 50], [2.0, 50]]]));

	}

	/**
	 * Une série d'une seule valeur : les déciles se confondent avec elle, et la
	 * moyenne écrêtée la rend inchangée. Sans ce comportement, une cotation à un
	 * seul répondant rendrait NULL et disparaîtrait au lieu d'être écartée par le
	 * seuil, qui est le bon endroit pour la refuser.
	 */
	public function testTrimmedMeanOnASingleValue(): void {

		[$price, $median, $low, $high] = $this->call('getTrimmedMean', [[4.20]]);

		$this->assertEquals(4.20, $price);
		$this->assertEquals(4.20, $median);
		$this->assertEquals(4.20, $low);
		$this->assertEquals(4.20, $high);

	}

	/**
	 * Deux valeurs identiques : les déciles ne coupent rien et la fourchette est
	 * plate. Une fourchette plate n'est pas une anomalie, c'est un accord.
	 */
	public function testTrimmedMeanOnIdenticalValues(): void {

		[$price, , $low, $high] = $this->call('getTrimmedMean', [[3.0, 3.0, 3.0, 3.0]]);

		$this->assertEquals(3.0, $price);
		$this->assertEquals($low, $high, 'la fourchette est plate');

	}

	/**
	 * Le prix constaté sur une série vide rend NULL et une quantité nulle, jamais
	 * une division par zéro.
	 */
	public function testObservedOnEmptySeries(): void {

		[$price, $quantity] = $this->call('getObserved', [[]]);

		$this->assertEquals(NULL, $price);
		$this->assertEquals(0.0, $quantity);

	}

	/**
	 * Des volumes nuls ou négatifs ne peuvent pas porter un prix : la fonction rend
	 * NULL plutôt que de diviser par zéro.
	 */
	public function testObservedIgnoresEmptyVolumes(): void {

		[$price, $quantity] = $this->call('getObserved', [[[3.0, 0.0], [4.0, 0.0]]]);

		$this->assertEquals(NULL, $price, 'aucun volume, aucun prix');
		$this->assertEquals(0.0, $quantity);

	}

	/**
	 * Le prix constaté est pondéré par les volumes : mille kilos ne valent pas un
	 * kilo. C'est ce qui le distingue du déclaré, où chaque ferme a une voix.
	 */
	public function testObservedIsWeightedByVolume(): void {

		[$price] = $this->call('getObserved', [[[2.0, 1000.0], [10.0, 1.0]]]);

		$this->assertTrue($price < 2.1, 'le gros volume commande, le prix rendu vaut '.$price);

	}

	/**
	 * Le prévisionnel ne porte jamais seul, et son poids décroît à mesure que les
	 * vraies sources se remplissent.
	 */
	public function testForecastNeverCarriesAlone(): void {

		$maximum = $this->call('getForecastWeight', [0, ReferenceLib::MIN_FORECASTS, 3.0, 3.0]);

		$this->assertTrue($maximum <= QuotationSetting::FORECAST_MAX_WEIGHT, 'plafonné à la moitié');
		$this->assertTrue($maximum > 0, 'mais il pèse quand le panel est vide');

		// Au seuil, il ne pèse plus rien du tout.
		$this->assertEquals(0.0, $this->call('getForecastWeight', [QuotationSetting::FORECAST_THRESHOLD, ReferenceLib::MIN_FORECASTS, 3.0, 3.0]));
		$this->assertEquals(0.0, $this->call('getForecastWeight', [QuotationSetting::FORECAST_THRESHOLD + 50, ReferenceLib::MIN_FORECASTS, 3.0, 3.0]));

		// Et il ne pèse pas davantage quand il n'existe pas.
		$this->assertEquals(0.0, $this->call('getForecastWeight', [0, ReferenceLib::MIN_FORECASTS, NULL, 3.0]), 'pas de prévisionnel, pas de poids');
		$this->assertEquals(0.0, $this->call('getForecastWeight', [0, ReferenceLib::MIN_FORECASTS - 1, 3.0, 3.0]), 'sous MIN_FORECASTS prévisionnels, pas de poids');

	}

	/**
	 * Le poids du prévisionnel décroît de façon monotone : sans cette propriété, un
	 * panel qui grossit pourrait faire remonter la part du prévisionnel, ce qui
	 * serait exactement l'inverse de son rôle.
	 */
	public function testForecastWeightDecreasesWithTheSample(): void {

		$precedent = 1.0;

		foreach(range(0, QuotationSetting::FORECAST_THRESHOLD) as $structures) {

			$poids = $this->call('getForecastWeight', [$structures, ReferenceLib::MIN_FORECASTS, 3.0, 3.0]);

			$this->assertTrue($poids <= $precedent, $structures.' structures : le poids ne remonte pas');

			$precedent = $poids;

		}

	}

	/**
	 * Le seuil de publication dépend du niveau, et le national est le plus exigeant.
	 *
	 * L'inverser publierait des prix départementaux sur cinq fermes tout en taisant
	 * le national, ce qu'aucun écran ne signalerait.
	 */
	public function testPublicationThresholdIsStricterAtCountryLevel(): void {

		$pays = $this->call('getMinimum', [Reference::COUNTRY, 'FR']);
		$region = $this->call('getMinimum', [Reference::REGION, 'RHA']);
		$departement = $this->call('getMinimum', [Reference::DEPARTMENT, '63']);

		$this->assertTrue($pays > $region, 'le national exige plus que la région');
		$this->assertEquals($region, $departement, 'région et département partagent le même seuil');
		$this->assertTrue($region >= 3, 'jamais moins de trois avis');

	}

	/**
	 * ⚠️ Le réglage d'un groupe voyage en pourcentage entier, sans conversion.
	 *
	 * C'est ce qui garantit qu'un groupe réglé comme la mercuriale générale calcule bit
	 * pour bit comme elle : dès qu'une part est convertie en fraction puis retranchée de 1,
	 * elle cesse d'être égale à la constante d'en face — `1 - 0.90` vaut
	 * `0.09999999999999997780` là où `0.10` vaut `0.10000000000000000555`.
	 */
	public function testCommunityTrimmingTravelsAsWholePercentages(): void {

		$eCommunity = new \structure\Community([
			'quotationTrimLow' => 20,
			'quotationTrimHigh' => 20,
			'quotationRatioHigh' => 2.5,
			'quotationRatioLow' => 4.0,
		]);

		[$shareLow, $shareHigh, $ratioHigh, $ratioLow] = $this->call('getTrimmingByCommunity', [$eCommunity]);

		$this->assertEquals(20, $shareLow, 'la part basse sort telle qu\'elle est saisie');
		$this->assertEquals(20, $shareHigh, 'la part haute aussi, jamais retranchée de cent');
		$this->assertTrue(is_int($shareLow) and is_int($shareHigh), 'et en entier, pas en fraction');

		$this->assertEquals(2.5, $ratioHigh, 'les facteurs passent en flottant');
		$this->assertEquals(4.0, $ratioLow);

		// Un groupe réglé comme la mercuriale générale rend exactement ses constantes.
		$general = $this->call('getTrimmingByCommunity', [new \structure\Community([
			'quotationTrimLow' => QuotationSetting::TRIM_SHARE_LOW,
			'quotationTrimHigh' => QuotationSetting::TRIM_SHARE_HIGH,
			'quotationRatioHigh' => NULL,
			'quotationRatioLow' => NULL,
		])]);

		$this->assertEquals([QuotationSetting::TRIM_SHARE_LOW, QuotationSetting::TRIM_SHARE_HIGH, NULL, NULL], $general, 'même réglage, mêmes valeurs');

	}

	/**
	 * La conversion de la part en rang, dans la moyenne écrêtée.
	 *
	 * `percentile()` attend un rang : la part haute se retranche de cent **en entier**,
	 * jamais de un en flottant. Aux deux bornes du schéma, les rangs restent ordonnés.
	 */
	public function testTrimmedMeanTurnsSharesIntoOrderedRanks(): void {

		// Onze valeurs de 0 à 10 : le rang se lit directement sur la valeur rendue.
		$prices = range(0.0, 10.0);

		[, , $low, $high] = $this->call('getTrimmedMean', [$prices, 10, 10]);

		$this->assertEquals(1.0, $low, '10 % écartés en bas : rang 0,10 sur onze valeurs');
		$this->assertEquals(9.0, $high, '10 % écartés en haut : rang 0,90, et non 0,8999…');

		// Le même réglage écrit comme la mercuriale générale, sans argument.
		[, , $defautLow, $defautHigh] = $this->call('getTrimmedMean', [$prices]);

		$this->assertEquals($low, $defautLow, 'les défauts sont ceux du général');
		$this->assertEquals($high, $defautHigh);

		[, , $noneLow, $noneHigh] = $this->call('getTrimmedMean', [$prices, 0, 0]);

		$this->assertEquals(0.0, $noneLow, 'aucun écrêtage : la série entière');
		$this->assertEquals(10.0, $noneHigh);

		// À la borne du schéma, les deux rangs se rejoignent sur la médiane sans jamais la
		// dépasser : la série retenue se réduit à une valeur, et la moyenne écrêtée la rend
		// telle quelle plutôt que de diviser par zéro.
		[$tight, , $tightLow, $tightHigh] = $this->call('getTrimmedMean', [$prices, 49, 49]);

		$this->assertTrue($tightLow <= $tightHigh, 'les deux rangs ne se croisent pas');
		$this->assertEquals(5.0, $tight, 'et le prix rendu est celui du coeur de la série');

	}

	/**
	 * Hors d'un groupe, le calcul prend les constantes : la mercuriale générale n'a pas
	 * d'écran d'administration, et un niveau qui irait chercher un réglage en base
	 * lirait celui d'une structure au hasard portant le même numéro de zone.
	 */
	public function testTrimmingFallsBackToGeneralSettingsOutsideACommunity(): void {

		$attendu = [QuotationSetting::TRIM_SHARE_LOW, QuotationSetting::TRIM_SHARE_HIGH, QuotationSetting::RATIO_HIGH, QuotationSetting::RATIO_LOW];

		$this->assertEquals($attendu, $this->call('getTrimming', [Reference::COUNTRY, 'FR']), 'le national');
		$this->assertEquals($attendu, $this->call('getTrimming', [Reference::REGION, 'RHA']), 'la région');
		$this->assertEquals($attendu, $this->call('getTrimming', [Reference::DEPARTMENT, '63']), 'le département');

	}

	/**
	 * Le prévisionnel traverse le même filtre que le déclaré, dans `push()` et non
	 * seulement dans les fonctions qu'il appelle.
	 *
	 * C'est la branche que `trimForecasts()` abandonne sous MIN_FORECASTS, donc la seule
	 * où le ratio décide encore de quelque chose sur un prévisionnel.
	 */
	public function testForecastBranchGoesThroughTheSameFilter(): void {

		$publier = function(array $forecast): ?float {

			$cReference = new \Collection();
			$stats = ['farms' => 0, 'rows' => 0, 'dropped' => 0, 'declaredOnly' => 0, 'observedOnly' => 0, 'both' => 0];

			// Assez de structures déclarantes pour publier au national, et un prévisionnel
			// assez fourni pour peser : c'est getForecastWeight() qui décide du reste.
			$values = array_fill(0, 40, 10.0);

			$bucket = [
				'structures' => array_fill(1, 40, TRUE),
				'productStructures' => 40,
				'forecastStructures' => count($forecast),
				'forecast' => $forecast,
			];

			$arguments = [$cReference, &$stats, '2026-09-10', '1|private|country|FR|all', $values, $bucket];

			new \ReflectionMethod(ReferenceLib::class, 'push')->invokeArgs(NULL, $arguments);

			return $cReference->empty() ? NULL : (float)$cReference->first()['forecastPrice'];

		};

		// Cinq prévisionnels, dont un au décuple : bien sous MIN_FORECASTS, donc
		// trimForecasts() a renoncé en amont, et à cinq valeurs les déciles ne coupent rien.
		$aberrant = array_merge(array_fill(0, 4, 2.0), [20.0]);

		// Le contrôle qui prouve que la mesure sait distinguer, **avant** de conclure :
		// sans le facteur, la moyenne écrêtée porte encore l'aberration.
		[$sansFiltre] = $this->call('getTrimmedMean', [$aberrant]);

		$this->assertEquals(5.6, $sansFiltre, 'l\'écrêtage seul la laisse passer');

		$this->assertEquals(2.0, $publier($aberrant), 'le prévisionnel au décuple est écarté avant la moyenne');

		// Et un prévisionnel simplement haut reste : le filtre ne vise que les fautes.
		$this->assertEquals(2.4, $publier(array_merge(array_fill(0, 4, 2.0), [4.0])), 'un prévisionnel simplement haut reste');

	}

	/**
	 * ⚠️ Les deux bords de l'axe se dérivent de la même part, **en division entière**.
	 *
	 * C'est le contrat que la régression a rompu : les deux index venaient d'un seul
	 * `floor($total * 0.1)`, les recalculer chacun de son côté sur une fraction les fait
	 * diverger dès que la taille est un multiple de dix, `1 - 0.90` ne valant pas `0.10`.
	 * Mesuré alors : 169 axes déplacés sur 5 017 séries à réglage inchangé. Rien d'autre ne
	 * retient ce calcul.
	 *
	 * ⚠️ **Ce cas n'éprouve que des séries à bande large**, et il ne peut pas éprouver
	 * autre chose : au-delà de l'index, `getBins()` arrondit sa borne basse au x,x5
	 * supérieur et plancherise la largeur de classe à dix centimes, si bien qu'une bande
	 * plus étroite que dix centimes est dépassée par une seule classe. Le cas suivant pose
	 * cette limite ; ici on vérifie l'index, pas la mise en forme.
	 */
	public function testHistogramBoundsComeFromTheSameShare(): void {

		// Les tailles multiples de dix sont exactement celles qui divergeaient. Une série
		// de un à N : la valeur donne l'index, et la bande dépasse largement le plancher.
		foreach([10, 20, 30, 40, 70, 100, 33, 47] as $total) {

			foreach([[QuotationSetting::TRIM_SHARE_LOW, QuotationSetting::TRIM_SHARE_HIGH], [20, 20], [0, 0], [5, 30]] as [$shareLow, $shareHigh]) {

				$prices = range(1.0, (float)$total);
				$bins = \quotation\ChartLib::getBins($prices, $shareLow, $shareHigh);

				if($bins === NULL) {
					continue;
				}

				$cas = $total.' valeurs à '.$shareLow.' / '.$shareHigh;

				$borneBasse = $prices[intdiv($total * $shareLow, 100)];
				$borneHaute = $prices[$total - 1 - intdiv($total * $shareHigh, 100)];

				$this->assertTrue($bins['low'] >= $borneBasse, $cas.' : l\'axe part du prix que la part basse désigne ('.$bins['low'].' contre '.$borneBasse.')');
				$this->assertTrue($bins['high'] <= $borneHaute, $cas.' : et s\'arrête à celui que la part haute désigne ('.$bins['high'].' contre '.$borneHaute.')');

			}

		}

		// Le contrôle qui prouve que le cas sait trouver : resserrer les parts resserre
		// l'axe. S'il ne bougeait pas, c'est que le réglage ne serait pas lu du tout.
		$prices = range(1.0, 20.0);

		$large = \quotation\ChartLib::getBins($prices, 10, 10);
		$serre = \quotation\ChartLib::getBins($prices, 20, 20);

		$this->assertTrue($serre['low'] > $large['low'], 'à 20 %, l\'axe démarre plus haut');
		$this->assertTrue($serre['high'] < $large['high'], 'et s\'arrête plus bas');

	}

	/**
	 * ⚠️ La limite que le cas précédent ne peut pas franchir, posée ici pour qu'elle ne se
	 * redécouvre pas en production.
	 *
	 * `getBins()` plancherise la largeur de classe à dix centimes — une classe plus fine ne
	 * se lit pas —, si bien qu'une série resserrée sur moins de dix centimes voit son axe
	 * dépasser la bande écrêtée. Mesuré sur l'arrêté servi : 3 séries sur 2 493 à 10 / 10,
	 * mais 170 sur 205 à 49 / 49, jusqu'à neuf centimes de débordement. Ce n'est pas une
	 * régression du lot — à 10 / 10 le calcul reproduit l'ancien bit pour bit — mais le lot
	 * rend atteignables des réglages où le cas cesse d'être rare, le schéma allant jusqu'à
	 * 49 % de chaque côté.
	 */
	public function testNarrowSeriesOverflowTheAxisByTheWidthFloor(): void {

		// Vingt-six voix entre 2,80 et 2,86 : le cas réel qui a servi à la mesure.
		$prices = [];

		for($index = 0; $index < 26; $index++) {
			$prices[] = round(2.80 + ($index % 7) * 0.01, 2);
		}

		sort($prices);

		$bins = \quotation\ChartLib::getBins($prices, 10, 10);

		$this->assertTrue($bins !== NULL, 'l\'axe existe malgré la bande étroite');

		$borneHaute = $prices[count($prices) - 1 - intdiv(count($prices) * 10, 100)];

		// L'assertion dit ce qui **est**, pas ce qu'on voudrait : l'axe déborde, d'au plus
		// une classe. Le jour où le plancher de largeur change, ce cas rougit et c'est le
		// signal qu'on veut.
		$this->assertTrue($bins['high'] > $borneHaute, 'la bande étroite fait déborder l\'axe');
		$this->assertTrue($bins['high'] - $borneHaute <= $bins['width'], 'et jamais de plus d\'une classe');

	}

}
?>