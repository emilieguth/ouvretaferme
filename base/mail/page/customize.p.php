<?php
$example = function($data) {

	if($data->e->isSelling()) {

		$data->eSaleExample = \selling\SaleLib::getExample(
			$data->eStructure,
			$data->e['shop']->notEmpty() ? \selling\Customer::PRIVATE : \selling\Customer::PRO,
			$data->e['shop']
		);

	} else {

		$data->example = INPUT('example', 'int');
		$data->eElementExample = \mail\CustomizeTypeLib::getExample($data->e, $data->example);
		$data->customizeUi = \mail\CustomizeTypeLib::get($data->e['type'])['ui'];
		$data->customizeMail = \mail\CustomizeTypeLib::get($data->e['type'])['mail'];
		$data->customizeLabel = \mail\CustomizeTypeLib::get($data->e['type'])['label'];

	}

};

new \mail\CustomizePage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));

		$type = INPUT('type');

		if(\mail\Customize::isType($type) === FALSE) {
			throw new NotExpectedAction('Invalid type');
		}

		$eCustomize = new \mail\Customize([
			'id' => NULL,
			'structure' => $data->eStructure,
			'type' => $type,
			'shop' => input_exists('shop') ? \shop\ShopLib::getById(INPUT('shop'))->validate('canWrite', 'acceptWrite')->validateProperty('structure', $data->eStructure) : new \shop\Shop()
		]);

		if(
			$eCustomize->isSelling() === FALSE and
			$eCustomize['shop']->notEmpty() !== \mail\CustomizeTypeLib::isByShop($type)
		) {
			throw new NotExpectedAction('Shop is only for selling types and declared types by shop');
		}

		return $eCustomize;

	})
	->create(function($data) use($example) {

		$data->eCustomizeExisting = \mail\CustomizeLib::getExisting($data->e);

		if($data->eCustomizeExisting->exists() === FALSE) {
			$data->eCustomizeExisting = $data->e;
		} else {
			$data->eCustomizeExisting['structure'] = $data->eStructure;
		}

		$example($data);

		throw new ViewAction($data);

	})
	->create(function($data) use($example) {

		$fw = new FailWatch();

		$data->e->build(\mail\CustomizeLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		$example($data);

		throw new ViewAction($data);

	}, method: 'post', page: 'doPreview')
	->doCreate(fn($data) => throw new ReloadAction('mail', 'Customize::created'))
	->doDelete(fn($data) => throw new ReloadAction('mail', 'Customize::deleted'));
?>
