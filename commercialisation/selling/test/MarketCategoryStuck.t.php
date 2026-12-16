<?php
namespace selling;

/**
 * La barre des catégories de l'appareil, au-delà de huit catégories (chantier caisse, lot G2g), jouée sous node depuis
 * `market.js` : `SellingMarketCategoryFold` la dit collée quand le témoin posé avant elle sort par le haut du cadre qui
 * défile, et seulement alors, et lui garde la place qu'elle prenait dépliée. La barre collée se replie sur son bouton
 * (market.css) ; ce que la feuille fait de l'état ne se voit que dans Chrome.
 *
 * Le navigateur est doublé : l'observateur d'intersection garde sa racine et ses témoins et compte ce qu'il suit, une
 * barre ne porte que ses classes, sa hauteur et ses propriétés de style, et la fermeture de la liste déroulante se
 * compte.
 *
 * Lancement : dev/test package=selling file=MarketCategoryStuck
 */
class MarketCategoryStuckTest extends \Test {

	const MODULE = LIME_DIRECTORY.'/commercialisation/selling/static/js/market.js';

	protected function evaluate(string $scenario): mixed {

		$setup = '
			const intersections = [];
			const observed = [];
			const closed = [];
			class Element {}

			Object.assign(context, {
				Element: Element,
				document: {delegateEventListener() {}},
				window: {
					addEventListener() {},
					getComputedStyle: () => ({marginBottom: "34px"})
				},
				ResizeObserver: class {
					observe() {}
					unobserve() {}
				},
				IntersectionObserver: class {
					constructor(callback, options) {
						this.callback = callback;
						this.root = options.root;
						this.targets = new Set();
						intersections.push(this);
					}
					observe(target) {
						this.targets.add(target);
						observed.push(target.parentElement.name);
					}
					unobserve(target) {
						this.targets.delete(target);
					}
				},
				Lime: {Dropdown: {close: burger => closed.push(burger.name)}}
			});
		';

		return MarketCalculationLib::evaluateByNode('
			// Une barre doublée : son enveloppe, le témoin qui la précède (ou aucun, jusqu\'à huit catégories), la barre
			// haute de 90 px dans ses rangs, son bouton et le cadre qui défile autour d\'elle, de 110 à 800 px à l\'écran
			const getRoot = () => ({getBoundingClientRect: () => ({top: 110})});

			const getWrapper = (name, root, withSentinel = true) => {
				const classes = new Set();
				const properties = {};
				const list = {getBoundingClientRect: () => ({height: classes.has("market-categories-stuck") ? 44 : 90})};
				const wrapper = {
					name: name,
					properties: properties,
					style: {setProperty: (property, value) => properties[property] = value},
					classList: {
						contains: value => classes.has(value),
						toggle: (value, force) => force ? classes.add(value) : classes.delete(value)
					},
					closest: selector => {
						if(selector === "#shop-menu-container") {
							return root;
						}
						if(selector === ".market-categories-wrap:not(.market-categories-stuck)") {
							return classes.has("market-categories-stuck") ? null : wrapper;
						}
						return null;
					},
					qs: selector => {
						if(selector === ":scope > .market-categories-sentinel") {
							return wrapper.sentinel;
						}
						if(selector === "#shop-menu-list") {
							return list;
						}
						if(selector === "#shop-menu-list .shop-menu-burger") {
							return {name: name};
						}
						return null;
					}
				};
				wrapper.sentinel = withSentinel ? {parentElement: wrapper, isConnected: true, top: 431, width: 1300} : null;
				if(withSentinel) {
					wrapper.sentinel.getBoundingClientRect = () => ({top: wrapper.sentinel.top, width: wrapper.sentinel.width});
				}
				return wrapper;
			};

			const rootBounds = {top: 110, bottom: 800};
			const entry = (wrapper, top, isIntersecting, width = 1300) => ({
				target: wrapper.sentinel,
				isIntersecting: isIntersecting,
				boundingClientRect: {top: top, width: width},
				rootBounds: rootBounds
			});

			// Un geste dans la barre : `inRows` dit s\'il touche une catégorie de ses rangs ou une autre partie d\'elle
			const touch = (wrapper, inRows) => {
				const target = new Element();
				target.closest = selector => selector === ".shop-menu-items .shop-menu-item" ?
					(inRows ? target : null) :
					wrapper.closest(selector);
				return {target: target};
			};

			const Fold = SellingMarketCategoryFold;
			const stuck = wrapper => wrapper.classList.contains("market-categories-stuck");

			'.$scenario.'
		', '{}', module: self::MODULE, class: 'SellingMarketCategoryFold', setup: $setup);

	}

	/**
	 * Un seul observateur par cadre qui défile, qui en fait sa racine : un témoin sorti par le haut se distingue ainsi
	 * d'un témoin encore sous le bas de l'écran. Une barre de huit catégories au plus n'a pas de témoin et n'est pas
	 * suivie.
	 */
	public function testOneObserverPerScrollingFrame(): void {

		$result = $this->evaluate('
			const root = getRoot();
			const first = getWrapper("first", root);
			const second = getWrapper("second", root);
			const short = getWrapper("short", root, false);

			Fold.watch(first);
			Fold.watch(second);
			Fold.watch(short);

			emit({
				observers: intersections.length,
				root: intersections[0].root === root,
				targets: intersections[0].targets.size,
				short: [...intersections[0].targets].includes(short.sentinel)
			});
		');

		$this->assertEquals(['observers' => 1, 'root' => TRUE, 'targets' => 2, 'short' => FALSE], $result);

	}

	/**
	 * La barre est collée quand son témoin est sorti par le haut du cadre, et ne l'est plus quand il y revient. Un témoin
	 * sous le bas de l'écran, au-dessous d'une vente au long en-tête, ne la colle pas. En retrouvant ses rangs, la barre
	 * ferme sa liste, qui resterait sinon ouverte sans bouton ; elle ne la ferme pas quand elle n'était pas collée.
	 */
	public function testStuckWhenTheSentinelLeavesThroughTheTop(): void {

		$result = $this->evaluate('
			const wrapper = getWrapper("bar", getRoot());
			const states = [];

			Fold.stick([entry(wrapper, 431, true)]);
			states.push([stuck(wrapper), closed.length]);

			Fold.stick([entry(wrapper, 80, false)]);
			states.push([stuck(wrapper), closed.length]);

			Fold.stick([entry(wrapper, 112, true)]);
			states.push([stuck(wrapper), closed.length]);

			Fold.stick([entry(wrapper, 950, false)]);
			states.push([stuck(wrapper), closed.length]);

			emit({states: states, closed: closed});
		');

		$this->assertEquals([
			'states' => [[FALSE, 0], [TRUE, 0], [FALSE, 1], [FALSE, 1]],
			'closed' => ['bar']
		], $result);

	}

	/**
	 * Collée, la barre garde la place qu'elle prenait dans ses rangs, marge comprise, lue au moment où elle se colle :
	 * une barre déjà collée, haute alors de son seul bouton, ne la remplace pas.
	 */
	public function testStuckKeepsTheUnfoldedPlace(): void {

		$result = $this->evaluate('
			const wrapper = getWrapper("bar", getRoot());
			const places = [];

			Fold.stick([entry(wrapper, 80, false)]);
			places.push(wrapper.properties["--market-categories-height"]);

			Fold.stick([entry(wrapper, 60, false)]);
			places.push(wrapper.properties["--market-categories-height"]);

			emit(places);
		');

		$this->assertEquals(['124px', '124px'], $result);

	}

	/**
	 * La caisse rend la vente à chaque geste dans une enveloppe neuve : la barre y prend son état dès qu'elle est suivie,
	 * collée si le témoin est déjà au-dessus du cadre, sans attendre l'observateur. Sur un écran qui n'est pas montré,
	 * elle attend.
	 */
	public function testRenderedSaleStartsInItsState(): void {

		$result = $this->evaluate('
			const root = getRoot();
			const above = getWrapper("above", root);
			const below = getWrapper("below", root);
			const hidden = getWrapper("hidden", root);

			above.sentinel.top = -300;
			below.sentinel.top = 431;
			hidden.sentinel.top = -300;
			hidden.sentinel.width = 0;

			Fold.watch(above);
			Fold.watch(below);
			Fold.watch(hidden);

			emit({
				states: [stuck(above), stuck(below), stuck(hidden)],
				place: above.properties["--market-categories-height"]
			});
		');

		$this->assertEquals(['states' => [TRUE, FALSE, FALSE], 'place' => '124px'], $result);

	}

	/**
	 * Une catégorie touchée dans les rangs replie la barre avant que ShopMenu.click() n'en lise la hauteur, et le témoin
	 * est suivi de nouveau pour que l'observateur rende ses rangs à la barre si le défilement l'a laissé dans la vue. Un
	 * geste ailleurs dans la barre, ou sur une barre déjà collée, n'y change rien.
	 */
	public function testTouchInTheRowsFoldsBeforeTheScroll(): void {

		$result = $this->evaluate('
			const wrapper = getWrapper("bar", getRoot());

			Fold.watch(wrapper);
			observed.length = 0;

			Fold.anticipate(touch(wrapper, false));
			const elsewhere = [stuck(wrapper), observed.length];

			Fold.anticipate(touch(wrapper, true));
			const inRows = [stuck(wrapper), observed.length, wrapper.properties["--market-categories-height"]];

			Fold.anticipate(touch(wrapper, true));
			const again = [stuck(wrapper), observed.length];

			emit({elsewhere: elsewhere, inRows: inRows, again: again, followed: intersections[0].targets.has(wrapper.sentinel)});
		');

		$this->assertEquals([
			'elsewhere' => [FALSE, 0],
			'inRows' => [TRUE, 1, '124px'],
			'again' => [TRUE, 1],
			'followed' => TRUE
		], $result);

	}

	/**
	 * Un témoin sans largeur est sur un écran de l'appareil qui n'est pas montré, que l'observateur signale hors du cadre
	 * avec un rectangle nul : la barre garde son état, collée comme dépliée.
	 */
	public function testHiddenScreenKeepsTheState(): void {

		$result = $this->evaluate('
			const stuckWrapper = getWrapper("stuck", getRoot());
			const freeWrapper = getWrapper("free", getRoot());

			Fold.stick([entry(stuckWrapper, 80, false)]);
			Fold.stick([entry(stuckWrapper, 0, false, 0), entry(freeWrapper, 0, false, 0)]);

			emit([stuck(stuckWrapper), stuck(freeWrapper)]);
		');

		$this->assertEquals([TRUE, FALSE], $result);

	}

	/**
	 * La caisse rend la vente à chaque geste : le témoin retiré cesse d'être suivi au passage suivant, sans quoi
	 * l'observateur en garderait un par geste jusqu'à la fin du marché.
	 */
	public function testRemovedSentinelIsForgotten(): void {

		$result = $this->evaluate('
			const root = getRoot();
			const before = getWrapper("before", root);
			const after = getWrapper("after", root);

			Fold.watch(before);
			before.sentinel.isConnected = false;
			Fold.watch(after);
			Fold.forget();

			emit({
				targets: intersections[0].targets.size,
				kept: intersections[0].targets.has(after.sentinel),
				watched: Fold.watched.size
			});
		');

		$this->assertEquals(['targets' => 1, 'kept' => TRUE, 'watched' => 1], $result);

	}

}
