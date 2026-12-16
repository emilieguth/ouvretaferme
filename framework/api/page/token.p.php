<?php
new Page(function($data) {

	if(\api\ApiSetting::IS_API_ACTIVE === FALSE) {
		throw new NotExistsAction();
	}

	// D'abord : `PsrResponseAction`, que lève chaque réponse de ces routes, est déclarée avec `ServerLib`, qui charge
	// aussi league. L'autoload ne la trouve pas par son nom, et `new` résout la classe avant ses arguments.
	$data->response = \api\ServerLib::getResponse();

	// Ces routes sont anonymes, et un chiffré forgé à la bonne forme y coûte une dérivation de clé de 100 000 tours
	// avant d'être refusé : les refus se comptent par adresse, comme sur les routes de l'API (`\ApiRoute::run()`).
	if(\user\ThrottleLib::acceptApi() === FALSE) {
		throw new \api\PsrResponseAction(\api\ServerLib::getThrottledResponse());
	}

})
	->post('/api/oauth/token', function($data) {

		$name = NULL;

		// Le nom de l'appareil se donne à la connexion, et le renouvellement reprend celui du jeton qu'il remplace
		// (`RefreshTokenRepositoryLib::isRefreshTokenRevoked()`)
		if(POST('grant_type') === 'authorization_code') {

			// Le client se pose avant `build()`, qui exige un nom du seul client personnel (`AccessToken::name.empty`)
			$eAccessToken = new \api\AccessToken([
				'client' => \api\ClientLib::getByClientId(POST('client_id'))
			]);

			// Juger le nom d'un client inconnu n'a pas de sens : league le refuse ensuite, avec son propre code
			if($eAccessToken['client']->notEmpty()) {

				$fw = new FailWatch();

				$eAccessToken->build(['name'], ['name' => POST('device_name')]);

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \api\PsrResponseAction(
					\League\OAuth2\Server\Exception\OAuthServerException::invalidRequest('device_name')->generateHttpResponse($data->response)
				));

				$name = $eAccessToken['name'];

			}

		}

		// Posés à chaque échange, vides compris : les statiques survivent à un échange refusé avant de les avoir lues,
		// et le nom ou le parent d'une connexion passeraient à la suivante
		\api\AccessTokenRepositoryLib::setPendingName($name);
		\api\AccessTokenRepositoryLib::setPendingParent(new \api\AccessToken());

		$authServer = \api\ServerLib::getAuthorizationServer();

		try {
			$response = $authServer->respondToAccessTokenRequest(\api\ServerLib::getRequestFromGlobals(), $data->response);
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {

			// L'adresse paie le calcul qu'a demandé le refus : le déchiffrement d'un code ou d'un renouvellement que le
			// serveur n'a pas émis ou qu'il refuse (`invalid_grant`), et le `password_verify()` du secret faux d'un
			// client confidentiel (`invalid_client`, `ClientRepositoryLib::validateClient()`). Un client inconnu rend le
			// même `invalid_client` sans rien vérifier, et league ne permet pas de l'en distinguer : il compte aussi
			if(in_array($exception->getErrorType(), ['invalid_grant', 'invalid_client'], TRUE)) {
				\user\ThrottleLib::failApi();
			}

			// Un renouvellement déjà tourné qui revient coupe toute sa connexion (`isRefreshTokenRevoked()`)
			\api\RefreshTokenRepositoryLib::revokeReplayed();

			throw new \api\PsrResponseAction($exception->generateHttpResponse($data->response));

		}

		throw new \api\PsrResponseAction($response);

	})
	->post('/api/oauth/revoke', function($data) {

		try {
			\api\RevokeLib::revoke(POST('client_id'), POST('token'));
		} catch(\League\OAuth2\Server\Exception\OAuthServerException $exception) {
			throw new \api\PsrResponseAction($exception->generateHttpResponse($data->response));
		}

		// 200 sans corps, que le jeton ait été coupé ou qu'il n'ait rien eu à couper (RFC 7009, 2.2)
		throw new \api\PsrResponseAction($data->response);

	});
?>
