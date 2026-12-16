<?php
new Page(function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canWrite');

		\structure\StructureLib::connectDatabase($data->eStructure);

	})
	// L'étoile d'un outil : elle le met au menu, ou l'en retire s'il y était déjà. Le menu vit sur la
	// ligne du membre connecté (`structure\Member.viewToolboxFavorites`), que `canWrite` garantit.
	->post('doToggle', function($data) {

		$data->tool = POST('tool', \toolbox\ToolboxSetting::TOOLS);

		if($data->tool === NULL) {
			throw new NotExpectedAction('Unknown tool');
		}

		$eMember = $data->eStructure->getMember();

		// `Member::properties()` demande à la structure si l'outil ajouté lui est ouvert, ce qui lit son
		// type et le rôle de la personne.
		$eMember['structure'] = $data->eStructure;

		$fw = new \FailWatch();

		$eMember->build(['viewToolboxFavorites'], [
			'viewToolboxFavorites' => \toolbox\ToolLib::applyFavorite($eMember['viewToolboxFavorites'] ?? [], $data->tool)
		]);

		$fw->validate();

		\structure\MemberLib::update($eMember, ['viewToolboxFavorites']);

		$data->toolsFavorite = \toolbox\ToolLib::getFavorites($data->eStructure);
		$data->cGauge = \toolbox\RainLib::getGauges($data->eStructure);
		$data->cCompositionFormula = $data->eStructure->acceptComposition() ? \toolbox\CompositionFormulaLib::getByStructure($data->eStructure) : new \Collection();
		$data->treatments = \toolbox\TreatmentLib::getSummary($data->eStructure);
		$data->maintenances = \toolbox\EquipmentLib::getSummary($data->eStructure);
		$data->waters = \toolbox\WaterReadingLib::getSummary($data->eStructure);

		throw new ViewAction($data);

	});
?>
