<?php
namespace api;

require_once __DIR__.'/../vendor/autoload.php';

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Grant\RefreshTokenGrant;

/**
 * Le renouvellement de league émet toujours une paire neuve. Pendant le délai de grâce d'un rejeu
 * (`RefreshTokenRepositoryLib::isRefreshTokenRevoked()`), celui-ci rend la paire que la rotation a déjà émise,
 * recalculée d'après ses lignes : même identifiant, même échéance, même portée. Rien ne s'écrit, la paire existe.
 * Seuls les octets changent, la signature datant le jeton d'accès et le chiffrement du renouvellement tirant un
 * vecteur au hasard.
 */
class RefreshTokenGrantLib extends RefreshTokenGrant {

	#[\Override]
	protected function issueAccessToken(\DateInterval $accessTokenTTL, ClientEntityInterface $client, string|null $userIdentifier, array $scopes = []): AccessTokenEntityInterface {

		$eRefreshToken = RefreshTokenRepositoryLib::getGrace();

		if($eRefreshToken->empty()) {
			return parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
		}

		$eAccessToken = $eRefreshToken['accessToken'];

		$scopesIssued = array_map(fn(string $scope) => $this->scopeRepository->getScopeEntityByIdentifier($scope), $eAccessToken['scopes']);

		$accessToken = $this->accessTokenRepository->getNewToken($client, $scopesIssued, $userIdentifier);
		$accessToken->setIdentifier($eAccessToken['tokenId']);
		$accessToken->setExpiryDateTime(new \DateTimeImmutable($eAccessToken['expiryDateTime']));
		$accessToken->setPrivateKey($this->privateKey);

		return $accessToken;

	}

	#[\Override]
	protected function issueRefreshToken(AccessTokenEntityInterface $accessToken): ?RefreshTokenEntityInterface {

		$eRefreshToken = RefreshTokenRepositoryLib::getGrace();

		if($eRefreshToken->empty()) {
			return parent::issueRefreshToken($accessToken);
		}

		$refreshToken = $this->refreshTokenRepository->getNewRefreshToken();
		$refreshToken->setIdentifier($eRefreshToken['tokenId']);
		$refreshToken->setExpiryDateTime(new \DateTimeImmutable($eRefreshToken['expiryDateTime']));
		$refreshToken->setAccessToken($accessToken);

		return $refreshToken;

	}

}
?>
