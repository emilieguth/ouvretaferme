<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \loan\RealignmentUi()->create($data->e, $data->acceptProof, $data->fwDate, $data->tosFeature);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \loan\RealignmentUi()->update($data->e);

});

// Les champs que la date propose ne changent qu'avec elle, et pas s'ils ont été modifiés depuis : ils effaceraient sinon ce
// qu'on vient d'y taper. Une date refusée le dit sous elle, par la même chaîne que l'envoi, et éteint les deux phrases
// qu'elle nourrit. Seule la réponse de la dernière demande s'applique (`LoanForm.Calculate`)
new JsonView('calculate', function($data, AjaxTemplate $t) {

	if($data->propose) {

		foreach($data->proposed as $property) {
			$t->qs('#loan-realignment-form [name="'.$property.'"]')->value($data->proposal[$property]);
		}

		$t->qs('#loan-realignment-remaining')->outerHtml(new \loan\RealignmentUi()->getRemaining($data->remaining));

		if($data->fwDate !== NULL) {
			$t->js()->errors($data->fwDate);
		}

	}

	$t->qs('#loan-realignment-payment')->outerHtml(new \loan\RealignmentUi()->getPayment($data->payment));

});
?>
