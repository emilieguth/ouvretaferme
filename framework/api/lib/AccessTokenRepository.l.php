<?php
namespace api;

require_once __DIR__.'/../vendor/autoload.php';

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\AccessTokenTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;

class AccessTokenRepositoryLib implements AccessTokenRepositoryInterface {

	private static ?int $pendingReference = NULL;

	private static ?string $pendingName = NULL;

	private static AccessToken $eAccessTokenPendingParent;

	public static function setPendingReference(int $reference): void {
		self::$pendingReference = $reference;
	}

	/**
	 * Le jeton que le renouvellement remplace, vide pour une connexion neuve : le jeton neuf le désigne comme parent
	 * et reprend son origine.
	 */
	public static function setPendingParent(AccessToken $eAccessTokenReplaced): void {
		self::$eAccessTokenPendingParent = $eAccessTokenReplaced;
	}

	public static function setPendingName(?string $name): void {
		self::$pendingName = $name;
	}

	public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, string|null $userIdentifier = NULL): AccessTokenEntityInterface {

		$eAccessToken = new class implements AccessTokenEntityInterface {
			use AccessTokenTrait, EntityTrait, TokenEntityTrait;
		};

		$eAccessToken->setClient($clientEntity);

		foreach($scopes as $eScope) {
			$eAccessToken->addScope($eScope);
		}

		if($userIdentifier !== NULL) {
			$eAccessToken->setUserIdentifier($userIdentifier);
		}

		return $eAccessToken;

	}

	public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void {

		$reference = self::$pendingReference;
		self::$pendingReference = NULL;

		$name = self::$pendingName;
		self::$pendingName = NULL;

		$eAccessTokenParent = self::$eAccessTokenPendingParent ?? new AccessToken();
		self::$eAccessTokenPendingParent = new AccessToken();

		// L'entité de league ne porte que l'identifiant du client, la ligne dit s'il est officiel
		$eClient = ClientLib::getByClientId($accessTokenEntity->getClient()->getIdentifier());

		if($eClient['isOfficial']) {
			$reference = NULL;
		} else if($reference === NULL) {
			throw new \Exception('AccessTokenRepositoryLib::persistNewAccessToken() : no reference (structure) was set before persisting the token');
		}

		// Le nom désigne l'appareil de l'application officielle ou le libellé d'une clé personnelle : une
		// application tierce n'a pas d'écran qui l'affiche
		if(
			$eClient['isOfficial'] === FALSE and
			$eClient['isPersonal'] === FALSE
		) {
			$name = NULL;
		}

		$eUser = \user\UserLib::getById($accessTokenEntity->getUserIdentifier());

		$eAccessToken = new AccessToken([
			'tokenId' => $accessTokenEntity->getIdentifier(),
			'client' => $eClient,
			'user' => $eUser,
			'reference' => $reference,
			'name' => $name,
			'origin' => $eAccessTokenParent->empty() ? new AccessToken() : $eAccessTokenParent->getOrigin(),
			'parent' => $eAccessTokenParent,
			'scopes' => array_map(fn($eScope) => $eScope->getIdentifier(), $accessTokenEntity->getScopes()),
			'expiryDateTime' => $accessTokenEntity->getExpiryDateTime()->format('Y-m-d H:i:s'),
		]);

		AccessToken::model()->insert($eAccessToken);

	}

	public function revokeAccessToken(string $tokenId): void {

		// Une ligne déjà révoquée garde la date de sa révocation, qui ouvre le délai de grâce d'un rejeu : league repasse
		// ici sur le jeton remplacé quand il rend la paire de ce délai, qui glisserait sinon à chaque rejeu
		AccessToken::model()
			->whereTokenId($tokenId)
			->whereRevoked(FALSE)
			->update(AccessTokenLib::getRevokeValues());

	}

	public function isAccessTokenRevoked(string $tokenId): bool {

		$eAccessToken = AccessToken::model()
			->select(AccessToken::getSelection())
			->whereTokenId($tokenId)
			->get();

		return $eAccessToken['revoked'] ?? TRUE;

	}

}
?>
