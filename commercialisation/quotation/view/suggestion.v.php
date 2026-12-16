<?php
new AdaptativeView('/ferme/{id}/releves-de-prix', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'quotation';
	// L'entrée de menu suit l'onglet ouvert : `\quotation\QuotationUi::urlView()` la rend juste au
	// chargement, mais une navigation ajax ne repasse pas par elle — c'est cette
	// cible que l'instruction `updateHeader` recopie dans le href.
	$t->subNavTarget = \quotation\QuotationUi::url($data->eStructure);

	$t->title = s("Relevés de prix");

	$t->mainTitle = new \quotation\SuggestionUi()->getTitle($data->eStructure);

	// L'onglet quitté est celui qu'on rouvre : le menu y renvoie à la connexion
	// suivante, comme pour les autres view*.
	\structure\MemberLib::setView('viewQuotation', $data->eStructure, \structure\Member::ME);

	$ui = new \quotation\SuggestionUi();

	if($data->covered === FALSE) {
		echo '<div class="util-block-info">'.s("Les relevés de prix ne sont pas encore ouverts à votre pays. Ils ne couvrent aujourd'hui que la France et la Belgique, les prix ne pouvant se comparer d'une devise à l'autre.").'</div>';
		return;
	}

	// Le pays avant tout : c'est lui qui décide de la zone à laquelle les prix sont
	// rattachés et du pays de cotation. Le confirmer est définitif, et le demander
	// après coup obligerait à refaire tous les arrêtés d'une ferme.
	if($data->eStructure->isVerifiedCountry() === FALSE) {
		echo $ui->getStart($data->reference);
		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);
		return;
	}

	// La réciprocité se demande avant tout le reste : consulter les prix des autres
	// suppose d'accepter de partager les siens.
	if($data->eStructure['consentData'] !== TRUE) {
		echo $ui->getStart($data->reference);
		echo new \structure\StructureUi()->getConsentDataForm($data->eStructure);
		return;
	}

	// Les onglets après les questions d'entrée : tant qu'il n'y a ni consentement ni
	// référentiels, il n'y a rien à lire de l'autre côté.
	echo $ui->getTabs($data->eStructure, 'prices', $data->regions);

	// Tant que la structure n'a pas choisi ses référentiels, on ne lui montre que la
	// question : un formulaire qu'on n'a pas demandé ne se remplit pas.
	if($data->identity !== []) {
		echo $ui->getStart($data->reference);
		echo $ui->getIdentityForm($data->eStructure, $data->identity);
		return;
	}

	// La porte, et non un encart : tant que la ferme n'a pas dit ce qu'elle produit, il
	// n'y a rien d'autre à lui montrer. Elle s'ouvre aussi quand un de ses réseaux a
	// ajouté une filière depuis sa dernière réponse — la liste entière lui est reposée,
	// pré-cochée, parce que le formulaire remplace ce qu'elle suit par ce qu'il poste.
	if($data->sectors === NULL or $data->eSectorAdded->notEmpty()) {

		if($data->sectors === NULL) {
			echo $ui->getStart($data->reference);
		}

		echo $ui->getSectorsForm($data->eStructure, $data->cSector, $data->followed, $data->eSectorAdded);
		return;
	}

	if($data->contributed > 0) {
		echo '<div class="util-block-success">'.p("Le prix que vous aviez renseigné avant votre inscription a été enregistré.", "Les {value} prix que vous aviez renseignés avant votre inscription ont été enregistrés.", $data->contributed).'</div>';
	}

	// Le conteneur sert à la confirmation des prix : elle réécrit l'état en même
	// temps qu'elle remplace le formulaire.
	echo '<div id="quotation-status">'.$ui->getStatus($data->eStructure, $data->status, $data->first, $data->automatic).'</div>';

	echo $ui->getContribution($data->eStructure, $data->cAffiliation ?? new \Collection(), $data->confirmable);

	echo $ui->getForm($data->eStructure, $data->cQuotation, $data->eConfiguration, $data->automatic);

});

new AdaptativeView('/releves-de-prix/rappel/{structure}/{checksum}', function($data, BaseTemplate $t) {

	$t->title = s("Rappel des relevés de prix");
	$t->header = '<h1 class="text-center">'.$t->title.'</h1>';

	echo '<div id="quotation-alert-unsubscribe">';
		if($data->subscribed) {
			echo new \quotation\MailUi()->getUnsubscribe($data->eStructure, $data->checksum);
		} else {
			echo new \quotation\MailUi()->unsubscribed($data->eStructure);
		}
	echo '</div>';

});

new AdaptativeView('doUnsubscribe', function($data, AjaxTemplate $t) {

	$t->qs('#quotation-alert-unsubscribe')->innerHtml(new \quotation\MailUi()->unsubscribed($data->eStructure));

});

/**
 * La confirmation efface le formulaire et met le message à sa place.
 *
 * Pas de ReloadAction : elle rouvrirait le formulaire, et le producteur qui vient
 * de valider deux cent cinquante champs les retrouverait tels quels, sans savoir
 * si son envoi a abouti. Rien n'est mémorisé pour autant — revenir sur la page
 * réaffiche le formulaire normalement.
 */
new AdaptativeView('doUpdatePrices', function($data, AjaxTemplate $t) {

	$ui = new \quotation\SuggestionUi();

	$t->qs('#quotation-status')->innerHtml($ui->getStatus($data->e, $data->status));
	$t->qs('#quotation-entry')->outerHtml($ui->getConfirmed($data->e));

});

/**
 * Les gestes qui ne touchent qu'une ligne remplacent cette ligne et rien d'autre :
 * les prix tapés ailleurs dans le formulaire et pas encore confirmés restent là.
 */
new AdaptativeView('doUpdateTracking', function($data, AjaxTemplate $t) {

	$t->qs('#quotation-entry-row-'.$data->eQuotation['id'])->outerHtml(new \quotation\SuggestionUi()->getRowRefreshed($data->e, $data->eQuotation));
	$t->js()->closePanel('#panel-quotation-tracking');

});

new AdaptativeView('doUpdatePause', function($data, AjaxTemplate $t) {

	$t->qs('#quotation-entry-row-'.$data->eQuotation['id'])->outerHtml(new \quotation\SuggestionUi()->getRowRefreshed($data->e, $data->eQuotation));
	$t->qs('#quotation-status')->innerHtml(new \quotation\SuggestionUi()->getStatus($data->e, $data->status, automatic: $data->automatic));

});

new AdaptativeView('doUpdateProducts', function($data, AjaxTemplate $t) {

	$t->qs('#quotation-entry-row-'.$data->eQuotation['id'])->outerHtml(new \quotation\SuggestionUi()->getRowRefreshed($data->e, $data->eQuotation));
	$t->js()->closePanel('#panel-quotation-products');
	$t->js()->success('quotation', 'Product::attached');

});

new AdaptativeView('doAnswerSuggestion', function($data, AjaxTemplate $t) {

	$t->qs('#quotation-entry-row-'.$data->eQuotation['id'])->outerHtml(new \quotation\SuggestionUi()->getRowRefreshed($data->e, $data->eQuotation));
	$t->js()->success('quotation', 'Product::attached');

});

new AdaptativeView('confirmTracking', function($data, PanelTemplate $t) {

	return new \quotation\SuggestionUi()->confirmTracking($data->e, $data->eQuotation);

});

new AdaptativeView('updateProducts', function($data, PanelTemplate $t) {

	return new \quotation\SuggestionUi()->updateProducts($data->e, $data->eQuotation, $data->cProduct, $data->cUnit, $data->cPlant);

});

new AdaptativeView('updateSettings', function($data, PanelTemplate $t) {

	return new \quotation\SuggestionUi()->updateSettings($data->e, $data->cSector, $data->followed);

});
?>
