<?php
new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \structure\ProducerSurveyUi()->update($data->e);
});
?>
