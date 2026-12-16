<?php
namespace design;

/**
 * Test-sentinelle : un lien qui couvre son rang porte `util-link-cover`, qui lui retire le souligné au survol, et
 * ne le couvre que sous 768 px, là où le socle retire ce souligné. L'étendue d'un `util-link-cover` ne s'écrit que
 * dans le socle.
 *
 * Décidé le 2026-11-08 : un rang de tableau cliquable en entier ne souligne jamais son lien au survol, le survol
 * du rang suffit, et la règle est générale. Le lien couvre le rang par un `::after` étendu, donc il est survolé
 * partout où passe le pointeur, et le souligné du lien (`a:hover`, reboot.css) courait sous le nom à chaque survol
 * du rang. `util-link-cover` (component.css) le retire sous `@media not all and (min-width: 768px)`, quand le tableau passe en
 * rangs ; au-dessus, le rang ne s'ouvre plus entier et le lien garde son souligné de lien ordinaire. Depuis le
 * 2026-11-08, le composant pose aussi l'étendue, la couleur et le rang positionné : une feuille d'écran qui
 * l'étendait à son tour en faisait une recopie, et cinq feuilles en portaient une. Une étendue `a.util-link-cover::after`
 * hors de component.css est donc refusée (`RULE_OUTSIDE`), sans déclaration possible.
 *
 * Le relevé lit les feuilles suivies par git. Il prend toute règle dont un sélecteur finit par `::after` sur un lien,
 * `a` ou `.util-button`, et qui pose à la fois `position: absolute` et `inset: 0`. Le sélecteur du lien doit nommer
 * `.util-link-cover` : la classe est alors exigée dans le balisage par l'étendue elle-même, sans quoi le rang ne
 * s'ouvrirait plus. Un composant du socle qui retire le souligné par sa propre règle se déclare avec sa raison, par
 * `chemin:sélecteur`. Une étendue `util-link-cover` posée hors du media du téléphone, `not all and (min-width: 768px)`
 * ou `max-width: 767px`, est refusée sans déclaration possible : à cette largeur, le lien couvrirait son rang en
 * gardant son souligné. Le jumeau de l'étendue pour util-table-stack-md-down, gardé par
 * `:where(.util-table-stack-md-down)` sous `not all and (min-width: 992px)`, y est admis : le socle y retire aussi le
 * souligné, et `TableStackMdDownSentinel` le tient égal à l'étendue du téléphone.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un lien nommé par une classe seule (`.planning-time-link::after`), que rien ne désigne comme un lien ;
 * - une étendue écrite en `top`, `right`, `bottom` et `left` plutôt qu'en `inset: 0` ;
 * - une étendue posée sur le rang plutôt que sur le lien ;
 * - un media écrit sous un autre seuil que ces deux formes, qu'elle tient pour hors du téléphone.
 *
 * Lancement : dev/test package=design file=LinkCoverSentinel
 */
class LinkCoverSentinelTest extends \dev\SentinelTest {

	const RULE = 'linkCover';

	const RULE_WIDE = 'linkCoverWide';

	const RULE_OUTSIDE = 'linkCoverOutside';

	const SOCLE = 'main/main/static/css/component.css';

	/**
	 * Les liens étendus sans `util-link-cover`, par `chemin:sélecteur`, avec la règle qui retire leur souligné.
	 */
	const OWN_RULE = [
		'main/main/static/css/component.css:.util-card-link > .util-card-title > a::after' => 'util-card-link retire le souligné de son titre au survol par sa propre règle, sous (hover: hover)',
		'main/main/static/css/component.css:.util-record-item-open .util-record-action > a::after' => 'le lien est un crayon seul, sans texte à souligner',
		'main/main/static/css/component.css:.util-table-row-open > .util-table-stack-action > a::after' => 'util-table-row-open retire le souligné de son lien au survol par sa propre règle, sous (hover: hover)',
		'main/presentation/static/css/aides.css:.aides-figure a::after' => 'la page publique des aides retire le souligné de ses chiffres par .aides-figure a:hover',
	];

	/**
	 * Les étendues `util-link-cover` posées à toutes les largeurs par une variante du socle qui retire elle-même le
	 * souligné de son lien, par `chemin:sélecteur`, avec cette raison : la seule exception au refus d'une étendue hors du
	 * media du téléphone.
	 */
	const WIDE_OWN_RULE = [
		'main/main/static/css/component.css::where(.util-link-cover-wide) a.util-link-cover::after' => 'util-link-cover-wide retire le souligné de son lien au survol par sa propre règle, à toutes les largeurs',
		'main/main/static/css/component.css:.util-deck-row a.util-link-cover::after' => 'une util-deck-row couverte retire le souligné de son lien au survol par sa propre règle, à toutes les largeurs',
	];

	/**
	 * Le nombre de feuilles lues, pour prouver que la lecture a eu lieu.
	 */
	private int $read = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			$this->read++;

			foreach(self::findCovers((string)file_get_contents($path)) as [$rule, $selector, $line]) {

				if($rule === self::RULE_OUTSIDE and $file === self::SOCLE) {
					continue;
				}

				$this->addFoundKey($rule, $file, $selector, $line);

			}

		}

	}

	/**
	 * Les sélecteurs qui étendent un lien sans `util-link-cover` (`RULE`), avec la classe hors de
	 * `@media not all and (min-width: 768px)` et hors des jumeaux gardés par `:where(.util-table-stack-md-down)` sous
	 * 992 px (`RULE_WIDE`), ou avec la classe dans l'un d'eux (`RULE_OUTSIDE`, que seul le socle peut porter), avec leur
	 * ligne.
	 *
	 * @return array<array{string, string, int}>
	 */
	public static function findCovers(string $css): array {

		// Les commentaires s'effacent en gardant leurs retours à la ligne, pour que les lignes restent justes.
		$css = preg_replace_callback('#/\*.*?\*/#s', fn(array $match) => str_repeat("\n", substr_count($match[0], "\n")), $css);

		$narrow = self::findNarrowRanges($css, 'max-width\s*:\s*767px|not all and \(min-width\s*:\s*768px\)');
		$twin = self::findNarrowRanges($css, 'not all and \(min-width\s*:\s*992px\)');

		$covers = [];

		preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach($matches as $match) {

			$body = $match[2][0];

			if(
				preg_match('/(^|[;\s])position\s*:\s*absolute\b/', $body) === 0 or
				preg_match('/(^|[;\s])inset\s*:\s*0(px)?\s*(;|$)/', $body) === 0
			) {
				continue;
			}

			$offset = $match[1][1];

			foreach(explode(',', $match[1][0]) as $part) {

				$selector = trim($part);
				$line = substr_count($css, "\n", 0, $offset + strlen($part) - strlen(ltrim($part))) + 1;
				$offset += strlen($part) + 1;

				if(preg_match('/^(.*?)::?after$/', $selector, $subject) === 0) {
					continue;
				}

				$compounds = preg_split('/\s*[\s>+~]\s*/', trim($subject[1]));
				$last = end($compounds);

				$isLink = (
					preg_match('/^a($|[.:\[#])/', $last) === 1 or
					preg_match('/\.util-button($|[.:\[#])/', $last) === 1
				);

				if($isLink === FALSE) {
					continue;
				}

				if(preg_match('/\.util-link-cover($|[.:\[#])/', $last) === 0) {
					$covers[] = [self::RULE, $selector, $line];
				} else if(self::isWithin($narrow, $match[1][1]) === FALSE and (str_contains($selector, TableStackMdDownSentinelTest::GUARD) === FALSE or self::isWithin($twin, $match[1][1]) === FALSE)) {
					$covers[] = [self::RULE_WIDE, $selector, $line];
				} else {
					$covers[] = [self::RULE_OUTSIDE, $selector, $line];
				}

			}

		}

		return $covers;

	}

	/**
	 * Les plages, par décalage dans la feuille, des blocs dont la condition répond à `$condition` : ceux du téléphone,
	 * `@media not all and (min-width: 768px)` ou `@media (max-width: 767px)`, ou ceux des jumeaux de
	 * util-table-stack-md-down, sous 992 px.
	 *
	 * @return array<array{int, int}>
	 */
	private static function findNarrowRanges(string $css, string $condition): array {

		$ranges = [];

		preg_match_all('/@(?:media|container)[^{]*(?:'.$condition.')[^{]*\{/', $css, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [$prelude, $start]) {

			$depth = 1;
			$position = $start + strlen($prelude);

			while($depth > 0 and $position < strlen($css)) {
				$depth += match($css[$position]) {
					'{' => 1,
					'}' => -1,
					default => 0,
				};
				$position++;
			}

			$ranges[] = [$start, $position];

		}

		return $ranges;

	}

	private static function isWithin(array $ranges, int $offset): bool {

		foreach($ranges as [$start, $end]) {
			if($offset > $start and $offset < $end) {
				return TRUE;
			}
		}

		return FALSE;

	}

	public function testDetectors(): void {

		$css = <<<'CSS'
			/* Un commentaire
			   sur deux lignes. */
			.a > td > a::after {
				content: "";
				position: absolute;
				inset: 0;
			}
			@media not all and (min-width: 768px) {
				.b .util-button::after,
				.c > a.util-link-cover::after {
					content: "";
					position: absolute;
					inset: 0;
				}
			}
			.d a::after {
				content: "";
				position: absolute;
				inset: 0 auto auto 0;
			}
			.e::after, .f > a:hover::before {
				position: absolute;
				inset: 0;
			}
			.g a.util-link-cover-not::after {
				position: absolute;
				inset: 0;
			}
			.h > a.util-link-cover::after {
				position: absolute;
				inset: 0;
			}
			@media (min-width: 768px) {
				@media not all and (min-width: 992px) {
					:where(.util-table-stack-md-down) a.util-link-cover::after,
					.i > a.util-link-cover::after {
						position: absolute;
						inset: 0;
					}
				}
			}
			@media (min-width: 992px) {
				:where(.util-table-stack-md-down) a.util-link-cover::after {
					position: absolute;
					inset: 0;
				}
			}
			CSS;

		$this->assertEquals([
			[self::RULE, '.a > td > a::after', 3],
			[self::RULE, '.b .util-button::after', 9],
			[self::RULE_OUTSIDE, '.c > a.util-link-cover::after', 10],
			[self::RULE, '.g a.util-link-cover-not::after', 25],
			[self::RULE_WIDE, '.h > a.util-link-cover::after', 29],
			[self::RULE_OUTSIDE, ':where(.util-table-stack-md-down) a.util-link-cover::after', 35],
			[self::RULE_WIDE, '.i > a.util-link-cover::after', 36],
			[self::RULE_WIDE, ':where(.util-table-stack-md-down) a.util-link-cover::after', 43],
		], self::findCovers(str_replace("\t", '', $css)));

	}

	public function testLinkCover(): void {

		$this->assertTrue($this->read >= 100, 'les feuilles ne se lisent plus ('.$this->read.' lues, plus de 300 le 2026-11-08) : aucun lien étendu ne paraîtrait');

		$this->assertDeclared(self::RULE_OUTSIDE, [], 'étendue de util-link-cover recopiée hors du socle, qui la pose déjà avec la couleur et le rang positionné (le code fait foi : retirer la règle de la feuille de l\'écran)');

		$this->assertDeclared(self::RULE_WIDE, self::WIDE_OWN_RULE, 'lien util-link-cover étendu hors de @media not all and (min-width: 768px), où le socle lui laisse son souligné (le code fait foi : poser l\'étendue dans ce media, ou retirer l\'étendue si le rang ne s\'ouvre pas entier)');

		$this->assertDeclared(self::RULE, self::OWN_RULE, 'lien étendu sur son rang sans util-link-cover (le code fait foi : poser util-link-cover sur le lien dans le balisage, puis nommer a.util-link-cover dans le sélecteur de l\'étendue ; un composant du socle qui retire lui-même le souligné se déclare avec sa règle)');

	}

}
?>
