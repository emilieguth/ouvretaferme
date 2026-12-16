<?php
new AdaptativeView('enter', function($data, PanelTemplate $t) {

	return new Panel(
		id: 'panel-user-passage',
		title: s("Continuer sur {siteName}"),
		body: new \user\PassageUi()->enter($data->eUserPassage, $data->host, $data->url)
	);

});
?>
