<?php
namespace api;

require_once __DIR__.'/../vendor/autoload.php';

use League\OAuth2\Server\CryptTrait;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * La révocation d'un jeton par l'application qui le détient (RFC 7009), que league n'implémente pas : sans elle,
 * un appareil déconnecté de l'application garderait une connexion vivante jusqu'à l'expiration de son
 * renouvellement, un mois plus tard.
 */
class RevokeLib {

	/**
	 * Coupe la connexion du jeton, d'accès ou de renouvellement, sans rien dire de ce jeton à qui le présente : un
	 * jeton inconnu, expiré ou déjà révoqué reçoit la même réponse qu'un jeton coupé (RFC 7009, 2.2).
	 */
	public static function revoke(string $clientId, string $token): void {

		if($token === '') {
			throw OAuthServerException::invalidRequest('token');
		}

		$eClient = ClientLib::getByClientId($clientId);

		// Le statut ne compte pas : un client désactivé doit encore pouvoir couper ce qu'il a obtenu. La clé
		// personnelle se révoque depuis la page des clés, qui inscrit le geste au registre de la structure.
		if(
			$eClient->empty() or
			$eClient['isPersonal']
		) {
			throw OAuthServerException::invalidClient(ServerLib::getRequestFromGlobals());
		}

		// Un jeton d'accès est un JWT, en trois parties séparées par un point ; le chiffré d'un renouvellement est en
		// hexadécimal. Le type se reconnaît donc à la forme, et `token_type_hint` n'est pas lu (RFC 7009, 2.1, laisse
		// chercher partout). L'expiration ne se vérifie ni sur l'un ni sur l'autre : un jeton expiré se révoque encore.
		if(str_contains($token, '.')) {
			$eAccessToken = AccessTokenLib::getFromSignedString($token);
		} else {

			$payload = self::decrypt($token);

			// Un code d'autorisation se chiffre avec la même clé : authentique, il n'est pas forgé, et il ne nomme
			// aucun jeton à couper
			if(array_key_exists('auth_code_id', $payload ?? [])) {
				return;
			}

			$eAccessToken = ($payload === NULL) ?
				new AccessToken() :
				AccessTokenLib::getByTokenId($payload['access_token_id']);

		}

		// Ni signé ni chiffré par le serveur, puisqu'aucun jeton n'est jamais effacé : un jeton forgé, dont chaque
		// essai coûte une vérification de signature ou une dérivation de clé, et que l'adresse paie
		if($eAccessToken->empty()) {
			\user\ThrottleLib::failApi();
			return;
		}

		if($eAccessToken['client']->is($eClient) === FALSE) {
			throw OAuthServerException::unauthorizedClient();
		}

		if($eAccessToken['revoked']) {
			return;
		}

		AccessTokenLib::revokeChain($eAccessToken);

	}

	/**
	 * Le contenu d'un chiffré du serveur, renouvellement ou code d'autorisation, NULL pour ce qu'il n'a pas chiffré.
	 */
	private static function decrypt(string $token): ?array {

		// league ne déchiffre un jeton de renouvellement que dans son grant, par cette méthode protégée
		$crypt = new class {

			use CryptTrait;

			public function read(string $encrypted): string {
				return $this->decrypt($encrypted);
			}

		};

		$crypt->setEncryptionKey(ApiSetting::$encryptionKey);

		try {
			return json_decode($crypt->read($token), TRUE);
		} catch(\LogicException) {
			return NULL;
		}

	}

}
?>
