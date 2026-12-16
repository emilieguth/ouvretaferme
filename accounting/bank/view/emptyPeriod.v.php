<?php
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	// Sur la page des imports, le trou déclaré change la tête, la pastille de l'année, la frise et le tableau
	// du mois : la page se recharge. Sur celle des opérations, il ne reste qu'à retirer le trou de la liste.
	if($data->origin === 'imports') {
		$t->ajaxReload();
	} else {
		$t->qs('#'.new \bank\CashflowUi()->getGapId($data->e['startDate']))->remove();
	}

});
?>
