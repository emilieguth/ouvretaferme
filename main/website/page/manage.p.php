<?php
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id')->validate('canCommunication');

	})
	->get('index', function($data) {

		$data->eWebsite = \website\WebsiteLib::getByStructure($data->eStructure);

		if($data->eWebsite->notEmpty()) {
			$data->cWebpage = \website\WebpageLib::getByWebsite($data->eWebsite);
			$data->cMenu = \website\MenuLib::getByWebsite($data->eWebsite, onlyActive: FALSE);
			[$data->cNews] = \website\NewsLib::getByWebsite($data->eWebsite, onlyPublished: FALSE);
			$data->eWebsite['cWebsiteDesign'] = \reference\WebsiteDesignLib::getAll();
			$data->eWebsite['hasDesignOffer'] = \structure\StructureLib::holdsFeatureOffer($data->eStructure, \structure\Structure::FEATURE_DESIGN);
			$data->eWebsite['card'] = \main\CustomizeLib::getCard(
				$data->eWebsite['createdAt'],
				\structure\StructureLib::getFeatureEnd($data->eStructure, \structure\Structure::FEATURE_DESIGN),
				\website\WebsiteLib::isCustomized($data->eWebsite)
			);

			if($data->eWebsite['cWebsiteDesign']->offsetExists($data->eWebsite['customDesign']['id'])) {
				$data->eWebsite['customDesign'] = $data->eWebsite['cWebsiteDesign'][$data->eWebsite['customDesign']['id']];
			}
		} else {
			$data->websiteName = \website\WebsiteLib::getNameProposed($data->eStructure);
		}

		throw new DynamicAction($data);

	});

new \website\WebsitePage(fn($data) => \structure\StructureLib::load($data))
	->post('doCreate', function($data) {

		$eWebsite = new \website\Website([
			'structure' => $data->eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain([
				'structure' => $data->eStructure
			])
		]);

		$eWebsite->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), $_POST, new \PropertyList('create'));

		$fw->validate();

		\website\WebsiteLib::create($eWebsite);

		$fw->validate();

		throw new ReloadAction('website', 'Website::created');

	});

new \website\WebsitePage(fn($data) => \structure\StructureLib::load($data))
	->update()
	->read('contact', fn($data) => throw new ViewAction($data), validate: ['canWrite'])
	->read('newsletter', function($data) {

		if(\structure\StructureSetting::hasMailPackage() === FALSE) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('qrCode', fn($data) => throw new ViewAction($data), validate: ['canWrite'])
	->read('downloadQrCode', function($data) {

		$url = \website\WebsiteUi::url($data->e['eWebsiteDomain']);
		$format = GET('format', ['png', 'svg'], 'png');

		match($format) {
			'png' => throw new DataAction(\util\QrCodeLib::getPng($url), 'image/png', 'qrcode-'.$data->e['eWebsiteDomain']['internalDomain'].'.png'),
			'svg' => throw new DataAction(\util\QrCodeLib::getSvg($url), 'image/svg+xml', 'qrcode-'.$data->e['eWebsiteDomain']['internalDomain'].'.svg')
		};

	}, validate: ['canWrite'])
	->write('doUpdate', function($data, \website\Website $e) {

		$fw = new FailWatch();

		$e['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesUpdate(), $_POST, new \PropertyList('update'));
		$e->build(\website\WebsiteLib::getPropertiesUpdate(), $_POST, new \PropertyList('update'));

		$fw->validate();

		\website\WebsiteLib::update($e, array_merge(\reference\WebsiteDomainLib::getPropertiesUpdate(), \website\WebsiteLib::getPropertiesUpdate()));

		$fw->validate();

		throw new BackAction('website', 'Website::updated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdateStatus', function($data, \website\Website $e) {

		$fw = new FailWatch();

		$e['eWebsiteDomain']->build(['status'], $_POST, new \PropertyList('update'));

		$fw->validate();

		\website\WebsiteLib::update($e, ['status']);

		throw new ReloadAction();

	}, validate: ['canUpdate', 'acceptUpdate'])
	->write('doUpdateDomainTry', function($data, \website\Website $e) {

		$fw = new FailWatch();

		$e['eWebsiteDomain']->build(['domainTry'], $_POST, new \PropertyList('update'));

		$fw->validate();

		\website\WebsiteLib::update($e, ['domainTry']);

		throw new ReloadAction('website', 'Website::domainRetry');

	}, validate: ['canUpdate', 'acceptUpdate'])
	->doDelete(fn($data) => throw new ReloadAction('website', 'Website::deleted'));
?>
