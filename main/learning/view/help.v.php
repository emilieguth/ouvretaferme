<?php
new AdaptativeView('/aide', function($data, BaseTemplate $t) {

	$ui = new \learning\HelpUi();

	$eCourse = $data->cCourse->first();

	$t->template .= ' presentation';
	$t->title = $eCourse['name'];
	$t->header = '';
	$t->mainContainer = FALSE;

	echo $ui->getHeroHelp($eCourse);
	echo $ui->getSummary($data->cCourse, $data->faqsByChapter);

});

new AdaptativeView('/aide/formations-comptabilite', function($data, BaseTemplate $t) {

	$ui = new \learning\HelpUi();

	$eCourse = $data->cCourse->first();

	$t->template .= ' presentation';
	$t->title = $eCourse['name'];
	$t->header = '';
	$t->mainContainer = FALSE;

	echo $ui->getHeroAccounting($eCourse);
	echo $ui->getSummary($data->cCourse, $data->faqsByChapter);

});

/**
 * La formation d'aide à la comptabilité agricole, à l'adresse des articles : son sommaire, phase par
 * phase.
 */
new AdaptativeView('articles', function($data, BaseTemplate $t) {

	$ui = new \learning\HelpArticleUi();

	$eCourse = $data->cCourse->first();

	$t->template .= ' presentation';
	$t->title = $eCourse['name'];
	$t->header = '';
	$t->mainContainer = FALSE;

	echo $ui->getHeroArticles($eCourse);
	echo $ui->getSummary($data->cCourse, $data->faqsByChapter);

});

/**
 * Un article de l'aide à la comptabilité agricole, le module entier qui le reprend, à l'adresse de
 * l'article.
 */
new AdaptativeView('article', function($data, BaseTemplate $t) {

	$t->template .= ' presentation learning-lesson learning-public';
	$t->title = $data->eChapter['name'];
	$t->canonical = \learning\HelpArticleUi::urlChapter($data->eChapter);
	$t->header = '';
	$t->mainContainer = FALSE;

	echo \learning\DatePublicUi::getPublic(new \learning\HelpArticleUi()->getArticle($data->ePhase, $data->eChapter, $data->eChapterPrevious, $data->eChapterNext), $data->ePhase);

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$results = new \learning\HelpUi()->getQuery($data->cCourse, $data->partial);

	$t->push('results', $results);

	if($results === []) {
		$t->push('said', s("Aucune leçon de l'aide ne parle de ces mots."));
	}

});

$queryCourse = function($data, AjaxTemplate $t) {

	$results = new \learning\HelpUi()->getQuery($data->cCourse, $data->partial);

	$t->push('results', $results);

	if($results === []) {
		$t->push('said', s("Aucune leçon de cette formation ne parle de ces mots."));
	}

};

new JsonView('accountingQuery', $queryCourse);

new JsonView('articlesQuery', $queryCourse);
?>
