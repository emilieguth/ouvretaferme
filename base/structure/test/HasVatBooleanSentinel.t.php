<?php
namespace structure;

/**
 * Test-sentinelle : la réponse à la TVA ne part jamais telle quelle dans un appel.
 *
 * `structureConfiguration.hasVat` est nullable depuis le 2026-09-13 : NULL dit que la structure n'a
 * pas encore répondu à la question, et l'onboarding a besoin de ces trois états. Partout ailleurs,
 * la TVA est un booléen — une structure qui n'a pas dit oui n'est pas assujettie — et les dizaines
 * de méthodes qui la reçoivent la déclarent `bool`. Une valeur à trois états passée à l'une d'elles
 * ne rate pas discrètement : elle jette la page en TypeError.
 *
 * Trois écrans sont tombés en production le 2026-09-20 pour cette seule raison (affectation
 * bancaire, saisie d'écriture, grille d'affectation), et les 82 structures sans réponse de la base
 * de dev portent toutes des produits, donc des écrans de vente exposés au même défaut. La règle
 * n'atteindrait pas celui qui écrira le prochain appel dans un an ; ce test, si.
 *
 * Il refuse `conf()['hasVat']` et `ConfigurationLib::getConfigurationForDate(…, 'hasVat', …)` en
 * position d'argument. Les deux formes rendent `?bool` et restent légitimes partout ailleurs : dans
 * une condition, comparées à TRUE ou FALSE, castées, ou affectées à qui sait lire l'absence de
 * réponse. Ce qui attend un booléen appelle `Structure::hasVat()` ou, quand la date compte,
 * `ConfigurationLib::getHasVatByDate()`.
 *
 * Lancement : dev/test package=structure file=HasVatBooleanSentinel
 */
class HasVatBooleanSentinelTest extends \Test {

	/**
	 * Les jetons qui prolongent une chaîne d'accès vers la gauche : `$eStructure['structure']->`,
	 * `$this->eStructure->`, `\structure\ConfigurationLib::`.
	 */
	private const CHAIN = [T_VARIABLE, T_STRING, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NS_SEPARATOR, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER];

	/** Les mots-clés dont la parenthèse porte une condition, et non les arguments d'un appel. */
	private const KEYWORDS = [T_IF, T_ELSEIF, T_WHILE, T_SWITCH, T_MATCH, T_FOREACH, T_FOR, T_RETURN, T_ECHO, T_PRINT];

	/**
	 * Les appels fautifs d'un code, sous la forme `ligne (texte)`.
	 * @return string[]
	 */
	private function scan(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$count = count($tokens);
		$found = [];

		for($i = 0; $i < $count; $i++) {

			$end = $this->getSourceEnd($tokens, $i);

			if($end === NULL) {
				continue;
			}

			$start = $this->getChainStart($tokens, $i);

			if($this->isArgument($tokens, $start, $end)) {
				$found[] = $tokens[$i][2].' ('.$tokens[$i][1].')';
			}

		}

		return $found;

	}

	/**
	 * La position du dernier jeton d'une lecture de `hasVat` ouverte en `$i`, ou NULL si `$i` n'en
	 * ouvre pas une. `conf()` se lit à son index 'hasVat', `getConfigurationForDate()` à sa parenthèse qui le porte.
	 */
	private function getSourceEnd(array $tokens, int $i): ?int {

		if($tokens[$i][0] !== T_STRING or ($tokens[$i + 1][0] ?? NULL) !== '(') {
			return NULL;
		}

		$closing = \dev\SentinelLib::getClosing($tokens, $i + 1);

		$arguments = [];

		for($j = $i + 2; $j < $closing; $j++) {
			$arguments[] = $tokens[$j][1];
		}

		return match($tokens[$i][1]) {
			'conf' => (
				($tokens[$closing + 1][0] ?? NULL) === '[' and
				($tokens[$closing + 2][1] ?? NULL) === "'hasVat'" and
				($tokens[$closing + 3][0] ?? NULL) === ']'
			) ? $closing + 3 : NULL,
			'getConfigurationForDate' => in_array("'hasVat'", $arguments, TRUE) ? $closing : NULL,
			default => NULL,
		};

	}

	/** La position du premier jeton de la chaîne d'accès qui mène à l'appel ouvert en `$i`. */
	private function getChainStart(array $tokens, int $i): int {

		$start = $i;

		while($start > 0) {

			$previous = $start - 1;
			$type = $tokens[$previous][0];

			if($type === ']' or $type === ')') {

				// Une chaîne peut traverser un index ou un appel : `$e['structure']->`, `getConnected()->`
				$opening = $this->getOpening($tokens, $previous);

				if($opening === NULL) {
					return $start;
				}

				$start = $opening;
				continue;

			}

			if(in_array($type, self::CHAIN, TRUE) === FALSE) {
				return $start;
			}

			$start = $previous;

		}

		return $start;

	}

	/** La position du jeton qui ouvre la parenthèse ou le crochet fermé en `$position`. */
	private function getOpening(array $tokens, int $position): ?int {

		$depth = 0;

		for($i = $position; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === ')' or $type === ']') {
				$depth++;
			} else if($type === '(' or $type === '[') {

				$depth--;

				if($depth === 0) {
					return $i;
				}

			}

		}

		return NULL;

	}

	/** L'expression bornée par `$start` et `$end` occupe-t-elle à elle seule une place d'argument ? */
	private function isArgument(array $tokens, int $start, int $end): bool {

		$before = $tokens[$start - 1][0] ?? NULL;
		$after = $tokens[$end + 1][0] ?? NULL;

		if(($before !== '(' and $before !== ',') or ($after !== ',' and $after !== ')')) {
			return FALSE;
		}

		$opening = $this->getEnclosing($tokens, $start);

		if($opening === NULL) {
			return FALSE;
		}

		$name = $tokens[$opening - 1] ?? NULL;

		if($name === NULL or in_array($name[0], self::KEYWORDS, TRUE)) {
			return FALSE;
		}

		// Une assertion prend ce qu'on lui donne et le compare : c'est même ainsi que l'absence de
		// réponse se contrôle, `assertEquals(NULL, getConfigurationForDate(…, 'hasVat', …))`.
		if($name[0] === T_STRING and str_starts_with($name[1], 'assert')) {
			return FALSE;
		}

		return ($name[0] === T_STRING or $name[0] === T_VARIABLE or $name[0] === ']' or $name[0] === ')');

	}

	/** La position de la parenthèse qui englobe l'expression commençant en `$start`. */
	private function getEnclosing(array $tokens, int $start): ?int {

		$depth = 0;

		for($i = $start - 1; $i >= 0; $i--) {

			$type = $tokens[$i][0];

			if($type === ')' or $type === ']') {
				$depth++;
			} else if($type === '(' or $type === '[') {

				if($depth === 0) {
					return ($type === '(') ? $i : NULL;
				}

				$depth--;

			}

		}

		return NULL;

	}

	/**
	 * Les fichiers PHP du dépôt, indexés par leur chemin depuis le package. `perso/` porte les
	 * scripts locaux de chacun, hors git, que le contrôle de CLAUDE.md exclut aussi.
	 * @return array<string, string>
	 */
	private function getFiles(): array {

		$files = [];

		foreach(\Package::getList() as $package => $app) {

			$path = \Package::getPath($package);

			if(is_dir($path) === FALSE) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

			foreach($iterator as $file) {

				if(
					str_ends_with($file->getFilename(), '.php') === FALSE or
					str_contains($file->getPathname(), '/nodejs/') or
					str_contains($file->getPathname(), '/perso/') or
					fnmatch('*Sentinel*.t.php', $file->getFilename())
				) {
					continue;
				}

				$files[$package.'/'.substr($file->getPathname(), strlen($path) + 1)] = $file->getPathname();

			}

		}

		ksort($files);

		return $files;

	}

	/** Aucun fichier du dépôt ne passe la réponse à la TVA en argument. */
	public function testNoNullableHasVatPassedAsArgument(): void {

		$found = [];

		foreach($this->getFiles() as $relative => $path) {

			foreach($this->scan(file_get_contents($path)) as $call) {
				$found[] = $relative.':'.$call;
			}

		}

		$this->assertEquals([], $found, 'hasVat rendu en ?bool et passé tel quel, appeler hasVat() ou getHasVatByDate() : '.implode(' · ', $found));

	}

	/**
	 * Le détecteur sait trouver les formes fautives. Sans ce contrôle, un détecteur qui vise à côté
	 * rendrait la règle verte pour la mauvaise raison.
	 */
	public function testTheDetectorFinds(): void {

		$cases = [
			'<?php $h = $eProduct->calcPrivateMagicPrice($eStructure->conf()[\'hasVat\']);',
			'<?php $h = \shop\DateLib::applySummary($eDate, $data->e->conf()[\'hasVat\']);',
			'<?php $h = $this->getSummary($eDate, $eDate[\'structure\']->conf()[\'hasVat\']);',
			'<?php $h = self::resolveVatCode($eItem[\'vatCode\'], $this->eStructure->conf()[\'hasVat\']);',
			'<?php $h = new Ui()->get($eStructure, \structure\ConfigurationLib::getConfigurationForDate($eStructure, \'hasVat\', $date));',
		];

		foreach($cases as $index => $code) {
			$this->assertEquals(1, count($this->scan($code)), 'cas fautif #'.$index.' trouvé');
		}

	}

	/** Et il laisse passer ce qui reste légitime, sans quoi il interdirait de lire l'absence de réponse. */
	public function testTheDetectorSpares(): void {

		$cases = [
			'<?php if($eStructure->conf()[\'hasVat\']) { $h = 1; }',
			'<?php $hasVat = $eStructure->conf()[\'hasVat\'];',
			'<?php return ($this->conf()[\'hasVat\'] === TRUE);',
			'<?php $h = (bool)$eStructure->conf()[\'hasVat\'];',
			'<?php $h = $eStructure->conf()[\'hasVat\'] ? 1 : 2;',
			'<?php $h = $eStructure->conf()[\'defaultVat\'];',
			'<?php if($eStructure->conf()[\'hasVat\'] and $eDate[\'type\'] === Date::PRO) { $h = 1; }',
			'<?php $data->hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, \'hasVat\', $date);',
		];

		foreach($cases as $index => $code) {
			$this->assertEquals([], $this->scan($code), 'cas légitime #'.$index.' épargné');
		}

	}

}
?>
