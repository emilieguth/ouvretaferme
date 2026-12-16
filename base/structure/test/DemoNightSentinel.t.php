<?php
namespace structure;

/**
 * Le serveur de la démo parle encore la langue de la production qui le remplit.
 *
 * **De quoi c'est l'inventaire.** Ce que la production publie et lit de la démo, dans `DemoExportLib` et
 * `DemoWatchLib`, contre ce que le serveur de la démo en attend : `main/main/conf/demo/depot.sh` (la seule commande
 * de la clé de publication), `nuit.sh` (l'import et la bascule) et `pare-feu.sh` (le pas root de la nuit), que root y
 * recopie, et `main/main/conf/rewrite/demo.cfg` (le vhost), que nginx lit dans l'arbre de la démo. Ni PHP ni test ne
 * tourne sur ce serveur : celui qui renommera un fichier publié, ajoutera un type d'image ou une étape travaillera dans
 * le package, et seule cette sentinelle lui dira que la nuit de la démo refusera la livraison suivante, ou que la veille
 * du matin ne saura plus la lire.
 *
 * Le code PHP fait foi : un écart se corrige dans le fichier du serveur. Entre un script et la procédure d'installation
 * (`README.md` du même dossier), le script fait foi : chemins des copies root, dossiers ouverts à la nuit. Les options de
 * `tar`, `mysql` et `nft` ne se lisent pas ici, elles se prouvent sur le serveur, sortie collée (plan de L3).
 *
 * Lecture seule, rien n'est écrit en base.
 *
 * Lancement : dev/test package=structure file=DemoNightSentinel
 */
class DemoNightSentinelTest extends \Test {

	const DEPOT = 'main/main/conf/demo/depot.sh';
	const NIGHT = 'main/main/conf/demo/nuit.sh';
	const FIREWALL = 'main/main/conf/demo/pare-feu.sh';
	const VHOST = 'main/main/conf/rewrite/demo.cfg';
	const README = 'main/main/conf/demo/README.md';

	/**
	 * Les champs de `DemoWatchLib::FIELDS` que la nuit n'écrit pas, et pourquoi.
	 */
	const NOT_WRITTEN = [
		'head' => 'la démo le lit dans son propre dépôt (DemoWatchLib::getNight())',
	];

	/**
	 * L'arbre de la démo sur son serveur : le vhost y est inclus par une seule ligne, et n'inclut que des fichiers du
	 * dépôt, lus à cet endroit (décidé le 2026-11-15).
	 */
	const TREE = '/var/www/otf-demo/';

	/**
	 * Les fichiers que le vhost inclut hors de l'arbre, et pourquoi.
	 */
	const SYSTEM_INCLUDES = [
		'/etc/nginx/fastcgi_params' => 'posé par le paquet nginx',
	];

	/**
	 * Les chemins de `nuit.sh` que la nuit lit sans les écrire, et pourquoi : l'unité ne les ouvre pas en écriture.
	 */
	const NIGHT_READS = [
		'REFUSALS_FILE' => 'écrit par le pas root (pare-feu.sh), dans un dossier de root',
		'IMPORT_CNF' => 'identifiants MySQL de l\'import, posés par root au temps A',
		'SWITCH_CNF' => 'identifiants MySQL de la bascule, posés par root au temps A',
	];

	public function testDepotAcceptsExactlyTheRemoteCommands(): void {

		// Chaque clause du case se lit en entier, quelle que soit son indentation : un motif à joker, à alternative, sans
		// apostrophes ou suivi de sa commande sur la même ligne accepterait une commande que la comparaison ne voit pas.
		preg_match('#^case .* in$(.*)^esac$#ms', $this->read(self::DEPOT), $case);

		$clauses = array_filter(array_map(trim(...), explode(';;', $case[1] ?? '')), fn(string $clause) => $clause !== '');

		$accepted = [];
		$loose = [];

		foreach($clauses as $clause) {

			$pattern = trim(strtok($clause, "\n"));

			if(preg_match('#^\'([^\']+)\'\)$#', $pattern, $match) === 1) {
				$accepted[] = $match[1];
			} else {
				$loose[] = $pattern;
			}

		}

		$this->assertEquals(['*)'], $loose, 'motif du case de '.self::DEPOT.' qui n\'est pas une chaine exacte entre apostrophes, seule sur sa ligne, hors le refus final `*)`. L\'écrire en entier, une commande par motif : '.implode(' · ', $loose));

		$sent = array_column(DemoExportLib::getRemoteCommands(), 'command');

		$missing = array_values(array_diff($sent, $accepted));
		$extra = array_values(array_diff($accepted, $sent));

		$this->assertEquals([], $missing, 'commande que la production envoie et que '.self::DEPOT.' refuserait, à ajouter à son case : '.implode(' · ', $missing));
		$this->assertEquals([], $extra, 'commande que '.self::DEPOT.' accepte et que la production n\'envoie plus, à retirer de son case : '.implode(' · ', $extra));

	}

	public function testNightStepsAreTheWatchSteps(): void {

		preg_match_all('#^STEP=([a-z]+)$#m', $this->read(self::NIGHT), $matches);

		$this->assertEquals(array_keys(DemoWatchLib::STEPS), $matches[1], 'les étapes de '.self::NIGHT.' ne sont pas celles de DemoWatchLib::STEPS, dans le même ordre : la veille du matin nommerait mal un arrêt. Renommer dans '.self::NIGHT);

	}

	public function testNightWritesTheWatchFields(): void {

		$night = $this->read(self::NIGHT);

		// Sans l'objet jq, il n'y a aucun champ à comparer : le premier échec le dit seul.
		if($this->assertEquals(1, preg_match('#\'def nullable:[^{\n]*\{([^}\n]+)\}\'#', $night, $match), self::NIGHT.' : objet jq du fichier de nuit introuvable (ligne def nullable)')) {

			preg_match_all('#([a-zA-Z]+): #', $match[1], $fields);

			$expected = array_values(array_diff(DemoWatchLib::FIELDS, array_keys(self::NOT_WRITTEN)));

			$this->assertEquals($expected, $fields[1], 'les champs que '.self::NIGHT.' écrit ne sont pas ceux de DemoWatchLib::FIELDS, hors NOT_WRITTEN. DemoWatchLib fait foi : corriger l\'objet jq de '.self::NIGHT.', ou déclarer le champ dans NOT_WRITTEN avec sa raison');

		}

		$this->assertValue(DemoWatchLib::NIGHT_FILE, $night, 'NIGHT_FILE', self::NIGHT.' n\'écrit pas le fichier que la démo lit. DemoWatchLib::NIGHT_FILE fait foi : corriger NIGHT_FILE dans '.self::NIGHT);

	}

	public function testNightExpectsThePublishedFiles(): void {

		$night = $this->read(self::NIGHT);

		$this->assertValue(implode(' ', DemoExportLib::getDataFiles()), $night, 'DATA_FILES', self::NIGHT.' : DATA_FILES n\'est pas DemoExportLib::getDataFiles(), dans le même ordre');
		$this->assertValue(implode(' ', array_keys(DemoExportLib::getDumpFiles())), $night, 'BASES', self::NIGHT.' : BASES n\'est pas la liste des bases de DemoExportLib::getDumpFiles(), dans le même ordre');
		$this->assertValue((string)DemoExportLib::MANIFEST_VERSION, $night, 'MANIFEST_VERSION', self::NIGHT.' : MANIFEST_VERSION n\'est pas DemoExportLib::MANIFEST_VERSION');

		$dumps = array_map(fn(string $base) => $base.'.sql.gz', array_keys(DemoExportLib::getDumpFiles()));
		$this->assertEquals(array_values(DemoExportLib::getDumpFiles()), $dumps, self::NIGHT.' compose le nom d\'un dump par <base>.sql.gz, que DemoExportLib::getDumpFiles() ne suit plus');

	}

	/**
	 * Chaque chemin que la production met dans l'archive passe le motif de la nuit, pour chaque extension : un motif
	 * trop étroit refuserait toute l'archive, et la démo resterait sur ses images de la veille.
	 */
	public function testNightAcceptsEveryPublishedImage(): void {

		$night = $this->read(self::NIGHT);

		$imageTypes = $this->readValue($night, 'IMAGE_TYPES');
		$imageMember = $this->readValue($night, 'IMAGE_MEMBER');

		if($imageTypes !== NULL and $imageMember !== NULL) {

			$types = explode('|', $imageTypes);
			$this->assertEquals($this->sorted(array_keys(DemoExportLib::IMAGE_TYPES)), $this->sorted($types), self::NIGHT.' : IMAGE_TYPES n\'est pas DemoExportLib::IMAGE_TYPES, qui fait foi');

			$pattern = str_replace(['${IMAGE_TYPES}', '\\\\'], [implode('|', $types), '\\'], $imageMember);

			$values = [];

			foreach(array_keys(DemoExportLib::IMAGE_TYPES) as $type) {
				$values[$type] = ['abcdefghij123456789p', 'abcdefghij123456789j#abcdefghi', 'abcdefghij123456789g'];
			}

			$refused = array_values(array_filter(DemoExportLib::getImagePaths($values), fn(string $path) => preg_match('#'.$pattern.'#', $path) !== 1));

			$this->assertEquals([], $refused, 'chemin publié que '.self::NIGHT.' refuserait, son motif IMAGE_MEMBER étant à élargir : '.implode(', ', $refused));

		}

	}

	/**
	 * La nuit reconnait une machine sans pare-feu à l'absence du fichier de refus (décidé le 2026-11-15) : le pas root
	 * rend et retire le fichier que la nuit lit, sans quoi `blocked` vaudrait zéro sous un pare-feu qui refuse.
	 */
	public function testFirewallStepOwnsTheRefusalsFile(): void {

		$file = $this->readValue($this->read(self::NIGHT), 'REFUSALS_FILE');
		if($file !== NULL) {

			$firewall = $this->read(self::FIREWALL);

			$this->assertEquals(1, substr_count($firewall, "\nmv -f ".$file.".tmp ".$file."\n"), self::FIREWALL.' ne rend pas le fichier que '.self::NIGHT.' lit ('.$file.', son REFUSALS_FILE). Les deux scripts se corrigent ensemble : le chemin est aussi celui du README du même dossier');
			$this->assertEquals(1, substr_count($firewall, "\trm -f ".$file."\n"), self::FIREWALL.' ne retire pas '.$file.' quand la table du pare-feu manque : un compteur resté d\'avant ferait passer la machine pour une machine à pare-feu. Corriger le `rm -f` de '.self::FIREWALL);

		}

	}

	/**
	 * Le pas root tient pour tombé un pare-feu dont le fichier de règles existe sans sa table, et pour absent celui qui
	 * n'a pas de fichier : le chemin qu'il teste est celui où la procédure d'installation écrit les règles, sans quoi un
	 * pare-feu tombé se lirait « pas de pare-feu » et `blocked` vaudrait zéro.
	 */
	public function testFirewallStepKnowsTheInstalledRules(): void {

		if($this->assertEquals(1, preg_match('#^\tif \[ -e (/\S+) \]; then\n\t\techo \'[^\n]+\' >&2\n\t\texit 1\n#m', $this->read(self::FIREWALL), $match), self::FIREWALL.' : le refus d\'une table absente sous un fichier de règles présent est introuvable (`if [ -e <fichier de règles> ]; then`, son message, puis `exit 1`)')) {
			$this->assertEquals(1, substr_count($this->read(self::README), "\ncat > ".$match[1]." <<'EOF'\n"), self::README.' n\'écrit pas les règles du pare-feu dans '.$match[1].', que teste '.self::FIREWALL.'. Les deux se corrigent ensemble : le chemin est celui du bloc A4b');
		}

	}

	/**
	 * Ce que root ou la clé de la production exécutent est la copie que chaque script nomme dans son en-tête, jamais le
	 * fichier de l'arbre, que `www-data` réécrit à chaque nuit : la procédure recopie chaque script à cet endroit, et c'est
	 * cette copie que lancent la clé de publication et l'unité de la nuit.
	 *
	 * Le lanceur du dépôt est la ligne entière que le bloc B4b ajoute au fichier de clés, valeurs à remplacer comprises :
	 * le chemin de la copie se lit aussi dans les blocs joués de la bascule, qui ne posent pas la clé d'une installation.
	 */
	public function testInstallCopiesEveryScriptWhereItSays(): void {

		$readme = $this->read(self::README);

		$copies = [];

		$launchers = [
			self::DEPOT => ['\'restrict,from="<adresse de la production>",command="%s" <clé publique de publication>\' >> /var/www/.ssh/authorized_keys;'],
			self::NIGHT => ["\nExecStart=%s\n"],
			self::FIREWALL => ["\nExecStartPre=+%s\n"],
		];

		foreach($launchers as $script => $formats) {

			if($this->assertEquals(1, preg_match('#^\# .*(/usr/local/sbin/otf-[a-z\-]+)#m', $this->read($script), $match), $script.' ne nomme plus sa copie root dans son en-tête (/usr/local/sbin/otf-…)') === FALSE) {
				continue;
			}

			$copy = $match[1];

			$source = self::TREE.$script;

			$this->assertEquals(1, substr_count($readme, 'install -m 0755 -o root -g root '.$source.' '.$copy.' '), self::README.' ne recopie pas '.$script.' de '.$source.' vers '.$copy.', la copie que le script nomme dans son en-tête. Le script fait foi : corriger le bloc B5b, qui le recopie');

			foreach($formats as $format) {
				$launcher = sprintf($format, $copy);
				$this->assertEquals(1, substr_count($readme, $launcher), self::README.' ne lance pas la copie root de '.$script.' ('.trim($launcher).' attendu une fois). Le script fait foi : corriger le bloc du temps B qui la lance');
			}

			$copies[] = $copy;

		}

		// Dans l'autre sens : aucun lanceur de la procédure ne nomme autre chose qu'une de ces copies.
		preg_match_all('#(?:^Exec[A-Za-z]+=[-+!@:]*|command=")(/[^\s"]+)#m', $readme, $matches);

		$outside = array_values(array_diff(array_unique($matches[1]), $copies));
		$this->assertEquals([], $outside, self::README.' fait lancer par une clé ssh ou par une unité un fichier qui n\'est pas la copie root d\'un script : '.implode(', ', $outside).'. Corriger le bloc qui le nomme');

	}

	/**
	 * L'unité de la nuit n'ouvre en écriture que ce que la nuit écrit, et jamais `/etc`, où vivent ses identifiants, les
	 * règles du pare-feu et la configuration de sshd. Chaque chemin absolu que `nuit.sh` déclare en `readonly` est
	 * donc ouvert par l'unité ou déclaré dans NIGHT_READS : un chemin que la nuit se met à écrire ailleurs la ferait
	 * échouer sur le serveur seulement, sous `ProtectSystem=strict`.
	 */
	public function testNightUnitWritesOnlyWhereTheNightWrites(): void {

		if($this->assertEquals(1, preg_match('#\nExecStart=/usr/local/sbin/otf-demo-nuit\n(?:[A-Za-z]+=[^\n]*\n)*?ReadWritePaths=([^\n]+)\n#', $this->read(self::README), $match), self::README.' : le ReadWritePaths= de otf-demo-nuit.service est introuvable (bloc B6a)') === FALSE) {
			return;
		}

		$paths = explode(' ', $match[1]);

		foreach($paths as $path) {
			$this->assertTrue(str_starts_with($path.'/', '/etc/') === FALSE, self::README.' ouvre '.$path.' en écriture à la nuit : ReadWritePaths= ne couvre jamais /etc. Corriger le bloc B6a');
		}

		preg_match_all('#^readonly ([A-Z_]+)=(/\S+)$#m', $this->read(self::NIGHT), $matches);
		$declared = array_combine($matches[1], $matches[2]);

		$this->assertTrue($declared !== [], self::NIGHT.' ne déclare plus aucun chemin en readonly : la lecture de ses chemins est à revoir');

		$covered = [];

		foreach($declared as $name => $file) {

			$owners = array_values(array_filter($paths, fn(string $path) => str_starts_with($file.'/', $path.'/')));
			$covered = array_merge($covered, $owners);

			if(array_key_exists($name, self::NIGHT_READS)) {
				$this->assertEquals([], $owners, 'NIGHT_READS déclare '.$name.' ('.$file.') lu seulement, alors que le ReadWritePaths= de '.self::README.' l\'ouvre en écriture. Le script fait foi : retirer l\'entrée de NIGHT_READS si la nuit l\'écrit, sinon corriger le bloc B6a');
			} else {
				$this->assertEquals(1, count($owners), self::README.' : '.$name.' de '.self::NIGHT.' ('.$file.') doit tenir sous un chemin, et un seul, du ReadWritePaths= de otf-demo-nuit.service. Le script fait foi : corriger le bloc B6a, ou déclarer le chemin dans NIGHT_READS avec sa raison si la nuit ne fait que le lire');
			}

		}

		$unused = array_values(array_diff($paths, $covered));
		$this->assertEquals([], $unused, self::README.' ouvre en écriture à la nuit un chemin que '.self::NIGHT.' ne déclare pas : '.implode(', ', $unused).'. Le retirer du ReadWritePaths= du bloc B6a');

		$stale = array_values(array_diff(array_keys(self::NIGHT_READS), array_keys($declared)));
		$this->assertEquals([], $stale, 'NIGHT_READS déclare un chemin que '.self::NIGHT.' ne porte plus : '.implode(', ', $stale).'. Retirer l\'entrée');

	}

	public function testVhostServesThePublishedImages(): void {

		if($this->assertEquals(1, preg_match('#location ~ \^/\(\?:([a-z|\-]+)\)/ \{#', $this->read(self::VHOST), $match), self::VHOST.' : location des types d\'images du vhost media introuvable')) {
			$this->assertEquals($this->sorted(array_keys(DemoExportLib::IMAGE_TYPES)), $this->sorted(explode('|', $match[1])), self::VHOST.' : les types servis par media ne sont pas DemoExportLib::IMAGE_TYPES, qui fait foi : corriger le location du vhost');
		}

	}

	public function testVhostIncludesOnlyTreeFiles(): void {

		preg_match_all('#^\s*include\s+([^;]+);#m', $this->read(self::VHOST), $matches);

		$fromTree = array_values(array_unique(array_filter($matches[1], fn(string $file) => str_starts_with($file, self::TREE))));
		$this->assertTrue($fromTree !== [], self::VHOST.' n\'inclut aucun fichier de '.self::TREE.' : la lecture de ses include est à revoir');

		$outside = array_values(array_diff(array_unique($matches[1]), $fromTree, array_keys(self::SYSTEM_INCLUDES)));
		$this->assertEquals([], $outside, self::VHOST.' inclut un fichier qui n\'est ni dans '.self::TREE.' ni déclaré dans SYSTEM_INCLUDES, donc absent d\'un serveur qui ne porte qu\'une ligne d\'inclusion : '.implode(', ', $outside));

		$unused = array_values(array_diff(array_keys(self::SYSTEM_INCLUDES), $matches[1]));
		$this->assertEquals([], $unused, 'SYSTEM_INCLUDES déclare un fichier que '.self::VHOST.' n\'inclut plus : '.implode(', ', $unused));

		foreach($fromTree as $file) {
			$source = substr($file, strlen(self::TREE));
			$this->assertTrue(is_file(LIME_DIRECTORY.'/'.$source), self::VHOST.' inclut '.$file.', absent du dépôt : '.$source);
		}

	}

	/**
	 * La valeur d'un `readonly` de la nuit, ou NULL après un échec qui nomme celui qui manque : l'appelant ne compare
	 * alors rien, pour que l'absence se lise en un seul message.
	 */
	private function readValue(string $content, string $name): ?string {

		if($this->assertEquals(1, preg_match('#^readonly '.$name.'=(\S.*)$#m', $content, $match), self::NIGHT.' : readonly '.$name.' introuvable') === FALSE) {
			return NULL;
		}

		$value = $match[1];

		if(preg_match('#^([\'"])(.*)\1$#', $value, $quoted) === 1) {
			return $quoted[2];
		}

		return $value;

	}

	private function assertValue(string $expected, string $content, string $name, string $message): void {

		$value = $this->readValue($content, $name);

		if($value !== NULL) {
			$this->assertEquals($expected, $value, $message);
		}

	}

	private function sorted(array $values): array {

		sort($values);

		return $values;

	}

	private function read(string $file): string {

		$content = file_get_contents(LIME_DIRECTORY.'/'.$file);

		if($content === FALSE) {
			throw new \Exception($file.' illisible');
		}

		return $content;

	}

}
?>
