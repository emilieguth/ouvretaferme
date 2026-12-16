<?php
/**
 * La demande et le téléchargement de l'archive d'une structure, réservés à qui gère la structure. Le téléchargement
 * lit la ligne par son identifiant et juge le droit sur la structure de cette ligne, jamais sur une structure que la
 * requête nommerait. Le fichier ne part qu'après un code envoyé à l'adresse du compte connecté (`\user\MailCodeLib`).
 */

/**
 * La demande prête que l'identifiant désigne, la structure de sa ligne ouverte et le droit jugé sur elle.
 */
$getRequest = function(?int $id): \portability\Request {

	\structure\StructureLib::connectByIds(\portability\Request::model(), [$id]);

	$eStructure = \structure\Structure::getConnected()->validate('canPersonalData');

	$eRequest = \portability\RequestLib::getReady($eStructure, (int)$id);

	if($eRequest->empty()) {
		throw new NotExistsAction();
	}

	// Le nom de la structure, que l'e-mail du code cite
	$eRequest['structure'] = $eStructure;

	return $eRequest;

};

new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->post('doCreate', function($data) {

		$eStructure = \structure\StructureLib::getById(POST('structure', '?int'))->validate('canPersonalData');

		if(\portability\PortabilitySetting::isOpen($eStructure) === FALSE) {
			throw new NotExistsAction();
		}

		\structure\StructureLib::connectDatabase($eStructure);

		\portability\RequestLib::request($eStructure, \user\ConnectionLib::getOnline());

		throw new ReloadAction('portability', 'Request::requested');

	})
	->get('unlock', function($data) use($getRequest) {

		$data->eRequest = $getRequest(GET('id', '?int'));
		$data->eMailCode = \portability\RequestLib::getPendingCode($data->eRequest, \user\ConnectionLib::getOnline());

		throw new ViewAction($data);

	})
	->post('doSendCode', function($data) use($getRequest) {

		$eRequest = $getRequest(POST('id', '?int'));

		$fw = new FailWatch();

		$eMailCode = \portability\RequestLib::sendCode($eRequest, \user\ConnectionLib::getOnline());

		$fw->validate();

		// La demande effacée pendant l'envoi : aucun code n'est parti
		if($eMailCode->empty()) {
			throw new NotExistsAction();
		}

		throw new ReloadLayerAction('user', 'MailCode::sent');

	})
	->post('doDownload', function($data) use($getRequest) {

		$eRequest = $getRequest(POST('id', '?int'));

		$fw = new FailWatch();

		$eMailCode = \portability\RequestLib::getPendingCode($eRequest, \user\ConnectionLib::getOnline());

		if($eMailCode->empty()) {
			\user\MailCode::fail('expired');
		} else {
			\user\MailCodeLib::verify($eMailCode, POST('code', '?string'));
		}

		$fw->validate();

		// Une nouvelle demande partie pendant la vérification efface le fichier : l'archive se relit prête
		if(\portability\RequestLib::getReady($eRequest['structure'], $eRequest['id'])->empty()) {
			throw new NotExistsAction();
		}

		$file = \portability\RequestLib::getFile($eRequest);

		// HttpRoute ouvre un tampon de sortie sans borne : readfile() y accumulerait toute l'archive.
		while(ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/gzip');
		header('Content-Length: '.filesize($file));
		header('Content-Disposition: '.Action::getContentDisposition(new \portability\RequestUi()->getArchiveName($eRequest['structure'], $eRequest)));
		header('Cache-Control: no-store');

		readfile($file);

		throw new VoidAction();

	});
?>
