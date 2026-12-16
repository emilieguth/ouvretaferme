<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentQuestionUi()->create($data->e);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \learning\EnrollmentQuestionUi()->update($data->e, $data->origin);

});
?>
