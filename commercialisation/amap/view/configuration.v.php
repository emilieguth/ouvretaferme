<?php
new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \amap\ConfigurationUi()->update($data->e);
});

new AdaptativeView('updateWindow', function($data, PanelTemplate $t) {
	return new \amap\ConfigurationUi()->updateWindow($data->e);
});

/**
 * Les trois « Enregistrer » de la page des permanences, chacun ne rendant que ce qui change chez lui.
 *
 * Un `ReloadAction` rejoue la page entière en ajax : le formulaire qu'on n'a pas enregistré repartirait
 * du serveur, et la saisie en cours serait perdue sous un bandeau vert. C'est la seule page du produit
 * qui porte plusieurs formulaires, donc la seule où l'un peut effacer l'autre.
 */
new AdaptativeView('doUpdateDuties', function($data, AjaxTemplate $t) {

	$t->qs('#amap-duty-list')->outerHtml(new \amap\ConfigurationUi()->getDutyListForm($data->e, $data->duties, $data->cPointDuty, $data->fingerprint, $data->cDistribution->count(), $data->upcomingDuties));
	$t->js()->success('amap', $data->fqn);

});

new AdaptativeView('doUpdateDutySettings', function($data, AjaxTemplate $t) {

	// Aucun HTML : les champs portent déjà à l'écran ce qui vient d'être écrit, et rien d'autre sur
	// la page ne les lit. Forme de `selling/view/customer.v.php:58`.
	$t->js()->success('amap', 'Configuration::dutySignupUpdated');

});

new AdaptativeView('doUpdateDutyEmails', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Configuration::dutyEmailsUpdated');

});

new AdaptativeView('doUpdateRemind', function($data, AjaxTemplate $t) {

	// Rappels éteints, le formulaire ne porte pas le délai de la distribution, ni ce qui se dit sous lui.
	if($data->e->hasFeature('remind')) {
		$t->qs('#amap-remind-late')->outerHtml(\amap\ConfigurationUi::getRemindLate($data->cProducerLate));
	}

	$t->qs('#amap-remind-mails')->outerHtml(new \amap\ConfigurationUi()->getRemindMails($data->remindExamples, $data->cCustomize));
	$t->js()->success('amap', 'Configuration::remindUpdated');

});

new AdaptativeView('doUpdateFormField', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\ConfigurationUi::getFormFieldRowId($data->field))->outerHtml(\amap\ConfigurationUi::getFormFieldRow($data->e, $data->field));
	$t->js()->success('amap', $data->fqn);

});

new AdaptativeView('doUpdateFormEmail', function($data, AjaxTemplate $t) {

	$t->qs('#amap-form-email')->outerHtml(\amap\ConfigurationUi::getFormEmailRow($data->e));
	$t->js()->success('amap', $data->fqn);

});

new AdaptativeView('doUpdateFormCapacity', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Configuration::formCapacityUpdated');

});

new AdaptativeView('doUpdateFormConfirmDays', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Configuration::formConfirmDaysUpdated');

});

// L'éditeur porte déjà à l'écran le texte qui vient d'être écrit, et rien d'autre sur la page ne le lit.
new AdaptativeView('doUpdateFormWelcome', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Configuration::formWelcomeUpdated');

});

// Le texte de la charte porte déjà à l'écran ce qui vient d'être écrit, et rien d'autre sur l'écran
// de la charte ne le lit.
new AdaptativeView('doUpdateCharter', function($data, AjaxTemplate $t) {

	$t->js()->success('amap', 'Configuration::charterUpdated');

});

new AdaptativeView('doUpdateCharterFile', function($data, AjaxTemplate $t) {

	$t->qs('#amap-charter-file')->outerHtml(\amap\ConfigurationUi::getCharterFile($data->eStructure, $data->e));
	$t->js()->success('amap', $data->fqn);

});

new AdaptativeView('doUpdateFeatures', function($data, AjaxTemplate $t) {

	$t->qs('#'.\amap\ConfigurationUi::getFeatureId($data->feature))->outerHtml(\amap\ConfigurationUi::getFeature($data->e, $data->feature));

	if($data->charter) {
		$t->qs('#'.\amap\ConfigurationUi::getFeatureId('charter'))->outerHtml(\amap\ConfigurationUi::getFeature($data->e, 'charter'));
	}

	if($data->form) {
		$t->qs('#'.\amap\ConfigurationUi::getFeatureId('form'))->outerHtml(\amap\ConfigurationUi::getFeature($data->e, 'form'));
	}

	if($data->calendar) {
		$t->qs('#'.\amap\ConfigurationUi::getCalendarCardId())->outerHtml(\amap\ConfigurationUi::getCalendarCard($data->e));
	}

	// Une fonctionnalité ajoute ou retire des pages à un menu, donc la liste de son onglet dans la rangée, et sous
	// 768 px son jeton dans la barre du bas, qui passe du lien à la feuille quand le menu gagne une deuxième page.
	// La barre et le panneau de ses feuilles repartent entiers, pour la raison que donne la page.
	$amapUi = new \structure\StructureAmapUi();
	$tabs = $amapUi->getGroupTabs($data->eStructure, $data->amapMenus);
	$tokens = $amapUi->getBarTabs($tabs, 'settings', '');

	$t->qs('.community-tabs-row')->outerHtml(\structure\StructureCommunityUi::getTabsRow($tabs, 'settings'));
	$t->qs('.structure-bar')->outerHtml(\structure\StructureCommunityUi::getBar($tokens));
	$t->qs('#structure-nav')->outerHtml(\structure\StructureCommunityUi::getBarSheets($tokens));
	$t->js()->success('amap', $data->fqn);

});

new AdaptativeView('/amap/{id@int}/charte', function($data, AmapTemplate $t) {

	$t->title = s("La charte de {value}", $data->eStructure['name']);
	$t->canonical = \amap\ConfigurationUi::urlCharterAbsolute($data->eStructure);
	$t->subNav = 'membership';

	// L'adhérent lit la charte dans l'onglet Adhésion (`page/configuration.p.php`). Le retiré, qui n'a que son
	// tableau de bord, la lit dans son espace, et le visiteur sans espace, qui n'a pas le menu
	// (`MenuLib::getAmapGroupMenus()`), sur une page à elle : sa bande n'a donc pas la vignette de Mon espace.
	if(array_key_exists('amap-space', $data->amapMenus)) {
		$t->nav = 'amap-space';
		$t->mainTitle = \amap\HomeUi::getTitle();
		$t->spaceTab = TRUE;
	} else {
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Charte"));
	}

	echo new \amap\ConfigurationUi()->getCharter($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('/ferme/{id}/configuration/formulaire', function($data, AmapTemplate $t) {

	$t->title = s("Le formulaire d'adhésion de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlForm($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Formulaire d'adhésion"), back: \amap\ConfigurationUi::urlFeatures($data->e), backLabel: s("Paramètres"), level: $t->getTitleLevel());

	$uiConfiguration = new \amap\ConfigurationUi();

	echo $uiConfiguration->getFormForm($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('/ferme/{id}/configuration/fonctionnalites', function($data, AmapTemplate $t) {

	$t->title = s("Les paramètres de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlFeatures($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Paramètres"), tools: \amap\HelpUi::getButton('settings', $data->help), level: $t->getTitleLevel());

	echo new \amap\ConfigurationUi()->getSettings($data->eStructure, $data->eMemberOnline, $data->eConfiguration, $data->cPoint, $data->admins, $data->adminInvites, $data->startDone, $data->help);

});

new AdaptativeView('/ferme/{id}/configuration/charte', function($data, AmapTemplate $t) {

	$t->title = s("La charte de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlCharterSettings($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Charte"), back: \amap\ConfigurationUi::urlFeatures($data->e), tools: \amap\HelpUi::getButton('settings-charter', $data->help), backLabel: s("Paramètres"), level: $t->getTitleLevel());

	echo new \amap\ConfigurationUi()->getCharterForm($data->eStructure, $data->eConfiguration);

});

new AdaptativeView('/ferme/{id}/configuration/cotisation', function($data, AmapTemplate $t) {

	$t->title = s("La cotisation de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlMembership($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Cotisation"), back: \amap\ConfigurationUi::urlFeatures($data->e), backLabel: s("Paramètres"), level: $t->getTitleLevel());

	echo new \amap\ConfigurationUi()->getMembershipForm($data->eConfiguration);

	if($data->eConfiguration['emailMembership']) {
		echo new \amap\ConfigurationUi()->getMembershipMail($data->eMembershipExample, $data->eCustomize);
	}

});

new AdaptativeView('/ferme/{id}/configuration/permanences', function($data, AmapTemplate $t) {

	$t->title = s("Les permanences de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlDuty($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Permanences"), back: \amap\ConfigurationUi::urlFeatures($data->e), backLabel: s("Paramètres"), level: $t->getTitleLevel());

	echo new \amap\ConfigurationUi()->getDutyPage($data->eConfiguration, $data->duties, $data->cPointDuty, $data->fingerprint, $data->cDistribution->count(), $data->upcomingDuties);

});

new AdaptativeView('/ferme/{id}/configuration/rappels', function($data, AmapTemplate $t) {

	$t->title = s("Les rappels aux adhérents de {value}", $data->e['name']);
	$t->canonical = \amap\ConfigurationUi::urlRemind($data->e);
	$t->nav = 'settings';

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Rappels aux adhérents"), back: \amap\ConfigurationUi::urlFeatures($data->e), tools: \amap\HelpUi::getButton('settings-remind', $data->help), backLabel: s("Paramètres"), level: $t->getTitleLevel());

	echo new \amap\ConfigurationUi()->getRemindForm($data->eConfiguration, $data->cProducerLate);
	echo new \amap\ConfigurationUi()->getRemindMails($data->remindExamples, $data->cCustomize);

});
?>
