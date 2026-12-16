<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

	// Les avatars de l'équipe attablée disent qui est présent : ils suivent la règle du plan 3D
	// (`\map\SceneLib::getForPlan()`), un membre qui voit les autres au planning
	$data->withAvatars = ($data->eStructure->isMember() and $data->eStructure->canPlanningLimited());

	// Le bouton de l'éditeur d'avatar suit la garde de l'éditeur (`avatar.p.php`), que ce soit la page du bourg ou l'action
	// `scene` qui le rende : sans elle, il mènerait à un refus
	$data->eUserEditor = $data->hasAvatar ? $data->eUserOnline : new \user\User();

})
	->get('/@/analyses/comptabilite-3d', function($data) {

		if($data->eStructure['eFinancialYear']->empty()) {
			throw new RedirectAction(\structure\StructureUi::urlAnalyzeAccounting($data->eStructure));
		}

		$data->eFinancialYearScene = \town\TownLib::getSceneFinancialYear($data->eStructure, $data->eStructure['cFinancialYear'], $data->eStructure['eFinancialYear']);

		// Un exercice demandé par l'adresse, le jeton de la bande ou un lien gardé, s'ouvre tel quel. Sans demande, le bourg ouvre
		// le dernier exercice qui en a un, et le montre sans le retenir : les autres analyses restent sur l'exercice regardé
		if(get_exists('financialYear') or $data->eFinancialYearScene->empty()) {
			$data->eFinancialYear = $data->eStructure['eFinancialYear'];
		} else {
			$data->eFinancialYear = $data->eFinancialYearScene;
		}

		// Un lien gardé vers le bourg d'un exercice ouvert rend la page des analyses et l'annonce, sans rien lire du journal
		$data->isTeaser = $data->eFinancialYear->acceptSceneTeaser();

		// Un exercice sans bourg, choisi depuis le jeton d'exercice de la bande, retombe sur les analyses
		if($data->isTeaser === FALSE and $data->eFinancialYear->assertScene() === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlAnalyzeAccounting($data->eStructure));
		}

		// Les onglets mènent aux analyses de l'exercice regardé, que le bourg en montre un autre ou non
		$data->tabs = \overview\AnalysisLib::getTabs($data->eStructure, $data->eStructure['eFinancialYear'], $data->eFinancialYearScene);

		// Le bourg ne compare rien, mais les onglets des analyses rendent l'exercice comparé qu'il a reçu
		$data->eFinancialYearComparison = \financialYear\FinancialYearLib::getComparison($data->eStructure['eFinancialYear'], get_exists('financialYearComparison') ? GET('financialYearComparison', 'int') : NULL);

		if($data->isTeaser) {
			throw new ViewAction($data);
		}

		$data->hasOperation = (\journal\OperationLib::countByFinancialYear($data->eFinancialYear) > 0);

		if($data->hasOperation) {
			// Le bourg s'ouvre à qui analyse la comptabilité. Les fiches d'immobilisation se lisent au droit du registre, les
			// ventes livrées à celui des analyses de ventes, le plan du champ à celui de la production, droits que ce premier
			// ne donne pas
			$data->scene = \town\TownLib::getScene($data->eStructure, $data->eFinancialYear, withAssets: $data->eStructure->canObserveAccounting(), withSales: $data->eStructure->canAnalyzeCommercialisation(), withPlan: $data->eStructure->canProduction(), withAvatars: $data->withAvatars);
		}

		throw new ViewAction($data);

	})
	// La scène que le bouton de l'aperçu ouvre à sa place, dans la Synthèse de l'exercice
	->get('scene', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		// Un exercice inconnu retombe sur le premier de la structure (`FinancialYearLib::loadFinancialYear()`) : la scène
		// serait celle d'un autre exercice que celui du bouton
		if($data->eFinancialYear->empty() or GET('financialYear', 'int') !== $data->eFinancialYear['id']) {
			throw new NotExpectedAction('Financial year not requested');
		}

		// Un exercice rouvert entre l'affichage de l'aperçu et le clic n'a plus de bourg
		if(\town\TownLib::getEntry($data->eStructure, $data->eFinancialYear, \journal\OperationLib::countByFinancialYear($data->eFinancialYear), TRUE) !== \town\TownSetting::ENTRY_SCENE) {
			throw new NotExpectedAction('No town scene');
		}

		$data->scene = \town\TownLib::getScene($data->eStructure, $data->eFinancialYear, withAssets: $data->eStructure->canObserveAccounting(), withSales: $data->eStructure->canAnalyzeCommercialisation(), withPlan: $data->eStructure->canProduction(), withAvatars: $data->withAvatars);

		throw new ViewAction($data);

	});
?>
