<?php
/**
 * Le sommaire des tutoriels de Ouvretaferme : les formations en ligne publiées du réseau des
 * tutoriels (`LearningSetting::$structureTutorial`), phase par phase, chaque module avec ses
 * leçons, qui mènent à leur lecture sans compte (`Course::acceptTutorial()`).
 *
 * Ouverte à tout visiteur, connecté ou non, sans inscription, progression ni contenu de leçon. Seul
 * le cachet d'une leçon qui présente une fonctionnalité en bêta dépend du lecteur, d'après ses structures
 * (`LessonLib::fillFeature()`). Un module annonce les questions publiées de la FAQ qui renvoient à lui, et
 * mène à elles sur `/faq`. Le statut se juge dans la requête (`CourseLib::getPublicOnlineByCommunity()`),
 * jamais par `Course::canRead()`, que `acceptTutorial()` ouvre sur un brouillon en ligne du réseau.
 * La formation qui tient l'aide n'y paraît pas : `/aide` la montre (`help.p.php`), et une carte y mène
 * en bas de page quand elle est publiée.
 *
 * La recherche lit les leçons que ce sommaire montre (`CourseLib::getTutorial()`), à chaque frappe :
 * leur nom, et leur texte (`LessonLib::fillTutorialSearch()`). Elle ne prend que le texte tapé, aucun réseau ni
 * aucune formation.
 *
 * Sans réseau des tutoriels, ou sur un réseau fermé aux formations, aucune des deux adresses
 * n'existe : la réponse part avant toute lecture des formations.
 */
new Page(function($data) {

		if(\learning\LearningSetting::$structureTutorial === NULL) {
			throw new NotExistsAction();
		}

		$data->eStructureTutorial = \structure\StructureLib::getById(\learning\LearningSetting::$structureTutorial);

		if(
			$data->eStructureTutorial->empty() or
			$data->eStructureTutorial->acceptLearning() === FALSE
		) {
			throw new NotExistsAction();
		}

	})
	->get('/tutoriels', function($data) {

		$data->cCourse = \learning\CourseLib::getTutorial($data->eStructureTutorial);

		$cChapterAll = new Collection();

		// Les chiffres de la bande comptent toutes les leçons, vides comprises, comme la fiche.
		$data->chapters = 0;
		$data->lessons = 0;
		$data->minutes = NULL;

		foreach($data->cCourse as $eCourse) {

			$cChapterAll->appendCollection($eCourse['cChapter']);

			$data->chapters += $eCourse['chapters'];
			$data->lessons += $eCourse['lessons'];

			if($eCourse['minutes'] !== NULL) {
				$data->minutes ??= 0;
				$data->minutes += $eCourse['minutes'];
			}

		}

		// L'appel du bas de page part du premier module qui a une leçon écrite, dans l'ordre où le
		// sommaire les montre.
		$data->eChapterStart = $cChapterAll->find(fn(\learning\Chapter $eChapter) => $eChapter['eLessonFirst']->notEmpty(), limit: 1, default: new \learning\Chapter());

		// Les questions de la FAQ de chaque module, comptées en une fois pour toutes les formations.
		$data->faqsByChapter = \learning\FaqLib::countPublishedByChapter($data->eStructureTutorial, $cChapterAll->getIds());

		$data->hasHelp = \learning\CourseLib::existsHelp($data->eStructureTutorial);

		throw new ViewAction($data);

	})
	->post('query', function($data) {

		$data->query = mb_substr(POST('query'), 0, \learning\LearningSetting::TUTORIAL_SEARCH_LENGTH);

		$data->cCourse = \learning\CourseLib::getTutorial($data->eStructureTutorial);

		$data->partial = \learning\LessonLib::fillTutorialSearch($data->cCourse, $data->query);

		throw new ViewAction($data);

	});
?>
