<?php
namespace mail;

/**
 * L'envoi par SMTP (`SmtpLib`), contre un serveur de test lancé sur la machine.
 *
 * Ce qui s'y prouve :
 *
 * 1. un e-mail part sous STARTTLS ou sous TLS dès la connexion, l'identifiant n'étant donné qu'une fois le
 *    canal chiffré, la copie cachée n'étant qu'un destinataire de l'enveloppe ;
 * 2. rien ne part sans TLS : un serveur qui n'annonce pas STARTTLS, dont le certificat n'est signé par aucune
 *    autorité admise, sous STARTTLS comme en TLS direct, ou qui glisse une réponse en clair derrière son accord
 *    à STARTTLS, ne reçoit ni l'identifiant ni le message ;
 * 3. seul un destinataire refusé lève sous le code 400, qu'aucune alerte ne suit ; un identifiant refusé lève
 *    sous un autre code, sans que le message reprenne l'identifiant ;
 * 4. un retour à la ligne dans une valeur d'en-tête est refusé sur la valeur brute, et un sujet long, que
 *    l'encodage replie, passe ;
 * 5. un réglage inconnu, dont un réglage qui couperait la vérification du certificat, est refusé.
 *
 * Le serveur est un processus PHP lancé sans shell, par `proc_open()` en tableau, sur 127.0.0.1 et un port que le
 * système choisit, arrêté par `proc_terminate()` en sortie. L'autorité et la clé du serveur sont générées au
 * lancement, dans le dossier temporaire de la machine, et effacées à la fin : aucune clé n'entre dans le dépôt.
 * Aucun e-mail ne s'écrit en base.
 *
 * Lancement : dev/test package=mail file=Smtp
 */
class SmtpTest extends \Test {

	const USERNAME = 'zzsmtp';
	const PASSWORD = 'zz-secret-de-test';

	/**
	 * Le serveur de test. Il annonce son port sur sa première ligne, tient une seule connexion, puis écrit en
	 * json chaque commande reçue (avec l'état du chiffrement à ce moment) et le message reçu après DATA.
	 * Les scénarios : `starttls`, `tls` (chiffré dès la connexion), `plain` (sans STARTTLS), `inject` (une réponse
	 * glissée en clair derrière l'accord à STARTTLS), `rcpt` (destinataire refusé), `auth` (identifiant refusé).
	 */
	const SERVER = <<<'PHP'
[, $scenario, $cert, $key] = $argv;
$context = stream_context_create(['ssl' => ['local_cert' => $cert, 'local_pk' => $key]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
echo explode(':', stream_socket_get_name($server, FALSE))[1]."\n";
$commands = [];
$data = NULL;
$finish = function() use (&$commands, &$data) {
	echo json_encode(['commands' => $commands, 'data' => $data])."\n";
	exit;
};
$client = @stream_socket_accept($server, 10);
if($client === FALSE) {
	$finish();
}
stream_set_timeout($client, 10);
$tls = FALSE;
if($scenario === 'tls') {
	if(@stream_socket_enable_crypto($client, TRUE, STREAM_CRYPTO_METHOD_TLS_SERVER) !== TRUE) {
		$finish();
	}
	$tls = TRUE;
}
fwrite($client, "220 test\r\n");
while(($line = fgets($client)) !== FALSE) {
	$line = rtrim($line, "\r\n");
	$commands[] = ['tls' => $tls, 'line' => $line];
	$verb = strtoupper(explode(' ', $line)[0]);
	if($verb === 'EHLO') {
		fwrite($client, ($scenario !== 'plain' and $tls === FALSE) ? "250-test\r\n250-STARTTLS\r\n250 AUTH PLAIN\r\n" : "250-test\r\n250 AUTH PLAIN\r\n");
	} else if($verb === 'STARTTLS') {
		fwrite($client, ($scenario === 'inject') ? "220 go\r\n250 injected\r\n" : "220 go\r\n");
		if(@stream_socket_enable_crypto($client, TRUE, STREAM_CRYPTO_METHOD_TLS_SERVER) !== TRUE) {
			$finish();
		}
		$tls = TRUE;
	} else if($verb === 'AUTH') {
		fwrite($client, ($scenario === 'auth') ? "535 5.7.8 refused\r\n" : "235 ok\r\n");
	} else if(str_starts_with($line, 'MAIL FROM:')) {
		fwrite($client, "250 ok\r\n");
	} else if(str_starts_with($line, 'RCPT TO:')) {
		fwrite($client, ($scenario === 'rcpt') ? "550 5.1.1 unknown\r\n" : "250 ok\r\n");
	} else if($verb === 'DATA') {
		fwrite($client, "354 go\r\n");
		$data = '';
		while(($dataLine = fgets($client)) !== FALSE and $dataLine !== ".\r\n") {
			$data .= $dataLine;
		}
		fwrite($client, "250 queued\r\n");
	} else if($verb === 'QUIT') {
		fwrite($client, "221 bye\r\n");
		break;
	} else {
		fwrite($client, "500 unknown\r\n");
	}
}
$finish();
PHP;

	private string $directory;
	private ?array $smtp = NULL;

	public function init(): void {

		$this->directory = sys_get_temp_dir().'/otf-smtp-test-'.bin2hex(random_bytes(8));
		mkdir($this->directory, 0700);

		$config = $this->directory.'/openssl.cnf';
		file_put_contents($config, implode("\n", [
			'[req]',
			'distinguished_name = dn',
			'[dn]',
			'[authority]',
			'basicConstraints = critical,CA:TRUE',
			'keyUsage = critical,keyCertSign,cRLSign',
			'[server]',
			'basicConstraints = CA:FALSE',
			'subjectAltName = IP:127.0.0.1',
		])."\n");

		$options = ['config' => $config, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];

		$authorityKey = openssl_pkey_new($options);
		$authorityCsr = openssl_csr_new(['commonName' => 'Autorite de test'], $authorityKey, $options);
		$authority = openssl_csr_sign($authorityCsr, NULL, $authorityKey, 1, $options + ['x509_extensions' => 'authority'], 1);

		$serverKey = openssl_pkey_new($options);
		$serverCsr = openssl_csr_new(['commonName' => '127.0.0.1'], $serverKey, $options);
		$server = openssl_csr_sign($serverCsr, $authority, $authorityKey, 1, $options + ['x509_extensions' => 'server'], 2);

		openssl_x509_export_to_file($authority, $this->directory.'/authority.pem');
		openssl_x509_export_to_file($server, $this->directory.'/server.pem');
		openssl_pkey_export_to_file($serverKey, $this->directory.'/server.key', NULL, $options);

	}

	public function setUp(): void {
		$this->smtp = MailSetting::$smtp;
	}

	public function tearDown(): void {
		MailSetting::$smtp = $this->smtp;
	}

	public function testSendThroughStartTls(): void {

		$eEmail = $this->getEmail([
			'bcc' => 'zzcopie@example.org',
			'replyTo' => 'zzreponse@example.org',
			'autoReplied' => TRUE,
			'cAttachment' => new \Collection([new Attachment(['name' => 'facture.pdf', 'type' => 'application/pdf', 'content' => '%PDF-test'])]),
		]);

		[$error, $received] = $this->send('starttls', $eEmail);

		$this->assertEquals(NULL, $error, 'l\'e-mail part');

		$lines = array_column($received['commands'], 'line');
		$auth = array_find($received['commands'], fn(array $command) => str_starts_with($command['line'], 'AUTH '));

		$this->assertEquals(['EHLO example.org', 'STARTTLS', 'EHLO example.org'], array_slice($lines, 0, 3), 'STARTTLS d\'abord, puis un nouvel EHLO');
		$this->assertTrue($auth['tls'], 'l\'identifiant n\'est donné que sous TLS');
		$this->assertEquals("\0".self::USERNAME."\0".self::PASSWORD, base64_decode(substr($auth['line'], strlen('AUTH PLAIN '))));
		$this->assertEquals(['MAIL FROM:<ne-pas-repondre@example.org>', 'RCPT TO:<zzdestinataire@example.org>', 'RCPT TO:<zzcopie@example.org>', 'DATA', 'QUIT'], array_slice($lines, 4));

		$headers = $this->getHeaders($received['data']);

		$this->assertEquals('zzdestinataire@example.org', $headers['To']);
		$this->assertEquals('zzreponse@example.org', $headers['Reply-To']);
		$this->assertEquals('auto-replied', $headers['Auto-Submitted']);
		$this->assertEquals('Facture de novembre', mb_decode_mimeheader($headers['Subject']));
		$this->assertFalse(array_key_exists('Bcc', $headers), 'la copie cachée n\'est nommée par aucun en-tête');
		$this->assertTrue(str_contains($received['data'], base64_encode('%PDF-test')), 'la pièce jointe part');

	}

	public function testSendThroughImplicitTls(): void {

		[$error, $received] = $this->send('tls', $this->getEmail());

		$this->assertEquals(NULL, $error, 'l\'e-mail part');
		$this->assertEquals([TRUE], array_values(array_unique(array_column($received['commands'], 'tls'))), 'chaque commande passe sous TLS');

	}

	public function testNothingIsSentWithoutStartTls(): void {

		[$error, $received] = $this->send('plain', $this->getEmail());

		$this->assertException($error, 'SMTP server does not offer STARTTLS');
		$this->assertEquals(['EHLO example.org'], array_column($received['commands'], 'line'), 'ni identifiant ni message en clair');

	}

	public function testAnUntrustedCertificateIsRefused(): void {

		[$error, $received] = $this->send('tls', $this->getEmail(), cafile: FALSE);

		$this->assertTrue($error instanceof \Exception, 'un certificat qu\'aucune autorité admise ne signe arrête l\'envoi');
		$this->assertTrue($error->getCode() !== 400, 'une connexion refusée demande une alerte');
		$this->assertEquals([], $received['commands'], 'le serveur ne reçoit aucune commande');

		[$error, $received] = $this->send('starttls', $this->getEmail(), cafile: FALSE);

		$this->assertEquals(['SMTP TLS negotiation failed', 0], [$error?->getMessage(), $error?->getCode()], 'sous STARTTLS aussi, le certificat arrête l\'envoi');
		$this->assertEquals(['EHLO example.org', 'STARTTLS'], array_column($received['commands'], 'line'), 'ni identifiant ni message');

	}

	public function testAResponseSlippedBeforeTlsIsRefused(): void {

		[$error, $received] = $this->send('inject', $this->getEmail());

		$this->assertEquals(['SMTP server sent data before TLS negotiation', 0], [$error?->getMessage(), $error?->getCode()], 'une réponse en clair derrière le 220 arrête l\'envoi');
		$this->assertEquals(['EHLO example.org', 'STARTTLS'], array_column($received['commands'], 'line'), 'ni identifiant ni message');

	}

	public function testARefusedRecipientIsNotAnAlert(): void {

		[$error, $received] = $this->send('rcpt', $this->getEmail());

		$this->assertEquals(['SMTP recipient refused (550)', 400], [$error?->getMessage(), $error?->getCode()], 'un destinataire refusé lève sous 400');
		$this->assertEquals(NULL, $received['data'], 'le message ne part pas');

	}

	public function testARefusedAuthenticationIsAnAlert(): void {

		[$error] = $this->send('auth', $this->getEmail());

		$this->assertEquals(['SMTP authentication refused (535)', 0], [$error?->getMessage(), $error?->getCode()], 'un identifiant refusé demande une alerte');
		$this->assertFalse(str_contains($error->getMessage(), base64_encode("\0".self::USERNAME."\0".self::PASSWORD)), 'le message ne reprend pas l\'identifiant');

	}

	public function testALineBreakInAHeaderIsRefused(): void {

		$cases = [
			'subject' => "Facture\r\nBcc: zzcible@example.org",
			'fromName' => "Ferme\nBcc: zzcible@example.org",
			'to' => "zzdestinataire@example.org\r\nBcc: zzcible@example.org",
			'bcc' => "zzcopie@example.org\nX: y",
			'replyTo' => "zzreponse@example.org\r",
			'fromEmail' => 'ne-pas-repondre@example.org>',
		];

		foreach($cases as $property => $value) {

			try {
				SmtpLib::getMessage($this->getEmail([$property => $value]));
				$this->assertFail($property.' qui porte un retour à la ligne doit être refusé');
			} catch(\Exception $e) {
				$this->assertTrue(str_starts_with($e->getMessage(), 'SMTP '), $property.' refusé');
			}

		}

		try {
			SmtpLib::getMessage($this->getEmail(['cAttachment' => new \Collection([new Attachment(['name' => 'a.pdf', 'type' => "application/pdf\r\nX: y", 'content' => ''])])]));
			$this->assertFail('le type d\'une pièce qui porte un retour à la ligne doit être refusé');
		} catch(\Exception $e) {
			$this->assertException($e, 'SMTP attachment type of mail #1 is refused');
		}

		$subject = str_repeat('Récolte d\'été ', 11);
		$headers = $this->getHeaders(SmtpLib::getMessage($this->getEmail(['subject' => $subject])));

		$this->assertTrue(str_contains(SmtpLib::getMessage($this->getEmail(['subject' => $subject])), "\r\n "), 'contrôle du décor : l\'encodage replie le sujet long');
		$this->assertEquals($subject, mb_decode_mimeheader($headers['Subject']), 'un sujet long passe');

	}

	public function testUnknownSettingsAreRefused(): void {

		foreach([
			['host' => '127.0.0.1', 'port' => 25, 'encryption' => SmtpLib::STARTTLS, 'verify_peer' => FALSE],
			['host' => '127.0.0.1', 'port' => 25, 'encryption' => SmtpLib::STARTTLS, 'allow_self_signed' => TRUE],
		] as $smtp) {

			try {
				SmtpLib::getSettings($smtp);
				$this->assertFail('un réglage de confiance autre que cafile doit être refusé');
			} catch(\Exception $e) {
				$this->assertTrue(str_ends_with($e->getMessage(), 'is not accepted'));
			}

		}

		foreach([
			NULL,
			['host' => '127.0.0.1', 'port' => 25, 'encryption' => 'none'],
			['host' => '127.0.0.1', 'port' => 25, 'encryption' => SmtpLib::TLS, 'username' => self::USERNAME],
		] as $smtp) {

			try {
				SmtpLib::getSettings($smtp);
				$this->assertFail('un réglage incomplet ou sans chiffrement doit être refusé');
			} catch(\Exception $e) {
				$this->assertTrue(str_starts_with($e->getMessage(), 'No SMTP') or str_ends_with($e->getMessage(), 'incomplete'));
			}

		}

	}

	/**
	 * Lance le serveur de test, envoie l'e-mail et rend l'exception levée par l'envoi (ou NULL), puis ce que le
	 * serveur a reçu.
	 *
	 * @return array{0: ?\Exception, 1: array{commands: list<array{tls: bool, line: string}>, data: ?string}}
	 */
	private function send(string $scenario, Email $eEmail, bool $cafile = TRUE): array {

		$process = proc_open(
			[PHP_BINARY, '-r', self::SERVER, '--', $scenario, $this->directory.'/server.pem', $this->directory.'/server.key'],
			[0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes
		);

		try {

			stream_set_timeout($pipes[1], 10);

			$port = (int)fgets($pipes[1]);

			MailSetting::$smtp = [
				'host' => '127.0.0.1',
				'port' => $port,
				'encryption' => ($scenario === 'tls') ? SmtpLib::TLS : SmtpLib::STARTTLS,
				'username' => self::USERNAME,
				'password' => self::PASSWORD,
			];

			if($cafile) {
				MailSetting::$smtp['cafile'] = $this->directory.'/authority.pem';
			}

			$error = NULL;

			try {
				SmtpLib::send($eEmail);
			} catch(\Exception $e) {
				$error = $e;
			}

			$received = json_decode((string)fgets($pipes[1]), TRUE) ?? ['commands' => [], 'data' => NULL];

		} finally {

			proc_terminate($process);
			fclose($pipes[1]);
			fclose($pipes[2]);
			proc_close($process);

		}

		return [$error, $received];

	}

	private function getEmail(array $values = []): Email {

		return new Email($values + [
			'id' => 1,
			'fromEmail' => 'ne-pas-repondre@example.org',
			'fromName' => 'Ouvretaferme',
			'to' => 'zzdestinataire@example.org',
			'bcc' => NULL,
			'replyTo' => NULL,
			'subject' => 'Facture de novembre',
			'text' => 'Corps',
			'html' => '<p>Corps</p>',
			'autoReplied' => FALSE,
			'cAttachment' => new \Collection(),
		]);

	}

	/**
	 * Les en-têtes d'un message, un en-tête replié étant remis sur une ligne.
	 *
	 * @return array<string, string>
	 */
	private function getHeaders(string $message): array {

		$headers = [];

		foreach(explode("\r\n", preg_replace('/\r\n[ \t]+/', ' ', explode("\r\n\r\n", $message, 2)[0])) as $line) {
			[$name, $value] = explode(': ', $line, 2);
			$headers[$name] = $value;
		}

		return $headers;

	}

	public function finalize(): void {

		if(is_dir($this->directory)) {
			array_map(unlink(...), glob($this->directory.'/*'));
			rmdir($this->directory);
		}

	}

}
?>
