<?php
/**
 * ⚠️ Le gabarit d'une ferme ne sait pas s'afficher sans section, et un membre qui n'en ouvre aucune
 * n'a aucun écran de la structure. Ceux d'un groupe et d'une AMAP n'en demandent pas.
 */
function checkNotificationAddress(stdClass $data): void {

	$isCommunity = ($data->eStructure['type'] === \structure\Structure::COMMUNITY);

	if($isCommunity !== str_starts_with(Page::getName(), '/groupe/')) {
		throw new NotExistsAction();
	}

	if($isCommunity or $data->eStructure->isAmap()) {
		$data->section = NULL;
		return;
	}

	$data->section = \notification\NotificationLib::getSection($data->eStructure, GET('section'));

	if($data->section === NULL) {
		throw new NotExistsAction();
	}

}

new Page(function($data) {

	$data->eStructure = \structure\StructureLib::getById(REQUEST('id'))->validate('canRead');

	if(\notification\NotificationSetting::isEnabled($data->eStructure) === FALSE) {
		throw new NotExistsAction();
	}

	// Les notifications se reçoivent par adhésion : un lecteur qui n'est pas membre n'en a aucune.
	if(array_key_exists($data->eStructure['id'], $data->notificationsUnseen) === FALSE) {
		throw new NotExistsAction();
	}

	// Le compteur de l'adhésion compte les non vues, pas les non lues (cf. `NotificationLib`) : c'est
	// lui que la cloche porte, et il s'éteint dès que le centre ou le menu a montré ce qu'il compte.
	$data->unseen = $data->notificationsUnseen[$data->eStructure['id']];

	// Seule une connexion migre la base d'une structure, où vit la table des notifications : sans cet appel, un
	// groupe, dont aucun autre écran ne se connecte, ne recevait une colonne neuve qu'à la passe nocturne de
	// `securing/cron/clean`, et le centre levait jusque-là.
	\structure\StructureLib::connectDatabase($data->eStructure);

})
	->get(['/ferme/{id}/notifications', '/groupe/{id}/notifications'], function($data) {

		checkNotificationAddress($data);

		$data->featureOffer = \notification\NotificationLib::getLockOffer($data->eStructure);

		$cNotification = \notification\NotificationLib::getByStructure($data->eStructure, $data->eUserOnline);

		$data->unread = \notification\NotificationLib::countUnread($cNotification);

		$data->days = \notification\NotificationLib::getDays(\notification\NotificationLib::group($cNotification));

		$data->seen = \notification\NotificationLib::see($data->eStructure, $data->eUserOnline, $data->unseen);

		if($data->seen) {
			$data->notificationsUnseen[$data->eStructure['id']] = 0;
		}

		throw new DynamicAction($data);

	})
	->get('menu', function($data) {

		$data->section = \notification\NotificationLib::getSection($data->eStructure, GET('section'));
		$data->featureOffer = \notification\NotificationLib::getLockOffer($data->eStructure);
		$data->stamp = (
			\notification\NotificationSetting::isPilotageExempt($data->eStructure) === FALSE and
			\structure\StructureLib::holdsFeatureOffer($data->eStructure, \structure\Structure::FEATURE_NOTIFICATIONS) === FALSE
		);

		$cNotification = \notification\NotificationLib::getByStructure($data->eStructure, $data->eUserOnline);

		$data->unread = \notification\NotificationLib::countUnread($cNotification);

		$cNotificationHead = \notification\NotificationLib::group($cNotification);

		$data->cNotificationHead = $cNotificationHead->slice(0, min(\notification\NotificationSetting::MENU, $cNotificationHead->count()));

		$data->seen = \notification\NotificationLib::see($data->eStructure, $data->eUserOnline, $data->unseen);

		if($data->seen) {
			$data->notificationsUnseen[$data->eStructure['id']] = 0;
		}

		throw new ViewAction($data);

	})
	// Les réglages, lus comme écrits, valent pour les notifications que reçoit l'adhésion écrite : le rôle que
	// `StructureSetting::$visitorUsers` prête n'en fait recevoir aucune de plus.
	->get(['/ferme/{id}/notifications/reglages', '/groupe/{id}/notifications/reglages'], function($data) {

		checkNotificationAddress($data);

		$data->featureOffer = \notification\NotificationLib::getLockOffer($data->eStructure);

		$data->eMemberReal = $data->eStructure->getMemberReal();
		$data->settings = \notification\NotificationLib::getSettings($data->eStructure, $data->eMemberReal);

		throw new DynamicAction($data);

	})
	->post('doUpdateSetting', function($data) {

		$data->eMemberReal = $data->eStructure->getMemberReal();
		$data->type = POST('type');
		$value = POST('value');

		if(\notification\NotificationLib::isSettable($data->eStructure, $data->eMemberReal, $data->type, $value) === FALSE) {
			throw new NotExpectedAction('Ce type de notification ne se règle pas ici');
		}

		$fw = new FailWatch();

		$data->eMemberReal->build(['notifications'], [
			'notifications' => \notification\NotificationLib::applySetting($data->eMemberReal, $data->type, $value)
		]);

		$fw->validate();

		\structure\MemberLib::updateNotifications($data->eMemberReal);

		$data->settings = \notification\NotificationLib::getSettings($data->eStructure, $data->eMemberReal);

		throw new ViewAction($data);

	})
	// Le lien de la notification, en GET pour qu'un clic du milieu ou avec ctrl l'ouvre dans un onglet en la marquant
	// lue. Le 302 ne reste pas dans le cache du navigateur, qui rejouerait la redirection sans repasser par ici, et
	// `replace` retire cette adresse de l'historique, où le retour arrière ramènerait à la cible.
	->get('open', function($data) {

		$eNotification = \notification\NotificationLib::getByUser($data->eStructure, $data->eUserOnline, GET('notification', 'int'), GET('source', '?string'))->validate();

		\notification\NotificationLib::markRead($data->eStructure, $eNotification);

		$classLib = \notification\NotificationSetting::resolve($eNotification['type']);

		$url = $classLib::getUrl($eNotification);

		// Une notification mène où son package l'a voulu, qu'un hôte ne sert pas toujours : la page s'ouvre alors sur
		// www, avec le compte connecté.
		throw new RedirectAction(\main\PageLib::acceptUrl($url) ? $url : \user\PassageUi::url($url), 'replace', 'HTTP/1.1 302 Found');

	})
	->post('doReadAll', function($data) {

		\notification\NotificationLib::readAll($data->eStructure, $data->eUserOnline);

		throw new ReloadAction();

	});
?>
