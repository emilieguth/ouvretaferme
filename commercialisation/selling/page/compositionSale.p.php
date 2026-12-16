<?php
/**
 * Le panneau de composition de vente ouvert depuis une semaine des paniers (r37b, r39), prérempli
 * avec ses produits retenus : la porte est la carte de la semaine ou la page « Composition de
 * <produit> » de toolbox (`toolbox\CompositionSaleUi::getDoor()`), et sa validation crée la vente.
 *
 * Le droit est celui de la porte (`toolbox\CompositionPlan::canSell()`, `acceptSell()`), puis celui de
 * créer la vente.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, parameterName: 'id');

	$data->eStructure->validate('canManage', 'acceptComposition');

	$data->eCompositionPlan = \toolbox\CompositionPlanLib::getByStructure($data->eStructure)->validate();
	$data->eCompositionPlan['structure'] = $data->eStructure;
	$data->eCompositionPlan->validate('canSell', 'acceptSell');

	$data->eCompositionFormula = \toolbox\CompositionFormulaLib::getByPlanAndId($data->eCompositionPlan, INPUT('formula', 'int'))->validate();

	$data->eCompositionWeek = \toolbox\CompositionSaleLib::getWeek($data->eCompositionFormula, INPUT('week', 'int'))->validate();

	$data->eProductComposition = \toolbox\CompositionSaleLib::getComposition($data->eStructure, INPUT('composition', 'int'))->validate();

})
	->get('panel', function($data) {

		$data->eSale = \selling\CompositionLib::getNewSale($data->eStructure, $data->eProductComposition);
		$data->eSale->validate('canCreate', 'acceptCreate');

		\selling\CompositionLib::fillWithWeek(
			$data->eSale,
			$data->eCompositionPlan,
			$data->eCompositionWeek,
			\selling\CompositionLib::getDeliveredAt($data->eCompositionPlan, $data->eCompositionWeek['week'], $data->eProductComposition)
		);

		throw new ViewAction($data);

	});
?>
