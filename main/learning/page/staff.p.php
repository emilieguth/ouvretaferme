<?php
/**
 * Les encadrants d'une formation, depuis son éditeur : on les ajoute, on règle leur rôle et le
 * contact de la formation, on les retire, dans un panneau. Ils se lisent sur la fiche, dans l'ordre
 * où ils ont été ajoutés. Chaque ligne rattache une personne du réseau (`learning\Supervisor`).
 */
new \learning\StaffPage()
	->getCreateElement(function($data) {

		return new \learning\Staff([
			'course' => \learning\CourseLib::getById(INPUT('course'))->validate('acceptWrite'),
			'supervisor' => new \learning\Supervisor()
		]);

	})
	->create(function($data) {

		$data->eSupervisor = \learning\SupervisorLib::getCreateElement($data->e['course']['community']);
		$data->e['cSupervisor'] = \learning\SupervisorLib::getForCourse($data->e['course']);
		$data->e['cSupervisorMember'] = \learning\SupervisorLib::getMembersForCourse($data->e['course']);
		$data->e['eUserOnline'] = \user\ConnectionLib::getOnline();

		throw new ViewAction($data);

	})
	// Trois chemins. `source` départage les deux premiers : `pick` rattache une personne que le réseau
	// connait déjà, tout autre envoi crée la personne dans le réseau de la formation puis la rattache.
	// Le second construit la personne d'abord et s'arrête à ses refus : l'étape `Staff::contact.noEmail`
	// lit l'adresse qu'elle vient de recevoir. Le rôle est lu par les deux `build()` : celui de la
	// formation devient le rôle habituel de la personne. Le troisième part de la même liste que `pick`,
	// sur un membre du réseau sans fiche (`user-<compte>`) : sa fiche se crée depuis son compte, puis
	// la ligne, comme le second.
	->post('doCreate', function($data) {

		$fw = new FailWatch();

		$eStaff = new \learning\Staff([
			'course' => \learning\CourseLib::getById(POST('course'))->validate('acceptWrite')
		]);

		$eStaff->validate('canCreate', 'acceptCreate');

		$eSupervisorMember = (POST('source') === 'pick') ? \learning\SupervisorLib::getMemberPosted($eStaff['course'], POST('supervisor')) : new \learning\Supervisor();

		if(
			POST('source') === 'pick' and
			$eSupervisorMember->empty()
		) {

			$eStaff['cStaff'] = \learning\StaffLib::getByCourse($eStaff['course']);
			$eStaff['cSupervisor'] = \learning\SupervisorLib::getForCourse($eStaff['course']);

			$eStaff->build(\learning\StaffLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

			$fw->validate();

			\learning\StaffLib::create($eStaff);

		} else {

			if($eSupervisorMember->notEmpty()) {

				$eSupervisor = $eSupervisorMember;

				$eSupervisor->validate('canCreate', 'acceptCreate');

				$eSupervisor->build(\learning\SupervisorLib::getPropertiesCreate('member'), [
					'name' => $eSupervisor['name'],
					'email' => $eSupervisor['email'],
					'role' => POST('role')
				], new \PropertyList('create'));

			} else {

				$eSupervisor = \learning\SupervisorLib::getCreateElement($eStaff['course']['community']);

				$eSupervisor->validate('canCreate', 'acceptCreate');

				$eSupervisor->build(\learning\SupervisorLib::getPropertiesCreate('course'), $_POST, new \PropertyList('create'));

			}

			$fw->validate();

			$eStaff['supervisor'] = $eSupervisor;

			$eStaff->build(\learning\StaffLib::getPropertiesCreate('supervisor'), $_POST, new \PropertyList('create'));

			$fw->validate();

			// « Ajouter et inviter au réseau » : la personne saisie avec une adresse est invitée dans
			// la foulée. L'invitation se juge avant l'écriture, pour qu'un refus n'ajoute rien.
			$invite = (
				$eSupervisorMember->empty() and
				$eSupervisor['email'] !== NULL and
				$eStaff['course']['community']->isNetwork()
			);

			// Une ancienne du réseau ne revient que par son administrateur : saisie par quelqu'un
			// d'autre, elle s'ajoute sans invitation (décidé le 2026-12-10).
			$former = (
				$invite and
				$eStaff['course']['community']->canManage() === FALSE and
				\learning\SupervisorLib::isFormer($eStaff['course']['community'], $eSupervisor['email'])
			);

			$eInvite = ($invite and $former === FALSE) ? \learning\SupervisorLib::prepareInvite($eSupervisor) : new \structure\Invite();

			$fw->validate();

			\learning\StaffLib::createWithSupervisor($eStaff, $eSupervisor);

			\learning\SupervisorLib::invite($eInvite);

			$fw->validate();

			if($eInvite->notEmpty()) {
				throw new ReloadAction('learning', 'Staff::createdInvited');
			}

			if($former) {
				throw new ReloadAction('learning', 'Staff::createdFormer');
			}

		}

		$fw->validate();

		throw new ReloadAction('learning', 'Staff::created');

	})
	/**
	 * « Inviter au réseau » et « Renvoyer l'invitation », une seule route : la personne de la ligne est
	 * invitée au rôle Encadrant du réseau de la formation, ou son invitation en attente renvoyée
	 * (`SupervisorLib::prepareInvite()`). Rien ne se poste que la ligne.
	 */
	->write('doInvite', function($data) {

		$eSupervisor = $data->e['supervisor'];

		if($eSupervisor['community']->is($data->e['course']['community']) === FALSE) {
			throw new NotExpectedAction('Supervisor of another community');
		}

		$fw = new FailWatch();

		$eInvite = \learning\SupervisorLib::prepareInvite($eSupervisor);

		$fw->validate();

		\learning\SupervisorLib::invite($eInvite);

		$fw->validate();

		if($eInvite->empty()) {
			throw new ReloadAction('learning', 'Supervisor::inviteMember');
		}

		throw new ReloadAction('learning', $eInvite->exists() ? 'Supervisor::inviteResent' : 'Supervisor::invited');

	})
	->update(function($data) {

		$eSupervisor = $data->e['supervisor'];

		\learning\SupervisorLib::fillStates($data->e['course']['community'], new Collection([$eSupervisor]));

		// Seul l'administrateur réinvite une personne qui a quitté le réseau : l'écran le lui dit.
		$eSupervisor['former'] = (
			$eSupervisor['state'] === \learning\Supervisor::STATE_OUTSIDE and
			$eSupervisor['email'] !== NULL and
			$eSupervisor['community']->canManage() and
			\learning\SupervisorLib::isFormer($eSupervisor['community'], $eSupervisor['email'])
		);

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre.
		$data->origin = (Route::getRequestedWith() === 'ajax') ? '' : 'staff';

		throw new ViewAction($data);

	})
	/**
	 * Rendu seul, le panneau se rechargerait par une requête ajax, que sa lecture ne sait pas venue de la
	 * page entière : la page entière, qui poste son origine, rouvre l'adresse du panneau, et la
	 * suppression qui suit la garde.
	 */
	->doUpdate(function($data) {

		if(POST('origin') === 'staff') {
			throw new RedirectAction(\learning\StaffUi::urlUpdate($data->e).'&success=learning\\Staff::updated', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Staff::updated');

	})
	->doDelete(function($data) {

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse redemanderait l'encadrant retiré.
		if(POST('origin') === 'staff') {
			throw new RedirectAction(\learning\CourseUi::urlEdition($data->e['course']).'?tab=staff&success=learning\\Staff::deleted', httpStatus: 'HTTP/1.1 302 Found');
		}

		throw new ReloadAction('learning', 'Staff::deleted');

	});
?>
