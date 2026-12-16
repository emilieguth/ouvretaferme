<?php
/**
 * L'aide de Ouvretaferme, `/aide` : la formation du réseau des tutoriels qui porte `help`, phase par
 * phase, chaque module avec ses leçons, qui mènent à leur lecture sans compte
 * (`Course::acceptTutorial()`). Elle se lit comme le sommaire des tutoriels (`tutorial.p.php`), dont
 * elle est sortie : même visiteur, mêmes droits, même recherche, bornée aux leçons de l'aide
 * (`CourseLib::getHelp()`).
 *
 * Sans réseau des tutoriels, sur un réseau fermé aux formations, ou sans formation publiée qui tienne
 * l'aide dans ce réseau, `/aide` et sa recherche n'existent pas. La version publique est dans ce cas.
 *
 * `/aide/formations-comptabilite` montre de même la formation pour tenir sa comptabilité dans
 * Ouvretaferme (`LearningSetting::$courseAccounting`), avec sa propre recherche. Aucun lien fixe ne la
 * vise sans savoir qu'elle existe : sans elle, l'adresse et sa recherche n'existent pas.
 *
 * `/articles/` montre de même la formation d'aide à la comptabilité agricole
 * (`LearningSetting::$courseArticles`), et chaque article, `/articles/{category}/{fqn}`, le module
 * entier qui le reprend (`LearningSetting::$articles`), à l'adresse où il se lisait avant d'être une
 * formation. Une ancienne rubrique (`?category=`) mène à la phase de même rang. Sans la formation, ces
 * adresses et leur recherche n'existent pas, comme une adresse que la table ne nomme pas.
 */

/**
 * La recherche d'une page, dans les seules leçons de la formation qu'elle montre : sans elle, la
 * recherche n'existe pas.
 */
$search = function($data, string $view) {

	if($data->cCourse->empty()) {
		throw new NotExistsAction();
	}

	$data->query = mb_substr(POST('query'), 0, \learning\LearningSetting::TUTORIAL_SEARCH_LENGTH);

	$data->partial = \learning\LessonLib::fillTutorialSearch($data->cCourse, $data->query);

	throw new ViewAction($data, ':'.$view);

};

new Page(function($data) {

		$data->eStructureTutorial = \learning\CourseLib::getTutorialCommunity();

	})
	->get('/aide', function($data) {

		$data->cCourse = $data->eStructureTutorial->empty() ? new Collection() : \learning\CourseLib::getHelp($data->eStructureTutorial);

		if($data->cCourse->empty()) {
			throw new NotExistsAction();
		}

		$cChapterAll = new Collection();

		foreach($data->cCourse as $eCourse) {
			$cChapterAll->appendCollection($eCourse['cChapter']);
		}

		$data->faqsByChapter = \learning\FaqLib::countPublishedByChapter($data->eStructureTutorial, $cChapterAll->getIds());

		throw new ViewAction($data);

	})
	->get('/aide/formations-comptabilite', function($data) {

		$data->cCourse = \learning\CourseLib::getTutorialById($data->eStructureTutorial, \learning\LearningSetting::$courseAccounting);

		if($data->cCourse->empty()) {
			throw new NotExistsAction();
		}

		$data->faqsByChapter = \learning\FaqLib::countPublishedByChapter($data->eStructureTutorial, $data->cCourse->first()['cChapter']->getIds());

		throw new ViewAction($data);

	})
	->get(['/articles/', '/articles/index'], function($data) {

		$data->cCourse = \learning\CourseLib::getTutorialById($data->eStructureTutorial, \learning\LearningSetting::$courseArticles);

		if($data->cCourse->empty()) {
			throw new NotExistsAction();
		}

		$eCourse = $data->cCourse->first();

		$rank = array_search(GET('category'), \learning\LearningSetting::ARTICLE_CATEGORIES, TRUE);

		if($rank !== FALSE) {

			$ePhase = $eCourse['cPhase']->find(fn(\learning\Phase $ePhase) => ($ePhase['cChapter']->notEmpty() and $ePhase['number'] === $rank + 1), limit: 1, default: new \learning\Phase());

			// Temporaire (302) : la formation peut repasser en brouillon, et l'adresse disparaître avec elle
			throw new RedirectAction(\learning\HelpArticleUi::URL_ARTICLES.($ePhase->empty() ? '' : '#phase-'.$ePhase['id']), httpStatus: 'HTTP/1.1 302 Found');

		}

		$data->faqsByChapter = \learning\FaqLib::countPublishedByChapter($data->eStructureTutorial, $eCourse['cChapter']->getIds());

		throw new ViewAction($data, ':articles');

	})
	->get('/articles/{category}/{fqn}', function($data) {

		$cCourse = \learning\CourseLib::getTutorialById($data->eStructureTutorial, \learning\LearningSetting::$courseArticles);

		if($cCourse->empty()) {
			throw new NotExistsAction();
		}

		$eCourse = $cCourse->first();
		$path = GET('category').'/'.GET('fqn');

		$data->eChapter = \learning\CourseLib::getArticleChapter($eCourse, $path);

		if($data->eChapter->empty()) {
			throw new NotExistsAction();
		}

		// Un article listé sous deux rubriques n'a qu'une page
		$url = \learning\HelpArticleUi::urlChapter($data->eChapter);

		if($url !== \learning\HelpArticleUi::URL_ARTICLES.$path) {
			throw new RedirectAction($url, httpStatus: 'HTTP/1.1 302 Found');
		}

		\learning\LessonLib::fillArticle($data->eChapter, $path);

		// Les voisins dans la phase, qui se lit en boucle comme la rubrique des anciens articles. Un
		// module sans phase est lu seul.
		$data->ePhase = $data->eChapter['phase']->empty() ? new \learning\Phase() : $eCourse['cPhase'][$data->eChapter['phase']['id']];

		$chapterIds = $data->ePhase->empty() ? [$data->eChapter['id']] : $data->ePhase['cChapter']->getIds();
		$position = array_search($data->eChapter['id'], $chapterIds, TRUE);
		$count = count($chapterIds);

		if($count > 1) {
			$data->eChapterPrevious = $data->ePhase['cChapter'][$chapterIds[($position - 1 + $count) % $count]];
			$data->eChapterNext = $data->ePhase['cChapter'][$chapterIds[($position + 1) % $count]];
		} else {
			$data->eChapterPrevious = new \learning\Chapter();
			$data->eChapterNext = new \learning\Chapter();
		}

		throw new ViewAction($data, ':article');

	})
	->post('query', function($data) use($search) {

		$data->cCourse = $data->eStructureTutorial->empty() ? new Collection() : \learning\CourseLib::getHelp($data->eStructureTutorial);

		$search($data, 'query');

	})
	->post('accountingQuery', function($data) use($search) {

		$data->cCourse = \learning\CourseLib::getTutorialById($data->eStructureTutorial, \learning\LearningSetting::$courseAccounting);

		$search($data, 'accountingQuery');

	})
	->post('articlesQuery', function($data) use($search) {

		$data->cCourse = \learning\CourseLib::getTutorialById($data->eStructureTutorial, \learning\LearningSetting::$courseArticles);

		$search($data, 'articlesQuery');

	});
?>
