<?php
/**
 * L'annuaire d'un réseau, hors de la liste des personnes que sert `structure` (`/groupe/{id}/membres`) : la liste de
 * ses fermes, et la page de chaque fiche, de personne et de ferme.
 *
 * L'équipe du réseau seule y entre : ce sont ses fiches, qu'aucun membre producteur ne lit. Chaque fiche est relue
 * dans le réseau de l'adresse.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eStructure = \structure\StructureLib::getById(INPUT('id'))->validate('canRead');

		if($data->eStructure->isNetwork() === FALSE) {
			throw new NotExpectedAction('Not a network');
		}

		if($data->eStructure->getMember()->isStaff() === FALSE) {
			throw new NotAllowedAction($data->eStructure);
		}

	})
	/**
	 * Les fermes du réseau, actives ou parties, par nom.
	 */
	->get('/groupe/{id}/membres/fermes', function($data) {

		$data->status = (GET('status') === \network\Producer::INACTIVE) ? \network\Producer::INACTIVE : \network\Producer::ACTIVE;

		$data->cProducer = \network\ProducerLib::getByCommunity($data->eStructure, $data->status);
		$data->producers = \network\ProducerLib::countByCommunity($data->eStructure);

		throw new CommunityAction($data);

	})
	/**
	 * La fiche d'une personne du réseau. Celle d'un membre se lit sur son adhésion, dont la fiche porte déjà les
	 * gestes : l'adresse y mène.
	 */
	->get('/groupe/{id}/personne/{person}', function($data) {

		$data->ePerson = \network\PersonLib::getByIdForCommunity($data->eStructure, GET('person', 'int'));

		if($data->ePerson->empty()) {
			throw new NotExistsAction('Person');
		}

		$cPerson = new Collection([$data->ePerson['id'] => $data->ePerson]);

		\network\PersonLib::fillMember($data->eStructure, $cPerson);

		if($data->ePerson['member']->notEmpty()) {
			throw new RedirectAction('/structure/member:show?id='.$data->ePerson['member']['id']);
		}

		\network\PersonLib::fillProducers($data->eStructure, $cPerson);
		\network\PersonLib::fillInvited($cPerson, \structure\InviteLib::getMembersByStructure($data->eStructure));

		throw new CommunityAction($data);

	})
	/**
	 * La fiche d'une ferme du réseau, avec ses personnes.
	 */
	->get('/groupe/{id}/ferme/{producer}', function($data) {

		$data->eProducer = \network\ProducerLib::getByIdForCommunity($data->eStructure, GET('producer', 'int'));

		if($data->eProducer->empty()) {
			throw new NotExistsAction('Producer');
		}

		\network\ProducerLib::fillPersons($data->eStructure, new Collection([$data->eProducer['id'] => $data->eProducer]));

		throw new CommunityAction($data);

	});
?>
