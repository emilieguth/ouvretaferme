<?php
namespace learning;

/**
 * Les balises qu'un texte de leçon peut porter, `{{nom}}`, `{{nom:argument}}` ou
 * `{{nom:argument|forme neutre}}`, que le rendu (`PlaceholderUi`) remplace par une valeur du logiciel
 * ou du lecteur.
 * `learning` n'en déclare aucune et ne nomme pas les packages qui le font : chacun répond à
 * `getPlaceholders` par ses noms, de la forme
 * `<nom> => ['accepts' => fn(Course $eCourse): bool, 'check' => fn(?string $argument, ?string $neutral, bool $isTitle, bool $alone): ?string]`.
 *
 * - `accepts` est la borne : les formations où le nom vaut, et donc où le package le rend.
 * - `check` juge une balise écrite et rend le nom du refus, préfixé du package qui en tient le
 *   message (`training\Placeholder::link`), ou NULL. `$alone` dit que la balise est seule dans son
 *   paragraphe, `$isTitle` qu'elle est dans le titre d'un bloc.
 * - `arguments`, facultatif, rend les arguments que l'éditeur propose à la frappe de `{{`, NULL pour
 *   une balise sans argument (`getProposals()`). Un nom sans `arguments` vaut sans être proposé.
 *
 * Le moteur ne juge que dans une formation où au moins un nom vaut : ailleurs, le rendu ne remplace
 * rien, et un texte entre accolades y est un texte comme un autre. Il garde les règles communes à
 * tous les noms : pas de balise dans un attribut, aucun nom inconnu, aucun nom hors de sa borne, et
 * aucune accolade laissée par une balise coupée ou inachevée.
 *
 * Rien n'est mémoïsé : la liste se recompose à chaque lecture, par quelques appels qui ne lisent
 * aucune base. Elle n'est pas gardée par `hasAccountingApp()`, comme `\structure\FeatureLib` : un
 * package ouvert peut déclarer ses balises, et sans package qui réponde la liste est vide.
 */
class PlaceholderLib {

	use \Notifiable;

	/**
	 * Une balise sans balise HTML ni accolade à l'intérieur : la plus profonde, lue en premier, et
	 * remplacée par sa forme neutre avant de lire celle qui la contient (« le livre de
	 * {{structure|votre structure}} » dans le texte d'un lien).
	 */
	const PATTERN_INNER = '/\{\{([^{}<]*)\}\}/u';

	/**
	 * Les parties de ce qu'une balise porte entre ses accolades : le nom, sans les espaces qui
	 * l'entourent, puis l'argument et la forme neutre tels qu'écrits, NULL quand ils manquent. Le
	 * contrôle et le rendu (`PlaceholderUi`) lisent une balise avec ce même motif.
	 */
	const PATTERN_PARTS = '/^\s*([^:|]*?)\s*(?::([^|]*))?(?:\|(.*))?$/us';

	/**
	 * Les bornes du jeton qui tient la place d'une balise lue : deux caractères de la zone d'usage
	 * privé, qu'aucun éditeur n'écrit.
	 */
	const TOKEN_OPEN = "\u{E000}";
	const TOKEN_CLOSE = "\u{E001}";

	public static function getDeclarations(): array {

		$declarations = [];

		foreach(self::notify('getPlaceholders') as $declarationsByPackage) {

			foreach($declarationsByPackage as $name => $declaration) {

				if(array_key_exists($name, $declarations)) {
					throw new \Exception('Placeholder '.$name.' is declared twice');
				}

				$declarations[$name] = $declaration;

			}

		}

		return $declarations;

	}

	/**
	 * Les déclarations des noms qui valent dans cette formation.
	 */
	public static function getByCourse(Course $eCourse): array {
		return array_filter(self::getDeclarations(), fn(array $declaration): bool => $declaration['accepts']($eCourse));
	}

	/**
	 * Ce que l'éditeur d'une leçon de cette formation propose à la frappe de `{{`, un nom et un argument
	 * par entrée, dans l'ordre où les packages les déclarent. Le libellé et la forme neutre de chaque
	 * entrée sont de la présentation, déclarés par le package qui rend le nom (`getPlaceholderLabels`).
	 */
	public static function getProposals(Course $eCourse): array {

		$proposals = [];

		foreach(self::getByCourse($eCourse) as $name => $declaration) {

			if(array_key_exists('arguments', $declaration) === FALSE) {
				continue;
			}

			foreach($declaration['arguments']() as $argument) {
				$proposals[] = ['name' => $name, 'argument' => $argument];
			}

		}

		return $proposals;

	}

	/**
	 * Le refus d'un texte de bloc, levé sur le champ qui l'écrit (`$wrapper`, celui que `build()` passe
	 * à l'étape) : le nom du refus ne porte pas de propriété d'où l'écran le déduirait. Le texte est la
	 * valeur enregistrée, après l'éditeur : c'est elle que le rendu lira.
	 */
	public static function check(string $text, bool $isTitle, Course $eCourse, ?string $wrapper = NULL): void {

		$refusal = self::getRefusal($text, $isTitle, $eCourse);

		if($refusal !== NULL) {

			[$fail, $placeholder] = $refusal;

			throw new \FailException($fail, ['placeholder' => $placeholder], $wrapper);

		}

	}

	/**
	 * Un nom, un objectif, un énoncé ou un choix ne porte aucune balise dans une formation où des
	 * noms valent : le rendu ne les remplace que dans les blocs, et le lecteur y verrait les accolades.
	 * Un nom inconnu y est refusé aussi, pour la même raison.
	 */
	public static function checkOutside(?string $text, Course $eCourse, ?string $wrapper = NULL): void {

		if(
			$text === NULL or
			str_contains($text, '{{') === FALSE or
			self::getByCourse($eCourse) === []
		) {
			return;
		}

		preg_match('/\{\{[^}]*\}?\}?/u', $text, $match);

		throw new \FailException('learning\Placeholder::outside', ['placeholder' => $match[0]], $wrapper);

	}

	/**
	 * Le premier refus d'un texte de bloc, `[nom du refus, balise telle qu'écrite]`, ou NULL. Le texte
	 * est lu comme le rendu le lit : chaque balise reconnue y est remplacée par un jeton, la plus
	 * profonde d'abord, et ce qui reste entre accolades, d'un seul tenant ou coupé par une balise HTML,
	 * est une balise que le rendu laisserait telle quelle. Le jeton, sans accolade ni chevron, ne se lit
	 * pas comme une balise ; il se remplace par la balise qu'il tient dans ce que le refus montre à
	 * l'auteur, qui y retrouve son texte.
	 */
	public static function getRefusal(string $text, bool $isTitle, Course $eCourse): ?array {

		// Une seule accolade suffit à demander la lecture : une balise coupée par une mise en forme n'en
		// porte pas deux à la suite.
		if(str_contains($text, '{') === FALSE) {
			return NULL;
		}

		$declarationsAccepted = self::getByCourse($eCourse);

		if($declarationsAccepted === []) {
			return NULL;
		}

		// Un caractère de jeton écrit dans le texte s'y lirait comme une balise déjà lue, qui n'existe pas.
		if(
			str_contains($text, self::TOKEN_OPEN) or
			str_contains($text, self::TOKEN_CLOSE)
		) {
			return ['learning\Placeholder::character', ''];
		}

		$declarations = self::getDeclarations();

		// Le rendu ne remplace que le texte, jamais un attribut, où une balise resterait telle quelle, ou
		// enverrait le nom de la structure du lecteur à un autre site par l'adresse d'un lien. La balise
		// HTML se lit jusqu'au `>` qui suit ses attributs entre guillemets, un `>` pouvant y être écrit.
		preg_match_all('/<[a-zA-Z][^>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*)*>/u', $text, $matches);

		foreach($matches[0] as $tag) {

			if(str_contains($tag, '{{')) {
				return ['learning\Placeholder::attribute', $tag];
			}

		}

		$placeholders = [];

		while(preg_match(self::PATTERN_INNER, $text, $match, PREG_OFFSET_CAPTURE) === 1) {

			[$placeholderRead, $offset] = $match[0];

			$placeholder = self::expand($placeholderRead, $placeholders);

			// Le contrôle déclaré lit l'argument et la forme neutre tels qu'écrits, balises intérieures
			// comprises : c'est au package qui les rend de dire lesquelles il sait remplacer.
			preg_match(self::PATTERN_PARTS, self::expand($match[1][0], $placeholders), $parts, PREG_UNMATCHED_AS_NULL);

			// Le motif ne peut pas échouer, chaque partie y étant facultative.
			[, $name, $argument, $neutral] = $parts;

			if(array_key_exists($name, $declarations) === FALSE) {
				return ['learning\Placeholder::unknown', $placeholder];
			}

			if(array_key_exists($name, $declarationsAccepted) === FALSE) {
				return ['learning\Placeholder::excluded', $placeholder];
			}

			$before = substr($text, 0, $offset);
			$after = substr($text, $offset + strlen($placeholderRead));

			$alone = (
				preg_match('#<p(?:\s[^>]*)?>\s*$#u', $before) === 1 and
				preg_match('#^\s*</p>#u', $after) === 1
			);

			$fail = $declarationsAccepted[$name]['check']($argument, $neutral, $isTitle, $alone);

			if($fail !== NULL) {
				return [$fail, $placeholder];
			}

			$text = $before.self::TOKEN_OPEN.count($placeholders).self::TOKEN_CLOSE.$after;

			$placeholders[] = $placeholder;

		}

		// Toute balise que le rendu laisserait telle quelle s'ouvre par deux accolades, à la suite ou
		// séparées par une mise en forme : coupée plus loin, ou inachevée, elle se montre depuis là. La
		// citation s'arrête au premier balisage, ou à la fin du texte, qui est la valeur enregistrée avec
		// son enveloppe : le message s'insère en HTML et ne montre à l'auteur que ce qu'il a tapé.
		if(preg_match('/\{(?:<[^>]*>)*\{/u', $text, $match, PREG_OFFSET_CAPTURE) === 0) {
			return NULL;
		}

		preg_match('/\{(?:<[^>]*>)*\{[^{}<]*\}{0,2}/u', $text, $match, 0, $match[0][1]);

		return ['learning\Placeholder::broken', self::expand(preg_replace('/<[^>]*>/u', '', $match[0]), $placeholders)];

	}

	/**
	 * Le texte où chaque jeton est remplacé par la balise qu'il tient, telle qu'écrite.
	 */
	private static function expand(string $text, array $placeholders): string {

		return preg_replace_callback(
			'/'.self::TOKEN_OPEN.'(\d+)'.self::TOKEN_CLOSE.'/u',
			fn(array $match): string => $placeholders[(int)$match[1]],
			$text
		);

	}

}
?>
