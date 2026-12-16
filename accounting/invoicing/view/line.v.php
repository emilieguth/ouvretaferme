<?php

new AdaptativeView('updateAccountNumber', function($data, PanelTemplate $t) {
	return new \invoicing\LineUi()->updateAccountNumber($data->cLine);
});
