<?php
new AdaptativeView('/amap/{id@int}/contrats/souscrire', function($data, AmapTemplate $t) {

	$t->title = s("M'inscrire à {value} contrats", $data->cSubscription->count());
	$t->nav = 'amap-space';
	$t->subNav = 'home';

	$uiSubscription = new \amap\SubscriptionUi();

	$t->mainTitle = $uiSubscription->getSubscribeSelectionHeader($data->eStructure, $data->cSubscription->count());

	echo $uiSubscription->getSubscribeSelectionForm($data->eStructure, $data->cSubscription, $data->eMembershipRenewal, $data->share);

});

new AdaptativeView('/amap/{id@int}/contrats/{contract@int}/souscrire', function($data, AmapTemplate $t) {

	$t->nav = 'amap-space';
	$t->subNav = 'home';

	$uiSubscription = new \amap\SubscriptionUi();

	if($data->refusal !== NULL) {

		$t->title = $data->eContract['name'];

		$t->mainTitle = $uiSubscription->getRefusedHeader($data->eStructure, $data->eContract);

		echo $uiSubscription->getRefused($data->eStructure, $data->eContract, $data->refusal, $data->closedAt, $data->enrollUntilAt);

	} else {

		$t->title = s("M'inscrire · {value}", $data->eContract['name']);

		$t->mainTitle = $uiSubscription->getSubscribeHeader($data->eContract, $data->cDistributionRemaining->count(), $data->distributionsStartAt, $data->distributionsEndAt);

		if($data->membershipMissing) {
			echo $uiSubscription->getSubscribeMembershipMissing($data->eStructure, $data->eConfiguration);
		} else {

			// Pas de tuiles : l'adhérent lit le montant sous ses dates, à l'endroit où il les choisit, et
			// celui d'une commande par date sur la rangée « Total » de sa grille.
			echo $uiSubscription->getSubscribeForm($data->eContract, $data->eSubscription, $data->cDistributionRemaining, $data->cDistributionKept, $data->cDistributionWithdrawn, $data->minimum, $data->minimumKept, $data->maximum, $data->distributionsTotal, $data->distributionsPast, $data->forOther);
		}

	}

});

new AdaptativeView('/amap/{id@int}/souscriptions/{subscription@int}', function($data, AmapTemplate $t) {

	$t->title = $data->eSubscription['contract']['name'];
	$t->nav = 'amap-space';
	$t->subNav = 'home';

	$uiSubscription = new \amap\SubscriptionUi();

	$t->mainTitle = $uiSubscription->getSubscriptionHeader($data->eStructure, $data->eSubscription, $data->eSubscriptionRequest, $data->eSubscriptionRequestStop, sign: $data->renewal === FALSE);

	if($data->renewal) {
		echo $uiSubscription->getMemberRecord($data->eSubscription);
		echo $uiSubscription->getRenewal($data->eSubscription, $data->counts, $data->placeFreeFrom);
		return;
	}

	if($data->draftClosed) {
		echo $uiSubscription->getDraftClosed($data->eStructure);
		return;
	}

	echo new \amap\SubscriptionRequestUi()->getMember($data->eSubscriptionRequest, $data->eSubscriptionRequestStop);
	echo new \amap\SubscriptionRequestUi()->getRefusedMember($data->eSubscription, $data->eSubscriptionRequestRefused);
	echo new \amap\SubscriptionInvitationUi()->getHolder($data->eSubscriptionInvitation, $data->eSubscriptionInvitationLast);

	echo $uiSubscription->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer, eSubscriptionInvitation: $data->eSubscriptionInvitation);

});

/**
 * L'inscription et la fiche se rendent des deux côtés, et le côté ne change que le gabarit et la
 * tête : la page le pose (`$data->side`), la vue le passe. Le côté collectif se rend sous la rangée
 * de l'AMAP, où le référent hors du bureau n'a que son propre onglet (`$data->bureau`), et le bureau
 * parti de la fiche d'un adhérent reste sous le menu Adhérents (`$data->eCustomerOrigin`).
 */
$template = function(DynamicTemplate $t, bool $bureau, \selling\Customer $eCustomerOrigin): void {

	if($t instanceof AmapTemplate) {

		if($eCustomerOrigin->notEmpty()) {
			$t->nav = 'amap-customer';
		} else {
			$t->nav = $bureau ? 'amap-producer' : 'amap-referent-space';
		}

		$t->subNav = NULL;

	} else {
		$t->nav = 'selling';
		$t->subNav = 'amap';
	}

};

$viewEnroll = function($data, DynamicTemplate $t) use ($template) {

	$t->title = s("Inscrire un adhérent");

	$template($t, $data->bureau, $data->eCustomerOrigin);

	$uiSubscription = new \amap\SubscriptionUi();

	$t->mainTitle = $uiSubscription->getEnrollHeader($data->eStructure, $data->eContract, $data->cDistributionRemaining->count(), $data->distributionsStartAt, $data->distributionsEndAt, $data->eCustomerOrigin, level: $t->getTitleLevel(), help: $data->help);

	if($data->contractFull) {
		echo $uiSubscription->getEnrollFull($data->eStructure, $data->eContract);
		return;
	}

	if($data->eContract['profile'] === \amap\Contract::ORDER_BY_DATE) {
		echo $uiSubscription->getOrderFigures($data->cDistributionRemaining->count(), $data->distributionsTotal);
	}

	echo $uiSubscription->getSubscribeForm($data->eContract, $data->eSubscription, $data->cDistributionRemaining, $data->cDistributionKept, $data->cDistributionWithdrawn, $data->minimum, $data->minimumKept, $data->maximum, $data->distributionsTotal, $data->distributionsPast, $data->forOther, $data->side, $data->eCustomerOrigin);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire', $viewEnroll);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire', $viewEnroll);

$viewSubscription = function($data, DynamicTemplate $t) use ($template) {

	$t->title = $data->eSubscription['customer']->getName().' · '.$data->eSubscription['contract']['name'];

	$template($t, $data->bureau, $data->eCustomerOrigin);

	$uiSubscription = new \amap\SubscriptionUi();

	$t->mainTitle = $uiSubscription->getHeader($data->eStructure, $data->eSubscription, $data->countsByDeliveryDate, $data->side, $data->eCustomerOrigin, level: $t->getTitleLevel(), eSubscriptionRequestRefusedCancel: $data->eSubscriptionRequestRefusedCancel);

	echo match($data->side) {
		\amap\Contract::PRODUCER => new \amap\SubscriptionRequestUi()->getRefusedProducer($data->eSubscriptionRequestRefusedCancel).new \amap\SubscriptionRequestUi()->getProducer($data->cSubscriptionRequest),
		\amap\Contract::AMAP => new \amap\SubscriptionRequestUi()->getCollective($data->eSubscription, $data->eSubscriptionRequestRefusedCancel, $data->cSubscriptionRequest)
	};

	if($data->eSubscription['eSubscriptionRequestStopIdle']->notEmpty()) {
		echo \amap\SubscriptionRequestUi::getStopIdle($data->eSubscription['eSubscriptionRequestStopIdle']);
	}

	if($data->eSubscriptionRequestReplaced->notEmpty()) {
		echo new \amap\SubscriptionRequestUi()->getReplaced($data->eSubscriptionRequestReplaced, match($data->side) {
			\amap\Contract::PRODUCER => \amap\SubscriptionUi::url($data->eStructure, $data->eSubscriptionRequestReplaced['subscriptionNew']),
			\amap\Contract::AMAP => \amap\SubscriptionUi::urlCollective($data->eSubscriptionRequestReplaced['subscriptionNew'])
		});
	}

	echo $uiSubscription->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer, $data->side);

};

new AdaptativeView('/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}', $viewSubscription);
new AdaptativeView('/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}', $viewSubscription);

new AdaptativeView('sign', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionUi()->sign($data->e, $data->counts, $data->placeFreeFrom, $data->cSubscriptionDistributionAbsent);
});

new AdaptativeView('updateProduct', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionUi()->updateProduct($data->e);
});

new AdaptativeView('updateSecond', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionUi()->updateSecond($data->e);
});

new AdaptativeView('updatePayment', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionUi()->updatePayment($data->e);
});

new AdaptativeView('cancel', function($data, PanelTemplate $t) {
	return new \amap\SubscriptionUi()->cancel($data->e, $data->cDistribution);
});

new JsonView('doUpdateOrder', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Subscription::orderUpdated');

	// Le côté refait les premiers rangs de la fiche du collectif (`getSigned()`) et la grille qui le reposte. Seule la
	// commande par date s'enregistre ici (`acceptUpdateOrder()`), et sa grille ne mène à aucun panneau de l'absence.
	$t->qs('#subscription-body')->outerHtml(new \amap\SubscriptionUi()->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer, $data->side, $data->eSubscriptionInvitation));

});

/**
 * Les chiffres de la grille d'une commande par date, réécrits à chaque case : le montant de chaque
 * date et la rangée « Total », jamais les champs, que l'adhérent est en train de remplir.
 */
$viewOrderFigures = function(AjaxTemplate $t, \amap\Subscription $eSubscription, \Collection $cContractProduct, ?int $contract = NULL): void {

	foreach($eSubscription['amountsByDistribution'] as $distribution => $amount) {
		$t->qs('#'.\amap\SubscriptionUi::getOrderAmountId($contract, $distribution))->innerHtml(\amap\SubscriptionUi::getOrderAmount($amount));
	}

	$t->qs('#'.\amap\SubscriptionUi::getOrderTotalId($contract))->outerHtml(new \amap\SubscriptionUi()->getOrderTotal($cContractProduct, $eSubscription['numbersByProduct'], $eSubscription['amountShown'], $contract));

};

/**
 * Les cartes du nombre de règlements et la phrase du règlement, que chaque geste refait : le minimum
 * par échéance réunit ou sépare des cartes au fil du montant, et la phrase dit le nombre réel
 * d'échéances quand il n'en reste qu'une. `$forOther` est celui qui inscrit un adhérent, dont la
 * phrase dit aussi qu'aucun moyen n'est accepté (`getSubscribeRulePayment()`). `$contract` est la
 * section du formulaire de plusieurs contrats.
 */
$viewPaymentCounts = function(AjaxTemplate $t, \amap\Contract $eContract, \amap\Subscription $eSubscription, bool $forOther = FALSE, ?int $contract = NULL): void {

	if($eSubscription['paymentsPlannedByCount'] === []) {
		return;
	}

	$t->qs('#'.\amap\SubscriptionUi::getPaymentCountsId($contract))->outerHtml(new \amap\SubscriptionUi()->getPaymentCountChoices(new \util\FormUi(), $eContract, $eSubscription, $contract));
	$t->qs('#'.\amap\SubscriptionUi::getRulePaymentId($contract))->outerHtml(\amap\SubscriptionUi::getSubscribeRulePayment($eContract, $eSubscription, TRUE, $forOther, $contract));

};

/**
 * La réponse à un geste de l'adhérent qui souscrit pour lui-même : le montant sous ses dates, dans le
 * compteur ou sur sa ligne selon que le contrat pose un minimum, puis la marche « Mon engagement »
 * refaite, sa relecture, les dates de son règlement, ses cartes d'échéances et sa somme ; une commande
 * par date chiffre chaque date et sa rangée « Total », ses dates de règlement, ses cartes et la somme
 * qui ajoute la cotisation quand elle renouvelle une adhésion. Une
 * saisie refusée pose en plus son message sous le champ.
 */
new JsonView('planned', function($data, AjaxTemplate $t) use ($viewOrderFigures, $viewPaymentCounts) {

	$eSubscription = $data->eSubscription;
	$uiSubscription = new \amap\SubscriptionUi();

	if($data->fw !== NULL) {
		$t->js()->errors($data->fw);
	}

	if($eSubscription['paymentsPlanned'] !== []) {
		$t->qs('#subscription-rule-dates')->innerHtml(\amap\SubscriptionUi::getSubscribeRuleDates($eSubscription['paymentsPlanned']));
	}

	$viewPaymentCounts($t, $data->eContract, $eSubscription);

	if($data->eContract['profile'] === \amap\Contract::ORDER_BY_DATE) {

		$viewOrderFigures($t, $eSubscription, $eSubscription['cContractProductOffered']);

		// La somme n'est rendue que quand la signature renouvelle une adhésion (`getSubscribeOrder()`).
		if($eSubscription['eMembershipRenewal']->notEmpty()) {
			$t->qs('#subscription-share')->outerHtml($uiSubscription->getSubscribeShare($eSubscription));
		}

	} else {

		$steps = \amap\SubscriptionUi::getSubscribeSteps($data->eContract, $eSubscription);

		$t->qsa('#subscription-counter-amount, .amap-subscription-kept-amount')->innerHtml(\amap\SubscriptionUi::getAmountPlanned($eSubscription['amountShown']));
		$t->qs('#subscription-review')->outerHtml($uiSubscription->getSubscribeReview($eSubscription, FALSE, $steps['dates'], $steps['product'], $steps['membership']));
		$t->qs('#subscription-share')->outerHtml($uiSubscription->getSubscribeShare($eSubscription));

		if($data->eContract->hasAbsencesAtSignature()) {
			$t->qs('#subscription-hosts')->outerHtml($uiSubscription->getDatesHosts(new \util\FormUi(), $eSubscription, FALSE));
		}

	}

});

/**
 * La réponse à un geste de celui qui inscrit un adhérent : la marche « La signature » refaite, sa
 * relecture, ses échéances, ses cartes d'échéances et sa somme, et le nom de la première tuile de
 * « Qui signe ? ». Une commande par date chiffre aussi chaque date de sa grille, sa rangée « Total »
 * et la tuile du montant au-dessus du formulaire. Une saisie refusée pose en plus son message sous
 * le champ.
 */
new JsonView('plannedEnroll', function($data, AjaxTemplate $t) use ($viewOrderFigures, $viewPaymentCounts) {

	$eSubscription = $data->eSubscription;
	$uiSubscription = new \amap\SubscriptionUi();

	if($data->fw !== NULL) {
		$t->js()->errors($data->fw);
	}

	$t->qs('#subscription-review')->outerHtml($uiSubscription->getSubscribeReview($eSubscription, TRUE, \amap\SubscriptionUi::getEnrollStepDates($data->eContract)));
	$t->qs('#subscription-share')->outerHtml($uiSubscription->getSubscribeShare($eSubscription));
	$t->qs('#subscription-sign-title')->innerHtml(\amap\SubscriptionUi::getEnrollSignerTitle($eSubscription['customer']));

	if($data->eContract->hasAbsencesAtSignature()) {
		$t->qs('#subscription-hosts')->outerHtml($uiSubscription->getDatesHosts(new \util\FormUi(), $eSubscription, TRUE));
	}

	if($eSubscription['paymentsPlanned'] !== []) {
		$t->qs('#subscription-rule-dates')->innerHtml(\amap\SubscriptionUi::getSubscribeRuleDates($eSubscription['paymentsPlanned']));
	}

	$viewPaymentCounts($t, $data->eContract, $eSubscription, forOther: TRUE);

	if($data->eContract['profile'] === \amap\Contract::ORDER_BY_DATE) {
		$viewOrderFigures($t, $eSubscription, $eSubscription['cContractProductOffered']);
		$t->qs('#subscription-figure-amount')->innerHtml(\amap\SubscriptionUi::getAmountPlanned($eSubscription['amountShown']));
	}

});

/** La réponse à un geste dans une section du formulaire de plusieurs contrats : son montant, la somme de l'envoi, ses échéances, ses cartes d'échéances et les chiffres de sa grille. */
new JsonView('plannedSelection', function($data, AjaxTemplate $t) use ($viewOrderFigures, $viewPaymentCounts) {

	$eSubscription = $data->eSubscription;
	$contract = $data->eContract['id'];

	if($data->fw !== NULL) {
		$t->js()->errors($data->fw);
	}

	$t->qs('#'.\amap\SubscriptionUi::getSelectionId($contract, 'amount'))->outerHtml(\amap\SubscriptionUi::getSelectionAmount($contract, $eSubscription['amountShown']));
	$t->qs('#subscription-selection-share')->outerHtml(\amap\SubscriptionUi::getSubscribeSelectionShare(count($data->amountsOther) + 1, $data->share));

	if($data->eContract['profile'] === \amap\Contract::ORDER_BY_DATE) {
		$viewOrderFigures($t, $eSubscription, $eSubscription['cContractProductOffered'], $contract);
	}

	if($eSubscription['paymentsPlanned'] !== []) {
		$t->qs('#'.\amap\SubscriptionUi::getSelectionId($contract, 'dates'))->innerHtml(\amap\SubscriptionUi::getSubscribeRuleDates($eSubscription['paymentsPlanned']));
	}

	$viewPaymentCounts($t, $data->eContract, $eSubscription, contract: $contract);

});

/**
 * La réponse à une case de la commande déjà écrite : le montant de sa fiche, en tête chez le
 * producteur et dans la tuile chez l'adhérent, chaque fiche ne portant que l'un des deux, puis les
 * chiffres de sa grille, et le refus d'une case.
 */
new JsonView('plannedOrder', function($data, AjaxTemplate $t) use ($viewOrderFigures) {

	if($data->fw !== NULL) {
		$t->js()->errors($data->fw);
	}

	$t->qsa('#'.\amap\SubscriptionUi::getSignedAmountId())->innerHtml(\amap\SubscriptionUi::getSignedAmount($data->eSubscription));
	$t->qsa('#subscription-amount')->innerHtml(\amap\SubscriptionUi::getAmountPlanned($data->eSubscription['amountShown']));

	$viewOrderFigures($t, $data->eSubscription, $data->eSubscription['cContractProductOrder']);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = [];
	$membershipManaged = $data->eStructureAmap->canManage();

	foreach($data->cCustomer as $eCustomer) {
		$results[] = \amap\SubscriptionUi::getAutocompleteCustomer($eCustomer, $data->withEmail, $eCustomer['membershipMissing'], $membershipManaged, $eCustomer['contractHeld']);
	}

	$t->push('results', $results);

});

new HtmlView('getEngagement', function($data, PdfTemplate $t) {

	$t->title = \amap\PdfUi::getEngagementFilename($data->e);

	echo new \amap\PdfUi()->getEngagement($data->e, $data->cSubscriptionDistribution, $data->cSubscriptionPayment, $data->date);

});

new AdaptativeView('/amap/{id@int}/rappels/arreter', function($data, BaseTemplate $t) {

	$t->title = s("Rappels de {value}", $data->eStructure['name']);
	$t->header = '';
	$t->metaNoindex = TRUE;

	// La colonne des pages publiques de l'AMAP, celle du formulaire d'adhésion.
	\Asset::css('amap', 'membershipRequest.css');

	echo '<div class="amap-request-public">';
		if($data->eCustomerStop->notEmpty()) {
			echo new \amap\RemindUi()->getStop($data->eStructure, $data->stopped, $data->key);
		} else {
			echo new \amap\RemindUi()->getUnsubscribe($data->eStructure, $data->eSubscription, $data->key);
		}
	echo '</div>';

});

new AdaptativeView(['doUnsubscribe', 'doResubscribe'], function($data, AjaxTemplate $t) {

	$t->qs('#amap-remind-unsubscribe')->innerHtml(new \amap\RemindUi()->getUnsubscribeState($data->eStructure, $data->eSubscription, $data->key));

});

new AdaptativeView(['doStopDistribution', 'doResumeDistribution'], function($data, AjaxTemplate $t) {

	$t->qs('#amap-remind-stop')->innerHtml(new \amap\RemindUi()->getStopState($data->eStructure, $data->stopped, $data->key));

});
?>
