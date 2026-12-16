<?php
namespace series;

/**
 * Le nom que la fenêtre Dupliquer propose pour la première copie, et qu'elle poste tel quel en `name[série][0]`, sans
 * que le Lib le récrive : celui de la série, sans suffixe, quelle que soit la saison choisie
 * (`SeriesUi::getDuplicateName()`). Un nom qui porte @copy y reçoit le rang de la copie. La reprise des séries annuelles
 * ouvre la même fenêtre sur plusieurs séries, la saison suivante choisie d'avance : chaque copie y a aussi son champ de
 * nom, qu'on peut changer (décidé le 2026-12-16).
 * seriesDuplicate.js écrit le nom des copies ajoutées d'après `data-name`.
 *
 * Lancement : dev/test package=series file=DuplicateName
 */
class DuplicateNameTest extends \planning\HarvestFixtureTest {

	/** Une série et sa culture, sans quoi la fenêtre n'a pas de frise à dessiner. */
	private function createSeriesCultivated(string $name): Series {

		$eSeries = $this->createSeries($name);
		$this->createCultivation($eSeries);

		return $eSeries;

	}

	/** Les noms postés pour la première copie, par série, tels que la fenêtre les écrit sur `$season`. */
	private function getNames(array $series, ?int $season): array {

		$input = [
			'structure' => $this->eStructure['id'],
			'ids' => array_map(fn(Series $eSeries) => $eSeries['id'], $series),
		];

		if($season !== NULL) {
			$input['season'] = $season;
		}

		$action = $this->executePage('series/series:duplicate', $input, 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la route ouvre la fenêtre') === FALSE) {
			return [];
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$html = new SeriesUi()->duplicate($data->eStructure, $data->c, $data->cTaskMetadata, $data->hasPlaces, $data->ccCultivation, $data->weekMonths, $data->weekWindow, $data->copiesMax, $data->season)->body;

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

		$names = [];

		foreach($series as $eSeries) {

			$row = $document->querySelector('.series-duplicate-series[data-series="'.$eSeries['id'].'"]');
			$field = $document->querySelector('[name="name['.$eSeries['id'].'][0]"]');

			$this->assertEquals('TEXTAREA', $field?->tagName, 'le nom de la copie de '.$eSeries['name'].' se change dans un champ');

			$names[$eSeries['name']] = [
				$field?->textContent,
				$row?->getAttribute('data-name'),
			];

		}

		return $names;

	}

	public function testOne(): void {

		$season = $this->getSeason();
		$eSeries = $this->createSeriesCultivated('Ail L109');

		$this->assertEquals(['Ail L109' => ['Ail L109', 'Ail L109']], $this->getNames([$eSeries], NULL), 'dans la saison de la série, la copie garde le nom de la série');
		$this->assertEquals(['Ail L109' => ['Ail L109', 'Ail L109']], $this->getNames([$eSeries], $season + 1), 'sur la saison suivante, la copie garde le nom de la série');

	}

	public function testImportAnnual(): void {

		$season = $this->getSeason();
		$eSeriesGarlic = $this->createSeriesCultivated('Ail L109');
		$eSeriesLeek = $this->createSeriesCultivated('Poireau L109');

		$expected = [
			'Ail L109' => ['Ail L109', 'Ail L109'],
			'Poireau L109' => ['Poireau L109', 'Poireau L109'],
		];

		$this->assertEquals($expected, $this->getNames([$eSeriesGarlic, $eSeriesLeek], $season + 1), 'la reprise sur la saison suivante garde le nom de chaque série');
		$this->assertEquals($expected, $this->getNames([$eSeriesGarlic, $eSeriesLeek], $season), 'plusieurs séries dupliquées dans leur saison gardent leur nom');

	}

	/** Le nom que la série porte, @copy compris, où la première copie écrit son rang. */
	public function testNameWithCopy(): void {

		$season = $this->getSeason();
		$eSeries = $this->createSeriesCultivated('Carotte @copy L109');

		$this->assertEquals(['Carotte @copy L109' => ['Carotte 1 L109', 'Carotte @copy L109']], $this->getNames([$eSeries], $season), 'dans sa saison');
		$this->assertEquals(['Carotte @copy L109' => ['Carotte 1 L109', 'Carotte @copy L109']], $this->getNames([$eSeries], $season + 1), 'sur une autre saison');

	}

}
?>
