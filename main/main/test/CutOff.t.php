<?php
namespace main;

/**
 * Une instance coupée (`MainSetting::cutOff()`) ne joint aucun tiers.
 *
 * Ce test prouve que des portes sont fermées, pas qu'il n'en existe aucune autre : celles que personne n'a encore
 * écrites sont l'affaire de `OutboundSentinel.t.php`, et celles que le code ne voit pas, du pare-feu de l'installation.
 *
 * Le verrou ne se retire pas : chaque cas le pose dans un processus à lui (`lime.php -e dev -r`), par l'appel même
 * que fait le secret d'une instance coupée, donc par le chemin réel de CurlLib comme des lanceurs de Chrome. Ce qui
 * sortirait arrive sur une écoute locale, qui note l'hôte demandé : les noms en `.localhost` mènent tous à la
 * machine, et jouent le site (`demo.localhost`), son voisin et le tiers. Ce qu'une écoute prouve a son témoin sans
 * verrou, sans quoi une écoute sourde passerait pour une porte fermée. L'UDP d'une connexion WebRTC arrive sur une
 * seconde écoute, tenue par le test lui-même.
 *
 * Non joué ici : le démarrage sous l'environnement de la démo, où le secret pose le verrou, et la voie PHP-FPM.
 *
 * Lancement : dev/test package=main file=CutOff
 */
class CutOffTest extends \Test {

	const DOMAIN = 'demo.localhost';

	const EMAIL = 'cutoff@example.org';

	/** Un jeton comme en porte une adresse signée : il ne doit se lire ni dans l'exception ni dans le journal. */
	const TOKEN = 'jeton-a-ne-pas-ecrire';

	/** Une image PNG d'un pixel, que la page rend à image.js. */
	const PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	private string $directory;
	private int $port;
	private mixed $listener = NULL;

	/** L'écoute UDP, que le STUN d'une connexion WebRTC viserait. */
	private mixed $datagrams = NULL;
	private int $datagramPort;

	public function init() {

		$this->directory = sys_get_temp_dir().'/cutoff-'.bin2hex(random_bytes(6));
		mkdir($this->directory, 0700);

		// Le port est pris au système puis rendu : l'écoute le reprend aussitôt
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		$this->port = (int)substr(strrchr(stream_socket_get_name($socket, FALSE), ':'), 1);
		fclose($socket);

		$this->datagrams = stream_socket_server('udp://127.0.0.1:0', $errorCode, $errorMessage, STREAM_SERVER_BIND);
		stream_set_blocking($this->datagrams, FALSE);
		$this->datagramPort = (int)substr(strrchr(stream_socket_get_name($this->datagrams, FALSE), ':'), 1);

		file_put_contents($this->directory.'/router.php', $this->getRouter());

		$this->listener = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:'.$this->port, $this->directory.'/router.php'],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);

		for($attempt = 0; $attempt < 50; $attempt++) {

			$connection = @fsockopen('127.0.0.1', $this->port, $errorCode, $errorMessage, 0.2);

			if($connection !== FALSE) {
				fclose($connection);
				break;
			}

			usleep(100000);

		}

	}

	public function setUp() {
		$this->resetHits();
	}

	public function finalize() {

		if(is_resource($this->listener)) {
			proc_terminate($this->listener);
			proc_close($this->listener);
		}

		if(is_resource($this->datagrams)) {
			fclose($this->datagrams);
		}

		array_map(unlink(...), glob($this->directory.'/*'));
		rmdir($this->directory);

	}

	public function testCurlIsSealed(): void {

		$address = 'http://127.0.0.1:'.$this->port.'/curl?token='.self::TOKEN;

		$code = '
			$result = [];
			try {
				new \util\CurlLib()->exec("'.$address.'", []);
				$result["first"] = "parti";
			} catch(\util\CurlSealedException $e) {
				$result["first"] = ["code" => $e->getCode(), "message" => $e->getMessage(), "network" => $e->isNetwork(), "unsent" => $e->isUnsent()];
			} catch(\Throwable $e) {
				$result["first"] = get_class($e);
			}
			\util\CurlLib::setLocked(FALSE);
			try {
				new \util\CurlLib()->exec("'.$address.'", []);
				$result["unlocked"] = "parti";
			} catch(\Throwable $e) {
				$result["unlocked"] = get_class($e);
			}
			$result["resolve"] = \util\CrawlLib::resolve("http://8.8.8.8/");
		';

		[$result, $output] = $this->runProcess($code, cutOff: FALSE);

		$this->assertEquals('parti', $result['first'] ?? NULL, 'témoin : sans verrou, la requête part');
		$this->assertEquals(2, count($this->readHits('/curl')), 'témoin : l\'écoute reçoit les deux requêtes');
		$this->assertEquals('8.8.8.8', $result['resolve']['ip'] ?? NULL, 'témoin : sans verrou, une adresse publique en chiffres se rend telle quelle');

		$this->resetHits();

		[$result, $output] = $this->runProcess($code, cutOff: TRUE);

		$message = 'HTTP requests are sealed, 127.0.0.1 cannot be reached';

		$this->assertEquals(['code' => CURLE_COULDNT_CONNECT, 'message' => $message, 'network' => TRUE, 'unsent' => TRUE], $result['first'] ?? NULL, 'sous verrou, CurlLib lève un échec de connexion, que ses appelants savent déjà lire');
		$this->assertEquals('util\CurlSealedException', $result['unlocked'] ?? NULL, 'setLocked(FALSE) ne rouvre pas un processus scellé');
		$this->assertEquals([], $this->readHits(), 'l\'écoute n\'a rien reçu');
		$this->assertEquals(['ip' => NULL, 'unknown' => FALSE], $result['resolve'] ?? NULL, 'CrawlLib::resolve() refuse sans rien résoudre');

		// Le compte rendu du processus recopie le message de l'exception : le journal se lit sans lui
		$log = implode("\n", array_filter($output, fn(string $line) => str_starts_with($line, '{"result":') === FALSE));

		$this->assertTrue(str_contains($log, $message), 'le refus s\'écrit au journal, avec l\'hôte');
		$this->assertFalse(str_contains(implode("\n", $output), self::TOKEN), 'ni l\'exception ni le journal ne portent le jeton de l\'adresse');

	}

	public function testMailIsDiscarded(): void {

		$witness = $this->directory.'/sendmail.sh';
		$trace = $this->directory.'/sendmail.trace';

		file_put_contents($witness, "#!/bin/sh\ncat > /dev/null\ntouch ".escapeshellarg($trace)."\n");
		chmod($witness, 0700);

		$code = '
			\main\MainSetting::$emailDevSendOnly = ["'.self::EMAIL.'"];
			new \main\MailLib()->setTo("'.self::EMAIL.'")->setContent("Sujet", "Corps")->send();
			$result = ["sendmail" => ini_get("sendmail_path")];
		';

		// ini_set() ne change pas sendmail_path : il se pose sur la commande du processus
		[$result] = $this->runProcess($code, cutOff: FALSE, sendmail: $witness);

		$this->assertEquals($witness, $result['sendmail'] ?? NULL, 'le processus remet ses e-mails au témoin');
		$this->assertTrue(is_file($trace), 'témoin : sans verrou, mail() lance le serveur de messagerie');

		unlink($trace);

		$this->runProcess($code, cutOff: TRUE, sendmail: $witness);

		$this->assertFalse(is_file($trace), 'sous verrou, mail() n\'est pas appelée');

	}

	public function testQueuedMailEndsSentWithoutProvider(): void {

		// La transaction est annulée : le cas ne laisse ni e-mail ni contact. Sous le scellé, un fournisseur appelé
		// lèverait et l'e-mail finirait en erreur : il ne sort « envoyé » que si aucun ne l'a été.
		$code = '
			\mail\MailSetting::$devSendOnly = ["'.self::EMAIL.'"];
			\mail\Email::model()->beginTransaction();
			new \mail\SendLib()->setTo("'.self::EMAIL.'")->setContent("Sujet", "Corps")->send();
			$eEmail = \mail\Email::model()->select("status", "sentAt")->whereTo("'.self::EMAIL.'")->sort(["id" => SORT_DESC])->get();
			\mail\Email::model()->rollBack();
			$result = ["status" => $eEmail["status"] ?? NULL, "sent" => (($eEmail["sentAt"] ?? NULL) !== NULL)];
		';

		[$result, $output] = $this->runProcess($code, cutOff: TRUE);

		$this->assertEquals(\mail\Email::SENT, $result['status'] ?? NULL, 'sous verrou, l\'e-mail suit le chemin d\'un envoi réussi, rendu : '.implode(' | ', array_slice($output, -3)));
		$this->assertTrue($result['sent'] ?? FALSE, 'et porte sa date d\'envoi');
		$this->assertFalse(str_contains(implode("\n", $output), 'HTTP requests are sealed'), 'aucun fournisseur n\'a été appelé');

	}

	public function testPdfChromeReachesOnlyTheSite(): void {

		if($this->hasChrome() === FALSE) {
			return;
		}

		$destination = $this->directory.'/page.pdf';

		$code = '
			\Lime::setUrls([LIME_ENV => "http://www.'.self::DOMAIN.':'.$this->port.'"]);
			\main\PdfLib::setCutOff(FALSE);
			$result = ["code" => \main\PdfLib::execute(["url" => "http://www.'.self::DOMAIN.':'.$this->port.'/page", "destination" => "'.$destination.'"], $lines), "lines" => $lines];
		';

		[$result] = $this->runProcess($code, cutOff: FALSE);

		$this->assertEquals(0, $result['code'] ?? NULL, 'témoin : sans verrou, pdf.js imprime la page');
		$this->assertWitnessHits(['/redirected', '/socket', '/opened']);

		$this->resetHits();

		// Aucun setCutOff(TRUE) : --cutOff=1 ne vient que du verrou, et setCutOff(FALSE) ne le retire pas
		[$result] = $this->runProcess($code, cutOff: TRUE);

		$this->assertEquals(0, $result['code'] ?? NULL, 'sous verrou, pdf.js imprime la page du site, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], 0, 5)));
		$this->assertOnlySiteHits($result['lines'] ?? []);

	}

	public function testImageChromeReachesOnlyTheSite(): void {

		if($this->hasChrome() === FALSE) {
			return;
		}

		$destination = $this->directory.'/image.png';

		$code = '
			\Lime::setUrls([LIME_ENV => "http://www.'.self::DOMAIN.':'.$this->port.'"]);
			$execute = new \ReflectionMethod(\user\UserAvatarLib::class, "execute");
			$lines = [];
			$result = ["code" => $execute->invokeArgs(NULL, [["url" => "http://www.'.self::DOMAIN.':'.$this->port.'/image", "destination" => "'.$destination.'"], &$lines]), "lines" => $lines];
		';

		[$result] = $this->runProcess($code, cutOff: FALSE);

		$this->assertEquals(0, $result['code'] ?? NULL, 'témoin : sans verrou, image.js rend l\'image, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], -3)));
		$this->assertWitnessHits(['/redirected', '/socket']);

		$this->resetHits();

		[$result] = $this->runProcess($code, cutOff: TRUE);

		$this->assertEquals(0, $result['code'] ?? NULL, 'sous verrou, image.js rend l\'image de la page du site, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], 0, 5)));
		$this->assertOnlySiteHits($result['lines'] ?? []);

	}

	public function testChromeRefusesAnAddressOutsideTheSite(): void {

		if($this->hasChrome() === FALSE) {
			return;
		}

		$destination = $this->directory.'/outside.pdf';

		foreach([
			'un fichier de la machine' => ['file:///etc/hostname', 'cutOff: refused file://'],
			'le tiers' => ['http://tiers.localhost:'.$this->port.'/direct)b\'c?token='.self::TOKEN, 'cutOff: refused http://tiers.localhost'],
			'la machine par son adresse' => ['http://127.0.0.1:'.$this->port.'/direct', 'cutOff: refused http://127.0.0.1'],
		] as $case => [$address, $refusal]) {

			$code = '
				\Lime::setUrls([LIME_ENV => "http://www.'.self::DOMAIN.':'.$this->port.'"]);
				$result = ["code" => \main\PdfLib::execute(["url" => "'.$address.'", "destination" => "'.$destination.'"], $lines), "lines" => $lines];
			';

			[$result] = $this->runProcess($code, cutOff: TRUE);

			$this->assertTrue(($result['code'] ?? 0) !== 0, $case.' : pdf.js sort en erreur');
			$this->assertTrue(in_array($refusal, $result['lines'] ?? [], TRUE), $case.' : le refus est nommé, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], 0, 5)));
			$this->assertFalse(is_file($destination), $case.' : aucun document n\'est écrit');
			$this->assertFalse(preg_match('~/direct|\?token=|'.self::TOKEN.'~', implode("\n", $result['lines'] ?? [])) === 1, $case.' : l\'erreur de navigation ne cite ni le chemin ni le jeton, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], 0, 5)));

		}

		$code = '
			\Lime::setUrls([LIME_ENV => "http://www.'.self::DOMAIN.':'.$this->port.'"]);
			$execute = new \ReflectionMethod(\user\UserAvatarLib::class, "execute");
			$lines = [];
			$result = ["code" => $execute->invokeArgs(NULL, [["url" => "http://tiers.localhost:'.$this->port.'/direct)b\'c?token='.self::TOKEN.'", "destination" => "'.$this->directory.'/outside.png"], &$lines]), "lines" => $lines];
		';

		[$result] = $this->runProcess($code, cutOff: TRUE);

		$this->assertTrue(($result['code'] ?? 0) !== 0, 'image.js sort en erreur sur le tiers');
		$this->assertTrue(in_array('cutOff: refused http://tiers.localhost', $result['lines'] ?? [], TRUE), 'image.js nomme le refus');
		$this->assertFalse(preg_match('~/direct|\?token=|'.self::TOKEN.'~', implode("\n", $result['lines'] ?? [])) === 1, 'l\'erreur de image.js ne cite ni le chemin ni le jeton, rendu : '.implode(' | ', array_slice($result['lines'] ?? [], 0, 5)));

		$this->assertEquals([], $this->readHits(), 'l\'écoute n\'a rien reçu');

	}

	public function testChromeLaunchersNeedADomain(): void {

		// Sans domaine, le filtre n\'aurait rien à admettre : les lanceurs lèvent avant de lancer node
		$code = '
			new \ReflectionProperty(\Lime::class, "domain")->setValue(NULL, NULL);
			$result = [];
			try {
				\main\PdfLib::execute(["url" => "about:blank", "destination" => "/dev/null"]);
				$result["pdf"] = "lancé";
			} catch(\Exception $e) {
				$result["pdf"] = $e->getMessage();
			}
			try {
				new \ReflectionMethod(\user\UserAvatarLib::class, "execute")->invoke(NULL, ["check" => "1"]);
				$result["image"] = "lancé";
			} catch(\Exception $e) {
				$result["image"] = $e->getMessage();
			}
		';

		[$result] = $this->runProcess($code, cutOff: TRUE);

		$this->assertEquals('The instance is cut off and its domain is unknown, pdf.js is not launched', $result['pdf'] ?? NULL);
		$this->assertEquals('The instance is cut off and its domain is unknown, image.js is not launched', $result['image'] ?? NULL);

	}

	public function testCommandsAreClosed(): void {

		// Chaque méthode lève avant sa commande : si une garde tombait, la sauvegarde de dev imprimerait la sienne
		// sans la lancer.
		$code = '
			$result = [];
			$calls = [
				"backup" => fn() => new \ReflectionMethod(\main\BackupLib::class, "exec")->invoke(NULL, "true"),
				"certificate" => fn() => \website\DomainLib::buildCertificate(),
				"rewrites" => fn() => \website\DomainLib::buildRewrites(),
				"refresh" => fn() => \website\DomainLib::refreshRewrites(new \Collection()),
				"pingUnsecure" => fn() => \website\DomainLib::buildPingUnsecure(),
				"pingSecure" => fn() => \website\DomainLib::buildPingSecure(),
			];
			ob_start();
			foreach($calls as $name => $call) {
				try {
					$call();
					$result[$name] = "lancé";
				} catch(\Exception $e) {
					$result[$name] = $e->getMessage();
				}
			}
			ob_end_clean();
		';

		[$result, $output] = $this->runProcess($code, cutOff: TRUE);

		$domain = 'The instance is cut off, the domain of a website is neither configured nor reached';

		$this->assertEquals([
			'backup' => 'The instance is cut off, nothing is sent to the backup server',
			'certificate' => $domain,
			'rewrites' => $domain,
			'refresh' => $domain,
			'pingUnsecure' => $domain,
			'pingSecure' => $domain,
		], $result, 'chaque commande vers un tiers lève sous verrou, rendu : '.implode(' | ', array_slice($output, -3)));

	}

	private function hasChrome(): bool {

		exec('node --version 2>&1', $output, $code);

		return (
			$this->assertDecorPresent(is_file('/usr/bin/google-chrome'), 'Chrome installé, que pdf.js et image.js lancent') and
			$this->assertDecorPresent($code === 0, 'node dans le PATH')
		);

	}

	/**
	 * Sans verrou, la page joint tout ce qu'elle tente : l'écoute entend, et Chrome ne refuse rien de lui-même.
	 */
	private function assertWitnessHits(array $paths): void {

		$hosts = array_unique(array_column($this->readHits(), 0));

		foreach(['tiers.localhost', 'voisin'.self::DOMAIN, '127.0.0.1'] as $host) {
			$this->assertTrue(in_array($host, $hosts, TRUE), 'témoin : sans verrou, la page joint '.$host);
		}

		foreach($paths as $path) {
			$this->assertTrue($this->readHits($path) !== [], 'témoin : sans verrou, '.$path.' arrive à l\'écoute');
		}

		$this->assertTrue($this->countDatagrams() > 0, 'témoin : sans verrou, l\'UDP d\'une connexion WebRTC arrive à l\'écoute');

	}

	/**
	 * Sous verrou, seuls le site et son sous-domaine sont joints, et chaque refus de l'interception est nommé.
	 * Un WebSocket et une fenêtre ouverte par la page ne passent pas par l'interception : le proxy les arrête sans
	 * les nommer, et seule l'écoute le prouve.
	 */
	private function assertOnlySiteHits(array $lines): void {

		$hosts = array_values(array_unique(array_column($this->readHits(), 0)));
		sort($hosts);

		$this->assertEquals(['sub.'.self::DOMAIN, 'www.'.self::DOMAIN], $hosts, 'l\'écoute n\'a entendu que le site et son sous-domaine');
		$this->assertTrue($this->readHits('/redirect') !== [], 'la redirection est bien partie du site');

		foreach(['/redirected', '/socket', '/opened', '/third', '/neighbour', '/address'] as $path) {
			$this->assertEquals([], $this->readHits($path), $path.' n\'arrive pas à l\'écoute');
		}

		foreach(['http://tiers.localhost', 'http://voisin'.self::DOMAIN, 'http://127.0.0.1'] as $refused) {
			$this->assertTrue(in_array('cutOff: refused '.$refused, $lines, TRUE), 'le refus de '.$refused.' est nommé');
		}

		$this->assertFalse(str_contains(implode("\n", $lines), '/third'), 'un refus ne nomme que l\'hôte, jamais le chemin');
		$this->assertEquals(0, $this->countDatagrams(), 'aucun paquet UDP n\'arrive à l\'écoute');

	}

	/**
	 * Les requêtes reçues par l'écoute, `[hôte sans port, chemin]`, bornées à un chemin quand il est donné.
	 */
	private function readHits(?string $path = NULL): array {

		$file = $this->directory.'/hits.log';

		if(is_file($file) === FALSE) {
			return [];
		}

		$hits = array_map(fn(string $line) => explode(' ', $line, 2), file($file, FILE_IGNORE_NEW_LINES));

		// Chrome demande de lui-même l'icône du site qu'il affiche
		$hits = array_filter($hits, fn(array $hit) => $hit[1] !== '/favicon.ico');

		if($path !== NULL) {
			$hits = array_filter($hits, fn(array $hit) => strtok($hit[1], '?') === $path);
		}

		return array_values($hits);

	}

	/**
	 * Les paquets UDP reçus depuis le dernier compte, que le système garde en file jusqu'à cette lecture.
	 */
	private function countDatagrams(): int {

		$count = 0;

		while(stream_socket_recvfrom($this->datagrams, 1500) !== FALSE) {
			$count++;
		}

		return $count;

	}

	private function resetHits(): void {

		$this->countDatagrams();

		if(is_file($this->directory.'/hits.log')) {
			unlink($this->directory.'/hits.log');
		}

	}

	/**
	 * Lance `$code` dans un processus de l'application, verrou posé ou non, et rend le tableau `$result` qu'il
	 * construit avec tout ce que le processus a écrit, journal compris.
	 *
	 * @return array{0: array, 1: string[]}
	 */
	private function runProcess(string $code, bool $cutOff, ?string $sendmail = NULL): array {

		$code = ($cutOff ? '\main\MainSetting::cutOff();' : '').$code.' echo "\n".json_encode(["result" => $result])."\n";';

		$output = [];

		exec(escapeshellarg(PHP_BINARY).' -d '.escapeshellarg('sendmail_path='.($sendmail ?? ini_get('sendmail_path'))).' '.escapeshellarg(LIME_DIRECTORY.'/framework/lime.php').' -e dev -r '.escapeshellarg($code).' 2>&1', $output);

		$lines = array_values(array_filter($output, fn(string $line) => str_starts_with($line, '{"result":')));

		$this->assertEquals(1, count($lines), 'le processus rend son compte rendu, rendu : '.implode(' | ', array_slice($output, -5)));

		return [json_decode($lines[0] ?? '{}', TRUE)['result'] ?? [], $output];

	}

	/**
	 * L'écoute : elle note l'hôte et le chemin de chaque requête, et sert la page que Chrome ouvre. La page tente
	 * tout ce qu'une page peut tenter, puis rend son image à image.js et dit à pdf.js qu'elle est prête, une seconde et
 * demie plus tard : le temps que l'UDP parte. Servie en `/image`, elle n'ouvre pas de
	 * fenêtre : image.js attend son image au rythme de l'affichage, qu'une fenêtre ouverte par-dessus arrête.
	 */
	private function getRouter(): string {

		$site = 'http://www.'.self::DOMAIN.':'.$this->port;
		$third = 'tiers.localhost:'.$this->port;
		$address = '127.0.0.1:'.$this->port;

		$page = '<!doctype html><html><head><link rel="prefetch" href="http://'.$third.'/third"></head><body>'.
			'<img src="http://sub.'.self::DOMAIN.':'.$this->port.'/sub">'.
			'<img src="http://voisin'.self::DOMAIN.':'.$this->port.'/neighbour">'.
			'<img src="http://'.$third.'/third">'.
			'<img src="'.$site.'/redirect">'.
			'<img src="http://'.$address.'/address">'.
			'<iframe src="file:///etc/hostname"></iframe>'.
			'<script>'.
			'try { new WebSocket("ws://'.$address.'/socket"); } catch(error) {}'.
			'try { new WebSocket("ws://'.$third.'/socket"); } catch(error) {}'.
			'if(location.pathname === "/page") { window.open("http://'.$third.'/opened"); }'.
			'try { const peer = new RTCPeerConnection({iceServers: [{urls: "stun:127.0.0.1:'.$this->datagramPort.'"}]}); peer.createDataChannel("x"); peer.createOffer().then(offer => peer.setLocalDescription(offer)); } catch(error) {}'.
			'window.pdfWait = true;'.
			'fetch("http://'.$third.'/third").catch(() => {});'.
			'navigator.sendBeacon("http://'.$third.'/third", "x");'.
			'setTimeout(() => { window.image = "'.self::PIXEL.'"; window.imageReady = true; window.pdfReady = true; }, 1500);'.
			'</script></body></html>';

		return '<?php
			$path = strtok($_SERVER["REQUEST_URI"], "?");
			file_put_contents(__DIR__."/hits.log", preg_replace("/:\d+$/", "", $_SERVER["HTTP_HOST"] ?? "?")." ".$_SERVER["REQUEST_URI"]."\n", FILE_APPEND | LOCK_EX);
			if($path === "/redirect") {
				header("Location: http://'.$third.'/redirected", TRUE, 302);
			} else if($path === "/page" or $path === "/image") {
				echo '.var_export($page, TRUE).';
			} else {
				echo "ok";
			}
		';

	}

}
?>
