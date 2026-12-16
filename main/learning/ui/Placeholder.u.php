<?php
namespace learning;

/**
 * Le rendu des balises d'une leçon (`PlaceholderLib`), dans le HTML de ses blocs, après
 * `EditorUi::value()` et `encode()` des titres : les formes neutres y sont déjà du HTML, que le rendu
 * reprend tel quel. `learning` ne rend aucun nom et ne nomme pas les packages qui le font : chacun
 * répond à `getPlaceholderRenderers` par ses noms, de la forme
 * `<nom> => ['paragraph' => bool, 'nested' => [<nom>, …], 'render' => fn(Lesson $eLesson, ?string $argument, ?string $neutral): ?string]`.
 *
 * - `render` rend le HTML qui remplace la balise, ou NULL pour la laisser telle qu'écrite.
 * - `paragraph` dit que la balise est seule dans son paragraphe et que le rendu remplace le
 *   paragraphe entier, `''` le retirant : un bloc n'a pas sa place dans un `<p>`. Son `render` reçoit
 *   en quatrième argument la balise ouvrante du paragraphe, qu'il reprend s'il rend un paragraphe, et
 *   avec elle son alignement. Ailleurs que seule dans un `<p>`, la balise reste telle qu'écrite.
 * - `nested` nomme les balises qu'une balise de ce nom peut contenir, rendues avant elle : `render`
 *   reçoit l'argument et la forme neutre où elles sont déjà remplacées. Une balise qui en contient une
 *   autre, ou une que le rendu a laissée telle qu'écrite, reste telle qu'écrite.
 *
 * Seuls les noms qui valent dans la formation de la leçon se rendent (`LessonLib::fillContent()`) :
 * ailleurs, un texte entre accolades est un texte comme un autre. Une balise que le rendu ne reconnaît
 * pas en entier reste telle quelle, accolades comprises : une leçon écrite avant le contrôle des
 * balises n'y est pas passée, et un texte visible vaut mieux qu'un lien vers un écran inventé.
 *
 * Le texte se lit comme le contrôle le lit (`PlaceholderLib::getRefusal()`), avec les mêmes motifs :
 * la balise la plus profonde d'abord, remplacée par un jeton le temps de lire celle qui la contient.
 */
class PlaceholderUi {

	use \Notifiable;

	public function replace(string $html, Lesson $eLesson): string {

		$eLesson->expects(['placeholdersAccepted']);

		if(
			$eLesson['placeholdersAccepted'] === [] or
			str_contains($html, '{{') === FALSE
		) {
			return $html;
		}

		$renderers = array_intersect_key(array_merge(...self::notify('getPlaceholderRenderers')), array_flip($eLesson['placeholdersAccepted']));

		// Seul le texte se remplace, jamais l'intérieur d'une balise : une balise écrite dans l'URL d'un
		// bouton ou le texte alternatif d'une image enverrait une donnée du lecteur à un autre site, ou
		// glisserait un lien dans un attribut. Le découpage tient parce que le rendu échappe `<` et `>`
		// dans tout attribut (`saveHTML()` de l'éditeur comme `encode()`), un `>` saisi dans un attribut
		// compris.
		$segments = preg_split('/(<[^>]*>)/', $html, flags: PREG_SPLIT_DELIM_CAPTURE);

		for($position = 0; $position < count($segments); $position += 2) {

			// Un texte qui porte déjà un caractère de jeton reste tel qu'écrit : le jeton lu y nommerait une
			// balise qui n'existe pas.
			if(
				str_contains($segments[$position], '{{') and
				str_contains($segments[$position], PlaceholderLib::TOKEN_OPEN) === FALSE and
				str_contains($segments[$position], PlaceholderLib::TOKEN_CLOSE) === FALSE
			) {
				$this->replaceSegment($segments, $position, $eLesson, $renderers);
			}

		}

		return implode('', $segments);

	}

	/**
	 * Chaque balise lue est remplacée par un jeton, qui tient son nom et ce qui la remplace : son rendu,
	 * ou la balise telle qu'écrite, où les balises qu'elle contient sont rendues.
	 */
	private function replaceSegment(array &$segments, int $position, Lesson $eLesson, array $renderers): void {

		$text = $segments[$position];
		$placeholders = [];

		while(preg_match(PlaceholderLib::PATTERN_INNER, $text, $match, PREG_OFFSET_CAPTURE) === 1) {

			[$placeholderRead, $offset] = $match[0];

			// Le motif ne peut pas échouer, chaque partie y étant facultative.
			preg_match(PlaceholderLib::PATTERN_PARTS, $match[1][0], $parts, PREG_UNMATCHED_AS_NULL);

			[, $name, $argument, $neutral] = $parts;

			$before = substr($text, 0, $offset);
			$after = substr($text, $offset + strlen($placeholderRead));

			// Le paragraphe dont la balise est seule : sa balise ouvrante, qu'un rendu de paragraphe reprend.
			$paragraph = (
				$position > 0 and
				$position + 1 < count($segments) and
				preg_match('#^<p(?:\s[^>]*)?>$#u', $segments[$position - 1]) === 1 and
				$segments[$position + 1] === '</p>' and
				preg_match('/^\s*$/u', $before) === 1 and
				preg_match('/^\s*$/u', $after) === 1
			) ? $segments[$position - 1] : NULL;

			$output = $this->render($name, $argument, $neutral, $paragraph, $placeholders, $eLesson, $renderers);

			if(
				$output !== NULL and
				$renderers[$name]['paragraph']
			) {

				$segments[$position - 1] = '';
				$segments[$position] = $output;
				$segments[$position + 1] = '';

				return;

			}

			$text = $before.PlaceholderLib::TOKEN_OPEN.count($placeholders).PlaceholderLib::TOKEN_CLOSE.$after;

			$placeholders[] = [
				'name' => $name,
				'kept' => ($output === NULL),
				'output' => $output ?? $this->expand($placeholderRead, $placeholders),
			];

		}

		$segments[$position] = $this->expand($text, $placeholders);

	}

	/**
	 * Le rendu d'une balise, ou NULL pour la laisser telle qu'écrite : son nom n'est pas rendu dans
	 * cette formation, il remplace un paragraphe où la balise n'est pas seule, elle contient une balise
	 * qu'elle n'accepte pas ou que le rendu a laissée, ou le package qui la rend ne la reconnaît pas.
	 */
	private function render(string $name, ?string $argument, ?string $neutral, ?string $paragraph, array $placeholders, Lesson $eLesson, array $renderers): ?string {

		if(
			array_key_exists($name, $renderers) === FALSE or
			($renderers[$name]['paragraph'] and $paragraph === NULL)
		) {
			return NULL;
		}

		preg_match_all('/'.PlaceholderLib::TOKEN_OPEN.'(\d+)'.PlaceholderLib::TOKEN_CLOSE.'/u', $argument.$neutral, $tokens);

		foreach($tokens[1] as $index) {

			$placeholder = $placeholders[(int)$index];

			if(
				$placeholder['kept'] or
				in_array($placeholder['name'], $renderers[$name]['nested'], TRUE) === FALSE
			) {
				return NULL;
			}

		}

		$argument = ($argument === NULL) ? NULL : $this->expand($argument, $placeholders);
		$neutral = ($neutral === NULL) ? NULL : $this->expand($neutral, $placeholders);

		if($renderers[$name]['paragraph']) {
			return $renderers[$name]['render']($eLesson, $argument, $neutral, $paragraph);
		}

		return $renderers[$name]['render']($eLesson, $argument, $neutral);

	}

	/**
	 * Le texte où chaque jeton est remplacé par ce qui remplace la balise qu'il tient.
	 */
	private function expand(string $text, array $placeholders): string {

		return preg_replace_callback(
			'/'.PlaceholderLib::TOKEN_OPEN.'(\d+)'.PlaceholderLib::TOKEN_CLOSE.'/u',
			fn(array $match): string => $placeholders[(int)$match[1]]['output'],
			$text
		);

	}

}
?>
