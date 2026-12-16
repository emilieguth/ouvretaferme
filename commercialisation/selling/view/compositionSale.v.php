<?php
new AdaptativeView('panel', function($data, PanelTemplate $t) {
	return new \selling\SaleUi()->createComposition($data->eSale);
});
?>
