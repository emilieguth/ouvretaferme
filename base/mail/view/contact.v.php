<?php
new AdaptativeView('createCollection', function($data, PanelTemplate $t) {
	return new \mail\ContactUi()->createCollection($data->eStructure);
});

new JsonView('export', function($data, AjaxTemplate $t) {
	$t->qs('#contact-export')->innerHtml(new \mail\ContactUi()->getExport($data->eStructure, $data->cContact));
	$t->qs('#contact-export-link')->hide();
});

new AdaptativeView('/optIn/{structure}/{checksum}', function($data, BaseTemplate $t) {

	$form = new \util\FormUi();

	$t->title = s("Recevoir les communications par e-mail d'un producteur");
	$t->header = '<h1 id="contact-optin-title" class="text-center">'.$t->title.'</h1>';

	$h = $form->openAjax('/mail/contact:doUpdateOptInByEmail', ['id' => 'contact-optin']);
		$h .= $form->hidden('id', $data->eStructure['id']);
		$h .= $form->hidden('checksum', $data->checksum);
		$h .= $form->group(
			s("Producteur"),
			\structure\StructureUi::getRealLogo($data->eStructure, '3rem').'  '.encode($data->eStructure['name'])
		);
		$h .= '<div style="width: 3rem; position: absolute; right: 5rem; top: 2rem;">';
			$h .= \Asset::svg('main','friends/poule.svg');
		$h .= '</div>';
		if($data->input !== NULL) {
			$h .= $form->hidden('input', $data->input);
			$h .= $form->group(
				s("Votre adresse e-mail"),
				encode($data->email)
			);
		} else {
			$h .= $form->group(
				s("Votre adresse e-mail"),
				$form->text('email')
			);
		}
		$h .= $form->group(
			s("Recevoir les communications"),
			$form->yesNo('consent', $data->consent, [
				'yes' => s("Oui, les recevoir"),
				'no' => s("Ne rien recevoir")
			])
		);
		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);
	$h .= $form->close();

	echo $h;

});

new AdaptativeView('doUpdateOptInByEmail', function($data, AjaxTemplate $t) {

	$h = '<div>';
		$h .= '<div class="text-center">';
			if($data->consent) {
				$title = s("Votre abonnement a bien été enregistré !");
				$h .= '<h3>'.s("Vous recevrez désormais les communications par e-mail de ce producteur.").'</h3>';
			} else {
				$title = s("Votre désabonnement a bien été enregistré !");
				$h .= '<h3>'.s("Vous ne recevrez plus de communication par e-mail de la part de ce producteur.").'</h3>';
			}
			$h .= '<br/><br/>';
		$h .= '</div>';
		$h .= \Asset::image('main', 'producers.webp', ['style' => 'width: 50rem; display: block; margin: auto;']);
	$h .= '</div>';

	$t->qs('#contact-optin-title')->innerHtml($title);
	$t->qs('#contact-optin')->outerHtml($h);

});

new JsonView('doUpdateActive', function($data, AjaxTemplate $t) {
	$t->qs('#contact-active-switch-'.$data->e['id'])->toggleSwitch('post-active', [TRUE, FALSE]);
});

new JsonView('doUpdateNewsletter', function($data, AjaxTemplate $t) {
	$t->qs('#contact-newsletter-switch-'.$data->e['id'])->toggleSwitch('post-newsletter', [TRUE, FALSE]);
});

new AdaptativeView('updateOptIn', function($data, PanelTemplate $t) {
	return new \mail\ContactUi()->updateOptIn($data->cContact);
});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = $data->cContact->makeArray(fn($eContact) => \mail\ContactUi::getAutocomplete($eContact));

	if($data->hasNew) {
		$results[] = \mail\ContactUi::getAutocompleteCreate($data->eStructure);
	}

	$t->push('results', $results);

});

new AdaptativeView('doNewsletter', function($data, AjaxTemplate $t) {

	$t->qs('#newsletter-form')->outerHtml('<div class="util-block-success util-flash">'.\mail\AlertUi::getSuccess('Contact::createdNewsletter').'</div>');

});
?>
