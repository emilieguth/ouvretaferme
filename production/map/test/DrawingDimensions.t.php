<?php
namespace map;

/**
 * Les dimensions d'un abri qu'on crée (`static/js/drawing.js`, MapDrawing.changeDimensions() et refreshDimensions()) : saisies
 * dans le formulaire du geste, elles posent le rectangle au milieu de la vue ou le redimensionnent autour de son centre, sans
 * tourner. Le geste les écrit en retour au pas du champ, sauf pendant qu'on tape.
 *
 * Lancement : dev/test package=map file=DrawingDimensions
 */
class DrawingDimensionsTest extends DrawingBenchTest {

	// Le bloc « Nouvel abri » de la console (Plan.u.php, getMapPlotCreateLevel()), dont le formulaire porte les deux champs
	const string OPEN = '
		const nodes = [dimension("length"), dimension("width")];

		const fallback = { get: (target, key) => (key in target) ? target[key] : any[key] };
		const dimensions = new Proxy({ qs: selector => nodes.find(node => selector.includes("\""+ node.name +"\"")) ?? any, qsa: (selector, callback) => nodes.forEach(callback) }, fallback);
		forms.level = new Proxy({ qs: selector => (selector === "form") ? dimensions : any }, fallback);

		const greenhouse = { drawing: "rectangle", drawingMap: "map", drawingSheet: "plot-create-greenhouse", drawingCoordinates: "null", drawingContour: JSON.stringify(square), drawingDimensions: "", drawingLevel: "level" };

		const type = (length, width) => {
			nodes[0].value = length;
			nodes[1].value = width;
			MapDrawing.current.changeDimensions(dimensions);
		};

		// Le coin tiré de vingt pixels vers l\'est, en « Modifier »
		const pull = (drawing, index) => {
			const from = map.project(drawing.shape.points[index]);
			drawing.startHandle({ button: 0, clientX: from.x, clientY: from.y, preventDefault: () => {} }, { dataset: { drag: "point", index: String(index) } });
			drawing.moveDrag({ clientX: from.x + 20, clientY: from.y });
			drawing.endDrag();
		};

		// Le centre au milliardième de degré, l\'angle du grand côté au millionième de radian, sur le plan en mètres
		const describe = (drawing) => {
			const points = drawing.shape.points;
			const center = [0, 1].map(axis => points.reduce((sum, point) => sum + point[axis], 0) / points.length);
			const [first, second, third] = points.slice(0, 3).map(point => MapDrawing.shapes.rectangle.toPlane(center, point));
			const long = [[second[0] - first[0], second[1] - first[1]], [third[0] - second[0], third[1] - second[1]]].sort((u, v) => Math.hypot(...v) - Math.hypot(...u))[0];
			return {
				closed: drawing.shape.closed,
				dimensions: drawing.shape.getDimensions(),
				center: center.map(value => Math.round(value * 1e9) / 1e9),
				angle: Math.round(((Math.atan2(long[1], long[0]) % Math.PI + Math.PI) % Math.PI) * 1e6) / 1e6,
				fields: nodes.map(node => node.value)
			};
		};
	';

	public function testTypedDimensionsLayTheGreenhouseInTheMiddleOfTheView(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("30", "");
			result.half = drawing.shape.closed;

			type("30", "8");
			result.laid = describe(drawing);

			drawing.cancel();
		');

		$this->assertFalse($result['half'] ?? TRUE, 'une seule dimension ne pose rien');
		$this->assertTrue($result['laid']['closed'] ?? FALSE, 'les deux posent le rectangle');
		$this->assertEquals([30, 8], $result['laid']['dimensions'] ?? NULL, 'aux dimensions saisies');
		$this->assertEquals([3.1, 45.6], $result['laid']['center'] ?? NULL, 'au milieu de ce que la carte laisse voir');
		$this->assertEquals(0, $result['laid']['angle'] ?? NULL, 'droit sur le nord, la longueur d\'ouest en est');
		$this->assertEquals(['30', '8'], $result['laid']['fields'] ?? NULL, 'les champs gardent ce qu\'on a tapé');

	}

	/**
	 * Une dimension vide, nulle, négative ou sous le minimum que le champ tient du schéma ne pose rien et ne redimensionne rien. Le
	 * champ qu'on quitte ainsi se marque en erreur avec son message (MapDrawing.checkDimension()), et la marque tombe quand les deux
	 * dimensions posent le rectangle.
	 */
	public function testARefusedDimensionLaysNothingAndIsMarked(): void {

		$result = $this->run(1512, self::OPEN.'
			nodes.forEach(node => node.closest = selector => (selector === "form") ? dimensions : null);

			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			result.refused = {};

			for(const length of ["", "0", "-5", "0.5"]) {
				type(length, "8");
				drawing.checkDimension(nodes[0]);
				drawing.checkDimension(nodes[1]);
				result.refused[length] = { closed: drawing.shape.closed, marks: nodes.map(node => [node.group.error, node.group.message]) };
			}

			// La longueur redevenue juste perd sa marque à la frappe, même quand la largeur refusée ne laisse rien poser
			type("30", "0");
			result.retyped = { closed: drawing.shape.closed, marks: nodes.map(node => node.group.error) };

			type("30", "8");
			result.laid = { dimensions: drawing.shape.getDimensions(), marks: nodes.map(node => [node.group.error, node.group.message]) };

			type("0", "8");
			drawing.checkDimension(nodes[0]);
			result.kept = { dimensions: drawing.shape.getDimensions(), mark: nodes[0].group.error, fields: nodes.map(node => node.value) };

			drawing.cancel();
		');

		foreach(['', '0', '-5', '0.5'] as $length) {
			$this->assertFalse($result['refused'][$length]['closed'] ?? TRUE, 'une longueur « '.$length.' » ne pose rien');
			$this->assertEquals([[TRUE, 'length refusée'], [FALSE, NULL]], $result['refused'][$length]['marks'] ?? NULL, 'et seul son champ se marque, avec son message');
		}

		$this->assertFalse($result['retyped']['closed'] ?? TRUE, 'une largeur nulle ne pose rien');
		$this->assertEquals([FALSE, FALSE], $result['retyped']['marks'] ?? NULL, 'la longueur redevenue juste perd sa marque à la frappe');
		$this->assertEquals([30, 8], $result['laid']['dimensions'] ?? NULL, 'deux dimensions justes posent le rectangle');
		$this->assertEquals([[FALSE, NULL], [FALSE, NULL]], $result['laid']['marks'] ?? NULL, 'et la marque tombe');
		$this->assertEquals([30, 8], $result['kept']['dimensions'] ?? NULL, 'une dimension refusée laisse le rectangle tel qu\'il est');
		$this->assertTrue($result['kept']['mark'] ?? FALSE, 'et marque son champ');
		$this->assertEquals(['0', '8'], $result['kept']['fields'] ?? NULL, 'qui garde la frappe');

	}

	/**
	 * Une dimension refusée arrête l'envoi du geste, pour que parte ce que les champs affichent, et se marque. Celle qu'on ne saisit
	 * pas, cachée ou écrite par le contour, n'arrête rien. Le minimum d'un jardin, qui ne part pas, se lit en `data-min`
	 * (MapDrawing.checkDimensions(), finish()).
	 */
	public function testARefusedDimensionStopsTheSending(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("30", "8");
			type("0", "8");

			result.refused = { finished: await drawing.finish(), posts: posts.length, marks: nodes.map(node => [node.group.error, node.group.message]), focused: nodes.map(node => node.focused), dimensions: drawing.shape.getDimensions() };

			nodes[0].hidden = true;
			result.hidden = MapDrawing.checkDimensions(dimensions);
			nodes[0].hidden = false;

			nodes[0].readOnly = true;
			result.readOnly = MapDrawing.checkDimensions(dimensions);
			nodes[0].readOnly = false;

			// Un jardin : sans `min`, son champ se juge sur `data-min`
			const garden = [dimension("length", true), dimension("width", true)];
			const gardens = { qsa: (selector, callback) => garden.forEach(callback) };
			result.garden = {};
			for(const length of ["", "0", "-5", "0.5", "1"]) {
				garden[0].value = length;
				garden[1].value = "8";
				result.garden[length] = [MapDrawing.checkDimensions(gardens), garden[0].group.error];
				garden[0].group.error = false;
			}

			// Le formulaire du bloc ne porte ici que les dimensions, que le corps du rectangle remplace (MapDrawingRectangle.getBody())
			context.FormData = class { *[Symbol.iterator]() {} };

			type("30", "8");
			await drawing.finish();
			result.sent = { posts: posts.length, length: posts[0]?.length ?? null, marks: nodes.map(node => node.group.error) };
		');

		$this->assertFalse($result['refused']['finished'] ?? TRUE, 'une longueur nulle laisse le geste ouvert');
		$this->assertEquals(0, $result['refused']['posts'] ?? NULL, 'sans rien envoyer');
		$this->assertEquals([[TRUE, 'length refusée'], [FALSE, NULL]], $result['refused']['marks'] ?? NULL, 'et marque son champ, avec son message');
		$this->assertEquals([TRUE, FALSE], $result['refused']['focused'] ?? NULL, 'qui reprend le focus');
		$this->assertEquals([30, 8], $result['refused']['dimensions'] ?? NULL, 'le rectangle restant celui d\'avant');
		$this->assertTrue($result['hidden'] ?? FALSE, 'un champ caché n\'arrête rien');
		$this->assertTrue($result['readOnly'] ?? FALSE, 'un champ que le contour écrit non plus');

		foreach(['' => FALSE, '0' => FALSE, '-5' => FALSE, '0.5' => FALSE, '1' => TRUE] as $length => $accepted) {
			$this->assertEquals([$accepted, $accepted === FALSE], $result['garden'][$length] ?? NULL, 'une longueur de jardin « '.$length.' » '.($accepted ? 'passe' : 'est arrêtée et marquée'));
		}

		$this->assertEquals(1, $result['sent']['posts'] ?? NULL, 'redevenue juste, elle laisse partir le geste');
		$this->assertEquals(30, $result['sent']['length'] ?? NULL, 'avec la longueur que le champ affiche');
		$this->assertEquals([FALSE, FALSE], $result['sent']['marks'] ?? NULL, 'sans marque');

	}

	/**
	 * Rien de tracé, une faute ne se dit qu'une fois, là où elle se corrige : avec le rectangle montré, ce sont ses dimensions qui
	 * manquent, et seuls leurs champs refusent l'envoi. Cachés avec la forme libre, c'est le tracé qui se refuse, et le bandeau qu'il
	 * a laissé part quand l'outil revient au rectangle. Le panneau et la mise en route lisent la même règle sur leur bloc
	 * (MapDrawing.finish(), MapDrawingEmbedded.getDrawingErrors()).
	 */
	public function testNothingDrawnIsRefusedOnceWhereItIsCorrected(): void {

		$result = $this->run(1512, self::OPEN.'
			const shown = [];
			let hidden = 0;
			context.Lime = new Proxy({ Alert: new Proxy({ showErrors: (scope, errors) => shown.push(errors.map(error => error[0])), hideStaticErrors: () => hidden++ }, fallback) }, fallback);

			const hide = (on) => nodes.forEach(node => {
				node.hidden = on;
				node.group.error = false;
				node.group.message = null;
			});

			MapDrawing.start({ dataset: { ...greenhouse, drawingError: "Dessinez", drawingErrorName: "Plot::coordinates.drawing" } });
			const drawing = MapDrawing.current;

			result.rectangle = { finished: await drawing.finish(), shown: shown.length, marks: nodes.map(node => node.group.error), focused: nodes.map(node => node.focused), posts: posts.length };

			hide(true);
			result.free = { finished: await drawing.finish(), shown: [...shown], marks: nodes.map(node => node.group.error) };

			hide(false);
			result.back = { finished: await drawing.finish(), shown: shown.length, hidden, marks: nodes.map(node => node.group.error) };

			// Le bloc d\'un panneau, sans tracé, dans le formulaire qui porte les dimensions
			const block = { dataset: { errorName: "Plot::coordinates.drawing", error: "Dessinez" }, classList: { contains: () => false }, closest: selector => (selector === "form") ? panel : null, qs: () => ({ dataset: { drawingField: "coordinates" } }) };
			const panel = { qsa: (selector, callback) => (selector.includes("data-drawing-block") ? [block] : nodes).forEach(callback), qs: () => ({ disabled: true, name: "coordinates" }) };

			result.panel = { rectangle: MapDrawingEmbedded.getDrawingErrors(panel).length };
			hide(true);
			result.panel.free = MapDrawingEmbedded.getDrawingErrors(panel).map(error => error[0]);
			hide(false);
			nodes[0].value = "30";
			nodes[1].value = "8";
			result.panel.typed = MapDrawingEmbedded.getDrawingErrors(panel).map(error => error[0]);

			drawing.cancel();
		');

		$this->assertFalse($result['rectangle']['finished'] ?? TRUE, 'rien de tracé, le rectangle montré, le geste reste ouvert');
		$this->assertEquals(0, $result['rectangle']['shown'] ?? NULL, 'sans refus du tracé');
		$this->assertEquals([TRUE, TRUE], $result['rectangle']['marks'] ?? NULL, 'les deux dimensions vides se marquent');
		$this->assertEquals([TRUE, FALSE], $result['rectangle']['focused'] ?? NULL, 'la première prend le focus');
		$this->assertEquals(0, $result['rectangle']['posts'] ?? NULL, 'rien ne part');

		$this->assertFalse($result['free']['finished'] ?? TRUE, 'en forme libre, le geste reste ouvert');
		$this->assertEquals([['Plot::coordinates.drawing']], $result['free']['shown'] ?? NULL, 'sur le seul refus du tracé');
		$this->assertEquals([FALSE, FALSE], $result['free']['marks'] ?? NULL, 'les champs cachés sans marque');

		$this->assertFalse($result['back']['finished'] ?? TRUE, 'revenu au rectangle, le geste reste ouvert');
		$this->assertEquals(1, $result['back']['shown'] ?? NULL, 'sans nouveau refus du tracé');
		$this->assertEquals(1, $result['back']['hidden'] ?? NULL, 'le bandeau laissé par la forme libre part');
		$this->assertEquals([TRUE, TRUE], $result['back']['marks'] ?? NULL, 'et les champs se marquent');

		$this->assertEquals(0, $result['panel']['rectangle'] ?? NULL, 'le panneau ne refuse pas le tracé quand ses dimensions le disent');
		$this->assertEquals(['Plot::coordinates.drawing'], $result['panel']['free'] ?? NULL, 'il le refuse en forme libre');
		$this->assertEquals(['Plot::coordinates.drawing'], $result['panel']['typed'] ?? NULL, 'et quand les dimensions sont justes sans rien poser');

	}

	public function testTypingResizesAroundTheSameCenterAndAngle(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("30", "8");

			// Le rectangle qu\'une rotation laisse, tourné de 30° autour du centre de la vue
			const turn = Math.PI / 6;
			const [u, v] = [[Math.cos(turn) * 15, Math.sin(turn) * 15], [-Math.sin(turn) * 4, Math.cos(turn) * 4]];
			drawing.shape.points = [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(([a, b]) => MapDrawing.shapes.rectangle.fromPlane([3.1, 45.6], [a * u[0] + b * v[0], a * u[1] + b * v[1]]));
			result.turned = describe(drawing);

			type("40", "10");
			result.resized = describe(drawing);

			drawing.cancel();
		');

		$this->assertEquals([30, 8], $result['turned']['dimensions'] ?? NULL, 'le rectangle tourné garde ses dimensions');
		$this->assertEquals([40, 10], $result['resized']['dimensions'] ?? NULL, 'la saisie le redimensionne');
		$this->assertEquals($result['turned']['center'] ?? NULL, $result['resized']['center'] ?? NULL, 'autour de son centre');
		$this->assertEquals($result['turned']['angle'] ?? NULL, $result['resized']['angle'] ?? NULL, 'sans le faire tourner');

	}

	public function testTheFieldsKeepWhatWasTypedUntilAGesture(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("20", "10");
			result.laid = describe(drawing);
			nodes.forEach(node => node.disabled = true);

			// Une longueur tapée plus courte que la largeur d\'avant, puis la largeur : le rectangle est celui qu\'on a tapé
			type("8", "10");
			result.length = describe(drawing);
			type("8", "4");
			result.width = describe(drawing);

			// « 0.5 », sous le minimum du champ : la forme reste celle d\'avant, le champ garde la frappe
			type("0.5", "8");
			result.minimum = describe(drawing);

			// Tirer la forme rend les champs à la forme, au décimètre qu\'elle mesure
			pull(drawing, 1);
			result.gesture = describe(drawing);

			result.disabled = nodes.map(node => node.disabled);

			drawing.cancel();
		');

		$this->assertEquals(['8', '10'], $result['length']['fields'] ?? NULL, 'une saisie ne réécrit aucun champ');
		$this->assertEquals([8, 4], $result['width']['dimensions'] ?? NULL, 'les deux dimensions tapées l\'une après l\'autre font le rectangle');
		$this->assertEquals($result['laid']['angle'] ?? NULL, $result['width']['angle'] ?? NULL, 'sans tourner');
		$this->assertEquals([8, 4], $result['minimum']['dimensions'] ?? NULL, 'une dimension sous le minimum ne redimensionne rien');
		$this->assertEquals(['0.5', '8'], $result['minimum']['fields'] ?? NULL, 'le champ garde la frappe');
		$this->assertEquals(array_map(strval(...), $result['gesture']['dimensions'] ?? []), $result['gesture']['fields'] ?? NULL, 'un geste écrit les champs d\'après la forme');
		$this->assertDiffer([8, 4], $result['gesture']['dimensions'] ?? NULL, 'qu\'il a changée');
		$this->assertEquals([TRUE, TRUE], $result['disabled'] ?? NULL, 'sans toucher à leur état');

	}

	public function testRetypingAShorterLengthKeepsTheAngle(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("20", "10");

			// Tourné de 30° autour de son centre, tiré par un coin, puis remis à 20 × 10
			const turn = Math.PI / 6;
			const [u, v] = [[Math.cos(turn) * 10, Math.sin(turn) * 10], [-Math.sin(turn) * 5, Math.cos(turn) * 5]];
			drawing.shape.points = [[-1, -1], [1, -1], [1, 1], [-1, 1]].map(([a, b]) => MapDrawing.shapes.rectangle.fromPlane([3.1, 45.6], [a * u[0] + b * v[0], a * u[1] + b * v[1]]));
			pull(drawing, 2);
			type("20", "10");
			result.turned = describe(drawing);

			// La longueur retapée « 15 », chiffre par chiffre
			type("1", "10");
			type("15", "10");
			result.retyped = describe(drawing);

			drawing.cancel();
		');

		$this->assertEquals([20, 10], $result['turned']['dimensions'] ?? NULL, 'le rectangle tourné reprend la saisie');
		$this->assertEquals([15, 10], $result['retyped']['dimensions'] ?? NULL, 'la longueur retapée');
		$this->assertEquals($result['turned']['angle'] ?? NULL, $result['retyped']['angle'] ?? NULL, 'reste sur le même côté pendant la frappe');

	}

	public function testStartingOverForgetsTheSideOfTheLength(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			// Un rectangle haut du nord au sud, dont la longueur se retape sur le côté nord-sud
			drawing.shape.points = [[-4, -15], [4, -15], [4, 15], [-4, 15]].map(offset => MapDrawing.shapes.rectangle.fromPlane([3.1, 45.6], offset));
			drawing.shape.closed = true;
			type("30", "8");
			result.tall = describe(drawing);

			// « Recommencer », puis un abri tapé
			drawing.useTool({ dataset: { tool: "remove" }, classList: { contains: () => false } });
			type("30", "8");
			result.again = describe(drawing);

			drawing.cancel();
		');

		$this->assertEquals([30, 8], $result['tall']['dimensions'] ?? NULL, 'le rectangle haut garde sa longueur');
		$this->assertEquals(1.570796, $result['tall']['angle'] ?? NULL, 'du nord au sud');
		$this->assertEquals([30, 8], $result['again']['dimensions'] ?? NULL, 'l\'abri tapé après « Recommencer »');
		$this->assertEquals(0, $result['again']['angle'] ?? NULL, 'se pose droit sur le nord, la longueur d\'ouest en est');

	}

	/**
	 * « Recommencer » vide les dimensions d'un jardin avec son tracé, comme le moindre déplacement d'un coin, et l'envoi qui suit
	 * marque les deux champs. Celles d'un abri le décrivent et restent (MapDrawing.clearDimensions()).
	 */
	public function testStartingOverEmptiesTheDimensionsOfAGardenOnly(): void {

		$result = $this->run(1512, self::OPEN.'
			context.Lime = new Proxy({ Alert: new Proxy({ showErrors: () => {}, hideStaticErrors: () => {} }, fallback) }, fallback);
			const remove = (drawing) => drawing.useTool({ dataset: { tool: "remove" }, classList: { contains: () => false } });

			// Le jardin enveloppe chaque champ d\'un bloc que la forme libre cache (MapDrawing.refreshDimensionFields())
			const wrappers = nodes.map(node => ({ classList: { toggle: () => {} }, qs: () => node }));
			dimensions.qsa = (selector, callback) => (selector.includes("shape") ? wrappers : nodes).forEach(callback);

			MapDrawing.start({ dataset: { ...greenhouse, drawingRectangle: "", drawingFree: "", drawingError: "Dessinez", drawingErrorName: "Plot::coordinates.drawing" } });
			let drawing = MapDrawing.current;
			type("50", "45");
			result.typed = drawing.shape.closed;
			remove(drawing);
			result.garden = { closed: drawing.shape.closed, fields: nodes.map(node => node.value), marks: nodes.map(node => node.group.error) };
			result.garden.finished = await drawing.finish();
			result.garden.refused = nodes.map(node => node.group.error);
			result.garden.posts = posts.length;
			drawing.cancel();

			nodes.forEach(node => node.group.error = false);
			MapDrawing.start({ dataset: greenhouse });
			drawing = MapDrawing.current;
			type("30", "8");
			remove(drawing);
			result.greenhouse = { closed: drawing.shape.closed, fields: nodes.map(node => node.value) };
			drawing.cancel();
		');

		$this->assertTrue($result['typed'] ?? FALSE, 'le jardin tapé est posé');
		$this->assertFalse($result['garden']['closed'] ?? TRUE, '« Recommencer » efface son tracé');
		$this->assertEquals(['', ''], $result['garden']['fields'] ?? NULL, 'et vide ses dimensions');
		$this->assertEquals([FALSE, FALSE], $result['garden']['marks'] ?? NULL, 'sans les marquer');
		$this->assertFalse($result['garden']['finished'] ?? TRUE, 'l\'envoi qui suit reste ouvert');
		$this->assertEquals([TRUE, TRUE], $result['garden']['refused'] ?? NULL, 'et marque les deux champs');
		$this->assertEquals(0, $result['garden']['posts'] ?? NULL, 'rien ne part');

		$this->assertFalse($result['greenhouse']['closed'] ?? TRUE, '« Recommencer » efface le tracé de l\'abri');
		$this->assertEquals(['30', '8'], $result['greenhouse']['fields'] ?? NULL, 'et garde ses dimensions');

	}

	public function testTypedMetersAreTheMetersMeasured(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			type("50", "8");
			result.laid = describe(drawing);

			// Une saisie reposée, comme au retour de « Dessiner plus tard », ne fait pas dériver la forme
			[1, 2, 3, 4, 5].forEach(() => type("100", "8"));
			result.again = describe(drawing);

			drawing.cancel();
		');

		$this->assertEquals([50, 8], $result['laid']['dimensions'] ?? NULL, '50 m tapés mesurent 50 m, comme le serveur les mesurera');
		$this->assertEquals([100, 8], $result['again']['dimensions'] ?? NULL, 'et ne perdent rien à chaque saisie reposée');

	}

	public function testAnotherFormLeavesTheShapeAlone(): void {

		$result = $this->run(1512, self::OPEN.'
			MapDrawing.start({ dataset: greenhouse });
			const drawing = MapDrawing.current;

			nodes[0].value = "30";
			nodes[1].value = "8";
			drawing.changeDimensions(new Proxy({}, fallback));
			result.closed = drawing.shape.closed;

			drawing.cancel();
		');

		$this->assertFalse($result['closed'] ?? TRUE, 'les dimensions d\'un autre formulaire ne posent rien');

	}

	/**
	 * Un jardin rectangle passé en « Forme libre » redevient son rectangle, dimensions comprises, tant qu'aucun sommet n'a bougé seul :
	 * tiré d'un bloc ou tourné, il le reste, y compris d'une séance à l'autre ; un sommet tiré ou ajouté, si peu que ce soit, le laisse au
	 * rectangle qui le remplace, champs vides.
	 * Une parcelle, qui n'a pas de dimensions, est toujours confiée (MapDrawingPolygon.getRectangle()).
	 */
	public function testAGardenBackFromTheFreeShapeKeepsItsDimensionsUntilACornerMoves(): void {

		$result = $this->run(1512, self::OPEN.'
			const garden = { drawing: "rectangle", drawingMap: "map", drawingSheet: "plot", drawingCoordinates: JSON.stringify(square.slice(0, 4)), drawingContour: JSON.stringify(square), drawingRectangle: "", drawingFree: "", drawingDimensions: "", drawingLevel: "level" };
			const tool = (drawing, name) => drawing.useTool({ dataset: { tool: name }, classList: { contains: () => false } });

			// Le jardin enveloppe chaque champ d\'un bloc que la forme libre cache (MapDrawing.refreshDimensionFields())
			const wrappers = nodes.map(node => ({ classList: { toggle: () => {} }, qs: () => node }));
			dimensions.qsa = (selector, callback) => (selector.includes("shape") ? wrappers : nodes).forEach(callback);

			MapDrawing.start({ dataset: garden });
			let drawing = MapDrawing.current;
			const opened = drawing.shape.getDimensions();
			tool(drawing, "free");
			drawing.shape.moveTo(drawing.shape.points[0]);
			// « Rotation » tirée d\'un quart de tour, du nord vers l\'est autour du pivot
			const vertices = drawing.shape.points.map(point => [...point]);
			drawing.shape.tool("rotate", { x: 0, y: -100 }, { x: 0, y: 0 })({ x: 100, y: 0 });
			const turned = drawing.shape.points.some((point, index) => point[0] !== vertices[index][0] || point[1] !== vertices[index][1]);
			tool(drawing, "rectangle");
			result.untouched = { turned, closed: drawing.shape.closed, dimensions: drawing.shape.getDimensions(), opened, fields: nodes.map(node => node.value) };
			drawing.cancel();

			nodes.forEach(node => node.value = "");
			MapDrawing.start({ dataset: garden });
			drawing = MapDrawing.current;
			tool(drawing, "free");
			drawing.shape.move(1, [drawing.shape.points[1][0] + 1e-9, drawing.shape.points[1][1]]);
			tool(drawing, "rectangle");
			result.pulled = { closed: drawing.shape.closed, fields: nodes.map(node => node.value) };
			drawing.cancel();

			// Un milieu de côté cliqué devient un sommet, là où il est : le contour n\'a plus quatre sommets
			MapDrawing.start({ dataset: garden });
			drawing = MapDrawing.current;
			tool(drawing, "free");
			drawing.shape.insert(1, [(drawing.shape.points[0][0] + drawing.shape.points[1][0]) / 2, (drawing.shape.points[0][1] + drawing.shape.points[1][1]) / 2]);
			tool(drawing, "rectangle");
			result.inserted = drawing.shape.closed;
			drawing.cancel();

			// Une séance arrêtée sur un contour resté rectangle, que le lien rouvre en forme libre (MapOnboarding.stopDrawing())
			MapDrawing.start({ dataset: { ...garden, drawing: "polygon", drawingRectangular: "" } });
			drawing = MapDrawing.current;
			tool(drawing, "rectangle");
			result.reopened = drawing.shape.closed;
			drawing.cancel();

			MapDrawing.start({ dataset: { drawing: "rectangle", drawingMap: "map", drawingSheet: "zone", drawingCoordinates: JSON.stringify(square.slice(0, 4)), drawingRectangle: "", drawingFree: "" } });
			drawing = MapDrawing.current;
			tool(drawing, "free");
			tool(drawing, "rectangle");
			result.zone = drawing.shape.closed;
			drawing.cancel();
		');

		$this->assertTrue($result['untouched']['turned'] ?? FALSE, 'le contour a tourné');
		$this->assertTrue($result['untouched']['closed'] ?? FALSE, 'tiré d\'un bloc et tourné, le jardin redevient son rectangle');
		$this->assertEquals($result['untouched']['opened'] ?? NULL, $result['untouched']['dimensions'] ?? [], 'avec les dimensions qu\'il avait');
		$this->assertEquals(array_map(fn(float $side) => (string)$side, $result['untouched']['opened'] ?? []), $result['untouched']['fields'] ?? NULL, 'que les champs reprennent');
		$this->assertFalse($result['pulled']['closed'] ?? TRUE, 'un sommet tiré d\'un milliardième de degré le confie au rectangle');
		$this->assertEquals(['', ''], $result['pulled']['fields'] ?? NULL, 'champs vides');
		$this->assertFalse($result['inserted'] ?? TRUE, 'un sommet ajouté le confie aussi');
		$this->assertTrue($result['reopened'] ?? FALSE, 'une séance rouverte sur un contour resté rectangle le redevient');
		$this->assertFalse($result['zone'] ?? TRUE, 'une parcelle est toujours confiée');

	}

	/**
	 * « Dessiner » sur la Carte rouvre en rectangle, dimensions comprises, un jardin resté rectangle, comme son formulaire
	 * (MapDrawing.open(), MapLib::isGardenRectangleRing()). Un contour dont un sommet a bougé seul s'ouvre en forme libre, et une
	 * séance arrêtée en forme libre y reprend.
	 */
	public function testAGardenLeftRectangleReopensAsARectangleOnTheMap(): void {

		$result = $this->run(1512, self::OPEN.'
			const wrappers = nodes.map(node => ({ classList: { toggle: () => {} }, qs: () => node }));
			dimensions.qsa = (selector, callback) => (selector.includes("shape") ? wrappers : nodes).forEach(callback);

			const garden = { drawing: "polygon", drawingMap: "map", drawingSheet: "plot", drawingCoordinates: JSON.stringify(square), drawingContour: JSON.stringify(square), drawingRectangle: "", drawingFree: "", drawingDimensions: "", drawingLevel: "level" };
			const open = (dataset) => {
				nodes.forEach(node => node.value = "");
				MapDrawing.start({ dataset });
				const drawing = MapDrawing.current;
				const opened = { rectangle: drawing.shape instanceof MapDrawing.shapes.rectangle, closed: drawing.shape.closed, fields: nodes.map(node => node.value) };
				drawing.cancel();
				return opened;
			};

			result.rectangle = open(garden);

			const bent = square.map(point => [...point]);
			bent[1][0] += 0.00001;
			result.bent = open({ ...garden, drawingCoordinates: JSON.stringify(bent) });

			result.stopped = open({ ...garden, drawingRectangular: "" });
			result.greenhouse = open({ ...garden, drawingFree: undefined, drawingDimensions: undefined });
		');

		$this->assertTrue($result['rectangle']['rectangle'] ?? FALSE, 'un jardin resté rectangle se rouvre en rectangle');
		$this->assertTrue($result['rectangle']['closed'] ?? FALSE, 'tracé');
		$this->assertFalse(in_array('', $result['rectangle']['fields'] ?? [''], TRUE), 'avec ses dimensions dans les champs');
		$this->assertFalse($result['bent']['rectangle'] ?? TRUE, 'un sommet déplacé seul le laisse en forme libre');
		$this->assertFalse($result['stopped']['rectangle'] ?? TRUE, 'une séance arrêtée en forme libre y reprend');
		$this->assertFalse($result['greenhouse']['rectangle'] ?? TRUE, 'un abri garde le contour qu\'il a');

	}

	/**
	 * Une dimension vidée retire de la carte le tracé d'un jardin, sa surface avec lui, et la dimension remise le repose à sa place et
	 * dans son orientation. Sa fiche, qui porte le champ à retaper, ne quitte pas cette place (MapDrawing.getCardAt()). Le tracé d'un
	 * abri reste (MapDrawing.changeDimensions()).
	 */
	public function testAMissingDimensionTakesTheGardenOffTheMapUntilItComesBack(): void {

		$result = $this->run(1512, self::OPEN.'
			const wrappers = nodes.map(node => ({ classList: { toggle: () => {} }, qs: () => node }));
			dimensions.qsa = (selector, callback) => (selector.includes("shape") ? wrappers : nodes).forEach(callback);

			MapDrawing.start({ dataset: { ...greenhouse, drawingRectangle: "", drawingFree: "" } });
			let drawing = MapDrawing.current;
			type("30", "8");
			drawing.shape.tool("rotate", { x: 0, y: -100 }, { x: 0, y: 0 })({ x: 70, y: -70 });
			result.before = describe(drawing);
			result.cardBefore = JSON.stringify(drawing.getCardAt());
			type("", "8");
			result.emptied = { closed: drawing.shape.closed, points: drawing.shape.points.length, area: String(drawing.getDrawn().getArea()), card: JSON.stringify(drawing.getCardAt()) };
			type("30", "8");
			result.after = describe(drawing);
			drawing.cancel();

			MapDrawing.start({ dataset: greenhouse });
			drawing = MapDrawing.current;
			type("30", "8");
			type("", "8");
			result.greenhouse = drawing.shape.closed;
			drawing.cancel();
		');

		$this->assertFalse($result['emptied']['closed'] ?? TRUE, 'une longueur vidée retire le tracé du jardin');
		$this->assertEquals(0, $result['emptied']['points'] ?? NULL, 'sans un point à l\'écran');
		$this->assertEquals('null', $result['emptied']['area'] ?? NULL, 'ni surface');
		$this->assertEquals($result['cardBefore'] ?? NULL, $result['emptied']['card'] ?? '', 'sa fiche reste au-dessus de sa place, où se retape la dimension');
		$this->assertTrue($result['after']['closed'] ?? FALSE, 'remise, elle le repose');
		$this->assertEquals($result['before']['center'] ?? NULL, $result['after']['center'] ?? [], 'à sa place');
		$this->assertEquals($result['before']['angle'] ?? NULL, $result['after']['angle'] ?? NULL, 'dans son orientation');
		$this->assertEquals([30, 8], $result['after']['dimensions'] ?? NULL, 'aux dimensions tapées');
		$this->assertTrue($result['greenhouse'] ?? FALSE, 'le tracé d\'un abri reste');

	}

	/**
	 * Mapbox annule le mousedown de son marqueur, pour qu'un clic n'y prenne pas le focus. Sur la fiche posée par
	 * MapDrawing.pose(), celui d'un champ ne lui parvient pas, et le clic y pose le curseur ; celui d'un bouton lui parvient
	 * encore. Aucun des deux ne remonte jusqu'à la carte. Le marqueur factice ajoute son écouteur comme celui de Mapbox, dans
	 * son constructeur.
	 */
	public function testAClickInACardFieldPutsTheCursorThere(): void {

		$result = $this->run(1512, '
			context.mapboxgl.Marker = function({ element }) {
				element.addEventListener("mousedown", e => e.preventDefault());
				return { setLngLat() { return this; }, addTo() { return this; } };
			};

			const listeners = [];
			const card = { classList: { add: () => {} }, addEventListener: (type, listener) => listeners.push({ type, listener }) };
			MapDrawing.prototype.pose.call({ map: {} }, card, {}, MapDrawing.CARD_EVENTS);

			// Les écouteurs d\'un même élément, dans l\'ordre de leur ajout, jusqu\'au premier qui arrête la suite
			const press = (target) => {
				const event = { target, prevented: false, bubbles: true, immediate: false, preventDefault() { this.prevented = true; }, stopPropagation() { this.bubbles = false; }, stopImmediatePropagation() { this.immediate = true; this.bubbles = false; } };
				for(const { type, listener } of listeners) {
					if(type === "mousedown") {
						listener(event);
						if(event.immediate) {
							break;
						}
					}
				}
				return { prevented: event.prevented, bubbles: event.bubbles };
			};

			result.field = press({ closest: selector => selector.includes("input") ? {} : null });
			result.button = press({ closest: () => null });
		');

		$this->assertFalse($result['field']['prevented'] ?? TRUE, 'le clic dans un champ de la fiche y pose le curseur');
		$this->assertFalse($result['field']['bubbles'] ?? TRUE, 'sans atteindre la carte');
		$this->assertTrue($result['button']['prevented'] ?? FALSE, 'celui d\'un bouton reste annulé par le marqueur');
		$this->assertFalse($result['button']['bubbles'] ?? TRUE, 'sans atteindre la carte non plus');

	}

}
?>
