// Le résultat de la charge, et les courbes du résultat et de la trésorerie dans la scène. Seul `TownScene` les construit,
// au montage : aucune classe n'y est lue au chargement, l'ordre des scripts ne leur importe pas.

/**
 * Le résultat de la charge, lu dans le temps de la scène : les produits et les charges de chaque mois, leur cumul à chaque
 * instant, et le détail d'un mois pour sa fiche. `lastDay` ne vient que d'un exercice clos : ses lignes sont déjà dans le
 * dernier mois, elles en détaillent une part et ne s'ajoutent à rien.
 */
class TownResult {

	constructor({ income, expense, lastDay = null }, monthLength) {

		this.incomes = income;
		this.expenses = expense;
		this.lastDay = lastDay;

		this.monthLength = monthLength;
		this.months = income.length;

		let result = 0;

		this.results = income.map((value, month) => result = TownResult.cents(result + value - expense[month]));

	}

	// Une différence ou une somme de montants, ramenée au centime : 0,70 € moins 0,20 € font un flottant juste sous 0,50 €,
	// qui s'écrirait 0 € quand le cumul du même mois s'écrit 1 €
	static cents(value) {
		return Math.round(value * 100) / 100;
	}

	// Un montant en centimes entiers
	static getCents(value) {
		return Math.round(value * 100);
	}

	/**
	 * Ce que les lignes `lines` du dernier jour changent ensemble au résultat, à l'euro, compté en centimes entiers : un
	 * total de 479,50 € que la somme des flottants rendrait 479,4999… s'écrit 480 €. La carte du dernier jour, son panneau
	 * et les fiches de ses classes lisent ce seul total, pour que les montants de l'une refassent celui des autres.
	 */
	static getTotal(lines) {
		return Math.round(lines.reduce((total, { effect }) => total + TownResult.getCents(effect), 0) / 100) || 0;
	}

	start(month) {
		return (month === 0) ? 0 : this.results[month - 1];
	}

	// Le résultat où la lecture mène le mois `month` à sa fin : celle d'un exercice clos s'arrête avant le dernier jour, que la
	// clôture joue ensuite
	end(month) {
		return (month === this.months - 1) ? this.getBeforeLastDay() : this.results[month];
	}

	/**
	 * Le résultat depuis le début de l'exercice à l'instant `time` de l'année, au rythme du mois, puis à la part `closing` de
	 * la clôture, de 0 à 1, où il va du résultat d'avant le dernier jour à celui de l'exercice. Le mois est complet dès
	 * l'instant d'arrêt : l'étiquette de la courbe y dit la ligne « À la fin du mois » de sa fiche.
	 */
	resultAt(time, closing = 0) {

		if(closing > 0) {
			const before = this.getBeforeLastDay();
			return TownResult.cents(before + (this.results[this.months - 1] - before) * closing);
		}

		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));
		const part = time / this.monthLength - month;

		if(TownFlows.isComplete(part, this.monthLength)) {
			return this.end(month);
		}

		return TownResult.cents(this.start(month) + (this.end(month) - this.start(month)) * part);

	}

	month(month) {

		return {
			income: this.incomes[month],
			expense: this.expenses[month],
			result: TownResult.cents(this.incomes[month] - this.expenses[month]),
			before: this.start(month),
			after: this.results[month]
		};

	}

	// Ce que chaque classe du dernier jour fait au résultat : un crédit l'augmente, un débit le diminue
	getLastDay() {
		return (this.lastDay ?? []).map(({ class: number, debit, credit }) => ({ class: number, effect: TownResult.cents(credit - debit) }));
	}

	// La part du dernier jour dans les produits et dans les charges du dernier mois
	getLastDayShare() {

		const sum = (digit, sign) => this.getLastDay().reduce((total, { class: number, effect }) => total + (number.startsWith(digit) ? sign * effect : 0), 0);

		return { income: TownResult.cents(sum('7', 1)), expense: TownResult.cents(sum('6', -1)) };

	}

	getLastDayTotal() {
		return TownResult.getTotal(this.getLastDay());
	}

	/**
	 * Le résultat de l'exercice sans les écritures de son dernier jour, qui ne touchent que des produits et des charges. Il
	 * s'en retire le total à l'euro de ces écritures (`getLastDayTotal()`), et non leur somme au centime : le résultat
	 * d'avant, le total du dernier jour et le résultat de l'exercice, chacun écrit à l'euro, se refont ainsi sans écart,
	 * le résultat d'avant restant à moins d'un euro de sa valeur.
	 */
	getBeforeLastDay() {
		return TownResult.cents(this.results[this.months - 1] - this.getLastDayTotal());
	}

	// L'exercice entier, pour la clôture
	getClosing() {

		const sum = amounts => TownResult.cents(amounts.reduce((total, amount) => total + amount, 0));

		return { income: sum(this.incomes), expense: sum(this.expenses), result: this.results[this.months - 1] };

	}

}

/**
 * Le résultat dans la scène, à l'est du plateau : sur un socle, les produits et les charges de chaque mois en deux volumes
 * côte à côte, et le résultat cumulé en ruban, au-dessus ou en dessous de sa ligne de zéro. Tout s'y lit à la même
 * échelle. Seul ce que l'instant montré a atteint se voit : le mois en cours grandit avec lui, et le ruban s'arrête à sa
 * tête, que suit l'étiquette.
 */
class TownResultCurve {

	// Du nord au sud : où commence le premier mois, et le pas d'un mois, resserré quand l'exercice en compte plus de douze
	static NORTH = -58;
	static STEP = 9.6;
	static LENGTH = 115.2;

	// D'ouest en est : les produits, les charges, le ruban, puis les deux bords du socle, qui déborde de MARGIN au nord et au sud.
	// Le tout se décale vers l'est pour que le bord ouest du socle soit à AWAY du bord est du plateau, avec un plan ou sans,
	// comme les socles des lieux (POS-66)
	static INCOME = 88.6;
	static EXPENSE = 92.8;
	static RIBBON = 100;
	static BASE = [85, 105];
	static MARGIN = 6;
	static AWAY = { planned: 12, drawn: 21 };

	// Ce que la clôture d'un exercice clos ajoute au sud du dernier mois, en mètres, comme au POC (GRA-66)
	static CLOSING = 7;

	// Le pied de la carte des écritures du dernier jour, en mètres depuis le ruban, le socle et la fin du dernier mois : à
	// l'angle de la clôture, côté ouest, comme au POC (`bilan.angle`)
	static CARD = [-14, 6, 6];

	// La ligne de zéro du ruban, en mètres au-dessus du socle, et ce que mesure le plus grand montant de l'exercice
	static ZERO = 8.2;
	static HEIGHT = 12;

	// La largeur et la profondeur d'un volume, l'épaisseur du ruban et de sa ligne de zéro
	static BAR = [3.2, 3.6];
	static THICKNESS = 1.6;
	static LINE = .3;

	// L'écart entre la tête du ruban et le centre de l'étiquette, en mètres de la scène
	static LABEL = 3;

	// Les plaques, à la maquette (`bilan.js`) : celles des mois, à MONTHS à l'est du ruban, le titre sur son piquet, au nord du
	// premier mois, et « 0 € » au nord de la ligne de zéro, en mètres depuis le ruban et le début du premier mois
	static MONTHS = 4;
	static TITLE = { x: -10.4, z: -9, height: 15 };
	static ZERO_PLATE = { x: 1.5, z: -4, height: 2.4 };

	// Ce que chaque plaque de la frise grandit au plus quand la caméra recule (`TownScene.growPlates()`), les plafonds de la
	// maquette
	static CEILINGS = { month: 1.5, title: 1.6, zero: 1.5 };

	// Les couleurs de la maquette du bourg : celles de la palette des modèles, et les teintes pâles du dernier jour
	static BASE_COLOR = '#c3c9dc';
	static LINE_COLOR = '#1d4b53';
	static INCOME_COLOR = '#4d9a4a';
	static EXPENSE_COLOR = '#b9553a';
	static LAST_DAY_COLORS = ['#bfe0b4', '#e9c9b8'];

	/**
	 * Le décalage vers l'est de tout ce que la frise pose, en mètres : avec un plan (`planned`), le champ est à l'ouest et le
	 * socle se tient plus près du plateau.
	 */
	static getShift(planned) {
		return TownScene.PLATEAU[1] + TownResultCurve.AWAY[planned ? 'planned' : 'drawn'] - TownResultCurve.BASE[0];
	}

	/**
	 * `name` est le nom de l'étiquette, que `year` remplace au bout de la clôture d'un exercice clos, où elle porte le résultat
	 * de l'exercice.
	 */
	constructor(THREE, addons, material, result, name, year = null, planned = true) {

		this.result = result;
		this.step = Math.min(TownResultCurve.STEP, TownResultCurve.LENGTH / result.months);
		this.closing = (result.lastDay === null) ? 0 : TownResultCurve.CLOSING;
		this.shift = TownResultCurve.getShift(planned);
		this.ribbon = this.shift + TownResultCurve.RIBBON;
		this.names = [name, year ?? name];

		// Une seule échelle : le plus grand montant mesure HEIGHT, et la plus grande perte tient entre la ligne de zéro et le socle
		const high = Math.max(0, ...result.incomes, ...result.expenses, ...result.results);
		const low = Math.max(0, ...result.results.map(value => -value));

		this.perMetre = Math.max(1, high / TownResultCurve.HEIGHT, low / (TownResultCurve.ZERO - 1));

		this.root = new THREE.Group();

		// Ce qu'un clic peut viser, à part du socle
		this.targets = new THREE.Group();
		this.root.add(this.targets);

		const north = TownResultCurve.NORTH;
		const length = this.step * result.months;
		const [west, east] = TownResultCurve.BASE.map(x => x + this.shift);
		const depth = TownScene.PLATEAU[4];

		// Le socle ouvre la fiche de l'exercice, comme celui de la trésorerie
		const base = new THREE.Mesh(new THREE.BoxGeometry(east - west, depth, length + this.closing + 2 * TownResultCurve.MARGIN), material(TownResultCurve.BASE_COLOR));
		base.position.set((west + east) / 2, -depth / 2, north + (length + this.closing) / 2);
		base.receiveShadow = true;
		base.userData.place = TownScene.YEAR;
		this.targets.add(base);

		const line = new THREE.Mesh(new THREE.BoxGeometry(TownResultCurve.LINE, TownResultCurve.LINE, length), material(TownResultCurve.LINE_COLOR));
		line.position.set(this.ribbon - TownResultCurve.THICKNESS / 2 - TownResultCurve.LINE, TownResultCurve.ZERO, north + length / 2);

		this.root.add(line);

		const [width, deep] = TownResultCurve.BAR;

		// Un volume d'un mètre de haut posé sur le socle, que update() met à la hauteur de son montant. Il ouvre la fiche des
		// produits ou des charges de son mois, sa part (`TownScene.INCOME`, `TownScene.EXPENSE`)
		const bar = (x, month, color, part) => {

			const mesh = new THREE.Mesh(new THREE.BoxGeometry(width, 1, deep * this.step / TownResultCurve.STEP).translate(0, .5, 0), material(color));
			mesh.position.set(this.shift + x, 0, north + this.step * (month + .5));
			mesh.castShadow = true;
			mesh.receiveShadow = true;
			mesh.userData = { place: TownScene.RESULT, month, part };

			this.targets.add(mesh);

			return mesh;

		};

		this.bars = result.incomes.map((_, month) => [bar(TownResultCurve.INCOME, month, TownResultCurve.INCOME_COLOR, TownScene.INCOME), bar(TownResultCurve.EXPENSE, month, TownResultCurve.EXPENSE_COLOR, TownScene.EXPENSE)]);

		// Sur un exercice clos, ce que le dernier jour a écrit hors de la trésorerie se pose au sommet du dernier mois, d'une
		// teinte pâle : c'est une part de ce mois, bornée par lui
		this.lastDay = null;

		if(result.lastDay !== null) {

			const last = result.months - 1;
			const share = result.getLastDayShare();
			const bounded = (part, whole) => Math.max(0, Math.min(part, whole));
			const [income, expense] = TownResultCurve.LAST_DAY_COLORS;

			this.lastDay = {
				shares: [bounded(share.income, result.incomes[last]), bounded(share.expense, result.expenses[last])],
				bars: [bar(TownResultCurve.INCOME, last, income, TownScene.INCOME), bar(TownResultCurve.EXPENSE, last, expense, TownScene.EXPENSE)]
			};

		}

		// Le ruban entier est bâti une fois, et un plan le coupe à sa tête : il avance sans que rien se rebâtisse
		this.plane = new THREE.Plane(new THREE.Vector3(0, 0, -1), north);

		for(const [from, to, start, end, month, closing] of TownResultCurve.cut(result, north, this.step)) {

			const heights = [start / this.perMetre, end / this.perMetre];

			// Un mois sans résultat ne bâtit rien : la ligne de zéro le montre
			if(Math.max(...heights.map(Math.abs)) < .01) {
				continue;
			}

			const shape = new THREE.Shape();
			shape.moveTo(from, 0);
			shape.lineTo(to, 0);

			if(heights[1] !== 0) {
				shape.lineTo(to, heights[1]);
			}

			if(heights[0] !== 0) {
				shape.lineTo(from, heights[0]);
			}

			// Une forme se dessine en x et y et s'épaissit en z : tournée, son x suit les mois vers le sud et son épaisseur va d'ouest en est
			const geometry = new THREE.ExtrudeGeometry(shape, { depth: TownResultCurve.THICKNESS, bevelEnabled: false })
				.rotateY(-Math.PI / 2)
				.translate(this.ribbon + TownResultCurve.THICKNESS / 2, TownResultCurve.ZERO, 0);

			// La clôture prend les teintes pâles du dernier jour, comme ses volumes
			const colors = closing ? TownResultCurve.LAST_DAY_COLORS : [TownResultCurve.INCOME_COLOR, TownResultCurve.EXPENSE_COLOR];
			const mesh = new THREE.Mesh(geometry, material(colors[(start + end >= 0) ? 0 : 1], this.plane));
			mesh.castShadow = true;
			mesh.userData = { place: TownScene.RESULT, month, cut: true };

			this.targets.add(mesh);

		}

		// L'étiquette se tient à côté du socle, à la hauteur de la tête du ruban (`side`, que la scène lit pour la poser)
		this.element = document.createElement('div');
		this.element.className = 'town-scene-label town-scene-place town-scene-ink';
		this.element.innerHTML = '<span></span><b></b>';

		this.label = new addons.CSS2DObject(this.element);
		this.root.add(this.label);

		this.side = [[east, 0, north]];
		this.head = north;
		this.amount = null;
		this.named = null;

		this.plates = [];
		this.coin = null;

	}

	/**
	 * Les plaques de la frise, une par mois, qui se cliquent comme le mois du ruban, le titre sur son piquet et « 0 € » au bout
	 * de la ligne de zéro, puis la pièce de tête, dont `coin` est le modèle.
	 */
	drawPlates(THREE, material, { months, title, zero }, coin) {

		const north = TownResultCurve.NORTH;
		const ribbon = this.ribbon;

		const ceilings = TownResultCurve.CEILINGS;

		months.forEach((month, index) => {
			const plate = TownPlate.put(THREE, this.targets, [month], TownPlate.MONTH, ribbon + TownResultCurve.MONTHS, TownPlate.FOOT, north + this.step * (index + .5));
			plate.ceiling = ceilings.month;
			plate.sprite.userData = { place: TownScene.RESULT, month: index };
			this.plates.push(plate);
		});

		const titlePlate = TownPlate.putOnPost(THREE, this.root, material, [title], ribbon + TownResultCurve.TITLE.x, TownResultCurve.TITLE.height, north + TownResultCurve.TITLE.z);
		const zeroPlate = TownPlate.put(THREE, this.root, [zero], TownResultCurve.ZERO_PLATE.height, ribbon + TownResultCurve.ZERO_PLATE.x, TownResultCurve.ZERO + TownPlate.FOOT, north + TownResultCurve.ZERO_PLATE.z);

		titlePlate.ceiling = ceilings.title;
		zeroPlate.ceiling = ceilings.zero;

		this.plates.push(titlePlate, zeroPlate);

		this.coin = TownCoins.putHead(THREE, this.root, material, coin);

	}

	/**
	 * Les tronçons du ruban, mois par mois : d'où à où ils vont du nord au sud, le résultat cumulé à leurs deux bouts, leur
	 * mois, et s'ils sont la clôture. Celle d'un exercice clos prend CLOSING mètres au bout du dernier mois, qui finit avant
	 * le dernier jour, et va jusqu'au résultat de l'exercice. Un tronçon qui passe par zéro se coupe en deux au passage, pour
	 * que chacun soit d'un seul signe.
	 */
	static cut(result, north, step) {

		const pieces = [];

		const push = (from, to, start, end, month, closing) => {

			if(start * end < 0) {
				const zero = from + (to - from) * start / (start - end);
				pieces.push([from, zero, start, 0, month, closing], [zero, to, 0, end, month, closing]);
			} else {
				pieces.push([from, to, start, end, month, closing]);
			}

		};

		for(let month = 0; month < result.months; month++) {
			push(north + step * month, north + step * (month + 1), result.start(month), result.end(month), month, false);
		}

		if(result.lastDay !== null) {
			const south = north + step * result.months;
			push(south, south + TownResultCurve.CLOSING, result.getBeforeLastDay(), result.results[result.months - 1], result.months - 1, true);
		}

		return pieces;

	}

	// L'emprise du socle et le dessus de l'étiquette à ses deux bouts, pour le cadrage
	getCorners() {

		const [west, east] = TownResultCurve.BASE.map(x => x + this.shift);
		const north = TownResultCurve.NORTH - TownResultCurve.MARGIN;
		const south = TownResultCurve.NORTH + this.step * this.result.months + this.closing + TownResultCurve.MARGIN;
		const top = TownResultCurve.ZERO + TownResultCurve.HEIGHT + TownResultCurve.LABEL * 1.5;

		return [
			[west, 0, north], [east, 0, north], [west, 0, south], [east, 0, south],
			[this.ribbon, top, north], [this.ribbon, top, south]
		];

	}

	getCardPoint() {

		const [x, y, z] = TownResultCurve.CARD;

		return [this.ribbon + x, y, TownResultCurve.NORTH + this.step * this.result.months + z];

	}

	// Un produit (`sign` 1) vise le volume des produits, une charge celui des charges, à la hauteur posée par le dernier
	// `update()`. Au dernier mois d'un exercice clos, la teinte pâle coiffe le mois
	getBarTop(month, sign, target) {

		const side = (sign > 0) ? 0 : 1;
		const mesh = (this.lastDay !== null && month === this.result.months - 1) ? this.lastDay.bars[side] : this.bars[month][side];
		const height = mesh.visible ? mesh.scale.y : 0;

		return this.root.localToWorld(target.set(mesh.position.x, mesh.position.y + height, mesh.position.z));

	}

	// Un clic ne vise ni un mois que l'instant montré n'a pas atteint, ni la part du ruban que le plan a coupée
	isHidden(hit) {
		return hit.object.visible === false || (hit.object.userData.cut === true && hit.point.z > this.head);
	}

	// Pose un volume à la hauteur d'un montant, en mètres, depuis `base` : un montant nul ou négatif ne montre rien
	put(mesh, height, base) {

		mesh.visible = height > 0;
		mesh.scale.y = Math.max(height, .001);
		mesh.position.y = base;

	}

	/**
	 * `time` est l'instant de l'année, borné à sa fin, et `closing` la part de la clôture, de 0 à 1 : pendant elle, les
	 * volumes pâles du dernier jour poussent, et la tête avance de la longueur de la clôture.
	 */
	update(time, amount, negative, closing = 0) {

		const { months, monthLength } = this.result;
		const month = Math.min(months - 1, Math.floor(time / monthLength));
		const part = TownFlows.isComplete(time / monthLength - month, monthLength) ? 1 : time / monthLength - month;

		this.bars.forEach((bars, index) => {

			const reached = (index < month) ? 1 : ((index === month) ? part : 0);
			const amounts = [this.result.incomes[index], this.result.expenses[index]];

			bars.forEach((bar, side) => {

				// Un mois dont les produits ou les charges sont négatifs ne montre aucun volume, teinte pâle comprise
				const whole = Math.max(0, amounts[side]);
				const height = whole * reached / this.perMetre;

				if(this.lastDay === null || index < months - 1) {
					this.put(bar, height, 0);
					return;
				}

				// Le dernier mois d'un exercice clos pousse jusqu'à sa part d'avant le dernier jour, que la clôture complète de la
				// teinte pâle
				const before = (whole - this.lastDay.shares[side]) * reached / this.perMetre;

				this.put(bar, before, 0);
				this.put(this.lastDay.bars[side], this.lastDay.shares[side] * closing / this.perMetre, before);

			});

		});

		const result = this.result.resultAt(time, closing);

		this.head = TownResultCurve.NORTH + this.step * (month + part) + this.closing * closing;
		this.plane.constant = this.head;

		// Le dessus de la tête du ruban, ou zéro quand il passe dessous
		const top = TownResultCurve.ZERO + Math.max(0, result) / this.perMetre;
		this.label.position.set(this.ribbon, top + TownResultCurve.LABEL, this.head);
		this.side[0][1] = top;
		this.side[0][2] = this.head;

		// La pièce vient de `drawPlates()`, que Scene saute. Elle roule vers le sud : son axe est d'ouest en est
		this.coin?.position.set(this.ribbon, top + TownCoins.HEAD_ABOVE, this.head);
		this.coin?.rotation.set(0, -this.head / TownCoins.HEAD_RADIUS, Math.PI / 2, 'ZYX');

		// Le nom passe au résultat de l'exercice au bout de sa clôture, qu'un exercice ouvert n'a pas
		const name = this.names[(closing === 1) ? 1 : 0];

		if(name !== this.named) {
			this.named = name;
			this.element.firstChild.textContent = name;
		}

		if(amount !== this.amount) {
			this.amount = amount;
			this.element.lastChild.textContent = amount;
			this.element.classList.toggle('town-scene-negative', negative);
		}

	}

}

/**
 * La trésorerie dans la scène, au sud du plateau : sur un socle, le solde en ruban d'or, de l'ouverture au dernier jour,
 * passant par le soir de chaque dimanche et par celui du plus bas, où un fanion se plante quand la lecture y arrive. Sous
 * zéro, le ruban passe sous sa ligne et vire au rouge. Il s'arrête à l'instant montré, comme celui du résultat, et un
 * clic sur un de ses mois y arrête la lecture. Sa tête porte le solde du moment, sous « En banque et en caisse », et ses
 * plaques disent ses mois, son solde d'ouverture et son plus bas.
 */
class TownTreasuryCurve {

	// D'ouest en est : où commence le premier mois, et le pas d'un mois, resserré quand l'exercice en compte plus de douze
	static WEST = -52.6;
	static STEP = 9.6;
	static LENGTH = 115.2;

	// Du nord au sud, depuis la ligne du ruban (`getLine()`) : les deux bords du socle, qui déborde de MARGIN à l'ouest et à l'est
	static BASE = [-4, 4];
	static MARGIN = 6;

	// La ligne du ruban : FOOT au sud du pied du champ sous l'étalage, et jamais plus près du bord sud du plateau ; sans plan,
	// AWAY au sud de sa place d'origine, ORIGIN, celle de la maquette
	static FOOT = 16;
	static ORIGIN = 79;
	static AWAY = 17;

	// Ce que mesure l'écart entre le plus haut et le plus bas solde de l'exercice, zéro compris, et ce qu'un solde nul
	// garde de hauteur pour que le ruban ne se perde pas
	static HEIGHT = 12;
	static FLOOR = .15;

	// L'épaisseur du ruban et celle de sa ligne de zéro
	static THICKNESS = 1.6;
	static LINE = .3;

	// Le fanion du plus bas : l'épaisseur et la hauteur de son mât, la longueur et la hauteur de sa flamme. Planté, il grossit
	// de BOUNCE[0] au plus et revient à sa taille en deux rebonds, en BOUNCE[1] secondes
	static MAST = [.3, 6];
	static FLAG = [3.2, 2.2];
	static BOUNCE = [.3, .8];

	// Les plaques, à la maquette (`bilan.js`), en mètres depuis la ligne du ruban : celles des mois au sud du socle ; le solde
	// d'ouverture, haut de OPENING[0], son bord est à OPENING[1] du début du ruban et son pied à OPENING[2] ; le plus bas,
	// haut de LOWEST[0], à LOWEST[1] au-dessus de ce que le ruban monte sous lui ; le titre au bout est, au nord du socle,
	// sur son piquet
	static MONTHS = 4.4;
	static OPENING = [4.6, 1.2, .6];
	static LOWEST = [4.2, 2];
	static TITLE = { x: -2.5, z: -4.6, height: 17 };

	// Ce que chaque plaque de la frise grandit au plus quand la caméra recule (`TownScene.growPlates()`), les plafonds de la
	// maquette, sauf le plus bas, qu'elle laisse grandir comme l'ouverture : grandi ainsi, il atteint en vue d'ensemble la
	// taille où une plaque arrête les étiquettes (`TownPlate.getLegible()`) et chasse le nom d'un lieu voisin. Plafonné comme
	// les mois de sa frise, il se lit comme eux à la molette
	static CEILINGS = { month: 1.1, opening: TownPlate.GROWTH, title: 1.6, lowest: 1.1 };

	// L'écart entre la tête du ruban et le centre de sa pastille, celui de l'étiquette du résultat, qui a la même pièce de tête
	static LABEL = TownResultCurve.LABEL;

	// Les couleurs de la palette des modèles (`base/scene/model/helpers.js`) : l'or de la pièce, le rouge et l'encre
	static BASE_COLOR = '#c3c9dc';
	static LINE_COLOR = '#1d4b53';
	static GOLD = '#f2b632';
	static RED = '#d6452f';

	// Le ruban d'un lieu suivi (`follow()`) : vert pour ce que le lieu a rendu à la trésorerie, rouge pour ce qu'il lui a pris
	// ou pour une dette qui monte, en SLICES tranches par mois, et la durée en secondes de sa montée depuis le socle, celle
	// de la maquette (`bilan.js`)
	static GREEN = TownResultCurve.INCOME_COLOR;
	static SLICES = 10;
	static RISE = .5;

	/**
	 * La ligne commune au ruban et aux piles de l'étalage, `{ line, foot }` en z du plateau, une fois par scène : `foot` est le
	 * plus au sud que le sol du champ (`outline.ground`) descende dans la bande d'ouest en est `[west, east]` qu'occupe
	 * l'étalage, null sans plan ou quand le sol n'y passe pas. Le socle du résultat la lira pour son écart.
	 */
	static getLine(outline, [west, east]) {

		let foot = null;

		if(outline !== null) {

			const ground = outline.ground.map(({ x, n }) => [x, -n]);
			const inside = x => x >= west && x <= east;

			ground.forEach(([x1, z1], index) => {

				const [x2, z2] = ground[(index + 1) % ground.length];
				const zs = [x1, x2].filter(inside).map(x => (x === x1) ? z1 : z2);

				// Un côté qui traverse un bord de la bande y compte par son point de passage
				for(const x of [west, east].filter(x => (x - x1) * (x - x2) < 0)) {
					zs.push(z1 + (z2 - z1) * (x - x1) / (x2 - x1));
				}

				foot = Math.max(foot ?? -Infinity, ...zs);

			});

			foot = Number.isFinite(foot) ? foot : null;

		}

		const line = (outline === null) ?
			TownTreasuryCurve.ORIGIN + TownTreasuryCurve.AWAY :
			Math.max(foot ?? -Infinity, TownScene.PLATEAU[3]) + TownTreasuryCurve.FOOT;

		return { line, foot };

	}

	/**
	 * Le rebond du fanion planté depuis `age` secondes, en part de sa taille : deux rebonds qui s'amortissent, comme le saut du
	 * cochon (`TownPiggyBank.jump()`), et 1 hors d'eux.
	 */
	static getBounce(age) {

		const [grow, duration] = TownTreasuryCurve.BOUNCE;
		const share = age / duration;

		return (share >= 0 && share < 1) ? 1 + grow * Math.abs(Math.sin(Math.PI * 2 * share)) * (1 - share) : 1;

	}

	/**
	 * La part montée d'un ruban `age` secondes après qu'on l'a choisi, de 0 à 1 sans à-coup ni au départ ni à l'arrivée.
	 */
	static getRise(age) {

		const share = Math.min(1, Math.max(0, age / TownTreasuryCurve.RISE));

		return share * share * (3 - 2 * share);

	}

	/**
	 * `title` est ce que dit la pastille de tête au-dessus du solde.
	 */
	constructor(THREE, addons, material, treasury, { knots, lowest }, line, title) {

		this.THREE = THREE;
		this.addons = addons;
		this.material = material;
		this.title = title;

		this.ribbon = line;
		this.knots = knots;
		this.lowestAt = lowest;
		this.moving = false;

		this.monthLength = treasury.monthLength;
		this.months = treasury.months;
		this.step = Math.min(TownTreasuryCurve.STEP, TownTreasuryCurve.LENGTH / this.months);

		const balances = knots.map(([, balance]) => balance);
		const high = Math.max(0, ...balances);
		const low = Math.max(0, ...balances.map(balance => -balance));

		// Une seule échelle : du plus bas solde au plus haut, zéro compris, le ruban mesure HEIGHT
		this.perMetre = Math.max(1, (high + low) / TownTreasuryCurve.HEIGHT);
		this.zero = low / this.perMetre;
		this.highest = high;

		this.root = new THREE.Group();

		// Ce qu'un clic peut viser : le socle et le ruban
		this.targets = new THREE.Group();
		this.root.add(this.targets);

		const west = TownTreasuryCurve.WEST;
		const length = this.step * this.months;
		const [north, south] = TownTreasuryCurve.BASE.map(offset => line + offset);
		const depth = TownScene.PLATEAU[4];

		const base = new THREE.Mesh(new THREE.BoxGeometry(length + 2 * TownTreasuryCurve.MARGIN, depth, south - north), material(TownTreasuryCurve.BASE_COLOR));
		base.position.set(west + length / 2, TownRoads.HEIGHT - depth / 2, (north + south) / 2);
		base.receiveShadow = true;
		base.userData.place = TownScene.YEAR;
		this.targets.add(base);

		// Le ruban de la trésorerie et sa ligne de zéro, que le ruban d'un lieu suivi remplace (`follow()`)
		this.treasuryRibbon = new THREE.Group();
		this.targets.add(this.treasuryRibbon);

		// Un exercice qui ne passe jamais sous zéro pose son ruban sur le socle, sans ligne
		if(low > 0) {
			const zero = new THREE.Mesh(new THREE.BoxGeometry(length, TownTreasuryCurve.LINE, TownTreasuryCurve.LINE), material(TownTreasuryCurve.LINE_COLOR));
			zero.position.set(west + length / 2, this.zero, line + TownTreasuryCurve.THICKNESS / 2 + TownTreasuryCurve.LINE);
			zero.raycast = () => {};
			this.treasuryRibbon.add(zero);
		}

		// Le ruban entier est bâti une fois, et un plan le coupe à sa tête : il avance sans que rien se rebâtisse
		this.plane = new THREE.Plane(new THREE.Vector3(-1, 0, 0), west);

		const place = time => west + this.step * time / this.monthLength;

		// Les tronçons d'un mois et d'un signe font un seul maillage : une cinquantaine de semaines en une douzaine de pièces
		const pieces = new Map();

		for(const [from, to, start, end, month] of TownTreasuryCurve.cut(knots, this.monthLength, this.months)) {

			const sign = (start + end >= 0) ? 1 : -1;
			const heights = [start, end].map(balance => sign * Math.max(TownTreasuryCurve.FLOOR, Math.abs(balance) / this.perMetre));

			const shape = new THREE.Shape();
			shape.moveTo(place(from), 0);
			shape.lineTo(place(to), 0);
			shape.lineTo(place(to), heights[1]);
			shape.lineTo(place(from), heights[0]);

			// Une forme se dessine en x et y et s'épaissit en z : son x suit déjà les mois vers l'est
			const geometry = new THREE.ExtrudeGeometry(shape, { depth: TownTreasuryCurve.THICKNESS, bevelEnabled: false })
				.translate(0, this.zero, line - TownTreasuryCurve.THICKNESS / 2);

			const key = month +':'+ sign;

			if(pieces.has(key) === false) {
				pieces.set(key, { month, sign, geometries: [] });
			}

			pieces.get(key).geometries.push(geometry);

		}

		for(const { month, sign, geometries } of pieces.values()) {

			const mesh = new THREE.Mesh(addons.mergeGeometries(geometries), material((sign > 0) ? TownTreasuryCurve.GOLD : TownTreasuryCurve.RED, this.plane));
			mesh.castShadow = true;
			mesh.userData = { place: null, month, head: true };

			this.treasuryRibbon.add(mesh);

		}

		const [thickness, mast] = TownTreasuryCurve.MAST;
		const [flagLength, flagHeight] = TownTreasuryCurve.FLAG;

		const flame = new THREE.Shape();
		flame.moveTo(0, mast);
		flame.lineTo(flagLength, mast - flagHeight / 2);
		flame.lineTo(0, mast - flagHeight);

		// Le fanion se plante sur le ruban au soir du plus bas, ou sur la ligne de zéro quand le solde est passé dessous
		this.flag = new THREE.Group();
		this.flag.position.set(place(lowest), this.zero + Math.max(0, treasury.lowest) / this.perMetre, line);
		this.flag.add(
			new THREE.Mesh(new THREE.BoxGeometry(thickness, mast, thickness).translate(0, mast / 2, 0), material(TownTreasuryCurve.LINE_COLOR)),
			new THREE.Mesh(new THREE.ExtrudeGeometry(flame, { depth: thickness / 2, bevelEnabled: false }).translate(thickness / 2, 0, -thickness / 4), material(TownTreasuryCurve.RED))
		);
		this.flag.children.forEach(mesh => mesh.castShadow = true);
		this.flag.userData.place = TownScene.LOWEST;
		this.root.add(this.flag);

		this.lowest = place(lowest);
		this.head = west;

		this.plates = [];
		this.titlePlate = null;
		this.openingPlates = [];
		this.lowestParts = [];
		this.coin = null;

		// Le lieu suivi, null pour la trésorerie, le ruban de chaque lieu déjà suivi, la plaque de titre de chaque lieu, et
		// l'instant du dernier choix, que l'image suivante date (`update()`)
		this.followed = null;
		this.follows = new Map();
		this.titles = new Map();
		this.chosenAt = -Infinity;

		// La pastille de tête, à l'encre des titres comme l'étiquette du résultat (ETI-78). Le solde a sa fiche par le ruban,
		// elle n'en ouvre pas
		this.element = document.createElement('div');
		this.element.className = 'town-scene-label town-scene-label-still town-scene-place town-scene-ink';
		this.element.innerHTML = '<span></span><b></b>';
		this.element.firstChild.textContent = title;

		this.label = new addons.CSS2DObject(this.element);
		this.root.add(this.label);

		this.amount = null;

	}

	// Le solde sur les nœuds du ruban, où roule la pièce, pas au rythme du mois du cochon
	balanceAt(time) {

		const next = this.knots.findIndex(([at]) => at >= time);

		if(next <= 0) {
			return this.knots.at(next)[1];
		}

		const [[from, start], [to, end]] = [this.knots[next - 1], this.knots[next]];

		return start + (end - start) * (time - from) / (to - from);

	}

	getHighest(from, to) {
		return Math.max(this.balanceAt(from), this.balanceAt(to), ...this.knots.filter(([at]) => at > from && at < to).map(([, balance]) => balance));
	}

	// La hauteur du dessus du ruban pour un solde, au-dessus de sa ligne de zéro, ou sur elle quand il passe dessous
	getTop(balance) {
		return this.zero + ((balance >= 0) ? Math.max(TownTreasuryCurve.FLOOR, balance / this.perMetre) : 0);
	}

	/**
	 * Les plaques de la frise, une par mois, qui se cliquent comme le mois du ruban montré, le solde d'ouverture, le titre sur
	 * son piquet et le plus bas au-dessus de son
	 * fanion, sauf quand il est l'ouverture même, puis la pièce de tête, dont `coin` est le modèle. Sans `moving`, le fanion
	 * ne rebondit pas et le ruban d'un lieu choisi est monté d'un coup. `places` donne le titre de chaque lieu qui peut être
	 * suivi, que sa plaque porte à la place de celui de la trésorerie, et `zero` l'ouverture d'un lieu, qui part de rien.
	 */
	drawPlates(THREE, material, { months, title, opening, lowest, places = {}, zero = null }, coin, moving) {

		const west = TownTreasuryCurve.WEST;
		const line = this.ribbon;
		const [openingHeight, openingGap, openingFoot] = TownTreasuryCurve.OPENING;

		this.moving = moving;

		const ceilings = TownTreasuryCurve.CEILINGS;

		months.forEach((month, index) => {
			const plate = TownPlate.put(THREE, this.targets, [month], TownPlate.MONTH, west + this.step * (index + .5), TownPlate.FOOT, line + TownTreasuryCurve.MONTHS);
			plate.ceiling = ceilings.month;
			plate.sprite.userData = { place: null, month: index };
			this.plates.push(plate);
		});

		// Le titre, au bout du ruban, nomme ce que la pastille de tête dit aussi : elle seule peut le couvrir
		// (`TownScene.getPlateBoxes()`)
		this.titlePlate = TownPlate.putOnPost(THREE, this.root, material, [title], west + this.step * this.months + TownTreasuryCurve.TITLE.x, TownTreasuryCurve.TITLE.height, line + TownTreasuryCurve.TITLE.z);
		this.titlePlate.ceiling = ceilings.title;

		this.openingPlates = [opening, zero].filter(lines => lines !== null).map(lines => {
			const plate = TownPlate.put(THREE, this.root, lines, openingHeight, west - openingGap, openingFoot, line, 1);
			plate.ceiling = ceilings.opening;
			return plate;
		});

		this.plates.push(...this.openingPlates, this.titlePlate);

		// Le titre d'un lieu suivi se tient sur le piquet de celui de la trésorerie
		for(const [place, name] of Object.entries(places)) {

			const plate = TownPlate.put(THREE, this.root, [name], TownPlate.TITLE[0] + TownPlate.TITLE[1], this.titlePlate.sprite.position.x, TownTreasuryCurve.TITLE.height, this.titlePlate.sprite.position.z, .5, TownPlate.LIT);
			plate.ceiling = ceilings.title;

			this.titles.set(place, plate);
			this.plates.push(plate);

		}

		this.showFollowed();

		// Le plus bas se tient au-dessus de tout ce que le ruban monte sous sa largeur, tenu au fanion par un poteau
		if(this.lowestAt > 0) {

			const [height, above] = TownTreasuryCurve.LOWEST;
			const plate = TownPlate.put(THREE, this.root, lowest, height, this.lowest, 0, line);
			const half = plate.sprite.scale.x / 2 * this.monthLength / this.step;

			plate.sprite.position.y = this.getTop(this.getHighest(this.lowestAt - half, this.lowestAt + half)) + above;

			this.lowestParts = [plate.sprite, TownPlate.putPost(THREE, this.root, material, this.lowest, plate.sprite.position.y, line)];
			this.lowestParts.forEach(part => part.userData.place = TownScene.LOWEST);

			plate.ceiling = ceilings.lowest;
			this.plates.push(plate);

		}

		this.coin = TownCoins.putHead(THREE, this.root, material, coin);

	}

	/**
	 * Les tronçons du ruban, de nœud en nœud : d'où à où ils vont dans le temps de la scène, le solde à leurs deux bouts et
	 * leur mois. Un tronçon qui passe par zéro se coupe en deux au passage, pour que chacun soit d'un seul signe. Un nœud
	 * ferme chaque mois : aucun tronçon n'en chevauche deux.
	 */
	static cut(knots, monthLength, months) {

		const pieces = [];

		for(let index = 1; index < knots.length; index++) {

			const [from, start] = knots[index - 1];
			const [to, end] = knots[index];
			const month = Math.min(months - 1, Math.floor((from + to) / 2 / monthLength));

			if(start * end < 0) {
				const zero = from + (to - from) * start / (start - end);
				pieces.push([from, zero, start, 0, month], [zero, to, 0, end, month]);
			} else {
				pieces.push([from, to, start, end, month]);
			}

		}

		return pieces;

	}

	/**
	 * Suit le lieu `place`, ou la trésorerie pour null : son ruban remplace celui de la trésorerie et monte du socle en RISE
	 * secondes, dès l'image suivante. Celui d'un lieu se bâtit à son premier choix, sur ce que `read` dit de lui :
	 * `value(time, closing)` est le montant de son étiquette à l'instant `time` et à la part `closing` de la clôture,
	 * `sense(value)` son sens, négatif en rouge, et `title` ce que la pastille de tête dit au-dessus.
	 */
	follow(place, read = null) {

		if(place === this.followed) {
			return;
		}

		if(place !== null && this.follows.has(place) === false) {
			this.follows.set(place, { ...read, ...this.drawFollowed(read) });
		}

		this.followed = place;
		this.chosenAt = null;

		this.showFollowed();

	}

	/**
	 * Le ruban d'un lieu, à sa propre échelle : le plus haut point de sa série monte aussi haut que le plus haut solde de
	 * la trésorerie, et il monte de la valeur absolue de son montant, un lieu qui a pris à la trésorerie ayant un ruban
	 * rouge et non un ruban sous le socle. Ce que les écritures du dernier jour ajoutent au montant du lieu sans déplacer
	 * d'argent monte en une marche au bout du ruban (`step`), à la même échelle, sur la part de la clôture.
	 */
	drawFollowed({ value, sense }) {

		const THREE = this.THREE;
		const west = TownTreasuryCurve.WEST;
		const count = this.months * TownTreasuryCurve.SLICES;
		const width = this.step / TownTreasuryCurve.SLICES;
		const values = Array.from({ length: count + 1 }, (_, index) => value(index * this.monthLength / TownTreasuryCurve.SLICES, 0));
		const before = values[count];
		const after = value(this.months * this.monthLength, 1);

		const highest = Math.max(1, Math.abs(after), ...values.map(Math.abs));
		const ceiling = this.getTop(this.highest);
		const height = amount => Math.max(TownTreasuryCurve.FLOOR, Math.abs(amount) / highest * ceiling);
		const color = amount => (sense(amount) < 0) ? TownTreasuryCurve.RED : TownTreasuryCurve.GREEN;

		const quad = (from, to, bottom, top) => {

			const shape = new THREE.Shape();
			shape.moveTo(from, bottom[0]);
			shape.lineTo(to, bottom[1]);
			shape.lineTo(to, top[1]);
			shape.lineTo(from, top[0]);

			return new THREE.ExtrudeGeometry(shape, { depth: TownTreasuryCurve.THICKNESS, bevelEnabled: false }).translate(0, 0, this.ribbon - TownTreasuryCurve.THICKNESS / 2);

		};

		// Les tranches d'un mois et d'une couleur font un seul maillage, comme celles de la trésorerie
		const pieces = new Map();

		for(let index = 0; index < count; index++) {

			const month = Math.floor(index / TownTreasuryCurve.SLICES);
			const key = month +':'+ color((values[index] + values[index + 1]) / 2);

			if(pieces.has(key) === false) {
				pieces.set(key, { month, color: color((values[index] + values[index + 1]) / 2), geometries: [] });
			}

			pieces.get(key).geometries.push(quad(west + width * index, west + width * (index + 1), [0, 0], [height(values[index]), height(values[index + 1])]));

		}

		const root = new THREE.Group();
		root.visible = false;
		this.targets.add(root);

		for(const { month, color, geometries } of pieces.values()) {

			const mesh = new THREE.Mesh(this.addons.mergeGeometries(geometries), this.material(color, this.plane));
			mesh.castShadow = true;
			mesh.userData = { place: null, month, head: true };

			root.add(mesh);

		}

		let step = null;

		if(Math.abs(after - before) >= .5) {

			const end = west + this.step * this.months;

			// Elle monte de son pied, `height(before)`, et se dessine depuis lui : grandir, c'est s'étirer vers le haut
			step = new THREE.Mesh(quad(end - width, end, [0, 0], [height(after) - height(before), height(after) - height(before)]), this.material(color(after)));
			step.castShadow = true;
			step.position.y = height(before);
			step.userData = { place: null, month: this.months - 1 };
			step.visible = false;

			root.add(step);

		}

		return { root, step, height };

	}

	// Montre ce qui va avec le ruban suivi : le titre, l'ouverture à zéro pour un lieu, et la pastille qui le nomme
	showFollowed() {

		const followed = (this.followed !== null);

		this.treasuryRibbon.visible = (followed === false);

		for(const [place, { root }] of this.follows) {
			root.visible = (place === this.followed);
		}

		if(this.titlePlate !== null) {
			this.titlePlate.sprite.visible = (followed === false);
		}

		for(const [place, plate] of this.titles) {
			plate.sprite.visible = (place === this.followed);
		}

		// Sans plaque à zéro, celle de l'ouverture reste
		this.openingPlates.forEach((plate, index) => plate.sprite.visible = (this.openingPlates.length === 1 || (index === 1) === followed));

		this.element.firstChild.textContent = followed ? this.follows.get(this.followed).title : this.title;

	}

	// La plaque de titre de ce que le ruban montre, la trésorerie ou le lieu suivi
	getTitlePlate() {
		return (this.followed === null) ? this.titlePlate : (this.titles.get(this.followed) ?? null);
	}

	// L'emprise du socle et le haut du fanion à ses deux bouts, pour le cadrage
	getCorners() {

		const west = TownTreasuryCurve.WEST - TownTreasuryCurve.MARGIN;
		const east = TownTreasuryCurve.WEST + this.step * this.months + TownTreasuryCurve.MARGIN;
		const [north, south] = TownTreasuryCurve.BASE.map(offset => this.ribbon + offset);
		const top = this.zero + TownTreasuryCurve.HEIGHT + TownTreasuryCurve.MAST[1];

		return [
			[west, 0, north], [east, 0, north], [west, 0, south], [east, 0, south],
			[west, top, this.ribbon], [east, top, this.ribbon]
		];

	}

	// Un clic ne vise pas la part du ruban que le plan a coupée
	isHidden(hit) {
		return hit.object.userData.head === true && hit.point.x > this.head;
	}

	// Ce qui ouvre la fiche du plus bas : le fanion, sa plaque et son poteau, que le lieu suivi cache
	getLowestTargets() {
		return [this.flag, ...this.lowestParts];
	}

	/**
	 * `amount` est le montant écrit à l'instant `time`, le solde ou celui du lieu suivi, que la pastille de tête porte, rouge
	 * quand il est `negative`. `closing` est la part jouée de la clôture, `seconds` l'horloge de la page.
	 */
	update(time, amount, negative, closing = 0, seconds = 0) {

		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));
		const part = TownFlows.isComplete(time / this.monthLength - month, this.monthLength) ? 1 : time / this.monthLength - month;

		this.head = TownTreasuryCurve.WEST + this.step * (month + part);
		this.plane.constant = this.head;

		// Le choix d'un lieu se date à l'image qui le suit : le ruban monte depuis elle
		if(this.chosenAt === null) {
			this.chosenAt = seconds;
		}

		const followed = this.follows.get(this.followed) ?? null;
		const rise = this.moving ? TownTreasuryCurve.getRise(seconds - this.chosenAt) : 1;
		const ribbon = (followed === null) ? this.treasuryRibbon : followed.root;

		ribbon.scale.y = Math.max(.001, rise);

		// La marche est dans le ruban du lieu, qui la monte avec lui
		if(followed?.step) {
			followed.step.visible = (closing > 0);
			followed.step.scale.y = Math.max(.001, closing);
		}

		const top = rise * ((followed === null) ? this.getTop(this.balanceAt(time)) : followed.height(followed.value(time, closing)));

		this.label.position.set(this.head, top + TownTreasuryCurve.LABEL, this.ribbon);

		if(amount !== this.amount) {
			this.amount = amount;
			this.element.lastChild.textContent = amount;
			this.element.classList.toggle('town-scene-negative', negative);
		}

		// Le plus bas est celui de la trésorerie : il se tait quand un lieu est suivi
		this.flag.visible = (this.head >= this.lowest && followed === null);
		this.flag.scale.setScalar(this.moving ? TownTreasuryCurve.getBounce(time - this.lowestAt) : 1);
		this.lowestParts.forEach(piece => piece.visible = this.flag.visible);

		// La pièce vient de `drawPlates()`, que Scene saute. Elle roule vers l'est : son axe est du nord au sud
		this.coin?.position.set(this.head, top + TownCoins.HEAD_ABOVE, this.ribbon);
		this.coin?.rotation.set(Math.PI / 2, -this.head / TownCoins.HEAD_RADIUS, 0);

	}

}
