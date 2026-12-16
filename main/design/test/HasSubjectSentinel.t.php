<?php
namespace design;

/**
 * Test-sentinelle : un `:has()` porté par un autre composé que le sujet d'un sélecteur ne laisse pas le sujet sans
 * filtre, et aucun `:has()` ne descend dans le contenu depuis un ancêtre de la page.
 *
 * Un `:has()` ne coûte rien sur le sujet de sa règle (`.btn:has(.badge)`, 0,3 ms mesurées). Porté par un ancêtre,
 * il oblige Chrome, à chaque nœud ajouté sous cet ancêtre, à revoir tout ce que la règle peut viser : si le sujet
 * n'a ni classe ni id, hors de `:is()`, `:where()` et `:not()`, rien n'en est écarté. Mesuré à frais, sous un compte
 * fictif sur une structure du décor, mutation du h1 de Temps de travail à 358 px : 43 à 46 ms pour un sujet `> *`,
 * `> :not(…)` ou `:last-child:not(…)`, 16 à 18 ms pour une balise nue (`> div`, `> span`), sous 4 ms pour une
 * classe. Une balise de tableau ne vaut pas filtre non plus : un rang inséré dans un tableau de 337 rangs coûte
 * 15 à 22 ms avec `:where(td, th)`, contre 9 à 10 sans `:has()`.
 *
 * Ces coûts n'apparaissent qu'à côté d'un catalyseur : un `:has()` posé sur un ancêtre de la page, `html`,
 * `:root`, `body`, `main`, `#main`, `.container`, `[data-template]` ou un conteneur de gabarit, dont l'argument
 * descend dans le contenu, ou posé sur la tête d'un gabarit (classe `*template*-title`, `*masthead`) dont
 * l'argument passe à son frère, le contenu, puis y descend. L'étalon est la règle des onglets de `component.css`
 * avant le 2026-12-06, `main:has(.structure-template-main-title .util-omnibox-list.is-open) .tabs-page > …` :
 * présente, elle rendait chaque sujet sans filtre de la feuille à son coût de 43 à 46 ms sur Temps de travail ;
 * retirée, chacun retombait à 0,1 ms au plus. Un catalyseur ne s'admet donc que nommé, avec sa mesure.
 *
 * Les formes qui tiennent sans `:has()` d'ancêtre, dans l'ordre de préférence : une classe posée au rendu par le
 * helper (`tbody-group-head`) ; un jeton posé par le composé qui porte le `:has()`, devenu
 * sujet, et lu par ses descendants (`--link-cover-select`) ; un sujet filtré par une classe ; la condition posée
 * sur le sujet lui-même, `:has(~ …)` ou `.x ~ …` (`.util-card-title > a:has(~ .util-card-info)`).
 *
 * Le sélecteur se lit composé par composé, et chaque argument de `:is()`, `:where()` et `:not()` se juge comme un
 * sélecteur : `.x:has(.y) > :is(.a, .b)` est refusé, la classe d'un `:is()` ne filtrant pas le sujet.
 * `main/main/static/css/customize.css`, sous `main/main` mais chargée par le seul écran de personnalisation, compte
 * parmi les feuilles de package.
 *
 * La troisième méthode lit le PHP : la tête de groupe d'une liste en cartes, un tbody qui ne porte qu'un rang
 * `tr-title`, porte `tbody-group-head`, que lit le séparateur des cartes (`component.css`) à la place d'un
 * `:has()` du tbody voisin. Elle ne voit pas un tbody dont la tête vient d'un appel de méthode, ni un tbody écrit
 * en morceaux par une boucle (`ProductUi`, `OfferUi`, `SaleUi`, `StockUi`, `EntryBalanceUi`) : ceux-là restent à
 * la relecture.
 *
 * Lancement : dev/test package=design file=HasSubjectSentinel
 */
class HasSubjectSentinelTest extends \dev\SentinelTest {

	const RULE_SUBJECT = 'hasUnfilteredSubject';

	const RULE_CATALYST = 'hasCatalyst';

	const RULE_GROUP_HEAD = 'groupHeadWithoutClass';

	/**
	 * Les règles d'un `:has()` d'ancêtre sur un sujet sans filtre qui restent, par fichier, le 2026-12-06 : celles
	 * qu'aucun lot de has-performance n'a reprises. Hors de tout catalyseur, chacune coûte 0,1 ms au plus. Le compte
	 * ne fait que baisser.
	 */
	const SUBJECT_DEBT = [
		'accounting/account/static/css/account.css' => 1,
		'accounting/asset/static/css/asset.css' => 1,
		'accounting/cash/static/css/cash.css' => 1,
		'accounting/cash/static/css/transaction.css' => 1,
		'accounting/company/static/css/company.css' => 1,
		'accounting/journal/static/css/operation.css' => 3,
		'accounting/preaccounting/static/css/preaccounting.css' => 1,
		'accounting/projection/static/css/projection.css' => 2,
		'accounting/proof/static/css/proof.css' => 1,
		'accounting/taxReturn/static/css/taxReturn.css' => 2,
		'base/dashboard/static/css/dashboard.css' => 1,
		'base/hr/static/css/teammate.css' => 1,
		'base/product/static/css/product.css' => 8,
		'base/structure/static/css/configuration.css' => 2,
		'base/structure/static/css/invite.css' => 2,
		'base/structure/static/css/structure.css' => 1,
		'base/user/static/css/user.css' => 1,
		'commercialisation/catalog/static/css/offer.css' => 1,
		'commercialisation/local/static/css/local.css' => 1,
		'commercialisation/payment/static/css/payment.css' => 2,
		'commercialisation/selling/static/css/configuration.css' => 2,
		'commercialisation/selling/static/css/customer.css' => 2,
		'commercialisation/selling/static/css/market.css' => 1,
		'commercialisation/selling/static/css/sale.css' => 3,
		'commercialisation/shop/static/css/manage.css' => 2,
		'framework/util/static/css/form.css' => 5,
		'main/learning/static/css/learning.css' => 2,
		'main/main/static/css/component.css' => 48,
		'main/main/static/css/public.css' => 1,
		'main/main/static/css/template-community.css' => 1,
		'main/main/static/css/template-doc.css' => 2,
		'main/main/static/css/template-structure.css' => 2,
		'main/website/static/css/customize.css' => 1,
		'main/website/static/css/design-arche.css' => 1,
		'main/website/static/css/design-atelier.css' => 1,
		'main/website/static/css/design-etal.css' => 1,
		'production/map/static/css/plan.css' => 2,
		'production/map/static/css/scene.css' => 1,
		// 6 à 5 le 2026-12-08 : le tiroir et la feuille des Récoltes partent, le pavé les remplace
		'production/planning/static/css/planning.css' => 5,
		'production/plant/static/css/community.css' => 2,
		'production/plant/static/css/varietyRating.css' => 1,
	];

	/**
	 * Les catalyseurs admis, un par sélecteur, avec leur mesure.
	 */
	const CATALYSTS = [
		'commercialisation/shop/static/css/customize.css:body:has(#shop-customize-bar)' => 'barre de personnalisation, posée par le seul écran de personnalisation (Customize.u.php), où la page reste courte : 0,4 ms par mutation à 1920 px et 0,6 ms à 358 px sur une boutique personnalisée, contre 0,1 ms sans aucun :has() (has-performance H4, mesuré le 2026-12-05)',
		'commercialisation/shop/static/css/design-bucolique.css:body[data-template~="shop-bucolique"]:has(#shop-basket-summary)' => 'tunnel de commande d\'une boutique au gabarit bucolique, existant admis au cliquet le 2026-12-06, non mesuré ; la personnalisation, mesurée à 0,4 et 0,6 ms, ne justifiait pas 40 minutes de mesure par page',
		'commercialisation/shop/static/css/design-bucolique.css:body[data-template~="shop-bucolique"]:has(.sale-confirmation-container)' => 'tunnel de commande d\'une boutique au gabarit bucolique, existant admis au cliquet le 2026-12-06, non mesuré ; la personnalisation, mesurée à 0,4 et 0,6 ms, ne justifiait pas 40 minutes de mesure par page',
		'commercialisation/shop/static/css/design-bucolique.css:body[data-template~="shop-bucolique"]:has(.shop-payment)' => 'tunnel de commande d\'une boutique au gabarit bucolique, existant admis au cliquet le 2026-12-06, non mesuré ; la personnalisation, mesurée à 0,4 et 0,6 ms, ne justifiait pas 40 minutes de mesure par page',
		'commercialisation/shop/static/css/design-bucolique.css:body[data-template~="shop-bucolique"]:has(.shop-payments)' => 'tunnel de commande d\'une boutique au gabarit bucolique, existant admis au cliquet le 2026-12-06, non mesuré ; la personnalisation, mesurée à 0,4 et 0,6 ms, ne justifiait pas 40 minutes de mesure par page',
		'main/main/static/css/component.css:.structure-template-main-title:has(+ .structure-template-main-container > .tabs-page:nth-child(1 of :not(script)) > .tabs-page-head:not(.tabs-h-folded) > .tabs-item > .tab-item .tab-item-detail, + .structure-template-main-container > [id]:not(.util-block):not(.util-card):not(.tab-panel):nth-child(1 of :not(script)) > .tabs-page:nth-child(1 of :not(script)) > .tabs-page-head:not(.tabs-h-folded) > .tabs-item > .tab-item .tab-item-detail, + .structure-template-main-container > [id]:not(.util-block):not(.util-card):not(.tab-panel):nth-child(1 of :not(script)) > [id]:not(.util-block):not(.util-card):not(.tab-panel):nth-child(1 of :not(script)) > .tabs-page:nth-child(1 of :not(script)) > .tabs-page-head:not(.tabs-h-folded) > .tabs-item > .tab-item .tab-item-detail)' => 'le libellé des onglets de tête, qui ne s\'écrit que sous une tête qui précède ses onglets, cherché en trois branches depuis le contenu qui la suit : comparée à la même page sans elle, de -0,1 à 0,2 ms à la mutation du h1 ou d\'un rang, sur Produits et Ventes d\'une structure de recette (1 et 5 rangs), à 1920 et 358 px, médianes de 31 tours alternés (construire-demos, 2026-12-13)',
		'main/main/static/css/component.css::is(.structure-template-main-title, .community-masthead):has(~ .container .util-block-search:not(.hide))' => 'la loupe de tête qui s\'allume quand la recherche de l\'écran est ouverte, reprise de main:has() par H4 (2026-12-05) ; retirée sur Produits à 358 px, à frais, médiane de 3 tours appariés de 7 mesures, elle coûte -1,0 ms à la mutation du h1, -0,1 ms à celle d\'un rang et 1,4 ms à celle d\'un rang de liste, dans le bruit du poste (2026-12-06)',
		'main/main/static/css/customize.css:body:has(.customize-bar)' => 'barre de personnalisation, posée par le seul écran de personnalisation (Customize.u.php), où la page reste courte ; la boutique personnalisée, sœur de cet écran, mesure 0,4 ms par mutation à 1920 px et 0,6 ms à 358 px (has-performance H4, 2026-12-05), celui-ci n\'est pas mesuré',
		'main/main/static/css/customize.css:body:has(.customize-bar-bottom)' => 'barre de personnalisation, posée par le seul écran de personnalisation (Customize.u.php), où la page reste courte ; la boutique personnalisée, sœur de cet écran, mesure 0,4 ms par mutation à 1920 px et 0,6 ms à 358 px (has-performance H4, 2026-12-05), celui-ci n\'est pas mesuré',
		'main/main/static/css/customize.css:body:has(.customize-bar-top)' => 'barre de personnalisation, posée par le seul écran de personnalisation (Customize.u.php), où la page reste courte ; la boutique personnalisée, sœur de cet écran, mesure 0,4 ms par mutation à 1920 px et 0,6 ms à 358 px (has-performance H4, 2026-12-05), celui-ci n\'est pas mesuré',
		'main/main/static/css/template-doc.css:body[data-template~="doc"]:has(#doc-menu-list.selected)' => 'le menu de la documentation ouvert au téléphone, qui fige le défilement de la page, existant admis au cliquet le 2026-12-06, non mesuré ; la personnalisation, mesurée à 0,4 et 0,6 ms, ne justifiait pas 40 minutes de mesure par page',
		'main/website/static/css/customize.css:body[data-position="left"]:has(.customize-bar)' => 'barre de personnalisation, posée par le seul écran de personnalisation (Customize.u.php), où la page reste courte ; la boutique personnalisée, sœur de cet écran, mesure 0,4 ms par mutation à 1920 px et 0,6 ms à 358 px (has-performance H4, 2026-12-05), celui-ci n\'est pas mesuré',
	];

	const PSEUDO_UNFOLDED = ['is', 'where', 'not', 'matches', '-webkit-any'];

	const PAGE_HEAD = '/\.[\w-]*(?:template[\w-]*-title|masthead)(?![\w-])/';

	const PAGE_ANCESTOR = '/(?<![\w.#-])(?:html|body|main)(?![\w-])|:root(?![\w-])|#main(?![\w-])|\.container(?![\w-])|\[data-template|\.[\w-]*template[\w-]*/';

	private int $sheets = 0;

	private int $groupHeads = 0;

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			$this->sheets++;

			foreach(self::read(file_get_contents($path)) as [$line, $subject, $catalysts]) {

				if($subject) {
					$this->addFound(self::RULE_SUBJECT, $file, [$line]);
				}

				foreach($catalysts as $selector) {
					$this->addFoundKey(self::RULE_CATALYST, $file, $selector, $line);
				}

			}

		}

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_contains($file, '/test/')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'tr-title') === FALSE) {
				continue;
			}

			[$heads, $missing] = self::findGroupHeads($code);

			$this->groupHeads += $heads;
			$this->addFound(self::RULE_GROUP_HEAD, $file, $missing);

		}

	}

	/**
	 * Chaque règle d'une feuille qui porte un `:has()` : la ligne de sa première déclaration, si l'un de ses
	 * sélecteurs laisse son sujet sans filtre, et ceux de ses sélecteurs qui sont des catalyseurs.
	 *
	 * @return array<int, array{int, bool, string[]}>
	 */
	public static function read(string $css): array {

		$rules = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			if($rule['declarations'] === []) {
				continue;
			}

			$subject = FALSE;
			$catalysts = [];

			foreach($rule['selectors'] as $selector) {

				if(str_contains($selector, ':has(') === FALSE) {
					continue;
				}

				$selector = self::normalize($selector);

				if(self::isRefused($selector)) {
					$subject = TRUE;
				}

				$catalyst = self::getCatalyst($selector);

				if($catalyst !== NULL) {
					$catalysts[] = $catalyst;
				}

			}

			if($subject or $catalysts !== []) {
				$rules[] = [$rule['declarations'][0][2], $subject, $catalysts];
			}

		}

		return $rules;

	}

	private static function normalize(string $selector): string {
		return trim(preg_replace(['/\s+/', '/\(\s+/', '/\s+\)/'], [' ', '(', ')'], $selector));
	}

	/**
	 * Vrai quand un composé autre que le dernier porte un `:has()` et que le dernier n'a ni classe ni id hors des
	 * pseudo-classes fonctionnelles, quand le dernier, sans balise, sans classe ni id, porte un `:has()` qui regarde
	 * dans son contenu, ou quand l'un des sélecteurs d'un `:is()`, d'un `:where()` ou d'un `:not()` est
	 * dans ce cas.
	 */
	public static function isRefused(string $selector, bool $top = TRUE): bool {

		$compounds = array_column(self::getCompounds($selector), 1);

		if($compounds === []) {
			return FALSE;
		}

		$last = array_pop($compounds);

		// Un :has() qui regarde dans le contenu d'un sujet sans balise, sans classe ni id, descendant de son ancêtre,
		// rend candidat chaque élément sous cet ancêtre : `main :has(.x)` vise tout ce que main contient. Un :has()
		// de frère, :has(~ x), garde la condition sur le sujet et reste admis, comme un enfant direct, `.x > :has(…)`,
		// et une branche d'un :is() posé sur un sujet qui le filtre déjà, `tr:is(.x *:has(…))`.
		$parts = self::getCompounds($selector);

		if($top and $compounds !== [] and end($parts)[0] === ' ' and self::isUniversal($last)) {

			foreach(self::getArguments($last, ['has']) as [, $argument]) {

				foreach(\dev\CssLib::split($argument) as $relative) {

					$combinator = self::getCompounds($relative)[0][0] ?? ' ';

					if($combinator !== '+' and $combinator !== '~') {
						return TRUE;
					}

				}

			}

		}

		foreach($compounds as $compound) {

			if(str_contains($compound, ':has(') and self::isFiltered($last) === FALSE) {
				return TRUE;
			}

		}

		foreach([...$compounds, $last] as $compound) {

			foreach(self::getArguments($compound, self::PSEUDO_UNFOLDED) as [, $argument]) {

				foreach(\dev\CssLib::split($argument) as $branch) {

					if(self::isRefused($branch, FALSE)) {
						return TRUE;
					}

				}

			}

		}

		return FALSE;

	}

	public static function isCatalyst(string $selector): bool {
		return self::getCatalyst($selector) !== NULL;
	}

	/**
	 * Le premier composé qui porte, à son premier niveau, un `:has()` dont l'argument descend dans le contenu : depuis
	 * un ancêtre de la page, par un combinateur descendant ; depuis la tête d'un gabarit, par un frère puis un
	 * combinateur descendant. Les sélecteurs d'un `:is()`, d'un `:where()` et d'un `:not()` se jugent de même. Le
	 * composé nomme le catalyseur dans la déclaration : deux règles qui le partagent n'en font qu'un.
	 */
	public static function getCatalyst(string $selector): ?string {

		foreach(self::getCompounds($selector) as [, $compound]) {

			$arguments = self::getArguments($compound, ['has']);

			if($arguments !== []) {

				$anchor = self::withoutArguments($compound, ['has', 'not']);

				$head = (preg_match(self::PAGE_HEAD, $anchor) === 1);

				if($head or preg_match(self::PAGE_ANCESTOR, $anchor) === 1) {

					foreach($arguments as [, $argument]) {

						if(self::descends($argument, $head)) {
							return $compound;
						}

					}

				}

			}

			foreach(self::getArguments($compound, self::PSEUDO_UNFOLDED) as [, $argument]) {

				foreach(\dev\CssLib::split($argument) as $branch) {

					$catalyst = self::getCatalyst($branch);

					if($catalyst !== NULL) {
						return $catalyst;
					}

				}

			}

		}

		return NULL;

	}

	private static function descends(string $argument, bool $head): bool {

		foreach(\dev\CssLib::split($argument) as $relative) {

			$sibling = FALSE;

			foreach(self::getCompounds($relative) as [$combinator]) {

				if($combinator === '+' or $combinator === '~') {
					$sibling = TRUE;
				} else if($combinator === ' ' and ($sibling or $head === FALSE)) {
					return TRUE;
				}

			}

		}

		return FALSE;

	}

	/**
	 * Les composés d'un sélecteur, chacun précédé du combinateur qui le relie au précédent : une espace pour le
	 * premier d'un sélecteur, comme d'un argument relatif de `:has()` qui n'en écrit pas.
	 *
	 * @return array<int, array{string, string}>
	 */
	public static function getCompounds(string $selector): array {

		$compounds = [];
		$current = '';
		$combinator = ' ';
		$pending = ' ';
		$depth = 0;
		$quote = NULL;

		foreach(str_split(trim($selector).' ') as $character) {

			if($quote !== NULL) {
				$current .= $character;
				$quote = ($character === $quote) ? NULL : $quote;
				continue;
			}

			if($character === '"' or $character === "'") {
				$quote = $character;
			} else if($character === '(' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === ']') {
				$depth--;
			}

			if($depth === 0 and in_array($character, [' ', "\t", "\n", '>', '+', '~'], TRUE)) {

				if($current !== '') {
					$compounds[] = [$combinator, $current];
					$current = '';
					$pending = ' ';
				}

				if($character !== ' ' and $character !== "\t" and $character !== "\n") {
					$pending = $character;
				}

				$combinator = $pending;
				continue;

			}

			$current .= $character;

		}

		return $compounds;

	}

	/**
	 * Les arguments des pseudo-classes nommées, au premier niveau d'un composé.
	 *
	 * @return array<int, array{string, string}>
	 */
	public static function getArguments(string $compound, array $names): array {

		$arguments = [];
		$length = strlen($compound);
		$depth = 0;

		for($i = 0; $i < $length; $i++) {

			if($depth === 0 and preg_match('/\G:('.implode('|', array_map(fn(string $name) => preg_quote($name, '/'), $names)).')\(/', $compound, $match, 0, $i) === 1) {

				$start = $i + strlen($match[0]);
				$end = self::getParenthesisEnd($compound, $start - 1);
				$arguments[] = [$match[1], substr($compound, $start, $end - $start)];
				$i = $end;
				continue;

			}

			if($compound[$i] === '(' or $compound[$i] === '[') {
				$depth++;
			} else if($compound[$i] === ')' or $compound[$i] === ']') {
				$depth--;
			}

		}

		return $arguments;

	}

	private static function withoutArguments(string $compound, array $names): string {

		foreach(self::getArguments($compound, $names) as [$name, $argument]) {
			$compound = str_replace(':'.$name.'('.$argument.')', '', $compound);
		}

		return $compound;

	}

	private static function getParenthesisEnd(string $text, int $opening): int {

		$depth = 0;
		$length = strlen($text);

		for($i = $opening; $i < $length; $i++) {

			if($text[$i] === '(') {
				$depth++;
			} else if($text[$i] === ')') {

				$depth--;

				if($depth === 0) {
					return $i;
				}

			}

		}

		return $length;

	}

	/**
	 * Vrai quand le composé porte une classe ou un id hors de ses pseudo-classes fonctionnelles, de ses pseudo-éléments
	 * et de ses attributs.
	 */
	/**
	 * Vrai quand le composé, une fois ôtés ses `:has()`, ses `:not()` et ses autres pseudo-classes, ne garde rien ou
	 * `*` : un `:is()` ou un `:where()` restent, puisqu'ils peuvent porter un filtre.
	 */
	private static function isUniversal(string $compound): bool {

		$bare = self::withoutArguments($compound, ['has', 'not']);
		if(preg_match('/:(?:is|where|matches|-webkit-any)\(/', $bare) === 1) {
			return FALSE;
		}

		$bare = preg_replace('/::?[\w-]+(?:\([^)]*\))?/', '', $bare);

		return in_array(trim($bare), ['', '*'], TRUE);

	}

	public static function isFiltered(string $compound): bool {

		$bare = '';
		$length = strlen($compound);

		for($i = 0; $i < $length; $i++) {

			if(preg_match('/\G::?[a-zA-Z-]+\(/', $compound, $match, 0, $i) === 1) {
				$i = self::getParenthesisEnd($compound, $i + strlen($match[0]) - 1);
				continue;
			}

			if($compound[$i] === '[') {
				$i = strpos($compound, ']', $i) ?: $length;
				continue;
			}

			$bare .= $compound[$i];

		}

		return (preg_match('/(?:^|[^\\\\])[.#][A-Za-z_\\\\-]/', $bare) === 1);

	}

	/**
	 * Le nombre de tbody écrits en une seule tête `tr-title`, et les lignes de ceux qui ne portent pas
	 * `tbody-group-head`. Un tbody se lit de `<tbody` à son `</tbody>` dans le source : celui qui écrit un rang par
	 * une boucle ou un appel, avant ou après sa tête, n'est pas une tête seule.
	 *
	 * @return array{int, int[]}
	 */
	public static function findGroupHeads(string $code): array {

		$heads = 0;
		$missing = [];
		$call = '/foreach|for\(|while|implode|array_map|\$this->|self::|static::|Ui\(\)|new \\\\/';

		preg_match_all('/<tbody\b/', $code, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [, $offset]) {

			$end = strpos($code, '</tbody>', $offset);

			if($end === FALSE) {
				continue;
			}

			$opening = substr($code, $offset, strpos($code, '>', $offset) - $offset + 1);
			$chunk = substr($code, $offset + strlen('<tbody'), $end - $offset - strlen('<tbody'));

			if(str_contains($chunk, '<tbody') or preg_match_all('/<tr\b/', $chunk, $rows, PREG_OFFSET_CAPTURE) !== 1) {
				continue;
			}

			$row = $rows[0][0][1];
			$tag = substr($chunk, $row, strpos($chunk, '>', $row) - $row);
			$after = substr($chunk, (strpos($chunk, '</tr>', $row) ?: $row) + 5);

			if(preg_match('/(?<![\w-])tr-title(?![\w-])/', $tag) !== 1 or preg_match($call, substr($chunk, 0, $row)) === 1 or preg_match($call, $after) === 1) {
				continue;
			}

			$heads++;

			if(str_contains($opening, 'tbody-group-head') === FALSE) {
				$missing[] = substr_count($code, "\n", 0, $offset) + 1;
			}

		}

		return [$heads, $missing];

	}

	public function testDetector(): void {

		$refused = [
			'.x:has(> .y) > *',
			'.x:has(> .y) > div',
			'.x:has(.y) > :is(.a, .b)',
			'.a > :not(.b, :where(.c:not(:has(.d))) > :first-child)',
			'table.util-list-cards > tbody:has(> tr:not(.tr-title)) + tbody > :where(tr):not(.tr-title)',
			'main :has(.x)',
			'.x :not(.y):has(> .z)',
		];

		foreach($refused as $selector) {
			$this->assertTrue(self::isRefused($selector), 'sujet sans filtre refusé : '.$selector);
		}

		$admitted = [
			'.x:has(> .y) > .z',
			'.btn:has(.badge)',
			'.util-card-title > a:has(~ .util-card-info)',
			'.util-seed-head > :not(.util-celebrate-bit):is(.util-celebrate-bit ~ *, :has(~ .util-celebrate-bit))',
			'.x:has([data-a="b c"]) > .z',
		];

		foreach($admitted as $selector) {
			$this->assertFalse(self::isRefused($selector), 'sujet filtré ou :has() sur le sujet, admis : '.$selector);
		}

		$catalysts = [
			'main:has(.structure-template-main-title .util-omnibox-list.is-open) .tabs-page > .tabs-page-head > .tabs-item',
			'main:has(.util-block-search:not(.hide)) .util-page-header-aside .btn:has(> .asset-icon-search)',
			'body:has(.customize-bar)',
			'html:has(dialog[open])',
			'.structure-template-main-title:has(+ .structure-template-main-container .tabs-page) > .x',
			':is(.structure-template-main-title, .community-masthead):has(~ .container .util-block-search:not(.hide)) .btn',
			':where(body[data-template~="shop"]:has(.shop-payments) .shop-block)',
		];

		foreach($catalysts as $selector) {
			$this->assertTrue(self::isCatalyst($selector), 'catalyseur relevé : '.$selector);
		}

		$anchors = [
			'main:has(> .x) .y',
			'.structure-template-main-title:has(.util-omnibox-list.is-open)',
			'.structure-template-main-title:has(+ .structure-template-main-container > .tabs-page:nth-child(1 of :not(script)))',
			'tbody:has(.x) .y',
			'.util-record-main:has(.x) .y',
			':where(body[data-template~="learning-lesson"] .learning-public:has(.learning-summary))',
			'.util-seeds:has(.util-seed-logo) > .util-seed',
		];

		foreach($anchors as $selector) {
			$this->assertFalse(self::isCatalyst($selector), 'pas un catalyseur : '.$selector);
		}

		$this->assertEquals([[4, TRUE, []], [7, FALSE, ['body:has(.a)']]], self::read(".x:has(.a) > * {}\n.x:has(.a) > *\n{\n\tcolor: red;\n}\n.x:has(> .y) > .z { color: red; }\nbody:has(.a) .b { color: red; }\n"));

		$this->assertEquals([2, [3]], self::findGroupHeads(<<<'PHP'
			<?php
			$h .= '<tbody class="tbody-group-head"><tr class="tr-title"><td>'.$title.'</td></tr></tbody>';
			$h .= '<tbody>';
				$h .= '<tr class="tr-title"><td>'.$title.'</td></tr>';
			$h .= '</tbody>';
			$h .= '<tbody>';
				$h .= '<tr class="tr-title"><td>'.$title.'</td></tr>';
				foreach($c as $e) { $h .= '<tr><td></td></tr>'; }
			$h .= '</tbody>';
			$h .= '<tbody><tr class="tr-title"><td></td></tr>'.$this->getRows($c).'</tbody>';
			PHP));

	}

	public function testSubject(): void {

		$this->assertTrue($this->sheets > 0, 'aucune feuille lue : le relevé n\'a rien regardé');
		$this->assertRatchet(self::RULE_SUBJECT, self::SUBJECT_DEBT, ':has() porté par un ancêtre sur un sujet sans classe ni id (le code fait foi : poser une classe au rendu, un jeton lu par les descendants, une classe sur le sujet, ou la condition sur le sujet lui-même, :has(~ …) ; une règle neuve ne se déclare pas)');

	}

	public function testCatalyst(): void {

		$this->assertDeclared(self::RULE_CATALYST, self::CATALYSTS, ':has() posé sur un ancêtre de la page ou sur la tête d\'un gabarit, qui descend dans le contenu : il fait revoir le style de la page entière à chaque nœud ajouté, et rend son coût à chaque :has() d\'ancêtre de la feuille (étalon, la règle des onglets main:has(.structure-template-main-title .util-omnibox-list.is-open), 43 à 46 ms par mutation sur Temps de travail à 358 px). Le code fait foi : porter le :has() par un parent plus proche, ou chercher par des enfants (>) ; un catalyseur ne s\'admet que nommé, avec sa mesure');

	}

	public function testGroupHead(): void {

		$this->assertTrue($this->groupHeads > 0, 'aucune tête de groupe lue : le relevé n\'a rien regardé');
		$this->assertRatchet(self::RULE_GROUP_HEAD, [], 'tbody qui ne porte qu\'un rang tr-title sans tbody-group-head : la tête de groupe porte tbody-group-head, que lit le séparateur des cartes au téléphone');

	}

}
?>
