<?php
/**
 * Une leçon : sa lecture, sa progression, et son édition par l'auteur de la formation.
 *
 * La progression s'écrit au nom de l'inscription : suivre une leçon demande d'avoir commencé la
 * formation, et la fiche le propose avant toute leçon. Un visiteur lit une formation ouverte sans
 * compte, sans rien pouvoir cocher.
 */
$renderEdition = function($data) {

	if($data->eCourse->isTeam()) {
		throw new ViewAction($data, ':edition');
	}

	$data->eStructure = \structure\StructureLib::getById($data->eCourse['community']);

	throw new CommunityAction($data, ':editionCommunity');

};

/**
 * Ce que la page d'une leçon prépare, par la formation ou par le lien d'un module (`$eChapterModule`).
 * Arrivé par le lien, le lecteur reste dans le module : le programme, la paire du bas de page et la
 * progression se bornent au module, et rien ne lui propose de s'inscrire. L'inscription ne compte
 * que pour qui lit la formation par ailleurs (`assertRead()`) : le lien n'ouvre la lecture à
 * personne d'autre, et ne donne aucun geste que `doDone` ou `doAnswer` refuseraient ensuite.
 *
 * L'ouverture de la lecture (`ReadingLib::see()`) reste dans chaque route, où `WriteInGetSentinel` la lit.
 */
$prepareReading = function($data, \learning\Chapter $eChapterModule) {

	$eUser = \user\ConnectionLib::getOnline();

	$data->eChapterModule = $eChapterModule;
	$data->eCourse = $data->eLesson['course'];

	$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);
	\learning\ChapterLib::locate($data->cChapter, $data->eLesson);

	// Après `locate()`, qui a posé les numéros de la leçon dans la formation entière.
	if($eChapterModule->notEmpty()) {
		$data->cChapter = $data->cChapter->find(fn(\learning\Chapter $eChapter) => $eChapter->is($eChapterModule));
	}

	$data->eCourse['lessons'] = \learning\ChapterLib::countLessons($data->cChapter);

	\learning\ChapterLib::fillPosition($data->eCourse, $data->cChapter, $data->eLesson);

	\learning\LessonLib::fillReadable($data->eLesson);
	$data->eLesson['cAttachment'] = \learning\AttachmentLib::getByLesson($data->eLesson);

	$data->eEnrollment = ($eChapterModule->empty() or $data->eLesson->assertRead())
		? \learning\EnrollmentLib::getByUserAndCourse($eUser, $data->eCourse)
		: new \learning\Enrollment();

	$data->cStructure = $eUser->empty() ? new Collection() : \learning\EnrollmentLib::getStructures();
	\learning\LessonLib::fillContent($data->eLesson, $data->eEnrollment, $data->cStructure);
	// Une ligne par compte et par formation : une inscription confirmée exclut la demande.
	$data->eCourse['eEnrollmentRequest'] = ($data->eEnrollment->empty() and $eChapterModule->empty()) ? \learning\EnrollmentLib::getRequestByUserAndCourse($eUser, $data->eCourse) : new \learning\Enrollment();

	$data->cProgress = \learning\ProgressLib::getDoneByUserAndCourse($eUser, $data->eCourse);

	// Par le lien, la progression compte le module, et celle d'un compte qui ne lit plus la formation
	// ne se montre pas.
	if($eChapterModule->notEmpty()) {
		$data->cProgress = $data->eEnrollment->empty()
			? new Collection()
			: $data->cProgress->find(fn(\learning\Progress $eProgress) => \learning\ChapterLib::findLesson($data->cChapter, $eProgress['lesson']['id'])->notEmpty());
	}

	\learning\LessonLib::fillWritten($data->eCourse, $data->cChapter, $data->cProgress, $data->eLesson);
	\learning\LessonLib::fillEnd($data->eCourse, $data->eEnrollment, $eChapterModule, $eUser);
	\learning\ProgressLib::fillStarted($eUser, new Collection([$data->eCourse]));

	// Le retour de la bande et de la paire : une leçon de l'aide ramène à l'aide, une leçon de la
	// formation de comptabilité à sa page, un tutoriel d'une seule leçon au sommaire des tutoriels,
	// toute autre formation à sa fiche.
	$data->eCourse['isHelp'] = $data->eCourse->isHelp();
	$data->eCourse['isAccountingHelp'] = $data->eCourse->isAccountingHelp();
	$data->eCourse['isTutorialSingle'] = (
		$data->eCourse->acceptTutorial() and
		$data->eCourse['lessons'] === 1
	);

	\learning\LessonLib::fillFeature(new Collection([$data->eLesson['id'] => $data->eLesson]));

	// Le temps qu'une vidéo lancée peut tenir la lecture active sans geste. La page ne sait jamais si
	// une vidéo hébergée ailleurs joue, est en pause ou est finie : elle ne lui accorde donc pas plus
	// que la durée estimée de la leçon, et le délai d'inactivité à une leçon qui n'en a pas.
	$data->eLesson['videoLimit'] = ($data->eLesson['minutes'] === NULL) ? \learning\ReadingLib::IDLE : $data->eLesson['minutes'] * 60;

	if($data->eLesson['validation'] === \learning\Lesson::QUIZ) {
		\learning\ResponseLib::fillQuiz($eUser, $data->eLesson);
	}

	$data->isLogged = $eUser->notEmpty();

	$data->eCourse['canProgress'] = $data->eCourse->canProgress();
	$data->eCourse['canFollow'] = $data->eCourse->canFollow($data->eEnrollment);
	$data->eCourse['acceptEnrollment'] = $eChapterModule->empty() ? new \learning\Enrollment(['user' => $eUser, 'course' => $data->eCourse])->acceptCreate() : FALSE;
	$data->eCourse['eShare'] = \learning\ShareLib::getWindowByUserAndCourse($eUser, $data->eCourse);

	$data->eCourse['onlineConfirm'] = $data->eCourse->isNetwork()
		? \learning\EnrollmentLib::getOnlineConfirmByCommunity($data->eCourse, \structure\CommunityLib::getByStructure($data->eCourse['community']))
		: NULL;

	\learning\EnrollmentLib::fillPanel($data->eCourse, $eUser);

};

/**
 * Le module qu'ouvre un lien de partage, ou l'introuvable. Une seule réponse pour toutes les causes,
 * jeton faux ou changé, formation dépubliée ou passée en présentiel, jamais une demande de connexion :
 * rien ne dit à qui essaie des jetons pourquoi l'un d'eux n'ouvre rien.
 */
$getModule = function(): \learning\Chapter {

	$eChapterModule = \learning\ChapterLib::getByToken(GET('token'));

	if(
		$eChapterModule->empty() or
		$eChapterModule->acceptModule() === FALSE
	) {
		throw new NotExistsAction();
	}

	return $eChapterModule;

};

new Page()
	->get('/formation/lecon/{id}', function($data) use($prepareReading) {

		// La phase du module donne sa couleur à la leçon (`DatePublicUi::getPublic()`).
		$properties = \learning\Lesson::getSelection();
		$properties['chapter']['phase'] = ['color'];

		$data->eLesson = \learning\LessonLib::getById(GET('id'), $properties)->validate();

		if($data->eLesson['course']->acceptLearning() === FALSE) {
			throw new NotExistsAction();
		}

		// La formation des articles se lit à leurs adresses, avant que la lecture s'ouvre (`ReadingLib::see()`).
		// Temporaire (302) : dépubliée, elle reprend ses pages de lecture. Un module que la table des
		// articles ne nomme pas se lit ici, sans article où mener.
		if(
			$data->eLesson['course']->isArticles() and
			$data->eLesson['chapter']->getArticlePath() !== NULL
		) {
			throw new RedirectAction(\learning\HelpArticleUi::urlLesson($data->eLesson), httpStatus: 'HTTP/1.1 302 Found');
		}

		if($data->eLesson->assertRead() === FALSE) {
			\user\ConnectionLib::checkLogged();
		}

		$data->eLesson->validate('assertRead');

		$prepareReading($data, new \learning\Chapter());

		// L'ouverture est horodatée par le serveur, sans attendre le premier signal de la leçon.
		$data->eLesson['reading'] = \learning\ReadingLib::see($data->eEnrollment, $data->eLesson);

		throw new ViewAction($data);

	})
	/**
	 * L'adresse que l'auteur donne : la première leçon du module que le lecteur peut ouvrir, comme les
	 * boutons de tête de la fiche (`CourseLib::getFirstLinked()`).
	 */
	->get('/formation/module/{token}', function($data) use($getModule) {

		$eChapterModule = $getModule();
		$eCourse = $eChapterModule['course'];

		// La formation des articles se lit à leurs adresses, comme par `/formation/lecon/{id}`
		if(
			$eCourse->isArticles() and
			$eChapterModule->getArticlePath() !== NULL
		) {
			throw new RedirectAction(\learning\HelpArticleUi::urlChapter($eChapterModule), httpStatus: 'HTTP/1.1 302 Found');
		}

		$eEnrollment = $eCourse->assertReadLessons()
			? \learning\EnrollmentLib::getByUserAndCourse(\user\ConnectionLib::getOnline(), $eCourse)
			: new \learning\Enrollment();

		$eCourse['canFollow'] = $eCourse->canFollow($eEnrollment);

		$cChapter = \learning\ChapterLib::getByCourse($eCourse);

		$eLesson = \learning\CourseLib::getFirstLinked($cChapter->find(fn(\learning\Chapter $eChapter) => $eChapter->is($eChapterModule)), $eCourse);

		if($eLesson->empty()) {
			throw new NotExistsAction();
		}

		// La première leçon change quand l'auteur réordonne ou déplace : un 301 resterait dans le cache du navigateur
		throw new RedirectAction(\learning\LessonUi::urlModule($eChapterModule, $eLesson), httpStatus: 'HTTP/1.1 302 Found');

	})
	->get('/formation/module/{token}/lecon/{id}', function($data) use($getModule, $prepareReading) {

		$eChapterModule = $getModule();

		$properties = \learning\Lesson::getSelection();
		$properties['chapter']['phase'] = ['color'];

		$data->eLesson = \learning\LessonLib::getById(GET('id'), $properties);

		if(
			$data->eLesson->empty() or
			$data->eLesson['chapter']->is($eChapterModule) === FALSE
		) {
			throw new NotExistsAction();
		}

		// La formation des articles se lit à leurs adresses, comme par `/formation/lecon/{id}`
		if(
			$data->eLesson['course']->isArticles() and
			$data->eLesson['chapter']->getArticlePath() !== NULL
		) {
			throw new RedirectAction(\learning\HelpArticleUi::urlLesson($data->eLesson), httpStatus: 'HTTP/1.1 302 Found');
		}

		$prepareReading($data, $eChapterModule);

		// L'inscrit qui lit la formation ouvre sa lecture comme par la formation ; sans inscription,
		// `see()` n'écrit rien.
		$data->eLesson['reading'] = \learning\ReadingLib::see($data->eEnrollment, $data->eLesson);

		throw new ViewAction($data);

	})
	->get('/formation/lecon/{id}/edition', function($data) use($renderEdition) {

		$data->eLesson = \learning\LessonLib::getById(GET('id'))->validate('canUpdate', 'acceptUpdate');
		$data->eCourse = $data->eLesson['course'];

		$data->cChapter = \learning\ChapterLib::getByCourse($data->eCourse);

		// Pose `number`, `eLessonPrevious` et `eLessonNext`, vides aux deux bouts du programme : la
		// barre en tire les boutons qu'elle affiche.
		\learning\ChapterLib::locate($data->cChapter, $data->eLesson);

		// Le mode du contenu voyage dans l'adresse, validé contre sa liste : rien ne le retient d'une visite à l'autre.
		$data->mode = GET('mode', \learning\LessonUi::EDITION_MODES, \learning\LessonUi::MODE_EDITION);

		// La forme que dit la ligne sous le titre, dans les deux modes.
		\learning\LessonLib::fillFormat(new Collection([$data->eLesson]));

		if($data->mode === \learning\LessonUi::MODE_PREVIEW) {

			// Les blocs de la page de lecture, sans ceux qui n'ont rien à montrer.
			\learning\LessonLib::fillReadable($data->eLesson);
			\learning\LessonLib::fillContent($data->eLesson, new \learning\Enrollment(), new Collection());

		} else {

			$types = \learning\BlockOwnerLib::getTypesByOwner(\learning\BlockOwnerLib::LESSON, $data->eLesson);

			$data->eLesson['blockChoices'] = \block\BlockLib::getChoices($types);
			$data->eLesson['cBlock'] = \block\BlockLib::getByOwnerAndReference(\learning\BlockOwnerLib::LESSON, $data->eLesson['id']);

			foreach($data->eLesson['cBlock'] as $eBlock) {
				\block\BlockLib::fillEditor($eBlock, $types);
			}

			$data->eLesson['hasSummary'] = $data->eLesson['cBlock']->find(fn(\block\Block $eBlock) => $eBlock['type'] === \learning\BlockTypeLib::SUMMARY, limit: 1)->notEmpty();

			$data->eLesson['cBlockNew'] = \block\BlockLib::getNew(\learning\BlockOwnerLib::LESSON, $data->eLesson['id'], $types);
			$data->eLesson['placeholders'] = \learning\PlaceholderLib::getProposals($data->eLesson['course']);

		}

		$data->eLesson['cAttachment'] = \learning\AttachmentLib::getByLesson($data->eLesson);

		\learning\QuestionLib::fillEditor($data->eLesson);

		$data->tab = GET('tab', \learning\LessonUi::EDITION_TABS, '');

		$renderEdition($data);

	})
	->post('doUpdatePositions', function($data) {

		$eChapter = \learning\ChapterLib::getById(POST('chapter'))->validate('canUpdate', 'acceptUpdate');

		$positions = json_decode(POST('positions'), TRUE);

		if(is_array($positions) === FALSE) {
			throw new NotExpectedAction('Positions');
		}

		$fw = new FailWatch();

		\learning\LessonLib::updatePositions($eChapter, array_map(intval(...), $positions));

		$fw->validate();

		throw new VoidAction();

	})
	->post('doDone', function($data) {

		\user\ConnectionLib::checkLogged();

		$eLesson = \learning\LessonLib::getById(POST('id'))->validate('assertRead', 'acceptDone');

		$eEnrollment = \learning\EnrollmentLib::getByUserAndCourse(\user\ConnectionLib::getOnline(), $eLesson['course']);

		if($eLesson['course']->canFollow($eEnrollment) === FALSE) {
			throw new NotAllowedAction();
		}

		\learning\ProgressLib::done($eEnrollment, $eLesson);

		throw new ReloadAction();

	})
	->post('doUndo', function($data) {

		\user\ConnectionLib::checkLogged();

		$eLesson = \learning\LessonLib::getById(POST('id'))->validate('assertRead', 'acceptUndo');

		$eEnrollment = \learning\EnrollmentLib::getByUserAndCourse(\user\ConnectionLib::getOnline(), $eLesson['course']);

		if($eLesson['course']->canFollow($eEnrollment) === FALSE) {
			throw new NotAllowedAction();
		}

		// Une réussite ou un essai au quiz ne se retire pas, même quiz retiré par l'équipe.
		$eProgress = \learning\ProgressLib::getByUserAndLesson($eEnrollment['user'], $eLesson);

		if($eProgress->empty() or $eProgress->acceptUndo() === FALSE) {
			throw new NotAllowedAction();
		}

		\learning\ProgressLib::undo($eEnrollment, $eLesson);

		throw new ReloadAction();

	});

/**
 * Le module se contrôle ici par `acceptWrite()` : `Lesson::acceptCreate()` rend TRUE pour l'API,
 * qui ne connaît le parent qu'après `build()`. En modification, `chapter.owned` lit les modules
 * de la formation, où la leçon peut changer de module.
 */
new \learning\LessonPage()
	->getCreateElement(function($data) {

		$eChapter = \learning\ChapterLib::getById(INPUT('chapter'))->validate('acceptWrite');

		return new \learning\Lesson([
			'course' => $eChapter['course'],
			'chapter' => $eChapter
		]);

	})
	/**
	 * L'étape `Lesson::chapter.owned` cherche le module posté dans `cChapter` : elle refuse ce qui
	 * n'est pas un module de la formation, et c'est aussi elle qui pose `course` sur la leçon.
	 */
	->applyElement(function($data, \learning\Lesson $eLesson) {
		$eLesson['cChapter'] = \learning\ChapterLib::getByCourse($eLesson['course']);
	})
	/**
	 * Ouvert depuis « Avant de publier », la leçon ajoutée y ramène (`CourseUi::getOriginClose()`), où
	 * la liste se redessine ; ailleurs, elle ouvre son écran pour être écrite.
	 */
	->create(function($data) {

		$data->origin = GET('origin', [\learning\CourseUi::ORIGIN_PUBLISH], '');

		throw new ViewAction($data);

	})
	->doCreate(fn($data) => throw (POST('origin') === \learning\CourseUi::ORIGIN_PUBLISH)
		? new BackAction('learning', 'Lesson::created')
		: new RedirectAction(\learning\LessonUi::urlEdition($data->e)))
	/**
	 * Les clés déclarées remplissent le choix de la fonctionnalité, qui ne se montre que sur un
	 * tutoriel. Le panneau ne propose
	 * la suppression que si `acceptDelete()` la laisse : ce qui la retient se pose sur les leçons du
	 * programme entier (`ChapterLib::fillHolds()`), d'où il se reporte ici.
	 */
	->update(function($data) {

		$data->e['features'] = \structure\FeatureLib::getKeys();

		\learning\ChapterLib::fillHolds($data->e['course'], $data->e['cChapter']);

		$eLessonProgram = $data->e['cChapter'][$data->e['chapter']['id']]['cLesson']
			->find(fn(\learning\Lesson $eLesson) => $eLesson->is($data->e))
			->first();

		$data->e['holdsProgram'] = $eLessonProgram['holdsProgram'];
		$data->e['holdsCompleted'] = $eLessonProgram['holdsCompleted'];

		throw new ViewAction($data);

	}, page: 'updateSettings')
	/**
	 * Le panneau ouvert depuis les fichiers ou le quiz ramène sur son onglet, que l'écran ne retient
	 * pas d'un chargement à l'autre : l'origine voyage dans le lien puis dans le formulaire, jamais
	 * par `HTTP_REFERER`. Elle ne choisit qu'un onglet, et la leçon est écrite quand elle se lit : une
	 * valeur inconnue rend le rechargement de l'écran d'où le panneau a été ouvert, sans refus.
	 */
	->doUpdate(function($data) {

		$origin = POST('origin', \learning\LessonUi::EDITION_TABS, 'content');

		if($origin === 'content') {
			throw new ReloadAction('learning', 'Lesson::updated');
		}

		throw new RedirectAction(\learning\LessonUi::urlEdition($data->e).'?tab='.$origin.'&success=learning\\Lesson::updated');

	}, propertiesUpdate: ['chapter', 'feature', 'name', 'objective', 'minutes'], page: 'doUpdateSettings')
	/**
	 * L'interrupteur de la section du quiz, seul chemin de l'écran vers la validation de la leçon :
	 * il pose le quiz ou le retire. Les valeurs sont construites ici et non postées, comme les gestes
	 * du catalogue, et passent par `build()`, dont l'étape `Lesson::validation.questioned`. Posé, le
	 * seuil est celui que la leçon garde d'un quiz précédent, sinon le seuil par défaut ; retiré, la
	 * leçon garde son seuil et ses questions pour un retour au quiz.
	 */
	->write('doPoseQuiz', function($data) {

		$fw = new FailWatch();

		$data->e->build(['validation', 'quizThreshold'], [
			'validation' => \learning\Lesson::QUIZ,
			'quizThreshold' => $data->e['quizThreshold'] ?? \learning\Lesson::QUIZ_THRESHOLD_DEFAULT
		]);

		$fw->validate();

		\learning\LessonLib::update($data->e, ['validation', 'quizThreshold']);

		\learning\QuestionLib::fillEditor($data->e);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUnposeQuiz', function($data) {

		$fw = new FailWatch();

		$data->e->build(['validation'], [
			'validation' => \learning\Lesson::DECLARED
		]);

		$fw->validate();

		\learning\LessonLib::update($data->e, ['validation']);

		\learning\QuestionLib::fillEditor($data->e);

		throw new ViewAction($data);

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Le seuil d'un quiz posé, modifié sur place dans la section du quiz. La réponse ne redessine que
	 * sa rangée, où se recompte le nombre de bonnes réponses.
	 */
	->quick(['quizThreshold'], action: function($data) {

		\learning\QuestionLib::fillEditor($data->e);

		throw new ViewAction($data, ':quizThreshold');

	})
	/**
	 * « Ajouter un sommaire », depuis l'éditeur du contenu : le sommaire est une option de la page, posé
	 * par ce bouton et non par le « + », une fois par leçon (`BlockOwnerLib::getTypesPlaced()`). Il naît
	 * devant la première Section, après l'introduction, sinon en fin de leçon, et l'auteur le déplace par
	 * le plan. Le bloc se juge comme tout bloc, par ses propres droits, ceux de l'éditeur (`Block::canWrite()`,
	 * `acceptWrite()`), et par `build()`, dont l'étape `Block::type.allowed` ; le second se refuse sous le
	 * verrou de la leçon (`Block::type.placed`).
	 */
	->write('doSummary', function($data) {

		$eBlock = new \block\Block([
			'owner' => \learning\BlockOwnerLib::LESSON,
			'reference' => $data->e['id'],
			'eOwner' => \learning\BlockOwnerLib::getOwner(\learning\BlockOwnerLib::LESSON, $data->e['id']),
			'parent' => new \block\Block(),
			'eBlockAfter' => new \block\Block(),
			'eBlockBefore' => \block\BlockLib::getByOwnerAndReference(\learning\BlockOwnerLib::LESSON, $data->e['id'])->find(fn(\block\Block $eBlockTop) => $eBlockTop['type'] === \block\BlockTypeLib::SECTION, limit: 1, default: new \block\Block()),
		]);

		$eBlock->validate('canWrite', 'acceptWrite');

		$fw = new FailWatch();

		// Le sommaire naît sans chapô (`BlockTypeLib::castSettings()`), que l'auteur écrit ensuite dans la bande.
		$eBlock->build(['type', 'settings'], ['type' => \learning\BlockTypeLib::SUMMARY, 'settings' => []]);

		$fw->validate();

		\block\BlockLib::create($eBlock);

		$fw->validate();

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Les issues de la barre de l'écran d'une leçon, une fois le bloc ouvert enregistré par le
	 * script : aucune écriture ici, seulement la destination. La voisine se cherche au moment du clic,
	 * sur le programme tel qu'il est alors. La destination voyage dans le lien, jamais par
	 * `HTTP_REFERER` ; une valeur inconnue est un appel forgé, et la page refuse plutôt que de
	 * choisir à sa place.
	 */
	->update(function($data) {

		$eLesson = $data->e;
		$destination = GET('destination');
		$success = 'success=learning\\Lesson::updated';

		if(in_array($destination, ['previous', 'next'], TRUE)) {

			\learning\ChapterLib::locate($eLesson['cChapter'], $eLesson);

			$eLessonTarget = match($destination) {
				'previous' => $eLesson['eLessonPrevious'],
				'next' => $eLesson['eLessonNext'],
			};

			if($eLessonTarget->notEmpty()) {
				throw new RedirectAction(\learning\LessonUi::urlEdition($eLessonTarget).'?'.$success);
			}

			// La barre n'offre pas le geste aux deux bouts du programme, mais une leçon peut avoir
			// changé de place depuis que la page a été rendue : le retour à la formation vaut mieux
			// qu'un refus sur un bouton qui existait.
			$destination = 'course';

		}

		// L'ancre se pose après la requête, sinon `?success=` en fait partie et le message ne s'affiche
		// jamais. L'onglet des leçons est demandé : l'ancre viserait sinon une leçon dans un panneau
		// caché, si le navigateur avait retenu un autre onglet.
		$url = match($destination) {
			'course' => \learning\CourseUi::urlEdition($eLesson['course']).'?tab=lessons&'.$success.'#lesson-'.$eLesson['id'],
			default => throw new NotExpectedAction('Destination')
		};

		throw new RedirectAction($url);

	}, page: 'leave')
	/**
	 * `validate:` retire `acceptDelete` et garde `acceptWrite`, sur qui il retombe : `ModulePage::doDelete()`
	 * valide avant d'ouvrir son `FailWatch`, et un refus posé dans un `accept*` sortirait sans message.
	 * Le refus qui parle est celui de `LessonLib::delete()`, qui lève `deleteLastPublished` ou `deleteCompleted`.
	 *
	 * La suppression se joue du panneau de la leçon, qui s'ouvre aussi depuis l'écran de la leçon : elle
	 * mène toujours au programme, la page d'où elle part pouvant être celle de la leçon supprimée.
	 */
	->doDelete(fn($data) => throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=lessons&success=learning\\Lesson::deleted'), validate: ['canDelete', 'acceptWrite']);
?>
