/**
 * Les convois du bourg : les dotations aux amortissements (68) et la quote-part des subventions d'investissement (747)
 * passent au résultat sans qu'un euro bouge, donc aucun lieu ne les montre (FLX-62, FLX-69). Leurs pièces sautent en
 * arc par-dessus le bourg (FLX-14 à 16) et n'ont pas l'or de la trésorerie, puisque ce n'est pas de l'argent.
 *
 * Un convoi part une seule fois, avec tout son montant, dans le mois le plus lourd de sa racine : la fiche du mois dit
 * le détail (FLX-75). Quand le dernier jour d'un exercice clos porte le plus, il part pendant la clôture, quand la
 * barre du dernier mois prend la teinte de la clôture (`TownResultCurve.update()`).
 *
 * Les montants sont ceux de `TownLib::getBalances()`, comptés au crédit.
 */
class TownConvoys {

	// Le gris de l'usure et le vert de la subvention viennent de la maquette (`trous.js`). L'étiquette de l'usure monte
	// plus haut pour ne pas couvrir la quote-part qui arrive à côté (ETI-33, ETI-34)
	static ROOTS = {
		'68': { sign: -1, color: '#9a9aa6', label: 8 },
		'747': { sign: 1, color: '#6aa84f', label: 3.6 }
	};

	static FLOOR = .5;

	// Le plus de pièces d'un convoi, une par pièce de la trésorerie comme dans la maquette : un amortissement grand devant ce
	// que la trésorerie a fait passer en lancerait des milliers, chacune recalculée à chaque image. Le plafond est le plus
	// grand nombre mesuré sans perte d'image, les deux plafonds à 400 (351 pièces et 186 cagettes montrées sur la structure
	// mesurée), le temps d'une image restant celui du bourg sans elles. Au-delà, une pièce en vaut plusieurs
	static MOST = 400;

	static HEIGHT = 16;
	static SHARE = .55;
	static SIZE = 1.6;
	static SPIN = 6;

	// Au milieu du mois, sur trois dixièmes, comme la maquette (5 et 3 secondes d'un mois de 10)
	static MIDDLE = .5;
	static LENGTH = .3;

	// Les pièces partent à hauteur de la pile d'un lieu et se posent un peu au-dessus de la barre, comme dans la
	// maquette
	static START = 1.2;
	static LANDING = .5;

	static getConvoy(balance, sign) {

		const values = balance.months.map(value => sign * value);
		const last = sign * (balance.lastDay ?? 0);
		const amount = values.reduce((sum, value) => sum + value, last);

		if(amount < TownConvoys.FLOOR) {
			return null;
		}

		const heaviest = values.reduce((best, value, index) => (value > values[best]) ? index : best, 0);
		const closing = (last > values[heaviest]);

		return { amount, month: closing ? values.length - 1 : heaviest, closing };

	}

	static getProgress(convoy, time, closing, monthLength) {

		if(convoy.closing) {
			return closing;
		}

		const start = convoy.month + TownConvoys.MIDDLE;

		return Math.min(1, Math.max(0, (time / monthLength - start) / TownConvoys.LENGTH));

	}

	// La dernière pièce arrive avec le convoi
	static getTrip(index, count, progress) {

		const start = index / count * (1 - TownConvoys.SHARE);

		return Math.min(1, Math.max(0, (progress - start) / TownConvoys.SHARE));

	}

	/**
	 * `from` donne le départ de chaque racine sur le plateau, `[x, z]`, et `to(month, sign, target)` pose dans
	 * `target` le dessus de la barre du mois, du côté du signe. Il se relit à chaque image, puisque la barre grandit
	 * pendant le voyage.
	 */
	constructor(THREE, { geometry, material, balances, coin, monthLength, from, to }) {

		this.monthLength = monthLength;
		this.to = to;

		this.root = new THREE.Group();

		this.convoys = Object.entries(TownConvoys.ROOTS)
			.filter(([root]) => Object.hasOwn(balances, root))
			.map(([root, { sign, color, label }]) => ({ root, sign, color, label, convoy: TownConvoys.getConvoy(balances[root], sign) }))
			.filter(({ convoy }) => convoy !== null)
			.map(({ root, sign, color, label, convoy }) => {

				const count = Math.min(TownConvoys.MOST, Math.max(1, Math.round(convoy.amount / coin)));
				const mesh = new THREE.InstancedMesh(geometry, material(color), count);
				mesh.castShadow = true;
				// Les pièces s'écartent en arc loin de la boîte de la géométrie posée à l'origine
				mesh.frustumCulled = false;
				mesh.count = 0;

				this.root.add(mesh);

				return { root, sign, label, ...convoy, count, mesh, from: new THREE.Vector3(from[root][0], TownConvoys.START, from[root][1]), head: null };

			});

		this.matrix = new THREE.Matrix4();
		this.quaternion = new THREE.Quaternion();
		this.euler = new THREE.Euler();
		this.position = new THREE.Vector3();
		this.scale = new THREE.Vector3().setScalar(TownConvoys.SIZE);
		this.target = new THREE.Vector3();

	}

	/**
	 * `time` est l'instant de l'année, borné à sa fin, et `closing` la part de la clôture, de 0 à 1.
	 */
	update(time, closing) {

		for(const convoy of this.convoys) {

			const progress = TownConvoys.getProgress(convoy, time, closing, this.monthLength);

			convoy.head = null;

			if(progress <= 0 || progress >= 1) {
				convoy.mesh.count = 0;
				continue;
			}

			this.to(convoy.month, convoy.sign, this.target);
			this.target.y += TownConvoys.LANDING;

			let shown = 0;

			for(let index = 0; index < convoy.count; index++) {

				const trip = TownConvoys.getTrip(index, convoy.count, progress);

				if(trip <= 0 || trip >= 1) {
					continue;
				}

				// Lissé au sol, linéaire en hauteur : l'arc garde sa hauteur au milieu du trajet
				this.position.lerpVectors(convoy.from, this.target, MapScene.smooth(0, 1, trip));
				this.position.y = convoy.from.y + (this.target.y - convoy.from.y) * trip + TownConvoys.HEIGHT * Math.sin(Math.PI * trip);

				this.quaternion.setFromEuler(this.euler.set(Math.PI / 2, trip * TownConvoys.SPIN, 0));
				convoy.mesh.setMatrixAt(shown++, this.matrix.compose(this.position, this.quaternion, this.scale));

				if(convoy.head === null) {
					convoy.head = { position: this.position.clone(), trip };
				}

			}

			convoy.mesh.count = shown;
			convoy.mesh.instanceMatrix.needsUpdate = true;

		}

	}

	getLabels() {

		return this.convoys
			.filter(convoy => convoy.head !== null)
			.map(({ root, amount, sign, label, head }) => ({
				root,
				amount,
				sign,
				position: head.position.clone().setY(head.position.y + label)
			}));

	}

	dispose() {

		this.convoys.forEach(({ mesh }) => mesh.dispose());
		this.root.removeFromParent();

	}

}
