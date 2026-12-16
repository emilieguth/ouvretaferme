<?php
new AdaptativeView('/ferme/{id}/releves-de-prix/resultats', function($data, StructureTemplate $t) {

	$t->nav = 'analyze-commercialisation';
	$t->subNav = 'quotation';
	$t->subNavTarget = \quotation\QuotationUi::url($data->eStructure).'/resultats';

	$t->title = s("Résultats des relevés de prix");

	$t->mainTitle = new \quotation\SuggestionUi()->getTitle($data->eStructure);

	$ui = new \quotation\ResultUi();

	echo new \quotation\SuggestionUi()->getTabs($data->eStructure, 'results', $data->regions);

	// Le pays avant tout, comme sur l'écran de saisie : la zone de comparaison en
	// découle, et des relevés de prix servis sans pays confirmé comparerait la ferme à un
	// panel dont elle ne fait peut-être pas partie.
	if($data->eStructure->isVerifiedCountry() === FALSE) {
		echo new \quotation\SuggestionUi()->getStart($data->reference);
		echo new \structure\StructureUi()->getLegalForm($data->eStructure, onlyCountry: TRUE);
		return;
	}

	if($data->eStructure['consentData'] !== TRUE) {
		echo new \structure\StructureUi()->getConsentDataForm($data->eStructure);
		return;
	}

	// Même porte que sur l'écran de saisie : sans identité complète, les relevés de
	// prix ne s'ouvrent pas. La refermer ici aussi est le seul moyen qu'elle serve —
	// l'onglet des résultats se tape et se met en favori.
	if($data->identity !== []) {
		echo new \quotation\SuggestionUi()->getIdentityForm($data->eStructure, $data->identity);
		return;
	}

	if($data->eQuotation->exists()) {
		$t->mainTitle = $ui->getProductTitle($data->eStructure, $data->eQuotation, $data->filters);
		echo $ui->getProduct($data->eStructure, $data->eQuotation, $data->filters, $data->date);
		return;
	}

	$synthesis = new \quotation\SynthesisUi();

	// Toute la barre disparaît pour qui ne transmet pas ses prix : recherche, circuit,
	// mode de production, périmètre et base choisissent à quoi l'on se compare, et
	// c'est ce que la réciprocité rend. Il reste la médiane nationale, ouverte à tous.
	if($data->contributor) {

		echo $synthesis->getBar(
			$data->eStructure,
			$data->filters,
			$data->counts,
			$data->cSector,
			$data->contributor,
			$data->sectors,
			$data->plants,
			$data->listed,
			$data->cQuotation->count()
		);

	}

	if($data->cQuotation->empty()) {
		echo $ui->getEmpty($data->filters, $data->eStructure);
		return;
	}

	// La période d'évolution et le téléchargement portent sur toute la liste : ils se rangent à
	// droite du titre, comme sur les écrans voisins.
	$download = ($data->contributor and $data->filters['mine'] === FALSE) ? \quotation\PdfUi::getLink($data->eStructure, $data->filters, btn: 'btn-outline-secondary') : '';

	$t->mainTitle = new \quotation\SuggestionUi()->getTitle($data->eStructure, $ui->getEvolutionChip($data->eStructure, $data->filters).$download);

	if($data->contributor and $data->filters['mine']) {

		echo $synthesis->getBlock(
			$data->filters,
			$data->date,
			$data->summary,
			$data->positions,
			$data->baseRespondents
		);

		echo $synthesis->getPodiums($data->filters, $data->podiums);

	}

	if($data->contributor === FALSE or $data->filters['mine'] === FALSE) {

		echo $ui->getSummary(
			$data->respondents,
			$data->cQuotation,
			$data->date,
			$data->offSeason
		);

	}

	echo new \quotation\TableUi()->getTable($data->eStructure, $data->cQuotation, $data->cSector, $data->filters, $data->search, $data->contributor, $data->norm);

	echo \main\DesignUi::getCallout('info', \quotation\ResultUi::getDisclaimer(), 'mt-1');

	if($data->contributor and $data->filters['mine']) {
		echo '<div class="util-signature-mascot">'.\Asset::svg('main', 'friends/papillon-jaune.svg').'</div>';
	}


});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \quotation\ResultUi()->getSuggestions(
		$data->eStructure,
		$data->filters,
		$data->contributor,
		$data->sectors,
		$data->cSector,
		$data->plants,
		$data->query
	));

});
?>
