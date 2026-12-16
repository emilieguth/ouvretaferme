<?php
namespace law;

/**
 * Les références à un texte de droit que porte le dépôt, relevées sous une forme canonique.
 *
 * Deux familles de citations sont lues :
 *  - les identifiants stables : `LEGIARTI…`, `LEGITEXT…`, `JORFTEXT…`, `JORFARTI…` (Légifrance) et
 *    `BOI-…` (BOFIP, réduit à sa racine, la date de version qui le suit étant une version et non un
 *    autre texte) ;
 *  - les articles cités en toutes lettres, dans les deux ordres que le dépôt emploie,
 *    « article 74 du CGI » et « CGI, art. 74 », ramenés à `<code> <numéro>` (`CGI 74`,
 *    `CGI annexe IV 50 terdecies-0`, `CRPM L741-16`, `PCG 312-1`, `LPF A47 A-1`). Un règlement de
 *    l'ANC se cite par son numéro (« article 121-2 du règlement ANC n° 2020-04 », « ANC 2020-04
 *    art. 121-2 ») et se range sous `ANC <numéro>` (`ANC 2020-04 121-2`).
 *
 * Ce qui n'entre dans aucune de ces formes n'est pas vu : une citation se rend lisible en l'écrivant
 * ainsi, ou par son identifiant Légifrance. Une plage (« 302 bis N à 302 bis R ») ne rend que son
 * premier article.
 */
class CitationLib {

	const DECLARATIONS = ['accounting/law/', 'connector/lawWatch/'];

	const CODES = [
		'CGI' => '(?-i:CGI)|code g[ée]n[ée]ral des imp[ôo]ts',
		'CRPM' => 'code rural(?: et de la p[êe]che maritime)?',
		'CCOM' => 'code de commerce',
		'PCG' => '(?-i:PCG)|plan comptable g[ée]n[ée]ral',
		'CIBS' => '(?-i:CIBS)|code des impositions sur les biens et services',
		'CSS' => 'code de la s[ée]curit[ée] sociale',
		'CMF' => 'code mon[ée]taire et financier',
		'LPF' => '(?-i:LPF)|livre des proc[ée]dures fiscales',
		'ANC' => '(?:r[èe]glement )?(?-i:ANC) (?:n° ?)?\d{4}-\d{2}',
	];

	/**
	 * Le règlement ANC n° 2014-03 est le plan comptable général : l'un de ses articles se range sous
	 * `PCG`, quelle que soit la façon dont il est cité.
	 */
	const ANC_PCG = '2014-03';

	/**
	 * Les adverbes latins de numérotation, du plus long au plus court : `quater` ne doit pas couper
	 * `quaterdecies`.
	 */
	const SUFFIXES = [
		'quaterdecies', 'novodecies', 'octodecies', 'septdecies', 'sexdecies', 'quindecies', 'terdecies', 'duodecies', 'undecies',
		'quatervicies', 'octovicies', 'novovicies', 'septvicies', 'undevicies', 'duovicies', 'quinvicies', 'sexvicies', 'tervicies', 'unvicies',
		'tertricies', 'untricies', 'tricies', 'vicies',
		'quinquies', 'septies', 'octies', 'nonies', 'decies', 'sexies', 'quater', 'bis', 'ter',
	];

	/**
	 * Un identifiant se lit aussi dans une URL encodée (`identifiant%3DBOI-LETTRE-000242-20201230`),
	 * où aucune frontière de mot ne le précède.
	 */
	const IDENTIFIERS = '/(?:\b|(?<=%3D))(?:(?:LEGIARTI|LEGITEXT|JORFTEXT|JORFARTI)\d{12}\b|BOI-[A-Z][A-Z0-9]*(?:-[A-Z0-9]+)*)/';

	/**
	 * Les clés canoniques citées dans un contenu.
	 *
	 * @return string[]
	 */
	public static function extract(string $content): array {

		$keys = [];

		preg_match_all(self::IDENTIFIERS, $content, $matches);

		foreach($matches[0] as $identifier) {
			$keys[] = self::normalizeIdentifier($identifier);
		}

		foreach(self::getArticlePatterns() as $pattern) {

			preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);

			foreach($matches as $match) {
				$keys[] = self::normalizeArticle($match);
			}

		}

		$keys = array_values(array_unique($keys));
		sort($keys);

		return $keys;

	}

	/**
	 * Un BOI se cite avec ou sans la date de sa version (`BOI-TCA-CAEA-20120912`) : la racine est le
	 * texte, la date une version de ce texte.
	 */
	public static function normalizeIdentifier(string $identifier): string {
		return preg_replace('/-\d{8}$/', '', $identifier);
	}

	/**
	 * La date de version d'un BOI cité avec elle, au format AAAA-MM-JJ, ou NULL.
	 */
	public static function getBofipVersion(string $identifier): ?string {

		if(preg_match('/^BOI-.+-(\d{4})(\d{2})(\d{2})$/', $identifier, $match) === 1) {
			return $match[1].'-'.$match[2].'-'.$match[3];
		}

		return NULL;

	}

	protected static function getArticlePatterns(): array {

		static $patterns = NULL;

		if($patterns === NULL) {

			$number = '(?<prefix>(?-i:[LRDA])[.-]? ?)?(?<number>\d+(?:-\d+)*)'
				.'(?<suffix> (?:'.implode('|', self::SUFFIXES).')\b)?(?<zero>-0)?'
				.'(?<letters>(?-i: [A-Z]{1,3}(?:-\d+)?(?![\p{L}])))?(?<letterSuffix> (?:'.implode('|', self::SUFFIXES).')\b)?'
				// Une seconde lettre après le suffixe de la première : « 302 septies A ter A »
				.'(?<lettersAfter>(?-i: [A-Z]{1,3}(?![\p{L}])))?';

			$code = '(?<code>'.implode('|', self::CODES).')';
			$annex = "(?:(?:de l'|à l'|l')?annexe (?<annex>(?-i:IV|I{1,3})) (?:au |du )?)";

			$patterns = [
				// « article 74 du CGI », « l'article 50 terdecies-0 de l'annexe IV au CGI », « article 50
				// terdecies du CGI, annexe IV » : le code suit
				// dans la même proposition, sans autre article entre les deux. Un code qui suit directement
				// une virgule ouvre une citation de la seconde forme (« PCG art. 312-1, CGI art. 42 septies »).
				'/\b(?:articles?|art\.) ?'.$number.'(?<between>(?:(?!\barticles?\b|\bart\.)[^.;:()\n<]){0,40}?)\b(?<!, )'.$annex.'?'.$code.'\b(?:,? annexe (?<annexAfter>(?-i:IV|I{1,3}))\b)?/iu',
				// « CGI, art. 74 », « PCG art. 312-1 », « annexe IV au CGI, art. 50 terdecies-0 ».
				'/'.$annex.'?\b'.$code.',? (?:articles?|art\.) ?'.$number.'/iu',
			];

		}

		return $patterns;

	}

	protected static function normalizeArticle(array $match): string {

		$code = NULL;

		foreach(self::CODES as $name => $pattern) {
			if(preg_match('/^(?:'.$pattern.')$/iu', $match['code']) === 1) {
				$code = $name;
				break;
			}
		}

		if($code === 'ANC') {
			preg_match('/\d{4}-\d{2}/', $match['code'], $regulation);
			$code = ($regulation[0] === self::ANC_PCG) ? 'PCG' : 'ANC '.$regulation[0];
		}

		$annex = ($match['annex'] ?? '') !== '' ? $match['annex'] : ($match['annexAfter'] ?? '');

		if($annex !== '') {
			$code .= ' annexe '.$annex;
		}

		return $code.' '
			.str_replace(['.', '-', ' '], '', $match['prefix'] ?? '')
			.$match['number']
			.strtolower($match['suffix'] ?? '')
			.($match['zero'] ?? '')
			.($match['letters'] ?? '')
			.strtolower($match['letterSuffix'] ?? '')
			.(($match['letterSuffix'] ?? '') !== '' ? ($match['lettersAfter'] ?? '') : '');

	}

	/**
	 * Toutes les citations du dépôt : clé canonique => fichiers qui la portent.
	 *
	 * Lit le PHP et les `.yml`, hors `.claude/` et dépendances. `$tracked` écarte ce que git ne suit
	 * pas, ce que la sentinelle demande ; la veille, qui tourne aussi là où git n'est pas, lit tout.
	 *
	 * @return array<string, string[]>
	 */
	public static function getAll(bool $tracked = TRUE): array {

		$citations = [];

		foreach(['.php', '.yml'] as $suffix) {
			foreach(\dev\SentinelLib::getFiles($suffix, $tracked) as $relative => $path) {

				if(self::isDeclaration($relative)) {
					continue;
				}

				foreach(self::extract(file_get_contents($path)) as $key) {
					$citations[$key][] = $relative;
				}

			}
		}

		ksort($citations);

		return $citations;

	}

	/**
	 * Le registre et ce qui le lit nomment toutes les clés : ils ne sont pas des citations. La veille
	 * vit dans un package à part, que la copie publique n'emporte pas.
	 */
	protected static function isDeclaration(string $relative): bool {
		return array_any(self::DECLARATIONS, fn($directory) => str_starts_with($relative, $directory));
	}

	/**
	 * La date de version des BOI que le dépôt cite avec elle (`BOI-TCA-CAEA-20120912`), par racine.
	 * Cités à plusieurs dates, la plus ancienne : c'est elle que le code risque de suivre encore.
	 *
	 * @return array<string, string>
	 */
	public static function getBofipCitedVersions(): array {

		$versions = [];

		foreach(['.php', '.yml'] as $suffix) {
			foreach(\dev\SentinelLib::getFiles($suffix) as $relative => $path) {

				if(self::isDeclaration($relative)) {
					continue;
				}

				preg_match_all('/(?:\b|(?<=%3D))BOI-[A-Z][A-Z0-9]*(?:-[A-Z0-9]+)*-\d{8}\b/', file_get_contents($path), $matches);

				foreach($matches[0] as $identifier) {
					$root = self::normalizeIdentifier($identifier);
					$date = self::getBofipVersion($identifier);
					if(isset($versions[$root]) === FALSE or $date < $versions[$root]) {
						$versions[$root] = $date;
					}
				}

			}
		}

		return $versions;

	}

	/**
	 * Les lignes d'un fichier qui citent une clé, pour dire où le code dépend d'un texte modifié.
	 *
	 * @return array<int, string> numéro de ligne => ligne
	 */
	public static function getLines(string $path, string $key): array {

		$lines = [];

		foreach(file($path) as $index => $line) {
			if(in_array($key, self::extract($line), TRUE)) {
				$lines[$index + 1] = trim($line);
			}
		}

		return $lines;

	}

}
?>
