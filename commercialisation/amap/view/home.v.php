<?php
/**
 * Les onglets de Mon espace partagent leur tête : le titre de l'espace, la bande claire qui nomme l'AMAP
 * (`spaceTab`) et la rangée des onglets, la page ouverte choisie.
 */
$spaceTab = function(AmapTemplate $t, \structure\Structure $eStructure, array $pages, string $page, string $title): void {

	$t->title = $title;
	$t->nav = 'amap-space';
	$t->subNav = $page;

	$t->mainTitle = \amap\HomeUi::getTitle();
	$t->spaceTab = TRUE;
	$t->mainTabs = \amap\HomeUi::getTabs($eStructure, $pages, $page);

};

new AdaptativeView('/amap/{id@int}', function($data, AmapTemplate $t) use ($spaceTab) {

	if($data->retired) {

		$t->title = $data->eStructure['name'];
		$t->nav = 'amap-space';
		$t->subNav = 'home';

		echo \amap\HomeUi::getClosedLine($data->eStructure);

		$t->mainTitle = \amap\HomeUi::getTitle();
		$t->spaceTab = TRUE;

		echo new \amap\HomeUi()->getRetired($data->eStructure, $data->cSubscriptionRunning, $data->eMembershipDue, $data->eConfiguration);
		return;

	}

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'home', $data->eStructure['name']);

	echo \amap\HomeUi::getClosedLine($data->eStructure);

	echo new \amap\HomeUi()->get($data->eStructure, $data->eDistributionHome, $data->cVolunteerHome, $data->cSubscriptionRequestAccepted, $data->cCustomerWallet);

	if($data->seeds) {
		echo new \amap\SubscriptionUi()->getContractsOpen($data->eStructure, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration, new Collection());
	}

	echo new \amap\HomeUi()->getTiles([
		new \amap\HomeUi()->getTileContracts($data->eStructure, $data->cSubscriptionNamed, $data->cContractWaiting, $data->cContractOpen, $data->contractsContinuedReady),
		new \amap\HomeUi()->getTilePayments($data->eStructure, $data->cSubscriptionRunning, $data->payments),
		new \amap\HomeUi()->getTileDuties($data->eStructure, $data->eConfiguration, $data->cVolunteerPeriod, $data->dutyCounts, $data->dutiesRequired, $data->eDutyOpen),
		new \amap\HomeUi()->getTileMembership($data->eStructure, $data->eConfiguration, $data->eMembershipDue, $data->eMembershipRetained, $data->charterAcceptedAt !== NULL),
		new \amap\HomeUi()->getTileDiscover($data->eStructure, $data->cProducer, $data->cPoint),
		new \amap\RemindUi()->getSpace($data->eStructure, $data->eConfiguration, $data->stopped, $data->cSubscriptionRemind, $data->optIn)
	]);

});

new AdaptativeView('/amap/{id@int}/distribution', function($data, AmapTemplate $t) use ($spaceTab) {

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'distribution', s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('distribution'), 'amap' => $data->eStructure['name']]));

	echo new \amap\HomeUi()->getSpaceDistribution($data->eStructure, $data->eDistributionHome, $data->cVolunteerHome);

});

// La réponse d'une flèche de l'onglet Distributions : les voisines et le deck de la date demandée. La date devient
// l'adresse de la page, pour que le retour du navigateur ramène à la précédente (précédent :
// `production/toolbox/view/composition.v.php`).
new AdaptativeView('neighbour', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\HomeUi::getDistributionNeighboursId())->outerHtml(new \amap\HomeUi()->getDistributionNeighbours($data->eStructure, $data->eDistributionHome));
	$t->qs('#'.\amap\HomeUi::getDistributionId())->outerHtml(new \amap\HomeUi()->getDistribution($data->eStructure, $data->eDistributionHome, $data->cVolunteerHome));

	if($data->eDistributionHome->notEmpty()) {

		$url = \amap\HomeUi::urlDistribution($data->eStructure, $data->eDistributionHome['shopDate']['deliveryDate']);

		$t->js()->pushHistory($url);
		$t->qs('body')->setAttribute('data-context', $url);

	}

});

// La réponse d'une bascule de Mes e-mails : la tuile seule.
new AdaptativeView('emails', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\RemindUi::getSpaceId())->outerHtml(new \amap\RemindUi()->getSpace($data->eStructure, $data->eConfiguration, $data->stopped, $data->cSubscriptionRemind, $data->optIn));

});

new AdaptativeView('/amap/{id@int}/contrats', function($data, AmapTemplate $t) use ($spaceTab) {

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'contract', s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('contract'), 'amap' => $data->eStructure['name']]));

	echo new \amap\SubscriptionUi()->getSpace($data->eStructure, $data->cSubscriptionSubscribed, $data->subscribedFrom, $data->cSubscriptionContinued, $data->cSubscriptionRunning, $data->cSubscriptionOver, $data->cContractWaiting, $data->contractsRunning, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration);

});

new AdaptativeView('/amap/{id@int}/reglements', function($data, AmapTemplate $t) use ($spaceTab) {

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'payment', s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('payment'), 'amap' => $data->eStructure['name']]));

	echo \amap\SubscriptionPaymentUi::getSpace($data->eStructure, $data->cSubscriptionPayment, $data->cCustomerWallet);

});

new AdaptativeView('/amap/{id@int}/adhesion', function($data, AmapTemplate $t) use ($spaceTab) {

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'membership', s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('membership', $data->eConfiguration->hasFeature('membership')), 'amap' => $data->eStructure['name']]));

	echo new \amap\MembershipUi()->getSpace($data->eStructure, $data->eConfiguration, $data->eMembershipDue, $data->eMembershipRetained, $data->charterAcceptedAt);

});

new AdaptativeView('/amap/{id@int}/decouvrir', function($data, AmapTemplate $t) use ($spaceTab) {

	$spaceTab($t, $data->eStructure, $data->amapMenus['amap-space'], 'discover', s("{tab} · {amap}", ['tab' => \amap\HomeUi::getSpaceLabel('discover'), 'amap' => $data->eStructure['name']]));

	echo new \amap\ProducerUi()->getSpace($data->eStructure, $data->cPoint, $data->cProducer);

});

new AdaptativeView('/amap/{id@int}/collectif-ferme', function($data, BaseTemplate $t) {

	$t->title = $data->eStructure['name'];
	$t->header = new \amap\HomeUi()->getClosedHeader($data->eStructure, $data->logged);
	$t->metaNoindex = TRUE;

	echo new \amap\HomeUi()->getClosed();

});
?>
