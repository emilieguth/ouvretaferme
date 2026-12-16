<?php
/**
 * La suppression du compte connecté : le code envoyé par e-mail la confirme, et l'annulation, pendant le délai, n'en
 * demande pas. Le sens se lit dans la route, jamais dans l'état du compte : un envoi d'un autre onglet ne bascule rien.
 * Aucun de ces gestes ne se joue sur un compte emprunté.
 */

/**
 * Les refus communs aux trois gestes : la démo, le compte emprunté, et une demande déjà en cours, ou absente pour
 * l'annulation.
 */
$assertWrite = function(\user\User $eUser, bool $deletedAt): void {

	if(OTF_DEMO) {
		throw new \FailAction('user\User::demo.write');
	}

	if(\user\ConnectionLib::isLoggedExternal()) {
		throw new \FailAction('user\User::closeExternal');
	}

	if(($eUser['deletedAt'] !== NULL) !== $deletedAt) {
		throw new \FailAction($deletedAt ? 'user\User::closeNotRequested' : 'user\User::closeRequested');
	}

};

(new Page(function($data) {

		user\ConnectionLib::checkLogged();

		$data->eUserOnline = \user\UserLib::getById($data->eUserOnline['id']);

		if(user\SignUpLib::canUpdate($data->eUserOnline)['drop'] === FALSE) {
			throw new NotExpectedAction();
		}

	}))
	/**
	 * Form to close its account
	 */
	->get('index', function($data) {

		$data->eUserOnline['cStructureOpen'] = \hr\PresenceLib::getStructuresOpenByUser($data->eUserOnline);
		$data->eMailCode = \user\DropLib::getCloseCode($data->eUserOnline);

		throw new ViewAction($data);

	})
	->post('doSendCode', function($data) use($assertWrite) {

		$assertWrite($data->eUserOnline, deletedAt: FALSE);

		$fw = new FailWatch();

		\user\DropLib::sendCloseCode($data->eUserOnline);

		$fw->validate();

		throw new ReloadLayerAction('user', 'MailCode::sent');

	})
	->post('doClose', function($data) use($assertWrite) {

		$assertWrite($data->eUserOnline, deletedAt: FALSE);

		$fw = new FailWatch();

		\user\DropLib::requestClose($data->eUserOnline, POST('code', '?string'));

		$fw->validate();

		throw new ReloadAction();

	})
	->post('doCancel', function($data) use($assertWrite) {

		$assertWrite($data->eUserOnline, deletedAt: TRUE);

		$fw = new FailWatch();

		\user\DropLib::cancelClose($data->eUserOnline);

		$fw->validate();

		throw new ReloadAction();

	});

?>
