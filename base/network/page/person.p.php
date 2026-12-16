<?php
/**
 * Les fiches de personne qu'un réseau tient, depuis son annuaire et la page de chaque fiche : on les ajoute, on les
 * corrige, on les retire du réseau. Une fiche nait dans le réseau qui la saisit (`community`, jamais postée) et n'en
 * change plus.
 *
 * Le droit et l'état sont ceux de l'élément (`Person::canRead()`, `acceptWrite()`), que chaque route valide : l'équipe
 * du réseau, qui l'administre ou le conseille. Retirer du réseau est refusé sur la fiche d'un membre, qui part par son
 * adhésion (`acceptUpdateStatus()`) ; inviter reste à qui administre (`\structure\Invite::canWrite()`).
 */
new \network\PersonPage()
	->getCreateElement(function($data) {

		$eStructure = \structure\StructureLib::getById(INPUT('community', 'int'))->validate();

		return new \network\Person([
			'community' => $eStructure
		]);

	})
	->create()
	->doCreate(function($data) {

		// Une fiche revenue se nomme dans le bandeau : le message, qui a besoin du nom, suit une navigation en ajax.
		if($data->e['restored']) {
			throw new ViewAction($data, ':doRestore');
		}

		throw new RedirectAction(\network\PersonUi::url($data->e).'?success=network\\Person::created');

	})
	->update()
	->doUpdate(fn() => throw new ReloadAction('network', 'Person::updated'))
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {

		throw new RedirectAction(\structure\StructureUi::urlCommunityMembers($data->e['community']).'?success=network\\Person::retired');

	}, validate: ['canUpdate', 'acceptUpdateStatus']);
?>
