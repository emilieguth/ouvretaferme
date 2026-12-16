<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

	})
	->get('/ferme/{id}/contacts', function($data) {

		$data->eStructure->validate('canCommunication');

		\structure\MemberLib::setView('viewMailingCategory', $data->eStructure, \structure\Member::CONTACT);

		$data->search = \mail\ContactLib::getSearch($data->eStructure, $_GET);

		$data->page = GET('page', 'int');

		$data->nContact = \mail\ContactLib::countByStructure($data->eStructure, $data->search);
		$data->cContact = \mail\ContactLib::getByStructure($data->eStructure, $data->page, withCustomer: TRUE, search: $data->search);

		$data->counts = \mail\ContactLib::getMailingCounts($data->eStructure, $data->search->empty(['source', 'cShop']) ? $data->nContact : \mail\ContactLib::countByStructure($data->eStructure));

		throw new DynamicAction($data);

	});

?>
