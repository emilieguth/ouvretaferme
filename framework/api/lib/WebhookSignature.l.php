<?php
namespace api;

/**
 * La signature d'un message de webhook au format Standard Webhooks : trois en-têtes, dont un HMAC-SHA256
 * de `id.timestamp.corps`, que le destinataire recalcule avec le secret de son abonnement. Ni réseau ni
 * base : le secret, l'identifiant et l'heure arrivent de l'appelant.
 *
 * Un secret s'écrit `whsec_` suivi de SECRET_SIZE octets en base64. Aucune méthode ne le journalise, et
 * `#[\SensitiveParameter]` le retire de la trace d'une exception.
 *
 * Aucun code du produit n'appelle isSigned() : elle tient l'exemple de signature que la documentation
 * publie (dev\ApiDocLib::updateWebhookSignature()), vérifié par `framework/dev/test/ApiDocWebhook.t.php`.
 */
class WebhookSignatureLib {

	const SECRET_PREFIX = 'whsec_';
	const SECRET_SIZE = 32;

	// Écart admis, en secondes, entre `webhook-timestamp` et l'heure de la vérification, la valeur des deux
	// autres vérifications de signature du dépôt (Lime::REMOTE_LIFETIME et la tolérance des webhooks de Stripe)
	const TOLERANCE = 300;

	/**
	 * Les en-têtes d'un message, ou NULL quand le secret ne se lit pas : rien ne se signe d'une clé qu'on
	 * ne sait pas décoder, et un message sans signature ne part pas.
	 *
	 * Pendant une rotation, `$secretPrevious` ajoute sa signature après un espace, pour que le
	 * destinataire qui n'a pas encore changé de secret vérifie toujours. Illisible, il est ignoré : le
	 * secret courant suffit à signer.
	 */
	public static function getHeaders(string $id, int $timestamp, string $body, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] ?string $secretPrevious = NULL): ?array {

		$key = self::getKey($secret);

		if($key === NULL) {
			return NULL;
		}

		$signatures = [self::sign($id, $timestamp, $body, $key)];

		if($secretPrevious !== NULL) {

			$keyPrevious = self::getKey($secretPrevious);

			if($keyPrevious !== NULL) {
				$signatures[] = self::sign($id, $timestamp, $body, $keyPrevious);
			}

		}

		return [
			'webhook-id' => $id,
			'webhook-timestamp' => (string)$timestamp,
			'webhook-signature' => implode(' ', $signatures),
		];

	}

	/**
	 * Le message reçu porte-t-il la signature de ce secret ? Les en-têtes ont la forme que rend
	 * getHeaders(), noms en minuscules.
	 *
	 * Une seule des signatures séparées par un espace suffit : pendant une rotation, le message en porte
	 * une par secret. `webhook-timestamp` est l'heure de l'envoi et s'écarte d'au plus TOLERANCE secondes
	 * de \Clock::timestamp(), l'horloge qui la pose à l'envoi : sans cette borne, un message capturé se
	 * rejouerait indéfiniment. Un en-tête absent, une heure qui n'est pas l'écriture exacte d'un entier ou
	 * un secret qui ne se lit pas rendent FALSE, sans lever : ce sont les messages qu'un destinataire écarte.
	 */
	public static function isSigned(array $headers, string $body, #[\SensitiveParameter] string $secret): bool {

		$id = $headers['webhook-id'] ?? NULL;
		$timestamp = $headers['webhook-timestamp'] ?? NULL;
		$signatures = $headers['webhook-signature'] ?? NULL;

		if(
			is_string($id) === FALSE or
			is_string($timestamp) === FALSE or
			is_string($signatures) === FALSE
		) {
			return FALSE;
		}

		// L'expéditeur signe le texte de l'en-tête et sign() reçoit l'entier : seule l'écriture exacte de
		// l'entier désigne le même texte, un zéro de tête ou un signe `+` le changeraient
		if((string)(int)$timestamp !== $timestamp) {
			return FALSE;
		}

		if(abs(\Clock::timestamp() - (int)$timestamp) > self::TOLERANCE) {
			return FALSE;
		}

		$key = self::getKey($secret);

		if($key === NULL) {
			return FALSE;
		}

		$expected = self::sign($id, (int)$timestamp, $body, $key);

		foreach(explode(' ', $signatures) as $signature) {

			if(hash_equals($expected, $signature)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Une signature `v1,<base64>` : le HMAC-SHA256 de `id.timestamp.corps` sous la clé décodée, en octets
	 * et non en hexadécimal, comme le format le demande.
	 */
	public static function sign(string $id, int $timestamp, string $body, #[\SensitiveParameter] string $key): string {
		return 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, TRUE));
	}

	/**
	 * Les octets d'un secret, ou NULL. Le décodage est strict : sans lui, base64_decode() saute les
	 * caractères étrangers et rend une clé plus courte que celle qu'on croit employer.
	 */
	private static function getKey(#[\SensitiveParameter] string $secret): ?string {

		if(str_starts_with($secret, self::SECRET_PREFIX) === FALSE) {
			return NULL;
		}

		$key = base64_decode(substr($secret, strlen(self::SECRET_PREFIX)), TRUE);

		return ($key !== FALSE and strlen($key) === self::SECRET_SIZE) ? $key : NULL;

	}

}
?>
