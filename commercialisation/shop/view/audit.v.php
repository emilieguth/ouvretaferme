<?php
new AdaptativeView('/shop/public/audit', function($data, BaseTemplate $t) {

	$t->title = s("Banc de contrôle des thèmes de boutique");

	$t->header = '<h1>'.$t->title.'</h1>';

	echo new \shop\AuditUi()->get($data->cShop, $data->fqn, $data->cDesign);

});
?>
