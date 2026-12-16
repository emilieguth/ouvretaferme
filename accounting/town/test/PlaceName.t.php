<?php
namespace town;

/**
 * Le nom d'un lieu face à son bâtiment, comme dans la maquette du bourg : il se tient le pied sur son point, passe sur le
 * haut de son bâtiment et jamais sur son pied, du sol à mi-hauteur, quand toute autre étiquette évite le bâtiment entier
 * (`TownPlaces.getBuildings()`, `TownScene.createTag()`, `TownScene.getBuildingBoxes()`, `static/js/town.js`). Éprouvé sous
 * node sur le fichier servi, sur un bâtiment monté par le test.
 *
 * Lancement : dev/test package=town file=PlaceName
 */
class PlaceNameTest extends \Test {

	/**
	 * Le nom du dépôt, le pied sur son point au-dessus du toit, reste à l'aplomb de son point, sur le haut de son bâtiment
	 * que la vue plongeante monte à l'écran plus haut que le toit.
	 */
	public function testNameStandsOnTheTopOfItsBuilding(): void {

		$read = $this->spreadScript('
			const name = town.createTag([suppliers, element(), 0, 1], 0);
			town.tags = [name];
			town.spread(0);

			process.stdout.write(JSON.stringify({ lift: name.lift, placed: name.placed, at: [name.x, name.y], box: town.getScreenBox(buildings.suppliers, 400, 300) }));
		');

		$this->assertEquals(.5, $read['lift'], 'le nom d\'un lieu se tient le pied sur son point (mutant : le lift de sa création, 0)');
		$this->assertEquals(['x' => 200, 'y' => 200, 'width' => 80, 'height' => 140], $read['box'], 'le dépôt monte à l\'écran de 130 à 270 pixels, son toit à l\'aplomb de son point à 150');
		$this->assertTrue($read['placed'], 'le nom est posé');
		$this->assertEquals([200, 135 - 15], $read['at'], 'à l\'aplomb de son point, sur le haut de son bâtiment (mutant : le nom réserve toute la boite)');

	}

	/**
	 * Un point qui tombe sur le pied du bâtiment, du sol à mi-hauteur, ne fait pas descendre le nom dessus : il se pose à
	 * `BESIDE` pixels au-dessus de lui, sur le haut du bâtiment.
	 */
	public function testNameNeverCoversTheFootOfItsBuilding(): void {

		$read = $this->spreadScript('
			const name = town.createTag([suppliers, element(), 0, 1], 0);
			suppliers.position = [0, 3, 0];
			town.tags = [name];
			town.spread(0);

			process.stdout.write(JSON.stringify({ placed: name.placed, at: [name.x, name.y], foot: town.getScreenBox(TownPlaces.prototype.getBuildings.call(town.places)[0].foot, 400, 300) }));
		');

		$this->assertEquals(['x' => 200, 'y' => 225, 'width' => 80, 'height' => 90], $read['foot'], 'le pied du dépôt monte du sol à mi-hauteur, de 180 à 270 pixels');
		$this->assertTrue($read['placed'], 'le nom est posé');
		$this->assertEquals([200, 180 - 8 - 15], $read['at'], 'à 8 pixels au-dessus du pied, sur le haut de son bâtiment (mutant : le pied ignoré, le nom reste sur son point ; mutant : le bâtiment entier pour pied)');

	}

	/**
	 * Toutes les places qui touchent le dépôt prises, et celles des crans au-dessus de lui, le nom ne se rabat pas sur son
	 * pied, à `LABEL_GAP` pixels près : il passe à son montant seul.
	 */
	public function testNameShrinksRatherThanCoverTheFoot(): void {

		$read = $this->spreadScript('
			const name = town.createTag([suppliers, element(), 0, 1], 0);
			town.tags = [name];

			// Le haut, à hauteur de son point, et deux colonnes de part et d autre du dépôt, à hauteur de son pied
			town.addObstacles(() => [{ x: 200, y: 100, width: 400, height: 70 }, { x: 330, y: 195, width: 60, height: 90 }, { x: 70, y: 195, width: 60, height: 90 }]);
			town.spread(0);

			const foot = town.getScreenBox(TownPlaces.prototype.getBuildings.call(town.places)[0].foot, 400, 300);
			const covers = name.placed && Math.abs(name.x - foot.x) < (name.width + foot.width) / 2 + TownScene.LABEL_GAP && Math.abs(name.y - foot.y) < (name.height + foot.height) / 2 + TownScene.LABEL_GAP;

			process.stdout.write(JSON.stringify({ placed: name.placed, covers, shape: name.shape }));
		');

		$this->assertFalse($read['covers'], 'le nom ne se pose pas sur le pied du dépôt (mutant : le pied absent des obstacles)');
		$this->assertTrue($read['placed'], 'il est posé');
		$this->assertEquals('short', $read['shape'], 'en montant seul, faute de place pour le nom entier');

	}

	/**
	 * Toute autre étiquette évite le bâtiment entier : posée sur le haut du dépôt, elle s'en écarte.
	 */
	public function testOtherLabelAvoidsTheWholeBuilding(): void {

		$read = $this->spreadScript('
			const other = town.createTag([treasury, element(), .5, 1], 0);
			town.tags = [other];
			town.spread(0);

			const box = town.getScreenBox(buildings.suppliers, 400, 300);
			const covers = other.placed && Math.abs(other.x - box.x) < (other.width + box.width) / 2 && Math.abs(other.y - box.y) < (other.height + box.height) / 2;

			process.stdout.write(JSON.stringify({ lift: other.lift, placed: other.placed, covers }));
		');

		$this->assertEquals(.5, $read['lift'], 'une étiquette qui ne nomme pas un lieu garde le lift de sa création');
		$this->assertTrue($read['placed'], 'elle est posée');
		$this->assertFalse($read['covers'], 'ailleurs que sur le haut du dépôt (mutant : le bâtiment ne rend que son pied)');

	}

	/**
	 * Les ventes, nommées à côté de leur étal, n'ont pas de haut à céder à leur nom : leur pied est le bâtiment entier, que
	 * leur nom ne couvre pas plus qu'une autre étiquette. Les salaires, sans bâtiment, gardent leur nom centré sur son
	 * point. Le cochon ne change pas : sa boite entière, sans étiquette.
	 */
	public function testSalesStaffAndPigKeepTheirRule(): void {

		$read = $this->spreadScript('
			const entries = TownPlaces.prototype.getBuildings.call(town.places);
			const sales = entries.find(entry => entry.label === customers);
			const tag = town.createTag([customers, element(), 0, 1], 0);
			const salaries = town.createTag([staff, element(), 0, 1], 1);

			process.stdout.write(JSON.stringify({
				foot: sales.foot === sales.corners,
				beside: JSON.stringify(tag.beside) === JSON.stringify(sales.corners),
				above: tag.above,
				lift: tag.lift,
				salaries: [salaries.lift, salaries.place],
				boxes: town.getBuildingBoxes(400, 300).map(box => [box.height, (box.owner === null) ? "pig" : (box.owner === suppliers) ? "suppliers" : "customers", box.label === box.owner])
			}));
		');

		$this->assertTrue($read['foot'], 'le pied des ventes est leur bâtiment entier (mutant : le bas seul, comme les autres lieux)');
		$this->assertTrue($read['beside'], 'leur nom se tient à côté du bâtiment entier');
		$this->assertEquals(NULL, $read['above'], 'et pas au-dessus');
		$this->assertEquals(0, $read['lift'], 'à mi-hauteur, sans le lever des noms posés au-dessus de leur bâtiment');
		$this->assertEquals([0, TRUE], $read['salaries'], 'les salaires, un lieu sans bâtiment, gardent leur nom centré sur la hauteur de la maquette (mutant : tout nom de lieu le pied sur son point)');
		$this->assertEquals([[50, 'pig', FALSE], [90, 'suppliers', FALSE], [140, 'suppliers', TRUE], [70, 'customers', FALSE]], $read['boxes'], 'le cochon et les ventes rendent leur boite entière, que personne ne couvre ; le dépôt son pied, que personne ne couvre, et sa boite entière, que son nom seul couvre (mutant : le nom réserve toute la boite)');

	}

	/**
	 * Le pique-nique des salaires posé sur la place du nom du dépôt, le nom le quitte pour la première place qui touche
	 * encore son bâtiment, à sa droite, au bord de la table à `LABEL_GAP` pixels près.
	 */
	public function testNameKeepsOffTheTable(): void {

		$read = $this->spreadScript('
			const name = town.createTag([suppliers, element(), 0, 1], 0);
			town.tags = [name];
			table.push([[-4, 11.5, 0], [4, 11.5, 0], [-4, 14.5, 0], [4, 14.5, 0]]);
			town.spread(0);

			const box = town.getScreenBox(table[0], 400, 300);
			const covers = name.placed && Math.abs(name.x - box.x) < (name.width + box.width) / 2 + TownScene.LABEL_GAP - .5 && Math.abs(name.y - box.y) < (name.height + box.height) / 2 + TownScene.LABEL_GAP - .5;

			process.stdout.write(JSON.stringify({ box, placed: name.placed, covers, at: [name.x, name.y], shape: name.shape }));
		');

		$this->assertEquals(['x' => 200, 'y' => 120, 'width' => 80, 'height' => 30], $read['box'], 'la table couvre la place du nom, de 105 à 135 pixels');
		$this->assertTrue($read['placed'], 'le nom est posé');
		$this->assertFalse($read['covers'], 'hors de la table (mutant : la table absente de getProtectedBoxes())');
		$this->assertEquals([200 + 40 + 8 + 50, 225 - 45 - 15], $read['at'], 'à droite du pied de son bâtiment, sa première place libre qui le touche');
		$this->assertEquals('whole', $read['shape'], 'entier, la place lui suffisant');

	}

	/**
	 * Deux murs de part et d'autre du dépôt, qui ne laissent entre eux qu'un couloir à son aplomb : 100 pixels, le nom
	 * entier n'y tient pas et son montant seul s'y pose ; 40 pixels, le montant n'y tient plus et le point s'y pose ; 20
	 * pixels ou 8, le point passe sur les murs quand ce sont des bâtiments, et le nom se retire, revenu à sa forme entière, quand
	 * ce sont la fiche et la barre. Chaque forme se pose à sa place à elle, au-dessus de son point.
	 */
	public function testNameShrinksToItsFigureThenToADot(): void {

		$read = $this->spreadScript('
			const walls = [];
			town.addObstacles(() => walls);

			// Les murs sont des bâtiments, ou la fiche et la barre que le canevas pose (`overlays`)
			const corridor = (left, right, overlaid = false) => {
				walls.splice(0, walls.length, { x: left / 2, y: 150, width: left, height: 300 }, { x: (400 + right) / 2, y: 150, width: 400 - right, height: 300 });
				town.overlays = overlaid ? walls : [];
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				town.tags = [name];
				town.spread(0);
				const box = (table.length === 0) ? null : town.getScreenBox(table[0], 400, 300);
				const covers = (box !== null && Math.abs(name.x - box.x) < (name.width + box.width) / 2 && Math.abs(name.y - box.y) < (name.height + box.height) / 2);
				return { placed: name.placed, shown: name.label.visible, shape: name.shape, size: [name.width, name.height], at: [name.x, name.y], covers };
			};

			const read = { figure: corridor(150, 250), dot: corridor(180, 220), over: corridor(196, 204) };

			// Deux images de plus, au pas d un demi-fondu : le point posé sur les bâtiments y reste, entier
			town.spread(0, .5);
			town.spread(0, .5);
			read.fade = town.tags[0].fade;
			read.none = corridor(190, 210, true);

			// Le pique-nique sous le point : le point passe sur un bâtiment, jamais sur ce que la scène protège
			table.push([[-1, 12, 0], [1, 12, 0], [-1, 13.2, 0], [1, 13.2, 0]]);
			const guarded = corridor(190, 210);

			process.stdout.write(JSON.stringify({ ...read, guarded }));
		');

		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'shape' => 'short', 'size' => [60, 14], 'at' => [200, 135 - 7], 'covers' => FALSE], $read['figure'], 'son montant seul, 60 × 14 pixels, dans un couloir de 100 (mutant : une seule forme, le nom se retire)');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'shape' => 'point', 'size' => [12, 12], 'at' => [200, 135 - 6], 'covers' => FALSE], $read['dot'], 'un point de 12 pixels, dans un couloir de 40 (mutant : sans le point)');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'shape' => 'point', 'size' => [12, 12], 'at' => [200, 135 - 6], 'covers' => FALSE], $read['over'], 'dans un couloir de 8 entre deux bâtiments, plus étroit que lui, le point passe sur eux et se montre plutôt que de se retirer (mutant : le point ne passe pas ; mutant : son arrivée comptée contre les bâtiments)');
		$this->assertEquals(['placed' => TRUE, 'shown' => TRUE, 'shape' => 'point', 'covers' => FALSE], array_intersect_key($read['guarded'], ['placed' => 0, 'shown' => 0, 'shape' => 0, 'covers' => 0]), 'le point passe sur un bâtiment, pas sur la table (mutant : ce que la scène protège absent de covered)');
		$this->assertEquals(1, $read['fade'], 'et y reste montré, les bâtiments ne comptant pas contre son arrivée (mutant : l\'arrivée glissée comptée contre eux)');
		$this->assertEquals(['placed' => FALSE, 'shown' => FALSE, 'shape' => 'whole', 'size' => [100, 30], 'at' => [200, 120], 'covers' => FALSE], $read['none'], 'entre la fiche et la barre, rien ne passe : il se retire, à sa forme et à sa place entières');

	}

	/**
	 * Le couloir de 100 pixels, ouvert au-dessus de 70 pixels du haut du canevas : le nom entier n'y a de cran libre que deux
	 * crans au-dessus, à 76 pixels, au bord de sa portée de deux pas de cran. Au bureau, il l'y prend. Sur un téléphone, où
	 * la portée d'un lieu ne passe pas 20 % des 300 pixels du canevas (`getReach()`), il se pose plutôt en montant seul à sa
	 * place, contre son bâtiment.
	 */
	public function testNameStaysNearItsBuildingOnAPhone(): void {

		$read = $this->spreadScript('
			town.addObstacles(() => [{ x: 75, y: 185, width: 150, height: 230 }, { x: 325, y: 185, width: 150, height: 230 }]);

			const pose = phone => {
				town.phone = phone;
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				town.tags = [name];
				town.spread(0);
				return { placed: name.placed, shape: name.shape, at: [name.x, name.y] };
			};

			process.stdout.write(JSON.stringify({ desktop: pose(false), phone: pose(true) }));
		');

		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => [200, 120 - 76]], $read['desktop'], 'au bureau, entier, deux crans au-dessus de sa place');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'short', 'at' => [200, 135 - 7]], $read['phone'], 'sur un téléphone, son montant seul à sa place (mutant : la borne ignorée, il reste entier deux crans au-dessus)');

	}

	/**
	 * Un lieu à 0 € sans ligne de complément, dans le couloir de 100 pixels où le nom entier ne tient pas, se pose en point :
	 * son montant seul, « 0 € », ne dirait rien. Le même lieu avec un montant s'y pose en montant seul.
	 */
	public function testEmptyPlaceSkipsItsFigure(): void {

		$read = $this->spreadScript('
			town.addObstacles(() => [{ x: 75, y: 150, width: 150, height: 300 }, { x: 325, y: 150, width: 150, height: 300 }]);

			const shape = empty => {
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				name.empty = empty;
				town.tags = [name];
				town.spread(0);
				return [name.placed, name.label.visible, name.shape];
			};

			process.stdout.write(JSON.stringify({ empty: shape(true), amount: shape(false) }));
		');

		$this->assertEquals([TRUE, TRUE, 'point'], $read['empty'], 'à 0 €, le point plutôt que « 0 € » seul (mutant : la forme courte 0 € reste permise)');
		$this->assertEquals([TRUE, TRUE, 'short'], $read['amount'], 'avec un montant, son montant seul');

	}

	/**
	 * Le point posé sur les bâtiments d'un couloir trop étroit pour lui, qui s'efface (`leaving`), le fait en fondu : les
	 * bâtiments ne comptent pas plus contre la place qu'il quitte que contre celle où il arrive. La table posée sur cette
	 * place, il s'en efface d'un coup, et revient à sa nouvelle place dans la même image.
	 */
	public function testDotOverBuildingsFadesOut(): void {

		$read = $this->spreadScript('
			const walls = [{ x: 98, y: 150, width: 196, height: 300 }, { x: 302, y: 150, width: 196, height: 300 }];
			town.addObstacles(() => walls);

			const name = town.createTag([suppliers, element(), 0, 1], 0);
			town.tags = [name];
			town.spread(0);
			const shown = [name.shape, name.passing, name.fade];

			// Une image d avant l a fait partir, que la suivante ne contredit pas
			name.leaving = true;
			town.spread(0, .5);
			const fading = [name.leaving, name.fade];

			name.leaving = true;
			name.fade = 1;
			table.push([[-1, 12, 0], [1, 12, 0], [-1, 13.2, 0], [1, 13.2, 0]]);
			town.spread(0, .5);

			process.stdout.write(JSON.stringify({ shown, fading, guarded: [name.shownX === name.offsetX && name.shownY === name.offsetY, name.leaving, name.fade] }));
		');

		$this->assertEquals(['point', TRUE, 1], $read['shown'], 'le point passe sur les bâtiments et se montre');
		$this->assertEquals([TRUE, .5], $read['fading'], 'il s\'efface en fondu, d\'un demi-pas, sans revenir (mutant : les bâtiments comptés contre la place qu\'il quitte, il s\'efface d\'un coup et revient)');
		$this->assertEquals([TRUE, FALSE, .5], $read['guarded'], 'la table sur sa place, il la quitte d\'un coup et revient à sa nouvelle place, d\'un demi-pas');

	}

	/**
	 * La pastille du solde que la plaque du 1er janvier écarte de sa place se pose contre la plaque, à sa droite, et non au
	 * premier cran libre de sa portée.
	 */
	public function testBalanceStandsAgainstTheOpeningPlate(): void {

		$read = $this->spreadScript('
			const plate = { x: 200, y: 96, width: 60, height: 20 };
			town.getOpeningBox = () => plate;
			town.addObstacles(() => [plate]);

			const balance = town.createTag([treasury, element(), .5, 1], 0);
			town.tags = [balance];
			town.spread(0);

			process.stdout.write(JSON.stringify({ repeats: balance.repeats, placed: balance.placed, at: [balance.x, balance.y] }));
		');

		$this->assertTrue($read['repeats'], 'la trésorerie porte la pastille du solde');
		$this->assertTrue($read['placed'], 'elle est posée');
		$this->assertEquals([200 + 30 + 8 + 50, 96 - 10 - 15], $read['at'], 'à droite de la plaque, contre elle (mutant : la plaque n\'est pas son objet, elle prend un cran)');

	}

	/**
	 * Le nom de l'État se tient sous la préfecture, à `BESIDE` pixels de son bas et centré sur elle, et non sur son toit :
	 * la préfecture se dresse contre le champ, que son nom couvrait (décidé le 2026-10-31).
	 */
	public function testStateNameStandsUnderItsBuilding(): void {

		$read = $this->spreadScript($this->stateScript('null').'
			town.tags = [name];
			town.spread(0);

			process.stdout.write(JSON.stringify({ placed: name.placed, at: [name.x, name.y], box: Object.fromEntries(Object.entries(town.getScreenBox(prefecture, 400, 300)).map(([key, value]) => [key, Math.round(value)])) }));
		');

		$this->assertEquals(['x' => 200, 'y' => 170, 'width' => 60, 'height' => 90], $read['box'], 'la préfecture monte à l\'écran de 125 à 215 pixels');
		$this->assertTrue($read['placed'], 'le nom est posé');
		$this->assertEquals([200, 215 + 8 + 15], $read['at'], 'sous la préfecture, à 8 pixels de son bas (mutant : le dessous ignoré, le nom reste sur son point)');

	}

	/**
	 * Le tas de pièces du parvis posé sous la préfecture, le nom de l'État ne le couvre pas, et ne remonte pas pour autant
	 * sur la préfecture.
	 */
	public function testStateNameAvoidsItsPileAndItsBuilding(): void {

		$read = $this->spreadScript($this->stateScript('TownScene.getBox(-3, 3, -5, 0, .1)').'
			town.tags = [name];
			town.spread(0);

			const overlaps = box => name.placed && Math.abs(name.x - box.x) < (name.width + box.width) / 2 && Math.abs(name.y - box.y) < (name.height + box.height) / 2;

			process.stdout.write(JSON.stringify({ placed: name.placed, pile: overlaps(town.getScreenBox(pile, 400, 300)), prefecture: overlaps(town.getScreenBox(prefecture, 400, 300)) }));
		');

		$this->assertTrue($read['placed'], 'le nom est posé');
		$this->assertFalse($read['pile'], 'ailleurs que sur le tas du parvis (mutant : le tas absent de ce que le nom évite)');
		$this->assertFalse($read['prefecture'], 'ni sur la préfecture');

	}

	/**
	 * La préfecture rend sa boite entière, sans étiquette, comme les ventes : son nom, qui se tient dessous, ne couvre
	 * aucune partie d'elle, pas même le haut que les autres lieux cèdent à leur nom.
	 */
	public function testStateBuildingIsWholeForItsName(): void {

		$read = $this->spreadScript($this->stateScript('null').'
			process.stdout.write(JSON.stringify(town.getBuildingBoxes(400, 300).map(box => [box.height, (box.owner === state) ? "state" : "pig", box.label === box.owner])));
		');

		$this->assertEquals([[50, 'pig', FALSE], [90, 'state', FALSE]], $read, 'le cochon et la préfecture, entière, que personne ne couvre (mutant : son pied du sol à mi-hauteur et son haut cédé à son nom)');

	}

	/**
	 * Ce que la scène protège, dans l'ordre : la table, chacun de ses convives, la place de l'étiquette de chaque tas du
	 * quai au-dessus de lui, sans le tas, marquée pour que ces étiquettes ne la lisent pas, le tas du stock et le champ
	 * dessiné. L'étiquette d'un tas pas encore mesurée n'a pas de place.
	 */
	public function testProtectedBoxes(): void {

		$read = $this->spreadScript('
			table.push(TownScene.getBox(-1, 1, 0, 0, 1));
			guests.push(TownScene.getBox(-.5, .5, 0, 0, 1));
			town.pileTags = [{ pile: { box: TownScene.getBox(-2, 2, 0, 0, 2) }, width: 50, height: 6 }, { pile: { box: TownScene.getBox(-2, 2, 0, 0, 2) }, width: 0, height: 0 }];
			town.stock = { getCorners: () => TownScene.getBox(-3, 3, 0, 0, 3) };
			town.drawnCorners = TownScene.getBox(-4, 4, 0, 0, 0);

			process.stdout.write(JSON.stringify(town.getProtectedBoxes(400, 300).map(box => [Math.round(box.width), Math.round(box.height), box.pile, box.guarded])));
		');

		$this->assertEquals([[20, 10, FALSE, TRUE], [10, 10, FALSE, TRUE], [50, 4 + 6, TRUE, TRUE], [60, 30, FALSE, TRUE], [80, 0, FALSE, TRUE]], $read, 'la table, son convive, la place de l\'étiquette du tas mesurée, sans le tas ni celle qui ne l\'est pas, le stock, le champ dessiné, tous gardés (mutant : chacun retiré tour à tour ; mutant : le tas avec la place de son étiquette)');

	}

	/**
	 * Une bulle évite le cochon et ce que la scène protège, tel que la pose des étiquettes de la même image l'a lu, pas les
	 * bâtiments, par-dessus lesquels elle voyage.
	 */
	public function testBubbleBoxes(): void {

		$read = $this->spreadScript('
			table.push(TownScene.getBox(-1, 1, 0, 0, 1));
			town.getPlateBoxes = () => [];
			town.spread(0);

			process.stdout.write(JSON.stringify(town.getBubbleBoxes(400, 300, [{ x: 0, y: 0, width: 1, height: 1 }]).map(box => box.width)));
		');

		$this->assertEquals([1, 40, 20], $read, 'l\'étiquette posée, le cochon et la table, sans le dépôt (mutant : sans le cochon ; mutant : sans ce que la scène protège)');

	}

	/**
	 * Un tas du quai au-dessus du dépôt, son pied 10 pixels dans la place du nom : le nom reste entier à sa place, sur
	 * le pied du tas. Le même tas 30 pixels plus bas, la place de son étiquette tombe sur le nom, qui la quitte et ne la
	 * couvre pas.
	 */
	public function testNameCoversTheFootOfAPileNotItsFamily(): void {

		$read = $this->spreadScript('
			const pileTag = { pile: { box: [[-2, 13.5, 0], [2, 13.5, 0], [-2, 16, 0], [2, 16, 0]] }, element: { firstChild: { textContent: "famille" }, children: [], offsetWidth: 50, offsetHeight: 6 }, width: 50, height: 6 };
			town.pileTags = [pileTag];
			town.spreadPiles = () => [];

			const spread = () => {
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				town.tags = [name];
				town.spread(0);
				const box = town.getPileNameBox(pileTag, 400, 300);
				const covers = name.placed && Math.abs(name.x - box.x) < (name.width + box.width) / 2 + TownScene.LABEL_GAP - .5 && Math.abs(name.y - box.y) < (name.height + box.height) / 2 + TownScene.LABEL_GAP - .5;
				return { placed: name.placed, at: [name.x, name.y], shape: name.shape, covers, pile: town.getPileBox(pileTag, 400, 300) };
			};

			const foot = spread();
			pileTag.pile.box = pileTag.pile.box.map(([x, y, z]) => [x, y - 3, z]);
			const family = spread();

			process.stdout.write(JSON.stringify({ foot, family }));
		');

		$this->assertEquals(['x' => 200, 'y' => 97.5, 'width' => 50, 'height' => 35], $read['foot']['pile'], 'le tas, de 90 à 115 pixels, et la place de son étiquette, de 80 à 90');
		$this->assertTrue($read['foot']['placed'], 'le nom est posé');
		$this->assertEquals([200, 120], $read['foot']['at'], 'à sa place, sur les 10 pixels du pied du tas (mutant : le tas entier compté en obstacle)');
		$this->assertEquals('whole', $read['foot']['shape'], 'entier');
		$this->assertTrue($read['family']['placed'], 'plus bas, le nom est posé');
		$this->assertFalse($read['family']['covers'], 'hors de la place de l\'étiquette du tas (mutant : aucune place gardée)');

	}

	/**
	 * Une bulle évite le tas du quai entier avec la place de son étiquette, et cette place ne compte pas à part : ses bords
	 * offriraient à la bulle des places sur les flancs du tas.
	 */
	public function testBubbleBoxesKeepTheWholePile(): void {

		$read = $this->spreadScript('
			town.pileTags = [{ pile: { box: TownScene.getBox(-2, 2, 0, 0, 2) }, element: { firstChild: { textContent: "famille" }, children: [], offsetWidth: 50, offsetHeight: 6 }, width: 50, height: 6 }];
			town.spreadPiles = () => [];
			town.getPlateBoxes = () => [];
			town.spread(0);

			process.stdout.write(JSON.stringify(town.getBubbleBoxes(400, 300, []).map(box => [Math.round(box.width), Math.round(box.height)])));
		');

		$this->assertEquals([[40, 50], [50, 20 + 4 + 6]], $read, 'le cochon, puis le tas entier avec la place de son étiquette, qui ne compte pas à part (mutant : sans le tas entier, ou la place en plus)');

	}

	/**
	 * Le haut et les deux colonnes de `testNameShrinksRatherThanCoverTheFoot()`, qui ne laissent au nom entier aucune place
	 * libre. Quand ce sont les bâtiments d'un autre lieu, en vue d'ensemble, le nom passe sur eux et reste entier à sa place ;
	 * dans la vue de départ, il passe à son montant seul. Quand ce sont des plaques, il passe à son montant seul en vue
	 * d'ensemble aussi, sans se poser sur le pied de son bâtiment, qui lui laisserait pourtant un cran entier, et de même
	 * quand ce sont des places que la scène protège.
	 */
	public function testNameCrossesANeighbourInTheOverview(): void {

		$read = $this->spreadScript('
			const walls = [{ x: 200, y: 100, width: 400, height: 70 }, { x: 330, y: 195, width: 60, height: 90 }, { x: 70, y: 195, width: 60, height: 90 }];
			const neighbour = { owner: customers, building: true };
			let boxes = [];
			town.addObstacles(() => boxes);

			const pose = (held, kind) => {
				boxes = walls.map(wall => ({ ...wall, ...kind }));
				town.held = held;
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				town.tags = [name];
				town.spread(0);
				const foot = town.getScreenBox(TownPlaces.prototype.getBuildings.call(town.places)[0].foot, 400, 300);
				const covers = name.placed && Math.abs(name.x - foot.x) < (name.width + foot.width) / 2 + TownScene.LABEL_GAP && Math.abs(name.y - foot.y) < (name.height + foot.height) / 2 + TownScene.LABEL_GAP;
				return { placed: name.placed, shape: name.shape, at: [name.x, name.y], size: [name.width, name.height], passing: name.passing, covers };
			};

			process.stdout.write(JSON.stringify({ overview: pose("overview", neighbour), start: pose("start", neighbour), plates: pose("overview", {}), guarded: pose("overview", { guarded: true }) }));
		');

		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => [200, 120], 'size' => [100, 30], 'passing' => TRUE, 'covers' => FALSE], $read['overview'], 'en vue d\'ensemble, entier à sa place, sur les bâtiments voisins (mutant : sans la seconde passe des noms)');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'short', 'covers' => FALSE], array_intersect_key($read['start'], ['placed' => 0, 'shape' => 0, 'covers' => 0]), 'dans la vue de départ, son montant seul (mutant : la vue d\'ensemble non lue, le nom passe partout)');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'short', 'at' => [200, 150], 'size' => [60, 14], 'passing' => FALSE, 'covers' => FALSE], $read['plates'], 'sur des plaques, son montant seul, à la place et à la taille de sa première pose, hors de son pied (mutant : ce qui n\'est pas un bâtiment absent de ce qu\'il ne couvre pas ; mutant : son pied absent ; mutant : la première pose non rendue après un passage sans place)');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'short', 'at' => [200, 150], 'size' => [60, 14], 'passing' => FALSE, 'covers' => FALSE], $read['guarded'], 'sur ce que la scène protège, son montant seul, comme sur des plaques (mutant : ce qui est protégé absent de ce qu\'il ne couvre pas)');

	}

	/**
	 * En vue d'ensemble, le bâtiment d'un autre lieu couvre tout le canevas, et trois plaques, en haut, à droite et en bas,
	 * ne laissent au nom entier du dépôt que sa place et ses abords à gauche. Le dépôt n'a d'abord que son point, et les
	 * salaires, nommés ensuite, le leur, sur la place du nom entier : leur nom, entier ou en montant seul, tombe sur une
	 * plaque partout dans sa portée. Le nom qui passe se pose après eux : entier, glissé à gauche de sa place, il laisse le
	 * point des salaires où il était.
	 */
	public function testNameCrossingLeavesAPointInPlace(): void {

		$read = $this->spreadScript('
			const plates = [{ x: 200, y: 46, width: 400, height: 100 }, { x: 331, y: 150, width: 138, height: 300 }, { x: 200, y: 222, width: 400, height: 156 }];
			town.addObstacles(() => [{ x: 200, y: 150, width: 400, height: 300, owner: customers, building: true }, ...plates]);
			town.held = "overview";
			staff.position = [4, 13.8, 0];

			const name = town.createTag([suppliers, element(), 0, 1], 0);
			const salaries = town.createTag([staff, element(), 0, 1], 1);
			town.tags = [name, salaries];
			town.spread(0);

			process.stdout.write(JSON.stringify({ name: [name.placed, name.shape, name.x, name.y], salaries: [salaries.placed, salaries.shape, salaries.x, salaries.y] }));
		');

		$this->assertEquals([TRUE, 'point', 240, 112], $read['salaries'], 'les salaires gardent leur point, à leur place (mutant : le nom passe dès sa première pose et le chasse d\'un cran)');
		$this->assertEquals([TRUE, 'whole', 150, 120], $read['name'], 'le dépôt entier, glissé d\'une demi-largeur à gauche de sa place');

	}

	/**
	 * Le tas du quai de `testNameCoversTheFootOfAPileNotItsFamily()`, la place de son étiquette sur celle du nom. En vue
	 * d'ensemble, le quai qui la montre la garde, et le nom la quitte. Le quai qui la retire de lui-même, son point hors du
	 * canevas, ne la garde pas contre le nom d'un lieu qui passe : entouré des bâtiments de `testNameCrossesANeighbourInTheOverview()`,
	 * le nom reste entier à sa place, sur elle.
	 */
	public function testOverviewKeepsOnlyTheShownFamilies(): void {

		$read = $this->spreadScript($this->familyScript().'
			process.stdout.write(JSON.stringify({ shown: pose(0, false), crossing: pose(25, true) }));
		');

		$this->assertTrue($read['shown']['family'], 'le quai montre la famille dont le point est dans le canevas');
		$this->assertTrue($read['shown']['placed'], 'le nom est posé');
		$this->assertFalse($read['shown']['covers'], 'hors de la place de la famille montrée (mutant : aucune place gardée)');
		$this->assertFalse($read['crossing']['family'], 'le quai retire la famille dont le point sort du canevas');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => [200, 120], 'passing' => TRUE], array_intersect_key($read['crossing'], ['placed' => 0, 'shape' => 0, 'at' => 0, 'passing' => 0]), 'le nom qui passe, entier à sa place, sur celle de la famille retirée (mutant : le filtre inversé ; mutant : toute place gardée, comme hors de la vue d\'ensemble)');

	}

	/**
	 * Le même tas, sans bâtiment autour : le nom tient entier dès sa première pose, hors de la place de la famille. Quand le
	 * quai retire la famille, il ne bouge pas : la place qu'elle laisse ne sert qu'au nom d'un lieu qui passe.
	 */
	public function testFirstPassLabelStaysWhenAFamilyIsWithdrawn(): void {

		$read = $this->spreadScript($this->familyScript().'
			process.stdout.write(JSON.stringify({ shown: pose(0, false), withdrawn: pose(25, false) }));
		');

		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'passing' => FALSE, 'covers' => FALSE, 'family' => TRUE], array_intersect_key($read['shown'], ['placed' => 0, 'shape' => 0, 'passing' => 0, 'covers' => 0, 'family' => 0]), 'la famille montrée, le nom entier hors de sa place');
		$this->assertFalse($read['withdrawn']['family'], 'le quai retire la famille dont le point sort du canevas');
		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => $read['shown']['at'], 'passing' => FALSE], array_intersect_key($read['withdrawn'], ['placed' => 0, 'shape' => 0, 'at' => 0, 'passing' => 0]), 'la famille retirée, le nom posé sans passer reste où il était (mutant : la place libérée offerte à la première passe)');

	}

	/**
	 * Le même tas, sans bâtiment autour, dans quatre plaques qui ne laissent au nom entier que sa place, sur celle de la
	 * famille. Retirée par le quai, elle la laisse au nom de la seconde passe, qui s'y pose sans passer sur un bâtiment, et
	 * reste montré au fil des images : son fondu se tient contre les obstacles de sa pose, sans la place de la famille.
	 */
	public function testCrossingNameStaysShownOnAWithdrawnFamily(): void {

		$read = $this->spreadScript($this->familyScript().'
			const plates = [{ x: 200, y: 48, width: 400, height: 96 }, { x: 200, y: 222, width: 400, height: 156 }, { x: 70.5, y: 120, width: 141, height: 48 }, { x: 329.5, y: 120, width: 141, height: 48 }];
			town.addObstacles(() => plates);

			const posed = pose(25, false);
			const name = town.tags[0];
			Array.from({ length: 30 }).forEach(() => town.spread(.1));

			process.stdout.write(JSON.stringify({ posed, visible: name.label.visible }));
		');

		$this->assertEquals(['placed' => TRUE, 'shape' => 'whole', 'at' => [200, 120], 'passing' => FALSE, 'family' => FALSE], array_intersect_key($read['posed'], ['placed' => 0, 'shape' => 0, 'at' => 0, 'passing' => 0, 'family' => 0]), 'la famille retirée, le nom de la seconde passe entier à sa place, sans passer sur un bâtiment');
		$this->assertTrue($read['visible'], 'le nom reste montré après trente images (mutant : son fondu contre la place de la famille retirée)');

	}

	/**
	 * Le début des trois tests des familles : `pose(x, walled)` pose le nom du dépôt en vue d'ensemble, avec un tas dont le
	 * point est à `x` mètres (0 dans le canevas, 25 hors de lui), entouré ou non des bâtiments d'un autre lieu.
	 */
	private function familyScript(): string {

		return '
			town.held = "overview";
			town.foldedYield = 1;

			const walls = [{ x: 200, y: 100, width: 400, height: 70 }, { x: 330, y: 195, width: 60, height: 90 }, { x: 70, y: 195, width: 60, height: 90 }].map(wall => ({ ...wall, owner: customers, building: true }));
			let boxes = [];
			town.addObstacles(() => boxes);

			const pose = (x, walled) => {
				boxes = walled ? walls : [];
				const pileTag = {
					label: { getWorldPosition: () => ({ project: () => project([x, 13, 0]) }), visible: true, center: { set() {} } },
					element: { firstChild: { textContent: "famille" }, children: [], offsetWidth: 50, offsetHeight: 6, style: {}, classList: { toggle() {} } },
					pile: { box: [[-2, 10.5, 0], [2, 10.5, 0], [-2, 13, 0], [2, 13, 0]], weight: 1, name: "famille", shortName: "fam." },
					scaled: true, folded: false, fullWidth: 0, reshaped: false, measured: null, width: 0, height: 0, pointX: 0, pointY: 0
				};
				town.pileTags = [pileTag];
				// Un seul tas prend la plus grande échelle, que spreadPiles() écrit : elle ne change pas d une pose à l autre
				town.familyScale = TownScene.FAMILY_CEILING;
				const name = town.createTag([suppliers, element(), 0, 1], 0);
				town.tags = [name];
				town.spread(0);
				const box = town.getPileNameBox(pileTag, 400, 300);
				const covers = name.placed && Math.abs(name.x - box.x) < (name.width + box.width) / 2 + TownScene.LABEL_GAP - .5 && Math.abs(name.y - box.y) < (name.height + box.height) / 2 + TownScene.LABEL_GAP - .5;
				return { placed: name.placed, shape: name.shape, at: [name.x, name.y], passing: name.passing, covers, family: pileTag.label.visible };
			};
		';

	}

	/**
	 * Le début commun : `TownScene` et `TownPlaces` chargés, un canevas de 400 × 300 pixels vu en plongée, où un point du
	 * plateau `(x, y, z)` tombe à `(200 + 10x, 250 - 10y + 5z)` pixels, et `town`, une scène qui porte le dépôt, de 8 m de
	 * côté et 10 m de haut, centré à l'origine, les ventes, le cochon au fond, et `element()`, une étiquette de 100 × 30
	 * pixels. Le nom du dépôt a son point à 1,5 m au-dessus du toit, celui de la trésorerie aussi, `position` le déplaçant.
	 */
	private function spreadScript(string $script): array {

		return $this->node('
			const { readFileSync } = require("node:fs");

			const directory = '.json_encode(LIME_DIRECTORY).';
			const document = { addEventListener() {} };
			const { TownScene, TownPlaces } = new Function("document", ["town", "townVehicles", "townCurves", "townBubbles", "townSky"].map(file => readFileSync(directory + "/accounting/town/static/js/" + file + ".js", "utf8")).join("") + "; return { TownScene, TownPlaces };")(document);

			const project = ([x, y, z]) => ({ x: -1 + (200 + 10 * x) / 200, y: 1 - (250 - 10 * y + 5 * z) / 150, z: .5 });
			const tagPoint = { set: (x, y, z) => ({ project: () => project([x, y, z]) }) };

			const label = position => {
				const entry = { position, visible: true, center: { set() {} } };
				entry.getWorldPosition = () => ({ project: () => project(entry.position) });
				return entry;
			};
			const [suppliers, customers, staff, treasury] = [label([0, 11.5, 0]), label([12, 8, 0]), label([-12, 5.5, 0]), label([0, 11.5, 0])];

			// Le nom sur 80 × 16 pixels, le montant sur 40 × 12 : entière, l étiquette mesure 100 × 30, courte 60 × 14
			const element = (offsetWidth = 100) => {
				const [name, figure] = [{ textContent: "lieu", offsetWidth: offsetWidth - 20, offsetHeight: 16, offsetLeft: 0, offsetTop: 0 }, { textContent: "0 €", offsetWidth: 40, offsetHeight: 12, offsetLeft: 0, offsetTop: 0 }];
				return { firstChild: name, lastChild: figure, children: [name, figure], querySelector: () => figure, offsetWidth, offsetHeight: 30, style: {}, classList: { toggle() {} } };
			};

			const buildings = { suppliers: TownScene.getBox(-4, 4, -4, 4, 10), pig: TownScene.getBox(-17, -13, -12, -8, 3) };

			// Le pique-nique des salaires, que le test pose où il veut : la table (`TownDecor.getTableCorners()`) et ses convives
			// (`TownPeople.getGuestCorners()`)
			const [table, guests] = [[], []];

			const town = Object.assign(Object.create(TownScene.prototype), {
				tags: [], obstacleSources: [], pileTags: [], tagPoint, familyScale: 1, bubbles: { tags: [] }, outline: null, starLabel: null, closingTag: null, closingCard: null, flightCover: null, phone: false,
				labels: { getSize: () => ({ width: 400, height: 300 }), domElement: { style: { setProperty() {} } } },
				camera: { updateMatrixWorld() {} },
				decor: { getLetterBoxes: () => [], getSignCorners: () => [], getTableCorners: () => table },
				people: { getGuestCorners: () => guests },
				stock: null, drawnCorners: null, overlays: [],
				places: Object.assign(Object.create(TownPlaces.prototype), { places: {
					suppliers: { label: suppliers, at: [0, 0], height: 10, radius: 4 },
					customers: { label: customers, at: [12, 0], height: 5, radius: 2 },
					staff: { label: staff, at: [-12, 0], height: 0, radius: 0 }
				} }),
				pig: { label: null, bounds: buildings.pig, getBuilding: () => ({ label: null, corners: buildings.pig }) },
				curve: { label: {} },
				treasuryCurve: { label: treasury, openingPlates: [] }
			});

			town.addObstacles((width, height) => town.getBuildingBoxes(width, height));
			town.addObstacles((width, height) => town.getProtectedBoxes(width, height));
		'.$script);

	}

	/**
	 * La préfecture à la place du dépôt, de 6 m de côté et 6 m de haut, centrée 10 m au fond pour que son dessous tienne
	 * dans le canevas, son nom `name`, et `pile`, le tas de pièces de son parvis, que `$pile` construit, ou null.
	 */
	private function stateScript(string $pile): string {

		return '
			const prefecture = TownScene.getBox(-3, 3, -13, -7, 6);
			const pile = '.$pile.';
			const state = label([0, 7.5, -10]);

			town.places.places = { state: { label: state, at: [0, -10], height: 6, radius: 3 } };
			town.coins = { getPileCorners: place => (place === TownPlaces.STATE) ? pile : null };

			const name = town.createTag([state, element(), 0, 1], 0);
		';

	}

	// Lance `$script` sous node et rend ce qu'il émet
	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le nom des lieux face à leur bâtiment');

	}

}
