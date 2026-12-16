<?php
new AdaptativeView('/api/demande', function($data, BaseTemplate $t) {

	$t->title = s("Demander un accès à l'API");
	$t->mainContainer = FALSE;
	$t->template .= ' presentation';
	$t->header = '';

	echo match($data->access) {
		'visitor' => new \api\ClientRequestUi()->getVisitor(),
		'unverified' => new \api\ClientRequestUi()->getUnverified($data->eUserOnline),
		'form' => new \api\ClientRequestUi()->create($data->e, $data->usagesByDomain),
	};

});

new AdaptativeView('/api/demandes', function($data, BaseTemplate $t) {

	$t->title = s("Mes demandes d'accès");
	$t->header = \api\ClientRequestUi::getListHeader();

	echo new \api\ClientRequestUi()->getList($data->cClientRequest, $data->eClientRequestSelected);

});

new AdaptativeView('doCreateMessage', function($data, AjaxTemplate $t) {

	$t->qs('#'.\api\ClientRequestMessageUi::getThreadId($data->e['request']))->outerHtml(
		new \api\ClientRequestMessageUi()->getThread($data->e['request'], $data->cClientRequestMessage, 0, \api\ClientRequestMessage::REQUESTER, $data->single ? 'h4' : 'h3')
	);

});
?>
