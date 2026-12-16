<?php
namespace media;

/**
 * Ghostscript lancé sur un fichier qui vient de l'extérieur, avec des bornes que le noyau applique.
 *
 * `timeout` seul ne borne rien sous le profil AppArmor que Ubuntu pose sur gs : le profil refuse les
 * signaux de `timeout` et de PHP, gs survit à `proc_terminate()` et `proc_close()` l'attend sans fin.
 * Le temps de calcul est donc borné par `prlimit --cpu`, qui ne passe par aucun signal envoyé d'un autre
 * processus, une sortie coupée l'arrête par SIGPIPE, que gs se fait à lui-même en écrivant dans le tube fermé,
 * et la lecture de la sortie a sa propre date limite.
 */
class GhostscriptLib {

	// Plafonds par défaut de l'espace d'adressage et de la taille d'un fichier écrit par gs.
	const MEMORY = 256 * 1024 * 1024;
	const FILE_SIZE = 16 * 1024 * 1024;

	// Préfixe du répertoire privé créé quand l'appelant n'en donne pas.
	const DIRECTORY = 'gs-';

	// Les bornes de getTextPages() : le temps de calcul, la taille du texte d'une page, et ce qu'une page
	// doit porter pour que son texte fasse foi.
	const TEXT_TIMEOUT = 30;
	const TEXT_PAGE_SIZE = 2 * 1024 * 1024;
	const TEXT_PAGE_MIN = 50;
	const TEXT_IMAGE_WIDTH = 1000;
	const TEXT_BANNER_RATIO = 4;

	// Les bornes de getPages() : la taille totale des pages découpées, que PHP charge ensemble.
	const PAGES_SIZE = 32 * 1024 * 1024;

	// L'âge, en secondes, au-delà duquel un répertoire privé n'appartient plus à aucun appel en cours.
	const ABANDONED_AFTER = 3600;

	/**
	 * Le code de sortie de `timeout` quand son délai est passé et que gs s'arrête avant le SIGKILL de `-k`.
	 * Tué par ce SIGKILL, ou avant le délai par SIGXCPU de `--cpu` ou SIGXFSZ de `--fsize`, gs fait relancer
	 * le signal par `timeout` sur lui-même, et proc_get_status() rend alors -1 pour `exitcode`, et non 128 plus le signal,
	 * comme un shell l'afficherait (mesuré dans le conteneur le 2026-11-03). run() rend aussi le délai en -1 :
	 * tout arrêt par une borne se lit alors comme sa propre date limite. La borne `--as` n'arrête pas gs : en
	 * manque de mémoire il sort de lui-même en erreur (code 1), et sous une borne trop basse pour
	 * démarrer, `timeout` rend 127, comme pour un binaire absent.
	 */
	const CODE_TIMEOUT = 124;

	/**
	 * Lance gs avec `$arguments`, sans shell, pendant au plus `$timeout` secondes de calcul, et rend
	 * `['code', 'output', 'cut']` : `code` à -1 quand le processus n'a pas fini, arrêté par une de ses
	 * bornes (CODE_TIMEOUT) ou par la date limite de lecture, `output` borné à
	 * `$lengthMax` octets, `cut` vrai quand la borne a coupé la sortie, ce qui arrête le processus.
	 * NULL quand le processus ne se lance pas (répertoire privé, liste des descripteurs, proc_open). Un gs
	 * absent rend le code 127 de `timeout`.
	 *
	 * Ce qui se lit dépend de `$stdoutFile` et `$withStderr` :
	 * - ni l'un ni l'autre, la sortie standard seule ;
	 * - `$withStderr` seul, la sortie standard et l'erreur standard mêlées, dans l'ordre où gs les écrit ;
	 * - `$stdoutFile`, la sortie standard va dans ce fichier, sous la borne `$fileSize`, et se lit
	 *   l'erreur standard si `$withStderr`, rien sinon.
	 *
	 * Le processus tourne dans `$directory`, qui est aussi son répertoire temporaire : sous `-dSAFER`,
	 * gs peut sinon lire et écrire tout le répertoire temporaire de la machine. Sans `$directory`, un
	 * répertoire privé est créé puis effacé avant de rendre la main. L'environnement se réduit à PATH,
	 * TMPDIR et `$environment`, qui ne peut remplacer aucun des deux.
	 */
	public static function run(
		array $arguments,
		int $timeout,
		int $lengthMax,
		?string $stdoutFile = NULL,
		bool $withStderr = FALSE,
		array $environment = [],
		int $memory = self::MEMORY,
		int $fileSize = self::FILE_SIZE,
		?string $directory = NULL
	): ?array {

		return self::execute(['gs', ...$arguments], $timeout, $lengthMax, $stdoutFile, $withStderr, $environment, $memory, $fileSize, $directory);

	}

	/**
	 * Le texte d'un PDF lu par `txtwrite` sur la sortie standard, au résultat de run(). Le PDF passe par une
	 * copie dans le répertoire privé du processus : le profil AppArmor que Ubuntu pose sur gs refuse de lire
	 * un fichier hors des répertoires qu'il admet, dont le stockage (`Permission denied`, code 1).
	 */
	public static function getText(string $pdf, int $timeout, int $lengthMax): ?array {

		$directory = sys_get_temp_dir().'/'.self::DIRECTORY.bin2hex(random_bytes(8));

		if(mkdir($directory, 0700) === FALSE) {
			return NULL;
		}

		try {

			file_put_contents($directory.'/document.pdf', $pdf);

			// gs écrit ses messages sur la sortie standard, au code 0 sur un PDF qu'il répare : ils ne se mêlent pas au texte
			return self::run(['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sstdout=%stderr', '-sDEVICE=txtwrite', '-sOutputFile=-', 'document.pdf'], $timeout, $lengthMax, directory: $directory);

		} finally {
			self::deleteDirectory($directory);
		}

	}

	/**
	 * Le texte de chaque page d'un PDF, lu sur le serveur (`txtwrite`), ou NULL quand il ne suffit pas à
	 * lire le document et qu'une lecture par l'image (OCR) doit le remplacer :
	 * - gs ne finit pas en succès, ou une page dépasse sa borne ;
	 * - une page porte moins de `TEXT_PAGE_MIN` lettres ou chiffres, scannée ou faite d'images ;
	 * - le PDF porte une image d'au moins `TEXT_IMAGE_WIDTH` pixels de large, ou dont la largeur ne se lit
	 *   pas : une page scannée sous une couche de texte partielle, un en-tête ou un tampon en image, dont
	 *   l'OCR lit ce que le texte ne porte pas (mesuré sur 428 justificatifs de la dev le 2026-11-14 : 2,4 %
	 *   des justificatifs perdent une valeur sans ce critère, au lieu de 4,9 %). Une image large en bandeau, au
	 *   moins `TEXT_BANNER_RATIO` fois plus large que haute, un logo en tête de page, ne compte pas quand
	 *   `$bannerSkipped` reçoit les pages et rend vrai : l'appelant juge que leur texte suffit malgré lui.
	 *
	 * Le dictionnaire d'une image se lit toujours en clair dans le fichier, une image étant un flux et un
	 * flux ne se rangeant jamais dans un flux d'objets (ISO 32000-1, 7.5.7). Une image en ligne, dans le
	 * contenu compressé d'une page, ne se voit pas : la norme la réserve aux images de quelques kilo-octets.
	 *
	 * @return string[]|null
	 */
	public static function getTextPages(string $pdf, ?\Closure $bannerSkipped = NULL): ?array {

		$hasBanner = FALSE;

		if(self::hasLargeImage($pdf, $hasBanner) or ($hasBanner and $bannerSkipped === NULL)) {
			return NULL;
		}

		$directory = sys_get_temp_dir().'/'.self::DIRECTORY.bin2hex(random_bytes(8));

		if(mkdir($directory, 0700) === FALSE) {
			return NULL;
		}

		try {

			file_put_contents($directory.'/document.pdf', $pdf);

			// Une page par fichier : `txtwrite` ne sépare pas les pages sur la sortie standard
			$output = self::run(['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=txtwrite', '-sOutputFile=page-%d.txt', 'document.pdf'], self::TEXT_TIMEOUT, 1024, directory: $directory, fileSize: self::TEXT_PAGE_SIZE);

			if($output === NULL or $output['code'] !== 0 or $output['cut']) {
				return NULL;
			}

			$pages = [];

			while(is_file($directory.'/page-'.(count($pages) + 1).'.txt')) {
				$pages[] = (string)file_get_contents($directory.'/page-'.(count($pages) + 1).'.txt');
			}

		} finally {
			self::deleteDirectory($directory);
		}

		if(
			$pages === [] or
			array_any($pages, fn(string $page) => preg_match_all('/[\p{L}\p{N}]/u', $page) < self::TEXT_PAGE_MIN) or
			($hasBanner and $bannerSkipped($pages) !== TRUE)
		) {
			return NULL;
		}

		return $pages;

	}

	/**
	 * Chaque page d'un PDF, son texte (`txtwrite`) et la page seule en PDF (`pdfwrite`), ou NULL quand gs
	 * ne finit pas en succès sur l'un ou l'autre, qu'une borne coupe, ou que les deux passes ne comptent
	 * pas les mêmes pages. Sans les critères de getTextPages() : le texte sert ici à reconnaître la page,
	 * jamais à la remplacer par une lecture de l'image, et une page qui porte un tampon en image reste
	 * lisible par ses lignes de texte.
	 *
	 * `pdfwrite` réécrit la page, et une signature électronique du fichier ne la suit pas.
	 *
	 * Les pages se comptent sur la passe du texte, bornée à `$pagesMax + 1` : au-delà, `$tooMany` le dit et
	 * rien d'autre ne se calcule ni ne se charge. Les pages découpées se chargent ensuite si leur taille
	 * totale tient sous `PAGES_SIZE`. Sans `$split`, seule la passe du texte se joue, et `pdf` vaut NULL.
	 *
	 * @return array<array{text: string, pdf: ?string}>|null
	 */
	public static function getPages(string $pdf, int $pagesMax, bool &$tooMany = FALSE, bool $split = TRUE): ?array {

		$directory = sys_get_temp_dir().'/'.self::DIRECTORY.bin2hex(random_bytes(8));

		if(mkdir($directory, 0700) === FALSE) {
			return NULL;
		}

		try {

			file_put_contents($directory.'/document.pdf', $pdf);

			// `-dLastPage` borne le travail : au-delà, le document n'est pas celui qu'on attend.
			$arguments = ['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-dLastPage='.($pagesMax + 1)];

			$tooMany = FALSE;

			$text = self::run([...$arguments, '-sDEVICE=txtwrite', '-sOutputFile=page-%d.txt', 'document.pdf'], self::TEXT_TIMEOUT, 1024, directory: $directory, fileSize: self::TEXT_PAGE_SIZE);

			if($text === NULL or $text['code'] !== 0 or $text['cut']) {
				return NULL;
			}

			if(is_file($directory.'/page-'.($pagesMax + 1).'.txt')) {
				$tooMany = TRUE;
				return NULL;
			}

			if($split === FALSE) {

				$pages = [];

				while(is_file($directory.'/page-'.(count($pages) + 1).'.txt')) {
					$pages[] = [
						'text' => (string)file_get_contents($directory.'/page-'.(count($pages) + 1).'.txt'),
						'pdf' => NULL,
					];
				}

				return ($pages === []) ? NULL : $pages;

			}

			$split = self::run([...$arguments, '-sDEVICE=pdfwrite', '-sOutputFile=page-%d.pdf', 'document.pdf'], self::TEXT_TIMEOUT, 1024, directory: $directory);

			if($split === NULL or $split['code'] !== 0 or $split['cut']) {
				return NULL;
			}

			// La taille se lit sur le disque avant tout chargement : une image partagée par chaque page du
			// document se recopie dans chacune.
			$size = 0;

			for($number = 1; is_file($directory.'/page-'.$number.'.pdf'); $number++) {
				$size += filesize($directory.'/page-'.$number.'.pdf');
			}

			if($size > self::PAGES_SIZE) {
				return NULL;
			}

			$pages = [];

			while(is_file($directory.'/page-'.(count($pages) + 1).'.pdf')) {

				$number = count($pages) + 1;

				if(is_file($directory.'/page-'.$number.'.txt') === FALSE) {
					return NULL;
				}

				$pages[] = [
					'text' => (string)file_get_contents($directory.'/page-'.$number.'.txt'),
					'pdf' => (string)file_get_contents($directory.'/page-'.$number.'.pdf'),
				];

			}

		} finally {
			self::deleteDirectory($directory);
		}

		return ($pages === []) ? NULL : $pages;

	}

	/**
	 * Vrai quand une image du PDF est large, ou que sa largeur ne se lit pas comme un nombre (une référence
	 * à un autre objet) : au moindre doute, le texte local ne fait pas foi. Une image large en bandeau, de
	 * hauteur lue comme un seul nombre, ne compte pas ici : `$hasBanner` le dit, et `getTextPages()` décide.
	 */
	private static function hasLargeImage(string $pdf, bool &$hasBanner): bool {

		// Un nom écrit en échappements (`/Im#61ge`) échapperait au motif : au moindre, le fichier part à l'OCR
		if(preg_match('/\/[A-Za-z]*#[0-9A-Fa-f]{2}/', $pdf) === 1) {
			return TRUE;
		}

		preg_match_all('/\/Subtype\s*\/Image/', $pdf, $images, PREG_OFFSET_CAPTURE);

		foreach($images[0] as [, $offset]) {

			// Le dictionnaire de l'image entoure son `/Subtype` : sa largeur est entre le `<<` qui précède et le `>>` qui suit
			$start = strrpos(substr($pdf, max(0, $offset - 2000), min(2000, $offset)), '<<');
			$end = strpos($pdf, '>>', $offset);

			if($start === FALSE or $end === FALSE) {
				return TRUE;
			}

			$dictionary = substr($pdf, max(0, $offset - 2000) + $start, $end - (max(0, $offset - 2000) + $start));

			// Chaque `/Width` compte, un dictionnaire qui en porte deux ne laissant pas savoir laquelle gs retient
			preg_match_all('/\/Width\s+(\d++)(\s+\d+\s+R)?/', $dictionary, $widths, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

			if($widths === []) {
				return TRUE;
			}

			preg_match_all('/\/Height\s+(\d++)(\s+\d+\s+R)?/', $dictionary, $heights, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

			foreach($widths as $width) {

				if($width[2] !== NULL) {
					return TRUE;
				}

				if((int)$width[1] < self::TEXT_IMAGE_WIDTH) {
					continue;
				}

				if(
					count($widths) === 1 and count($heights) === 1 and $heights[0][2] === NULL and
					(int)$width[1] >= self::TEXT_BANNER_RATIO * (int)$heights[0][1]
				) {
					$hasBanner = TRUE;
					continue;
				}

				return TRUE;

			}

		}

		return FALSE;

	}

	/**
	 * Le corps de run(), pour toute commande : les tests y éprouvent les bornes sur des processus que gs
	 * ne sait pas imiter, un qui échappe aux signaux de `timeout` ou qui liste ses descripteurs.
	 */
	private static function execute(array $command, int $timeout, int $lengthMax, ?string $stdoutFile, bool $withStderr, array $environment, int $memory, int $fileSize, ?string $directory): ?array {

		if($directory !== NULL) {
			return self::executeIn($command, $timeout, $lengthMax, $stdoutFile, $withStderr, $environment, $memory, $fileSize, $directory);
		}

		$directory = sys_get_temp_dir().'/'.self::DIRECTORY.bin2hex(random_bytes(8));

		if(mkdir($directory, 0700) === FALSE) {
			return NULL;
		}

		try {
			return self::executeIn($command, $timeout, $lengthMax, $stdoutFile, $withStderr, $environment, $memory, $fileSize, $directory);
		} finally {
			self::deleteDirectory($directory);
		}

	}

	private static function executeIn(array $command, int $timeout, int $lengthMax, ?string $stdoutFile, bool $withStderr, array $environment, int $memory, int $fileSize, string $directory): ?array {

		$descriptors = [
			0 => ['file', '/dev/null', 'r'],
		];

		// `$descriptorRead` est le descripteur dont le tube se lit, NULL quand rien ne se lit.
		if($stdoutFile === NULL) {

			$descriptors[1] = ['pipe', 'w'];
			$descriptors[2] = $withStderr ? ['redirect', 1] : ['file', '/dev/null', 'w'];
			$descriptorRead = 1;

		} else {

			$descriptors[1] = ['file', $stdoutFile, 'w'];

			if($withStderr) {
				$descriptors[2] = ['pipe', 'w'];
				$descriptorRead = 2;
			} else {
				$descriptors[2] = ['file', '/dev/null', 'w'];
				$descriptorRead = NULL;
			}

		}

		$descriptorsOpen = scandir('/proc/self/fd');

		// Sans la liste, les connexions authentifiées à la base et à Redis passeraient au processus : rien ne se lance.
		if($descriptorsOpen === FALSE) {
			return NULL;
		}

		foreach($descriptorsOpen as $descriptor) {
			if(ctype_digit($descriptor) and (int)$descriptor > 2) {
				$descriptors[(int)$descriptor] = ['file', '/dev/null', 'r'];
			}
		}

		$pipes = [];

		// PHP ignore SIGPIPE et la disposition passe à l'exec : gs, qui ne s'arrête pas sur EPIPE, écrirait alors dans
		// le tube fermé par la coupure jusqu'à sa borne de calcul. `env --default-signal` la remet par défaut, et le
		// noyau tue gs à sa première écriture, par un signal qu'il se fait à lui-même, que le profil AppArmor ne filtre pas.
		$process = proc_open(
			['prlimit', '--as='.$memory, '--cpu='.$timeout.':'.($timeout + 2), '--fsize='.$fileSize, '--core=0', 'env', '--default-signal=PIPE', 'timeout', '-k', '2', (string)$timeout, ...$command],
			$descriptors,
			$pipes,
			$directory,
			['PATH' => '/usr/bin:/bin', 'TMPDIR' => $directory] + $environment
		);

		if(is_resource($process) === FALSE) {
			return NULL;
		}

		$pipe = ($descriptorRead === NULL) ? NULL : $pipes[$descriptorRead];

		if($pipe !== NULL) {
			stream_set_blocking($pipe, FALSE);
		}

		// Le délai de timeout, sa mise à mort deux secondes après, et une marge.
		$deadline = hrtime(TRUE) + ($timeout + 2 + 3) * 1000000000;
		$output = '';
		$code = -1;
		$finished = FALSE;

		while(strlen($output) <= $lengthMax and hrtime(TRUE) < $deadline) {

			if($pipe === NULL) {
				usleep(100000);
			} else {

				$read = [$pipe];
				$write = NULL;
				$except = NULL;

				if(stream_select($read, $write, $except, 0, 100000) > 0) {
					$output .= (string)fread($pipe, $lengthMax + 1);
				}

			}

			// proc_get_status() ne rend le code de sortie qu'une fois.
			$status = proc_get_status($process);

			if($status['running'] === FALSE) {

				if($pipe !== NULL) {
					$output .= (string)stream_get_contents($pipe, $lengthMax + 1);
				}

				$code = ($status['exitcode'] === self::CODE_TIMEOUT) ? -1 : $status['exitcode'];
				$finished = TRUE;
				break;

			}

		}

		// timeout reçoit SIGTERM et le passe à gs, qu'il tue deux secondes plus tard s'il dure : tué, timeout laisserait gs orphelin.
		// Un gs qui refuse ces signaux s'arrête à sa prochaine écriture dans le tube fermé, ou s'il n'écrit plus, à sa borne de calcul.
		if($finished === FALSE) {
			proc_terminate($process);
		}

		if($pipe !== NULL) {
			fclose($pipe);
		}

		proc_close($process);

		return [
			'code' => $code,
			'output' => substr($output, 0, $lengthMax),
			'cut' => (strlen($output) > $lengthMax),
		];

	}

	/**
	 * Les répertoires privés que gs a laissés depuis plus d'une heure : un dépassement de mémoire de PHP
	 * saute le `finally` qui les efface. Rend le nombre de répertoires effacés.
	 */
	public static function deleteAbandoned(): int {

		$deleted = 0;

		foreach(glob(sys_get_temp_dir().'/'.self::DIRECTORY.'*', GLOB_ONLYDIR) as $directory) {

			if(
				preg_match('/^'.preg_quote(self::DIRECTORY, '/').'[0-9a-f]{16}$/', basename($directory)) === 1 and
				filemtime($directory) < \Clock::timestamp() - self::ABANDONED_AFTER
			) {
				self::deleteDirectory($directory);
				$deleted++;
			}

		}

		return $deleted;

	}

	// Ce que gs aurait écrit dans le répertoire s'efface avec lui, un lien sans être suivi.
	private static function deleteDirectory(string $directory): void {

		foreach(scandir($directory) as $name) {
			if($name !== '.' and $name !== '..' and (is_link($directory.'/'.$name) or is_file($directory.'/'.$name))) {
				unlink($directory.'/'.$name);
			}
		}

		rmdir($directory);

	}

}
?>
