<?php
namespace api;

require_once __DIR__.'/../vendor/autoload.php';

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use League\OAuth2\Server\ResourceServer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class ServerLib {

	public static function getAuthorizationServer(): AuthorizationServer {

		$server = new AuthorizationServer(
			new ClientRepositoryLib(),
			new AccessTokenRepositoryLib(),
			new ScopeRepositoryLib(),
			ApiSetting::getPrivateKeyPath(),
			ApiSetting::$encryptionKey,
			new TokenResponseLib()
		);

		$grant = self::getAuthCodeGrant();

		$grant->setRefreshTokenTTL(new \DateInterval('P1M'));

		// PKCE obligatoire pour les clients publics : comportement par défaut de la lib, non désactivé.
		$server->enableGrantType($grant, new \DateInterval('PT1H'));

		$grantRefresh = new RefreshTokenGrantLib(new RefreshTokenRepositoryLib());
		$grantRefresh->setRefreshTokenTTL(new \DateInterval('P1M'));

		$server->enableGrantType($grantRefresh, new \DateInterval('PT1H'));

		return $server;

	}

	private static function getAuthCodeGrant(): AuthCodeGrant {

		return new AuthCodeGrant(
			new AuthCodeRepositoryLib(),
			new RefreshTokenRepositoryLib(),
			new \DateInterval('PT1M') // durée de vie du code d'autorisation
		);

	}

	public static function validateAuthorizationRequest(AuthorizationServer $server): AuthorizationRequestInterface {

		$authorizationRequest = $server->validateAuthorizationRequest(self::getRequestFromGlobals());

		// Les clés personnelles naissent sans consentement (PersonalAccessTokenLib) : leur client ne
		// délivre rien par ce chemin.
		if($authorizationRequest->getClient()->getIdentifier() === ApiSetting::PERSONAL_CLIENT_ID) {
			throw OAuthServerException::invalidClient(self::getRequestFromGlobals());
		}

		$eClient = ClientLib::getByClientId($authorizationRequest->getClient()->getIdentifier());

		// league accepte aussi la méthode plain, où le secret de PKCE voyage en clair dans l'URL
		// d'autorisation, et ne permet pas de la retirer.
		if(
			$authorizationRequest->getCodeChallenge() !== NULL and
			$authorizationRequest->getCodeChallengeMethod() !== 'S256'
		) {
			throw OAuthServerException::invalidRequest('code_challenge_method', 'Code challenge method must be S256');
		}

		// RFC 6749 recommande `state` sans l'exiger, et une application tierce garde ce choix. L'application officielle
		// se connecte sans consentement : sans `state`, PKCE serait sa seule défense contre un retour injecté. Le
		// refus ne repart pas vers l'application, comme celui de league pour un `code_challenge` absent : elle
		// jetterait un retour qui ne porte pas le `state` qu'elle attend.
		if(
			$authorizationRequest->getState() === NULL and
			$eClient['isOfficial']
		) {
			throw OAuthServerException::invalidRequest('state', 'State is required for this client');
		}

		$names = array_map(fn($scope) => $scope->getIdentifier(), $authorizationRequest->getScopes());

		// Un ancien nom (`ApiSetting::SCOPE_NAMES_RENAMED`) ne s'accorde plus : une autorisation neuve demande le
		// nom d'aujourd'hui, et le client qui porte l'ancien le garde au seul renouvellement, jusqu'à ce que l'admin
		// le lui retire. `validateClientScopes()` sert aussi ce renouvellement, le refus se pose donc ici.
		foreach($names as $name) {
			if(array_key_exists($name, ApiSetting::SCOPE_NAMES_RENAMED)) {
				throw OAuthServerException::invalidScope($name, self::getRedirectUri($authorizationRequest));
			}
		}

		// Sans scope, le serveur applique un défaut ou refuse (RFC 6749, 3.3). Un client enregistré seul (RFC 7591) reçoit
		// ceux de son enregistrement, que l'écran montre avant le consentement : l'agent qui l'a enregistré ne connaît
		// pas nos scopes, et sans aucun il serait relié sans rien pouvoir lire. Les autres clients gardent le défaut
		// vide de league.
		if(
			$names === [] and
			$eClient['isDynamic']
		) {
			$names = ApiSetting::getNamesWidest(ClientScopeLib::getScopesByClient($eClient)->getColumn('name'));
			$authorizationRequest->setScopes(array_map(new ScopeRepositoryLib()->getScopeEntityByIdentifier(...), $names));
		}

		// Avant l'écran et non à l'échange du code : la personne ne doit pas autoriser ce que l'échange refuserait.
		// Le refus repart vers l'application comme celui de league, à l'adresse qu'elle a validée, `state` compris.
		ScopeRepositoryLib::validateClientScopes(
			ScopeLib::getNamesWithRead($names),
			$authorizationRequest->getClient()->getIdentifier(),
			self::getRedirectUri($authorizationRequest)
		);

		return $authorizationRequest;

	}

	/**
	 * L'hôte qui recevra le code : le seul fait de la demande que league vérifie, contre les adresses du client.
	 */
	public static function getRedirectHost(AuthorizationRequestInterface $authorizationRequest): string {
		return parse_url(self::getRedirectUriRequested($authorizationRequest), PHP_URL_HOST);
	}

	/**
	 * L'adresse où league renvoie un refus de la demande (`AuthCodeGrant::validateAuthorizationRequest()`), avec le
	 * `state` encodé par league.
	 */
	private static function getRedirectUri(AuthorizationRequestInterface $authorizationRequest): string {

		$state = $authorizationRequest->getState();

		return self::getAuthCodeGrant()->makeRedirectUri(self::getRedirectUriRequested($authorizationRequest), ($state === NULL) ? [] : ['state' => $state]);

	}

	/**
	 * L'adresse de retour que la demande nomme, à défaut l'adresse unique du client, comme league la choisit.
	 */
	private static function getRedirectUriRequested(AuthorizationRequestInterface $authorizationRequest): string {

		$redirectUri = $authorizationRequest->getRedirectUri();

		if($redirectUri === NULL) {
			$redirectUri = $authorizationRequest->getClient()->getRedirectUri();
			$redirectUri = is_array($redirectUri) ? $redirectUri[0] : $redirectUri;
		}

		return $redirectUri;

	}

	public static function getResourceServer(): ResourceServer {

		return new ResourceServer(
			new AccessTokenRepositoryLib(),
			ApiSetting::getPublicKeyPath()
		);

	}

	public static function getRequestFromGlobals(): ServerRequestInterface {

		$psr17Factory = new Psr17Factory();

		return new ServerRequestCreator($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory)->fromGlobals();

	}

	public static function getResponse(): ResponseInterface {

		return new \Nyholm\Psr7\Response();

	}

	/**
	 * Le refus d'une adresse qui a atteint le seuil des refus d'authentification (`\user\ThrottleLib::acceptApi()`),
	 * au format des erreurs OAuth et avec le même code que les routes de l'API, aucun type de RFC 6749 ne le disant.
	 */
	public static function getThrottledResponse(): ResponseInterface {

		return new OAuthServerException('Too many failed authentications from this address, retry later', 0, 'rate_limit_authentication', 429)
			->generateHttpResponse(self::getResponse())
			->withHeader('Retry-After', (string)\user\ThrottleLib::WINDOW_API);

	}

}

/**
 * Rejoue une réponse PSR-7 (générée par league/oauth2-server) via le système d'Action du framework.
 */
class PsrResponseAction extends \Action {

	public function __construct(
		private ResponseInterface $response
	) {
		parent::__construct();
	}

	#[\Override]
	public function run(): void {

		http_response_code($this->response->getStatusCode());

		foreach($this->response->getHeaders() as $name => $values) {
			foreach($values as $value) {
				header($name.': '.$value, FALSE);
			}
		}

		echo (string)$this->response->getBody();

	}

}
?>
