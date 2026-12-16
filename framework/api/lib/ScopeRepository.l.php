<?php
namespace api;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\ScopeTrait;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

class ScopeRepositoryLib implements ScopeRepositoryInterface {

	public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface {

		$eScope = Scope::model()
			->select(Scope::getSelection())
			->whereName($identifier)
			->get();

		if($eScope->empty()) {
			return NULL;
		}

		return new class($eScope['name']) implements ScopeEntityInterface {

			use EntityTrait, ScopeTrait;

			public function __construct(string $name) {
				$this->identifier = $name;
			}

		};

	}

	/**
	 * La route de jeton ne redirige jamais : son refus part sans adresse de retour.
	 */
	public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, string|null $userIdentifier = NULL, ?string $authCodeId = NULL): array {

		// Une application qui écrit relit ce qu'elle écrit, comme une clé personnelle. Le jumeau passe le même
		// contrôle que ce qu'elle a demandé : il n'ajoute jamais un droit hors de ceux du client.
		$names = ScopeLib::getNamesWithRead(array_map(fn(ScopeEntityInterface $scope) => $scope->getIdentifier(), $scopes));

		self::validateClientScopes($names, $clientEntity->getIdentifier(), NULL);

		return array_map($this->getScopeEntityByIdentifier(...), $names);

	}

	/**
	 * Refuse un scope que le client ne porte pas. À l'autorisation, `$redirectUri` porte l'adresse de retour
	 * déjà validée par league, et le refus y repart ; à l'échange du code et au renouvellement, il vaut NULL.
	 *
	 * @param string[] $names
	 */
	public static function validateClientScopes(array $names, string $clientIdentifier, ?string $redirectUri): void {

		$eClient = Client::model()
			->select(['id'])
			->whereClientId($clientIdentifier)
			->get();

		$allowedNames = ClientScopeLib::getScopesByClient($eClient)->getColumn('name');

		foreach($names as $name) {
			if(in_array($name, $allowedNames, TRUE) === FALSE) {
				throw OAuthServerException::invalidScope($name, $redirectUri);
			}
		}

	}

}
?>
