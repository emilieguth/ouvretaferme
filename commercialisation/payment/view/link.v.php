<?php

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \payment\LinkUi()->create($data->eElement, $data->cLink, $data->partners, $data->sumupReconnect, $data->sumupLinkPayable);

});

