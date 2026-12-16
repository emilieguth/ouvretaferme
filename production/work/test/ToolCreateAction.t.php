<?php
namespace work;

/**
 * La création d'un matériel ouverte depuis l'étape d'une série : la recherche bornée à l'intervention de l'étape
 * la passe à la création (`ToolUi::getAutocompleteCreate()`), qui lie d'avance le matériel à cette intervention si
 * elle est de la structure (`ToolLib::getActionChosen()`), et montre alors ses types de matériel en segments, « Autre »
 * choisi (`RoutineUi::getFields()`).
 *
 * Lancement : dev/test package=work file=ToolCreateAction
 */
class ToolCreateActionTest extends WorkFixtureTest {

	/**
	 * Les boutons `routineName` que le formulaire poste, valeur => choisi : la valeur postée est le contrat, que la
	 * forme du choix ne montre pas.
	 */
	private function getRoutineNames(string $html): array {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

		$routineNames = [];

		foreach(new \DOMXPath($document)->query('//input[@name="routineName"]') as $input) {
			$routineNames[$input->getAttribute('value')] = $input->hasAttribute('checked');
		}

		return $routineNames;

	}

	public function testLinkCarriesTheAction(): void {

		$eAction = $this->getActionFree();

		$link = ToolUi::getAutocompleteCreate($this->eStructure, 'series-write-tools', $eAction)['link'];
		$this->assertTrue(str_ends_with($link, '&action='.$eAction['id']), 'la recherche d\'une étape passe son intervention');

		$link = ToolUi::getAutocompleteCreate($this->eStructure, 'series-write-tools', new Action())['link'];
		$this->assertFalse(str_contains($link, 'action='), 'une recherche sans intervention n\'en passe aucune');

	}

	public function testActionOfTheStructureOnly(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eAction = $this->getActionFree();

		$eActionForeign = new Action([
			'name' => 'Action témoin '.uniqid(),
			'structure' => $this->getStructureForeign(),
			'categories' => []
		]);
		// Posée par le modèle : le témoin n'a besoin que d'une ligne portant une autre structure, que la catégorie
		// exigée par ActionLib::create() lierait au décor de cette structure-là
		Action::model()->insert($eActionForeign);

		$cAction = ActionLib::getByStructure($this->eStructure);

		$this->assertTrue($eAction->is(ToolLib::getActionChosen($cAction, $eAction['id'])), 'l\'intervention de la structure est choisie');
		$this->assertTrue(ToolLib::getActionChosen($cAction, $eActionForeign['id'])->empty(), 'celle d\'une autre structure est ignorée');
		$this->assertTrue(ToolLib::getActionChosen($cAction, NULL)->empty(), 'sans intervention, le matériel reste polyvalent');

	}

	public function testFormShowsTheTypesOfTheAction(): void {

		if($this->requireAction(ACTION_SEMIS_PEPINIERE) === FALSE) {
			return;
		}

		$eAction = $this->getAction(ACTION_SEMIS_PEPINIERE);

		$eTool = ToolLib::getNewTool($this->eStructure, NULL);
		$eTool['cAction'] = ActionLib::getByStructure($this->eStructure);
		$eTool['action'] = ToolLib::getActionChosen($eTool['cAction'], $eAction['id']);

		$html = new ToolUi()->createForm($eTool, 'panel', 'series-write-tools', array_keys(RoutineLib::getByAction($eTool['action'], FALSE)));

		$this->assertTrue((bool)preg_match('/<option value="'.$eAction['id'].'"[^>]*selected/', $html), 'l\'intervention de l\'étape est choisie');
		$this->assertEquals(['tray' => FALSE, '' => TRUE], $this->getRoutineNames($html), 'le plateau ou « Autre », choisi, qui poste une valeur vide, sans bouton caché de plus dans le groupe');

		// Ouverte sans intervention, la création n'a pas de type à proposer
		$eTool['action'] = new Action();
		$this->assertEquals([], $this->getRoutineNames(new ToolUi()->createForm($eTool, 'panel', NULL, array_keys(RoutineLib::getByAction($eTool['action'], FALSE)))), 'aucun type sans intervention');

	}

	/** Les boutons `routineName` de la modification d'un matériel sans type, lié à l'intervention `$fqn`. */
	private function getRoutineNamesOnUpdate(string $fqn): array {

		$eTool = $this->createTool();
		$eTool['action'] = $this->getAction($fqn);
		ToolLib::update($eTool, ['action']);

		// Comme la page de modification (`work/page/tool.p.php`)
		$eTool = ToolLib::getById($eTool['id']);
		$eTool['cAction'] = ActionLib::getByStructure($this->eStructure);
		$eTool['eEquipment'] = new \toolbox\Equipment();
		$eTool['followed'] = FALSE;
		$eTool['productRoutine'] = $eTool->getProductRoutine();

		return $this->getRoutineNames(new ToolUi()->update($eTool, RoutineLib::getByAction($eTool['action'], FALSE))->body);

	}

	public function testUpdateOfAToolWithoutTypeOffersTheTypes(): void {

		if($this->requireAction(ACTION_SEMIS_PEPINIERE) === FALSE) {
			return;
		}

		$this->assertEquals(['tray' => FALSE, '' => TRUE], $this->getRoutineNamesOnUpdate(ACTION_SEMIS_PEPINIERE), 'un matériel passé à « Autre » peut redevenir un plateau depuis sa fiche');

	}

	public function testUpdateForTreatmentKeepsOneTypeGroup(): void {

		if($this->requireAction(ACTION_TRAITEMENT) === FALSE) {
			return;
		}

		// Le groupe « Type de matériel » y propose déjà d'en faire un produit de traitement
		$this->assertEquals([], $this->getRoutineNamesOnUpdate(ACTION_TRAITEMENT), 'pas de second choix du type sous le bouton du produit');

	}

	public function testToolWithTypeKeepsItChosen(): void {

		$eTool = new Tool([
			'structure' => $this->eStructure,
			'routineName' => 'tray',
			'routineValue' => ['value' => 77, 'length' => 53, 'width' => 31]
		]);

		$this->assertEquals(['tray' => TRUE, '' => FALSE], $this->getRoutineNames(new RoutineUi()->getFields(['tray'], $eTool)), 'le plateau reste choisi, « Autre » non');

	}

}
?>
