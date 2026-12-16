<?php
new Page()
	->get('index', function($data) {

		\user\ConnectionLib::checkLogged();

		if(\user\UserSetting::$accountOpen === FALSE) {
			throw new NotExistsAction();
		}

		$data->canUpdate = user\SignUpLib::canUpdate($data->eUserOnline);
		// Sous une prise d'identité, les sessions du titulaire se lisent depuis l'administration (`UserSessionLib::checkHolder()`)
		$data->canSessions = (\user\ConnectionLib::isLoggedExternal() === FALSE);
		$data->hasCustomer = \main\CustomerSpaceLib::hasCustomer($data->eUserOnline);
		$data->canCreateAmap = $data->eUserOnline->acceptCreateAmap();
		$data->clientRequestCounts = \api\ApiSetting::IS_API_ACTIVE ? \api\ClientRequestLib::countByUser($data->eUserOnline) : [];
		$data->clientRequestUnread = ($data->clientRequestCounts !== []) ? \api\ClientRequestLib::countUnreadByUser($data->eUserOnline) : 0;

		// Sans la 3D, l'éditeur de l'avatar est fermé (`base/user/page/avatar.p.php`) : Mon compte est le seul lieu où reprendre sa photo
		$eUserAvatar = $data->eUserOnline['eUserAvatar'];

		$data->canReleasePhoto = ($data->hasAvatar === FALSE and $eUserAvatar->isReplacingPhoto());
		$data->hasReleasablePhoto = ($data->canReleasePhoto and $eUserAvatar['photo'] !== NULL);

		// L'entrée vers l'éditeur suit la même garde que lui (`base/user/page/avatar.p.php`), et dit s'il crée ou modifie
		if($data->hasAvatar) {
			$data->avatarEntry = match($eUserAvatar->notEmpty()) {
				TRUE => 'update',
				FALSE => 'create'
			};
		} else {
			$data->avatarEntry = NULL;
		}

		throw new ViewAction($data);

	});
?>
