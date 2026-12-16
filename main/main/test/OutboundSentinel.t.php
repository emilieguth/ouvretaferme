<?php
namespace main;

/**
 * Sur une instance coupée (`MainSetting::cutOff()`), rien ne sort de la machine vers un tiers.
 *
 * Une requête HTTP passe par `\util\CurlLib`, que le verrou scelle. Ce qui sort par une autre voie ne lit pas ce
 * scellé : une fonction réseau de PHP, une adresse remise à `file_get_contents()`, une commande qui joint un
 * serveur, un Chrome piloté par node. Celui qui en écrira une travaillera dans son package, en dev ou en production,
 * où le verrou n'est jamais posé et où rien ne lui dira qu'une installation doit rester fermée. Cet inventaire le
 * lui dit : chaque site de sortie se déclare, par sa méthode, sous la sorte qui dit pourquoi il ne sort pas.
 *
 * La déclaration est l'inventaire des sites qui **peuvent** joindre autre chose que le processus, et non de ceux
 * qui le font : une commande locale s'y déclare aussi, avec la raison pour laquelle rien n'en sort.
 *
 * Ce que les jetons ne voient pas, et que le pare-feu de l'installation tient seul :
 * - une adresse ou une commande portée par une variable, un paramètre ou une constante d'un autre fichier
 *   (`BackupLib::runDump()`, dont la commande arrive en paramètre, lance un mysqldump local, et
 *   `scene\UploadLib`, qui remet à bash un node dont les scripts n'ouvrent pas le réseau) ;
 * - une commande dont l'argument suit le binaire en clair, sans option ni chemin (`ssh hôte uptime`, `npm install`,
 *   `certbot renew`, `node script.js`), que rien ne distingue d'une phrase qui commence par le même mot ;
 * - une commande composée dans un fichier qui ne la lance pas lui-même ;
 * - `vendor`, qui ne porte aujourd'hui aucune de ces primitives ;
 * - un processus qui ne charge pas l'application, donc pas le verrou : l'exécutant de Mycelium, que `ADMITTED`
 *   laisse tirer par décision. Ce qui le borne n'est pas le verrou mais ce que `DeployLib::prepare()` lui écrit
 *   de l'instance, un terminal exigé hors du bac à sable, où un ordre de Mycelium suffit, et l'adresse du dépôt
 *   comparée à celle déclarée : `Executor.t.php` l'éprouve, pas les jetons ;
 * - un script node qui ouvre le réseau sans Puppeteer (`http`, `https`, `net`, `child_process`) ;
 * - un script qui requiert `cutoff.js` et l'appelle après `page.goto()` : `CutOff.t.php` l'éprouve, pas les jetons ;
 * - un binaire qui suit une adresse écrite dans le fichier qu'on lui donne (Imagick, Ghostscript, rsvg), et
 *   `DOMDocument::load()` ou `XMLReader::open()` ;
 * - une garde qui lit le verrou sans que sa levée en dépende, et le verrou rouvert par `Reflection` ;
 * - le JavaScript exécuté par le navigateur du visiteur, et les tâches du système (certbot, mises à jour).
 *
 * Les fichiers de test ne sont pas lus. Le comportement se prouve dans `CutOff.t.php`.
 *
 * Lancement : dev/test package=main file=OutboundSentinel
 */
class OutboundSentinelTest extends \dev\SentinelTest {

	/** Le seul fichier qui appelle curl : le verrou le scelle. */
	const CURL = 'framework/util/lib/Curl.l.php';

	/** Les fonctions de PHP qui ouvrent une connexion ou interrogent le DNS. */
	const NETWORK_FUNCTIONS = [
		'fsockopen', 'pfsockopen', 'stream_socket_client', 'socket_create', 'socket_connect',
		'ftp_connect', 'ftp_ssl_connect', 'ssh2_connect', 'imap_open',
		'gethostbyname', 'gethostbynamel', 'gethostbyaddr', 'dns_get_record', 'checkdnsrr', 'getmxrr',
		'mail',
	];

	/** Les fonctions de PHP qui suivent une adresse quand on leur en donne une à la place d'un chemin. */
	const URL_FUNCTIONS = ['file_get_contents', 'fopen', 'copy', 'readfile', 'file', 'get_headers', 'getimagesize', 'simplexml_load_file'];

	/** Les fonctions qui lancent une commande. Les accents graves sont lus à part. */
	const SHELL_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec'];

	/** Les binaires qui joignent un serveur, ou qui lancent ce qui le fait (sudo, node, Chrome). */
	const COMMANDS = ['ssh', 'scp', 'sftp', 'rsync', 'curl', 'wget', 'certbot', 'npm', 'node', 'google-chrome', 'chromium', 'chromium-browser'];

	/** Les sous-commandes de git qui joignent le dépôt distant. */
	const GIT_REMOTE = ['fetch', 'pull', 'push', 'clone'];

	/** Le dossier des scripts node du produit, que `SentinelLib::getFiles()` ne parcourt pas. */
	const NODE_DIRECTORY = 'main/main/nodejs';

	const FILTER = 'cutoff.js';

	/**
	 * Fermé sur place : la méthode lit le verrou et lève avant sa commande.
	 */
	const GUARDED = [
		'connector/pdp/page/configure/directoryLookup.p.php:page:dns_get_record' => 'interroge le DNS du réseau Peppol, lève sous verrou',
		'base/mail/lib/Smtp.l.php:SmtpLib::connect:stream_socket_client' => 'joint le serveur SMTP de l\'installation, lève sous verrou',
		'main/website/lib/Domain.l.php:DomainLib::buildRewrites:sudo' => 'recharge nginx pour le domaine d\'un site, lève sous verrou',
		'main/website/lib/Domain.l.php:DomainLib::refreshRewrites:sudo' => 'recharge nginx pour le domaine d\'un site, lève sous verrou',
		'main/website/lib/Domain.l.php:DomainLib::buildPingUnsecure:sudo' => 'vide le cache DNS avant de joindre le domaine d\'un site, lève sous verrou',
		'main/website/lib/Domain.l.php:DomainLib::buildCertificate:sudo' => 'certbot et nginx pour le domaine d\'un site, lève sous verrou',
		'main/website/lib/Domain.l.php:DomainLib::buildCertificate:certbot' => 'demande un certificat à Let\'s Encrypt, lève sous verrou',
	];

	/**
	 * Fermé sur place par un retour : la méthode lit le verrou et rend sans rien joindre, parce que son appelant
	 * attend une réponse et non une panne.
	 */
	const DISCARDED = [
		'main/main/lib/Mail.l.php:MailLib::deliver:mail' => 'un e-mail d\'une instance coupée est jeté, l\'écran qui l\'envoie ne doit pas tomber',
		'framework/util/lib/Crawl.l.php:CrawlLib::getIps:gethostbynamel' => 'ne rend aucune IP, ce que resolve() et getIpsMachine() traitent déjà, sans résoudre le nom',
	];

	/**
	 * Fermé chez un lanceur : la commande ne part que par la méthode nommée, du même fichier ou d'un autre, qui lit
	 * le verrou et lève. La valeur est `chemin:Classe::méthode`.
	 */
	const LAUNCHER = [
		'main/main/lib/Backup.l.php:BackupLib::backupStructures:scp' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::backupDatabase:scp' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::getStorageCommand:ssh' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::checkPreviousBackups:ssh' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::getFreeSpace:ssh' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::checkDiskSpace:ssh' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'main/main/lib/Backup.l.php:BackupLib::doClean:ssh' => 'main/main/lib/Backup.l.php:BackupLib::exec',
		'base/sandbox/lib/DemoExport.l.php:DemoExportLib::getSendCommand:ssh' => 'base/sandbox/lib/DemoExport.l.php:DemoExportLib::send',
	];

	/**
	 * Écarté d'une instance coupée par une décision, et non par le verrou, qu'aucune méthode ne lit avant la commande :
	 * la raison date la décision. Réservé aux sites de `internal/mycelium/`. Vide depuis que le tirage de l'exécutant
	 * est admis (`ADMITTED`).
	 */
	const ABSENT = [];

	/**
	 * Sort d'une instance coupée, par décision : la seule sorte dont le site joint un tiers verrou posé. La raison
	 * cite la décision, dit qui peut déclencher la sortie et ce qui la borne. Réservé aux sites de
	 * `internal/mycelium/`, et toute entrée neuve demande une décision de même rang.
	 */
	const ADMITTED = [
		'internal/mycelium/lib/Executor.l.php:ExecutorLib::check:git fetch' => 'Une instance coupée se met à jour par mycelium/deploy, sur les réponses cliquées « Oui, en cli » et « Oui, tapée seulement » (décidé le 2026-11-19, à la place de l\'écart du 2026-11-13). Lancer et reprendre tapés d\'un terminal tirent, sha donné ou non, dry=1 compris (ExecutorLib::getRefusalTerminal()) ; un terminal n\'est pas une personne, le compte du clone peut en ouvrir un à un script. Au bac à sable seul, un ordre de Mycelium tire aussi, sur la demande « ajoute la maj du bac à sable depuis mycelium » (décidé le 2026-11-25, ExecutorLib::CUT_OFF_ORDERED) : le déclenche tout compte de Mycelium, administrateur ou développeur, sur un appareil reconnu, et l\'ordre nomme son sha sous la clé mycelium-order-sandbox, dont la route ne s\'ouvre que dans l\'environnement sandbox (internal/mycelium/page/order.p.php), ce qui en tient la production écartée même si son secret portait cette clé ; les étapes 5 et 6 de la migration du 2026-11-25 qui met le bac à sable à jour par Mycelium contrôlent en plus les secrets du bac à sable, de la démo et de la production. La démo reste sous le « tapée seulement » du 2026-11-19 : sur un ordre, ExecutorLib::getRefusalTerminal() refuse et DeployLib::execute() lève. Avant le fetch, l\'adresse d\'origin est comparée à celle déclarée (MyceliumSetting::$origin), la configuration de git hors du clone est écartée, aucun sous-module ne se tire et la sortie s\'écrit dans sorties.jsonl, sans quoi rien ne part. Ne sont pas comparés la configuration ssh du compte ni core.sshCommand du clone, que seul le compte du clone écrit. Un déroulé lancé avant que l\'instance soit coupée et repris tapé après n\'est pas tenu pour coupé',
	];

	/**
	 * Rien ne sort : la commande ne joint que la machine. La raison dit ce qui le garantit.
	 */
	const LOCAL = [
		'accounting/invoicing/lib/Facturx.l.php:FacturxLib::embed:node' => 'facturx.js ne requiert que minimist, fs, crypto et pdf-lib : il réassemble un PDF déjà écrit',
		'accounting/invoicing/lib/Facturx.l.php:FacturxLib::read:node' => 'facturxRead.js ne requiert que minimist, fs et pdf-lib : il lit un PDF déjà écrit',
		'base/user/lib/UserAvatar.l.php:UserAvatarLib::checkCapture:node' => 'node --version, qui n\'ouvre aucun fichier',
		'base/user/lib/UserAvatar.l.php:UserAvatarLib::checkCapture:google-chrome' => 'présence du binaire lue par is_executable(), rien n\'est lancé',
		'commercialisation/selling/lib/MarketCalculation.l.php:MarketCalculationLib::runNode:node' => 'node -e sur le calcul de caisse du dépôt, qui ne requiert aucun module de réseau',
		'connector/edi/lib/Sftp.l.php:SftpLib::getShare:curl_share_init' => 'crée le partage de connexion que CurlLib::exec() reçoit en option, sans rien joindre : la requête passe par CurlLib, que le verrou scelle',
		'connector/edi/lib/Sftp.l.php:SftpLib::getShare:curl_share_setopt' => 'règle le partage de connexion que CurlLib::exec() reçoit en option, sans rien joindre : la requête passe par CurlLib, que le verrou scelle',
		'framework/core/Test.php:Test::evalNode:node' => 'node - sur le script qu\'un test écrit, en dev et en ligne de commande seulement : il joue du JS du dépôt sur des doublures, sans module de réseau',
		'internal/security/lib/Software.l.php:SoftwareLib::readVersion:node' => 'node --version, qui n\'ouvre aucun fichier',
		'internal/security/lib/Software.l.php:SoftwareLib::readVersion:google-chrome' => 'google-chrome --version, qui n\'ouvre aucune page',
	];

	/**
	 * La commande d'un Chrome piloté, écrite une seule fois. Elle ne lit pas le verrou : elle ne part que par les
	 * méthodes de `CHROME_CALLERS`, seules à l'appeler (`PdfEntrySentinel.t.php`).
	 */
	const CHROME = [
		'main/main/lib/Chrome.l.php:ChromeLib::run:node' => 'pdf.js et image.js, par les seules méthodes de CHROME_CALLERS',
	];

	/**
	 * Ce qui appelle la commande d'un Chrome piloté : la méthode transmet `--cutOff` et `--domain` au script, qui
	 * borne Chrome au site (`main/main/nodejs/cutoff.js`), et lève sous verrou quand le domaine est inconnu.
	 */
	const CHROME_CALLERS = [
		'main/main/lib/Pdf.l.php:PdfLib::execute',
		'base/user/lib/UserAvatar.l.php:UserAvatarLib::execute',
	];

	/**
	 * Le corps de chaque méthode qui porte un site ou qu'une déclaration nomme, en jetons, par `chemin:Classe::méthode`.
	 * @var array<string, array>
	 */
	private array $bodies = [];

	public function init() {

		foreach($this->getPhpTokens() as $file => $tokens) {

			if(str_ends_with($file, '.t.php') or str_contains($file, '/vendor/')) {
				continue;
			}

			foreach(self::findSites($tokens, $file === self::CURL) as [$method, $primitive, $line]) {
				$this->addFoundKey('outbound', $file, $method.':'.$primitive, $line);
				$this->bodies[$file.':'.$method] ??= self::getBody($tokens, $method);
			}

		}

		foreach(array_merge(array_values(self::LAUNCHER), self::CHROME_CALLERS) as $launcher) {

			[$file, $method] = explode(':', $launcher, 2);
			$path = \dev\SentinelLib::getRoot().'/'.$file;

			$this->bodies[$launcher] ??= is_file($path) ? self::getBody(\dev\SentinelLib::getTokens(file_get_contents($path)), $method) : NULL;

		}

	}

	public function testDetectors(): void {

		$find = fn(string $code) => array_map(
			fn(array $site) => $site[0].':'.$site[1],
			self::findSites(\dev\SentinelLib::getTokens('<?php class DemoLib { const GIT = \'/usr/bin/git\'; public static function run($a) { '.$code.' } }'), FALSE)
		);

		$this->assertEquals(['DemoLib::run:curl_init'], $find('curl_init();'), 'curl hors de CurlLib');
		$this->assertEquals(['DemoLib::run:fsockopen'], $find('\fsockopen("h", 80);'), 'fonction réseau, nom qualifié');
		$this->assertEquals(['DemoLib::run:SoapClient'], $find('new \SoapClient($a);'), 'SoapClient');
		$this->assertEquals(['DemoLib::run:file_get_contents'], $find('file_get_contents(\'https://\'.$a);'), 'adresse en littéral');
		$this->assertEquals([], $find('file_get_contents($a); self::mail(); $a->mail(); fopen(\'/tmp/a\', \'r\');'), 'un chemin, une méthode homonyme');
		$this->assertEquals(['DemoLib::run:ssh'], $find('$c = \'tar czf - /a | ssh \'.$a; exec($c);'), 'commande composée avant son lancement');
		$this->assertEquals(['DemoLib::run:sudo', 'DemoLib::run:certbot'], $find('exec(\'sudo /usr/bin/certbot certonly --webroot\');'), 'sudo et le binaire qu\'il lance');
		$this->assertEquals(['DemoLib::run:git fetch'], $find('proc_open([self::GIT, \'fetch\', \'--quiet\'], [], $p);'), 'git en tableau, binaire en constante');
		$this->assertEquals(['DemoLib::run:git push'], $find('exec(\'git -C /a push\');'), 'git en chaine');
		$this->assertEquals([], $find('exec(\'git -C \'.escapeshellarg($a).\' rev-parse HEAD\'); exec(\'command -v node\'); exec(\'tar czf a b\');'), 'git sans dépôt distant, un nom de binaire en argument');
		$this->assertEquals(['DemoLib::run:node'], $find('proc_open([\'node\', \'-e\', $a], [], $p);'), 'node en tableau');
		$this->assertEquals(['DemoLib::run:wget'], $find('$a = `wget -q x`;'), 'accents graves');
		$this->assertEquals([], $find('$a = \'ssh \'.$a;'), 'sans lancement dans le fichier, une chaine n\'est pas une commande');
		$this->assertEquals([], $find('exec($a); throw new \Exception(\'node rend \'.$a); $b = match($a) { \'npm\' => 1 };'), 'un message, une clé');

	}

	public function testEverySiteIsDeclared(): void {

		$kinds = ['GUARDED' => self::GUARDED, 'DISCARDED' => self::DISCARDED, 'LAUNCHER' => self::LAUNCHER, 'ABSENT' => self::ABSENT, 'ADMITTED' => self::ADMITTED, 'LOCAL' => self::LOCAL, 'CHROME' => self::CHROME];

		$twice = [];
		$declared = [];

		foreach($kinds as $kind => $sites) {
			$twice = array_merge($twice, array_keys(array_intersect_key($sites, $declared)));
			$declared += $sites;
		}

		$this->assertEquals([], $twice, 'site déclaré sous deux sortes, n\'en garder qu\'une : '.implode(' · ', $twice));

		$outside = array_filter(array_keys(self::ABSENT + self::ADMITTED), fn(string $site) => str_starts_with($site, 'internal/mycelium/') === FALSE);
		$this->assertEquals([], $outside, 'site déclaré dans ABSENT ou ADMITTED hors de internal/mycelium/, ces deux sortes lui sont réservées : '.implode(' · ', $outside));

		$this->assertDeclared('outbound', $declared, 'site qui peut joindre autre chose que la machine, que le verrou d\'une instance coupée ne ferme pas : passer par \util\CurlLib pour une requête HTTP ; sinon lire \main\MainSetting::isCutOff() dans la méthode, lever avant la commande et la déclarer dans GUARDED, ou dans LOCAL avec ce qui garantit que rien ne sort (OutboundSentinel.t.php, constantes GUARDED, DISCARDED, LAUNCHER, LOCAL, CHROME)');

	}

	public function testGuardedReadsLock(): void {

		$breaches = [];

		// Un site d'un fichier privé que l'export retire de la copie publiée n'y a plus de méthode à lire
		$isPublished = fn(string $site) => \dev\SentinelLib::isRemovedByExport(substr($site, 0, strpos($site, ':'))) === FALSE;

		foreach(array_filter(array_keys(self::GUARDED), $isPublished) as $site) {
			if($this->isClosed(self::getMethodKey($site), T_THROW) === FALSE) {
				$breaches[] = $site;
			}
		}

		foreach(array_filter(array_keys(self::DISCARDED), $isPublished) as $site) {
			if($this->isClosed(self::getMethodKey($site), T_RETURN) === FALSE) {
				$breaches[] = $site;
			}
		}

		$this->assertEquals([], $breaches, 'site déclaré fermé dont la méthode ne lit plus le verrou (MainSetting::isCutOff() ou CurlLib::isSealed()) ou ne lève plus : remettre la garde avant la commande, la déclaration ne se déplace pas : '.implode(' · ', $breaches));

	}

	public function testLauncherReadsLock(): void {

		$breaches = [];

		foreach(self::LAUNCHER as $site => $launcher) {

			// Le lanceur d'un fichier que l'export retire n'a pas de corps à lire dans la copie publiée
			if(\dev\SentinelLib::isRemovedByExport(strtok($launcher, ':'))) {
				continue;
			}

			if($this->isClosed($launcher, T_THROW) === FALSE) {
				$breaches[] = $site.' par '.$launcher;
			}

		}

		$this->assertEquals([], $breaches, 'lanceur déclaré dans LAUNCHER, qui n\'existe plus sous ce nom ou ne lit plus le verrou avant de lever : y remettre la garde, ou corriger le nom du lanceur dans LAUNCHER s\'il a été renommé : '.implode(' · ', $breaches));

	}

	public function testChromeLauncherPassesLock(): void {

		$breaches = [];

		foreach(self::CHROME_CALLERS as $key) {

			$strings = array_filter(array_map(fn(array $token) => self::getString($token), $this->bodies[$key] ?? []));

			if($this->isClosed($key, T_THROW) === FALSE or in_array('cutOff', $strings, TRUE) === FALSE or in_array('domain', $strings, TRUE) === FALSE) {
				$breaches[] = $key;
			}

		}

		$this->assertEquals([], $breaches, 'méthode de CHROME_CALLERS qui n\'existe plus sous ce nom, ne transmet plus --cutOff et --domain lus sur l\'instance, ou ne lève plus sous verrou sans domaine : reprendre la forme de \main\PdfLib::execute(), ou corriger son nom dans CHROME_CALLERS si elle a été renommée : '.implode(' · ', $breaches));

	}

	public function testPuppeteerScriptAppliesFilter(): void {

		$tracked = \dev\SentinelLib::getTracked();
		$scripts = 0;
		$breaches = [];

		foreach(glob(\dev\SentinelLib::getRoot().'/'.self::NODE_DIRECTORY.'/*.js') as $path) {

			$file = self::NODE_DIRECTORY.'/'.basename($path);

			// Comme `SentinelLib::getFiles()` : un script d'essai qu'une fenêtre pose ici sans le suivre n'est pas lu
			if($tracked !== NULL and isset($tracked[$file]) === FALSE) {
				continue;
			}

			// Les commentaires sont retirés : un script qui ne ferait plus que citer le filtre ne l'applique pas.
			// Les chaines sont gardées entières, une adresse y porte `//`
			$code = preg_replace_callback(
				'~("(?:\\\\.|[^"\\\\\n])*+"|\'(?:\\\\.|[^\'\\\\\n])*+\'|`(?:\\\\.|[^`\\\\])*+`)|/\*.*?\*/|//[^\n]*~s',
				fn(array $match) => $match[1] ?? '',
				file_get_contents($path)
			);

			if($code === NULL) {
				$breaches[] = $file.' (illisible sans ses commentaires)';
				continue;
			}

			if(preg_match('/require\(\s*[\'"]puppeteer/', $code) === 0) {
				continue;
			}

			$scripts++;

			if(
				str_contains($code, 'require(\'./'.self::FILTER.'\')') === FALSE or
				preg_match('/\.getDomain\(/', $code) === 0 or
				preg_match('/\.getLaunchArguments\(/', $code) === 0 or
				preg_match('/\.filter\(/', $code) === 0
			) {
				$breaches[] = $file;
			}

		}

		$this->assertTrue($scripts > 0, 'aucun script de '.self::NODE_DIRECTORY.' ne requiert plus puppeteer : si les scripts ont changé de dossier ou de pilote, corriger NODE_DIRECTORY ou le motif dans ce test');

		$this->assertEquals([], $breaches, 'script qui pilote Chrome sans le filtre d\'une instance coupée : requérir ./'.self::FILTER.', lire getDomain(argv), lancer Chrome avec getLaunchArguments() et appeler filter() avant page.goto() : '.implode(' · ', $breaches));

	}

	/** `chemin:Classe::méthode:primitive` rendu à `chemin:Classe::méthode`. */
	private static function getMethodKey(string $site): string {
		return substr($site, 0, strrpos($site, ':'));
	}

	/**
	 * Vrai quand la méthode existe, lit le verrou et porte la sortie attendue, `throw` ou `return`.
	 */
	private function isClosed(string $key, int $exit): bool {

		$body = $this->bodies[$key] ?? NULL;

		if($body === NULL) {
			return FALSE;
		}

		$readsLock = FALSE;
		$exits = FALSE;

		foreach($body as [$type, $text]) {

			if($type === T_STRING and in_array($text, ['isCutOff', 'isSealed'], TRUE)) {
				$readsLock = TRUE;
			}

			if($type === $exit) {
				$exits = TRUE;
			}

		}

		return ($readsLock and $exits);

	}

	/**
	 * Les jetons du corps de `Classe::méthode`, NULL si le source ne la porte pas.
	 */
	private static function getBody(array $tokens, string $method): ?array {

		foreach(self::getFunctions($tokens) as [$open, $close]) {
			if(self::getMethodName($tokens, $open) === $method) {
				return array_slice($tokens, $open, $close - $open + 1);
			}
		}

		return NULL;

	}

	/**
	 * `Classe::méthode` de la fonction ouverte en `$brace`. Le code d'une page, hors de toute classe, se nomme `page`.
	 */
	private static function getMethodName(array $tokens, int $brace): string {

		$class = NULL;

		for($position = $brace; $position >= 0; $position--) {

			if(
				in_array($tokens[$position][0], [T_CLASS, T_TRAIT, T_ENUM], TRUE) and
				$tokens[$position - 1][0] !== T_DOUBLE_COLON and
				$tokens[$position + 1][0] === T_STRING
			) {
				$class = $tokens[$position + 1][1];
				break;
			}

		}

		return ($class === NULL) ? 'page' : $class.'::'.self::getFunctionName($tokens, $brace);

	}

	/**
	 * Les sites de sortie d'un source : `[Classe::méthode, primitive, ligne]`, une fois par méthode et par primitive.
	 *
	 * Une commande se lit dans toute chaine d'un fichier qui lance quelque chose, et pas seulement dans l'appel :
	 * le dépôt compose ses commandes dans une variable, ou dans une méthode voisine de celle qui lance.
	 *
	 * @return array<array{string, string, int}>
	 */
	private static function findSites(array $tokens, bool $isCurl): array {

		$constants = [];
		$launches = FALSE;
		$count = count($tokens);

		foreach($tokens as $position => [$type, $text]) {

			if($type === T_CONST and ($tokens[$position + 2][0] ?? NULL) === '=' and ($tokens[$position + 3][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING) {
				$constants[$tokens[$position + 1][1]] = self::getString($tokens[$position + 3]);
			}

			if($type === '`' or (self::isFunctionCall($tokens, $position) and in_array(self::getCalledName($text), self::SHELL_FUNCTIONS, TRUE))) {
				$launches = TRUE;
			}

		}

		$hits = [];

		for($position = 0; $position < $count; $position++) {

			[$type, $text, $line] = $tokens[$position];

			if($type === T_NEW and str_ends_with($tokens[$position + 1][1] ?? '', 'SoapClient')) {
				$hits[] = [$position, 'SoapClient', $line];
			}

			if(self::isFunctionCall($tokens, $position)) {

				$name = self::getCalledName($text);

				if(($isCurl === FALSE and str_starts_with($name, 'curl_')) or in_array($name, self::NETWORK_FUNCTIONS, TRUE)) {
					$hits[] = [$position, $name, $line];
				}

				if(in_array($name, self::URL_FUNCTIONS, TRUE) or in_array($name, self::SHELL_FUNCTIONS, TRUE)) {

					$closing = \dev\SentinelLib::getClosing($tokens, $position + 1);

					for($argument = $position + 2; $argument < $closing; $argument++) {
						if(preg_match('~^(https?|ftp)://~i', self::getString($tokens[$argument]) ?? '') === 1) {
							$hits[] = [$position, $name, $line];
							break;
						}
					}

				}

			}

			if($launches === FALSE) {
				continue;
			}

			$content = self::getString($tokens[$position]);

			if(
				$content === NULL and
				$type === T_DOUBLE_COLON and
				in_array($tokens[$position - 1][1], ['self', 'static'], TRUE) and
				($tokens[$position + 2][0] ?? NULL) !== '('
			) {
				$content = $constants[$tokens[$position + 1][1] ?? ''] ?? NULL;
			}

			if($content === NULL) {
				continue;
			}

			// Un mot seul n'est une commande qu'en tête d'un tableau ou d'un appel : ailleurs, c'est une clé ou une valeur
			$start = ($type === T_DOUBLE_COLON) ? $position - 2 : $position - 1;

			if(preg_match('~^\S+$~', $content) === 1 and in_array($tokens[$start][0] ?? NULL, ['[', '('], TRUE) === FALSE) {
				continue;
			}

			foreach(self::findCommands($content) as $command) {
				$hits[] = [$position, $command, $line];
			}

			if(preg_match('~(?:^|[|;&(]\s*)(?:/[\w.\-/]*/)?git(?=\s|$)(.*)~s', $content, $match) === 1) {

				$remote = self::findGitRemote($match[1]);

				// La sous-commande suit dans la même chaine, ou dans une chaine voisine de la même instruction
				for($next = $position + 1; $remote === NULL and $next < $count and $tokens[$next][0] !== ';'; $next++) {
					$remote = self::findGitRemote(self::getString($tokens[$next]) ?? '');
				}

				if($remote !== NULL) {
					$hits[] = [$position, 'git '.$remote, $line];
				}

			}

		}

		$functions = self::getFunctions($tokens);
		$sites = [];

		$hasClass = (array_filter($tokens, fn(array $token) => $token[0] === T_CLASS and $token[1] === 'class') !== []);

		foreach($hits as [$position, $primitive, $line]) {

			$method = NULL;

			foreach($functions as [$open, $close]) {
				if($position > $open and $position < $close) {
					$method = self::getMethodName($tokens, $open);
					break;
				}
			}

			// Hors de toute méthode, une classe ne porte que des constantes : un nom de binaire n'y est pas une commande
			if($method === NULL and $hasClass) {
				continue;
			}

			$method ??= 'page';

			$sites[$method.':'.$primitive] ??= [$method, $primitive, $line];

		}

		return array_values($sites);

	}

	/**
	 * Les binaires de `COMMANDS`, et sudo, qu'une chaine nomme en position de commande : en tête, espaces compris, pour
	 * le fragment d'une commande composée derrière un enrobage (`'timeout '.(int)$limit.' node '`), après un tube, un
	 * point-virgule, une esperluette ou une parenthèse, ou après sudo, et suivis d'une option, d'un chemin, d'une sous-commande
	 * et de son option, ou de la fin de la chaine. Un binaire nommé en argument n'en est pas une, ni le mot « node » en tête d'un message.
	 */
	private static function findCommands(string $content): array {

		$commands = [];

		$binaries = implode('|', array_map(fn(string $command) => preg_quote($command, '~'), self::COMMANDS));

		if(preg_match_all('~(?:^\s*|[|;&(]\s*)(sudo\s+)?(?:/[\w.\-/]*/)?(sudo|'.$binaries.')?(?=\s*$|\s+[-/"\'$.]|\s+[a-z]+\s+-)~', $content, $matches, PREG_SET_ORDER) > 0) {

			foreach($matches as $match) {

				if(($match[1] ?? '') !== '') {
					$commands[] = 'sudo';
				}

				if(($match[2] ?? '') !== '') {
					$commands[] = $match[2];
				}

			}

		}

		return array_values(array_unique($commands));

	}

	private static function findGitRemote(string $content): ?string {

		if(preg_match('~^(?:\s*-\S+(?:\s+\S+)?)*?\s*('.implode('|', self::GIT_REMOTE).')(?=\s|$)~', $content, $match) === 1) {
			return $match[1];
		}

		return NULL;

	}

	/**
	 * Un nom suivi d'une parenthèse, qui n'est ni une méthode, ni une déclaration, ni une instanciation.
	 */
	private static function isFunctionCall(array $tokens, int $position): bool {

		return (
			in_array($tokens[$position][0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) and
			($tokens[$position + 1][0] ?? NULL) === '(' and
			in_array($tokens[$position - 1][0] ?? NULL, [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_FUNCTION, T_NEW], TRUE) === FALSE
		);

	}

	private static function getCalledName(string $text): string {
		return strtolower(ltrim($text, '\\'));
	}

}
?>
