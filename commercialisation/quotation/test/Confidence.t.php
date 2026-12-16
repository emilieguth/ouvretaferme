<?php
namespace quotation;

/**
 * L'indice de confiance d'une cotation : son calcul (`ReferenceLib`), sa
 * traduction en trois niveaux (`QuotationSetting`) et la norme d'une page
 * (`ResultLib::getConfidenceNorm()`).
 *
 * Test purement unitaire : aucune base. Les deux fonctions de calcul sont privées
 * et atteintes par réflexion — voir Aggregation pour la raison.
 *
 * Lancement : dev/test package=quotation file=Confidence
 */
class ConfidenceTest extends \Test {

	private function confidence(int $productStructures, int $itemStructures, int $structures, ?int $productAge, float $forecastWeight): int {

		$reflection = new \ReflectionMethod(ReferenceLib::class, 'getConfidence');

		return $reflection->invokeArgs(NULL, [$productStructures, $itemStructures, $structures, $productAge, $forecastWeight]);

	}

	private function forecastWeight(int $structures, ?float $forecastPrice, ?float $price, int $forecastStructures = ReferenceLib::MIN_FORECASTS): float {

		$reflection = new \ReflectionMethod(ReferenceLib::class, 'getForecastWeight');

		return $reflection->invokeArgs(NULL, [$structures, $forecastStructures, $forecastPrice, $price]);

	}

	/**
	 * L'échelle part du seuil de publication : une cotation qui vient tout juste
	 * d'exister ne peut pas être « bien étayée ».
	 */
	public function testConfidenceStartsAtThePublicationThreshold(): void {

		$atThreshold = $this->confidence(3, 3, ReferenceLib::MINIMUM, NULL, 0.0);

		$this->assertEquals(35, $atThreshold, 'au seuil, la taille du panel n\'apporte rien');

		// En dessous, la formule ne devient pas négative : `max(0.0, …)` tient le
		// plancher. Le cas ne devrait pas se produire — la ligne n'est pas publiée —,
		// mais une agrégation de groupe peut abaisser le minimum.
		$this->assertEquals(35, $this->confidence(3, 3, 2, NULL, 0.0), 'sous le seuil, pas de score négatif');

	}

	/**
	 * Le panel fait monter le score, sans jamais l'emballer : la fonction est
	 * concave, cent structures ne valent pas vingt fois cinq.
	 */
	public function testConfidenceGrowsWithThePanel(): void {

		$small = $this->confidence(3, 3, 10, NULL, 0.0);
		$medium = $this->confidence(3, 3, 50, NULL, 0.0);
		$large = $this->confidence(3, 3, 200, NULL, 0.0);

		$this->assertTrue($small < $medium, 'dix structures valent moins que cinquante');
		$this->assertTrue($medium < $large, 'cinquante valent moins que deux cents');
		$this->assertTrue($large <= 100, 'le score reste borné à 100');

		// Concavité : le gain de 10 → 50 est plus grand que celui de 50 → 200, alors
		// même que l'écart d'effectif est quatre fois moindre.
		$this->assertTrue(($medium - $small) > ($large - $medium), 'les rendements décroissent');

	}

	/**
	 * Le plafond dit d'où vient le prix : sans produit **et** sans ligne de vente,
	 * la cotation ne peut pas dépasser 70, quel que soit le panel.
	 */
	public function testCeilingDependsOnHavingBothSources(): void {

		$both = $this->confidence(5, 5, 500, NULL, 0.0);
		$noItems = $this->confidence(5, 0, 500, NULL, 0.0);
		$noProducts = $this->confidence(0, 5, 500, NULL, 0.0);

		$this->assertTrue($both > 90, 'deux sources concordantes sur un panel fourni : proche du plafond');
		$this->assertTrue($noItems <= 70, 'sans ligne de vente, plafond à 70');
		$this->assertTrue($noProducts <= 70, 'sans produit rattaché, plafond à 70');

		// Le plafond n'est atteint qu'asymptotiquement : 500 structures donnent 97, et
		// c'est voulu — 100 doit rester hors de portée d'un panel réel.
		$this->assertEquals(100, $this->confidence(5, 5, 1000000, NULL, 0.0), 'le plafond est une limite, pas un palier');

	}

	/**
	 * L'ancienneté et le prévisionnel retranchent des points, et le plancher les
	 * arrête : un indice ne descend jamais sous CONFIDENCE_FLOOR, sans quoi il
	 * afficherait un zéro qui se lirait comme une absence de donnée.
	 */
	public function testConfidenceIsFlooredWhenEverythingPenalizes(): void {

		$validity = QuotationSetting::VALIDITY_MONTHS * 30;

		$worst = $this->confidence(0, 1, ReferenceLib::MINIMUM, $validity, QuotationSetting::FORECAST_MAX_WEIGHT);

		$this->assertEquals(QuotationSetting::CONFIDENCE_FLOOR, $worst, 'le plancher retient le score');

		// L'ancienneté est bornée à la validité : au-delà, elle ne retire pas davantage.
		$this->assertEquals(
			$this->confidence(5, 5, 500, $validity, 0.0),
			$this->confidence(5, 5, 500, $validity * 10, 0.0),
			'passé la validité, un prix ne vieillit plus'
		);

		$this->assertTrue(
			$this->confidence(5, 5, 500, 0, 0.0) > $this->confidence(5, 5, 500, $validity, 0.0),
			'un prix frais vaut mieux qu\'un prix en fin de validité'
		);

		// Une borne fixe plus courte que la validité rendrait ces deux indices égaux.
		$this->assertTrue(
			$this->confidence(5, 5, 500, intdiv($validity, 2), 0.0) > $this->confidence(5, 5, 500, $validity, 0.0),
			'l\'ancienneté retire des points jusqu\'au bout de la validité'
		);

	}

	/**
	 * Le prévisionnel ne pèse que quand les sources réelles manquent, et sa montée
	 * est continue : une marche brutale au seuil ferait sauter le prix publié d'un
	 * jour à l'autre sans que le marché ait bougé.
	 */
	public function testForecastWeightFadesAsRealSourcesArrive(): void {

		$this->assertEquals(0.0, $this->forecastWeight(QuotationSetting::FORECAST_THRESHOLD, 3.0, 3.0), 'au seuil, le prévisionnel ne pèse plus');
		$this->assertEquals(0.0, $this->forecastWeight(100, 3.0, 3.0), 'au-delà non plus');

		$this->assertEquals(QuotationSetting::FORECAST_MAX_WEIGHT, $this->forecastWeight(0, 3.0, 3.0), 'sans personne, il pèse son maximum');

		$half = $this->forecastWeight(intdiv(QuotationSetting::FORECAST_THRESHOLD, 2), 3.0, 3.0);

		$this->assertEquals(round(QuotationSetting::FORECAST_MAX_WEIGHT / 2, 4), $half, 'à mi-chemin, la moitié du poids');

		// Juste sous le seuil, le poids est déjà presque nul : c'est ce qui rend la
		// bascule imperceptible.
		$this->assertTrue($this->forecastWeight(QuotationSetting::FORECAST_THRESHOLD - 1, 3.0, 3.0) < 0.1);

	}

	/**
	 * Sans prix prévisionnel, ou sans prix réel à corriger, il n'y a rien à pondérer.
	 */
	public function testForecastWeightNeedsBothPrices(): void {

		$this->assertEquals(0.0, $this->forecastWeight(0, NULL, 3.0), 'pas de prévisionnel');
		$this->assertEquals(0.0, $this->forecastWeight(0, 3.0, NULL), 'pas de prix réel');
		$this->assertEquals(0.0, $this->forecastWeight(0, 3.0, 3.0, ReferenceLib::MIN_FORECASTS - 1), 'sous MIN_FORECASTS prévisionnels, pas de poids');

	}

	/**
	 * Les trois niveaux, aux bornes exactes. Ce sont elles qui décident de la marque
	 * affichée à côté du prix : un décalage d'un point change ce que le lecteur voit.
	 */
	public function testConfidenceLevelBoundaries(): void {

		$this->assertEquals(NULL, QuotationSetting::getConfidenceLevel(NULL), 'pas d\'indice, pas de niveau');

		$this->assertEquals(1, QuotationSetting::getConfidenceLevel(QuotationSetting::CONFIDENCE_FLOOR));
		$this->assertEquals(1, QuotationSetting::getConfidenceLevel(QuotationSetting::CONFIDENCE_LOW - 1));
		$this->assertEquals(2, QuotationSetting::getConfidenceLevel(QuotationSetting::CONFIDENCE_LOW), 'la borne basse appartient au niveau 2');
		$this->assertEquals(2, QuotationSetting::getConfidenceLevel(QuotationSetting::CONFIDENCE_HIGH - 1));
		$this->assertEquals(3, QuotationSetting::getConfidenceLevel(QuotationSetting::CONFIDENCE_HIGH), 'la borne haute appartient au niveau 3');
		$this->assertEquals(3, QuotationSetting::getConfidenceLevel(100));

	}

	private function quotation(?int $confidence): Quotation {

		return new Quotation([
			'resultPrivate' => ($confidence === NULL) ? NULL : ['price' => 3.0, 'confidence' => $confidence],
		]);

	}

	/**
	 * La norme d'une page : le niveau dominant, mais seulement s'il écrase les
	 * autres. C'est lui qui devient le silence — seules les cotations qui s'en
	 * écartent portent une marque.
	 */
	public function testNormNeedsADominantLevel(): void {

		$cQuotation = new \Collection();

		// Neuf cotations sur dix au niveau 1 : la norme est basse, et la page le dit.
		for($i = 0; $i < 9; $i++) {
			$cQuotation[] = $this->quotation(QuotationSetting::CONFIDENCE_FLOOR);
		}

		$cQuotation[] = $this->quotation(QuotationSetting::CONFIDENCE_HIGH);

		$this->assertEquals(1, ResultLib::getConfidenceNorm($cQuotation, Reference::PRIVATE), '90 % au même niveau : c\'est la norme');

	}

	/**
	 * Une page partagée entre deux niveaux n'a pas de norme : marquer la moitié des
	 * lignes ne dirait plus rien, et l'absence de marque ne voudrait plus dire
	 * « comme les autres ».
	 */
	public function testNoNormWhenLevelsAreMixed(): void {

		$cQuotation = new \Collection();

		for($i = 0; $i < 5; $i++) {
			$cQuotation[] = $this->quotation(QuotationSetting::CONFIDENCE_FLOOR);
			$cQuotation[] = $this->quotation(QuotationSetting::CONFIDENCE_HIGH);
		}

		$this->assertEquals(NULL, ResultLib::getConfidenceNorm($cQuotation, Reference::PRIVATE), 'moitié-moitié : aucune norme');

	}

	/**
	 * Le seuil de domination, à la cotation près : quatre cinquièmes exactement
	 * suffisent, un de moins ne suffit plus.
	 */
	public function testNormShareIsInclusive(): void {

		$exact = new \Collection();

		for($i = 0; $i < 8; $i++) {
			$exact[] = $this->quotation(QuotationSetting::CONFIDENCE_FLOOR);
		}

		for($i = 0; $i < 2; $i++) {
			$exact[] = $this->quotation(QuotationSetting::CONFIDENCE_HIGH);
		}

		$this->assertEquals(1, ResultLib::getConfidenceNorm($exact, Reference::PRIVATE), '80 % pile : la norme tient');

		$below = new \Collection();

		for($i = 0; $i < 7; $i++) {
			$below[] = $this->quotation(QuotationSetting::CONFIDENCE_FLOOR);
		}

		for($i = 0; $i < 3; $i++) {
			$below[] = $this->quotation(QuotationSetting::CONFIDENCE_HIGH);
		}

		$this->assertEquals(NULL, ResultLib::getConfidenceNorm($below, Reference::PRIVATE), '70 % : plus de norme');

	}

	/**
	 * Les cotations non publiées ne comptent ni au numérateur ni au dénominateur :
	 * les compter ferait tomber la norme d'une page dont toutes les lignes publiées
	 * sont pourtant du même niveau.
	 */
	public function testUnpublishedQuotationsAreIgnored(): void {

		$cQuotation = new \Collection();

		for($i = 0; $i < 3; $i++) {
			$cQuotation[] = $this->quotation(QuotationSetting::CONFIDENCE_FLOOR);
		}

		for($i = 0; $i < 30; $i++) {
			$cQuotation[] = $this->quotation(NULL);
		}

		$this->assertEquals(1, ResultLib::getConfidenceNorm($cQuotation, Reference::PRIVATE), 'trois publiées au même niveau font la norme');

		$this->assertEquals(NULL, ResultLib::getConfidenceNorm(new \Collection(), Reference::PRIVATE), 'aucune cotation, aucune norme');

	}

}
?>
