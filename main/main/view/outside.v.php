<?php
new AdaptativeView('index', function($data, BaseTemplate $t) {

	$t->title = \main\OutsideUi::getTitle($data->outsideUrl);
	$t->metaNoindex = TRUE;
	$t->header = new \main\OutsideUi()->get($data->outsideUrl);

});
?>
