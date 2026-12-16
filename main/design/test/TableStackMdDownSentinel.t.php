<?php
namespace design;

/**
 * Test-sentinelle : chaque règle de la carte du téléphone de util-table-stack a son jumeau pour
 * util-table-stack-md-down, de 768 à 991 px, et chaque jumeau a sa règle.
 *
 * Une règle ne vaut que sous une condition de média, et aucune condition ne lit une classe : la variante qui garde
 * la carte jusqu'à 991 px reprend donc chaque règle de la carte dans un bloc
 * `@media (min-width: 768px) { @media not all and (min-width: 992px) { … } }`, ses sélecteurs gardés par
 * `:where(.util-table-stack-md-down)` (`component.css`, après la carte du téléphone). Le relevé lit `reboot.css` et
 * `component.css` par `\dev\CssLib::parseRules()`. Une règle de la carte est une règle posée sous
 * `not all and (min-width: 768px)` dont un sélecteur nomme util-table-stack, util-list-cards, util-link-cover (le
 * lien qui couvre la carte), le plateau de util-list-swipe (util-list-swiped, util-list-dragging) ou
 * `[data-list-press]`, dont les scripts suivent la carte, hors util-list-row et util-table-cross. Une règle qui
 * écarte util-list-row par `:not()` reste une règle de la carte. Le plateau nomme util-list-row dans
 * `:is(tr, .util-list-row)`, qui vaut tout rang, et reste dans le relevé. Chaque
 * jumeau porte, dans la même feuille, les mêmes déclarations dans le même ordre, et les mêmes sélecteurs une fois la garde
 * retirée, où une classe de la largeur de l'écran est devenue celle qui joue de 768 à 991 px (`PALIER`). La garde
 * suit la classe de la liste ou `[data-list-press]`, ou commence le sélecteur en ancêtre quand il ne nomme pas de
 * liste, et un jumeau ne joint aucun sélecteur sans garde. Une règle posée sous 450 ou 576 px n'a pas de jumeau, et
 * une règle posée au-dessus de 450 ou 576 px y perd cette condition.
 *
 * La table de rangs util-list-row, util-list-cards-rows, est hors du relevé comme eux.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une règle de la carte dont aucun sélecteur ne nomme ce que le relevé lit (`tr.tr-sub`), qui peut rester sans
 *   jumeau ;
 * - une garde posée après la classe d'une autre liste que celle du rang ;
 * - une règle au-dessus de 768 px qui toucherait la carte de la variante ;
 * - une règle de package bornée à 768 px.
 *
 * Lancement : dev/test package=design file=TableStackMdDownSentinel
 */
class TableStackMdDownSentinelTest extends \Test {

	const SHEETS = [
		'main/main/static/css/reboot.css',
		'main/main/static/css/component.css',
	];

	const CARD = '@media not all and (min-width: 768px)';

	const TWIN = '@media (min-width: 768px) @media not all and (min-width: 992px)';

	const GUARD = ':where(.util-table-stack-md-down)';

	/**
	 * Les classes posées sur la liste elle-même, après lesquelles vient la garde.
	 */
	const LIST = 'util-table(?:-stack(?:-(?:compact|raise|line|sort|hide-checkbox|hide-truncate))?)?|util-list-cards(?:-(?:end-top|inline))?';

	/**
	 * Une classe de la largeur de l'écran dans un sélecteur de la carte, et celle qui la remplace dans le jumeau : de 768
	 * à 991 px, hide-sm-down ne masque plus et hide-md-up masque, stick-sm ne colle plus.
	 */
	const PALIER = [
		'.hide-sm-down' => '.hide-md-up',
		'.stick-sm, ' => '',
	];

	public function testSheets(): void {

		foreach(self::SHEETS as $sheet) {
			$this->assertEquals([], self::getGaps(file_get_contents(\dev\SentinelLib::getRoot().'/'.$sheet)), $sheet.' : chaque règle de la carte du téléphone a son jumeau pour util-table-stack-md-down. La règle de la carte fait foi : reporter son changement dans le jumeau, retirer le jumeau d\'une règle retirée, et garder la liste par '.self::GUARD.' juste après sa classe');
		}

	}

	public function testDetector(): void {

		$card = "@media not all and (min-width: 768px) {\n\t.util-table-stack > .util-table-head { display: none; }\n}\n";
		$twin = "@media (min-width: 768px) {\n\t@media not all and (min-width: 992px) {\n\t\t.util-table-stack:where(.util-table-stack-md-down) > .util-table-head { display: none; }\n\t}\n}\n";

		$this->assertEquals([], self::getGaps($card.$twin), 'une règle et son jumeau');
		$this->assertEquals(1, count(self::getGaps($card)), 'une règle sans jumeau');
		$this->assertEquals(1, count(self::getGaps($twin)), 'un jumeau sans règle');
		$this->assertEquals(1, count(self::getGaps($card.str_replace('none', 'block', $twin))), 'un jumeau qui diverge de sa règle');
		$this->assertEquals(1, count(self::getGaps($card.str_replace(':where(.util-table-stack-md-down)', '', $twin))), 'un jumeau sans garde');

		$press = "@media not all and (min-width: 768px) {\n\t[data-list-press] > :has(input) { user-select: none; }\n\ttable.util-list-cards > tbody > :is(tr, .util-list-row) > td.util-list-swipe { display: flex; }\n\ttr.util-list-swiped > td { color: red; }\n}\n";
		$pressTwin = "@media (min-width: 768px) {\n\t@media not all and (min-width: 992px) {\n\t\t[data-list-press]:where(.util-table-stack-md-down) > :has(input),\n\t\t:where(.util-table-stack-md-down) [data-list-press] > :has(input) { user-select: none; }\n\t\ttable.util-list-cards:where(.util-table-stack-md-down) > tbody > :is(tr, .util-list-row) > td.util-list-swipe { display: flex; }\n\t\t:where(.util-table-stack-md-down) tr.util-list-swiped > td { color: red; }\n\t}\n}\n";
		$this->assertEquals([], self::getGaps($press.$pressTwin), 'l\'appui tenu et le plateau, la garde sur data-list-press, sur la liste ou en ancêtre');
		$this->assertEquals(3, count(self::getGaps($press)), 'l\'appui tenu et le plateau sans jumeau');

		$this->assertEquals([], self::getGaps("@media not all and (min-width: 768px) {\n\t@media not all and (min-width: 576px) {\n\t\t.util-table-stack { color: red; }\n\t}\n\t.util-list-row { color: red; }\n\ttable.util-list-cards > tbody > .util-list-row { color: red; }\n}\n"), 'une règle sous 576 px et une règle de util-list-row n\'ont pas de jumeau');
		$this->assertEquals([], self::getGaps("@media not all and (min-width: 768px) {\n\ttable.util-list-cards.util-list-cards-rows > thead { display: none; }\n}\n"), 'une règle de la table de rangs util-list-row n\'a pas de jumeau');

		$state = "@media not all and (min-width: 768px) {\n\ttable.util-list-cards > tbody > tr:not(.util-list-row, :has(> .util-table-stack-lead-cell)) { display: grid; }\n}\n";
		$stateTwin = "@media (min-width: 768px) {\n\t@media not all and (min-width: 992px) {\n\t\ttable.util-list-cards:where(.util-table-stack-md-down) > tbody > tr:not(.util-list-row, :has(> .util-table-stack-lead-cell)) { display: grid; }\n\t}\n}\n";
		$this->assertEquals([], self::getGaps($state.$stateTwin), 'une règle qui écarte util-list-row par :not() et son jumeau');
		$this->assertEquals(1, count(self::getGaps($state)), 'une règle qui écarte util-list-row par :not(), sans jumeau');

		$this->assertEquals(1, count(self::getGaps($card.str_replace('.util-table-stack:where(.util-table-stack-md-down) > .util-table-head', '.util-table-stack:where(.util-table-stack-md-down) > .util-table-head, .foo > .util-table-head', $twin))), 'un jumeau qui joint un sélecteur sans garde');
		$this->assertEquals(1, count(self::getGaps($card.str_replace('.util-table-stack:where(.util-table-stack-md-down) > .util-table-head', '.util-table-stack > .util-table-head:where(.util-table-stack-md-down)', $twin))), 'une garde sur la tête et non sur la liste');
		$this->assertEquals(1, count(self::getGaps($card.str_replace('.util-table-stack:where(.util-table-stack-md-down) > .util-table-head', ':where(.util-table-stack-md-down) .util-table-stack > .util-table-head', $twin))), 'une garde en ancêtre d\'un sélecteur qui nomme sa liste');
		$cover = "@media (min-width: 768px) {\n\t@media not all and (min-width: 992px) {\n\t\t:where(.util-table-stack-md-down) a.util-link-cover { color: inherit; }\n\t}\n}\n";
		$this->assertEquals([], self::getGaps("@media not all and (min-width: 768px) {\n\ta.util-link-cover { color: inherit; }\n}\n".$cover), 'une garde en ancêtre d\'un sélecteur qui ne nomme pas de liste');

		$palier = "@media not all and (min-width: 768px) {\n\t@media (min-width: 576px) {\n\t\t:is(.stick-sm, .stick-md) > .util-table-stack:has(> .hide-sm-down) { color: red; }\n\t}\n}\n";
		$palierTwin = "@media (min-width: 768px) {\n\t@media not all and (min-width: 992px) {\n\t\t:is(.stick-md) > .util-table-stack:where(.util-table-stack-md-down):has(> .hide-md-up) { color: red; }\n\t}\n}\n";
		$this->assertEquals([], self::getGaps($palier.$palierTwin), 'au-dessus de 576 px, la condition tombe et les classes du palier changent');

	}

	/**
	 * Les écarts entre les règles de la carte et leurs jumeaux, une phrase par écart.
	 *
	 * @return string[]
	 */
	public static function getGaps(string $css): array {

		$cards = [];
		$twins = [];
		$gaps = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			$declarations = implode('; ', array_map(fn(array $declaration) => $declaration[0].': '.$declaration[1], $rule['declarations']));

			if(str_starts_with($rule['media'], self::TWIN)) {

				$selectors = array_filter($rule['selectors'], fn(string $selector) => str_contains($selector, 'util-table-stack-md-down'));

				if($selectors === []) {
					continue;
				}

				if(count($selectors) < count($rule['selectors'])) {
					$gaps[] = 'jumeau qui joint des sélecteurs sans garde : '.implode(', ', array_diff($rule['selectors'], $selectors));
				}

				foreach($selectors as $selector) {

					$gap = self::getGuardGap($selector);

					if($gap !== NULL) {
						$gaps[] = $gap.' : '.$selector;
					}

				}

				$media = trim(substr($rule['media'], strlen(self::TWIN)));
				// La garde suit la classe de la liste, ou la précède en ancêtre quand le sélecteur n'en nomme pas ;
				// `[data-list-press]` prend les deux, la variante étant sur la liste ou sur la table de son tbody
				$selectors = array_unique(array_map(fn(string $selector) => str_replace(self::GUARD, '', preg_replace('/(?<![\w)\]-])'.preg_quote(self::GUARD, '/').'\s+/', '', $selector)), $selectors));

				$twins[self::getKey($media, $selectors)] = $declarations;

				continue;

			}

			if(str_starts_with($rule['media'], self::CARD) === FALSE) {
				continue;
			}

			$media = trim(substr($rule['media'], strlen(self::CARD)));

			if(preg_match('/not all and \(min-width: (450|576)px\)/', $media) === 1) {
				continue;
			}

			$selectors = array_filter($rule['selectors'], self::inScope(...));

			if($selectors === []) {
				continue;
			}

			$media = trim(preg_replace('/@media \(min-width: (450|576)px\)/', '', $media));
			$selectors = array_map(fn(string $selector) => strtr($selector, self::PALIER), $selectors);

			$cards[self::getKey($media, $selectors)] = $declarations;

		}

		foreach($cards as $key => $declarations) {

			if(array_key_exists($key, $twins) === FALSE) {
				$gaps[] = 'règle sans jumeau : '.$key;
			} else if($twins[$key] !== $declarations) {
				$gaps[] = 'jumeau qui diverge : '.$key.' ('.$declarations.' / '.$twins[$key].')';
			}

		}

		foreach(array_diff_key($twins, $cards) as $key => $declarations) {
			$gaps[] = 'jumeau sans règle : '.$key;
		}

		return $gaps;

	}

	/**
	 * Ce qui ne va pas dans la garde d'un sélecteur de jumeau, ou NULL. La garde suit la classe de la liste (ou la
	 * parenthèse qui la ferme), ou commence le sélecteur en ancêtre quand il ne nomme pas de liste.
	 */
	private static function getGuardGap(string $selector): ?string {

		if(str_contains($selector, self::GUARD) === FALSE) {
			return 'jumeau sans garde '.self::GUARD;
		}

		$guard = preg_quote(self::GUARD, '/');

		if(preg_match('/^'.$guard.'\s/', $selector) === 1) {
			return (preg_match('/\.('.self::LIST.')(?![\w-])/', substr($selector, strlen(self::GUARD))) === 1) ? 'garde en ancêtre d\'un sélecteur qui nomme sa liste' : NULL;
		}

		$offset = 0;

		while(($position = strpos($selector, self::GUARD, $offset)) !== FALSE) {

			if(preg_match('/(\.('.self::LIST.')\)?|\[data-list-press\])$/', substr($selector, 0, $position)) !== 1) {
				return 'garde qui ne suit pas la classe de la liste';
			}

			$offset = $position + strlen(self::GUARD);

		}

		return NULL;

	}

	private static function namesList(string $selector): bool {
		return (preg_match('/(?<![\w-])util-table-stack/', $selector) === 1 or str_contains($selector, 'util-list-cards'));
	}

	/**
	 * Le sélecteur sans ses `:not(…)`, parenthèses imbriquées comprises.
	 */
	private static function withoutNegations(string $selector): string {

		do {
			$selector = preg_replace('/:not(\((?:[^()]++|(?1))*\))/', '', $selector, -1, $count);
		} while($count > 0);

		return $selector;

	}

	private static function inScope(string $selector): bool {

		// `:is(tr, .util-list-row)` vaut tout rang, celui du plateau de util-list-swipe compris, et un rang que
		// `:not(.util-list-row)` écarte est un rang de la carte
		if(preg_match('/(?<!:is\(tr, )\.util-list-row|util-table-cross/', self::withoutNegations($selector)) === 1) {
			return FALSE;
		}

		// La table de rangs util-list-row est hors du relevé comme eux
		if(str_contains(self::withoutNegations($selector), '.util-list-cards-rows')) {
			return FALSE;
		}

		return (self::namesList($selector) or preg_match('/util-link-cover|util-list-(swipe|dragging)|\[data-list-press\]/', $selector) === 1);

	}

	private static function getKey(string $media, array $selectors): string {
		sort($selectors);
		return trim($media.' '.implode(', ', $selectors));
	}

}
