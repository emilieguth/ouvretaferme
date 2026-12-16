<?php
/**
 * Le passage du compte connecté d'un hôte déclaré par `\Lime::setSessionHosts()` vers www
 * (`\user\PassageLib`). Trois routes en GET, parce que chacune est la cible d'une redirection ou d'un
 * lien d'une origine à l'autre : un POST de www vers l'hôte n'emporterait pas le cookie `SameSite=Lax`
 * de la session qui doit confirmer.
 *
 * Toutes redirigent en 302 : une 301 se garde dans le navigateur, qui rejouerait une redirection
 * vers un jeton déjà consommé.
 */
new Page()
	// L'émission, sous l'hôte : la session ou un cache, rien que l'utilisateur qui l'ouvre ne possède déjà
	->get('index', function($data) {

		if(\Lime::isSessionHost(\Lime::getServerName()) === FALSE) {
			throw new NotExistsAction();
		}

		$target = \user\PassageLib::getTarget(GET('target'));
		$token = \user\PassageLib::create($data->eUserOnline, $target);

		// Sans jeton, une connexion toute récente mène à l'accueil de www (`\main\OutsideLib`)
		if($token === '') {
			throw new TemporaryRedirectAction(\Lime::getUrl().(\main\OutsideLib::isOpen() ? '/' : $target));
		}

		throw new TemporaryRedirectAction(\user\PassageUi::urlEnter($token));

	})
	// L'arrivée sur www, par un lien signé par son jeton
	->get('enter', function($data) {

		if(\Lime::getServerName() !== \Lime::getHost()) {
			throw new NotExistsAction();
		}

		$token = GET('token');
		$entry = \user\PassageLib::enter($data->eUserOnline, $token);

		if($entry['result'] === \user\PassageLib::SCREEN) {

			$data->eUserPassage = $entry['eUser'];
			$data->host = $entry['from'];
			$data->url = \user\PassageUi::urlConfirm($entry['from'], $token, $entry['nonce']);

			throw new ViewAction($data);

		}

		throw new TemporaryRedirectAction(match($entry['result']) {
			\user\PassageLib::REFUSED => '/',
			\user\PassageLib::CONFIRM => \user\PassageUi::urlConfirm($entry['from'], $token, $entry['nonce']),
			\user\PassageLib::LOGGED_IN => $entry['target']
		});

	})
	// La confirmation sur l'hôte émetteur, par un lien signé par son jeton
	->get('confirm', function($data) {

		if(\Lime::isSessionHost(\Lime::getServerName()) === FALSE) {
			throw new NotExistsAction();
		}

		$entry = \user\PassageLib::confirm($data->eUserOnline, GET('token'), GET('nonce'));

		throw new TemporaryRedirectAction(match($entry['result']) {
			\user\PassageLib::REFUSED => \Lime::getUrl().(\main\OutsideLib::isOpen() ? '/' : $entry['target']),
			\user\PassageLib::CONFIRMED => \user\PassageUi::urlEnter($entry['token'])
		});

	});
?>
