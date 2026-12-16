<?php
/**
 * Les modules d'une formation, depuis son éditeur. Un module se crée, se renomme et se supprime
 * dans un panneau ; son ordre se change à la souris, par l'action de `course`.
 *
 * La formation se contrôle ici par `acceptWrite()` : `Chapter::acceptCreate()` rend TRUE pour
 * l'API, qui ne connaît le parent qu'après `build()`.
 *
 * Le lien de partage d'un module se crée et se change dans son panneau, que les deux gestes
 * redessinent. Le jeton se lit à part (`ChapterLib::fillToken()`), hors de la sélection des modules.
 */
$prepareLink = function($data) {

	$cChapter = \learning\ChapterLib::getByCourse($data->e['course']);

	$eChapterProgram = $cChapter[$data->e['id']];

	$data->e['number'] = $eChapterProgram['number'];
	$data->e['written'] = $eChapterProgram['cLesson']->contains(fn(\learning\Lesson $eLesson) => $eLesson['written']);

};

new \learning\ChapterPage()
	->getCreateElement(function($data) {

		return new \learning\Chapter([
			'course' => \learning\CourseLib::getById(INPUT('course'))->validate('acceptWrite')
		]);

	})
	// Le numéro que le champ du nom montre en préfixe, lu dans le même programme que celui de
	// l'éditeur. Le module renommé garde le sien. Le module créé prend le nombre de modules pour
	// position (`ChapterLib::create()`), et les positions restent sans trou (`ChapterLib::delete()`
	// resserre les suivants) : il vient donc en dernier, au numéro qui suit le nombre de modules.
	->create(function($data) {

		$data->e['number'] = \learning\ChapterLib::getByCourse($data->e['course'])->count() + 1;

		// Ouvert depuis « Avant de publier », le module ajouté y ramène (`CourseUi::getOriginClose()`).
		$data->origin = GET('origin', [\learning\CourseUi::ORIGIN_PUBLISH], '');

		throw new ViewAction($data);

	})
	->doCreate(fn() => throw (POST('origin') === \learning\CourseUi::ORIGIN_PUBLISH)
		? new BackAction('learning', 'Chapter::created')
		: new ReloadAction('learning', 'Chapter::created'))
	// Le panneau ne propose la suppression que si `acceptDelete()` la laisse : ce qui la retient
	// se pose sur les modules du programme entier (`ChapterLib::fillHolds()`), d'où il se reporte ici.
	->update(function($data) {

		$cChapter = \learning\ChapterLib::getByCourse($data->e['course']);
		\learning\ChapterLib::fillHolds($data->e['course'], $cChapter);

		$eChapterProgram = $cChapter[$data->e['id']];

		$data->e['number'] = $eChapterProgram['number'];
		$data->e['holdsProgram'] = $eChapterProgram['holdsProgram'];
		$data->e['holdsCompleted'] = $eChapterProgram['holdsCompleted'];

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'lessons';

		throw new ViewAction($data);

	})
	/**
	 * Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de la
	 * page entière : la page entière, qui poste son origine, rouvre l'adresse du panneau, et la
	 * suppression qui suit la garde.
	 */
	->doUpdate(function($data) {

		if(POST('origin') === 'lessons') {
			throw new RedirectAction(\learning\ChapterUi::urlUpdate($data->e).'&success=learning\\Chapter::updated', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Chapter::updated');

	})
	/**
	 * `validate:` retire `acceptDelete` et garde `acceptWrite`, sur qui il retombe : `ModulePage::doDelete()`
	 * valide avant d'ouvrir son `FailWatch`, et un refus posé dans un `accept*` sortirait sans message.
	 * Le refus qui parle est celui de `ChapterLib::delete()`, qui lève `deleteLastPublished` ou `deleteCompleted`.
	 */
	->doDelete(function($data) {

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse redemanderait le module supprimé.
		if(POST('origin') === 'lessons') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=lessons&success=learning\\Chapter::deleted', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Chapter::deleted');

	}, validate: ['canDelete', 'acceptWrite'])
	->update(function($data) use($prepareLink) {

		\learning\ChapterLib::fillToken($data->e);

		$prepareLink($data);

		throw new ViewAction($data);

	}, page: 'link', validate: ['canWrite', 'acceptOpenLink'])
	->write('doOpenLink', function($data) use($prepareLink) {

		\learning\ChapterLib::openLink($data->e);

		$prepareLink($data);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptOpenLink'])
	->write('doRenewLink', function($data) use($prepareLink) {

		\learning\ChapterLib::renewLink($data->e);

		$prepareLink($data);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptOpenLink']);
?>
