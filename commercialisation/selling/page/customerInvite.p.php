<?php
new \structure\InvitePage(function($data) {

		\structure\StructureLib::connectByIds(\selling\Customer::model(), [REQUEST('customer', 'int')]);

		$data->eCustomer = \selling\CustomerLib::getById(REQUEST('customer'))->validate('canManage', 'acceptInvite');

	})
	->getCreateElement(function($data) {

		return new \structure\Invite([
			'structure' => $data->eCustomer['structure'],
			'type' => \structure\Invite::CUSTOMER,
			'email' => $data->eCustomer['email'],
			'eCustomer' => $data->eCustomer,
			'eInvitePending' => \selling\CustomerInviteLib::getByCustomer($data->eCustomer)
		]);

	})
	->create(fn($data) => throw new ViewAction($data))
	->doCreate(function($data) {
		throw new ReloadAction('structure', 'Invite::created');
	});
?>
