<?php
namespace mail;

/**
 * L'envoi d'un e-mail enregistré par un serveur SMTP, celui que l'installation pose dans `MailSetting::$smtp`.
 * C'est le fournisseur d'une installation qui n'a aucun connecteur : `ProviderLib::getProviders()` le déclare
 * quand le réglage est posé.
 *
 * La connexion est toujours chiffrée et le serveur toujours vérifié : TLS dès la connexion, ou STARTTLS, que le
 * serveur doit annoncer. Aucun réglage ne coupe la vérification du certificat, seule l'autorité qui le signe
 * peut être donnée (`cafile`). Rien ne part sans TLS établi, ni l'identifiant, ni le message.
 *
 * Les valeurs qui entrent dans un en-tête viennent de l'e-mail enregistré, donc de ce qu'une personne a saisi :
 * un retour à la ligne y ajouterait un en-tête ou un destinataire. Elles sont refusées sur la valeur brute,
 * avant l'encodage, qui replie lui-même un sujet long par un retour à la ligne.
 *
 * Seul le refus d'un destinataire lève sous le code 400, que `SendLib::doSend()` tait : il se reproduit à chaque
 * envoi vers la même adresse. Toute autre réponse est une panne ou un réglage faux, qui demande une alerte.
 * Aucun message d'exception ne reprend une commande envoyée ni le texte d'une réponse du serveur.
 *
 * Test : `mail/test/Smtp.t.php`.
 */
class SmtpLib {

	const TIMEOUT = 10;

	/**
	 * Les clés que `MailSetting::$smtp` accepte. Une autre clé est refusée plutôt qu'ignorée : un réglage de
	 * confiance écrit là (`verify_peer`, `allow_self_signed`) ne doit pas laisser croire qu'il s'applique.
	 */
	const SETTINGS = ['host', 'port', 'encryption', 'username', 'password', 'cafile'];

	const STARTTLS = 'starttls';
	const TLS = 'tls';

	// TLS 1.2 ou 1.3, par STARTTLS comme en TLS direct, où le défaut de PHP accepte encore TLS 1.0
	const CRYPTO_METHOD = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;

	public static function send(Email $eEmail): void {

		$eEmail->expects(['fromEmail', 'fromName', 'to', 'bcc', 'replyTo', 'subject', 'text', 'html', 'autoReplied', 'cAttachment']);

		$settings = self::getSettings(MailSetting::$smtp);

		// Le message se bâtit avant la connexion : une valeur refusée ne laisse aucune session ouverte chez le serveur.
		$message = self::getMessage($eEmail);

		$recipients = [$eEmail['to']];

		// La copie cachée n'est qu'un destinataire de l'enveloppe, aucun en-tête ne la nomme
		if($eEmail['bcc'] !== NULL) {
			$recipients[] = $eEmail['bcc'];
		}

		$socket = self::connect($settings);

		try {

			self::expect($socket, 220, 'greeting');

			$domain = self::getDomain($eEmail['fromEmail']);
			$capabilities = self::hello($socket, $domain);

			if($settings['encryption'] === self::STARTTLS) {

				if(in_array('STARTTLS', $capabilities, TRUE) === FALSE) {
					throw new \Exception('SMTP server does not offer STARTTLS');
				}

				self::command($socket, 'STARTTLS', 220, 'starttls');

				// Ce qui suit le 220 avant la négociation aurait été glissé en clair, et serait lu ensuite comme une réponse chiffrée (RFC 3207, CVE-2011-0411)
				if(stream_get_meta_data($socket)['unread_bytes'] > 0) {
					throw new \Exception('SMTP server sent data before TLS negotiation');
				}

				if(@stream_socket_enable_crypto($socket, TRUE, self::CRYPTO_METHOD) !== TRUE) {
					throw new \Exception('SMTP TLS negotiation failed');
				}

				// Ce que le serveur annonçait en clair ne vaut plus une fois le canal chiffré (RFC 3207)
				$capabilities = self::hello($socket, $domain);

			}

			if(isset(stream_get_meta_data($socket)['crypto']) === FALSE) {
				throw new \Exception('SMTP connection is not encrypted');
			}

			if($settings['username'] !== NULL) {
				self::command($socket, 'AUTH PLAIN '.base64_encode("\0".$settings['username']."\0".$settings['password']), 235, 'authentication');
			}

			self::command($socket, 'MAIL FROM:<'.$eEmail['fromEmail'].'>', 250, 'sender');

			foreach($recipients as $recipient) {
				self::command($socket, 'RCPT TO:<'.$recipient.'>', [250, 251], 'recipient', refused: 400);
			}

			self::command($socket, 'DATA', 354, 'data');

			// Une ligne qui commence par un point se double, la ligne d'un point seul terminant le message (RFC 5321, 4.5.2)
			self::write($socket, preg_replace('/^\./m', '..', $message)."\r\n.");
			self::expect($socket, 250, 'message');

			// Le serveur a pris le message à son 250 : une connexion perdue au QUIT ne doit pas le faire renvoyer
			@fwrite($socket, "QUIT\r\n");

		} finally {
			fclose($socket);
		}

	}

	/**
	 * Le réglage, refusé quand une clé n'est pas connue ou qu'une valeur manque.
	 *
	 * @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, cafile: ?string}
	 */
	public static function getSettings(?array $smtp): array {

		if($smtp === NULL) {
			throw new \Exception('No SMTP server set');
		}

		$unknown = array_diff(array_keys($smtp), self::SETTINGS);

		if($unknown !== []) {
			throw new \Exception('SMTP setting \''.first($unknown).'\' is not accepted');
		}

		$settings = $smtp + ['username' => NULL, 'password' => NULL, 'cafile' => NULL];

		if($settings['password'] instanceof \Closure) {
			$settings['password'] = $settings['password']();
		}

		if(
			is_string($settings['host'] ?? NULL) === FALSE or $settings['host'] === '' or
			is_int($settings['port'] ?? NULL) === FALSE or
			in_array($settings['encryption'] ?? NULL, [self::STARTTLS, self::TLS], TRUE) === FALSE or
			($settings['username'] === NULL) !== ($settings['password'] === NULL)
		) {
			throw new \Exception('SMTP setting is incomplete');
		}

		return $settings;

	}

	/**
	 * Les en-têtes et le corps du message, tels qu'ils partent après `DATA`.
	 */
	public static function getMessage(Email $eEmail): string {

		foreach(['fromEmail', 'to', 'bcc', 'replyTo'] as $property) {

			if($eEmail[$property] !== NULL and preg_match('/[\r\n\0<>]/', $eEmail[$property]) === 1) {
				throw new \Exception('SMTP address '.$property.' of mail #'.$eEmail['id'].' is refused');
			}

		}

		foreach(['fromName', 'subject'] as $property) {

			if(preg_match('/[\r\n\0]/', $eEmail[$property]) === 1) {
				throw new \Exception('SMTP header '.$property.' of mail #'.$eEmail['id'].' is refused');
			}

		}

		$attachments = [];

		foreach($eEmail['cAttachment'] as $eAttachment) {

			// Le nom part encodé dans le Content-Disposition, le type tel quel dans le Content-Type de la pièce
			if(preg_match('/[\r\n\0]/', $eAttachment['type']) === 1) {
				throw new \Exception('SMTP attachment type of mail #'.$eEmail['id'].' is refused');
			}

			$attachments[] = [
				'name' => $eAttachment['name'],
				'type' => $eAttachment['type'],
				'content' => $eAttachment['content'],
			];

		}

		[$contentType, $body] = \main\MailLib::getMessage($eEmail['text'], $eEmail['html'], $attachments);

		$headers = [
			'From' => \main\MailLib::getFromHeader($eEmail['fromName'], $eEmail['fromEmail']),
			'To' => $eEmail['to'],
			'Subject' => mb_encode_mimeheader($eEmail['subject']),
			'Date' => \Clock::format('r'),
			'Message-ID' => '<'.bin2hex(random_bytes(16)).'@'.self::getDomain($eEmail['fromEmail']).'>',
			'MIME-Version' => '1.0',
			'Content-Type' => $contentType,
		];

		if($eEmail['replyTo'] !== NULL) {
			$headers['Reply-To'] = $eEmail['replyTo'];
		}

		if($eEmail['autoReplied']) {
			$headers['Auto-Submitted'] = 'auto-replied';
		}

		$lines = [];

		foreach($headers as $name => $value) {
			$lines[] = $name.': '.$value;
		}

		return implode("\r\n", $lines)."\r\n\r\n".$body;

	}

	/**
	 * @return resource
	 */
	private static function connect(array $settings) {

		// `SendLib::doSend()` ne l'appelle pas sur une instance coupée : la garde tient pour tout autre appelant.
		if(\main\MainSetting::isCutOff()) {
			throw new \Exception('The instance is cut off, no mail is sent to the SMTP server');
		}

		$ssl = [
			'peer_name' => $settings['host'],
			'verify_peer' => TRUE,
			'verify_peer_name' => TRUE,
			'allow_self_signed' => FALSE,
			'crypto_method' => self::CRYPTO_METHOD,
		];

		if($settings['cafile'] !== NULL) {
			$ssl['cafile'] = $settings['cafile'];
		}

		$scheme = match($settings['encryption']) {
			self::TLS => 'tls',
			self::STARTTLS => 'tcp',
		};

		$socket = @stream_socket_client($scheme.'://'.$settings['host'].':'.$settings['port'], $errorCode, $errorMessage, self::TIMEOUT, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => $ssl]));

		if($socket === FALSE) {
			throw new \Exception('SMTP connection to '.$settings['host'].':'.$settings['port'].' failed ('.$errorCode.')');
		}

		stream_set_timeout($socket, self::TIMEOUT);

		return $socket;

	}

	/**
	 * Les extensions que le serveur annonce, en majuscules, sans leurs paramètres.
	 *
	 * @return string[]
	 */
	private static function hello($socket, string $domain): array {

		self::write($socket, 'EHLO '.$domain);

		[, $lines] = self::read($socket);

		if(self::getCode($lines) !== 250) {
			throw new \Exception('SMTP hello refused ('.self::getCode($lines).')');
		}

		return array_map(fn(string $line) => strtoupper(explode(' ', substr($line, 4))[0]), array_slice($lines, 1));

	}

	/**
	 * Envoie une commande et rend le code de la réponse. Une réponse permanente (5xx) lève sous `$refused` quand
	 * il est donné, toute autre réponse inattendue sous le code 0.
	 */
	private static function command($socket, string $command, int|array $expected, string $step, ?int $refused = NULL): int {

		self::write($socket, $command);

		return self::expect($socket, $expected, $step, $refused);

	}

	private static function expect($socket, int|array $expected, string $step, ?int $refused = NULL): int {

		[$code] = self::read($socket);

		if(in_array($code, (array)$expected, TRUE) === FALSE) {
			throw new \Exception('SMTP '.$step.' refused ('.$code.')', ($refused !== NULL and $code >= 500) ? $refused : 0);
		}

		return $code;

	}

	/**
	 * Une réponse, sur une ou plusieurs lignes (`250-…` jusqu'à `250 …`).
	 *
	 * @return array{0: int, 1: string[]}
	 */
	private static function read($socket): array {

		$lines = [];

		do {

			$line = fgets($socket, 1024);

			if($line === FALSE) {
				throw new \Exception('SMTP connection lost');
			}

			$line = rtrim($line, "\r\n");
			$lines[] = $line;

		} while(strlen($line) > 3 and $line[3] === '-');

		return [self::getCode($lines), $lines];

	}

	private static function getCode(array $lines): int {
		return (int)substr(last($lines), 0, 3);
	}

	/**
	 * Un flux chiffré n'écrit qu'une partie d'un long message à chaque appel : le reste se renvoie jusqu'au bout.
	 */
	private static function write($socket, string $data): void {

		$data .= "\r\n";

		while($data !== '') {

			$written = fwrite($socket, $data);

			if($written === FALSE or $written === 0) {
				throw new \Exception('SMTP connection lost');
			}

			$data = substr($data, $written);

		}

	}

	private static function getDomain(string $email): string {
		return substr(strrchr($email, '@'), 1);
	}

}
?>
