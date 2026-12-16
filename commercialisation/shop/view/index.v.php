<?php
new AdaptativeView('/ferme/{id}/boutique/{shop}', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'shop';

	$t->title = $data->eShop['name'];
	$t->canonical = \structure\StructureUi::urlSellingShop($data->e);

	$t->mainTitle = \shop\HeaderUi::getShop($data->e, $data->eShop, $data->ccShop);

	if($data->eShop['status'] === \shop\Shop::DELETED) {
		echo \main\DesignUi::getCallout('info', s("Cette boutique a été supprimée et n'est plus disponible."), 'mb-1');
	} else {

		if($data->eShop['shared']) {
			echo new \shop\ShopManageUi()->getSharedTabs($data->e, $data->eShop);
		}

		echo new \shop\ShopUi()->getDetails($data->e, $data->eShop);
		echo new \shop\ShopUi()->getAppearance($data->eShop);

		if($data->eShop['shared']) {
			echo new \shop\ShopManageUi()->getSharedContent($data->e, $data->eShop);
		} else {
			echo new \shop\ShopManageUi()->getInlineContent($data->e, $data->eShop);
		}

	}

});

new AdaptativeView('/ferme/{id}/boutique/{shop}/qrcode', function($data, PanelTemplate $t) {

	$url = \shop\ShopUi::adminUrl($data->e, $data->eShop).'/qrcode/telecharger';

	return new \util\QrCodeUi()->getPanel(s("QR code de la boutique"), \shop\ShopUi::url($data->eShop), $url.'?format=png', $url.'?format=svg');

});

new JsonView('unfold', function($data, AjaxTemplate $t) {

	$ui = new \shop\DateUi();

	if(
		$data->eDateFolded->notEmpty() and
		$data->eDateFolded->is($data->eShop['eDateUnfolded']) === FALSE
	) {
		$t->qs('#'.$ui->getSlotId($data->eShop, $data->eDateFolded))->outerHtml($ui->getSlot($data->e, $data->eShop, $data->eDateFolded));
	}

	if($data->eShop['eDateUnfolded']->notEmpty()) {
		$t->qs('#'.$ui->getSlotId($data->eShop, $data->eShop['eDateUnfolded']))->outerHtml($ui->getSlot($data->e, $data->eShop, $data->eShop['eDateUnfolded']));
	}

});

new AdaptativeView('create', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'shop';

	$t->title = s("Nouvelle boutique");

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: $data->hasShop ? \structure\StructureUi::urlSellingShop($data->eStructure) : ''
	);

	echo new \shop\StartUi()->get($data->e);

});

new JsonView('doStartJoin', function($data, AjaxTemplate $t) {

	$ui = new \shop\StartUi();

	$t->js()->eval('ShopStart.branch('.json_encode($ui->getJoinProgress()).', '.json_encode($ui->getStepJoin($data->eInvite, $data->eStructure)).')');

});

new AdaptativeView('website', function($data, StructureTemplate $t) {

	$t->title = s("Intégrer la boutique sur un site internet");
	$t->nav = 'selling';
	$t->subNav = 'shop';

	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title,
		back: \shop\ShopUi::adminUrl($data->eStructure, $data->e)
	);

	echo  new \shop\ShopUi()->displayWebsiteLimited($data->e, $data->eDate, $data->eStructure, $data->eWebsite);
	echo  new \shop\ShopUi()->displayWebsiteFull($data->e, $data->eDate, $data->eStructure, $data->eWebsite);

});

new AdaptativeView('updateEmbed', function($data, PanelTemplate $t) {

	return new \shop\ShopUi()->updateEmbed($data->e);

});

new AdaptativeView('share', function($data, PanelTemplate $t) {
	return new \shop\ShopUi()->displayShare($data->e, $data->summary);
});

new AdaptativeView('unshare', function($data, PanelTemplate $t) {
	return new \shop\ShopUi()->displayUnshare($data->e, $data->summary);
});

new AdaptativeView('/ferme/{id}/boutiques', function($data, StructureTemplate $t) {

	$t->nav = 'selling';
	$t->subNav = 'shop';

	$t->title = s("Boutiques de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlSellingShop($data->eStructure);

	$uiShopManage = new \shop\ShopManageUi();

	if(
		$data->ccShop['selling']->empty() and
		$data->ccShop['admin']->empty()
	) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Boutiques en ligne"));

		echo $uiShopManage->getIntroCreate($data->eShopStart);

	} else {

		$t->mainTitle = \main\DesignUi::getPageHeader(
			s("Boutiques en ligne"),
			create: new \shop\Shop(['structure' => $data->eStructure, 'shared' => NULL])->assertCreate() ? \main\DesignUi::getCreateButton('/shop/:create?structure='.$data->eStructure['id'], s("Nouvelle boutique")) : ''
		);

		if($data->ccShop['selling']->notEmpty()) {

			if($data->ccShop['admin']->notEmpty()) {
				echo '<h2>'.s("Producteur").'</h2>';
			}

			echo $uiShopManage->getList($data->eStructure, $data->ccShop['selling']);

		}

		if($data->ccShop['admin']->notEmpty()) {
			echo '<h2>'.s("Administrateur").'</h2>';
			echo $uiShopManage->getList($data->eStructure, $data->ccShop['admin']);
		}


	}

});

new JsonView('queryByCatalog', function($data, AjaxTemplate $t) {

	$t->push('results', $data->cShop->makeArray(fn(\shop\Shop $eShop) => \shop\ShopUi::getAutocomplete($eShop)));

});
?>
