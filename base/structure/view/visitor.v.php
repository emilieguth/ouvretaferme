<?php
new AdaptativeView('/autres-groupes', function($data, BaseTemplate $t) {

	$t->title = s("Groupes dont vous n'êtes pas membre");
	$t->header = '';

	echo new \main\HomeUi()->getVisitable($data->ccStructure);

});
?>
