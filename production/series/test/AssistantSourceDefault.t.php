<?php
namespace series;

/**
 * La source que l'assistant du formulaire de série choisit sans qu'on y touche (`CultivationUi::getFriseSource()`) :
 * le palier d'altitude de la structure plutôt que son lieu, qui le croise avec le climat, parce qu'il réunit plus de
 * fermes (décidé le 2026-12-05). Les séries passées de la structure restent en tête. Aucun test ne touche la base.
 *
 * Lancement : dev/test package=series file=AssistantSourceDefault
 */
class AssistantSourceDefaultTest extends \Test {

	// La valeur de Calendar::CONTINENTAL écrite en clair : nommer une classe d'aggregate ferait de ce test un lecteur
	// des tables de la bibliothèque, qu'AnonymitySentinel demande de déclarer, alors qu'il ne lit aucune base
	private const CONTINENTAL = 'continental';

	// La valeur commande les durées que seriesWrite.js applique : c'est elle qu'on lit, pas le libellé. Chaque
	// lieu de la bibliothèque n'a besoin que d'exister pour que la liste se construise
	private function getSources(?string $climate, ?string $altitude, bool $history = FALSE): array {

		$durations = [
			'history' => $history ? [['week' => 15]] : [],
			'places' => ['place' => [], 'all' => []],
			'place' => ['climate' => $climate, 'altitude' => $altitude],
		];

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.new CultivationUi()->getFriseSource($durations), LIBXML_NOERROR);
		$xpath = new \DOMXPath($document);

		$values = fn(string $query) => array_map(fn(\DOMElement $node) => $node->getAttribute('data-series-write-source-value'), iterator_to_array($xpath->query($query)));

		return [
			'all' => $values('//a[@data-series-write-source-value]'),
			'selected' => $values('//a[@data-series-write-source-value][contains(concat(" ", @class, " "), " selected ")]'),
			'tile' => $xpath->query('//*[@data-series-write-source]')->item(0)->getAttribute('data-series-write-source'),
		];

	}

	public function testTheAltitudeOfTheStructureIsChosen(): void {

		$sources = $this->getSources(self::CONTINENTAL, '0-400');

		$this->assertEquals('altitude:0-400', $sources['tile'], 'le palier de la structure est la source de l\'assistant');
		$this->assertEquals(['altitude:0-400'], $sources['selected'], 'une seule entrée est choisie dans la liste');
		$this->assertEquals(['altitude:0-400', 'place'], array_slice($sources['all'], 0, 2), 'le palier vient avant le lieu, qui reste proposé : '.implode(', ', $sources['all']));
		$this->assertEquals(1, count(array_keys($sources['all'], 'altitude:0-400', TRUE)), 'le palier ne paraît qu\'une fois');
		$this->assertTrue(in_array('altitude:400-700', $sources['all'], TRUE), 'les autres paliers restent');

	}

	public function testThePlaceStaysWithoutAltitude(): void {

		$sources = $this->getSources(self::CONTINENTAL, NULL);

		$this->assertEquals('place', $sources['tile'], 'sans palier, le lieu reste la source');
		$this->assertEquals(4, count(array_filter($sources['all'], fn(string $value) => str_starts_with($value, 'altitude:'))), 'les quatre paliers restent dans leur section');

	}

	public function testThePlaceIsNotTheAltitudeTwice(): void {

		$sources = $this->getSources(NULL, '700-1000');

		$this->assertEquals('altitude:700-1000', $sources['tile'], 'le palier est choisi');
		$this->assertFalse(in_array('place', $sources['all'], TRUE), 'sans climat, le lieu ne redit pas le palier : '.implode(', ', $sources['all']));

	}

	public function testAllTheFarmsWithoutClimateNorAltitude(): void {

		$sources = $this->getSources(NULL, NULL);

		$this->assertEquals('all', $sources['tile'], 'sans climat ni palier, toutes les fermes sont la source');
		$this->assertFalse(in_array('place', $sources['all'], TRUE), 'le lieu ne se propose pas : '.implode(', ', $sources['all']));
		$this->assertEquals(1, count(array_keys($sources['all'], 'all', TRUE)), 'toutes les fermes ne paraissent qu\'une fois : '.implode(', ', $sources['all']));

		$sources = $this->getSources(NULL, NULL, history: TRUE);

		$this->assertEquals(['history', 'all'], array_slice($sources['all'], 0, 2), 'toutes les fermes suivent les séries passées, pour le repli de firstSource() : '.implode(', ', $sources['all']));

	}

	public function testTheHistoryStaysFirst(): void {

		$sources = $this->getSources(self::CONTINENTAL, '0-400', history: TRUE);

		$this->assertEquals('history', $sources['tile'], 'les séries passées de la structure restent la source');
		$this->assertEquals(['history', 'altitude:0-400', 'place'], array_slice($sources['all'], 0, 3), 'le palier les suit, avant le lieu, pour le repli de firstSource() : '.implode(', ', $sources['all']));

	}

}
?>
