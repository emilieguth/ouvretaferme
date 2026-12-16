<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \structure\BetaAmapUi()->create($data->e);
});

new AdaptativeView('locked', function($data, PanelTemplate $t) {
	return new \structure\BetaAmapUi()->locked($data->eStructureManaged, $data->featureOffer);
});
?>
