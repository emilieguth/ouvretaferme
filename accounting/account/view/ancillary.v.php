<?php
new AdaptativeView('move', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = new \account\AncillaryUi()->getMoveTitle($data->e, $data->movable);
	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title.\account\AncillaryUi::getBetaStamp(),
		back: \structure\StructureUi::urlConnected('/account/').'&financialYear='.$data->e['financialYear']['id']
	);

	echo new \account\AncillaryUi()->move($data->e, $data->movable);

});

new AdaptativeView('cancel', function($data, StructureTemplate $t) {

	$t->nav = 'feature';
	$t->subNav = 'settings-accounting';

	$t->title = new \account\AncillaryUi()->getCancelTitle($data->e);
	$t->mainTitle = \main\DesignUi::getPageHeader(
		$t->title.\account\AncillaryUi::getBetaStamp(),
		back: \structure\StructureUi::urlConnected('/account/').'&financialYear='.$data->e['account']['financialYear']['id']
	);

	echo new \account\AncillaryUi()->cancel($data->e, $data->cancellable);

});
?>
