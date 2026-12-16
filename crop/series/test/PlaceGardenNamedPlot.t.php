<?php
namespace series;

/**
 * Un geste du Plan redessine une fois chaque jardin qu'il touche, même quand un jardin nommé le précède.
 *
 * Production, 28/11 : `doAdd` et `doRemove` en vue Plan épuisaient les 256 Mo de PHP. Pour chaque jardin
 * touché, les vues `doTargetAi` et `ungroupAi` appelaient `PlotUi::hasNamedPlots()` sur la collection
 * qu'elles parcouraient. Une `Collection` n'a qu'un curseur : celui de la vue revenait au premier jardin
 * nommé, la boucle repassait sans fin sur le jardin touché et chaque passage ajoutait son rendu à la réponse.
 * Sans le correctif, ce test ne rend pas d'échec lisible : il épuise la mémoire comme la production.
 * Sans jardin nommé, le même appel menait le curseur au bout de la parcelle : la boucle s'arrêtait après
 * le premier jardin touché, et le second n'était pas redessiné.
 *
 * Lancement : dev/test package=series file=PlaceGardenNamedPlot
 */
class PlaceGardenNamedPlotTest extends SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PlaceModel();
	}

	public function testTheTouchedPlotIsRedrawnOnce(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eZone = $this->createZone();

		$ePlotNamed = $this->createPlot($eZone);
		$ePlotTouched = $this->createPlot($eZone);

		// `build()` vérifierait la longueur et l'unicité d'un nom saisi : le cas ne veut que l'ordre des
		// deux jardins dans la parcelle, que `PlotLib::sortPlots()` tire de leur nom.
		$ePlotNamed['name'] = 'Jardin A';
		$ePlotTouched['name'] = 'Jardin B';
		\map\Plot::model()->select(['name'])->update($ePlotNamed);
		\map\Plot::model()->select(['name'])->update($ePlotTouched);

		$eSeries = $this->createSeriesBed('Série du jardin touché');
		$eBed = $this->createBed($ePlotTouched);

		$this->createPlace($eSeries, $eBed, 10);

		$action = $this->runPage('series/place:doRemove', ['view' => \structure\Member::GARDEN], [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'context' => $eSeries['id'],
			'beds' => [$eBed['id']],
			'gesture' => 'remove',
		]);

		$this->assertTrue($action instanceof \ViewAction, "le retrait passe : ".get_class($action));

		$selectors = $this->renderSelectors('series/place', 'doTargetAi', $action);

		$this->assertEquals(1, count(array_keys($selectors, '#'.PlaceGardenUi::getGardenPlotId($ePlotTouched), TRUE)), "le jardin touché est redessiné une fois");
		$this->assertEquals(0, count(array_keys($selectors, '#'.PlaceGardenUi::getGardenPlotId($ePlotNamed), TRUE)), "le jardin nommé, que le geste ne touche pas, ne l'est pas");

	}

	/** Le dégroupage d'une série sur une planche (`SeriesUngroup.refresh()`, place.js) passe par `ungroupAi`. */
	public function testUngroupRedrawsTheTouchedPlotOnce(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eZone = $this->createZone();

		$ePlotNamed = $this->createPlot($eZone);
		$ePlotTouched = $this->createPlot($eZone);

		$ePlotNamed['name'] = 'Jardin A';
		$ePlotTouched['name'] = 'Jardin B';
		\map\Plot::model()->select(['name'])->update($ePlotNamed);
		\map\Plot::model()->select(['name'])->update($ePlotTouched);

		$eSeries = $this->createSeriesBed('Série du jardin touché');
		$eBed = $this->createBed($ePlotTouched);

		$this->createPlace($eSeries, $eBed, 10);

		$action = $this->runPage('series/place:ungroupAi', [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'beds' => [$eBed['id']],
			'view' => \structure\Member::GARDEN,
		], [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, "le dégroupage se rend : ".get_class($action));

		$selectors = $this->renderSelectors('series/place', 'ungroupAi', $action);

		$this->assertEquals(1, count(array_keys($selectors, '#'.PlaceGardenUi::getGardenPlotId($ePlotTouched), TRUE)), "le jardin touché est redessiné une fois");
		$this->assertEquals(0, count(array_keys($selectors, '#'.PlaceGardenUi::getGardenPlotId($ePlotNamed), TRUE)), "le jardin nommé, que le geste ne touche pas, ne l'est pas");

	}

	/** Deux jardins sans nom de la même parcelle, touchés par un même geste, sont redessinés chacun, par les deux vues. */
	public function testTwoTouchedPlotsWithoutNameAreEachRedrawnOnce(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eZone = $this->createZone();

		$ePlotFirst = $this->createPlot($eZone);
		$ePlotSecond = $this->createPlot($eZone);

		// `createPlot()` nomme ses jardins : le cas veut une parcelle où aucun ne l'est
		$ePlotFirst['name'] = NULL;
		$ePlotSecond['name'] = NULL;
		\map\Plot::model()->select(['name'])->update($ePlotFirst);
		\map\Plot::model()->select(['name'])->update($ePlotSecond);

		$eSeries = $this->createSeriesBed('Série des deux jardins');
		$eBedFirst = $this->createBed($ePlotFirst);
		$eBedSecond = $this->createBed($ePlotSecond);

		$this->createPlace($eSeries, $eBedFirst, 10);
		$this->createPlace($eSeries, $eBedSecond, 10);

		$beds = [$eBedFirst['id'], $eBedSecond['id']];

		$expected = [
			'#'.PlaceGardenUi::getGardenPlotId($ePlotFirst) => 1,
			'#'.PlaceGardenUi::getGardenPlotId($ePlotSecond) => 1,
		];

		// `ungroupAi` d'abord : la route ne fait que lire, le retrait qui suit vide les deux planches
		$action = $this->runPage('series/place:ungroupAi', [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'beds' => $beds,
			'view' => \structure\Member::GARDEN,
		], [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, "le dégroupage se rend : ".get_class($action));
		$this->assertEquals($expected, $this->countSelectors($this->renderSelectors('series/place', 'ungroupAi', $action), array_keys($expected)), "ungroupAi redessine chaque jardin touché une fois");

		$action = $this->runPage('series/place:doRemove', ['view' => \structure\Member::GARDEN], [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'context' => $eSeries['id'],
			'beds' => $beds,
			'gesture' => 'remove',
		]);

		$this->assertTrue($action instanceof \ViewAction, "le retrait passe : ".get_class($action));
		$this->assertEquals($expected, $this->countSelectors($this->renderSelectors('series/place', 'doTargetAi', $action), array_keys($expected)), "doTargetAi redessine chaque jardin touché une fois");

	}

	/** Combien de fois chaque sélecteur demandé est visé. */
	private function countSelectors(array $selectors, array $wanted): array {

		$counts = [];

		foreach($wanted as $selector) {
			$counts[$selector] = count(array_keys($selectors, $selector, TRUE));
		}

		return $counts;

	}

	/** Les sélecteurs que vise une réponse ajax, rendue sur les données de l'action. */
	private function renderSelectors(string $request, string $name, \ViewAction $action): array {

		$view = $this->getView($request, $name);
		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		// Une instruction `qs` s'exporte en `['qs', sélecteur, gestes]` (`QuerySelectorInstruction::export()`)
		$selectors = [];

		foreach($template->formatInstructions() as $instruction) {
			if($instruction[0] === 'qs') {
				$selectors[] = $instruction[1];
			}
		}

		return $selectors;

	}

	/** Exécute la vraie page et rend ce qu'elle lève. Forme reprise de `PlaceRemove.t.php`. */
	private function runPage(string $page, array $get, array $post, string $requestMethod = 'POST'): \Throwable {

		// `StructureLib::load()` vérifie la connexion, dont la redirection lit `LIME_URL`, que la ligne de commande ne pose pas
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_GET = $get;
		$_POST = $post;
		$_REQUEST = $_GET + $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_GET = [];
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

}
?>
