<?php
// L'adresse d'un abonnement peut porter un secret dans sa requête : ni le journal des erreurs ni celui d'un compte
// emprunté ne la recopient. Hors du constructeur, que les constructeurs globaux précèdent (`Page::doRun()`).
\dev\ErrorPhpLib::hideParameter('url');

/**
 * Les abonnements de la structure, et sans l'offre l'écran fermé quand plus rien n'est à révoquer, suspendre ni
 * supprimer. La liste des clés et le détail d'une ligne de l'historique s'ouvrent à cette seule condition.
 */
$validateOpen = function(\stdClass $data, \Collection $cAccessToken, \Collection $cAccessTokenApplication): void {

	if(\structure\ApiKeyLib::isOpen($data, $cAccessToken, $cAccessTokenApplication) === FALSE) {
		\structure\StructureLib::validateSoftware($data, 'api');
	}

};

new Page(function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		\user\ConnectionLib::checkLogged();

		\structure\StructureLib::load($data);

		$data->eStructure->validate('canManageApi', 'acceptApi');

		// Sans l'offre qui ouvre l'API, la porte de ses appels (`acceptFeature()`), la page reste ouverte tant qu'il reste
		// au connecté une clé ou une application à révoquer, ou à la structure un abonnement à suspendre ou à supprimer :
		// chaque route dit ce qu'elle garde, et l'écran fermé remplace le reste.
		$data->apiClosed = ($data->eStructure->acceptFeature(\structure\Structure::FEATURE_API) === FALSE);

	})
	->get('manage', function($data) use ($validateOpen) {

		$cAccessToken = \api\AccessTokenLib::getByReference($data->eStructure['id']);
		$cAccessTokenApplication = \api\AccessTokenLib::getApplicationsByReference($data->eStructure['id']);

		$validateOpen($data, $cAccessToken, $cAccessTokenApplication);

		\structure\ApiKeyLib::fillManage($data, $cAccessToken, $cAccessTokenApplication);

		// La clé et le secret d'un abonnement ne s'affichent qu'une fois : la route les consomme, à la vue de
		// WriteInGetSentinel, après ApiKeyLib::fillManage(), qui ne fait que les lire.
		if($data->jwt !== NULL) {
			\session\SessionLib::delete('apiKeyJwt');
		}

		if($data->webhookSecret !== NULL) {
			\session\SessionLib::delete('webhookSecret');
		}

		throw new DynamicAction($data);

	})
	->get('logResponse', function($data) use ($validateOpen) {

		// L'historique se lit sur la page des clés : son détail s'ouvre à la même condition qu'elle
		if($data->apiClosed) {
			$validateOpen($data, \api\AccessTokenLib::getByReference($data->eStructure['id']), \api\AccessTokenLib::getApplicationsByReference($data->eStructure['id']));
		}

		$data->eLog = \api\LogLib::getByIdAndReference(GET('id', 'int'), $data->eStructure['id']);

		if($data->eLog->empty()) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	->get('create', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$data->eAccessTokenRenew = new \api\AccessToken();

		$renew = GET('renew', '?int');

		// Renouvellement d'une clé expirée : canRevoke() vérifie que la clé appartient bien à l'utilisateur connecté sur cette structure
		if($renew !== NULL) {

			$data->eAccessTokenRenew = \api\AccessTokenLib::getById($renew)->validate('canRevoke');
			$data->eAccessTokenRenew['accesses'] = \structure\ApiKeyLib::getAccesses($data->eAccessTokenRenew, withEnclosed: FALSE);
			$data->eAccessTokenRenew['writesProofs'] = \structure\ApiKeyLib::writesProofs($data->eAccessTokenRenew['scopes']);

		}

		// L'accès aux justificatifs fait partir à la lecture ce que la clé déposera, sans écran : il se donne en
		// acceptant les dernières CGU et CGV
		$data->tosFeature = (\structure\ApiKeyLib::readsProofs($data->eStructure) and \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline()));

		throw new ViewAction($data);

	})
	->post('doCreate', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$scopeNames = array_filter(POST('scopes', 'array', []));

		$allowedScopes = $data->eStructure->getApiScopes();

		foreach($scopeNames as $scopeName) {
			if(in_array($scopeName, $allowedScopes, TRUE) === FALSE) {
				throw new NotExpectedAction();
			}
		}

		// Une clé qui écrit relit ce qu'elle écrit : le contrôle des routes porte sur le scope exact, c'est
		// donc ici que le scope read s'émet avec son scope write
		$scopeNames = \api\ScopeLib::getNamesWithRead($scopeNames);

		// Le client se pose avant `build()`, qui n'exige un nom que d'une clé personnelle. Le nom se juge avant
		// l'acceptation des CGU ci-dessous, qu'un nom refusé ne doit pas laisser derrière lui
		$eClient = \api\ClientLib::getPersonalClient();

		// Le refus qu'`issue()` rendrait sans ce client, avant un nom qu'il n'y aurait pas à juger
		if($eClient->empty()) {
			trigger_error('Personal access client not configured');
			throw new FailAction('api\ApiKey::internal');
		}

		$eAccessToken = new \api\AccessToken([
			'client' => $eClient
		]);

		$fw = new FailWatch();

		$eAccessToken->build(['name'], $_POST);

		$fw->validate();

		// Ce que la clé déposera part à la lecture sans écran : la création accepte ce que le formulaire citait
		// au-dessus de son bouton avec cet accès, avant que la clé existe. L'acceptation reste si l'émission échoue
		// ensuite, comme au paiement
		if(
			\structure\ApiKeyLib::readsProofs($data->eStructure) and
			\structure\ApiKeyLib::writesProofs($scopeNames)
		) {
			\user\TosLib::acceptOnFeature($data->eUserOnline, \user\Tos::PROOF_API);
		}

		$jwt = \api\PersonalAccessTokenLib::issue($data->eUserOnline, $eAccessToken['name'], $data->eStructure['id'], $scopeNames);

		$fw->validate();

		\session\SessionLib::set('apiKeyJwt', $jwt);

		throw new ReloadAction('api', 'ApiKey::created');

	})
	/**
	 * Une clé ou une application qui dépose déjà des justificatifs, créée avant les dernières CGU et CGV : leur
	 * créateur les accepte ici, et l'API cesse de refuser ses dépôts. L'acceptation est celle du connecté, seul à
	 * voir le geste, et vaut pour toutes ses clés et applications.
	 */
	->post('doAcceptTos', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		if(\structure\ApiKeyLib::readsProofs($data->eStructure) === FALSE) {
			throw new NotExpectedAction();
		}

		\user\TosLib::acceptOnFeature(\user\ConnectionLib::getOnline(), \user\Tos::PROOF_API);

		throw new ReloadAction('user', 'Tos::acceptedApi');

	})
	->post('doRevoke', function($data) {

		$eAccessToken = \api\AccessTokenLib::getById(POST('id'))->validate('canRevoke', 'acceptRevoke');

		\api\AccessTokenLib::revoke($eAccessToken);

		throw new ReloadAction('api', 'ApiKey::revoked');

	})
	->get('webhookCreate', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$version = \api\ApiSetting::getVersionLatest();

		$data->eWebhook = new \api\Webhook([
			'reference' => $data->eStructure['id'],
			'typeScopes' => \api\WebhookLib::getTypeScopes($version),
			'cAccessTokenAvailable' => \api\AccessTokenLib::getForWebhookByReference($data->eStructure['id'])
		]);

		if($data->eWebhook['typeScopes'] === []) {
			throw new NotExpectedAction();
		}

		// L'onglet ne propose pas l'ajout sans clé valable, mais une page restée ouverte le peut encore
		if($data->eWebhook['cAccessTokenAvailable']->empty()) {
			throw new FailAction('api\Webhook::tokenMissing');
		}

		// Au plafond non plus, et l'envoi refuse de même sous le verrou de `issue()`
		if(\api\WebhookLib::getByReference($data->eStructure['id'])->count() >= \api\ApiSetting::WEBHOOK_LIMIT) {
			throw new FailAction('api\Webhook::limit');
		}

		// La liste s'ouvre sur sa première clé : ce qu'elle ne lit pas est fermé dès l'ouverture
		$data->eWebhook['token'] = $data->eWebhook['cAccessTokenAvailable']->first();
		$data->eWebhook['typesClosed'] = array_keys(\api\WebhookLib::getTypesUnreadable(array_keys($data->eWebhook['typeScopes']), $data->eWebhook['token']['scopes'], $version));

		throw new ViewAction($data);

	})
	/**
	 * Le champ des événements du panneau d'ajout, redemandé à chaque changement de clé : ce que la clé choisie
	 * ne lit pas est fermé, et une case cochée qui se ferme est décochée. L'enregistrement rejuge de toute
	 * façon la clé contre les types postés (`Webhook::token.scope`).
	 */
	->get('webhookTypes', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$token = GET('token', 'int');

		$cAccessToken = \api\AccessTokenLib::getForWebhookByReference($data->eStructure['id'])->find(fn(\api\AccessToken $eAccessToken) => $eAccessToken['id'] === $token);

		if($cAccessToken->empty()) {
			throw new NotExpectedAction();
		}

		$version = \api\ApiSetting::getVersionLatest();
		$typeScopes = \api\WebhookLib::getTypeScopes($version);
		$typesClosed = array_keys(\api\WebhookLib::getTypesUnreadable(array_keys($typeScopes), $cAccessToken->first()['scopes'], $version));

		$data->eWebhook = new \api\Webhook([
			'reference' => $data->eStructure['id'],
			'typeScopes' => $typeScopes,
			'typesClosed' => $typesClosed,
			// Des noms seulement, comme `build()` les exige : une liste imbriquée ne se compare pas
			'types' => array_values(array_diff(array_filter(GET('types', 'array', []), is_string(...)), $typesClosed))
		]);

		throw new ViewAction($data);

	})
	->post('doWebhookCreate', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		// Sans clé valable, aucune clé postée ne passerait : le refus dit d'en générer une, pas d'en choisir une
		if(\api\AccessTokenLib::getForWebhookByReference($data->eStructure['id'])->empty()) {
			throw new FailAction('api\Webhook::tokenMissing');
		}

		// `reference` avant `build()` : l'étape de la clé la borne à la structure
		$eWebhook = new \api\Webhook([
			'reference' => $data->eStructure['id']
		]);

		$fw = new FailWatch();

		$eWebhook->build(\api\WebhookLib::getPropertiesCreate(), $_POST);

		$fw->validate();

		$secret = \api\WebhookLib::issue($eWebhook);

		$fw->validate();

		\session\SessionLib::set('webhookSecret', [
			'structure' => $data->eStructure['id'],
			'webhook' => $eWebhook['id'],
			'value' => $secret,
			'rotated' => FALSE
		]);

		throw new ReloadAction();

	})
	->get('webhookToken', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$data->eWebhook = \api\WebhookLib::getByIdAndReference(GET('id', 'int'), $data->eStructure['id'])->validate('acceptEnableWithToken');
		$data->eWebhook['cAccessTokenAvailable'] = \api\AccessTokenLib::getForWebhookByReference($data->eStructure['id']);

		// Un choix sans clé à choisir : le refus dit d'en générer une, comme celui de l'ajout
		if($data->eWebhook['cAccessTokenAvailable']->empty()) {
			throw new FailAction('api\Webhook::tokenMissing');
		}

		throw new ViewAction($data);

	})
	->post('doWebhookTest', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite')
			->validate('acceptTest', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		\api\WebhookDeliveryLib::createTest($eWebhook);

		$fw->validate();

		throw new ReloadAction('api', 'Webhook::tested');

	})
	->post('doWebhookVerify', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite');

		\api\WebhookDeliveryLib::fillLastVerify(new \Collection([$eWebhook['id'] => $eWebhook]));

		$eWebhook->validate('acceptVerify', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		\api\WebhookLib::verify($eWebhook);

		$fw->validate();

		throw new ReloadAction('api', 'Webhook::verified');

	})
	/**
	 * Un abonnement coupé repart sous sa clé, ou, coupé pour sa clé, sous celle que poste le panneau
	 * `webhookToken`, construite par `build()` qui la borne à la structure et la confronte aux types souscrits.
	 * `enable()` rejuge la clé dans sa transaction.
	 */
	->post('doWebhookEnable', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite');

		$fw = new FailWatch();

		if($eWebhook->acceptEnableWithToken()) {
			$eWebhook->build(['token'], $_POST);
			$fw->validate();
		} else {
			$eWebhook->validate('acceptEnable', onFail: fn() => throw new \FailAction('api\Webhook::changed'));
		}

		\api\WebhookLib::enable($eWebhook);

		$fw->validate();

		throw new ReloadAction('api', 'Webhook::enabled');

	})
	// Ouverte sans l'offre, comme la révocation d'une clé : suspendre ne fait rien partir
	->post('doWebhookPause', function($data) {

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite')
			->validate('acceptPause', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		\api\WebhookLib::pause($eWebhook);

		$fw->validate();

		throw new ReloadAction('api', 'Webhook::paused');

	})
	->post('doWebhookResume', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite')
			->validate('acceptResume', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		\api\WebhookLib::resume($eWebhook);

		$fw->validate();

		throw new ReloadAction('api', 'Webhook::resumed');

	})
	->post('doWebhookRotate', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite')
			->validate('acceptRotate', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		$secret = \api\WebhookLib::rotate($eWebhook);

		$fw->validate();

		\session\SessionLib::set('webhookSecret', [
			'structure' => $data->eStructure['id'],
			'webhook' => $eWebhook['id'],
			'value' => $secret,
			'rotated' => TRUE
		]);

		throw new ReloadAction();

	})
	// Ouverte sans l'offre, comme la révocation d'une clé
	->post('doWebhookDelete', function($data) {

		$eWebhook = \api\WebhookLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])->validate();

		\api\WebhookLib::delete($eWebhook);

		throw new RedirectAction(\structure\WebhookUi::url($data->eStructure).'&success=api\\Webhook::deleted');

	})
	->post('doWebhookResend', function($data) {

		if($data->apiClosed) {
			\structure\StructureLib::validateSoftware($data, 'api');
		}

		$eWebhookDelivery = \api\WebhookDeliveryLib::getByIdAndReference(POST('id', 'int'), $data->eStructure['id'])
			->validate()
			->validate('canWrite')
			->validate('acceptResend', onFail: fn() => throw new \FailAction('api\Webhook::changed'));

		$fw = new FailWatch();

		\api\WebhookDeliveryLib::resend($eWebhookDelivery);

		$fw->validate();

		throw new ReloadAction('api', 'WebhookDelivery::resent');

	})
	->post('doRevokeApplication', function($data) {

		$cAccessTokenApplication = \api\AccessTokenLib::getApplicationsByReference($data->eStructure['id']);

		$eAccessToken = $cAccessTokenApplication->find(fn($eAccessToken) => (
			$eAccessToken['client']['id'] === POST('client', 'int') and
			$eAccessToken['user']['id'] === POST('user', 'int')
		))->first();

		if($eAccessToken === NULL) {
			throw new NotExpectedAction();
		}

		\api\AccessTokenLib::revokeApplication($eAccessToken['client'], $eAccessToken['user'], $data->eStructure['id']);

		// Un client enregistré seul est une IA reliée par le connecteur, que sa page nomme ainsi
		\structure\ApiKeyLib::fillApplicationHosts($data->eStructure, new \Collection([$eAccessToken]));

		if($eAccessToken['client']['isDynamic']) {
			throw new ReloadAction('structure', 'ApiKey::agentRevoked');
		}

		throw new ReloadAction('api', 'ApiKey::applicationRevoked');

	});
?>
