<?php
new Page()
	/**
	 * Display login form
	 */
	->get('form', function($data) {

		$data->email = NULL;

		user\ConnectionLib::checkAnonymous();

		// Un autre hôte qui porte des comptes sert sa propre connexion, où les liens de ses pages mènent ici : la requête
		// suit telle quelle, et c'est sa connexion qui décide de ce qu'elle en lit
		$login = \user\UserUi::getAccountUrl('login');

		if($login !== LIME_REQUEST_PATH) {
			throw new RedirectAction($login.LIME_REQUEST_ARGS);
		}

		if(get_exists('invite')) {

			$eInvite = \structure\InviteLib::getByKey(GET('invite'));

			if($eInvite->isValid()) {
				$data->email = $eInvite['email'];
			}

		}

		$data->withSignUp = GET('withSignUp', 'bool', FALSE);

		// Le gabarit d'une vue est fixé par sa signature : la connexion demandée par ajax s'ouvre en
		// panneau par-dessus la page en cours, et toute autre ouverture (adresse tapée, redirection,
		// rechargement) a besoin de la page entière, qu'un panneau rendu seul ne sait pas dessiner.
		match(Route::getRequestedWith()) {
			'ajax' => throw new ViewAction($data, ':formPanel'),
			default => throw new ViewAction($data)
		};

	})
	/**
	 * Display forgotten password form
	 */
	->get('forgottenPassword', function($data) {

		user\ConnectionLib::checkAnonymous();

		$data->email = GET('email');

		throw new ViewAction($data);

	})
	/**
	 * Log in
	 */
	->post('in', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		if(user\UserSetting::$passwordOpen === FALSE) {
			throw new \FailAction('user\User::sandbox.closed');
		}

		$fw = new FailWatch;

		$remember = POST('remember', 'bool');

		$loggedIn = user\ConnectionLib::logIn(
			POST('login'),
			POST('password'),
			['remember' => $remember, 'redirect' => POST('redirect', '?string')]
		);

		$fw->validate();

		if($loggedIn === FALSE) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:code');
		}

		$redirect = \user\ConnectionLib::getRedirectLogin();

		if($redirect) {
			throw new RedirectAction($redirect.'success=user\\User::welcome');
		} else {
			throw new RedirectAction(Lime::getHostUrl().'?success=user\\User::welcome');
		}

	})
	->get('code', function($data) {

		user\ConnectionLib::checkAnonymous();

		$data->eChallenge = user\ChallengeLib::getPending();

		if($data->eChallenge->notEmpty()) {
			$data->eChallenge['phoneEnd'] = user\SmsLib::getEnd(user\ChallengeLib::getPhone($data->eChallenge['user']));
			throw new ViewAction($data);
		}

		$data->eChallenge = user\ChallengeLib::getFromSession();

		if($data->eChallenge->empty()) {
			throw new RedirectAction('/user/log:form');
		}

		$data->eChallenge['acceptResend'] = user\ChallengeLib::acceptResend($data->eChallenge);

		throw new ViewAction($data, ':codeExpired');

	})
	->post('doCode', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		user\ConnectionLib::checkAnonymous();

		$fw = new FailWatch;

		$eChallenge = user\ChallengeLib::getPending();

		if($eChallenge->empty()) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:code');
		}

		user\ChallengeLib::verifyCode($eChallenge, POST('code', '?string'));

		if($fw->has('Challenge::exceeded')) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:form?error=user\\Challenge::exceeded');
		}

		$fw->validate();

		user\ConnectionLib::logInUser($eChallenge['user'], $eChallenge['remember']);

		$fw->validate();

		$redirect = \user\ConnectionLib::getRedirectLogin();

		if($redirect) {
			throw new RedirectAction($redirect.'success=user\\User::welcome');
		} else {
			throw new RedirectAction(Lime::getHostUrl().'?success=user\\User::welcome');
		}

	})
	->post('doResend', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		user\ConnectionLib::checkAnonymous();

		$fw = new FailWatch;

		$eChallenge = user\ChallengeLib::getFromSession();

		if($eChallenge->empty()) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:form');
		}

		user\ChallengeLib::resend($eChallenge);

		$fw->validate();

		throw new RedirectAction(Lime::getHostUrl().'/user/log:code?success=user\\Challenge::sent');

	})
	->get('link', function($data) {

		user\ConnectionLib::checkAnonymous();

		$data->token = GET('token', '?string');
		$data->eChallenge = user\ChallengeLib::getByToken($data->token);

		if($data->eChallenge->empty()) {
			throw new ViewAction($data, ':linkExpired');
		}

		if($data->eChallenge['isSameBrowser'] === FALSE) {
			throw new ViewAction($data, ':linkElsewhere');
		}

		throw new ViewAction($data);

	})
	->post('doLink', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		user\ConnectionLib::checkAnonymous();

		$fw = new FailWatch;

		$eChallenge = user\ChallengeLib::getByToken(POST('token', '?string'));

		if($eChallenge->empty()) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:form?error=user\\Challenge::linkExpired');
		}

		if($eChallenge['isSameBrowser'] === FALSE) {
			user\Challenge::fail('linkElsewhere');
		}

		$fw->validate();

		if(user\ChallengeLib::succeed($eChallenge, user\Challenge::LINK) === FALSE) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:form?error=user\\Challenge::linkExpired');
		}

		user\ConnectionLib::logInUser($eChallenge['user'], $eChallenge['remember']);

		$fw->validate();

		$redirect = \user\ConnectionLib::getRedirectLogin();

		if($redirect) {
			throw new RedirectAction($redirect.'success=user\\User::welcome');
		} else {
			throw new RedirectAction(Lime::getHostUrl().'?success=user\\User::welcome');
		}

	})
	->get('loginLink', function($data) {

		$data->token = GET('token');
		$data->eLoginLink = user\LoginLinkLib::getByToken($data->token);

		// Le lien s'ouvre souvent dans le navigateur par défaut du téléphone, où le compte est
		// resté connecté alors que la session s'est perdue dans un autre : il mène à l'accueil
		if(
			user\ConnectionLib::isLogged() and
			$data->eLoginLink->notEmpty() and
			$data->eLoginLink['user']->is(user\ConnectionLib::getOnline())
		) {
			throw new RedirectAction(Lime::getHostUrl());
		}

		if(
			user\ConnectionLib::isLogged() or
			$data->eLoginLink->empty()
		) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	->post('doLoginLink', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		$token = POST('token');
		$eLoginLink = user\LoginLinkLib::getByToken($token);

		if(
			user\ConnectionLib::isLogged() or
			$eLoginLink->empty() or
			user\LoginLinkLib::succeed($eLoginLink) === FALSE
		) {
			throw new RedirectAction(user\LoginLinkUi::getLink($token));
		}

		throw new RedirectAction(Lime::getHostUrl().'?success=user\\User::welcome');

	})
	/**
	 * Log out
	 */
	->post('out', function($data) {

		// La requête suivante reconnecterait d'office, hors du compte des sessions : une boucle écrirait sans plafond
		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		user\ConnectionLib::checkLogged();

		$eUser = user\ConnectionLib::getOnline();

		user\ConnectionLib::logOut($eUser);

		// Une installation fermée aux visiteurs n'a aucune page où revenir après la déconnexion : le renvoi mène à
		// l'installation qui émet ses liens d'entrée, la production pour hier comme pour le bac à sable (décidé le
		// 2026-11-27). L'adresse vient du réglage seul, jamais de la requête.
		if(\main\MainSetting::$anonymousOpen === FALSE) {
			throw new RedirectAction(\main\MainSetting::$productionOrigin);
		}

		// Le retour peut porter sa propre requête, celle d'une demande d'accès d'application par exemple
		$redirect = Lime::getRedirect(POST('redirect', '?string'));

		throw new RedirectAction($redirect.(str_contains($redirect, '?') ? '&' : '?').'success=user\\User::bye');

	})
	/**
	 * Log in external
	 */
	->post('doLoginExternal', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		\user\ConnectionLib::validateSuper();

		$eUser = \user\UserLib::getById(
				POST('user', '?int')
			)
			->validate('acceptAdminAccess');

		$fw = new FailWatch();

		if(user\ConnectionLib::logInExternal($eUser, $data->eUserOnline) === TRUE) {
			throw new RedirectAction(Lime::getRedirect(POST('redirect', '?string')));
		}

		$fw->validate();

		throw new VoidAction();

	})
	/**
	 * Log from an external login
	 */
	->post('doLogoutExternal', function($data) {

		if(user\ConnectionLib::logOutExternal() === FALSE) {
			throw new VoidAction();
		}

		// Le compte de l'administrateur ne se rouvre pas sans mot de passe quand il est banni, fermé ou
		// devant un défi
		if(user\ConnectionLib::isLogged() === FALSE) {
			throw new RedirectAction(Lime::getHostUrl().'/user/log:form?error=user\\User::loginExternal.back');
		}

		throw new RedirectAction('/');

	});
?>
