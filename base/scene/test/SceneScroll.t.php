<?php
namespace scene;

/**
 * Les rangées d'une scène qui défilent de côté (`static/js/scroll.js`, `SceneScroll.shade()`), éprouvées sous node sur une page
 * réduite à ce que `shade()` mesure : la rangée qui déborde se retire de son bord droit quand la scène le demande (`gutter`, le
 * plan), et jamais sinon (le bourg) ; ses flèches se posent au milieu de ses images, ou de sa hauteur, l'avant au bord de sa
 * marge, l'arrière sur son bord, dans l'estompe.
 *
 * Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=scene file=SceneScroll
 */
class SceneScrollTest extends \Test {

	public function testAGutterIsLeftOnlyWhereTheSceneAsksForIt(): void {

		$asked = $this->shade(TRUE);
		$plain = $this->shade(FALSE);

		// Au repos, défilée ou au bout : un retrait qui suivrait la place défilée changerait la largeur de la rangée sous le doigt,
		// qui sauterait à contre-sens
		$this->assertEquals(['labels', 'named', 'middle', 'ended'], $asked['gutter'] ?? NULL, "le plan retire la rangée de libellés et celle qui nomme ses groupes tant qu'elles débordent, où qu'elles soient défilées");
		$this->assertEquals([], $plain['gutter'] ?? NULL, "le bourg ne retire aucune rangée : ses flèches se posent sur l'estompe");

	}

	public function testArrowsSitOnTheImagesAndOnTheMargin(): void {

		$result = $this->shade(TRUE);

		// La rangée de vignettes est à 100 px du haut, son image à 10 px du haut de la rangée et haute de 40 px : 100 + 10 + 20
		$this->assertEquals('130px', $result['arrows']['thumbnails:1']['top'] ?? NULL, "la flèche d'une rangée de vignettes se centre sur leurs images, jamais sur le libellé sous elles");
		$this->assertEquals('225px', $result['arrows']['labels:1']['top'] ?? NULL, "la flèche d'une rangée de libellés se centre sur sa hauteur");

		// La rangée part à 20 px, large de 300 px, avec 44 px de marge à droite et aucune à gauche (scene.css du plan)
		$this->assertEquals('364px', $result['arrows']['labels:1']['left'] ?? NULL, "la flèche avant se pose au bord droit de la marge");
		$this->assertEquals('20px', $result['arrows']['middle:-1']['left'] ?? NULL, "la flèche arrière se pose sur le bord gauche de la rangée, dans l'estompe");

	}

	public function testArrowsShowWhereTheRowHasMore(): void {

		$result = $this->shade(TRUE);

		$this->assertEquals(FALSE, $result['arrows']['thumbnails:-1']['hidden'] ?? NULL, "une rangée défilée montre sa flèche arrière");
		$this->assertEquals(TRUE, $result['arrows']['thumbnails:1']['hidden'] ?? NULL, "au bout de la rangée, la flèche avant se cache");
		$this->assertEquals(TRUE, $result['arrows']['labels:-1']['hidden'] ?? NULL, "au début de la rangée, la flèche arrière se cache");
		$this->assertEquals(['labels', 'named', 'middle'], $result['moreRight'] ?? NULL, "les rangées qui en gardent à droite s'estompent de ce côté, ni celles défilées jusqu'au bout ni celle qui tient");
		$this->assertEquals(FALSE, $result['arrows']['middle:-1']['hidden'] ?? NULL, "une rangée de libellés défilée montre sa flèche arrière");

	}

	/**
	 * Une scène de six rangées, passée à `shade()` : `thumbnails`, des vignettes défilées jusqu'au bout ; `labels`, des
	 * libellés au début de leur défilement ; `named`, des vignettes qui nomment leurs groupes ; `short`, des libellés qui tiennent ;
	 * `middle`, des libellés défilés à mi-course ; `ended`, des libellés défilés jusqu'au bout. Les marges sont celles du plan,
	 * retiré de son bord droit seul. Rend les rangées retirées, celles qui s'estompent à droite, et la place de chaque flèche.
	 */
	private function shade(bool $gutter): array {

		return $this->node('
			const { readFileSync } = require("node:fs");

			const shown = { offsetParent: {} };

			const classList = () => {
				const classes = new Set();
				return { toggle: (value, on) => on ? classes.add(value) : classes.delete(value), contains: value => classes.has(value) };
			};

			const row = ({ top, left, width, height, scrollLeft, scrollWidth, image = null, named = false }) => ({
				offsetParent: {}, offsetTop: top, offsetLeft: left, offsetWidth: width, offsetHeight: height,
				clientWidth: width, scrollLeft, scrollWidth,
				classList: classList(),
				style: { marginLeft: "0px", marginRight: "44px" },
				getBoundingClientRect: () => ({ top }),
				querySelectorAll: selector => {
					if(selector === "img") {
						return (image === null) ? [] : [{ ...shown, offsetHeight: image.height, getBoundingClientRect: () => ({ top: top + image.top }) }];
					}
					return named ? [{ ...shown }] : [];
				},
				addEventListener: () => {}
			});

			const rows = {
				thumbnails: row({ top: 100, left: 20, width: 300, height: 80, scrollLeft: 200, scrollWidth: 500, image: { top: 10, height: 40 } }),
				labels: row({ top: 200, left: 20, width: 300, height: 50, scrollLeft: 0, scrollWidth: 500 }),
				named: row({ top: 300, left: 20, width: 300, height: 80, scrollLeft: 0, scrollWidth: 500, image: { top: 10, height: 40 }, named: true }),
				short: row({ top: 400, left: 20, width: 300, height: 50, scrollLeft: 0, scrollWidth: 300 }),
				middle: row({ top: 500, left: 20, width: 300, height: 50, scrollLeft: 100, scrollWidth: 500 }),
				ended: row({ top: 600, left: 20, width: 300, height: 50, scrollLeft: 200, scrollWidth: 500 })
			};

			const arrows = Object.keys(rows).flatMap(name => [-1, 1].map(direction => ({ dataset: { sceneScroll: name, direction: String(direction) }, classList: classList(), style: {}, addEventListener: () => {} })));

			const page = {
				ResizeObserver: class { observe() {} disconnect() {} },
				getComputedStyle: element => ({ ...element.style, visibility: "visible" })
			};

			const source = readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/js/scroll.js').', "utf8");
			const SceneScroll = new Function(...Object.keys(page), source + "; return SceneScroll;")(...Object.values(page));

			new SceneScroll(rows, arrows, { gutter: '.json_encode($gutter).' }).shade();

			const names = name => Object.keys(rows).filter(key => rows[key].classList.contains(name));

			process.stdout.write(JSON.stringify({
				gutter: names("scene-scroll-gutter"),
				moreRight: names("scene-more-right"),
				arrows: Object.fromEntries(arrows.map(arrow => [arrow.dataset.sceneScroll + ":" + arrow.dataset.direction, { top: arrow.style.top, left: arrow.style.left, hidden: arrow.classList.contains("hide") }]))
			}));
		');

	}

	private function node(string $script): array {

		return NodeTest::run($this, $script, 'ce test éprouve scroll.js');

	}

}
