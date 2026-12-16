<?php

new AdaptativeView('/@/facturation-electronique/e-reporting/', function($data, StructureTemplate $t) {

	$t->nav = 'invoicing';
	$t->subNav = 'e-reporting';

	$t->title = s("Le e-reporting");
	$t->canonical = \structure\StructureUi::urlInvoicingReporting($data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("E-reporting"),
		logo: Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 3rem'])
	);

	$start = '<p>'.s("Le <i>e-reporting</i> concerne la transmission à l'administration fiscale des données de transactions avec vos clients non professionnels et de vos transactions internationales.").'</p>';

	$start .= '<h3>'.s("Quand cette obligation entrera t-elle en vigueur ?").'</h3>';

	$start .= '<p>'.s("L'obligation entrera en vigueur le <span>1<sup>er</sup> septembre 2027</span> pour les petites et moyennes entreprises telles que la vôtre.", ['span' => '<span style="font-weight: bold; text-transform: uppercase">']).'</p>';
	$start .= '<p><i>'.s("Il n'y a donc pas d'urgence !").'</i></p>';

	$start .= '<h3>'.s("Quelles seront les informations à transmettre ?").'</h3>';

	$start .= '<p>'.s("L’obligation d’e-reporting s'appliquera aux opérations non concernées par la facturation électronique.").'</p>';
	$start .= '<p>'.s("En pratique, vous devrez déclarer le chiffre d'affaire réalisé chaque jour, réparti par taux de TVA pour des ventes de bien et prestations de service auprès de vos clients non professionnels et auprès d'opérateurs étrangers.").'</p>';

	$start .= '<h3>'.s("Quand le e-reporting sera t-il disponible sur {siteName} ?").'</h3>';

	$start .= '<p>'.s("Une phase pilote sera proposée sur {siteName} début 2027, via la plateforme agréée {value} que vous utilisez déjà pour la facturation électronique.", \invoicing\PlatformUi::name()).'</p>';

	$start .= '<h3>'.s("Comment cela va t-il se passer ?").'</h3>';

	$start .= '<p>'.s("Si vous utilisez {siteName} comme logiciel de facturation et de gestion de caisse, <b>{siteName} sera en mesure de calculer automatiquement les données à transmettre dans le cadre du <i>e-reporting</i></b>.").'</p>';
	$start .= '<p>'.s("Voici nos recommandations pour que cette nouvelle obligation soit simple à mettre en place sur votre structure :").'</p>';
	$start .= '<ul>';
		$start .= '<li>'.s("Saisissez toutes vos ventes sur {siteName} pour que le logiciel ait une vue d'ensemble de votre activité").'</li>';
		$start .= '<li>'.s("Soyez rigoureux dans la gestion de la TVA").'</li>';
		$start .= '<li>'.s("Séparez clairement vos ventes à vos clients professionnels et particuliers").'</li>';
		$start .= '<li>'.s("<link>Utilisez les cahiers de caisse</link> (qui vous permettent par ailleurs de satisfaire à l'obligation légale de tenue de caisse !)", ['link' => '<a href="'.\structure\StructureUi::urlCash().'">']).'</li>';
	$start .= '</ul>';

	$button = '<a href="https://www.francenum.gouv.fr/guides-et-conseils/pilotage-de-lentreprise/dematerialisation-des-documents/facturation-1" target="_blank" class="btn btn-outline-primary">';
		$button .= s("Plus d'informations sur francenum.gouv.fr");
	$button .= '</a>';

	echo \main\DesignUi::getStartPoster(
		title: s("Le e-reporting avec {siteName}"),
		content: $start,
		buttons: $button
	);


});
