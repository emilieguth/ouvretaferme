<?php
new AdaptativeView('manage', function($data, DynamicTemplate $t) {

	$t->title = s("Les clés API de {value}", $data->eStructure['name']);

	if($t instanceof StructureTemplate) {
		$t->nav = 'data';
		$t->subNav = 'api';
	}

	$title = s("Intégrations").'<span class="util-stamp ml-1">'.s("Bêta").'</span>';

	// Un groupe atteint la page par la tête de son paramétrage, sous la rubrique « Paramétrage ».
	// Le titre reste celui de la ferme : c'est un écran à part, pas une section de ce paramétrage, et le
	// retour y ramène. Une ferme y arrive par son menu de données, qui reste ouvert à côté.
	if($t instanceof CommunityCommonTemplate) {

		$t->tab = 'settings';

		$t->mainTitle = \main\DesignUi::getPageHeader(
			$title,
			back: \structure\StructureUi::urlStructureGeneral($data->eStructure),
			backLabel: \structure\StructureUi::getSettingsGeneralName($data->eStructure)
		);

	} else {
		$t->mainTitle = \main\DesignUi::getPageHeader($title);
	}

	if($data->webhookTab === FALSE) {
		$webhooks = NULL;
	} else if($data->eWebhook->notEmpty()) {
		$webhooks = new \structure\WebhookUi()->getView($data->eStructure, $data->eWebhook, $data->apiClosed, $data->webhookSecret, $data->cWebhookDelivery, $data->nWebhookDelivery, $data->webhookFailed, $data->webhookPage, $data->nWebhookPage);
	} else {
		$webhooks = new \structure\WebhookUi()->getList($data->eStructure, $data->cWebhook, $data->webhookToken, $data->apiClosed, $data->webhookSecret);
	}

	echo new \structure\ApiKeyUi()->getManage($data->eStructure, $data->eUserOnline, $data->cAccessToken, $data->cAccessTokenRevoked, $data->cAccessTokenApplication, $data->jwt, $data->limitsReached, $data->dayLimit, $data->cLog, $data->nLog, $data->logPage, $data->nLogPage, $data->tab, $data->tosPending, $data->apiKeyTabs, $data->closedPage, $webhooks, $data->cWebhook->count());

});

new JsonView('logResponse', function($data, AjaxTemplate $t) {

	$t->qs('#apiKey-log-response-'.$data->eLog['id'])->innerHtml(new \api\LogUi()->getResponse($data->eLog));
	$t->qs('#apiKey-log-response-'.$data->eLog['id'])->removeClass('hide');
	$t->qs('#apiKey-log-expand-'.$data->eLog['id'])->addClass('apiKey-log-expanded');

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \structure\ApiKeyUi()->create($data->eStructure, $data->eAccessTokenRenew, $data->tosFeature);

});

new AdaptativeView('webhookCreate', function($data, PanelTemplate $t) {

	return new \structure\WebhookUi()->create($data->eStructure, $data->eWebhook);

});

new JsonView('webhookTypes', function($data, AjaxTemplate $t) {

	$t->qs('#panel-webhook-create [data-wrapper="types"]')->outerHtml(new \structure\WebhookUi()->getTypesGroup($data->eWebhook));

	// La création suit les cases : fermée tant que la clé choisie n'en ouvre aucune
	if(\structure\WebhookUi::hasTypeOpen($data->eWebhook)) {
		$t->qs('#panel-webhook-create [type="submit"]')->removeAttribute('disabled');
	} else {
		$t->qs('#panel-webhook-create [type="submit"]')->setAttribute('disabled', TRUE);
	}

});

new AdaptativeView('webhookToken', function($data, PanelTemplate $t) {

	return new \structure\WebhookUi()->updateToken($data->eStructure, $data->eWebhook);

});

new AdaptativeView('authorize', function($data, BaseTemplate $t) {

	$t->title = new \api\AuthorizeUi()->getReferenceChoiceTitle($data->eClient);
	$t->metaNoindex = TRUE;

	echo new \structure\ApiKeyUi()->getAuthorizeChoice($data->cStructureAuthorize);

});

new AdaptativeView('mcpClosed', function($data, BaseTemplate $t) {

	$t->title = s("Relier un assistant IA");
	// L'affiche du refus porte déjà ce titre
	$t->header = '';
	$t->metaNoindex = TRUE;

	echo new \structure\ApiKeyUi()->getMcpClosed($data->eStructure, $data->featureOffer);

});
?>
