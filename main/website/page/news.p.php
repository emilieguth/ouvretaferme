<?php
new \website\NewsPage(function($data) {

		\structure\StructureLib::load($data);

		$data->eWebsite = \website\WebsiteLib::getByStructure($data->eStructure)->validate();

	})
	->create(fn($data) => throw new DynamicAction($data))
	->getCreateElement(function($data) {
		return new \website\News([
			'website' => $data->eWebsite,
			'structure' => $data->eWebsite['structure'],
			'publishedAt' => \Clock::format('Y-m-d H:00:00')
		]);
	})
	->doCreate(function($data) {
		throw new RedirectAction('/website/manage?id='.$data->eWebsite['structure']['id'].'&success=website\\News::created');
	});

new \website\NewsPage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \website\News $e) {

		$e['website'] = \website\WebsiteLib::getById($e['website']);

		$e->validate('canWrite');

	})
	->quick(['title', 'publishedAt'])
	->update(fn($data) => throw new DynamicAction($data))
	->doUpdate(function($data) {
		throw new ReloadAction('website', 'News::updated');
	})
	->doUpdateProperties('doUpdateStatus', ['status'], fn() => throw new ReloadAction())
	// L'actualité se supprime aussi depuis son formulaire, qu'un rechargement rouvrirait sur l'élément supprimé.
	->doDelete(function($data) {
		throw new RedirectAction('/website/manage?id='.$data->e['structure']['id'].'&tab=news&success=website\\News::deleted');
	});
?>
