<?php
/**
 * L'éditeur s'ouvre en panneau par-dessus la page en cours, qu'une action qui le referme recharge. Chargé seul (adresse
 * tapée, rechargement de l'onglet, bouton d'un e-mail), le panneau n'a aucune page sous lui : le rechargement serait le
 * sien, et le rouvrirait. Ses envois portent alors l'origine `account` (`data-ajax-origin`), et la fermeture mène à Mon
 * compte, que l'éditeur modifie.
 */
$throwClosed = function(string $success): never {

	if(Route::getRequestedOrigin() === 'account') {
		throw new RedirectAction('/main/account?success=user\\'.$success);
	}

	throw new ReloadAction('user', $success);

};

new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		// L'avatar se fait pour la scène 3D : seul un membre d'une structure qui a la production y accède (`UserAvatarLib::isOpenByStructures()`, lu par `Page.l.php`)
		if($data->hasAvatar === FALSE) {
			throw new NotExpectedAction('Avatar disabled');
		}

		if(\user\UserSetting::$accountOpen === FALSE) {
			throw new NotExistsAction();
		}

		// Une copie de celui du menu (`Page.l.php`) : la page lui pose une composition par défaut que le menu ne doit pas voir
		$data->eUserAvatar = clone $data->eUserOnline['eUserAvatar'];

	})
	->get('index', function($data) {

		$data->catalog = \user\UserAvatarLib::getCatalog();
		$data->families = \user\UserAvatarLib::getFamilies();

		// Un premier avatar part des défauts du catalogue, et remplace la photo de profil comme le veut le schéma. Celui
		// qu'un import a créé sans composition en part aussi, en gardant le choix de la photo fait avec le modèle.
		// `composed` dit ce qui revient quand on supprime le modèle, que la composition par défaut ne dit plus
		if($data->eUserAvatar->empty()) {
			$data->eUserAvatar['composed'] = FALSE;
			$data->eUserAvatar['composition'] = \user\UserAvatarLib::getDefault();
			$data->eUserAvatar['replacesPhoto'] = TRUE;
		} else if($data->eUserAvatar->hasComposition() === FALSE) {
			$data->eUserAvatar['composed'] = FALSE;
			$data->eUserAvatar['composition'] = \user\UserAvatarLib::getDefault();
		} else {
			$data->eUserAvatar['composed'] = TRUE;
			$data->eUserAvatar['composition'] = \user\UserAvatarLib::completeComposition($data->eUserAvatar['composition']);
		}

		$data->eUserAvatar['headless'] = FALSE;
		$data->eUserAvatar['origin'] = match(Route::getRequestedWith()) {
			'ajax' => NULL,
			default => 'account'
		};

		// Le modèle téléversé se montre même drapeau fermé, tant qu'il est en place : seul l'envoi d'un nouveau se ferme
		$data->eUserAvatar['eUserAvatarUpload'] = $data->eUserAvatar->exists() ? \user\UserAvatarUploadLib::getByAvatar($data->eUserAvatar) : new \user\UserAvatarUpload();
		$data->eUserAvatar['uploadOpen'] = \user\UserAvatarUploadLib::isOpenByStructures($data->ccStructureUser);
		$data->eUserAvatar['uploadRules'] = \scene\UploadLib::getRules('avatar');

		$data->sharedPalettes = \user\UserAvatarLib::getSharedPalettes($data->eUserAvatar['composition']);

		throw new ViewAction($data);

	})
	/**
	 * La composition, et l'image que l'éditeur en a rendue, dans le même envoi : l'une ne s'enregistre pas sans l'autre.
	 */
	->post('doSave', function($data) use($throwClosed) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		$fw = new FailWatch();

		$eUserAvatar = $data->eUserAvatar;
		$eUserAvatar['user'] = $data->eUserOnline;

		$properties = $eUserAvatar->exists() ? \user\UserAvatarLib::getPropertiesUpdate() : \user\UserAvatarLib::getPropertiesCreate();

		$eUserAvatar->build($properties, $_POST);

		$file = $_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE];

		if(
			$file['error'] !== UPLOAD_ERR_OK or
			is_uploaded_file($file['tmp_name']) === FALSE
		) {
			\user\UserAvatar::fail('image');
		}

		$fw->validate();

		\user\UserAvatarLib::save($eUserAvatar, $file['tmp_name']);

		$throwClosed('UserAvatar::saved');

	})
	->post('doDelete', function($data) use($throwClosed) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		if($data->eUserAvatar->empty()) {
			throw new NotExpectedAction('No avatar');
		}

		$data->eUserAvatar['user'] = $data->eUserOnline;

		\user\UserAvatarLib::delete($data->eUserAvatar);

		$throwClosed('UserAvatar::deleted');

	});

/**
 * Hors de la garde de l'éditeur : Mon compte offre ce geste à qui a perdu la 3D, et l'éditeur lui est fermé. Il ne refuse
 * pas un compte qui a la 3D, l'effet étant celui du « Non » de l'éditeur. L'avatar est celui de la session, rien n'est lu
 * dans la requête.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->post('doReleasePhoto', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		if(\user\UserSetting::$accountOpen === FALSE) {
			throw new \FailAction('user\User::account.closed');
		}

		// La photo à rendre se lit avant l'écriture, qui la remet sur `User.vignette` : elle choisit le message
		$hasPhoto = ($data->eUserOnline['eUserAvatar']->isReplacingPhoto() and $data->eUserOnline['eUserAvatar']['photo'] !== NULL);

		if(\user\UserAvatarLib::releasePhoto($data->eUserOnline) === FALSE) {
			throw new ReloadAction();
		}

		throw new ReloadAction('user', match($hasPhoto) {
			TRUE => 'UserAvatar::photoReleased',
			FALSE => 'UserAvatar::photoReleasedEmpty'
		});

	});

/**
 * L'éditeur d'un avatar enregistré, ouvert par un navigateur sans écran que lance la reprise des images d'avatar
 * (`UserAvatarLib::capture()`) : le serveur ne rend pas la 3D, et l'éditeur y rend l'image de la composition comme à
 * l'enregistrement. Personne n'est connecté, l'adresse signée ouvre ce seul avatar, et la page n'écrit rien.
 */
new \user\UserAvatarPage()
	->remote('render', 'selling', function($data) {

		if(
			$data->e['source'] !== \user\UserAvatar::EDITOR or
			$data->e->hasComposition() === FALSE
		) {
			throw new NotExpectedAction('Not an editor composition');
		}

		$data->catalog = \user\UserAvatarLib::getCatalog();
		$data->families = \user\UserAvatarLib::getFamilies();

		$data->e['composition'] = \user\UserAvatarLib::completeComposition($data->e['composition']);
		$data->e['headless'] = TRUE;
		$data->e['origin'] = NULL;

		// L'image de profil est celle de la composition, que montre un avatar téléversé ou non
		$data->e['eUserAvatarUpload'] = new \user\UserAvatarUpload();
		$data->e['uploadOpen'] = FALSE;

		$data->sharedPalettes = \user\UserAvatarLib::getSharedPalettes($data->e['composition']);

		throw new ViewAction($data);

	});
?>
