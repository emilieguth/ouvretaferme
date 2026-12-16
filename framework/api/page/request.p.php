<?php
/**
 * Les demandes d'accès à l'API. `IS_API_ACTIVE` ferme les routes ; le droit est celui du module : une demande
 * se dépose depuis un compte dont l'adresse est vérifiée (`ClientRequest::canCreate()`), et ne se relit que par
 * son demandeur ou par l'équipe (`ClientRequest::canRead()`).
 */
$start = function($data) {

	if(\api\ApiSetting::IS_API_ACTIVE === FALSE) {
		throw new NotExistsAction();
	}

};

new Page($start)
	->get('/api/demande', function($data) {

		// Le visiteur et le compte non vérifié voient la porte du formulaire, que `canCreate()` refuserait
		if($data->eUserOnline->empty()) {
			$data->access = 'visitor';
		} else if($data->eUserOnline->isVerified() === FALSE) {
			$data->access = 'unverified';
		} else {

			$data->access = 'form';

			$data->e = new \api\ClientRequest([
				'user' => $data->eUserOnline,
				'organization' => NULL,
				'appName' => NULL,
				'description' => NULL,
				'website' => NULL,
				'privacyUrl' => NULL,
				'redirectUris' => [],
			]);

			$data->usagesByDomain = \api\ClientRequestLib::getUsagesByDomain($data->eUserOnline);

		}

		throw new ViewAction($data);

	})
	->get('/api/demandes', function($data) {

		\user\ConnectionLib::checkLogged(\Lime::getUrl().'/api/demandes');

		$data->cClientRequest = \api\ClientRequestLib::getByUser($data->eUserOnline);

		// L'onglet ouvert est la demande que l'adresse nomme, sinon la plus récente qui a un message non lu, sinon la
		// plus récente. Seule une demande du compte s'ouvre : `request` vient de l'adresse.
		$requested = GET('request', 'int');

		$cClientRequestUnread = $data->cClientRequest->find(fn(\api\ClientRequest $eClientRequest) => $eClientRequest['unread'] > 0);

		if($data->cClientRequest->offsetExists($requested)) {
			$data->eClientRequestSelected = $data->cClientRequest[$requested];
		} else if($cClientRequestUnread->notEmpty()) {
			$data->eClientRequestSelected = $cClientRequestUnread->first();
		} else if($data->cClientRequest->notEmpty()) {
			$data->eClientRequestSelected = $data->cClientRequest->first();
		} else {
			$data->eClientRequestSelected = new \api\ClientRequest();
		}

		// Le fil est lu avec son non-lu avant que la page ne date sa lecture : un message compte comme lu dès qu'il
		// s'affiche, et seul le fil de l'onglet ouvert s'affiche.
		if($data->eClientRequestSelected->notEmpty() and $data->eClientRequestSelected->isRequesterUnread()) {
			\api\ClientRequestMessageLib::markRead($data->eClientRequestSelected, \api\ClientRequestMessage::REQUESTER);
		}

		throw new ViewAction($data);

	});

// Le demandeur est le compte connecté, jamais une valeur postée : `canCreate()` le juge avant `build()`.
new \api\ClientRequestPage($start)
	->getCreateElement(fn($data) => new \api\ClientRequest([
		'user' => \user\ConnectionLib::getOnline(),
	]))
	->doCreate(function($data) {

		throw new RedirectAction(\api\ClientRequestUi::url($data->e).'&success=api\\ClientRequest::created');

	});

// Le demandeur écrit côté demandeur, jamais une valeur postée : la demande citée se lit, puis `canCreate()` juge
// qu'elle est la sienne avant `build()`.
new \api\ClientRequestMessagePage($start)
	->getCreateElement(fn($data) => new \api\ClientRequestMessage([
		'request' => \api\ClientRequestLib::getById(POST('request'), \api\ClientRequestLib::getSelectionRead())->validate('canRead'),
		'side' => \api\ClientRequestMessage::REQUESTER,
	]))
	->doCreate(function($data) {

		$eClientRequest = $data->e['request'];
		$cClientRequestMessage = \api\ClientRequestMessageLib::getByRequest($eClientRequest);

		// L'auteur vient d'écrire et a lu le fil : le bloc se rend tel que le montrerait un rechargement de la page.
		\api\ClientRequestMessageLib::markRead($eClientRequest, \api\ClientRequestMessage::REQUESTER);
		\api\ClientRequestMessageLib::fillRead($cClientRequestMessage);

		$data->cClientRequestMessage = $cClientRequestMessage;

		// Le titre du fil suit la page : sous le nom de l'application quand le compte n'a qu'une demande, sous un onglet sinon.
		$data->single = (array_sum(\api\ClientRequestLib::countByUser($data->e['request']['user'])) === 1);

		throw new ViewAction($data);

	}, page: 'doCreateMessage');
?>
