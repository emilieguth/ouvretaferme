<?php
new Page()
	->get('/ferme/{id}/roles', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('acceptRoles', 'canManage');

		// Les rôles d'un réseau se règlent dans son administration, cette adresse n'existant que pour une ferme.
		if($data->eStructure->isCommunity()) {
			throw new RedirectAction(\structure\StructureUi::urlRole($data->eStructure));
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		\structure\MemberLib::setView('viewTeamCategory', $data->eStructure, \structure\Member::ROLE);

		$data->cRole = \structure\RoleLib::getByStructure($data->eStructure, withAdmin: FALSE);
		\structure\MemberLib::fillByRoles($data->eStructure, $data->cRole);

		$data->rights = \structure\RoleLib::getRights($data->eStructure);

		if($data->eStructure->acceptHr()) {
			$data->eStructure['absencesPending'] = \hr\AbsenceLib::countPending($data->eStructure);
		}

		throw new ViewAction($data);

	});

// La fiche d'un rôle, qu'ouvre son nom sur la page des rôles. Un rôle qui n'est pas sur cette page
// (l'administrateur, un rôle privé) ne s'ouvre pas par son adresse.
new Page()
	->get('show', function($data) {

		$data->eRole = \structure\RoleLib::getById(GET('id'));

		if($data->eRole->empty()) {
			throw new NotExistsAction();
		}

		$data->eStructure = \structure\StructureLib::getById($data->eRole['structure'])->validate('acceptRoles', 'canManage');

		// La fiche rend dans les pages d'une ferme : un réseau montre ses rôles dans son administration.
		if($data->eStructure->isCommunity()) {
			throw new RedirectAction(\structure\StructureUi::urlRole($data->eStructure));
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eRole['structure'] = $data->eStructure;
		$data->eRole->validate('canRead');

		if(\structure\RoleLib::getByStructure($data->eStructure, withAdmin: FALSE)->offsetExists($data->eRole['id']) === FALSE) {
			throw new NotExistsAction();
		}

		$data->rights = \structure\RoleLib::getRights($data->eStructure);
		$data->cMember = \structure\MemberLib::getByStructure($data->eStructure, index: NULL, eRole: $data->eRole);

		throw new ViewAction($data);

	});

new \structure\RolePage(function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

	})
	->applyElement(function($data, \structure\Role $e) {

		// Les droits d'un rôle dépendent du type de sa structure (`RoleLib::getRights()`), comme l'adresse de la
		// page des rôles, et une référence de rôle ne désigne la structure que par son identifiant.
		$e['structure'] = \structure\StructureLib::getById($e['structure']['id']);

	})
	->getCreateElement(function($data) {

		return \structure\RoleLib::getCreateElement(\structure\StructureLib::getById(INPUT('structure'))->validate());

	})
	->create(function($data) {

		$data->rights = \structure\RoleLib::getRights($data->e['structure']);

		throw new ViewAction($data);

	})
	->doCreate(fn($data) => throw new ReloadAction('structure', 'Role::created'))
	->update(function($data) {

		$data->rights = \structure\RoleLib::getRights($data->e['structure']);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ReloadAction('structure', 'Role::updated'))
	->doDelete(fn($data) => throw new RedirectAction(\util\HttpUi::setArgument(\structure\StructureUi::urlRole($data->e['structure']), 'success', 'structure\\Role::deleted')));
?>
