<?php
new \website\WebpagePage(function($data) {

		\structure\StructureLib::load($data);

		$data->eWebsite = \website\WebsiteLib::getByStructure($data->eStructure)->validate();

	})
	->create(fn($data) => throw new ViewAction($data))
	->getCreateElement(function($data) {

		return new \website\Webpage([
			'website' => $data->eWebsite,
			'structure' => $data->eWebsite['structure'],
			'template' => \reference\WebsiteTemplateLib::getByFqn('open')
		]);

	})
	->doCreate(function($data) {
		throw new RedirectAction('/website/manage?id='.$data->eWebsite['structure']['id'].'&success=website\\Webpage::created');
	});

new \website\WebpagePage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \website\Webpage $e) {

		$e['website'] = \website\WebsiteLib::getById($e['website']);

		$e->validate('canWrite');

	})
	->update()
	->doUpdate(function($data) {
		throw new ReloadAction('website', 'Webpage::updated');
	})
	->doUpdateProperties('doUpdateStatus', ['status'], fn() => throw new ReloadAction(), addValidate: ['acceptUpdateStatus'])
	->read('updateContent', function($data) {

		$data->eStructure->validate('canManage');

		throw new DynamicAction($data);

	})
	->doUpdateProperties('doUpdateContent', ['content'], fn($data) => throw new ViewAction($data))
	->doDelete(function($data) {
		throw new ReloadAction('website', 'Webpage::deleted');
	});
?>
