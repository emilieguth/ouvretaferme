<?php
new AdaptativeView('/api/oauth/authorize', function($data, BaseTemplate $t) {

	$t->title = s("Autoriser l'accès à {value}", $data->eStructure['name']);
	$t->header = '';
	$t->metaNoindex = TRUE;

	echo new \api\AuthorizeUi()->consent($data->authorizationRequest, $data->eClient, $data->redirectHost, $data->eClientRequest, $data->eStructure['id'], $data->eStructure['name'], $data->scopeNames, $data->scopeNamesShown, $data->scopeNamesClosed, $data->scopesOpen);

});

new AdaptativeView('official', function($data, BaseTemplate $t) {

	$texts = new \api\AuthorizeUi()->getOfficialTexts($data->authorizationRequest, $data->eUserOnline);

	$t->title = $texts['title'];
	$t->header = '';
	$t->metaNoindex = TRUE;

	echo new \api\AuthorizeUi()->official($data->authorizationRequest, $texts);

});
?>
