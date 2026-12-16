<?php
/**
 * Les écrans de la page publique des formations d'un réseau, dans le gabarit public des relevés :
 * ni menu de structure, ni conteneur d'écran produit, le bandeau du réseau à la place de l'en-tête.
 * Intégrée au site du réseau (`?embed`), la page perd aussi la navigation, le bandeau et le pied.
 */
function learningPublicTemplate(BaseTemplate $t, \structure\Structure $eStructureCommunity, \structure\Community $eCommunity, bool $embed): \learning\DatePublicUi {

	$t->mainContainer = FALSE;
	$t->header = '';
	$t->template .= ' presentation learning-public';

	if($embed) {
		$t->template .= ' learning-embed';
	}

	$t->title = s("Formations de {value}", $eStructureCommunity['name']);

	return new \learning\DatePublicUi($eStructureCommunity, $eCommunity, $embed);

}

new AdaptativeView('/reseau/{fqn}/formations', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	echo $ui->getPage($ui->getList($data->cCourseDated, $data->cCourse, $data->diagnostic, $data->eDiagnostic).$ui->getFaqAccess($data->faqs));

});

new AdaptativeView('/reseau/{fqn}/faq', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = s("Questions fréquentes de {value}", $data->eStructureCommunity['name']);

	$faqUi = new \learning\FaqUi();

	$h = $faqUi->getNetworkHero($data->faqs, $ui->url(\learning\DatePublicUi::urlList($data->eCommunity)));
	$h .= $faqUi->getNetworkBody($data->cccFaq, $data->faqs, $data->withCourse);

	echo $ui->getPage($h, band: TRUE);

});

new AdaptativeView('/reseau/{fqn}/formations/{date}', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = $data->e['date']['course']['name'];

	$page = $ui->getSteps($data->e, $data->step, $data->status, $data->cChapter, $data->cStaff, $data->online, $data->cDateOther);

	echo $ui->getPage($page, withBanner: FALSE);

});

/**
 * Une autre date choisie dans la colonne de droite : ne se remplace que ce qui dépend de la date, la
 * formation lue restant à sa place, puis l'adresse de la date entre dans l'historique, avec le
 * contexte qu'un rechargement relit (précédent : `production/aid/view/aid.v.php`). La liste des
 * dates finit la page au téléphone : la vue remonte à l'encart, qui s'éclaire. La réponse est celle
 * de l'adresse nue du lien (`DatePublicUi::getOther()`), que rendrait aussi un rechargement.
 */
new JsonView('/reseau/{fqn}/formations/{date}/:side', function($data, AjaxTemplate $t) {

	$ui = new \learning\DatePublicUi($data->eStructureCommunity, $data->eCommunity, $data->embed);

	$eDate = $data->e['date'];
	$url = $ui->url(\learning\DatePublicUi::urlDate($data->eCommunity, $eDate));

	$t->qs('#learning-public-state')->outerHtml($ui->getState($eDate, $data->cDateOther->notEmpty()));
	$t->qs('#learning-public-side')->innerHtml($ui->getSide($eDate, $data->cDateOther, $data->online));
	$t->qs('#learning-public-summary')->scrollTo('nearest', 'smooth');
	$t->js()->highlight(['#learning-public-summary']);
	$t->js()->pushHistory($url);
	$t->qs('body')->setAttribute('data-context', $url);

});

new AdaptativeView('/reseau/{fqn}/inscription/{token}', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = $data->eDateEnrollment['date']['course']['name'];

	echo $ui->getPage($ui->getEnrollment($data->eDateEnrollment), withBanner: FALSE);

});

new AdaptativeView('accountRequired', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = $data->eDateEnrollment['date']['course']['name'];

	echo $ui->getPage($ui->getAccountRequired($data->eDateEnrollment, $data->logged), withBanner: FALSE);

});

new AdaptativeView('/reseau/{fqn}/inscription/{token}/avis', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = $data->eDateEnrollment['date']['course']['name'];

	echo $ui->getPage($ui->getReview($data->eDateEnrollment, $data->eReview), withBanner: FALSE);

});

/**
 * L'avis envoyé ou retiré remplace le formulaire, sans changer d'adresse : le lien de l'e-mail reste
 * celui qui rouvre le formulaire.
 */
new JsonView([
	'/reseau/{fqn}/inscription/{token}/avis/:doReview',
	'/reseau/{fqn}/inscription/{token}/avis/:doDelete'
], function($data, AjaxTemplate $t) {

	$ui = new \learning\DatePublicUi($data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->qs('#learning-public-review')->outerHtml($ui->getReviewSent($data->eDateEnrollment, $data->eReview, $data->deleted));

});

new AdaptativeView('/reseau/{fqn}/inscription/{token}/questionnaire', function($data, BaseTemplate $t) {

	$ui = learningPublicTemplate($t, $data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->title = $data->eDateEnrollment['date']['course']['name'];

	echo $ui->getPage($ui->getSurvey($data->eDateEnrollment, $data->cSurveyQuestion), withBanner: FALSE);

});

/**
 * Le remerciement remplace le formulaire, sur la même adresse : rouvert, le lien dit que la personne
 * a déjà répondu.
 */
new JsonView('/reseau/{fqn}/inscription/{token}/questionnaire/:doSurvey', function($data, AjaxTemplate $t) {

	$ui = new \learning\DatePublicUi($data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->qs('#learning-public-survey')->outerHtml($ui->getSurveySent($data->eDateEnrollment));

});

/**
 * L'écran « envoyé » remplace le formulaire, sans changer d'adresse : il n'a pas de page à lui, faute de
 * quoi le jeton ou le prénom saisi voyageraient dans l'adresse.
 */
new JsonView('/reseau/{fqn}/formations/{date}/:doCreate', function($data, AjaxTemplate $t) {

	$ui = new \learning\DatePublicUi($data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->qs('#learning-public-steps')->outerHtml($ui->getSent($data->e));

});

/**
 * La ligne du compte annulée depuis sa page : la même page, repeinte dans son nouvel état. Une
 * redirection vers la date rendrait la fiche, la ligne n'étant plus ouverte, sans dire que
 * l'annulation a eu lieu.
 */
new JsonView('/reseau/{fqn}/formations/{date}/:doCancel', function($data, AjaxTemplate $t) {

	$ui = new \learning\DatePublicUi($data->eStructureCommunity, $data->eCommunity, $data->embed);

	$t->qs('#learning-public-enrollment')->outerHtml($ui->getEnrollment($data->e));

});
?>
