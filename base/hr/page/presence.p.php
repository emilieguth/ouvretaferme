<?php
new \hr\PresencePage(function($data) {

		\structure\StructureLib::load($data)->validate('canManage');

	})
	->getCreateElement(function($data) {

		$e = new \hr\Presence([
			'structure' => $data->eStructure,
			'cUser' => \hr\TeammateLib::getUsersByStructure($data->eStructure)
		]);

		if(request_exists('user')) {
			$e['user'] = $e['cUser'][REQUEST('user', 'int')] ?? new \user\User();
		} else {
			$e['user'] = new \user\User();
		}

		return $e;

	})
	->create(function($data) {

		if($data->eStructure->acceptHr()) {

			$data->eContract = \hr\ContractLib::getNew();
			$data->eContract['structure'] = $data->eStructure;
			$data->eContract['reference'] = \hr\OvertimeLib::getReference($data->eStructure, \Clock::date());

		} else {
			$data->eContract = new \hr\Contract();
		}

		throw new \ViewAction($data);

	})
	/**
	 * Écrit à la main, et non par le `doCreate` de `ModulePage` : la période et son contrat passent tous deux par
	 * `build()`, puis s'écrivent ensemble dans la transaction de `PresenceLib`.
	 */
	->post('doCreate', function($data) {

		$fw = new FailWatch();

		$e = new \hr\Presence([
			'structure' => $data->eStructure
		]);

		$e->validate('canCreate', 'acceptCreate');

		$e->build(\hr\PresenceLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		if(
			$data->eStructure->acceptHr() and
			\hr\ContractLib::isPosted()
		) {

			$e['eContract'] = new \hr\Contract();
			$e['eContract']->build(\hr\ContractLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		}

		$fw->validate();

		\hr\PresenceLib::create($e);

		throw new BackAction('hr', 'Presence::created');

	});

new \hr\PresencePage(fn($data) => \structure\StructureLib::load($data))
	// `acceptHr()` lit le type et les drapeaux de la structure, qu'un délégué ne garantit pas au-delà de son id.
	->applyElement(function($data, \hr\Presence $e) {

		$e['structure'] = $data->eStructure;

	})
	->update(function($data) {

		if($data->e['structure']->acceptHr()) {

			$data->eContract = \hr\ContractLib::getByPresence($data->e);

			if($data->eContract->empty()) {
				$data->eContract = \hr\ContractLib::getNew();
			}

			$data->eContract['structure'] = $data->e['structure'];
			$data->eContract['reference'] = \hr\OvertimeLib::getReference($data->e['structure'], \Clock::date());

		} else {
			$data->eContract = new \hr\Contract();
		}

		$data->isLast = \hr\PresenceLib::isLast($data->e);

		// RH fermée, le panneau ne propose pas un effacement que `PresenceLib::delete()` refuserait.
		$data->e['isKeptByHr'] = \hr\PresenceLib::isKeptByHr($data->e);

		// Ce que le panneau annonce avant de raccourcir ou d'effacer la période : la dernière fin d'absence qu'elle couvre,
		// qu'un jour de départ plus tôt couperait, et le nombre d'absences qu'elle porte. RH fermée, un tel départ est
		// refusé (`PresenceLib::update()`) : le panneau n'en demande pas confirmation, le refus le dit.
		$cAbsence = \hr\AbsenceLib::getByPresence($data->e);

		$data->e['absences'] = $cAbsence->count();
		$data->e['absenceUntil'] = NULL;

		if(
			$cAbsence->notEmpty() and
			$data->e['structure']->acceptHrOffer()
		) {

			$data->e['absenceUntil'] = substr(max($cAbsence->getColumn('to')), 0, 10);

			// Une absence qui déborde sur une période suivante y garde ses jours, et ne perd que ceux de celle-ci.
			if($data->e['to'] !== NULL) {
				$data->e['absenceUntil'] = min($data->e['absenceUntil'], $data->e['to']);
			}

		}

		throw new \ViewAction($data);

	})
	->write('doUpdate', function($data, \hr\Presence $e) {

		$fw = new FailWatch();

		$e->build(\hr\PresenceLib::getPropertiesUpdate(), $_POST, new \PropertyList('update'));

		// RH éteinte, le formulaire ne porte pas le contrat, que `updateWithContract()` effacerait : la période
		// s'écrit seule, comme par l'API, et le contrat revient au rallumage.
		if($e['structure']->acceptHr() === FALSE) {

			$fw->validate();

			\hr\PresenceLib::update($e, \hr\PresenceLib::getPropertiesUpdate());

			$fw->validate();

			throw new BackAction('hr', 'Presence::updated');

		}

		$eContract = new \hr\Contract();

		// Sans contrat posté, `updateWithContract()` efface celui que la période avait.
		if(\hr\ContractLib::isPosted()) {
			$eContract->build(\hr\ContractLib::getPropertiesUpdate(), $_POST, new \PropertyList('update'));
		}

		$fw->validate();

		\hr\PresenceLib::updateWithContract($e, \hr\PresenceLib::getPropertiesUpdate(), $eContract);

		$fw->validate();

		throw new BackAction('hr', 'Presence::updated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	// La suppression part aussi du panneau de la période : recharger le calque rechargerait ce panneau, dont la
	// période n'existe plus. On recharge donc la page en fermant les panneaux.
	->doDelete(function($data) {

		// La dernière période sort la personne de l'équipe, et son adhésion gardée si elle n'a plus d'accès : sa fiche
		// n'existe alors plus, et son adresse ne doit pas rester l'entrée courante de l'historique.
		if(\structure\MemberLib::isMember($data->e['user'], $data->eStructure, NULL) === FALSE) {
			throw new RedirectAction(\structure\StructureUi::urlTeam($data->eStructure).'?success=hr\\Presence::deleted', 'replace');
		}

		throw new ReloadAction('hr', 'Presence::deleted');

	});
?>
