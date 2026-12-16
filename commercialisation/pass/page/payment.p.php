<?php
/**
 * La relance d'une échéance passée et non réglée, envoyée au client depuis la fiche de l'abonné.
 */
new \pass\PaymentPage()
	->applyElement(function($data, \pass\Payment $e) {

		if(\pass\PassSetting::isActive($e['structure']) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($e['structure'], migrate: $e->canRead());

	})
	->write('doRemind', function($data) {

		\pass\PaymentLib::remind($data->e);

		throw new ReloadAction('pass', 'Payment::reminded');

	});
?>
