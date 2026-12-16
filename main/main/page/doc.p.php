<?php
/**
 * Les anciennes adresses de la documentation (`/doc/…`), qui ont fait place à l'aide (`/aide`). Chacune
 * mène à la leçon qui en a repris le contenu (`\learning\HelpUi::ADDRESSES`), si cette leçon fait
 * partie de l'aide que `/aide` montre, et à `/aide` sinon, comme une adresse que plus aucune leçon ne
 * reprend. Les liens posés hors du produit, favoris, e-mails et pages d'autres sites, y arrivent encore.
 *
 * Le réseau des tutoriels se lit comme sur `/aide` (`main/learning/page/help.p.php`). Sans lui (bac à sable, copie
 * publique), l'adresse mène à l'aide de la production (`\learning\HelpUi::url()`), dont la base n'a pas les leçons.
 *
 * Le renvoi reste temporaire (302) : un renvoi permanent se garde dans le cache des navigateurs, et
 * l'aide est encore en cours de reprise.
 */
new Page(function($data) {

		$data->eStructureTutorial = new \structure\Structure();

		if(\learning\LearningSetting::$structureTutorial === NULL) {
			return;
		}

		$eStructureTutorial = \structure\StructureLib::getById(\learning\LearningSetting::$structureTutorial);

		if(
			$eStructureTutorial->notEmpty() and
			$eStructureTutorial->acceptLearning()
		) {
			$data->eStructureTutorial = $eStructureTutorial;
		}

	})
	->get(array_keys(\learning\HelpUi::ADDRESSES), function($data) {

		// Le nom de la route jouée, que le test fixe en exécutant la page, ce que `LIME_REQUEST_PATH` ne permet pas
		$address = Page::getCurrent()['name'];

		$lessons = array_filter([
			'' => \learning\HelpUi::ADDRESSES[$address],
			...(\learning\HelpUi::ANCHORS[$address] ?? [])
		]);

		$ids = [];

		foreach($lessons as $lesson) {
			$ids[] = \learning\HelpUi::LESSONS[$lesson];
		}

		if(\learning\LearningSetting::$structureTutorial === NULL) {
			$idsFound = $ids;
		} else {
			$idsFound = \learning\LessonLib::getHelpIds($data->eStructureTutorial, $ids);
		}

		$urls = [];

		foreach($lessons as $anchor => $lesson) {
			$found = in_array(\learning\HelpUi::LESSONS[$lesson], $idsFound, TRUE);
			$urls[$anchor] = $found ? \learning\HelpUi::url($lesson) : \learning\HelpUi::urlHome();
		}

		$data->url = $urls[''] ?? \learning\HelpUi::urlHome();

		unset($urls['']);

		// Le serveur ne reçoit pas l'ancre, que seule la page de passage lit dans le navigateur. Une
		// navigation ajax ne reçoit pas de page HTML : elle suit le renvoi vers la leçon de la page.
		if(
			$urls === [] or
			Route::getRequestedWith() !== 'http'
		) {
			throw new RedirectAction($data->url, httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->anchors = $urls;

		throw new ViewAction($data, ':anchors');

	});
?>
