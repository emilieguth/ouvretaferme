<?php
/**
 * Le diagnostic de positionnement d'un réseau sur son adresse publique, `reseau.<domaine>/{fqn}/diagnostic`
 * (`DiagnosticLib`) : l'accueil, les étapes, le résultat et la demande d'échange.
 *
 * Seulement pour un compte connecté (décidé le 2026-12-13) : le compte garde le diagnostic, qui part
 * ensuite avec l'inscription à une date du réseau. Un visiteur lit l'accueil et la carte qui le
 * connecte, et chaque autre adresse le ramène à l'accueil. Le compte ne lit et n'écrit que ses propres
 * diagnostics : chaque route le lit par lui, puis le juge par `Diagnostic::canRead()` ou `canCreate()`.
 *
 * Le réseau a le diagnostic quand une formation publiée porte chaque niveau (`Course::diagnostic`) :
 * sans elles, chaque adresse rend la 404.
 */

/**
 * Un lien mort ou un réseau sans diagnostic mène à une vraie page 404, comme la page publique de ses
 * formations (`learningPublicNotFound()`).
 */
function learningDiagnosticNotFound($data): ViewAction {

	$action = new ViewAction($data, '/error:404');
	$action->setStatusCode(404);

	return $action;

}

/**
 * Sans compte, ou sans diagnostic pour la page du résultat, la page revient à l'accueil.
 */
function learningDiagnosticHome($data): RedirectAction {
	return new RedirectAction(\learning\DiagnosticUi::url($data->eCommunity), httpStatus: 'HTTP/1.1 302 Found');
}

$start = function($data) {

	$data->eCommunity = \structure\CommunityLib::getByAddress(GET('fqn'));
	$data->eStructureCommunity = \structure\StructureLib::getById($data->eCommunity->empty() ? NULL : $data->eCommunity['structure']['id']);

	if(
		$data->eStructureCommunity->empty() or
		$data->eStructureCommunity->isNetwork() === FALSE or
		$data->eStructureCommunity->acceptLearning() === FALSE
	) {
		throw learningDiagnosticNotFound($data);
	}

	$data->eStructureCommunity['community'] = $data->eCommunity;

	$data->cCourse = \learning\DiagnosticLib::getCoursesByCommunity($data->eStructureCommunity);

	if($data->cCourse->empty()) {
		throw learningDiagnosticNotFound($data);
	}

	$data->eUser = \user\ConnectionLib::getOnline();

};

new Page($start)
	/**
	 * L'accueil, ou une étape quand `step` la nomme : « Modifier mes réponses » rouvre la première avec
	 * les réponses du dernier diagnostic.
	 */
	->get('/reseau/{fqn}/diagnostic', function($data) {

		if(GET('fqn') !== $data->eCommunity['fqn']) {
			throw learningDiagnosticHome($data);
		}

		$data->step = NULL;

		if(
			$data->eUser->notEmpty() and
			GET('step') === 'Q1'
		) {
			$data->e = \learning\DiagnosticLib::getCreateElement($data->eStructureCommunity, $data->eUser);
			$data->e['steps'] = \learning\DiagnosticLib::getSteps($data->e['answers']);
			$data->step = 'Q1';
		}

		throw new ViewAction($data);

	})
	/**
	 * Une étape envoyée : ses réponses rejoignent celles qui la précèdent, puis vient l'étape suivante,
	 * la précédente avec « Retour », ou le diagnostic écrit et son résultat après la dernière. Les
	 * réponses voyagent dans le formulaire, rien ne s'écrit avant la fin.
	 */
	->post('/reseau/{fqn}/diagnostic/:doStep', function($data) {

		$step = POST('step', 'string');

		if(in_array($step, \learning\DiagnosticLib::STEPS, TRUE) === FALSE) {
			throw new NotExpectedAction('Unknown step');
		}

		$data->e = new \learning\Diagnostic([
			'community' => $data->eStructureCommunity,
			'user' => $data->eUser,
			'step' => $step,
		]);

		if(
			$data->eUser->empty() or
			$data->e->canCreate() === FALSE
		) {
			throw learningDiagnosticHome($data);
		}

		$fw = new FailWatch();

		$data->e->build(['answers'], $_POST);

		$fw->validate();

		$steps = \learning\DiagnosticLib::getSteps($data->e['answers']);
		$position = array_search($step, $steps, TRUE);

		// QA ou V7 envoyée quand les réponses des bases ont refermé leur porte.
		if($position === FALSE) {
			throw new NotExpectedAction('Step not asked');
		}

		$data->e['steps'] = $steps;

		if(POST('direction') === 'back') {

			$data->step = $steps[max(0, $position - 1)];

			throw new ViewAction($data);

		}

		if($position < count($steps) - 1) {

			$data->step = $steps[$position + 1];

			throw new ViewAction($data);

		}

		\learning\DiagnosticLib::create($data->e);

		throw new RedirectAction(\learning\DiagnosticUi::urlResult($data->eCommunity));

	})
	/**
	 * Le résultat du dernier diagnostic du compte, la formation qu'il recommande et ses dates.
	 */
	->get('/reseau/{fqn}/diagnostic/resultat', function($data) {

		$data->e = \learning\DiagnosticLib::getLastByUser($data->eStructureCommunity, $data->eUser);

		if(
			$data->e->empty() or
			$data->e->canRead() === FALSE
		) {
			throw learningDiagnosticHome($data);
		}

		\learning\DiagnosticLib::fill($data->e);
		$data->eCourse = $data->cCourse[$data->e->getLevel()];
		$data->cDate = \learning\DateLib::getPublicByCourse($data->eCourse);

		throw new ViewAction($data);

	})
	->get('/reseau/{fqn}/diagnostic/echange', function($data) {

		$data->e = \learning\DiagnosticLib::getLastByUser($data->eStructureCommunity, $data->eUser);

		if(
			$data->e->empty() or
			$data->e->canRead() === FALSE or
			$data->e->acceptCall() === FALSE
		) {
			throw learningDiagnosticHome($data);
		}

		$data->eUser = \user\UserLib::getById($data->eUser, ['id', 'firstName', 'lastName', 'email', 'phone']);

		throw new ViewAction($data);

	})
	->post('/reseau/{fqn}/diagnostic/echange/:doCall', function($data) {

		$data->e = \learning\DiagnosticLib::getLastByUser($data->eStructureCommunity, $data->eUser);

		if(
			$data->e->empty() or
			$data->e->canRead() === FALSE or
			$data->e->acceptCall() === FALSE
		) {
			throw new NotExpectedAction('No call to request');
		}

		$fw = new FailWatch();

		$data->e->build(['callPhone', 'callSlot', 'callNote'], $_POST);

		$fw->validate();

		\learning\DiagnosticLib::call($data->e);

		throw new RedirectAction(\learning\DiagnosticUi::urlResult($data->eCommunity).'?success=learning\\Diagnostic::called');

	});
?>
