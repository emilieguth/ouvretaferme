<?php
/**
 * Les fonctions qu'un code PHP appelle, lues dans ses jetons (lot 7b du chantier open-source).
 *
 * Lancé par `liste_blanche.py`, avec le php de l'hôte et sans le cadriciel : seuls les jetons comptent, aucun
 * fichier lu n'est exécuté ni inclus. Il lit son entrée dans le fichier JSON nommé en premier argument et
 * écrit sa sortie, en JSON, sur la sortie standard.
 *
 * Entrée : `{"racine": "<dossier>", "fichiers": {"<chemin>": [<ligne>, …] | true}}`, chemins relatifs à la
 * racine. `true` relève tout le fichier, c'est la forme de l'inventaire ; une liste ne relève que les appels
 * qui commencent sur ces lignes, c'est la forme du jugement d'un patch.
 * Sortie : `{"appels": [<appel>, …], "declarees": [<nom>, …], "fragments": [<fragment>, …], "litteraux": [<littéral>, …],
 * "erreurs": [<texte>, …]}`, où un appel est
 * `{"nom": "<fonction en minuscules>", "forme": "fonction" | "variable" | "eval" | "commande" | "inclusion",
 * "fichier": "<chemin>", "ligne": <n>}`, et un appel de fonction porte aussi `"arguments": [<sorte>, …]`, la
 * sorte de chaque argument (`fonctionsArguments()`). Les formes "indirect",
 * "reflexion", "classe", "statique", "constructeur" et "reservee" sont décrites à `indirectsRelever()`. `declarees` porte les fonctions hors classe que les fichiers
 * déclarent, en nom court et en nom qualifié par leur espace de noms. Un fragment et un littéral sont décrits à
 * `fragmentsRelever()`.
 *
 * Les rappels (lot L2d du chantier contributing) : l'entrée peut porter `"methodes": [<nom>, …]`, les noms de méthode
 * qui prennent un rappel, `"constructeurs": [<classe>, …]`, les classes dont le constructeur en prend un, et
 * `"reservees": [<classe>, …]`, en minuscules et sans espace de noms. Un appel `->nom(`, `?->nom(` ou `::nom(` d'un
 * nom de `methodes` est relevé en forme "methode", avec `arguments`. `rappels` porte, pour chaque fonction ou
 * méthode que les fichiers déclarent, tests et cadriciel compris, les rangs de ses paramètres typés `callable` :
 * `{"methodes": {"<nom>": [<rang>, …]}, "fonctions": {"<nom>": [<rang>, …]}}`, quelles que soient les lignes retenues.
 *
 * Lancé par `fonctions.php --internes <extension> …`, il écrit à la place les fonctions que ces extensions déclarent
 * dans le PHP de l'hôte : `{"version": "<PHP_VERSION>", "fonctions": {"<nom>": <rappel>, …}, "absentes": [<extension>, …]}`,
 * où `rappel` dit si un paramètre de la fonction se type `callable`, et `absentes` nomme les extensions que l'hôte ne
 * charge pas. Rien n'est exécuté, la Reflection lit les signatures.
 *
 * Lancé par `fonctions.php --methodes <extension> …`, il écrit les méthodes des classes de PHP que l'hôte charge,
 * toutes extensions comprises, dont un paramètre se type `callable` : `{"version", "methodes": [[<classe>,
 * <extension>, <méthode>, <rang>], …], "classes": [<classe>, …]}`, en minuscules, `classes` portant celles que déclarent
 * les extensions nommées.
 *
 * Une fonction se reconnait à un nom suivi de `(` qui n'est ni une méthode (`->`, `?->`, `::`), ni une
 * classe (`new`), ni une déclaration (`function`, `function &`), ni un attribut (`#[`). PHP ignore la casse des noms de
 * fonction, d'où les minuscules.
 */

const FONCTIONS_IGNORES = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
// `namespace\nom` (T_NAME_RELATIVE) vise la fonction globale dans un fichier sans espace de noms : `fonctionsNom()` la ramène à son nom.
const FONCTIONS_NOMS = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];
const FONCTIONS_CLASSES = [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM];
const FONCTIONS_INCLUSIONS = [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE];
// La valeur que PHP fournit à l'exécution dans une chaine recollée, et ce qui clôt un opérande (`fragmentsRelever()`).
const FRAGMENTS_TROU = '__php__';
// Les types d'un `<script>` qui portent de la donnée : le navigateur ne les exécute pas.
const FRAGMENTS_DONNEES = ['application/json', 'application/ld+json', 'text/template', 'text/x-template', 'text/html', 'text/plain'];
const FRAGMENTS_FINS = [',', ';', '?', ':', '=', T_DOUBLE_ARROW, T_CLOSE_TAG, T_CONCAT_EQUAL, T_COALESCE, T_BOOLEAN_AND, T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR, T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL, T_INLINE_HTML, T_RETURN, T_ECHO];

if($argv[1] === '--internes') {
	echo json_encode(fonctionsInternes(array_slice($argv, 2)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if($argv[1] === '--methodes') {
	echo json_encode(fonctionsMethodes(array_slice($argv, 2)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$entree = json_decode(file_get_contents($argv[1]), TRUE);
$sortie = ['appels' => [], 'declarees' => [], 'rappels' => ['methodes' => [], 'fonctions' => []], 'fragments' => [], 'litteraux' => [], 'erreurs' => []];
$methodes = array_flip($entree['methodes'] ?? []);
$constructeurs = array_flip($entree['constructeurs'] ?? []);
$reservees = array_flip($entree['reservees'] ?? []);

foreach($entree['fichiers'] as $chemin => $lignes) {

	$source = @file_get_contents($entree['racine'].'/'.$chemin);

	if($source === FALSE) {
		$sortie['erreurs'][] = $chemin.' ne se lit pas';
		continue;
	}

	try {
		$jetons = token_get_all($source, TOKEN_PARSE);
	} catch(ParseError $erreur) {
		$sortie['erreurs'][] = $chemin.':'.$erreur->getLine().' ne se lit pas en PHP ('.$erreur->getMessage().')';
		continue;
	}

	$retenues = ($lignes === TRUE) ? NULL : array_flip($lignes);
	$espace = '';
	$profondeur = 0;
	// Les profondeurs d'accolade où s'ouvre le corps d'une classe : une fonction déclarée dedans est une méthode.
	$classes = [];
	$classeAttendue = FALSE;
	$precedent = NULL;
	$avantPrecedent = NULL;
	// Une commande entre accents graves s'ouvre et se ferme par le même jeton.
	$commande = FALSE;
	$ligne = 1;

	foreach($jetons as $position => $jeton) {

		$type = is_array($jeton) ? $jeton[0] : $jeton;
		$texte = is_array($jeton) ? $jeton[1] : $jeton;
		$ligne = is_array($jeton) ? $jeton[2] : $ligne;

		if(in_array($type, FONCTIONS_IGNORES, TRUE)) {
			continue;
		}

		$suivant = fonctionsSuivant($jetons, $position);
		$retenue = ($retenues === NULL or isset($retenues[$ligne]));

		if($type === T_NAMESPACE and in_array(fonctionsType($suivant), [T_STRING, T_NAME_QUALIFIED], TRUE)) {
			$espace = strtolower(fonctionsTexte($suivant)).'\\';
		} else if(in_array($type, FONCTIONS_CLASSES, TRUE) and fonctionsType($precedent) !== T_DOUBLE_COLON) {
			$classeAttendue = TRUE;
		} else if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
			$profondeur++;
			if($type === '{' and $classeAttendue) {
				$classes[] = $profondeur;
				$classeAttendue = FALSE;
			}
		} else if($type === '}') {
			if(end($classes) === $profondeur) {
				array_pop($classes);
			}
			$profondeur--;
		} else if($type === T_FUNCTION and $classes === [] and fonctionsNomDeclare($jetons, $position) !== NULL) {
			$nom = strtolower(fonctionsNomDeclare($jetons, $position));
			$sortie['declarees'][] = $nom;
			$sortie['declarees'][] = $espace.$nom;
			foreach([$nom, $espace.$nom] as $cle) {
				fonctionsRappels($jetons, $position, $sortie['rappels']['fonctions'], $cle);
			}
		// Une méthode privée n'entre pas dans la table, jugée par nom : `Page::save()` y refuserait tout `->save()` public.
		} else if($type === T_FUNCTION and fonctionsNomDeclare($jetons, $position) !== NULL and fonctionsPrivee($jetons, $position) === FALSE) {
			fonctionsRappels($jetons, $position, $sortie['rappels']['methodes'], strtolower(fonctionsNomDeclare($jetons, $position)));
		} else if(in_array($type, FONCTIONS_NOMS, TRUE) and fonctionsType($suivant) === '(' and $retenue and fonctionsEstAppel($precedent)) {
			$sortie['appels'][] = ['nom' => fonctionsNom($texte), 'forme' => 'fonction', 'fichier' => $chemin, 'ligne' => $ligne, 'arguments' => fonctionsArguments($jetons, fonctionsPosition($jetons, $position))];
		} else if($type === T_STRING and fonctionsType($suivant) === '(' and $retenue and in_array(fonctionsType($precedent), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], TRUE) and isset($methodes[strtolower($texte)])) {
			$sortie['appels'][] = ['nom' => strtolower($texte), 'texte' => $texte, 'forme' => 'methode', 'fichier' => $chemin, 'ligne' => $ligne, 'arguments' => fonctionsArguments($jetons, fonctionsPosition($jetons, $position))];
		} else if($type === T_VARIABLE and fonctionsType($suivant) === '(' and $retenue and fonctionsEstAppel($precedent)) {
			$sortie['appels'][] = ['nom' => $texte, 'forme' => 'variable', 'fichier' => $chemin, 'ligne' => $ligne];
		} else if($type === T_EVAL and $retenue) {
			$sortie['appels'][] = ['nom' => 'eval', 'forme' => 'eval', 'fichier' => $chemin, 'ligne' => $ligne];
		} else if($type === '`') {
			$commande = ($commande === FALSE);
			if($commande and $retenue) {
				$sortie['appels'][] = ['nom' => '`…`', 'forme' => 'commande', 'fichier' => $chemin, 'ligne' => $ligne];
			}
		} else if(in_array($type, FONCTIONS_INCLUSIONS, TRUE) and $retenue) {
			$sortie['appels'][] = ['nom' => strtolower($texte), 'forme' => 'inclusion', 'fichier' => $chemin, 'ligne' => $ligne];
		}

		// `function &nom(` : le nom suit `&`, qui suit lui-même `function`.
		$avantPrecedent = $precedent;
		$precedent = ($texte === '&' and in_array(fonctionsType($avantPrecedent), [T_FUNCTION, T_FN], TRUE)) ? $avantPrecedent : $jeton;

	}

	fragmentsRelever($jetons, $chemin, $retenues, $sortie);
	indirectsRelever($jetons, $chemin, $retenues, $sortie, $constructeurs, $reservees);

}

$sortie['declarees'] = array_values(array_unique($sortie['declarees']));

echo json_encode($sortie, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

/**
 * Les fonctions que les extensions `$extensions` déclarent dans le PHP de l'hôte (forme décrite en tête).
 */
function fonctionsInternes(array $extensions): array {

	$sortie = ['version' => PHP_VERSION, 'fonctions' => [], 'absentes' => []];

	foreach($extensions as $extension) {

		if(extension_loaded($extension) === FALSE) {
			$sortie['absentes'][] = $extension;
			continue;
		}

		foreach(get_extension_funcs($extension) ?: [] as $nom) {

			$rappel = FALSE;

			foreach(new ReflectionFunction($nom)->getParameters() as $parametre) {
				if(str_contains((string)$parametre->getType(), 'callable')) {
					$rappel = TRUE;
				}
			}

			$sortie['fonctions'][strtolower($nom)] = $rappel;

		}

	}

	return $sortie;

}

/**
 * Les méthodes des classes de PHP que l'hôte charge dont un paramètre se type `callable`, et les classes que
 * déclarent les extensions `$extensions` (forme décrite en tête).
 */
function fonctionsMethodes(array $extensions): array {

	$sortie = ['version' => PHP_VERSION, 'methodes' => [], 'classes' => []];

	foreach(get_declared_classes() as $classe) {

		$reflexion = new ReflectionClass($classe);

		if($reflexion->isInternal() === FALSE) {
			continue;
		}

		foreach($reflexion->getMethods() as $methode) {
			foreach($methode->getParameters() as $rang => $parametre) {
				if(str_contains(strtolower((string)$parametre->getType()), 'callable')) {
					$sortie['methodes'][] = [strtolower($classe), strtolower((string)$reflexion->getExtensionName()), strtolower($methode->getName()), $rang];
				}
			}
		}

	}

	foreach($extensions as $extension) {
		if(extension_loaded($extension)) {
			array_push($sortie['classes'], ...array_map(strtolower(...), new ReflectionExtension($extension)->getClassNames()));
		}
	}

	return $sortie;

}

/**
 * La méthode déclarée à `$position` est privée : seule sa classe l'appelle, une contribution ne l'atteint pas.
 */
function fonctionsPrivee(array $jetons, int $position): bool {

	for($courant = $position - 1; $courant >= 0; $courant--) {

		$type = fonctionsType($jetons[$courant]);

		if($type === T_PRIVATE) {
			return TRUE;
		}

		if(in_array($type, [...FONCTIONS_IGNORES, T_PUBLIC, T_PROTECTED, T_STATIC, T_FINAL, T_ABSTRACT], TRUE) === FALSE) {
			return FALSE;
		}

	}

	return FALSE;

}

/**
 * Ajoute à `$rappels[$cle]` les rangs des paramètres typés `callable` de la fonction déclarée à `$position`.
 */
function fonctionsRappels(array $jetons, int $position, array &$rappels, string $cle): void {

	$ouvrante = $position;

	while($ouvrante < count($jetons) and fonctionsType($jetons[$ouvrante]) !== '(') {
		$ouvrante++;
	}

	$rang = 0;
	$profondeur = 0;

	for($courant = $ouvrante + 1; $courant < count($jetons); $courant++) {

		$type = fonctionsType($jetons[$courant]);

		// `#[` d'un attribut de paramètre se ferme par `]`.
		if(in_array($type, ['(', '[', '{', T_ATTRIBUTE], TRUE)) {
			$profondeur++;
		} else if($type === ')' and $profondeur === 0) {
			return;
		} else if(in_array($type, [')', ']', '}'], TRUE)) {
			$profondeur--;
		} else if($type === ',' and $profondeur === 0) {
			$rang++;
		} else if($type === T_CALLABLE and $profondeur === 0 and in_array($rang, $rappels[$cle] ?? [], TRUE) === FALSE) {
			$rappels[$cle][] = $rang;
		}

	}

}

/**
 * La position du prochain jeton qui compte après `$position`, ou NULL en fin de fichier.
 */
function fonctionsPosition(array $jetons, int $position): ?int {

	for($suivant = $position + 1; $suivant < count($jetons); $suivant++) {
		if(is_array($jetons[$suivant]) === FALSE or in_array($jetons[$suivant][0], FONCTIONS_IGNORES, TRUE) === FALSE) {
			return $suivant;
		}
	}

	return NULL;

}

function fonctionsSuivant(array $jetons, int $position): string|array|null {
	$suivant = fonctionsPosition($jetons, $position);
	return ($suivant === NULL) ? NULL : $jetons[$suivant];
}

/**
 * Le nom que déclare le `function` de `$position`, `&` sauté, ou NULL pour une closure.
 */
function fonctionsNomDeclare(array $jetons, int $position): ?string {

	$suivant = fonctionsPosition($jetons, $position);

	// Depuis PHP 8.1, `&` est un jeton nommé (T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG) : il se reconnait à son texte.
	if($suivant !== NULL and fonctionsTexte($jetons[$suivant]) === '&') {
		$suivant = fonctionsPosition($jetons, $suivant);
	}

	return ($suivant !== NULL and fonctionsType($jetons[$suivant]) === T_STRING) ? $jetons[$suivant][1] : NULL;

}

/**
 * Un nom de fonction ou de classe tel que PHP le résout hors espace de noms : minuscules, sans `\` de tête ni `namespace\`.
 */
function fonctionsNom(string $texte): string {
	return strtolower(preg_replace('/^namespace\\\\/i', '', ltrim($texte, '\\')));
}

function fonctionsType(string|array|null $jeton): string|int|null {
	return is_array($jeton) ? $jeton[0] : $jeton;
}

function fonctionsTexte(string|array|null $jeton): string {
	return is_array($jeton) ? $jeton[1] : (string)$jeton;
}

/**
 * Un nom suivi de `(` n'appelle une fonction que s'il ne suit ni `->`, ni `::`, ni `new`, ni `function`, ni `#[`.
 */
function fonctionsEstAppel(string|array|null $precedent): bool {
	return in_array(fonctionsType($precedent), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION, T_ATTRIBUTE], TRUE) === FALSE;
}

/**
 * La sorte de chaque argument de l'appel dont `(` est à `$ouvrante`.
 * - "litteral" : écrit en dur, une chaîne sans variable, un nombre, une constante, un `X::class`, ou un tableau
 *   de ces valeurs. C'est ce que la revue attend d'un argument qui nomme une classe ou un type.
 * - "null" : `NULL` seul, un littéral qui dit aussi qu'aucun rappel n'est passé.
 * - "closure" : `fn`, `function`, l'un ou l'autre précédé de `static`, ou `nom(...)`. C'est le seul rappel dont
 *   le code se lit sur place : une chaîne ou une variable peut nommer `system`.
 * - "nomme" : un argument nommé (`callback: …`), et "etale" : `...$x`. L'un et l'autre déplacent les rangs.
 * - "variable" : une valeur qui porte une variable sans rien assembler, ni « . », ni appel, ni chaîne interpolée.
 * - "autre" : le reste, ce qui assemble une valeur.
 */
function fonctionsArguments(array $jetons, int $ouvrante): array {

	$permis = [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_DOUBLE_COLON, T_CLASS, '[', ']', ',', '-'];
	$arguments = [];
	$argument = [];
	$textes = [];
	$profondeur = 0;

	for($position = $ouvrante + 1; $position < count($jetons); $position++) {

		$type = fonctionsType($jetons[$position]);

		if(in_array($type, FONCTIONS_IGNORES, TRUE)) {
			continue;
		}

		if($profondeur === 0 and ($type === ')' or $type === ',')) {
			if($argument !== []) {
				$arguments[] = fonctionsSorte($argument, $textes, $permis);
			}
			if($type === ')') {
				return $arguments;
			}
			$argument = [];
			$textes = [];
			continue;
		}

		// `#[` d'un attribut de closure se ferme par `]`.
		if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], TRUE)) {
			$profondeur++;
		} else if(in_array($type, [')', ']', '}'], TRUE)) {
			$profondeur--;
		}

		$argument[] = $type;
		$textes[] = fonctionsTexte($jetons[$position]);

	}

	return $arguments;

}

function fonctionsSorte(array $types, array $textes, array $permis): string {

	$debut = ($types[0] === T_STATIC) ? array_slice($types, 1) : $types;

	if(in_array($debut[0] ?? NULL, [T_FN, T_FUNCTION], TRUE)) {
		return 'closure';
	}

	if(count($types) === 4 and in_array($types[0], FONCTIONS_NOMS, TRUE) and array_slice($types, 1) === ['(', T_ELLIPSIS, ')']) {
		return 'closure';
	}

	// Le nom d'un argument nommé peut être un mot réservé (`array:`), d'où le seul « : » en second jeton.
	if(($types[1] ?? NULL) === ':') {
		return 'nomme';
	}

	if($types[0] === T_ELLIPSIS) {
		return 'etale';
	}

	if($types === [T_STRING] and strtolower($textes[0]) === 'null') {
		return 'null';
	}

	if(array_diff($types, $permis) === []) {
		return 'litteral';
	}

	$assemble = ['(', '.', '"', '`', T_ENCAPSED_AND_WHITESPACE, T_START_HEREDOC, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_CONCAT_EQUAL];

	return (in_array(T_VARIABLE, $types, TRUE) and array_intersect($types, $assemble) === []) ? 'variable' : 'autre';

}

/**
 * Les appels dont la cible ne se lit pas sur place, que la boucle des noms ne voit pas.
 * - "indirect" : une `(` d'appel derrière une chaîne (`'system'(`), un indice (`[$o, 'm'](`), un appel (`f()(`,
 *   `array(…)(`) ou un groupe (`('sys'.'tem')(`, closure immédiate comprise), puis `new (…)`, tout
 *   `fromCallable(` après `::`, `->` ou `?->`, quoi qu'il y ait devant, un nom de membre entre accolades
 *   (`Closure::{'from'.'Callable'}`), `ReflectionFunction` nommée où que ce soit (`extends`, `use … as`),
 *   `ReflectionMethod` hors de `new` (`::createFromMethodName()`), et une chaîne qui nomme `fromCallable` ou
 *   `ReflectionFunction` (`getMethod('fromCallable')`, `new ReflectionClass('ReflectionFunction')`). `nom`
 *   dit la forme, et `sorte` ce qui la refuse : "appel", "nom" pour une classe nommée hors de `new`, "chaine"
 *   pour une chaîne. Une classe de `$constructeurs` se traite comme `ReflectionMethod` : nommée hors de `new` ou
 *   dans une chaîne, elle est relevée, sauf dans un `use` sans alias.
 * - "reflexion" : `new Reflection…`, avec `nom` la classe en minuscules, `arguments` comme pour une fonction, et
 *   `closure` vrai quand un argument contient `Closure` (`'Closure::fromCallable'`).
 * - "classe" : `new $x`, et "statique" : `$x::m(`, une méthode d'une classe que porte une valeur.
 * - "constructeur" : `new <classe>(` d'une classe de `$constructeurs`, avec `arguments`.
 * - "reservee" : une classe de `$reservees` nommée où que ce soit.
 * `texte` porte le nom tel que PHP l'écrit, pour les messages. Une classe se reconnait à son nom court, quel que
 * soit l'espace de noms qui la précède : un `use` peut la ramener à un nom global.
 * Une `(` qui suit le `)` d'une condition (`if($a) ('a'.'b')();`) ouvre un groupe : seul le second `(` appelle.
 */
function indirectsRelever(array $jetons, string $chemin, ?array $retenues, array &$sortie, array $constructeurs = [], array $reservees = []): void {

	$controles = [T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE, T_CATCH];
	$methodes = [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];
	$s = [];

	foreach($jetons as $position => $jeton) {
		if(in_array(fonctionsType($jeton), FONCTIONS_IGNORES, TRUE) === FALSE) {
			$s[] = $position;
		}
	}

	$type = fn(int $k) => fonctionsType(isset($s[$k]) ? $jetons[$s[$k]] : NULL);
	// Pour chaque `)`, le rang du jeton qui précède sa `(`, -1 en tête de fichier.
	$ouvreurs = [];
	$pile = [];

	foreach($s as $k => $position) {
		if($type($k) === '(') {
			$pile[] = $k - 1;
		} else if($type($k) === ')' and $pile !== []) {
			$ouvreurs[$k] = array_pop($pile);
		}
	}

	$ligne = 1;

	foreach($s as $k => $position) {

		$ligne = is_array($jetons[$position]) ? $jetons[$position][2] : $ligne;

		if($retenues !== NULL and isset($retenues[$ligne]) === FALSE) {
			continue;
		}

		$t = $type($k);
		$avant = ($k > 0) ? $type($k - 1) : NULL;
		$apres = $type($k + 1);
		$appel = NULL;

		// Un nom de classe, et non un membre (`->redis`), une fonction, une constante ou un argument nommé.
		$court = (
			in_array($t, FONCTIONS_NOMS, TRUE) and
			in_array($avant, [...$methodes, T_FUNCTION, T_CONST], TRUE) === FALSE and
			($avant === T_NEW or in_array($apres, ['(', ':'], TRUE) === FALSE)
		) ? indirectsCourt($jetons[$position][1]) : NULL;

		if($t === '(' and $avant === T_NEW) {
			$appel = ['nom' => 'new (…)', 'forme' => 'indirect'];
		} else if($t === '(' and in_array($avant, [T_CONSTANT_ENCAPSED_STRING, T_END_HEREDOC, '"'], TRUE)) {
			$appel = ['nom' => '\'…\'(…)', 'forme' => 'indirect'];
		} else if($t === '(' and $avant === ']') {
			$appel = ['nom' => '…[…](…)', 'forme' => 'indirect'];
		} else if($t === '(' and $avant === ')' and isset($ouvreurs[$k - 1]) and in_array($type($ouvreurs[$k - 1]), $controles, TRUE) === FALSE) {
			$devant = $type($ouvreurs[$k - 1]);
			if($devant === T_ARRAY) {
				$nom = 'array(…)(…)';
			} else if(
				in_array($devant, [...FONCTIONS_NOMS, T_VARIABLE, ']', T_NEW, T_STATIC, T_CLASS], TRUE) or
				($devant === ')' and in_array($type($ouvreurs[$ouvreurs[$k - 1]] ?? -1), $controles, TRUE) === FALSE)
			) {
				$nom = 'f(…)(…)';
			} else {
				$nom = '(…)(…)';
			}
			$appel = ['nom' => $nom, 'forme' => 'indirect'];
		} else if($t === T_STRING and strtolower($jetons[$position][1]) === 'fromcallable' and $apres === '(' and in_array($avant, $methodes, TRUE)) {
			$appel = ['nom' => 'fromCallable()', 'forme' => 'indirect'];
		} else if($court !== NULL and isset($reservees[$court])) {
			$appel = ['nom' => $court, 'texte' => indirectsCasse($court), 'forme' => 'reservee'];
		} else if($t === T_NEW and in_array($apres, FONCTIONS_NOMS, TRUE) and isset($constructeurs[indirectsCourt($jetons[$s[$k + 1]][1])]) and $type($k + 2) === '(') {
			$nom = indirectsCourt($jetons[$s[$k + 1]][1]);
			$appel = ['nom' => $nom, 'texte' => indirectsCasse($nom), 'forme' => 'constructeur', 'arguments' => fonctionsArguments($jetons, $s[$k + 2])];
		} else if($t === T_NEW and in_array($apres, FONCTIONS_NOMS, TRUE) and str_starts_with(fonctionsNom($jetons[$s[$k + 1]][1]), 'reflection')) {
			$ouvrante = ($type($k + 2) === '(') ? $s[$k + 2] : NULL;
			$appel = [
				'nom' => fonctionsNom($jetons[$s[$k + 1]][1]),
				'texte' => indirectsCasse(fonctionsNom($jetons[$s[$k + 1]][1])),
				'forme' => 'reflexion',
				'arguments' => ($ouvrante === NULL) ? [] : fonctionsArguments($jetons, $ouvrante),
				'closure' => ($ouvrante !== NULL and indirectsNommeClosure($jetons, $ouvrante)),
			];
		} else if($t === T_NEW and $apres === T_VARIABLE) {
			$appel = ['nom' => 'new '.$jetons[$s[$k + 1]][1], 'forme' => 'classe'];
		} else if($t === T_DOUBLE_COLON and $apres === T_STRING and $type($k + 2) === '(' and strtolower($jetons[$s[$k + 1]][1]) !== 'fromcallable' and indirectsClasseCalculee($type, $k)) {
			$appel = ['nom' => '…::'.$jetons[$s[$k + 1]][1].'()', 'forme' => 'statique'];
		} else if($t === '{' and in_array($avant, $methodes, TRUE)) {
			$appel = ['nom' => 'membre {…}', 'forme' => 'indirect'];
		} else if(
			$court !== NULL and $avant !== T_NEW and (in_array($court, ['reflectionfunction', 'reflectionmethod'], TRUE) or isset($constructeurs[$court])) and
			($avant === T_USE and in_array($apres, [';', ','], TRUE) and $court !== 'reflectionfunction') === FALSE
		) {
			$appel = ['nom' => indirectsCasse($court).' hors de new', 'forme' => 'indirect', 'sorte' => 'nom'];
		} else if($t === T_CONSTANT_ENCAPSED_STRING and indirectsChaineNomme(trim($jetons[$position][1], '\'"'), $constructeurs)) {
			$appel = ['nom' => 'chaîne '.$jetons[$position][1], 'forme' => 'indirect', 'sorte' => 'chaine'];
		}

		if($appel !== NULL) {
			$sortie['appels'][] = $appel + ['fichier' => $chemin, 'ligne' => $ligne];
		}

	}

}

/**
 * Le nom court d'une classe, en minuscules : `\\Fiber`, `namespace\\Fiber` et `a\\Fiber` donnent `fiber`.
 */
function indirectsCourt(string $nom): string {
	return strtolower(substr($nom, strrpos('\\'.$nom, '\\')));
}

/**
 * Le nom d'une classe de PHP tel que PHP l'écrit (`ReflectionFunction`), lu dans les classes que l'hôte déclare.
 */
function indirectsCasse(string $nom): string {

	static $noms = NULL;
	$noms ??= array_combine(array_map(strtolower(...), get_declared_classes()), get_declared_classes());

	return $noms[$nom] ?? $nom;

}

/**
 * Une chaîne qui nomme `fromCallable` (`'Closure::fromCallable'` comprise), `ReflectionFunction` ou une classe de
 * `$constructeurs`, au nom court près.
 */
function indirectsChaineNomme(string $chaine, array $constructeurs): bool {

	$nom = strtolower(ltrim($chaine, '\\'));

	return (
		preg_match('/^(closure::)?fromcallable$/', $nom) === 1 or
		$nom === 'reflectionfunction' or
		isset($constructeurs[$nom])
	);

}

/**
 * La classe devant le `::` de rang `$k` est une valeur, et non un nom : une variable, une propriété (`$o->p::`),
 * une chaîne, ou ce que ferment `)`, `]` et `}`.
 */
function indirectsClasseCalculee(Closure $type, int $k): bool {

	$devant = $type($k - 1);

	if($devant === T_STRING) {
		return in_array($type($k - 2), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE);
	}

	return in_array($devant, [T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, '"', ')', ']', '}'], TRUE);

}

/**
 * Un argument de l'appel dont `(` est à `$ouvrante` nomme `Closure`, en chaîne ou en nom de classe.
 */
function indirectsNommeClosure(array $jetons, int $ouvrante): bool {

	$profondeur = 0;

	for($position = $ouvrante; $position < count($jetons); $position++) {

		$type = fonctionsType($jetons[$position]);

		if($type === '(') {
			$profondeur++;
		} else if($type === ')' and --$profondeur === 0) {
			return FALSE;
		} else if(in_array($type, [T_CONSTANT_ENCAPSED_STRING, ...FONCTIONS_NOMS], TRUE) and str_contains(strtolower($jetons[$position][1]), 'closure')) {
			return TRUE;
		}

	}

	return FALSE;

}

/*
 * Le JavaScript et le CSS qu'un fichier PHP écrit dans son HTML (lot L2 du chantier contributing).
 *
 * Le navigateur exécute un attribut `on…` comme un script, et le cadriciel évalue `onrender` (`evalScope()` de
 * `framework/util/static/js/lime.js`) : ce texte se juge comme un `.js`, et un `style` ou un `<style>` comme une
 * feuille. Il se lit dans les chaines recollées : une suite de littéraux joints par `.`, où chaque opérande qui
 * n'est pas un littéral devient `FRAGMENTS_TROU`, la valeur que PHP fournit à l'exécution.
 *
 * Un fragment : `{"fichier", "langue": "js" | "css", "sorte": "attribut" | "cle" | "balise", "nom", "texte",
 * "lignes": [[<ligne du fichier>, …], …]}`, `lignes` donnant pour chaque ligne du texte les lignes du fichier
 * qui la composent. `langue` vaut aussi "adresse" pour un `href`, un `src` ou un `action`, et "charge" pour
 * l'adresse d'un `<script src>` ou d'un `<link>` de feuille. Un littéral a la forme d'un fragment : chaque chaine
 * recollée qui porte `url`, `image-set`, `@import` ou un échappement CSS, où qu'elle serve (`$style .= …`).
 *
 * Ce qui ne se lit pas : un attribut ouvert dans une instruction et fermé dans une autre (`$h .= '<a onclick="';`),
 * un nom d'attribut ou de clé que PHP assemble (`'on'.'click' =>`, `sprintf('<a %s="…">', 'onclick')`) ou passe
 * par un argument nommé (`attr(name: 'onclick', …)`), ce qu'un bloc `<?php … ?>` écrit au milieu d'un HTML hors
 * PHP, et les autres balises qui chargent ou exécutent (`<base href>`, `<svg><script href>`, `<iframe srcdoc>`,
 * `<object data>`).
 */
function fragmentsRelever(array $jetons, string $chemin, ?array $retenues, array &$sortie): void {

	$s = [];

	foreach($jetons as $position => $jeton) {
		if(in_array(fonctionsType($jeton), FONCTIONS_IGNORES, TRUE) === FALSE) {
			$s[] = $position;
		}
	}

	$pris = [];

	foreach($s as $k => $position) {

		$type = fonctionsType($jetons[$position]);

		if(isset($pris[$k])) {
			continue;
		}

		// Un attribut nommé hors du HTML : `'onclick' => …`, la clé d'un tableau d'attributs (`FormUi`),
		// `$d->attributes['onclick'] = …`, `.= …` ou `??= …`, et `attr('onclick', …)` du cadriciel. La valeur se lit
		// ensuite comme toute chaine, son HTML excepté pour un `on…`, que le JavaScript juge en entier :
		// `'href' => '<script>…'` porte aussi du HTML.
		$chaine = NULL;
		$cleJs = FALSE;

		if($type === T_CONSTANT_ENCAPSED_STRING and preg_match('/^(on[a-z]+|style|href|src|action|formaction|xlink:href)$/i', fragmentsDecoder($jetons[$position][1]))) {

			$cle = strtolower(fragmentsDecoder($jetons[$position][1]));
			$valeur = NULL;
			$avant = ($k > 0) ? $jetons[$s[$k - 1]] : NULL;

			if(isset($s[$k + 2]) and fonctionsType($jetons[$s[$k + 1]]) === T_DOUBLE_ARROW) {
				$valeur = $k + 2;
			} else if(isset($s[$k + 3]) and fonctionsTexte($avant) === '[' and fonctionsTexte($jetons[$s[$k + 1]]) === ']' and in_array(fonctionsType($jetons[$s[$k + 2]]), ['=', T_CONCAT_EQUAL, T_COALESCE_EQUAL], TRUE)) {
				$valeur = $k + 3;
			} else if($k > 1 and isset($s[$k + 2]) and fonctionsTexte($avant) === '(' and strtolower(ltrim(fonctionsTexte($jetons[$s[$k - 2]]), '\\')) === 'attr' and fonctionsTexte($jetons[$s[$k + 1]]) === ',') {
				$valeur = $k + 2;
			}

			if($valeur !== NULL) {
				$pris[$k] = TRUE;
				$chaine = fragmentsChaine($jetons, $s, $valeur, $pris);
				$langue = str_starts_with($cle, 'on') ? 'js' : ($cle === 'style' ? 'css' : 'adresse');
				fragmentsAjouter($chemin, $retenues, $sortie, $chaine, $langue, 'cle', $cle, 0, strlen($chaine['texte']));
				$cleJs = ($langue === 'js');
			}

		}

		if($chaine === NULL) {

			if(fragmentsEstLitteral($jetons[$position]) === FALSE) {
				continue;
			}

			$chaine = fragmentsChaine($jetons, $s, $k, $pris);

		}

		$texte = $chaine['texte'];

		// Une chaine qui porte `url`, `image-set`, `@import` ou un échappement CSS se juge recollée, où qu'elle serve
		// (`$style .= …`).
		if(preg_match('/url|image-set|@import|\\\\[0-9a-f]{1,6}/i', $texte)) {
			fragmentsAjouter($chemin, $retenues, $sortie, $chaine, 'css', 'chaine', '', 0, strlen($texte), 'litteraux');
		}

		if($cleJs) {
			continue;
		}

		// Un attribut entre guillemets, entre apostrophes ou sans rien, comme le lit le navigateur.
		$valeurAttribut = '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))';

		preg_match_all('/(?<![\w:-])(on[a-z]+|style)'.$valeurAttribut.'/i', $texte, $attributs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach($attributs as $attribut) {
			$valeur = fragmentsGroupe($attribut, [2, 3, 4]);
			$nom = strtolower($attribut[1][0]);
			fragmentsAjouter($chemin, $retenues, $sortie, $chaine, str_starts_with($nom, 'on') ? 'js' : 'css', 'attribut', $nom, $valeur[1], $valeur[1] + strlen($valeur[0]));
		}

		// Une adresse qu'un clic ou un envoi exécute (`href="javascript:…"`), écrite en clair ou en entités.
		preg_match_all('/(?<![\w:-])(href|src|action|formaction|xlink:href)'.$valeurAttribut.'/i', $texte, $adresses, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach($adresses as $adresse) {
			$valeur = fragmentsGroupe($adresse, [2, 3, 4]);
			if(preg_match('/[:&]/', $valeur[0])) {
				fragmentsAjouter($chemin, $retenues, $sortie, $chaine, 'adresse', 'attribut', strtolower($adresse[1][0]), $valeur[1], $valeur[1] + strlen($valeur[0]));
			}
		}

		preg_match_all('/<(script|style)\b([^>]*)>(.*?)(<\/\1\s*>|$)/is', $texte, $balises, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach($balises as $balise) {

			$nom = strtolower($balise[1][0]);
			$attributsBalise = $balise[2][0];

			if($nom === 'script') {

				// Un script chargé : son adresse se juge comme celle d'une feuille.
				if(preg_match('/(?<![\w-])src'.$valeurAttribut.'/i', $attributsBalise, $source, PREG_OFFSET_CAPTURE)) {
					$valeur = fragmentsGroupe($source, [1, 2, 3]);
					$debut = $balise[2][1] + $valeur[1];
					fragmentsAjouter($chemin, $retenues, $sortie, $chaine, 'charge', 'balise', 'script', $debut, $debut + strlen($valeur[0]));
				}

				$sorte = preg_match('/(?<![\w-])type'.$valeurAttribut.'/i', $attributsBalise, $typeBalise, PREG_UNMATCHED_AS_NULL) ? strtolower(trim(fragmentsEntites(implode('', array_slice($typeBalise, 1))))) : '';

				// Seuls les types de donnée se sautent : tout autre type, `text/ecmascript` compris, s'exécute.
				if(in_array($sorte, FRAGMENTS_DONNEES, TRUE)) {
					continue;
				}

				if($sorte === 'importmap') {
					$nom = 'importmap';
				}

			}

			fragmentsAjouter($chemin, $retenues, $sortie, $chaine, $nom === 'style' ? 'css' : 'js', 'balise', $nom, $balise[3][1], $balise[3][1] + strlen($balise[3][0]));

		}

		// Une feuille ou un script lié par `<link>` : son adresse se juge comme celle d'un `@import`.
		preg_match_all('/<link\b([^>]*)>/i', $texte, $liens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach($liens as $lien) {
			if(preg_match('/(?<![\w-])rel\s*=\s*["\']?[^"\'>]*\b(stylesheet|preload|modulepreload|prefetch|import)\b/i', fragmentsEntites($lien[1][0])) and preg_match('/(?<![\w-])href'.$valeurAttribut.'/i', $lien[1][0], $cible, PREG_OFFSET_CAPTURE)) {
				$valeur = fragmentsGroupe($cible, [1, 2, 3]);
				$debut = $lien[1][1] + $valeur[1];
				fragmentsAjouter($chemin, $retenues, $sortie, $chaine, 'charge', 'balise', 'link', $debut, $debut + strlen($valeur[0]));
			}
		}

	}

}

/**
 * Un attribut décodé comme le lit le navigateur, qui admet `&#115` sans point-virgule.
 */
function fragmentsEntites(string $texte): string {

	$texte = preg_replace_callback('/&#(x[0-9a-f]+|[0-9]+);?/i', function(array $trouve): string {
		$code = str_starts_with(strtolower($trouve[1]), 'x') ? hexdec(substr($trouve[1], 1)) : (int)$trouve[1];
		return (($code > 0 and $code <= 0x10FFFF) ? mb_chr($code, 'UTF-8') : FALSE) ?: "\u{FFFD}";
	}, $texte);

	return html_entity_decode($texte, ENT_QUOTES | ENT_HTML5);

}

/**
 * Le premier des groupes `$rangs` qui a capturé, `[texte, position]`.
 */
function fragmentsGroupe(array $trouve, array $rangs): array {

	foreach($rangs as $rang) {
		if(isset($trouve[$rang]) and $trouve[$rang][1] !== -1) {
			return $trouve[$rang];
		}
	}

	return ['', 0];

}

function fragmentsEstLitteral(string|array $jeton): bool {
	return in_array(fonctionsType($jeton), [T_CONSTANT_ENCAPSED_STRING, '"', T_START_HEREDOC, T_INLINE_HTML], TRUE);
}

/**
 * La chaine recollée qui commence au jeton `$s[$k]` : `['texte' => …, 'morceaux' => [[début, ligne, texte], …]]`.
 * Les jetons littéraux qu'elle prend sont notés dans `$pris`, pour qu'aucun n'ouvre une seconde chaine.
 */
function fragmentsChaine(array $jetons, array $s, int $k, array &$pris): array {

	$morceaux = [];
	$texte = '';

	$ajouter = function(string $morceau, int $ligne) use (&$morceaux, &$texte) {
		$morceaux[] = [strlen($texte), $ligne, $morceau];
		$texte .= $morceau;
	};

	while(TRUE) {

		$ligne = fragmentsLigne($jetons, $s[$k] ?? NULL);

		if(isset($s[$k]) and fragmentsEstLitteral($jetons[$s[$k]])) {
			$k = fragmentsOperande($jetons, $s, $k, $pris, $ajouter);
		} else {
			$k = fragmentsSauter($jetons, $s, $k);
			$ajouter(FRAGMENTS_TROU, $ligne);
		}

		if(isset($s[$k]) and fonctionsTexte($jetons[$s[$k]]) === '.' and is_string($jetons[$s[$k]])) {
			$k++;
		} else {
			return ['texte' => $texte, 'morceaux' => $morceaux];
		}

	}

}

/**
 * Lit le littéral qui commence à `$s[$k]` et rend la position qui le suit.
 */
function fragmentsOperande(array $jetons, array $s, int $k, array &$pris, callable $ajouter): int {

	$jeton = $jetons[$s[$k]];
	$type = fonctionsType($jeton);
	$pris[$k] = TRUE;

	if($type === T_CONSTANT_ENCAPSED_STRING) {
		$ajouter(fragmentsDecoder($jeton[1]), $jeton[2]);
		return $k + 1;
	}

	if($type === T_INLINE_HTML) {
		$ajouter($jeton[1], $jeton[2]);
		// Une balise d'écho au milieu du HTML : une valeur, puis le HTML qui reprend.
		while(isset($s[$k + 1]) and fonctionsType($jetons[$s[$k + 1]]) === T_OPEN_TAG_WITH_ECHO) {
			$ligne = $jetons[$s[$k + 1]][2];
			for($k = $k + 1; isset($s[$k]) and fonctionsType($jetons[$s[$k]]) !== T_CLOSE_TAG; $k++);
			$ajouter(FRAGMENTS_TROU, $ligne);
			if(isset($s[$k + 1]) and fonctionsType($jetons[$s[$k + 1]]) === T_INLINE_HTML) {
				$k++;
				$pris[$k] = TRUE;
				$ajouter($jetons[$s[$k]][1], $jetons[$s[$k]][2]);
			} else {
				break;
			}
		}
		return $k + 1;
	}

	// `"…{$x}…"` et les heredocs : le texte, et une valeur à chaque interpolation.
	$fin = ($type === '"') ? '"' : T_END_HEREDOC;
	$nowdoc = ($type === T_START_HEREDOC and str_contains($jeton[1], "'"));
	$trou = FALSE;

	for($k = $k + 1; isset($s[$k]) and fonctionsType($jetons[$s[$k]]) !== $fin; $k++) {
		$pris[$k] = TRUE;
		$interne = $jetons[$s[$k]];
		if(fonctionsType($interne) === T_ENCAPSED_AND_WHITESPACE) {
			$ajouter($nowdoc ? $interne[1] : fragmentsEchappements($interne[1]), $interne[2]);
			$trou = FALSE;
		} else if($trou === FALSE) {
			$ajouter(FRAGMENTS_TROU, fragmentsLigne($jetons, $s[$k]));
			$trou = TRUE;
		}
	}

	$pris[$k] = TRUE;

	return $k + 1;

}

/**
 * Saute l'opérande qui n'est pas un littéral (`$x`, `encode($y)`, `(…)`) et rend la position qui le suit.
 */
function fragmentsSauter(array $jetons, array $s, int $k): int {

	$profondeur = 0;

	for(; isset($s[$k]); $k++) {

		$jeton = $jetons[$s[$k]];
		$type = fonctionsType($jeton);

		if($profondeur === 0 and ((is_string($jeton) and $jeton === '.') or in_array($type, FRAGMENTS_FINS, TRUE))) {
			break;
		}

		// `#[` d'un attribut de closure se ferme par `]`.
		if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], TRUE)) {
			$profondeur++;
		} else if(in_array($type, [')', ']', '}'], TRUE)) {
			if($profondeur === 0) {
				break;
			}
			$profondeur--;
		}

	}

	return $k;

}

function fragmentsLigne(array $jetons, ?int $position): int {

	for(; $position !== NULL and $position >= 0; $position--) {
		if(is_array($jetons[$position])) {
			return $jetons[$position][2];
		}
	}

	return 1;

}

/**
 * La valeur d'un littéral PHP entre apostrophes ou guillemets.
 */
function fragmentsDecoder(string $litteral): string {

	$corps = substr($litteral, 1, -1);

	return ($litteral[0] === "'") ? strtr($corps, ['\\\\' => '\\', "\\'" => "'"]) : fragmentsEchappements($corps);

}

/**
 * Le texte d'une chaine entre guillemets ou d'un heredoc, échappements écrits comme PHP les lit, `\u{…}` compris.
 */
function fragmentsEchappements(string $corps): string {

	$corps = preg_replace_callback('/(?<!\\\\)\\\\u\{([0-9a-fA-F]{1,6})\}/', fn($trouve) => mb_chr(hexdec($trouve[1]), 'UTF-8') ?: '', $corps);

	return stripcslashes($corps);

}

/**
 * La ligne du fichier où tombe la position `$position` de la chaine.
 */
function fragmentsLigneA(array $morceaux, int $position): int {

	$retenu = $morceaux[0];

	foreach($morceaux as $morceau) {
		if($morceau[0] <= $position) {
			$retenu = $morceau;
		}
	}

	return $retenu[1] + substr_count(substr($retenu[2], 0, max(0, $position - $retenu[0])), "\n");

}

/**
 * Ajoute le fragment `[$debut, $fin[` de la chaine s'il touche une ligne retenue.
 */
function fragmentsAjouter(string $chemin, ?array $retenues, array &$sortie, array $chaine, string $langue, string $sorte, string $nom, int $debut, int $fin, string $cible = 'fragments'): void {

	$texte = substr($chaine['texte'], $debut, $fin - $debut);
	$lignes = [];
	$position = $debut;

	foreach(explode("\n", $texte) as $morceau) {
		$finLigne = $position + strlen($morceau);
		$couvertes = [fragmentsLigneA($chaine['morceaux'], $position), fragmentsLigneA($chaine['morceaux'], $finLigne)];
		foreach($chaine['morceaux'] as [$depart, $ligne, $contenu]) {
			if($depart < $finLigne and $depart + strlen($contenu) > $position) {
				$couvertes[] = fragmentsLigneA($chaine['morceaux'], max($depart, $position));
			}
		}
		$couvertes = array_values(array_unique($couvertes));
		sort($couvertes);
		$lignes[] = $couvertes;
		$position = $finLigne + 1;
	}

	if($retenues !== NULL and array_intersect_key($retenues, array_flip(array_merge(...$lignes))) === []) {
		return;
	}

	$sortie[$cible][] = ['fichier' => $chemin, 'langue' => $langue, 'sorte' => $sorte, 'nom' => $nom, 'texte' => $texte, 'lignes' => $lignes];

}
