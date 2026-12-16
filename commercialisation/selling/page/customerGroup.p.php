<?php
new \selling\CustomerGroupPage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate();

		// Le droit se juge sur le groupe, après : seul qui peut lire la structure la migre, comme `connectByIds()`
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		return new \selling\CustomerGroup([
			'structure' => $data->eStructure,
		]);

	})
	->create()
	->doCreate(fn($data) => throw new ReloadAction('selling', 'CustomerGroup::created'));

new \selling\CustomerGroupPage(fn($data) => \structure\StructureLib::connectByIds(\selling\CustomerGroup::model(), [INPUT('id')]))
	->read('get', function($data) {

		$data->e['structure'] = \structure\StructureLib::getById($data->e['structure']);

		$data->cGrid = \selling\GridLib::getByGroup($data->e);
		$data->cCustomer = \selling\CustomerLib::getByGroup($data->e);
		$data->cCustomerGroup = \selling\CustomerGroupLib::getByStructure($data->e['structure']);

		$data->eStructure = $data->e['structure'];

		throw new ViewAction($data);

	})
	->update()
	->doUpdate(fn($data) => throw new ReloadAction('selling', 'CustomerGroup::updated'))
	->doDelete(fn($data) => throw new ViewAction($data));

new Page()
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canWrite');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$type = \selling\CustomerGroup::POST('type', 'type');

		$data->cCustomerGroup = \selling\CustomerGroupLib::getFromQuery(POST('query'), $data->eStructure, $type);

		throw new \ViewAction($data);

	})
	->get('manage', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->cCustomerGroup = \selling\CustomerGroupLib::getForManage($data->eStructure);


		throw new ViewAction($data);

	});
?>
