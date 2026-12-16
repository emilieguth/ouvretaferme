<?php
new AdaptativeView('index', function($data, BaseTemplate $t) {

	\Asset::css('user', 'user.css');

	$t->title = s("Mon compte");

	$h = '<div class="user-account-header">';
		// L'image d'un avatar qui remplace la photo se refait dans l'éditeur, jamais par l'envoi d'une photo
		if($data->eUserOnline['eUserAvatar']->isReplacingPhoto()) {
			$h .= \user\UserUi::getVignette($data->eUserOnline, '5rem');
		} else {
			$h .= new \media\UserVignetteUi()->getCamera($data->eUserOnline, size: '5rem');
		}

		$title = '<h1>'.$t->title.'</h1>';

		if($data->canReleasePhoto) {

			$release = '<a data-ajax="/user/avatar:doReleasePhoto" class="btn btn-outline-primary">'.match($data->hasReleasablePhoto) {
				TRUE => s("Reprendre ma photo"),
				FALSE => s("Revenir à mes initiales")
			}.'</a>';

			$h .= \main\DesignUi::getActionBar($title, $release, fold: TRUE);

		} else {
			$h .= $title;
		}

	$h .= '</div>';

	$t->header = $h;

	$h = '<div class="util-cards util-cards-2 mb-2">';

		if($data->eUserOnline['eUserAvatar']->isReplacingPhoto()) {
			$h .= \main\DesignUi::getDeckEntry('/user/settings:updateUser', 'person-fill', 'settings', s("Modifier mes informations personnelles"), s("Votre nom et votre prénom"), edit: TRUE);
		} else {
			$h .= \main\DesignUi::getDeckEntry('/user/settings:updateUser', 'person-fill', 'settings', s("Modifier mes informations personnelles"), s("Votre nom, votre prénom et votre photo"), edit: TRUE);
		}

		if($data->avatarEntry !== NULL) {

			$title = match($data->avatarEntry) {
				'create' => s("Créer mon avatar"),
				'update' => s("Modifier mon avatar")
			};

			$h .= \main\DesignUi::getDeckEntry('/user/avatar', 'person-bounding-box', 'settings', $title, s("Votre personnage en 3D"), edit: TRUE);

		}

		if($data->canUpdate['email']) {
			$h .= \main\DesignUi::getDeckEntry('/user/settings:updateEmail', 'envelope-fill', 'settings', s("Changer mon adresse e-mail"), encode($data->eUserOnline['email']), edit: TRUE);
		}

		if($data->hasCustomer) {
			$h .= \main\DesignUi::getDeckEntry('/mail/contact:updateOptIn', 'envelope-paper-fill', 'settings', s("Gérer mes préférences de communication par e-mail"), s("Les messages que les producteurs chez qui vous commandez peuvent vous envoyer"), edit: TRUE);
		}

		if(OTF_DEMO === FALSE and $data->canUpdate['password']) {

			if($data->canUpdate['hasPassword']) {
				$title = s("Changer mon mot de passe");
			} else {
				$title = s("Créer un mot de passe");
			}

			$h .= \main\DesignUi::getDeckEntry('/user/settings:updatePassword', 'lock-fill', 'settings', $title, edit: TRUE);

		}

		if($data->canSessions) {
			$h .= \main\DesignUi::getDeckEntry('/user/settings:sessions', 'shield-lock-fill', 'settings', s("Mes sessions"), s("Les appareils connectés à votre compte"));
		}

		// La suppression reste une entrée de la liste, en dernier : c'est un réglage du compte comme
		// les autres, et le geste se confirme dans le panneau qu'elle ouvre.
		if(OTF_DEMO === FALSE and $data->canUpdate['drop']) {

			if($data->userDeletedAt) {
				$title = s("Annuler la suppression de mon compte");
			} else {
				$title = s("Supprimer mon compte");
			}

			$h .= \main\DesignUi::getDeckEntry('/user/settings:dropAccount', 'trash', 'settings', $title);

		}

	$h .= '</div>';

	$h .= '<h2>'.s("Vous avez un code d'invitation ?").'</h2>';
	$h .= new \structure\InviteUi()->join();
	$h .= '<br/><br/>';

	$h .= '<h2>'.s("Qui suis-je ?").'</h2>';

	$h .= \main\DesignUi::getCallout('info', s("Choisissez qui vous êtes sur Ouvretaferme afin d'utiliser les fonctionnalités qui vous correspondent."));

	$h .= '<table class="table-unstyled tr-bordered mb-2">';
		$h .= '<tbody>';
			$h .= '<tr>';
				$h .= '<td>'.s("Client").'</td>';
				$h .= '<td><small><i>'.s("Je suis client d'un producteur").'</i></small></td>';
				$h .= '<td>';
					if($data->eUserOnline->isCustomer()) {
						$h .= '<b>'.s("Oui").'</b>';
					} else {
						$h .= '<b>'.s("Non").'</b>';
					}
				$h .= '</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Producteur").'</td>';
				$h .= '<td><small><i>'.s("Je suis producteur").'</i></small></td>';
				$h .= '<td>'.new \user\UserUi()->toggleRole($data->eUserOnline, 'roleProducer').'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Conseiller").'</td>';
				$h .= '<td><small><i>'.s("J'accompagne des producteurs").'</i></small></td>';
				$h .= '<td>'.new \user\UserUi()->toggleRole($data->eUserOnline, 'roleConsultant').'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Formateur").'</td>';
				$h .= '<td><small><i>'.s("Je forme des futurs producteurs").'</i></small></td>';
				$h .= '<td>'.new \user\UserUi()->toggleRole($data->eUserOnline, 'roleTeacher').'</td>';
			$h .= '</tr>';
		$h .= '</tbody>';
	$h .= '</table>';

	if($data->canCreateAmap) {

		$h .= '<h3>'.s("Coin des clients").'</h3>';

		$tile = \Asset::icon('shop-window');
		$tile .= '<div>'.s("Créer une AMAP").'</div>';
		$tile .= '<span>'.s("Pour gérer mon AMAP avec {siteName}").'</span>';

		$h .= \main\DesignUi::getTiles(\main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/demarrer/amap']), ['touch', 'touch-equal', 'touch-large'], 'mb-2');

	}

	// Le réseau s'offre dans un seul coin, celui des conseillers, et à défaut celui des formateurs : un
	// compte peut tenir les deux rôles, et un producteur formateur ouvre aussi le premier coin.
	$network = '';

	if(
		\user\UserSetting::isInraeEnabled($data->eUserOnline) and
		$data->eUserOnline->acceptCreateCommunityNetwork()
	) {

		$tile = \Asset::icon('people-fill');
		$tile .= '<div>'.s("Créer un réseau d'accompagnement").'</div>';
		$tile .= '<span>'.s("Pour suivre des fermes en groupes de travail, avec des conseillers").'</span>';

		$network .= \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/demarrer/reseau']);

	}

	if(
		$data->eUserOnline->acceptCreateProducer() or
		$data->eUserOnline->isConsultant()
	) {

		$h .= '<h3>'.s("Coin des producteurs et des conseillers").'</h3>';

		$tiles = '';

		if($data->eUserOnline->acceptCreateProducer()) {

			$tile = \Asset::icon('house-door-fill');
			$tile .= '<div>'.s("Créer une ferme").'</div>';
			$tile .= '<span>'.s("Pour démarrer une nouvelle activité ou tester le logiciel").'</span>';

			$tiles .= \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/demarrer/ferme']);

		}

		if($data->eUserOnline->acceptCreateShop()) {

			$tile = \Asset::icon('cart4');
			$tile .= '<div>'.s("Créer un groupement de producteurs").'</div>';
			$tile .= '<span>'.s("Pour vendre en ligne avec un collectif de producteurs").'</span>';

			$tiles .= \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/demarrer/groupement']);

		}

		if($data->eUserOnline->isConsultant()) {
			$tiles .= $network;
		}

		$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal', 'touch-large'], 'mb-2');

	}

	if($data->eUserOnline->acceptCreateCommunityEducation()) {

		if(\user\UserSetting::isInraeEnabled($data->eUserOnline)) {

			$h .= '<h3>'.s("Coin des formateurs").'</h3>';

			$tile = \Asset::icon('people-fill');
			$tile .= '<div>'.s("Créer un groupe de formation").'</div>';
			$tile .= '<span>'.s("Pour utiliser {siteName} avec vos étudiants").'</span>';

			$tiles = \main\DesignUi::getTileLink('a', $tile, attributes: ['href' => '/demarrer/education']);

			if($data->eUserOnline->isConsultant() === FALSE) {
				$tiles .= $network;
			}

			$h .= \main\DesignUi::getTiles($tiles, ['touch', 'touch-equal', 'touch-large'], 'mb-2');

		}

	}

	if($data->clientRequestCounts !== []) {
		$h .= new \api\ClientRequestUi()->getAccountEntry($data->clientRequestCounts, $data->clientRequestUnread);
	}

	if($data->eUserOnline->acceptUpdateNav()) {
		$h .= '<h2>'.s("Affichage").'</h2>';
		$h .= new \user\UserUi()->getNav($data->eUserOnline);
	}

	echo $h;

});
?>
