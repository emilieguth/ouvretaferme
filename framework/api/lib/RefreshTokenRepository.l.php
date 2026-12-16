<?php
namespace api;

use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\RefreshTokenTrait;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

class RefreshTokenRepositoryLib implements RefreshTokenRepositoryInterface {

	/**
	 * Le délai, en secondes après la rotation, pendant lequel le rejeu d'un renouvellement rend la paire qui lui a
	 * succédé : le temps qu'une application qui a perdu la réponse, sur un réseau qui coupe, renvoie sa demande.
	 */
	const REPLAY_GRACE = 30;

	private static AccessToken $eAccessTokenReplayed;

	private static RefreshToken $eRefreshTokenGrace;

	/**
	 * Le renouvellement que la rotation a émis, quand `isRefreshTokenRevoked()` vient d'accepter un rejeu dans le délai
	 * de grâce, et vide sinon : `RefreshTokenGrantLib` le rend au lieu d'émettre une paire neuve.
	 */
	public static function getGrace(): RefreshToken {
		return self::$eRefreshTokenGrace ?? new RefreshToken();
	}

	/**
	 * Coupe la lignée du renouvellement rejoué que `isRefreshTokenRevoked()` vient de refuser, s'il y en a un, et
	 * oublie ce rejeu : la statique survit à l'échange dans un processus qui en sert plusieurs.
	 */
	public static function revokeReplayed(): void {

		$eAccessToken = self::$eAccessTokenReplayed ?? new AccessToken();
		self::$eAccessTokenReplayed = new AccessToken();

		if($eAccessToken->notEmpty()) {
			AccessTokenLib::revokeLineage($eAccessToken);
		}

	}

	public function getNewRefreshToken(): ?RefreshTokenEntityInterface {

		return new class implements RefreshTokenEntityInterface {
			use EntityTrait, RefreshTokenTrait;
		};

	}

	public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void {

		$eAccessToken = AccessToken::model()
			->select(AccessToken::getSelection())
			->whereTokenId($refreshTokenEntity->getAccessToken()->getIdentifier())
			->get();

		$eRefreshToken = new RefreshToken([
			'tokenId' => $refreshTokenEntity->getIdentifier(),
			'accessToken' => $eAccessToken,
			'expiryDateTime' => $refreshTokenEntity->getExpiryDateTime()->format('Y-m-d H:i:s'),
		]);

		RefreshToken::model()->insert($eRefreshToken);

	}

	public function revokeRefreshToken(string $tokenId): void {

		RefreshToken::model()->whereTokenId($tokenId)->update(['revoked' => TRUE]);

	}

	public function isRefreshTokenRevoked(string $tokenId): bool {

		self::$eRefreshTokenGrace = new RefreshToken();

		$eRefreshToken = RefreshToken::model()
			->select([
				'revoked',
				'accessToken' => [
					'reference', 'name', 'revoked', 'revokedAt', 'origin',
					'client' => ['isOfficial', 'isConfidential']
				]
			])
			->whereTokenId($tokenId)
			->get();

		if($eRefreshToken->empty()) {
			return TRUE;
		}

		// Un renouvellement déjà tourné qui revient a été copié : l'application légitime ou celui qui l'a pris
		// détient le jeton qui lui a succédé, et rien ne dit lequel des deux le rejoue. Pour un client public, la
		// lignée entière tombe (RFC 9700, 4.14.2). La coupure se fait à la réponse de la route
		// (`/api/oauth/token`), cette méthode n'étant qu'une question posée par league au milieu de l'échange.
		// Sauf dans le délai de grâce : la paire qui lui a succédé n'a pas encore tourné, et l'application qui a perdu la
		// réponse de sa rotation la reçoit à nouveau.
		if(
			$eRefreshToken['revoked'] and
			$eRefreshToken['accessToken']['client']['isConfidential'] === FALSE
		) {

			$eRefreshTokenSuccessor = self::getSuccessorInGrace($eRefreshToken['accessToken']);

			if($eRefreshTokenSuccessor->notEmpty()) {
				self::$eRefreshTokenGrace = $eRefreshTokenSuccessor;
				return FALSE;
			}

			self::$eAccessTokenReplayed = $eRefreshToken['accessToken'];

		}

		// Le jeton d'accès révoqué par le départ d'un membre ou la perte de son rôle emporte le
		// renouvellement : sans ce renvoi, une application garderait l'accès un mois de plus.
		if(
			$eRefreshToken['revoked'] or
			$eRefreshToken['accessToken']['revoked']
		) {
			return TRUE;
		}

		// Relais vers AccessTokenRepositoryLib::persistNewAccessToken(), appelé juste après par league
		// pour le même échange : league ne transmet jamais le jeton d'origine à cette méthode. Le jeton neuf entre
		// dans la lignée de celui qu'il remplace. Le jeton de l'application officielle n'a pas de référence à
		// transmettre.
		AccessTokenRepositoryLib::setPendingParent($eRefreshToken['accessToken']);

		if($eRefreshToken['accessToken']->isOfficial() === FALSE) {
			AccessTokenRepositoryLib::setPendingReference($eRefreshToken['accessToken']['reference']);
		}

		AccessTokenRepositoryLib::setPendingName($eRefreshToken['accessToken']['name']);

		return FALSE;

	}

	/**
	 * Le renouvellement émis par la rotation de ce jeton, s'il a moins de `REPLAY_GRACE` secondes et qu'il n'a pas
	 * encore tourné. La rotation révoque le jeton d'accès remplacé : la date de cette révocation ouvre le délai, et un jeton
	 * d'accès successeur encore vivant dit que son renouvellement n'a pas tourné à son tour, ni été coupé.
	 */
	private static function getSuccessorInGrace(AccessToken $eAccessToken): RefreshToken {

		if(
			$eAccessToken['revokedAt'] === NULL or
			$eAccessToken['revokedAt'] < date('Y-m-d H:i:s', \Clock::shift('-'.self::REPLAY_GRACE.' seconds'))
		) {
			return new RefreshToken();
		}

		$mAccessTokenSuccessor = AccessToken::model()
			->select(['id'])
			->whereParent($eAccessToken)
			->whereRevoked(FALSE);

		return RefreshToken::model()
			->select([
				'tokenId', 'expiryDateTime',
				'accessToken' => ['tokenId', 'expiryDateTime', 'scopes']
			])
			->whereAccessToken('IN', $mAccessTokenSuccessor->getSql())
			->get();

	}

}
?>
