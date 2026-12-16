<?php
new JsonView('index', function($data, AjaxTemplate $t) {

	if($data->tos !== NULL) {
		$t->pushPanel(new \user\TosUi()->getPanel($data->tosEffectiveAt, $data->tos, $data->tosUrl));
	}

});

new JsonView('doLater', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#user-tos');

});

new JsonView('doAccept', function($data, AjaxTemplate $t) {

	$t->js()->closePanel('#user-tos');

	if($data->accepted) {
		$t->js()->success('user', 'Tos::accepted');
	}

});
?>
