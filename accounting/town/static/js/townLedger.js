// Ce que les comptes de bilan portent sans que la trésorerie le montre, et le tas du stock devant le hangar. Seul
// `TownScene` les construit, au montage : aucune classe n'y est lue au chargement, l'ordre des scripts ne leur importe
// pas.

/**
 * Le solde de quelques racines de comptes lu dans le temps de la scène : ce qui est dû aux salariés (421), le capital
 * (101) et le stock (3). Chaque racine part de son solde au 1er jour de l'exercice, puis
 * prend chaque mois ce qui s'est écrit sans la trésorerie et ce que ses comptes lui ont versé ou en ont reçu, et pour
 * un exercice clos la part `closing` des écritures du dernier jour (`TownLib::getBalances()`). Crédit moins débit.
 *
 * Le mouvement d'un mois ne se joue pas au fil du mois comme une pile de pièces : la comptabilité ne le date que du
 * mois à cette échelle, il passe donc d'un coup, au moment que sa racine tient de `MOMENTS`.
 */
class TownLedger {

	// Le moment où se joue le mouvement d'un mois, en part du mois : d'abord ce qui passe par la trésorerie, puis ce
	// qui s'écrit sans elle. Ce qui passe par la trésorerie part avec les pièces de son lieu (`TownFlows.FLOWS`) : le
	// salaire versé, le capital apporté. Le salaire du mois se doit ensuite, en fin de mois, et le capital souscrit en
	// tête du mois, comme dans la maquette du bourg (`trous.js`). Le reste se joue au milieu du mois
	static MOMENTS = { '421': [.7, .8], '101': [.16, .1] };
	static MOMENT = [.5, .5];

	// Le temps que prend un mouvement, en part du mois
	static SPAN = .1;

	// La racine du stock, dont le solde se lit au débit
	static STOCK = '3';

	constructor(places, balances, monthLength, months) {

		this.monthLength = monthLength;
		this.months = months;

		// Seuls ses comptes entrent dans une racine, où que leur lieu les range : le 108 n'est pas du capital
		const accounts = Object.values(places).flat();

		this.roots = Object.fromEntries(Object.entries(balances).map(([root, { opening, months: outside, lastDay = 0 }]) => {

			const kept = accounts.filter(({ account }) => account.startsWith(root));
			const treasury = outside.map((value, month) => kept.reduce((total, account) => total + account.in[month] - account.out[month], 0));

			return [root, { opening, outside, treasury, lastDay }];

		}));

	}

	/**
	 * Le solde de la racine `root` à l'instant `time`, avec la part `closing` des écritures du dernier jour.
	 */
	at(root, time, closing) {

		const { opening, outside, treasury, lastDay } = this.roots[root];
		const [paid, written] = TownLedger.MOMENTS[root] ?? TownLedger.MOMENT;

		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));
		const part = time / this.monthLength - month;
		const before = series => series.slice(0, month).reduce((total, value) => total + value, 0);

		return opening + before(outside) + before(treasury) + treasury[month] * TownLedger.ease(part, paid) + outside[month] * TownLedger.ease(part, written) + lastDay * closing;

	}

	// Ce qu'un mouvement qui commence à `from` a joué à la part `part` du mois, de 0 à 1, sans à-coup
	static ease(part, from) {

		const k = Math.min(1, Math.max(0, (part - from) / TownLedger.SPAN));

		return k * k * (3 - 2 * k);

	}

	/**
	 * Le stock, à la part `closing` de la clôture : celui du 1er jour pendant tout l'exercice, puis celui que la
	 * clôture compte. Une variation de stock ne s'écrit qu'à l'inventaire, et l'inventaire est celui du dernier jour.
	 */
	stockAt(closing) {

		const { opening } = this.roots[TownLedger.STOCK];

		return -opening + this.getStockChange() * closing;

	}

	// Ce que l'exercice ajoute au stock, du 1er jour au dernier
	getStockChange() {

		const { outside, lastDay } = this.roots[TownLedger.STOCK];

		return -outside.reduce((total, value) => total + value, lastDay);

	}

}

/**
 * Le tas du stock, rangé dans le hangar du bourg : une cagette par pièce de la trésorerie, trois de front sur deux
 * rangs, sur cinq couches, puis un bloc plus au fond (`getSpot()`), et au plus `MOST` cagettes, que `TownScene` tient en
 * faisant valoir une cagette plusieurs pièces au-delà. Les cagettes ont leur place une fois pour toutes, le tas montre ce
 * que compte le stock (`update()`).
 */
class TownStock {

	// L'écart du coin du tas au pied de la porte, `[x, z]`, en mètres : le stock est rangé dans le hangar, contre sa façade
	// et le long de son mur ouest, à 1 cm de ses poteaux, et son étiquette le dit au-dessus du toit. Il laisse 18 cm aux
	// places de l'équipement (`TownVehicles.STORE`), qui entrent par leur est, et se tient à l'ouest de tout ce qui passe
	// la porte : la caisse qui glisse jusqu'à sa place, le chargeur et sa brouette (`TownPeople.DOCK`)
	static FROM_DOOR = [-7.26, -1.2];

	// La clé de la fiche du tas et de son étiquette (`TownSheet.getStock()`)
	static KEY = 'stock';

	// Le modèle d'une cagette, celui de l'étalage, sa taille, et le pas du tas en largeur, en profondeur et en hauteur
	static MODEL = 'cageot';
	static SCALE = 2.2;
	static STEP = [2.1, 1.45, 1.02];
	static FRONT = 3;
	static ROWS = 2;

	// Le tas monte de `LAYERS` couches sur ses deux rangs, sous l'avant-toit du hangar, puis commence deux rangs plus au
	// fond, `BLOCKS` fois au plus : le dernier touche presque le pignon du fond
	static LAYERS = 5;
	static BLOCKS = 8;

	// Le plus de cagettes du tas : un stock grand devant ce que la trésorerie a fait passer en dresserait des milliers. Le
	// plafond est ce que le hangar en tient (`LAYERS`, `BLOCKS`)
	static MOST = TownStock.FRONT * TownStock.ROWS * TownStock.LAYERS * TownStock.BLOCKS;

	// Le centre de l'étiquette au-dessus du tas et en avant de son premier rang, en mètres, comme dans la maquette
	static LABEL = 1.8;
	static LABEL_FRONT = .7;

	// Le rang de l'étiquette (`TownScene.spread()`) : après les lieux, qui gardent leurs crans. Pendant la clôture,
	// son montant passe du stock du 1er jour à l'inventaire et sa ligne dit ce que l'exercice a changé, ou garde son
	// nom quand rien n'a changé : elle se range alors avec les lieux et passe sur un bâtiment plutôt que de se retirer
	static RANK = 1.5;
	static RANK_CLOSING = 1;

	/**
	 * `parts` sont les pièces du modèle de la cagette (`sceneBuildModel()`), `door` le pied de la porte du hangar,
	 * `[x, z]` (`TownField.getHangarDoor()`), `capacity` le plus de cagettes que le tas montrera, et `tag` son
	 * étiquette telle que `TownScene.createTag()` la range, dont l'élément porte le montant puis la ligne dessous.
	 */
	constructor(THREE, parts, material, door, capacity, tag) {

		this.root = new THREE.Group();
		this.root.userData.place = TownStock.KEY;
		this.capacity = capacity;
		this.at = [door[0] + TownStock.FROM_DOOR[0], door[1] + TownStock.FROM_DOOR[1]];

		// L'étiquette nomme le tas : elle se tient contre lui (`above`), réduite à son montant puis à un point quand la place
		// manque (`shapes`), et se retire plutôt que de s'en éloigner (`tied`)
		this.tag = tag;
		this.tag.tied = true;
		this.tag.shapes = true;
		this.root.add(tag.label);
		this.text = null;

		const matrix = new THREE.Matrix4();
		const position = new THREE.Vector3();
		const rotation = new THREE.Quaternion();
		const scale = new THREE.Vector3().setScalar(TownStock.SCALE);

		this.meshes = parts.map(part => {

			const mesh = new THREE.InstancedMesh(part.geometry, material(part.color), capacity);
			mesh.castShadow = true;
			mesh.receiveShadow = true;
			mesh.frustumCulled = false;
			mesh.count = 0;

			for(let i = 0; i < capacity; i++) {
				mesh.setMatrixAt(i, matrix.compose(position.set(...TownStock.getSpot(this.at, i)), rotation, scale));
			}

			this.root.add(mesh);

			return mesh;

		});

	}

	// La place de la cagette `index`, `[x, y, z]`, depuis le coin `at` du tas, le rang de devant : une couche de deux rangs
	// sur l'autre, puis, le bloc monté, le suivant vers le fond
	static getSpot([x, z], index) {

		const [along, across, up] = TownStock.STEP;
		const layer = TownStock.FRONT * TownStock.ROWS;
		const block = layer * TownStock.LAYERS;
		const row = Math.floor(index / block) * TownStock.ROWS + Math.floor(index % layer / TownStock.FRONT);

		return [x + (index % TownStock.FRONT - 1) * along, Math.floor(index % block / layer) * up, z - row * across];

	}

	// Les coins du tas montré, d'un bord à l'autre de ses cagettes (`getSpot()`, qui les pose à un pas l'une de l'autre) : son
	// étiquette se tient contre lui, et aucune autre ne le couvre (`TownScene.getProtectedBoxes()`)
	getCorners() {

		const [along, across] = TownStock.STEP;
		const [x, z] = this.at;
		const count = Math.max(1, this.meshes[0].count);
		const rows = Math.ceil(count / (TownStock.FRONT * TownStock.ROWS * TownStock.LAYERS)) * TownStock.ROWS;

		return TownScene.getBox(x - 1.5 * along, x + (TownStock.FRONT - 1.5) * along, z - (rows - .5) * across, z + across / 2, TownStock.getTop(count));

	}

	// Le dessus du tas de `count` cagettes, en mètres du sol
	static getTop(count) {
		return Math.min(TownStock.LAYERS, Math.ceil(Math.max(1, count) / (TownStock.FRONT * TownStock.ROWS))) * TownStock.STEP[2];
	}

	/**
	 * Montre `count` cagettes, et sur l'étiquette posée au-dessus le montant `amount` et la ligne `complement`, qui ne
	 * se réécrivent que s'ils changent, l'étiquette prenant son rang de clôture tant que `closingStarted` est vrai.
	 */
	update(count, amount, complement, closingStarted) {

		const shown = Math.min(this.capacity, Math.max(0, count));

		// three garde la sphère englobante d'un maillage instancié à son premier clic : faite sur un tas vide, elle
		// écarterait tous les suivants. Elle se refait avec le tas
		if(shown !== this.meshes[0].count) {

			for(const mesh of this.meshes) {
				mesh.count = shown;
				mesh.boundingSphere = null;
			}

			this.tag.above = this.getCorners();

		}

		// Un tas vide ne dit rien : celui d'un stock qui n'entre qu'à la clôture attend son inventaire
		this.tag.active = (shown > 0);
		this.tag.rank = closingStarted ? TownStock.RANK_CLOSING : TownStock.RANK;
		this.tag.kept = closingStarted;
		this.tag.label.position.set(this.at[0], TownStock.getTop(shown) + TownStock.LABEL, this.at[1] + TownStock.LABEL_FRONT);

		if(amount +'\n'+ complement !== this.text) {
			this.text = amount +'\n'+ complement;
			this.tag.element.firstChild.textContent = amount;
			this.tag.element.lastChild.textContent = complement;
		}

	}

	dispose() {
		this.meshes.forEach(mesh => mesh.dispose());
	}

}
