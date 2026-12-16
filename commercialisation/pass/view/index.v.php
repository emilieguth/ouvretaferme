<?php
new AdaptativeView('/ferme/{id}/abonnements', function($data, StructureTemplate $t) {

	$t->title = s("Abonnements {value}", \entry\IntentionUi::of($data->eStructure['name'], lower: FALSE));
	$t->canonical = \structure\StructureUi::urlSellingPasses($data->eStructure);

	$t->nav = 'selling';
	$t->subNav = 'pass';

	// Sans offre, « Nouvel abonnement » est le geste de la bande de la console vide, et la tête ne le redouble pas
	$t->mainTitle = \pass\OfferUi::getConsoleTitle($data->eStructure, $data->canCreate and $data->cOffer->notEmpty());

	echo new \pass\OfferUi()->getConsole($data->eStructure, $data->cOffer, $data->ccPass, $data->cOfferArchived, $data->lateDates, $data->nextDates, $data->canCreate, $data->search, $data->owedOnly, $data->cPassEnded, $data->owed);

});
?>
