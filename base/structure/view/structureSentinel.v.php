<?php
new AdaptativeView('index', function($data, BaseTemplate $t) {

	$t->title = s("Pour qui ouvrir cette page ?");

	echo new \structure\StructureSentinelUi()->getChoice($data->cStructureSentinel);

});
?>
