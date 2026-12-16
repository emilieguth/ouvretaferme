/*
 * Les semaines des étapes d'une frise (`util-rail-marks`), sous son axe : le numéro de semaine sous chaque repère d'étape
 * ou de bout de période, et entre deux repères un pointillé qui porte l'écart en semaines dès six. Deux numéros plus
 * proches que la largeur d'un numéro se recouvrent : le second dans le temps s'efface, son pointillé reste. Sur une
 * frise d'une seule année qui replie à gauche ce qui passe le 1er janvier, comme la fiche d'une variété de la
 * bibliothèque, un repère peut tomber à gauche du précédent : render() mène l'écart qui les relie jusqu'au bord droit,
 * puis le reprend au bord gauche.
 *
 * render() n'écrit que : l'appelant a déjà lu les positions de ses repères, en une passe, avant de l'appeler. Les
 * repères arrivent en { ts, x, label } : ts l'instant du repère en secondes, dont seul compte l'écart à son voisin,
 * x sa position en pixels depuis le bord gauche de la frise, label le texte de son numéro. L'écart minimal entre deux
 * numéros se lit par spacing() dans la même passe. Les positions s'écrivent en fraction de la largeur : les numéros
 * suivent la frise quand elle change de largeur, le temps que l'appelant les rende de nouveau.
 *
 * Une frise rendue en PHP pose sa couche par `\main\DesignUi::getRailMarks()`, qui place ses repères en pourcentage de
 * l'axe et appelle start() en onrender : la seule lecture est alors la largeur de la couche, et la couche se rend de
 * nouveau à chaque changement de largeur.
 */
class MainRailMarks {

	static prefix = 'util-rail-marks';

	static observer = null;

	static start(layer) {

		// L'observateur rend chaque couche dès qu'il l'observe, puis à chaque changement de sa largeur
		this.observer ??= new ResizeObserver(entries => this.refresh(entries.map(entry => entry.target)));
		this.observer.observe(layer);

	}

	// Toutes les largeurs se lisent avant d'écrire la moindre couche
	static refresh(layers) {

		layers
			.filter(layer => layer.isConnected === false)
			.forEach(layer => this.observer.unobserve(layer));

		const connected = layers.filter(layer => layer.isConnected);
		const widths = connected.map(layer => layer.offsetWidth);

		const spacings = connected.map(layer => this.spacing(layer));

		connected.forEach((layer, index) => {

			const width = widths[index];

			// Une frise cachée n'a pas de largeur, et rien à dater
			if(width === 0) {
				layer.innerHTML = '';
				return;
			}

			const points = JSON.parse(layer.dataset.marks).map(mark => ({ts: mark.ts, x: mark.at / 100 * width, label: mark.label}));

			this.render(layer, width, points, weeks => layer.dataset.delay.replace('{value}', weeks), spacings[index]);

		});

	}

	// La largeur d'un numéro « s37 », à la police de la couche : deux numéros plus proches se recouvrent.
	// Elle se lit, parce que la taille d'annotation suit l'écran, et le texte de deux numéros voisins reste séparé à cette
	// distance même quand leurs liserés, du même fond, se touchent.
	static spacing(layer) {
		return 2.2 * parseFloat(getComputedStyle(layer).fontSize);
	}

	static delay(from, to, at, label) {
		return '<div class="'+ this.prefix +'-delay" style="left: '+ at(from) +'; width: '+ at(to - from) +'">'+ label +'</div>';
	}

	static render(layer, width, points, delayText, spacing) {

		const prefix = this.prefix;
		const at = x => (x / width * 100) +'%';

		points = [...points].sort((a, b) => a.ts - b.ts);

		// Deux repères sur la même semaine n'en font qu'un
		const unique = points.filter((point, i) => i === 0 || Math.abs(point.ts - points[i - 1].ts) > 86400);

		let h = '';

		// Un numéro centré sur un repère à moins d'un demi-numéro du bord sortirait de la frise, où un conteneur qui coupe
		// ce qui déborde le rognerait : il s'aligne sur ce bord, comme une année contre son 1er janvier. Le demi-numéro
		// compte son liseré, 0,55 de l'écart minimal, que spacing() mesure sur le texte seul
		const half = 0.55 * spacing;
		const centre = x => Math.min(Math.max(x, half), width - half);

		// La place qu'il faut entre les milieux de deux numéros pour écrire leur écart : les deux demi-numéros, liserés
		// compris, et le libellé, « 13 sem. », large d'un écart minimal et deux tiers à la même police. Elle suit la
		// police, comme l'écart minimal
		const room = 2.8 * spacing;

		unique.forEach((point, i) => {

			if(i === 0) {
				return;
			}

			const previous = unique[i - 1];
			const weeks = Math.round((point.ts - previous.ts) / 604800);

			// L'écart s'écrit dès six semaines, et s'il tient entre les deux numéros qui l'encadrent, là où ils s'écrivent.
			// Au téléphone, six semaines font moins que « 13 sem. » et deux demi-numéros
			const label = (weeks >= 6) ? '<span>'+ delayText(weeks) +'</span>' : '';

			if(point.x >= previous.x) {
				h += this.delay(previous.x, point.x, at, (centre(point.x) - centre(previous.x) >= room) ? label : '');
				return;
			}

			// Sur une frise d'une année qui replie à gauche ce qui passe le 1er janvier, un repère à gauche du précédent :
			// l'écart va de ce repère au bord droit, puis du bord gauche au repère suivant. Aucun des deux morceaux n'est
			// encadré par les deux numéros, et un écart écrit contre le seul numéro d'arrivée se lirait depuis le
			// 1er janvier. Il s'écrit donc au bord droit, après son numéro de départ, si la place y tient. Sinon, le numéro
			// de départ se répète contre le bord gauche, et l'écart s'écrit entre lui et le numéro d'arrivée, s'il y tient.
			// Sinon, il se tait, comme un écart trop court. Au bord droit, le libellé se centre entre le numéro de départ et
			// le bord, où la place d'un numéro entier le tient loin des deux. Au bord gauche, il se centre entre les milieux
			// du numéro répété et du numéro d'arrivée, comme entre deux numéros sur l'axe : le pointillé qui va du bord au
			// milieu du numéro répété passe sous lui sans libellé. Aucun autre repère ne tombe avant celui-ci sur le bord
			// gauche : les repères suivants sont plus tard dans l'année, à sa droite.
			const after = (width - centre(previous.x) >= room);
			const before = (after === false && label !== '' && centre(point.x) - half >= room);

			h += this.delay(previous.x, width, at, after ? label : '');
			h += before ?
				this.delay(0, half, at, '') + this.delay(half, point.x, at, label) :
				this.delay(0, point.x, at, '');
			h += before ? '<span class="'+ prefix +'-mark '+ prefix +'-mark-start">'+ previous.label +'</span>' : '';

		});

		const placed = [];

		unique.forEach(point => {

			// Le numéro près d'un bord s'aligne sur ce bord, et l'effacement compte depuis le milieu qu'il occupe alors
			const edge = (point.x < half) ? 'start' : ((point.x > width - half) ? 'end' : null);
			const x = {start: half, end: width - half}[edge] ?? point.x;

			if(placed.some(other => Math.abs(x - other) < spacing)) {
				return;
			}

			placed.push(x);

			h += (edge === null)
				? '<span class="'+ prefix +'-mark" style="left: '+ at(point.x) +'">'+ point.label +'</span>'
				: '<span class="'+ prefix +'-mark '+ prefix +'-mark-'+ edge +'">'+ point.label +'</span>';

		});

		layer.innerHTML = h;

	}

}
