<?php
/**
 * Le panneau des seuils, ouvert depuis le menu de l'exercice : toutes les cartes de `ThresholdLib::getAll()`, y compris
 * le réel normal que la synthèse écarte tant que sa moyenne ne se mesure pas, avec ses saisies.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get('/@/etats-financiers/exercice:seuils', function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->thresholds = \overview\ThresholdLib::getAll($data->eStructure, $data->eFinancialYear);

		// Les mêmes droits que la synthèse, dont les cartes reprennent les saisies
		$data->canWriteIncome = new \financialYear\Income()->assertCreate();
		$data->canWriteStartedAt = (
			$data->eStructure->canManage() and
			$data->eStructure->acceptPresentation()
		);

		throw new ViewAction($data);

	});
?>
