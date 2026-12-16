<?php
new AdaptativeView('/cagnotte/{id}', function($data, BaseTemplate $t) {

	$t->title = s("Ma cagnotte");

	$h = '<h1>';
		$h .= '<a href="/" class="h-back">'.\Asset::icon('arrow-left').'</a>';
		$h .= encode($data->e['structure']['name']);
	$h .= '</h1>';

	$t->header = $h;

	echo '<h2>'.$t->title.'</h2>';

	echo new \payment\WalletUi()->getPublicHistory($data->cWallet, $data->page);

});

new AdaptativeView('enable', function($data, PanelTemplate $t) {
	return new \payment\WalletUi()->enable($data->eCustomer, $data->allowBalance, $data->origin);
});

new AdaptativeView('refill', function($data, PanelTemplate $t) {
	return new \payment\WalletUi()->refill($data->e);
});

new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \payment\WalletUi()->create($data->e);
});

new JsonView('createReader', function($data, AjaxTemplate $t) {

	$t->qs('#wallet-create-body')->outerHtml(new \payment\WalletUi()->getCreateBody($data->e));

});
?>
