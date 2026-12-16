<?php
/**
 * Les questions d'inscription d'un réseau, depuis leur page (`/groupe/{id}/formations/questions`),
 * celles de son questionnaire de satisfaction (`/groupe/{id}/formations/questionnaire`), et celles
 * d'une de ses formations, depuis son éditeur : ajout et modification dans un panneau, tri à la
 * poignée des questions du réseau, suppression. L'usage (`kind`) se poste comme l'origine, et se lit
 * ensuite sur la question.
 *
 * Une formation remplace pour elle seule une question du questionnaire de son réseau (`replaces`) :
 * la remplaçante part de la question du réseau, que la page relit, et la supprimer rend à la
 * formation celle du réseau.
 *
 * Une question neuve nait dans le réseau qui l'écrit, ou dans la formation qui la pose, et le
 * réseau est alors celui de la formation, jamais un réseau posté : seule l'équipe d'un réseau écrit
 * ses questions (`EnrollmentQuestion::canRead()`), et une formation se valide en écriture avant
 * d'en recevoir une.
 *
 * `doCreate` et `doUpdate` sont écrits à la main, comme pour une question de quiz
 * (`question.p.php`) : `ModulePage` ne construit que l'élément, et une question s'écrit avec ses
 * choix. Les deux routes reprennent les validations de `ModulePage` (`framework/core/Module.php`),
 * construisent la question puis ses choix sous le même `FailWatch`, et n'écrivent qu'une fois tout
 * validé, par un seul appel au Lib qui tient la transaction.
 */
$getKind = fn(): string => INPUT('kind', [\learning\EnrollmentQuestion::ENROLLMENT, \learning\EnrollmentQuestion::SURVEY], \learning\EnrollmentQuestion::ENROLLMENT);

$createElement = function() use($getKind): \learning\EnrollmentQuestion {

	$kind = $getKind();
	$course = INPUT('course', '?int');

	if($course === NULL) {
		$eCourse = new \learning\Course();
		$eStructureCommunity = \structure\StructureLib::getById(INPUT('community'))->validate();
	} else {
		$eCourse = \learning\CourseLib::getById($course)->validate('canUpdate', match($kind) {
			\learning\EnrollmentQuestion::ENROLLMENT => 'acceptEnrollmentQuestions',
			\learning\EnrollmentQuestion::SURVEY => 'acceptSurveyQuestions',
		});
		$eStructureCommunity = $eCourse['community'];
	}

	$replaces = INPUT('replaces', '?int');

	if($replaces !== NULL) {

		// Seul un questionnaire se remplace, et la formation s'est validée pour lui.
		if(
			$eCourse->empty() or
			$kind !== \learning\EnrollmentQuestion::SURVEY
		) {
			throw new NotExpectedAction('Replaces');
		}

		// La question remplacée se contrôle à la construction de `replaces` (`EnrollmentQuestion::properties()`).
		$eEnrollmentQuestionReplaced = \learning\EnrollmentQuestionLib::getById($replaces)->validate();

		return \learning\EnrollmentQuestionLib::getReplacementElement($eCourse, $eEnrollmentQuestionReplaced);

	}

	return \learning\EnrollmentQuestionLib::getCreateElement($eStructureCommunity, $eCourse, $kind);

};

new Page()
	->post('doCreate', function($data) use($createElement) {

		$eEnrollmentQuestion = $createElement()->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$eEnrollmentQuestion->build(\learning\EnrollmentQuestionLib::getPropertiesCreate()($eEnrollmentQuestion), $_POST, new \PropertyList('create'));

		$cEnrollmentChoice = \learning\EnrollmentChoiceLib::buildForQuestion($eEnrollmentQuestion, POST('choices', 'array', []));

		$fw->validate();

		\learning\EnrollmentQuestionLib::create($eEnrollmentQuestion, $cEnrollmentChoice);

		throw new ReloadAction('learning', $eEnrollmentQuestion->isReplacement() ? 'EnrollmentQuestion::replaced' : 'EnrollmentQuestion::created');

	})
	->post('doUpdate', function($data) {

		$eEnrollmentQuestion = \learning\EnrollmentQuestionLib::getById(POST('id'))->validate('canUpdate', 'acceptUpdate');

		\learning\EnrollmentQuestionLib::fillAnswered($eEnrollmentQuestion);

		$fw = new FailWatch();

		$properties = \learning\EnrollmentQuestionLib::getPropertiesUpdate()($eEnrollmentQuestion);

		$eEnrollmentQuestion->build($properties, $_POST, new \PropertyList('update'));

		$cEnrollmentChoice = \learning\EnrollmentChoiceLib::buildForQuestion($eEnrollmentQuestion, POST('choices', 'array', []));

		$fw->validate();

		\learning\EnrollmentQuestionLib::update($eEnrollmentQuestion, $properties, $cEnrollmentChoice);

		// Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de
		// la page entière : la page entière, qui poste son origine, rouvre l'adresse du panneau, et la
		// suppression qui suit la garde.
		if(
			(POST('origin') === 'list' and $eEnrollmentQuestion->isCourse() === FALSE) or
			(POST('origin') === 'course' and $eEnrollmentQuestion->isCourse())
		) {
			throw new RedirectAction(\learning\EnrollmentQuestionUi::urlUpdate($eEnrollmentQuestion).'&success=learning\\EnrollmentQuestion::updated', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'EnrollmentQuestion::updated');

	})
	/**
	 * Le droit de ranger est celui d'écrire une question du réseau : il se lit sur une question neuve
	 * du réseau posté, qui n'est pas écrite.
	 */
	->post('doUpdatePositions', function($data) use($getKind) {

		$kind = $getKind();

		$eStructureCommunity = \structure\StructureLib::getById(POST('community'))->validate();

		\learning\EnrollmentQuestionLib::getCreateElement($eStructureCommunity, new \learning\Course(), $kind)->validate('canWrite', 'acceptWrite');

		$positions = json_decode(POST('positions'), TRUE);

		if(is_array($positions) === FALSE) {
			throw new NotExpectedAction('Positions');
		}

		$fw = new FailWatch();

		\learning\EnrollmentQuestionLib::updatePositions($eStructureCommunity, $kind, array_map(intval(...), $positions));

		$fw->validate();

		throw new VoidAction();

	});

new \learning\EnrollmentQuestionPage()
	->getCreateElement(fn($data) => $createElement())
	/**
	 * `ModulePage::update()` lit les propriétés du panneau avant d'appeler sa closure, et celles d'une
	 * question répondue n'ont plus son type : la question sait si elle a reçu une réponse avant.
	 */
	->applyElement(function($data, \learning\EnrollmentQuestion $eEnrollmentQuestion) {
		\learning\EnrollmentQuestionLib::fillAnswered($eEnrollmentQuestion);
	})
	/**
	 * Une question neuve part avec le nombre de choix le plus petit qu'elle accepte, vides, que le
	 * panneau ne montre qu'une fois un type à choix retenu. Une remplaçante part avec ceux de la
	 * question du réseau.
	 */
	->create(function($data) {

		for($position = $data->e['cEnrollmentChoice']->count(); $position < \learning\EnrollmentQuestion::CHOICES_MIN; $position++) {
			$data->e['cEnrollmentChoice'][] = new \learning\EnrollmentChoice(['label' => NULL]);
		}

		throw new ViewAction($data);

	})
	/**
	 * En page entière, l'origine nomme l'écran d'où s'ouvre la question : la liste du réseau pour une
	 * question du réseau, l'éditeur de la formation pour une question de formation. En panneau, il n'y
	 * en a pas, et le panneau se recharge sur l'écran qu'il recouvre.
	 */
	->update(function($data) {

		if(Route::getRequestedWith() === 'ajax') {
			$data->origin = '';
		} else {
			$data->origin = $data->e->isCourse() ? 'course' : 'list';
		}

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		// Supprimer une remplaçante rend à la formation la question du réseau.
		$success = $data->e->isReplacement() ? 'EnrollmentQuestion::networkRestored' : 'EnrollmentQuestion::deleted';

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse redemanderait la question supprimée. L'adresse se lit sur la
		// question, l'origine postée ne fait que la demander.
		if(
			POST('origin') === 'list' and
			$data->e->isCourse() === FALSE
		) {
			throw new RedirectAction(\learning\EnrollmentQuestionUi::urlCommunity($data->e['community'], $data->e['kind']).'?success=learning\\'.$success, httpStatus: 'HTTP/1.1 302 Found');
		}

		if(
			POST('origin') === 'course' and
			$data->e->isCourse()
		) {
			$eCourse = \learning\CourseLib::getById($data->e['course']);
			throw new RedirectAction(\learning\CourseUi::urlEdition($eCourse).'?tab='.\learning\CourseUi::getEditionEnrollmentTab($eCourse).'&success=learning\\'.$success, httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', $success);

	});
?>
