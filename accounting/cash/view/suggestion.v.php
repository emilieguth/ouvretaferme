<?php
/**
 * La pastille vient avant le rechargement : elle est un enfant de `body`, qu'un rechargement ajax ne
 * remplace pas, et laisse le temps de défaire l'écart. Parti d'un panneau, l'écart ne recharge que lui.
 */
new JsonView('doIgnore', function($data, AjaxTemplate $t) {

	$t->js()->toast('cash', 'Cash::ignored', undo: \cash\CashUi::getIgnoreUndo($data->source, $data->reference));

	if(\Route::getRequestedOrigin() === 'panel') {
		$t->ajaxReloadLayer();
	} else {
		$t->ajaxReload();
	}

});
?>
