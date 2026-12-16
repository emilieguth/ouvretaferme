<?php
new Page(function($data) {

	if(\api\ApiSetting::IS_API_ACTIVE === FALSE) {
		throw new NotExistsAction();
	}

	\user\ConnectionLib::checkLogged();

})
	->get('/api/oauth/authorize', function($data) {

		$authServer = \api\ServerLib::getAuthorizationServer();

		try {
			$data->authorizationRequest = \api\ServerLib::validateAuthorizationRequest($authServer);
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			throw new \api\PsrResponseAction($exception->generateHttpResponse(\api\ServerLib::getResponse()));
		}

		$data->eClient = \api\ClientLib::getByClientId($data->authorizationRequest->getClient()->getIdentifier());

		// L'application officielle sert la personne dans toutes ses structures : ni structure à choisir, ni accès
		// à consentir, la personne confirme seulement le compte avec lequel elle continue
		if($data->eClient['isOfficial']) {
			throw new ViewAction($data, ':official');
		}

		// Après la validation et non avant : la demande validée nomme l'application, que le choix
		// d'une structure peut afficher, et une demande invalide repart vers l'application sans
		// qu'on ait rien demandé à la personne.
		\api\ApiSetting::resolveReferenceContext($data);

		// Une application créée par l'équipe hors d'une demande n'a ni site ni politique à montrer.
		$data->eClientRequest = \api\ClientRequestLib::getByClientId($data->authorizationRequest->getClient()->getIdentifier());

		// Un client enregistré seul (RFC 7591) se nomme lui-même : l'écran le désigne par l'hôte qui recevra le code
		$data->redirectHost = \api\ServerLib::getRedirectHost($data->authorizationRequest);

		// L'écran montre ce que le code recevra (`ApiSetting::getReferenceScopes()`, repris au POST), et un domaine que la
		// structure ne peut pas recevoir ne se dit pas refusé à l'application : elle ne l'a pas
		$reference = \api\ApiSetting::getReference();

		$data->scopeNames = array_map(fn($scope) => $scope->getIdentifier(), $data->authorizationRequest->getScopes());
		$data->scopeNamesShown = \api\ApiSetting::getNamesWidest(\api\ApiSetting::getReferenceScopes($reference, $data->scopeNames));
		$data->scopeNamesClosed = array_values(array_diff(\api\ApiSetting::PERSONAL_SCOPE_NAMES, \api\ApiSetting::getReferenceScopes($reference, \api\ApiSetting::PERSONAL_SCOPE_NAMES)));
		$data->scopesOpen = (count($data->scopeNamesShown) < \api\ApiSetting::CONSENT_OPEN_LIMIT);

		throw new ViewAction($data);

	})
	->post('/api/oauth/authorize', function($data) {

		$authServer = \api\ServerLib::getAuthorizationServer();

		try {
			$authorizationRequest = \api\ServerLib::validateAuthorizationRequest($authServer);
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			throw new \api\PsrResponseAction($exception->generateHttpResponse(\api\ServerLib::getResponse()));
		}

		// Posé comme au GET : le résolveur juge la structure selon l'application, et le code naît de ce POST
		$data->eClient = \api\ClientLib::getByClientId($authorizationRequest->getClient()->getIdentifier());

		// Le code de l'application officielle ne porte aucune structure (`AuthCodeRepositoryLib::persistNewAuthCode()`)
		if($data->eClient['isOfficial'] === FALSE) {
			\api\ApiSetting::resolveReferenceContext($data);

			// Le code ne reçoit que ce que l'écran a montré, et le jeton puis chaque renouvellement repartent des scopes
			// du code. La demande reposée par le formulaire reste entière, pour que league la revalide.
			$scopeNamesGranted = \api\ApiSetting::getReferenceScopes(\api\ApiSetting::getReference(), array_map(fn($scope) => $scope->getIdentifier(), $authorizationRequest->getScopes()));

			$authorizationRequest->setScopes(array_values(array_filter($authorizationRequest->getScopes(), fn($scope) => in_array($scope->getIdentifier(), $scopeNamesGranted, TRUE))));

		}

		$eUser = \user\ConnectionLib::getOnline();

		$authorizationRequest->setUser(new class($eUser['id']) implements \League\OAuth2\Server\Entities\UserEntityInterface {

			public function __construct(
				private string|int $id
			) {}

			public function getIdentifier(): string {
				return (string)$this->id;
			}

		});

		$authorizationRequest->setAuthorizationApproved(POST('approved', 'bool'));

		try {
			$response = $authServer->completeAuthorizationRequest($authorizationRequest, \api\ServerLib::getResponse());
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			throw new \api\PsrResponseAction($exception->generateHttpResponse(\api\ServerLib::getResponse()));
		}

		throw new \api\PsrResponseAction($response);

	});
?>
