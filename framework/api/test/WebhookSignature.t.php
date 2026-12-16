<?php
namespace api;

/**
 * La signature d'un message de webhook (api\WebhookSignatureLib), sans réseau ni base : le vecteur publié
 * par Standard Webhooks, le secret qui ne se lit pas et ne signe rien, la rotation, et la vérification
 * d'un message reçu sous une horloge figée.
 *
 * Lancement : dev/test package=api file=WebhookSignature
 */
class WebhookSignatureTest extends \Test {

	const ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
	const TIMESTAMP = 1614265330;
	const BODY = '{"test": 2432232314}';

	/**
	 * Le vecteur de la spécification : sa clé fait 24 octets, que getHeaders() refuse, donc il ne
	 * s'éprouve que par sign().
	 */
	public function testSignMatchesThePublishedVector(): void {

		$key = base64_decode('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', TRUE);

		$this->assertEquals('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=', WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key));
		$this->assertDiffer(WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key), WebhookSignatureLib::sign(self::ID, self::TIMESTAMP + 1, self::BODY, $key), 'l\'heure entre dans la signature');
		$this->assertDiffer(WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key), WebhookSignatureLib::sign('msg_autre', self::TIMESTAMP, self::BODY, $key), 'l\'identifiant entre dans la signature');

	}

	public function testHeadersSignWithTheDecodedSecret(): void {

		$key = str_repeat("\x01\xfe", 16);

		$headers = WebhookSignatureLib::getHeaders(self::ID, self::TIMESTAMP, self::BODY, self::getSecret($key));

		$this->assertEquals(
			[
				'webhook-id' => self::ID,
				'webhook-timestamp' => '1614265330',
				'webhook-signature' => WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key),
			],
			$headers,
			'la clé est les 32 octets décodés, pas le texte du secret'
		);

	}

	public function testUnreadableSecretSignsNothing(): void {

		$unreadable = [
			'31 octets' => self::getSecret(str_repeat('a', 31)),
			'33 octets' => self::getSecret(str_repeat('a', 33)),
			'sans préfixe' => base64_encode(str_repeat('a', 32)),
			'vide' => '',
			'préfixe seul' => WebhookSignatureLib::SECRET_PREFIX,
			// Décodé sans rigueur, le `!` serait sauté et la clé ferait 32 octets
			'base64 non strict' => WebhookSignatureLib::SECRET_PREFIX.'!'.base64_encode(str_repeat('a', 32)),
			'hors base64' => WebhookSignatureLib::SECRET_PREFIX.'AAAA!!',
		];

		foreach($unreadable as $case => $secret) {
			$this->assertEquals(NULL, WebhookSignatureLib::getHeaders(self::ID, self::TIMESTAMP, self::BODY, $secret), $case);
		}

	}

	public function testRotationAddsThePreviousSignature(): void {

		$key = str_repeat("\x02", 32);
		$keyPrevious = str_repeat("\x03", 32);

		$headers = WebhookSignatureLib::getHeaders(self::ID, self::TIMESTAMP, self::BODY, self::getSecret($key), self::getSecret($keyPrevious));

		$this->assertEquals(
			WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key).' '.WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $keyPrevious),
			$headers['webhook-signature'],
			'le secret courant d\'abord, l\'ancien ensuite, chacun sous sa clé décodée'
		);

		$headers = WebhookSignatureLib::getHeaders(self::ID, self::TIMESTAMP, self::BODY, self::getSecret($key), 'whsec_illisible');

		$this->assertEquals(WebhookSignatureLib::sign(self::ID, self::TIMESTAMP, self::BODY, $key), $headers['webhook-signature'], 'un ancien secret illisible est ignoré');

		$this->assertEquals(NULL, WebhookSignatureLib::getHeaders(self::ID, self::TIMESTAMP, self::BODY, 'whsec_illisible', self::getSecret($keyPrevious)), 'l\'ancien secret ne signe pas à la place du courant');

	}

	public function testIsSignedAcceptsTheHeadersItSigned(): void {

		$this->setClock('2026-11-23 10:00:00');

		$secret = self::getSecret(str_repeat("\x04", 32));
		$headers = WebhookSignatureLib::getHeaders(self::ID, \Clock::timestamp(), self::BODY, $secret);

		$this->assertTrue(WebhookSignatureLib::isSigned($headers, self::BODY, $secret));

	}

	public function testIsSignedRefusesAnotherMessage(): void {

		$this->setClock('2026-11-23 10:00:00');

		$secret = self::getSecret(str_repeat("\x04", 32));
		$headers = WebhookSignatureLib::getHeaders(self::ID, \Clock::timestamp(), self::BODY, $secret);

		$this->assertFalse(WebhookSignatureLib::isSigned($headers, self::BODY, self::getSecret(str_repeat("\x05", 32))), 'autre secret');
		$this->assertFalse(WebhookSignatureLib::isSigned($headers, '{"test": 2432232315}', $secret), 'autre corps');
		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-id' => 'msg_autre'] + $headers, self::BODY, $secret), 'autre identifiant');
		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-timestamp' => (string)(\Clock::timestamp() + 1)] + $headers, self::BODY, $secret), 'autre heure, dans la tolérance');

	}

	public function testIsSignedRefusesIncompleteHeaders(): void {

		$this->setClock('2026-11-23 10:00:00');

		$timestamp = \Clock::timestamp();
		$secret = self::getSecret(str_repeat("\x04", 32));
		$headers = WebhookSignatureLib::getHeaders(self::ID, $timestamp, self::BODY, $secret);

		foreach(['webhook-id', 'webhook-timestamp', 'webhook-signature'] as $name) {

			$headersMissing = $headers;
			unset($headersMissing[$name]);

			$this->assertFalse(WebhookSignatureLib::isSigned($headersMissing, self::BODY, $secret), $name.' absent');

		}

	}

	public function testIsSignedRequiresTheExactWritingOfTheTimestamp(): void {

		$this->setClock('2026-11-23 10:00:00');

		$timestamp = \Clock::timestamp();
		$secret = self::getSecret(str_repeat("\x04", 32));
		$headers = WebhookSignatureLib::getHeaders(self::ID, $timestamp, self::BODY, $secret);

		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-timestamp' => $timestamp] + $headers, self::BODY, $secret), 'heure en entier PHP plutôt qu\'en texte d\'en-tête');

		// Chacune se lit comme la même heure par (int), donc la signature calculée sur l'entier serait juste
		$timestampsUnwritten = [
			'zéro de tête' => '0'.$timestamp,
			'signe +' => '+'.$timestamp,
			'espace de tête' => ' '.$timestamp,
			'décimale' => $timestamp.'.0',
			'suffixe' => $timestamp.'s',
		];

		foreach($timestampsUnwritten as $case => $timestampUnwritten) {
			$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-timestamp' => $timestampUnwritten] + $headers, self::BODY, $secret), $case);
		}

		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-timestamp' => ''] + $headers, self::BODY, $secret), 'heure vide');

	}

	public function testIsSignedBoundsTheTimestamp(): void {

		$this->setClock('2026-11-23 10:00:00');

		$now = \Clock::timestamp();
		$secret = self::getSecret(str_repeat("\x04", 32));

		$cases = [
			'à la limite, dans le passé' => [$now - WebhookSignatureLib::TOLERANCE, TRUE],
			'à la limite, dans le futur' => [$now + WebhookSignatureLib::TOLERANCE, TRUE],
			'une seconde de trop, dans le passé' => [$now - WebhookSignatureLib::TOLERANCE - 1, FALSE],
			'une seconde de trop, dans le futur' => [$now + WebhookSignatureLib::TOLERANCE + 1, FALSE],
			'la veille' => [$now - 86400, FALSE],
		];

		foreach($cases as $case => [$timestamp, $expected]) {

			$headers = WebhookSignatureLib::getHeaders(self::ID, $timestamp, self::BODY, $secret);

			$this->assertEquals($expected, WebhookSignatureLib::isSigned($headers, self::BODY, $secret), $case);

		}

	}

	public function testIsSignedRefusesAnUnreadableSecret(): void {

		$this->setClock('2026-11-23 10:00:00');

		$timestamp = \Clock::timestamp();

		// Signé par le texte même du secret : une vérification qui sauterait le décodage le prendrait pour juste
		$unreadable = [
			'31 octets' => self::getSecret(str_repeat('a', 31)),
			'sans préfixe' => base64_encode(str_repeat('a', 32)),
			'vide' => '',
			'base64 non strict' => WebhookSignatureLib::SECRET_PREFIX.'!'.base64_encode(str_repeat('a', 32)),
		];

		foreach($unreadable as $case => $secret) {

			$headers = [
				'webhook-id' => self::ID,
				'webhook-timestamp' => (string)$timestamp,
				'webhook-signature' => WebhookSignatureLib::sign(self::ID, $timestamp, self::BODY, $secret),
			];

			$this->assertFalse(WebhookSignatureLib::isSigned($headers, self::BODY, $secret), $case);

		}

		$secret = self::getSecret(str_repeat("\x04", 32));

		$headers = [
			'webhook-id' => self::ID,
			'webhook-timestamp' => (string)$timestamp,
			'webhook-signature' => WebhookSignatureLib::sign(self::ID, $timestamp, self::BODY, $secret),
		];

		$this->assertFalse(WebhookSignatureLib::isSigned($headers, self::BODY, $secret), 'la clé est les octets décodés, pas le texte du secret');

	}

	public function testIsSignedRequiresTheVersion(): void {

		$this->setClock('2026-11-23 10:00:00');

		$secret = self::getSecret(str_repeat("\x04", 32));
		$headers = WebhookSignatureLib::getHeaders(self::ID, \Clock::timestamp(), self::BODY, $secret);
		$hash = substr($headers['webhook-signature'], strlen('v1,'));

		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-signature' => $hash] + $headers, self::BODY, $secret), 'sans version');
		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-signature' => 'v2,'.$hash] + $headers, self::BODY, $secret), 'autre version');

	}

	public function testIsSignedAcceptsAnyOfTheSignatures(): void {

		$this->setClock('2026-11-23 10:00:00');

		$timestamp = \Clock::timestamp();
		$secret = self::getSecret(str_repeat("\x04", 32));
		$secretPrevious = self::getSecret(str_repeat("\x05", 32));

		$headers = WebhookSignatureLib::getHeaders(self::ID, $timestamp, self::BODY, $secret, $secretPrevious);

		$this->assertTrue(WebhookSignatureLib::isSigned($headers, self::BODY, $secret), 'le secret courant, première signature');
		$this->assertTrue(WebhookSignatureLib::isSigned($headers, self::BODY, $secretPrevious), 'l\'ancien secret, seconde signature');
		$this->assertFalse(WebhookSignatureLib::isSigned($headers, self::BODY, self::getSecret(str_repeat("\x06", 32))), 'un troisième secret');

		$signature = WebhookSignatureLib::sign(self::ID, $timestamp, self::BODY, str_repeat("\x04", 32));
		$signatureOther = WebhookSignatureLib::sign(self::ID, $timestamp, self::BODY, str_repeat("\x06", 32));

		$writings = [
			'la seconde seule juste' => $signatureOther.' '.$signature,
			'plusieurs espaces' => $signatureOther.'   '.$signature,
			'espaces autour' => ' '.$signature.' ',
		];

		foreach($writings as $case => $writing) {
			$this->assertTrue(WebhookSignatureLib::isSigned(['webhook-signature' => $writing] + $headers, self::BODY, $secret), $case);
		}

		$this->assertFalse(WebhookSignatureLib::isSigned(['webhook-signature' => $signatureOther.' '.$signatureOther] + $headers, self::BODY, $secret), 'aucune juste');

	}

	private static function getSecret(string $key): string {
		return WebhookSignatureLib::SECRET_PREFIX.base64_encode($key);
	}

}
?>
