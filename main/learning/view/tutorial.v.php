<?php
new AdaptativeView('/tutoriels', function($data, BaseTemplate $t) {

	$ui = new \learning\TutorialUi();

	$t->template .= ' presentation';
	$t->title = s("Prendre en main Ouvretaferme, pas à pas");
	$t->header = '';
	$t->mainContainer = FALSE;

	echo $ui->getHero($data->cCourse, $data->chapters, $data->lessons, $data->minutes);

	if($data->cCourse->empty()) {
		echo $ui->getEmpty();
		echo $ui->getHelpCard($data->hasHelp);
		return;
	}

	echo $ui->getSummary($data->cCourse, $data->faqsByChapter);
	echo $ui->getHelpCard($data->hasHelp);
	echo $ui->getStart($data->eChapterStart);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = new \learning\TutorialUi()->getQuery($data->cCourse, $data->partial);

	$t->push('results', $results);

	if($results === []) {
		$t->push('said', s("Aucun module ni aucune leçon ne parle de ces mots."));
	}

});
?>
