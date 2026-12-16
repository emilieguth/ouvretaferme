<?php
/**
 * « Ajouter depuis mes clients » : le bureau d'une AMAP ajoute comme adhérents des clients particuliers
 * d'une structure productrice qu'il administre aussi et qui livre l'AMAP.
 *
 * Deux droits, sur deux structures. Sur l'AMAP, ceux de « Ajouter un adhérent » (`CustomerPage`,
 * `doCreate`) ; sur la structure productrice, l'administration écrite et `canPersonalData()`, la garde
 * de l'export de ses clients. La structure se cherche parmi celles-là qui livrent l'AMAP
 * (`CustomerLinkLib::getStructures()`), jamais par son identifiant seul, et les fiches cochées parmi
 * ses candidats.
 */
$getStructure = function(\Collection $cStructure, ?int $producer): \structure\Structure {

	if($producer !== NULL) {
		return $cStructure->offsetExists($producer) ? $cStructure[$producer] : new \structure\Structure();
	}

	return ($cStructure->count() === 1) ? $cStructure->first() : new \structure\Structure();

};

new Page()
	->get('create', function($data) use($getStructure) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage', 'isAmap');

		new \selling\Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User()
		])->validate('canCreate', 'acceptCreate', 'canManage', 'acceptAmapCreate');

		$data->cStructure = \amap\CustomerLinkLib::getStructures($data->eStructure, \user\ConnectionLib::getOnline());

		if($data->cStructure->empty()) {
			throw new NotExistsAction('structure\Structure producer');
		}

		$producer = GET('producer', '?int');

		$data->cCustomerMember = \amap\CustomerLinkLib::getMembers($data->eStructure);
		$data->eStructureProducer = $getStructure($data->cStructure, $producer);

		if($data->eStructureProducer->empty() and $producer !== NULL) {
			throw new NotExistsAction('structure\Structure producer');
		}

		// « Continuer » sans structure cochée : le choix poste `choose`, que l'ouverture du panneau n'a pas.
		if($data->eStructureProducer->empty() and get_exists('choose')) {
			throw new FailAction('amap\CustomerLink::producer.check');
		}

		// Plusieurs structures et aucune choisie : le panneau demande d'abord laquelle, et chacune dit
		// combien de ses clients peuvent devenir adhérents.
		if($data->eStructureProducer->empty()) {

			\amap\CustomerLinkLib::countAddable($data->cStructure, $data->cCustomerMember);

			throw new ViewAction($data, ':choose');

		}

		$data->cCustomer = \amap\CustomerLinkLib::getCandidates($data->eStructureProducer, $data->cCustomerMember)->find(fn(\selling\Customer $eCustomer) => $eCustomer['reason'] === NULL);
		$data->cCustomerGroup = \amap\CustomerLinkLib::getGroups($data->eStructureProducer, $data->cCustomer);

		$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);
		$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

		throw new ViewAction($data);

	})
	// La pesée reprend chaque case cochée : son compte, ceux qui n'ont pas d'adresse et la capacité de
	// l'AMAP s'écrivent en PHP, comme à l'ouverture du panneau.
	->post('weigh', function($data) use($getStructure) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage', 'isAmap');

		new \selling\Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User()
		])->validate('canCreate', 'acceptCreate', 'canManage', 'acceptAmapCreate');

		$data->cStructure = \amap\CustomerLinkLib::getStructures($data->eStructure, \user\ConnectionLib::getOnline());
		$data->eStructureProducer = $getStructure($data->cStructure, POST('producer', '?int'));

		if($data->eStructureProducer->empty()) {
			throw new NotExistsAction('structure\Structure producer');
		}

		$cCustomerAddable = \amap\CustomerLinkLib::getCandidates($data->eStructureProducer, \amap\CustomerLinkLib::getMembers($data->eStructure))->find(fn(\selling\Customer $eCustomer) => $eCustomer['reason'] === NULL);

		$selected = array_map(intval(...), POST('customers', 'array'));
		$data->cCustomerSelected = $cCustomerAddable->find(fn(\selling\Customer $eCustomer) => in_array($eCustomer['id'], $selected));

		$data->eConfiguration = \amap\ConfigurationLib::readByStructure($data->eStructure);
		$data->households = \selling\CustomerLib::getCountsByStructure($data->eStructure)[\selling\Customer::ACTIVE];

		throw new ViewAction($data);

	})
	->post('doCreate', function($data) use($getStructure) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage', 'isAmap');

		new \selling\Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User()
		])->validate('canCreate', 'acceptCreate', 'canManage', 'acceptAmapCreate');

		$cStructure = \amap\CustomerLinkLib::getStructures($data->eStructure, \user\ConnectionLib::getOnline());
		$eStructureProducer = $getStructure($cStructure, POST('producer', '?int'));

		if($eStructureProducer->empty()) {
			throw new NotExistsAction('structure\Structure producer');
		}

		$created = \amap\CustomerLinkLib::createCollection($data->eStructure, $eStructureProducer, POST('customers', 'array'));

		throw new ReloadAction('amap', 'CustomerLink::created', ['count' => $created]);

	});
?>
