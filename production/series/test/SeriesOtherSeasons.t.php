<?php
namespace series;
/**
 * Les autres saisons d'une espèce sur Séries : ses séries de la saison d'avant et de celle d'après, et elles seules,
 * rangées par espèce puis par saison en une lecture, avec ce que lit leur frise, et la ligne que Séries range autour
 * des siennes.
 *
 * Le décor est monté dans la transaction du cas (`SeriesFixtureTest`).
 *
 * Lancement : dev/test package=series file=SeriesOtherSeasons
 */
class SeriesOtherSeasonsTest extends SeriesFixtureTest {

	public function testForAreaOthers(): void {

		$season = $this->getSeason();
		$ePlant = $this->createPlant();
		$ePlantOther = $this->createPlant();

		$eCultivationBefore = $this->createCultivationIn($season - 1, $ePlant, 'avant');
		$eCultivationAfter = $this->createCultivationIn($season + 1, $ePlant, 'après');

		$this->createCultivationIn($season, $ePlant, 'affichée');
		$this->createCultivationIn($season + 2, $ePlant, 'deux ans après');
		$this->createCultivationIn($season - 1, $ePlantOther, 'autre espèce');

		// Compté à la main : le résultat de cet appel sert aux assertions suivantes
		$count = \Database::getQueryCount();
		$cccCultivationOther = CultivationLib::getForAreaOthers($this->eStructure, $season, [$ePlant['id'], $ePlantOther['id']]);
		$queries = \Database::getQueryCount() - $count;

		// Une lecture déléguée sur une liste vide ne part pas (framework/core/Module.php:2855) : le compte varie avec les
		// cultures trouvées, mais deux espèces ne coûtent jamais le double d'une seule
		$queriesOne = $this->countQueries(fn() => CultivationLib::getForAreaOthers($this->eStructure, $season, [$ePlant['id']]));
		$this->assertTrue($queries < 2 * $queriesOne, 'une lecture pour toutes les espèces, pas une par espèce ('.$queries.' requêtes pour deux, '.$queriesOne.' pour une)');

		$this->assertEquals([$ePlant['id'], $ePlantOther['id']], $cccCultivationOther->getKeys(), 'chaque espèce demandée');

		$cCultivationOther = $cccCultivationOther[$ePlant['id']];

		$this->assertEquals([$season - 1, $season + 1], $cCultivationOther->getKeys(), 'la saison d\'avant et celle d\'après, ni la saison affichée ni celle d\'ensuite');
		$this->assertEquals([$eCultivationBefore['id']], $cCultivationOther[$season - 1]->getColumn('id'), 'la saison d\'avant de l\'espèce, sans l\'autre espèce');
		$this->assertEquals([$eCultivationAfter['id']], $cCultivationOther[$season + 1]->getColumn('id'), 'la saison d\'après de l\'espèce');
		$this->assertTrue($cCultivationOther[$season - 1]->first()['cTask'] instanceof \Collection, 'les interventions de la frise');

		$this->assertTrue($cccCultivationOther[$ePlantOther['id']][$season + 1]->empty(), 'une espèce sans série dans une saison n\'y a rien');
		$this->assertTrue(CultivationLib::getForAreaOthers($this->eStructure, $season, [])->empty(), 'sans espèce, rien à lire');

		// La ligne rangée autour des séries de l'espèce : sa saison, ni case ni recherche
		\work\ActionLib::getMainByStructure($this->eStructure);
		PlaceUi::setContinuous(TRUE);

		// Une récolte prévue lui donne une étendue
		$cCultivationOther[$season - 1]->first()['harvestWeeksExpected'] = [($season - 1).'-W20'];

		$html = new CultivationUi()->getOthers($this->eStructure, $season, $cCultivationOther[$season - 1]);

		$this->assertEquals(1, substr_count($html, 'data-series-plan-other="'.($season - 1).'"'), 'une ligne par série, marquée de sa saison');
		$this->assertFalse(str_contains($html, 'data-search-'), 'le filtre de la page ne la cherche pas');
		$this->assertFalse(str_contains($html, '<input'), 'ni case ni loupe');
		$this->assertEquals(1, substr_count($html, 'data-series-plan-first="'), 'son étendue, par laquelle la fenêtre de la barre des années la masque');

		// Les colonnes de chiffres que la console allume, comme sur les séries de la saison, et elles seules
		$columns = $this->eStructure->getSeriesColumns();

		foreach([\structure\Member::LENGTH, \structure\Member::AREA, \structure\Member::HARVESTED, \structure\Member::TOTAL, \structure\Member::YIELD, \structure\Member::YIELD_EXPECTED, \structure\Member::SALES, \structure\Member::WORKED] as $column) {
			$this->assertEquals(in_array($column, $columns) ? 1 : 0, substr_count($html, 'data-series-plan-setting="'.$column.'"'), 'la colonne '.$column.' est rendue si la console l\'allume');
		}

	}

	/**
	 * Une culture de l'espèce dans une série de la saison voulue. `createCultivation()` pose la culture dans la saison
	 * courante, que l'écran prend sur sa série : sa saison se recopie ici sur celle de la série, par le modèle parce que
	 * `CultivationLib::update()` ne la reçoit d'aucun formulaire, et que `build()` n'a rien à en vérifier.
	 */
	private function createCultivationIn(int $season, \plant\Plant $ePlant, string $name): Cultivation {

		$eCultivation = $this->createCultivation($this->createSeries('Série '.$name.' '.$season, $season), $ePlant);

		Cultivation::model()->update($eCultivation, ['season' => $season]);
		$eCultivation['season'] = $season;

		return $eCultivation;

	}

}
?>
