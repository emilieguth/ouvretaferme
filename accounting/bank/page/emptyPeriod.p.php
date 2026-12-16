<?php
/**
 * Les périodes déclarées sans opération (R-32 à R-39 de la spécification import-bank-pdf). Le geste se
 * pose sur un trou de la liste des opérations ou de la page des imports, et se retire depuis celle-ci.
 * La déclaration n'est valide que sur un trou exact et que ne recoupe aucun relevé refusé pour ses
 * soldes : `EmptyPeriod::properties()` le vérifie à la construction, l'écran ne fait que ne pas proposer.
 */
new \bank\EmptyPeriodPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canManageAccounting');

})
	->doCreate(function($data) {

		$data->origin = POST('origin', ['imports', 'operations'], 'operations');

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		throw new ReloadAction();

	});
?>
