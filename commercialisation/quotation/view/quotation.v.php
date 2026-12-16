<?php
new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \quotation\CommunityUi()->updateQuotation($data->eQuotation);

});
?>
