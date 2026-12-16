<?php
// Set URLs
Lime::setUrls([
	ENV_DEV => NULL,
	ENV_PROD => NULL
]);

// Set apps
Lime::setApps(['lime']);

// Set asset version
if(LIME_ENV === ENV_PROD) {
	\Asset::setVersion('1');
}

// Set current lang
// L::setLang();

?>
