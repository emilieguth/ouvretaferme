<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionInvitationUi()->create($data->e);
});

new AdaptativeView('/amap/{id@int}/partager', function($data, AmapTemplate $t) {

	$t->title = s("Partager un contrat");
	$t->metaNoindex = TRUE;

	$uiSubscriptionInvitation = new \amap\SubscriptionInvitationUi();

	if($data->eSubscriptionInvitationRefused->notEmpty()) {
		echo $uiSubscriptionInvitation->getShareRefusal($data->eSubscriptionInvitationRefused);
	} else if($data->e->empty()) {
		echo $uiSubscriptionInvitation->getExpired();
	} else if($data->answerable === FALSE) {
		echo $uiSubscriptionInvitation->getOtherAccount($data->e, $data->logged, $data->url);
	} else {
		echo $uiSubscriptionInvitation->getAnswer($data->e, $data->dateFirst, $data->eMembershipRequest);
	}

});

new AdaptativeView('doAsk', function($data, AjaxTemplate $t) {

	$t->qs('#amap-subscription-invitation-answer')->outerHtml(new \amap\SubscriptionInvitationUi()->getAsked($data->e));

});
?>
