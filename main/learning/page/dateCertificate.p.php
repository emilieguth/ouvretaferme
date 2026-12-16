<?php
/**
 * Les certificats VIVEA d'une date (lot G194), servis par la date et jamais par l'adresse du stockage :
 * ils portent le nom des personnes, et c'est le droit d'écrire la formation qui ouvre le téléchargement,
 * comme pour la feuille signée.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->get('/formation/date/certificat/{id}', function($data) {

		$eDateCertificate = \learning\DateCertificateLib::getById(GET('id'))->validate('canRead');

		$content = \learning\DateCertificateLib::getContent($eDateCertificate['hash']);

		if($content === NULL) {
			throw new NotExistsAction('DateCertificate file');
		}

		throw new DataAction($content, 'application/pdf', \learning\DateCertificateUi::getPageFilename($eDateCertificate));

	})
	->get('/formation/date/certificats/{id}', function($data) {

		$eDate = \learning\DateLib::getById(GET('id'))->validate('canWrite');

		$content = ($eDate['certificateHash'] === NULL) ? NULL : \learning\DateCertificateLib::getContent($eDate['certificateHash']);

		if($content === NULL) {
			throw new NotExistsAction('Date certificate file');
		}

		throw new DataAction($content, 'application/pdf', $eDate['certificateName'].'.pdf');

	});
?>
