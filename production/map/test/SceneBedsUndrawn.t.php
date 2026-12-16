<?php
namespace map;

/**
 * Le compte des planches non tracées que `SceneLib::load()` prépare aux deux pages de la scène du plan, `/plan-3d` et
 * `/series-3d` : chaque planche active de la saison absente des planches tracées (`bedsDrawn`), sans celles qui couvrent leur
 * jardin ou leur parcelle, qui n'ont rien à dessiner. Le bloc qui le dit s'affiche à partir de
 * `MapSetting::SCENE_BEDS_UNDRAWN_MIN` (`SceneUi::getBedsUndrawn()`).
 *
 * Le décor est celui de `series\SeriesFixtureTest`, monté dans la transaction de la méthode sur la structure
 * `FixtureLib::F1`, qui ne doit avoir aucune parcelle à elle : le compte porte sur toute la structure.
 *
 * Lancement : dev/test package=map file=SceneBedsUndrawn
 */
class SceneBedsUndrawnTest extends \series\SeriesFixtureTest {

	/**
	 * La base `structure_<id>` de la structure du décor, qui porte ses séries, s'ouvre sans être migrée, ce que ferait
	 * l'`init()` hérité.
	 */
	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.static::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

	}

	public function testThreshold(): void {

		if($this->assertDecorPresent(Zone::model()->whereStructure($this->eStructure)->count() === 0, 'la structure '.static::STRUCTURE.' sans parcelle à elle') === FALSE) {
			return;
		}

		$this->setClock($this->getSeason().'-06-15 10:00:00');

		$ePlot = $this->getPlot();

		// La planche tracée figure dans `bedsDrawn` et ne compte pas, la planche du jardin qui couvre la parcelle non plus
		$eBedDrawn = $this->createBed($ePlot);

		$eDraw = new Draw([
			'plot' => $ePlot,
			'season' => $this->getSeason(),
		]);

		$cDraw = new \Collection([
			$eBedDrawn['id'] => new Draw(['bed' => $eBedDrawn] + DrawLib::getCanonical([3.1, 45.6], 270, $eBedDrawn))
		]);

		// Sans build(), qui vérifierait la saison postée : c'est celle du cas
		DrawLib::createByBeds($eDraw, $cDraw);

		// Une planche qui couvre la parcelle sans couvrir de jardin, comme il en reste quelques-unes en base : `PlotLib::create()`
		// n'en pose plus, et sans build(), qui n'a pas de champ pour ces deux drapeaux
		$eBedZone = new Bed([
			'name' => NULL,
			'plot' => $ePlot,
			'plotFill' => FALSE,
			'zoneFill' => TRUE,
			'length' => 20,
			'width' => 80,
			'alleyWidth' => NULL,
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
			'status' => Bed::ACTIVE,
		]);

		BedLib::create($eBedZone);

		for($bed = 0; $bed < MapSetting::SCENE_BEDS_UNDRAWN_MIN - 1; $bed++) {
			$this->createBed($ePlot);
		}

		$data = $this->load();

		$this->assertEquals(TRUE, in_array($eBedDrawn['id'], array_column($data->scene['bedsDrawn'], 'bed')), 'témoin : la planche tracée sort tracée');
		$this->assertEquals(TRUE, array_filter($data->scene['beds'], fn(array $bed) => $bed['zoneFill'] or $bed['plotFill']) !== [], 'témoin : la planche qui couvre la parcelle sort');
		$this->assertEquals(MapSetting::SCENE_BEDS_UNDRAWN_MIN - 1, $data->bedsUndrawn, 'sous le seuil, chaque planche non tracée et aucune autre');
		$this->assertEquals('', new SceneUi()->getBedsUndrawn($this->eStructure, $this->getSeason(), $data->bedsUndrawn), 'sous le seuil, pas de bloc');

		$this->createBed($ePlot);

		$data = $this->load();

		$this->assertEquals(MapSetting::SCENE_BEDS_UNDRAWN_MIN, $data->bedsUndrawn, 'au seuil');
		$this->assertEquals(TRUE, new SceneUi()->getBedsUndrawn($this->eStructure, $this->getSeason(), $data->bedsUndrawn) !== '', 'au seuil, le bloc');

	}

	private function load(): \stdClass {

		$data = new \stdClass();

		SceneLib::load($data, $this->eStructure, $this->getSeason());

		return $data;

	}

}
?>
