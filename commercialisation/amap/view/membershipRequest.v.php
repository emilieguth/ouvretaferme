<?php
new AdaptativeView('/amap/{id@int}/adherer', function($data, BaseTemplate $t) {

	$t->title = s("Adhérer à {value}", $data->eStructure['name']);

	// L'en-tête du gabarit rend le titre en `<h1>` pleine page, avant `<main>` : le bandeau du
	// collectif passerait sous un titre qui redit son nom. Le titre est rendu dans la colonne.
	$t->header = '';

	\Asset::css('amap', 'membershipRequest.css');
	\Asset::js('amap', 'membershipRequest.js');

	$uiMembershipRequest = new \amap\MembershipRequestUi();

	echo '<div class="amap-request-public">';
		echo $uiMembershipRequest->getPublicHeader($data->eStructure, $data->eConfiguration, $data->cPoint, $data->producers);
		echo $uiMembershipRequest->getForm($data->eStructure, $data->eConfiguration, $data->e);
	echo '</div>';

});

new AdaptativeView('doCreate', function($data, AjaxTemplate $t) {

	$t->qs('#amap-membership-request-form')->outerHtml(new \amap\MembershipRequestUi()->getSent($data->eStructure, $data->e));

});

new AdaptativeView('/amap/{id@int}/adherer/confirmer', function($data, BaseTemplate $t) {

	$t->title = s("Adhérer à {value}", $data->eStructure['name']);
	$t->header = '';
	$t->metaNoindex = TRUE;

	\Asset::css('amap', 'membershipRequest.css');

	$uiMembershipRequest = new \amap\MembershipRequestUi();

	echo '<div class="amap-request-public">';
		echo $uiMembershipRequest->getPublicHeader($data->eStructure, $data->eConfiguration, $data->cPoint, $data->producers);
		echo $uiMembershipRequest->getConfirmed($data->eStructure, $data->e);
	echo '</div>';

});

new AdaptativeView('/amap/{id@int}/entrer', function($data, BaseTemplate $t) {

	$t->title = s("Entrer dans {value}", $data->eStructure['name']);
	$t->header = '';
	$t->metaNoindex = TRUE;

	\Asset::css('amap', 'membershipRequest.css');

	$uiMembershipRequest = new \amap\MembershipRequestUi();

	echo '<div class="amap-request-public">';
		echo $uiMembershipRequest->getPublicHeader($data->eStructure, $data->eConfiguration, $data->cPoint, $data->producers);
		echo $uiMembershipRequest->getEnter($data->eStructure, $data->eMembershipRequestWaiting, $data->formOpen);
	echo '</div>';

});

// Le bouton seul est remplacé : son `onrender` le grise de nouveau pour la minute qui suit.
new AdaptativeView('/amap/{id@int}/adherer/:doResend', function($data, AjaxTemplate $t) {

	$t->qs('#amap-membership-request-resend')->outerHtml(new \amap\MembershipRequestUi()->getResend($data->eStructure));
	$t->js()->success('amap', 'MembershipRequest::resent');

});

new AdaptativeView('/ferme/{id}/demandes', function($data, AmapTemplate $t) {

	$t->title = s("Les demandes de {value}", $data->eStructure['name']);

	$t->nav = 'amap-customer';
	$t->subNav = 'membershipRequest';

	$uiMembershipRequest = new \amap\MembershipRequestUi();

	$t->mainTitle = $uiMembershipRequest->getTitle($data->eStructure, level: $t->getTitleLevel(), help: $data->help);
	$t->mainFilter = $uiMembershipRequest->getFilters($data->eStructure, $data->counts, $data->tab);

	echo $uiMembershipRequest->getList($data->eStructure, $data->eConfiguration, $data->cMembershipRequest, $data->counts, $data->households, $data->tab, $data->membership, $data->ranked, $data->select);

});

new AdaptativeView('accept', function($data, PanelTemplate $t) {
	return new \amap\MembershipRequestUi()->accept($data->e, $data->e['eConfiguration'], $data->households, $data->counts[\amap\MembershipRequest::WAITING], $data->cContractFull, $data->e['cSubscriptionInvitation']);
});

new AdaptativeView('refuse', function($data, PanelTemplate $t) {
	return new \amap\MembershipRequestUi()->refuse($data->e);
});

new AdaptativeView('acceptCollection', function($data, PanelTemplate $t) {
	return new \amap\MembershipRequestUi()->acceptCollection($data->c, $data->cMembershipRequest, $data->cMembershipRequest->first()['eConfiguration'], $data->households, $data->counts[\amap\MembershipRequest::WAITING]);
});

new AdaptativeView('refuseCollection', function($data, PanelTemplate $t) {
	return new \amap\MembershipRequestUi()->refuseCollection($data->c, $data->cMembershipRequest, $data->cMembershipRequest->first()['eConfiguration'], $data->households);
});
?>
