<?php
/**
 * Les encadrants d'un réseau, d'un groupe de formation ou de l'équipe Ouvretaferme, depuis leur
 * liste : on les ajoute, on corrige leur fiche, on les désactive et on les supprime. Une personne
 * nait chez qui la saisit (`community`, vide pour l'équipe) et n'en change plus.
 *
 * Le droit et l'état sont ceux de l'élément (`Supervisor::canRead()`, `acceptWrite()`), que chaque
 * route valide : la page n'a pas de porte à elle.
 */
new \learning\SupervisorPage()
	->getCreateElement(function($data) {

		$community = INPUT('community', '?int');

		// Un groupe inconnu se lirait comme l'équipe : il est refusé ici.
		return \learning\SupervisorLib::getCreateElement(
			$community === NULL ? new \structure\Structure() : \structure\StructureLib::getById($community)->validate()
		);

	})
	// `coursesContact` est lu par l'étape `Supervisor::email.contact` pendant `build()`, et `courses`
	// par la ligne que le changement de statut redessine et par le pied de la fiche, qui ne laisse
	// supprimer que l'encadrant d'aucune formation. La ligne redessinée dit aussi l'état de la
	// personne dans son réseau.
	->applyElement(function($data, \learning\Supervisor $e) {

		\learning\SupervisorLib::fillCourses(new Collection([$e]));
		\learning\SupervisorLib::fillStates($e['community'], new Collection([$e]));

	})
	->create()
	->doCreate(fn() => throw new ReloadAction('learning', 'Supervisor::created'))
	->update(function($data) {

		$data->e['cStaff'] = \learning\StaffLib::getBySupervisor($data->e);

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'list';

		throw new ViewAction($data);

	})
	/**
	 * Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de la
	 * page entière : la page entière, qui poste son origine, rouvre l'adresse du panneau, et la
	 * suppression qui suit la garde.
	 */
	->doUpdate(function($data) {

		if(POST('origin') === 'list') {
			throw new RedirectAction(\learning\SupervisorUi::urlUpdate($data->e).'&success=learning\\Supervisor::updated', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Supervisor::updated');

	})
	// Le statut n'est pas un champ de la fiche (`SupervisorLib::getPropertiesUpdate()`) : désactiver
	// et réactiver sont un geste à part, joué depuis la ligne, qui seule est redessinée.
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		$data->withAccount = \user\ConnectionLib::isSuper();

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse redemanderait l'encadrant supprimé. Elle mène à la liste du groupe
		// où la personne est née, ou à celle de l'équipe Ouvretaferme.
		if(POST('origin') === 'list') {
			$url = $data->e['community']->empty() ? \learning\SupervisorUi::urlAdmin() : \learning\SupervisorUi::urlCommunity($data->e['community']);
			throw new RedirectAction($url.'?success=learning\\Supervisor::deleted', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Supervisor::deleted');

	});

/**
 * « Rejoindre les encadrants » : le compte connecté prend les fiches du réseau à son adresse, que la
 * connexion lui aurait données s'il s'était connecté après leur saisie (`UserObserverLib::logIn()`).
 * Le geste ne lit que le réseau posté et le compte en ligne : rien d'autre ne se désigne. Sous une
 * connexion « en tant que », le compte en ligne n'est pas celui de la personne, qui seule rejoint.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		if(\user\ConnectionLib::isLoggedExternal()) {
			throw new NotAllowedAction();
		}

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canRead');

		if($data->eStructure->isNetwork() === FALSE) {
			throw new NotExpectedAction('Not a network');
		}

		// `acceptLearning()` lit les fonctionnalités du réseau, qui ne se lisent que sur le réseau ouvert.
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		if($data->eStructure->acceptLearning() === FALSE) {
			throw new NotExistsAction();
		}

	})
	->post('doJoin', function($data) {

		$eUser = \user\ConnectionLib::getOnline();

		if(\learning\SupervisorLib::hasJoinable($data->eStructure, $eUser) === FALSE) {
			throw new NotAllowedAction($data->eStructure);
		}

		\learning\SupervisorLib::attachByUser($eUser, $data->eStructure);

		throw new RedirectAction(\util\HttpUi::setArgument(\learning\DateUpcomingUi::url($data->eStructure), 'success', 'learning\\Supervisor::joined'));

	});
?>
