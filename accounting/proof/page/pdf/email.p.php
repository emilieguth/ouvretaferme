<?php
/**
 * Le texte d'un e-mail sans pièce jointe, rendu pour Puppeteer (`EmailLib::buildPdf()`, E-4).
 *
 * Le HTML vient d'un inconnu : la politique de contenu interdit tout ce qui sortirait de la page, scripts,
 * images distantes et polices d'ailleurs. Sans elle, le serveur irait chercher les pixels de suivi de
 * l'expéditeur.
 */
new Page()
	->remote('index', 'accounting', function($data) {

		$data->content = \proof\EmailLib::getPdfContent(GET('key'));

		if($data->content === NULL) {
			throw new NotExistsAction('Email content');
		}

		header('Content-Security-Policy: default-src \'none\'; style-src \'self\' \'unsafe-inline\'; font-src \'self\'; img-src data:');

		throw new ViewAction($data);

	});
?>
