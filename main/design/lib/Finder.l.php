<?php
namespace design;

/**
 * L'index par besoin en texte, pour un agent qui doit le lire en entier avant d'écrire un écran.
 * Il se calcule à chaque lecture depuis les « Lequel ? » des familles, les lignes de l'index de la page
 * et les fiches : un fichier généré se périmerait à chaque fiche retouchée, dans l'une des fenêtres qui
 * écrivent la page en même temps. La copie publiée avec le dépôt, COPY, est la seule exception :
 * l'agent d'un contributeur n'a ni la page ni la CLI, et FinderSentinel la garde égale au rendu.
 */
class FinderLib {

	/**
	 * La copie de l'index à la racine du dépôt, écrite par `design/finder:copy`.
	 */
	const COPY = 'DESIGN-SYSTEM-IA.txt';

	/**
	 * Un agent lit l'index en entier : passé ce poids, il le survole ou le tronque, et l'index
	 * retombe dans le défaut de la vue agents de la page, que personne ne lit (FinderSentinel).
	 */
	const LIMIT = 60000;

	/**
	 * Les besoins gardés par entrée, ceux du « Lequel ? » d'abord, rédigés pour départager les voisins.
	 * Les 580 lignes de l'index de la page pèsent seules plus que LIMIT : la suite se lit dans la fiche.
	 */
	const NEEDS = 1;

	/**
	 * Les variantes nommées par entrée, rangées par getVariants() : au-delà, une famille comme
	 * util-masthead ou util-table-stack prend à elle seule la place de dix entrées.
	 */
	const VARIANTS = 7;

	/**
	 * Les fonctions nommées en tête d'une entrée, dans l'ordre où la fiche les cite.
	 */
	const FUNCTIONS = 3;

	/**
	 * Une entrée par section, dans l'ordre des familles. Une fiche que ni l'index ni un « Lequel ? » ne
	 * cite a quand même son entrée, sous la famille qui range sa section.
	 */
	public static function getEntries(array $families, array $rows, array $fiches): array {

		$sections = [];

		foreach($families as $familyKey => $family) {

			foreach($family['which'] as [$need, $class, $section]) {
				self::add($sections, $familyKey, $section, $need, $class);
			}

			foreach($rows[$familyKey] ?? [] as [$need, $class, $section]) {
				self::add($sections, $familyKey, $section, $need, $class);
			}

			foreach($family['sections'] as $section) {
				if(array_key_exists($section, $fiches)) {
					self::add($sections, $familyKey, $section, NULL, $fiches[$section]['class']);
				}
			}

		}

		$entries = [];

		foreach($sections as $section => $collected) {

			$fiche = $fiches[$section] ?? NULL;
			$heads = array_keys($collected['heads']);

			$component = self::getWithoutNamespace(($fiche !== NULL) ? $fiche['class'] : implode(' · ', array_slice($heads, 0, self::FUNCTIONS)));
			$functions = array_slice(array_values(array_diff(self::getFunctions(implode(' ', $heads).' '.($fiche['markup'] ?? '').' '.($fiche['variants'] ?? '')), explode(' · ', $component))), 0, self::FUNCTIONS);

			$entries[$section] = [
				'section' => $section,
				'family' => $collected['family'],
				'component' => $component,
				'functions' => $functions,
				// Une fiche qu'aucune ligne ne cite se présente par son « quand ».
				'needs' => array_map(self::getAfterFor(...), ($collected['needs'] === [] and $fiche !== NULL) ? [$fiche['when']] : array_slice($collected['needs'], 0, self::NEEDS)),
				'names' => array_values(array_diff(array_keys($collected['names']), explode(' · ', $component), $functions)),
				'not' => array_map(fn(array $neighbour) => [$neighbour[0], self::getWithoutNamespace($neighbour[1])], $fiche['not'] ?? []),
			];

		}

		// Les composants de toutes les entrées : une classe ou une fonction qui a son entrée se trouve par elle.
		$components = [];
		foreach($entries as $entry) {
			foreach(explode(' · ', $entry['component']) as $head) {
				$components[$head] = TRUE;
			}
		}

		foreach($entries as $section => $entry) {
			$entries[$section]['names'] = self::getVariants($entry['names'], $entry['component'], $components);
		}

		return $entries;

	}

	/**
	 * Les variantes d'une entrée : les noms relevés moins ceux qui ont leur propre entrée (`$components`), puis la
	 * famille de la tête d'abord, enfin le plafond. La famille tient aux deux premiers segments de la tête
	 * (`util-filter-` pour `util-filter-options`) : sur le préfixe le plus long, `util-filter-option-value`
	 * resterait 8e sous publicAnswer et sortirait du plafond (mesuré). Le tri est stable : l'ordre des lignes
	 * départage, dans la famille comme hors d'elle.
	 */
	public static function getVariants(array $names, string $component, array $components): array {

		$names = array_values(array_filter($names, fn(string $name) => isset($components[$name]) === FALSE));

		$family = implode('-', array_slice(explode('-', explode(' · ', $component)[0]), 0, 2)).'-';

		$inFamily = array_values(array_filter($names, fn(string $name) => str_starts_with($name, $family)));
		$others = array_values(array_filter($names, fn(string $name) => str_starts_with($name, $family) === FALSE));

		return array_slice(array_merge($inFamily, $others), 0, self::VARIANTS);

	}

	private static function add(array &$sections, string $familyKey, string $section, ?string $need, string $class): void {

		$sections[$section] ??= [
			'family' => $familyKey,
			'needs' => [],
			'heads' => [],
			'names' => [],
		];

		if($need !== NULL and in_array($need, $sections[$section]['needs'], TRUE) === FALSE) {
			$sections[$section]['needs'][] = $need;
		}

		$sections[$section]['heads'][self::getHead($class)] = TRUE;

		foreach(self::getNames($class) as $name) {
			$sections[$section]['names'][$name] = TRUE;
		}

	}

	/**
	 * Le premier nom d'une ligne est ce qu'elle fait prendre, les suivants ses compléments :
	 * « DesignUi::getPageHeader() + util-table · util-record » rend `DesignUi::getPageHeader()`. Une virgule
	 * ne sépare pas : elle se lit entre les arguments d'un appel, `OmniboxUi::get(name: …, folded: TRUE)`.
	 */
	public static function getHead(string $class): string {
		return trim(preg_split('/ \+ | · /', $class)[0]);
	}

	/**
	 * Les classes et fonctions qu'une ligne nomme, sans ce qui les accompagne entre parenthèses ni les
	 * attributs, que `[ … ]` enferme (`body[data-template~="learning-public"]` ne nomme pas `learning-public`) :
	 * « util-table-stack + util-table-stack-md-down » rend les deux classes.
	 */
	public static function getNames(string $class): array {

		preg_match_all('/[A-Z][A-Za-z]*Ui::[a-zA-Z]+\(\)|(?<![\w-])[a-z][a-z0-9]*(?:-[a-z0-9]+)+(?![\w-])/', preg_replace(['/\([^)]*:[^)]*\)/', '/\[[^\]]*\]/'], ['()', ''], $class), $matches);

		return $matches[0];

	}

	/**
	 * Les fonctions qui montent un composant, citées par ses lignes ou par sa fiche, sans espace de nom :
	 * le balisage écrit `\main\DesignUi::getDeckHead()`, l'index `DesignUi::getDeckHead()`, et c'est la même.
	 */
	public static function getFunctions(string $text): array {

		preg_match_all('/[A-Z][A-Za-z]*Ui::[a-zA-Z]+\(\)/', $text, $matches);

		return array_values(array_unique($matches[0]));

	}

	/**
	 * Une fonction s'écrit dans l'index sans son espace de nom, comme getFunctions() la relève : la fiche
	 * qui écrit `\main\DesignUi::getPageTabs()` en tête la verrait sinon deux fois sur sa ligne. Une classe
	 * citée seule garde le sien, deux packages pouvant porter la même (`\selling\StockUi`, `\product\StockUi`).
	 */
	private static function getWithoutNamespace(string $text): string {
		return preg_replace('/(?:\\\\[a-z]+)+\\\\(?=[A-Z][A-Za-z]*::)/', '', $text);
	}

	/**
	 * Pour chaque entrée, le fichier d'ui ou de vue d'un package qui pose le plus souvent son composant
	 * ou l'une de ses fonctions, celui des deux que le plus de fichiers posent, et le nombre de ces
	 * fichiers. La page du design system est écartée, elle montre tout, et le fichier des fonctions du
	 * socle aussi, qui les définit : aucun des deux ne dit où le produit s'en sert. Les commentaires ne
	 * comptent pas : un nom cité en prose n'est pas un écran qui le pose.
	 *
	 * Le fichier se nomme par son package et son nom, `selling/Stall.u.php`, sans l'application ni le
	 * dossier : un nom de package est unique, et le suffixe dit le dossier, ui/ pour .u.php, view/ pour
	 * .v.php. Chaque octet de l'index compte sous LIMIT.
	 */
	public static function getScreens(array $entries): array {

		$candidates = [];

		foreach($entries as $section => $entry) {
			$candidates[$section] = array_map(self::getToken(...), array_merge([self::getHead($entry['component'])], $entry['functions']));
		}

		$wanted = array_fill_keys(array_merge(...array_values($candidates)), TRUE);
		$counts = [];
		$names = [];

		foreach(\Package::getList() as $package => $app) {

			if($package === 'design') {
				continue;
			}

			$path = \Package::getPath($package);

			foreach(array_diff(array_merge(glob($path.'/ui/*.u.php'), glob($path.'/view/*.v.php')), [\Package::getPath('main').'/ui/Design.u.php']) as $file) {

				preg_match_all('/[A-Z][A-Za-z]*::[a-zA-Z]+\(|[a-z][a-z0-9]*(?:-[a-z0-9]+)+/', self::getCode(file_get_contents($file)), $matches);

				foreach(array_count_values($matches[0]) as $token => $count) {
					if(array_key_exists($token, $wanted)) {
						$counts[$token][$file] = $count;
						$names[$file] = $package.'/'.basename($file);
					}
				}

			}

		}

		$screens = [];

		foreach($candidates as $section => $tokens) {

			$best = NULL;

			foreach($tokens as $token) {
				if(array_key_exists($token, $counts) and ($best === NULL or count($counts[$token]) > count($counts[$best]))) {
					$best = $token;
				}
			}

			if($best === NULL) {
				continue;
			}

			$files = $counts[$best];
			// À compte égal, l'ordre des chemins départage, pour que deux lectures rendent le même fichier.
			uksort($files, fn(string $a, string $b) => [$files[$b], $a] <=> [$files[$a], $b]);

			$screens[$section] = [
				'file' => $names[array_key_first($files)],
				'files' => count($files),
			];

		}

		return $screens;

	}

	/**
	 * Un besoin se lit après « pour », donc sans sa majuscule de phrase, sauf quand elle ouvre un
	 * sigle ou un nom propre écrit en capitales (« TVA », « PDF »).
	 */
	private static function getAfterFor(string $need): string {
		return preg_match('/^\p{Lu}{2}/u', $need) ? $need : mb_lcfirst($need);
	}

	/**
	 * Le source d'un fichier PHP sans ses commentaires.
	 */
	private static function getCode(string $source): string {

		$code = '';

		foreach(token_get_all($source) as $token) {
			if(is_string($token)) {
				$code .= $token;
			} else if($token[0] !== T_COMMENT and $token[0] !== T_DOC_COMMENT) {
				$code .= $token[1];
			}
		}

		return $code;

	}

	/**
	 * Ce qui se cherche dans le produit : `DesignUi::getDeckHead(` pour une fonction, que le produit écrive
	 * ou non son espace de nom, la classe telle quelle sinon.
	 */
	private static function getToken(string $name): string {
		return str_ends_with($name, '()') ? substr($name, 0, -1) : $name;
	}

}
?>
